<?php

declare(strict_types=1);

namespace Tests\Unit\StarterBase;

use Brain\Monkey\Functions;
use Parisek\TimberKit\Breeze\AdParameters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Unit\StarterBaseTestCase;

/**
 * The project's list is stored only when both halves are there: the line in
 * wp-config.php and an active Breeze.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class BreezeAdParametersSetupTest extends StarterBaseTestCase {

	/**
	 * @return array<string, array{bool, bool, bool}>
	 */
	public static function states(): array {
		return array(
			'line and Breeze' => array( true, true, true ),
			'no Breeze'       => array( true, false, false ),
			'no line'         => array( false, true, false ),
		);
	}

	#[DataProvider( 'states' )]
	public function test_sync_is_wired_only_with_the_line_and_breeze( bool $line, bool $breeze, bool $wired ): void {
		$base = $this->createStarterBase();
		if ( $line ) {
			AdParameters::registerEarly();
		}
		if ( $breeze ) {
			define( 'BREEZE_VERSION', '2.6.9' );
		}
		$hooks = array();
		Functions\when( 'add_action' )->alias(
			static function ( string $hook, $callback ) use ( &$hooks ): bool {
				$hooks[ $hook ] = $callback;
				return true;
			}
		);

		( new \ReflectionMethod( $base, 'setup_breeze_ad_parameters' ) )->invoke( $base );

		$this->assertSame( $wired ? array( 'wp_loaded' => array( AdParameters::class, 'sync' ) ) : array(), $hooks );
	}
}
