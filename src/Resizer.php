<?php

declare(strict_types=1);

/**
 * Resizer — Image resizing and optimization via Spatie/Image.
 *
 * @package Parisek\TimberKit
 */

namespace Parisek\TimberKit;

use Spatie\Image\Image;
use Spatie\Image\Enums\CropPosition;
use Spatie\Image\Enums\Fit;

/**
 * Handles on-the-fly image resizing, format conversion, and smart cropping.
 *
 * Generates responsive image variants from WordPress uploads, stores the
 * results in the content cache directory, and returns structured arrays
 * suitable for `<picture>` / `<img>` markup. Supports standard positional
 * cropping via Spatie/Image and entropy-based smart cropping via GD/Imagick.
 *
 * All defaults (format, quality, cache path, force-regenerate, aspect-classification
 * tolerance) are overridable through WordPress filters prefixed with `timber_kit_resizer_`.
 */
class Resizer {

	/**
	 * Default tolerance band for square aspect classification.
	 *
	 * A source image whose `width / height` ratio falls within `[1 - TOL, 1 + TOL]`
	 * is classified as 'square'. The 0.1 default covers most editor uploads that
	 * are intended to be square but have minor fuzz (1020×1000, 1050×950, etc.).
	 */
	private const float DEFAULT_ASPECT_TOLERANCE = 0.1;

	/**
	 * Default image quality (0-100).
	 *
	 * 80, not 100. AVIF ignored the quality until 1.53.0 and ran at the
	 * encoder's own default, so 100 cost nothing there; honoured, it makes a
	 * typical photo about 25x larger.
	 */
	private const int DEFAULT_QUALITY = 80;

	/**
	 * Default target image format
	 */
	private const string DEFAULT_FORMAT = 'avif';

	/**
	 * Output formats a variant may ask for.
	 *
	 * Narrower than the input allow-list on purpose: this is what the encoder
	 * writes, not what it reads. `jpeg` and `jpg` both appear because callers
	 * spell it either way and the value doubles as the file extension.
	 *
	 * @var array<int, string>
	 */
	private const array OUTPUT_FORMATS = [ 'avif', 'webp', 'jpeg', 'jpg', 'png', 'gif' ];

	/**
	 * Cache directory path relative to WP_CONTENT_DIR
	 */
	private const string CACHE_DIR_PATH = '/cache/image';

	/**
	 * Force regenerate images (ignore cache)
	 */
	private const bool FORCE_REGENERATE = false;

	/**
	 * Raster input formats the resizer is willing to process, as a MIME → backend
	 * format-tag map. The *desired* superset; the actual allow-list is this map
	 * intersected with what the active image backend (Imagick or GD) can decode
	 * at runtime (see `decodableFormats()`). jpeg/png/gif are the universal
	 * baseline; the rest are gated by backend capability. SVG is intentionally
	 * absent (vector — not raster-resizable); so are heic/heif *sequences* and ico.
	 *
	 * @var array<string, string>
	 */
	private const array DESIRED_INPUT_FORMATS = [
		'image/jpeg' => 'JPEG',
		'image/png'  => 'PNG',
		'image/gif'  => 'GIF',
		'image/webp' => 'WEBP',
		'image/bmp'  => 'BMP',
		'image/avif' => 'AVIF',
		'image/tiff' => 'TIFF',
		'image/heic' => 'HEIC',
		'image/heif' => 'HEIC', // libheif handles both; Imagick reports the family as HEIC.
	];

	/**
	 * Target image format
	 *
	 * @var string
	 */
	private string $target_format;

	/**
	 * Target image quality
	 *
	 * @var int
	 */
	private int $target_quality;

	/**
	 * Image cache directory path
	 *
	 * @var string
	 */
	private string $image_cache_dir;

	/**
	 * Force regenerate images
	 *
	 * @var bool
	 */
	private bool $force_regenerate;

	/**
	 * Whether to pass animated sources (animated AVIF / WebP / GIF) through
	 * untouched instead of re-encoding them. Default on — re-encoding an animated
	 * source flattens it to its first frame, so skipping is the safe default. Set
	 * false (via `StarterBase::$resizer_skip_animated` or the
	 * `timber_kit_resizer_skip_animated` filter) to restore the legacy re-encode.
	 *
	 * @var bool
	 */
	private bool $skip_animated;

	/**
	 * Whether a variant's quality is part of its cache key.
	 *
	 * Off by default because turning it on moves every variant whose quality
	 * is not 100 to a new path: the old files orphan and the public URLs
	 * change.
	 *
	 * @var bool
	 */
	private bool $quality_in_cache_key;

	/**
	 * Site-wide version appended to every derivative URL as `?v=`.
	 *
	 * Changes URLs, never paths: browsers and proxies that hold an old copy
	 * fetch the file again, while the server keeps serving whatever is on disk.
	 * Empty (the default) leaves URLs byte-identical.
	 *
	 * @var string
	 */
	private string $cache_version;

	/**
	 * Whether the source's upload directory is part of its cache key.
	 *
	 * Off by default: two uploads sharing a filename but sitting in different
	 * upload directories would otherwise collide at the same cache path.
	 *
	 * @var bool
	 */
	private bool $source_path_in_cache_key;

	/**
	 * Factors of the tuple size for the additional files in `srcset`.
	 *
	 * Empty (the default) writes one file per variant and adds no key.
	 *
	 * @var array<int, float>
	 */
	private array $srcset_factors;

	/**
	 * Whether a variant stops at the size of its source instead of enlarging it.
	 *
	 * Off by default: with it on, an image that takes its size from the file is
	 * drawn smaller, so a project must check its layout.
	 *
	 * @var bool
	 */
	private bool $skip_upscale;

	/**
	 * Memoized allow-list of decodable input MIME types, per instance.
	 *
	 * Per instance, not per request: the theme builds one Resizer per `|resizer`
	 * call, so this only ever answers the second question asked of one image.
	 * The backend probe behind it is memoized per process instead — see
	 * {@see $backend_formats_memo}.
	 *
	 * @var array<int, string>|null
	 */
	private ?array $decodable_cache = null;

	/**
	 * Memoized format list reported by the active image backend.
	 *
	 * Static, because the list is a property of the ImageMagick or GD build and
	 * cannot change while the process runs, while `$decodable_cache` above dies
	 * with its instance. One `|resizer` call builds one Resizer, so the probe ran
	 * once per resized image: 320 `new Imagick()` + `queryFormats()` pairs on the
	 * sloneek front page, 52 ms of a 990 ms render.
	 *
	 * Keyed by concrete class: a subclass that overrides
	 * {@see probeBackendFormatsUncached()} must not fill the base class's
	 * entry, or ordinary Resizer instances downstream of it would be answered
	 * with its stubbed list. The test fixture does exactly that.
	 *
	 * @var array<string, array<int, string>>
	 */
	private static array $backend_formats_memo = [];

	/**
	 * Initialize resizer settings, each of which can be overridden via a WordPress filter.
	 *
	 * Filters available:
	 *   - `timber_kit_resizer_target_format`   — output image format (default: avif)
	 *   - `timber_kit_resizer_target_quality`  — output quality 0-100 (default: 80)
	 *   - `timber_kit_resizer_image_cache_dir` — absolute path to cache directory
	 *   - `timber_kit_resizer_force_regenerate` — skip cache and always regenerate
	 *   - `timber_kit_resizer_skip_animated`   — pass animated sources through untouched (default: true)
	 *   - `timber_kit_resizer_quality_in_cache_key` — put a variant's quality in its cache key (default: false)
	 *   - `timber_kit_resizer_cache_version` — append `?v=<version>` to derivative URLs (default: empty, no suffix)
	 *   - `timber_kit_resizer_source_path_in_cache_key` — put the source's upload
	 *     directory in its cache key (default: false)
	 *   - `timber_kit_resizer_srcset` — factors of the tuple size for the additional
	 *     files in `srcset` (default: empty, one file per variant)
	 *   - `timber_kit_resizer_skip_upscale` — do not enlarge a source smaller than
	 *     the variant (default: false)
	 */
	public function __construct() {
		// Trimmed and lowercased, because every format comparison and the
		// Site Health probe match on the lowercase name.
		$this->target_format = strtolower( trim( (string) apply_filters( 'timber_kit_resizer_target_format', self::DEFAULT_FORMAT ) ) );
		$this->target_quality = (int) apply_filters( 'timber_kit_resizer_target_quality', self::DEFAULT_QUALITY );
		$this->image_cache_dir = apply_filters( 'timber_kit_resizer_image_cache_dir', WP_CONTENT_DIR . self::CACHE_DIR_PATH );
		$this->force_regenerate = (bool) apply_filters( 'timber_kit_resizer_force_regenerate', self::FORCE_REGENERATE );
		$this->skip_animated = (bool) apply_filters( 'timber_kit_resizer_skip_animated', true );
		$this->quality_in_cache_key = (bool) apply_filters( 'timber_kit_resizer_quality_in_cache_key', false );
		$this->cache_version = trim( (string) apply_filters( 'timber_kit_resizer_cache_version', '' ) );
		$this->source_path_in_cache_key = (bool) apply_filters( 'timber_kit_resizer_source_path_in_cache_key', false );
		$this->srcset_factors = self::srcsetFactors();
		$this->skip_upscale = (bool) apply_filters( 'timber_kit_resizer_skip_upscale', false );
	}

	/**
	 * The usable factors of the `timber_kit_resizer_srcset` filter.
	 *
	 * Factor 1 is dropped: the tuple's own file is always in the list. An
	 * unusable value is dropped too, so a typo costs one size and not the page. The
	 * block cache key uses the same list, so it changes when the files change.
	 *
	 * @internal
	 *
	 * @return array<int, float> Unique finite factors above 0, ascending.
	 */
	public static function srcsetFactors(): array {
		$factors = apply_filters( 'timber_kit_resizer_srcset', [] );
		$usable = [];
		foreach ( is_array( $factors ) ? $factors : [] as $factor ) {
			$factor = is_numeric( $factor ) ? (float) $factor : 0.0;
			if ( is_finite( $factor ) && $factor > 0 && 1.0 !== $factor && ! in_array( $factor, $usable, true ) ) {
				$usable[] = $factor;
			}
		}
		sort( $usable );

		return $usable;
	}

	/**
	 * Capability matrix of every input format the resizer is willing to handle,
	 * keyed by MIME type, with a boolean for whether the active image backend can
	 * actually decode it on this server.
	 *
	 * Callable for diagnostics, conditional UI, or pre-flight checks before
	 * pointing editors at a particular upload format.
	 *
	 * @return array<string, bool> e.g. `['image/jpeg' => true, 'image/heic' => false, …]`.
	 */
	public function supportedInputFormats(): array {
		$decodable = $this->decodableFormats();
		$matrix = [];
		foreach ( array_keys( self::DESIRED_INPUT_FORMATS ) as $mime ) {
			$matrix[ $mime ] = in_array( $mime, $decodable, true );
		}
		return $matrix;
	}

	/**
	 * Every input MIME type this class will ever accept, before any runtime
	 * narrowing.
	 *
	 * The static superset, deliberately: `canDecode()` narrows it by what the
	 * active backend reports and by `timber_kit_resizer_allowed_types`, both
	 * of which can change after a derivative was written. A caller reasoning
	 * about files already on disk -- the cache migration -- must ask whether a
	 * source could *ever* have produced one, not whether it could today. A
	 * site that resized TIFFs under Imagick and has since moved to GD would
	 * otherwise look as though those derivatives had no source.
	 *
	 * @return array<int, string> MIME types.
	 */
	public static function inputFormatMimes(): array {
		return array_keys( self::DESIRED_INPUT_FORMATS );
	}

	/**
	 * Whether the active image backend can decode the given image MIME type.
	 *
	 * @param string $mime Image MIME type, e.g. `image/avif`.
	 * @return bool
	 */
	public function canDecode( string $mime ): bool {
		return in_array( $mime, $this->decodableFormats(), true );
	}

	/**
	 * The allow-list of input MIME types: the desired superset intersected with what
	 * the active backend can decode. Memoized per instance, and one `|resizer`
	 * call builds one instance — the backend probe behind it carries the
	 * process-wide memo.
	 *
	 * Filterable via `timber_kit_resizer_allowed_types` ( `array<int,string> $mimes,
	 * array<int,string> $backend_formats` ) for projects that need to force a format
	 * on or off regardless of the probe.
	 *
	 * @return array<int, string>
	 */
	private function decodableFormats(): array {
		if ( null !== $this->decodable_cache ) {
			return $this->decodable_cache;
		}

		$backend = $this->probeBackendFormats();
		$allowed = [];
		foreach ( self::DESIRED_INPUT_FORMATS as $mime => $format_tag ) {
			if ( in_array( $format_tag, $backend, true ) ) {
				$allowed[] = $mime;
			}
		}

		/**
		 * Filter the resizer's capability-gated input allow-list.
		 *
		 * @param array<int, string> $allowed Decodable input MIME types.
		 * @param array<int, string> $backend Backend format tags reported by the active driver.
		 */
		$allowed = apply_filters( 'timber_kit_resizer_allowed_types', $allowed, $backend );

		$this->decodable_cache = array_values( array_unique( $allowed ) );
		return $this->decodable_cache;
	}

	/**
	 * Whether a MIME type belongs to a container that can carry animation.
	 *
	 * Gate for `isAnimated()` — only AVIF / WebP / GIF can be multi-frame, so
	 * the common case (JPEG / PNG / BMP / TIFF / HEIC still images) skips the
	 * Imagick probe and the header read entirely: zero added cost per render.
	 *
	 * @param string $mime Image MIME type, e.g. `image/png`.
	 * @return bool
	 */
	private function isAnimatableType( string $mime ): bool {
		return in_array( $mime, [ 'image/avif', 'image/webp', 'image/gif' ], true );
	}

	/**
	 * Whether the source image is animated (multi-frame).
	 *
	 * Animated AVIF / WebP / GIF must NOT go through the resize pipeline: both
	 * backends used by processVariant() — Spatie\Image and Imagick's singular
	 * writeImage() — operate on a single raster surface and flatten the output
	 * to the first frame, silently destroying the animation. resizer() treats a
	 * positive result here like an unsupported type and returns the original.
	 *
	 * Animated when EITHER signal fires — a deliberate union, because the two can
	 * disagree and a missed frame is the dangerous case (it would be flattened):
	 *   1. Imagick decodes more than one frame (`imagickFrameCount()`).
	 *   2. Otherwise, a backend-independent, structurally-parsed byte sniff
	 *      (`sniffAnimated()`).
	 * Imagick alone is NOT authoritative for "static": a backend can under-decode
	 * an animated container to its primary frame — e.g. an AVIF image-sequence
	 * (`avis` brand) on a libheif too old to read sequence tracks reports a single
	 * frame through Imagick while the file actually holds dozens. A one-frame
	 * Imagick result therefore still defers to the structural sniff, which reads
	 * the container's animation markers directly. The sniff parses structure (no
	 * loose substring scans), so its false-positive rate is negligible. Note: on
	 * GD-only servers the sniff is bounded by its read window, so an animated GIF
	 * whose first frame exceeds that window can be missed.
	 *
	 * Callers must gate this behind `isAnimatableType()` — it assumes the source
	 * is one of the animatable containers and only reads enough to confirm.
	 *
	 * @param string $source_path Absolute filesystem path to the source image.
	 * @return bool True when the source has more than one frame.
	 */
	private function isAnimated( string $source_path ): bool {
		$frames = $this->imagickFrameCount( $source_path );
		if ( null !== $frames && $frames > 1 ) {
			return true;
		}

		// Imagick decoded a single frame (or is unavailable). That is NOT proof the
		// source is static — a backend can under-decode an animated container to its
		// primary frame — so consult the structural sniff before concluding.
		return $this->sniffAnimated( $source_path );
	}

	/**
	 * Number of frames Imagick decodes from the source, or null when Imagick is
	 * unavailable or cannot read the file.
	 *
	 * Extracted as a `protected` seam so tests can simulate an under-decoding
	 * backend (an animated source Imagick reports as a single frame) without a
	 * specific libheif build.
	 *
	 * @param string $source_path Absolute filesystem path to the source image.
	 * @return int|null Decoded frame count, or null when Imagick can't read it.
	 */
	protected function imagickFrameCount( string $source_path ): ?int {
		if ( ! extension_loaded( 'imagick' ) || ! class_exists( '\Imagick' ) ) {
			return null;
		}

		$probe = null;
		try {
			$probe = new \Imagick();
			$probe->pingImage( $source_path );
			return $probe->getNumberImages();
		} catch ( \Throwable $e ) {
			// Unreadable by Imagick — caller falls back to the byte sniff.
			unset( $e );
			return null;
		} finally {
			if ( $probe instanceof \Imagick ) {
				$probe->clear();
				$probe->destroy();
			}
		}
	}

	/**
	 * Backend-independent animation sniff via structural container parsing.
	 *
	 * Reads a bounded header window and confirms animation from each container's
	 * actual structure — not loose substring scans, which false-positive on
	 * compressed payloads. Biased toward detecting animation (see isAnimated()):
	 * a missed frame is the dangerous case.
	 *
	 *   - GIF  — counts Image Descriptors via a block walk (`gifIsAnimated()`),
	 *            so non-looping GIFs and GIFs without Graphic Control Extensions
	 *            are still caught.
	 *   - WebP — reads the VP8X chunk's animation flag (bit 1) at its fixed
	 *            offset; a file without a VP8X chunk is a single image.
	 *   - AVIF — looks for the `avis` image-sequence brand strictly inside the
	 *            ISOBMFF `ftyp` box's brand list.
	 *
	 * @param string $source_path Absolute filesystem path to the source image.
	 * @return bool
	 */
	private function sniffAnimated( string $source_path ): bool {
		$handle = @fopen( $source_path, 'rb' );
		if ( false === $handle ) {
			return false;
		}
		$head = (string) fread( $handle, 65536 );
		fclose( $handle );
		if ( '' === $head ) {
			return false;
		}

		// GIF87a / GIF89a — count image descriptors structurally.
		if ( 0 === strncmp( $head, 'GIF8', 4 ) ) {
			return $this->gifIsAnimated( $head );
		}

		// RIFF/WEBP — animation is declared by a VP8X chunk's animation flag.
		// Layout: "RIFF"(4) size(4) "WEBP"(4) "VP8X"(4) chunkSize(4, LE, =10) flags(1)…
		// Validate the VP8X header is structurally intact (present + canonical
		// 10-byte chunk size + buffer long enough) before reading the flags byte
		// at offset 20, so a malformed/truncated chunk can't be misread.
		if ( 0 === strncmp( $head, 'RIFF', 4 ) && 'WEBP' === substr( $head, 8, 4 ) ) {
			if ( 'VP8X' === substr( $head, 12, 4 )
				&& strlen( $head ) >= 21
				&& 10 === (int) ( unpack( 'V', substr( $head, 16, 4 ) )[1] ?? 0 ) ) {
				// Animation flag is bit 1 (0x02) of the flags byte at offset 20.
				return 0 !== ( ord( $head[20] ) & 0x02 );
			}
			return false;
		}

		// ISOBMFF (AVIF) — the 'avis' brand marks an image sequence. The ftyp box
		// layout is: size(4) 'ftyp'(4) major_brand(4) minor_version(4) compatible
		// brands(4·n). 'avis' can be the major brand OR a compatible brand; the
		// minor_version field (offset 12–15) is a version number, NOT a brand, so
		// it is skipped to avoid a false positive on version bytes spelling 'avis'.
		if ( 'ftyp' === substr( $head, 4, 4 ) ) {
			$box_size = (int) ( unpack( 'N', substr( $head, 0, 4 ) )[1] ?? 0 );
			$end = ( $box_size > 8 && $box_size <= strlen( $head ) ) ? $box_size : min( strlen( $head ), 64 );
			if ( 'avis' === substr( $head, 8, 4 ) ) { // major brand
				return true;
			}
			for ( $i = 16; $i + 4 <= $end; $i += 4 ) { // compatible brands
				if ( 'avis' === substr( $head, $i, 4 ) ) {
					return true;
				}
			}
			return false;
		}

		return false;
	}

	/**
	 * Count GIF Image Descriptors by walking the block stream; animated when
	 * more than one frame is found within the buffered window.
	 *
	 * Walks the documented GIF89a block structure — skipping the optional Global
	 * Color Table, then iterating Image Descriptors (`0x2C`, one per frame),
	 * Extension blocks (`0x21`), and the Trailer (`0x3B`) — and short-circuits
	 * as soon as a second frame appears. This is the GD-only fallback; Imagick,
	 * when present, is the authoritative counter.
	 *
	 * @param string $buf Buffered file head.
	 * @return bool
	 */
	private function gifIsAnimated( string $buf ): bool {
		$len = strlen( $buf );
		// Header (6) + Logical Screen Descriptor (7); packed field at offset 10.
		if ( $len < 13 ) {
			return false;
		}
		$packed = ord( $buf[10] );
		$pos = 13;
		if ( $packed & 0x80 ) { // Global Color Table present.
			$pos += 3 * ( 1 << ( ( $packed & 0x07 ) + 1 ) );
		}

		$frames = 0;
		while ( $pos < $len ) {
			$block = ord( $buf[ $pos ] );
			if ( 0x3B === $block ) { // Trailer.
				break;
			}
			if ( 0x2C === $block ) { // Image Descriptor → one frame.
				if ( ++$frames > 1 ) {
					return true;
				}
				$pos += 10; // Separator + 9 descriptor bytes.
				// Need the full descriptor AND at least the following LZW-min byte
				// within the buffer; otherwise the frame is cut off by the read
				// window — stop rather than derive sizes from truncated bytes.
				if ( $pos >= $len ) {
					break;
				}
				$img_packed = ord( $buf[ $pos - 1 ] );
				if ( $img_packed & 0x80 ) { // Local Color Table.
					$pos += 3 * ( 1 << ( ( $img_packed & 0x07 ) + 1 ) );
				}
				$pos += 1; // LZW minimum code size.
				$pos = $this->gifSkipSubBlocks( $buf, $pos );
			} elseif ( 0x21 === $block ) { // Extension.
				$pos += 2; // Introducer + label.
				$pos = $this->gifSkipSubBlocks( $buf, $pos );
			} else {
				break; // Malformed / unknown — stop walking.
			}
		}

		return false;
	}

	/**
	 * Advance past a GIF data sub-block sequence (length-prefixed runs ended by
	 * a zero-length block terminator).
	 *
	 * @param string $buf Buffered file head.
	 * @param int    $pos Position of the first sub-block length byte.
	 * @return int Position just past the block terminator.
	 */
	private function gifSkipSubBlocks( string $buf, int $pos ): int {
		$len = strlen( $buf );
		while ( $pos < $len ) {
			$size = ord( $buf[ $pos ] );
			$pos += 1;
			if ( 0 === $size ) { // Block terminator.
				break;
			}
			$pos += $size;
		}
		return $pos;
	}

	/**
	 * Probe the active image backend for the format tags it can decode.
	 *
	 * Mirrors Spatie/Image's own driver selection — Imagick when the extension is
	 * loaded, GD otherwise — so the reported capability matches what actually
	 * decodes the source. Returns Imagick-style upper-case tags (`JPEG`, `AVIF`,
	 * `HEIC`, `TIFF`, …) for uniform matching against DESIRED_INPUT_FORMATS.
	 *
	 * Extracted as a `protected` seam so tests can stub backend capability without
	 * a live Imagick/GD build.
	 *
	 * @return array<int, string>
	 */
	protected function probeBackendFormats(): array {
		return self::$backend_formats_memo[ static::class ]
			??= $this->probeBackendFormatsUncached();
	}

	/**
	 * Drop the memoized backend format list.
	 *
	 * A web request never needs this: an ImageMagick build cannot change while
	 * the process runs. Tests do, because a static outlives the test that filled
	 * it, and so does any process that reloads the image backend.
	 *
	 * @return void
	 */
	public static function flushBackendFormats(): void {
		self::$backend_formats_memo = [];
	}

	/**
	 * Ask the active backend which formats it can decode.
	 *
	 * Split from {@see probeBackendFormats()} so the memo above wraps it. Both
	 * stay `protected`: a test that stubs `probeBackendFormats()` replaces the
	 * memo too and never fills it, and a test that stubs this one gets memoized,
	 * so it must reset the memo afterwards.
	 *
	 * @return array<int, string>
	 */
	protected function probeBackendFormatsUncached(): array {
		if ( extension_loaded( 'imagick' ) && class_exists( '\Imagick' ) ) {
			try {
				$formats = ( new \Imagick() )->queryFormats();
				if ( ! empty( $formats ) ) {
					return $formats;
				}
			} catch ( \Throwable $e ) {
				// Fall through to GD probing below.
			}
		}

		// GD baseline (always decodable) plus build-dependent extras. GD has no
		// TIFF / HEIC / HEIF decode path at all, so those stay excluded here.
		$formats = [ 'JPEG', 'PNG', 'GIF' ];
		$info = function_exists( 'gd_info' ) ? gd_info() : [];
		if ( ! empty( $info['WebP Support'] ) ) {
			$formats[] = 'WEBP';
		}
		if ( ! empty( $info['AVIF Support'] ) ) {
			$formats[] = 'AVIF';
		}
		if ( function_exists( 'imagecreatefrombmp' ) ) {
			$formats[] = 'BMP';
		}
		return $formats;
	}

	/**
	 * Prepare default image array with metadata
	 *
	 * @param array $image Raw image data.
	 * @return array Formatted default image array.
	 */
	private function prepareDefaultImage( array $image ): array {
		return [
			'src' => $image['src'],
			'width' => $image['width'] ?? '',
			'height' => $image['height'] ?? '',
			'alt' => $image['alt'] ?? '',
			'caption' => $image['caption'] ?? '',
			'description' => $image['description'] ?? '',
		];
	}

	/**
	 * Normalize variant specifications into consistent format
	 *
	 * Accepts two shapes per variant, mixable in one call:
	 *
	 *   - positional — `[ width, height, media, image_style, quality ]`, the
	 *     historic form, unchanged.
	 *   - associative — `[ 'width' => …, 'height' => …, 'media' => …,
	 *     'image_style' | 'crop' => …, 'quality' => …, 'format' => … ]`.
	 *
	 * The output format is only reachable through the associative form. It was
	 * deliberately not added as a sixth positional slot: five is already at the
	 * edge of what a reader can hold, and the format is the one value a caller
	 * sets for compatibility rather than for art direction, so it benefits most
	 * from being named at the call site.
	 *
	 * @param array $variants Raw variant specifications.
	 * @return array Normalized variants.
	 */
	private function normalizeVariants( array $variants ): array {
		$normalized = [];

		foreach ( $variants as $variant ) {
			// A non-array variant is garbage, but it still produced a row
			// before (indexing into a string), so it keeps producing one —
			// an all-defaults variant. Dropping it here would silently change
			// the returned count, which callers zip against their own lists.
			if ( ! is_array( $variant ) ) {
				$variant = [];
			}

			$variant = $this->isPositionalVariant( $variant )
				? $this->normalizePositionalVariant( $variant )
				: $this->normalizeAssociativeVariant( $variant );

			// Resolved here, once, and carried on the variant. Two consumers need
			// it — processVariant() writes to it, DevMediaProxy probes the origin
			// for it — and deriving it twice is exactly how they drifted apart
			// before.
			$variant['cache_key'] = $this->variantDirname( $variant );

			$normalized[] = $variant;
		}

		// Sort by media value (largest first)
		usort( $normalized, function ( $a, $b ) {
			return $b['media'] - $a['media'];
		} );

		return $normalized;
	}

	/**
	 * Whether a variant uses the positional tuple form rather than named keys.
	 *
	 * Keyed on index 0 alone: every positional variant carries a width there,
	 * and no associative variant can, since its keys are strings. A variant
	 * that is neither (an empty array) reads as associative and picks up the
	 * defaults, which matches what the positional branch did for it before.
	 *
	 * @param array<mixed, mixed> $variant Raw variant specification.
	 * @return bool
	 */
	private function isPositionalVariant( array $variant ): bool {
		return array_key_exists( 0, $variant );
	}

	/**
	 * @param array<int, mixed> $variant Positional variant specification.
	 * @return array{width: int, height: int, media: int, image_style: string, quality: int, format: string}
	 */
	private function normalizePositionalVariant( array $variant ): array {
		return [
			'width' => ( isset( $variant[0] ) && ! empty( $variant[0] ) ) ? intval( $variant[0] ) : 0,
			'height' => ( isset( $variant[1] ) && ! empty( $variant[1] ) ) ? intval( $variant[1] ) : 0,
			'media' => ( isset( $variant[2] ) && ! empty( $variant[2] ) ) ? intval( $variant[2] ) : 0,
			'image_style' => ( isset( $variant[3] ) && ! empty( $variant[3] ) ) ? $variant[3] : 'center',
			'quality' => ( isset( $variant[4] ) && ! empty( $variant[4] ) ) ? intval( $variant[4] ) : $this->target_quality,
			'format' => $this->target_format,
		];
	}

	/**
	 * @param array<string, mixed> $variant Associative variant specification.
	 * @return array{width: int, height: int, media: int, image_style: string, quality: int, format: string, srcset?: false, skip_upscale?: false}
	 */
	private function normalizeAssociativeVariant( array $variant ): array {
		// `crop` is accepted alongside `image_style` because that is the word
		// callers reach for; `image_style` stays canonical and wins when both
		// are given.
		$style  = $variant['image_style'] ?? $variant['crop'] ?? null;
		$format = $this->normalizeFormat( $variant['format'] ?? null );

		// Carried only when a caller opts out, so other variants keep their shape.
		$opt_out = [];
		if ( false === ( $variant['srcset'] ?? null ) ) {
			$opt_out['srcset'] = false;
		}
		if ( false === ( $variant['skip_upscale'] ?? null ) ) {
			$opt_out['skip_upscale'] = false;
		}

		return $opt_out + [
			'width' => ( ! empty( $variant['width'] ) ) ? intval( $variant['width'] ) : 0,
			'height' => ( ! empty( $variant['height'] ) ) ? intval( $variant['height'] ) : 0,
			'media' => ( ! empty( $variant['media'] ) ) ? intval( $variant['media'] ) : 0,
			'image_style' => ( ! empty( $style ) ) ? $style : 'center',
			'quality' => ( ! empty( $variant['quality'] ) ) ? intval( $variant['quality'] ) : $this->target_quality,
			'format' => $format,
		];
	}

	/**
	 * Resolve a requested output format against the encodable allow-list.
	 *
	 * Falls back to the request-wide format rather than throwing: a variant
	 * carrying a format the encoder cannot write would otherwise take down a
	 * whole page render over one image.
	 *
	 * @param mixed $format Requested format, e.g. `jpeg`.
	 * @return string A format this resizer will encode.
	 */
	private function normalizeFormat( $format ): string {
		if ( ! is_string( $format ) ) {
			return $this->target_format;
		}

		$format = strtolower( trim( $format ) );

		return in_array( $format, self::OUTPUT_FORMATS, true ) ? $format : $this->target_format;
	}

	/**
	 * The dimensions a variant's file actually has.
	 *
	 * `processVariant()` used to return the requested width and height, which
	 * are a restatement of the request rather than a description of the file.
	 * Three of the encoder's branches do not produce them: a scale-only variant
	 * leaves the other axis at 0, a non-cropping style with both axes set lets
	 * the last one win, and `smart-crop` skips the crop entirely when the source
	 * is smaller than the target. Consumers read these values as the file's own
	 * — `<img width height>`, aspect-ratio boxes, anything checking it got what
	 * it asked for — and `height="0"` is exactly the attribute that exists to
	 * stop layout shift.
	 *
	 * Derived, not measured. The source dimensions are already in the image
	 * array, so this costs no file read; every rule below was checked against
	 * the real encoder before it was written here.
	 *
	 * What is promised, and what is not. **A requested axis is exact** — ask for
	 * 1200 wide and the file is 1200 wide, verified across every source and
	 * target measured. **A derived axis is an estimate.** Spatie's GD and
	 * Imagick drivers do not merely round differently, they implement the step
	 * differently: GD's `width()` delegates to a bounding-box resize, so a
	 * 1000x999 source asked for 500 wide comes out 500x499 there and 500x500
	 * under Imagick. A single step is within a pixel; the two-axis
	 * non-cropping path applies two steps and the second scales the first's
	 * disagreement, so a 500x5000 request off that source came out 10px wide of
	 * this estimate under GD.
	 *
	 * Modelling both drivers would mean tracking two implementations that are
	 * free to change. An estimate that is right to a pixel in the shapes
	 * templates actually use beats the alternative it replaces, which was a
	 * literal zero.
	 *
	 * A source of unknown size yields 0 for anything that would have to be
	 * derived from it. Guessing would be worse: a consumer can test for zero,
	 * but cannot tell a made-up number from a measured one.
	 *
	 * @param array<string, mixed> $variant       Normalized variant.
	 * @param int                  $source_width  Source width, 0 when unknown.
	 * @param int                  $source_height Source height, 0 when unknown.
	 * @return array{0: int, 1: int} Width and height of the written file.
	 */
	public static function producedDimensions( array $variant, int $source_width, int $source_height ): array {
		$width = (int) ( $variant['width'] ?? 0 );
		$height = (int) ( $variant['height'] ?? 0 );
		$style = (string) ( $variant['image_style'] ?? 'center' );
		$has_source = $source_width > 0 && $source_height > 0;

		if ( $width > 0 && $height > 0 ) {
			// smart-crop skips the crop when neither axis exceeds the source,
			// re-encoding it at its own size instead of upscaling. Its own test
			// is `>` on either axis, not both. It reads those dimensions off the
			// file with GD while this reads them from the image array, so stale
			// metadata picks the wrong branch here — the one case in this method
			// that trusts the caller rather than the encoder.
			if ( 'smart-crop' === $style && $has_source && $source_width <= $width && $source_height <= $height ) {
				return [ $source_width, $source_height ];
			}

			if ( in_array( $style, [ 'smart-crop', 'crop', 'center', 'top', 'bottom', 'left', 'right' ], true ) ) {
				return [ $width, $height ];
			}
		}

		if ( ! $has_source ) {
			// Nothing can be derived, so nothing is invented. Only an exact crop
			// gets an answer without a source size, and it returned above.
			return [ $width, $height ];
		}

		// The plain-resize branch applies width and then height as two separate
		// operations, and the second computes its ratio from the result of the
		// first — not from the source. Modelling it as one calculation off the
		// source ratio is wrong by a pixel often enough to matter: a 1000x999
		// source asked for 500x500 really produces 500x500, while the one-step
		// arithmetic says 501.
		$current_width = $source_width;
		$current_height = $source_height;

		if ( $width > 0 ) {
			[ $current_width, $current_height ] = self::scaleToWidth( $width, $current_width, $current_height );
		}

		if ( $height > 0 ) {
			[ $current_width, $current_height ] = self::scaleToHeight( $height, $current_width, $current_height );
		}

		return [ $current_width, $current_height ];
	}

	/**
	 * One `width()` step: the encoder's own arithmetic, including its floor of 1.
	 *
	 * @param int $target Requested width.
	 * @param int $width  Current width.
	 * @param int $height Current height.
	 * @return array{0: int, 1: int}
	 */
	private static function scaleToWidth( int $target, int $width, int $height ): array {
		if ( $width <= 0 || $height <= 0 ) {
			return [ $target, 0 ];
		}

		return [ $target, max( 1, (int) round( $target * $height / $width ) ) ];
	}

	/**
	 * One `height()` step. Mirror of `scaleToWidth()`.
	 *
	 * @param int $target Requested height.
	 * @param int $width  Current width.
	 * @param int $height Current height.
	 * @return array{0: int, 1: int}
	 */
	private static function scaleToHeight( int $target, int $width, int $height ): array {
		if ( $width <= 0 || $height <= 0 ) {
			return [ 0, $target ];
		}

		return [ max( 1, (int) round( $target * $width / $height ) ), $target ];
	}

	/**
	 * Whether the encoder cuts this variant to exactly its width and height.
	 *
	 * @param array<string, mixed> $variant Normalized variant.
	 */
	private static function isExactCrop( array $variant ): bool {
		return $variant['width'] > 0 && $variant['height'] > 0
			&& in_array( $variant['image_style'], [ 'crop', 'center', 'top', 'bottom', 'left', 'right' ], true );
	}

	/**
	 * The largest factor of a variant's size that does not enlarge the source.
	 *
	 * Without a crop the height step runs last and decides the size, so a width
	 * beside it is no limit.
	 *
	 * @param array<string, mixed> $variant       Normalized variant.
	 * @param int                  $source_width  Source width, above 0.
	 * @param int                  $source_height Source height, above 0.
	 * @return float `INF` for a variant with no size.
	 */
	private static function sourceLimit( array $variant, int $source_width, int $source_height ): float {
		$by_width  = $variant['width'] > 0 ? $source_width / $variant['width'] : INF;
		$by_height = $variant['height'] > 0 ? $source_height / $variant['height'] : INF;

		return $variant['height'] > 0 && ! self::isExactCrop( $variant ) ? $by_height : min( $by_width, $by_height );
	}

	/**
	 * A variant with its size multiplied. An axis of 0 stays free.
	 *
	 * @param array<string, mixed> $variant Normalized variant.
	 * @param float                $factor  Factor above 0.
	 * @return array<string, mixed> The variant, with the `cache_key` of the old size.
	 */
	private static function scaleVariant( array $variant, float $factor ): array {
		foreach ( [ 'width', 'height' ] as $axis ) {
			if ( $variant[ $axis ] > 0 ) {
				$variant[ $axis ] = max( 1, (int) round( $variant[ $axis ] * $factor ) );
			}
		}

		return $variant;
	}

	/**
	 * Stop a variant at the largest box of its aspect ratio inside the source.
	 *
	 * A variant that fits keeps its size and so its path. An unknown source size
	 * changes nothing. `smart-crop` with both axes stays, because it never scales.
	 *
	 * @param array<string, mixed> $variant       Normalized variant.
	 * @param int                  $source_width  Source width, 0 when unknown.
	 * @param int                  $source_height Source height, 0 when unknown.
	 * @return array<string, mixed>
	 */
	private function fitVariantInSource( array $variant, int $source_width, int $source_height ): array {
		if ( ! $this->skip_upscale || $source_width <= 0 || $source_height <= 0
			|| false === ( $variant['skip_upscale'] ?? null ) ) {
			return $variant;
		}
		if ( 'smart-crop' === $variant['image_style'] && $variant['width'] > 0 && $variant['height'] > 0 ) {
			return $variant;
		}

		$limit = self::sourceLimit( $variant, $source_width, $source_height );
		if ( $limit >= 1 ) {
			return $variant;
		}

		$variant = self::scaleVariant( $variant, $limit );
		$variant['cache_key'] = $this->variantDirname( $variant );

		return $variant;
	}

	/**
	 * The same cut at the other sizes of the `srcset` list.
	 *
	 * A size never exceeds the source: a factor above it stops at the largest
	 * box of the tuple's aspect ratio. An unknown source size gives no
	 * list: a file could be an upscale, and a template needs the size of the
	 * fallback for `sizes="auto"`. `smart-crop` gets no list, because it cuts a
	 * region without scaling, so each size shows a different picture.
	 *
	 * @param array<string, mixed> $variant       Normalized variant.
	 * @param int                  $source_width  Source width, 0 when unknown.
	 * @param int                  $source_height Source height, 0 when unknown.
	 * @param string               $segment       Source directory for the cache key, or ''.
	 * @return array<int, array<string, mixed>> Normalized variants without the tuple's own.
	 */
	private function srcsetVariants( array $variant, int $source_width, int $source_height, string $segment ): array {
		if ( $source_width <= 0 || $source_height <= 0 ) {
			return [];
		}
		if ( [] === $this->srcset_factors || 'smart-crop' === $variant['image_style'] || false === ( $variant['srcset'] ?? null ) ) {
			return [];
		}

		$limit = self::sourceLimit( $variant, $source_width, $source_height );

		$variants = [];
		$widths = [ self::producedDimensions( $variant, $source_width, $source_height )[0] ];
		foreach ( $this->srcset_factors as $factor ) {
			$factor = min( $factor, $limit );
			$size = self::scaleVariant( $variant, $factor );

			$produced = self::producedDimensions( $size, $source_width, $source_height )[0];
			// A width of 0 is unknown, and a `w` descriptor needs a known one.
			if ( $produced <= 0 || in_array( $produced, $widths, true ) ) {
				continue;
			}

			$widths[] = $produced;
			$size['cache_key'] = $this->variantDirname( $size ) . ( '' !== $segment ? '/' . $segment : '' );
			$variants[] = $size;
		}

		return $variants;
	}

	/**
	 * Add the `srcset` list to a variant entry.
	 *
	 * The list holds the entry's own file too, so a template prints it as it is.
	 * An entry with no additional file stays unchanged.
	 *
	 * @internal
	 *
	 * @param array<string, mixed>             $entry Entry of the tuple's own file.
	 * @param array<int, array<string, mixed>> $files Entries of the additional files.
	 * @return array<string, mixed>
	 */
	public static function withSrcset( array $entry, array $files ): array {
		if ( [] === $files ) {
			return $entry;
		}

		$list = array_map(
			static fn ( array $file ): array => [ 'src' => $file['src'], 'width' => $file['width'] ],
			[ $entry, ...$files ]
		);
		usort( $list, static fn ( array $a, array $b ): int => $a['width'] <=> $b['width'] );
		$entry['srcset'] = $list;

		return $entry;
	}

	/**
	 * Cache directory segment for a variant.
	 *
	 * Quality is absent from the key by default, which is a real defect:
	 * re-cutting the same dimensions at a new quality serves the previously
	 * generated file, so the setting appears to do nothing. Opting in via
	 * `timber_kit_resizer_quality_in_cache_key` adds it for every quality except
	 * 100, so paths at 100 never move. It stays opt-in because switching it on
	 * relocates every other variant: old files orphan, public URLs change.
	 *
	 * The format stays out — it is the file extension, so it already separates
	 * variants without a second copy of it here.
	 *
	 * The style is stripped to path-safe characters. Every style the pipeline
	 * recognises already consists of them, so recognised values are untouched;
	 * the strip exists because the value reaches `wp_mkdir_p()` and a caller
	 * could otherwise walk out of the cache directory with it.
	 *
	 * @param array<string, mixed> $variant Normalized variant.
	 * @return string Directory segment, e.g. `1200x630-center-q82`. `resize()` may
	 *                append the source's upload directory to the stored
	 *                `cache_key`, making that value a path rather than one name.
	 */
	private function variantDirname( array $variant ): string {
		$style = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $variant['image_style'] );
		$style = ( $style === '' || $style === null ) ? 'center' : $style;

		$dirname = $variant['width'] . 'x' . $variant['height'] . '-' . $style;

		// Quality 100 alone goes unsuffixed, a fixed rule rather than "the
		// default": the default moved from 100 to 80 in 1.53.0, and following
		// it would have moved every cached variant on sites with the key on.
		if ( $this->quality_in_cache_key && 100 !== (int) $variant['quality'] ) {
			$dirname .= '-q' . (int) $variant['quality'];
		}

		return $dirname;
	}

	/**
	 * Append the site-wide cache version to a derivative URL.
	 *
	 * @param string $url     Derivative URL.
	 * @param string $version Cache version; empty returns the URL unchanged.
	 */
	public static function appendCacheVersion( string $url, string $version ): string {
		if ( '' === $version ) {
			return $url;
		}
		return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . 'v=' . rawurlencode( $version );
	}

	/**
	 * Percent-encode each component of a relative path, keeping the separators.
	 *
	 * @param string $path Relative path.
	 * @return string
	 */
	private static function encodePathSegments( string $path ): string {
		return implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
	}

	/**
	 * Whether a decoded path component can be written verbatim.
	 *
	 * Refuses; never rewrites. Rewriting is what let two different sources
	 * share one derivative: `sanitize_file_name()` is filterable, so its
	 * output is neither stable across time nor unique across inputs, and a
	 * deployment that maps `_` to `-` collapses `usp_1.webp` and
	 * `usp-1.webp` onto one cached file. A component is dangerous only if it
	 * can leave the directory it is written into, so that is the whole test.
	 *
	 * @param string $component One already-decoded path component.
	 * @return bool
	 */
	private static function safePathComponent( string $component ): bool {
		return '' !== $component
			&& '.' !== $component
			&& '..' !== $component
			&& false === strpos( $component, '/' )
			&& false === strpos( $component, '\\' )
			&& false === strpos( $component, "\0" );
	}

	/**
	 * The source file's own directory, below the uploads root.
	 *
	 * Derived from the URL rather than the resolved filesystem path on purpose:
	 * `resize()` needs this value before it knows whether the file exists
	 * locally, because a missing source is handed to DevMediaProxy, which
	 * addresses the very same cache path on another host.
	 *
	 * Each component is used exactly as stored, the way the filename is. The
	 * segment is appended to a filesystem path, so a component that could
	 * escape it — empty, `.`, `..`, or carrying a separator or a NUL — voids
	 * the whole result rather than being repaired: a repaired component would
	 * point at a different directory than the one the upload is in.
	 *
	 * @param string $src     Source image URL.
	 * @param string $baseurl Uploads base URL.
	 * @return string The directory below the uploads root, or '' when unusable.
	 */
	private function sourcePathSegment( string $src, string $baseurl ): string {
		$src = (string) strtok( $src, '?' );
		$baseurl = rtrim( $baseurl, '/' );

		if ( $baseurl === '' || strpos( $src, $baseurl . '/' ) !== 0 ) {
			return '';
		}

		$relative = substr( $src, strlen( $baseurl ) + 1 );
		$dir = trim( str_replace( '\\', '/', dirname( $relative ) ), '/' );

		if ( $dir === '' || $dir === '.' ) {
			return '';
		}

		$parts = [];
		foreach ( explode( '/', $dir ) as $part ) {
			$decoded = rawurldecode( $part );

			// The component is used as stored, not as sanitize_file_name() would
			// spell it. It is appended to a filesystem path, so the only question
			// is whether it can escape that path -- see safePathComponent().
			if ( ! self::safePathComponent( $decoded ) ) {
				return '';
			}

			$parts[] = $decoded;
		}

		return implode( '/', $parts );
	}

	/**
	 * Process a single image variant
	 *
	 * @param array  $variant       Variant specification.
	 * @param string $source_path   Source file path.
	 * @param string $filename      Sanitized filename.
	 * @param array  $default_image Default image data for metadata.
	 * @return array|null Processed image data or null on failure.
	 */
	protected function processVariant( array $variant, string $source_path, string $filename, array $default_image ): ?array {
		$target_format = $variant['format'];
		$target_dirname = $variant['cache_key'];
		$target_dir = $this->image_cache_dir . '/' . $target_dirname;
		$target_path = $target_dir . '/' . $filename . '.' . $target_format;
		// Derive URL from the configured cache directory relative to WP_CONTENT_DIR
		$relative_cache_dir = $this->image_cache_dir;
		if ( defined( 'WP_CONTENT_DIR' ) && strpos( $relative_cache_dir, WP_CONTENT_DIR ) === 0 ) {
			$relative_cache_dir = substr( $relative_cache_dir, strlen( WP_CONTENT_DIR ) );
		}
		$relative_cache_dir = ltrim( (string) $relative_cache_dir, '/\\' );
		// Flag on, the filename is the source's own, so it can carry a space,
		// '#', '?' or '%' -- all legal on disk, all meaning something else in
		// a URL. content_url() concatenates without encoding, so encode per
		// segment (never the whole path: '/' must survive as a separator).
		//
		// Gated on the flag, not applied unconditionally. sanitize_file_name()
		// is filterable, so a flag-off site whose filter leaves a space or a
		// '+' in the name would see its URLs change bytes on a mere version
		// bump. Flag off has to stay byte-identical, and that includes the URL.
		$target_url = $this->source_path_in_cache_key
			? content_url(
				$relative_cache_dir . '/' . self::encodePathSegments( $target_dirname )
					. '/' . rawurlencode( $filename . '.' . $target_format )
			)
			: content_url( $relative_cache_dir . '/' . $target_dirname . '/' . $filename . '.' . $target_format );

		// Skip processing if target file already exists (unless force regenerate is enabled)
		if ( ! file_exists( $target_path ) || $this->force_regenerate ) {
			// Create target directory if it doesn't exist
			if ( ! file_exists( $target_dir ) ) {
				$result = wp_mkdir_p( $target_dir );
				if ( ! $result ) {
					error_log( sprintf( 'Resizer: failed to create directory "%s"', $target_dir ) );
					return null;
				}
			}
			if ( ! $this->encodeVariant( $variant, $source_path, $target_path ) ) {
				return null;
			}
		}

		// Derive MIME from target extension instead of accessing a protected property
		$filetype = wp_check_filetype( $target_path );
		$actual_mime = $filetype['type'] ?? 'image/' . $target_format;

		[ $produced_width, $produced_height ] = self::producedDimensions(
			$variant,
			(int) ( $default_image['width'] ?? 0 ),
			(int) ( $default_image['height'] ?? 0 )
		);

		return [
			'src' => self::appendCacheVersion( $target_url, $this->cache_version ),
			'type' => $actual_mime,
			'width' => $produced_width,
			'height' => $produced_height,
			'media' => ( ! empty( $variant['media'] ) ) ? '(min-width: ' . $variant['media'] . 'px)' : '',
			'alt' => $default_image['alt'],
			'caption' => $default_image['caption'],
			'description' => $default_image['description'],
		];
	}

	/**
	 * Encode one variant from a source file to an exact target path.
	 *
	 * Private API of the package. It exists so `wp timber-kit
	 * regenerate-image-cache` re-encodes a derivative with the same code a
	 * render uses, aimed at a temp file beside that derivative. A render goes
	 * through {@see processVariant()}, which owns the cache path, the URL and
	 * the returned metadata. Do not call this from a theme.
	 *
	 * The caller creates the target directory. Every failure is caught and
	 * reported as false, because one unencodable image must not end a page
	 * render or a sweep.
	 *
	 * @internal
	 *
	 * @param array<string, mixed> $variant     Normalized variant: width, height, image_style, quality, format.
	 * @param string               $source_path Source file path.
	 * @param string               $target_path Exact file to write.
	 * @return bool Whether the file was written.
	 */
	public function encodeVariant( array $variant, string $source_path, string $target_path ): bool {
		$target_format = (string) $variant['format'];
		try {
			$imageGenerator = Image::load( $source_path );

			// Handle smart-crop using entropy analysis
			if ( $variant['image_style'] === 'smart-crop' && $variant['width'] > 0 && $variant['height'] > 0 ) {
				// Load source image with GD for entropy analysis
				$gdImage = imagecreatefromstring( file_get_contents( $source_path ) );
				if ( $gdImage === false ) {
					throw new \Exception( 'Failed to load image with GD' );
				}

				$imgWidth = imagesx( $gdImage );
				$imgHeight = imagesy( $gdImage );

				// Only apply smart crop if image is larger than target dimensions
				if ( $imgWidth > $variant['width'] || $imgHeight > $variant['height'] ) {
					// Create edge-detected image for entropy analysis
					$edgeImage = $this->createEdgeDetectedImage( $gdImage );

					// Use grid algorithm by default (better results)
					$cropRect = $this->getEntropyCropByGridding( $edgeImage, $variant['width'], $variant['height'] );

					// Apply crop using Imagick with calculated coordinates
					$imagick = new \Imagick( $source_path );
					// Preserve transparency for PNG/GIF sources
					if ( $imagick->getImageAlphaChannel() ) {
						$imagick->setImageAlphaChannel( \Imagick::ALPHACHANNEL_ACTIVATE );
					}
					$imagick->cropImage( $cropRect['width'], $cropRect['height'], $cropRect['x'], $cropRect['y'] );
					$imagick->setImageFormat( $target_format );
					self::applyImagickQuality( $imagick, $variant['quality'], $target_format );
					$imagick->writeImage( $target_path );
					$imagick->clear();
					$imagick->destroy();
				} else {
					// Image is smaller than target, just resize without cropping
					$imageGenerator->format( $target_format );
					$imageGenerator->quality( $variant['quality'] );
					$imageGenerator->save( $target_path );
				}
			}
			// Check if both dimensions are provided for standard cropping
			elseif ( in_array( $variant['image_style'], [ 'crop', 'center', 'top', 'bottom', 'left', 'right' ], true ) && $variant['width'] > 0 && $variant['height'] > 0 ) {
				$position = $this->mapCropPosition( $variant['image_style'] );

				if ( CropPosition::Center === $position ) {
					// Fit::Crop scales to cover and crops around the centre in one
					// step. Kept for the centre so its bytes stay what every site
					// already has in its cache.
					$imageGenerator->fit( Fit::Crop, $variant['width'], $variant['height'] );
				} else {
					// Fit::Crop cannot take an anchor: it crops around the centre
					// itself, and a positioned crop after it has nothing left to
					// cut. So scale to cover the target box (aspect kept, both
					// sides at least the target), then cut at the anchor.
					$source_width  = max( 1, $imageGenerator->getWidth() );
					$source_height = max( 1, $imageGenerator->getHeight() );
					$scale         = max( $variant['width'] / $source_width, $variant['height'] / $source_height );
					$imageGenerator->resize(
						max( (int) $variant['width'], (int) ceil( $source_width * $scale ) ),
						max( (int) $variant['height'], (int) ceil( $source_height * $scale ) )
					);
					$imageGenerator->crop( $variant['width'], $variant['height'], $position );
				}

				$imageGenerator->format( $target_format );
				$imageGenerator->quality( $variant['quality'] );

				$imageGenerator->save( $target_path );
			} else {
				// Resize while maintaining aspect ratio; it is possible to provide only one dimension
				if ( $variant['width'] !== 0 ) {
					$imageGenerator->width( $variant['width'] );
				}
				if ( $variant['height'] !== 0 ) {
					$imageGenerator->height( $variant['height'] );
				}

				$imageGenerator->format( $target_format );
				$imageGenerator->quality( $variant['quality'] );

				$imageGenerator->save( $target_path );
			}

			return true;
		} catch (\Throwable $e) {
			// Throwable, not Exception: the encoder raises a DivisionByZeroError
			// on some extreme targets (a 1x1 off a 777x333 source), and an
			// Error slipping past this catch takes the whole page down over
			// one image.
			error_log( sprintf( 'Resizer: failed to process "%s" to "%s": %s', $source_path, $target_path, $e->getMessage() ) );
			return false;
		}
	}

	/**
	 * Set the encoder quality on a raw Imagick wand, for the smart-crop path.
	 *
	 * ImageMagick keeps two quality settings. JPEG and WebP read the image
	 * one; AVIF and PNG read the wand one, and for PNG it is a compression
	 * level, where higher means smaller. Setting only the image value, as this
	 * path did, left AVIF at the coder default whatever was asked for. The
	 * Spatie paths get the same handling from spatie/image >= 3.9.6.
	 */
	private static function applyImagickQuality( \Imagick $image, int $quality, string $format ): void {
		$image->setImageCompressionQuality( $quality );
		$image->setCompressionQuality( 'png' === strtolower( $format ) ? 100 - $quality : $quality );
	}

	/**
	 * Map crop position from Timber format to Spatie CropPosition enum
	 *
	 * @param string $position Crop position string.
	 * @return CropPosition Mapped crop position enum.
	 */
	private function mapCropPosition( string $position ): CropPosition {
		return match ( strtolower( $position ) ) {
			'top' => CropPosition::Top,
			'bottom' => CropPosition::Bottom,
			'left' => CropPosition::Left,
			'right' => CropPosition::Right,
			'center', 'crop' => CropPosition::Center,
			default => CropPosition::Center,
		};
	}

	/**
	 * Calculate Shannon entropy for a rectangular slice of a GD image.
	 *
	 * Builds a 256-bucket grayscale histogram for the slice and computes
	 * H = -Σ(p × log₂(p)). Higher values indicate more visual detail.
	 *
	 * @param \GdImage $gdImage GD image object (expected grayscale/edge-detected).
	 * @param int      $x       Left offset of the slice in pixels.
	 * @param int      $y       Top offset of the slice in pixels.
	 * @param int      $width   Width of the slice in pixels.
	 * @param int      $height  Height of the slice in pixels.
	 * @return float Shannon entropy value (0–8); 0 when slice has no pixels.
	 */
	private function calculateSliceEntropy( $gdImage, int $x, int $y, int $width, int $height ): float {
		$histogram = array_fill( 0, 256, 0 );
		$total_pixels = 0;

		// Build histogram of pixel values
		for ( $py = $y; $py < $y + $height && $py < imagesy( $gdImage ); $py++ ) {
			for ( $px = $x; $px < $x + $width && $px < imagesx( $gdImage ); $px++ ) {
				$rgb = imagecolorat( $gdImage, $px, $py );
				$gray = ( $rgb >> 16 ) & 0xFF; // Extract red channel (grayscale image)
				$histogram[ $gray ]++;
				$total_pixels++;
			}
		}

		if ( $total_pixels === 0 ) {
			return 0.0;
		}

		// Calculate Shannon entropy: H = -Σ(p * log2(p))
		$entropy = 0.0;
		foreach ( $histogram as $count ) {
			if ( $count > 0 ) {
				$probability = $count / $total_pixels;
				$entropy -= $probability * log( $probability, 2 );
			}
		}

		return $entropy;
	}

	/**
	 * Create a greyscale, edge-detected copy of a GD image for entropy analysis.
	 *
	 * Copies the source image, converts it to greyscale, applies the built-in
	 * edge-detection filter, then boosts contrast. The returned image must be
	 * destroyed by the caller when no longer needed.
	 *
	 * @param \GdImage $gdImage Source GD image object.
	 * @return \GdImage New GD image object with edge detection applied.
	 */
	private function createEdgeDetectedImage( $gdImage ) {
		$width = imagesx( $gdImage );
		$height = imagesy( $gdImage );

		// Create a copy
		$edgeImage = imagecreatetruecolor( $width, $height );
		imagecopy( $edgeImage, $gdImage, 0, 0, 0, 0, $width, $height );

		// Convert to grayscale
		imagefilter( $edgeImage, IMG_FILTER_GRAYSCALE );

		// Apply edge detection
		imagefilter( $edgeImage, IMG_FILTER_EDGEDETECT );

		// Enhance contrast
		imagefilter( $edgeImage, IMG_FILTER_CONTRAST, -10 );

		return $edgeImage;
	}

	/**
	 * Find the optimal crop rectangle using a coarse-to-fine entropy slice algorithm.
	 *
	 * Independently optimises the X and Y offsets by scanning horizontal and
	 * vertical slices of the edge-detected image for maximum Shannon entropy,
	 * first with a coarse step and then refined to single-pixel precision.
	 *
	 * @param \GdImage $gdImage    Edge-detected GD image object.
	 * @param int      $cropWidth  Desired crop width in pixels.
	 * @param int      $cropHeight Desired crop height in pixels.
	 * @return array{x: int, y: int, width: int, height: int} Optimal crop rectangle.
	 */
	private function getEntropyCropBySlicing( $gdImage, int $cropWidth, int $cropHeight ): array {
		$imgWidth = imagesx( $gdImage );
		$imgHeight = imagesy( $gdImage );

		// Find optimal X position (horizontal slice)
		$bestX = 0;
		$maxEntropyX = 0;
		$stepSize = max( 1, (int) ( ( $imgWidth - $cropWidth ) / 10 ) ); // Coarse search

		for ( $x = 0; $x <= $imgWidth - $cropWidth; $x += $stepSize ) {
			$entropy = $this->calculateSliceEntropy( $gdImage, $x, 0, $cropWidth, $imgHeight );
			if ( $entropy > $maxEntropyX ) {
				$maxEntropyX = $entropy;
				$bestX = $x;
			}
		}

		// Fine-tune X position in 1px steps
		$searchStart = max( 0, $bestX - $stepSize );
		$searchEnd = min( $imgWidth - $cropWidth, $bestX + $stepSize );
		for ( $x = $searchStart; $x <= $searchEnd; $x++ ) {
			$entropy = $this->calculateSliceEntropy( $gdImage, $x, 0, $cropWidth, $imgHeight );
			if ( $entropy > $maxEntropyX ) {
				$maxEntropyX = $entropy;
				$bestX = $x;
			}
		}

		// Find optimal Y position (vertical slice)
		$bestY = 0;
		$maxEntropyY = 0;
		$stepSize = max( 1, (int) ( ( $imgHeight - $cropHeight ) / 10 ) );

		for ( $y = 0; $y <= $imgHeight - $cropHeight; $y += $stepSize ) {
			$entropy = $this->calculateSliceEntropy( $gdImage, $bestX, $y, $cropWidth, $cropHeight );
			if ( $entropy > $maxEntropyY ) {
				$maxEntropyY = $entropy;
				$bestY = $y;
			}
		}

		// Fine-tune Y position
		$searchStart = max( 0, $bestY - $stepSize );
		$searchEnd = min( $imgHeight - $cropHeight, $bestY + $stepSize );
		for ( $y = $searchStart; $y <= $searchEnd; $y++ ) {
			$entropy = $this->calculateSliceEntropy( $gdImage, $bestX, $y, $cropWidth, $cropHeight );
			if ( $entropy > $maxEntropyY ) {
				$maxEntropyY = $entropy;
				$bestY = $y;
			}
		}

		return [
			'x' => $bestX,
			'y' => $bestY,
			'width' => $cropWidth,
			'height' => $cropHeight,
		];
	}

	/**
	 * Find optimal subgrid with maximum entropy
	 *
	 * @param array $entropyGrid 2D array of entropy values.
	 * @param int   $gridRows    Number of grid rows.
	 * @param int   $gridCols    Number of grid columns.
	 * @param float $cellWidth   Width of each grid cell.
	 * @param float $cellHeight  Height of each grid cell.
	 * @param int   $cropWidth   Target crop width.
	 * @param int   $cropHeight  Target crop height.
	 * @param int   $subRows     Subgrid height in cells.
	 * @param int   $subCols     Subgrid width in cells.
	 * @return array Rectangle with keys: x, y, width, height.
	 */
	private function findOptimalSubgrid( array $entropyGrid, int $gridRows, int $gridCols, float $cellWidth, float $cellHeight, int $cropWidth, int $cropHeight, int $subRows, int $subCols ): array {
		$maxEntropy = 0;
		$bestRow = 0;
		$bestCol = 0;

		// Slide subgrid window across entropy grid
		for ( $row = 0; $row <= $gridRows - $subRows; $row++ ) {
			for ( $col = 0; $col <= $gridCols - $subCols; $col++ ) {
				$totalEntropy = 0;

				// Sum entropy in current subgrid
				for ( $r = $row; $r < $row + $subRows; $r++ ) {
					for ( $c = $col; $c < $col + $subCols; $c++ ) {
						$totalEntropy += $entropyGrid[ $r ][ $c ] ?? 0;
					}
				}

				if ( $totalEntropy > $maxEntropy ) {
					$maxEntropy = $totalEntropy;
					$bestRow = $row;
					$bestCol = $col;
				}
			}
		}

		// Calculate center of best subgrid
		$subgridCenterX = ( $bestCol + $subCols / 2 ) * $cellWidth;
		$subgridCenterY = ( $bestRow + $subRows / 2 ) * $cellHeight;

		// Center crop on subgrid center
		$cropX = (int) max( 0, $subgridCenterX - $cropWidth / 2 );
		$cropY = (int) max( 0, $subgridCenterY - $cropHeight / 2 );

		return [
			'x' => $cropX,
			'y' => $cropY,
			'width' => $cropWidth,
			'height' => $cropHeight,
		];
	}

	/**
	 * Find the optimal crop rectangle using a grid-based entropy algorithm.
	 *
	 * Divides the image into a regular grid of cells, computes Shannon entropy
	 * for each cell, then slides a subgrid window across the entropy grid to
	 * find the region with the highest cumulative entropy. The final crop is
	 * centred on that subgrid. This generally produces better results than
	 * the slice algorithm for complex images.
	 *
	 * @param \GdImage $gdImage    Edge-detected GD image object.
	 * @param int      $cropWidth  Desired crop width in pixels.
	 * @param int      $cropHeight Desired crop height in pixels.
	 * @param int      $gridWidth  Width of each grid cell in pixels (default 16).
	 * @param int      $gridHeight Height of each grid cell in pixels (default 16).
	 * @param int      $subRows    Number of cell rows in the sliding subgrid window (default 3).
	 * @param int      $subCols    Number of cell columns in the sliding subgrid window (default 3).
	 * @return array{x: int, y: int, width: int, height: int} Optimal crop rectangle.
	 */
	private function getEntropyCropByGridding( $gdImage, int $cropWidth, int $cropHeight, int $gridWidth = 16, int $gridHeight = 16, int $subRows = 3, int $subCols = 3 ): array {
		$imgWidth = imagesx( $gdImage );
		$imgHeight = imagesy( $gdImage );

		// Calculate grid dimensions
		$gridCols = (int) ceil( $imgWidth / $gridWidth );
		$gridRows = (int) ceil( $imgHeight / $gridHeight );
		$cellWidth = $imgWidth / $gridCols;
		$cellHeight = $imgHeight / $gridRows;

		// Calculate entropy for each grid cell
		$entropyGrid = [];
		for ( $row = 0; $row < $gridRows; $row++ ) {
			$entropyGrid[ $row ] = [];
			for ( $col = 0; $col < $gridCols; $col++ ) {
				$x = (int) ( $col * $cellWidth );
				$y = (int) ( $row * $cellHeight );
				$w = (int) min( $cellWidth, $imgWidth - $x );
				$h = (int) min( $cellHeight, $imgHeight - $y );

				$entropyGrid[ $row ][ $col ] = $this->calculateSliceEntropy( $gdImage, $x, $y, $w, $h );
			}
		}

		// Find optimal subgrid
		return $this->findOptimalSubgrid( $entropyGrid, $gridRows, $gridCols, $cellWidth, $cellHeight, $cropWidth, $cropHeight, $subRows, $subCols );
	}

	/**
	 * Generate responsive image variants from a WordPress image array.
	 *
	 * Accepts the image array produced by Timber's `formatImage` helper (or a
	 * plain associative array with at least a `src` key) and a list of variant
	 * specifications, in either of two shapes, mixable in one call:
	 *
	 *   - positional — `[width, height, media_breakpoint, image_style, quality]`
	 *   - associative — `['width' => …, 'height' => …, 'media' => …,
	 *     'image_style' | 'crop' => …, 'quality' => …, 'format' => …,
	 *     'srcset' => false, 'skip_upscale' => false]`
	 *
	 * Missing values fall back to 0 / `'center'` / the configured default
	 * quality / the request-wide output format.
	 *
	 * `format` is reachable only through the associative shape. Set it when a
	 * consumer needs a specific encoding rather than the project's default:
	 * link-preview scrapers, for instance, read JPEG, PNG, GIF and WebP but not
	 * the AVIF written here by default, so an `og:image` cut wants
	 * `'format' => 'jpeg'`. An unrecognised format falls back to the
	 * request-wide one rather than throwing — one bad variant should not take
	 * down a page render.
	 *
	 * Returns an array where each entry has the keys `src`, `type`, `width`,
	 * `height`, `media`, `alt`, `caption`, and `description`. The last entry
	 * is always the unmodified original image as a fallback. With
	 * `timber_kit_resizer_srcset` set, a variant entry can also have `srcset`: a
	 * list of `src` and `width` for the same cut at several sizes, ascending.
	 * `'srcset' => false` on a variant opts out, and `'skip_upscale' => false`
	 * opts out of `timber_kit_resizer_skip_upscale`. Returns an empty array when `$variants` is empty or `$image` has no usable `src`.
	 *
	 * @param array|mixed $image    Timber/WordPress image data. When an indexed
	 *                              array is passed (multiple sizes), the last
	 *                              element is used as the source image.
	 * @param array       $variants List of variant specs, positional
	 *                              `[width, height, media, image_style, quality]`
	 *                              or associative (see above).
	 * @return array Processed image variants, each with src/type/width/height/media/alt/caption/description keys.
	 */
	public function resizer( $image, array $variants ): array {

		// Validate variants parameter
		if ( empty( $variants ) || ! is_array( $variants ) ) {
			return [];
		}

		// formatImage will return an array of images just use the last one as original for processing
		if ( is_array( $image ) && isset( $image[0] ) ) {
			$image = end( $image );
		}

		// if empty src, something is not working correctly, return empty array
		if ( ! isset( $image['src'] ) || empty( $image['src'] ) ) {
			return [];
		}

		$default_image = $this->prepareDefaultImage( $image );

		// Resolve the source MIME once and reuse it for both the allow-list gate
		// and the animated-source gate below.
		$source_mime = (string) ( wp_check_filetype( $default_image['src'] )['type'] ?? '' );

		// Validate source file is a backend-decodable image type.
		if ( ! $this->canDecode( $source_mime ) ) {
			return [ $default_image ];
		}

		// Normalize and sort variants
		$normalized_variants = array_map(
			fn ( array $variant ): array => $this->fitVariantInSource( $variant, (int) $default_image['width'], (int) $default_image['height'] ),
			$this->normalizeVariants( $variants )
		);

		$upload_dir = wp_upload_dir();
		$basedir = $upload_dir['basedir'];
		$baseurl = $upload_dir['baseurl'];

		// Flag off: the historical name -- extension stripped, then sanitized.
		// Byte-for-byte unchanged on purpose. Every existing cache on every
		// consumer is addressed by these names, so rewriting them would orphan
		// all of it.
		//
		// Flag on (ADR 0008): the source's own decoded basename, extension
		// included, used verbatim. Extension included because hero.jpg and
		// hero.png in one directory would otherwise collide on one derivative.
		// Verbatim because sanitize_file_name() is filterable, so it is neither
		// stable over time nor unique across inputs: a deployment that maps `_`
		// to `-` collapses usp_1.webp and usp-1.webp onto one cached file, and
		// one that gains such a filter after files exist re-points every future
		// lookup away from what is already on disk. The name is decoded first
		// because `src` is a URL while `_wp_attached_file` -- what the deleter
		// and the migrator read -- is not; without that the two sides name the
		// same source differently and never agree.
		$filename = $this->source_path_in_cache_key
			? rawurldecode( basename( (string) strtok( $default_image['src'], '?' ) ) )
			: sanitize_file_name( pathinfo( basename( $default_image['src'] ), PATHINFO_FILENAME ) );

		// A name that could escape its directory is not written under a
		// repaired spelling -- repairing is what this branch just stopped
		// doing. The source is served unresized instead, which is what an
		// undecodable source already does.
		if ( $this->source_path_in_cache_key && ! self::safePathComponent( $filename ) ) {
			return [ $default_image ];
		}

		// Get actual source file path by converting URL to filesystem path
		$source_path = str_replace( $baseurl, $basedir, $default_image['src'] );

		// Before the file_exists() branch on purpose: a missing source is served
		// by the missing-source filter (DevMediaProxy), which addresses this same
		// cache path on another host and therefore needs the same key.
		$segment = '';
		if ( $this->source_path_in_cache_key ) {
			$segment = $this->sourcePathSegment( $default_image['src'], $baseurl );
			if ( $segment !== '' ) {
				foreach ( $normalized_variants as $i => $variant ) {
					$normalized_variants[ $i ]['cache_key'] = $variant['cache_key'] . '/' . $segment;
				}
			}
		}

		foreach ( $normalized_variants as $i => $variant ) {
			$sizes = $this->srcsetVariants( $variant, (int) $default_image['width'], (int) $default_image['height'], $segment );
			if ( [] !== $sizes ) {
				$normalized_variants[ $i ]['srcset_variants'] = $sizes;
			}
		}

		if ( ! file_exists( $source_path ) ) {
			$images = apply_filters(
				'timber_kit_resizer_missing_source_variants',
				null,
				$normalized_variants,
				$filename,
				$default_image,
				[
					'uploads_base_url' => $baseurl,
					'uploads_base_dir' => $basedir,
					'target_format' => $this->target_format,
					'image_cache_dir' => $this->image_cache_dir,
					'cache_version' => $this->cache_version,
				]
			);
			if ( is_array( $images ) ) {
				$images[] = $default_image;
				return $images;
			}

			return [ $default_image ];
		}

		// Animated sources (animated AVIF / WebP / GIF) cannot survive the
		// single-frame re-encode pipeline — Spatie\Image and Imagick's singular
		// writeImage() both flatten to frame 0, silently dropping the animation.
		// Pass the original through untouched ($skip_animated, on by default) —
		// same contract as an unsupported type; cropping/scaling of an animated
		// source is then the consumer's CSS job. Set StarterBase::$resizer_skip_animated
		// false to restore the legacy (flattening) re-encode. $skip_animated is
		// checked first so the detection cost (Imagick probe / header read) is
		// skipped entirely when the legacy behaviour is selected.
		if ( $this->skip_animated
			&& $this->isAnimatableType( $source_mime )
			&& $this->isAnimated( $source_path ) ) {
			return [ $default_image ];
		}

		// Process each variant
		$images = [];
		foreach ( $normalized_variants as $variant ) {
			$processed = $this->processVariant( $variant, $source_path, $filename, $default_image );
			if ( $processed !== null ) {
				$files = [];
				foreach ( $variant['srcset_variants'] ?? [] as $size ) {
					$file = $this->processVariant( $size, $source_path, $filename, $default_image );
					if ( $file !== null ) {
						$files[] = $file;
					}
				}
				$images[] = self::withSrcset( $processed, $files );
			}
		}

		// Add fallback image
		$images[] = $default_image;

		return $images;
	}

	/**
	 * Classify a source image's aspect orientation.
	 *
	 * Returns one of three buckets based on the `width / height` ratio of the
	 * source image, with a tolerance band around 1:1 controlling the 'square'
	 * classification:
	 *
	 *   - `aspect > 1 + tolerance` → 'landscape'
	 *   - `aspect < 1 - tolerance` → 'portrait'
	 *   - within ± tolerance        → 'square'
	 *
	 * Missing or non-numeric width/height in the image metadata falls back to
	 * 'landscape' so legacy uploads (pre-ACF imports, SVG without intrinsic
	 * dimensions) preserve the kit's historical wide-crop default — components
	 * that adopt `resizerAspect()` don't silently shift their rendering for
	 * legacy assets.
	 *
	 * The source element is picked the same way `resizer()` picks its source:
	 * the LAST entry of a multi-image array (per `Helpers::formatImage`'s
	 * convention that the last item is the original / largest variant). This
	 * keeps classification aligned with what the cropping pipeline will
	 * actually operate on.
	 *
	 * WordPress filter:
	 *
	 *   - `timber_kit_resizer_aspect_tolerance` — float, default 0.1.
	 *     Tighten with `add_filter( 'timber_kit_resizer_aspect_tolerance', fn() => 0.05 );`
	 *     for design-sensitive components that shouldn't classify near-square
	 *     sources as 'square'.
	 *
	 * @param array|mixed $image Image data — array from Helpers::formatImage()
	 *                           (multiple variants, last is the original) or a
	 *                           single image dict.
	 * @return string One of 'landscape', 'portrait', 'square'.
	 */
	public static function classifyAspect( $image ): string {
		if ( ! is_array( $image ) || empty( $image ) ) {
			return 'landscape';
		}

		// Mirror resizer()'s source selection — the last entry of a multi-
		// variant array is the original. Falls through to treating the input
		// as a single image dict when there's no integer-indexed 0 key.
		$source = isset( $image[0] ) ? end( $image ) : $image;

		if ( ! is_array( $source ) ) {
			return 'landscape';
		}

		$width = (float) ( $source['width'] ?? 0 );
		$height = (float) ( $source['height'] ?? 0 );

		if ( $width <= 0 || $height <= 0 ) {
			return 'landscape';
		}

		$tolerance = (float) apply_filters( 'timber_kit_resizer_aspect_tolerance', self::DEFAULT_ASPECT_TOLERANCE );

		// Compare in dimension space instead of `abs($width/$height - 1.0) <= $tol`:
		// the division-based form trips IEEE-754 representation noise at the
		// inclusive boundary (1100×1000 → 1.1000...0001, which fails `<= 0.1`).
		// Algebraically equivalent for positive dimensions, boundary-stable here.
		if ( abs( $width - $height ) <= $tolerance * $height ) {
			return 'square';
		}

		return $width > $height ? 'landscape' : 'portrait';
	}

	/**
	 * Aspect-aware variant of `resizer()`.
	 *
	 * Classifies the source image's orientation (via `classifyAspect()`),
	 * picks the matching tuple set from `$orientations`, and delegates to
	 * `resizer()`. Callers pass three named tuple sets keyed by orientation;
	 * the Twig surface for this is the polymorphic `|resizer` filter
	 * (StarterBase detects an orientation-keyed map as the single argument
	 * and routes here):
	 *
	 * ```twig
	 * item.image|resizer({
	 *     landscape: [['960', '720', '1280', 'crop'], …],
	 *     portrait:  [['720', '960', '1280', 'crop'], …],
	 *     square:    [['800', '800', '1280', 'crop'], …],
	 * })
	 * ```
	 *
	 * When the classified bucket's tuples are missing, falls back to the
	 * 'landscape' tuples — same fallback policy as `classifyAspect()` itself.
	 * If 'landscape' is also missing (no usable tuple set at all), returns
	 * the image array unchanged so the caller still has something to render
	 * rather than crashing with an empty `<picture>`.
	 *
	 * Composes naturally with `merge_resizer()` for art-direction layers —
	 * each layer's source is classified independently:
	 *
	 * ```twig
	 * merge_resizer(
	 *     item.image|resizer({ landscape: […], portrait: […], square: […] }),
	 *     item.image_mobile|resizer({ landscape: […], portrait: […], square: […] }),
	 * )
	 * ```
	 *
	 * @param array|mixed $image        Image data (same shape as `resizer()`).
	 * @param array       $orientations Map keyed by 'landscape' / 'portrait' /
	 *                                   'square'. Each value is a list of
	 *                                   variant spec arrays (`[w, h, media,
	 *                                   image_style, quality]`) — the same
	 *                                   tuple shape `resizer()` consumes.
	 * @return array Processed image variants matching the source orientation,
	 *               or the original image array if no usable tuples were found.
	 */
	public function resizerAspect( $image, array $orientations ): array {
		$bucket = self::classifyAspect( $image );

		// Pick the matched bucket's tuples when present AND non-empty;
		// otherwise fall through to 'landscape'. `??` alone would treat
		// `portrait => []` as "set" and skip the fallback — the caller's
		// intent for an empty list is "I haven't filled this bucket yet",
		// same semantic as a missing key.
		$matched = $orientations[ $bucket ] ?? null;
		$tuples = ( is_array( $matched ) && ! empty( $matched ) ) ? $matched : ( $orientations['landscape'] ?? [] );

		if ( empty( $tuples ) || ! is_array( $tuples ) ) {
			return is_array( $image ) ? $image : [];
		}

		return $this->resizer( $image, $tuples );
	}

	/**
	 * Detects whether a `|resizer` variadic-args list is an orientation-keyed
	 * map (single arg, associative, carries at least one of `landscape` /
	 * `portrait` / `square`) rather than positional tuple variants.
	 *
	 * Extracted as a static helper so the dispatch decision in
	 * `StarterBase::timber_twig()`'s Twig filter callback stays one line and
	 * the predicate is independently testable without going through a Twig
	 * environment or constructing a `Resizer` instance (whose constructor
	 * pulls in WP filters / globals).
	 *
	 * Returns false on multi-arg or non-array inputs — both shapes a tuple
	 * call could plausibly take. Tuples have integer keys so the recognised
	 * orientation strings can't collide with a positional tuple's contents.
	 *
	 * @param array<int|string, mixed> $variants The variadic tail captured by the
	 *                                    Twig filter callback (i.e. the
	 *                                    arguments after the piped image). A
	 *                                    named Twig argument arrives under a
	 *                                    string key.
	 * @return bool True when the args should be dispatched to
	 *              `resizerAspect()`; false routes to `resizer()`.
	 */
	public static function isOrientationMap( array $variants ): bool {
		$first = $variants[0] ?? null;
		return count( $variants ) === 1
			&& is_array( $first )
			&& (
				array_key_exists( 'landscape', $first )
				|| array_key_exists( 'portrait', $first )
				|| array_key_exists( 'square', $first )
			);
	}
}
