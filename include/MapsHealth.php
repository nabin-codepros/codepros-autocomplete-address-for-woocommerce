<?php

/**
 * Google Maps health monitoring.
 *
 * Detects Google Maps JavaScript API authentication failures (invalid key,
 * expired key, billing disabled, API not enabled, referer not allowed) that
 * Google reports on the frontend via the global `gm_authFailure` callback, and
 * surfaces them as a clear admin notice instead of a silent console error.
 *
 * @since   1.2
 * @package CPAI_Autocomplete_Address_WooCommerce
 */

namespace CPAI;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class MapsHealth
 *
 * Bridges a frontend Google Maps auth failure to a backend admin notice.
 */
class MapsHealth
{
    /**
     * Option flag that stores the timestamp of the last detected auth failure.
     */
    const FLAG_OPTION = 'cpai_gmaps_auth_failure';

    /**
     * Nonce action shared by the frontend beacon and the admin dismiss action.
     */
    const NONCE_ACTION = 'cpai_maps_health';

    /**
     * Minimum seconds between report-triggered verification calls.
     *
     * The report endpoint is reachable unauthenticated (checkout customers are
     * usually logged out), so a beacon is never trusted on its own to raise
     * the failure flag — it only triggers a genuine check_key() check (see
     * handle_report()). This throttle bounds how often an anonymous visitor
     * can cause that outbound call, independent of its outcome. The notice is
     * cosmetic, so a flag that is stale by up to this window is perfectly fine.
     */
    const THROTTLE_SECONDS = HOUR_IN_SECONDS;

    /**
     * Transient gating how often a frontend report may trigger a verification
     * call, regardless of how many beacons arrive in that window.
     */
    const REPORT_THROTTLE_TRANSIENT = 'cpai_gmaps_report_throttle';

    /**
     * Action Scheduler hook/group for the proactive daily health check.
     */
    const ACTION_HOOK  = 'cpai_daily_maps_health_check';
    const ACTION_GROUP = 'cpai';

    /**
     * Places API (New) endpoint, tested first.
     *
     * New Google Cloud projects can only enable Places API (New), so this is
     * what most new keys work with. Field masks are optional for this
     * endpoint, so none is sent.
     */
    const PLACES_NEW_URL = 'https://places.googleapis.com/v1/places:autocomplete';

    /**
     * Legacy Places API endpoint, tested only when Places API (New) did not
     * pass. Older keys often only have the legacy API enabled, and checkout
     * falls back to the legacy widget for them, so they still count as
     * working.
     *
     * This is a genuine REST call, so an invalid/expired/deleted-project key,
     * disabled billing, or a referer restriction all come back synchronously
     * as REQUEST_DENIED with a usable error_message.
     *
     * Known gap (both endpoints): this only proves the key works for the
     * Places API bucket.
     * The checkout widget's `maps/api/js?libraries=places` script additionally
     * requires the key's API restrictions (if any) to allow "Maps JavaScript
     * API" — a separate entry in Google Cloud Console. That check cannot be
     * replicated here: the JS loader URL returns the same ~1.3MB bootstrap
     * bundle over HTTP regardless of key validity (verified by hand — even a
     * garbage key gets a 200 with the full bundle); Google only evaluates
     * that specific restriction inside the browser's JS engine once the
     * bundle runs, which is where ApiTargetBlockedMapError actually surfaces.
     * So a passing result here can still be followed by that error at
     * checkout — see the reminder appended in handle_verify_key().
     */
    const PLACES_LEGACY_URL = 'https://maps.googleapis.com/maps/api/place/autocomplete/json';

    /**
     * Outcomes of a single endpoint check, and of the combined key check.
     *
     * RESULT_INCONCLUSIVE covers network errors, 5xx responses and anything
     * that is not a clear verdict on the key; it never changes the flag.
     */
    const RESULT_PASS         = 'pass';
    const RESULT_REJECT       = 'reject';
    const RESULT_INCONCLUSIVE = 'inconclusive';

    /**
     * Constructor.
     */
    public function __construct()
    {
        // Frontend beacon — checkout customers are usually logged out, so both
        // the priv and nopriv variants are registered.
        add_action('wp_ajax_cpai_report_maps_auth_failure',        [$this, 'handle_report']);
        add_action('wp_ajax_nopriv_cpai_report_maps_auth_failure', [$this, 'handle_report']);

        // Admin acknowledgement of the notice.
        add_action('wp_ajax_cpai_dismiss_maps_notice', [$this, 'handle_dismiss']);

        // Admin "Verify" button next to the API key field on the settings tab.
        add_action('wp_ajax_cpai_verify_api_key', [$this, 'handle_verify_key']);

        // Render the notice in wp-admin.
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_notices', [$this, 'render_notice']);

        // A new/changed API key invalidates the previous failure — re-detect
        // from scratch on the next checkout load.
        add_action('add_option_cpai_autocomplete_api_key',    [$this, 'clear_flag']);
        add_action('update_option_cpai_autocomplete_api_key', [$this, 'clear_flag']);

        // The network default is a separate WordPress store (site options,
        // not per-site options — see Settings::update_scoped()) with its own
        // hook family, so it needs its own listener: fixing it wouldn't
        // otherwise clear the flag on any subsite that inherits it.
        add_action('add_site_option_cpai_autocomplete_api_key',    [$this, 'clear_flags_using_network_default']);
        add_action('update_site_option_cpai_autocomplete_api_key', [$this, 'clear_flags_using_network_default']);
    }

    /**
     * Build the inline JS that defines `window.gm_authFailure`.
     *
     * Google invokes this global when key authentication fails. It must be
     * defined before the Maps API script runs, so this is enqueued "before"
     * the API handle. The beacon is fire-and-forget — the customer's checkout
     * experience is never blocked on it.
     *
     * @return string
     */
    public static function get_inline_detector(): string
    {
        $ajax_url = wp_json_encode(admin_url('admin-ajax.php'));
        $nonce    = wp_json_encode(wp_create_nonce(self::NONCE_ACTION));

        return <<<JS
window.gm_authFailure = function () {
    try {
        var data = new FormData();
        data.append('action', 'cpai_report_maps_auth_failure');
        data.append('nonce', {$nonce});
        if (navigator.sendBeacon) {
            navigator.sendBeacon({$ajax_url}, data);
        } else {
            fetch({$ajax_url}, { method: 'POST', body: data, credentials: 'same-origin', keepalive: true });
        }
    } catch (e) {}
};
JS;
    }

    /**
     * Handle a Google Maps auth failure reported from the frontend.
     *
     * The nonce here only proves the caller loaded the checkout page — it is
     * shipped in plain text to every anonymous visitor by design (checkout
     * customers are usually logged out), so it is not a real authorization
     * boundary. A report is therefore never trusted on its own to raise the
     * failure flag (which would let anyone disable checkout autocomplete
     * site-wide with a single forged request); it only triggers a genuine
     * check_key() verification of the actual configured key, and the flag
     * follows that server-side verdict instead of the client's claim.
     *
     * @return void
     */
    public function handle_report(): void
    {
        // Soft nonce check — a stale/missing nonce just means we skip
        // verifying rather than killing the request, since this is a
        // fire-and-forget beacon.
        if (!check_ajax_referer(self::NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(null, 400);
        }

        $api_key = Settings::get_api_key();

        // Only meaningful when a key is actually configured; ignore noise otherwise.
        if ($api_key === '') {
            wp_send_json_success();
        }

        // Throttle: cap actual verification calls to one per window regardless
        // of how many beacons arrive. Tracked independently of the failure
        // flag itself, so a flag cleared by a passing check doesn't reset the
        // throttle and reopen the endpoint immediately.
        if (get_transient(self::REPORT_THROTTLE_TRANSIENT)) {
            wp_send_json_success();
        }
        set_transient(self::REPORT_THROTTLE_TRANSIENT, 1, self::THROTTLE_SECONDS);

        self::verify_and_apply($api_key);
        wp_send_json_success();
    }

    /**
     * Clear the failure flag when an admin dismisses the notice.
     *
     * @return void
     */
    public function handle_dismiss(): void
    {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'codepros-autocomplete-address-for-woocommerce')]);
        }

        $this->clear_flag();
        wp_send_json_success();
    }

    /**
     * Delete the failure flag.
     *
     * @return void
     */
    public function clear_flag(): void
    {
        delete_option(self::FLAG_OPTION);
    }

    /**
     * Clear the auth-failure flag on every subsite currently inheriting the
     * network-default API key (no local override), when that default changes.
     *
     * The network default lives in a separate WordPress store from the
     * per-site option clear_flag() listens to (see Settings::update_scoped(),
     * which calls update_site_option() for network scope). Without this,
     * fixing the network default would leave every subsite that inherits it
     * flagged — and, per the bail-out in
     * AutocompleteAddress::enqueue_scripts(), checkout autocomplete fully
     * disabled — until each subsite's own next daily check, up to 24 hours
     * later.
     *
     * @return void
     */
    public function clear_flags_using_network_default(): void
    {
        if (!is_multisite()) {
            return;
        }

        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site_id) {
            // A site with its own override is unaffected by the network
            // default changing. get_blog_option()/delete_blog_option() read
            // and write a specific site's options table directly, without a
            // full switch_to_blog(), so this stays cheap across many sites.
            if (get_blog_option($site_id, 'cpai_autocomplete_api_key', '') !== '') {
                continue;
            }

            delete_blog_option($site_id, self::FLAG_OPTION);
        }
    }

    /**
     * Enqueue the notice's stylesheet and dismiss script when it will render.
     *
     * The notice hooks admin_notices on every screen, so the assets load under
     * the same conditions to avoid emitting them where the notice is absent.
     *
     * @return void
     */
    public function enqueue_assets(): void
    {
        if (!current_user_can('manage_woocommerce') || !get_option(self::FLAG_OPTION)) {
            return;
        }

        wp_enqueue_style(
            'cpai-admin',
            esc_url(CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_URL . '/assets/css/cpai-admin.css'),
            [],
            CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION
        );

        wp_enqueue_script(
            'cpai-maps-health',
            esc_url(CPAI_AUTOCOMPLETE_ADDRESS_WOO_PLUGIN_URL . '/assets/js/cpai-maps-health.js'),
            ['jquery'],
            CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION,
            true
        );

        wp_localize_script('cpai-maps-health', 'cpaiMapsHealth', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce(self::NONCE_ACTION),
        ]);
    }

    /**
     * Render the admin notice when a Maps auth failure has been recorded.
     *
     * @return void
     */
    public function render_notice(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        if (!get_option(self::FLAG_OPTION)) {
            return;
        }

        $settings_url = admin_url('admin.php?page=wc-settings&tab=cpai_autocomplete');
        $docs_url     = 'https://developers.google.com/maps/documentation/javascript/error-messages#expired-key-map-error';
        ?>
        <div class="notice notice-error is-dismissible" id="cpai-maps-auth-notice">
            <p>
                <strong><?php esc_html_e('Address Autocomplete for WooCommerce', 'codepros-autocomplete-address-for-woocommerce'); ?></strong>
                &mdash;
                <?php esc_html_e('Google rejected your Maps API key on the checkout page, so address autocomplete is not working for customers.', 'codepros-autocomplete-address-for-woocommerce'); ?>
            </p>
            <p>
                <?php esc_html_e('This is usually caused by one of the following on your Google Cloud project:', 'codepros-autocomplete-address-for-woocommerce'); ?>
            </p>
            <ul class="cpai-maps-notice-list">
                <li><?php esc_html_e('Billing is disabled, or the linked billing account is no longer valid.', 'codepros-autocomplete-address-for-woocommerce'); ?></li>
                <li><?php esc_html_e('The Maps JavaScript API and/or Places API (New) is not enabled for the project.', 'codepros-autocomplete-address-for-woocommerce'); ?></li>
                <li><?php esc_html_e('The key\'s "API restrictions" list does not include "Maps JavaScript API" — this is separate from Places API (New) and must be added on its own (causes an ApiTargetBlockedMapError).', 'codepros-autocomplete-address-for-woocommerce'); ?></li>
                <li><?php esc_html_e('The API key is invalid, was regenerated, or has usage restrictions blocking this site.', 'codepros-autocomplete-address-for-woocommerce'); ?></li>
            </ul>
            <p>
                <a href="<?php echo esc_url($settings_url); ?>" class="button button-primary">
                    <?php esc_html_e('Review API key settings', 'codepros-autocomplete-address-for-woocommerce'); ?>
                </a>
                <a href="<?php echo esc_url($docs_url); ?>" target="_blank" rel="noopener noreferrer" class="cpai-maps-notice-docs">
                    <?php esc_html_e('Google troubleshooting guide', 'codepros-autocomplete-address-for-woocommerce'); ?>
                </a>
            </p>
        </div>
        <?php
        // The dismiss handler lives in cpai-maps-health.js, enqueued by
        // enqueue_assets() under the same conditions this notice renders.
    }

    /**
     * Schedule the daily Google API health check via Action Scheduler.
     *
     * Unlike the license check, this needs no multisite scope gating: the
     * API key is a per-site hybrid read (Settings::get_api_key()), not a
     * network entitlement, so every site schedules and checks its own
     * effective key independently.
     *
     * @return void
     */
    public static function schedule_weekly_check(): void
    {
        if (!function_exists('as_has_scheduled_action')) {
            return;
        }

        if (!as_has_scheduled_action(self::ACTION_HOOK, [], self::ACTION_GROUP)) {
            as_schedule_recurring_action(time(),WEEK_IN_SECONDS, self::ACTION_HOOK, [], self::ACTION_GROUP);
        }
    }

    /**
     * Unschedule the weekly Google API health check.
     * Called on plugin deactivation.
     *
     * @return void
     */
    public static function unschedule_weekly_check(): void
    {
        if (!function_exists('as_unschedule_all_actions')) {
            return;
        }

        as_unschedule_all_actions(self::ACTION_HOOK, [], self::ACTION_GROUP);
    }

    /**
     * Test the key against Places API (New), then — only if that did not
     * pass — against the legacy Places API.
     *
     * Both requests send the same Referer a checkout page would send, so a
     * key restricted to this site's HTTP referrer (a common,
     * Google-recommended restriction) is not mistaken for a broken one.
     *
     * The key passes if either API accepts it. It is only rejected when both
     * genuinely reject it; any other combination is inconclusive.
     *
     * Shared by the weekly background check, the reactive frontend report and
     * the admin "Verify" button so all three judge a key the same way.
     *
     * @param  string $api_key Key to test.
     * @return array{result: string, api: string, message: string, permission: bool}
     *         `api` is 'new' or 'legacy' when the key passes, '' otherwise.
     *         `message` is Google's error message on reject, if any.
     *         `permission` is true on reject when the Places API (New) error
     *         was a permission error (HTTP 403 or "does not have permission").
     */
    private static function check_key(string $api_key): array
    {
        $new = self::check_places_new($api_key);

        if ($new['result'] === self::RESULT_PASS) {
            return ['result' => self::RESULT_PASS, 'api' => 'new', 'message' => '', 'permission' => false];
        }

        $legacy = self::check_places_legacy($api_key);

        if ($legacy['result'] === self::RESULT_PASS) {
            return ['result' => self::RESULT_PASS, 'api' => 'legacy', 'message' => '', 'permission' => false];
        }

        if ($new['result'] === self::RESULT_REJECT && $legacy['result'] === self::RESULT_REJECT) {
            return [
                'result'     => self::RESULT_REJECT,
                'api'        => '',
                'message'    => $new['message'] !== '' ? $new['message'] : $legacy['message'],
                'permission' => $new['code'] === 403 || stripos($new['message'], 'does not have permission') !== false,
            ];
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf(
                'CPAI Maps Health Check inconclusive. Places API (New): %s (%s). Legacy Places API: %s (%s).',
                $new['result'],
                $new['message'],
                $legacy['result'],
                $legacy['message']
            ));
        }

        return ['result' => self::RESULT_INCONCLUSIVE, 'api' => '', 'message' => '', 'permission' => false];
    }

    /**
     * Places API (New): POST places:autocomplete.
     *
     * - 200                        → pass.
     * - 401 / 403                  → reject (key invalid, API not enabled,
     *                                key blocked for this API or referrer,
     *                                billing disabled).
     * - 400 that names the API key → reject (e.g. reason API_KEY_INVALID).
     * - Any other 400              → inconclusive, so a bug in our own
     *                                request can never disable the plugin.
     * - 429, 5xx, network error,
     *   anything else              → inconclusive.
     *
     * @param  string $api_key Key to test.
     * @return array{result: string, message: string, code: int}
     *         `code` is the HTTP status, or 0 on a network error.
     */
    private static function check_places_new(string $api_key): array
    {
        $response = wp_remote_post(self::PLACES_NEW_URL, [
            'timeout' => 15,
            'headers' => [
                'Content-Type'   => 'application/json',
                'X-Goog-Api-Key' => $api_key,
                'Referer'        => home_url('/'),
            ],
            'body'    => wp_json_encode(['input' => 'Sydney']),
        ]);

        if (is_wp_error($response)) {
            return ['result' => self::RESULT_INCONCLUSIVE, 'message' => $response->get_error_message(), 'code' => 0];
        }

        $code    = (int) wp_remote_retrieve_response_code($response);
        $data    = json_decode(wp_remote_retrieve_body($response), true);
        $error   = (is_array($data) && isset($data['error']) && is_array($data['error'])) ? $data['error'] : [];
        $message = isset($error['message']) ? sanitize_text_field((string) $error['message']) : '';

        if ($code === 200) {
            return ['result' => self::RESULT_PASS, 'message' => '', 'code' => $code];
        }

        if ($code === 401 || $code === 403) {
            return ['result' => self::RESULT_REJECT, 'message' => $message, 'code' => $code];
        }

        if ($code === 400 && self::is_invalid_key_error($error, $message)) {
            return ['result' => self::RESULT_REJECT, 'message' => $message, 'code' => $code];
        }

        return [
            'result'  => self::RESULT_INCONCLUSIVE,
            'message' => $message !== '' ? $message : sprintf('HTTP %d', $code),
            'code'    => $code,
        ];
    }

    /**
     * Whether a Places API (New) 400 error is about the API key itself.
     *
     * Google's REST errors carry an ErrorInfo entry in `details` with a
     * machine-readable `reason`; the message is checked as well in case the
     * reason is missing.
     *
     * @param  array  $error   Decoded `error` object from the response body.
     * @param  string $message Sanitized error message.
     * @return bool
     */
    private static function is_invalid_key_error(array $error, string $message): bool
    {
        $details = (isset($error['details']) && is_array($error['details'])) ? $error['details'] : [];

        foreach ($details as $detail) {
            if (is_array($detail) && ($detail['reason'] ?? '') === 'API_KEY_INVALID') {
                return true;
            }
        }

        return stripos($message, 'API key') !== false;
    }

    /**
     * Legacy Places API: GET place/autocomplete/json.
     *
     * - OK / ZERO_RESULTS          → pass.
     * - UNKNOWN_ERROR, HTTP 5xx,
     *   network error, no status   → inconclusive.
     * - Any other status (e.g. REQUEST_DENIED, INVALID_REQUEST,
     *   OVER_QUERY_LIMIT, which Google also returns when billing is
     *   disabled)                  → reject.
     *
     * @param  string $api_key Key to test.
     * @return array{result: string, message: string}
     */
    private static function check_places_legacy(string $api_key): array
    {
        $url = add_query_arg(
            [
                'input' => 'Sydney',
                'key'   => $api_key,
            ],
            self::PLACES_LEGACY_URL
        );

        $response = wp_remote_get($url, [
            'timeout' => 15,
            'headers' => ['Referer' => home_url('/')],
        ]);

        if (is_wp_error($response)) {
            return ['result' => self::RESULT_INCONCLUSIVE, 'message' => $response->get_error_message()];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code >= 500) {
            return ['result' => self::RESULT_INCONCLUSIVE, 'message' => sprintf('HTTP %d', $code)];
        }

        $data    = json_decode(wp_remote_retrieve_body($response), true);
        $status  = is_array($data) ? (string) ($data['status'] ?? '') : '';
        $message = (is_array($data) && !empty($data['error_message'])) ? sanitize_text_field((string) $data['error_message']) : '';

        if (in_array($status, ['OK', 'ZERO_RESULTS'], true)) {
            return ['result' => self::RESULT_PASS, 'message' => ''];
        }

        if ($status === '' || $status === 'UNKNOWN_ERROR') {
            return ['result' => self::RESULT_INCONCLUSIVE, 'message' => $message !== '' ? $message : $status];
        }

        return ['result' => self::RESULT_REJECT, 'message' => $message !== '' ? $message : $status];
    }

    /**
     * Action Scheduler callback — proactively confirms the configured Google
     * API key still works, independent of any customer visiting checkout.
     *
     * @return void
     */
    public static function run_weekly_check(): void
    {
        $api_key = Settings::get_api_key();

        if ($api_key === '') {
            return;
        }

        self::verify_and_apply($api_key);
    }

    /**
     * Query Google for the given key's status and update the failure flag to
     * match the verdict.
     *
     * Shared by the weekly background check and the reactive frontend report
     * (see handle_report()), so the failure flag is always raised or cleared
     * from a genuine server-side result — both APIs rejecting the key raises
     * it, either API accepting it clears it (so a fixed key stops alerting
     * without waiting on customer traffic), and an inconclusive result
     * (network error, 5xx, unclear 400) is ignored entirely, leaving the flag
     * exactly as it was rather than risk a false alarm — or a false
     * all-clear — from a transient outage.
     *
     * @param  string $api_key Key to test.
     * @return void
     */
    private static function verify_and_apply(string $api_key): void
    {
        $check = self::check_key($api_key);

        if ($check['result'] === self::RESULT_PASS) {
            delete_option(self::FLAG_OPTION);
            return;
        }

        if ($check['result'] === self::RESULT_REJECT) {
            update_option(self::FLAG_OPTION, time(), false);
        }
    }

    /**
     * Capability required for the current "Verify" request.
     *
     * The button is rendered on both the per-site WooCommerce settings tab
     * (verifying the site key) and the Network Admin page (verifying the
     * network default), so a single hardcoded capability doesn't fit both —
     * a network admin without a role on this specific site can legitimately
     * lack `manage_woocommerce`. Mirrors LicenseAjax::get_scope()/
     * cap_for_scope() for the same shared-button situation.
     *
     * @return string
     */
    private static function cap_for_verify_request(): string
    {
        return self::verify_request_scope() === Settings::SCOPE_NETWORK
            ? 'manage_network_options'
            : 'manage_woocommerce';
    }

    /**
     * Scope of the current "Verify" request: Settings::SCOPE_NETWORK on the
     * Network Admin page of a multisite install, Settings::SCOPE_SITE
     * otherwise.
     *
     * @since 1.2.5
     *
     * @return string
     */
    private static function verify_request_scope(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by caller.
        $requested = isset($_POST['scope']) ? sanitize_key(wp_unslash($_POST['scope'])) : Settings::SCOPE_SITE;

        return ($requested === Settings::SCOPE_NETWORK && is_multisite())
            ? Settings::SCOPE_NETWORK
            : Settings::SCOPE_SITE;
    }

    /**
     * AJAX handler for the "Verify" button next to the API key field.
     *
     * Tests the key currently typed into the field — not necessarily the
     * saved option — so an admin can confirm a new key works before hitting
     * "Save changes". The field shows the saved key masked; while it is
     * untouched the script sends `use_saved` instead of the masked text, and
     * the saved key for the request's scope is tested here on the server.
     *
     * Judges the key with the same request the daily check and the reactive
     * frontend detector use, so the verdict shown here matches what customers
     * would actually experience at checkout.
     *
     * @return void
     */
    public function handle_verify_key(): void
    {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');

        if (!current_user_can(self::cap_for_verify_request())) {
            wp_send_json_error(['message' => __('Unauthorized.', 'codepros-autocomplete-address-for-woocommerce')]);
        }

        if (!empty($_POST['use_saved'])) {
            $api_key = (string) Settings::get_scoped('cpai_autocomplete_api_key', self::verify_request_scope(), '');
        } else {
            $api_key = isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';

            // A half-edited masked key is not a real key; don't send it to Google.
            if (strpos($api_key, '*') !== false) {
                wp_send_json_error(['message' => __('Please paste the full API key.', 'codepros-autocomplete-address-for-woocommerce')]);
            }
        }

        if ($api_key === '') {
            wp_send_json_error(['message' => __('Please enter an API key to verify.', 'codepros-autocomplete-address-for-woocommerce')]);
        }

        $check = self::check_key($api_key);

        if ($check['result'] === self::RESULT_PASS && $check['api'] === 'new') {
            wp_send_json_success([
                'message' => __(
                    'This API key works with Places API (New). Also make sure Maps JavaScript API is allowed for this key — we can\'t check that from here.',
                    'codepros-autocomplete-address-for-woocommerce'
                ),
            ]);
        }

        if ($check['result'] === self::RESULT_PASS) {
            wp_send_json_success([
                'message' => __(
                    'This key works, but only with the legacy Places API. Google is phasing it out — please enable Places API (New) for this key. Also make sure Maps JavaScript API is allowed for this key.',
                    'codepros-autocomplete-address-for-woocommerce'
                ),
            ]);
        }

        if ($check['result'] === self::RESULT_INCONCLUSIVE) {
            wp_send_json_error([
                'message' => __('Could not get a clear answer from Google (connection problem or temporary Google error). Please try again in a few minutes.', 'codepros-autocomplete-address-for-woocommerce'),
            ]);
        }

        if ($check['permission'] && $check['message'] !== '') {
            wp_send_json_error([
                'message' => sprintf(
                    /* translators: %s: error message returned by Google */
                    __('Google rejected this API key: %s Make sure Places API (New) and Maps JavaScript API are enabled for this key\'s project and that billing is active.', 'codepros-autocomplete-address-for-woocommerce'),
                    $check['message']
                ),
            ]);
        }

        $message = $check['message'] !== ''
            ? sprintf(
                /* translators: %s: error message returned by Google */
                __('Google rejected this API key: %s', 'codepros-autocomplete-address-for-woocommerce'),
                $check['message']
            )
            : __('Google rejected this API key. Double-check that it is correct and that billing and Places API (New) are enabled for it.', 'codepros-autocomplete-address-for-woocommerce');

        wp_send_json_error(['message' => $message]);
    }
}
