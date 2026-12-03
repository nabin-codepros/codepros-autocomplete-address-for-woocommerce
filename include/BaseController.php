<?php

/**
 * Base Controller.
 *
 * @since   1.2
 * @package CPAI_Autocomplete_Address_WooCommerce
 */

namespace CPAI;

if (!defined('ABSPATH')) {
    exit;
}

use CPAI\Admin\AdminMenu;
use CPAI\Admin\NetworkAdminMenu;
use CPAI\Admin\LicenseNotices;
use CPAI\Admin\LicenseAjax;
use CPAI\LicenseManager;

/**
 * Class BaseController
 *
 * Main controller class that registers all plugin components.
 */
class BaseController
{
    /**
     * Instance of this class.
     *
     * @var self|null
     */
    private static ?self $_instance = null;

    /**
     * Get singleton instance.
     *
     * @return self
     */
    public static function getInstance(): self
    {
        if (self::$_instance === null) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    /**
     * Register all plugin components.
     *
     * @return void
     */
    public function register()
    {
        $classes = [
            AutocompleteAddress::class,
            MapsHealth::class,
            AdminMenu::class,
            LicenseNotices::class,
            LicenseAjax::class,
            ReviewPrompt::class,
        ];

        // The network defaults page only exists on multisite.
        if (is_multisite()) {
            $classes[] = NetworkAdminMenu::class;
        }

        foreach ($classes as $class) {
            new $class();
        }

        // Register the Action Scheduler callback for daily license validation.
        add_action(LicenseManager::ACTION_HOOK, [LicenseManager::class, 'run_daily_check']);

        // Register the Action Scheduler callback for the daily Google API health check.
        add_action(MapsHealth::ACTION_HOOK, [MapsHealth::class, 'run_weekly_check']);

        // Self-heal the schedule on every load. The activation hook only fires on
        // a fresh (re)activation — not on plugin updates — so an install that
        // updated in place, or whose Action Scheduler job was pruned/cleared,
        // would otherwise never get the recurring check (re)scheduled. The call
        // is idempotent (guarded by as_has_scheduled_action) and encodes the
        // multisite rules itself, so running it each load is safe and cheap.
        //
        // Deferred to `init`: Action Scheduler's as_* API is loaded by
        // WooCommerce during plugins_loaded, and plugin load order can place this
        // controller ahead of that, so calling it here directly would bail on the
        // function_exists guard. By `init` the API is reliably available.
        add_action('init', [LicenseManager::class, 'schedule_daily_check']);
        add_action('init', [MapsHealth::class, 'schedule_weekly_check']);
    }
}
