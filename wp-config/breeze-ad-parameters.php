<?php
/**
 * Keeps ad landing URLs in the Breeze page cache.
 *
 * Load it from wp-config.php, above the line that loads wp-settings.php. See
 * the README, "Ad parameters and the page cache". There is no Composer
 * autoload and no WordPress function at this point.
 *
 * @package parisek/timber-kit
 */

declare(strict_types=1);

if ( ! class_exists( \Parisek\TimberKit\Breeze\AdParameters::class, false ) ) {
	require_once dirname( __DIR__ ) . '/src/Breeze/AdParameters.php';
}

\Parisek\TimberKit\Breeze\AdParameters::registerEarly();
