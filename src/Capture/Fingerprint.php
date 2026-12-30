<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Capture;

defined('ABSPATH') || exit;

/**
 * Which errors are the same error.
 *
 * The kind of error plus the first frame of a plugin's or theme's own
 * code, by file and function, not line: an edit above it doesn't make it a
 * new error. An error that never passes through one (WordPress itself, a
 * fatal with no trace) is told apart by its file and its message, with
 * numbers, ids and quoted values taken out.
 */
final class Fingerprint
{
    /**
     * @param  list<array{file: string, line: int, function: string, own: bool}>  $frames
     */
    public static function for(string $type, string $message, string $file, array $frames): string
    {
        $frame = StackTrace::ownFrame($frames);

        if ($frame !== null) {
            return hash('sha256', $type.'|'.$frame['file'].'|'.self::stableFunction($frame['function']));
        }

        return hash('sha256', $type.'|'.$file.'|'.self::normalise($message));
    }

    public static function normalise(string $message): string
    {
        $message = mb_substr($message, 0, 500);

        return (string) preg_replace([
            '/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i', // uuids
            '/\b[0-9a-f]{16,}\b/i',                                              // hashes, tokens
            '/\d+(\.\d+)?/',                                                     // numbers
            "/'[^']{0,200}'|\"[^\"]{0,200}\"/",                                  // quoted values
        ], ['<uuid>', '<hash>', '<n>', '<value>'], $message);
    }

    /** An exception's class as it can be stored: an anonymous class's name holds a NUL byte. */
    public static function className(\Throwable $e): string
    {
        $class = $e::class;

        if (str_contains($class, "\0")) {
            $class = strstr($class, "\0", true) ?: 'class@anonymous';
        }

        return Text::clean($class, 190);
    }

    /** What PHP calls each level of error, as it says it in its own log. */
    public static function levelName(int $level): string
    {
        return match ($level) {
            E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR => 'Fatal error',
            E_PARSE => 'Parse error',
            E_RECOVERABLE_ERROR => 'Recoverable fatal error',
            E_WARNING, E_CORE_WARNING, E_COMPILE_WARNING, E_USER_WARNING => 'Warning',
            E_NOTICE, E_USER_NOTICE => 'Notice',
            E_DEPRECATED, E_USER_DEPRECATED => 'Deprecated',
            default => 'Error',
        };
    }

    /** Closures are named after their line: {closure:Foo::bar():42}. */
    private static function stableFunction(string $function): string
    {
        return (string) preg_replace('/\{closure:(.*?):\d+\}/', '{closure:$1}', $function);
    }
}
