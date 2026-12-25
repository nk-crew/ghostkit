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

Pass arguments to a script without `--`: pnpm hands `--` on to the script, and PHPUnit
then reads `--filter` as a file name. Times are from an Amp orb with warm caches.

- Use Node 26 and pnpm. For a fresh worktree, `npm exec --package=@nk-crew/plugin-toolkit -- nk-worktree-setup --no-env` installs dependencies from the checkout's lockfile. Omit `--no-env` to also start WordPress.
- `pnpm install` takes under a second when nothing changed and about 10 s into an
  empty `node_modules`.
- Use `pnpm run build:if-needed` before focused checks after changing asset sources.
  It returns at once when the build is current; a full build takes 5 to 10 s.
- Run `pnpm run check:phpunit --filter BreakpointsCssTest` (about 10 s) or
  `pnpm run check:playwright --project=chromium breakpoints.spec.js` (about 12 s) while
  iterating. The whole PHPUnit suite also takes about 10 s; all Playwright specs take 3 to 4.5 min,
  or 2 to 3 min with `pnpm exec nk-check playwright --shards=2`.
- Keep PHPUnit on 9.6 while tests use WordPress's `test-*.php` filenames. PHPUnit 12 expects filenames to match the test classes and discovers no tests here.
- Run `pnpm run check:phpcs` (about 2 s) for PHP coding standards. It uses compatible host PHP
  and Composer dependencies when available, with Docker as a fallback.
- Run `pnpm run check:phpstan` (about 3 s when cached, 10 s when not) for PHP static analysis. It needs host PHP.
  `phpstan-baseline.neon` holds the errors from when it was introduced: fix a new one instead of
  adding it, and delete an entry with the code it was about.
- `pnpm run lint` takes 1 to 3 s and `pnpm run build:prod` about 10 s.
- A check starts a new WordPress site when there is none, such as after a failed check
  or with `NK_CHECK_FRESH=1`: add 30 to 60 s. The first check in a new orb also builds the
  wp-env images and can take up to 25 min on a slow network. Both print
  `Waiting for wp-env` every 30 s while they work.
- Run `pnpm run play` for visual QA; it is ready in about 10 s. It activates the actual Ghost Kit checkout
  in SQLite-backed WordPress Playground. Use the MariaDB checks for database behavior.
- Orb setup installs only Ghost Kit. Run `.agents/setup ghostkit-pro` before working in `../repos/ghostkit-pro`.
- In Linux orbs, repeat focused checks directly. The toolkit restores a clean database on its own site. Prefix a check with `NK_CHECK_FRESH=1` to remove that site and run once on a fresh one. Keep `pnpm run env:start` for manual development.

## CI

`pnpm run ci:local` is the gate before a pull request. It runs the build, the
linters, PHPStan, PHP coding standards, PHPUnit, and all Playwright tests, in 2.5 to 3.5 min on an
otherwise idle 4-core machine. Playwright runs in two shards, each on its own disposable
MariaDB site. GitHub runs the focused
Changelog check on pull requests that change the readme or its check.

A `v*` tag runs the same checks on GitHub, with the previous WordPress version and
WordPress trunk added, and deploys to WordPress.org only when they pass. A trunk
failure does not block the deploy. After any other failure the release is not
out: rerun a flaky failure with `gh run rerun <run-id> --failed`, and release a
real fix as a new version.

GitHub jobs do not use wp-env. `.github/wordpress/start.sh` serves WordPress from the
runner in seconds: three sites per Playwright job, one for each worker (`E2E_SITES`).
A spec file can run in several workers at once, so a test that needs what an earlier one
saved belongs in a `describe` with `mode: 'serial'`, which also retries them together. The
Caches workflow saves dependencies and built assets on `master`, where a tag can read them;
the release archive is built from scratch.

## WordPress.org changelog

Keep full release notes in `CHANGELOG.md`. Run `pnpm run changelog:trim` after adding
release notes to `readme.txt`. It keeps whole recent releases under the 4,950-word
target and preserves the archive link. The newest release can use the full
5,000-word WordPress.org limit, including the link. `pnpm run lint:readme` checks
the public section before publication. Keep patch release notes in the archive
linked from the readme before trimming them.
