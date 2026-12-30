<?php

declare(strict_types=1);

namespace Tests\Unit\Breeze;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Parisek\TimberKit\Breeze\AdParameters;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Isolated: the class reads a file in WP_CONTENT_DIR and a Breeze stub class
 * that other tests expect to be absent.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class AdParametersTest extends TestCase {

	private string $dir = '';

	private string $file = '';

	/** @var callable|null The project's filter. */
	private $filter = null;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		require_once dirname( __DIR__, 2 ) . '/Fixtures/Breeze/Breeze_Query_Strings_Rules.php';
		$this->dir = sys_get_temp_dir() . '/timber-kit-ad-parameters-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir );
		$this->file = $this->dir . '/timber-kit-breeze-ad-parameters.json';
		AdParameters::reset_for_tests( $this->dir );
		Functions\when( 'is_multisite' )->justReturn( false );
		Functions\when( 'apply_filters' )->alias(
			fn ( string $hook, $value ) => 'timber_kit_breeze_ad_parameters' === $hook && null !== $this->filter ? ( $this->filter )( $value ) : $value
		);
		unset( $GLOBALS['wp_filter'] );
	}

	protected function tearDown(): void {
		if ( '' !== $this->file && is_file( $this->file ) ) {
			unlink( $this->file );
		}
		if ( is_dir( $this->dir ) ) {
			rmdir( $this->dir );
		}
		unset( $GLOBALS['wp_filter'] );
		Monkey\tearDown();
		parent::tearDown();
	}

	private function loadFromWpConfig(): void {
		require dirname( __DIR__, 3 ) . '/wp-config/breeze-ad-parameters.php';
	}

	/**
	 * What Breeze gets on the next request: the file is read again, and the
	 * project's filter does not exist yet.
	 *
	 * @return list<string>
	 */
	private function nextRequest(): array {
		$filter       = $this->filter;
		$this->filter = null;
		AdParameters::reset_for_tests( $this->dir );
		$this->loadFromWpConfig();
		$hook = $GLOBALS['wp_filter']['breeze_ignored_query_strings_list'][10]['timber_kit_ad_parameters'];
		$list = ( $hook['function'] )( AdParameters::breezeDefaults() );
		$this->filter = $filter;

		return $list;
	}

	public function test_the_file_adds_the_names_before_wordpress_loads(): void {
		$list = $this->nextRequest();

		$this->assertSame( array( 'gclid', 'utm_source', 'adid' ), array_slice( $list, 0, 3 ) );
		foreach ( array( 'hsa_acc', 'utm_id', 'li_fat_id', 'srsltid' ) as $name ) {
			$this->assertContains( $name, $list );
		}
		$this->assertTrue( AdParameters::isRegistered() );
	}

	public function test_hooks_registered_before_the_file_survive(): void {
		$GLOBALS['wp_filter'] = array( 'other' => array( 10 => array( 'x' ) ) );
		$this->loadFromWpConfig();

		$this->assertSame( array( 10 => array( 'x' ) ), $GLOBALS['wp_filter']['other'] );
	}

	public function test_a_list_that_is_not_an_array_is_returned_as_is(): void {
		$this->assertNull( AdParameters::extend( null ) );
	}

	public function test_a_project_filter_adds_and_excludes_names_from_the_next_request(): void {
		$this->loadFromWpConfig();
		// `adid` is Breeze's own name, `srsltid` is the kit's.
		$this->filter = static fn ( array $names ): array => array_merge( array_diff( $names, array( 'adid', 'srsltid' ) ), array( 'partner_id' ) );
		AdParameters::sync();

		$list = $this->nextRequest();

		$this->assertContains( 'partner_id', $list );
		$this->assertNotContains( 'adid', $list );
		$this->assertNotContains( 'srsltid', $list );
		$this->assertContains( 'gclid', $list );
		$this->assertContains( 'hsa_acc', $list );
	}

	public function test_no_filter_writes_no_file(): void {
		$this->loadFromWpConfig();
		AdParameters::sync();

		$this->assertFileDoesNotExist( $this->file );
	}

	public function test_removing_the_filter_removes_the_file(): void {
		$this->loadFromWpConfig();
		$this->filter = static fn ( array $names ): array => array_merge( $names, array( 'partner_id' ) );
		AdParameters::sync();
		$this->assertFileExists( $this->file );

		$this->filter = null;
		AdParameters::sync();

		$this->assertFileDoesNotExist( $this->file );
		$this->assertNotContains( 'partner_id', $this->nextRequest() );
	}

	public function test_an_unchanged_list_is_not_written_again(): void {
		$this->loadFromWpConfig();
		$this->filter = static fn ( array $names ): array => array_merge( $names, array( 'partner_id' ) );
		AdParameters::sync();
		// A rewrite swaps in a new file, so the inode tells.
		$inode = fileinode( $this->file );
		AdParameters::sync();
		clearstatcache();

		$this->assertSame( $inode, fileinode( $this->file ) );
	}

	public function test_nothing_is_stored_without_the_wp_config_line(): void {
		$this->filter = static fn ( array $names ): array => array_merge( $names, array( 'partner_id' ) );
		AdParameters::sync();

		$this->assertFileDoesNotExist( $this->file );
	}

	public function test_nothing_is_stored_on_a_network(): void {
		Functions\when( 'is_multisite' )->justReturn( true );
		$this->loadFromWpConfig();
		$this->filter = static fn ( array $names ): array => array_merge( $names, array( 'partner_id' ) );
		AdParameters::sync();

		$this->assertFileDoesNotExist( $this->file );
	}

	public function test_a_file_left_from_a_single_site_is_ignored_on_a_network(): void {
		file_put_contents( $this->file, '{"add":["partner_id"],"skip":["gclid"]}' );
		Functions\when( 'is_multisite' )->justReturn( true );

		$list = $this->nextRequest();

		$this->assertNotContains( 'partner_id', $list );
		$this->assertContains( 'gclid', $list );
	}

	public function test_loading_the_file_after_wordpress_started_registers_nothing(): void {
		// From functions.php, for example: Breeze has read its list already.
		define( 'WPINC', 'wp-includes' );
		$this->loadFromWpConfig();

		$this->assertFalse( AdParameters::isRegistered() );
		$this->assertArrayNotHasKey( 'wp_filter', $GLOBALS );
	}

	public function test_a_damaged_file_falls_back_to_the_defaults(): void {
		file_put_contents( $this->file, '{"add":"x","skip":[["gclid"],7' );

		$list = $this->nextRequest();

		$this->assertContains( 'gclid', $list );
		$this->assertContains( 'hsa_acc', $list );
	}

	public function test_a_filter_that_returns_no_array_changes_nothing(): void {
		$this->filter = static fn ( array $names ) => null;

		$this->assertContains( 'hsa_acc', AdParameters::wanted() );
	}
}
