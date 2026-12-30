<?php
/**
 * One issue: what, whose code, the trace and the request of one occurrence,
 * and the latest occurrences.
 *
 * @var object $issue
 * @var list<object> $list
 * @var int $chosen
 * @var array<string, mixed>|null $occurrence
 */

use Ruvelo\WP\Errors\Admin\Page;
use Ruvelo\WP\Errors\Store;

defined('ABSPATH') || exit;

// Included from inside a method: these variables are local to it, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$request = (array) ($occurrence['request'] ?? []);
$frames = (array) ($occurrence['frames'] ?? []);
$versions = (array) ($occurrence['versions'] ?? []);
$userId = isset($occurrence['user_id']) ? (int) $occurrence['user_id'] : 0;
$statusLabel = [Store::OPEN => __('Open', 'ruvelo-errors'), Store::RESOLVED => __('Resolved', 'ruvelo-errors'), Store::IGNORED => __('Ignored', 'ruvelo-errors')][$issue->status] ?? $issue->status;
?>
<p><a href="<?php echo esc_url(Page::url(['tab' => $issue->status])); ?>">&larr; <?php esc_html_e('All errors', 'ruvelo-errors'); ?></a></p>

<h1 style="word-break:break-word"><?php echo esc_html(wp_html_excerpt((string) $issue->message, 300, '…')); ?></h1>
<p>
    <span class="re-type<?php echo in_array($issue->type, ['Warning', 'Notice', 'Deprecated'], true) ? '' : ' is-fatal'; ?>"><?php echo esc_html((string) $issue->type); ?></span>
    <strong><?php echo esc_html(Page::sourceLabel($issue)); ?></strong>
    <span class="re-where">· <?php echo esc_html($issue->file.($issue->line ? ':'.$issue->line : '')); ?></span>
</p>

<div class="re-actions">
    <?php
    // phpcs:disable WordPress.Security.EscapeOutput -- the buttons escape their own parts
    if ($issue->status === Store::OPEN) {
        echo Page::button((int) $issue->id, Store::RESOLVED, __('Resolve', 'ruvelo-errors'), 'button button-primary');
        echo Page::button((int) $issue->id, Store::IGNORED, __('Ignore', 'ruvelo-errors'));
    } else {
        echo Page::button((int) $issue->id, Store::OPEN, __('Reopen', 'ruvelo-errors'));
    }
    echo Page::button((int) $issue->id, 'delete', __('Delete', 'ruvelo-errors'), 'button button-link-delete');
    // phpcs:enable WordPress.Security.EscapeOutput
    ?>
</div>

<div class="re-columns">
    <div>
        <?php if ($occurrence === null) : ?>
            <p><?php esc_html_e('No occurrence kept: an ignored error is only counted, and older ones are pruned.', 'ruvelo-errors'); ?></p>
        <?php else : ?>
            <h2><?php esc_html_e('Stack trace', 'ruvelo-errors'); ?></h2>
            <?php if ($frames === []) : ?>
                <p><?php esc_html_e('PHP gives no trace for this kind of error: only the file and line above.', 'ruvelo-errors'); ?></p>
            <?php else : ?>
                <ol class="re-frames">
                    <?php foreach ($frames as $frame) : ?>
                        <li class="<?php echo ! empty($frame['own']) ? 'is-own' : ''; ?>">
                            <?php echo esc_html(($frame['function'] !== '' ? $frame['function'].'  ' : '').$frame['file'].($frame['line'] ? ':'.$frame['line'] : '')); ?>
                            <?php if (! empty($frame['code'])) : ?>
                                <div class="re-code"><?php foreach ((array) $frame['code'] as $n => $code) : ?><span class="<?php echo (int) $n === (int) $frame['line'] ? 'is-line' : ''; ?>"><i><?php echo esc_html((string) $n); ?></i><?php echo esc_html((string) $code); ?></span><?php endforeach; ?></div>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>

            <?php if (! empty($occurrence['previous'])) : ?>
                <h2><?php esc_html_e('Caused by', 'ruvelo-errors'); ?></h2>
                <ul>
                    <?php foreach ((array) $occurrence['previous'] as $p) : ?>
                        <li><code><?php echo esc_html($p['exception']); ?></code> <?php echo esc_html($p['message']); ?> <span class="re-where"><?php echo esc_html($p['where']); ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if (! empty($request['post'])) : ?>
                <h2><?php esc_html_e('Form fields', 'ruvelo-errors'); ?></h2>
                <pre class="re-code" style="padding:8px 10px"><?php echo esc_html((string) wp_json_encode($request['post'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?></pre>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div>
        <div class="postbox" style="padding:0 12px 12px">
            <h2><?php esc_html_e('This error', 'ruvelo-errors'); ?></h2>
            <dl class="re-facts">
                <dt><?php esc_html_e('Status', 'ruvelo-errors'); ?></dt><dd><?php echo esc_html($statusLabel); ?></dd>
                <dt><?php esc_html_e('Events', 'ruvelo-errors'); ?></dt><dd><?php echo esc_html(number_format_i18n((int) $issue->occurrences)); ?></dd>
                <dt><?php esc_html_e('First seen', 'ruvelo-errors'); ?></dt><dd><?php echo wp_kses(Page::when($issue->first_seen), Page::TIME_TAGS); ?></dd>
                <dt><?php esc_html_e('Last seen', 'ruvelo-errors'); ?></dt><dd><?php echo wp_kses(Page::when($issue->last_seen), Page::TIME_TAGS); ?></dd>
                <?php if ($issue->resolved_at !== null) : ?>
                    <dt><?php esc_html_e('Resolved', 'ruvelo-errors'); ?></dt><dd><?php echo wp_kses(Page::when($issue->resolved_at), Page::TIME_TAGS); ?></dd>
                <?php endif; ?>
                <?php if ($issue->regressed_at !== null) : ?>
                    <dt><?php esc_html_e('Came back', 'ruvelo-errors'); ?></dt><dd><?php echo wp_kses(Page::when($issue->regressed_at), Page::TIME_TAGS); ?></dd>
                <?php endif; ?>
            </dl>
        </div>

        <?php if ($occurrence !== null) : ?>
            <div class="postbox" style="padding:0 12px 12px">
                <h2><?php esc_html_e('This occurrence', 'ruvelo-errors'); ?></h2>
                <dl class="re-facts">
                    <?php if (! empty($request['where'])) : ?><dt><?php esc_html_e('Where', 'ruvelo-errors'); ?></dt><dd><?php echo esc_html((string) $request['where']); ?></dd><?php endif; ?>
                    <?php if (! empty($request['url'])) : ?><dt><?php esc_html_e('Page', 'ruvelo-errors'); ?></dt><dd><?php echo esc_html(($request['method'] ?? 'GET').' '.$request['url']); ?></dd><?php endif; ?>
                    <?php if (! empty($request['command'])) : ?><dt><?php esc_html_e('Command', 'ruvelo-errors'); ?></dt><dd><code><?php echo esc_html((string) $request['command']); ?></code></dd><?php endif; ?>
                    <?php if (! empty($request['referrer'])) : ?><dt><?php esc_html_e('From', 'ruvelo-errors'); ?></dt><dd><?php echo esc_html((string) $request['referrer']); ?></dd><?php endif; ?>
                    <dt><?php esc_html_e('User', 'ruvelo-errors'); ?></dt>
                    <dd>
                        <?php
                        $user = $userId > 0 ? get_userdata($userId) : false;
                        if ($user) {
                            echo '<a href="'.esc_url(get_edit_user_link($userId)).'">'.esc_html($user->user_login).'</a>';
                        } else {
                            echo $userId > 0 ? esc_html('#'.$userId) : esc_html__('Not signed in', 'ruvelo-errors');
                        }
                        ?>
                    </dd>
                    <?php if (! empty($request['user_agent'])) : ?><dt><?php esc_html_e('Browser', 'ruvelo-errors'); ?></dt><dd><?php echo esc_html((string) $request['user_agent']); ?></dd><?php endif; ?>
                    <?php if (! empty($versions['source'])) : ?><dt><?php esc_html_e('Version', 'ruvelo-errors'); ?></dt><dd><?php echo esc_html((string) $versions['source']); ?></dd><?php endif; ?>
                    <dt><?php esc_html_e('WordPress', 'ruvelo-errors'); ?></dt><dd><?php echo esc_html((string) ($versions['wordpress'] ?? '')); ?></dd>
                    <dt><?php esc_html_e('PHP', 'ruvelo-errors'); ?></dt><dd><?php echo esc_html((string) ($versions['php'] ?? '')); ?></dd>
                    <?php if ((int) ($occurrence['count'] ?? 1) > 1) : ?>
                        <dt><?php esc_html_e('Times in this request', 'ruvelo-errors'); ?></dt><dd><?php echo esc_html(number_format_i18n((int) $occurrence['count'])); ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        <?php endif; ?>

        <?php if (count($list) > 1) : ?>
            <div class="postbox" style="padding:0 12px 12px">
                <h2><?php esc_html_e('Latest occurrences', 'ruvelo-errors'); ?></h2>
                <ul style="margin:0">
                    <?php foreach ($list as $o) : ?>
                        <li>
                            <?php if ((int) $o->id === $chosen) : ?><strong><?php endif; ?>
                            <a href="<?php echo esc_url(Page::url(['issue' => (int) $issue->id, 'occurrence' => (int) $o->id])); ?>"><?php echo wp_kses(Page::when($o->created_at), Page::TIME_TAGS); ?></a>
                            <?php if ((int) $o->id === $chosen) : ?></strong><?php endif; ?>
                            <span class="re-where"><?php echo esc_html(wp_html_excerpt((string) preg_replace('#^https?://[^/]+#', '', (string) $o->url), 60, '…')); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</div>
