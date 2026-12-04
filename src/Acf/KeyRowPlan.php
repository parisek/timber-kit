<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Acf;

/**
 * Finds ACF values that have lost their key row.
 *
 * ACF stores a field on a post as two meta rows: `<name>` holds the value and
 * `_<name>` holds the field key. `get_field( '<name>' )` still finds a value
 * without its key row, because ACF resolves the name through the field groups
 * that match the post. `get_field_objects()`, and so
 * {@see \Parisek\TimberKit\Helpers::formatFields()}, does not: it returns only
 * names whose key row exists. A theme that moves from `get_field()` to
 * `formatFields()` then loses the value with no error.
 *
 * Measured on a WPML site: translations delivered by the Advanced Translation
 * Editor in 2024 to early 2026 carried the translated values but not all key
 * rows. Saving the original does not restore them; saving the translation
 * through ACF does.
 *
 * Pure logic: the caller passes the post's meta (as `get_post_meta( $id )`
 * returns it) and the post's own field names and keys, so the class needs no
 * WordPress.
 */
final class KeyRowPlan {

	/**
	 * Key rows to add, per post: post id => (field name => field key).
	 *
	 * @var array<int, array<string, string>>
	 */
	private array $rows = array();

	/**
	 * Post type per post id, for the summary.
	 *
	 * @var array<int, string>
	 */
	private array $post_types = array();

	/**
	 * Key rows a post is missing.
	 *
	 * A name counts only when it is a top-level field of the post (present in
	 * `$field_keys`), the post has its value row, and the post has no key row
	 * at all. An existing key row is never reported, even when it names
	 * another key: that is a renamed field and needs a migration, not this
	 * repair.
	 *
	 * @param array<string, array<int, mixed>> $meta       Meta key => list of values.
	 * @param array<string, string>            $field_keys Field name => field key, from the post's field groups.
	 * @return array<string, string> Field name => field key to write as `_<name>`.
	 */
	public static function missing( array $meta, array $field_keys ): array {
		$missing = array();

		foreach ( $field_keys as $name => $key ) {
			if ( '' === $name || str_starts_with( $name, '_' ) ) {
				continue;
			}
			if ( ! array_key_exists( $name, $meta ) || array_key_exists( '_' . $name, $meta ) ) {
				continue;
			}
			$missing[ $name ] = $key;
		}

		return $missing;
	}

	/**
	 * Record one post's missing rows. A post with none is not counted.
	 *
	 * @param array<string, string> $missing Output of {@see missing()}.
	 */
	public function add( int $post_id, string $post_type, array $missing ): void {
		if ( array() === $missing ) {
			return;
		}
		$this->rows[ $post_id ]       = $missing;
		$this->post_types[ $post_id ] = $post_type;
	}

	/**
	 * @return array<int, array<string, string>> Post id => (field name => field key).
	 */
	public function rows(): array {
		return $this->rows;
	}

	/**
	 * @param int $max_ids How many post ids to list.
	 * @return array{rows: int, posts: int, by_field: array<string, int>, post_ids: list<int>}
	 */
	public function summary( int $max_ids = 20 ): array {
		$by_field = array();
		$rows     = 0;

		foreach ( $this->rows as $post_id => $missing ) {
			foreach ( array_keys( $missing ) as $name ) {
				$label              = $this->post_types[ $post_id ] . '/' . $name;
				$by_field[ $label ] = ( $by_field[ $label ] ?? 0 ) + 1;
				++$rows;
			}
		}

		ksort( $by_field );

		return array(
			'rows'     => $rows,
			'posts'    => count( $this->rows ),
			'by_field' => $by_field,
			'post_ids' => array_slice( array_keys( $this->rows ), 0, max( 0, $max_ids ) ),
		);
	}
}
