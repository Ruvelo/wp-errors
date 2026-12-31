<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors;

use Ruvelo\WP\Errors\Admin\Page;

defined('ABSPATH') || exit;

// The plugin's own tables: no WordPress API reads or writes them, and
// their names come from $wpdb->prefix, never from input.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Site Health: whether errors are recorded and alerts can go, and the
 * plugin's settings in the Info tab. What `errors:doctor` is for Laravel.
 */
final class Health
{
    /**
     * @param  array<string, array<string, mixed>>  $tests
     * @return array<string, array<string, mixed>>
     */
    public static function tests(array $tests): array
    {
        $tests['direct']['ruvelo_errors_recording'] = ['label' => __('Errors are recorded', 'ruvelo-errors'), 'test' => [self::class, 'recording']];
        $tests['direct']['ruvelo_errors_alerts'] = ['label' => __('Error alerts can be sent', 'ruvelo-errors'), 'test' => [self::class, 'alerts']];

        return $tests;
    }

    /** @return array<string, mixed> */
    public static function recording(): array
    {
        global $wpdb;

        $label = __('Errors are recorded', 'ruvelo-errors');
        $description = __('Ruvelo Errors records PHP errors, warnings and fatal errors, and names the plugin or theme they come from.', 'ruvelo-errors');
        $issues = Store::issues();

        if (defined('RUVELO_ERRORS_DISABLED') && RUVELO_ERRORS_DISABLED) {
            return self::result('ruvelo_errors_recording', 'recommended', __('Ruvelo Errors is turned off', 'ruvelo-errors'), $description.' '.__('RUVELO_ERRORS_DISABLED is set in wp-config.php, so nothing is recorded.', 'ruvelo-errors'));
        }

        if (get_option('ruvelo_errors_schema') !== Store::SCHEMA || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($issues))) !== $issues) {
            return self::result('ruvelo_errors_recording', 'critical', __('Ruvelo Errors cannot store errors', 'ruvelo-errors'), $description.' '.__('Its tables are missing or out of date. Deactivate and activate the plugin to create them; if that fails, the database user may not be allowed to create tables.', 'ruvelo-errors'));
        }

        if (! Plugin::loaderInstalled()) {
            return self::result('ruvelo_errors_recording', 'recommended', __('Errors are recorded, but not while plugins load', 'ruvelo-errors'), $description.' '.__('Its small must-use plugin could not be written to wp-content/mu-plugins, so errors that happen before Ruvelo Errors loads are missed. Make that folder writable, then try again in Tools → Errors → Settings.', 'ruvelo-errors'));
        }

        return self::result('ruvelo_errors_recording', 'good', $label, $description);
    }

    /** @return array<string, mixed> */
    public static function alerts(): array
    {
        global $wpdb;

        $label = __('Error alerts can be sent', 'ruvelo-errors');
        $description = __('New errors, and errors that come back after being resolved, are emailed from WP-Cron.', 'ruvelo-errors');

        if (Notifier::recipients() === []) {
            return self::result('ruvelo_errors_alerts', 'recommended', __('No one is emailed about new errors', 'ruvelo-errors'), $description.' '.__('No address is set for alerts. Errors are still recorded in Tools → Errors.', 'ruvelo-errors'));
        }

        $issues = Store::issues();
        $waiting = get_option('ruvelo_errors_schema') === Store::SCHEMA
            ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$issues} WHERE notify = 1 AND last_seen < %s", gmdate('Y-m-d H:i:s', time() - 3 * HOUR_IN_SECONDS)))
            : 0;

        if ($waiting > 0 || ! wp_next_scheduled(Notifier::HOURLY)) {
            return self::result('ruvelo_errors_alerts', 'recommended', __('Error alerts are waiting', 'ruvelo-errors'), $description.' '.__('Some alerts have waited more than three hours, or their hourly retry is not scheduled: WP-Cron may not be running, or the site cannot send email.', 'ruvelo-errors'));
        }

        return self::result('ruvelo_errors_alerts', 'good', $label, $description);
    }

    /**
     * @param  array<string, array<string, mixed>>  $info
     * @return array<string, array<string, mixed>>
     */
    public static function info(array $info): array
    {
        $counts = get_option('ruvelo_errors_schema') === Store::SCHEMA ? Store::statusCounts() : [];
        $level = defined('RUVELO_ERRORS_LEVEL') ? (string) RUVELO_ERRORS_LEVEL : (string) get_option('ruvelo_errors_level', 'errors');

        $info['ruvelo-errors'] = [
            'label' => __('Ruvelo Errors', 'ruvelo-errors'),
            'fields' => [
                'version' => ['label' => __('Version', 'ruvelo-errors'), 'value' => RUVELO_ERRORS_VERSION],
                'schema' => ['label' => __('Tables', 'ruvelo-errors'), 'value' => (string) get_option('ruvelo_errors_schema', '-')],
                'early' => ['label' => __('Early capture', 'ruvelo-errors'), 'value' => Plugin::loaderInstalled() ? __('On', 'ruvelo-errors') : __('Off', 'ruvelo-errors'), 'debug' => Plugin::loaderInstalled() ? 'on' : 'off'],
                'level' => ['label' => __('Stores', 'ruvelo-errors'), 'value' => $level],
                'days' => ['label' => __('Keeps for (days)', 'ruvelo-errors'), 'value' => Plugin::days()],
                'recipients' => ['label' => __('Alert recipients', 'ruvelo-errors'), 'value' => count(Notifier::recipients()), 'private' => false],
                'open' => ['label' => __('Open errors', 'ruvelo-errors'), 'value' => $counts[Store::OPEN] ?? 0],
                'resolved' => ['label' => __('Resolved errors', 'ruvelo-errors'), 'value' => $counts[Store::RESOLVED] ?? 0],
                'ignored' => ['label' => __('Ignored errors', 'ruvelo-errors'), 'value' => $counts[Store::IGNORED] ?? 0],
            ],
        ];

        return $info;
    }

    /** @return array<string, mixed> */
    private static function result(string $test, string $status, string $label, string $description): array
    {
        return [
            'label' => $label,
            'status' => $status,
            'badge' => ['label' => __('Errors', 'ruvelo-errors'), 'color' => $status === 'good' ? 'blue' : ($status === 'critical' ? 'red' : 'orange')],
            'description' => '<p>'.esc_html($description).'</p>',
            'actions' => '<p><a href="'.esc_url(Page::url($status === 'good' ? [] : ['tab' => 'settings'])).'">'.esc_html__('Open Tools → Errors', 'ruvelo-errors').'</a></p>',
            'test' => $test,
        ];
    }
}
