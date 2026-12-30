<?php
/**
 * One wp-admin GET request in a process of its own.
 *
 * WPML and the kit's guard both act while `init` runs, and the guard ends the
 * request with a ROLLBACK, so neither can run inside the PHPUnit process.
 *
 * Arguments: <query string> <guard 0|1> <render the page 0|1> <user ID>
 * The last output line is `RESULT ` and a JSON object: redirect, died,
 * init_done (init ran past WPML's priority 20), autocommit at that point,
 * html_bytes, the size of the rendered page, autocommit_render, autocommit
 * once the page rendered, and autocommit_after, autocommit
 * once every WordPress `shutdown` action ran. MariaDB discards an open
 * transaction when the process ends, so only autocommit_after shows that the
 * kit itself rolled back.
 */

declare(strict_types=1);

[ , $timberkit_query, $timberkit_guard, $timberkit_render, $timberkit_user ] = $argv;

parse_str( $timberkit_query, $_GET );
$_REQUEST = $_GET;

$_SERVER['HTTP_HOST']       = 'example.org';
$_SERVER['SERVER_NAME']     = 'example.org';
$_SERVER['REQUEST_URI']     = '/wp-admin/admin.php?' . $timberkit_query;
$_SERVER['REQUEST_METHOD']  = 'GET';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['PHP_SELF']        = '/wp-admin/admin.php';

define( 'WP_ADMIN', true );
define( 'DISABLE_WP_CRON', true );

require dirname( __DIR__ ) . '/wp-tests-config.php';
require_once getenv( 'WP_PHPUNIT__DIR' ) . '/includes/functions.php';

$timberkit_result = array(
	'redirect'          => null,
	'died'              => null,
	'init_done'         => false,
	'autocommit'        => null,
	'html_bytes'        => 0,
	'autocommit_render' => null,
	'autocommit_after'  => null,
);

// PHP runs this also after exit(). WordPress registers its own shutdown later. A function
// registered while shutdown runs goes to the end of the queue, so the result prints after WordPress.
register_shutdown_function( static function () use ( &$timberkit_result ): void {
	register_shutdown_function( static function () use ( &$timberkit_result ): void {
		echo PHP_EOL . 'RESULT ' . json_encode( $timberkit_result ) . PHP_EOL;
	} );
} );
tests_add_filter( 'shutdown', static function () use ( &$timberkit_result ): void {
	$timberkit_result['autocommit_after'] = (string) $GLOBALS['wpdb']->get_var( 'SELECT @@autocommit' );
}, PHP_INT_MAX );

tests_add_filter( 'determine_current_user', static fn(): int => (int) $timberkit_user, 99 );
tests_add_filter( 'wp_redirect', static function ( string $location ) use ( &$timberkit_result ): bool {
	$timberkit_result['redirect'] = $location;
	return false;
}, 10, 1 );
tests_add_filter( 'wp_die_handler', static fn(): \Closure => static function ( $message ) use ( &$timberkit_result ): void {
	$timberkit_result['died'] = is_scalar( $message ) ? (string) $message : 'wp_die';
	exit;
} );

// A fatal error ends the request early and leaves the database untouched, which would look like a working guard.
tests_add_filter( 'init', static function () use ( &$timberkit_result ): void {
	$timberkit_result['init_done']  = true;
	$timberkit_result['autocommit'] = (string) $GLOBALS['wpdb']->get_var( 'SELECT @@autocommit' );
}, 21 );

if ( '1' === $timberkit_guard ) {
	tests_add_filter( 'after_setup_theme', static function (): void {
		new class() extends \Parisek\TimberKit\StarterBase {
			protected bool $wpml_menu_sync_read_only = true;
		};
	} );
}

require_once ABSPATH . 'wp-settings.php';

if ( '1' !== $timberkit_render ) {
	return;
}

// The rest of wp-admin/admin.php. That file cannot be required: it loads wp-config.php by itself.
global $pagenow, $plugin_page, $typenow, $title, $hook_suffix, $menu, $submenu, $_wp_submenu_nopriv, $_registered_pages, $_parent_pages;
$pagenow     = 'admin.php';
$plugin_page = plugin_basename( (string) $_GET['page'] );
$typenow     = '';
require_once ABSPATH . 'wp-admin/includes/admin.php';
require ABSPATH . 'wp-admin/menu.php';
do_action( 'admin_init' );

$hook_suffix = (string) get_plugin_page_hook( $plugin_page, $pagenow );
set_current_screen();
do_action( "load-$hook_suffix" );
ob_start();
if ( ! isset( $_GET['noheader'] ) ) {
	do_action( 'admin_enqueue_scripts', $hook_suffix ); // From wp-admin/admin-header.php, which `noheader` leaves out.
}
$timberkit_head = ob_get_length();
do_action( $hook_suffix );
$timberkit_result['html_bytes']        = strlen( (string) ob_get_clean() ) - (int) $timberkit_head;
$timberkit_result['autocommit_render'] = (string) $GLOBALS['wpdb']->get_var( 'SELECT @@autocommit' );
