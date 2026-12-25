<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Breeze;

/**
 * Ad click parameters that must not keep a page out of the Breeze cache.
 *
 * Breeze ignores the parameters on its own list and serves the cached page. A
 * parameter it does not know makes the page uncacheable, so every ad click
 * with `hsa_*` or `li_fat_id` renders in PHP.
 *
 * Breeze reads the list in advanced-cache.php, before plugins and the theme.
 * Two halves deal with that:
 *
 * - {@see self::registerEarly()} runs from wp-config.php and adds the names.
 *   Only Breeze calls the hook, so it does nothing on a site without Breeze.
 * - {@see self::sync()} runs in WordPress, where the theme's
 *   `timber_kit_breeze_ad_parameters` filter exists. It stores what the filter
 *   changed in a file, and the early half reads it on the next request.
 *
 * The file exists only while a project changes the list. It holds JSON, not
 * PHP, so a writable wp-content never becomes code that runs this early.
 *
 * This class loads without the Composer autoloader, so it uses no other class.
 */
final class AdParameters {

	/** @var list<string> Names Breeze does not ignore by itself. */
	public const DEFAULT_NAMES = array(
		// HubSpot ad tracking, on Google Ads and LinkedIn Ads clicks.
		'hsa_acc',
		'hsa_ad',
		'hsa_cam',
		'hsa_grp',
		'hsa_kw',
		'hsa_la',
		'hsa_mt',
		'hsa_net',
		'hsa_ol',
		'hsa_src',
		'hsa_tgt',
		'hsa_ver',
		// HubSpot e-mail links, cross-domain tracking and CTAs.
		'_hsenc',
		'_hsmi',
		'__hstc',
		'__hssc',
		'__hsfp',
		'hsCtaTracking',
		'hsCtaAttrib',
		// Google Analytics campaign ID, LinkedIn click ID, Google Merchant.
		'utm_id',
		'li_fat_id',
		'srsltid',
	);

	private const HOOK = 'breeze_ignored_query_strings_list';

	private const FILE = 'timber-kit-breeze-ad-parameters.json';

	private static bool $registered = false;

	/** @var string|null Directory of the file; WP_CONTENT_DIR when null. */
	private static ?string $dir = null;

	/** @var array{add: list<string>, skip: list<string>}|null */
	private static ?array $changes = null;

	/**
	 * Add the names before WordPress loads. Called from wp-config.php.
	 *
	 * add_filter() does not exist yet; WordPress turns entries of the
	 * `$wp_filter` array into hooks when it loads plugin.php.
	 */
	public static function registerEarly(): void {
		// wp-settings.php defines WPINC first. After that, Breeze can have read
		// its list already, and a late hook would only look like it works.
		if ( defined( 'WPINC' ) ) {
			return;
		}

		self::$registered = true;

		$GLOBALS['wp_filter'][ self::HOOK ][10]['timber_kit_ad_parameters'] = array(
			'function'      => array( self::class, 'extend' ),
			'accepted_args' => 1,
		);
	}

	/**
	 * Whether wp-config.php loaded the early half.
	 */
	public static function isRegistered(): bool {
		return self::$registered;
	}

	/**
	 * Breeze's list with the kit's names and the project's changes.
	 *
	 * @param mixed $names Breeze's list.
	 * @return mixed The list, or the input when it is not an array.
	 */
	public static function extend( $names ) {
		if ( ! is_array( $names ) ) {
			return $names;
		}

		$changes = self::changes();

		return array_values(
			array_diff(
				array_unique( array_merge( $names, self::DEFAULT_NAMES, $changes['add'] ) ),
				$changes['skip']
			)
		);
	}

	/**
	 * The full list the project wants, after its filter.
	 *
	 * @return list<string>
	 */
	public static function wanted(): array {
		$names = array_values( array_unique( array_merge( self::breezeDefaults(), self::DEFAULT_NAMES ) ) );

		/**
		 * Filters the parameters that do not keep a page out of the Breeze cache.
		 *
		 * @param string[] $names Breeze's own names and the kit's.
		 */
		$filtered = apply_filters( 'timber_kit_breeze_ad_parameters', $names );

		return is_array( $filtered ) ? self::strings( $filtered ) : $names;
	}

	/**
	 * Whether the stored changes are the ones the project's filter asks for.
	 */
	public static function isSynced(): bool {
		return self::wantedChanges() === self::changes();
	}

	/**
	 * The project's list as a difference from the defaults.
	 *
	 * @return array{add: list<string>, skip: list<string>}
	 */
	private static function wantedChanges(): array {
		$wanted   = self::wanted();
		$defaults = array_merge( self::breezeDefaults(), self::DEFAULT_NAMES );

		return array(
			'add'  => array_values( array_diff( $wanted, $defaults ) ),
			'skip' => array_values( array_unique( array_diff( $defaults, $wanted ) ) ),
		);
	}

	/**
	 * Store what the project's filter changed, for the early half to read.
	 *
	 * Hooked to `wp_loaded`. Writes only when the stored changes differ.
	 */
	public static function sync(): void {
		// The file belongs to the whole installation and is read before the
		// current site of a network is known.
		if ( ! self::$registered || is_multisite() ) {
			return;
		}

		$changes = self::wantedChanges();

		if ( $changes === self::changes() ) {
			return;
		}

		$file = self::file();
		if ( array( 'add' => array(), 'skip' => array() ) === $changes ) {
			@unlink( $file );
		} else {
			self::write( $file, (string) json_encode( $changes ) );
		}
		self::$changes = null;
	}

	/**
	 * Swap the file in one step: a request can read it at any moment.
	 */
	private static function write( string $file, string $json ): void {
		$temp = $file . '.' . bin2hex( random_bytes( 4 ) ) . '.tmp';

		// A read-only wp-content is reported by the Site Health check, not by a
		// warning on every request.
		if ( strlen( $json ) !== @file_put_contents( $temp, $json ) || ! @rename( $temp, $file ) ) {
			@unlink( $temp );
		}
	}

	/**
	 * @return array{add: list<string>, skip: list<string>}
	 */
	private static function changes(): array {
		if ( null !== self::$changes ) {
			return self::$changes;
		}

		// sync() stores nothing on a network, so a file there is left over from
		// a single site.
		$file = is_multisite() ? '' : self::file();
		$data = is_file( $file ) ? json_decode( (string) @file_get_contents( $file ), true ) : null;
		$data = is_array( $data ) ? $data : array();

		self::$changes = array(
			'add'  => self::strings( $data['add'] ?? array() ),
			'skip' => self::strings( $data['skip'] ?? array() ),
		);

		return self::$changes;
	}

	private static function file(): string {
		return ( self::$dir ?? WP_CONTENT_DIR ) . '/' . self::FILE;
	}

	/**
	 * Breeze's own list as declared, without any filter applied.
	 *
	 * @return list<string>
	 */
	public static function breezeDefaults(): array {
		return class_exists( 'Breeze_Query_Strings_Rules' )
			? self::strings( get_class_vars( 'Breeze_Query_Strings_Rules' )['ignored_list'] ?? array() )
			: array();
	}

	/**
	 * @param mixed $value
	 * @return list<string>
	 */
	private static function strings( $value ): array {
		return is_array( $value ) ? array_values( array_unique( array_filter( $value, 'is_string' ) ) ) : array();
	}

	/**
	 * @internal
	 *
	 * @param string|null $dir Directory to use in place of WP_CONTENT_DIR.
	 */
	public static function reset_for_tests( ?string $dir = null ): void {
		self::$dir        = $dir;
		self::$registered = false;
		self::$changes    = null;
	}
}
