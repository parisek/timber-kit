<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Cli;

use Parisek\TimberKit\Acfml\PostMetaKeys;
use Parisek\TimberKit\Acfml\PreferencePrunePlan;
use Parisek\TimberKit\Acfml\PreferenceSyncPlan;

/**
 * `wp timber-kit acfml-sync-preferences` — reconcile WPML's
 * `custom_fields_translation` dictionary with ACF field definitions.
 *
 * WPML packs custom fields into translation jobs by exact meta-key lookup;
 * ACFML materialises dictionary entries only on admin field-group save or on
 * value save through the ACF pipeline. Meta written programmatically
 * (importers, WPML duplication, direct writes) therefore never gets entries
 * and is silently excluded from translation jobs. This command walks existing
 * postmeta, resolves each key's field definition via its `_<key>` field-key
 * companion, and registers the exact key with the definition's
 * `wpml_cf_preferences` — the same result an admin re-save of every post
 * would produce. Intended as a deploy step after `wp timber-kit updates`.
 *
 * Thin adapter over {@see PreferenceSyncPlan}: accumulation, conflict
 * detection and patch computation live in a unit-tested pure class; the
 * WP_CLI I/O here is intentionally not unit-tested (same doctrine as
 * ConvertUtf8mb4Command).
 *
 * On WPML 5 (feature-detected through `wpml_resolve_custom_field_preferences`,
 * not a version compare) the dictionary is no longer the only source: WPML
 * resolves a key with no entry at runtime, and ACFML 5 supplies rules for
 * repeater and group rows. Keys the resolver already answers with the same
 * preference are left out of the patch — ACFML's `CollapseSubfieldSettings`
 * upgrade deletes exactly those entries, and re-adding them would fight it.
 * On WPML 4 the function does not exist and the command behaves as before.
 *
 * With `--prune` the command also removes the entries of repeater and flexible
 * content rows that no post holds any more; {@see PreferencePrunePlan} has the
 * rules.
 *
 * Scope: postmeta of the current site only. Term meta, options-page meta,
 * user meta and multisite network sweeps are deliberately out of scope for
 * now — run per-site via `wp --url=…` on multisite.
 */
class AcfmlSyncPreferencesCommand {

	private const BATCH_SIZE = 100;

	/**
	 * Register WPML translation preferences for existing ACF postmeta keys.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Explicit alias of the default behavior — print the plan, change nothing.
	 *
	 * [--apply]
	 * : Write the computed entries into WPML's dictionary. Without it the
	 *   command only reports what would be registered. Newly-translatable keys
	 *   trigger WPML's ProcessNewTranslatableFields background task, flagging
	 *   affected translations as needing update — that backlog is the point.
	 *
	 * [--post_type=<csv>]
	 * : Limit the scan to these post types. Default: every WPML-translatable
	 *   post type. Does not limit --prune, which looks for a key in all postmeta.
	 *
	 * [--prune]
	 * : Also remove the entries of repeater and flexible content rows that no
	 *   post holds any more. Reports only, unless --apply is given too.
	 *
	 * [--include-translatable]
	 * : With --prune, also remove the entries set to Translate or Copy once. On
	 *   WPML 4, and on a site upgraded from it, the next save of any original
	 *   can then mark its translations as needing update.
	 *
	 * ## EXAMPLES
	 *
	 *     wp timber-kit acfml-sync-preferences
	 *     wp timber-kit acfml-sync-preferences --apply
	 *     wp timber-kit acfml-sync-preferences --apply --post_type=room_type
	 *     wp timber-kit acfml-sync-preferences --prune
	 *     wp timber-kit acfml-sync-preferences --prune --apply
	 *
	 * @param array<int, string>         $args       Positional args (unused).
	 * @param array<string, string|bool> $assoc_args Associative args.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		global $iclTranslationManagement;

		if ( ! function_exists( 'acf_get_field' ) ) {
			\WP_CLI::error( 'ACF is not active — acf_get_field() unavailable.' );
			return;
		}
		if ( ! class_exists( '\TranslationManagement' ) || ! $iclTranslationManagement instanceof \TranslationManagement ) {
			\WP_CLI::error( 'WPML Translation Management is not active.' );
			return;
		}

		// WP-CLI passes `--no-apply` as false, so isset() is not enough.
		$prune        = false !== ( $assoc_args['prune'] ?? false );
		$translatable = false !== ( $assoc_args['include-translatable'] ?? false );
		$apply        = false !== ( $assoc_args['apply'] ?? false ) && false === ( $assoc_args['dry-run'] ?? false );

		$post_types = isset( $assoc_args['post_type'] )
			? array_values( array_filter( array_map( 'trim', explode( ',', (string) $assoc_args['post_type'] ) ) ) )
			: $this->translatablePostTypes();

		if ( array() === $post_types ) {
			\WP_CLI::error( 'No translatable post types found — pass --post_type=<csv> explicitly.' );
			return;
		}

		$plan = new PreferenceSyncPlan(
			static function ( string $field_key ): ?array {
				$field = acf_get_field( $field_key );
				return is_array( $field ) ? $field : null;
			}
		);

		$scanned = $this->collectPostmeta( $plan, $post_types );

		$current = isset( $iclTranslationManagement->settings['custom_fields_translation'] )
			&& is_array( $iclTranslationManagement->settings['custom_fields_translation'] )
			? $iclTranslationManagement->settings['custom_fields_translation']
			: array();

		$patch   = $plan->patch( $current );
		$summary = $plan->summary();

		$core_resolved = 0;
		if ( function_exists( 'wpml_resolve_custom_field_preferences' ) && array() !== $patch ) {
			$resolved = wpml_resolve_custom_field_preferences( array_keys( $patch ) );
			$kept     = PreferenceSyncPlan::withoutCoreResolved( $patch, is_array( $resolved ) ? $resolved : array() );

			$core_resolved = count( $patch ) - count( $kept );
			$patch         = $kept;
		}

		\WP_CLI::log( sprintf( 'Scanned %d post(s) of type(s): %s', $scanned, implode( ', ', $post_types ) ) );
		foreach ( $summary['registered_by_preference'] as $pref => $count ) {
			\WP_CLI::log( sprintf( '  preference %d (%s): %d key(s)', $pref, $this->prefLabel( $pref ), $count ) );
		}
		if ( $core_resolved > 0 ) {
			\WP_CLI::log( sprintf( 'Left to WPML runtime resolution: %d key(s) it already resolves to the same preference', $core_resolved ) );
		}
		\WP_CLI::log( sprintf( 'Dictionary entries to write: %d (of %d currently registered)', count( $patch ), count( $current ) ) );

		foreach ( $summary['conflicts'] as $key => $prefs ) {
			\WP_CLI::warning( sprintf(
				'Conflict: meta key "%s" resolves to preferences [%s] across posts — skipped, resolve the field definitions first.',
				$key,
				implode( ', ', array_map( 'strval', $prefs ) )
			) );
		}

		if ( array() !== $summary['unresolvable'] ) {
			$sample = array_slice( $summary['unresolvable'], 0, 20 );
			\WP_CLI::warning( sprintf(
				'%d meta key(s) reference an ACF field without a resolvable wpml_cf_preferences — skipped: %s%s',
				count( $summary['unresolvable'] ),
				implode( ', ', $sample ),
				count( $summary['unresolvable'] ) > count( $sample ) ? ', …' : ''
			) );
		}

		$removals = array();
		if ( $prune ) {
			try {
				$removals = $this->planPrune( $current, $translatable );
			} catch ( \RuntimeException $e ) {
				\WP_CLI::error( $e->getMessage() . ' Nothing was written.' );
				return;
			}
		}

		if ( array() === $patch && array() === $removals ) {
			\WP_CLI::success( 'Dictionary already in sync — nothing to write.' );
			return;
		}

		if ( ! $apply ) {
			\WP_CLI::log( 'Dry-run only. Re-run with --apply to write the changes.' );
			return;
		}

		// Patch-only merge: touch exactly the computed keys, never rebuild the
		// dictionary. save_settings() still persists the whole
		// settings snapshot loaded at bootstrap, so a write racing within the
		// same request window can be lost — acceptable for a deploy step.
		foreach ( $patch as $key => $pref ) {
			$iclTranslationManagement->settings['custom_fields_translation'][ $key ] = $pref;
		}
		if ( array() !== $patch ) {
			$iclTranslationManagement->save_settings();
		}

		$left = $this->remove( $removals );
		if ( array() !== $left ) {
			\WP_CLI::error( sprintf(
				'WPML kept %d of %d entr(ies) to remove: %s%s',
				count( $left ),
				count( $removals ),
				implode( ', ', array_slice( $left, 0, 10 ) ),
				count( $left ) > 10 ? ', …' : ''
			) );
			return;
		}

		\WP_CLI::success( sprintf( 'Registered %d dictionary entr(ies).', count( $patch ) )
			. ( $prune ? sprintf( ' Removed %d.', count( $removals ) ) : '' ) );
	}

	/**
	 * Remove entries from the dictionary.
	 *
	 * WPML 5 keeps the dictionary in its own table and refuses a settings save
	 * that drops more than half of it, with nothing but a log line. Its delete
	 * function has no such limit. It is detected, not tied to a version. Both
	 * paths are checked against the stored settings afterwards.
	 *
	 * @param list<string> $keys
	 * @return list<string> Keys that are still stored.
	 */
	private function remove( array $keys ): array {
		global $iclTranslationManagement;

		if ( array() === $keys ) {
			return array();
		}

		$has_api = function_exists( 'wpml_delete_custom_field_preferences' );
		if ( $has_api ) {
			wpml_delete_custom_field_preferences( $keys, 'post' );
		}
		// Also with the API: a later save in this request would write them back.
		foreach ( $keys as $key ) {
			unset( $iclTranslationManagement->settings['custom_fields_translation'][ $key ] );
		}
		if ( ! $has_api ) {
			$iclTranslationManagement->save_settings();
		}

		$settings = get_option( 'icl_sitepress_settings' );
		$stored   = is_array( $settings ) ? ( $settings['translation-management']['custom_fields_translation'] ?? array() ) : array();

		return array_values( array_filter( $keys, static fn ( string $key ): bool => isset( $stored[ $key ] ) ) );
	}

	/**
	 * Report the entries of rows that no longer exist and return their keys.
	 *
	 * @param array<int|string, int|string> $current Current dictionary.
	 * @param bool                          $translatable Include Translate and Copy once entries.
	 * @return list<string>
	 * @throws \RuntimeException When ACF has no fields or postmeta cannot be read.
	 */
	private function planPrune( array $current, bool $translatable ): array {
		global $iclTranslationManagement;

		$fields = array();
		foreach ( acf_get_field_groups() as $group ) {
			$fields = array_merge( $fields, acf_get_fields( $group ) ?: array() );
		}
		// The field names tell a number in a name from a row index.
		if ( array() === $fields ) {
			throw new \RuntimeException( 'ACF has no fields, so --prune cannot tell which keys are rows.' );
		}

		$locked  = $iclTranslationManagement->settings['custom_fields_readonly_config'] ?? array();
		$plan    = new PreferencePrunePlan( $current, $fields, is_array( $locked ) ? $locked : array() );
		$present = PostMetaKeys::existing( $plan->keysToCheck() );
		$summary = $plan->summary( $present );
		$removed = $plan->removals( $present, $translatable );

		\WP_CLI::log( sprintf( 'Registered keys: %d', $summary['total'] ) );
		\WP_CLI::log( sprintf( '  without a row index: %d (never removed)', $summary['plain'] ) );
		\WP_CLI::log( sprintf( '  _<name> companions: %d', $summary['companions'] ) );
		\WP_CLI::log( sprintf( '  with a row index: %d', $summary['indexed'] ) );
		\WP_CLI::log( sprintf( '    still in postmeta: %d', $summary['present'] ) );
		if ( $summary['locked'] > 0 ) {
			\WP_CLI::log( sprintf( '    set by a wpml-config.xml, kept: %d', $summary['locked'] ) );
		}
		if ( $summary['foreign'] > 0 ) {
			\WP_CLI::log( sprintf( '    not recognised as ACF, kept: %d', $summary['foreign'] ) );
		}
		\WP_CLI::log( sprintf( '    in no postmeta row: %d', $summary['orphaned'] ) );
		foreach ( array_slice( $summary['families'], 0, 10, true ) as $family => $count ) {
			\WP_CLI::log( sprintf( '      %s: %d', $family, $count ) );
		}
		if ( count( $summary['families'] ) > 10 ) {
			\WP_CLI::log( sprintf( '      … and %d more field(s)', count( $summary['families'] ) - 10 ) );
		}
		if ( $summary['translatable'] > 0 && ! $translatable ) {
			\WP_CLI::log( sprintf(
				'Kept %d of them, set to Translate or Copy once: removing them can mark translations as needing update. Add --include-translatable to remove them too.',
				$summary['translatable']
			) );
		}
		\WP_CLI::log( sprintf( 'Dictionary entries to remove, companions included: %d', count( $removed ) ) );

		return $removed;
	}

	/**
	 * WPML-translatable post types, from SitePress.
	 *
	 * @return list<string>
	 */
	private function translatablePostTypes(): array {
		global $sitepress;

		if ( ! class_exists( '\SitePress' ) || ! $sitepress instanceof \SitePress ) {
			return array();
		}

		$documents = $sitepress->get_translatable_documents( false );

		return array_values( array_map( 'strval', array_keys( $documents ) ) );
	}

	/**
	 * Feed every matching post's meta into the plan, batched by ID so the
	 * scan never loads all postmeta into memory at once.
	 *
	 * @param list<string> $post_types
	 * @return int Number of posts scanned.
	 */
	private function collectPostmeta( PreferenceSyncPlan $plan, array $post_types ): int {
		global $wpdb;

		$placeholders = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
		$scanned      = 0;
		$last_id      = 0;

		do {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders string is built from array_fill, values go through prepare().
			$ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( {$placeholders} ) AND post_status != 'auto-draft' AND ID > %d ORDER BY ID ASC LIMIT %d",
				array_merge( $post_types, array( $last_id, self::BATCH_SIZE ) )
			) );

			if ( ! is_array( $ids ) || array() === $ids ) {
				break;
			}

			foreach ( $ids as $id ) {
				$meta = get_post_meta( (int) $id );
				if ( is_array( $meta ) ) {
					$plan->collect( $meta );
				}
				$scanned++;
				$last_id = (int) $id;
			}

			// Meta accumulates in the object cache during the scan — drop it
			// between batches so large sites stay flat on memory.
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		} while ( count( $ids ) === self::BATCH_SIZE );

		return $scanned;
	}

	private function prefLabel( int $pref ): string {
		return match ( $pref ) {
			PreferenceSyncPlan::PREF_IGNORE    => 'don\'t translate',
			PreferenceSyncPlan::PREF_COPY      => 'copy',
			PreferenceSyncPlan::PREF_TRANSLATE => 'translate',
			PreferenceSyncPlan::PREF_COPY_ONCE => 'copy once',
			default                            => 'unknown',
		};
	}
}
