<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Cli;

use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Report;
use Parisek\TimberKit\Health\RunContext;

/**
 * Run the kit's health checks: the same set Tools → Site Health shows.
 *
 * Reads `StarterBase::health_check_set()`, so the project override and
 * `timber_kit_health_checks` apply. Reads only; a check that cannot run
 * reports itself and the others still run.
 *
 * ## OPTIONS
 *
 * [--format=<format>]
 * : Output format.
 * ---
 * default: table
 * options:
 *   - table
 *   - json
 * ---
 *
 * [--check=<ids>]
 * : Only these checks, comma-separated ids (see the table's `id` column).
 *
 * [--category=<slug>]
 * : Only checks of this category: security, caching, seo, performance, mail, a11y, timber-kit.
 *
 * [--cached]
 * : Let a check answer from its cached measurement. Default: measure again.
 *
 * [--unmasked]
 * : Print e-mail addresses in full. Default: only the domain (`***@example.cz`).
 *
 * ## EXIT STATUS
 *
 * 0 every check is good; 1 a check is recommended or could not run;
 * 2 a check is critical; 3 the command cannot give a true answer
 * (plugins skipped, unknown check id).
 *
 * ## EXAMPLES
 *
 *     wp timber-kit health
 *     wp timber-kit health --format=json
 *     wp timber-kit health --check=rest_users_restricted,xmlrpc_disabled
 */
class HealthCommand {

	/** @var \Closure(): array<string, HealthCheck> */
	private readonly \Closure $checks;

	/**
	 * @param callable(): array<string, HealthCheck> $checks Returns the site's check set.
	 */
	public function __construct( callable $checks ) {
		$this->checks = \Closure::fromCallable( $checks );
	}

	/**
	 * @param array<int, string>   $args       Positional arguments (none).
	 * @param array<string, mixed> $assoc_args Options.
	 */
	public function __invoke( $args, $assoc_args ): void {
		// Without plugins, a check that reads a plugin either vanishes or
		// reports the plugin as inactive: a false "good".
		if ( self::pluginsSkipped() ) {
			\WP_CLI::error( 'Run without --skip-plugins: a check that reads a plugin would report a false result.', false );
			\WP_CLI::halt( 3 );
			return;
		}

		if ( empty( $assoc_args['cached'] ) ) {
			add_filter( 'timber_kit_health_use_cache', '__return_false' );
		}

		$report = new Report( ( $this->checks )(), empty( $assoc_args['unmasked'] ) );
		$ids    = self::ids( (string) ( $assoc_args['check'] ?? '' ) );

		$unknown = $report->unknownIds( $ids );
		if ( array() !== $unknown ) {
			\WP_CLI::error( 'Unknown check id: ' . implode( ', ', $unknown ) . '. Run `wp timber-kit health` for the list.', false );
			\WP_CLI::halt( 3 );
			return;
		}

		$category = isset( $assoc_args['category'] ) ? (string) $assoc_args['category'] : null;
		$rows     = $report->run( $ids, $category );

		if ( 'json' === ( $assoc_args['format'] ?? 'table' ) ) {
			\WP_CLI::line(
				(string) wp_json_encode(
					array(
						'site'         => home_url( '/' ),
						'generated_at' => gmdate( 'c' ),
						'context'      => RunContext::collect(),
						'counts'       => Report::counts( $rows ),
						'exit_code'    => Report::exitCode( $rows ),
						'checks'       => $rows,
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
				)
			);
		} else {
			if ( function_exists( '\WP_CLI\Utils\format_items' ) ) {
				\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'status', 'category', 'summary' ) );
			} else {
				foreach ( $rows as $row ) {
					\WP_CLI::line( $row['status'] . "\t" . $row['id'] . "\t" . $row['summary'] );
				}
			}
		}

		\WP_CLI::halt( Report::exitCode( $rows ) );
	}

	/**
	 * @return list<string>
	 */
	private static function ids( string $list ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', $list ) ), static fn ( string $id ): bool => '' !== $id ) );
	}

	private static function pluginsSkipped(): bool {
		$config = \WP_CLI::get_runner()->config ?? null;

		return is_array( $config ) && ! empty( $config['skip-plugins'] );
	}
}
