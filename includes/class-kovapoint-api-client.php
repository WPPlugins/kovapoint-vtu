<?php
/**
 * KovaPoint Central API Client
 *
 * Handles authenticated HTTP/HTTPS communication between the WordPress plugin
 * and your configured KovaPoint Laravel backend.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_API_Client {

    /**
     * API Base URL
     *
     * @var string
     */
    protected $api_url;

    /**
     * Reseller Bearer API Key
     *
     * @var string
     */
    protected $api_key;

    /**
     * Client Version
     *
     * @var string
     */
    protected $version = '1.0.0';

    /**
     * Constructor
     *
     * @param string|null $api_url Optional custom URL.
     * @param string|null $api_key Optional API key.
     */
    public function __construct($api_url = null, $api_key = null) {
        $raw_url = trim($api_url ?: get_option('kovapoint_api_url', ''));
        if (empty($raw_url)) {
            $raw_url = KOVAPOINT_DEFAULT_API_URL;
        }

        $this->api_url = function_exists('kovapoint_normalize_api_url')
            ? kovapoint_normalize_api_url($raw_url)
            : rtrim($raw_url, '/');
        $this->api_key = trim($api_key ?: get_option('kovapoint_api_key', ''));

        // If API Key is empty, seamlessly fall back to License Key as Bearer token
        if (empty($this->api_key)) {
            $this->api_key = trim(get_option('kovapoint_license_key', ''));
        }
    }

    /**
     * Build standard HTTP request headers
     *
     * @return array
     */
    protected function get_headers() {
        $headers = array(
            'Accept'           => 'application/json',
            'Content-Type'     => 'application/json',
            'X-Client'         => 'wordpress-plugin',
            'X-Client-Version' => $this->version,
        );

        $license_key = get_option('kovapoint_license_key', '');
        if (! empty($this->api_key) || ! empty($license_key)) {
            $headers['X-Site-URL'] = home_url();
        }
        if (! empty($license_key)) {
            $headers['X-Kova-License-Key'] = $license_key;
        }

        if (! empty($this->api_key)) {
            $headers['Authorization'] = 'Bearer ' . $this->api_key;
        } elseif (! empty($license_key)) {
            $headers['Authorization'] = 'Bearer ' . $license_key;
        }

        return $headers;
    }

    /**
     * Check whether an API key or WordPress license key has been configured by the administrator.
     *
     * @return bool
     */
    public function has_credentials() {
        $lic_key = trim((string) get_option('kovapoint_license_key', ''));
        return ! empty($this->api_key) || ! empty($lic_key);
    }

    /**
     * Check whether an authorized KovaPoint API connection is configured before transmitting order data.
     *
     * @return bool
     */
    public function is_authorized_connection() {
        return $this->has_credentials() && ! empty($this->api_url);
    }

    /**
     * Send HTTP request using WordPress HTTP API
     *
     * @param string $endpoint API endpoint path (e.g. '/auth/me').
     * @param string $method   HTTP method ('GET', 'POST', etc.).
     * @param array  $body     Optional request body payload.
     * @param int    $timeout  Request timeout in seconds.
     * @return array Standardized result [ 'success' => bool, 'data' => mixed, 'message' => string, 'code' => int ]
     */
    public function request($endpoint, $method = 'GET', $body = array(), $timeout = 25) {
        if (empty($this->api_url)) {
            return array(
                'success' => false,
                'message' => __('KovaPoint API Endpoint URL is not configured yet. Enter your platform API URL under KovaPoint VTU -> Settings.', 'kovapoint-vtu'),
                'code'    => 0,
            );
        }

        $clean_endpoint = '/' . ltrim($endpoint, '/');

        $is_kb_opt_in = (0 === strpos($clean_endpoint, '/wordpress-plugins/knowledgebase'))
            && ('yes' === get_option('kovapoint_kb_opt_in', 'no'));
        $is_portal_opt_in = (
            0 === strpos($clean_endpoint, '/software-plans')
            || 0 === strpos($clean_endpoint, '/domains/')
            || 0 === strpos($clean_endpoint, '/portals/checkout')
        ) && function_exists('kovapoint_own_portal_enabled') && kovapoint_own_portal_enabled();
        $is_marketplace_opt_in = (0 === strpos($clean_endpoint, '/marketplaces/'))
            && ('yes' === get_option('kovapoint_marketplace_opt_in', 'no'));

        if (! $this->has_credentials() && ! $is_kb_opt_in && ! $is_portal_opt_in && ! $is_marketplace_opt_in) {
            return array(
                'success'       => false,
                'auth_required' => true,
                'message'       => __('Please connect your KovaPoint API key under KovaPoint VTU -> Settings before sending live service orders.', 'kovapoint-vtu'),
                'code'          => 401,
                'data'          => null,
            );
        }

        $url = $this->api_url . $clean_endpoint;

        $args = array(
            'method'      => strtoupper($method),
            'headers'     => $this->get_headers(),
            'timeout'     => $timeout,
            'redirection' => 5,
            'httpversion' => '1.1',
            'sslverify'   => apply_filters('kovapoint_ssl_verify', true),
        );

        if (! empty($body) && in_array(strtoupper($method), array('POST', 'PUT', 'PATCH'))) {
            $args['body'] = wp_json_encode($body);
        }
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => $response->get_error_message(),
                'code'    => 500,
                'data'    => null,
            );
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $raw_body    = wp_remote_retrieve_body($response);
        $decoded     = json_decode($raw_body, true);

        if ($status_code >= 200 && $status_code < 300) {
            return array(
                'success' => true,
                'message' => isset($decoded['message']) ? $decoded['message'] : 'Success',
                'data'    => isset($decoded['data']) ? $decoded['data'] : $decoded,
                'raw'     => $decoded,
                'code'    => $status_code,
            );
        }

        $error_message = 'Request failed with status ' . $status_code;
        if (is_array($decoded)) {
            if (! empty($decoded['__tamper_signal']) && class_exists('Kovapoint_License')) {
                Kovapoint_License::handle_tamper_signal($decoded['__tamper_signal']);
            }
            if (! empty($decoded['message'])) {
                $error_message = $decoded['message'];
            }
        }

        return array(
            'success' => false,
            'message' => $error_message,
            'code'    => $status_code,
            'data'    => $decoded,
        );
    }

    /**
     * Test connection & authenticate reseller profile handshake
     *
     * @return array
     */
    public function test_connection() {
        $license_key = trim(get_option('kovapoint_license_key', ''));
        if (empty($this->api_key) && empty($license_key)) {
            return array(
                'success' => false,
                'message' => __('Please enter your KovaPoint Reseller API Key or Service Connection Key to test the service connection.', 'kovapoint-vtu'),
            );
        }

        $res = $this->request('/auth/me', 'GET');

        if ($res['success']) {
            // Cache successful connection details in transient for 1 hour
            $user_data = isset($res['data']['user']) ? $res['data']['user'] : $res['data'];
            if (! empty($user_data['referral_code'])) {
                update_option('kovapoint_owner_referral_code', sanitize_text_field((string) $user_data['referral_code']), false);
            }
            set_transient('kovapoint_connection_status', array(
                'connected' => true,
                'user'      => $user_data,
                'wallet'    => isset($res['data']['wallet']) ? $res['data']['wallet'] : null,
                'timestamp' => current_time('mysql'),
            ), HOUR_IN_SECONDS);

            // Sync authoritative active tier slug & attestation when server confirms license
            $remote_tier = $res['data']['plugin_license']['tier']
                ?? $res['data']['plugin_license']['tier_slug']
                ?? '';
            if (! empty($remote_tier) && class_exists('Kovapoint_License')) {
                $lic_key = $res['data']['plugin_license']['license_key'] ?? $license_key;
                $bdom    = $res['data']['plugin_license']['bound_domain'] ?? '';
                Kovapoint_License::store_verified_attestation($lic_key, $remote_tier, $bdom);
            } elseif (! empty($remote_tier)) {
                update_option('kovapoint_active_tier_slug', strtolower($remote_tier));
            }
        } else {
            delete_transient('kovapoint_connection_status');
        }

        return $res;
    }

    /**
     * Get authoritative feature tiers matrix from central KovaPoint platform
     *
     * @param bool $force_refresh
     * @return array
     */
    public function get_feature_matrix($force_refresh = false) {
        $cache_key = 'kovapoint_remote_feature_matrix';

        if (! $force_refresh) {
            $cached = get_transient($cache_key);
            if ($cached !== false) {
                return array(
                    'success' => true,
                    'data'    => $cached,
                    'cached'  => true,
                );
            }
        }

        if (! $this->has_credentials()) {
            return array(
                'success'       => false,
                'auth_required' => true,
                'data'          => array(),
                'message'       => __('API credentials or a KovaPoint Service Connection Key are required before syncing the remote service catalog.', 'kovapoint-vtu'),
            );
        }

        $res = $this->request('/plans/matrix', 'GET');

        if ($res['success'] && ! empty($res['data'])) {
            set_transient($cache_key, $res['data'], 12 * HOUR_IN_SECONDS);
        }

        return $res;
    }

    /**
     * Get live service catalog (Airtime, Data bundles, etc.)
     *
     * @param bool $force_refresh Bypass WordPress transient cache.
     * @return array
     */
    public function get_services($force_refresh = false) {
        $cache_key  = 'kovapoint_catalog_services';
        $backup_key = 'kovapoint_catalog_services_backup';

        if (! $force_refresh) {
            $cached = get_transient($cache_key);
            if ($cached !== false) {
                return array(
                    'success' => true,
                    'data'    => $cached,
                    'cached'  => true,
                );
            }
        }

        if (! $this->has_credentials()) {
            if (! $force_refresh) {
                $backup = get_option($backup_key, null);
                if (! empty($backup) && is_array($backup)) {
                    return array(
                        'success' => true,
                        'data'    => $backup,
                        'cached'  => true,
                    );
                }
            }

            return array(
                'success'       => false,
                'auth_required' => true,
                'data'          => array(),
                'message'       => __('Enter your KovaPoint API key or Service Connection Key before syncing the service catalog.', 'kovapoint-vtu'),
            );
        }

        $res = $this->request('/services', 'GET');

        if (! empty($res['success']) && ! empty($res['data'])) {
            // Cache services for 30 minutes and keep a persistent backup for transient outages
            set_transient($cache_key, $res['data'], 30 * MINUTE_IN_SECONDS);
            update_option($backup_key, $res['data'], false);
        } elseif (! $force_refresh) {
            $backup = get_option($backup_key, null);
            if (! empty($backup) && is_array($backup)) {
                return array(
                    'success' => true,
                    'data'    => $backup,
                    'cached'  => true,
                );
            }
        }

        return $res;
    }

    /**
     * Get current reseller float balance
     *
     * @return array
     */
    public function get_balance() {
        return $this->request('/balance', 'GET');
    }

    /**
     * Backward-compatible alias used by scheduled float monitor.
     *
     * @return array
     */
    public function get_wallet_balance() {
        return $this->get_balance();
    }

    /**
     * Verify utility recipient (e.g. meter number or smartcard IUC)
     *
     * @param string $service_code   Service code (e.g. 'ikeja-electric', 'dstv').
     * @param string $account_number Recipient account/meter/smartcard number.
     * @param string $variation_code Plan code if applicable.
     * @return array
     */
    public function verify_customer($service_code, $account_number, $product_code = '', $type = '') {
        $payload = array(
            'service_code'   => sanitize_text_field($service_code),
            'account_number' => sanitize_text_field($account_number),
        );

        if (! empty($product_code)) {
            if (is_numeric($product_code)) {
                $payload['variation_id'] = absint($product_code);
            } else {
                $payload['product_code'] = sanitize_text_field($product_code);
            }
        }
        if (! empty($type)) {
            $payload['type'] = sanitize_text_field($type);
        }

        return $this->request('/verify-customer', 'POST', $payload);
    }

    /**
     * Execute an idempotent service vending order
     *
     * @param array $order Order parameters.
     * @return array
     */
    public function vend($order) {
        $request_id = ! empty($order['request_id']) ? $order['request_id'] : 'wp_' . wp_generate_uuid4();

        $payload = array(
            'service_code' => sanitize_text_field($order['service_code']),
            'recipient'    => sanitize_text_field($order['recipient']),
            'amount'       => floatval($order['amount']),
            'request_id'   => $request_id,
        );

        if (! empty($order['variation_id']) && is_numeric($order['variation_id'])) {
            $payload['variation_id'] = absint($order['variation_id']);
        }
        if (! empty($order['product_code'])) {
            $payload['product_code'] = sanitize_text_field($order['product_code']);
        } elseif (! empty($order['variation_code'])) {
            $payload['product_code'] = sanitize_text_field($order['variation_code']);
        }
        if (! empty($order['quantity'])) {
            $payload['quantity'] = absint($order['quantity']);
        }
        foreach (array('sender_id', 'message', 'platform', 'target_link', 'country', 'otp_service', 'service', 'forwarding_phone') as $extra_field) {
            if (! empty($order[$extra_field])) {
                $payload[$extra_field] = ('message' === $extra_field)
                    ? sanitize_textarea_field($order[$extra_field])
                    : sanitize_text_field($order[$extra_field]);
            }
        }

        return $this->request('/vend', 'POST', $payload, 35);
    }

    /**
     * Fetch KovaPoint network-distributed Escrow Marketplace listings ('assethub' or 'socialmart').
     *
     * @param string $slug Marketplace slug.
     * @return array
     */
    public function get_marketplace_listings($slug) {
        $slug = sanitize_key($slug);
        return $this->request('/marketplaces/' . rawurlencode($slug), 'GET');
    }

    /**
     * Create a signed KovaPoint Central Escrow checkout session attributing commission to this site.
     *
     * @param string $slug        Marketplace slug.
     * @param int    $listing_id  KovaPoint listing ID.
     * @param string $return_url  Optional buyer return URL.
     * @param string $buyer_email Optional buyer email.
     * @return array
     */
    public function create_marketplace_checkout_intent($slug, $listing_id, $return_url = '', $buyer_email = '') {
        $slug       = sanitize_key($slug);
        $listing_id = absint($listing_id);
        $body       = array_filter(array(
            'return_url'  => $return_url ? esc_url_raw($return_url) : null,
            'buyer_email' => $buyer_email ? sanitize_email($buyer_email) : null,
        ));

        return $this->request('/marketplaces/' . rawurlencode($slug) . '/listings/' . $listing_id . '/checkout-intent', 'POST', $body, 20);
    }

    /**
     * Fetch earned & pending KovaPoint network marketplace partner commissions.
     *
     * @return array
     */
    public function get_marketplace_commissions() {
        return $this->request('/marketplaces/commissions', 'GET');
    }

    /**
     * Requery a KovaPoint transaction by reference or client_reference (used for OTP inbox refresh).
     *
     * @param string $reference Upstream or client reference.
     * @return array
     */
    public function get_transaction($reference) {
        return $this->request('/transactions/' . rawurlencode(sanitize_text_field($reference)), 'GET');
    }

    /**
     * Fetch cached selectable OTP apps & countries catalog from KovaPoint Central.
     *
     * @return array
     */
    public function get_otp_catalog() {
        return $this->request('/otp/catalog', 'GET');
    }

    /**
     * Fetch authoritative wholesale OTP price & availability quote for an app + country.
     *
     * @param string $app     App identifier or name.
     * @param string $country ISO country code (e.g. 'US', 'GB', 'NG').
     * @return array
     */
    public function get_otp_quote($app, $country = 'US') {
        $query = http_build_query(array(
            'app'     => sanitize_text_field((string) $app),
            'country' => sanitize_text_field((string) $country),
        ));

        return $this->request('/otp/quote?' . $query, 'GET');
    }

    /**
     * Poll live OTP SMS status for a temporary number activation.
     *
     * @param string $reference KovaPoint or client transaction reference.
     * @return array
     */
    public function poll_otp_status($reference) {
        return $this->request('/transactions/' . rawurlencode(sanitize_text_field((string) $reference)) . '/otp-status', 'GET', array(), 20);
    }

    /**
     * Cancel a pending temporary OTP activation before SMS arrival and trigger wholesale refund.
     *
     * @param string $reference KovaPoint or client transaction reference.
     * @return array
     */
    public function cancel_otp_order($reference) {
        return $this->request('/transactions/' . rawurlencode(sanitize_text_field((string) $reference)) . '/otp-cancel', 'POST', array(), 25);
    }

    /**
     * Fetch active permanent virtual numbers & recent inbox messages.
     *
     * @return array
     */
    public function get_permanent_numbers() {
        return $this->request('/permanent-numbers', 'GET');
    }

    /**
     * Sync inbound SMS messages for a permanent virtual number.
     *
     * @param int $number_id KovaPoint Permanent Virtual Number ID.
     * @return array
     */
    public function sync_permanent_number($number_id) {
        return $this->request('/permanent-numbers/' . absint($number_id) . '/sync', 'POST', array(), 20);
    }

    /**
     * Update call-forwarding destination for a Voice-capable permanent virtual number.
     *
     * @param int    $number_id        KovaPoint Permanent Virtual Number ID.
     * @param string $forwarding_phone Destination phone number.
     * @return array
     */
    public function update_permanent_forwarding($number_id, $forwarding_phone) {
        return $this->request('/permanent-numbers/' . absint($number_id) . '/forwarding', 'POST', array(
            'forwarding_phone' => sanitize_text_field((string) $forwarding_phone),
        ), 20);
    }

    /**
     * Extend/renew an active permanent virtual number by X months.
     *
     * @param int $number_id KovaPoint Permanent Virtual Number ID.
     * @param int $months    Number of months (1-12).
     * @return array
     */
    public function renew_permanent_number($number_id, $months = 1) {
        return $this->request('/permanent-numbers/' . absint($number_id) . '/renew', 'POST', array(
            'months' => max(1, min(12, absint($months))),
        ), 25);
    }

    /**
     * Fetch cached Refill + Non-Drop dynamic SMM catalog from KovaPoint Central.
     *
     * @return array
     */
    public function get_smm_catalog() {
        return $this->request('/smm/catalog', 'GET', array(), 25);
    }

    /**
     * Fetch authoritative NGN wholesale quote for a dynamic SMM service ID & quantity.
     *
     * @param string|int $smm_service_id Dynamic SMM service identifier.
     * @param int        $quantity       Desired unit count.
     * @return array
     */
    public function get_smm_quote($smm_service_id, $quantity) {
        $query = http_build_query(array(
            'smm_service_id' => sanitize_text_field((string) $smm_service_id),
            'quantity'       => max(10, absint($quantity)),
        ));

        return $this->request('/smm/quote?' . $query, 'GET');
    }

    /**
     * Poll live SMM order progress & automatic partial/cancel refund status.
     *
     * @param string $reference KovaPoint or client transaction reference.
     * @return array
     */
    public function poll_smm_status($reference) {
        return $this->request('/transactions/' . rawurlencode(sanitize_text_field((string) $reference)) . '/smm-status', 'GET', array(), 20);
    }

    /**
     * Request 1-click upstream refill for a completed SMM order.
     *
     * @param string $reference KovaPoint or client transaction reference.
     * @return array
     */
    public function request_smm_refill($reference) {
        return $this->request('/transactions/' . rawurlencode(sanitize_text_field((string) $reference)) . '/smm-refill', 'POST', array(), 25);
    }

    /**
     * Fetch WordPress core & add-on update manifest from central KovaPoint server.
     *
     * @param bool $force_refresh Bypass cached manifest transient.
     * @return array
     */
    public function get_plugin_manifest($force_refresh = false) {
        $cache_key = 'kovapoint_wp_plugin_manifest';
        if (! $force_refresh) {
            $cached = get_transient($cache_key);
            if (is_array($cached)) {
                return array('success' => true, 'data' => $cached);
            }
        }

        if (! $this->has_credentials()) {
            return array(
                'success'       => false,
                'auth_required' => true,
                'data'          => array(),
                'message'       => __('API or license credentials required before fetching package manifests.', 'kovapoint-vtu'),
            );
        }

        $query = array(
            'license_key' => trim((string) get_option('kovapoint_license_key', '')),
            'domain'      => wp_parse_url(home_url(), PHP_URL_HOST) ?: '',
        );
        $res = $this->request('/wordpress-plugins/manifest?' . http_build_query(array_filter($query)), 'GET', array(), 15);
        if (! empty($res['success']) && ! empty($res['data']['packages']) && is_array($res['data']['packages'])) {
            set_transient($cache_key, $res['data'], 6 * HOUR_IN_SECONDS);
        }
        return $res;
    }

    /**
     * Fetch Knowledgebase how-to video tutorials from central KovaPoint server.
     *
     * @param bool $force_refresh Bypass 30-minute transient cache.
     * @return array
     */
    public function get_knowledgebase($force_refresh = false) {
        $cache_key = 'kovapoint_wp_kb_videos';
        if (! $force_refresh) {
            $cached = get_transient($cache_key);
            if (is_array($cached)) {
                return array('success' => true, 'data' => $cached);
            }
        }

        // Never phone home automatically without a configured API/license key or explicit admin opt-in
        $lic_key = trim((string) get_option('kovapoint_license_key', ''));
        $opt_in  = 'yes' === get_option('kovapoint_kb_opt_in', 'no');
        if (empty($this->api_key) && empty($lic_key) && ! $opt_in) {
            return array(
                'success'         => false,
                'opt_in_required' => true,
                'data'            => array('videos' => array()),
                'message'         => __('Opt-in or API connection required before fetching remote tutorial videos.', 'kovapoint-vtu'),
            );
        }

        $query = array();
        if (! empty($lic_key)) {
            $query['license_key'] = $lic_key;
        }
        $endpoint = '/wordpress-plugins/knowledgebase' . (! empty($query) ? '?' . http_build_query($query) : '');
        $res = $this->request($endpoint, 'GET', array(), 15);
        if (! empty($res['success']) && isset($res['data']['videos']) && is_array($res['data']['videos'])) {
            set_transient($cache_key, $res['data'], 30 * MINUTE_IN_SECONDS);
        }
        return $res;
    }

    /**
     * Fetch SuperAdmin-configured Hosted Portal plans, active domain extensions,
     * and active KovaPoint payment gateways for [kovapoint_own_portal].
     *
     * @param bool $force_refresh Bypass 10-minute transient cache.
     * @return array{success: bool, plans: array, extensions: array, gateways: array, default_gateway: string, message?: string}
     */
    public function get_portal_catalog($force_refresh = false) {
        if (! function_exists('kovapoint_own_portal_enabled') || ! kovapoint_own_portal_enabled()) {
            return array(
                'success'         => false,
                'opt_in_required' => true,
                'plans'           => array(),
                'extensions'      => array(),
                'gateways'        => array(),
                'default_gateway' => 'paystack',
                'message'         => __('Portal reselling is disabled. Enable it in KovaPoint VTU Settings to load portal packages.', 'kovapoint-vtu'),
            );
        }

        $cache_key  = 'kovapoint_wp_portal_catalog';
        $backup_key = 'kovapoint_wp_portal_catalog_backup';
        if (! $force_refresh) {
            $cached = get_transient($cache_key);
            if (is_array($cached) && ! empty($cached['plans'])) {
                return $cached;
            }
        }

        $plans_res = $this->request('/software-plans', 'GET', array(), 20);
        $ext_res   = $this->request('/domains/extensions', 'GET', array(), 20);

        $plans      = (! empty($plans_res['success']) && is_array($plans_res['data'])) ? $plans_res['data'] : array();
        $raw_plans  = is_array($plans_res['raw'] ?? null) ? $plans_res['raw'] : array();
        $gateways   = is_array($raw_plans['gateways'] ?? null) ? $raw_plans['gateways'] : array();
        $def_gw     = (string) ($raw_plans['default_gateway'] ?? 'paystack');
        $raw_exts   = is_array($ext_res['raw'] ?? null) ? $ext_res['raw'] : (is_array($ext_res['data'] ?? null) ? $ext_res['data'] : array());
        $extensions = is_array($raw_exts['extensions'] ?? null) ? $raw_exts['extensions'] : array();
        $extensions = array_map(function ($ex) {
            if (! is_array($ex)) {
                return $ex;
            }
            $ex['price'] = floatval($ex['purchase_price'] ?? ($ex['price'] ?? 0));
            $ex['is_free_with_portal'] = ! empty($ex['is_free_tier_eligible']) || ! empty($ex['is_free_with_portal']);
            return $ex;
        }, $extensions);

        if (empty($gateways)) {
            $gateways = array(
                array('slug' => 'paystack', 'label' => 'Paystack (Card / Bank / USSD)'),
                array('slug' => 'monnify', 'label' => 'Monnify (Card / Transfer)'),
                array('slug' => 'flutterwave', 'label' => 'Flutterwave (Card)'),
            );
        }

        $backup = get_option($backup_key, null);
        if (empty($plans) && is_array($backup) && ! empty($backup['plans'])) {
            return $backup;
        }
        if (empty($extensions) && is_array($backup) && ! empty($backup['extensions'])) {
            $extensions = $backup['extensions'];
        }

        $catalog = array(
            'success'         => ! empty($plans),
            'plans'           => array_values($plans),
            'extensions'      => array_values($extensions),
            'gateways'        => array_values($gateways),
            'default_gateway' => $def_gw,
            'message'         => ! empty($plans) ? 'OK' : ($plans_res['message'] ?? __('Unable to load portal packages from KovaPoint right now.', 'kovapoint-vtu')),
        );

        if (! empty($plans) && ! empty($extensions)) {
            set_transient($cache_key, $catalog, 10 * MINUTE_IN_SECONDS);
            update_option($backup_key, $catalog, false);
        }

        return $catalog;
    }

    /**
     * Check live domain availability and upgrade pricing on KovaPoint.
     *
     * @param string $name      Business/subdomain name.
     * @param string $extension Domain extension (e.g. .com.ng).
     * @return array
     */
    public function check_domain($name, $extension) {
        if (! function_exists('kovapoint_own_portal_enabled') || ! kovapoint_own_portal_enabled()) {
            return array(
                'success'         => false,
                'opt_in_required' => true,
                'message'         => __('Portal reselling is currently disabled on this website.', 'kovapoint-vtu'),
            );
        }

        $query = http_build_query(array(
            'name'      => sanitize_text_field($name),
            'extension' => sanitize_text_field($extension),
        ));
        return $this->request('/domains/check?' . $query, 'GET', array(), 15);
    }

    /**
     * Initialize a KovaPoint gateway checkout for a Managed Portal order originating on this WP site.
     *
     * @param array $payload Checkout fields.
     * @return array
     */
    public function init_portal_checkout($payload) {
        if (! function_exists('kovapoint_own_portal_enabled') || ! kovapoint_own_portal_enabled()) {
            return array(
                'success'         => false,
                'opt_in_required' => true,
                'message'         => __('Portal reselling is currently disabled on this website.', 'kovapoint-vtu'),
            );
        }

        return $this->request('/portals/checkout', 'POST', $payload, 25);
    }
}
