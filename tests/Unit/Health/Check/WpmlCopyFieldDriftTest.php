<?php

declare(strict_types=1);

namespace Tests\Unit\Health\Check;

use Brain\Monkey\Functions;
use Parisek\TimberKit\Health\Check\WpmlCopyFieldDrift;
use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Result;
use Parisek\TimberKit\Wpml\CopyFieldDriftPlan;
use Parisek\TimberKit\Wpml\CopyFields;
use Tests\Unit\Health\HealthTestCase;

class WpmlCopyFieldDriftTest extends HealthTestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( '__' )->returnArg();
	}

	/**
	 * Originals with one Czech translation each (id + 1000).
	 *
	 * @param array<int, string> $translated Original id => value in the translation; the original holds "0".
	 */
	private function fields( array $translated ): CopyFields {
		return new class( $translated ) extends CopyFields {
			/** @var list<int> */
			public array $batches = array();

			/** @param array<int, string> $translated */
			public function __construct( private readonly array $translated ) {
			}

			public function postTypes(): array {
				return array( 'flat' );
			}

			public function recentOriginals( array $post_types, int $limit ): array {
				return array_slice( array_keys( $this->translated ), 0, $limit );
			}

			public function inspect( CopyFieldDriftPlan $plan, array $source_ids ): void {
				$this->batches[] = count( $source_ids );
				foreach ( $source_ids as $id ) {
					$plan->add( $id, array( 'balcony' => array( '0' ) ), array( $id + 1000 => array( 'language' => 'cs', 'meta' => array( 'balcony' => array( $this->translated[ $id ] ) ) ) ), array( 'balcony' ), static fn ( string $key, mixed $value ): mixed => $value );
				}
			}
		};
	}

	public function test_metadata(): void {
		$check = new WpmlCopyFieldDrift( $this->fields( array() ) );

		$this->assertSame( 'wpml_copy_field_drift', $check->id() );
		$this->assertSame( 'timber-kit', $check->category() );
		$this->assertSame( HealthCheck::METHOD_EFFECT, $check->method() );
	}

	public function test_says_when_there_was_nothing_to_compare(): void {
		$result = ( new WpmlCopyFieldDrift( $this->fields( array() ) ) )->run();

		$this->assertSame( Result::GOOD, $result->status() );
		$this->assertStringContainsString( 'nothing to compare', $result->summary() );
	}

	public function test_good_counts_what_it_compared(): void {
		$result = ( new WpmlCopyFieldDrift( $this->fields( array( 1 => '0', 2 => '0' ) ) ) )->run();

		$this->assertSame( Result::GOOD, $result->status() );
		$this->assertStringContainsString( '2 original(s)', $result->summary() );
		$this->assertStringNotContainsString( 'last modified', $result->summary() );
	}

	public function test_recommended_names_the_values_and_the_command(): void {
		$result = ( new WpmlCopyFieldDrift( $this->fields( array( 1 => '5', 2 => '0', 3 => '7' ) ) ) )->run();

		$this->assertSame( Result::RECOMMENDED, $result->status() );
		$this->assertStringContainsString( '2 Copy value(s) of 2 original(s)', $result->summary() );
		$this->assertStringContainsString( '1 → 1001 cs [balcony] "0" ≠ "5"', $result->summary() );
		$this->assertStringContainsString( 'wp timber-kit wpml-sync-copy-fields', $result->actions() );
	}

	public function test_a_capped_scan_says_so_also_when_good(): void {
		$fields = $this->fields( array_fill( 1, 5, '0' ) );
		$result = ( new WpmlCopyFieldDrift( $fields, 3, 2 ) )->run();

		$this->assertSame( Result::GOOD, $result->status() );
		$this->assertStringContainsString( '3 last modified originals only', $result->summary() );
		$this->assertSame( array( 2, 1 ), $fields->batches );
	}

	public function test_a_failed_query_is_not_good(): void {
		$fields = new class() extends CopyFields {
			public function postTypes(): array {
				return array( 'flat' );
			}

			public function recentOriginals( array $post_types, int $limit ): array {
				throw new \RuntimeException( 'Table is gone' );
			}
		};

		$result = ( new WpmlCopyFieldDrift( $fields ) )->run();

		$this->assertSame( Result::RECOMMENDED, $result->status() );
		$this->assertStringContainsString( 'Table is gone', $result->summary() );
	}
}
