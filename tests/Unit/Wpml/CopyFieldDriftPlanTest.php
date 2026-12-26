<?php

declare(strict_types=1);

namespace Tests\Unit\Wpml;

use Parisek\TimberKit\Wpml\CopyFieldDriftPlan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CopyFieldDriftPlanTest extends TestCase {

	/** Stands in for WPML: id 10 has the translation 20, everything else has none. */
	private static function translate( mixed $value ): mixed {
		if ( is_array( $value ) ) {
			return array_map( self::translate( ... ), $value );
		}
		return '10' === (string) $value ? 20 : $value;
	}

	/**
	 * @param array<string, list<string>> $meta
	 * @return array<int, array{language: string, meta: array<string, list<string>>}>
	 */
	private static function target( int $id, array $meta ): array {
		return array( $id => array( 'language' => 'cs', 'meta' => $meta ) );
	}

	/**
	 * @param list<string> $source
	 * @param list<string> $translation
	 */
	private function plan( array $source, array $translation, bool $reference = false ): CopyFieldDriftPlan {
		$plan = new CopyFieldDriftPlan();
		$plan->add(
			1,
			array() === $source ? array() : array( 'balcony' => $source ),
			self::target( 2, array() === $translation ? array() : array( 'balcony' => $translation ) ),
			array( 'balcony' ),
			static fn ( string $key, mixed $value ): mixed => $reference ? self::translate( $value ) : $value
		);
		return $plan;
	}

	/**
	 * @return iterable<string, array{0: list<string>, 1: list<string>, 2?: bool}>
	 */
	public static function inSync(): iterable {
		yield 'same value' => array( array( '5' ), array( '5' ) );
		yield 'no row and an empty row read the same' => array( array(), array( '' ) );
		yield 'an empty row and no row read the same' => array( array( '' ), array() );
		yield 'several rows in another order' => array( array( 'a', 'b' ), array( 'b', 'a' ) );
		yield 'reference points to the translated object' => array( array( '10' ), array( '20' ), true );
		yield 'reference still holds the source object' => array( array( '10' ), array( '10' ), true );
		yield 'rows whose first fit would block a later row' => array( array( '10', '20' ), array( '20', '10' ), true );
		yield 'the same float written with other digits' => array( array( 'a:1:{i:0;d:0.10000000000000001;}' ), array( 'a:1:{i:0;d:0.1;}' ) );
		yield 'ids in a list, int against string' => array( array( serialize( array( 10, 11 ) ) ), array( serialize( array( '20', '11' ) ) ), true );
	}

	/**
	 * @param list<string> $source
	 * @param list<string> $translation
	 */
	#[DataProvider( 'inSync' )]
	public function test_in_sync( array $source, array $translation, bool $reference = false ): void {
		$plan = $this->plan( $source, $translation, $reference );

		$this->assertSame( array(), $plan->drifted() );
		$this->assertSame( 1, $plan->pairsChecked() );
	}

	/**
	 * @return iterable<string, array{0: list<string>, 1: list<string>, 2?: bool}>
	 */
	public static function drift(): iterable {
		yield 'another value' => array( array( '0' ), array( '5' ) );
		yield 'zero is a value, not an empty row' => array( array( '0' ), array( '' ) );
		yield 'source was emptied' => array( array( '' ), array( '5' ) );
		yield 'source has no row' => array( array(), array( '5' ) );
		yield 'translation has no row' => array( array( '5' ), array() );
		yield 'false against null in a list' => array( array( serialize( array( false ) ) ), array( serialize( array( null ) ) ) );
		yield 'true against 1 in a list' => array( array( serialize( array( true ) ) ), array( serialize( array( 1 ) ) ) );
		yield 'text after a serialized value' => array( array( serialize( array( 1 ) ) ), array( serialize( array( 1 ) ) . 'x' ) );
		yield 'one row more' => array( array( 'a', 'a' ), array( 'a' ) );
		yield 'same count, one row differs' => array( array( 'a', 'a' ), array( 'a', 'b' ) );
		yield 'reference to an unrelated object' => array( array( '10' ), array( '30' ), true );
		yield 'list with one entry more' => array( array( serialize( array( 10 ) ) ), array( serialize( array( 20, 30 ) ) ), true );
		yield 'list in another order' => array( array( serialize( array( 11, 12 ) ) ), array( serialize( array( 12, 11 ) ) ), true );
	}

	/**
	 * @param list<string> $source
	 * @param list<string> $translation
	 */
	#[DataProvider( 'drift' )]
	public function test_drift( array $source, array $translation, bool $reference = false ): void {
		$this->assertSame(
			array(
				array(
					'source'            => 1,
					'translation'       => 2,
					'language'          => 'cs',
					'key'               => 'balcony',
					'source_value'      => $source,
					'translation_value' => $translation,
				),
			),
			$this->plan( $source, $translation, $reference )->drifted()
		);
	}

	public function test_only_copy_keys_are_compared(): void {
		$plan = new CopyFieldDriftPlan();
		$plan->add( 1, array( 'title' => array( 'Flat' ) ), self::target( 2, array( 'title' => array( 'Byt' ) ) ), array( 'balcony' ), static fn ( string $key, mixed $value ): mixed => $value );

		$this->assertSame( array(), $plan->drifted() );
	}

	/**
	 * WPML writes a key to every translation, also to one that matches.
	 */
	public function test_a_short_key_row_of_a_clone_is_the_same_row(): void {
		$drift = static function ( string $key, string $source, string $translation ): array {
			$plan = new CopyFieldDriftPlan();
			$plan->add( 1, array( $key => array( $source ) ), self::target( 2, array( $key => array( $translation ) ) ), array( $key ), static fn ( string $key, mixed $value ): mixed => $value );
			return $plan->drifted();
		};

		$this->assertSame( array(), $drift( '_a', 'field_1_field_2', 'field_2' ) );
		$this->assertSame( array(), $drift( '_a', 'field_2', 'field_1_field_2' ) );
		$this->assertCount( 1, $drift( '_a', 'field_1_field_2', 'field_1' ) );
		$this->assertCount( 1, $drift( 'a', 'field_1_field_2', 'field_2' ) );
	}

	public function test_an_unresolved_key_is_left_alone_in_every_translation(): void {
		$plan  = new CopyFieldDriftPlan();
		$asked = array();
		$plan->add(
			1,
			array( 'a' => array( '1' ), 'b' => array( '1' ), 'c' => array( '1' ) ),
			self::target( 2, array( 'a' => array( '1' ), 'c' => array( '1' ) ) ) + self::target( 3, array( 'c' => array( '1' ) ) ),
			array( 'a', 'b', 'c' ),
			static fn ( string $key, mixed $value ): mixed => $value,
			static function ( string $key ) use ( &$asked ): ?string {
				$asked[] = $key;
				return 'a' === $key ? 'why' : null;
			}
		);

		$this->assertSame( array( 'a', 'b' ), $asked );
		$this->assertSame( array( 1 => array( 'a' ) ), $plan->unresolved( 'why' ) );
		$this->assertSame( array(), $plan->unresolved( 'other' ) );
		$this->assertSame( array( 1 => array( 'b' ) ), $plan->repairs() );
	}

	public function test_agrees_only_when_every_value_is_the_same(): void {
		$scan = static function ( array $source, array $first, array $second ): CopyFieldDriftPlan {
			$plan = new CopyFieldDriftPlan();
			$plan->add( 1, array( 'a' => $source ), self::target( 2, array( 'a' => $first ) ) + self::target( 3, array( 'a' => $second ) ), array( 'a' ), static fn ( string $key, mixed $value ): mixed => $value );
			return $plan;
		};
		$report = $scan( array( '5' ), array( '2' ), array( '5' ) );

		$this->assertTrue( $report->agreesWith( $scan( array( '5' ), array( '2' ), array( '5' ) ), 1, 'a' ) );
		$this->assertFalse( $report->agreesWith( $scan( array(), array( '2' ), array( '5' ) ), 1, 'a' ), 'the original lost its value' );
		$this->assertFalse( $report->agreesWith( $scan( array( '5' ), array( '3' ), array( '5' ) ), 1, 'a' ), 'the translation changed' );
		$this->assertFalse( $report->agreesWith( $scan( array( '5' ), array( '2' ), array( '6' ) ), 1, 'a' ), 'a matching translation changed' );
		$other_field = new CopyFieldDriftPlan();
		$other_field->add( 1, array( 'a' => array( '5' ), '_a' => array( 'field_b' ) ), self::target( 2, array( 'a' => array( '2' ) ) ) + self::target( 3, array( 'a' => array( '5' ) ) ), array( 'a' ), static fn ( string $key, mixed $value ): mixed => $value );
		$this->assertFalse( $report->agreesWith( $other_field, 1, 'a' ), 'the key row changed' );
		$this->assertFalse( $report->agreesWith( new CopyFieldDriftPlan(), 1, 'a' ) );
		$this->assertFalse( $report->agreesWith( $report, 1, 'b' ) );
	}

	public function test_a_serialized_object_is_compared_as_text(): void {
		$object = 'O:8:"stdClass":1:{s:1:"a";i:1;}';

		$this->assertSame( array(), $this->plan( array( $object ), array( $object ) )->drifted() );
		$this->assertCount( 1, $this->plan( array( $object ), array( 'O:8:"stdClass":1:{s:1:"a";i:2;}' ) )->drifted() );
	}

	public function test_counts_and_repairs(): void {
		$plan = new CopyFieldDriftPlan();
		$same = static fn ( string $key, mixed $value ): mixed => $value;
		$keys = array( 'a', 'b' );
		$plan->add( 1, array( 'a' => array( '1' ) ), self::target( 2, array( 'b' => array( '1' ) ) ) + self::target( 3, array() ), $keys, $same );
		$plan->add( 4, array( 'a' => array( '1' ) ), self::target( 5, array( 'a' => array( '1' ) ) ), $keys, $same );

		$this->assertSame( 3, $plan->pairsChecked() );
		$this->assertSame( 2, $plan->sourcesChecked() );
		$this->assertSame( 1, $plan->sourcesDrifted() );
		$this->assertSame( 1, $plan->deletions() );
		// One sync writes to every translation, so a key appears once per source.
		$this->assertSame( array( 1 => array( 'a', 'b' ) ), $plan->repairs() );
	}

	public function test_display(): void {
		$this->assertSame( '(no row)', CopyFieldDriftPlan::display( array() ) );
		$this->assertSame( '""', CopyFieldDriftPlan::display( array( '' ) ) );
		$this->assertSame( '"a", "b"', CopyFieldDriftPlan::display( array( 'a', 'b' ) ) );
		$this->assertSame( '"' . str_repeat( 'ž', 40 ) . '…"', CopyFieldDriftPlan::display( array( str_repeat( 'ž', 50 ) ) ) );
		$this->assertSame( '"a b"', CopyFieldDriftPlan::display( array( "a\n\tb" ) ) );
	}
}
