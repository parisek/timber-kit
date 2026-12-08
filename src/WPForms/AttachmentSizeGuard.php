<?php

declare(strict_types=1);

namespace Parisek\TimberKit\WPForms;

/**
 * Sends a WPForms notification without attachments when they are too large.
 *
 * WPForms Pro can attach uploaded files to a notification ("Enable File
 * Upload Attachments"). A form that allows several large files can then build
 * a message bigger than the mail server accepts: SendGrid takes 30 MB per
 * message, many SMTP servers less, and base64 adds a third. The server
 * rejects the whole message, so no recipient gets the entry, and WPForms
 * reports nothing to the visitor.
 *
 * The guard runs on `wpforms_emails_send_email_data` after WPForms adds the
 * files (priority 20). When the files together exceed the limit, it removes
 * all attachments and appends a notice with a link to the entry in wp-admin,
 * where the files stay available. The limit is {@see self::DEFAULT_MAX_BYTES}
 * of raw file size, changed with `timber_kit_wpforms_attachment_max_bytes`
 * (`0` turns the guard off). `timber_kit_wpforms_attachment_notice` replaces
 * the notice text.
 *
 * An email with no entry ID (entry storage disabled) keeps its attachments:
 * nobody could open the files in wp-admin.
 *
 * `StarterBase::$wpforms_attachment_size_guard` turns it on.
 */
final class AttachmentSizeGuard {

	/**
	 * Raw size of all attachments, in bytes, above which they are removed.
	 * 20 MB becomes about 27 MB in base64, under SendGrid's 30 MB per message.
	 */
	public const DEFAULT_MAX_BYTES = 20 * 1024 * 1024;

	/** @var bool Prevent duplicate hook registration. */
	private static bool $registered = false;

	/**
	 * Hook the guard after WPForms attaches the uploaded files.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;

		add_filter( 'wpforms_emails_send_email_data', array( self::class, 'filter_email_data' ), 99, 2 );
	}

	/**
	 * Remove the attachments when they exceed the limit.
	 *
	 * @param mixed  $data  Email data: `to`, `subject`, `message`, `headers`, `attachments`.
	 * @param object $email WPForms `Notifications` instance (reads `entry_id`).
	 * @return mixed The email data, changed only when the limit is exceeded.
	 */
	public static function filter_email_data( mixed $data, mixed $email ): mixed {
		if ( ! is_array( $data ) || empty( $data['attachments'] ) || ! is_array( $data['attachments'] ) ) {
			return $data;
		}

		$entry_id = is_object( $email ) && isset( $email->entry_id ) ? (int) $email->entry_id : 0;
		if ( $entry_id <= 0 ) {
			return $data;
		}

		$max = (int) apply_filters( 'timber_kit_wpforms_attachment_max_bytes', self::DEFAULT_MAX_BYTES, $email );
		if ( $max <= 0 ) {
			return $data;
		}

		$total = self::total_bytes( $data['attachments'] );
		if ( $total <= $max ) {
			return $data;
		}

		$url    = admin_url( 'admin.php?page=wpforms-entries&view=details&entry_id=' . $entry_id );
		$notice = (string) apply_filters(
			'timber_kit_wpforms_attachment_notice',
			self::default_notice( $total, $url ),
			$total,
			$url,
			$email
		);

		$data['attachments'] = array();
		// "\r\n" becomes <br/> in the HTML templates and stays as is in plain text.
		$data['message'] = (string) ( $data['message'] ?? '' ) . "\r\n\r\n" . $notice;

		return $data;
	}

	/**
	 * Sum the size of the attachment files. A missing file counts as zero.
	 *
	 * @param array<mixed> $attachments File paths.
	 * @return int Total bytes.
	 */
	private static function total_bytes( array $attachments ): int {
		$total = 0;
		foreach ( $attachments as $file ) {
			if ( is_string( $file ) && is_file( $file ) ) {
				$total += (int) filesize( $file );
			}
		}

		return $total;
	}

	/**
	 * The notice in Czech on a Czech site, in English elsewhere.
	 *
	 * Plain text only: the plain-text template would show HTML tags as text.
	 * The HTML templates make the URL clickable.
	 *
	 * @param int    $total Total attachment size in bytes.
	 * @param string $url   Entry details URL in wp-admin.
	 * @return string
	 */
	private static function default_notice( int $total, string $url ): string {
		$mb = (int) ceil( $total / ( 1024 * 1024 ) );

		if ( str_starts_with( (string) determine_locale(), 'cs' ) ) {
			return sprintf(
				'Přílohy (%d MB) jsou pro e-mail příliš velké, proto nejsou přiložené. Soubory najdete u záznamu v administraci webu: %s',
				$mb,
				$url
			);
		}

		return sprintf(
			'The attachments (%d MB) are too large for email, so they are not attached. The files are available with the entry in the site admin: %s',
			$mb,
			$url
		);
	}

	/**
	 * Reset internal state so tests can register again.
	 *
	 * @return void
	 */
	public static function reset_for_tests(): void {
		self::$registered = false;
	}
}
