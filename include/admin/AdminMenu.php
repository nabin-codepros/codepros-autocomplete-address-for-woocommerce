<?php

/**
 * Admin Menu for Autocomplete Address for Woo
 *
 * @since   1.2
 * @package CPAI_Autocomplete_Address_WooCommerce
 */

namespace CPAI\Admin;

use CPAI\LicenseManager;
use CPAI\MapsHealth;
use CPAI\Settings;

if (!defined('ABSPATH')) {
    exit;
}
/**
 * Class AdminMenu
 *
 * Handles admin menu and settings page for the plugin.
 */
class AdminMenu
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        add_filter('woocommerce_settings_tabs_array', [$this, 'add_settings_tab'], 50);
        add_action('woocommerce_settings_tabs_cpai_autocomplete', [$this, 'settings_tab']);
        add_action('woocommerce_update_options_cpai_autocomplete', [$this, 'update_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        add_action('woocommerce_admin_field_cpai_license_field', [$this, 'render_license_field']);
        add_action('woocommerce_admin_field_cpai_api_key_field', [$this, 'render_api_key_field']);
    }

    /**
     * Add a new settings tab to the WooCommerce settings tabs array.
     *
     * @param  array $settings_tabs Array of WooCommerce setting tabs & their labels.
     * @return array
     */
    public function add_settings_tab($settings_tabs)
    {
        $settings_tabs['cpai_autocomplete'] = __('Autocomplete Address', 'codepros-autocomplete-address-for-woocommerce');
        return $settings_tabs;
    }

    /**
     * Uses the WooCommerce admin fields API to output settings via the @see woocommerce_admin_fields() function.
     *
     * @uses woocommerce_admin_fields()
     * @uses self::get_settings()
     */
    public function settings_tab()
    {
        woocommerce_admin_fields($this->get_settings());
    }

    /**
     * Uses the WooCommerce options API to save settings via the @see woocommerce_update_options() function.
     * The license key field is intentionally excluded — it is managed exclusively via AJAX.
     *
     * @uses woocommerce_update_options()
     * @uses self::get_settings()
     */
    public function update_settings()
    {
        $settings = $this->get_settings();

        // Remove the license key and its section from bulk save so it is never
        // overwritten via the standard WooCommerce settings form submit.
        unset($settings['cpai_license_key'], $settings['cpai_license_section_title'], $settings['cpai_license_section_end']);

        // The API key field shows a masked value, so it is saved separately
        // (see save_api_key()) instead of by WooCommerce's bulk save.
        unset($settings['cpai_autocomplete_api_key']);

        woocommerce_update_options($settings);

        $this->save_api_key();
    }

    /**
     * Save the Google API key field from the settings form.
     *
     * The field is rendered with the masked key (Settings::mask_api_key()).
     * Submitting that masked value unchanged keeps the saved key, and does
     * not call update_option(), so the key-rejected flag is not cleared.
     * A half-edited mask is refused with an error. Anything else, including
     * an empty field, is saved as before.
     *
     * @since 1.2.5
     *
     * @return void
     */
    private function save_api_key(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC_Admin_Settings::save() checks the woocommerce-settings nonce before this action runs.
        if (!isset($_POST['cpai_autocomplete_api_key'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.
        $submitted = sanitize_text_field(wp_unslash($_POST['cpai_autocomplete_api_key']));
        $saved     = (string) get_option('cpai_autocomplete_api_key', '');
        $decision  = Settings::resolve_submitted_api_key($submitted, $saved);

        if ($decision['action'] === Settings::API_KEY_INVALID) {
            \WC_Admin_Settings::add_error(__('Please paste the full API key.', 'codepros-autocomplete-address-for-woocommerce'));
            return;
        }

        if ($decision['action'] === Settings::API_KEY_SAVE) {
            // update_option() fires update_option_cpai_autocomplete_api_key
            // only when the value changes, which clears the key-rejected flag
            // (see MapsHealth::__construct()).
            update_option('cpai_autocomplete_api_key', $decision['value']);
        }
    }

    /**
     * Enqueue admin JS on the Autocomplete Address settings tab.
     *
     * @return void
     */
    public function enqueue_admin_scripts(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!isset($_GET['tab']) || $_GET['tab'] !== 'cpai_autocomplete') {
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

        wp_localize_script('cpai-license-admin', 'cpaiLicense', self::license_script_data(Settings::SCOPE_SITE));

        self::enqueue_api_key_verify_script(Settings::SCOPE_SITE);
    }

    /**
     * Enqueue the API key "Verify" button script and its localized data.
     *
     * Shared by the per-site settings tab and the Network Admin page — the
     * verify AJAX call itself is identical either way (it just tests whatever
     * key is currently typed into whichever field triggered it), but the
     * capability required to run it differs, so $scope is passed through to
     * the AJAX handler (see MapsHealth::cap_for_verify_request()).
     *
     * @param  string $scope Settings::SCOPE_SITE or Settings::SCOPE_NETWORK.
     * @return void
     */
    public static function enqueue_api_key_verify_script(string $scope): void
    {
        wp_enqueue_script(
            'cpai-api-key-admin',
            esc_url(CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_URL . '/assets/js/cpai-api-key-admin.js'),
            ['jquery'],
            CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION,
            true
        );

        wp_localize_script('cpai-api-key-admin', 'cpaiApiKeyVerify', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce(MapsHealth::NONCE_ACTION),
            'scope'   => $scope,
            'i18n'    => [
                'verifying'      => __('Verifying…', 'codepros-autocomplete-address-for-woocommerce'),
                'verify'         => __('Verify', 'codepros-autocomplete-address-for-woocommerce'),
                'empty_key'      => __('Please enter an API key to verify.', 'codepros-autocomplete-address-for-woocommerce'),
                'request_failed' => __('Request failed. Please try again.', 'codepros-autocomplete-address-for-woocommerce'),
            ],
        ]);
    }

    /**
     * Build the `cpaiLicense` localization payload for the license admin script.
     *
     * Shared by the per-site settings tab and the Network Admin page so the two
     * enqueues cannot drift. Only the scope, the resolved status, and the
     * deactivation confirmation copy differ between them.
     *
     * @param  string $scope Settings::SCOPE_SITE or Settings::SCOPE_NETWORK.
     * @return array
     */
    public static function license_script_data(string $scope): array
    {
        $is_network = ($scope === Settings::SCOPE_NETWORK);

        $confirm = $is_network
            ? __('Are you sure you want to deactivate the network license?', 'codepros-autocomplete-address-for-woocommerce')
            : __('Are you sure you want to deactivate your license?', 'codepros-autocomplete-address-for-woocommerce');

        return [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('cpai_license_nonce'),
            'scope'   => $scope,
            'status'  => $is_network ? LicenseManager::get_status(Settings::SCOPE_NETWORK) : LicenseManager::get_status(),
            // Target of the "Get Pro" badge on premium-only rows (.cpai-pro-row).
            'purchaseUrl' => esc_url_raw(LicenseNotices::PURCHASE_URL),
            'i18n'    => [
                'get_pro'            => __('Get PRO', 'codepros-autocomplete-address-for-woocommerce'),
                'activating'         => __('Activating…', 'codepros-autocomplete-address-for-woocommerce'),
                'activate'           => __('Activate License', 'codepros-autocomplete-address-for-woocommerce'),
                'deactivating'       => __('Deactivating…', 'codepros-autocomplete-address-for-woocommerce'),
                'deactivate'         => __('Deactivate License', 'codepros-autocomplete-address-for-woocommerce'),
                'confirm_deactivate' => $confirm,
                'request_failed'     => __('Request failed. Please try again.', 'codepros-autocomplete-address-for-woocommerce'),
            ],
        ];
    }

    /**
     * Get all the settings for this plugin for @see woocommerce_admin_fields() function.
     *
     * @return array Array of settings for @see woocommerce_admin_fields() function.
     */
    public function get_settings()
    {
        $is_premium_active = LicenseManager::is_premium_active();

        // Shipping is a premium feature. While no license is active, show the
        // toggle checked-but-disabled as a teaser — the actual front-end gating
        // in AutocompleteAddress still requires an active license, so this
        // forced value can never enable shipping autocomplete on its own.
        $shipping_field = array(
            'name' => __('Enable for shipping', 'codepros-autocomplete-address-for-woocommerce'),
            'type' => 'checkbox',
            'desc' => $this->shipping_field_desc(),
            'default' => 'no',
            'id' => 'cpai_autocomplete_enable_for_shipping',
        );

        if (!$is_premium_active) {
            $shipping_field['disabled']  = true;
            // Flag the label cell as a Pro feature while no license is active.
            $shipping_field['row_class'] = 'panel  cpai-pro-row';
        }

        $settings = array(
            'section_title' => array(
                'name' => __('Autocomplete Address Settings', 'codepros-autocomplete-address-for-woocommerce'),
                'type' => 'title',
                'desc' => __('Configure the autocomplete address settings for your WooCommerce store.', 'codepros-autocomplete-address-for-woocommerce'),
                'id' => 'cpai_autocomplete_section_title'
            ),
            'cpai_autocomplete_api_key' => array(
                'name' => __('Google API Key', 'codepros-autocomplete-address-for-woocommerce'),
                'type' => 'cpai_api_key_field',
                'desc' => $this->api_key_field_desc(),
                'id' => 'cpai_autocomplete_api_key',
                'class' => 'cpai-field-wide'
            ),
            'cpai_autocomplete_enable_for_billing' => array(
                'name' => __('Enable for billing', 'codepros-autocomplete-address-for-woocommerce'),
                'type' => 'checkbox',
                'desc' => __('Enable autocomplete for the billing address.', 'codepros-autocomplete-address-for-woocommerce'),
                'default' => 'no',
                'id' => 'cpai_autocomplete_enable_for_billing',
            ),
            'cpai_autocomplete_enable_for_shipping' => $shipping_field,
            'section_end' => array(
                'type' => 'sectionend',
                'id' => 'cpai_autocomplete_section_end'
            ),

            // License section
            'cpai_license_section_title' => array(
                'name' => __('License', 'codepros-autocomplete-address-for-woocommerce'),
                'type' => 'title',
                'desc' => __('Shipping-address autocomplete is a premium feature. Enter your license key to enable it. Billing autocomplete is always free.', 'codepros-autocomplete-address-for-woocommerce'),
                'id'   => 'cpai_license_section_title',
            ),
            'cpai_license_key' => array(
                'name' => __('License Key', 'codepros-autocomplete-address-for-woocommerce'),
                'type' => 'cpai_license_field',
                'desc' => '',

                'id'   => 'cpai_license_key',
                'class' => 'cpai-field-wide',
            ),
            'cpai_license_section_end' => array(
                'type' => 'sectionend',
                'id'   => 'cpai_license_section_end',
            ),
        );

        return apply_filters('cpai_woocommerce_autocomplete_settings', $settings);
    }

    /**
     * Description for the Google API key field.
     *
     * On multisite the per-subsite key is an optional override of the network
     * default, so the copy reflects whether a network default is configured.
     *
     * @return string
     */
    private function api_key_field_desc(): string
    {
        if (!is_multisite()) {
            return __('Enter your Google Places API key. Get one from Google Cloud Console.', 'codepros-autocomplete-address-for-woocommerce');
        }

        $has_network_default = (string) Settings::get_scoped('cpai_autocomplete_api_key', Settings::SCOPE_NETWORK, '') !== '';

        if ($has_network_default) {
            return __(
                'Override the network default Google Places API key for this site. Leave blank to use the network default.',
                'codepros-autocomplete-address-for-woocommerce'
            );
        }

        return __('Enter your Google Places API key, or set a network default in Network Admin → Settings. Get one from Google Cloud Console.', 'codepros-autocomplete-address-for-woocommerce');
    }

    /**
     * Render the Google API key field with an inline "Verify" button.
     * Hooked to woocommerce_admin_field_cpai_api_key_field.
     *
     * The field shows the saved key masked (Settings::mask_api_key()); the
     * full key is never printed. The masked value is also kept in
     * data-cpai-masked so the Verify script can tell an untouched field
     * apart and verify the saved key on the server instead (see
     * MapsHealth::handle_verify_key()). Saving is handled by save_api_key().
     *
     * @param  array $value Field config array from get_settings().
     * @return void
     */
    public function render_api_key_field(array $value): void
    {
        $masked_value = Settings::mask_api_key((string) \WC_Admin_Settings::get_option($value['id'], ''));
        $description  = \WC_Admin_Settings::get_field_description($value);
?>
        <tr valign="top">
            <th scope="row" class="titledesc">
                <label for="<?php echo esc_attr($value['id']); ?>">
                    <?php echo esc_html($value['name']); ?>
                </label>
                <?php echo $description['tooltip_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
                ?>
            </th>
            <td class="forminp">
                <span class="cpai-api-key-control">
                    <input name="<?php echo esc_attr($value['id']); ?>" id="<?php echo esc_attr($value['id']); ?>" type="text"
                        value="<?php echo esc_attr($masked_value); ?>" data-cpai-masked="<?php echo esc_attr($masked_value); ?>"
                        autocomplete="off" class="<?php echo esc_attr($value['class'] ?? ''); ?>" />
                    <button type="button" id="cpai-verify-api-key-btn" class="button">
                        <?php esc_html_e('Verify', 'codepros-autocomplete-address-for-woocommerce'); ?>
                    </button>
                </span>
                <span id="cpai-verify-api-key-message" class="cpai-verify-message"></span>
                <?php echo $description['description']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
                ?>
            </td>
        </tr>
    <?php
    }

    /**
     * Description for the shipping toggle, flagging it as a premium feature and
     * surfacing when it is enabled but inactive for lack of a license.
     *
     * @return string
     */
    private function shipping_field_desc(): string
    {
        $desc = __('Enable autocomplete for the shipping address.', 'codepros-autocomplete-address-for-woocommerce');
        if (!LicenseManager::is_premium_active()) {
            $link = '<a href="' . esc_url(LicenseNotices::PURCHASE_URL) . '" target="_blank" rel="noopener noreferrer">'
                . esc_html__('Get Pro', 'codepros-autocomplete-address-for-woocommerce')
                . '</a>';

            $desc .= ' <strong class="cpai-inactive-warning">'
                . sprintf(
                    /* translators: %s: "Get Pro" link to the purchase page. */
                    esc_html__('Inactive: %s to unlock shipping autocomplete, or activate a license below.', 'codepros-autocomplete-address-for-woocommerce'),
                    $link
                )
                . '</strong>';
        }

        return $desc;
    }

    /**
     * Render the custom license key field with status badge and controls.
     * Hooked to woocommerce_admin_field_cpai_license_field.
     *
     * @param  array $value Field config array from get_settings().
     * @return void
     */
    public function render_license_field(array $value): void
    {
        // On multisite with no per-subsite override, the effective license is
        // inherited from the network default and managed in Network Admin.
        $network_managed = LicenseManager::is_using_network_license();

    ?>
        <tr valign="top">
            <th scope="row" class="titledesc">
                <label for="<?php echo esc_attr($value['id']); ?>">
                    <?php echo esc_html($value['name']); ?>
                </label>
            </th>
            <td class="forminp">
                <?php self::render_license_controls($value['id'], LicenseManager::get_status(), LicenseManager::get_license_key() !== '', $network_managed); ?>
            </td>
        </tr>
    <?php
    }

    /**
     * Render the license input, status badge and activate/deactivate controls.
     *
     * Reused by both the subsite WooCommerce tab and the network admin page.
     * The button IDs are fixed so cpai-license-admin.js binds to them on either
     * page; the active scope is conveyed to the AJAX handler via the localized
     * cpaiLicense.scope value, not from here.
     *
     * @param string $field_id        Input id/name.
     * @param string $status          Effective license status to badge.
     * @param bool   $has_license      Whether a key is stored in the active scope.
     * @param bool   $network_managed  True on a subsite inheriting the network license.
     * @return void
     */
    public static function render_license_controls(string $field_id, string $status, bool $has_license, bool $network_managed = false): void
    {
        $status_labels = [
            LicenseManager::STATUS_LICENSED => ['label' => __('Active', 'codepros-autocomplete-address-for-woocommerce'),       'modifier' => 'licensed'],
            LicenseManager::STATUS_EXPIRED  => ['label' => __('Expired', 'codepros-autocomplete-address-for-woocommerce'),      'modifier' => 'expired'],
            LicenseManager::STATUS_NONE     => ['label' => __('', 'codepros-autocomplete-address-for-woocommerce'), 'modifier' => 'none'],
        ];

        $badge = $status_labels[$status] ?? ['label' => $status, 'modifier' => 'none'];

        // When the license is inherited from the network, the local field never
        // masks a key (there is none stored locally) and only ever offers to add
        // a per-site override — never a deactivate of the network license.
        $is_licensed   = ($status === LicenseManager::STATUS_LICENSED);
        $show_override = $network_managed;
        $mask          = $has_license && !$network_managed;
    ?>
        <span class="cpai-license-control">
            <input type="<?php echo $mask ? 'password' : 'text'; ?>" id="cpai_license_key"
                name="<?php echo esc_attr($field_id); ?>" value="<?php echo esc_attr($mask ? str_repeat('•', 16) : ''); ?>"
                placeholder="<?php echo $mask ? esc_attr__('License key saved — enter a new key to replace it', 'codepros-autocomplete-address-for-woocommerce') : esc_attr__('Enter your license key', 'codepros-autocomplete-address-for-woocommerce'); ?>" />
            <?php if ($show_override || !$is_licensed) : ?>
                <button type="button" id="cpai-activate-license-btn" class="button button-primary">
                    <?php $show_override
                        ? esc_html_e('Activate Site License', 'codepros-autocomplete-address-for-woocommerce')
                        : esc_html_e('Activate License', 'codepros-autocomplete-address-for-woocommerce'); ?>
                </button>
            <?php else : ?>
                <button type="button" id="cpai-deactivate-license-btn" class="button">
                    <?php esc_html_e('Deactivate License', 'codepros-autocomplete-address-for-woocommerce'); ?>
                </button>
            <?php endif; ?>
            <span class="cpai-license-badge cpai-license-badge--<?php echo esc_attr($badge['modifier']); ?>">
                <?php echo esc_html($badge['label']); ?>
            </span>
        </span>

        <?php if ($network_managed) : ?>
            <p class="description cpai-license-override-desc">
                <strong><?php esc_html_e('Managed via network', 'codepros-autocomplete-address-for-woocommerce'); ?></strong>
                <?php esc_html_e('This site uses the network license. Enter a key above to license this site independently.', 'codepros-autocomplete-address-for-woocommerce'); ?>
            </p>
        <?php endif; ?>

        <span id="cpai-license-message" class="cpai-license-message"></span>
<?php
    }
}
