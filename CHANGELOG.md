# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

First version, not released yet.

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
