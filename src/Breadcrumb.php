<?php
declare(strict_types=1);

namespace Parisek\TimberKit;

/**
 * Builds breadcrumb data for the current WordPress query state.
 *
 * Returns an array of typed items `[{type, url, title, …extras}]`, with
 * `type` discriminating which strategy produced the item ('home', 'item',
 * '404', 'search', 'date_year', 'date_month', 'date_day', 'author',
 * 'pagination'). After `hydrate()`, every item has a populated `title`
 * suitable for direct Twig consumption.
 *
 * Configure via constructor:
 * ```
 * $bc = new Breadcrumb([
 *     'menu_name'             => 'main-menu',
 *     'list_page_map'         => ['post' => 'article_list'],
 *     'menu_trail_post_types' => null,
 *     'include_pagination'    => false,
 *     'options_post_id'       => 'mytheme_settings',
 *     'labels'                => [
 *         'home'       => _x('Home', 'theme', 'theme'),
 *         '404'        => _x('Page not found', 'theme', 'theme'),
 *         'search'     => _x('Search: %s', 'theme', 'theme'),
 *         'pagination' => _x('Page %d', 'theme', 'theme'),
 *         'author'     => _x('Author: %s', 'theme', 'theme'),
 *     ],
 * ]);
 * $items = $bc->get();
 * ```
 *
 * Translation strategy: this class is text-domain agnostic. The `labels`
 * array carries pre-translated strings supplied by the calling project.
 * Defaults are English raw strings — graceful degradation when a project
 * forgets to configure labels.
 */
class Breadcrumb {

	/** @var string Nav menu location for menu-trail strategy */
	protected string $menu_name = 'main-menu';

	/** @var array<string, string> Post type → ACF option key for "listing page" injection */
	protected array $list_page_map = [];

	/** @var array<int, string>|null Post types eligible for menu-trail; null = auto-detect hierarchical */
	protected ?array $menu_trail_post_types = null;

	/** @var bool Whether to add "Page N" item on paginated views */
	protected bool $include_pagination = false;

	/**
	 * ACF storage namespace holding the `links` group that `list_page_map`
	 * indexes into.
	 *
	 * Defaults to ACF's own `'option'` store. A theme that registers its
	 * options page under a namespace (`$options_pages` entry with an explicit
	 * `post_id`, e.g. `'mytheme_settings'`) MUST pass that namespace here, or
	 * the listing step is silently dropped from every singular breadcrumb:
	 * the values are written to one store and read from another, `get_field()`
	 * returns null, and `build_for_singular()` simply appends no item. Nothing
	 * errors. {@see StarterBase::timber_context()} wires this automatically.
	 *
	 * @var string
	 */
	protected string $options_post_id = 'option';

	/** @var array{'home': string, '404': string, 'search': string, 'pagination': string, 'author': string} Label dict; pre-translated by the caller */
	protected array $labels = [
		'home'       => 'Home',
		'404'        => 'Page not found',
		'search'     => 'Search: %s',
		'pagination' => 'Page %d',
		'author'     => 'Author: %s',
	];

	/**
	 * @param array<string, mixed> $config Optional config overriding default property values.
	 */
	public function __construct( array $config = [] ) {
		foreach ( $config as $key => $value ) {
			if ( property_exists( $this, $key ) ) {
				$this->$key = $value;
			}
		}
	}

	/**
	 * Build the breadcrumb item array for the current WordPress query state.
	 *
	 * Routing order:
	 * 1. `timber_kit_breadcrumb_skip` filter — return [] immediately if true.
	 * 2. Front page (non-paged) — return [].
	 * 3. Dispatch to the matching strategy via match(true).
	 * 4. Optionally append a pagination item when include_pagination is set.
	 * 5. `timber_kit_breadcrumb_items` filter — modify the structured item array.
	 * 6. hydrate() — resolve titles and apply `timber_kit_breadcrumb_labels`.
	 *
	 * @return array<int, array<string, mixed>> Typed items with hydrated titles.
	 */
	public function get(): array {
		if ( apply_filters( 'timber_kit_breadcrumb_skip', false, $GLOBALS['wp_query'] ?? null ) ) {
			return [];
		}

		if ( is_front_page() && ! is_paged() ) {
			return [];
		}

		$home = $this->build_home_item();

		$items = match ( true ) {
			is_404()                              => $this->build_for_404(),
			is_search()                           => $this->build_for_search(),
			is_date()                             => $this->build_for_date_archive(),
			is_author()                           => $this->build_for_author_archive(),
			is_post_type_archive()                => $this->build_for_post_type_archive(),
			is_tax() || is_category() || is_tag() => $this->build_for_taxonomy(),
			is_singular()                         => $this->build_for_singular(),
			default                               => [],
		};

		if ( $this->include_pagination && is_paged() ) {
			$items[] = $this->build_pagination_item();
		}

		$all = array_values( array_merge( [ $home ], $items ) );

		/** @var array<int, array<string, mixed>> $all */
		$all = apply_filters( 'timber_kit_breadcrumb_items', $all, $this );

		return $this->hydrate( $all );
	}

	/**
	 * Build the home breadcrumb item. Always the first item in the trail.
	 *
	 * @return array{type: string, url: string}
	 */
	protected function build_home_item(): array {
		return [
			'type' => 'home',
			'url'  => home_url( '/' ),
		];
	}

	/**
	 * Build breadcrumb items for a 404 page.
	 *
	 * @return array<int, array{type: string}>
	 */
	protected function build_for_404(): array {
		return [ [ 'type' => '404' ] ];
	}

	/**
	 * Build breadcrumb items for a search results page.
	 *
	 * @return array<int, array{type: string, query: string, url: string}>
	 */
	protected function build_for_search(): array {
		return [
			[
				'type'  => 'search',
				// Twig escapes it when the flag is on; the default is already escaped.
				'query' => Helpers::twigAutoescape() ? get_search_query( false ) : get_search_query(),
				'url'   => get_search_link(),
			],
		];
	}

	/**
	 * Build breadcrumb items for an author archive page.
	 *
	 * @return array<int, array{type: string, display_name: string, url: string}>
	 */
	protected function build_for_author_archive(): array {
		$author = get_queried_object();
		if ( ! $author || ! isset( $author->display_name, $author->ID ) ) {
			return [];
		}
		return [
			[
				'type'         => 'author',
				'display_name' => (string) $author->display_name,
				'url'          => get_author_posts_url( (int) $author->ID ),
			],
		];
	}

	/**
	 * Build breadcrumb items for a date archive (year / month / day).
	 *
	 * Year linked when month follows; month linked when day follows; day is
	 * always the leaf (no url). Each item carries the date components needed
	 * for hydrate() to format the title.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function build_for_date_archive(): array {
		$year  = (int) get_query_var( 'year' );
		$month = (int) get_query_var( 'monthnum' );
		$day   = (int) get_query_var( 'day' );

		if ( $year <= 0 ) {
			return [];
		}

		$items = [];

		if ( $month > 0 ) {
			$items[] = [
				'type' => 'date_year',
				'year' => $year,
				'url'  => get_year_link( $year ),
			];

			if ( $day > 0 ) {
				$items[] = [
					'type'  => 'date_month',
					'year'  => $year,
					'month' => $month,
					'url'   => get_month_link( $year, $month ),
				];
				$items[] = [
					'type'  => 'date_day',
					'year'  => $year,
					'month' => $month,
					'day'   => $day,
				];
			} else {
				$items[] = [
					'type'  => 'date_month',
					'year'  => $year,
					'month' => $month,
					'url'   => null,
				];
			}
		} else {
			$items[] = [
				'type' => 'date_year',
				'year' => $year,
				'url'  => null,
			];
		}

		return $items;
	}

	/**
	 * Build breadcrumb items for a post type archive page.
	 *
	 * @return array<int, array{type: string, title: string, url: string}>
	 */
	protected function build_for_post_type_archive(): array {
		$post_type = get_query_var( 'post_type' );
		if ( is_array( $post_type ) ) {
			$post_type = reset( $post_type );
		}
		if ( ! $post_type || ! is_string( $post_type ) ) {
			return [];
		}

		$cpt = get_post_type_object( $post_type );
		if ( ! $cpt || ! isset( $cpt->labels->archives ) ) {
			return [];
		}

		$url = get_post_type_archive_link( $post_type );
		if ( ! is_string( $url ) ) {
			return [];
		}

		return [
			[
				'type'  => 'item',
				'title' => (string) $cpt->labels->archives,
				'url'   => $url,
			],
		];
	}

	/**
	 * Build breadcrumb items for a taxonomy term archive page.
	 *
	 * For hierarchical taxonomies, prepends ancestor terms (root to leaf).
	 * `get_term_link()` returning `WP_Error` is guarded — item still added
	 * with `url => null` (the leaf term is the current page anyway).
	 *
	 * @return array<int, array{type: string, title: string, url: string|null}>
	 */
	protected function build_for_taxonomy(): array {
		$term = get_queried_object();
		if ( ! $term || ! isset( $term->term_id, $term->name, $term->taxonomy ) ) {
			return [];
		}

		$items = [];

		if ( is_taxonomy_hierarchical( $term->taxonomy ) ) {
			$ancestor_ids = get_ancestors( (int) $term->term_id, $term->taxonomy, 'taxonomy' );
			$ancestor_ids = array_reverse( $ancestor_ids );
			foreach ( $ancestor_ids as $ancestor_id ) {
				$ancestor = get_term( $ancestor_id, $term->taxonomy );
				if ( ! $ancestor || is_wp_error( $ancestor ) ) {
					continue;
				}
				$ancestor_url = get_term_link( $ancestor );
				$items[] = [
					'type'  => 'item',
					'title' => (string) $ancestor->name,
					'url'   => is_string( $ancestor_url ) ? $ancestor_url : null,
				];
			}
		}

		$term_url = get_term_link( $term );
		$items[] = [
			'type'  => 'item',
			'title' => (string) $term->name,
			'url'   => is_string( $term_url ) ? $term_url : null,
		];

		return $items;
	}

	/**
	 * Walk the configured nav menu for the queried page's parent chain.
	 *
	 * Returns items in root-to-leaf order, excluding the current page (the
	 * caller appends current as a separate item). Each item has shape
	 * `{type: 'item', title, url}`.
	 *
	 * WPML-aware: the queried object id is normalized via the `wpml_object_id`
	 * filter before menu lookup, so the chain is built from the menu items
	 * in the *active language* rather than the default language.
	 *
	 * @return array<int, array{type: string, title: string, url: string}>
	 */
	protected function by_menu_trail(): array {
		$resolved_menu = $this->menu_name;
		$breadcrumb_items = [];

		$locations = get_nav_menu_locations();
		if ( isset( $locations[ $resolved_menu ] ) ) {
			$resolved_menu = $locations[ $resolved_menu ];
		}

		$items = wp_get_nav_menu_items( $resolved_menu );
		if ( false === $items ) {
			return $breadcrumb_items;
		}

		$queried_id = (int) apply_filters( 'wpml_object_id', get_queried_object_id(), 'page' );

		$item = $this->get_menu_item( 'object_id', $queried_id, $items );
		if ( false === $item ) {
			return $breadcrumb_items;
		}

		$menu_item_objects = [ $item ];
		while ( 0 !== (int) $item->menu_item_parent ) {
			$item = $this->get_menu_item( 'ID', $item->menu_item_parent, $items );
			if ( false === $item ) {
				break;
			}
			$menu_item_objects[] = $item;
		}
		$menu_item_objects = array_reverse( $menu_item_objects );

		foreach ( $menu_item_objects as $menu_item ) {
			if ( ! isset( $menu_item->url ) || empty( $menu_item->url ) || '#' === $menu_item->url ) {
				continue;
			}
			if ( $menu_item->url === get_permalink() ) {
				continue;
			}
			$breadcrumb_items[] = [
				'type'  => 'item',
				'title' => (string) $menu_item->title,
				'url'   => (string) $menu_item->url,
			];
		}

		/** @var array<int, array<string, string>> $breadcrumb_items */
		$breadcrumb_items = apply_filters(
			'timber_kit_breadcrumb_menu_trail',
			$breadcrumb_items,
			$this->menu_name
		);

		return $breadcrumb_items;
	}

	/**
	 * Build a chain of items from the current post's `post_parent` ancestors.
	 *
	 * Returns items in root-to-leaf order, excluding the current post itself.
	 *
	 * @return array<int, array{type: string, title: string, url: string}>
	 */
	protected function build_ancestors_chain(): array {
		$current_post = get_post();
		$ancestors = get_post_ancestors( $current_post );
		$ancestors = array_reverse( $ancestors );

		$items = [];
		foreach ( $ancestors as $ancestor_id ) {
			$items[] = [
				'type'  => 'item',
				'title' => (string) get_the_title( $ancestor_id ),
				'url'   => (string) get_permalink( $ancestor_id ),
			];
		}
		return $items;
	}

	/**
	 * Resolve the ACF `links` option for list_page_map injection.
	 *
	 * Returns a normalized dict where each entry has `{id, title, url}`.
	 * Defensive against ACF being absent — returns `[]` without fatal.
	 * URLs are resolved through `wpml_object_id` so a Czech site rendering
	 * the English breadcrumb gets the English article-list page link.
	 *
	 * Reads from {@see $options_post_id}, NOT unconditionally from `'option'`.
	 * The two differ whenever a theme namespaces its options page, and the
	 * mismatch is invisible: `get_field()` returns null, the listing item is
	 * never appended, and the trail still renders — one step shorter.
	 *
	 * @return array<string, array{id: int, title: string, url: string}>
	 */
	protected function get_global_links(): array {
		if ( ! function_exists( 'get_field' ) ) {
			return [];
		}

		$data = [];
		$links = get_field( 'links', $this->options_post_id );

		if ( ! is_countable( $links ) ) {
			return $data;
		}

		foreach ( $links as $key => $item ) {
			if ( is_string( $item ) && ! empty( $item ) ) {
				$post_id = Helpers::urlToPostId( $item );
				if ( $post_id ) {
					$translated_id = $post_id;
					$data[ $key ] = [
						'id'    => $translated_id,
						'title' => '',
						'url'   => get_permalink( $translated_id ),
					];
				}
			} elseif ( is_array( $item ) && isset( $item['url'] ) ) {
				$post_id = Helpers::urlToPostId( $item['url'] );
				if ( $post_id ) {
					$translated_id = $post_id;
					$url = get_permalink( $translated_id );
				} else {
					$translated_id = 0;
					$url = $item['url'];
				}
				$data[ $key ] = [
					'id'    => $translated_id,
					'title' => $item['title'] ?? '',
					'url'   => $url,
				];
			}
		}

		return $data;
	}

	/**
	 * Build breadcrumb items for a singular page/post/CPT.
	 *
	 * Branches by post type:
	 * - `page`: menu-trail via configured nav menu, fallback to post_parent ancestors.
	 * - `post` (or post type in `list_page_map`): listing page + current title.
	 * - hierarchical CPT: menu-trail (if enabled) or post_parent ancestors.
	 * - flat CPT: just current title.
	 *
	 * All branches append the current post title as the leaf (no url).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function build_for_singular(): array {
		$post = get_queried_object();
		if ( ! $post || ! isset( $post->ID, $post->post_title ) ) {
			return [];
		}

		$post_type = get_post_type();
		$items = [];

		if ( 'page' === $post_type ) {
			$items = $this->by_menu_trail();
			if ( empty( $items ) ) {
				$items = $this->build_ancestors_chain();
			}
		} elseif ( isset( $this->list_page_map[ $post_type ] ) ) {
			$links = $this->get_global_links();
			$list_key = $this->list_page_map[ $post_type ];
			if ( isset( $links[ $list_key ]['url'], $links[ $list_key ]['title'] ) ) {
				$items[] = [
					'type'  => 'item',
					'title' => (string) $links[ $list_key ]['title'],
					'url'   => (string) $links[ $list_key ]['url'],
				];
			} else {
				$this->log_missing_listing_link( (string) $post_type, (string) $list_key );
			}
		} else {
			// CPT branch — hierarchical uses ancestors; flat uses only the title
			$is_hierarchical = is_post_type_hierarchical( $post_type );
			$menu_trail_eligible = null === $this->menu_trail_post_types
				? $is_hierarchical
				: in_array( $post_type, $this->menu_trail_post_types, true );

			if ( $menu_trail_eligible ) {
				$items = $this->by_menu_trail();
				if ( empty( $items ) && $is_hierarchical ) {
					$items = $this->build_ancestors_chain();
				}
			}
		}

		$items[] = [
			'type'  => 'item',
			'title' => (string) $post->post_title,
			'url'   => null,
		];

		return $items;
	}

	/**
	 * Whether diagnostics should be written. Follows WP_DEBUG.
	 *
	 * A method rather than an inline constant check so the reporting path can
	 * be exercised: the constant cannot be redefined within a test run.
	 */
	protected function debug_enabled(): bool {
		return \defined( 'WP_DEBUG' ) && WP_DEBUG;
	}

	/**
	 * Report a listing step that could not be built, under WP_DEBUG only.
	 *
	 * The step is dropped either way. Without this the drop is silent, and on a
	 * WPML + ACFML site its usual cause is invisible: the `links` option is
	 * translatable, so a language whose options were never saved reads null
	 * there while the default language renders the step fine. The language is
	 * logged because it is the diagnosis. Written to the error log, not raised
	 * as a notice, so a development site's rendered page does not change.
	 */
	protected function log_missing_listing_link( string $post_type, string $list_key ): void {
		if ( ! $this->debug_enabled() ) {
			return;
		}
		$lang = apply_filters( 'wpml_current_language', null );
		\error_log( \sprintf(
			'[timber_kit/breadcrumb] listing step dropped post_type=%s key=links.%s options=%s lang=%s — no url/title for this request; on a multilingual site, save the options in this language',
			$post_type,
			$list_key,
			$this->options_post_id,
			\is_string( $lang ) && '' !== $lang ? $lang : '-'
		) );
	}

	/**
	 * Build a pagination item for paged archive views.
	 *
	 * URL points to page 1 of the same archive (allows "back to first page").
	 *
	 * @return array{type: string, page: int, url: string}
	 */
	protected function build_pagination_item(): array {
		return [
			'type' => 'pagination',
			'page' => (int) get_query_var( 'paged' ),
			'url'  => get_pagenum_link( 1 ),
		];
	}

	/**
	 * Resolve `title` on every item using the configured labels.
	 *
	 * Each item's `type` discriminator selects the label template; structured
	 * extras (`query`, `page`, `year`, etc.) feed `sprintf()` placeholders.
	 * Items already carrying a `title` (type 'item') pass through unchanged.
	 *
	 * Labels are filterable via `timber_kit_breadcrumb_labels` for per-request
	 * customization (WPML language-aware overrides, per-page brand changes).
	 *
	 * @param array<int, array<string, mixed>> $items
	 * @return array<int, array<string, mixed>>
	 */
	protected function hydrate( array $items ): array {
		/** @var array<string, string> $labels */
		$labels = apply_filters( 'timber_kit_breadcrumb_labels', $this->labels, $items );

		foreach ( $items as &$item ) {
			$type = $item['type'] ?? 'item';
			$item['title'] = match ( $type ) {
				'home'       => $labels['home']       ?? 'Home',
				'404'        => $labels['404']        ?? 'Page not found',
				'search'     => sprintf( $labels['search']     ?? '%s', $item['query']        ?? '' ),
				'pagination' => sprintf( $labels['pagination'] ?? '%d', $item['page']         ?? 1  ),
				'author'     => Helpers::formatTitle( sprintf( $labels['author'] ?? '%s', $item['display_name'] ?? '' ) ),
				'date_year'  => (string) ( $item['year'] ?? '' ),
				'date_month' => wp_date( 'F', mktime( 0, 0, 0, $item['month'] ?? 1, 1, $item['year'] ?? (int) date( 'Y' ) ) ),
				'date_day'   => (string) ( $item['day']  ?? '' ),
				default      => is_string( $item['title'] ?? '' ) ? Helpers::formatTitle( $item['title'] ?? '' ) : $item['title'],
			};
		}
		unset( $item );

		return $items;
	}

	/**
	 * Find a menu item in an array of items by field-value match.
	 *
	 * Normalizes numeric values to int before strict comparison.
	 * `wp_get_nav_menu_items()` returns `object_id` and `menu_item_parent`
	 * as strings (post_meta is always stringified) while `ID` is int
	 * (from wp_posts) and `get_queried_object_id()` also returns int.
	 * Without this normalization `'42' === 42` is false and the menu
	 * lookup silently fails — breaking breadcrumbs for normal nav menus.
	 *
	 * @param string             $field     Property name to compare.
	 * @param mixed              $object_id Needle value.
	 * @param array<int, object> $items     Haystack of menu-item objects.
	 * @return object|false Matching item, or false if not found.
	 */
	protected function get_menu_item( string $field, mixed $object_id, array $items ): object|false {
		$needle = is_numeric( $object_id ) ? (int) $object_id : $object_id;
		foreach ( $items as $item ) {
			$haystack = is_numeric( $item->$field ) ? (int) $item->$field : $item->$field;
			if ( $haystack === $needle ) {
				return $item;
			}
		}
		return false;
	}
}
