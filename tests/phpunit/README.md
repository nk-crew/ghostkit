# Ghost Kit PHPUnit tests

These tests use the WordPress test framework with MariaDB in Docker.

```bash
npm run build:if-needed
npm run check:phpunit
npm run check:phpunit -- --filter BreakpointsCssTest
```

The local check starts and removes its own WordPress site. Run `npm run ci:local`
before opening a pull request.
