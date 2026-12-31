<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Admin;

use Ruvelo\WP\Errors\Capture\Recorder;
use Ruvelo\WP\Errors\Plugin;
use Ruvelo\WP\Errors\Store;

defined('ABSPATH') || exit;

// The plugin's own tables: no WordPress API reads or writes them, and
// their names come from $wpdb->prefix, never from input.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Tools → Errors: the list with its trends, one error with its trace and
 * request, and the settings. The same pages as Ruvelo Errors for Laravel,
 * in the admin's own colour scheme.
 *
 * @phpstan-import-type IssueRow from Store
 */
final class Page
{
    public const SLUG = 'ruvelo-errors';

    /** What when() prints, for wp_kses(). */
    public const TIME_TAGS = ['time' => ['datetime' => true, 'title' => true]];

    /** What bars() prints, for wp_kses(). */
    public const BAR_TAGS = ['i' => ['class' => true, 'style' => true, 'title' => true]];

    private const PER_PAGE = 50;

    private const PERIODS = ['24h' => DAY_IN_SECONDS, '7d' => 7 * DAY_IN_SECONDS, '30d' => 30 * DAY_IN_SECONDS];

    private static string $hook = '';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_action('admin_post_ruvelo_errors_status', [self::class, 'status']);
        add_action('admin_post_ruvelo_errors_settings', [self::class, 'settings']);
        add_action('admin_post_ruvelo_errors_test', [self::class, 'test']);
        add_filter('plugin_action_links_'.plugin_basename(RUVELO_ERRORS_FILE), [self::class, 'links']);
    }

    public static function menu(): void
    {
        $open = self::openCount();
        $badge = $open > 0 ? ' <span class="awaiting-mod count-'.$open.'"><span class="pending-count">'.number_format_i18n($open).'</span></span>' : '';

        self::$hook = (string) add_management_page(__('Errors', 'ruvelo-errors'), __('Errors', 'ruvelo-errors').$badge, 'manage_options', self::SLUG, [self::class, 'render']);
    }

    /** The pages' styles and their small script, on these pages only. */
    public static function assets(string $hook): void
    {
        if ($hook === '' || $hook !== self::$hook) {
            return;
        }

        $url = plugins_url('assets/', RUVELO_ERRORS_FILE);
        wp_enqueue_style('ruvelo-errors', $url.'css/errors.css', [], RUVELO_ERRORS_VERSION);
        wp_enqueue_script('ruvelo-errors', $url.'js/errors.js', [], RUVELO_ERRORS_VERSION, ['in_footer' => true]);
        wp_localize_script('ruvelo-errors', 'ruveloErrors', [
            'copied' => __('Copied', 'ruvelo-errors'),
            'delete' => __('Delete this error and its occurrences?', 'ruvelo-errors'),
            'resolveAll' => __('Resolve every open error? Any that happen again come back as open.', 'ruvelo-errors'),
        ]);
    }

    /**
     * @param  array<string, string>  $links
     * @return array<string, string>
     */
    public static function links(array $links): array
    {
        return ['errors' => '<a href="'.esc_url(self::url()).'">'.esc_html__('Errors', 'ruvelo-errors').'</a>'] + $links;
    }

    /** @param  array<string, string|int>  $args  Empty values are left out */
    public static function url(array $args = []): string
    {
        return add_query_arg(['page' => self::SLUG] + array_filter($args, static fn ($value): bool => $value !== '' && $value !== 0), admin_url('tools.php'));
    }

    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'ruvelo-errors'));
        }

        if (get_option('ruvelo_errors_schema') !== Store::SCHEMA) {
            Store::install();
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- reading which page to show
        $issue = isset($_GET['issue']) ? absint($_GET['issue']) : 0;
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : Store::OPEN;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        echo '<div class="wrap ruvelo-errors">';

        if ($issue > 0) {
            self::show($issue);
        } elseif ($tab === 'settings') {
            self::header(true);
            require dirname(__DIR__, 2).'/views/settings.php';
        } else {
            self::index(in_array($tab, [Store::OPEN, Store::RESOLVED, Store::IGNORED, Store::ALL], true) ? $tab : Store::OPEN);
        }

        echo '</div>';
    }

    /** The title, with the way to the settings, or back from them. */
    public static function header(bool $back = false): void
    {
        echo '<div class="errors-top"><h1>'.esc_html__('Errors', 'ruvelo-errors').'</h1>';
        echo $back
            ? '<a href="'.esc_url(self::url()).'">'.esc_html__('← All errors', 'ruvelo-errors').'</a>'
            : '<a href="'.esc_url(self::url(['tab' => 'settings'])).'">'.esc_html__('Settings', 'ruvelo-errors').'</a>';
        echo '</div><hr class="wp-header-end">';
    }

    private static function index(string $status): void
    {
        global $wpdb;

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters of a list that changes nothing
        $search = isset($_GET['q']) ? trim(sanitize_text_field(wp_unslash($_GET['q']))) : '';
        $sort = isset($_GET['sort']) && $_GET['sort'] === 'count' ? 'count' : 'last';
        $period = isset($_GET['period']) ? sanitize_key(wp_unslash($_GET['period'])) : '';
        $source = isset($_GET['source']) ? sanitize_text_field(wp_unslash($_GET['source'])) : '';
        $paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $period = isset(self::PERIODS[$period]) ? $period : '';
        $issues = Store::issues();
        $where = $status === Store::ALL ? '1=1' : $wpdb->prepare('status = %s', $status);

        if ($period !== '') {
            $where .= $wpdb->prepare(' AND last_seen >= %s', gmdate('Y-m-d H:i:s', time() - self::PERIODS[$period]));
        }

        if ($source !== '' && str_contains($source, ':')) {
            [$type, $slug] = explode(':', $source, 2);
            $where .= $wpdb->prepare(' AND source_type = %s AND source_slug = %s', $type, $slug);
        }

        if ($search !== '') {
            $like = '%'.$wpdb->esc_like($search).'%';
            $where .= $wpdb->prepare(' AND (message LIKE %s OR type LIKE %s OR file LIKE %s OR source_name LIKE %s)', $like, $like, $like, $like);
        }

        $order = $sort === 'count' ? 'occurrences DESC, last_seen DESC' : 'last_seen DESC';

        // $where is prepared above, $order is one of two literals.
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$issues} WHERE {$where}");
        /** @var list<IssueRow> $rows */
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$issues} WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d", self::PER_PAGE, ($paged - 1) * self::PER_PAGE));
        $sources = (array) $wpdb->get_results("SELECT source_type, source_slug, MAX(source_name) AS source_name, COUNT(*) AS issues FROM {$issues} GROUP BY source_type, source_slug ORDER BY issues DESC LIMIT 30");
        $trends = Store::daily(array_map(static fn (object $row): int => (int) $row->id, $rows), 14);
        $counts = Store::statusCounts();
        $pages = (int) ceil($total / self::PER_PAGE);
        $keep = ['q' => $search, 'sort' => $sort === 'last' ? '' : $sort, 'period' => $period, 'source' => $source];

        self::header();
        require dirname(__DIR__, 2).'/views/index.php';
    }

    private static function show(int $id): void
    {
        global $wpdb;

        $issues = Store::issues();
        $occurrences = Store::occurrences();
        /** @var IssueRow|null $issue */
        $issue = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$issues} WHERE id = %d", $id));

        if ($issue === null) {
            self::header(true);
            echo '<p>'.esc_html__('This error no longer exists: it was deleted or pruned.', 'ruvelo-errors').'</p>';

            return;
        }

        $list = (array) $wpdb->get_results($wpdb->prepare("SELECT id, created_at FROM {$occurrences} WHERE issue_id = %d ORDER BY id DESC LIMIT %d", $id, Store::KEEP_PER_ISSUE));
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- which occurrence to show
        $chosen = isset($_GET['occurrence']) ? absint($_GET['occurrence']) : (int) ($list[0]->id ?? 0);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $row = $chosen > 0 ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$occurrences} WHERE id = %d AND issue_id = %d", $chosen, $id)) : null;
        $occurrence = $row === null ? null : json_decode((string) $row->data, true);
        $occurrence = $row !== null && is_array($occurrence) ? $occurrence + ['created_at' => (string) $row->created_at] : null;
        $trend = Store::daily([$id], 30)[$id];
        $markdown = Markdown::for($issue, $occurrence);

        require dirname(__DIR__, 2).'/views/show.php';
    }

    /** Resolve, ignore, reopen or delete one issue, or resolve every open one. */
    public static function status(): void
    {
        global $wpdb;

        check_admin_referer('ruvelo_errors_status');
        self::authorise();

        $id = isset($_POST['issue']) ? absint($_POST['issue']) : 0;
        $to = isset($_POST['to']) ? sanitize_key(wp_unslash($_POST['to'])) : '';

        if ($to === 'delete' && $id > 0) {
            Store::delete($id);
            self::back(self::url(['deleted' => 1]));
        }

        if ($to === 'resolve-all') {
            $issues = Store::issues();

            foreach ((array) $wpdb->get_col($wpdb->prepare("SELECT id FROM {$issues} WHERE status = %s", Store::OPEN)) as $open) {
                Store::setStatus((int) $open, Store::RESOLVED);
            }

            self::back(self::url());
        }

        Store::setStatus($id, $to);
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

        $id = self::storeTestError();

        self::back($id > 0 ? self::url(['issue' => $id]) : self::url(['tab' => 'settings']));
    }

    /** Stores the test error now, and gives its issue's id (0 if it wasn't stored). */
    public static function storeTestError(): int
    {
        global $wpdb;

        $recorder = Recorder::instance();
        $recorder->exception(new \RuntimeException(__('Test error from Ruvelo Errors: capture, storage and alerts work.', 'ruvelo-errors')));
        $fingerprint = array_key_first($recorder->pending());
        $recorder->flush();

        $issues = Store::issues();

        return (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$issues} WHERE fingerprint = %s", (string) $fingerprint));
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
        /* translators: %s: how long ago, such as "3 minutes", already in the site's language */
        $ago = sprintf(_x('%s ago', 'time', 'ruvelo-errors'), human_time_diff($time));
        $exact = self::date($gmt);

        // human_time_diff() speaks the site's language; "ago" is ours. Until it's translated
        // into that language, show the date WordPress writes, rather than half a phrase in each.
        if (! is_textdomain_loaded('ruvelo-errors') && ! str_starts_with(determine_locale(), 'en')) {
            [$ago, $exact] = [$exact, human_time_diff($time)];
        }

        return '<time datetime="'.esc_attr(gmdate('c', $time)).'"'.($exact !== '' ? ' title="'.esc_attr($exact).'"' : '').'>'.esc_html($ago).'</time>';
    }

    /** A stored UTC time, in the site's timezone and format. */
    public static function date(?string $gmt, string $format = ''): string
    {
        if ($gmt === null || $gmt === '') {
            return '';
        }

        $date = wp_date($format !== '' ? $format : get_option('date_format').' '.get_option('time_format'), (int) strtotime($gmt.' UTC'));

        return is_string($date) ? $date : '';
    }

    /** A form button that changes an issue's status. */
    public static function button(int $id, string $to, string $label, string $class = 'button'): string
    {
        return '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"'.($to === 'delete' ? ' data-confirm="delete"' : '').'>'
            .wp_nonce_field('ruvelo_errors_status', '_wpnonce', true, false)
            .'<input type="hidden" name="action" value="ruvelo_errors_status">'
            .'<input type="hidden" name="issue" value="'.esc_attr((string) $id).'">'
            .'<input type="hidden" name="to" value="'.esc_attr($to).'">'
            .'<button type="submit" class="'.esc_attr($class).'">'.esc_html($label).'</button></form>';
    }

    /**
     * Bars for a series of counts, each as tall as its share of the highest.
     *
     * @param  array<string, int>  $series  Y-m-d => count
     */
    public static function bars(array $series, int $least): string
    {
        $peak = max(1, ...array_values($series));
        $html = '';

        foreach ($series as $day => $n) {
            $height = $n === 0 ? 4 : max($least, (int) round($n / $peak * 100));
            $html .= '<i'.($n === 0 ? ' class="errors-zero"' : '').' style="--p:'.$height.'%" title="'.esc_attr(self::date($day.' 12:00:00', (string) get_option('date_format')).': '.number_format_i18n($n)).'"></i>';
        }

        return $html;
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
}
