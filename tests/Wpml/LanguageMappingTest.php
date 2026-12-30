<?php

declare(strict_types=1);

namespace Tests\Wpml;

use Parisek\TimberKit\Breeze\SignalCollector;
use Parisek\TimberKit\Helpers;
use Parisek\TimberKit\Updates\UpdateContext;

/**
 * The kit's id, language and URL mapping on top of real WPML, with a language
 * directory in the URL.
 */
class LanguageMappingTest extends WpmlTestCase {

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		// Both memos are static and outlive the test that filled them.
		Helpers::flushResolvedPostIds();
		Helpers::flushTranslatedLinkUrls();
	}

	public function test_remap_reference(): void {
		$first  = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'a' ) );
		$second = $this->createTranslated( 'page', array( 'cs' => 'b', 'en' => 'b' ) );

		self::assertSame( $first['en'], Helpers::remapWpmlReference( $first['cs'], array( 'type' => 'post_object' ), 'en' ) );
		self::assertSame(
			array( $second['en'], $first['en'] ),
			Helpers::remapWpmlReference( array( $second['cs'], $first['cs'] ), array( 'type' => 'relationship' ), 'en' )
		);
	}

	public function test_remap_without_translation(): void {
		$cs = $this->createTranslated( 'page', array( 'cs' => 'a' ) )['cs'];

		self::assertSame( $cs, Helpers::remapWpmlReference( $cs, array( 'type' => 'post_object' ), 'en' ) );
	}

	public function test_extract_slug(): void {
		self::assertSame( '/about', Helpers::extract_slug_from_url( home_url( '/en/about/' ) ) );
	}

	public function test_url_to_post_id(): void {
		$ids = $this->createTranslated( 'page', array( 'cs' => 'a', 'en' => 'a' ) );
		$url = Helpers::withLanguage( 'en', static fn() => get_permalink( $ids['en'] ) );

		self::assertStringContainsString( '/en/', $url );
		self::assertSame( 'cs', apply_filters( 'wpml_current_language', null ) );
		self::assertSame( $ids['en'], Helpers::urlToPostId( $url ) );
	}

	public function test_map_attachment(): void {
		$ids = $this->createTranslated( 'attachment', array( 'cs' => '', 'en' => '' ) );

		self::assertSame( $ids['en'], ( new UpdateContext( true ) )->mapAttachment( $ids['cs'], 'en' ) );
	}

	public function test_breeze_languages(): void {
		$languages = SignalCollector::activeLanguages();

		self::assertEqualsCanonicalizing( array( 'cs', 'en' ), $languages['codes'] );
		self::assertSame( 'cs', $languages['default'] );
	}

	public function test_breeze_front_pages(): void {
		self::assertEqualsCanonicalizing( array( 'cs', 'en' ), array_values( SignalCollector::frontPages() ) );
	}
}
