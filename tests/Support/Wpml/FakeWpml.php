<?php

declare(strict_types=1);

namespace Tests\Support\Wpml;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;

/**
 * WPML for the unit suite: languages and translation groups in memory, behind
 * the public hooks the kit uses.
 *
 * {@see WpmlContract} holds it to the answers of real WPML, for the calls listed
 * there. Taxonomies are not in the contract. Before a test relies on any other
 * answer, add that answer to the contract.
 */
final class FakeWpml {

	private const NATIVE_NAMES = array(
		'cs' => 'Čeština',
		'de' => 'Deutsch',
		'en' => 'English',
		'it' => 'Italiano',
		'sk' => 'Slovenčina',
	);

	private string $current;

	/**
	 * Translation groups: trid => element type and ids by language.
	 *
	 * @var array<int, array{type: string, ids: array<string, int>}>
	 */
	private array $groups = array();

	/**
	 * @param list<string> $languages
	 */
	private function __construct( private readonly string $default, private readonly array $languages ) {
		$this->current = $default;
	}

	/**
	 * Answers WPML's hooks until Brain\Monkey is torn down.
	 *
	 * @param list<string> $languages
	 */
	public static function install( string $default = 'cs', array $languages = array( 'cs', 'en' ) ): self {
		$fake = new self( $default, $languages );

		foreach ( array(
			'wpml_active_languages'         => fn(): array => $fake->activeLanguages(),
			'wpml_current_language'         => fn(): string => $fake->current,
			'wpml_default_language'         => fn(): string => $fake->default,
			'wpml_object_id'                => fn( $id, string $type = 'post', bool $original = false, ?string $language = null ): ?int => $fake->objectId( (int) $id, $type, $original, $language ),
			'wpml_element_trid'             => fn( $empty, $id, string $type = 'post_post' ): ?string => $fake->trid( (int) $id, $type ),
			'wpml_get_element_translations' => fn( $empty, $trid ): array => $fake->translations( (int) $trid ),
			'wpml_post_language_details'    => fn( $empty, $id = 0 ): array|\WP_Error => $fake->postLanguage( (int) $id ),
		) as $hook => $answer ) {
			Filters\expectApplied( $hook )->zeroOrMoreTimes()->andReturnUsing( $answer );
		}
		Actions\expectDone( 'wpml_switch_language' )->zeroOrMoreTimes()->whenHappen(
			fn( ?string $language = null ) => $fake->switchTo( $language ?? $fake->default )
		);

		return $fake;
	}

	/**
	 * Makes the elements translations of each other. The group's source is the
	 * default language.
	 *
	 * @param string             $element_type WPML's prefixed type: `post_page`, `tax_category`, `post_attachment`.
	 * @param array<string, int> $ids          Language => id.
	 * @return int The trid.
	 */
	public function link( string $element_type, array $ids ): int {
		$trid                  = count( $this->groups ) + 1;
		$this->groups[ $trid ] = array(
			'type' => $element_type,
			'ids'  => $ids,
		);

		return $trid;
	}

	/**
	 * An inactive language changes nothing, as in WPML.
	 */
	public function switchTo( string $language ): void {
		if ( in_array( $language, $this->languages, true ) ) {
			$this->current = $language;
		}
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function activeLanguages(): array {
		$languages = array();
		foreach ( $this->languages as $code ) {
			$languages[ $code ] = array(
				'code'          => $code,
				'language_code' => $code,
				'native_name'   => self::NATIVE_NAMES[ $code ] ?? $code,
				'active'        => $code === $this->current ? '1' : 0,
				'url'           => 'https://example.test/' . ( $code === $this->default ? '' : $code . '/' ),
			);
		}

		return $languages;
	}

	private function objectId( int $id, string $type, bool $original, ?string $language ): ?int {
		if ( 0 === $id ) {
			return null;
		}
		if ( ! $this->isKnown( $type ) ) {
			return $id;
		}

		$trid = $this->trid( $id, $this->isTaxonomy( $type ) ? "tax_$type" : "post_$type" );
		$ids  = null === $trid ? array() : $this->groups[ (int) $trid ]['ids'];

		return $ids[ $language ?? $this->current ] ?? ( $original ? $id : null );
	}

	/**
	 * WPML hands back the id of a type that is not registered. The fake knows
	 * core's types and the types of its groups.
	 */
	private function isKnown( string $type ): bool {
		return in_array( $type, array( 'any', 'post', 'page', 'attachment', 'category', 'post_tag', 'nav_menu' ), true )
			|| in_array( "post_$type", array_column( $this->groups, 'type' ), true )
			|| $this->isTaxonomy( $type );
	}

	private function isTaxonomy( string $type ): bool {
		return in_array( $type, array( 'category', 'post_tag', 'nav_menu' ), true )
			|| in_array( "tax_$type", array_column( $this->groups, 'type' ), true );
	}

	/**
	 * Post ids are unique across post types, so WPML finds a post under any of
	 * them. A term is found under its own taxonomy only.
	 */
	private function trid( int $id, string $type ): ?string {
		$is_post = str_starts_with( $type, 'post_' );
		foreach ( $this->groups as $trid => $group ) {
			$matches = $is_post ? str_starts_with( $group['type'], 'post_' ) : $group['type'] === $type;
			if ( $matches && in_array( $id, $group['ids'], true ) ) {
				return (string) $trid;
			}
		}

		return null;
	}

	/**
	 * @return array<string, object>
	 */
	private function translations( int $trid ): array {
		$group        = $this->groups[ $trid ] ?? array( 'type' => '', 'ids' => array() );
		$translations = array();
		foreach ( $group['ids'] as $language => $id ) {
			$is_source                 = $language === $this->default;
			$translations[ $language ] = (object) array(
				'trid'                 => (string) $trid,
				'language_code'        => $language,
				'element_id'           => (string) $id,
				'source_language_code' => $is_source ? null : $this->default,
				'element_type'         => $group['type'],
				'original'             => $is_source ? '1' : '0',
			);
		}

		return $translations;
	}

	/**
	 * @return array{language_code: string, different_language: bool}|\WP_Error
	 */
	private function postLanguage( int $id ): array|\WP_Error {
		$found = null;
		foreach ( $this->groups as $group ) {
			if ( str_starts_with( $group['type'], 'post_' ) ) {
				$found ??= array_search( $id, $group['ids'], true ) ?: null;
			}
		}

		if ( null === $found ) {
			return new \WP_Error( 'missing_id', 'Missing post ID' );
		}

		return array(
			'language_code'      => $found,
			'different_language' => $found !== $this->current,
		);
	}
}
