<?php

declare(strict_types=1);

namespace Tests\Unit\Resizer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * A test that skips in setUp() must not clean up a directory it never made.
 *
 * PHPUnit calls tearDown() after a skip. These classes name their temp
 * directory only after the extension check, so the name was still empty and the
 * cleanup pattern became `/*`: every file in the filesystem root, which root
 * may delete.
 */
class SkippedSetUpTearDownTest extends TestCase {

	/**
	 * @param class-string<TestCase> $class
	 */
	#[DataProvider( 'classesWithATempDir' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_teardown_without_a_temp_dir_deletes_nothing( string $class ): void {
		$GLOBALS['timber_kit_recorded_unlinks'] = array();
		require_once dirname( __DIR__, 2 ) . '/Fixtures/recorded-unlink.php';

		( new \ReflectionMethod( $class, 'tearDown' ) )->invoke( new $class( 'skipped' ) );

		$this->assertSame( array(), $GLOBALS['timber_kit_recorded_unlinks'] );
	}

	/**
	 * @return array<string, array{class-string<TestCase>}>
	 */
	public static function classesWithATempDir(): array {
		return array(
			'crop anchor'         => array( CropAnchorTest::class ),
			'encode variant'      => array( EncodeVariantTest::class ),
			'encoder quality'     => array( EncoderQualityTest::class ),
			'produced dimensions' => array( ProducedDimensionsAgainstEncoderTest::class ),
		);
	}
}
