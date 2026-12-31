=== Ruvelo Errors ===
Contributors: francoisbultez
Tags: errors, error tracking, debug, php errors, monitoring
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

PHP errors grouped by where they come from, with the plugin or theme at fault, the trace and the request. In your own database.

== Description ==

When something breaks, the first question is always the same: whose code is it? Ruvelo Errors answers it.

Every PHP error, warning and uncaught exception on your site is grouped by where it comes from, so the same warning on ten thousand pages is one line, counted ten thousand times. Each one says which plugin or theme caused it, and its version.

* **The plugin or theme at fault**, named, with its version: "Plugin: WooCommerce 9.4", "Theme: Astra 4.8".
* **Grouped, not repeated**: one issue per error, with how often and since when.
* **The trace and the code**: each step that led to it, with the lines of the plugin's or theme's own code.
* **The request**: the page, the admin screen, the AJAX action or REST route, the cron run or the WP-CLI command, and who was signed in.
* **Fatal errors too**, including the ones that show "There has been a critical error on this website".
* **Email alerts** for a new error, and for one that comes back after you resolved it. Never sent from the page that failed, at most six an hour.
* **Resolve, ignore, reopen**: an error you resolve comes back as open if it happens again; an ignored one is only counted.
* **Secrets stay out**: passwords, tokens, keys and cookies in forms, addresses and messages are blanked before anything is stored.
* **Light**: nothing on the page your visitors see, no JavaScript, no external service. A page that errors writes once, when it ends. Old occurrences are deleted daily.
* **Caught early**: a small must-use plugin starts error tracking before the other plugins load, so errors while they load are caught too.

It works alongside other error handlers (Sentry, Query Monitor, a logger): each is called as before, and PHP still writes its log as it would have. Nothing changes for your visitors: an error page looks exactly as it did.

Everything stays in your own database. Nothing is sent anywhere except the alert emails you ask for.

== Installation ==

1. Install and activate the plugin.
2. Open Tools → Errors. Errors show there as they happen.
3. In Settings, check the address alerts go to (your site's admin email by default), and press "Send a test error" to see it all working.

= Settings in wp-config.php =

* `RUVELO_ERRORS_DISABLED` – `true` stops capture.
* `RUVELO_ERRORS_LEVEL` – `'errors'` (the default: errors and warnings), `'notices'`, or `'all'` (with deprecations).
* `RUVELO_ERRORS_RATE_LIMIT` – the most errors written a minute, 300 by default; `0` for no limit.

= Filters and actions =

* `ruvelo_errors_redact` – the words that mark a field, header or query parameter as secret.
* `ruvelo_errors_issue_created`, `ruvelo_errors_issue_regressed` – a new error, or one that came back, with its id and the report.
* `ruvelo_errors_issue_resolved`, `ruvelo_errors_issue_ignored`, `ruvelo_errors_issue_reopened` – with the error's id.

= WP-CLI =

* `wp ruvelo-errors list [--status=all] [--source=<slug>] [--format=json]`
* `wp ruvelo-errors show <id> [--format=json]` – as Markdown by default.
* `wp ruvelo-errors resolve|ignore|reopen <id>...`, `wp ruvelo-errors test`, `wp ruvelo-errors prune`

== Frequently Asked Questions ==

= Does it slow my site down? =

No. Nothing runs for a page without errors besides registering the handlers. A page with errors writes them once, as it ends, and the same error on the same page is written once however many times it happened.

= Does it replace the PHP error log? =

No. PHP keeps logging as it would have. Ruvelo Errors groups, explains and alerts.

= Which errors are stored? =

Fatal errors, uncaught exceptions, warnings and recoverable errors. Notices and deprecation notices can be added in Settings; most sites have a lot of them. Errors silenced with @, or left out of PHP's error_reporting, are never stored.

= What happens when I delete the plugin? =

Its tables, settings, scheduled events and its must-use loader are deleted with it, on every site of a network.

= Does it work on multisite? =

Yes. Each site keeps its own errors and settings, under Tools → Errors on that site. Network activated, each site is set up on its first visit. Deleting a site deletes its errors.

== Changelog ==

= 0.2.0 =
* Each error's last 14 days as bars in the list, and its last 30 days on its page.
* Search, an All tab, filters by time and by plugin or theme, and sorting by most frequent.
* The error page as in Ruvelo Errors for Laravel: its numbers, the occurrences to pick from, the trace with WordPress's own frames folded away, and Copy as Markdown.
* "Back again" on an error that came back after being resolved.
* Actions for your own code: ruvelo_errors_issue_created, _regressed, _resolved, _ignored and _reopened.
* WP-CLI: wp ruvelo-errors list, show, resolve, ignore, reopen, test and prune.
* Site Health checks that errors are recorded and alerts can go, and lists the settings.
* After an update that changes the tables, the first request of any kind brings them up to date, so recording never waits for an admin to visit.
* Multisite: every site of a network is set up, cleaned up and deleted properly, not only the main one.

= 0.1.0 =
* First version: PHP errors, warnings, uncaught exceptions and fatal errors grouped by where they come from, the plugin or theme at fault, trace with code, request, resolve/ignore/reopen, email alerts, pruning.
