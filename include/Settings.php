<?php

/**
 * Settings resolver for Autocomplete Address for WooCommerce.
 *
 * Central place for reading and writing plugin options with multisite-hybrid
 * resolution: a subsite value takes precedence, falling back to a network
 * default. Off multisite, every method collapses to the single-site option API.
 *
 * @since   1.2
 * @package CPAI_Autocomplete_Address_WooCommerce
 */

namespace CPAI;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Settings
 *
 * Hybrid (subsite -> network) and scope-based read/write helpers.
 */
class Settings
{
    const SCOPE_SITE    = 'site';
    const SCOPE_NETWORK = 'network';

    /**
     * Hybrid read of the Google API key.
     *
     * @return string
     */
    public static function get_api_key(): string
    {
        return (string) self::get_hybrid('cpai_autocomplete_api_key', '');
    }

    /**
     * Hybrid read: subsite value first, else the network default, else $default.
     *
     * A subsite value is considered "empty" (and therefore falls through to the
     * network default) when it is '' or false. Off multisite this is a plain
     * get_option().
     *
     * @param string $key     Option name.
     * @param mixed  $default Value returned when neither store has a value.
     * @return mixed
     */
    public static function get_hybrid(string $key, $default = '')
    {
        if (!is_multisite()) {
            return get_option($key, $default);
        }

        $site_value = get_option($key, '');

        if ($site_value !== '' && $site_value !== false) {
            return $site_value;
        }

        $network_value = get_site_option($key, '');

        if ($network_value !== '' && $network_value !== false) {
            return $network_value;
        }

        return $default;
    }

    /**
     * Scope-based read from exactly one store.
     *
     * @param string $key     Option name.
     * @param string $scope   Settings::SCOPE_SITE or Settings::SCOPE_NETWORK.
     * @param mixed  $default Default value.
     * @return mixed
     */
    public static function get_scoped(string $key, string $scope, $default = '')
    {
        if (self::is_network_scope($scope)) {
            return get_site_option($key, $default);
        }

        return get_option($key, $default);
    }

    /**
     * Scope-based write to exactly one store.
     *
     * Site-scoped options are stored non-autoloaded.
     *
     * @param string $key   Option name.
     * @param mixed  $value Value to store.
     * @param string $scope Settings::SCOPE_SITE or Settings::SCOPE_NETWORK.
     * @return bool
     */
    public static function update_scoped(string $key, $value, string $scope): bool
    {
        if (self::is_network_scope($scope)) {
            return update_site_option($key, $value);
        }

        return update_option($key, $value, false);
    }

    /**
     * Scope-based delete from exactly one store.
     *
     * @param string $key   Option name.
     * @param string $scope Settings::SCOPE_SITE or Settings::SCOPE_NETWORK.
     * @return bool
     */
    public static function delete_scoped(string $key, string $scope): bool
    {
        if (self::is_network_scope($scope)) {
            return delete_site_option($key);
        }

        return delete_option($key);
    }

    /**
     * Whether the given scope resolves to the network store.
     *
     * Network scope degrades to the site store when not running multisite.
     *
     * @param string $scope Requested scope.
     * @return bool
     */
    private static function is_network_scope(string $scope): bool
    {
        return $scope === self::SCOPE_NETWORK && is_multisite();
    }
}
