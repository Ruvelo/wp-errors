<?php
/**
 * The list of issues for one status.
 *
 * @var string $status
 * @var string $source
 * @var int $total
 * @var int $paged
 * @var list<object> $rows
 * @var list<object> $sources
 */

use Ruvelo\WP\Errors\Admin\Page;
use Ruvelo\WP\Errors\Store;

defined('ABSPATH') || exit;

// Included from inside a method: these variables are local to it, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// phpcs:disable WordPress.Security.NonceVerification.Recommended
if (isset($_GET['deleted'])) {
    echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Error deleted.', 'ruvelo-errors').'</p></div>';
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended
?>
<?php if ($sources !== [] && count($sources) > 1) : ?>
    <form method="get" style="margin:12px 0">
        <input type="hidden" name="page" value="<?php echo esc_attr(Page::SLUG); ?>">
        <input type="hidden" name="tab" value="<?php echo esc_attr($status); ?>">
        <label for="re-source" class="screen-reader-text"><?php esc_html_e('Caused by', 'ruvelo-errors'); ?></label>
        <select id="re-source" name="source" onchange="this.form.submit()">
            <option value=""><?php esc_html_e('Everything', 'ruvelo-errors'); ?></option>
            <?php foreach ($sources as $group) : $key = $group->source_type.':'.$group->source_slug; ?>
                <option value="<?php echo esc_attr($key); ?>" <?php selected($source, $key); ?>>
                    <?php echo esc_html(Page::sourceLabel((object) ['source_type' => $group->source_type, 'source_slug' => $group->source_slug, 'source_name' => (string) $group->source_name, 'source_version' => '']).' ('.number_format_i18n((int) $group->issues).')'); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><button class="button"><?php esc_html_e('Filter', 'ruvelo-errors'); ?></button></noscript>
    </form>
<?php endif; ?>

<?php if ($rows === []) : ?>
    <p style="margin-top:16px">
        <?php
        if ($status === Store::OPEN) {
            esc_html_e('No open errors. New ones show here as they happen, grouped by where they come from.', 'ruvelo-errors');
        } elseif ($status === Store::RESOLVED) {
            esc_html_e('Nothing resolved yet. An error you resolve comes back here as open if it happens again.', 'ruvelo-errors');
        } else {
            esc_html_e('Nothing ignored. An ignored error is still counted, but never shown as open or emailed.', 'ruvelo-errors');
        }
        ?>
    </p>
<?php else : ?>
    <table class="widefat striped" style="margin-top:12px">
        <thead>
            <tr>
                <th scope="col"><?php esc_html_e('Error', 'ruvelo-errors'); ?></th>
                <th scope="col" style="width:22%"><?php esc_html_e('Caused by', 'ruvelo-errors'); ?></th>
                <th scope="col" style="width:7%"><?php esc_html_e('Events', 'ruvelo-errors'); ?></th>
                <th scope="col" style="width:11%"><?php esc_html_e('Last seen', 'ruvelo-errors'); ?></th>
                <th scope="col" style="width:11%"><?php esc_html_e('First seen', 'ruvelo-errors'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $issue) : ?>
            <tr>
                <td>
                    <a class="re-msg" href="<?php echo esc_url(Page::url(['issue' => (int) $issue->id])); ?>"><?php echo esc_html(wp_html_excerpt((string) $issue->message, 200, '…')); ?></a>
                    <span class="re-type<?php echo in_array($issue->type, ['Warning', 'Notice', 'Deprecated'], true) ? '' : ' is-fatal'; ?>"><?php echo esc_html((string) $issue->type); ?></span>
                    <span class="re-where"><?php echo esc_html($issue->file.($issue->line ? ':'.$issue->line : '')); ?></span>
                    <?php if ($issue->regressed_at !== null && $status === Store::OPEN) : ?>
                        <span class="re-came">· <?php esc_html_e('came back after being resolved', 'ruvelo-errors'); ?></span>
                    <?php endif; ?>
                    <div class="row-actions">
                        <?php
                        if ($status === Store::OPEN) {
                            echo Page::button((int) $issue->id, Store::RESOLVED, __('Resolve', 'ruvelo-errors'), 'button-link').' | '.Page::button((int) $issue->id, Store::IGNORED, __('Ignore', 'ruvelo-errors'), 'button-link'); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
                        } else {
                            echo Page::button((int) $issue->id, Store::OPEN, __('Reopen', 'ruvelo-errors'), 'button-link'); // phpcs:ignore WordPress.Security.EscapeOutput
                        }
                        ?>
                    </div>
                </td>
                <td><?php echo esc_html(Page::sourceLabel($issue)); ?></td>
                <td><?php echo esc_html(number_format_i18n((int) $issue->occurrences)); ?></td>
                <td><?php echo wp_kses(Page::when($issue->last_seen), Page::TIME_TAGS); ?></td>
                <td><?php echo wp_kses(Page::when($issue->first_seen), Page::TIME_TAGS); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <div class="tablenav bottom">
        <?php if ($status === Store::OPEN && $source === '') : ?>
            <div class="alignleft actions">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('ruvelo_errors_status'); ?>
                    <input type="hidden" name="action" value="ruvelo_errors_status">
                    <input type="hidden" name="to" value="resolve-all">
                    <button type="submit" class="button" onclick="return confirm('<?php echo esc_js(__('Resolve every open error? Any that happen again come back as open.', 'ruvelo-errors')); ?>')"><?php esc_html_e('Resolve all', 'ruvelo-errors'); ?></button>
                </form>
            </div>
        <?php endif; ?>
        <div class="tablenav-pages">
            <?php
            echo wp_kses_post((string) paginate_links([
                'base' => add_query_arg('paged', '%#%'),
                'format' => '',
                'current' => $paged,
                'total' => (int) ceil($total / 50),
            ]));
            ?>
        </div>
    </div>
<?php endif; ?>
