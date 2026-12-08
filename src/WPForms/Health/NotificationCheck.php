<?php

declare(strict_types=1);

namespace Parisek\TimberKit\WPForms\Health;

use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Result;
use Parisek\TimberKit\WPForms\AttachmentSizeGuard;
use Parisek\TimberKit\WPForms\NotificationAudit;
use Parisek\TimberKit\WPForms\WPFormsSite;

/**
 * One WPForms notification rule as a Site Health check.
 *
 * Every rule has its own id, so a project where a finding is intended drops
 * exactly that check in its `Base::health_checks()` (with a comment why) or
 * through `timber_kit_health_checks`. An intended foreign sender domain goes
 * into `timber_kit_wpforms_allowed_sender_domains` instead, which keeps the
 * rule on for every other domain. Reads only.
 */
final class NotificationCheck implements HealthCheck {

	public const SENDER_DOMAIN     = 'sender_domain';
	public const REPLY_TO          = 'reply_to';
	public const SHARED_RECIPIENTS = 'shared_recipients';
	public const ATTACHMENT_SIZE   = 'attachment_size';

	/** @var list<string> */
	public const RULES = array( self::SENDER_DOMAIN, self::REPLY_TO, self::SHARED_RECIPIENTS, self::ATTACHMENT_SIZE );

	/** Findings listed in the summary at most. */
	private const LIST_LIMIT = 10;

	private readonly WPFormsSite $site;

	public function __construct( private readonly string $rule, ?WPFormsSite $site = null ) {
		if ( ! in_array( $rule, self::RULES, true ) ) {
			throw new \InvalidArgumentException( 'Unknown WPForms notification rule: ' . $rule );
		}
		$this->site = $site ?? new WPFormsSite();
	}

	public function id(): string {
		return self::ATTACHMENT_SIZE === $this->rule ? 'wpforms_attachment_size' : 'wpforms_notification_' . $this->rule;
	}

	public function label(): string {
		return match ( $this->rule ) {
			self::SENDER_DOMAIN     => __( 'WPForms notifications send from the site\'s own domain', 'timber-kit' ),
			self::REPLY_TO          => __( 'WPForms notifications have a Reply-To that takes replies', 'timber-kit' ),
			self::SHARED_RECIPIENTS => __( 'WPForms notifications for the office and the visitor are separate', 'timber-kit' ),
			default                 => __( 'WPForms notification attachments fit in an email', 'timber-kit' ),
		};
	}

	public function category(): string {
		return 'timber-kit';
	}

	public function method(): string {
		return self::METHOD_CONFIG;
	}

	public function run(): Result {
		$audit = new NotificationAudit( $this->site->ownDomains(), $this->site->adminEmail() );
		$forms = $this->site->forms();

		$found = match ( $this->rule ) {
			self::SENDER_DOMAIN     => $audit->foreignSenders( $forms ),
			self::REPLY_TO          => $audit->lostReplies( $forms ),
			self::SHARED_RECIPIENTS => $audit->sharedRecipients( $forms ),
			default                 => $audit->oversizedAttachments(
				$forms,
				(int) apply_filters( 'timber_kit_wpforms_attachment_max_bytes', AttachmentSizeGuard::DEFAULT_MAX_BYTES, null ),
				$this->site->maxUploadBytes()
			),
		};

		if ( array() === $found ) {
			return Result::good( $this->label() . '.' );
		}

		$list = implode( '; ', array_slice( $found, 0, self::LIST_LIMIT ) );
		if ( count( $found ) > self::LIST_LIMIT ) {
			$list .= sprintf( '; +%d', count( $found ) - self::LIST_LIMIT );
		}

		$fix = match ( $this->rule ) {
			self::SENDER_DOMAIN     => __( 'Set the sender to the site\'s own noreply address and the sender name to {site_name}. A domain used on purpose goes into the timber_kit_wpforms_allowed_sender_domains filter.', 'timber-kit' ),
			self::REPLY_TO          => __( 'Fill Reply-To: the visitor\'s email field in the office notification, the office address in the visitor\'s copy.', 'timber-kit' ),
			self::SHARED_RECIPIENTS => __( 'Split it into an office notification (Reply-To: the visitor) and a visitor copy (Reply-To: the office).', 'timber-kit' ),
			default                 => __( 'A message over the mail server\'s limit is rejected whole and nobody gets the entry. Turn on $wpforms_attachment_size_guard, or lower the upload limits.', 'timber-kit' ),
		};

		return Result::recommended(
			sprintf(
				/* translators: 1: findings, 2: how to fix, 3: check id. */
				__( '%1$s. %2$s Where this is intended, drop the check %3$s in Base::health_checks().', 'timber-kit' ),
				$list,
				$fix,
				$this->id()
			)
		);
	}
}
