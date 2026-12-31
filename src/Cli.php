<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors;

use Ruvelo\WP\Errors\Admin\Markdown;
use Ruvelo\WP\Errors\Admin\Page;

defined('ABSPATH') || exit;

// The plugin's own tables: no WordPress API reads or writes them, and
// their names come from $wpdb->prefix, never from input.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Lists, shows and works on the errors Ruvelo Errors recorded.
 *
 * The same commands as Ruvelo Errors for Laravel's errors:list, errors:show…
 *
 * @phpstan-import-type IssueRow from Store
 */
final class Cli
{
    /**
     * Lists errors, latest first.
     *
     * ## OPTIONS
     *
     * [--status=<status>]
     * : open, resolved, ignored or all.
     * ---
     * default: open
     * ---
     *
     * [--source=<slug>]
     * : Only the errors of this plugin or theme.
     *
     * [--limit=<number>]
     * : How many.
     * ---
     * default: 20
     * ---
     *
     * [--format=<format>]
     * : table, json, csv, yaml, ids or count.
     * ---
     * default: table
     * ---
     *
     * ## EXAMPLES
     *
     *     wp ruvelo-errors list
     *     wp ruvelo-errors list --status=all --source=woocommerce --format=json
     *
     * @param  list<string>  $args
     * @param  array<string, string>  $assoc
     */
    public function list(array $args, array $assoc): void
    {
        global $wpdb;

        $status = $assoc['status'] ?? Store::OPEN;
        $issues = Store::issues();
        $where = $status === Store::ALL ? '1=1' : $wpdb->prepare('status = %s', $status);

        if (! empty($assoc['source'])) {
            $where .= $wpdb->prepare(' AND source_slug = %s', $assoc['source']);
        }

        /** @var list<IssueRow> $rows */
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$issues} WHERE {$where} ORDER BY last_seen DESC LIMIT %d", max(1, (int) ($assoc['limit'] ?? 20))));

        $items = array_map(static fn (object $issue): array => [
            'id' => (int) $issue->id,
            'status' => $issue->status,
            'type' => $issue->type,
            'message' => mb_strimwidth($issue->message, 0, 80, '…'),
            'caused_by' => Page::sourceLabel($issue),
            'count' => (int) $issue->occurrences,
            'last_seen' => $issue->last_seen,
        ], $rows);

        $format = $assoc['format'] ?? 'table';

        if ($format === 'ids') {
            $items = array_column($items, 'id');
        }

        \WP_CLI\Utils\format_items($format, $items, ['id', 'status', 'type', 'message', 'caused_by', 'count', 'last_seen']);
    }

    /**
     * Shows one error, with its latest occurrence.
     *
     * ## OPTIONS
     *
     * <id>
     * : The error's id.
     *
     * [--format=<format>]
     * : markdown (what "Copy as Markdown" gives) or json.
     * ---
     * default: markdown
     * ---
     *
     * @param  list<string>  $args
     * @param  array<string, string>  $assoc
     */
    public function show(array $args, array $assoc): void
    {
        global $wpdb;

        $issue = $this->issue((int) ($args[0] ?? 0));
        $occurrences = Store::occurrences();
        $data = $wpdb->get_var($wpdb->prepare("SELECT data FROM {$occurrences} WHERE issue_id = %d ORDER BY id DESC LIMIT 1", (int) $issue->id));
        $occurrence = is_string($data) ? json_decode($data, true) : null;
        $occurrence = is_array($occurrence) ? $occurrence : null;

        if (($assoc['format'] ?? 'markdown') === 'json') {
            \WP_CLI::line((string) wp_json_encode(['issue' => $issue, 'occurrence' => $occurrence], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return;
        }

        \WP_CLI::line(Markdown::for($issue, $occurrence));
    }

    /**
     * Resolves errors. One that happens again comes back as open.
     *
     * ## OPTIONS
     *
     * <id>...
     * : The errors' ids.
     *
     * @param  list<string>  $args
     */
    public function resolve(array $args): void
    {
        $this->set($args, Store::RESOLVED);
    }

    /**
     * Ignores errors: still counted, never shown as open or emailed.
     *
     * ## OPTIONS
     *
     * <id>...
     * : The errors' ids.
     *
     * @param  list<string>  $args
     */
    public function ignore(array $args): void
    {
        $this->set($args, Store::IGNORED);
    }

    /**
     * Reopens resolved or ignored errors.
     *
     * ## OPTIONS
     *
     * <id>...
     * : The errors' ids.
     *
     * @param  list<string>  $args
     */
    public function reopen(array $args): void
    {
        $this->set($args, Store::OPEN);
    }

    /**
     * Records a test error, emailed like a real one.
     */
    public function test(): void
    {
        $id = Page::storeTestError();

        if ($id < 1) {
            \WP_CLI::error('The test error could not be stored. Tools > Site Health says why.');
        }

        \WP_CLI::success(sprintf('Stored as error #%d: %s', $id, Page::url(['issue' => $id])));
    }

    /**
     * Deletes occurrences older than the retention period now (otherwise done daily).
     */
    public function prune(): void
    {
        Store::prune(Plugin::days());
        \WP_CLI::success(sprintf('Pruned what is older than %d days.', Plugin::days()));
    }

    /** @param  list<string>  $ids */
    private function set(array $ids, string $to): void
    {
        foreach ($ids as $id) {
            $this->issue((int) $id);
            Store::setStatus((int) $id, $to);
        }

        wp_cache_delete('open', 'ruvelo_errors');
        \WP_CLI::success(sprintf('%d %s %s.', count($ids), count($ids) === 1 ? 'error' : 'errors', $to === Store::OPEN ? 'reopened' : $to));
    }

    /** @return IssueRow */
    private function issue(int $id): object
    {
        global $wpdb;

        $issues = Store::issues();
        /** @var IssueRow|null $issue */
        $issue = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$issues} WHERE id = %d", $id));

        if ($issue === null) {
            \WP_CLI::error(sprintf('No error #%d.', $id));
            exit(1); // error() has already stopped the command
        }

        return $issue;
    }
}
