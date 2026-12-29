<?php

declare(strict_types=1);

namespace Tests\Unit\Acfml;

use Parisek\TimberKit\Acfml\PreferencePrunePlan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PreferencePrunePlanTest extends TestCase {

	/** @return list<array<string, mixed>> */
	private static function fields(): array {
		return [
			[ 'name' => 'balcony', 'type' => 'text' ],
			[ 'name' => 'step_1_title', 'type' => 'text' ],
			[ 'name' => '_own_4_title', 'type' => 'text' ],
			[
				'name'       => 'rows',
				'type'       => 'repeater',
				'sub_fields' => [
					[ 'name' => 'title', 'type' => 'text' ],
					[ 'name' => 'items', 'type' => 'repeater', 'sub_fields' => [ [ 'name' => 'image', 'type' => 'image' ] ] ],
				],
			],
			[
				'name'    => 'sections',
				'type'    => 'flexible_content',
				'layouts' => [ 'layout_1' => [ 'name' => 'cards', 'sub_fields' => [ [ 'name' => 'heading', 'type' => 'text' ] ] ] ],
			],
			[
				'name'       => 'hero',
				'type'       => 'group',
				'sub_fields' => [
					[ 'name' => 'line_2_text', 'type' => 'text' ],
					[ 'name' => 'links', 'type' => 'repeater', 'sub_fields' => [ [ 'name' => 'url', 'type' => 'url' ] ] ],
				],
			],
			[ 'name' => 'box', 'type' => 'clone', 'sub_fields' => [ [ 'name' => 'part_3_text', 'type' => 'text' ] ] ],
		];
	}

	public function test_removes_an_orphaned_row_key_with_its_companion(): void {
		$plan = new PreferencePrunePlan( [ 'rows_7_title' => 1, '_rows_7_title' => 1 ], self::fields() );

		$this->assertSame( [ 'rows_7_title', '_rows_7_title' ], $plan->removals( [] ) );
	}

	/** @return array<string, array{int, int}> */
	public static function hashedPreferences(): array {
		return [
			'translate'           => [ 2, 1 ],
			'copy once'           => [ 3, 1 ],
			'copy once companion' => [ 1, 3 ],
		];
	}

	/** WPML 4 would mark the translations of every original as outdated. */
	#[DataProvider( 'hashedPreferences' )]
	public function test_removes_translatable_entries_only_on_request( int $value, int $companion ): void {
		$plan = new PreferencePrunePlan( [ 'rows_7_title' => $value, '_rows_7_title' => $companion ], self::fields() );

		$this->assertSame( [], $plan->removals( [] ) );
		$this->assertSame( 1, $plan->summary( [] )['translatable'] );
		$this->assertSame( [ 'rows_7_title', '_rows_7_title' ], $plan->removals( [], true ) );
	}

	public function test_keeps_a_row_key_that_postmeta_still_holds(): void {
		$plan = new PreferencePrunePlan( [ 'rows_0_title' => 1, '_rows_0_title' => 1 ], self::fields() );

		$this->assertSame( [], $plan->removals( [ 'rows_0_title' ] ) );
	}

	public function test_keeps_the_pair_when_only_the_companion_row_is_left(): void {
		$plan = new PreferencePrunePlan( [ 'rows_0_title' => 1, '_rows_0_title' => 1 ], self::fields() );

		$this->assertSame( [], $plan->removals( [ '_rows_0_title' ] ) );
	}

	/** Postmeta is asked for the value key and for the companion. */
	public function test_asks_postmeta_for_both_keys_of_a_candidate(): void {
		$plan = new PreferencePrunePlan( [ 'rows_7_title' => 1, 'balcony' => 1 ], self::fields() );

		$this->assertSame( [ 'rows_7_title', '_rows_7_title' ], $plan->keysToCheck() );
	}

	/** @return array<string, array{string}> */
	public static function neverPruned(): array {
		return [
			'plain name'                          => [ 'balcony' ],
			'plain name of a deleted field'       => [ 'old_field' ],
			'declared name with a number'         => [ 'step_1_title' ],
			'declared name with a number, group'  => [ 'hero_line_2_text' ],
			'cloned name with a number'           => [ 'part_3_text' ],
			'cloned name with a number, prefixed' => [ 'box_part_3_text' ],
			'companion is itself a declared name' => [ 'own_4_title' ],
			'number at the end'                   => [ 'gallery_3' ],
		];
	}

	#[DataProvider( 'neverPruned' )]
	public function test_never_prunes_a_key_without_a_row_index( string $key ): void {
		$plan = new PreferencePrunePlan( [ $key => 1, '_' . $key => 1 ], self::fields() );

		$this->assertSame( [], $plan->removals( [] ) );
	}

	/** @return array<string, array{string}> */
	public static function declaredRows(): array {
		return [
			'repeater'          => [ 'rows_12_title' ],
			'nested repeater'   => [ 'rows_0_items_3_image' ],
			'flexible content'  => [ 'sections_4_heading' ],
			'repeater in group' => [ 'hero_links_1_url' ],
		];
	}

	#[DataProvider( 'declaredRows' )]
	public function test_a_declared_row_needs_no_companion_entry( string $key ): void {
		$plan = new PreferencePrunePlan( [ $key => 1 ], self::fields() );

		$this->assertSame( [ $key ], $plan->removals( [] ) );
	}

	/** The rows of a deleted field group are recognised by the ACF companion. */
	public function test_prunes_rows_of_a_deleted_field_with_a_companion_entry(): void {
		$plan = new PreferencePrunePlan( [ 'gone_0_title' => 1, '_gone_0_title' => 1 ], self::fields() );

		$this->assertSame( [ 'gone_0_title', '_gone_0_title' ], $plan->removals( [] ) );
	}

	/** Nothing regenerates a preference an administrator set for another plugin's key. */
	public function test_keeps_a_row_like_key_that_is_not_from_acf(): void {
		$plan = new PreferencePrunePlan( [ 'plugin_2_note' => 2 ], self::fields() );

		$this->assertSame( [], $plan->removals( [] ) );
		$this->assertSame( 1, $plan->summary( [] )['foreign'] );
	}

	public function test_keeps_keys_locked_by_wpml_config(): void {
		$plan = new PreferencePrunePlan( [ 'rows_7_title' => 1, '_rows_7_title' => 1 ], self::fields(), [ 'rows_7_title' ] );

		$this->assertSame( [], $plan->removals( [] ) );
		$this->assertSame( 1, $plan->summary( [] )['locked'] );
	}

	public function test_a_locked_companion_keeps_the_pair(): void {
		$plan = new PreferencePrunePlan( [ 'rows_7_title' => 1, '_rows_7_title' => 1 ], self::fields(), [ '_rows_7_title' ] );

		$this->assertSame( [], $plan->removals( [] ) );
	}

	public function test_never_removes_a_companion_on_its_own(): void {
		$plan = new PreferencePrunePlan( [ '_rows_7_title' => 1 ], self::fields() );

		$this->assertSame( [], $plan->keysToCheck() );
		$this->assertSame( [], $plan->removals( [] ) );
	}

	/** PHP turns a numeric array key into an integer. */
	public function test_accepts_a_numeric_meta_key(): void {
		$plan = new PreferencePrunePlan( [ 123 => 1 ], self::fields() );

		$this->assertSame( [], $plan->removals( [] ) );
	}

	public function test_summary_groups_orphans_by_field_largest_first(): void {
		$plan = new PreferencePrunePlan( [
			'balcony'              => 2,
			'_balcony'             => 1,
			'rows_0_title'         => 2,
			'rows_1_title'         => 2,
			'_rows_1_title'        => 1,
			'rows_0_items_1_image' => 1,
			'rows_2_items_0_image' => 1,
			'plugin_2_note'        => 2,
		], self::fields() );

		$this->assertSame( [
			'total'      => 8,
			'plain'      => 1,
			'companions' => 2,
			'indexed'    => 5,
			'present'    => 1,
			'locked'     => 0,
			'foreign'    => 1,
			'orphaned'   => 3,
			'translatable' => 1,
			'families'   => [ 'rows_*_items_*_image' => 2, 'rows_*_title' => 1 ],
		], $plan->summary( [ 'rows_0_title' ] ) );
	}
}
