<?php

declare(strict_types=1);

namespace Parisek\TimberKit\WPMailSMTP\Health;

use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Result;
use Parisek\TimberKit\WPMailSMTP\MailLog;

/**
 * Whether WP Mail SMTP delivers mail, as two Site Health checks.
 *
 * - `wp_mail_smtp_failing_now` (critical): the last send on a connection
 *   failed. Form notifications and password resets are lost until it is
 *   fixed.
 * - `wp_mail_smtp_recent_failures` (recommended): WP Mail SMTP logged at
 *   least one sending error in the last 7 days. One is enough: a lost form
 *   notification is a lost enquiry, and nobody sees the plugin's log.
 *
 * Test emails count: a failed test is the same broken transport. Reads only.
 */
final class DeliveryCheck implements HealthCheck {

	public const FAILING_NOW     = 'failing_now';
	public const RECENT_FAILURES = 'recent_failures';

	/** Days the recent check looks back. */
	public const WINDOW_DAYS = 7;

	/** Characters of an error message shown at most. */
	private const ERROR_LIMIT = 300;

	private readonly MailLog $log;

	public function __construct( private readonly string $mode, ?MailLog $log = null, private readonly ?int $now = null ) {
		if ( ! in_array( $mode, array( self::FAILING_NOW, self::RECENT_FAILURES ), true ) ) {
			throw new \InvalidArgumentException( 'Unknown WP Mail SMTP check: ' . $mode );
		}
		$this->log = $log ?? new MailLog();
	}

	public function id(): string {
		return 'wp_mail_smtp_' . $this->mode;
	}

	public function label(): string {
		return self::FAILING_NOW === $this->mode
			? __( 'WP Mail SMTP sent the last email', 'timber-kit' )
			: __( 'WP Mail SMTP logged no sending error in the last 7 days', 'timber-kit' );
	}

	public function category(): string {
		return 'mail';
	}

	public function method(): string {
		return self::METHOD_EFFECT;
	}

	public function run(): Result {
		$now = $this->now ?? time();

		return self::FAILING_NOW === $this->mode ? $this->failingNow( $now ) : $this->recentFailures( $now );
	}

	private function failingNow( int $now ): Result {
		$failures = $this->log->lastFailures();
		if ( array() === $failures ) {
			return Result::good( __( 'The last email WP Mail SMTP sent went out.', 'timber-kit' ) );
		}

		$lines = array();
		foreach ( $failures as $f ) {
			$lines[] = sprintf(
				/* translators: 1: connection, 2: age, 3: mailer, 4: " (test email)" or empty, 5: error. */
				__( 'The last email on connection %1$s failed %2$s ago (mailer %3$s%4$s): %5$s', 'timber-kit' ),
				$f['connection'],
				self::age( $now - $f['occurred_at'] ),
				'' !== $f['mailer'] ? $f['mailer'] : '?',
				'test' === $f['context'] ? __( ', test email', 'timber-kit' ) : '',
				self::text( $f['error'] )
			);
		}

		return Result::critical(
			implode( ' ', $lines ),
			__( 'Form notifications and password resets are lost until this is fixed. Check the mailer in WP Mail SMTP → Settings, then send a test email from WP Mail SMTP → Tools.', 'timber-kit' )
		);
	}

	private function recentFailures( int $now ): Result {
		$errors = $this->log->errorsSince( $now - self::WINDOW_DAYS * 86400 );
		if ( null === $errors ) {
			return Result::good( __( 'WP Mail SMTP keeps no error log here (no debug events table).', 'timber-kit' ) );
		}
		if ( 0 === $errors['count'] ) {
			return Result::good( $this->label() . '.' );
		}

		return Result::recommended(
			sprintf(
				/* translators: 1: number of errors, 2: days, 3: time of the newest error, 4: its text. */
				_n(
					'WP Mail SMTP logged %1$d sending error in the last %2$d days. Newest, %3$s: %4$s',
					'WP Mail SMTP logged %1$d sending errors in the last %2$d days. Newest, %3$s: %4$s',
					$errors['count'],
					'timber-kit'
				),
				$errors['count'],
				self::WINDOW_DAYS,
				null === $errors['newest_at'] ? '?' : gmdate( 'Y-m-d H:i', $errors['newest_at'] ) . ' UTC',
				self::text( $errors['newest'] )
			),
			__( 'Each error can be a lost form notification. Read WP Mail SMTP → Tools → Debug Events, fix the cause, and ask the recipients whether they miss anything.', 'timber-kit' )
		);
	}

	private static function age( int $seconds ): string {
		$seconds = max( 0, $seconds );
		if ( $seconds < 3600 ) {
			return sprintf( '%d min', max( 1, intdiv( $seconds, 60 ) ) );
		}
		if ( $seconds < 2 * 86400 ) {
			return sprintf( '%d h', intdiv( $seconds, 3600 ) );
		}

		return sprintf( '%d d', intdiv( $seconds, 86400 ) );
	}

	private static function text( string $html ): string {
		$text = html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

		return mb_strlen( $text ) > self::ERROR_LIMIT ? mb_substr( $text, 0, self::ERROR_LIMIT ) . '…' : $text;
	}
}
