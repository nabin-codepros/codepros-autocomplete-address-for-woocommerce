<?php

/**
 * Network Admin settings page for Autocomplete Address for WooCommerce.
 *
 * Exposes the network defaults — the Google API key and the license — once for
 * every subsite. Only instantiated on multisite (see BaseController). Per-subsite
 * overrides remain on the WooCommerce settings tab; values set here apply to any
 * subsite that has not set its own.
 *
 * @since   1.2
 * @package CPAI_Autocomplete_Address_WooCommerce
 */

namespace CPAI\Admin;

use CPAI\LicenseManager;
use CPAI\Settings;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class NetworkAdminMenu
 *
 * Adds a Network Admin → Settings page for network-wide defaults.
 */
class NetworkAdminMenu
{
    const MENU_SLUG    = 'cpai-autocomplete-network';
    const SAVE_ACTION  = 'cpai-autocomplete-network-save';
    const NONCE_ACTION = 'cpai_network_settings';

    /**
     * Constructor.
     */
    public function __construct()
    {
        add_action('network_admin_menu', [$this, 'register_menu']);
        add_action('network_admin_edit_' . self::SAVE_ACTION, [$this, 'save']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('network_admin_notices', [$this, 'render_notice']);
    }

    /**
     * Register the network settings submenu page.
     *
     * @return void
     */
    public function register_menu(): void
    {
        add_submenu_page(
            'settings.php',
            __('Autocomplete Address', 'codepros-autocomplete-address-for-woocommerce'),
            __('Autocomplete Address', 'codepros-autocomplete-address-for-woocommerce'),
            'manage_network_options',
            self::MENU_SLUG,
            [$this, 'render_page']
        );
    }

    /**
     * Whether the current screen is this network settings page.
     *
     * @return bool
     */
    private function is_settings_page(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return is_network_admin() && isset($_GET['page']) && $_GET['page'] === self::MENU_SLUG;
    }

    /**
     * Enqueue the shared license admin script with network scope.
     *
     * @return void
     */
    public function enqueue_scripts(): void
    {
        if (!$this->is_settings_page()) {
            return;
        }

        wp_enqueue_style(
            'cpai-admin',
            esc_url(CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_URL . '/assets/css/cpai-admin.css'),
            [],
            CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION
        );

        wp_enqueue_script(
            'cpai-license-admin',
            esc_url(CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_URL . '/assets/js/cpai-license-admin.js'),
            ['jquery'],
            CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION,
            true
        );

        wp_localize_script('cpai-license-admin', 'cpaiLicense', AdminMenu::license_script_data(Settings::SCOPE_NETWORK));

        AdminMenu::enqueue_api_key_verify_script(Settings::SCOPE_NETWORK);
    }

    /**
     * Show a network-admin notice when the network license needs attention.
     *
     * Surfaces the network-scoped license state (expired or never set) to
     * network admins everywhere in Network Admin except this plugin's own
     * settings page, which already exposes the controls inline. Billing
     * autocomplete is always free, so the messaging only concerns shipping.
     *
     * @return void
     */
    public function render_notice(): void
    {
        if (!current_user_can('manage_network_options') || $this->is_settings_page()) {
            return;
        }

        $status      = LicenseManager::get_status(Settings::SCOPE_NETWORK);
        $settings_url = network_admin_url('settings.php?page=' . self::MENU_SLUG);

        if ($status === LicenseManager::STATUS_EXPIRED) {
            ?>
            <div class="notice notice-error">
                <p>
                    <strong><?php esc_html_e('Autocomplete Address:', 'codepros-autocomplete-address-for-woocommerce'); ?></strong>
                    <?php esc_html_e('Your network license has expired — premium shipping-address autocomplete is paused on sites using the network license. Billing autocomplete still works.', 'codepros-autocomplete-address-for-woocommerce'); ?>
                    <a href="<?php echo esc_url($settings_url); ?>"><?php esc_html_e('Renew or update your license', 'codepros-autocomplete-address-for-woocommerce'); ?></a>
                </p>
            </div>
            <?php
            return;
        }

        if ($status === LicenseManager::STATUS_NONE) {
            ?>
            <div class="notice notice-warning">
                <p>
                    <strong><?php esc_html_e('Autocomplete Address:', 'codepros-autocomplete-address-for-woocommerce'); ?></strong>
                    <?php esc_html_e('Shipping-address autocomplete is a premium feature. Activate a network license to enable it across your sites. Billing-address autocomplete is active and free.', 'codepros-autocomplete-address-for-woocommerce'); ?>
                    <a href="<?php echo esc_url($settings_url); ?>"><?php esc_html_e('Activate a network license', 'codepros-autocomplete-address-for-woocommerce'); ?></a>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Handle the network settings form submit.
     *
     * Network admin pages cannot use options.php, so the API key is saved here
     * manually (nonce + capability) and the user is redirected back with an
     * "updated" flag. The license is managed separately via AJAX.
     *
     * The field shows the masked key (see render_page()): the unchanged masked
     * value keeps the saved key, and a half-edited mask is refused with an
     * error instead of being saved.
     *
     * @return void
     */
    public function save(): void
    {
        if (!current_user_can('manage_network_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'codepros-autocomplete-address-for-woocommerce'));
        }

        check_admin_referer(self::NONCE_ACTION);

        $submitted = isset($_POST['cpai_autocomplete_api_key'])
            ? sanitize_text_field(wp_unslash($_POST['cpai_autocomplete_api_key']))
            : '';
        $saved     = (string) Settings::get_scoped('cpai_autocomplete_api_key', Settings::SCOPE_NETWORK, '');
        $decision  = Settings::resolve_submitted_api_key($submitted, $saved);

        if ($decision['action'] === Settings::API_KEY_INVALID) {
            wp_safe_redirect(add_query_arg(
                ['page' => self::MENU_SLUG, 'cpai_key_error' => 'masked'],
                network_admin_url('settings.php')
            ));
            exit;
        }

        if ($decision['action'] === Settings::API_KEY_SAVE) {
            // update_site_option() fires its hook only when the value changes,
            // which clears the key-rejected flag on inheriting subsites.
            Settings::update_scoped('cpai_autocomplete_api_key', $decision['value'], Settings::SCOPE_NETWORK);
        }

        wp_safe_redirect(add_query_arg(
            ['page' => self::MENU_SLUG, 'updated' => 'true'],
            network_admin_url('settings.php')
        ));
        exit;
    }

    /**
     * Render the network settings page.
     *
     * @return void
     */
    public function render_page(): void
    {
        if (!current_user_can('manage_network_options')) {
            return;
        }

        $masked_key = Settings::mask_api_key((string) Settings::get_scoped('cpai_autocomplete_api_key', Settings::SCOPE_NETWORK, ''));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $updated = isset($_GET['updated']) && $_GET['updated'] === 'true';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $key_error = isset($_GET['cpai_key_error']) && $_GET['cpai_key_error'] === 'masked';
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Autocomplete Address — Network Settings', 'codepros-autocomplete-address-for-woocommerce'); ?></h1>

            <?php if ($updated) : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e('Network settings saved.', 'codepros-autocomplete-address-for-woocommerce'); ?></p>
                </div>
            <?php endif; ?>

            <?php if ($key_error) : ?>
                <div class="notice notice-error is-dismissible">
                    <p><?php esc_html_e('Please paste the full API key.', 'codepros-autocomplete-address-for-woocommerce'); ?></p>
                </div>
            <?php endif; ?>

            <p><?php esc_html_e('These defaults apply to every site on the network. A site can override the API key on its own WooCommerce → Settings → Autocomplete Address tab, or activate its own license there.', 'codepros-autocomplete-address-for-woocommerce'); ?></p>

            <form method="post" action="<?php echo esc_url(network_admin_url('edit.php?action=' . self::SAVE_ACTION)); ?>">
                <?php wp_nonce_field(self::NONCE_ACTION); ?>
                <table class="form-table" role="presentation">
                    <tr valign="top">
                        <th scope="row">
                            <label for="cpai_autocomplete_api_key"><?php esc_html_e('Network default Google API key', 'codepros-autocomplete-address-for-woocommerce'); ?></label>
                        </th>
                        <td>
                            <span class="cpai-api-key-control">
                                <input
                                    type="text"
                                    id="cpai_autocomplete_api_key"
                                    name="cpai_autocomplete_api_key"
                                    value="<?php echo esc_attr($masked_key); ?>"
                                    data-cpai-masked="<?php echo esc_attr($masked_key); ?>"
                                    autocomplete="off"
                                    class="cpai-field-wide"
                                    placeholder="<?php esc_attr_e('Enter your Google Places API key', 'codepros-autocomplete-address-for-woocommerce'); ?>"
                                />
                                <button type="button" id="cpai-verify-api-key-btn" class="button">
                                    <?php esc_html_e('Verify', 'codepros-autocomplete-address-for-woocommerce'); ?>
                                </button>
                            </span>
                            <span id="cpai-verify-api-key-message" class="cpai-verify-message"></span>
                            <p class="description"><?php esc_html_e('Used by any site that has not set its own key. Get one from Google Cloud Console.', 'codepros-autocomplete-address-for-woocommerce'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(__('Save Network Settings', 'codepros-autocomplete-address-for-woocommerce')); ?>
            </form>

            <hr>

            <h2><?php esc_html_e('Network License', 'codepros-autocomplete-address-for-woocommerce'); ?></h2>
            <p><?php esc_html_e('Activate a license here to enable premium shipping-address autocomplete across every site that has not licensed itself independently. Network-wide activation requires an Agency license — a Single Site license must be activated on an individual site instead.', 'codepros-autocomplete-address-for-woocommerce'); ?></p>

            <?php
            $network_status = LicenseManager::get_status(Settings::SCOPE_NETWORK);
            $network_type   = LicenseManager::get_license_type(Settings::SCOPE_NETWORK);
            if ($network_status === LicenseManager::STATUS_LICENSED && $network_type === LicenseManager::TYPE_SINGLE_SITE) : ?>
                <div class="notice notice-error inline">
                    <p>
                        <?php esc_html_e('The active network license is a Single Site license, so it does not enable shipping autocomplete network-wide. Replace it with an Agency license, or activate this key on a single site instead.', 'codepros-autocomplete-address-for-woocommerce'); ?>
                    </p>
                </div>
            <?php endif; ?>

            <table class="form-table" role="presentation">
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('License Key', 'codepros-autocomplete-address-for-woocommerce'); ?></th>
                    <td>
                        <?php AdminMenu::render_license_controls(
                            'cpai_license_key',
                            LicenseManager::get_status(Settings::SCOPE_NETWORK),
                            LicenseManager::get_license_key(Settings::SCOPE_NETWORK) !== '',
                            false
                        ); ?>
                    </td>
                </tr>
            </table>
        </div>
        <?php
    }
}
