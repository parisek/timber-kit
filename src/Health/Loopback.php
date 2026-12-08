<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Health;

/**
 * Shared settings for the HTTP requests a check sends to the site itself.
 *
 * One place for every loopback check, so a check gives the same answer in
 * wp-admin and in WP-CLI, on production and on a local install.
 *
 * - The certificate of the site itself is not verified, as in WordPress core's
 *   own loopback test: the check asks how the site answers, not whether its
 *   certificate chain is trusted by this PHP build. A local install with a
 *   development CA would otherwise fail every loopback check. Core's
 *   `https_local_ssl_verify` filter turns verification back on.
 * - A URL of the site itself takes the scheme of the home URL
 *   ({@see self::url()}). WP-CLI has no HTTPS request, so `content_url()` and
 *   the theme URI come out as `http://` on an https site, and the server
 *   answers 301 to a check that does not follow redirects.
 * - A check that caches its measurement asks {@see self::useCache()}, so a
 *   fleet probe can ask for a fresh measurement.
 */
final class Loopback {

	/** Seconds before a loopback request gives up. */
	public const TIMEOUT = 5;

	/**
	 * Request arguments for `wp_remote_*()`.
	 *
	 * @param array<string, mixed> $args Request-specific options, e.g. `redirection`.
	 * @return array<string, mixed>
	 */
	public static function args( array $args = array() ): array {
		return array_merge(
			array(
				'timeout'   => self::TIMEOUT,
				'sslverify' => (bool) apply_filters( 'https_local_ssl_verify', false ),
			),
			$args
		);
	}

	/**
	 * A URL on the site's own host, with the scheme of the home URL.
	 *
	 * Another host, or a home URL without a scheme, keeps the URL as is.
	 */
	public static function url( string $url ): string {
		$home        = (string) home_url( '/' );
		$home_scheme = wp_parse_url( $home, PHP_URL_SCHEME );
		$home_host   = wp_parse_url( $home, PHP_URL_HOST );
		$host        = wp_parse_url( $url, PHP_URL_HOST );
		$scheme      = wp_parse_url( $url, PHP_URL_SCHEME );

		if ( ! is_string( $home_scheme ) || ! is_string( $home_host ) || ! is_string( $host ) || ! is_string( $scheme ) ) {
			return $url;
		}
		if ( strtolower( $host ) !== strtolower( $home_host ) || strtolower( $scheme ) === strtolower( $home_scheme ) ) {
			return $url;
		}

		return $home_scheme . substr( $url, strlen( $scheme ) );
	}

	/**
	 * Whether a check may answer from its cached measurement.
	 *
	 * `timber_kit_health_use_cache` returns false for a fresh measurement;
	 * `wp timber-kit health` does this.
	 */
	public static function useCache(): bool {
		return (bool) apply_filters( 'timber_kit_health_use_cache', true );
	}
}
