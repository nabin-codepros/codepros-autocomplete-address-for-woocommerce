<?php

/**
 * Installer for Autocomplete Address for WooCommerce
 *
 * @since   1.2
 * @package CPAI_Autocomplete_Address_WooCommerce
 */

namespace CPAI;

use CPAI\LicenseManager;
use CPAI\MapsHealth;

if (!defined('ABSPATH')) {
    exit;
}
/**
 * Class Installer
 *
 * Handles plugin activation and deactivation.
 */
class Installer
{
    /**
     * Run on plugin activation.
     *
     * Works for both per-site and network activation (the plugin header does not
     * force Network: true). On network activation this hook fires once on the
     * main site; the daily-check scheduling below applies the multisite rules
     * itself, so exactly one network license check is scheduled.
     *
     * @param  bool $network_wide Whether the plugin is being network-activated.
     * @return void
     */
    public static function activate(bool $network_wide = false): void
    {
        if (!class_exists('WooCommerce')) {
            deactivate_plugins(plugin_basename(CPAI_AUTOCOMPLETE_ADDRESS_WOO_MAIN_FILE));
            wp_die(
                esc_html__('Address Autocomplete for WooCommerce requires WooCommerce to be installed and active.', 'codepros-autocomplete-address-for-woocommerce'),
                esc_html__('Plugin Activation Error', 'codepros-autocomplete-address-for-woocommerce'),
                array('back_link' => true)
            );
        }

        if (function_exists('WC') && WC()->version) {
            if (version_compare(WC()->version, '5.0', '<')) {
                deactivate_plugins(plugin_basename(CPAI_AUTOCOMPLETE_ADDRESS_WOO_MAIN_FILE));
                wp_die(
                    esc_html__('Address Autocomplete for WooCommerce requires WooCommerce version 5.0 or higher.', 'codepros-autocomplete-address-for-woocommerce'),
                    esc_html__('Plugin Activation Error', 'codepros-autocomplete-address-for-woocommerce'),
                    array('back_link' => true)
                );
            }
        }

        // Default the license status to "none" (unlicensed) on first activation.
        // Shipping autocomplete stays premium-gated until a license is activated;
        // billing autocomplete is free and works without one. On multisite a
        // subsite without its own status falls back to the network store (which
        // also defaults to "none"), so no per-subsite seeding is required.
        if (get_option('cpai_license_status') === false) {
            update_option('cpai_license_status', LicenseManager::STATUS_NONE, false);
        }

        // Schedule the daily license check. schedule_daily_check() encodes the
        // multisite rules: single-site always schedules; on multisite only the
        // main site (network license) or a subsite with its own override does.
        LicenseManager::schedule_daily_check();

        // Schedule the daily Google API health check (see MapsHealth).
        MapsHealth::schedule_weekly_check();
    }

    /**
     * Run on plugin deactivation.
     *
     * @return void
     */
    public static function deactivate(): void
    {
        LicenseManager::unschedule_daily_check();
        MapsHealth::unschedule_weekly_check();
    }
}
