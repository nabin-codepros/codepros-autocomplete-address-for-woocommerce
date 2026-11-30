<?php

/**
 * License AJAX Handler for Autocomplete Address for WooCommerce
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
 * Class LicenseAjax
 *
 * Handles AJAX requests for license activation, deactivation, and notice dismissal.
 */
class LicenseAjax
{
    const MAX_ATTEMPTS     = 5;
    const LOCKOUT_SECONDS  = MINUTE_IN_SECONDS * 1;

    /**
     * Constructor.
     */
    public function __construct()
    {
        add_action('wp_ajax_cpai_activate_license',       [$this, 'handle_activate']);
        add_action('wp_ajax_cpai_deactivate_license',     [$this, 'handle_deactivate']);
        add_action('wp_ajax_cpai_dismiss_license_notice', [$this, 'handle_dismiss']);
    }

    /**
     * Handle license activation AJAX request.
     *
     * @return void
     */
    public function handle_activate(): void
    {
        check_ajax_referer('cpai_license_nonce', 'nonce');

        $scope = $this->get_scope();

        if (!current_user_can($this->cap_for_scope($scope))) {
            wp_send_json_error(['message' => __('Unauthorized.', 'codepros-autocomplete-address-for-woocommerce')]);
        }

        $user_id      = get_current_user_id();
        $lockout_error = $this->get_lockout_message($user_id);

        if ($lockout_error !== null) {
            wp_send_json_error(['message' => $lockout_error]);
        }

        $key = isset($_POST['license_key']) ? sanitize_text_field(wp_unslash($_POST['license_key'])) : '';

        if (empty($key)) {
            wp_send_json_error(['message' => __('Please enter a license key.', 'codepros-autocomplete-address-for-woocommerce')]);
        }

        $this->record_attempt($user_id);

        $result = LicenseManager::activate_license($key, $scope);

        if ($result['success']) {
            $this->clear_attempts($user_id);
            wp_send_json_success(['message' => $result['message']]);
        } else {
            wp_send_json_error(['message' => $result['message']]);
        }
    }

    /**
     * Return an error message if the user is locked out, or null if allowed.
     *
     * @param  int $user_id
     * @return string|null
     */
    private function get_lockout_message(int $user_id): ?string
    {
        $lockout_until = get_transient('cpai_act_lock_' . $user_id);

        if ($lockout_until === false) {
            return null;
        }

        $remaining = (int) $lockout_until - time();

        if ($remaining <= 0) {
            delete_transient('cpai_act_lock_' . $user_id);
            delete_transient('cpai_act_cnt_' . $user_id);
            return null;
        }

        $minutes = (int) ceil($remaining / 60);

        return sprintf(
            /* translators: %d: minutes remaining until retry is allowed */
            _n(
                'Too many activation attempts. Please try again in %d minute.',
                'Too many activation attempts. Please try again in %d minutes.',
                $minutes,
                'codepros-autocomplete-address-for-woocommerce'
            ),
            $minutes
        );
    }

    /**
     * Increment the attempt counter for a user and lock them out after MAX_ATTEMPTS.
     *
     * @param  int $user_id
     * @return void
     */
    private function record_attempt(int $user_id): void
    {
        $count_key = 'cpai_act_cnt_' . $user_id;
        $count     = (int) get_transient($count_key) + 1;

        if ($count >= self::MAX_ATTEMPTS) {
            set_transient('cpai_act_lock_' . $user_id, time() + self::LOCKOUT_SECONDS, self::LOCKOUT_SECONDS);
            delete_transient($count_key);
        } else {
            set_transient($count_key, $count, self::LOCKOUT_SECONDS);
        }
    }

    /**
     * Clear rate-limit state after a successful activation.
     *
     * @param  int $user_id
     * @return void
     */
    private function clear_attempts(int $user_id): void
    {
        delete_transient('cpai_act_lock_' . $user_id);
        delete_transient('cpai_act_cnt_' . $user_id);
    }

    /**
     * Handle license deactivation AJAX request.
     *
     * @return void
     */
    public function handle_deactivate(): void
    {
        check_ajax_referer('cpai_license_nonce', 'nonce');

        $scope = $this->get_scope();

        if (!current_user_can($this->cap_for_scope($scope))) {
            wp_send_json_error(['message' => __('Unauthorized.', 'codepros-autocomplete-address-for-woocommerce')]);
        }

        LicenseManager::deactivate_license($scope);
        wp_send_json_success(['message' => __('License deactivated.', 'codepros-autocomplete-address-for-woocommerce')]);
    }

    /**
     * Read and validate the requested scope from the request.
     *
     * Defaults to the per-site store; network scope is only honoured on
     * multisite (it degrades to site otherwise, matching Settings).
     *
     * @return string Settings::SCOPE_SITE or Settings::SCOPE_NETWORK.
     */
    private function get_scope(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by caller.
        $requested = isset($_POST['scope']) ? sanitize_key(wp_unslash($_POST['scope'])) : Settings::SCOPE_SITE;

        if ($requested === Settings::SCOPE_NETWORK && is_multisite()) {
            return Settings::SCOPE_NETWORK;
        }

        return Settings::SCOPE_SITE;
    }

    /**
     * Capability required to manage the license set for a given scope.
     *
     * @param  string $scope Settings::SCOPE_SITE or Settings::SCOPE_NETWORK.
     * @return string
     */
    private function cap_for_scope(string $scope): string
    {
        return $scope === Settings::SCOPE_NETWORK ? 'manage_network_options' : 'manage_woocommerce';
    }

    /**
     * Handle license notice dismissal AJAX request.
     *
     * @return void
     */
    public function handle_dismiss(): void
    {
        check_ajax_referer('cpai_license_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'codepros-autocomplete-address-for-woocommerce')]);
        }

        set_transient('cpai_license_notice_dismissed_' . get_current_user_id(), 1, DAY_IN_SECONDS);
        wp_send_json_success();
    }
}
