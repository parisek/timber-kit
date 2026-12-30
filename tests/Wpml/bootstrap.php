<?php
/**
 * Bootstrap for the WPML suite: real WordPress, real database, real ACF Pro,
 * WPML, String Translation and ACFML.
 *
 * No plugin copy or no database: nothing is loaded and every test is skipped
 * with the reason (see Tests\Integration\IntegrationTestCase). A copy at a
 * version other than plugins.lock pins stops the run. So does a silent database
 * that the caller named or required with TIMBERKIT_REQUIRE_TEST_DB=1.
 */

declare(strict_types=1);

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

// Read before the defaults below fill the host in.
$timberkit_db_expected = '1' === getenv( 'TIMBERKIT_REQUIRE_TEST_DB' ) || '' !== (string) getenv( 'TIMBERKIT_TEST_DB_HOST' );

// Defaults match scripts/test-db.sh. Child processes inherit them.
foreach ( array(
	'TIMBERKIT_TEST_DB_HOST'     => '127.0.0.1:33306',
	'TIMBERKIT_TEST_DB_NAME'     => 'wordpress_test',
	'TIMBERKIT_TEST_DB_USER'     => 'root',
	'TIMBERKIT_TEST_DB_PASSWORD' => 'root',
) as $timberkit_name => $timberkit_default ) {
	if ( false === getenv( $timberkit_name ) ) {
		putenv( "$timberkit_name=$timberkit_default" );
	}
}
putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );

$timberkit_status = \Tests\Wpml\Support\PluginCopy::fromEnvironment()->status();
if ( 'mismatch' === $timberkit_status['state'] ) {
	fwrite( STDERR, $timberkit_status['reason'] . PHP_EOL );
	exit( 1 );
}
if ( 'missing' === $timberkit_status['state'] ) {
	define( 'TIMBERKIT_INTEGRATION_SKIP', $timberkit_status['reason'] );
	return;
}

require __DIR__ . '/wp-tests-config.php';

// Core's installer drops only core tables. WPML's tables of an older run would
// make its installer believe it is already set up.
$timberkit_reason = ( static function ( string $prefix ): ?string {
	[ $host, $port ] = array_pad( explode( ':', DB_HOST, 2 ), 2, '3306' );
	mysqli_report( MYSQLI_REPORT_OFF );
	$link = mysqli_init();
	$link->options( MYSQLI_OPT_CONNECT_TIMEOUT, 5 );
	if ( ! @$link->real_connect( $host, DB_USER, DB_PASSWORD, DB_NAME, (int) $port ) ) {
		return sprintf( 'Test database at %s does not answer (%s). Run scripts/test-db.sh up.', DB_HOST, $link->connect_error );
	}
	$tables = $link->query( sprintf( "SHOW TABLES LIKE '%s%%'", addcslashes( $prefix, '_%' ) ) )->fetch_all();
	$link->query( 'SET foreign_key_checks = 0' );
	foreach ( $tables as [ $table ] ) {
		if ( ! $link->query( "DROP TABLE `$table`" ) ) {
			fwrite( STDERR, "Cannot drop $table: {$link->error}" . PHP_EOL );
			exit( 1 );
		}
	}
	$link->close();

	return null;
} )( $table_prefix );

if ( null !== $timberkit_reason ) {
	if ( $timberkit_db_expected ) {
		fwrite( STDERR, $timberkit_reason . PHP_EOL );
		exit( 1 );
	}
	define( 'TIMBERKIT_INTEGRATION_SKIP', $timberkit_reason );
	return;
}

// wp-phpunit sets one WP_LANG_DIR for both profiles. A text domain per profile keeps their .mo files apart.
$timberkit_domain = 'timber-kit-test-' . \Tests\Wpml\Support\PluginCopy::fromEnvironment()->profile();

// The kit reads its theme's templates/ directory on acf/init and fails without it.
foreach ( array( 'themes/default/templates', 'uploads', 'languages' ) as $timberkit_dir ) {
	if ( ! is_dir( WP_CONTENT_DIR . '/' . $timberkit_dir ) ) {
		mkdir( WP_CONTENT_DIR . '/' . $timberkit_dir, 0777, true );
	}
}
file_put_contents( WP_CONTENT_DIR . '/themes/default/style.css', "/*\nTheme Name: Timber Kit test theme\nText Domain: $timberkit_domain\n*/\n" );
touch( WP_CONTENT_DIR . '/themes/default/index.php' );
@unlink( WP_DEBUG_LOG );

$timberkit_core = (string) getenv( 'WP_PHPUNIT__DIR' );
foreach ( array(
	array( $timberkit_core . '/includes/install.php', $timberkit_core . '/wp-tests-config.php', 'no_ms_tests', 'no_core_tests' ),
	array( __DIR__ . '/install-wpml.php' ),
	// String Translation finishes its own setup on the first admin request. Until then it loads no translation files.
	array( __DIR__ . '/Support/admin-request.php', '', '0', '0' ),
) as $timberkit_command ) {
	exec( implode( ' ', array_map( 'escapeshellarg', array( PHP_BINARY, ...$timberkit_command ) ) ) . ' 2>&1', $timberkit_output, $timberkit_exit );
	if ( 0 !== $timberkit_exit ) {
		fwrite( STDERR, 'Install step failed: ' . $timberkit_command[0] . PHP_EOL . implode( PHP_EOL, $timberkit_output ) . PHP_EOL );
		exit( 1 );
	}
}

unset( $timberkit_status, $timberkit_db_expected, $timberkit_domain, $timberkit_reason, $timberkit_dir, $timberkit_name, $timberkit_default, $timberkit_command, $timberkit_output, $timberkit_exit );

// Both installers ran above.
putenv( 'WP_TESTS_SKIP_INSTALL=1' );

require_once $timberkit_core . '/includes/bootstrap.php';

// Two plugins add hooks on first use, once per process. WP_UnitTestCase restores
// the hooks of the first set_up() after every test, so a first use inside a test
// would leave every later test without them: ACF's block data, and the
// Translation Management part an admin request loads.
acf_get_instance( 'ACF_Local_Meta' );
tm_after_load();
