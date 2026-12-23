<?php

declare(strict_types=1);

namespace Tests\Wpml\Support;

/**
 * The local copy of ACF Pro, WPML, String Translation and ACFML that the WPML
 * suite boots, checked against `tests/Wpml/plugins.lock`.
 *
 * The plugins are commercial, so the copy lives outside the repository. Fill it
 * with `scripts/wpml-plugins-sync.sh`.
 */
final class PluginCopy {

	/**
	 * Slug => main file inside the plugin's directory.
	 */
	public const MAIN_FILES = array(
		'advanced-custom-fields-pro' => 'acf.php',
		'sitepress-multilingual-cms' => 'sitepress.php',
		'wpml-string-translation'    => 'plugin.php',
		'acfml'                      => 'wpml-acf.php',
	);

	private const DEFAULT_PROFILE = 'wpml6';

	public function __construct(
		private readonly string $lockFile,
		private readonly string $profile,
		private readonly string $dir,
	) {
	}

	/**
	 * Reads TIMBERKIT_WPML_PROFILE and TIMBERKIT_WPML_PLUGINS.
	 */
	public static function fromEnvironment(): self {
		$profile = (string) getenv( 'TIMBERKIT_WPML_PROFILE' );
		$profile = '' !== $profile ? $profile : self::DEFAULT_PROFILE;
		$dir     = (string) getenv( 'TIMBERKIT_WPML_PLUGINS' );

		return new self(
			dirname( __DIR__ ) . '/plugins.lock',
			$profile,
			'' !== $dir ? rtrim( $dir, '/' ) : getenv( 'HOME' ) . '/.cache/timber-kit/wpml-plugins/' . $profile
		);
	}

	public function profile(): string {
		return $this->profile;
	}

	public function dir(): string {
		return $this->dir;
	}

	/**
	 * Slug => pinned version. Empty for an unknown profile.
	 *
	 * @return array<string, string>
	 */
	public function versions(): array {
		return $this->lock()[ $this->profile ] ?? array();
	}

	/**
	 * `missing` means skip. `mismatch` means stop: the copy is not the one the
	 * tests were written against.
	 *
	 * @return array{state: 'ok'|'missing'|'mismatch', reason: string}
	 */
	public function status(): array {
		$versions = $this->versions();
		if ( array() === $versions ) {
			return self::answer( 'mismatch', sprintf( 'Unknown WPML profile "%s". Known profiles: %s.', $this->profile, implode( ', ', array_keys( $this->lock() ) ) ) );
		}

		$sync = "Run scripts/wpml-plugins-sync.sh {$this->profile} <site>/wp-content/plugins.";
		if ( ! is_dir( $this->dir ) ) {
			return self::answer( 'missing', "No WPML plugin copy at {$this->dir}. $sync" );
		}

		$missing = array();
		$wrong   = array();
		foreach ( $versions as $slug => $expected ) {
			$file = "{$this->dir}/$slug/" . self::MAIN_FILES[ $slug ];
			if ( ! is_file( $file ) ) {
				$missing[] = $slug;
				continue;
			}
			$found = preg_match( '/^\s*\*\s*Version:\s*(\S+)/mi', (string) file_get_contents( $file ), $m ) ? $m[1] : 'no version';
			if ( $found !== $expected ) {
				$wrong[] = "$slug: plugins.lock pins $expected, the copy has $found";
			}
		}

		// A wrong version stops the run even when another plugin is missing.
		if ( array() !== $wrong ) {
			return self::answer( 'mismatch', implode( '; ', $wrong ) . ". $sync" );
		}
		if ( array() !== $missing ) {
			return self::answer( 'missing', sprintf( 'The WPML plugin copy at %s has no %s. %s', $this->dir, implode( ', ', $missing ), $sync ) );
		}

		return self::answer( 'ok', '' );
	}

	/**
	 * @param 'ok'|'missing'|'mismatch' $state
	 * @return array{state: 'ok'|'missing'|'mismatch', reason: string}
	 */
	private static function answer( string $state, string $reason ): array {
		return array(
			'state'  => $state,
			'reason' => $reason,
		);
	}

	/**
	 * @return array<string, array<string, string>>
	 */
	private function lock(): array {
		return (array) json_decode( (string) file_get_contents( $this->lockFile ), true, 8, JSON_THROW_ON_ERROR );
	}
}
