<?php

declare(strict_types=1);

namespace Tests\Unit\Breeze\WarmupSitemap;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Parisek\TimberKit\Breeze\WarmupSitemap;

/**
 * A curated URL has to become a record, not a flag on someone else's.
 *
 * The bug this guards was found in review: enrichRecords() only marked
 * `manual` on records the sitemap had already produced, so an entry the
 * sitemap ranks badly or omits entirely did nothing at all — which is the whole
 * case a curated list exists for.
 */
final class CuratedRecordsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'home_url' )->justReturn( 'https://example.test' );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @param array<int, array<string, mixed>> $records
	 * @param array<string, true>              $manual
	 * @param array<string, string>            $types
	 * @return array<int, array<string, mixed>>
	 */
	private function append( array $records, array $manual, array $types = array() ): array {
		$method = new \ReflectionMethod( WarmupSitemap::class, 'appendMissingManual' );
		return $method->invoke( null, $records, $manual, $types );
	}

	public function test_a_curated_key_absent_from_the_sitemap_becomes_a_record(): void {
		$records = $this->append(
			array(
				array( 'url' => 'https://example.test/a/', 'key' => 'https://example.test/a/' ),
			),
			array( 'https://example.test/b/' => true )
		);

		$this->assertCount( 2, $records );
		$this->assertSame( 'https://example.test/b/', $records[1]['key'] );
		$this->assertSame( 'curated', $records[1]['source'] );
		$this->assertNull( $records[1]['lastmod'], 'an invented date would buy a freshness score it has not earned' );
	}

	public function test_a_curated_key_the_sitemap_already_has_is_not_duplicated(): void {
		$records = $this->append(
			array(
				array( 'url' => 'https://example.test/a/', 'key' => 'https://example.test/a/' ),
			),
			array( 'https://example.test/a/' => true )
		);

		$this->assertCount( 1, $records );
	}

	public function test_an_empty_sitemap_still_yields_the_curated_records(): void {
		// The case the early return used to swallow: the sitemap is missing or
		// broken, which is when an explicit list matters most.
		$records = $this->append( array(), array( 'https://example.test/b/' => true ) );

		$this->assertCount( 1, $records );
		$this->assertSame( 'https://example.test/b/', $records[0]['url'] );
	}

	public function test_no_curated_keys_changes_nothing(): void {
		$input = array( array( 'url' => 'https://example.test/a/', 'key' => 'https://example.test/a/' ) );

		$this->assertSame( $input, $this->append( $input, array() ) );
	}

	public function test_a_curated_record_carries_its_post_type(): void {
		$records = $this->append( array(), array( 'https://example.test/b/' => true ), array( 'https://example.test/b/' => 'page' ) );

		$this->assertSame( 'page', $records[0]['type'] );
	}

	public function test_a_key_without_a_known_post_type_gets_an_empty_one(): void {
		// A term archive resolves to no post, and Breeze's own list is read as
		// bare keys.
		$records = $this->append(
			array(),
			array( 'https://example.test/term/' => true, 'https://example.test/breeze/' => true ),
			array( 'https://example.test/term/' => '' )
		);

		$this->assertSame( array( '', '' ), array_column( $records, 'type' ) );
	}

	/**
	 * Isolated because it defines breeze_get_option(), which other tests need
	 * to be absent.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_page_named_in_both_lists_keeps_its_post_type(): void {
		Functions\when( 'home_url' )->alias( static fn( string $path = '' ): string => 'https://example.test' . $path );
		Functions\when( 'get_current_blog_id' )->justReturn( 1 );
		Functions\when( 'wp_get_nav_menus' )->justReturn( array() );
		Functions\when( 'url_to_postid' )->justReturn( 42 );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/blog/' );
		Functions\when( 'get_post_type' )->justReturn( 'page' );
		Functions\when( 'breeze_get_option' )->justReturn(
			array( 'breeze-preload-cache-urls' => array( 'https://example.test/blog/' ) )
		);
		Functions\when( 'apply_filters' )->alias(
			static fn( string $hook, $value = null, ...$rest ) => 'timberkit_warmup_curated_urls' === $hook ? array( '/blog/' ) : $value
		);

		$records = ( new \ReflectionMethod( WarmupSitemap::class, 'enrichRecords' ) )->invoke( null, array() );

		$this->assertCount( 1, $records );
		$this->assertSame( 'page', $records[0]['type'] );
		$this->assertTrue( $records[0]['manual'] );
	}
}
