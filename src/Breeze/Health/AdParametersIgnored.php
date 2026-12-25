<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Breeze\Health;

use Parisek\TimberKit\Breeze\AdParameters;
use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Result;

/**
 * Config check: does Breeze ignore the ad parameters the project wants?
 *
 * A parameter that is not on the list turns every ad click into an uncached
 * page, and nothing reports it.
 *
 * Breeze reads its list before plugins and the theme, so the hook seen from
 * here proves nothing by itself: a callback the theme added looks the same and
 * comes too late. Only the kit's own file records that it ran early, so the
 * check is good only with that file.
 *
 * StarterBase registers the check only when Breeze is active.
 */
final class AdParametersIgnored implements HealthCheck {

	public function id(): string {
		return 'breeze_ad_parameters';
	}

	public function label(): string {
		return __( 'Ad clicks are served from the page cache', 'timber-kit' );
	}

	public function category(): string {
		return 'caching';
	}

	public function method(): string {
		return self::METHOD_CONFIG;
	}

	public function run(): Result {
		if ( ! defined( 'WP_CACHE' ) || ! constant( 'WP_CACHE' ) ) {
			return Result::good( __( 'The page cache is off, so no parameter can bypass it.', 'timber-kit' ) );
		}

		$wanted  = AdParameters::wanted();
		$ignored = apply_filters( 'breeze_ignored_query_strings_list', AdParameters::breezeDefaults() );
		$ignored = is_array( $ignored ) ? $ignored : array();
		$missing = array_diff( $wanted, $ignored );

		if ( ! AdParameters::isRegistered() ) {
			return Result::recommended(
				array() === $missing
					? __( 'Another source adds the ad parameters to the Breeze list. The kit cannot confirm that Breeze sees them, and the timber_kit_breeze_ad_parameters filter has no effect. Replace that source with the file from the kit.', 'timber-kit' )
					: sprintf(
						/* translators: %s: comma-separated query parameter names. */
						__( 'A URL with one of these ad parameters skips the page cache: %s.', 'timber-kit' ),
						esc_html( implode( ', ', $missing ) )
					),
				sprintf(
					/* translators: %s: PHP code. */
					__( 'Add this to wp-config.php, above the line that loads wp-settings.php: %s', 'timber-kit' ),
					'<pre><code>' . esc_html( self::snippet() ) . '</code></pre>'
				)
			);
		}

		$not_excluded = array_intersect( AdParameters::excluded( $wanted ), $ignored );
		if ( array() !== $missing || array() !== $not_excluded ) {
			return Result::recommended(
				is_multisite()
					? __( 'The timber_kit_breeze_ad_parameters filter has no effect on a multisite network.', 'timber-kit' )
					: __( 'The changes from the timber_kit_breeze_ad_parameters filter could not be stored. Check that PHP can write to wp-content.', 'timber-kit' )
			);
		}

		if ( ! is_callable( 'Breeze_Query_Strings_Rules::add_stripped_vars_to_redirect' ) ) {
			return Result::recommended(
				__( 'This version of Breeze drops ad parameters when WordPress redirects, so analytics miss the click. Update Breeze to 2.6.5 or later.', 'timber-kit' )
			);
		}

		return Result::good( __( 'Breeze ignores the known ad parameters and keeps them on a redirect.', 'timber-kit' ) );
	}

	/**
	 * The wp-config.php lines, with the path of this installation.
	 */
	private static function snippet(): string {
		$file = str_replace( '\\', '/', dirname( __DIR__, 3 ) . '/wp-config/breeze-ad-parameters.php' );
		$root = rtrim( str_replace( '\\', '/', ABSPATH ), '/' );
		// WordPress also accepts wp-config.php one level above its own files.
		$dir  = is_file( $root . '/wp-config.php' ) ? $root : dirname( $root );
		$path = str_starts_with( $file, $dir . '/' )
			? '__DIR__ . ' . var_export( substr( $file, strlen( $dir ) ), true )
			: var_export( $file, true );

		return "if ( is_readable( {$path} ) ) {\n\trequire_once {$path};\n}";
	}
}
