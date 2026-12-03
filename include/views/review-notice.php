<?php

/**
 * Review prompt notice.
 *
 * Variables provided by ReviewPrompt::maybe_render():
 *
 * @var array $config Plugin config (PluginConfig::get()).
 * @var array $urls   Action URLs: reviewed, later, dismissed.
 *
 * @since   1.2.4
 * @package CPAI_Autocomplete_Address_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="notice notice-info is-dismissible cpai-review-notice"
    data-dismiss-url="<?php echo esc_url($urls['dismissed']); ?>">

    <div class="cpai-review-notice__inner">

        <div class="cpai-review-notice__icon">
            <?php if (!empty($config['icon_url'])) : ?>
                <img src="<?php echo esc_url($config['icon_url']); ?>" alt="" width="64" height="64">
            <?php else : ?>
                <span class="dashicons dashicons-location-alt" aria-hidden="true"></span>
            <?php endif; ?>
        </div>

        <div class="cpai-review-notice__body">
            <p class="cpai-review-notice__title">
                <?php
                printf(
                    /* translators: %s: plugin name */
                    esc_html__('Enjoying %s?', 'codepros-autocomplete-address-for-woocommerce'),
                    esc_html($config['name'])
                );
                ?>
            </p>

            <p class="cpai-review-notice__text">
                <?php esc_html_e('A quick review on WordPress.org genuinely helps our small team keep improving it.', 'codepros-autocomplete-address-for-woocommerce'); ?>
            </p>

            <a href="<?php echo esc_url($urls['reviewed']); ?>" class="cpai-review-notice__stars" target="_blank"
                rel="noopener" data-cpai-review-hide
                aria-label="<?php esc_attr_e('Leave a review on WordPress.org (opens in a new tab)', 'codepros-autocomplete-address-for-woocommerce'); ?>">
                <span aria-hidden="true">&#9733;&#9733;&#9733;&#9733;&#9733;</span>
            </a>

            <p class="cpai-review-notice__actions">
                <a href="<?php echo esc_url($urls['reviewed']); ?>" class="button button-primary" target="_blank"
                    rel="noopener" data-cpai-review-hide>
                    <?php esc_html_e('Leave a review', 'codepros-autocomplete-address-for-woocommerce'); ?>
                </a>
                <a href="<?php echo esc_url($urls['later']); ?>" class="button">
                    <?php esc_html_e('Maybe later', 'codepros-autocomplete-address-for-woocommerce'); ?>
                </a>
                <a href="<?php echo esc_url($urls['dismissed']); ?>" class="button-link cpai-review-notice__dismiss">
                    <?php esc_html_e("Don't show again", 'codepros-autocomplete-address-for-woocommerce'); ?>
                </a>
            </p>
        </div>

    </div>
</div>