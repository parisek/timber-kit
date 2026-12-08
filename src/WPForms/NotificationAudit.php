<?php

declare(strict_types=1);

namespace Parisek\TimberKit\WPForms;

/**
 * Rules for WPForms notification settings. Pure: forms in, findings out.
 *
 * Each method returns one line per problem, in the form
 * `Form title (#id), notification name: detail`. The Site Health checks in
 * {@see Health\NotificationCheck} print them.
 *
 * A notification counts only when the form's notifications are on and the
 * notification itself is not disabled (`enable` = `0`).
 */
final class NotificationAudit {

	/** @var list<string> */
	private readonly array $own_domains;

	/**
	 * @param list<string> $own_domains Domains the site may send from. A subdomain matches its parent.
	 * @param string       $admin_email Address `{admin_email}` and an empty sender resolve to.
	 */
	public function __construct( array $own_domains, private readonly string $admin_email ) {
		$this->own_domains = array_values(
			array_filter( array_map( static fn ( string $d ): string => strtolower( trim( $d ) ), $own_domains ) )
		);
	}

	/**
	 * Notifications whose sender address is outside the site's own domains.
	 *
	 * @param list<array{id: int, title: string, data: array<string, mixed>}> $forms
	 * @return list<string>
	 */
	public function foreignSenders( array $forms ): array {
		$found = array();
		foreach ( $this->notifications( $forms ) as [ $label, $n ] ) {
			$sender = $this->sender( $n );
			if ( null !== $sender && ! $this->isOwn( $sender ) ) {
				$found[] = sprintf( '%s: sender %s', $label, $sender );
			}
		}

		return $found;
	}

	/**
	 * Notifications with no Reply-To whose sender cannot take a reply.
	 *
	 * With an empty Reply-To, a reply goes to the sender. WP Mail SMTP with a
	 * forced From also moves the original sender into Reply-To. A `noreply`
	 * address or another company's address then gets the reply.
	 *
	 * @param list<array{id: int, title: string, data: array<string, mixed>}> $forms
	 * @return list<string>
	 */
	public function lostReplies( array $forms ): array {
		$found = array();
		foreach ( $this->notifications( $forms ) as [ $label, $n ] ) {
			if ( '' !== trim( (string) ( $n['replyto'] ?? '' ) ) ) {
				continue;
			}
			$sender = $this->sender( $n );
			if ( null === $sender ) {
				continue;
			}
			$local = strstr( $sender, '@', true );
			if ( 1 === preg_match( '/^no-?reply/i', (string) $local ) || ! $this->isOwn( $sender ) ) {
				$found[] = sprintf( '%s: no Reply-To, replies go to %s', $label, $sender );
			}
		}

		return $found;
	}

	/**
	 * Notifications sent to a fixed address and to the visitor at once.
	 *
	 * One Reply-To cannot be right for both: the office needs the visitor, the
	 * visitor needs the office.
	 *
	 * @param list<array{id: int, title: string, data: array<string, mixed>}> $forms
	 * @return list<string>
	 */
	public function sharedRecipients( array $forms ): array {
		$found = array();
		foreach ( $this->notifications( $forms ) as [ $label, $n ] ) {
			$to = (string) ( $n['email'] ?? '' );
			if ( ! str_contains( $to, '{field_id' ) ) {
				continue;
			}
			$fixed = preg_replace( '/\{field_id="?\d+"?\}/', '', $to );
			if ( str_contains( (string) $fixed, '@' ) || str_contains( (string) $fixed, '{admin_email}' ) ) {
				$found[] = sprintf( '%s: one notification to %s', $label, trim( (string) preg_replace( '/\s+/u', ' ', $to ) ) );
			}
		}

		return $found;
	}

	/**
	 * Notifications that attach uploads which together can exceed the limit.
	 *
	 * The size a notification can attach is the sum over the upload fields it
	 * attaches (`file_upload_attachment_fields`; none picked attaches nothing)
	 * of `max_size` (MB) times `max_file_number`. An empty `max_size` means the
	 * server's upload limit; an empty `max_file_number` means one file. It is
	 * the upper bound the form settings allow, not a measured size.
	 *
	 * @param list<array{id: int, title: string, data: array<string, mixed>}> $forms
	 * @param int $max_bytes          The limit, in bytes.
	 * @param int $default_file_bytes Size of one file when the field sets none.
	 * @return list<string>
	 */
	public function oversizedAttachments( array $forms, int $max_bytes, int $default_file_bytes ): array {
		$found = array();
		foreach ( $this->notifications( $forms ) as [ $label, $n, $form ] ) {
			if ( empty( $n['file_upload_attachment_enable'] ) ) {
				continue;
			}
			// WPForms attaches only the upload fields picked in the notification.
			$picked  = array_map( 'intval', (array) ( $n['file_upload_attachment_fields'] ?? array() ) );
			$allowed = 0;
			foreach ( (array) ( $form['data']['fields'] ?? array() ) as $id => $field ) {
				if ( ! is_array( $field ) || 'file-upload' !== ( $field['type'] ?? '' ) || ! in_array( (int) ( $field['id'] ?? $id ), $picked, true ) ) {
					continue;
				}
				$mb       = (float) ( $field['max_size'] ?? 0 );
				$per_file = $mb > 0 ? (int) ( $mb * 1024 * 1024 ) : $default_file_bytes;
				$allowed += $per_file * max( 1, (int) ( $field['max_file_number'] ?? 1 ) );
			}
			if ( $allowed > $max_bytes ) {
				$found[] = sprintf( '%s: attaches up to %d MB', $label, (int) ceil( $allowed / ( 1024 * 1024 ) ) );
			}
		}

		return $found;
	}

	/**
	 * Active notifications with their label.
	 *
	 * @param list<array{id: int, title: string, data: array<string, mixed>}> $forms
	 * @return list<array{0: string, 1: array<string, mixed>, 2: array{id: int, title: string, data: array<string, mixed>}}>
	 */
	private function notifications( array $forms ): array {
		$out = array();
		foreach ( $forms as $form ) {
			$settings = (array) ( $form['data']['settings'] ?? array() );
			if ( '1' !== (string) ( $settings['notification_enable'] ?? '1' ) ) {
				continue;
			}
			foreach ( (array) ( $settings['notifications'] ?? array() ) as $n ) {
				if ( ! is_array( $n ) || ( isset( $n['enable'] ) && '0' === (string) $n['enable'] ) ) {
					continue;
				}
				$label = sprintf( '%s (#%d), %s', $form['title'], $form['id'], (string) ( $n['notification_name'] ?? '' ) );
				$out[] = array( $label, $n, $form );
			}
		}

		return $out;
	}

	/**
	 * The sender address, or null when a smart tag makes it unknown.
	 *
	 * @param array<string, mixed> $n Notification settings.
	 * @return string|null
	 */
	private function sender( array $n ): ?string {
		$sender = strtolower( trim( (string) ( $n['sender_address'] ?? '' ) ) );
		if ( '' === $sender || '{admin_email}' === $sender ) {
			$sender = strtolower( trim( $this->admin_email ) );
		}
		if ( str_contains( $sender, '{' ) || ! str_contains( $sender, '@' ) ) {
			return null;
		}

		return $sender;
	}

	private function isOwn( string $address ): bool {
		$domain = substr( (string) strrchr( $address, '@' ), 1 );
		foreach ( $this->own_domains as $own ) {
			if ( $domain === $own || str_ends_with( $domain, '.' . $own ) ) {
				return true;
			}
		}

		return false;
	}
}
