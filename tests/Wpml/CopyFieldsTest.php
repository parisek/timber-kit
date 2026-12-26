<?php

declare(strict_types=1);

namespace Tests\Wpml;

use Parisek\TimberKit\Wpml\CopyFieldDriftPlan;
use Parisek\TimberKit\Wpml\CopyFields;

/**
 * Copy fields written past a post save: the kit finds the difference, and one
 * sync through WPML removes it.
 */
class CopyFieldsTest extends WpmlTestCase {

	/** @var array<string, mixed> */
	private array $tm_settings = array();

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( 1 );

		$copy = array( 'wpml_cf_preferences' => WPML_COPY_CUSTOM_FIELD );
		acf_add_local_field_group( array(
			'key'      => 'group_tk_copy',
			'title'    => 'Copy',
			'fields'   => array(
				$copy + array( 'key' => 'field_tk_copy_balcony', 'name' => 'balcony', 'type' => 'text' ),
				$copy + array( 'key' => 'field_tk_copy_agent', 'name' => 'agent', 'type' => 'post_object', 'post_type' => array( 'page' ), 'return_format' => 'id' ),
				$copy + array( 'key' => 'field_tk_copy_related', 'name' => 'related', 'type' => 'relationship', 'post_type' => array( 'page' ), 'return_format' => 'id' ),
				$copy + array( 'key' => 'field_tk_copy_photos', 'name' => 'photos', 'type' => 'gallery', 'return_format' => 'id' ),
				$copy + array( 'key' => 'field_tk_copy_photo', 'name' => 'photo', 'type' => 'image', 'return_format' => 'id' ),
				$copy + array( 'key' => 'field_tk_copy_cta', 'name' => 'cta', 'type' => 'link' ),
				$copy + array( 'key' => 'field_tk_copy_rooms', 'name' => 'rooms', 'type' => 'repeater', 'sub_fields' => array(
					$copy + array( 'key' => 'field_tk_copy_room_size', 'name' => 'size', 'type' => 'text' ),
				) ),
				array( 'key' => 'field_tk_copy_heading', 'name' => 'heading', 'type' => 'text', 'wpml_cf_preferences' => WPML_TRANSLATE_CUSTOM_FIELD ),
			),
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ),
		) );
		if ( class_exists( \ACFML\FieldPreferences\SubfieldRules::class ) ) {
			( new \ACFML\FieldPreferences\SubfieldRules() )->invalidate();
		}

		// What a field-group save leaves in WPML's settings. Repeater rows are not stored.
		global $iclTranslationManagement;
		$this->tm_settings = $iclTranslationManagement->settings;
		foreach ( array( 'balcony', 'agent', 'related', 'photos', 'photo', 'cta', 'rooms' ) as $name ) {
			$iclTranslationManagement->settings['custom_fields_translation'][ $name ]       = WPML_COPY_CUSTOM_FIELD;
			$iclTranslationManagement->settings['custom_fields_translation'][ '_' . $name ] = WPML_COPY_CUSTOM_FIELD;
		}
		$iclTranslationManagement->settings['custom_fields_translation']['heading'] = WPML_TRANSLATE_CUSTOM_FIELD;
	}

	public function tear_down(): void {
		if ( array() !== $this->tm_settings ) {
			$GLOBALS['iclTranslationManagement']->settings = $this->tm_settings;
			acf_remove_local_field_group( 'group_tk_copy' );
			if ( class_exists( \ACFML\FieldPreferences\SubfieldRules::class ) ) {
				( new \ACFML\FieldPreferences\SubfieldRules() )->invalidate();
			}
		}
		parent::tear_down();
	}

	/**
	 * A row as an importer leaves it: straight in the table, no WPML callback.
	 */
	private function write( int $post_id, string $name, string $value, string $field_key ): void {
		global $wpdb;
		foreach ( array( $name => $value, '_' . $name => $field_key ) as $key => $row ) {
			$wpdb->delete( $wpdb->postmeta, array( 'post_id' => $post_id, 'meta_key' => $key ) );
			$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $post_id, 'meta_key' => $key, 'meta_value' => $row ) );
		}
		wp_cache_delete( $post_id, 'post_meta' );
	}

	private function drift( int $source_id ): CopyFieldDriftPlan {
		$plan = new CopyFieldDriftPlan();
		( new CopyFields() )->inspect( $plan, array( $source_id ) );
		self::assertSame( 1, $plan->pairsChecked() );
		return $plan;
	}

	/** @return list<string> */
	private function keys( CopyFieldDriftPlan $plan ): array {
		$keys = array_column( $plan->drifted(), 'key' );
		sort( $keys );
		return $keys;
	}

	private function repair( int $source_id ): void {
		$result = ( new CopyFields() )->repair( $this->drift( $source_id ) );
		self::assertSame( array(), $result['changed'] );
	}

	public function test_finds_and_repairs_a_plain_value(): void {
		$ids = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'b' ) );
		$this->write( $ids['cs'], 'balcony', '0', 'field_tk_copy_balcony' );
		$this->write( $ids['en'], 'balcony', '5', 'field_tk_copy_balcony' );
		$this->write( $ids['cs'], 'heading', 'Nadpis', 'field_tk_copy_heading' );
		$this->write( $ids['en'], 'heading', 'Heading', 'field_tk_copy_heading' );

		self::assertSame( array( 'balcony' ), $this->keys( $this->drift( $ids['cs'] ) ) );
		$this->repair( $ids['cs'] );

		self::assertSame( array(), $this->keys( $this->drift( $ids['cs'] ) ) );
		self::assertSame( '0', get_post_meta( $ids['en'], 'balcony', true ) );
		self::assertSame( 'Heading', get_post_meta( $ids['en'], 'heading', true ) );
	}

	public function test_a_value_only_the_translation_has_is_deleted(): void {
		$ids = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'b' ) );
		$this->write( $ids['en'], 'balcony', '5', 'field_tk_copy_balcony' );

		self::assertSame( 2, $this->drift( $ids['cs'] )->deletions() );
		$this->repair( $ids['cs'] );

		self::assertFalse( metadata_exists( 'post', $ids['en'], 'balcony' ) );
	}

	public function test_references_hold_translated_ids_after_the_repair(): void {
		$ids   = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'b' ) );
		$agent = $this->createTranslated( 'page', array( 'cs' => 'c', 'en' => 'd' ) );
		$alone = $this->createTranslated( 'page', array( 'cs' => 'e' ) );
		$photo = $this->createTranslated( 'attachment', array( 'cs' => 'f', 'en' => 'g' ) );
		$this->write( $ids['cs'], 'agent', (string) $agent['cs'], 'field_tk_copy_agent' );
		$this->write( $ids['cs'], 'related', serialize( array( $agent['cs'], $alone['cs'] ) ), 'field_tk_copy_related' );
		$this->write( $ids['cs'], 'photos', serialize( array( (string) $photo['cs'] ) ), 'field_tk_copy_photos' );
		$this->write( $ids['cs'], 'photo', (string) $photo['cs'], 'field_tk_copy_photo' );
		$this->write( $ids['cs'], 'cta', serialize( array( 'title' => 'x', 'url' => 'https://example.org/x/', 'target' => '' ) ), 'field_tk_copy_cta' );

		self::assertCount( 10, $this->keys( $this->drift( $ids['cs'] ) ) );
		$this->repair( $ids['cs'] );

		self::assertSame( array(), $this->keys( $this->drift( $ids['cs'] ) ) );
		self::assertSame( $agent['en'], (int) get_post_meta( $ids['en'], 'agent', true ) );
		self::assertSame( array( $agent['en'], $alone['cs'] ), array_map( 'intval', get_post_meta( $ids['en'], 'related', true ) ) );
	}

	public function test_finds_and_repairs_a_repeater_row(): void {
		$ids = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'b' ) );
		foreach ( $ids as $language => $id ) {
			$this->write( $id, 'rooms', '1', 'field_tk_copy_rooms' );
			$this->write( $id, 'rooms_0_size', 'cs' === $language ? '10' : '12', 'field_tk_copy_room_size' );
		}

		self::assertSame( array( 'rooms_0_size' ), $this->keys( $this->drift( $ids['cs'] ) ) );
		$this->repair( $ids['cs'] );

		self::assertSame( '10', get_post_meta( $ids['en'], 'rooms_0_size', true ) );
	}

	/**
	 * WPML writes to a language that is switched off, so the report must show it.
	 */
	public function test_an_inactive_language_is_reported(): void {
		global $wpdb;
		$ids = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'b' ) );
		$this->write( $ids['en'], 'balcony', '5', 'field_tk_copy_balcony' );
		$wpdb->update( $wpdb->prefix . 'icl_languages', array( 'active' => 0 ), array( 'code' => 'en' ) );

		self::assertContains( 'balcony', $this->keys( $this->drift( $ids['cs'] ) ) );
	}

	public function test_a_value_without_a_key_row_on_the_original_is_left_alone(): void {
		$ids   = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'b' ) );
		$agent = $this->createTranslated( 'page', array( 'cs' => 'c', 'en' => 'd' ) );
		$this->write( $ids['cs'], 'agent', (string) $agent['cs'], 'field_tk_copy_agent' );
		$this->write( $ids['en'], 'agent', (string) $agent['en'], 'field_tk_copy_agent' );
		$this->write( $ids['cs'], 'heading', 'Nadpis', 'field_tk_copy_heading' );
		$this->write( $ids['en'], 'heading', 'Heading', 'field_tk_copy_heading' );
		$GLOBALS['iclTranslationManagement']->settings['custom_fields_translation']['_heading'] = WPML_COPY_CUSTOM_FIELD;
		foreach ( array( array( 'cs', '_agent' ), array( 'en', '_agent' ), array( 'cs', '_heading' ) ) as list( $language, $key ) ) {
			$wpdb = $GLOBALS['wpdb'];
			$wpdb->delete( $wpdb->postmeta, array( 'post_id' => $ids[ $language ], 'meta_key' => $key ) );
		}

		$plan = $this->drift( $ids['cs'] );

		self::assertSame( array(), $plan->drifted() );
		self::assertEqualsCanonicalizing( array( 'agent', '_heading' ), $plan->unresolved( CopyFields::NO_KEY_ROW )[ $ids['cs'] ] );
	}

	public function test_a_value_lost_after_the_report_is_not_deleted_in_translations(): void {
		$ids = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'b' ) );
		$this->write( $ids['cs'], 'balcony', '5', 'field_tk_copy_balcony' );
		$this->write( $ids['en'], 'balcony', '2', 'field_tk_copy_balcony' );
		$report = $this->drift( $ids['cs'] );
		$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->postmeta, array( 'post_id' => $ids['cs'], 'meta_key' => 'balcony' ) );

		$result = ( new CopyFields() )->repair( $report );

		self::assertSame( array( 'synced' => array(), 'changed' => array( $ids['cs'] => array( 'balcony' ) ) ), $result );
		self::assertSame( '2', get_post_meta( $ids['en'], 'balcony', true ) );
	}

	/**
	 * A direct write does not clear the object cache WPML reads through.
	 */
	public function test_a_stale_object_cache_does_not_stop_the_repair(): void {
		$ids = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'b' ) );
		$this->write( $ids['cs'], 'balcony', '5', 'field_tk_copy_balcony' );
		$this->write( $ids['en'], 'balcony', '5', 'field_tk_copy_balcony' );
		get_post_meta( $ids['cs'] );
		get_post_meta( $ids['en'] );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->postmeta, array( 'meta_value' => '2' ), array( 'post_id' => $ids['en'], 'meta_key' => 'balcony' ) );

		$this->repair( $ids['cs'] );

		self::assertSame( array(), $this->keys( $this->drift( $ids['cs'] ) ) );
	}

	public function test_a_key_row_of_a_deleted_field_is_left_alone(): void {
		$ids   = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'b' ) );
		$agent = $this->createTranslated( 'page', array( 'cs' => 'c', 'en' => 'd' ) );
		$this->write( $ids['cs'], 'agent', (string) $agent['cs'], 'field_tk_copy_deleted' );
		$this->write( $ids['en'], 'agent', '999999', 'field_tk_copy_agent' );

		$plan = $this->drift( $ids['cs'] );

		self::assertSame( array(), $plan->drifted() );
		self::assertEqualsCanonicalizing( array( 'agent', '_agent' ), $plan->unresolved( CopyFields::NO_KEY_ROW )[ $ids['cs'] ] );
	}

	public function test_only_originals_with_a_translation_are_listed(): void {
		$ids    = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'b' ) );
		$alone  = $this->createTranslated( 'page', array( 'cs' => 'c' ) );
		$fields = new CopyFields();

		self::assertContains( 'page', $fields->postTypes() );
		$listed = $fields->originals( array( 'page' ), 0, 1000 );
		self::assertContains( $ids['cs'], $listed );
		self::assertNotContains( $ids['en'], $listed );
		self::assertNotContains( $alone['cs'], $listed );
		self::assertContains( $ids['cs'], $fields->recentOriginals( array( 'page' ), 1000 ) );
		self::assertTrue( $fields->isOriginal( $ids['cs'] ) );
		self::assertFalse( $fields->isOriginal( $ids['en'] ) );
		self::assertSame( 0, $fields->ambiguousGroups( array( 'page' ) ) );
	}

	public function test_a_group_with_two_originals_is_left_alone(): void {
		global $wpdb;
		$ids = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'b' ) );
		$wpdb->update( $wpdb->prefix . 'icl_translations', array( 'source_language_code' => null ), array( 'element_id' => $ids['en'], 'element_type' => 'post_page' ) );

		$fields = new CopyFields();
		self::assertFalse( $fields->isOriginal( $ids['cs'] ) );
		self::assertSame( 1, $fields->ambiguousGroups( array( 'page' ) ) );
	}
}
