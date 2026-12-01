<?php

/**
 * License Admin Notices for Autocomplete Address for WooCommerce
 *
 * @since   1.2
 * @package CPAI_Autocomplete_Address_WooCommerce
 */

namespace CPAI\Admin;

use CPAI\LicenseManager;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class LicenseNotices
 *
 * Renders admin notices based on the current license status.
 */
class LicenseNotices
{
    /**
     * CodePros purchase page, shared by these notices and the settings tab's
     * "Get Pro" badge.
     *
     * No trailing slash: the store 404s on "/codepros-autocomplete-address-for-woocommerce/".
     */
    public const PURCHASE_URL = 'https://store.codepros.ai/codepros-autocomplete-address-for-woocommerce?utm_source=plugin&utm_medium=settings&utm_campaign=shipping-lock';

    /**
     * Constructor.
     */
    public function __construct()
    {
        add_action('admin_notices', [$this, 'render_notices']);
    }

    /**
     * Render the appropriate admin notice based on license status.
     *
     * Notices are scoped to this plugin's WooCommerce settings tab, where the
     * license controls live. Messaging reflects the free-billing / premium-
     * shipping model: billing autocomplete always works; only shipping depends
     * on a license. On multisite, a subsite inheriting the network license is
     * messaged differently from one that manages its own.
     *
     * @return void
     */
    public function render_notices(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!isset($_GET['tab']) || $_GET['tab'] !== 'cpai_autocomplete') {
            return;
        }

        $status          = LicenseManager::get_status();
        $network_managed = LicenseManager::is_using_network_license();

        switch ($status) {
            case LicenseManager::STATUS_LICENSED:
                $this->notice_licensed();
                break;
            case LicenseManager::STATUS_EXPIRED:
                // A network license inside its grace window still serves premium
                // shipping, so warn that it is winding down rather than telling
                // the admin (incorrectly) that shipping is already paused.
                if ($network_managed && LicenseManager::within_grace()) {
                    $this->notice_grace();
                } else {
                    $this->notice_expired($network_managed);
                }
                break;
            case LicenseManager::STATUS_NONE:
                $this->notice_unlicensed($network_managed);
                break;
        }
    }

    /**
     * Notice: license is active (dismissible for 24 h).
     */
    private function notice_licensed(): void
    {
        $transient_key = 'cpai_license_notice_dismissed_' . get_current_user_id();

        if (get_transient($transient_key)) {
            return;
        }
?>
        <div class="notice notice-success is-dismissible" id="cpai-license-active-notice">
            <p>
                <strong><?php esc_html_e('Address Autocomplete for WooCommerce', 'codepros-autocomplete-address-for-woocommerce'); ?></strong>
                &mdash;
                <?php esc_html_e('License active. Billing and shipping autocomplete are enabled.', 'codepros-autocomplete-address-for-woocommerce'); ?>
            </p>
        </div>
    <?php
        // The dismiss handler lives in cpai-license-admin.js, which is enqueued on
        // this same settings tab (and reuses the localized cpaiLicense nonce).
    }

    /**
     * Notice: network license expired but still inside the grace window.
     *
     * Shipping autocomplete is still live; this is a wind-down warning so the
     * admin can renew before grace lapses.
     */
    private function notice_grace(): void
    {
    ?>
        <div class="notice notice-warning">
            <p>
                <strong><?php esc_html_e('Address Autocomplete for WooCommerce', 'codepros-autocomplete-address-for-woocommerce'); ?></strong>
                &mdash;
                <?php esc_html_e('Your network license has expired. Shipping-address autocomplete is still active for a short grace period — contact your network administrator to renew before it is paused.', 'codepros-autocomplete-address-for-woocommerce'); ?>
            </p>
        </div>
    <?php
    }

    /**
     * Notice: license expired — premium shipping autocomplete is paused.
     *
     * @param bool $network_managed True when this site inherits the network license.
     */
    private function notice_expired(bool $network_managed): void
    {
    ?>
        <div class="notice notice-error">
            <p>
                <strong><?php esc_html_e('CodePros Autocomplete Address', 'codepros-autocomplete-address-for-woocommerce'); ?></strong>
                &mdash;
                <?php if ($network_managed) : ?>
                    <?php esc_html_e('Your network license has expired — shipping-address autocomplete is paused. Contact your network administrator, or activate a license for this site below. Billing autocomplete still works.', 'codepros-autocomplete-address-for-woocommerce'); ?>
                <?php else : ?>
                    <?php esc_html_e('Your license has expired — shipping-address autocomplete is paused. Billing autocomplete still works.', 'codepros-autocomplete-address-for-woocommerce'); ?>
                    <a href="<?php echo esc_url($this->get_purchase_url()); ?>" target="_blank"
                        rel="noopener noreferrer"><?php esc_html_e('Renew your license', 'codepros-autocomplete-address-for-woocommerce'); ?></a>
                <?php endif; ?>
            </p>
        </div>
    <?php
    }

    /**
     * Notice: no license — upsell premium shipping autocomplete.
     *
     * @param bool $network_managed True when this site inherits the network license.
     */
    private function notice_unlicensed(bool $network_managed): void
    {
    ?>
        <div class="notice notice-warning">
            <p>
                <strong><?php esc_html_e('Autocomplete Address:', 'codepros-autocomplete-address-for-woocommerce'); ?></strong>
                <?php if ($network_managed) : ?>
                    <?php esc_html_e('Shipping-address autocomplete is a premium feature and is not licensed network-wide. Activate a license for this site below, or ask your network administrator. Billing autocomplete is active and free.', 'codepros-autocomplete-address-for-woocommerce'); ?>
                <?php else : ?>
                    <?php esc_html_e('Shipping-address autocomplete is a premium feature. Activate your license to enable it. Billing autocomplete is active and free.', 'codepros-autocomplete-address-for-woocommerce'); ?>
                    <a href="<?php echo esc_url($this->get_purchase_url()); ?>" target="_blank"
                        rel="noopener noreferrer"><?php esc_html_e('Get a license', 'codepros-autocomplete-address-for-woocommerce'); ?></a>
                <?php endif; ?>
            </p>
        </div>
<?php
    }

    /**
     * URL to the CodePros purchase page.
     *
     * @return string
     */
    private function get_purchase_url(): string
    {
        return self::PURCHASE_URL;
    }
}
