=== Gain Commerce NMI Payment Gateway for WooCommerce ===
Contributors: gaincommerce
Tags: nmi, woocommerce, payment gateway, credit card, checkout
Requires at least: 6.8
Tested up to: 7.1.2
Stable tag: 1.16.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Requires Plugins: woocommerce

Accept credit cards, Apple Pay, and Google Pay with NMI for WooCommerce. Includes PCI compliance, card surcharging, bot defense & HPOS support.

== Description ==

The **Gain Commerce NMI Payment Gateway for WooCommerce** lets you accept credit cards, Apple Pay, and Google Pay seamlessly as the most complete, modern NMI gateway solution for store owners. Engineered specifically for High-Performance Order Storage (HPOS) and WooCommerce Checkout Blocks, it delivers enterprise-grade payment processing that maximizes conversion rates while protecting your store’s bottom line. Whether you are scaling a fast-growing storefront or managing high-volume operations, this plugin provides a smooth, frictionless checkout experience backed by industry-leading security and merchant controls.

Top-tier security is built into the core of every transaction through full PCI-DSS compliance powered by NMI’s Collect.js integration. Sensitive card details are tokenized directly within the customer's browser before reaching your site, ensuring confidential financial data never touches or passes through your WordPress web server. To safeguard your business against malicious activity, the plugin includes advanced bot protection using Google reCAPTCHA v3 and Cloudflare Turnstile. This automated defense blocks card-testing and "card-spinning" attacks before they can flood your gateway and incur unnecessary transaction fees.

Gain Commerce gives you total financial flexibility directly from your WooCommerce dashboard, complete with support for full authorization, capture, refund, and void workflows. To help merchants offset processing costs, built-in credit card surcharging allows you to pass flat-rate or percentage-based processing fees directly to customers, complete with dynamic fee disclosures on the checkout page. You also get granular control over accepted card brands, live card-number highlighting, custom Dynamic Descriptors, and automated AVS/CVV response logging in order notes to combat fraud and streamline dispute resolution.

= Supercharge Your Store with Premium Features =

Unlock advanced recurring revenue models and enterprise tools by upgrading to the Premium Add-on. Premium enables returning customers to securely save their payment credentials for fast, one-click checkouts using stored methods in the NMI Customer Vault. Seamlessly automate subscription billing with full WooCommerce Subscriptions compatibility, accept electronic check transfers through the ACH network, and protect high-risk transactions with 3D Secure 2.0 (3DS2) authentication for complete PSD2/SCA compliance and liability shift.

== Installation ==

1. Upload the `gaincommerce-nmi-payment-gateway-for-woocommerce` folder to your `/wp-content/plugins/` directory, or install the plugin directly through the WordPress Plugins screen.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Navigate to **WooCommerce > Settings > Payments > Gain Commerce NMI Payment Gateway**.
4. Enter your NMI API credentials (Private Security Key and Public Security Key).
5. Configure optional features such as Bot Protection (reCAPTCHA/Turnstile) and Credit Card Surcharging.
6. Select your environment (**Live** or **Test Mode**) and save changes to begin accepting payments.

= Testing Environment Setup =

To test transactions before going live, enable **Test Mode** in the gateway settings and use the following NMI test cards:

* **Test Visa:** 4111 1111 1111 1111
* **Test Mastercard:** 5431 1111 1111 1111
* **Test American Express:** 3411 1111 1111 1111
* **Test Discover:** 6011 0009 9130 0009
* **Expiration Date:** Any valid future date (e.g., 12/28)
* **CVV Code:** Any 3 digits (or 4 digits for American Express)

== Frequently Asked Questions ==

= Does this plugin require a WooCommerce installation? =
Yes. WooCommerce 8.0 or higher must be installed and active on your WordPress site.

= Does this plugin require an active NMI account? =
Yes. An active NMI payment gateway account is required. Contact [Allied Payments](https://www.alliedpayments.com), our preferred provider, to set up your merchant account.

= Is this plugin PCI Compliant? =
Yes. Utilizing NMI's Collect.js script to tokenize payment data in the browser, sensitive credit card numbers never touch or pass through your web server, keeping your store fully PCI-DSS compliant.

= Is an SSL Certificate required? =
Yes. A valid SSL certificate is required on your website to maintain PCI-DSS compliance and ensure end-to-end security during customer checkout.

= Does the free plugin store customer credit card details? =
No. Credit card numbers are tokenized in real time by NMI and are never stored on your WordPress server. Storing cards securely in the NMI Customer Vault for returning customers is available when paired with our Premium Add-on.

= How does credit card surcharging work? =
You can enable surcharging in gateway settings to pass a flat fee or a percentage-based processing charge to your customers at checkout. The fee dynamically updates on the checkout page so customers see a transparent disclosure before placing their order.

= How does bot protection defend against card testing? =
You can supply your own Google reCAPTCHA v3 or Cloudflare Turnstile API keys in the settings. Once enabled, the system automatically checks checkout attempts to block automated card-spinning scripts from testing stolen card lists on your store.

= Where can I get support or integration assistance? =
You can visit our official support portal at [gaincommerce.com/support](https://gaincommerce.com/support) for documentation and help desk assistance.

== System Requirements ==

* Active NMI payment gateway account (via Allied Payments or your merchant account provider)
* WooCommerce version 8.0 or higher
* Valid SSL Certificate (HTTPS)
* PHP version 7.4 or higher
* Fully compatible with WooCommerce HPOS (High-Performance Order Storage) and WooCommerce Checkout Blocks

== External Services ==

This plugin relies on external third-party services to process payments and prevent automated fraud:

* **NMI Payment Gateway (Network Merchants, LLC):** Connects to NMI to securely tokenize card details in the browser via Collect.js before processing transactions. Order and shipping details are sent to NMI for transaction ledger processing.
  * [NMI Terms of Service](https://www.nmi.com/terms-of-service/)
  * [NMI Privacy Policy](https://www.nmi.com/privacy-policy/)

* **Google reCAPTCHA v3 (Optional):** Evaluates checkout traffic to block automated card-testing attacks when enabled by the merchant.
  * [Google Terms of Service](https://policies.google.com/terms)
  * [Google Privacy Policy](https://policies.google.com/privacy)

* **Cloudflare Turnstile (Optional):** Provides CAPTCHA protection against automated card spinning when configured by the merchant.
  * [Cloudflare Privacy Policy](https://www.cloudflare.com/privacypolicy/)

= Source Code & Build Instructions =

The source code for minified assets is available in the [Gain Commerce GitHub Repository](https://github.com/gaincommerce/gaincommerce-nmi-payment-gateway-for-woocommerce/).

Build instructions:
1. Clone the repository.
2. Run `npm install` to install dependencies.
3. Run `npm run build` to generate production assets.

== Screenshots ==

1. WooCommerce Checkout Page layout
2. Gain Commerce/NMI settings page in WooCommerce
3. WooCommerce Order Notes displaying AVS, CVV, Confirmation, and Error codes from NMI.
4. Dynamic Descriptor settings in WooCommerce (when enabled in NMI)

== Changelog ==

= 1.16.5 =
* Add optional Bot Protection setting (Google reCAPTCHA v3 or Cloudflare Turnstile) to help block automated card-testing ("card spinning") attempts at checkout. Disabled by default.
* Add dynamic surcharge label to the Credit Card payment option at checkout — shows "(Includes $X surcharge)" or "(Includes X% surcharge)" based on the configured Processing Fee, updating automatically with the fee setting.
* Rename the "Processing Fee" settings section to "Credit Card Surcharge" with updated description text.

= 1.16.4 =
* Change card processing fee setting to a dropdown: No Processing Fee, Percentage Fee, or Flat Rate Fee.
* Add flat rate processing fee option, in addition to the existing percentage-based fee.
* Add live card-type highlighting at checkout: as the customer types their card number, the accepted-card icons narrow down to the matching brand.
* Improve the Restrict Card Types setting to use a proper multi-select picker with clear "click to remove" tags, and clarify that leaving it empty accepts all card types.
* Fix card processing fee not being applied on the WooCommerce Checkout Block (it previously only appeared on the classic checkout).
* Fix new card entry occasionally resetting mid-checkout on the Checkout Block, caused by the Apple Pay / Google Pay amount sync re-initializing the card fields more often than necessary.

= 1.16.3 =
* Fix extra blank space shown on checkout below the saved payment method option.
* Fix card type icons to display as real card logos instead of text placeholders.
* Fix Apple Pay / Google Pay showing the original cart total after a coupon, shipping change, or fee updated the order total.
* Add optional card processing fee (percentage-based surcharge) for card payments, configurable in gateway settings.
* Improve Apple Pay / Google Pay reliability so wallet payments are still recognized correctly even if a supporting script fails to load.

= 1.16.2 =
* Updated with WordPress Latest Version

= 1.16.1 =
* Fix issue on JS checkout both legacy and block.
* Maintenance

= 1.15.1 =
* Fix issue in NMI timeout

= 1.14.8 =
* Support NMI Digital wallet payment, Google Pay and Apple Pay.

= 1.13.1 =
* Add WooCommerce Subscriptions support for automatic recurring payments. Requires WooCommerce Subscriptions plugin and Premium Add-on.
* Maintenance

= 1.12.0 =
* Fix checkout issue in loading NMI in legacy and block base.
* Fix UI fields in checkout page both in legacy and block base.
* Maintenance.

= 1.11.0 =
* Added support for 3D Secure (3DS) authentication when the Premium Add-on plugin is installed. The free plugin now enables 3DS for enhanced security, but requires the Premium plugin to activate this feature.

= 1.10.0 =
* Fix and replace deprecated reduced_stock_qty to wc_reduce_stock_levels
* Add ability for customers to store payment method for future transactions in card vault by choosing “Save Payment Method” during checkout. Available only in Premium Plugin
* Choose "Saved Payment Method" stores card account in secure PCI-Compliant environment. Customer can replace card in checkout process by choosing “Save Payment Method”.
* Test to latest WooCommerce version 10.4.3

= 1.8.1 =
* Test to latest WordPress 6.9 version.
* Test to latest WooCommerce 10.4.2
* Add Description for premium plugin in readme file.

= 1.8.0 =
* Add Shipping Fields from WooCommerce order to NMI merchants.
* Ability to enable Dynamic Descriptor and pass descriptor data.
* Add AVS/CVV notes in order.
* Add additional order notes as Response code and NMI payment status.

= 1.7.6 =
* Integrate restrict card type in block checkout
* Integrate restrict card type in legacy checkout
* Integrate CollectJS into WC checkout blocks
* Integrate WC blocks
* Add CollectJS to legacy checkout
* WooCommerce Legacy checkout work on NMI
* Add Auth Feature and when changed to order processing or complete then capture
* Add Gateway Class
* Add Logger Class
* Add API class for NMI
* Add API Factory
* Add API Credit Card Sale
* Add API Refund
* Add API Void
* Add API Auth, Capture and Auth + Capture

= 1.0.0 =
* Initial release

== Upgrade Notice ==
= 1.0.0 =
Initial release of Gain Commerce NMI Payment Gateway for WooCommerce plugin.
