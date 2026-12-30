<?php

declare(strict_types=1);

namespace Tests\Unit\Wpml;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Tests\Wpml\Support\PluginCopy;

/**
 * The shell and bootstrap around the real-WPML suite: a run that proves nothing
 * must not look green, and the commercial plugins must not land in the repository.
 */
class WpmlSuiteScriptsTest extends TestCase {

	private const ROOT = __DIR__ . '/../../..';

	private string $dir;

	protected function setUp(): void {
		parent::setUp();
		$this->dir = sys_get_temp_dir() . '/tk-wpml-scripts-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir );
	}

	protected function tearDown(): void {
		foreach ( PluginCopy::MAIN_FILES as $slug => $file ) {
			@unlink( "{$this->dir}/$slug/$file" );
			@rmdir( "{$this->dir}/$slug" );
		}
		@unlink( "{$this->dir}/repo" );
		@rmdir( "{$this->dir}/cache" );
		@rmdir( $this->dir );
		parent::tearDown();
	}

	/**
	 * @param list<string>          $command
	 * @param array<string, string> $env Added to an environment without any TIMBERKIT_ variable.
	 * @return array{int, string} Exit code and output.
	 */
	private function run_command( array $command, array $env ): array {
		$inherited = array_filter( getenv(), static fn( string $name ): bool => ! str_starts_with( $name, 'TIMBERKIT_' ), ARRAY_FILTER_USE_KEY );
		$process   = proc_open( $command, array( 1 => array( 'pipe', 'w' ), 2 => array( 'redirect', 1 ) ), $pipes, self::ROOT, $env + $inherited );
		self::assertIsResource( $process );
		$output = (string) stream_get_contents( $pipes[1] );

		return array( proc_close( $process ), $output );
	}

	private function writeMatchingCopy(): void {
		$lock = json_decode( (string) file_get_contents( self::ROOT . '/tests/Wpml/plugins.lock' ), true );
		foreach ( $lock['wpml6'] as $slug => $version ) {
			mkdir( "{$this->dir}/$slug" );
			file_put_contents( "{$this->dir}/$slug/" . PluginCopy::MAIN_FILES[ $slug ], "<?php\n/**\n * Version: $version\n */\n" );
		}
	}

	/**
	 * Port 1 answers nobody. A host the caller names is a host the caller expects to answer.
	 *
	 * @return array<string, array{array<string, string>}>
	 */
	public static function expectedDatabaseProvider(): array {
		return array(
			'the caller names a host'      => array( array( 'TIMBERKIT_TEST_DB_HOST' => '127.0.0.1:1' ) ),
			// No host, so only the flag can fail the run. The user keeps it failing while scripts/test-db.sh is up.
			'the caller requires database' => array( array( 'TIMBERKIT_REQUIRE_TEST_DB' => '1', 'TIMBERKIT_TEST_DB_USER' => 'tk-nobody' ) ),
		);
	}

	/**
	 * @param array<string, string> $env
	 */
	#[DataProvider( 'expectedDatabaseProvider' )]
	#[RequiresPhpExtension( 'mysqli' )]
	public function test_an_expected_database_that_does_not_answer_fails_the_run( array $env ): void {
		$this->writeMatchingCopy();

		[ $exit, $output ] = $this->run_command(
			array( PHP_BINARY, 'tests/Wpml/bootstrap.php' ),
			$env + array( 'TIMBERKIT_WPML_PROFILE' => 'wpml6', 'TIMBERKIT_WPML_PLUGINS' => $this->dir )
		);

		self::assertSame( 1, $exit, $output );
		self::assertStringContainsString( 'does not answer', $output );
	}

	/**
	 * @return array<string, array{array<string, string>, string}>
	 */
	public static function refusedRunProvider(): array {
		return array(
			'blank profile'                    => array( array( 'TIMBERKIT_WPML_PROFILE' => ' ' ), 'TIMBERKIT_WPML_PROFILE is blank' ),
			'one plugin copy for two profiles' => array( array( 'TIMBERKIT_WPML_PLUGINS' => '/nowhere' ), 'Set TIMBERKIT_WPML_PROFILE' ),
		);
	}

	/**
	 * @param array<string, string> $env
	 */
	#[DataProvider( 'refusedRunProvider' )]
	public function test_the_runner_refuses( array $env, string $message ): void {
		// The host keeps the runner away from Docker.
		[ $exit, $output ] = $this->run_command( array( 'bash', 'scripts/test-wpml.sh' ), $env + array( 'TIMBERKIT_TEST_DB_HOST' => '127.0.0.1:1' ) );

		self::assertSame( 1, $exit, $output );
		self::assertStringContainsString( $message, $output );
	}

	public function test_the_sync_refuses_a_destination_inside_the_repository(): void {
		// Through a link, so a comparison of the path as text does not pass.
		symlink( (string) realpath( self::ROOT ), "{$this->dir}/repo" );

		[ $exit, $output ] = $this->run_command(
			array( 'bash', 'scripts/wpml-plugins-sync.sh', 'wpml6', $this->dir ),
			array( 'TIMBERKIT_WPML_PLUGINS' => "{$this->dir}/repo/tests/Wpml" )
		);

		self::assertSame( 1, $exit, $output );
		self::assertStringContainsString( 'inside the repository', $output );
	}

	public function test_the_sync_accepts_a_destination_outside_the_repository(): void {
		[ $exit, $output ] = $this->run_command(
			array( 'bash', 'scripts/wpml-plugins-sync.sh', 'wpml6', $this->dir ),
			array( 'TIMBERKIT_WPML_PLUGINS' => "{$this->dir}/cache" )
		);

		// The source is empty, so the version check stops it, not the destination.
		self::assertSame( 1, $exit, $output );
		self::assertStringContainsString( 'Nothing copied.', $output );
		self::assertStringNotContainsString( 'inside the repository', $output );
	}
}
