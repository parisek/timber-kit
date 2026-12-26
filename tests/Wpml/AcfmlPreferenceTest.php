<?php

declare(strict_types=1);

namespace Tests\Wpml;

use ACFML\FieldPreferences\SubfieldRules;
use Parisek\TimberKit\Acfml\PreferenceSyncPlan;

/**
 * Translation preferences of repeater rows written past ACF, as an importer
 * does. ACFML answers them from the field group; WPML's settings stay empty.
 */
class AcfmlPreferenceTest extends WpmlTestCase {

	public function set_up(): void {
		parent::set_up();
		acf_add_local_field_group( array(
			'key'      => 'group_tk_rows',
			'title'    => 'Rows',
			'fields'   => array(
				array(
					'key'                 => 'field_tk_rows',
					'name'                => 'rows',
					'type'                => 'repeater',
					'wpml_cf_preferences' => WPML_COPY_CUSTOM_FIELD,
					'sub_fields'          => array(
						array( 'key' => 'field_tk_row_title', 'name' => 'title', 'type' => 'text', 'wpml_cf_preferences' => WPML_TRANSLATE_CUSTOM_FIELD ),
					),
				),
			),
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ),
		) );
		// ACFML keeps its rules for the whole process and drops them when a group is saved.
		( new SubfieldRules() )->invalidate();
	}

	public function tear_down(): void {
		if ( class_exists( SubfieldRules::class ) ) {
			acf_remove_local_field_group( 'group_tk_rows' );
			( new SubfieldRules() )->invalidate();
		}
		parent::tear_down();
	}

	public function test_wpml_resolves_a_repeater_row(): void {
		self::assertSame( WPML_TRANSLATE_CUSTOM_FIELD, (int) wpml_resolve_custom_field_preferences( array( 'rows_0_title' ) )['rows_0_title'] );
	}

	public function test_plan_leaves_resolved_keys_to_wpml(): void {
		$post_id = $this->createTranslated( 'page', array( 'cs' => 'a' ) )['cs'];
		add_post_meta( $post_id, 'rows_0_title', 'Nadpis' );
		add_post_meta( $post_id, '_rows_0_title', 'field_tk_row_title' );

		$plan = new PreferenceSyncPlan( static fn( string $key ): ?array => acf_get_field( $key ) ?: null );
		$plan->collect( get_post_meta( $post_id ) );
		$patch    = $plan->patch( array() );
		$resolved = wpml_resolve_custom_field_preferences( array_keys( $patch ) );

		self::assertSame( PreferenceSyncPlan::PREF_TRANSLATE, $patch['rows_0_title'] );
		self::assertArrayNotHasKey( 'rows_0_title', PreferenceSyncPlan::withoutCoreResolved( $patch, $resolved ) );
	}

	public function test_frontend_field_translation_is_off(): void {
		$field = array( 'key' => 'field_tk_row_title', 'type' => 'text' );
		self::assertTrue( apply_filters( 'acfml_should_translate_acf_entity', true, $field, 'field' ) );

		$this->bootKit();

		self::assertFalse( is_admin() );
		self::assertFalse( apply_filters( 'acfml_should_translate_acf_entity', true, $field, 'field' ) );
	}

	public function test_acfml_asks_the_filter_the_kit_answers(): void {
		$asked = array();
		add_filter( 'acfml_should_translate_acf_entity', static function ( $translate, $entity, $kind ) use ( &$asked ) {
			$asked[] = $kind;
			return $translate;
		}, 10, 3 );

		acf_get_field_groups();

		self::assertContains( 'group', $asked );
	}
}
