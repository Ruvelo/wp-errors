<?php
/**
 * One frame of a stack trace; with its code, it opens to show it.
 *
 * @var array<string, mixed> $frame
 * @var bool $open
 */

defined('ABSPATH') || exit;

// Included from inside a method: these variables are local to it, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$function = (string) ($frame['function'] ?? '') !== '' ? (string) $frame['function'] : '(main)';
$location = (string) ($frame['file'] ?? '').(! empty($frame['line']) ? ':'.$frame['line'] : '');
$own = ! empty($frame['own']);
?>
<?php if (! empty($frame['code'])) : ?>
    <details class="errors-frame errors-app" <?php echo $open ? 'open' : ''; ?>>
        <summary><span class="errors-fn"><?php echo esc_html($function); ?></span><span class="errors-loc"><?php echo esc_html($location); ?></span></summary>
        <pre class="errors-code"><?php foreach ((array) $frame['code'] as $number => $text) : ?><span<?php echo (int) $number === (int) ($frame['line'] ?? 0) ? ' class="errors-hit"' : ''; ?>><b><?php echo esc_html((string) $number); ?></b><?php echo esc_html((string) $text); ?></span><?php endforeach; ?></pre>
    </details>
<?php else : ?>
    <div class="errors-frame <?php echo $own ? 'errors-app' : 'errors-vendor'; ?>">
        <div class="errors-line"><span class="errors-fn"><?php echo esc_html($function); ?></span><span class="errors-loc"><?php echo esc_html($location); ?></span></div>
    </div>
<?php endif; ?>
