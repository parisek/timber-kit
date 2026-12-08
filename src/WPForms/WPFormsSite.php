<?php

declare(strict_types=1);

namespace Parisek\TimberKit\WPForms;

/**
 * What the WPForms checks read from the live site.
 *
 * Not final: the unit tests stub it.
 */
class WPFormsSite {

	/**
	 * Published forms with their decoded settings.
	 *
	 * @return list<array{id: int, title: string, data: array<string, mixed>}>
	 */
	public function forms(): array {
		$forms = array();
		$posts = get_posts(
			array(
				'post_type'      => 'wpforms',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
			)
		);
		foreach ( $posts as $post ) {
			$data = json_decode( (string) $post->post_content, true );
			if ( is_array( $data ) ) {
				$forms[] = array(
					'id'    => (int) $post->ID,
					'title' => (string) $post->post_title,
					'data'  => $data,
				);
			}
		}

		return $forms;
	}

	/**
	 * Domains the site may send from: the home host (without `www.`), the From
	 * address WP Mail SMTP forces, and `timber_kit_wpforms_allowed_sender_domains`.
	 *
	 * @return list<string>
	 */
	public function ownDomains(): array {
		$domains = array();

		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( '' !== $host ) {
			$domains[] = (string) preg_replace( '/^www\./i', '', $host );
		}

		$smtp = get_option( 'wp_mail_smtp' );
		if ( is_array( $smtp ) && ! empty( $smtp['mail']['from_email_force'] ) ) {
			$from = (string) ( $smtp['mail']['from_email'] ?? '' );
			if ( str_contains( $from, '@' ) ) {
				$domains[] = substr( (string) strrchr( $from, '@' ), 1 );
			}
		}

		/**
		 * Domains a WPForms notification may send from on purpose, for example
		 * a group's shared mail domain.
		 *
		 * @param list<string> $domains Domains derived from the site.
		 */
		$domains = apply_filters( 'timber_kit_wpforms_allowed_sender_domains', $domains );

		return array_values( array_unique( array_map( 'strtolower', array_map( 'strval', (array) $domains ) ) ) );
	}

	/**
	 * Entries per form since a time, with the spam entries per reason.
	 *
	 * Reads only counts, the form id and WPForms' spam reason (entry meta of
	 * type `spam`, e.g. `Honeypot V2`, `Akismet`, `Country Filter`). Never
	 * reads field values or `post_data_raw`: spam entries hold personal data.
	 * A spam entry without a reason row counts as `no reason`.
	 *
	 * @param int $since Unix time; WPForms stores `date` in UTC.
	 * @return list<array{form_id: int, title: string, total: int, spam: int, reasons: array<string, int>}>|null Null without the entries table (WPForms Lite).
	 */
	public function spamStats( int $since ): ?array {
		global $wpdb;

		$entries = $wpdb->prefix . 'wpforms_entries';
		$meta    = $wpdb->prefix . 'wpforms_entry_meta';
		if ( $entries !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $entries ) ) ) ) {
			return null;
		}
		$from = gmdate( 'Y-m-d H:i:s', $since );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are the prefix plus constants.
		$totals = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT form_id, COUNT(*) AS total, SUM(status = 'spam') AS spam FROM `{$entries}` WHERE date >= %s AND status <> 'trash' GROUP BY form_id ORDER BY form_id",
				$from
			),
			ARRAY_A
		);
		$reasons = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT e.form_id, COALESCE(m.data, 'no reason') AS reason, COUNT(*) AS n FROM `{$entries}` e LEFT JOIN `{$meta}` m ON m.entry_id = e.entry_id AND m.type = 'spam' WHERE e.date >= %s AND e.status = 'spam' GROUP BY e.form_id, reason",
				$from
			),
			ARRAY_A
		);
		// phpcs:enable

		$by_form = array();
		foreach ( $reasons as $row ) {
			$by_form[ (int) $row['form_id'] ][ (string) $row['reason'] ] = (int) $row['n'];
		}

		$stats = array();
		foreach ( $totals as $row ) {
			$id      = (int) $row['form_id'];
			$title   = (string) get_the_title( $id );
			$stats[] = array(
				'form_id' => $id,
				'title'   => '' !== $title ? $title : '?',
				'total'   => (int) $row['total'],
				'spam'    => (int) $row['spam'],
				'reasons' => $by_form[ $id ] ?? array(),
			);
		}

		return $stats;
	}

	public function adminEmail(): string {
		return (string) get_option( 'admin_email' );
	}

	public function maxUploadBytes(): int {
		return (int) wp_max_upload_size();
	}
}
