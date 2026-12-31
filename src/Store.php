<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors;

defined('ABSPATH') || exit;

// The plugin's own tables: no WordPress API reads or writes them, and
// their names come from $wpdb->prefix, never from input.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * The three tables: issues (one per distinct error), occurrences (the
 * latest few times it happened, with their trace and request) and counts
 * (how many times a day, for the trends).
 *
 * @phpstan-type IssueRow object{id: string, fingerprint: string, type: string, message: string, file: string, line: string, source_type: string, source_slug: string, source_name: string, source_version: string, status: string, occurrences: string, first_seen: string, last_seen: string, resolved_at: string|null, regressed_at: string|null, notify: string}
 */
final class Store
{
    public const SCHEMA = '2';

    public const OPEN = 'open';

    public const RESOLVED = 'resolved';

    public const IGNORED = 'ignored';

    public const ALL = 'all';

    public const KEEP_PER_ISSUE = 20;

    /** The id of the issue the last write() went to. */
    public int $lastIssue = 0;

    public static function issues(): string
    {
        global $wpdb;

        return $wpdb->prefix.'ruvelo_errors_issues';
    }

    public static function occurrences(): string
    {
        global $wpdb;

        return $wpdb->prefix.'ruvelo_errors_occurrences';
    }

    public static function counts(): string
    {
        global $wpdb;

        return $wpdb->prefix.'ruvelo_errors_counts';
    }

    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH.'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $issues = self::issues();
        $occurrences = self::occurrences();

        dbDelta("CREATE TABLE {$issues} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  fingerprint char(64) NOT NULL,
  type varchar(190) NOT NULL,
  message text NOT NULL,
  file varchar(500) NOT NULL DEFAULT '',
  line int(10) unsigned NOT NULL DEFAULT 0,
  source_type varchar(20) NOT NULL DEFAULT '',
  source_slug varchar(190) NOT NULL DEFAULT '',
  source_name varchar(190) NOT NULL DEFAULT '',
  source_version varchar(50) NOT NULL DEFAULT '',
  status varchar(10) NOT NULL DEFAULT 'open',
  occurrences bigint(20) unsigned NOT NULL DEFAULT 0,
  first_seen datetime NOT NULL,
  last_seen datetime NOT NULL,
  resolved_at datetime DEFAULT NULL,
  regressed_at datetime DEFAULT NULL,
  notify tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY fingerprint (fingerprint),
  KEY status_last_seen (status,last_seen),
  KEY notify (notify)
) {$charset};");

        dbDelta("CREATE TABLE {$occurrences} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  issue_id bigint(20) unsigned NOT NULL,
  created_at datetime NOT NULL,
  url varchar(1000) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned DEFAULT NULL,
  data longtext NOT NULL,
  PRIMARY KEY  (id),
  KEY issue_id (issue_id,id),
  KEY created_at (created_at)
) {$charset};");

        $counts = self::counts();

        dbDelta("CREATE TABLE {$counts} (
  issue_id bigint(20) unsigned NOT NULL,
  day date NOT NULL,
  count bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (issue_id,day),
  KEY day (day)
) {$charset};");

        // Errors recorded before the counts existed get their days from the occurrences kept, so their trend isn't blank.
        if ($wpdb->get_var("SELECT COUNT(*) FROM {$counts}") === '0') { // phpcs:ignore WordPress.DB
            $occurrences = self::occurrences();
            $wpdb->query("INSERT INTO {$counts} (issue_id, day, count) SELECT issue_id, DATE(created_at), COUNT(*) FROM {$occurrences} GROUP BY issue_id, DATE(created_at)"); // phpcs:ignore WordPress.DB
        }

        update_option('ruvelo_errors_schema', self::SCHEMA, true);
    }

    public static function drop(): void
    {
        global $wpdb;

        $wpdb->query('DROP TABLE IF EXISTS '.self::counts()); // phpcs:ignore WordPress.DB
        $wpdb->query('DROP TABLE IF EXISTS '.self::occurrences()); // phpcs:ignore WordPress.DB
        $wpdb->query('DROP TABLE IF EXISTS '.self::issues()); // phpcs:ignore WordPress.DB
        delete_option('ruvelo_errors_schema');
    }

    /**
     * Writes one report: a new issue, one seen again, or one resolved that
     * came back (reopened, once, by whichever request sees it first). An
     * ignored issue is only counted.
     *
     * @param  array<string, mixed>  $report
     * @return 'created'|'regressed'|'seen'|'ignored'|'skipped'
     */
    public function write(array $report): string
    {
        global $wpdb;

        if (! $wpdb instanceof \wpdb || get_option('ruvelo_errors_schema') !== self::SCHEMA || ! $this->allowed()) {
            return 'skipped';
        }

        $suppressed = $wpdb->suppress_errors(true);

        try {
            return $this->writeNow($report);
        } finally {
            $wpdb->suppress_errors($suppressed);
        }
    }

    /**
     * @param  array<string, mixed>  $report
     * @return 'created'|'regressed'|'seen'|'ignored'|'skipped'
     */
    private function writeNow(array $report): string
    {
        global $wpdb;

        $issues = self::issues();
        $source = (array) $report['source'];

        $fingerprint = (string) $report['fingerprint'];
        $issue = $this->find($fingerprint);
        $event = 'seen';

        if ($issue === null) {
            $created = $wpdb->insert($issues, [
                'fingerprint' => $report['fingerprint'],
                'type' => $report['type'],
                'message' => $report['message'],
                'file' => $report['file'],
                'line' => $report['line'],
                'source_type' => $source['type'] ?? '',
                'source_slug' => $source['slug'] ?? '',
                'source_name' => $source['name'] ?? '',
                'source_version' => $source['version'] ?? '',
                'status' => self::OPEN,
                'occurrences' => $report['count'],
                'first_seen' => $report['at'],
                'last_seen' => $report['at'],
            ], ['%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s']);

            // Another request may have created it a moment ago: then it's one seen again.
            $issue = $created ? ['id' => (int) $wpdb->insert_id, 'status' => self::OPEN, 'occurrences' => (int) $report['count']] : $this->find($fingerprint);
            $event = $created ? 'created' : 'seen';

            if ($issue === null) {
                return 'skipped';
            }
        }

        if ($event === 'seen') {
            // Counted in the database, not here: requests at the same moment add up.
            $wpdb->query($wpdb->prepare(
                "UPDATE {$issues} SET occurrences = occurrences + %d, last_seen = %s, message = %s, line = %d, source_version = %s WHERE id = %d",
                $report['count'], $report['at'], $report['message'], $report['line'], $source['version'] ?? '', $issue['id'],
            ));
        }

        $this->lastIssue = $issue['id'];
        $this->count($issue['id'], (string) $report['at'], (int) $report['count']);

        if ($issue['status'] === self::IGNORED) {
            return 'ignored';
        }

        if ($issue['status'] === self::RESOLVED) {
            $reopened = $wpdb->query($wpdb->prepare("UPDATE {$issues} SET status = %s, regressed_at = %s, resolved_at = NULL WHERE id = %d AND status = %s", self::OPEN, $report['at'], $issue['id'], self::RESOLVED));
            $event = $reopened ? 'regressed' : 'seen';
        }

        $occurrence = (array) $report['occurrence'];
        $occurrence['count'] = $report['count'];

        $wpdb->insert(self::occurrences(), [
            'issue_id' => $issue['id'],
            'created_at' => $report['at'],
            'url' => (string) ($occurrence['request']['url'] ?? $occurrence['request']['command'] ?? ''),
            'user_id' => $occurrence['user_id'],
            'data' => (string) wp_json_encode($occurrence, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
        ], ['%d', '%s', '%s', '%d', '%s']);

        if ($issue['occurrences'] > self::KEEP_PER_ISSUE) {
            $this->trim($issue['id']);
        }

        if ($event === 'created' || $event === 'regressed') {
            $wpdb->update($issues, ['notify' => 1], ['id' => $issue['id']], ['%d'], ['%d']);
        }

        return $event;
    }

    /**
     * The issue with this fingerprint, if there is one.
     *
     * @return array{id: int, status: string, occurrences: int}|null
     */
    private function find(string $fingerprint): ?array
    {
        global $wpdb;

        $issues = self::issues();
        $row = $wpdb->get_row($wpdb->prepare("SELECT id, status, occurrences FROM {$issues} WHERE fingerprint = %s", $fingerprint), ARRAY_A);

        if (! is_array($row)) {
            return null;
        }

        return ['id' => (int) $row['id'], 'status' => (string) $row['status'], 'occurrences' => (int) $row['occurrences']];
    }

    /** Adds to the issue's count for the day, in UTC like every date stored. */
    private function count(int $issueId, string $at, int $count): void
    {
        global $wpdb;

        $counts = self::counts();
        $day = substr($at, 0, 10);
        $add = static fn () => $wpdb->query($wpdb->prepare("UPDATE {$counts} SET count = count + %d WHERE issue_id = %d AND day = %s", $count, $issueId, $day));

        // Update first: most writes are for a day already counted. Two first writes at once: the second insert fails on the key, then updates.
        if ($add() === 0 && $wpdb->insert($counts, ['issue_id' => $issueId, 'day' => $day, 'count' => $count], ['%d', '%s', '%d']) === false) {
            $add();
        }
    }

    /**
     * Occurrences a day for the last $days days, oldest first, for each issue.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, int>> issue id => (Y-m-d => count)
     */
    public static function daily(array $ids, int $days): array
    {
        global $wpdb;

        $empty = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $empty[gmdate('Y-m-d', time() - $i * DAY_IN_SECONDS)] = 0;
        }

        $series = array_fill_keys($ids, $empty);

        if ($ids === []) {
            return $series;
        }

        $counts = self::counts();
        $in = implode(',', array_map('intval', $ids));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT issue_id, day, count FROM {$counts} WHERE issue_id IN ({$in}) AND day >= %s", (string) array_key_first($empty)));

        foreach ((array) $rows as $row) {
            if (isset($series[(int) $row->issue_id][(string) $row->day])) {
                $series[(int) $row->issue_id][(string) $row->day] = (int) $row->count;
            }
        }

        return $series;
    }

    /** @return array<string, int> status => number of issues */
    public static function statusCounts(): array
    {
        global $wpdb;

        $issues = self::issues();
        $counts = [self::OPEN => 0, self::RESOLVED => 0, self::IGNORED => 0];

        foreach ((array) $wpdb->get_results("SELECT status, COUNT(*) AS n FROM {$issues} GROUP BY status") as $row) {
            $counts[(string) $row->status] = (int) $row->n;
        }

        return $counts;
    }

    /**
     * Resolves, ignores or reopens an issue, and says so to anything listening
     * (the ruvelo_errors_issue_resolved, _ignored and _reopened actions).
     */
    public static function setStatus(int $id, string $to): bool
    {
        global $wpdb;

        $fields = match ($to) {
            self::RESOLVED => ['status' => self::RESOLVED, 'resolved_at' => gmdate('Y-m-d H:i:s')],
            self::IGNORED => ['status' => self::IGNORED, 'notify' => 0],
            self::OPEN => ['status' => self::OPEN, 'resolved_at' => null, 'regressed_at' => null],
            default => null,
        };

        $issues = self::issues();
        $from = $fields === null || $id < 1 ? null : $wpdb->get_var($wpdb->prepare("SELECT status FROM {$issues} WHERE id = %d", $id));

        // Nothing to do for an issue already there, so no action fires twice.
        if ($from === null || $from === $to || ! $wpdb->update($issues, $fields, ['id' => $id, 'status' => $from])) {
            return false;
        }

        do_action('ruvelo_errors_issue_'.($to === self::OPEN ? 'reopened' : $to), $id);

        return true;
    }

    /** Deletes an issue with its occurrences and counts. */
    public static function delete(int $id): void
    {
        global $wpdb;

        $wpdb->delete(self::occurrences(), ['issue_id' => $id], ['%d']);
        $wpdb->delete(self::counts(), ['issue_id' => $id], ['%d']);
        $wpdb->delete(self::issues(), ['id' => $id], ['%d']);
    }

    /** Only the latest occurrences of an issue are kept. */
    private function trim(int $issueId): void
    {
        global $wpdb;

        $occurrences = self::occurrences();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $cut = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$occurrences} WHERE issue_id = %d ORDER BY id DESC LIMIT 1 OFFSET %d", $issueId, self::KEEP_PER_ISSUE));

        if ($cut !== null) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query($wpdb->prepare("DELETE FROM {$occurrences} WHERE issue_id = %d AND id <= %d", $issueId, (int) $cut));
        }
    }

    /**
     * At most a few hundred writes a minute (RUVELO_ERRORS_RATE_LIMIT, 300
     * by default): an error on every page of a busy site mustn't turn into
     * a write on every page.
     */
    private function allowed(): bool
    {
        $limit = defined('RUVELO_ERRORS_RATE_LIMIT') ? (int) RUVELO_ERRORS_RATE_LIMIT : 300;

        if ($limit <= 0) {
            return true;
        }

        $minute = intdiv(time(), 60);

        if (wp_using_ext_object_cache()) {
            $key = 'writes:'.$minute;
            wp_cache_add($key, 0, 'ruvelo_errors', 120);

            return (int) wp_cache_incr($key, 1, 'ruvelo_errors') <= $limit;
        }

        $state = get_option('ruvelo_errors_rate');
        [$at, $count] = is_string($state) && str_contains($state, ':') ? array_map('intval', explode(':', $state, 2)) : [0, 0];
        $count = $at === $minute ? $count + 1 : 1;

        if ($count > $limit + 1) {
            return false; // already refused this minute: no need to write it down again
        }

        update_option('ruvelo_errors_rate', $minute.':'.$count, false);

        return $count <= $limit;
    }

    /**
     * Occurrences older than the retention period, and issues no longer
     * open that nobody has seen since.
     */
    public static function prune(int $days): void
    {
        global $wpdb;

        if ($days < 1 || get_option('ruvelo_errors_schema') !== self::SCHEMA) {
            return;
        }

        $before = gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
        $issues = self::issues();
        $occurrences = self::occurrences();

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query($wpdb->prepare("DELETE FROM {$occurrences} WHERE created_at < %s", $before));
        $wpdb->query($wpdb->prepare("DELETE FROM {$issues} WHERE status <> %s AND last_seen < %s", self::OPEN, $before));
        $wpdb->query("DELETE FROM {$occurrences} WHERE issue_id NOT IN (SELECT id FROM {$issues})");

        // Counts are kept at least a month, for the 30-day trend.
        $counts = self::counts();
        $wpdb->query($wpdb->prepare("DELETE FROM {$counts} WHERE day < %s", gmdate('Y-m-d', time() - max($days, 31) * DAY_IN_SECONDS)));
        $wpdb->query("DELETE FROM {$counts} WHERE issue_id NOT IN (SELECT id FROM {$issues})");
        // phpcs:enable
    }
}
