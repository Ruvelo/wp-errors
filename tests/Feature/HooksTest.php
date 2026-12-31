<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Tests\Feature;

use Ruvelo\WP\Errors\Capture\Recorder;
use Ruvelo\WP\Errors\Health;
use Ruvelo\WP\Errors\Notifier;
use Ruvelo\WP\Errors\Store;
use Ruvelo\WP\Errors\Tests\TestCase;

/** The actions other code can listen to, and Site Health. */
final class HooksTest extends TestCase
{
    /** @var list<array{string, int}> */
    private array $heard = [];

    public function set_up(): void
    {
        parent::set_up();
        $this->heard = [];

        foreach (['created', 'regressed', 'resolved', 'ignored', 'reopened'] as $event) {
            add_action('ruvelo_errors_issue_'.$event, function (int $id) use ($event): void {
                $this->heard[] = [$event, $id];
            });
        }
    }

    public function test_each_change_is_announced_once_with_the_error_id(): void
    {
        $recorder = new Recorder;
        $this->warning($recorder);
        $recorder->flush();
        $id = (int) $this->issues()[0]->id;

        $this->warning($recorder);
        $recorder->flush();
        Store::setStatus($id, Store::RESOLVED);
        Store::setStatus($id, Store::RESOLVED);
        $this->warning($recorder);
        $recorder->flush();
        Store::setStatus($id, Store::IGNORED);
        Store::setStatus($id, Store::OPEN);

        $this->assertSame([['created', $id], ['resolved', $id], ['regressed', $id], ['ignored', $id], ['reopened', $id]], $this->heard);
    }

    public function test_a_listener_that_fails_costs_nothing(): void
    {
        add_action('ruvelo_errors_issue_created', static function (): void {
            throw new \RuntimeException('a broken listener');
        }, 5);

        $recorder = new Recorder;
        $this->warning($recorder, 'shop');
        $this->warning($recorder, 'forms', 'Another warning');
        $recorder->flush();

        $this->assertCount(2, $this->issues());
        $this->assertCount(2, $this->mailsScheduled());
    }

    public function test_site_health_says_what_is_wrong(): void
    {
        if (! wp_next_scheduled(Notifier::HOURLY)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', Notifier::HOURLY);
        }

        $this->assertSame('good', Health::alerts()['status']);
        update_option('ruvelo_errors_email', '');
        $this->assertSame('recommended', Health::alerts()['status']);

        $recording = Health::recording();
        $this->assertContains($recording['status'], ['good', 'recommended'], 'good, or recommended when mu-plugins is not writable here');
        $this->assertSame('ruvelo_errors_recording', $recording['test']);

        $info = Health::info([]);
        $this->assertSame(RUVELO_ERRORS_VERSION, $info['ruvelo-errors']['fields']['version']['value']);
    }

    /** @return list<int> The issues waiting for their alert */
    private function mailsScheduled(): array
    {
        return array_map('intval', array_column(array_filter($this->issues(), static fn (object $issue): bool => $issue->notify === '1'), 'id'));
    }
}
