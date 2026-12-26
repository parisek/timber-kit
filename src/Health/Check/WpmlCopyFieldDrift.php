<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Health\Check;

use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Result;
use Parisek\TimberKit\Wpml\CopyFieldDriftPlan;
use Parisek\TimberKit\Wpml\CopyFields;

/**
 * Every field WPML marks Copy holds the original's value in the translations.
 *
 * Compares the stored values of both sides instead of asking WPML whether the
 * copying is set up: a site can have every setting right and still serve an old
 * value, when a script wrote the original past the save. See
 * {@see CopyFieldDriftPlan}.
 *
 * Reads only. The scan is capped so the Site Health screen stays fast. It takes
 * the last modified originals, but a script that writes only meta leaves the
 * modified date alone, so on a site above the cap a `good` result speaks for
 * the inspected posts only, and says so. The command
 * `wp timber-kit wpml-sync-copy-fields` scans every post and repairs.
 */
final class WpmlCopyFieldDrift implements HealthCheck {

	private const SAMPLES = 3;

	private readonly CopyFields $fields;

	/**
	 * @param CopyFields|null $fields     Adapter; default reads the live site.
	 * @param int             $scan_limit Originals to inspect at most.
	 * @param int<1, max>     $batch_size Originals per query.
	 */
	public function __construct(
		?CopyFields $fields = null,
		private readonly int $scan_limit = 500,
		private readonly int $batch_size = 100,
	) {
		$this->fields = $fields ?? new CopyFields();
	}

	public function id(): string {
		return 'wpml_copy_field_drift';
	}

	public function label(): string {
		return __( 'WPML Copy fields match the original', 'timber-kit' );
	}

	public function category(): string {
		return 'timber-kit';
	}

	public function method(): string {
		return self::METHOD_EFFECT;
	}

	public function run(): Result {
		$plan = new CopyFieldDriftPlan();
		try {
			$ids = $this->fields->recentOriginals( $this->fields->postTypes(), $this->scan_limit );
			foreach ( array_chunk( $ids, $this->batch_size ) as $batch ) {
				$this->fields->inspect( $plan, $batch );
			}
		} catch ( \RuntimeException $e ) {
			return Result::recommended(
				/* translators: %s: error message. */
				sprintf( __( 'The Copy fields could not be compared. %s', 'timber-kit' ), $e->getMessage() )
			);
		}

		if ( 0 === $plan->pairsChecked() ) {
			return Result::good( __( 'No post has a translation, so there was nothing to compare.', 'timber-kit' ) );
		}

		$notes   = count( $ids ) >= $this->scan_limit
			? ' ' . sprintf(
				/* translators: %d: scan limit. */
				__( 'This check inspected the %d last modified originals only; the command `wp timber-kit wpml-sync-copy-fields` inspects every post.', 'timber-kit' ),
				$this->scan_limit
			)
			: '';
		$skipped = array_sum( array_map( 'count', $plan->unresolved( CopyFields::NO_KEY_ROW ) ) );
		if ( $skipped > 0 ) {
			$notes .= ' ' . sprintf(
				/* translators: %d: number of values. */
				__( '%d value(s) could not be compared, because the original has no valid ACF key row; see `wp timber-kit acf-key-rows`.', 'timber-kit' ),
				$skipped
			);
		}
		$drifted = $plan->drifted();

		if ( array() === $drifted ) {
			return Result::good(
				sprintf(
					/* translators: 1: number of originals, 2: number of translations. */
					__( 'Copy fields of %1$d original(s) match in all %2$d translation(s).', 'timber-kit' ),
					$plan->sourcesChecked(),
					$plan->pairsChecked()
				) . $notes
			);
		}

		$samples = array_map(
			static fn ( array $drift ): string => sprintf(
				'%d → %d %s [%s] %s ≠ %s',
				$drift['source'],
				$drift['translation'],
				$drift['language'],
				$drift['key'],
				CopyFieldDriftPlan::display( $drift['source_value'] ),
				CopyFieldDriftPlan::display( $drift['translation_value'] )
			),
			array_slice( $drifted, 0, self::SAMPLES )
		);

		return Result::recommended(
			sprintf(
				/* translators: 1: number of values, 2: number of originals, 3: sample differences. */
				__( '%1$d Copy value(s) of %2$d original(s) differ in a translation, e.g. %3$s. A script probably wrote the original without saving the post.', 'timber-kit' ),
				count( $drifted ),
				$plan->sourcesDrifted(),
				implode( '; ', $samples )
			) . $notes,
			'<p>' . __( 'Review the differences with `wp timber-kit wpml-sync-copy-fields`, then copy the original values with `--apply --all`.', 'timber-kit' ) . '</p>'
		);
	}
}
