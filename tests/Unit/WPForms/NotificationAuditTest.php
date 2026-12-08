<?php

declare(strict_types=1);

namespace Tests\Unit\WPForms;

use Parisek\TimberKit\WPForms\NotificationAudit;
use PHPUnit\Framework\TestCase;

/**
 * The rules behind the WPForms notification Site Health checks. Pure: forms in,
 * findings out. Measured on the fleet on 2026-12-08: 17 forms on 11 sites sent
 * as another company's noreply address, three of them with no Reply-To, so the
 * office's replies to a lead went to that address.
 */
class NotificationAuditTest extends TestCase {

	private function audit(): NotificationAudit {
		return new NotificationAudit( array( 'example.cz' ), 'admin@agency.test' );
	}

	/**
	 * @param array<int|string, array<string, mixed>> $notifications
	 * @param array<int|string, array<string, mixed>> $fields
	 * @return list<array{id: int, title: string, data: array<string, mixed>}>
	 */
	private function form( array $notifications, array $fields = array(), string $enable = '1' ): array {
		return array(
			array(
				'id'    => 7,
				'title' => 'Contact',
				'data'  => array(
					'fields'   => $fields,
					'settings' => array(
						'notification_enable' => $enable,
						'notifications'       => $notifications,
					),
				),
			),
		);
	}

	/** @return array<string, mixed> */
	private function notification( array $overrides = array() ): array {
		return array_merge(
			array(
				'notification_name' => 'Office',
				'email'             => 'info@example.cz',
				'sender_address'    => 'noreply@example.cz',
				'replyto'           => '{field_id="5"}',
			),
			$overrides
		);
	}

	public function test_own_sender_passes(): void {
		$this->assertSame( array(), $this->audit()->foreignSenders( $this->form( array( 1 => $this->notification() ) ) ) );
	}

	public function test_foreign_sender_is_reported_with_form_and_notification(): void {
		$found = $this->audit()->foreignSenders(
			$this->form( array( 1 => $this->notification( array( 'sender_address' => 'noreply@oekoplan.cz' ) ) ) )
		);

		$this->assertCount( 1, $found );
		$this->assertStringContainsString( 'Contact (#7)', $found[0] );
		$this->assertStringContainsString( 'Office', $found[0] );
		$this->assertStringContainsString( 'noreply@oekoplan.cz', $found[0] );
	}

	public function test_a_subdomain_of_an_own_domain_is_own(): void {
		$found = $this->audit()->foreignSenders(
			$this->form( array( 1 => $this->notification( array( 'sender_address' => 'web@mail.example.cz' ) ) ) )
		);

		$this->assertSame( array(), $found );
	}

	public function test_domain_compare_ignores_case_and_spaces(): void {
		$found = $this->audit()->foreignSenders(
			$this->form( array( 1 => $this->notification( array( 'sender_address' => ' NoReply@Example.CZ ' ) ) ) )
		);

		$this->assertSame( array(), $found );
	}

	public function test_admin_email_tag_and_empty_sender_resolve_to_the_admin_address(): void {
		$found = $this->audit()->foreignSenders(
			$this->form(
				array(
					1 => $this->notification( array( 'sender_address' => '{admin_email}' ) ),
					2 => $this->notification( array( 'sender_address' => '' ) ),
				)
			)
		);

		$this->assertCount( 2, $found );
		$this->assertStringContainsString( 'admin@agency.test', $found[0] );
	}

	public function test_a_sender_from_another_smart_tag_is_not_judged(): void {
		$found = $this->audit()->foreignSenders(
			$this->form( array( 1 => $this->notification( array( 'sender_address' => '{field_id="5"}' ) ) ) )
		);

		$this->assertSame( array(), $found );
	}

	public function test_disabled_notifications_are_skipped(): void {
		$foreign = array( 'sender_address' => 'noreply@oekoplan.cz' );

		$this->assertSame( array(), $this->audit()->foreignSenders( $this->form( array( 1 => $this->notification( $foreign ) ), array(), '0' ) ) );
		$this->assertSame(
			array(),
			$this->audit()->foreignSenders( $this->form( array( 1 => $this->notification( $foreign + array( 'enable' => '0' ) ) ) ) )
		);
	}

	public function test_empty_reply_to_with_a_noreply_sender_loses_replies(): void {
		$found = $this->audit()->lostReplies(
			$this->form( array( 1 => $this->notification( array( 'replyto' => '' ) ) ) )
		);

		$this->assertCount( 1, $found );
		$this->assertStringContainsString( 'noreply@example.cz', $found[0] );
	}

	public function test_empty_reply_to_with_a_foreign_sender_loses_replies(): void {
		$found = $this->audit()->lostReplies(
			$this->form( array( 1 => $this->notification( array( 'replyto' => ' ', 'sender_address' => 'info@other.test' ) ) ) )
		);

		$this->assertCount( 1, $found );
	}

	public function test_empty_reply_to_with_a_real_own_mailbox_is_fine(): void {
		$found = $this->audit()->lostReplies(
			$this->form( array( 1 => $this->notification( array( 'replyto' => '', 'sender_address' => 'info@example.cz' ) ) ) )
		);

		$this->assertSame( array(), $found );
	}

	public function test_no_reply_with_a_hyphen_counts_as_noreply(): void {
		$found = $this->audit()->lostReplies(
			$this->form( array( 1 => $this->notification( array( 'replyto' => '', 'sender_address' => 'no-reply@example.cz' ) ) ) )
		);

		$this->assertCount( 1, $found );
	}

	public function test_a_filled_reply_to_passes(): void {
		$this->assertSame( array(), $this->audit()->lostReplies( $this->form( array( 1 => $this->notification() ) ) ) );
	}

	public function test_one_notification_for_office_and_visitor_is_reported(): void {
		$found = $this->audit()->sharedRecipients(
			$this->form( array( 1 => $this->notification( array( 'email' => "info@example.cz,\u{00A0}{field_id=\"5\"}" ) ) ) )
		);

		$this->assertCount( 1, $found );
	}

	public function test_separate_office_and_visitor_notifications_pass(): void {
		$found = $this->audit()->sharedRecipients(
			$this->form(
				array(
					1 => $this->notification(),
					2 => $this->notification( array( 'email' => '{field_id="5"}' ) ),
				)
			)
		);

		$this->assertSame( array(), $found );
	}

	public function test_admin_email_tag_with_the_visitor_counts_as_shared(): void {
		$found = $this->audit()->sharedRecipients(
			$this->form( array( 1 => $this->notification( array( 'email' => '{admin_email}, {field_id="5"}' ) ) ) )
		);

		$this->assertCount( 1, $found );
	}

	public function test_attachments_that_can_exceed_the_limit_are_reported(): void {
		$fields = array( 3 => array( 'type' => 'file-upload', 'max_size' => '15', 'max_file_number' => '40' ) );
		$found  = $this->audit()->oversizedAttachments(
			$this->form( array( 1 => $this->notification( array( 'file_upload_attachment_enable' => '1', 'file_upload_attachment_fields' => array( 3 ) ) ) ), $fields ),
			20 * 1024 * 1024,
			8 * 1024 * 1024
		);

		$this->assertCount( 1, $found );
		$this->assertStringContainsString( '600 MB', $found[0] );
	}

	public function test_attachments_within_the_limit_pass(): void {
		$fields = array( 3 => array( 'type' => 'file-upload', 'max_size' => '5', 'max_file_number' => '2' ) );
		$found  = $this->audit()->oversizedAttachments(
			$this->form( array( 1 => $this->notification( array( 'file_upload_attachment_enable' => '1', 'file_upload_attachment_fields' => array( 3 ) ) ) ), $fields ),
			20 * 1024 * 1024,
			8 * 1024 * 1024
		);

		$this->assertSame( array(), $found );
	}

	public function test_an_empty_max_size_uses_the_server_upload_limit_and_one_file(): void {
		$fields = array( 3 => array( 'type' => 'file-upload', 'max_size' => '' ) );
		$found  = $this->audit()->oversizedAttachments(
			$this->form( array( 1 => $this->notification( array( 'file_upload_attachment_enable' => '1', 'file_upload_attachment_fields' => array( 3 ) ) ) ), $fields ),
			20 * 1024 * 1024,
			64 * 1024 * 1024
		);

		$this->assertCount( 1, $found );
	}

	public function test_a_notification_without_attachments_passes(): void {
		$fields = array( 3 => array( 'type' => 'file-upload', 'max_size' => '100', 'max_file_number' => '10' ) );

		$this->assertSame(
			array(),
			$this->audit()->oversizedAttachments( $this->form( array( 1 => $this->notification() ), $fields ), 20 * 1024 * 1024, 8 * 1024 * 1024 )
		);
	}

	public function test_only_the_upload_fields_the_notification_attaches_count(): void {
		$fields = array(
			3 => array( 'type' => 'file-upload', 'max_size' => '5', 'max_file_number' => '1' ),
			4 => array( 'type' => 'file-upload', 'max_size' => '100', 'max_file_number' => '10' ),
		);
		$found  = $this->audit()->oversizedAttachments(
			$this->form( array( 1 => $this->notification( array( 'file_upload_attachment_enable' => '1', 'file_upload_attachment_fields' => array( 3 ) ) ) ), $fields ),
			20 * 1024 * 1024,
			8 * 1024 * 1024
		);

		$this->assertSame( array(), $found );
	}

	public function test_attachments_on_with_no_field_selected_attach_nothing(): void {
		$fields = array( 3 => array( 'type' => 'file-upload', 'max_size' => '100', 'max_file_number' => '10' ) );
		$found  = $this->audit()->oversizedAttachments(
			$this->form( array( 1 => $this->notification( array( 'file_upload_attachment_enable' => '1' ) ) ), $fields ),
			20 * 1024 * 1024,
			8 * 1024 * 1024
		);

		$this->assertSame( array(), $found );
	}
}
