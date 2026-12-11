<?php

declare(strict_types=1);

namespace Tests\Unit\Acf;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Parisek\TimberKit\Acf\KeyRows;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class KeyRowsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @param array<string, array<int, mixed>> $meta
	 */
	private function stubPost( array $meta ): void {
		Functions\when( 'acf_get_field_groups' )->justReturn( [ [ 'key' => 'group_review' ] ] );
		Functions\when( 'acf_get_fields' )->justReturn( [
			[ 'name' => 'date', 'key' => 'field_review_date' ],
			[ 'name' => 'perex', 'key' => 'field_review_perex' ],
			[ 'name' => '', 'key' => 'field_review_tab' ], // a tab has no name
		] );
		Functions\when( 'get_post_meta' )->justReturn( $meta );
	}

	public function test_known_field_names_are_unique_sorted_and_skip_tabs(): void {
		Functions\expect( 'acf_get_field_groups' )->once()->with()->andReturn( [ [ 'key' => 'group_a' ], [ 'key' => 'group_b' ] ] );
		Functions\when( 'acf_get_fields' )->alias( static fn ( $group ) => 'group_a' === $group['key']
			? [ [ 'name' => 'perex', 'key' => 'f1' ], [ 'name' => '', 'key' => 'f_tab' ] ]
			: [ [ 'name' => 'date', 'key' => 'f2' ], [ 'name' => 'perex', 'key' => 'f3' ] ] );

		$rows = new KeyRows();

		$this->assertSame( [ 'date', 'perex' ], $rows->knownFieldNames() );
		$this->assertSame( [ 'date', 'perex' ], $rows->knownFieldNames() ); // memoised: one group lookup
	}

	public function test_no_candidates_and_no_query_when_the_site_has_no_fields(): void {
		Functions\when( 'acf_get_field_groups' )->justReturn( [] );
		$GLOBALS['wpdb'] = null; // a query would fail on null

		$this->assertSame( [], ( new KeyRows() )->candidatePostIds( [], 0, 100 ) );

		unset( $GLOBALS['wpdb'] );
	}

	/**
	 * The arguments must reach prepare() in the order their placeholders appear
	 * in the SQL. Bound out of order, the after id took a field-name slot and
	 * `m.post_id > %d` compared against a name, so every page returned the
	 * first batch again and the CLI loop never ended (#287).
	 */
	public function test_candidate_query_binds_after_id_and_names_where_they_appear(): void {
		Functions\when( 'acf_get_field_groups' )->justReturn( [ [ 'key' => 'group_a' ] ] );
		Functions\when( 'acf_get_fields' )->justReturn( [
			[ 'name' => 'address', 'key' => 'f1' ],
			[ 'name' => 'date', 'key' => 'f2' ],
		] );

		$wpdb           = new class() {
			public string $postmeta = 'wp_postmeta';
			public string $posts    = 'wp_posts';
			public string $sql      = '';

			/** @param array<int, mixed> $args */
			public function prepare( string $query, array $args ): string {
				$i = 0;
				return $this->sql = (string) preg_replace_callback(
					'/%[sd]/',
					static function ( array $m ) use ( &$i, $args ): string {
						$value = $args[ $i++ ] ?? '<UNBOUND>';
						return '%d' === $m[0] ? (string) (int) $value . ( is_int( $value ) ? '' : '<NOT-INT:' . $value . '>' ) : "'" . $value . "'";
					},
					$query
				);
			}

			/** @return list<string> */
			public function get_col( string $sql ): array {
				return [];
			}
		};
		$GLOBALS['wpdb'] = $wpdb;

		( new KeyRows() )->candidatePostIds( [ 'page' ], 17485, 200 );

		$sql = (string) preg_replace( '/\s+/', ' ', $wpdb->sql );
		$this->assertStringContainsString( 'm.post_id > 17485 ', $sql );
		$this->assertStringContainsString( "m.meta_key IN ( 'address', 'date' )", $sql );
		$this->assertStringContainsString( 'LIMIT 200', $sql );
		$this->assertStringNotContainsString( '<NOT-INT', $sql );

		unset( $GLOBALS['wpdb'] );
	}

	public function test_field_keys_come_from_the_groups_that_match_the_post(): void {
		Functions\expect( 'acf_get_field_groups' )->once()->with( [ 'post_id' => 42 ] )->andReturn( [ [ 'key' => 'group_review' ] ] );
		Functions\when( 'acf_get_fields' )->justReturn( [
			[ 'name' => 'date', 'key' => 'field_review_date' ],
			[ 'name' => '', 'key' => 'field_review_tab' ],
		] );

		$this->assertSame( [ 'date' => 'field_review_date' ], ( new KeyRows() )->fieldKeys( 42 ) );
	}

	public function test_first_group_wins_when_two_groups_share_a_name(): void {
		Functions\when( 'acf_get_field_groups' )->justReturn( [ [ 'key' => 'group_a' ], [ 'key' => 'group_b' ] ] );
		Functions\when( 'acf_get_fields' )->alias( static fn ( $group ) => 'group_a' === $group['key']
			? [ [ 'name' => 'date', 'key' => 'field_a_date' ] ]
			: [ [ 'name' => 'date', 'key' => 'field_b_date' ] ] );

		$this->assertSame( [ 'date' => 'field_a_date' ], ( new KeyRows() )->fieldKeys( 42 ) );
	}

	public function test_missing_lists_only_values_without_their_key_row(): void {
		$this->stubPost( [
			'date'   => [ '3.7.2025' ],
			'perex'  => [ 'Text' ],
			'_perex' => [ 'field_review_perex' ],
		] );

		$this->assertSame( [ 'date' => 'field_review_date' ], ( new KeyRows() )->missing( 42 ) );
	}

	public function test_repair_adds_only_the_missing_rows_and_never_overwrites(): void {
		$this->stubPost( [
			'date'   => [ '3.7.2025' ],
			'perex'  => [ 'Text' ],
			'_perex' => [ 'field_review_perex' ],
		] );
		Functions\expect( 'add_post_meta' )->once()->with( 42, '_date', 'field_review_date', true )->andReturn( 7 );
		Functions\expect( 'update_post_meta' )->never();
		Functions\expect( 'clean_post_cache' )->once()->with( 42 );

		$this->assertSame( 1, ( new KeyRows() )->repair( 42 ) );
	}

	public function test_repair_with_nothing_missing_writes_nothing(): void {
		$this->stubPost( [
			'date'  => [ '3.7.2025' ],
			'_date' => [ 'field_review_date' ],
		] );
		Functions\expect( 'add_post_meta' )->never();
		Functions\expect( 'clean_post_cache' )->never();

		$this->assertSame( 0, ( new KeyRows() )->repair( 42 ) );
	}

	public function test_repair_does_not_count_a_row_that_add_post_meta_refused(): void {
		$this->stubPost( [ 'date' => [ '3.7.2025' ] ] );
		Functions\when( 'add_post_meta' )->justReturn( false );
		Functions\when( 'clean_post_cache' )->justReturn( null );

		$this->assertSame( 0, ( new KeyRows() )->repair( 42 ) );
	}

	// Brain Monkey defines a stubbed function for the rest of the process, so
	// "ACF is not loaded" needs a fresh one.
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_without_acf_nothing_is_missing_and_nothing_is_written(): void {
		Functions\expect( 'add_post_meta' )->never();

		$rows = new KeyRows();
		$this->assertSame( [], $rows->fieldKeys( 42 ) );
		$this->assertSame( 0, $rows->repair( 42 ) );
	}
}
