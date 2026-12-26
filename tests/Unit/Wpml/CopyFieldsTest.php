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
	 * @param array<string, string> $source
	 * @param array<string, string> $translation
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
				$rows[] = (object) array( 'post_id' => (string) $id, 'meta_key' => $key, 'meta_value' => $value );
			}
		}
		$GLOBALS['wpdb'] = new class( $rows ) {
			public string $posts    = 'wp_posts';
			public string $postmeta = 'wp_postmeta';
			public string $prefix   = 'wp_';
			/** @var array<int, mixed> */
			public array $args = array();
			public string $sql = '';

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
	private function drift(): array {
		$plan = new CopyFieldDriftPlan();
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
		$this->acf( array( 'field_agent' => array( 'type' => 'post_object' ) ) );
		Functions\when( 'get_post_type' )->justReturn( 'agent' );
		Filters\expectApplied( 'wpml_object_id' )->andReturnUsing( static fn ( int $id, string $type, bool $original, string $language ): int => 10 === $id && 'cs' === $language ? 20 : $id );

		$this->assertSame( array( 'count' ), $this->drift() );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_wpml_4_link_is_reported_only_when_one_side_is_empty(): void {
		$source = array( 'cta' => serialize( array( 'url' => '/flat/' ) ), '_cta' => 'field_cta', 'more' => serialize( array( 'url' => '/flat/' ) ), '_more' => 'field_cta' );
		$this->site( $source, array( 'cta' => serialize( array( 'url' => '/cs/byt/' ) ), '_cta' => 'field_cta', '_more' => 'field_cta' ), array( 'cta', 'more' ) );
		$this->acf( array( 'field_cta' => array( 'type' => 'link' ) ) );

		$this->assertSame( array( 'more' ), $this->drift() );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_a_link_is_compared_when_acfml_copies_it_unchanged(): void {
		$this->site( array( 'cta' => serialize( array( 'url' => '/a/' ) ), '_cta' => 'field_cta' ), array( 'cta' => serialize( array( 'url' => '/b/' ) ), '_cta' => 'field_cta' ), array( 'cta' ) );
		$this->acf( array( 'field_cta' => array( 'type' => 'link' ) ) );
		Functions\when( 'wpml_resolve_custom_field_preferences' )->justReturn( array() );

		$this->assertSame( array( 'cta' ), $this->drift() );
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
