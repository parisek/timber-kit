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
 * I/O here is not unit-tested (same doctrine as the other `Cli/*` commands);
 * {@see options()} is.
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
	 *   only the translation has is deleted, as WPML does on a post save. Needs
	 *   --post, --post_type or --all.
	 *
	 * [--all]
	 * : Every post type WPML translates, except attachments. The default scope of
	 *   a report; --apply has to name it.
	 *
	 * [--post_type=<csv>]
	 * : Limit the scan to these post types.
	 *
	 * [--post=<id>]
	 * : One original and its translations.
	 *
	 * ## EXAMPLES
	 *
	 *     wp timber-kit wpml-sync-copy-fields
	 *     wp timber-kit wpml-sync-copy-fields --apply --all
	 *     wp timber-kit wpml-sync-copy-fields --post_type=flat
	 *     wp timber-kit wpml-sync-copy-fields --apply --post=1651
	 *
	 * @param array<int, string>         $args       Positional args (unused).
	 * @param array<string, string|bool> $assoc_args Associative args.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		if ( ! CopyFields::isAvailable() ) {
			\WP_CLI::error( 'WPML is not active.' );
			return;
		}

		try {
			$this->execute( self::options( $assoc_args ) );
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			\WP_CLI::error( $e->getMessage() );
		}
	}

	/**
	 * What the arguments ask for. Anything unclear throws, because a wrong guess
	 * writes to the whole site.
	 *
	 * WP-CLI drops `--post` without a value and only prints a warning. The
	 * command cannot see it, so --apply has to name its scope.
	 *
	 * @param array<string, string|bool> $assoc_args
	 * @return array{apply: bool, post: int|null, post_types: list<string>|null} Null post types: all.
	 * @throws \InvalidArgumentException
	 */
	public static function options( array $assoc_args ): array {
		foreach ( array( 'apply', 'dry-run', 'all' ) as $flag ) {
			if ( ! is_bool( $assoc_args[ $flag ] ?? false ) ) {
				throw new \InvalidArgumentException( sprintf( '--%s takes no value.', $flag ) );
			}
		}

		$apply  = true === ( $assoc_args['apply'] ?? false );
		$scopes = array_filter( array(
			isset( $assoc_args['post'] ),
			isset( $assoc_args['post_type'] ),
			true === ( $assoc_args['all'] ?? false ),
		) );
		if ( $apply && isset( $assoc_args['dry-run'] ) ) {
			throw new \InvalidArgumentException( 'Use either --apply or --dry-run.' );
		}
		if ( count( $scopes ) > 1 ) {
			throw new \InvalidArgumentException( 'Use only one of --post, --post_type and --all.' );
		}
		if ( $apply && array() === $scopes ) {
			throw new \InvalidArgumentException( '--apply needs --post=<id>, --post_type=<csv> or --all.' );
		}

		$post = null;
		if ( isset( $assoc_args['post'] ) ) {
			$post = is_string( $assoc_args['post'] ) && ctype_digit( $assoc_args['post'] ) ? (int) $assoc_args['post'] : 0;
			if ( 0 === $post ) {
				throw new \InvalidArgumentException( '--post needs the id of one post.' );
			}
		}

		$post_types = null;
		if ( isset( $assoc_args['post_type'] ) ) {
			$post_types = is_string( $assoc_args['post_type'] )
				? array_values( array_filter( array_map( 'trim', explode( ',', $assoc_args['post_type'] ) ), static fn ( string $type ): bool => '' !== $type ) )
				: array();
			if ( array() === $post_types ) {
				throw new \InvalidArgumentException( '--post_type needs at least one post type.' );
			}
		}

		return array(
			'apply'      => $apply,
			'post'       => $post,
			'post_types' => $post_types,
		);
	}

	/**
	 * @param array{apply: bool, post: int|null, post_types: list<string>|null} $options
	 */
	private function execute( array $options ): void {
		$fields = new CopyFields();
		$plan   = new CopyFieldDriftPlan();

		if ( null !== $options['post'] ) {
			// WPML would copy a translation over its original.
			if ( ! $fields->isOriginal( $options['post'] ) ) {
				throw new \InvalidArgumentException( sprintf( 'Post %d is not an original with a translation. Pass the id of the original.', $options['post'] ) );
			}
			$fields->inspect( $plan, array( $options['post'] ) );
		} else {
			$post_types = $options['post_types'] ?? $fields->postTypes();
			if ( array() === $post_types ) {
				throw new \InvalidArgumentException( 'WPML translates no post type on this site.' );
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

		$unresolved = $plan->unresolved();
		if ( array() !== $unresolved ) {
			$samples = array();
			foreach ( array_slice( $unresolved, 0, 5, true ) as $source_id => $keys ) {
				$samples[] = sprintf( '%d (%s)', $source_id, implode( ', ', array_slice( $keys, 0, 5 ) ) );
			}
			\WP_CLI::warning( sprintf(
				'Skipped %d value(s) on %d original(s) that have no ACF key row, so WPML cannot tell the field type: %s. Run `wp timber-kit acf-key-rows` first; it covers top-level fields.',
				array_sum( array_map( 'count', $unresolved ) ),
				count( $unresolved ),
				implode( '; ', $samples )
			) );
		}

		$drifted = $plan->drifted();
		if ( array() === $drifted ) {
			\WP_CLI::success( array() === $unresolved ? 'Every Copy field matches the original.' : 'Every Copy field that could be compared matches the original.' );
			return;
		}

		$this->report( $plan );

		if ( ! $options['apply'] ) {
			\WP_CLI::log( 'Dry-run only. Re-run with --apply and --post, --post_type or --all to copy the original values.' );
			return;
		}

		$this->repair( $fields, $plan );
	}

	private function repair( CopyFields $fields, CopyFieldDriftPlan $plan ): void {
		$sources = array();
		foreach ( $plan->repairs() as $source_id => $keys ) {
			// The scan can take minutes. Write only what the report showed and what
			// still holds: WPML would copy from a post that is no longer the original.
			if ( ! $fields->isOriginal( $source_id ) ) {
				\WP_CLI::warning( sprintf( 'Skipped post %d: it is no longer an original with a translation.', $source_id ) );
				continue;
			}
			$now = new CopyFieldDriftPlan();
			$fields->inspect( $now, array( $source_id ) );
			foreach ( array_intersect( $keys, $now->repairs()[ $source_id ] ?? array() ) as $key ) {
				$fields->sync( $source_id, $key );
			}
			$sources[] = $source_id;
			$this->freeMemory();
		}

		// WPML's action returns nothing, so compare again instead of trusting it.
		$after = new CopyFieldDriftPlan();
		foreach ( array_chunk( $sources, self::BATCH_SIZE ) as $batch ) {
			$fields->inspect( $after, $batch );
		}
		foreach ( array_unique( array_column( $plan->drifted(), 'translation' ) ) as $translation_id ) {
			clean_post_cache( $translation_id );
		}

		if ( array() !== $after->drifted() ) {
			\WP_CLI::log( 'Different after the sync:' );
			$this->report( $after );
			\WP_CLI::error( 'Some values still differ. A callback on the site may change them while WPML copies.' );
			return;
		}

		\WP_CLI::success( sprintf( 'Copied the values of %d original(s). Every compared Copy field on them now matches.', count( $sources ) ) );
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
