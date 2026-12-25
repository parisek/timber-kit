<?php

declare(strict_types=1);

namespace Tests\Unit\Helpers;

use Tests\Unit\HelpersTestCase;
use Parisek\TimberKit\Helpers;
use Brain\Monkey\Functions;

class FormatLanguageSwitcherTest extends HelpersTestCase {

	public function test_returns_empty_when_wpml_not_active(): void {
		Functions\when( 'defined' )->justReturn( false );

		$result = Helpers::formatLanguageSwitcher();

		$this->assertSame( [], $result );
	}

	public function test_returns_empty_when_no_languages(): void {
		Functions\when( 'defined' )->justReturn( true );
		Functions\when( 'apply_filters' )->justReturn( null );

		// Mock global sitepress
		$GLOBALS['sitepress'] = new class {
			public function language_url( string $code ): string {
				return "https://example.com/{$code}/";
			}
		};

		$result = Helpers::formatLanguageSwitcher();

		$this->assertSame( [], $result );

		unset( $GLOBALS['sitepress'] );
	}

	public function test_formats_active_languages(): void {
		Functions\when( 'defined' )->justReturn( true );
		Functions\when( 'esc_url' )->alias( fn( $s ) => $s );
		Functions\when( 'esc_html' )->alias( fn( $s ) => $s );
		Functions\when( 'apply_filters' )->justReturn( [
			'en' => [
				'language_code' => 'en',
				'native_name' => 'English',
				'url' => 'https://example.com/en/',
				'active' => 1,
			],
			'cs' => [
				'language_code' => 'cs',
				'native_name' => 'Čeština',
				'url' => 'https://example.com/cs/',
				'active' => 0,
			],
		] );

		$GLOBALS['sitepress'] = new class {
			public function language_url( string $code ): string {
				return "https://example.com/{$code}/";
			}
		};

		$result = Helpers::formatLanguageSwitcher();

		$this->assertCount( 2, $result );
		$this->assertSame( 'en', $result[0]['id'] );
		$this->assertSame( 'English', $result[0]['title'] );
		$this->assertTrue( $result[0]['is_active'] );
		$this->assertSame( 'cs', $result[1]['id'] );
		$this->assertFalse( $result[1]['is_active'] );

		unset( $GLOBALS['sitepress'] );
	}

	public function test_clears_url_for_missing_translations(): void {
		Functions\when( 'defined' )->justReturn( true );
		Functions\when( 'esc_url' )->alias( fn( $s ) => $s );
		Functions\when( 'esc_html' )->alias( fn( $s ) => $s );
		Functions\when( 'apply_filters' )->justReturn( [
			'de' => [
				'language_code' => 'de',
				'native_name' => 'Deutsch',
				'url' => 'https://example.com/de/',
				'active' => 0,
				'missing' => 1,
			],
		] );

		$GLOBALS['sitepress'] = new class {
			public function language_url( string $code ): string {
				return "https://example.com/{$code}/";
			}
		};

		$result = Helpers::formatLanguageSwitcher();

		$this->assertSame( '', $result[0]['url'] );
		$this->assertSame( 'https://example.com/de/', $result[0]['home_url'] );

		unset( $GLOBALS['sitepress'] );
	}

	/**
	 * With Twig autoescape on, the template escapes. Data that arrives already
	 * escaped would print `&amp;#038;` in the href.
	 */
	public function test_returns_unescaped_data_when_the_raw_filter_is_on(): void {
		$this->assertSame(
			[ 'https://example.com/?a=1&lang=en', 'https://example.com/en/?x=1&y=2', 'A & B' ],
			$this->switcherItem( true )
		);
	}

	public function test_returns_escaped_data_by_default(): void {
		$this->assertSame(
			[ 'https://example.com/?a=1&#038;lang=en', 'https://example.com/en/?x=1&#038;y=2', 'A &amp; B' ],
			$this->switcherItem( false )
		);
	}

	/**
	 * @return array{0: string, 1: string, 2: string} url, home_url, title.
	 */
	private function switcherItem( bool $raw ): array {
		Functions\when( 'defined' )->justReturn( true );
		Functions\when( 'esc_url' )->alias( static fn ( string $s ): string => str_replace( '&', '&#038;', $s ) );
		Functions\when( 'esc_url_raw' )->returnArg();
		Functions\when( 'esc_html' )->alias( static fn ( string $s ): string => htmlspecialchars( $s ) );
		Functions\when( 'apply_filters' )->alias( static fn ( string $hook, mixed $value = null ): mixed => match ( $hook ) {
			'wpml_active_languages' => [
				'en' => [
					'language_code' => 'en',
					'native_name'   => 'A & B',
					'url'           => 'https://example.com/?a=1&lang=en',
					'active'        => 1,
				],
			],
			'timber_kit_language_switcher_raw' => $raw,
			default => $value,
		} );
		$GLOBALS['sitepress'] = new class {
			public function language_url( string $code ): string {
				return "https://example.com/{$code}/?x=1&y=2";
			}
		};

		$item = Helpers::formatLanguageSwitcher()[0];
		unset( $GLOBALS['sitepress'] );

		return [ $item['url'], $item['home_url'], $item['title'] ];
	}
}
