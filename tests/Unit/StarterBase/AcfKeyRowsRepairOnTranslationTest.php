<?php

declare(strict_types=1);

namespace Tests\Unit\StarterBase;

use Brain\Monkey\Functions;
use Parisek\TimberKit\StarterBase;
use Tests\Unit\StarterBaseTestCase;

/**
 * Covers the `$acf_key_rows_repair_on_translation` flag (default on): hook
 * wiring inside registerMiscHooks() and the wpml_pro_translation_completed
 * callback that adds missing ACF key rows to the finished translation.
 *
 * Why it matters: translations delivered by WPML's Advanced Translation Editor
 * were measured carrying values without their `_<name>` key rows, and
 * Helpers::formatFields() does not return such a value.
 */
class AcfKeyRowsRepairOnTranslationTest extends StarterBaseTestCase {

	private function invokeRegisterMiscHooks( StarterBase $instance ): void {
		$method = ( new \ReflectionClass( StarterBase::class ) )->getMethod( 'registerMiscHooks' );
		$method->invoke( $instance );
	}

	private function bareInstance( ?bool $flag = null ): StarterBase {
		$instance = ( new \ReflectionClass( StarterBase::class ) )->newInstanceWithoutConstructor();
		if ( null !== $flag ) {
			( new \ReflectionClass( StarterBase::class ) )->getProperty( 'acf_key_rows_repair_on_translation' )->setValue( $instance, $flag );
		}
		return $instance;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function actionsAfterRegister( StarterBase $instance ): array {
		$actions = [];
		Functions\when( 'add_filter' )->justReturn( true );
		Functions\when( 'add_action' )->alias( function ( $hook, $callback, ...$rest ) use ( &$actions ) {
			$actions[ $hook ] = $callback;
		} );
		$this->invokeRegisterMiscHooks( $instance );
		return $actions;
	}

	public function test_wired_by_default(): void {
		$instance = $this->bareInstance();

		$actions = $this->actionsAfterRegister( $instance );

		$this->assertSame( [ $instance, 'acf_key_rows_repair_on_translation' ], $actions['wpml_pro_translation_completed'] );
	}

	public function test_not_wired_when_project_opts_out(): void {
		$this->assertArrayNotHasKey( 'wpml_pro_translation_completed', $this->actionsAfterRegister( $this->bareInstance( false ) ) );
	}

	public function test_callback_repairs_the_translated_post(): void {
		Functions\when( 'acf_get_field_groups' )->justReturn( [ [ 'key' => 'group_review' ] ] );
		Functions\when( 'acf_get_fields' )->justReturn( [ [ 'name' => 'date', 'key' => 'field_review_date' ] ] );
		Functions\when( 'get_post_meta' )->justReturn( [ 'date' => [ '3.7.2025' ] ] );
		$written = [];
		Functions\when( 'add_post_meta' )->alias( function ( ...$args ) use ( &$written ) {
			$written[] = $args;
			return 1;
		} );
		Functions\when( 'clean_post_cache' )->justReturn( null );

		$this->bareInstance( true )->acf_key_rows_repair_on_translation( '88', [], null );

		$this->assertSame( [ [ 88, '_date', 'field_review_date', true ] ], $written );
	}

	public function test_callback_ignores_a_non_numeric_post_id(): void {
		Functions\expect( 'add_post_meta' )->never();

		$this->bareInstance( true )->acf_key_rows_repair_on_translation( null );
		$this->addToAssertionCount( 1 );
	}
}
