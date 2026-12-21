<h1 align="center">
  <a href="https://www.ghostkit.io/">
	<img src="https://www.ghostkit.io/wp-content/uploads/2023/11/ghostkit-favicon.svg" height="40" alt="Ghost Kit - Page Builder Blocks">
  </a>
</h1>

<p align="center">
  <a href="https://wordpress.org/plugins/ghostkit/"><img alt="WordPress Plugin Version" src="https://img.shields.io/wordpress/plugin/v/ghostkit"></a>
  <a href="https://wordpress.org/plugins/ghostkit/"><img alt="WordPress Plugin Rating" src="https://img.shields.io/wordpress/plugin/rating/ghostkit"></a>
  <a href="https://wordpress.org/plugins/ghostkit/"><img alt="WordPress Plugin Downloads" src="https://img.shields.io/wordpress/plugin/dt/ghostkit"></a>
  <a href="https://github.com/nk-crew/ghostkit/blob/master/LICENSE"><img alt="License" src="https://img.shields.io/github/license/nk-crew/ghostkit"></a>
</p>

<p align="center">Create sophisticated WordPress websites with advanced blocks, motion effects, and powerful extensions.</p>

<p align="center">
  <a href="https://www.ghostkit.io/">Website</a> &nbsp; <a href="https://www.ghostkit.io/docs/">Documentation</a> &nbsp; <a href="https://wordpress.org/plugins/ghostkit/">WordPress Plugin</a> &nbsp; <a href="https://www.ghostkit.io/pricing/">Pro Version</a>
</p>

## Overview

Ghost Kit enhances the WordPress editing experience with a comprehensive collection of blocks and extensions. Key features:

- 🧱 25+ Advanced Blocks
- ⚡ Motion Effects & Animations
- 🎨 Typography & Color Customization
- 📱 Responsive Design Tools
- 🛠️ Extended Core Blocks
- 📝 Rich Content Formatting

## Development

### Prerequisites

- PHP >= 8.3
- Node.js 22 LTS, at least 22.22.2
- Composer >= 2.0

### Getting Started

Install [pnpm](https://pnpm.io/installation), then run `pnpm install` and `pnpm run build` in a fresh checkout. Git tracks the sources.
Both `pnpm run zip` and `pnpm run build:prod` regenerate translations and assets, then check the release archive.

### Development Commands

```bash
# Start development with file watcher
pnpm run dev

# Build for development
pnpm run build

# Build for production (with zip file)
pnpm run build:prod
```

### Code Quality

```bash
# Linting
pnpm run lint:php    # Check PHP code
pnpm run lint:js     # Check JavaScript code
pnpm run lint:css    # Check CSS code

# Auto-fixing
pnpm run format:php  # Fix PHP code
pnpm run format:js   # Fix JavaScript code
pnpm run format:css  # Fix CSS code
```

### Testing

Use Node.js 22 on macOS or Linux for the local checks.
Install [Docker](https://www.docker.com/) and run `pnpm exec playwright install chromium`.
Build the plugin assets before running a focused check in a fresh checkout or after
changing an asset source.

```bash
pnpm run build:if-needed
pnpm run check:phpunit --filter BreakpointsCssTest
pnpm run check:playwright --project=chromium breakpoints.spec.js
pnpm run check:phpcs
pnpm run ci:local
```

PHPUnit and Playwright create and clean up their own WordPress and MariaDB site.
`ci:local` builds and verifies the release archive, runs the linters, then runs
PHPCS, PHPUnit, and the full Playwright suite in sequence. PHPCS uses the host
when PHP and the installed Composer dependencies match the test environment.
It uses Docker otherwise.

Run `pnpm run play` for visual QA in WordPress Playground with the current
Ghost Kit checkout active. Stop it with Ctrl+C. Playground uses SQLite,
so use the Docker checks to verify database behavior.

Run `pnpm run env:start` for a persistent development site.
The main checkout is served on the usual 8888 (development) and 8889 (tests). A linked
`git worktree` gets its own pair derived from its path, so several branches can run side by
side; `pnpm run env:ports` prints where the current checkout is served.

## License

This project is licensed under the GPL-2.0-or-later License - see the [LICENSE](LICENSE.txt) file for details.

## Changelog notes

See [Changelog notes](.changeset/README.md) for adding and previewing notes for future releases.
