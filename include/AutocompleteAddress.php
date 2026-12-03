<?php

/**
 * Autocomplete Address functionality.
 *
 * @since   1.2
 * @package CPAI_Autocomplete_Address_WooCommerce
 */

namespace CPAI;

if (!defined('ABSPATH')) {
    exit;
}
/**
 * Class AutocompleteAddress
 *
 * Handles Google Places autocomplete integration for WooCommerce checkout.
 */
class AutocompleteAddress
{
    /**
     * Google API key.
     *
     * @var string
     */
    protected $google_api_key;

    /**
     * Constructor.
     */
    public function __construct()
    {
        add_action('init', [$this, 'init']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_filter('woocommerce_billing_fields', [$this, 'remove_billing_address_placeholder']);
        add_filter('woocommerce_shipping_fields', [$this, 'remove_shipping_address_placeholder']);
    }

    /**
     * Initialize plugin settings.
     *
     * @return void
     */
    public function init()
    {
        $this->google_api_key = Settings::get_api_key();
    }

    /**
     * Enqueue scripts and styles for checkout page.
     *
     * @return void
     */
    public function enqueue_scripts()
    {
        // sanitize API key field.
        $api_key = sanitize_text_field($this->google_api_key);

        // check if API key is empty.
        if (empty($api_key)) {
            return;
        }

        // Google has already rejected this key (reactive detection or the
        // daily health check) — don't enqueue a script that will just fail
        // again. Bail out entirely so checkout falls back to WooCommerce's
        // default address fields until the flag clears (key fixed, or a
        // passing health check).
        if (get_option(MapsHealth::FLAG_OPTION)) {
            return;
        }

        // Billing autocomplete is free; shipping autocomplete is premium and
        // only enabled when the shipping toggle is on AND a license is active.
        $enable_billing    = $this->is_billing_autocomplete_enabled();
        $shipping_allowed  = $this->is_shipping_autocomplete_enabled();

        // Nothing to load when billing is off and shipping is not allowed.
        if (!$enable_billing && !$shipping_allowed) {
            return;
        }

        if (is_checkout()) {
            // check if debug mode is enabled.
            $debug_mode = (defined('WP_DEBUG') && WP_DEBUG) ? true : false;

            // Hide the "House number and street name" placeholder via CSS
            // immediately (server-rendered, present from first paint) instead
            // of waiting for the Google Maps API + init script to load and
            // strip it in JS — that round trip is what causes the visible
            // flicker on page load. Covers both classic (underscore) and
            // Blocks checkout (hyphenated) field IDs.
            $placeholder_hide_css = '';
            if ($enable_billing) {
                $placeholder_hide_css .= '#billing_address_1::placeholder,#billing-address_1::placeholder{color:transparent;}';
            }
            if ($shipping_allowed) {
                $placeholder_hide_css .= '#shipping_address_1::placeholder,#shipping-address_1::placeholder{color:transparent;}';
            }
            if ($placeholder_hide_css) {
                wp_register_style('cpai-placeholder-fix', false, array(), CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION);
                wp_enqueue_style('cpai-placeholder-fix');
                wp_add_inline_style('cpai-placeholder-fix', $placeholder_hide_css);
            }

            // Suggestion dropdown for Places API (New), styled like Google's
            // legacy dropdown, with the required "Google Maps" attribution.
            wp_enqueue_style(
                'cpai-places',
                esc_url(CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_URL . '/assets/css/cpai-places.css'),
                array(),
                CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION
            );

            // Shared autocomplete logic (Places API (New) with automatic
            // fallback to the legacy widget), used by both checkout scripts.
            // It has no dependencies and only touches `google` from the Maps
            // callback, so it is loaded before the Maps API.
            wp_enqueue_script(
                'cpai-places-core',
                esc_url(CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_URL . '/assets/js/cpai-places-core.js'),
                array(),
                CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION,
                true
            );

            // Note: API key is exposed in frontend URL as required by Google Places API.
            // This is expected behavior and documented in Google's API documentation.
            // build Google Places API URL.
            $google_places_url = 'https://maps.googleapis.com/maps/api/js?key=' . \urlencode($api_key) . '&libraries=places&loading=async&callback=cpaiGoogleMapsInit';

            // enqueue Google Places API script. Depends on the core script
            // only to guarantee it is printed first.
            wp_enqueue_script(
                'cpai-google-places-api',
                esc_url_raw($google_places_url),
                array('cpai-places-core'),
                null,
                true
            );

            // Define window.gm_authFailure before the Maps API runs so key
            // authentication failures (expired/invalid key, billing disabled,
            // API not enabled) surface as an admin notice instead of a silent
            // console error.
            wp_add_inline_script('cpai-google-places-api', MapsHealth::get_inline_detector(), 'before');

            // Choose the init script based on checkout type:
            // - Block checkout (Gutenberg) uses React-controlled inputs and the
            //   wp.data cart store, requiring a dedicated script with MutationObserver
            //   and native React event dispatching.
            // - Classic checkout uses jQuery + direct DOM manipulation.
            if ($this->is_block_checkout()) {
                wp_enqueue_script(
                    'cpai-google-place-init',
                    esc_url(CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_URL . '/assets/js/cpai-places-blocks.js'),
                    array('cpai-places-core', 'cpai-google-places-api'), // No jQuery required for blocks
                    CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION,
                    true
                );
            } else {
                wp_enqueue_script(
                    'cpai-google-place-init',
                    esc_url(CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_URL . '/assets/js/cpai-places-init.js'),
                    array('jquery', 'cpai-places-core', 'cpai-google-places-api'),
                    CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION,
                    true
                );
            }

            $allowed_countries = array();

            /**
             * Check if WooCommerce is active before accessing its functions.
             */
            if (class_exists('WooCommerce')) {
                $allowed_countries = WC()->countries->get_allowed_countries();
            }
            // check if allowed countries is not an array.
            if (!is_array($allowed_countries)) {
                $allowed_countries = array();
            }

            $enable_for_billing  = ($enable_billing ? '1' : '');
            $enable_for_shipping = ($shipping_allowed ? '1' : '');

            // localize script — same data object for both classic and blocks scripts.
            wp_localize_script(
                'cpai-google-place-init',
                'cpai_autocomplete_address',
                array(
                    'enable_for_billing'         => $enable_for_billing,
                    'enable_for_shipping'        => $enable_for_shipping,
                    'specific_allowed_countries' => array_map('sanitize_text_field', $allowed_countries),
                    'debug_mode'                 => $debug_mode,
                    // Ties the remembered legacy-only mode (sessionStorage) to
                    // this key, so changing the key resets the detection.
                    'key_fingerprint'            => substr(md5($api_key), 0, 8),
                )
            );
        }
    }

    /**
     * Whether billing address autocomplete is active for the current request.
     *
     * @return bool
     */
    private function is_billing_autocomplete_enabled(): bool
    {
        if (empty(sanitize_text_field($this->google_api_key)) || get_option(MapsHealth::FLAG_OPTION)) {
            return false;
        }

        return get_option('cpai_autocomplete_enable_for_billing', 'no') === 'yes';
    }

    /**
     * Whether shipping address autocomplete is active for the current request.
     *
     * Shipping autocomplete is a premium feature and additionally requires an
     * active license.
     *
     * @return bool
     */
    private function is_shipping_autocomplete_enabled(): bool
    {
        if (empty(sanitize_text_field($this->google_api_key)) || get_option(MapsHealth::FLAG_OPTION)) {
            return false;
        }

        return get_option('cpai_autocomplete_enable_for_shipping', 'no') === 'yes' && LicenseManager::is_premium_active();
    }
    /**
     * Remove WooCommerce's default "House number and street name" placeholder
     * from the billing address_1 field when billing autocomplete is active,
     * since it's superseded by the Google Places search prompt.
     *
     * @param array $fields Billing address fields.
     * @return array
     */
    public function remove_billing_address_placeholder(array $fields): array
    {
        if ($this->is_billing_autocomplete_enabled() && isset($fields['billing_address_1'])) {
            $fields['billing_address_1']['placeholder'] = '';
        }

        return $fields;
    }

    /**
     * Remove WooCommerce's default "House number and street name" placeholder
     * from the shipping address_1 field when shipping autocomplete is active,
     * since it's superseded by the Google Places search prompt.
     *
     * @param array $fields Shipping address fields.
     * @return array
     */
    public function remove_shipping_address_placeholder(array $fields): array
    {
        if ($this->is_shipping_autocomplete_enabled() && isset($fields['shipping_address_1'])) {
            $fields['shipping_address_1']['placeholder'] = '';
        }

        return $fields;
    }

    /**
     * Detect whether the WooCommerce checkout page uses the Gutenberg block
     * (woocommerce/checkout) rather than the classic shortcode.
     *
     * Uses has_block() against the configured WooCommerce checkout page so the
     * correct JS strategy is loaded on the frontend.
     *
     * @return bool
     */
    private function is_block_checkout(): bool
    {
        $checkout_page_id = wc_get_page_id('checkout');

        if (!$checkout_page_id || $checkout_page_id === -1) {
            return false;
        }

        $post = get_post($checkout_page_id);

        if (!$post) {
            return false;
        }

        return has_block('woocommerce/checkout', $post);
    }
}
