<?php

declare(strict_types=1);

namespace Tests\Wpml;

/**
 * A translation job from the package to the saved translation, with ACF fields
 * on the source page.
 */
class TranslationJobTest extends WpmlTestCase {

	/** @var array<string, mixed> */
	private array $tm_settings = array();

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( 1 );

		acf_add_local_field_group( array(
			'key'      => 'group_tk_job',
			'title'    => 'Job',
			'fields'   => array(
				array( 'key' => 'field_tk_heading', 'name' => 'heading', 'type' => 'text', 'wpml_cf_preferences' => WPML_TRANSLATE_CUSTOM_FIELD ),
				array( 'key' => 'field_tk_perex', 'name' => 'perex', 'type' => 'text', 'wpml_cf_preferences' => WPML_TRANSLATE_CUSTOM_FIELD ),
				array( 'key' => 'field_tk_cta', 'name' => 'cta', 'type' => 'link', 'wpml_cf_preferences' => WPML_TRANSLATE_CUSTOM_FIELD ),
			),
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ),
		) );

		// What a field-group save leaves in WPML's settings. They live in memory, outside the transaction.
		global $iclTranslationManagement;
		$this->tm_settings = $iclTranslationManagement->settings;
		foreach ( array( 'heading', 'perex', 'cta' ) as $name ) {
			$iclTranslationManagement->settings['custom_fields_translation'][ $name ]       = WPML_TRANSLATE_CUSTOM_FIELD;
			$iclTranslationManagement->settings['custom_fields_translation'][ '_' . $name ] = WPML_COPY_CUSTOM_FIELD;
		}
	}

	public function tear_down(): void {
		if ( array() !== $this->tm_settings ) {
			$GLOBALS['iclTranslationManagement']->settings = $this->tm_settings;
			acf_remove_local_field_group( 'group_tk_job' );
		}
		parent::tear_down();
	}

	/**
	 * An empty `target` in an ACF link reaches the job as a field of its own.
	 */
	public function test_empty_field_is_copy_only(): void {
		$this->bootKit();

		$contents = $this->package( $this->sourcePage() );

		self::assertSame( 1, (int) $contents['field-heading-0']['translate'] );
		self::assertSame( 1, (int) $contents['field-cta-0-title']['translate'] );
		self::assertSame( 0, (int) $contents['field-cta-0-target']['translate'] );
		self::assertSame( 0, (int) $contents['excerpt']['translate'] );
	}

	public function test_control_without_the_flag_it_is_translatable(): void {
		$this->bootKit( array( 'wpml_skip_empty_translation_job_fields' => false ) );

		$contents = $this->package( $this->sourcePage() );

		self::assertSame( 1, (int) $contents['field-cta-0-target']['translate'] );
		self::assertSame( 1, (int) $contents['excerpt']['translate'] );
	}

	/**
	 * A field that is empty as a whole never needs the kit.
	 */
	public function test_wpml_leaves_out_an_empty_field(): void {
		$this->bootKit( array( 'wpml_skip_empty_translation_job_fields' => false ) );

		self::assertArrayNotHasKey( 'field-perex-0', $this->package( $this->sourcePage() ) );
	}

	public function test_completion_hook_passes_the_id(): void {
		$this->bootKit();
		$calls = array();
		add_action( 'wpml_pro_translation_completed', static function ( ...$args ) use ( &$calls ): void {
			$calls[] = $args;
		}, 10, 3 );

		$en = $this->translate( $this->sourcePage() );

		self::assertCount( 1, $calls );
		self::assertSame( $en, (int) $calls[0][0] );
		self::assertSame( 'Heading', get_post_meta( $en, 'heading', true ) );
	}

	public function test_key_rows_exist_after_the_job(): void {
		$this->bootKit();

		$en = $this->translate( $this->sourcePage() );

		self::assertSame( 'field_tk_heading', get_post_meta( $en, '_heading', true ) );
	}

	public function test_repair_adds_a_deleted_row(): void {
		$this->bootKit();
		$this->loseTheKeyRow();

		$en = $this->translate( $this->sourcePage() );

		self::assertSame( 'field_tk_heading', get_post_meta( $en, '_heading', true ) );
	}

	public function test_control_without_the_repair_the_row_stays_lost(): void {
		$this->bootKit( array( 'acf_key_rows_repair_on_translation' => false ) );
		$this->loseTheKeyRow();

		$en = $this->translate( $this->sourcePage() );

		self::assertSame( '', get_post_meta( $en, '_heading', true ) );
	}

	private function loseTheKeyRow(): void {
		add_action( 'wpml_pro_translation_completed', static function ( $post_id ): void {
			delete_post_meta( (int) $post_id, '_heading' );
		}, 1 );
	}

	private function sourcePage(): int {
		$cs = $this->createTranslated( 'page', array( 'cs' => 'Obsah' ) )['cs'];
		update_field( 'field_tk_heading', 'Nadpis', $cs );
		update_field( 'field_tk_perex', '', $cs );
		update_field( 'field_tk_cta', array( 'title' => 'Odkaz', 'url' => 'https://example.org/x/', 'target' => '' ), $cs );

		return $cs;
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function package( int $post_id ): array {
		return ( new \WPML_Element_Translation_Package() )->create_translation_package( get_post( $post_id ), true )['contents'];
	}

	/**
	 * Sends the page to translation and completes the job.
	 *
	 * @return int The English post.
	 */
	private function translate( int $post_id ): int {
		$batch = new \WPML_TM_Translation_Batch(
			array( new \WPML_TM_Translation_Batch_Element( $post_id, 'post', 'cs', array( 'en' => 1 ) ) ),
			'timber-kit-test',
			array( 'en' => 1 )
		);
		$jobs  = wpml_load_core_tm()->send_jobs( $batch );
		self::assertCount( 1, $jobs, 'WPML did not create the job' );

		$translated = array( 'title' => 'Title en', 'body' => 'Content', 'field-heading-0' => 'Heading' );
		$fields     = array();
		foreach ( wpml_load_core_tm()->get_translation_job( $jobs[0] )->elements as $element ) {
			if ( $element->field_translate ) {
				$fields[ $element->field_type ] = array(
					'data'       => $translated[ $element->field_type ] ?? '',
					'finished'   => 1,
					'tid'        => $element->tid,
					'field_type' => $element->field_type,
					'format'     => $element->field_format,
				);
			}
		}
		self::assertArrayHasKey( 'field-heading-0', $fields );
		self::assertNotFalse( wpml_tm_save_data( array( 'job_id' => $jobs[0], 'complete' => 1, 'fields' => $fields ), false ) );

		$en = apply_filters( 'wpml_object_id', $post_id, 'page', false, 'en' );
		self::assertNotNull( $en, 'the job left no English page' );
		wp_cache_flush();

		return (int) $en;
	}
}
