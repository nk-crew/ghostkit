# Ghost Kit PHPUnit tests

These tests use the WordPress test framework with MariaDB in Docker.

```bash
pnpm run build:if-needed
pnpm run check:phpunit
pnpm run check:phpunit --filter BreakpointsCssTest
```

The local check starts and removes its own WordPress site. Run `pnpm run ci:local`
before opening a pull request.
