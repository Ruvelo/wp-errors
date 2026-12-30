# Contributing to Ruvelo Errors

Thanks for helping! Bug reports, docs fixes and features are all welcome.

## Before you start

- **Bugs:** [open an issue](https://github.com/Ruvelo/wp-errors/issues/new/choose) with the steps to reproduce, or go straight to a pull request with a failing test.
- **Features:** open an issue first if it's more than a small change, so we can agree on the shape before you spend time on it.
- **Security issues:** don't open an issue. See [SECURITY.md](https://github.com/Ruvelo/.github/blob/main/SECURITY.md).

## Setup

You need PHP 8.2+, Composer and WP-CLI. No database server: locally, WordPress runs on SQLite.

```bash
git clone https://github.com/<you>/wp-errors && cd wp-errors
composer install
bin/dev-site.sh            # WordPress on SQLite in .wp/, with the plugin active
wp server --path=.wp --port=8991
composer check
```

Sign in at `http://localhost:8991/wp-admin` as `admin` / `password`, then open Tools → Errors.

`composer check` runs exactly what CI runs:

| Command | What it does |
|---|---|
| `composer test` | PHPUnit integration tests (wp-phpunit; SQLite locally, MySQL in CI). `WP_MULTISITE=1 composer test` runs them on multisite |
| `composer lint` | Code style (Pint) and the WordPress security, i18n and PHP 8.2+ compatibility sniffs (PHPCS) |
| `composer format` | Fix code style |
| `composer analyse` | Static analysis (PHPStan level 8 with the WordPress extension) |
| `composer zip` | Build `build/ruvelo-errors.zip` |
| `composer pot` | Regenerate `languages/ruvelo-errors.pot` |

## Making a change

1. Branch from `main`.
2. Write a test that fails without your change, in `tests/Feature`.
3. Keep the public surface stable: the table columns, option names, the constants and the `ruvelo_errors_redact` filter. If you must change one, say so in the PR.
4. Run `composer format` and `composer check`.
5. Add a line under **Unreleased** in [CHANGELOG.md](CHANGELOG.md).

## Where things live

```
ruvelo-errors.php        Plugin header; starts capture and the plugin
src/autoload.php         The plugin's own PSR-4 loader (no Composer on the site)
src/Capture/Handler.php  PHP's error, exception and shutdown handlers, chained with any others
src/Capture/Recorder.php Reads each error, holds them until the request ends
src/Capture/Source.php   Whose code a file is: plugin, theme, must-use plugin, core
src/Capture/             Trace, grouping, redaction
src/Store.php            The two tables: write, regressions, trimming, pruning
src/Notifier.php         The alert email, from WP-Cron
src/Plugin.php           Hooks, activation, the early loader
src/Admin/Page.php       Tools → Errors
views/                   Its templates
```

## Style

- `declare(strict_types=1)` everywhere, typed properties and return types; nothing newer than PHP 8.2.
- No `@phpstan-ignore` or baseline entries: fix the cause. `phpcs:ignore` only with a reason.
- Comments explain *why*, not *what*.
- Nothing on the page visitors see; error tracking must never become the error: our own code never stores its own errors or breaks the page.
- UI follows the [Ruvelo house style](https://github.com/Ruvelo/.github/blob/main/BRAND.md).

By contributing you agree that your work is released under the [GPL-2.0-or-later license](LICENSE) and that you'll follow the [code of conduct](https://github.com/Ruvelo/.github/blob/main/CODE_OF_CONDUCT.md).
