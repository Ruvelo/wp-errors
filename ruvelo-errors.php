<?php

/**
 * Plugin Name:       Ruvelo Errors
 * Plugin URI:        https://github.com/Ruvelo/wp-errors
 * Description:       Error tracking inside your WordPress site: PHP errors grouped by where they come from, with the trace, the request and the plugin or theme at fault. Your own database, no service, no JavaScript build.
 * Version:           0.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.2
 * Author:            Ruvelo
 * Author URI:        https://github.com/Ruvelo
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ruvelo-errors
 * Domain Path:       /languages
 */

declare(strict_types=1);
use Ruvelo\WP\Errors\Capture\Handler;
use Ruvelo\WP\Errors\Plugin;

defined('ABSPATH') || exit;

define('RUVELO_ERRORS_VERSION', '0.1.0');
define('RUVELO_ERRORS_FILE', __FILE__);

require_once __DIR__.'/src/autoload.php';

// Capture starts here unless the early loader (a must-use plugin written on
// activation) already started it before the other plugins loaded.
Handler::start();
Plugin::boot();

register_activation_hook(__FILE__, [Plugin::class, 'activate']);
register_deactivation_hook(__FILE__, [Plugin::class, 'deactivate']);
