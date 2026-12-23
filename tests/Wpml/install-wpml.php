<?php
/**
 * Activates and configures the plugins in the fresh test site: Czech is the
 * default language, English the second one. A process of its own, because
 * WP_INSTALLING taints option caching for the whole process.
 */

declare(strict_types=1);

define( 'WP_INSTALLING', true );
define( 'DISABLE_WP_CRON', true );

$_SERVER['HTTP_HOST']       = 'example.org';
$_SERVER['SERVER_NAME']     = 'example.org';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['REQUEST_METHOD']  = 'GET';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';

require __DIR__ . '/wp-tests-config.php';
require_once ABSPATH . 'wp-settings.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

foreach ( array( 'sitepress-multilingual-cms/sitepress.php', 'wpml-string-translation/plugin.php' ) as $timberkit_plugin ) {
	$timberkit_result = activate_plugin( $timberkit_plugin, '', false, true );
	if ( is_wp_error( $timberkit_result ) ) {
		fwrite( STDERR, "$timberkit_plugin: " . $timberkit_result->get_error_message() . PHP_EOL );
		exit( 1 );
	}
}

global $sitepress, $wpdb;
if ( ! is_object( $sitepress ) ) {
	fwrite( STDERR, 'WPML is active but the global $sitepress is missing.' . PHP_EOL );
	exit( 1 );
}

$sitepress->set_default_language( 'cs' );
foreach ( array( 'cs', 'en' ) as $timberkit_code ) {
	$wpdb->update( $wpdb->prefix . 'icl_languages', array( 'active' => 1 ), array( 'code' => $timberkit_code ) );
}
$sitepress->set_setting( 'setup_complete', true );
$sitepress->set_setting( 'existing_content_language_verified', true );
// The shape WPML's setup wizard leaves behind. Without it a post save reads unset keys.
$sitepress->set_setting( 'translation-management', array(
	'custom_fields_translation'      => array(),
	'custom_fields_readonly_config'  => array(),
	'custom-types_readonly_config'   => array(),
	'custom-types_translation'       => array(),
	'custom-types_sync_translations' => array(),
) );
// Media is translatable, as on a site that translates its attachments.
$sitepress->set_setting( 'custom_posts_sync_option', array( 'attachment' => 1 ) + (array) $sitepress->get_setting( 'custom_posts_sync_option', array() ) );
$sitepress->save_settings();

// Translation Management comes with a CMS or Agency licence, which the test site cannot register.
\WPML\Setup\Option::setTMAllowed( true );

// Marked active, not activated: the next request loads them as a normal site does.
update_option( 'active_plugins', array_values( array_unique( array_merge(
	(array) get_option( 'active_plugins', array() ),
	array( 'advanced-custom-fields-pro/acf.php', 'acfml/wpml-acf.php' )
) ) ) );
