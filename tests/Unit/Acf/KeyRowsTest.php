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
