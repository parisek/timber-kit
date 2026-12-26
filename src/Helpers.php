<?php

declare(strict_types=1);

/**
 * Helpers — Static utility methods for formatting ACF data for Twig templates.
 *
 * @package Parisek\TimberKit
 */

namespace Parisek\TimberKit;

use Twig\Markup;
use Timber\Term;
use Timber\Timber;
use Timber\ImageHelper;

/**
 * Collection of static helpers that normalise ACF field values into plain
 * arrays suitable for consumption in Twig templates.
 */
class Helpers {

	/**
	 * Version of the video codecs parser output stored in attachment meta.
	 * Version 1 (no prefix) knew AV1 in MP4 only. Version 2 adds H.264, HEVC and WebM.
	 */
	private const VIDEO_CODECS_CACHE_VERSION = 'v2';

	/**
	 * Pure-core shaping for a single ACF "array" return-format attachment.
	 *
	 * Extracted from {@see formatImage()}'s associative-array branch so it can
	 * be exercised in isolation by property tests. No WP/ACF calls, no global
	 * state. Returns null for degenerate input (null, empty array) instead of
	 * an empty dict, so callers can decide whether to skip the item.
	 *
	 * Missing keys yield null silently via null-coalescing; this fixes a real
	 * source of `Undefined index` notices the in-line array branch used to emit
	 * for malformed ACF arrays. Well-formed inputs are unaffected.
	 *
	 * @param array<string,mixed>|null $raw  ACF attachment array as returned by
	 *                                       `acf_get_attachment()` or stored in an
	 *                                       array-return-format ACF field.
	 * @return array{id:int|null,src:string|null,type:string|null,width:int|null,height:int|null,alt:string|null,caption:string|null,description:string|null}|null
	 */
	public static function formatImageFrom( ?array $raw ): ?array {
		if ( null === $raw || [] === $raw ) {
			return null;
		}
		// SVG width/height-1px guard preserved from the original array branch:
		// https://core.trac.wordpress.org/ticket/26256
		// Numeric guard + int cast normalises ACF's variable scalar types
		// (sometimes int, sometimes numeric-string) into the documented
		// `int|null` contract — and dodges PHP 8 string-to-number comparison
		// surprises on non-numeric values.
		$width  = ( isset( $raw['width'] )  && is_numeric( $raw['width'] )  && (int) $raw['width']  > 1 ) ? (int) $raw['width']  : null;
		$height = ( isset( $raw['height'] ) && is_numeric( $raw['height'] ) && (int) $raw['height'] > 1 ) ? (int) $raw['height'] : null;
		$id     = ( isset( $raw['ID'] )     && is_numeric( $raw['ID'] ) )                              ? (int) $raw['ID']     : null;

		// The guard above is right about the 1px value and has nothing to read for
		// SVG, because core measures none. Resolving from the file here is what
		// makes an <img> reserve its box without the site having run the sweep
		// first.
		//
		// This runs for every image on the page, so the cost matters: everything
		// that is not an SVG missing an axis returns on the first comparison,
		// having opened nothing. Measured at 0.095 us per non-SVG call — 0.014 ms
		// across a 150-image page — and pinned by
		// FormatImageFromTest::test_a_raster_image_never_reaches_the_filesystem,
		// which asserts `get_attached_file` is never called. Trust the test, not
		// the number; a measurement drifts and an assertion does not.
		$resolved = SvgDimensions::resolveSvg( $id, isset( $raw['mime_type'] ) ? (string) $raw['mime_type'] : null, $width, $height );
		$width    = $resolved['width'];
		$height   = $resolved['height'];

		return [
			'id'          => $id,
			'src'         => isset( $raw['url'] )         ? (string) $raw['url']         : null,
			'type'        => isset( $raw['mime_type'] )   ? (string) $raw['mime_type']   : null,
			'width'       => $width,
			'height'      => $height,
			'alt'         => isset( $raw['alt'] )         ? (string) $raw['alt']         : null,
			'caption'     => isset( $raw['caption'] )     ? (string) $raw['caption']     : null,
			'description' => isset( $raw['description'] ) ? (string) $raw['description'] : null,
		];
	}

	/**
	 * Normalise an ACF image field value into a flat array (or list of arrays).
	 *
	 * Accepts an image in any of the formats ACF may return: a Timber image
	 * object, an associative array, a numeric attachment ID, a URL string, or
	 * an indexed list of any of the above (e.g. a gallery field).  SVG
	 * dimensions that WordPress misreports as 1 px are coerced to null.
	 *
	 * @param object|array|int|string $image    Image value as returned by ACF.
	 * @param int|null                $post_id  Post ID the field belongs to (unused, kept for API parity).
	 * @param array|null              $field    ACF field definition array (unused, kept for API parity).
	 * @return array Indexed list of image data arrays. An empty array is
	 *               returned when the input cannot be resolved.
	 */
	public static function formatImage( $image, $post_id = null, $field = null ) {

		$data = [];

		// Gallery / multi-value field: recurse for each item and collect non-empty results.
		if ( is_countable( $image ) && ! Helpers::isAssoc( $image ) ) {
			$items = [];
			foreach ( $image as $item ) {
				$resolved = Helpers::formatImage( $item );
				if ( $resolved ) {
					$items[] = $resolved;
				}
			}
			return $items;
		}

		if ( is_object( $image ) ) {
			// Object branch (typically a Timber image): different property names
			// (`ID`, `src`, `post_mime_type`) so we shape it inline rather than
			// going through formatImageFrom().
			// fixed weird bug when image/svg+xml is sometimes width 1px / height 1px
			// https://core.trac.wordpress.org/ticket/26256
			$width  = ( ! empty( $image->width )  && $image->width  > 1 ) ? $image->width  : null;
			$height = ( ! empty( $image->height ) && $image->height > 1 ) ? $image->height : null;
			// Same resolution as the array branch above — see the note there.
			$resolved = SvgDimensions::resolveSvg(
				is_numeric( $image->ID ) ? (int) $image->ID : null,
				isset( $image->post_mime_type ) ? (string) $image->post_mime_type : null,
				null !== $width ? (int) $width : null,
				null !== $height ? (int) $height : null
			);
			$width    = $resolved['width'];
			$height   = $resolved['height'];
			$data[] = [
				'id'          => $image->ID,
				'src'         => $image->src,
				'type'        => $image->post_mime_type,
				'width'       => $width,
				'height'      => $height,
				'alt'         => $image->alt,
				'caption'     => $image->caption,
				'description' => $image->description,
			];
		} elseif ( is_array( $image ) ) {
			$item = self::formatImageFrom( $image );
			if ( null !== $item ) {
				$data[] = $item;
			}
		} elseif ( is_numeric( $image ) ) {
			$resolved = acf_get_attachment( $image );
			if ( $resolved ) {
				$item = self::formatImageFrom( $resolved );
				if ( null !== $item ) {
					$data[] = $item;
				}
			}
		} elseif ( filter_var( $image, FILTER_VALIDATE_URL ) ) {
			$attachment_id = attachment_url_to_postid( $image );
			$resolved      = acf_get_attachment( $attachment_id );
			if ( $resolved ) {
				$item = self::formatImageFrom( $resolved );
				if ( null !== $item ) {
					$data[] = $item;
				}
			}
		}

		return $data;
	}

	/**
	 * Normalise an ACF file field value into a flat array.
	 *
	 * Accepts a file in any format ACF may return: a Timber post object, an
	 * associative array, a numeric attachment ID, or a URL string.  For PDF
	 * attachments a `preview` key is populated with the result of
	 * {@see formatImage()} using the PDF's generated thumbnail.
	 *
	 * @param object|array|int|string $file     File value as returned by ACF.
	 * @param int|null                $post_id  Post ID the field belongs to (unused, kept for API parity).
	 * @param array|null              $field    ACF field definition array (unused, kept for API parity).
	 * @return array{id: int|null, src: string, type: string, subtype: string, filename: string, filesize: string, alt: string, caption: string, description: string, preview: array, codecs: string|null}|string
	 *               Associative file data array, or an empty string when the
	 *               file cannot be resolved.
	 */
	public static function formatFile( $file, $post_id = null, $field = null ) {
		$attachment = null;

		if ( is_object( $file ) ) {
			$attachment = [
				'ID' => $file->ID ?? null,
				'url' => $file->src ?? '',
				'mime_type' => $file->post_mime_type ?? '',
				'subtype' => $file->subtype ?? '',
				'filename' => $file->filename ?? '',
				'filesize' => $file->filesize ?? '',
				'alt' => $file->alt ?? '',
				'caption' => $file->caption ?? '',
				'description' => $file->description ?? '',
			];
		} elseif ( is_array( $file ) ) {
			$attachment = $file;
		} elseif ( is_numeric( $file ) ) {
			$attachment = acf_get_attachment( $file );
		} elseif ( is_string( $file ) && filter_var( $file, FILTER_VALIDATE_URL ) ) {
			$id = attachment_url_to_postid( $file );
			if ( $id ) {
				$attachment = acf_get_attachment( $id );
			}
		}

		if ( empty( $attachment ) || ! is_array( $attachment ) ) {
			return '';
		}

		$raw_size = $attachment['filesize'] ?? '';
		$filesize_formatted = is_numeric( $raw_size ) ? size_format( $raw_size ) : '';

		$preview = [];
		if ( ( $attachment['mime_type'] ?? '' ) === 'application/pdf' && ! empty( $attachment['ID'] ) ) {
			$image_src_data = wp_get_attachment_image_src( (int) $attachment['ID'], 'full', false );
			if ( $image_src_data ) {
				list( $img_src, $img_width, $img_height ) = $image_src_data;
				$preview = Helpers::formatImage( [
					'id' => null, // this image is not tracked in WP media library just as file metadata value
					'url' => $img_src,
					'mime_type' => 'image/jpeg',
					'width' => $img_width,
					'height' => $img_height,
					'alt' => $attachment['alt'] ?? '',
					'caption' => $attachment['caption'] ?? '',
					'description' => $attachment['description'] ?? '',
				] );
			}
		}

		return [
			'id' => $attachment['ID'] ?? null,
			'src' => $attachment['url'] ?? '',
			'type' => $attachment['mime_type'] ?? '',
			'subtype' => $attachment['subtype'] ?? '',
			'filename' => $attachment['filename'] ?? '',
			'filesize' => $filesize_formatted,
			'alt' => $attachment['alt'] ?? '',
			'caption' => $attachment['caption'] ?? '',
			'description' => $attachment['description'] ?? '',
			'preview' => $preview, // empty array if not a PDF or no preview
			'codecs' => ( ! empty( $attachment['ID'] ) && str_starts_with( (string) ( $attachment['mime_type'] ?? '' ), 'video/' ) ) ? self::videoCodecs( (int) $attachment['ID'] ) : null,
		];
	}

	/**
	 * Normalise an ACF video (file) field value into a single flat array.
	 *
	 * Delegates to {@see formatImage()} (video attachments share the same
	 * structure) and unwraps the outer indexed list so the caller receives a
	 * single associative array instead of a list.
	 *
	 * @param object|array|int|string $file     Video value as returned by ACF.
	 * @param int|null                $post_id  Post ID the field belongs to (unused, kept for API parity).
	 * @param array|null              $field    ACF field definition array (unused, kept for API parity).
	 * @return array{id: int|null, src: string, type: string, width: int|null, height: int|null, alt: string, caption: string, description: string, codecs: string|null}|false|null
	 *               Single video data array, false if the list was empty, or
	 *               null when the input is not countable.
	 */
	public static function formatVideo( $file, $post_id = null, $field = null ) {
		// use formatImage for simplicity as video has similar structure
		$video = self::formatImage( $file, $post_id, $field );
		// disable nested array
		$video = is_countable( $video ) ? reset( $video ) : null;
		if ( is_array( $video ) && [] !== $video ) {
			$video['codecs'] = ( ! empty( $video['id'] ) && str_starts_with( (string) ( $video['type'] ?? '' ), 'video/' ) ) ? self::videoCodecs( (int) $video['id'] ) : null;
		}
		return $video;
	}

	/**
	 * Resolve a video attachment's bare RFC 6381 codecs string.
	 *
	 * Returns e.g. `av01.0.01M.08`, `avc1.64001F`, `hvc1.1.6.L93.B0`,
	 * `vp09.00.10.08`, `vp9` or `vp8`. The value comes from the file itself
	 * (see {@see VideoCodecs::codecsString()}). The method returns null when
	 * no exact value applies: another codec, or an unreadable or malformed
	 * file. Deliberately separate from the mime type: the mime stays a plain
	 * comparable value and the codecs value stays independently inspectable;
	 * templates compose the attribute themselves —
	 * `type='video/mp4; codecs="…"'`, single-quoted because the composed
	 * value embeds double quotes.
	 *
	 * The computed value is cached in attachment meta on first use. The stored
	 * value carries a parser version prefix (`v2:`) and uses `none` for a
	 * negative result, for example `v2:none`. An entry without the current
	 * prefix is stale, so the method parses the file again and overwrites it.
	 * That is how an entry written before the parser learned H.264, HEVC and
	 * WebM gets replaced, without a migration. Bump {@see self::VIDEO_CODECS_CACHE_VERSION}
	 * when the parser output changes. Replacing the underlying file does not
	 * invalidate the meta automatically, so callers must clear
	 * `_timber_kit_video_codecs` when regenerating attachments in place.
	 *
	 * @param int|array<string,mixed> $attachment Attachment ID or ACF file-field array.
	 */
	public static function videoCodecs( int|array $attachment ): ?string {
		$attachment_id = is_int( $attachment ) ? $attachment : ( isset( $attachment['ID'] ) && is_numeric( $attachment['ID'] ) ? (int) $attachment['ID'] : 0 );
		if ( $attachment_id <= 0 ) {
			return null;
		}

		$prefix = self::VIDEO_CODECS_CACHE_VERSION . ':';
		$cached = get_post_meta( $attachment_id, '_timber_kit_video_codecs', true );
		if ( is_string( $cached ) && str_starts_with( $cached, $prefix ) && strlen( $cached ) > strlen( $prefix ) ) {
			$value = substr( $cached, strlen( $prefix ) );
			return 'none' === $value ? null : $value;
		}

		// A missing or unreadable file says nothing about its codecs. Return null
		// without a write, so a later request can try again. Only a parsed file
		// earns the `none` sentinel.
		$path = get_attached_file( $attachment_id );
		if ( ! is_string( $path ) || ! is_readable( $path ) ) {
			return null;
		}

		$codecs = VideoCodecs::codecsString( $path );

		update_post_meta( $attachment_id, '_timber_kit_video_codecs', $prefix . ( $codecs ?? 'none' ) );

		return $codecs;
	}

	/**
	 * Normalise ordered ACF video variants into `<source>` dictionaries.
	 *
	 * `type` is the variant's plain mime (default `video/mp4`); `codecs` is
	 * the bare RFC 6381 string from {@see videoCodecs()} or null. Templates
	 * compose the attribute: `type='{{ type }}{% if codecs %}; codecs="{{ codecs }}"{% endif %}'`.
	 *
	 * @param array<int, array<string,mixed>|null|false> $variants Ordered ACF file arrays.
	 * @return array<int, array{src: string, type: string, codecs: string|null}>
	 */
	public static function formatVideoSources( array $variants ): array {
		$sources = [];

		foreach ( $variants as $variant ) {
			if ( empty( $variant ) || ! is_array( $variant ) || empty( $variant['url'] ) ) {
				continue;
			}

			$mime = isset( $variant['mime_type'] ) && '' !== (string) $variant['mime_type'] ? (string) $variant['mime_type'] : 'video/mp4';

			$sources[] = [
				'src' => (string) $variant['url'],
				'type' => $mime,
				'codecs' => self::videoCodecs( $variant ),
			];
		}

		return $sources;
	}

	/**
	 * Add an ordered video source cascade to a formatted repeater row.
	 *
	 * @param array<string,mixed> $row Formatted repeater row.
	 * @return array<string,mixed>
	 */
	private static function appendVideoSources( array $row ): array {
		if ( array_key_exists( 'sources', $row ) || empty( $row['video'] ) || ! is_array( $row['video'] ) || empty( $row['video']['src'] ) ) {
			return $row;
		}

		$sources = [];
		foreach ( [ 'video_preview_av1', 'video_preview', 'video' ] as $key ) {
			if ( empty( $row[ $key ] ) || ! is_array( $row[ $key ] ) || empty( $row[ $key ]['src'] ) ) {
				continue;
			}

			$sources[] = [
				'src' => (string) $row[ $key ]['src'],
				'type' => isset( $row[ $key ]['type'] ) && '' !== (string) $row[ $key ]['type'] ? (string) $row[ $key ]['type'] : 'video/mp4',
				'codecs' => isset( $row[ $key ]['codecs'] ) && is_string( $row[ $key ]['codecs'] ) ? $row[ $key ]['codecs'] : null,
			];
		}

		if ( [] !== $sources ) {
			$row['sources'] = $sources;
		}

		return $row;
	}

	/**
	 * Normalise a list of Timber Term objects into a flat array structure.
	 *
	 * Each term is represented as an associative array. Children are resolved
	 * via `Timber::get_terms()` to honour any custom sort order (e.g. the
	 * Taxonomy Terms Order plugin) and recursively formatted.  Terms whose
	 * archive URL contains `?taxonomy=` (i.e. WordPress falls back to a query
	 * string) are given an empty `url`.
	 *
	 * @param iterable $terms List of Timber\Term objects.
	 * @return array<int, array{id: int, title: string|Markup, url: string, count: int, children: array}>
	 *               Indexed list of term data arrays. `count` is the term's
	 *               object count (from `WP_Term->count`). Each entry may also
	 *               contain nested `children` in the same format.
	 */
	public static function formatTerms( $terms ) {

		$items = [];

		if ( is_countable( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( $term instanceof Term ) {
					$link = ( strpos( $term->link(), '?taxonomy=' ) === FALSE ) ? $term->link() : '';
					// we need this approach to respect sorting of nested taxonomy terms
					// like when using plugin https://cs.wordpress.org/plugins/taxonomy-terms-order/
					$children = [];
					if ( $term->children ) {
						$children = Timber::get_terms( [
							'taxonomy' => $term->taxonomy,
							'child_of' => $term->ID
						] );
					}
					$items[] = [
						'id' => $term->ID,
						'title' => self::formatTitle( (string) $term->title ),
						'url' => $link,
						'count' => (int) $term->count,
						'children' => Helpers::formatTerms( $children ),
					];
				}
			}
		}

		return $items;
	}

	/**
	 * Resize an image into multiple variants and generate WebP alternatives.
	 *
	 * For each entry in `$variants` the image is resized via
	 * `ImageHelper::resize()` and, when the resized file exists on disk and
	 * the source is not already WebP, a WebP copy is generated via
	 * `ImageHelper::img_to_webp()`.  Variants are sorted descending by their
	 * `media` breakpoint value.  SVG images are returned as-is without any
	 * processing.  A fallback entry pointing to the original `src` is always
	 * appended last.
	 *
	 * @deprecated Use ImageHelper::resize() directly. Kept for backward compatibility only.
	 *
	 * @param array                    $image    Image data array with at least a `src` key, as
	 *                                           returned by {@see formatImage()}.  An indexed list
	 *                                           is also accepted; the last element is used.
	 * @param array<int, array{0: int|string, 1: int|string, 2: int|string, 3: string}> $variants
	 *                                           Each entry is a four-element indexed array:
	 *                                           `[width, height, min-width breakpoint in px, crop position]`.
	 *                                           Empty values default to 0 / `'crop'`.
	 * @return array<int, array{src: string, type: string, width: int, height: int, media?: string, alt?: string, caption?: string, description?: string}>
	 *               Indexed list of image variant arrays.  Each entry contains
	 *               at minimum `src`, `type`, `width`, `height`, and `media`.
	 *               The final fallback entry also carries `alt`, `caption`, and
	 *               `description`.  Returns an empty array when `$image` has no
	 *               valid `src`.
	 */
	public static function resizeImage( $image, $variants ) {

		$theme = wp_get_theme();
		$text_domain = $theme->get( 'TextDomain' );
		// `WP_Theme::get()` returns false for an unknown header. `strpos()` read
		// that false as an empty needle, which matches at offset 0, so '' keeps
		// the old result exactly.
		$theme_name = is_string( $text_domain ) ? $text_domain : '';

		$images = [];

		if ( is_countable( $image ) ) {
			$image = end( $image );
		}

		// if empty src something not working correctly return empty array
		if ( ! isset( $image['src'] ) || empty( $image['src'] ) ) {
			return $images;
		}

		$default_image = [
			'src' => $image['src'],
			'type' => isset( $image['type'] ) ? $image['type'] : '',
			'width' => isset( $image['width'] ) ? $image['width'] : '',
			'height' => isset( $image['height'] ) ? $image['height'] : '',
			'alt' => isset( $image['alt'] ) ? $image['alt'] : '',
			'caption' => isset( $image['caption'] ) ? $image['caption'] : '',
			'description' => isset( $image['description'] ) ? $image['description'] : '',
		];

		// if SVG return original image without processing
		if ( isset( $image['type'] ) && $image['type'] === 'image/svg+xml' ) {
			$images[] = $default_image;
			return $images;
		}

		foreach ( $variants as $key => $variant ) {
			$variants[ $key ] = [
				'width' => ( isset( $variant[0] ) && ! empty( $variant[0] ) ) ? intval( $variant[0] ) : 0,
				'height' => ( isset( $variant[1] ) && ! empty( $variant[1] ) ) ? intval( $variant[1] ) : 0,
				'media' => ( isset( $variant[2] ) && ! empty( $variant[2] ) ) ? intval( $variant[2] ) : 0,
				'crop' => ( isset( $variant[3] ) && ! empty( $variant[3] ) ) ? $variant[3] : 'crop',
			];
		}

		// sort array by media value
		usort( $variants, function ( $a, $b ) {
			return $b['media'] - $a['media'];
		} );

		foreach ( $variants as $variant ) {

			if ( ! in_array( $variant['crop'], [ 'center', 'top', 'bottom', 'left', 'right' ] ) ) {
				$variant['crop'] = 'center';
			}

			$resize_src_url = ImageHelper::resize( $default_image['src'], $variant['width'], $variant['height'], $variant['crop'] );
			if ( ! empty( $resize_src_url ) ) {
				// we need this approach as Timber does not support generate webp images from already resized images
				// https://github.com/timber/timber/issues/1978
				$upload_dir = wp_upload_dir();
				// Resolves issues with wrong relative URLs with WPML
				// Without this we cannot generate unique images from non default languages
				// https://github.com/timber/timber/issues/2117
				if ( strpos( $upload_dir['relative'], 'http' ) === 0 ) {
					$upload_dir['relative'] = str_replace( content_url(), '/wp-content', $upload_dir['relative'] );
				}
				// Check if image is in WordPress uploads folder
				// If not we could use images in theme folder
				if ( strpos( $default_image['src'], $upload_dir['relative'] ) === FALSE && strpos( $default_image['src'], $theme_name ) !== FALSE ) {
					$resize_src_path = get_template_directory() . str_replace( get_template_directory_uri(), '', $resize_src_url );
				} else {
					$location = str_replace( $upload_dir['relative'], '/wp-content/cache/image', $upload_dir['basedir'] );
					$resize_src_path = $location . '/' . basename( $resize_src_url );
				}

				if ( file_exists( $resize_src_path ) && $default_image['type'] !== 'image/webp' ) {
					$webp_src = ImageHelper::img_to_webp( $resize_src_path, 100 );
					if ( ! empty( $webp_src ) ) {
						$images[] = [
							'src' => $webp_src,
							'type' => 'image/webp',
							'width' => $variant['width'],
							'height' => $variant['height'],
							'media' => ( ! empty( $variant['media'] ) ) ? '(min-width: ' . $variant['media'] . 'px)' : '',
						];
					}
				}

				$images[] = [
					'src' => $resize_src_url,
					'type' => $default_image['type'],
					'width' => $variant['width'],
					'height' => $variant['height'],
					'media' => ( ! empty( $variant['media'] ) ) ? '(min-width: ' . $variant['media'] . 'px)' : '',
				];
			}
		}

		// add last as fallback image
		$images[] = $default_image;

		return $images;
	}

	/**
	 * Determine whether an array is associative (keyed) rather than indexed.
	 *
	 * Compares the array's keys against a zero-based integer sequence.  An
	 * empty array is considered indexed (returns false).
	 *
	 * @param array $array Array to test.
	 * @return bool True if the array has non-sequential or non-integer keys, false otherwise.
	 */
	public static function isAssoc( array $array ) {
		$keys = array_keys( $array );
		return array_keys( $keys ) !== $keys;
	}

	/**
	 * Normalise a Timber pagination object into a Bootstrap-compatible array.
	 *
	 * Extracts `current`, `total`, `pages`, `first`, `last`, `next`, and
	 * `previous` from the Timber pagination object.  The `first` and `last`
	 * entries are derived from the resolved page list and carry a `disabled`
	 * flag when the page is the currently active one.  `next` and `previous`
	 * are always present in the output and marked as disabled when no link is
	 * available.
	 *
	 * @param object $pagination Timber pagination object, typically from `$post->pagination()`.
	 * @return array{
	 *     current?: int,
	 *     total?: int,
	 *     pages?: array<int, array{url: string, title: string, current: bool}>,
	 *     first?: array{url: string, title: string, disabled: bool},
	 *     last?: array{url: string, title: string, disabled: bool},
	 *     next: array{url: string, title: string, disabled: bool},
	 *     previous: array{url: string, title: string, disabled: bool}
	 * }
	 */
	public static function pagination( object $pagination ) {
		$content = [];

		if ( isset( $pagination->current ) ) {
			$content['current'] = (int) $pagination->current;
		}
		if ( isset( $pagination->total ) ) {
			$content['total'] = (int) $pagination->total;
		}

		if ( isset( $pagination->pages ) && count( $pagination->pages ) ) {
			// Built in a local list and guarded: PHPStan 2.4 cannot prove that
			// a foreach over a countable object added an entry.
			$pages = [];
			foreach ( $pagination->pages as $page ) {
				$pages[] = [
					'url' => ( isset( $page['link'] ) ) ? $page['link'] : home_url( $_SERVER['REQUEST_URI'] ),
					'title' => $page['title'],
					'current' => $page['current'],
				];
			}
			if ( array() !== $pages ) {
				$content['pages'] = $pages;
				$first            = $pages[0];
				$content['first'] = [
					'url' => $first['url'],
					'title' => 'First',
					'disabled' => ( $first['title'] != $pagination->current ) ? false : true,
				];
				$last            = $pages[ count( $pages ) - 1 ];
				$content['last'] = [
					'url' => $last['url'],
					'title' => 'Last',
					'disabled' => ( $last['title'] != $pagination->current ) ? false : true,
				];
			}
		}

		if ( isset( $pagination->next ) ) {
			$content['next'] = [
				'url' => ( isset( $pagination->next['link'] ) ) ? $pagination->next['link'] : '',
				'title' => 'Next',
				'disabled' => ( isset( $pagination->next['link'] ) ) ? false : true,
			];
		} else {
			$content['next'] = [
				'url' => '',
				'title' => 'Next',
				'disabled' => true,
			];
		}

		if ( isset( $pagination->prev ) ) {
			$content['previous'] = [
				'url' => ( isset( $pagination->prev['link'] ) ) ? $pagination->prev['link'] : '',
				'title' => 'Previous',
				'disabled' => ( isset( $pagination->prev['link'] ) ) ? false : true,
			];
		} else {
			$content['previous'] = [
				'url' => '',
				'title' => 'Previous',
				'disabled' => true,
			];
		}

		return $content;
	}

	/**
	 * Sanitize HTML content coming from an editor.
	 *
	 * Removes TinyMCE artifacts such as bookmark spans and bogus line breaks.
	 * Security-sensitive tag and attribute filtering is intentionally left to
	 * `wp_kses()` with {@see getEditorAllowedHtml()}, rather than broad regex
	 * stripping that could corrupt visible editor content.
	 *
	 * @param mixed $value Raw editor value.
	 * @return mixed Sanitized editor value.
	 */
	public static function sanitizeEditorContent( $value ) {

		if ( ! is_string( $value ) ) {
			return $value;
		}

		$without_bookmarks = preg_replace( '/<span[^>]*data-mce-type=(["\'])bookmark\1[^>]*>[\s\S]*?<\/span>/iu', '', $value );
		if ( null !== $without_bookmarks ) {
			$value = $without_bookmarks;
		}
		$without_bogus_breaks = preg_replace( '/<br[^>]*data-mce-bogus=(["\'])1\1[^>]*>/iu', '', $value );
		if ( null !== $without_bogus_breaks ) {
			$value = $without_bogus_breaks;
		}

		return $value;
	}

	/**
	 * Get the allowed HTML map for editor content sanitized via wp_kses().
	 *
	 * Keeps common editorial markup and selected attributes such as `class`,
	 * while excluding inline styles and risky embedded content.
	 *
	 * A value is `true` (any value allowed) or a wp_kses constraint map such as
	 * `[ 'values' => [ … ] ]`, which narrows an attribute to an explicit set.
	 *
	 * @return array<string, array<string, bool|array<string, list<string>>>>
	 */
	public static function getEditorAllowedHtml() {
		return [
			'p' => [ 'class' => true ],
			'br' => [],
			'strong' => [ 'class' => true ],
			'b' => [ 'class' => true ],
			'em' => [ 'class' => true ],
			'i' => [ 'class' => true ],
			'u' => [ 'class' => true ],
			's' => [ 'class' => true ],
			'sub' => [ 'class' => true ],
			'sup' => [ 'class' => true ],
			'ul' => [ 'class' => true ],
			'ol' => [ 'class' => true ],
			'li' => [ 'class' => true ],
			'h1' => [ 'class' => true ],
			'h2' => [ 'class' => true ],
			'h3' => [ 'class' => true ],
			'h4' => [ 'class' => true ],
			'h5' => [ 'class' => true ],
			'h6' => [ 'class' => true ],
			'blockquote' => [ 'class' => true, 'cite' => true ],
			'hr' => [ 'class' => true ],
			'span' => [ 'class' => true ],
			// `target` and `aria-label` are presentational and assistive, not
			// scripting surfaces. `rel` was already here, which was the odd half of
			// a pair: the list permitted the mitigation for `target="_blank"` while
			// forbidding the attribute it mitigates. Browsers have implied
			// `rel="noopener"` on `target="_blank"` since 2021, so the historic
			// reverse-tabnabbing route is closed in the engine as well.
			//
			// `target` is restricted to the two values an editor has a reason to
			// write. `true` would have admitted `_top`, `_parent` and named
			// browsing contexts too — which, on a page embedded in an iframe, let a
			// link navigate the embedding document. That is wider than the case
			// this entry exists for, and wp_kses can express the narrower one.
			'a' => [
				'class' => true,
				'href' => true,
				'rel' => true,
				'title' => true,
				'target' => [ 'values' => [ '_blank', '_self' ] ],
				'aria-label' => true,
			],
			'img' => [ 'class' => true, 'src' => true, 'alt' => true, 'width' => true, 'height' => true, 'srcset' => true, 'sizes' => true, 'loading' => true ],
			'figure' => [ 'class' => true ],
			'figcaption' => [ 'class' => true ],
			'code' => [ 'class' => true ],
			'pre' => [ 'class' => true ],
		];
	}

	/**
	 * Check whether HTML content from an editor is visually empty.
	 *
	 * TinyMCE / ACF WYSIWYG may save invisible artifacts such as bookmark spans,
	 * bogus line breaks, non-breaking spaces, or zero-width characters. This
	 * helper removes those before performing an emptiness check.
	 *
	 * @param mixed $value Raw editor value.
	 * @param bool  $is_sanitized True when TinyMCE artifacts were already removed by the caller.
	 * @return bool True when the content is visually empty.
	 */
	public static function isEditorContentEmpty( $value, bool $is_sanitized = false ) {

		if ( ! is_string( $value ) ) {
			return empty( $value );
		}

		if ( ! $is_sanitized ) {
			$value = self::sanitizeEditorContent( $value );
		}

		if ( preg_match( '/<(img|hr|video|audio|svg|canvas)\b/i', $value ) ) {
			return false;
		}

		$plain = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $value ) : strip_tags( $value );
		$plain = html_entity_decode( $plain, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$stripped_plain = preg_replace( '/[\x{00A0}\x{00AD}\x{034F}\x{061C}\x{180E}\x{200B}-\x{200F}\x{2028}-\x{202E}\x{2060}\x{2066}-\x{2069}\x{FEFF}\s]+/u', '', $plain );
		if ( null !== $stripped_plain ) {
			$plain = $stripped_plain;
		}

		return $plain === '';
	}

	/**
	 * Check whether textarea-like content is visually empty without applying
	 * editor-specific artifact sanitization.
	 *
	 * This only treats whitespace, non-breaking spaces, `<br>` tags, and empty
	 * paragraph wrappers as empty. Arbitrary HTML/code examples remain intact.
	 *
	 * @param mixed $value Raw textarea value.
	 * @return bool True when the content is visually empty.
	 */
	public static function isTextareaContentEmpty( $value ) {

		if ( ! is_string( $value ) ) {
			return empty( $value );
		}

		$normalized = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$without_breaks = preg_replace( '/<br\s*\/?>/iu', '', $normalized );
		if ( null !== $without_breaks ) {
			$normalized = $without_breaks;
		}
		$without_empty_paragraphs = preg_replace( '/<p\b[^>]*>(?:[\x{00A0}\x{200B}-\x{200F}\x{FEFF}\s]|&nbsp;|&#160;|<br\s*\/?>)*<\/p>/iu', '', $normalized );
		if ( null !== $without_empty_paragraphs ) {
			$normalized = $without_empty_paragraphs;
		}
		$stripped_normalized = preg_replace( '/[\x{00A0}\x{200B}-\x{200F}\x{FEFF}\s]+/u', '', $normalized );
		if ( null !== $stripped_normalized ) {
			$normalized = $stripped_normalized;
		}

		return $normalized === '';
	}

	/**
	 * Retrieve and format all ACF fields attached to a post, term, or options page.
	 *
	 * Resolves the post ID from a WP_Post / Timber post object, a term object,
	 * a numeric ID, a string (options page key), or — when null is passed —
	 * from `get_queried_object_id()` (which also covers Gutenberg block
	 * contexts).  Each field value is passed through {@see fieldFormatter()}.
	 * Fields with an empty formatted value are omitted from the result.
	 *
	 * Resolution goes through `get_field_objects()`, which honours the field
	 * group's location rule. A group scoped to something the current request
	 * does not establish — a `nav_menu_item` rule under WP-CLI with another
	 * theme active, so no menu location is registered — surfaces no fields at
	 * all, and reads identically to "the data is not there". `get_field()` by
	 * name still resolves in that situation; prefer it when probing.
	 *
	 * `get_field_objects()` also skips a value whose `_<name>` key row is
	 * missing, while `get_field()` still finds it. Translations delivered by
	 * WPML's Advanced Translation Editor were measured in that state. Before a
	 * theme moves from `get_field()` to this method, run
	 * `wp timber-kit acf-key-rows` (and `--apply`); see
	 * {@see \Parisek\TimberKit\Acf\KeyRowPlan}.
	 *
	 * @param object|int|string|null $post       Post object, term object, numeric post ID,
	 *                                            options-page string key, or null to use the
	 *                                            current queried object.
	 * @param bool                   $is_preview True when rendering inside a Gutenberg block
	 *                                            preview. Suppresses shortcode execution for
	 *                                            certain form plugins, and keeps the raw
	 *                                            definition of an unfilled repeater /
	 *                                            flexible_content so a placeholder can render.
	 * @return array<string, mixed> Associative array keyed by ACF field name with formatted values.
	 */
	public static function formatFields( $post = null, $is_preview = false ) {

		$post_id = null;

		if ( is_object( $post ) && self::isTermObject( $post ) ) {
			// ACF addresses a taxonomy term as the string "term_<id>" —  never
			// a bare integer, which ACF reads as a post id, silently resolving
			// against whatever post happens to share that number. Detection
			// must run before the generic ->ID fallback below: Timber\Term
			// aliases ->ID to ->term_id, so a term would otherwise always hit
			// the ->ID branch first.
			$post_id = 'term_' . ( $post->term_id ?? $post->ID );
		} elseif ( is_object( $post ) && self::isUserObject( $post ) ) {
			// Same bug, same fix, for users: ACF addresses a user as
			// "user_<id>". Must also run before the ->ID fallback below —
			// Timber\User exposes ->ID just like a post.
			$post_id = 'user_' . $post->ID;
		} elseif ( is_object( $post ) && ! empty( $post->ID ) ) {
			$post_id = $post->ID;
		} elseif ( is_object( $post ) && ! empty( $post->term_id ) ) {
			$post_id = $post->term_id;
		} elseif ( is_numeric( $post ) ) {
			$post_id = $post;
		} elseif ( is_string( $post ) ) { // like page options values
			$post_id = $post;
		} else {
			// this will get also queried object id for gutenberg block
			// format like block_f85ccf81c4271662c50f0d92f2da2d1
			$post_id = get_queried_object_id();
		}

		// ACF's default screen detection for special post-id forms is
		// incomplete — `get_field_objects()` silently drops field groups that
		// the location matcher can't reach from the resolved screen. Two known
		// gaps:
		//
		// 1. `nav_menu_item` posts decode to `{type: post, id}`, dropping the
		//    `nav_menu_item` + `nav_menu` keys location rules need.
		// 2. Options-page string ids (`'option'`, `'options'`, custom keys)
		//    decode to `{type: option, id: 'option'}`, dropping the
		//    `options_page` key location rules need. ACF surfaces *some*
		//    matching groups via local-store walks but reliably drops others
		//    when multiple groups target the same options page.
		//
		// Build the right screen ourselves for each context so per-item /
		// per-options-page ACF groups surface through formatFields uniformly.
		if ( self::isNavMenuItemPostId( $post, $post_id ) ) {
			$fields = self::getFieldObjectsForNavMenuItem( (int) $post_id );
		} elseif ( self::isOptionsPostId( $post_id ) ) {
			$fields = self::getFieldObjectsForOptions( $post_id );
		} else {
			$fields = get_field_objects( $post_id );
		}

		// if we are inside gutenberg block we need to get real $post_id for formatters to work properly
		if ( str_starts_with( (string) $post_id, 'block_' ) ) {
			global $post;

			if ( isset( $post ) && isset( $post->ID ) ) {
				$post_id = $post->ID;
			}
		}

		$content = [];
		if ( ! empty( $fields ) ) {
			foreach ( $fields as $key => $field ) {
				$value = self::fieldFormatter( $field, $post_id, $is_preview );

				if ( self::isFormattedFieldPresent( $field, $value ) ) {
					$content[ $key ] = $value;
				}
			}
		}

		return $content;
	}

	/**
	 * The shortcode of a form post, for the form plugins the kit knows.
	 *
	 * @param \WP_Post $post The `post_object` field value.
	 * @return array{tag: string, shortcode: string}|null Null for any other post type.
	 */
	private static function formEmbed( \WP_Post $post ): ?array {
		if ( 'wpcf7_contact_form' === $post->post_type ) {
			return [
				'tag'       => 'contact-form-7',
				'shortcode' => '[contact-form-7 id="' . $post->ID . '" title=""]',
			];
		}

		if ( 'wpforms' === $post->post_type ) {
			return [
				'tag'       => 'wpforms',
				'shortcode' => '[wpforms id="' . $post->ID . '"]',
			];
		}

		return null;
	}

	/**
	 * Whether a form field may defer its render to the template (issue #92).
	 *
	 * Only WPForms defers. WPForms registers a form with its asset loader when
	 * it renders it, so a render on a page that never prints the form loads the
	 * plugin's styles there. Contact Form 7 enqueues its assets on
	 * `wp_enqueue_scripts` for every page (CF7 6.2 `includes/controller.php`),
	 * and its shortcode enqueues nothing, so a deferral buys it nothing. A
	 * deferred CF7 render would also read `get_the_ID()` for its hidden
	 * `_wpcf7_container_post` field at print time, inside whatever loop the
	 * template runs. Contact Form 7 therefore keeps the eager string.
	 *
	 * A {@see LazyFormEmbed} is an object, and an object is always true in PHP
	 * and Twig. The old string was false only when WPForms printed nothing:
	 * an unpublished form, empty form data, or form data that does not decode
	 * (WPForms 2.0 `src/Frontend/Frontend.php`, `output()`). Those cases keep
	 * the eager string, so `{% if content.form %}` stays false for them. An
	 * inactive plugin keeps it too: the shortcode is not registered, and
	 * `do_shortcode()` hands the literal back, as it always did.
	 *
	 * A form the plugin hides later prints something: a comment for a form
	 * with no fields, a wrapper when `wpforms_frontend_load` is false, a link
	 * paragraph on AMP. That was true before too.
	 *
	 * @param \WP_Post $post The form post.
	 * @param string   $tag  The shortcode tag.
	 */
	private static function isLazyFormEmbed( \WP_Post $post, string $tag ): bool {
		return 'wpforms' === $tag
			&& 'publish' === $post->post_status
			&& self::hasWpformsData( $post )
			&& shortcode_exists( $tag );
	}

	/**
	 * Whether a WPForms post carries form data WPForms can decode.
	 *
	 * WPForms stores the form as JSON in `post_content` and prints nothing when
	 * that is empty or does not decode to a non-empty value. This reads the
	 * post the kit already has and calls no plugin code.
	 *
	 * @param \WP_Post $post The form post.
	 */
	private static function hasWpformsData( \WP_Post $post ): bool {
		if ( '' === $post->post_content ) {
			return false;
		}

		$data = json_decode( $post->post_content, true );

		return is_array( $data ) && [] !== $data;
	}

	/**
	 * Whether a {@see fieldFormatter()} result should survive into the
	 * `formatFields()` output, or be dropped as "no such field".
	 *
	 * A plain `!empty( $value )` check (the pre-1.30 behaviour) conflates two
	 * different things whenever the formatted value is falsy: a field that
	 * genuinely carries a falsy value (a `true_false` switch left off, a
	 * `number` field set to `0`) and a field that simply is not there
	 * (missing definition, unfilled repeater outside preview). Both used to
	 * come out as an absent array key, so `isset()` / `??` on the
	 * `formatFields()` result could never tell an explicit "off" from
	 * "never set" — see CHANGELOG for the measured downstream fallout (a
	 * `true_false` default implemented via `array_key_exists()` rendered
	 * 280 blocks as if the switch were still on). `array_key_exists()` is
	 * not identical to the other two here: it sees an explicit `null`
	 * value as present, where `isset()` / `??` do not — but a genuinely
	 * absent key defeats all three alike, which is the case this fix
	 * targets.
	 *
	 * `false` is the only ambiguous case, and the ambiguity is **not**
	 * resolved by asking whether the source field carried a non-null
	 * `value` key — that key is present just as often for a field that is
	 * genuinely empty. ACF's own field-load layer uses literal `false` as
	 * an "empty" sentinel for a wide range of types with a `value` key
	 * still set to `false`: an empty `relationship`, `gallery`, `image`,
	 * `file`, `link`, or `date_picker`, a nullable `select` with nothing
	 * chosen, and (per {@see fieldFormatter()}'s own preview-only
	 * pass-through) an unfilled `repeater`/`flexible_content` outside
	 * preview. None of `fieldFormatter()`'s type branches rewrite `false`
	 * for any of those types, so a "carried a `value` key" test would keep
	 * every one of them — directly contradicting this very CHANGELOG entry,
	 * which promises an unfilled repeater stays absent.
	 *
	 * The disambiguation is by field **semantics**, not by key presence:
	 * `true_false` is the one ACF type whose stored value is *always*
	 * boolean — it has no third "empty" state distinct from `false`, so an
	 * unfilled `true_false` and an explicitly-off one are the same value by
	 * design, and treating that `false` as meaningful is exactly the
	 * intended fix. `select` / `checkbox` / `radio` are deliberately left
	 * out even though `false` is meaningless noise there too (ACF returns
	 * `false` for "nothing chosen") — for choice fields "nothing chosen" is
	 * not a distinguishable state consumers watch for the way an "off"
	 * switch is, and every other field type's `false` is unambiguously
	 * "empty", so it keeps being dropped.
	 *
	 * Every other falsy scalar (`0`, `0.0`, `"0"`) has no such ambiguity —
	 * `fieldFormatter()` never uses them as a sentinel for any type — so
	 * they are kept unconditionally regardless of field type. Empty
	 * string, empty array, and `null` keep being dropped, matching the
	 * pre-1.30 behaviour for those.
	 *
	 * @param mixed $field ACF field definition array as read from `$fields` in {@see formatFields()}.
	 * @param mixed $value Return value of {@see fieldFormatter()} for that field.
	 */
	private static function isFormattedFieldPresent( $field, $value ): bool {
		if ( $value === false ) {
			return is_array( $field )
				&& isset( $field['type'] )
				&& $field['type'] === 'true_false'
				&& array_key_exists( 'value', $field )
				&& $field['value'] !== null;
		}

		if ( is_scalar( $value ) ) {
			return $value !== '';
		}

		return ! empty( $value );
	}

	/**
	 * Whether an object passed to {@see formatFields()} represents a taxonomy
	 * term rather than a post.
	 *
	 * `Timber\Term` does not extend `WP_Term` in Timber 2 — it wraps one via
	 * `CoreEntity` — so an `instanceof \WP_Term` check alone misses it. Three
	 * complementary signals, checked cheapest-and-most-specific first:
	 *   1. `->object_type === 'term'` — the discriminator Timber entities
	 *      themselves expose (`Term`, `User`, `Post` all set it in their own
	 *      constructor). Preferred over duck-typing where available: it's an
	 *      explicit, single-property check that can't collide with a post's
	 *      shape, whereas `Timber\Post` also carries no `term_id` today but
	 *      isn't guaranteed to stay that way forever.
	 *   2. Explicit `WP_Term` instance check covers WordPress-shaped term
	 *      objects regardless of which extra properties they carry (a term
	 *      with a coincidental `post_type` meta wouldn't slip through a
	 *      duck-typed check).
	 *   3. Property-presence fallback (`term_id` without `post_type`) covers
	 *      term-like plain objects from `(object)` casts and third-party
	 *      shims that don't extend `WP_Term` and don't set `object_type`.
	 *
	 * @param object $post Original object input passed to {@see formatFields()}.
	 */
	private static function isTermObject( object $post ): bool {
		if ( isset( $post->object_type ) && $post->object_type === 'term' ) {
			return true;
		}
		if ( $post instanceof \WP_Term ) {
			return true;
		}
		return isset( $post->term_id ) && ! isset( $post->post_type );
	}

	/**
	 * Whether an object passed to {@see formatFields()} represents a user
	 * rather than a post.
	 *
	 * `Timber\User` exposes `->ID` exactly like `Timber\Post`, so — like
	 * {@see isTermObject()} — detection must happen before the generic
	 * `->ID` fallback resolves it as a post id. Two signals: the
	 * `->object_type === 'user'` discriminator Timber's own `User` class
	 * sets, and an explicit `WP_User` instance check for plain WordPress
	 * user objects.
	 *
	 * @param object $post Original object input passed to {@see formatFields()}.
	 */
	private static function isUserObject( object $post ): bool {
		if ( isset( $post->object_type ) && $post->object_type === 'user' ) {
			return true;
		}
		return $post instanceof \WP_User;
	}

	/**
	 * Whether the resolved post id refers to a `nav_menu_item` post.
	 *
	 * Detection prefers the in-memory object (avoids an extra DB hit) and
	 * falls back to `get_post_type()` when only a numeric id is available.
	 *
	 * @param mixed       $post     Original input passed to {@see formatFields()}.
	 * @param mixed       $post_id  Resolved post id.
	 */
	private static function isNavMenuItemPostId( $post, $post_id ): bool {
		// Term objects (`formatFields($category)`) must never enter the
		// menu-item path — otherwise a numeric `term_id` that happens to equal
		// an unrelated `nav_menu_item` post id would route the term through
		// the wrong resolver. {@see isTermObject()} is the same discriminator
		// the id-resolution branch above already uses, so this guard stays in
		// lockstep with which objects resolve to `term_<id>`.
		if ( is_object( $post ) ) {
			if ( self::isTermObject( $post ) ) {
				return false;
			}
			if ( isset( $post->post_type ) && $post->post_type === 'nav_menu_item' ) {
				return true;
			}
		}
		if ( is_numeric( $post_id ) && function_exists( 'get_post_type' ) ) {
			return get_post_type( (int) $post_id ) === 'nav_menu_item';
		}
		return false;
	}

	/**
	 * Resolve ACF field objects for a `nav_menu_item` post by building the
	 * location screen ACF needs (`nav_menu_item` + `nav_menu`) ourselves and
	 * delegating the walk to {@see getFieldObjectsByScreen()}.
	 *
	 * No fallback to `get_field_objects()`: once `isNavMenuItemPostId()` has
	 * identified the input as a menu item, the default resolver would hit
	 * the same upstream gap we're working around and is therefore skipped.
	 * `false`/`[]` from this helper means "no ACF groups registered for this
	 * menu item" — `formatFields()` then yields an empty field map without a
	 * second resolution pass.
	 *
	 * @param int $post_id Menu-item post id.
	 * @return array<string, array<string, mixed>>|false  False when ACF (or
	 *         `get_field`) isn't loaded or no field group matches the item.
	 */
	private static function getFieldObjectsForNavMenuItem( int $post_id ) {
		$menu_id = 0;
		if ( function_exists( 'wp_get_post_terms' ) ) {
			$menus = wp_get_post_terms( $post_id, 'nav_menu' );
			if ( is_array( $menus ) && ! empty( $menus ) && isset( $menus[0]->term_id ) ) {
				$menu_id = (int) $menus[0]->term_id;
			}
		}

		return self::getFieldObjectsByScreen(
			[
				'nav_menu_item' => $post_id,
				'nav_menu' => $menu_id,
			],
			$post_id
		);
	}

	/**
	 * Resolve ACF field objects for a `nav_menu` term.
	 *
	 * The term counterpart to {@see getFieldObjectsForNavMenuItem()}. Two
	 * details make the hand-built screen necessary rather than a plain
	 * `formatFields( $menu )` call:
	 *
	 *  1. ACF addresses a taxonomy term as the string `"term_<id>"`. The id
	 *     resolution inside `formatFields()` yields a bare integer, which ACF
	 *     reads as a *post* id — a menu would silently resolve against an
	 *     unrelated post.
	 *  2. Menu field groups are located by the `nav_menu` rule, which the
	 *     default screen detection does not reach from a bare id.
	 *
	 * @param int $term_id `nav_menu` term id.
	 * @return array<string, array<string, mixed>>|false False when ACF isn't
	 *         loaded or no field group targets this menu.
	 */
	private static function getFieldObjectsForNavMenu( int $term_id ) {
		return self::getFieldObjectsByScreen(
			[ 'nav_menu' => $term_id ],
			'term_' . $term_id
		);
	}

	/**
	 * Whether the resolved post id refers to an ACF options page.
	 *
	 * Reuses ACF's own `acf_decode_post_id()` to classify the string so any
	 * variant ACF recognises (`'option'`, `'options'`, custom post-id keys
	 * declared in `acf_add_options_page([...'post_id' => ...])`) is handled.
	 *
	 * @param mixed $post_id Resolved post id.
	 */
	private static function isOptionsPostId( $post_id ): bool {
		if ( ! is_string( $post_id ) || str_starts_with( $post_id, 'block_' ) ) {
			return false;
		}
		if ( ! function_exists( 'acf_decode_post_id' ) ) {
			return false;
		}
		$decoded = acf_decode_post_id( $post_id );
		return is_array( $decoded ) && ( $decoded['type'] ?? '' ) === 'option';
	}

	/**
	 * Resolve ACF field objects for the options page(s) that match the
	 * caller's post-id namespace.
	 *
	 * Iterates `acf_get_options_pages()`, filtering to pages whose registered
	 * `post_id` namespace matches the caller's `$post_id`. For each matching
	 * page we ask ACF for its field groups via an explicit `options_page`
	 * screen, walk each group's top-level fields and read their values
	 * through `get_field()` against the original `$post_id`. Returns a
	 * `name => field` map identical to `get_field_objects()`.
	 *
	 * Namespace matching: `acf_add_options_page(['post_id' => 'company_settings'])`
	 * stores its fields under `company_settings`, not under the default
	 * `option` namespace — so `formatFields('option')` must not surface them,
	 * and `formatFields('company_settings')` must not pick up unrelated
	 * default-namespace pages. Both sides are routed through
	 * `decodeOptionsNamespace()`, which canonicalizes the default-namespace
	 * `option` / `options` alias to a single id (`'options'`). ACF Pro's
	 * own `acf_decode_post_id()` does NOT collapse the alias on its own —
	 * see {@see decodeOptionsNamespace()} for details.
	 *
	 * Multiple pages sharing the same namespace are still unioned. Fields
	 * with the same `name` across same-namespace pages collide on
	 * last-writer-wins.
	 *
	 * No fallback to `get_field_objects()` for the same reason as
	 * `getFieldObjectsForNavMenuItem()`: the default resolver hits the
	 * same upstream gap and is skipped on purpose.
	 *
	 * @param string $post_id The string id originally passed to {@see formatFields()}.
	 * @return array<string, array<string, mixed>>|false  False when ACF (or
	 *         `get_field`) isn't loaded or no field group matches a
	 *         same-namespace options page.
	 */
	private static function getFieldObjectsForOptions( string $post_id ) {
		if ( ! function_exists( 'acf_get_options_pages' ) || ! function_exists( 'acf_decode_post_id' ) ) {
			return false;
		}

		$pages = acf_get_options_pages();
		if ( ! is_array( $pages ) || empty( $pages ) ) {
			return false;
		}

		$caller_namespace = self::decodeOptionsNamespace( $post_id );
		if ( $caller_namespace === null ) {
			return false;
		}

		$fields = [];
		foreach ( $pages as $page ) {
			$menu_slug = $page['menu_slug'] ?? null;
			if ( ! $menu_slug ) {
				continue;
			}
			$page_namespace = self::decodeOptionsNamespace( $page['post_id'] ?? 'options' );
			if ( $page_namespace !== $caller_namespace ) {
				continue;
			}
			$page_fields = self::getFieldObjectsByScreen(
				[ 'options_page' => $menu_slug ],
				$post_id
			);
			if ( is_array( $page_fields ) ) {
				$fields = array_merge( $fields, $page_fields );
			}
		}

		return $fields ?: false;
	}

	/**
	 * Canonical options-namespace id for a post-id string, or `null` if the
	 * string doesn't decode to an options namespace.
	 *
	 * Used to compare a caller's `$post_id` against each registered options
	 * page's `post_id` after collapsing the `option` / `options` alias to a
	 * single canonical id.
	 *
	 * ACF Pro's `acf_decode_post_id()` does NOT collapse the alias on its own:
	 * `acf_decode_post_id('option')` returns `id='option'` while
	 * `acf_decode_post_id('options')` returns `id='options'`. Both refer to
	 * the default options namespace, so the comparison must canonicalize them
	 * to the same string. Without this, `formatFields('option')` (singular)
	 * silently returns an empty array when the registered options page uses
	 * the ACF default `post_id` of `'options'` (plural) — which is every
	 * page registered without an explicit `post_id` argument.
	 *
	 * @param mixed $post_id Caller's `$post_id` argument or a page's
	 *                      `$page['post_id']` field.
	 * @return string|null
	 */
	private static function decodeOptionsNamespace( $post_id ): ?string {
		$decoded = acf_decode_post_id( (string) $post_id );
		if ( ! is_array( $decoded ) || ( $decoded['type'] ?? '' ) !== 'option' ) {
			return null;
		}
		$id = $decoded['id'] ?? null;
		if ( ! is_string( $id ) || $id === '' ) {
			return null;
		}
		// Collapse the 'option' / 'options' alias — both refer to the default
		// options namespace. ACF Pro's acf_decode_post_id() keeps them
		// separate; canonicalize to the plural form (the default `post_id`
		// that ACF uses for an options page registered without an explicit
		// `post_id`, so this matches what `acf_get_options_pages()` reports).
		if ( $id === 'option' ) {
			$id = 'options';
		}
		return $id;
	}

	/**
	 * Memoized `acf_get_field_groups()` answers, keyed by screen.
	 *
	 * ACF does not cache this call. Every invocation walks each registered field
	 * group and evaluates its location rules, so the cost is
	 * `groups x screens` — measured at 8-10 ms per call against 96 groups,
	 * whether or not the screen repeats.
	 *
	 * @var array<string, array<int, mixed>>
	 */
	private static array $field_groups_memo = [];

	/**
	 * Memoized `acf_get_fields()` answers, keyed by field group.
	 *
	 * ACF does not cache this either, and the answer is the same for every
	 * screen a group matches. `getFieldObjectsByScreen()` asks once per group
	 * **per screen**, so a 90-item menu asked 348 times for what turned out to
	 * be 21 distinct answers.
	 *
	 * Field definitions are configuration, not content: they come from the
	 * theme's JSON, they do not depend on the page being rendered, and nothing
	 * a visitor does changes them. That is why this needs no invalidation
	 * beyond the request it lives in.
	 *
	 * @var array<string, array<int, mixed>>
	 */
	private static array $group_fields_memo = [];

	/**
	 * Memoized answer of the `timber_kit_share_nav_menu_item_field_groups` filter.
	 *
	 * @var bool|null
	 */
	private static ?bool $share_nav_menu_item_groups = null;

	/**
	 * Drop the memoized field-group answers.
	 *
	 * A web request never needs this: the process ends before a field group can
	 * change. `StarterBase` wires it to `acf/update_field_group` for the admin
	 * save, and it is public for WP-CLI commands, persistent workers and tests,
	 * where one process registers groups and then reads them back.
	 *
	 * @return void
	 */
	public static function flushFieldGroups(): void {
		self::$field_groups_memo           = [];
		self::$group_fields_memo           = [];
		self::$share_nav_menu_item_groups  = null;
	}

	/**
	 * `acf_get_fields()` behind a per-group memo.
	 *
	 * @param array<string, mixed>|mixed $group Field group, as ACF returned it.
	 * @return array<int, mixed> The group's fields; empty when it has none.
	 */
	private static function fieldsForGroup( $group ): array {
		$key = self::groupFieldsMemoKey( $group );

		if ( null === $key ) {
			$fields = acf_get_fields( $group );

			return is_array( $fields ) ? $fields : [];
		}

		if ( ! array_key_exists( $key, self::$group_fields_memo ) ) {
			$fields = acf_get_fields( $group );
			self::$group_fields_memo[ $key ] = is_array( $fields ) ? $fields : [];
		}

		return self::$group_fields_memo[ $key ];
	}

	/**
	 * Cache key for one field group's fields.
	 *
	 * A group without a key or an id has no identity to memoize on, and gets
	 * asked every time rather than sharing an entry with the next such group.
	 *
	 * Carries the blog id and the language for the same reasons the screen memo
	 * does: groups are registered per site, and ACFML translates a field's
	 * label, instructions and choices.
	 *
	 * @param array<string, mixed>|mixed $group Field group.
	 * @return string|null
	 */
	private static function groupFieldsMemoKey( $group ): ?string {
		if ( ! is_array( $group ) ) {
			return null;
		}

		$identity = '';
		foreach ( [ 'key', 'ID', 'id' ] as $candidate ) {
			if ( isset( $group[ $candidate ] ) && is_scalar( $group[ $candidate ] ) ) {
				$identity = (string) $group[ $candidate ];
				break;
			}
		}

		if ( '' === $identity ) {
			return null;
		}

		$blog_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;

		return $blog_id . '|' . self::getLanguage() . '|' . $identity;
	}


	/**
	 * `acf_get_field_groups()` behind a per-screen memo.
	 *
	 * @param array<string, mixed> $screen Screen array passed to `acf_get_field_groups()`.
	 * @return array<int, mixed> Matching field groups; empty when none match.
	 */
	private static function fieldGroupsForScreen( array $screen ): array {
		$key = self::fieldGroupsMemoKey( $screen );
		if ( null === $key ) {
			$groups = acf_get_field_groups( $screen );
			return is_array( $groups ) ? $groups : [];
		}

		if ( ! array_key_exists( $key, self::$field_groups_memo ) ) {
			$groups = acf_get_field_groups( $screen );
			self::$field_groups_memo[ $key ] = is_array( $groups ) ? $groups : [];
		}

		return self::$field_groups_memo[ $key ];
	}

	/**
	 * Cache key for one screen.
	 *
	 * Carries the blog id and the language because field groups are registered
	 * per site and ACFML translates a group's own strings, so both change the
	 * correct answer for an unchanged screen.
	 *
	 * `nav_menu_item` is normalized to a presence marker.
	 * `ACF_Location_Nav_Menu_Item::match()` reads that key only to confirm it is
	 * set and then hands the whole decision to the `nav_menu` location type, so
	 * the item id cannot change which groups match — every item of one menu
	 * shares an answer. Without the normalization the memo would key on an id
	 * that never affects the result and never hit.
	 *
	 * @param array<string, mixed> $screen Screen array.
	 * @return string
	 */
	private static function fieldGroupsMemoKey( array $screen ): ?string {
		if ( isset( $screen['nav_menu_item'] ) && self::sharesNavMenuItemFieldGroups() ) {
			$screen['nav_menu_item'] = '*';
		}
		ksort( $screen );

		$encoded = wp_json_encode( $screen );
		if ( ! is_string( $encoded ) ) {
			// An unencodable screen has no usable identity. Casting `false` to a
			// string would collapse every such screen onto one key and hand the
			// first one's groups to all the others.
			return null;
		}

		$blog_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;

		return $blog_id . '|' . self::getLanguage() . '|' . $encoded;
	}

	/**
	 * Whether every item of one menu may share one field-group answer.
	 *
	 * **On by default, and it switches itself off where it would be wrong.**
	 *
	 * ACF's own `ACF_Location_Nav_Menu_Item::match()` reads `nav_menu_item` only
	 * to confirm the key is set and then matches on `nav_menu`, so the item id
	 * cannot change which groups match and asking once per item is wasted work.
	 * That holds for every location type ACF ships and for nobody else's by
	 * guarantee: `acf_register_location_type()` is public API, ACF hands the
	 * whole screen to every registered type, and a matcher that answers per item
	 * is a legitimate thing to write.
	 *
	 * So the default is not a bet — it is
	 * {@see navMenuItemSharingIsSafe()}, which checks that every registered
	 * location type is one ACF ships. A site that registers its own gets the
	 * per-item lookups back automatically, with nothing to configure.
	 *
	 * `timber_kit_share_nav_menu_item_field_groups` overrides the verdict in
	 * either direction — force it off while auditing, or force it on for a
	 * custom type that is known not to read the item id.
	 *
	 * @return bool
	 */
	private static function sharesNavMenuItemFieldGroups(): bool {
		if ( null === self::$share_nav_menu_item_groups ) {
			self::$share_nav_menu_item_groups = (bool) apply_filters(
				'timber_kit_share_nav_menu_item_field_groups',
				self::navMenuItemSharingIsSafe()
			);
		}

		return self::$share_nav_menu_item_groups;
	}

	/**
	 * Whether only ACF's own location types can see the screen.
	 *
	 * The one thing that makes sharing unsafe is a matcher that reads the item
	 * id, and the only way to add one is `acf_register_location_type()`. Every
	 * registered type whose class file sits inside `ACF_PATH` is ACF's own, and
	 * ACF's own were read: `nav_menu_item` is the only type that touches the
	 * key, and only through `isset()`.
	 *
	 * Anything it cannot verify counts as unsafe — a missing `ACF_PATH`, a class
	 * with no file (eval'd or from an extension), a type from anywhere else.
	 *
	 * Known limit: a callback on `acf/location/rule_match` or
	 * `acf/location/match_rule` also receives the screen and is not detectable
	 * this way. Writing menu-item-specific logic there instead of registering a
	 * location type is contrived, and the one common callback — ACFML's — reads
	 * `post_id`, `lang` and `page_parent`. A site that does it anyway turns the
	 * filter above off.
	 *
	 * @return bool
	 */
	private static function navMenuItemSharingIsSafe(): bool {
		if ( ! defined( 'ACF_PATH' ) || ! function_exists( 'acf_get_location_types' ) ) {
			return false;
		}

		$acf_path = (string) constant( 'ACF_PATH' );
		if ( '' === $acf_path ) {
			return false;
		}

		$types = acf_get_location_types();
		if ( ! is_array( $types ) || empty( $types ) ) {
			return false;
		}

		foreach ( $types as $type ) {
			if ( ! is_object( $type ) ) {
				return false;
			}

			try {
				$file = ( new \ReflectionClass( $type ) )->getFileName();
			} catch ( \ReflectionException $e ) {
				return false;
			}

			if ( ! is_string( $file ) || ! str_starts_with( $file, $acf_path ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Resolve ACF field objects for an explicit location-rule screen.
	 *
	 * Walks `acf_get_field_groups($screen)` → `acf_get_fields($group)` and
	 * reads each top-level field's value via `get_field($name, $value_post_id)`.
	 * Returns a `name => field` map identical to the shape `get_field_objects()`
	 * produces, so callers' downstream `fieldFormatter()` loop works
	 * unchanged.
	 *
	 * Shared by {@see getFieldObjectsForNavMenuItem()} and
	 * {@see getFieldObjectsForOptions()}: both contexts build their own screen
	 * (`nav_menu_item` + `nav_menu` vs. `options_page`) and delegate the walk
	 * here. The split keeps context detection / screen construction in the
	 * caller and the ACF group→field→value mechanics in one place.
	 *
	 * @param array      $screen        Screen array passed to `acf_get_field_groups()`.
	 * @param int|string $value_post_id Post id used for `get_field()` value reads.
	 * @return array<string, array<string, mixed>>|false  False when ACF isn't
	 *         loaded or no matching field group surfaces fields.
	 */
	private static function getFieldObjectsByScreen( array $screen, $value_post_id ) {
		if ( ! function_exists( 'acf_get_field_groups' )
			|| ! function_exists( 'acf_get_fields' )
			|| ! function_exists( 'get_field' )
		) {
			return false;
		}

		$groups = self::fieldGroupsForScreen( $screen );
		if ( empty( $groups ) ) {
			return false;
		}

		$fields = [];
		foreach ( $groups as $group ) {
			$group_fields = self::fieldsForGroup( $group );
			if ( [] === $group_fields ) {
				continue;
			}
			foreach ( $group_fields as $field ) {
				if ( empty( $field['name'] ) ) {
					continue;
				}
				$field['value'] = get_field( $field['name'], $value_post_id );
				$fields[ $field['name'] ] = $field;
			}
		}

		return $fields ?: false;
	}

	/**
	 * Format a single ACF field array into a template-ready value.
	 *
	 * Dispatches to type-specific formatting logic:
	 * - `link` → {@see formatLink()}
	 * - `wysiwyg` → TinyMCE artifact cleanup, visually-empty detection, shortcodes expanded
	 * - `textarea` → shortcodes expanded without editor-specific sanitization
	 * - `image` → {@see formatImage()}
	 * - `gallery` → each item formatted by type (image / file / video)
	 * - `file` → {@see formatFile()}
	 * - `post_object` → a WPForms form becomes a {@see LazyFormEmbed} that
	 *   renders when a template prints it; a Contact Form 7 form, or a WPForms
	 *   form that cannot render, is rendered here. During preview both return
	 *   the shortcode text.
	 * - `oembed` → iframe `src` attribute extracted
	 * - `repeater` / `group` → sub-fields recursively formatted
	 * - `flexible_content` → layout sub-fields recursively formatted
	 *
	 * After type-specific handling the `field_formatter_{type}` WordPress
	 * filter is applied, allowing custom overrides per field type.
	 *
	 * @param array|mixed  $field      ACF field definition array containing at minimum
	 *                                  `type` and `value` keys.
	 * @param int|string|null $post_id  Post ID used by nested formatters (may be a block ID string).
	 * @param bool         $is_preview True when rendering inside a Gutenberg block preview.
	 * @return mixed Formatted field value. Literal `false` is ambiguous by
	 *               design and carries two different meanings a caller must
	 *               tell apart before trusting it:
	 *               1. A "no such field" sentinel — not only when `$field`
	 *                  itself is empty, but also for a non-empty field
	 *                  definition whose `value` key is missing entirely, or
	 *                  present but `null` (except `repeater`/
	 *                  `flexible_content` during preview, which instead
	 *                  pass the definition through unchanged so a preview
	 *                  can read its `sub_fields`/`layouts`).
	 *               2. The legitimate formatted value of a present
	 *                  `true_false` field (an off switch, including one
	 *                  produced by a `field_formatter_true_false` filter
	 *                  override) — `false` by design there, not a sentinel
	 *                  at all.
	 *               This method does not disambiguate the two on its own —
	 *               see {@see isFormattedFieldPresent()}, which does, by
	 *               checking `$field['type'] === 'true_false'` against the
	 *               original field definition alongside the returned value.
	 */
	public static function fieldFormatter( $field, $post_id = null, $is_preview = false ) {

		// we need to allow post_id null when we are using it during preview block without saving
		if ( empty( $field ) ) {
			return FALSE;
		}

		if ( ! isset( $field['type'] ) ) {
			return $field;
		}

		// A surfaced ACF field object with no saved value (options-page group
		// present in the local store but never filled — `value` key missing
		// or null) must read as "empty", not leak the raw field-definition
		// array into templates — `{{ content.x|typography }}` fatals on
		// arrays. Mirrors the pre-1.8 behaviour where valueless option fields
		// simply never surfaced. Repeater/flexible keep their documented
		// null-value pass-through, but only under preview (see below).
		if ( ! array_key_exists( 'value', $field ) ) {
			return FALSE;
		}

		if ( ! isset( $field['value'] ) ) {
			// Only a block preview has a use for the definition: an unsaved block
			// needs `sub_fields` / `layouts` to render its placeholder. On an
			// ordinary read the same array masquerades as a populated list —
			// `x|length > 0` passes on the definition's own keys, so a template
			// opens its wrapper for rows that do not exist.
			if ( $is_preview && in_array( $field['type'], array( 'repeater', 'flexible_content' ), true ) ) {
				return $field;
			}

			return FALSE;
		}

		if ( $field['type'] === 'link' ) {

			$field['value'] = self::formatLink( $field['value'], $post_id, $field );

		} elseif ( $field['type'] === 'wysiwyg' ) {

			if ( ! is_string( $field['value'] ) ) {
				$field['value'] = self::emptyNonStringText( $field );
			} else {
				$field['value'] = self::sanitizeEditorContent( $field['value'] );

				if ( self::isEditorContentEmpty( $field['value'], true ) ) {
					$field['value'] = '';
				}

				$field['value'] = self::expandShortcodes( $field['value'] );
			}

		} elseif ( $field['type'] === 'textarea' ) {

			if ( ! is_string( $field['value'] ) ) {
				$field['value'] = self::emptyNonStringText( $field );
			} elseif ( self::isTextareaContentEmpty( $field['value'] ) ) {
				$field['value'] = '';
			} else {
				$field['value'] = self::expandShortcodes( $field['value'] );
			}

		} elseif ( $field['type'] === 'image' ) {

			$data = self::formatImage( $field['value'], $post_id, $field );
			if ( $data ) {
				$field['value'] = $data;
			}

		} elseif ( $field['type'] === 'gallery' ) {

			if ( is_countable( $field['value'] ) ) {
				foreach ( $field['value'] as &$item ) {
					if ( $item['type'] === 'image' ) {
						$data = self::formatImage( $item, $post_id, $field );
						if ( $data ) {
							$item = $data;
						}
					} else if ( $item['type'] === 'application' ) {
						$data = self::formatFile( $item, $post_id, $field );
						if ( $data ) {
							$item = $data;
						}
					} else if ( $item['type'] === 'video' ) {
						$data = self::formatVideo( $item, $post_id, $field );
						if ( $data ) {
							$item = $data;
						}
					}
				}
			}

		} elseif ( $field['type'] === 'file' ) {

			$data = self::formatFile( $field['value'], $post_id, $field );
			if ( $data ) {
				$field['value'] = $data;
			}

		} elseif ( $field['type'] === 'post_object' ) {

			if ( $field['value'] instanceof \WP_Post ) {
				$embed = self::formEmbed( $field['value'] );
				if ( null !== $embed ) {
					if ( $is_preview ) {
						// during preview we need to return only shortcode as preview is not working
						$field['value'] = $embed['shortcode'];
					} else {
						// A rendered form carries a nonce: whatever holds it is dynamic.
						++self::$dynamic_format_count;
						$field['value'] = self::isLazyFormEmbed( $field['value'], $embed['tag'] )
							? new LazyFormEmbed( $embed['shortcode'] )
							: do_shortcode( $embed['shortcode'] );
					}
				}
			}

		} elseif ( $field['type'] === 'oembed' ) {

			// parse iframe src only
			$field['value'] = preg_match( '/src="(.+?)"/', $field['value'], $matches ) ? $matches[1] : '';

		} elseif ( in_array( $field['type'], [ 'repeater', 'group' ] ) ) {

			// create array with sub_fields by name
			$sub_fields = [];
			if ( isset( $field['sub_fields'] ) && is_array( $field['sub_fields'] ) ) {
				foreach ( $field['sub_fields'] as $sub_field ) {
					$sub_fields[ $sub_field['name'] ] = $sub_field;
				}
			}

			// we need to combine sub field configuration to sub field value
			if ( is_countable( $field['value'] ) ) {
				foreach ( $field['value'] as $key => &$value ) {
					// group field could be associative array
					if ( is_countable( $field['value'] ) && ! Helpers::isAssoc( $field['value'] ) ) {
						foreach ( $value as $sub_key => &$sub_value ) {
							if ( isset( $sub_fields[ $sub_key ] ) ) {
								$sub_fields[ $sub_key ]['value'] = $sub_value;
								$sub_value = self::fieldFormatter( $sub_fields[ $sub_key ], $post_id, $is_preview );
							}
						}
						if ( 'repeater' === $field['type'] && is_array( $value ) ) {
							$value = self::appendVideoSources( $value );
						}
					} else {
						if ( isset( $sub_fields[ $key ] ) ) {
							$sub_fields[ $key ]['value'] = $value;
							$value = self::fieldFormatter( $sub_fields[ $key ], $post_id, $is_preview );
						}
					}
				}
			}

		} elseif ( in_array( $field['type'], [ 'flexible_content' ] ) ) {

			// create array with layouts and sub_fields by name
			$layouts = [];
			if ( isset( $field['layouts'] ) && is_array( $field['layouts'] ) ) {
				foreach ( $field['layouts'] as $layout ) {
					$sub_fields = [];
					if ( isset( $layout['sub_fields'] ) && is_array( $layout['sub_fields'] ) ) {
						foreach ( $layout['sub_fields'] as $sub_field ) {
							$sub_fields[ $sub_field['name'] ] = $sub_field;
						}
					}
					$layouts[ $layout['name'] ] = $sub_fields;
				}
			}

			// we need to combine layout field configuration to layout field value
			if ( is_countable( $field['value'] ) ) {
				foreach ( $field['value'] as $key => &$value ) {
					// group field could be associative array
					if ( is_countable( $value ) ) {
						foreach ( $value as $layout_key => &$layout_value ) {
							if ( isset( $layouts[ $value['acf_fc_layout'] ][ $layout_key ] ) ) {
								$layouts[ $value['acf_fc_layout'] ][ $layout_key ]['value'] = $layout_value;
								$layout_value = self::fieldFormatter( $layouts[ $value['acf_fc_layout'] ][ $layout_key ], $post_id, $is_preview );
							}
						}
					} else {
						if ( isset( $layouts[ $key ] ) ) {
							$layouts[ $key ]['value'] = $value;
							$value = self::fieldFormatter( $layouts[ $key ], $post_id, $is_preview );
						}
					}
				}
			}

		}

		// allow to alter formatter for specific field type
		$field = apply_filters( 'field_formatter_' . $field['type'], $field, $post_id );

		return $field['value'];
	}

	/** @var array<string, true> Field names already reported by {@see emptyNonStringText()}. */
	private static array $nonStringFieldNotices = [];

	/**
	 * Replace the non-string value of a `wysiwyg` or `textarea` field with an empty string.
	 *
	 * Both types hand the value to `do_shortcode()`, and core calls
	 * `str_contains()` on it. An array there is a TypeError and the page
	 * returns 500. ACF returns an array for a field written by name that it
	 * resolves in another field group. An empty string is what a field with
	 * no content already renders as.
	 *
	 * The cause stays visible: `_doing_it_wrong()` names the field once per
	 * request. Core prints that notice only under `WP_DEBUG`.
	 *
	 * @param array<string, mixed> $field ACF field definition with a non-string `value`.
	 */
	private static function emptyNonStringText( array $field ): string {
		$name = (string) ( $field['name'] ?? $field['_name'] ?? $field['key'] ?? '' );

		if ( ! isset( self::$nonStringFieldNotices[ $name ] ) ) {
			self::$nonStringFieldNotices[ $name ] = true;
			_doing_it_wrong(
				__METHOD__,
				sprintf(
					'The %1$s field "%2$s" holds a %3$s, not a string. It renders as an empty string. Check that the field name resolves to this field and not to a field in another field group.',
					(string) $field['type'],
					$name,
					get_debug_type( $field['value'] )
				),
				'1.69.1'
			);
		}

		return '';
	}

	/**
	 * Forget which fields {@see emptyNonStringText()} already reported.
	 *
	 * Tests call it between cases.
	 *
	 * @internal Not part of the public API. It can change or go away in any release.
	 */
	public static function flushNonStringFieldNotices(): void {
		self::$nonStringFieldNotices = [];
	}

	/** @var array<string, int> Memoized URL-to-post-id answers, keyed by "<blog>|<language>|<url>". */
	private static array $resolvedPostIds = [];

	/**
	 * Memoized link translations, keyed by "<blog>|<language>|<url>".
	 *
	 * A null entry is a real answer — "this URL resolves to no post" — and is
	 * cached like any other, so a miss is not re-resolved on every call.
	 *
	 * @var array<string, string|null>
	 */
	private static array $translatedLinkUrls = [];

	/** Inline tags a title may carry. None of them takes an attribute here. */
	private const TITLE_TAGS = [
		'strong' => [],
		'b' => [],
		'i' => [],
		'em' => [],
		'br' => [],
	];

	/** Whether Twig escapes what a template prints. Set by StarterBase. */
	private static bool $twigAutoescape = false;

	/**
	 * Tell the formatters whether Twig escapes what a template prints.
	 *
	 * @internal StarterBase calls it with `$twig_autoescape`.
	 */
	public static function setTwigAutoescape( bool $on ): void {
		self::$twigAutoescape = $on;
	}

	/**
	 * Whether Twig escapes what a template prints.
	 *
	 * @internal
	 */
	public static function twigAutoescape(): bool {
		return self::$twigAutoescape;
	}

	/**
	 * Prepare a title that WordPress already encoded for a template that escapes.
	 *
	 * `get_the_title()`, a menu item title and a term name hold `&amp;` or
	 * `&#8211;`, and some hold `<br>`. Twig would escape them again and print
	 * `&amp;amp;`. With `StarterBase::$twig_autoescape` on, such a title comes
	 * back as `Twig\Markup`: only the inline tags of a link title stay, and the
	 * quotes are encoded, so it is safe between tags and in a quoted attribute.
	 * A title without an entity or a tag stays a plain string, which Twig
	 * escapes. With the flag off the title comes back unchanged.
	 *
	 * Not `html_entity_decode()`: a template that prints with `|raw` would then
	 * run a tag that the editor typed as text.
	 */
	public static function formatTitle( string $title ): string|Markup {
		if ( ! self::$twigAutoescape || ! preg_match( '/<|&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);/i', $title ) ) {
			return $title;
		}

		// wp_kses() drops everything after a `<` that opens no tag ("5 < 6").
		$title = (string) preg_replace( '/<(?![a-z\/!?])/i', '&lt;', $title );

		// No allowed tag has an attribute, so every quote left is text.
		return new Markup( str_replace( [ '"', "'" ], [ '&quot;', '&#039;' ], wp_kses( $title, self::TITLE_TAGS ) ), 'UTF-8' );
	}

	/**
	 * Normalise an ACF link field value and optionally translate it via WPML.
	 *
	 * - Moves `target` into `attributes['target']` and removes it from the
	 *   root level when empty.
	 * - Sanitises `title` with `wp_kses()`, allowing only inline tags
	 *   (`<strong>`, `<b>`, `<i>`, `<em>`, `<br>`), and returns it through
	 *   {@see formatTitle()}.
	 * - When WPML is active and the field has `wpml_cf_preferences === 2`,
	 *   resolves the URL to the translated permalink of the target post,
	 *   preserving any original query string and fragment.
	 * - External / `_blank` links are returned without WPML URL translation.
	 *
	 * @param array|mixed  $value    ACF link field value (associative array with `url`, `title`,
	 *                               and optionally `target`).  Non-array values are returned as-is.
	 * @param int|null     $post_id  Post ID the field belongs to (unused directly; kept for API parity).
	 * @param array        $field    ACF field definition array; `wpml_cf_preferences` is read from here.
	 * @return array|mixed Normalised link array, or the original value unchanged when it is not an array.
	 */
	public static function formatLink( $value, $post_id, $field ) {

		if ( ! is_array( $value ) ) {
			return $value;
		}

		// copy target to attributes field
		if ( isset( $value['target'] ) ) {
			if ( ! empty( $value['target'] ) ) {
				$value['attributes']['target'] = $value['target'];
			} else {
				unset( $value['target'] );
			}
		}

		// allow certain HTML tags for the link title
		if ( isset( $value['title'] ) && ! $value['title'] instanceof Markup ) {
			// decode HTML entities first as string is already encoded
			$value['title'] = html_entity_decode( $value['title'] );
			// allow only certain tags
			$value['title'] = self::formatTitle( wp_kses( $value['title'], self::TITLE_TAGS ) );
		}

		// apply only for internal links
		if ( isset( $value['attributes']['target'] ) && $value['attributes']['target'] === '_blank' ) {
			return $value;
		}

		// apply only if WPML is enabled and on links which are set to translatable
		if ( ! isset( $field['wpml_cf_preferences'] ) || $field['wpml_cf_preferences'] !== 2 ) {
			return $value;
		}

		if ( isset( $value['url'] ) ) {
			$translated_url = self::translateLinkUrl( $value['url'] );

			if ( $translated_url !== null ) {
				$value['url'] = $translated_url;
			}
		}

		return $value;
	}

	/**
	 * Resolve one link URL to its translation, memoized for the request.
	 *
	 * The resolution is pure with respect to (URL, current language): the same
	 * URL asked for twice in one language cannot legitimately produce two
	 * answers. It is also expensive — `url_to_postid()` is filtered by WPML,
	 * which runs `SitePress::url_to_postid` and the whole `AbsoluteLinks`
	 * machinery, and that ends in a `get_page_by_path()` database lookup per
	 * call. A miss costs a second lookup, because the slug fallback below calls
	 * `url_to_postid()` again.
	 *
	 * Measured on a five-language site: one front-page request called this 310
	 * times for **33 distinct URLs**, so 277 of the calls repeated an answer the
	 * request already had. The same menu and options-page links are formatted
	 * once per place they appear. Memoizing removed ~122 ms of a 3.1 s render.
	 *
	 * The cache key carries the current language because the answer depends on
	 * it: `wpml_object_id` maps to the translated post and `get_permalink()`
	 * then renders that language's URL. WPML switches language mid-request (a
	 * language switcher renders every language in turn), so a key of URL alone
	 * would hand the switcher one language's permalinks for every entry.
	 *
	 * The cache is in-process, not persistent. For a web request that is the
	 * same thing, because the process ends before a permalink can change. It is
	 * NOT the same thing under WP-CLI or a persistent worker, where one process
	 * runs many units of work and can outlive the data it cached — a migration
	 * that renames a slug and then formats a link would otherwise be handed the
	 * old permalink. {@see \Parisek\TimberKit\StarterBase} therefore flushes
	 * this on `clean_post_cache`, and {@see flushTranslatedLinkUrls()} is public
	 * so a long-running caller that does not boot StarterBase can do the same.
	 *
	 * The key carries the blog id as well. `url_to_postid()`, `get_permalink()`
	 * and `wpml_object_id` all answer for the *current* blog, so on multisite a
	 * `switch_to_blog()` between two calls changes the correct answer for an
	 * unchanged URL.
	 *
	 * @param string $url The stored link URL, in the source language.
	 * @return string|null The translated URL, or null when the URL resolves to
	 *                     no post and the caller should keep what it has.
	 */
	private static function translateLinkUrl( string $url ): ?string {
		$lang = apply_filters( 'wpml_current_language', null );
		$blog = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		$key  = $blog . '|' . ( is_string( $lang ) ? $lang : '' ) . '|' . $url;

		if ( array_key_exists( $key, self::$translatedLinkUrls ) ) {
			return self::$translatedLinkUrls[ $key ];
		}

		self::$translatedLinkUrls[ $key ] = self::resolveLinkUrl( $url );

		return self::$translatedLinkUrls[ $key ];
	}

	/**
	 * The uncached body of {@see translateLinkUrl()}.
	 *
	 * @param string $url The stored link URL, in the source language.
	 * @return string|null The translated URL, or null when nothing resolves.
	 */
	private static function resolveLinkUrl( string $url ): ?string {
		$parsed_url = parse_url( $url );

		// Resolution is urlToPostId()'s job, not a second copy of it. This
		// method used to inline the same three steps -- raw url_to_postid(),
		// the slug fallback, a two-argument wpml_object_id -- which is what
		// they looked like before they were extracted. Keeping that copy
		// through this rebase would have quietly reverted three fixes the
		// extracted version has since gained: the same-host gate on the slug
		// fallback, so a foreign URL cannot borrow a local path; the
		// translation targeting the language the URL names rather than the
		// current one; and the language-host check that only trusts a host
		// when the hosts tell the languages apart.
		$post_id = self::urlToPostId( $url );

		if ( $post_id <= 0 ) {
			return null;
		}

		$translated_url = get_permalink( $post_id );

		// get_permalink() returns false for an id it cannot resolve. Treat that
		// like an unresolved URL rather than concatenating onto a boolean.
		if ( ! is_string( $translated_url ) ) {
			return null;
		}

		// Add query if it's there
		if ( isset( $parsed_url['query'] ) ) {
			$translated_url .= '?' . $parsed_url['query'];
		}

		// Add fragment if it's there
		if ( isset( $parsed_url['fragment'] ) ) {
			$translated_url .= '#' . $parsed_url['fragment'];
		}

		return $translated_url;
	}

	/**
	 * Drop the memoized link URLs.
	 *
	 * A web request never needs this — it ends before a permalink can change.
	 * A long-running process does: WP-CLI and persistent workers run many units
	 * of work in one process, so the cache can outlive the data it describes.
	 * StarterBase wires this to `clean_post_cache`; call it directly from any
	 * long-running caller that does not boot StarterBase, and from tests.
	 */
	public static function flushTranslatedLinkUrls(): void {
		self::$translatedLinkUrls = [];
	}

	/**
	 * Remap an ACF reference field's id(s) to the target language so a translated
	 * context points at the translated entity, not the source-language one.
	 *
	 * The WPML element type passed to `wpml_object_id` depends on the ACF field
	 * type:
	 *   - image / file / gallery → 'attachment'
	 *   - post_object / relationship / page_link → the referenced post's own post
	 *     type (post_object can target mixed types, so it's resolved per id)
	 *   - taxonomy → the field's `taxonomy` setting
	 *
	 * Other types (text, user, link, …) are returned unchanged — `user` because
	 * WPML doesn't translate users, `link` because it stores a URL structure
	 * rather than an id.
	 *
	 * `link` carries a caveat worth stating here, because this method is what
	 * {@see \Parisek\TimberKit\WpmlBlockOverride} calls while syncing Copy
	 * fields. {@see formatLink()} translates a link's URL only at
	 * `wpml_cf_preferences === 2`. At `1` (Copy) nothing translates it, and the
	 * Copy sync has meanwhile replaced the field with the SOURCE language
	 * post's value — so a translated page renders the source language's URL
	 * even when its own stored value was correct. Measured on a five-language
	 * site: one component, 8 links, 4 translated pages, live for months.
	 *
	 * That is a configuration question rather than a defect here. A link field
	 * that can hold an internal URL belongs at `2`; a project that genuinely
	 * wants Copy on a link field, with a per-language URL stored in each
	 * translation, drops that field from the sync through the
	 * `timber_kit/wpml_block_override/copy_fields` filter.
	 *
	 * Two neighbouring facts, because a reader who arrives here is usually
	 * chasing one of them: {@see formatLink()} returns on `target: "_blank"`
	 * BEFORE it reads the preference, which is what makes a new-tab link an
	 * opt-out from the URL rewrite; and a link's title is never translated at
	 * render, whatever the preference, so a label that differs per language
	 * needs its own stored value in each one. Non-numeric
	 * entries (e.g. a `page_link` holding a raw URL) also pass through untouched.
	 *
	 * Shared formatting-layer primitive: {@see \Parisek\TimberKit\WpmlBlockOverride}
	 * delegates here for Copy-field sync, and any field formatter can reuse it
	 * instead of re-implementing wpml_object_id-per-type.
	 *
	 * @param mixed                $value       A single id, a list of ids, or any
	 *                                          non-reference value (passed through).
	 * @param array<string, mixed> $field       ACF field array; `type` (and
	 *                                          `taxonomy` for taxonomy fields) drive
	 *                                          element-type resolution.
	 * @param string               $target_lang WPML language code to remap into.
	 * @return mixed The remapped id(s), or `$value` unchanged when not a reference.
	 */
	public static function remapWpmlReference( $value, array $field, string $target_lang ) {
		$type = $field['type'] ?? '';

		if ( in_array( $type, [ 'image', 'file', 'gallery' ], true ) ) {
			return self::remapWpmlObjectIds( $value, $target_lang, static fn( int $id ): string => 'attachment' );
		}

		if ( in_array( $type, [ 'post_object', 'relationship', 'page_link' ], true ) ) {
			return self::remapWpmlObjectIds( $value, $target_lang, static fn( int $id ): string => get_post_type( $id ) ?: 'post' );
		}

		if ( $type === 'taxonomy' ) {
			$taxonomy = $field['taxonomy'] ?? '';
			if ( $taxonomy === '' ) {
				return $value;
			}
			return self::remapWpmlObjectIds( $value, $target_lang, static fn( int $id ): string => $taxonomy );
		}

		return $value;
	}

	/**
	 * Remap a single WPML object id or a list of them to `$target_lang` via the
	 * `wpml_object_id` filter. `$element_type_for` resolves the WPML element type
	 * for each id. Non-numeric / non-positive values pass through unchanged.
	 *
	 * @param mixed                $value
	 * @param callable(int):string $element_type_for
	 * @return mixed
	 */
	private static function remapWpmlObjectIds( $value, string $target_lang, callable $element_type_for ) {
		if ( is_array( $value ) ) {
			return array_map(
				static fn( $id ) => self::remapWpmlObjectId( $id, $target_lang, $element_type_for ),
				$value
			);
		}
		return self::remapWpmlObjectId( $value, $target_lang, $element_type_for );
	}

	/**
	 * Remap one WPML object id to `$target_lang`, keeping the original when it is
	 * non-numeric, non-positive, or has no translation (`return_original = true`).
	 *
	 * @param mixed                $value
	 * @param callable(int):string $element_type_for
	 * @return mixed
	 */
	private static function remapWpmlObjectId( $value, string $target_lang, callable $element_type_for ) {
		if ( ! is_numeric( $value ) ) {
			return $value;
		}
		$id = (int) $value;
		if ( $id <= 0 ) {
			return $value;
		}
		return apply_filters( 'wpml_object_id', $id, $element_type_for( $id ), true, $target_lang );
	}

	/**
	 * How many times formatting has produced output that is not a pure function
	 * of the stored field.
	 *
	 * Exactly one place increments it: the `post_object` branch that renders a
	 * Contact Form 7 or WPForms form. That form's markup carries a nonce and a
	 * per-render id, so it is dynamic no matter what the stored value is, and
	 * no inspection of the stored value can predict it.
	 *
	 * Every other dynamic surface in `fieldFormatter()` is decided **before**
	 * It is raised by {@see expandShortcodes()} as well, which inspects the
	 * value ACF produced before handing it to `do_shortcode()`.
	 *
	 * Every increment is decided from an INPUT, never from whether an output
	 * differed. Observing the output cannot prove purity: an unregistered
	 * `[foo]` comes back byte-identical, reads as static, and the literal
	 * `[foo]` is then stored — until a plugin registers the shortcode and every
	 * page serves the frozen source text instead of its output.
	 *
	 * @var int
	 */
	private static int $dynamic_format_count = 0;

	/**
	 * Reading of the dynamic-formatting counter.
	 *
	 * @internal
	 * @return int
	 */
	public static function dynamicFormatCount(): int {
		return self::$dynamic_format_count;
	}

	/**
	 * Expand shortcodes, recording first whether there was anything to expand.
	 *
	 * The check is on the **input**, before the call, and that is the whole
	 * design. Checking the output instead asks "did anything change", which an
	 * unregistered shortcode answers with "no" — it is handed back unaltered,
	 * reads as static, and the literal gets stored until a plugin registers it.
	 *
	 * Checking the stored meta instead — the previous attempt — asks the wrong
	 * store. Values reach here through `get_field()`, and ACF can supply one
	 * that no meta row holds: `acf/pre_load_value` short-circuits the database,
	 * `default_value` fills in for an absent row, `acf/load_value` replaces what
	 * was loaded, and a group or clone sub-field takes its own default the same
	 * way. A menu whose meta is provably bracket-free can therefore still put a
	 * shortcode through this call. Verified against
	 * `acf-value-functions.php::acf_get_value()`.
	 *
	 * This sees the value ACF actually produced, whatever produced it, and asks
	 * core's own question about it — see {@see holdsRegisteredShortcode()}.
	 *
	 * @param mixed $value Field value as ACF resolved it.
	 * @return mixed Value with shortcodes expanded.
	 */
	private static function expandShortcodes( mixed $value ): mixed {
		if ( is_string( $value ) && self::holdsRegisteredShortcode( $value ) ) {
			++self::$dynamic_format_count;
		}

		return do_shortcode( $value );
	}

	/**
	 * Whether `do_shortcode()` can change this string at all.
	 *
	 * Core answers this itself before it does any work, and the answer is
	 * exact: `do_shortcode()` returns its input untouched unless a **registered**
	 * tag name appears in it. So this mirrors that early exit rather than
	 * approximating it — same order, same regex, cited so the two can be
	 * compared:
	 *
	 * ```php
	 * // wp-includes/shortcodes.php, do_shortcode()
	 * if ( ! str_contains( $content, '[' ) ) { return $content; }
	 * if ( empty( $shortcode_tags ) || ! is_array( $shortcode_tags ) ) { return $content; }
	 * preg_match_all( '@\[([^<>&/\[\]\x00-\x20=]++)@', $content, $matches );
	 * $tagnames = array_intersect( array_keys( $shortcode_tags ), $matches[1] );
	 * if ( empty( $tagnames ) ) { return $content; }
	 * ```
	 *
	 * A bracket in prose is therefore no longer treated as a shortcode, which
	 * an earlier and blunter version of this check did — it refused any value
	 * holding `[`, and a menu label reading "Ceník [2026]" was enough to cost a
	 * site its cache.
	 *
	 * **The precision is only sound because the registered tag set is in the
	 * cache key.** Whether a string holds a shortcode is not a property of the
	 * string; it is a property of the string *and* what is registered. Answer
	 * it without carrying that second input and the literal `[foo]` gets stored
	 * while `foo` is unregistered, then served forever after a plugin registers
	 * it. See {@see shortcodeTagsVersion()}.
	 *
	 * @param string $value Value about to be handed to `do_shortcode()`.
	 * @return bool
	 */
	private static function holdsRegisteredShortcode( string $value ): bool {
		if ( ! str_contains( $value, '[' ) ) {
			return false;
		}

		$tags = self::registeredShortcodeTags();

		if ( [] === $tags ) {
			return false;
		}

		if ( ! preg_match_all( '@\[([^<>&/\[\]\x00-\x20=]++)@', $value, $matches ) ) {
			return false;
		}

		return [] !== array_intersect( $tags, $matches[1] );
	}

	/**
	 * Registered shortcode tag names.
	 *
	 * @return array<int, string>
	 */
	private static function registeredShortcodeTags(): array {
		global $shortcode_tags;

		if ( empty( $shortcode_tags ) || ! is_array( $shortcode_tags ) ) {
			return [];
		}

		return array_map( 'strval', array_keys( $shortcode_tags ) );
	}

	/**
	 * A token that changes when the set of registered shortcodes changes.
	 *
	 * The second half of the check above, and not optional. "This value holds
	 * no shortcode" is an answer about the value *and* the registry, so a cache
	 * that stores the first must carry the second — otherwise activating a
	 * plugin turns every stored literal into a permanently wrong render, with
	 * no content change to make the entry unreachable.
	 *
	 * Only the names matter. A callback swapped behind an unchanged name does
	 * not change whether the value was expandable, and the values here are
	 * closures that do not hash.
	 *
	 * Not memoized: a shortcode registered late in a request must not be
	 * invisible to the menu formatted after it.
	 *
	 * @return string
	 */
	public static function shortcodeTagsVersion(): string {
		$tags = self::registeredShortcodeTags();

		if ( [] === $tags ) {
			return 'none';
		}

		sort( $tags );

		return substr( md5( implode( ',', $tags ) ), 0, 8 );
	}

	/**
	 * Whether every callback that can change a loaded ACF value is one we trust.
	 *
	 * This is the hole the shortcode check cannot see. `acf/pre_load_value`
	 * short-circuits the database, `acf/load_value` replaces what was read, and
	 * a callback on either may return something derived from the current user,
	 * the query or the request. No inspection of the value proves otherwise —
	 * by the time the value exists, the callback has already run.
	 *
	 * So the same rule the `field_formatter_*` scan uses applies here: an
	 * unrecognised callback ends it. What differs is that refusing outright
	 * would be wrong. ACF registers its own plumbing on this hook —
	 * `_acf_apply_hook_variations()`, which is what makes
	 * `acf/load_value/type=wysiwyg` fire at all — and ACFML registers one on
	 * every WPML site. Refusing on presence would switch the cache off almost
	 * everywhere, including the site it was measured on.
	 *
	 * Callbacks are therefore judged by where they are defined, the same test
	 * {@see navMenuItemSharingIsSafe()} applies to location types. ACF's own
	 * code is trusted because it is the mechanism, not a policy. ACFML's is
	 * trusted because what it varies on is the language, and the language is
	 * already in the cache key — it is a function of inputs the key carries.
	 *
	 * **The variation tags are scanned too.** ACF fans the base hook out into
	 * `acf/load_value/type=…`, `…/name=…` and `…/key=…`, so a project callback
	 * can sit on a tag the base name never mentions. A scan of the two literal
	 * tags would report "nothing registered" for a site with fourteen of them
	 * live, which is the answer that stores.
	 *
	 * Not memoized: a callback added between two menus in one long-running
	 * process must not be invisible to the second.
	 *
	 * @return bool
	 */
	public static function valueLoadHooksAreTrusted(): bool {
		global $wp_filter;

		if ( ! is_array( $wp_filter ) && ! ( $wp_filter instanceof \ArrayAccess ) ) {
			return true;
		}

		$roots = self::trustedValueLoadRoots();

		foreach ( (array) $wp_filter as $tag => $hook ) {
			if ( ! is_string( $tag ) || ! self::isValueLoadTag( $tag ) ) {
				continue;
			}

			$callbacks = is_object( $hook ) ? ( $hook->callbacks ?? [] ) : $hook;

			foreach ( (array) $callbacks as $at_priority ) {
				foreach ( (array) $at_priority as $entry ) {
					$function = is_array( $entry ) ? ( $entry['function'] ?? null ) : $entry;

					if ( null === $function ) {
						continue;
					}

					if ( ! self::callbackIsUnder( $function, $roots ) ) {
						return false;
					}
				}
			}
		}

		return true;
	}

	/**
	 * @param string $tag Hook tag.
	 * @return bool
	 */
	private static function isValueLoadTag( string $tag ): bool {
		foreach ( [ 'acf/load_value', 'acf/pre_load_value' ] as $base ) {
			if ( $tag === $base || str_starts_with( $tag, $base . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Directories whose value-load callbacks are trusted.
	 *
	 * Filterable so a project can vouch for its own — the escape hatch that
	 * keeps the refusal from being a dead end. Adding a path here is a claim
	 * that its callbacks vary only on things the cache key already carries.
	 *
	 * @return array<int, string>
	 */
	private static function trustedValueLoadRoots(): array {
		$roots = [];

		foreach ( [ 'ACF_PATH', 'ACFML_PLUGIN_PATH', 'ICL_PLUGIN_PATH', 'WPML_PLUGIN_PATH' ] as $constant ) {
			if ( ! defined( $constant ) ) {
				continue;
			}

			$path = (string) constant( $constant );
			if ( '' !== $path ) {
				$roots[] = rtrim( $path, '/\\' );
			}
		}

		/**
		 * Filters the directories whose ACF value-load callbacks are trusted.
		 *
		 * @param array<int, string> $roots Absolute directory paths.
		 */
		$roots = apply_filters( 'timber_kit_trusted_value_load_roots', $roots );

		return is_array( $roots ) ? array_values( array_filter( array_map( 'strval', $roots ) ) ) : [];
	}

	/**
	 * Whether a callback is defined inside one of the given directories.
	 *
	 * Anything unreflectable counts as untrusted. A callback whose file cannot
	 * be named is exactly the one there is no case for trusting.
	 *
	 * @param mixed                $function Callback in any of PHP's shapes.
	 * @param array<int, string>   $roots    Absolute directory paths.
	 * @return bool
	 */
	private static function callbackIsUnder( mixed $function, array $roots ): bool {
		if ( [] === $roots ) {
			return false;
		}

		try {
			if ( is_array( $function ) && isset( $function[0], $function[1] ) ) {
				$reflection = new \ReflectionMethod( $function[0], (string) $function[1] );
			} elseif ( is_string( $function ) && str_contains( $function, '::' ) ) {
				$reflection = new \ReflectionMethod( $function );
			} elseif ( is_object( $function ) && ! ( $function instanceof \Closure ) ) {
				$reflection = new \ReflectionMethod( $function, '__invoke' );
			} else {
				$reflection = new \ReflectionFunction( $function );
			}
		} catch ( \ReflectionException | \TypeError $e ) {
			return false;
		}

		$file = $reflection->getFileName();

		if ( ! is_string( $file ) || '' === $file ) {
			// An internal function has no file. It is also not something a
			// project registered, but there is no way to tell the two apart.
			return false;
		}

		foreach ( $roots as $root ) {
			if ( str_starts_with( $file, $root ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A token that changes when the field definitions a menu reads change.
	 *
	 * Field groups load from theme JSON, not from `wp_posts`. Deploying a file
	 * that edits a `default_value` or a return format therefore moves neither
	 * the `posts` nor the `terms` last-changed counter, and a value cache keyed
	 * only on those keeps serving what the previous definition produced —
	 * until the entry expires, which is a lifetime, not a correctness bound.
	 *
	 * ACF stamps each group with `modified`, and its local-JSON loader takes
	 * that from the file. Hashing the groups a menu actually reads is therefore
	 * exact in both directions: an edit in the admin moves it, and so does a
	 * deploy. It costs no query — `fieldGroupsForScreen()` has already fetched
	 * and memoized these for the walk that is about to use them.
	 *
	 * A group with no `modified` contributes its key, so a definition that
	 * appears or disappears still moves the token.
	 *
	 * **Both screens are asked, and that is not thoroughness.**
	 * `ACF_Location_Nav_Menu_Item::match()` requires `nav_menu_item` to be SET
	 * before it delegates to `nav_menu`, so the menu screen alone matches no
	 * item group at all. Measured on the reference site: the `nav_menu` screen
	 * returns zero groups and the item screen returns the one that holds every
	 * menu field. Asking only the first produced a token that never moved — a
	 * version check that reads as working and versions nothing.
	 *
	 * The item screen costs no extra walk. `fieldGroupsMemoKey()` normalizes
	 * `nav_menu_item` to a presence marker whenever sharing is safe, so the
	 * placeholder id here lands on the same memo entry the per-item lookups
	 * use.
	 *
	 * A site registering its own ACF location type that narrows groups to
	 * specific items turns that normalization off; the placeholder id is then
	 * its own memo entry, and a config change confined to such a group still
	 * would not move this token.
	 *
	 * @param int $menu_id `nav_menu` term id.
	 * @return string
	 */
	public static function menuFieldConfigVersion( int $menu_id ): string {
		if ( ! function_exists( 'acf_get_field_groups' ) ) {
			return 'none';
		}

		$screens = [
			// Menu-level groups.
			[ 'nav_menu' => $menu_id ],
			// Item-level groups. `ACF_Location_Nav_Menu_Item::match()` requires
			// this key to be SET before it delegates, so the menu screen alone
			// matches none of them.
			[ 'nav_menu_item' => 0, 'nav_menu' => $menu_id ],
		];

		$stamps = [];
		foreach ( $screens as $screen ) {
			foreach ( self::fieldGroupsForScreen( $screen ) as $group ) {
				$group = (array) $group;
				$key   = (string) ( $group['key'] ?? '' );
				if ( '' === $key ) {
					continue;
				}
				$stamps[ $key ] = (string) ( $group['modified'] ?? '' );
			}
		}

		if ( [] === $stamps ) {
			return 'nogroups';
		}

		ksort( $stamps );

		return substr( md5( (string) wp_json_encode( $stamps ) ), 0, 12 );
	}

	/**
	 * Whether any `field_formatter_{$type}` filter has a callback.
	 *
	 * A formatter callback may derive its result from the global post, the
	 * current query, the request or the current user, and nothing about the
	 * stored value says which. There is no static proof of purity available
	 * here, so the presence of any such callback ends the matter: the caller
	 * stores nothing.
	 *
	 * Not memoized. A callback added between two menus in one long-running
	 * process would otherwise be invisible to the second.
	 *
	 * @return bool
	 */
	public static function hasFieldFormatterFilters(): bool {
		global $wp_filter;

		if ( ! is_array( $wp_filter ) && ! ( $wp_filter instanceof \ArrayAccess ) ) {
			return false;
		}

		foreach ( (array) $wp_filter as $tag => $hook ) {
			if ( ! is_string( $tag ) || ! str_starts_with( $tag, 'field_formatter_' ) ) {
				continue;
			}

			// `WP_Hook` in production; an array in anything that assembles the
			// registry by hand. Reading only the object shape would answer "no
			// filters" for the second, which is the answer that stores.
			$callbacks = is_object( $hook ) ? ( $hook->callbacks ?? null ) : $hook;

			if ( ! empty( $callbacks ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Drop the in-flight menu field payloads.
	 *
	 * Delegates to {@see MenuFieldsCache::flush()}, because callers reach the
	 * menu through `Helpers` and would not think to look elsewhere for its
	 * reset.
	 *
	 * @internal
	 * @return void
	 */
	public static function flushMenuFields(): void {
		MenuFieldsCache::flush();
	}

	/**
	 * What the menu cache decided this request, and why, keyed by menu term id.
	 *
	 * Delegates to {@see MenuFieldsCache::decisions()}. A caller reaches the
	 * menu through `Helpers`, and would not think to look elsewhere for the
	 * answer to "why was it not cached".
	 *
	 * @return array<int, string>
	 */
	public static function menuCacheDecisions(): array {
		return MenuFieldsCache::decisions();
	}

	/**
	 * Delete every stored menu payload, now.
	 *
	 * The sibling of the reset above, for the case where an entry is believed
	 * wrong and must be gone before the next content change rather than after
	 * it. Delegates to {@see MenuFieldsCache::flushStored()}.
	 *
	 * @return bool Whether the stored entries were flushed.
	 */
	public static function flushStoredMenuFields(): bool {
		return MenuFieldsCache::flushStored();
	}

	/**
	 * The menu's own fields, formatted.
	 *
	 * @param int $menu_id Menu term id.
	 * @return array<string, mixed>
	 */
	private static function buildMenuLevelFields( int $menu_id ): array {
		$extra       = [];
		$menu_fields = $menu_id > 0 ? self::getFieldObjectsForNavMenu( $menu_id ) : false;

		if ( is_array( $menu_fields ) ) {
			foreach ( $menu_fields as $key => $field ) {
				$value = self::fieldFormatter( $field, 'term_' . $menu_id );
				if ( ! empty( $value ) ) {
					$extra[ $key ] = $value;
				}
			}
		}

		return $extra;
	}

	/**
	 * Convert a Timber menu (or menu name) into a nested flat array structure.
	 *
	 * Recursively processes menu items and their children.  WordPress default
	 * CSS classes (`menu-item*`, `current_page*`, `page_item*`, `page-item*`)
	 * are stripped from each item's class list.  When WPML (sitepress) is
	 * active, item descriptions are registered as translatable strings and
	 * replaced with their translated equivalents.  Any ACF fields attached to
	 * the menu item (via {@see formatFields()}) are merged into the item array.
	 *
	 * @param \Timber\Menu|string $menu_or_name  A Timber Menu object or a registered menu name/slug.
	 * @param \Timber\MenuItem|null $parent_item When null the root items of the menu are processed;
	 *                                            otherwise the children of this item are processed
	 *                                            (used for recursive calls).
	 * @return MenuData|array<int, array<string, mixed>>
	 *               A MenuData object wrapping the indexed list of menu item arrays
	 *               (with nested `below` lists) when the menu resolves with items;
	 *               a plain empty array for an empty/missing menu; a plain array for
	 *               recursive `below` sub-level calls.
	 */
	public static function formatMenu( $menu_or_name, $parent_item = null ) {

		// If a menu name (string) was passed, fetch the menu object once.
		$menu = is_string( $menu_or_name ) ? Timber::get_menu( $menu_or_name ) : $menu_or_name;

		$menu_id = (int) ( $menu->term_id ?? $menu->id ?? 0 );

		if ( null !== $parent_item ) {
			return self::walkMenu( $menu, $menu_id, $parent_item );
		}

		// The outermost walk owns the payload. `finally` because an exception
		// mid-walk must not leave the state resident, and `$complete` because a
		// walk that threw must not have its half-filled payload stored as if it
		// had finished.
		MenuFieldsCache::open( $menu_id );
		$complete = false;
		try {
			$result   = self::walkMenu( $menu, $menu_id, null );
			$complete = true;

			return $result;
		} finally {
			MenuFieldsCache::close( $menu_id, $complete );
		}
	}

	/**
	 * Walk one level of a menu.
	 *
	 * @param \Timber\Menu|null     $menu        Menu object, as resolved by the caller.
	 * @param int                   $menu_id     Menu term id.
	 * @param \Timber\MenuItem|null $parent_item Parent item when walking children.
	 * @return MenuData|array<int, array<string, mixed>>
	 */
	private static function walkMenu( $menu, int $menu_id, $parent_item ) {

		// Decide which items to process: root items or a parent's children.
		$source_items = [];
		if ( $parent_item === null ) {
			if ( isset( $menu->items ) ) {
				$source_items = $menu->items;
			}
		} else {
			if ( isset( $parent_item->children ) ) {
				$source_items = $parent_item->children;
			}
		}

		$items = [];
		foreach ( $source_items as $item ) {

			$attributes = [];
			$attributes['target'] = $item->target ?: null;
			if ( isset( $item->classes ) && is_array( $item->classes ) ) {
				// remove from array WordPress defaults classes
				$item->classes = array_filter( $item->classes, function ( $class ) {
					return strpos( $class, 'menu-item' ) === FALSE
						&& strpos( $class, 'current_page' ) === FALSE
						&& strpos( $class, 'page_item' ) === FALSE
						&& strpos( $class, 'page-item' ) === FALSE;
				} );
				$attributes['class'] = implode( ' ', $item->classes );
			}

			// we cannot directly translate description, so we register it here manually
			$description = $item->description;
			if ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'sitepress-multilingual-cms/sitepress.php' ) && ! empty( $description ) ) {
				$default_language = apply_filters( 'wpml_default_language', null );
				$menu_name        = (string) ( $menu->name ?? '' );
				icl_register_string( $menu_name . ' menu', 'Menu Item Description ' . $item->ID, $description, false, $default_language );
				$description = icl_t( $menu_name . ' menu', 'Menu Item Description ' . $item->ID, $description );
			}

			$acf_fields = MenuFieldsCache::itemFields(
				$menu_id,
				(int) ( $item->ID ?? 0 ),
				static fn (): array => (array) self::formatFields( $item )
			);

			$items[] = [
				'id' => $item->ID,
				'title' => self::formatTitle( (string) $item->name ),
				'url' => $item->url,
				'description' => $description,
				'attributes' => $attributes,
				'in_active_trail' => $item->current_item_ancestor,
				'is_active' => $item->current,
				// Straight to the walk, not back through formatMenu(): the payload
				// belongs to the outermost call and a child level must not reopen it.
				'below' => self::walkMenu( $menu, $menu_id, $item ),
			] + $acf_fields;
		}

		// Sub-levels are not menus: they carry no term metadata, so the
		// recursive branch keeps returning a plain array. Wrapping them would
		// change `item.below` for every consumer.
		if ( $parent_item !== null ) {
			return $items;
		}

		// Empty menus keep returning a plain array. An object is always truthy
		// in PHP, so an empty MenuData would flip every `{% if menu %}` guard
		// in consuming templates. See the design spec.
		if ( $items === [] ) {
			return $items;
		}

		$extra = MenuFieldsCache::menuFields(
			$menu_id,
			static fn (): array => self::buildMenuLevelFields( $menu_id )
		);

		return new MenuData( $items, [
			'id'          => $menu_id,
			'title'       => self::formatTitle( (string) ( $menu->name ?? '' ) ),
			'name'        => $menu->name ?? '',
			'slug'        => $menu->slug ?? '',
			'description' => $menu->description ?? '',
		] + $extra );
	}

	/**
	 * Build a language-switcher array from WPML's active languages.
	 *
	 * Returns an empty array when WPML is not installed (the `ICL_SITEPRESS_VERSION`
	 * constant is absent).  For languages where the translated content is
	 * missing (`language['missing'] === true`) the `url` is set to an empty
	 * string so templates can disable the link.
	 *
	 * Values come back HTML-escaped. Pass `$raw = true` only where the output is
	 * escaped on print, such as Twig with `StarterBase::$twig_autoescape` on;
	 * otherwise an `&` in a URL is escaped twice there.
	 *
	 * @param bool $raw Return plain values instead of HTML-escaped ones.
	 * @return array<int, array{id: string, title: string, url: string, home_url: string, is_active: bool}>
	 *               Indexed list of language items, or an empty array when
	 *               WPML is not active.
	 */
	public static function formatLanguageSwitcher( bool $raw = false ) {

		if ( ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return [];
		}

		global $sitepress;

		$languages = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => FALSE ] );

		$esc_url  = static fn ( $url ): string => $raw ? esc_url_raw( $url ) : esc_url( $url );
		$esc_text = static fn ( $text ): string => $raw ? (string) $text : esc_html( $text );

		$items = [];
		if ( ! empty( $languages ) && is_countable( $languages ) ) {
			foreach ( $languages as $language ) {
				$url = $esc_url( $language['url'] );
				if ( isset( $language['missing'] ) && $language['missing'] ) {
					$url = '';
				}
				$home_url = $esc_url( $sitepress->language_url( $language['language_code'] ) );
				$items[] = [
					'id' => $esc_text( $language['language_code'] ),
					'title' => $esc_text( $language['native_name'] ),
					'url' => $url,
					'home_url' => $home_url,
					'is_active' => (bool) $language['active'],
				];
			}
		}

		return $items;
	}

	/**
	 * Whether a URL belongs to this site.
	 *
	 * A bare path does by definition. An absolute URL has to match host AND
	 * port: `example.test:8080` is a different service from `example.test`, and
	 * treating them as one turns a same-host check into a request this site can
	 * be made to send anywhere on that machine.
	 *
	 * Under WPML's domain-per-language negotiation every language but the
	 * default lives on its own host, so `home_url()` alone is not the answer —
	 * see {@see self::siteHosts()}.
	 *
	 * @param string $url Absolute URL, or a path.
	 * @return bool
	 */
	public static function isSiteUrl( string $url ): bool {
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return false;
		}

		// No host: a path, which is this site's by construction.
		if ( empty( $parts['host'] ) ) {
			return true;
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return false;
		}

		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return false;
		}

		$authority = strtolower( (string) $parts['host'] );
		if ( isset( $parts['port'] ) ) {
			$authority .= ':' . (int) $parts['port'];
		}

		return in_array( $authority, self::siteHosts(), true );
	}

	/**
	 * Every authority this site answers on, `host` or `host:port`.
	 *
	 * `home_url()` plus each active language's own URL, because under
	 * domain-per-language those are different hosts and refusing them would
	 * refuse the site's own pages.
	 *
	 * @return array<int, string>
	 */
	public static function siteHosts(): array {
		$authorities = array();

		$add = static function ( $url ) use ( &$authorities ): void {
			$parts = parse_url( (string) $url );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
				return;
			}
			$authority = strtolower( (string) $parts['host'] );
			if ( isset( $parts['port'] ) ) {
				$authority .= ':' . (int) $parts['port'];
			}
			if ( ! in_array( $authority, $authorities, true ) ) {
				$authorities[] = $authority;
			}
		};

		if ( function_exists( 'home_url' ) ) {
			$add( home_url() );
		}
		if ( function_exists( 'site_url' ) ) {
			$add( site_url() );
		}

		if ( function_exists( 'apply_filters' ) ) {
			$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => false ) );
			if ( is_array( $languages ) ) {
				foreach ( $languages as $language ) {
					if ( is_array( $language ) && ! empty( $language['url'] ) ) {
						$add( $language['url'] );
					}
				}
			}
		}

		return $authorities;
	}

	/**
	 * URL to post ID, memoized for the request.
	 *
	 * Expensive and repetitive: under WPML `url_to_postid()` is filtered
	 * through `SitePress::url_to_postid` and `AbsoluteLinks` into a
	 * `get_page_by_path()` query, so every call is a database lookup and a miss
	 * costs a second one through the slug fallback. Profiling a five-language
	 * front page found 310 calls covering 33 distinct URLs -- the same menu and
	 * options-page links resolved once per place they appear.
	 *
	 * The key carries the blog id and the current language. The blog because
	 * `switch_to_blog()` changes the correct answer for an unchanged URL. The
	 * language is more conservative than it now needs to be: since the
	 * translation targets the language the URL names rather than the ambient
	 * one, the final answer should no longer vary with the current language.
	 * The intermediate `url_to_postid()` lookup still does, though, and that
	 * the two cancel out is a reasoning chain, not a measurement -- so the key
	 * keeps the language until someone measures it. Over-keying costs a repeat
	 * lookup; under-keying would hand a language switcher one language's answer
	 * for every entry.
	 *
	 * @param string $url Absolute or relative URL to resolve.
	 * @return int Post ID, or 0 when nothing resolves.
	 */
	public static function urlToPostId( string $url ): int {
		$lang = function_exists( 'apply_filters' ) ? apply_filters( 'wpml_current_language', null ) : null;
		$blog = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		$key  = $blog . '|' . ( is_string( $lang ) ? $lang : '' ) . '|' . $url;

		if ( array_key_exists( $key, self::$resolvedPostIds ) ) {
			return self::$resolvedPostIds[ $key ];
		}

		return self::$resolvedPostIds[ $key ] = self::resolveUrlToPostId( $url );
	}

	/**
	 * Drop the memoized URL-to-post-id answers.
	 *
	 * A web request never needs this: it ends before a permalink can change.
	 * A long-running process does. WP-CLI and persistent workers run many units
	 * of work in one process, so a command that renames a slug and then formats
	 * a link to it would otherwise be handed the id resolved before the rename.
	 * {@see \Parisek\TimberKit\StarterBase} wires this to `clean_post_cache`;
	 * call it directly from any long-running caller that does not boot
	 * StarterBase, and from tests.
	 */
	public static function flushResolvedPostIds(): void {
		self::$resolvedPostIds = [];
	}

	/**
	 * The uncached body of {@see urlToPostId()}.
	 *
	 * Resolve a URL to the post it names, in the current language.
	 *
	 * `url_to_postid()` alone is not enough on a WPML site with language URL
	 * prefixes: it returns 0 for a perfectly valid `/cs/my-page`, because the
	 * rewrite rules it consults belong to the default language. The second
	 * lookup strips the prefix via {@see self::extract_slug_from_url()} and asks
	 * again — which is what `formatLink()` has always done privately, and what
	 * every other caller of `url_to_postid()` in this package needs for the same
	 * reason.
	 *
	 * The returned ID is passed through `wpml_object_id`, so a caller gets the
	 * translation that belongs to the language being rendered rather than the
	 * one whose slug happened to match.
	 *
	 * The prefix fallback is host-gated. It compares paths, so without the gate
	 * `https://someone-else.test/about/` would match this site's own About page
	 * and be silently rewritten to a local permalink — which is what
	 * `Breadcrumb` and `formatLink` were doing before this helper existed.
	 *
	 * @param string $url Absolute URL, or a path.
	 * @return int Post ID, or 0 when the URL names nothing on this site.
	 */
	private static function resolveUrlToPostId( string $url ): int {
		if ( '' === trim( $url ) || ! function_exists( 'url_to_postid' ) ) {
			return 0;
		}

		$post_id = (int) url_to_postid( $url );

		if ( 0 === $post_id ) {
			// The gate belongs HERE, not above. The lookup that just failed
			// compared full URLs, so a foreign host could never have matched
			// anything. The fallback below compares PATHS, and that is where
			// `https://someone-else.test/about/` would quietly become this
			// site's own About page. Checking only here also keeps the common
			// case from needing to know the site's hosts at all.
			if ( self::isSiteUrl( $url ) ) {
				$stripped = self::extract_slug_from_url( $url );
				if ( is_string( $stripped ) && '' !== $stripped ) {
					$post_id = (int) url_to_postid( $stripped );
				}
			}
		}

		if ( $post_id <= 0 ) {
			return 0;
		}

		if ( function_exists( 'apply_filters' ) ) {
			$post_type = function_exists( 'get_post_type' ) ? get_post_type( $post_id ) : 'page';

			// Translate towards the language the URL names, never towards the
			// ambient one. Two arguments means "the current language", and on a
			// request without a language of its own -- cron, WP-CLI -- that is
			// the site default. Measured on a five-language site:
			// url_to_postid('/it/glossario-di-termini/') resolved the Italian
			// page correctly, and the two-argument translation then replaced it
			// with the English one. The step meant to repair a mismatch was
			// discarding a correct answer.
			$language   = self::languageFromUrl( $url );
			$translated = '' !== $language
				? (int) apply_filters( 'wpml_object_id', $post_id, $post_type ?: 'page', false, $language )
				: (int) apply_filters( 'wpml_object_id', $post_id, $post_type ?: 'page' );

			if ( $translated > 0 ) {
				$post_id = $translated;
			}
		}

		return $post_id;
	}

	/**
	 * The language a URL names, read from the URL itself.
	 *
	 * Read from the URL rather than from the ambient context on purpose. The
	 * refresh jobs that need this run from cron and from WP-CLI, neither of
	 * which has a language of its own, so the ambient answer is always the
	 * site's default — and using it silently turns every translated URL into
	 * its default-language sibling.
	 *
	 * Covers both WPML negotiation shapes: a path prefix (`/it/…`) and a
	 * per-language host. A URL with neither is the default language, which is
	 * what an unprefixed URL means under directory negotiation.
	 *
	 * @param string $url Absolute or root-relative URL.
	 * @return string Language code, or '' when WPML is absent or cannot answer.
	 */
	public static function languageFromUrl( string $url ): string {
		if ( ! function_exists( 'apply_filters' ) ) {
			return '';
		}

		$languages = apply_filters( 'wpml_active_languages', null );
		if ( ! is_array( $languages ) || array() === $languages ) {
			return '';
		}

		$parts = parse_url( $url );
		$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';

		// A per-language host answers first, but ONLY when the hosts actually
		// tell the languages apart. Under directory negotiation WPML still
		// reports a `url` for every language and they all share one host, so a
		// plain host match succeeds for whichever language happens to come
		// first in the array and every URL resolves to that one. Measured on a
		// five-language site whose array starts with `cs`: an Italian URL came
		// back Czech.
		$by_host = self::discriminatingLanguageHosts( $languages );
		if ( '' !== $host && isset( $by_host[ $host ] ) ) {
			return $by_host[ $host ];
		}

		$path = isset( $parts['path'] ) ? rtrim( (string) $parts['path'], '/' ) : '';
		foreach ( array_keys( $languages ) as $code ) {
			$prefix = '/' . $code;
			if ( $path === $prefix || 0 === strpos( $path, $prefix . '/' ) ) {
				return (string) $code;
			}
		}

		$default = apply_filters( 'wpml_default_language', null );

		return is_string( $default ) ? $default : '';
	}

	/**
	 * Host-to-language map, kept only where the hosts discriminate.
	 *
	 * A host shared by two languages proves nothing about which one a URL is
	 * in, so it is dropped rather than resolved arbitrarily. Under directory
	 * negotiation that drops every entry, which is correct: there the path is
	 * the only evidence.
	 *
	 * @param array<string, mixed> $languages `wpml_active_languages` output.
	 * @return array<string, string> Host => language code.
	 */
	private static function discriminatingLanguageHosts( array $languages ): array {
		$hosts = array();

		foreach ( $languages as $code => $language ) {
			if ( ! is_array( $language ) || ! isset( $language['url'] ) ) {
				continue;
			}

			$host = strtolower( (string) ( parse_url( (string) $language['url'], PHP_URL_HOST ) ?: '' ) );
			if ( '' === $host ) {
				continue;
			}

			// Second sighting means the host is shared; mark it useless rather
			// than letting the first language keep it.
			$hosts[ $host ] = array_key_exists( $host, $hosts ) ? null : (string) $code;
		}

		return array_filter( $hosts, 'is_string' );
	}

	/**
	 * Run a callback with WPML switched to one language, then switch back.
	 *
	 * `get_permalink()` renders in the **current** language, not in the
	 * language of the post it is handed: asked for an Italian page's permalink
	 * while the request is English, WPML answers with the English URL. So the
	 * ID being right is not enough — measured on a five-language site,
	 * `get_permalink( $italian_id )` under an English context returns the
	 * English permalink.
	 *
	 * The restore is in `finally` because this runs alongside other work on the
	 * same request. A throw that left the language switched would not fail
	 * here; it would surface later, as the wrong language somewhere unrelated.
	 *
	 * @template T
	 * @param string          $language Language code; '' runs the callback unchanged.
	 * @param callable():T    $callback
	 * @return T
	 */
	public static function withLanguage( string $language, callable $callback ) {
		if ( '' === $language || ! function_exists( 'apply_filters' ) || ! function_exists( 'do_action' ) ) {
			return $callback();
		}

		$previous = apply_filters( 'wpml_current_language', null );
		if ( ! is_string( $previous ) || $previous === $language ) {
			return $callback();
		}

		do_action( 'wpml_switch_language', $language );

		try {
			return $callback();
		} finally {
			do_action( 'wpml_switch_language', $previous );
		}
	}

	/**
	 * Extract the path (slug) from a URL, stripping the WPML language prefix if present.
	 *
	 * Useful as a fallback for `url_to_postid()` when WPML is active with
	 * language URL prefixes (e.g. `/cs/my-page`): WordPress may return 0 for
	 * a valid URL in a non-default language, so stripping the prefix first
	 * allows a second lookup against the default-language slug.
	 *
	 * @param string $url Absolute URL to process.
	 * @return string URL path without domain and without leading language prefix,
	 *                always starting with `/` (or an empty string for the site root).
	 */
	public static function extract_slug_from_url( $url ) {

		// Remove domain from URL to get just the path
		$parsed_url = parse_url( $url );
		$path = isset( $parsed_url['path'] ) ? $parsed_url['path'] : '';

		// Remove trailing slash for consistency
		$path = rtrim( $path, '/' );

		if ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'sitepress-multilingual-cms/sitepress.php' ) ) {
			// Get all active language codes. The guard is not defensive
			// decoration: the plugin being active does not guarantee the filter
			// answers with an array — it returns null before WPML has finished
			// booting — and array_keys( null ) is a TypeError, i.e. a fatal on
			// a page that only wanted to resolve a link.
			$active_languages = apply_filters( 'wpml_active_languages', null );
			if ( ! is_array( $active_languages ) ) {
				// Fall through rather than return: the contract is that this
				// always answers with a leading slash, and an early return here
				// would break it for a relative input.
				$active_languages = array();
			}
			$active_languages = array_keys( $active_languages );

			// Remove language prefix if present
			foreach ( $active_languages as $lang ) {
				$prefix = '/' . $lang;
				if ( strpos( $path, $prefix . '/' ) === 0 ) {
					$path = substr( $path, strlen( $prefix ) );
					break;
				} elseif ( $path === $prefix ) {
					$path = '';
					break;
				}
			}
		}

		// Ensure path starts with a single slash
		if ( $path !== '' && $path[0] !== '/' ) {
			$path = '/' . $path;
		}

		return $path;
	}

	/**
	 * Estimate reading time in minutes for a post or arbitrary HTML/text.
	 *
	 * When `$wpm` is null the helper auto-detects a reading speed from the post's
	 * WPML language (per-post first, then site-wide), falling back to the WP locale.
	 * Slavic languages get a lower default because their words are longer and more
	 * inflected, so equivalent prose contains fewer countable tokens.
	 *
	 * Pass an explicit `$wpm` to bypass detection entirely. Override the language
	 * map via the `timber_kit_read_time_wpm_per_language` filter, or the final
	 * minutes via `timber_kit_read_time_minutes`.
	 *
	 * @param int|string|null $source           Post ID, raw HTML/text, or null to use the global post.
	 * @param int|null        $wpm              Words per minute. `null` enables language auto-detection.
	 * @param int             $secondsPerImage  Reading-time budget per `<img>` tag in the content.
	 * @return int Minutes, minimum 1.
	 */
	public static function readTime( int|string|null $source = null, ?int $wpm = null, int $secondsPerImage = 12 ): int {
		$post_ref = null;
		if ( $source === null ) {
			$post_ref = function_exists( 'get_post' ) ? get_post() : null;
			$content  = $post_ref instanceof \WP_Post ? (string) $post_ref->post_content : '';
		} elseif ( is_int( $source ) ) {
			$post_ref = function_exists( 'get_post' ) ? get_post( $source ) : null;
			$content  = $post_ref instanceof \WP_Post ? (string) $post_ref->post_content : '';
		} else {
			$content = $source;
		}

		if ( $wpm === null ) {
			$wpm = self::detectReadTimeWpm( $post_ref );
		}
		if ( $wpm < 1 ) {
			$wpm = 200;
		}
		if ( $secondsPerImage < 0 ) {
			$secondsPerImage = 0;
		}

		$images = (int) preg_match_all( '/<img\b/i', $content );
		$text   = wp_strip_all_tags( $content );
		preg_match_all( '/\p{L}+/u', $text, $matches );
		$words = count( $matches[0] );

		$minutes = (int) ceil( ( $words / $wpm ) + ( $images * $secondsPerImage / 60 ) );
		$minutes = max( 1, $minutes );

		$filtered = apply_filters( 'timber_kit_read_time_minutes', $minutes, $words, $images, $post_ref );

		return max( 1, (int) $filtered );
	}

	/**
	 * Pick a reading speed (WPM) for the given post based on its language.
	 *
	 * @param \WP_Post|null $post Post whose language drives the lookup, or null.
	 * @return int Words per minute.
	 */
	private static function detectReadTimeWpm( ?\WP_Post $post ): int {
		$map = [
			'cs' => 170,
			'sk' => 170,
			'pl' => 170,
			'de' => 190,
			'en' => 220,
			'fr' => 220,
			'es' => 220,
			'it' => 220,
		];

		$filtered = apply_filters( 'timber_kit_read_time_wpm_per_language', $map, $post );
		if ( is_array( $filtered ) ) {
			$map = $filtered;
		}

		$language = self::getLanguage( $post );

		foreach ( [ $language, substr( $language, 0, 2 ) ] as $key ) {
			if ( $key !== '' && isset( $map[ $key ] ) && is_int( $map[ $key ] ) && $map[ $key ] > 0 ) {
				return $map[ $key ];
			}
		}

		return 200;
	}

	/**
	 * Resolve a normalized (lowercased, trimmed) language code for the current context.
	 *
	 * The return value may include a region or script subtag (e.g. `pt-br`,
	 * `zh-hans`, `de_ch`) when WPML or `get_locale()` provides one — see the
	 * normalization note below for details.
	 *
	 * Lookup order:
	 *   1. Per-post WPML metadata when a post is supplied (`wpml_post_language_details`).
	 *   2. Current WPML site language (`wpml_current_language`) — WPML's own
	 *      config typically returns a bare language code here (`cs`, `de`),
	 *      not a region-qualified one; this branch is what most WPML sites
	 *      actually hit.
	 *   3. `get_locale()` as a final fallback, kept in full (not truncated
	 *      to the base language — see below).
	 *
	 * Intended as the single source of truth for language detection across the kit,
	 * so any helper that needs to vary behavior by language (read time, breadcrumbs,
	 * SEO meta, hreflang, …) can call this without duplicating the WPML probe logic.
	 *
	 * Values are returned verbatim except for case + whitespace normalization
	 * (underscores are left as-is, e.g. `de_ch`), so locale-region codes like
	 * `pt-br`, `zh-hans`, or `de_ch` survive for hreflang/SEO use cases —
	 * and for `parisek/twig-typography`'s per-language typographic tables,
	 * which key some entries by region (`de-CH` Swiss guillemets, `en-GB`
	 * spaced en-dash) precisely so they don't fall back to the bare
	 * language; truncating here would make those entries unreachable from
	 * every WordPress site using this method as a locale resolver.
	 * Consumers that only care about the base language (e.g. the read-time
	 * WPM map lookup below) take the first two characters of the result
	 * themselves.
	 *
	 * @param \WP_Post|int|null $post Post or post ID whose language to detect, or null for the current site language.
	 * @return string Language code, lowercased (e.g. `cs`, `en`, `pt-br`, `de_ch`).
	 */
	public static function getLanguage( \WP_Post|int|null $post = null ): string {
		if ( is_int( $post ) ) {
			$post = function_exists( 'get_post' ) ? get_post( $post ) : null;
		}

		if ( $post instanceof \WP_Post ) {
			$details = apply_filters( 'wpml_post_language_details', null, $post->ID );
			if ( is_array( $details ) && isset( $details['language_code'] ) && is_string( $details['language_code'] ) ) {
				$code = strtolower( trim( $details['language_code'] ) );
				if ( $code !== '' ) {
					return $code;
				}
			}
		}

		$current = apply_filters( 'wpml_current_language', null );
		if ( is_string( $current ) ) {
			$code = strtolower( trim( $current ) );
			if ( $code !== '' ) {
				return $code;
			}
		}

		$locale = function_exists( 'get_locale' ) ? get_locale() : 'en_US';

		return strtolower( trim( $locale ) );
	}

	/**
	 * Format an announcement-bar ACF group into a Twig/Alpine-ready shape.
	 *
	 * Replaces the per-project private get_announcement(). Expects the raw
	 * group value (typically `formatFields('option')['announcement']`):
	 * `enabled` (bool), `text` (string), `dates.date_from` / `dates.date_to`
	 * (ACF date_picker "U" timestamps, i.e. midnight UTC). The timestamps are
	 * re-anchored to `wp_timezone()` day bounds — 00:00:00 for `date_from`,
	 * 23:59:59 for `date_to` — so the bar starts and stops at the editor's
	 * wall-clock day, and returned in milliseconds for JS consumption.
	 *
	 * @param array<string, mixed>|null $value Raw announcement group value, or null when the field is absent.
	 * @return array{text: string, date_from: int, date_to: int} Disabled or absent input yields `['text' => '', 'date_from' => 0, 'date_to' => 0]`.
	 */
	public static function formatAnnouncement( ?array $value ): array {
		$enabled = ! empty( $value['enabled'] );
		$dates = ( isset( $value['dates'] ) && is_array( $value['dates'] ) ) ? $value['dates'] : [];

		$day_bound = static function ( mixed $ts, bool $end_of_day ): int {
			if ( empty( $ts ) ) {
				return 0;
			}
			$ymd = ( new \DateTime( '@' . (int) $ts ) )->format( 'Y-m-d' );
			$time = $end_of_day ? '23:59:59' : '00:00:00';
			return ( new \DateTime( "$ymd $time", wp_timezone() ) )->getTimestamp() * 1000;
		};

		return [
			// Sanitised, not returned raw. The announcement bar renders this
			// through Alpine's `x-html`, so whatever the editor stored reaches
			// the DOM as markup — an editor with contributor rights could put a
			// script there. Every other editor-content path in this class
			// already goes through wp_kses(); this one was the exception.
			//
			// getEditorAllowedHtml() rather than wp_kses_post(): this IS editor
			// richtext, and it is the list this class already defines for it.
			//
			// No html_entity_decode() first, unlike formatLink() below. That
			// one decodes because a link field arrives entity-encoded from
			// WordPress; an ACF wysiwyg field does not, and decoding here would
			// turn stored `&lt;script&gt;` text back into a tag before kses saw
			// it.
			'text' => $enabled ? wp_kses( (string) ( $value['text'] ?? '' ), self::getEditorAllowedHtml() ) : '',
			'date_from' => $enabled ? $day_bound( $dates['date_from'] ?? null, false ) : 0,
			'date_to' => $enabled ? $day_bound( $dates['date_to'] ?? null, true ) : 0,
		];
	}

	/**
	 * Merge custom labels onto a registered post type.
	 *
	 * Replaces the per-project boilerplate that renames the built-in `post`
	 * type to a domain term (Články, Novinky, Reference, …). Safe to call
	 * from a template controller at any point: applies immediately when
	 * `init` already fired, otherwise defers to `init` at a late priority so
	 * default-priority post type registrations run first.
	 *
	 * @param string $post_type Post type name (e.g. `post`).
	 * @param array<string, string> $labels Label overrides, keyed by WP_Post_Type_Labels property (`name`, `singular_name`, `add_new`, …). Keys not passed keep their registered value.
	 * @return void
	 */
	public static function relabelPostType( string $post_type, array $labels ): void {
		$apply = static function () use ( $post_type, $labels ): void {
			$object = get_post_type_object( $post_type );
			if ( null === $object ) {
				return;
			}
			foreach ( $labels as $key => $value ) {
				$object->labels->{$key} = $value;
			}
			// The top-level label mirrors labels.name everywhere WP shows it
			// (admin menu, admin bar), so keep the two in sync.
			if ( isset( $labels['name'] ) ) {
				$object->label = $labels['name'];
			}
		};

		if ( did_action( 'init' ) ) {
			$apply();
		} else {
			add_action( 'init', $apply, 999 );
		}
	}

	/**
	 * Hide meta fields on a taxonomy's add/edit screens and list table.
	 *
	 * Covers the recurring "editors should only pick a name" admin cleanup:
	 * hides the given fields' form rows via CSS on both the add and edit
	 * screens, and (by default) drops the matching list table columns.
	 *
	 * @param string $taxonomy Taxonomy name (default `category`).
	 * @param string[] $fields Field slugs to hide — matched against `.term-{field}-wrap` form rows and same-named list columns. Default description, slug, and parent.
	 * @param bool $hide_columns Whether to also drop matching list table columns.
	 * @return void
	 */
	public static function hideTaxonomyMetaFields( string $taxonomy = 'category', array $fields = [ 'description', 'slug', 'parent' ], bool $hide_columns = true ): void {
		if ( $hide_columns ) {
			add_filter( "manage_edit-{$taxonomy}_columns", static function ( array $columns ) use ( $fields ): array {
				foreach ( $fields as $field ) {
					unset( $columns[ $field ] );
				}
				return $columns;
			} );
		}

		$print_css = static function () use ( $fields ): void {
			$selectors = array_map(
				static fn( string $field ): string => ".term-{$field}-wrap",
				$fields
			);
			echo '<style>' . implode( ', ', $selectors ) . ' { display: none; }</style>';
		};
		add_action( "{$taxonomy}_edit_form", $print_css );
		add_action( "{$taxonomy}_add_form", $print_css );
	}
}
