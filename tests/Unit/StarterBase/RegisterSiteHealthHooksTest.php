<?php

declare(strict_types=1);

namespace Tests\Unit\StarterBase;

use Brain\Monkey\Functions;
use Parisek\TimberKit\StarterBase;
use Tests\Unit\StarterBaseTestCase;

/**
 * Verifies that registerSiteHealthHooks() respects the $site_health flag
 * and the standalone tests (no board and no standalone test = no hooks;
 * either = site_status_tests filter registered).
 */
class RegisterSiteHealthHooksTest extends StarterBaseTestCase {

	private function invokeRegisterSiteHealthHooks( StarterBase $instance ): void {
		$method = ( new \ReflectionClass( StarterBase::class ) )->getMethod( 'registerSiteHealthHooks' );
		$method->invoke( $instance );
	}

	private function bareInstance( bool $site_health, bool $standalone = true ): StarterBase {
		$instance = ( new \ReflectionClass( StarterBase::class ) )->newInstanceWithoutConstructor();
		$values   = array(
			'site_health'                             => $site_health,
			'warn_speculation_rules_plugin_redundant' => $standalone,
			'resizer_format_health'                   => $standalone,
			'warn_duplicate_security_headers'         => $standalone,
		);
		foreach ( $values as $name => $value ) {
			( new \ReflectionClass( StarterBase::class ) )->getProperty( $name )->setValue( $instance, $value );
		}
		return $instance;
	}

	public function test_no_hooks_when_flag_off(): void {
		$filters = [];
		Functions\when( 'add_filter' )->alias( function ( $hook, ...$rest ) use ( &$filters ) {
			$filters[] = $hook;
		} );

		$this->invokeRegisterSiteHealthHooks( $this->bareInstance( false, false ) );

		$this->assertEmpty( $filters );
	}

	public function test_standalone_tests_register_the_filter_without_the_board(): void {
		Functions\when( '__' )->returnArg();
		$filters = [];
		Functions\when( 'add_filter' )->alias( function ( $hook, ...$rest ) use ( &$filters ) {
			$filters[] = $hook;
		} );

		$this->invokeRegisterSiteHealthHooks( $this->bareInstance( false ) );

		$this->assertSame( [ 'site_status_tests' ], $filters );
	}

	public function test_site_status_tests_filter_registered_when_flag_on(): void {
		$filters = [];
		Functions\when( 'add_filter' )->alias( function ( $hook, ...$rest ) use ( &$filters ) {
			$filters[] = $hook;
		} );

		$this->invokeRegisterSiteHealthHooks( $this->bareInstance( true ) );

		$this->assertSame( [ 'site_status_tests' ], $filters );
	}
}
