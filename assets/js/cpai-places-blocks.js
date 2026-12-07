/**
 * Google Places Autocomplete — WooCommerce Blocks (Gutenberg) Checkout
 *
 * Handles the React-rendered checkout block.
 *
 * @since 1.1.3
 */
window.cpaiGoogleMapsInit = function () {
    'use strict';

    /* ------------------------------------------------------------------ */
    /*  Safety guards                                                       */
    /* ------------------------------------------------------------------ */

    if (typeof cpai_autocomplete_address === 'undefined') {
        return;
    }

    // Shared autocomplete logic (cpai-places-core.js).
    if (typeof window.CPAI_Places === 'undefined') {
        return;
    }

    // Make sure we really are on a blocks checkout page.
    // PHP should guarantee this, but double-check at runtime.
    var blockWrapper =
        document.querySelector('.wp-block-woocommerce-checkout') ||
        document.querySelector('.wc-block-checkout');

    if (!blockWrapper) {
        return;
    }

    /* ------------------------------------------------------------------ */
    /*  Config                                                              */
    /* ------------------------------------------------------------------ */

    var cfg           = cpai_autocomplete_address;
    var DEBOUNCE_MS   = 150;
    var debounceTimer = null;

    // Holds the live autocomplete controller for each type so we can update
    // country restrictions without destroying and re-creating it.
    var autocompleteInstances = {};

    /* ------------------------------------------------------------------ */
    /*  Helpers                                                             */
    /* ------------------------------------------------------------------ */
    function getFieldEl(type, field) {
        return (
            document.getElementById(type + '-' + field) ||
            document.getElementById(type + '_' + field)
        );
    }
    
    function setReactValue(el, value, noInput) {
        if (!el) return;
        try {
            var proto  = el.tagName === 'SELECT'
                ? window.HTMLSelectElement.prototype
                : window.HTMLInputElement.prototype;
            var setter = Object.getOwnPropertyDescriptor(proto, 'value');
            if (setter && setter.set) {
                setter.set.call(el, value);
            }
        } catch (e) {
            el.value = value; // Last-resort fallback
        }
        if (!noInput) {
            el.dispatchEvent(new Event('input',  { bubbles: true }));
        }
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }
    
    function updateViaStore(type, address) {
        try {
            if (!window.wp || !window.wp.data) return false;

            // WC Blocks stores customer data in wc/store/cart.
            // The action name changed across Blocks versions, so we try
            // each known variant.
            var store = window.wp.data.dispatch('wc/store/cart');
            if (!store) return false;

            var payload       = {};
            payload[type + '_address'] = address;

            if (typeof store.updateCustomerData === 'function') {
                store.updateCustomerData(payload);
                return true;
            }

            // Newer Blocks API (≥ WC Blocks 11.x)
            var setFn = type === 'billing'
                ? store.setBillingAddress
                : store.setShippingAddress;

            if (typeof setFn === 'function') {
                setFn(address);
                return true;
            }
        } catch (e) {
            // Store unavailable — will fall through to native events
        }
        return false;
    }

    /* ------------------------------------------------------------------ */
    /*  Autocomplete initialization                                         */
    /* ------------------------------------------------------------------ */

    function bindAutocomplete(inputEl, type, country) {
        if (!inputEl) return;

        country = country || cfg.specific_allowed_countries;

        // React re-renders (country change, MutationObserver-triggered
        // updates) can restore the block's default placeholder, so clear it
        // on every pass rather than only at first bind.
        inputEl.removeAttribute('placeholder');

        // Already bound — just update the country restriction.
        if (inputEl.dataset.cpaiInit === '1') {
            if (autocompleteInstances[type]) {
                autocompleteInstances[type].setCountries(country);
            }
            return;
        }

        inputEl.dataset.cpaiInit = '1';

        autocompleteInstances[type] = window.CPAI_Places.attach(inputEl, {
            countries: country,
            onSelect:  function (address) {
                fillFields(inputEl, type, address);
            },
        });
    }

    /**
     * Fill the checkout fields from a selected address
     * ({ address_1, city, state, postcode }, short names).
     */
    function fillFields(inputEl, type, address) {
        var city       = address.city;
        var state      = address.state;
        var postcode   = address.postcode;
        var addr1Value = address.address_1;

        // ---- Strategy 1: wp.data store --------------------------------
        var storeAddress = {};
        if (addr1Value) storeAddress.address_1 = addr1Value;
        if (city)       storeAddress.city      = city;
        if (postcode)   storeAddress.postcode  = postcode;
        if (state)      storeAddress.state     = state;

        updateViaStore(type, storeAddress);

        // ---- Strategy 2: native React events (fallback + always run) --
        setReactValue(inputEl, addr1Value, true);
        setReactValue(getFieldEl(type, 'city'),     city);
        setReactValue(getFieldEl(type, 'postcode'), postcode);
        setReactValue(getFieldEl(type, 'state'),    state);
    }

    /**
     * Attach a change listener to the country dropdown for a given type.
     * When the country changes, the autocomplete restriction updates immediately.
     * Marked with data-cpai-country-init to prevent double-binding.
     *
     * @param {string} type  'billing' or 'shipping'
     */
    function bindCountryChange(type) {
        var countryEl = getFieldEl(type, 'country');
        if (!countryEl) return;
        if (countryEl.dataset.cpaiCountryInit === '1') return;
        countryEl.dataset.cpaiCountryInit = '1';
       
        countryEl.addEventListener('change', function () {
            var newCountry = countryEl.value;
            var restriction = newCountry ? [newCountry] : cfg.specific_allowed_countries;
            if (autocompleteInstances[type]) {
                // Update restriction on the existing autocomplete controller.
                autocompleteInstances[type].setCountries(restriction);
            } else {
                // Autocomplete not yet bound — attempt to bind now with the new country.
                var addrEl = getFieldEl(type, 'address_1');
                if (addrEl) {
                    bindAutocomplete(addrEl, type, restriction);
                }
            }

           
       
        });
    }

    /**
     * Attempt to initialize autocomplete and country listeners on
     * billing and/or shipping fields. Safe to call multiple times —
     * elements already bound are skipped.
     */
    function tryInitAll() {
        if (cfg.enable_for_billing) {
            var billingAddr1 = getFieldEl('billing', 'address_1');
            if (billingAddr1) {
                var billingCountry = getFieldEl('billing', 'country');
                var country = billingCountry ? billingCountry.value : '';
                bindAutocomplete(billingAddr1, 'billing', country ? [country] : cfg.specific_allowed_countries);
            }
            bindCountryChange('billing');
        }

        if (cfg.enable_for_shipping) {
            var shippingAddr1 = getFieldEl('shipping', 'address_1');
            if (shippingAddr1) {
                var shippingCountry = getFieldEl('shipping', 'country');
                var country = shippingCountry ? shippingCountry.value : '';
                bindAutocomplete(shippingAddr1, 'shipping', country ? [country] : cfg.specific_allowed_countries);
            }
            bindCountryChange('shipping');
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Initial run + MutationObserver for async / toggled sections        */
    /* ------------------------------------------------------------------ */

    // Attempt immediately in case the form is already in the DOM.
    tryInitAll();

    // Debounced to avoid firing on every micro-update in a React render batch.
    var observer = new MutationObserver(function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(tryInitAll, DEBOUNCE_MS);
    });

    observer.observe(document.body, {
        childList: true,
        subtree:   true,
    });
};
