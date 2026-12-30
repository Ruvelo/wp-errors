<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Tests\Feature;

use Ruvelo\WP\Errors\Capture\Recorder;
use Ruvelo\WP\Errors\Store;
use Ruvelo\WP\Errors\Tests\TestCase;

final class StoreTest extends TestCase
{
    /** @return array<string, mixed> */
    private function report(int $count = 1): array
    {
        $recorder = new Recorder;

        for ($i = 0; $i < $count; $i++) {
            $this->warning($recorder);
        }

        return array_values($recorder->pending())[0];
    }

    public function test_a_new_error_is_an_open_issue_to_tell_someone_about(): void
    {
        $this->assertSame('created', (new Store)->write($this->report(3)));

        [$issue] = $this->issues();
        $this->assertSame('open', $issue->status);
        $this->assertSame('3', $issue->occurrences);
        $this->assertSame('1', $issue->notify);
        $this->assertSame('plugin', $issue->source_type);
        $this->assertSame(1, $this->occurrences((int) $issue->id));
    }

    public function test_the_same_error_again_is_counted_on_the_same_issue(): void
    {
        $store = new Store;
        $store->write($this->report());
        global $wpdb;
        $wpdb->query('UPDATE '.Store::issues().' SET notify = 0'); // phpcs:ignore WordPress.DB

        $this->assertSame('seen', $store->write($this->report(2)));

        $issues = $this->issues();
        $this->assertCount(1, $issues);
        $this->assertSame('3', $issues[0]->occurrences);
        $this->assertSame('0', $issues[0]->notify);
    }

    public function test_a_resolved_error_that_happens_again_comes_back(): void
    {
        $store = new Store;
        $store->write($this->report());
        global $wpdb;
        $wpdb->query('UPDATE '.Store::issues()." SET status = 'resolved', notify = 0"); // phpcs:ignore WordPress.DB

        $this->assertSame('regressed', $store->write($this->report()));

        [$issue] = $this->issues();
        $this->assertSame('open', $issue->status);
        $this->assertNotNull($issue->regressed_at);
        $this->assertSame('1', $issue->notify);
    }

    public function test_an_ignored_error_is_only_counted(): void
    {
        $store = new Store;
        $store->write($this->report());
        global $wpdb;
        $wpdb->query('UPDATE '.Store::issues()." SET status = 'ignored', notify = 0"); // phpcs:ignore WordPress.DB

        $this->assertSame('ignored', $store->write($this->report()));

        [$issue] = $this->issues();
        $this->assertSame('2', $issue->occurrences);
        $this->assertSame(1, $this->occurrences((int) $issue->id));
        $this->assertSame('0', $issue->notify);
    }

    public function test_only_the_latest_twenty_occurrences_are_kept(): void
    {
        $store = new Store;

        for ($i = 0; $i < 25; $i++) {
            $store->write($this->report());
        }

        [$issue] = $this->issues();
        $this->assertSame('25', $issue->occurrences);
        $this->assertSame(20, $this->occurrences((int) $issue->id));
    }

    public function test_the_rate_limit_drops_writes_past_it(): void
    {
        update_option('ruvelo_errors_rate', intdiv(time(), 60).':300', false);

        $this->assertSame('skipped', (new Store)->write($this->report()));
        $this->assertSame([], $this->issues());
    }

    public function test_pruning_keeps_open_issues_and_drops_old_occurrences(): void
    {
        $store = new Store;
        $store->write($this->report());
        global $wpdb;
        $old = gmdate('Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS);
        $wpdb->query($wpdb->prepare('UPDATE '.Store::occurrences().' SET created_at = %s', $old)); // phpcs:ignore WordPress.DB
        $wpdb->query($wpdb->prepare('UPDATE '.Store::issues().' SET last_seen = %s', $old)); // phpcs:ignore WordPress.DB

        Store::prune(30);

        [$issue] = $this->issues();
        $this->assertSame(0, $this->occurrences((int) $issue->id));

        $wpdb->query('UPDATE '.Store::issues()." SET status = 'resolved'"); // phpcs:ignore WordPress.DB
        Store::prune(30);
        $this->assertSame([], $this->issues());
    }
}
