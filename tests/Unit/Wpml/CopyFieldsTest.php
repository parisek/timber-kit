<?php

declare(strict_types=1);

namespace Tests\Unit\Wpml;

use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Parisek\TimberKit\Wpml\CopyFieldDriftPlan;
use Parisek\TimberKit\Wpml\CopyFields;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Which keys are compared and how ids are translated. The SQL runs against
 * canned rows here; what WPML does with the sync needs real WPML.
 */
class CopyFieldsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $GLOBALS['sitepress'] );
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Post 1 with the Czech translation 2, and WPML's stored Copy keys.
	 *
	 * @param array<string, string|list<string>> $source      One value or several rows.
	 * @param array<string, string|list<string>> $translation
	 * @param list<string>          $copy
	 */
	private function site( array $source, array $translation, array $copy ): void {
		if ( ! class_exists( '\SitePress' ) ) {
			// phpcs:ignore Squiz.PHP.Eval.Discouraged -- a global class from a namespaced test file.
			eval( 'class SitePress { public array $copy = []; public array $types = []; public function get_custom_fields_translation_settings( $mode ) { return 1 === $mode ? $this->copy : []; } public function get_translatable_documents( $all = false ) { return $this->types; } }' );
		}
		$GLOBALS['sitepress']        = new \SitePress();
		$GLOBALS['sitepress']->copy  = $copy;
		$GLOBALS['sitepress']->types = array( 'flat' => new \stdClass(), 'attachment' => new \stdClass() );

		$rows = array();
		foreach ( array( 1 => $source, 2 => $translation ) as $id => $meta ) {
			foreach ( $meta as $key => $value ) {
				foreach ( (array) $value as $row ) {
					$rows[] = (object) array( 'post_id' => (string) $id, 'meta_key' => $key, 'meta_value' => $row );
				}
			}
		}
		$GLOBALS['wpdb'] = new class( $rows ) {
			public string $posts    = 'wp_posts';
			public string $postmeta = 'wp_postmeta';
			public string $prefix   = 'wp_';
			/** @var array<int, mixed> */
			public array $args = array();
			public string $sql = '';
			public string $last_error = '';

			/** @param list<object> $meta */
			public function __construct( private readonly array $meta ) {
			}

			/** @return list<object> */
			public function get_results( string $sql ): array {
				return str_contains( $sql, 'meta_value' )
					? $this->meta
					: array( (object) array( 'source_id' => '1', 'translation_id' => '2', 'language_code' => 'cs' ) );
			}

			/** @param array<int, mixed> $args */
			public function prepare( string $sql, array $args ): string {
				$this->sql  = $sql;
				$this->args = $args;
				return $sql;
			}

			/** @return list<string> */
			public function get_col( string $sql ): array {
				return array( '1' );
			}
		};
	}

	/**
	 * @return list<string> Drifted keys.
	 */
	private function drift( ?CopyFieldDriftPlan $plan = null ): array {
		$plan ??= new CopyFieldDriftPlan();
		( new CopyFields() )->inspect( $plan, array( 1 ) );
		$this->assertSame( 1, $plan->pairsChecked() );
		return array_column( $plan->drifted(), 'key' );
	}

	/** @param array<string, array<string, mixed>> $fields */
	private function acf( array $fields ): void {
		Functions\when( 'acf_get_field' )->alias( static fn ( string $key ) => $fields[ $key ] ?? false );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_only_stored_copy_keys_count_without_the_resolver(): void {
		$this->site( array( 'balcony' => '0', 'title' => 'Flat' ), array( 'balcony' => '5', 'title' => 'Byt' ), array( 'balcony' ) );

		$this->assertSame( array( 'balcony' ), $this->drift() );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_the_resolver_adds_repeater_rows(): void {
		$this->site(
			array( 'rows_0_size' => '1', 'rows_0_title' => 'Flat' ),
			array( 'rows_0_size' => '2', 'rows_0_title' => 'Byt', 'rows_1_size' => '3' ),
			array()
		);
		Functions\when( 'wpml_resolve_custom_field_preferences' )->alias(
			static fn ( array $keys ): array => array_intersect_key( array( 'rows_0_size' => 1, 'rows_1_size' => '1', 'rows_0_title' => 2 ), array_flip( $keys ) )
		);

		$this->assertSame( array( 'rows_0_size', 'rows_1_size' ), $this->drift() );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_ids_are_translated_by_field_type(): void {
		$ids = array( 'agent' => '10', '_agent' => 'field_agent', 'cloned' => '10', '_cloned' => 'field_clone_field_agent', '_thumbnail_id' => '10', 'count' => '10' );
		$this->site( $ids, array_merge( $ids, array( 'agent' => '20', 'cloned' => '20', '_thumbnail_id' => '20', 'count' => '20' ) ), array_keys( $ids ) );
		$this->acf( array( 'field_clone' => array( 'type' => 'clone' ), 'field_agent' => array( 'type' => 'post_object' ) ) );
		Functions\when( 'get_post_type' )->justReturn( 'agent' );
		Filters\expectApplied( 'wpml_object_id' )->andReturnUsing( static fn ( int $id, string $type, bool $original, string $language ): int => 10 === $id && 'cs' === $language ? 20 : $id );

		$this->assertSame( array( 'count' ), $this->drift() );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_wpml_4_link_is_reported_only_when_one_side_is_empty(): void {
		$source = array( 'cta' => serialize( array( 'url' => '/flat/' ) ), '_cta' => 'field_cta', 'more' => serialize( array( 'url' => '/flat/' ) ), '_more' => 'field_more' );
		$this->site( $source, array( 'cta' => serialize( array( 'url' => '/cs/byt/' ) ), '_cta' => 'field_cta', '_more' => 'field_more' ), array( 'cta', 'more' ) );
		$this->acf( array( 'field_cta' => array( 'name' => 'cta', 'type' => 'link' ), 'field_more' => array( 'name' => 'more', 'type' => 'link' ) ) );

		$plan = new CopyFieldDriftPlan();
		$this->assertSame( array( 'more' ), $this->drift( $plan ) );
		$this->assertSame( array( 1 => array( 'cta' ) ), $plan->unresolved( CopyFields::REWRITTEN_LINK ) );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_a_link_is_compared_when_acfml_copies_it_unchanged(): void {
		$this->site( array( 'cta' => serialize( array( 'url' => '/a/' ) ), '_cta' => 'field_cta' ), array( 'cta' => serialize( array( 'url' => '/b/' ) ), '_cta' => 'field_cta' ), array( 'cta' ) );
		$this->acf( array( 'field_cta' => array( 'name' => 'cta', 'type' => 'link' ), 'field_more' => array( 'name' => 'more', 'type' => 'link' ) ) );
		Functions\when( 'wpml_resolve_custom_field_preferences' )->justReturn( array() );

		$this->assertSame( array( 'cta' ), $this->drift() );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_an_original_without_a_valid_key_row_is_unresolved(): void {
		$source      = array(
			'heading'          => 'Nadpis',
			'agent'            => '10',
			'rooms_0_agent'    => '10',
			'rooms_total'      => '5',
			'box_agent'        => '10',
			'old'              => '10',
			'_old'             => 'field_deleted',
			'price'            => '1',
			'intro'            => 'a',
			'_intro'           => 'field_intro',
			// The row names a field that exists, but not this one.
			'swapped'          => '10',
			'_swapped'         => 'field_heading',
			// The row names a field whose name is the end of this one.
			'main_agent'       => '10',
			'_main_agent'      => 'field_agent',
			// The clone is gone, the field in it is not.
			'clone_agent'      => '10',
			'_clone_agent'     => 'field_deleted_field_agent',
		);
		$translation = array(
			'heading'          => 'Heading',
			'_heading'         => 'field_heading',
			'agent'            => '20',
			'rooms_0_agent'    => '20',
			'rooms_total'      => '4',
			'box_agent'        => '20',
			'old'              => '20',
			'_old'             => 'field_agent',
			'price'            => '2',
			'intro'            => 'a',
			'swapped'          => '20',
			'main_agent'       => '20',
			'clone_agent'      => '20',
			// Only here: the value is not Copy and stays, so its row stays too.
			'label'            => 'Label',
			'_label'           => 'field_heading',
			// Only here and Copy: both go.
			'gone'             => 'x',
			'_gone'            => 'field_heading',
		);
		$this->site( $source, $translation, array( '_heading', 'agent', 'rooms_0_agent', 'rooms_total', 'box_agent', 'old', '_old', 'price', '_intro', '_label', 'gone', '_gone', 'swapped', '_swapped', 'main_agent', 'clone_agent' ) );
		$agent = array( 'name' => 'agent', 'type' => 'text' );
		$this->acf( array(
			'field_heading' => array( 'name' => 'heading', 'type' => 'text' ),
			'field_intro'   => array( 'name' => 'intro', 'type' => 'text' ),
			'field_agent'   => $agent,
			'field_rooms'   => array( 'name' => 'rooms', 'type' => 'repeater', 'sub_fields' => array( $agent ) ),
			'field_box'     => array( 'name' => 'box', 'type' => 'group', 'sub_fields' => array( $agent ) ),
		) );
		Functions\when( 'acf_get_field_groups' )->justReturn( array( array( 'key' => 'group_a' ) ) );
		Functions\when( 'acf_get_fields' )->justReturn( array(
			array( 'name' => 'agent', 'key' => 'field_agent' ),
			array( 'name' => 'main_agent', 'key' => 'field_main_agent' ),
			array( 'name' => 'rooms', 'key' => 'field_rooms' ),
			array( 'name' => 'box', 'key' => 'field_box' ),
		) );

		$plan = new CopyFieldDriftPlan();

		$this->assertEqualsCanonicalizing( array( 'rooms_total', 'price', '_intro', 'gone', '_gone' ), $this->drift( $plan ) );
		$this->assertEqualsCanonicalizing( array( '_heading', 'agent', 'rooms_0_agent', 'box_agent', 'old', '_old', '_label', 'swapped', '_swapped', 'main_agent', 'clone_agent' ), $plan->unresolved( CopyFields::NO_KEY_ROW )[1] );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_ids_are_repaired_only_when_something_translates_them(): void {
		$this->site(
			array( 'agent' => '10', '_agent' => 'field_agent', '_thumbnail_id' => '10' ),
			array( 'agent' => '30', '_agent' => 'field_agent', '_thumbnail_id' => '30' ),
			array( 'agent', '_agent', '_thumbnail_id' )
		);
		$this->acf( array( 'field_agent' => array( 'name' => 'agent', 'type' => 'post_object' ) ) );
		Functions\when( 'get_post_type' )->justReturn( 'agent' );

		$plan = new CopyFieldDriftPlan();
		$this->assertSame( array(), $this->drift( $plan ) );
		$this->assertSame( array( 1 => array( 'agent', '_thumbnail_id' ) ), $plan->unresolved( CopyFields::UNTRANSLATED_IDS ) );

		eval( 'class WPML_ACF_Worker {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- ACFML's class.
		$this->assertSame( array( 'agent' ), $this->drift() );
	}

	/**
	 * Real WPML and ACFML store and read these key rows.
	 */
	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_a_clone_in_a_row_is_repaired_only_when_acfml_finds_the_field(): void {
		$rows = array(
			'_rep_0_a'     => 'field_rep_field_64a1b2',
			'_rep_0_b'     => 'field_rep_field_src_b',
			'_rep_0_title' => 'field_rep_field_shared_field_title',
			'_pre_c'       => 'field_src_c',
		);
		$this->site(
			$rows + array( 'rep_0_a' => '10', 'rep_0_b' => '10', 'rep_0_title' => 'x', 'pre_c' => '10', 'rep_0_empty_b' => '', '_rep_0_empty_b' => 'field_rep_field_src_b' ),
			$rows + array( 'rep_0_a' => '30', 'rep_0_b' => '30', 'rep_0_title' => 'y', 'pre_c' => '30', 'rep_0_empty_b' => '30', '_rep_0_empty_b' => 'field_rep_field_src_b' ),
			array( 'rep_0_a', 'rep_0_b', 'rep_0_title', 'pre_c', 'rep_0_empty_b' )
		);
		$this->acf( array(
			'field_rep'                => array( 'name' => 'clone', 'type' => 'clone' ),
			'field_64a1b2'             => array( 'name' => 'a', 'type' => 'post_object' ),
			'field_src_b'              => array( 'name' => 'b', 'type' => 'post_object' ),
			'field_src_c'              => array( 'name' => 'c', 'type' => 'post_object' ),
			'field_shared_field_title' => array( 'name' => 'title', 'type' => 'text' ),
		) );
		Functions\when( 'acf_get_field_groups' )->justReturn( array( array( 'key' => 'group_a' ) ) );
		Functions\when( 'acf_get_fields' )->justReturn( array( array( 'name' => 'pre_c', 'key' => 'field_clone_field_src_c' ) ) );
		Functions\when( 'get_post_type' )->justReturn( 'agent' );
		eval( 'class WPML_ACF_Worker {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- ACFML's class.

		$plan = new CopyFieldDriftPlan();

		$this->assertEqualsCanonicalizing( array( 'rep_0_a', 'rep_0_title', 'pre_c', 'rep_0_empty_b' ), $this->drift( $plan ) );
		$this->assertSame( array( 1 => array( 'rep_0_b' ) ), $plan->unresolved( CopyFields::UNTRANSLATED_IDS ) );
	}

	/**
	 * ACFML writes the short key of a cloned field. The same ending on a key ACF
	 * knows as a whole is another field.
	 */
	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_only_the_short_key_of_a_clone_is_the_same_row(): void {
		$this->site(
			array( '_rep_0_a' => 'field_rep_field_64a1b2', '_flex_0_item' => 'field_photo_field_item' ),
			array( '_rep_0_a' => 'field_64a1b2', '_flex_0_item' => 'field_item' ),
			array( '_rep_0_a', '_flex_0_item' )
		);
		$this->acf( array(
			'field_rep'              => array( 'name' => 'clone', 'type' => 'clone' ),
			'field_64a1b2'           => array( 'name' => 'a', 'type' => 'post_object' ),
			'field_photo_field_item' => array( 'name' => 'item', 'type' => 'image' ),
			'field_item'             => array( 'name' => 'item', 'type' => 'text' ),
		) );

		$this->assertSame( array( '_flex_0_item' ), $this->drift() );
	}

	/**
	 * ACFML would find an unrelated field under the short key, and a key row whose
	 * first part is no clone names nothing.
	 */
	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_colliding_field_keys_are_left_alone(): void {
		$rows = array( '_rep_0_agent' => 'field_kk_field_shared_field_agent', '_box_agent' => 'field_text_field_shared_field_agent' );
		$this->site(
			$rows + array( 'rep_0_agent' => '10', 'box_agent' => '10' ),
			$rows + array( 'rep_0_agent' => '30', 'box_agent' => '30' ),
			array( 'rep_0_agent', 'box_agent' )
		);
		$this->acf( array(
			'field_kk'                 => array( 'name' => 'kk', 'type' => 'clone' ),
			'field_text'               => array( 'name' => 'text', 'type' => 'text' ),
			'field_shared_field_agent' => array( 'name' => 'agent', 'type' => 'post_object' ),
			'field_agent'              => array( 'name' => 'agent', 'type' => 'text' ),
		) );
		Functions\when( 'get_post_type' )->justReturn( 'agent' );
		eval( 'class WPML_ACF_Worker {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- ACFML's class.

		$plan = new CopyFieldDriftPlan();

		$this->assertSame( array(), $this->drift( $plan ) );
		$this->assertSame( array( 1 => array( 'rep_0_agent' ) ), $plan->unresolved( CopyFields::UNTRANSLATED_IDS ) );
		$this->assertSame( array( 1 => array( 'box_agent' ) ), $plan->unresolved( CopyFields::NO_KEY_ROW ) );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_an_id_behind_an_empty_first_row_is_seen(): void {
		$this->site( array( '_thumbnail_id' => array( '', '10' ) ), array( '_thumbnail_id' => '30' ), array( '_thumbnail_id' ) );
		$plan = new CopyFieldDriftPlan();

		$this->assertSame( array(), $this->drift( $plan ) );
		$this->assertSame( array( 1 => array( '_thumbnail_id' ) ), $plan->unresolved( CopyFields::UNTRANSLATED_IDS ) );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_a_failed_query_is_not_an_empty_answer(): void {
		$this->site( array(), array(), array() );
		$GLOBALS['wpdb']->last_error = 'Table is gone';

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Table is gone' );
		( new CopyFields() )->originals( array( 'flat' ), 0, 50 );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_post_types_leave_out_attachments(): void {
		$this->assertFalse( CopyFields::isAvailable() );
		$this->assertSame( array(), ( new CopyFields() )->postTypes() );

		$this->site( array(), array(), array() );

		$this->assertTrue( CopyFields::isAvailable() );
		$this->assertSame( array( 'flat' ), ( new CopyFields() )->postTypes() );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_placeholders_match_the_arguments(): void {
		$this->site( array(), array(), array() );
		$fields = new CopyFields();

		$this->assertSame( array( 1 ), $fields->originals( array( 'flat', 'page' ), 7, 50 ) );
		$this->assertSame( array( 'flat', 'page', 7, 50 ), $GLOBALS['wpdb']->args );
		preg_match_all( '/%[sd]/', $GLOBALS['wpdb']->sql, $found );
		$this->assertSame( array( '%s', '%s', '%d', '%d' ), $found[0] );

		$this->assertSame( array(), $fields->originals( array(), 0, 50 ) );
	}

	public function test_sync_asks_wpml_for_one_field(): void {
		Actions\expectDone( 'wpml_sync_custom_field' )->once()->with( 1, 'balcony' );

		( new CopyFields() )->sync( 1, 'balcony' );
		$this->addToAssertionCount( 1 );
	}
}
