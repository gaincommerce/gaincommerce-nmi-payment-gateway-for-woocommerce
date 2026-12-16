<?php
/**
 * Optional decline limit: the last barrier at checkout.
 *
 * After a visitor (same IP address or same billing email) has had X cards declined by NMI within
 * X minutes, checkout is paused for them for a set time. It is OFF by default and the defaults are
 * deliberately high, so NMI's own fraud rules and the bot protection act first.
 *
 * Only real declines count (NMI answered "declined"). Gateway errors, timeouts, token problems and
 * refused billing descriptors never count, so a technical fault cannot lock customers out.
 * Shop managers (manage_woocommerce) are never counted or blocked.
 *
 * Every block is explained: a note on the order, a line in the WooCommerce log, and a list with a
 * one-click Unblock in the NMI settings.
 *
 * @package APNMIPaymentGateway
 */

namespace APNMIPaymentGateway;

if (!defined('ABSPATH')) {
    exit;
}

class Decline_Limit
{
    /** Blocks currently active, for the settings screen: key hash => details. */
    const BLOCKS_OPTION = 'apnmi_decline_blocks';

    const ACTION_UNBLOCK = 'apnmi_decline_unblock';

    const DEFAULT_COUNT  = 10;
    const DEFAULT_WINDOW = 15; // minutes
    const DEFAULT_BLOCK  = 30; // minutes

    public static function init(): void
    {
        add_action('apnmi_payment_declined', [self::class, 'on_declined'], 10, 3);
        add_action('apnmi_after_payment_complete', [self::class, 'on_success'], 10, 1);
        add_action('admin_post_' . self::ACTION_UNBLOCK, [self::class, 'handle_unblock']);
    }

    /* ---------------------------------------------------------------- settings */

    private static function settings(): array
    {
        $settings = get_option(AP_NMI_WC_GATEWAY_SETTINGS_ID, []);
        return is_array($settings) ? $settings : [];
    }

    public static function is_enabled(): bool
    {
        $settings = self::settings();
        return isset($settings['decline_limit_enabled']) && 'yes' === $settings['decline_limit_enabled'];
    }

    /**
     * @return array{count:int,window:int,block:int} Declines, minutes to count them in, minutes to pause.
     */
    public static function limits(): array
    {
        $settings = self::settings();
        $pick = static function ($key, $default, $min) use ($settings) {
            $value = isset($settings[$key]) ? (int) $settings[$key] : 0;
            return $value >= $min ? $value : $default;
        };

        return [
            'count'  => $pick('decline_limit_count', self::DEFAULT_COUNT, 2),
            'window' => $pick('decline_limit_window', self::DEFAULT_WINDOW, 1),
            'block'  => $pick('decline_limit_block', self::DEFAULT_BLOCK, 1),
        ];
    }

    /* ------------------------------------------------------------ who is counted */

    private static function is_exempt(): bool
    {
        return function_exists('current_user_can') && current_user_can('manage_woocommerce');
    }

    private static function client_ip(): string
    {
        $ip = class_exists('WC_Geolocation') ? \WC_Geolocation::get_ip_address() : '';
        return is_string($ip) ? $ip : '';
    }

    /**
     * The identities a decline is counted against.
     *
     * @return array<string,array{type:string,label:string}> hash => details. Only hashes are kept in counters.
     */
    private static function identities(\WC_Order $order): array
    {
        $identities = [];

        $ip = self::client_ip();
        if ('' !== $ip) {
            $identities[wp_hash('ip:' . $ip)] = ['type' => 'ip', 'label' => $ip];
        }

        $email = strtolower(trim((string) $order->get_billing_email()));
        if ('' !== $email && is_email($email)) {
            $identities[wp_hash('email:' . $email)] = ['type' => 'email', 'label' => self::mask_email($email)];
        }

        return $identities;
    }

    private static function mask_email(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (2 !== count($parts)) {
            return '***';
        }
        return substr($parts[0], 0, 1) . '***@' . $parts[1];
    }

    /* ---------------------------------------------------------------- enforcing */

    /**
     * Is this order's visitor paused? Call before charging.
     *
     * @return array{minutes:int,message:string}|null Null when checkout may go ahead.
     */
    public static function check(\WC_Order $order): ?array
    {
        if (!self::is_enabled() || self::is_exempt()) {
            return null;
        }

        $now = time();
        foreach (self::identities($order) as $hash => $who) {
            $until = (int) get_transient('apnmi_dlb_' . $hash);
            if ($until > $now) {
                $minutes = max(1, (int) ceil(($until - $now) / 60));
                $message = sprintf(
                    /* translators: %d: minutes until the shopper can try again */
                    _n(
                        'Too many failed payment attempts. Please try again in about %d minute, or contact the store.',
                        'Too many failed payment attempts. Please try again in about %d minutes, or contact the store.',
                        $minutes,
                        'gaincommerce-nmi-payment-gateway-for-woocommerce'
                    ),
                    $minutes
                );
                /**
                 * Wording shown to the shopper while checkout is paused.
                 *
                 * @param string $message Shopper message.
                 * @param int    $minutes Minutes left.
                 */
                $message = (string) apply_filters('apnmi_decline_limit_message', $message, $minutes);

                Logger::get_instance()->warning('Payment not attempted: checkout is paused by the decline limit', [
                    'order_id'     => $order->get_id(),
                    'blocked_by'   => $who['type'] . ' ' . $who['label'],
                    'minutes_left' => $minutes,
                ]);

                return ['minutes' => $minutes, 'message' => $message];
            }
        }

        return null;
    }

    /**
     * Count a decline. Fires for every failed payment, so only NMI's real "declined" answer counts.
     *
     * @param \WC_Order $order    The order.
     * @param array     $response Standardised gateway response.
     * @param mixed     $code     NMI response code.
     */
    public static function on_declined($order, $response = [], $code = null): void
    {
        if (!$order instanceof \WC_Order || !self::is_enabled() || self::is_exempt()) {
            return;
        }
        if (!is_array($response) || empty($response['declined'])) {
            return; // errors, timeouts, token problems and refused descriptors are not card declines
        }

        $limits = self::limits();
        $now    = time();

        foreach (self::identities($order) as $hash => $who) {
            $key   = 'apnmi_dlc_' . $hash;
            $times = get_transient($key);
            $times = is_array($times) ? $times : [];
            $times = array_values(array_filter($times, static function ($t) use ($now, $limits) {
                return (int) $t > $now - $limits['window'] * MINUTE_IN_SECONDS;
            }));
            $times[] = $now;

            if (count($times) >= $limits['count']) {
                self::block($hash, $who, count($times), $limits, $order);
                delete_transient($key);
            } else {
                set_transient($key, $times, $limits['window'] * MINUTE_IN_SECONDS);
            }
        }
    }

    /** A paid order clears the counters for that visitor (not an existing block). */
    public static function on_success($order): void
    {
        if (!$order instanceof \WC_Order) {
            return;
        }
        foreach (self::identities($order) as $hash => $who) {
            delete_transient('apnmi_dlc_' . $hash);
        }
    }

    private static function block(string $hash, array $who, int $declines, array $limits, \WC_Order $order): void
    {
        $until = time() + $limits['block'] * MINUTE_IN_SECONDS;
        set_transient('apnmi_dlb_' . $hash, $until, $limits['block'] * MINUTE_IN_SECONDS);

        $blocks        = self::active_blocks();
        $blocks[$hash] = [
            'type'     => $who['type'],
            'label'    => $who['label'],
            'until'    => $until,
            'declines' => $declines,
            'window'   => $limits['window'],
        ];
        update_option(self::BLOCKS_OPTION, $blocks, false);

        $note = sprintf(
            /* translators: 1: IP address or masked email, 2: number of declines, 3: minutes counted, 4: minutes paused */
            __('Decline limit reached: %1$s had %2$d declined payments within %3$d minutes. Checkout is paused for them for %4$d minutes. You can unblock them in NMI Settings > Decline Limit.', 'gaincommerce-nmi-payment-gateway-for-woocommerce'),
            $who['type'] . ' ' . $who['label'],
            $declines,
            $limits['window'],
            $limits['block']
        );
        $order->add_order_note($note);

        Logger::get_instance()->warning('Decline limit reached: checkout paused', [
            'blocked'  => $who['type'] . ' ' . $who['label'],
            'declines' => $declines,
            'window'   => $limits['window'] . ' minutes',
            'pause'    => $limits['block'] . ' minutes',
        ]);
    }

    /** Active blocks, expired ones dropped. */
    private static function active_blocks(): array
    {
        $blocks = get_option(self::BLOCKS_OPTION, []);
        if (!is_array($blocks)) {
            return [];
        }
        $now = time();
        foreach ($blocks as $hash => $info) {
            if (!is_array($info) || (int) ($info['until'] ?? 0) <= $now) {
                unset($blocks[$hash]);
            }
        }
        return $blocks;
    }

    /* ------------------------------------------------------------ settings screen */

    /** HTML for the settings screen: who is paused now, with Unblock. Admin only. */
    public static function status_html(): string
    {
        if (!is_admin()) {
            return '';
        }

        $blocks = self::active_blocks();
        if (!$blocks) {
            return '<p><em>' . esc_html__('Nobody is paused right now.', 'gaincommerce-nmi-payment-gateway-for-woocommerce') . '</em></p>';
        }

        $now  = time();
        $html = '<table class="widefat striped" style="max-width:720px"><thead><tr>'
            . '<th>' . esc_html__('Who', 'gaincommerce-nmi-payment-gateway-for-woocommerce') . '</th>'
            . '<th>' . esc_html__('Declines', 'gaincommerce-nmi-payment-gateway-for-woocommerce') . '</th>'
            . '<th>' . esc_html__('Paused for', 'gaincommerce-nmi-payment-gateway-for-woocommerce') . '</th>'
            . '<th></th></tr></thead><tbody>';

        foreach ($blocks as $hash => $info) {
            $minutes = max(1, (int) ceil(((int) $info['until'] - $now) / 60));
            $url     = wp_nonce_url(
                admin_url('admin-post.php?action=' . self::ACTION_UNBLOCK . '&key=' . rawurlencode((string) $hash)),
                self::ACTION_UNBLOCK . '_' . $hash
            );
            $html .= '<tr><td>' . esc_html(strtoupper((string) $info['type']) . ' ' . (string) $info['label']) . '</td>'
                . '<td>' . esc_html((int) $info['declines'] . ' / ' . (int) $info['window'] . ' min') . '</td>'
                . '<td>' . esc_html(sprintf(
                    /* translators: %d: minutes left */
                    _n('%d more minute', '%d more minutes', $minutes, 'gaincommerce-nmi-payment-gateway-for-woocommerce'),
                    $minutes
                )) . '</td>'
                . '<td><a class="button" href="' . esc_url($url) . '">' . esc_html__('Unblock', 'gaincommerce-nmi-payment-gateway-for-woocommerce') . '</a></td></tr>';
        }

        $all = wp_nonce_url(
            admin_url('admin-post.php?action=' . self::ACTION_UNBLOCK . '&key=all'),
            self::ACTION_UNBLOCK . '_all'
        );
        $html .= '</tbody></table><p><a class="button" href="' . esc_url($all) . '">'
            . esc_html__('Unblock everyone', 'gaincommerce-nmi-payment-gateway-for-woocommerce') . '</a></p>';

        return $html;
    }

    public static function handle_unblock(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have permission to do this.', 'gaincommerce-nmi-payment-gateway-for-woocommerce'), '', ['response' => 403]);
        }

        $key = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
        check_admin_referer(self::ACTION_UNBLOCK . '_' . $key);

        $blocks = self::active_blocks();
        if ('all' === $key) {
            foreach (array_keys($blocks) as $hash) {
                delete_transient('apnmi_dlb_' . $hash);
                delete_transient('apnmi_dlc_' . $hash);
            }
            $blocks = [];
        } elseif (isset($blocks[$key])) {
            delete_transient('apnmi_dlb_' . $key);
            delete_transient('apnmi_dlc_' . $key);
            unset($blocks[$key]);
        }
        update_option(self::BLOCKS_OPTION, $blocks, false);

        wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url('admin.php?page=wc-settings'));
        exit;
    }
}
