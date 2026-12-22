<?php
/**
 * KovaPoint Server-Verified Licensing (WordPress.org Compliant Edition)
 *
 * Verifies commercial Pro / Enterprise license keys via WordPress HTTP API (`wp_remote_post`)
 * without downloading remote plugin/theme archives or invoking custom updaters.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_License {

    const OPTION_ATTESTATION = 'kovapoint_license_attestation';
    const OPTION_INSTANCE_ID = 'kovapoint_site_instance_salt';

    /**
     * Register license heartbeat and dashboard AJAX endpoint.
     */
    public static function init() {
        add_action('wp_ajax_kovapoint_activate_addon', array(__CLASS__, 'ajax_activate_addon'));
    }

    /**
     * Return normalized domain host for the current WordPress site.
     *
     * @return string
     */
    public static function get_site_domain() {
        $host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        if (0 === strpos($host, 'www.')) {
            $host = substr($host, 4);
        }
        return trim($host);
    }

    /**
     * Return an installation-unique fingerprint tied to DB salt + home_url + ABSPATH.
     *
     * @return string
     */
    public static function get_instance_id() {
        $salt = (string) get_option(self::OPTION_INSTANCE_ID, '');
        if (empty($salt)) {
            $salt = wp_generate_password(32, false);
            update_option(self::OPTION_INSTANCE_ID, $salt, false);
        }
        return hash('sha256', $salt . '|' . self::get_site_domain() . '|' . ABSPATH);
    }

    /**
     * Compute local integrity HMAC using WordPress installation secret salts.
     *
     * @param string $key         License key.
     * @param string $tier        Normalized tier slug.
     * @param string $domain      Bound domain.
     * @param string $instance_id Site installation ID.
     * @return string
     */
    protected static function sign_local_attestation($key, $tier, $domain, $instance_id) {
        $secret = (defined('AUTH_KEY') ? AUTH_KEY : '') . '|' . (defined('SECURE_AUTH_KEY') ? SECURE_AUTH_KEY : 'kovapoint_salt');
        return hash_hmac('sha256', "{$key}|{$tier}|{$domain}|{$instance_id}", $secret);
    }

    /**
     * Validate local HMAC-signed, domain-bound attestation and return verified tier
     * ('free'|'pro'|'enterprise') or null when unlicensed / invalid / mismatched.
     *
     * @return string|null
     */
    protected static function resolve_verified_attestation_tier() {
        $att = get_option(self::OPTION_ATTESTATION, null);
        if (! is_array($att) || empty($att['key']) || empty($att['tier']) || empty($att['sig'])) {
            return null;
        }

        $current_domain   = self::get_site_domain();
        $current_instance = self::get_instance_id();

        if (strtolower((string) ($att['domain'] ?? '')) !== $current_domain) {
            return null;
        }
        if ((string) ($att['instance'] ?? '') !== $current_instance) {
            return null;
        }

        $expected = self::sign_local_attestation($att['key'], $att['tier'], $att['domain'], $att['instance']);
        if (! hash_equals($expected, (string) $att['sig'])) {
            return null;
        }

        return strtolower((string) $att['tier']);
    }

    /**
     * Check whether the current installation holds a verified active license at or above $required_tier.
     *
     * @param string $required_tier 'free', 'pro', or 'enterprise'.
     * @return bool
     */
    public static function is_tier_verified($required_tier = 'pro') {
        $verified = self::resolve_verified_attestation_tier();
        if (null === $verified) {
            return false;
        }

        $req = strtolower((string) $required_tier);
        if ('enterprise' === $req) {
            return 'enterprise' === $verified;
        }
        if ('pro' === $req) {
            return in_array($verified, array('pro', 'enterprise'), true);
        }
        return in_array($verified, array('free', 'pro', 'enterprise'), true);
    }

    /**
     * Whether any valid KovaPoint license (Free, Pro, or Enterprise) is active on this site.
     *
     * @return bool
     */
    public static function has_active_license() {
        return null !== self::resolve_verified_attestation_tier();
    }

    /**
     * Return verified license tier slug ('free', 'pro', or 'enterprise'), defaulting to 'free'.
     *
     * @return string
     */
    public static function get_verified_tier() {
        $tier = self::resolve_verified_attestation_tier();
        return $tier ? $tier : 'free';
    }

    /**
     * Persist server-verified local attestation token cleanly.
     *
     * @param string $license_key  Raw license key.
     * @param string $tier_slug    'free'|'pro'|'enterprise'|'wp-*'.
     * @param string $bound_domain Bound domain from server (defaults to current host).
     */
    public static function store_verified_attestation($license_key, $tier_slug, $bound_domain = '') {
        $tier = strtolower(str_replace('wp-', '', (string) $tier_slug));
        if (! in_array($tier, array('free', 'pro', 'enterprise'), true)) {
            $tier = 'free';
        }
        $domain   = ! empty($bound_domain) ? strtolower(trim($bound_domain)) : self::get_site_domain();
        $instance = self::get_instance_id();

        $att = array(
            'key'         => trim((string) $license_key),
            'tier'        => $tier,
            'domain'      => $domain,
            'instance'    => $instance,
            'verified_at' => time(),
            'sig'         => self::sign_local_attestation(trim((string) $license_key), $tier, $domain, $instance),
        );

        update_option(self::OPTION_ATTESTATION, $att, false);
        update_option('kovapoint_active_tier_slug', $tier);
    }

    /**
     * Clear local license attestation when server reports revocation or mismatch.
     *
     * @param string|null $reason Optional reason string from server.
     */
    public static function handle_tamper_signal($reason = null) {
        delete_option(self::OPTION_ATTESTATION);
        update_option('kovapoint_active_tier_slug', 'free');
        delete_transient('kovapoint_services_catalog');

        if (! empty($reason) && is_string($reason)) {
            update_option('kovapoint_last_license_alert', sanitize_text_field($reason), false);
        }
    }

    /**
     * Resolve base API URL cleanly matching Kovapoint_API_Client normalization.
     *
     * @return string
     */
    protected static function get_api_base_url() {
        $raw = trim((string) get_option('kovapoint_api_url', KOVAPOINT_DEFAULT_API_URL));
        if (empty($raw)) {
            $raw = KOVAPOINT_DEFAULT_API_URL;
        }
        if (function_exists('kovapoint_normalize_api_url')) {
            return kovapoint_normalize_api_url($raw);
        }
        if (false === strpos($raw, '/api/v1') && false === strpos($raw, '/api/')) {
            $raw = rtrim($raw, '/') . '/api/v1';
        }
        return rtrim($raw, '/');
    }

    /**
     * Activate & bind a license key on the central server for this single WordPress installation.
     *
     * @param string $license_key License key entered by administrator.
     * @return array{success: bool, message: string, tier?: string, data?: array}
     */
    public static function activate_license($license_key) {
        $license_key = trim(sanitize_text_field($license_key));
        if (empty($license_key)) {
            return array('success' => false, 'message' => __('Please enter a valid license key.', 'kovapoint-vtu'));
        }

        $api_base = self::get_api_base_url();
        if (empty($api_base)) {
            return array('success' => false, 'message' => __('KovaPoint API Endpoint URL is not configured. Save your platform API URL in Settings first.', 'kovapoint-vtu'));
        }

        $url = $api_base . '/licenses/activate';
        $res = wp_remote_post($url, array(
            'timeout'   => 25,
            'sslverify' => apply_filters('kovapoint_ssl_verify', true),
            'headers'   => array(
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
                'X-Client'     => 'wordpress-plugin',
            ),
            'body'      => wp_json_encode(array(
                'license_key'      => $license_key,
                'domain'           => self::get_site_domain(),
                'php_version'      => PHP_VERSION,
                'laravel_version'  => KOVAPOINT_VTU_VERSION,
                'server_signature' => self::get_instance_id(),
            )),
        ));

        if (is_wp_error($res)) {
            return array('success' => false, 'message' => $res->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($res);
        $body = json_decode(wp_remote_retrieve_body($res), true);

        if ($code < 200 || $code >= 300 || empty($body['success'])) {
            return array(
                'success' => false,
                'message' => $body['message'] ?? __('License verification failed on central server.', 'kovapoint-vtu'),
            );
        }

        $tier_slug    = strtolower(str_replace('wp-', '', (string) ($body['tier_slug'] ?? 'free')));
        $bound_domain = (string) ($body['bound_domain'] ?? self::get_site_domain());

        update_option('kovapoint_license_key', $license_key);
        if (! empty($body['portal_url'])) {
            update_option('kovapoint_portal_url', esc_url_raw(rtrim((string) $body['portal_url'], '/')), false);
        }
        if (! empty($body['owner_referral_code'])) {
            update_option('kovapoint_owner_referral_code', sanitize_text_field((string) $body['owner_referral_code']), false);
        }
        if (isset($body['own_portal_commission_percent'])) {
            update_option('kovapoint_own_portal_commission_pct', floatval($body['own_portal_commission_percent']), false);
        }
        if (! empty($body['secret_token']) && empty(get_option('kovapoint_api_key', ''))) {
            update_option('kovapoint_api_key', trim((string) $body['secret_token']));
        }
        delete_option('kovapoint_last_license_alert');
        delete_transient('kovapoint_services_catalog');

        self::store_verified_attestation($license_key, $tier_slug, $bound_domain);
        kovapoint_api()->test_connection();

        return array(
            'success' => true,
            'tier'    => $tier_slug,
            'message' => $body['message'] ?? __('License activated and bound to this site.', 'kovapoint-vtu'),
            'data'    => $body,
        );
    }

    /**
     * Periodic 12-hour server heartbeat to enforce single-site binding & revocations.
     */
    public static function maybe_run_heartbeat() {
        if (! is_admin() || wp_doing_ajax() || ! current_user_can('manage_options')) {
            return;
        }

        $att = get_option(self::OPTION_ATTESTATION, null);
        if (! is_array($att) || empty($att['key'])) {
            return;
        }

        if (get_transient('kovapoint_license_hb_checked')) {
            return;
        }
        set_transient('kovapoint_license_hb_checked', '1', 12 * HOUR_IN_SECONDS);

        $api_base = self::get_api_base_url();
        if (empty($api_base)) {
            return;
        }

        $url = $api_base . '/licenses/validate';
        $res = wp_remote_post($url, array(
            'timeout'   => 12,
            'sslverify' => apply_filters('kovapoint_ssl_verify', true),
            'headers'   => array(
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
                'X-Client'     => 'wordpress-plugin',
            ),
            'body'      => wp_json_encode(array(
                'license_key'      => $att['key'],
                'domain'           => self::get_site_domain(),
                'server_signature' => self::get_instance_id(),
            )),
        ));

        if (is_wp_error($res)) {
            return;
        }

        $body = json_decode(wp_remote_retrieve_body($res), true);
        if (! is_array($body)) {
            return;
        }

        if (empty($body['valid'])) {
            self::handle_tamper_signal($body['reason'] ?? 'LICENSE_REVOKED');
        } elseif (! empty($body['tier_slug'])) {
            self::store_verified_attestation(
                $att['key'],
                $body['tier_slug'],
                $body['bound_domain'] ?? self::get_site_domain()
            );
        }
    }

    /**
     * Verify & bind an add-on license key. In the WordPress.org edition, add-on ZIPs
     * must be uploaded manually via Plugins -> Add New -> Upload Plugin.
     *
     * @param string $addon_tier  'pro' or 'enterprise'.
     * @param string $license_key License key provided by admin.
     * @return array{success: bool, message: string, tier?: string}
     */
    public static function activate_and_install_addon($addon_tier, $license_key) {
        $addon_tier = in_array($addon_tier, array('pro', 'enterprise'), true) ? $addon_tier : 'pro';

        $act = self::activate_license($license_key);
        if (empty($act['success'])) {
            return $act;
        }

        $verified_tier = $act['tier'] ?? 'free';
        if ('enterprise' === $addon_tier && 'enterprise' !== $verified_tier) {
            return array(
                'success' => false,
                'message' => __('The entered license key does not belong to an Enterprise tier plan.', 'kovapoint-vtu'),
            );
        }
        if ('pro' === $addon_tier && ! in_array($verified_tier, array('pro', 'enterprise'), true)) {
            return array(
                'success' => false,
                'message' => __('The entered Service Connection Key is not linked to a KovaPoint Pro SaaS service plan.', 'kovapoint-vtu'),
            );
        }

        if (! function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugin_slug = "kovapoint-vtu-{$addon_tier}";
        $plugin_file = "{$plugin_slug}/{$plugin_slug}.php";

        if (! file_exists(WP_PLUGIN_DIR . '/' . $plugin_file)) {
            return array(
                'success' => true,
                'tier'    => $verified_tier,
                'message' => sprintf(
                    /* translators: %s: value (Service Connection Key verified! Next, download your %s companion module...) */
                    __('Service Connection Key verified! Next, download your %s companion plugin ZIP from your KovaPoint account and upload it via Plugins -> Add New -> Upload Plugin.', 'kovapoint-vtu'),
                    ucfirst($addon_tier)
                ),
            );
        }

        if (! is_plugin_active($plugin_file) && current_user_can('activate_plugins')) {
            $activated = activate_plugin($plugin_file);
            if (is_wp_error($activated)) {
                return array('success' => false, 'message' => $activated->get_error_message());
            }
        }

        return array(
            'success' => true,
            'tier'    => $verified_tier,
            /* translators: %s: value (%s Add-on verified and activated!) */
            'message' => sprintf(__('%s Add-on verified and activated!', 'kovapoint-vtu'), ucfirst($addon_tier)),
        );
    }

    /**
     * Activate the locally installed KovaPoint Storefront Theme if present.
     *
     * @param bool $force_reinstall Unused in WordPress.org edition (no remote theme downloads).
     * @return array{success: bool, message: string}
     */
    public static function install_and_activate_theme($force_reinstall = false) {
        if (! current_user_can('switch_themes')) {
            return array('success' => false, 'message' => __('Theme management permission is required.', 'kovapoint-vtu'));
        }

        $theme_dir = get_theme_root() . '/kovapoint-storefront';
        if (! is_dir($theme_dir)) {
            return array(
                'success' => false,
                'message' => __('Please upload the KovaPoint Storefront Theme ZIP via Appearance -> Themes -> Add New -> Upload Theme first, or keep using your current theme with shortcodes.', 'kovapoint-vtu'),
            );
        }

        wp_clean_themes_cache();
        if (get_stylesheet() !== 'kovapoint-storefront') {
            switch_theme('kovapoint-storefront');
        }

        return array(
            'success' => true,
            'message' => __('KovaPoint Storefront Theme activated cleanly!', 'kovapoint-vtu'),
        );
    }

    /**
     * AJAX handler for Dashboard "Activate Pro / Enterprise Add-on".
     */
    public static function ajax_activate_addon() {
        check_ajax_referer('kovapoint_dashboard_addon_nonce', 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions.', 'kovapoint-vtu')));
        }

        $addon_tier  = sanitize_key($_POST['addon'] ?? 'pro');
        $license_key = sanitize_text_field(wp_unslash($_POST['license_key'] ?? ''));

        $res = self::activate_and_install_addon($addon_tier, $license_key);
        if (! empty($res['success'])) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res);
        }
    }
}
