<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Capture;

defined('ABSPATH') || exit;

/**
 * PHP's error, exception and shutdown handlers, kept in line with
 * whatever else handles errors on the site (another tracker, a logger):
 * each is called as before, and PHP still logs what it would have.
 */
final class Handler
{
    /** Errors stored by default: everything but notices and deprecations. */
    public const ERRORS = E_WARNING | E_USER_WARNING | E_USER_ERROR | E_RECOVERABLE_ERROR | E_CORE_WARNING | E_COMPILE_WARNING;

    private const FATAL = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;

    private static bool $started = false;

    /** @var callable|null */
    private static $previousError = null;

    /** @var callable|null */
    private static $previousException = null;

    /** Memory set aside, so an out-of-memory fatal can still be written. */
    private static string $reserve = '';

    private static bool $busy = false;

    private static bool $fatalDone = false;

    public static function start(): void
    {
        if (self::$started || (defined('RUVELO_ERRORS_DISABLED') && RUVELO_ERRORS_DISABLED) || wp_installing()) {
            return;
        }

        self::$started = true;
        self::$reserve = str_repeat(' ', 32 * 1024);
        self::$previousError = set_error_handler([self::class, 'error']); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- this plugin is an error tracker

        // With nothing else handling exceptions, PHP reports an uncaught one
        // as a fatal error, trace included, which shutdown() stores: no
        // handler of ours is needed, and none should stand in PHP's way. One
        // is wrapped only to see the exceptions another handler would swallow.
        $previous = set_exception_handler([self::class, 'exception']);

        if ($previous === null) {
            restore_exception_handler();
        } else {
            self::$previousException = $previous;
        }
        register_shutdown_function([self::class, 'shutdown']);

        // WordPress's own "critical error" screen ends the request in a
        // shutdown function that runs before this one: the fatal error is
        // stored as that screen is drawn.
        add_filter('wp_php_error_args', [self::class, 'wordpressFatal'], 1, 2);
    }

    public static function started(): bool
    {
        return self::$started;
    }

    public static function error(int $level, string $message, string $file = '', int $line = 0): bool
    {
        // error_reporting() leaves the level out for an @-silenced call. Read, never changed.
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting, PluginCheck.CodeAnalysis.PHPErrorReporting.DirectErrorReportingCall
        if (! self::$busy && (error_reporting() & $level) && (self::levels() & $level)) {
            self::guard(static function () use ($level, $message, $file, $line): void {
                Recorder::instance()->error($level, $message, $file, $line, self::callers(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- the trace is what is stored
            });
        }

        if (self::$previousError !== null) {
            return (self::$previousError)($level, $message, $file, $line) !== false;
        }

        return false; // PHP logs it as it would have
    }

    public static function exception(\Throwable $e): void
    {
        self::guard(static function () use ($e): void {
            Recorder::instance()->exception($e);
            Recorder::instance()->flush();
        });

        if (self::$previousException !== null) {
            (self::$previousException)($e);
        }
    }

    /**
     * @param  array<string, mixed>  $error
     */
    public static function wordpressFatal(mixed $args, mixed $error): mixed
    {
        if (is_array($error) && ((int) ($error['type'] ?? 0) & self::FATAL)) {
            self::fatal($error);
        }

        return $args;
    }

    public static function shutdown(): void
    {
        self::$reserve = '';
        $error = error_get_last();

        if (is_array($error) && ($error['type'] & self::FATAL)) {
            self::fatal($error);
        }

        self::guard(static fn () => Recorder::instance()->flush());
    }

    /**
     * Which levels are stored: errors and warnings, and on request notices
     * and deprecations (a lot of them, on most sites).
     */
    public static function levels(): int
    {
        static $levels = null;

        if ($levels === null) {
            $setting = defined('RUVELO_ERRORS_LEVEL') ? (string) RUVELO_ERRORS_LEVEL : (string) get_option('ruvelo_errors_level', 'errors');
            $levels = match ($setting) {
                'notices' => self::ERRORS | E_NOTICE | E_USER_NOTICE,
                'all' => self::ERRORS | E_NOTICE | E_USER_NOTICE | E_DEPRECATED | E_USER_DEPRECATED,
                default => self::ERRORS,
            };
        }

        return $levels;
    }

    /** @param  array<string, mixed>  $error */
    private static function fatal(array $error): void
    {
        if (self::$fatalDone) {
            return;
        }

        self::$fatalDone = true;

        // The memory set aside is given back to write this one down.
        if (self::$reserve !== '') {
            self::$reserve = '';
        }

        $message = (string) ($error['message'] ?? '');

        if (str_contains($message, 'Allowed memory size')) {
            wp_raise_memory_limit('admin'); // room to write an out-of-memory error down
        }

        self::guard(static function () use ($error): void {
            Recorder::instance()->fatal((int) ($error['type'] ?? E_ERROR), (string) ($error['message'] ?? ''), (string) ($error['file'] ?? ''), (int) ($error['line'] ?? 0));
            Recorder::instance()->flush();
        });
    }

    /**
     * The calls that led to the error, from the function it happened in:
     * this handler's own frame, and any other handler that passed it on,
     * are left out.
     *
     * @param  array<int, array<string, mixed>>  $trace
     * @return array<int, array<string, mixed>>
     */
    private static function callers(array $trace): array
    {
        foreach ($trace as $index => $call) {
            if (($call['class'] ?? null) === self::class && ($call['function'] ?? null) === 'error') {
                return array_slice($trace, $index + 1);
            }
        }

        return $trace;
    }

    /** Our own errors are never stored, and never break the page. */
    private static function guard(callable $work): void
    {
        if (self::$busy) {
            return;
        }

        self::$busy = true;

        try {
            $work();
        } catch (\Throwable) {
            // Error tracking must not become the error.
        } finally {
            self::$busy = false;
        }
    }
}
