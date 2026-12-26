<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Acfml;

/**
 * Which meta keys the site's postmeta table holds, on any post: revisions,
 * trashed posts and untranslated post types count too.
 */
final class PostMetaKeys {

	private const BATCH_SIZE = 500;

	/**
	 * @param list<string> $keys
	 * @return list<string> The keys at least one row holds.
	 * @throws \RuntimeException When a query fails. Its empty result would read as "no row holds these keys".
	 */
	public static function existing( array $keys ): array {
		global $wpdb;

		$existing = [];
		foreach ( array_chunk( $keys, self::BATCH_SIZE ) as $batch ) {
			$placeholders = implode( ', ', array_fill( 0, count( $batch ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders string is built from array_fill, values go through prepare().
			$found = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key IN ( {$placeholders} )", $batch ) );
			if ( '' !== $wpdb->last_error ) {
				throw new \RuntimeException( 'Reading postmeta failed: ' . $wpdb->last_error );
			}
			foreach ( $found as $key ) {
				$existing[] = (string) $key;
			}
		}

		return $existing;
	}
}
