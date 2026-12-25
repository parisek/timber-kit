<?php

declare(strict_types=1);

namespace Tests\Unit\Breeze\Health;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Parisek\TimberKit\Breeze\AdParameters;
use Parisek\TimberKit\Breeze\Health\AdParametersIgnored;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class AdParametersIgnoredTest extends TestCase {

	/** @var callable|null */
	private $early = null;

	/** @var callable|null */
	private $project = null;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		AdParameters::reset_for_tests( sys_get_temp_dir() . '/timber-kit-no-such-dir-' . bin2hex( random_bytes( 6 ) ) );
		define( 'ABSPATH', dirname( __DIR__, 5 ) . '/' );
		Functions\when( '__' )->returnArg();
		Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
		Functions\when( 'is_multisite' )->justReturn( false );
		Functions\when( 'apply_filters' )->alias(
			function ( string $hook, $value ) {
				$callback = array(
					'breeze_ignored_query_strings_list' => $this->early,
					'timber_kit_breeze_ad_parameters'   => $this->project,
				)[ $hook ] ?? null;

				return null === $callback ? $value : $callback( $value );
			}
		);
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wp_filter'] );
		Monkey\tearDown();
		parent::tearDown();
	}

	private function breeze( bool $cache = true ): void {
		define( 'WP_CACHE', $cache );
		require_once dirname( __DIR__, 3 ) . '/Fixtures/Breeze/Breeze_Query_Strings_Rules.php';
	}

	private function registerEarly(): void {
		AdParameters::registerEarly();
		$this->early = array( AdParameters::class, 'extend' );
	}

	public function test_missing_line_names_the_parameters_and_gives_the_line(): void {
		$this->breeze();
		$result = ( new AdParametersIgnored() )->run();

		$this->assertSame( 'recommended', $result->status() );
		$this->assertStringContainsString( 'hsa_acc', $result->summary() );
		$this->assertStringNotContainsString( 'gclid', $result->summary() );
		$this->assertStringContainsString( '/wp-config/breeze-ad-parameters.php', $result->actions() );
		$this->assertStringContainsString( 'is_readable( __DIR__ . ', $result->actions() );
	}

	public function test_the_loaded_file_is_good(): void {
		$this->breeze();
		$this->registerEarly();

		$this->assertSame( 'good', ( new AdParametersIgnored() )->run()->status() );
	}

	public function test_names_from_another_source_are_not_reported_as_good(): void {
		// A callback in the theme looks the same here, and Breeze never sees it.
		$this->breeze();
		$this->early = static fn ( array $names ): array => array_merge( $names, AdParameters::DEFAULT_NAMES, array( 'own' ) );

		$result = ( new AdParametersIgnored() )->run();

		$this->assertSame( 'recommended', $result->status() );
		$this->assertStringContainsString( 'cannot confirm', $result->summary() );
		$this->assertStringContainsString( '/wp-config/breeze-ad-parameters.php', $result->actions() );
	}

	public function test_a_project_change_that_was_not_stored_is_reported(): void {
		$this->breeze();
		$this->registerEarly();
		$this->project = static fn ( array $names ): array => array_diff( $names, array( 'adid' ) );

		$result = ( new AdParametersIgnored() )->run();

		$this->assertSame( 'recommended', $result->status() );
		$this->assertStringContainsString( 'wp-content', $result->summary() );
	}

	public function test_page_cache_off_is_good(): void {
		$this->breeze( false );

		$this->assertSame( 'good', ( new AdParametersIgnored() )->run()->status() );
	}

	public function test_a_breeze_that_drops_parameters_on_a_redirect_asks_for_an_update(): void {
		define( 'WP_CACHE', true );
		$this->registerEarly();

		$result = ( new AdParametersIgnored() )->run();

		$this->assertSame( 'recommended', $result->status() );
		$this->assertStringContainsString( '2.6.5', $result->summary() );
	}

	public function test_a_removed_name_that_is_still_stored_is_reported(): void {
		// The project dropped its own name, but the file could not be deleted.
		$dir = sys_get_temp_dir() . '/timber-kit-ad-stale-' . bin2hex( random_bytes( 6 ) );
		mkdir( $dir );
		file_put_contents( $dir . '/timber-kit-breeze-ad-parameters.json', '{"add":["partner_id"],"skip":[]}' );
		AdParameters::reset_for_tests( $dir );
		$this->breeze();
		$this->registerEarly();

		$result = ( new AdParametersIgnored() )->run();

		unlink( $dir . '/timber-kit-breeze-ad-parameters.json' );
		rmdir( $dir );
		$this->assertSame( 'recommended', $result->status() );
		$this->assertStringContainsString( 'wp-content', $result->summary() );
	}
}
