<?php
/**
 * Card Processing Fee Settings for NMI Payment Gateway
 *
 * Adds an optional percentage surcharge, applied only when the customer pays
 * via this gateway (Credit Card / Apple Pay / Google Pay) — not on ACH,
 * COD, or any other payment method. Follows the same pattern as
 * Digital_Wallet_Settings.
 *
 * @package APNMIPaymentGateway
 */

namespace APNMIPaymentGateway\Settings;

if ( ! defined( 'ABSPATH' ) ) exit;

class Processing_Fee_Settings
{
    /**
     * Initialize hooks
     *
     * @return void
     */
    public static function init(): void
    {
        add_filter(
            'woocommerce_settings_api_form_fields_' . AP_NMI_WC_GATEWAY_ID,
            [ self::class, 'add_processing_fee_settings' ],
            20,
            1
        );

        // Fires on every cart/checkout total recalculation — classic
        // checkout's 'update_checkout' (fired automatically by WooCommerce
        // core when the payment method radio changes) and every Store API
        // cart/checkout recalculation for the blocks checkout both route
        // through this same hook, so the fee only appears while this
        // gateway is the one selected, on both checkouts.
        add_action( 'woocommerce_cart_calculate_fees', [ self::class, 'maybe_add_fee' ] );
    }

    /**
     * Inject Processing Fee settings into the CC gateway settings page.
     *
     * @param array $fields Existing gateway form fields.
     * @return array
     */
    public static function add_processing_fee_settings( array $fields ): array
    {
        $fields['processing_fee_section'] = [
            'title'       => __( 'Processing Fee', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'type'        => 'title',
            'description' => __(
                'Optionally pass along a percentage of the card processing cost to the customer. '
                . 'Only applied when the customer pays via this gateway — never on ACH, COD, or other payment methods.',
                'gaincommerce-nmi-payment-gateway-for-woocommerce'
            ),
        ];

        $fields['enable_processing_fee'] = [
            'title'       => __( 'Processing Fee', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'type'        => 'checkbox',
            'label'       => __( 'Enable a processing fee for card payments', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'default'     => 'no',
            'desc_tip'    => false,
        ];

        $fields['processing_fee_percent'] = [
            'title'             => __( 'Fee Percentage', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            'type'              => 'number',
            'description'       => __(
                'Percentage added on top of the order subtotal (after discounts) plus shipping, before tax. '
                . 'For example, 3 = 3%.',
                'gaincommerce-nmi-payment-gateway-for-woocommerce'
            ),
            'default'           => '3',
            'desc_tip'          => false,
            'custom_attributes' => [
                'min'  => '0',
                'max'  => '100',
                'step' => '0.01',
            ],
        ];

        return $fields;
    }

    /**
     * Is the processing fee enabled in gateway settings?
     *
     * @return bool
     */
    public static function is_enabled(): bool
    {
        $settings = get_option( 'woocommerce_' . AP_NMI_WC_GATEWAY_ID . '_settings', [] );
        return isset( $settings['enable_processing_fee'] ) && 'yes' === $settings['enable_processing_fee'];
    }

    /**
     * Configured fee percentage, as a float (e.g. 3.0 for 3%).
     *
     * @return float
     */
    public static function get_percent(): float
    {
        $settings = get_option( 'woocommerce_' . AP_NMI_WC_GATEWAY_ID . '_settings', [] );
        $percent  = isset( $settings['processing_fee_percent'] ) ? (float) $settings['processing_fee_percent'] : 3.0;

        // Never a negative fee, and never absurdly large from a fat-fingered
        // setting — clamp to a sane range rather than let a bad value into
        // customer-facing checkout math.
        return max( 0.0, min( 100.0, $percent ) );
    }

    /**
     * Add the processing fee to the cart when this gateway is the one
     * currently selected at checkout.
     *
     * Guarded against firing outside a real cart context (WooCommerce's own
     * documented pattern for this hook) and against a missing/empty cart,
     * so this is safe to leave registered unconditionally.
     *
     * @param \WC_Cart $cart
     * @return void
     */
    public static function maybe_add_fee( $cart ): void
    {
        if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
            return;
        }

        if ( ! self::is_enabled() ) {
            return;
        }

        if ( ! function_exists( 'WC' ) || ! WC()->session ) {
            return;
        }

        $chosen_gateway = WC()->session->get( 'chosen_payment_method' );
        if ( AP_NMI_WC_GATEWAY_ID !== $chosen_gateway ) {
            return;
        }

        $percent = self::get_percent();
        if ( $percent <= 0 ) {
            return;
        }

        // Subtotal after discounts, plus shipping, before tax — the amount
        // that will actually be run through the card. cart_contents_total
        // is already post-discount, so coupons are naturally accounted for.
        $fee_base = (float) $cart->get_cart_contents_total() + (float) $cart->get_shipping_total();
        if ( $fee_base <= 0 ) {
            return;
        }

        $fee_amount = round( $fee_base * ( $percent / 100 ), 2 );
        if ( $fee_amount <= 0 ) {
            return;
        }

        $cart->add_fee(
            __( 'Card Processing Fee', 'gaincommerce-nmi-payment-gateway-for-woocommerce' ),
            $fee_amount,
            false // Not taxed by default — adjust here if your tax jurisdiction requires it.
        );
    }
}
