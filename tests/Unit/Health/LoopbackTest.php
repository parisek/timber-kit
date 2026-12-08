<?php

declare(strict_types=1);

namespace Tests\Unit\Health;

use Brain\Monkey\Filters;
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
}
