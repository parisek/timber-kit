<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Wpml;

use Parisek\TimberKit\Acf\KeyRows;
use Parisek\TimberKit\Acfml\PreferenceSyncPlan;
use Parisek\TimberKit\Helpers;

/**
 * Reads and repairs WPML Copy fields on posts. WordPress and WPML adapter over
 * {@see CopyFieldDriftPlan}.
 *
 * An original is a post WPML stores without a source language, in a group with
 * no second such post. WPML's sync has no check of its own: called on a
 * translation it overwrites the original and every sibling. So nothing here
 * compares or syncs from any other post.
 *
 * Meta rows are read straight from the table, not through `get_post_meta()`:
 * WPML compares raw rows too, no filter changes them, and a scan of a large
 * site does not fill the object cache. A failed read throws: an empty answer
 * would look like a site without a difference.
 */
class CopyFields {

	/** The original holds an ACF value whose key row is missing or names no field of that name. */
	public const NO_KEY_ROW = 'no_key_row';

	/** ACFML before 5 may have rewritten the link while it copied. */
	public const REWRITTEN_LINK = 'rewritten_link';

	/** Nothing translates the ids in this field while WPML copies it. */
	public const UNTRANSLATED_IDS = 'untranslated_ids';

	private const REFERENCE_TYPES = array( 'image', 'file', 'gallery', 'post_object', 'relationship', 'page_link', 'taxonomy' );

	/** Reference fields outside ACF: meta key => ACF-like field. */
	private const CORE_REFERENCES = array( '_thumbnail_id' => array( 'type' => 'image' ) );

	/** @var array<string, bool> */
	private array $is_copy = array();

	/** @var array<string, string|null> */
	private array $found_keys = array();

	/** @var array<string, true>|null */
	private ?array $stored = null;

	/** @var array<int, array<string, string>> */
	private array $field_keys = array();

	private readonly KeyRows $key_rows;

	public function __construct( ?KeyRows $key_rows = null ) {
		$this->key_rows = $key_rows ?? new KeyRows();
	}

	public static function isAvailable(): bool {
		return class_exists( '\SitePress' ) && ( $GLOBALS['sitepress'] ?? null ) instanceof \SitePress;
	}

	/**
	 * Post types WPML translates. Attachments are left out: with media
	 * translation on, every upload has a duplicate per language and they would
	 * crowd out the content. Name the type to scan it.
	 *
	 * @return list<string>
	 */
	public function postTypes(): array {
		global $sitepress;

		if ( ! class_exists( '\SitePress' ) || ! $sitepress instanceof \SitePress ) {
			return array();
		}

		$types = array_map( 'strval', array_keys( $sitepress->get_translatable_documents( false ) ) );

		return array_values( array_diff( $types, array( 'attachment' ) ) );
	}

	/**
	 * Originals with a translation, by id. Keyset-paginated.
	 *
	 * @param list<string> $post_types
	 * @return list<int>
	 */
	public function originals( array $post_types, int $after_id, int $limit ): array {
		return $this->queryOriginals( $post_types, 'AND p.ID > %d ORDER BY p.ID ASC LIMIT %d', array( $after_id, $limit ) );
	}

	/**
	 * Originals with a translation, last modified first.
	 *
	 * @param list<string> $post_types
	 * @return list<int>
	 */
	public function recentOriginals( array $post_types, int $limit ): array {
		return $this->queryOriginals( $post_types, 'ORDER BY p.post_modified_gmt DESC, p.ID DESC LIMIT %d', array( $limit ) );
	}

	/**
	 * The post itself when it is an original with a translation, of any type.
	 */
	public function isOriginal( int $post_id ): bool {
		$type = (string) get_post_type( $post_id );

		return '' !== $type && array() !== $this->queryOriginals( array( $type ), 'AND p.ID = %d LIMIT 1', array( $post_id ) );
	}

	/**
	 * Groups WPML stores with more than one original. They are never compared:
	 * nothing says which side holds the right value.
	 *
	 * @param list<string> $post_types
	 */
	public function ambiguousGroups( array $post_types ): int {
		global $wpdb;

		if ( array() === $post_types ) {
			return 0;
		}

		$types = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholder list is built from array_fill, values go through prepare().
		$count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM (
				SELECT trid FROM {$wpdb->prefix}icl_translations
				WHERE element_type IN ( {$types} ) AND source_language_code IS NULL AND element_id IS NOT NULL
				GROUP BY trid HAVING COUNT(*) > 1
			) ambiguous",
			array_map( static fn ( string $type ): string => 'post_' . $type, $post_types )
		) );
		$this->failOnError();

		return (int) $count;
	}

	/**
	 * Compare these originals with all their translations.
	 *
	 * @param list<int> $source_ids
	 */
	public function inspect( CopyFieldDriftPlan $plan, array $source_ids ): void {
		$translations = $this->translations( $source_ids );
		if ( array() === $translations ) {
			return;
		}

		$ids  = array_merge( array_keys( $translations ), ...array_map( 'array_keys', array_values( $translations ) ) );
		$meta = $this->meta( $ids );

		foreach ( $translations as $source_id => $languages ) {
			$from    = $meta[ $source_id ] ?? array();
			$targets = array();
			$keys    = $from;
			foreach ( $languages as $translation_id => $language ) {
				$targets[ $translation_id ] = array(
					'language' => $language,
					'meta'     => $meta[ $translation_id ] ?? array(),
				);
				$keys                      += $targets[ $translation_id ]['meta'];
			}
			$copy_keys = $this->copyKeys( array_map( 'strval', array_keys( $keys ) ) );
			$metas     = array_column( $targets, 'meta' );

			$plan->add(
				$source_id,
				$from,
				$targets,
				$copy_keys,
				fn ( string $key, mixed $value, string $language ): mixed => str_starts_with( $key, '_' ) && is_string( $value ) && self::isKeyRow( $value )
					? $this->foundKey( $value ) ?? $value
					: Helpers::remapWpmlReference( $value, $this->field( $key, $from, $metas ), $language ),
				fn ( string $key ): ?string => $this->unresolvedReason( $source_id, $key, $from, $metas, $copy_keys )
			);
		}
	}

	/**
	 * Repair what the report showed, and nothing else.
	 *
	 * A scan of a large site takes minutes. Each original is read again right
	 * before the write, and a key whose values changed on any side is left alone:
	 * a value the original lost in the meantime would delete the translations'.
	 *
	 * @return array{synced: array<int, list<string>>, changed: array<int, list<string>>} Source id => meta keys.
	 */
	public function repair( CopyFieldDriftPlan $report ): array {
		$result = array( 'synced' => array(), 'changed' => array() );

		foreach ( $report->repairs() as $source_id => $keys ) {
			$now = new CopyFieldDriftPlan();
			if ( $this->isOriginal( $source_id ) ) {
				// WPML reads through the object cache; a direct write leaves it stale.
				foreach ( array_merge( array( $source_id ), array_keys( $this->translations( array( $source_id ) )[ $source_id ] ?? array() ) ) as $post_id ) {
					wp_cache_delete( $post_id, 'post_meta' );
				}
				$this->inspect( $now, array( $source_id ) );
			}
			foreach ( $keys as $key ) {
				if ( ! $report->agreesWith( $now, $source_id, $key ) ) {
					$result['changed'][ $source_id ][] = $key;
					continue;
				}
				$this->sync( $source_id, $key );
				$result['synced'][ $source_id ][] = $key;
			}
		}

		return $result;
	}

	/**
	 * Copy one field to every translation of the original, through WPML, so
	 * ACFML translates the ids in it.
	 *
	 * `wpml_sync_custom_field` and not `wpml_sync_all_custom_fields`: on WPML 5
	 * and later the latter skips repeater rows, which are no longer stored in
	 * WPML's settings.
	 */
	public function sync( int $source_id, string $key ): void {
		do_action( 'wpml_sync_custom_field', $source_id, $key );
	}

	/**
	 * Why a sync of this key could write a wrong value, or null.
	 *
	 * ACFML reads the field type through the original's `_<name>` key row. When
	 * the row is missing or names another field, a sync writes the source language's
	 * id over a translated one, and a sync of the row itself replaces or deletes
	 * the translation's valid row. `wp timber-kit acf-key-rows` adds a missing one.
	 *
	 * @param array<int|string, list<string>>       $from
	 * @param list<array<int|string, list<string>>> $metas     Meta of every translation.
	 * @param list<string>                          $copy_keys
	 */
	private function unresolvedReason( int $source_id, string $key, array $from, array $metas, array $copy_keys ): ?string {
		$own = $from[ $key ][0] ?? '';
		if ( str_starts_with( $key, '_' ) && ( self::isKeyRow( $own ) || self::hasKeyRow( $metas, $key ) ) ) {
			$name = substr( $key, 1 );
			// Without its value the row may go, together with the value. A value that
			// stays, because it is not Copy, still needs it.
			$valid = '' === $own
				? ! isset( $from[ $name ] ) && in_array( $name, $copy_keys, true )
				: array() !== $this->fieldNamed( $source_id, $name, $own );
			return $valid ? null : self::NO_KEY_ROW;
		}

		if ( ! isset( $from[ $key ] ) ) {
			return null;
		}
		$filled = array() !== array_filter( $from[ $key ], static fn ( string $row ): bool => '' !== $row );
		if ( isset( self::CORE_REFERENCES[ $key ] ) ) {
			return $filled ? self::UNTRANSLATED_IDS : null;
		}

		$row = $from[ '_' . $key ][0] ?? '';
		if ( self::isKeyRow( $row ) ) {
			$field = $this->fieldNamed( $source_id, $key, $row );
			if ( array() === $field ) {
				return self::NO_KEY_ROW;
			}
			if ( $filled && in_array( $field['type'] ?? '', self::REFERENCE_TYPES, true ) && ! $this->acfmlFinds( $row ) ) {
				return self::UNTRANSLATED_IDS;
			}
			// Two filled links may differ and both be right.
			return 'link' === ( $field['type'] ?? '' )
				&& '' !== $own
				&& ! function_exists( 'wpml_resolve_custom_field_preferences' )
				&& array() !== array_filter( $metas, static fn ( array $meta ): bool => '' !== ( $meta[ $key ][0] ?? '' ) )
				? self::REWRITTEN_LINK
				: null;
		}

		return self::hasKeyRow( $metas, '_' . $key ) || $this->isFieldOf( $source_id, $key ) ? self::NO_KEY_ROW : null;
	}

	/**
	 * Does ACFML translate the ids of this field after WPML has copied them?
	 *
	 * For a clone inside a repeater, group or flexible content ACF knows no field
	 * under the whole key. ACFML then looks for the last part, and only finds it
	 * without an underscore after `field_`.
	 */
	private function acfmlFinds( string $field_key ): bool {
		$found = class_exists( '\WPML_ACF_Worker' ) ? $this->foundKey( $field_key ) : null;

		// The last part can also be the key of an unrelated field.
		return null !== $found
			&& ( $found === $field_key || ( 1 === preg_match( '/(field_[a-zA-Z0-9]+)$/D', $field_key, $match ) && $found === $match[1] ) );
	}

	/**
	 * The field, when it can own this meta key. In a repeater, a group or a
	 * prefixed clone the key only ends with the field's name. When the field
	 * groups define the whole key, the row has to name that field.
	 *
	 * @return array<string, mixed> Empty when it cannot.
	 */
	private function fieldNamed( int $post_id, string $meta_key, string $field_key ): array {
		$field = $this->acfField( $field_key );
		$name  = (string) ( $field['name'] ?? '' );
		if ( '' !== $name && $meta_key === $name ) {
			return $field;
		}
		if ( '' === $name || ! str_ends_with( $meta_key, '_' . $name ) ) {
			return array();
		}
		$defined = $this->fieldKeys( $post_id )[ $meta_key ] ?? null;

		return null === $defined || $defined === $field_key || str_ends_with( $defined, '_' . $field_key ) || str_ends_with( $field_key, '_' . $defined ) ? $field : array();
	}

	/**
	 * @return array<string, string> Name => key of the post's top-level fields.
	 */
	private function fieldKeys( int $post_id ): array {
		return $this->field_keys[ $post_id ] ??= $this->key_rows->fieldKeys( $post_id );
	}

	private static function isKeyRow( string $value ): bool {
		return str_starts_with( $value, 'field_' );
	}

	/**
	 * @param list<array<int|string, list<string>>> $metas
	 */
	private static function hasKeyRow( array $metas, string $key ): bool {
		foreach ( $metas as $meta ) {
			if ( self::isKeyRow( $meta[ $key ][0] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Does the post's field group define this name, at the top or in a row?
	 */
	private function isFieldOf( int $post_id, string $name ): bool {
		foreach ( $this->fieldKeys( $post_id ) as $field_name => $field_key ) {
			if ( $name === (string) $field_name ) {
				return true;
			}
			if ( str_starts_with( $name, $field_name . '_' ) && self::isSubfield( $name, array( 'name' => (string) $field_name ) + $this->acfField( $field_key ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Is the name a value of this field or of a field inside it? A repeater and a
	 * flexible content put the row index between the names, a group does not.
	 *
	 * @param array<string, mixed> $field
	 */
	private static function isSubfield( string $name, array $field ): bool {
		$prefix = (string) ( $field['name'] ?? '' );
		if ( '' === $prefix ) {
			return false;
		}
		if ( $name === $prefix ) {
			return true;
		}

		$children = is_array( $field['sub_fields'] ?? null ) ? $field['sub_fields'] : array();
		foreach ( is_array( $field['layouts'] ?? null ) ? $field['layouts'] : array() as $layout ) {
			$children = array_merge( $children, is_array( $layout['sub_fields'] ?? null ) ? $layout['sub_fields'] : array() );
		}
		$index = in_array( $field['type'] ?? '', array( 'repeater', 'flexible_content' ), true ) ? '\d+_' : '';
		if ( array() === $children || 1 !== preg_match( '/^' . preg_quote( $prefix, '/' ) . '_' . $index . '(.+)$/s', $name, $match ) ) {
			return false;
		}
		foreach ( $children as $child ) {
			if ( is_array( $child ) && self::isSubfield( $match[1], $child ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The keys WPML marks Copy: its stored settings first, then, on WPML 5 and
	 * later, the answer for keys it does not store.
	 *
	 * @param list<string> $keys
	 * @return list<string>
	 */
	private function copyKeys( array $keys ): array {
		global $sitepress;

		if ( null === $this->stored ) {
			$stored       = class_exists( '\SitePress' ) && $sitepress instanceof \SitePress
				? $sitepress->get_custom_fields_translation_settings( PreferenceSyncPlan::PREF_COPY )
				: array();
			$this->stored = array_fill_keys( array_map( 'strval', $stored ), true );
		}

		$unknown = array_values( array_filter( $keys, fn ( string $key ): bool => ! isset( $this->is_copy[ $key ] ) ) );
		if ( array() !== $unknown ) {
			$resolved = function_exists( 'wpml_resolve_custom_field_preferences' )
				? wpml_resolve_custom_field_preferences( $unknown )
				: array();
			foreach ( $unknown as $key ) {
				$this->is_copy[ $key ] = isset( $this->stored[ $key ] )
					|| PreferenceSyncPlan::PREF_COPY === (int) ( $resolved[ $key ] ?? PreferenceSyncPlan::PREF_IGNORE );
			}
		}

		return array_values( array_filter( $keys, fn ( string $key ): bool => $this->is_copy[ $key ] ) );
	}

	/**
	 * The ACF field behind a meta key, from its `_<key>` row. An empty array
	 * for any other meta.
	 *
	 * @param array<int|string, list<string>>       $from
	 * @param list<array<int|string, list<string>>> $metas Meta of every translation, for an original without the row.
	 * @return array<string, mixed>
	 */
	private function field( string $key, array $from, array $metas ): array {
		if ( isset( self::CORE_REFERENCES[ $key ] ) ) {
			return self::CORE_REFERENCES[ $key ];
		}

		foreach ( array_merge( array( $from ), $metas ) as $meta ) {
			$field = $this->acfField( $meta[ '_' . $key ][0] ?? '' );
			if ( array() !== $field ) {
				return $field;
			}
		}

		return array();
	}

	/**
	 * @return array<string, mixed> Empty when ACF does not know the key.
	 */
	private function acfField( string $field_key ): array {
		$found = $this->foundKey( $field_key );
		$field = null === $found ? null : acf_get_field( $found );

		return is_array( $field ) ? $field : array();
	}

	/**
	 * The key under which ACF knows the field of a key row, or null.
	 *
	 * A clone inside a repeater, group or flexible content stores
	 * `field_<clone>_field_<field>`, which ACF does not know as a whole. The first
	 * part has to be a clone: the last one alone also matches a deleted clone.
	 */
	private function foundKey( string $field_key ): ?string {
		if ( ! self::isKeyRow( $field_key ) || ! function_exists( 'acf_get_field' ) ) {
			return null;
		}
		if ( array_key_exists( $field_key, $this->found_keys ) ) {
			return $this->found_keys[ $field_key ];
		}

		$found = is_array( acf_get_field( $field_key ) ) ? $field_key : null;
		$pos   = strlen( $field_key );
		while ( null === $found && false !== ( $pos = strrpos( substr( $field_key, 0, $pos ), '_field_' ) ) ) {
			$last = substr( $field_key, $pos + 1 );
			if ( 'clone' === ( $this->acfField( substr( $field_key, 0, $pos ) )['type'] ?? '' ) && is_array( acf_get_field( $last ) ) ) {
				$found = $last;
			}
		}

		return $this->found_keys[ $field_key ] = $found;
	}

	/**
	 * @param list<string>     $post_types
	 * @param string           $tail Conditions, order and limit, with placeholders.
	 * @param array<int, int>  $args Values for the placeholders in $tail.
	 * @return list<int>
	 */
	private function queryOriginals( array $post_types, string $tail, array $args ): array {
		global $wpdb;

		if ( array() === $post_types ) {
			return array();
		}

		$types = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholder list is built from array_fill, $tail is a literal of this class, values go through prepare().
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->prefix}icl_translations s
				ON s.element_id = p.ID AND s.element_type = CONCAT( 'post_', p.post_type )
			WHERE p.post_type IN ( {$types} )
				AND p.post_status NOT IN ( 'auto-draft', 'trash' )
				AND s.source_language_code IS NULL
				AND EXISTS (
					SELECT 1 FROM {$wpdb->prefix}icl_translations t
					INNER JOIN {$wpdb->posts} tp ON tp.ID = t.element_id
					WHERE t.trid = s.trid AND t.element_type = s.element_type
						AND t.source_language_code IS NOT NULL
						AND tp.post_type = p.post_type AND tp.post_status <> 'trash'
				)
				AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->prefix}icl_translations o
					WHERE o.trid = s.trid AND o.element_type = s.element_type
						AND o.element_id IS NOT NULL AND o.element_id <> s.element_id
						AND o.source_language_code IS NULL
				)
			{$tail}",
			array_merge( $post_types, $args )
		) );
		$this->failOnError();

		return array_values( array_map( 'intval', $ids ) );
	}

	/**
	 * Every translation WPML writes to: source id => translation id => language.
	 * That includes an inactive language and leaves out the trash.
	 *
	 * @param list<int> $source_ids
	 * @return array<int, array<int, string>>
	 */
	private function translations( array $source_ids ): array {
		global $wpdb;

		if ( array() === $source_ids ) {
			return array();
		}

		$ids = implode( ', ', array_map( 'intval', $source_ids ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers only.
		$rows = $wpdb->get_results(
			"SELECT s.element_id AS source_id, t.element_id AS translation_id, t.language_code
			FROM {$wpdb->prefix}icl_translations s
			INNER JOIN {$wpdb->posts} sp
				ON sp.ID = s.element_id AND s.element_type = CONCAT( 'post_', sp.post_type )
			INNER JOIN {$wpdb->prefix}icl_translations t
				ON t.trid = s.trid AND t.element_type = s.element_type AND t.source_language_code IS NOT NULL
			INNER JOIN {$wpdb->posts} tp ON tp.ID = t.element_id AND tp.post_type = sp.post_type
			WHERE s.element_id IN ( {$ids} )
				AND s.source_language_code IS NULL
				AND tp.post_status <> 'trash'
			ORDER BY s.element_id, t.language_code"
		);
		$this->failOnError();

		$translations = array();
		foreach ( (array) $rows as $row ) {
			$translations[ (int) $row->source_id ][ (int) $row->translation_id ] = (string) $row->language_code;
		}

		return $translations;
	}

	/**
	 * Raw meta rows: post id => meta key => values in the order they were added.
	 *
	 * @param list<int> $post_ids
	 * @return array<int, array<int|string, list<string>>>
	 */
	private function meta( array $post_ids ): array {
		global $wpdb;

		$ids = implode( ', ', array_map( 'intval', $post_ids ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers only.
		$rows = $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ( {$ids} ) AND meta_key <> '' ORDER BY meta_id" );
		$this->failOnError();

		$meta = array();
		foreach ( (array) $rows as $row ) {
			$meta[ (int) $row->post_id ][ (string) $row->meta_key ][] = (string) $row->meta_value;
		}

		return $meta;
	}

	/**
	 * @throws \RuntimeException When the last query failed.
	 */
	private function failOnError(): void {
		global $wpdb;

		if ( '' !== (string) $wpdb->last_error ) {
			throw new \RuntimeException( 'The database query failed: ' . $wpdb->last_error );
		}
	}
}
