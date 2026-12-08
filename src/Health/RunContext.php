<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Health;

/**
 * Where a health run happened, for a reader comparing runs.
 *
 * Image checks measure the PHP that runs them. WP-CLI can run another PHP
 * build than the web server (another binary, other extensions), so a fleet
 * reader needs the SAPI, the PHP version and what the image backend writes
 * next to the results, to tell a server fault from a CLI-only one.
 */
final class RunContext {

	/** Formats the resizer and its checks care about. */
	private const IMAGE_FORMATS = array( 'AVIF', 'WEBP', 'HEIC', 'JPEG', 'PNG' );

	/**
	 * @return array{sapi: string, php: string, wordpress: string, timber_kit: string, image_backend: string, image_formats: list<string>}
	 */
	public static function collect(): array {
		$image = self::imageBackend();

		return array(
			'sapi'          => PHP_SAPI,
			'php'           => PHP_VERSION,
			'wordpress'     => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '',
			'timber_kit'    => self::kitVersion(),
			'image_backend' => $image['backend'],
			'image_formats' => $image['formats'],
		);
	}

	/**
	 * The backend WordPress prefers (Imagick, then GD) and the formats of
	 * {@see self::IMAGE_FORMATS} it knows.
	 *
	 * @return array{backend: string, formats: list<string>}
	 */
	public static function imageBackend(): array {
		if ( class_exists( '\Imagick' ) ) {
			try {
				$known = array_map( 'strtoupper', ( new \Imagick() )->queryFormats() );
			} catch ( \Throwable $e ) {
				$known = array();
			}

			return array(
				'backend' => 'imagick',
				'formats' => array_values( array_intersect( self::IMAGE_FORMATS, $known ) ),
			);
		}

		if ( function_exists( 'gd_info' ) ) {
			$info    = gd_info();
			$formats = array();
			foreach ( array( 'AVIF' => 'AVIF Support', 'WEBP' => 'WebP Support', 'JPEG' => 'JPEG Support', 'PNG' => 'PNG Support' ) as $format => $key ) {
				if ( ! empty( $info[ $key ] ) ) {
					$formats[] = $format;
				}
			}

			return array(
				'backend' => 'gd',
				'formats' => array_values( array_intersect( self::IMAGE_FORMATS, $formats ) ),
			);
		}

		return array(
			'backend' => 'none',
			'formats' => array(),
		);
	}

	private static function kitVersion(): string {
		if ( ! class_exists( '\Composer\InstalledVersions' ) ) {
			return '';
		}
		try {
			return (string) \Composer\InstalledVersions::getPrettyVersion( 'parisek/timber-kit' );
		} catch ( \Throwable $e ) {
			return '';
		}
	}
}
