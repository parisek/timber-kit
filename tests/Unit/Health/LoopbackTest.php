<?php

declare(strict_types=1);

namespace Tests\Unit\Health;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Parisek\TimberKit\Health\Loopback;

class LoopbackTest extends HealthTestCase {

	public function test_args_do_not_verify_the_certificate_of_the_site_itself_by_default(): void {
		$this->assertSame(
			array( 'timeout' => 5, 'sslverify' => false ),
			Loopback::args()
		);
	}

	public function test_args_follow_the_core_https_local_ssl_verify_filter(): void {
		Filters\expectApplied( 'https_local_ssl_verify' )->once()->with( false )->andReturn( true );

		$this->assertTrue( Loopback::args()['sslverify'] );
	}

	public function test_args_merge_the_request_specific_options(): void {
		$this->assertSame(
			array( 'timeout' => 5, 'sslverify' => false, 'redirection' => 0 ),
			Loopback::args( array( 'redirection' => 0 ) )
		);
	}

	public function test_cache_is_used_by_default(): void {
		$this->assertTrue( Loopback::useCache() );
	}

	public function test_cache_can_be_bypassed_for_a_fresh_measurement(): void {
		Filters\expectApplied( 'timber_kit_health_use_cache' )->once()->with( true )->andReturn( false );

		$this->assertFalse( Loopback::useCache() );
	}

	/**
	 * WP-CLI has no HTTPS request, so content_url() and the theme URI come out
	 * as http:// on an https site; the server then answers 301.
	 */
	public function test_url_takes_the_scheme_of_the_home_url_on_the_same_host(): void {
		Functions\when( 'home_url' )->justReturn( 'https://example.com/' );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );

		$this->assertSame( 'https://example.com/wp-content/a.css?x=1', Loopback::url( 'http://example.com/wp-content/a.css?x=1' ) );
		$this->assertSame( 'https://example.com/a.css', Loopback::url( 'https://example.com/a.css' ) );
	}

	public function test_url_keeps_another_host_and_an_http_home(): void {
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );

		Functions\when( 'home_url' )->justReturn( 'https://example.com/' );
		$this->assertSame( 'http://cdn.example.net/a.css', Loopback::url( 'http://cdn.example.net/a.css' ) );

		Functions\when( 'home_url' )->justReturn( 'http://example.test/' );
		$this->assertSame( 'http://example.test/a.css', Loopback::url( 'http://example.test/a.css' ) );
	}
}
