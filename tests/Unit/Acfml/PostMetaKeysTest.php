<?php

declare(strict_types=1);

namespace Tests\Unit\Acfml;

use Parisek\TimberKit\Acfml\PostMetaKeys;
use PHPUnit\Framework\TestCase;

class PostMetaKeysTest extends TestCase {

	private mixed $previous;

	protected function setUp(): void {
		parent::setUp();
		$this->previous = $GLOBALS['wpdb'] ?? null;
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->previous;
		parent::tearDown();
	}

	/** @param list<string> $stored */
	private function database( array $stored, int $failing_query = 0 ): object {
		return $GLOBALS['wpdb'] = new class( $stored, $failing_query ) {
			public string $postmeta   = 'wp_postmeta';
			public string $last_error = '';
			public int $queries       = 0;

			/** @param list<string> $stored */
			public function __construct( private array $stored, private int $failing_query ) {
			}

			/**
			 * @param list<string> $args
			 * @return list<string>
			 */
			public function prepare( string $query, array $args ): array {
				return $args;
			}

			/**
			 * @param list<string> $keys
			 * @return list<string>
			 */
			public function get_col( array $keys ): array {
				++$this->queries;
				if ( $this->queries === $this->failing_query ) {
					$this->last_error = 'server has gone away';
					return [];
				}
				return array_values( array_intersect( $this->stored, $keys ) );
			}
		};
	}

	public function test_returns_the_stored_keys_across_batches(): void {
		$keys = array_map( static fn ( int $i ): string => "rows_{$i}_title", range( 0, 1200 ) );
		$db   = $this->database( [ 'rows_3_title', 'rows_1100_title', 'other' ] );

		$this->assertSame( [ 'rows_3_title', 'rows_1100_title' ], PostMetaKeys::existing( $keys ) );
		$this->assertSame( 3, $db->queries );
	}

	public function test_no_keys_run_no_query(): void {
		$db = $this->database( [] );

		$this->assertSame( [], PostMetaKeys::existing( [] ) );
		$this->assertSame( 0, $db->queries );
	}

	/** A failed query returns no rows, which would mark every live key as orphaned. */
	public function test_a_failed_query_stops_the_prune(): void {
		$keys = array_map( static fn ( int $i ): string => "rows_{$i}_title", range( 0, 600 ) );
		$this->database( $keys, 2 );

		$this->expectException( \RuntimeException::class );
		PostMetaKeys::existing( $keys );
	}
}
