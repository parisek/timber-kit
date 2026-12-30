<?php

declare(strict_types=1);

namespace Tests\Wpml;

use PHPUnit\Framework\TestCase;
use Tests\Wpml\Support\KnownKitDefect;
use Tests\Wpml\Support\PluginCopy;

/**
 * The guard against real WPML: each case is one wp-admin request in its own
 * process (Support/admin-request.php).
 *
 * Not a WP_UnitTestCase: the child process reads what this one committed, so
 * the rows cannot live in a transaction that is rolled back.
 */
class MenuSyncReadOnlyTest extends TestCase {

	use KnownKitDefect;

	private const SYNC_SCREEN = 'page=sitepress-multilingual-cms/menu/menu-sync/menus-sync.php';
	private const MENUS_TAB   = 'page=tm/menu/main.php&tab=menus';

	private int $menu_id = 0;

	private int $broken_item = 0;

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
		self::assertSame( 'wpml6' === PluginCopy::fromEnvironment()->profile(), $this->brokenItemIsInTheMenu() );
	}

	public function test_guard_covers_the_menus_tab(): void {
		$before = $this->snapshot();

		$result = $this->request( self::MENUS_TAB, true, true );

		self::assertNull( $result['redirect'] );
		self::assertGreaterThan( 0, $result['html_bytes'], 'the page did not render' );
		$this->knownKitDefect(
			'MenuSyncReadOnly does not know the Menus tab (page=tm/menu/main.php&tab=menus), so WPML 5.4 repairs menus on a page load again.',
			array( 'wpml5' ),
			fn() => self::assertSame( $before, $this->snapshot() )
		);
	}

	/**
	 * @return array{redirect: string|null, died: string|null, init_done: bool, autocommit: string|null, html_bytes: int, autocommit_after: string|null}
	 */
	private function request( string $query, bool $guard, bool $render = false ): array {
		$command = array( PHP_BINARY, __DIR__ . '/Support/admin-request.php', $query, $guard ? '1' : '0', $render ? '1' : '0' );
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
