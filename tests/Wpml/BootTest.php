<?php

declare(strict_types=1);

namespace Tests\Wpml;

use Tests\Wpml\Support\PluginCopy;

/**
 * The suite's own premise: the pinned plugins run, two languages are active and
 * nothing leaves the machine.
 */
class BootTest extends WpmlTestCase {

	public function test_the_locked_wpml_is_loaded(): void {
		$versions = PluginCopy::fromEnvironment()->versions();

		self::assertSame( $versions['sitepress-multilingual-cms'], ICL_SITEPRESS_VERSION );
		self::assertSame( $versions['wpml-string-translation'], WPML_ST_VERSION );
		self::assertSame( $versions['acfml'], ACFML_VERSION );
		self::assertSame( $versions['advanced-custom-fields-pro'], ACF_VERSION );
	}

	public function test_languages(): void {
		$languages = array_keys( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => false ) ) );
		sort( $languages );

		self::assertSame( array( 'cs', 'en' ), $languages );
		self::assertSame( 'cs', apply_filters( 'wpml_default_language', null ) );
	}

	public function test_external_http_is_blocked(): void {
		self::assertWPError( wp_remote_get( 'https://api.wpml.org/' ) );
	}

	public function test_translated_pair_shares_trid(): void {
		$ids = $this->createTranslated( 'page', array( 'cs' => 'A', 'en' => 'B' ) );

		$trid = apply_filters( 'wpml_element_trid', null, $ids['cs'], 'post_page' );

		self::assertNotEmpty( $trid );
		self::assertSame( $trid, apply_filters( 'wpml_element_trid', null, $ids['en'], 'post_page' ) );
	}

	public function test_wpml_tables_are_transactional(): void {
		global $wpdb;

		// Rows of other tests would leak through a table that ignores ROLLBACK.
		$engines = $wpdb->get_col( $wpdb->prepare(
			'SELECT DISTINCT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s',
			$wpdb->esc_like( $wpdb->prefix . 'icl_' ) . '%'
		) );

		self::assertSame( array( 'InnoDB' ), $engines );
	}
}
