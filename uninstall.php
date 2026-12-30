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
Store::drop();

foreach (['ruvelo_errors_email', 'ruvelo_errors_level', 'ruvelo_errors_days', 'ruvelo_errors_rate', 'ruvelo_errors_mails', 'ruvelo_errors_loader_tried'] as $ruvelo_errors_option) {
    delete_option($ruvelo_errors_option);
}

wp_clear_scheduled_hook('ruvelo_errors_notify');
wp_clear_scheduled_hook('ruvelo_errors_notify_hourly');
wp_clear_scheduled_hook('ruvelo_errors_prune');
