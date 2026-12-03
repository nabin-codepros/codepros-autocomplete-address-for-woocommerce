<?php

/**
 * Plugin-specific config shared by reusable admin components.
 *
 * @since   1.2.4
 * @package CPAI_Autocomplete_Address_WooCommerce
 */

namespace CPAI;

if (!defined('ABSPATH')) {
    exit;
}

final class PluginConfig
{
    public static function get(): array
    {
        return [
            'slug'       => 'codepros-autocomplete-address-for-woocommerce',
            'prefix'     => 'cpai',
            'name'       => 'Address Autocomplete',
            'review_url' => 'https://wordpress.org/support/plugin/codepros-autocomplete-address-for-woocommerce/reviews/#new-post',
            'review'     => [
                'min_days'    => 7,
                'snooze_days' => 14,
                'capability'  => 'manage_woocommerce',
            ],
            'icon_url'   => CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_URL . '/assets/images/icon-128x128.png',
            'assets_url' => CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_URL . '/assets/',
            'version'    => CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION,
        ];
    }
}
