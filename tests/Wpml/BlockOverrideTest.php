<?php

declare(strict_types=1);

namespace Tests\Wpml;

use Parisek\TimberKit\WpmlBlockOverride;

/**
 * The Copy-field override on a rendered page: real parse, real ACF block, real
 * WPML answering which post is the source.
 */
class BlockOverrideTest extends WpmlTestCase {

	/** @var array<string, int> */
	private array $image = array();

	public function set_up(): void {
		parent::set_up();

		acf_register_block_type( array(
			'name'            => 'tk-probe',
			'title'           => 'Probe',
			'render_callback' => static function (): void {
				printf( '[image=%s text=%s]', get_field( 'image' ), get_field( 'text' ) );
			},
		) );
		acf_add_local_field_group( array(
			'key'      => 'group_tk_probe',
			'title'    => 'Probe',
			'fields'   => array(
				array( 'key' => 'field_tk_image', 'name' => 'image', 'type' => 'image', 'return_format' => 'id', 'wpml_cf_preferences' => WPML_COPY_CUSTOM_FIELD ),
				array( 'key' => 'field_tk_text', 'name' => 'text', 'type' => 'text', 'wpml_cf_preferences' => WPML_TRANSLATE_CUSTOM_FIELD ),
			),
			'location' => array( array( array( 'param' => 'block', 'operator' => '==', 'value' => 'acf/tk-probe' ) ) ),
		) );
		WpmlBlockOverride::invalidateCopyFieldsCache();

		$this->image = $this->createTranslated( 'attachment', array( 'cs' => '', 'en' => '' ) );
		// A picture the English page chose for itself, unrelated to the Czech one.
		$this->image['own'] = $this->createTranslated( 'attachment', array( 'cs' => '' ) )['cs'];
	}

	public function tear_down(): void {
		if ( function_exists( 'acf_remove_block_type' ) ) {
			unregister_block_type( 'acf/tk-probe' );
			acf_remove_block_type( 'acf/tk-probe' );
			acf_remove_local_field_group( 'group_tk_probe' );
		}
		parent::tear_down();
	}

	public function test_control_without_the_flag_the_page_keeps_its_own_values(): void {
		$ids = $this->pages();
		$this->bootKit();

		self::assertSame( $this->rendered( $this->image['own'], 'Text' ), $this->render( $ids['en'], 'en' ) );
	}

	public function test_copy_field_comes_from_the_source(): void {
		$ids = $this->pages();
		$this->bootOverride();

		self::assertSame( $this->rendered( $this->image['en'], 'Text' ), $this->render( $ids['en'], 'en' ) );
	}

	public function test_default_language_page_is_untouched(): void {
		$ids = $this->pages();
		$this->bootOverride();

		self::assertSame( $this->rendered( $this->image['cs'], 'Popis' ), $this->render( $ids['cs'], 'cs' ) );
	}

	public function test_different_block_counts_change_nothing(): void {
		$ids = $this->createTranslated( 'page', array(
			'cs' => $this->block( $this->image['cs'], 'Popis' ),
			'en' => $this->block( $this->image['own'], 'One' ) . $this->block( $this->image['own'], 'Two' ),
		) );
		$this->bootOverride();

		self::assertSame(
			$this->rendered( $this->image['own'], 'One' ) . $this->rendered( $this->image['own'], 'Two' ),
			$this->render( $ids['en'], 'en' )
		);
	}

	public function test_editor_settings_shape(): void {
		$settings = \WPML_TM_Post_Edit_TM_Editor_Mode::get_editor_settings( null, $this->pages()['en'] );

		self::assertTrue( array_is_list( $settings ) );
		self::assertIsBool( $settings[0] );
		self::assertIsBool( $settings[1] );
	}

	public function test_native_editor_page_is_skipped(): void {
		$native = $this->pages();
		$wpml   = $this->pages();
		update_post_meta( $native['cs'], \WPML_TM_Post_Edit_TM_Editor_Mode::POST_META_KEY_USE_NATIVE, 'yes' );
		update_post_meta( $wpml['cs'], \WPML_TM_Post_Edit_TM_Editor_Mode::POST_META_KEY_USE_NATIVE, 'no' );
		$this->bootOverride( array( 'wpml_block_override_skip_wp_editor' => true ) );

		self::assertSame( $this->rendered( $this->image['own'], 'Text' ), $this->render( $native['en'], 'en' ) );
		self::assertSame( $this->rendered( $this->image['en'], 'Text' ), $this->render( $wpml['en'], 'en' ) );
	}

	/**
	 * @param array<string, bool> $flags
	 */
	private function bootOverride( array $flags = array() ): void {
		$this->bootKit( $flags + array( 'wpml_block_override' => true ) );
		// The kit registers it on `init`, which ran before the test. Firing `init` again would re-run every plugin.
		$register = array( WpmlBlockOverride::class, 'register' );
		self::assertSame( 10, has_action( 'init', $register ) );
		$register();
	}

	/**
	 * @return array<string, int>
	 */
	private function pages(): array {
		return $this->createTranslated( 'page', array(
			'cs' => $this->block( $this->image['cs'], 'Popis' ),
			'en' => $this->block( $this->image['own'], 'Text' ),
		) );
	}

	private function block( int $image, string $text ): string {
		return serialize_block( array(
			'blockName'    => 'acf/tk-probe',
			'attrs'        => array(
				'name' => 'acf/tk-probe',
				'data' => array( 'image' => $image, '_image' => 'field_tk_image', 'text' => $text, '_text' => 'field_tk_text' ),
			),
			'innerBlocks'  => array(),
			'innerContent' => array(),
		) );
	}

	private function rendered( int $image, string $text ): string {
		return "[image=$image text=$text]";
	}

	private function render( int $post_id, string $language ): string {
		do_action( 'wpml_switch_language', $language );
		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );
		$html = apply_filters( 'the_content', get_the_content() );
		wp_reset_postdata();

		return (string) preg_replace( '/\s*(\[[^\]]*\])\s*/', '$1', wp_strip_all_tags( $html ) );
	}
}
