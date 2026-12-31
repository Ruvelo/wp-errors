<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors;

defined('ABSPATH') || exit;

/**
 * Hooks, activation, and the early loader.
 */
final class Plugin
{
    public const PRUNE_HOOK = 'ruvelo_errors_prune';

    private const LOADER = 'ruvelo-errors-early.php';

    public static function boot(): void
    {
        add_action(Notifier::HOOK, [Notifier::class, 'send']);
        add_action(Notifier::HOURLY, [Notifier::class, 'send']);
        add_action(self::PRUNE_HOOK, static fn () => Store::prune(self::days()));
        add_filter('site_status_tests', [Health::class, 'tests']);
        add_filter('debug_information', [Health::class, 'info']);

        // A new table layout is put in place by the first request, whatever it is:
        // until then nothing could be recorded, and an automatic update may see no admin for days.
        // On a network that's each site, the first time it's visited: a network
        // activation only sets up the site it was made from.
        if (get_option('ruvelo_errors_schema') !== Store::SCHEMA) {
            add_action('init', [self::class, 'setUp']);
        }

        // A site deleted from the network takes its errors with it.
        add_filter('wpmu_drop_tables', [self::class, 'siteTables'], 10, 2);

        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            \WP_CLI::add_command('ruvelo-errors', Cli::class);
        }

        if (is_admin()) {
            add_action('admin_init', [self::class, 'upgrade']);
            Admin\Page::register();
        }
    }

    public static function activate(): void
    {
        self::setUp();
        self::writeLoader();
    }

    /** This site's tables and its daily and hourly events. */
    public static function setUp(): void
    {
        Store::install();

        if (! wp_next_scheduled(self::PRUNE_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_HOOK);
        }

        // Alerts that couldn't go at once (the hourly limit, a mail failure) go within the hour.
        if (! wp_next_scheduled(Notifier::HOURLY)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', Notifier::HOURLY);
        }
    }

    public static function deactivate(bool $networkWide = false): void
    {
        // On a network the loader is shared, and other sites may still have the plugin
        // on: it stays until the plugin is deleted. It does nothing where it's off.
        if (! is_multisite()) {
            self::removeLoader();
        }

        wp_clear_scheduled_hook(self::PRUNE_HOOK);
        wp_clear_scheduled_hook(Notifier::HOOK);
        wp_clear_scheduled_hook(Notifier::HOURLY);
    }

    /** A new version may bring a new table layout, or a lost loader back. */
    public static function upgrade(): void
    {
        if (get_option('ruvelo_errors_schema') !== Store::SCHEMA) {
            self::setUp();
        }

        // A loader written by another version is brought up to date.
        if (self::loaderInstalled()) {
            if (file_get_contents(WPMU_PLUGIN_DIR.'/'.self::LOADER) !== self::loaderCode()) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file
                self::writeLoader();
            }
        } elseif (get_option('ruvelo_errors_loader_tried') !== RUVELO_ERRORS_VERSION) {
            update_option('ruvelo_errors_loader_tried', RUVELO_ERRORS_VERSION, false);
            self::writeLoader();
        }
    }

    /**
     * @param  list<string>  $tables
     * @return list<string>
     */
    public static function siteTables(array $tables, int $siteId): array
    {
        global $wpdb;

        $prefix = $wpdb->get_blog_prefix($siteId);

        foreach (['ruvelo_errors_counts', 'ruvelo_errors_occurrences', 'ruvelo_errors_issues'] as $table) {
            $tables[] = $prefix.$table;
        }

        return $tables;
    }

    public static function days(): int
    {
        return max(1, min(365, (int) get_option('ruvelo_errors_days', 30)));
    }

    /**
     * A must-use plugin loads before every other plugin, so errors while
     * they load are caught too. It's three lines that start this plugin's
     * capture, and do nothing once this plugin is gone or deactivated.
     * Where wp-content isn't writable, capture starts with this plugin
     * instead: a little later, and that's all.
     */
    public static function writeLoader(): bool
    {
        if (! defined('WPMU_PLUGIN_DIR') || (! is_dir(WPMU_PLUGIN_DIR) && ! wp_mkdir_p(WPMU_PLUGIN_DIR))) {
            return false;
        }

        $file = WPMU_PLUGIN_DIR.'/'.self::LOADER;

        if (! wp_is_writable(WPMU_PLUGIN_DIR) || (is_file($file) && ! wp_is_writable($file))) {
            return false;
        }

        // WP_Filesystem would ask for FTP credentials on some hosts: this is a few lines, or nothing.
        return file_put_contents($file, self::loaderCode()) !== false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
    }

    /**
     * The loader. It checks everything it relies on, the file and the
     * class, so a loader left from another version, or a plugin folder
     * removed by hand, never stops the site loading: capture then simply
     * starts with the plugin, or not at all.
     */
    public static function loaderCode(): string
    {
        $autoload = wp_normalize_path(dirname(RUVELO_ERRORS_FILE)).'/src/autoload.php';
        $basename = plugin_basename(RUVELO_ERRORS_FILE);
        $handler = Capture\Handler::class;

        // phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_var_export -- writes PHP string literals
        return "<?php\n"
            ."// Ruvelo Errors: starts error capture before the other plugins load.\n"
            ."// Written when the plugin was activated; removed when it's deactivated.\n"
            .'if (is_file('.var_export($autoload, true).') && (in_array('.var_export($basename, true).", (array) get_option('active_plugins', []), true) || isset(((array) get_site_option('active_sitewide_plugins', []))[".var_export($basename, true)."]))) {\n"
            .'    require_once '.var_export($autoload, true).";\n"
            .'    if (class_exists('.var_export($handler, true).")) {\n"
            .'        '.$handler."::start();\n"
            ."    }\n"
            ."}\n";
        // phpcs:enable WordPress.PHP.DevelopmentFunctions.error_log_var_export
    }

    public static function loaderInstalled(): bool
    {
        return defined('WPMU_PLUGIN_DIR') && is_file(WPMU_PLUGIN_DIR.'/'.self::LOADER);
    }

    public static function removeLoader(): void
    {
        if (self::loaderInstalled()) {
            wp_delete_file(WPMU_PLUGIN_DIR.'/'.self::LOADER);
        }
    }
}
