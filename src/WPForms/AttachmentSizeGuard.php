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
 * where the files stay available. The notice comes first in the message.
 * The limit is {@see self::DEFAULT_MAX_BYTES} of raw file size, changed with `timber_kit_wpforms_attachment_max_bytes`
 * (`0` turns the guard off). `timber_kit_wpforms_attachment_notice` replaces
 * the notice; its last argument says whether the template renders HTML, and
 * the filter must then return safe HTML (escape every value it adds). The
 * HTML/plain split follows WPForms' own rule: only the template `none` is
 * plain text.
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
		$html   = self::is_html( $email );
		$notice = (string) apply_filters(
			'timber_kit_wpforms_attachment_notice',
			self::default_notice( $total, $url, $html ),
			$total,
			$url,
			$email,
			$html
		);

		$data['attachments'] = array();
		// First, so the recipient reads it before the entry. "\r\n" becomes
		// <br/> in the HTML templates and stays as is in plain text.
		$data['message'] = $notice . "\r\n\r\n" . (string) ( $data['message'] ?? '' );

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
	 * Whether WPForms renders this email with an HTML template.
	 *
	 * WPForms' plain-text template is named `none`. An object that does not
	 * say counts as plain text, which is safe in both.
	 *
	 * @param mixed $email WPForms `Notifications` instance.
	 * @return bool
	 */
	private static function is_html( mixed $email ): bool {
		if ( ! is_object( $email ) || ! method_exists( $email, 'get_current_template' ) ) {
			return false;
		}
		$template = (string) $email->get_current_template();

		return '' !== $template && 'none' !== $template;
	}

	/**
	 * The notice in Czech on a Czech site, in German on a German one, in
	 * English elsewhere.
	 *
	 * HTML templates get a bold lead and a short link; the plain-text template
	 * gets the full URL, because it would show tags as text.
	 *
	 * @param int    $total Total attachment size in bytes.
	 * @param string $url   Entry details URL in wp-admin.
	 * @param bool   $html  Whether the template renders HTML.
	 * @return string
	 */
	private static function default_notice( int $total, string $url, bool $html ): string {
		$locale = (string) determine_locale();
		$mb     = (int) ceil( $total / ( 1024 * 1024 ) );

		if ( str_starts_with( $locale, 'cs' ) ) {
			$lead = 'Přílohy nejsou v e-mailu.';
			$body = sprintf( 'Soubory (%d MB) jsou pro e-mail příliš velké. Najdete je u záznamu v administraci webu', $mb );
			$link = 'Otevřít záznam';
		} elseif ( str_starts_with( $locale, 'de' ) ) {
			$lead = 'Die Anhänge sind nicht in dieser E-Mail.';
			$body = sprintf( 'Die Dateien (%d MB) sind für eine E-Mail zu groß. Sie finden sie beim Eintrag in der Website-Verwaltung', $mb );
			$link = 'Eintrag öffnen';
		} else {
			$lead = 'The attachments are not in this email.';
			$body = sprintf( 'The files (%d MB) are too large for email. They are available with the entry in the site admin', $mb );
			$link = 'Open the entry';
		}

		if ( ! $html ) {
			return sprintf( '%s %s: %s', $lead, $body, $url );
		}

		return sprintf(
			'<strong>%s</strong> %s: <a href="%s">%s</a>',
			$lead,
			$body,
			htmlspecialchars( $url, ENT_QUOTES ),
			$link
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
