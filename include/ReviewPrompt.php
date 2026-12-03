<?php

/**
 * Review prompt: asks admins to review the plugin on WordPress.org.
 *
 * @since   1.2.4
 * @package CPAI_Autocomplete_Address_WooCommerce
 */

namespace CPAI;

if (!defined('ABSPATH')) {
    exit;
}

class ReviewPrompt
{
    private $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? PluginConfig::get();
        add_action('admin_init', [$this, 'maybe_set_first_active_date']);
        add_action('admin_notices', [$this, 'maybe_render']);
        add_action('admin_post_' . $this->action(), [$this, 'handle_action']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /** e.g. cpai_review_state */
    private function option_name(): string
    {
        return $this->config['prefix'] . '_review_state';
    }

    /** e.g. cpai_review_prompt */
    private function action(): string
    {
        return $this->config['prefix'] . '_review_prompt';
    }

    private function get_state(): array
    {
        $state = get_option($this->option_name(), []);
        return wp_parse_args(is_array($state) ? $state : [], [
            'status'            => 'pending', // pending | snoozed | dismissed | reviewed
            'snooze_until'      => 0,
            'first_active_date' => 0,
        ]);
    }

    private function save_state(array $state): void
    {
        update_option($this->option_name(), $state, false);
    }

    /**
     * All conditions for showing the notice on this request.
     */
    private function should_show(): bool
    {
        return current_user_can($this->config['review']['capability'])
            && $this->is_allowed_screen()
            && $this->is_eligible();
    }

    /**
     * Load the notice's CSS/JS only when the notice will render.
     * File names follow the prefix: cpai-review-notice.css / .js
     */
    public function enqueue_assets(): void
    {
        if (!$this->should_show()) {
            return;
        }

        $handle = $this->config['prefix'] . '-review-notice';

        wp_enqueue_style(
            $handle,
            $this->config['assets_url'] . 'css/' . $handle . '.css',
            [],
            $this->config['version']
        );

        wp_enqueue_script(
            $handle,
            $this->config['assets_url'] . 'js/' . $handle . '.js',
            [],
            $this->config['version'],
            true
        );
    }

    /** Starts the 7-day clock on the first admin page load. */
    public function maybe_set_first_active_date(): void
    {
        $state = $this->get_state();
        if (!$state['first_active_date']) {
            $state['first_active_date'] = time();
            $this->save_state($state);
        }
    }

    private function is_eligible(): bool
    {
        $s = $this->get_state();

        if (in_array($s['status'], ['dismissed', 'reviewed'], true)) {
            return false;
        }
        if ($s['status'] === 'snoozed' && time() < (int) $s['snooze_until']) {
            return false;
        }
        if (time() - (int) $s['first_active_date'] < $this->config['review']['min_days'] * DAY_IN_SECONDS) {
            return false;
        }
        return $this->has_value_signal();
    }

    /**
     * PER-PLUGIN: value check.
     * Is the plugin set up and running? Settings-based for now. In the shared
     * core this becomes something like Core::hasEvent('autocomplete_fired', N).
     *
     * Requires a non-empty API key that Google has not rejected, plus billing
     * autocomplete on, or shipping autocomplete on with an active license.
     */
    private function has_value_signal(): bool
    {
        if (Settings::get_api_key() === '' || get_option(MapsHealth::FLAG_OPTION)) {
            return false;
        }

        $billing  = get_option('cpai_autocomplete_enable_for_billing', 'no') === 'yes';
        $shipping = get_option('cpai_autocomplete_enable_for_shipping', 'no') === 'yes'
            && LicenseManager::is_premium_active();

        return $billing || $shipping;
    }

    /**
     * PER-PLUGIN: where the notice may appear.
     * Autocomplete: WooCommerce screens only (includes wc-settings, where our tab lives).
     */
    private function is_allowed_screen(): bool
    {
        if (is_network_admin() || !function_exists('get_current_screen')) {
            return false;
        }
        $screen = get_current_screen();
        $ids    = function_exists('wc_get_screen_ids') ? wc_get_screen_ids() : [];
        return $screen && in_array($screen->id, $ids, true);
    }

    public function maybe_render(): void
    {
        if (!$this->should_show()) {
            return;
        }

        $config = $this->config;
        $urls   = [
            'reviewed'  => $this->action_url('reviewed'),
            'later'     => $this->action_url('later'),
            'dismissed' => $this->action_url('dismissed'),
        ];
        include __DIR__ . '/views/review-notice.php';
    }

    private function action_url(string $do): string
    {
        return wp_nonce_url(
            admin_url('admin-post.php?action=' . $this->action() . '&do=' . $do),
            $this->action()
        );
    }

    public function handle_action(): void
    {
        check_admin_referer($this->action());
        if (!current_user_can($this->config['review']['capability'])) {
            wp_die(esc_html__('Unauthorized.', 'codepros-autocomplete-address-for-woocommerce'));
        }

        $do    = isset($_GET['do']) ? sanitize_key(wp_unslash($_GET['do'])) : '';
        $state = $this->get_state();

        switch ($do) {
            case 'reviewed':
                $state['status'] = 'reviewed';
                break;
            case 'later':
                $state['status']       = 'snoozed';
                $state['snooze_until'] = time() + $this->config['review']['snooze_days'] * DAY_IN_SECONDS;
                break;
            case 'dismissed':
                $state['status'] = 'dismissed';
                break;
            default:
                wp_die();
        }
        $this->save_state($state);

        if ($do === 'reviewed') {
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed external URL from config.
            wp_redirect(esc_url_raw($this->config['review_url']));
            exit;
        }
        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }
}
