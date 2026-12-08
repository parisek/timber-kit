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
	 * Whether a check may answer from its cached measurement.
	 *
	 * `timber_kit_health_use_cache` returns false for a fresh measurement;
	 * `wp timber-kit health` does this.
	 */
	public static function useCache(): bool {
		return (bool) apply_filters( 'timber_kit_health_use_cache', true );
	}
}
