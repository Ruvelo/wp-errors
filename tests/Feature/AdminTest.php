<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Tests\Feature;

use Ruvelo\WP\Errors\Admin\Page;
use Ruvelo\WP\Errors\Capture\Recorder;
use Ruvelo\WP\Errors\Tests\TestCase;
use WPDieException;

final class AdminTest extends TestCase
{
    private string $redirect = '';

    public function set_up(): void
    {
        parent::set_up();
        $this->redirect = '';
        // The handlers end with a redirect and exit: stop at the redirect.
        add_filter('wp_redirect', function (string $location): string {
            $this->redirect = $location;

            throw new \RuntimeException('redirected');
        });

        $recorder = new Recorder;
        $this->warning($recorder);
        $recorder->flush();
    }

    /** @param  array<string, string|int>  $post */
    private function post(string $action, array $post): void
    {
        $_POST = $post + ['_wpnonce' => wp_create_nonce($action)];
        $_REQUEST = $_POST;

        try {
            $action === 'ruvelo_errors_status' ? Page::status() : Page::settings();
        } catch (\RuntimeException $e) {
            $this->assertSame('redirected', $e->getMessage());
        }
    }

    public function test_an_administrator_resolves_ignores_and_deletes(): void
    {
        $this->admin();
        $id = (int) $this->issues()[0]->id;

        $this->post('ruvelo_errors_status', ['issue' => $id, 'to' => 'resolved']);
        $this->assertSame('resolved', $this->issues()[0]->status);
        $this->assertNotNull($this->issues()[0]->resolved_at);

        $this->post('ruvelo_errors_status', ['issue' => $id, 'to' => 'ignored']);
        $this->assertSame('ignored', $this->issues()[0]->status);

        $this->post('ruvelo_errors_status', ['issue' => $id, 'to' => 'delete']);
        $this->assertSame([], $this->issues());
        $this->assertSame(0, $this->occurrences($id));
    }

    public function test_someone_without_the_capability_is_refused(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        $id = (int) $this->issues()[0]->id;

        $this->expectException(WPDieException::class);

        try {
            $this->post('ruvelo_errors_status', ['issue' => $id, 'to' => 'resolved']);
        } finally {
            $this->assertSame('open', $this->issues()[0]->status);
        }
    }

    public function test_a_forged_request_is_refused(): void
    {
        $this->admin();
        $_POST = $_REQUEST = ['issue' => (int) $this->issues()[0]->id, 'to' => 'resolved', '_wpnonce' => 'forged'];

        $this->expectException(WPDieException::class);
        Page::status();
    }

    public function test_settings_keep_only_valid_values(): void
    {
        $this->admin();

        $this->post('ruvelo_errors_settings', ['email' => 'ops@example.org, not-an-email', 'level' => 'everything', 'days' => 9999]);

        $this->assertSame('ops@example.org', get_option('ruvelo_errors_email'));
        $this->assertSame('errors', get_option('ruvelo_errors_level'));
        $this->assertSame(365, (int) get_option('ruvelo_errors_days'));
    }

    public function test_the_pages_render_for_an_administrator(): void
    {
        $this->admin();
        $id = (int) $this->issues()[0]->id;

        foreach ([[], ['tab' => 'resolved'], ['tab' => 'settings'], ['issue' => $id]] as $query) {
            $_GET = $query;
            ob_start();
            Page::render();
            $html = (string) ob_get_clean();

            $this->assertStringContainsString('class="wrap ruvelo-errors"', $html);
        }

        $this->assertStringContainsString('Plugin: shop', $html);
        $this->assertStringContainsString('Stack trace', $html);
    }
}
