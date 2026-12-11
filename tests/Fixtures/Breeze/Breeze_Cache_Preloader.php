<?php
/**
 * Test stand-in for Breeze's preloader.
 *
 * Breeze declares the class in `Breeze\Cache` in every release that ships it
 * (2.6.0 and later), so the stand-in does too. A stub in the global namespace
 * once agreed with a wrong call and hid it (#291). BreezeContractTest checks
 * this shape against the real plugin source.
 */

declare(strict_types=1);

namespace Breeze\Cache;

if ( ! class_exists( Breeze_Cache_Preloader::class ) ) {
	class Breeze_Cache_Preloader {

		/** @var list<string> URLs dispatched since the last reset. */
		public static array $dispatched = array();

		public static function preload_url( string $url, array $variant = array() ): void {
			self::$dispatched[] = $url;
		}
	}
}
