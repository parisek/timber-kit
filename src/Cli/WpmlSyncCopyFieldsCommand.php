<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Cli;

use Parisek\TimberKit\Wpml\CopyFieldDriftPlan;
use Parisek\TimberKit\Wpml\CopyFields;

/**
 * `wp timber-kit wpml-sync-copy-fields` — find translations whose Copy fields
 * no longer match the original and, with `--apply`, copy them again.
 *
 * `wp timber-kit acfml-sync-preferences` repairs what WPML knows about the
 * fields; this command repairs the values.
 *
 * Thin adapter over {@see CopyFields} and {@see CopyFieldDriftPlan}; the WP_CLI
 * I/O here is not unit-tested (same doctrine as the other `Cli/*` commands).
 *
 * It never calls `wpml_make_post_duplicates`, which overwrites the title and
 * content of every translation.
 *
 * Scope: postmeta, current site. Term, user and options meta are out of scope.
 */
class WpmlSyncCopyFieldsCommand {

	private const BATCH_SIZE = 100;

	/**
	 * Report or repair translations whose Copy fields differ from the original.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Explicit alias of the default behavior: report, change nothing.
	 *
	 * [--apply]
	 * : Copy the original values to the translations through WPML. A value that
	 *   only the translation has is deleted, as WPML does on a post save.
	 *
	 * [--post_type=<csv>]
	 * : Limit the scan to these post types. Default: every post type WPML
	 *   translates, except attachments.
	 *
	 * [--post=<id>]
	 * : One original and its translations.
	 *
	 * ## EXAMPLES
	 *
	 *     wp timber-kit wpml-sync-copy-fields
	 *     wp timber-kit wpml-sync-copy-fields --apply
	 *     wp timber-kit wpml-sync-copy-fields --post_type=flat
	 *     wp timber-kit wpml-sync-copy-fields --apply --post=1651
	 *
	 * @param array<int, string>    $args       Positional args (unused).
	 * @param array<string, string> $assoc_args Associative args.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		if ( ! CopyFields::isAvailable() ) {
			\WP_CLI::error( 'WPML is not active.' );
			return;
		}
		if ( isset( $assoc_args['apply'], $assoc_args['dry-run'] ) ) {
			\WP_CLI::error( 'Use either --apply or --dry-run.' );
			return;
		}

		$fields = new CopyFields();
		$plan   = new CopyFieldDriftPlan();

		if ( isset( $assoc_args['post'] ) ) {
			$post_id = (int) $assoc_args['post'];
			// WPML would copy a translation over its original.
			if ( ! $fields->isOriginal( $post_id ) ) {
				\WP_CLI::error( sprintf( 'Post "%s" is not an original with a translation. Pass the id of the original.', $assoc_args['post'] ) );
				return;
			}
			$fields->inspect( $plan, array( $post_id ) );
		} else {
			$post_types = isset( $assoc_args['post_type'] )
				? array_values( array_filter( array_map( 'trim', explode( ',', (string) $assoc_args['post_type'] ) ) ) )
				: $fields->postTypes();
			if ( array() === $post_types ) {
				\WP_CLI::error( 'WPML translates no post type on this site.' );
				return;
			}

			$last_id = 0;
			do {
				$ids = $fields->originals( $post_types, $last_id, self::BATCH_SIZE );
				$fields->inspect( $plan, $ids );
				$last_id = array() === $ids ? $last_id : max( $ids );
				$this->freeMemory();
			} while ( count( $ids ) === self::BATCH_SIZE );

			$ambiguous = $fields->ambiguousGroups( $post_types );
			if ( $ambiguous > 0 ) {
				\WP_CLI::warning( sprintf( 'Skipped %d translation group(s) in which WPML stores more than one original.', $ambiguous ) );
			}
		}

		\WP_CLI::log( sprintf( 'Checked %d original(s) with %d translation(s).', $plan->sourcesChecked(), $plan->pairsChecked() ) );

		$drifted = $plan->drifted();
		if ( array() === $drifted ) {
			\WP_CLI::success( 'Every Copy field matches the original.' );
			return;
		}

		$this->report( $plan );

		if ( ! isset( $assoc_args['apply'] ) ) {
			\WP_CLI::log( 'Dry-run only. Re-run with --apply to copy the original values.' );
			return;
		}

		foreach ( $plan->repairs() as $source_id => $keys ) {
			foreach ( $keys as $key ) {
				$fields->sync( $source_id, $key );
			}
			$this->freeMemory();
		}

		// WPML's action returns nothing, so compare again instead of trusting it.
		$after = new CopyFieldDriftPlan();
		foreach ( array_chunk( array_keys( $plan->repairs() ), self::BATCH_SIZE ) as $batch ) {
			$fields->inspect( $after, $batch );
		}
		foreach ( array_unique( array_column( $drifted, 'translation' ) ) as $translation_id ) {
			clean_post_cache( $translation_id );
		}

		if ( array() !== $after->drifted() ) {
			\WP_CLI::log( 'Still different after the sync:' );
			$this->report( $after );
			\WP_CLI::error( sprintf( '%d of %d value(s) still differ. A callback on the site may change them while WPML copies.', count( $after->drifted() ), count( $drifted ) ) );
			return;
		}

		\WP_CLI::success( sprintf( 'Copied %d value(s) from %d original(s).', count( $drifted ), $plan->sourcesDrifted() ) );
	}

	private function report( CopyFieldDriftPlan $plan ): void {
		\WP_CLI\Utils\format_items(
			'table',
			array_map(
				static fn ( array $drift ): array => array(
					'original'          => $drift['source'],
					'translation'       => $drift['translation'],
					'language'          => $drift['language'],
					'field'             => $drift['key'],
					'original_value'    => CopyFieldDriftPlan::display( $drift['source_value'] ),
					'translation_value' => CopyFieldDriftPlan::display( $drift['translation_value'] ),
				),
				$plan->drifted()
			),
			array( 'original', 'translation', 'language', 'field', 'original_value', 'translation_value' )
		);
		\WP_CLI::log( sprintf(
			'%d value(s) differ on %d original(s). %d of them exist only in the translation; a sync deletes them.',
			count( $plan->drifted() ),
			$plan->sourcesDrifted(),
			$plan->deletions()
		) );
	}

	private function freeMemory(): void {
		if ( function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}
}
