<?php

declare(strict_types=1);

namespace Tests\Wpml;

use Tests\Integration\IntegrationTestCase;

/**
 * Base for tests that run the kit against real WPML. Skips with a reason when
 * the plugin copy or the database is missing.
 */
abstract class WpmlTestCase extends IntegrationTestCase {

	public function tear_down(): void {
		// The current language lives in $sitepress, outside the transaction.
		do_action( 'wpml_switch_language', null );
		parent::tear_down();
	}

	/**
	 * Creates one post per language and links them as translations.
	 *
	 * @param array<string, string> $contents Language => post content. `cs` is the source.
	 * @return array<string, int> Language => post id.
	 */
	protected function createTranslated( string $post_type, array $contents ): array {
		$ids  = array();
		$trid = null;
		foreach ( $contents as $language => $content ) {
			$ids[ $language ] = self::factory()->post->create( array(
				'post_type'    => $post_type,
				'post_title'   => "Title $language",
				'post_content' => $content,
			) );
			do_action( 'wpml_set_element_language_details', array(
				'element_id'           => $ids[ $language ],
				'element_type'         => 'post_' . $post_type,
				'trid'                 => $trid,
				'language_code'        => $language,
				'source_language_code' => 'cs' === $language ? null : 'cs',
			) );
			$trid ??= apply_filters( 'wpml_element_trid', null, $ids[ $language ], 'post_' . $post_type );
		}

		return $ids;
	}

	/**
	 * Loads WPML Translation Management the way an admin request does.
	 */
	protected function loadTranslationManagement(): void {
		global $sitepress;

		if ( ! defined( 'WPML_TM_VERSION' ) ) {
			\WPML\Plugins::loadEmbeddedTM( true );
			wpml_tm_load( $sitepress );
		}
		if ( ! has_filter( 'wpml_translation_status' ) ) {
			tm_after_load();
		}
	}
}
