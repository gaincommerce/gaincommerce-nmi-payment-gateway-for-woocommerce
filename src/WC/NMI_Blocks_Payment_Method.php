<?php

namespace APNMIPaymentGateway\WC;
use APNMIPaymentGateway\Single_Instance_Trait;
use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

class NMI_Blocks_Payment_Method extends AbstractPaymentMethodType {
    use Single_Instance_Trait;

    protected $name = AP_NMI_WC_GATEWAY_ID;
    protected $settings;

    public function initialize() {
        $this->settings = get_option(AP_NMI_WC_GATEWAY_SETTINGS_ID, []);
    }

    public function is_active() {
        // Ask the gateway for its effective value instead of reading the raw option, so the
        // 'enabled' default also applies here before the settings have ever been saved.
        $gateway = WC()->payment_gateways()->payment_gateways()[AP_NMI_WC_GATEWAY_ID] ?? null;

        return $gateway && 'yes' === $gateway->enabled;
    }

    public function get_payment_method_script_handles()
    {
        // Register the JavaScript for checkout blocks (built version)
        $script_path = 'assets/js/build/checkout-blocks.js';
        $script_url = AP_NMI_PAYMENT_GATEWAY_PLUGIN_URL . $script_path;
        $asset_file = AP_NMI_PAYMENT_GATEWAY_PLUGIN_DIR . 'assets/js/build/checkout-blocks.asset.php';

        $asset = include $asset_file;

        // Provides window.NMIWalletSupport, read at runtime by checkout-blocks.js.
        // Normally registered by enqueue-scripts.php on wp_enqueue_scripts; register it
        // here too in case the blocks registry resolves handles first. WordPress refuses
        // to enqueue a script whose dependency is unregistered, which would silently
        // drop the entire checkout bundle.
        if (!wp_script_is('nmi-wallet-support', 'registered')) {
            wp_register_script(
                'nmi-wallet-support',
                AP_NMI_PAYMENT_GATEWAY_PLUGIN_URL . 'assets/js/nmi-wallet-support.js',
                [],
                AP_NMI_PAYMENT_GATEWAY_VERSION,
                true
            );
        }

        // Same fallback for window.NMITrace. This one matters in the block editor,
        // where get_payment_method_script_handles_for_admin() resolves these handles
        // but wp_enqueue_scripts (which enqueue-scripts.php hangs off) never fires.
        // The localize has to be repeated here: without apNmiTraceConfig the trace
        // script loads but can never mirror to the WooCommerce log.
        if (!wp_script_is('nmi-checkout-trace', 'registered')) {
            wp_register_script(
                'nmi-checkout-trace',
                AP_NMI_PAYMENT_GATEWAY_PLUGIN_URL . 'assets/js/nmi-checkout-trace.js',
                [],
                AP_NMI_PAYMENT_GATEWAY_VERSION,
                false
            );
            wp_localize_script(
                'nmi-checkout-trace',
                'apNmiTraceConfig',
                [
                    'enabled' => \APNMIPaymentGateway\Checkout_Trace::is_enabled(),
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce'   => wp_create_nonce('ap_nmi_nonce'),
                    'action'  => \APNMIPaymentGateway\Checkout_Trace::AJAX_ACTION,
                    'field'   => \APNMIPaymentGateway\Checkout_Trace::FIELD,
                ]
            );
        }

        $dependencies = array_merge($asset['dependencies'], [
            'wc-blocks-registry',
            'wc-settings',
            'nmi-wallet-support',
            // Provides window.NMITrace (console + WooCommerce log).
            'nmi-checkout-trace',
            // Provides wp.hooks.addAction, used below to detect the shopper switching
            // the active payment method in the Checkout block.
            'wp-hooks',
            // Provides wp.data.select('wc/store/payment'), used below to read the
            // already-active payment method on page load (the 'set active payment
            // method' event wp-hooks listens for above never fires for a gateway
            // that was already the default selection, since nothing "changed").
            'wp-data',
            // Provides window.wc.blocksCheckout.extensionCartUpdate(), used to push
            // that selection to Processing_Fee_Settings::register_store_api_callback()
            // so woocommerce_cart_calculate_fees knows which gateway is selected —
            // see the comment on that method for why this round-trip is necessary.
            'wc-blocks-checkout',
        ]);
        $version = $asset['version'];

        wp_register_script(
            'ap-nmi-blocks-integration',
            $script_url,
            $dependencies,
            $version,
            true
        );

        // Register CSS for checkout blocks
        $css_path = 'assets/css/checkout-blocks.css';
        $css_url = AP_NMI_PAYMENT_GATEWAY_PLUGIN_URL . $css_path;
        
        wp_register_style(
            'ap-nmi-blocks-styles',
            $css_url,
            [],
            AP_NMI_PAYMENT_GATEWAY_VERSION
        );
        

        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('ap-nmi-blocks-integration');
        }
        
        // WooCommerce calls this method on every store page, so only load the scripts where a
        // payment can happen. The two block actions cover cart or checkout blocks placed elsewhere.
        if (is_admin() || (did_action('wp') && (is_cart() || is_checkout() || has_block('woocommerce/checkout') || has_block('woocommerce/cart')))) {
            self::enqueue_checkout_assets();
        } else {
            add_action('woocommerce_blocks_enqueue_cart_block_scripts_before', [self::class, 'enqueue_checkout_assets']);
            add_action('woocommerce_blocks_enqueue_checkout_block_scripts_before', [self::class, 'enqueue_checkout_assets']);
        }

        return ['ap-nmi-blocks-integration'];
    }

    public static function enqueue_checkout_assets()
    {
        wp_enqueue_style('ap-nmi-blocks-styles');
        wp_enqueue_script('nmi-collectjs');
        wp_enqueue_script('ap-nmi-unified-integration');
    }

    /**
     * Returns an array of key=>value pairs of data made available to the payment methods script.
     *
     * @return array
     */
    public function get_payment_method_data()
    {
        $gateway = WC()->payment_gateways()->payment_gateways()[AP_NMI_WC_GATEWAY_ID] ?? null;
        
        if (!$gateway) {
            return [
                'title' => 'Gain Commerce NMI Payment Gateway for WooCommerce',
                'description' => '',
                'supports' => [],
                'is_available' => false,
            ];
        }

        // Safely check if premium plugin's save card feature is enabled
        $save_payment_enabled = false;
        if (class_exists('GainCommerceNmiEnterprise\Save_Card_Settings')) {
            $save_payment_enabled = \GainCommerceNmiEnterprise\Save_Card_Settings::is_save_card_enabled();
        }

        // Check if user has saved payment method (only when premium is active)
        $has_saved_card = false;
        $saved_card_details = null;
        
        if (class_exists('GainCommerceNmiEnterprise\\User\\Meta_Save_Payment_Method_CC') && 
            class_exists('GainCommerceNmiEnterprise\\Service\\Get_Customer_Vault_Service')) {
            
            $user_id = get_current_user_id();
            if ($user_id) {
                $has_saved_card = \GainCommerceNmiEnterprise\User\Meta_Save_Payment_Method_CC::has_customer_vault_id_in_user_meta($user_id);
                
                if ($has_saved_card) {
                    $customer_vault_id = \GainCommerceNmiEnterprise\User\Meta_Save_Payment_Method_CC::get_customer_vault_id_from_user_meta($user_id);
                    $saved_card_details = \GainCommerceNmiEnterprise\Service\Get_Customer_Vault_Service::get_cc_details($customer_vault_id, $user_id);
                }
            }
        }

        return [
            'title' => $gateway->get_title(),
            'description' => $gateway->get_description(),
            'supports' => $gateway->supports,
            'public_key' => $gateway->public_key,
            'testmode' => $gateway->testmode ?? 'no',
            'collectjs_url' => 'https://secure.nmi.com/token/Collect.js',
            'restricted_card_types' => $gateway->restricted_card_types ?? [],
            'allowed_card_types' => method_exists($gateway, 'get_allowed_card_types') 
                ? $gateway->get_allowed_card_types() 
                : [],
            'is_available' => $gateway->enabled,
            'icons' => '',
            'wc_gateway_id' => AP_NMI_WC_GATEWAY_ID,
            'save_payment_enabled' => $save_payment_enabled,
            'has_saved_card' => $has_saved_card,
            'saved_card_details' => $saved_card_details,
            // Digital wallet settings (used by checkout-blocks.js to include wallet fields in CollectJS configure)
            'apple_pay_enabled'  => class_exists('APNMIPaymentGateway\Settings\Digital_Wallet_Settings')
                && \APNMIPaymentGateway\Settings\Digital_Wallet_Settings::is_apple_pay_enabled() ? 'yes' : 'no',
            'google_pay_enabled' => class_exists('APNMIPaymentGateway\Settings\Digital_Wallet_Settings')
                && \APNMIPaymentGateway\Settings\Digital_Wallet_Settings::is_google_pay_enabled() ? 'yes' : 'no',
            'apple_merchant_id'  => class_exists('APNMIPaymentGateway\Settings\Digital_Wallet_Settings')
                ? \APNMIPaymentGateway\Settings\Digital_Wallet_Settings::get_apple_merchant_id() : '',
            'google_merchant_id' => class_exists('APNMIPaymentGateway\Settings\Digital_Wallet_Settings')
                ? \APNMIPaymentGateway\Settings\Digital_Wallet_Settings::get_google_merchant_id() : '',
            'country'            => strtoupper( substr( get_option( 'woocommerce_default_country', 'US' ), 0, 2 ) ),
            'currency'           => get_woocommerce_currency(),
            'cart_total'         => WC()->cart ? number_format( (float) WC()->cart->get_total( 'edit' ), 2, '.', '' ) : '0.00',
            'debug_console_enabled' => $gateway->get_option('enable_debug_console') === 'yes',
        ];
    }

    public function get_supported_features() {
        return array('products');
    }

}