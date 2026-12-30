<?php

declare(strict_types=1);

namespace Tests\Unit\Wpml;

use PHPUnit\Framework\TestCase;
use Tests\Wpml\Support\PluginCopy;

/**
 * The gate in front of the real-WPML suite: a missing copy is a skip with a
 * reason, a copy at another version is a refusal.
 */
class PluginCopyTest extends TestCase {

	private const LOCK = __DIR__ . '/../../Wpml/plugins.lock';

	private string $dir;

	protected function setUp(): void {
		parent::setUp();
		$this->dir = sys_get_temp_dir() . '/tk-plugin-copy-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir );
	}

	protected function tearDown(): void {
		foreach ( PluginCopy::MAIN_FILES as $slug => $file ) {
			@unlink( "{$this->dir}/$slug/$file" );
			@rmdir( "{$this->dir}/$slug" );
		}
		@rmdir( $this->dir );
		parent::tearDown();
	}

	/**
	 * @param array<string, string|null> $overrides Slug => version; null leaves the plugin out.
	 */
	private function writeCopy( string $profile, array $overrides = [] ): void {
		$lock = json_decode( (string) file_get_contents( self::LOCK ), true );
		foreach ( array_merge( $lock[ $profile ], $overrides ) as $slug => $version ) {
			if ( null === $version ) {
				continue;
			}
			mkdir( "{$this->dir}/$slug" );
			file_put_contents( "{$this->dir}/$slug/" . PluginCopy::MAIN_FILES[ $slug ], "<?php\n/**\n * Plugin Name: X\n * Version:           $version\n */\n" );
		}
	}

	public function test_ok_when_all_four_versions_match(): void {
		$this->writeCopy( 'wpml6' );

		$status = ( new PluginCopy( self::LOCK, 'wpml6', $this->dir ) )->status();

		self::assertSame( [ 'state' => 'ok', 'reason' => '' ], $status );
	}

	public function test_missing_directory_is_missing(): void {
		$status = ( new PluginCopy( self::LOCK, 'wpml6', $this->dir . '/none' ) )->status();

		self::assertSame( 'missing', $status['state'] );
		self::assertStringContainsString( 'scripts/wpml-plugins-sync.sh wpml6', $status['reason'] );
	}

	public function test_one_missing_plugin_is_named(): void {
		$this->writeCopy( 'wpml6', [ 'acfml' => null ] );

		$status = ( new PluginCopy( self::LOCK, 'wpml6', $this->dir ) )->status();

		self::assertSame( 'missing', $status['state'] );
		self::assertStringContainsString( 'acfml', $status['reason'] );
	}

	public function test_wrong_version_names_both(): void {
		$this->writeCopy( 'wpml6', [ 'sitepress-multilingual-cms' => '5.4.2' ] );

		$status = ( new PluginCopy( self::LOCK, 'wpml6', $this->dir ) )->status();

		self::assertSame( 'mismatch', $status['state'] );
		self::assertStringContainsString( '6.0.1', $status['reason'] );
		self::assertStringContainsString( '5.4.2', $status['reason'] );
	}

	public function test_unknown_profile_is_a_mismatch(): void {
		$status = ( new PluginCopy( self::LOCK, 'wpml4', $this->dir ) )->status();

		self::assertSame( 'mismatch', $status['state'] );
		self::assertStringContainsString( 'wpml5, wpml6', $status['reason'] );
	}
}
