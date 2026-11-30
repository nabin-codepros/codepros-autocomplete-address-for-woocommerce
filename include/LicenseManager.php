<?php

/**
 * License Manager for Autocomplete Address for WooCommerce
 *
 * @since   1.2
 * @package CPAI_Autocomplete_Address_WooCommerce
 */

namespace CPAI;

use CPAI\Settings;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class LicenseManager
 *
 * Manages license key activation, remote validation, and the premium gate.
 *
 * Premium (shipping-address autocomplete) requires an active license. Billing
 * autocomplete is free and never consults this class. On multisite the license
 * set is resolved hybridly: a per-subsite override takes precedence, otherwise
 * the network license applies (see scope()).
 */
class LicenseManager
{
    const API_ENDPOINT = "https://api.store.codepros.ai";
    const ACTIVATE_URL = self::API_ENDPOINT . '/api/v1/subscription/activate_license';
    const RETRIEVAL_URL = self::API_ENDPOINT . '/api/v1/subscription/licenses_key';
    const DEACTIVATE_URL = self::API_ENDPOINT . '/api/v1/subscription/deactivate_license';
    const PRODUCT_URL =   self::API_ENDPOINT.'/api/v1/subscription/product_detail';
    const ACTION_HOOK  = 'cpai_daily_license_check';
    const ACTION_GROUP = 'cpai';

    const STATUS_LICENSED = 'licensed';
    const STATUS_EXPIRED  = 'expired';
    const STATUS_NONE     = 'none';

    /**
     * License types as reported by the remote API in the `license_type` field.
     *
     * Only an Agency license is entitled to network-wide coverage: it activates
     * once at network scope and serves every subsite that has not licensed
     * itself independently. A Single Site license is restricted to one site —
     * it may be activated per-site, but never network-wide (see
     * activate_license() and is_premium_active()).
     */
    const TYPE_AGENCY      = 'agency';
    const TYPE_SINGLE_SITE = 'single_site';

    /**
     * Magic prefix marking an authenticated AES-256-GCM payload.
     *
     * Lets decrypt_key() tell the GCM format (magic + 12-byte IV + 16-byte tag
     * + ciphertext) apart from legacy AES-256-CBC values (no prefix: 16-byte IV
     * + ciphertext). New writes are always GCM; legacy CBC values stay readable
     * and upgrade to GCM on the next activation.
     */
    const ENC_MAGIC_GCM = 'CPAIv2:';

    /**
     * Days a network license keeps premium alive after it expires.
     *
     * Grace exists to bound the blast radius on multisite: a single network
     * expiry would otherwise dark shipping on every store at once. Within the
     * window shipping stays live (with a warning notice) so the network admin
     * has time to renew. Single-site licenses do not grace — the store owner
     * controls their own key and there is no blast radius to contain.
     */
    const GRACE_DAYS = 7;

    /**
     * Premium gate: returns true when an active license is present, or when a
     * network license is within its post-expiry grace window.
     *
     * Gates premium features (shipping-address autocomplete). Billing
     * autocomplete is free and never consults this method.
     *
     * @return bool
     */
    public static function is_premium_active(): bool
    {
        $scope  = self::scope();
        $status = self::get_status($scope);

        // A network-resolved license covers every subsite without an override,
        // so only an Agency license may grant it. If the effective network
        // license is a Single Site key, it is not entitled to network-wide
        // coverage — deny premium regardless of status. New Single Site keys can
        // no longer be activated network-wide (see activate_license()); this
        // also neutralizes any legacy network key recorded before that gate.
        if ($scope === Settings::SCOPE_NETWORK && self::get_license_type($scope) === self::TYPE_SINGLE_SITE) {
            return false;
        }

        if ($status === self::STATUS_LICENSED) {
            return true;
        }

        // Grace only applies to a network-inherited license (see GRACE_DAYS).
        if (
            $status === self::STATUS_EXPIRED
            && $scope === Settings::SCOPE_NETWORK
            && self::within_grace()
        ) {
            return true;
        }

        return false;
    }

    /**
     * Whether the effective license is still inside its post-expiry grace window.
     *
     * Measured from cpai_license_last_checked, which the daily check stamps at
     * the moment it detects expiry — so the window runs N days from when expiry
     * was first observed, not from the (possibly much earlier) expiry date.
     *
     * @return bool
     */
    public static function within_grace(): bool
    {
        $last_checked = (int) self::get_opt('cpai_license_last_checked', 0);

        if ($last_checked <= 0) {
            return false;
        }

        return (time() - $last_checked) < (self::GRACE_DAYS * DAY_IN_SECONDS);
    }

    /**
     * Resolve which store the license set is read from / written to.
     *
     * - Single-site: always 'site' (today's behavior).
     * - Multisite with a per-subsite license override: 'site'.
     * - Multisite without an override: 'network'.
     *
     * @return string Settings::SCOPE_SITE or Settings::SCOPE_NETWORK.
     */
    private static function scope(): string
    {
        if (!is_multisite()) {
            return Settings::SCOPE_SITE;
        }

        return self::has_local_override() ? Settings::SCOPE_SITE : Settings::SCOPE_NETWORK;
    }

    /**
     * Whether the current subsite carries its own license override.
     *
     * The override is always stored in the per-site store, so this is a direct
     * site read regardless of multisite resolution.
     *
     * @return bool
     */
    public static function has_local_override(): bool
    {
        return get_option('cpai_license_key', '') !== '';
    }

    /**
     * Whether the effective license is inherited from the network default.
     *
     * True only on multisite when the current subsite has no override of its
     * own, in which case get_status()/get_license_key() resolve to the network
     * store. The admin UI uses this to render a read-only "via network" state.
     *
     * @return bool
     */
    public static function is_using_network_license(): bool
    {
        return is_multisite() && !self::has_local_override();
    }

    /**
     * Scope-aware option read.
     *
     * @param string      $key     Option name.
     * @param mixed       $default Default value.
     * @param string|null $scope   Explicit scope, or null to use the resolver.
     * @return mixed
     */
    private static function get_opt(string $key, $default = '', ?string $scope = null)
    {
        return Settings::get_scoped($key, $scope ?? self::scope(), $default);
    }

    /**
     * Scope-aware option write.
     *
     * @param string      $key   Option name.
     * @param mixed       $value Value to store.
     * @param string|null $scope Explicit scope, or null to use the resolver.
     * @return bool
     */
    private static function set_opt(string $key, $value, ?string $scope = null): bool
    {
        return Settings::update_scoped($key, $value, $scope ?? self::scope());
    }

    /**
     * Scope-aware option delete.
     *
     * @param string      $key   Option name.
     * @param string|null $scope Explicit scope, or null to use the resolver.
     * @return bool
     */
    private static function del_opt(string $key, ?string $scope = null): bool
    {
        return Settings::delete_scoped($key, $scope ?? self::scope());
    }

    /**
     * Get the current license status.
     *
     * Defaults to STATUS_NONE when no status has been stored yet.
     *
     * @param  string|null $scope Explicit store, or null to use the resolver.
     * @return string One of the STATUS_ constants.
     */
    public static function get_status(?string $scope = null): string
    {
        $status = self::get_opt('cpai_license_status', '', $scope);

        return $status === '' ? self::STATUS_NONE : $status;
    }

    /**
     * Get the stored license key in plain text (decrypted).
     *
     * @param  string|null $scope Explicit store, or null to use the resolver.
     * @return string
     */
    public static function get_license_key(?string $scope = null): string
    {
        $stored = self::get_opt('cpai_license_key', '', $scope);
        return self::decrypt_key($stored, $scope);
    }

    /**
     * Get the stored license type, as last reported by the remote API.
     *
     * Returns '' when no type has been recorded yet (e.g. a license activated
     * before type tracking existed, until the next daily check refreshes it).
     *
     * @param  string|null $scope Explicit store, or null to use the resolver.
     * @return string One of the TYPE_ constants, or '' when unknown.
     */
    public static function get_license_type(?string $scope = null): string
    {
        return (string) self::get_opt('cpai_license_type', '', $scope);
    }

    /**
     * Whether the effective license is an Agency license.
     *
     * Agency is the only type entitled to network-wide activation.
     *
     * @param  string|null $scope Explicit store, or null to use the resolver.
     * @return bool
     */
    public static function is_agency(?string $scope = null): bool
    {
        return self::get_license_type($scope) === self::TYPE_AGENCY;
    }

    /**
     * Activate a license key by validating it against the remote API.
     *
     * @param  string $key   Raw license key input.
     * @param  string $scope Store to persist the license set into.
     * @return array { success: bool, message: string }
     */
    public static function activate_license(string $key, string $scope = Settings::SCOPE_SITE): array
    {
        $required_cap = ($scope === Settings::SCOPE_NETWORK) ? 'manage_network_options' : 'manage_woocommerce';
        if (!current_user_can($required_cap)) {
            return ['success' => false, 'message' => __('Unauthorized.', 'codepros-autocomplete-address-for-woocommerce')];
        }

        $key = sanitize_text_field($key);

        if (empty($key)) {
            return ['success' => false, 'message' => __('Please enter a license key.', 'codepros-autocomplete-address-for-woocommerce')];
        }


        $identity = self::activation_identity($scope);
        $result   = self::validate_remote(self::ACTIVATE_URL, ['site_url' => $identity,'license_key'=>$key]);

     
        if (is_wp_error($result)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('CPAI License Activation Error: ' . $result->get_error_message());
            }
            $user_message = __('Could not connect to the license server. Please check your internet connection and try again later.', 'codepros-autocomplete-address-for-woocommerce');
            return ['success' => false, 'message' => $user_message];
        }

        // fetch recorder data for license id and store in options for later use
        if (isset($result['license_key_id'])) {
            $recorder_data = self::validate_remote(self::RETRIEVAL_URL,['license_key' => sanitize_text_field($result['license_key_id'])]);
            $product_metadata = self::validate_remote(self::PRODUCT_URL, ['product_id' => sanitize_text_field($result['product']['product_id'] ?? '')]);

            if (!is_wp_error($recorder_data)) {
                unset($recorder_data['id']);
                $result = array_merge($result, $recorder_data);
            }

            // Product metadata is a nice-to-have (product_id for later checks);
            // a failed/unreachable lookup must not abort activation, which has
            // already succeeded against $result at this point.
            if (!is_wp_error($product_metadata)) {
                $result = array_merge($result, $product_metadata);
            }
        }
        $remote_status = isset($result['status']) ? $result['status'] : '';
        
        if ($remote_status === 'active') {
            $license_type        = sanitize_text_field($result['metadata']['license_type'] ?? '');
            $license_instance_id = isset($result['id']) ? sanitize_text_field($result['id']) : '';
            $product_id = isset($result['product_id']) ? sanitize_text_field($result['product_id']) : '';

            // Network-wide activation is an Agency-only entitlement. A Single
            // Site key is restricted to one site, so reject it at network scope
            // and release the instance the remote just claimed for this key —
            // otherwise the activation would silently consume a seat for a
            // license that grants nothing here.
            if ($scope === Settings::SCOPE_NETWORK && $license_type !== self::TYPE_AGENCY) {
                if ($license_instance_id !== '') {
                    self::validate_remote(self::DEACTIVATE_URL, ['license_key_instance_id' => $license_instance_id,'license_key'=>$key ]);
                }
                return [
                    'success' => false,
                    'message' => __('This is a Single Site license and cannot be activated network-wide. Activate it on an individual site instead, or use an Agency license for network-wide access.', 'codepros-autocomplete-address-for-woocommerce'),
                ];
            }

            $license_key_id = isset($result['license_key_id']) ? sanitize_text_field($result['license_key_id']) : '';
            self::set_opt('cpai_license_key', self::encrypt_key($key), $scope);
            self::set_opt('cpai_license_status', self::STATUS_LICENSED, $scope);
            self::set_opt('cpai_license_type', $license_type, $scope);
            self::set_opt('cpai_license_expires_at', sanitize_text_field($result['expires_at'] ?? ''), $scope);
            self::set_opt('cpai_license_id', $license_key_id, $scope);
            self::set_opt('cpai_product_id',$product_id,$scope);
            self::set_opt('cpai_license_key_instance_id', $license_instance_id, $scope);
            self::set_opt('cpai_license_last_checked', time(), $scope);
            self::del_opt('cpai_license_error_message', $scope);
            return ['success' => true, 'message' => __('License activated successfully.', 'codepros-autocomplete-address-for-woocommerce')];
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('CPAI License Activation Failed: ' . sanitize_text_field($result['message'] ?? 'Unknown error'));
        }
        $msg_default = __('The license key could not be activated. Please check your key and try again.', 'codepros-autocomplete-address-for-woocommerce');
        $remote_message = sanitize_text_field($result['message'] ?? '');
        $message = $remote_message === 'Invalid Request' ? $msg_default : $remote_message;
        return ['success' => false, 'message' => $message];
    }

    /**
     * Deactivate the current license and revert to the unlicensed state.
     *
     * @param  string $scope Store to clear the license set from.
     * @return void
     */
    public static function deactivate_license(string $scope = Settings::SCOPE_SITE): void
    {
        $required_cap = ($scope === Settings::SCOPE_NETWORK) ? 'manage_network_options' : 'manage_woocommerce';
        if (!current_user_can($required_cap)) {
            return;
        }

        $instance = self::get_opt('cpai_license_key_instance_id', '', $scope);

        if ($instance !== '') {
            $license_key = self::decrypt_key(self::get_opt('cpai_license_key', '', $scope), $scope);
            $response = self::validate_remote(self::DEACTIVATE_URL, ['license_key_instance_id' => trim($instance),'license_key'=>$license_key]);
            if (!is_wp_error($response)) {
                self::del_opt('cpai_license_key', $scope);
                self::del_opt('cpai_license_id', $scope);
                self::del_opt('cpai_product_id',$scope);
                self::del_opt('cpai_license_key_instance_id', $scope);
                self::del_opt('cpai_license_type', $scope);
                self::del_opt('cpai_license_error_message', $scope);
                self::del_opt('cpai_license_expires_at', $scope);
                self::del_opt('cpai_license_last_checked', $scope);        
            }
        }

        self::set_opt('cpai_license_status', self::STATUS_NONE, $scope);
    }

    /**
     * Build the "site_url" identity sent to the remote API on activation.
     *
     * At network scope the identity is pinned to the network's main site so
     * that activation consumes exactly one license instance regardless of which
     * subsite triggered it — on subdomain, subdirectory, or domain-mapped
     * networks alike. At site scope it is the current store, as before.
     *
     * @param  string $scope Settings::SCOPE_SITE or Settings::SCOPE_NETWORK.
     * @return string "Site Name (https://site.url)"
     */
    private static function activation_identity(string $scope): string
    {
        if ($scope === Settings::SCOPE_NETWORK && is_multisite()) {
            $main_site_id = get_main_site_id();
            switch_to_blog($main_site_id);
            $name = get_bloginfo('name');
            $url  = home_url();
            restore_current_blog();

            return $name . ' (' . $url . ')';
        }

        return get_bloginfo('name') . ' (' . home_url() . ')';
    }

    /**
     * Call the remote API to validate a license key.
     *
     * @param  string $key Sanitized license key.
     * @return array|\WP_Error Decoded API response array, or WP_Error on failure.
     */
    public static function validate_remote(string $url,array $additional_array = [], )
    {
        $body =[];
        if (!empty($additional_array)) {
            $body = array_merge($body, $additional_array);
        }
        $response = wp_remote_post($url, [
            'timeout'   => 30,
            'sslverify' => true,
            'body'      => $body,
        ]);

        if (is_wp_error($response)) {
            return $response;
        }
        $result = wp_remote_retrieve_body($response);
        if (is_wp_error($result)) {
            return new \WP_Error(
                'cpai_api_error',
                __('License server returned an unexpected response. Please try again later.', 'codepros-autocomplete-address-for-woocommerce'),
            );
        }

        $data = json_decode($result, true);
        if (!is_array($data)) {
            return new \WP_Error('cpai_api_error', __('Could not parse response from license server.', 'codepros-autocomplete-address-for-woocommerce'));
        }

        return $data;
    }

    /**
     * Action Scheduler callback — runs daily to keep license status in sync.
     *
     * Resolves the license scope first. With no license id on record the status
     * is set to STATUS_NONE; otherwise the remote is consulted and the status
     * moves to STATUS_LICENSED / STATUS_EXPIRED.
     *
     * @return void
     */
    public static function run_daily_check(): void
    {
        $scope      = self::scope();
        $license_id = self::get_opt('cpai_license_id', '', $scope);

        if (empty($license_id)) {
            self::set_opt('cpai_license_status', self::STATUS_NONE, $scope);
            return;
        }

        $result = self::validate_remote(self::RETRIEVAL_URL, ['license_key' => $license_id]);
        $product_data = self::validate_remote(self::PRODUCT_URL, ['product_id' =>self::get_opt('cpai_product_id', '', $scope)]);
        // On API outage / unparseable response the helper returns a WP_Error;
        // preserve the existing status and log silently rather than expiring the
        // license over a transient network blip.
        if (is_wp_error($result)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('CPAI License Check API Error: ' . $result->get_error_message());
            }

            return;
        }

        // Product metadata is a nice-to-have; a failed/unreachable lookup must
        // not abort the check, which has already retrieved a valid $result.
        if (!is_wp_error($product_data)) {
            $result = array_merge($result, $product_data);
        }

        $remote_status = isset($result['status']) ? $result['status'] : '';

        if ($remote_status === 'active') {
            $license_type        = sanitize_text_field($result['metadata']['license_type'] ?? '');
            self::set_opt('cpai_license_status', self::STATUS_LICENSED, $scope);
            self::set_opt('cpai_license_expires_at', sanitize_text_field($result['expires_at'] ?? ''), $scope);


            // Refresh the recorded type only when the remote reports it, so a
            // response that omits the field never wipes a known type. This is
            // also how a license recorded before type tracking learns its type.
            if (isset($license_type)) {
                self::set_opt('cpai_license_type',  $license_type , $scope);
            }
        } else {
            $error_message = sanitize_text_field($result['message'] ?? __('License is no longer valid.', 'codepros-autocomplete-address-for-woocommerce'));
            self::set_opt('cpai_license_status', self::STATUS_EXPIRED, $scope);
            self::set_opt('cpai_license_error_message', $error_message, $scope);
        }

        self::set_opt('cpai_license_last_checked', time(), $scope);
    }

    /**
     * Schedule the daily license check via Action Scheduler.
     *
     * Scheduling depends on multisite resolution:
     * - Single-site: always schedule.
     * - Multisite + subsite with its own override: schedule a site-scoped check.
     * - Multisite without an override: only the main site schedules (network
     *   check); other subsites unschedule any stale job.
     *
     * @return void
     */
    public static function schedule_daily_check(): void
    {
        if (!function_exists('as_has_scheduled_action')) {
            return;
        }

        // On multisite, a subsite without its own license must not run a check;
        // the network license is checked once, on the main site.
        if (is_multisite() && !self::has_local_override() && !is_main_site()) {
            self::unschedule_daily_check();
            return;
        }

        if (!as_has_scheduled_action(self::ACTION_HOOK, [], self::ACTION_GROUP)) {
            as_schedule_recurring_action(time(), DAY_IN_SECONDS, self::ACTION_HOOK, [], self::ACTION_GROUP);
        }
    }

    /**
     * Unschedule all daily license check actions.
     * Called on plugin deactivation.
     *
     * @return void
     */
    public static function unschedule_daily_check(): void
    {
        if (!function_exists('as_unschedule_all_actions')) {
            return;
        }

        as_unschedule_all_actions(self::ACTION_HOOK, [], self::ACTION_GROUP);
    }

    /**
     * Derive a 32-byte encryption key from WordPress secret keys.
     * Falls back to a randomly generated key stored in the database.
     *
     * The fallback key is stored at network scope on multisite so encrypt and
     * decrypt stay consistent across all sites sharing a network license.
     *
     * @return string Raw 32-byte binary key.
     */
    private static function get_encryption_key(): string
    {
        if (defined('AUTH_KEY') && strlen(constant('AUTH_KEY')) > 10) {
            return hash('sha256', constant('AUTH_KEY') . 'cpai_license_v1', true);
        }

        $enc_scope = is_multisite() ? Settings::SCOPE_NETWORK : Settings::SCOPE_SITE;
        $stored    = Settings::get_scoped('cpai_enc_key', $enc_scope, '');
        if (empty($stored)) {
            $stored = bin2hex(random_bytes(32));
            Settings::update_scoped('cpai_enc_key', $stored, $enc_scope);
        }

        return pack('H*', $stored);
    }

    /**
     * Encrypt a license key.
     *
     * Uses authenticated AES-256-GCM so stored ciphertext cannot be tampered
     * with undetectably (the auth tag is verified on decrypt). Falls back to
     * AES-256-CBC only when the platform's OpenSSL lacks the GCM cipher, so
     * activation never silently fails on an old build.
     *
     * @param  string $plaintext Plain-text license key.
     * @return string Base64-encoded payload, or empty string on failure.
     */
    private static function encrypt_key(string $plaintext): string
    {
        if (empty($plaintext)) {
            return '';
        }

        $encryption_key = self::get_encryption_key();

        if (in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
            $iv        = random_bytes(12);
            $tag       = '';
            $encrypted = openssl_encrypt($plaintext, 'aes-256-gcm', $encryption_key, OPENSSL_RAW_DATA, $iv, $tag);

            if ($encrypted === false) {
                return '';
            }

            return base64_encode(self::ENC_MAGIC_GCM . $iv . $tag . $encrypted);
        }

        $iv        = random_bytes(16);
        $encrypted = openssl_encrypt($plaintext, 'AES-256-CBC', $encryption_key, OPENSSL_RAW_DATA, $iv);

        if ($encrypted === false) {
            return '';
        }

        return base64_encode($iv . $encrypted);
    }

    /**
     * Decrypt a license key encrypted by encrypt_key().
     *
     * Reads three formats: authenticated AES-256-GCM (current), legacy
     * AES-256-CBC (pre-1.1.5 writes — read-only, upgrades to GCM on the next
     * activation), and bare plain text (re-encrypted and persisted on read).
     *
     * @param  string      $ciphertext Base64-encoded payload (or legacy plain text).
     * @param  string|null $scope      Store the legacy-upgrade re-write targets;
     *                                 must match the store $ciphertext was read
     *                                 from, or null to use the resolver.
     * @return string Decrypted license key, or empty string on failure.
     */
    private static function decrypt_key(string $ciphertext, ?string $scope = null): string
    {
        if (empty($ciphertext)) {
            return '';
        }

        $decoded     = base64_decode($ciphertext, true);
        $magic_len   = strlen(self::ENC_MAGIC_GCM);

        // Authenticated GCM payload: magic + 12-byte IV + 16-byte tag + ciphertext.
        if ($decoded !== false && strncmp($decoded, self::ENC_MAGIC_GCM, $magic_len) === 0) {
            $iv   = substr($decoded, $magic_len, 12);
            $tag  = substr($decoded, $magic_len + 12, 16);
            $data = substr($decoded, $magic_len + 28);

            if (strlen($iv) !== 12 || strlen($tag) !== 16) {
                return '';
            }

            $decrypted = openssl_decrypt($data, 'aes-256-gcm', self::get_encryption_key(), OPENSSL_RAW_DATA, $iv, $tag);

            return $decrypted === false ? '' : $decrypted;
        }

        // Legacy plain-text key: re-encrypt (as GCM) and persist, then return as-is.
        if ($decoded === false || strlen($decoded) < 17) {
            $encrypted = self::encrypt_key($ciphertext);
            if (!empty($encrypted)) {
                self::set_opt('cpai_license_key', $encrypted, $scope);
            }
            return $ciphertext;
        }

        // Legacy AES-256-CBC payload: 16-byte IV + ciphertext.
        $iv        = substr($decoded, 0, 16);
        $data      = substr($decoded, 16);
        $decrypted = openssl_decrypt($data, 'AES-256-CBC', self::get_encryption_key(), OPENSSL_RAW_DATA, $iv);

        return $decrypted === false ? '' : $decrypted;
    }
}
