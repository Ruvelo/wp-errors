<p align="center">
  <a href="#ruvelo-errors"><strong>Install</strong></a> &nbsp;&nbsp;&nbsp;
  <a href="#what-is-stored"><strong>Data and privacy</strong></a> &nbsp;&nbsp;&nbsp;
  <a href="#for-developers"><strong>Developer guide</strong></a> &nbsp;&nbsp;&nbsp;
  <a href="CHANGELOG.md"><strong>Changelog</strong></a>
</p>

<p align="center">
  <a href="https://github.com/Ruvelo/wp-errors/actions/workflows/tests.yml"><img src="https://github.com/Ruvelo/wp-errors/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <img src="https://img.shields.io/badge/WordPress-7.0%2B-3d4eff" alt="WordPress 7.0+">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-3d4eff" alt="PHP 8.2+">
  <img src="https://img.shields.io/badge/PHPStan-level%208-3d4eff" alt="PHPStan level 8">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-GPL--2.0--or--later-3d4eff" alt="GPL-2.0-or-later"></a>
</p>

# Ruvelo Errors

**When something breaks, know whose code it is.** Ruvelo Errors tracks PHP errors, warnings, uncaught exceptions and fatal errors inside your WordPress site, groups them by where they come from, and names **the plugin or theme at fault**, with its version, the trace and the request. Your own database, no external service.

```
wp plugin install https://github.com/Ruvelo/wp-errors/releases/latest/download/ruvelo-errors.zip --activate
```

Install and activate. That's it: errors show in **Tools › Errors** as they happen, and new ones are emailed to the site's admin address.

The WordPress sibling of [ruvelo/laravel-errors](https://github.com/Ruvelo/laravel-errors).

## What you get

- **The plugin or theme at fault**, named with its version: "Plugin: WooCommerce 9.4", "Theme: Astra 4.8", "Must-use plugin: …".
- **Grouped, not repeated**: the same warning on ten thousand pages is one issue, counted ten thousand times, with first and last seen.
- **The trace and the code**: each step that led to it, with the lines of the plugin's or theme's own code.
- **The request**: the page, admin screen, AJAX action, REST route, cron run or WP-CLI command, and who was signed in.
- **Fatal errors too**, including the ones that show "There has been a critical error on this website".
- **Email alerts** for a new error and for one that comes back after you resolved it. Sent from WP-Cron, never from the page that failed, several in one email, at most six an hour.
- **Trends, search and filters**: each error's last 14 days in the list and 30 days on its page; search, by time, by plugin or theme, most frequent first.
- **Copy as Markdown** for an issue tracker or a chat, **WP-CLI** commands and a **Site Health** check.
- **Resolve, ignore, reopen.** A resolved error that happens again comes back as open; an ignored one is only counted.
- **Caught early**: a small must-use loader starts tracking before the other plugins load.
- **Light**: nothing on the page visitors see, no JavaScript. A page with errors writes once, as it ends. Old occurrences are deleted daily.
- **Plays well with others**: Sentry, Query Monitor or a logger keep working; each handler is called as before, PHP still logs, and error pages look exactly as they did.

## Optional settings

In **Tools › Errors › Settings**:

| Setting | Default | |
|---|---|---|
| Email alerts to | the administration email | Comma-separated; empty for no email |
| Store | Errors and warnings | Also notices, or also deprecation notices. Fatal errors and uncaught exceptions are always stored |
| Keep for | 30 days | Occurrences older than this, and resolved or ignored errors not seen since, are deleted daily |
| Early capture | on | Shows whether the must-use loader is in place, with a retry if `mu-plugins` wasn't writable |

In `wp-config.php`:

| Constant | |
|---|---|
| `RUVELO_ERRORS_DISABLED` | `true` stops tracking |
| `RUVELO_ERRORS_LEVEL` | `'errors'`, `'notices'` or `'all'`; wins over the setting |
| `RUVELO_ERRORS_RATE_LIMIT` | The most errors written a minute, 300 by default; `0` for no limit |

## What is stored

- The error: its kind, message, file and line, the plugin or theme it came from, how often and when.
- For each of the latest 20 occurrences: the trace (with code from the plugin's or theme's own files), the request (page, method, referrer, user agent, form fields), the signed-in user's ID, and the PHP and WordPress versions.
- **Secrets are blanked before anything is written**: form fields, query parameters and message parts named like a password, token, key, secret, cookie or session, and credentials written into a message (a bearer token, a URL's password). Add words with the `ruvelo_errors_redact` filter.
- Nothing leaves your server except the alert emails, which hold the error, where it comes from and a link to it.
- Errors silenced with `@`, or left out of PHP's `error_reporting`, are never stored.

## Requirements

- WordPress 7.0+, PHP 8.2+ (tested on 8.2 to 8.5), single site or multisite
- WP-Cron, or a real cron job calling it, for alerts and pruning
- A writable `wp-content/mu-plugins` for the early loader (optional: without it, errors are tracked from the moment the plugin loads)

## For developers

### Hooks

| Hook | Type | |
|---|---|---|
| `ruvelo_errors_redact` | filter | The words that mark a field, header, query parameter or message part as secret |
| `ruvelo_errors_issue_created`, `ruvelo_errors_issue_regressed` | action | A new error, or one that came back: its id and the report |
| `ruvelo_errors_issue_resolved`, `ruvelo_errors_issue_ignored`, `ruvelo_errors_issue_reopened` | action | The error's id |

### WP-CLI

```
wp ruvelo-errors list [--status=open|resolved|ignored|all] [--source=<slug>] [--format=table|json|csv]
wp ruvelo-errors show <id> [--format=markdown|json]
wp ruvelo-errors resolve|ignore|reopen <id>...
wp ruvelo-errors test      # store a test error, emailed like a real one
wp ruvelo-errors prune     # what the daily clean-up does, now
```

### Storage

Three tables, `{prefix}ruvelo_errors_issues` (one row per error), `{prefix}ruvelo_errors_occurrences` (the latest 20 of each) and `{prefix}ruvelo_errors_counts` (occurrences a day, kept at least a month for the trends), and a few options (`ruvelo_errors_*`, not autoloaded). Two scheduled events: the daily prune and an hourly alert retry. Deactivating removes the loader and the events; uninstalling also drops the tables and the options.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). `composer check` runs what CI runs.

## Credits

Built by [François Bultez](https://github.com/francoisbultez) at Ruvelo, and everyone who contributes. Ruvelo is made by [Valtry](https://valtry.co.uk/?utm_source=ruvelo&utm_medium=github&utm_campaign=wp-errors), the website security scanner.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
