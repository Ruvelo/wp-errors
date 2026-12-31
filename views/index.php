<?php
/**
 * The list: tabs, search and filters, and the errors with their 14-day trend.
 *
 * @var string $status
 * @var string $search
 * @var string $sort
 * @var string $period
 * @var string $source
 * @var int $paged
 * @var int $pages
 * @var array<string, int> $counts
 * @var array<string, string> $keep
 * @var list<object> $rows
 * @var list<object> $sources
 * @var array<int, array<string, int>> $trends
 */

use Ruvelo\WP\Errors\Admin\Page;
use Ruvelo\WP\Errors\Store;

defined('ABSPATH') || exit;

// Included from inside a method: these variables are local to it, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
if (isset($_GET['deleted'])) {
    echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Error deleted.', 'ruvelo-errors').'</p></div>';
}

$statusTabs = [
    Store::OPEN => __('Open', 'ruvelo-errors'),
    Store::RESOLVED => __('Resolved', 'ruvelo-errors'),
    Store::IGNORED => __('Ignored', 'ruvelo-errors'),
    Store::ALL => __('All', 'ruvelo-errors'),
];
$periods = ['24h' => __('Last 24 hours', 'ruvelo-errors'), '7d' => __('Last 7 days', 'ruvelo-errors'), '30d' => __('Last 30 days', 'ruvelo-errors')];
$filtered = $period !== '' || $source !== '';
$here = $status === Store::OPEN ? '' : $status;
?>
<ul class="errors-tabs" aria-label="<?php esc_attr_e('Status', 'ruvelo-errors'); ?>">
    <?php foreach ($statusTabs as $value => $label) : ?>
        <li><a href="<?php echo esc_url(Page::url(['tab' => $value === Store::OPEN ? '' : $value] + $keep)); ?>" <?php echo $status === $value ? 'aria-current="page"' : ''; ?>><?php echo esc_html($label); ?> <span class="errors-muted"><?php echo esc_html(number_format_i18n($value === Store::ALL ? array_sum($counts) : ($counts[$value] ?? 0))); ?></span></a></li>
    <?php endforeach; ?>
</ul>

<div class="errors-toolbar">
    <form method="get" role="search" class="errors-filters">
        <input type="hidden" name="page" value="<?php echo esc_attr(Page::SLUG); ?>">
        <?php if ($here !== '') : ?><input type="hidden" name="tab" value="<?php echo esc_attr($here); ?>"><?php endif; ?>
        <?php if ($sort !== 'last') : ?><input type="hidden" name="sort" value="<?php echo esc_attr($sort); ?>"><?php endif; ?>
        <input type="search" name="q" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search errors, messages, files', 'ruvelo-errors'); ?>" aria-label="<?php esc_attr_e('Search errors', 'ruvelo-errors'); ?>">
        <select name="period" aria-label="<?php esc_attr_e('Seen in', 'ruvelo-errors'); ?>" data-submit>
            <option value=""><?php esc_html_e('Any time', 'ruvelo-errors'); ?></option>
            <?php foreach ($periods as $value => $label) : ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected($period, $value); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (count($sources) > 1 || $source !== '') : ?>
            <select name="source" aria-label="<?php esc_attr_e('Caused by', 'ruvelo-errors'); ?>" data-submit>
                <option value=""><?php esc_html_e('Any plugin or theme', 'ruvelo-errors'); ?></option>
                <?php foreach ($sources as $group) : $key = $group->source_type.':'.$group->source_slug; ?>
                    <option value="<?php echo esc_attr($key); ?>" <?php selected($source, $key); ?>><?php echo esc_html(Page::sourceLabel((object) ['source_type' => (string) $group->source_type, 'source_slug' => (string) $group->source_slug, 'source_name' => (string) $group->source_name, 'source_version' => ''])); ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <noscript><button type="submit" class="button"><?php esc_html_e('Filter', 'ruvelo-errors'); ?></button></noscript>
    </form>
    <span class="errors-muted">
        <?php esc_html_e('Sort:', 'ruvelo-errors'); ?>
        <a href="<?php echo esc_url(Page::url(['tab' => $here, 'sort' => ''] + $keep)); ?>" <?php echo $sort === 'last' ? 'aria-current="true"' : ''; ?>><?php esc_html_e('latest', 'ruvelo-errors'); ?></a> ·
        <a href="<?php echo esc_url(Page::url(['tab' => $here, 'sort' => 'count'] + $keep)); ?>" <?php echo $sort === 'count' ? 'aria-current="true"' : ''; ?>><?php esc_html_e('most frequent', 'ruvelo-errors'); ?></a>
    </span>
</div>

<div class="errors-list">
    <?php if ($rows === []) : ?>
        <p class="errors-empty">
            <?php
            if ($search !== '') {
                /* translators: %s: what was searched for */
                echo esc_html(sprintf(__('No error matches “%s”.', 'ruvelo-errors'), $search));
            } elseif ($filtered) {
                esc_html_e('No error matches these filters.', 'ruvelo-errors');
            } elseif ($status === Store::OPEN) {
                esc_html_e('No open errors. New ones show here as they happen, grouped by where they come from.', 'ruvelo-errors');
            } else {
                esc_html_e('Nothing here.', 'ruvelo-errors');
            }
            ?>
        </p>
    <?php else : ?>
        <div class="errors-row errors-head" aria-hidden="true"><span><?php esc_html_e('Error', 'ruvelo-errors'); ?></span><span class="errors-trendcell"><?php esc_html_e('14 days', 'ruvelo-errors'); ?></span><span class="errors-count"><?php esc_html_e('Count', 'ruvelo-errors'); ?></span><span class="errors-seen"><?php esc_html_e('Last seen', 'ruvelo-errors'); ?></span></div>
        <?php foreach ($rows as $issue) : $series = $trends[(int) $issue->id] ?? []; ?>
            <a class="errors-row" href="<?php echo esc_url(Page::url(['issue' => (int) $issue->id])); ?>">
                <span class="errors-what">
                    <strong><?php echo esc_html((string) $issue->type); ?><?php require __DIR__.'/badge.php'; ?></strong>
                    <span class="errors-message"><?php echo esc_html((string) $issue->message); ?></span>
                    <span class="errors-where"><span class="errors-source"><?php echo esc_html(Page::sourceLabel($issue)); ?></span> · <?php echo esc_html($issue->file.((int) $issue->line > 0 ? ':'.$issue->line : '')); ?></span>
                </span>
                <?php /* translators: %s: number of occurrences */ ?>
                <span class="errors-spark errors-trendcell" aria-label="<?php echo esc_attr(sprintf(__('%s in the last 14 days', 'ruvelo-errors'), number_format_i18n(array_sum($series)))); ?>"><?php echo wp_kses(Page::bars($series, 12), Page::BAR_TAGS); ?></span>
                <span class="errors-count"><?php echo esc_html(number_format_i18n((int) $issue->occurrences)); ?></span>
                <span class="errors-seen"><?php echo wp_kses(Page::when($issue->last_seen), Page::TIME_TAGS); ?></span>
            </a>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<div class="errors-after">
    <span>
        <?php if ($status === Store::OPEN && $rows !== [] && ! $filtered && $search === '') : ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-confirm="resolveAll">
                <?php wp_nonce_field('ruvelo_errors_status'); ?>
                <input type="hidden" name="action" value="ruvelo_errors_status">
                <input type="hidden" name="to" value="resolve-all">
                <button type="submit" class="button"><?php esc_html_e('Resolve all', 'ruvelo-errors'); ?></button>
            </form>
        <?php endif; ?>
    </span>
    <?php if ($pages > 1) : ?>
        <nav class="errors-pages" aria-label="<?php esc_attr_e('Pages', 'ruvelo-errors'); ?>">
            <?php if ($paged > 1) : ?><a href="<?php echo esc_url(Page::url(['tab' => $here, 'paged' => $paged - 1] + $keep)); ?>"><?php esc_html_e('← Newer', 'ruvelo-errors'); ?></a><?php endif; ?>
            <?php /* translators: 1: this page's number, 2: how many pages */ ?>
            <span class="errors-muted"><?php echo esc_html(sprintf(__('Page %1$s of %2$s', 'ruvelo-errors'), number_format_i18n($paged), number_format_i18n($pages))); ?></span>
            <?php if ($paged < $pages) : ?><a href="<?php echo esc_url(Page::url(['tab' => $here, 'paged' => $paged + 1] + $keep)); ?>"><?php esc_html_e('Older →', 'ruvelo-errors'); ?></a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
