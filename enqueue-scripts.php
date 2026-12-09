<?php
// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

add_action('wp_enqueue_scripts', function(){
	$gateway_settings = get_option(AP_NMI_WC_GATEWAY_SETTINGS_ID);

	// Register and enqueue payment monitor first (must load before all other NMI scripts)
	// This intercepts console methods to capture logs for mobile debugging.
	// Off by default — only load when explicitly enabled in gateway settings.
	if ( function_exists('is_checkout') && is_checkout()
		&& ($gateway_settings['enable_debug_console'] ?? 'no') === 'yes' ) {
		wp_register_script(
			'nmi-payment-monitor',
			apnmi_get_plugin_dir_url() . 'assets/js/nmi-payment-monitor.js',
			[],
			AP_NMI_PAYMENT_GATEWAY_VERSION,
			false // Load in head to intercept console before other scripts
		);
		wp_enqueue_script('nmi-payment-monitor');

		wp_register_style(
			'nmi-payment-monitor',
			apnmi_get_plugin_dir_url() . 'assets/css/nmi-payment-monitor.css',
			[],
			AP_NMI_PAYMENT_GATEWAY_VERSION
		);
		wp_enqueue_style('nmi-payment-monitor');
	}

	// TEMPORARY DIAGNOSTIC: CollectJS postMessage tap, for tracking down tokenization
	// stalls. Opt-in per request via ?nmi_trace=1 on the checkout URL. Must load in
	// <head> ahead of Collect.js so it sees the field-mount messages too.
	// Remove this block together with assets/js/nmi-collectjs-trace.js.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only opt-in toggle (?nmi_trace=1) that only decides whether to enqueue a diagnostic script; it doesn't process or act on form data.
	if ( ! empty($_GET['nmi_trace']) && function_exists('is_checkout') && is_checkout() ) {
		wp_register_script(
			'nmi-collectjs-trace',
			apnmi_get_plugin_dir_url() . 'assets/js/nmi-collectjs-trace.js',
			['nmi-checkout-trace'],
			AP_NMI_PAYMENT_GATEWAY_VERSION,
			false // <head>, before Collect.js
		);
		wp_enqueue_script('nmi-collectjs-trace');
	}

	// Always use production CollectJS URL (tokenization library)
	// The API key determines which environment tokens are valid in
	wp_register_script(
		'nmi-collectjs',
		'https://secure.nmi.com/token/Collect.js',
		[],
		AP_NMI_PAYMENT_GATEWAY_VERSION,
		false
	);
	
	// Correlated checkout tracing: console + WooCommerce log, shared by both checkouts.
	// Registered unconditionally so window.NMITrace always exists; it only mirrors to
	// the WC log when the gateway's "logging" setting is on. Loaded in <head> so it is
	// available to every later script.
	wp_register_script(
		'nmi-checkout-trace',
		apnmi_get_plugin_dir_url() . 'assets/js/nmi-checkout-trace.js',
		[],
		AP_NMI_PAYMENT_GATEWAY_VERSION,
		false
	);
	wp_localize_script(
		'nmi-checkout-trace',
		'apNmiTraceConfig',
		[
			'enabled'  => \APNMIPaymentGateway\Checkout_Trace::is_enabled(),
			'ajaxUrl'  => admin_url('admin-ajax.php'),
			'nonce'    => wp_create_nonce('ap_nmi_nonce'),
			'action'   => \APNMIPaymentGateway\Checkout_Trace::AJAX_ACTION,
			'field'    => \APNMIPaymentGateway\Checkout_Trace::FIELD,
		]
	);
	// Only where a payment can happen: this script is in <head>, so loading it site-wide slows every page.
	if ( function_exists('is_checkout') && ( is_checkout() || is_cart() || has_block('woocommerce/checkout') ) ) {
		wp_enqueue_script('nmi-checkout-trace');
	}

	// Digital wallet precondition checks, shared by the legacy and blocks checkouts.
	wp_register_script(
		'nmi-wallet-support',
		apnmi_get_plugin_dir_url() . 'assets/js/nmi-wallet-support.js',
		[],
		AP_NMI_PAYMENT_GATEWAY_VERSION,
		true
	);

	wp_register_script(
		'ap-nmi-unified-integration',
		apnmi_get_plugin_dir_url() . 'assets/js/ap-nmi-unified-integration.js',
		['jquery', 'nmi-collectjs', 'nmi-wallet-support', 'nmi-checkout-trace'],
		apnmi_asset_version( 'assets/js/ap-nmi-unified-integration.js' ),
		true
	);

	wp_localize_script(
		'ap-nmi-unified-integration',
		'ap_nmi_params',
		[
			'public_key'          => \APNMIPaymentGateway\Settings\Environment::public_key(is_array($gateway_settings) ? $gateway_settings : []),
			'ajax_url'            => admin_url('admin-ajax.php'),
			'nonce'               => wp_create_nonce('ap_nmi_nonce'),
			'is_blocks_checkout'  => has_block('woocommerce/checkout') ? 'yes' : 'no',
			'ap_nmi_gateway_id'      => AP_NMI_WC_GATEWAY_ID,
			// Only the fields JS actually reads — never pass the full settings array (exposes private_key).
			// Normalized to a JSON list: this reads the raw option, which WooCommerce stores as ''
			// when the multiselect has nothing selected, whereas the blocks checkout gets [] via
			// WC_Payment_Gateway::get_option(). Without the cast the two checkouts hand JS different
			// types and `.includes()` silently switches from exact array matching to substring matching.
			'restricted_card_types'  => array_values( array_filter( (array) ( $gateway_settings['restricted_card_types'] ?? [] ) ) ),
			'is_checkout_page'       => is_checkout() ? 1 : 0,
			// Digital wallet params — used by the unified CollectJS configure call
			'apple_pay_enabled'   => class_exists('APNMIPaymentGateway\Settings\Digital_Wallet_Settings')
				&& \APNMIPaymentGateway\Settings\Digital_Wallet_Settings::is_apple_pay_enabled() ? 'yes' : 'no',
			'google_pay_enabled'  => class_exists('APNMIPaymentGateway\Settings\Digital_Wallet_Settings')
				&& \APNMIPaymentGateway\Settings\Digital_Wallet_Settings::is_google_pay_enabled() ? 'yes' : 'no',
			'apple_merchant_id'   => class_exists('APNMIPaymentGateway\Settings\Digital_Wallet_Settings')
				? \APNMIPaymentGateway\Settings\Digital_Wallet_Settings::get_apple_merchant_id() : '',
			'google_merchant_id'  => class_exists('APNMIPaymentGateway\Settings\Digital_Wallet_Settings')
				? \APNMIPaymentGateway\Settings\Digital_Wallet_Settings::get_google_merchant_id() : '',
			// Google Pay requires country, currency, and price at the top level of CollectJS.configure()
			'country'             => strtoupper( substr( get_option( 'woocommerce_default_country', 'US' ), 0, 2 ) ),
			'currency'            => get_woocommerce_currency(),
			'cart_total'          => WC()->cart ? number_format( (float) WC()->cart->get_total( 'edit' ), 2, '.', '' ) : '0.00',
			// Lets JS re-fetch the live total (coupons/shipping/fees) on 'updated_checkout'
			// instead of being stuck with the snapshot above from initial page load — see
			// nmiRefreshCartTotal() in ap-nmi-unified-integration.js.
			'store_api_cart_url'  => rest_url( 'wc/store/v1/cart' ),
		]
	);

	wp_register_style('ap-nmi-unified-styles', apnmi_get_plugin_dir_url() . 'assets/css/ap-nmi-unified-styles.css', [], apnmi_asset_version( 'assets/css/ap-nmi-unified-styles.css' ));

	// Wallet scripts are included via the unified CollectJS configure in ap-nmi-unified-integration.js
});

// Add the data-tokenization-key attribute to the CollectJS script tag.
// Guard against duplicates: the enterprise plugin (when active) runs its own
// script_loader_tag filter on the same handle. Whichever filter runs first
// adds the attribute; the second one skips.
add_filter('script_loader_tag', function($tag, $handle) {
	if ('nmi-collectjs' !== $handle) {
		return $tag;
	}
	// Already handled (e.g. by the enterprise plugin's filter).
	if (strpos($tag, 'data-tokenization-key') !== false) {
		return $tag;
	}
	$gateway_settings = get_option(AP_NMI_WC_GATEWAY_SETTINGS_ID);
	$apnmi_public_key = \APNMIPaymentGateway\Settings\Environment::public_key(is_array($gateway_settings) ? $gateway_settings : []);
	if (empty($apnmi_public_key)) {
		return $tag;
	}
	// Replace the full src attribute (including any ?ver=... suffix) and inject
	// the tokenization key. Using preg_replace avoids the orphaned-quote bug
	// that str_replace on a partial string produces.
	$tag = preg_replace(
		'|src="https://secure\.nmi\.com/token/Collect\.js[^"]*"|',
		'src="https://secure.nmi.com/token/Collect.js" data-tokenization-key="' . esc_attr($apnmi_public_key) . '"',
		$tag
	);

	// Apple Pay and Google Pay require data-price, data-country, data-currency on
	// the Collect.js script tag so CollectJS can build the PaymentRequest.
	$apple_pay_enabled = class_exists('APNMIPaymentGateway\Settings\Digital_Wallet_Settings')
		&& \APNMIPaymentGateway\Settings\Digital_Wallet_Settings::is_apple_pay_enabled();
	$google_pay_enabled = class_exists('APNMIPaymentGateway\Settings\Digital_Wallet_Settings')
		&& \APNMIPaymentGateway\Settings\Digital_Wallet_Settings::is_google_pay_enabled();
	$wallets_enabled = $apple_pay_enabled || $google_pay_enabled;

	// Both wallets require a secure context. Emitting the wallet attributes over plain
	// HTTP makes CollectJS build wallet fields that can only fail: Google Pay's
	// isReadyToPay throws DEVELOPER_ERROR, and ApplePayFieldFactory logs a domain error
	// as soon as data-field-apple-pay-selector matches an element. Skipping the
	// attributes leaves CollectJS on its unmatched default selector (#applepaybutton),
	// where getApplePayErrors() returns early with no error at all.
	if ( $wallets_enabled && function_exists('is_checkout') && is_checkout() && apnmi_is_secure_request() ) {
		$price    = ( function_exists('WC') && WC()->cart )
			? number_format( (float) WC()->cart->get_total('edit'), 2, '.', '' )
			: '0.00';
		$currency = get_woocommerce_currency();
		$country  = function_exists('WC') && WC()->countries
			? WC()->countries->get_base_country()
			: 'US';

		$extra_attrs = 'data-price="' . esc_attr($price) . '" data-currency="' . esc_attr($currency) . '" data-country="' . esc_attr($country) . '"';

		// Apple Pay's selector can come from either this data attribute or
		// CollectJS.configure({fields:{applePay:{selector}}}) — Config.js reads the
		// data attribute as the default and configure() overrides it. Note the key is
		// camelCase `applePay`; the lowercase `applepay` this integration used to pass
		// was silently ignored, which is why this attribute was added as a workaround.
		// Both now point at the same selector, so they agree.
		if ( $apple_pay_enabled ) {
			$apple_pay_selector = has_block('woocommerce/checkout')
				? '#nmi-apple-pay-button-blocks'
				: '#nmi-apple-pay-express';
			$extra_attrs .= ' data-field-apple-pay-selector="' . esc_attr($apple_pay_selector) . '"';

			// Extra Apple Pay script-tag attributes (attribute name => value), e.g. the
			// recurring-payment attributes the Enterprise add-on supplies when the cart
			// holds a subscription. Names must start with data-field-apple-pay-.
			$apple_pay_attrs = apply_filters('apnmi_collectjs_apple_pay_attributes', [], WC()->cart);
			if ( is_array($apple_pay_attrs) ) {
				foreach ( $apple_pay_attrs as $attr_name => $attr_value ) {
					if ( 0 !== strpos((string) $attr_name, 'data-field-apple-pay-') || ! preg_match('/^[a-z0-9-]+$/', $attr_name) ) {
						continue;
					}
					$extra_attrs .= ' ' . $attr_name . '="' . esc_attr((string) $attr_value) . '"';
				}
			}
		}

		// Same fallback path for Google Pay, and for the same reason: the JS-side
		// CollectJS.configure({fields:{googlePay:{selector}}}) call only fires once
		// window.NMIWalletSupport.canUseGooglePay() passes, which depends on
		// assets/js/nmi-wallet-support.js actually loading. If that script is ever
		// blocked (host-level WAF, ad blocker, etc.) Google Pay silently never
		// configures. This data attribute is read by Config.js directly as the
		// default selector, so it wires up Google Pay independent of that script.
		// configure() still overrides it when the script does load, so both paths
		// agree on the same selector.
		if ( $google_pay_enabled ) {
			$google_pay_selector = has_block('woocommerce/checkout')
				? '#nmi-google-pay-button-blocks'
				: '#nmi-google-pay-express';
			$extra_attrs .= ' data-field-google-pay-selector="' . esc_attr($google_pay_selector) . '"';
		}

		$tag = str_replace(
			'data-tokenization-key=',
			$extra_attrs . ' data-tokenization-key=',
			$tag
		);
	}

	return $tag;
}, 100, 2);

// On checkout pages, grant the Payment Request API (used by Apple Pay / Google Pay)
// to the CollectJS wallet iframe.
// Without this, Safari blocks the payment feature inside the iframe and Apple Pay
// silently fails with "Feature policy 'Payment' check failed".
//
// The origin IS https://collectcheckout.com — confirmed in the Collect.js bundle:
// URLParser.googlePayIFrameRootUrl and URLParser.applePayIFrameRootUrl both return
// that host for every environment except NMI's own internal dev hosts. An earlier
// note in this file claimed the domain was unverified and widened the allowlist to
// `*`; that was wrong, and `*` inside a parenthesised allowlist is not valid
// Permissions-Policy syntax anyway.
add_action('send_headers', function() {
	if ( ! function_exists('is_checkout') || ! is_checkout() ) {
		return;
	}
	// The Payment Request API is only available in a secure context, so there is
	// nothing to grant over plain HTTP.
	if ( ! apnmi_is_secure_request() ) {
		return;
	}
	header('Permissions-Policy: payment=(self "https://collectcheckout.com")');
});