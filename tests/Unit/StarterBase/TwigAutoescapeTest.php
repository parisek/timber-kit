<?php

declare(strict_types=1);

namespace Tests\Unit\StarterBase;

use Brain\Monkey\Functions;
use Parisek\TimberKit\StarterBase;
use Parisek\Twig\TypographyExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Unit\StarterBaseTestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Node\Nodes;
use Twig\TwigFilter;

/**
 * `StarterBase::$twig_autoescape` (#269): the wiring, the environment options
 * it produces, and what the kit's own Twig functions and filters print with
 * escaping on and off.
 */
class TwigAutoescapeTest extends StarterBaseTestCase {

	private const INJECTION = '" onmouseover="alert(1)"><img src=x>';

	private const ESCAPED = '&quot; onmouseover=&quot;alert(1)&quot;&gt;&lt;img src=x&gt;';

	/**
	 * @return list<array{0: string, 1: mixed, 2: int}> Hook name, callback, priority.
	 */
	private function registeredHooks( bool $flag ): array {
		$base  = $this->createStarterBase( [ 'twig_autoescape' => $flag ] );
		$hooks = [];
		$spy   = function ( $hook, $callback, $priority = 10 ) use ( &$hooks ) {
			$hooks[] = [ $hook, $callback, $priority ];

			return true;
		};
		Functions\when( 'add_filter' )->alias( $spy );
		Functions\when( 'add_action' )->alias( $spy );

		( new \ReflectionClass( StarterBase::class ) )->getMethod( 'registerTimberHooks' )->invoke( $base );

		return $hooks;
	}

	/**
	 * Twig as Timber builds it: the kit's option filters over Timber's default,
	 * then the kit's real `timber_twig()` registration. Only `|typography` is a
	 * marker: PHP-Typography does not finish under Patchwork (see
	 * TypographyLocaleRenderTest). Its safety flag has its own test below.
	 *
	 * @param array<string, string> $templates
	 */
	private function environment( bool $flag, array $templates ): Environment {
		Functions\when( 'get_template_directory' )->justReturn( '/nonexistent' );
		Functions\when( 'get_locale' )->justReturn( 'en_US' );
		$base    = $this->createStarterBase( [ 'twig_autoescape' => $flag ] );
		$options = [ 'autoescape' => false ];
		if ( $flag ) {
			$options = $base->timber_twig_autoescape( $options );
		}

		$twig = new Environment( new ArrayLoader( $templates ), $options );

		$twig = $base->timber_twig( $twig );
		$real = $twig->getExtension( TypographyExtension::class )->getFilters()[0];
		$twig->addFilter( new TwigFilter( 'typography', static fn ( string $v ): string => '<i>' . $v . '</i>', [ 'is_safe' => [ 'html' ], 'pre_escape' => $real->getPreEscape() ] ) );

		return $twig;
	}

	public function test_flag_is_off_by_default(): void {
		$property = new \ReflectionProperty( StarterBase::class, 'twig_autoescape' );

		$this->assertFalse( $property->getDefaultValue() );
	}

	public function test_off_registers_nothing_new(): void {
		$hooks = $this->registeredHooks( false );

		$options = array_filter( $hooks, static fn ( array $h ): bool => 'timber/twig/environment/options' === $h[0] );
		$this->assertCount( 1, $options );
	}

	public function test_on_registers_the_option_after_the_cache_location(): void {
		$hooks    = $this->registeredHooks( true );
		$priority = [];
		foreach ( $hooks as [ $hook, $callback, $prio ] ) {
			if ( 'timber/twig/environment/options' === $hook ) {
				$priority[ $callback[1] ] = $prio;
			}
		}

		$this->assertGreaterThan( $priority['timber_cache_location'], $priority['timber_twig_autoescape'] );
	}

	public function test_sets_html_and_separates_the_compiled_template_cache(): void {
		$options = $this->createStarterBase()->timber_twig_autoescape( [ 'autoescape' => false, 'cache' => '/c/timber' ] );

		$this->assertSame( [ 'autoescape' => 'html', 'cache' => '/c/timber/autoescape' ], $options );
	}

	public function test_keeps_a_strategy_the_project_chose_and_a_boolean_cache(): void {
		$options = $this->createStarterBase()->timber_twig_autoescape( [ 'autoescape' => 'name', 'cache' => true ] );

		$this->assertSame( [ 'autoescape' => 'name', 'cache' => true ], $options );
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string}> Template, output off, output on.
	 */
	public static function escapedPrints(): array {
		return [
			'attribute' => [ '<a href="{{ v }}">', '<a href="' . self::INJECTION . '">', '<a href="' . self::ESCAPED . '">' ],
			'text'      => [ '{{ v }}', self::INJECTION, self::ESCAPED ],
			'typography' => [ '{{ v|typography }}', '<i>' . self::INJECTION . '</i>', '<i>' . self::ESCAPED . '</i>' ],
		];
	}

	#[DataProvider( 'escapedPrints' )]
	public function test_plain_print_is_escaped_only_with_the_flag( string $template, string $off, string $on ): void {
		$this->assertSame( $off, $this->environment( false, [ 't' => $template ] )->render( 't', [ 'v' => self::INJECTION ] ) );
		$this->assertSame( $on, $this->environment( true, [ 't' => $template ] )->render( 't', [ 'v' => self::INJECTION ] ) );
	}

	/**
	 * Prints that must not change when a project turns the flag on.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unchangedPrints(): array {
		return [
			'richtext with raw'      => [ '{{ rich|raw }}' ],
			'typography'             => [ '{{ rich|raw|typography }}' ],
			'component function'     => [ '{{ component_card({ body: rich }) }}' ],
			'page function'          => [ '{{ page_front({ body: rich }) }}' ],
			'component in a set, raw' => [ '{% set c = component_card({ body: rich }) %}{{ c|raw }}' ],
			'component in a set block' => [ '{% set c %}{{ component_card({ body: rich }) }}{% endset %}{{ c }}' ],
			'set block'              => [ '{% set b %}<b>x</b>{% endset %}{{ b }}' ],
			'translation helper'     => [ '{{ _xt("A <b>c</b>", "ctx") }}' ],
			'attribute object'       => [ '{% set a = create_attribute({ class: ["x"], title: v }) %}<a{{ a }}>' ],
			'macro'                  => [ '{% macro i(c) %}<svg class="{{ c }}"/>{% endmacro %}{{ _self.i("x") }}' ],
			'template_exists switch' => [ '{% if template_exists("t") %}yes{% endif %}' ],
			'function that echoes'   => [ '{{ gtm_container() }}|' ],
		];
	}

	#[DataProvider( 'unchangedPrints' )]
	public function test_kit_functions_print_the_same_html_with_the_flag_on( string $template ): void {
		Functions\when( '_x' )->returnArg();
		$templates = [
			't'                               => $template,
			'@component/card/card.twig'       => '<div>{{ content.body|raw }}</div>',
			'@page/front/front.twig'          => '<main>{{ content.body|raw }}</main>',
		];
		$context   = [ 'rich' => '<p>Hi</p>', 'v' => self::INJECTION ];

		$off = $this->environment( false, $templates )->render( 't', $context );

		$this->assertNotSame( '', $off );
		$this->assertStringNotContainsString( 'not found', $off );
		$this->assertSame( $off, $this->environment( true, $templates )->render( 't', $context ) );
	}

	/**
	 * The filter is HTML-safe, so Twig escapes its input only when the extension
	 * asks for it.
	 */
	public function test_typography_escapes_its_input_only_with_the_flag(): void {
		foreach ( [ [ false, null ], [ true, 'html' ] ] as [ $flag, $expected ] ) {
			$extension = $this->environment( $flag, [] )->getExtension( TypographyExtension::class );

			$this->assertSame( $expected, $extension->getFilters()[0]->getPreEscape() );
		}
	}

	public function test_typography_filter_is_declared_html_safe(): void {
		$filters = ( new TypographyExtension() )->getFilters();

		$this->assertSame( 'typography', $filters[0]->getName() );
		$this->assertSame( [ 'html' ], $filters[0]->getSafe( new Nodes() ) );
	}

	/**
	 * Twig drops the function's safety once its string sits in a variable.
	 */
	public function test_component_assigned_to_a_variable_is_escaped_without_raw(): void {
		$templates = [
			't'                         => '{% set c = component_card({}) %}{{ c }}',
			'@component/card/card.twig' => '<b>x</b>',
		];

		$this->assertSame( '&lt;b&gt;x&lt;/b&gt;', $this->environment( true, $templates )->render( 't' ) );
	}

	/**
	 * The extension marks its class safe on the first `create_attribute()`
	 * call, so a collection built in PHP must not depend on that call.
	 */
	public function test_attribute_collection_from_php_prints_before_any_create_attribute_call(): void {
		$attributes = new \Drupal\Component\Attribute\AttributeCollection( [ 'title' => 'a "b"' ] );

		$this->assertSame(
			'<a title="a &quot;b&quot;">',
			preg_replace( '/ +/', ' ', $this->environment( true, [ 't' => '<a {{ attrs }}>' ] )->render( 't', [ 'attrs' => $attributes ] ) )
		);
	}

	public function test_component_escapes_its_own_plain_prints(): void {
		$templates = [
			't'                         => '{{ component_card({ url: v }) }}',
			'@component/card/card.twig' => '<a href="{{ content.url }}">',
		];

		$this->assertSame(
			'<a href="' . self::ESCAPED . '">',
			$this->environment( true, $templates )->render( 't', [ 'v' => self::INJECTION ] )
		);
	}
}
