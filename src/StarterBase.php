<?php

declare(strict_types=1);

/**
 * StarterBase — Configurable WordPress/Timber base class.
 *
 * @package Parisek\TimberKit
 */

namespace Parisek\TimberKit;

use Timber\Site;
use Timber\Timber;
use Twig\Environment;
use Twig\Runtime\EscaperRuntime;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\Extension\StringLoaderExtension;
use Twig\Extra\String\StringExtension;
use Symfony\Bridge\Twig\Extension\DumpExtension;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Parisek\TimberKit\Twig\UniqueIdExtension;
use Drupal\Component\Attribute\AttributeCollection;
use Parisek\Twig\AttributeExtension;
use Parisek\Twig\TypographyExtension;
use Parisek\TimberKit\BlockRenderer;
use Parisek\TimberKit\Wpml\CopyFields;
use Parisek\TimberKit\Wpml\MenuSyncReadOnly;
use Parisek\TimberKit\Breeze\AdParameters;
use Parisek\TimberKit\Breeze\Health\AdParametersIgnored;
use Parisek\TimberKit\Breeze\Health\PreloadChainHealthy;
use Parisek\TimberKit\Breeze\Health\SecurityHeadersSingleOnCacheHit;
use Parisek\TimberKit\Breeze\ServerHeaders;
use Parisek\TimberKit\Breeze\Health\WarmupSitemapResolved;
use Parisek\TimberKit\Breeze\WarmupSitemap;
use Parisek\TimberKit\Health\Check\AuthorSitemapDisabled;
use Parisek\TimberKit\Health\Check\BreadcrumbListRendered;
use Parisek\TimberKit\Health\Check\FileEditingDisabled;
use Parisek\TimberKit\Health\Check\GtmContainerNotDuplicated;
use Parisek\TimberKit\Health\Check\PackageAssetsReachable;
use Parisek\TimberKit\Health\Check\ResizerOutputFormatWritable;
use Parisek\TimberKit\Health\Check\RestUsersRestricted;
use Parisek\TimberKit\Health\Check\SiteHealthTestCheck;
use Parisek\TimberKit\Health\Check\Utf8mb4Tables;
use Parisek\TimberKit\Health\Check\AcfKeyRowsPresent;
use Parisek\TimberKit\Acf\KeyRows;
use Parisek\TimberKit\Health\Check\WpmlCopyFieldDrift;
use Parisek\TimberKit\Health\Check\WpVersionHidden;
use Parisek\TimberKit\Health\Check\XmlrpcDisabled;
use Parisek\TimberKit\Health\CheckRegistry;
use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Loopback;
use Parisek\TimberKit\Health\SiteHealthAdapter;
use Parisek\TimberKit\WPForms\Health\NotificationCheck;
use Parisek\TimberKit\WPForms\Health\SpamCheck;
use Parisek\TimberKit\WPMailSMTP\Health\DeliveryCheck;
use Parisek\TimberKit\Seo\BreadcrumbSchema;
use Parisek\TimberKit\Seo\Canonical;
use Parisek\TimberKit\Seo\NotFoundTitle;

/**
 * Base class for WordPress themes using Timber/Twig templating.
 *
 * Provides configurable defaults for security hardening, media processing,
 * Gutenberg block management, ACF integration, and Twig extensions.
 * Extend this class and override protected properties in the child constructor
 * before calling parent::__construct().
 */
class StarterBase extends Site {

	/** @var string Theme text domain, set from wp_get_theme() (empty string if unset). */
	public $theme_name;

	/**
	 * Configurable properties — override in child constructor before calling parent::__construct()
	 */

	/** @var array<string, string> Navigation menus to register (slug => label). */
	protected array $menus = [];

	/** @var array<string, string> Font stylesheets to enqueue (handle-suffix => relative path from static/). */
	protected array $font_stylesheets = [];

	/** @var string[] Font files to preload (relative paths from static/). */
	protected array $preload_fonts = [];

	/**
	 * @var bool Send the preload hints as a `Link:` response header as well as
	 *           HTML tags. The header carries the same list, so the only reason
	 *           to switch it off is a proxy that mishandles the header.
	 *
	 *           What goes into `wp_preload_resources` must be public and the
	 *           same for every visitor. An edge that turns these headers into
	 *           `103` responses stores them per URL and replays them to
	 *           whoever asks next -- so a hint that depended on who was logged
	 *           in would be handed to someone who was not.
	 */
	protected bool $preload_headers = true;

	/** @var string[] Absolute origins to advertise with `rel=preconnect` in that header. */
	protected array $preconnect_origins = [];

	/** @var string[] Post types included in frontend search results. */
	protected array $search_post_types = [ 'post' ];

	/** @var string[] Post types treated as articles (skip block wrapper in render_block). */
	protected array $article_post_types = [ 'post' ];

	/** @var array{slug: string, title: string} Custom Gutenberg block category definition. */
	protected array $block_category = [ 'slug' => 'custom', 'title' => 'Custom' ];

	/**
	 * Whether to restrict the editor to $allowed_core_blocks + ACF blocks.
	 *
	 * Set false on sites with pre-existing content authored before the theme
	 * adopted the allowlist — restricting after the fact would flag already
	 * published blocks as invalid in the editor. Disabling skips wiring the
	 * `allowed_block_types_all` filter entirely, so a project no longer needs
	 * a no-op `allowed_block_types_all()` override for this.
	 *
	 * @var bool
	 */
	protected bool $restrict_allowed_blocks = true;

	/** @var string[] Core Gutenberg blocks allowed in the editor. ACF blocks are always allowed. */
	protected array $allowed_core_blocks = [
		'core/paragraph',
		'core/heading',
		'core/image',
		'core/list',
		'core/list-item',
		'core/code',
		'core/html',
		'core/separator',
		'core/spacer',
		'core/columns',
		'core/column',
		'core/group',
		'core/table',
		'core/shortcode',
		'core/block',
	];

	/** @var string Relative path to favicon SVG from the static/ directory. Read only on the legacy path, when $site_icon_tags is off. */
	protected string $favicon_path = 'images/touch/favicon.svg';

	/**
	 * @var bool Replace WordPress's four legacy site-icon tags with the favicon
	 * set discovered in static/images/touch/. Opt-in because it changes rendered
	 * <head> output: core emits an SVG for apple-touch-icon (which iOS cannot
	 * read) plus an msapplication-TileImage nobody wants, and a theme that
	 * already hardcodes its own favicon markup would end up with both sets.
	 * Off keeps the historical behaviour — $favicon_path overriding every
	 * requested size, uploaded Site Icon included.
	 */
	protected bool $site_icon_tags = false;

	/**
	 * @var bool Skip ACFML's translation of ACF field DEFINITIONS on plain
	 * front-end views. Admin, REST, AJAX and WP-CLI keep it.
	 *
	 * ACFML translates labels, instructions, placeholders, prepend/append,
	 * choices and message on every request that loads a field group.
	 * `ACFML\Strings\FieldHooks` implements `IWPML_Frontend_Action`, so it
	 * registers on the front end with no `is_admin()` guard and hooks
	 * `acf/load_field`. Every field then reaches an unmemoized linear scan over
	 * a static array, run through WPML's functional library, allocating a
	 * closure per element. On a page view none of those strings is rendered, so
	 * the whole walk is discarded.
	 *
	 * Measured on a site with 117 field groups and 972 top-level fields:
	 * loading them costs 1.09 s with the translation and 0.29 s without. A
	 * PHP-FPM slowlog over 3973 slow requests put 71 % of deepest-frame samples
	 * inside `wpml/fp` and `wpml/collect`. Only the field level is expensive —
	 * the group level measured 1.04 s against 1.11 s, so it is free.
	 *
	 * **On by default.** Two shapes make it wrong, and they are not equal:
	 *
	 * A theme calling `acf_form()` puts placeholders, instructions and labels in
	 * front of a visitor. That one **detects itself** — see
	 * {@see acfml_should_translate_acf_entity()} — and the guard steps aside
	 * without being told.
	 *
	 * A template printing a `select`/`radio`/`checkbox` choice **label** rather
	 * than its value is not detectable from here, and is the reason this stays a
	 * property rather than being unconditional. A site that does it sets this to
	 * false. The failure if it does not is a label rendered in the source
	 * language on one page — quiet, and easy to mistake for an untranslated
	 * string, so it is worth checking rather than assuming when turning a large
	 * existing site onto this version.
	 *
	 * Retiring it is a one-line default flip once ACFML memoizes its lookup.
	 * Still not fixed in ACFML 5.0.0 (WPML 5.0.2): on a site with 358 fields,
	 * loading every field group took 64 ms with the translation and 11 ms
	 * without it.
	 */
	protected bool $acfml_skip_frontend_field_translation = true;

	/**
	 * @var bool Derive and store intrinsic width/height for SVG uploads that
	 * arrive without them. Opt-in because it changes rendered output: an <img>
	 * that carried no dimensions starts carrying them, which is the point — the
	 * browser can then reserve the box instead of shifting the layout — but it
	 * is still a change to markup a project may have laid out around.
	 * Core measures nothing for SVG (getimagesize cannot parse it), and the
	 * svg-support plugin reads only the width/height attributes, so a viewBox-only
	 * export (the current Figma and Illustrator default) stores 0. This fills that
	 * gap and never overwrites a value another plugin already resolved.
	 * Off affects new uploads only; existing attachments are the
	 * `wp timber-kit svg-dimensions` command's job either way.
	 */
	protected bool $svg_dimensions = false;

	/** @var string Relative path to typography YAML config from the static/ directory. */
	protected string $typography_config = 'typography.yml';

	/** @var string Twig template used to wrap core Gutenberg blocks on non-article pages. */
	protected string $block_wrapper_template = '@component/content/content.twig';

	/**
	 * Block names render_block() must return unchanged, bypassing the wrapper.
	 *
	 * Accepts exact names ('wpforms/form-selector'), a namespace wildcard
	 * ('wpforms/*'), or '*' to disable the wrapper entirely. Escape hatch for
	 * third-party form/gallery blocks the wrapper would break, and for sites
	 * whose existing content pre-dates the wrapper — previously both required
	 * a full render_block() override.
	 *
	 * @var string[]
	 */
	protected array $render_block_passthrough_blocks = [];

	/**
	 * Populate the site's privacy-policy URL into the Timber context.
	 *
	 * Opt-in: enabling adds a context key that templates (typically a
	 * cookie-consent partial) may render, so it must not appear on projects
	 * that deliberately ship without it.
	 *
	 * @var bool
	 */
	protected bool $context_privacy_policy = false;

	/**
	 * Context key for the privacy-policy URL when $context_privacy_policy is on.
	 *
	 * The default is deliberately non-semantic so cookie-consent markup keyed
	 * off it stays invisible to ad-block heuristics.
	 *
	 * @var string
	 */
	protected string $privacy_policy_context_key = 'ccnstL';

	/** @var string Nav menu location for breadcrumb menu-trail strategy */
	protected string $breadcrumb_menu_name = 'main-menu';

	/** @var array<string, string> Post type → ACF option key for "listing page" injection */
	protected array $breadcrumb_list_page_map = [];

	/** @var array<int, string>|null Post types eligible for menu-trail; null = auto-detect hierarchical */
	protected ?array $breadcrumb_menu_trail_post_types = null;

	/** @var bool Whether to add "Page N" item on paginated views */
	protected bool $breadcrumb_include_pagination = false;

	/**
	 * ACF storage namespace the breadcrumb reads its `links` group from.
	 *
	 * `null` (default) derives it from `$options_pages` — the first entry that
	 * declares a `post_id` wins, falling back to ACF's `'option'` store when no
	 * entry declares one. Set explicitly only when a theme registers several
	 * namespaced options pages and the `links` group does not live in the first.
	 *
	 * Why this needs to exist at all: `$options_pages` may namespace the store
	 * (`'post_id' => 'mytheme_settings'`), and the breadcrumb used to read
	 * `'option'` unconditionally. A namespaced theme therefore wrote its listing
	 * links to one store and read them from another, `get_field()` returned
	 * null, and `Breadcrumb::build_for_singular()` appended no listing item —
	 * every singular rendered a trail one step short, with nothing logged.
	 *
	 * @var string|null
	 */
	protected ?string $breadcrumb_options_post_id = null;

	/** @var array{home: string, '404': string, search: string, pagination: string, author: string} Default English labels */
	protected array $breadcrumb_labels = [
		'home'       => 'Home',
		'404'        => 'Page not found',
		'search'     => 'Search: %s',
		'pagination' => 'Page %d',
		'author'     => 'Author: %s',
	];

	/**
	 * Security & cleanup — override in child constructor to disable
	 */

	/** @var bool Remove unnecessary meta tags from wp_head. */
	protected bool $cleanup_wp_head = true;

	/** @var bool Disable XML-RPC and remove X-Pingback header. */
	protected bool $disable_xmlrpc = true;

	/** @var bool Remove emoji scripts, styles, and filters. */
	protected bool $disable_emojis = true;

	/** @var bool Disable all RSS/RDF/Atom feeds (returns 404). */
	protected bool $disable_feeds = true;

	/** @var bool Remove comment support from posts and pages. */
	protected bool $disable_comments = true;

	/** @var bool Disable frontend search (redirects to 404). */
	protected bool $disable_search = true;

	/**
	 * @var bool Stop the posts query behind a blocked search.
	 *
	 * `disable_search()` marks the main query 404 on `parse_query`, which runs
	 * before `get_posts()`. Without this flag the query still runs with no
	 * search term and fills `$wp_query->posts` with real posts under a 404
	 * status. With the flag on, the query gets `post__in => [0]`, so it matches
	 * nothing. Opt-in: a 404 template that loops over `$wp_query->posts` goes
	 * from a populated list to an empty one. Needs `$disable_search`.
	 */
	protected bool $disable_search_empty_query = false;

	/**
	 * @var bool Let `disable_search()` mark the query 404 through core's
	 *           `WP_Query::set_404()` instead of flipping flags by hand.
	 *
	 * Changes what a template sees on a blocked search: core resets every
	 * conditional first (so `is_archive()` and the like stop answering true on
	 * the 404) and fires the `set_404` action. Opt-in because a theme could
	 * rely on a surviving conditional. Needs `$disable_search`.
	 */
	protected bool $disable_search_use_set_404 = false;

	/** @var bool Remove default dashboard widgets and hide dashboard for non-admins. */
	protected bool $cleanup_dashboard = true;

	/** @var bool Remove updates and comments nodes from the admin toolbar. */
	protected bool $cleanup_admin_bar = true;

	/**
	 * @var bool Escape every value a Twig template prints (`autoescape: html`).
	 *
	 * Timber builds Twig with autoescape off, so `href="{{ item.url }}"` prints
	 * whatever the field holds, a quote that closes the attribute included. With
	 * the flag on, `{{ value }}` is escaped, and a template marks intended HTML
	 * with `|raw`. `|typography` escapes its input too, so rich text is
	 * `|raw|typography`, and `{{ site.language_attributes }}` needs `|raw`.
	 *
	 * Opt-in because it changes rendered output: a value that carries HTML and
	 * is printed without `|raw` shows its tags as text. The styleguide's
	 * counterpart is `bootstrap.autoescape`; keep both the same. Checklist:
	 * README, "Twig autoescape".
	 */
	protected bool $twig_autoescape = false;

	/** @var bool Grant editor role theme_options cap, hide unnecessary admin pages, enable WPML translate. */
	protected bool $editor_role_enhancements = true;

	/** @var string Admin URL path editors are redirected to after login. */
	protected string $editor_login_redirect_url = 'edit.php?post_type=page';

	/** @var bool Prevent the site from sending pingbacks to itself. */
	protected bool $disable_self_pingbacks = true;

	/** @var bool Restrict REST API /wp/v2/users endpoint to authenticated users. */
	protected bool $restrict_rest_users = true;

	/** @var bool Disable WP Application Passwords. Default off since 1.17 — Application Passwords are the auth mechanism for REST/MCP integrations (portadesign-mcp); set true on sites with no such integration to shrink the REST auth surface. */
	protected bool $disable_application_passwords = false;

	/** @var bool Block ?author=N URL enumeration that leaks usernames via canonical redirect. */
	protected bool $block_author_enumeration = true;

	/**
	 * @var bool Repair a 404 `<title>` that arrives whitespace-padded.
	 *
	 * Timber's context calls `wp_title( ' ' )` before the head renders, and an
	 * SEO plugin that has no 404 title format and caches the first title it
	 * sees then prints core's padded `'   Page not found'` with no site name.
	 * With the flag on, such a title goes back to core, which builds
	 * `Page not found - <site name>`. Only a 404, and only a title with
	 * whitespace at either end, so a plugin that writes its own 404 title is
	 * left alone. Default on: an approved exception to the default-off rule,
	 * see AGENTS.md § Feature flags. Set false to keep the plugin's title.
	 * See `Seo\NotFoundTitle`.
	 */
	protected bool $seo_not_found_title = true;

	/** @var bool Suppress the SEO plugin's own BreadcrumbList so the theme's microdata is the only one on the page. Default on, and tied to the plugin's own "Enable Breadcrumbs" switch: turn that on and this stands aside, because an editor who asked for the plugin's breadcrumbs wants the markup too. Set false to keep both. */
	protected bool $seo_suppress_plugin_breadcrumb = true;

	/** @var bool Force a 404 on /author/{nicename}/ archives, the destination ?author=N redirects to. Default on: this stack models article authors as a post type or taxonomy, so the core user archive is a page nobody designed, at a URL built from a login slug. Set false on a site that deliberately publishes author pages. Implies disable_author_sitemap. */
	protected bool $disable_author_archives = true;

	/**
	 * @var bool Stop WordPress guessing a destination for a 404 and redirecting
	 * to it.
	 *
	 * On by default, which reverses core. `redirect_guess_404_permalink()`
	 * matches the requested slug as a PREFIX — `post_name LIKE 'about%'` — and
	 * redirects to whatever comes back first. A reader following a dead link is
	 * told the page moved and then shown something else, which is worse than
	 * being told it is gone: a 404 is a fact, and a wrong 301 is an answer.
	 *
	 * That `LIKE` has a leading value and a trailing wildcard, so it cannot use
	 * the `post_name` index. It runs on every 404 carrying a name, which is a
	 * cost any visitor can ask for as often as they like.
	 *
	 * Genuine canonical redirects are untouched. The guess is the last thing
	 * `redirect_canonical()` tries, after trailing-slash, `?p=ID`-to-slug and
	 * category-base have all had their turn — those correct a request that names
	 * the right post, and they keep working.
	 *
	 * Set false to restore core's behaviour on a site that renames slugs without
	 * leaving redirects behind and relies on the guess to catch the fallout.
	 *
	 * Named for the action rather than the setting, like every other flag in
	 * this group: `true` means the kit does the thing.
	 */
	protected bool $disable_404_permalink_guess = true;

	/** @var bool Define DISALLOW_FILE_EDIT so Theme/Plugin Editor is hidden from the admin. */
	protected bool $disable_file_editing = true;

	/** @var bool Filter the_generator to empty so the WP version disappears from wp_head and feeds. */
	protected bool $remove_wp_generator = true;

	/**
	 * Remove WPML's `<meta name="generator" content="WPML ver:… stt:…">` from
	 * wp_head. It prints the exact plugin version on every front-end page, the
	 * same disclosure `$remove_wp_generator` closes for core. WPML ships
	 * security fixes regularly (4.9.6, 4.9.7, 5.0), so the version string
	 * tells a scanner which sites still run an unpatched build.
	 *
	 * Default ON — an owner-approved exception to the default-off flag
	 * doctrine (see AGENTS.md). It removes one meta tag nobody reads except a
	 * scanner, and it matches the default-on `$remove_wp_generator`. No-ops
	 * without WPML. Set `false` to keep the tag.
	 *
	 * @var bool
	 */
	protected bool $remove_wpml_generator = true;

	/** @var bool Remove the core author (users) sitemap (/wp-sitemap-users-1.xml), which lists author slugs regardless of ?author= blocking. Default on; set false on sites that intentionally expose author archives for SEO. */
	protected bool $disable_author_sitemap = true;

	/** @var bool Emit baseline security response headers (X-Frame-Options, X-Content-Type-Options, Referrer-Policy, CSP, Permissions-Policy, X-XSS-Protection, HSTS over TLS). Off by default. */
	protected bool $security_headers = false;

	/** @var array<string,string|null> Override, extend, or (with a null value) drop individual security headers, keyed by header name. Applied on top of the defaults. */
	protected array $security_headers_config = [];

	/**
	 * Media processing — replaces clean-image-filenames + imsanity plugins
	 */

	/**
	 * @var bool Remove WordPress's global-styles stylesheet (the ~10 kB inline
	 * `global-styles-inline-css` block: `--wp--preset--*` custom properties plus
	 * the `.has-*-color` / `.has-*-font-size` utility classes Gutenberg writes
	 * into content).
	 *
	 * **Default FALSE, deliberately.** A Tailwind theme styles its own content
	 * and has no use for WP's stock palette, gradients, shadows or spacing —
	 * but the same stylesheet is what makes an editor's colour and font-size
	 * picks render. Turning this on drops those silently: measured on one
	 * project, an `<h6 class="has-small-font-size">` on a published privacy
	 * page went from 13px to 24px, with no error anywhere.
	 *
	 * Across 105 fleet projects with a committed database dump, **55 carried
	 * content that this would change.** So it is a per-project decision that
	 * has to be taken against that project's own content, never a default.
	 *
	 * Check before switching it on:
	 *
	 * ```
	 * wp db query "SELECT COUNT(*) FROM wp_posts \
	 *   WHERE post_content REGEXP 'has-[a-z0-9-]+-(color|font-size)|is-layout-constrained'"
	 * ```
	 *
	 * Zero means the stylesheet is inert on that site and this is a free
	 * ~10 kB per page. Anything else means editors have used those pickers;
	 * rewrite that content first, or leave this off.
	 */
	protected bool $remove_global_styles = false;

	/** @var bool Sanitize uploaded filenames (remove diacritics, lowercase, normalize). */
	protected bool $clean_image_filenames = true;

	/**
	 * Maximum dimension in pixels for uploaded images, mirroring WordPress core's
	 * `big_image_size_threshold` filter. When an uploaded image's longer edge
	 * exceeds this, core downscales it on upload and serves a `-scaled` derivative.
	 * `0` disables the cap. Default `2560` matches WP core's own default.
	 *
	 * This is the single canonical knob — set it instead of the deprecated
	 * width/height pair below.
	 *
	 * @var int
	 */
	protected int $big_image_size_threshold = 2560;

	/**
	 * @deprecated Use {@see $big_image_size_threshold}. Honoured only when non-null;
	 *             the larger of width/height becomes the (square) threshold.
	 * @var int|null
	 */
	protected ?int $max_upload_width = null;

	/**
	 * @deprecated Use {@see $big_image_size_threshold}.
	 * @var int|null
	 */
	protected ?int $max_upload_height = null;

	/**
	 * Gutenberg enhancements
	 */

	/** @var bool Enable wide/full alignment support in Gutenberg. */
	protected bool $gutenberg_align_wide = true;

	/** @var bool Enable responsive embed wrappers. */
	protected bool $gutenberg_responsive_embeds = true;

	/** @var bool Enable editor styles and enqueue gutenberg-editor.css. */
	protected bool $gutenberg_editor_styles = true;

	/**
	 * Keep `gutenberg-editor.css` out of the CLASSIC (TinyMCE) editor.
	 *
	 * `add_editor_style()` registers a stylesheet for both editors, and the file
	 * is written for one: its rules are scoped to `.editor-styles-wrapper`, a
	 * class Gutenberg's body carries and TinyMCE's body does not. What still
	 * reaches TinyMCE is the Tailwind Preflight, which resets `a` to
	 * `text-decoration: inherit` and `ol`/`ul` to `list-style: none` — so an ACF
	 * `wysiwyg` field renders a link as plain body text and a list with no
	 * bullets.
	 *
	 * On by default: resetting a link's underline and a list's bullets inside a
	 * text editor is not a behaviour any project wants, so making each one ask
	 * for the fix would just spread the defect. `$restrict_allowed_blocks` is the
	 * precedent — a default-on flag that changes the editor more than this does,
	 * with the flag kept as the escape hatch rather than as the switch-on.
	 *
	 * Turn it **off** when the project styles the classic editor from inside that
	 * same file (`body#tinymce` / `body.mce-content-body` rules are the usual
	 * shape) — excluding the file switches those rules off, and both states
	 * render, so nothing warns about it.
	 *
	 * @var bool
	 */
	protected bool $mce_exclude_editor_styles = true;

	/**
	 * ACF options pages. Each entry must define `menu_slug` and `page_title`
	 * (required); optional per-entry keys are `parent_slug`, `capability`,
	 * `icon_url`, and `admin_bar`. An entry with a 'parent_slug' is registered as
	 * a sub-page (acf_add_options_sub_page) under that parent; otherwise it is a
	 * top-level page (acf_add_options_page). `icon_url` is only used for top-level
	 * pages (sub-pages do not take an icon); defaults to `'dashicons-admin-generic'`
	 * when not set. A 'parent_slug' normally references a top-level page in the
	 * same list (top-level pages are always registered first, so order within the
	 * list does not matter); ACF also accepts one pointing at another sub-page,
	 * or at a page registered elsewhere entirely, and neither is rejected here. `capability` sets the WordPress capability required to
	 * access that page; defaults to `edit_posts` when not set. `admin_bar` (bool,
	 * default off) adds an admin-bar shortcut to this page; set it on any entry —
	 * including sub-pages — to surface a direct link under the site name. Multiple
	 * entries may carry `admin_bar => true` and each gets its own node. Override
	 * the whole list in a subclass, e.g.:
	 *   $this->options_pages = [
	 *     ['menu_slug'=>'settings','page_title'=>'Theme Settings','admin_bar'=>true],
	 *     ['menu_slug'=>'footer','page_title'=>'Footer','parent_slug'=>'settings'],
	 *     ['menu_slug'=>'dev','page_title'=>'Dev Settings','capability'=>'manage_options'],
	 *   ];
	 *
	 * `post_id` (optional, any entry) sets the ACF storage namespace for the
	 * page. Omitted, ACF applies its own default of `'options'`, so values
	 * land in `wp_options` as `options_<field_name>` — keyed by field name, not
	 * by page. That is invisible right up until a second options page exists on
	 * the install (a plugin's, or one created through ACF's admin UI, which lives
	 * in the database and appears in no grep of the repo): two pages owning a
	 * field of the same name silently read each other's values, and an options
	 * group that resolved to nothing is indistinguishable from one nobody filled
	 * in. Setting it namespaces this theme's storage:
	 *   $this->options_pages = [
	 *     ['menu_slug'=>'settings','page_title'=>'Theme Settings','post_id'=>'mytheme_settings'],
	 *   ];
	 * Values are then stored as `mytheme_settings_<field_name>`, and the theme
	 * reads them with `Helpers::formatFields('mytheme_settings')`.
	 *
	 * **A sub-page inherits its parent's `post_id`** unless it declares its own.
	 * ACF does not do this — `acf_options_page::validate_page()` applies
	 * `'post_id' => 'options'` through `wp_parse_args` to every page
	 * independently, parent or not — so a namespaced parent with unmarked
	 * children would split one theme's settings across two namespaces and
	 * `formatFields()` would return only half of them. Within a single
	 * `$options_pages` list a sub-page is visibly part of the same store, so it
	 * is treated as one; declare `post_id` on the child to opt out. Inheritance
	 * is transitive — a sub-page under a sub-page takes the namespace of its
	 * nearest ancestor that declares one.
	 *
	 * Adopting `post_id` on a live site is a **data migration**: existing values
	 * stay behind under the old prefix and must be copied to the new one. New
	 * projects should set it from the start.
	 *
	 * Set to an empty array (`$this->options_pages = [];`) to register NO options
	 * pages at all — disables the feature entirely (no ACF page, no admin-bar link).
	 *
	 * `menu_title` (optional, any entry) is the label in the admin menu and in
	 * the admin-bar node; `page_title` stays the heading of the page. Omitted, the
	 * menu uses `page_title`, as before. It matters once a page has sub-pages:
	 * WordPress adds the parent as the first submenu entry and copies its menu
	 * title into it, so "Theme Settings" would sit beside "Forms" and "Content"
	 * without saying what it holds. When a top-level entry declares a
	 * `menu_title` different from its `page_title`, that first entry takes the
	 * page title instead:
	 *   $this->options_pages = [
	 *     ['menu_slug'=>'settings','menu_title'=>'Theme Settings','page_title'=>'General'],
	 *     ['menu_slug'=>'forms','page_title'=>'Forms','parent_slug'=>'settings'],
	 *   ];
	 *
	 * `collapsed` (optional bool, any entry, default off) opens that page with
	 * every field group box collapsed, on every load. The user's stored state is
	 * ignored on that page: a box someone expands is collapsed again next time.
	 * Meant for a page with many groups, where the editor scans the box titles
	 * and opens one. See also $acf_options_page_box_state.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	protected array $options_pages = [
		[ 'menu_slug' => 'settings', 'page_title' => 'Theme Settings', 'admin_bar' => true ],
	];

	/**
	 * Keep each user's collapsed boxes and box order on ACF options pages.
	 *
	 * Opt-in — default OFF. Without it, the state is lost on every load, and
	 * nothing reports it. ACF renders the boxes of every options page on the
	 * screen `acf_options_page`, so WordPress reads
	 * `closedpostboxes_acf_options_page` and `meta-box-order_acf_options_page`.
	 * WordPress saves a toggle or a drag under the page's own screen instead
	 * (`closedpostboxes_toplevel_page_settings`, …), and the read key never has
	 * a value. The flag answers the read key with the value stored under the
	 * current page's screen.
	 *
	 * Opt-in because it changes what an editor sees: every box a user ever
	 * collapsed on an options page, possibly years ago, renders collapsed again
	 * after the upgrade. A value stored under the ACF key itself still wins,
	 * and outside an admin screen nothing changes.
	 */
	protected bool $acf_options_page_box_state = false;

	/**
	 * Resizable Gutenberg editor sidebar (assets/js|css/gutenberg-resizable-sidebar.*).
	 *
	 * Opt-in — default OFF. The JS/CSS ship inside the package and are served from
	 * its `vendor/` dir via packageAssetUrl(). The standard theme `.htaccess`
	 * blanket-denies `vendor/` (`RewriteRule ^vendor/(.*)?$ / [F,L]`), so enabling
	 * this WITHOUT first allowing static assets under `vendor/` in the project's
	 * theme `.htaccess` makes the editor request those files and get a 403. Set
	 * `true` to enable, and add the allow rule from README § Gutenberg editor.
	 */
	protected bool $admin_resizable_sidebar = false;

	/**
	 * Auto-populate $context['breadcrumb'] with a Parisek\TimberKit\Breadcrumb on
	 * every request. Set false when the theme builds breadcrumbs itself (or doesn't
	 * use them) to skip the work. The legacy `! class_exists('\Breadcrumb')` guard
	 * still applies on top of this flag.
	 */
	protected bool $autopopulate_breadcrumb = true;

	/**
	 * How the theme JS bundle (static/dist/js/, filename resolved by
	 * {@see self::themeScriptFile()}) is enqueued:
	 *
	 * - 'module' (default) — wp_enqueue_script_module(), correct for a Vite/ESM
	 *   build.
	 * - 'defer'            — classic wp_enqueue_script() with strategy=defer, for a
	 *   webpack IIFE bundle (loading an IIFE as type="module" changes execution
	 *   mode and breaks it).
	 *
	 * Subclasses needing finer control (dependencies, async, a different handle)
	 * can override {@see enqueueThemeScript()} instead.
	 */
	protected string $theme_script_strategy = 'module';

	/** @var bool Remove core block patterns from the inserter. */
	protected bool $gutenberg_disable_core_patterns = true;

	/**
	 * Render-time Copy-field sync for ACF Gutenberg blocks under WPML/ACFML
	 * ({@see WpmlBlockOverride}). Opt-in (default off): it changes rendered output
	 * — a Copy field changed in the source language is mirrored into every
	 * translation at render time — so projects enable it deliberately. No-ops
	 * unless WPML + ACF Pro are active (verified inside `register()`).
	 *
	 * @var bool
	 */
	protected bool $wpml_block_override = false;

	/**
	 * Leave pages translated in the WordPress editor out of
	 * {@see WpmlBlockOverride}. WPML lets an editor choose, on the original,
	 * whether a page is translated in a WPML editor or in the WordPress editor.
	 * With the WordPress editor each language owns its own blocks, so a Copy
	 * value the translation set on purpose (its own image) must not be replaced
	 * by the source's. Opt-in (default off): it changes rendered output on those
	 * pages. Needs `$wpml_block_override`; alone it wires nothing. The callback
	 * runs last on `timber_kit/wpml_block_override/should_override`
	 * (`PHP_INT_MAX`), so a project callback at any lower priority cannot undo
	 * the veto; only a callback added later at `PHP_INT_MAX` itself runs after
	 * it. It only ever turns `true` into `false`, so every other veto stands.
	 *
	 * @var bool
	 */
	protected bool $wpml_block_override_skip_wp_editor = false;

	/**
	 * Read-only page load for WPML → WP Menus Sync
	 * ({@see \Parisek\TimberKit\Wpml\MenuSyncReadOnly}). WPML repairs menu
	 * items and translation rows when that screen only loads. The guard switches
	 * autocommit off for that request and rolls it back, so the preview no
	 * longer changes menus. A confirmed Sync is a separate AJAX request and still
	 * writes. Opt-in (default off): it changes admin behaviour and flushes an
	 * external object cache on each visit. No-ops unless WPML is active. Blocks
	 * the screen when it cannot prove the rollback (for example a table that is
	 * not InnoDB).
	 *
	 * @var bool
	 */
	protected bool $wpml_menu_sync_read_only = false;

	/**
	 * Downgrade empty translatable fields to copy-only in WPML translation job
	 * packages (`wpml_tm_translation_job_data`). ATE turns empty source
	 * segments into trans-units the translator cannot see or fill, exports
	 * them without a `<target>` element, and WPML then rejects the whole XLIFF
	 * on delivery ("The uploaded xliff file does not seem to be properly
	 * formed. Missing or wrong data: target") — the completed translation
	 * silently never applies. Typical producers: an ACF `link` field's empty
	 * `target` sub-key when the field is set to translate, and an empty post
	 * excerpt.
	 *
	 * Default ON — a deliberate exception to the default-off flag doctrine:
	 * the default-off state is the harmful one (every consumer rediscovers a
	 * silent loss of completed ATE translations independently), an empty field
	 * has nothing to translate so no translator work is removed, and rendered
	 * output is unchanged — empty stays empty. The only sacrificed edge case
	 * is filling a target for an intentionally empty source in the classic
	 * (non-ATE) editor; opt out with `false` in the project's `Base` if a
	 * project relies on that. No-ops without WPML — the filter never fires.
	 *
	 * @var bool
	 */
	protected bool $wpml_skip_empty_translation_job_fields = true;

	/**
	 * Add missing ACF key rows to a translation when its WPML job completes.
	 *
	 * ACF stores a field as two meta rows, `<name>` and `_<name>` (the field
	 * key). Translations delivered by the Advanced Translation Editor were
	 * measured carrying the value without its key row: on one site 166 values
	 * on 2024 to early-2026 jobs. `get_field()` still finds such a value;
	 * {@see Helpers::formatFields()} does not, so the content disappears once
	 * a theme reads through the funnel. Saving the original does not repair
	 * it.
	 *
	 * On `wpml_pro_translation_completed`, which WPML fires after it copied
	 * and saved the job's fields, this adds the key rows the finished
	 * translation is missing. It reads the post's own field groups, never
	 * overwrites an existing row, and runs once per job, never on a page
	 * request. Rows that already exist on older posts are the job of
	 * `wp timber-kit acf-key-rows --apply`.
	 *
	 * On by default: a named exception to the flag rule, approved by the
	 * owner (see AGENTS.md). It only adds rows that ACF itself would write on
	 * a save, never changes one, and the defect it prevents is invisible.
	 * No-op without WPML or ACF. A project opts out with `false` in its
	 * `Base`.
	 *
	 * @var bool
	 */
	protected bool $acf_key_rows_repair_on_translation = true;

	/**
	 * Keep the theme's gettext text-domain authoritative over WPML String
	 * Translation. WPML ST registers strings it sees at runtime and compiles
	 * its own `wp-content/languages/wpml/<domain>-<locale>.mo` for any domain
	 * that has ST translations. WPML then loads that file for the domain, so
	 * a corrected string in the theme's `.po` can keep rendering its stale ST
	 * value (observed in production).
	 *
	 * The fix runtime-injects the theme's text-domain into
	 * `icl_st_settings['wpml_st_auto_reg_excluded_contexts']`, the list String
	 * Translation reads through `WPML_ST_Settings`. Three filters cooperate:
	 * `option_icl_st_settings` for a stored option, `default_option_icl_st_settings`
	 * for a site where ST has not saved a setting yet, and
	 * `pre_update_option_icl_st_settings`, which strips the injected domain
	 * again before ST writes the array back. Nothing is persisted, so switching
	 * the flag off restores the stored list exactly. While the flag is on it
	 * owns the theme domain's entry: a save that adds the domain for the first
	 * time is stripped too, because ST's own screen echoes the injected entry
	 * back and the two cannot be told apart. To store the entry for good,
	 * switch the flag off first.
	 *
	 * The list does not live under `icl_sitepress_settings['st']`. No String
	 * Translation release from 3.2 to 5.0 reads it from there.
	 *
	 * The exclusion stops the legacy auto-registration path
	 * (`WPML_Register_String_Filter`) and ST's gettext hooks from handling
	 * the theme's strings. It does not stop WPML loading a compiled `.mo`
	 * that already exists, and WordPress answers from the first file loaded,
	 * so the flag also refuses that file at `pre_load_textdomain` — see
	 * {@see wpml_keep_theme_mo_authoritative()}. That is the part that makes
	 * the git file win. String Translation 3.5.x also registers strings the
	 * theme's `.mo` does not translate through a second path that ignores the
	 * list; ST 5.0 checks the list there too. On 3.5.x a complete catalogue
	 * keeps the ST tables clean, and `wp timber-kit wpml-cleanup-theme-domain`
	 * removes what was registered.
	 *
	 * Default ON — a deliberate exception to the default-off flag doctrine:
	 * the theme's `.po`/`.mo` pair is already version-controlled and
	 * dev-managed, so WPML ST managing the same strings a second time is
	 * pure redundancy with a silent-override failure mode. No-ops without
	 * String Translation — `icl_st_settings` is simply never read. Opt out
	 * with `false` in the project's `Base` if a project deliberately wants
	 * translators to manage theme strings through WPML ST instead of the
	 * `.po`/`.mo` pipeline.
	 *
	 * @var bool
	 */
	protected bool $wpml_theme_domain_authoritative = true;

	/**
	 * Whether the theme's text-domain was already in the stored String
	 * Translation exclusion list, as read before this class injected it.
	 * {@see wpml_keep_theme_domain_exclusion_runtime_only()} keeps a stored
	 * entry and strips an injected one.
	 *
	 * This relies on core's order inside update_option(): it calls
	 * get_option() — which runs the `option_` or `default_option_` filter and
	 * sets this — immediately before `pre_update_option_`. Every save re-reads,
	 * so the value is fresh for each one. Do not read it anywhere else.
	 */
	private bool $wpml_st_theme_domain_stored = false;

	/**
	 * Clear the whole Breeze page cache when a nav menu is saved
	 * (`wp_update_nav_menu`), mirroring the existing options-save behavior in
	 * {@see clear_cache_on_options_save()}. Menus render on every page, so a
	 * menu edit leaves the entire page cache stale — a full flush is the only
	 * correct scope.
	 *
	 * Default ON — a deliberate exception to the default-off flag doctrine:
	 * the options-save flush this mirrors runs unconditionally today, and a
	 * stale menu on every cached page is strictly worse than one extra flush.
	 * No-ops without Breeze. Opt out with `false` in the project's `Base`.
	 *
	 * @var bool
	 */
	protected bool $clear_cache_on_menu_update = true;

	/**
	 * Feed Breeze's Cache Warmup preloader ({@see WarmupSitemap}) with
	 * every URL from the site's XML sitemap via the `breeze_preload_urls`
	 * filter, instead of only the homepage + auto-detected pages + a
	 * 30-URL manual list. Opt-in (default off): for a project with the
	 * warmup checkbox already on, this is a real behavior change — the
	 * preload queue can grow from ~30 URLs to `timberkit_warmup_sitemap_max_urls`
	 * (default 200) after upgrade — so projects enable it deliberately.
	 * No-ops unless Breeze itself is active (verified in
	 * `setup_breeze_warmup_sitemap()`). Runtime kill switch even when this
	 * flag is on: `add_filter( 'timberkit_warmup_sitemap_enabled', '__return_false' )`.
	 *
	 * @var bool
	 */
	protected bool $breeze_warmup_sitemap = false;

	/**
	 * Order the sitemap-sourced warmup URLs by importance instead of leaving
	 * them in whatever order the sitemap generator emitted.
	 *
	 * Breeze processes its preload queue strictly front to back, so position
	 * in the array decides how long after a purge a visitor gets a cold page.
	 * Off by default: it changes which pages get warmed first, and on a site
	 * whose sitemap exceeds the cap it changes which get warmed at all.
	 *
	 * Requires `$breeze_warmup_sitemap` — on its own it has nothing to order.
	 *
	 * @var bool
	 */
	protected bool $breeze_warmup_priority = false;

	/**
	 * Weights behind `$breeze_warmup_priority`.
	 *
	 * Scores add up, so a fresh page in a menu outranks a menu page nobody
	 * has touched in a year. `freshness` maps a maximum age in days to points
	 * and reads `<lastmod>` — which is the date of the last *edit*, not of
	 * publication.
	 *
	 * @var array<string, mixed>
	 */
	protected array $breeze_warmup_priority_weights = array(
		'front_page' => 1000,
		'manual'     => 800,
		'menu'       => 500,
		'types'      => array(),
		'freshness'  => array( 2 => 300, 7 => 200, 30 => 100, 365 => 25 ),
	);

	/**
	 * A curated warmup list that lives here instead of in wp-admin.
	 *
	 * Merges into the `manual` signal behind `$breeze_warmup_priority`, at the
	 * weight that source already carries. It adds an input, not a tier: nothing
	 * about ordering, weights or the cap changes.
	 *
	 * It exists because `manual` was the one curated signal a project could not
	 * version. Its only input was Breeze's settings row, so the list could not
	 * be reviewed, carried no reason for any entry, differed per environment by
	 * accident, and was wiped by a database import — silently, after which the
	 * site simply stopped warming what mattered.
	 *
	 * Entries may be relative or absolute, and both are resolved rather than
	 * trusted. One that names a post or a page becomes its ID and comes back as
	 * `get_permalink()`, so a relative path is correct on ddev, on staging and
	 * in production without being rewritten — and under domain-per-language it
	 * comes back on that language's own host. One that resolves to nothing is
	 * dropped, so a deleted page stops being warmed on its own.
	 *
	 *     protected array $breeze_warmup_urls = array(
	 *         '/blog/',
	 *         '/cs/blog/',
	 *         'https://example.de/blog/',
	 *     );
	 *
	 * @var array<int, string>
	 */
	protected array $breeze_warmup_urls = array();

	/**
	 * Keep warming the URLs the cap excluded, a batch at a time, after a purge.
	 *
	 * The cap warms the most important pages immediately; everything behind it
	 * stays cold until a visitor asks. This drains that tail in score order,
	 * pausing whenever Breeze is warming its own queue.
	 *
	 * It never finishes: a full purge can arrive several times a day and resets
	 * the run, so on a busy site only part of the tail is ever covered. That is
	 * by design — the part covered is always the most valuable part.
	 *
	 * Requires `$breeze_warmup_sitemap` and `$breeze_warmup_priority`.
	 *
	 * @var bool
	 */
	protected bool $breeze_warmup_tail = false;

	/**
	 * URLs dispatched per five-minute tick.
	 *
	 * The interval is fixed; this is the knob. Read it as "how many origin
	 * renders per five minutes I am willing to pay". 100 works out to roughly
	 * 1200 URLs an hour — but only in the windows when Breeze's own queue is
	 * quiet, so real throughput is lower.
	 *
	 * @var int
	 */
	protected int $breeze_warmup_tail_batch = 100;

	/**
	 * ACF Datastore ({@see https://www.advancedcustomfields.com/resources/acf-settings-enable_datastore/}).
	 *
	 * Opt-in (default off). Switches how ACF saves field values — through the
	 * REST / Gutenberg `wp.data` flow instead of the legacy metabox AJAX request
	 * — which lets ACF values participate in **revisions** and **autosave**.
	 * Storage is unchanged (still postmeta), Local JSON is untouched, and the
	 * Timber read path (`get_field()`) is identical. The REST save still calls
	 * `acf_save_post()` and fires the same `acf/save_post` action, so
	 * `BlockRenderer::flushPostBlockCache` and `acfml`'s WPML sync keep working.
	 *
	 * Site-wide on/off only — ACF evaluates `acf_is_using_datastore()` in
	 * no-post contexts (`rest_api_init`) where `get_post_type()` is `false`, so
	 * a per-post-type conditional would silently disable the save hooks
	 * everywhere. Requires WP 6.7+ and ACF Pro 6.8.1+ (ACF self-guards both).
	 * Fully reversible. Left off in the library because the feature is still in
	 * ACF's feedback phase and is not yet WPML-certified against the datastore;
	 * projects enable it deliberately (pilot on staging — see
	 * {@link https://github.com/portadesign/wordpress-base/issues/38}).
	 *
	 * @var bool
	 */
	protected bool $acf_datastore = false;

	/**
	 * Keep a Local JSON file on disk when its field group, post type or
	 * taxonomy is deleted in wp-admin.
	 *
	 * Opt-in (default off): it changes what a delete in the ACF admin does, and
	 * a consumer who expects the file to go with it would be surprised.
	 *
	 * ACF treats the JSON file as an export of a database record, so
	 * `ACF_Local_JSON` unlinks it on `acf/trash_*` and `acf/delete_*`. This
	 * package inverts that relationship: {@see acf_json_save_paths()} routes
	 * those files into the theme, where they are the versioned source and the
	 * database copy is the derivative. Under that arrangement a delete in the
	 * admin destroys the source.
	 *
	 * It destroys it quietly. The postmeta values survive, but every
	 * `_<field>` reference now points at a definition nothing can resolve, and
	 * `get_field_objects()` skips an unresolvable reference with a bare
	 * `continue`. So `Helpers::formatFields()` returns an array with the key
	 * absent rather than false, consumer code reads the absent key as "off",
	 * and the page renders its defaults with no error at any layer.
	 *
	 * With the flag on, the delete still removes the database record; the file
	 * stays, ACF registers it again on the next load, and the group reverts to
	 * the committed version instead of disappearing.
	 *
	 * @var bool
	 */
	protected bool $acf_json_keep_on_delete = false;

	/**
	 * Performance — replaces the standalone Speculation Rules plugin
	 * (https://wordpress.org/plugins/speculation-rules/)
	 */

	/**
	 * Canonical defaults for `$speculation_rules`. Single source of truth so a
	 * partial override (e.g. `['mode' => 'prefetch']`) merges cleanly without
	 * leaving the unset keys as `null` in the filter payload.
	 *
	 * @var array{mode: 'prefetch'|'prerender', eagerness: 'conservative'|'moderate'|'eager', authentication: 'logged_out'|'any'}
	 */
	private const SPECULATION_RULES_DEFAULTS = [
		'mode'           => 'prerender',
		'eagerness'      => 'moderate',
		'authentication' => 'logged_out',
	];

	/**
	 * Speculation rules configuration override.
	 *
	 * Defaults mirror the Speculation Rules plugin's defaults (faster than WP
	 * core's `prefetch`/`conservative`, with rules emitted only for logged-out
	 * visitors to keep object-cached pages safe). Set to `null` to fall back to
	 * WP core defaults (no override, no auth gate). All keys are optional —
	 * `configure_speculation_rules()` merges the override on top of
	 * `SPECULATION_RULES_DEFAULTS`, so a partial array (e.g.
	 * `['mode' => 'prefetch']`) keeps the other two keys at their default.
	 *
	 * @var array{mode?: 'prefetch'|'prerender', eagerness?: 'conservative'|'moderate'|'eager', authentication?: 'logged_out'|'any'}|null
	 */
	protected ?array $speculation_rules = self::SPECULATION_RULES_DEFAULTS;

	/** @var bool Surface a Site Health warning when the redundant standalone Speculation Rules plugin is also active. */
	protected bool $warn_speculation_rules_plugin_redundant = true;

	/** @var bool Surface a Site Health test + debug info reporting which uploadable image formats the resizer backend can actually decode. */
	protected bool $resizer_format_health = true;

	/**
	 * Google Tag Manager containers, keyed by language code.
	 *
	 * Empty (the default) means the kit prints nothing and the
	 * `gtm_container()` Twig function keeps delegating to the GTM4WP plugin,
	 * so upgrading the kit never changes an existing site's markup.
	 *
	 * A `default` entry serves every language that has no entry of its own;
	 * a language entry states only what differs and inherits the rest, since
	 * sites that split containers by language normally share one server-side
	 * endpoint and differ in the container ID alone. A single-language site
	 * can write the ID as a plain string.
	 *
	 *     protected array $gtm_containers = array(
	 *         'default' => array(
	 *             'id'     => 'GTM-XXXXXXX',
	 *             'domain' => 'windstream.example.com', // optional, server-side endpoint
	 *             'path'   => 'aBcDeF/',                // optional, omits the ID from the URL
	 *         ),
	 *         'de' => array( 'id' => 'GTM-YYYYYYY' ),
	 *     );
	 *
	 * Loading is additionally gated by environment — see
	 * `GtmContainer::enabled()` and the `TIMBERKIT_GTM_ENABLED` constant.
	 *
	 * @var array<string, array<string, string|bool>|string>
	 */
	protected array $gtm_containers = array();

	/**
	 * Keep the headers the web server (Apache `.htaccess`, nginx) already sends
	 * out of the headers Breeze saves and replays on a cache hit.
	 *
	 * Breeze pings the home URL, saves each allowed header it sees, and sends
	 * them again on every hit. A header the server also sends then appears
	 * twice. On, the kit removes those headers from Breeze's list
	 * (`breeze_custom_headers_allow`) and rebuilds a Breeze config that still
	 * holds them (once, from a front-end request).
	 *
	 * Which headers follows `$security_headers`, one source of truth:
	 * - `$security_headers` off: the theme sends none, so the server owns them.
	 *   The kit drops the managed set without `Permissions-Policy`
	 *   (`ServerHeaders::DEFAULT_NAMES`).
	 * - `$security_headers` on: the theme sends them. Nothing is dropped. On a
	 *   hit PHP does not run, so Breeze's replay is the only way they reach the
	 *   visitor.
	 *
	 * The `timber_kit_breeze_server_headers` filter receives the resolved list.
	 * Use it when a PHP plugin sends one of the names and the server does not,
	 * because the replay is then that header's only path on a hit. Measure first
	 * (`probe-security-headers.sh`).
	 *
	 * On by default, a named exception in AGENTS.md: it changes which headers
	 * Breeze saves, and only where the server already sends them. Set `false`
	 * to keep Breeze's own list.
	 *
	 * @var bool
	 */
	protected bool $breeze_skip_server_headers = true;

	/**
	 * Read the WPForms CAPTCHA provider as `none` on a local install.
	 *
	 * A CAPTCHA key (Cloudflare Turnstile, reCAPTCHA, hCaptcha) is bound to the
	 * production domain, so the widget cannot pass on a local install. Its
	 * script from the provider's domain also fails a local screenshot run that
	 * allows only local requests. With the flag on, `WPFormsConfigBridge`
	 * returns `none` for `captcha-provider` when `wp_get_environment_type()`
	 * is `local`. WPForms then prints no widget, loads no script and skips the
	 * server check. The database keeps its settings.
	 *
	 * A non-empty `WPFORMS_CAPTCHA_PROVIDER` always wins, for example to try
	 * Cloudflare's always-pass test keys locally. Staging and production are
	 * not touched: a public staging site keeps its spam protection.
	 *
	 * On by default, a named exception in AGENTS.md: it changes only a local
	 * install, where the CAPTCHA cannot work. Set `false` to keep the saved
	 * provider.
	 *
	 * @var bool
	 */
	protected bool $wpforms_local_captcha_off = true;

	/**
	 * Send a WPForms notification without attachments when they are too large.
	 *
	 * A notification with "Enable File Upload Attachments" can grow past the
	 * mail server's size limit. The server then rejects the whole message and
	 * no recipient gets the entry. With the flag on,
	 * `WPForms\AttachmentSizeGuard` removes the attachments when they exceed
	 * 20 MB together and adds a link to the entry in wp-admin, where the files
	 * stay available. `timber_kit_wpforms_attachment_max_bytes` changes the
	 * limit.
	 *
	 * Off by default: it changes the email a recipient gets.
	 *
	 * @var bool
	 */
	protected bool $wpforms_attachment_size_guard = false;

	/** @var bool Surface a Site Health warning when the live response carries a managed security header more than once — the signature of a second, server-level source (Apache .htaccess mod_headers, nginx add_header, a security plugin) emitting the same headers $security_headers already sends. Only registered when $security_headers is on. */
	protected bool $warn_duplicate_security_headers = true;

	/**
	 * Surface the Porta recommended-settings board in Tools → Site Health
	 * (phase 1: security checks). Read-only — the board verifies effective
	 * state against expectations declared in code; it never writes. Opt-in
	 * because it adds admin-visible site_status_tests entries.
	 *
	 * @var bool
	 */
	protected bool $site_health = false;

	/**
	 * Whether to pass animated sources (animated AVIF / WebP / GIF) through the
	 * resizer untouched. Default **true** — animated sources are detected (Imagick
	 * frame count unioned with a structural byte-sniff, so even sources the backend
	 * under-decodes are caught) and the original is served unchanged; animation is
	 * preserved.
	 *
	 * Set **false** to opt out: animated sources then flow into the normal
	 * single-frame resize pipeline, which re-encodes them and flattens the
	 * animation to its first frame (the legacy behaviour). Only do this if you
	 * have a reason to want the flattened, resized variant.
	 *
	 * @var bool
	 */
	protected bool $resizer_skip_animated = true;

	/**
	 * Whether a Resizer variant's quality is part of its cache key.
	 *
	 * The cache key is dimensions and crop style. Quality is absent, so
	 * re-cutting the same dimensions at a different quality serves the file
	 * generated the first time and the new quality appears to do nothing.
	 *
	 * Set **true** to include it. Off by default because switching it on
	 * relocates every variant whose quality is not 100: the previously
	 * generated files orphan in the cache directory and the public URLs
	 * change. Since 1.53.0 the package default quality is 80, so a project on
	 * the default gets `-q80` paths when it opts in.
	 *
	 * @var bool
	 */
	protected bool $resizer_quality_in_cache_key = false;

	/**
	 * Put the source image's upload directory in the resizer cache key.
	 *
	 * Off by default. Two uploads that share a name -- the same name in two
	 * months, or the same name with two extensions -- occupy one cache path
	 * without this, and whichever renders first decides what the other one
	 * shows. Set **true** to separate them.
	 *
	 * Switching it on relocates **every** derivative, including a source at
	 * the uploads root: the name now carries the source's own extension, so
	 * `hero.avif` becomes `hero.png.avif` even where no directory is added.
	 * The old files orphan and the public URLs change. Run
	 * `wp timber-kit migrate-image-cache` to move them instead of re-encoding
	 * them — a site with year/month folders switched off needs it too.
	 *
	 * @var bool
	 */
	protected bool $resizer_source_path_in_cache_key = false;

	/**
	 * Site-wide version appended to every resizer derivative URL as `?v=`.
	 *
	 * Empty by default, which leaves URLs unchanged. Set or bump it to force
	 * browsers, the proxy and a CDN to fetch derivatives again, for example
	 * after they were regenerated at the same path. It changes URLs only: files on disk are not
	 * regenerated, and a CDN set to ignore query strings does not see it.
	 * Purge the page cache so HTML carries the new URLs.
	 *
	 * @var string
	 */
	protected string $resizer_cache_version = '';

	/**
	 * Factors of the tuple size for additional files of each resizer variant.
	 *
	 * Empty by default: one file per variant, output unchanged. With
	 * `array( 0.5, 2 )` each entry gains `srcset`, a list of the same cut at half,
	 * full and double size, so the browser can pick by painted width and pixel
	 * density. The template must print the key. No additional file is larger than
	 * its source. The first render after a change encodes the additional files.
	 *
	 * @var array<int, float|int>
	 */
	protected array $resizer_srcset = array();

	/**
	 * Keep a small upload at its own size instead of enlarging it.
	 *
	 * Off by default: an upload smaller than a resizer variant is enlarged to it,
	 * which adds bytes and no detail. Set **true** to stop at the largest box of
	 * the variant's aspect ratio inside the upload. Only those variants get a new
	 * path. Check images that take their size from the file, for example
	 * `max-w-full h-auto` without `w-full`: they are drawn smaller.
	 *
	 * @var bool
	 */
	protected bool $resizer_skip_upscale = false;

	/**
	 * Which field holds each post type's social preview image.
	 *
	 * `[ 'project' => 'hero_image' ]`, or a list to try in order:
	 * `[ 'post' => [ 'lead_image', 'hero_image' ] ]`. A post type left out
	 * falls back to its featured image, so an empty map is today's behaviour.
	 *
	 * Consumed by `SocialImage::forPost()`, which the `$social_image_bridge`
	 * flag below wires into an SEO plugin.
	 *
	 * @var array<string, string|array<int, string>>
	 */
	protected array $social_image_fields = array();

	/**
	 * Hand the resolved preview image to an SEO plugin's og:image.
	 *
	 * `false` (default) wires nothing. `true` detects the SEO plugin active on
	 * the site — one per site is the norm, so naming it is configuration the
	 * package can derive. A key from `SocialImageBridge::supported()` forces
	 * one, for the rare site where detection would pick the wrong plugin.
	 *
	 * Off by default because it changes a rendered tag on every post of a
	 * mapped type, which is exactly the kind of surprise a consumer should opt
	 * into. A post whose social image the editor chose by hand in the plugin's
	 * own panel is left alone either way.
	 *
	 * @var string|bool
	 */
	protected string|bool $social_image_bridge = false;

	/**
	 * Emit a self-referencing canonical on paginated routes.
	 *
	 * On by default -- a deliberate, approved exception to this file's own
	 * default-off rule for new behaviour (see `AGENTS.md` § Feature flags &
	 * breaking changes). It is safe on because `Pagination::append()` is
	 * idempotent and reads the site's own pagination base: on a site whose
	 * listings are real post-type archives, the plugin already emits the
	 * correct canonical, and re-deriving it from that same canonical produces
	 * the identical string -- the filter is a no-op there. It only changes
	 * output on the case the flag exists for: a listing rendered by a block on
	 * an ordinary page, where the plugin sees a singular post and emits page
	 * one's URL for every page.
	 */
	protected bool $seo_canonical_pagination = true;

	/**
	 * Slim orchestrator — resolves theme identity, delegates hook registration
	 * to concern-focused private methods, then hands off to Timber\Site.
	 *
	 * @return void
	 */
	public function __construct() {
		$this->theme_name = $this->resolveThemeName();

		$this->registerTimberHooks();
		$this->registerBootstrapHooks();
		$this->registerAssetHooks();
		$this->registerBlockHooks();
		$this->registerAcfHooks();
		$this->registerAdminAndEditorHooks();
		$this->registerMediaHooks();
		$this->registerMiscHooks();
		$this->registerSecurityHardeningHooks();
		$this->registerCommentDisablingHooks();
		$this->registerPerformanceHooks();
		$this->registerSiteHealthHooks();
		$this->registerSeoHooks();

		$this->setup_dev_media_proxy();
		$this->setup_wpforms_config_bridge();
		$this->setup_wpforms_attachment_size_guard();
		$this->setup_breeze_warmup_sitemap();
		$this->setup_breeze_server_headers();
		$this->setup_breeze_ad_parameters();
		$this->registerCliCommands();

		parent::__construct();
	}

	/**
	 * Resolve the theme's text domain from the active WordPress theme.
	 * Extracted from __construct so the constructor is purely declarative.
	 *
	 * Return type is narrowed to `string` because `php-stubs/wordpress-stubs`
	 * proves `WP_Theme::get('TextDomain')` always returns a string — `TextDomain`
	 * is part of `WP_Theme::HEADERS`, so the underlying `$this->headers` lookup
	 * never short-circuits to `false`. The `$theme_name` property keeps its
	 * `string|false` shape for general safety, but this resolver is specific
	 * to `TextDomain` and benefits from the stricter type.
	 *
	 * @return string
	 */
	private function resolveThemeName(): string {
		$theme = wp_get_theme();
		$name  = $theme->get( 'TextDomain' );
		return is_string( $name ) ? $name : '';
	}

	/**
	 * Register WP-CLI commands (no-op outside a WP-CLI context).
	 *
	 * `timber-kit prune-originals` reclaims disk space from preserved `-scaled`
	 * originals — a deliberate opt-in sweep, never an on-upload hook. See
	 * {@see \Parisek\TimberKit\OriginalImagePruner}.
	 *
	 * `timber-kit rescale-originals` is its counterpart: it re-runs the upload
	 * pipeline from those originals, so a raised `$big_image_size_threshold`
	 * reaches images uploaded under a lower one. See
	 * {@see \Parisek\TimberKit\OriginalImageRescaler}.
	 *
	 * `timber-kit regenerate-image-cache` re-encodes resizer derivatives at
	 * their existing paths, so a live site never serves a 404 for one. See
	 * {@see \Parisek\TimberKit\ImageCacheRegenerator}.
	 *
	 * `timber-kit wpml-cleanup-theme-domain` is the companion cleanup for
	 * `$wpml_theme_domain_authoritative` — it purges the WPML String
	 * Translation rows and compiled `.mo`/`.l10n.php`/`.json` files that were
	 * already registered for the theme's domain before the exclusion took
	 * effect. See
	 * {@see \Parisek\TimberKit\Cli\WpmlCleanupThemeDomainCommand}.
	 *
	 * @return void
	 */
	private function registerCliCommands(): void {
		if ( ! class_exists( '\WP_CLI' ) ) {
			return;
		}

		\WP_CLI::add_command( 'timber-kit prune-originals', \Parisek\TimberKit\Cli\PruneOriginalsCommand::class );
		\WP_CLI::add_command(
			'timber-kit rescale-originals',
			new \Parisek\TimberKit\Cli\RescaleOriginalsCommand(
				new \Parisek\TimberKit\OriginalImageRescaler(
					fn ( int $id ) => $this->purge_cached_images( $id ),
					fn ( int $id ): array => $this->attachments_sharing_file( $id )
				)
			)
		);
		\WP_CLI::add_command( 'timber-kit convert-utf8mb4', \Parisek\TimberKit\Cli\ConvertUtf8mb4Command::class );
		\WP_CLI::add_command( 'timber-kit updates', \Parisek\TimberKit\Cli\UpdatesCommand::class );
		\WP_CLI::add_command( 'timber-kit acfml-sync-preferences', \Parisek\TimberKit\Cli\AcfmlSyncPreferencesCommand::class );
		\WP_CLI::add_command( 'timber-kit wpml-sync-copy-fields', \Parisek\TimberKit\Cli\WpmlSyncCopyFieldsCommand::class );
		\WP_CLI::add_command( 'timber-kit acf-key-rows', \Parisek\TimberKit\Cli\AcfKeyRowsCommand::class );
		\WP_CLI::add_command( 'timber-kit wpml-cleanup-theme-domain', \Parisek\TimberKit\Cli\WpmlCleanupThemeDomainCommand::class );
		\WP_CLI::add_command( 'timber-kit wpml-block-override-audit', \Parisek\TimberKit\Cli\WpmlBlockOverrideAuditCommand::class );
		\WP_CLI::add_command( 'timber-kit outage-screen', \Parisek\TimberKit\Cli\OutageScreenCommand::class );
		\WP_CLI::add_command( 'timber-kit migrate-image-cache', \Parisek\TimberKit\Cli\MigrateImageCacheCommand::class );
		\WP_CLI::add_command( 'timber-kit clear-image-cache', \Parisek\TimberKit\Cli\ClearImageCacheCommand::class );
		\WP_CLI::add_command( 'timber-kit regenerate-image-cache', \Parisek\TimberKit\Cli\RegenerateImageCacheCommand::class );
		// Registered regardless of $svg_dimensions: a sweep a human runs on purpose
		// is opt-in by being typed, and the existing backlog needs fixing on
		// projects that have not flipped the upload flag.
		\WP_CLI::add_command( 'timber-kit svg-dimensions', \Parisek\TimberKit\Cli\SvgDimensionsCommand::class );
		// The same check set Site Health shows, for a fleet probe or an agent.
		\WP_CLI::add_command(
			'timber-kit health',
			new \Parisek\TimberKit\Cli\HealthCommand( fn (): array => $this->health_check_set() )
		);
	}

	/**
	 * Register Timber/Twig integration hooks — context, template loader,
	 * namespace registration, image URL rewriting, cache location, and the
	 * per-post block cache invalidation handler.
	 *
	 * @return void
	 */
	private function registerTimberHooks(): void {
		add_filter( 'timber/context', array( $this, 'timber_context' ) );

		// Helpers::formatLink() memoizes resolved link URLs in-process. That is
		// safe for a web request, which ends before a permalink can change, and
		// unsafe for WP-CLI or a worker, where one process handles many units of
		// work: a command that renames a slug and then formats a link to it would
		// be handed the permalink from before the rename. clean_post_cache fires
		// whenever a post's caches are invalidated, which is exactly when a
		// permalink can have moved, so the memo follows the same boundary.
		add_action( 'clean_post_cache', array( Helpers::class, 'flushTranslatedLinkUrls' ) );
		add_action( 'clean_post_cache', array( Helpers::class, 'flushResolvedPostIds' ) );
		add_filter( 'timber/twig', array( $this, 'timber_twig' ) );
		add_filter( 'timber/loader/loader', array( $this, 'timber_twig_loader' ) );
		add_filter( 'timber/locations', array( $this, 'register_timber_kit_namespace' ), 20 );
		add_action( 'acf/save_post', array( BlockRenderer::class, 'flushPostBlockCache' ), 20 );
		add_action( 'timber/twig/environment/options', array( $this, 'timber_cache_location' ), 10, 1 );
		Helpers::setTwigAutoescape( $this->twig_autoescape );
		if ( $this->twig_autoescape ) {
			// After timber_cache_location(), whose path it extends.
			add_filter( 'timber/twig/environment/options', array( $this, 'timber_twig_autoescape' ), 20 );
		}
		add_action( 'timber/image/new_url', array( $this, 'timber_image_new_url' ) );
		add_action( 'timber/image/new_path', array( $this, 'timber_image_new_path' ) );
	}

	/**
	 * Register theme bootstrap hooks — theme_supports on after_setup_theme,
	 * menu registration and post type registration on init/acf/init.
	 *
	 * @return void
	 */
	private function registerBootstrapHooks(): void {
		add_action( 'after_setup_theme', array( $this, 'theme_supports' ) );
		add_action( 'init', array( $this, 'register_menus' ) );
		add_action( 'init', array( $this, 'setup_breadcrumb_labels' ), 1 );
		add_action( 'acf/init', array( $this, 'register_post_types' ) );
	}

	/**
	 * Register asset enqueueing hooks — block assets, font preloading,
	 * admin scripts, editor assets, and the conditional SVG favicon filter.
	 *
	 * @return void
	 */
	private function registerAssetHooks(): void {
		add_action( 'enqueue_block_assets', array( $this, 'assets' ) );
		add_action( 'wp_preload_resources', array( $this, 'preload_resources' ) );
		if ( $this->acfml_skip_frontend_field_translation ) {
			add_filter( 'acfml_should_translate_acf_entity', array( $this, 'acfml_should_translate_acf_entity' ) );
		}
		add_action( 'send_headers', array( $this, 'send_preload_headers' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_assets' ) );
		add_filter( 'block_editor_settings_all', array( $this, 'inject_font_editor_styles' ), 10, 2 );
		if ( $this->site_icon_tags && '' !== $this->favicon_image_file() ) {
			// Both filters are needed. site_icon_meta_tags supplies the markup;
			// get_site_icon_url exists to make has_site_icon() true, which is the
			// gate wp_site_icon() returns on before any filter runs.
			add_filter( 'get_site_icon_url', array( $this, 'get_site_icon_url' ), 10, 3 );
			add_filter( 'site_icon_meta_tags', array( $this, 'site_icon_meta_tags' ) );
		} elseif ( ! $this->site_icon_tags && is_file( get_template_directory() . '/static/' . $this->favicon_path ) ) {
			add_filter( 'get_site_icon_url', array( $this, 'get_site_icon_url' ), 10, 3 );
		}
	}

	/**
	 * Register Gutenberg block hooks — block type allowlist, block registration,
	 * render pipeline filters, block categories, and ACF block-related actions.
	 *
	 * @return void
	 */
	private function registerBlockHooks(): void {
		if ( $this->restrict_allowed_blocks ) {
			add_filter( 'allowed_block_types_all', array( $this, 'allowed_block_types_all' ), 10, 2 );
		}
		add_action( 'init', array( $this, 'gutenberg_blocks' ) );
		add_action( 'acf/init', array( $this, 'acf_options_page' ) );
		$this->registerOptionsPageAdminHooks();
		add_action( 'acf/save_post', array( $this, 'clear_cache_on_options_save' ), 20 );
		add_action( 'acf/fields/google_map/api', array( $this, 'acf_google_map_api' ) );
		add_filter( 'render_block_data', array( $this, 'render_block_data' ), 10, 3 );
		add_filter( 'render_block', array( $this, 'render_block' ), 10, 2 );
		add_filter( 'block_categories_all', array( $this, 'block_categories_all' ) );
		if ( $this->wpml_block_override ) {
			// Opt-in render-time Copy-field sync for ACF blocks under WPML.
			// register() self-guards on WPML + ACF Pro, so it no-ops otherwise.
			add_action( 'init', array( WpmlBlockOverride::class, 'register' ) );
			if ( $this->wpml_block_override_skip_wp_editor ) {
				add_filter( 'timber_kit/wpml_block_override/should_override', array( WpmlBlockOverride::class, 'skipWordPressEditorPages' ), PHP_INT_MAX, 2 );
			}
		}
	}

	/**
	 * Wire the admin-side options-page behaviour, only where a consumer asks
	 * for it: the box state behind $acf_options_page_box_state, the closed
	 * list behind a `collapsed` entry, and the submenu label behind a
	 * `menu_title` entry. With none of them, nothing is wired.
	 *
	 * @return void
	 */
	private function registerOptionsPageAdminHooks(): void {
		$collapsed  = false;
		$menu_title = false;
		foreach ( $this->options_pages as $page ) {
			$collapsed  = $collapsed || ! empty( $page['collapsed'] );
			$menu_title = $menu_title || isset( $page['menu_title'] );
		}

		if ( $this->acf_options_page_box_state || $collapsed ) {
			add_filter( 'get_user_option_closedpostboxes_acf_options_page', array( $this, 'acf_options_page_closed_boxes' ), 10, 3 );
		}
		if ( $this->acf_options_page_box_state ) {
			add_filter( 'get_user_option_meta-box-order_acf_options_page', array( $this, 'acf_options_page_box_order' ), 10, 3 );
		}
		if ( $menu_title ) {
			// After ACF, which builds the options-page menu at priority 99.
			add_action( 'admin_menu', array( $this, 'acf_options_page_submenu_labels' ), 100 );
		}
	}

	/**
	 * Register ACF JSON sync and field-formatting hooks — load/save paths,
	 * save filename, wysiwyg sanitization, and post-object value fix. Plus the
	 * opt-in `acf/settings/enable_datastore` filter when `$acf_datastore` is on.
	 *
	 * @return void
	 */
	private function registerAcfHooks(): void {
		add_filter( 'acf/settings/load_json', array( $this, 'acf_load_json' ) );
		add_filter( 'acf/json/save_paths', array( $this, 'acf_json_save_paths' ), 10, 2 );
		add_filter( 'acf/json/save_file_name', array( $this, 'acf_json_save_file_name' ), 10, 3 );
		add_filter( 'acf/update_value/type=wysiwyg', array( $this, 'sanitize_acf_editor_value' ), 10, 1 );
		add_filter( 'acf/format_value/type=post_object', array( $this, 'fix_wrong_acf_orders_with_ids' ), 10, 3 );
		// Field groups are memoized per screen for the render; a change in the same
		// request must not be answered from the list read before it. ACF fires
		// these four dynamically as "acf/{$verb}_{$hook_name}", which is why a
		// literal grep for them finds nothing.
		foreach ( array( 'update', 'delete', 'trash', 'untrash' ) as $verb ) {
			add_action( 'acf/' . $verb . '_field_group', array( Helpers::class, 'flushFieldGroups' ) );
		}
		if ( $this->acf_json_keep_on_delete ) {
			// acf/init runs after ACF constructs ACF_Local_JSON, so the
			// listeners exist by the time the guard tries to remove them.
			add_action( 'acf/init', array( $this, 'acf_json_keep_local_on_delete' ) );
		}
		if ( $this->acf_datastore ) {
			// Opt-in: route ACF saves through the REST/datastore path so values land
			// in revisions + autosave. Site-wide boolean — see the $acf_datastore
			// docblock for why a per-post-type gate would silently disable it.
			add_filter( 'acf/settings/enable_datastore', '__return_true' );
		}
	}

	/**
	 * Register admin UI and editor hooks — template redirect, page templates,
	 * post list filters, admin bar, admin head, ACF admin footer, TinyMCE,
	 * and the frontend search post-type filter.
	 *
	 * @return void
	 */
	private function registerAdminAndEditorHooks(): void {
		add_action( 'template_redirect', array( $this, 'template_redirect' ), 0 );
		add_filter( 'theme_page_templates', array( $this, 'theme_page_templates' ) );
		add_action( 'restrict_manage_posts', array( $this, 'restrict_manage_posts' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar_menu' ), 100 );
		add_action( 'admin_head', array( $this, 'hide_core_update_notifications' ), 1 );
		add_action( 'acf/input/admin_footer', array( $this, 'acf_input_admin_footer' ) );
		add_filter( 'tiny_mce_before_init', array( $this, 'tiny_mce_before_init' ) );
		if ( $this->mce_exclude_editor_styles ) {
			add_filter( 'mce_css', array( $this, 'mce_css' ) );
		}
		// With $disable_search on, the main search query is a 404 and the filter has nothing to scope.
		if ( ! $this->disable_search ) {
			add_filter( 'pre_get_posts', array( $this, 'search_post_type_filter' ) );
		}
		if ( $this->wpml_menu_sync_read_only ) {
			if ( did_action( 'init' ) ) {
				// Built during init: priority 0 would never run. register() hooks the guard or blocks the screen.
				MenuSyncReadOnly::register();
			} else {
				// Priority 0, so register() can still hook the guard on init priority 1.
				add_action( 'init', array( MenuSyncReadOnly::class, 'register' ), 0 );
			}
		}
	}

	/**
	 * Register media-processing hooks — image attributes, JPEG quality,
	 * global styles removal, attachment cleanup, duplicate upload prevention,
	 * and the conditional filename sanitization and upload-resize filters.
	 *
	 * @return void
	 */
	private function registerMediaHooks(): void {
		add_filter( 'wp_get_attachment_image_attributes', array( $this, 'wp_get_attachment_image_attributes' ), 10, 2 );
		add_filter( 'jpeg_quality', array( $this, 'jpeg_quality' ) );
		add_filter( 'wp_editor_set_quality', array( $this, 'wp_editor_set_quality' ) );
		if ( $this->remove_global_styles ) {
			add_action( 'init', array( $this, 'remove_global_styles_and_svg_filters' ) );
		}
		add_action( 'delete_attachment', array( $this, 'cleanup_cached_images' ) );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'prevent_duplicate_filename_uploads' ), 10, 1 );
		// Media processing (replaces clean-image-filenames + imsanity plugins)
		if ( $this->clean_image_filenames ) {
			add_filter( 'sanitize_file_name', array( $this, 'clean_uploaded_filename' ), 10, 1 );
		}
		// Image downscaling — drive WordPress core's native big_image_size_threshold
		// instead of resizing on wp_handle_upload (which fought core's own 2560 cap
		// and missed non-media-library upload paths). Registered unconditionally:
		// timber-kit is authoritative over the threshold across the fleet, and the
		// callback returns 0 to disable core scaling entirely. See the callback note.
		add_filter( 'big_image_size_threshold', array( $this, 'big_image_size_threshold' ), 10, 1 );
		// Priority 20, deliberately above the default: svg-support and friends hook
		// this at 10, and the contract here is to fill only what they left empty.
		// Racing them at the same priority would decide the winner by load order.
		if ( $this->svg_dimensions ) {
			add_filter(
				'wp_generate_attachment_metadata',
				array( new \Parisek\TimberKit\SvgDimensions(), 'filterGeneratedMetadata' ),
				20,
				2
			);
		}
	}

	/**
	 * Register miscellaneous one-off hooks — disables wptexturize (Alpine.js
	 * compatibility) and CF7 paragraph auto-wrapping.
	 *
	 * @return void
	 */
	private function registerMiscHooks(): void {
		// Disable wptexturize to prevent WordPress from converting quotes in Alpine.js x-data attributes
		// Without this, Alpine.js attributes like x-data="{ open: false }" get converted to curly quotes
		// which breaks JavaScript parsing
		// https://core.trac.wordpress.org/ticket/29882
		add_filter( 'run_wptexturize', '__return_false' );
		// CF7 autop disable
		add_filter( 'wpcf7_autop_or_not', '__return_false' );
		if ( $this->clear_cache_on_menu_update ) {
			add_action( 'wp_update_nav_menu', array( $this, 'clear_cache_on_menu_update' ) );
		}
		if ( $this->wpml_skip_empty_translation_job_fields ) {
			add_filter( 'wpml_tm_translation_job_data', array( $this, 'wpml_skip_empty_translation_job_fields' ) );
		}
		if ( $this->acf_key_rows_repair_on_translation ) {
			add_action( 'wpml_pro_translation_completed', array( $this, 'acf_key_rows_repair_on_translation' ) );
		}
		if ( $this->wpml_theme_domain_authoritative ) {
			add_filter( 'option_icl_st_settings', array( $this, 'wpml_exclude_theme_domain_from_st' ) );
			add_filter( 'default_option_icl_st_settings', array( $this, 'wpml_exclude_theme_domain_from_st_default' ) );
			add_filter( 'pre_update_option_icl_st_settings', array( $this, 'wpml_keep_theme_domain_exclusion_runtime_only' ) );
			// Runs before override_load_textdomain, where String Translation loads its compiled file.
			add_filter( 'pre_load_textdomain', array( $this, 'wpml_keep_theme_mo_authoritative' ), 10, 3 );
		}
	}

	/**
	 * Register security hardening and cleanup hooks — all 14 feature-gated blocks
	 * (wp_head cleanup, XML-RPC, emojis, feeds, search, dashboard, admin bar,
	 * editor role, pingbacks, REST users, application passwords, author enumeration,
	 * file editing, WP generator).
	 *
	 * @return void
	 */
	private function registerSecurityHardeningHooks(): void {
		// Security & cleanup hooks (consolidated from portadesign.php plugin)
		if ( $this->cleanup_wp_head ) {
			add_action( 'init', array( $this, 'cleanup_wp_head' ) );
		}
		if ( $this->disable_xmlrpc ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'wp_headers', array( $this, 'remove_x_pingback_header' ) );
		}
		if ( $this->disable_emojis ) {
			add_action( 'init', array( $this, 'disable_emojis' ) );
		}
		if ( $this->disable_feeds ) {
			add_action( 'init', array( $this, 'disable_feeds' ) );
		}
		if ( $this->disable_search ) {
			add_action( 'parse_query', array( $this, 'disable_search' ) );
		}
		if ( $this->cleanup_dashboard ) {
			add_action( 'wp_dashboard_setup', array( $this, 'cleanup_dashboard_widgets' ), 999 );
			add_action( 'admin_menu', array( $this, 'cleanup_dashboard_menu' ), 99 );
		}
		if ( $this->cleanup_admin_bar ) {
			add_action( 'admin_bar_menu', array( $this, 'cleanup_admin_bar_items' ), 1200 );
		}
		if ( $this->editor_role_enhancements ) {
			add_action( 'admin_menu', array( $this, 'editor_admin_menu' ), 999 );
			add_filter( 'map_meta_cap', array( $this, 'editor_privacy_page_cap' ), 1, 4 );
			add_filter( 'login_redirect', array( $this, 'editor_login_redirect' ), 10, 3 );
			add_filter( 'wpml_user_can_translate', array( $this, 'editor_wpml_translate' ), 10, 2 );
		}
		if ( $this->disable_self_pingbacks ) {
			add_action( 'pre_ping', array( $this, 'disable_self_pingbacks' ) );
		}
		if ( $this->restrict_rest_users ) {
			add_filter( 'rest_authentication_errors', array( $this, 'restrict_rest_users_endpoint' ) );
		}
		if ( $this->disable_application_passwords ) {
			add_filter( 'wp_is_application_passwords_available', '__return_false' );
		}
		if ( $this->disable_404_permalink_guess ) {
			add_filter( 'do_redirect_guess_404_permalink', '__return_false' );
		}
		if ( $this->block_author_enumeration ) {
			// Priority 9 runs before redirect_canonical (priority 10), so the username-revealing redirect never fires.
			add_action( 'template_redirect', array( $this, 'block_author_enumeration' ), 9 );
		}
		if ( $this->disable_author_archives ) {
			// Same hook and priority as the ?author=N guard, because this is the
			// same vector: that guard blocks the redirect, this one closes the
			// URL it redirects to.
			add_action( 'template_redirect', array( $this, 'disable_author_archives' ), 9 );
		}
		if ( $this->disable_file_editing && ! defined( 'DISALLOW_FILE_EDIT' ) ) {
			define( 'DISALLOW_FILE_EDIT', true );
		}
		if ( $this->remove_wp_generator ) {
			// Filtering the_generator suppresses the version string in wp_head AND in every feed generator.
			add_filter( 'the_generator', '__return_empty_string' );
		}
		if ( $this->remove_wpml_generator ) {
			// WPML prints its tag from wp_head at priority 10; unhook it before that runs.
			add_action( 'wp_head', array( $this, 'remove_wpml_generator_tag' ), 0 );
		}
		if ( $this->disable_author_sitemap || $this->disable_author_archives ) {
			// Drops /wp-sitemap-users-1.xml — the third username-enumeration vector alongside REST + ?author=.
			//
			// Disabling the archives implies dropping the sitemap, whatever the
			// other flag says: an archive that answers 404 must not be listed
			// anywhere, and a sitemap full of 404s is worse than no sitemap
			// entry. The two flags cannot sensibly disagree, so they are not
			// allowed to.
			add_filter( 'wp_sitemaps_add_provider', array( $this, 'disable_author_sitemap_provider' ), 10, 2 );
		}
		if ( $this->security_headers ) {
			// wp_headers (same point as the X-Pingback removal) → filterable array, not raw header() calls.
			add_filter( 'wp_headers', array( $this, 'security_headers' ) );

		}
	}

	/**
	 * Register comment-disabling hooks — isolated from the main security block
	 * because the 30-line disable_comments gate deserves its own concern boundary.
	 *
	 * @return void
	 */
	private function registerCommentDisablingHooks(): void {
		if ( $this->disable_comments ) {
			// Late priority sweeps any post types already registered on `init`.
			add_action( 'init', array( $this, 'disable_comments' ), PHP_INT_MAX );
			// Per-post-type hook catches anything registered after the sweep (later hooks, later priorities).
			add_action( 'registered_post_type', array( $this, 'disable_comments_for_post_type' ) );
			add_filter( 'comments_open', '__return_false', 20 );
			add_filter( 'pings_open', '__return_false', 20 );
			add_filter( 'comments_array', '__return_empty_array' );
			add_action( 'admin_menu', array( $this, 'disable_comments_admin_menu' ), 999 );
			add_action( 'load-edit-comments.php', array( $this, 'disable_comments_admin_redirect' ) );
			add_action( 'load-options-discussion.php', array( $this, 'disable_comments_admin_redirect' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'disable_comments_dequeue_scripts' ) );
			// REST: 404 standard public comment requests on /wp/v2/comments without
			// stripping the route — non-standard comment_type values (note/review/
			// editorial-comment/order_note/…) used by WP 6.9+ editor notes and
			// several plugins must still pass through.
			add_filter( 'rest_pre_dispatch', array( $this, 'disable_comments_rest_pre_dispatch' ), 10, 3 );
			// REST: defense in depth — block insertion of standard public comments
			// even if a plugin re-registers a route. Non-standard types pass through
			// for the same reason as the dispatch filter above.
			add_filter( 'rest_pre_insert_comment', array( $this, 'disable_comments_rest_insertion' ) );
			// XML-RPC: strip comment + pingback methods (no-op when $disable_xmlrpc is true).
			add_filter( 'xmlrpc_methods', array( $this, 'disable_comments_xmlrpc_methods' ) );
			// HTTP: drop X-Pingback header even when XML-RPC remains enabled site-wide.
			add_filter( 'wp_headers', array( $this, 'remove_x_pingback_header' ) );
			// Defaults: force closed for any post type that respects core defaults.
			add_filter( 'pre_option_default_comment_status', fn() => 'closed' );
			add_filter( 'pre_option_default_ping_status', fn() => 'closed' );
			// Frontend: suppress the comments-only RSS link without depending on $disable_feeds.
			add_filter( 'feed_links_show_comments_feed', '__return_false', -1 );
		}
	}

	/**
	 * Register performance hooks — Speculation Rules filter (`wp_speculation_rules_configuration`)
	 * and the redundant-plugin Site Health check. Both are gated by their own feature flags so
	 * a project that genuinely needs to keep the standalone Speculation Rules plugin (or stay on
	 * WP core defaults) can opt out independently.
	 *
	 * @return void
	 */
	private function registerPerformanceHooks(): void {
		if ( null !== $this->speculation_rules ) {
			add_filter( 'wp_speculation_rules_configuration', array( $this, 'configure_speculation_rules' ) );
		}
		// The Site Health tests of these two flags run through the check
		// registry (standalone_health_checks()); only the debug section stays here.
		if ( $this->resizer_format_health ) {
			add_filter( 'debug_information', array( $this, 'site_health_resizer_formats_debug' ) );
		}
		if ( array() !== $this->social_image_fields ) {
			add_filter(
				'timber_kit_social_image_fields',
				function () {
					return $this->social_image_fields;
				}
			);
		}
		if ( false !== $this->social_image_bridge && '' !== $this->social_image_bridge ) {
			SocialImageBridge::register( $this->social_image_bridge );
		}
		if ( $this->resizer_quality_in_cache_key ) {
			// Default is false (quality absent from the key, the historic paths).
			// Opting in relocates every variant whose quality is not 100.
			add_filter( 'timber_kit_resizer_quality_in_cache_key', '__return_true' );
		}
		if ( '' !== $this->resizer_cache_version ) {
			$version = $this->resizer_cache_version;
			add_filter( 'timber_kit_resizer_cache_version', static fn (): string => $version );
		}
		if ( array() !== $this->resizer_srcset ) {
			$factors = $this->resizer_srcset;
			add_filter( 'timber_kit_resizer_srcset', static fn (): array => $factors );
		}
		if ( $this->resizer_skip_upscale ) {
			add_filter( 'timber_kit_resizer_skip_upscale', '__return_true' );
		}
		if ( $this->resizer_source_path_in_cache_key ) {
			// Default is false (the historic flat paths). Opting in relocates
			// every derivative, a source at the uploads root included.
			add_filter( 'timber_kit_resizer_source_path_in_cache_key', '__return_true' );
		}
		if ( ! $this->resizer_skip_animated ) {
			// Default is true (animated sources pass through untouched). Opting out
			// (false) lets animated sources flow into the normal single-frame resize
			// pipeline, which flattens the animation — the legacy behaviour.
			add_filter( 'timber_kit_resizer_skip_animated', '__return_false' );
		}
	}

	/**
	 * Register the Site Health board (gated by $site_health, default off).
	 *
	 * @return void
	 */
	private function registerSiteHealthHooks(): void {
		// The board ($site_health) and the three standalone tests share one
		// registry, so the filter is on whenever either has something to show.
		if ( ! $this->site_health && array() === $this->standalone_health_checks() ) {
			return;
		}

		add_filter( 'site_status_tests', array( $this, 'site_health_register_checks' ) );
	}

	/**
	 * Register the self-referencing canonical (gated by
	 * $seo_canonical_pagination, default on).
	 *
	 * @return void
	 */
	private function registerSeoHooks(): void {
		$this->registerBreadcrumbSchemaSuppression();

		if ( $this->seo_not_found_title ) {
			NotFoundTitle::register();
		}

		if ( ! $this->seo_canonical_pagination ) {
			return;
		}

		Canonical::register();
	}

	/**
	 * site_status_tests callback: build the check set and hand it to the
	 * adapter. Order matters — the Base.php override runs first (the "home"
	 * customization path, visible in project diffs), then the filter (uniform
	 * low-level hook for mu-plugins / per-environment tweaks).
	 *
	 * @param mixed $tests Existing site_status_tests value.
	 * @return array<string, mixed>
	 */
	public function site_health_register_checks( $tests ): array {
		return SiteHealthAdapter::mapTests( $tests, $this->health_check_set() );
	}

	/**
	 * Every check the kit runs on this site, keyed by id: the board's
	 * defaults when $site_health is on, the standalone tests under their own
	 * flags, then the project override and `timber_kit_health_checks`.
	 *
	 * The one list Site Health and `wp timber-kit health` both read, so the
	 * two never disagree about what is checked. Anything the override or the
	 * filter returns that is not a HealthCheck is dropped.
	 *
	 * @return array<string, HealthCheck>
	 */
	public function health_check_set(): array {
		$registry = new CheckRegistry();
		$seed     = $this->site_health ? $this->default_health_checks() : array();
		foreach ( array_merge( $seed, $this->standalone_health_checks() ) as $check ) {
			$registry->add( $check );
		}

		$checks = $this->health_checks( $registry->all() );
		$checks = apply_filters( 'timber_kit_health_checks', $checks );

		return array_filter(
			is_array( $checks ) ? $checks : array(),
			static fn ( mixed $check ): bool => $check instanceof HealthCheck
		);
	}

	/**
	 * The three tests that predate the board, each under its own flag (all
	 * default on), independent of $site_health.
	 *
	 * @return list<HealthCheck>
	 */
	protected function standalone_health_checks(): array {
		$checks = array();

		if ( $this->warn_speculation_rules_plugin_redundant ) {
			$checks[] = new SiteHealthTestCheck(
				'speculation_rules_redundant',
				__( 'Speculation Rules is handled by the theme', 'timber-kit' ),
				'performance',
				HealthCheck::METHOD_CONFIG,
				array( $this, 'site_health_test_speculation_rules' )
			);
		}

		if ( $this->resizer_format_health ) {
			$checks[] = new SiteHealthTestCheck(
				'resizer_formats',
				__( 'The image resizer can decode every uploadable format', 'timber-kit' ),
				'performance',
				HealthCheck::METHOD_EFFECT,
				array( $this, 'site_health_test_resizer_formats' )
			);
		}

		// Catches a second, server-level source (e.g. an .htaccess mod_headers
		// block) duplicating the headers the theme sends, which PHP cannot see
		// or de-duplicate inline.
		if ( $this->security_headers && $this->warn_duplicate_security_headers ) {
			$checks[] = new SiteHealthTestCheck(
				'duplicate_security_headers',
				__( 'Security headers are sent exactly once', 'timber-kit' ),
				'security',
				HealthCheck::METHOD_EFFECT,
				array( $this, 'site_health_test_duplicate_security_headers' )
			);
		}

		return $checks;
	}

	/**
	 * The kit's seed check set. Split from health_checks() so a project
	 * override always receives the full defaults to prune/extend.
	 *
	 * @return list<HealthCheck>
	 */
	protected function default_health_checks(): array {
		$checks = array(
			new XmlrpcDisabled(),
			new WpVersionHidden(),
			new AuthorSitemapDisabled(),
			new FileEditingDisabled(),
			new RestUsersRestricted(),
			new Utf8mb4Tables(),
			new ResizerOutputFormatWritable(),
			new GtmContainerNotDuplicated( array() !== $this->gtm_containers && GtmContainer::enabled() ),
			new PreloadChainHealthy(),
		);

		// Registered only when the feature is on. A site that never asked for
		// sitemap warmup would otherwise carry a permanent "not built yet"
		// row, and a board with rows nobody can act on is a board nobody
		// reads.
		if ( $this->breeze_warmup_sitemap ) {
			$checks[] = new WarmupSitemapResolved();
		}

		// Only a Breeze cache replays saved headers on a hit. The check does
		// not read $security_headers: the duplicate appears with the flag off
		// too, when the web server is the only other source.
		if ( $this->breeze_is_active() ) {
			$checks[] = new SecurityHeadersSingleOnCacheHit();
			$checks[] = new AdParametersIgnored();
		}

		// Same reason: only a site that enqueues the sidebar assets needs to
		// know whether the server serves them. Both files are probed: a host
		// rule can deny .js and allow .css.
		if ( $this->admin_resizable_sidebar ) {
			$checks[] = new PackageAssetsReachable(
				$this->packageAssetUrl( '/assets/css/gutenberg-resizable-sidebar.css' ),
				$this->packageAssetUrl( '/assets/js/gutenberg-resizable-sidebar.js' ),
			);
		}

		// Only where WPForms runs. One check per rule, so a project where a
		// finding is intended drops exactly that id in health_checks(). The
		// attachment check is moot while the guard strips oversized files.
		if ( defined( 'WPFORMS_VERSION' ) || function_exists( 'wpforms' ) ) {
			$checks[] = new NotificationCheck( NotificationCheck::SENDER_DOMAIN );
			$checks[] = new NotificationCheck( NotificationCheck::REPLY_TO );
			$checks[] = new NotificationCheck( NotificationCheck::SHARED_RECIPIENTS );
			$checks[] = new SpamCheck();
			if ( ! $this->wpforms_attachment_size_guard ) {
				$checks[] = new NotificationCheck( NotificationCheck::ATTACHMENT_SIZE );
			}
		}

		// Only where ACF runs: without it no post has a field to check.
		// Only where WP Mail SMTP sends the mail. Its failure record and error
		// log are the one place a lost notification shows; nobody reads them.
		if ( function_exists( 'wp_mail_smtp' ) ) {
			$checks[] = new DeliveryCheck( DeliveryCheck::FAILING_NOW );
			$checks[] = new DeliveryCheck( DeliveryCheck::RECENT_FAILURES );
		}

		if ( function_exists( 'acf_get_field_groups' ) ) {
			$checks[] = new AcfKeyRowsPresent();
		}

		// Only where WPML runs: without it there is no translation to compare.
		if ( CopyFields::isAvailable() ) {
			$checks[] = new WpmlCopyFieldDrift();
		}

		// Only while the kit actually removes the SEO plugin's list: that is
		// the one state in which a theme without its own list loses the
		// markup. Every other site gets no row and no loopback request.
		if ( $this->seo_suppress_plugin_breadcrumb ) {
			$state = $this->breadcrumb_schema_state();
			if ( BreadcrumbSchema::shouldSuppress( $state['plugin'], $state['enabled'] ) ) {
				$checks[] = new BreadcrumbListRendered();
			}
		}

		return $checks;
	}

	/**
	 * The running SEO plugin and its own breadcrumb switch.
	 *
	 * A seam, not an extension point: the lookup asks `function_exists()`,
	 * which a unit test cannot answer reliably, so the wiring test overrides
	 * this. The lookup itself lives in `Seo\BreadcrumbSchema`, because naming
	 * a plugin here would cross the boundary `SeoBoundaryTest` enforces.
	 *
	 * @return array{plugin: ?string, enabled: ?bool}
	 */
	protected function breadcrumb_schema_state(): array {
		return BreadcrumbSchema::resolve();
	}

	/**
	 * Extension point: override in the project Base class to add project
	 * checks or drop defaults. Convention: every dropped check carries a
	 * comment explaining why, so conscious exceptions survive code review.
	 *
	 * @param array<string, HealthCheck> $checks Default checks keyed by id.
	 * @return array<string, HealthCheck>
	 */
	protected function health_checks( array $checks ): array {
		return $checks;
	}

	/**
	 * Activate dev media proxy when an upstream origin is configured.
	 *
	 * @return void
	 */
	protected function setup_dev_media_proxy(): void {
		// Resolve the upstream origin from either an explicit constant or an
		// environment variable. The constant wins when both are present so an
		// existing project that defines it keeps its exact behaviour; the env
		// fallback lets a project enable the proxy with a single line in
		// .ddev/.env (tracked, so it propagates to git worktrees) and no PHP.
		$origin = defined( 'TIMBERKIT_MEDIA_ORIGIN' )
			? (string) constant( 'TIMBERKIT_MEDIA_ORIGIN' )
			: (string) getenv( 'TIMBERKIT_MEDIA_ORIGIN', true );

		$origin = trim( $origin );
		if ( '' === $origin ) {
			return;
		}

		DevMediaProxy::register( $origin );
	}

	/**
	 * Activate the WPForms config bridge when WPForms is loaded.
	 *
	 * Only runs for projects that have WPForms active; otherwise the filter
	 * would never fire but registering it is unnecessary overhead. Passes
	 * `$wpforms_local_captcha_off` to the bridge.
	 *
	 * @return void
	 */
	protected function setup_wpforms_config_bridge(): void {
		if ( ! defined( 'WPFORMS_VERSION' ) && ! function_exists( 'wpforms' ) ) {
			return;
		}

		WPFormsConfigBridge::register( $this->wpforms_local_captcha_off );
	}

	/**
	 * Activate the WPForms attachment size guard when WPForms is loaded and
	 * `$wpforms_attachment_size_guard` is on.
	 *
	 * @return void
	 */
	protected function setup_wpforms_attachment_size_guard(): void {
		if ( ! $this->wpforms_attachment_size_guard ) {
			return;
		}
		if ( ! defined( 'WPFORMS_VERSION' ) && ! function_exists( 'wpforms' ) ) {
			return;
		}

		WPForms\AttachmentSizeGuard::register();
	}

	/**
	 * Activate the Breeze Cache Warmup sitemap feed — gated by
	 * `$breeze_warmup_sitemap` (default off; see the property docblock for
	 * why this is opt-in rather than auto-activating) and by Breeze itself
	 * being active. The per-project runtime opt-out filter
	 * (`timberkit_warmup_sitemap_enabled`, default true) is re-checked inside
	 * {@see WarmupSitemap::register()} so the module stays self-guarding.
	 *
	 * @return void
	 */
	protected function setup_breeze_warmup_sitemap(): void {
		if ( ! $this->breeze_warmup_sitemap ) {
			return;
		}

		if ( ! $this->breeze_is_active() ) {
			return;
		}

		WarmupSitemap::register(
			$this->breeze_warmup_priority,
			$this->breeze_warmup_priority_weights,
			$this->breeze_warmup_urls,
			$this->breeze_warmup_tail,
			$this->breeze_warmup_tail_batch
		);
	}

	/**
	 * Wire {@see ServerHeaders} when the site lists headers its server sends.
	 *
	 * @return void
	 */
	protected function setup_breeze_server_headers(): void {
		if ( ! $this->breeze_skip_server_headers || ! $this->breeze_is_active() ) {
			return;
		}

		ServerHeaders::register( $this->resolve_breeze_server_headers() );
	}

	/**
	 * Store the project's `timber_kit_breeze_ad_parameters` changes for Breeze.
	 *
	 * No flag: the feature is on only where wp-config.php loads
	 * `wp-config/breeze-ad-parameters.php`, and does nothing without Breeze.
	 *
	 * @return void
	 */
	protected function setup_breeze_ad_parameters(): void {
		if ( ! AdParameters::isRegistered() || ! $this->breeze_is_active() ) {
			return;
		}

		add_action( 'wp_loaded', array( AdParameters::class, 'sync' ) );
	}

	/**
	 * The header names to keep out of Breeze's replay: the managed set when the
	 * theme leaves security headers to the server, none when it sends them,
	 * then the `timber_kit_breeze_server_headers` filter.
	 *
	 * @return string[]
	 */
	protected function resolve_breeze_server_headers(): array {
		$names = $this->security_headers ? array() : ServerHeaders::DEFAULT_NAMES;

		return array_values( array_map( 'strval', (array) apply_filters( 'timber_kit_breeze_server_headers', $names ) ) );
	}

	/**
	 * Whether the Breeze plugin is loaded. Any one of its constant, its option
	 * reader or its admin class is enough.
	 *
	 * @return bool
	 */
	private function breeze_is_active(): bool {
		return defined( 'BREEZE_VERSION' ) || function_exists( 'breeze_get_option' ) || class_exists( 'Breeze_Admin' );
	}

	/**
	 * Register navigation menus defined in $this->menus.
	 *
	 * Hooked to `init`.
	 *
	 * @return void
	 */
	public function register_menus() {
		foreach ( $this->menus as $slug => $label ) {
			register_nav_menu( $slug, __( $label, $this->theme_name ) );
		}
	}

	/**
	 * Hook point for projects to populate `$breadcrumb_labels` with translated
	 * strings via `_x()` / `__()` calls.
	 *
	 * Runs on `init` (priority 1) — after WordPress has loaded the theme's
	 * textdomain, so translation functions are safe. Before `Breadcrumb`
	 * dispatcher consumes the labels (`timber/context` filter fires later
	 * during request rendering).
	 *
	 * Calling `_x()` in `Base::__construct()` to populate `$breadcrumb_labels`
	 * triggers WordPress 6.7+'s `_load_textdomain_just_in_time` notice because
	 * the constructor runs before `init`. Override this method instead — the
	 * library calls it at the right time.
	 *
	 * Default implementation is a no-op; the English defaults declared on the
	 * `$breadcrumb_labels` property apply when a project doesn't override.
	 *
	 * Example override in `Base.php`:
	 *
	 *     public function setup_breadcrumb_labels() {
	 *         $this->breadcrumb_labels = array(
	 *             'home'       => _x( 'Home', 'my_theme', 'my_theme' ),
	 *             '404'        => _x( 'Page not found', 'my_theme', 'my_theme' ),
	 *             'search'     => _x( 'Search: %s', 'my_theme', 'my_theme' ),
	 *             'pagination' => _x( 'Page %d', 'my_theme', 'my_theme' ),
	 *             'author'     => _x( 'Author: %s', 'my_theme', 'my_theme' ),
	 *         );
	 *     }
	 *
	 * **Use a string literal, not `$this->theme_name`.** The property holds the
	 * right value and resolves correctly at runtime, so the property form looks
	 * equivalent and survives a theme rename without edits. It is not
	 * equivalent: `wp i18n make-pot` cannot resolve a variable in the context
	 * or domain position, so it skips those calls entirely and writes a
	 * catalogue without them. Nothing fails — the strings simply never become
	 * translatable, and each renders as its English source with a 200 response.
	 *
	 * Measured on one theme, same command, only the argument form differing:
	 * 11 strings extracted with the property, 16 with literals, the five
	 * missing ones being exactly this set. An explicit `--domain` does not
	 * help; the context argument is the blocker.
	 *
	 * The costs are asymmetric. A literal costs a few mechanical, greppable
	 * edits once, when a theme is renamed. The property costs hand-maintenance
	 * of the catalogue for every string added afterwards, permanently. Prefer
	 * the property only in a project that does not extract PHP strings at all.
	 *
	 * WPCS flags a non-literal here (`WordPress.WP.I18n.NonSingularStringLiteral*`),
	 * which is the same rule pointing at the same problem from the lint side.
	 *
	 * Hooked to `init` (priority 1).
	 *
	 * @return void
	 */
	public function setup_breadcrumb_labels() {
		// No-op by default. Subclasses override to assign translated labels.
	}

	/**
	 * Include PHP files from templates/ directory (excluding gutenberg/) to register post types.
	 *
	 * Hooked to `acf/init`.
	 *
	 * @return void
	 */
	public function register_post_types() {

		$directory = get_template_directory() . '/templates';
		$directory_iterator = new \RecursiveDirectoryIterator( $directory, \RecursiveDirectoryIterator::SKIP_DOTS );
		$flattened = new \RecursiveIteratorIterator( $directory_iterator );

		$regex_iterator = new \RegexIterator( $flattened, '/\.php$/' );
		foreach ( $regex_iterator as $file ) {
			if ( strpos( $file->getPath(), 'gutenberg' ) === FALSE ) {
				include $file->getPathname();
			}
		}

	}

	/**
	 * Add generic variables to the global Timber context.
	 *
	 * Override in child class for project-specific context (header, footer, etc.).
	 * Hooked to `timber/context`.
	 *
	 * @param array $context The Timber context array.
	 * @return array Modified context with homeUrl, templateUrl, frontPage, langcode, and search_query.
	 */
	public function timber_context( $context ) {

		$context['homeUrl'] = get_home_url();
		$context['templateUrl'] = get_template_directory_uri() . '/static';
		$context['frontPage'] = is_front_page();
		if ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'sitepress-multilingual-cms/sitepress.php' ) ) {
			$context['langcode'] = apply_filters( 'wpml_current_language', NULL );
		} else {
			$context['langcode'] = get_bloginfo( 'language' );
		}
		$context['search_query'] = get_search_query();

		if ( $this->context_privacy_policy ) {
			$context[ $this->privacy_policy_context_key ] = get_privacy_policy_url();
		}

		// Auto-populate $context['breadcrumb'] — unless the project still ships
		// a global \Breadcrumb class (legacy convention from wordpress-base
		// versions before 1.6.0). class_exists triggers Composer's classmap
		// autoload when the class is registered (cheap; one map lookup), so
		// the guard reliably detects the legacy class even before the project
		// instantiates it.
		//
		// Skipping when legacy class exists avoids double computation — the
		// project's Base::timber_context() overrides $context['breadcrumb']
		// later anyway via its own `new \Breadcrumb()` call.
		if ( $this->autopopulate_breadcrumb && ! class_exists( '\Breadcrumb' ) ) {
			$bc = new Breadcrumb( [
				'menu_name'             => $this->breadcrumb_menu_name,
				'list_page_map'         => $this->breadcrumb_list_page_map,
				'menu_trail_post_types' => $this->breadcrumb_menu_trail_post_types,
				'include_pagination'    => $this->breadcrumb_include_pagination,
				'options_post_id'       => $this->resolve_breadcrumb_options_post_id(),
				'labels'                => $this->breadcrumb_labels,
			] );
			$context['breadcrumb'] = $bc->get();
		}

		return $context;
	}

	/**
	 * Register theme support features (title-tag, thumbnails, HTML5, editor styles, etc.).
	 *
	 * Hooked to `after_setup_theme`.
	 *
	 * @return void
	 */
	public function theme_supports() {
		// Add default posts and comments RSS feed links to head.
		// add_theme_support( 'automatic-feed-links' );

		/*
		 * Let WordPress manage the document title.
		 * By adding theme support, we declare that this theme does not use a
		 * hard-coded <title> tag in the document head, and expect WordPress to
		 * provide it for us.
		 */
		add_theme_support( 'title-tag' );

		/*
		 * Enable support for Post Thumbnails on posts and pages.
		 *
		 * @link https://developer.wordpress.org/themes/functionality/featured-images-post-thumbnails/
		 */
		add_theme_support( 'post-thumbnails' );

		/*
		 * Switch default core markup for search form, comment form, and comments
		 * to output valid HTML5.
		 */
		add_theme_support(
			'html5',
			array(
				'comment-form',
				'comment-list',
				'gallery',
				'caption',
				'script',
				'style',
				'search-form',
			)
		);

		/*
		 * Enable support for translations files.
		 *
		 * See: https://developer.wordpress.org/reference/functions/load_theme_textdomain/
		 */
		load_theme_textdomain( $this->theme_name, get_template_directory() . '/static/translations' );

		// Gutenberg enhancements
		if ( $this->gutenberg_align_wide ) {
			add_theme_support( 'align-wide' );
		}
		if ( $this->gutenberg_responsive_embeds ) {
			add_theme_support( 'responsive-embeds' );
		}
		if ( $this->gutenberg_editor_styles ) {
			add_theme_support( 'editor-styles' );
			add_editor_style( 'static/dist/css/gutenberg-editor.css' );
			// Font stylesheets are forwarded into the editor canvas via the
			// `block_editor_settings_all` filter (see inject_font_editor_styles()).
			// add_editor_style() inlines CSS into the iframe and strips the
			// originating baseURL, so relative `@font-face src: url()` paths
			// silently fail to load fonts — Gutenberg #41035.
		}
		if ( $this->gutenberg_disable_core_patterns ) {
			remove_theme_support( 'core-block-patterns' );
		}
	}

	/**
	 * Locale resolver passed to `TypographyExtension` (parisek/twig-typography
	 * ^1.3+) so `|typography` applies per-language settings (quote style,
	 * dash convention, single-character word spacing, …) for the language of
	 * the content actually being rendered.
	 *
	 * Delegates to `Helpers::getLanguage()` — the kit's existing single
	 * source of truth for language detection — rather than duplicating its
	 * WPML probe logic here. That, in turn, prefers WPML's
	 * `wpml_post_language_details` / `wpml_current_language` filters and
	 * only falls back to `get_locale()` when WPML is inactive.
	 *
	 * That fallback is `get_locale()`, deliberately not `determine_locale()`.
	 * Per WP core (`wp-includes/l10n.php`):
	 *
	 *     $determined_locale = get_locale();
	 *     if ( is_admin() ) {
	 *         $determined_locale = get_user_locale();
	 *     }
	 *     if ( isset( $_GET['_locale'] ) && 'user' === $_GET['_locale'] && wp_is_json_request() ) {
	 *         $determined_locale = get_user_locale();
	 *     }
	 *
	 * `determine_locale()` substitutes the *logged-in editor's own* locale
	 * via two distinct branches, and they cover different requests:
	 *
	 *   - `is_admin()` — classic wp-admin page loads (the post-edit screen
	 *     chrome itself, options pages, admin list tables). This branch is
	 *     `false` for a REST request, even one made *from* wp-admin.
	 *   - a JSON request carrying `?_locale=user` — this is the one that
	 *     actually matters here. The block editor's own REST calls (Gutenberg's
	 *     `apiFetch`, including the block-renderer endpoint used for
	 *     `wp-json/wp/v2/block-renderer/...` previews) are sent with
	 *     `_locale=user` precisely so core UI strings translate in the
	 *     editor's own admin language — which is `is_admin()` **false**
	 *     territory, so only this second branch catches it.
	 *
	 * Either substitution is wrong for us: the content being rendered (a
	 * post, a block preview) has its own language, which can differ from the
	 * editor's personal UI-locale preference — a Czech editor previewing an
	 * English post would otherwise get Czech typography rules from either
	 * branch. `get_locale()` makes neither substitution; it only ever
	 * returns the site's configured locale (through the `locale` filter,
	 * which WPML hooks to reflect the current front-end language), the same
	 * value on the front end, in wp-admin, and on a block-preview REST call
	 * alike. Both branches diverge from it — the JSON one is the one that
	 * actually fires during ordinary block-editor use, which is exactly
	 * where getting it wrong would be most visible.
	 *
	 * Declared as an overridable method (mirroring the `$typography_config`
	 * property already available for the settings-file path) so a theme
	 * whose language detection doesn't go through WPML — a different
	 * multilingual plugin, a custom per-post language field — can swap in
	 * its own resolver without forking `timber_twig()`.
	 *
	 * `protected`, not `public`: it's an extension point for a subclassing
	 * theme's `Base`, not a Twig-callable — unlike the `twig_*` methods
	 * nearby (`twig_xt()`, `twig_resizer_filter()`, …), which must be
	 * `public` because Twig invokes them as `[$this, 'method']` from outside
	 * the class. This method is only ever called from within `timber_twig()`
	 * itself; only the *closure it returns* crosses into Twig, so there's no
	 * external-call requirement forcing `public` here.
	 *
	 * @return callable(): string Zero-argument callable returning the current locale.
	 */
	protected function typography_locale_resolver(): callable {
		return static fn (): string => Helpers::getLanguage();
	}

	/**
	 * Register Twig extensions, filters, and functions (component_*, page_*, template_exists, etc.).
	 *
	 * Hooked to `timber/twig`.
	 *
	 * @param Environment $twig The Twig environment instance.
	 * @return Environment Modified Twig environment with all extensions and functions.
	 */
	public function timber_twig( $twig ) {
		$twig->addExtension( new StringLoaderExtension() );
		$twig->addExtension( new UniqueIdExtension() );
		$twig->addExtension( new AttributeExtension() );
		if ( $this->twig_autoescape ) {
			// The extension does this on the first create_attribute() call. A
			// collection built in PHP can be printed before that. It escapes
			// its own values.
			$twig->getRuntime( EscaperRuntime::class )->addSafeClass( AttributeCollection::class, [ 'html' ] );
		}
		$typography_settings = get_template_directory() . '/static/' . $this->typography_config;
		$twig->addExtension( new TypographyExtension( $typography_settings, $this->typography_locale_resolver(), escape_input: $this->twig_autoescape ) );
		$twig->addExtension( new StringExtension() );
		$cloner = new VarCloner();
		$twig->addExtension( new DumpExtension( $cloner ) );
		$twig->addFilter( new TwigFilter( 'resizer', [ $this, 'twig_resizer_filter' ] ) );
		$twig->addFunction( new TwigFunction( 'component_*', [ $this, 'twig_component_template' ], [
			'needs_environment' => true,
			'needs_context'     => true,
			'is_safe'           => [ 'html' ],
		] ) );
		$twig->addFunction( new TwigFunction( 'page_*', [ $this, 'twig_page_template' ], [
			'needs_environment' => true,
			'needs_context'     => true,
			'is_safe'           => [ 'html' ],
		] ) );
		$twig->addFunction( new TwigFunction( 'template_exists', [ $this, 'twig_template_exists' ], [
			'needs_environment' => true,
			'needs_context'     => true,
			'is_safe'           => [ 'html' ],
		] ) );
		$twig->addFunction( new TwigFunction( 'merge_resizer', [ $this, 'twig_merge_resizer' ] ) );
		$twig->addFunction( new TwigFunction( 'gtm4wp_the_gtm_tag', [ $this, 'twig_gtm4wp_the_gtm_tag' ] ) );
		$twig->addFunction( new TwigFunction( 'gtm_container', [ $this, 'twig_gtm_container' ] ) );
		$twig->addFunction( new TwigFunction( 'gtm_container_noscript', [ $this, 'twig_gtm_container_noscript' ] ) );

		// Typography-aware translation helpers (`…t` suffix = "translate +
		// typography"): `_xt`/`__t`/`_nt`/`_nxt` mirror `_x`/`__`/`_n`/`_nx` but
		// pipe the translated string through `|typography`, so long-form copy
		// gets consistent typographic treatment without `|typography` on every
		// callsite. Production (Timber) side of parisek/styleguide#21 — keeps
		// the authoring surface identical preview ↔ live site. `is_safe: html`
		// mirrors the `|typography` filter's own contract.
		$twig->addFunction( new TwigFunction( '_xt', [ $this, 'twig_xt' ], [ 'needs_environment' => true, 'is_safe' => [ 'html' ] ] ) );
		$twig->addFunction( new TwigFunction( '__t', [ $this, 'twig_t' ], [ 'needs_environment' => true, 'is_safe' => [ 'html' ] ] ) );
		$twig->addFunction( new TwigFunction( '_nt', [ $this, 'twig_nt' ], [ 'needs_environment' => true, 'is_safe' => [ 'html' ] ] ) );
		$twig->addFunction( new TwigFunction( '_nxt', [ $this, 'twig_nxt' ], [ 'needs_environment' => true, 'is_safe' => [ 'html' ] ] ) );

		return $twig;
	}

	/**
	 * `_xt` — `_x()` then `|typography`. Backs the `_xt` Twig function.
	 *
	 * @param Environment $twig    Injected via `needs_environment`.
	 * @param string      $text    Source string.
	 * @param string      $context Gettext context.
	 * @param string      $domain  Text domain.
	 */
	public function twig_xt( Environment $twig, string $text, string $context, string $domain = 'default' ): string {
		return $this->apply_typography( $twig, _x( $text, $context, $domain ) );
	}

	/**
	 * `__t` — `__()` then `|typography`. Backs the `__t` Twig function.
	 *
	 * @param Environment $twig   Injected via `needs_environment`.
	 * @param string      $text   Source string.
	 * @param string      $domain Text domain.
	 */
	public function twig_t( Environment $twig, string $text, string $domain = 'default' ): string {
		return $this->apply_typography( $twig, __( $text, $domain ) );
	}

	/**
	 * `_nt` — `_n()` then `|typography`. Backs the `_nt` Twig function.
	 *
	 * @param Environment $twig   Injected via `needs_environment`.
	 * @param string      $single Singular form.
	 * @param string      $plural Plural form.
	 * @param int         $number Count selecting singular/plural.
	 * @param string      $domain Text domain.
	 */
	public function twig_nt( Environment $twig, string $single, string $plural, int $number, string $domain = 'default' ): string {
		return $this->apply_typography( $twig, _n( $single, $plural, $number, $domain ) );
	}

	/**
	 * `_nxt` — `_nx()` then `|typography`. Backs the `_nxt` Twig function.
	 *
	 * @param Environment $twig    Injected via `needs_environment`.
	 * @param string      $single  Singular form.
	 * @param string      $plural  Plural form.
	 * @param int         $number  Count selecting singular/plural.
	 * @param string      $context Gettext context.
	 * @param string      $domain  Text domain.
	 */
	public function twig_nxt( Environment $twig, string $single, string $plural, int $number, string $context, string $domain = 'default' ): string {
		return $this->apply_typography( $twig, _nx( $single, $plural, $number, $context, $domain ) );
	}

	/**
	 * Run a string through the env's `|typography` filter, resolved at call
	 * time so the project's tuned TypographyExtension wins. Falls back to the
	 * raw value if no `typography` filter is registered (defensive — the filter
	 * is registered by `timber_twig()` itself, so this is normally unreachable).
	 */
	private function apply_typography( Environment $twig, string $value ): string {
		$callable = $twig->getFilter( 'typography' )?->getCallable();

		if ( ! is_callable( $callable ) ) {
			return $value;
		}

		return (string) $callable( $value );
	}

	/**
	 * Polymorphic `|resizer` Twig filter dispatcher.
	 *
	 * Picks between the orientation-aware {@see Resizer::resizerAspect()} path
	 * and the historical variadic-tuples {@see Resizer::resizer()} path based on
	 * the shape of the variadic args. See {@see Resizer::isOrientationMap()}.
	 *
	 * Public so it's reachable as a `[$this, 'method']` Twig callable and so
	 * unit tests can exercise the dispatch directly without fishing the closure
	 * out of a Twig environment via reflection.
	 *
	 * @param mixed $image     The image (single dict or array of dicts) passed in by the Twig filter call.
	 * @param mixed ...$variants Either positional tuples (`['w','h','media','style', quality?]`) or a single
	 *                           orientation-keyed map (`{landscape:[...], portrait:[...], square:[...]}`).
	 * @return array
	 */
	public function twig_resizer_filter( $image, ...$variants ): array {
		$resizer = new Resizer();
		if ( Resizer::isOrientationMap( $variants ) ) {
			return $resizer->resizerAspect( $image, $variants[0] );
		}
		return $resizer->resizer( $image, $variants );
	}

	/**
	 * `component_*` Twig function — load a component template from the
	 * `@component/<name>/<name>.twig` convention, with a two-tier fallback:
	 * the `@component/alert/alert.twig` template on first failure, then a
	 * bare `<div>` on second failure.
	 *
	 * @param Environment          $env           Twig environment.
	 * @param array<string,mixed>  $context       Twig render context.
	 * @param string               $template_name Component slug (`_` is normalised to `-`).
	 * @param array<string,mixed>  $content       Optional content data merged into `context.content`.
	 * @return string Rendered HTML.
	 */
	public function twig_component_template( Environment $env, $context, string $template_name, array $content = [] ): string {
		return $this->render_namespaced_twig_template( $env, 'component', 'Component', $context, $template_name, $content );
	}

	/**
	 * `page_*` Twig function — sibling of {@see twig_component_template()} for
	 * the `@page/<name>/<name>.twig` namespace.
	 *
	 * @param Environment          $env           Twig environment.
	 * @param array<string,mixed>  $context       Twig render context.
	 * @param string               $template_name Page slug (`_` is normalised to `-`).
	 * @param array<string,mixed>  $content       Optional content data merged into `context.content`.
	 * @return string Rendered HTML.
	 */
	public function twig_page_template( Environment $env, $context, string $template_name, array $content = [] ): string {
		return $this->render_namespaced_twig_template( $env, 'page', 'Page', $context, $template_name, $content );
	}

	/**
	 * Shared body for {@see twig_component_template()} and {@see twig_page_template()}.
	 * Identical control flow except for the Twig namespace and the error label.
	 *
	 * @param Environment          $env           Twig environment.
	 * @param string               $namespace     Twig namespace (`component`, `page`) — used as `@{namespace}/...`.
	 * @param string               $label         Human-readable label shown in fallback messages (`Component`, `Page`).
	 * @param array<string,mixed>  $context       Twig render context.
	 * @param string               $template_name Slug (`_` is normalised to `-`).
	 * @param array<string,mixed>  $content       Content data merged into `context.content`.
	 * @return string Rendered HTML.
	 */
	private function render_namespaced_twig_template( Environment $env, string $namespace, string $label, $context, string $template_name, array $content ): string {
		try {
			$template_name = str_replace( '_', '-', $template_name );
			$template      = $env->load( '@' . $namespace . '/' . $template_name . '/' . $template_name . '.twig' );
			$context       = array_merge( $context, [ 'content' => $content ] );

			// Use render() so callers can save output to a Twig variable.
			return $template->render( $context );
		} catch ( \Throwable $e ) {
			try {
				$template = $env->load( '@component/alert/alert.twig' );
				$context  = array_merge( $context, [
					'content' => [
						'type'      => 'error',
						'container' => 'container',
						'message'   => $label . ' template <strong>' . $template_name . '.twig</strong> not found',
					],
				] );

				return $template->render( $context );
			} catch ( \Throwable $e ) {
				return '<div>' . $label . ' template <strong>' . $template_name . '.twig</strong> not found</div>';
			}
		}
	}

	/**
	 * `template_exists` Twig function — true when Twig can resolve the template
	 * path against the current loader, false otherwise.
	 *
	 * @param Environment         $env           Twig environment.
	 * @param array<string,mixed> $context       Twig render context (unused — kept for `needs_context`).
	 * @param string              $template_name Template path (e.g. `@component/foo/foo.twig`).
	 */
	public function twig_template_exists( Environment $env, $context, string $template_name ): bool {
		unset( $context );
		try {
			$env->load( $template_name );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * `merge_resizer` Twig function — composes multiple `Resizer`-shaped image
	 * lists into one, taking only media-qualified variants from non-last lists
	 * and the entire last list (including the fallback default image). Used to
	 * stitch a mobile + desktop image picker into a single `<picture>` source set.
	 *
	 * Variadic — each call argument is one `Resizer` output (a list of image
	 * dicts). PHPStan reads the per-argument type from this annotation.
	 *
	 * @param array<int,array<string,mixed>> ...$items One or more resizer outputs.
	 * @return list<array<string,mixed>>
	 */
	public function twig_merge_resizer( ...$items ): array {
		$images = [];

		// Drop empty lists so array_key_last reflects the real last input.
		foreach ( $items as $key => $item ) {
			if ( empty( $item ) ) {
				unset( $items[ $key ] );
			}
		}

		foreach ( $items as $key => $item ) {
			foreach ( $item as $image ) {
				if ( $key !== array_key_last( $items ) ) {
					// Non-last lists contribute ONLY media-qualified variants.
					// `Resizer::processVariant()` always sets a 'media' key, using
					// '' for tuples without a maxWidth — so `isset()` is not enough
					// (it keeps ''). `! empty()` drops both the empty-media fallback
					// and the no-key default_image, leaving the unconditional <img>
					// fallback to the LAST list (e.g. the mobile crop). Without this,
					// a desktop empty-media <source> shadows the mobile image.
					if ( ! empty( $image['media'] ) ) {
						$images[] = $image;
					}
				} else {
					$images[] = $image;
				}
			}
		}

		return $images;
	}

	/**
	 * `gtm4wp_the_gtm_tag` Twig function — calls the global GTM4WP tag printer
	 * when the plugin is loaded; no-op otherwise so themes can call it
	 * unconditionally.
	 *
	 * @deprecated Call `gtm_container_noscript()` instead, and add
	 *             `gtm_container()` in `<head>`. This function emits the
	 *             plugin's `noscript` iframe and nothing else, so the
	 *             `<body>` call is the one that replaces it — while the
	 *             project has no `$gtm_containers` it delegates straight
	 *             back here, which makes the swap safe before migrating and
	 *             final afterwards.
	 */
	public function twig_gtm4wp_the_gtm_tag(): void {
		if ( function_exists( 'gtm4wp_the_gtm_tag' ) ) {
			gtm4wp_the_gtm_tag();
		}
	}

	/**
	 * `gtm_container` Twig function — prints the GTM loader for the current
	 * language.
	 *
	 * Belongs in `<head>`, after any consent-mode defaults. Prints nothing
	 * until the project configures `$gtm_containers`, because an unmigrated
	 * project already gets the plugin's own snippet through `wp_head` —
	 * delegating here would print it twice. The `<body>` half of the
	 * delegation lives in `twig_gtm_container_noscript()`, which is where
	 * the plugin's own output belongs.
	 */
	public function twig_gtm_container(): void {
		if ( array() === $this->gtm_containers || ! GtmContainer::enabled() ) {
			return;
		}

		echo GtmContainer::snippet( $this->gtm_container_for_current_language() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is validated against a closed pattern in GtmContainer.
	}

	/**
	 * `gtm_container_noscript` Twig function — prints the GTM `noscript`
	 * iframe for the current language, immediately after `<body>`.
	 *
	 * Separate from `gtm_container()` because the two blocks belong at
	 * different points in the document, and because this one is not always
	 * emitted: the iframe can only address `ns.html?id=…`, so it is skipped
	 * for a container whose custom path exists to keep that ID out of
	 * requests — unless the container asks for it back.
	 *
	 * This is also where an unmigrated project is served: `gtm4wp_the_gtm_tag()`
	 * emits the plugin's `noscript` iframe and nothing else, so the delegation
	 * belongs on the call site that stands in the same place in the document.
	 * One shared layout therefore serves migrated and unmigrated projects
	 * alike, and migrating one is a change to its `Base`.
	 */
	public function twig_gtm_container_noscript(): void {
		if ( array() === $this->gtm_containers ) {
			$this->twig_gtm4wp_the_gtm_tag();

			return;
		}

		if ( ! GtmContainer::enabled() ) {
			return;
		}

		echo GtmContainer::noscript( $this->gtm_container_for_current_language() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from validated values and escaped in GtmContainer.
	}

	/**
	 * The configured container that applies to the language being rendered.
	 *
	 * @return array<string, string|bool>
	 */
	private function gtm_container_for_current_language(): array {
		$language = apply_filters( 'wpml_current_language', NULL );

		return GtmContainer::resolve( $this->gtm_containers, is_string( $language ) ? $language : NULL );
	}


	/**
	 * Register Twig template namespaces (@component, @macro, @page, @icons, @images, @wordpress).
	 *
	 * Hooked to `timber/loader/loader`.
	 *
	 * @param \Twig\Loader\FilesystemLoader $loader The Twig filesystem loader.
	 * @return \Twig\Loader\FilesystemLoader Modified loader with registered paths.
	 */
	public function timber_twig_loader( $loader ) {
		$loader->addPath( get_template_directory() . '/static/templates/component', 'component' );
		$loader->addPath( get_template_directory() . '/static/templates/macro', 'macro' );
		$loader->addPath( get_template_directory() . '/static/templates/page', 'page' );
		$loader->addPath( get_template_directory() . '/static/images/icons', 'icons' );
		$loader->addPath( get_template_directory() . '/static/images', 'images' );
		$loader->addPath( get_template_directory() . '/templates', 'wordpress' );
		return $loader;
	}

	/**
	 * Register the `@timber-kit/` Twig namespace as a fallback pointing at
	 * this package's shipped templates directory.
	 *
	 * Hooked to `timber/locations`.
	 *
	 * Priority 20 (after WP default 10) so any path a downstream theme has
	 * already registered under the same namespace takes precedence — Twig's
	 * filesystem loader searches paths in array order, and we always append
	 * (preserve existing entries) so the package's path acts as the last
	 * fallback. This pattern lets themes override individual templates by
	 * registering their own path regardless of whether they prepend, append,
	 * or replace the entry.
	 *
	 * @param array<string, array<int, string>> $paths Existing namespace map.
	 * @return array<string, array<int, string>>
	 */
	public function register_timber_kit_namespace( array $paths ): array {
		$existing = isset( $paths['timber-kit'] ) && is_array( $paths['timber-kit'] )
			? $paths['timber-kit']
			: [];

		$existing[]          = __DIR__ . '/templates';
		$paths['timber-kit'] = $existing;

		return $paths;
	}

	/**
	 * Set Timber's Twig cache directory to wp-content/cache/timber.
	 *
	 * Hooked to `timber/twig/environment/options`.
	 *
	 * @param array $options Twig environment options.
	 * @return array Modified options with custom cache path.
	 */
	public function timber_cache_location( $options ) {
		$cache_dir = WP_CONTENT_DIR . '/cache/timber';

		if ( ! \is_dir( $cache_dir ) ) {
			\wp_mkdir_p( $cache_dir );
		}

		$options['cache'] = $cache_dir;

		return $options;
	}

	/**
	 * Turn on Twig's HTML autoescape.
	 *
	 * Hooked to `timber/twig/environment/options` while `$twig_autoescape` is
	 * on. A strategy the project set itself is kept.
	 *
	 * Compiled templates go to their own directory. A Twig release whose class
	 * name does not include the autoescape strategy would otherwise load the
	 * classes compiled before the flag was turned on, and print unescaped.
	 *
	 * @param array<string, mixed> $options Twig environment options.
	 * @return array<string, mixed> Options with autoescape on.
	 */
	public function timber_twig_autoescape( array $options ): array {
		if ( empty( $options['autoescape'] ) ) {
			$options['autoescape'] = 'html';
		}

		if ( isset( $options['cache'] ) && is_string( $options['cache'] ) ) {
			$options['cache'] .= '/autoescape';
		}

		return $options;
	}

	/**
	 * Redirect Timber image URLs to wp-content/cache/image, with WPML compatibility.
	 *
	 * Hooked to `timber/image/new_url`.
	 *
	 * @param string $location The original image URL.
	 * @return string Modified image URL pointing to cache directory.
	 */
	public function timber_image_new_url( $location ) {
		$upload_dir = wp_upload_dir();

		$new_dir = str_replace( $upload_dir['relative'], '/wp-content/cache/image', $upload_dir['basedir'] );
		if ( ! file_exists( $new_dir ) ) {
			wp_mkdir_p( $new_dir );
		}

		$location = str_replace( $upload_dir['relative'], '/wp-content/cache/image', $location );
		// Resolves issues with wrong relative URLs with WPML
		// Without this we cannot generate unique images from non default languages
		// https://github.com/timber/timber/issues/2117
		if ( strpos( $location, '/wp-content/' ) === 0 ) {
			$location = str_replace( '/wp-content', content_url(), $location );
		}

		return $location;
	}

	/**
	 * Redirect Timber image filesystem paths to wp-content/cache/image, with WPML compatibility.
	 *
	 * Hooked to `timber/image/new_path`.
	 *
	 * @param string $location The original image filesystem path.
	 * @return string Modified path pointing to cache directory.
	 */
	public function timber_image_new_path( $location ) {
		$upload_dir = wp_upload_dir();

		// Resolves issues with wrong relative URLs with WPML
		// Without this we cannot generate unique images from non default languages
		// https://github.com/timber/timber/issues/2117
		if ( strpos( $upload_dir['relative'], 'http' ) === 0 ) {
			$upload_dir['relative'] = str_replace( content_url(), '/wp-content', $upload_dir['relative'] );
		}

		$new_dir = str_replace( $upload_dir['relative'], '/wp-content/cache/image', $upload_dir['basedir'] );
		if ( ! file_exists( $new_dir ) ) {
			wp_mkdir_p( $new_dir );
		}

		$location = str_replace( $upload_dir['relative'], '/wp-content/cache/image', $location );

		return $location;
	}

	/**
	 * Cache-busting version for a theme asset: its mtime, or null when the file is
	 * absent. A not-yet-built or intentionally-unbuilt file then degrades to an
	 * unversioned enqueue instead of emitting a PHP "No such file or directory"
	 * warning from the native filemtime call.
	 *
	 * Returned as a string (the form WordPress' $ver / $version enqueue arguments
	 * accept) so a present file versions cleanly and an absent one yields null.
	 *
	 * @param string $path Absolute filesystem path (already prefixed with get_template_directory()).
	 * @return string|null
	 */
	protected function assetVersion( string $path ): ?string {
		$normalized = wp_normalize_path( $path );
		if ( ! is_file( $normalized ) ) {
			return null;
		}
		$mtime = filemtime( $normalized );
		return false !== $mtime ? (string) $mtime : null;
	}

	/**
	 * The manifest key naming this theme's JS entry — the source path Vite was
	 * given as its input, which is what it writes the record under.
	 *
	 * THE KEY IS THE INTERFACE, and that is prior art rather than preference.
	 * Sage's `JsonManifest::get()` is `$manifest[$asset] ?? $asset`; Laravel's
	 * `Vite::chunk()` is `$manifest[$file]` or throw. Neither scans the manifest
	 * looking for an entry, because a manifest can hold several and nothing
	 * orders them.
	 *
	 * `protected` so a consumer that renamed its input may redeclare it. That is
	 * NOT the same shape as the references, which let the caller pass a name at
	 * the call site; a redeclared constant is a weaker, more obscure surface.
	 * The closer equivalent is the `timber_kit_theme_script_manifest_key` filter
	 * applied where this is read — reachable from a plugin, not only a
	 * subclass.
	 *
	 * @var string
	 */
	protected const ENTRY_MANIFEST_KEY = 'src/js/script.js';

	/**
	 * Is this manifest `file` value safe to enqueue as the theme script?
	 *
	 * Three checks.
	 *
	 * The `.js` one was briefly deleted, on the reasoning that a keyed lookup
	 * makes a stylesheet unreachable. That reasoning is wrong and a reviewer
	 * reproduced it: the key decides which RECORD is read, not what its `file`
	 * value says. `{"src/js/script.js":{"file":"style.css"}}` beside an existing
	 * `style.css` resolved to the stylesheet, which `enqueueThemeScript()` would
	 * hand to `wp_enqueue_script_module()`.
	 *
	 * - A BARE FILENAME. `is_file()` happily resolves `../elsewhere/other.js`,
	 *   so a `file` carrying a separator escapes the directory this method
	 *   documents itself as returning a name inside. Reproduced, not imagined.
	 *   Laravel does not guard this; it is kept because the caller joins the
	 *   return value onto both a URL and a filesystem path.
	 * - A `.js` SUFFIX. This method's whole job is naming a script. A manifest
	 *   that names something else under the JS key is malformed, and enqueueing
	 *   a stylesheet as a script module is a worse answer than falling back.
	 * - PRESENT ON DISK. A manifest naming a missing file is worse than no
	 *   manifest: it enqueues a guaranteed 404. Laravel checks this only when
	 *   inlining content, and can afford to — it throws where this class has a
	 *   real fallback to prefer.
	 *
	 * @param string $file Candidate value from the manifest.
	 * @param string $dir  Directory the name is relative to.
	 * @return bool
	 */
	private static function isUsableEntryFile( string $file, string $dir ): bool {
		if ( '' === $file || basename( $file ) !== $file ) {
			return false;
		}

		if ( ! str_ends_with( strtolower( $file ), '.js' ) ) {
			return false;
		}

		return is_file( $dir . '/' . $file );
	}

	/**
	 * Does the filename carry a content hash?
	 *
	 * The property that matters is the hash, not the `.min` marker. Minifying
	 * is a separate Vite setting, so an unminified build still hashes its
	 * output as `script.<hash>.js` — and requiring `.min` there would hand it a
	 * version query and reinstate the double instantiation this guards against.
	 *
	 * So `.min` is optional and the hash segment is what is tested: at least
	 * eight base64url characters, in their own dot-delimited segment, before an
	 * optional `.min` and the `.js` suffix.
	 */
	private static function isContentHashedEntryFile( string $file ): bool {
		return 1 === preg_match( '/\.[A-Za-z0-9_-]{8,}(?:\.min)?\.js$/', $file );
	}

	/**
	 * Resolve the JS entry's filename, preferring the Vite manifest.
	 *
	 * WHY THE ENTRY NEEDS A CONTENT HASH. Lazy chunks carry one; the entry did
	 * not, because this method addressed it by a fixed path and a fixed path
	 * cannot hold a hash. Cache-busting came from `?ver=<mtime>` instead, and
	 * that covers the reference in the HTML — but not the one the bundler emits
	 * INSIDE a chunk. When a module is reachable from the entry graph and from a
	 * lazy chunk, the bundler hoists it into the entry and the chunk imports it
	 * back out as `./script.js`, with no hash and no query. The browser then
	 * holds two cache entries for one file: the versioned one updates, the bare
	 * one is pinned for as long as `Cache-Control` says.
	 *
	 * Measured on a downstream site (sloneek, 2026-08-17): 5 of 52 chunks
	 * imported the entry, `max-age` was 31536000, and a form silently stopped
	 * rendering with `The requested module './script.js' does not provide an
	 * export named 'n'`. Minified export names are positions in a table, not
	 * identities — adding one shared module reassigned `n` from one function to
	 * another, so a stale entry can also answer with the WRONG binding and no
	 * error at all.
	 *
	 * A hashed entry closes it at the root: both references name the same
	 * immutable file, so they cannot disagree.
	 *
	 * BACKWARDS COMPATIBLE BY CONSTRUCTION. A theme with no manifest at this
	 * exact path returns `script.js` and nothing changes for it, which is why
	 * this can ship before the build config does.
	 *
	 * Stated precisely, because the code is narrower than "no-op until you
	 * rebuild": the trigger is a manifest FILE being present here, not this
	 * build having produced it. A manifest left by some other tooling would be
	 * honoured — though it would also have to name a file that exists in this
	 * same directory, which is the check below.
	 *
	 * An earlier version scanned for an `isEntry` record instead of asking for a
	 * key, on the reasoning that a manifest carries exactly one and that keying
	 * would hardcode a build-side path. Both halves were wrong: a manifest holds
	 * one record per input and nothing orders them, and in Sage and Laravel
	 * alike the key IS the interface. The paragraph is kept as a correction
	 * rather than deleted, because it is the reasoning a reader is most likely
	 * to arrive at independently.
	 *
	 * @param string $dir Absolute path to the built JS directory.
	 * @return string Filename inside `$dir`, never a path.
	 */
	protected function themeScriptFile( string $dir ): string {
		$manifest = $dir . '/.vite/manifest.json';

		// is_readable() rather than is_file() alone: an unreadable file passes
		// is_file() and then makes file_get_contents() emit a warning on its way
		// to the same fallback.
		if ( ! is_readable( $manifest ) ) {
			return 'script.js';
		}

		$decoded = json_decode( (string) file_get_contents( $manifest ), true );
		if ( ! is_array( $decoded ) ) {
			return 'script.js';
		}

		// Sage and Laravel both let the CALLER name the asset. Nothing calls this
		// with a name, so the equivalent surface is a filter — which is also how
		// this package exposes every other extension point. The const stays as
		// the default and a subclass may still redeclare it.
		//
		// Either route puts the value outside this class's control, so it is
		// re-checked below: an override or a filter returning `[]` would make
		// the array offset a fatal TypeError, and a bad extension should degrade
		// to the fallback, not take the site down.
		$key = apply_filters( 'timber_kit_theme_script_manifest_key', static::ENTRY_MANIFEST_KEY );
		if ( ! is_string( $key ) || '' === $key ) {
			return 'script.js';
		}

		$record = $decoded[ $key ] ?? null;
		if ( ! is_array( $record ) ) {
			return 'script.js';
		}

		$file = $record['file'] ?? '';

		return is_string( $file ) && self::isUsableEntryFile( $file, $dir ) ? $file : 'script.js';
	}

	/**
	 * Enqueue the theme JS bundle, honouring {@see $theme_script_strategy}.
	 *
	 * Single source of truth for the front end (assets()) and the block editor
	 * (enqueue_block_editor_assets()). Override in a subclass that needs
	 * dependencies, async, a different handle, or per-context behaviour.
	 *
	 * IF YOU OVERRIDE THIS, CALL {@see self::themeScriptFile()} FOR THE FILENAME.
	 * An override that keeps the old `'/static/dist/js/script.js'` literal still
	 * works, and silently gives up the hashed entry — which is the cache defect
	 * that helper exists to prevent, reintroduced for exactly the themes this
	 * docblock invited to customise. Nothing warns; the wrong filename simply
	 * resolves.
	 *
	 * @return void
	 */
	protected function enqueueThemeScript(): void {
		$file = $this->themeScriptFile( get_template_directory() . '/static/dist/js' );
		$src  = get_template_directory_uri() . '/static/dist/js/' . $file;
		$ver  = $this->assetVersion( get_template_directory() . '/static/dist/js/' . $file );

		// WordPress tracks a script by its handle, and the stubs type it as a
		// non-empty string. A theme without a `Text Domain` header leaves
		// `$theme_name` empty, so the script falls back to a fixed handle
		// instead of vanishing from the page.
		$handle = '' !== $this->theme_name ? $this->theme_name : 'theme';

		if ( 'module' === $this->theme_script_strategy ) {
			// A `?ver=` query splits a module's identity. Vite's split chunks
			// import the entry by its own relative, query-less path, so the
			// browser resolves `script.<hash>.min.js?ver=123` and
			// `script.<hash>.min.js` as two DIFFERENT modules: it fetches the
			// file twice and runs its top-level code twice. Measured on a
			// downstream site as two 46 kB requests for one <script> tag.
			//
			// The query is redundant when the filename carries a content hash,
			// because that hash IS the cache key. A manifest may name an unhashed
			// file, so manifest provenance and inequality with `script.js` do not
			// prove this property. `null` omits the query; `false` would substitute
			// the WordPress version and reintroduce the split.
			$hashed = self::isContentHashedEntryFile( $file );

			wp_enqueue_script_module( $handle, $src, [], $hashed ? null : $ver );
			return;
		}

		wp_enqueue_script( $handle, $src, [], $ver, [ 'strategy' => 'defer', 'in_footer' => true ] );
	}

	/**
	 * Enqueue frontend CSS and JS assets, dequeue jQuery, remove WPML block styles.
	 *
	 * Hooked to `enqueue_block_assets`.
	 *
	 * @return void
	 */
	public function assets() {

		foreach ( $this->font_stylesheets as $name => $path ) {
			$full_path = get_template_directory() . '/static/' . $path;
			if ( file_exists( $full_path ) ) {
				wp_enqueue_style( $this->theme_name . '-' . $name, get_template_directory_uri() . '/static/' . $path, [], $this->assetVersion( $full_path ) );
			}
		}

		if ( ! is_admin() ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				wp_enqueue_style( $this->theme_name, get_template_directory_uri() . '/static/dist/css/style.css', [], $this->assetVersion( get_template_directory() . '/static/dist/css/style.css' ) );
			} else {
				wp_enqueue_style( $this->theme_name, get_template_directory_uri() . '/static/dist/css/style.min.css', [], $this->assetVersion( get_template_directory() . '/static/dist/css/style.min.css' ) );
			}
			$this->enqueueThemeScript();

			wp_dequeue_script( 'jquery' );

			// https://wpml.org/forums/topic/how-to-remove-loading-of-blocks-styling/
			// remove wp-content/plugins/sitepress-multilingual-cms/dist/css/blocks/styles.css
			// A no-op from WPML 4.9.4: the Loader then enqueues this handle in admin
			// only and prints block CSS inline where a WPML block renders. Older
			// builds still enqueue it on the front end, so the call stays until no
			// consumer runs WPML below 4.9.4.
			if ( class_exists( 'WPML\BlockEditor\Loader' ) ) {
				wp_deregister_style( \WPML\BlockEditor\Loader::SCRIPT_NAME );
			}
		}

	}

	/**
	 * Add font files from $this->preload_fonts to preload resource hints.
	 *
	 * Hooked to `wp_preload_resources`.
	 *
	 * @param array $preload_resources Existing preload resource entries.
	 * @return array Modified preload resources with font entries appended.
	 */
	public function preload_resources( array $preload_resources ): array {

		foreach ( $this->preload_fonts as $font ) {
			$preload_resources[] = [
				'href' => get_template_directory_uri() . '/static/' . $font,
				'as' => 'font',
				'type' => 'font/woff2',
				'crossorigin' => 'anonymous',
			];
		}

		return $preload_resources;
	}

	/**
	 * Send the same preload list as a `Link:` response header, plus any
	 * `rel=preconnect` origins.
	 *
	 * Hooked to `send_headers`. Reading `wp_preload_resources` here rather
	 * than keeping a second list is the point of the method: a project that
	 * declares a font once gets both outputs, and the two cannot drift apart.
	 *
	 * That filter therefore runs twice per request, once here and once in
	 * `wp_head`. A callback on it must be a pure list of assets. One that
	 * counts, logs or writes will do it twice, and one that reads enqueue
	 * state can answer differently in the two places -- `wp_enqueue_scripts`
	 * has not fired yet when this runs.
	 *
	 * `send_headers` moved after `query_posts()` in core, so `is_feed()` and
	 * the queried object are available in current versions but were not in
	 * older ones. Nothing here depends on which: the feed test reads the `WP`
	 * instance the hook passes, whose query vars are parsed in both orderings.
	 *
	 * The page's own LCP image is reachable in the current ordering and is
	 * still left out. It stays a `fetchpriority="high"` attribute on the
	 * element, which is where a template can see the layout that decides
	 * which image that is -- see the projects' `lcp-hero-images` rule. Moving
	 * it here would make the choice twice, in two places, from different
	 * knowledge.
	 *
	 * The header is appended, never set: core sends its own `Link:` entries
	 * for the REST route and the shortlink, and replacing them would break
	 * clients that read them.
	 *
	 * @param \WP|null $wp Current WordPress environment instance.
	 * @return void
	 */
	public function send_preload_headers( $wp = null ): void {
		if ( ! apply_filters( 'timber_kit_preload_headers', $this->preload_headers ) ) {
			return;
		}

		// A hint is spent by whoever renders the document. Admin screens, REST
		// responses and feeds render none.
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}

		// Read off the WP instance rather than through is_feed(), which
		// answers from the main query and so depends on whether this core
		// version runs the query before this hook or after it.
		if ( isset( $wp->query_vars['feed'] ) && '' !== $wp->query_vars['feed'] ) {
			return;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		$value = PreloadHeaders::format(
			(array) apply_filters( 'wp_preload_resources', [] ),
			(array) apply_filters( 'timber_kit_preconnect_origins', $this->preconnect_origins )
		);

		// Checked here rather than up front: it is not a policy about which
		// responses deserve a hint, it is whether one can still be sent.
		if ( '' !== $value && ! headers_sent() ) {
			header( 'Link: ' . $value, false );
		}
	}

	/**
	 * Public URL for a static file shipped inside this Composer package (under
	 * assets/). Resolves the package's filesystem path to a URL: when the package
	 * lives under wp-content (the usual theme `vendor/` shared-vendor topology) it
	 * maps via content_url(); otherwise it falls back to the active theme's
	 * vendor path. realpath() is applied so a symlinked vendor dir still matches,
	 * and the wp-content boundary is slash-terminated so `/wp-content-other` is not
	 * a false match. Override in a subclass for non-standard hosting (e.g. a vendor
	 * dir outside the web root, where assets must be published elsewhere).
	 *
	 * @param string $relative Path relative to the package root (leading slash).
	 * @return string
	 */
	protected function packageAssetUrl( string $relative ): string {
		$package_dir = dirname( __DIR__ );
		$package_dir = wp_normalize_path( realpath( $package_dir ) ?: $package_dir );
		$content_dir = wp_normalize_path( realpath( WP_CONTENT_DIR ) ?: WP_CONTENT_DIR );

		// Slash-terminate both sides so `/a/wp-content-other` doesn't match `/a/wp-content`.
		if ( str_starts_with( $package_dir . '/', $content_dir . '/' ) ) {
			return content_url( substr( $package_dir, strlen( $content_dir ) ) ) . $relative;
		}

		// Fallback: package under the active theme's vendor/.
		return get_template_directory_uri() . '/vendor/parisek/timber-kit' . $relative;
	}

	/**
	 * Enqueue resizable editor sidebar script and styles on block editor screens.
	 *
	 * Hooked to `admin_enqueue_scripts`.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts() {
		$screen = get_current_screen();
		if ( ! $screen || ! $screen->is_block_editor() ) {
			return;
		}

		// Based on https://wordpress.org/plugins/resizable-editor-sidebar/ plugin
		// But without advertising and with custom styles
		if ( $this->admin_resizable_sidebar ) {
			$js_rel  = '/assets/js/gutenberg-resizable-sidebar.js';
			$css_rel = '/assets/css/gutenberg-resizable-sidebar.css';
			$js_path  = wp_normalize_path( dirname( __DIR__ ) . $js_rel );
			$css_path = wp_normalize_path( dirname( __DIR__ ) . $css_rel );

			if ( ! is_file( $js_path ) || ! is_file( $css_path ) ) {
				return;
			}

			wp_enqueue_script( $this->theme_name . '-resizable-editor-sidebar', $this->packageAssetUrl( $js_rel ), [ 'jquery-ui-resizable' ], $this->assetVersion( $js_path ), true );
			wp_enqueue_style( $this->theme_name . '-resizable-editor-sidebar', $this->packageAssetUrl( $css_rel ), [], $this->assetVersion( $css_path ) );
		}
	}

	/**
	 * Enqueue Gutenberg editor CSS and theme JS module in the block editor.
	 *
	 * Hooked to `enqueue_block_editor_assets`.
	 *
	 * @return void
	 */
	public function enqueue_block_editor_assets() {
		wp_enqueue_style( $this->theme_name . '-gutenberg-editor', get_template_directory_uri() . '/static/dist/css/gutenberg-editor.css', [], $this->assetVersion( get_template_directory() . '/static/dist/css/gutenberg-editor.css' ) );
		$this->enqueueThemeScript();
	}

	/**
	 * Forward `$font_stylesheets` into the block editor canvas via the
	 * `block_editor_settings_all` filter.
	 *
	 * Uses `@import url('<absolute>')` rather than the file-inlining path that
	 * `add_editor_style()` takes. The Sage 11 / Roots pattern: the browser
	 * fetches each font CSS from its own origin, so relative `@font-face src:
	 * url("./brand.woff2")` references resolve against the CSS file's URL —
	 * not against the iframe's `blob:` document, which is the failure mode
	 * tracked in https://github.com/WordPress/gutenberg/issues/41035.
	 *
	 * Mode-agnostic: the filter fires for both iframed (modern, all blocks
	 * `apiVersion: 3`, including pure ACF v3 setups) and non-iframed (legacy /
	 * any ACF v2 block present on WP <7.0) canvases.
	 *
	 * @param array<string,mixed>     $editor_settings Editor settings keyed under `styles`/`__experimentalFeatures`/etc.
	 * @param mixed                   $context         Block editor context (unused).
	 * @return array<string,mixed>
	 */
	public function inject_font_editor_styles( array $editor_settings, $context = null ): array {
		if ( ! $this->gutenberg_editor_styles || empty( $this->font_stylesheets ) ) {
			return $editor_settings;
		}

		foreach ( $this->font_stylesheets as $path ) {
			if ( preg_match( '#^https?://#', $path ) ) {
				$url = $path;
			} else {
				$abs_path = get_template_directory() . '/static/' . $path;
				if ( ! file_exists( $abs_path ) ) {
					continue;
				}
				// `ver` (not `v`) so the URL matches what wp_enqueue_style()
				// emits in assets() — in non-iframed editor mode both
				// register the same file and a mismatched query key would
				// cost an extra round-trip per font. add_query_arg() also
				// safely composes with any `?…` already present in $path.
				$url = add_query_arg(
					'ver',
					$this->assetVersion( $abs_path ),
					get_template_directory_uri() . '/static/' . $path
				);
			}

			// `esc_url_raw()` (not `esc_url()`) — `esc_url()` HTML-entity-encodes
			// `&` to `&amp;`, which CSS does not decode, breaking Google Fonts
			// URLs like `?family=Inter&display=swap`. Then defensively escape
			// the CSS string context (` ' ` and `\`) so a stray quote in the
			// URL cannot break out of the @import statement.
			$safe_url = esc_url_raw( $url );
			$css_url  = str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), $safe_url );

			$editor_settings['styles'][] = array(
				'css' => "@import url('" . $css_url . "');",
			);
		}

		return $editor_settings;
	}

	/**
	 * Restrict Gutenberg to allowed core blocks plus all ACF blocks.
	 *
	 * Hooked to `allowed_block_types_all`.
	 *
	 * @param bool|string[] $allowed_block_types Default allowed block types.
	 * @param \WP_Block_Editor_Context $block_editor_context The current block editor context.
	 * @return string[] Filtered list of allowed block type names.
	 */
	public function allowed_block_types_all( $allowed_block_types, $block_editor_context ) {

		$allowed_block_types = $this->allowed_core_blocks;

		// Get all registered blocks
		$all_blocks = \WP_Block_Type_Registry::get_instance()->get_all_registered();

		// Allow all ACF blocks (they start with 'acf/')
		foreach ( $all_blocks as $block_name => $block_type ) {
			if ( strpos( $block_name, 'acf/' ) === 0 ) {
				$allowed_block_types[] = $block_name;
			}
		}

		return $allowed_block_types;
	}

	/**
	 * Register Gutenberg blocks from block.json files and include PHP files in block directories.
	 *
	 * Scans templates/gutenberg and static/templates/component for block.json and .php files.
	 * Hooked to `init`.
	 *
	 * @return void
	 */
	public function gutenberg_blocks() {

		$directories = [
			get_template_directory() . '/templates/gutenberg',
			get_template_directory() . '/static/templates/component'
		];

		foreach ( $directories as $directory ) {
			if ( file_exists( $directory ) ) {
				$directory_iterator = new \RecursiveDirectoryIterator( $directory, \RecursiveDirectoryIterator::SKIP_DOTS );
				$flattened = new \RecursiveIteratorIterator( $directory_iterator );

				// look for block.json files
				$regex_iterator = new \RegexIterator( $flattened, '/block\.json$/' );
				foreach ( $regex_iterator as $file ) {
					register_block_type( dirname( $file->getPathname() ) );
				}
				// look for PHP files
				$regex_iterator = new \RegexIterator( $flattened, '/\.php$/' );
				foreach ( $regex_iterator as $file ) {
					include $file->getPathname();
				}
			}
		}

	}

	/**
	 * Attach parent block info to parsed block data for nested block detection.
	 *
	 * Hooked to `render_block_data`.
	 *
	 * @see https://github.com/WordPress/gutenberg/issues/17358#issuecomment-1698655247
	 *
	 * @param array $parsed_block The parsed block array.
	 * @param array $source_block The raw source block array.
	 * @param \WP_Block|null $parent_block The parent WP_Block instance, or null if top-level.
	 * @return array Modified parsed block with 'parent' key added.
	 */
	public function render_block_data( $parsed_block, $source_block, $parent_block ) {

		$parsed_block['parent'] = null;

		if ( ! empty( $parent_block->parsed_block ) ) {
			$parsed_block['parent'] = array(
				'name' => $parent_block->name,
				'attributes' => $parent_block->attributes,
				'block' => $parent_block->parsed_block,
			);
		}

		return $parsed_block;
	}

	/**
	 * Wrap top-level core Gutenberg blocks with a Twig content template on non-article pages.
	 *
	 * Skips nested blocks, non-core blocks, layout blocks, and article post types.
	 * Hooked to `render_block`.
	 *
	 * @param string $block_content The rendered block HTML.
	 * @param array  $block         The parsed block data including blockName and attributes.
	 * @return string Possibly wrapped block HTML.
	 */
	public function render_block( $block_content, $block ) {

		// check if block has parent
		// assigned in render_block_data()
		if ( ! empty( $block['parent'] ) ) {
			return $block_content;
		}

		// Project-declared passthrough wins over everything below, including
		// the forced contact-form wrapping.
		if ( $this->isPassthroughBlock( $block['blockName'] ?? null ) ) {
			return $block_content;
		}

		// Apply filter only on core gutenberg blocks
		// Custom blocks will get filter via Twig
		if ( strpos( (string) $block['blockName'], 'core/' ) === FALSE && ! in_array( $block['blockName'], [ 'contact-form-7/contact-form-selector' ] ) ) {
			return $block_content;
		}

		// Skip Core columns blocks
		if ( in_array( $block['blockName'], [ 'core/column', 'core/columns', 'core/group', 'core/spacer', 'core/block', 'core/list-item' ] ) ) {
			return $block_content;
		}

		// Check if we need raw output
		$raw = FALSE;
		if ( in_array( $block['blockName'], [ 'core/shortcode', 'contact-form-7/contact-form-selector' ] ) ) {
			$raw = TRUE;
		}

		$post_type = get_post_type();
		if ( in_array( $post_type, $this->article_post_types ) ) {
			return $block_content;
		} else {
			$context = Timber::context();
			$context['content'] = [
				'name' => 'gutenberg-' . str_replace( 'core/', '', $block['blockName'] ),
				'wrapper_classes' => '',
				'container' => 'container',
				'html' => $block_content,
				'raw' => $raw,
			];
			return Timber::compile( $this->block_wrapper_template, $context );
		}
	}

	/**
	 * Whether a block name matches $render_block_passthrough_blocks.
	 *
	 * Supports exact names, a trailing `/*` namespace wildcard, and `*`.
	 *
	 * @param string|null $block_name The block name, or null for freeform blocks.
	 * @return bool True when render_block() must leave the block unchanged.
	 */
	protected function isPassthroughBlock( ?string $block_name ): bool {
		foreach ( $this->render_block_passthrough_blocks as $pattern ) {
			if ( '*' === $pattern || $pattern === $block_name ) {
				return true;
			}
			if ( str_ends_with( $pattern, '/*' ) && null !== $block_name && str_starts_with( $block_name, substr( $pattern, 0, -1 ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Add a custom block category to the Gutenberg block inserter.
	 *
	 * Hooked to `block_categories_all`.
	 *
	 * @param array[] $categories Existing block categories.
	 * @return array[] Categories with the custom category appended.
	 */
	public function block_categories_all( $categories ) {
		return array_merge(
			$categories,
			array(
				array(
					'slug' => $this->block_category['slug'],
					'title' => __( $this->block_category['title'], $this->theme_name ),
				),
			)
		);
	}

	/**
	 * Hide WordPress core update notifications from non-administrator users.
	 *
	 * Hooked to `admin_head`.
	 *
	 * @return void
	 */
	public function hide_core_update_notifications() {
		if ( ! current_user_can( 'update_core' ) ) {
			remove_action( 'admin_notices', 'update_nag', 3 );
		}
	}

	/**
	 * Output CSS/JS to reduce ACF WYSIWYG editor height and enable Alpine.js attribute compatibility.
	 *
	 * Hooked to `acf/input/admin_footer`.
	 *
	 * @return void
	 */
	public function acf_input_admin_footer() {

		$str = <<<EOF
			<style>
			.acf-editor-wrap iframe {
				min-height: 0;
			}
			</style>
			<script>
			(function($) {
				function sanitizeTinyMceContent(content) {
					if (typeof content !== 'string' || content === '') {
						return content;
					}

					content = content.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '');
					content = content.replace(/<iframe\b[^>]*>[\s\S]*?<\/iframe>/gi, '');

					if (typeof document === 'undefined' || !document.createElement) {
						return content;
					}

					var template = document.createElement('template');
					template.innerHTML = content;
					template.content.querySelectorAll('[style]').forEach(function(element) {
						element.removeAttribute('style');
					});

					content = template.innerHTML;

					return content;
				}

				// reduce placeholder textarea height to match tinymce settings (when using delay-setting)
				$('.acf-editor-wrap.delay textarea').css('height', '60px');
				// (filter called before the tinyMCE instance is created)
				acf.add_filter('wysiwyg_tinymce_settings', function(mceInit, id, field) {
				// enable autoresizing of the WYSIWYG editor
				mceInit.wp_autoresize_on = true;
				return mceInit;
				});
				// (action called when a WYSIWYG tinymce element has been initialized)
				acf.add_action('wysiwyg_tinymce_init', function(ed, id, mceInit, field) {
				// reduce tinymce's min-height settings
				ed.settings.autoresize_min_height = 60;
				// reduce iframe's 'height' style to match tinymce settings
				$('.acf-editor-wrap iframe').css('height', '60px');
				['BeforeSetContent', 'PastePreProcess', 'GetContent'].forEach(function(eventName) {
					ed.on(eventName, function(e) {
						if (e && typeof e.content === 'string') {
							e.content = sanitizeTinyMceContent(e.content);
						}
					});
				});
				});
				// Compatibility with Alpine.js and Gutenberg preview.
				// ACF's parseJSX JSON.parses any attribute value starting with `[` or `{`,
				// which crashes the block preview (and blocks saving) for Alpine directives
				// and regex `pattern`s that legitimately start with those chars. Pass those
				// attributes through untouched so ACF skips the JSON.parse.
				// https://discourse.roots.io/t/alpine-js-and-blade-acf-composer/23756/12
				acf.addFilter('acf_blocks_parse_node_attr', (current, node) => {
					var name = node.name;
					return (name.startsWith('x-') || name.startsWith(':') || name.startsWith('@') || name === 'pattern') ? node : current;
				});
			})(jQuery)
			</script>
		EOF;
		print $str;
	}

	/**
	 * Keep `gutenberg-editor.css` out of the classic (TinyMCE) editor.
	 *
	 * `add_editor_style()` registers a stylesheet for BOTH editors: Gutenberg's
	 * canvas and TinyMCE's iframe, the latter through core's `mce_css`
	 * (wp-includes/class-wp-editor.php). The theme's `gutenberg-editor.css` is
	 * written for the block editor only — every rule in it is scoped to
	 * `.editor-styles-wrapper`, a class Gutenberg's body carries and TinyMCE's
	 * body does not.
	 *
	 * What still reaches TinyMCE is the Tailwind Preflight: it zeroes every
	 * margin and padding, sets `list-style: none` on `ol`/`ul`, and resets `a` to
	 * `color: inherit; text-decoration: inherit`. The visible result is an ACF
	 * `wysiwyg` field that renders a link as plain body text and a bulleted list
	 * with no bullets. The browser's UA stylesheet is what normally underlines a
	 * link in that iframe — core's `wp-content.css` carries no `a` rule at all —
	 * and Preflight loads after it and overrides it.
	 *
	 * **Preflight is not literally all that applies**, and an earlier version of
	 * this docblock claimed it was. A theme's `settings.css` imports reach the
	 * iframe too, so a compiled file also carries `:root` custom properties,
	 * base-layer element rules (`button { cursor: pointer }`,
	 * `html { overflow-anchor: none }`) and class-scoped block styles
	 * (`.wp-block-image`, `.wp-block-separator`). None of it styles the text an
	 * ACF `wysiwyg` field contains, which is why dropping the file is safe — but
	 * "nothing applied" was measurably false, and a project whose imports differ
	 * should check its own compiled output rather than trust a blanket claim.
	 *
	 * Hooked to `mce_css`, and only when `$mce_exclude_editor_styles` is on.
	 *
	 * @param string $css Comma-separated list of stylesheet URLs.
	 * @return string The list without the editor stylesheet.
	 */
	public function mce_css( $css ) {
		if ( ! $this->gutenberg_editor_styles ) {
			return $css;
		}

		$kept = array_filter(
			explode( ',', (string) $css ),
			static function ( $url ) {
				/*
				 * Compare the file name, not the whole URL. A substring test
				 * also strips `/theme/my-gutenberg-editor.css` and
				 * `/a.css?from=gutenberg-editor.css`, neither of which is the
				 * file this filter is about.
				 */
				$path = strtok( trim( $url ), '?#' );

				return 'gutenberg-editor.css' !== basename( (string) $path );
			}
		);

		return implode( ',', $kept );
	}

	/**
	 * Add custom body margin styles to TinyMCE editor content.
	 *
	 * Hooked to `tiny_mce_before_init`.
	 *
	 * @param array $mceInit TinyMCE initialization settings.
	 * @return array Modified settings with custom content_style.
	 */
	public function tiny_mce_before_init( $mceInit ) {
		$styles = 'body.mce-content-body { margin-top:0;margin-bottom:0 }';
		if ( isset( $mceInit['content_style'] ) ) {
			$mceInit['content_style'] .= ' ' . $styles . ' ';
		} else {
			$mceInit['content_style'] = $styles . ' ';
		}

		$mceInit['verify_html'] = true;
		$mceInit['invalid_elements'] = 'script,iframe';
		$mceInit['paste_webkit_styles'] = 'none';

		return $mceInit;
	}

	/**
	 * Sanitize ACF editor values before saving them to the database.
	 *
	 * Hooked to `acf/update_value/type=wysiwyg`.
	 *
	 * @param mixed $value Raw ACF field value.
	 * @return mixed Sanitized value, or empty string when visually empty.
	 */
	public function sanitize_acf_editor_value( $value ) {
		$value = Helpers::sanitizeEditorContent( $value );

		if ( ! is_string( $value ) ) {
			return ( null === $value || false === $value ) ? '' : $value;
		}

		$allowed_html = Helpers::getEditorAllowedHtml();
		$value = wp_kses( $value, $allowed_html );

		if ( Helpers::isEditorContentEmpty( $value, true ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Options page title: the default literal is wrapped in __() so it stays
	 * extractable; a custom title is returned verbatim (consumer owns its i18n).
	 *
	 * @param string $title
	 * @return string
	 */
	/**
	 * Register the ACF "Theme Settings" options page(s).
	 *
	 * Hooked to `acf/init`.
	 *
	 * @return void
	 */
	public function acf_options_page() {
		if ( ! function_exists( 'acf_add_options_page' ) ) {
			return;
		}

		// Register top-level pages first so a sub-page's parent is always present
		// by the time the child is registered, regardless of list order.
		$parent_post_ids = [];
		foreach ( $this->options_pages as $page ) {
			if ( ! isset( $page['parent_slug'] ) ) {
				if ( isset( $page['post_id'] ) ) {
					$parent_post_ids[ $page['menu_slug'] ] = $page['post_id'];
				}
				$this->register_options_page( $page );
			}
		}

		if ( function_exists( 'acf_add_options_sub_page' ) ) {
			// Resolve inheritance for the whole list before registering anything:
			// ACF's add_sub_page() accepts a parent_slug pointing at another
			// sub-page, so a namespace can have to travel more than one level and
			// a single pass over the list would depend on declaration order.
			$resolved = $this->resolve_options_page_namespaces( $parent_post_ids );

			foreach ( $this->options_pages as $page ) {
				if ( isset( $page['parent_slug'] ) ) {
					if ( ! isset( $page['post_id'] ) && isset( $resolved[ $page['menu_slug'] ] ) ) {
						$page['post_id'] = $resolved[ $page['menu_slug'] ];
					}
					$this->register_options_page( $page );
				}
			}
		}
	}

	/**
	 * Walk the sub-page hierarchy and give every entry the storage namespace it
	 * inherits from its nearest ancestor that declares one.
	 *
	 * Inheritance exists because ACF does not do it: `validate_page()` applies
	 * `'post_id' => 'options'` through `wp_parse_args` to every page
	 * independently, parent or not. A namespaced parent with unmarked children
	 * would therefore split one theme's settings across two namespaces, and
	 * `Helpers::formatFields()` would return only the half that matched — the
	 * silent-half-empty failure this feature exists to prevent, reintroduced one
	 * level down.
	 *
	 * Repeated passes rather than recursion: the list is a handful of entries,
	 * and a pass that resolves nothing terminates the loop, so a `parent_slug`
	 * cycle (`a` → `b` → `a`, which ACF itself would also not untangle) settles
	 * instead of overflowing the stack.
	 *
	 * @param array<string, string> $seed menu_slug => post_id for entries that declare one.
	 * @return array<string, string> menu_slug => inherited post_id, for sub-pages only.
	 */
	private function resolve_options_page_namespaces( array $seed ): array {
		$known = $seed;
		$children = [];

		foreach ( $this->options_pages as $page ) {
			if ( ! isset( $page['parent_slug'], $page['menu_slug'] ) ) {
				continue;
			}
			// A child's own declaration wins and becomes inheritable in turn.
			if ( isset( $page['post_id'] ) ) {
				$known[ $page['menu_slug'] ] = $page['post_id'];
				continue;
			}
			$children[ $page['menu_slug'] ] = $page['parent_slug'];
		}

		$resolved = [];
		do {
			$progress = false;
			foreach ( $children as $slug => $parent_slug ) {
				if ( ! isset( $known[ $parent_slug ] ) ) {
					continue;
				}
				// An ancestor outside $options_pages (a plugin's page) is never in
				// $known, so its descendants keep ACF's default — correct, since
				// this class has no idea what namespace that page registered with.
				$resolved[ $slug ] = $known[ $parent_slug ];
				$known[ $slug ]    = $known[ $parent_slug ];
				unset( $children[ $slug ] );
				$progress = true;
			}
		} while ( $progress && $children );

		return $resolved;
	}

	/**
	 * Register a single ACF options page (top-level) or sub-page (when the entry
	 * carries a parent_slug).
	 *
	 * @param array<string, string> $page An entry from $this->options_pages.
	 * @return void
	 */
	private function register_options_page( array $page ): void {
		// Title used verbatim — translation is the consumer's job (cf. $breadcrumb_labels).
		$args = [
			'page_title'      => $page['page_title'],
			'menu_title'      => $page['menu_title'] ?? $page['page_title'],
			'menu_slug'       => $page['menu_slug'],
			'capability'      => $page['capability'] ?? 'edit_posts',
			'redirect'        => false,
			'show_in_graphql' => false,
		];

		// Only set when declared — omitting the key leaves ACF's own 'options'
		// default in place, so every existing consumer is unaffected.
		if ( isset( $page['post_id'] ) ) {
			$args['post_id'] = $page['post_id'];
		}

		if ( isset( $page['parent_slug'] ) ) {
			$args['parent_slug'] = $page['parent_slug'];
			acf_add_options_sub_page( $args );
		} else {
			$args['icon_url'] = $page['icon_url'] ?? 'dashicons-admin-generic';
			acf_add_options_page( $args );
		}
	}

	/**
	 * Closed boxes on an ACF options page.
	 *
	 * Filters `get_user_option_closedpostboxes_acf_options_page`. On a page with
	 * `collapsed` it returns every field group box of that page. Otherwise, with
	 * $acf_options_page_box_state on, it returns what the user saved under the
	 * page's own screen. See $acf_options_page_box_state for the key mismatch.
	 *
	 * @param mixed    $result Stored value under the ACF key; false when none.
	 * @param string   $option Option name (unused).
	 * @param \WP_User $user   The user the option is read for.
	 * @return mixed
	 */
	public function acf_options_page_closed_boxes( $result, $option, $user ) {
		$page = $this->current_options_page();
		if ( $page && ! empty( $page['collapsed'] ) && function_exists( 'acf_get_field_groups' ) ) {
			$box_ids = [];
			foreach ( acf_get_field_groups( [ 'options_page' => $page['menu_slug'] ] ) as $group ) {
				$box_ids[] = 'acf-' . $group['key'];
			}
			return $box_ids;
		}

		return $this->acf_options_page_user_option( $result, 'closedpostboxes', $user );
	}

	/**
	 * Box order on an ACF options page.
	 *
	 * Filters `get_user_option_meta-box-order_acf_options_page`, wired only with
	 * $acf_options_page_box_state on.
	 *
	 * @param mixed    $result Stored value under the ACF key; false when none.
	 * @param string   $option Option name (unused).
	 * @param \WP_User $user   The user the option is read for.
	 * @return mixed
	 */
	public function acf_options_page_box_order( $result, $option, $user ) {
		return $this->acf_options_page_user_option( $result, 'meta-box-order', $user );
	}

	/**
	 * Read `<prefix>_<screen id>` for the user, in place of the empty
	 * `<prefix>_acf_options_page`.
	 *
	 * @param mixed    $result Stored value under the ACF key.
	 * @param string   $prefix `closedpostboxes` or `meta-box-order`.
	 * @param \WP_User $user   The user the option is read for.
	 * @return mixed
	 */
	private function acf_options_page_user_option( $result, string $prefix, $user ) {
		// A value under the ACF key itself was put there on purpose; keep it.
		if ( false !== $result || ! $this->acf_options_page_box_state ) {
			return $result;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || empty( $screen->id ) || 'acf_options_page' === $screen->id ) {
			return $result;
		}

		return get_user_option( $prefix . '_' . $screen->id, $user->ID );
	}

	/**
	 * The $options_pages entry for the admin page being rendered, if any.
	 *
	 * Reads `$plugin_page`, which `wp-admin/admin.php` sets from `?page=`. ACF
	 * renders every options page on the same screen, so the screen cannot tell
	 * them apart.
	 *
	 * @return array<string, mixed>|null
	 */
	private function current_options_page(): ?array {
		global $plugin_page;

		if ( ! is_string( $plugin_page ) || '' === $plugin_page ) {
			return null;
		}
		foreach ( $this->options_pages as $page ) {
			if ( ( $page['menu_slug'] ?? null ) === $plugin_page ) {
				return $page;
			}
		}

		return null;
	}

	/**
	 * Label the first submenu entry of a parent options page with its page
	 * title.
	 *
	 * WordPress adds that entry itself when the first sub-page registers, and
	 * copies the parent's menu title into it. Runs only for a top-level entry
	 * whose `menu_title` differs from its `page_title`, and only when the entry
	 * is still the parent's own (another plugin may have taken the slot).
	 *
	 * Hooked to `admin_menu` at priority 100, after ACF.
	 *
	 * @return void
	 */
	public function acf_options_page_submenu_labels() {
		global $submenu;

		foreach ( $this->options_pages as $page ) {
			if ( isset( $page['parent_slug'] ) || ! isset( $page['menu_title'] ) || $page['menu_title'] === $page['page_title'] ) {
				continue;
			}
			$slug = $page['menu_slug'];
			if ( isset( $submenu[ $slug ][0][2] ) && $slug === $submenu[ $slug ][0][2] ) {
				$submenu[ $slug ][0][0] = $page['page_title']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- no API renames the entry core adds.
			}
		}
	}

	/**
	 * Add options-page shortcuts under the site name in the admin toolbar.
	 *
	 * Iterates $options_pages and adds one node for every entry whose `admin_bar`
	 * key is truthy. Works for both top-level and sub-pages (each has its own
	 * `?page=<slug>` URL). Multiple pages may be marked, each gets a unique node
	 * id derived from its menu_slug.
	 *
	 * Hooked to `admin_bar_menu`.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar instance.
	 * @return void
	 */
	public function admin_bar_menu( $wp_admin_bar ) {
		foreach ( $this->options_pages as $page ) {
			if ( empty( $page['admin_bar'] ) ) {
				continue;
			}

			$wp_admin_bar->add_node( [
				'parent' => 'site-name',
				'id'     => 'theme-settings-' . $page['menu_slug'],
				'title'  => $page['menu_title'] ?? $page['page_title'],
				'href'   => add_query_arg( 'page', $page['menu_slug'], admin_url( 'admin.php' ) ),
			] );
		}
	}

	/**
	 * Clear Breeze cache when an ACF options page is saved.
	 *
	 * Matches any post id that decodes to an OPTIONS namespace, not the literal
	 * string `'options'`. ACF's admin controller saves via
	 * `acf_save_post( $this->page['post_id'] )`, so a page registered with a
	 * custom `post_id` (see $options_pages) fires this hook with that id — an
	 * equality check against `'options'` would silently stop purging the cache
	 * for exactly the projects that namespace their storage. The same applies
	 * under WPML, where `acf_get_valid_post_id()` may append a language suffix
	 * before the save.
	 *
	 * The purge is site-wide either way, so widening the match cannot flush too
	 * narrowly; it can only flush on another page's save, which is the safe
	 * direction for a cache.
	 *
	 * Hooked to `acf/save_post`.
	 *
	 * @param int|string $post_id The post ID, or an options-page post id.
	 * @return void
	 */
	public function clear_cache_on_options_save( $post_id ) {
		if ( ! $this->is_options_post_id( $post_id ) ) {
			return;
		}

		if ( has_action( 'breeze_clear_all_cache' ) ) {
			do_action( 'breeze_clear_all_cache' );
		}
	}

	/**
	 * The ACF storage namespace the breadcrumb should read the `links` group from.
	 *
	 * Explicit `$breadcrumb_options_post_id` wins. Otherwise the first
	 * `$options_pages` entry declaring a `post_id` supplies it — that entry is
	 * the theme's own settings page in every shipped layout, and a sub-page
	 * without its own `post_id` inherits the same namespace anyway
	 * ({@see resolve_options_page_namespaces()}). With nothing declared the
	 * result is `'option'`, i.e. exactly the pre-1.31 behaviour.
	 *
	 * @return string
	 */
	private function resolve_breadcrumb_options_post_id(): string {
		if ( is_string( $this->breadcrumb_options_post_id ) && $this->breadcrumb_options_post_id !== '' ) {
			return $this->breadcrumb_options_post_id;
		}

		foreach ( $this->options_pages as $page ) {
			if ( isset( $page['post_id'] ) && is_string( $page['post_id'] ) && $page['post_id'] !== '' ) {
				return $page['post_id'];
			}
		}

		return 'option';
	}

	/**
	 * Whether a post id refers to an ACF options page of any namespace.
	 *
	 * Delegates to ACF's own `acf_decode_post_id()` so every id ACF recognises
	 * counts — `'options'`, the `'option'` alias, a custom `post_id`, and their
	 * WPML language-suffixed forms. Falls back to the two literals when ACF
	 * isn't loaded, which keeps the pre-ACF behaviour rather than matching
	 * nothing.
	 *
	 * @param int|string $post_id
	 * @return bool
	 */
	private function is_options_post_id( $post_id ): bool {
		if ( ! is_string( $post_id ) ) {
			return false;
		}

		if ( ! function_exists( 'acf_decode_post_id' ) ) {
			return $post_id === 'options' || $post_id === 'option';
		}

		$decoded = acf_decode_post_id( $post_id );

		return is_array( $decoded ) && ( $decoded['type'] ?? '' ) === 'option';
	}

	/**
	 * Clear Breeze cache when a nav menu is saved.
	 *
	 * Menus render on every page, so the flush is intentionally site-wide —
	 * same scope as {@see clear_cache_on_options_save()}. Gated behind the
	 * `$clear_cache_on_menu_update` flag (default on).
	 *
	 * Hooked to `wp_update_nav_menu`.
	 *
	 * @param int $menu_id The saved menu's ID (unused — flush is site-wide).
	 * @return void
	 */
	public function clear_cache_on_menu_update( $menu_id ) {
		if ( has_action( 'breeze_clear_all_cache' ) ) {
			do_action( 'breeze_clear_all_cache' );
		}
	}

	/**
	 * wpml_pro_translation_completed callback: add the key rows the finished
	 * translation is missing. Gated behind
	 * `$acf_key_rows_repair_on_translation`.
	 *
	 * @param mixed $new_post_id Translated post id, as WPML passes it.
	 * @param mixed ...$unused   Job fields and job object (unused).
	 * @return void
	 */
	public function acf_key_rows_repair_on_translation( $new_post_id, ...$unused ): void {
		if ( ! is_numeric( $new_post_id ) || (int) $new_post_id <= 0 ) {
			return;
		}

		( new KeyRows() )->repair( (int) $new_post_id );
	}

	/**
	 * Downgrade empty translatable fields to copy-only before a WPML
	 * translation job is created.
	 *
	 * An empty source segment has nothing to translate, but ATE still emits a
	 * trans-unit for it — hidden from the translator, exported without a
	 * `<target>` element — and WPML's delivery validation then rejects the
	 * entire XLIFF, so the completed translation never applies. Flipping
	 * `translate` to 0 keeps the field in the job as copy-only: empty stays
	 * empty in the target language and no broken trans-unit is produced.
	 *
	 * Gated behind the `$wpml_skip_empty_translation_job_fields` flag
	 * (default on).
	 *
	 * Hooked to `wpml_tm_translation_job_data`.
	 *
	 * @param mixed $package Translation job package with a `contents` array of
	 *                       field name => {translate, data, format?} entries.
	 * @return mixed Package with empty translatable fields set to copy-only.
	 */
	public function wpml_skip_empty_translation_job_fields( $package ) {
		if ( ! is_array( $package ) || ! isset( $package['contents'] ) || ! is_array( $package['contents'] ) ) {
			return $package;
		}

		foreach ( $package['contents'] as $name => $field ) {
			if ( ! is_array( $field ) || empty( $field['translate'] ) ) {
				continue;
			}

			$data = (string) ( $field['data'] ?? '' );
			if ( isset( $field['format'] ) && 'base64' === $field['format'] ) {
				$decoded = base64_decode( $data, true );
				if ( false !== $decoded ) {
					$data = $decoded;
				}
			}

			if ( '' === trim( $data ) ) {
				$package['contents'][ $name ]['translate'] = 0;
			}
		}

		return $package;
	}

	/**
	 * Runtime-inject the theme's text-domain into WPML String Translation's
	 * excluded-domains list. See the `$wpml_theme_domain_authoritative`
	 * property docblock for the full rationale.
	 *
	 * Filters the option at read time only. It never calls `get_option()` or
	 * `update_option()` itself — that would recurse through this same filter.
	 *
	 * No-ops when `$this->theme_name` is empty — an unresolved theme name
	 * must never inject a bare `''` into the list, which would excuse WPML
	 * from registering *every* domain-less string.
	 *
	 * Hooked to `option_icl_st_settings`.
	 *
	 * @param mixed $settings The stored `icl_st_settings` value.
	 * @return mixed Settings with the theme's text-domain added to
	 *               `wpml_st_auto_reg_excluded_contexts`.
	 */
	public function wpml_exclude_theme_domain_from_st( $settings ) {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}

		$excluded = isset( $settings['wpml_st_auto_reg_excluded_contexts'] ) && is_array( $settings['wpml_st_auto_reg_excluded_contexts'] )
			? $settings['wpml_st_auto_reg_excluded_contexts']
			: array();

		$this->wpml_st_theme_domain_stored = '' !== (string) $this->theme_name && in_array( $this->theme_name, $excluded, true );

		if ( '' !== (string) $this->theme_name && ! $this->wpml_st_theme_domain_stored ) {
			$excluded[] = $this->theme_name;
			$settings['wpml_st_auto_reg_excluded_contexts'] = array_values( $excluded );
		}

		return $settings;
	}

	/**
	 * Same injection for a site where String Translation has not stored
	 * `icl_st_settings` yet. get_option() answers a missing option from this
	 * filter and never runs the `option_` one.
	 *
	 * Hooked to `default_option_icl_st_settings`.
	 *
	 * @param mixed $default The default get_option() would return.
	 * @return mixed
	 */
	public function wpml_exclude_theme_domain_from_st_default( $default ) {
		if ( '' === (string) $this->theme_name ) {
			return $default;
		}

		return $this->wpml_exclude_theme_domain_from_st( is_array( $default ) ? $default : array() );
	}

	/**
	 * Strip the injected text-domain before String Translation writes
	 * `icl_st_settings` back. `WPML_ST_Settings::save_settings()` saves the
	 * whole array it read, so without this the domain would be persisted on
	 * the next save and outlive the flag. A domain that was already stored
	 * stays; one added for the first time while the flag is on is stripped
	 * (see the property docblock).
	 *
	 * Side effect on a site where the stored array equals the injected
	 * default shape: update_option() compares the default with the old value,
	 * finds them identical and saves through add_option(). The value is still
	 * written, but the `add_option` actions fire instead of `update_option`.
	 *
	 * Hooked to `pre_update_option_icl_st_settings`.
	 *
	 * @param mixed $value The value about to be saved.
	 * @return mixed
	 */
	public function wpml_keep_theme_domain_exclusion_runtime_only( $value ) {
		if ( ! is_array( $value ) || $this->wpml_st_theme_domain_stored || '' === (string) $this->theme_name ) {
			return $value;
		}

		if ( isset( $value['wpml_st_auto_reg_excluded_contexts'] ) && is_array( $value['wpml_st_auto_reg_excluded_contexts'] ) ) {
			$value['wpml_st_auto_reg_excluded_contexts'] = array_values( array_filter(
				$value['wpml_st_auto_reg_excluded_contexts'],
				fn( $domain ) => $domain !== $this->theme_name
			) );
		}

		return $value;
	}

	/**
	 * Refuse String Translation's compiled `.mo` for the theme's text-domain,
	 * so the theme's own `.mo` from git answers every string.
	 *
	 * String Translation compiles `WP_LANG_DIR/wpml/<domain>-<locale>.mo` for
	 * any domain with ST translations and loads it from its own
	 * `override_load_textdomain` handler, just before WordPress loads the
	 * theme's file. WordPress 6.5+ answers a string from the first file loaded
	 * for the domain, so the compiled file wins. The exclusion list does not
	 * stop this: the loader never reads it. Every ST load path (first load,
	 * reload after a language switch, the theme preload) goes through
	 * `load_textdomain()`, so this one check covers all of them.
	 *
	 * `pre_load_textdomain` (WP 6.3+) rather than `override_load_textdomain`:
	 * a non-null answer ends load_textdomain() at once, so no later callback
	 * can undo it, and it runs before ST's handler without a priority race.
	 *
	 * The file stays on disk; `wp timber-kit wpml-cleanup-theme-domain`
	 * removes it together with the ST rows.
	 *
	 * Hooked to `pre_load_textdomain` (gated by
	 * `$wpml_theme_domain_authoritative`).
	 *
	 * @param bool|null $loaded Null to let WordPress load the file; an earlier
	 *                          callback's answer otherwise.
	 * @param string    $domain Text domain being loaded.
	 * @param string    $mofile Path of the `.mo` file being loaded.
	 * @return bool|null True to skip the WPML file; `$loaded` otherwise.
	 */
	public function wpml_keep_theme_mo_authoritative( $loaded, $domain, $mofile ) {
		if ( null !== $loaded || '' === (string) $this->theme_name || $domain !== $this->theme_name || ! is_string( $mofile ) ) {
			return $loaded;
		}

		$lang_dir = defined( 'WP_LANG_DIR' ) ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
		$wpml_dir = rtrim( str_replace( '\\', '/', $lang_dir ), '/' ) . '/wpml/';

		return str_starts_with( str_replace( '\\', '/', $mofile ), $wpml_dir ) ? true : null;
	}

	/**
	 * Unhook WPML's generator meta tag. WPML registers it on the `$sitepress`
	 * instance, so it can only be removed with that same object.
	 *
	 * Hooked to `wp_head` at priority 0 (gated by `$remove_wpml_generator`).
	 *
	 * @return void
	 */
	public function remove_wpml_generator_tag() {
		global $sitepress;

		if ( ! is_object( $sitepress ) ) {
			return;
		}

		remove_action( 'wp_head', array( $sitepress, 'meta_generator_tag' ) );
	}

	/**
	 * Provide Google Maps API key from GOOGLE_MAPS_API_KEY constant to ACF.
	 *
	 * Hooked to `acf/fields/google_map/api`.
	 *
	 * @param array $api ACF Google Map API settings.
	 * @return array Modified API settings with key if constant is defined.
	 */
	public function acf_google_map_api( $api ) {
		// Place CONSTANT definition to wp-config.php
		// define('GOOGLE_MAPS_API_KEY', 'XXX');
		if ( defined( 'GOOGLE_MAPS_API_KEY' ) ) {
			$api['key'] = GOOGLE_MAPS_API_KEY;
		}
		return $api;
	}

	/**
	 * Add subdirectories of templates/ and static/templates/component/ to ACF JSON load paths.
	 *
	 * Hooked to `acf/settings/load_json`.
	 *
	 * @param string[] $paths Existing ACF JSON load paths.
	 * @return string[] Modified paths with component directories appended.
	 */
	public function acf_load_json( $paths ) {

		$directories = [
			get_template_directory() . '/templates',
			get_template_directory() . '/static/templates/component'
		];

		foreach ( $directories as $directory ) {
			if ( is_dir( $directory ) ) {
				$iterator = new \RecursiveDirectoryIterator( $directory, \RecursiveDirectoryIterator::SKIP_DOTS );
				foreach ( $iterator as $fileinfo ) {
					if ( $fileinfo->isDir() ) {
						$paths[] = $fileinfo->getPathname();
					}
				}
			}
		}

		return $paths;
	}

	/**
	 * Route ACF JSON save to the appropriate component/template directory based on location rules.
	 *
	 * Inspects ACF field group location rules (block, post_type, taxonomy, nav_menu_item,
	 * options_page, user_form) or post_type/taxonomy config to determine the save directory.
	 * Hooked to `acf/json/save_paths`.
	 *
	 * @param string[] $paths Default save paths.
	 * @param array    $post  The ACF field group or post type/taxonomy configuration.
	 * @return string[] Modified save paths targeting the correct directory.
	 */
	public function acf_json_save_paths( $paths, $post ) {

		// find gutenberg block name from ACF location rules
		if ( isset( $post['location'] ) && is_array( $post['location'] ) ) {
			foreach ( $post['location'] as $location_group ) {
				foreach ( $location_group as $location_rule ) {
					if (
						isset( $location_rule['param'], $location_rule['value'] ) &&
						$location_rule['param'] === 'block' && ! empty( $location_rule['value'] ) ) {
						$block = str_replace( 'acf/', '', $location_rule['value'] );

						$path = get_template_directory() . '/static/templates/component/' . $block;
						if ( is_dir( $path ) ) {
							$paths = [ $path ];

							break 2;
						}

					} elseif (
						isset( $location_rule['param'], $location_rule['value'] ) &&
						$location_rule['param'] === 'post_type' && ! empty( $location_rule['value'] ) ) {

						$post_type = $location_rule['value'];

						// if post type is 'post', we use 'article' as page directory
						if ( $post_type === 'post' ) {
							$post_type = 'article';
						}

						$path = get_template_directory() . '/templates/' . $post_type;
						if ( is_dir( $path ) ) {
							$paths = [ $path ];

							break 2;
						}

					} elseif (
						isset( $location_rule['param'], $location_rule['value'] ) &&
						$location_rule['param'] === 'taxonomy' && ! empty( $location_rule['value'] ) ) {

						$path = get_template_directory() . '/templates/taxonomy';
						if ( is_dir( $path ) ) {
							$paths = [ $path ];

							break 2;
						}

					} elseif (
						isset( $location_rule['param'], $location_rule['value'] ) &&
						$location_rule['param'] === 'nav_menu_item' && ! empty( $location_rule['value'] ) ) {

						$path = get_template_directory() . '/templates/menu';
						if ( is_dir( $path ) ) {
							$paths = [ $path ];

							break 2;
						}

					} elseif (
						isset( $location_rule['param'], $location_rule['value'] ) &&
						$location_rule['param'] === 'options_page' && ! empty( $location_rule['value'] ) ) {

						$path = get_template_directory() . '/templates/options-page';
						if ( is_dir( $path ) ) {
							$paths = [ $path ];

							break 2;
						}

					} elseif (
						isset( $location_rule['param'], $location_rule['value'] ) &&
						$location_rule['param'] === 'user_form' && ! empty( $location_rule['value'] ) ) {

						$path = get_template_directory() . '/templates/user';
						if ( is_dir( $path ) ) {
							$paths = [ $path ];

							break 2;
						}
					}
				}
			}
		}
		// find content type from ACF post type configuration
		else if ( isset( $post['post_type'] ) && ! empty( $post['post_type'] ) ) {

			$post_type = $post['post_type'];

			// if post type is 'post', we use 'article' as page directory
			if ( $post_type === 'post' ) {
				$post_type = 'article';
			}

			$path = get_template_directory() . '/templates/' . $post_type;
			if ( is_dir( $path ) ) {
				$paths = [ $path ];
			}
		}
		// find taxonomy from ACF taxonomy configuration
		else if ( isset( $post['taxonomy'] ) && ! empty( $post['taxonomy'] ) ) {

			$post_type = $post['object_type'][0] ?? '';

			// if post type is 'post', we use 'article' as page directory
			if ( $post_type === 'post' ) {
				$post_type = 'article';
			}

			$path = get_template_directory() . '/templates/' . $post_type;
			if ( is_dir( $path ) ) {
				$paths = [ $path ];
			}
		}

		return $paths;
	}

	/**
	 * Determine the ACF JSON filename based on location rules or content type.
	 *
	 * Returns 'acf.json' for block, post_type, and user_form locations, or '{type}.json' for
	 * post type/taxonomy configurations. Hooked to `acf/json/save_file_name`.
	 *
	 * @param string $filename  Default filename.
	 * @param array  $post      The ACF field group or configuration.
	 * @param string $load_path The load path being saved to.
	 * @return string Determined JSON filename.
	 */
	public function acf_json_save_file_name( $filename, $post, $load_path ) {

		// find gutenberg block name from ACF location rules
		if ( isset( $post['location'] ) && is_array( $post['location'] ) ) {
			foreach ( $post['location'] as $location_group ) {
				foreach ( $location_group as $location_rule ) {
					if (
						isset( $location_rule['param'], $location_rule['value'] ) &&
						$location_rule['param'] === 'block' && ! empty( $location_rule['value'] ) ) {
						return 'acf.json';
					}
				}
			}
		}

		// find post type from ACF location rules
		if ( isset( $post['location'] ) && is_array( $post['location'] ) ) {
			foreach ( $post['location'] as $location_group ) {
				foreach ( $location_group as $location_rule ) {
					if (
						isset( $location_rule['param'], $location_rule['value'] ) &&
						$location_rule['param'] === 'post_type' && ! empty( $location_rule['value'] ) ) {
						return 'acf.json';
					}
				}
			}
		}

		// find user form from ACF location rules
		if ( isset( $post['location'] ) && is_array( $post['location'] ) ) {
			foreach ( $post['location'] as $location_group ) {
				foreach ( $location_group as $location_rule ) {
					if (
						isset( $location_rule['param'], $location_rule['value'] ) &&
						$location_rule['param'] === 'user_form' && ! empty( $location_rule['value'] ) ) {
						return 'acf.json';
					}
				}
			}
		}

		// find content type from ACF post type configuration
		if ( isset( $post['post_type'] ) && ! empty( $post['post_type'] ) ) {
			// if post type is 'post', we use 'article' as page directory
			if ( $post['post_type'] === 'post' ) {
				$post['post_type'] = 'article';
			}
			return $post['post_type'] . '.json';
		}

		// find taxonomy from ACF taxonomy configuration
		if ( isset( $post['taxonomy'] ) && ! empty( $post['taxonomy'] ) ) {
			return $post['taxonomy'] . '.json';
		}

		return $filename;
	}

	/**
	 * Stop ACF from deleting a Local JSON file when its field group, post type
	 * or taxonomy is deleted in wp-admin.
	 *
	 * Hooked to `acf/init` when `$acf_json_keep_on_delete` is on. Rationale and
	 * failure mode: see that property's docblock.
	 *
	 * `ACF_Local_JSON` registers six delete listeners, two per post type it
	 * manages. All six are removed, because this package routes all three kinds
	 * of JSON into the theme via {@see acf_json_save_paths()} — guarding only
	 * field groups would leave the same hole open one door along.
	 *
	 * The database delete is untouched. Only the unlink is.
	 *
	 * @return void
	 */
	public function acf_json_keep_local_on_delete(): void {

		if ( ! function_exists( 'acf_get_instance' ) ) {
			return;
		}

		$json = acf_get_instance( 'ACF_Local_JSON' );

		// Removal matches on callback identity, so the object here must be the
		// one ACF hooked. acf_get_instance() is a registry lookup and returns
		// exactly that; constructing a new ACF_Local_JSON would remove nothing
		// and fail silently, which is the failure this method exists to avoid.
		if ( ! is_object( $json ) ) {
			return;
		}

		$listeners = array(
			'acf/trash_field_group'  => 'delete_field_group',
			'acf/delete_field_group' => 'delete_field_group',
			'acf/trash_post_type'    => 'delete_internal_post_type',
			'acf/delete_post_type'   => 'delete_internal_post_type',
			'acf/trash_taxonomy'     => 'delete_internal_post_type',
			'acf/delete_taxonomy'    => 'delete_internal_post_type',
		);

		foreach ( $listeners as $hook => $callback ) {
			// ACF < 6.1 has no post-type/taxonomy JSON and no matching method.
			// Skipping the absent ones keeps the guard working on that floor
			// rather than fataling on it.
			if ( ! method_exists( $json, $callback ) ) {
				continue;
			}

			remove_action( $hook, array( $json, $callback ) );
		}
	}


	/**
	 * Convert 'page' query var to 'paged' on singular posts and prevent canonical redirect.
	 *
	 * Enables pagination on single post templates. Hooked to `template_redirect`.
	 *
	 * @return void
	 */
	public function template_redirect() {

		global $wp_query;

		if ( is_singular( 'post' ) ) {
			$page = (int) $wp_query->get( 'page' );
			if ( $page > 1 ) {
				// convert 'page' to 'paged'
				$wp_query->set( 'page', 1 );
				$wp_query->set( 'paged', $page );
			}
			// prevent redirect
			remove_action( 'template_redirect', 'redirect_canonical' );
		}
	}

	/**
	 * Define custom page templates in code. Override in child class to add templates.
	 *
	 * Hooked to `theme_page_templates`.
	 *
	 * @param array<string, string> $templates Existing page templates (filename => label).
	 * @return array<string, string> Page templates, unmodified by default.
	 */
	public function theme_page_templates( $templates ) {
		return $templates;
	}

	/**
	 * Add taxonomy dropdown filters on custom post type admin list screens.
	 *
	 * Only applies to non-default post types with taxonomies that have show_admin_column enabled.
	 * Hooked to `restrict_manage_posts`.
	 *
	 * @return void
	 */
	public function restrict_manage_posts() {

		$screen = get_current_screen();

		// Single out WordPress default posts types
		$restricted_post_types = array(
			'post',
			'page',
			'attachment',
			'revision',
			'nav_menu_item',
		);

		if ( 'edit' === $screen->base && ! in_array( $screen->post_type, $restricted_post_types ) ) {
			$taxonomies = get_object_taxonomies( $screen->post_type, 'objects' );

			// Loop through each taxonomy
			foreach ( $taxonomies as $taxonomy ) {
				if ( $taxonomy->show_admin_column ) {
					wp_dropdown_categories(
						array(
							'show_option_all' => $taxonomy->labels->all_items,
							'pad_counts' => true,
							'show_count' => true,
							'hierarchical' => true,
							'name' => $taxonomy->query_var,
							'id' => 'filter-by-' . $taxonomy->query_var,
							'class' => '',
							'value_field' => 'slug',
							'taxonomy' => $taxonomy->query_var,
							'hide_if_empty' => true,
						)
					);
				}
				;
			}
			;
		}
		;
	}

	/**
	 * Append 'img-fluid' CSS class to all attachment images.
	 *
	 * Hooked to `wp_get_attachment_image_attributes`.
	 *
	 * @param array    $attr       Image element attributes.
	 * @param \WP_Post $attachment The attachment post object.
	 * @return array Modified attributes with 'img-fluid' class added.
	 */
	public function wp_get_attachment_image_attributes( $attr, $attachment ) {

		if ( strpos( $attr['class'], 'img-fluid' ) === FALSE ) {
			$attr['class'] .= ' img-fluid';
		}

		return $attr;
	}

	/**
	 * Set JPEG quality to 100% (optimization handled by the Resizer).
	 *
	 * Hooked to `jpeg_quality`.
	 *
	 * @param int $quality Default JPEG quality.
	 * @return int Always 100.
	 */
	public function jpeg_quality( $quality ) {
		return 100;
	}

	/**
	 * Set WP image editor quality to 100% (optimization handled by the Resizer).
	 *
	 * Hooked to `wp_editor_set_quality`.
	 *
	 * @param int $quality Default editor quality.
	 * @return int Always 100.
	 */
	public function wp_editor_set_quality( $quality ) {
		return 100;
	}

	/**
	 * Fix wrong order in ACF post_object fields with WPML by translating post IDs.
	 *
	 * Hooked to `acf/format_value/type=post_object`.
	 *
	 * @see https://www.pixelbar.be/blog/fix-wrong-order-in-acf-gallery-and-relationship-fields-with-wpml/
	 *
	 * @param mixed  $value    The field value (array of post IDs or single value).
	 * @param int    $field_id The ACF field ID.
	 * @param array  $field    The ACF field settings.
	 * @return mixed Translated post IDs array, or original value if WPML is inactive.
	 */
	public function fix_wrong_acf_orders_with_ids( $value, $field_id, $field ) {

		if ( ! function_exists( 'is_plugin_active' ) || ! is_plugin_active( 'sitepress-multilingual-cms/sitepress.php' ) ) {
			return $value;
		}

		if ( ! is_array( $value ) ) {
			return $value;
		}

		$wpml_value = array();
		foreach ( $value as $key => $v ) {
			$id = apply_filters( 'wpml_object_id', $v, 'post', true );
			if ( is_int( $id ) ) {
				$wpml_value[ $key ] = $id;
			}
		}

		return $wpml_value;
	}

	/**
	 * Restrict the frontend search to post types defined in $this->search_post_types.
	 *
	 * Acts on the main query only. REST controllers (`/wp/v2/pages?search=`,
	 * `/wp/v2/media?search=`, `/wp/v2/search`), `get_posts()` and WP-CLI build
	 * their own `WP_Query`: none is `is_admin()`, none is the main query. A
	 * rewrite there made the block editor's "Parent" picker list posts instead
	 * of pages and made its media picker find nothing. Same guard as
	 * `disable_search()`.
	 *
	 * Hooked to `pre_get_posts`, only when `$disable_search` is `false`.
	 *
	 * @param \WP_Query $query The current query object.
	 * @return \WP_Query Modified query.
	 */
	public function search_post_type_filter( $query ) {

		if ( $query->is_search && $query->is_main_query() && ! is_admin() ) {
			$query->set( 'post_type', $this->search_post_types );
		}

		return $query;
	}

	/**
	 * Remove Full Site Editing global styles enqueued in wp_footer (WP 6.9+).
	 *
	 * Hooked to `init`.
	 *
	 * @return void
	 */
	public function remove_global_styles_and_svg_filters() {
		// WordPress registers this callback twice, on both hooks, so removing
		// one leaves the stylesheet in the page. The literal 1 is required:
		// `remove_action()` matches on priority, and the default 10 misses it.
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
		remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );

		// The method name still says `_and_svg_filters`, and deliberately does
		// nothing about them: `wp_global_styles_render_svg_filters` was
		// deprecated in WP 6.3 and is registered on no hook at all on current
		// WordPress (verified on 7.0.4 — `has_action()` returns false for
		// wp_body_open, wp_footer and wp_head). Renaming a public method is a
		// breaking change and does not belong in this fix.
	}

	/**
	 * Delete cached Timber/Resizer images when an attachment is deleted.
	 *
	 * Scans wp-content/cache/image for files matching the attachment basename.
	 * Hooked to `delete_attachment`.
	 *
	 * @param int $attachment_id The ID of the deleted attachment.
	 * @return void
	 */
	public function cleanup_cached_images( $attachment_id ) {
		// Get the file path of the deleted attachment
		$file_path = get_attached_file( $attachment_id );

		if ( ! $file_path ) {
			return;
		}

		// The cache is keyed by file, not by attachment, and one file routinely
		// carries several attachment rows: WPML writes one per language, and a
		// duplicate upload can be pointed at a path that already exists. Those
		// rows share one set of derivatives, so deleting one of them must leave
		// the files alone.
		if ( $this->attached_file_is_shared( $attachment_id ) ) {
			return;
		}

		$this->purge_cached_images( $attachment_id );
	}

	/**
	 * Delete the resizer cache derivatives of an attachment's current file.
	 *
	 * Unlike {@see cleanup_cached_images()} this does not spare derivatives
	 * that other attachment rows share. It is for the case where the file
	 * itself is replaced, which makes them stale for every row:
	 * `timber-kit rescale-originals` calls it before it re-points the rows.
	 *
	 * @param int $attachment_id Attachment post ID.
	 * @return void
	 */
	protected function purge_cached_images( $attachment_id ) {
		$file_path = get_attached_file( $attachment_id );

		if ( ! $file_path ) {
			return;
		}

		// Extract filename without path
		$filename = basename( $file_path );
		$path_info = pathinfo( $filename );
		$basename = $path_info['filename']; // filename without extension

		// Define cache directory path
		$cache_dir = WP_CONTENT_DIR . '/cache/image';

		if ( ! is_dir( $cache_dir ) || ! is_readable( $cache_dir ) ) {
			return;
		}

		if ( $this->resizer_source_path_in_cache_key ) {
			// Layout is <size>/<source-upload-dir>/<name>.<fmt>. That source
			// directory and name are the same segments `_wp_attached_file`
			// carries, so the derivative paths are derivable directly — no
			// scan, and no risk of matching a different upload's basename.
			$files_to_delete = $this->cached_derivative_paths_by_source_path( $cache_dir, $attachment_id );
		} else {
			$files_to_delete = $this->cached_derivative_paths_by_basename_scan( $cache_dir, $basename );
		}

		if ( ! empty( $files_to_delete ) ) {
			// Initialize the WordPress filesystem
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			global $wp_filesystem;
			\WP_Filesystem();

			// Delete the matched files
			foreach ( $files_to_delete as $file_to_delete ) {
				if ( $wp_filesystem->exists( $file_to_delete ) ) {
					$wp_filesystem->delete( $file_to_delete );
				}
			}
		}
	}

	/**
	 * Locate cached derivatives by scanning the whole cache tree for a matching
	 * basename — the flag-off layout, where the source path isn't in the key.
	 *
	 * @param string $cache_dir Absolute path to `wp-content/cache/image`.
	 * @param string $basename  Attachment filename without its extension.
	 * @return list<string> Absolute paths of derivatives to delete.
	 */
	private function cached_derivative_paths_by_basename_scan( $cache_dir, $basename ) {
		$files_to_delete = [];

		$directory_iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $cache_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $directory_iterator as $file ) {
			// Skip directories, only process files
			if ( $file->isDir() ) {
				continue;
			}

			$filename = $file->getFilename();

			// Pattern 1: Legacy Timber format - matches files like basename-123x456.jpg (dimensions in filename)
			// Example: image-name-1200x800.jpg, image-name-800x600-crop.webp
			$pattern1 = '/^' . preg_quote( $basename, '/' ) . '-\d+x\d+.*\..+$/';
			// Pattern 2: Custom Resizer format - matches files like basename.avif or basename.webp in subdirectories
			// Example: 1200x800-crop/image-name.avif, 800x600-center/image-name.webp (dimensions in directory name)
			$pattern2 = '/^' . preg_quote( $basename, '/' ) . '\.(avif|webp)$/';
			if ( preg_match( $pattern1, $filename ) || preg_match( $pattern2, $filename ) ) {
				$files_to_delete[] = $file->getPathname();
			}
		}

		return $files_to_delete;
	}

	/**
	 * Locate cached derivatives directly — the flag-on layout, where the cache
	 * key is `<size>/<source-upload-dir>/<name>.<fmt>`. `<source-upload-dir>/
	 * <name>` is `_wp_attached_file` used verbatim, its extension included, so
	 * every derivative lives at a predictable path under each size directory.
	 * The output format is the only unknown, so each size directory is read
	 * once and its entries compared — no pattern, and no risk of touching a
	 * different upload's derivatives.
	 *
	 * Never deletes the size directory or the source subdirectory themselves,
	 * even once emptied — another attachment's derivative may land there next.
	 *
	 * @param string $cache_dir     Absolute path to `wp-content/cache/image`.
	 * @param int    $attachment_id The attachment being deleted.
	 * @return list<string> Absolute paths of derivatives to delete.
	 */
	private function cached_derivative_paths_by_source_path( $cache_dir, $attachment_id ) {
		$relative_path = get_post_meta( (int) $attachment_id, '_wp_attached_file', true );

		if ( ! is_string( $relative_path ) || '' === $relative_path ) {
			return [];
		}

		// The full basename, extension included: ADR 0008 keys the derivative
		// on the source's whole identity, because two sources sharing a
		// directory and a stem but not an extension (hero.jpg / hero.png)
		// would otherwise resolve to the same derivative name here too.
		// The source's own basename, extension included, used verbatim -- the
		// spelling the writer put on disk. Not sanitize_file_name()'d: that
		// function is filterable, so it is neither stable over time nor unique
		// across inputs, and running it here would look for a name the writer
		// never wrote (and, where two sources sanitize alike, would find a
		// different upload's derivative). See ADR 0008.
		$name = basename( $relative_path );

		if ( ! self::safe_path_component( $name ) ) {
			return [];
		}

		// Mirrors (does not call — StarterBase and MigrateImageCacheCommand
		// stay decoupled) MigrateImageCacheCommand::guardSourceDir(), which
		// itself mirrors Resizer::sourcePathSegment(): a directory is only
		// used whole, component-by-component sanitized and never `.`/`..`.
		// The writer falls back to the flat root when its own guard rejects
		// a component, so collapsing to the flat root here — rather than
		// giving up — reaches the same file the writer actually created.
		$source_dir = $this->guarded_cached_derivative_source_dir( dirname( $relative_path ) );

		$files_to_delete = [];

		// Read the directory and compare, rather than handing the name to
		// glob() as a pattern. glob() has no way to quote a metacharacter, so
		// a source called `img[0-9].png` would otherwise delete `img5.avif`
		// and miss its own file. Sanitizing the name used to paper over that;
		// not building a pattern at all removes the hazard instead, and with
		// it the only reason the name had to be rewritten.
		$prefix = $name . '.';

		foreach ( glob( $cache_dir . '/*', GLOB_ONLYDIR ) ?: [] as $size_dir ) {
			$source_path = '' === $source_dir ? $size_dir : $size_dir . '/' . $source_dir;

			$entries = @scandir( $source_path );
			if ( false === $entries ) {
				continue;
			}

			foreach ( $entries as $entry ) {
				if ( '.' === $entry || '..' === $entry ) {
					continue;
				}

				// One derivative per output format: the source's whole name, a
				// dot, then a bare extension. The remainder after the prefix
				// must therefore carry no dot of its own -- a plain prefix test
				// would match `hero.png.old.avif`, which belongs to the
				// unrelated source `hero.png.old`, and delete another
				// attachment's derivative. That is the over-match the old
				// glob() had, in a different spelling.
				if ( 0 !== strpos( $entry, $prefix ) ) {
					continue;
				}

				$format = substr( $entry, strlen( $prefix ) );

				if ( '' === $format || false !== strpos( $format, '.' ) ) {
					continue;
				}

				$match = $source_path . '/' . $entry;

				// A stray directory (e.g. a leftover `.bak` folder) can carry
				// the same prefix; deleting it needs a recursive flag this loop
				// doesn't have, so skip it rather than hand it to delete().
				if ( is_file( $match ) ) {
					$files_to_delete[] = $match;
				}
			}
		}

		return $files_to_delete;
	}

	/**
	 * Whether a stored path component can be used verbatim.
	 *
	 * Mirrors `Resizer::safePathComponent()` (not reused — StarterBase and the
	 * Resizer stay decoupled). Refuses; never rewrites. The component is
	 * appended to a filesystem path, so the only question is whether it can
	 * leave that path. See ADR 0008 on why rewriting was removed.
	 *
	 * @param string $component One stored path component.
	 * @return bool
	 */
	private static function safe_path_component( $component ) {
		return is_string( $component )
			&& '' !== $component
			&& '.' !== $component
			&& '..' !== $component
			&& false === strpos( $component, '/' )
			&& false === strpos( $component, '\\' )
			&& false === strpos( $component, "\0" );
	}

	/**
	 * Per-component guard for a source-upload directory, mirroring
	 * `MigrateImageCacheCommand::guardSourceDir()` (itself a mirror of
	 * `Resizer::sourcePathSegment()`): a component is used exactly as
	 * stored, and refused only when it could leave the directory it is
	 * written into — empty, `.`, `..`, or carrying a separator or NUL.
	 * One failing component collapses the whole directory to the flat root
	 * rather than being silently dropped or repaired — dropping just that
	 * component would point the delete at a different directory than the one
	 * the upload is actually in.
	 *
	 * @param string $dir Relative directory, e.g. from `dirname( $relative_path )`.
	 * @return string The same directory, or '' (the flat root) when any component fails the guard.
	 */
	private function guarded_cached_derivative_source_dir( $dir ) {
		if ( '' === $dir || '.' === $dir ) {
			return '';
		}

		// No backslash normalization here, unlike Resizer::sourcePathSegment()
		// (which reads a URL): this reads dirname() of `_wp_attached_file`,
		// a database value WordPress always stores with forward slashes, so
		// a backslash cannot occur in this input domain.
		$parts = [];

		foreach ( explode( '/', $dir ) as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				return '';
			}

			if ( ! self::safe_path_component( $part ) ) {
				return '';
			}

			$parts[] = $part;
		}

		return implode( '/', $parts );
	}

	/**
	 * Whether an attachment other than this one still points at the same file.
	 *
	 * Compares `_wp_attached_file` because that is the value siblings share.
	 * `get_attached_file()` is filtered and absolute, so it is not comparable
	 * across rows.
	 *
	 * Fails closed. When the question cannot be answered the caller keeps the
	 * cached files: a stale derivative is overwritten by the next resize, while
	 * one deleted in error vanishes from a page that is still serving it.
	 *
	 * @param int $attachment_id The attachment being deleted.
	 * @return bool True when the file is shared, or when sharing cannot be determined.
	 */
	private function attached_file_is_shared( $attachment_id ) {
		global $wpdb;

		if ( ! $wpdb instanceof \wpdb ) {
			return true;
		}

		$relative_path = get_post_meta( (int) $attachment_id, '_wp_attached_file', true );

		// `get_attached_file()` already returned a path, so an empty meta value
		// means a filter supplied that path (offloaded media). Siblings are keyed
		// on the meta, so there is nothing left to compare them against.
		if ( ! is_string( $relative_path ) || '' === $relative_path ) {
			return true;
		}

		$shared = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE meta_key = '_wp_attached_file' AND meta_value = %s AND post_id != %d",
				$wpdb->postmeta,
				$relative_path,
				(int) $attachment_id
			)
		);

		// A failed query answers nothing, and it does not announce itself: on
		// error `get_var()` returns null, which casts to the same 0 a genuine
		// "no siblings" result gives. Reading it that way would delete on any
		// transient database error, so both signals are checked instead.
		if ( null === $shared || '' !== $wpdb->last_error ) {
			return true;
		}

		return (int) $shared > 0;
	}

	/**
	 * Other attachment rows whose `_wp_attached_file` equals this one's.
	 *
	 * WPML writes one row per language over one file, and syncs the attached
	 * file but not the metadata. A command that rewrites the file has to
	 * rewrite every row, or the translations keep describing the old one.
	 *
	 * @param int $attachment_id Attachment post ID.
	 * @return list<int>
	 */
	protected function attachments_sharing_file( $attachment_id ) {
		global $wpdb;

		$relative_path = get_post_meta( (int) $attachment_id, '_wp_attached_file', true );

		if ( ! $wpdb instanceof \wpdb || ! is_string( $relative_path ) || '' === $relative_path ) {
			return [];
		}

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM %i WHERE meta_key = '_wp_attached_file' AND meta_value = %s AND post_id != %d",
				$wpdb->postmeta,
				$relative_path,
				(int) $attachment_id
			)
		);

		return array_values( array_map( 'intval', (array) $ids ) );
	}

	/**
	 * Prevent uploading images when a file with the same basename but different extension already exists.
	 *
	 * Hooked to `wp_handle_upload_prefilter`.
	 *
	 * @param array $file The upload data array with 'name', 'type', 'tmp_name', 'error', 'size'.
	 * @return array Upload data, possibly with 'error' set if a duplicate basename is found.
	 */
	public function prevent_duplicate_filename_uploads( $file ) {
		// Only check for image files
		$image_extensions = [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'tiff', 'tif', 'svg' ];

		$filename = $file['name'];
		$file_info = pathinfo( $filename );
		$basename = $file_info['filename'];
		$current_extension = strtolower( $file_info['extension'] ?? '' );

		// Skip check if the uploaded file is not an image
		if ( ! in_array( $current_extension, $image_extensions, true ) ) {
			return $file;
		}

		$upload_dir = wp_upload_dir();
		$upload_path = $upload_dir['path'];

		// Check if upload directory exists and is readable
		if ( ! is_dir( $upload_path ) || ! is_readable( $upload_path ) ) {
			return $file;
		}

		$directory_iterator = new \FilesystemIterator( $upload_path, \FilesystemIterator::SKIP_DOTS );

		foreach ( $directory_iterator as $file_info_obj ) {

			$existing_filename = $file_info_obj->getFilename();
			$existing_file_info = pathinfo( $existing_filename );
			$existing_extension = strtolower( $existing_file_info['extension'] ?? '' );

			// Only check against existing image files
			if ( ! in_array( $existing_extension, $image_extensions, true ) ) {
				continue;
			}

			if ( isset( $existing_file_info['filename'] ) &&
				$existing_file_info['filename'] === $basename &&
				$existing_filename !== $filename ) {

				if ( $existing_extension !== $current_extension ) {
					$file['error'] = sprintf(
						__( 'An image with the name "%1$s" already exists with extension "%2$s". Please rename your file or delete the existing image first.', $this->theme_name ),
						$basename,
						$existing_extension
					);
					break; // Exit early after finding first conflict
				}
			}
		}

		return $file;
	}

	/**
	 * Keep ACFML's field-definition translation only where it can be seen.
	 *
	 * Four contexts are named rather than one `is_admin()` check, and each is
	 * needed. Gutenberg loads field groups over REST. ACF talks to admin-ajax
	 * from inside the editor. Migration and maintenance scripts run under
	 * WP-CLI. None of the three is `is_admin()`, so an `is_admin()`-only guard
	 * would switch the translation off in the editor — where the labels are the
	 * entire point.
	 *
	 * Everything the four do not name is treated as a plain front-end view and
	 * loses the translation. That is the policy, not an oversight — an earlier
	 * version of this comment claimed the opposite of what the code does, which
	 * a review caught.
	 *
	 * The fifth test is a detection rather than a context. A theme calling
	 * `acf_form()` renders labels, instructions and placeholders to a visitor,
	 * and that is exactly the shape this guard must not strip. `acf_form_head()`
	 * reaches `ACF_Assets::add_actions()`, which records itself, so the front
	 * end can be asked whether a form is being set up.
	 *
	 * It is asked with `acf_raw_setting()` and never with `acf_has_done()`. The
	 * latter **writes the flag it reads** — verified in ACF's `api-helpers.php`
	 * — so probing with it would make ACF's own `add_actions()` believe it had
	 * already run and skip registering the form's assets. The probe would break
	 * the case it exists to protect.
	 *
	 * A false positive here costs a slow request; a false negative shows a
	 * visitor an untranslated form. The probe is therefore read generously: any
	 * front-end request that has enqueued ACF's input assets keeps the
	 * translation, whether or not a form is finally printed.
	 *
	 * @param mixed $translate Whether ACFML would translate the entity.
	 * @return mixed False on a plain front-end view, the incoming value otherwise.
	 */
	public function acfml_should_translate_acf_entity( $translate ) {
		if ( is_admin()
			|| wp_doing_ajax()
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ( defined( 'WP_CLI' ) && WP_CLI )
		) {
			return $translate;
		}

		if ( $this->acf_front_end_form_in_play() ) {
			return $translate;
		}

		return false;
	}

	/**
	 * Whether ACF is setting up a form on this front-end request.
	 *
	 * True once `acf_form_head()` has run, because it reaches
	 * `acf_enqueue_scripts()` and thence `ACF_Assets::add_actions()`, which
	 * records `has_done_ACF_Assets::add_actions` in ACF's settings.
	 *
	 * Read-only by construction: `acf_raw_setting()` is the getter
	 * `acf_has_done()` itself calls before it writes.
	 *
	 * @return bool
	 */
	protected function acf_front_end_form_in_play(): bool {
		if ( ! function_exists( 'acf_raw_setting' ) ) {
			return false;
		}

		return (bool) acf_raw_setting( 'has_done_ACF_Assets::add_actions' );
	}

	/**
	 * Override site icon URL with the theme's custom favicon.
	 *
	 * Hooked to `get_site_icon_url` only when the favicon file exists on disk
	 * (gating happens in the constructor). When the file is missing the filter
	 * is not registered at all, so WordPress falls back to its default site icon.
	 *
	 * @param string $url     Default site icon URL.
	 * @param int    $size    Requested icon size in pixels.
	 * @param int    $blog_id Blog ID for multisite.
	 * @return string Favicon URL from theme's static directory.
	 */
	public function get_site_icon_url( $url, $size, $blog_id ) {
		if ( $this->site_icon_tags ) {
			// An uploaded Site Icon is the editor's explicit choice — but only
			// while it still resolves. A site_icon option pointing at a deleted
			// attachment leaves core with an empty URL, and deferring to that
			// would suppress a perfectly good theme set over a dangling ID.
			if ( get_option( 'site_icon' ) && '' !== (string) $url ) {
				return $url;
			}

			return $this->favicon_gate_url();
		}

		return get_template_directory_uri() . '/static/' . $this->favicon_path;
	}

	/**
	 * URL answered to every requested size, only to make has_site_icon() true —
	 * site_icon_meta_tags() writes the real markup at the real sizes.
	 *
	 * Restricted to the image slots. A manifest-only theme must not answer here:
	 * get_site_icon_url() is public API that other code reads for a real picture
	 * (an SEO plugin's schema logo, for one), and handing it a .webmanifest would
	 * be worse than admitting there is no site icon.
	 */
	private function favicon_gate_url(): string {
		return $this->favicon_url( $this->favicon_image_file() );
	}

	/**
	 * The discovered filename of the first real image, or '' when the theme
	 * ships only a manifest. Kept separate from favicon_gate_url() so hook
	 * registration can ask the question without building a URL.
	 */
	private function favicon_image_file(): string {
		$found = $this->discover_favicons();

		foreach ( array( 'svg', 'png', 'ico', 'apple' ) as $slot ) {
			if ( isset( $found[ $slot ] ) ) {
				return $found[ $slot ];
			}
		}

		return '';
	}

	/**
	 * Directory, relative to the theme's static/ dir, probed for favicon files.
	 */
	private const FAVICON_DIR = 'images/touch/';

	/**
	 * Filenames probed per slot, first hit wins. Deliberately a convention and
	 * not a configurable path list: the truth is already on disk, and the two
	 * RealFaviconGenerator output generations in circulation (modern
	 * favicon.svg + favicon-96x96.png, and the 2017-era 16/32 set) differ only
	 * in which of these files they ship.
	 *
	 * safari-pinned-tab.svg is knowingly left out. Its mask-icon tag needs an
	 * author-chosen tint colour that cannot be inferred from the file, and a
	 * guessed colour renders worse than no pinned-tab icon.
	 */
	private const FAVICON_CANDIDATES = array(
		'svg'      => array( 'favicon.svg' ),
		'png'      => array( 'favicon-96x96.png', 'favicon-32x32.png', 'favicon-16x16.png' ),
		'ico'      => array( 'favicon.ico' ),
		'apple'    => array( 'apple-touch-icon.png' ),
		'manifest' => array( 'site.webmanifest', 'manifest.json' ),
	);

	/** @var array<string,string>|null Memoized result of discover_favicons(). */
	private ?array $favicons = null;

	/**
	 * Find which favicon files the theme actually ships.
	 *
	 * @return array<string,string> Slot => filename, for slots with a file on disk.
	 */
	private function discover_favicons(): array {
		if ( null !== $this->favicons ) {
			return $this->favicons;
		}

		$dir   = get_template_directory() . '/static/' . self::FAVICON_DIR;
		$found = array();

		foreach ( self::FAVICON_CANDIDATES as $slot => $candidates ) {
			foreach ( $candidates as $filename ) {
				if ( is_file( $dir . $filename ) ) {
					$found[ $slot ] = $filename;
					break;
				}
			}
		}

		$this->favicons = $found;

		return $found;
	}

	/**
	 * Whether the uploaded Site Icon is real, not just a nonzero option.
	 *
	 * A site_icon left pointing at a deleted attachment is truthy and resolves
	 * to nothing. Reading the attachment directly rather than calling
	 * get_site_icon_url() keeps this out of the filter this class registers on
	 * that very function.
	 */
	private function uploaded_site_icon_resolves(): bool {
		$site_icon = (int) get_option( 'site_icon' );

		if ( $site_icon <= 0 ) {
			return false;
		}

		return '' !== (string) wp_get_attachment_url( $site_icon );
	}

	private function favicon_url( string $filename ): string {
		if ( '' === $filename ) {
			return '';
		}

		return get_template_directory_uri() . '/static/' . self::FAVICON_DIR . $filename;
	}

	/**
	 * Replace the site-icon tags WordPress builds with the set the theme ships.
	 *
	 * Core asks get_site_icon_url() for 32, 192, 180 and 270 px and gets the
	 * same URL four times, so it emits an SVG as apple-touch-icon — which iOS
	 * cannot read — plus an msapplication-TileImage for a Windows 8 tile. This
	 * writes the files that exist instead, at the sizes they really are.
	 *
	 * Hooked to `site_icon_meta_tags` only when $site_icon_tags is on.
	 *
	 * @param string[] $meta_tags Tags core assembled.
	 * @return string[]
	 */
	public function site_icon_meta_tags( $meta_tags ) {
		if ( $this->uploaded_site_icon_resolves() ) {
			return $meta_tags;
		}

		$found = $this->discover_favicons();

		if ( array() === $found ) {
			return $meta_tags;
		}

		$tags = array();

		if ( isset( $found['svg'] ) ) {
			$tags[] = sprintf(
				'<link rel="icon" type="image/svg+xml" href="%s" />',
				esc_url( $this->favicon_url( $found['svg'] ) )
			);
		}

		if ( isset( $found['png'] ) ) {
			$sizes  = $this->favicon_sizes( $found['png'] );
			$tags[] = sprintf(
				'<link rel="icon" type="image/png"%s href="%s" />',
				'' === $sizes ? '' : sprintf( ' sizes="%s"', esc_attr( $sizes ) ),
				esc_url( $this->favicon_url( $found['png'] ) )
			);
		}

		if ( isset( $found['ico'] ) ) {
			$tags[] = sprintf(
				'<link rel="shortcut icon" href="%s" />',
				esc_url( $this->favicon_url( $found['ico'] ) )
			);
		}

		if ( isset( $found['apple'] ) ) {
			$tags[] = sprintf(
				'<link rel="apple-touch-icon" sizes="180x180" href="%s" />',
				esc_url( $this->favicon_url( $found['apple'] ) )
			);
		}

		if ( isset( $found['manifest'] ) ) {
			$tags[] = sprintf(
				'<link rel="manifest" href="%s" />',
				esc_url( $this->favicon_url( $found['manifest'] ) )
			);

			$manifest = $this->read_manifest( $found['manifest'] );

			if ( isset( $manifest['theme_color'] ) && is_string( $manifest['theme_color'] ) ) {
				$tags[] = sprintf(
					'<meta name="theme-color" content="%s" />',
					esc_attr( $manifest['theme_color'] )
				);
			}

			$title = $manifest['short_name'] ?? $manifest['name'] ?? null;

			if ( is_string( $title ) && '' !== $title ) {
				$tags[] = sprintf(
					'<meta name="apple-mobile-web-app-title" content="%s" />',
					esc_attr( $title )
				);
			}
		}

		return $tags;
	}

	/**
	 * Read the pixel dimensions a favicon filename encodes (favicon-96x96.png).
	 *
	 * Filename-derived on purpose — getimagesize() would open the file on every
	 * request to learn what the name already states.
	 */
	private function favicon_sizes( string $filename ): string {
		if ( 1 === preg_match( '/-(\d+x\d+)\./', $filename, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	/**
	 * @return array<string,mixed>
	 */
	private function read_manifest( string $filename ): array {
		$path = get_template_directory() . '/static/' . self::FAVICON_DIR . $filename;

		if ( ! is_readable( $path ) ) {
			return array();
		}

		$raw = file_get_contents( $path );

		if ( false === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? $decoded : array();
	}

	// =========================================================================
	// Security & Cleanup (consolidated from portadesign.php plugin)
	// =========================================================================

	/**
	 * Remove unnecessary meta tags and links from wp_head (feeds, RSD, generator, etc.).
	 *
	 * Hooked to `init`.
	 *
	 * @return void
	 */
	public function cleanup_wp_head() {
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'index_rel_link' );
		remove_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 );
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'parent_post_rel_link', 10 );
		remove_action( 'wp_head', 'start_post_rel_link', 10 );
	}

	/**
	 * Remove X-Pingback HTTP header from responses.
	 *
	 * Hooked to `wp_headers`.
	 *
	 * @param array $headers HTTP response headers.
	 * @return array Headers with X-Pingback removed.
	 */
	public function remove_x_pingback_header( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Remove WordPress emoji scripts, styles, and mail/feed filters.
	 *
	 * Hooked to `init`.
	 *
	 * @return void
	 */
	public function disable_emojis() {
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		add_filter( 'emoji_svg_url', '__return_false' );
	}

	/**
	 * Disable all RSS/RDF/Atom feeds by returning 404 and removing feed links.
	 *
	 * Hooked to `init`.
	 *
	 * @return void
	 */
	public function disable_feeds() {
		$disable_feed = function () {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		};

		add_action( 'do_feed', $disable_feed, -1 );
		add_action( 'do_feed_rdf', $disable_feed, -1 );
		add_action( 'do_feed_rss', $disable_feed, -1 );
		add_action( 'do_feed_rss2', $disable_feed, -1 );
		add_action( 'do_feed_atom', $disable_feed, -1 );
		add_action( 'do_feed_rss2_comments', $disable_feed, -1 );
		add_action( 'do_feed_atom_comments', $disable_feed, -1 );
		add_action( 'feed_links_show_posts_feed', '__return_false', -1 );
		add_action( 'feed_links_show_comments_feed', '__return_false', -1 );
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
	}

	/**
	 * Remove comment and trackback support from all registered post types and unregister comment widgets.
	 *
	 * Hooked to `init`.
	 *
	 * @return void
	 */
	public function disable_comments() {
		foreach ( get_post_types() as $post_type ) {
			if ( post_type_supports( $post_type, 'comments' ) ) {
				remove_post_type_support( $post_type, 'comments' );
			}
			if ( post_type_supports( $post_type, 'trackbacks' ) ) {
				remove_post_type_support( $post_type, 'trackbacks' );
			}
		}

		unregister_widget( 'WP_Widget_Recent_Comments' );
	}

	/**
	 * Remove comment-related admin menu and submenu pages.
	 *
	 * Hooked to `admin_menu`.
	 *
	 * @return void
	 */
	public function disable_comments_admin_menu() {
		remove_menu_page( 'edit-comments.php' );
		remove_submenu_page( 'options-general.php', 'options-discussion.php' );
	}

	/**
	 * Redirect from comment-related admin pages to the dashboard.
	 *
	 * Hooked to `load-edit-comments.php` and `load-options-discussion.php`.
	 *
	 * @return void
	 */
	public function disable_comments_admin_redirect() {
		wp_safe_redirect( admin_url() );
		exit;
	}

	/**
	 * Dequeue the comment-reply script on the frontend.
	 *
	 * Hooked to `wp_enqueue_scripts`.
	 *
	 * @return void
	 */
	public function disable_comments_dequeue_scripts() {
		wp_dequeue_script( 'comment-reply' );
	}

	/**
	 * Short-circuit `/wp/v2/comments` requests for standard public comment types.
	 *
	 * Hooked to `rest_pre_dispatch`. Returning a `WP_Error` with `status=404`
	 * mimics the previous "route stripped" behavior for the calls this flag
	 * exists to block (anonymous comment reads, authenticated standard
	 * comment writes), without breaking non-standard `comment_type` values:
	 *
	 * - **WordPress 6.9+ editor notes** (`type=note`, stored with
	 *   `_wp_note_status` meta) — block-editor sidebar feature; stripping
	 *   the route silently broke the notes panel.
	 * - **Plugin-specific types** — WooCommerce `order_note`/`review`,
	 *   editorial workflow `editorial-comment`, etc.
	 *
	 * The `disable_comments` flag is about removing the public spam
	 * surface, not locking down every internal use of the comments table.
	 *
	 * @param mixed            $result  Existing dispatch result (null when no other filter has short-circuited).
	 * @param \WP_REST_Server  $server  REST server instance.
	 * @param \WP_REST_Request $request Current REST request.
	 * @return mixed
	 */
	public function disable_comments_rest_pre_dispatch( $result, $server, $request ) {
		if ( null !== $result ) {
			return $result;
		}
		$route = $request->get_route();
		// Only the collection route is the public spam surface. Single-item
		// routes (`/wp/v2/comments/<id>`, `/wp/v2/comments/<id>/<sub>`) are
		// id-scoped operations — read/update/delete of an already-existing
		// comment by id, often without a `type` query param at all (e.g.
		// WP 6.9 editor deleting a note by id). Filtering by `starts_with`
		// would 404 those unconditionally and break non-standard types we
		// already pass through on the collection route.
		if ( ! is_string( $route ) || $route !== '/wp/v2/comments' ) {
			return $result;
		}
		$type = $request->get_param( 'type' );
		if ( is_string( $type ) && $type !== '' && ! in_array( $type, array( 'comment', 'pingback', 'trackback' ), true ) ) {
			return $result;
		}
		return new \WP_Error(
			'rest_no_route',
			__( 'No route was found matching the URL and request method.', $this->theme_name ),
			array( 'status' => 404 )
		);
	}

	/**
	 * Remove comment and pingback methods from the XML-RPC method list.
	 *
	 * No-op when `$disable_xmlrpc` is true because XML-RPC is rejected before this filter runs.
	 *
	 * Hooked to `xmlrpc_methods`.
	 *
	 * @param array<string, mixed> $methods Registered XML-RPC method handlers.
	 * @return array<string, mixed> Methods with comment and pingback entries removed.
	 */
	public function disable_comments_xmlrpc_methods( array $methods ): array {
		$blocked = array(
			'wp.getCommentCount',
			'wp.getComment',
			'wp.getComments',
			'wp.newComment',
			'wp.editComment',
			'wp.deleteComment',
			'wp.getCommentStatusList',
			'pingback.ping',
			'pingback.extensions.getPingbacks',
		);
		foreach ( $blocked as $method ) {
			unset( $methods[ $method ] );
		}
		return $methods;
	}

	/**
	 * Remove `comments` and `trackbacks` support from a single post type as it registers.
	 *
	 * Hooked to `registered_post_type` so post types registered after the `init` sweep
	 * (or on later actions such as `widgets_init`) are also covered.
	 *
	 * @param string $post_type Post type slug.
	 * @return void
	 */
	public function disable_comments_for_post_type( string $post_type ): void {
		if ( post_type_supports( $post_type, 'comments' ) ) {
			remove_post_type_support( $post_type, 'comments' );
		}
		if ( post_type_supports( $post_type, 'trackbacks' ) ) {
			remove_post_type_support( $post_type, 'trackbacks' );
		}
	}

	/**
	 * Reject REST insertion of standard public comments (`comment`/`pingback`/`trackback`)
	 * with a `403`, even if the `/wp/v2/comments` route gets re-registered.
	 *
	 * Hooked to `rest_pre_insert_comment`. Non-standard `comment_type` values
	 * (WP 6.9+ editor `note`, WooCommerce `order_note`/`review`, editorial
	 * workflow `editorial-comment`, etc.) are passed through untouched —
	 * this flag exists to remove the public spam surface, not lock down
	 * internal uses of the comments table.
	 *
	 * @param mixed $prepared_comment Comment prepared for insertion (array, object, WP_Error, or null).
	 * @return mixed `WP_Error` for blocked standard comments; the original `$prepared_comment` otherwise.
	 */
	public function disable_comments_rest_insertion( $prepared_comment ) {
		// Preserve prior short-circuit results — if another filter already
		// returned a `WP_Error` (anti-spam, custom validation, …) or `null`,
		// don't overwrite it with our generic `rest_comment_closed` and mask
		// the real failure reason.
		if ( null === $prepared_comment || $prepared_comment instanceof \WP_Error ) {
			return $prepared_comment;
		}
		$comment_type = '';
		if ( is_array( $prepared_comment ) && isset( $prepared_comment['comment_type'] ) ) {
			$comment_type = (string) $prepared_comment['comment_type'];
		} elseif ( is_object( $prepared_comment ) && isset( $prepared_comment->comment_type ) ) {
			$comment_type = (string) $prepared_comment->comment_type;
		}
		if ( $comment_type !== '' && ! in_array( $comment_type, array( 'comment', 'pingback', 'trackback' ), true ) ) {
			return $prepared_comment;
		}
		return new \WP_Error(
			'rest_comment_closed',
			__( 'Comments are closed.', $this->theme_name ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Disable frontend search by converting search queries to 404.
	 *
	 * Hooked to `parse_query`.
	 *
	 * @param \WP_Query $query The current query object.
	 * @return void
	 */
	public function disable_search( $query ) {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_search ) {
			return;
		}

		if ( $this->disable_search_use_set_404 ) {
			// Core's own API resets every conditional first and fires the
			// `set_404` action. `$query->query['s']` is blanked by hand because
			// `pre_get_posts` runs next and some plugins read the raw request
			// args there; core's set_404() does not touch them.
			$query->set( 's', '' );
			$query->query['s'] = '';
			$query->set_404();
		} else {
			$query->is_search       = false;
			$query->query_vars['s'] = false;
			$query->query['s']      = false;
			$query->is_404          = true;
		}

		if ( $this->disable_search_empty_query ) {
			// parse_query runs before get_posts(). Clearing `s` leaves the
			// query unconstrained, so give it a condition no row can meet.
			// posts_per_page => 0 is inconsistent across versions, and a
			// posts_pre_query short-circuit is harder to follow from here.
			$query->query_vars['post__in'] = array( 0 );
		}

		// Core's WP::handle_404() bails on is_404() before it ever calls
		// status_header(), so without this the response stays HTTP 200.
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Remove default dashboard widgets (activity, plugins, drafts, comments, etc.).
	 *
	 * Hooked to `wp_dashboard_setup`.
	 *
	 * @return void
	 */
	public function cleanup_dashboard_widgets() {
		global $wp_meta_boxes;

		unset( $wp_meta_boxes['dashboard']['normal']['core']['dashboard_activity'] );
		unset( $wp_meta_boxes['dashboard']['normal']['core']['dashboard_incoming_links'] );
		unset( $wp_meta_boxes['dashboard']['normal']['core']['dashboard_right_now'] );
		unset( $wp_meta_boxes['dashboard']['normal']['core']['dashboard_plugins'] );
		unset( $wp_meta_boxes['dashboard']['normal']['core']['dashboard_recent_drafts'] );
		unset( $wp_meta_boxes['dashboard']['normal']['core']['dashboard_recent_comments'] );
		unset( $wp_meta_boxes['dashboard']['side']['core']['dashboard_primary'] );
		unset( $wp_meta_boxes['dashboard']['side']['core']['dashboard_secondary'] );
		unset( $wp_meta_boxes['dashboard']['side']['core']['dashboard_quick_press'] );
		unset( $wp_meta_boxes['dashboard']['side']['high']['loginlockdown_dashboard_widget'] );
	}

	/**
	 * Remove dashboard page from admin menu for non-administrators.
	 *
	 * Hooked to `admin_menu`.
	 *
	 * @return void
	 */
	public function cleanup_dashboard_menu() {
		if ( ! current_user_can( 'administrator' ) ) {
			remove_menu_page( 'index.php' );
		}
	}

	/**
	 * Remove 'updates' and 'comments' nodes from the admin toolbar.
	 *
	 * Hooked to `admin_bar_menu`.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar instance.
	 * @return void
	 */
	public function cleanup_admin_bar_items( $wp_admin_bar ) {
		$wp_admin_bar->remove_node( 'updates' );
		$wp_admin_bar->remove_node( 'comments' );
	}

	/**
	 * Hide unnecessary admin pages for non-admins, grant editor theme_options cap.
	 *
	 * Removes comments, discussion, tools, themes, widgets, and customize pages as appropriate.
	 * Hooked to `admin_menu`.
	 *
	 * @return void
	 */
	public function editor_admin_menu() {
		remove_menu_page( 'edit-comments.php' );
		remove_submenu_page( 'options-general.php', 'options-discussion.php' );

		if ( ! current_user_can( 'administrator' ) ) {
			remove_menu_page( 'tools.php' );
			remove_menu_page( 'activity_log_page' );
		}
		if ( current_user_can( 'editor' ) ) {
			if ( ! current_user_can( 'edit_theme_options' ) ) {
				$role_object = get_role( 'editor' );
				$role_object->add_cap( 'edit_theme_options' );
			}
			remove_submenu_page( 'themes.php', 'themes.php' );
			remove_submenu_page( 'themes.php', 'widgets.php' );
			remove_submenu_page( 'themes.php', 'customize.php' );
			global $submenu;
			unset( $submenu['themes.php'][6] );
		}
	}

	/**
	 * Allow editors and administrators to manage privacy page settings.
	 *
	 * Removes the manage_options requirement for manage_privacy_options capability.
	 * Hooked to `map_meta_cap`.
	 *
	 * @see https://wordpress.stackexchange.com/questions/318666/how-to-allow-editor-to-edit-privacy-page-settings-only
	 *
	 * @param string[] $caps    Required primitive capabilities for the requested capability.
	 * @param string   $cap     The capability being checked.
	 * @param int      $user_id The user ID being checked.
	 * @param array    $args    Additional arguments passed to the capability check.
	 * @return string[] Modified required capabilities.
	 */
	public function editor_privacy_page_cap( $caps, $cap, $user_id, $args ) {
		if ( ! is_user_logged_in() ) {
			return $caps;
		}

		$user_meta = get_userdata( $user_id );
		if ( $user_meta && array_intersect( [ 'editor', 'administrator' ], $user_meta->roles ) ) {
			if ( 'manage_privacy_options' === $cap ) {
				$manage_name = is_multisite() ? 'manage_network' : 'manage_options';
				$caps = array_diff( $caps, [ $manage_name ] );
			}
		}
		return $caps;
	}

	/**
	 * Redirect non-administrator users to the configured URL after login.
	 *
	 * Hooked to `login_redirect`.
	 *
	 * @param string   $redirect_to             Default redirect URL.
	 * @param string   $requested_redirect_to   Requested redirect URL from login form.
	 * @param \WP_User|\WP_Error $user          The authenticated user or error.
	 * @return string Redirect URL.
	 */
	public function editor_login_redirect( $redirect_to, $requested_redirect_to, $user ) {
		if ( $user instanceof \WP_User && ! in_array( 'administrator', $user->roles, true ) ) {
			return admin_url( $this->editor_login_redirect_url );
		}
		return $redirect_to;
	}

	/**
	 * Allow editors with 'translate' capability to translate content in WPML.
	 *
	 * Hooked to `wpml_user_can_translate`.
	 *
	 * @param bool     $user_can_translate Whether the user can translate.
	 * @param \WP_User $user               The user being checked.
	 * @return bool True if user is an editor with translate cap, otherwise original value.
	 */
	public function editor_wpml_translate( $user_can_translate, $user ) {
		if ( in_array( 'editor', (array) $user->roles, true ) && current_user_can( 'translate' ) ) {
			return true;
		}
		return $user_can_translate;
	}

	/**
	 * Remove links pointing to the site's own URL from pingback list.
	 *
	 * Hooked to `pre_ping`.
	 *
	 * @param string[] $links Pingback URLs (passed by reference).
	 * @return void
	 */
	public function disable_self_pingbacks( &$links ) {
		$home_url = home_url();
		foreach ( $links as $key => $link ) {
			if ( strpos( $link, $home_url ) === 0 ) {
				unset( $links[ $key ] );
			}
		}
	}

	/**
	 * Block unauthenticated access to the REST API /wp/v2/users endpoint.
	 *
	 * Hooked to `rest_authentication_errors`.
	 *
	 * @param \WP_Error|null|true $result Existing authentication result.
	 * @return \WP_Error|null|true WP_Error with 401 status for unauthenticated user requests, otherwise passthrough.
	 */
	public function restrict_rest_users_endpoint( $result ) {
		if ( $result !== null ) {
			return $result;
		}

		$rest_route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';
		if ( preg_match( '#^/wp/v2/users#', $rest_route ) && ! is_user_logged_in() ) {
			return new \WP_Error(
				'rest_cannot_access',
				__( 'Only authenticated users can access the User endpoint.', $this->theme_name ),
				[ 'status' => 401 ]
			);
		}

		return $result;
	}

	/**
	 * Force a 404 when the request uses `?author=N` numeric enumeration.
	 *
	 * WordPress canonically redirects `/?author=1` to `/author/{username}/`, which
	 * exposes the login slug. Setting 404 on `template_redirect` priority 9 runs
	 * before `redirect_canonical` (priority 10) and short-circuits the disclosure.
	 * Path-based `/author/{slug}/` archives are intentionally untouched so themes
	 * that legitimately surface author pages keep working.
	 *
	 * Hooked to `template_redirect`.
	 *
	 * @return void
	 */
	public function block_author_enumeration() {
		if ( is_admin() ) {
			return;
		}

		$raw_author = isset( $_GET['author'] ) ? wp_unslash( $_GET['author'] ) : null;
		if ( ! is_string( $raw_author ) ) {
			return;
		}
		$author = trim( $raw_author );
		if ( $author === '' || ! ctype_digit( $author ) ) {
			return;
		}

		global $wp_query;
		if ( $wp_query instanceof \WP_Query ) {
			$wp_query->set_404();
		}
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Take the SEO plugin's BreadcrumbList away, so the theme's is the only one.
	 *
	 * This method decides nothing beyond the flag. Which plugin is running,
	 * whether its own breadcrumb switch is on, and how to read it all live in
	 * {@see \Parisek\TimberKit\Seo\BreadcrumbSchema} — naming a plugin here
	 * would put its symbols outside `src/Seo/`, and an architecture test
	 * enforces that boundary.
	 *
	 * @return void
	 */
	private function registerBreadcrumbSchemaSuppression(): void {
		if ( ! $this->seo_suppress_plugin_breadcrumb ) {
			return;
		}

		// Deferred, and the resolution lives in Seo\BreadcrumbSchema: reading a
		// plugin's options from here would name an SEO plugin outside src/Seo/,
		// which SeoBoundaryTest forbids, and would read them earlier than they
		// are reliably available. Priority 1 on template_redirect still lands
		// well before wp_head prints the schema.
		add_action( 'template_redirect', array( BreadcrumbSchema::class, 'boot' ), 1 );
	}

	/**
	 * Force a 404 on `/author/{nicename}/` archives.
	 *
	 * `block_author_enumeration()` stops `/?author=1` before core can redirect it
	 * to `/author/{username}/`, on the grounds that the redirect exposes the login
	 * slug. This closes the page that redirect points at. Blocking the redirect
	 * while its target still answers is half a guard, and the target is the half
	 * a crawler finds on its own.
	 *
	 * A core user archive is also a page nobody in this stack designs. Article
	 * authors are modelled as a post type or a taxonomy on every project here, so
	 * the WordPress user is whoever happened to publish — and the archive lists
	 * posts grouped by an account name, under a URL built from a login slug.
	 *
	 * **404 on `template_redirect`, not removed rewrite rules.** Dropping the rules
	 * would be cleaner in principle and worse in practice: they are cached in the
	 * database, so the flag would appear to do nothing until somebody ran
	 * `wp rewrite flush`. This takes effect the moment the flag is read.
	 *
	 * Hooked to `template_redirect` at priority 9.
	 *
	 * @return void
	 */
	public function disable_author_archives() {
		if ( is_admin() || ! is_author() ) {
			return;
		}

		global $wp_query;
		if ( $wp_query instanceof \WP_Query ) {
			// set_404() clears every is_* flag through init_query_flags() before
			// setting is_404, so is_author is false afterwards and a theme that
			// routes on it cannot render over the 404. Clearing it by hand first
			// reads as though that were not true.
			$wp_query->set_404();
		}
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Remove the core "users" sitemap provider (`/wp-sitemap-users-1.xml`).
	 *
	 * WordPress 5.5+ exposes author slugs/usernames through that sitemap
	 * regardless of `?author=N` blocking, so it's a third username-enumeration
	 * vector alongside REST (`restrict_rest_users`) and `?author=`
	 * (`block_author_enumeration`). Returning false for the `users` provider
	 * drops it; every other provider (`posts`, `taxonomies`, custom) passes
	 * through untouched.
	 *
	 * Hooked to `wp_sitemaps_add_provider`.
	 *
	 * @param mixed  $provider The sitemap provider (or an already-filtered value).
	 * @param string $name     The provider name (post-types, taxonomies, users).
	 * @return mixed False to drop the users provider, otherwise $provider unchanged.
	 */
	public function disable_author_sitemap_provider( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * Emit a baseline set of security response headers.
	 *
	 * Merges a hardened default set over WordPress's outgoing header array, then
	 * applies `$security_headers_config` on top so projects can override, extend,
	 * or — by mapping a header to `null` — drop individual headers. HSTS is added
	 * only when the request is genuinely over TLS (see `request_is_https()`), so
	 * it still fires behind a TLS-terminating proxy — where the canonical
	 * `.htaccess` `env=HTTPS` gate silently fails — and never half-applies on
	 * plain HTTP.
	 *
	 * Hooked to `wp_headers` (the same lifecycle point as the X-Pingback
	 * removal), so the headers ride out with the main front-end response and the
	 * set stays a filterable/testable array rather than raw `header()` calls.
	 *
	 * @param array<string,string> $headers Outgoing headers WordPress will send.
	 * @return array<string,string> Headers with the security set merged in.
	 */
	public function security_headers( $headers ) {
		$defaults = array(
			'X-Frame-Options'         => 'SAMEORIGIN',
			'X-Content-Type-Options'  => 'nosniff',
			'Referrer-Policy'         => 'strict-origin-when-cross-origin',
			'Content-Security-Policy' => 'upgrade-insecure-requests',
			'Permissions-Policy'      => 'geolocation=(), microphone=(), camera=()',
			'X-XSS-Protection'        => '0',
		);

		if ( $this->request_is_https() ) {
			// `preload` is always included — this package targets an HTTPS-only fleet. It
			// advertises the domain (and every subdomain) for browsers' built-in HSTS
			// preload list (separate submission at https://hstspreload.org). On the rare
			// project that can't commit every subdomain to HTTPS, override the value via
			// $security_headers_config['Strict-Transport-Security'].
			$defaults['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains; preload';
		}

		$merged = array_merge( $headers, $defaults, $this->security_headers_config );

		// A null in $security_headers_config means "drop this header" — array_merge
		// can only override/extend, so the unset is applied here, after the merge.
		return array_filter( $merged, static fn ( $value ) => null !== $value );
	}

	/**
	 * Whether the current request reached the site over TLS.
	 *
	 * Trusts `is_ssl()` first, then falls back to the `X-Forwarded-Proto` hint a
	 * TLS-terminating reverse proxy sets (Cloudways Nginx+Apache, Cloudflare, …),
	 * where `is_ssl()` reports false because PHP only sees the upstream
	 * plain-HTTP hop. This is the gate that keeps HSTS from silently vanishing
	 * behind such proxies.
	 *
	 * @return bool
	 */
	private function request_is_https(): bool {
		if ( is_ssl() ) {
			return true;
		}

		if ( ! isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) {
			return false;
		}

		// A multi-hop chain ("https, http") lists the client-facing protocol first.
		$forwarded     = (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] );
		$client_proto  = strtolower( trim( explode( ',', $forwarded )[0] ) );

		return 'https' === $client_proto;
	}

	// =========================================================================
	// Performance (replaces the standalone Speculation Rules plugin)
	// =========================================================================

	/**
	 * Filter callback for `wp_speculation_rules_configuration` (WordPress 6.8+).
	 *
	 * Returns the configured mode/eagerness array, or `null` when the configured
	 * authentication gate is `logged_out` and the current request belongs to an
	 * authenticated user — matching the behaviour of the standalone Speculation
	 * Rules plugin. Returning `null` is a load-bearing short-circuit, not a
	 * fall-through to WP core defaults: `wp_get_speculation_rules_configuration()`
	 * exits at `if (null === $config) return null;` *before* the auto→prefetch
	 * coercion runs, so no `<script type="speculationrules">` is emitted for that
	 * request. This is the safe outcome for logged-in sessions where prerender
	 * would otherwise pollute analytics, double-fire GTM events, or interfere
	 * with stateful previews.
	 *
	 * @param array<string, string>|null $config Current filter value as documented by WP core's
	 *                                           `wp_speculation_rules_configuration` filter. Other
	 *                                           filter callbacks may legitimately pass through unrelated
	 *                                           shapes, so the method defensively guards with
	 *                                           `is_array()` before reading keys.
	 * @return array{mode: 'prefetch'|'prerender', eagerness: 'conservative'|'moderate'|'eager'}|null
	 */
	public function configure_speculation_rules( $config ): ?array {
		if ( null === $this->speculation_rules ) {
			return is_array( $config ) ? $config : null;
		}

		$resolved = array_merge( self::SPECULATION_RULES_DEFAULTS, $this->speculation_rules );

		if ( 'logged_out' === $resolved['authentication'] && is_user_logged_in() ) {
			return null;
		}

		return array(
			'mode'      => $resolved['mode'],
			'eagerness' => $resolved['eagerness'],
		);
	}

	/**
	 * Site Health test callback. Returns a `good` result when the standalone
	 * plugin is inactive, or a `recommended` result with a link to manage the
	 * plugin when both code paths are running.
	 *
	 * @return array<string, mixed>
	 */
	public function site_health_test_speculation_rules(): array {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active( 'speculation-rules/load.php' ) ) {
			return array(
				'label'       => __( 'Speculation Rules is handled by the theme', 'timber-kit' ),
				'status'      => 'good',
				'badge'       => array(
					'label' => __( 'Performance', 'timber-kit' ),
					'color' => 'blue',
				),
				'description' => '<p>' . esc_html__( 'The standalone Speculation Rules plugin is not active. parisek/timber-kit configures equivalent prerender/moderate behaviour for logged-out visitors directly.', 'timber-kit' ) . '</p>',
				'test'        => 'timber_kit_speculation_rules_redundant',
			);
		}

		return array(
			'label'       => __( 'Speculation Rules plugin is redundant', 'timber-kit' ),
			'status'      => 'recommended',
			'badge'       => array(
				'label' => __( 'Performance', 'timber-kit' ),
				'color' => 'orange',
			),
			'description' => '<p>' . esc_html__( 'parisek/timber-kit already configures Speculation Rules. Running the standalone plugin alongside duplicates the wp_speculation_rules_configuration filter and may cause settings to drift between the two sources. Deactivate and delete the plugin to keep a single source of truth.', 'timber-kit' ) . '</p>',
			'actions'     => sprintf(
				'<p><a href="%s">%s</a></p>',
				esc_url( admin_url( 'plugins.php?s=speculation-rules' ) ),
				esc_html__( 'Manage plugin', 'timber-kit' )
			),
			'test'        => 'timber_kit_speculation_rules_redundant',
		);
	}

	/**
	 * Site Health test callback. `good` when the resizer backend decodes every
	 * uploadable image format; `recommended` (with the specific gaps + remedy)
	 * when a format WordPress lets editors upload can't be resized — those uploads
	 * silently fall back to the full-size original instead of being optimized.
	 *
	 * @return array<string, mixed>
	 */
	public function site_health_test_resizer_formats(): array {
		$gaps = $this->resizer_format_gaps();

		if ( empty( $gaps ) ) {
			return array(
				'label'       => __( 'The image resizer can decode every uploadable format', 'timber-kit' ),
				'status'      => 'good',
				'badge'       => array(
					'label' => __( 'Performance', 'timber-kit' ),
					'color' => 'blue',
				),
				'description' => '<p>' . esc_html__( 'Every image format WordPress accepts as an upload can be decoded by the active image backend, so uploads are cropped and downscaled rather than served at full size.', 'timber-kit' ) . '</p>',
				'test'        => 'timber_kit_resizer_formats',
			);
		}

		$gap_list = implode( ', ', array_map( static fn ( string $mime ): string => esc_html( $mime ), $gaps ) );

		return array(
			'label'       => __( 'Some uploadable image formats cannot be resized', 'timber-kit' ),
			'status'      => 'recommended',
			'badge'       => array(
				'label' => __( 'Performance', 'timber-kit' ),
				'color' => 'orange',
			),
			'description' => '<p>' . sprintf(
				/* translators: %s: comma-separated list of image MIME types. */
				esc_html__( 'WordPress accepts uploads in these formats, but the active image backend (Imagick or GD) cannot decode them: %s. Images uploaded in these formats are served at their original size — not cropped or downscaled. Install or enable the matching Imagick delegate (e.g. libheif for HEIC/HEIF, libavif for AVIF), or restrict editors to formats the backend supports.', 'timber-kit' ),
				$gap_list
			) . '</p>',
			'test'        => 'timber_kit_resizer_formats',
		);
	}

	/**
	 * Add the resizer's input-format capability matrix to the Site Health
	 * "Info" tab (Tools → Site Health → Info), for support / debugging.
	 *
	 * @param array<string, mixed> $info The current debug information registry.
	 * @return array<string, mixed>
	 */
	public function site_health_resizer_formats_debug( $info ): array {
		if ( ! is_array( $info ) ) {
			return $info;
		}

		$fields = array();
		foreach ( ( new Resizer() )->supportedInputFormats() as $mime => $decodable ) {
			$fields[ $mime ] = array(
				'label' => $mime,
				'value' => $decodable
					? __( 'decodable', 'timber-kit' )
					: __( 'not decodable', 'timber-kit' ),
				'debug' => $decodable ? 'yes' : 'no',
			);
		}

		$info['timber_kit_resizer'] = array(
			'label'       => __( 'Timber Kit — image resizer', 'timber-kit' ),
			'description' => __( 'Input image formats the resizer backend can decode on this server. Formats reported as "not decodable" are served at their original size.', 'timber-kit' ),
			'fields'      => $fields,
		);
		return $info;
	}

	/**
	 * Site Health test callback. Three outcomes: `good` when every managed
	 * security header is sent exactly once; `recommended` (naming the headers)
	 * when one is sent more than once; and a neutral "could not verify" `good`
	 * result when the loopback request failed — so an unreachable loopback is
	 * never mis-reported as a verified-clean response.
	 *
	 * @return array<string, mixed>
	 */
	public function site_health_test_duplicate_security_headers(): array {
		$duplicated = $this->duplicate_security_headers();

		if ( null === $duplicated ) {
			// Loopback failed / inconclusive — report honestly rather than as "clean".
			return array(
				'label'       => __( 'Duplicate security headers could not be verified', 'timber-kit' ),
				'status'      => 'good',
				'badge'       => array(
					'label' => __( 'Security', 'timber-kit' ),
					'color' => 'blue',
				),
				'description' => '<p>' . esc_html__( 'A loopback request to the home page could not be completed, so this check was skipped this run. It retries on the next Site Health view or scheduled check.', 'timber-kit' ) . '</p>',
				'actions'     => '',
				'test'        => 'timber_kit_duplicate_security_headers',
			);
		}

		if ( empty( $duplicated ) ) {
			return array(
				'label'       => __( 'Security headers are sent exactly once', 'timber-kit' ),
				'status'      => 'good',
				'badge'       => array(
					'label' => __( 'Security', 'timber-kit' ),
					'color' => 'blue',
				),
				'description' => '<p>' . esc_html__( 'No managed security response header is sent more than once. The theme is the single source for these headers.', 'timber-kit' ) . '</p>',
				'actions'     => '',
				'test'        => 'timber_kit_duplicate_security_headers',
			);
		}

		$dup_list = implode( ', ', array_map( static fn ( string $name ): string => esc_html( $name ), $duplicated ) );

		return array(
			'label'       => __( 'Some security headers are sent more than once', 'timber-kit' ),
			'status'      => 'recommended',
			'badge'       => array(
				'label' => __( 'Security', 'timber-kit' ),
				'color' => 'orange',
			),
			'description' => '<p>' . sprintf(
				/* translators: %s: comma-separated list of HTTP header names. */
				esc_html__( 'These security headers appear more than once in the live response: %s. parisek/timber-kit already emits them via $security_headers, so a second source — typically an Apache .htaccess mod_headers block, an nginx add_header directive, or a security plugin — is duplicating them. Browsers then receive conflicting values (e.g. two Strict-Transport-Security headers), which breaks HSTS preload submission. Remove the server-level / plugin source and keep the theme as the single source, or set $security_headers = false to defer entirely to the server block.', 'timber-kit' ),
				$dup_list
			) . '</p>',
			'actions'     => '',
			'test'        => 'timber_kit_duplicate_security_headers',
		);
	}

	/**
	 * Managed security headers that appear more than once in the live front-end
	 * response. Returns:
	 *   - `array<int,string>` — the duplicated header names (empty = none),
	 *     cached in a 10-minute transient so neither repeated Site Health views nor
	 *     the weekly scheduled check refetch on every run;
	 *   - `null` — the loopback could not be completed (WP_Error, non-2xx, or an
	 *     unusable headers object). NOT cached and NOT treated as "clean", so a
	 *     transient/blocked loopback is reported honestly and retried next run.
	 *
	 * Only headers whose value never legitimately contains a comma are counted, so
	 * a single header carrying an internal comma (CSP, Permissions-Policy) is never
	 * mis-split into a false duplicate. A duplicate of any one of these already
	 * proves a second source is active.
	 *
	 * @return array<int, string>|null
	 */
	private function duplicate_security_headers(): ?array {
		$cached = Loopback::useCache() ? get_transient( 'timber_kit_duplicate_security_headers' ) : false;
		if ( is_array( $cached ) ) {
			return $cached;
		}

		// Constant cache-buster: page caches bypass on the presence of any query
		// string, so the loopback reaches the origin's real headers. (A cache
		// explicitly configured to ignore query strings would serve a cached copy —
		// acceptable, since that copy carries the same duplication.)
		$response = wp_remote_get(
			add_query_arg( 'timber-kit-health', '1', home_url( '/' ) ),
			Loopback::args( array( 'redirection' => 0 ) )
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code > 299 ) {
			// A redirect (redirection => 0 keeps 3xx) or error page carries no
			// reliable header set to judge — inconclusive, not "clean".
			return null;
		}

		// WordPress hands back a `CaseInsensitiveDictionary`: ArrayAccess with a
		// case-insensitive key. It has no `getValues()`. A header sent on several
		// lines reads as an array. A header Apache folded into one line reads as one
		// comma-joined string, so both shapes count.
		$headers = wp_remote_retrieve_headers( $response );
		if ( ! $headers instanceof \ArrayAccess ) {
			return null;
		}

		$managed = array(
			'strict-transport-security',
			'x-frame-options',
			'x-content-type-options',
			'referrer-policy',
			'x-xss-protection',
		);

		$duplicated = array();
		foreach ( $managed as $name ) {
			if ( self::header_is_repeated( $headers[ $name ] ?? null ) ) {
				$duplicated[] = $name;
			}
		}

		set_transient( 'timber_kit_duplicate_security_headers', $duplicated, 10 * MINUTE_IN_SECONDS );

		return $duplicated;
	}

	/**
	 * Whether one response header value carries the same header twice.
	 *
	 * Two shapes occur: an array (the header came on several lines) and one string
	 * with a value repeated inside it (`SAMEORIGIN, SAMEORIGIN`, from Apache folding
	 * a second `Header append`). A comma list of different tokens is one source: a
	 * Referrer-Policy fallback list such as `no-referrer, strict-origin` is valid.
	 * Two sources that send different values in one folded line are not caught.
	 *
	 * @param mixed $value Header value from the response: string, array or null.
	 */
	private static function header_is_repeated( mixed $value ): bool {
		if ( is_array( $value ) ) {
			return count( $value ) > 1;
		}

		if ( ! is_string( $value ) || ! str_contains( $value, ',' ) ) {
			return false;
		}

		$tokens = array_map(
			static fn ( string $token ): string => strtolower( trim( $token ) ),
			explode( ',', $value )
		);
		$tokens = array_filter( $tokens, static fn ( string $token ): bool => '' !== $token );

		return count( $tokens ) !== count( array_unique( $tokens ) );
	}

	/**
	 * Image MIME types WordPress accepts as uploads that the resizer *wants* to
	 * process but the active backend cannot decode — the silent full-size-fallback
	 * gaps. Returns an empty array when there are none.
	 *
	 * @return array<int, string>
	 */
	private function resizer_format_gaps(): array {
		$supported = ( new Resizer() )->supportedInputFormats();

		$uploadable = array_filter(
			(array) get_allowed_mime_types(),
			static fn ( string $mime ): bool => str_starts_with( $mime, 'image/' )
		);

		$gaps = array();
		foreach ( $uploadable as $mime ) {
			// Only formats the resizer actually targets (present in the matrix) and
			// that the backend can't decode count as a gap. SVG / ico / sequence
			// types aren't in the matrix — they're out of the resizer's scope, not gaps.
			if ( array_key_exists( $mime, $supported ) && false === $supported[ $mime ] ) {
				$gaps[] = $mime;
			}
		}
		return array_values( array_unique( $gaps ) );
	}

	// =========================================================================
	// Media Processing (replaces clean-image-filenames + imsanity plugins)
	// =========================================================================

	/**
	 * Sanitize uploaded filenames: remove diacritics, lowercase, replace spaces with hyphens.
	 *
	 * Replaces the clean-image-filenames plugin. Hooked to `sanitize_file_name`.
	 *
	 * @param string $filename The original uploaded filename.
	 * @return string Cleaned filename with extension preserved.
	 */
	public function clean_uploaded_filename( $filename ) {
		$info = pathinfo( $filename );
		$name = $info['filename'] ?? '';
		$ext = isset( $info['extension'] ) ? '.' . $info['extension'] : '';

		// Remove diacritics (ě→e, č→c, etc.)
		$name = remove_accents( $name );
		// Lowercase
		$name = strtolower( $name );
		// Replace spaces and underscores with hyphens
		$name = preg_replace( '/[\s_]+/', '-', $name );
		// Remove anything that isn't alphanumeric or hyphens
		$name = preg_replace( '/[^a-z0-9\-]/', '', $name );
		// Collapse multiple hyphens
		$name = preg_replace( '/-+/', '-', $name );
		// Trim hyphens from edges
		$name = trim( $name, '-' );

		return $name . $ext;
	}

	/**
	 * Resolve the upload size cap for WordPress core's `big_image_size_threshold`.
	 *
	 * Reads the canonical {@see $big_image_size_threshold} property, falling back
	 * to the deprecated {@see $max_upload_width} / {@see $max_upload_height} pair
	 * (larger edge wins) for backward compatibility. The incoming `$threshold`
	 * argument is intentionally ignored — see the authoritative note below.
	 *
	 * Returning `0` disables core scaling entirely (no `-scaled` derivative, no
	 * separately-preserved original). This is **authoritative** — registered
	 * unconditionally, so it overrides any other plugin's `big_image_size_threshold`
	 * filter. That is deliberate: timber-kit owns the threshold across the fleet.
	 *
	 * Hooked to `big_image_size_threshold`.
	 *
	 * @param int $threshold Incoming threshold from WP core / earlier filters (ignored — see note).
	 * @return int Effective threshold in pixels; `0` disables scaling.
	 */
	public function big_image_size_threshold( $threshold ) {
		// Deprecated width/height pair wins when EITHER is explicitly set (non-null),
		// including 0 — which preserves the legacy "both 0 disables resizing" contract.
		if ( null !== $this->max_upload_width || null !== $this->max_upload_height ) {
			return max( (int) $this->max_upload_width, (int) $this->max_upload_height );
		}

		return $this->big_image_size_threshold;
	}

	/**
	 * Downscale uploaded images exceeding the configured maximum dimensions.
	 *
	 * @deprecated Image downscaling now drives WordPress core's native
	 *             `big_image_size_threshold` (see {@see big_image_size_threshold()}),
	 *             which avoids fighting core's own 2560 cap and covers every upload
	 *             path. This method is no longer hooked and is kept only for
	 *             backward compatibility with code that called it directly.
	 *
	 * Supports JPEG, PNG, GIF, and WebP. Replaces the imsanity plugin.
	 *
	 * @param array $upload Upload data with 'file', 'url', and 'type' keys.
	 * @return array Unmodified upload data (image is resized in place).
	 */
	public function resize_uploaded_image( $upload ) {
		if ( ! isset( $upload['file'] ) || ! isset( $upload['type'] ) ) {
			return $upload;
		}

		$allowed_types = [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ];
		if ( ! in_array( $upload['type'], $allowed_types, true ) ) {
			return $upload;
		}

		$image_size = getimagesize( $upload['file'] );
		if ( ! $image_size ) {
			return $upload;
		}

		list( $width, $height ) = $image_size;

		$max_width  = (int) $this->max_upload_width;
		$max_height = (int) $this->max_upload_height;
		if ( $max_width <= 0 && $max_height <= 0 ) {
			return $upload;
		}

		if ( $width <= $max_width && $height <= $max_height ) {
			return $upload;
		}

		$editor = wp_get_image_editor( $upload['file'] );
		if ( is_wp_error( $editor ) ) {
			return $upload;
		}

		$resized = $editor->resize( $max_width, $max_height );
		if ( ! is_wp_error( $resized ) ) {
			$editor->save( $upload['file'] );
		}

		return $upload;
	}
}
