<?php

declare(strict_types=1);

namespace Tests\Unit\Resizer;

use Brain\Monkey\Functions;
use Parisek\TimberKit\Resizer;
use Parisek\TimberKit\SocialImage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Unit\ResizerEncodeTestCase;

/**
 * `timber_kit_resizer_srcset` adds files of the same cut at other sizes.
 *
 * Runs the real encoder on PNG, so the widths in the list are checked against
 * the files on disk and not against the arithmetic that produced them.
 */
class SrcsetTest extends ResizerEncodeTestCase {

	/**
	 * @param array<string, mixed> $entry
	 * @return array<int, int>
	 */
	private static function widths( array $entry ): array {
		return array_column( $entry['srcset'] ?? [], 'width' );
	}

	/**
	 * @param array<int, mixed>    $factors
	 * @param array<mixed>         $variant
	 * @param array<string, mixed> $meta
	 * @return array<int, array<string, mixed>>
	 */
	private function resizeWith( array $factors, array $variant, array $meta = [] ): array {
		$this->filters['timber_kit_resizer_srcset'] = $factors;

		return $this->resize( $variant, $meta );
	}

	public function test_off_by_default_returns_no_key_and_writes_one_file(): void {
		$images = $this->resizeWith( [], [ 300, 200, '', 'center' ] );

		$this->assertSame(
			[ 'src', 'type', 'width', 'height', 'media', 'alt', 'caption', 'description' ],
			array_keys( $images[0] )
		);
		$this->assertSame( [ '300x200-center' ], $this->directories() );
	}

	public function test_the_entry_keeps_its_values_and_gains_an_ascending_list(): void {
		$images = $this->resizeWith( [ 2, 0.5 ], [ 300, 200, '', 'center' ] );

		$this->assertSame( 300, $images[0]['width'] );
		$this->assertSame( 200, $images[0]['height'] );
		$this->assertSame( [ 150, 300, 600 ], self::widths( $images[0] ) );
		$this->assertSame( $images[0]['src'], $images[0]['srcset'][1]['src'] );
		$this->assertStringContainsString( '/600x400-center/hero.png', $images[0]['srcset'][2]['src'] );
		$this->assertSame( [ '150x100-center', '300x200-center', '600x400-center' ], $this->directories() );
		$this->assertArrayNotHasKey( 'srcset', $images[1], 'The appended source is one file.' );
	}

	/**
	 * @return array<string, array{array<mixed>, array<int, int>}>
	 */
	public static function shapes(): array {
		// The source is 900x600.
		return [
			'crop stops at the largest box of its aspect' => [ [ 500, 500, '', 'left' ], [ 250, 500, 600 ] ],
			'width only stops at the source width'        => [ [ 600, 0 ], [ 300, 600, 900 ] ],
			'height only'                                 => [ [ 0, 200 ], [ 150, 300, 900 ] ],
			'both axes without a crop'                    => [ [ 300, 200, '', 'max' ], [ 150, 300, 900 ] ],
			'tuple as large as the source'                => [ [ 900, 600, '', 'center' ], [ 450, 900 ] ],
			'tuple larger than the source'                => [ [ 1200, 800, '', 'center' ], [ 600, 900, 1200 ] ],
			'smart-crop has no list'                      => [ [ 'width' => 900, 'height' => 600, 'crop' => 'smart-crop' ], [] ],
			'a variant can opt out'                       => [ [ 'width' => 300, 'height' => 200, 'srcset' => false ], [] ],
		];
	}

	/**
	 * @param array<mixed>    $variant
	 * @param array<int, int> $expected
	 */
	#[DataProvider( 'shapes' )]
	public function test_list_widths_match_the_files( array $variant, array $expected ): void {
		$images = $this->resizeWith( [ 0.5, 1, 3 ], $variant );

		$this->assertSame( $expected, self::widths( $images[0] ) );
		foreach ( $images[0]['srcset'] ?? [] as $file ) {
			$path = $this->dir . '/cache/' . basename( dirname( $file['src'] ) ) . '/hero.png';
			$this->assertSame( $file['width'], ( getimagesize( $path ) ?: [ 0 ] )[0] );
		}
	}

	public function test_an_unknown_source_size_gives_no_list(): void {
		$images = $this->resizeWith( [ 0.5, 2 ], [ 300, 200, '', 'center' ], [ 'width' => 0, 'height' => 0 ] );

		$this->assertArrayNotHasKey( 'srcset', $images[0] );
	}

	public function test_unusable_factors_are_dropped(): void {
		$images = $this->resizeWith( [ 'x', 0, -2, null, INF, NAN, '0.5', 0.5, 1 ], [ 300, 200, '', 'center' ] );

		$this->assertSame( [ 150, 300 ], self::widths( $images[0] ) );
	}

	public function test_only_factor_one_gives_no_list(): void {
		$this->assertArrayNotHasKey( 'srcset', $this->resizeWith( [ 1 ], [ 300, 200, '', 'center' ] )[0] );
	}

	public function test_the_list_follows_the_cache_key_settings(): void {
		$this->filters['timber_kit_resizer_quality_in_cache_key']     = true;
		$this->filters['timber_kit_resizer_source_path_in_cache_key'] = true;
		$this->filters['timber_kit_resizer_cache_version']            = '7';
		mkdir( $this->dir . '/uploads/2026/01', 0777, true );
		imagepng( imagecreatetruecolor( 900, 600 ), $this->dir . '/uploads/2026/01/a.png' );

		$images = $this->resizeWith(
			[ 2 ],
			[ 300, 200, '', 'center' ],
			[ 'src' => 'https://example.com/wp-content/uploads/2026/01/a.png' ]
		);

		$this->assertStringEndsWith( '/600x400-center-q80/2026/01/a.png.png?v=7', $images[0]['srcset'][1]['src'] );
	}

	public function test_a_missing_source_passes_the_same_sizes_to_the_filter(): void {
		$this->filters['timber_kit_resizer_srcset'] = [ 2 ];
		$variants = [];
		Functions\when( 'apply_filters' )->alias(
			function ( $filter, $default, ...$args ) use ( &$variants ) {
				if ( 'timber_kit_resizer_missing_source_variants' === $filter ) {
					$variants = $args[0];
				}
				return $this->filters[ $filter ] ?? $default;
			}
		);

		( new Resizer() )->resizer(
			[ 'src' => 'https://example.com/wp-content/uploads/gone.png', 'width' => 900, 'height' => 600 ],
			[ [ 300, 200, '', 'center' ] ]
		);

		$this->assertIsArray( $variants );
		$this->assertSame( [ '600x400-center' ], array_column( $variants[0]['srcset_variants'], 'cache_key' ) );
	}

	public function test_a_social_image_is_one_file(): void {
		$this->filters['timber_kit_resizer_srcset'] = [ 0.5 ];
		imagepng( imagecreatetruecolor( 1600, 900 ), $this->dir . '/uploads/hero.png' );

		$image = SocialImage::get(
			[ 'src' => 'https://example.com/wp-content/uploads/hero.png', 'width' => 1600, 'height' => 900 ],
			[ 'format' => 'png' ]
		);

		$this->assertIsArray( $image );
		$this->assertArrayNotHasKey( 'srcset', $image );
		$this->assertCount( 1, $this->directories() );
	}
}
