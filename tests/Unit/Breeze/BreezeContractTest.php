<?php

declare(strict_types=1);

namespace Tests\Unit\Breeze;

use Parisek\TimberKit\Breeze\WarmupSitemap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks every Breeze symbol the kit uses against the real plugin source.
 *
 * The unit suite runs against stubs. A stub written from the same wrong
 * assumption as the code agrees with it: the tail tick called a global
 * `Breeze_Cache_Preloader` that no Breeze release declares, and the global stub
 * kept CI green (#291). This test reads Breeze itself.
 *
 * It only reads files; it does not boot WordPress or load Breeze. Point
 * TIMBERKIT_BREEZE_DIR at an unpacked plugin (the directory that holds
 * breeze.php). Without it the test skips; TIMBERKIT_REQUIRE_BREEZE turns that
 * skip into a failure, so the CI job cannot pass by not finding the plugin.
 */
class BreezeContractTest extends TestCase {

	private static string $source = '';

	private static string $dir = '';

	protected function setUp(): void {
		parent::setUp();

		$dir = (string) getenv( 'TIMBERKIT_BREEZE_DIR' );
		if ( '' === $dir || ! is_file( $dir . '/breeze.php' ) ) {
			if ( '' !== (string) getenv( 'TIMBERKIT_REQUIRE_BREEZE' ) ) {
				$this->fail( 'TIMBERKIT_REQUIRE_BREEZE is set, but TIMBERKIT_BREEZE_DIR does not point at an unpacked Breeze plugin.' );
			}
			$this->markTestSkipped( 'Set TIMBERKIT_BREEZE_DIR to an unpacked Breeze plugin to run the contract test.' );
		}

		if ( self::$dir !== $dir ) {
			self::$dir    = $dir;
			self::$source = self::readPhp( $dir );
		}
	}

	public function test_the_preloader_class_the_tail_tick_calls_exists_in_breeze(): void {
		$class = ( new \ReflectionClassConstant( WarmupSitemap::class, 'PRELOADER_CLASS' ) )->getValue();
		$this->assertIsString( $class );

		$pos       = (int) strrpos( $class, '\\' );
		$namespace = substr( $class, 0, $pos );
		$short     = substr( $class, $pos + 1 );

		$file = self::findClassFile( self::$dir, $namespace, $short );
		$this->assertNotNull( $file, sprintf( 'Breeze declares no class %s.', $class ) );

		$this->assertMatchesRegularExpression(
			'/public\s+static\s+function\s+preload_url\s*\(\s*string\s+\$url\s*(,[^)]*=[^)]*)?\)/',
			(string) file_get_contents( (string) $file ),
			sprintf( '%s::preload_url() must stay public static, take a string URL first, and need no second argument.', $class )
		);
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function literals(): iterable {
		yield 'option the brake and the health check read' => array( "'breeze_preload_queue'" );
		yield 'option the health check reads'               => array( "'breeze_preload_last_warm'" );
		yield 'filter the sitemap feed hooks'               => array( "'breeze_preload_urls'" );
		yield 'action the purge commands fire'              => array( "'breeze_clear_all_cache'" );
		yield 'config key the server headers read'          => array( "'breeze_custom_headers'" );
		yield 'option the server headers write'             => array( 'breeze_custom_headers_allow' );
		yield 'constant the detection reads'                => array( "'BREEZE_VERSION'" );
		yield 'function the detection reads'                => array( 'function breeze_get_option(' );
		yield 'filter the ad parameters hook'               => array( "'breeze_ignored_query_strings_list'" );
		yield 'class the ad parameters read'                => array( 'class Breeze_Query_Strings_Rules' );
		yield 'list the ad parameters read'                 => array( 'public $ignored_list = array(' );
		yield 'class the detection reads'                   => array( 'class Breeze_Admin' );
	}

	#[DataProvider( 'literals' )]
	public function test_breeze_still_uses_the_name( string $literal ): void {
		$this->assertStringContainsString( $literal, self::$source, sprintf( 'Breeze no longer contains %s.', $literal ) );
	}

	private static function readPhp( string $dir ): string {
		$source = '';
		foreach ( self::phpFiles( $dir ) as $file ) {
			$source .= (string) file_get_contents( $file ) . "\n";
		}

		return $source;
	}

	/**
	 * @return list<string>
	 */
	private static function phpFiles( string $dir ): array {
		$files = array();
		$it    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			$path = $file->getPathname();
			// Bundled libraries (Action Scheduler and others) are not Breeze's API.
			if ( str_ends_with( $path, '.php' ) && ! str_contains( $path, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR ) ) {
				$files[] = $path;
			}
		}
		sort( $files );

		return $files;
	}

	private static function findClassFile( string $dir, string $namespace, string $short ): ?string {
		foreach ( self::phpFiles( $dir ) as $file ) {
			$declared_namespace = '';
			$tokens             = \PhpToken::tokenize( (string) file_get_contents( $file ) );
			$count              = count( $tokens );
			for ( $i = 0; $i < $count; $i++ ) {
				if ( $tokens[ $i ]->is( T_NAMESPACE ) ) {
					$declared_namespace = '';
					for ( $j = $i + 1; $j < $count && ! $tokens[ $j ]->is( array( ';', '{' ) ); $j++ ) {
						if ( ! $tokens[ $j ]->isIgnorable() ) {
							$declared_namespace .= $tokens[ $j ]->text;
						}
					}
				}
				if ( $tokens[ $i ]->is( T_CLASS ) ) {
					for ( $j = $i + 1; $j < $count && $tokens[ $j ]->isIgnorable(); $j++ ) {
					}
					if ( $j < $count && $tokens[ $j ]->is( T_STRING ) && $short === $tokens[ $j ]->text && $namespace === $declared_namespace ) {
						return $file;
					}
				}
			}
		}

		return null;
	}
}
