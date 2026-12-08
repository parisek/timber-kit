<?php

declare(strict_types=1);

namespace Tests\Unit\StarterBase;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Parisek\TimberKit\StarterBase;
use Parisek\TimberKit\WPForms\AttachmentSizeGuard;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class WPFormsAttachmentSizeGuardSetupStarterBaseStub extends StarterBase {

	public function __construct() {
	}

	public function run_setup(): void {
		$this->setup_wpforms_attachment_size_guard();
	}

	public function set_flag( bool $value ): void {
		$this->wpforms_attachment_size_guard = $value;
	}
}

class WPFormsAttachmentSizeGuardSetupTest extends TestCase {

	/** @var string[] */
	private array $filters = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		AttachmentSizeGuard::reset_for_tests();
		$this->filters = array();
		Functions\when( 'add_filter' )->alias(
			function ( string $tag ) {
				$this->filters[] = $tag;
				return true;
			}
		);
	}

	protected function tearDown(): void {
		AttachmentSizeGuard::reset_for_tests();
		Monkey\tearDown();
		parent::tearDown();
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_flag_is_off_by_default(): void {
		define( 'WPFORMS_VERSION', '1.0.0' );

		( new WPFormsAttachmentSizeGuardSetupStarterBaseStub() )->run_setup();

		$this->assertNotContains( 'wpforms_emails_send_email_data', $this->filters );
	}

	#[PreserveGlobalState( false )]
	#[RunInSeparateProcess]
	public function test_flag_on_registers_the_guard(): void {
		define( 'WPFORMS_VERSION', '1.0.0' );

		$base = new WPFormsAttachmentSizeGuardSetupStarterBaseStub();
		$base->set_flag( true );
		$base->run_setup();

		$this->assertContains( 'wpforms_emails_send_email_data', $this->filters );
	}

	public function test_flag_on_without_wpforms_registers_nothing(): void {
		$base = new WPFormsAttachmentSizeGuardSetupStarterBaseStub();
		$base->set_flag( true );
		$base->run_setup();

		$this->assertNotContains( 'wpforms_emails_send_email_data', $this->filters );
	}
}
