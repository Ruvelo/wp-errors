# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.2.0] - 2026-12-31

The pages and tools of Ruvelo Errors for Laravel. One more table (daily counts), created by the first request after the update.

### Added

- **Trends**: each error's last 14 days as bars in the list, its last 30 days on its page, from a new table of counts a day.
- **Search, filters and sorting**: search errors, messages, files and plugin names; an All tab; last seen in the last 24 hours, 7 or 30 days; by plugin or theme; latest or most frequent.
- **The error page of Ruvelo Errors for Laravel**: occurrences, first and last seen, the version at fault and when it came back, the latest occurrences to pick from, the "caused by" chain, the trace with the plugin's or theme's frames open and runs of WordPress and other plugins folded away, and the details.
- **Copy as Markdown**, in the same layout as Laravel's.
- **An error page that says what went wrong**: the message as the headline, the type and the function at fault above it, the page and user of each occurrence, and a line saying what Resolved, Ignored or Back again means. Errors recorded before the trends existed get their days from the occurrences kept.
- **"Back again"** on an error that came back after being resolved, in the list and on its page.
- **Actions**: `ruvelo_errors_issue_created` and `ruvelo_errors_issue_regressed` (with the id and the report), `ruvelo_errors_issue_resolved`, `_ignored` and `_reopened` (with the id). Each fires once per change; a listener that fails costs nothing.
- **WP-CLI**: `wp ruvelo-errors list`, `show`, `resolve`, `ignore`, `reopen`, `test` and `prune`.
- **Site Health**: whether errors are recorded (tables, early capture) and alerts can go (recipients, alerts waiting on WP-Cron), and the plugin's settings in the Info tab.

### Changed

- The pages take the admin's colour scheme; their styles and script are files loaded on these pages only.
- On a site in a language the plugin isn't translated into yet, times show as WordPress writes dates rather than "3 heures ago".
- A table update is done by the first request of any kind, not the first admin page, so an automatic update never leaves errors unrecorded.

### Fixed

- **Multisite**: each site of a network keeps its own errors, settings, daily clean-up and hourly alerts. A network activation now sets up every site on its first visit, not only the main one; deactivating on one site leaves the early loader the others share; deleting a site deletes its errors; deleting the plugin cleans every site.
- `wp ruvelo-errors list --format=ids` prints the ids.
- Copy as Markdown says "unknown source" rather than an empty name.

## [0.1.0]

First version, not released on its own: 0.2.0 is the first release.

### Added

- PHP errors, warnings, uncaught exceptions and fatal errors (including the ones WordPress shows as "There has been a critical error") stored in two tables of the site's own database.
- Grouped by where they come from: the error's kind and the first frame of a plugin's or theme's own code, by file and function, so an edit above the line doesn't make it a new error.
- The plugin, must-use plugin or theme at fault, named with its version, read from the trace.
- The trace with the lines of the plugin's or theme's own code; an uncaught exception's trace is read back from PHP's own fatal message.
- The request: the page, admin screen, AJAX action, REST API, cron run or WP-CLI command, the signed-in user, and form fields with secrets blanked (`ruvelo_errors_redact` filter).
- Tools → Errors: open, resolved and ignored errors, filtered by plugin or theme; one error with its latest 20 occurrences. A resolved error that happens again comes back as open; an ignored one is only counted.
- Email alerts for new errors and errors that came back, sent from WP-Cron (never from the failing request), several in one email, at most six an hour.
- Daily pruning (30 days by default), a rate limit (`RUVELO_ERRORS_RATE_LIMIT`, 300 writes a minute), `RUVELO_ERRORS_DISABLED` and `RUVELO_ERRORS_LEVEL`.
- An early must-use loader, so errors while the other plugins load are caught too. It checks the plugin is there before calling it, and is rewritten when the plugin updates.
- Works alongside other error handlers: each is called as before, and PHP logs what it would have.

[Unreleased]: https://github.com/Ruvelo/wp-errors/compare/v0.2.0...HEAD
[0.2.0]: https://github.com/Ruvelo/wp-errors/releases/tag/v0.2.0
