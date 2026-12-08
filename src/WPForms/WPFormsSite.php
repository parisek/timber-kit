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

	public function adminEmail(): string {
		return (string) get_option( 'admin_email' );
	}

	public function maxUploadBytes(): int {
		return (int) wp_max_upload_size();
	}
}
