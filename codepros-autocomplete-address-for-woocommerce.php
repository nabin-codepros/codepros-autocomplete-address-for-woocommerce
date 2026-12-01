<?php
/**
 * Plugin Name: Address Autocomplete for WooCommerce 
 * Description: Enhance your WooCommerce checkout experience with Google Places address autocomplete functionality.
 * Author: Code Pros
 * Author URI: https://codepros.ai
 * Contributors: codeprosai
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Version: 1.2.3
 * Requires at least: 6.6
 * Tested up to: 7.1
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 11.0.1
 * Text Domain: codepros-autocomplete-address-for-woocommerce
 * Requires Plugins: woocommerce
 */

if (!defined('ABSPATH')) {
    exit;
}
/**
 * Required minimums and constants
 */
define('CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION', '1.2.3');
define('CPAI_AUTOCOMPLETE_ADDRESS_WOO_MAIN_FILE', __FILE__);
define('CPAI_AUTOCOMPLETE_ADDRESS_WOO_ABSPATH', __DIR__ . '/');
define('CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_URL', untrailingslashit(plugins_url('', __FILE__)));
define('CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_PATH', untrailingslashit(plugin_dir_path(__FILE__)));

// Require once the Composer Autoload
require_once dirname(__FILE__) . '/vendor/autoload.php'; 

use CPAI\Installer;
use CPAI\BaseController;

register_activation_hook(__FILE__, [Installer::class, 'activate']);
register_deactivation_hook(__FILE__, [Installer::class, 'deactivate']);
register_uninstall_hook(__FILE__, 'cpai_autocomplete_address_woo_uninstall');

add_action(
    'before_woocommerce_init',
    function () {
        if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        }
    }
);

add_action('plugins_loaded', 'cpai_autocomplete_address_woo_init');

/**
 * Initialize the plugin.
 *
 * @return void
 */
function cpai_autocomplete_address_woo_init()
{
    if (class_exists('WooCommerce')) {
        BaseController::getInstance()->register();
    } else {
        add_action('admin_notices', 'cpai_autocomplete_address_woo_missing_wc_notice');
        return;
    }
}

add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'cpai_autocomplete_address_plugin_settings_link');

/**
 * Add settings link to plugin action links
 *
 * @param  array $settings Existing settings links.
 * @return array $settings Modified settings links.
 */
if (!function_exists('cpai_autocomplete_address_plugin_settings_link')) {
    function cpai_autocomplete_address_plugin_settings_link($settings)
    {
        $settings[] = '<a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=cpai_autocomplete')) . '">'
        . esc_html__('Settings', 'codepros-autocomplete-address-for-woocommerce') . '</a>';
        return $settings;
    }
}

/**
 * Display admin notice when WooCommerce is not active.
 *
 * @return void
 */
function cpai_autocomplete_address_woo_missing_wc_notice()
{
    ?>
    <div class="notice notice-error">
        <p>
            <?php
            echo esc_html__('Address Autocomplete for WooCommerce requires WooCommerce to be installed and active.', 'codepros-autocomplete-address-for-woocommerce');
            ?>
        </p>
    </div>
    <?php
}
