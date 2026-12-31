<?php

declare(strict_types=1);

namespace Ruvelo\WP\Errors\Admin;

use Ruvelo\WP\Errors\Store;

defined('ABSPATH') || exit;

/**
 * An error as Markdown, for an issue tracker or a chat: the same layout as
 * Ruvelo Errors for Laravel's "Copy as Markdown". English, like the code.
 *
 * @phpstan-import-type IssueRow from Store
 */
final class Markdown
{
    /**
     * @param  IssueRow  $issue
     * @param  array<string, mixed>|null  $occurrence
     */
    public static function for(object $issue, ?array $occurrence): string
    {
        $where = $issue->file.((int) $issue->line > 0 ? ':'.$issue->line : '');
        $count = (int) $issue->occurrences;
        $lines = ['### '.$issue->type.': '.self::inline(self::cut($issue->message, 200)), ''];

        $lines[] = implode(' · ', array_filter([
            $where !== '' ? '`'.$where.'`' : null,
            $issue->source_type !== '' ? self::source($issue) : null,
            number_format($count).' '.($count === 1 ? 'occurrence' : 'occurrences'),
            'first seen '.$issue->first_seen.' UTC',
            'last seen '.$issue->last_seen.' UTC',
        ]));
        $lines[] = '';
        $lines[] = self::fenced($issue->message);

        if ($occurrence !== null) {
            $request = (array) ($occurrence['request'] ?? []);
            $versions = (array) ($occurrence['versions'] ?? []);
            $details = array_filter([
                'Where' => $request['where'] ?? null,
                'Request' => isset($request['url']) ? ($request['method'] ?? 'GET').' '.$request['url'] : null,
                'Command' => $request['command'] ?? null,
                'Versions' => trim('PHP '.($versions['php'] ?? '').', WordPress '.($versions['wordpress'] ?? '')),
            ], static fn ($value): bool => is_string($value) && $value !== '');

            foreach ($details as $label => $value) {
                $lines[] = '- **'.$label.':** `'.str_replace('`', "'", (string) $value).'`';
            }

            foreach ((array) ($occurrence['previous'] ?? []) as $cause) {
                $lines[] = '- **Caused by:** `'.$cause['exception'].'` '.self::inline(self::cut((string) $cause['message'], 200)).(($cause['where'] ?? '') !== '' ? ' at `'.$cause['where'].'`' : '');
            }

            $frames = array_slice(array_values(array_filter((array) ($occurrence['frames'] ?? []), static fn ($frame): bool => is_array($frame) && ! empty($frame['own']))), 0, 10);

            if ($frames !== []) {
                $lines[] = '';
                $lines[] = self::fenced(implode("\n", array_map(
                    static fn (array $frame): string => $frame['file'].(! empty($frame['line']) ? ':'.$frame['line'] : '').'  '.$frame['function'],
                    $frames,
                )));
            }
        }

        return implode("\n", $lines)."\n";
    }

    /** @param  IssueRow  $issue */
    private static function source(object $issue): string
    {
        $name = $issue->source_name !== '' ? $issue->source_name : $issue->source_slug;
        $kind = ['plugin' => 'plugin', 'mu-plugin' => 'must-use plugin', 'theme' => 'theme', 'core' => 'WordPress core'][$issue->source_type] ?? $issue->source_type;

        if ($name === '' && $issue->source_type !== 'core') {
            return 'unknown source';
        }

        return $issue->source_type === 'core' ? $kind : $kind.' **'.self::inline($name).'**'.($issue->source_version !== '' ? ' '.$issue->source_version : '');
    }

    private static function cut(string $text, int $width): string
    {
        return mb_strlen($text) > $width ? mb_substr($text, 0, $width - 1).'…' : $text;
    }

    /** One line, with nothing Markdown would read as formatting. */
    private static function inline(string $text): string
    {
        return (string) preg_replace('/([\\\\`*_\[\]<>#|~])/', '\\\\$1', str_replace(["\r", "\n"], ' ', $text));
    }

    /** A code block no line of the text can close early. */
    private static function fenced(string $text): string
    {
        $fence = '```';

        while (str_contains($text, $fence)) {
            $fence .= '`';
        }

        return $fence."\n".$text."\n".$fence;
    }
}
