<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Admin;

use Ruvelo\WP\Errors\Capture\Recorder;
use Ruvelo\WP\Errors\Plugin;
use Ruvelo\WP\Errors\Store;

defined('ABSPATH') || exit;

// The plugin's own two tables: no WordPress API reads or writes them, and
// their names come from $wpdb->prefix, never from input.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Tools → Errors: the issues, one issue with its trace and request, and
 * the settings. WordPress's own admin styles, so it looks like the rest of
 * wp-admin, in any admin colour scheme.
 *
 * @phpstan-import-type IssueRow from Store
 */
final class Page
{
    public const SLUG = 'ruvelo-errors';

    /** What when() prints, for wp_kses(). */
    public const TIME_TAGS = ['time' => ['datetime' => true, 'title' => true]];

    private const PER_PAGE = 50;

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_post_ruvelo_errors_status', [self::class, 'status']);
        add_action('admin_post_ruvelo_errors_settings', [self::class, 'settings']);
        add_action('admin_post_ruvelo_errors_test', [self::class, 'test']);
        add_filter('plugin_action_links_'.plugin_basename(RUVELO_ERRORS_FILE), [self::class, 'links']);
    }

    public static function menu(): void
    {
        $open = self::openCount();
        $badge = $open > 0 ? ' <span class="awaiting-mod count-'.$open.'"><span class="pending-count">'.number_format_i18n($open).'</span></span>' : '';

        add_management_page(__('Errors', 'ruvelo-errors'), __('Errors', 'ruvelo-errors').$badge, 'manage_options', self::SLUG, [self::class, 'render']);
    }

    /**
     * @param  array<string, string>  $links
     * @return array<string, string>
     */
    public static function links(array $links): array
    {
        return ['errors' => '<a href="'.esc_url(self::url()).'">'.esc_html__('Errors', 'ruvelo-errors').'</a>'] + $links;
    }

    /** @param  array<string, string|int>  $args */
    public static function url(array $args = []): string
    {
        return add_query_arg(['page' => self::SLUG] + $args, admin_url('tools.php'));
    }

    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'ruvelo-errors'));
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- reading which page to show
        $issue = isset($_GET['issue']) ? absint($_GET['issue']) : 0;
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : Store::OPEN;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if (get_option('ruvelo_errors_schema') !== Store::SCHEMA) {
            Store::install();
        }

        echo '<div class="wrap ruvelo-errors">';
        self::styles();

        if ($issue > 0) {
            self::show($issue);
        } elseif ($tab === 'settings') {
            self::tabs('settings');
            require dirname(__DIR__, 2).'/views/settings.php';
        } else {
            self::index(in_array($tab, [Store::OPEN, Store::RESOLVED, Store::IGNORED], true) ? $tab : Store::OPEN);
        }

        echo '</div>';
    }

    private static function index(string $status): void
    {
        global $wpdb;

        self::tabs($status);

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $source = isset($_GET['source']) ? sanitize_text_field(wp_unslash($_GET['source'])) : '';
        $paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $issues = Store::issues();
        $where = $wpdb->prepare('status = %s', $status);

        if ($source !== '' && str_contains($source, ':')) {
            [$type, $slug] = explode(':', $source, 2);
            $where .= $wpdb->prepare(' AND source_type = %s AND source_slug = %s', $type, $slug);
        }

        // $where is prepared above.
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$issues} WHERE {$where}");
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$issues} WHERE {$where} ORDER BY last_seen DESC LIMIT %d OFFSET %d", self::PER_PAGE, ($paged - 1) * self::PER_PAGE));
        $sources = $wpdb->get_results($wpdb->prepare("SELECT source_type, source_slug, MAX(source_name) AS source_name, COUNT(*) AS issues FROM {$issues} WHERE status = %s GROUP BY source_type, source_slug ORDER BY issues DESC LIMIT 30", $status));

        require dirname(__DIR__, 2).'/views/index.php';
    }

    private static function show(int $id): void
    {
        global $wpdb;

        $issues = Store::issues();
        $occurrences = Store::occurrences();
        $issue = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$issues} WHERE id = %d", $id));

        if ($issue === null) {
            echo '<h1>'.esc_html__('Errors', 'ruvelo-errors').'</h1><p>'.esc_html__('This error no longer exists: it was deleted or pruned.', 'ruvelo-errors').'</p>';
            echo '<p><a href="'.esc_url(self::url()).'">&larr; '.esc_html__('All errors', 'ruvelo-errors').'</a></p>';

            return;
        }

        $list = $wpdb->get_results($wpdb->prepare("SELECT id, created_at, url, user_id FROM {$occurrences} WHERE issue_id = %d ORDER BY id DESC LIMIT 20", $id));
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- which occurrence to show
        $chosen = isset($_GET['occurrence']) ? absint($_GET['occurrence']) : (int) ($list[0]->id ?? 0);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $row = $chosen > 0 ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$occurrences} WHERE id = %d AND issue_id = %d", $chosen, $id)) : null;
        $occurrence = $row === null ? null : json_decode((string) $row->data, true);

        require dirname(__DIR__, 2).'/views/show.php';
    }

    private static function tabs(string $current): void
    {
        $counts = self::counts();
        $tabs = [
            Store::OPEN => __('Open', 'ruvelo-errors'),
            Store::RESOLVED => __('Resolved', 'ruvelo-errors'),
            Store::IGNORED => __('Ignored', 'ruvelo-errors'),
            'settings' => __('Settings', 'ruvelo-errors'),
        ];

        echo '<h1 class="wp-heading-inline">'.esc_html__('Errors', 'ruvelo-errors').'</h1><hr class="wp-header-end">';
        echo '<nav class="nav-tab-wrapper">';

        foreach ($tabs as $key => $label) {
            $count = isset($counts[$key]) ? ' <span class="count">('.number_format_i18n($counts[$key]).')</span>' : '';
            printf('<a href="%s" class="nav-tab%s">%s%s</a>', esc_url(self::url(['tab' => $key])), $key === $current ? ' nav-tab-active' : '', esc_html($label), $count); // phpcs:ignore WordPress.Security.EscapeOutput -- $count is built from a number
        }

        echo '</nav>';
    }

    /** Resolve, ignore, reopen or delete one issue, or every open one. */
    public static function status(): void
    {
        global $wpdb;

        check_admin_referer('ruvelo_errors_status');
        self::authorise();

        $id = isset($_POST['issue']) ? absint($_POST['issue']) : 0;
        $to = isset($_POST['to']) ? sanitize_key(wp_unslash($_POST['to'])) : '';
        $issues = Store::issues();
        $now = gmdate('Y-m-d H:i:s');

        if ($to === 'delete' && $id > 0) {
            $wpdb->delete(Store::occurrences(), ['issue_id' => $id], ['%d']);
            $wpdb->delete($issues, ['id' => $id], ['%d']);
            self::back(self::url(['deleted' => 1]));
        }

        if ($to === 'resolve-all') {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query($wpdb->prepare("UPDATE {$issues} SET status = %s, resolved_at = %s WHERE status = %s", Store::RESOLVED, $now, Store::OPEN));
            self::back(self::url(['done' => 'resolved']));
        }

        $fields = match ($to) {
            Store::RESOLVED => ['status' => Store::RESOLVED, 'resolved_at' => $now],
            Store::IGNORED => ['status' => Store::IGNORED, 'notify' => 0],
            Store::OPEN => ['status' => Store::OPEN, 'resolved_at' => null],
            default => null,
        };

        if ($fields !== null && $id > 0) {
            $wpdb->update($issues, $fields, ['id' => $id]);
        }

        self::back(wp_get_referer() ?: self::url(['issue' => $id]));
    }

    public static function settings(): void
    {
        check_admin_referer('ruvelo_errors_settings');
        self::authorise();

        $emails = isset($_POST['email']) ? sanitize_text_field(wp_unslash($_POST['email'])) : '';
        $emails = implode(', ', array_filter(array_map('trim', explode(',', $emails)), static fn (string $address): bool => is_email($address) !== false));
        $level = isset($_POST['level']) ? sanitize_key(wp_unslash($_POST['level'])) : 'errors';
        $days = isset($_POST['days']) ? absint($_POST['days']) : 30;

        update_option('ruvelo_errors_email', $emails, false);
        update_option('ruvelo_errors_level', in_array($level, ['errors', 'notices', 'all'], true) ? $level : 'errors', true);
        update_option('ruvelo_errors_days', max(1, min(365, $days)), false);

        if (! empty($_POST['loader']) && ! Plugin::loaderInstalled()) {
            Plugin::writeLoader();
        }

        self::back(self::url(['tab' => 'settings', 'saved' => 1]));
    }

    /** Stores an error on purpose, so the whole path (and the email) can be seen working. */
    public static function test(): void
    {
        check_admin_referer('ruvelo_errors_test');
        self::authorise();

        $recorder = Recorder::instance();
        $recorder->exception(new \RuntimeException(__('Test error from Ruvelo Errors: capture, storage and alerts work.', 'ruvelo-errors')));
        $fingerprint = array_key_first($recorder->pending());
        $recorder->flush();

        global $wpdb;
        $issues = Store::issues();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$issues} WHERE fingerprint = %s", (string) $fingerprint));

        self::back($id > 0 ? self::url(['issue' => $id]) : self::url(['tab' => 'settings']));
    }

    /** @param  IssueRow  $issue  A row of the issues table */
    public static function sourceLabel(object $issue): string
    {
        $name = $issue->source_name !== '' ? $issue->source_name : $issue->source_slug;
        $version = $issue->source_version !== '' ? ' '.$issue->source_version : '';

        return match ($issue->source_type) {
            /* translators: %s: plugin name and version */
            'plugin' => sprintf(__('Plugin: %s', 'ruvelo-errors'), $name.$version),
            /* translators: %s: must-use plugin name */
            'mu-plugin' => sprintf(__('Must-use plugin: %s', 'ruvelo-errors'), $name),
            /* translators: %s: theme name and version */
            'theme' => sprintf(__('Theme: %s', 'ruvelo-errors'), $name.$version),
            'core' => __('WordPress core', 'ruvelo-errors').$version,
            default => __('Unknown source', 'ruvelo-errors'),
        };
    }

    /** "3 minutes ago", with the exact time in the site's timezone on hover. */
    public static function when(?string $gmt): string
    {
        if ($gmt === null || $gmt === '') {
            return '';
        }

        $time = (int) strtotime($gmt.' UTC');
        /* translators: %s: human-readable time difference */
        $ago = sprintf(__('%s ago', 'ruvelo-errors'), human_time_diff($time));

        $exact = wp_date(get_option('date_format').' '.get_option('time_format'), $time);

        return '<time datetime="'.esc_attr(gmdate('c', $time)).'"'.(is_string($exact) ? ' title="'.esc_attr($exact).'"' : '').'>'.esc_html($ago).'</time>';
    }

    /** A button that changes an issue's status. */
    public static function button(int $id, string $to, string $label, string $class = 'button'): string
    {
        $confirm = $to === 'delete' ? ' onclick="return confirm(\''.esc_js(__('Delete this error and its occurrences?', 'ruvelo-errors')).'\')"' : '';

        return '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="ruvelo-errors-inline">'
            .wp_nonce_field('ruvelo_errors_status', '_wpnonce', true, false)
            .'<input type="hidden" name="action" value="ruvelo_errors_status">'
            .'<input type="hidden" name="issue" value="'.esc_attr((string) $id).'">'
            .'<input type="hidden" name="to" value="'.esc_attr($to).'">'
            .'<button type="submit" class="'.esc_attr($class).'"'.$confirm.'>'.esc_html($label).'</button></form>';
    }

    /** @return array<string, int> */
    private static function counts(): array
    {
        global $wpdb;

        $issues = Store::issues();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results("SELECT status, COUNT(*) AS n FROM {$issues} GROUP BY status");
        $counts = [];

        foreach ((array) $rows as $row) {
            $counts[(string) $row->status] = (int) $row->n;
        }

        return $counts;
    }

    private static function openCount(): int
    {
        global $wpdb;

        if (get_option('ruvelo_errors_schema') !== Store::SCHEMA) {
            return 0;
        }

        $count = wp_cache_get('open', 'ruvelo_errors');

        if ($count === false) {
            $issues = Store::issues();
            $suppressed = $wpdb->suppress_errors(true);
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$issues} WHERE status = %s", Store::OPEN));
            $wpdb->suppress_errors($suppressed);
            wp_cache_set('open', $count, 'ruvelo_errors', MINUTE_IN_SECONDS);
        }

        return (int) $count;
    }

    private static function authorise(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Sorry, you are not allowed to do that.', 'ruvelo-errors'), 403);
        }

        wp_cache_delete('open', 'ruvelo_errors');
    }

    private static function back(string $url): never
    {
        wp_safe_redirect($url);
        exit;
    }

    /** A few rules on top of wp-admin's own, scoped to this page. */
    private static function styles(): void
    {
        echo '<style>
.ruvelo-errors-inline{display:inline}
.ruvelo-errors .re-msg{display:block;font-weight:600;word-break:break-word}
.ruvelo-errors .re-where{color:#646970;font-size:12px;word-break:break-all}
.ruvelo-errors .re-type{display:inline-block;font-size:11px;line-height:1.6;padding:0 6px;border-radius:3px;background:#f0f0f1;color:#1d2327;margin-right:4px}
.ruvelo-errors .re-type.is-fatal{background:#fcf0f1;color:#8a2424}
.ruvelo-errors .re-came{color:#996800;font-size:12px}
.ruvelo-errors .re-frames{list-style:none;margin:0;padding:0;border:1px solid #c3c4c7;background:#fff}
.ruvelo-errors .re-frames li{margin:0;padding:6px 10px;border-top:1px solid #f0f0f1;font-family:Consolas,Monaco,monospace;font-size:12px;word-break:break-all}
.ruvelo-errors .re-frames li:first-child{border-top:0}
.ruvelo-errors .re-frames li.is-own{background:#f6f7f7}
.ruvelo-errors .re-frames li:not(.is-own){color:#646970}
.ruvelo-errors .re-code{margin:6px 0 0;padding:6px 0;background:#1d2327;color:#f0f0f1;overflow:auto;white-space:pre;font-size:12px;line-height:1.5}
.ruvelo-errors .re-code span{display:block;padding:0 10px}
.ruvelo-errors .re-code span.is-line{background:#8a2424}
.ruvelo-errors .re-code i{display:inline-block;width:3.5em;color:#8c8f94;font-style:normal}
.ruvelo-errors .re-facts{display:grid;grid-template-columns:max-content 1fr;gap:4px 16px;margin:0}
.ruvelo-errors .re-facts dt{color:#646970}
.ruvelo-errors .re-facts dd{margin:0;word-break:break-all}
.ruvelo-errors .re-columns{display:grid;grid-template-columns:minmax(0,2fr) minmax(260px,1fr);gap:20px;align-items:start}
@media (max-width:960px){.ruvelo-errors .re-columns{grid-template-columns:1fr}}
.ruvelo-errors .re-actions{margin:12px 0}
.ruvelo-errors .re-actions .button{margin-right:4px}
</style>';
    }
}
