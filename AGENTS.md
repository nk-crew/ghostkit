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

Defined in `package.json` (e.g. `npm run dev`, `npm run build`, lint, env, e2e). Use those exact names.

## CI

`npm run ci:local` is the gate before a pull request. It runs the build, the
linters, PHPUnit, the PHP coding standards, and the E2E suite. Pull requests and
pushes to `master` run nothing on GitHub, so nothing else repeats these checks
before a merge.

A `v*` tag runs the same checks on GitHub, with the previous WordPress version and
WordPress trunk added, and deploys to WordPress.org only when they pass. A trunk
failure does not block the deploy. After any other failure the release is not
out: rerun a flaky failure with `gh run rerun <run-id> --failed`, and release a
real fix as a new version.

## WordPress.org changelog

Keep full release notes in `CHANGELOG.md`. Run `npm run changelog:trim` after adding
release notes to `readme.txt`. It keeps whole recent releases under the 3,000-word
target and preserves the archive link. The newest release can use the full
5,000-word WordPress.org limit, including the link. `npm run lint:readme` checks
the public section before publication. Keep patch release notes in the archive
linked from the readme before trimming them.
