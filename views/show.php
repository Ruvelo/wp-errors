<?php
/**
 * One error: what and whose code, its numbers and 30 days, then one
 * occurrence with its trace and request.
 *
 * @var object $issue
 * @var list<object> $list
 * @var int $chosen
 * @var array<string, mixed>|null $occurrence
 * @var array<string, int> $trend
 * @var string $markdown
 */

use Ruvelo\WP\Errors\Admin\Page;
use Ruvelo\WP\Errors\Store;

defined('ABSPATH') || exit;

// Included from inside a method: these variables are local to it, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$where = $issue->file.((int) $issue->line > 0 ? ':'.$issue->line : '');
$issueId = (int) $issue->id;

// The headline is what went wrong: the message's first line. The whole of it, when longer, is in the box below.
$message = trim((string) $issue->message);
$headline = trim(strtok($message, "\n") ?: $message);
// A long one is cut at a word, around 100 characters, so the headline stays a headline.
$headline = mb_strlen($headline) > 100 ? rtrim(preg_replace('/\s+\S*$/u', '', mb_substr($headline, 0, 100)) ?: mb_substr($headline, 0, 99), ' ,.:;(').'…' : $headline;

// Where in the code: the first function of the plugin or theme at fault, as Sentry's "culprit".
$culprit = '';
$trace = array_values(array_filter((array) ($occurrence['frames'] ?? []), 'is_array'));
foreach (array_merge(array_filter($trace, static fn (array $frame): bool => ! empty($frame['own'])), $trace) as $frame) {
    $function = (string) ($frame['function'] ?? '');
    if ($function !== '' && ! in_array($function, ['require', 'require_once', 'include', 'include_once'], true)) {
        $culprit = $function;
        break;
    }
}
?>
<p class="errors-back"><a href="<?php echo esc_url(Page::url()); ?>"><?php esc_html_e('← All errors', 'ruvelo-errors'); ?></a></p>

<p class="errors-eyebrow"><span class="errors-type"><?php echo esc_html((string) $issue->type); ?></span><?php if ($culprit !== '') : ?> <?php
    /* translators: %s: the function where the error happened */
    printf(esc_html__('in %s', 'ruvelo-errors'), '<code>'.esc_html($culprit.'()').'</code>');
endif; ?><?php require __DIR__.'/badge.php'; ?></p>
<h1 class="errors-title"><?php echo esc_html($headline !== '' ? $headline : (string) $issue->type); ?></h1>
<p class="errors-muted"><span class="errors-source"><?php echo esc_html(Page::sourceLabel($issue)); ?></span><?php echo $where !== '' ? ' · <span class="errors-mono">'.esc_html($where).'</span>' : ''; ?></p>
<?php if ($headline !== $message) : ?><div class="errors-message-box"><?php echo esc_html($message); ?></div><?php endif; ?>
<hr class="wp-header-end">

<?php if ($issue->status === Store::RESOLVED) : ?>
    <?php /* translators: %s: date the error was resolved */ ?>
    <p class="errors-status errors-resolved"><?php echo esc_html(sprintf(__('Resolved on %s. If it happens again, it reopens as Back again and you’re told.', 'ruvelo-errors'), Page::date((string) $issue->resolved_at))); ?></p>
<?php elseif ($issue->status === Store::IGNORED) : ?>
    <p class="errors-status errors-ignored"><?php esc_html_e('Ignored: it’s still counted, but its occurrences aren’t kept and no alert is sent.', 'ruvelo-errors'); ?></p>
<?php elseif ($issue->regressed_at !== null) : ?>
    <?php /* translators: %s: date the error came back */ ?>
    <p class="errors-status errors-regressed"><?php echo esc_html(sprintf(__('Back again: it was resolved, then happened again on %s.', 'ruvelo-errors'), Page::date((string) $issue->regressed_at))); ?></p>
<?php endif; ?>

<div class="errors-actions">
    <?php
    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes its parts
    if ($issue->status !== Store::RESOLVED) {
        echo Page::button($issueId, Store::RESOLVED, __('Resolve', 'ruvelo-errors'), 'button button-primary');
    }
    if ($issue->status !== Store::IGNORED) {
        echo Page::button($issueId, Store::IGNORED, __('Ignore', 'ruvelo-errors'));
    }
    if ($issue->status !== Store::OPEN) {
        echo Page::button($issueId, Store::OPEN, __('Reopen', 'ruvelo-errors'));
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    ?>
    <button type="button" class="button" data-copy="errors-markdown"><?php esc_html_e('Copy as Markdown', 'ruvelo-errors'); ?></button>
    <?php
    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes its parts
    echo Page::button($issueId, 'delete', __('Delete', 'ruvelo-errors'), 'button-link errors-delete');
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    ?>
</div>
<textarea id="errors-markdown" class="screen-reader-text" readonly tabindex="-1" aria-hidden="true"><?php echo esc_textarea($markdown); ?></textarea>

<dl class="errors-facts">
    <div><dt><?php esc_html_e('Occurrences', 'ruvelo-errors'); ?></dt><dd><?php echo esc_html(number_format_i18n((int) $issue->occurrences)); ?></dd></div>
    <?php foreach ([__('First seen', 'ruvelo-errors') => $issue->first_seen, __('Last seen', 'ruvelo-errors') => $issue->last_seen] as $label => $seen) : ?>
        <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html(Page::date($seen, 'j M Y')); ?><small><?php echo esc_html(Page::date($seen, (string) get_option('time_format'))); ?></small></dd></div>
    <?php endforeach; ?>
    <?php if ($issue->source_version !== '') : ?><div><dt><?php
        echo esc_html($issue->source_name !== ''
            /* translators: %s: plugin or theme name */
            ? sprintf(__('%s version', 'ruvelo-errors'), $issue->source_name)
            : __('Version', 'ruvelo-errors'));
    ?></dt><dd class="errors-mono"><?php echo esc_html((string) $issue->source_version); ?></dd></div><?php endif; ?>
</dl>

<h2><?php esc_html_e('Last 30 days', 'ruvelo-errors'); ?></h2>
<?php if (array_sum($trend) === 0) : ?>
    <p class="errors-muted"><?php esc_html_e('None in the last 30 days.', 'ruvelo-errors'); ?></p>
<?php else : ?>
    <?php /* translators: %s: number of occurrences */ ?>
<div class="errors-trend" role="img" aria-label="<?php echo esc_attr(sprintf(__('%s occurrences in the last 30 days', 'ruvelo-errors'), number_format_i18n(array_sum($trend)))); ?>"><?php echo wp_kses(Page::bars($trend, 8), Page::BAR_TAGS); ?></div>
<?php endif; ?>

<?php if ($occurrence === null) : ?>
    <p class="errors-muted"><?php esc_html_e('No occurrence kept: an ignored error is only counted, and older ones are pruned.', 'ruvelo-errors'); ?></p>
<?php else :
    $request = (array) ($occurrence['request'] ?? []);
    $frames = array_values(array_filter((array) ($occurrence['frames'] ?? []), 'is_array'));
    $versions = (array) ($occurrence['versions'] ?? []);
    $userId = isset($occurrence['user_id']) ? (int) $occurrence['user_id'] : 0;
    $user = $userId > 0 ? get_userdata($userId) : false;
    ?>
    <h2><?php esc_html_e('Occurrence', 'ruvelo-errors'); ?> <span class="errors-muted">· <?php echo esc_html(Page::date((string) $occurrence['created_at'])); ?></span></h2>
    <?php
    $context = array_filter([
        ! empty($request['url']) ? ($request['method'] ?? 'GET').' '.$request['url'] : (string) ($request['command'] ?? ''),
        $user ? $user->user_login : ($userId > 0 ? '#'.$userId : __('Not signed in', 'ruvelo-errors')),
    ]);
    ?>
    <p class="errors-context errors-mono"><?php echo esc_html(implode(' · ', $context)); ?></p>
    <?php if (count($list) > 1) : ?>
        <div class="errors-occurrences" aria-label="<?php esc_attr_e('Latest occurrences', 'ruvelo-errors'); ?>">
            <?php foreach ($list as $item) : ?>
                <a href="<?php echo esc_url(Page::url(['issue' => $issueId, 'occurrence' => (int) $item->id])); ?>" <?php echo (int) $item->id === $chosen ? 'aria-current="true"' : ''; ?>><?php echo esc_html(Page::date((string) $item->created_at, 'M j, H:i:s')); ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (! empty($occurrence['previous'])) : ?>
        <h2><?php esc_html_e('Caused by', 'ruvelo-errors'); ?></h2>
        <ol class="errors-chain">
            <?php foreach ((array) $occurrence['previous'] as $cause) : ?>
                <li><span class="errors-mono"><?php echo esc_html((string) $cause['exception']); ?></span><?php if (($cause['where'] ?? '') !== '') : ?><span class="errors-muted errors-mono"> · <?php echo esc_html((string) $cause['where']); ?></span><?php endif; ?>
                    <?php if ((string) $cause['message'] !== (string) $issue->message) : ?><div class="errors-message-box"><?php echo esc_html((string) $cause['message']); ?></div><?php endif; ?></li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>

    <h2><?php esc_html_e('Stack trace', 'ruvelo-errors'); ?></h2>
    <?php if ($frames === []) : ?>
        <p class="errors-muted"><?php esc_html_e('PHP gives no trace for this kind of error: only the file and line above.', 'ruvelo-errors'); ?></p>
    <?php else :
        // Runs of frames outside the plugin or theme at fault fold into one line, as in Laravel's "frames in the framework and packages".
        $groups = [];
        foreach ($frames as $frame) {
            $own = ! empty($frame['own']);
            $last = array_key_last($groups);
            if ($last !== null && ! $own && ! $groups[$last]['own']) {
                $groups[$last]['frames'][] = $frame;
            } else {
                $groups[] = ['own' => $own, 'frames' => [$frame]];
            }
        }
        $opened = false;
        ?>
        <div class="errors-frames">
            <?php foreach ($groups as $index => $group) : ?>
                <?php if ($group['own']) : ?>
                    <?php foreach ($group['frames'] as $frame) : $open = ! empty($frame['code']) && ! $opened; $opened = $opened || ! empty($frame['code']); require __DIR__.'/frame.php'; endforeach; ?>
                <?php else : ?>
                    <details class="errors-vendor-group" <?php echo $index === 0 ? 'open' : ''; ?>>
                        <?php /* translators: %s: number of frames */ ?>
                        <summary><?php echo esc_html(sprintf(_n('%s frame in WordPress and other plugins', '%s frames in WordPress and other plugins', count($group['frames']), 'ruvelo-errors'), number_format_i18n(count($group['frames'])))); ?></summary>
                        <?php foreach ($group['frames'] as $frame) : $open = false; require __DIR__.'/frame.php'; endforeach; ?>
                    </details>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <h2><?php esc_html_e('Details', 'ruvelo-errors'); ?></h2>
    <table class="errors-kv">
        <?php
        $details = array_filter([
            __('Ran from', 'ruvelo-errors') => (string) ($request['where'] ?? ''),
            __('Request', 'ruvelo-errors') => ! empty($request['url']) ? ($request['method'] ?? 'GET').' '.$request['url'] : '',
            __('Command', 'ruvelo-errors') => (string) ($request['command'] ?? ''),
            __('Referrer', 'ruvelo-errors') => (string) ($request['referrer'] ?? ''),
            __('Browser', 'ruvelo-errors') => (string) ($request['user_agent'] ?? ''),
            __('Version', 'ruvelo-errors') => (string) ($versions['source'] ?? ''),
            __('Versions', 'ruvelo-errors') => trim('PHP '.($versions['php'] ?? '').' · WordPress '.($versions['wordpress'] ?? '')),
            __('Times in this request', 'ruvelo-errors') => (int) ($occurrence['count'] ?? 1) > 1 ? number_format_i18n((int) $occurrence['count']) : '',
        ], static fn (string $value): bool => $value !== '');
        ?>
        <tr><th scope="row"><?php esc_html_e('User', 'ruvelo-errors'); ?></th><td>
            <?php if ($user) : ?><a href="<?php echo esc_url(get_edit_user_link($userId)); ?>"><?php echo esc_html($user->user_login); ?></a><?php else : ?><?php echo esc_html($userId > 0 ? '#'.$userId : __('Not signed in', 'ruvelo-errors')); ?><?php endif; ?>
        </td></tr>
        <?php foreach ($details as $label => $value) : ?>
            <tr><th scope="row"><?php echo esc_html($label); ?></th><td><?php echo esc_html($value); ?></td></tr>
        <?php endforeach; ?>
    </table>

    <?php if (! empty($request['post'])) : ?>
        <h2><?php esc_html_e('Form fields', 'ruvelo-errors'); ?></h2>
        <table class="errors-kv">
            <?php foreach ((array) $request['post'] as $key => $value) : ?>
                <tr><th scope="row"><?php echo esc_html((string) $key); ?></th><td><?php echo esc_html(is_scalar($value) || $value === null ? (string) $value : (string) wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?></td></tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
<?php endif; ?>
