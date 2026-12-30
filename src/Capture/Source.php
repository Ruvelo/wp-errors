<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Capture;

defined('ABSPATH') || exit;

/**
 * Where a file belongs: a plugin, a must-use plugin, a theme, or
 * WordPress itself. The answer every site owner wants first: whose code
 * is this?
 *
 * Paths are shown relative to the folder they belong to ("plugins/…",
 * "themes/…", "wp-includes/…"), so the same error reads the same on every
 * server, and a moved wp-content folder doesn't change it.
 */
final class Source
{
    /** @var array<string, string>|null Absolute root (with a trailing slash) => its label */
    private ?array $roots = null;

    /** @var array<string, array{name: string, version: string}> */
    private array $headers = [];

    /** @param  array<string, string>|null  $roots  For tests: absolute root => label */
    public function __construct(?array $roots = null)
    {
        $this->roots = $roots === null ? null : self::withSlashes($roots);
    }

    /**
     * @return array{type: string, slug: string} type is plugin, mu-plugin, theme, core or other
     */
    public function of(string $file): array
    {
        $relative = $this->relative($file);

        foreach (['plugins/' => 'plugin', 'mu-plugins/' => 'mu-plugin', 'themes/' => 'theme'] as $prefix => $type) {
            if (str_starts_with($relative, $prefix)) {
                $rest = substr($relative, strlen($prefix));
                $slug = str_contains($rest, '/') ? strstr($rest, '/', true) : $rest;

                // A single-file plugin is named after its file: hello.php.
                return ['type' => $type, 'slug' => (string) preg_replace('/\.php$/', '', (string) $slug)];
            }
        }

        if (str_starts_with($relative, 'wp-includes/') || str_starts_with($relative, 'wp-admin/') || preg_match('#^wp-[a-z-]+\.php$|^index\.php$|^xmlrpc\.php$#', $relative)) {
            return ['type' => 'core', 'slug' => 'wordpress'];
        }

        return ['type' => 'other', 'slug' => ''];
    }

    /**
     * Code a site owner or developer can act on: plugins, themes and
     * must-use plugins. Not WordPress itself, and not this plugin.
     */
    public function isOwn(string $file): bool
    {
        $source = $this->of($file);

        return in_array($source['type'], ['plugin', 'mu-plugin', 'theme'], true)
            && ! ($source['type'] === 'plugin' && $source['slug'] === $this->self())
            && ! str_contains($file, "eval()'d code");
    }

    public function relative(string $file): string
    {
        $file = str_replace('\\', '/', $file);

        foreach ($this->roots() as $root => $label) {
            if (str_starts_with($file, $root)) {
                return $label.substr($file, strlen($root));
            }
        }

        return $file;
    }

    /** The absolute path back from a relative one, to read a frame's code. */
    public function absolute(string $relative): ?string
    {
        if (str_starts_with($relative, '/')) {
            return $relative; // outside every known folder: it was never shortened
        }

        $core = null;

        foreach ($this->roots() as $root => $label) {
            if ($label === '') {
                $core ??= $root;
            } elseif (str_starts_with($relative, $label)) {
                return $root.substr($relative, strlen($label));
            }
        }

        return $core === null ? null : $core.$relative;
    }

    /**
     * The plugin's or theme's own name and version, read from its header.
     *
     * @param  array{type: string, slug: string}  $source
     * @return array{name: string, version: string}
     */
    public function header(array $source): array
    {
        $key = $source['type'].':'.$source['slug'];

        return $this->headers[$key] ??= $this->readHeader($source);
    }

    /**
     * @param  array{type: string, slug: string}  $source
     * @return array{name: string, version: string}
     */
    private function readHeader(array $source): array
    {
        $name = $source['slug'];
        $version = '';

        try {
            if ($source['type'] === 'core') {
                return ['name' => 'WordPress', 'version' => (string) ($GLOBALS['wp_version'] ?? '')];
            }

            if ($source['type'] === 'theme' && function_exists('wp_get_theme')) {
                $theme = wp_get_theme($source['slug']);

                return $theme->exists()
                    ? ['name' => (string) $theme->get('Name'), 'version' => (string) $theme->get('Version')]
                    : ['name' => $name, 'version' => ''];
            }

            if ($source['type'] === 'plugin' && function_exists('get_file_data') && defined('WP_PLUGIN_DIR')) {
                $dir = WP_PLUGIN_DIR.'/'.$source['slug'];
                $files = is_dir($dir) ? (glob($dir.'/*.php') ?: []) : array_filter([WP_PLUGIN_DIR.'/'.$source['slug'].'.php'], 'is_file');

                foreach ($files as $file) {
                    $data = get_file_data($file, ['name' => 'Plugin Name', 'version' => 'Version']);

                    if ($data['name'] !== '') {
                        return ['name' => Text::clean($data['name'], 190), 'version' => Text::clean($data['version'], 50)];
                    }
                }
            }
        } catch (\Throwable) {
            // A header that can't be read only costs the name.
        }

        return ['name' => $name, 'version' => $version];
    }

    /** This plugin's folder name, whatever it was renamed to. */
    public function self(): string
    {
        static $slug = null;

        return $slug ??= $this->of(dirname(__DIR__, 2).'/ruvelo-errors.php')['slug'];
    }

    /** @return array<string, string> */
    private function roots(): array
    {
        if ($this->roots !== null) {
            return $this->roots;
        }

        $roots = [];

        if (defined('WPMU_PLUGIN_DIR')) {
            $roots[WPMU_PLUGIN_DIR] = 'mu-plugins/';
        }

        if (defined('WP_PLUGIN_DIR')) {
            $roots[WP_PLUGIN_DIR] = 'plugins/';
        }

        // A plugin folder that's a symlink: PHP names its files by where they really are.
        foreach ((array) ($GLOBALS['wp_plugin_paths'] ?? []) as $dir => $real) {
            $roots[(string) $real] = 'plugins/'.basename((string) $dir).'/';
        }

        if (function_exists('get_theme_root')) {
            $roots[get_theme_root()] = 'themes/';
        } elseif (defined('WP_CONTENT_DIR')) {
            $roots[WP_CONTENT_DIR.'/themes'] = 'themes/';
        }

        if (defined('WP_CONTENT_DIR')) {
            $roots[WP_CONTENT_DIR] = 'wp-content/';
        }

        $roots[ABSPATH] = '';

        // PHP names files by their real path, which a symlinked folder doesn't match.
        foreach ($roots as $root => $label) {
            $real = realpath($root);

            if ($real !== false && $real !== $root) {
                $roots[$real] = $label;
            }
        }

        $roots = self::withSlashes($roots);

        // Longest first: a plugin folder sits inside wp-content, inside ABSPATH.
        uksort($roots, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        // Symlinked plugins are only known once plugins load: read again until then.
        if (function_exists('did_action') && did_action('plugins_loaded')) {
            $this->roots = $roots;
        }

        return $roots;
    }

    /**
     * @param  array<string, string>  $roots
     * @return array<string, string>
     */
    private static function withSlashes(array $roots): array
    {
        $clean = [];

        foreach ($roots as $root => $label) {
            $clean[rtrim(str_replace('\\', '/', (string) $root), '/').'/'] = $label;
        }

        uksort($clean, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $clean;
    }
}
