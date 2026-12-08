<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Health;

/**
 * Runs a set of checks and turns the results into rows for a machine reader.
 *
 * Used by `wp timber-kit health`. Pure apart from the checks it runs: no
 * output, no WordPress calls, so a fleet runner or a test reads the same rows.
 *
 * - A check that throws reports status `error` with the message; the other
 *   checks still run.
 * - Summaries and actions are plain text. E-mail addresses keep only their
 *   domain (`***@example.cz`) unless masking is off: the domain is what a
 *   finding is about, the mailbox is personal data.
 */
final class Report {

	public const ERROR = 'error';

	/**
	 * @param array<string, HealthCheck> $checks Checks keyed by id.
	 */
	public function __construct( private readonly array $checks, private readonly bool $mask = true ) {
	}

	/**
	 * Run the checks.
	 *
	 * @param list<string> $ids      Only these ids, in this order. Empty: all, in set order.
	 * @param string|null  $category Only checks of this category.
	 * @return list<array{id: string, label: string, category: string, method: string, status: string, summary: string, actions: string, duration_ms: int}>
	 */
	public function run( array $ids = array(), ?string $category = null ): array {
		$selected = array() === $ids
			? array_values( $this->checks )
			: array_values( array_filter( array_map( fn ( string $id ): ?HealthCheck => $this->checks[ $id ] ?? null, $ids ) ) );

		$rows = array();
		foreach ( $selected as $check ) {
			if ( null !== $category && $check->category() !== $category ) {
				continue;
			}
			$rows[] = $this->row( $check );
		}

		return $rows;
	}

	/**
	 * Ids that are not in the set.
	 *
	 * @param list<string> $ids
	 * @return list<string>
	 */
	public function unknownIds( array $ids ): array {
		return array_values( array_filter( $ids, fn ( string $id ): bool => ! isset( $this->checks[ $id ] ) ) );
	}

	/**
	 * Rows per status.
	 *
	 * @param list<array{status: string}> $rows
	 * @return array{good: int, recommended: int, critical: int, error: int}
	 */
	public static function counts( array $rows ): array {
		$counts = array(
			Result::GOOD        => 0,
			Result::RECOMMENDED => 0,
			Result::CRITICAL    => 0,
			self::ERROR         => 0,
		);
		foreach ( $rows as $row ) {
			if ( isset( $counts[ $row['status'] ] ) ) {
				++$counts[ $row['status'] ];
			}
		}

		return $counts;
	}

	/**
	 * `0` all good, `1` something recommended or a check that could not run,
	 * `2` something critical.
	 *
	 * @param list<array{status: string}> $rows
	 */
	public static function exitCode( array $rows ): int {
		$statuses = array_column( $rows, 'status' );
		if ( in_array( Result::CRITICAL, $statuses, true ) ) {
			return 2;
		}
		if ( in_array( Result::RECOMMENDED, $statuses, true ) || in_array( self::ERROR, $statuses, true ) ) {
			return 1;
		}

		return 0;
	}

	/**
	 * @return array{id: string, label: string, category: string, method: string, status: string, summary: string, actions: string, duration_ms: int}
	 */
	private function row( HealthCheck $check ): array {
		$start = microtime( true );
		try {
			$result  = $check->run();
			$status  = $result->status();
			$summary = $result->summary();
			$actions = $result->actions();
		} catch ( \Throwable $e ) {
			$status  = self::ERROR;
			$summary = 'The check could not run: ' . $e->getMessage();
			$actions = '';
		}

		return array(
			'id'          => $check->id(),
			'label'       => $check->label(),
			'category'    => $check->category(),
			'method'      => $check->method(),
			'status'      => $status,
			'summary'     => $this->text( $summary ),
			'actions'     => $this->text( $actions ),
			'duration_ms' => (int) round( ( microtime( true ) - $start ) * 1000 ),
		);
	}

	private function text( string $html ): string {
		$text = html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

		return $this->mask
			? (string) preg_replace( '/[A-Za-z0-9._%+-]+@([A-Za-z0-9.-]+\.[A-Za-z]{2,})/', '***@$1', $text )
			: $text;
	}
}
