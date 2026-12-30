<?php

declare(strict_types=1);

namespace Tests\Unit\Helpers;

use Brain\Monkey\Functions;
use Parisek\TimberKit\Helpers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Unit\HelpersTestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Markup;

/**
 * Titles that WordPress already encoded, printed by a template that escapes.
 */
class FormatTitleTest extends HelpersTestCase {

	protected function setUp(): void {
		parent::setUp();
		// Close enough to core for these inputs: it strips other tags and keeps entities.
		Functions\when( 'wp_kses' )->alias(
			static fn ( string $html, array $tags ): string => (string) preg_replace(
				'/&(?!(?:#\d+|\w+);)/',
				'&amp;',
				strip_tags( $html, array_keys( $tags ) )
			)
		);
		Helpers::setTwigAutoescape( true );
	}

	protected function tearDown(): void {
		Helpers::setTwigAutoescape( false );
		parent::tearDown();
	}

	private function render( string $template, mixed $title ): string {
		return ( new Environment( new ArrayLoader( [ $template => $template ] ) ) )->render( $template, [ 'title' => $title ] );
	}

	/**
	 * @return array<string, array{0: string, 1: string}> Title from WordPress, printed HTML.
	 */
	public static function titles(): array {
		return [
			'encoded ampersand'  => [ 'Q&amp;A', 'Q&amp;A' ],
			'numeric entity'     => [ '2024 &#8211; 2025', '2024 &#8211; 2025' ],
			'plain ampersand'    => [ 'Q&A', 'Q&amp;A' ],
			'inline tag'         => [ 'One<br>two', 'One<br>two' ],
			'injected tag'       => [ '<img src=x onerror=alert(1)>T', 'T' ],
			'tag typed as text'  => [ '&lt;script&gt;', '&lt;script&gt;' ],
			'less-than as text'  => [ '5 < 6', '5 &lt; 6' ],
			'quote'              => [ 'a" onmouseover="b', 'a&quot; onmouseover=&quot;b' ],
			'quote and entity'   => [ 'a&amp;" onmouseover="b', 'a&amp;&quot; onmouseover=&quot;b' ],
			'single quote, entity' => [ "a&amp;' x", 'a&amp;&#039; x' ],
		];
	}

	#[DataProvider( 'titles' )]
	public function test_prints_once_encoded_and_safe( string $title, string $expected ): void {
		$formatted = Helpers::formatTitle( $title );

		$this->assertSame( $expected, $this->render( '{{ title }}', $formatted ) );
		$this->assertSame( '<a title="' . $expected . '">', $this->render( '<a title="{{ title }}">', $formatted ) );
	}

	public function test_a_plain_title_stays_a_string(): void {
		$this->assertSame( 'Contact "us" & them', Helpers::formatTitle( 'Contact "us" & them' ) );
		$this->assertSame( '', Helpers::formatTitle( '' ) );
	}

	public function test_nothing_changes_with_the_flag_off(): void {
		Helpers::setTwigAutoescape( false );

		foreach ( self::titles() as [ $title ] ) {
			$this->assertSame( $title, Helpers::formatTitle( $title ) );
		}
	}

	public function test_link_title(): void {
		$link = [ 'title' => 'Q&A', 'url' => 'https://example.com', 'target' => '_blank' ];

		$title = Helpers::formatLink( $link, 1, [] )['title'];

		$this->assertInstanceOf( Markup::class, $title );
		$this->assertSame( 'Q&amp;A', $this->render( '{{ title }}', $title ) );
	}

	public function test_a_link_can_be_formatted_twice(): void {
		$once = Helpers::formatLink( [ 'title' => 'One<br>&amp; two', 'url' => '', 'target' => '_blank' ], 1, [] );

		$this->assertSame( (string) $once['title'], (string) Helpers::formatLink( $once, 1, [] )['title'] );
	}

	public function test_a_marked_title_does_not_stop_the_menu_cache(): void {
		$storable = new \ReflectionMethod( \Parisek\TimberKit\MenuFieldsCache::class, 'isStorable' );

		$this->assertTrue( $storable->invoke( null, [ 'link' => [ 'title' => Helpers::formatTitle( 'Q&amp;A' ) ] ] ) );
		$this->assertFalse( $storable->invoke( null, [ new \stdClass() ] ) );
	}

	public function test_block_cache_key_follows_the_mode(): void {
		Functions\when( 'get_query_var' )->justReturn( 0 );
		$key = new \ReflectionMethod( \Parisek\TimberKit\BlockRenderer::class, 'buildCacheKey' );
		$on  = $key->invoke( null, 'acf/hero', [], 1 );
		Helpers::setTwigAutoescape( false );

		$this->assertNotSame( $on, $key->invoke( null, 'acf/hero', [], 1 ) );
	}

	public function test_menu_data_keeps_the_marked_title(): void {
		$menu = new \Parisek\TimberKit\MenuData( [], [ 'title' => Helpers::formatTitle( 'Q&amp;A' ), 'name' => 'Q&amp;A' ] );

		$this->assertSame( 'Q&amp;A', $this->render( '{{ title.title }}', $menu ) );
		$this->assertSame( 'Q&amp;A', $menu->name );
	}
}
