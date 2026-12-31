<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Tests\Feature;

use Ruvelo\WP\Errors\Plugin;
use Ruvelo\WP\Errors\Tests\TestCase;

final class LifecycleTest extends TestCase
{
    private string $loader;

    public function set_up(): void
    {
        parent::set_up();
        $this->loader = WPMU_PLUGIN_DIR.'/ruvelo-errors-early.php';
    }

    public function tear_down(): void
    {
        Plugin::removeLoader();
        parent::tear_down();
    }

    public function test_activation_writes_an_early_loader_that_checks_before_it_calls(): void
    {
        Plugin::activate();

        $this->assertFileExists($this->loader);
        $code = (string) file_get_contents($this->loader);
        $this->assertStringContainsString("class_exists('Ruvelo\\\\WP\\\\Errors\\\\Capture\\\\Handler')", $code);
        $this->assertStringContainsString('is_file(', $code);

        Plugin::deactivate();

        if (is_multisite()) {
            $this->assertFileExists($this->loader, 'other sites of the network may still use it');
        } else {
            $this->assertFileDoesNotExist($this->loader);
        }
    }

    public function test_a_loader_from_another_version_is_rewritten(): void
    {
        wp_mkdir_p(WPMU_PLUGIN_DIR);
        file_put_contents($this->loader, "<?php\nRuveloErrors\\Capture\\Handler::start();\n");

        Plugin::upgrade();

        $this->assertSame(Plugin::loaderCode(), file_get_contents($this->loader));
    }

    public function test_a_loader_with_the_plugin_gone_does_nothing(): void
    {
        $code = str_replace(dirname(RUVELO_ERRORS_FILE), '/nowhere/ruvelo-errors', Plugin::loaderCode());
        $file = get_temp_dir().'ruvelo-errors-loader-test.php';
        file_put_contents($file, $code);

        include $file; // would fatal if it didn't check

        unlink($file);
        $this->assertTrue(true);
    }
}
