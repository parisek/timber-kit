<?php

declare(strict_types=1);

namespace Tests\Support\Wpml;

/**
 * What the kit relies on in WPML's public hooks.
 *
 * Runs twice: against real WPML (Tests\Wpml\RealWpmlContractTest) and against
 * the unit suite's fake (Tests\Unit\Wpml\FakeWpmlContractTest). Real WPML
 * decides what is right. Never bend an assertion to suit the fake.
 */
trait WpmlContract {

	/**
	 * Two pages that are translations of each other. `cs` is the source.
	 *
	 * @return array{cs: int, en: int}
	 */
	abstract protected function contractPair(): array;

	/**
	 * A Czech page without a translation.
	 */
	abstract protected function contractSingle(): int;

	public function test_contract_object_id_maps_to_the_language(): void {
		$ids = $this->contractPair();

		self::assertSame( $ids['en'], apply_filters( 'wpml_object_id', $ids['cs'], 'page', false, 'en' ) );
		self::assertSame( $ids['cs'], apply_filters( 'wpml_object_id', $ids['en'], 'page', false, 'cs' ) );
	}

	public function test_contract_object_id_without_translation(): void {
		self::assertNull( apply_filters( 'wpml_object_id', $this->contractSingle(), 'page', false, 'en' ) );
	}

	public function test_contract_object_id_returns_the_original(): void {
		$single = $this->contractSingle();

		self::assertSame( $single, apply_filters( 'wpml_object_id', $single, 'page', true, 'en' ) );
	}

	public function test_contract_object_id_uses_the_current_language(): void {
		$ids = $this->contractPair();

		do_action( 'wpml_switch_language', 'en' );

		self::assertSame( $ids['en'], apply_filters( 'wpml_object_id', $ids['cs'], 'page' ) );
	}

	public function test_contract_switch_language(): void {
		self::assertSame( 'cs', apply_filters( 'wpml_current_language', null ) );

		do_action( 'wpml_switch_language', 'en' );
		self::assertSame( 'en', apply_filters( 'wpml_current_language', null ) );
		self::assertSame( 'cs', apply_filters( 'wpml_default_language', null ) );

		do_action( 'wpml_switch_language', null );
		self::assertSame( 'cs', apply_filters( 'wpml_current_language', null ) );
	}

	public function test_contract_translations_are_keyed_by_language(): void {
		$ids  = $this->contractPair();
		$trid = apply_filters( 'wpml_element_trid', null, $ids['en'], 'post_page' );

		$translations = apply_filters( 'wpml_get_element_translations', null, $trid, 'post_page' );
		ksort( $translations );

		self::assertSame( array( 'cs', 'en' ), array_keys( $translations ) );
		// Ids come straight from the database, as strings.
		self::assertIsString( $trid );
		self::assertSame( (string) $ids['cs'], $translations['cs']->element_id );
		self::assertSame( (string) $ids['en'], $translations['en']->element_id );
		self::assertNull( $translations['cs']->source_language_code );
		self::assertSame( 'cs', $translations['en']->source_language_code );
	}

	public function test_contract_active_languages(): void {
		$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => false ) );
		ksort( $languages );

		self::assertSame( array( 'cs', 'en' ), array_keys( $languages ) );
		foreach ( $languages as $code => $language ) {
			self::assertSame( $code, $language['language_code'] );
			self::assertNotSame( '', $language['native_name'] );
		}
		// One host, and a path prefix for every language but the default.
		$hosts = array_map( static fn( array $language ) => parse_url( $language['url'], PHP_URL_HOST ), $languages );
		self::assertNotEmpty( $hosts['cs'] );
		self::assertSame( $hosts['cs'], $hosts['en'] );
		self::assertSame( '', trim( (string) parse_url( $languages['cs']['url'], PHP_URL_PATH ), '/' ) );
		self::assertSame( 'en', trim( (string) parse_url( $languages['en']['url'], PHP_URL_PATH ), '/' ) );
		// `active` marks the current language, not an enabled one.
		self::assertSame( array( 'cs' ), array_keys( array_filter( array_column( $languages, 'active', 'language_code' ) ) ) );
	}

	public function test_contract_unknown_element(): void {
		self::assertNull( apply_filters( 'wpml_element_trid', null, 999999, 'post_page' ) );
		self::assertNull( apply_filters( 'wpml_object_id', 999999, 'page', false, 'en' ) );
		self::assertSame( 999999, apply_filters( 'wpml_object_id', 999999, 'page', true, 'en' ) );
	}

	/**
	 * The kit asks for `page` or `post` whatever the element is
	 * (Breadcrumb::by_menu_trail(), StarterBase::fix_wrong_acf_orders_with_ids()).
	 */
	public function test_contract_object_id_accepts_another_post_type(): void {
		$ids = $this->contractPair();

		self::assertSame( $ids['en'], apply_filters( 'wpml_object_id', $ids['cs'], 'post', false, 'en' ) );
		self::assertSame( $ids['en'], apply_filters( 'wpml_object_id', $ids['cs'], 'post', true, 'en' ) );
		self::assertSame( $ids['en'], apply_filters( 'wpml_object_id', $ids['cs'], 'any', false, 'en' ) );
	}

	public function test_contract_object_id_of_an_unregistered_type_is_unchanged(): void {
		$ids = $this->contractPair();

		self::assertSame( $ids['cs'], apply_filters( 'wpml_object_id', $ids['cs'], 'no_such_type', false, 'en' ) );
	}

	public function test_contract_object_id_without_an_id(): void {
		self::assertNull( apply_filters( 'wpml_object_id', 0, 'page', true, 'en' ) );
	}

	public function test_contract_translations_accept_another_post_type(): void {
		$ids  = $this->contractPair();
		$trid = apply_filters( 'wpml_element_trid', null, $ids['cs'], 'post_page' );

		self::assertSame( $trid, apply_filters( 'wpml_element_trid', null, $ids['cs'], 'post_post' ) );
		self::assertSame( 'post_page', apply_filters( 'wpml_get_element_translations', null, $trid, 'post_post' )['en']->element_type );
		self::assertCount( 2, apply_filters( 'wpml_get_element_translations', null, $trid, 'post_post' ) );
	}

	public function test_contract_switch_to_an_inactive_language_changes_nothing(): void {
		do_action( 'wpml_switch_language', 'en' );

		do_action( 'wpml_switch_language', 'xx' );
		self::assertSame( 'en', apply_filters( 'wpml_current_language', null ) );

		do_action( 'wpml_switch_language', '' );
		self::assertSame( 'en', apply_filters( 'wpml_current_language', null ) );
	}

	public function test_contract_post_language_details_of_an_unknown_post(): void {
		self::assertInstanceOf( \WP_Error::class, apply_filters( 'wpml_post_language_details', null, 999999 ) );
	}

	public function test_contract_post_language_details(): void {
		$ids = $this->contractPair();

		self::assertSame( 'en', apply_filters( 'wpml_post_language_details', null, $ids['en'] )['language_code'] );
	}
}
