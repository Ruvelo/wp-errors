<?php
/**
 * The badge after an error's type: back again, resolved or ignored.
 *
 * @var object $issue
 */

use Ruvelo\WP\Errors\Store;

defined('ABSPATH') || exit;

if ($issue->status === Store::OPEN && $issue->regressed_at !== null) {
    echo '<span class="errors-badge errors-regressed">'.esc_html__('Back again', 'ruvelo-errors').'</span>';
} elseif ($issue->status === Store::RESOLVED) {
    echo '<span class="errors-badge errors-resolved">'.esc_html__('Resolved', 'ruvelo-errors').'</span>';
} elseif ($issue->status === Store::IGNORED) {
    echo '<span class="errors-badge errors-ignored">'.esc_html__('Ignored', 'ruvelo-errors').'</span>';
}
