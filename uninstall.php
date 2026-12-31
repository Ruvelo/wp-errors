<?php

/**
 * Deleting the plugin deletes what it stored: its tables, its options, its
 * early loader and its scheduled events.
 */

declare(strict_types=1);
use Ruvelo\WP\Errors\Plugin;
use Ruvelo\WP\Errors\Store;

defined('WP_UNINSTALL_PLUGIN') || exit;

require_once __DIR__.'/src/autoload.php';

Plugin::removeLoader();

// Every site of a network has its own tables, options and events.
$ruvelo_errors_sites = is_multisite() ? get_sites(['fields' => 'ids', 'number' => 0]) : [0];

foreach ($ruvelo_errors_sites as $ruvelo_errors_site) {
    if ($ruvelo_errors_site !== 0) {
        switch_to_blog((int) $ruvelo_errors_site);
    }

    Store::drop();

    foreach (['ruvelo_errors_email', 'ruvelo_errors_level', 'ruvelo_errors_days', 'ruvelo_errors_rate', 'ruvelo_errors_mails', 'ruvelo_errors_loader_tried'] as $ruvelo_errors_option) {
        delete_option($ruvelo_errors_option);
    }

    wp_clear_scheduled_hook('ruvelo_errors_notify');
    wp_clear_scheduled_hook('ruvelo_errors_notify_hourly');
    wp_clear_scheduled_hook('ruvelo_errors_prune');

    if ($ruvelo_errors_site !== 0) {
        restore_current_blog();
    }
}
