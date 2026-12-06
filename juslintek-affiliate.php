<?php
/**
 * Plugin Name: Juslintek Affiliate
 * Plugin URI: https://github.com/juslintek/juslintek-affiliate
 * Description: Affiliate program management: referral tracking, commissions, and payouts.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Author: Linas Jusys
 * Author URI: https://github.com/juslintek
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: juslintek-affiliate
 */

defined('ABSPATH') || exit;

define('JUSLINTEK_AFFILIATE_VERSION', '1.0.0');
define('JUSLINTEK_AFFILIATE_FILE', __FILE__);
define('JUSLINTEK_AFFILIATE_DIR', plugin_dir_path(__FILE__));
define('JUSLINTEK_AFFILIATE_URL', plugin_dir_url(__FILE__));

require_once __DIR__ . '/autoload.php';

add_action('init', [\Juslintek\Affiliate\AffiliateSystem::class, 'register']);

// Admin settings page + payout action.
add_action('admin_menu', [\Juslintek\Affiliate\Settings::class, 'register_menu']);
add_action('admin_init', [\Juslintek\Affiliate\Settings::class, 'register_settings']);
\Juslintek\Affiliate\Settings::register_actions();

add_action('plugins_loaded', function () {
    if (defined('WP_CLI') && WP_CLI) {
        \WP_CLI::add_command('juslintek-affiliate', \Juslintek\Affiliate\CLI\AffiliateCommand::class);
    }
});
