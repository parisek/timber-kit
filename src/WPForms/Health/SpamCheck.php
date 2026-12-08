<?php

declare(strict_types=1);

namespace Parisek\TimberKit\WPForms\Health;

use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Result;
use Parisek\TimberKit\WPForms\WPFormsSite;

/**
 * WPForms spam per form and per reason, as information.
 *
 * Shows which forms catch spam, how much, and which protection caught it,
 * so a protection that starts eating real enquiries shows in the fleet
 * probe. Always `good` for now: thresholds come once the fleet data says
 * what normal looks like. Counts and reasons only, never field values.
 *
 * The window is 30 days; `timber_kit_wpforms_spam_days` changes it.
 */
final class SpamCheck implements HealthCheck {

	public const DEFAULT_DAYS = 30;

	private readonly WPFormsSite $site;

	public function __construct( ?WPFormsSite $site = null, private readonly ?int $now = null ) {
		$this->site = $site ?? new WPFormsSite();
	}

	public function id(): string {
		return 'wpforms_spam_by_reason';
	}

	public function label(): string {
		return __( 'WPForms spam per form and reason', 'timber-kit' );
	}

	public function category(): string {
		return 'timber-kit';
	}

	public function method(): string {
		return self::METHOD_EFFECT;
	}

	public function run(): Result {
		$days  = max( 1, (int) apply_filters( 'timber_kit_wpforms_spam_days', self::DEFAULT_DAYS ) );
		$stats = $this->site->spamStats( ( $this->now ?? time() ) - $days * 86400 );

		if ( null === $stats ) {
			return Result::good( __( 'WPForms stores no entries here (WPForms Lite or entry storage off), so spam cannot be counted.', 'timber-kit' ) );
		}

		/* translators: %d: number of days. */
		$lead = sprintf( __( 'Last %d days', 'timber-kit' ), $days );
		if ( array() === $stats ) {
			return Result::good( $lead . ': ' . __( 'no WPForms entries.', 'timber-kit' ) );
		}

		$forms = array();
		foreach ( $stats as $form ) {
			$line = sprintf(
				/* translators: 1: form title, 2: form id, 3: spam entries, 4: all entries. */
				__( '%1$s (#%2$d): %3$d of %4$d entries spam', 'timber-kit' ),
				$form['title'],
				$form['form_id'],
				$form['spam'],
				$form['total']
			);
			if ( array() !== $form['reasons'] ) {
				$reasons = $form['reasons'];
				arsort( $reasons );
				$parts = array();
				foreach ( $reasons as $reason => $count ) {
					$parts[] = $reason . ' ' . $count;
				}
				$line .= ' (' . implode( ', ', $parts ) . ')';
			}
			$forms[] = $line;
		}

		return Result::good( $lead . ': ' . implode( '; ', $forms ) . '.' );
	}
}
