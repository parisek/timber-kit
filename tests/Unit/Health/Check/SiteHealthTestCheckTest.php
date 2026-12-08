<?php

declare(strict_types=1);

namespace Tests\Unit\Health\Check;

use Parisek\TimberKit\Health\Check\SiteHealthTestCheck;
use Parisek\TimberKit\Health\HealthCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Unit\Health\HealthTestCase;

class SiteHealthTestCheckTest extends HealthTestCase {

	private function check( array $result ): SiteHealthTestCheck {
		return new SiteHealthTestCheck(
			'resizer_formats',
			'The image resizer can decode every uploadable format',
			'performance',
			HealthCheck::METHOD_EFFECT,
			static fn (): array => $result
		);
	}

	public function test_identity(): void {
		$check = $this->check( array() );

		$this->assertSame( 'resizer_formats', $check->id() );
		$this->assertSame( 'The image resizer can decode every uploadable format', $check->label() );
		$this->assertSame( 'performance', $check->category() );
		$this->assertSame( HealthCheck::METHOD_EFFECT, $check->method() );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function statuses(): array {
		return array(
			'good'        => array( 'good', 'good' ),
			'recommended' => array( 'recommended', 'recommended' ),
			'critical'    => array( 'critical', 'critical' ),
			'unknown'     => array( 'weird', 'recommended' ),
			'missing'     => array( '', 'recommended' ),
		);
	}

	#[DataProvider( 'statuses' )]
	public function test_status_maps_onto_a_result( string $status, string $expected ): void {
		$result = $this->check( array( 'status' => $status, 'description' => '<p>x</p>' ) )->run();

		$this->assertSame( $expected, $result->status() );
	}

	public function test_description_becomes_plain_text(): void {
		$result = $this->check(
			array(
				'status'      => 'recommended',
				'description' => '<p>Formats: image/heic, image/avif &amp; more.</p>',
			)
		)->run();

		$this->assertSame( 'Formats: image/heic, image/avif & more.', $result->summary() );
	}

	public function test_actions_pass_through_for_a_finding(): void {
		$result = $this->check(
			array(
				'status'      => 'recommended',
				'description' => '<p>x</p>',
				'actions'     => '<p><a href="#">Manage plugin</a></p>',
			)
		)->run();

		$this->assertSame( '<p><a href="#">Manage plugin</a></p>', $result->actions() );
	}
}
