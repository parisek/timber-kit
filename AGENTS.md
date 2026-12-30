# AGENTS.md

Operational notes for AI coding agents (Claude Code, Codex, Cursor, …) working on this repo. Treat as authoritative — overrides default assumptions where they conflict.

Tool-specific entrypoint files (`CLAUDE.md`, `.cursorrules`, etc.) just point here so the source of truth stays in one place.

## Maintaining this file

Go-style brevity. Bullets, not paragraphs. Add only what saves the next session real time:

- **Add** a note when you hit a non-obvious gotcha (e.g. "tool X returns false when Y", "test Z is flakey because of W"), or pin a convention the codebase relies on (e.g. squash-merge `(#N)` suffix powering release notes).
- **Don't add** restatement of README content, narration of what the codebase does, or one-off task context. README owns "what the project does"; CLAUDE.md owns "how to work on it".
- **Cap ~150 lines.** Past that, the whole file gets skimmed instead of read. If a section grows, prune adjacent stale notes first.

## Project shape

WordPress/Timber starter-kit library distributed via Composer (`parisek/timber-kit`).

- `src/` — all production code (PSR-4 `Parisek\TimberKit\`)
- `tests/` — PHPUnit + Brain\Monkey, no real WordPress boot (minimal `WP_Post` / `WP_Term` / `WP_Query` stubs in `tests/bootstrap.php`). Exception: `tests/Integration/` boots real WordPress, `tests/Wpml/` also boots real WPML (see Testing notes)
- `.github/workflows/` — CI (`tests.yml`) + release automation (`release-stamp.yml`, `release.yml`)
- `.gitattributes` controls dist scope — `composer require` only ships `src/`, `composer.json`, `LICENSE`, `README.md`. Everything else (`tests/`, `.github/`, `CHANGELOG.md`, `CLAUDE.md`, `.ddev/`, lint configs) is `export-ignore`.

PHP 8.3 minimum. PHPStan level 8 (existing findings grandfathered in phpstan-baseline.neon — new code must be clean).

## Commands

```bash
composer test           # Unit suite (Brain\Monkey, fast — default)
composer test:property  # Eris property suite (invariant-based, ~100 iterations/test)
composer test:all       # both suites
composer test:integration # real WordPress + database (skips without one)
composer test:js        # JavaScript in assets/ (jsdom + real jQuery/jQuery UI; needs `npm install`)
composer phpstan        # static analysis
composer normalize      # tidy composer.json (CI checks it with --dry-run)
composer audit          # scan the dependency tree for known advisories
```

DDEV is the local-dev expectation (`ddev exec "composer test"`). CI runs the suites on PHP 8.3 + 8.4, an `integration` job on 8.3 with a MariaDB service, plus a `composer` hygiene job (validate + audit + normalize check). `composer.lock` is not tracked (git-ignored): a library lock reaches no consumer, so every `composer install` (CI, release guard, local) resolves the newest versions `composer.json` allows, and an upstream break shows up early. Run `composer update` locally to refresh. `config.platform.php` stays pinned to 8.3 so resolution picks versions that install on the supported floor, whichever PHP runs it.

## TDD — non-negotiable

Always work test-first. The discipline, not just the coverage:

- **Failing test first.** Write it, run it, watch it go red *for the right reason*, then write the minimal code to green. No production change lands without a test that failed before it existed.
- **Bug fixes too** — reproduce the bug as a failing test first; it doubles as the regression guard (e.g. `AcfBlocksParseNodeAttrCompatTest` pins the ACF↔Alpine attribute filter so it can't silently narrow back to `x-`-only).
- **Keep output pristine.** `composer test` must stay green *and notice/deprecation-free* for code you touch. PHPUnit 12 deprecates **all** doc-comment metadata — use attributes: `#[DataProvider('method')]` (static provider), `#[RunInSeparateProcess]` + `#[PreserveGlobalState(false)]`, etc. Use `createStub()` (not `createMock()`) for objects you only stub return values on, or PHPUnit 12 emits a "no expectations configured" notice.
- **JS in `assets/`** has a Node tier: `tests/js/`, `node:test`, jsdom, jQuery 3.7.1 and jQuery UI 1.14 as WordPress ships them (ADR 0011), run by hand: CI does not run it. A script that runs in the editor needs a contract test for what it costs, not only for what it does: count the calls it makes while the page is idle and while a large DOM changes. `package-lock.json` is git-ignored for the same reason as `composer.lock`.
- **JS embedded in PHP** (admin-footer shims etc.) has no JS runtime here — assert against the emitted source string, the same way the sibling `acf_input_admin_footer` test does.

## Per-PR conventions

- **CHANGELOG.md**: every behavior-affecting PR adds an entry under `## [Unreleased]` with [Keep a Changelog](https://keepachangelog.com/) categories (`### Added`, `### Changed`, `### Deprecated`, `### Removed`, `### Fixed`, `### Security`). The release workflow relies on this.
- **README.md coverage**: a PR that adds a CLI command, a public class, or a
  public method updates `README.md` in the same PR. The changelog records that
  something changed; the README is where a consumer finds out the thing exists
  at all. An undocumented feature is not merely undocumented — it is
  re-implemented by hand in a theme, because the package did not appear to
  offer it. Two commands and four classes went missing this way before the rule
  existed (#112). Where a feature needs more than ~20 lines to explain, the
  README gets the short entry plus a pointer, and the depth goes in `docs/`.
  Command tables are the enforcement mechanism worth copying: a missing row is
  visible, a missing paragraph is not.
- **Squash-merge PRs** into `main` so the merge commit subject ends with `(#N)`. The auto-release workflow scrapes `(#N)` suffixes from `git log <prev_tag>..<tag>` to assemble the release's Pull Requests section. Merge commits without the suffix won't show up.
- **Stacked PRs**: when a PR depends on another, target the parent branch (not main). After the parent merges, GitHub auto-retargets — but if `--delete-branch` runs on the parent merge, the child PR auto-closes (chicken-and-egg, recovery requires recreating the deleted branch). Either skip `--delete-branch` until the whole stack lands, or retarget the child to `main` *before* merging the parent.

## Feature flags & breaking changes

New behavior that changes rendered output, admin behavior, or anything a consumer could be surprised by ships **behind a `StarterBase` flag, default off** — never on by default. The library stays backwards-compatible; projects opt in.

- **Pattern.** Declare `protected bool $feature_name = false;` on `StarterBase` (grouped with related flags, docblock stating *what it changes* and *why it's opt-in*), then gate the wiring inside the relevant `registerXxxHooks()` method: `if ( $this->feature_name ) { add_action( … ); }`. Cover both branches (off → not wired, on → wired) in the matching `RegisterXxxHooksTest`. Examples: `$security_headers`, `$wpml_block_override`.
- **Breaking changes are allowed — but only this way.** A breaking or behavior-changing change may land *provided* it's behind such a flag and defaults to off, so existing consumers are unaffected until they flip it. No silent behavior changes on upgrade.
- **Opinionated defaults live downstream.** The `wordpress-base` project template enables these flags (`true`) in its own `Base` — that's where Porta Design's best-practice config is expressed, not in the library defaults.
- **Approved exception:** `$seo_canonical_pagination` defaults `true`, not `false`. The owner reviewed it explicitly because `Pagination::append()` is idempotent and reads the site's own pagination base — on a site whose listings are real post-type archives the filter re-derives the identical canonical, so flipping the default changes nothing there. This is a named exception to the rule above, not a case of the rule being skipped.
- **Approved exception:** `$disable_author_archives` defaults `true`, not `false`. The owner reviewed it explicitly against a fleet audit: across the 26 projects on this kit, **none has a working author archive** — two route `is_author()` but neither ships the `author.twig` its branch points at, no theme anywhere links to an author URL, and the one project with an `Author` class reads a taxonomy rather than users. Default-off would have been safe and useless, because the sites carrying the open URL are the ones nobody looks at, and they are exactly the ones that would never flip it. Note that `$block_author_enumeration` (1.4.0) and `$disable_author_sitemap` (1.8.0) also default `true` — they predate this rule, which landed 2026-06-10, one day after 1.8.0, so they are not precedent for skipping it. This is a named exception to the rule above.
- **Approved exception:** `$seo_suppress_plugin_breadcrumb` defaults `true`, not `false`. The owner reviewed it explicitly: a page carrying two `BreadcrumbList` nodes hands a crawler a choice, and the plugin's copy is measurably the worse one — it cannot see the trail the theme built, so on a Czech site it opens with an English `Home` while the page shows `Úvod`. What makes default-on acceptable here rather than merely convenient is that the suppression defers to the plugin's own "Enable Breadcrumbs" switch wherever that switch exists, so those sites get the list back from wp-admin. On a site without it — AIOSEO only keeps it where breadcrumbs were switched off before the setting was deprecated — the escape hatch is the flag itself. This is a named exception to the rule above.

- **Approved exception:** `Helpers::formatAnnouncement()` sanitises its `text`
  with `wp_kses()` unconditionally — no flag. The owner reviewed it explicitly.
  The same allow-list already runs at save time via
  `acf/update_value/type=wysiwyg`, so for content written through the ACF UI
  this is a no-op, measured byte-for-byte against a live site's announcement;
  and the double pass is idempotent, verified across eight shapes including
  entities, malformed markup and already-encoded `&lt;script&gt;`. What it
  actually changes is content written by the paths that bypass ACF — WP-CLI, a
  SQL import, a migration script, a revision restore, a WPML copy — and only
  where that content carries markup outside the editor list. Default-off would
  have been safe and useless for the same reason `$disable_author_archives` was:
  the sites carrying unsanitised imported text are precisely the ones nobody
  would think to flip a flag on, and the bar renders this field through
  `x-html`. A project that needs the raw value back overrides the
  `announcement` context in its own `Base`. This is a named exception to the
  rule above, not a case of the rule being skipped.

- **Approved exception:** `Helpers::getEditorAllowedHtml()` permits `target`
  (restricted to `_blank`/`_self`) and `aria-label` on `<a>` unconditionally —
  no flag. The owner reviewed it explicitly. The change is strictly permissive:
  nothing that rendered before stops rendering, and no tag or attribute
  previously allowed was removed (verified mechanically — 28 tags before and
  after, nothing lost). What makes default-on right here rather than merely
  convenient is *which way the old behaviour fails*: this list runs at SAVE
  time, so an editor who typed `target="_blank"` was not seeing it ignored at
  render, they were **losing it from the database**, silently, with no error.
  A default-off flag would leave that data loss running on every site that did
  not flip it — and nobody flips a flag for a bug they cannot see. `target`
  carries a wp_kses value restriction rather than a bare `true`, so `_top`,
  `_parent` and named browsing contexts stay refused. This is a named exception
  to the rule above, not a case of the rule being skipped.

- **Approved exception:** AVIF encoding honours `timber_kit_resizer_target_quality`
  unconditionally — no flag. The owner reviewed it explicitly. The old
  behaviour was a defect that failed invisibly: a site that set quality 80
  shipped quality-20 pixels, and a site on the default shipped the coder's
  default, with no error anywhere. A default-off flag would keep that running
  on every site that did not flip it, and nobody flips a flag for a defect they
  cannot see. Nothing changes until a site clears its image cache. The
  package default quality drops from 100 to 80 in the same release, because
  honouring 100 would make AVIF about 25x larger on every site that sets none.
  JPEG and WebP, which always honoured the value, drop to 80 with it: the owner
  chose one constant over a per-format default that needs hook detection. The
  quality cache key keeps quality 100 as its only unsuffixed path, so sites that
  already set 80 keep their `-q80` URLs. This is a named exception to the rule above, not a case of the rule being
  skipped.

- **Approved exception:** the crop anchor of a `|resizer` tuple (`top`, `bottom`,
  `left`, `right`) is honoured unconditionally — no flag, released as a bug fix
  (#270). The owner decided it explicitly. The old behaviour was a defect in
  documented API that failed invisibly: every anchor returned the centre crop,
  byte for byte, and only the cache directory name carried the anchor. A
  default-off flag would keep that running on every site that did not flip it.
  What bounds it: `center` and `crop` keep the old encoder path and stay
  pixel-identical, so only anchored derivatives change, and only after a site
  clears or regenerates its image cache. This is a named exception to the rule
  above, not a case of the rule being skipped.

- **Approved exception:** the social image bridge changed what it does **under
  the existing `$social_image_bridge` flag**, with no second flag. The owner
  reviewed it explicitly. The rule above governs new behaviour arriving behind a
  flag; this is a change to behaviour a consumer had already opted into, and the
  old behaviour was the defect. AIOSEO's Yoast importer writes an image source
  onto every post it imports, and the bridge read any source as an editor's
  choice, so a migrated post whose source was `content` rendered no `og:image`
  at all; separately, `twitter:image` resolved on its own path and showed a
  different picture. Measured downstream: 164 posts with no `og:image`, 147 with
  two pictures. A default-off flag would have left both running on every site
  that did not flip it, and nobody flips a flag for a tag they cannot see — the
  same reasoning as `$disable_author_archives` above. What bounds it: an image
  an editor chose in the plugin's own panel is still never touched, on either
  network and through AIOSEO's global source as well as the per-post one; a
  source the code cannot name defers; and the bridge still switches off. This is
  a named exception to the rule above, not a case of the rule being skipped.

- **Approved exception:** the `yaml_parse` and `t` Twig filters and the
  `{% trans %}` tag left with `parisek/twig-common` — no flag. The owner
  confirmed that no project in the fleet uses them, so a flag would protect
  nobody; `uniqueId()` stays, now owned by the kit (ADR 0010). This is a named
  exception to the rule above, not a case of the rule being skipped.

- **Approved exception:** `$wpml_theme_domain_authoritative` defaults `true`,
  not `false`. The owner reviewed it explicitly: the theme's translation file
  in git has priority over WPML String Translation. The default has been on
  since 1.26.0 and no project overrides it, but until the WPML 5 fixes it
  excluded nothing, so it takes effect on every WPML site for the first time.
  Default-off would be the harmful state, for the same reason as
  `$disable_author_archives`: a stale String Translation value beating the
  `.po` is invisible, and nobody flips a flag for a problem they cannot see.
  What bounds it: it touches only the theme's own text domain, persists
  nothing, and a project that manages theme strings in String Translation sets
  it to `false` in its `Base`. This is a named exception to the rule above,
  not a case of the rule being skipped.

- **Approved exception:** a WPForms `post_object` field renders when a template
  prints it (`LazyFormEmbed`, #92) — no flag. The owner reviewed it explicitly
  and calls the eager render a defect: `formatFields( 'option' )` rendered the
  options-page form on every request, so WPForms loaded five render-blocking
  stylesheets on pages that print no form. A default-off flag would leave that
  cost on every site that does not flip it, and nobody flips a flag for
  stylesheets they cannot see — the same reasoning as
  `$disable_author_archives`. What bounds it: the value is deferred only for a
  published WPForms form with decodable form data and an active plugin, so
  every other case keeps the old string; Contact Form 7 stays eager; and a
  survey of the downstream themes found only `{% if %}`, `|raw` and
  pass-through on such a field. The return type still changes, so the entry
  in `CHANGELOG.md` leads with the breaking note. This is a named exception to
  the rule above, not a case of the rule being skipped.

- **Approved exception:** `$remove_wpml_generator` defaults `true`, not
  `false`. The owner reviewed it explicitly and accepted the output change on
  upgrade. The tag it removes, `<meta name="generator" content="WPML ver:…">`,
  serves no visitor and tells a scanner the exact WPML build, and WPML ships
  security fixes often. It is the WPML twin of `$remove_wp_generator`, which
  predates the rule and is also on. A site that wants the tag back sets the
  flag to `false`. This is a named exception to the rule above, not a case of
  the rule being skipped.

- **Approved exception:** `Helpers::videoCodecs()` derives codecs for H.264,
  HEVC and WebM with **no flag**. The owner reviewed it explicitly in a session
  on 2026-09-29 and accepted the output change on upgrade. Before this change
  only AV1 in MP4 got a value, so the rest rendered a plain `video/mp4` and the
  browser could not choose between variants. A flag would leave every project on
  that state, and the projects that would miss it are the ones nobody audits.
  The change reaches a page only where a template already composes `codecs` into
  the `<source>` type: across the 26 projects on this kit, 13 render video and 6
  compose `codecs`. What bounds it: the parser returns `null` when it cannot derive
  an exact value, and a template that ignores `codecs` renders as before. The
  known cost is a file whose `avcC` or `hvcC` describes a stream that is not there.
  A browser then skips that source. A project fixes it by re-encoding the file.
  The cache carries a version prefix, so old entries are read again without a
  migration. This is a named exception to the rule above, not a case of the rule
  being skipped.

- **Approved exception:** `$acf_key_rows_repair_on_translation` defaults
  `true`, not `false`. The owner decided it directly, in a working session on
  2026-12-04, as a bug fix. Translations delivered by WPML's Advanced
  Translation Editor were measured carrying values without their `_<name>`
  key row (166 values on one site), and `Helpers::formatFields()` does not
  return such a value, so content disappears with no error. Default-off would
  be safe and useless for the same reason as `$disable_author_archives`:
  nobody flips a flag for a defect they cannot see. What bounds it: it runs
  once per finished translation job, never on a page request; it only adds a
  key row ACF itself writes on a save, taken from the field groups matched to
  that post; it never changes an existing row; it is a no-op without WPML or
  ACF. A project opts out with `false` in its `Base`. This is a named
  exception to the rule above, not a case of the rule being skipped.

- **Approved exception:** `$breeze_skip_server_headers` defaults `true`, not
  `false`. The owner decided it directly, in a working session. Measured on a
  fleet audit: 80 of 86 sibling projects keep security headers in `.htaccess`
  and run Breeze, and 9 of the 36 live sites that answered the probe serve a
  doubled header on a cache hit. Default-off would be safe and useless: the
  sites carrying the doubled header are the ones nobody flips a flag on. The
  names follow `$security_headers`. Off: the kit drops the managed set without
  `Permissions-Policy`. On: it drops nothing, because PHP then sends them and
  Breeze's replay is the only way they reach the visitor. What the default
  changes is the list Breeze saves, and only where a header the server already
  sends was being sent twice. The one loss case is a PHP plugin that sends one
  of the six names while the server does not. The
  `timber_kit_breeze_server_headers` filter removes the name from the list, and
  `$breeze_skip_server_headers = false` turns the feature off. This is a named
  exception to the rule above, not a case of the rule being skipped.

- **Approved exception:** `$seo_not_found_title` defaults `true`, not `false`.
  The owner decided it directly, in a working session on 2026-10-26. Measured
  downstream: every one of 19 live sites on this kit that run an SEO plugin
  without a 404 title format printed `   Page not found` with no site name, and
  the one site on a plugin that writes its own 404 title was correct.
  Default-off would be safe and useless for the same reason as
  `$disable_author_archives`: the broken title is invisible, and nobody flips a
  flag for a defect they cannot see. What bounds it: it acts only on a 404, and
  only on a title with whitespace at either end, so a title any plugin wrote on
  purpose passes through; the replacement is core's own, in the site's
  language. Set the flag to `false` to keep the plugin's value. This is a named
  exception to the rule above, not a case of the rule being skipped.

- **Approved exception:** `$wpforms_local_captcha_off` defaults `true`, not
  `false`. The owner decided it directly, in a working session on 2026-10-27.
  A CAPTCHA key is bound to the production domain, so on a local install the
  WPForms widget cannot pass, and its script from the provider's domain failed
  every local screenshot capture of a page with a form on a downstream project.
  The fix had to reach every project: `wp-config.php` is git-ignored, so a
  constant there reaches only one machine. What bounds it: it acts only where
  `wp_get_environment_type()` is `local`, so staging and production keep their
  provider; a non-empty `WPFORMS_CAPTCHA_PROVIDER` always wins; nothing is
  written to the database. Set the flag to `false` to keep the saved provider.
  This is a named exception to the rule above, not a case of the rule being
  skipped.

## Architecture decisions (ADRs)

Significant decisions live in `docs/adr/` — the only tracked subtree under the
otherwise git-ignored `docs/`. See `docs/adr/README.md` for the template and index.

- Record **sparingly** — only when a decision is (1) hard to reverse, (2) surprising without context, and (3) the result of a real trade-off. Most changes warrant none.
- Propose and get a yes **before** writing one. Don't auto-create.
- One file per decision, `NNNN-kebab-title.md`, sequential and permanent (never renumber/reuse).
- Structure is the Nygard triad: `## Context` / `## Decision` / `## Consequences`. No status line.
- To reverse a past decision, write a new ADR linking back — don't edit the old one.
- The ADR lands in the **same PR** as the work it describes — a merge gate, not a follow-up.
- Citing a sibling repo's ADR: **always qualify it with the repo** — `tailwind-base ADR-0007`, never a bare `ADR 0007`. Numbering spaces are per-repo.
- Every ADR belongs in the index in `docs/adr/README.md`; `composer adr` (and CI) enforces it.

## Release process — DO NOT bypass

Two GitHub Actions automate releases. **Never stamp + tag manually** unless the workflow is broken:

1. Trigger **Stamp Release** workflow (Actions tab → workflow_dispatch → enter `X.Y.Z` without `v` prefix).
2. The workflow validates input, requires non-empty `[Unreleased]` content, runs full `phpunit` + `phpstan` as guards, stamps `[Unreleased]` → `[X.Y.Z] - DATE` (UTC, leaves a fresh empty `[Unreleased]` on top), commits "Release X.Y.Z", tags `vX.Y.Z`, pushes both.
3. Tag push auto-triggers `release.yml`, which extracts the matching CHANGELOG section, derives the merged-PR list, and creates the GitHub Release with the standard structure (`## What's Changed` / `## Pull Requests` / `**Full Changelog**: <compare link>`).
4. **Latest** badge is auto-set only when the new tag is the highest semver — back-dated patch tags (e.g. `v1.3.1` after `v1.4.0` exists) won't steal it.

If you ever need to back-fill a missing GitHub Release for an older tag manually: use `gh release create vX.Y.Z --latest=false`, otherwise it will steal the Latest badge. Then `gh release edit v<highest> --latest` to restore.

## Testing notes

- **Integration tier** (`tests/Integration/`, `phpunit.integration.xml`): real
  WordPress 7.1.1 and a real database, each test rolled back. A test belongs
  here only when the interaction with WordPress is the thing under test: a REST
  controller's own `WP_Query`, the main query, a core registry such as
  `WP_Site_Health::get_tests()`. Logic stays in the unit suite. Keep the tier
  small; each test boots the kit with `bootKit()`. Database from
  `TIMBERKIT_TEST_DB_{HOST,NAME,USER,PASSWORD}`; the installer drops every
  `wptests_` table, so use a database you can lose. `@expectedDeprecated`
  annotations do not work (PHPUnit 12); call `setExpectedDeprecated()`.
- **WPML tier** (`tests/Wpml/`, `phpunit.wpml.xml`, `composer test:wpml`): real
  WPML 5 and 6 in two pinned profiles. Local only, because the plugins are
  commercial: run it by hand when you change code that calls WPML. Setup in
  README § WPML suite. **A new WPML hook in `src/` gets a case in
  `tests/Support/Wpml/WpmlContract.php` or a test in `tests/Wpml/`.** Give a
  test of a guard or a repair a control run without it. Without one, a request
  that broke early looks like a working guard.
- **WPML in unit tests:** use `Tests\Support\Wpml\FakeWpml`, not a hand-written
  answer. `WpmlContract` runs against the fake and against real WPML. Real WPML
  decides: change the fake, never the assertion. Mock a hook by hand only for an
  answer that WPML gives in a broken state, or to assert the exact arguments.
- **Known defect:** when real WPML shows a kit defect, keep the assertion and
  wrap it in `KnownKitDefect::knownKitDefect()`. The test reports as incomplete
  and fails once the defect is fixed.
- **CI AVIF encoder:** the Unit job's ImageMagick cannot write AVIF, so
  `EncoderQualityTest` skips its AVIF cases there. The `AVIF encoder` job
  installs libheif with an AV1 encoder and sets `TIMBERKIT_REQUIRE_AVIF_ENCODER`,
  which turns that skip into a failure.
- Tests use `Brain\Monkey` to mock WordPress functions. **Function definitions persist across tests in the same run** (Brain\Monkey resets call expectations but not function existence). So `function_exists('xxx')` returns `true` for the rest of the suite once any earlier test has mocked `xxx` — designing tests that exercise `function_exists`-fail paths is unreliable. Document such guards by inspection instead.
- The `WP_Term` / `WP_Post` stubs use `#[\AllowDynamicProperties]` mirroring WP core, so tests can hydrate arbitrary properties via the constructor without PHP 8.2+ deprecations.
- Property tests (`tests/Property/`) are isolated from Brain\Monkey by convention — they target pure functions only. If a property test needs a WP/ACF stub, add it as a plain `function_exists`-guarded function to `tests/bootstrap.property.php` rather than reaching for `Functions\when()`. The Property suite uses its own `phpunit.property.xml` config because Brain\Monkey's Patchwork raises "DefinedTooEarly" if WP function stubs live in the shared `tests/bootstrap.php`. CI pins `ERIS_SEED` to the Actions run ID (`github.run_id`); reproduce a failing build locally with `ERIS_SEED=<actual-run-id-integer> composer test:property`.

## Style

- Tabs for indentation in PHP (matches WordPress coding style baseline). Spaces in YAML.
- No emojis in code, comments, or commits unless the user explicitly asks.
- Comments should explain *why*, not *what*. Avoid changelog-style comments referencing specific tasks/PRs (those rot).
- When fixing review feedback that suggests a change which would break an unrelated integration (e.g. `instanceof WP_Post` would regress `Timber\MenuItem`), don't blindly apply — find the layered fix that satisfies the concern without the regression.

- **Approved exception:** `search_post_type_filter()` acts on the main query only,
  and is hooked only when `$disable_search` is `false` (#210). No flag. The owner
  reviewed it explicitly. The old behaviour was a defect that failed silently: the
  filter rewrote `post_type` on every `WP_Query` with a search term, so the block
  editor's Parent picker (`/wp/v2/pages?search=`) listed posts instead of pages and
  its media picker (`/wp/v2/media?search=`) found nothing. Measured on one project:
  24 posts for 0 pages before, 65 pages after; 0 media results before, 20 after.
  A default-off flag would keep that running on every site that did not flip it, and
  nobody flips a flag for a defect they cannot see. A frontend `/?s=` request is
  unchanged, because it is the main query. The kit disables the frontend search by
  default, so on most sites the filter is no longer hooked at all. A grep of theme
  PHP in the 26 projects on this kit found no secondary search query that relied on
  the rewrite. Plugin code was not audited. A theme that did rely on it must pass
  `post_type` itself. This is a named exception to the rule above, not a case of
  the rule being skipped.
