<?php

declare(strict_types=1);

namespace Tests\Unit;

use Brain\Monkey\Functions;
use Parisek\TimberKit\Resizer;

/**
 * Runs `resizer()` with the real GD encoder in a temporary uploads directory.
 *
 * PNG in and out, because every GD build writes it.
 */
abstract class ResizerEncodeTestCase extends ResizerTestCase {

	protected string $dir = '';

	/** @var array<string, mixed> */
	protected array $filters = [];

	protected function setUp(): void {
		parent::setUp();

		if ( ! extension_loaded( 'gd' ) ) {
			$this->markTestSkipped( 'GD is needed to write and read the images.' );
		}
		$this->dir = sys_get_temp_dir() . '/timber-kit-encode-files-' . getmypid();
		mkdir( $this->dir . '/uploads', 0777, true );

		$this->filters = [
			'timber_kit_resizer_target_format'   => 'png',
			'timber_kit_resizer_image_cache_dir' => $this->dir . '/cache',
		];
		Functions\when( 'apply_filters' )->alias( fn ( $filter, $default ) => $this->filters[ $filter ] ?? $default );
		Functions\when( 'wp_upload_dir' )->justReturn( [
			'basedir' => $this->dir . '/uploads',
			'baseurl' => 'https://example.com/wp-content/uploads',
		] );
		Functions\when( 'wp_check_filetype' )->justReturn( [ 'type' => 'image/png', 'ext' => 'png' ] );
		Functions\when( 'sanitize_file_name' )->returnArg();
		Functions\when( 'content_url' )->alias( fn ( $path = '' ) => 'https://example.com/' . $path );
		Functions\when( 'wp_mkdir_p' )->alias( fn ( $path ) => mkdir( $path, 0777, true ) );
	}

	protected function tearDown(): void {
		if ( is_dir( $this->dir ) ) {
			$items = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $this->dir, \FilesystemIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $items as $item ) {
				$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
			}
			rmdir( $this->dir );
		}
		parent::tearDown();
	}

	/**
	 * @param array<mixed>      $variant
	 * @param array<string, mixed> $meta
	 * @return array<int, array<string, mixed>>
	 */
	protected function resize( array $variant, array $meta = [], int $width = 900, int $height = 600 ): array {
		$image = imagecreatetruecolor( $width, $height );
		imagepng( $image, $this->dir . '/uploads/hero.png' );

		return ( new Resizer() )->resizer(
			$meta + [
				'src'    => 'https://example.com/wp-content/uploads/hero.png',
				'width'  => $width,
				'height' => $height,
			],
			[ $variant ]
		);
	}

	/**
	 * @return array<int, string>
	 */
	protected function directories(): array {
		$names = array_map( 'basename', glob( $this->dir . '/cache/*' ) ?: [] );
		sort( $names );
		return $names;
	}
}
