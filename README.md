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

Run `npm ci` and `npm run build` in a fresh checkout. Git tracks the sources.
Both `npm run zip` and `npm run build:prod` regenerate translations and assets, then check the release archive.

### Development Commands

```bash
# Start development with file watcher
npm run dev

# Build for development
npm run build

# Build for production (with zip file)
npm run build:prod
```

### Code Quality

```bash
# Linting
npm run lint:php    # Check PHP code
npm run lint:js     # Check JavaScript code
npm run lint:css    # Check CSS code

# Auto-fixing
npm run format:php  # Fix PHP code
npm run format:js   # Fix JavaScript code
npm run format:css  # Fix CSS code
```

### Testing

1. [Install Docker](https://www.docker.com/) on your machine
2. Start the server:
   ```bash
   npm run env:start
   ```
3. Run tests:
   ```bash
   npm run test:e2e    # End-to-end tests
   npm run test:unit   # Unit tests
   ```

The main checkout is served on the usual 8888 (development) and 8889 (tests). A linked
`git worktree` gets its own pair derived from its path, so several branches can run side by
side; `npm run env:ports` prints where the current checkout is served.

## License

This project is licensed under the GPL-2.0-or-later License - see the [LICENSE](LICENSE.txt) file for details.

## Changelog notes

See [Changelog notes](.changeset/README.md) for adding and previewing notes for future releases.
