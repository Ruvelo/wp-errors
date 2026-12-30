<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Capture;

defined('ABSPATH') || exit;

/**
 * An error's frames, top first: where it happened, then each caller. Each
 * frame says whether it's a plugin's or theme's own code (WordPress itself
 * isn't), and those frames carry a few lines of source.
 *
 * @phpstan-type Frame array{file: string, line: int, function: string, own: bool, code?: array<int, string>}
 */
final class StackTrace
{
    private const MAX_FRAMES = 60;

    private const CODE_FRAMES = 6;

    private const CODE_LINES = 5;

    public function __construct(private readonly Source $source) {}

    /**
     * @param  array<int, array<string, mixed>>  $trace  As getTrace() or debug_backtrace() give it
     * @return list<Frame>
     */
    public function frames(string $file, int $line, array $trace, bool $withCode = true): array
    {
        $frames = [];

        // Frame 0 is where it happened, in the function trace[0] names;
        // frame i is the line in trace[i-1] that called trace[i]'s function.
        for ($i = 0; $i <= count($trace) && count($frames) < self::MAX_FRAMES; $i++) {
            $call = $trace[$i] ?? null;

            if ($file !== '') {
                $frames[] = $this->frame($file, $line, $call === null ? '' : self::function($call));
            }

            $file = isset($call['file']) && is_string($call['file']) ? $call['file'] : '';
            $line = isset($call['line']) && is_int($call['line']) ? $call['line'] : 0;
        }

        if ($withCode) {
            $left = self::CODE_FRAMES;

            foreach ($frames as $index => $frame) {
                if ($left > 0 && $frame['own'] && ($code = $this->code($frame['file'], $frame['line'])) !== []) {
                    $frames[$index]['code'] = $code;
                    $left--;
                }
            }
        }

        return $frames;
    }

    /**
     * The first frame in a plugin's or theme's own code: the code that
     * called WordPress wrongly, or where the error happened.
     *
     * @param  list<Frame>  $frames
     * @return Frame|null
     */
    public static function ownFrame(array $frames): ?array
    {
        foreach ($frames as $frame) {
            if ($frame['own']) {
                return $frame;
            }
        }

        return null;
    }

    /** @return Frame */
    private function frame(string $file, int $line, string $function): array
    {
        return [
            'file' => Text::clean($this->source->relative($file), 500),
            'line' => $line,
            'function' => Text::clean($this->relativeFunction($function), 500),
            'own' => $this->source->isOwn(str_replace('\\', '/', $file)),
        ];
    }

    /**
     * PHP 8.4 names a closure after its file: {closure:/var/www/wp-content/plugins/x/y.php:12}.
     * Shortened, it stays the same error on every server.
     */
    private function relativeFunction(string $function): string
    {
        if (! str_contains($function, '{closure:')) {
            return $function;
        }

        return (string) preg_replace_callback('/\{closure:(.+?):(\d+)\}/', fn (array $m): string => '{closure:'.$this->source->relative($m[1]).':'.$m[2].'}', $function);
    }

    /** @return array<int, string> Line number => line */
    private function code(string $relative, int $line): array
    {
        $file = $this->source->absolute($relative);

        if ($file === null || $line < 1 || ! is_file($file) || ! is_readable($file) || filesize($file) > 2_000_000) {
            return [];
        }

        $lines = @file($file, FILE_IGNORE_NEW_LINES);

        if ($lines === false) {
            return [];
        }

        $code = [];

        for ($n = max(1, $line - self::CODE_LINES); $n <= min(count($lines), $line + self::CODE_LINES); $n++) {
            $code[$n] = Text::clean($lines[$n - 1], 300);
        }

        return $code;
    }

    /** @param  array<string, mixed>  $call */
    private static function function(array $call): string
    {
        $function = isset($call['function']) && is_string($call['function']) ? $call['function'] : '';
        $class = isset($call['class']) && is_string($call['class']) ? $call['class'] : '';

        if ($class === '') {
            return $function;
        }

        // An anonymous class's name holds a NUL and its file path.
        if (str_contains($class, "\0")) {
            $class = strstr($class, "\0", true) ?: 'class@anonymous';
        }

        return $class.(isset($call['type']) && is_string($call['type']) ? $call['type'] : '::').$function;
    }
}
