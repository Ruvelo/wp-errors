<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Tests\Feature;

use Ruvelo\WP\Errors\Admin\Markdown;
use Ruvelo\WP\Errors\Admin\Page;
use Ruvelo\WP\Errors\Capture\Recorder;
use Ruvelo\WP\Errors\Store;
use Ruvelo\WP\Errors\Tests\TestCase;

/** The list and the error page of 0.2: trends, search, filters, the trace and Copy as Markdown. */
final class PagesTest extends TestCase
{
    public function test_counts_add_up_by_day_and_make_the_trends(): void
    {
        $recorder = new Recorder;
        $this->warning($recorder);
        $this->warning($recorder);
        $recorder->flush();
        $this->warning($recorder);
        $recorder->flush();

        $id = (int) $this->issues()[0]->id;
        $series = Store::daily([$id], 14)[$id];

        $this->assertCount(14, $series);
        $this->assertSame(3, $series[gmdate('Y-m-d')]);
        $this->assertSame(3, array_sum($series));
    }

    public function test_the_list_shows_each_error_with_its_plugin_and_trend(): void
    {
        $recorder = new Recorder;
        $this->warning($recorder, 'shop');
        $recorder->flush();

        $html = $this->render();

        $this->assertStringContainsString('class="errors-row errors-head"', $html);
        $this->assertStringContainsString('Undefined array key &quot;total&quot;', $html);
        $this->assertStringContainsString('Plugin: shop', $html);
        $this->assertSame(14, substr_count($html, '<i '), 'one bar a day for 14 days');
        $this->assertStringContainsString('aria-current="page">Open <span class="errors-muted">1</span>', $html);
    }

    public function test_search_period_and_plugin_narrow_the_list(): void
    {
        $recorder = new Recorder;
        $this->warning($recorder, 'shop', 'Undefined array key "total"');
        $this->warning($recorder, 'forms', 'Undefined variable $field');
        $recorder->flush();

        $this->assertStringNotContainsString('Undefined array key', $this->render(['q' => 'field']));
        $this->assertStringContainsString('Undefined variable $field', $this->render(['q' => 'field']));
        $this->assertStringContainsString('No error matches “nothing like this”.', $this->render(['q' => 'nothing like this']));
        $this->assertStringNotContainsString('Undefined variable', $this->render(['source' => 'plugin:shop']));
        $this->assertStringContainsString('Undefined variable', $this->render(['period' => '24h']));
    }

    public function test_the_all_tab_shows_every_status_with_its_badge(): void
    {
        $recorder = new Recorder;
        $this->warning($recorder);
        $recorder->flush();
        Store::setStatus((int) $this->issues()[0]->id, Store::RESOLVED);

        $this->assertStringContainsString('No open errors.', $this->render());
        $this->assertStringContainsString('<span class="errors-badge errors-resolved">Resolved</span>', $this->render(['tab' => 'all']));
    }

    public function test_an_error_that_came_back_says_so(): void
    {
        $recorder = new Recorder;
        $this->warning($recorder);
        $recorder->flush();
        Store::setStatus((int) $this->issues()[0]->id, Store::RESOLVED);
        $this->warning($recorder);
        $recorder->flush();

        $this->assertStringContainsString('errors-regressed">Back again', $this->render());
    }

    public function test_the_error_page_has_its_numbers_trend_trace_and_markdown(): void
    {
        $recorder = new Recorder;
        $this->warning($recorder);
        $recorder->flush();
        $id = (int) $this->issues()[0]->id;

        $html = $this->render(['issue' => $id]);

        $this->assertStringContainsString('<h1 class="errors-title">Undefined array key &quot;total&quot;</h1>', $html, 'the headline is what went wrong');
        $this->assertStringContainsString('<span class="errors-type">Warning</span> in <code>Shop\\Cart-&gt;total()</code>', $html, 'and where, in the code');
        $this->assertStringNotContainsString('errors-message-box', $html, 'a short message is not repeated');
        $this->assertStringContainsString('Last 30 days', $html);
        $this->assertSame(30, substr_count($html, '<i '), 'one bar a day for 30 days');
        $this->assertStringContainsString('class="errors-frames"', $html);
        $this->assertStringContainsString('frames in WordPress and other plugins', $html);
        $this->assertStringContainsString('data-copy="errors-markdown"', $html);
        $this->assertStringContainsString('### Warning: Undefined array key "total"', html_entity_decode($html));
    }

    public function test_a_resolved_error_says_what_resolved_means(): void
    {
        $recorder = new Recorder;
        $this->warning($recorder);
        $recorder->flush();
        $id = (int) $this->issues()[0]->id;
        Store::setStatus($id, Store::RESOLVED);

        $html = $this->render(['issue' => $id]);

        $this->assertStringContainsString('class="errors-status errors-resolved">Resolved on', $html);
        $this->assertStringContainsString('it reopens as Back again', $html);
    }

    public function test_a_long_message_is_cut_in_the_headline_and_kept_whole_below(): void
    {
        $recorder = new Recorder;
        $this->warning($recorder, 'shop', str_repeat('word ', 60));
        $recorder->flush();

        $html = $this->render(['issue' => (int) $this->issues()[0]->id]);

        $this->assertStringContainsString('…</h1>', $html);
        $this->assertStringContainsString('errors-message-box', $html);
    }

    public function test_markdown_names_the_plugin_and_keeps_formatting_out(): void
    {
        $recorder = new Recorder;
        $this->warning($recorder, 'shop', 'Bad *value* in `field`');
        $recorder->flush();
        $issue = $this->issues()[0];

        $markdown = Markdown::for($issue, null);

        $this->assertStringStartsWith('### Warning: Bad \\*value\\* in \\`field\\`', $markdown);
        $this->assertStringContainsString('plugin **shop**', $markdown);
        $this->assertStringContainsString("```\nBad *value* in `field`\n```", $markdown);
    }

    public function test_markdown_says_when_the_source_is_unknown(): void
    {
        $recorder = new Recorder;
        $this->warning($recorder);
        $recorder->flush();
        $issue = $this->issues()[0];
        $issue->source_type = 'other';
        $issue->source_name = '';
        $issue->source_slug = '';

        $markdown = Markdown::for($issue, null);

        $this->assertStringContainsString('unknown source', $markdown);
        $this->assertStringNotContainsString('****', $markdown);
    }

    public function test_deleting_an_error_takes_its_counts_too(): void
    {
        global $wpdb;

        $recorder = new Recorder;
        $this->warning($recorder);
        $recorder->flush();
        Store::delete((int) $this->issues()[0]->id);

        $this->assertSame('0', $wpdb->get_var('SELECT COUNT(*) FROM '.Store::counts())); // phpcs:ignore WordPress.DB
    }

    public function test_pruning_keeps_a_month_of_counts_whatever_the_retention(): void
    {
        global $wpdb;

        $recorder = new Recorder;
        $this->warning($recorder);
        $recorder->flush();
        $id = (int) $this->issues()[0]->id;
        $counts = Store::counts();
        $wpdb->insert($counts, ['issue_id' => $id, 'day' => gmdate('Y-m-d', time() - 20 * DAY_IN_SECONDS), 'count' => 4]);
        $wpdb->insert($counts, ['issue_id' => $id, 'day' => gmdate('Y-m-d', time() - 40 * DAY_IN_SECONDS), 'count' => 9]);

        Store::prune(7);

        $this->assertSame(['1', '4'], $wpdb->get_col("SELECT count FROM {$counts} ORDER BY count")); // phpcs:ignore WordPress.DB
    }

    public function test_times_are_never_half_in_one_language_and_half_in_another(): void
    {
        $when = gmdate('Y-m-d H:i:s', time() - 120);
        $this->assertStringContainsString('>2 minutes ago</time>', Page::when($when));

        // A French site, with no French translation of the plugin yet: the date WordPress writes, not "2 minutes ago".
        add_filter('locale', static fn (): string => 'fr_FR');
        $this->assertStringNotContainsString(' ago', Page::when($when));
        $this->assertStringContainsString('title="2 minutes"', Page::when($when));
    }
}
