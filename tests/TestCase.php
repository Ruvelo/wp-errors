<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Tests;

use Ruvelo\WP\Errors\Admin\Page;
use Ruvelo\WP\Errors\Capture\Recorder;
use Ruvelo\WP\Errors\Store;
use WP_UnitTestCase;

abstract class TestCase extends WP_UnitTestCase
{
    /** @var list<array<string, mixed>> Every email wp_mail() was asked to send */
    protected array $mails = [];

    public function set_up(): void
    {
        parent::set_up();
        global $wpdb;

        // DELETE, not TRUNCATE: it stays inside the test's transaction.
        $wpdb->query('DELETE FROM '.Store::counts()); // phpcs:ignore WordPress.DB
        $wpdb->query('DELETE FROM '.Store::occurrences()); // phpcs:ignore WordPress.DB
        $wpdb->query('DELETE FROM '.Store::issues()); // phpcs:ignore WordPress.DB
        foreach (['ruvelo_errors_email', 'ruvelo_errors_level', 'ruvelo_errors_days', 'ruvelo_errors_rate', 'ruvelo_errors_mails'] as $option) {
            delete_option($option);
        }

        $this->mails = [];
        add_filter('pre_wp_mail', function ($pre, array $mail) {
            $this->mails[] = $mail;

            return true;
        }, 10, 2);
    }

    /**
     * A warning in a plugin's own code, called from WordPress's hooks.
     *
     * @param  array<int, array<string, mixed>>|null  $trace
     */
    protected function warning(Recorder $recorder, string $plugin = 'shop', string $message = 'Undefined array key "total"', ?array $trace = null): void
    {
        $recorder->error(E_WARNING, $message, WP_PLUGIN_DIR.'/'.$plugin.'/cart.php', 12, $trace ?? [
            ['function' => 'total', 'class' => 'Shop\\Cart', 'type' => '->', 'file' => ABSPATH.'wp-includes/class-wp-hook.php', 'line' => 324],
            ['function' => 'apply_filters', 'class' => 'WP_Hook', 'type' => '->', 'file' => ABSPATH.'wp-includes/plugin.php', 'line' => 205],
        ]);
    }

    /** @return list<object> */
    protected function issues(): array
    {
        global $wpdb;

        return $wpdb->get_results('SELECT * FROM '.Store::issues().' ORDER BY id'); // phpcs:ignore WordPress.DB
    }

    protected function occurrences(int $issueId): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.Store::occurrences().' WHERE issue_id = %d', $issueId)); // phpcs:ignore WordPress.DB
    }

    /**
     * A page of Tools → Errors, as an administrator sees it.
     *
     * @param  array<string, string|int>  $query
     */
    protected function render(array $query = []): string
    {
        $this->admin();
        $_GET = $query;
        ob_start();
        Page::render();
        $_GET = [];

        return (string) ob_get_clean();
    }

    protected function admin(): int
    {
        $id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($id);

        return $id;
    }
}
