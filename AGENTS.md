# AGENTS

Concise guidance for coding agents. **Do not turn this file into a manual.**

## Product

WordPress plugin: large set of Gutenberg blocks and related editor/settings UI (`GhostKit_*` classes).

## Stack

- PHP, WPCS
- React + `@wordpress/scripts`, SCSS
- Blocks and editor code: `gutenberg/`; PHP services: `classes/`; admin/settings as structured in repo; `build/` is compiled.

## Rules

- Prefer minimal, localized changes; match existing Ghost Kit patterns.
- WordPress: sanitize/escape; verify nonces and capabilities for privileged flows.
- Confirm script names in `package.json` before running builds or linters.

## Tests

- Ghost Kit Pro's CI runs these E2E specs with Pro active (`CORE=true`, this repo as its `core-plugin` submodule). A test that asserts what free shows without Pro must skip itself when `process.env.CORE` is set.
- A locator must still find the same element when Pro adds content. Pro adds icon packs, so the icon picker's pack filter becomes a select, and its `<option>` elements match `getByRole('option')` before the grid does.

## Commands

- Use `pnpm run build:if-needed` before focused checks after changing asset sources.
- Run `pnpm run check:phpunit --filter BreakpointsCssTest` or
  `pnpm run check:playwright --project=chromium breakpoints.spec.js` while iterating.
- Run `pnpm run check:phpcs` for PHP coding standards. It uses compatible host PHP
  and Composer dependencies when available, with Docker as a fallback.
- Run `pnpm run play` for visual QA. It activates the actual Ghost Kit checkout
  in SQLite-backed WordPress Playground. Use the MariaDB checks for database behavior.
- Orb setup installs only Ghost Kit. Run `.agents/setup ghostkit-pro` before working in `../repos/ghostkit-pro`.
- In Linux orbs, repeat focused checks directly. The toolkit restores a clean database on its own site. Prefix a check with `NK_CHECK_FRESH=1` to remove that site and run once on a fresh one. Keep `pnpm run env:start` for manual development.

## CI

`pnpm run ci:local` is the gate before a pull request. It runs the build, the
linters, PHP coding standards, PHPUnit, and all Playwright tests. PHPUnit and
Playwright take turns on one disposable MariaDB site. GitHub runs the focused
Changelog check on pull requests that change the readme or its check.

A `v*` tag runs the same checks on GitHub, with the previous WordPress version and
WordPress trunk added, and deploys to WordPress.org only when they pass. A trunk
failure does not block the deploy. After any other failure the release is not
out: rerun a flaky failure with `gh run rerun <run-id> --failed`, and release a
real fix as a new version.

## WordPress.org changelog

Keep full release notes in `CHANGELOG.md`. Run `pnpm run changelog:trim` after adding
release notes to `readme.txt`. It keeps whole recent releases under the 4,950-word
target and preserves the archive link. The newest release can use the full
5,000-word WordPress.org limit, including the link. `pnpm run lint:readme` checks
the public section before publication. Keep patch release notes in the archive
linked from the readme before trimming them.
