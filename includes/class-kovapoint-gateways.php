<?php
/**
 * KovaPoint Direct Payment Gateways & REST Webhooks
 *
 * Allows WordPress merchants to accept instant wallet top-ups directly via
 * Paystack, Flutterwave, or Monnify using their own merchant API keys,
 * completely independent of WooCommerce.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Gateways {

    const SUPPORTED = array('paystack', 'flutterwave', 'monnify', 'payvessel');

    /**
     * Default PayVessel server IPs when optional webhook IP allowlisting is enabled.
     */
    const PAYVESSEL_DEFAULT_IPS = array('3.255.23.38', '162.246.254.36');

    /**
     * Register REST API webhooks, PayVessel checkout modal page, and return URL callback listener.
     */
    public static function init() {
        add_action('rest_api_init', array(__CLASS__, 'register_webhook_routes'));
        add_action('template_redirect', array(__CLASS__, 'handle_payvessel_checkout_page'), 5);
        add_action('template_redirect', array(__CLASS__, 'handle_checkout_callback'), 10);
    }

    /**
     * Derive a sanitized domain slug from the site's current URL host.
     *
     * @return string
     */
    public static function derive_domain_slug() {
        $host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
        $host = preg_replace('/^www\./i', '', $host);
        $slug = sanitize_title(str_replace('.', '-', $host));
        if (empty($slug) || 'kovapoint' === $slug) {
            $slug = 'site-wallet';
        }
        return $slug;
    }

    /**
     * Return the stored white-label REST namespace slug (locked on first setup).
     *
     * @return string
     */
    public static function get_webhook_namespace() {
        $stored = sanitize_title((string) get_option('kovapoint_webhook_namespace', ''));
        if (! empty($stored) && 'kovapoint' !== $stored) {
            return $stored;
        }
        $slug = self::derive_domain_slug();
        update_option('kovapoint_webhook_namespace', $slug, false);
        return $slug;
    }

    /**
     * Return the full white-label REST webhook URL for a payment gateway.
     *
     * @param string $gateway Gateway slug (paystack|flutterwave|monnify).
     * @return string
     */
    public static function get_webhook_url($gateway) {
        return rest_url(self::get_webhook_namespace() . '/v1/webhooks/' . sanitize_key($gateway));
    }

    /**
     * Register public webhook endpoints for Paystack, Flutterwave & Monnify.
     */
    public static function register_webhook_routes() {
        $namespace = self::get_webhook_namespace() . '/v1';
        foreach (self::SUPPORTED as $gw) {
            register_rest_route($namespace, '/webhooks/' . $gw, array(
                'methods'             => 'POST',
                'callback'            => function ($request) use ($gw) {
                    return self::handle_webhook($gw, $request);
                },
                'permission_callback' => '__return_true',
            ));
        }
    }

    /**
     * Retrieve normalized configuration for a given payment gateway.
     *
     * @param string $gateway Gateway slug.
     * @return array<string, mixed>
     */
    public static function get_gateway_config($gateway) {
        $gw      = sanitize_key($gateway);
        $stored  = get_option('kovapoint_payment_gateways', array());
        $gw_data = is_array($stored) && isset($stored[$gw]) && is_array($stored[$gw]) ? $stored[$gw] : array();

        $defaults = array(
            'enabled'              => false,
            'mode'                 => 'test',
            'public_key'           => '',
            'secret_key'           => '',
            'api_key'              => '',
            'contract_code'        => '',
            'secret_hash'          => '',
            'enforce_ip_allowlist' => false,
            'allowed_ips'          => '3.255.23.38,162.246.254.36',
        );

        $cfg = wp_parse_args($gw_data, $defaults);
        $cfg['enabled'] = ! empty($cfg['enabled']);
        return $cfg;
    }

    /**
     * Return enabled gateways with display metadata for frontend dropdowns.
     *
     * @return array<string, string> Keyed by slug => friendly label.
     */
    public static function get_enabled_gateways() {
        $labels = array(
            'paystack'    => __('Paystack (Card / Bank / USSD)', 'kovapoint-vtu'),
            'flutterwave' => __('Flutterwave (Card / Bank Transfer)', 'kovapoint-vtu'),
            'monnify'     => __('Monnify (Card / USSD / Bank)', 'kovapoint-vtu'),
            'payvessel'   => __('PayVessel (Card / Bank Transfer)', 'kovapoint-vtu'),
        );

        $active = array();
        foreach (self::SUPPORTED as $gw) {
            $cfg = self::get_gateway_config($gw);
            if (! $cfg['enabled']) {
                continue;
            }
            if ('monnify' === $gw && ! empty($cfg['api_key']) && ! empty($cfg['secret_key']) && ! empty($cfg['contract_code'])) {
                $active[$gw] = $labels[$gw];
            } elseif ('payvessel' === $gw && ! empty($cfg['api_key']) && ! empty($cfg['secret_key'])) {
                $active[$gw] = $labels[$gw];
            } elseif (! in_array($gw, array('monnify', 'payvessel'), true) && ! empty($cfg['secret_key'])) {
                $active[$gw] = $labels[$gw];
            }
        }

        return $active;
    }

    /**
     * Return Auto Wallet (Dedicated Virtual Account) transaction fee settings.
     *
     * @return array{type: string, value: float, apply_vat: bool}
     */
    public static function get_dva_fee_config() {
        $type      = sanitize_key((string) get_option('kovapoint_dva_fee_type', 'none'));
        $value     = max(0.0, floatval(get_option('kovapoint_dva_fee_value', 0)));
        $apply_vat = 'yes' === get_option('kovapoint_dva_apply_vat', 'yes');
        if (! in_array($type, array('none', 'fixed', 'percent'), true) || $value <= 0) {
            return array('type' => 'none', 'value' => 0.0, 'apply_vat' => $apply_vat);
        }
        return array('type' => $type, 'value' => round($value, 2), 'apply_vat' => $apply_vat);
    }

    /**
     * Compute Auto Wallet deposit fee + optional 7.5% VAT in Naira for a given transfer amount.
     *
     * @param float $amount Gross deposit amount.
     * @return float
     */
    public static function calculate_dva_fee($amount) {
        $amount = max(0.0, floatval($amount));
        $cfg    = self::get_dva_fee_config();
        $base   = 0.0;
        if ('fixed' === $cfg['type']) {
            $base = min($amount, $cfg['value']);
        } elseif ('percent' === $cfg['type']) {
            $base = round($amount * ($cfg['value'] / 100), 2);
        }
        if ($base <= 0) {
            return 0.0;
        }
        $vat = $cfg['apply_vat'] ? round($base * 0.075, 2) : 0.0;
        return round(min($amount, $base + $vat), 2);
    }

    /**
     * Format badge text for Auto Wallet deposit fee display.
     *
     * @return string
     */
    public static function get_dva_fee_badge_label() {
        $cfg = self::get_dva_fee_config();
        $vat_suffix = $cfg['apply_vat'] ? ' + 7.5% VAT' : '';
        if ('fixed' === $cfg['type']) {
            /* translators: %1$s: fee amount, %2$s: optional VAT suffix */
            return sprintf(__('₦%1$s%2$s Deposit Fee', 'kovapoint-vtu'), number_format($cfg['value'], 0), $vat_suffix);
        }
        if ('percent' === $cfg['type']) {
            /* translators: %1$s: fee rate, %2$s: optional VAT suffix */
            return sprintf(__('%1$s%%%2$s Deposit Fee', 'kovapoint-vtu'), rtrim(rtrim(number_format($cfg['value'], 2), '0'), '.'), $vat_suffix);
        }
        return __('Zero Fee Instant', 'kovapoint-vtu');
    }

    /**
     * Compute card/online gateway fee + 7.5% Nigeria VAT on fee for wallet top-ups.
     *
     * @param float  $principal Desired wallet credit in Naira.
     * @param string $gateway   paystack|flutterwave|monnify.
     * @return array{principal_amount: float, gateway_fee: float, gateway_fee_vat: float, total_surcharge: float, total_charged: float, mode: string}
     */
    public static function calculate_gateway_deposit_breakdown($principal, $gateway) {
        $principal = round(max(0.0, floatval($principal)), 2);
        $gw        = sanitize_key($gateway);
        $mode      = get_option('kovapoint_gateway_fee_mode', 'customer_pays');

        if ('customer_pays' !== $mode || $principal <= 0) {
            return array(
                'principal_amount' => $principal,
                'gateway_fee'      => 0.0,
                'gateway_fee_vat'  => 0.0,
                'total_surcharge'  => 0.0,
                'total_charged'    => $principal,
                'mode'             => 'absorb',
            );
        }

        $schedules = array(
            'flutterwave' => array('rate' => 0.02,  'flat' => 0.0,   'waive_below' => 0.0,    'cap' => null),
            'paystack'    => array('rate' => 0.015, 'flat' => 100.0, 'waive_below' => 2500.0, 'cap' => 2000.0),
            'monnify'     => array('rate' => 0.015, 'flat' => 0.0,   'waive_below' => 0.0,    'cap' => 2000.0),
            'payvessel'   => array('rate' => 0.015, 'flat' => 0.0,   'waive_below' => 0.0,    'cap' => 2000.0),
        );
        $s         = $schedules[$gw] ?? $schedules['paystack'];
        $vat_mult  = 1.075;
        $eff_rate  = $s['rate'] * $vat_mult;
        $flat_now  = ($s['waive_below'] > 0 && $principal < $s['waive_below']) ? 0.0 : $s['flat'];
        $total     = round(($principal + ($flat_now * $vat_mult)) / (1.0 - $eff_rate), 2);

        if ($s['waive_below'] > 0 && $principal < $s['waive_below'] && $total >= $s['waive_below']) {
            $total = round(($principal + ($s['flat'] * $vat_mult)) / (1.0 - $eff_rate), 2);
        }

        $surcharge = round($total - $principal, 2);
        if (null !== $s['cap'] && $surcharge > round($s['cap'] * $vat_mult, 2)) {
            $surcharge = round($s['cap'] * $vat_mult, 2);
            $total     = round($principal + $surcharge, 2);
        }

        $fee = round($surcharge / $vat_mult, 2);
        $vat = round($surcharge - $fee, 2);

        return array(
            'principal_amount' => $principal,
            'gateway_fee'      => $fee,
            'gateway_fee_vat'  => $vat,
            'total_surcharge'  => $surcharge,
            'total_charged'    => $total,
            'mode'             => 'customer_pays',
        );
    }

    /**
     * Compute optional 7.5% Output VAT breakdown on digital sales.
     *
     * @param float $base_price Base product/service price.
     * @return array{vat_enabled: bool, pricing_mode: string, subtotal: float, vat_amount: float, total: float}
     */
    public static function calculate_output_vat($base_price) {
        $price   = round(max(0.0, floatval($base_price)), 2);
        $enabled = 'yes' === get_option('kovapoint_vat_enabled', 'no');
        $mode    = 'inclusive' === get_option('kovapoint_vat_pricing_mode', 'exclusive') ? 'inclusive' : 'exclusive';

        if (! $enabled || $price <= 0) {
            return array('vat_enabled' => false, 'pricing_mode' => $mode, 'subtotal' => $price, 'vat_amount' => 0.0, 'total' => $price);
        }

        if ('inclusive' === $mode) {
            $subtotal = round($price / 1.075, 2);
            return array('vat_enabled' => true, 'pricing_mode' => 'inclusive', 'subtotal' => $subtotal, 'vat_amount' => round($price - $subtotal, 2), 'total' => $price);
        }

        $vat = round($price * 0.075, 2);
        return array('vat_enabled' => true, 'pricing_mode' => 'exclusive', 'subtotal' => $price, 'vat_amount' => $vat, 'total' => round($price + $vat, 2));
    }

    /**
     * Get the Monnify API base URL for test (sandbox) or live mode.
     *
     * @param array $cfg Monnify configuration.
     * @return string
     */
    public static function get_monnify_base_url($cfg) {
        return ('live' === ($cfg['mode'] ?? 'test')) ? 'https://api.monnify.com' : 'https://sandbox.monnify.com';
    }

    /**
     * Get the PayVessel API base URL for test (sandbox) or live mode.
     *
     * @param array $cfg PayVessel configuration.
     * @return string
     */
    public static function get_payvessel_base_url($cfg) {
        return ('live' === ($cfg['mode'] ?? 'test')) ? 'https://api.payvessel.com' : 'https://sandbox.payvessel.com';
    }

    /**
     * Render hosted PayVessel checkout modal page when triggered by a signed reference link.
     */
    public static function handle_payvessel_checkout_page() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below using HMAC token over reference + wp_salt.
        if (empty($_GET['kovapoint_payvessel_checkout']) || empty($_GET['sig'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Validated with hash_equals below.
        $ref = sanitize_text_field(wp_unslash($_GET['kovapoint_payvessel_checkout']));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Validated with hash_equals below.
        $sig = sanitize_text_field(wp_unslash($_GET['sig']));
        $expected = hash_hmac('sha256', $ref, wp_salt('auth'));

        if (! hash_equals($expected, $sig)) {
            wp_die(esc_html__('Invalid checkout link signature.', 'kovapoint-vtu'), 403);
        }

        $session = get_transient('kovapoint_pv_checkout_' . md5($ref));
        if (! is_array($session) || empty($session['hosted_url'])) {
            wp_die(esc_html__('This PayVessel checkout session has expired. Please start again.', 'kovapoint-vtu'), 404);
        }

        status_header(200);
        nocache_headers();
        wp_enqueue_style(
            'kovapoint-payvessel-css',
            KOVAPOINT_VTU_URL . 'assets/css/kovapoint-payvessel.css',
            array(),
            KOVAPOINT_VTU_VERSION
        );
        wp_enqueue_script(
            'kovapoint-payvessel-checkout',
            KOVAPOINT_VTU_URL . 'assets/js/kovapoint-payvessel.js',
            array(),
            KOVAPOINT_VTU_VERSION,
            true
        );
        wp_localize_script('kovapoint-payvessel-checkout', 'kovapointPayVesselConfig', $session);
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?php echo esc_html(($session['biz_name'] ?? 'KovaPoint') . ' Checkout'); ?></title>
            <?php wp_print_styles('kovapoint-payvessel-css'); ?>
        </head>
        <body>
            <div class="card">
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:#047857;">PayVessel Secure Checkout</div>
                <div class="amt">&#8358;<?php echo esc_html(number_format((float) $session['amount'], 2)); ?></div>
                <p style="font-size:12.5px;color:#64748b;margin:0 0 18px;"><?php echo esc_html($session['description']); ?><br><small>Ref: <?php echo esc_html($session['reference']); ?></small></p>
                <div id="kp-pv-status" style="font-size:12px;color:#475569;margin-bottom:14px;">Launching PayVessel Card &amp; Bank Transfer modal&hellip;</div>
                <button type="button" id="kp-pv-launch-btn" class="btn">Open Payment Modal</button>
                <a href="<?php echo esc_url($session['hosted_url']); ?>" class="btn2" style="margin-bottom:8px;">Open PayVessel Hosted Page</a>
                <a href="<?php echo esc_url($session['callback_url']); ?>" class="btn2">I Have Paid / Verify &amp; Return</a>
            </div>
            <div id="kp-pv-modal-wrap" class="pv-overlay" style="display:none;">
                <div class="pv-frame-shell">
                    <iframe id="kp-pv-frame" title="PayVessel Checkout" allow="clipboard-read; clipboard-write"></iframe>
                </div>
            </div>
            <?php wp_print_scripts('kovapoint-payvessel-checkout'); ?>
        </body>
        </html>
        <?php
        exit;
    }

    /**
     * Obtain a short-lived Monnify OAuth bearer token.
     *
     * @param array $cfg Monnify configuration.
     * @return string|WP_Error
     */
    public static function get_monnify_access_token($cfg) {
        $cache_key = 'kovapoint_mnf_tok_' . md5(($cfg['api_key'] ?? '') . '|' . ($cfg['mode'] ?? 'test'));
        $cached    = get_transient($cache_key);
        if (! empty($cached)) {
            return $cached;
        }

        $auth = base64_encode(trim($cfg['api_key']) . ':' . trim($cfg['secret_key']));
        $res  = wp_remote_post(self::get_monnify_base_url($cfg) . '/api/v1/auth/login', array(
            'timeout' => 20,
            'headers' => array(
                'Authorization' => 'Basic ' . $auth,
                'Content-Type'  => 'application/json',
            ),
        ));

        if (is_wp_error($res)) {
            return $res;
        }

        $body = json_decode(wp_remote_retrieve_body($res), true);
        $tok  = $body['responseBody']['accessToken'] ?? '';
        if (empty($tok)) {
            return new WP_Error('monnify_auth_failed', $body['responseMessage'] ?? __('Could not authenticate with Monnify.', 'kovapoint-vtu'));
        }

        set_transient($cache_key, $tok, 45 * MINUTE_IN_SECONDS);
        return $tok;
    }

    /**
     * Initialize a direct gateway checkout session for customer wallet deposit or local marketplace escrow.
     *
     * @param int    $user_id    WordPress User ID.
     * @param string $gateway    paystack|flutterwave|monnify.
     * @param float  $amount     Amount in NGN.
     * @param string $return_url Frontend page URL to return to after payment.
     * @param array  $options    Optional overrides (purpose, description, service_code, metadata).
     * @return array{success: bool, checkout_url?: string, reference?: string, message?: string}
     */
    public static function initialize_checkout($user_id, $gateway, $amount, $return_url = '', $options = array()) {
        global $wpdb;

        $user_id = absint($user_id);
        $gw      = sanitize_key($gateway);
        $amount  = round(floatval($amount), 2);
        $enabled = self::get_enabled_gateways();
        $purpose = sanitize_key($options['purpose'] ?? 'wallet_funding');

        if (! $user_id) {
            return array('success' => false, 'message' => __('Authentication required.', 'kovapoint-vtu'));
        }
        if (! isset($enabled[$gw])) {
            return array('success' => false, 'message' => __('Selected payment gateway is not enabled on this storefront.', 'kovapoint-vtu'));
        }
        if ($amount < 100 || $amount > 5000000) {
            return array('success' => false, 'message' => __('Amount must be between ₦100 and ₦5,000,000.', 'kovapoint-vtu'));
        }

        $user = get_userdata($user_id);
        if (! $user || empty($user->user_email)) {
            return array('success' => false, 'message' => __('Customer email address is required for online payment.', 'kovapoint-vtu'));
        }

        if (empty($return_url)) {
            $return_url = home_url('/');
        }
        $return_url = esc_url_raw($return_url);
        $callback_url = add_query_arg(array(
            'kovapoint_topup_callback' => '1',
            'gateway'                  => $gw,
        ), $return_url);

        $prefix_map = array('paystack' => 'KPV_PS_', 'flutterwave' => 'KPV_FLW_', 'monnify' => 'KPV_MNF_', 'payvessel' => 'KPV_PVL_');
        $reference  = ($prefix_map[$gw] ?? 'KPV_') . strtoupper(wp_generate_password(12, false));
        $biz_name   = kovapoint_business_name();
        $cfg        = self::get_gateway_config($gw);

        $fee_breakdown = ('marketplace_escrow' === $purpose)
            ? array('principal_amount' => $amount, 'gateway_fee' => 0.0, 'gateway_fee_vat' => 0.0, 'total_surcharge' => 0.0, 'total_charged' => $amount, 'mode' => 'absorb')
            : self::calculate_gateway_deposit_breakdown($amount, $gw);
        $charge_amount = $fee_breakdown['total_charged'];

        $checkout_url = '';
        if ('paystack' === $gw) {
            $res = wp_remote_post('https://api.paystack.co/transaction/initialize', array(
                'timeout' => 25,
                'headers' => array(
                    'Authorization' => 'Bearer ' . trim($cfg['secret_key']),
                    'Content-Type'  => 'application/json',
                ),
                'body' => wp_json_encode(array(
                    'email'        => $user->user_email,
                    'amount'       => (int) round($charge_amount * 100),
                    'reference'    => $reference,
                    'callback_url' => $callback_url,
                    'metadata'     => array(
                        'user_id'   => $user_id,
                        'site_name' => $biz_name,
                        'purpose'   => $purpose,
                        'net_credit' => $amount,
                    ),
                )),
            ));

            if (is_wp_error($res)) {
                return array('success' => false, 'message' => $res->get_error_message());
            }
            $body = json_decode(wp_remote_retrieve_body($res), true);
            if (empty($body['status']) || empty($body['data']['authorization_url'])) {
                return array('success' => false, 'message' => $body['message'] ?? __('Paystack initialization failed.', 'kovapoint-vtu'));
            }
            $checkout_url = $body['data']['authorization_url'];
        } elseif ('flutterwave' === $gw) {
            $res = wp_remote_post('https://api.flutterwave.com/v3/payments', array(
                'timeout' => 25,
                'headers' => array(
                    'Authorization' => 'Bearer ' . trim($cfg['secret_key']),
                    'Content-Type'  => 'application/json',
                ),
                'body' => wp_json_encode(array(
                    'tx_ref'       => $reference,
                    'amount'       => $charge_amount,
                    'currency'     => 'NGN',
                    'redirect_url' => $callback_url,
                    'customer'     => array(
                        'email' => $user->user_email,
                        'name'  => $user->display_name ?: $user->user_login,
                    ),
                    'customizations' => array(
                        'title'       => $biz_name . ' ' . ('marketplace_escrow' === $purpose ? __('Marketplace Escrow', 'kovapoint-vtu') : __('Wallet Funding', 'kovapoint-vtu')),
                        'description' => sanitize_text_field($options['description'] ?? __('Instant online payment', 'kovapoint-vtu')),
                    ),
                    'meta' => array(
                        'user_id'    => $user_id,
                        'purpose'    => $purpose,
                        'net_credit' => $amount,
                    ),
                )),
            ));

            if (is_wp_error($res)) {
                return array('success' => false, 'message' => $res->get_error_message());
            }
            $body = json_decode(wp_remote_retrieve_body($res), true);
            if ('success' !== ($body['status'] ?? '') || empty($body['data']['link'])) {
                return array('success' => false, 'message' => $body['message'] ?? __('Flutterwave initialization failed.', 'kovapoint-vtu'));
            }
            $checkout_url = $body['data']['link'];
        } elseif ('monnify' === $gw) {
            $token = self::get_monnify_access_token($cfg);
            if (is_wp_error($token)) {
                return array('success' => false, 'message' => $token->get_error_message());
            }

            $res = wp_remote_post(self::get_monnify_base_url($cfg) . '/api/v1/merchant/transactions/init-transaction', array(
                'timeout' => 25,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                ),
                'body' => wp_json_encode(array(
                    'amount'             => $charge_amount,
                    'customerName'       => $user->display_name ?: $user->user_login,
                    'customerEmail'      => $user->user_email,
                    'paymentReference'   => $reference,
                    'paymentDescription' => sanitize_text_field($options['description'] ?? ($biz_name . ' Wallet Top-up')),
                    'currencyCode'       => 'NGN',
                    'contractCode'       => trim($cfg['contract_code']),
                    'redirectUrl'        => $callback_url,
                    'paymentMethods'     => array('CARD', 'ACCOUNT_TRANSFER', 'USSD'),
                    'metaData'           => array(
                        'user_id'    => (string) $user_id,
                        'purpose'    => $purpose,
                        'net_credit' => (string) $amount,
                    ),
                )),
            ));

            if (is_wp_error($res)) {
                return array('success' => false, 'message' => $res->get_error_message());
            }
            $body = json_decode(wp_remote_retrieve_body($res), true);
            if (empty($body['requestSuccessful']) || empty($body['responseBody']['checkoutUrl'])) {
                return array('success' => false, 'message' => $body['responseMessage'] ?? __('Monnify initialization failed.', 'kovapoint-vtu'));
            }
            $checkout_url = $body['responseBody']['checkoutUrl'];
        } elseif ('payvessel' === $gw) {
            if (empty($cfg['api_key']) || empty($cfg['secret_key'])) {
                return array('success' => false, 'message' => __('PayVessel API key and secret key are not configured.', 'kovapoint-vtu'));
            }
            $pv_callback = add_query_arg('reference', $reference, $callback_url);
            $phone       = sanitize_text_field((string) get_user_meta($user_id, 'billing_phone', true));
            $init_res    = wp_remote_post(self::get_payvessel_base_url($cfg) . '/pms/checkout/initialize/', array(
                'timeout' => 25,
                'headers' => array(
                    'api-key'      => trim($cfg['api_key']),
                    'Content-Type' => 'application/json',
                ),
                'body' => wp_json_encode(array(
                    'customer_email'        => $user->user_email,
                    'customer_phone_number' => $phone ?: '08000000000',
                    'customer_name'         => $user->display_name ?: $user->user_login,
                    'amount'                => (string) round($charge_amount, 2),
                    'currency'              => 'NGN',
                    'channels'              => array('CARD', 'BANK_TRANSFER'),
                    'reference'             => $reference,
                    'metadata'              => array(
                        'user_id'   => $user_id,
                        'reference' => $reference,
                    ),
                )),
            ));

            if (is_wp_error($init_res)) {
                return array('success' => false, 'message' => $init_res->get_error_message());
            }
            $body        = json_decode(wp_remote_retrieve_body($init_res), true);
            $access_code = sanitize_text_field((string) ($body['data']['access_code'] ?? ''));
            if (empty($body['success']) && empty($access_code)) {
                return array('success' => false, 'message' => $body['message'] ?? __('PayVessel initialization failed.', 'kovapoint-vtu'));
            }
            if (empty($access_code)) {
                return array('success' => false, 'message' => __('PayVessel did not return a valid checkout access code.', 'kovapoint-vtu'));
            }

            $pv_session = array(
                'reference'    => $reference,
                'amount'       => round($charge_amount, 2),
                'hosted_url'   => 'https://checkout.payvessel.com/' . rawurlencode($access_code),
                'description'  => sanitize_text_field($options['description'] ?? ($biz_name . ' Wallet Top-up')),
                'biz_name'     => $biz_name,
                'callback_url' => $pv_callback,
            );
            set_transient('kovapoint_pv_checkout_' . md5($reference), $pv_session, 6 * HOUR_IN_SECONDS);
            $checkout_url = add_query_arg(
                array(
                    'kovapoint_payvessel_checkout' => $reference,
                    'sig'                          => hash_hmac('sha256', $reference, wp_salt('auth')),
                ),
                home_url('/')
            );
        }

        // Persist pending checkout row for strict idempotent settlement
        $wallet  = kovapoint_wallet()->get_wallet($user_id);
        $balance = $wallet ? (float) $wallet->balance : 0.00;
        $tx_tbl  = $wpdb->prefix . 'kovapoint_transactions';
        $meta    = array_merge(
            is_array($options['metadata'] ?? null) ? $options['metadata'] : array(),
            array(
                'gateway'       => $gw,
                'purpose'       => $purpose,
                'return_url'    => $return_url,
                'fee_breakdown' => $fee_breakdown,
            )
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table query requiring live uncached data.
        $wpdb->insert(
            $tx_tbl,
            array(
                'user_id'        => $user_id,
                'reference'      => $reference,
                'type'           => 'credit',
                'service_code'   => sanitize_key($options['service_code'] ?? 'wallet_funding'),
                'description'    => sanitize_text_field($options['description'] ?? sprintf('%s Wallet Top-up (%s)', $biz_name, ucfirst($gw))),
                'amount'         => $amount,
                'fee'            => $fee_breakdown['total_surcharge'],
                'balance_before' => $balance,
                'balance_after'  => $balance,
                'status'         => 'pending',
                'channel'        => $gw,
                'metadata'       => wp_json_encode($meta),
                'created_at'     => current_time('mysql'),
            ),
            array('%d', '%s', '%s', '%s', '%s', '%f', '%f', '%f', '%f', '%s', '%s', '%s', '%s')
        );

        return array(
            'success'       => true,
            'checkout_url'  => $checkout_url,
            'reference'     => $reference,
            'fee_breakdown' => $fee_breakdown,
        );
    }

    /**
     * Server-side verification & atomic wallet credit for a pending online checkout transaction.
     *
     * @param string $gateway     paystack|flutterwave|monnify.
     * @param string $reference   Internal transaction reference.
     * @param string $external_id Optional gateway transaction ID (Flutterwave).
     * @return array{success: bool, message: string, amount?: float}
     */
    public static function verify_and_credit_checkout($gateway, $reference, $external_id = '') {
        global $wpdb;

        $gw        = sanitize_key($gateway);
        $reference = sanitize_text_field($reference);
        if (empty($reference) || ! in_array($gw, self::SUPPORTED, true)) {
            return array('success' => false, 'message' => __('Invalid payment verification parameters.', 'kovapoint-vtu'));
        }

        $tx_tbl = $wpdb->prefix . 'kovapoint_transactions';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $tx     = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}kovapoint_transactions WHERE reference = %s LIMIT 1", $reference));

        if (! $tx) {
            return array('success' => false, 'message' => __('Deposit transaction record not found.', 'kovapoint-vtu'));
        }

        if ('successful' === $tx->status) {
            return array(
                'success' => true,
                'amount'  => (float) $tx->amount,
                /* translators: %s: value (Wallet credited with ₦%s.) */
                'message' => sprintf(__('Wallet credited with ₦%s.', 'kovapoint-vtu'), number_format((float) $tx->amount, 2)),
            );
        }

        $cfg         = self::get_gateway_config($gw);
        $paid        = false;
        $paid_amount = 0.0;

        if ('paystack' === $gw) {
            $res = wp_remote_get('https://api.paystack.co/transaction/verify/' . rawurlencode($reference), array(
                'timeout' => 20,
                'headers' => array('Authorization' => 'Bearer ' . trim($cfg['secret_key'])),
            ));
            if (! is_wp_error($res)) {
                $body = json_decode(wp_remote_retrieve_body($res), true);
                if (! empty($body['status']) && 'success' === ($body['data']['status'] ?? '') && 'NGN' === strtoupper($body['data']['currency'] ?? 'NGN')) {
                    $paid        = true;
                    $paid_amount = round(((float) ($body['data']['amount'] ?? 0)) / 100, 2);
                }
            }
        } elseif ('flutterwave' === $gw) {
            $endpoint = ! empty($external_id)
                ? 'https://api.flutterwave.com/v3/transactions/' . rawurlencode($external_id) . '/verify'
                : 'https://api.flutterwave.com/v3/transactions/verify_by_reference?tx_ref=' . rawurlencode($reference);
            $res = wp_remote_get($endpoint, array(
                'timeout' => 20,
                'headers' => array('Authorization' => 'Bearer ' . trim($cfg['secret_key'])),
            ));
            if (! is_wp_error($res)) {
                $body = json_decode(wp_remote_retrieve_body($res), true);
                if ('success' === ($body['status'] ?? '') && 'successful' === ($body['data']['status'] ?? '') && 'NGN' === strtoupper($body['data']['currency'] ?? 'NGN')) {
                    if (($body['data']['tx_ref'] ?? $reference) === $reference) {
                        $paid        = true;
                        $paid_amount = round((float) ($body['data']['amount'] ?? 0), 2);
                    }
                }
            }
        } elseif ('monnify' === $gw) {
            $token = self::get_monnify_access_token($cfg);
            if (! is_wp_error($token)) {
                $res = wp_remote_get(self::get_monnify_base_url($cfg) . '/api/v2/transactions/' . rawurlencode($reference), array(
                    'timeout' => 20,
                    'headers' => array('Authorization' => 'Bearer ' . $token),
                ));
                if (! is_wp_error($res)) {
                    $body = json_decode(wp_remote_retrieve_body($res), true);
                    if (! empty($body['requestSuccessful']) && 'PAID' === ($body['responseBody']['paymentStatus'] ?? '')) {
                        $paid        = true;
                        $paid_amount = round((float) ($body['responseBody']['amountPaid'] ?? 0), 2);
                    }
                }
            }
        } elseif ('payvessel' === $gw) {
            $res = wp_remote_get(self::get_payvessel_base_url($cfg) . '/pms/transactions/' . rawurlencode($reference) . '/confirm/', array(
                'timeout' => 20,
                'headers' => array(
                    'api-key'    => trim($cfg['api_key']),
                    'api-secret' => trim($cfg['secret_key']),
                    'Accept'     => 'application/json',
                ),
            ));
            if (! is_wp_error($res)) {
                $body   = json_decode(wp_remote_retrieve_body($res), true);
                $data   = $body['data'] ?? array();
                $status = strtolower((string) ($data['status'] ?? ''));
                if (! empty($body['status']) && in_array($status, array('success', 'successful', 'completed', 'paid'), true)) {
                    $paid        = true;
                    $paid_amount = round((float) ($data['amount'] ?? 0), 2);
                }
            }
        }

        $expected_paid = round((float) $tx->amount + (float) ($tx->fee ?? 0), 2);
        if (! $paid || $paid_amount < ($expected_paid - 0.01)) {
            return array('success' => false, 'message' => __('Payment could not be verified as completed.', 'kovapoint-vtu'));
        }

        $wallet_mgr     = kovapoint_wallet();
        $wallet         = $wallet_mgr->get_wallet($tx->user_id);
        $balance_before = $wallet ? (float) $wallet->balance : 0.00;
        $credit_amt     = round((float) $tx->amount, 2);
        $balance_after  = round($balance_before + $credit_amt, 2);
        $wallets_tbl    = $wpdb->prefix . 'kovapoint_wallets';

        $tx_meta      = json_decode((string) ($tx->metadata ?? ''), true);
        $is_mp_escrow = is_array($tx_meta) && 'marketplace_escrow' === ($tx_meta['purpose'] ?? '');

        if ($is_mp_escrow) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
            $marked = $wpdb->update(
                $tx_tbl,
                array('status' => 'successful'),
                array('id' => (int) $tx->id, 'status' => 'pending'),
                array('%s'),
                array('%d', '%s')
            );
            if ($marked) {
                do_action('kovapoint_gateway_marketplace_funded', $tx, $tx_meta, $credit_amt);
            }
            return array(
                'success' => true,
                'purpose' => 'marketplace_escrow',
                'amount'  => $credit_amt,
                /* translators: %s: value (Escrow payment of ₦%s verified! Your marketplace order is now ...) */
                'message' => sprintf(__('Escrow payment of ₦%s verified! Your marketplace order is now funded.', 'kovapoint-vtu'), number_format($credit_amt, 2)),
            );
        }

        // Atomic transition guard prevents double-credit if redirect & webhook race
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $marked = $wpdb->update(
            $tx_tbl,
            array(
                'status'         => 'successful',
                'balance_before' => $balance_before,
                'balance_after'  => $balance_after,
            ),
            array('id' => (int) $tx->id, 'status' => 'pending'),
            array('%s', '%f', '%f'),
            array('%d', '%s')
        );

        if ($marked) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}kovapoint_wallets SET balance = balance + %f WHERE user_id = %d",
                $credit_amt,
                absint($tx->user_id)
            ));
            do_action('kovapoint_wallet_credited', absint($tx->user_id), $credit_amt, (int) $tx->id, $reference);
        }

        return array(
            'success' => true,
            'amount'  => $credit_amt,
            /* translators: %s: value (Your wallet has been funded with ₦%s.) */
            'message' => sprintf(__('Your wallet has been funded with ₦%s.', 'kovapoint-vtu'), number_format($credit_amt, 2)),
        );
    }

    /**
     * Handle browser return callback after Paystack / Flutterwave / Monnify checkout.
     */
    public static function handle_checkout_callback() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Gateway redirect verified server-side via provider transaction API.
        if (empty($_GET['kovapoint_topup_callback'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External payment gateway callback parameters.
        $gw        = isset($_GET['gateway']) ? sanitize_key(wp_unslash($_GET['gateway'])) : '';
        $reference = '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External payment gateway callback parameter.
        $ext_id    = isset($_GET['transaction_id']) ? sanitize_text_field(wp_unslash($_GET['transaction_id'])) : '';

        if ('paystack' === $gw) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External Paystack redirect parameter.
            $reference = isset($_GET['reference']) ? sanitize_text_field(wp_unslash($_GET['reference'])) : (isset($_GET['trxref']) ? sanitize_text_field(wp_unslash($_GET['trxref'])) : '');
        } elseif ('flutterwave' === $gw) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External Flutterwave redirect parameter.
            $reference = isset($_GET['tx_ref']) ? sanitize_text_field(wp_unslash($_GET['tx_ref'])) : '';
        } elseif ('monnify' === $gw) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External Monnify redirect parameter.
            $reference = isset($_GET['paymentReference']) ? sanitize_text_field(wp_unslash($_GET['paymentReference'])) : '';
        } elseif ('payvessel' === $gw) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External PayVessel checkout callback parameter.
            $reference = isset($_GET['reference']) ? sanitize_text_field(wp_unslash($_GET['reference'])) : '';
        }

        $res = self::verify_and_credit_checkout($gw, $reference, $ext_id);

        $redirect_back = remove_query_arg(array(
            'kovapoint_topup_callback',
            'gateway',
            'trxref',
            'reference',
            'tx_ref',
            'transaction_id',
            'status',
            'paymentReference',
        ));

        $redirect_args = array(
            'kovapoint_topup_status' => $res['success'] ? 'success' : 'error',
            'kovapoint_topup_msg'    => rawurlencode($res['message']),
        );
        if (! empty($res['success']) && 'marketplace_escrow' === ($res['purpose'] ?? '')) {
            $redirect_args['kovapoint_mp_paid'] = '1';
        }
        $redirect_back = add_query_arg($redirect_args, $redirect_back);

        wp_safe_redirect($redirect_back);
        exit;
    }

    /**
     * Ensure wp_kovapoint_webhook_logs exists cleanly without requiring plugin reactivation.
     */
    public static function ensure_webhook_logs_table() {
        if ('1' === get_option('kovapoint_webhook_logs_table_v1', '0')) {
            return;
        }
        if (class_exists('Kovapoint_Activator') && method_exists('Kovapoint_Activator', 'create_tables')) {
            Kovapoint_Activator::create_tables();
            update_option('kovapoint_webhook_logs_table_v1', '1', false);
        }
    }

    /**
     * Handle incoming signed payment gateway webhooks (checkout top-ups & DVA transfers).
     *
     * @param string          $gateway Gateway slug.
     * @param WP_REST_Request $request Incoming REST request.
     * @return WP_REST_Response
     */
    public static function handle_webhook($gateway, $request) {
        $gateway  = sanitize_key($gateway);
        $raw_body = $request->get_body();
        $payload  = json_decode($raw_body, true);
        $cfg      = self::get_gateway_config($gateway);

        if (! is_array($payload) || empty($cfg['secret_key'])) {
            return new WP_REST_Response(array('status' => 'ignored'), 400);
        }

        if (! in_array($gateway, array('paystack', 'flutterwave', 'monnify', 'payvessel'), true)) {
            return new WP_REST_Response(array('status' => 'unsupported'), 400);
        }

        // 1. Strict cryptographic signature & optional IP checks per gateway
        if ('paystack' === $gateway) {
            $sig      = (string) $request->get_header('x-paystack-signature');
            $expected = hash_hmac('sha512', $raw_body, trim($cfg['secret_key']));
            if (empty($sig) || ! hash_equals($expected, $sig)) {
                return new WP_REST_Response(array('status' => 'invalid_signature'), 401);
            }
        } elseif ('flutterwave' === $gateway) {
            $verif_hash = (string) $request->get_header('verif-hash');
            $configured = trim((string) ($cfg['secret_hash'] ?? ''));
            if (empty($configured) || empty($verif_hash) || ! hash_equals($configured, $verif_hash)) {
                return new WP_REST_Response(array('status' => 'invalid_signature'), 401);
            }
        } elseif ('monnify' === $gateway) {
            $sig      = (string) $request->get_header('monnify-signature');
            $expected = hash_hmac('sha512', $raw_body, trim($cfg['secret_key']));
            if (empty($sig) || ! hash_equals($expected, $sig)) {
                return new WP_REST_Response(array('status' => 'invalid_signature'), 401);
            }
        } elseif ('payvessel' === $gateway) {
            $sig = (string) $request->get_header('payvessel-http-signature');
            if (empty($sig) && ! empty($_SERVER['HTTP_PAYVESSEL_HTTP_SIGNATURE'])) {
                $sig = sanitize_text_field(wp_unslash($_SERVER['HTTP_PAYVESSEL_HTTP_SIGNATURE']));
            }
            $expected = strtolower(hash_hmac('sha512', $raw_body, trim($cfg['secret_key'])));
            if (empty($sig) || ! hash_equals($expected, strtolower(trim($sig)))) {
                return new WP_REST_Response(array('status' => 'invalid_signature'), 401);
            }

            if (! empty($cfg['enforce_ip_allowlist'])) {
                $raw_ips     = (string) ($cfg['allowed_ips'] ?? '3.255.23.38,162.246.254.36');
                $allowed_ips = array_filter(array_map('trim', explode(',', $raw_ips))) ?: self::PAYVESSEL_DEFAULT_IPS;
                $client_ip   = sanitize_text_field(wp_unslash((string) ($_SERVER['REMOTE_ADDR'] ?? '')));
                if (! in_array($client_ip, $allowed_ips, true)) {
                    return new WP_REST_Response(array('status' => 'untrusted_ip'), 403);
                }
            }
        }

        self::ensure_webhook_logs_table();

        $facts     = self::extract_webhook_facts($gateway, $payload, $raw_body);
        $client_ip = sanitize_text_field(wp_unslash((string) ($_SERVER['REMOTE_ADDR'] ?? '')));
        $acquired  = self::record_or_acquire_webhook_log(
            $gateway,
            (string) $facts['event_type'],
            (string) $facts['event_reference'],
            $payload,
            $facts,
            $client_ip
        );

        self::record_webhook_hit($gateway, (string) $facts['event_type'], (string) $facts['event_reference']);

        if (! empty($acquired['already_processed'])) {
            return new WP_REST_Response(array('status' => 'duplicate_acknowledged'), 200);
        }

        $res = self::process_webhook_log((int) $acquired['log_id'], 0, 0);

        return new WP_REST_Response(array('status' => $res['status']), 200);
    }

    /**
     * Extract canonical deposit facts from any supported gateway webhook payload.
     *
     * @param string $gateway  Gateway slug.
     * @param array  $payload  Decoded webhook payload.
     * @param string $raw_body Raw payload string for fallback reference hash.
     * @return array
     */
    public static function extract_webhook_facts($gateway, $payload, $raw_body = '') {
        $base = array(
            'should_ignore'    => false,
            'ignore_reason'    => '',
            'event_type'       => '',
            'event_reference'  => '',
            'credit_reference' => '',
            'account_number'   => '',
            'account_ref'      => '',
            'amount'           => 0.0,
            'currency'         => 'NGN',
            'customer_email'   => '',
            'customer_phone'   => '',
            'meta_user_id'     => 0,
            'ext_tx_id'        => '',
            'is_va_transfer'   => false,
            'narrative'        => __('Dedicated Bank Transfer', 'kovapoint-vtu'),
        );

        if ('paystack' === $gateway) {
            $event = strtolower(trim((string) ($payload['event'] ?? '')));
            $data  = is_array($payload['data'] ?? null) ? $payload['data'] : array();
            $ref   = sanitize_text_field($data['reference'] ?? ('PYS_' . substr(md5($raw_body ?: wp_json_encode($payload)), 0, 16)));
            if ('charge.success' !== $event || 'success' !== strtolower((string) ($data['status'] ?? ''))) {
                return array_merge($base, array(
                    'should_ignore'    => true,
                    'ignore_reason'    => sprintf('Ignored Paystack event (%s).', $event),
                    'event_type'       => $event,
                    'event_reference'  => $ref,
                    'credit_reference' => $ref,
                ));
            }
            $acct_num = sanitize_text_field($data['dedicated_account']['account_number'] ?? ($data['authorization']['receiver_bank_account_number'] ?? ''));
            $acct_ref = sanitize_text_field((string) ($data['dedicated_account']['id'] ?? ''));
            $meta     = is_array($data['metadata'] ?? null) ? $data['metadata'] : array();
            return array_merge($base, array(
                'event_type'       => $event,
                'event_reference'  => $ref,
                'credit_reference' => $ref,
                'account_number'   => $acct_num,
                'account_ref'      => $acct_ref,
                'amount'           => round(((float) ($data['amount'] ?? 0)) / 100, 2),
                'currency'         => strtoupper((string) ($data['currency'] ?? 'NGN')),
                'customer_email'   => sanitize_email($data['customer']['email'] ?? ''),
                'meta_user_id'     => absint($meta['user_id'] ?? 0),
                'is_va_transfer'   => ('' !== $acct_num || '' !== $acct_ref || 'dedicated_nuban' === ($data['channel'] ?? '')),
                'narrative'        => __('Dedicated Account Transfer', 'kovapoint-vtu'),
            ));
        }

        if ('flutterwave' === $gateway) {
            $event  = strtolower(trim((string) ($payload['event'] ?? 'charge.completed')));
            $family = strtolower(trim((string) ($payload['event.type'] ?? '')));
            $data   = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
            $ref    = sanitize_text_field($data['tx_ref'] ?? ($data['reference'] ?? ($payload['txRef'] ?? ($data['flw_ref'] ?? ('FLW_' . substr(md5($raw_body ?: wp_json_encode($payload)), 0, 16))))));

            if (0 === strpos($event, 'transfer.') || 'transfer' === $family) {
                return array_merge($base, array(
                    'should_ignore'    => true,
                    'ignore_reason'    => sprintf('Ignored outbound Flutterwave transfer event (%s).', $event),
                    'event_type'       => $event,
                    'event_reference'  => $ref,
                    'credit_reference' => $ref,
                ));
            }
            if ('' !== $event && ! in_array($event, array('charge.completed', 'charge.success', 'payment.completed', 'bank_transfer.completed'), true)) {
                return array_merge($base, array(
                    'should_ignore'    => true,
                    'ignore_reason'    => sprintf('Ignored non-deposit Flutterwave event (%s).', $event),
                    'event_type'       => $event,
                    'event_reference'  => $ref,
                    'credit_reference' => $ref,
                ));
            }
            if ('successful' !== strtolower((string) ($data['status'] ?? ''))) {
                return array_merge($base, array(
                    'should_ignore'    => true,
                    'ignore_reason'    => 'Ignored non-successful Flutterwave status.',
                    'event_type'       => $event,
                    'event_reference'  => $ref,
                    'credit_reference' => $ref,
                ));
            }

            $meta = array();
            $raw_meta = $data['meta'] ?? ($data['meta_data'] ?? ($payload['meta_data'] ?? array()));
            if (is_array($raw_meta)) {
                foreach ($raw_meta as $mk => $mv) {
                    if (is_array($mv) && isset($mv['metaname'])) {
                        $meta[(string) $mv['metaname']] = $mv['metavalue'] ?? '';
                    } elseif (is_string($mk)) {
                        $meta[$mk] = $mv;
                    }
                }
            }
            $acct_num = sanitize_text_field($data['account_number'] ?? ($meta['account_number'] ?? ($meta['AccountNumber'] ?? ($data['destination']['account_number'] ?? ($data['virtual_account']['account_number'] ?? '')))));
            $acct_ref = sanitize_text_field($data['order_ref'] ?? ($meta['order_ref'] ?? ($data['flw_ref'] ?? $ref)));
            // Strictly trust KovaPoint meta['user_id'], never gateway customer['id']
            return array_merge($base, array(
                'event_type'       => $event ?: 'charge.completed',
                'event_reference'  => $ref,
                'credit_reference' => $ref,
                'account_number'   => $acct_num,
                'account_ref'      => $acct_ref,
                'amount'           => round((float) ($data['amount'] ?? 0), 2),
                'currency'         => strtoupper((string) ($data['currency'] ?? 'NGN')),
                'customer_email'   => sanitize_email($data['customer']['email'] ?? ''),
                'customer_phone'   => sanitize_text_field($data['customer']['phone_number'] ?? ($data['customer']['phone'] ?? '')),
                'meta_user_id'     => absint($meta['user_id'] ?? 0),
                'ext_tx_id'        => sanitize_text_field((string) ($data['id'] ?? '')),
                'is_va_transfer'   => ('' !== $acct_num),
                'narrative'        => __('Flutterwave Bank Transfer', 'kovapoint-vtu'),
            ));
        }

        if ('monnify' === $gateway) {
            $event_type = (string) ($payload['eventType'] ?? '');
            $data       = is_array($payload['eventData'] ?? null) ? $payload['eventData'] : $payload;
            $tx_ref     = sanitize_text_field($data['transactionReference'] ?? ($data['paymentReference'] ?? ('MNF_' . substr(md5($raw_body ?: wp_json_encode($payload)), 0, 16))));
            $pay_ref    = sanitize_text_field($data['paymentReference'] ?? $tx_ref);
            if ('SUCCESSFUL_TRANSACTION' !== strtoupper($event_type) || 'PAID' !== strtoupper((string) ($data['paymentStatus'] ?? ''))) {
                return array_merge($base, array(
                    'should_ignore'    => true,
                    'ignore_reason'    => sprintf('Ignored Monnify event (%s).', $event_type),
                    'event_type'       => $event_type,
                    'event_reference'  => $tx_ref,
                    'credit_reference' => $pay_ref,
                ));
            }
            $acct_num = sanitize_text_field($data['destinationAccountInformation']['accountNumber'] ?? '');
            $prod_ref = sanitize_text_field($data['product']['reference'] ?? '');
            return array_merge($base, array(
                'event_type'       => $event_type,
                'event_reference'  => $tx_ref,
                'credit_reference' => $pay_ref,
                'account_number'   => $acct_num,
                'account_ref'      => $prod_ref,
                'amount'           => round((float) ($data['amountPaid'] ?? ($data['settlementAmount'] ?? 0)), 2),
                'currency'         => strtoupper((string) ($data['currencyCode'] ?? 'NGN')),
                'customer_email'   => sanitize_email($data['customer']['email'] ?? ''),
                'is_va_transfer'   => ('RESERVED_ACCOUNT' === ($data['product']['type'] ?? '') || '' !== $acct_num || '' !== $prod_ref),
                'narrative'        => __('Dedicated Bank Transfer', 'kovapoint-vtu'),
            ));
        }

        // PayVessel
        $event_type = strtolower(trim((string) ($payload['event'] ?? 'reserved_account.credit')));
        $order      = is_array($payload['order'] ?? null) ? $payload['order'] : array();
        $tx_data    = is_array($payload['transaction'] ?? null) ? $payload['transaction'] : array();
        $va_node    = $payload['virtualAccount'] ?? ($payload['banks'] ?? array());
        if (is_array($va_node) && isset($va_node[0]) && is_array($va_node[0])) {
            $va_node = $va_node[0];
        }
        $va_data  = is_array($va_node) ? $va_node : array();
        $ref      = sanitize_text_field($tx_data['reference'] ?? ($tx_data['session_id'] ?? ($tx_data['sessionid'] ?? ($payload['reference'] ?? ('PVL_' . substr(md5($raw_body ?: wp_json_encode($payload)), 0, 16))))));
        $acct_num = sanitize_text_field($va_data['virtualAccountNumber'] ?? ($va_data['account_number'] ?? ($va_data['accountNumber'] ?? ($payload['virtualAccountNumber'] ?? ($payload['account_number'] ?? '')))));
        $acct_ref = sanitize_text_field($va_data['trackingReference'] ?? ($order['trackingReference'] ?? ''));
        $status   = strtolower(trim((string) ($order['status'] ?? ($tx_data['status'] ?? ($payload['status'] ?? 'completed')))));
        $ok_evt   = ('' === $event_type || in_array($event_type, array('transaction.success', 'reserved_account.credit', 'payment.success', 'success'), true));
        $ok_sts   = ('' === $status || in_array($status, array('completed', 'success', 'successful', 'paid', '00'), true));
        $amt      = round((float) ($order['amount'] ?? ($order['settlement_amount'] ?? 0)), 2);

        return array_merge($base, array(
            'should_ignore'    => (! $ok_evt || ! $ok_sts || $amt <= 0),
            'ignore_reason'    => (! $ok_evt || ! $ok_sts) ? sprintf('Ignored PayVessel event (%s / %s).', $event_type, $status) : '',
            'event_type'       => $event_type ?: 'reserved_account.credit',
            'event_reference'  => $ref,
            'credit_reference' => $ref,
            'account_number'   => $acct_num,
            'account_ref'      => $acct_ref,
            'amount'           => $amt,
            'currency'         => strtoupper((string) ($order['currency'] ?? 'NGN')),
            'customer_email'   => sanitize_email($payload['customer']['email'] ?? ($payload['email'] ?? '')),
            'customer_phone'   => sanitize_text_field($payload['customer']['phone'] ?? ($payload['customer']['phoneNumber'] ?? ($payload['phone'] ?? ''))),
            'is_va_transfer'   => ('' !== $acct_num),
            'narrative'        => __('Dedicated Bank Transfer (9PSB)', 'kovapoint-vtu'),
        ));
    }

    /**
     * Insert or re-acquire a non-processed webhook log row by (provider, event_reference).
     *
     * @return array{log_id: int, already_processed: bool}
     */
    protected static function record_or_acquire_webhook_log($provider, $event_type, $reference, $payload, $facts, $ip_address) {
        global $wpdb;

        $tbl = $wpdb->prefix . 'kovapoint_webhook_logs';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table lookup.
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status FROM {$wpdb->prefix}kovapoint_webhook_logs WHERE provider = %s AND event_reference = %s LIMIT 1",
            $provider,
            $reference
        ));

        if ($existing) {
            if ('processed' === $existing->status) {
                return array('log_id' => (int) $existing->id, 'already_processed' => true);
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Update non-processed retry attempt cleanly.
            $wpdb->update(
                $tbl,
                array(
                    'event_type'     => $event_type,
                    'payload'        => wp_json_encode($payload),
                    'status'         => 'received',
                    'account_number' => (string) $facts['account_number'],
                    'amount'         => (float) $facts['amount'],
                    'error_message'  => null,
                    'ip_address'     => $ip_address,
                ),
                array('id' => (int) $existing->id)
            );
            return array('log_id' => (int) $existing->id, 'already_processed' => false);
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table insert.
        $wpdb->insert($tbl, array(
            'provider'        => $provider,
            'event_type'      => $event_type,
            'event_reference' => $reference,
            'payload'         => wp_json_encode($payload),
            'status'          => 'received',
            'account_number'  => (string) $facts['account_number'],
            'amount'          => (float) $facts['amount'],
            'ip_address'      => $ip_address,
        ));

        return array('log_id' => (int) $wpdb->insert_id, 'already_processed' => false);
    }

    /**
     * Process or replay a stored WordPress webhook log idempotently with strict anti-misattribution locks.
     *
     * @param int $log_id         Webhook log row ID.
     * @param int $manual_user_id Optional admin-supplied user ID for unmatched deposits (blocked on VA conflict).
     * @param int $replayed_by    Optional WP Admin user ID performing replay.
     * @return array{status: string, credited: bool, message: string}
     */
    public static function process_webhook_log($log_id, $manual_user_id = 0, $replayed_by = 0) {
        global $wpdb;

        self::ensure_webhook_logs_table();
        $wh_tbl = $wpdb->prefix . 'kovapoint_webhook_logs';
        $tx_tbl = $wpdb->prefix . 'kovapoint_transactions';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fetch live webhook log record.
        $log = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}kovapoint_webhook_logs WHERE id = %d LIMIT 1", absint($log_id)));
        if (! $log) {
            return array('status' => 'not_found', 'credited' => false, 'message' => __('Webhook log record not found.', 'kovapoint-vtu'));
        }

        if ('processed' === $log->status) {
            return array('status' => 'duplicate_acknowledged', 'credited' => false, 'message' => __('Already processed — duplicate credit prevented.', 'kovapoint-vtu'));
        }

        $payload = json_decode((string) $log->payload, true);
        if (! is_array($payload)) {
            $payload = array();
        }
        $provider = sanitize_key($log->provider);
        $facts    = self::extract_webhook_facts($provider, $payload);

        if (! empty($facts['should_ignore'])) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Seal ignored status.
            $wpdb->update($wh_tbl, array('status' => 'ignored', 'error_message' => $facts['ignore_reason']), array('id' => (int) $log->id));
            return array('status' => 'ignored', 'credited' => false, 'message' => $facts['ignore_reason'] ?: __('Event ignored.', 'kovapoint-vtu'));
        }

        if ((float) $facts['amount'] <= 0 || 'NGN' !== $facts['currency']) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Mark invalid amount/currency.
            $wpdb->update($wh_tbl, array('status' => 'ignored', 'error_message' => 'Invalid amount or currency.'), array('id' => (int) $log->id));
            return array('status' => 'ignored', 'credited' => false, 'message' => __('Invalid amount or currency.', 'kovapoint-vtu'));
        }

        $credit_ref = (string) $facts['credit_reference'];
        $dva_ref    = 'DVA_' . strtoupper($provider) . '_' . sanitize_text_field($credit_ref);

        // Pre-credit ledger check (prevents double credit across checkout verify vs webhook vs admin replay)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Idempotency check against transactions ledger.
        $existing_tx = $wpdb->get_row($wpdb->prepare(
            "SELECT user_id, amount, status FROM {$wpdb->prefix}kovapoint_transactions WHERE reference = %s OR (reference = %s AND status = 'successful') LIMIT 1",
            $dva_ref,
            $credit_ref
        ));
        if ($existing_tx) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Seal processed log.
            $wpdb->update($wh_tbl, array(
                'status'           => 'processed',
                'resolved_user_id' => absint($existing_tx->user_id),
                'processed_at'     => current_time('mysql'),
                'error_message'    => __('Already credited on ledger; duplicate credit prevented.', 'kovapoint-vtu'),
                'replayed_by'      => $replayed_by > 0 ? absint($replayed_by) : $log->replayed_by,
                'replay_count'     => $replayed_by > 0 ? ((int) $log->replay_count + 1) : (int) $log->replay_count,
            ), array('id' => (int) $log->id));
            return array('status' => 'duplicate_acknowledged', 'credited' => false, 'message' => __('Already credited on wallet ledger — no duplicate credit made.', 'kovapoint-vtu'));
        }

        // Determine authoritative owner for VA or checkout transaction
        $acct_num = (string) $facts['account_number'];
        $acct_ref = (string) $facts['account_ref'];
        $is_va    = ! empty($facts['is_va_transfer']) || '' !== $acct_num;

        // Check pending checkout transaction owner first if non-VA
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Check checkout owner.
        $pending_tx = $wpdb->get_row($wpdb->prepare("SELECT id, user_id, status FROM {$wpdb->prefix}kovapoint_transactions WHERE reference = %s LIMIT 1", $credit_ref));
        if ($pending_tx && ! $is_va) {
            if ($manual_user_id > 0 && absint($pending_tx->user_id) !== absint($manual_user_id)) {
                /* translators: 1: transaction reference, 2: existing owner user ID, 3: manually selected user ID */
                $err = sprintf(__('Ownership conflict: checkout %1$s belongs to user #%2$d; refused assignment to user #%3$d.', 'kovapoint-vtu'), $credit_ref, absint($pending_tx->user_id), absint($manual_user_id));
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Record ownership conflict.
                $wpdb->update($wh_tbl, array('status' => 'ownership_conflict', 'error_message' => $err), array('id' => (int) $log->id));
                return array('status' => 'ownership_conflict', 'credited' => false, 'message' => $err);
            }
            $res = self::verify_and_credit_checkout($provider, $credit_ref, (string) $facts['ext_tx_id']);
            if (! empty($res['success'])) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Seal processed checkout webhook.
                $wpdb->update($wh_tbl, array(
                    'status'           => 'processed',
                    'resolved_user_id' => absint($pending_tx->user_id),
                    'processed_at'     => current_time('mysql'),
                    'error_message'    => null,
                    'replayed_by'      => $replayed_by > 0 ? absint($replayed_by) : $log->replayed_by,
                    'replay_count'     => $replayed_by > 0 ? ((int) $log->replay_count + 1) : (int) $log->replay_count,
                ), array('id' => (int) $log->id));
                return array('status' => 'processed', 'credited' => true, 'message' => $res['message']);
            }
            return array('status' => 'failed', 'credited' => false, 'message' => $res['message'] ?? __('Checkout verification failed.', 'kovapoint-vtu'));
        }

        // DVA Resolution (authoritative VirtualAccount table check across active + historical rows)
        $va_owner_id = 0;
        if (class_exists('Kovapoint_DVA') && method_exists('Kovapoint_DVA', 'resolve_webhook_account')) {
            $va_res = Kovapoint_DVA::resolve_webhook_account($provider, $acct_num, $acct_ref);
            if (! empty($va_res['conflict'])) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Record conflict.
                $wpdb->update($wh_tbl, array('status' => 'ownership_conflict', 'error_message' => $va_res['message']), array('id' => (int) $log->id));
                return array('status' => 'ownership_conflict', 'credited' => false, 'message' => $va_res['message']);
            }
            $va_owner_id = (int) $va_res['user_id'];
        }

        if ($manual_user_id > 0 && $va_owner_id > 0 && absint($manual_user_id) !== $va_owner_id) {
            /* translators: 1: virtual account number, 2: existing owner user ID, 3: manually selected user ID */
            $err = sprintf(__('Ownership conflict: virtual account %1$s belongs to user #%2$d; cannot credit user #%3$d.', 'kovapoint-vtu'), $acct_num, $va_owner_id, absint($manual_user_id));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Record conflict.
            $wpdb->update($wh_tbl, array('status' => 'ownership_conflict', 'error_message' => $err), array('id' => (int) $log->id));
            return array('status' => 'ownership_conflict', 'credited' => false, 'message' => $err);
        }

        $target_uid = $va_owner_id ?: absint($manual_user_id);
        if (0 === $target_uid && ! empty($facts['meta_user_id'])) {
            $u = get_userdata((int) $facts['meta_user_id']);
            if ($u) {
                $target_uid = (int) $u->ID;
            }
        }
        if (0 === $target_uid && '' !== $facts['customer_email'] && 'monnify' !== $provider) {
            $u = get_user_by('email', $facts['customer_email']);
            if ($u) {
                $target_uid = (int) $u->ID;
            }
        }

        if ($target_uid <= 0) {
            $err = sprintf('Customer not resolved for %s ref %s (account: %s, email: %s).', $provider, $credit_ref, $acct_num, $facts['customer_email']);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Mark user_not_found.
            $wpdb->update($wh_tbl, array('status' => 'user_not_found', 'error_message' => $err), array('id' => (int) $log->id));
            return array('status' => 'user_not_found', 'credited' => false, 'message' => $err);
        }

        $credited_ok = false;
        if (class_exists('Kovapoint_DVA') && method_exists('Kovapoint_DVA', 'credit_from_webhook')) {
            $credited_ok = Kovapoint_DVA::credit_from_webhook($provider, $acct_num ?: $acct_ref, (float) $facts['amount'], $credit_ref, (string) $facts['narrative'], $acct_ref, $target_uid);
        } else {
            // Core-only fallback when Pro DVA addon is inactive: credit idempotently directly to resolved user
            $gross = round((float) $facts['amount'], 2);
            $fee   = self::calculate_dva_fee($gross);
            $net   = round(max(0.0, $gross - $fee), 2);
            if ($net > 0) {
                $cres        = kovapoint_wallet()->credit($target_uid, $net, sprintf('%s (%s)', $facts['narrative'], $acct_num ?: $credit_ref), $dva_ref, 'dva_' . $provider);
                $credited_ok = ! empty($cres['success']);
            }
        }

        if ($credited_ok) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Seal processed log.
            $wpdb->update($wh_tbl, array(
                'status'           => 'processed',
                'resolved_user_id' => $target_uid,
                'processed_at'     => current_time('mysql'),
                'error_message'    => null,
                'replayed_by'      => $replayed_by > 0 ? absint($replayed_by) : $log->replayed_by,
                'replay_count'     => $replayed_by > 0 ? ((int) $log->replay_count + 1) : (int) $log->replay_count,
            ), array('id' => (int) $log->id));

            $u_obj = get_userdata($target_uid);
            return array(
                'status'   => 'processed',
                'credited' => true,
                /* translators: 1: amount, 2: email */
                'message'  => sprintf(__('Credited ₦%1$s to %2$s.', 'kovapoint-vtu'), number_format((float) $facts['amount'], 2), $u_obj ? $u_obj->user_email : ('User #' . $target_uid)),
            );
        }

        return array('status' => 'failed', 'credited' => false, 'message' => __('Unable to credit customer wallet from webhook.', 'kovapoint-vtu'));
    }

    /**
     * Retrieve recent webhook logs for WP Admin recovery console.
     */
    public static function get_recent_webhook_logs($limit = 50) {
        global $wpdb;
        self::ensure_webhook_logs_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin webhook logs table.
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}kovapoint_webhook_logs ORDER BY id DESC LIMIT %d", absint($limit)));
    }

    /**
     * Retrieve summary counts of WP webhook logs for admin KPI badges.
     *
     * @return array{total: int, processed: int, actionable: int, ignored: int}
     */
    public static function get_webhook_log_counts() {
        global $wpdb;
        self::ensure_webhook_logs_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin webhook log summary counts.
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}kovapoint_webhook_logs");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin webhook log summary counts.
        $processed = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}kovapoint_webhook_logs WHERE status = 'processed'");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin webhook log summary counts.
        $actionable = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}kovapoint_webhook_logs WHERE status IN ('user_not_found','failed','ownership_conflict')");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin webhook log summary counts.
        $ignored = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}kovapoint_webhook_logs WHERE status = 'ignored'");

        return array(
            'total'      => $total,
            'processed'  => $processed,
            'actionable' => $actionable,
            'ignored'    => $ignored,
        );
    }

    /**
     * Admin reconciliation helper for missing online checkout webhooks.
     * Strictly checks ownership against pending checkout ledger before verifying upstream.
     *
     * @param string $gateway   paystack|flutterwave|monnify|payvessel.
     * @param string $reference Transaction reference.
     * @param string $email     Optional customer email cross-check.
     * @return array{success: bool, message: string}
     */
    public static function reconcile_checkout_admin($gateway, $reference, $email = '') {
        global $wpdb;

        $gw  = sanitize_key($gateway);
        $ref = sanitize_text_field($reference);
        if (! in_array($gw, array('paystack', 'flutterwave', 'monnify', 'payvessel'), true) || '' === $ref) {
            return array('success' => false, 'message' => __('Provide a valid gateway and checkout reference.', 'kovapoint-vtu'));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify ownership before crediting.
        $tx = $wpdb->get_row($wpdb->prepare("SELECT id, user_id, status FROM {$wpdb->prefix}kovapoint_transactions WHERE reference = %s LIMIT 1", $ref));
        if (! $tx) {
            return array('success' => false, 'message' => __('Checkout transaction reference not found in local transactions ledger.', 'kovapoint-vtu'));
        }

        if ('' !== trim((string) $email)) {
            $u = get_user_by('email', sanitize_email($email));
            if (! $u || absint($u->ID) !== absint($tx->user_id)) {
                return array('success' => false, 'message' => __('Ownership mismatch: the entered customer email does not own this checkout reference.', 'kovapoint-vtu'));
            }
        }

        return self::verify_and_credit_checkout($gw, $ref);
    }

    /**
     * Record the latest signature-verified webhook timestamp per gateway for admin health diagnostics.
     */
    public static function record_webhook_hit($gateway, $event = '', $reference = '') {
        $gw   = sanitize_key($gateway);
        $meta = get_option('kovapoint_last_webhook_meta', array());
        if (! is_array($meta)) {
            $meta = array();
        }
        $meta[$gw] = array(
            'at'        => current_time('mysql'),
            'event'     => sanitize_text_field((string) $event),
            'reference' => sanitize_text_field((string) $reference),
        );
        update_option('kovapoint_last_webhook_meta', $meta, false);
    }

    /**
     * Retrieve recorded webhook health metadata keyed by gateway slug.
     *
     * @return array<string, array{at: string, event: string, reference: string}>
     */
    public static function get_last_webhook_meta() {
        $meta = get_option('kovapoint_last_webhook_meta', array());
        return is_array($meta) ? $meta : array();
    }
}
