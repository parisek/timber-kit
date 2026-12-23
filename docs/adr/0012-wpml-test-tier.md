# 0012. Test against real WPML locally and hold the CI fake to its contract

## Context

Much of the kit exists because of how WPML behaves: the block override, the menu
sync guard, the translation job fields, the ACF key rows, the theme domain. The
unit suite answered WPML's hooks by hand, in 18 test files, each with its own
idea of the answer. Such a test passes when the idea is wrong, and keeps passing
when a WPML release changes the answer.

WPML 6.0 made this concrete. Nobody could say from the test suite whether the kit
works with it.

WPML, String Translation, ACFML and ACF Pro are commercial. This repository is
public.

## Decision

Two layers.

1. **Real WPML, local only.** `tests/Wpml/` boots WordPress with the four plugins
   and runs the kit against them. `tests/Wpml/plugins.lock` pins two profiles,
   `wpml5` and `wpml6`. The copies live outside the repository.
   `composer test:wpml` runs both profiles at the same time.
2. **One fake, in CI.** `FakeWpml` answers WPML's hooks in the unit suite.
   `WpmlContract` is one set of assertions that runs against the fake and against
   real WPML. Real WPML decides what is right.

WPML 4.9 is not tested. It is deprecated.

The tier uses MariaDB, not SQLite. The menu guard depends on InnoDB transactions,
and WPML calls MySQL functions that SQLite does not have.

Rejected alternatives:

- **Better mocks only.** All of it runs in CI, but a wrong mock still passes.
- **Real WPML in GitHub Actions.** It covers every pull request, but it puts
  commercial plugins and their secrets into the CI of a public repository.

## Consequences

- CI does not notice when a pull request breaks the kit on real WPML. The person
  who changes such code runs `composer test:wpml`. `AGENTS.md` and
  `CONTRIBUTING.md` say so.
- A new WPML release needs a new pin and a run. Until then the suite proves
  nothing about it.
- The contract covers the post, language and URL calls it lists. Taxonomies and a
  domain per language are not in it. A new WPML hook in `src/` needs a case in
  the contract or a test in `tests/Wpml/`.
- A green run is not full coverage. These calls have no test against real WPML:
  `icl_register_string`, `icl_t`, `$sitepress->language_url()`,
  `get_translatable_documents()`, `wpml_user_can_translate` and the removal of
  the generator tag.
- The first runs found a defect: the menu guard does not cover the Menus tab of
  WPML 5.4 (see the note in [ADR 0009](0009-wpml-menu-sync-read-only.md)).
