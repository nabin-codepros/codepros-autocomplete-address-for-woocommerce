<?php

/**
 * Uninstall the plugin.
 *
 *  @package CPAI_Autocomplete_Address_WooCommerce
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$cpai_autoloader = __DIR__ . '/vendor/autoload.php';
if (file_exists($cpai_autoloader)) {
    require_once $cpai_autoloader;
}

/**
 * Release the license instance recorded for the given scope back to the
 * remote license server, so deleting the plugin frees the seat instead of
 * leaving it permanently consumed on codepros.ai's side.
 *
 * Best-effort: any remote failure (network error, already-released instance,
 * etc.) is ignored, since the local options are being wiped either way.
 *
 * @param  string $scope Settings::SCOPE_SITE or Settings::SCOPE_NETWORK.
 * @return void
 */
function cpai_autocomplete_address_woo_release_remote_license(string $scope)
{
    if (!class_exists(\CPAI\LicenseManager::class) || !class_exists(\CPAI\Settings::class)) {
        return;
    }

    $instance = trim((string) \CPAI\Settings::get_scoped('cpai_license_key_instance_id', $scope, ''));

    if ($instance === '') {
        return;
    }

    $license_key = \CPAI\LicenseManager::get_license_key($scope);

    \CPAI\LicenseManager::validate_remote(
        \CPAI\LicenseManager::DEACTIVATE_URL,
        [
            'license_key_instance_id' => $instance,
            'license_key'             => $license_key,
        ]
    );
}

/**
 * Per-site options written by the plugin (settings + license set + per-subsite
 * overrides on multisite).
 *
 * @return string[]
 */
function cpai_autocomplete_address_woo_site_options(): array
{
    return [
        'cpai_autocomplete_enable_for_billing',
        'cpai_autocomplete_enable_for_shipping',
        'cpai_autocomplete_api_key',
        'cpai_license_key',
        'cpai_license_status',
        'cpai_license_type',
        'cpai_license_expires_at',
        'cpai_license_last_checked',
        'cpai_license_error_message',
        'cpai_license_id',
        'cpai_license_key_instance_id',
        'cpai_enc_key',
        'cpai_gmaps_auth_failure',
        'cpai_review_state',
    ];
}

/**
 * Network-scoped options written by the plugin on multisite (network default
 * API key + network license set + shared encryption key).
 *
 * @return string[]
 */
function cpai_autocomplete_address_woo_network_options(): array
{
    return [
        'cpai_autocomplete_api_key',
        'cpai_license_key',
        'cpai_license_status',
        'cpai_license_type',
        'cpai_license_expires_at',
        'cpai_license_last_checked',
        'cpai_license_error_message',
        'cpai_license_id',
        'cpai_license_key_instance_id',
        'cpai_enc_key',
    ];
}

/**
 * Delete the plugin's options for the current site.
 *
 * @return void
 */
function cpai_autocomplete_address_woo_delete_site_options()
{
    cpai_autocomplete_address_woo_release_remote_license('site');

    foreach (cpai_autocomplete_address_woo_site_options() as $option) {
        delete_option($option);
    }
}

/**
 * Uninstall the plugin.
 *
 * On multisite this clears per-subsite overrides on every site as well as the
 * network-scoped defaults; on single-site it clears the one set of options.
 *
 * @return void
 */
function cpai_autocomplete_address_woo_uninstall()
{
    if (is_multisite()) {
        $site_ids = get_sites(['number' => 0, 'fields' => 'ids']);

        foreach ($site_ids as $site_id) {
            switch_to_blog($site_id);
            cpai_autocomplete_address_woo_delete_site_options();
            restore_current_blog();
        }

        cpai_autocomplete_address_woo_release_remote_license('network');

        foreach (cpai_autocomplete_address_woo_network_options() as $option) {
            delete_site_option($option);
        }

        return;
    }

    cpai_autocomplete_address_woo_delete_site_options();
}

cpai_autocomplete_address_woo_uninstall();
