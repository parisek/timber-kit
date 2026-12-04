<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Health\Check;

use Parisek\TimberKit\Acf\KeyRowPlan;
use Parisek\TimberKit\Acf\KeyRows;
use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Result;

/**
 * Every ACF value on a post has its `_<name>` key row.
 *
 * {@see \Parisek\TimberKit\Helpers::formatFields()} reads through
 * `get_field_objects()`, which skips a value without its key row, while
 * `get_field()` still finds it. A value in that state renders through the old
 * call and silently disappears through the new one. See {@see KeyRowPlan}.
 *
 * Reads only. The scan is capped so the Site Health screen stays fast; the
 * command `wp timber-kit acf-key-rows` scans every post and repairs.
 */
final class AcfKeyRowsPresent implements HealthCheck {

	private readonly KeyRows $rows;

	/**
	 * @param KeyRows|null $rows       Adapter; default reads the live site.
	 * @param int          $scan_limit Candidate posts to inspect at most.
	 * @param int          $batch_size Candidate posts per query.
	 */
	public function __construct(
		?KeyRows $rows = null,
		private readonly int $scan_limit = 500,
		private readonly int $batch_size = 100,
	) {
		$this->rows = $rows ?? new KeyRows();
	}

	public function id(): string {
		return 'acf_key_rows_present';
	}

	public function label(): string {
		return __( 'ACF values have their field key rows', 'timber-kit' );
	}

	public function category(): string {
		return 'timber-kit';
	}

	public function method(): string {
		return self::METHOD_CONFIG;
	}

	public function run(): Result {
		$plan    = new KeyRowPlan();
		$scanned = 0;
		$last_id = 0;

		while ( $scanned < $this->scan_limit ) {
			$want = min( $this->batch_size, $this->scan_limit - $scanned );
			$ids  = $this->rows->candidatePostIds( array(), $last_id, $want );

			foreach ( $ids as $id ) {
				$plan->add( $id, $this->rows->postType( $id ), $this->rows->missing( $id ) );
				$last_id = $id;
				++$scanned;
			}

			if ( count( $ids ) < $want ) {
				break;
			}
		}

		$summary = $plan->summary( 10 );

		if ( 0 === $summary['rows'] ) {
			if ( 0 === $scanned ) {
				return Result::good( __( 'Every ACF value on every post has its field key row.', 'timber-kit' ) );
			}

			return Result::good(
				sprintf(
					/* translators: %d: number of posts inspected. */
					__( '%d post(s) hold a value named like an ACF field without a key row, but the name is not a field of that post (meta of another plugin or of a removed field). Nothing to repair.', 'timber-kit' ),
					$scanned
				)
			);
		}

		$fields = array();
		foreach ( $summary['by_field'] as $label => $count ) {
			$fields[] = sprintf( '%s (%d)', $label, $count );
		}

		$message = sprintf(
			/* translators: 1: number of values, 2: number of posts, 3: post type/field list with counts, 4: sample post ids. */
			__( '%1$d ACF value(s) on %2$d post(s) have no field key row: %3$s. Helpers::formatFields() does not return these values, get_field() still does. Sample posts: %4$s. Preview the repair with `wp timber-kit acf-key-rows`, then write it with `--apply`. The repair only adds missing rows.', 'timber-kit' ),
			$summary['rows'],
			$summary['posts'],
			implode( ', ', $fields ),
			implode( ', ', array_map( 'strval', $summary['post_ids'] ) )
		);

		if ( $scanned >= $this->scan_limit ) {
			$message .= ' ' . sprintf(
				/* translators: %d: scan limit. */
				__( 'This check inspected the first %d candidate posts only; the command scans every post.', 'timber-kit' ),
				$this->scan_limit
			);
		}

		return Result::recommended( $message );
	}
}
