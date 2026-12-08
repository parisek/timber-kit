<?php

declare(strict_types=1);

namespace Parisek\TimberKit\WPMailSMTP;

/**
 * What the WP Mail SMTP checks read from the live site. Reads only.
 *
 * Two sources, both in the free plugin:
 *
 * - The option `wp_mail_smtp_email_sending_debug` keeps one record per
 *   connection for the last failed send. WP Mail SMTP clears it before each
 *   send, so a record means the last email on that connection failed.
 * - The table `{prefix}wpmailsmtp_debug_events` logs every error event
 *   (`event_type` 0) with a UTC `created_at`, whether debug logging is on or
 *   not. Its retention is the plugin's setting.
 *
 * Not final: the unit tests stub it.
 */
class MailLog {

	public const OPTION = 'wp_mail_smtp_email_sending_debug';

	public const TABLE = 'wpmailsmtp_debug_events';

	/**
	 * The last failed send per connection.
	 *
	 * @return list<array{connection: string, occurred_at: int, context: string, mailer: string, error: string}>
	 */
	public function lastFailures(): array {
		$records = get_option( self::OPTION, array() );
		if ( ! is_array( $records ) ) {
			return array();
		}

		$failures = array();
		foreach ( $records as $connection => $record ) {
			if ( ! is_array( $record ) || 'failed' !== ( $record['status'] ?? 'failed' ) ) {
				continue;
			}
			$failures[] = array(
				'connection'  => (string) $connection,
				'occurred_at' => (int) ( $record['occurred_at'] ?? 0 ),
				'context'     => (string) ( $record['context'] ?? 'regular' ),
				'mailer'      => (string) ( $record['mailer'] ?? '' ),
				'error'       => (string) ( $record['error_message'] ?? '' ),
			);
		}

		return $failures;
	}

	/**
	 * Error events since a time: how many, when the newest was, its text.
	 *
	 * @param int $since Unix time.
	 * @return array{count: int, newest_at: int|null, newest: string}|null Null when the table does not exist.
	 */
	public function errorsSince( int $since ): ?array {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE;
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return null;
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is the prefix plus a constant.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, MAX(id) AS newest_id FROM `{$table}` WHERE event_type = 0 AND created_at >= %s",
				gmdate( 'Y-m-d H:i:s', $since )
			),
			ARRAY_A
		);
		$count = (int) ( $row['n'] ?? 0 );
		if ( 0 === $count ) {
			return array(
				'count'     => 0,
				'newest_at' => null,
				'newest'    => '',
			);
		}

		$newest = $wpdb->get_row(
			$wpdb->prepare( "SELECT content, created_at FROM `{$table}` WHERE id = %d", (int) $row['newest_id'] ),
			ARRAY_A
		);
		// phpcs:enable

		$at = is_array( $newest ) ? strtotime( (string) $newest['created_at'] . ' UTC' ) : false;

		return array(
			'count'     => $count,
			'newest_at' => false === $at ? null : $at,
			'newest'    => is_array( $newest ) ? (string) $newest['content'] : '',
		);
	}
}
