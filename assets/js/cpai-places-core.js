/**
 * Google Places autocomplete core — shared by the classic and Blocks checkout
 * scripts.
 *
 * Uses the Places API (New) Autocomplete Data API
 * (AutocompleteSuggestion.fetchAutocompleteSuggestions) on the store's own
 * address input, with our own suggestion dropdown. PlaceAutocompleteElement is
 * deliberately not used: it replaces the input, which breaks WooCommerce and
 * Blocks field handling.
 *
 * Backward compatibility: keys created before Places API (New) existed often
 * only have the legacy Places API enabled. If the first decisive Places API
 * (New) response on a page is a permission-type error, every attached input on
 * that page switches to the legacy google.maps.places.Autocomplete widget.
 * Network errors, server errors and bugs never trigger the switch.
 *
 * This file must not touch `google` at load time: it is loaded before the
 * Maps JavaScript API, and attach() is only called from the Maps callback.
 *
 * Public API (window.CPAI_Places):
 *   attach(input, { countries, onSelect }) → controller
 *     countries: country code string, array of codes, or { code: name } map.
 *     onSelect:  called with { address_1, city, state, postcode } (short names).
 *   controller.setCountries(countries)
 *   controller.destroy()
 *   getMode() → 'unknown' | 'new' | 'legacy'
 *
 * @since 1.2.4
 */
(function (window, document) {
    'use strict';

    var MIN_CHARS        = 3;
    var DEBOUNCE_MS      = 250;
    var MAX_REGION_CODES = 15; // Documented limit for includedRegionCodes.

    // Address-level types (Table B, allowed in includedPrimaryTypes for
    // Autocomplete (New)); replaces the legacy `types: ['address']`. Max 5.
    var PRIMARY_TYPES = ['street_address', 'premise', 'subpremise', 'route'];

    // Unchanged from the previous widget options, so legacy keys behave
    // exactly as before.
    var LEGACY_FIELDS = ['address_components', 'geometry', 'formatted_address'];

    // String codes (MapsRequestError) and numeric gRPC codes (RpcError):
    // 7 = PERMISSION_DENIED, 16 = UNAUTHENTICATED. Verified against a real
    // key without Places API (New): the Autocomplete Data API rejects with
    // { name: 'RpcError', code: 7, message: 'The caller does not have permission' }.
    // Other gRPC codes (e.g. 14 UNAVAILABLE, 13 INTERNAL) are not permission
    // errors and never trigger the fallback.
    var PERMISSION_CODES = ['PERMISSION_DENIED', 'UNAUTHENTICATED', 'REQUEST_DENIED', '7', '16'];

    // Google does not document the exact error for "Places API (New) not
    // enabled", so match the known wording broadly. Generic words like
    // "blocked" are left out on purpose: ad blockers produce
    // "ERR_BLOCKED_BY_CLIENT" network errors, which must not trigger fallback.
    var PERMISSION_TEXT = /PERMISSION_DENIED|REQUEST_DENIED|UNAUTHENTICATED|SERVICE_DISABLED|API_KEY_SERVICE_BLOCKED|API_KEY_HTTP_REFERRER_BLOCKED|API_KEY_INVALID|legacy API|does not have permission|has not been used|is disabled|not enabled|not authorized|not activated/i;

    // Remembers a legacy-only key for the rest of the browser session, so
    // later page loads skip the failed Places API (New) request. Stored as
    // 'legacy:<key fingerprint>', so changing the API key resets detection.
    var STORAGE_KEY = 'cpai_places_mode';

    // 'unknown' until the first decisive response, unless this browser
    // session already found the current key to be legacy-only (checked in
    // resolveStoredMode() on the first attach(), because the localized data
    // holding the key fingerprint is printed after this file).
    var mode         = 'unknown';
    var modeResolved = false;
    var controllers  = [];
    var libPromise  = null;
    var uid         = 0;

    /* ------------------------------------------------------------------ */
    /*  Helpers                                                             */
    /* ------------------------------------------------------------------ */

    // sessionStorage can be missing or throw (privacy modes, blocked storage);
    // the plugin works the same without it.
    function readStoredMode() {
        try {
            return window.sessionStorage.getItem(STORAGE_KEY);
        } catch (e) {
            return null;
        }
    }

    /**
     * Short fingerprint of the configured API key (from PHP), or '' if
     * missing. Without one, the mode is never stored or restored.
     */
    function keyFingerprint() {
        var cfg = window.cpai_autocomplete_address;
        return cfg && typeof cfg.key_fingerprint === 'string' ? cfg.key_fingerprint : '';
    }

    function storeLegacyMode() {
        var fingerprint = keyFingerprint();
        if (!fingerprint) {
            return;
        }
        try {
            window.sessionStorage.setItem(STORAGE_KEY, 'legacy:' + fingerprint);
        } catch (e) {
            // Ignore — the next page load just detects it again.
        }
    }

    /**
     * Start in legacy mode only if this browser session stored legacy mode
     * for exactly the current key.
     */
    function resolveStoredMode() {
        if (modeResolved) {
            return;
        }
        modeResolved = true;

        var fingerprint = keyFingerprint();
        if (mode === 'unknown' && fingerprint && readStoredMode() === 'legacy:' + fingerprint) {
            mode = 'legacy';
        }
    }

    function isDebug() {
        return !!(window.cpai_autocomplete_address && window.cpai_autocomplete_address.debug_mode);
    }

    function log(message, err) {
        if (!isDebug() || !window.console) {
            return;
        }
        if (err) {
            window.console.warn('[CPAI] ' + message, {
                name:     err.name,
                code:     err.code,
                endpoint: err.endpoint,
                message:  err.message,
                error:    err,
            });
        } else {
            window.console.warn('[CPAI] ' + message);
        }
    }

    function mapsNs() {
        return (window.google && window.google.maps) || {};
    }

    function placesLib() {
        if (!libPromise) {
            var maps = mapsNs();
            libPromise = typeof maps.importLibrary === 'function'
                ? maps.importLibrary('places')
                : Promise.resolve(maps.places || {});
        }
        return libPromise;
    }

    /**
     * Region codes for Places API (New): a single code, an array of codes, or
     * the keys of WooCommerce's { code: name } allowed-countries map.
     */
    function toRegionCodes(countries) {
        var codes = [];
        if (typeof countries === 'string') {
            codes = countries ? [countries] : [];
        } else if (Array.isArray(countries)) {
            codes = countries.slice();
        } else if (countries && typeof countries === 'object') {
            codes = Object.keys(countries);
        }
        return codes
            .filter(function (c) { return typeof c === 'string' && c.length === 2; })
            .map(function (c) { return c.toLowerCase(); });
    }

    /**
     * Legacy componentRestrictions — the exact expression the previous
     * widget code used, so legacy keys behave as before.
     */
    function legacyRestriction(countries) {
        return countries && countries.length > 0 ? { country: countries } : null;
    }

    /**
     * Same field mapping (short names) for both APIs.
     *
     * @param {Array}  components address components.
     * @param {string} shortKey   'shortText' (New) or 'short_name' (legacy).
     */
    function normalize(components, shortKey) {
        function get(type) {
            for (var i = 0; i < components.length; i++) {
                var types = components[i].types || [];
                if (types.indexOf(type) !== -1) {
                    return components[i][shortKey] || '';
                }
            }
            return '';
        }

        return {
            address_1: (get('street_number') + ' ' + get('route')).trim(),
            city:      get('locality') || get('administrative_area_level_2'),
            state:     get('administrative_area_level_1'),
            postcode:  get('postal_code'),
        };
    }

    function isPermissionError(err) {
        if (!err) {
            return false;
        }
        // Plain JS bugs and fetch() network failures.
        if (err instanceof TypeError || err instanceof ReferenceError || err instanceof SyntaxError) {
            return false;
        }

        var maps = mapsNs();
        if (maps.MapsServerError && err instanceof maps.MapsServerError) {
            return false; // 5xx.
        }

        var isRequestError = (maps.MapsRequestError && err instanceof maps.MapsRequestError) ||
            err.name === 'MapsRequestError' || err.name === 'RpcError';
        var code = String(err.code === undefined || err.code === null ? '' : err.code);

        if (isRequestError && PERMISSION_CODES.indexOf(code) !== -1) {
            return true;
        }
        // A MapsNetworkError that is not a request (4xx) error is a network
        // problem, not a rejected key.
        if (maps.MapsNetworkError && err instanceof maps.MapsNetworkError && !isRequestError) {
            return false;
        }

        return PERMISSION_TEXT.test(code + ' ' + String(err.message || ''));
    }

    function switchToLegacy(reason, err) {
        if (mode === 'legacy') {
            return;
        }
        mode = 'legacy';
        storeLegacyMode();
        log('Places API (New) is not available for this key (' + reason + '); falling back to the legacy Places Autocomplete widget.', err);
        controllers.slice().forEach(function (c) {
            c.toLegacy(true);
        });
    }

    function pruneDetached() {
        controllers.slice().forEach(function (c) {
            if (!document.body.contains(c.input)) {
                c.destroy();
            }
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Controller                                                          */
    /* ------------------------------------------------------------------ */

    function Controller(input, opts) {
        this.input     = input;
        this.onSelect  = opts.onSelect || function () {};
        this.countries = opts.countries;
        this.token     = null;
        this.timer     = null;
        this.seq       = 0;
        this.items     = [];
        this.active    = -1;
        this.open      = false;
        this.legacy    = null;
        this.destroyed = false;
        this.listId    = 'cpai-pac-' + (++uid);
        this.container = null;
        this.handlers  = null;
    }

    Controller.prototype.bindNew = function () {
        var self  = this;
        var input = this.input;

        this.container = document.createElement('div');
        this.container.className = 'cpai-pac-container';
        this.container.id = this.listId;
        this.container.setAttribute('role', 'listbox');
        // Keep focus in the input while clicking a suggestion.
        this.container.addEventListener('mousedown', function (e) {
            e.preventDefault();
        });
        document.body.appendChild(this.container);

        input.setAttribute('autocomplete', 'off');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', this.listId);
        input.setAttribute('aria-expanded', 'false');

        this.handlers = {
            input: function () {
                self.schedule();
            },
            keydown: function (e) {
                self.onKeydown(e);
            },
            blur: function () {
                self.close();
            },
            reposition: function () {
                if (self.open) {
                    self.position();
                }
            },
        };

        input.addEventListener('input', this.handlers.input);
        input.addEventListener('keydown', this.handlers.keydown);
        input.addEventListener('blur', this.handlers.blur);
        window.addEventListener('resize', this.handlers.reposition);
        window.addEventListener('scroll', this.handlers.reposition, true);
    };

    Controller.prototype.unbindNew = function () {
        clearTimeout(this.timer);
        this.seq++; // Drop any in-flight responses.

        if (this.handlers) {
            this.input.removeEventListener('input', this.handlers.input);
            this.input.removeEventListener('keydown', this.handlers.keydown);
            this.input.removeEventListener('blur', this.handlers.blur);
            window.removeEventListener('resize', this.handlers.reposition);
            window.removeEventListener('scroll', this.handlers.reposition, true);
            this.handlers = null;
        }
        if (this.container && this.container.parentNode) {
            this.container.parentNode.removeChild(this.container);
        }
        this.container = null;
        this.input.removeAttribute('aria-controls');
        this.input.removeAttribute('aria-expanded');
        this.input.removeAttribute('aria-activedescendant');
        this.input.removeAttribute('aria-autocomplete');
    };

    Controller.prototype.schedule = function () {
        var self = this;
        clearTimeout(this.timer);
        this.timer = setTimeout(function () {
            self.request();
        }, DEBOUNCE_MS);
    };

    Controller.prototype.request = function () {
        var self  = this;
        var value = (this.input.value || '').trim();

        if (value.length < MIN_CHARS) {
            this.seq++;
            this.close();
            return;
        }

        var seq = ++this.seq;

        placesLib().then(function (lib) {
            if (seq !== self.seq || self.destroyed || mode === 'legacy') {
                return;
            }
            if (!lib || !lib.AutocompleteSuggestion || !lib.AutocompleteSessionToken) {
                switchToLegacy('Autocomplete Data API unavailable');
                return;
            }

            // One token per typing session; a new one starts after fetchFields.
            if (!self.token) {
                self.token = new lib.AutocompleteSessionToken();
            }

            var request = {
                input:                value,
                sessionToken:         self.token,
                includedPrimaryTypes: PRIMARY_TYPES,
            };
            var codes = toRegionCodes(self.countries);
            if (codes.length > 0 && codes.length <= MAX_REGION_CODES) {
                request.includedRegionCodes = codes;
            }

            return lib.AutocompleteSuggestion.fetchAutocompleteSuggestions(request).then(
                function (result) {
                    if (mode === 'unknown') {
                        mode = 'new';
                    }
                    if (seq !== self.seq || self.destroyed || mode === 'legacy') {
                        return;
                    }
                    self.render((result && result.suggestions) || []);
                },
                function (err) {
                    if (mode === 'unknown' && isPermissionError(err)) {
                        switchToLegacy('permission error', err);
                        return;
                    }
                    log('Places API (New) autocomplete request failed.', err);
                    if (seq === self.seq) {
                        self.close();
                    }
                }
            );
        }).catch(function (err) {
            log('Could not load the Places library.', err);
        });
    };

    Controller.prototype.render = function (suggestions) {
        var self = this;

        this.items = suggestions.filter(function (s) {
            return s && s.placePrediction;
        });
        this.active = -1;

        if (!this.container) {
            return;
        }
        this.container.textContent = '';

        if (this.items.length === 0 || document.activeElement !== this.input) {
            this.close();
            return;
        }

        this.items.forEach(function (s, i) {
            var p    = s.placePrediction;
            var item = document.createElement('div');
            item.className = 'cpai-pac-item';
            item.id = self.listId + '-' + i;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', 'false');

            var icon = document.createElement('span');
            icon.className = 'cpai-pac-icon';
            icon.setAttribute('aria-hidden', 'true');
            item.appendChild(icon);

            var main = document.createElement('span');
            main.className = 'cpai-pac-item-query';
            appendHighlighted(main, p.mainText || p.text);
            item.appendChild(main);

            if (p.secondaryText && p.secondaryText.text) {
                var secondary = document.createElement('span');
                secondary.className = 'cpai-pac-secondary';
                secondary.textContent = p.secondaryText.text;
                item.appendChild(secondary);
            }

            item.addEventListener('mouseenter', function () {
                self.setActive(i);
            });
            item.addEventListener('click', function () {
                self.select(i);
            });

            self.container.appendChild(item);
        });

        var attribution = document.createElement('div');
        attribution.className = 'cpai-pac-attribution';
        attribution.setAttribute('translate', 'no');
        attribution.setAttribute('aria-hidden', 'true');
        attribution.textContent = 'Google Maps';
        this.container.appendChild(attribution);

        this.show();
    };

    Controller.prototype.position = function () {
        var rect = this.input.getBoundingClientRect();
        var doc  = document.documentElement;
        this.container.style.top   = (rect.bottom + (window.pageYOffset || doc.scrollTop)) + 'px';
        this.container.style.left  = (rect.left + (window.pageXOffset || doc.scrollLeft)) + 'px';
        this.container.style.width = rect.width + 'px';
    };

    Controller.prototype.show = function () {
        this.position();
        this.container.classList.add('is-open');
        this.open = true;
        this.input.setAttribute('aria-expanded', 'true');
    };

    Controller.prototype.close = function () {
        this.open   = false;
        this.active = -1;
        if (this.container) {
            this.container.classList.remove('is-open');
        }
        if (this.handlers) {
            this.input.setAttribute('aria-expanded', 'false');
            this.input.removeAttribute('aria-activedescendant');
        }
    };

    Controller.prototype.setActive = function (index) {
        var nodes = this.container ? this.container.querySelectorAll('.cpai-pac-item') : [];
        for (var i = 0; i < nodes.length; i++) {
            var on = i === index;
            nodes[i].classList.toggle('is-active', on);
            nodes[i].setAttribute('aria-selected', on ? 'true' : 'false');
        }
        this.active = index;
        if (index >= 0 && nodes[index]) {
            this.input.setAttribute('aria-activedescendant', nodes[index].id);
        } else {
            this.input.removeAttribute('aria-activedescendant');
        }
    };

    Controller.prototype.onKeydown = function (e) {
        if (!this.open || this.items.length === 0) {
            return;
        }

        var key = e.key;
        if (key === 'ArrowDown' || key === 'Down') {
            e.preventDefault();
            this.setActive((this.active + 1) % this.items.length);
        } else if (key === 'ArrowUp' || key === 'Up') {
            e.preventDefault();
            this.setActive(this.active <= 0 ? this.items.length - 1 : this.active - 1);
        } else if (key === 'Enter') {
            if (this.active >= 0) {
                // Don't submit the checkout form when picking a suggestion.
                e.preventDefault();
                this.select(this.active);
            }
        } else if (key === 'Escape' || key === 'Esc') {
            e.preventDefault();
            this.close();
        } else if (key === 'Tab') {
            this.close();
        }
    };

    Controller.prototype.select = function (index) {
        var self       = this;
        var suggestion = this.items[index];
        this.close();

        if (!suggestion || !suggestion.placePrediction) {
            return;
        }

        var place = suggestion.placePrediction.toPlace();

        // fetchFields() ends the session; the next keystroke starts a new one.
        var done = place.fetchFields({ fields: ['addressComponents'] });
        this.token = null;

        done.then(function (result) {
            var p          = (result && result.place) || place;
            var components = p.addressComponents || [];
            if (!self.destroyed && components.length > 0) {
                self.onSelect(normalize(components, 'shortText'));
            }
        }, function (err) {
            log('Place details (fetchFields) request failed.', err);
        });
    };

    /**
     * Switch this input to the legacy widget.
     *
     * @param {boolean} replay When switching mid-typing, re-send an `input`
     *                         event on the focused input so the legacy widget
     *                         shows suggestions for the text already typed,
     *                         without waiting for another keystroke.
     */
    Controller.prototype.toLegacy = function (replay) {
        if (this.destroyed || this.legacy) {
            return;
        }

        var maps = mapsNs();
        this.close();
        this.unbindNew();
        this.token = null;

        if (!maps.places || typeof maps.places.Autocomplete !== 'function') {
            log('Legacy Places Autocomplete is not available.');
            return;
        }

        var options = {
            fields: LEGACY_FIELDS,
            types:  ['address'],
        };
        var restriction = legacyRestriction(this.countries);
        if (restriction) {
            options.componentRestrictions = restriction;
        }

        var self      = this;
        var pacBefore = document.querySelectorAll('.pac-container').length;
        var ac        = new maps.places.Autocomplete(this.input, options);
        this.legacy = ac;

        ac.addListener('place_changed', function () {
            var place = ac.getPlace();
            if (!place || !place.address_components) {
                return;
            }
            self.onSelect(normalize(place.address_components, 'short_name'));
        });

        if (replay) {
            this.replayInput(pacBefore);
        }
    };

    /**
     * Re-send an `input` event so a freshly attached legacy widget requests
     * suggestions for the current value.
     *
     * The widget binds its input listeners asynchronously after
     * `new Autocomplete()` (verified in Chromium: an event sent on the next
     * tick is ignored). It appends its own `.pac-container` to <body> once it
     * is set up, so wait for that before sending the event, up to 3 seconds.
     *
     * Only `input` is dispatched, never `keydown`: WooCommerce's classic
     * checkout queues an update_checkout AJAX call on keydown in address
     * fields. On React (Blocks) inputs the value is unchanged, so React's
     * onChange does not fire.
     *
     * @param {number} pacBefore Number of .pac-container elements before this
     *                           widget was created.
     */
    Controller.prototype.replayInput = function (pacBefore) {
        var input    = this.input;
        var self     = this;
        var waited   = 0;
        var STEP_MS  = 50;
        var LIMIT_MS = 3000;

        if (document.activeElement !== input || (input.value || '').trim() === '') {
            return;
        }

        (function check() {
            if (self.destroyed || document.activeElement !== input) {
                return;
            }
            var ready = document.querySelectorAll('.pac-container').length > pacBefore;
            if (ready || waited >= LIMIT_MS) {
                input.dispatchEvent(new Event('input', { bubbles: true }));
                return;
            }
            waited += STEP_MS;
            setTimeout(check, STEP_MS);
        })();
    };

    Controller.prototype.setCountries = function (countries) {
        // The Blocks script calls this on every DOM mutation (including the
        // ones this dropdown causes), so do nothing unless the value changed.
        var changed = JSON.stringify(countries) !== JSON.stringify(this.countries);
        this.countries = countries;

        if (this.legacy) {
            // Same call the previous widget code made on every pass.
            this.legacy.setComponentRestrictions(legacyRestriction(countries));
            return;
        }
        if (changed) {
            // Suggestions for the old country are no longer valid.
            this.seq++;
            this.close();
        }
    };

    Controller.prototype.destroy = function () {
        if (this.destroyed) {
            return;
        }
        this.destroyed = true;
        this.unbindNew();

        var maps = mapsNs();
        if (this.legacy && maps.event && typeof maps.event.clearInstanceListeners === 'function') {
            maps.event.clearInstanceListeners(this.legacy);
        }
        this.legacy = null;

        var i = controllers.indexOf(this);
        if (i !== -1) {
            controllers.splice(i, 1);
        }
        if (this.input.__cpaiPlaces === this) {
            delete this.input.__cpaiPlaces;
        }
    };

    function appendHighlighted(el, formattable) {
        var text    = (formattable && formattable.text) || '';
        var matches = (formattable && formattable.matches) || [];
        var pos     = 0;

        matches.forEach(function (m) {
            var start = Math.max(m.startOffset || 0, pos);
            var end   = Math.min(m.endOffset || 0, text.length);
            if (end <= start) {
                return;
            }
            if (start > pos) {
                el.appendChild(document.createTextNode(text.slice(pos, start)));
            }
            var b = document.createElement('span');
            b.className = 'cpai-pac-matched';
            b.textContent = text.slice(start, end);
            el.appendChild(b);
            pos = end;
        });

        if (pos < text.length) {
            el.appendChild(document.createTextNode(text.slice(pos)));
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Public API                                                          */
    /* ------------------------------------------------------------------ */

    function attach(input, opts) {
        if (!input) {
            return null;
        }
        opts = opts || {};

        resolveStoredMode();
        pruneDetached();

        // Already attached to this element — just update the country.
        if (input.__cpaiPlaces && !input.__cpaiPlaces.destroyed) {
            input.__cpaiPlaces.onSelect = opts.onSelect || input.__cpaiPlaces.onSelect;
            input.__cpaiPlaces.setCountries(opts.countries);
            return input.__cpaiPlaces;
        }

        var controller = new Controller(input, opts);
        input.__cpaiPlaces = controller;
        controllers.push(controller);

        if (mode === 'legacy') {
            controller.toLegacy();
        } else {
            controller.bindNew();
        }

        return controller;
    }

    window.CPAI_Places = {
        attach:  attach,
        getMode: function () {
            return mode;
        },
    };
})(window, document);
