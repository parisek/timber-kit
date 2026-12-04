<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Cli;

use Parisek\TimberKit\Acf\KeyRowPlan;
use Parisek\TimberKit\Acf\KeyRows;

/**
 * `wp timber-kit acf-key-rows` — find ACF values without their `_<name>` key
 * row and, with `--apply`, add the missing rows.
 *
 * {@see \Parisek\TimberKit\Helpers::formatFields()} does not return a value
 * whose key row is missing; `get_field()` does. Run this once before a theme
 * switches from `get_field()` to `formatFields()`, and before
 * `wp timber-kit acfml-sync-preferences`, which skips the same values.
 *
 * Thin adapter over {@see KeyRows} and {@see KeyRowPlan}; the WP_CLI I/O here
 * is intentionally not unit-tested (same doctrine as
 * AcfmlSyncPreferencesCommand).
 *
 * Scope: postmeta, top-level fields, current site. Term, user and options
 * meta and repeater subfields are out of scope.
 */
class AcfKeyRowsCommand {

	private const BATCH_SIZE = 200;

	/**
	 * Report or repair ACF values that have lost their field key row.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Explicit alias of the default behavior — report, change nothing.
	 *
	 * [--apply]
	 * : Add the missing key rows. Existing rows are never changed.
	 *
	 * [--post_type=<csv>]
	 * : Limit the scan to these post types. Default: every post type except
	 *   revisions and menu items.
	 *
	 * ## EXAMPLES
	 *
	 *     wp timber-kit acf-key-rows
	 *     wp timber-kit acf-key-rows --apply
	 *     wp timber-kit acf-key-rows --post_type=faq,review
	 *
	 * @param array<int, string>    $args       Positional args (unused).
	 * @param array<string, string> $assoc_args Associative args.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		if ( ! function_exists( 'acf_get_field_groups' ) ) {
			\WP_CLI::error( 'ACF is not active — acf_get_field_groups() unavailable.' );
			return;
		}

		$post_types = isset( $assoc_args['post_type'] )
			? array_values( array_filter( array_map( 'trim', explode( ',', (string) $assoc_args['post_type'] ) ) ) )
			: array();

		$rows    = new KeyRows();
		$plan    = new KeyRowPlan();
		$scanned = 0;
		$last_id = 0;

		do {
			$ids = $rows->candidatePostIds( $post_types, $last_id, self::BATCH_SIZE );
			foreach ( $ids as $id ) {
				$plan->add( $id, $rows->postType( $id ), $rows->missing( $id ) );
				$last_id = $id;
				++$scanned;
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		} while ( count( $ids ) === self::BATCH_SIZE );

		$summary = $plan->summary( 20 );

		\WP_CLI::log( sprintf( 'Inspected %d post(s) that hold a value named like an ACF field without a key row.', $scanned ) );

		if ( 0 === $summary['rows'] ) {
			\WP_CLI::success( 'No ACF value is missing its key row.' );
			return;
		}

		foreach ( $summary['by_field'] as $label => $count ) {
			\WP_CLI::log( sprintf( '  %s: %d', $label, $count ) );
		}
		\WP_CLI::log( sprintf(
			'%d key row(s) missing on %d post(s). Posts: %s%s',
			$summary['rows'],
			$summary['posts'],
			implode( ', ', array_map( 'strval', $summary['post_ids'] ) ),
			$summary['posts'] > count( $summary['post_ids'] ) ? ', …' : ''
		) );

		if ( ! isset( $assoc_args['apply'] ) ) {
			\WP_CLI::log( 'Dry-run only. Re-run with --apply to add the rows.' );
			return;
		}

		$written = 0;
		foreach ( array_keys( $plan->rows() ) as $post_id ) {
			$written += $rows->repair( $post_id );
		}

		if ( $written !== $summary['rows'] ) {
			\WP_CLI::warning( sprintf( 'Added %d of %d row(s); the rest changed since the scan or could not be written.', $written, $summary['rows'] ) );
			return;
		}

		\WP_CLI::success( sprintf( 'Added %d key row(s) on %d post(s).', $written, $summary['posts'] ) );
	}
}
