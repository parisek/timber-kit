<?php

declare(strict_types=1);

namespace Tests\Unit\StarterBase;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Parisek\TimberKit\Health\HealthCheck;
use Tests\Unit\StarterBaseTestCase;

/**
 * health_check_set(): the one list of the kit's checks, read by Site Health
 * and by `wp timber-kit health`. The three tests that predate the board run
 * under their own flags, with or without $site_health.
 */
class HealthCheckSetTest extends StarterBaseTestCase {

	private const STANDALONE = array( 'speculation_rules_redundant', 'resizer_formats', 'duplicate_security_headers' );

	protected function setUp(): void {
		parent::setUp();
		Functions\when( '__' )->returnArg();
	}

	/**
	 * @param array<string, mixed> $flags
	 * @return list<string>
	 */
	private function ids( array $flags ): array {
		return array_keys( $this->createStarterBase( $flags )->health_check_set() );
	}

	public function test_without_the_board_only_the_standalone_tests_run(): void {
		$ids = $this->ids( array( 'site_health' => false, 'security_headers' => true ) );

		$this->assertSame( self::STANDALONE, $ids );
	}

	public function test_the_board_adds_its_defaults_to_the_standalone_tests(): void {
		$ids = $this->ids( array( 'site_health' => true, 'security_headers' => true ) );

		$this->assertContains( 'xmlrpc_disabled', $ids );
		foreach ( self::STANDALONE as $id ) {
			$this->assertContains( $id, $ids );
		}
	}

	public function test_duplicate_headers_need_the_theme_to_send_the_headers(): void {
		$ids = $this->ids( array( 'site_health' => false, 'security_headers' => false ) );

		$this->assertSame( array( 'speculation_rules_redundant', 'resizer_formats' ), $ids );
	}

	public function test_each_standalone_test_follows_its_own_flag(): void {
		$ids = $this->ids(
			array(
				'site_health'                             => false,
				'security_headers'                        => true,
				'warn_speculation_rules_plugin_redundant' => false,
				'resizer_format_health'                   => false,
				'warn_duplicate_security_headers'         => false,
			)
		);

		$this->assertSame( array(), $ids );
	}

	public function test_project_override_and_filter_see_the_standalone_tests(): void {
		$seen = array();
		Filters\expectApplied( 'timber_kit_health_checks' )->once()->andReturnUsing(
			function ( array $checks ) use ( &$seen ): array {
				$seen = array_keys( $checks );
				unset( $checks['resizer_formats'] );
				return $checks;
			}
		);

		$set = $this->createStarterBase( array( 'site_health' => false, 'security_headers' => false ) )->health_check_set();

		$this->assertSame( array( 'speculation_rules_redundant', 'resizer_formats' ), $seen );
		$this->assertSame( array( 'speculation_rules_redundant' ), array_keys( $set ) );
	}

	public function test_anything_that_is_not_a_check_is_dropped(): void {
		Filters\expectApplied( 'timber_kit_health_checks' )->once()->andReturnUsing(
			static fn ( array $checks ): array => $checks + array( 'bogus' => 'not a check' )
		);

		$set = $this->createStarterBase( array( 'site_health' => false ) )->health_check_set();

		$this->assertArrayNotHasKey( 'bogus', $set );
		$this->assertContainsOnlyInstancesOf( HealthCheck::class, $set );
	}

	public function test_site_status_tests_carry_the_standalone_tests_under_the_board_prefix(): void {
		$tests = $this->createStarterBase( array( 'site_health' => false, 'security_headers' => true ) )
			->site_health_register_checks( array( 'direct' => array(), 'async' => array() ) );

		$this->assertSame(
			array(
				'timber_kit_health_speculation_rules_redundant',
				'timber_kit_health_resizer_formats',
				'timber_kit_health_duplicate_security_headers',
			),
			array_keys( $tests['direct'] )
		);
	}
}
