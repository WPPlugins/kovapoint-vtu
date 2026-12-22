<?php
/**
 * Plugin Name:       KovaPoint VTU & Digital Services
 * Plugin URI:        https://kovapoint.app/wordpress-plugin
 * Description:       All-in-one VTU & digital services plugin. Vend Airtime, SME Data, Bills, Cable TV, Exam PINs, Recharge Cards, Bulk SMS, SMM growth, and access Escrow marketplaces (SocialMart account trading & AssetHub premium apps) with automated user wallets and WooCommerce checkout.
 * Requires PHP:      7.4
 * Author:            KovaPoint Technologies
 * Author URI:        https://kovapoint.app
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kovapoint-vtu
 * Domain Path:       /languages
 * Version:           1.0.11
 */

// If this file is called directly, abort.
if (! defined('WPINC')) {
    die;
}

define('KOVAPOINT_VTU_VERSION', '1.0.11');
define('KOVAPOINT_VTU_FILE', __FILE__);
define('KOVAPOINT_VTU_DIR', plugin_dir_path(__FILE__));
define('KOVAPOINT_VTU_URL', plugin_dir_url(__FILE__));

if (file_exists(KOVAPOINT_VTU_DIR . 'includes/kovapoint-platform-config.php')) {
    require_once KOVAPOINT_VTU_DIR . 'includes/kovapoint-platform-config.php';
}

if (! defined('KOVAPOINT_PLATFORM_URL')) {
    define('KOVAPOINT_PLATFORM_URL', '');
}

if (! function_exists('kovapoint_is_wporg_edition')) {
    /**
     * Whether this build is running as the WordPress.org distribution (no remote ZIP installer or third-party updater).
     *
     * @return bool
     */
    function kovapoint_is_wporg_edition() {
        return defined('KOVAPOINT_WPORG_EDITION') && KOVAPOINT_WPORG_EDITION;
    }
}

define(
    'KOVAPOINT_DEFAULT_API_URL',
    '' !== trim((string) KOVAPOINT_PLATFORM_URL)
        ? rtrim((string) KOVAPOINT_PLATFORM_URL, '/') . '/api/v1'
        : ''
);

/**
 * Resolve the central KovaPoint platform origin (scheme + host) dynamically
 * without hardcoding any domain.
 *
 * Priority:
 *  1. Saved API URL origin (`kovapoint_api_url`)
 *  2. Portal URL returned by the central server during license verification (`kovapoint_portal_url`)
 *  3. Platform origin stamped into the plugin archive when downloaded (`KOVAPOINT_PLATFORM_URL`)
 *  4. Empty string / current request origin fallback if unconfigured
 */
function kovapoint_get_portal_base_url() {
    $candidates = array(
        (string) get_option('kovapoint_api_url', ''),
        (string) get_option('kovapoint_portal_url', ''),
        (string) KOVAPOINT_PLATFORM_URL,
        (string) KOVAPOINT_DEFAULT_API_URL,
    );

    foreach ($candidates as $candidate) {
        $candidate = trim($candidate);
        if ('' === $candidate) {
            continue;
        }
        $parsed = wp_parse_url($candidate);
        if (! empty($parsed['host'])) {
            $scheme = ! empty($parsed['scheme']) ? $parsed['scheme'] : 'https';
            $port   = ! empty($parsed['port']) ? ':' . (int) $parsed['port'] : '';
            return $scheme . '://' . $parsed['host'] . $port;
        }
    }

    return '';
}

/**
 * Build a full URL on the configured KovaPoint central portal (e.g. /portal/wordpress-plugins).
 *
 * @param string $path Path relative to the portal root.
 * @return string
 */
function kovapoint_get_portal_url($path = '') {
    $base = kovapoint_get_portal_base_url();
    if ('' === $base && kovapoint_is_wporg_edition()) {
        $base = 'https://kovapoint.app';
    }
    if ('' === $base) {
        return admin_url('admin.php?page=kovapoint-settings');
    }

    $trimmed = ltrim((string) $path, '/');
    return '' === $trimmed ? $base : $base . '/' . $trimmed;
}

/**
 * Normalize an API endpoint URL cleanly without hardcoding specific domains.
 *
 * @param string $raw_url Raw URL input or saved option.
 * @return string
 */
function kovapoint_normalize_api_url($raw_url) {
    $raw_url = trim((string) $raw_url);
    if ('' === $raw_url) {
        return '';
    }

    if (0 !== strpos($raw_url, 'http://') && 0 !== strpos($raw_url, 'https://')) {
        $raw_url = 'https://' . ltrim($raw_url, '/');
    }

    if (false === strpos($raw_url, '/api/v1') && false === strpos($raw_url, '/api/')) {
        $raw_url = rtrim($raw_url, '/') . '/api/v1';
    }

    return rtrim($raw_url, '/');
}

// Include Core Classes
require_once KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-api-client.php';
require_once KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-license.php';
require_once KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-activator.php';
require_once KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-wallet.php';
require_once KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-gateways.php';
require_once KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-vending.php';
require_once KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-ajax.php';
require_once KOVAPOINT_VTU_DIR . 'includes/public/class-kovapoint-shortcodes.php';
require_once KOVAPOINT_VTU_DIR . 'includes/public/class-kovapoint-dashboard.php';
require_once KOVAPOINT_VTU_DIR . 'includes/public/class-kovapoint-security.php';
require_once KOVAPOINT_VTU_DIR . 'includes/public/class-kovapoint-profile.php';
require_once KOVAPOINT_VTU_DIR . 'includes/public/class-kovapoint-auth.php';
require_once KOVAPOINT_VTU_DIR . 'includes/public/class-kovapoint-seo.php';
require_once KOVAPOINT_VTU_DIR . 'includes/gateways/class-wc-gateway-kovapoint.php';
require_once KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-wc-topup.php';
require_once KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-broadcasts.php';
if (! kovapoint_is_wporg_edition() && file_exists(KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-updater.php')) {
    require_once KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-updater.php';
}
require_once KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-cron.php';
require_once KOVAPOINT_VTU_DIR . 'includes/class-kovapoint-mailer.php';
require_once KOVAPOINT_VTU_DIR . 'includes/admin/class-kovapoint-pricebook.php';
require_once KOVAPOINT_VTU_DIR . 'includes/admin/class-kovapoint-analytics-admin.php';
require_once KOVAPOINT_VTU_DIR . 'includes/admin/class-kovapoint-customers-admin.php';
require_once KOVAPOINT_VTU_DIR . 'includes/admin/class-kovapoint-transactions-admin.php';
require_once KOVAPOINT_VTU_DIR . 'includes/admin/class-kovapoint-shortcodes-admin.php';
require_once KOVAPOINT_VTU_DIR . 'includes/admin/class-kovapoint-knowledgebase-admin.php';
require_once KOVAPOINT_VTU_DIR . 'includes/admin/class-kovapoint-homepage-cms.php';
require_once KOVAPOINT_VTU_DIR . 'includes/admin/class-kovapoint-onboarding.php';
require_once KOVAPOINT_VTU_DIR . 'includes/admin/admin-screens.php';

require_once KOVAPOINT_VTU_DIR . 'includes/admin/admin-settings.php';

require_once KOVAPOINT_VTU_DIR . 'includes/elementor/class-kovapoint-elementor.php';
require_once KOVAPOINT_VTU_DIR . 'includes/gutenberg/class-kovapoint-blocks.php';

// Initialize Core Controllers
Kovapoint_License::init();
Kovapoint_AJAX::init();
Kovapoint_Shortcodes::init();
Kovapoint_Dashboard::init();
Kovapoint_Security::init();
Kovapoint_Profile::init();
Kovapoint_Auth::init();
Kovapoint_SEO::init();
Kovapoint_Gateways::init();
Kovapoint_WC_Topup::init();
Kovapoint_Broadcasts::init();
if (! kovapoint_is_wporg_edition() && class_exists('Kovapoint_Updater')) {
    Kovapoint_Updater::init();
}
Kovapoint_Cron::init();
Kovapoint_Mailer::init();
Kovapoint_Pricebook::init();
Kovapoint_Analytics_Admin::init();
Kovapoint_Customers_Admin::init();
Kovapoint_Transactions_Admin::init();
Kovapoint_Shortcodes_Admin::init();
Kovapoint_Knowledgebase_Admin::init();
Kovapoint_Homepage_CMS::init();
Kovapoint_Onboarding::init();
Kovapoint_Elementor::init();
Kovapoint_Blocks::init();

// Run non-destructive schema & default-option upgrades after in-place plugin updates (on init once rewrite/post types are ready).
add_action('init', array('Kovapoint_Activator', 'maybe_upgrade'), 5);

// Hook WP Pages list state badges (KP Home, KP Dashboard, KP Login, etc.)
add_filter('display_post_states', array('Kovapoint_Activator', 'filter_display_post_states'), 10, 2);

// Register WooCommerce Gateway Hooks (only active when store wallet checkout is enabled)
add_action('plugins_loaded', 'kovapoint_init_gateway_class');
add_filter('woocommerce_payment_gateways', 'kovapoint_add_wallet_gateway');

/**
 * Add Settings and dynamic upgrade links under plugin title on Plugins screen.
 */
add_filter('plugin_action_links_' . plugin_basename(KOVAPOINT_VTU_FILE), function ($links) {
    if (! function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=kovapoint-settings')) . '">' . esc_html__('Settings', 'kovapoint-vtu') . '</a>';
    array_unshift($links, $settings_link);

    $pro_active = is_plugin_active('kovapoint-vtu-pro/kovapoint-vtu-pro.php');
    $ent_active = is_plugin_active('kovapoint-vtu-enterprise/kovapoint-vtu-enterprise.php');

    if (! $pro_active && ! $ent_active) {
        $links['kovapoint_go_pro'] = '<a href="' . esc_url(admin_url('admin.php?page=kovapoint-settings&tab=addons')) . '" style="color:#93003f;font-weight:700;">' . esc_html__('Get KovaPoint Pro', 'kovapoint-vtu') . '</a>';
    } elseif ($pro_active && ! $ent_active) {
        $links['kovapoint_go_enterprise'] = '<a href="' . esc_url(admin_url('admin.php?page=kovapoint-settings&tab=addons')) . '" style="color:#93003f;font-weight:700;">' . esc_html__('Get KovaPoint Enterprise', 'kovapoint-vtu') . '</a>';
    }

    return $links;
});

/**
 * Add helpful documentation & setup links under the plugin description on Plugins screen.
 */
add_filter('plugin_row_meta', function ($links, $plugin_file) {
    if (plugin_basename(KOVAPOINT_VTU_FILE) !== $plugin_file) {
        return $links;
    }

    $extra = array(
        '<a href="' . esc_url(admin_url('admin.php?page=kovapoint-setup')) . '">' . esc_html__('Setup Wizard', 'kovapoint-vtu') . '</a>',
        '<a href="' . esc_url(admin_url('admin.php?page=kovapoint-settings&tab=shortcodes')) . '">' . esc_html__('Shortcodes', 'kovapoint-vtu') . '</a>',
        '<a href="' . esc_url(admin_url('admin.php?page=kovapoint-settings&tab=knowledgebase')) . '">' . esc_html__('Docs &amp; FAQs', 'kovapoint-vtu') . '</a>',
        '<a href="' . esc_url(kovapoint_get_portal_url('/wordpress-theme/download')) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Storefront Theme', 'kovapoint-vtu') . '</a>',
    );

    return array_merge($links, $extra);
}, 10, 2);

/**
 * Dismissible admin recommendation notice for the optional KovaPoint Storefront companion theme.
 * Scoped to WP Dashboard and KovaPoint screens, and permanently hidden once dismissed or when active.
 */
add_action('admin_notices', function () {
    if (! current_user_can('switch_themes') || 'kovapoint-storefront' === get_stylesheet()) {
        return;
    }

    if (get_user_meta(get_current_user_id(), 'kovapoint_dismissed_theme_notice', true)) {
        return;
    }

    $screen    = function_exists('get_current_screen') ? get_current_screen() : null;
    $screen_id = $screen ? (string) $screen->id : '';
    if ('dashboard' !== $screen_id && false === strpos($screen_id, 'kovapoint')) {
        return;
    }

    $theme_exists  = wp_get_theme('kovapoint-storefront')->exists();
    $download_url  = kovapoint_get_portal_url('/wordpress-theme/download');
    $dismiss_nonce = wp_create_nonce('kovapoint_dismiss_theme_notice');
    $activate_url  = wp_nonce_url(
        admin_url('admin.php?page=kovapoint-vtu&kovapoint_activate_storefront=1'),
        'kovapoint_activate_storefront_nonce'
    );
    ?>
    <div id="kp-storefront-theme-notice"
         class="notice notice-info is-dismissible"
         data-nonce="<?php echo esc_attr($dismiss_nonce); ?>"
         data-ajax-url="<?php echo esc_attr(admin_url('admin-ajax.php')); ?>"
         style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;padding:12px 38px 12px 16px;">
        <p style="margin:0;line-height:1.5;">
            <strong><?php echo esc_html__('KovaPoint VTU Storefront Recommendation:', 'kovapoint-vtu'); ?></strong>
            <?php echo esc_html__('KovaPoint VTU works with any theme, and pairs even better with the free white-label KovaPoint Storefront theme.', 'kovapoint-vtu'); ?>
            <?php if (! $theme_exists) : ?>
                <span style="color:#64748b;">
                    <?php echo esc_html__('Download the theme ZIP, then upload it via Appearance -> Themes -> Add New -> Upload Theme.', 'kovapoint-vtu'); ?>
                </span>
            <?php endif; ?>
        </p>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <?php if ($theme_exists) : ?>
                <a href="<?php echo esc_url($activate_url); ?>" class="button button-primary button-small" style="background:#0f7640;border-color:#0f7640;">
                    <?php echo esc_html__('Activate KovaPoint Storefront Theme', 'kovapoint-vtu'); ?>
                </a>
            <?php else : ?>
                <a href="<?php echo esc_url($download_url); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary button-small" style="background:#0f7640;border-color:#0f7640;">
                    <?php echo esc_html__('Download Storefront Theme (.zip)', 'kovapoint-vtu'); ?> &darr;
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php
});

add_action('wp_ajax_kovapoint_dismiss_theme_notice', function () {
    check_ajax_referer('kovapoint_dismiss_theme_notice', 'nonce');
    if (! current_user_can('switch_themes')) {
        wp_send_json_error();
    }
    update_user_meta(get_current_user_id(), 'kovapoint_dismissed_theme_notice', '1');
    wp_send_json_success();
});

add_action('admin_init', function () {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence flag checked before verifying admin nonce below.
    if (empty($_GET['kovapoint_activate_storefront']) || '1' !== sanitize_key(wp_unslash($_GET['kovapoint_activate_storefront']))) {
        return;
    }
    if (! current_user_can('switch_themes') || ! check_admin_referer('kovapoint_activate_storefront_nonce')) {
        return;
    }
    if (wp_get_theme('kovapoint-storefront')->exists()) {
        switch_theme('kovapoint-storefront');
    }
    wp_safe_redirect(admin_url('admin.php?page=kovapoint-vtu'));
    exit;
});

/**
 * Return configured merchant Business Name used for white-label customer UI & checkout.
 *
 * @return string
 */
function kovapoint_business_name() {
    $name = trim((string) get_option('kovapoint_business_name', ''));
    return ! empty($name) ? $name : (get_bloginfo('name') ?: __('Storefront', 'kovapoint-vtu'));
}

/**
 * Resolve sanitized primary & accent brand theme colors shared across Storefront Homepage and Dashboard.
 *
 * @return array{primary: string, accent: string}
 */
function kovapoint_get_brand_colors() {
    $opt_primary = sanitize_hex_color((string) get_option('kovapoint_primary_color', ''));
    $mod_primary = sanitize_hex_color((string) get_theme_mod('kps_primary_color', ''));
    $opt_accent  = sanitize_hex_color((string) get_option('kovapoint_accent_color', ''));
    $mod_accent  = sanitize_hex_color((string) get_theme_mod('kps_accent_color', ''));

    return array(
        'primary' => $opt_primary ?: ($mod_primary ?: '#0f7640'),
        'accent'  => $opt_accent ?: ($mod_accent ?: '#10b981'),
    );
}

/**
 * Format a Nigerian virtual bank name as "Full Bank Name (ABBR)", e.g. "9Payment Service Bank (9PSB)".
 *
 * @param string $bank_name     Raw bank name.
 * @param string $bank_code     Optional bank code.
 * @param string $provider_code Optional gateway slug.
 * @return string
 */
function kovapoint_format_bank_display($bank_name, $bank_code = '', $provider_code = '') {
    $raw      = trim((string) $bank_name);
    $code     = trim((string) $bank_code);
    $provider = strtolower(trim((string) $provider_code));
    $lower    = strtolower($raw);

    $map = array(
        array('codes' => array('120001'), 'terms' => array('9payment', '9psb', '9 payment'), 'full' => '9Payment Service Bank', 'abbr' => '9PSB'),
        array('codes' => array('035', '000017'), 'terms' => array('wema'), 'full' => 'Wema Bank', 'abbr' => 'WEMA'),
        array('codes' => array('50515'), 'terms' => array('moniepoint'), 'full' => 'Moniepoint Microfinance Bank', 'abbr' => 'MONIEPOINT'),
        array('codes' => array('232'), 'terms' => array('sterling'), 'full' => 'Sterling Bank', 'abbr' => 'STERLING'),
        array('codes' => array('070'), 'terms' => array('fidelity'), 'full' => 'Fidelity Bank', 'abbr' => 'FIDELITY'),
        array('codes' => array('101'), 'terms' => array('providus'), 'full' => 'Providus Bank', 'abbr' => 'PROVIDUS'),
        array('codes' => array('102'), 'terms' => array('titan'), 'full' => 'Titan Trust Bank', 'abbr' => 'TITAN'),
        array('codes' => array('566'), 'terms' => array('vfd', 'v bank', 'vbank'), 'full' => 'VFD Microfinance Bank', 'abbr' => 'VFD'),
        array('codes' => array('999991'), 'terms' => array('palmpay'), 'full' => 'PalmPay', 'abbr' => 'PALMPAY'),
        array('codes' => array('999992'), 'terms' => array('opay', 'paycom'), 'full' => 'OPay Digital Services', 'abbr' => 'OPAY'),
        array('codes' => array('50211'), 'terms' => array('kuda'), 'full' => 'Kuda Microfinance Bank', 'abbr' => 'KUDA'),
        array('codes' => array('999240'), 'terms' => array('safehaven', 'safe haven'), 'full' => 'SafeHaven Microfinance Bank', 'abbr' => 'SAFEHAVEN'),
        array('codes' => array('044'), 'terms' => array('access bank'), 'full' => 'Access Bank', 'abbr' => 'ACCESS'),
        array('codes' => array('057'), 'terms' => array('zenith'), 'full' => 'Zenith Bank', 'abbr' => 'ZENITH'),
        array('codes' => array('058'), 'terms' => array('guaranty trust', 'gtbank', 'gtb'), 'full' => 'Guaranty Trust Bank', 'abbr' => 'GTBank'),
    );

    foreach ($map as $entry) {
        if ('' !== $code && in_array($code, $entry['codes'], true)) {
            return $entry['full'] . ' (' . $entry['abbr'] . ')';
        }
        foreach ($entry['terms'] as $term) {
            if ('' !== $lower && false !== strpos($lower, $term)) {
                return $entry['full'] . ' (' . $entry['abbr'] . ')';
            }
        }
    }

    if ('' === $raw && 'payvessel' === $provider) {
        return '9Payment Service Bank (9PSB)';
    }

    return '' !== $raw ? $raw : __('Dedicated Bank Account', 'kovapoint-vtu');
}

/**
 * Check whether an optional KovaPoint add-on plugin extension is installed & active.
 *
 * @param string $capability Feature key (e.g. 'dva', 'pro_services', 'enterprise').
 * @return bool
 */
function kovapoint_tier_allows($capability) {
    if ('dva' === $capability) {
        return class_exists('Kovapoint_DVA');
    }
    if (in_array($capability, array('pro_services', 'utilities'), true)) {
        return class_exists('Kovapoint_Pro_Services');
    }
    if ('p2p' === $capability) {
        return defined('KOVAPOINT_VTU_PRO_VERSION');
    }

    return (bool) apply_filters('kovapoint_enterprise_unlocked', false);
}

/**
 * Return configured manual bank transfer accounts array for storefront wallet funding.
 *
 * @return array<int, array<string, string>>
 */
function kovapoint_manual_bank_accounts() {
    $accounts = get_option('kovapoint_manual_bank_accounts', null);
    if (! is_array($accounts)) {
        Kovapoint_Activator::migrate_legacy_manual_banks();
        $accounts = get_option('kovapoint_manual_bank_accounts', array());
    }

    $clean = array();
    if (is_array($accounts)) {
        foreach ($accounts as $row) {
            if (! is_array($row)) {
                continue;
            }
            $bname = trim((string) ($row['bank_name'] ?? ''));
            $bacct = trim((string) ($row['account_number'] ?? ''));
            $bhold = trim((string) ($row['account_name'] ?? ''));
            if (! empty($bname) && ! empty($bacct)) {
                $clean[] = array(
                    'bank_name'      => $bname,
                    'account_number' => $bacct,
                    'account_name'   => $bhold,
                );
            }
        }
    }

    return $clean;
}

/**
 * Return whether Manual Bank Transfer wallet funding is explicitly enabled by the site owner.
 *
 * @return bool
 */
function kovapoint_manual_bank_enabled() {
    $flag = get_option('kovapoint_manual_bank_enabled', null);
    if (null === $flag) {
        return ! empty(kovapoint_manual_bank_accounts());
    }
    return in_array((string) $flag, array('1', 'yes', 'on', 'true'), true);
}

/**
 * Return whether the optional "Own a VTU Portal" affiliate showcase is enabled (opt-in, off by default).
 *
 * @return bool
 */
function kovapoint_own_portal_enabled() {
    $flag = get_option('kovapoint_own_portal_enabled', '0');
    return in_array((string) $flag, array('1', 'yes', 'on', 'true'), true);
}

/**
 * Global helper to access the API client instance
 *
 * @return Kovapoint_API_Client
 */
function kovapoint_api() {
    static $client = null;
    if (null === $client) {
        $client = new Kovapoint_API_Client();
    }
    return $client;
}

/**
 * Global helper to access the Wallet manager instance
 *
 * @return Kovapoint_Wallet
 */
function kovapoint_wallet() {
    static $wallet = null;
    if (null === $wallet) {
        $wallet = new Kovapoint_Wallet();
    }
    return $wallet;
}

/**
 * The code that runs during plugin activation.
 */
function kovapoint_vtu_activate() {
    Kovapoint_Activator::activate();
}
register_activation_hook(__FILE__, 'kovapoint_vtu_activate');

/**
 * The code that runs during plugin deactivation.
 */
function kovapoint_vtu_deactivate() {
    delete_transient('kovapoint_connection_status');
    if (class_exists('Kovapoint_Cron')) {
        Kovapoint_Cron::clear_scheduled();
    }
}
register_deactivation_hook(__FILE__, 'kovapoint_vtu_deactivate');

/**
 * Handle optional cleanup during deactivation triggered from Plugins screen modal.
 */
add_action('admin_init', function () {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence flag checked before verifying admin nonce on line below.
    if (empty($_GET['kovapoint_deactivate_purge']) || '1' !== sanitize_key(wp_unslash($_GET['kovapoint_deactivate_purge']))) {
        return;
    }
    if (! current_user_can('activate_plugins') || ! check_admin_referer('kovapoint_deactivate_purge_nonce')) {
        return;
    }

    if (! function_exists('deactivate_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    deactivate_plugins(plugin_basename(KOVAPOINT_VTU_FILE));

    if (! empty($_GET['purge_data'])) {
        Kovapoint_Activator::purge_all_data(false);
    } elseif (! empty($_GET['remember_uninstall'])) {
        update_option('kovapoint_delete_data_on_uninstall', 'yes');
    }

    wp_safe_redirect(admin_url('plugins.php?deactivate=true'));
    exit;
});

/**
 * Render Deactivate Data Cleanup Modal on Plugins screen (all checkboxes unchecked by default).
 */
add_action('admin_footer-plugins.php', function () {
    if (! current_user_can('activate_plugins')) {
        return;
    }
    $purge_base_url = wp_nonce_url(
        admin_url('plugins.php?kovapoint_deactivate_purge=1'),
        'kovapoint_deactivate_purge_nonce'
    );
    $plugin_slug = plugin_basename(KOVAPOINT_VTU_FILE);
    ?>
    <div id="kp-deact-modal"
         data-slug="<?php echo esc_attr($plugin_slug); ?>"
         data-purge-base="<?php echo esc_attr($purge_base_url); ?>"
         style="display:none;position:fixed;inset:0;background:rgba(15,23,42,0.55);z-index:99999;align-items:center;justify-content:center;padding:20px;">
        <div style="width:100%;max-width:460px;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 20px 50px rgba(15,23,42,0.28);">
            <div style="background:#0f172a;color:#ffffff;padding:18px 22px;">
                <h3 style="margin:0;color:#ffffff;font-size:17px;font-weight:700;"><?php echo esc_html__('Deactivate KovaPoint VTU', 'kovapoint-vtu'); ?></h3>
            </div>
            <div style="padding:22px;">
                <p style="margin:0 0 14px;font-size:13px;color:#475569;line-height:1.5;">
                    <?php echo esc_html__('By default, your wallets, transactions, portal pages, and settings are kept safe when you deactivate or uninstall.', 'kovapoint-vtu'); ?>
                </p>

                <label style="display:flex;align-items:flex-start;gap:10px;padding:12px;border:1px solid #fecaca;background:#fef2f2;border-radius:8px;margin-bottom:10px;cursor:pointer;">
                    <input type="checkbox" id="kp-deact-purge-cb" style="margin-top:3px;" />
                    <span style="font-size:13px;color:#991b1b;font-weight:600;">
                        <?php echo esc_html__('Delete ALL installation data now (database tables, wallets, portal pages, Elementor templates & settings)', 'kovapoint-vtu'); ?>
                    </span>
                </label>

                <label style="display:flex;align-items:flex-start;gap:10px;padding:10px 12px;border:1px solid #e2e8f0;background:#f8fafc;border-radius:8px;margin-bottom:18px;cursor:pointer;">
                    <input type="checkbox" id="kp-deact-uninstall-cb" style="margin-top:3px;" />
                    <span style="font-size:12px;color:#334155;">
                        <?php echo esc_html__('Also delete all data if I later click Delete / Uninstall on the Plugins screen', 'kovapoint-vtu'); ?>
                    </span>
                </label>

                <div style="display:flex;justify-content:flex-end;gap:10px;">
                    <button type="button" id="kp-deact-cancel" class="button button-secondary"><?php echo esc_html__('Cancel', 'kovapoint-vtu'); ?></button>
                    <button type="button" id="kp-deact-confirm" class="button button-primary" style="background:#0f7640;border-color:#0f7640;"><?php echo esc_html__('Confirm & Deactivate', 'kovapoint-vtu'); ?></button>
                </div>
            </div>
        </div>
    </div>
    <?php
});

/**
 * Add Top-level Admin Menu for KovaPoint
 */
add_action('admin_menu', function () {
    add_menu_page(
        __('KovaPoint VTU', 'kovapoint-vtu'),
        __('KovaPoint VTU', 'kovapoint-vtu'),
        'manage_options',
        'kovapoint-vtu',
        'kovapoint_vtu_admin_dashboard',
        plugins_url('assets/images/icon-white.png', __FILE__),
        30
    );

    add_submenu_page(
        'kovapoint-vtu',
        __('Dashboard & Matrix', 'kovapoint-vtu'),
        __('Dashboard', 'kovapoint-vtu'),
        'manage_options',
        'kovapoint-vtu',
        'kovapoint_vtu_admin_dashboard'
    );

    // Hidden direct route preserved for backwards compatibility (linked inside Customers & Wallets tab)
    add_submenu_page(
        null,
        __('Customer Wallets & Ledger', 'kovapoint-vtu'),
        __('User Wallets', 'kovapoint-vtu'),
        'manage_options',
        'kovapoint-wallets',
        'kovapoint_vtu_admin_wallets'
    );

    // Hidden direct route preserved for backwards compatibility (linked inside Settings -> Add-ons tab)
    add_submenu_page(
        null,
        __('Add-ons & License Activation', 'kovapoint-vtu'),
        __('Add-ons', 'kovapoint-vtu'),
        'manage_options',
        'kovapoint-addons',
        'kovapoint_vtu_admin_addons'
    );
}, 10);

add_action('admin_menu', function () {
    add_submenu_page(
        'kovapoint-vtu',
        __('Pricebook, Anti-Loss & Packages', 'kovapoint-vtu'),
        __('Pricebook & Packages', 'kovapoint-vtu'),
        'manage_options',
        'kovapoint-pricebook',
        array('Kovapoint_Pricebook', 'render_admin_screen')
    );
}, 25);

add_action('admin_menu', function () {
    add_submenu_page(
        'kovapoint-vtu',
        __('Settings, Add-ons & Help', 'kovapoint-vtu'),
        __('Settings & Help', 'kovapoint-vtu'),
        'manage_options',
        'kovapoint-settings',
        'kovapoint_vtu_admin_settings'
    );
}, 45);

/**
 * Enqueue Admin & Public Plugin Scripts/Styles cleanly via WordPress Enqueue APIs
 */
add_action('admin_enqueue_scripts', function ($hook_suffix) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page slug check for enqueuing scripts.
    $page_slug = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    $is_kovapoint_screen = (0 === strpos($page_slug, 'kovapoint'));

    // Keep sidebar menu icon sizing strictly scoped without loading full plugin CSS on non-plugin admin pages.
    if (function_exists('wp_add_inline_style')) {
        wp_add_inline_style(
            'admin-menu',
            '.toplevel_page_kovapoint-vtu .wp-menu-image img{max-width:20px;max-height:20px;padding-top:6px;object-fit:contain;}'
        );
    }

    if ($is_kovapoint_screen) {
        wp_enqueue_style(
            'kovapoint-admin-css',
            KOVAPOINT_VTU_URL . 'assets/css/kovapoint-admin.css',
            array(),
            KOVAPOINT_VTU_VERSION
        );
    }

    if ('plugins.php' === $hook_suffix || 'index.php' === $hook_suffix || $is_kovapoint_screen) {
        wp_enqueue_script(
            'kovapoint-admin-js',
            KOVAPOINT_VTU_URL . 'assets/js/kovapoint-admin.js',
            array(),
            KOVAPOINT_VTU_VERSION,
            true
        );
    }
});

add_filter('admin_body_class', function ($classes) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page slug check for layout body class.
    $page_slug = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if (0 === strpos($page_slug, 'kovapoint')) {
        $classes .= ' kovapoint-admin-page';
    }
    return $classes;
});

add_action('wp_enqueue_scripts', function () {
    wp_register_style(
        'kovapoint-terminal-css',
        KOVAPOINT_VTU_URL . 'assets/css/kovapoint-terminal.css',
        array(),
        KOVAPOINT_VTU_VERSION
    );
    $brand_colors = kovapoint_get_brand_colors();
    wp_add_inline_style(
        'kovapoint-terminal-css',
        sprintf(
            ':root{--kp-brand-primary:%s;--kp-brand-accent:%s;--kp-edata-primary:%s;--kp-edata-accent:%s;}',
            esc_attr($brand_colors['primary']),
            esc_attr($brand_colors['accent']),
            esc_attr($brand_colors['primary']),
            esc_attr($brand_colors['accent'])
        )
    );
    wp_register_script(
        'kovapoint-portal-ui',
        KOVAPOINT_VTU_URL . 'assets/js/kovapoint-portal-ui.js',
        array(),
        KOVAPOINT_VTU_VERSION,
        true
    );
});

