<?php

declare(strict_types=1);

namespace Tests\Unit\WPForms;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Parisek\TimberKit\WPForms\AttachmentSizeGuard;
use PHPUnit\Framework\TestCase;

/**
 * A WPForms notification with large uploads attached can exceed the mail
 * server's size limit. The server then rejects the whole message, so no
 * recipient gets the entry. The guard drops the attachments above a limit
 * and tells the recipient where the files are.
 */
class AttachmentSizeGuardTest extends TestCase {

	/** @var string[] */
	private array $files = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		AttachmentSizeGuard::reset_for_tests();
		Functions\when( 'admin_url' )->alias(
			static fn ( string $path = '' ): string => 'https://example.test/wp-admin/' . $path
		);
		Functions\when( 'determine_locale' )->justReturn( 'en_US' );
	}

	protected function tearDown(): void {
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		AttachmentSizeGuard::reset_for_tests();
		Monkey\tearDown();
		parent::tearDown();
	}

	private function file_of( int $bytes ): string {
		$file = (string) tempnam( sys_get_temp_dir(), 'tk-asg-' );
		file_put_contents( $file, str_repeat( 'x', $bytes ) );
		$this->files[] = $file;

		return $file;
	}

	private function email( int $entry_id = 42, string $template = 'none' ): object {
		return new class( $entry_id, $template ) {
			public function __construct( public int $entry_id, private string $template ) {
			}

			public function get_current_template(): string {
				return $this->template;
			}
		};
	}

	/**
	 * @param string[] $attachments
	 * @return array<string, mixed>
	 */
	private function data( array $attachments ): array {
		return array(
			'to'          => 'office@example.test',
			'subject'     => 'New entry',
			'message'     => '{all_fields}',
			'headers'     => '',
			'attachments' => $attachments,
		);
	}

	private function limit( int $bytes ): void {
		Filters\expectApplied( 'timber_kit_wpforms_attachment_max_bytes' )->andReturn( $bytes );
	}

	public function test_register_hooks_the_email_data_filter_after_wpforms_attaches_files(): void {
		$calls = array();
		Functions\when( 'add_filter' )->alias(
			function ( string $tag, $callback, int $priority = 10, int $args = 1 ) use ( &$calls ) {
				$calls[] = array( $tag, $priority, $args );
				return true;
			}
		);

		AttachmentSizeGuard::register();
		AttachmentSizeGuard::register();

		// WPForms adds the uploads at priority 20 (FileUploadAttachment).
		$this->assertSame( array( array( 'wpforms_emails_send_email_data', 99, 2 ) ), $calls );
	}

	public function test_default_limit_is_twenty_megabytes(): void {
		$this->assertSame( 20 * 1024 * 1024, AttachmentSizeGuard::DEFAULT_MAX_BYTES );
	}

	public function test_attachments_within_the_limit_stay(): void {
		$this->limit( 100 );
		$data = $this->data( array( $this->file_of( 60 ), $this->file_of( 40 ) ) );

		$this->assertSame( $data, AttachmentSizeGuard::filter_email_data( $data, $this->email() ) );
	}

	public function test_attachments_over_the_limit_are_dropped_and_the_notice_comes_first(): void {
		$this->limit( 100 );
		$data = $this->data( array( $this->file_of( 60 ), $this->file_of( 41 ) ) );

		$result = AttachmentSizeGuard::filter_email_data( $data, $this->email( 42 ) );

		$this->assertSame( array(), $result['attachments'] );
		$this->assertStringEndsWith( "\r\n\r\n{all_fields}", $result['message'] );
		$this->assertStringContainsString(
			'https://example.test/wp-admin/admin.php?page=wpforms-entries&view=details&entry_id=42',
			$result['message']
		);
		$this->assertSame( $data['to'], $result['to'] );
		$this->assertSame( $data['subject'], $result['subject'] );
	}

	public function test_the_plain_text_template_gets_no_markup(): void {
		$this->limit( 10 );

		$result = AttachmentSizeGuard::filter_email_data( $this->data( array( $this->file_of( 11 ) ) ), $this->email( 42, 'none' ) );

		$this->assertStringNotContainsString( '<', $result['message'] );
	}

	public function test_an_html_template_gets_a_short_link_and_a_bold_lead(): void {
		$this->limit( 10 );

		$result = AttachmentSizeGuard::filter_email_data( $this->data( array( $this->file_of( 11 ) ) ), $this->email( 42, 'classic' ) );

		$this->assertStringContainsString( '<strong>', $result['message'] );
		$this->assertMatchesRegularExpression(
			'#<a href="https://example\.test/wp-admin/admin\.php\?page=wpforms-entries&amp;view=details&amp;entry_id=42">[^<]+</a>#',
			$result['message']
		);
	}

	public function test_an_email_object_without_a_template_counts_as_plain_text(): void {
		$this->limit( 10 );
		$email           = new \stdClass();
		$email->entry_id = 42;

		$result = AttachmentSizeGuard::filter_email_data( $this->data( array( $this->file_of( 11 ) ) ), $email );

		$this->assertStringNotContainsString( '<', $result['message'] );
	}

	public function test_the_notice_is_czech_on_a_czech_site(): void {
		Functions\when( 'determine_locale' )->justReturn( 'cs_CZ' );
		$this->limit( 10 );

		$result = AttachmentSizeGuard::filter_email_data( $this->data( array( $this->file_of( 11 ) ) ), $this->email() );

		$this->assertStringContainsString( 'administraci webu', $result['message'] );
	}

	public function test_the_notice_is_german_on_a_german_site(): void {
		Functions\when( 'determine_locale' )->justReturn( 'de_DE_formal' );
		$this->limit( 10 );

		$result = AttachmentSizeGuard::filter_email_data( $this->data( array( $this->file_of( 11 ) ) ), $this->email( 42, 'classic' ) );

		$this->assertStringContainsString( '<strong>Die Anhänge sind nicht in dieser E-Mail.</strong>', $result['message'] );
		$this->assertStringContainsString( '>Eintrag öffnen</a>', $result['message'] );
	}

	public function test_the_notice_text_can_be_replaced(): void {
		$this->limit( 10 );
		Filters\expectApplied( 'timber_kit_wpforms_attachment_notice' )->andReturn( 'Custom notice' );

		$result = AttachmentSizeGuard::filter_email_data( $this->data( array( $this->file_of( 11 ) ) ), $this->email() );

		$this->assertSame( "Custom notice\r\n\r\n{all_fields}", $result['message'] );
	}

	public function test_without_an_entry_the_attachments_stay(): void {
		// With entries disabled the files exist only on disk; nobody can open them in wp-admin.
		$this->limit( 10 );
		$data = $this->data( array( $this->file_of( 11 ) ) );

		$this->assertSame( $data, AttachmentSizeGuard::filter_email_data( $data, $this->email( 0 ) ) );
	}

	public function test_a_limit_of_zero_turns_the_guard_off(): void {
		$this->limit( 0 );
		$data = $this->data( array( $this->file_of( 11 ) ) );

		$this->assertSame( $data, AttachmentSizeGuard::filter_email_data( $data, $this->email() ) );
	}

	public function test_a_missing_file_counts_as_zero_bytes(): void {
		$this->limit( 10 );
		$data = $this->data( array( '/nonexistent/file.pdf', $this->file_of( 5 ) ) );

		$this->assertSame( $data, AttachmentSizeGuard::filter_email_data( $data, $this->email() ) );
	}

	public function test_data_without_attachments_is_returned_unchanged(): void {
		$data = $this->data( array() );

		$this->assertSame( $data, AttachmentSizeGuard::filter_email_data( $data, $this->email() ) );
		$this->assertSame( 'x', AttachmentSizeGuard::filter_email_data( 'x', $this->email() ) );
	}
}
