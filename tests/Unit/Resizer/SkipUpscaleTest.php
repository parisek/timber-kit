<?php

declare(strict_types=1);

namespace Tests\Unit\Resizer;

use Parisek\TimberKit\SocialImage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Unit\ResizerEncodeTestCase;

/**
 * `timber_kit_resizer_skip_upscale` stops a variant at the size of its source.
 *
 * The source is 900x600 in every case, and each size is read off the file.
 */
class SkipUpscaleTest extends ResizerEncodeTestCase {

	/**
	 * @return array<string, array{array<mixed>, string, array{int, int}, string, array{int, int}}>
	 */
	public static function shapes(): array {
		return [
			// variant, directory and size when off, directory and size when on.
			'crop, both axes too large'      => [ [ 1200, 800, '', 'center' ], '1200x800-center', [ 1200, 800 ], '900x600-center', [ 900, 600 ] ],
			'crop keeps the tuple aspect'    => [ [ 1000, 1000, '', 'left' ], '1000x1000-left', [ 1000, 1000 ], '600x600-left', [ 600, 600 ] ],
			'crop, one axis too large'       => [ [ 1200, 300, '', 'center' ], '1200x300-center', [ 1200, 300 ], '900x225-center', [ 900, 225 ] ],
			'width only'                     => [ [ 1200, 0 ], '1200x0-center', [ 1200, 800 ], '900x0-center', [ 900, 600 ] ],
			'height only'                    => [ [ 0, 1200 ], '0x1200-center', [ 1800, 1200 ], '0x600-center', [ 900, 600 ] ],
			'both axes without a crop'       => [ [ 1200, 900, '', 'max' ], '1200x900-max', [ 1350, 900 ], '800x600-max', [ 901, 600 ] ],
			'without a crop, the height fits' => [ [ 1200, 300, '', 'max' ], '1200x300-max', [ 450, 300 ], '1200x300-max', [ 450, 300 ] ],
			'smart-crop never scales'        => [ [ 1200, 800, '', 'smart-crop' ], '1200x800-smart-crop', [ 900, 600 ], '1200x800-smart-crop', [ 900, 600 ] ],
			'smart-crop with one axis'       => [ [ 1200, 0, '', 'smart-crop' ], '1200x0-smart-crop', [ 1200, 800 ], '900x0-smart-crop', [ 900, 600 ] ],
			'fits in the source'             => [ [ 300, 200, '', 'center' ], '300x200-center', [ 300, 200 ], '300x200-center', [ 300, 200 ] ],
			'exactly the source'             => [ [ 900, 600, '', 'center' ], '900x600-center', [ 900, 600 ], '900x600-center', [ 900, 600 ] ],
			'a variant can opt out'          => [ [ 'width' => 1200, 'height' => 800, 'skip_upscale' => false ], '1200x800-center', [ 1200, 800 ], '1200x800-center', [ 1200, 800 ] ],
		];
	}

	/**
	 * @param array<mixed>    $variant
	 * @param array{int, int} $off_size
	 * @param array{int, int} $on_size
	 */
	#[DataProvider( 'shapes' )]
	public function test_the_file_stops_at_the_source( array $variant, string $off_dir, array $off_size, string $on_dir, array $on_size ): void {
		$this->assertFile( $this->resize( $variant )[0], $off_dir, $off_size );

		$this->filters['timber_kit_resizer_skip_upscale'] = true;
		$this->assertFile( $this->resize( $variant )[0], $on_dir, $on_size );
	}

	/**
	 * @param array<string, mixed> $entry
	 * @param array{int, int}      $size
	 */
	private function assertFile( array $entry, string $directory, array $size ): void {
		$this->assertStringEndsWith( '/' . $directory . '/hero.png', $entry['src'] );
		$this->assertSame( $size, [ $entry['width'], $entry['height'] ] );
		$this->assertSame( $size, array_slice( getimagesize( $this->dir . '/cache/' . $directory . '/hero.png' ) ?: [], 0, 2 ) );
	}

	public function test_an_unknown_source_size_changes_nothing(): void {
		$this->filters['timber_kit_resizer_skip_upscale'] = true;

		$images = $this->resize( [ 1200, 800, '', 'center' ], [ 'width' => '', 'height' => '' ] );

		$this->assertStringEndsWith( '/1200x800-center/hero.png', $images[0]['src'] );
	}

	public function test_the_srcset_starts_from_the_smaller_file(): void {
		$this->filters['timber_kit_resizer_skip_upscale'] = true;
		$this->filters['timber_kit_resizer_srcset']       = [ 0.5, 2 ];

		$images = $this->resize( [ 1200, 800, '', 'center' ] );

		$this->assertSame( [ 450, 900 ], array_column( $images[0]['srcset'], 'width' ) );
	}

	public function test_a_wide_box_without_a_crop_gets_its_larger_files(): void {
		// Only the height decides the size here, so the wide box is no limit.
		$this->filters['timber_kit_resizer_srcset'] = [ 2 ];

		$images = $this->resize( [ 1200, 300, '', 'max' ] );

		$this->assertSame( [ 450, 900 ], array_column( $images[0]['srcset'], 'width' ) );
	}

	public function test_the_cache_key_settings_apply_to_the_smaller_size(): void {
		$this->filters['timber_kit_resizer_skip_upscale']         = true;
		$this->filters['timber_kit_resizer_quality_in_cache_key'] = true;

		$images = $this->resize( [ 1200, 800, '', 'center', 70 ] );

		$this->assertStringEndsWith( '/900x600-center-q70/hero.png', $images[0]['src'] );
	}

	public function test_a_social_image_keeps_its_exact_size(): void {
		$this->filters['timber_kit_resizer_skip_upscale'] = true;
		imagepng( imagecreatetruecolor( 900, 600 ), $this->dir . '/uploads/hero.png' );

		$image = SocialImage::get(
			[ 'src' => 'https://example.com/wp-content/uploads/hero.png', 'width' => 900, 'height' => 600 ],
			[ 'format' => 'png' ]
		);

		$this->assertIsArray( $image );
		$this->assertSame( [ 1200, 630 ], [ $image['width'], $image['height'] ] );
	}
}
