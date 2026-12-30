<?php

declare(strict_types=1);

namespace Tests\Unit\Wpml;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use Tests\Support\Wpml\FakeWpml;
use Tests\Support\Wpml\WpmlContract;

/**
 * The fake's side of the contract. Real WPML runs the same tests in
 * Tests\Wpml\RealWpmlContractTest.
 */
class FakeWpmlContractTest extends TestCase {

	use WpmlContract;

	private FakeWpml $wpml;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		$this->wpml = FakeWpml::install();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	protected function contractPair(): array {
		$ids = array( 'cs' => 10, 'en' => 11 );
		$this->wpml->link( 'post_page', $ids );

		return $ids;
	}

	protected function contractSingle(): int {
		$this->wpml->link( 'post_page', array( 'cs' => 20 ) );

		return 20;
	}
}
