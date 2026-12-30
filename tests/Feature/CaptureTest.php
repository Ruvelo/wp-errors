<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Tests\Feature;

use Ruvelo\WP\Errors\Capture\Fingerprint;
use Ruvelo\WP\Errors\Capture\Recorder;
use Ruvelo\WP\Errors\Capture\Redactor;
use Ruvelo\WP\Errors\Capture\Source;
use Ruvelo\WP\Errors\Capture\StackTrace;
use Ruvelo\WP\Errors\Tests\TestCase;

final class CaptureTest extends TestCase
{
    private function source(): Source
    {
        return new Source([
            '/srv/site/' => '',
            '/srv/site/wp-content' => 'wp-content/',
            '/srv/site/wp-content/plugins' => 'plugins/',
            '/srv/site/wp-content/mu-plugins' => 'mu-plugins/',
            '/srv/site/wp-content/themes' => 'themes/',
            '/home/dev/ruvelo-errors' => 'plugins/ruvelo-errors/', // a symlinked plugin
        ]);
    }

    public function test_it_names_whose_code_a_file_is(): void
    {
        $s = $this->source();

        $this->assertSame(['type' => 'plugin', 'slug' => 'woocommerce'], $s->of('/srv/site/wp-content/plugins/woocommerce/includes/class-wc.php'));
        $this->assertSame(['type' => 'plugin', 'slug' => 'hello'], $s->of('/srv/site/wp-content/plugins/hello.php'));
        $this->assertSame(['type' => 'mu-plugin', 'slug' => 'cache'], $s->of('/srv/site/wp-content/mu-plugins/cache.php'));
        $this->assertSame(['type' => 'theme', 'slug' => 'astra'], $s->of('/srv/site/wp-content/themes/astra/functions.php'));
        $this->assertSame(['type' => 'core', 'slug' => 'wordpress'], $s->of('/srv/site/wp-includes/class-wp-hook.php'));
        $this->assertSame(['type' => 'core', 'slug' => 'wordpress'], $s->of('/srv/site/wp-settings.php'));
        $this->assertSame(['type' => 'other', 'slug' => ''], $s->of('/usr/share/php/thing.php'));
        $this->assertSame(['type' => 'plugin', 'slug' => 'ruvelo-errors'], $s->of('/home/dev/ruvelo-errors/src/Store.php'));
    }

    public function test_own_code_is_plugins_and_themes_but_not_core(): void
    {
        $s = $this->source();

        $this->assertTrue($s->isOwn('/srv/site/wp-content/themes/astra/functions.php'));
        $this->assertFalse($s->isOwn('/srv/site/wp-includes/plugin.php'));
        $this->assertSame('plugins/woocommerce/x.php', $s->relative('/srv/site/wp-content/plugins/woocommerce/x.php'));
        $this->assertSame('/srv/site/wp-content/plugins/woocommerce/x.php', $s->absolute('plugins/woocommerce/x.php'));
        $this->assertSame('/srv/site/wp-includes/plugin.php', $s->absolute('wp-includes/plugin.php'));
    }

    public function test_frames_start_where_it_happened_and_mark_own_code(): void
    {
        $frames = (new StackTrace($this->source()))->frames('/srv/site/wp-content/plugins/shop/cart.php', 12, [
            ['function' => 'total', 'class' => 'Shop\\Cart', 'type' => '->', 'file' => '/srv/site/wp-includes/class-wp-hook.php', 'line' => 324],
            ['function' => 'apply_filters', 'class' => 'WP_Hook', 'type' => '->', 'file' => '/srv/site/wp-includes/plugin.php', 'line' => 205],
        ], false);

        $this->assertSame(['file' => 'plugins/shop/cart.php', 'line' => 12, 'function' => 'Shop\\Cart->total', 'own' => true], $frames[0]);
        $this->assertSame('wp-includes/class-wp-hook.php', $frames[1]['file']);
        $this->assertFalse($frames[1]['own']);
        $this->assertSame($frames[0], StackTrace::ownFrame($frames));
    }

    public function test_the_same_error_is_the_same_issue_wherever_the_line_moved(): void
    {
        $frame = fn (int $line) => [['file' => 'plugins/shop/cart.php', 'line' => $line, 'function' => 'Shop\\Cart->total', 'own' => true]];

        $this->assertSame(Fingerprint::for('Warning', 'a', 'plugins/shop/cart.php', $frame(12)), Fingerprint::for('Warning', 'b', 'plugins/shop/cart.php', $frame(40)));
        $this->assertNotSame(Fingerprint::for('Warning', 'a', 'x', $frame(12)), Fingerprint::for('Notice', 'a', 'x', $frame(12)));
        // No own frame: the message decides, without its numbers and quoted values.
        $this->assertSame(Fingerprint::for('Warning', 'Order 12 "ab" failed', 'wp-includes/x.php', []), Fingerprint::for('Warning', 'Order 99 "cd" failed', 'wp-includes/x.php', []));
    }

    public function test_secrets_are_blanked(): void
    {
        $r = new Redactor(['password', 'token', 'key', 'pass1']);

        $this->assertSame(['user' => 'bob', 'pass1' => '[redacted]', 'api_key' => '[redacted]', 'monkey' => 'ok'], $r->values(['user' => 'bob', 'pass1' => 'x', 'api_key' => 'y', 'monkey' => 'ok']));
        $this->assertSame('https://a.test/?p=1&token=[redacted]', $r->url('https://a.test/?p=1&token=abc'));
        $this->assertSame('failed for token=[redacted]', $r->message('failed for token=abc123'));
    }

    public function test_one_request_writes_an_error_once_however_often_it_happened(): void
    {
        $recorder = new Recorder;

        for ($i = 0; $i < 3; $i++) {
            $this->warning($recorder);
        }

        $pending = $recorder->pending();
        $this->assertCount(1, $pending);
        $report = reset($pending);
        $this->assertSame(3, $report['count']);
        $this->assertSame('Warning', $report['type']);
        $this->assertSame(['type' => 'plugin', 'slug' => 'shop', 'name' => 'shop', 'version' => ''], $report['source']);
        $this->assertSame('plugins/shop/cart.php', $report['file']);
    }

    public function test_an_uncaught_exception_is_read_back_from_php_s_fatal_message(): void
    {
        $recorder = new Recorder;
        $plugin = WP_PLUGIN_DIR.'/shop/cart.php';
        $recorder->fatal(E_ERROR, "Uncaught RuntimeException: Order 12 failed for token=abc123 in {$plugin}:40\nStack trace:\n#0 ".ABSPATH."wp-includes/class-wp-hook.php(324): Shop\\Cart->save()\n#1 {main}\n  thrown in {$plugin} on line 40", ABSPATH.'wp-includes/x.php', 1);

        $report = array_values($recorder->pending())[0];
        $this->assertSame('RuntimeException', $report['type']);
        $this->assertSame('Order 12 failed for token=[redacted]', $report['message']);
        $this->assertSame(40, $report['line']);
        $this->assertSame('shop', $report['source']['slug']);
        $this->assertSame('Shop\\Cart->save', $report['occurrence']['frames'][0]['function']);
    }
}
