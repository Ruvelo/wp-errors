<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Tests\Feature;

use Ruvelo\WP\Errors\Capture\Recorder;
use Ruvelo\WP\Errors\Notifier;
use Ruvelo\WP\Errors\Plugin;
use Ruvelo\WP\Errors\Tests\TestCase;

final class NotifierTest extends TestCase
{
    private function newError(string $plugin = 'shop'): void
    {
        $recorder = new Recorder;
        $this->warning($recorder, $plugin);
        $recorder->flush();
    }

    public function test_new_errors_go_out_from_cron_in_one_email(): void
    {
        $this->newError('shop');
        $this->newError('forms');

        $this->assertNotFalse(wp_next_scheduled(Notifier::HOOK), 'sent a moment later, not from the failing request');
        $this->assertSame([], $this->mails);

        do_action(Notifier::HOOK);

        $this->assertCount(1, $this->mails);
        $this->assertSame([get_option('admin_email')], $this->mails[0]['to']);
        $this->assertStringContainsString('2 new errors', $this->mails[0]['subject']);
        $this->assertStringContainsString('Plugin: forms', $this->mails[0]['message']);
        $this->assertSame(['0', '0'], array_column($this->issues(), 'notify'));

        do_action(Notifier::HOOK);
        $this->assertCount(1, $this->mails, 'each error is emailed once');
    }

    public function test_no_address_sends_nothing_and_clears_the_queue(): void
    {
        update_option('ruvelo_errors_email', '');
        $this->newError();

        do_action(Notifier::HOOK);

        $this->assertSame([], $this->mails);
        $this->assertSame('0', $this->issues()[0]->notify);
    }

    public function test_past_the_hourly_limit_alerts_wait_for_the_next_hour(): void
    {
        update_option('ruvelo_errors_mails', intdiv(time(), 3600).':6', false);
        $this->newError();

        do_action(Notifier::HOURLY);

        $this->assertSame([], $this->mails);
        $this->assertSame('1', $this->issues()[0]->notify);
    }

    public function test_the_hourly_fallback_is_its_own_event(): void
    {
        Plugin::activate();

        $this->assertNotFalse(wp_next_scheduled(Notifier::HOURLY));
        $this->assertFalse(wp_next_scheduled(Notifier::HOOK), 'a pending hourly run must not hide the immediate one');

        Plugin::deactivate();
    }
}
