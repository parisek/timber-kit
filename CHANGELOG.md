# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/).

## [Unreleased]

## [1.76.1] - 2026-12-30

### Fixed

- `Wpml\MenuSyncReadOnly` (`$wpml_menu_sync_read_only`) covers the Menus tab of WPML → Translations. WPML 5.4 moved WP
  Menus Sync there and repairs menus while the tab renders, so a page load changed menus again on sites with the guard
  on. The guard also covers the page without a `tab` parameter when WPML opens it on Menus, and an address with
  `noheader` or extra slashes. WPML 6.0 writes nothing on that tab. There the guard stays off, except on a classic
  theme without menus, menu support and navigation posts.
- `Wpml\MenuSyncReadOnly` keeps the preview tree of WPML 5.4 and later. WPML stores it in a transient now, so the
  rollback deleted it, and the next Sync built it again without the guard.

## [1.76.0] - 2026-12-29

### Added

- `wp timber-kit acfml-sync-preferences --prune` reports the WPML dictionary entries of repeater and flexible content rows
  that no post holds any more, and removes them with `--apply`. Plain field names, keys from a `wpml-config.xml` and keys
  that are not ACF's always stay. Entries set to Translate or Copy once go only with `--include-translatable`, because
  their removal can mark translations as needing update on WPML 4 (#106).
- `wp timber-kit wpml-sync-copy-fields` finds translations whose WPML Copy fields no longer match the original, for
  example after an importer wrote the original without saving the post. It reports by default and copies the original
  values with `--apply`, which needs `--post`, `--post_type` or `--all`. `--apply` deletes a value that only the translation has, as WPML does on a post save (#102).
- Site Health check `wpml_copy_field_drift` (with `$site_health`, only where WPML runs) reports the same differences on the
  500 last modified originals (#102).
- `StarterBase::$resizer_srcset` (default empty) and the filter `timber_kit_resizer_srcset` write several files per
  resizer variant. The value is a list of factors of the tuple size, for example `array( 0.5, 2 )`. An entry
  with more than one size gains `srcset`, a list of `src` and `width` that a template prints with `w` descriptors. No
  additional file is larger than its source.
  With the setting empty the output does not change (#301).
- `StarterBase::$resizer_skip_upscale` (default `false`) and the filter `timber_kit_resizer_skip_upscale` keep an upload
  that is smaller than the resizer variant at its own size, cut to the variant's aspect ratio. An image that takes its
  size from the file is then drawn smaller, so check the layout before you turn it on (#303).

### Fixed

- `wp timber-kit acfml-sync-preferences` no longer writes when it gets `--no-apply`, or `--dry-run` together with
  `--apply`.

## [1.75.0] - 2026-12-26

### Added

- `StarterBase::$twig_autoescape` (default `false`) escapes every value a Twig template prints, like the styleguide's
  `bootstrap.autoescape: true`. Timber builds Twig with escaping off, so `href="{{ item.url }}"` prints a quote
  that closes the attribute. With the flag on, templates mark intended HTML with `|raw`. `|typography`
  escapes its input too: rich text is `{{ text|raw|typography }}`. Before you turn it on, follow the checklist in the
  README ("Twig autoescape"). With the flag off nothing changes (#269).
- With the flag on, titles from `formatLink()`, `formatMenu()`, `formatTerms()` and the breadcrumb that hold an entity or
  a tag are `Twig\Markup` objects instead of strings, so `Q&amp;A` does not print as `Q&amp;amp;A`. Only `<strong>`, `<b>`,
  `<i>`, `<em>` and `<br>` stay in them. Cast to `(string)` in PHP code that needs a string. `MenuData::$title` is
  `string|Twig\Markup` (#269).
- `Helpers::formatTitle()` prepares a title that WordPress already encoded, such as `get_the_title()`, for a template
  that escapes (#269).
- `Helpers::formatLanguageSwitcher( true )` returns plain values instead of HTML-escaped ones, for templates that escape on
  print. The default stays escaped (#269).

## [1.74.0] - 2026-12-25

### Added

- `wp-config/breeze-ad-parameters.php` keeps ad landing URLs in the Breeze page cache. It adds 19 HubSpot parameters,
  `utm_id`, `li_fat_id` and `srsltid` to the list Breeze ignores. Opt-in: load it from `wp-config.php`, because Breeze
  reads the list before the theme. The `timber_kit_breeze_ad_parameters` filter adds or excludes names on a single-site
  install. With `$site_health` on, Breeze active and `WP_CACHE` on, the Site Health check `breeze_ad_parameters` reports
  a missing line (#254).

### Fixed

- `StarterBase::editor_privacy_page_cap()` no longer ends in a fatal `TypeError` when WordPress checks a capability for a
  user that does not exist, for example the deleted author of a page. The capabilities come back unchanged (#239).
- Breeze warmup: a page from `$breeze_warmup_urls` that the sitemap does not carry now gets its post type, so a `types`
  weight from `timberkit_warmup_priority_weights` applies to it. Before, it scored nothing for its type and fell behind
  sitemap pages of the same type. The order changes only on a site that sets a `types` weight. The new
  `CuratedUrls::entries()` returns the post type with each entry (#148).
- Tests: `composer test` could delete files in the filesystem root. Without Imagick or GD, four image tests skipped before
  they named their temp directory, and their cleanup then ran on `/*`. Run as root, it removed
  `/lib64`. The migration test that needs an unwritable directory now skips as root, where it always failed.

## [1.73.3] - 2026-12-11

### Fixed

- The Breeze warmup tail (`$breeze_warmup_tail`) never warmed a URL. Each tick called the global
  `\Breeze_Cache_Preloader::preload_url()`, but every Breeze release that ships the preloader (2.6.0 and later) declares
  it in `Breeze\Cache`. A tick that reached the dispatch failed with `Class "Breeze_Cache_Preloader" not found`, and
  ticks that stopped earlier completed, so the failure looked rare. The tick now calls
  `Breeze\Cache\Breeze_Cache_Preloader::preload_url()`. When the class is missing it logs one line, keeps the cursor and
  ends the chain until the next purge (#291).

### Added

- CI job `Breeze contract` checks every Breeze symbol the kit uses (the preloader class and its `preload_url()`
  signature, `breeze_preload_queue`, `breeze_preload_last_warm`, `breeze_preload_urls`, `breeze_clear_all_cache`, the
  custom-header keys and the detection symbols) against the real plugin from wordpress.org: 2.6.0 and the latest
  release, on every PR and weekly. The test stub for the preloader moves into `Breeze\Cache` (#291).

## [1.73.2] - 2026-12-11

### Fixed

- `OriginalImageRescaler::rescale()` answers `no_original` for an ID below 1 and reads nothing. Before, core's
  `absint()` made an ID of -3 read, and on a real run delete, the journal of post 3 (#289).
- `KeyRows::candidatePostIds()` passed its arguments to `prepare()` in a different order than the placeholders appear in
  the SQL, so the after id was bound to the first field-name placeholder. Pagination never advanced: `wp timber-kit
  acf-key-rows` looped for ever on a site with 200 or more candidates, and the `acf_key_rows_present` health check
  scanned the first batch again until its limit, so it under-reported (25 rows on 12 posts on one site, against 185 on
  136). The alphabetically first field name was never checked. Arguments now follow the SQL order (#287).

## [1.73.1] - 2026-12-08

### Fixed

- `wp timber-kit health`: `package_assets_reachable` reported "could not verify, HTTP 301" on an https site. WP-CLI has
  no HTTPS request, so `content_url()` and the theme URI come out as `http://`, and the check does not follow the
  redirect to https. `Health\Loopback::url()` now gives a URL on the site's own host the scheme of the home URL.
  Seen on proficio.de after the 1.73.0 deploy; wp-admin was not affected.

## [1.73.0] - 2026-12-08

### Changed

- Site Health: one list of checks. `StarterBase::health_check_set()` returns every check the kit runs on a site:
  the board's defaults (with `$site_health`), the three standalone tests, then `health_checks()` and
  `timber_kit_health_checks`. The standalone tests (Speculation Rules plugin, resizer input formats, duplicate
  security headers) now run through the check registry under their own flags, still without `$site_health`, so the
  project override and the filter reach them. Their Site Health keys gain the board prefix
  (`timber_kit_health_speculation_rules_redundant`, `timber_kit_health_resizer_formats`,
  `timber_kit_health_duplicate_security_headers`), and their label no longer changes with the result. Groundwork
  for `wp timber-kit health` (#280).
- Site Health loopback checks share `Health\Loopback::args()`: 5 second timeout, certificate of the site itself not
  verified, as in core's loopback test (`https_local_ssl_verify` turns it on). Before, only the duplicate headers test
  skipped verification, so the others failed on a local install with a development CA, in wp-admin and in WP-CLI alike.

### Added

- `wpforms_spam_by_reason` board check (#278), with `$site_health` and WPForms: per form, the entries of the last
  30 days (`timber_kit_wpforms_spam_days`), how many are spam and the count per WPForms spam reason. Information only
  (always `good`) until fleet data sets thresholds. Reads counts and reasons, never field values or `post_data_raw`.
- WP Mail SMTP delivery checks (#279), with `$site_health` and WP Mail SMTP active, category `mail`:
  `wp_mail_smtp_failing_now` is `critical` when the last send on a connection failed (WP Mail SMTP's own failure
  record), `wp_mail_smtp_recent_failures` is `recommended` from one sending error in its debug events in the last
  7 days. Test emails count. `WPMailSMTP\MailLog` reads both sources; the checks send nothing.
- `wp timber-kit health` (#280): runs the same check set as Site Health (`health_check_set()`) and prints a table or
  JSON (`--format=json`: site, run context, counts, checks). Exit code `0` all good, `1` recommended or a check that
  could not run, `2` critical, `3` refused (`--skip-plugins`, unknown `--check` id). Measures again by default
  (`--cached` to allow the cache); e-mail addresses keep only their domain (`--unmasked` for full addresses). The run
  context names SAPI, PHP, WordPress and kit versions and the image formats the backend knows, because WP-CLI can
  run another PHP build than the web server. `Health\Report` and `Health\RunContext` hold the logic.

- `timber_kit_health_use_cache` filter: `false` makes a check that caches its measurement measure again
  (`duplicate_security_headers`).

### Removed

- `StarterBase::site_health_register_speculation_rules_test()`, `site_health_register_resizer_formats_test()` and
  `site_health_register_duplicate_security_headers_test()`. The registry registers these tests now; no project in the
  fleet called the methods.

## [1.72.0] - 2026-12-08

### Added

- `$wpforms_attachment_size_guard` (default `false`) and `WPForms\AttachmentSizeGuard`. A WPForms notification
  with uploaded files attached can exceed the mail server's size limit; the server then rejects the whole message
  and no recipient gets the entry. Measured on three client sites outside this kit: 32 rejected notifications
  (`552 message file too big`) between August and December 2026. With the flag on, the kit removes the attachments
  when they exceed 20 MB together and puts a notice with a link to the entry in wp-admin at the top of the message, where the files stay available
  (Czech, German or English by the site locale). Tested end to end on proficio.de's SendGrid: 27 MB of uploads
  passed without attachments, and the same send without the guard was rejected (`max content-length exceeded`).
  `timber_kit_wpforms_attachment_max_bytes` changes the limit (`0` turns it off) and
  `timber_kit_wpforms_attachment_notice` replaces the text. An email with no entry ID keeps its attachments.
- Site Health checks for WPForms notifications (with `$site_health`, only where WPForms runs), one per rule:
  `wpforms_notification_sender_domain`, `wpforms_notification_reply_to`, `wpforms_notification_shared_recipients`,
  and `wpforms_attachment_size` (only while `$wpforms_attachment_size_guard` is off). A fleet scan found 17 forms on
  11 sites sending as another company's noreply address, inherited from a starter form; on three of them the
  office's replies to a lead went to that address. `timber_kit_wpforms_allowed_sender_domains` allows a domain used
  on purpose, and a project drops a single rule in `Base::health_checks()`. Reads only. Closes #277.

## [1.71.0] - 2026-12-04

### Added

- `wp timber-kit acf-key-rows` finds ACF values that have no `_<name>` key row and, with `--apply`, adds the rows.
  `Helpers::formatFields()` reads through `get_field_objects()`, which skips such a value, while `get_field()` still
  finds it, so a theme that moves to `formatFields()` loses the content with no error. Measured on one WPML site:
  166 values on translations delivered by the Advanced Translation Editor. The command takes field names from the
  field groups ACF matches to each post and never changes an existing row. Run it before switching a theme to
  `formatFields()`, and before `acfml-sync-preferences`, which skips the same values.
- Site Health check `acf_key_rows_present` (with `$site_health`, only where ACF runs): reports the missing rows per
  post type and field, with sample posts and the command. It inspects up to 500 candidate posts.
- `$acf_key_rows_repair_on_translation` (default `true`): on `wpml_pro_translation_completed` the kit adds the key
  rows the finished translation is missing. Once per job, never on a page request. On by default as a named
  exception to the flag rule; opt out with `false` in the project's `Base`.

## [1.70.1] - 2026-11-20

### Fixed

- A crop tuple's anchor (`top`, `bottom`, `left`, `right`) now decides which part of the source survives. `Resizer`
  ran `fit( Fit::Crop, w, h )`, which crops to the exact size around the centre, and only then
  `crop( w, h, $position )`, which had nothing left to cut: every anchor returned the centre crop, byte for byte, and
  only the cache directory name (`1200x900-right-q80`) carried the anchor. The image is now scaled to cover the target
  box and cropped once, at the anchor. `center` and `crop` keep the old path, so their output stays byte-identical
  and their cached files stay valid.

  **Derivatives already in the cache keep the centre crop under their anchor's directory name.** After the update, run
  `wp timber-kit clear-image-cache` (dry run, then `--apply`), or `regenerate-image-cache --apply`, so anchored
  variants are encoded again. A theme that worked around the old behaviour (an `object-position` on a centre-cropped
  variant, a hand-picked tuple) may see the photo move.

## [1.70.0] - 2026-11-10

### Changed

- **BREAKING (return type):** `fieldFormatter()` and `formatFields()` return a `Parisek\TimberKit\LazyFormEmbed` for
  a WPForms `post_object` field, not the rendered HTML string. Twig prints, filters (`|raw`, `|typography`), `==`,
  `|length`, `is empty` and `json_encode()` cast it and work as before. These break:
  - PHP `is_string()`, `===` against a string, and a `string` parameter in a `declare(strict_types=1)` file
    (`strlen( $form )` throws a `TypeError`). Cast it with `(string)` first.
  - The Twig tests `in`, `starts with`, `ends with` and `same as`. They check for a real string, so they answer
    false and never render the form. Cast it with `(content.form ~ '')` first.

  A survey of the downstream themes that set such a field found only `{% if %}`, `|raw` and pass-through, and no
  `field_formatter_*` filter on a form field.
- A WPForms `post_object` field renders when a template prints it, not when `fieldFormatter()` formats it. The value
  renders once, the first time it becomes a string. `formatFields( 'option' )` formats every options field on every
  request, so every page rendered the options-page form and registered it with the plugin. WPForms then enqueued its
  styles in `wp_footer`, and WordPress 6.9+ hoists late styles into `<head>`: five render-blocking stylesheets on
  pages that print no form. Measured on a downstream site in DDEV: the pages that do not print the form lose all
  five; the pages that print it keep them, and the form validates (#92).
  - The value is created only for a published form whose `post_content` decodes to form data, while the plugin is
    active. Any other case keeps the old eager string, so a form WPForms prints nothing for stays falsy.
  - `{% if content.form %}` gives the old answer. WPForms prints a comment or a wrapper for a form it hides (no
    fields, `wpforms_frontend_load` false), so that form was true before and stays true. Only a third-party filter or
    add-on that makes the shortcode print nothing gives a true value that prints `''`.
    `{% if content.form is not empty %}` is the exact test; it renders the form inside the guard.
  - A Contact Form 7 field keeps the eager string. Contact Form 7 enqueues its assets on every page, so a deferral
    saves nothing, and a deferred render would read the loop post for its container-post field.
  - `$is_preview` still returns the shortcode text as a plain string.
  - The field still counts as dynamic, so `BlockRenderer` and the menu cache do not store it. A serialised value keeps
    the shortcode and never the markup, which carries a nonce.

## [1.69.1] - 2026-11-06

### Fixed

- `Helpers::fieldFormatter()` no longer throws a `TypeError` on a `wysiwyg` or `textarea` field whose value is not a
  string. `expandShortcodes()` passed an array to `do_shortcode()`, and core called `str_contains()` on it, so the page
  returned 500. This happens when a field is written by name and ACF resolves the name in another field group. The
  field now renders as an empty string, also inside a repeater, a group and flexible content. `_doing_it_wrong()`
  names the field once per request, and core prints it under `WP_DEBUG` (#255).

## [1.69.0] - 2026-10-27

### Added

- `$wpml_block_override_skip_wp_editor` (default `false`, needs `$wpml_block_override`). WPML lets an
  editor translate a page in the WordPress editor instead of a WPML editor; each language then owns its
  blocks. `WpmlBlockOverride` ignored that choice and still rendered the source's Copy values on such a
  page, so a translation's own image never showed. With the flag on, the new
  `WpmlBlockOverride::skipWordPressEditorPages()` vetoes the override on those pages through
  `timber_kit/wpml_block_override/should_override` (last, at `PHP_INT_MAX`). It decides with WPML's own resolver
  (`WPML_TM_Post_Edit_TM_Editor_Mode::get_editor_settings()`, present in WPML 4.9 and 5), once per page and request (#248).
- `wp timber-kit wpml-block-override-audit`. A read-only command that lists
  the published pages `$wpml_block_override_skip_wp_editor` would change:
  pages translated in the WordPress editor where `$wpml_block_override`
  changes at least one block today. Run it before turning the flag on for a
  running site. Measured on two sites: one had 0 such pages, the other 21
  pages with 129 blocks. Works on WPML 4.9 and 5 (#251).

## [1.68.0] - 2026-10-27

### Added

- `$wpforms_local_captcha_off` (default `true`, approved exception to the
  default-off rule). A CAPTCHA key is bound to the production domain, so on a
  local install the WPForms widget cannot pass and its script from the
  provider's domain fails a local screenshot run that allows only local
  requests. With the flag on, `WPFormsConfigBridge` reads `captcha-provider`
  as `none` when `wp_get_environment_type()` is `local`. WPForms then prints
  no widget, loads no script and skips the server check; the database keeps
  its settings. A non-empty `WPFORMS_CAPTCHA_PROVIDER` always wins, and staging
  and production are not touched. The WPForms admin notice lists the override
  as `WP_ENVIRONMENT_TYPE=local`. Set `false` to keep the saved provider.

## [1.67.0] - 2026-10-26

### Added

- `$seo_not_found_title` (default `true`, approved exception to the default-off rule). On a 404, Timber's context calls
  `wp_title( ' ' )` before the head renders, and an SEO plugin that has no 404
  title format and caches the first title it sees prints core's padded
  `   Page not found` with no site name. Measured on every live site of a
  downstream fleet running that combination; a site on a plugin that writes
  its own 404 title was unaffected. With the flag on, `Seo\NotFoundTitle`
  hands a whitespace-padded 404 title back to core, which builds
  `Page not found - <site name>`. Only on a 404, and only for a title with
  whitespace at either end. Set `false` to keep the plugin's title.

## [1.66.0] - 2026-10-22

### Added

- `$disable_search_empty_query` (default `false`). With `$disable_search` on,
  the main query was marked 404 but still ran with no search term, so
  `$wp_query->posts` held real posts under a 404 status and the database ran
  a wasted query on every `?s=` URL. With the flag on, the query gets
  `post__in => [0]` and matches nothing. Opt-in: a 404 template that loops
  over `$wp_query->posts` goes from a populated list to an empty one (#175).
- `$disable_search_use_set_404` (default `false`). With `$disable_search` on, a
  blocked search is marked 404 through core's `WP_Query::set_404()` instead of
  four hand-written flag assignments. Core resets every conditional first, so
  `is_archive()`, `is_date()` and the like stop answering true on the 404, and
  the `set_404` action fires. `is_feed` is kept, as in core. The raw request
  arg `$query->query['s']` is still blanked, because `pre_get_posts` runs next.
  Opt-in: a theme could rely on a surviving conditional (#173).

### Fixed

- The resizable editor sidebar no longer polls. `assets/js/gutenberg-resizable-sidebar.js`
  ran a `setInterval` every 500 ms that called `.resizable()` again on a widget
  that already existed. jQuery UI then read computed style across the whole
  document on each tick. With a large ACF block form in the sidebar (about
  11,000 DOM nodes) the main thread was blocked for 230-280 ms per tick, about
  60 percent of the time, even when the editor was idle, and a click into a
  field took one to two seconds. The script now uses one `MutationObserver`
  with a per-frame debounce. It initialises each sidebar element once and
  repairs it only when React replaces the element, resets its class or inline
  style, or removes the handle. It applies the stored width only when the
  inline width differs from it, and writes nothing when nothing changed.
  Behaviour that users see is the same; it stays behind
  `$admin_resizable_sidebar`. Measured on one page: 3,741 ms blocked in 6 s
  before, 0 ms after; a click into a field 22-31 ms. A new Node test tier
  (`tests/js/`, `composer test:js`) pins this (#242).
- A theme without a `Text Domain` header no longer enqueues its script under
  an empty handle. WordPress needs a non-empty handle to track a script, so
  the script now uses the fixed handle `theme`. The script still loads.

## [1.65.0] - 2026-10-09

### Changed

- `uniqueId()` now comes from the kit (`Parisek\TimberKit\Twig\UniqueIdExtension`),
  not from `parisek/twig-common`. The function is the same: one letter, then
  six hex digits, never repeated within one extension instance. The kit no
  longer requires `parisek/twig-common`, which is archived.
  `Parisek\Twig\CommonExtension` stays as an alias of the new class, set only
  when `twig-common` itself is not installed.

### Removed

- The `yaml_parse` and `t` Twig filters and the `{% trans %}` tag, which came
  with `parisek/twig-common`. The owner confirmed that no project in the fleet
  uses them. The `{% trans with {...} %}` form already fatalled on Twig 3, as
  it called the removed `\Twig_Token` class.

## [1.64.1] - 2026-10-04

### Fixed

- `$breeze_skip_server_headers` never rebuilt a stale Breeze config on a live
  site. The rebuild runs on a front-end request, and Breeze loads
  `Breeze_ConfigCache` only for wp-admin and the CLI. The call found no class
  and returned without a sign. The kit now requires Breeze's
  `inc/cache/config-cache.php` when the class is missing, as Breeze does where
  it needs the class on the front end. The unit test used a fake class that was
  already loaded, so it could not see the gap.

## [1.64.0] - 2026-10-04

### Added

- `$breeze_skip_server_headers` (default `true`, a named exception in
  AGENTS.md). Breeze pings the site's own home URL, saves every allowed header
  it sees under `breeze_custom_headers`, and replays the list on each cache
  hit. A header the web server also sends then appears twice. The kit removes
  the server's headers from Breeze's list (`breeze_custom_headers_allow`). The
  names follow `$security_headers`. Off: the theme sends none, so the kit drops
  the managed set without `Permissions-Policy`. On: nothing is dropped. The
  `timber_kit_breeze_server_headers` filter can change the resolved list. A
  Breeze config written before the filter still holds the headers, because a
  purge does not rewrite it. The kit rebuilds it once, after the response,
  from a front-end request only. It never rebuilds from WP-CLI, cron,
  wp-admin, the login page, AJAX or REST, so a deploy in maintenance mode
  cannot make Breeze save an empty list. Set the flag to `false` to keep
  Breeze's own list and restore its config. A header that only PHP sends must
  not be dropped: on a hit PHP does not run.

## [1.63.1] - 2026-10-02

### Fixed

- The duplicate security header warning behind `$warn_duplicate_security_headers`
  never found a duplicate. It asked the response headers object for
  `getValues()`. On WordPress that object is a
  `WpOrg\Requests\Utility\CaseInsensitiveDictionary`, an `ArrayAccess` with no
  such method, so the check ended as "could not verify" on every site. It now
  reads the headers through `ArrayAccess`. A header sent on several lines
  (an array) counts, and so does a value repeated inside one folded line
  (`SAMEORIGIN, SAMEORIGIN`, which Apache produces). A comma list of different
  tokens, such as a `Referrer-Policy` fallback list, is not a duplicate. Two
  sources that send different values in one folded line are still not caught.
  A site with `$security_headers` on may now see a warning that was silent
  before.

## [1.63.0] - 2026-10-02

### Added

- Site Health check `security_headers_single_on_cache_hit`
  (`Breeze\Health\SecurityHeadersSingleOnCacheHit`, category `security`,
  needs `$site_health`). It is registered only when Breeze is active, and it
  does not depend on `$security_headers`. It sends three anonymous `GET`
  requests to the home URL: one with a random query (a cache miss), then the
  plain URL twice, so the last one can be a cache hit. It counts each managed
  security header on the miss and on the hit, as repeated lines and as a value
  repeated inside one comma-joined line. A header with exactly one copy on the
  miss and two or more on the hit is `recommended`. The message names Breeze
  as the likely source and gives a `breeze_custom_headers_allow` filter that
  drops those headers from what Breeze saves. A header absent on the miss and
  repeated on the hit is named separately, with no filter, because the cache
  file is its only source. A hit that cannot be confirmed (no
  `x-cache` with `HIT`, no `Age` above 0, no Breeze `Cache-Provider` for a
  cached file), a failed request or a non-2xx answer is `recommended`
  ("could not verify"), never critical. Detection and advice only.

- Site Health check `breadcrumb_list_rendered` (`Health\Check\BreadcrumbListRendered`,
  category `seo`, needs `$site_health`). It is registered only while
  `$seo_suppress_plugin_breadcrumb` removes the SEO plugin's `BreadcrumbList`:
  the flag is `true`, an SEO plugin is detected, and the plugin's own breadcrumb
  switch is not on. It sends one anonymous `GET` to the newest published post
  of the first public post type that has one. It never requests the home page,
  the static front page or the posts page. A JSON-LD node whose `@type` is or
  contains `BreadcrumbList` or `http(s)://schema.org/BreadcrumbList` (top
  level, a list, `@graph` or nested), or a microdata element with `itemscope`
  and the schema.org `BreadcrumbList` URL among its `itemtype` tokens, is
  `good`. The word in a string value or in text does not count, and an invalid
  JSON-LD block is skipped. Markup inside an HTML comment or inside a script,
  style or textarea element does not count. No list is `recommended` and names both
  fixes: render a breadcrumb in the theme, or set
  `$seo_suppress_plugin_breadcrumb = false`. A failed loopback or a status
  other than 200 is `recommended` ("could not verify"), never critical. The
  request does not follow redirects. With no published post, the check sends
  no request and reports `good`. No new flag.
- `Seo\BreadcrumbSchema::resolve()` returns the running SEO plugin and its own
  breadcrumb switch. `boot()` now uses it.
- Integration test tier: `tests/Integration/`, `phpunit.integration.xml` and `composer test:integration`. It runs the kit against real WordPress 7.1.1 (core test library from `wp-phpunit/wp-phpunit`, core from `roots/wordpress-no-content`, both pinned) and a real database. First tests: the REST page search with the search filter hooked, the frontend search main query, a secondary search query, the filter wiring with `$disable_search` on, and the flag-gated Site Health check. Without a database the suite skips. A new CI job runs it on PHP 8.3 with a MariaDB service. Test-only: nothing under `src/` changes (#217).

### Changed

- `package_assets_reachable` probes the sidebar script
  (`assets/js/gutenberg-resizable-sidebar.js`) as well as the stylesheet. A host
  rule that denies `.js` and allows `.css` no longer passes the check. The result
  is `good` only when both files answer 200. The message names each file that
  failed. A blocked file (403 or 404) wins over a file that could not be
  verified, and the message names both. `PackageAssetsReachable` takes one or
  more URLs (`string $url, string ...$urls`), so a call with one URL still works.
- `package_assets_reachable` runs the `GET` fallback only when `HEAD` answers
  403, 404, 405 or 501. A transport error or any other status on `HEAD` ends
  that file's probe as "could not verify". A host that times out now costs one
  5 second wait per file, not two. A `HEAD` that answers 3xx or 5xx gets no
  `GET` retry. Those answers already ended as "could not verify".

## [1.62.0] - 2026-10-02

### Added

- Site Health check `package_assets_reachable` (`Health\Check\PackageAssetsReachable`,
  category `timber-kit`, needs `$site_health`). It is registered only when
  `$admin_resizable_sidebar` is `true`. It sends an anonymous `HEAD` request
  to the sidebar stylesheet that `packageAssetUrl()` builds. Any answer other
  than 200 is repeated as `GET`. 200 is good. 403 or 404 is `recommended` and
  names both causes with a fix for each: a theme `.htaccess` that denies
  `vendor/` without the static-file allow rule, and a `vendor/` directory the
  web server user cannot enter. A 403 body that contains `Server unable to
  read htaccess file` points to the second cause. A failed loopback is
  `recommended` ("could not verify"), never critical. Neither request follows
  redirects, so a redirect to a login page or a soft-404 handler is reported as
  unverified, not as a healthy stylesheet.

### Changed

- `search_post_type_filter()` is hooked only when `$disable_search` is `false`.
  With the search disabled, the main search query is a 404 and the filter had
  nothing to scope. A project that sets `$disable_search = false` gets the same
  behaviour as before. A project that calls `search_post_type_filter()` itself
  is not affected.

### Fixed

- `search_post_type_filter()` rewrote `post_type` on every `WP_Query` with a
  search term, not only on the frontend search. REST searches
  (`/wp/v2/pages?search=`, `/wp/v2/media?search=`, `/wp/v2/search`),
  `get_posts()` and WP-CLI got `$search_post_types` instead of the type they
  asked for. In the block editor the "Parent" picker listed posts instead of
  pages, and the media picker found nothing. The filter now acts on the main
  query only, the same guard `disable_search()` has. A frontend `/?s=` request
  is unchanged. A theme that relied on the filter for a secondary search query
  must now pass `post_type` itself.

## [1.61.0] - 2026-09-29

### Added

- `VideoCodecs::codecsString()` reads H.264 (`avcC`), HEVC (`hvcC`) and WebM
  (VP8, VP9, AV1) files, not only AV1 in MP4. `Helpers::videoCodecs()`,
  `formatFile()`, `formatVideo()` and `formatVideoSources()` return the bare
  RFC 6381 value in `codecs`: `avc1.64001F`, `hvc1.1.6.L93.B0`, `vp8`,
  `vp9`, `vp09.00.10.08`, `av01.0.01M.08`. The file's own sample entry type
  (`avc1`..`avc4`, `hvc1`, `hev1`) is kept. VP9 in WebM returns the short
  form `vp9` when `CodecPrivate` lacks profile, level or bit depth. The
  parser returns null when it cannot derive an exact value. Every read is
  bounded.
- `Helpers::videoCodecs()` does not cache `none` for a missing or unreadable file.
  A later request can parse it again. A parsed file with no derivable codec still
  stores `v2:none`.

### Changed

- The `_timber_kit_video_codecs` attachment meta now stores a versioned value
  (`v2:<codecs>` or `v2:none`). An entry without that prefix, written by an
  earlier release, is parsed again on its next read and overwritten. No
  migration runs. A file whose codec was unknown before (`codecs` null)
  now gets its value the first time a template reads it.

## [1.60.0] - 2026-09-25

### Added

- `$options_pages` entries take `menu_title`, the label in the admin menu and
  the admin-bar node. `page_title` stays the page heading. Omitted, both use
  `page_title` as before. When a top-level entry declares a different
  `menu_title`, the first submenu entry that WordPress adds for it takes the
  page title, so a parent with sub-pages no longer lists its own menu title
  as its first entry.
- `$options_pages` entries take `collapsed` (default off). That page opens
  with every field group box collapsed, on every load, and ignores the
  user's stored state.
- `$acf_options_page_box_state` (default **off**) keeps each user's collapsed
  boxes and box order on ACF options pages. ACF renders every options page on
  the screen `acf_options_page`, and WordPress saves the state under the
  page's own screen, so the state was lost on every load. Measured in a
  downstream project: a toggle and a drag both came back reset after a
  reload, and both persisted with the flag on. Off by default, because every
  box a user once collapsed renders collapsed again when it is switched on.

## [1.59.0] - 2026-09-23

### Added

- `$remove_wpml_generator` (default **on**) removes WPML's
  `<meta name="generator" content="WPML ver:… stt:…">` from `wp_head`. The tag
  prints the exact plugin version on every front-end page.
  On by default, so the tag disappears on upgrade; set the flag to `false`
  to keep it.

### Changed

- **Upgrade note:** `$wpml_theme_domain_authoritative` is on by default and,
  after the fixes below, finally does what it describes on every WPML site.
  String Translation stops registering and translating the theme's strings
  from its own tables, and the theme's `.mo` from git answers them. A project
  that manages theme strings in String Translation instead of the `.po` must
  set the flag to `false` in its `Base` before upgrading.
- `wp timber-kit acfml-sync-preferences` leaves out keys that WPML 5 already
  resolves at runtime to the same preference. WPML 5 answers keys without a
  dictionary entry through `wpml_resolve_custom_field_preferences`, and ACFML 5
  supplies rules for repeater and group rows; ACFML's `CollapseSubfieldSettings`
  upgrade deletes the entries those rules cover. Writing them back fought that
  upgrade: on one site the rules covered 1240 of 1256 repeater-row entries,
  all with the same preference. A `_<key>` companion is left out whenever
  the resolver answers it, because its Copy value is the command's default,
  not a field definition, and ACFML answers companions Copy once in
  localization mode. The resolver is feature-detected, so WPML 4
  sites behave as before.

### Fixed

- `$wpml_theme_domain_authoritative` now excludes the theme's text domain
  from WPML String Translation. It filtered
  `icl_sitepress_settings['st']['wpml_st_auto_reg_excluded_contexts']`, but
  String Translation reads that list from the separate `icl_st_settings`
  option — in every release from 3.2 to 5.0 — so the flag never excluded
  anything. Measured on a WPML 5.0.2 site: the filtered option carried the
  domain while `AutoRegisterSettings::getExcludedDomains()` returned `[]`,
  and 7 theme strings had been registered again after a cleanup. The flag now
  filters `option_icl_st_settings`, `default_option_icl_st_settings` (the
  option does not exist until String Translation first saves a setting) and
  `pre_update_option_icl_st_settings`, which strips the injected domain
  before String Translation writes its whole settings array back, so nothing
  is persisted. Verified against WPML 5.0.2: String Translation reports the
  domain as excluded, and a settings save leaves it out of the database. The
  docblocks no longer claim that WPML's MO loader skips an excluded domain;
  it does not.
- `$wpml_theme_domain_authoritative` now makes the theme's `.mo` from git
  win at runtime. String Translation loads its compiled
  `wp-content/languages/wpml/<domain>-<locale>.mo` for any domain that has
  one, excluded or not, just before WordPress loads the theme's file, and
  WordPress 6.5+ answers from the first file loaded — so a stale ST
  translation beat the corrected `.po`. The flag now refuses that file for
  the theme's domain at `pre_load_textdomain`, which runs before ST's
  `override_load_textdomain` handler and ends the load. Tested live on WPML 5.0.2: with a compiled file carrying a
  changed string, the page showed the ST value; with the guard, the git
  value. Other domains and the theme's own file are untouched.

## [1.58.0] - 2026-09-22

### Added

- `UpdateContext::adoptBlocks( $from, $to, $transform, $post_ids )` renames a
  block while rewriting its data. `transformBlocks()` replaces `attrs.data` and
  never `blockName`, so an update that tried the rename through it reported
  every post as changed and renamed nothing. The new method reuses the same
  walk (nested blocks, WPML fan-out, revisions, `wp_slash()`, dry-run,
  summary), writes `attrs.name` alongside `blockName` because ACF resolves the
  field group through it, leaves blocks that already carry the target name
  alone while repairing one renamed without its `attrs.name`, and — unlike
  `transformBlocks()` — writes even when the transform returns the data
  unchanged, because the rename is itself the change. Calling it with the same
  name twice throws: every block would match with the short-circuit off, so
  each run would rewrite every post again.
- `UpdateContext::mapFieldKeys( $data, $block_name )` resolves every value
  key's `_`-prefixed field-key twin from the target block's registered ACF
  field group, including repeater and group sub-fields. Reading the group
  rather than deriving `field_<block>_<name>` keeps
  it correct for groups authored in the ACF UI and for repeater rows, whose
  value key carries a row index the sub-field key never has. The index is
  stripped only under a repeater, so a group key with one (`settings_9_title`)
  stays unknown. A value key the group does not define throws instead of being
  dropped, and so does one that two fields could flatten to — a wrong twin
  makes ACF read and write a different field than the author meant. Flexible
  content is out of scope: the row's layout lives in the data, not the schema,
  so those keys throw rather than resolve to whichever layout comes first.
- README § Block data migrations documents the update runner, the update-file
  shape, the rename pair and the rollout order. The command table referenced
  that section before it existed.

## [1.57.0] - 2026-09-17

### Added

- `SocialImage::FEATURED` (`'@featured'`) in `$social_image_fields` places the
  featured image at that position in a post type's chain:
  `'post' => array( '@featured', 'image' )` tries the featured image before the
  field. Without the token the featured image stays last, so no existing map
  changes.

### Changed

- The AIOSEO bridge no longer treats the automatic image sources (`featured`,
  `content`, `attach`, `author`, `auto`) as an editor's choice. A post left on `default` is decided on AIOSEO's global source for posts, as the plugin itself resolves it. AIOSEO's Yoast
  importer writes one onto every post, so on a migrated site the bridge stood
  aside almost everywhere, and `content` on block content rendered no
  `og:image` at all. The bridge now keeps the featured image under `featured`
  (supplying only where the post has no featured image that resolves, which
  includes an assigned ID whose attachment is gone) and supplies the
  preview under the other automatic sources, which pick
  an arbitrary body image. `custom_image` and `custom` still defer, and so does
  any source it cannot name. Affects sites that already set `$social_image_bridge`.
- With the bridge on and "Use Data from Facebook Tab" off for a post,
  `twitter:image` now takes the resolved Open Graph image instead of a separate
  preview. A post whose editor chose the Open Graph image no longer shares a
  different picture on X. The Twitter side reads AIOSEO's own global Twitter
  source for a post left on `default`, and defers to a source it cannot name,
  so an editor's card image is never overwritten. Affects sites that already
  set `$social_image_bridge`.

## [1.56.0] - 2026-09-16

### Added

- `wp timber-kit regenerate-image-cache [<path>...] [--format=<format>]
  [--older-than=<date>] [--limit=<n>] [--quality=<n>] [--threads=<n>]
  [--sleep=<ms>] [--max-load=<n>] [--apply]` (#193) re-encodes resizer
  derivatives at their existing paths.
  `clear-image-cache` is unsafe on a live site: between the delete and the next
  render a page cache still points at the file, and
  `<source type="image/avif">` has no fallback, so the visitor sees a broken
  image. This command encodes into a temp file beside the target and renames it
  over the target, which is atomic on one filesystem, so the URL is never
  missing and never half-written.

  A new file replaces the old one only once it encoded, weighs more than zero,
  decodes -- for AVIF a full frame read, because a truncated `mdat` keeps a
  good header -- and measures the same pixel dimensions as the file it
  replaces. It also takes that file's mode, because `rename()` keeps the temp
  file's own permissions and a cron under a different umask leaves derivatives
  the web server cannot read. Anything else keeps the old file and reports
  which check refused the new one. The run reports the median size ratio and
  counts a file at or below 1.2x as suspect, which is a report and not a
  refusal.

  Nothing is deleted: a derivative whose source is gone is reported as an
  orphan. One run at a time: the run holds a lock in the cache directory and
  sweeps the temp files left by runs that are no longer alive. It refuses to
  start with less than three times the selected files' weight free on the
  cache filesystem, and exits non-zero when a file failed or the load gate
  gave up with work left.

  `--older-than` is the resume mechanism, so with `--limit`, `--sleep`,
  `--threads` and `--max-load` a large site spreads the encode cost over
  several nights from cron; a relative value is refused because it moves with
  the run. The parameters are read from the derivative path, so the command
  needs `$resizer_source_path_in_cache_key`. Dry-run by default.

- `Parisek\TimberKit\ImageCacheRegenerator` (#193), the tested logic behind that
  command: path parsing, selection, the temp-file-plus-rename write and the
  checks around it -- the run lock, the stale-temp sweep, the cutoff parser,
  the disk preflight, the thread cap and the exit status.

### Changed

- `Resizer::encodeVariant()` (#193) splits the encode step out of
  `processVariant()`, so a caller can aim the same encode at an exact path.
  Private API of the package, marked `@internal`. The encode is moved, not
  rewritten, so rendered output is unchanged.

## [1.55.0] - 2026-09-16

### Added

- `Wpml\MenuSyncReadOnly` and `StarterBase::$wpml_menu_sync_read_only`
  (default off). A plain page load of WPML → WP Menus Sync writes to the
  database: one visit removed 56 menu items and rewrote 230 `icl_translations`
  rows. On that screen the guard switches autocommit off and rolls back the
  writes through `$wpdb` at shutdown, then flushes an external object cache.
  It blocks the screen (HTTP 403) when it cannot prove the rollback, for
  example a table that is not InnoDB. A logged-out request reaches those writes
  too, because `init` runs before WordPress authenticates, so the guard covers
  it as well. A confirmed Sync is a separate AJAX
  request and still writes, but no longer applies WPML's page-load repairs.

## [1.54.0] - 2026-09-15

### Added

- `timber_kit_resizer_cache_version` filter and `StarterBase::$resizer_cache_version`
  (#186). When set, every resizer derivative URL gets `?v=<version>`, so
  browsers, the proxy and a CDN fetch it again after it was regenerated at the
  same path. Derivatives are served with long lifetimes (neoli.org:
  `max-age=2592000`), so without it a returning visitor keeps an old copy for
  up to 30 days. URLs only: files on disk are untouched, and a CDN that
  ignores query strings does not see it. Empty by default, which leaves URLs
  byte-identical, so no flag. DevMediaProxy carries the same version, and
  the block cache key includes it when set.

- `wp timber-kit clear-image-cache [<image>...] [--format=<format>] [--apply]`
  (#187) deletes resizer derivatives so they regenerate on the next request:
  every derivative, one output format, or the derivatives of selected images
  by attachment ID or file name. Names match in both cache layouts and include
  the `-scaled` copy WordPress serves. Dry-run by default; deletes files only,
  and only inside the cache directory. Replaces deleting cache files by hand
  after a resizer change such as 1.53.0's AVIF quality fix.

## [1.53.0] - 2026-09-15

### Added

- `Breadcrumb` logs a dropped listing step under `WP_DEBUG` (#183). When a
  `list_page_map` entry has no `url`/`title` in the `links` option for the
  current request, the step is still omitted, but the error log now names the
  post type, the missing `links.<key>`, the options store and the WPML
  language: `[timber_kit/breadcrumb] listing step dropped post_type=post
  key=links.article_list options=option lang=en`.

  **Why.** On a WPML + ACFML site the `links` group is translatable, so a
  language whose options were never saved reads `null` there while the default
  language renders the step. Before this the trail simply lost a step in one
  language, with nothing to explain it — and verifying from WP-CLI does not
  help, because `wpml_switch_language` there still returns the default
  language's value.

  **Output is unchanged**, so no flag: the log goes to `error_log()`, not a
  notice, and is silent without `WP_DEBUG`. The step-building condition is
  untouched — an entry the code accepted before still renders. Same idiom as
  the `WpmlBlockOverride` diagnostics.

### Fixed

- AVIF variants are encoded at the requested quality. It never was before.
  spatie/image's Imagick driver set the wand-level compression quality to
  `100 - $quality`, meant for PNG, and ImageMagick's AVIF coder reads the wand
  value. So `timber_kit_resizer_target_quality` ran backwards for AVIF:
  80 encoded as 20, and the default 100 encoded as 0, which the coder treats
  as its own default. The smart-crop path set only the image-level value,
  which AVIF ignores, so it always ran at the coder default. JPEG and WebP
  read the image-level value and were never affected.

  The Spatie paths are fixed by requiring spatie/image `^3.9.6`, which fixed
  the driver upstream ([spatie/image#332](https://github.com/spatie/image/pull/332));
  the smart-crop path is fixed here. Measured on one 3000x2000 photo resized to
  1600 px (SSIM against a lossless resize):

  | Setting | Before | After |
  | --- | --- | --- |
  | quality 80 | 7 KB, 0.955 | 44 KB, 0.985 |
  | no quality set | 18 KB (coder default) | 44 KB (new default, 80) |
  | quality 100 set | 18 KB (coder default) | 454 KB |

  **What a site sees.** Cached AVIF files keep the old encoding: the cache key
  does not change, so nothing moves until `wp-content/cache/image/` is
  cleared. After that, AVIF follows `timber_kit_resizer_target_quality`, or
  the new default of 80 when a site sets none. A quality chosen by
  comparing output before this release was compared at a different effective
  value.

  The "Before" column assumes spatie/image below 3.9.6. The kit allowed
  `^3.8`, so a site whose lock resolved 3.9.6 (released 2026-08-18) already
  had the requested quality honoured on every path except smart-crop; under
  the old default of 100 its AVIF files were already large, and the new
  default of 80 makes them smaller.

  **Upgrading.**
  1. `composer update parisek/timber-kit` (pulls spatie/image 3.9.6; a lock
     pinning spatie/image below that fails to resolve, which is intended).
  2. Clear `wp-content/cache/image/`, or accept the old AVIF files until they
     are regenerated.
  3. A theme that sets no quality now gets 80 for every format, JPEG and WebP
     included (was 100). Set `timber_kit_resizer_target_quality` to keep 100.
  4. `$resizer_quality_in_cache_key` keeps its paths: quality 100 goes
     unsuffixed and every other quality gets `-q<N>`, as before. A theme on
     the default with the key on moves from the plain directory to `-q80`
     once; a theme that already set 80 keeps its `-q80` paths.

### Changed

- The default `timber_kit_resizer_target_quality` is 80 (was 100), for every
  format. Honouring quality 100 would make AVIF about 25x larger on every
  site that sets none. JPEG and WebP at 80 also get smaller than they were.
- The quality cache key now omits the suffix for quality 100 as a fixed
  rule, not for "the default quality". Tied to the default, lowering it to 80
  would have moved every cached variant on sites with the key on.
- Requires spatie/image `^3.9.6` (was `^3.8`).

## [1.52.0] - 2026-09-15

### Added

- `wp timber-kit rescale-originals` re-runs the upload pipeline from the
  originals WordPress preserved beside `-scaled` images, so a raised
  `$big_image_size_threshold` reaches images uploaded under a lower one.
  Dry-run by default, `--apply` to write. An original that now fits serves
  as-is; a larger one gets a new `-scaled` copy at the threshold.

  **Why not `wp media regenerate`.** Core rewrites `_wp_attached_file` only
  when it downscales. For an original that now fits, regenerate leaves the
  metadata describing the original and every URL serving the old `-scaled`
  file. The command also copies the result to every attachment row over the
  same file (WPML translations) and purges the stale resizer derivatives.

  Core reports no failure from `wp_create_image_subsizes()`, so the command
  trusts only what it reads back: attached file, served dimensions, every
  sibling row, missing sub-sizes. Anything else rolls every row and the old
  `-scaled` file back. Each attachment is journalled first, so a killed run is
  put back by the next one. It only grows images; a lowered threshold reports
  `unchanged`.

## [1.51.0] - 2026-09-11

### Added

- `Helpers::getEditorAllowedHtml()` now permits `aria-label` on `<a>`, and
  `target` restricted to `_blank` and `_self`. Both are presentational/assistive rather than scripting surfaces, and
  `rel` was already permitted — which left the list allowing the mitigation for
  `target="_blank"` while forbidding the attribute it mitigates. Browsers have
  implied `rel="noopener"` on `target="_blank"` since 2021, so the historic
  reverse-tabnabbing route is closed in the engine too.

  **Why it matters in practice.** This list runs on `acf/update_value/type=wysiwyg`,
  i.e. at SAVE time, so an editor who typed `target="_blank"` was losing it in
  the database, silently. Announcements and rich-text bodies routinely link to
  an external form or a PDF.

  `target` carries a wp_kses value restriction rather than a bare `true`:
  `_top`, `_parent` and named browsing contexts stay refused, because on a page
  embedded in an iframe those let a link navigate the embedding document, which
  is wider than the new-tab case this entry exists for.

  Purely additive: every tag and attribute previously permitted still is
  (verified — 28 tags before and after, nothing removed). Nothing that was
  being stripped starts being stored except these two attributes on anchors.
  Note the direction is the safe one by construction: because the list runs at
  save time, **removing** an entry would delete stored content on a field's
  next save, while adding one cannot.

### Security

- `Helpers::formatAnnouncement()` now sanitises `text` with `wp_kses()` and
  `getEditorAllowedHtml()` instead of returning the stored value unchanged.
  The announcement bar renders this field through Alpine's `x-html`, so
  whatever an editor stores reaches the DOM as markup — a contributor could
  put a script there. Every other editor-content path in `Helpers` already
  went through `wp_kses()`; this one was the exception.

  **Upgrade note.** For ordinary announcement copy — a paragraph, emphasis,
  a link — this is a no-op. Two consequences on sites that stored something
  outside the editor list: that markup is removed, and because the bar's
  `sessionStorage` dismissal key is derived from the text, a changed text
  forks a new key, so a visitor who had dismissed that announcement sees it
  once more.

  A project that was sanitising in its own `Base.php` can drop that override.

## [1.50.0] - 2026-09-11

### Added

- `seo_suppress_plugin_breadcrumb` (default **on**) removes the SEO plugin's own
  `BreadcrumbList` from its JSON-LD, leaving the theme's microdata as the only
  one on the page.

  Every theme on this kit renders a breadcrumb built from
  `timber_kit_breadcrumb_items` and `$breadcrumb_list_page_map`. The plugin adds
  a second list from data it derived itself, and it is the worse copy because it
  cannot see the trail the theme decided on. Measured on two unrelated projects:
  on `rezidence-ponavia` the page read `Úvod > …` while AIOSEO's graph said
  `Home > …` — `homepageLabel` defaults to `Home` and is not per-language — and
  on `sloneek` Yoast's leaf was the editor's internal working title rather than
  the rendered heading.

  **Defers to the plugin's own "Enable Breadcrumbs" switch where that switch
  exists.** Turn it on and this stands aside: an editor who asked for the
  plugin's breadcrumbs wants its markup too.

  That switch is a legacy remnant, not a current setting, and the distinction
  matters. AIOSEO's upgrade routine adds `breadcrumbsEnable` to its
  deprecated-options list **only** on a site that had breadcrumbs explicitly
  switched off; a site that never touched it has no such switch and breadcrumbs
  are simply on. The key also sits in `allDeprecatedOptions`, a removal list. So
  a missing switch is read as **no signal**, not as "off", and the flag governs
  — otherwise the behaviour would invert on the release that drops the key. All
  26 projects on this kit currently carry it.

  Neither plugin offers a setting that drops only the schema. AIOSEO's own
  settings screen says so outright ("By default AIOSEO will automatically add
  breadcrumbs to the schema markup"), and its `enable` key gates the visual
  widget on a path the graph never reads.

  Both plugins are filtered on the finished graph — `aioseo_schema_output` and
  `wpseo_schema_graph` — so the node and the `breadcrumb` property that
  references it by `@id` go in one pass. Removing only the node would leave a
  reference to an id that no longer resolves, which is worse than the duplicate.

  Rank Math is not covered; its filter surface was not examined.

  **Upgrade note:** set it `false` on a site that wants both lists. A site whose
  theme renders no breadcrumb loses the plugin's list and gains nothing — 8 of
  the 26 projects on this kit are in that position — so on those either set the
  flag `false` or switch the plugin's own breadcrumbs on.

## [1.49.0] - 2026-09-10

### Added

- `disable_author_archives` (default **on**) forces a 404 on
  `/author/{nicename}/`. `block_author_enumeration` already stops `/?author=N`
  because core redirects it to that URL and the redirect leaks the login slug —
  but the URL it redirects to kept answering, which is half a guard. The kit now
  closes the fourth enumeration vector alongside REST, the users sitemap and the
  query-string form.

  Measured across the 26 projects on this kit: **none has a working author
  archive.** Two route `is_author()` (`geetoo`, `geetooholding`) but neither
  ships the `author.twig` their branch points at, and no theme anywhere links to
  an author URL. A site that deliberately publishes author pages sets the flag
  to `false`.

  It also implies `disable_author_sitemap`: an archive that answers 404 must not
  be listed, so the two flags are not allowed to disagree.

  The 404 is set on `template_redirect`, not by removing the rewrite rules.
  Rules are cached in the database, so dropping them would leave the flag
  appearing to do nothing until somebody ran `wp rewrite flush`.

  **Upgrade note:** set it `false` on sites that intentionally publish author
  pages. Same shape as `$disable_author_sitemap` in 1.8.0, and the two now move
  together — disabling the archives forces the sitemap provider off whatever
  that flag says.

## [1.48.0] - 2026-09-09

### Fixed

- `disable_search()` decided whether to act by asking the global `is_search()`
  instead of the `$query` object it was about to mutate, and never checked
  `is_main_query()`. `parse_query` fires for every `WP_Query`, not only the
  main one, so during a real search request a secondary query built by a
  template, a block, or another `parse_query` registrant (WPML registers one
  on this hook) got its `is_search` cleared, its `s` blanked, and `is_404`
  set, even though it was never a search. The guard now reads
  `$query->is_search` and `$query->is_main_query()`, matching the sibling
  `search_post_type_filter()`, which already reads the object it was handed.
- `BlockRenderer` cached blocks that render a WPForms form, and every request
  after the first then served the form markup with no CSS and no JS. The form
  looked correct and did nothing.

  The renderer refuses to cache a block with side effects, but it detected them
  by comparing the script and style queues around the render. WPForms enqueues
  nothing while it renders: `WPForms_Frontend::output()` only appends the form
  to its own `$forms` array, and the enqueue happens later, on `wp_footer`
  priority 15, where `assets_footer()` returns early while that array is empty.
  So the queues never moved, the block was stored, and the shortcode never ran
  again.

  Measured on a live site before the fix (external evidence, not reproducible
  from this repository): after flushing one page's block-cache group, the first
  request carried 12 WPForms scripts and every request after it carried zero,
  with the form markup unchanged throughout.

  The guard now applies two further tests. It compares
  `Helpers::dynamicFormatCount()` around the render — the counter
  `MenuFieldsCache` already uses for the same question, which rises when a
  value Helpers was handed still held a registered shortcode. And it watches
  core's own `do_shortcode_tag` filter, which fires for every shortcode
  WordPress actually executes.

  The second test is needed because the counter has a blind spot that covers a
  common case: `formatFields()` calls `get_field_objects()` with ACF's default
  `$format_value = true`, and ACF's WYSIWYG `format_value()` applies
  `acf_the_content`, which carries `do_shortcode` at priority 11. A
  `[wpforms id="…"]` typed into a WYSIWYG field is therefore already expanded
  before any value reaches Helpers, so no bracket is left to count. The probe
  also covers Twig-side `do_shortcode()` and `field_formatter_<type>`
  callbacks, without naming a plugin.

  Cost: a block whose render executed any registered shortcode is no longer
  cached — its own, or another post's, since a listing block that renders a
  listed post's `[caption]` is impure by the same argument. Harmless shortcodes
  count. That is the safe direction, and skipping a cache write is cheaper than
  serving a dead form.

  Projects only affected when production runs an external object cache with
  `flush_group` support; without one the cache path was never active.

### Added

- `timber_kit/block_renderer/has_side_effects` filter — overrides the
  side-effect verdict for one block render. `timber_kit/block_renderer/use_cache`
  cannot do this: `writeToCache()` requires `$use_cache && ! $has_side_effects`,
  so forcing `use_cache` on does not restore caching for a block the guard
  rejected.

## [1.47.0] - 2026-09-09

### Fixed

- `disable_search()` converted a search query to a 404 template but never sent
  a 404 status. `WP::handle_404()` bails on `is_404()` before its own
  `status_header()` call, so with `is_404` already set the response answered
  `200` with the not-found template (`/?s=…`), while a genuinely missing URL
  correctly answered `404`. The fix sends `status_header( 404 )` and
  `nocache_headers()` explicitly, since core will not. Does not touch the
  secondary-`WP_Query` gap in `is_search()` — a separate, pre-existing issue.
- `remove_global_styles_and_svg_filters()` never removed anything. WordPress
  registers `wp_enqueue_global_styles` **twice** — `default-filters.php` has it
  on both `wp_enqueue_scripts` and on `wp_footer` at **priority 1** — and this
  method removed only the `wp_footer` one, without a priority. `remove_action()`
  matches on the (hook, callback, priority) triple, so against a callback
  registered at 1 the default 10 silently misses. Proven with WordPress's own
  hook API on a throwaway hook: the removal returns `false` and
  `has_action()` still reports priority 1. Every theme calling this shipped
  `global-styles-inline-css` while believing it had removed it.

  Scope is deliberately just that. The method name says `_and_svg_filters`
  and this changes nothing about them —
  `wp_global_styles_render_svg_filters` was deprecated in WP 6.3 and is
  registered on no hook on current WordPress (verified on 7.0.4), so a
  removal for it would be dead code, and it is a separate concern from the
  stylesheet in any case.

### Added

- `$remove_global_styles` (bool, **default `false`**) gates the method above.
  The fix makes the removal work, and working is a behaviour change, so it is
  opt-in rather than a silent flip on every consumer.

  Off is not a placeholder default. The stylesheet also carries the
  `.has-*-color` / `.has-*-font-size` classes Gutenberg writes into content,
  so removing it changes rendered output on any site whose editors have used
  those pickers — measured across the fleet, more than half of them have. The
  property's own docblock carries the numbers and the one-line query that
  tells a project which side it is on.

### Changed

- `setup_breadcrumb_labels()` docblock now shows a **string literal** as the
  `_x()` context and domain, and explains why. The previous example used
  `$this->theme_name`, which resolves correctly at runtime but makes the
  strings invisible to `wp i18n make-pot` — a variable cannot be resolved in
  the context position, so those calls are skipped and the catalogue is written
  without them. Nothing errors; the strings just never become translatable.
  Measured on one theme: 11 strings extracted with the property form, 16 with
  literals. Docblock only, no behaviour change. Reported in #165.

## [1.46.0] - 2026-08-31

### Added

- Site Health — `resizer_output_format_writable`. The existing
  `timber_kit_resizer_formats` test asks which formats the backend can
  *decode*; nothing asked whether it can **write** the format the resizer
  targets, and that is the one every image passes through. When the encode
  fails, `Resizer::resizeImage()` logs and returns null, so the variant drops
  out of `<picture>` with no fallback and nothing visible in wp-admin.

  The check encodes a half-transparent 16x16 image in the configured format and
  reads a pixel back, because a capability list cannot see the failure that
  prompted it: Cloudways' ImageMagick 6.9.11 listed AVIF and wrote AVIF, and
  flattened the alpha channel while doing so. Four verdicts stay distinct — no
  backend, missing delegate, read-only delegate, dropped alpha — because they
  send an admin to four different fixes.

  Backend selection mirrors `Spatie\Image` and `Resizer::probeBackendFormats()`
  exactly (Imagick when the class exists, GD otherwise), so the probe cannot
  report a failure production never hits. The format is read through
  `timber_kit_resizer_target_format`, so a project that switched to WebP is
  told about WebP. Delegate-free formats (JPEG/PNG/GIF) short-circuit without
  an encode.

  The verdict is measured on a real build, so a host that reports AVIF support
  and cannot encode it is caught. GitHub's runners are exactly that host:
  `gd_info()['AVIF Support']` is true there while `imageavif()` fails, because
  libavif ships with a decoder and no encoder.

  Encoding and decoding are judged separately. A build that writes the format
  but cannot read its own output back reports `unverified` (recommended), not a
  failure — the resizer still produces valid files there, and calling that
  broken would be a false alarm. GitHub's runners hit exactly this case.

  "No backend at all" is asked before the format question, so a project that
  filtered the output to PNG cannot get a green row on a host where nothing
  resizes.

  The format is probed exactly as the filter returns it. `Resizer` normalises
  only per-variant formats, so a filtered `AVIF` reaches the encoder uppercase
  — probing a lowercased copy would test a format production never uses.

  Nothing is cached: the probe costs ~6 ms, and Site Health direct tests run on
  one admin screen and in the weekly cron, so a cache would buy milliseconds
  and owe a staleness bug.

- `StarterBase::$resizer_source_path_in_cache_key` (default `false`) keys the
  resizer cache on the source's whole identity — its upload directory *and* its
  own filename, extension included — so two uploads that share a name stop
  sharing one cached derivative. Without it the derivative is named for the
  source's directory-less, extension-less stem alone, so `2022/03/11.png` and
  `2022/10/11.png` collide on directory, and `hero.jpg` and `hero.png` in one
  directory collide on extension. Measured on a five-language production site:
  496 names map to more than one source file, and 152 of those collide inside a
  single directory (same name, different extension).

  The name is the source's stored name, used **verbatim** rather than passed
  through `sanitize_file_name()` again. That function is filterable, and this
  package filters it: `StarterBase::clean_uploaded_filename()`, on by default,
  lowercases and maps underscores to hyphens. Right at upload, wrong as a cache
  key — `usp_1.webp` and `usp-1.webp` collapse onto one derivative. Eight such
  pairs measured on one site, six of them visibly different images, and the
  same default applies to every consumer that has not turned
  `$clean_image_filenames` off. A name is now refused, never repaired: a path component is
  used as stored unless it could leave the directory it is written into. The
  delete reads its directory and compares instead of calling `glob()`, which
  is what previously forced the rewrite. Consequence: a derivative's public
  URL percent-encodes each path segment, since a stored name may carry a
  space, `#` or `%`.

  Set the flag the same on every host that shares a cache: DevMediaProxy has
  a local site fetch derivative paths from a production origin, so a
  disagreement makes every one of those a 404 until both sides match.

  Three things to check before enabling on a live site. Any rule that matches
  the cache path — CDN, nginx, `.htaccess` — now sees a deeper path with
  percent-encoded segments, and any script that greps or rsyncs the cache tree
  meets filenames carrying spaces and brackets. On a **case-insensitive**
  filesystem `Ebook.svg.avif` and `ebook.svg.avif` are still one file, so a
  macOS dev box and a Linux server disagree about that pair. And run the
  migration *before* adding or removing a `sanitize_file_name` filter: it
  reproduces the legacy spelling with today's filter stack, so a derivative
  written under a different one is reported orphaned (safe, but re-encoded).

  `wp timber-kit migrate-image-cache` is registered whether or not the flag is
  on, so a plan can be read before deciding — but it refuses `--apply` while
  the flag is off, because the layout it would move files into is exactly what
  a flag-off site does not read.

  It also skips sources the resizer could
  never decode — an SVG or PDF sharing a stem with a real image used to make
  that image's derivative look contested. 30 of 329 ambiguous entries on the
  site measured. The set is the static format list widened by
  `timber_kit_resizer_allowed_types`, never narrowed by the live backend.

  Enabling it relocates every derivative, a source at the uploads root
  included, because the name now carries the source's own extension.
  `wp timber-kit migrate-image-cache` (dry-run by default) moves the existing
  cache into the new shape rather than re-encoding it. What it resolves:
  directory collisions and same-directory different-extension collisions. What it does not
  resolve: a flat legacy derivative whose old (extension-less) name maps to more
  than one distinct source path is reported as ambiguous and left unmigrated —
  recovering which source it came from is exactly what the flat layout
  destroyed — and is re-encoded correctly on first view instead. A root upload
  (no year/month directory) still needs migrating, because its target name now
  carries the source's own extension too (`hero.avif` becomes `hero.png.avif`);
  only a root upload whose source filename has no extension of its own
  produces a byte-identical path, and needs no migration.

  With the flag on, `cleanup_cached_images()` addresses derivatives by path
  instead of matching basenames across the tree, so deleting an attachment can
  no longer reach another upload's images — including one differing only by
  extension in the same directory.

  Decision and alternatives: `docs/adr/0008-resizer-source-path-cache-key.md`.

### Documentation

- README — `Deriving a value from a post body`. `$post->content()` runs
  `the_content`, which carries `do_blocks()` at priority 9, so deriving a cheap
  value from it renders the whole article. Measured on a nine-teaser listing:
  469-644 ms of an 897 ms page, 306 kB of HTML built and discarded to keep nine
  integers; the raw `post_content` cost 0.8 ms for all nine.

  Documented because two mechanisms hide it. Timber memoizes `content()` into
  `___content`, so the repeated call a reader looks for is free and the real
  cost is the first call, once per row. And the time lands under
  `WP_Hook->apply_filters` in a profile, not under the code that asked.

  The section also records that the rendered body is not automatically the more
  correct input for a text measure: `the_content` rewrites `e-mail` to use a
  non-breaking hyphen, which splits hyphenated words for a counter that admits
  only the ASCII one.

### Fixed

- `wp timber-kit migrate-image-cache --apply` could silently overwrite a
  derivative: it checked the target didn't exist, then `rename()`d into it, and
  a target created in the gap between those two steps — a second invocation, a
  file dropped by hand — was replaced without warning by POSIX `rename()`. It
  now moves via `link()` then `unlink()`: `link()` fails atomically when the
  target exists, so a race there is reported as a failed move with both files
  left untouched, never a silent overwrite.

- `wp timber-kit migrate-image-cache --apply` reported success even when some
  moves failed — `WP_CLI::success()` ran unconditionally, before the loop that
  warns about failures, so a script harness reading only the exit code saw 0 on
  a run that left files unmoved. It now warns about every failure first, then
  exits non-zero via `WP_CLI::error()` when any move failed, and calls
  `WP_CLI::success()` only when none did.

## [1.45.0] - 2026-08-27

### Added

- `StarterBase::$acfml_skip_frontend_field_translation` — **on by default**.
  Skips ACFML's translation of ACF field **definitions** (labels, instructions,
  placeholders, prepend/append, choices, message) on plain front-end views.

  `ACFML\Strings\FieldHooks` implements `IWPML_Frontend_Action`, so it registers
  on the front end with no `is_admin()` guard and hooks `acf/load_field`. Every
  field then reaches an unmemoized linear scan over a static array, run through
  WPML's functional library with a closure allocated per element. On a page view
  none of those strings is rendered.

  Measured on a site with 117 field groups and 972 top-level fields: loading
  them costs 1.09 s with the translation and 0.29 s without. A PHP-FPM slowlog
  over 3973 slow requests put 71 % of deepest-frame samples inside `wpml/fp` and
  `wpml/collect`. Only the field level is expensive — the group level measured
  1.04 s against 1.11 s.

  **On by default**, because two shapes make it wrong and only one of them is
  invisible. A theme calling `acf_form()` puts labels, instructions and
  placeholders in front of a visitor — and that shape **detects itself**:
  `acf_form_head()` reaches `ACF_Assets::add_actions()`, which records itself,
  so the guard steps aside on any front-end request that has set a form up. It
  is read with `acf_raw_setting()` and never with `acf_has_done()`, which writes
  the flag it reads and would make ACF skip registering the form's own assets.

  A template printing a `select`/`radio`/`checkbox` choice *label* rather than
  its value is not detectable from here. That is what the property is for. The
  failure if a site needs it and does not set it is one label rendered in the
  source language — quiet, and worth checking rather than assuming when moving
  a large existing site onto this version.

  Four contexts keep the translation, and naming all four is load-bearing:
  admin, AJAX, REST and WP-CLI. Gutenberg loads field groups over REST and ACF
  talks to admin-ajax from inside it, so an `is_admin()`-only guard switches the
  translation off in the editor — where the labels are the entire point.

  Retiring it is a one-line default flip once ACFML memoizes its lookup. Not
  fixed in acfml 3.0-b.1: every file on the hot path is byte-identical to 2.2.4,
  and so is the bundled `wpml/fp`.

### Changed

- `StarterBase::$disable_404_permalink_guess` — **on by default, which reverses
  WordPress core.** `redirect_guess_404_permalink()` matches the requested slug
  as a *prefix* — `post_name LIKE 'about%'` — and redirects to whatever comes
  back first.

  A reader following a dead link is told the page moved and then shown
  something else. That is worse than being told it is gone: a 404 is a fact, a
  wrong 301 is an answer.

  The query has a leading value and a trailing wildcard, so it cannot use the
  `post_name` index, and it runs on every 404 that carries a name. That makes it
  a scan any visitor can ask for as often as they like.

  **Genuine canonical redirects are untouched.** The guess is the last thing
  `redirect_canonical()` tries, after trailing-slash, `?p=ID`-to-slug and
  category-base have each had their turn — those correct a request that names
  the right post, and they keep working.

  Set `false` to restore core on a site that renames slugs without leaving
  redirects behind and relies on the guess to catch the fallout.

## [1.44.0] - 2026-08-27

### Added

- `CacheSignature` — the shared part of every cross-request cache key: site,
  language, the current user's roles, and a content version from
  `wp_cache_get_last_changed()` over `posts` and `terms`. WordPress bumps those
  counters itself, so a saved post changes the key rather than requiring a hook
  to notice it.

  **Nothing is memoized.** Three of the four inputs can move inside one request
  — `switch_to_blog()`, a user switch, a save in a long-running process — and a
  memo would key the second site's menu under the first site's name, silently.
  Two independent reviews found that hole from different directions, which is
  what the memo cost against what it saved.

- `MenuFieldsCache` — the page-independent half of a formatted menu, across
  requests. The ACF fields on each item and on the menu itself are the same on
  every URL and are stored; `is_active` and `in_active_trail` are not, and the
  walk recomputes them every request. That split keeps this to one entry per
  menu instead of one per page, and keeps the highlighted item right by
  construction rather than by a key that remembers to carry the URL.

  Measured against a real Redis object cache on the sloneek front page, 90
  items across five menus: **402 ms to 344-350 ms**, over two back-to-back
  runs, with `/blog/` going 907 ms to 836-857 ms. Rendered HTML is
  byte-identical once non-deterministic ids are normalized, with a valid
  control pair either side.

  An earlier draft of this entry quoted 61-104 ms of removed *work* instead,
  because the measurement host had no persistent object cache and could not
  produce a hit. It has one now, and the end-to-end number is the smaller
  claim: the walk still rebuilds `is_active` and `in_active_trail` on a hit,
  which is the point of the split.

- `Seo\Canonical` — a self-referencing canonical on paginated routes, for
  whichever of Yoast or All in One SEO is running. A listing rendered by a
  block on an ordinary page is singular as far as an SEO plugin is concerned,
  so it resolves the canonical to `get_permalink()` and every page claims to
  be page one. Measured on one site: `/blog/page/2/` through `/blog/page/10/`
  all pointed at `/blog/`, as did the same routes on two further listings.
  Behind `$seo_canonical_pagination`, default `true` — see Changed below.
  Reads the site's own `$wp_rewrite->pagination_base` rather than assuming
  `page`, and leaves a manual canonical alone whenever it points somewhere
  other than the current request.

### It stores only what it can prove is storable

Formatting a field is not always a function of the stored value.
`fieldFormatter()` expands shortcodes and hands every field to a
`field_formatter_{$type}` filter, and either can read the global post, the
current query or the current user. Storing that output would freeze one page's
rendered shortcode onto every other page — and it serializes perfectly, so no
type check would catch it.

**The proof runs before the work, not after it.** An earlier draft watched the
render instead and asked whether formatting had changed anything. That is not a
proof of purity, and the counterexample is ordinary: an unregistered `[foo]`
comes back byte-identical, reads as static, and the literal `[foo]` is stored.
The day a plugin registers that shortcode, every page serves the frozen source
text instead of its output — with nothing to log and nothing to notice.

So the three surfaces are decided from what is stored:

- **Shortcodes.** `do_shortcode()` needs an opening bracket to do anything, so a
  menu item whose every stored meta string has none formats to a function of
  what it stores. The test reads raw meta, which `wp_get_nav_menu_items()` has
  already primed, so it costs a memory read. It is deliberately blunt: a bracket
  in a plain-text field is not a shortcode and the menu is refused anyway. A
  false refusal costs one uncached menu; a false accept is wrong on every page.
- **Formatter filters.** No static proof of a callback's purity is available, so
  one registered `field_formatter_*` callback refuses every menu. That is the
  default rather than the verdict — it goes through
  `timber_kit_cache_menu_fields` with everything else, so a project that knows
  its own formatter is pure can say so.
- **Rendered forms.** The `post_object` branch that renders Contact Form 7 or
  WPForms is dynamic whatever the stored value is: the markup carries a nonce.
  No inspection of stored data predicts it, so this one surface stays counted
  during the build.

**Storability** is unchanged and still rejects objects, resources and closures;
an object may serialize and return carrying state that was true when it was
stored. One unstorable slot condemns the whole menu rather than storing a
payload with a hole in it, which would be replayed as complete.

Measured on the sloneek front page against a real Redis object cache: 402 ms
before, 344-350 ms after, over two back-to-back runs — **~53 ms, 13 % of the
request**. `/blog/` goes 907 ms to 836-857 ms. Rendered HTML is byte-identical
once non-deterministic ids are normalized, with a valid control pair either
side.

### Three things the value check cannot see, and what happens instead

The shortcode check reads the value ACF produced, which closes the surface it
can see. Three others are closed differently, and each was found by review
rather than by design:

- **A bracket is not a shortcode.** The check asks core's own question instead
  of approximating it: `do_shortcode()` returns its input untouched unless a
  **registered** tag appears in it, so the same early exit decides this — same
  order, same regex, cited at the call site. The registered tag set rides in the
  key, because "does this hold a shortcode" is a property of the string *and*
  the registry: answer it without the second and the literal `[foo]` is stored
  while `foo` is unregistered, then served forever after a plugin registers it.
  The earlier check refused any value holding `[`, so a menu label reading
  "Ceník [2026]" was enough to cost a site its cache.

- **Field definitions change without touching content.** Groups load from theme
  JSON, so a deploy editing a `default_value` moves neither last-changed
  counter. The key now carries a hash of the `modified` stamps of the groups
  the menu reads — exact in both directions, and free, because the memo
  released in 1.43.0 has already fetched them.
- **`acf/load_value` runs before the value exists.** A callback there reading
  the current user leaves nothing behind to detect. Callbacks are judged by
  where they are defined, not by presence: ACF's own plumbing is the mechanism
  that makes `acf/load_value/type=…` fire at all, and ACFML sits there on every
  WPML site, so refusing on presence would switch the cache off exactly where
  it was measured. `timber_kit_trusted_value_load_roots` lets a project vouch
  for its own. The variation tags are scanned too — the reference site has
  fourteen live and none named `acf/load_value`.
- **Nobody could tell why a menu was not cached.** The reason was computed and
  discarded. `Helpers::menuCacheDecisions()` now returns it per menu, and
  `timber_kit_cache_menu_fields` receives it as a third argument, so a project
  can answer the specific objection rather than the verdict.

### An entry can be deleted on demand

`Helpers::flushStoredMenuFields()` empties the group. Ordinary staleness needs
no flush — the key carries a content version — but an entry believed wrong had
no lever short of `wp_cache_flush()`, which empties every group and, on shared
infrastructure, every site. A backend without `flush_group` support returns
false rather than looking successful.

### Lifetime and re-entrancy

`wp_cache_set()` is given a lifetime (`timber_kit_menu_fields_ttl`, 12 h). The
key already carries a content version, so an entry goes unreachable rather than
stale; the lifetime bounds **accumulation**, because every content change
orphans the previous generation and nothing deletes it.

The walk is depth-counted and closed from a `finally`. An exception mid-walk
stores nothing and leaves no state resident, and a re-entrant call for the same
menu no longer discards what the outer walk recorded.

Requires a persistent object cache; without one the path is skipped rather than
paying for a read and a write that always miss.
`timber_kit_cache_menu_fields` turns it off. `Helpers::flushMenuFields()` resets
the in-flight assembly state for long-running processes and tests; stored
entries need no flushing.

### Fixed

- `Seo\Canonical::filter()` was a silent no-op on every WPML + Yoast install.
  WPML's Yoast glue (`wp-seo-multilingual`) registers its own
  `wpseo_canonical` callback at the same filter priority and, on a tie, runs
  first — handing this method a whole-string URL-encoded canonical
  (`https%3A%2F%2F...`) instead of a real URL. `parse_url()` found no host in
  that, so the current-request comparison always failed and every paginated
  canonical passed through untouched, on every one of the five languages
  tested. Now decodes once when the raw value has no host, before comparing
  or appending the pagination segment; a value that still has no host after
  one decode is treated as unusable, same as before.

### Changed

- `$seo_canonical_pagination` defaults `true`, not `false` — an approved
  exception to this package's default-off rule for new behaviour (see
  `AGENTS.md` § Feature flags & breaking changes). Safe on: the filter is
  idempotent and a no-op on a site whose listings are real post-type
  archives, since re-deriving the canonical from itself reproduces the
  identical string.

## [1.43.0] - 2026-08-27

### Added

- `Resizer::flushBackendFormats()` and `Helpers::flushFieldGroups()` drop the
  two in-process memos below. A web request never needs either; WP-CLI
  commands, persistent workers and tests do, because a static outlives the unit
  of work that filled it.
- `timber_kit_share_nav_menu_item_field_groups` — override the automatic
  verdict described below, in either direction. Nothing to set for it to work.

### Changed

- `Helpers::formatLink()` resolves each link URL once per blog and language
  instead of once per call site. The resolution runs `url_to_postid()`, which
  WPML filters through `SitePress::url_to_postid` and `AbsoluteLinks` into a
  `get_page_by_path()` query — and a miss costs a second lookup, because the
  slug fallback calls `url_to_postid()` again.

  Measured end to end on a five-language front page, by patching the site and
  re-profiling rather than by extrapolating:

| | before | after |
  | --- | ---: | ---: |
  | `url_to_postid` calls | 310 | 47 |
  | time in the filter chain | 134.1 ms | 96.7 ms |
Behaviour is unchanged for every caller. `get_permalink()` returning `false`
  is now treated as an unresolved URL instead of being concatenated onto.
- `acf_get_fields()` is memoized per field group for the request. ACF caches
  nothing here either, and the answer is the same for every screen a group
  matches — so `getFieldObjectsByScreen()` asked it **348 times for 21 distinct
  answers** on the sloneek front page, once per group per screen.

  Measured directly on the work removed: 26-38 ms falls to 5-8 ms. End to end
  the page moved 16-34 ms across two rounds, which is the same saving seen
  through a noisier instrument. Rendered HTML is byte-identical, checked
  against a control pair of runs of the unchanged code.

  Field definitions are configuration, not content: they come from the theme's
  JSON, they do not depend on the page being rendered, and nothing a visitor
  does changes them. **So this needs no invalidation beyond the request it
  lives in** — unlike a value, which does. The key carries the blog id and the
  language because groups are registered per site and ACFML translates a
  field's label, instructions and choices; a group with neither a key nor an id
  has no identity to memoize on and is asked every time rather than sharing an
  entry with the next anonymous group.

  `Helpers::flushFieldGroups()` drops it alongside the screen memo.

- Two capability probes that ran once per object now run once per request.
  Both had a memo already; both stored it on the instance the caller throws
  away, so it never answered anything.

  `Resizer::probeBackendFormats()` built a `new Imagick()` and asked it for the
  format list. One `|resizer` call builds one Resizer, so a page that resizes
  320 images probed 320 times — for a list that is a property of the
  ImageMagick build and cannot change while the process runs. The memo moves to
  a static, keyed by concrete class so a subclass that stubs the probe cannot
  answer for the base class.

  `Helpers::getFieldObjectsByScreen()` called `acf_get_field_groups($screen)`
  once per screen. ACF caches nothing here: every call walks each registered
  field group and evaluates its location rules, measured at 8-10 ms against 96
  groups whether or not the screen repeats. `formatFields()` asks once per nav
  menu item, so a 90-item menu paid for 90 answers. Answers are now memoized
  per screen.

  Measured on the sloneek front page by patching the site and re-measuring, not
  by scaling the profile. Fastest of twelve warm requests, **with no
  configuration of any kind**:

| | Imagick probes | `acf_get_field_groups()` | page |
  | --- | ---: | ---: | ---: |
  | before | 320 | 109 | 671 ms |
  | after | 1 | 11 | 561 ms |

  **110 ms, 16 %**, reproduced across three rounds at 101-112 ms. The saving
  scales with images and menu items, not with the page. Rendered HTML is
  byte-identical once the random `uniqueId()` values are normalized, checked
  against a control pair of runs of the unchanged code because the page is not
  deterministic without one.

### How the nav-menu sharing stays correct

Every item of one menu shares a field-group answer, which is where most of the
saving comes from. That is safe while ACF's own location types are the only
things that see the screen: `ACF_Location_Nav_Menu_Item::match()` reads
`nav_menu_item` only to confirm the key is set, then matches on `nav_menu`.

It is not safe in general. `acf_register_location_type()` is public API, ACF
hands the whole screen to every registered type, and a matcher that answers per
item is a legitimate thing to write — a "show this group on this one menu item"
rule for a mega-menu is the obvious case. Sharing would then serve the first
item's groups to every item, with no error and no log.

So the kit does not guess and does not ask. Before sharing, it checks that
**every registered location type is one ACF ships**, by resolving each class to
its file and requiring it inside `ACF_PATH`. A site that registers its own gets
the per-item lookups back automatically, with nothing to configure and no
notice to read. Anything unverifiable — a missing `ACF_PATH`, an empty
registry, a class with no file — counts as unsafe.

The one thing the check cannot see is a callback on `acf/location/rule_match`
or `acf/location/match_rule`, which also receives the screen. Writing
menu-item-specific logic there instead of registering a location type is
contrived, and the one common callback — ACFML's — reads `post_id`, `lang` and
`page_parent`. A site that does it anyway sets
`timber_kit_share_nav_menu_item_field_groups` to `false`.

### What the memo does not cover

The memo freezes the first answer for a screen until something flushes it.
`acf_get_field_groups()` is not a pure function of the screen: a group
registered late through `acf_add_local_field_group()`, an `acf/load_field_groups`
callback, or a location-match filter reading mutable state can all change the
answer within one process. `StarterBase` flushes on `acf/update_field_group`,
`acf/delete_field_group`, `acf/trash_field_group` and `acf/untrash_field_group`
— ACF fires all four dynamically as `acf/{$verb}_{$hook_name}`, which is why a
literal search for them finds nothing. Anything else that changes groups
mid-process must call `Helpers::flushFieldGroups()` itself.

A screen `wp_json_encode()` cannot encode is never memoized, because casting
`false` to a string would collapse every such screen onto one key.

### Fixed

- `StarterBase::cleanup_cached_images()` deleted resizer derivatives that other
  attachments were still using. The cache under `wp-content/cache/image` is
  keyed by file, but one file routinely carries several attachment rows: WPML
  writes one per language, and a duplicate upload can be pointed at a path that
  already exists. Deleting any one of those rows wiped the shared derivatives,
  and the site then regenerated them — or, where the encoder was broken, served
  a damaged image.

  Measured on a five-language site: 5542 files were shared by 25981 attachment
  rows, so roughly four fifths of the media library could take a live image
  down with it. The homepage hero lost its derivatives while five attachment
  rows and the rendered page still referenced them.

  The delete now runs only when no other attachment points at the same
  `_wp_attached_file`. It fails closed: where that question cannot be answered
  the files are kept, because a stale derivative is overwritten by the next
  resize while one deleted in error vanishes from a page still serving it.
  "Cannot be answered" covers a missing `$wpdb`, an empty `_wp_attached_file`
  (a filter supplied the path, so siblings have no key to match on), and a
  failed query — `get_var()` reports an error by returning null, which casts to
  the same zero a genuine "no siblings" answer gives, so the null and
  `last_error` are both checked rather than read as a count.

  Not fixed here, and tracked separately: two different files that share a
  basename across upload-year folders still collide in the flat cache
  namespace, so deleting one can remove the other's derivative. That needs a
  cache-naming change, not a guard.

## [1.42.0] - 2026-08-26

  310 calls covered **33 distinct URLs** — the same menu and options-page links
  formatted once per place they appear. The 47 remaining are those 33 plus a
  slug-fallback second lookup for the 14 that resolve to nothing.

The saving is **~37 ms of a 3.1 s render**, about 1.2 %. An earlier draft of
  this entry claimed ~122 ms by scaling the per-call cost; measurement showed
  the eliminated calls were the cheap ones, because WordPress and WPML already
  cache parts of the path internally. The expensive work is the distinct
  resolutions, which remain.

  The cache key carries the blog id and the current language. `url_to_postid()`,
  `get_permalink()` and `wpml_object_id` all answer for the current blog and the
  current language, so `switch_to_blog()` or a WPML language switch changes the
  correct answer for an unchanged URL.

  The cache is in-process. For a web request that equals request-scoped, because
  the process ends before a permalink can change. Under WP-CLI or a persistent
  worker it does not, so `StarterBase` flushes the memo on `clean_post_cache`,
  and `Helpers::flushTranslatedLinkUrls()` is public for long-running callers
  that do not boot StarterBase.
- `$breeze_warmup_tail` — keep warming the URLs the cap excluded, a batch at a
  time, in score order, pausing whenever Breeze is draining its own preload
  queue. Batch size is `$breeze_warmup_tail_batch` (default 100 per five-minute
  tick) and filterable via `timberkit_warmup_tail_batch`; the stored tail is
  capped by `timberkit_warmup_tail_max_urls` (default 5000). Off by default,
  requires `$breeze_warmup_priority`.

## [1.41.1] - 2026-08-26

### Fixed

- `Helpers::languageFromUrl()` (new in 1.41.0) read a per-language host before
  the path prefix, and under **directory** negotiation that host is the same
  for every language — so the match succeeded for whichever language came first
  in WPML's array and every URL resolved to it. Measured on a five-language
  site whose array starts with `cs`: an Italian URL came back Czech, and the
  curated warmup list it was written for warmed five copies of the Czech pages.
  A language host now counts only where the hosts actually tell the languages
  apart; where they do not, the path is the only evidence and is used alone.

  The 1.41.0 tests missed it because neither fixture had the real shape: the
  directory one omitted `url` entirely, so the host branch never ran, and the
  domain one gave each language a distinct host. Both fixtures made the defect
  unreachable.

## [1.41.0] - 2026-08-26

### Added

- `Helpers::languageFromUrl()` — the language a URL names, read from the URL
  itself rather than from the request. Covers both WPML negotiation shapes, a
  path prefix and a per-language host.
- `Helpers::withLanguage()` — run one callback with WPML switched to a given
  language and switch back in a `finally`, so a throw cannot leave the rest of
  the request in another language.
- `$acf_json_keep_on_delete` (opt-in, default off) stops ACF from deleting a
  Local JSON file when its field group, post type or taxonomy is deleted in
  wp-admin. The database record is still removed, so the group reverts to the
  committed file on the next load instead of disappearing. All six
  `ACF_Local_JSON` delete listeners are removed, not only the field-group pair,
  because `acf_json_save_paths()` routes post-type and taxonomy JSON into the
  theme as well. Without it, a delete in the admin destroys a versioned source
  file and the loss is silent: `get_field_objects()` skips the now-unresolvable
  `_<field>` references, `Helpers::formatFields()` omits the keys, and consumer
  code reads them as "off" while the page still returns 200.

### Fixed

- **A curated warmup entry naming a translated page warmed its default-language
  sibling instead.** Two things had to be wrong at once and both were.
  `urlToPostId()` passed `wpml_object_id` two arguments, which translates
  towards the *current* language — and the refresh runs from cron, which has no
  language, so that is always the site default. Measured on a live
  five-language site: `url_to_postid()` resolved `/it/glossario-di-termini/` to
  the Italian page correctly and the translation then replaced it with the
  English one, so the step meant to repair a mismatch was discarding a correct
  answer. `get_permalink()` then compounded it: asked for an Italian page's
  permalink under an English context it answers with the English URL, so fixing
  the ID alone was not enough.

  The failure was invisible. On a 25-entry curated list covering five
  languages, all 20 non-default entries collapsed onto their 5 default siblings
  and were deduplicated away. 22 of the 25 URLs still appeared in the warmup
  queue — supplied by the sitemap, not by the curated list — so the list looked
  honoured while contributing nothing.

## [1.40.0] - 2026-08-26

### Added

- `$breeze_warmup_urls` — a curated warmup list that lives in the theme instead
  of in Breeze's settings row. Merges into the existing `manual` signal at the
  weight it already carries; no new tier, no change to ordering or the cap.
  Entries may be relative paths or absolute URLs, and both are resolved rather
  than trusted: one naming a post or page comes back as `get_permalink()`, so a
  relative path is correct on every environment and, under domain-per-language,
  on that language's own host. An entry that resolves to nothing is dropped, and
  what `url_to_postid()` cannot see is verified with one `HEAD` during the cron
  refresh — never on the purge path. Filterable as
  `timberkit_warmup_curated_urls`, its cap as
  `timberkit_warmup_curated_max_entries`.
- `Helpers::isSiteUrl()` / `Helpers::siteHosts()` — whether a URL belongs to this
  site, matching host **and** port, and counting each WPML language's own host
  under domain-per-language negotiation.
- `Helpers::urlToPostId()` — URL to post ID with the WPML prefix fallback and
  `wpml_object_id` translation. `formatLink()` had this logic privately;
  `Breadcrumb` and the new warmup list needed the same, so it is one function now
  and both call sites use it.
- `Breeze\WarmupSitemap` recognises **Yoast SEO** and asks for
  `/sitemap_index.xml`. Providers are now a list checked in order — AIOSEO,
  Yoast, core — so a project gets the right sitemap from whichever plugin it
  runs, and the order is stated rather than implied. AIOSEO stays first, so a
  site that already had it resolves exactly the path it resolved before.
- A Site Health check, `warmup_sitemap_resolved`, registered only when
  `$breeze_warmup_sitemap` is on. The module degrades silently by design — an
  empty sitemap result is a normal return value and the refresh job swallows
  throwables by contract — which is right for the purge path and wrong for the
  administrator, who was left with a warmup that preloads nothing and says
  nothing. The check reports the one fact worth acting on: the feature is on
  and the list is empty. A store that has never been refreshed is reported as
  good, because a fresh install waits for its first purge through no fault of
  its own.
- `timberkit_warmup_sitemap_url` filter, receiving the resolved URL and the
  detected provider key. It is the escape hatch for a provider the list does
  not know yet and for a site serving its sitemap from a non-default path. A
  non-string return, or a URL on another host, is ignored in favour of the
  detected path.

### Changed

- The warmup refresh no longer returns early when the sitemap is empty or
  unreachable. Curated entries are added first, so a project that names its
  pages explicitly still gets them warmed in exactly the situation where the
  sitemap cannot help. On a site with no curated entries this changes nothing;
  on one with them, a refresh that used to no-op now does work.

### Fixed

- `Helpers::formatLink()` no longer concatenates a query string or fragment onto
  `get_permalink()`'s `false` return. An id that failed to resolve produced a URL
  like `?a=1`; the link is now left as stored.
- `Helpers::formatLink()` no longer replaces a valid link with an empty string.
  `get_permalink()` answers `false` for a trashed post or a stale WPML
  translation id, and the concatenations after it coerced that to `''` — so a
  working URL silently became `''` or a bare `?query`.
- `Helpers::extract_slug_from_url()` no longer fatals when `wpml_active_languages`
  answers with `null` while the plugin is active — `array_keys( null )` is a
  TypeError, and WPML returns null before it has finished booting.
- `Breadcrumb` now resolves language-prefixed URLs. It called `url_to_postid()`
  directly, which returns 0 for a valid `/cs/…` URL, so those global links were
  silently dropped from the trail.
- The WPML prefix fallback no longer lets a foreign URL borrow a local path.
  It compares paths, so `https://someone-else.test/about/` matched this site's
  own About page and was rewritten to a local permalink — in `formatLink()`,
  where the fallback has lived for years, and in `Breadcrumb`.
- The same-host guard compared the hostname and ignored the **port**, so a
  sitemap index entry — or a filter callback — pointing at
  `https://<own-host>:9200/` passed it and was fetched. An internal service
  bound to another port on the site's own host was reachable that way. Ports
  are now compared, normalised by scheme first so one origin written two ways
  still matches. Pre-existing; the sitemap-index path carried it before this
  branch added a second way to reach the guard.
- A Yoast site produced an **empty** warmup list, silently. Yoast redirects
  `/wp-sitemap.xml` to its own index with a 301 and every fetch sends
  `redirection => 0` (the SSRF guard, deliberately kept), so the core fallback
  did not degrade to a slower answer — it degraded to no answer at all. With
  `$breeze_warmup_sitemap` on, the refresh stored nothing and reported nothing,
  because an empty result is a normal return value and `runRefresh()` swallows
  throwables by contract. Measured on a live Yoast Premium site: 0 records from
  the requested path, 1113 from the one Yoast serves.
- Yoast is detected on its sitemap switch, not on its symbol alone. Yoast can
  be loaded with its XML sitemap turned off, and core then serves
  `/wp-sitemap.xml` again — detecting on the symbol would have sent exactly
  those sites to an address that 404s, breaking a configuration that worked
  before Yoast was recognised here.

## [1.39.0] - 2026-08-24

### Changed

- Everything that knows about the Breeze plugin now lives under
  `src/Breeze/` (namespace `Parisek\TimberKit\Breeze`), so a project that
  does not run Breeze can see in one directory what is dead weight. A test
  enforces the boundary: naming Breeze anywhere else under `src/` fails the
  build. `StarterBase` is the one exception — it keeps the opt-in flags,
  whose names are unchanged.
- `Parisek\TimberKit\BreezeWarmupSitemap` is now
  `Parisek\TimberKit\Breeze\WarmupSitemap`. The old name keeps resolving
  through a class alias, so no consumer breaks on upgrade.

### Added

- `$breeze_warmup_priority` — order the Breeze warmup list by importance
  (per-language homepages, Breeze's own manual list, menu membership, post
  type and `<lastmod>` freshness) instead of leaving it in sitemap order.
  Weights are declared in `$breeze_warmup_priority_weights` and filterable via
  `timberkit_warmup_priority_weights`. Off by default.
- Site Health check `preload_chain_healthy` — reports a Breeze preload chain
  that has stopped making progress.

### Changed

- The warmup option row now stores the ordered list, the signals behind it, a
  weight fingerprint and a revision counter. A row written by an earlier
  version reads as stale and is refreshed; no migration is needed.
- `fetchSitemapUrls()` now deduplicates by canonical URL form rather than
  exact string, so two spellings of the same page (differing in trailing
  slash, scheme case, default port or fragment) collapse to one, first-seen
  spelling winning.

## [1.38.0] - 2026-08-20

### Added

- `StarterBase::$preload_headers` (default `true`) sends the page's preload hints as a `Link:` response header, and `$preconnect_origins` adds `rel=preconnect` origins to it. Core collects preload resources through `wp_preload_resources` but renders them in one place only — `<link rel="preload">` tags in `wp_head` — which the browser finds after the document it was waiting for. The header carries the identical list and arrives before the body. `send_preload_headers()` reads that same filter rather than keeping a second list, so a project that declares a font once gets both outputs and the two cannot drift apart; it appends rather than sets, because core sends its own `Link:` entries for the REST route and the shortlink. It is also the whole of an origin's part in HTTP 103 Early Hints: PHP cannot emit an informational response, so a 103 is always synthesised by an edge from `Link:` headers it saw on a previous 200 — meaning the header is worth sending whether or not any edge does that, and that the first visitor to a URL never benefits from the 103 itself. Hooked to `send_headers`, which fires before the query is run: nothing here can depend on the post being rendered, so a page's LCP image stays a `fetchpriority` attribute in the markup rather than moving into the header. Silent in the admin, on AJAX, on REST and on feeds, none of which render a document.
- `PreloadHeaders::format()` does that formatting with no hooks and no globals. It refuses a relative URL (it resolves against a document, and an edge replaying the header as a 103 has none yet), refuses an entry without `as` (a preload with no destination is usually fetched a second time by whoever needed it, which is slower than not preloading), adds `crossorigin` to every font whether or not the entry asked for it (a font is fetched in CORS mode regardless, so omitting it downloads the file twice), and drops an attribute carrying a quote or a newline rather than escaping it — every legitimate MIME type, media query and srcset contains neither. The assembled value is capped at 4 KB by dropping whole entries: proxies impose header limits the standard does not, and one that finds the block too large drops all of it, so losing the tail beats losing the head. `crossorigin` names its keyword rather than standing bare, because a valueless header parameter is not read as an empty attribute by every parser and one that reads it as absent gives the preload no-CORS mode -- the double download again, now invisible. A non-array entry is skipped the way core's own consumer skips it, and a non-scalar attribute value drops that attribute rather than the link. An entry carrying `imagesrcset` but no `href` is dropped: core accepts that shape for `as=image`, but a link header states its target between angle brackets and there is no header form of it.

## [1.37.1] - 2026-08-18

### Fixed

- **A module entry no longer carries `?ver=`**, so the browser stops
  instantiating it twice.

  1.37.0 gave the entry a content-hashed filename, which fixed the stale-bundle
  half of this problem: both references now name the same file. The identity
  half survived. `enqueueThemeScript()` still passed a version to
  `wp_enqueue_script_module()`, so the HTML asked for
  `script.<hash>.min.js?ver=<mtime>` while a Vite chunk imports the entry back
  out by its own relative path, `./script.<hash>.min.js`, with no query.

  A module's identity is its resolved URL. Two URLs are two modules: the file
  is fetched twice and its top-level code runs twice. Measured on a downstream
  site as two 46 kB requests from a single `<script type="module">` tag, at
  1300 ms and 1606 ms of a cold mobile load.

  The query bought nothing there anyway. The content hash already IS the cache
  key. So the version is now omitted only when the filename matches the Vite
  content-hash convention. The `script.js` fallback and an unhashed filename
  supplied by a manifest keep their cache buster. `null` is used rather than
  `false`, because `false` substitutes the WordPress version and would
  reintroduce the split.

  **No effect on the classic `defer` strategy**, which is not a module and
  cannot split. Its version is unchanged.

  The hash test looks for the hash itself, not for `.min`. Minifying is a
  separate Vite setting, so an unminified build still emits
  `script.<hash>.js` — requiring `.min` there would hand it a version query
  and reinstate the split it just removed.

## [1.37.0] - 2026-08-17

### Fixed

- **The theme JS entry now resolves through the Vite manifest**, so a build that
  hashes its entry stops serving a stale bundle from cache.

  `enqueueThemeScript()` addressed the bundle by a fixed path, so the entry
  could not carry a content hash and cache-busting came from `?ver=<mtime>`
  instead. That covers the reference in the HTML — not the one the bundler
  emits **inside a lazy chunk**. A module reachable from the entry graph and
  from a chunk gets hoisted into the entry, and the chunk imports it back out
  as `./script.js`: no hash, no query. The browser then holds two cache entries
  for one file, and the bare one is pinned for as long as `Cache-Control` says.

  Measured downstream: 5 of 52 chunks imported the entry, `max-age` was
  31536000, and a form silently stopped rendering with `The requested module
  './script.js' does not provide an export named 'n'`. Minified export names are
  positions in a table, not identities — adding one unrelated shared module
  reassigned `n` to a different function, so a stale entry can also answer with
  the **wrong binding and no error at all**.

  `themeScriptFile()` reads `static/dist/js/.vite/manifest.json` and looks up
  `src/js/script.js`, the Vite input path — the same key `parisek/styleguide`
  >= 1.16 and tailwind-base's `sync-styleguide` use. It requires a bare
  filename, a `.js` suffix, and presence on disk; the key itself passes through
  the `timber_kit_theme_script_manifest_key` filter.

  **Backwards compatible by construction.** A theme with no manifest keeps the
  unhashed `script.js` and nothing changes, so this is a no-op until a build
  emits one.

  If you override `enqueueThemeScript()`, call `themeScriptFile()` for the
  filename — an override keeping the old literal still works and silently gives
  up the protection.

## [1.36.0] - 2026-08-17

### Changed

- **`gutenberg-editor.css` no longer reaches the classic (TinyMCE) editor** — new `mce_css` filter, new `StarterBase::$mce_exclude_editor_styles` flag, **default on**. `add_editor_style()` registers a stylesheet for both editors, and the file is written for one: its rules are scoped to `.editor-styles-wrapper`, a class Gutenberg's body carries and TinyMCE's body does not.

  The damage is visible, not theoretical. What does reach TinyMCE is the Tailwind Preflight, which resets `a` to `color: inherit; text-decoration: inherit` and `ol`/`ul` to `list-style: none` — so every ACF `wysiwyg` field renders a link as plain body text and a bulleted list with no bullets. Found on a consent sentence whose stored value carried a correct `<a href>` in all five languages and read as unlinked prose to the editor writing it. **The underline that normally appears there comes from the browser's UA stylesheet, not from core CSS** — `wp-content.css` carries no `a` rule at all, so a reader looking for the rule we override will not find one; Preflight simply loads last and wins.

  **On by default, deliberately against the letter of `AGENTS.md` § Feature flags** — an owner decision, recorded here rather than left to be re-litigated. The rule guards against surprising a consumer, and no consumer wants a text editor that strips a link's underline and a list's bullets; shipping the fix opt-in would have spread the defect instead of ending it. `$restrict_allowed_blocks` is the standing precedent — default on, changes the editor more than this does, and keeps its flag as the escape hatch rather than the switch-on.

  **One upgrade check, once.** A theme may style the classic editor from inside that same file — `body#tinymce` / `body.mce-content-body` blocks are the usual shape — and excluding the file switches those rules off with nothing to warn about, because both states render. Grep `static/src/css/gutenberg-editor.css` for `mce-content-body`; on a match, either drop the block (the native editor now does that job) or set `$mce_exclude_editor_styles = false`. The README carries the same note.

  **This makes the release a minor, not a patch.** A changed default is not a bug fix, whatever the size of the diff.

  Matching is on the file name, not a substring of the URL: `/css/my-gutenberg-editor.css` and `/css/a.css?source=gutenberg-editor.css` are left alone. The filter is also a no-op for a theme with `$gutenberg_editor_styles = false`, which never registered the stylesheet.

  One claim from this change's first draft is retracted here rather than quietly dropped: **"nothing is lost, because nothing in it applied" was false.** A theme's `settings.css` imports reach the iframe too, so a compiled file also carries `:root` custom properties, base-layer element rules (`button { cursor: pointer }`, `html { overflow-anchor: none }`) and class-scoped block styles (`.wp-block-image`, `.wp-block-separator`). None of it styles the text a `wysiwyg` field holds, which is why the flag is safe — but the blanket claim was measurably wrong, and a project whose imports differ should read its own compiled output.

## [1.35.0] - 2026-08-17

### Added

- **`Parisek\TimberKit\GtmContainer` + `StarterBase::$gtm_containers` + the `gtm_container()` Twig function** — load Google Tag Manager from the kit, configured in code, instead of through the GTM4WP plugin. Off by default: with no `$gtm_containers`, `gtm_container()` prints nothing and `gtm_container_noscript()` delegates to the plugin, so upgrading changes no site's markup.

  The reason it exists is a measurement, not a preference. On a site without WooCommerce, GTM4WP's entire frontend output is the loader snippet, a `noscript` iframe and an empty data layer — `dataLayer_content` was literally `[]` on the production site this was measured on, with all ~40 data-layer options off. That became a problem when a tagging vendor asked for the container ID to be dropped from the loader URL, which a server-side container addressed by its own random path does not need: GTM4WP 1.22 hardcodes `?id='+i`, offers no filter over it, and rejects a custom path containing `?` or `=` by silently falling back to `gtm.js`. The setting exists in GTM4WP 2.0, which currently ships only as a beta its author marks as not for production.

  **A stated `path` means the ID leaves the URL** — one path selects one container, so it is not a second setting. The query string then starts at `?l=` rather than continuing with `&l=`; both shapes are asserted as whole-output comparisons against Google's published snippet, which is what the kit emits — line for line, comments included, with no vendor attributes and no generator marks, so the page source is indistinguishable from a hand-pasted installation and the id-less URL is the only difference to find.

  **Containers are keyed by language** with `default` as the fallback, and a language entry states only what differs — normally the ID alone, since the tagging endpoint is shared. Keys are WPML language codes as that site defines them (editable per site, so `de-at` and `deu` are as legitimate as `de`); matching ignores case and treats `_` and `-` alike. A regional variant resolves to its base language before the site default — `de-at` uses the German container until Austria states its own — so an Austrian visitor is not silently filed under the site's main language. An unknown language falls back to `default` rather than failing; a language **written out and left blank** (`'de' => ''`) is switched off instead, which is the only way to say "do not measure here" in a model where everything else inherits.

  **`TIMBERKIT_GTM_ENABLED` gates the environment**, and without it measurement runs on production only. Deliberately not `WP_DEBUG`: that flag says how errors are reported, and quietening a log must not switch measurement off as a side effect. This also replaces the `DEACTIVATE_PLUGINS` workaround projects use to keep the plugin out of local development.

  Configuration present *and* the plugin still printing its own container is the one state that double-counts every visit. The loader deliberately never inspects the plugin — a wrong guess about a schema this kit does not own would silently stop measurement — so the state is reported by a new **`gtm_container_not_duplicated`** Site Health check (`$site_health`) instead, which reads the plugin's placement numbering and its `GTM4WP_HARDCODED_GTM_ID`. The **`gtm_container_noscript()`** Twig function prints the `noscript` iframe for the `<body>` position, but only where it can be honest: `ns.html` takes the container ID as a query parameter and has no ID-less form, so it prints by default for a container without a custom path and stays silent for one with it, overridable per container with `'noscript' => true|false`. GTM environments (`gtm_auth` / `gtm_preview`) are the one capability deliberately not carried over — a tagging server has no notion of them. See [ADR 0005](docs/adr/0005-first-party-gtm-container.md).

### Deprecated

- **`StarterBase::twig_gtm4wp_the_gtm_tag()` / the `gtm4wp_the_gtm_tag()` Twig function** — replace it with **both** new calls: `gtm_container()` in `<head>` and `gtm_container_noscript()` after `<body>`. The old function emits the plugin's `noscript` iframe and nothing else (the plugin injects its own script through `wp_head`), so `gtm_container_noscript()` is the one that stands in its place — and it delegates straight back to it while the project has no `$gtm_containers`, which makes the swap safe before migrating and final afterwards. The old function keeps working.

## [1.34.0] - 2026-08-14

### Added

- **`Parisek\TimberKit\SvgDimensions` + `wp timber-kit svg-dimensions` + `StarterBase::$svg_dimensions`** — give SVG attachments the intrinsic `width`/`height` WordPress cannot measure for them, so an `<img>` reserves its box instead of shifting the layout. `getimagesize()` cannot parse SVG, so core stores no dimensions at all; the `svg-support` plugin fills part of the gap but its reader takes only the `width`/`height` attributes on the root element, so a `viewBox`-only export — the current Figma and Illustrator default — stores `intval( '' )`, i.e. `0`. Measured on one production library: 1519 of 3520 SVGs unsized, and the share **growing** by upload year (2022: 555 of 1673; 2025: 353 of 458) as export tooling moves to `viewBox`-only. All 1519 resolve, in 1.4 s.

  **The read path is the base behaviour, not the flag.** `Helpers::formatImageFrom()` and the Timber-object branch resolve a missing axis from the file, so a template gets dimensions whether or not anyone ran the sweep or flipped the upload flag. It runs for every image on a page, so the scope is asserted rather than argued: `SvgDimensions::resolveSvg()` returns on its first comparison for anything that is not an SVG missing an axis — 0.095 us, nothing opened, 0.014 ms across a 150-image page — and the tests pin it by asserting `get_attached_file` is never reached for a raster image. An SVG that does need reading costs 0.086 ms once and is memoised per request, refusals included, so a marquee repeating 30 logos across 90 `<img>` elements opens each file once. Instrumented on a real page with 152 SVG `<img>` elements: 399 calls, 271 immediate returns, 128 resolutions, ~11 ms per uncached render and nothing on a cached hit. Running the sweep removes that 11 ms entirely, which is the honest relationship between the two — the read path makes a template correct everywhere, the sweep makes it free. Stored metadata still matters and the two writers still exist, because the media library, `wp_get_attachment_image_src()` and srcset read it and never come through `Helpers`. Resolution is skipped entirely when `get_attached_file()` is absent, which is how `Helpers` runs under `parisek/styleguide` with no CMS behind it.

  **Refusing is a correct answer.** Every ambiguity returns null rather than a guess: a wrong number is written to the database, survives the package version, and is read back as authoritative by the next sweep without `--force`. So an undecodable encoding, a prolog that cannot be walked, a root tag past the 64 kB limit, a unit that cannot be converted, and a derived `1×1` (indistinguishable from core's bogus SVG 1px, which `Helpers` discards anyway) all resolve to "unreadable".

  **Reading.** The root start tag is found by walking the prolog — XML declarations and processing instructions, comments, and a DOCTYPE with its internal subset — not by searching for the first `<svg`. That search read a `<svg` quoted inside a processing instruction, an entity declaration or a CDATA section as the root and returned its numbers. A namespace-prefixed root is accepted only when the prefix resolves to the SVG namespace. Files are read incrementally and stop at the root tag, which also sidesteps libxml's 10 MB `AttValue` limit — three real uploads failed to parse whole because of an embedded base64 `<image>`, discarding a `width`/`height` pair that sat in the first hundred bytes. Entity references inside the tag are escaped to literal text, never resolved, so a hostile DOCTYPE cannot reach the parser.

  **Numbers.** The full SVG/CSS grammar: sign, decimal point, exponent, and every absolute unit (`px`, `pt`, `pc`, `in`, `cm`, `mm`, `Q`) converted to pixels — `width="72pt" height="25.4mm"` is square, not the 1:2 its `viewBox` might imply. Relative units (`em`, `%`) carry no intrinsic size and fall through. A single explicit axis is combined with the `viewBox` aspect ratio instead of being discarded. `viewBox` as a source of width and height is a deliberate **policy**, not a measurement — W3C defines it as a source of aspect ratio — recorded as such because for an image whose box comes from CSS the ratio is the whole point.

  **Coexistence.** Dimensions go in `_wp_attachment_metadata`'s own `width`/`height` keys — core's structure, the one `wp_get_attachment_image_src()` reads. Each axis is considered **separately** and a valid stored value is never replaced, so filling a missing height cannot disturb a width another plugin resolved. `0` and `1` count as absent. The upload filter hooks at priority 20, above the 10 `svg-support` uses, so it observes that result rather than racing it by load order. Metadata is read unfiltered and written back only when it actually changes; `wp_update_attachment_metadata()` returning false is confirmed against the database before it is called a failure, since it also returns false for an unchanged write.

  **CLI.** `--dry-run`, `--limit`, `--verbose`, and `--force`. A non-positive or non-numeric `--limit` is an error rather than silently meaning "all", and a run with any failed write exits non-zero instead of printing a warning and `Success:` together. `StarterBase::$svg_dimensions` (default **off**) governs only the upload filter; the command is registered unconditionally, because a sweep a human types is opt-in by being typed and the existing backlog needs fixing on projects that never flip the flag.

## [1.33.0] - 2026-08-14

### Added

- `StarterBase::$site_icon_tags` (default off) replaces WordPress's four legacy site-icon tags with the favicon set the theme ships. Core asks `get_site_icon_url()` for 32, 192, 180 and 270 px and a theme answering with one SVG gets that SVG four times — including as `apple-touch-icon`, which iOS cannot read — plus an `msapplication-TileImage` for a Windows 8 tile. The flag probes `static/images/touch/` for known filenames and writes a tag only for a file that exists, so both RealFaviconGenerator output generations (modern `favicon.svg` + `favicon-96x96.png`, and the 2017-era 16/32 set) are handled with nothing configured; PNG `sizes` come from the filename rather than from opening the file, and `theme-color` plus `apple-mobile-web-app-title` are read from the manifest's `theme_color` and `short_name`. An uploaded Site Icon now wins over the theme's files — the off-path overrides it silently, which is why the fix is a flag and not a correction in place. `safari-pinned-tab.svg` is knowingly skipped: its `mask-icon` tag needs a tint colour no file states, and a guessed one renders worse than no pinned-tab icon. Two precedence details are load-bearing, both found by an adversarial review before release: the upload wins only while it still *resolves*, so a `site_icon` option left pointing at a deleted attachment no longer suppresses the theme's set; and a manifest-only theme answers no `get_site_icon_url()` at all, because that function is public API other code reads expecting a real image (an SEO plugin's schema logo) and a `.webmanifest` would be a worse answer than none.

## [1.32.0] - 2026-08-12

### Fixed

- `Resizer` variants report the dimensions the file actually has, not the ones they asked for. `processVariant()` returned the requested width and height verbatim, and three of the encoder's branches do not produce them: a scale-only variant (`['1200', '', …]`, the most common tuple shape there is) left the other axis at `0`, a non-cropping style with both axes set let the last one win, and `smart-crop` skipped the crop entirely when the source was smaller than the target. A template writing `<img width height>` from those values emitted `height="0"` — the attribute pair that exists to prevent layout shift. The values are derived from the source dimensions already in the image array, so nothing extra is read; a requested axis is exact, while a derived one is an estimate, since Spatie's GD and Imagick drivers implement the step differently (a single step stays within a pixel); `Resizer::producedDimensions()` is public and `DevMediaProxy` uses it too, so a remote variant describes the same file the same way. A source of unknown size yields `0` for anything that would have to be derived from it, rather than a guess a consumer could not tell from a measurement.

### Added

- `SocialImage` — produces the one image variant a link-preview scraper can use: the documented 1200x630 card, in a format Facebook, LinkedIn and X actually read, never the original. `SocialImage::get( $image, $options )` returns the variant or `null`, accepting a result only once it is demonstrably the requested cut in a readable format; `SocialImage::spec()` exposes the same policy without touching an image. Filterable via `timber_kit_social_image_defaults` and `timber_kit_social_image_formats`, neither of which can move the defaults somewhere that defeats the guarantee: an unreadable format or an inexact crop style falls back to the package value rather than taking hold site-wide. It deliberately stops at the image rather than wiring an SEO plugin's hook, which needs a post type and a field name the package cannot know.
- `SocialImage::forPost()` resolves a post's preview image from a post-type → field map (`StarterBase::$social_image_fields`, filter `timber_kit_social_image_fields`), falling back to the featured image for an unmapped type. Candidates are tried until one yields a usable cut, so a value that resolves but cannot be encoded does not consume the chain. `timber_kit_social_image_post_fields` overrides the field reader for projects storing this outside ACF.
- `SocialImageBridge` hands that image to an SEO plugin's `og:image` and `twitter:image`, opt-in via `StarterBase::$social_image_bridge`: `true` detects the active plugin, a key from `SocialImageBridge::supported()` forces one, `false` wires nothing. It supplies only the image and only when there is one; otherwise the plugin's own resolution stands, and a post whose social image the editor chose by hand in the plugin's panel is skipped entirely.
- `Resizer` variants may be written as associative arrays — `['width' => …, 'height' => …, 'media' => …, 'image_style' | 'crop' => …, 'quality' => …, 'format' => …]` — alongside the positional tuples, and the two shapes mix in one call. Both the `|resizer` Twig filter and `Resizer::resizer()` accept either.
- `format` per variant, reachable only through the associative shape. The output format used to be request-wide, read once in the constructor from `timber_kit_resizer_target_format`, so a caller needing a different encoding had to add that filter immediately before constructing the instance and remove it straight after. Consumers that are not browsers need this: link-preview scrapers read JPEG, PNG, GIF and WebP but not the AVIF written by default, so an `og:image` routed through the resizer produced a preview card with no image at all. An unrecognised format falls back to the request-wide one rather than throwing.

- `StarterBase::$resizer_quality_in_cache_key` / `timber_kit_resizer_quality_in_cache_key` (default `false`) puts a variant's quality in its cache key. Quality is absent from the key today, so re-cutting the same dimensions at a different quality serves the previously generated file and the setting appears to do nothing. Opt-in rather than on by default: switching it on relocates every non-default-quality variant, orphaning the old files and changing public URLs. Once on, quality enters the directory segment only when it differs from the package default (`1200x630-center-q82`), so paths at default quality never move.

- **`outage-screen` now covers the fatal-error state.** `install` writes a third
  drop-in, `wp-content/php-error.php`, which `WP_Fatal_Error_Handler` loads in
  place of core's "There has been a critical error on this website". It serves
  the same prerendered screen as its two siblings — the state a visitor sees is
  different, what they need from it is not: a way to reach an application that
  is still running.

  It sends **`500` and no `Retry-After`**, where the other two send `503` and
  `Retry-After: 600`. `503` means a planned, bounded outage and monitoring reads
  it that way, some of it suppressing alerts on a `503` carrying `Retry-After`.
  A crash is neither planned nor bounded, and must not look routine.

  **The recovery-mode e-mail is unaffected.** `php-error.php` replaces the error
  *template*; core sends the mail in `handle()` before reaching the template.
  The drop-in that could cost an administrator that way back in is
  `fatal-error-handler.php`, which this package does not touch.

### Changed

- **`OutageScreen::DROP_INS` maps to a contract, not a string.** Each entry is
  now `array{covers, status, retry, context}`; it was the prose description
  alone. Consumers reading the old shape need updating — inside this package
  only `outage-screen status` did. `OutageScreen::source()` takes the drop-in
  filename as a third argument, defaulting to `maintenance.php`, and throws on
  a name it does not generate.

  This exists because the three files are no longer byte-identical. `install()`
  and `status()` each computed one source above their loop, which was correct
  while they were; both now compute per file. Hoisting either back out writes —
  or reports — one drop-in with another's status, and the `status` case is the
  quiet one: it would name a correct file stale, and a reinstall would not fix
  it.

- **Projects that ran `install` before this release show `php-error.php absent`
  in `status`** until they run it again. A drop-in of that name written by
  somebody else is reported `not ours` and left alone, as with the other two.

### Fixed

- `DevMediaProxy` probes the origin for the variant the Resizer would actually have written. It rebuilt the cache directory name and took the output format from the request rather than from the variant, so with per-variant formats it probed for a file that was never written, and it could not see a quality-keyed directory at all. Both values now come off the variant, which carries the cache key the Resizer resolved; the request-wide format survives only as the fallback for a variant that carries none.
- A variant's `image_style` is stripped to path-safe characters before it becomes a directory name. It reaches `wp_mkdir_p()`, so a caller could previously walk out of the cache directory with it. Every style the pipeline recognises consists of such characters already, so recognised values are untouched.

## [1.31.1] - 2026-08-11

### Documentation

- **README covers the package again.** Two CLI commands
  (`wp timber-kit wpml-cleanup-theme-domain`, `wp timber-kit outage-screen`) and
  four classes (`BreezeWarmupSitemap`, `VideoCodecs`, `MenuData`, `OutageScreen`)
  had shipped without ever reaching the file a consumer reads first. Adds a
  single command table — a missing row is visible where a missing paragraph is
  not — plus sections for the outage screen, the WPML theme-domain cleanup and
  the Breeze cache warm-up. `AGENTS.md` now requires README coverage in the same
  PR that adds a public surface.

## [1.31.0] - 2026-08-11

### Added

- **`wp timber-kit outage-screen`** installs the two WordPress drop-ins that
  serve the theme's prerendered outage screen: `wp-content/maintenance.php`
  (a `.maintenance` file in the site root — written by
  `wp maintenance-mode activate`, and by core itself during every core and
  plugin update) and `wp-content/db-error.php` (database unreachable). Both
  states run before plugins and the theme, and the second has no database at
  all, so the screen cannot be rendered at that moment — it is prerendered by
  the theme with `parisek/styleguide`'s `maintenance:render`, and these files
  only send `503` + `Retry-After` and `readfile()` it.

  The generated files depend on nothing: no Composer autoloader, no WordPress
  function beyond the `WP_CONTENT_DIR` constant, no database. They also never
  return early — WordPress `require_once`s them and then calls `die()`, so a
  return would serve a blank page — and they print a plain 503 sentence when
  the theme has not rendered its screen yet.

  `install` is idempotent, writes atomically (a live request can be reading
  the file — reinstalling during an active outage is normal), and refuses to
  overwrite a drop-in it did not generate, keyed on a machine-shaped marker
  rather than a prose attribution line anyone might copy. `status` reports
  installed/stale/absent/not-ours plus whether the screen exists; `remove`
  takes only its own files back out.

  **Multisite:** `wp-content/` is shared across the network while the theme is
  per-site, and no drop-in can resolve the current site (`db-error.php` runs
  with no database to ask). Every site therefore serves the screen of whichever
  site the command ran against; `install` says so rather than leaving it to be
  discovered during an outage. Refs portadesign/tailwind-base#569.

## [1.30.1] - 2026-08-09

### Fixed

- **The breadcrumb's listing step is no longer dropped on a theme that
  namespaces its ACF options page.** `Breadcrumb::get_global_links()` read
  `get_field( 'links', 'option' )` unconditionally, while
  `StarterBase::register_options_page()` honours an explicit `'post_id'` in
  `$options_pages` (e.g. `'mytheme_settings'`) and writes there. The package
  therefore wrote the listing links to one store and read them from another:
  `get_field()` returned `null`, `build_for_singular()` appended no listing
  item, and every singular of a `list_page_map` post type rendered a trail one
  step short — with nothing logged and no error anywhere.

  `Breadcrumb` gains an `options_post_id` config key (default `'option'`, so
  un-namespaced projects are byte-identical), and `StarterBase` passes the
  namespace it actually registered, derived from the first `$options_pages`
  entry declaring a `post_id`. Override with `$breadcrumb_options_post_id` when
  the `links` group lives on a different page than the first.

  Found downstream on a five-language WPML site whose seven listing links were
  all populated and none of which reached the breadcrumb. The failure is easy
  to misread as "the fields are empty": a term filter had been supplying a
  middle step, so the trail looked complete (`Home > AI > title`) while the
  listing step it should have carried was silently absent.

  **Not fixed here, deliberately:** the `links` group is still addressed by the
  literal selector `'links'`. Making the group name configurable is a wider
  change to `list_page_map`'s contract and no downstream project needs it yet.

## [1.30.0] - 2026-08-08

### Fixed

- **`Helpers::formatFields()` no longer drops a field with a meaningful falsy
  value.** Previously any formatted value that failed `!empty()` was omitted
  from the result — for an ACF `true_false` field, an unchecked box formats
  to `false`, which is `empty()`, so the key disappeared entirely. Consumers
  reading the switch via `array_key_exists()` / `isset()` / `??` (a common
  `?? true` "default on" pattern) could not tell "explicitly turned off"
  from "field does not exist". Measured downstream: a page-header component
  used exactly that pattern, and 280 published blocks with the switch
  explicitly off rendered as if it were on.

  A falsy field now surfaces in the result as a real key — `formatFields()`
  keeps `0`, `0.0` and `"0"` as real values for every
  field type, while still dropping `null`, `''`, and `[]`. `false` is kept
  **only for `true_false` fields** — that is the one ACF type whose stored
  value is always boolean, with no third "empty" state distinct from
  `false`, so an unfilled switch and an explicitly-off one are the same
  value by design and both are meaningfully "off". Every other type's
  `false` keeps being dropped: ACF itself uses literal `false` as an
  "empty" sentinel for a `relationship`, `gallery`, `image`, `file`,
  `link`, `date_picker`, nullable `select`, or an unfilled `repeater` /
  `flexible_content` outside preview — none of those carry a `false` that
  a consumer would ever want to distinguish from "not set", so disambiguating
  by field type (rather than by whether the source field merely carried a
  `value` key, which is true for the empty cases above too) keeps them
  absent, matching the pre-1.30 behaviour and this fix's own promise that
  an unfilled repeater stays absent. This also covers a `false` produced by
  the `field_formatter_{type}` filter, not just the raw ACF value — the
  survive/drop decision is made on the field's declared `type` and the
  *formatted* return value, regardless of what set that value to `false`:
  a filter that forces a non-`true_false` field to `false` still gets
  dropped, and — the converse, more consequential case — a filter that
  forces a `true_false` field to `false` (even from a non-falsy raw value
  like `true`) still survives, the same as a raw off-switch would.

  **Also fixed on the ACF block path specifically:** `formatFields()`
  resolves an ACF block's fields via a `block_<hash>` id, then swaps in the
  block's real post id before formatting (`str_starts_with( (string)
  $post_id, 'block_' )` in `formatFields()`) — the id-swap happens *after*
  `get_field_objects()` runs but *before* `fieldFormatter()` and the
  `field_formatter_{type}` filter see `$post_id`. The keep/drop decision
  itself never depended on this swap (it only inspects the field
  definition and the formatted value), but the swap path is exercised by
  its own regression test, since fields sourced from a block behave
  identically to fields sourced from a plain post only if the swap runs
  correctly.

  **Blast radius:** consumers using Twig truthiness (`{% if content.x %}`)
  are unaffected — `false`/`0`/`"0"` were already falsy there whether the
  key existed or not. Consumers using `isset()` / `??` (both blind to an
  explicit `null` value) or `array_key_exists()` (which is not — it treats
  a stored `null` value as present) against a `formatFields()` result will
  now see a key that was previously absent whenever the underlying field is
  a `true_false` field, or its formatted value is `0`, `0.0`, or `"0"`.

## [1.29.0] - 2026-08-05

### Changed

- **`timber_twig()` wires a locale resolver into `TypographyExtension`** so
  `|typography` picks up per-language settings (quote style, dash convention,
  single-character word spacing, …) shipped by `parisek/twig-typography`
  ^1.3, instead of only the language-neutral house defaults. The resolver
  delegates to `Helpers::getLanguage()` (WPML post/current-language filters,
  falling back to `get_locale()`) and is exposed as the overridable
  `StarterBase::typography_locale_resolver()` for themes that detect language
  through something other than WPML.
- **`Helpers::getLanguage()`'s `get_locale()` fallback no longer truncates to
  the bare two-letter language.** `de_CH` now resolves to `de_ch` (was `de`)
  — a region subtag WPML doesn't usually supply itself, but `get_locale()`
  does, and `parisek/twig-typography`'s `LocaleResolver` needs it to reach
  region-qualified typographic tables (`de-CH` Swiss guillemets, `en-GB`
  spaced en-dash) that would otherwise be permanently unreachable. Callers
  that only ever wanted the base language already narrow the result
  themselves (e.g. the read-time WPM map lookup takes the first two
  characters), so this is additive for them and unlocks the region-specific
  path for everyone else.
- Bumped the `parisek/twig-typography` floor from `^1.0` to `^1.3`. Passing the
  new second constructor argument to 1.0–1.2 does **not** fatal — PHP only
  errors on excess arguments to *internal* functions, and this constructor
  is user-land with a default value, so the extra argument is silently
  discarded. That silence is precisely why the floor has to move: an
  under-versioned consumer would get no error, no warning, and no language
  layer, with nothing to signal that per-language typesetting never
  actually engaged.

## [1.28.0] - 2026-08-04

### Added

- **Menu-level metadata from `formatMenu()`** — the returned value now carries the
  menu's own `title`, `name`, `slug`, `description` and `id`, plus any ACF fields
  attached to the `nav_menu` term. A footer column can take its heading from the
  menu name instead of a hardcoded template string, which also makes it
  translatable through WPML's normal per-language menu assignment.

  Backward compatible by construction: the return value is a `MenuData` object
  that iterates, counts, indexes and JSON-encodes exactly as the item list it
  replaced, and empty or missing menus still return a plain `[]` so template
  truthiness guards keep their meaning. An audit of 26 consuming themes found
  140 call sites, 461 `{% if %}` guards and 6 filter uses — none require a change.

  New ACF surface: attach a field group to the **Menu** location and its fields
  appear as properties on the menu (`{{ menu.menu_icon }}`). This needed a
  dedicated resolver — ACF addresses a taxonomy term as `term_<id>`, which the
  generic `formatFields()` id resolution does not produce.

### Fixed

- **`Helpers::formatFields()` resolved taxonomy terms (and users) against post
  ids** — the id-resolution branch handed `get_field_objects()` a bare integer
  (`$post->term_id` / `$post->ID`) for a term or user object, which ACF reads
  as a post id, silently resolving against whatever post happens to share that
  number instead of the actual term/user. Fixed by detecting term and user
  objects *before* the generic `->ID` fallback — `Timber\Term` aliases `->ID`
  to `->term_id`, and `Timber\User` exposes `->ID` just like a post, so both
  previously always matched the post branch first — and passing ACF's own
  `"term_<id>"` / `"user_<id>"` id forms. Detection prefers the `object_type`
  discriminator Timber's own `Term`/`User`/`Post` classes set, with an
  `instanceof \WP_Term` / `instanceof \WP_User` check and (for terms) a
  duck-typed `term_id`-without-`post_type` fallback for plain-object shims
  that don't extend either core class. No known call site is affected: an
  audit of ~90 `formatFields()` call sites across 26 consuming themes found
  none passing a term or user object today.
  ([#103](https://github.com/parisek/timber-kit/issues/103))

## [1.27.0] - 2026-08-02

### Added

- **`post_id` on an `$options_pages` entry** — sets the ACF storage namespace, so
  a theme's options no longer share the default `options_<field_name>` prefix in
  `wp_options` with every other options page on the install. Purely additive:
  omit the key and ACF's own default applies exactly as before.
  ([#100](https://github.com/parisek/timber-kit/issues/100))

  Found on a site carrying a second options page created years earlier through
  ACF's admin UI — a database row, invisible to any grep of the repo. Both sides
  owned a field named `footer`; the theme's own `links`, `announcement`, `social`
  and `exit_popup` groups never surfaced at all, while the footer rendered
  *correctly* from the other page's data because `options_footer_apps_*` happened
  to match the theme's own selector. A name collision reads as success, which is
  what made it expensive to find rather than merely wrong.

  A sub-page **inherits its parent's `post_id`** unless it declares its own, and
  the inheritance is transitive across nesting levels. ACF does not do this —
  `acf_options_page::validate_page()` applies `'post_id' => 'options'` through
  `wp_parse_args` to every page independently, parent or not — and without the
  inheritance a namespaced parent with unmarked children would split one theme's
  settings across two namespaces, with `formatFields()` returning only half of
  them. The read side needed no change: `Helpers::getFieldObjectsForOptions()`
  already matches on namespace.

  Adopting it on a live site is a data migration — stored values stay behind
  under the old prefix.

### Fixed

- **Breeze cache purge missed options pages with a custom `post_id`.**
  `clear_cache_on_options_save()` compared the incoming id against the literal
  `'options'`, but ACF's admin controller saves through
  `acf_save_post( $page['post_id'] )` — so a namespaced page (and, under WPML,
  any language-suffixed id from `acf_get_valid_post_id()`) fired the hook with
  an id the check rejected, and stale pages kept being served after a save. It
  now matches any id that `acf_decode_post_id()` classifies as an options
  namespace. The purge is site-wide either way, so widening the match can only
  flush on another page's save — the safe direction for a cache.

## [1.26.1] - 2026-08-01

### Added

- **README badges** — Packagist version, PHP version, Timber, Tests, License.
  Matches `parisek/definition-kit` and `parisek/acf-json-schema`, which already
  carried the same row; `parisek/styleguide` gains it in parallel.

### Changed

- **`fieldFormatter()` gates the repeater/flexible null-value pass-through on
  `$is_preview`** ([#98](https://github.com/parisek/timber-kit/issues/98)). An
  unfilled `repeater` / `flexible_content` returned its raw ACF field-definition
  array regardless of context. That is the block-preview contract — an unsaved
  block needs `sub_fields` to render a placeholder — but it was ungated, so it
  also fired on ordinary front-end reads, where the definition array reads as a
  populated list: `{% if x and x|length > 0 %}` passes on the definition's own
  28 keys, a template opens its wrapper, and the inner per-row guard then
  suppresses every row. The visible result is empty chrome — a bordered `<ul>`
  with nothing in it — which is why it survived review.

  Measured on a `nav_menu_item` group whose `more_items` repeater was filled on
  10 of 425 items: 67 of 69 items reported a 28-element `more_items`. Options
  pages resolve through the same gate, so an options-page repeater left unfilled
  had the same symptom and is closed by the same change.

  Outside preview the value is now `FALSE`. **Where that lands differs by
  depth:** `formatFields()` prunes on `! empty( $value )`, so a *top-level*
  field drops out of the context entirely — the key is absent. A *nested*
  repeater / flexible_content inside a populated parent row is assigned in
  place by the recursion and is not pruned, so the row carries `links => false`
  rather than omitting the key. Both read as empty in Twig; PHP consumers doing
  `array_key_exists()` on a nested row see `false` where they previously saw the
  definition array.

  **Behaviour change, narrow:** the only affected input is a `repeater` /
  `flexible_content` with `value => null` read with `$is_preview = false`.
  `BlockRenderer::buildContent()` already propagates the flag; a block render
  path that bypasses `BlockRenderer` — a legacy per-theme
  `timber_block_render_callback()` predating the `BlockRenderer` migration — and
  omits it would lose its editor placeholder (editor-only, front end
  unaffected), and is fixed by forwarding the `$is_preview` WordPress already
  hands that callback.

- **Release guard runs every test suite.** `release-stamp.yml` ran
  `composer test`, which is the Unit suite only (`--testsuite=Unit`), so a
  version could be stamped without the property suite's generative assertions.
  It now runs a new `composer check` (`test:all` + `phpstan`, since joined by `adr`) — the property
  suite takes ~1s against Unit's ~18s, so there was no cost reason to omit it.
  Also brings the `check` script in line with the sibling packages.

- **ADR practice unified across the four Composer packages.** `docs/adr/README.md`
  and the `AGENTS.md` § *Architecture decisions* section now carry the same rules
  as `parisek/styleguide`, `parisek/definition-kit` and `parisek/acf-json-schema`,
  gaining two this repo lacked: an ADR of a sibling repo is cited qualified
  (`tailwind-base ADR-0007`, never a bare number — the numbering spaces are
  per-repo), and every ADR must appear in the index.

  `scripts/check-adr-index.py` (`composer adr`, CI job *docs/adr/ index is in
  sync*, also folded into `composer check`) enforces the second: it fails on an
  ADR missing from the index, a duplicate number, a dangling index entry, or an
  off-convention filename.

### Removed

- **`docs/adr/2026-05-24-breadcrumb-design.md`** — a 429-line draft still marked
  *"awaiting user approval"*, sitting in `docs/adr/` off the `NNNN-kebab-title.md`
  convention and absent from the index. It is the design document that produced
  [ADR-0002](docs/adr/0002-breadcrumb-design.md), which is the accepted, indexed
  record of that decision; the draft remains in git history. It is also the
  finding that motivated the new check.

## [1.26.0] - 2026-07-20

### Added

- `$wpml_theme_domain_authoritative` StarterBase flag (**default on**, same deliberate exception as `$wpml_skip_empty_translation_job_fields`): keeps the theme's gettext text-domain authoritative over WPML String Translation by runtime-injecting it into `icl_sitepress_settings['st']['wpml_st_auto_reg_excluded_contexts']` via a filter on `option_icl_sitepress_settings` — no `update_option()` write, nothing persisted. Without it, WPML ST scans the theme's compiled `.mo`, registers every string, and compiles its own overriding `wp-content/languages/wpml/<domain>-<locale>.mo` that WPML's Just-In-Time MO loader serves instead of the theme's own `.mo` — so editing the theme's `.po` and rebuilding has no visible effect, the corrected string keeps rendering its stale WPML-compiled value (hit in production on fellows, 2026-07-20). No-ops without WPML. Opt out with `false` in the project's `Base` if a project wants translators managing theme strings through WPML ST instead of the `.po`/`.mo` pipeline. **Note for existing sites:** this is a default-on behavior change — sites that were relying on WPML ST to translate theme strings will see those strings stop being registered/compiled by WPML once they upgrade; see the `wpml-cleanup-theme-domain` command below for the migration path.
- `wp timber-kit wpml-cleanup-theme-domain` WP-CLI command (`--dry-run`, `--yes`, `--domain=<domain>`): the migration companion to `$wpml_theme_domain_authoritative`. Removes leftover WPML String Translation rows (`icl_strings`, `icl_string_translations`, `icl_string_positions`) and deletes the stale compiled `wp-content/languages/wpml/<domain>-*.{mo,l10n.php,json}` files left behind for a text domain that's now excluded from ST — so the theme's own `.po`/`.mo` pair is unambiguously the only place translators and developers need to look. Verified against a real site (fellows): 102 `icl_strings`, 69 `icl_string_translations`, and 27 `icl_string_positions` rows safely removed.

## [1.25.0] - 2026-07-16

### Added

- `wp timber-kit acfml-sync-preferences` deploy-time command reconciling WPML's `custom_fields_translation` dictionary with ACF field definitions: walks postmeta of translatable post types, resolves each key via its `_<key>` field-key companion, and registers the exact key with the definition's `wpml_cf_preferences`. Closes the ACFML materialisation gap where programmatically-written meta (importers, WPML duplication, direct writes) never reaches translation jobs (hit in production on fellows, 2026-07-16 — an entire flexible content of ~47 translatable fields per post missing from every job). Dry-run by default (`--apply` to write), idempotent, patch-only merge, conflicting preferences reported and skipped. Note: applying newly-translatable keys flags affected translations as needing update via WPML's ProcessNewTranslatableFields — the intended surfacing of the invisible backlog.

## [1.24.0] - 2026-07-16

### Added

- `$wpml_skip_empty_translation_job_fields` StarterBase flag (**default on** — a deliberate exception to the default-off flag doctrine, same as `$clear_cache_on_menu_update`): downgrades empty translatable fields to copy-only in WPML translation job packages via `wpml_tm_translation_job_data`. Empty source segments (an ACF `link` field's empty `target` sub-key marked translatable, an empty excerpt) become hidden ATE trans-units the translator cannot fill; ATE exports them without a `<target>` element and WPML rejects the whole XLIFF on delivery with "The uploaded xliff file does not seem to be properly formed. Missing or wrong data: target", so the completed translation silently never applies (hit in production on fellows, 2026-07-16). Default-off would make every consumer rediscover the silent loss independently; an empty field has nothing to translate, so no translator work is removed. Opt out with `false` in the project's `Base` if a project fills targets for intentionally empty sources in the classic (non-ATE) editor.

## [1.23.1] - 2026-07-15

### Fixed

- `UpdateContext::transformBlocks()` now passes `wp_slash()`ed content to `wp_update_post()`. Without it, `wp_update_post()`'s internal `wp_unslash()` stripped every backslash from the serialized block JSON, so `\u003c`/`\u0026` escapes in ACF block attributes rendered as literal `u003c`/`u0026` text on the front end after any block-data migration (hit in production on mairateam, 2026-07-15). Regression test included.

## [1.23.0] - 2026-07-14

### Added

- Native always-on video enrichment in `formatFields`: formatted video file values now include additive `codecs` keys, and repeater rows carrying a video now receive an additive `sources` cascade. Existing keys stay unchanged, `sources` never overwrites an existing key, and this supersedes the opt-in flag design discussed in #82.

## [1.22.0] - 2026-07-14

### Added

- Drupal-style update runner (`wp timber-kit updates status|run`) for run-once content/data migrations discovered from theme-wide and component-local `updates/NNNN-slug.php` files. Updates use `<component>:<NNNN>` ids, record completions in the autoload-off `timber_kit_updates_applied` option, support `--dry-run`, `--component`, and `--only`, and include WPML-aware block transforms that fan out across translations; intended as the WordPress/Timber `drush updb` analog for deploy-time data shape changes.

## [1.21.0] - 2026-07-14

### Changed

- **Video source API redesigned: bare `codecs` split from the mime type** (supersedes the 1.20.0 API, which had no consumers). `Helpers::videoSourceType()` (combined `video/mp4; codecs="…"` string) is replaced by `Helpers::videoCodecs()` returning the bare RFC 6381 string (`av01.0.01M.08`) or null; `VideoCodecs::sourceType()` is renamed to `VideoCodecs::codecsString()` and returns the bare value. `Helpers::formatVideoSources()` entries are now `{src, type, codecs}` with `type` a plain comparable mime. Rationale: the mime stays printable in double-quoted attributes and comparable in templates, and the codecs value is independently inspectable; templates compose `type='{{ type }}{% if codecs %}; codecs="{{ codecs }}"{% endif %}'`. Attachment-meta cache key moves to `_timber_kit_video_codecs` (`none` sentinel for negative results).

## [1.20.0] - 2026-07-14

### Added

- `Helpers::videoSourceType()` and `Helpers::formatVideoSources()` for video `<source>` data: AV1 MP4 attachments now derive RFC 6381 `codecs` values from the local file instead of hardcoding `av01.0.05M.08`, cache the computed type in attachment meta, and fall back to the stored mime type for non-AV1 MP4/WebM variants.
- Full Breeze page-cache flush on nav menu save (#76): new `StarterBase::$clear_cache_on_menu_update` flag wiring `wp_update_nav_menu` → `clear_cache_on_menu_update()`, mirroring the existing options-save flush (`breeze_clear_all_cache`, guarded by `has_action()` so it no-ops without Breeze). Menus render on every page, so a site-wide flush is the correct scope. Default **on** — a deliberate exception to the default-off flag doctrine, consistent with the unconditional options-save flush it mirrors; opt out with `false` in the project's `Base`.
- Breeze Cache Warmup sitemap feed (#74): new `BreezeWarmupSitemap` module hooks `breeze_preload_urls` and merges in every same-host URL from the site's XML sitemap (AIOSEO `/sitemap.xml` first, core `/wp-sitemap.xml` fallback; sitemap indexes are followed recursively, bounded by sub-sitemap count and depth caps, and every dereferenced URL — root, sub-sitemap, or page — is validated as an absolute http(s) same-host URL before fetching, closing off SSRF via a malicious index; redirects are disabled on every fetch). Activation is opt-in: new `StarterBase::$breeze_warmup_sitemap` flag (default `false` — flipping the warmup queue from ~30 URLs to up to `timberkit_warmup_sitemap_max_urls`, default 200, is a real behavior change for a project with Breeze's warmup checkbox already on) plus Breeze being active; runtime kill switch even when the flag is on via `add_filter( 'timberkit_warmup_sitemap_enabled', '__return_false' )`. The `breeze_preload_urls` filter callback never fetches — it only reads a last-known-good URL list from a `wp_options` row and, when that list is missing or older than 1h, schedules a `wp_schedule_single_event()` background refresh (guarded by a short lock so concurrent purges don't queue duplicate jobs). A failed or empty refresh never overwrites the last known good list. Sitemap responses are gzip-aware (`.gz` sub-sitemaps).

## [1.19.0] - 2026-07-11

### Added

- utf8mb4 charset audit (phase 1+2 of #72): new `utf8mb4_tables` Site Health check (category `database`) auditing prefix-scoped tables via `information_schema` — non-utf8mb4 tables (incl. the `utf8`→utf8mb3 alias), column-collation overrides, mixed utf8mb4 collations — with the database's dominant utf8mb4 collation suggested as the convert target. Plus `wp timber-kit convert-utf8mb4`: dry-run by default, `--apply` refuses to run without an explicit `--tables=<csv>` selection (or a conscious `--all`), target collation is the dominant one already in the DB (never hardcoded, `--collate=` overrides), and COMPACT/REDUNDANT tables with long indexed columns are flagged behind `--force` (767-byte index-prefix limit). Analysis lives in pure, unit-tested `Health\Db\CharsetAudit` + `Health\Db\ConversionPlan`.

## [1.18.0] - 2026-07-11

### Added

- Site Health board (phase 1 of #41): extensible health-check registry under `Parisek\TimberKit\Health\` (`HealthCheck` interface, `Result` value object, `CheckRegistry`, `SiteHealthAdapter`), seeded with five security checks (XML-RPC disabled, WP version hidden, author sitemap disabled, file editing disabled, REST users endpoint restricted via anonymous loopback). Opt-in via new `StarterBase::$site_health` flag (default `false`); projects customize through the `health_checks()` override (primary) or the `timber_kit_health_checks` filter (runs after the override). Read-only by design — the board verifies effective state against expectations declared in code and never writes.

## [1.17.0] - 2026-07-09

### Changed

- **BREAKING (behavioral):** `StarterBase::$disable_application_passwords` now
  defaults to `false` — WP Application Passwords stay **available** out of the
  box. They are the authentication mechanism for REST/MCP integrations
  (portadesign-mcp), which every project is expected to adopt. Sites that
  relied on the old hardened default must opt back in explicitly:
  `protected bool $disable_application_passwords = true;` in the theme `Base`.
  The rest of the security-hardening surface is unchanged.

## [1.16.1] - 2026-07-07

### Fixed

- `Helpers::fieldFormatter()`: a surfaced ACF field object with no saved value
  (options-page group present in the local store but never filled — `value`
  key missing or null) leaked the raw field-definition array into templates —
  string filters like `|typography` then fatalled, surfacing as a misleading
  "Component template not found" fallback. Valueless fields now read as empty
  for every type (missing `value` key included); repeater/flexible keep their
  documented pass-through only for an explicit `value => null` (block preview).

## [1.16.0] - 2026-07-04

### Added

- **`Helpers::formatAnnouncement( ?array $value ): array`** — formats an announcement-bar ACF group (`enabled`, `text`, `dates.date_from`/`dates.date_to` as date_picker "U" timestamps) into a Twig/Alpine-ready shape. Re-anchors the midnight-UTC timestamps to `wp_timezone()` day bounds (00:00:00 for `date_from`, 23:59:59 for `date_to`) and returns millisecond timestamps for JS consumption; disabled or absent input yields the empty shape (`text: '', 0, 0`). Replaces the byte-identical private `get_announcement()` carried by four downstream projects and `starter_theme` — those now reduce to `Helpers::formatAnnouncement( $global_fields['announcement'] ?? null )`.

## [1.15.0] - 2026-07-04

### Added

- **`StarterBase::$restrict_allowed_blocks` flag (bool, default `true`)** — set `false` to skip wiring the `allowed_block_types_all` filter entirely, so the editor keeps all block types. For sites whose existing content pre-dates the `$allowed_core_blocks` allowlist, where restricting after the fact would flag already published blocks as invalid. Replaces the no-op `allowed_block_types_all()` override three downstream projects carry today. Default `true` preserves current behavior.

- **`StarterBase::$render_block_passthrough_blocks` (string[], default `[]`)** — block names `render_block()` must return unchanged, bypassing the core-block wrapper. Accepts exact names (`'wpforms/form-selector'`), a namespace wildcard (`'wpforms/*'`), or `'*'` to disable the wrapper entirely. Passthrough wins over the forced contact-form wrapping. Escape hatch for third-party form/gallery blocks the wrapper breaks (WPForms, Envira, CF7 variants) and for legacy-content sites — both previously required overriding the whole `render_block()` method downstream.

- **`StarterBase::$context_privacy_policy` flag (bool, default `false`) + `$privacy_policy_context_key` (string, default `'ccnstL'`)** — opt-in population of `get_privacy_policy_url()` into the Timber context. Every audited downstream project sets this key manually in its `timber_context()` override (the non-semantic default key keeps cookie-consent markup invisible to ad-block heuristics); enabling the flag replaces that boilerplate. Off by default per the library's flag doctrine — the key typically drives a cookie-consent partial, which must not start rendering on projects that deliberately ship without one.

- **`Helpers::relabelPostType( string $post_type, array $labels )`** — merge custom labels onto a registered post type (the "rename built-in `post` to a domain term" boilerplate found copy-pasted in 12 downstream article controllers, 8 of them with untranslated starter values). Applies immediately when `init` already fired, otherwise defers to `init` priority 999; keeps the top-level `label` in sync with `labels.name`.

- **`Helpers::hideTaxonomyMetaFields( string $taxonomy = 'category', array $fields = ['description', 'slug', 'parent'], bool $hide_columns = true )`** — hide taxonomy meta fields on add/edit screens (CSS over `.term-{field}-wrap`) and drop the matching list-table columns. Replaces the recurring `manage_edit-{tax}_columns` + `{tax}_edit_form`/`{tax}_add_form` hook trio duplicated across 8–10 downstream projects.

## [1.14.1] - 2026-06-25

### Fixed

- **Resizer animation detection hardened so animated AVIF/WebP/GIF are never silently flattened (#61).** Refines #60's passthrough. `resizer()` now detects an animated source from a **union** of two signals — Imagick's decoded frame count **and** a structural byte-sniff (`avis` ftyp brand / WebP VP8X `ANIM` flag / GIF image-descriptor walk) — and passes the original through untouched (no re-encode, animation preserved). The union matters because Imagick alone can mislead: a backend that *under-decodes* an animated container to its primary frame reports a single frame, which a frame-count-only check treats as static and flattens. This is not hypothetical — animated AVIF **image-sequences** (`avis` brand, dozens of frames) decode to one frame through Imagick on **both** a libheif 1.19.8 dev box **and** an ImageMagick 7.1.2-8 production box; #60's passthrough never fired for them, so only a manual workaround preserved the animation. Consulting the sniff whenever Imagick sees ≤1 frame closes that gap. Public surface is unchanged from #60: `StarterBase::$resizer_skip_animated` / the `timber_kit_resizer_skip_animated` filter still default to `true` (passthrough); set `false` to opt out (animated sources flow into the normal resize pipeline). **Resizing animated sources while preserving animation (multi-frame re-encode) is intentionally out of scope** — no commonly-available ImageMagick build decodes these AVIF sequences as multi-frame anyway, so passthrough is the correct outcome; capability-gated multi-frame resize remains tracked in #61.

## [1.14.0] - 2026-06-25

### Changed

- **`StarterBase::$admin_resizable_sidebar` now defaults to `false`** (was `true`) — the resizable Gutenberg editor sidebar is now **opt-in**. Its JS/CSS ship inside the package and are served from `vendor/` via `packageAssetUrl()`, but the standard theme `.htaccess` blanket-denies `vendor/` (`RewriteRule ^vendor/(.*)?$ / [F,L]`). The old default therefore made **every** consumer's block editor request those assets and receive **403** — the README's "works out of the box" claim was wrong in the presence of the skeleton `.htaccess`. ⚠️ **Behavior change**: themes that want the sidebar must now set `$admin_resizable_sidebar = true` **and** add an allow rule for static assets under `vendor/` to the theme `.htaccess` (snippet in README § Resizable sidebar). `wordpress-base`'s `starter_theme` ships that allow rule so scaffolded projects only need the flag. Surfaced from downstream project `pm-a`.

- **HSTS now always carries `; preload`** when `$security_headers` is on and the request is over TLS — the header is `max-age=31536000; includeSubDomains; preload` (previously without `preload`). This package targets an HTTPS-only fleet, so `preload` is the house default rather than an opt-in flag. ⚠️ `preload` is a hard-to-reverse commitment: it advertises the domain **and every subdomain** for browsers' built-in HSTS preload list (separate submission at [hstspreload.org](https://hstspreload.org)). On the rare project that serves — or might serve — a non-HTTPS subdomain, override the value via `$security_headers_config['Strict-Transport-Security']` (the existing per-header escape hatch).

### Added

- **`StarterBase::$warn_duplicate_security_headers` flag (bool, default `true`)** + a Site Health test (**Tools → Site Health**) that warns when the live response carries a managed security header **more than once** — the signature of a second, server-level source (an Apache `.htaccess` `mod_headers` block, an nginx `add_header` directive, or a security plugin) emitting the same headers `security_headers()` already sends. Only registered when `$security_headers` is on. Mirrors the existing redundant-plugin Site Health pattern.

  **Why a Site Health check and not an inline guard:** the theme's PHP layer *cannot* see — let alone de-duplicate — a header added by the web server, because `mod_headers` / `add_header` run **after** PHP has returned the response (`headers_list()` only reports PHP-set headers). The duplicate is therefore invisible during the request and can only be detected out-of-band, by inspecting the fully-assembled response. The test does one cache-bypassing loopback request to the home URL, counts occurrences of each comma-free managed header (HSTS, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, X-XSS-Protection — comma-bearing CSP / Permissions-Policy are excluded so a single header is never mis-split into a false duplicate), and caches the result in a 10-minute transient so neither repeated Site Health views nor the weekly scheduled check refetch on every run. A loopback that fails (WP_Error, non-2xx, or an unusable headers object) is reported as "could not verify" and is **not** cached — never mis-reported as a verified-clean response. Zero front-end overhead — the loopback runs only in the admin / weekly cron. Surfaced from a downstream project (`pm-a`) where a legacy `.htaccess` security block emitted `Strict-Transport-Security`, `X-Frame-Options`, etc. alongside the theme's `$security_headers`, producing duplicate/conflicting response headers (`Multiple HSTS headers`) that broke an HSTS-preload scanner.

## [1.13.0] - 2026-06-24

### Added

- **`Helpers::formatTerms()` now returns `count`** — each formatted term carries `'count' => (int) $term->count` (the term's object count) alongside `id` / `title` / `url` / `children`. Additive and backward-compatible: existing consumers reading the previous keys are unaffected. Lets callers that render term lists with a count (e.g. category-filter chips "SEA (18)") use the helper directly instead of querying `Timber::get_terms()` and reading `->count` by hand.

### Fixed

- **The resizer no longer flattens animated AVIF / WebP / GIF to a single frame — and this is now the default behaviour.** The resize pipeline is single-frame (Spatie\Image / Imagick `writeImage()`), so re-encoding an animated source dropped every frame but the first: each `|resizer` variant came out a frozen still. `resizer()` now detects an animated source and passes the **original through untouched** (served at full size — cropping/scaling becomes the consumer's CSS job); static images of the same formats are still optimized.

  ⚠️ **Behaviour change on upgrade (intentional, on by default).** This ships **on by default** (`StarterBase::$resizer_skip_animated = true`, and the `timber_kit_resizer_skip_animated` filter defaults to `true` for non-StarterBase consumers) — a **deliberate exception to the usual default-off feature-flag rule**, because the old behaviour was a bug (it destroyed animations), not a feature worth preserving silently. Any page already serving an animated image through `|resizer` will switch from a flattened resized variant to the unresized original on upgrade. To restore the legacy re-encode (e.g. on a backend that can write animated output — see [#61](https://github.com/parisek/timber-kit/issues/61)), set `protected bool $resizer_skip_animated = false;` in your `Base`, or `add_filter( 'timber_kit_resizer_skip_animated', '__return_false' )`.

  Detection runs only for animatable containers (still JPEG/PNG add zero overhead): an Imagick frame-count probe when the extension is usable, else a backend-independent, structurally-parsed byte sniff (WebP VP8X animation flag, AVIF `avis` ftyp brand, GIF image-descriptor block walk). Surfaced downstream when a theme migrated from a local resizer that excluded AVIF from its allow-list (passing animated AVIF through by accident) to this package's resizer, which decodes AVIF and therefore re-encoded it.

## [1.12.0] - 2026-06-20

### Added

- **`StarterBase::$options_pages` property (array)** — declarative config for the ACF options page(s), replacing the previously hard-coded single "Theme Settings" page. Each entry is one page: `menu_slug` + `page_title` are required; optional per-entry keys are `parent_slug` (registers the entry as a sub-page via `acf_add_options_sub_page`; top-level pages are registered first so list order doesn't matter, and the function is `function_exists`-guarded), `capability` (default `edit_posts`), `icon_url` (top-level pages only, default `dashicons-admin-generic`), and `admin_bar` (bool, default off — mark any page(s) — including multiple — to appear in the admin bar; the default "Theme Settings" page is marked by default). Defaults to a single "Theme Settings" page (no behavioural change). Set `$options_pages = []` to register no options pages at all — completely disables the feature.
- **`StarterBase::$admin_resizable_sidebar` flag (bool, default `true`)** — toggles the resizable Gutenberg editor-sidebar feature; its JS/CSS ship inside the package (see _Changed_ below), so it works out of the box. Set `false` to disable it.
- **`StarterBase::$autopopulate_breadcrumb` flag (bool, default `true`)** — when `false`, `timber_context()` skips auto-populating `$context['breadcrumb']` with a `Parisek\TimberKit\Breadcrumb`, for themes that build breadcrumbs themselves or don't render them. The legacy `! class_exists('\Breadcrumb')` escape hatch still applies on top of the flag.
- **`StarterBase::$theme_script_strategy` property (string, default `'module'`)** — selects how the theme JS bundle (`static/dist/js/script.js`) is enqueued. `'module'` uses `wp_enqueue_script_module()` (correct for a Vite/ESM build — the default); `'defer'` uses a classic `wp_enqueue_script()` with `strategy=defer` for a webpack IIFE bundle (loading an IIFE as `type="module"` changes execution mode — deferred + module scope + strict — and breaks it). Both `assets()` and `enqueue_block_editor_assets()` route through a single overridable `enqueueThemeScript()` method, so a subclass needing finer control (dependencies, async, a different handle) overrides one place.

### Changed

- **Asset enqueues no longer emit a PHP warning on a missing build artifact.** A new internal `assetVersion()` helper returns a file's `filemtime` as a cache-busting string, or `null` when the file is absent — so a not-yet-built or intentionally-unbuilt asset (`style.min.css`, `gutenberg-editor.css`, the editor scripts) degrades to an unversioned enqueue instead of a `filemtime(): No such file or directory` warning. `resolveThemeName()` now returns a guaranteed string and `$theme_name`'s docblock is corrected to `@var string`, which let the PHPStan baseline shrink from 152 to 125 entries (the string-vs-string|false noise was resolved at the source, not baselined).
- **The resizable Gutenberg editor sidebar assets now ship inside the package** (`assets/js|css/gutenberg-resizable-sidebar.*`) and are enqueued from the package URL via a new `packageAssetUrl()` resolver, instead of from each theme's `/admin/` directory. Consumer themes no longer need to vendor these identical files; `$admin_resizable_sidebar` (default `true`) still toggles the feature. The URL resolves wherever the package is installed under `wp-content`. The resolver is `protected` so subclasses can override it for non-standard hosting, applies `realpath()` for symlinked vendor dirs, and slash-terminates the wp-content boundary check to avoid false matches against paths like `/wp-content-other`. A `is_file()` guard before the enqueue prevents a PHP warning and a 404 on incomplete installs.

## [1.11.0] - 2026-06-15

### Added

- **`StarterBase::$big_image_size_threshold` property (int, default `2560`)** — the single canonical max-dimension knob for upload downscaling, registered **unconditionally** on WordPress core's native `big_image_size_threshold` filter. `0` disables scaling entirely; any positive value is the longer-edge threshold core fits the image inside. Default matches WP core's own default, so projects that set nothing see no change. The filter is **authoritative** — it overrides any other plugin's `big_image_size_threshold` filter (deliberate: timber-kit owns the threshold across the fleet).
- **`Parisek\TimberKit\OriginalImagePruner` + `wp timber-kit prune-originals` WP-CLI command** — opt-in, deliberate sweep to reclaim disk space from the full-resolution originals WordPress preserves alongside `-scaled` derivatives. Supports `--dry-run`, `--older-than=<days>`, `--limit=<n>`. Crucially it is **not** an on-upload hook: WordPress regenerates thumbnail sub-sizes from the *original* (for best quality — `wp_create_image_subsizes()`), so on-upload deletion would silently degrade any later regeneration (new crop size, retina, `wp media regenerate`) to double-compressed output. The deferred sweep leaves a window for high-quality regeneration and is run per-site on purpose. The pruner guards on the `-scaled` suffix — the only deterministic signal of a *size-driven* downscale — so it never deletes originals WordPress preserved for EXIF rotation (`-rotated`) or format conversion, and never strips the `original_image` metadata pointer unless the file was actually deleted. (Research-backed: WP-core docs + Trac #47873 confirm subsizes regenerate from the original.)

### Changed

- **Image downscaling now drives WordPress core's native `big_image_size_threshold` instead of resizing on `wp_handle_upload`.** The previous in-theme resize (`resize_uploaded_image()` hooked to `wp_handle_upload`) shrank the original file in place — but ran *before* core's `wp_create_image_subsizes()`, so core's own `big_image_size_threshold` (default **2560**) then re-capped the served `-scaled` derivative. The net effect: a downstream `Base` setting `max_upload_width/height = 4000` saw uploads silently capped at 2560 on the front end, and any upload path that bypasses `wp_handle_upload` (REST, WP-CLI, programmatic `media_handle_sideload`) was never downscaled at all. `StarterBase` now registers `big_image_size_threshold()` on the core filter of the same name, so core performs the single, authoritative downscale across **every** upload path. Found in `pm-a` (client reported `4000` not honoured in production).

### Deprecated

- **`StarterBase::$max_upload_width` / `$max_upload_height`** — superseded by the single `$big_image_size_threshold`, mirroring the fact that WP core's threshold is one number (a square box), not an independent width × height. Both retyped to `?int` (default `null` = unset); when either is non-null it is still honoured for backward compatibility (the larger of the two becomes the threshold; explicit `0` disables, preserving the legacy "both 0 = off" contract), so existing downstream `Base` classes keep working unchanged. Scheduled for removal in 2.0.
- **`StarterBase::resize_uploaded_image()`** — no longer hooked (core handles downscaling now). Kept and made null-safe for any code that called it directly; will be removed in 2.0. Deprecation is docblock-only — no runtime `trigger_error`, which in a WP request would spam logs and corrupt AJAX/REST responses.

## [1.10.0] - 2026-06-10

### Added

- **`StarterBase::$acf_datastore` flag** (default `false`) — opt-in switch for the **ACF Datastore** (`acf/settings/enable_datastore`, ACF Pro 6.8.1+ / WP 6.7+). When enabled in a downstream `Base`, `registerAcfHooks()` adds `add_filter( 'acf/settings/enable_datastore', '__return_true' )`, routing ACF field saves through the REST / Gutenberg `wp.data` flow instead of the legacy metabox AJAX request. This lets ACF values participate in **post revisions** and **autosave**. Value storage is unchanged (still postmeta), ACF Local JSON is untouched, and the Timber read path (`Helpers::formatFields()` → `get_field()`) is identical. The REST save still calls `acf_save_post()` and fires the same `acf/save_post` action, so `BlockRenderer::flushPostBlockCache` (block-cache invalidation) and `acfml`'s WPML sync keep firing unchanged. Site-wide boolean by design — ACF evaluates `acf_is_using_datastore()` in no-post contexts (`rest_api_init`) where `get_post_type()` is `false`, so a per-post-type gate would silently disable the save hooks everywhere. Left **off** in the library because the feature is still in ACF's feedback phase and is not yet WPML-certified against the datastore; projects opt in deliberately (pilot on staging). Fully reversible via `__return_false`. Evaluation, source-verified backport-risk analysis, and the staging checklist live in [portadesign/wordpress-base#38](https://github.com/portadesign/wordpress-base/issues/38).

## [1.9.0] - 2026-06-10

### Added

- **`Parisek\TimberKit\WpmlBlockOverride` class** — runtime override of Copy field values in ACF Gutenberg blocks for WPML-multilingual sites. Hooks `render_block_data` at priority 20 and, for ACF blocks rendered in a non-default language, overwrites `attrs.data.<field>` for fields marked `wpml_cf_preferences = 1` (Copy) with the source-language post's value. Attachment IDs (image / file / gallery) are remapped to per-language duplicates via `wpml_object_id`. Supports nested Copy fields inside repeater / group containers at arbitrary depth via recursive `walkFields()` + path-aware key generation (e.g. `steps_N_image`, `faq_sections_N_items_M_title`). Cached as a single block-name → copy-fields index transient with per-request memo; persistent layer bypassed under `WP_DEBUG`. Filters exposed: `timber_kit/wpml_block_override/should_override`, `timber_kit/wpml_block_override/copy_fields`. Enabled via the opt-in `StarterBase::$wpml_block_override` flag (default `false` — it changes rendered output, so projects opt in), which hooks `register()` on `init`; consumers that don't extend `StarterBase` can call `WpmlBlockOverride::register()` directly. Solves the long-standing WPML pain point where changing a Copy field (typically an image) in the source language never propagates to translated `post_content` without manual ATE re-job. Reference implementation in [portadesign/atelier99#14](https://github.com/portadesign/atelier99/pull/14); research, prior art, and design discussion in [#29](https://github.com/parisek/timber-kit/issues/29).
- **`Parisek\TimberKit\Helpers::remapWpmlReference()`** — shared formatting-layer primitive that remaps an ACF reference field's id(s) to a target WPML language via `wpml_object_id`, with the element type resolved per field type (image / file / gallery → `attachment`; post_object / relationship / page_link → the referenced post's own type; taxonomy → the field's taxonomy). `WpmlBlockOverride` delegates Copy-field reference remapping here instead of carrying its own private copy, so the block-sync path and any field formatter resolve translated entities the same way. Non-reference and non-numeric values pass through unchanged.

## [1.8.1] - 2026-06-10

### Added

- **`Resizer` input allow-list is now capability-gated against the active image backend, with a public availability API and Site Health reporting.** Instead of a hardcoded five-format list, the resizer builds its allowed-input set at runtime by intersecting a desired superset (`jpeg`/`png`/`gif`/`webp`/`bmp`/`avif`/`tiff`/`heic`/`heif`) with what the active backend can actually decode — mirroring Spatie/Image's own driver pick (Imagick when loaded, else GD). On an Imagick + libheif/libavif server all formats are processed; on a GD-only server the modern formats are excluded automatically rather than failing or silently shipping the full-size original.
  - **Public API on `Resizer`:** `supportedInputFormats(): array` returns the full `[mime => bool]` capability matrix; `canDecode(string $mime): bool` checks a single format. Memoized per request. The gated list is filterable via `timber_kit_resizer_allowed_types` (`array $mimes, array $backend_formats`) to force a format on/off regardless of the probe.
  - **Site Health (`StarterBase`, flag `$resizer_format_health`, default `true`):** a Status test (`good` / `recommended`) flags any image format WordPress accepts as an upload that the backend can't decode — those uploads silently fall back to the full-size original, so the test names them and points at the missing Imagick delegate. An Info-tab section lists the full decodable-format matrix for support.

### Fixed

- **`Resizer` no longer ships `avif` / `tiff` / `heic` / `heif` sources at full size.** The previous five-format allow-list (`jpeg`/`png`/`gif`/`webp`/`bmp`) let any other type fall through `prepareDefaultImage()` and return the **original** image untouched — no crop, no downscale, no `<source>` variants. AVIF was excluded *deliberately* ("it's already the target format"), but that ignored that the resizer also **crops and downscales** — so an already-`avif` upload still needs processing. Discovered in `proficiohub`: partner logos uploaded as 1800×1050 / 2560×1707 AVIF rendered as full-size originals into a ~258 px orbit sphere (`<picture>` emitted a bare `<img src=…/uploads/…avif>` with zero `<source>` children; `cache/image/900x530-crop/…avif` 404'd). The capability gate above is the fix: decode-able modern formats (`avif` since WP 6.5, `heic`/`heif` since 6.7) are now processed. SVG stays excluded (vector — not raster-resizable); `heic-sequence` / `heif-sequence` and `ico` are out of scope. Re-encoding an AVIF source to a smaller AVIF variant costs one-time CPU per cached variant, far outweighed by serving a correctly cropped, display-sized image. The two tests that asserted `avif` / `tiff` were *not* allowed are reframed against the capability gate; `heic` / `heif` and Site Health coverage added.

## [1.8.0] - 2026-06-09

### Added

- **Typography-aware translation Twig helpers `_xt` / `__t` / `_nt` / `_nxt`.** Same signatures as WordPress's `_x` / `__` / `_n` / `_nx`, but the translated string is piped through the env's `|typography` filter — so long-form copy gets consistent typographic treatment without `|typography` on every callsite (`_x` → `_xt` is a one-character opt-in). Registered in `StarterBase::timber_twig()` with `is_safe: ['html']`; the typography filter is resolved at call time (falls back to the raw translation if absent). This is the production (Timber) side of [parisek/styleguide#21](https://github.com/parisek/styleguide/issues/21) — the authoring surface (`_xt('…', 'ctx')`) is now identical in the styleguide preview and on the live site. See [#42](https://github.com/parisek/timber-kit/issues/42).

### Fixed

- **`merge_resizer()` no longer lets a desktop empty-`media` variant shadow the mobile image.** The non-last-list filter used `isset( $image['media'] )`, but `Resizer::processVariant()` always emits a `media` key — set to `''` for tuples without a `maxWidth`. `isset('')` is `true`, so a desktop fallback tuple (`['600','800','']`) survived the filter and rendered as a media-less `<source>` that matches every viewport — shadowing the last (mobile) list's image, which then never rendered on phones. Switched to `! empty( $image['media'] )` so empty-string-media variants are dropped from non-last lists, matching the documented contract ("non-last lists contribute only their media-qualified variants"). The single-list / last-list path is unchanged, so the desktop-only fallback still works. Regression test added for the `'media' => ''` production shape (the prior tests only covered the missing-key fallback shape, which `isset` happened to handle).

- **Closed the author-sitemap username-enumeration vector + added an opt-in security-headers emitter** ([#40](https://github.com/parisek/timber-kit/issues/40)). Two new `StarterBase` flags, consistent with the existing hardening set:
  - **`$disable_author_sitemap`** (default `true`) — removes the core `/wp-sitemap-users-1.xml` provider, which leaks author slugs/usernames regardless of `?author=` or REST blocking. The third enumeration vector alongside `restrict_rest_users` (REST) and `block_author_enumeration` (`?author=N`). **Upgrade note:** set it `false` on sites that intentionally expose author archives for SEO.
  - **`$security_headers`** (default `false`) + **`$security_headers_config`** — emits a hardened baseline header set (`X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Content-Security-Policy: upgrade-insecure-requests`, `Permissions-Policy: geolocation=(), microphone=(), camera=()`, `X-XSS-Protection: 0`) on the `wp_headers` filter. HSTS is added **only over real TLS** — gated on `is_ssl()` OR an `X-Forwarded-Proto: https` hint, so it still fires behind a TLS-terminating proxy (Cloudways Nginx+Apache, Cloudflare, …) where the canonical `.htaccess` `env=HTTPS` gate silently fails. `$security_headers_config` overrides, extends, or (with a `null` value) drops individual headers — a git-versioned, host-independent alternative to `.htaccess` headers.

  Rate-limiting, payload filtering, and file-integrity monitoring stay out of scope — those remain the WAF's job.

## [1.7.7] - 2026-06-01

### Security

- Audited and patched the resolved dependency tree via a new `composer audit` CI gate: **twig/twig** v3.24 → v3.27.1 ([CVE-2026-46634](https://symfony.com/cve-2026-46634), sandbox escape) and **symfony/yaml** v7.4.6 → v7.4.13 (CVE-2026-45304/45305/45133 — Billion Laughs / ReDoS / stack exhaustion). Lockfile-level (the lock is `export-ignore`d, so a consumer's own resolution is unchanged) — `timber/timber ^2.0` already requires `twig/twig ^3.27` for downstreams. See [#37](https://github.com/parisek/timber-kit/pull/37).

## [1.7.6] - 2026-06-01

### Fixed

- **ACF ⇄ Alpine.js block-preview compatibility** — the `acf_blocks_parse_node_attr` filter emitted by `StarterBase::acf_input_admin_footer()` now passes through Alpine binds (`:`), events (`@`), and the HTML `pattern` attribute, not just `x-` directives. ACF Pro's `parseJSX` runs `JSON.parse()` on any block-preview attribute value starting with `[` or `{`; for `:class="{…}"` object binds and regex `pattern="[…]"` (e.g. a phone field) that threw, crashing the block preview and making the post **unsavable** (*"Response is not valid JSON"*). Coverage now spans `x-`, `:`, `@`, and `pattern`; `AcfBlocksParseNodeAttrCompatTest` pins each family so it can't silently narrow again. Discovered on the aleszejdl theme (expert-register / expert-profile blocks). See [#34](https://github.com/parisek/timber-kit/pull/34).

## [1.7.5] - 2026-05-30

### Added

- `DevMediaProxy` can now be enabled via the `TIMBERKIT_MEDIA_ORIGIN` environment variable, not only the constant. `StarterBase::setup_dev_media_proxy()` falls back to `getenv()` when the constant is undefined; the constant still wins when both are set, so existing `define()`-based setups are unchanged. The env path lets a project enable the proxy with a single git-tracked line in `.ddev/.env`, which propagates to every git worktree without any PHP edit — the motivating use case being fresh worktrees whose `wp-content/uploads` is empty. Design rationale recorded in [ADR 0003](docs/adr/0003-dev-media-origin-env-and-self-host-guard.md). See [#32](https://github.com/parisek/timber-kit/pull/32).

### Fixed

- `DevMediaProxy::register()` now refuses a self-referential origin: when the configured origin host equals the **uploads base URL host** (`wp_get_upload_dir()['baseurl']`), the proxy bails instead of rewriting a missing file to a URL that resolves back to the same missing file. The uploads host — not `home_url()`, which can diverge (subdir installs, custom content URLs, `ddev share`) — is the comparand because that's the host the rewrite actually keys on. Guarding inside `register()` covers every caller regardless of whether the origin came from the constant or the environment variable. It's a host-level check (no `www`/port/IDN normalization). `register()` additionally rejects non-`http(s)` origin schemes. See [#32](https://github.com/parisek/timber-kit/pull/32).

### Documentation

- **README — new `### Breadcrumbs` subsection under `## Configuration`** documenting the `$breadcrumb_*` properties and the `setup_breadcrumb_labels()` override pattern. Mirrors the `### Performance` (speculation rules) section's shape: rationale → property table → worked example. Worked example uses English source strings (`_x( 'Home', $this->theme_name, $this->theme_name )`, …) so projects in any locale can copy-paste it and substitute the source strings for their language; clarifies that `$this->theme_name` in both `_x()` slots is intentional (context + textdomain unified). Discovered during the neoli WordPress theme migration ([portadesign/neoli#17](https://github.com/portadesign/neoli/pull/17)) — the `setup_breadcrumb_labels()` hook landed in 1.7.2 but was undocumented outside the source-code docstring.
- **`StarterBase::setup_breadcrumb_labels()` docstring example** — switched the Czech example (`'Úvod'`, `'Vyhledávání: %s'`, …) to English (`'Home'`, `'Search: %s'`, …) to align with the README's locale-agnostic stance. The hook itself is unchanged; only the inline example in the PHPDoc.

## [1.7.2] - 2026-05-26

### Added

- **`StarterBase::setup_breadcrumb_labels()`** — new public hook method, registered on `init` (priority 1), that projects override to populate `$breadcrumb_labels` with translated strings. WordPress 6.7+ emits a `_load_textdomain_just_in_time` notice when `_x()` / `__()` are called before `init` (e.g. in `Base::__construct()`), because the textdomain hasn't loaded yet. The new hook gives projects a sanctioned post-`init` callsite. Default implementation is a no-op — the English defaults declared on the `$breadcrumb_labels` property remain in effect for projects that don't override. Backward-compatible: projects already setting `$breadcrumb_labels` to raw (non-translated) strings in `__construct()` keep working unchanged; only projects calling `_x()` to populate the array need to migrate that block into the new override method. Discovered during the neoli WordPress theme migration ([portadesign/neoli#17](https://github.com/portadesign/neoli/pull/17)) where the labels block had been moved to `timber_context()` as a workaround.

## [1.7.1] - 2026-05-26

### Fixed

- `Helpers::formatFields('option')` no longer silently returns `[]` when the registered options page uses ACF's default `post_id` of `'options'` (the default for any `acf_add_options_page()` call without an explicit `post_id`). The previous `decodeOptionsNamespace()` compared the caller's `'option'` (singular) against the page's `'options'` (plural) via `acf_decode_post_id()`, which on ACF Pro 6.x does NOT collapse the alias — the helper's docblock claimed it did, but the existing test fixture papered over the gap by stubbing `acf_decode_post_id` to normalize both forms. Now the alias is canonicalized inside `decodeOptionsNamespace()`, so calls with either form match the page's namespace and surface all registered fields. Discovered during the neoli WordPress theme migration to timber-kit ([portadesign/neoli#17](https://github.com/portadesign/neoli/pull/17)) — symptom was an empty footer + missing global ACF data despite the data being present in `wp_options`. New regression test (`test_options_singular_alias_matches_plural_post_id`) mirrors real ACF Pro 6.x semantics (no normalization in the stub) so the fix can't silently re-regress.

## [1.7.0] - 2026-05-25

### Added

- **`Parisek\TimberKit\Breadcrumb` class** — strategy dispatcher producing typed item arrays (`[{type, url, title, …extras}]`) for the current WordPress query state. Covers 404, search, date archives, author archives, post type archives, taxonomy (with hierarchical ancestors), singular pages/posts/CPTs (menu-trail + post_parent fallback + list_page_map injection), and pagination.
- **`StarterBase` properties** for breadcrumb configuration: `$breadcrumb_menu_name`, `$breadcrumb_list_page_map`, `$breadcrumb_menu_trail_post_types`, `$breadcrumb_include_pagination`, `$breadcrumb_labels`. Child `Base::__construct()` overrides these before calling `parent::__construct()`.
- **`StarterBase::timber_context()` auto-populates `$context['breadcrumb']`** — unless the project still ships a global `\Breadcrumb` class (legacy compatibility guard via `class_exists('\Breadcrumb', false)`).
- **Filter API**: `timber_kit_breadcrumb_items`, `timber_kit_breadcrumb_labels`, `timber_kit_breadcrumb_skip`, `timber_kit_breadcrumb_menu_trail`.
- `StarterBase` now bundles the behaviour previously provided by the standalone [Speculation Rules](https://wordpress.org/plugins/speculation-rules/) plugin so downstream projects can `wp plugin deactivate speculation-rules && wp plugin delete speculation-rules` after upgrading. Two new properties drive it:

  - `$speculation_rules` (`?array`, default `['mode' => 'prerender', 'eagerness' => 'moderate', 'authentication' => 'logged_out']`) — registers `configure_speculation_rules()` on the WordPress 6.8+ `wp_speculation_rules_configuration` filter. Defaults mirror the plugin's defaults: meaningfully faster than WP core's `prefetch` / `conservative`, but rules are emitted only for logged-out visitors (`is_user_logged_in()` short-circuits to `null`) so admin previews and editor sessions don't trigger `prerender`-driven double-firing of GA / GTM / Productive page-view events. Set to `null` to fall back to WP core defaults entirely; set `authentication` to `'any'` to emit rules for logged-in users too. Partial overrides are supported — supply only the keys you want to change (e.g. `['mode' => 'prefetch']`), the remaining keys fall back to the defaults declared in `StarterBase::SPECULATION_RULES_DEFAULTS`.
  - `$warn_speculation_rules_plugin_redundant` (`bool`, default `true`) — registers a Site Health test (`Tools > Site Health`) named `timber_kit_speculation_rules_redundant`. Returns `status: 'good'` when the standalone plugin is inactive; returns `status: 'recommended'` with a "Manage plugin" link when both code paths are active and would duplicate the `wp_speculation_rules_configuration` filter. Passive signal only — no `admin_notices` banner, no auto-deactivation; the conflict is discovered during routine Site Health audits.

  Hooks are wired through a new `registerPerformanceHooks()` private method invoked from the constructor's declarative orchestrator, matching the concern-per-method shape of `registerSecurityHardeningHooks()` and `registerCommentDisablingHooks()`. The `wp_speculation_rules_href_exclude_paths` filter is intentionally **not** re-exposed: WP 6.8+ core already excludes `/wp-login.php`, `/wp-admin/*`, `*action=*` etc., and the standalone plugin only re-emits the legacy `plsr_…` filter for backwards compatibility — no downstream project under `wordpress-base` hooked the legacy name, so dropping it is safe. See [#23](https://github.com/parisek/timber-kit/pull/23).

### Migration note for downstream consumers (breadcrumb)

If your project still uses the global `\Breadcrumb` class (typical pre-migration `wordpress-base` setup), **no action is required for the upcoming release** — the legacy compatibility guard auto-detects your class and skips the new auto-populate. Your existing `new \Breadcrumb()` call sites keep working.

To activate the new auto-populate:

1. Delete your project's `classes/Breadcrumb.php` (and its tests).
2. Remove the manual `$breadcrumbs = new \Breadcrumb(); $context['breadcrumb'] = $breadcrumbs->get();` block from your `Base::timber_context()`.
3. Override `$breadcrumb_*` properties in your `Base::__construct()` (provide `_x()`-translated `$breadcrumb_labels` matching your text domain).
4. `$context['breadcrumb']` is now populated by `parent::timber_context()` automatically.

The items shape `[{type, url, title}]` is backward-compatible with the previous `[{url, title}]` — `type` is an additive key. No Twig component changes required.

## [1.6.0] - 2026-05-24

### Changed
- `|resizer` Twig filter is now **polymorphic**: in addition to the historical variadic-tuples shape, it also accepts a single orientation-keyed map. When the input is a single associative array carrying at least one of `landscape` / `portrait` / `square` keys, the filter classifies the source image's aspect (±10 % tolerance band around 1:1, overridable via the `timber_kit_resizer_aspect_tolerance` WordPress filter) and routes to the matched bucket. Caller passes one map `{ landscape: [...], portrait: [...], square: [...] }` instead of branching on `image.width >= image.height` in Twig. Missing-metadata, non-numeric, or zero-dimension sources fall back to `landscape`. Source-element selection mirrors the tuples mode — the last entry of the image list wins. When the matched orientation bucket has no tuples (empty or absent), falls through to `landscape`; if that's also empty / absent the source is returned unchanged. Backed by `Parisek\TimberKit\Resizer::resizerAspect()` (instance method) and `Resizer::classifyAspect()` (static utility, public for callers needing the bucket without resizing). Detection lives in `Resizer::isOrientationMap()` (called from `StarterBase::timber_twig()`'s Twig filter callback): tuples have integer keys (width / height / media / image_style / quality), so the two shapes can't realistically collide. Backward-compatible — existing variadic tuple calls flow through the historical branch unchanged. Implements parisek/timber-kit#16.

  ```twig
  {# Tuples mode — historical, unchanged #}
  {{ image|resizer(['960', '720', '1280', 'crop'], ['480', '360', '', 'crop']) }}

  {# Orientation-aware mode — new #}
  {{ component_picture({
      image: item.image|resizer({
          landscape: [['960', '720', '1280', 'crop'], ['480', '360', '', 'crop']],
          portrait:  [['720', '960', '1280', 'crop'], ['360', '480', '', 'crop']],
          square:    [['800', '800', '1280', 'crop'], ['400', '400', '', 'crop']],
      })
  }) }}
  ```

  Mirrors the parallel unification in `parisek/styleguide` so a single Twig template renders identically against the WordPress runtime and the styleguide preview.

- `Helpers::formatImage()`: missing keys on the associative-array, numeric-ID, and URL-string input branches now resolve to `null` silently instead of emitting `Undefined index` notices. The WordPress SVG-1px width/height workaround is now applied consistently across all three branches (previously only the array branch had the guard). `formatImageFrom()` (and therefore those three `formatImage()` branches) now explicitly casts `id` / `width` / `height` to `int|null` to match its documented return type — ACF sometimes hands numeric strings, which the pre-refactor inline branch would propagate untouched.

- `StarterBase::timber_twig()` — all six inline closures (`|resizer` filter, `component_*` / `page_*` / `template_exists` / `merge_resizer` / `gtm4wp_the_gtm_tag` functions) extracted into named public methods so each callback is directly callable from unit tests without fishing closures out of the Twig environment via reflection. No behaviour change; closures are internal implementation detail and downstream Twig templates calling these filters/functions continue to work unchanged. Shared body of `component_*` and `page_*` (identical control flow modulo the Twig namespace and the error label) consolidated into a single private helper `render_namespaced_twig_template()`. Stacktraces now point to named methods (`StarterBase::twig_resizer_filter`, etc.) instead of `Closure::__invoke`.

### Removed (vs. parisek/timber-kit#18 pre-release)
- `|resizer_aspect` Twig filter — never released, folded into `|resizer` per above before the first tag.

### Added
- `timber_kit_resizer_aspect_tolerance` WordPress filter — overrides the 0.1 default tolerance band used by `Resizer::classifyAspect()`. Returning a smaller value (e.g. `0.05`) tightens the square band, returning a larger value (e.g. `0.2`) loosens it.
- Property-based test suite (`tests/Property/`, runnable via `composer test:property`) powered by `giorgiosironi/eris`. Pilot covers structural invariants of `Resizer::normalizeVariants` (type stability, ordering, count preservation, determinism) and contract invariants of the new `Helpers::formatImageFrom()` pure core (non-throw + no PHP notices, shape contract with value-type checks, null propagation). See [#19](https://github.com/parisek/timber-kit/issues/19).
- `Helpers::formatImageFrom( ?array $raw ): ?array` — public static pure-core formatter extracted from `Helpers::formatImage()`'s associative-array branch. Behaviour preserved for well-formed inputs.

- Test coverage hardening for the changeset above:
  - `tests/Unit/StarterBase/TwigResizerFilterTest.php` — locks the `|resizer` polymorphic dispatch (orientation map → `resizerAspect()`, positional tuples → `resizer()`, zero variants → `resizer()`, orientation map with unrelated keys still routes to `resizerAspect()`). Uses observable behaviour (empty-variant return shape) as the routing oracle so the test stays a thin contract check.
  - `tests/Unit/StarterBase/TwigComponentTemplateTest.php`, `TwigPageTemplateTest.php`, `TwigTemplateExistsTest.php`, `TwigMergeResizerTest.php`, `TwigGtm4wpTagTest.php` — coverage for the other extracted `timber_twig()` callbacks: path resolution, `_` → `-` slug normalisation, the two-tier fallback chain (alert template → bare `<div>`), the page-vs-component label switch, `template_exists` true/false, `merge_resizer`'s media-qualified-only filter on non-last lists, and the GTM4WP function_exists guard. Each test file uses a real `Twig\Environment` backed by `ArrayLoader` so route/render assertions run end-to-end rather than against mocks (which PHPUnit 11 can't reliably build around `Environment::load()`'s union-typed argument).
  - `tests/Unit/Helpers/FormatImageTest.php` — extended with regression-locking tests on the numeric-ID and URL-string branches of `formatImage()` for the three [Unreleased] guarantees: (a) SVG 1×1 → null/null applied via `formatImageFrom`, (b) partial ACF payloads (missing `alt` / `caption` / `description`) resolve to `null` without emitting PHP notices — installs an error handler that converts any `E_NOTICE`/`E_WARNING` into a thrown `ErrorException`, (c) numeric-string ACF values for `ID` / `width` / `height` round-trip as PHP `int` via strict identity (`assertSame`).
  - `tests/Unit/Resizer/ClassifyAspectTest.php` — happy-path companion to the existing spy test: when the matched orientation bucket carries tuples, `resizerAspect()` hands THOSE tuples to `resizer()` (not landscape's, not an empty list). Closes the "always routes to landscape regardless of source orientation" implementation-bug class that the fallback test alone wouldn't catch.

### Fixed
- Custom `@font-face` declarations now reach both the iframed and non-iframed Gutenberg editor canvas. Previously fonts enqueued on `enqueue_block_assets` only loaded into the admin chrome — never the editor canvas — so brand fonts silently fell back to system fonts inside the editor regardless of canvas mode.

  New mechanism: `StarterBase::inject_font_editor_styles()`, hooked to `block_editor_settings_all`, walks `$font_stylesheets` and injects `@import url('<absolute>?v=<filemtime>')` entries into editor settings. Mirrors the production-validated [Sage 11 / Roots](https://roots.io/sage/docs/gutenberg/) pattern. `add_editor_style()` was deliberately *not* used because it inlines CSS into the iframe and strips the originating baseURL — relative `@font-face src` paths then resolve against the iframe's `blob:` document and font files silently fail to load ([Gutenberg #41035](https://github.com/WordPress/gutenberg/issues/41035)).

  Mode-agnostic by design: `block_editor_settings_all` fires for both iframed canvases (modern, all blocks `apiVersion: 3` — including pure ACF v3 setups) and non-iframed legacy canvases (any ACF v2 block present on WP < 7.0). Absolute URLs in `$font_stylesheets` (e.g. Google Fonts) pass through unchanged; relative paths are resolved under `static/` and cache-busted via `filemtime`. Missing files are skipped silently.

## [1.5.0] - 2026-05-15

### Added
- `Parisek\TimberKit\BlockRenderer` — new class hosting the ACF Gutenberg block render callback previously carried in every downstream theme's `functions.php`. Faithful behavioural port: same cache key composition (`acf_block_` + md5 of `wp_json_encode([name, data, anchor, className, post_id, lang, paged])`), same per-post cache group naming (`acf_block_{$real_post_id}`), same `wp_scripts`/`wp_styles` queue snapshot for side-effect detection, same `has_filter()` gate that skips Redis cache for dynamic blocks, same `acf_get_valid_post_id()` → global `$post` fallback for real-post-id resolution, same `HOUR_IN_SECONDS` TTL on frontend cache writes. **One new behavior**: the `block_<name>_content` filter is now skipped when the inserter-preview discriminator fires — fake example-data renders no longer trigger filter callbacks that would distort inserter-library thumbnails with derived enrichments. Five WordPress filters exposed for downstream customization: `timber_kit/block_renderer/cache_key`, `timber_kit/block_renderer/use_cache`, `timber_kit/block_renderer/content_data`, `timber_kit/block_renderer/context`, `timber_kit/block_renderer/empty_alert_html`. Wire as `"renderCallback": "Parisek\\TimberKit\\BlockRenderer::render"` in `block.json`, or call from the existing `timber_block_render_callback` wrapper in downstream themes.
- `timber_kit/block_renderer/content_data` filter — fifth package filter, called before `Helpers::formatFields()` so downstream projects can inject custom content data without ACF. Tests and storybook-style block previews benefit. Returning `null` (default) preserves the ACF code path.
- `src/templates/empty-alert.twig` — first package-shipped Twig template, rendered when render output is empty for a logged-in user. Uses WordPress Gutenberg's native `.block-editor-warning` classes so the editor styles it without any package CSS. Stable contract: `.timber-kit-block-empty` class + `data-block` attribute + optional `<strong>` block-label prefix from `$attributes['title']` (falls back to `$attributes['name']`). Defensive inline-HTML fallback in PHP when the `@timber-kit/` Twig namespace isn't registered (e.g. projects using `BlockRenderer` without `StarterBase`).
- `BlockRenderer::flushPostBlockCache($post_id)` — the handler `StarterBase` wires to `acf/save_post` at priority 20 to flush the per-post cache group `acf_block_{$post_id}`. Migrated from the freestanding `add_action` in the original `functions.php`; both writer (`writeToCache`) and invalidator now live on `BlockRenderer` so they can't drift, while `StarterBase` does the registration consistent with how every other hook in its constructor is wired.
- `StarterBase::register_timber_kit_namespace()` — registers the `@timber-kit/` Twig namespace pointing at `src/templates/` via the `timber/locations` filter at priority 20 (after WP default 10), appending the package path as a fallback so downstream themes' paths registered under the same namespace take precedence regardless of whether they prepend, append, or replace the entry.

### Changed
- `StarterBase::__construct()` — adds the `timber/locations` filter registration for `register_timber_kit_namespace()` and the `add_action('acf/save_post', [BlockRenderer::class, 'flushPostBlockCache'], 20)` registration alongside the existing `timber/*` filter registrations.
- `composer.json` — raised PHPStan script memory limit from `1G` to `2G`; the parallel analysis worker was crashing with OOM on the current source set.

## [1.4.1] - 2026-05-15

### Fixed
- `$disable_comments` no longer breaks the WordPress 6.9+ block-editor "post notes" feature (the sidebar that fetches `/wp/v2/comments?type=note&_locale=user` to populate internal editorial notes). The previous absolute removal of all `/wp/v2/comments` REST routes via `rest_endpoints` 404'd those reads/writes, leaving the editor notes panel silently broken on disabled-comment installs.
  - `disable_comments_rest_endpoints()` removed; replaced by `disable_comments_rest_pre_dispatch()` hooked to `rest_pre_dispatch`. The new filter inspects the request's `type` param and only short-circuits with a 404 for the standard public-comment surface this flag exists to block (`type=comment` / `type=pingback` / `type=trackback` / no `type` param). Non-standard `comment_type` values pass through untouched.
  - `disable_comments_rest_insertion()` updated symmetrically — POST inserts with `comment_type` outside the standard trio (`note`, `review`, `editorial-comment`, `order_note`, …) are passed through instead of returning a `403 rest_comment_closed` error. Standard public comment inserts continue to be blocked exactly as before.
  - Side benefit: WooCommerce order notes / reviews and editorial-workflow plugin comments (Edit Flow, PublishPress, …) also stop 404'ing on installs with `$disable_comments = true`, since they all use non-standard `comment_type` values too.

### Added
- Release automation: `.github/workflows/release-stamp.yml` (manual `workflow_dispatch` entrypoint that validates input, runs PHPUnit + PHPStan as guards, stamps `[Unreleased]` → `[X.Y.Z] - DATE`, commits, tags, pushes) and `.github/workflows/release.yml` (auto-fires on `vX.Y.Z` tag push, derives release notes from the matching CHANGELOG section + merged-PR list between tags, marks the release Latest only when it's the highest semver). README "Releasing" section documents the flow plus per-PR Keep-a-Changelog conventions and the existing `.gitattributes`-based distribution scope.
- `AGENTS.md` — tool-agnostic operational notes for any AI coding agent (Claude Code, Codex, Cursor, …) working on this repo: project shape, commands, per-PR conventions (CHANGELOG entries + squash-merge `(#N)` suffix the auto-release workflow depends on), the release process (don't bypass), and Brain\Monkey testing gotchas. Excluded from dist via `.gitattributes` `export-ignore`.
- `CLAUDE.md` — one-line stub pointing to `AGENTS.md` so Claude Code's default discovery still works without duplicating the operational notes. Same `.gitattributes` exclusion.

## [1.4.0] - 2026-05-15

### Fixed
- `Helpers::formatFields()` now resolves ACF field groups in two contexts where ACF's default `get_field_objects()` location matcher silently drops registered groups:
  - **`nav_menu_item` posts** — ACF's screen detection from a bare post id resolves to `{type: post, id}`, which can't match `nav_menu_item` location rules (they require `nav_menu_item` + `nav_menu` in the screen). The function now detects menu-item posts (via `post_type` on the input object, or `get_post_type()` on a numeric id) and builds the explicit screen, querying matching groups via `acf_get_field_groups()` and reading each top-level field via `get_field()`. Side-effect: `Helpers::formatMenu()` now correctly merges any ACF field group registered on `nav_menu_item == all` / `location/<slug>` / `<menu_id>` into each menu item (e.g. a per-item `featured_card` group).
  - **Options-page string ids (`'option'`, `'options'`, custom keys)** — same root cause: ACF decodes these to `{type: option, id: 'option'}` without the `options_page` key location rules need. `get_field_objects('option')` then returns *some* matching groups while silently dropping others (the exact set is non-deterministic across ACF versions). The function now detects options post ids via `acf_decode_post_id()`, iterates every registered options page via `acf_get_options_pages()`, and queries `acf_get_field_groups(['options_page' => $menu_slug])` per page — surfacing every registered group reliably. When a project registers multiple options pages the result is a union keyed by field name; collisions across pages should be avoided by giving each page's top-level group a unique name.

  Detection paths short-circuit early — nav-menu-item detection skips the extra `get_post_type()` lookup when the input object already carries `post_type` (typical `Timber\MenuItem` path); options detection skips `block_*` strings so Gutenberg block ids aren't misclassified.

  Hardening following the post-merge review pass:
  - **Term-object false positive guarded.** A term object whose `term_id` coincidentally equals a `nav_menu_item` post id no longer routes through the menu-item path. Detection now bails early on `WP_Term` instances and on plain objects exposing `term_id` without `post_type`, preventing a silent wrong-fields regression for `formatFields($term)` callers.
  - **`acf_get_field_groups()` returning non-array no longer crashes the options walk.** Added an `is_array()` guard so a misbehaving ACF response (`false` / `null` from a corrupt page) skips that page instead of triggering a PHP 8 `TypeError`.
  - **`get_field()` guarded by `function_exists()`.** Both `getFieldObjectsForNavMenuItem()` and `getFieldObjectsForOptions()` now check `function_exists('get_field')` in their top-level early return alongside the existing `acf_get_field_groups` / `acf_get_fields` checks, so partial-ACF / mocked-ACF environments don't fatal mid-walk.

### Changed
- Internal refactor: the duplicated group→field→value walk shared by `getFieldObjectsForNavMenuItem()` and `getFieldObjectsForOptions()` is consolidated into a private `getFieldObjectsByScreen($screen, $value_post_id)` helper. Both context-specific resolvers now keep only their screen-construction logic and delegate the ACF walk. No behavior change — same outputs for the same inputs, verified by the existing 31-test FormatFieldsTest suite.
- **Options-page namespace filter.** `Helpers::formatFields()` now filters `acf_get_options_pages()` by the caller's post-id namespace before walking field groups. Previously a `formatFields('option')` call unioned fields across *every* registered options page regardless of each page's `post_id`, so a custom-namespace page registered via `acf_add_options_page(['post_id' => 'company_settings'])` would silently bleed its fields into the default `'option'` lookup (and vice versa). Both sides are normalized through `acf_decode_post_id()`, so the `'option'` / `'options'` alias still maps to the same canonical namespace. Multiple pages sharing the same namespace are still unioned, and same-namespace field-name collisions keep the documented last-writer-wins behavior. Projects that intentionally relied on the cross-namespace union now need to call `formatFields()` per namespace and merge themselves.

### Added
- `Helpers::readTime()` returns an estimated reading time (minutes) for a post or arbitrary content. Accepts a `\WP_Post`-loadable post ID, an HTML string, or `null` (uses the current post). Counts words via `preg_match_all('/\p{L}+/u', …)` so non-ASCII alphabets (Czech diacritics, Cyrillic, Greek, etc.) are not undercounted by locale-dependent `str_word_count()`. Adds `$secondsPerImage` (default `12`) to the budget for `<img>` tags before stripping HTML, and rounds the final minutes up with `ceil()`, clamped to a minimum of `1`. Auto-detects the post language via `Helpers::getLanguage()` and picks a per-language WPM (Slavic 170, German 190, Romance/English 220, fallback 200) so Czech/Polish/Slovak posts get a realistic estimate. The language → WPM map is filterable via `timber_kit_read_time_wpm_per_language`, and the final minute count via `timber_kit_read_time_minutes`. An explicit `$wpm` argument bypasses auto-detection entirely
- `Helpers::getLanguage( \WP_Post|int|null $post = null )` returns a normalized (lowercased, trimmed) language code for a post (or the current request), preferring WPML's `wpml_post_language_details` per-post data, then `wpml_current_language` for site-wide context, then `get_locale()` as a final fallback. WPML region/script subtags such as `pt-br` or `zh-hans` are preserved; only the locale fallback is strictly 2 letters. Reusable building block for `readTime()`, breadcrumbs, hreflang, SEO meta, and any other language-aware helper
- `$disable_application_passwords` (default `true`) disables WordPress application passwords via `wp_is_application_passwords_available` so the `/wp-json/wp/v2/users/<id>/application-passwords` endpoint cannot be used to issue long-lived API credentials
- `$block_author_enumeration` (default `true`) hooks `template_redirect` at priority 9 (before `redirect_canonical`) and turns numeric `?author=N` requests into a 404, blocking the classic username-disclosure attack where `/?author=1` redirects to `/author/{username}/`. Path-based `/author/{slug}/` requests, admin author-filter dropdowns (`is_admin()`), and mixed alphanumeric slugs are left untouched
- `$disable_file_editing` (default `true`) defines `DISALLOW_FILE_EDIT` if not already defined, removing the Theme Editor and Plugin Editor screens from `wp-admin`
- `$remove_wp_generator` (default `true`) returns an empty string from the `the_generator` filter, suppressing the WordPress version both in `<meta name="generator">` and in RSS/Atom feed generators (the existing `$cleanup_wp_head` already drops the `<meta>` tag via `remove_action('wp_head', 'wp_generator')`; this filter additionally covers feed surfaces)
- Unit tests for `Helpers::readTime()` (11 cases including Czech locale auto-detect, Unicode word counting, image budget, filter overrides, negative image-budget clamping, post-ID source), `Helpers::getLanguage()` (5 cases covering WPML per-post precedence, site-wide fallback, invalid payload handling), and `StarterBase::block_author_enumeration()` (6 cases including admin skip, multi-digit IDs, mixed alphanumeric)
- Minimal `WP_Query` and `WP_Post` stubs in `tests/bootstrap.php` so production `instanceof` checks pass without booting WordPress

## [1.3.0] - 2026-05-13

### Added
- `$disable_comments` now also closes off comment access at the API layer. New public methods `StarterBase::disable_comments_rest_endpoints()` and `StarterBase::disable_comments_xmlrpc_methods()` remove `/wp/v2/comments` REST routes (anonymous reads and authenticated writes both return 404) and strip comment + pingback methods from XML-RPC. The shared `remove_x_pingback_header()` is now also wired when `$disable_comments = true` so the `X-Pingback` header disappears even with XML-RPC enabled site-wide
- `StarterBase::disable_comments_for_post_type()` hooked to `registered_post_type` removes `comments`/`trackbacks` support from each post type as it registers, so post types added on later hooks or higher priorities than the `init` sweep are also covered
- `StarterBase::disable_comments_rest_insertion()` hooked to `rest_pre_insert_comment` rejects comment insertion with a `403 rest_comment_closed` error as defense in depth — comments cannot be created via REST even if a plugin re-registers a comments route after the `rest_endpoints` filter
- `pre_option_default_comment_status` and `pre_option_default_ping_status` filters force `closed` defaults so post types registered by plugins after `StarterBase` do not silently re-enable comments
- Standalone `feed_links_show_comments_feed` short-circuit inside the `$disable_comments` block, so the comments-only RSS link is suppressed even when `$disable_feeds = false`
- Unit tests for `disable_comments_rest_endpoints()`, `disable_comments_xmlrpc_methods()`, `disable_comments_for_post_type()`, and `disable_comments_rest_insertion()`

### Changed
- `disable_comments` action priority raised from `100` to `PHP_INT_MAX` so `remove_post_type_support()` also covers custom post types registered late on the `init` hook by plugins
- `disable_comments()` foreach over `get_post_types()` removes `comments` and `trackbacks` support from every registered post type and `unregister_widget('WP_Widget_Recent_Comments')`, instead of only handling `post` and `page`
- Dropped redundant `$accepted_args = 2` from `comments_open`, `pings_open`, and `comments_array` filters — `__return_false` and `__return_empty_array` ignore their arguments anyway

### Fixed
- Unit test for `disable_comments_admin_redirect()` no longer kills the PHPUnit process: the mocked `wp_safe_redirect` now throws to short-circuit before the production `exit;` runs (language constructs cannot be caught by `try/catch`)

## [1.2.0] - 2026-05-05

### Added
- `WPFormsConfigBridge` to override entries of the `wpforms_settings` option from `wp-config.php` constants. Setting key `turnstile-site-key` is bridged from `WPFORMS_TURNSTILE_SITE_KEY` (hyphens become underscores, name uppercased), letting per-env values such as Cloudflare Turnstile test keys live in environment config instead of the database. Hooks both `option_wpforms_settings` and `default_option_wpforms_settings` so the bridge fires on fresh installs where the option has never been saved. Activated automatically by `StarterBase` when WPForms is loaded
- Admin notice on WPForms admin screens listing each setting key currently overridden by a `WPFORMS_*` constant, so editors are not confused when their saved value is replaced at runtime. Re-registered from `in_admin_header` so it survives WPForms wiping the `admin_notices` callback list on its own admin screens

## [1.1.2] - 2026-04-25

### Fixed
- `get_site_icon_url` filter is now only registered when the configured favicon file exists on disk, so WordPress falls back to the default site icon instead of producing a broken URL when the theme favicon is missing

## [1.1.1] - 2026-04-16

### Added
- `Helpers::sanitizeEditorContent()` to strip TinyMCE artifacts such as bookmark spans and bogus line breaks from editor content
- `Helpers::getEditorAllowedHtml()` shared allow-list for ACF WYSIWYG content, permitting common editorial markup including `<span class="…">` but excluding inline styles and embedded `<script>` / `<iframe>`
- `Helpers::isEditorContentEmpty()` to detect visually empty editor content (handles non-breaking spaces, zero-width and bidi control characters)
- `acf/update_value/type=wysiwyg` wired to `StarterBase::sanitize_acf_editor_value()` — sanitize content on save via `wp_kses()` with the shared allow-list
- Client-side TinyMCE sanitization on `BeforeSetContent`, `PastePreProcess`, and `GetContent` events plus `verify_html`, `invalid_elements=script,iframe`, and `paste_webkit_styles=none` in `tiny_mce_before_init`

### Changed
- `Helpers::fieldFormatter()` now strips TinyMCE artifacts from rendered `wysiwyg` values, not just during the emptiness check, while avoiding editor-specific sanitization for `textarea` to prevent destructive cleanup. Tag and attribute filtering for saved WYSIWYG content is enforced via `wp_kses()`

## [1.1.0] - 2026-04-13

### Added
- `DevMediaProxy` for development environments with missing local uploads
- automatic activation from `StarterBase` via `TIMBERKIT_MEDIA_ORIGIN`
- domain-only media origins, e.g. `https://example.com`, with automatic reuse of the local uploads path
- Resizer integration through `timber_kit_resizer_missing_source_variants` for remote variant fallback
- Composer scripts for `composer test` and `composer phpstan`

### Changed
- Resizer missing-source handling now delegates to a filter so dev media behavior stays isolated in `DevMediaProxy`

### Fixed
- Media Library JS payload rewriting now covers nested `sizes[*].url` and `icon`
- DevMediaProxy hardens missing-file resolution against traversal-style relative paths
- configured media origins strip URL userinfo before rendering rewritten URLs
- remote Resizer variant probing is bounded per request and configurable via filter

## [1.0.4] - 2026-04-07

### Added
- ACF JSON save/load support for `user_form` location rule — field groups assigned to user forms are saved to `templates/user/`

## [1.0.0] - 2026-03-21

### Added
- `StarterBase` — WordPress/Timber base class with 25 configurable properties and 45+ methods
- `Helpers` — ACF field formatting, menu helpers, image/link/video formatters
- `Resizer` — Image resizing via Spatie/Image with AVIF support
- Security & cleanup: wp_head cleanup, XML-RPC disable, emoji removal, feed/comment disable
- Media processing: filename sanitization, upload resize (replaces clean-image-filenames + imsanity plugins)
- Gutenberg: align-wide, responsive-embeds, editor-styles, disable core patterns
- Editor role enhancements: login redirect, WPML translate, privacy page cap
- REST API users endpoint protection
- 293 unit tests, PHPStan level 5
- DDEV config for standalone development (PHP 8.3, no DB)
