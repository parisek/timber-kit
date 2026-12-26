<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Wpml;

/**
 * Which Copy fields of a translation no longer match the original.
 *
 * WPML copies a field marked Copy when the original is saved. A writer that
 * bypasses the save (an importer, a WP-CLI script, a migration) leaves the
 * translation with its old value, and nothing reports it.
 *
 * Pure comparison: raw meta rows in, a list of differences out. The caller
 * decides which keys are Copy and how a reference field translates its ids;
 * {@see CopyFields} does both on a live site.
 *
 * Four differences are the correct state and never reported:
 * - An id of a translated object. ACFML stores the Czech post's id in the Czech
 *   translation, so each id may be the source's own or its translation.
 * - A missing row against an empty one. Both read as an empty string.
 * - A number stored as text inside a serialized value. ACFML writes `"5"` for `5`.
 * - A short ACF key row. ACFML writes `field_b` for a clone's `field_a_field_b`.
 *
 * WPML writes a key to every translation of the original at once, so a key is
 * judged once per original. When the caller cannot judge it for one
 * translation, the whole key goes to {@see unresolved()} and is never repaired.
 *
 * @phpstan-type Meta array<int|string, list<string>>
 * @phpstan-type Drift array{source: int, translation: int, language: string, key: string, source_value: list<string>, translation_value: list<string>}
 */
final class CopyFieldDriftPlan {

	private const DISPLAY_LENGTH = 40;

	/** @var list<Drift> */
	private array $drifted = array();

	/** @var array<int, array<int|string, list<Drift>>> Source id => meta key => differences. */
	private array $by_key = array();

	/** @var array<int, array<int|string, list<string>>> The original's `_<key>` rows, by the same keys. */
	private array $key_rows = array();

	/** @var array<int, true> */
	private array $sources = array();

	private int $pairs = 0;

	/** @var array<int, array<string, string>> */
	private array $unresolved = array();

	/**
	 * Compare an original with all its translations.
	 *
	 * @param Meta                                             $source_meta  Meta key => raw rows.
	 * @param array<int, array{language: string, meta: Meta}>  $translations By translation id.
	 * @param list<string>                                     $copy_keys    Keys WPML copies.
	 * @param \Closure(string, mixed, string): mixed           $translate    Key, source value, language: the value with its ids translated; any other value unchanged.
	 * @param (\Closure(string): (string|null))|null           $unresolved   Asked only about a key that differs: why a sync could write a wrong value, or null.
	 */
	public function add( int $source, array $source_meta, array $translations, array $copy_keys, \Closure $translate, ?\Closure $unresolved = null ): void {
		$this->pairs             += count( $translations );
		$this->sources[ $source ] = true;

		foreach ( $copy_keys as $key ) {
			$from    = $source_meta[ $key ] ?? array();
			$drifted = array();
			foreach ( $translations as $translation => $target ) {
				$to = $target['meta'][ $key ] ?? array();
				if ( $from === $to || ( self::isEmpty( $from ) && self::isEmpty( $to ) ) ) {
					continue;
				}
				if ( self::sameRows( $from, $to, static fn ( mixed $value ): mixed => $translate( $key, $value, $target['language'] ) ) ) {
					continue;
				}
				if ( str_starts_with( $key, '_' ) && 1 === count( $from ) && 1 === count( $to ) && self::sameFieldKey( $from[0], $to[0] ) ) {
					continue;
				}
				$drifted[] = array(
					'source'            => $source,
					'translation'       => $translation,
					'language'          => $target['language'],
					'key'               => $key,
					'source_value'      => $from,
					'translation_value' => $to,
				);
			}
			if ( array() === $drifted ) {
				continue;
			}

			$reason = null === $unresolved ? null : $unresolved( $key );
			if ( null !== $reason ) {
				$this->unresolved[ $source ][ $key ] = $reason;
				continue;
			}
			array_push( $this->drifted, ...$drifted );
			$this->by_key[ $source ][ $key ]   = $drifted;
			$this->key_rows[ $source ][ $key ] = $source_meta[ '_' . $key ] ?? array();
		}
	}

	/**
	 * Do both keys name the same ACF field, one with the clone in front?
	 */
	public static function sameFieldKey( string $one, string $other ): bool {
		return str_starts_with( $one, 'field_' ) && str_starts_with( $other, 'field_' )
			&& ( $one === $other || str_ends_with( $one, '_' . $other ) || str_ends_with( $other, '_' . $one ) );
	}

	/**
	 * Does another scan show the same difference for this key, value by value?
	 * The original's ACF key row counts too: it decides how ids are translated.
	 */
	public function agreesWith( self $other, int $source, string $key ): bool {
		$drift = $this->by_key[ $source ][ $key ] ?? array();

		return array() !== $drift && $drift === ( $other->by_key[ $source ][ $key ] ?? array() )
			&& $this->key_rows[ $source ][ $key ] === $other->key_rows[ $source ][ $key ];
	}

	/**
	 * @return list<Drift>
	 */
	public function drifted(): array {
		return $this->drifted;
	}

	/**
	 * Differences left alone for this reason: source id => meta keys.
	 *
	 * @return array<int, list<string>>
	 */
	public function unresolved( string $reason ): array {
		return array_filter( array_map(
			static fn ( array $keys ): array => array_map( 'strval', array_keys( $keys, $reason, true ) ),
			$this->unresolved
		) );
	}

	public function pairsChecked(): int {
		return $this->pairs;
	}

	public function sourcesChecked(): int {
		return count( $this->sources );
	}

	public function sourcesDrifted(): int {
		return count( $this->repairs() );
	}

	/**
	 * Differences a sync resolves by deleting: only the translation has a row.
	 */
	public function deletions(): int {
		return count( array_filter( $this->drifted, static fn ( array $drift ): bool => array() === $drift['source_value'] ) );
	}

	/**
	 * What to sync: source id => meta keys. WPML writes a key to every
	 * translation of the source at once, so each key is listed once.
	 *
	 * @return array<int, list<string>>
	 */
	public function repairs(): array {
		return array_map( static fn ( array $keys ): array => array_map( 'strval', array_keys( $keys ) ), $this->by_key );
	}

	/**
	 * Raw rows as one short line for a report.
	 *
	 * @param list<string> $rows
	 */
	public static function display( array $rows ): string {
		if ( array() === $rows ) {
			return '(no row)';
		}

		return implode( ', ', array_map( static function ( string $row ): string {
			$text = (string) preg_replace( '/\s+/', ' ', $row );
			return '"' . ( mb_strlen( $text ) > self::DISPLAY_LENGTH ? mb_substr( $text, 0, self::DISPLAY_LENGTH ) . '…' : $text ) . '"';
		}, $rows ) );
	}

	/**
	 * @param list<string> $rows
	 */
	private static function isEmpty( array $rows ): bool {
		return array() === array_filter( $rows, static fn ( string $row ): bool => '' !== $row );
	}

	/**
	 * Every source row has its own counterpart. The order of rows is ignored:
	 * WPML 4 does not repair it.
	 *
	 * @param list<string>           $from
	 * @param list<string>           $to
	 * @param \Closure(mixed): mixed $translate
	 */
	private static function sameRows( array $from, array $to, \Closure $translate ): bool {
		if ( count( $from ) !== count( $to ) ) {
			return false;
		}

		$candidates = array_map( self::decode( ... ), $to );
		$fits       = array();
		foreach ( $from as $row ) {
			$value      = self::decode( $row );
			$translated = $translate( $value );
			$fits[]     = array_keys( array_filter( $candidates, static fn ( mixed $candidate ): bool => self::matches( $candidate, $value, $translated ) ) );
		}

		// One row can fit several, as its own id or as the translated one, so the
		// first fit may take the only counterpart of a later row.
		$taken = array();
		foreach ( array_keys( $fits ) as $row ) {
			$tried = array();
			if ( ! self::assign( $row, $fits, $taken, $tried ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Give the row a counterpart, moving earlier rows to another one if needed.
	 *
	 * @param array<int, list<int>> $fits  Row => counterparts it may take.
	 * @param array<int, int>       $taken Counterpart => row.
	 * @param array<int, true>      $tried
	 */
	private static function assign( int $row, array $fits, array &$taken, array &$tried ): bool {
		foreach ( $fits[ $row ] as $candidate ) {
			if ( isset( $tried[ $candidate ] ) ) {
				continue;
			}
			$tried[ $candidate ] = true;
			if ( ! isset( $taken[ $candidate ] ) || self::assign( $taken[ $candidate ], $fits, $taken, $tried ) ) {
				$taken[ $candidate ] = $row;
				return true;
			}
		}

		return false;
	}

	/**
	 * Arrays from a serialized row; everything else stays text. An object is
	 * never built from stored data.
	 */
	private static function decode( string $row ): mixed {
		if ( 1 !== preg_match( '/^a:\d+:\{/', $row ) || 1 === preg_match( '/[;{][OCE]:\d+:"/', $row ) ) {
			return $row;
		}
		// PHP only warns about text after the value and drops it. Such a row stays text.
		$clean = true;
		set_error_handler( static function () use ( &$clean ): bool {
			$clean = false;
			return true;
		} );
		try {
			$value = unserialize( $row, array( 'allowed_classes' => false ) );
		} finally {
			restore_error_handler();
		}

		return $clean && is_array( $value ) ? $value : $row;
	}

	/**
	 * Does the stored value equal the source value or its translation, id by id?
	 */
	private static function matches( mixed $stored, mixed $source, mixed $translated ): bool {
		if ( ! is_array( $stored ) || ! is_array( $source ) ) {
			return ! is_array( $stored ) && ! is_array( $source )
				&& ( self::scalar( $stored ) === self::scalar( $source ) || self::scalar( $stored ) === self::scalar( $translated ) );
		}
		if ( array_keys( $stored ) !== array_keys( $source ) ) {
			return false;
		}
		foreach ( $source as $key => $value ) {
			if ( ! self::matches( $stored[ $key ], $value, is_array( $translated ) ? ( $translated[ $key ] ?? $value ) : $value ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A number as text. `true`, `false` and null keep their type.
	 */
	private static function scalar( mixed $value ): mixed {
		return is_int( $value ) || is_float( $value ) ? (string) $value : $value;
	}
}
