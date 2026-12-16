<?php
/**
 * Digital Wallet Settings for NMI Payment Gateway
 *
 * Adds Apple Pay and Google Pay configuration options to the CC gateway settings.
 * Follows the same pattern as ThreeDS_Settings in the enterprise plugin.
 *
 * @package APNMIPaymentGateway
 */

namespace APNMIPaymentGateway\Settings;

class Digital_Wallet_Settings
{
    /**
     * Initialize hooks
     */
    public static function init(): void
    {
        add_filter(
            'woocommerce_settings_api_form_fields_' . AP_NMI_WC_GATEWAY_ID,
            [ self::class, 'add_digital_wallet_settings' ],
            20,
            1
        );
    }

    /**
     * Inject Digital Wallet settings into the CC gateway settings page.
     *
     * @param array $fields Existing gateway form fields.
     * @return array
     */
    public static function add_digital_wallet_settings( array $fields ): array
    {
        // Fields added through this filter skip WC_Settings_API::set_defaults(), and
        // init_settings() plucks 'default' from every field, so a header needs one too.
        $fields['digital_wallets_section'] = [
            'title'       => __( 'Digital Wallets', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'type'        => 'title',
            'class'       => \APNMIPaymentGateway\Settings\Settings_Style::FREE_CLASS,
            'default'     => '',
            'description' => __(
                'Enable Apple Pay and Google Pay on the checkout page. Both wallets use your existing NMI public/private keys above. Wallet tokens are already device-authenticated and bypass 3-D Secure.',
                'gaincommerce-nmi-payment-gateway-for-woocommerce'
            ),
        ];

        // ── Apple Pay ─────────────────────────────────────────────────────────

        $fields['enable_apple_pay'] = [
            'title'       => __( 'Apple Pay', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'type'        => 'checkbox',
            'label'       => __( 'Enable Apple Pay', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'default'     => 'no',
            'description' => __(
                'Show an Apple Pay button on the checkout page. Requires HTTPS and your domain added to the NMI Merchant Portal Apple Pay settings. Only visible in Safari on Apple devices.',
                'gaincommerce-nmi-payment-gateway-for-woocommerce'
            ),
            'desc_tip'    => false,
        ];

        $fields['apple_merchant_id'] = [
            'title'       => __( 'Apple Merchant ID (Optional)', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'type'        => 'text',
            'description' => __(
                'Optional. Your Apple Merchant ID (e.g. <code>merchant.com.yoursite</code>). NMI handles the Apple Pay merchant session automatically via Collect.js — this field is not required for Apple Pay to work.',
                'gaincommerce-nmi-payment-gateway-for-woocommerce'
            ),
            'default'     => '',
            'desc_tip'    => false,
        ];

        // ── Google Pay ────────────────────────────────────────────────────────

        $fields['enable_google_pay'] = [
            'title'       => __( 'Google Pay', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'type'        => 'checkbox',
            'label'       => __( 'Enable Google Pay', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'default'     => 'no',
            'description' => __(
                'Show a Google Pay button on the checkout page. Requires a Google Merchant ID and your NMI account enabled for Google Pay.',
                'gaincommerce-nmi-payment-gateway-for-woocommerce'
            ),
            'desc_tip'    => false,
        ];

        $fields['google_merchant_id'] = [
            'title'       => __( 'Google Merchant ID', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'type'        => 'text',
            'description' => __(
                'Your Google Merchant ID from the <a href="https://pay.google.com/business/console" target="_blank">Google Pay Business Console</a>.',
                'gaincommerce-nmi-payment-gateway-for-woocommerce'
            ),
            'default'     => '',
            'desc_tip'    => false,
        ];

        $fields['wallet_button_position'] = [
            'title'       => __( 'Button position', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'type'        => 'select',
            'class'       => 'wc-enhanced-select',
            'default'     => 'top',
            'options'     => self::position_options(),
            'description' => __(
                'Where the Apple Pay and Google Pay buttons appear on the classic (shortcode) checkout. Choose "Just above the Place Order button" if you sell add-ons or order bumps near it. If the buttons disappear, your checkout template does not support that spot: switch back to "Top of the checkout page". The block checkout always shows them inside the payment form.',
                'gaincommerce-nmi-payment-gateway-for-woocommerce'
            ),
            'desc_tip'    => false,
        ];

        return $fields;
    }

    // ── Button position ───────────────────────────────────────────────────────

    /** @return array<string,string> Setting value => label. */
    public static function position_options(): array
    {
        return [
            'top'         => __( 'Top of the checkout page', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'payment'     => __( 'Above the payment methods', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'place_order' => __( 'Just above the Place Order button', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
        ];
    }

    /** The saved position, falling back to "top" for anything unknown. */
    public static function get_position(): string
    {
        $settings = get_option( 'woocommerce_' . AP_NMI_WC_GATEWAY_ID . '_settings', [] );
        $value    = isset( $settings['wallet_button_position'] ) ? (string) $settings['wallet_button_position'] : 'top';
        return array_key_exists( $value, self::position_options() ) ? $value : 'top';
    }

    /** WooCommerce hook (and priority) that matches a position. */
    public static function position_hook( string $position ): array
    {
        switch ( $position ) {
            case 'payment':
                return [ 'woocommerce_review_order_before_payment', 10 ];
            case 'place_order':
                return [ 'woocommerce_review_order_before_submit', 10 ];
            default:
                return [ 'woocommerce_before_checkout_form', 5 ];
        }
    }

    // ── Static helpers ────────────────────────────────────────────────────────

    public static function is_apple_pay_enabled(): bool
    {
        $settings = get_option( 'woocommerce_' . AP_NMI_WC_GATEWAY_ID . '_settings', [] );
        return isset( $settings['enable_apple_pay'] ) && 'yes' === $settings['enable_apple_pay'];
    }

    public static function is_google_pay_enabled(): bool
    {
        $settings = get_option( 'woocommerce_' . AP_NMI_WC_GATEWAY_ID . '_settings', [] );
        return isset( $settings['enable_google_pay'] ) && 'yes' === $settings['enable_google_pay'];
    }

    public static function get_apple_merchant_id(): string
    {
        $settings = get_option( 'woocommerce_' . AP_NMI_WC_GATEWAY_ID . '_settings', [] );
        return isset( $settings['apple_merchant_id'] ) ? sanitize_text_field( $settings['apple_merchant_id'] ) : '';
    }

    public static function get_google_merchant_id(): string
    {
        $settings = get_option( 'woocommerce_' . AP_NMI_WC_GATEWAY_ID . '_settings', [] );
        return isset( $settings['google_merchant_id'] ) ? sanitize_text_field( $settings['google_merchant_id'] ) : '';
    }

    public static function get_public_key(): string
    {
        return sanitize_text_field( Environment::public_key() );
    }
}
