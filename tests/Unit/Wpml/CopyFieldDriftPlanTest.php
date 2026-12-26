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
	 * @param list<string> $source
	 * @param list<string> $translation
	 */
	private function plan( array $source, array $translation, bool $reference = false ): CopyFieldDriftPlan {
		$plan = new CopyFieldDriftPlan();
		$plan->add(
			1,
			2,
			'cs',
			array() === $source ? array() : array( 'balcony' => $source ),
			array() === $translation ? array() : array( 'balcony' => $translation ),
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
		$plan->add( 1, 2, 'cs', array( 'title' => array( 'Flat' ) ), array( 'title' => array( 'Byt' ) ), array( 'balcony' ), static fn ( string $key, mixed $value ): mixed => $value );

		$this->assertSame( array(), $plan->drifted() );
	}

	public function test_an_unresolved_difference_is_kept_apart(): void {
		$plan  = new CopyFieldDriftPlan();
		$asked = array();
		$plan->add( 1, 2, 'cs', array( 'a' => array( '1' ), 'b' => array( '1' ), 'c' => array( '1' ) ), array( 'c' => array( '1' ) ), array( 'a', 'b', 'c' ), static fn ( string $key, mixed $value ): mixed => $value, static function ( string $key ) use ( &$asked ): bool {
			$asked[] = $key;
			return 'a' === $key;
		} );

		$this->assertSame( array( 'a', 'b' ), $asked );
		$this->assertSame( array( 1 => array( 'a' ) ), $plan->unresolved() );
		$this->assertSame( array( 1 => array( 'b' ) ), $plan->repairs() );
	}

	public function test_a_key_unresolved_in_one_translation_is_not_repaired_in_another(): void {
		$plan = new CopyFieldDriftPlan();
		$same = static fn ( string $key, mixed $value ): mixed => $value;
		foreach ( array( 2 => false, 3 => true, 4 => false ) as $translation => $unresolved ) {
			$plan->add( 1, $translation, 'cs', array( 'a' => array( '1' ) ), array(), array( 'a' ), $same, static fn (): bool => $unresolved );
		}

		$this->assertSame( array(), $plan->drifted() );
		$this->assertSame( array(), $plan->repairs() );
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
		$plan->add( 1, 2, 'cs', array( 'a' => array( '1' ) ), array( 'b' => array( '1' ) ), $keys, $same );
		$plan->add( 1, 3, 'de', array( 'a' => array( '1' ) ), array(), $keys, $same );
		$plan->add( 4, 5, 'cs', array( 'a' => array( '1' ) ), array( 'a' => array( '1' ) ), $keys, $same );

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
