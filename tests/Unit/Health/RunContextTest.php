<?php

declare(strict_types=1);

namespace Tests\Unit\Health;

use Brain\Monkey\Functions;
use Parisek\TimberKit\Health\RunContext;

class RunContextTest extends HealthTestCase {

	public function test_context_names_the_php_that_ran_the_checks(): void {
		Functions\when( 'get_bloginfo' )->justReturn( '7.1.5' );

		$context = RunContext::collect();

		$this->assertSame( PHP_SAPI, $context['sapi'] );
		$this->assertSame( PHP_VERSION, $context['php'] );
		$this->assertSame( '7.1.5', $context['wordpress'] );
		$this->assertContains( $context['image_backend'], array( 'imagick', 'gd', 'none' ) );
	}

	public function test_image_formats_are_a_known_subset(): void {
		$image = RunContext::imageBackend();

		$this->assertSame( array(), array_diff( $image['formats'], array( 'AVIF', 'WEBP', 'HEIC', 'JPEG', 'PNG' ) ) );
		if ( 'none' === $image['backend'] ) {
			$this->assertSame( array(), $image['formats'] );
		}
	}
}
