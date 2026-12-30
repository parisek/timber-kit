<?php

declare(strict_types=1);

namespace Tests\Wpml;

/**
 * The theme's text domain against real String Translation: kept out of its
 * string registration and out of its compiled files.
 */
class ThemeDomainTest extends WpmlTestCase {

	private string $domain = '';

	/** @var list<string> */
	private array $files = array();

	public function set_up(): void {
		parent::set_up();
		// The bootstrap names it per profile, see there.
		$this->domain = (string) wp_get_theme()->get( 'TextDomain' );
		self::assertStringStartsWith( 'timber-kit-test-', $this->domain );
	}

	public function tear_down(): void {
		array_map( 'unlink', $this->files );
		unload_textdomain( $this->domain );
		parent::tear_down();
	}

	public function test_theme_domain_is_excluded(): void {
		$this->bootKit( array( 'wpml_theme_domain_authoritative' => true ) );

		self::assertContains( $this->domain, ( new \WPML_ST_Settings() )->get_setting( 'wpml_st_auto_reg_excluded_contexts' ) );
	}

	public function test_exclusion_is_not_stored(): void {
		global $wpdb;
		$this->bootKit( array( 'wpml_theme_domain_authoritative' => true ) );

		$settings = new \WPML_ST_Settings();
		$settings->update_setting( 'timber_kit_probe', 'saved', true );

		$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", \WPML_ST_Settings::SETTINGS_KEY ) );
		self::assertStringContainsString( 'timber_kit_probe', (string) $stored );
		self::assertStringNotContainsString( $this->domain, (string) $stored );
	}

	public function test_control_the_compiled_wpml_mo_wins(): void {
		$this->bootKit( array( 'wpml_theme_domain_authoritative' => false ) );

		self::assertSame( 'From WPML', $this->translateGreeting() );
	}

	public function test_compiled_wpml_mo_is_refused(): void {
		$this->bootKit( array( 'wpml_theme_domain_authoritative' => true ) );

		self::assertSame( 'From the theme', $this->translateGreeting() );
	}

	public function test_cleanup_tables_exist(): void {
		global $wpdb;

		foreach ( array(
			'icl_strings'             => array( 'id', 'context' ),
			'icl_string_translations' => array( 'string_id' ),
			'icl_string_positions'    => array( 'string_id' ),
		) as $table => $columns ) {
			self::assertSame( array(), array_diff( $columns, $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}$table" ) ), $table );
		}
	}

	private function translateGreeting(): string {
		$this->mo( WP_LANG_DIR . '/wpml/' . $this->domain . '-cs_CZ.mo', 'From WPML' );
		$theme = WP_CONTENT_DIR . '/themes/default/languages/cs_CZ.mo';
		$this->mo( $theme, 'From the theme' );

		self::assertSame( 'cs_CZ', determine_locale() );
		self::assertTrue( load_textdomain( $this->domain, $theme, 'cs_CZ' ) );

		return translate( 'Greeting', $this->domain );
	}

	private function mo( string $path, string $translation ): void {
		wp_mkdir_p( dirname( $path ) );
		$mo = new \MO();
		$mo->add_entry( new \Translation_Entry( array( 'singular' => 'Greeting', 'translations' => array( $translation ) ) ) );
		self::assertTrue( $mo->export_to_file( $path ) );
		$this->files[] = $path;
	}
}
