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

	/** Reference fields outside ACF: meta key => ACF-like field. */
	private const CORE_REFERENCES = array( '_thumbnail_id' => array( 'type' => 'image' ) );

	/** @var array<string, bool> */
	private array $is_copy = array();

	/** @var array<string, array<string, mixed>> */
	private array $fields = array();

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
			$from = $meta[ $source_id ] ?? array();
			foreach ( $languages as $translation_id => $language ) {
				$to = $meta[ $translation_id ] ?? array();
				$plan->add(
					$source_id,
					$translation_id,
					$language,
					$from,
					$to,
					$this->comparableKeys( $from, $to ),
					fn ( string $key, mixed $value ): mixed => Helpers::remapWpmlReference( $value, $this->field( $key, $from, $to ), $language ),
					fn ( string $key ): bool => $this->isUnresolved( $source_id, $key, $from, $to )
				);
			}
		}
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
	 * Does the original hold an ACF value without its `_<name>` key row?
	 *
	 * ACFML reads the field type through that row. Without it a sync writes the
	 * source language's id over a translated one, and a sync of the row itself
	 * deletes the translation's valid row. `wp timber-kit acf-key-rows` adds it.
	 *
	 * @param array<int|string, list<string>> $from
	 * @param array<int|string, list<string>> $to
	 */
	private function isUnresolved( int $source_id, string $key, array $from, array $to ): bool {
		$is_key_row = str_starts_with( $key, '_' ) && ( isset( $from[ substr( $key, 1 ) ] ) || str_starts_with( $to[ $key ][0] ?? '', 'field_' ) );
		$name       = $is_key_row ? substr( $key, 1 ) : $key;
		if ( ! isset( $from[ $name ] ) || '' !== ( $from[ '_' . $name ][0] ?? '' ) ) {
			return false;
		}
		if ( str_starts_with( $to[ '_' . $name ][0] ?? '', 'field_' ) ) {
			return true;
		}

		$this->field_keys[ $source_id ] ??= $this->key_rows->fieldKeys( $source_id );
		foreach ( $this->field_keys[ $source_id ] as $field_name => $field_key ) {
			if ( $name === (string) $field_name ) {
				return true;
			}
			// A row of a repeater, group or flexible content: `<field>_…`.
			if ( str_starts_with( $name, $field_name . '_' ) ) {
				$field = $this->acfField( $field_key );
				if ( isset( $field['sub_fields'] ) || isset( $field['layouts'] ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Keys of the pair that WPML copies and that can be compared.
	 *
	 * ACFML before 5 rewrites the URL and title of a link field to the
	 * translated page while it copies, so two filled links may differ and be
	 * right. There only an empty side is reported.
	 *
	 * @param array<int|string, list<string>> $from
	 * @param array<int|string, list<string>> $to
	 * @return list<string>
	 */
	private function comparableKeys( array $from, array $to ): array {
		$keys = $this->copyKeys( array_map( 'strval', array_keys( $from + $to ) ) );
		if ( function_exists( 'wpml_resolve_custom_field_preferences' ) ) {
			return $keys;
		}

		return array_values( array_filter(
			$keys,
			fn ( string $key ): bool => '' === ( $from[ $key ][0] ?? '' )
				|| '' === ( $to[ $key ][0] ?? '' )
				|| 'link' !== ( $this->field( $key, $from, $to )['type'] ?? '' )
		) );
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
	 * @param array<int|string, list<string>> $from
	 * @param array<int|string, list<string>> $to
	 * @return array<string, mixed>
	 */
	private function field( string $key, array $from, array $to ): array {
		if ( isset( self::CORE_REFERENCES[ $key ] ) ) {
			return self::CORE_REFERENCES[ $key ];
		}

		return $this->acfField( $from[ '_' . $key ][0] ?? $to[ '_' . $key ][0] ?? '' );
	}

	/**
	 * @return array<string, mixed> Empty when ACF does not know the key.
	 */
	private function acfField( string $field_key ): array {
		// A cloned field stores `field_<clone>_field_<field>`; the last one is the field.
		$pos = strrpos( $field_key, 'field_' );
		if ( ! str_starts_with( $field_key, 'field_' ) || false === $pos || ! function_exists( 'acf_get_field' ) ) {
			return array();
		}

		if ( ! isset( $this->fields[ $field_key ] ) ) {
			$field = acf_get_field( $field_key );
			if ( ! is_array( $field ) && $pos > 0 ) {
				$field = acf_get_field( substr( $field_key, $pos ) );
			}
			$this->fields[ $field_key ] = is_array( $field ) ? $field : array();
		}

		return $this->fields[ $field_key ];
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
