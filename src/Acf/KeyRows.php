<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Acf;

/**
 * Reads and repairs ACF key rows on posts. WordPress adapter over
 * {@see KeyRowPlan}.
 *
 * The field names come from the field groups ACF matches to each post
 * (`acf_get_field_groups( [ 'post_id' => … ] )`), never from the meta table,
 * so meta written by other plugins is never reported and a name only gets the
 * key of a field the post really has. Top-level fields only: a repeater or
 * group subfield is read through its parent's key.
 */
class KeyRows {

	/**
	 * @var list<string>|null
	 */
	private ?array $known_names = null;

	/**
	 * Post types never scanned. A revision is read through its parent; a menu
	 * item resolves its fields through its own screen in
	 * {@see \Parisek\TimberKit\Helpers::formatFields()}.
	 */
	private const SKIPPED_POST_TYPES = array( 'revision', 'nav_menu_item' );

	/**
	 * Field name => field key for the post's top-level fields.
	 *
	 * When two matched groups define the same name, the first group wins —
	 * the same group `get_field()` reads it from.
	 *
	 * @return array<string, string>
	 */
	public function fieldKeys( int $post_id ): array {
		if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) ) {
			return array();
		}

		$groups = acf_get_field_groups( array( 'post_id' => $post_id ) );
		if ( ! is_array( $groups ) ) {
			return array();
		}

		$keys = array();
		foreach ( $groups as $group ) {
			$fields = acf_get_fields( $group );
			if ( ! is_array( $fields ) ) {
				continue;
			}
			foreach ( $fields as $field ) {
				$name = is_array( $field ) ? (string) ( $field['name'] ?? '' ) : '';
				$key  = is_array( $field ) ? (string) ( $field['key'] ?? '' ) : '';
				if ( '' === $name || '' === $key || isset( $keys[ $name ] ) ) {
					continue;
				}
				$keys[ $name ] = $key;
			}
		}

		return $keys;
	}

	/**
	 * Key rows the post is missing: field name => field key.
	 *
	 * @return array<string, string>
	 */
	public function missing( int $post_id ): array {
		$field_keys = $this->fieldKeys( $post_id );
		if ( array() === $field_keys ) {
			return array();
		}

		$meta = get_post_meta( $post_id );

		return KeyRowPlan::missing( is_array( $meta ) ? $meta : array(), $field_keys );
	}

	/**
	 * Add the missing key rows. Existing rows are never changed.
	 *
	 * @return int Number of rows written.
	 */
	public function repair( int $post_id ): int {
		$written = 0;

		foreach ( $this->missing( $post_id ) as $name => $key ) {
			if ( false !== add_post_meta( $post_id, '_' . $name, $key, true ) ) {
				++$written;
			}
		}

		if ( $written > 0 ) {
			clean_post_cache( $post_id );
		}

		return $written;
	}

	/**
	 * Top-level field names across every field group on the site, sorted.
	 *
	 * The candidate query only looks at meta keys with one of these names,
	 * which keeps plugin meta out of the per-post check. Memoised per
	 * instance.
	 *
	 * @return list<string>
	 */
	public function knownFieldNames(): array {
		if ( null !== $this->known_names ) {
			return $this->known_names;
		}

		$names = array();
		if ( function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) ) {
			$groups = acf_get_field_groups();
			foreach ( is_array( $groups ) ? $groups : array() as $group ) {
				$fields = acf_get_fields( $group );
				foreach ( is_array( $fields ) ? $fields : array() as $field ) {
					$name = is_array( $field ) ? (string) ( $field['name'] ?? '' ) : '';
					if ( '' !== $name && ! str_starts_with( $name, '_' ) ) {
						$names[ $name ] = true;
					}
				}
			}
		}

		$names = array_keys( $names );
		sort( $names );

		return $this->known_names = array_map( 'strval', $names );
	}

	public function postType( int $post_id ): string {
		return (string) get_post_type( $post_id );
	}

	/**
	 * Ids of posts that hold at least one value row with no `_<name>` twin.
	 *
	 * A cheap first pass over meta keys named like an ACF field of the site
	 * ({@see knownFieldNames()}); {@see missing()} then checks each post
	 * against its own field groups. Keyset-paginated by id, so a caller walks the table in
	 * batches and never loads it whole.
	 *
	 * @param list<string> $post_types Empty: every post type except revisions and menu items.
	 * @return list<int>
	 */
	public function candidatePostIds( array $post_types, int $after_id, int $limit ): array {
		global $wpdb;

		$names = $this->knownFieldNames();
		if ( array() === $names ) {
			return array();
		}

		// A post type filter, when given, replaces the skip list: it names the
		// types to scan outright.
		if ( array() === $post_types ) {
			$types = self::SKIPPED_POST_TYPES;
			$not   = 'NOT ';
		} else {
			$types = $post_types;
			$not   = '';
		}
		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$name_list    = implode( ', ', array_fill( 0, count( $names ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholder list is built from array_fill, values go through prepare().
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m
			INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
			WHERE p.post_type {$not}IN ( {$placeholders} )
				AND p.post_type NOT IN ( 'revision', 'nav_menu_item' )
				AND p.post_status <> 'auto-draft'
				AND m.post_id > %d
				AND m.meta_key IN ( {$name_list} )
				AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} r
					WHERE r.post_id = m.post_id AND r.meta_key = CONCAT( '_', m.meta_key )
				)
			ORDER BY m.post_id ASC
			LIMIT %d",
			// In the order the placeholders appear in the SQL above (#287).
			array_merge( $types, array( $after_id ), $names, array( $limit ) )
		) );

		return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
	}
}
