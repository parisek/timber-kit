<?php

declare(strict_types=1);

namespace Tests\Wpml;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Wpml\Support\PluginCopy;

/**
 * The guard against real WPML: each case is one wp-admin request in its own
 * process (Support/admin-request.php).
 *
 * Not a WP_UnitTestCase: the child process reads what this one committed, so
 * the rows cannot live in a transaction that is rolled back.
 */
class MenuSyncReadOnlyTest extends TestCase {

	private const SYNC_SCREEN   = 'page=sitepress-multilingual-cms/menu/menu-sync/menus-sync.php';
	// WPML strips the tag before it compares the page.
	private const TAGGED_SCREEN = 'page=sitepress-multilingual-cms/menu/menu-%3Cb%3Esync/menus-sync.php';
	private const MENUS_TAB     = 'page=tm/menu/main.php&tab=menus';
	private const NO_TAB        = 'page=tm/menu/main.php';

	private int $menu_id = 0;

	private int $broken_item = 0;

	private int $sync_only_user = 0;

	protected function setUp(): void {
		if ( defined( 'TIMBERKIT_INTEGRATION_SKIP' ) ) {
			self::markTestSkipped( (string) TIMBERKIT_INTEGRATION_SKIP );
		}
		parent::setUp();

		// WP_UnitTestCase leaves autocommit off behind it.
		$GLOBALS['wpdb']->query( 'ROLLBACK' );
		$GLOBALS['wpdb']->query( 'SET autocommit = 1' );
		wp_cache_flush();

		$this->menu_id = (int) wp_create_nav_menu( 'Guard probe' );
		wp_update_nav_menu_item( $this->menu_id, 0, array(
			'menu-item-title'  => 'Kept',
			'menu-item-url'    => 'https://example.org/kept/',
			'menu-item-type'   => 'custom',
			'menu-item-status' => 'publish',
		) );
		$this->broken_item = (int) wp_update_nav_menu_item( $this->menu_id, 0, array(
			'menu-item-title'  => 'Broken',
			'menu-item-url'    => 'https://example.org/broken/',
			'menu-item-type'   => 'custom',
			'menu-item-status' => 'publish',
		) );
		// A page item that lost its page. WPML's cleanup_broken_page_items() takes it out of the menu.
		update_post_meta( $this->broken_item, '_menu_item_type', 'post_type' );
		update_post_meta( $this->broken_item, '_menu_item_object', 'page' );
		update_post_meta( $this->broken_item, '_menu_item_object_id', '0' );
	}

	protected function tearDown(): void {
		if ( $this->sync_only_user > 0 ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $this->sync_only_user );
		}
		if ( $this->menu_id > 0 ) {
			// The control case detaches the item, so deleting the menu does not find it.
			wp_delete_post( $this->broken_item, true );
			wp_delete_nav_menu( $this->menu_id );
		}
		parent::tearDown();
	}

	public function test_control_wpml_writes_when_the_screen_loads(): void {
		self::assertTrue( $this->brokenItemIsInTheMenu() );

		$this->request( self::SYNC_SCREEN, false );

		self::assertFalse( $this->brokenItemIsInTheMenu(), 'WPML no longer writes on this page load: the guard has nothing left to do' );
	}

	public function test_guard_discards_the_writes(): void {
		$before = $this->snapshot();

		$result = $this->request( self::SYNC_SCREEN, true );

		self::assertNull( $result['died'], 'the guard blocked the screen instead of protecting it' );
		self::assertSame( '0', $result['autocommit'], 'the guard did not run' );
		self::assertSame( '1', $result['autocommit_after'], 'the guard did not end its transaction' );
		self::assertSame( $before, $this->snapshot() );
	}

	public function test_control_wpml_writes_on_an_address_with_a_tag(): void {
		$this->request( self::TAGGED_SCREEN, false );

		self::assertFalse( $this->brokenItemIsInTheMenu() );
	}

	public function test_guard_covers_an_address_with_a_tag(): void {
		$before = $this->snapshot();

		$result = $this->request( self::TAGGED_SCREEN, true );

		self::assertSame( '0', $result['autocommit'], 'the guard did not run' );
		self::assertSame( '1', $result['autocommit_after'], 'the guard did not end its transaction' );
		self::assertSame( $before, $this->snapshot() );
	}

	public function test_guard_survives_the_redirect_to_the_new_page(): void {
		$before = $this->snapshot();

		$result = $this->request( self::SYNC_SCREEN, true, true );

		self::assertStringContainsString( 'tab=menus', (string) $result['redirect'] );
		self::assertSame( '0', $result['autocommit'], 'the guard did not run' );
		self::assertSame( '1', $result['autocommit_after'], 'the guard did not end its transaction' );
		self::assertSame( $before, $this->snapshot() );
	}

	/**
	 * WPML 5.4 moved the screen to a tab of WPML → Translations. There
	 * MenusTabBody builds the preview, repairs included, while the page renders.
	 * WPML 6 draws the tab without them.
	 */
	public function test_control_only_wpml5_writes_when_the_menus_tab_renders(): void {
		$result = $this->request( self::MENUS_TAB, false, true );

		self::assertNull( $result['redirect'] );
		self::assertNull( $result['died'] );
		self::assertGreaterThan( 0, $result['html_bytes'], 'the page did not render' );
		self::assertSame( $this->isWpml6(), $this->brokenItemIsInTheMenu() );
	}

	public function test_guard_covers_the_menus_tab(): void {
		$before = $this->snapshot();

		$result = $this->request( self::MENUS_TAB, true, true );

		$this->assertTabIsGuarded( $result );
		self::assertSame( $before, $this->snapshot() );
	}

	/**
	 * Without the Dashboard tab, WPML opens Menus when the address names no tab.
	 * That is so for a user who holds only the Menus Sync capability, and on a
	 * Blog licence.
	 */
	public function test_control_only_wpml5_writes_when_the_page_opens_on_the_menus_tab(): void {
		$this->request( self::NO_TAB, false, true, $this->syncOnlyUser() );

		self::assertSame( $this->isWpml6(), $this->brokenItemIsInTheMenu() );
	}

	public function test_guard_covers_the_page_that_opens_on_the_menus_tab(): void {
		$user   = $this->syncOnlyUser();
		$before = $this->snapshot();

		$result = $this->request( self::NO_TAB, true, true, $user );

		$this->assertTabIsGuarded( $result );
		self::assertSame( $before, $this->snapshot() );
	}

	/**
	 * Addresses that WordPress routes to the Menus tab like the plain one.
	 *
	 * @return array<string, array{string}>
	 */
	public static function otherAddressProvider(): array {
		return array(
			'no admin header' => array( self::MENUS_TAB . '&noheader=1' ),
			'leading slash'   => array( 'page=/tm/menu/main.php&tab=menus' ),
			'trailing slash'  => array( 'page=tm/menu/main.php/&tab=menus' ),
		);
	}

	#[DataProvider( 'otherAddressProvider' )]
	public function test_control_only_wpml5_writes_on_the_other_addresses( string $query ): void {
		$result = $this->request( $query, false, true );

		self::assertGreaterThan( 0, $result['html_bytes'], 'the page did not render' );
		self::assertSame( $this->isWpml6(), $this->brokenItemIsInTheMenu() );
	}

	#[DataProvider( 'otherAddressProvider' )]
	public function test_guard_covers_the_other_addresses( string $query ): void {
		$before = $this->snapshot();

		$result = $this->request( $query, true, true );

		$this->assertTabIsGuarded( $result );
		self::assertSame( $before, $this->snapshot() );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function otherTabProvider(): array {
		return array(
			'Dashboard'                   => array( self::NO_TAB ),
			'Dashboard, no admin header'  => array( self::NO_TAB . '&noheader=1' ),
			'Dashboard, slash'            => array( 'page=/tm/menu/main.php' ),
			'Strings'                     => array( self::NO_TAB . '&tab=strings' ),
			'Taxonomy'                    => array( self::NO_TAB . '&tab=taxonomy' ),
			'Taxonomy, no admin header'   => array( self::NO_TAB . '&tab=taxonomy&noheader=1' ),
		);
	}

	#[DataProvider( 'otherTabProvider' )]
	public function test_guard_leaves_the_other_tabs_alone( string $query ): void {
		$result = $this->request( $query, true, true );

		self::assertNull( $result['died'] );
		self::assertGreaterThan( 0, $result['html_bytes'], 'the page did not render' );
		self::assertSame( '1', $result['autocommit_render'] );
	}

	/**
	 * WPML keeps the preview tree in a transient. Without it, the Sync request,
	 * which has no guard, builds the tree again and repairs the menus.
	 */
	#[DataProvider( 'previewProvider' )]
	public function test_guard_keeps_the_preview_for_the_sync_request( string $query, bool $render ): void {
		if ( self::MENUS_TAB === $query && $this->isWpml6() ) {
			self::markTestSkipped( 'WPML 6 builds no preview on this tab' );
		}
		delete_transient( 'wpml_menu_sync_menu_1' );

		$this->request( $query, true, $render );

		wp_cache_flush();
		$tree = get_transient( 'wpml_menu_sync_menu_1' );
		self::assertIsArray( $tree, 'the rollback took the preview with it' );
		self::assertArrayHasKey( $this->menu_id, $tree );
	}

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function previewProvider(): array {
		return array(
			'old address' => array( self::SYNC_SCREEN, false ),
			'Menus tab'   => array( self::MENUS_TAB, true ),
		);
	}

	/**
	 * WPML 6 writes nothing on the tab, so there the guard stays out of the way.
	 *
	 * @param array<string, mixed> $result
	 */
	private function assertTabIsGuarded( array $result ): void {
		self::assertNull( $result['redirect'] );
		self::assertNull( $result['died'], 'the guard blocked the screen instead of protecting it' );
		self::assertGreaterThan( 0, $result['html_bytes'], 'the page did not render' );
		self::assertSame( $this->isWpml6() ? '1' : '0', $result['autocommit_render'] );
		self::assertSame( '1', $result['autocommit_after'], 'the guard did not end its transaction' );
	}

	private function isWpml6(): bool {
		return 'wpml6' === PluginCopy::fromEnvironment()->profile();
	}

	private function syncOnlyUser(): int {
		$this->sync_only_user = (int) wp_insert_user( array(
			'user_login' => 'sync-only',
			'user_pass'  => wp_generate_password(),
			'role'       => 'editor',
		) );
		$user = new \WP_User( $this->sync_only_user );
		$user->add_cap( 'translate' );
		$user->add_cap( 'wpml_manage_wp_menus_sync' );

		return $this->sync_only_user;
	}

	/**
	 * @return array{redirect: string|null, died: string|null, init_done: bool, autocommit: string|null, html_bytes: int, autocommit_render: string|null, autocommit_after: string|null}
	 */
	private function request( string $query, bool $guard, bool $render = false, int $user = 1 ): array {
		$command = array( PHP_BINARY, __DIR__ . '/Support/admin-request.php', $query, $guard ? '1' : '0', $render ? '1' : '0', (string) $user );
		exec( implode( ' ', array_map( 'escapeshellarg', $command ) ) . ' 2>&1', $output, $exit );

		$result = preg_match( '/^RESULT (\{.*\})$/m', implode( "\n", $output ), $m ) ? json_decode( $m[1], true ) : null;
		self::assertSame( 0, $exit, implode( "\n", $output ) );
		self::assertIsArray( $result, implode( "\n", $output ) );
		self::assertTrue( $result['init_done'] || null !== $result['died'], 'the request broke before WPML ran, see the debug.log of the profile' );

		return $result;
	}

	private function brokenItemIsInTheMenu(): bool {
		global $wpdb;

		return 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE object_id = %d", $this->broken_item ) );
	}

	/**
	 * Four tables WPML's menu repairs write to. Of `posts`, only id, status, parent and order.
	 *
	 * @return array<string, list<array<string, string|null>>>
	 */
	private function snapshot(): array {
		global $wpdb;

		return array(
			'relationships' => $wpdb->get_results( "SELECT * FROM {$wpdb->term_relationships} ORDER BY object_id, term_taxonomy_id", ARRAY_A ),
			'postmeta'      => $wpdb->get_results( "SELECT * FROM {$wpdb->postmeta} ORDER BY meta_id", ARRAY_A ),
			'posts'         => $wpdb->get_results( "SELECT ID, post_status, post_parent, menu_order FROM {$wpdb->posts} ORDER BY ID", ARRAY_A ),
			'translations'  => $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}icl_translations ORDER BY translation_id", ARRAY_A ),
		);
	}
}
