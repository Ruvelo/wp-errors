<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Tests\Feature;

use Ruvelo\WP\Errors\Capture\Recorder;
use Ruvelo\WP\Errors\Plugin;
use Ruvelo\WP\Errors\Store;
use Ruvelo\WP\Errors\Tests\TestCase;

/** On a network every site has its own errors, settings and events. */
final class MultisiteTest extends TestCase
{
    public function set_up(): void
    {
        if (! is_multisite()) {
            $this->markTestSkipped('Multisite only.');
        }

        parent::set_up();
    }

    public function test_a_site_is_set_up_on_its_first_visit_and_keeps_its_own_errors(): void
    {
        $site = self::factory()->blog->create();
        switch_to_blog($site);

        $this->assertFalse(get_option('ruvelo_errors_schema'), 'a network activation set up the main site only');
        $this->assertFalse(wp_next_scheduled(Plugin::PRUNE_HOOK));

        Plugin::setUp();

        $this->assertSame(Store::SCHEMA, get_option('ruvelo_errors_schema'));
        $this->assertNotFalse(wp_next_scheduled(Plugin::PRUNE_HOOK));

        $recorder = new Recorder;
        $this->warning($recorder, 'shop', 'Only on the second site');
        $recorder->flush();
        $this->assertCount(1, $this->issues());

        restore_current_blog();

        $this->assertCount(0, $this->issues(), 'the main site sees none of it');
    }

    public function test_a_deleted_site_takes_its_tables_with_it(): void
    {
        global $wpdb;

        $site = self::factory()->blog->create();
        $tables = apply_filters('wpmu_drop_tables', [], $site);
        $prefix = $wpdb->get_blog_prefix($site);

        $this->assertContains($prefix.'ruvelo_errors_issues', $tables);
        $this->assertContains($prefix.'ruvelo_errors_occurrences', $tables);
        $this->assertContains($prefix.'ruvelo_errors_counts', $tables);
    }
}
