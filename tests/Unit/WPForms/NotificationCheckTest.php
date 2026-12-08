<?php

declare(strict_types=1);

namespace Tests\Unit\WPForms;

use Brain\Monkey\Functions;
use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\WPForms\Health\NotificationCheck;
use Parisek\TimberKit\WPForms\WPFormsSite;
use Tests\Unit\Health\HealthTestCase;

class NotificationCheckTest extends HealthTestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( '__' )->returnArg();
	}

	/**
	 * @param list<array{id: int, title: string, data: array<string, mixed>}> $forms
	 */
	private function site( array $forms ): WPFormsSite {
		$site = $this->createStub( WPFormsSite::class );
		$site->method( 'forms' )->willReturn( $forms );
		$site->method( 'ownDomains' )->willReturn( array( 'example.cz' ) );
		$site->method( 'adminEmail' )->willReturn( 'admin@example.cz' );
		$site->method( 'maxUploadBytes' )->willReturn( 8 * 1024 * 1024 );

		return $site;
	}

	/** @return list<array{id: int, title: string, data: array<string, mixed>}> */
	private function foreignForm(): array {
		return array(
			array(
				'id'    => 125,
				'title' => 'Kontakt',
				'data'  => array(
					'fields'   => array( 3 => array( 'type' => 'file-upload', 'max_size' => '15', 'max_file_number' => '40' ) ),
					'settings' => array(
						'notification_enable' => '1',
						'notifications'       => array(
							1 => array(
								'notification_name'             => 'Default Notification',
								'email'                         => 'info@example.cz, {field_id="5"}',
								'sender_address'                => 'noreply@oekoplan.cz',
								'replyto'                       => '',
								'file_upload_attachment_enable' => '1',
								'file_upload_attachment_fields' => array( 3 ),
							),
						),
					),
				),
			),
		);
	}

	public function test_each_rule_has_its_own_id_so_a_project_can_drop_one(): void {
		$ids = array_map(
			fn ( string $rule ): string => ( new NotificationCheck( $rule, $this->site( array() ) ) )->id(),
			NotificationCheck::RULES
		);

		$this->assertSame(
			array(
				'wpforms_notification_sender_domain',
				'wpforms_notification_reply_to',
				'wpforms_notification_shared_recipients',
				'wpforms_attachment_size',
			),
			$ids
		);
	}

	public function test_an_unknown_rule_is_refused(): void {
		$this->expectException( \InvalidArgumentException::class );
		new NotificationCheck( 'nope', $this->site( array() ) );
	}

	public function test_every_rule_is_good_without_findings(): void {
		foreach ( NotificationCheck::RULES as $rule ) {
			$check = new NotificationCheck( $rule, $this->site( array() ) );
			$this->assertSame( 'good', $check->run()->status(), $rule );
			$this->assertSame( HealthCheck::METHOD_CONFIG, $check->method() );
			$this->assertSame( 'timber-kit', $check->category() );
		}
	}

	public function test_every_rule_recommends_a_fix_and_names_the_form(): void {
		foreach ( NotificationCheck::RULES as $rule ) {
			$result = ( new NotificationCheck( $rule, $this->site( $this->foreignForm() ) ) )->run();
			$this->assertSame( 'recommended', $result->status(), $rule );
			$this->assertStringContainsString( 'Kontakt (#125)', $result->summary(), $rule );
			$this->assertStringContainsString( 'health_checks()', $result->summary(), $rule );
		}
	}

	public function test_sender_rule_names_the_allow_list_filter(): void {
		$result = ( new NotificationCheck( NotificationCheck::SENDER_DOMAIN, $this->site( $this->foreignForm() ) ) )->run();

		$this->assertStringContainsString( 'timber_kit_wpforms_allowed_sender_domains', $result->summary() );
	}
}
