<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors;

defined('ABSPATH') || exit;

// The plugin's own two tables: no WordPress API reads or writes them, and
// their names come from $wpdb->prefix, never from input.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Emails new errors and errors that came back. Never from the request that
 * failed: that visitor shouldn't wait on a mail server, and a fatal error
 * may have left WordPress half loaded. A cron event sends them a moment
 * later, several in one email.
 *
 * @phpstan-import-type IssueRow from Store
 */
final class Notifier
{
    public const HOOK = 'ruvelo_errors_notify';

    /** The hourly run, for alerts that couldn't go at once. A hook of its own: WordPress sees one event per hook. */
    public const HOURLY = 'ruvelo_errors_notify_hourly';

    /** At most this many emails an hour, however much goes wrong. */
    private const PER_HOUR = 6;

    public static function schedule(): void
    {
        if (function_exists('wp_next_scheduled') && ! wp_next_scheduled(self::HOOK)) {
            wp_schedule_single_event(time(), self::HOOK);
        }
    }

    /** @return list<string> */
    public static function recipients(): array
    {
        $setting = get_option('ruvelo_errors_email', null);
        $setting = $setting === null ? (string) get_option('admin_email') : (string) $setting;

        return array_values(array_filter(array_map('trim', explode(',', $setting)), static fn (string $address): bool => is_email($address) !== false));
    }

    public static function send(): void
    {
        global $wpdb;

        if (get_option('ruvelo_errors_schema') !== Store::SCHEMA) {
            return;
        }

        $issues = Store::issues();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $pending = $wpdb->get_results("SELECT * FROM {$issues} WHERE notify = 1 ORDER BY last_seen DESC LIMIT 20");

        if ($pending === [] || $pending === null) {
            return;
        }

        $to = self::recipients();

        if ($to !== []) {
            // Over the hourly limit, or the mail failed: they wait for the hourly run.
            if (! self::underLimit() || ! wp_mail($to, self::subject($pending), self::body($pending))) {
                return;
            }
        }

        $ids = implode(',', array_map(static fn ($issue): int => (int) $issue->id, $pending));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids are cast to int
        $wpdb->query("UPDATE {$issues} SET notify = 0 WHERE id IN ({$ids})");
    }

    /** @param  list<IssueRow>  $issues */
    private static function subject(array $issues): string
    {
        $site = wp_specialchars_decode((string) get_option('blogname'), ENT_QUOTES);

        if (count($issues) === 1) {
            $issue = $issues[0];
            $what = $issue->regressed_at !== null ? __('Error came back', 'ruvelo-errors') : __('New error', 'ruvelo-errors');

            return sprintf('[%s] %s: %s', $site, $what, wp_html_excerpt((string) $issue->message, 80, '…'));
        }

        /* translators: %d: number of errors */
        return sprintf('[%s] %s', $site, sprintf(_n('%d new error', '%d new errors', count($issues), 'ruvelo-errors'), count($issues)));
    }

    /** @param  list<IssueRow>  $issues */
    private static function body(array $issues): string
    {
        $lines = [];

        foreach ($issues as $issue) {
            $came = $issue->regressed_at !== null ? __('came back after being resolved', 'ruvelo-errors') : __('new', 'ruvelo-errors');
            $lines[] = sprintf('%s (%s): %s', $issue->type, $came, wp_html_excerpt((string) $issue->message, 300, '…'));
            $lines[] = '  '.Admin\Page::sourceLabel($issue).' · '.$issue->file.($issue->line ? ':'.$issue->line : '');
            $lines[] = '  '.Admin\Page::url(['issue' => (int) $issue->id]);
            $lines[] = '';
        }

        $lines[] = __('You get this because your address is set in Tools → Errors → Settings.', 'ruvelo-errors');

        return implode("\n", $lines);
    }

    private static function underLimit(): bool
    {
        $hour = intdiv(time(), 3600);
        $state = (string) get_option('ruvelo_errors_mails', '');
        [$at, $count] = str_contains($state, ':') ? array_map('intval', explode(':', $state, 2)) : [0, 0];
        $count = $at === $hour ? $count + 1 : 1;
        update_option('ruvelo_errors_mails', $hour.':'.$count, false);

        return $count <= self::PER_HOUR;
    }
}
