<?php
/**
 * WordPress test configuration for the WPML suite.
 *
 * Loaded in several processes: the core installer, install-wpml.php, the test
 * run itself and each admin-request.php child. All of them read the same
 * environment, so the values come from there and nowhere else.
 *
 * Each profile has its own table prefix and its own wp-content, so both can run
 * at the same time on one database.
 */

declare(strict_types=1);

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

$table_prefix = 'wptests_' . \Tests\Wpml\Support\PluginCopy::fromEnvironment()->profile() . '_';

// The suite's bootstrap reads this file before wp-phpunit's bootstrap reads it again.
if ( defined( 'ABSPATH' ) ) {
	return;
}

$timberkit_copy    = \Tests\Wpml\Support\PluginCopy::fromEnvironment();
$timberkit_content = sys_get_temp_dir() . '/timber-kit-wpml/' . $timberkit_copy->profile() . '/wp-content';

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/vendor/roots/wordpress-no-content/' );
define( 'WP_CONTENT_DIR', $timberkit_content );
define( 'WP_PLUGIN_DIR', $timberkit_copy->dir() );

define( 'DB_HOST', (string) getenv( 'TIMBERKIT_TEST_DB_HOST' ) );
define( 'DB_NAME', (string) getenv( 'TIMBERKIT_TEST_DB_NAME' ) );
define( 'DB_USER', (string) getenv( 'TIMBERKIT_TEST_DB_USER' ) );
define( 'DB_PASSWORD', (string) getenv( 'TIMBERKIT_TEST_DB_PASSWORD' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

// Notices go to a file: output before a test starts would flip headers_sent().
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_DEBUG_LOG', dirname( $timberkit_content ) . '/debug.log' );

// WPML calls its licence, translation and update servers. The suite never does.
define( 'WP_HTTP_BLOCK_EXTERNAL', true );

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Timber Kit WPML' );
define( 'WP_PHP_BINARY', PHP_BINARY );

unset( $timberkit_copy, $timberkit_content );
