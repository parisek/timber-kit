<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Acfml;

/**
 * Which entries of WPML's `custom_fields_translation` dictionary belong to
 * repeater and flexible content rows that no longer exist.
 *
 * ACF flattens a row into the meta key (`rows_7_title`) and WPML registers the
 * exact key, so the dictionary keeps an entry for every row index that ever
 * existed. Only such an entry may go, and only when no postmeta row holds the
 * key. A missing entry means "not translated, not copied", so a wrong removal
 * is silent. Hence three more limits:
 *
 * - A number inside a declared name (`step_1_title`) is not a row index.
 * - The key has to be ACF's: a declared field has such rows, or the dictionary
 *   holds the `_<key>` companion. Nothing would write back a preference that an
 *   administrator set for another plugin's key.
 * - A key locked by a wpml-config.xml stays.
 *
 * Entries with the preference Translate or Copy once are held back unless the
 * caller includes them. WPML 4 puts every such key into the hash that tells
 * whether a translation is up to date, also a key the post does not have. One
 * removed key therefore marks the translations of every original as outdated on
 * its next save. WPML 5 leaves empty values out, but still compares hashes that
 * WPML 4 stored.
 *
 * Pure logic: the caller passes the dictionary, the ACF fields and the keys
 * postmeta holds, so the class needs no WordPress.
 */
final class PreferencePrunePlan {

	private const ROW_INDEX = '/(?<=[^_])_\d+(?=_.)/';

	/**
	 * Row-index keys that may go once postmeta does not hold them.
	 *
	 * @var list<string>
	 */
	private array $candidates = [];

	private int $plain      = 0;
	private int $companions = 0;
	private int $locked     = 0;
	private int $foreign    = 0;

	/**
	 * Declared names outside any row, as a set.
	 *
	 * @var array<string, true>
	 */
	private array $fixed = [];

	/**
	 * Patterns of declared names inside a row, by {@see family()}.
	 *
	 * @var array<string, array<string, true>>
	 */
	private array $rows = [];

	/**
	 * @param array<int|string, int|string> $dictionary Current `custom_fields_translation` map.
	 * @param array<mixed>                  $fields     Every ACF field, with its subfields.
	 * @param array<mixed>                  $locked     Meta keys a wpml-config.xml sets.
	 */
	public function __construct( private readonly array $dictionary, array $fields, array $locked = [] ) {
		$this->declare( $fields, '' );
		$locked = array_fill_keys( array_filter( $locked, 'is_string' ), true );

		foreach ( array_keys( $dictionary ) as $key ) {
			$key = (string) $key;
			if ( str_starts_with( $key, '_' ) ) {
				++$this->companions;
			} elseif ( isset( $this->fixed[ $key ] ) || isset( $this->fixed[ '_' . $key ] ) || 1 !== preg_match( self::ROW_INDEX, $key ) ) {
				++$this->plain;
			} elseif ( isset( $locked[ $key ] ) || isset( $locked[ '_' . $key ] ) ) {
				++$this->locked;
			} elseif ( ! isset( $dictionary[ '_' . $key ] ) && ! $this->isDeclaredRow( $key ) ) {
				++$this->foreign;
			} else {
				$this->candidates[] = $key;
			}
		}
	}

	/**
	 * The keys the caller has to look up in postmeta.
	 *
	 * @return list<string>
	 */
	public function keysToCheck(): array {
		$keys = [];
		foreach ( $this->candidates as $key ) {
			$keys[] = $key;
			$keys[] = '_' . $key;
		}

		return $keys;
	}

	/**
	 * Dictionary keys to remove: each orphaned key and its companion entry.
	 *
	 * @param list<string> $present      Keys from {@see keysToCheck()} that postmeta holds.
	 * @param bool         $translatable Include the Translate and Copy once entries.
	 * @return list<string>
	 */
	public function removals( array $present, bool $translatable = false ): array {
		$removals = [];
		foreach ( $this->orphans( $present ) as $key ) {
			if ( ! $translatable && $this->isHashed( $key ) ) {
				continue;
			}
			$removals[] = $key;
			if ( isset( $this->dictionary[ '_' . $key ] ) ) {
				$removals[] = '_' . $key;
			}
		}

		return $removals;
	}

	/**
	 * @param list<string> $present Keys from {@see keysToCheck()} that postmeta holds.
	 * @return array{total: int, plain: int, companions: int, indexed: int, present: int, locked: int, foreign: int, orphaned: int, translatable: int, families: array<string, int>}
	 */
	public function summary( array $present ): array {
		$orphans  = $this->orphans( $present );
		$families = array_count_values( array_map( self::family( ... ), $orphans ) );
		arsort( $families );

		return [
			'total'        => count( $this->dictionary ),
			'plain'        => $this->plain,
			'companions'   => $this->companions,
			'indexed'      => count( $this->candidates ) + $this->locked + $this->foreign,
			'present'      => count( $this->candidates ) - count( $orphans ),
			'locked'       => $this->locked,
			'foreign'      => $this->foreign,
			'orphaned'     => count( $orphans ),
			'translatable' => count( array_filter( $orphans, $this->isHashed( ... ) ) ),
			'families'     => $families,
		];
	}

	/**
	 * @param list<string> $present
	 * @return list<string>
	 */
	private function orphans( array $present ): array {
		$present = array_fill_keys( $present, true );

		return array_values( array_filter(
			$this->candidates,
			static fn ( string $key ): bool => ! isset( $present[ $key ] ) && ! isset( $present[ '_' . $key ] )
		) );
	}

	/** Whether WPML 4 puts the key or its companion into the content hash. */
	private function isHashed( string $key ): bool {
		foreach ( [ $key, '_' . $key ] as $entry ) {
			if ( in_array( (int) ( $this->dictionary[ $entry ] ?? 0 ), [ PreferenceSyncPlan::PREF_TRANSLATE, PreferenceSyncPlan::PREF_COPY_ONCE ], true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Record the meta keys the fields can produce, `#` standing for a row index.
	 *
	 * @param array<mixed> $fields
	 */
	private function declare( array $fields, string $prefix ): void {
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$name = $field['name'] ?? '';
			$path = $prefix . ( is_string( $name ) ? $name : '' );
			if ( str_contains( $path, '#' ) ) {
				$this->rows[ self::family( str_replace( '#', '0', $path ) ) ][ $path ] = true;
			} else {
				$this->fixed[ $path ] = true;
			}

			$type       = $field['type'] ?? '';
			$sub_fields = is_array( $field['sub_fields'] ?? null ) ? $field['sub_fields'] : [];
			if ( 'repeater' === $type ) {
				$this->declare( $sub_fields, $path . '_#_' );
			} elseif ( 'flexible_content' === $type ) {
				foreach ( is_array( $field['layouts'] ?? null ) ? $field['layouts'] : [] as $layout ) {
					if ( is_array( $layout ) && is_array( $layout['sub_fields'] ?? null ) ) {
						$this->declare( $layout['sub_fields'], $path . '_#_' );
					}
				}
			} else {
				$this->declare( $sub_fields, $path . '_' );
				// A clone stores its subfields with or without its own name.
				if ( 'clone' === $type ) {
					$this->declare( $sub_fields, $prefix );
				}
			}
		}
	}

	private function isDeclaredRow( string $key ): bool {
		foreach ( array_keys( $this->rows[ self::family( $key ) ] ?? [] ) as $path ) {
			if ( 1 === preg_match( '/^' . str_replace( '\#', '\d+', preg_quote( $path, '/' ) ) . '$/D', $key ) ) {
				return true;
			}
		}

		return false;
	}

	private static function family( string $key ): string {
		return (string) preg_replace( self::ROW_INDEX, '_*', $key );
	}
}
