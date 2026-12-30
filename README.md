# timber-kit

[![Packagist Version](https://img.shields.io/packagist/v/parisek/timber-kit.svg)](https://packagist.org/packages/parisek/timber-kit)
[![PHP Version](https://img.shields.io/packagist/php-v/parisek/timber-kit.svg)](https://packagist.org/packages/parisek/timber-kit)
[![Timber](https://img.shields.io/badge/Timber-2.x-blue.svg)](https://timber.github.io/docs/v2/)
[![Tests](https://github.com/parisek/timber-kit/actions/workflows/tests.yml/badge.svg)](https://github.com/parisek/timber-kit/actions/workflows/tests.yml)
[![License](https://img.shields.io/packagist/l/parisek/timber-kit.svg)](LICENSE)

WordPress/Timber starter kit — configurable base class, ACF helpers, image resizer, dev media proxy, WPForms config bridge, ACF block renderer, WPML Copy-field override.

## Installation

```bash
composer require parisek/timber-kit
```

## What's Included

### StarterBase

Extends `Timber\Site` with dozens of configurable properties. Handles theme setup, Twig extensions, security hardening, Gutenberg blocks, media processing, and admin cleanup — all opt-in via boolean flags.

### Helpers

Static methods for formatting ACF data into clean arrays for Twig templates:

- `formatImage()`, `formatFile()`, `formatVideo()` — media formatting. Video
  results carry `codecs`, the bare RFC 6381 string (`avc1.64001F`, `hvc1.1.6.L93.B0`,
  `av01.0.01M.08`, `vp09.00.10.08`, `vp9`, `vp8`). `VideoCodecs::codecsString()`
  derives it by sniffing MP4 and WebM files rather than trusting the extension —
  a browser skips a `<source>` whose codec string is wrong, so guessing it means
  a video that silently never plays. It returns null when it cannot derive an
  exact value. The result is cached in attachment meta under a parser version
  prefix, so a release that teaches the parser a new codec replaces old entries
  without a migration.
- `formatMenu()` returns a `MenuData`, which behaves as its item list under every
  array-shaped operation — iteration, `count()`, index access, JSON encoding —
  while exposing the menu's own metadata as properties. That equivalence is what
  let the return value gain metadata without touching a single call site.
- `formatFields()`, `fieldFormatter()` — ACF field processing
  A `post_object` field with the return format "Post Object" that points to a WPForms form (`wpforms`) returns a
  `LazyFormEmbed`, not the post and not the HTML. The form renders the first time the value becomes a string:
  `{{ content.form|raw }}`, `|length`, `is empty`, `json_encode()` or a cast. It renders once per value, so a second
  print returns the same markup. A page that never prints the field never renders the form, so the plugin never
  registers it and loads no assets there (#92). The kit creates the value only for a published form whose
  `post_content` decodes to form data, while the plugin is active. In every other case the field returns the old
  rendered string, so a form WPForms prints nothing for stays falsy. A field that points to a Contact Form 7 form
  (`wpcf7_contact_form`) returns the rendered string too: Contact Form 7 loads its assets on every page anyway, and a
  deferred render would read the loop post for its container-post field.
  `{% if content.form %}` gives the old answer. WPForms prints a comment or a wrapper for a form it hides (no fields,
  `wpforms_frontend_load` false), so that form was true before and stays true. Only a third-party filter or add-on
  that makes the shortcode print nothing gives a true `LazyFormEmbed` that prints `''`.
  `{% if content.form is not empty %}` is the exact test; it renders the form inside the guard, once.
  In a block preview the field returns the shortcode text as a plain string (`[wpforms id="12"]`), because the form
  does not render there. Outside a preview, a deferred value returns the same text from `LazyFormEmbed::shortcode()`. Do not run
  `do_shortcode()` on the value. The template prints it with `|raw`. That is safe only because the value is the form
  plugin's own rendered output, not field content; autoescape without `|raw` escapes it, as it escaped the old
  string. Twig filters and `==` cast the value, so `|typography`, `|upper` and `matches` work. Four Twig tests do not:
  `in`, `starts with`, `ends with` and `same as` check for a real string first, so they answer false and never render
  the form. Cast it with `(content.form ~ '')` there. In PHP, `is_string()` and `===` against a string fail on the
  object, and a `string` parameter in a `declare(strict_types=1)` file (`strlen( $form )`) throws a `TypeError`;
  cast it with `(string)` first. A field that allows both plugins returns a `LazyFormEmbed` or a string, by the form
  the editor picks; `{% if %}` and `|raw` treat both alike. With the return format "Post ID" the field returns the ID
  and nothing renders. Outside a preview, the kit counts each form field as dynamic when it formats it, because a replayed copy of the markup skips what the
  render does, such as registering the plugin's assets.
- `formatLink()` — link/button formatting
- `remapWpmlReference( $value, array $field, string $target_lang )` — remaps an ACF reference field's id(s) to a target WPML language via `wpml_object_id`, with the element type resolved per ACF field type (`image`/`file`/`gallery` → attachment, `post_object`/`relationship`/`page_link` → post, `taxonomy` → term; non-reference and non-numeric values pass through). Shared formatting-layer primitive that `WpmlBlockOverride` delegates to, reusable by any field formatter
- `formatMenu( $menu_or_name )` — navigation menus. Returns a `MenuData` object exposing the menu's own metadata (`title`, `name`, `slug`, `description`, `id`) alongside `items`, **plus any ACF fields attached to the `nav_menu` term** — so a project can give a menu an icon, a colour or a visibility flag without a kit release. The object iterates, counts, indexes and JSON-encodes exactly as the plain item list it replaced, so existing `{% for item in menu %}` call sites need no change. An empty or missing menu returns a plain `[]`, keeping `{% if menu %}` guards falsy. Note: `id`, `title`, `name`, `slug`, `description` and `items` are reserved metadata keys — an ACF field on the `nav_menu` term with one of those names is silently dropped in favour of the built-in value
- `formatTerms()` — taxonomy terms
- `formatTitle( string $title )` — a title that WordPress already encoded (`get_the_title()`, a term name), for a template with `$twig_autoescape` on. Without it `Q&amp;A` prints as `Q&amp;amp;A`. Returns `Twig\Markup` when the title holds an entity or a tag, with only `<strong>`, `<b>`, `<i>`, `<em>` and `<br>` kept; otherwise the string unchanged. `formatLink()`, `formatMenu()`, `formatTerms()` and the breadcrumb use it
- `formatLanguageSwitcher()` — WPML language switcher. Values are HTML-escaped; `formatLanguageSwitcher( true )` returns plain ones, for a Twig template with `$twig_autoescape` on
- `resizeImage()` — responsive image variants
- `pagination()` — pagination formatting
- `readTime()` — estimated reading time in minutes (Unicode-aware word counting, image budget, WPML-aware per-language WPM)
- `getLanguage()` — normalized (lowercased, trimmed) language code for a post or the current request, with WPML per-post / site-wide / `get_locale()` fallbacks, in that order. Region/script subtags are preserved verbatim at every layer — WPML values (e.g. `pt-br`, `zh-hans`) and the `get_locale()` fallback alike (e.g. `de_ch`, not truncated to `de`) — so consumers that need the full dialect (per-language typography tables, hreflang) get it, and ones that only want the base language take the first two characters themselves
- `formatImageFrom( ?array $raw ): ?array` — pure-core formatter extracted from `formatImage()`'s associative-array branch. No WordPress dependencies, safe for unit / property tests; missing keys resolve to `null` silently, `id` / `width` / `height` are cast to `int|null`, and the WordPress SVG-1px workaround is applied uniformly
- `formatAnnouncement( ?array $value )` — announcement-bar ACF group (`enabled`, `text`, `dates.date_from`/`date_to` as date_picker "U" timestamps) → Twig/Alpine shape. Re-anchors midnight-UTC timestamps to `wp_timezone()` day bounds (00:00:00 / 23:59:59) and returns millisecond timestamps; disabled or absent input yields `['text' => '', 'date_from' => 0, 'date_to' => 0]`
- `relabelPostType( string $post_type, array $labels )` — merge custom labels onto a registered post type (rename the built-in `post` to Články/News/…). Applies immediately after `init`, otherwise defers to `init` priority 999; keeps the top-level `label` in sync with `labels.name`
- `hideTaxonomyMetaFields( string $taxonomy = 'category', array $fields = ['description', 'slug', 'parent'], bool $hide_columns = true )` — hide taxonomy form fields (CSS on add/edit screens) and drop the matching list-table columns, for taxonomies where editors should only pick a name

### Resizer

Image resizing via [Spatie/Image](https://github.com/spatie/image). AVIF output, responsive variants with breakpoints, crop positions, and cache management. Exposed as a single polymorphic Twig filter, `|resizer`, that detects its argument shape and routes to one of two underlying methods.

#### Tuples mode (positional, variadic)

Caller passes the variant tuples directly, in order. Each tuple is `[width, height, media-min-width, image_style, quality?]` — same shape `Resizer::resizer()` consumes:

```twig
{{ component_picture({
    image: item.image|resizer(
        ['960', '720', '1280', 'crop'],
        ['480', '360', '',     'crop'],
    ),
}) }}
```

Each returned entry's `width` and `height` describe the file that was written, not the values that were requested — they differ whenever the variant scales rather than crops, so `['1200', '', …]` reports the derived height instead of `0`. They are derived from the source dimensions, not measured, so nothing extra is read. A **requested** axis is exact; a **derived** one is an estimate, because Spatie's GD and Imagick drivers implement the step differently — a single step stays within a pixel, and the two-axis non-cropping path scales that disagreement. A source of unknown size yields `0` rather than a guess. `Resizer::producedDimensions()` exposes the same derivation.

#### Named-variant mode (associative)

A variant may name its values instead of ordering them. Both shapes work, and mix in one call:

```twig
{{ component_picture({
    image: item.image|resizer(
        ['960', '720', '1280', 'crop'],
        { width: 480, height: 360, crop: 'top', quality: 82 },
    ),
}) }}
```

Recognised keys: `width`, `height`, `media`, `image_style` (or `crop`), `quality`, `format`. Anything omitted falls back to the same defaults the positional form uses.

`format` is reachable only this way — deliberately not a sixth positional slot. Use it when a consumer needs a specific encoding rather than the project default:

```php
// og:image — scrapers read JPEG, PNG, GIF and WebP, but not the AVIF written by default.
$variants = ( new Resizer() )->resizer( $image, [
    [ 'width' => 1200, 'height' => 630, 'crop' => 'center', 'quality' => 95, 'format' => 'jpeg' ],
] );
```

An unrecognised format falls back to the request-wide one rather than throwing, so one bad variant cannot take down a page render.

### SocialImage

The one image variant a link-preview scraper can use. `Resizer` writes AVIF by default and Facebook, LinkedIn and X do not read it, so an `og:image` cut through the resizer alone is a preview card with no image — and nothing looks broken until someone shares a link.

```php
use Parisek\TimberKit\SocialImage;

$preview = SocialImage::get( $image );              // 1200x630 JPEG, quality 85
$preview = SocialImage::get( $image, [ 'quality' => 95 ] );

if ( $preview ) {
    $url = $preview['src'];
}
```

Returns `null` rather than something unusable: a caller falling back to its own default still has a working card, while a wrong or oversized image only looks like an answer. A variant is accepted only when it is the requested cut in a format scrapers read, which is also what rejects the untouched original (`resizer()` returns the source alone when it cannot process it).

Options: `width`, `height`, `crop`, `quality`, `format` — unknown keys are dropped, a format no scraper reads falls back to JPEG, and `crop` is restricted to the styles that cut to exact dimensions (`center`, `crop`, `top`, `bottom`, `left`, `right`). `smart-crop` is not among them: it degrades to a plain resize when the source is smaller than the target, while the resizer still reports the dimensions that were asked for, so the entry would claim a cut it did not make. `SocialImage::spec()` returns what would be cut, without touching an image.

#### Resolving a post's image

`SocialImage::forPost( $post )` finds the image itself, from a map of post type to field:

```php
// In the theme's Base class.
protected array $social_image_fields = array(
    'project' => 'hero_image',
    'post'    => array( 'lead_image', 'hero_image' ),  // first usable cut wins
    'ebook'   => array( '@featured', 'cover' ),         // featured image first, then the field
);
```

A post type left out of the map falls back to its featured image. In a chain the featured image comes last, unless the chain names `SocialImage::FEATURED` (`'@featured'`), which puts it at that position. Every candidate is tried until one yields a usable cut, not until one merely looks like an image — resolving and cutting are separate steps, and an SVG or an undecodable format passes the first while failing the second. Fields are read through `Helpers::formatFields()`; `timber_kit_social_image_post_fields` overrides that reader for projects storing this outside ACF.

#### Wiring it to an SEO plugin

```php
protected string|bool $social_image_bridge = true;      // detect the active plugin
protected string|bool $social_image_bridge = 'aioseo';  // or name it
```

The plugin keeps rendering its own tags; the bridge only supplies the image, and only when there is one — otherwise the plugin's own resolution stands, because a working card from the site default beats a wrong one.

Two separate claims worth keeping apart. **Leaving the bridge off changes nothing on upgrade**, since no hook is registered. **Turning it on changes the tag** — that is the point — and with an empty map it hands over the featured image, replacing whatever the plugin resolved. Fill the map for the post types that keep their hero elsewhere. `true` detects the SEO plugin active on the site — one per site is the norm, so naming it is configuration the package can derive. `SocialImageBridge::supported()` lists the keys if you would rather be explicit.

**A post whose social image the editor chose by hand is left alone.** AIOSEO's filter is named for the *default* image but fires at the end of resolution, so it also sees an explicit per-post choice; overwriting that would be the plugin equivalent of ignoring the editor, and silent, since the panel still shows their pick. An editor's choice is the `custom_image` or `custom` source.

**The automatic sources are not a choice.** AIOSEO's Yoast importer writes `featured`, `content` and similar onto every post it imports. `featured` keeps the post's featured image; the bridge supplies only where the post has none, which is when AIOSEO falls back to its global default image or the site logo. It asks the post, not the resolved URL: a featured image that happens to be the site's default social image is still the post's own picture. "Has none" means the featured image resolves to a URL, not that an ID is assigned — an ID whose attachment is gone leaves the post with no picture. The other automatic sources take whatever image turns up in the body, an attachment or an avatar, so the bridge supplies wherever a preview resolves. `content` on block content is the common case: without this, an imported post renders no `og:image` at all, or a CTA banner from its body.

| Source | Bridge |
| --- | --- |
| none, `default` | follows AIOSEO's global source for posts; a global `default` supplies the preview |
| `custom_image`, `custom` | leaves the editor's image |
| `featured` | keeps the post's featured image; supplies where the post has none |
| `content`, `attach`, `author`, `auto` | supplies wherever a preview resolves |
| anything else | leaves it, as a choice it cannot name |

Both `og:image` and `twitter:image` are covered. Twitter resolves on a separate path with no filter of its own, so without that second hook the feature only half works and the rest has to be clicked together in the admin. With AIOSEO's "Use Data from Facebook Tab" enabled the Twitter tag already carries the Open Graph result, so the bridge leaves it alone rather than deciding twice. Otherwise the bridge copies the resolved Open Graph image into `twitter:image`, so both cards show one picture — including a post whose editor chose the Open Graph image but left Twitter on its default. A Twitter image the editor set separately is theirs and stays, even when it differs. Twitter carries its own global source setting, and the table above is read against the effective source on each side: a post left on `default` on a site whose global Twitter source is `custom` is an editor's choice, not an empty one.

Why it is needed for AIOSEO specifically: it resolves the OG image from one global source option plus a per-post override, with no per-post-type layer in between, so without this every post of a type shares one image.

Filters:

- `timber_kit_social_image_defaults` — project-wide width/height/crop/quality/format
- `timber_kit_social_image_formats` — the formats considered scraper-readable, for the day a platform adds AVIF

#### Orientation-aware mode (single map arg)

When the single argument is an associative array carrying at least one of `landscape` / `portrait` / `square` keys, the filter classifies the source image's aspect (±10 % tolerance band around 1:1, overridable via the `timber_kit_resizer_aspect_tolerance` WP filter) and dispatches the matching tuple set to the standard resize pipeline:

```twig
{{ component_picture({
    image: item.image|resizer({
        landscape: [['960', '720', '1280', 'crop'], ['480', '360', '', 'crop']],
        portrait:  [['720', '960', '1280', 'crop'], ['360', '480', '', 'crop']],
        square:    [['800', '800', '1280', 'crop'], ['400', '400', '', 'crop']],
    }),
}) }}
```

Lets templates drop the inline `image.width >= image.height` branch.

**Fallbacks.** Missing-metadata / non-numeric / zero-dimension sources classify as `landscape` (preserves the historical wide-crop default for legacy assets). When the matched bucket has no tuples (empty array or absent key), the helper falls through to the `landscape` bucket; if that's also empty / absent, the source passes through unchanged rather than crashing with an empty `<picture>`.

**Detection (how the two shapes coexist).** The dispatch lives in `Resizer::isOrientationMap()`: a single arg that's an associative array with at least one recognised key flips into orientation mode. Tuples have integer keys (width / height / media / image_style / quality), so the two shapes can't realistically collide. PHP callers wanting the bucket without the resize step can call `Resizer::classifyAspect()` directly.

### DevMediaProxy

Development-only media proxy for projects that do not keep `wp-content/uploads` synchronized locally. When `TIMBERKIT_MEDIA_ORIGIN` is configured, missing local media URLs are rewritten to the upstream origin for common WordPress media surfaces and Media Library payloads.

It also integrates with `Resizer` through the `timber_kit_resizer_missing_source_variants` filter, so missing local source images can fall back to already-generated remote variants before returning the original image URL.

### GtmContainer

First-party Google Tag Manager loader for projects that need GTM to load and nothing else — no data layer, no ecommerce payload, no plugin-side event tracking. Containers are declared in the theme's `Base` (see [Google Tag Manager](#google-tag-manager) under Configuration), keyed by language, and printed by the `gtm_container()` Twig function.

Off until configured: with no `$gtm_containers`, `gtm_container()` prints nothing and `gtm_container_noscript()` delegates to the GTM4WP plugin, so a project can adopt both call sites before it adopts the configuration. Sites that need GTM4WP's ecommerce data layer keep the plugin and leave the property empty.

See [ADR 0005](docs/adr/0005-first-party-gtm-container.md) for the rationale.

### UniqueIdExtension

Twig function `uniqueId()`. It returns an HTML id that is unique within one render: one letter, then six hex digits (`k3f9a01`). Components use it where a loop index would repeat across instances.

```twig
{% set dialog_id = content.id ? content.id : 'dialog-' ~ uniqueId() %}
```

`StarterBase` registers it. It came from `parisek/twig-common`, which the kit no longer requires. A theme that registers `Parisek\Twig\CommonExtension` by hand keeps working: the name is an alias of `UniqueIdExtension`. The `yaml_parse` and `t` filters and the `{% trans %}` tag of that package are gone.

### WPFormsConfigBridge

Bridges `wp-config.php` constants to entries of the `wpforms_settings` option, so per-environment values such as Cloudflare Turnstile test keys can be stored in environment config rather than the WordPress database.

A setting key `turnstile-site-key` is overridden by a constant `WPFORMS_TURNSTILE_SITE_KEY` (hyphens become underscores, the whole name uppercased). The bridge is activated automatically by `StarterBase` when WPForms is loaded.

On a local install (`wp_get_environment_type() === 'local'`) the bridge reads the CAPTCHA provider as `none`, because a CAPTCHA key is bound to the production domain. `StarterBase::$wpforms_local_captcha_off` (default `true`) controls it, and a non-empty `WPFORMS_CAPTCHA_PROVIDER` always wins. Details: [WPForms Config Bridge](#wpforms-config-bridge).

### WPForms\AttachmentSizeGuard

Sends a WPForms notification without its attachments when the uploaded files together exceed 20 MB, and appends a link to the entry in wp-admin, where the files stay available. A message over the mail server's limit is otherwise rejected whole, so no recipient gets the entry. Off by default; `StarterBase::$wpforms_attachment_size_guard` turns it on. Details: [WPForms attachment size guard](#wpforms-attachment-size-guard).

With `$site_health`, four Site Health checks audit the WPForms notifications (foreign sender, lost replies, one notification for office and visitor, oversized attachments); each can be turned off on its own. Details: [WPForms notification checks](#wpforms-notification-checks).

### BlockRenderer

Render callback for ACF Gutenberg blocks defined via `block.json`. Migrated from per-theme `functions.php` so projects derived from `portadesign/wordpress-base` carry one versioned source of truth instead of duplicating ~140 lines per theme.

Wire as `block.json` `renderCallback`:

```json
{
    "acf": {
        "renderCallback": "Parisek\\TimberKit\\BlockRenderer::render"
    }
}
```

Or call from a wrapper in your theme's `functions.php` for backwards-compatible block.json files:

```php
function timber_block_render_callback( ...$args ): void {
    \Parisek\TimberKit\BlockRenderer::render( ...$args );
}
```

What it does:

- Resolves ACF block.json schema to a Twig template path
- Hydrates content via `Helpers::formatFields()`
- Two-tier cache: in-request memo for editor previews + external object cache (Redis with `flush_group`) for the frontend, gated by `has_filter()` (dynamic blocks skip frontend cache)
- Detects asset-enqueueing side effects (CF7, WPForms, …) and skips cache writes for those blocks so forms keep working
- Skips frontend cache writes for the editor-only empty-block warning so anonymous visitors don't see warnings meant for editors
- Renders a `.block-editor-warning` template for empty blocks when a logged-in user views them — uses Gutenberg's native classes so the editor styles it without shipping CSS
- Wraps inserter-library previews in a 16:9 aspect-ratio box for consistent thumbnails
- Skips the `block_<name>_content` filter during inserter-library previews so example data isn't enriched with derived values that would distort thumbnails

The class is `final` with three public static methods: `render()`, `isInserterPreview()`, `flushPostBlockCache()`.

#### Filters

**Package-level filters** (stable across versions, prefixed `timber_kit/`):

| Filter | Args | Purpose |
|--------|------|---------|
| `timber_kit/block_renderer/cache_key` | `(string $key, array $cache_data, string $block_name)` | Override the cache key composition (e.g. add user role / segment to the variation vectors). Default: `'acf_block_' . md5(wp_json_encode($cache_data))` with `$cache_data` = `[name, data, anchor, className, post_id, lang, paged]`. |
| `timber_kit/block_renderer/use_cache` | `(bool $enabled, string $block_name, array $attributes)` | Override the cache-enabled decision per block. Default: `true` when the block has no registered `block_<name>_content` filter and the site uses an external object cache with `flush_group` support. |
| `timber_kit/block_renderer/content_data` | `(?array $content_data, int|string $post_id, bool $is_preview, array $attributes)` | Override the content data ACF would have hydrated. Return a non-null array to short-circuit `Helpers::formatFields()` — useful for tests, storybook-style block fixtures, or projects that don't use ACF. Returning `null` (default) preserves the ACF code path. |
| `timber_kit/block_renderer/context` | `(array $context, string $block_name, bool $is_preview)` | Last-chance Twig context modification before `Timber::compile()` runs. |
| `timber_kit/block_renderer/empty_alert_html` | `(string $html, string $block_name, array $attributes)` | Replace the empty-block warning HTML entirely. Themes can return their own Twig render here (see migration example below). |

**Per-block legacy filters** (preserved from the original `timber_block_render_callback` for backwards compatibility — `<slug>` is the block name with `acf/` stripped and dashes converted to underscores, e.g. `acf/article-featured` → `article_featured`):

| Filter | Args | Purpose |
|--------|------|---------|
| `block_<slug>_content` | `(array $content_data)` | Per-block content transform (legacy hook preserved for backwards compatibility). Skipped during inserter-library previews so example data isn't enriched with derived values that would distort thumbnails. |
| `block_<slug>_template` | `(string $template_path, array $content_data)` | Per-block template path override (legacy hook). Runs in all modes including inserter previews. Default path: `@component/<slug>/<slug>.twig`. |

#### Twig template

`empty-alert.twig` is shipped under the `@timber-kit/` Twig namespace, registered automatically by `StarterBase` at priority 20 (so theme paths under the same namespace take precedence). It uses Gutenberg's `.block-editor-warning` classes for native editor styling and exposes a stable `.timber-kit-block-empty` class + `data-block` attribute for theme overrides.

#### Cache invalidation

`BlockRenderer::flushPostBlockCache($post_id)` is the handler `StarterBase` wires to `acf/save_post` at priority 20. When ACF saves a post, the cache group `acf_block_{$post_id}` is flushed — invalidating exactly the cached blocks tied to that post without touching others. The handler guards against non-numeric ids (ACF options-page strings, opaque `block_*` ids) and against environments without `wp_cache_supports('flush_group')`.

### Cross-request caches

`CacheSignature::shared()` composes the part of a cache key every cross-request cache needs: site, language, the current user's roles, and a content version. Callers append only what is specific to them.

Roles rather than user id: role is the axis plugins gate menus on, and it keeps the stored variants to the number of roles instead of the number of accounts. The content version is `wp_cache_get_last_changed()` over `posts` and `terms` — WordPress bumps those itself, so a saved post or an edited term changes the key instead of needing a hook to notice. Nothing has to be flushed, and nothing can be forgotten.

**It is deliberately not memoized.** `switch_to_blog()`, a user switch and a save inside a long-running process all move an input mid-request, and a memoized signature would key the second site's menu under the first site's name — found, silently, because term ids collide across sites.

`CacheSignature::isAvailable()` is false without a persistent object cache, and callers skip both the read and the write rather than always miss.

**`MenuFieldsCache` stores the half of a menu that does not depend on the page.** The ACF fields on each item and on the menu itself are the same on every URL and are cached; `is_active` and `in_active_trail` are not, and the walk recomputes them every request. Cache the whole menu instead and the highlighted item freezes on whatever page filled the entry — a wrong highlight on every page but one, which no status check can see. The split also keeps it to one entry per menu rather than one per page. Measured against a real Redis object cache on the sloneek front page — 90 items across five menus — the front page goes 402 ms to 344-350 ms and `/blog/` 907 ms to 836-857 ms, over two back-to-back runs. Rendered HTML is byte-identical once non-deterministic ids are normalized.

It stores only what it can prove is storable, and **the proof runs before the work rather than after it**. Formatting expands shortcodes and runs a `field_formatter_{$type}` filter, either of which may read the global post or the current query, so the walk asks what the item stores rather than what one render produced. Watching the render is not a proof of purity: an unregistered `[foo]` comes back byte-identical, reads as static, and the literal is stored — until a plugin registers that shortcode and every page serves the frozen source text.

Three surfaces, three answers. A menu item whose raw meta holds no `[` cannot reach `do_shortcode()`, so its fields are a function of what it stores; the test reads meta `wp_get_nav_menu_items()` has already primed. One registered `field_formatter_*` callback refuses every menu, because no static proof of its purity exists — a default, not a verdict, so a project that knows better says so through `timber_kit_cache_menu_fields`. A rendered Contact Form 7 or WPForms embed carries a nonce and is dynamic whatever is stored, so that one surface stays counted during the build. Objects, resources and closures are rejected outright. One unstorable slot condemns the whole menu, rather than storing a payload with a hole that would be replayed as complete.

Entries carry a lifetime (`timber_kit_menu_fields_ttl`, 12 h by default). The key already versions content, so the lifetime is not about staleness — it bounds the generations each content change orphans, which nothing else deletes.

`timber_kit_cache_menu_fields` turns the whole path off. `Helpers::flushMenuFields()` resets the in-flight assembly state for WP-CLI, workers and tests; stored entries need no flushing.

`Helpers::flushResolvedPostIds()` is the same shape for a different cache. `Helpers::urlToPostId()` memoizes its answer on a static keyed by blog, language and URL, because under WPML the lookup is a `get_page_by_path()` query and the same menu and options-page links are resolved once per place they appear. `StarterBase` wires the flush to `clean_post_cache` — the hook that fires exactly when a permalink can have moved.

A web request never needs to call it: the process ends before a permalink can change. **A long-running process does.** WP-CLI commands and persistent workers run many units of work in one process, so a command that renames a slug and then formats a link to it would otherwise be handed the id resolved before the rename. Call `Helpers::flushResolvedPostIds()` from any such caller that does not boot `StarterBase`, and from tests — a static outlives the test that filled it, so a test touching `urlToPostId()` must reset it or be answered by an earlier test's mocks.
### In-process memos

Two capability probes are memoized on statics, because both answer a question that is expensive to compute and cheap to store.

`Resizer::probeBackendFormats()` asks the active ImageMagick or GD build which formats it can decode. The answer is a property of the build. It used to be probed once per Resizer instance and one `|resizer` call builds one instance, so a page resizing 320 images built 320 `Imagick` objects to ask the same question. The memo is keyed by concrete class, so a subclass that stubs the probe cannot answer for the base class. `Resizer::flushBackendFormats()` drops it.

`Helpers::getFieldObjectsByScreen()` asks ACF which field groups match a screen. ACF caches nothing here — every call walks each registered field group and evaluates its location rules, 8-10 ms against 96 groups whether or not the screen repeats. Answers are memoized per screen; `Helpers::flushFieldGroups()` drops them, and `StarterBase` wires it to `acf/update_field_group`, `acf/delete_field_group`, `acf/trash_field_group` and `acf/untrash_field_group`. ACF fires all four dynamically as `acf/{$verb}_{$hook_name}`, which is why a literal search for them finds nothing.

**`formatFields()` asks once per nav menu item, and those answers are shared — automatically, with nothing to configure.** On a 90-item menu it takes 96 lookups down to 11, most of the saving.

Sharing is safe while ACF's own location types are the only things that see the screen: `ACF_Location_Nav_Menu_Item::match()` reads the item id only to confirm the key is set, then matches on `nav_menu`. It is not safe in general — `acf_register_location_type()` is public API, ACF hands the whole screen to every registered type, and a "show this group on this one menu item" rule for a mega-menu is a legitimate thing to write. Sharing would then serve the first item's groups to every item, with no error and no log.

So the kit checks rather than guesses: before sharing, **every registered location type must resolve to a class file inside `ACF_PATH`**. A site that registers its own gets the per-item lookups back automatically. Anything unverifiable — no `ACF_PATH`, an empty registry, a class with no file — counts as unsafe.

The check cannot see a callback on `acf/location/rule_match` or `acf/location/match_rule`, which also receives the screen. ACFML's reads `post_id`, `lang` and `page_parent`, so it is fine; a site whose own callback reads the item id sets `timber_kit_share_nav_menu_item_field_groups` to `false`. The same filter forces sharing on for a custom location type known not to read the id.

**A web request never needs either flush.** A long-running process does: WP-CLI commands and persistent workers run many units of work in one process, so a command that saves a field group and then formats fields would otherwise be handed the list read before the save. Call the flush from any such caller that does not boot `StarterBase`, and from tests — a static outlives the test that filled it.

The memo freezes the first answer until something flushes it, and `acf_get_field_groups()` is not a pure function of the screen: a late `acf_add_local_field_group()`, an `acf/load_field_groups` callback, or a location-match filter reading mutable state can all change the answer mid-process. The four hooks above cover the admin edit; anything else must flush for itself. A screen `wp_json_encode()` cannot encode is never memoized, because casting `false` to a string would collapse every such screen onto one key.

These are in-process memos, not a persistent cache. They remove repeated work inside one render; they do not remove the first call of each request. Moving either into the object cache is a separate decision, and its cost is invalidation rather than implementation: ACF field groups load from theme JSON files and no hook fires when a deploy changes one. A persistent cache would also still want a static in front of it, because `wp_cache_get()` is not free.

`Helpers::fieldFormatter()` reports a `wysiwyg` or `textarea` field whose value is not a string with `_doing_it_wrong()`, once per field name. The field renders as an empty string. It keeps that list of reported names on a static too. `Helpers::flushNonStringFieldNotices()` resets it. A web request never needs it. A long-running caller and a test do.

### Deriving a value from a post body

`$post->content()` is not an accessor. It ends in `apply_filters( 'the_content' )`, and `do_blocks()` sits on that filter at priority 9 — so asking for it renders the whole article. Ask for it to derive a word count, a reading time, a length or a "does this have an image" flag, and each of those cheap answers costs one full render.

Measured on a nine-teaser blog listing: **469-644 ms of an 897 ms page**, building 306 kB of HTML to keep nine integers. The same nine counted from the raw `post_content` cost **0.8 ms**, and the page went 0.868 s to 0.354 s with byte-identical output.

**Timber hides this from the obvious check.** `content()` memoizes into `$this->___content`, so a second call on the same post object is free. Look for a repeated call, find none, and conclude the cost is elsewhere — but the cost is the first call, once per post, and a listing has one object per row. A profiler hides it a second way: the time lands under `WP_Hook->apply_filters`, not under the theme code that asked.

The rule is the direction of the dependency. **Render when the render is what you display. Read `post_content` when you derive from the text.** Markup is not in the way of a text measure — a word counter strips it, and block delimiters are HTML comments that fall with the tags.

The two inputs do not always agree, and the rendered one is not automatically the more correct. `the_content` rewrites `e-mail` to use a non-breaking hyphen (U+2011); a word-boundary pattern that admits an ASCII hyphen inside a word but not that one then counts every hyphenated word twice. Across 1583 published articles, 1579 counted the same either way; of the four that differed, two held 52 hyphenated words and two sat exactly on a rounding boundary. The raw field is what the author wrote.

Where a rendered body genuinely is the product — an article page, an excerpt of formatted HTML — the render is not waste and the question becomes whether to cache it. That is a different decision with a different cost, and `Cross-request caches` above is the shape it takes.

### Site Health board

Opt-in check-list of Porta recommended settings surfaced in Tools → Site Health
(`$site_health` flag, default `false`). Read-only by design: the board verifies
the real, effective state of each recommendation — it never writes anything,
has no options page, and its "Actions" hints point to code fixes. The expected
state lives versioned in code; Site Health only reports drift.

Each check declares its verification method: `effect` (probe the real outcome,
plugin-agnostic — survives plugin swaps), `config` (read stored config when
there is no observable effect), or `both`. Seed set (security): XML-RPC
disabled, WP version hidden, author sitemap disabled, file editing disabled,
REST users endpoint restricted (anonymous loopback probe). With Breeze active,
security headers single on a cache hit (see
[§ Security headers on a cache hit](#security-headers-on-a-cache-hit)) and ad
parameters ignored by the page cache (see
[§ Ad parameters and the page cache](#ad-parameters-and-the-page-cache)).

Customize in the project `Base` class — conscious exceptions stay visible in
code review:

```php
protected bool $site_health = true;

protected function health_checks( array $checks ): array {
    unset( $checks['rest_users_restricted'] ); // host blocks loopbacks — verified at the edge instead
    $checks['my_check'] = new MyCheck();       // implements Parisek\TimberKit\Health\HealthCheck
    return $checks;
}
```

The `timber_kit_health_checks` filter runs after the override for mu-plugin /
per-environment tweaks. Custom checks implement `Health\HealthCheck` (`id`,
`label`, `category`, `method`, `run(): Result`) and return
`Result::good()` / `Result::recommended()` / `Result::critical()`.

**One list.** `StarterBase::health_check_set()` returns every check that runs
on the site, keyed by id: the board's defaults (with `$site_health`), the three
standalone tests below, then the override and the filter. Site Health reads
this list, so the override and the filter reach the standalone tests too.

| Standalone test (id) | Category | Flag (default on) | Runs without `$site_health` |
| --- | --- | --- | --- |
| `speculation_rules_redundant` | `performance` | `$warn_speculation_rules_plugin_redundant` | yes |
| `resizer_formats` | `performance` | `$resizer_format_health` | yes |
| `duplicate_security_headers` | `security` | `$warn_duplicate_security_headers`, with `$security_headers` | yes |

**Loopback requests.** Every check that requests the site itself uses
`Health\Loopback::args()`: 5 second timeout, and the certificate of the site
itself is not verified, as in WordPress core's own loopback test (core's
`https_local_ssl_verify` filter turns verification on). A check gives the same
answer in wp-admin and in WP-CLI, and on a local install with a development CA.
A check that caches its measurement (`duplicate_security_headers`, 10 minutes)
skips the cache when `timber_kit_health_use_cache` returns `false`.

#### Health checks from WP-CLI

`wp timber-kit health` runs `health_check_set()`, so it checks exactly what
Site Health shows, with the project override and the filter applied. It is
meant for a fleet probe over SSH and for agents reading the result.

```bash
wp timber-kit health                                  # table
wp timber-kit health --format=json                    # site, context, counts, checks
wp timber-kit health --check=rest_users_restricted    # comma-separated ids
wp timber-kit health --category=security
```

- **Exit code:** `0` all good, `1` something `recommended` or a check that
  could not run (status `error`, the other checks still run), `2` something
  `critical`, `3` no true answer possible: `--skip-plugins`, or an unknown id.
- **Fresh by default:** checks that cache a measurement measure again
  (`timber_kit_health_use_cache`); `--cached` lets them answer from the cache.
- **No mailbox names:** e-mail addresses keep only their domain
  (`***@example.cz`); `--unmasked` prints them in full.
- **Context:** the JSON names the SAPI, PHP, WordPress and kit versions, and
  the image backend with the formats it knows. Image checks measure the PHP
  that runs them, and WP-CLI can run another PHP build than the web server.
- Do not pass `--skip-plugins` or `--skip-themes`: the first is refused, the
  second does not load the kit.

#### Package assets reachable

The `package_assets_reachable` check (category `timber-kit`) is registered
only when `$admin_resizable_sidebar` is `true`. It requests the sidebar
stylesheet and the sidebar script from the package `vendor/` directory as an
anonymous visitor. Each file gets a `HEAD` request (5 second timeout, no
redirects). Only a `HEAD` answer of 403, 404, 405 or 501 is repeated as `GET`:
a host may reject `HEAD` (405 or 501), and only a `GET` carries the 403 body
that tells the two causes apart. A loopback error or any other `HEAD` status
ends that file's probe at once.

| Answer per file | Result |
| --- | --- |
| 200 for every file | `good` |
| 403 or 404 for any file | `recommended`. Names each blocked file, both causes and the fix for each: the theme `.htaccess` denies `vendor/` without the static-file allow rule (see [§ Gutenberg](#gutenberg)), or the web server user cannot enter a `vendor/` directory (mode 750 with ACL `group::---`; fix with `setfacl -m g::--x` or `chmod g+x` on `vendor/` down to the package). A 403 body with `Server unable to read htaccess file` points to the second cause. A file that could not be verified is named too |
| loopback error or other status for any file, none blocked | `recommended` ("could not verify"), never critical. Names each such file |

The check never changes `.htaccess`, file modes or ACLs. It only reports.

#### BreadcrumbList rendered

The `breadcrumb_list_rendered` check (category `seo`) is registered only while
`$seo_suppress_plugin_breadcrumb` removes the SEO plugin's `BreadcrumbList`:
the flag is `true`, an SEO plugin is detected, and the plugin's own breadcrumb
switch is not on. On every other site it is absent and sends no request.

It requests one page as an anonymous visitor (`GET`, 5 second timeout, no
redirects): the newest published post of the first public post type that has
one. It never requests the home page, the static front page or the posts page,
because a home page can carry no breadcrumb by design. Only live markup counts:
a JSON-LD node whose `@type` is or contains `BreadcrumbList` or
`http(s)://schema.org/BreadcrumbList` (top level, a list, `@graph` or nested),
or a microdata element with `itemscope` whose `itemtype` tokens include
`http(s)://schema.org/BreadcrumbList`. The word in a JSON-LD string value or in
page text does not count. Markup inside an HTML comment or inside a script,
style or textarea element does not count. An invalid JSON-LD block is skipped,
and the other blocks still count.

| Answer | Result |
| --- | --- |
| 200 with a `BreadcrumbList` | `good` |
| 200 without a `BreadcrumbList` | `recommended`. Names both fixes: render a breadcrumb in the theme, or set `$seo_suppress_plugin_breadcrumb = false` to keep the SEO plugin's list |
| loopback error, redirect or other status | `recommended` ("could not verify"), never critical |
| no published post | `good`, no request |

`Seo\BreadcrumbSchema::resolve()` returns the running SEO plugin and its own
breadcrumb switch, the input to `BreadcrumbSchema::shouldSuppress()`. The check
uses it to decide registration.

#### utf8mb4 charset audit + conversion

The `utf8mb4_tables` check (category `database`) audits every prefix-scoped
table via `information_schema`: non-utf8mb4 tables (plugin tables keep their
install-time charset forever), column-collation overrides, and mixed utf8mb4
collations — the classic source of *Illegal mix of collations* errors and
silent `?` degradation of 4-byte characters (emoji, some CJK).

Remediation is a separate, explicit WP-CLI command that **never converts
implicitly** — `--apply` requires selecting concrete tables:

```bash
wp timber-kit convert-utf8mb4                                  # dry-run plan
wp timber-kit convert-utf8mb4 --apply --tables=wp_foo,wp_bar   # convert exactly these
wp timber-kit convert-utf8mb4 --apply --all                    # conscious full convert
```

The target collation is the **dominant utf8mb4 collation already present in
the database** (majority vote, tie-break toward core tables; `--collate=`
overrides). Tables with COMPACT/REDUNDANT row formats and long indexed
columns are flagged (767-byte index-prefix limit) and require `--force`.

### Seo

Everything the kit knows about an SEO plugin lives under `src/Seo/`
(`Plugin`, `Canonical`, `PagedRequest`, `Pagination`, `Yoast`, `Aioseo`) —
enforced by a boundary test, `tests/Unit/Architecture/SeoBoundaryTest.php`, the
same way `src/Breeze/` is enforced by `BreezeBoundaryTest`.

`Plugin::detect()` picks one plugin when more than one is loaded (AIOSEO wins
— it is the migration target) and is used by both capabilities below, so the
two never disagree about which plugin is running.

| Capability | Yoast | AIOSEO |
| --- | --- | --- |
| canonical | ✅ | ✅ |
| title | n/a — plugin retiring | not yet |
| og:image | n/a — plugin retiring | ✅ (`SocialImageBridge`) |
| sitemap path | ✅ (`Breeze\WarmupSitemap`) | ✅ (`Breeze\WarmupSitemap`) |

`n/a — plugin retiring` is a decision, not an omission: Yoast is the plugin
being migrated away from on this fleet, so writing its title adapter would be
work invested in a dependency on its way out. AIOSEO carries canonical only
for the matching reason on the other side — its title support is real but not
yet written.

#### Self-referencing canonical on paginated routes

A listing rendered by a block on an ordinary page is singular as far as an SEO
plugin is concerned — it sees one post, not an archive — so the plugin
resolves the canonical to `get_permalink()` and every page of the listing
claims to be page one. `Canonical::register()` fixes this by putting the
pagination segment back onto the canonical it hands to whichever plugin is
active, reading the segment itself (`page`, or a site's own
`$wp_rewrite->pagination_base`) rather than assuming it.

A manual canonical — Yoast's and AIOSEO's editors both offer the field — is
left alone whenever it points somewhere other than the current request:
pagination is only appended when the canonical, with any existing pagination
stripped, still describes the page being served. An editor canonicalising
`/blog/` to `/campaign/` keeps every page of the listing pointing at
`/campaign/`, unpaginated.

Gated by `$seo_canonical_pagination` on `Base extends StarterBase`, default
`true` — a deliberate, approved exception to this package's own default-off
rule for new behaviour (`AGENTS.md` § Feature flags & breaking changes). It is
safe on: a site whose listings are real post-type archives already gets a
correct canonical from its plugin, and re-deriving it from that same canonical
is idempotent, so the filter is a no-op there. Turn it off only for a site
that needs the old, unfiltered behaviour:

```php
protected bool $seo_canonical_pagination = false;
```

### WpmlMenuSyncReadOnly

`Parisek\TimberKit\Wpml\MenuSyncReadOnly` discards the database writes of a plain page load of WPML → WP Menus Sync.

WPML writes to the database when that screen only loads. `ICLMenusSync::init()` runs on `init` priority 20 and repairs menu items while it builds the preview. One visit, closed without confirming, removed 56 items from four main menus and rewrote 230 `icl_translations` rows.

**A logged-out request is enough.** `init` runs before WordPress checks the session, so the repairs happen and only then does `admin.php` redirect to the login form. Measured on a WPML 4.9.7 site: the URL fetched with no cookie answers 302 and still changes 94 rows. A crawler that finds the address can break the menus. The guard covers that request too, because `is_admin()` is already true there.

The guard applies where WPML sets up menu sync: `is_admin()` and a `page` value that contains `<ICL_PLUGIN_FOLDER>/menu/menu-sync/menus-sync.php`, case-insensitive. On `init` priority 1 it runs `SET autocommit = 0` and checks that `SELECT @@autocommit` returns 0. On `shutdown` priority `PHP_INT_MIN` it runs `ROLLBACK` and `SET autocommit = 1`. The preview still renders. It does not use `START TRANSACTION`, because a WPML TM upgrade on `init` priority 10 can send DDL, and DDL commits implicitly.

**WPML 5.4 and later.** The screen is now the Menus tab of WPML → Translations (`page=tm/menu/main.php&tab=menus`). WPML 5.4 repairs the menus while that tab renders. It opens the same tab when the address names no tab and the user or the licence has no Dashboard. So the guard does not read the address: it starts on `admin_enqueue_scripts` priority 1, when WPML has announced the tab. Other tabs of that page write as usual. WPML 6.0 writes nothing on the tab. The guard stays off there, except on a classic theme without menus, menu support and navigation posts, where WPML 6.0 announces the tab too. The guard reads `page` as WordPress does, so extra slashes do not get past it. On this page it also drops the `noheader` parameter, because without the admin header the hook does not run. The old address still writes in both versions, and the guard still covers it.

The guard fails closed. It stops the request with `wp_die()` (HTTP 403) when it cannot prove the rollback. On the Menus tab the page has started to print by then, so the status can stay 200, but WPML still does not write. The reasons:

- the `information_schema` query fails;
- a mandatory table is missing (`posts`, `postmeta`, `options`, `term_relationships`, `term_taxonomy`, `terms`, `icl_translations`);
- a table is not InnoDB (`icl_strings` and `icl_string_translations` may be absent);
- autocommit stays on;
- the guard registers after `init` priority 1 has started (it also calls `_doing_it_wrong()`).

Enable it with the `$wpml_menu_sync_read_only` flag. It is opt-in (default off) because it changes admin behaviour:

```php
class Base extends StarterBase {
    public function __construct() {
        $this->wpml_menu_sync_read_only = true;
        parent::__construct();
    }
}
```

StarterBase hooks `MenuSyncReadOnly::register()` on `init` priority 0, or calls it at once when `init` has already fired. `register()` does nothing unless WPML is active (`ICL_SITEPRESS_VERSION` defined). Without `StarterBase`, hook it yourself before `init` priority 1.

What the guard covers: writes through the global `$wpdb` connection to InnoDB tables during the WordPress request phase. What it does not cover:

- **Other connections.** HyperDB, LudicrousDB or a read/write split can send writes past `$wpdb`.
- **Late shutdown writes.** Shutdown callbacks that run after the rollback commit normally.
- **The preview tree.** It is built before the rollback and stays available to Sync. WPML 4.9 stores it in `$_SESSION['wpml_menu_sync_menu']`. WPML 5.4 and later store it in a transient, which the guard saves again after the rollback. Other sessions and files are not covered either.
- **Sync.** The Sync request (`admin-ajax.php`, action `icl_msync_confirm`) is not guarded and still writes. It reuses the preview tree and does not repeat the repairs that build it. In WPML 5.4 and 6.0 it still takes page items with no page out of the menus (`cleanup_broken_page_items()`). On sloneek, a full Sync of 337 items with and without the guard gave 0 different rows in the guarded main menus. That is one data set, not a proof for every menu shape.
- **Object cache.** An external object cache is not part of the transaction, so the rollback calls `wp_cache_flush()` when `wp_using_ext_object_cache()` is true. A failed flush goes to `error_log`. On multisite or a shared Redis, the flush empties the cache of every site that uses it.

Measured on a live WPML 4.9.7 install (sloneek, production copy, 2026-09-15). Each case has a control run with the guard off, so a zero is evidence rather than an absent trigger.

| Case | Guard on | Guard off |
| --- | --- | --- |
| Page load, logged in | 0 rows | 94 rows |
| Preview POST | 0 rows | — |
| `CREATE TABLE` on `init` priority 10 | 0 rows, table created | 94 rows (with `START TRANSACTION`) |
| One table switched to MyISAM | 403, 0 rows | — |
| `information_schema` query fails | 403, 0 rows | — |
| Logged-out request | 0 rows | 94 rows |
| Full Sync of 337 items | same as before the guard | 0 different rows in the guarded menus |

Rationale and the rejected alternatives: [ADR 0009](docs/adr/0009-wpml-menu-sync-read-only.md).

### WpmlBlockOverride

Runtime override of Copy field values in ACF Gutenberg blocks for WPML-multilingual sites. Hooks `render_block_data` at priority 20 (after WPML's own handlers) and, for ACF blocks rendered in a non-default language, overwrites `attrs.data.<field>` for fields marked `wpml_cf_preferences = 1` (Copy) with the source-language post's value. Attachment IDs (image / file / gallery) are remapped to per-language duplicates via `wpml_object_id`.

Solves the long-standing WPML problem where changing a Copy field (typically an image) in the source language never propagates to translated `post_content` without a manual ATE re-job. ACF configuration becomes the single source of truth for Copy fields — no DB writes, no admin UI, no drift.

Enable it with the `$wpml_block_override` flag on your `Base extends StarterBase` — opt-in (default off) because it changes rendered output. Set it before `parent::__construct()`:

```php
class Base extends StarterBase {
    public function __construct() {
        $this->wpml_block_override = true;
        parent::__construct();
    }
}
```

StarterBase then hooks `WpmlBlockOverride::register()` on `init` when the flag is on. `register()` self-guards on WPML + ACF Pro, so it no-ops where they're absent. If you don't extend `StarterBase`, call it yourself:

```php
add_action( 'init', static function (): void {
    if ( class_exists( \Parisek\TimberKit\WpmlBlockOverride::class ) ) {
        \Parisek\TimberKit\WpmlBlockOverride::register();
    }
} );
```

Requirements (verified at `register()`):

- WPML active (`ICL_SITEPRESS_VERSION` defined)
- ACF Pro active (`acf_get_field_groups` available)

#### What it does

- Bypasses non-ACF blocks, admin context, REST requests, and the default language
- Walks ACF field definitions recursively to find every leaf marked `wpml_cf_preferences = 1` — top-level, plus nested inside repeater / group containers at arbitrary depth
- Generates ACF's flattened block-data key pattern for each Copy field (`items_N_image`, `faq_sections_N_items_M_title`, …) and overrides each from source
- Remaps reference ids to their target-language equivalents via the shared `Helpers::remapWpmlReference()` primitive (so this and the field formatters resolve translated entities the same way), so a translated page points at translated entities — not the source-language ones:

  | ACF field type | Remapped as | Notes |
  |---|---|---|
  | `image`, `file`, `gallery` | attachment | |
  | `post_object`, `relationship`, `page_link` | post | element type resolved per id via `get_post_type()` (a `page_link` holding a raw URL passes through) |
  | `taxonomy` | term | element type is the field's `taxonomy` |
  | `user`, `link`, scalar fields | — | not remapped (`user`: WPML doesn't translate users; `link`: URL handled by WPML's own link conversion) |
- Caches the full block-name → copy-fields index as a single transient with per-request memo
- Skips the persistent transient entirely under `WP_DEBUG` so dev iteration doesn't need manual invalidation
- Emits diagnostic `error_log` lines (`[timber_kit/wpml_block_override] …`) under `WP_DEBUG` for override events and missing source-block matches

#### Filters

| Filter | Args | Purpose |
|---|---|---|
| `timber_kit/wpml_block_override/should_override` | `(bool $default, array $block, string $current_lang, string $default_lang)` | Per-block veto. Default `true` after non-ACF / admin / REST / default-language guards have passed. |
| `timber_kit/wpml_block_override/copy_fields` | `(array $copy_fields, string $block_name)` | Extend or trim the Copy-field discovery for a block. `$block_name` is the **short** name (no `acf/` prefix). `$copy_fields` shape: `[ ['field' => array, 'path' => array<int, array{name,type}>], … ]`. |

Note the two filters receive the block name differently: `should_override` gets the full parsed block (`$block['blockName']` is `acf/foo`), while `copy_fields` gets the short name (`foo`).

**`should_override` and duplicate blocks.** The veto runs *before* positional pairing, so it must be deterministic per block **name**, not per **instance**. If a page has 2+ blocks of the same name and you veto only some instances, the surviving ones' ordinals shift and pair with the wrong source block (silently applying a sibling's Copy value). Decide per block *type*, as the examples below do — never per individual occurrence.

#### Disabling / opting out

**Per project** — the simplest opt-out is to not call `register()` from the theme. To force it off at runtime even where `register()` already ran (e.g. a shared bootstrap), veto every block:

```php
add_filter( 'timber_kit/wpml_block_override/should_override', '__return_false' );
```

**Per page, by translation editor** — WPML lets an editor choose, on the original, whether a page is translated in a WPML editor or in the WordPress editor (Language box, "Translate with"). With the WordPress editor each language owns its blocks, so a translation's own image must not be replaced by the source's. Opt in with a second flag:

```php
$this->wpml_block_override = true;
$this->wpml_block_override_skip_wp_editor = true;
```

StarterBase then hooks `WpmlBlockOverride::skipWordPressEditorPages()` on `should_override` at priority `PHP_INT_MAX`, so it runs after your own `should_override` callbacks at any lower priority: it only turns `true` into `false`, and such a callback cannot undo it. Only a callback you add later at `PHP_INT_MAX` itself runs after it; to turn the veto off, unset the flag or `remove_filter()` it. It asks WPML's own resolver (`WPML_TM_Post_Edit_TM_Editor_Mode::get_editor_settings()`, which WPML 4.9 and 5 both ship: the page choice, then the post type, then the site, with WPML's filters applied) once per page and request, and vetoes every block of a page that uses the WordPress editor. Pages in a WPML editor keep the override. Without WPML Translation Management loaded the editor is unknown, and the override stays on.

Check the site's translation method before you enable it. WPML resolves a page with no choice of its own from the post-type setting, then the site setting, and last from the translation method: with the manual method (`doc_translation_method` `0`, "translate in the WordPress editor") that last step is the WordPress editor. On such a site the flag turns the override off for every page that has no explicit choice, not only for pages an editor switched.

**Per block** — skip specific block types via `should_override` (full `acf/` name here):

```php
add_filter( 'timber_kit/wpml_block_override/should_override', function ( $enabled, $block ) {
    $off = [ 'acf/hero-text', 'acf/booking-form' ];
    return in_array( $block['blockName'] ?? '', $off, true ) ? false : $enabled;
}, 10, 2 );
```

**Per field** — keep the block syncing but drop one field from the Copy set via `copy_fields` (short block name here; the returned list is re-normalized, so re-indexing isn't required):

```php
add_filter( 'timber_kit/wpml_block_override/copy_fields', function ( $copy_fields, $block_name ) {
    if ( $block_name !== 'jumbotron-video' ) {
        return $copy_fields;
    }
    return array_values( array_filter(
        $copy_fields,
        fn ( $entry ) => $entry['field']['name'] !== 'background_image'
    ) );
}, 10, 2 );
```

#### Auditing pages translated in the WordPress editor

`$wpml_block_override_skip_wp_editor` stops the override on pages translated in the WordPress editor. On a running site that changes what some translations render: each one goes from the source value to its own stored value. Before you turn the flag on, list those translations:

```bash
wp timber-kit wpml-block-override-audit
wp timber-kit wpml-block-override-audit --format=csv > audit.csv
```

Each row is a published page where the override changes at least one block today: original ID, post ID, language, changed blocks, URL. Open each one and decide whether its own value is intended or stale. An empty list means the flag changes nothing on this site.

A row can be the original itself. The override takes its source values from the default language, so on a site whose originals are written in another language the original receives the default-language values too.

The command writes nothing. It measures with the skip veto removed, so it gives the same answer before and after the flag is on. It reads the editor mode through `get_editor_settings()`, which WPML 4.9 and 5 both have.

#### Not supported (this iteration)

- `flexible_content` sub-fields — per-layout `sub_fields` require layout-name awareness
- REST API output — `render_block_data` doesn't fire for raw REST responses; out of scope for server-rendered themes

#### Known limitations

**Stale cache on programmatic field registration.** Cache invalidation hooks (`acf/update_field_group` + `save_post_acf-field-group`) do **not** fire for programmatic field registration via `acf_add_local_field_group()`. Code-only changes to `wpml_cf_preferences` will serve stale cache for up to 24 hours on production. Under `WP_DEBUG` the persistent transient is bypassed entirely so dev iteration is unaffected. Production workaround: `wp transient delete timber_kit_wpml_copy_fields_index` in the deploy script, or include a theme-version constant in the cache key.

**Reordered duplicate blocks / rows.** Both same-named blocks and a repeater's rows within a matched block are paired by position, relying on source and translation sharing the same order and count. Add/remove is guarded at **both** levels — if the counts of a block name differ, that name is skipped; if a repeater's row count differs between source and translation, that nested field is skipped (no-op). The one unguarded case is an *equal-count manual swap*: a translation edited independently (not through ATE, which rebuilds from the source and preserves order) where two same-named blocks — or two rows of the same repeater — are reordered without changing the count. Positional matching would then apply one instance's Copy value to the other. There is no stable per-instance id in `post_content` to detect this, and the blast radius is bounded — a Copy value from a sibling of the *same type*, read-time only (no DB writes). If you reorder duplicate blocks or rows in a translation independently, re-run it through the WPML translation editor to restore source order.

### ACFML preference sync

WPML packs custom fields into translation jobs by **exact meta-key lookup**
against one global dictionary (`custom_fields_translation` in
`icl_sitepress_settings`). ACFML fills that dictionary only event-driven — on
admin field-group save (never fires for JSON-only groups) or on value save
through the ACF pipeline (the only producer of indexed keys like
`blocks_0_items_1_title`). ACF meta written **programmatically** (importers,
WPML post duplication, direct `update_post_meta()`) therefore never gets
dictionary entries and is silently excluded from translation jobs, even when
every field declares a correct `wpml_cf_preferences` in its JSON definition.

`wp timber-kit acfml-sync-preferences` reconciles the dictionary with the
code-defined truth: it walks existing postmeta, resolves each key's field
definition via the `_<key>` field-key companion, and registers the **exact**
key with the definition's preference — the same result a manual admin re-save
of every post would produce. Intended as a deploy step after
`wp timber-kit updates`.

```bash
wp timber-kit acfml-sync-preferences                          # dry-run report
wp timber-kit acfml-sync-preferences --apply                  # write the entries
wp timber-kit acfml-sync-preferences --apply --post_type=room_type
wp timber-kit acfml-sync-preferences --prune                  # also report entries of rows that no longer exist
wp timber-kit acfml-sync-preferences --prune --apply          # write the entries and remove those
```

A value without its `_<key>` companion is invisible to this command; run
`wp timber-kit acf-key-rows --apply` first (see § ACF key rows).

Dry-run by default; idempotent (a second run writes nothing); patch-only merge
(never rebuilds the dictionary, removes entries only with `--prune`, existing
`_<key>` companion entries are never overwritten). Keys resolving to **different** preferences across
posts are reported as conflicts and skipped — never guessed. Scope is postmeta
of the current site; on multisite run per-site via `wp --url=…`.

**WPML 5.** WPML 5 resolves a meta key with no dictionary entry at runtime
(`wpml_resolve_custom_field_preferences`), and ACFML 5 supplies rules for
repeater and group rows. On first admin load ACFML's `CollapseSubfieldSettings`
upgrade deletes the dictionary entries those rules already cover. The command
detects the resolver (no version check) and leaves out every key it already
answers with the same preference, so it does not write those entries back. It
still writes top-level keys, keys the rules do not cover, and keys whose field
definition asks for a different preference. A `_<key>` companion is left out
whenever the resolver answers it: its Copy value is only the command's default,
and ACFML answers companions Copy once in localization mode. On WPML 4 nothing changes.

Applying newly-translatable keys triggers WPML's ProcessNewTranslatableFields
background task — affected translations get flagged as needing update, which
is the point: translators see the previously invisible backlog.

**Removing entries of deleted rows (`--prune`).** WPML registers the exact meta
key, and ACF puts the row index into it (`rows_7_title`), so the dictionary keeps
an entry for every repeater or flexible content row that ever existed. On one
site 86 % of the Copy entries were such keys. The size matters where WPML walks
the whole list, such as an import that syncs Copy fields. `--prune` removes an
entry, together with its `_<key>` companion entry, only when all of this holds:

- the key has a row index, and a number inside a declared field name
  (`step_1_title`) does not count as one;
- no postmeta row on the site holds the key or its companion, on any post,
  revisions included. `--post_type` does not narrow this check;
- the key comes from ACF: a declared field has such rows, or the dictionary holds
  the companion. The report counts the others as "not recognised as ACF";
- no `wpml-config.xml` sets the key;
- the entry is set to Copy or Don't translate. Entries set to Translate or Copy
  once need `--include-translatable`: WPML 4 counts them into the hash that says
  whether a translation is up to date, so after their removal the next save of
  any original marks its translations as needing update. A site upgraded from
  WPML 4 can still hold such hashes.

Plain field names always stay, even for a field no post uses yet, because WPML
neither translates nor copies a key without an entry. If a row comes back, saving
the post in the editor or the next run of this command registers it again. Term
meta entries are not covered. WPML 4 also registers the rows of terms and options
pages in this dictionary, so such an entry can go and come back on the next save. In a deploy, run `--prune` without `--apply` to see
the growth; remove the entries by hand when the number is worth it.

### WPML Copy field sync

WPML copies a field marked Copy to the translations when the original is saved.
A writer that bypasses the save (an importer, a WP-CLI script, a migration in
`wp timber-kit updates`) can leave the translations with the old value, and
nothing reports it. `wp timber-kit acfml-sync-preferences` repairs what WPML
knows about the fields; this command repairs the **values**.

```bash
wp timber-kit wpml-sync-copy-fields                        # report: original and translated value of each difference
wp timber-kit wpml-sync-copy-fields --apply --all          # copy the original values
wp timber-kit wpml-sync-copy-fields --post_type=flat
wp timber-kit wpml-sync-copy-fields --apply --post=1651    # one original and its translations
```

- **What it compares:** the keys WPML marks Copy, on originals and their
  translations. That includes repeater rows WPML 5 resolves at runtime, and
  translations in an inactive language, because WPML writes to them too. Fields
  marked Translate are never reported. Attachments are scanned only with
  `--post_type=attachment`.
- **What it accepts as equal:** the id of the translated object in a reference
  field, a missing row against an empty one, and `5` against `"5"`.
- **What it skips:** an ACF value whose original has no `_<name>` key row, or one
  that names another or a deleted field. ACFML cannot tell the field type there and would
  write a wrong id. WPML writes a field to all translations at once, so the field
  is skipped in all of them. The command names these fields; run
  `wp timber-kit acf-key-rows --apply` first, it adds the missing top-level rows. Fields that hold ids are also
  skipped when nothing translates the ids: without ACFML, and for a clone inside a
  repeater, group or flexible content when the cloned field's key has an
  underscore after `field_` (`field_src_agent`), which ACFML does not find.
- **What it leaves alone:** a field whose values changed between the report and the
  write. The command ends with an error; run it again.
- **`--apply` needs a scope:** `--post`, `--post_type` or `--all`.
- **WPML writes a repaired field to all translations**, also to those that match.
  For an image field it stores the original's id there. ACFML translates it when
  ACF reads the field; code that reads the raw meta gets the original's id.
- **`--apply` can delete.** A value that only the translation has is deleted, as
  WPML does on a post save. The report counts these. Read it first.
- **How it writes:** through WPML (`wpml_sync_custom_field`), one field at a
  time, always from the original, so ACFML translates the ids. WPML and ACFML
  callbacks run as on a save: a taxonomy field that saves terms also sets them, and
  a bidirectional field also updates the linked post. The command then compares
  again and ends with an error when a difference is left.
- **What it does not find:** a reference that still holds the source language's
  id. The rows are equal, and WPML 5 and 6 would not repair it. On WPML 4 a link
  field with a value on both sides is not compared, because ACFML 2 rewrites the
  URL while it copies.

Clear the page cache after `--apply`. Scope is postmeta of the current site; on
multisite run per-site via `wp --url=…`. In a deploy, run the report without
`--apply` after `acfml-sync-preferences`.

**Site Health** (with `$site_health`, only where WPML runs): the
`wpml_copy_field_drift` check compares the 500 last modified originals and shows
the first differences. A script that writes only meta does not change the
modified date, so above 500 originals the check says that it saw only a part.

## Block data migrations

A field-shape change on a deployed block leaves the stored content behind: the
schema ships, existing posts keep the old shape, and the block renders empty.
`wp timber-kit updates` runs the rewrites that fix that, Drupal-style — one
run-once update file per change, discovered from the theme, recorded in the
`timber_kit_updates_applied` option.

```bash
wp timber-kit updates status          # what is pending
wp timber-kit updates run --dry-run   # what it would write
wp timber-kit updates run             # write it
```

### The update file

Discovered from `<theme>/updates/NNNN-<slug>.php`,
`<theme>/templates/component/<name>/updates/NNNN-<slug>.php` and
`<theme>/static/templates/component/<name>/updates/NNNN-<slug>.php`; the
`timberkit_update_paths` filter takes the glob list for any other layout. `NNNN` is numbered per component, so parallel branches do not
collide. The file returns a description and a callable:

```php
return array(
    'description' => 'card: gallery rows -> typed repeater rows',
    'run'         => function ( \Parisek\TimberKit\Updates\UpdateContext $ctx ) {
        $summary = $ctx->transformBlocks(
            'acf/card',
            function ( array $data, \WP_Post $post, string $lang ): ?array {
                if ( isset( $data['rows'] ) ) {
                    return null; // already migrated
                }
                return array( 'rows' => … ) + $data;
            },
            array( 12, 34 )
        );

        if ( array() !== $summary['errors'] ) {
            throw new \RuntimeException( 'finished with errors — see log' );
        }
    },
);
```

`transformBlocks()` walks nested `innerBlocks`, calls the transform once per
WPML language with that language's own `WP_Post`, writes a revision per post,
suppresses every write under `--dry-run`, and returns
`scanned / changed / skipped / errors`. Returning `null` skips the block —
which is how an update stays idempotent when the registry is lost, for example
after restoring a database that was dumped post-migration.

`mapAttachment( $id, $lang )` translates an attachment id when data moves
between languages.

### Renaming a block

`transformBlocks()` replaces `attrs.data` and never `blockName`, so it cannot
adopt one block into another. `adoptBlocks()` can:

```php
$summary = $ctx->adoptBlocks(
    'acf/hero',
    'acf/hero-wide',
    function ( array $data, \WP_Post $post, string $lang ) use ( $ctx ): ?array {
        if ( ! empty( $data['video'] ) ) {
            return null; // the target has no video field — leave this one alone
        }
        return $ctx->mapFieldKeys(
            array( 'title' => $data['title'], 'perex' => $data['perex'] ),
            'acf/hero-wide'
        );
    },
    $post_ids
);
```

Same walk, same WPML fan-out, same summary, with three differences that matter:

- It writes both `blockName` and `attrs.name`. ACF resolves the field group
  through `attrs.name`; rewriting only `blockName` yields a renamed block with
  no fields.
- **Unchanged data still writes**, because the rename is itself the change.
  This is the one place where the semantics differ from `transformBlocks()`,
  and the reason `$from === $to` throws: every block would match with the
  short-circuit off, so each run would rewrite every post again. Data-only
  work is `transformBlocks()`.
- Blocks that already carry the target name are left alone, so the second layer
  of idempotence is the default rather than something to remember. One
  exception: a block whose `blockName` is the target while `attrs.name` is
  still the source was renamed by something that forgot the second write, so it
  is repaired rather than skipped.

`mapFieldKeys( $data, 'acf/target' )` resolves each value key's `_`-prefixed
field-key twin — the companion ACF needs to resolve a field — from the target
block's **registered field group**. Reading the group, rather than deriving
`field_<block>_<name>` from the block name, is what makes it correct for a
group authored in the ACF UI (`field_5f3a91c2b7e04`) and for repeater rows,
whose value key carries an index (`items_0_label`) that the sub-field's key
never has. A group's sub-field carries no index (`settings_title`), so
`settings_9_title` is not a valid key and is refused rather than resolved to
the `title` sub-field. Incoming twins are discarded and rewritten, so data
lifted from the old block can be passed straight in.

It refuses rather than guesses. A value key the group does not define throws,
and so does one that **two** fields could flatten to — a top-level `item_label`
alongside a group `item` with a `label` sub-field. A wrong twin makes ACF read
and write a different field than the author meant, which is worse than a failed
run.

**Flexible content is not supported.** Two layouts may each define a field of
the same name, and which one a row uses is recorded in the data
(`content_0_acf_fc_layout`), not in the schema, so resolving by name alone
would return whichever layout comes first. Those keys therefore throw. Map them
by hand until the layout is read.

### Rollout

```
media/assets upload → code deploy (schema + update file together)
→ wp timber-kit updates run --dry-run → wp timber-kit updates run
→ wp timber-kit acfml-sync-preferences --apply   # WPML projects
→ cache purge
```

Take a database backup before the production run. Every write leaves a post
revision, so a rollback is a revision restore per post, plus removing the
update's entry from `timber_kit_updates_applied` if it should run again.

### ACF key rows

ACF stores a field on a post as two meta rows: `<name>` holds the value and
`_<name>` holds the field key. `get_field( '<name>' )` finds a value without its
key row, because ACF resolves the name through the field groups that match the
post. `get_field_objects()`, and so `Helpers::formatFields()`, does not: the key
is **absent** from the result. A theme that moves from `get_field()` to
`formatFields()` then loses the content with no error.

Measured on one WPML site: translations delivered by the Advanced Translation
Editor in 2024 to early 2026 carried their values but not all key rows (166
values on four post types). Saving the original does not restore them. Saving
the translation in the WordPress editor does, but WPML discards such edits on
the next translation round.

```bash
wp timber-kit acf-key-rows                       # report: rows missing per post type and field
wp timber-kit acf-key-rows --apply               # add the missing rows
wp timber-kit acf-key-rows --post_type=faq,review
```

The command reads field names from the field groups ACF matches to each post,
so meta of other plugins is never reported and a name only gets the key of a
field the post really has. It adds missing rows and never changes an existing
one. A second run finds nothing. Scope: postmeta, top-level fields, current
site; term, user and options meta and repeater subfields are not covered.

Run it once before a theme switches to `formatFields()`, and before
`wp timber-kit acfml-sync-preferences`, which skips a value without its key row
for the same reason.

Two more parts keep the state visible and stop it from coming back:

- **Site Health** (with `$site_health`): the `acf_key_rows_present` check
  (category `timber-kit`, registered only where ACF runs) inspects up to 500
  candidate posts and reports the count per post type and field, sample post
  ids and the command. `good` says what it found: either no candidate at all,
  or candidates whose name is not a field of that post.
- **On translation** (`$acf_key_rows_repair_on_translation`, default `true`):
  on `wpml_pro_translation_completed`, which WPML fires after it has copied and
  saved the job's fields, the kit adds the rows the finished translation is
  missing. Once per job, never on a page request. A project opts out with
  `false` in its `Base`.

## Command-line

Every command `StarterBase` registers, in one place. A command missing from this
table is visibly missing; a command missing from prose is not, which is how two
of these went undocumented for several releases.

| Command | What it does |
|---|---|
| `wp timber-kit updates` | Runs pending block-data migrations. See § Block data migrations. |
| `wp timber-kit health` | Runs the kit's health checks, the same set Tools → Site Health shows. Table or `--format=json`, exit code 0/1/2 by the worst result. Read-only. See § Health checks from WP-CLI. |
| `wp timber-kit prune-originals` | Deletes preserved full-resolution originals of `-scaled` images. See § Media processing. |
| `wp timber-kit rescale-originals` | Re-runs the upload pipeline from preserved originals, so a raised `$big_image_size_threshold` reaches existing `-scaled` images. Dry-run by default, `--apply` to write. See § Media processing. |
| `wp timber-kit svg-dimensions` | Derives and stores intrinsic `width`/`height` for SVG attachments that have none. See § SVG dimensions. |
| `wp timber-kit convert-utf8mb4` | Converts legacy `utf8` tables and columns to `utf8mb4`. |
| `wp timber-kit acf-key-rows` | Finds ACF values without their `_<name>` key row, which `Helpers::formatFields()` cannot see. Dry-run by default, `--apply` to add the rows. See § ACF key rows. |
| `wp timber-kit acfml-sync-preferences` | Reconciles WPML translation preferences for programmatically written ACF meta; `--prune` also removes entries of rows that no longer exist. Dry-run by default, `--apply` to write. See § ACFML preference sync. |
| `wp timber-kit wpml-sync-copy-fields` | Finds translations whose Copy fields no longer match the original. Dry-run by default, `--apply` to copy the original values. See § WPML Copy field sync. |
| `wp timber-kit wpml-cleanup-theme-domain` | Purges WPML String Translation rows and compiled files left behind for a text domain that is no longer registered with ST. See § WPML theme-domain cleanup. |
| `wp timber-kit wpml-block-override-audit` | Lists the published pages `$wpml_block_override_skip_wp_editor` would change. Read-only. See § Auditing pages translated in the WordPress editor. |
| `wp timber-kit outage-screen` | Installs the drop-ins that serve the theme's prerendered outage screen. See § Outage screen. |
| `wp timber-kit migrate-image-cache` | Moves existing resizer cache derivatives into the source-path layout, ahead of enabling `$resizer_source_path_in_cache_key`. Dry-run by default, `--apply` to write. |
| `wp timber-kit clear-image-cache` | Deletes resizer derivatives so they regenerate: all, one `--format`, or selected images by attachment ID or file name. Dry-run by default, `--apply` to delete. See § Clearing the image cache. |
| `wp timber-kit regenerate-image-cache` | Re-encodes resizer derivatives at their existing paths, so none of them is ever missing. Dry-run by default, `--apply` to write. See § Regenerating the image cache. |

Write flags differ between commands: `acf-key-rows`, `acfml-sync-preferences`, `wpml-sync-copy-fields`, `migrate-image-cache`, `rescale-originals`, `clear-image-cache` and `regenerate-image-cache` write only with `--apply`; `wpml-block-override-audit` only reads; the others write by default and take `--dry-run`. Check `wp help timber-kit <command>`.

---

## Outage screen

WordPress shows a fallback screen in three states, and in none of them can the
theme render one:

| State | Entry point | Status | What is alive |
|---|---|---|---|
| A `.maintenance` file in the site root — written by `wp maintenance-mode activate`, **and by core itself during every core and plugin update** | `wp_maintenance()` in `wp-settings.php`, before plugins and theme | `503` + `Retry-After` | PHP and the filesystem |
| The database is unreachable | `wpdb::dead_db()` | `503` + `Retry-After` | PHP and the filesystem. No options, no translations |
| A fatal PHP error | `WP_Fatal_Error_Handler::display_error_template()` | `500`, no `Retry-After` | A crashed WordPress — which the drop-in still does not use |

All three `require_once` a drop-in in `wp-content/`, and none sends a status
header first. This command generates those three files:

```bash
wp timber-kit outage-screen install   # write maintenance.php + db-error.php + php-error.php
wp timber-kit outage-screen status    # installed / stale / not ours / absent, and is the screen there
wp timber-kit outage-screen remove    # take back only the files it generated
```

### Why the fatal-error state carries a different status

`503` means a planned, bounded outage, and monitoring reads it that way — some
of it suppresses alerts on a `503` that carries `Retry-After`. A crash is
neither planned nor bounded, and the one thing it must not do is look routine.
`Retry-After` is dropped for the same reason: nobody knows when a crash clears,
so the header would be a guess presented as a promise.

The three states cannot collide. `WP_Fatal_Error_Handler::handle()` returns
immediately while `wp_is_maintenance_mode()` holds, so an update always serves
`maintenance.php` and never a `500`.

### The recovery e-mail survives

`php-error.php` replaces the error **template**, not the handler. Core sends the
recovery-mode mail in `handle()` before it reaches the template, so the drop-in
cannot cost an administrator the way back in. Replacing
`wp-content/fatal-error-handler.php` would be the change that could — this is
not that change.

The generated files send their status + no-cache headers and
`readfile()` the screen the **theme** rendered ahead of time — with
`parisek/styleguide` >= 1.13's `vendor/bin/styleguide maintenance:render`, which
writes `static/templates/component/maintenance/maintenance.html`. This package
serves the file; it does not produce it.

Two properties of the generated files are load-bearing, which is why they are
generated rather than described in a wiki somewhere:

- **They depend on nothing** — no Composer autoloader, no WordPress function
  beyond the `WP_CONTENT_DIR` constant, no database. For two of the three that
  is all there is. `php-error.php` runs inside a loaded WordPress, where a WP
  function call would appear to work, and holds to the same rule anyway: an
  outage screen may not depend on the thing that just crashed.
- **They never return early.** WordPress prints nothing of its own after the
  `require_once`, so a drop-in that returns when the screen is missing serves a
  blank page. Every path prints something; without the theme's screen, one
  plain sentence.

`install` is idempotent, writes atomically (a live request can be reading the
file — reinstalling during an active outage is normal), and refuses to touch a
drop-in it did not generate.

**Multisite:** `wp-content/` is shared across the network while the theme is
per-site, and no drop-in can resolve the current site — `db-error.php` has no
database to ask. Every site therefore serves the screen of whichever site the
command ran against, and `install` says so rather than leaving it to be found
during an outage.

**The 10-minute expiry.** WordPress ignores `.maintenance` once its timestamp is
600 seconds old. That cannot be extended from a drop-in or from the
`enable_maintenance_mode` filter — `wp_is_maintenance_mode()` checks the expiry
before both, and the filter can only turn maintenance mode *off*. The only lever
is the timestamp itself, which is the deploy script's business (`wordpress-base`
writes it forward-dated).

---

## WPML theme-domain cleanup

Once a project runs with `$wpml_theme_domain_authoritative` on — the default —
the theme's text domain sits in String Translation's excluded-domains list
(`icl_st_settings`), injected at read time and never saved. The legacy
auto-registration then skips the theme's strings, and the `.mo` files the
theme ships become the single source. WPML still loads its compiled
`wp-content/languages/wpml/<domain>-<locale>.mo` for an excluded domain, and
WordPress answers from the first file loaded, so the flag also refuses that
file at `pre_load_textdomain`. The theme's `.mo` from git therefore wins
at runtime even where a compiled file exists.

This command cleans up what is left: rows registered before the switch, which
translators still see in the ST screens, and the compiled files on disk.
String Translation 3.5.x also registers untranslated strings through a second
path that ignores the list, so there a complete theme catalogue matters, and
the command is worth re-running after strings were added. ST 5.0 checks the
list on that path too.

While the flag is on, it owns the theme domain's entry in the list: the entry
is never saved, even when an admin ticks it in the ST screen. Switch the flag
off first to store it for good.

Earlier versions of the flag filtered `icl_sitepress_settings['st']`. String
Translation never reads the list from there, so on those versions the flag
excluded nothing.

```bash
wp timber-kit wpml-cleanup-theme-domain --dry-run   # report only, deletes nothing
wp timber-kit wpml-cleanup-theme-domain             # report, ask, then delete the rows and compiled files
wp timber-kit wpml-cleanup-theme-domain --yes       # delete without asking
```

The command has no `--apply` flag. It cleans the active theme's text domain;
`--domain=<domain>` names another one.

---

## Cache warm-up (Breeze)

Everything in this package that knows about Breeze lives under `src/Breeze/`
(`Parisek\TimberKit\Breeze`). A project that does not run the plugin can treat
that whole directory as dead weight, and a test in the suite fails the build if
Breeze is named anywhere else under `src/` — the boundary is enforced, not just
documented. The one exception is `StarterBase`, which keeps the opt-in flags.

The class was called `BreezeWarmupSitemap` before the move; the old name still
resolves through an alias.

`Breeze\WarmupSitemap` feeds Breeze's Cache Warmup preloader with every URL from
the site's XML sitemap via the `breeze_preload_urls` filter.

Breeze 2.5 re-warms the cache after a full purge, but its own URL sources are
the homepage, a few auto-detected pages, and a manual list capped at 30 entries
— so on a real site most pages are rebuilt by the first visitor to ask for them.
The class discovers the sitemap, follows a sitemap index recursively within
bounded limits, and merges the result in.

**Which sitemap it asks for** depends on what the project runs, checked in this
order — the first provider that answers wins:

| Provider | Detected by | Root |
| --- | --- | --- |
| AIOSEO | `aioseo()` / `\AIOSEO\Plugin\AIOSEO` | `/sitemap.xml` |
| Yoast SEO | `WPSEO_VERSION` / `\WPSEO_Sitemaps`, **and** its XML-sitemap switch on | `/sitemap_index.xml` |
| WordPress core | nothing else answered | `/wp-sitemap.xml` |

Each plugin is recognised by a symbol it defines, never by the active-plugin
list: a must-use load, a renamed directory or a bundled copy all keep the
symbol and lose the list entry.

Yoast additionally has to be *serving* a sitemap. It carries a switch that
turns its XML sitemap off, and when it is off core serves `/wp-sitemap.xml`
again — so a site in that state answers on the core path and 404s on Yoast's.
A symbol proves the plugin is loaded; it does not prove the plugin does the
thing being asked about.

**When the list is empty, Site Health says so.** With `$breeze_warmup_sitemap`
on, the `warmup_sitemap_resolved` check reports a stored-but-empty URL list as
critical. Everything upstream of it degrades quietly on purpose — an empty
sitemap result is a normal return value and the refresh job swallows
throwables by contract, because a sitemap outage must never surface as a fatal
in cron. That is right for the purge path and useless to an administrator, and
this check is the one place the silence is broken. A list that has simply not
been built yet counts as good; the first purge after activation schedules it.

**Yoast is named rather than left to the core fallback**, and that is not a
convenience. Yoast redirects `/wp-sitemap.xml` to its own index with a 301, and
every fetch here sends `redirection => 0` on purpose — following a redirect is
the SSRF surface this module closes. So on a Yoast site the core path does not
degrade to a slower answer, it degrades to **no** answer: the response code
lands outside 200-299 and the body is dropped. The refresh then stores an empty
list and says nothing, because an empty result is a normal return value and the
cron job swallows throwables by contract.

**`timberkit_warmup_sitemap_url`** overrides the resolved address — for a
provider this list does not know yet, or a site serving its sitemap from a
non-default path. It receives the resolved URL and the detected provider key:

```php
add_filter( 'timberkit_warmup_sitemap_url', function ( string $url, string $provider ): string {
    return 'https://example.com/custom-sitemap.xml';
}, 10, 2 );
```

A returned value that is not a string, or a URL on another host, is ignored and
the detected path is used instead. The same-host guard would reject it at fetch
time anyway; refusing it here keeps the guard and still warms the site, rather
than silently warming nothing because one callback was wrong.

`fetchSitemapUrls()` deduplicates by **canonical URL form**, not by exact
string: two spellings of the same page — differing only in trailing slash,
scheme case, default port, or fragment — collapse to one entry, and the
first-seen spelling wins. Warming the same page twice under two spellings
would waste a slot of the URL cap.

### Ordering the warmup list by importance

By default the sitemap-sourced URLs are merged in whatever order the sitemap
generator emitted them, and Breeze warms its queue strictly front to back —
so that order decides how long after a purge a page stays cold.
`$breeze_warmup_priority` (default `false`) replaces it with a computed
ordering, scored during the deferred refresh and stored ready to serve, so
the purge-time filter still pays no cost that grows with the sitemap's size.
Requires `$breeze_warmup_sitemap` — on its own it has nothing to order.

```php
class Base extends StarterBase {
    public function __construct() {
        $this->breeze_warmup_sitemap  = true;
        $this->breeze_warmup_priority = true;

        parent::__construct();
    }
}
```

Score is a sum of independent signals, so a fresh page in a menu outranks a
menu page nobody has touched in a year:

| Signal | Default weight | Notes |
| --- | --- | --- |
| `front_page` | 1000 | A language's homepage. |
| `manual` | 800 | Already in Breeze's own preload list. |
| `menu` | 500 | Linked from a registered nav menu. |
| `types` | `[]` | Per-post-type points, keyed by post type slug. Empty by default. |
| `freshness` | `2 => 300, 7 => 200, 30 => 100, 365 => 25` | Points by `<lastmod>` age in days, ascending buckets. Anything older, missing, unparseable, or **in the future** scores 0. |

Override the map wholesale in `$breeze_warmup_priority_weights`, or adjust it
per project with the `timberkit_warmup_priority_weights` filter (runs once,
at registration — not per purge).

A future `<lastmod>` scores 0 rather than the top freshness bucket: scheduled
content is not fresh content, and a broken `lastmod` must never be able to
shoot a URL to the front of the queue.

`types` is keyed by post type slug, for example:

```php
class Base extends StarterBase {
    public function __construct() {
        $this->breeze_warmup_priority_weights = array(
            'front_page' => 1000,
            'manual'     => 800,
            'menu'       => 500,
            'types'      => array( 'realizace' => 150 ),
            'freshness'  => array( 2 => 300, 7 => 200, 30 => 100, 365 => 25 ),
        );

        parent::__construct();
    }
}
```

The post type is derived from the **sub-sitemap filename**, not looked up in
the database: `wp-sitemap-posts-<type>-N.xml` for core, `<type>-sitemap.xml`
for AIOSEO and Yoast alike (Yoast appends an index when a type spills over one
file — `blog-sitemap2.xml` — which the pattern allows for). A URL whose
sub-sitemap doesn't match either shape gets no type, so its `types` weight is
0. The structural indexes (`author`, `date`, `product_attributes`, `rss`,
`additional`) are excluded on purpose — they share the `<name>-sitemap.xml`
shape but aren't post types. `author` comes from both plugins, the rest from
AIOSEO. A
taxonomy sitemap can't be told apart from a post-type one by filename either,
so it falls through to weight 0 as well. If a `types` weight seems to have no
effect, check the sub-sitemap's filename first.

Three things worth knowing before this ships to a real sitemap:

**Freshness reads `<lastmod>`, which is the date of the last edit, not of
publication.** A ten-year-old page with a fixed typo therefore ranks as
fresh. The signal is free — it is already in the XML we parse — and
resolving real publication dates would mean matching URLs back to posts
through WPML and custom permalinks.

### Naming pages yourself

The scorer treats Breeze's own manual list as a strong signal, but that list
lives in a `wp_options` row: it cannot be reviewed, carries no reason for any
entry, differs per environment by accident, and a database import wipes it —
after which the site quietly stops warming what mattered.

`$breeze_warmup_urls` is the same signal, kept in the theme:

```php
protected array $breeze_warmup_urls = array(
    '/blog/',
    '/cs/blog/',
    'https://example.de/blog/',
);
```

It merges into `manual` at the weight that source already carries. It adds an
input, not a tier: ordering, weights and the cap are untouched.

**Relative or absolute, and the difference matters.** A relative path is right
most of the time — the same code runs on ddev, on staging and in production, and
an absolute URL would be silently wrong on two of the three. An absolute URL is
needed when the target is not on `home_url()`'s host at all, which under WPML's
domain-per-language negotiation is every language but the default.

Both are resolved rather than trusted. An entry naming a post or a page becomes
its ID and comes back as `get_permalink()`, so what is stored is this
environment's own URL in this environment's own language. **An entry that
resolves to nothing is dropped**, so a deleted page stops being warmed without
anyone having to remember the list exists.

An entry that names a post keeps its post type, so a `types` weight applies to
it even when the sitemap does not list the page. `CuratedUrls::entries( $list )`
returns the resolved list as `url => array( 'needs_probe' => bool, 'type' => string )`,
with an empty type for anything that is not a post.

`url_to_postid()` cannot see term archives, so those are kept as URLs and
verified with one `HEAD` during the cron refresh — never on the purge path,
which runs while an editor waits for a save. A probe that fails outright keeps
the entry: one flaky lookup must not empty a curated list.

Filterable as `timberkit_warmup_curated_urls`, and its 200-entry cap as
`timberkit_warmup_curated_max_entries`, for projects that keep configuration in
an mu-plugin rather than in the theme subclass. Unlike the weights filter this
one need not be pure — nothing fingerprints it — but a change is picked up at
the next refresh rather than the next purge.

**The cap is not the whole cost.** `timberkit_warmup_sitemap_max_urls`
(default 200) applies only to sitemap-sourced URLs. Entries Breeze itself
supplies are warmed on top of it, and every language's homepage and menu
items are guaranteed even when that pushes the total over the cap — the cap
is soft by design. Budget roughly 200 origin renders and about three and a
half minutes of warming, plus Breeze's own entries, plus any guarantee
overflow.

**Warming a page nobody visits within the cache TTL (24 hours by default) is
wasted work** — the cache expires before the visitor arrives. That 24 hours
is Breeze's own page-cache expiry setting; it is unrelated to this class's
`CACHE_TTL` (one hour), which governs a different clock — how long the
stored URL list itself is trusted before a refresh is scheduled. A practical
way to size the cap: count how many URLs got at least one pageview
yesterday; that number is the cap.

### Draining the tail the cap left behind

`$breeze_warmup_priority` picks what gets warmed first; it does not warm what
the cap excludes. `$breeze_warmup_tail` (default `false`) keeps going after
the purge: every five minutes it dispatches another batch of the excluded
URLs to Breeze's preloader, in the same score order, until the tail runs out
or the next purge resets the run. Requires both `$breeze_warmup_sitemap` and
`$breeze_warmup_priority` — on its own there is no ordering to drain.

```php
class Base extends StarterBase {
    public function __construct() {
        $this->breeze_warmup_sitemap     = true;
        $this->breeze_warmup_priority    = true;
        $this->breeze_warmup_tail        = true;
        $this->breeze_warmup_tail_batch  = 100;

        parent::__construct();
    }
}
```

Each tick checks Breeze's own preload queue (`breeze_preload_queue`) first
and stands aside while it is non-empty, so the tail drain never competes with
Breeze for the same origin renders. A skipped tick still schedules its
successor — the chain only ends when the tail itself is exhausted.

**This never reaches "done", and that is by design.** A full purge can arrive
several times a day, and each one starts the tail over from its head. On a
busy site, only part of the tail is ever covered in one run — but because the
tail is in score order, the part covered is always the most valuable part.
Do not size this feature expecting the whole sitemap to eventually go warm;
size it expecting the top of the tail to stay warm continuously.

**The batch size does not multiply out the way it looks.** `$breeze_warmup_tail_batch`
of 100 per five-minute tick reads as 1200 URLs an hour, but that arithmetic
only holds if every tick fires — and a tick fires only when Breeze's own
queue is idle. Real throughput on a site that purges and warms constantly is
lower. Size the batch by the origin-render budget you can afford in a tick
that does run, not by the hourly total the multiplication suggests.

**The cursor counts URLs dispatched, not URLs warmed.** Each tick hands its
batch to `Breeze\Cache\Breeze_Cache_Preloader::preload_url()`, which returns `void`
and may reject a URL outright. The tail advancing past a URL means it was handed
to Breeze, not that the origin rendered it. There is no confirmation signal
to build on: Breeze does not report back.

**Without the preloader the tail stops.** When Breeze is inactive or the class
is missing, a tick logs one line, keeps the cursor and schedules no successor.
The next purge starts the tail again.

**The five-minute interval is fixed, not a filter.** `$breeze_warmup_tail_batch`
is the only knob; the tick's own cadence stays constant so the brake against
Breeze's queue behaves predictably. `$breeze_warmup_tail_batch`, like
`$breeze_warmup_priority_weights`, is read once, at registration — changing
it at runtime after that has no effect. Filterable independently:
`timberkit_warmup_tail_batch` (also applied once, at registration) and
`timberkit_warmup_tail_max_urls` (default 5000) which caps how many excluded
URLs are stored as the tail in the first place — a safety bound distinct from
the sitemap URL cap.

**A cold start rescues itself.** A purge schedules the first tick and resets
the tail's cursor immediately, but the tail's *contents* are only written
later, by the deferred refresh. If the first tick runs before that refresh
has written anything, it finds an empty tail and ends the chain — nothing
else would ever restart it. To close that gap, the refresh itself schedules a
tick whenever it writes a non-empty tail, so the chain resumes once the
tail actually has something to drain.

**Tail draining refuses to wire on multisite.** The brake reads Breeze's
`breeze_preload_queue` option, and Breeze scopes that option per blog on
multisite — every site's brake would read "idle" regardless of what any
other site's queue is doing, and the drain from every site would pile onto
whatever origin actually serves the requests. Rather than run without a
working brake, `register()` detects `is_multisite()` and leaves the tail
hooks unwired there, even when `$breeze_warmup_tail` is `true`.

### Preload chain health

The Site Health check `preload_chain_healthy` (category `caching`, needs
`$site_health`) watches Breeze's own preload queue for silent stalls. Breeze
drives that queue through an Action Scheduler loopback; when the loopback
can't reach the site, the queue simply stops advancing and nothing anywhere
reports it. The check flags a queue that hasn't made progress in the last
minute.

### Ad parameters and the page cache

Breeze serves an ad click from the page cache only when it knows every query
parameter in the URL. It knows `utm_source` or `gclid`. It does not know the
HubSpot parameters (`hsa_acc`, `_hsenc`, `hsCtaTracking` and others), `utm_id`,
`li_fat_id` or `srsltid`, so such a URL renders in PHP on every click.

The kit adds the names in `AdParameters::DEFAULT_NAMES`. Breeze compares whole
names, so a new `hsa_` parameter has to be added by name. Breeze reads its list before plugins and the theme
load, so `wp-config.php` has to load one file, above the line that loads
`wp-settings.php`:

```php
if ( is_readable( __DIR__ . '/wp-content/themes/<theme>/vendor/parisek/timber-kit/wp-config/breeze-ad-parameters.php' ) ) {
    require_once __DIR__ . '/wp-content/themes/<theme>/vendor/parisek/timber-kit/wp-config/breeze-ad-parameters.php';
}
```

The list then follows the kit version. Without an active Breeze the line does
nothing. If the site already has its own block with these names, replace it.

**Change the list for one site** with a normal filter in the theme. It gets the
whole list, Breeze's own names included:

```php
add_filter( 'timber_kit_breeze_ad_parameters', function ( array $names ): array {
    $names[] = 'partner_id';                       // also ignore this one
    return array_diff( $names, array( 'srsltid' ) ); // the template reads this one
} );
```

Exclude a parameter when PHP has to read it: Breeze removes an ignored
parameter from the request before WordPress runs. The theme loads too late for
Breeze, so the kit stores the difference in
`wp-content/timber-kit-breeze-ad-parameters.json`. A change applies from the
second uncached request after a deploy. The file exists only while the filter
changes something. The filter has no effect on multisite.

The Site Health check `breeze_ad_parameters` (category `caching`, needs
`$site_health`, registered only when Breeze is active) reports a missing line
and prints the one for this site (also when another source adds the names,
because a hook in the theme looks the same and comes too late), reports changes that could not be stored, and
asks for Breeze 2.6.5 or later. Older versions drop the ignored parameters when
WordPress redirects, for example to add a trailing slash.

| Method | Use |
| --- | --- |
| `AdParameters::registerEarly()` | Hook the list before WordPress loads. Does nothing once WordPress has started. The `wp-config` file calls it. |
| `AdParameters::isRegistered()` | Whether `wp-config.php` loaded that file. |
| `AdParameters::extend( $names )` | The hook body: Breeze's list with the kit's names and the stored changes. |
| `AdParameters::wanted()` | The full list after the project's filter. |
| `AdParameters::isSynced()` | Whether the stored changes match the filter. |
| `AdParameters::sync()` | Store the changes, on `wp_loaded`. |
| `AdParameters::breezeDefaults()` | Breeze's own list as declared. |

Two limits sit outside WordPress. A CDN that keys on the full query string
stores a copy per ad URL, and a purge of the clean URL does not clear those
copies. A CDN that caches redirects can hand out a stored redirect without the
visitor's parameters, so use the final URL in campaigns.

### Security headers on a cache hit

The Site Health check `security_headers_single_on_cache_hit` (category
`security`, needs `$site_health`) is registered only when Breeze is active. It
does not depend on `$security_headers`.

Breeze saves the response headers of the front page and sends them again on
every cache hit. When the web server sends the same header, a hit carries two
copies and a miss carries one. The `$warn_duplicate_security_headers` test
reads one response, so it does not see this.

The check sends three anonymous `GET` requests to the home URL (5 second
timeout, no redirects): one with a random `timber-kit-cache-probe` query, which
is a cache miss, then the plain URL twice, so the last one can be a hit. It
counts X-Frame-Options, X-Content-Type-Options, Referrer-Policy,
Content-Security-Policy, Permissions-Policy, X-XSS-Protection and
Strict-Transport-Security on the miss and on the hit. A repeated line counts,
and so does a value repeated inside one line (`SAMEORIGIN, SAMEORIGIN`).

| Outcome | Result |
| --- | --- |
| Each header single on the miss and on the hit | `good` |
| A header with exactly one copy on the miss and two or more on the hit | `recommended`. Names the headers, names Breeze as the likely source, and gives a `breeze_custom_headers_allow` filter that drops them from what Breeze saves |
| A header absent on the miss and repeated on the hit | `recommended`, named separately as "sent only on a cache hit", with no filter. The cache file is its only source, so removing it from the Breeze list would drop it. A stale cache file is the usual cause: purge and run again |
| A header repeated on the miss too (for example two different Permissions-Policy values) | not reported |
| Hit not confirmed (no `x-cache` with `HIT`, no `Age` above 0, no Breeze `Cache-Provider` ending in `E`) | `recommended` ("could not verify") |
| Request error or non-2xx answer | `recommended` ("could not verify"), never critical |

Drop only the headers the web server already sends. A header that only PHP
sends must stay in the Breeze list, because a cache hit does not run PHP. The
saved copy changes only when Breeze rebuilds its config, for example when you
save the Breeze settings. Cache state changes over time, so one clean result is
not proof. The check changes no Breeze setting and no header.

### Keeping server headers out of Breeze's replay

`$breeze_skip_server_headers` (default `true`) stops Breeze from replaying
headers your web server already sends. It needs no list of names: they follow
`$security_headers`. Set it to `false` to keep Breeze's own list.

| `$security_headers` | Kit drops from Breeze's list |
| --- | --- |
| off (default) | the managed set without `Permissions-Policy`: Content-Security-Policy, Referrer-Policy, Strict-Transport-Security, X-Content-Type-Options, X-Frame-Options, X-XSS-Protection |
| on | nothing. The theme sends them, and on a hit Breeze's replay is the only way they reach the visitor |

`Permissions-Policy` stays out because plugins send it from PHP (WPForms
captcha does). The `timber_kit_breeze_server_headers` filter receives the
resolved list. Use it when a PHP plugin sends one of the names and the server
does not.

`Breeze\ServerHeaders` does two things, only when Breeze is active:

- It removes those names from the list Breeze may save
  (`breeze_custom_headers_allow`).
- Breeze writes that list into `wp-content/breeze-config/breeze-config.php`
  only when it builds its config. A purge does not rebuild it. When the stored
  fingerprint of your list differs, the kit calls `Breeze_ConfigCache::write_config_cache()`
  once, after the response, and stores the fingerprint when the new config no
  longer holds the names. It retries after 5 minutes if it does.

The rebuild runs only on a front-end request, never from WP-CLI, cron, wp-admin, the login page,
AJAX or REST. Turning the flag off restores Breeze's own config the same way.

| Method | Use |
| --- | --- |
| `ServerHeaders::register( array $names )` | Wire the filter and the rebuild check. `StarterBase` calls it. |
| `ServerHeaders::filter_allowed( $allowed, array $names )` | The filter body: `$allowed` without `$names`, case-insensitive. |
| `ServerHeaders::fingerprint( array $names )` | Order- and case-independent hash of a list. |
| `ServerHeaders::config_lists_headers( string $config, array $names )` | Whether a config text stores any of the names under `breeze_custom_headers`. |
| `ServerHeaders::maybe_schedule_rebuild( array $names )` | The `init` check. |
| `ServerHeaders::rebuild( array $names )` | The rebuild, run on `shutdown`. |

### Image resizer output format

The Site Health check `resizer_output_format_writable` (category `performance`,
needs `$site_health`, registered unconditionally) asks whether this server can
**write** the format the resizer targets — `avif` by default, or whatever
`timber_kit_resizer_target_format` returns — and whether transparency survives
the write.

It is the encode-side counterpart to the `$resizer_format_health` test above,
which asks which formats the backend can **decode**. Both badge Performance;
they are different axes and neither replaces the other. The output format is
the one every image on the site passes through, so a missing delegate there
takes down every variant rather than one editor's upload — and it does so
silently, because `Resizer` logs the encoder failure and returns `null`, which
simply removes that size from `<picture>`.

The check encodes a half-transparent 16x16 image and reads a pixel back rather
than reading a capability list, because the failure that prompted it is
invisible to a list: ImageMagick 6.9.11 reported AVIF and wrote AVIF, and
flattened the alpha channel while doing it.

| Verdict | Status | Meaning |
| --- | --- | --- |
| no backend | critical | Neither Imagick nor GD — nothing resizes at all |
| missing delegate | critical | Format absent from the build |
| write failed | critical | Listed, but the encoder refuses it |
| alpha lost | critical | Encodes, but transparency comes back opaque |
| unverified | recommended | Encoded, but the backend cannot read its own output back, so transparency is unchecked |

Delegate-free formats (`jpeg`, `png`, `gif`) short-circuit without an encode.
Only the request-wide format is probed; a per-variant `'format' => …` override
is not.

The probe is reusable outside wp-admin:

```php
use Parisek\TimberKit\Health\Image\BackendImageFormatProbe;
use Parisek\TimberKit\Health\Image\ImageFormatProbe;

$probe = new BackendImageFormatProbe();

if ( $probe->hasBackend() && ImageFormatProbe::VERDICT_OK !== $probe->probe( 'avif' ) ) {
    // This server cannot produce transparent AVIF.
}
```

Inject an `ImageFormatProbe` into the check to stub the backend in tests:
`new ResizerOutputFormatWritable( $probe )`.

---

## Usage

Create a `Base` class in your theme that extends `StarterBase`:

```php
<?php

use Parisek\TimberKit\StarterBase;
use Parisek\TimberKit\Helpers;

class Base extends StarterBase {

    public function __construct() {
        $this->menus = [
            'main-menu' => 'Main Menu',
            'footer-menu' => 'Footer Menu',
        ];
        $this->font_stylesheets = [
            'poppins' => 'fonts/poppins/stylesheet.css',
        ];
        $this->disable_search = false;

        parent::__construct();
    }
}
```

## Site icon tags

WordPress emits four site-icon tags: `icon` at 32 and 192 px, `apple-touch-icon`,
and `msapplication-TileImage`. It asks `get_site_icon_url()` for each size, so a
theme that answers with one SVG gets that SVG in all four — including
`apple-touch-icon`, which iOS cannot read, and a Windows 8 tile nobody wants.
Themes work around it by hardcoding their own `<link rel="icon">` block in the
layout, and then both sets render.

`$site_icon_tags` replaces core's set with the files the theme actually ships:

```php
class Base extends StarterBase {
    public function __construct() {
        $this->site_icon_tags = true;

        parent::__construct();
    }
}
```

Nothing is configured. `static/images/touch/` is probed for known filenames and
a tag is written only for a file that exists, so both RealFaviconGenerator
output generations work unchanged:

| Slot | Filenames, first hit wins | Tag |
| --- | --- | --- |
| SVG icon | `favicon.svg` | `<link rel="icon" type="image/svg+xml">` |
| PNG icon | `favicon-96x96.png`, `favicon-32x32.png`, `favicon-16x16.png` | `<link rel="icon" type="image/png" sizes>` — sizes read from the filename |
| Shortcut | `favicon.ico` | `<link rel="shortcut icon">` |
| Apple touch | `apple-touch-icon.png` | `<link rel="apple-touch-icon" sizes="180x180">` |
| Manifest | `site.webmanifest`, `manifest.json` | `<link rel="manifest">`, plus `theme-color` and `apple-mobile-web-app-title` read from its `theme_color` and `short_name` |

Two deliberate omissions. `safari-pinned-tab.svg` gets no `mask-icon` tag,
because that tag needs a tint colour no file states and a guessed one renders
worse than no pinned-tab icon. `msapplication-TileImage` is dropped outright.

An uploaded Site Icon wins. When one is set in Settings → General, this filter
steps aside and WordPress uses it — the flag's off-path does the opposite, and
overrides the editor's upload silently.

A theme that shipped no favicon file wires nothing, so core keeps whatever it
would have done.

## Configuration

Override these properties in your child constructor before calling `parent::__construct()`:

### Internationalisation

timber-kit treats configurable labels and titles (e.g. `$breadcrumb_labels`, `$options_pages[*]['page_title']`) as **plain values used verbatim** — it never wraps them in `__()`. Translating them is the consuming theme's responsibility.

**Why not in the library:** these are assigned in the child `__construct()` (before `parent::__construct()`), which runs on `setup_theme` — *before* `init` and before the text domain is loaded. Calling `__()` there is too early: it returns the string untranslated, and WordPress 6.7+ raises a *"Translation loading triggered too early"* `_doing_it_wrong` notice. Wrapping a dynamic config value in `__()` at use time also defeats string extraction — `xgettext`/`makepot` can't read a variable.

**Localise at `init`, with static string literals.** Where a config surface has a dedicated setup hook, override it — e.g. `setup_breadcrumb_labels()` (hooked to `init`):

```php
public function setup_breadcrumb_labels() {
    $this->breadcrumb_labels = [
        'home' => _x( 'Home', 'breadcrumb', 'my-theme' ),
        // …
    ];
}
```

For an admin label without a dedicated setup hook (e.g. an options-page `page_title`), set the value to your already-localised string, or leave the English default.

### Theme

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$menus` | array | `[]` | Registered navigation menus |
| `$font_stylesheets` | array | `[]` | CSS files to enqueue on the frontend. Also forwarded into the Gutenberg editor canvas (both iframed and non-iframed) via `block_editor_settings_all`, so custom `@font-face` declarations render in the editor without falling back to system fonts. Relative paths are resolved under `static/` and cache-busted with `filemtime`; absolute URLs pass through |
| `$theme_script_strategy` | string | `'module'` | How `static/dist/js/script.js` is enqueued: `'module'` → `wp_enqueue_script_module()` (Vite/ESM); `'defer'` → classic deferred `wp_enqueue_script()` for a webpack IIFE bundle. Override `enqueueThemeScript()` for finer control |
| `$preload_fonts` | array | `[]` | Font files to preload |
| `$preload_headers` | bool | `true` | Also send the preload hints as a `Link:` response header, alongside the `<link rel=preload>` tags core renders from the same list. The header arrives before the body, so every browser acts on it earlier; it is also the whole of an origin's part in HTTP 103 Early Hints, which an edge synthesises from `Link:` headers it saw on a previous response — PHP cannot emit an informational response itself. Runtime override: `timber_kit_preload_headers`. Whatever a project adds to `wp_preload_resources` must be public and identical for every visitor: an edge stores these headers per URL and replays them to whoever asks next |
| `$preconnect_origins` | array | `[]` | Absolute origins advertised with `rel=preconnect` in that header (e.g. a tag manager, a font host). Paths are stripped — a preconnect opens a connection, it fetches nothing. Runtime override: `timber_kit_preconnect_origins` |
| `$twig_autoescape` | bool | `false` | Escape every value a Twig template prints; intended HTML needs `\|raw`. Opt-in, because it changes rendered output. Work through [the checklist](#twig-autoescape) first |
| `$search_post_types` | array | `['post']` | Post types for search |
| `$article_post_types` | array | `['post']` | Post types treated as articles |
| `$block_category` | array | `['slug' => 'custom', 'title' => 'Custom']` | Custom block category |
| `$favicon_path` | string | `'images/touch/favicon.svg'` | Favicon path. Read only while `$site_icon_tags` is off |
| `$site_icon_tags` | bool | `false` | Emit the favicon set found in `static/images/touch/` instead of WordPress's four legacy site-icon tags. Opt-in — it changes rendered `<head>` output. See [Site icon tags](#site-icon-tags) |
| `$context_privacy_policy` | bool | `false` | Opt-in: populate the site's privacy-policy URL (`get_privacy_policy_url()`) into the Timber context under `$privacy_policy_context_key`. Off by default — the key typically drives a cookie-consent partial, which must not appear on projects that ship without one |
| `$privacy_policy_context_key` | string | `'ccnstL'` | Context key for the privacy-policy URL. The default is deliberately non-semantic so cookie-consent markup keyed off it stays invisible to ad-block heuristics |
| `$acfml_skip_frontend_field_translation` | bool | `true` | Skip ACFML's translation of ACF field **definitions** (labels, instructions, placeholders, choices) on plain front-end views. Admin, REST, AJAX and WP-CLI keep it, and so does any front-end request where `acf_form()` is in play. Set to `false` on a site whose templates print a `select`/`radio` choice **label** rather than its value. See [ACFML field-definition translation](#acfml-field-definition-translation) |

### Security & Cleanup

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$cleanup_wp_head` | bool | `true` | Remove unnecessary wp_head output |
| `$disable_xmlrpc` | bool | `true` | Disable XML-RPC |
| `$disable_emojis` | bool | `true` | Remove emoji scripts/styles |
| `$disable_feeds` | bool | `true` | Disable RSS feeds |
| `$disable_comments` | bool | `true` | Disable comments site-wide: removes `comments`/`trackbacks` support from every registered post type (including those registered later via `registered_post_type`); closes `comments_open`/`pings_open`; redirects the Edit Comments admin page and Discussion Settings to the dashboard; unregisters the `WP_Widget_Recent_Comments` sidebar widget; removes `/wp/v2/comments` REST routes; rejects REST comment insertion with `403` even if a route is re-registered; removes comment + pingback XML-RPC methods; drops the `X-Pingback` header; and forces `default_comment_status`/`default_ping_status` to `closed`. Removal of the admin-bar `comments` node and the `dashboard_recent_comments` admin widget is controlled separately by `$cleanup_admin_bar` and `$cleanup_dashboard`. |
| `$disable_search` | bool | `true` | Turn the front-end search into a 404. See [Disabling search](#disabling-search) for what it changes and what it leaves alone |
| `$disable_search_empty_query` | bool | `false` | With `$disable_search` on, also stop the posts query behind the blocked search. The query gets `post__in => [0]`, so `$wp_query->posts` stays empty under the 404 instead of listing real posts. Off by default: a 404 template that loops over `$wp_query->posts` goes from a populated list to an empty one |
| `$disable_search_use_set_404` | bool | `false` | With `$disable_search` on, mark a blocked search through core's `WP_Query::set_404()` instead of flipping flags by hand. Core resets every conditional first (`is_archive()` and the like stop answering true on the 404) and fires the `set_404` action. Off by default: a theme could rely on a surviving conditional |
| `$cleanup_dashboard` | bool | `true` | Remove dashboard widgets |
| `$cleanup_admin_bar` | bool | `true` | Clean up admin bar |
| `$editor_role_enhancements` | bool | `true` | Enhanced editor role caps |
| `$disable_self_pingbacks` | bool | `true` | Disable self-pingbacks |
| `$restrict_rest_users` | bool | `true` | Protect REST API users endpoint |
| `$disable_application_passwords` | bool | `true` | Disable WordPress application passwords so the `application-passwords` REST endpoint cannot issue long-lived API credentials |
| `$block_author_enumeration` | bool | `true` | Turn numeric `?author=N` requests into a 404 on `template_redirect` (before `redirect_canonical`), so the `/?author=1` → `/author/{username}/` username-disclosure attack is blocked. Path-based `/author/{slug}/` URLs, admin author filters, and alphanumeric slugs are left alone |
| `$seo_not_found_title` | bool | `true` | Repair a 404 `<title>` that arrives whitespace-padded and without the site name. Timber's context calls `wp_title( ' ' )` before the head renders; an SEO plugin with no 404 title format that caches the first title it sees then prints core's padded `   Page not found`. With the flag on, `Seo\NotFoundTitle` hands such a title back to core, which builds `Page not found - <site name>` in the site's language (separator via `document_title_separator`). Only on a 404, and only for a title with whitespace at either end, so a plugin that writes its own 404 title is left alone. Set `false` to keep the plugin's title |
| `$seo_suppress_plugin_breadcrumb` | bool | `true` | Keep one `BreadcrumbList` per page, and make it the theme's. Every theme here renders its breadcrumb as microdata from `timber_kit_breadcrumb_items`; the SEO plugin adds a second one to its JSON-LD graph from data it derived itself, and a crawler picks. The plugin's is the worse copy because it cannot see the trail the theme decided on — measured on two projects, where the page showed `Úvod > …` while the graph said `Home > …`. **Defers to the plugin's own "Enable Breadcrumbs" switch where it exists:** turn that on and this stands aside. AIOSEO keeps that switch only on sites that had breadcrumbs off before it deprecated the setting, and it is on a removal list, so an absent switch counts as no signal rather than as off. Neither plugin can be told to drop only the schema in its own settings. Set `false` to keep both. With `$site_health` on, the `breadcrumb_list_rendered` check reports a page that has no list left (see [§ BreadcrumbList rendered](#breadcrumblist-rendered)) |
| `$disable_author_archives` | bool | `true` | Turn `/author/{nicename}/` archives into a 404 on `template_redirect`, at the same priority as `$block_author_enumeration`. That flag blocks `/?author=N` because core redirects it to this URL and the redirect leaks the login slug — but the URL it redirects to kept answering, so the guard was only half of one. Implies `$disable_author_sitemap`: an archive that answers 404 must not be listed anywhere. The 404 is set on the request rather than by dropping the rewrite rules, which are cached in the database and would leave the flag looking inert until someone ran `wp rewrite flush`. Set `false` on a site that deliberately publishes author pages |
| `$disable_404_permalink_guess` | bool | `true` | **Reverses core.** Stops `redirect_guess_404_permalink()` turning a 404 into a redirect. Core matches the requested slug as a PREFIX (`post_name LIKE 'about%'`) and redirects to whatever comes back first, so a reader following a dead link is told the page moved and then shown something else — worse than being told it is gone. The query has a trailing wildcard, so it cannot use the `post_name` index, and it runs on every 404 carrying a name: a cost any visitor can ask for repeatedly. Genuine canonical redirects are untouched — the guess is the last thing `redirect_canonical()` tries, after trailing-slash, `?p=ID`-to-slug and category-base. Set `false` on a site that renames slugs without leaving redirects behind and relies on the guess |
| `$disable_file_editing` | bool | `true` | Define `DISALLOW_FILE_EDIT` so the Theme Editor and Plugin Editor screens are removed from `wp-admin` |
| `$remove_wp_generator` | bool | `true` | Strip the WordPress version from the `the_generator` filter (covers both `<meta name="generator">` and RSS/Atom feed generators) |
| `$remove_wpml_generator` | bool | `true` | Remove WPML's `<meta name="generator" content="WPML ver:…">` from `wp_head`. It prints the exact plugin version on every front-end page. No-op without WPML |

#### Twig autoescape

Timber builds Twig with escaping off. `href="{{ item.url }}"` prints whatever
the field holds, a quote that closes the attribute included. With the flag on,
`{{ value }}` is escaped and a template marks intended HTML with `|raw`. The
input of `|typography` is escaped too.

```php
class Base extends \Parisek\TimberKit\StarterBase {
	protected bool $twig_autoescape = true;
}
```

Set `bootstrap.autoescape: true` in `styleguide.yaml` at the same time, so both
environments print the same HTML. `twig_options: {autoescape: html}` is not
enough: it does not escape the input of `|typography`.

The flag is off by default. The default changes in a major version at the
earliest (#66).

##### Before you turn it on

Steps 1, 2, 3 and 6 print the same HTML with the flag off, so they can ship first.

1. In the layout, print `{{ site.language_attributes|raw }}`. Without `|raw`
   the `lang` attribute of `<html>` breaks.
2. Add `|raw` where a value is meant to hold HTML and is printed plain: a
   WYSIWYG field, `{{ post.content }}`, `{{ content.html }}` in the block
   wrapper, a form, a `|wpautop` or `|nl2br` result. Where the value goes through
   `|typography`, `|raw` comes first: `{{ content.text|raw|typography }}`.
3. Change `_x()` and `__()` to `_xt()` and `__t()` where the string holds HTML
   or an entity such as `&nbsp;` or `&copy;`.
4. Check values WordPress has already encoded, which would be escaped twice.
   The kit handles the titles it returns: `formatLink()`, `formatMenu()`,
   `formatTerms()` and the breadcrumb. For a title you read yourself, such as
   `get_the_title()` or `$post->title()`, which return `&#8211;` and `&amp;`, call
   `Helpers::formatTitle( $title )`. Its result is HTML: for JSON shown through
   Alpine's `x-text`, use the plain text below. `menu.name` stays as WordPress
   stores it; print `menu.title`. For any other encoded value the fix depends
   on where it is printed. An encoded value is not a safe one:
   - As plain text, or in an attribute: strip the tags and decode in PHP
     (`html_entity_decode( wp_strip_all_tags( $title ) )`) and print it without
     `|raw`. Never use `|raw` or `|typography` in an attribute.
   - As inline HTML between tags: `|raw` or `|raw|typography`, only after
     `wp_kses()` with a short tag list.
5. Call `Helpers::formatLanguageSwitcher( true )` for a switcher printed by
   Twig, or an `&` in a language URL is escaped twice. Keep the call without
   the argument for output printed by PHP.
6. Add `|raw` where a component is stored first:
   `{% set card = component_card({...}) %}{{ card|raw }}`. The result is a plain
   string once it is in a variable. The same goes for `page_*()`, `_xt()`,
   `__t()`, `_nt()` and `_nxt()`. A `{% set card %}…{% endset %}` block needs
   nothing.
7. Print JSON in a `<script>` with `|json_encode|raw`. In an attribute, leave
   `|raw` out.
8. Clear the page cache. It holds HTML rendered before the change. The kit's
   block cache and menu cache use other keys with escaping on. Compiled templates need no clearing: they get their own directory,
   `wp-content/cache/timber/autoescape`.

A search that finds most candidates for step 2:

```bash
grep -rnE '\{\{-? *[a-z_.]+\.(content|text|html|description|perex|body) *-?\}\}' templates static/templates
```

##### What needs no change

`component_*()`, `page_*()`, `_xt()`, `__t()`, `_nt()` and `_nxt()` printed
directly, `create_attribute()` also through a variable, macros, `{% set %}` blocks and functions that echo, such
as `gtm_container()` and `function('wp_head')`.

##### What it does not cover

- `_xt()`, `__t()`, `_nt()` and `_nxt()` print their text as HTML. Pass source
  strings, not CMS values.
- `|raw` does not clean a value. Use it only for HTML that WordPress or your code
  has sanitised.
- Escaping does not validate a URL. `javascript:` in a `href` stays. Use
  `|esc_url` for a URL you do not trust.
- A value inside `<script>` needs `|json_encode|raw` or `|e('js')`. HTML
  escaping is the wrong kind there.

#### Disabling search

`$disable_search` is `true` by default. It turns off the front-end search for the whole site: the main query of every request that carries `?s=` becomes a 404 with the `404` status and no-cache headers.

What it leaves alone, because the handler stops on `is_admin()` and on any query that is not the main query:

- Admin screens, such as `edit.php?s=` and the media library search.
- REST search (`/wp/v2/search`, `?search=` on any route) and `admin-ajax.php` actions.
- Secondary `WP_Query` objects, `get_posts()` and WP-CLI.

What stops working:

- Anything that calls the site's own `/?s=` URL on the front end: a theme search form, an AJAX live search, a shop search.

A site that needs search sets `$disable_search = false` in its `Base`. The kit then scopes the main search query to `$search_post_types` (see `search_post_type_filter()`).

Two opt-in flags change what a blocked search does. Both default to `false`, so nothing changes unless a site turns them on, and both need `$disable_search`:

- `$disable_search_use_set_404` marks the query 404 through `WP_Query::set_404()`. Core then resets every conditional (`is_archive()`, `is_date()`, `is_category()` and the like) and fires the `set_404` action. Without it, `/?s=x&year=2020` keeps `is_date()` true next to `is_404()`.
- `$disable_search_empty_query` stops the posts query behind the blocked search (`post__in => [0]`). Without it, the main query still runs and fills `$wp_query->posts` with real posts under the 404 status.

Side effects of the flags, measured on WordPress 6.7.2 and 7.1.1: `$wp_query->posts` is empty on the 404, so a `404.php` that loops over it prints nothing. A plugin hooked to `set_404` now runs on a blocked search; WP Rocket then deletes the cache entry for the request path, which is the home page for `/?s=x`. See [#173](https://github.com/parisek/timber-kit/issues/173) and [#175](https://github.com/parisek/timber-kit/issues/175).

### Media Processing

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$clean_image_filenames` | bool | `true` | Sanitize uploaded filenames |
| `$big_image_size_threshold` | int | `2560` | Max image dimension (px) for uploads. Drives WordPress core's native `big_image_size_threshold` filter — images whose longer edge exceeds it are downscaled by core on upload and served as a `-scaled` derivative. `0` disables scaling entirely. **This is the single canonical knob.** |
| `$max_upload_width` | ?int | `null` | **Deprecated** — use `$big_image_size_threshold`. Honoured only when non-null; the larger of width/height becomes the (square) threshold (explicit `0` disables, preserving the legacy contract). |
| `$max_upload_height` | ?int | `null` | **Deprecated** — use `$big_image_size_threshold`. |

> **Why a single dimension, not width × height?** WordPress core's `big_image_size_threshold` is one number — it caps the longer edge and fits the image inside a square box (`resize($n, $n)`), exactly as the old in-theme resize did. Mirroring it with one property keeps the kit honest and lets downscaling run through core's pipeline, which (unlike the previous `wp_handle_upload` hook) doesn't fight core's own 2560 cap and covers **every** upload path (REST, WP-CLI, programmatic), not just the media library. The filter is registered **unconditionally and is authoritative** — timber-kit owns the threshold across the fleet, overriding any other plugin's `big_image_size_threshold` filter. The deprecated width/height pair is read for backward compatibility (larger edge wins) until removed in 2.0.

#### Reclaiming disk space from preserved originals

When core downscales an upload it **keeps the full-resolution original** on disk (the `original_image` / "Restore original image" mechanism). timber-kit deliberately does **not** delete it on upload: WordPress regenerates every thumbnail sub-size from the *original* (for best quality), so deleting it on upload would silently degrade any later regeneration — a new crop size, retina variant, or `wp media regenerate` — to double-compressed output sourced from the `-scaled` file.

Instead, reclaim space with a deliberate, opt-in sweep once the redesign window (when new crop sizes are likely added) has passed:

```bash
wp timber-kit prune-originals --dry-run            # report reclaimable space, delete nothing
wp timber-kit prune-originals --older-than=30      # prune originals of uploads older than 30 days
wp timber-kit prune-originals --limit=500          # cap the batch
```

The command only prunes genuine size-driven `-scaled` downscales — it leaves originals preserved for EXIF rotation or format conversion untouched, and never strips the `original_image` pointer unless the file was actually deleted. The trade-off it makes permanent: future regeneration of those images falls back to the `-scaled` file. See `\Parisek\TimberKit\OriginalImagePruner`.

#### Raising the threshold for existing images

`$big_image_size_threshold` applies at upload. Raising it later leaves every image already uploaded as a `-scaled` copy at the old, smaller size. `rescale-originals` re-runs core's upload pipeline from the preserved original, so the current threshold applies:

```bash
wp timber-kit rescale-originals                    # report the plan, write nothing
wp timber-kit rescale-originals 232 270 --apply    # selected attachments
wp timber-kit rescale-originals --apply --verbose  # every -scaled attachment, one line each
wp timber-kit rescale-originals --apply --limit=50 # stop after 50 files, rerun for the next batch
```

Without IDs the command takes every attachment whose `_wp_attached_file` is `-scaled`, plus any row a killed run left journalled. Rows over one file (WPML translations) count as one file. The summary line counts each status; `--verbose` prints one line per attachment with the served size and the sibling rows written with it.

| Status | Meaning |
| --- | --- |
| `restored` / `would_restore` | The original fits under the threshold and is now served (planned, in a dry run). |
| `rescaled` / `would_rescale` | The original is larger; a new `-scaled` copy at the threshold is served. |
| `unchanged` | The served file is already as large as the threshold allows. Also the result after a lowered threshold. |
| `interrupted` | Dry run only: a killed run left this row journalled. The next `--apply` run puts it back first. |
| `not_scaled` | The file is not a size-driven `-scaled` copy (e.g. a `-rotated` upload). |
| `no_original` | The metadata names no preserved original. |
| `missing` | The original is gone from disk, typically after `prune-originals`. |
| `failed` | Nothing was left changed. The warning line names the reason. |

Per attachment the result is one of two:

- **The original fits under the threshold** (`restored`): the attachment now serves the original.
- **The original is still larger** (`rescaled`): core writes a new `-scaled` copy at the threshold.

Core's `wp media regenerate` reads the original too, but it covers only the second case. `wp_create_image_subsizes()` rewrites `_wp_attached_file` only when it downscales, so in the first case the metadata describes the original while every URL still serves the old `-scaled` file. The command re-points the attachment first. It also writes the result to every attachment row over the same file (WPML syncs the attached file between translations, not the metadata), and deletes the resizer cache derivatives of the old file (a `rescaled` image keeps its file name, so the cache would otherwise keep serving crops cut from the smaller copy).

The command only grows images. After a **lowered** threshold every attachment reports `unchanged`; shrinking is `wp media regenerate` territory. A threshold of `0` (scaling disabled) restores every original at full size.

Core reports no failure from `wp_create_image_subsizes()`: when the image editor cannot load, resize or save, or a sub-size fails, it returns metadata anyway. So the command trusts only what it reads back. An attachment counts as done when its attached file matches the new metadata, the served file on disk measures within the threshold and larger than before, every row sharing the file reads back the written values, and core reports no missing sub-size. Anything else rolls every row back, and puts the old `-scaled` file back from a copy (a rescale writes the new file over it under the same name). The threshold is pinned for the duration of the call, so core and the check use one value. Metadata keys core does not own (added by other plugins) survive on every row.

Each attachment is journalled in post meta (`_timber_kit_rescale_journal`) before the first write, and its `-scaled` file is copied to `<name>-scaled.<ext>.rescale-backup` beside it. A process killed mid-attachment leaves both behind; the next run lists the row as `interrupted` in a dry run and puts it back before processing it. When the backup is gone and the `-scaled` file no longer matches the journal, the run refuses to roll back, keeps the journal and reports why. Files core wrote on the way (sub-sizes, a `-rotated` or converted copy) stay on disk. A `.rescale-backup` whose attachment has no journal is a leftover copy and safe to delete. Metadata is read and compared unfiltered, so a plugin that filters `wp_get_attachment_metadata` does not fail the check.

Known limits: the journal is not a lock, so **do not run two instances at once**. Recovery restores the journalled state of every row, so an edit made to a sibling row between a killed run and the next run is overwritten. The journal stores an absolute path, so recover on the same host before moving the uploads directory.

The old `-scaled` file stays on disk in every case. After a `restored` result the metadata no longer carries `original_image`, so `prune-originals` reports the attachment `not_scaled` and nothing in the kit reclaims that file.

With `$resizer_source_path_in_cache_key` off, the cache purge matches derivatives by file name alone, as `cleanup_cached_images()` does. Another upload with the same name in a different directory loses its cached derivatives too; they are regenerated on the next request.

The command reads originals, so **run it before `prune-originals`, never after**. See `\Parisek\TimberKit\OriginalImageRescaler`.

#### Clearing the image cache

Resizer derivatives in `wp-content/cache/image/` (or `timber_kit_resizer_image_cache_dir`) are generated once and served until deleted. After a resizer or encoder change, or when one image was uploaded badly, delete them and they regenerate on the next request:

```bash
wp timber-kit clear-image-cache                         # report every derivative, delete nothing
wp timber-kit clear-image-cache --format=avif --apply   # delete every AVIF derivative
wp timber-kit clear-image-cache 232 hero.jpg --apply    # delete the derivatives of two images
```

An `<image>` is an attachment ID, a source file name with or without its image extension (`hero.jpg`, `hero`), or a path relative to uploads (`2026/08/hero.jpg`). It matches that image's derivatives, including the `-scaled` copy WordPress serves for a large upload, and never a longer name that shares the prefix (`hero` does not select `hero-banner`). How far a name reaches depends on the layout. With `$resizer_source_path_in_cache_key` on, an attachment ID or a path matches only its own directory (an uploads-root attachment only the root, also written `./hero.jpg`), while a bare name matches that name in every month. With it off, derivatives carry no directory, so uploads that share a name in different months share one derivative and any selector of that name selects it. A number is always an attachment ID; name a file called `2024.jpg` with its extension. A name that matches nothing is reported. The command deletes files only, never directories, and nothing outside the cache directory; an unreadable subdirectory is skipped.

Deleting a file does not change its URL, so browsers and proxies may keep an old copy. Bump `$resizer_cache_version` in the same deploy to change the URLs, and purge the page cache. See `\Parisek\TimberKit\ImageCacheCleaner`.

**On a live site, prefer `regenerate-image-cache` below.** Between the delete and the next render of each page, the derivative is a 404, and `<source type="image/avif">` inside `<picture>` has no fallback: the browser picks that source and the visitor sees a broken image. A page cache extends that window to however long the page stays cached.

#### Regenerating the image cache

`wp timber-kit regenerate-image-cache` re-encodes derivatives at their existing paths instead of deleting them. Use it after an encoder change — the AVIF quality fix in 1.53.0, a new `timber_kit_resizer_target_quality`, an ImageMagick upgrade — where every cached file is wrong but every URL is still in use:

```bash
wp timber-kit regenerate-image-cache --format=avif                  # report the plan, write nothing
wp timber-kit regenerate-image-cache --format=avif --apply          # re-encode every AVIF derivative
wp timber-kit regenerate-image-cache 1440x0-center-q80 --apply      # one size only
wp timber-kit regenerate-image-cache --format=avif --quality=90 --threads=1 --apply
```

Each file is encoded to a temp file in its own directory and renamed over the target. The rename is atomic on one filesystem, so the URL is never missing and never serves half a file.

**What the new file has to prove before it replaces a working one.** It encoded, it weighs more than nothing, it decodes — for AVIF a full `readImage()`, not a header ping, because a truncated `mdat` keeps a perfectly good header — and it carries the same pixel dimensions as the file it replaces. It also takes the old file's mode, because `rename()` keeps the temp file's own permissions and a cron under a different umask leaves derivatives the web server cannot read. Any check that fails deletes the temp file, keeps the old one and reports `failed` with the check that refused it. Nothing here proves the *pixels* are better; it proves the file is a complete image of the right size, which is what the old file was too.

The one signal about the pixels is the size ratio. The run reports the median, and counts a file that came back at or below 1.2x as `suspect`: the encoder defects this command exists for all made files far too small, so a file that did not grow probably met the same encoder as last time. It is a report, never a refusal — a legitimately smaller re-encode exists.

**Expect growth, and check the disk.** The 1.53.0 measurement on one 3000x2000 photo resized to 1600 px:

| Setting | Before | After |
| --- | --- | --- |
| quality 80 | 7 KB | 44 KB |
| no quality set | 18 KB | 44 KB |
| quality 100 set | 18 KB | 454 KB |

So the run refuses to start unless the cache filesystem has three times what the selected files weigh, and prints that projection in the dry run.

Nothing is ever deleted: a derivative whose source file is gone is reported as an orphan and left in place, which is `clear-image-cache`'s job.

The parameters come from the path (`<W>x<H>-<style>[-q<N>]/<source dir>/<source name>.<format>`), so the command needs `$resizer_source_path_in_cache_key`. The flat layout names a derivative after the sanitised source stem, which no longer says which file it came from; those files are reported as unreadable and left alone. Run `wp timber-kit migrate-image-cache` first. **On a site with that setting off, every derivative is unreadable and the run is a no-op** — it reports and exits 0, which is the correct outcome, not an error.

A path that carries no `-q<N>` is re-encoded at `timber_kit_resizer_target_quality`. That is wrong for a per-call `quality => 95` variant, and on a quality-key site for the unsuffixed quality-100 files; `--quality=<n>` overrides it, and every run prints the effective number before it starts.

A `<path>` is a file or a directory under the cache directory, absolute or relative to it. A path resolving outside the cache directory is refused.

**One run at a time.** The run takes a lock in the cache directory and a second run is refused — two runs plan the same files and encode each one twice. Each run also sweeps the temp files left by runs that are no longer alive.

**A big site spreads the cost over several nights.** `--older-than` is the resume mechanism: a regenerated file carries a fresh mtime, so the next run with the same cutoff skips what the last one finished. Pick the moment the sweep started and keep it for the whole sweep. A **relative** value (`-2 days`) is refused, because it moves with the run and the same files fall before it again a few nights later. A value with **no timezone is read in the PHP process timezone**, which under cron is not necessarily the site's — write the zone into the value to settle it. `--limit` caps one night's batch, `--sleep=<ms>` puts a gap between files, `--threads=<n>` caps what Imagick gives one encode, and `--max-load=<n>` holds before each file while the one-minute load average is above `n`, giving up after 30 minutes and reporting how many files remain.

```cron
# Re-encode up to 2000 AVIF derivatives a night, gently, until none is left.
0 2 * * * MAGICK_THREAD_LIMIT=1 OMP_NUM_THREADS=1 flock -n /var/lock/tk-regen.lock nice -n 19 ionice -c 3 /usr/local/bin/wp --path=/var/www/html timber-kit regenerate-image-cache --format=avif --older-than='2026-09-16 00:00+02:00' --limit=2000 --sleep=150 --max-load=2 --threads=1 --apply >> /var/log/regen.log 2>&1
```

Every piece of that line earns its place. `flock -n` stops a night's run from overlapping the one still going from last night; the command's own lock catches it too, but `flock` catches it before PHP boots. `nice`/`ionice` put the run behind every request the site is serving. `MAGICK_THREAD_LIMIT` and `OMP_NUM_THREADS` cap the ImageMagick **binary**, which `--threads` cannot reach — that flag caps the Imagick extension. An absolute `wp` path, because cron's `PATH` is not a login shell's. And `--max-load=2` on a 4 vCPU box, well below the core count: the gate reads the **one-minute** average, which lags the run by about a minute, so a limit near the core count is already exceeded by the time the gate sees it.

The command exits non-zero when a file failed or the load gate gave up with work remaining, so cron and monitoring see it. **To check the sweep is finished**, run it dry with the same `--older-than` and read `Would regenerate 0`.

Two notes. `smart-crop` re-runs its entropy analysis on every encode, so a re-encoded crop may sit a few pixels away from the old one; on a photo whose subject is near a tie between two regions, the shift is visible. And the file changes while its URL does not, so a CDN or a browser that already holds the old copy keeps serving it — bump `$resizer_cache_version` when the new bytes have to reach everyone at once. See `\Parisek\TimberKit\ImageCacheRegenerator`.

#### SVG dimensions

An SVG attachment usually reaches the browser as an `<img>` with no `width` and no `height`, so nothing reserves its box and every one of them shifts the layout as it lands.

Two layers cause it, and neither is timber-kit's. `getimagesize()` cannot parse SVG, so core's `wp_generate_attachment_metadata()` stores no dimensions for `image/svg+xml` at all. The `svg-support` plugin fills part of the gap, but its reader takes only the `width` and `height` attributes on the root element — an SVG exported with just a `viewBox`, the current Figma and Illustrator default, yields an empty string it stores as `0`. Measured on one production library: **1519 of 3520** SVGs unsized, and the share growing each year as export tooling moves to `viewBox`-only.

**Nothing to configure for templates.** `Helpers::formatImage()` resolves a missing axis from the file, so a `<picture>` gets its dimensions on any project, immediately. Nothing is written during a render.

It runs for every image, so the cost is bounded deliberately and is asserted rather than argued:

| | |
| --- | --- |
| Not an SVG, or an SVG that already has both axes | returns on the first comparison, opens nothing — **0.095 us** |
| An SVG missing an axis, first time in the request | one bounded read of the file head — **0.086 ms** |
| The same attachment again | memoised, including a refusal |

Instrumented on a real page carrying 152 SVG `<img>` elements: **399 calls, 271 of them returning immediately, 128 resolutions, ~11 ms** total per uncached render. Nothing on a cached hit, since no PHP runs.

**Run the sweep and that 11 ms goes away** — with dimensions in metadata the read path skips every image. The two are not redundant: the read path is the safety net that makes a template correct everywhere, the sweep is what makes it free.

`get_attached_file()` is the only route to the filesystem here, and the tests assert it is never called for a raster image — a measurement drifts, an assertion does not.

Stored metadata is still worth having — the media library, `wp_get_attachment_image_src()` and srcset read it and never go through `Helpers` — so there are two writers:

```php
// Base.php — new uploads
protected bool $svg_dimensions = true;
```

```bash
# existing attachments
wp timber-kit svg-dimensions --dry-run     # report what would be written
wp timber-kit svg-dimensions               # fill in what is missing
wp timber-kit svg-dimensions --force       # re-derive over a wrong stored value
```

All three share one resolver: the `width`/`height` attributes first, converted from any CSS absolute unit (`px`, `pt`, `pc`, `in`, `cm`, `mm`, `Q`) and accepting the full SVG number grammar including exponents; then the `viewBox`. A single explicit axis is combined with the `viewBox` ratio rather than discarded. Relative units (`em`, `%`) are not intrinsic sizes and fall through.

Using `viewBox` as a source of width and height is a deliberate **policy**, not a measurement — W3C defines it as a source of aspect *ratio*. For an image whose box comes from CSS, which is every call site this exists for, the ratio is the whole point. The cost is that an `<img>` with no CSS sizing renders at these numbers instead of the SVG's own default.

**Refusing is a correct answer.** Every ambiguity resolves to nothing rather than a guess, because a wrong number gets written to the database, outlives the package version, and is read back as authoritative by the next sweep. An encoding it cannot decode, a prolog it cannot walk, a root tag beyond 64 kB, an unconvertible unit, a derived `1×1` — all report the attachment as unreadable and leave it alone.

The root start tag is found by walking the prolog rather than searching for the first `<svg`: that search read a `<svg` quoted inside a processing instruction, an entity declaration or a CDATA section as if it were the root. Files are read incrementally and stop at that tag, which also sidesteps libxml's 10 MB attribute-value limit that made three real uploads fail to parse whole. Entity references are escaped to literal text, never resolved, so a hostile DOCTYPE never reaches the parser.

**It is designed to coexist, not compete.** Dimensions are written to core's own `_wp_attachment_metadata` `width`/`height` keys, so every consumer benefits. Each axis is considered separately and a valid stored value is never replaced — filling a missing height cannot disturb a width another plugin resolved. `0` and `1` count as absent (`intval( '' )`, and core's bogus SVG 1px). The upload filter hooks at priority 20 so it observes other plugins rather than racing them. `--force` is the single deliberate exception.

The sweep is a deliberate command rather than a lazy write during rendering, for the same reason `prune-originals` is: a page render must not write to the database, or the healing becomes a property of who happened to request an uncached page — and stops entirely on a read-only replica. See `\Parisek\TimberKit\SvgDimensions`.

### Dev Media Proxy

Off by default. Enable it by pointing it at an upstream origin's uploads URL, via **either** an environment variable **or** a PHP constant:

```bash
# .ddev/.env — preferred: one line, no PHP, git-tracked so it
# propagates to every git worktree automatically (DDEV >= 1.25
# surfaces it to PHP via getenv()).
TIMBERKIT_MEDIA_ORIGIN=https://example.com/wp-content/uploads
```

```php
// wp-config.php — alternative / override (the constant always wins)
define( 'TIMBERKIT_MEDIA_ORIGIN', 'https://example.com' );
```

Behavior:

- if a local uploads file exists, its local URL is kept
- if a local uploads file is missing, the URL is rewritten to the configured origin
- a domain-only origin such as `https://example.com` automatically reuses the local uploads path
- a full origin such as `https://example.com/wp-content/uploads` is used verbatim
- Resizer can use the same origin to probe already-generated remote variants when local source files are missing

Configuration source & safety:

- **Constant wins.** When both the constant and the env var are set, the constant is used — an existing `define()` keeps its exact behaviour. An explicitly-empty constant (`define( 'TIMBERKIT_MEDIA_ORIGIN', '' )`) means "disabled" and does **not** fall through to the env var.
- **Self-reference is refused.** If the origin host equals the site's own uploads host, the proxy stays off — a missing-file rewrite would just resolve back to the same missing file. Host-level check (no `www`/port/IDN normalization).
- **`http(s)` only.** Origins with any other scheme are ignored.
- **Dev-only / trusted config.** Anyone who can set the origin can point media URLs (and the remote probe) at a host they choose. Don't enable it in untrusted environments.

See [ADR 0003](docs/adr/0003-dev-media-origin-env-and-self-host-guard.md) for the design rationale.

Available hooks:

- `timber_kit_resizer_missing_source_variants` — extension point used by `DevMediaProxy` to provide remote Resizer variants
- `timber_kit_resizer_probe_remote_variants` — enable/disable remote variant probing, default `true`
- `timber_kit_resizer_remote_variant_probe_timeout` — HTTP timeout for variant probes, default `2.0`
- `timber_kit_resizer_remote_variant_probe_limit` — max remote variant probes per request, default `50`
- `timber_kit_resizer_target_quality` — encoder quality 0-100, default `80` (was `100` before 1.53.0). Honoured for AVIF since 1.53.0 (earlier, except on the smart-crop path, on sites whose lock already had spatie/image >= 3.9.6): before that the AVIF encoder ran at its own default under `100`, and at `100 - quality` under any other value. A site upgrading keeps its old AVIF files until `wp-content/cache/image/` is cleared. A site that sets `100` gets true quality 100, about 25x the old size for an AVIF photo.
- `timber_kit_resizer_quality_in_cache_key` — put a variant's quality in its cache key, default `false` (also settable as `StarterBase::$resizer_quality_in_cache_key`). Without it, re-cutting the same dimensions at a different quality serves the previously generated file. Quality 100 stays out of the path; every other quality, the default 80 included, gets a `-q<N>` suffix. Opt-in because switching it on relocates every variant whose quality is not 100: old cache files orphan and public URLs change.
- `timber_kit_resizer_source_path_in_cache_key` — key the resizer cache on the source's whole identity, default `false` (also settable as `StarterBase::$resizer_source_path_in_cache_key`): its upload directory *and* its own filename, extension included. Without it, two uploads that share a directory-less, extension-less stem occupy one cache path and whichever renders first decides what the other one shows — that covers both `2022/03/11.png` vs. `2022/10/11.png` (directory) and `hero.jpg` vs. `hero.png` in one directory (extension). Opt-in because switching it on relocates **every** derivative — a source at the uploads root included, since the name carries the source's own extension — so old cache files orphan and public URLs change. The name is the stored one, used verbatim rather than re-sanitized (ADR 0008), so a derivative's URL percent-encodes each path segment. Note that on a case-insensitive filesystem `Ebook.svg.avif` and `ebook.svg.avif` remain one file, so a macOS dev box and a Linux server disagree about such a pair. **Set it the same on every host that shares a cache.** `TIMBERKIT_MEDIA_ORIGIN` (DevMediaProxy) has a local site request derivative paths from a production origin; with the flag on locally and off in production, or the reverse, every one of those paths is a 404 on the other host until both agree. Run `wp timber-kit migrate-image-cache` to move them instead of re-encoding them. The command reports with the flag off — reading the plan before deciding is the point — but refuses `--apply` until the flag is on, since nothing would read the layout it moves files into — a flat legacy derivative whose old name maps to more than one distinct source is reported as ambiguous and left in place, since recovering which source it came from is exactly what the flat layout destroyed.
- `timber_kit_resizer_cache_version` — site-wide version appended to every derivative URL as `?v=<version>`, default empty (also settable as `StarterBase::$resizer_cache_version`). Set or bump it to make browsers, the proxy and a CDN fetch derivatives again, for example after they were regenerated at the same path. It changes URLs only: files on disk are not regenerated (delete them with `wp timber-kit clear-image-cache`), a CDN that ignores query strings does not see it, and the page cache must be purged so HTML carries the new URLs. The kit's own block cache includes the version in its key, so cached blocks miss on a bump. Empty leaves URLs byte-identical. DevMediaProxy appends the same version to remote variant URLs. `Resizer::appendCacheVersion( $url, $version )` exposes the same rule.
- `timber_kit_resizer_srcset` — factors of the tuple size for additional files of each variant, default empty (also settable as `StarterBase::$resizer_srcset`). With `array( 0.5, 2 )` a variant entry gains `srcset`, a list of `src` and `width` for the same cut at half, full and double size, ascending. The key is absent when no additional size remains; `src`, `width` and `height` keep describing the tuple's own file. The template prints the list with `w` descriptors. An additional file is never larger than its source: a factor above it stops at the largest box of the same aspect ratio. An upload of unknown size, a `smart-crop` variant and `SocialImage` get no list, and a named variant opts out with `'srcset' => false`. The first render after a change encodes the additional files, and the cache grows with them. DevMediaProxy lists only files that its probe finds, and probes the tuples of one image before its additional files. Each file counts against the probe limit of the request, so raise that limit on a page with many pictures. Set the same factors on both hosts. Empty leaves the output unchanged.
- `timber_kit_resizer_skip_upscale` — do not enlarge an upload smaller than the variant, default `false` (also settable as `StarterBase::$resizer_skip_upscale`). A 900x600 upload at `[1200, 800, '', 'center']` then gives a 900x600 file, and at `[1000, 1000]` a 600x600 one: the largest box of the variant's aspect ratio inside the upload. The `timber_kit_resizer_srcset` factors then apply to that smaller size. `width` and `height` describe that file. A variant that fits keeps its path; the others get a new one, and their old files stay in the cache until you clear it. **Check the layout first**: an image that takes its size from the file, for example `max-w-full h-auto` without `w-full`, is drawn smaller. An unknown source size changes nothing, `smart-crop` never scales, `SocialImage` keeps its exact size, and a named variant opts out with `'skip_upscale' => false`. Set it the same on every host that shares a cache through DevMediaProxy.
- `timber_kit_resizer_aspect_tolerance` — tolerance band around 1:1 used by `Resizer::classifyAspect()` to decide whether a source qualifies as `square`, default `0.1`. Returning a smaller value (e.g. `0.05`) tightens the square band; returning a larger value (e.g. `0.2`) loosens it.

### Google Tag Manager

The kit prints two blocks and the theme decides where they go — the loader in `<head>`, the `noscript` iframe right after `<body>`. Nothing is hooked into `wp_head` on your behalf, because the loader's position relative to consent-mode defaults is the theme's call.

#### 1. Declare the containers

Plain GTM, no server-side tagging — `domain` and `path` are both optional:

```php
class Base extends StarterBase {

	protected array $gtm_containers = array(
		'default' => 'GTM-XXXXXXX',
	);
}
```

That yields Google's standard loader, `https://www.googletagmanager.com/gtm.js?id=GTM-XXXXXXX`, plus the matching `noscript` iframe. Server-side tagging only adds `domain` and `path` to the same shape.

#### 2. Call it from the layout

`templates/layout/layout.twig`, or wherever the theme owns `<head>` and `<body>`:

```twig
<head>
	<script>
		window.dataLayer = window.dataLayer || [];
		function gtag() { window.dataLayer.push(arguments); }
		gtag('consent', 'default', { /* … */ });
	</script>

	{{ gtm_container() }}  {# after the consent defaults, never before #}

	{{ function('wp_head') }}
</head>
<body class="{{ body_class }}">
	{{ gtm_container_noscript() }}  {# first thing inside <body> #}
	…
</body>
```

Order in `<head>` is not cosmetic: GTM reads the consent state at load, so a loader placed above `gtag('consent', 'default', …)` starts before the defaults exist and tags fire with the wrong state.

What lands in the page is Google's published snippet, line for line — same line breaks, same `<!-- Google Tag Manager -->` comments, no vendor attributes and no generator marks. A person diffing the page source against Google's documentation should find exactly one difference: the id-less URL, where a custom path is configured. Whole-output tests pin that.

#### 3. Set the environment constant

```php
// wp-config.php on production
define( 'TIMBERKIT_GTM_ENABLED', true );
```

Optional — without it, production measures and nothing else does. Set it explicitly where an environment is not what `wp_get_environment_type()` reports, or where staging should measure too.

#### Migrating a project off GTM4WP

Both call sites are safe to add **before** the project has any configuration: `gtm_container()` prints nothing and `gtm_container_noscript()` delegates to the plugin, so an unmigrated project renders exactly as it does today. That is what lets one shared layout serve both.

1. Replace `{{ gtm4wp_the_gtm_tag() }}` in the layout with the two calls above, and ship it. Nothing changes yet — the plugin is still the only source.
2. Prepare the switch: commit `$gtm_containers` on the project's `Base` but **do not deploy it yet**.
3. **Set the plugin's Container code placement to *OFF* first**, then deploy the configuration. Do it in that order and in one sitting.
4. Deactivate the plugin if nothing on the site uses its data layer, and drop it from `DEACTIVATE_PLUGINS` in `.ddev/.env` — the environment gate replaces that workaround.
5. Confirm in Tools → Site Health that `gtm_container_not_duplicated` is green, and check the page source for exactly one `<!-- Google Tag Manager -->` block.

**The order in step 3 is the whole point.** Both sources are live between "configuration deployed" and "plugin switched off", and that window double-counts every visit — a doubling reads as growth, so nothing on the site complains and the numbers stay wrong in the report afterwards. Switching the plugin off first inverts the failure: the window measures nothing instead of measuring twice. A gap is visible in the data as a gap, it is bounded by the deploy, and it needs no correction later.

#### Reference

Declare the containers on your `Base`, keyed by language:

```php
class Base extends StarterBase {

	protected array $gtm_containers = array(
		'default' => array(
			'id'     => 'GTM-XXXXXXX',
			'domain' => 'windstream.example.com', // optional — server-side endpoint
			'path'   => 'aBcDeF/',                // optional — see below
		),
		'de' => array( 'id' => 'GTM-YYYYYYY' ),   // inherits domain + path
	);
}
```

A single-language project can write the ID on its own: `array( 'default' => 'GTM-XXXXXXX' )`.

Behavior:

- **No `path`** — the standard `https://www.googletagmanager.com/gtm.js?id=…` loader.
- **A `path`** — the container is addressed by that path, so the ID is left out of the URL entirely. Repeating it would hand blockers the pattern a randomly generated path exists to avoid. The query string then starts at `?l=` instead of continuing with `&l=`.
- **`default` is the fallback**; a language entry states only what differs and inherits the rest. An unknown language falls back to `default`, quietly — a missing translation must not stop measurement.
- **A language written out and left blank is switched off.** `'de' => ''` (or `null`, `false`, `array()`, or an entry with a blank `id`) means *do not measure here* and does **not** inherit from `default` — without it, turning one language off would be unsayable, since every spelling of nothing resolves back to the fallback.
- **Keys are WPML language codes** — what `apply_filters( 'wpml_current_language', null )` returns (`cs`, `de`, `pt-br`), **not** the WordPress locale (`de_DE`, which WPML keeps separately as `default_locale`). The code is a free-text field in WPML → Languages, so read the site's actual value instead of assuming. Matching ignores case and treats `_` and `-` alike, so a key spelled either way still matches — which also means `de-at` and `de_AT` are the same key, and writing both leaves the later one in effect.
- **A regional variant inherits from its base language.** WPML ships `pt-br` / `pt-pt` / `zh-hans` / `zh-hant`; anything else regional — German-Austria, English-UK — is a custom language whose code someone typed. With `de` configured and no `de-at`, an Austrian visitor reports into the German container; add a `de-at` entry when Austria needs its own. Longest match wins, so the specific entry always beats the general one.
- **A malformed value never reaches the page.** The container ID is matched against `GTM-[A-Z0-9]+`, the domain through `FILTER_VALIDATE_DOMAIN`, the path against a charset that excludes `?` and `=`. An invalid ID prints nothing; an invalid domain or path falls back to the Google default, so the container stays reachable and the fallback is visible.

Environment gate:

```php
// wp-config.php — decides when defined
define( 'TIMBERKIT_GTM_ENABLED', true );
```

Without the constant, measurement runs when `wp_get_environment_type()` is `production` and nowhere else. Deliberately not tied to `WP_DEBUG` — turning a log off must not turn measurement off with it.

Configured *and* the plugin still printing its own container is the one broken state: the page loads GTM twice and counts every visit twice, which reads as growth rather than as a fault. The **loader never inspects the plugin** — guessing at a schema this kit does not own can only go wrong in the direction that stops measurement. The state is reported instead by the `gtm_container_not_duplicated` Site Health check (needs `$site_health`), which reads GTM4WP's placement and its `GTM4WP_HARDCODED_GTM_ID` and tells you to switch the plugin off.

**The `noscript` iframe prints only where it can.** `ns.html` takes the container ID as a query parameter and has no ID-less form, so the block is free where the ID already appears in the loader URL and self-defeating where a custom path exists to keep it out. `gtm_container_noscript()` therefore prints by default for a container **without** a custom path and stays silent for one **with** it. Override either way per container:

```php
'default' => array( 'id' => 'GTM-XXXXXXX', 'path' => 'aBcDeF/', 'noscript' => true ),  // print it anyway
'default' => array( 'id' => 'GTM-XXXXXXX', 'noscript' => false ),                      // never print it
```

The iframe always addresses the host root (`https://<domain>/ns.html?id=…`), never the loader path — that path addresses the script only.

One thing the kit does not emit: GTM environments (`gtm_auth` / `gtm_preview`) apply to the Google loader only and are ignored for a server-side path, which has no notion of them.

### WPForms Config Bridge

Define overrides in `wp-config.php`:

```php
define( 'WPFORMS_CAPTCHA_PROVIDER',     'turnstile' );
define( 'WPFORMS_TURNSTILE_SITE_KEY',   '1x00000000000000000000AA' );
define( 'WPFORMS_TURNSTILE_SECRET_KEY', '1x0000000000000000000000000000000AA' );
```

Bridged keys:

- `WPFORMS_<UPPER_SNAKE>` for any key already saved in the `wpforms_settings` option
- common captcha keys are bridged even on fresh installs without saved settings: `captcha-provider`, `turnstile-site-key`, `turnstile-secret-key`, `recaptcha-type`, `recaptcha-site-key`, `recaptcha-secret-key`, `hcaptcha-site-key`, `hcaptcha-secret-key`

The Cloudflare always-pass test sitekey/secret pair above (`1x000…AA` / `1x000…AA`) is recommended for staging/CI to avoid headless detection blocking the challenge widget.

**Local installs get no CAPTCHA.** With `$wpforms_local_captcha_off` on (the default) and `WP_ENVIRONMENT_TYPE=local`, the bridge returns `none` for `captcha-provider` when no non-empty `WPFORMS_CAPTCHA_PROVIDER` is defined. WPForms then prints no widget, loads no script from the provider's domain and skips the server check, so a local form submits and a local screenshot run that blocks external requests passes. The database keeps the saved settings. Staging and production keep their provider. To try the test keys locally, define `WPFORMS_CAPTCHA_PROVIDER` as above. To keep the saved provider, set the flag to `false` in the theme's `Base`:

```php
protected bool $wpforms_local_captcha_off = false;
```

When any override is active, an admin notice on WPForms admin screens lists which setting keys are read from `wp-config.php` or from the local-install default (shown as `WP_ENVIRONMENT_TYPE=local`), so values saved through the WP admin do not silently disappear at runtime without explanation.

### WPForms attachment size guard

WPForms Pro can attach uploaded files to a notification ("Enable File Upload Attachments"). A form that allows several large files can build a message bigger than the mail server accepts: SendGrid takes 30 MB per message, base64 adds a third, and many SMTP servers take less. The server then rejects the whole message, and neither the office nor the visitor gets the entry.

Turn the guard on in the theme's `Base`:

```php
protected bool $wpforms_attachment_size_guard = true;
```

On `wpforms_emails_send_email_data` (priority 99, after WPForms adds the files at 20), `WPForms\AttachmentSizeGuard` sums the raw size of the attachments. Above the limit it removes all of them and puts a notice at the top of the message: in an HTML template a bold lead and a short link ("Open the entry"), in the plain-text template the full wp-admin URL. The notice is Czech when `determine_locale()` starts with `cs`, German when it starts with `de`, English otherwise. An email with no entry ID (entry storage disabled) keeps its attachments, because nobody could open the files in wp-admin.

| Filter | Default | Purpose |
|---|---|---|
| `timber_kit_wpforms_attachment_max_bytes` | `20 * 1024 * 1024` | Raw size limit for all attachments together. `0` turns the guard off. Receives the WPForms `Notifications` object. |
| `timber_kit_wpforms_attachment_notice` | Czech, German or English text | Replaces the notice. Receives the total bytes, the entry URL, the `Notifications` object and whether the template renders HTML; when it does, return safe HTML (escape every value you add). |

What it does not do: the files stay in `wp-content/uploads/wpforms/`, where a direct URL is public, and a `{all_fields}` table in the message still lists those URLs.

### WPForms notification checks

With `$site_health` on and WPForms loaded, the board gets one check per rule. Each reads the published forms and lists every form and notification that breaks the rule (`recommended`, never critical). Reads only.

| Check id | Reports | Fix |
|---|---|---|
| `wpforms_notification_sender_domain` | a sender address outside the site's own domains (home host without `www.`, the From WP Mail SMTP forces, subdomains included); `{admin_email}` and an empty sender resolve to the admin address | the site's own noreply address and `{site_name}` |
| `wpforms_notification_reply_to` | an empty Reply-To while the sender is `noreply@`/`no-reply@` or foreign: a reply would go there, because WP Mail SMTP moves the original sender into Reply-To | the visitor's email field for the office, the office address for the visitor |
| `wpforms_notification_shared_recipients` | one notification to a fixed address (or `{admin_email}`) and to a `{field_id}` at once | split it into an office notification and a visitor copy |
| `wpforms_attachment_size` | uploads the notification attaches (only the fields picked in its settings) that can, at the form's own size and count limits, exceed `timber_kit_wpforms_attachment_max_bytes`; only while `$wpforms_attachment_size_guard` is off | turn the guard on, or lower the upload limits |

Measured on the fleet on 2026-12-08: 17 forms on 11 sites sent as another company's noreply address, inherited from a starter form; on three of them the office's replies to a lead went to that address.

Where a finding is intended, turn off only that rule. A sender domain used on purpose stays allowed and the rule keeps watching every other domain:

```php
add_filter( 'timber_kit_wpforms_allowed_sender_domains', fn ( array $d ) => [ ...$d, 'proficio.cz' ] );
```

A whole rule goes in the theme's `Base`, with the reason:

```php
protected function health_checks( array $checks ): array {
	// Booking form: the office and the guest get one shared confirmation on purpose.
	unset( $checks['wpforms_notification_shared_recipients'] );
	return $checks;
}
```

#### Spam per form and reason

`wpforms_spam_by_reason` (needs WPForms Pro with entry storage) lists, per form, the entries of the last 30 days, how many are spam, and which protection caught them. The reason is WPForms' own entry meta of type `spam`: `Honeypot V2`, `Akismet`, `Country Filter`, `Keyword Filter`, `Direct POST request`, or the captcha provider. A spam entry without a reason counts as `no reason`; trashed entries do not count. An entry an administrator marks as spam by hand carries that administrator's display name as its reason (WPForms stores it so), so the name shows in the list.

```
Last 30 days: Kontakt (#125): 3 of 4 entries spam (Honeypot V2 2, no reason 1).
```

- Always `good` for now. It is information for the fleet probe: a protection that starts eating real enquiries shows as a jump. Thresholds come once the fleet data shows what is normal.
- Counts and reasons only. It never reads field values or `post_data_raw`, because spam entries hold personal data.
- `timber_kit_wpforms_spam_days` changes the window.

### WP Mail SMTP delivery checks

With `$site_health` and [WP Mail SMTP](https://wordpress.org/plugins/wp-mail-smtp/) active, two checks in category `mail` say whether the site's mail goes out. Both read what the free plugin already stores; they send nothing.

| Check | Status | Reads |
| --- | --- | --- |
| `wp_mail_smtp_failing_now` | `critical` when the last send on a connection failed: names the connection, the age, the mailer, whether it was a test email, and the error | option `wp_mail_smtp_email_sending_debug`. WP Mail SMTP clears it before each send, so a record means the last email failed |
| `wp_mail_smtp_recent_failures` | `recommended` from **one** sending error in the last 7 days: the count, the newest time (UTC) and its text | error events (`event_type` 0) in `{prefix}wpmailsmtp_debug_events`, logged whether debug logging is on or not. No table: `good`, and the summary says so |

A failed test email counts: it is the same broken transport. One error is enough, because a lost form notification is a lost enquiry and nobody reads the plugin's log. In `wp timber-kit health` the e-mail addresses in the error text keep only their domain.

### ACF

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$acf_json_keep_on_delete` | bool | `false` | Keep a Local JSON file on disk when its field group, post type or taxonomy is deleted in wp-admin. The database record is still removed; only the unlink is suppressed. Opt-in because it changes what a delete does |
| `$acf_key_rows_repair_on_translation` | bool | `true` | Add missing ACF key rows to a translation when its WPML job completes. See § ACF key rows |

> **Why `$acf_json_keep_on_delete` exists.** ACF treats the JSON file as an export of a database record, so `ACF_Local_JSON` unlinks it on every `acf/trash_*` and `acf/delete_*`. This package inverts that relationship: `acf_json_save_paths()` routes those files into the theme, where they are the versioned source and the database copy is the derivative. A delete in the admin therefore destroys the source. What survives depends on where else that definition exists: a committed file comes back from git, and a group whose database record was only trashed gets its file written again when the record is restored, because ACF hooks `acf/untrash_*` to the save path. A group that lives only in its JSON file has no record to restore, so if it was never committed it has neither, and is gone.
>
> It destroys it quietly, which is the reason for the flag rather than a note in a runbook. The postmeta values survive the delete, but every `_<field>` reference now names a definition nothing can resolve. `get_field_objects()` skips an unresolvable reference with a bare `continue` — no notice, no `_doing_it_wrong()` — so `Helpers::formatFields()` returns an array with the key **absent** rather than `false`. Consumer code reads the absent key as "off" and renders defaults. Nothing fails: the page returns 200, `WP_DEBUG` stays silent, and the stored values are still correct in the database.
>
> With the flag on, the file stays, ACF registers it again on the next load, and the group reverts to the committed version instead of disappearing.
>
> Enable it where the committed JSON is the source of truth for field definitions and the database copy is the derivative. Leave it off where a delete in the admin is meant to remove the definition for good — the flag makes that operation impossible to complete from the admin, because the file registers the group again on the next request. The library keeps it off; deciding which model a project follows is the project's call:
>
> ```php
> class Base extends StarterBase {
>     public function __construct() {
>         $this->acf_json_keep_on_delete = true;
>         parent::__construct();
>     }
> }
> ```

### Gutenberg

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$gutenberg_align_wide` | bool | `true` | Enable wide/full alignment |
| `$gutenberg_responsive_embeds` | bool | `true` | Responsive video embeds |
| `$gutenberg_editor_styles` | bool | `true` | Load editor stylesheet |
| `$mce_exclude_editor_styles` | bool | `true` | Keep `gutenberg-editor.css` out of the **classic** (TinyMCE) editor via `mce_css`. `add_editor_style()` feeds it to both editors, but its rules are scoped to `.editor-styles-wrapper`, which only Gutenberg's body carries — so in TinyMCE it contributes mainly its Tailwind Preflight, which resets `a` to `text-decoration: inherit` and `ol`/`ul` to `list-style: none`. Every ACF `wysiwyg` field then shows links as plain body text and lists with no bullets. Default **on** — that reset is nothing a project wants. Set `false` when the theme styles the classic editor from inside that same file (`body#tinymce` / `body.mce-content-body`), because excluding it switches those rules off silently. See below |
| `$gutenberg_disable_core_patterns` | bool | `true` | Remove core block patterns |
| `$restrict_allowed_blocks` | bool | `true` | Restrict the editor to `$allowed_core_blocks` + ACF blocks via `allowed_block_types_all`. Set `false` on sites whose existing content pre-dates the allowlist — the filter is then not wired at all, so no no-op `allowed_block_types_all()` override is needed |
| `$render_block_passthrough_blocks` | string[] | `[]` | Block names `render_block()` returns unchanged, bypassing the core-block wrapper. Exact names (`'wpforms/form-selector'`), namespace wildcards (`'wpforms/*'`), or `'*'` to disable wrapping entirely. Escape hatch for third-party form/gallery blocks the wrapper would break |
| `$admin_resizable_sidebar` | bool | `false` | Opt-in resizable Gutenberg editor sidebar. Default **off** — the JS/CSS ship inside the package and are served from its `vendor/` dir, which the standard theme `.htaccess` denies, so enabling it also requires an `.htaccess` allow rule (see below). Set `true` to enable |

> **Upgrading with `$mce_exclude_editor_styles` — check the file once.** Search the theme's `static/src/css/gutenberg-editor.css` for `mce-content-body` or `#tinymce`. A match means the project deliberately styles the classic editor from that file, and excluding the file turns those rules off. Either drop the block — if it only restored what Preflight had broken, the native editor now does that job — or set `$mce_exclude_editor_styles = false` and keep it. Nothing warns about this: both states render, one just looks like the native editor and the other like the project's.
>
> The exclusion is also not "nothing is lost". A theme's own `settings.css` imports reach the iframe, so the compiled file typically also carries `:root` custom properties, base-layer element rules (`button { cursor: pointer }`, `html { overflow-anchor: none }`) and class-scoped block styles (`.wp-block-image`, `.wp-block-separator`). None of that styles the text a `wysiwyg` field holds — which is why the flag is safe — but a project with different imports should read its own compiled output rather than trust that list.

> **Enabling `$admin_resizable_sidebar` — `.htaccess` requirement.** The sidebar's JS/CSS are served from the package's `vendor/` directory (`vendor/parisek/timber-kit/assets/…`) via `packageAssetUrl()`. The standard theme `.htaccess` blanket-denies `vendor/` for security (`RewriteRule ^vendor/(.*)?$ / [F,L]`), so the browser would get **403** for those assets. When you set `$admin_resizable_sidebar = true`, also allow static assets under `vendor/` in the project's theme `.htaccess`, **before** the blanket deny:
>
> ```apache
> # Allow static assets shipped inside vendor (e.g. parisek/timber-kit admin
> # CSS/JS enqueued via packageAssetUrl()) — must precede the blanket deny.
> RewriteRule ^vendor/.+\.(css|js|mjs|map|woff2?|ttf|otf|eot|svg|png|jpe?g|gif|webp|avif)$ - [L]
> RewriteRule ^vendor/(.*)?$ / [F,L]
> ```
>
> PHP / source / config under `vendor/` stay forbidden. Projects scaffolded from `wordpress-base` (current `starter_theme`) already ship this allow rule. With `$site_health` on, the `package_assets_reachable` check reports when the assets still answer 403 (see [§ Package assets reachable](#package-assets-reachable)).

### Options Pages

`$options_pages` declares the ACF options page(s). Each entry requires `menu_slug` + `page_title`; optional per-entry keys are `parent_slug` (sub-page), `menu_title` (menu and admin-bar label, default `page_title`), `capability` (default `edit_posts`), `icon_url` (top-level pages only, default `dashicons-admin-generic`), `admin_bar` (bool, default off — add an admin-bar shortcut to this page; any number of entries may carry this key, including sub-pages), and `collapsed` (bool, default off — see below).

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$options_pages` | array | one "Theme Settings" page | List of ACF options pages. `parent_slug` => sub-page; `admin_bar => true` => add admin-bar link for this entry; `post_id` => ACF storage namespace (see below); `[]` disables the feature entirely (no page, no admin-bar link). The default "Theme Settings" entry has `admin_bar => true` |
| `$acf_options_page_box_state` | bool | `false` | Keep each user's collapsed boxes and box order on ACF options pages (see below) |

```php
// one top-level page with an admin-bar shortcut + two sub-pages under it
$this->options_pages = [
    [ 'menu_slug' => 'settings', 'page_title' => 'Theme Settings', 'admin_bar' => true ],
    [ 'menu_slug' => 'footer', 'page_title' => 'Footer', 'parent_slug' => 'settings' ],
    [ 'menu_slug' => 'social', 'page_title' => 'Social', 'parent_slug' => 'settings' ],
    [ 'menu_slug' => 'dev', 'page_title' => 'Dev Settings', 'capability' => 'manage_options' ],
];

// disable completely
$this->options_pages = [];
```

#### `post_id` — storage namespace

Omitted, ACF applies its own default of `'options'`: values land in `wp_options` as `options_<field_name>`, **keyed by field name, not by page**. That holds fine while an install has exactly one set of options pages — and stops holding the moment a second one appears, which it can without any repo change (a plugin's page, or one created through ACF's admin UI, which lives in the database as an `acf-ui-options-page` post and shows up in no grep of the theme).

Two pages then share one namespace, and where their field names overlap they read each other's values. Nothing errors: `get_field('links_login', 'option')` returns the *other* page's stored value, `get_field('links', 'option')` returns `null`, and `Helpers::formatFields()` sees nothing — an options group that resolved to nothing is indistinguishable from one nobody filled in. The colliding case is the worse of the two, because the page renders and looks correct.

```php
$this->options_pages = [
    [ 'menu_slug' => 'settings', 'page_title' => 'Theme Settings', 'post_id' => 'mytheme_settings' ],
    [ 'menu_slug' => 'footer', 'page_title' => 'Footer', 'parent_slug' => 'settings' ],
];
```

Values are stored as `mytheme_settings_<field_name>` and read with `Helpers::formatFields('mytheme_settings')`.

**A sub-page inherits its parent's `post_id`** unless it declares its own. ACF does not — `acf_options_page::validate_page()` applies `'post_id' => 'options'` through `wp_parse_args` to every page independently, parent or not — so without the inheritance a namespaced parent with unmarked children would split one theme's settings across two namespaces and `formatFields()` would return only half of them. Declare `post_id` on the child to opt out.

Inheritance is **transitive**: ACF's `add_sub_page()` accepts a `parent_slug` pointing at another sub-page, so a page nested two levels down takes the namespace of its nearest ancestor that declares one. A `parent_slug` referencing a page *outside* `$options_pages` (a plugin's) inherits nothing — this class cannot know what namespace that page registered with.

Adopting `post_id` also widens what `clear_cache_on_options_save()` matches: it purges on a save to any options namespace rather than the literal `'options'`, since ACF saves through `acf_save_post( $page['post_id'] )` and would otherwise stop purging for exactly the projects that namespace their storage.

Adopting this on a live site is a **data migration**: existing values stay behind under the old prefix and have to be copied to the new one. Set it from the start on new projects.

#### Menu title, collapsed boxes and box state

`menu_title` separates the menu label from the page heading. It matters once a page has sub-pages: WordPress adds the parent as the first submenu entry and copies its menu title into it, so "Theme Settings" would sit beside "Forms" without saying what it holds. When a top-level entry declares a `menu_title` different from its `page_title`, that first submenu entry takes the page title.

```php
$this->options_pages = [
    [ 'menu_slug' => 'settings', 'menu_title' => 'Theme Settings', 'page_title' => 'General', 'admin_bar' => true ],
    [ 'menu_slug' => 'forms', 'page_title' => 'Forms', 'parent_slug' => 'settings', 'collapsed' => true ],
];
$this->acf_options_page_box_state = true;
```

The menu reads "Theme Settings" with the entries "General" and "Forms"; the admin-bar node reads "Theme Settings".

**Box state on options pages is lost without `$acf_options_page_box_state`.** ACF renders the boxes of every options page on the screen `acf_options_page`, so WordPress reads `closedpostboxes_acf_options_page` and `meta-box-order_acf_options_page`. It saves a toggle or a drag under the page's own screen (`closedpostboxes_toplevel_page_settings`, …), and the read key never has a value. Nothing reports it: the toggle animates and the AJAX save succeeds. The flag answers the read key with the value stored under the current page's screen. It is off by default because every box a user once collapsed renders collapsed again after it is switched on.

**`collapsed => true`** opens that page with every field group box collapsed, on every load, and ignores the user's stored state there. It is for a page with many groups, where the editor scans the box titles and opens one. It works with or without the flag.

### Breadcrumbs

Breadcrumb data (`$context['breadcrumb']`) is auto-populated by `StarterBase::timber_context()` from the properties below — projects only override these to customise behaviour. A legacy compatibility guard (`class_exists('\Breadcrumb', false)`) skips auto-populate when a project still ships the pre-1.7 global `\Breadcrumb` class.

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$breadcrumb_labels` | `array<string, string>` | `['home' => 'Home', '404' => 'Page not found', 'search' => 'Search: %s', 'pagination' => 'Page %d', 'author' => 'Author: %s']` | Pre-translated labels for typed items. Defaults are English raw strings — override via `setup_breadcrumb_labels()` (not `__construct()`), see below. |
| `$breadcrumb_menu_name` | `string` | `'main-menu'` | Nav-menu location slug for the menu-trail strategy (`by_menu_trail`). Set to a different menu's location slug if breadcrumbs should follow a non-main navigation. |
| `$breadcrumb_list_page_map` | `array<string, string>` | `[]` | Post type → ACF option key for "listing page" injection between Home and a single post of that type. Example: `['post' => 'article_list']` injects `links.article_list` (from the ACF Global Options Page) as the parent crumb on every single `post`. |
| `$breadcrumb_menu_trail_post_types` | `?array` | `null` | Post types eligible for menu-trail. `null` = auto-detect via `is_post_type_hierarchical()`. Pass an explicit list to opt-in / opt-out specific CPTs regardless of hierarchy. |
| `$breadcrumb_include_pagination` | `bool` | `false` | Append a `"Page N"` item on paginated archive views. Off by default — opt in per project. |
| `$autopopulate_breadcrumb` | bool | `true` | Auto-populate `$context['breadcrumb']`. Set `false` if the theme builds breadcrumbs itself |

#### Localising labels — override `setup_breadcrumb_labels()`, not `__construct()`

Calling `_x()` from `Base::__construct()` to populate `$breadcrumb_labels` triggers WordPress 6.7+'s `_load_textdomain_just_in_time` notice — the constructor runs before `init`, but the theme's textdomain has not loaded yet. `StarterBase` registers `setup_breadcrumb_labels()` on `init` (priority 1) as the project-side hook for translated labels:

```php
class Base extends \Parisek\TimberKit\StarterBase {

    public function setup_breadcrumb_labels() {
        $this->breadcrumb_labels = array(
            'home'       => _x( 'Home', $this->theme_name, $this->theme_name ),
            '404'        => _x( 'Page not found', $this->theme_name, $this->theme_name ),
            'search'     => _x( 'Search: %s', $this->theme_name, $this->theme_name ),
            'pagination' => _x( 'Page %d', $this->theme_name, $this->theme_name ),
            'author'     => _x( 'Author: %s', $this->theme_name, $this->theme_name ),
        );
    }
}
```

`$this->theme_name` in both `_x()` slots is intentional — it doubles as the translation context and the textdomain, so a single project identifier scopes everything. Substitute the source strings with the project's locale (Czech, German, …) and the WPML / Polylang stack picks the right translation at render time.

Projects that don't need translated labels (single-locale English sites) can skip the override entirely — the English defaults declared on `$breadcrumb_labels` apply unchanged.

### ACFML field-definition translation

ACFML translates ACF field **definitions** — labels, instructions, placeholders, prepend/append, choices, message — on every request that loads a field group. `ACFML\Strings\FieldHooks` implements `IWPML_Frontend_Action`, so it registers on the front end with no `is_admin()` guard and hooks `acf/load_field`. Every field then reaches an unmemoized linear scan over a static array, run through WPML's functional library with a closure allocated per element.

On a page view none of those strings is rendered, so the whole walk is discarded.

Measured on a site with 117 field groups and 972 top-level fields: **479 ms with the translation, 370 ms without**, on an otherwise identical stack with a warm Redis object cache. A PHP-FPM slowlog over 3973 slow requests put 71 % of deepest-frame samples inside `wpml/fp` and `wpml/collect`. Only the field level costs anything — the group level measured 1.04 s against 1.11 s.

```php
// Base.php — a site whose templates print a choice LABEL rather than its value
protected bool $acfml_skip_frontend_field_translation = false;
```

**On by default**, because two shapes make it wrong and only one of them is invisible:

- A theme calling `acf_form()` puts labels, instructions and placeholders in front of a visitor. **This detects itself.** `acf_form_head()` reaches `ACF_Assets::add_actions()`, which records itself in ACF's settings, so the guard steps aside on any front-end request that has set a form up — read with `acf_raw_setting()`, never with `acf_has_done()`, which writes the flag it reads.
- A template printing a `select`/`radio`/`checkbox` choice **label** rather than its value cannot be detected from the kit. That is what the property is for. The failure if a site needs it and does not set it is one label rendered in the source language — quiet, and easy to mistake for an untranslated string, so it is worth checking rather than assuming when moving a large existing site onto this version.

Four contexts keep the translation and naming all four is load-bearing: **admin, AJAX, REST and WP-CLI**. Gutenberg loads field groups over REST and ACF talks to admin-ajax from inside it, so an `is_admin()`-only guard would switch the translation off in the editor, where the labels are the entire point.

Retiring this is a one-line default flip once ACFML memoizes its lookup. Not fixed in acfml 3.0-b.1: every file on the hot path is byte-identical to 2.2.4, and so is the bundled `wpml/fp`.

### Performance

Replaces the standalone [Speculation Rules](https://wordpress.org/plugins/speculation-rules/) plugin. After upgrading, downstream projects can `wp plugin deactivate speculation-rules && wp plugin delete speculation-rules` — the same prerender / moderate / logged-out behaviour ships from the theme.

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$speculation_rules` | `?array` | `['mode' => 'prerender', 'eagerness' => 'moderate', 'authentication' => 'logged_out']` | Hooks `configure_speculation_rules()` onto the WP 6.8+ `wp_speculation_rules_configuration` filter. Defaults mirror the standalone plugin's defaults — faster than WP core's `prefetch` / `conservative`, with rules emitted only for logged-out visitors so editors browsing the frontend from `wp-admin` don't trigger `prerender`-driven double-fires of GA / GTM / Productive page-views. Override individual keys per project (e.g. drop to `prefetch` if Consent Mode v2 is configured for imperative tracking), or set the whole property to `null` to fall back to WP core defaults (no override, no auth gate). |
| `$warn_speculation_rules_plugin_redundant` | bool | `true` | Registers a Site Health test (`Tools > Site Health` → `timber_kit_speculation_rules_redundant`). Returns `status: 'good'` when the standalone plugin is inactive; returns `status: 'recommended'` with a "Manage plugin" link when both code paths are running and would duplicate the `wp_speculation_rules_configuration` filter. Passive signal only — no admin-notice banner, no auto-deactivation. |

The companion `wp_speculation_rules_href_exclude_paths` filter is intentionally **not** wrapped — WP 6.8+ core already excludes `/wp-login.php`, `/wp-admin/*`, query-string action URLs, etc., and the standalone plugin only re-emitted a legacy `plsr_…` filter for backwards compatibility. Downstream projects can still hook the WordPress core filter directly when a project-specific URL needs to be excluded.

```php
// Override mode/eagerness in your Base.php (extends StarterBase)
class Base extends \Parisek\TimberKit\StarterBase {
    protected ?array $speculation_rules = [
        'mode'           => 'prefetch',     // safer when Consent Mode v2 fires on pageview
        'eagerness'      => 'moderate',
        'authentication' => 'logged_out',
    ];
}
```

## Block renderer migration guide

If you're upgrading from a theme that carried `timber_block_render_callback()` inline in `functions.php`:

1. Bump the Composer constraint to `^1.5`:

    ```json
    {
        "require": {
            "parisek/timber-kit": "^1.5"
        }
    }
    ```

2. Replace the inline `timber_block_render_callback()` body with a wrapper:

    ```php
    function timber_block_render_callback( ...$args ): void {
        \Parisek\TimberKit\BlockRenderer::render( ...$args );
    }
    ```

    `block.json` files referencing the old function name keep working.

3. Remove the freestanding `add_action( 'acf/save_post', … 'acf_block_…' flush )` hook from `functions.php` — the package now owns it: `StarterBase::__construct()` wires `BlockRenderer::flushPostBlockCache()` to `acf/save_post` at priority 20.

4. (Optional) If you want to keep your existing Tailwind alert template for the empty-block warning, register an override:

    ```php
    add_filter(
        'timber_kit/block_renderer/empty_alert_html',
        static function (string $default, string $block_name, array $attributes): string {
            $block_label = $attributes['title'] ?? $attributes['name'];
            return Timber::compile('@component/alert/alert.twig', [
                'content' => [
                    'message'   => '<strong>' . esc_html($block_label) . ':</strong> ' .
                                   esc_html(__('Pro zobrazení vyplňte požadované údaje v pravém panelu.', 'starter_theme')),
                    'type'      => 'warning',
                    'container' => 'container',
                ],
            ]);
        },
        10,
        3
    );
    ```

    Without this filter the package renders its own Twig template (`@timber-kit/empty-alert.twig`) using Gutenberg's native `.block-editor-warning` classes — no theme styling required.

## Testing

```bash
ddev start
ddev exec "composer test"           # Unit suite (Brain\Monkey, fast — default)
ddev exec "composer test:property"  # Eris property suite (invariant-based)
ddev exec "composer test:all"       # both suites
composer test:integration          # real WordPress + database, see below
composer test:wpml                 # real WPML 5 and 6, local only, see below
ddev exec "composer phpstan"
```

The property suite (`tests/Property/`, powered by `giorgiosironi/eris`) targets pure functions only and runs under its own `phpunit.property.xml` config to stay isolated from Brain\Monkey's Patchwork hooks. CI pins `ERIS_SEED` to the Actions run ID — reproduce a failing build locally with `ERIS_SEED=<run-id> composer test:property`.

### Integration suite

The integration suite (`tests/Integration/`, `phpunit.integration.xml`) boots real WordPress and runs the kit against a real MySQL or MariaDB database. It covers what the stubbed unit suite cannot see: how the kit's hooks act on a REST controller's own query, on the main query, and on core registries such as Site Health. Each test runs in a transaction that WordPress rolls back.

```bash
TIMBERKIT_TEST_DB_HOST=127.0.0.1:3306 \
TIMBERKIT_TEST_DB_NAME=wordpress_test \
TIMBERKIT_TEST_DB_USER=root \
TIMBERKIT_TEST_DB_PASSWORD=secret \
composer test:integration
```

- **The database is wiped.** On every run the core installer drops each table with the `wptests_` prefix and installs a fresh site. Use a database you can lose.
- **No database, no failure.** When the variables are missing or the server does not answer, every test is skipped with the reason. `TIMBERKIT_REQUIRE_TEST_DB=1` turns the skip into a failure; CI sets it.
- **WordPress is pinned.** `wp-phpunit/wp-phpunit` and `roots/wordpress-no-content` are both pinned to `7.1.1` in `composer.json`, so a WordPress release cannot break the suite until both are bumped together.
- `composer test`, `composer test:all` and `composer check` never run this suite.

### WPML suite

The WPML suite (`tests/Wpml/`, `phpunit.wpml.xml`) runs the kit against real WPML, String Translation, ACFML and ACF Pro. It has two profiles, pinned in `tests/Wpml/plugins.lock`:

| Profile | WPML | String Translation | ACFML | ACF Pro |
|---|---|---|---|---|
| `wpml5` | 5.4.2 | 5.4.0 | 5.4.1 | 6.8.13 |
| `wpml6` | 6.0.1 | 6.0.0 | 6.0.0 | 6.8.13.1 |

WPML 4.9 is not tested.

```bash
scripts/wpml-plugins-sync.sh wpml6 <site>/wp-content/plugins   # once per profile
composer test:wpml                                             # both profiles at the same time
composer test:wpml -- --filter BlockOverrideTest
TIMBERKIT_WPML_PROFILE=wpml6 composer test:wpml                # one profile
scripts/test-db.sh down                                        # stop the database
```

- **Local only.** The plugins are commercial, so CI does not run this suite. The sync script copies them from a local site to `~/.cache/timber-kit/wpml-plugins/`, outside the repository. Never commit the copy.
- **The database is a throwaway.** `composer test:wpml` starts MariaDB in Docker on `127.0.0.1:33306`, with its data in memory. To use your own server, set the `TIMBERKIT_TEST_DB_*` variables of the integration suite. The host is `host` or `host:port`; a socket path does not work here. When a host you set does not answer, or `TIMBERKIT_REQUIRE_TEST_DB=1` is set, the run fails instead of skipping. The run drops every table with the prefix `wptests_wpml5_` or `wptests_wpml6_`.
- **No plugin copy, no failure.** The tests are skipped with the command that fixes it. A copy at a version other than the pinned one stops the run. So does a missing Docker, unless `TIMBERKIT_TEST_DB_HOST` is set.
- **CI holds the unit suite's fake to a contract.** `tests/Support/Wpml/WpmlContract.php` runs against real WPML here and against `FakeWpml` in the unit suite.

Rationale: [ADR 0012](docs/adr/0012-wpml-test-tier.md).

## Releasing

Releases are automated through two GitHub Actions workflows:

- `.github/workflows/release-stamp.yml` — manual trigger (Actions tab → **Stamp Release** → **Run workflow** → enter the new semver, e.g. `1.5.0`). The workflow validates the version, requires non-empty `[Unreleased]` content in `CHANGELOG.md`, runs the full PHPUnit + PHPStan suite as a guard, then stamps `[Unreleased]` to `[X.Y.Z] - DATE` (UTC) — leaving a fresh empty `[Unreleased]` block for the next cycle — commits, tags `vX.Y.Z`, and pushes both.
- `.github/workflows/release.yml` — fires automatically on the `vX.Y.Z` tag push. Extracts the matching CHANGELOG section, derives the merged-PR list from squash-merge commit subjects between this tag and the previous tag, and creates the GitHub Release with structured notes (`What's Changed` / `Pull Requests` / `Full Changelog` comparison link). Marks the release as **Latest** only when the new tag is the highest semver, so back-dated patch tags don't steal the badge.

### Per-PR conventions

Add entries under `## [Unreleased]` in `CHANGELOG.md` with [Keep a Changelog](https://keepachangelog.com/) categories (`### Added`, `### Changed`, `### Deprecated`, `### Removed`, `### Fixed`, `### Security`). Squash-merge PRs into `main` so the merge commit subject ends with `(#N)` — the auto-release workflow uses that to assemble the Pull Requests section.

### Distribution scope

`.gitattributes` marks `CHANGELOG.md`, `tests/`, `.github/`, `.ddev/`, `phpunit.xml`, `phpstan.neon`, and other dev-only files as `export-ignore`, so `composer require parisek/timber-kit` only pulls `src/`, `composer.json`, `LICENSE`, and `README.md` into the consumer's `vendor/` tree. No Composer-side `archive.exclude` config is needed — `.gitattributes` covers both `composer archive` and GitHub source-zip downloads.

## License

[GPL-3.0-or-later](LICENSE)
