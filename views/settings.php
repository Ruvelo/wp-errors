<?php
/**
 * Settings: who's emailed, what's stored, for how long.
 */

use Ruvelo\WP\Errors\Notifier;
use Ruvelo\WP\Errors\Plugin;

defined('ABSPATH') || exit;

// Included from inside a method: these variables are local to it, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$email = get_option('ruvelo_errors_email', null);
$email = $email === null ? (string) get_option('admin_email') : (string) $email;
$level = defined('RUVELO_ERRORS_LEVEL') ? (string) RUVELO_ERRORS_LEVEL : (string) get_option('ruvelo_errors_level', 'errors');

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
if (isset($_GET['saved'])) {
    echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Settings saved.', 'ruvelo-errors').'</p></div>';
}
?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <?php wp_nonce_field('ruvelo_errors_settings'); ?>
    <input type="hidden" name="action" value="ruvelo_errors_settings">
    <table class="form-table" role="presentation">
        <tr>
            <th scope="row"><label for="re-email"><?php esc_html_e('Email alerts to', 'ruvelo-errors'); ?></label></th>
            <td>
                <input type="text" id="re-email" name="email" class="regular-text" value="<?php echo esc_attr($email); ?>">
                <p class="description"><?php esc_html_e('For a new error, and for one that comes back after being resolved. Several addresses separated by commas; empty sends none. At most six emails an hour.', 'ruvelo-errors'); ?></p>
            </td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e('Store', 'ruvelo-errors'); ?></th>
            <td>
                <fieldset <?php disabled(defined('RUVELO_ERRORS_LEVEL')); ?>>
                    <label><input type="radio" name="level" value="errors" <?php checked($level, 'errors'); ?>> <?php esc_html_e('Errors and warnings (recommended)', 'ruvelo-errors'); ?></label><br>
                    <label><input type="radio" name="level" value="notices" <?php checked($level, 'notices'); ?>> <?php esc_html_e('Also notices', 'ruvelo-errors'); ?></label><br>
                    <label><input type="radio" name="level" value="all" <?php checked($level, 'all'); ?>> <?php esc_html_e('Also deprecation notices (many, on most sites)', 'ruvelo-errors'); ?></label>
                </fieldset>
                <p class="description"><?php esc_html_e('Fatal errors and uncaught exceptions are always stored. Errors silenced with @ never are.', 'ruvelo-errors'); ?></p>
            </td>
        </tr>
        <tr>
            <th scope="row"><label for="re-days"><?php esc_html_e('Keep for', 'ruvelo-errors'); ?></label></th>
            <td>
                <input type="number" id="re-days" name="days" min="1" max="365" class="small-text" value="<?php echo esc_attr((string) Plugin::days()); ?>"> <?php esc_html_e('days', 'ruvelo-errors'); ?>
                <p class="description"><?php esc_html_e('Occurrences older than this are deleted daily, and so are resolved or ignored errors not seen since. The latest 20 occurrences of each error are kept.', 'ruvelo-errors'); ?></p>
            </td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e('Early capture', 'ruvelo-errors'); ?></th>
            <td>
                <?php if (Plugin::loaderInstalled()) : ?>
                    <p><?php esc_html_e('On: errors are caught from before the other plugins load.', 'ruvelo-errors'); ?></p>
                <?php else : ?>
                    <label><input type="checkbox" name="loader" value="1"> <?php esc_html_e('Try again to add the small must-use plugin that catches errors while the other plugins load', 'ruvelo-errors'); ?></label>
                    <p class="description"><?php esc_html_e('Off: the mu-plugins folder could not be written. Errors are still caught once this plugin has loaded.', 'ruvelo-errors'); ?></p>
                <?php endif; ?>
            </td>
        </tr>
    </table>
    <?php submit_button(); ?>
</form>

<h2><?php esc_html_e('Check it works', 'ruvelo-errors'); ?></h2>
<p><?php esc_html_e('Stores a test error, as if it had happened, and emails it to the addresses above.', 'ruvelo-errors'); ?></p>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <?php wp_nonce_field('ruvelo_errors_test'); ?>
    <input type="hidden" name="action" value="ruvelo_errors_test">
    <button type="submit" class="button"><?php esc_html_e('Send a test error', 'ruvelo-errors'); ?></button>
    <?php if (Notifier::recipients() === []) : ?>
        <span class="description"><?php esc_html_e('No email address is set, so no email is sent.', 'ruvelo-errors'); ?></span>
    <?php endif; ?>
</form>
