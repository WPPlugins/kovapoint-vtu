<?php
/**
 * KovaPoint AJAX Handlers
 *
 * Handles reactive frontend terminal requests for plan queries,
 * wallet PIN authorization, and idempotent telecom vending.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_AJAX {

    /**
     * Initialize WordPress AJAX hooks
     */
    public static function init() {
        // Public & private plan retrieval
        add_action('wp_ajax_kovapoint_get_plans', array(__CLASS__, 'handle_get_plans'));
        add_action('wp_ajax_nopriv_kovapoint_get_plans', array(__CLASS__, 'handle_get_plans'));

        // Authenticated terminal operations
        add_action('wp_ajax_kovapoint_vend_telecom', array(__CLASS__, 'handle_vend_telecom'));
        add_action('wp_ajax_kovapoint_set_pin', array(__CLASS__, 'handle_set_pin'));
        add_action('wp_ajax_kovapoint_change_pin', array(__CLASS__, 'handle_change_pin'));
        add_action('wp_ajax_kovapoint_confirm_pin_change', array(__CLASS__, 'handle_confirm_pin_change'));
        add_action('wp_ajax_kovapoint_get_user_status', array(__CLASS__, 'handle_get_user_status'));
        add_action('wp_ajax_kovapoint_submit_manual_funding', array(__CLASS__, 'handle_submit_manual_funding'));
        add_action('wp_ajax_kovapoint_init_online_funding', array(__CLASS__, 'handle_init_online_funding'));
        add_action('wp_ajax_kovapoint_get_transactions', array(__CLASS__, 'handle_get_transactions'));
        add_action('wp_ajax_kovapoint_portal_check_domain', array(__CLASS__, 'handle_portal_check_domain'));
        add_action('wp_ajax_nopriv_kovapoint_portal_check_domain', array(__CLASS__, 'handle_portal_check_domain'));
        add_action('wp_ajax_kovapoint_portal_checkout', array(__CLASS__, 'handle_portal_checkout'));
        add_action('wp_ajax_nopriv_kovapoint_portal_checkout', array(__CLASS__, 'handle_portal_checkout'));
    }

    /**
     * AJAX: Get plans filtered by carrier and category with counts
     */
    public static function handle_get_plans() {
        check_ajax_referer('kovapoint_terminal_nonce', 'nonce');

        $network  = sanitize_text_field(wp_unslash($_POST['network'] ?? 'mtn'));
        $category = sanitize_text_field(wp_unslash($_POST['category'] ?? 'all'));

        $all_network_plans = Kovapoint_Vending::get_carrier_data_plans($network, 'all');

        // Calculate count badges across categories & durations
        $counts = array(
            'all'       => count($all_network_plans),
            'sme'       => 0,
            'corporate' => 0,
            'direct'    => 0,
            'daily'     => 0,
            'weekly'    => 0,
            'monthly'   => 0,
        );

        foreach ($all_network_plans as $p) {
            $cat = $p['category'] ?? 'direct';
            $dur = $p['validity_type'] ?? 'monthly';

            if (isset($counts[$cat])) {
                $counts[$cat]++;
            }
            if (isset($counts[$dur])) {
                $counts[$dur]++;
            }
        }

        // Filter by requested category
        $filtered_plans = $all_network_plans;
        if ('all' !== $category) {
            $filtered_plans = array_values(array_filter($all_network_plans, function ($item) use ($category) {
                return $item['category'] === $category;
            }));
        }

        wp_send_json_success(array(
            'network' => $network,
            'plans'   => $filtered_plans,
            'counts'  => $counts,
        ));
    }

    /**
     * AJAX: Fetch current user wallet balance and PIN status
     */
    public static function handle_get_user_status() {
        if (! is_user_logged_in()) {
            wp_send_json_success(array(
                'logged_in' => false,
                'balance'   => 0.00,
                'has_pin'   => false,
            ));
        }

        $user_id    = get_current_user_id();
        $wallet_mgr = kovapoint_wallet();

        wp_send_json_success(array(
            'logged_in' => true,
            'user_id'   => $user_id,
            'balance'   => $wallet_mgr->get_balance($user_id),
            'has_pin'   => $wallet_mgr->has_pin($user_id),
        ));
    }

    /**
     * AJAX: Set user 4-digit PIN directly from terminal
     */
    public static function handle_set_pin() {
        check_ajax_referer('kovapoint_terminal_nonce', 'nonce');

        if (! is_user_logged_in()) {
            wp_send_json_error(array('message' => __('You must be logged in to set a transaction PIN.', 'kovapoint-vtu')));
        }

        $pin = sanitize_text_field(wp_unslash($_POST['pin'] ?? ''));
        $res = kovapoint_wallet()->set_pin(get_current_user_id(), $pin);

        if ($res['success']) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res);
        }
    }

    /**
     * AJAX: Change existing 4-digit security PIN (via email OTP confirmation) or set initial PIN if none exists.
     */
    public static function handle_change_pin() {
        check_ajax_referer('kovapoint_terminal_nonce', 'nonce');

        if (! is_user_logged_in()) {
            wp_send_json_error(array('message' => __('Please sign in to manage your security PIN.', 'kovapoint-vtu')));
        }

        $user_id     = get_current_user_id();
        $wallet_mgr  = kovapoint_wallet();
        $new_pin     = sanitize_text_field(wp_unslash($_POST['new_pin'] ?? ''));
        $confirm_pin = sanitize_text_field(wp_unslash($_POST['confirm_pin'] ?? ''));

        if ($new_pin !== $confirm_pin) {
            wp_send_json_error(array('message' => __('New PIN and confirmation PIN do not match.', 'kovapoint-vtu')));
        }

        // First-time setup (user has no PIN set yet): never ask for current PIN or email confirmation code
        if (! $wallet_mgr->has_pin($user_id)) {
            $res = $wallet_mgr->set_pin($user_id, $new_pin);
            if ($res['success']) {
                wp_send_json_success($res);
            }
            wp_send_json_error($res);
        }

        // Changing an existing PIN: verify current PIN, check new PIN format, email 6-digit confirmation code
        $current_pin = sanitize_text_field(wp_unslash($_POST['current_pin'] ?? ''));
        $verify      = $wallet_mgr->verify_pin($user_id, $current_pin);
        if (! $verify['success']) {
            wp_send_json_error($verify);
        }

        if (trim($current_pin) === trim($new_pin)) {
            wp_send_json_error(array('message' => __('New PIN must be different from your current PIN.', 'kovapoint-vtu')));
        }

        $format = $wallet_mgr->validate_pin_format($new_pin);
        if (! $format['success']) {
            wp_send_json_error($format);
        }

        $user = get_userdata($user_id);
        if (! $user || empty($user->user_email)) {
            wp_send_json_error(array('message' => __('A valid email address is required on your profile to confirm PIN changes.', 'kovapoint-vtu')));
        }

        $code     = str_pad((string) wp_rand(100000, 999999), 6, '0', STR_PAD_LEFT);
        $biz_name = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        /* translators: 1: value 1, 2: value 2 ([%1$s] Transaction PIN Change Code: %2$s) */
        $subject  = sprintf(__('[%1$s] Transaction PIN Change Code: %2$s', 'kovapoint-vtu'), $biz_name, $code);
        $body     = sprintf(
            /* translators: 1: value 1, 2: value 2, 3: value 3 (Hello %1$s,  Your 6-digit confirmation code to change your 4-d...) */
            __("Hello %1\$s,\n\nYour 6-digit confirmation code to change your 4-digit Transaction Security PIN on %2\$s is:\n\n%3\$s\n\nThis code expires in 10 minutes. If you did not request this change, ignore this email and secure your account.", 'kovapoint-vtu'),
            $user->display_name ?: $user->user_login,
            $biz_name,
            $code
        );

        if (! wp_mail($user->user_email, $subject, $body)) {
            wp_send_json_error(array('message' => __('Unable to send PIN confirmation email on this server. Please contact support or verify mail delivery.', 'kovapoint-vtu')));
        }

        set_transient('kovapoint_pin_chg_' . $user_id, array(
            'pin_hash'  => wp_hash_password(trim($new_pin)),
            'code_hash' => wp_hash_password($code),
            'attempts'  => 0,
            'expires'   => time() + 600,
        ), 600);

        $masked = class_exists('Kovapoint_Security') ? Kovapoint_Security::mask_email($user->user_email) : $user->user_email;

        wp_send_json_success(array(
            'requires_email_code' => true,
            'masked_email'        => $masked,
            /* translators: %s: value (Current PIN verified. Enter the 6-digit confirmation code sent...) */
            'message'             => sprintf(__('Current PIN verified. Enter the 6-digit confirmation code sent to %s to finalize your new PIN.', 'kovapoint-vtu'), $masked),
        ));
    }

    /**
     * AJAX: Verify 6-digit email confirmation code and commit pending Transaction PIN change.
     */
    public static function handle_confirm_pin_change() {
        check_ajax_referer('kovapoint_terminal_nonce', 'nonce');

        if (! is_user_logged_in()) {
            wp_send_json_error(array('message' => __('Please sign in to manage your security PIN.', 'kovapoint-vtu')));
        }

        $user_id = get_current_user_id();
        $code    = preg_replace('/\D/', '', sanitize_text_field(wp_unslash($_POST['code'] ?? '')));
        $key     = 'kovapoint_pin_chg_' . $user_id;
        $data    = get_transient($key);

        if (! is_array($data) || time() > (int) ($data['expires'] ?? 0)) {
            delete_transient($key);
            wp_send_json_error(array('message' => __('Confirmation code expired. Please re-enter your current and new PIN to request a fresh code.', 'kovapoint-vtu')));
        }

        if (6 !== strlen($code)) {
            wp_send_json_error(array('message' => __('Please enter the full 6-digit confirmation code sent to your email.', 'kovapoint-vtu')));
        }

        if (! wp_check_password($code, (string) ($data['code_hash'] ?? ''))) {
            $data['attempts'] = (int) ($data['attempts'] ?? 0) + 1;
            if ($data['attempts'] >= 5) {
                delete_transient($key);
                wp_send_json_error(array('message' => __('Too many invalid confirmation attempts. Please restart the PIN change process.', 'kovapoint-vtu')));
            }
            set_transient($key, $data, max(30, (int) ($data['expires'] ?? time()) - time()));
            wp_send_json_error(array('message' => __('Invalid email confirmation code. Please check your inbox and try again.', 'kovapoint-vtu')));
        }

        delete_transient($key);
        $res = kovapoint_wallet()->commit_pin_hash($user_id, (string) ($data['pin_hash'] ?? ''));

        if ($res['success']) {
            wp_send_json_success(array('message' => __('Transaction PIN changed and verified successfully.', 'kovapoint-vtu')));
        }
        wp_send_json_error($res);
    }

    /**
     * AJAX: Record customer manual bank transfer funding notification
     */
    public static function handle_submit_manual_funding() {
        check_ajax_referer('kovapoint_terminal_nonce', 'nonce');

        if (! is_user_logged_in()) {
            wp_send_json_error(array('message' => __('Please sign in to submit transfer notification.', 'kovapoint-vtu')));
        }

        $amount      = floatval($_POST['amount'] ?? 0);
        $sender_name = sanitize_text_field(wp_unslash($_POST['sender_name'] ?? ''));
        $bank_ref    = sanitize_text_field(wp_unslash($_POST['bank_ref'] ?? ''));
        $target_bank = sanitize_text_field(wp_unslash($_POST['target_bank'] ?? ''));

        $res = kovapoint_wallet()->submit_manual_funding(get_current_user_id(), $amount, $sender_name, $bank_ref, $target_bank);

        if ($res['success']) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res);
        }
    }

    /**
     * AJAX: Initialize direct online wallet top-up via Paystack, Flutterwave, or Monnify
     */
    public static function handle_init_online_funding() {
        check_ajax_referer('kovapoint_terminal_nonce', 'nonce');

        if (! is_user_logged_in()) {
            wp_send_json_error(array('message' => __('Please sign in to fund your wallet.', 'kovapoint-vtu')));
        }

        $gateway    = sanitize_key($_POST['gateway'] ?? '');
        $amount     = floatval($_POST['amount'] ?? 0);
        $return_url = esc_url_raw(wp_unslash($_POST['return_url'] ?? (wp_get_referer() ?: home_url('/'))));

        $res = Kovapoint_Gateways::initialize_checkout(get_current_user_id(), $gateway, $amount, $return_url);

        if ($res['success']) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res);
        }
    }

    /**
     * AJAX: Check real-time domain availability for [kovapoint_own_portal].
     */
    public static function handle_portal_check_domain() {
        check_ajax_referer('kovapoint_terminal_nonce', 'nonce');

        if (function_exists('kovapoint_own_portal_enabled') && ! kovapoint_own_portal_enabled()) {
            wp_send_json_error(array('message' => __('Portal reselling is currently disabled on this website.', 'kovapoint-vtu')));
        }

        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $ext  = sanitize_text_field(wp_unslash($_POST['extension'] ?? '.com.ng'));

        if (strlen(preg_replace('/[^a-zA-Z0-9-]/', '', $name)) < 3) {
            wp_send_json_error(array('message' => __('Enter at least 3 characters for your portal name.', 'kovapoint-vtu')));
        }

        $client = new Kovapoint_API_Client();
        $res    = $client->check_domain($name, $ext);

        if (! empty($res['success']) && is_array($res['data'])) {
            wp_send_json_success($res['data']);
        }

        wp_send_json_error(array(
            'message' => $res['message'] ?? __('Unable to verify domain availability right now.', 'kovapoint-vtu'),
        ));
    }

    /**
     * AJAX: Initiate Managed Portal checkout routed through KovaPoint payment gateway
     * while attributing site-owner commission to their KovaPoint Affiliate Wallet.
     */
    public static function handle_portal_checkout() {
        check_ajax_referer('kovapoint_terminal_nonce', 'nonce');

        if (function_exists('kovapoint_own_portal_enabled') && ! kovapoint_own_portal_enabled()) {
            wp_send_json_error(array('message' => __('Portal reselling is currently disabled on this website.', 'kovapoint-vtu')));
        }

        $plan_id      = absint($_POST['plan_id'] ?? 0);
        $biz_name     = sanitize_text_field(wp_unslash($_POST['business_name'] ?? ''));
        $subdomain    = sanitize_text_field(wp_unslash($_POST['subdomain'] ?? ''));
        $extension    = sanitize_text_field(wp_unslash($_POST['domain_extension'] ?? ''));
        $cust_name    = sanitize_text_field(wp_unslash($_POST['customer_name'] ?? ''));
        $cust_email   = sanitize_email(wp_unslash($_POST['customer_email'] ?? ''));
        $cust_phone   = sanitize_text_field(wp_unslash($_POST['customer_phone'] ?? ''));
        $gateway      = sanitize_key($_POST['gateway'] ?? '');
        $raw_return   = esc_url_raw(wp_unslash($_POST['return_url'] ?? ''));
        $site_host    = wp_parse_url(home_url('/'), PHP_URL_HOST);
        $ret_host     = $raw_return ? wp_parse_url($raw_return, PHP_URL_HOST) : '';
        $return_url   = ($raw_return && $ret_host && strtolower($ret_host) === strtolower((string) $site_host))
            ? $raw_return
            : (wp_get_referer() ?: home_url('/'));

        if (! $plan_id || strlen($biz_name) < 3 || strlen($subdomain) < 3 || '' === $extension) {
            wp_send_json_error(array('message' => __('Please choose a package, enter your business name, and verify an available domain name.', 'kovapoint-vtu')));
        }
        if (strlen($cust_name) < 2 || ! is_email($cust_email) || strlen(preg_replace('/\D/', '', $cust_phone)) < 7) {
            wp_send_json_error(array('message' => __('Please enter a valid full name, email address, and phone number.', 'kovapoint-vtu')));
        }

        $client = new Kovapoint_API_Client();
        $res    = $client->init_portal_checkout(array(
            'plan_id'          => $plan_id,
            'business_name'    => $biz_name,
            'subdomain'        => $subdomain,
            'domain_extension' => $extension,
            'customer_name'    => $cust_name,
            'customer_email'   => $cust_email,
            'customer_phone'   => $cust_phone,
            'gateway'          => $gateway ?: null,
            'return_url'       => $return_url,
        ));

        if (! empty($res['success']) && ! empty($res['data']['checkout_url'])) {
            wp_send_json_success($res['data']);
        }

        wp_send_json_error(array(
            'message' => $res['message'] ?? __('Unable to initialize secure portal checkout.', 'kovapoint-vtu'),
        ));
    }

    /**
     * AJAX: Fetch paginated customer transaction history
     */
    public static function handle_get_transactions() {
        check_ajax_referer('kovapoint_terminal_nonce', 'nonce');

        if (! is_user_logged_in()) {
            wp_send_json_error(array('message' => __('Please sign in to view transactions.', 'kovapoint-vtu')));
        }

        $user_id  = get_current_user_id();
        $page     = max(1, absint($_POST['page'] ?? 1));
        $per_page = min(50, max(5, absint($_POST['per_page'] ?? 15)));
        $offset   = ($page - 1) * $per_page;

        $wallet_mgr = kovapoint_wallet();
        $rows       = $wallet_mgr->get_transactions($user_id, $per_page, $offset);
        $total      = $wallet_mgr->count_transactions($user_id);

        $items = array();
        foreach ($rows as $row) {
            $meta = array();
            if (! empty($row->metadata)) {
                $decoded = json_decode($row->metadata, true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }

            $token     = $meta['token'] ?? ($meta['meter_token'] ?? ($meta['purchased_code'] ?? ''));
            $units     = $meta['units'] ?? '';
            $pins      = is_array($meta['pins'] ?? null) ? array_values($meta['pins']) : array();
            $card_pins = is_array($meta['card_pins'] ?? null) ? array_values($meta['card_pins']) : array();
            $st_reason = (string) ($meta['failure_reason'] ?? ($meta['api_message'] ?? ''));
            $up_ref    = (string) ($meta['upstream_reference'] ?? '');
            $prov_ref  = (string) ($meta['provider_reference'] ?? '');

            $items[] = array(
                'id'                 => (int) $row->id,
                'reference'          => $row->reference,
                'type'               => $row->type,
                'service_code'       => $row->service_code,
                'description'        => $row->description,
                'recipient'          => $row->recipient ?: '',
                'amount'             => (float) $row->amount,
                'amount_fmt'         => number_format((float) $row->amount, 2),
                'balance_after'      => number_format((float) $row->balance_after, 2),
                'status'             => $row->status,
                'status_reason'      => $st_reason,
                'upstream_reference' => $up_ref,
                'provider_reference' => $prov_ref,
                'channel'            => $row->channel,
                'date_formatted'     => date_i18n('M j, Y g:i A', strtotime($row->created_at)),
                'token'              => is_scalar($token) ? (string) $token : '',
                'units'              => is_scalar($units) ? (string) $units : '',
                'pins'               => $pins,
                'card_pins'          => $card_pins,
            );
        }

        wp_send_json_success(array(
            'items'       => $items,
            'total'       => $total,
            'page'        => $page,
            'total_pages' => max(1, (int) ceil($total / $per_page)),
        ));
    }

    /**
     * AJAX: Execute Airtime or Data Vending with Wallet Debit & Auto-Refund
     */
    public static function handle_vend_telecom() {
        check_ajax_referer('kovapoint_terminal_nonce', 'nonce');

        if (! is_user_logged_in()) {
            wp_send_json_error(array(
                'message'      => __('Please log in to your account to complete this transaction with your wallet.', 'kovapoint-vtu'),
                'require_auth' => true,
                'login_url'    => wp_login_url(wp_get_referer() ?: home_url()),
            ));
        }

        $user_id      = get_current_user_id();
        $service_type = sanitize_text_field(wp_unslash($_POST['service_type'] ?? 'airtime'));
        $network      = sanitize_text_field(wp_unslash($_POST['network'] ?? 'mtn'));
        $recipient    = sanitize_text_field(wp_unslash($_POST['recipient'] ?? ''));
        $pin          = sanitize_text_field(wp_unslash($_POST['pin'] ?? ''));

        // 1. Phone number validation
        $clean_phone = preg_replace('/\D/', '', $recipient);
        if (0 === strpos($clean_phone, '234') && strlen($clean_phone) >= 13) {
            $clean_phone = '0' . substr($clean_phone, 3);
        }

        if (strlen($clean_phone) !== 11 || 0 !== strpos($clean_phone, '0')) {
            wp_send_json_error(array('message' => __('Please enter a valid 11-digit Nigerian mobile number (e.g. 08012345678).', 'kovapoint-vtu')));
        }

        // 2. Resolve Price & Plan Details
        $plan_name     = '';
        $product_code  = '';
        $variation_id  = null;
        $charged_price = 0.00;
        $service_code  = '';

        if ('airtime' === $service_type) {
            $raw_amount = round(floatval($_POST['amount'] ?? 0), 2);
            if ($raw_amount < 50 || $raw_amount > 50000) {
                wp_send_json_error(array('message' => __('Airtime amount must be between ₦50 and ₦50,000.', 'kovapoint-vtu')));
            }

            $airtime_info = Kovapoint_Vending::get_carrier_airtime_info($network);
            $service_code = $airtime_info['service_code'];
            $variation_id = $airtime_info['variation_id'];
            $product_code = $airtime_info['product_code'];

            $discount_pct  = floatval(get_option('kovapoint_airtime_discount', 1.5));
            $charged_price = round($raw_amount * (1 - ($discount_pct / 100)), 2);
            $plan_name     = strtoupper($network) . ' ₦' . number_format($raw_amount) . ' Airtime Top-up';
        } else {
            // Data bundle
            $plan_id = sanitize_text_field(wp_unslash($_POST['plan_id'] ?? ''));
            $all_plans = Kovapoint_Vending::get_carrier_data_plans($network, 'all');

            $selected_plan = null;
            foreach ($all_plans as $p) {
                if ((string) $p['id'] === $plan_id || (string) $p['product_code'] === $plan_id) {
                    $selected_plan = $p;
                    break;
                }
            }

            if (! $selected_plan) {
                wp_send_json_error(array('message' => __('Please select a valid data bundle to proceed.', 'kovapoint-vtu')));
            }

            $charged_price = floatval($selected_plan['retail_price']);
            $variation_id  = is_numeric($selected_plan['id'] ?? null) ? absint($selected_plan['id']) : null;
            $product_code  = $selected_plan['product_code'];
            $plan_name     = $selected_plan['name'];
            $service_code  = $selected_plan['service_code'];

            // Runtime Anti-Loss POS Check
            $wholesale_cost = floatval($selected_plan['wholesale_cost'] ?? 0);
            if ($wholesale_cost > 0 && $charged_price < $wholesale_cost) {
                wp_send_json_error(array(
                    'message' => __('Transaction protected by Anti-Loss Shield: Upstream carrier tariff update in progress. Please reload.', 'kovapoint-vtu'),
                ));
            }
        }

        // 3. Execute PIN-verified atomic wallet debit, API vend, and auto-refund on failure
        $order_ws = ('airtime' === $service_type)
            ? round($raw_amount * 0.98, 2)
            : floatval($selected_plan['wholesale_cost'] ?? $charged_price);

        $order_res = Kovapoint_Vending::execute_wallet_order($user_id, $pin, array(
            'charged_price'  => $charged_price,
            'vend_amount'    => 'airtime' === $service_type ? $raw_amount : $charged_price,
            'wholesale_cost' => $order_ws,
            'narrative'      => $plan_name . ' to ' . $clean_phone,
            'service_code'   => $service_code,
            'recipient'      => $clean_phone,
            'product_code'   => $product_code,
            'variation_id'   => $variation_id,
            'channel'        => 'web_terminal',
        ));

        if (empty($order_res['success'])) {
            wp_send_json_error($order_res);
        }

        $order_res['message']       = __('Vending completed successfully! Your line has been recharged.', 'kovapoint-vtu');
        $order_res['service_name']  = $plan_name;
        $order_res['beneficiaries'] = Kovapoint_Vending::save_user_beneficiary($user_id, 'phone', $clean_phone, strtoupper($network));
        wp_send_json_success($order_res);
    }
}
