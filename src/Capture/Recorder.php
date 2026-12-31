<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Capture;

use Ruvelo\WP\Errors\Notifier;
use Ruvelo\WP\Errors\Store;

defined('ABSPATH') || exit;

/**
 * Reads each error into a report, holds them until the request ends, and
 * writes them in one go: a page that logs the same warning a thousand
 * times writes it once, counted a thousand times.
 */
final class Recorder
{
    /** Distinct errors kept from one request: a broken loop shouldn't fill the table. */
    private const MAX_PER_REQUEST = 30;

    private static ?self $instance = null;

    /** @var array<string, array<string, mixed>> fingerprint => report */
    private array $reports = [];

    /** @var array<string, mixed>|null */
    private ?array $request = null;

    private readonly Source $source;

    private readonly StackTrace $trace;

    private readonly Redactor $redactor;

    public function __construct(?Source $source = null)
    {
        $this->source = $source ?? new Source;
        $this->trace = new StackTrace($this->source);
        $words = ['password', 'passwd', 'pwd', 'pass1', 'pass2', 'secret', 'token', 'key', 'apikey', 'auth', 'authorization', 'cookie', 'session', 'credential', 'private', 'card', 'cvv', 'cvc', 'iban', 'ssn', 'signature', 'otp', 'pin', 'hash', 'jwt', 'nonce'];
        $filtered = function_exists('apply_filters') ? apply_filters('ruvelo_errors_redact', $words) : $words;
        $this->redactor = new Redactor(is_array($filtered) ? array_values(array_filter($filtered, 'is_string')) : $words);
    }

    public static function instance(): self
    {
        return self::$instance ??= new self;
    }

    /** @param  array<int, array<string, mixed>>  $trace */
    public function error(int $level, string $message, string $file, int $line, array $trace): void
    {
        $this->add(Fingerprint::levelName($level), $message, $file, $line, $this->trace->frames($file, $line, $trace));
    }

    public function exception(\Throwable $e): void
    {
        $previous = [];

        for ($p = $e->getPrevious(), $depth = 0; $p !== null && $depth < 3; $p = $p->getPrevious(), $depth++) {
            $previous[] = [
                'exception' => Fingerprint::className($p),
                'message' => Text::clean($this->redactor->message($p->getMessage()), 500),
                'where' => $this->source->relative($p->getFile()).':'.$p->getLine(),
            ];
        }

        $this->add(Fingerprint::className($e), $e->getMessage(), $e->getFile(), $e->getLine(), $this->trace->frames($e->getFile(), $e->getLine(), $e->getTrace()), $previous);
    }

    /**
     * A fatal error has no trace of its own, but an uncaught exception's
     * message carries one as text: "Uncaught Error: … in file:12\nStack trace:\n#0 …".
     */
    public function fatal(int $level, string $message, string $file, int $line): void
    {
        $type = Fingerprint::levelName($level);
        $trace = [];

        if (preg_match('/^Uncaught ([\w\\\\]+): (.*?) in (\S+?):(\d+)\s*\nStack trace:\n(.*)$/s', $message, $m)) {
            [$type, $message, $file, $line] = [Text::clean($m[1], 190), $m[2], $m[3], (int) $m[4]];
            $trace = self::textTrace($m[5]);
        } else {
            $message = (string) preg_replace('/\s*\nStack trace:\n.*$/s', '', $message);
        }

        $this->add($type, $message, $file, $line, $this->trace->frames($file, $line, $trace));
    }

    /** Writes what the request collected. */
    public function flush(): void
    {
        $reports = $this->reports;
        $this->reports = [];

        if ($reports === []) {
            return;
        }

        $store = new Store;
        $notify = false;

        foreach ($reports as $report) {
            $event = $store->write($report);

            if ($event === 'created' || $event === 'regressed') {
                $notify = true;
                self::announce($event, $store->lastIssue, $report);
            }
        }

        if ($notify) {
            Notifier::schedule();
        }
    }

    /**
     * The ruvelo_errors_issue_created and _regressed actions, with the issue's
     * id and the report. A listener that fails is left out: it can't cost
     * the next report, or the page.
     *
     * @param  array<string, mixed>  $report
     */
    private static function announce(string $event, int $id, array $report): void
    {
        try {
            do_action('ruvelo_errors_issue_'.$event, $id, $report);
        } catch (\Throwable) {
            // Not ours to report: it would be recorded while recording.
        }
    }

    /** @return array<string, array<string, mixed>> For tests and the "send a test error" button. */
    public function pending(): array
    {
        return $this->reports;
    }

    /**
     * @param  list<array{file: string, line: int, function: string, own: bool, code?: array<int, string>}>  $frames
     * @param  list<array{exception: string, message: string, where: string}>  $previous
     */
    private function add(string $type, string $message, string $file, int $line, array $frames, array $previous = []): void
    {
        $message = Text::clean($this->redactor->message($message), 2000);
        $relative = Text::clean($this->source->relative($file), 500);
        $fingerprint = Fingerprint::for($type, $message, $relative, $frames);

        if (isset($this->reports[$fingerprint])) {
            $this->reports[$fingerprint]['count']++;

            return;
        }

        if (count($this->reports) >= self::MAX_PER_REQUEST) {
            return;
        }

        // Whose code: the first plugin or theme in the trace, else the file itself.
        $own = StackTrace::ownFrame($frames);
        $source = $this->source->of($own !== null ? (string) $this->source->absolute($own['file']) : $file);
        $header = $source['type'] === 'other' ? ['name' => '', 'version' => ''] : $this->source->header($source);

        $this->reports[$fingerprint] = [
            'fingerprint' => $fingerprint,
            'type' => $type,
            'message' => $message,
            'file' => $relative,
            'line' => $line,
            'source' => $source + $header,
            'count' => 1,
            'at' => gmdate('Y-m-d H:i:s'),
            'occurrence' => [
                'frames' => $frames,
                'previous' => $previous ?: null,
                'request' => $this->request(),
                'user_id' => self::userId(),
                'versions' => array_filter([
                    'wordpress' => (string) ($GLOBALS['wp_version'] ?? ''),
                    'php' => PHP_VERSION,
                    'source' => $header['version'],
                ]),
            ],
        ];
    }

    /**
     * Where the error happened, and what was asked: the page, the admin
     * screen, the AJAX action or REST route, a cron run or a WP-CLI command.
     *
     * @return array<string, mixed>
     */
    private function request(): array
    {
        if ($this->request !== null) {
            return $this->request;
        }

        if (PHP_SAPI === 'cli') {
            $argv = array_slice(array_map('strval', (array) ($GLOBALS['argv'] ?? [])), 1, 8);

            return $this->request = [
                'where' => defined('WP_CLI') && WP_CLI ? 'WP-CLI' : (self::doing('wp_doing_cron') ? 'Cron' : 'Command line'),
                'command' => Text::clean($this->redactor->message(implode(' ', $argv)), 500),
            ];
        }

        // Read to describe the request that failed, never acted on: no nonce applies.
        // phpcs:disable WordPress.Security.NonceVerification
        $uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
        $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD']))) : 'GET';
        $action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? Text::clean(sanitize_key(wp_unslash($_REQUEST['action'])), 100) : '';

        $where = match (true) {
            self::doing('wp_doing_cron') => 'Cron',
            self::doing('wp_doing_ajax') => 'AJAX'.($action !== '' ? ': '.$action : ''),
            (defined('REST_REQUEST') && REST_REQUEST) || str_contains($uri, '/wp-json/') || isset($_GET['rest_route']) => 'REST API',
            (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) => 'XML-RPC',
            str_contains($uri, '/wp-admin/') || str_contains($uri, 'wp-login.php') => 'Admin',
            default => 'Site',
        };

        $request = [
            'where' => $where,
            'method' => Text::clean($method, 10),
            'url' => Text::clean($this->redactor->url((is_ssl() ? 'https' : 'http').'://'.$host.$uri), 1000),
            'referrer' => isset($_SERVER['HTTP_REFERER']) ? Text::clean($this->redactor->url(esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER']))), 500) : null,
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? Text::clean(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 300) : null,
        ];

        // Form fields, never their files, and secrets blanked.
        if ($method === 'POST' && $_POST !== []) {
            $request['post'] = $this->redactor->values(array_slice((array) wp_unslash($_POST), 0, 50, true)); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- stored as text, escaped when shown, secrets blanked
        }
        // phpcs:enable WordPress.Security.NonceVerification

        return $this->request = array_filter($request, static fn ($v) => $v !== null && $v !== '');
    }

    private static function userId(): ?int
    {
        // Before plugins have loaded, asking who's signed in sets it too early.
        if (! function_exists('did_action') || ! did_action('plugins_loaded') || ! function_exists('get_current_user_id')) {
            return null;
        }

        $id = get_current_user_id();

        return $id > 0 ? $id : null;
    }

    private static function doing(string $function): bool
    {
        return function_exists($function) && $function();
    }

    /**
     * "#0 /path/file.php(12): Foo->bar()" lines, back into a trace.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function textTrace(string $text): array
    {
        $trace = [];

        foreach (explode("\n", $text) as $row) {
            if (preg_match('/^#\d+ (.+?)\((\d+)\): (.+)$/', trim($row), $m)) {
                $call = $m[3];
                $function = (string) preg_replace('/\(.*$/s', '', $call);
                $parts = preg_split('/(->|::)/', $function, 2, PREG_SPLIT_DELIM_CAPTURE) ?: [$function];
                $trace[] = count($parts) === 3
                    ? ['file' => $m[1], 'line' => (int) $m[2], 'class' => $parts[0], 'type' => $parts[1], 'function' => $parts[2]]
                    : ['file' => $m[1], 'line' => (int) $m[2], 'function' => $function];
            }
        }

        return $trace;
    }
}
