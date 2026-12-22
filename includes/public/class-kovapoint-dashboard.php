<?php
/**
 * KovaPoint User Dashboard ([kovapoint_dashboard]) — MSORG / Husmodata App Shell
 *
 * Provides the complete logged-in VTU & Digital Services User Dashboard layout:
 *  - Left dark/emerald vertical navigation sidebar (responsive mobile drawer)
 *  - Classic MSORG / Husmodata top summary cards (Wallet Balance w/ eye toggle,
 *    Dedicated Bank / Auto-Funding card, Referral Bonus & Tier card)
 *  - Separated single-service terminal workspace (zero monolithic multi-tab bar)
 *  - Recent transactions ledger & tier-filtered quick action grid
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Dashboard {

    /**
     * Hook shortcode registration and customer login redirect to User Dashboard.
     */
    public static function init() {
        add_shortcode('kovapoint_dashboard', array(__CLASS__, 'render_dashboard'));
        add_filter('login_redirect', array(__CLASS__, 'redirect_customer_to_dashboard'), 20, 3);
    }

    /**
     * Provision the [kovapoint_dashboard] page safely when missing without altering permalink settings.
     */
    public static function ensure_dashboard_page_exists() {
        if (wp_doing_ajax() || wp_doing_cron()) {
            return;
        }
        $dash_id = absint(get_option('kovapoint_dashboard_page_id', 0));
        if ($dash_id && 'publish' === get_post_status($dash_id)) {
            return;
        }
        if (class_exists('Kovapoint_Activator') && method_exists('Kovapoint_Activator', 'ensure_portal_pages')) {
            Kovapoint_Activator::ensure_portal_pages(array('dashboard'), false);
        }
    }

    /**
     * Route non-admin customers logging in directly to the VTU User Dashboard instead of wp-admin.
     */
    public static function redirect_customer_to_dashboard($redirect_to, $requested_redirect_to, $user) {
        if (! is_object($user) || is_wp_error($user) || user_can($user, 'manage_options')) {
            return $redirect_to;
        }
        $dash_id = absint(get_option('kovapoint_dashboard_page_id', 0));
        if ($dash_id && 'publish' === get_post_status($dash_id)) {
            if (empty($requested_redirect_to) || false !== strpos((string) $requested_redirect_to, 'wp-admin')) {
                return get_permalink($dash_id);
            }
        }
        return $redirect_to;
    }

    /**
     * Return tier-filtered service navigation & quick action items.
     *
     * @return array<int, array<string, string>>
     */
    public static function get_nav_items() {
        $is_pro = function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('pro_services');
        $is_ent = function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('enterprise');

        $items = array(
            array('slug' => 'overview', 'group' => 'main', 'icon' => '&#127968;', 'color' => '#0f7640', 'bg' => '#ecfdf5', 'label' => 'Dashboard', 'desc' => 'Account summary & balance'),
            array('slug' => 'data', 'group' => 'services', 'icon' => '&#128246;', 'color' => '#d97706', 'bg' => '#fef3c7', 'label' => 'Buy Data', 'desc' => 'MTN, Airtel, Glo & 9mobile'),
            array('slug' => 'airtime', 'group' => 'services', 'icon' => '&#9742;', 'color' => '#2563eb', 'bg' => '#dbeafe', 'label' => 'Buy Airtime', 'desc' => 'Instant VTU recharge'),
        );

        if ($is_pro) {
            $items = array_merge($items, array(
                array('slug' => 'electricity', 'group' => 'services', 'icon' => '&#9889;', 'color' => '#b45309', 'bg' => '#fef3c7', 'label' => 'Electricity Bill', 'desc' => 'Prepaid & Postpaid DisCos'),
                array('slug' => 'cable', 'group' => 'services', 'icon' => '&#128250;', 'color' => '#7c3aed', 'bg' => '#ede9fe', 'label' => 'Cable TV', 'desc' => 'DStv, GOtv & StarTimes'),
                array('slug' => 'exam', 'group' => 'services', 'icon' => '&#127891;', 'color' => '#047857', 'bg' => '#d1fae5', 'label' => 'Exam PINs', 'desc' => 'WAEC, NECO & NABTEB'),
                array('slug' => 'card_printing', 'group' => 'services', 'icon' => '&#128424;', 'color' => '#0f766e', 'bg' => '#ccfbf1', 'label' => 'Recharge Card Print', 'desc' => 'Print branded airtime PINs'),
                array('slug' => 'data_pin', 'group' => 'services', 'icon' => '&#127991;', 'color' => '#0369a1', 'bg' => '#e0f2fe', 'label' => 'Data PIN Print', 'desc' => 'Generate data vouchers'),
                array('slug' => 'bulk_sms', 'group' => 'services', 'icon' => '&#128172;', 'color' => '#4338ca', 'bg' => '#e0e7ff', 'label' => 'Bulk SMS', 'desc' => 'Custom Sender ID alerts'),
                array('slug' => 'smm', 'group' => 'services', 'icon' => '&#128640;', 'color' => '#be185d', 'bg' => '#fce7f3', 'label' => 'SMM Boost', 'desc' => 'Social growth campaigns'),
                array('slug' => 'airtime_to_cash', 'group' => 'services', 'icon' => '&#128176;', 'color' => '#15803d', 'bg' => '#dcfce7', 'label' => 'Airtime to Cash', 'desc' => 'Convert airtime to wallet'),
                array('slug' => 'socialmart', 'group' => 'services', 'icon' => '&#128722;', 'color' => '#6d28d9', 'bg' => '#ede9fe', 'label' => 'SocialMart', 'desc' => 'Social account escrow'),
                array('slug' => 'assethub', 'group' => 'services', 'icon' => '&#128188;', 'color' => '#0f7640', 'bg' => '#dcfce7', 'label' => 'AssetHub', 'desc' => 'Apps & software escrow'),
            ));
        }

        if ($is_ent) {
            $items = array_merge($items, array(
                array('slug' => 'kyc', 'group' => 'services', 'icon' => '&#128196;', 'color' => '#7c3aed', 'bg' => '#f3e8ff', 'label' => 'KYC / NIN Slips', 'desc' => 'NIN, BVN & CAC checks'),
                array('slug' => 'vnum', 'group' => 'services', 'icon' => '&#127760;', 'color' => '#0f766e', 'bg' => '#ccfbf1', 'label' => 'Virtual Numbers', 'desc' => 'OTP numbers & SMS inbox'),
            ));
        }

        $items[] = array('slug' => 'wallet', 'group' => 'account', 'icon' => '&#128179;', 'color' => '#0f7640', 'bg' => '#ecfdf5', 'label' => 'Fund Wallet', 'desc' => 'Auto Wallet, Card & Bank');
        $items[] = array('slug' => 'profile', 'group' => 'account', 'icon' => '&#128100;', 'color' => '#475569', 'bg' => '#f1f5f9', 'label' => 'My Profile', 'desc' => 'Name, email, phone & password');
        $items[] = array('slug' => 'security', 'group' => 'account', 'icon' => '&#128274;', 'color' => '#0369a1', 'bg' => '#e0f2fe', 'label' => 'Security & 2FA', 'desc' => 'Transaction PIN & Email 2FA');
        if ($is_pro) {
            $items[] = array('slug' => 'p2p_growth', 'group' => 'account', 'icon' => '&#129309;', 'color' => '#1d4ed8', 'bg' => '#dbeafe', 'label' => 'P2P & Withdraw', 'desc' => 'Transfers, Tiers & Payouts');
        }
        if ($is_ent && shortcode_exists('kovapoint_developer_api')) {
            $items[] = array('slug' => 'developer_api', 'group' => 'account', 'icon' => '&#128187;', 'color' => '#0f172a', 'bg' => '#e2e8f0', 'label' => 'Developer API', 'desc' => 'API keys & REST docs');
        }
        $items[] = array('slug' => 'transactions', 'group' => 'account', 'icon' => '&#128203;', 'color' => '#334155', 'bg' => '#f1f5f9', 'label' => 'Transactions', 'desc' => 'Order history & receipts');
        $items[] = array('slug' => 'pricing', 'group' => 'account', 'icon' => '&#128178;', 'color' => '#047857', 'bg' => '#d1fae5', 'label' => 'Data & Bill Prices', 'desc' => 'Live wholesale/retail tariff');
        if (! function_exists('kovapoint_own_portal_enabled') || kovapoint_own_portal_enabled()) {
            $items[] = array('slug' => 'own_portal', 'group' => 'account', 'icon' => '&#127970;', 'color' => '#0f7640', 'bg' => '#ecfdf5', 'label' => 'Own a Portal', 'desc' => 'Launch your branded portal');
        }

        return $items;
    }

    /**
     * Allowed SVG tags/attributes for safe dashboard monochrome icon escaping.
     *
     * @return array<string, array<string, bool>>
     */
    protected static function allowed_svg_tags() {
        return array(
            'svg'      => array(
                'class'           => true,
                'width'           => true,
                'height'          => true,
                'viewbox'         => true,
                'fill'            => true,
                'stroke'          => true,
                'stroke-width'    => true,
                'stroke-linecap'  => true,
                'stroke-linejoin' => true,
                'aria-hidden'     => true,
            ),
            'path'     => array('d' => true),
            'rect'     => array('x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true),
            'circle'   => array('cx' => true, 'cy' => true, 'r' => true),
            'line'     => array('x1' => true, 'y1' => true, 'x2' => true, 'y2' => true),
            'polyline' => array('points' => true),
            'polygon'  => array('points' => true),
        );
    }

    /**
     * Return crisp monochrome SVG markup for dashboard navigation items & quick tiles.
     *
     * @param string $slug Navigation item slug.
     * @return string Sanitized inline SVG HTML.
     */
    public static function get_nav_svg($slug) {
        $paths = array(
            'overview'       => '<path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5.5v-6.5h-5V21H4a1 1 0 0 1-1-1v-9.5z"/>',
            'services'       => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
            'biz'            => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
            'earn'           => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
            'data'           => '<path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/>',
            'airtime'        => '<rect x="6" y="2" width="12" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/>',
            'electricity'    => '<path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z"/>',
            'cable'          => '<rect x="2" y="7" width="20" height="14" rx="2"/><polyline points="17 2 12 7 7 2"/>',
            'exam'           => '<path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/>',
            'card_printing'  => '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
            'data_pin'       => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
            'bulk_sms'       => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
            'smm'            => '<polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/>',
            'airtime_to_cash'=> '<polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
            'socialmart'     => '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>',
            'assethub'       => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
            'kyc'            => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M15 8h2"/><path d="M15 12h2"/><path d="M7 16h10"/>',
            'vnum'           => '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
            'wallet'         => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>',
            'profile'        => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
            'security'       => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
            'p2p_growth'     => '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
            'developer_api'  => '<polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>',
            'transactions'   => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
            'pricing'        => '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
            'own_portal'     => '<path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/><path d="M9 9v.01"/><path d="M9 12v.01"/><path d="M9 15v.01"/><path d="M9 18v.01"/>',
            'logout'         => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        );
        $inner = $paths[$slug] ?? $paths['overview'];
        $svg   = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';

        return wp_kses($svg, self::allowed_svg_tags());
    }

    /**
     * Render MSORG/Husmodata Dashboard or clean Sign-In prompt when logged out.
     */
    public static function render_dashboard($atts = array()) {
        wp_enqueue_style(
            'kovapoint-terminal-css',
            KOVAPOINT_VTU_URL . 'assets/css/kovapoint-terminal.css',
            array(),
            KOVAPOINT_VTU_VERSION
        );

        $biz_name = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        $dash_url = self::get_dashboard_url();

        if (! is_user_logged_in()) {
            ob_start();
            ?>
            <div class="kpd-auth-gate">
                <div class="kpd-auth-card">
                    <div class="kpd-auth-badge"><?php echo esc_html($biz_name); ?> &bull; <?php echo esc_html__('Customer Portal', 'kovapoint-vtu'); ?></div>
                    <h2><?php echo esc_html__('Sign In to Access Your VTU Dashboard', 'kovapoint-vtu'); ?></h2>
                    <p><?php echo esc_html__('View your wallet balance, dedicated funding bank account, transaction receipts, and instant airtime, data & bill terminals.', 'kovapoint-vtu'); ?></p>
                    <div class="kpd-auth-actions">
                        <a href="<?php echo esc_url(wp_login_url($dash_url)); ?>" class="kpd-btn-primary"><?php echo esc_html__('Login to Dashboard', 'kovapoint-vtu'); ?> &rarr;</a>
                        <a href="<?php echo esc_url(wp_registration_url()); ?>" class="kpd-btn-secondary"><?php echo esc_html__('Create Free Account', 'kovapoint-vtu'); ?></a>
                    </div>
                    <div style="margin-top:16px;">
                        <a href="<?php echo esc_url(home_url('/')); ?>" style="font-size:12.5px;font-weight:700;color:#0f7640;text-decoration:none;">&larr; <?php echo esc_html__('Back to Storefront Home', 'kovapoint-vtu'); ?></a>
                    </div>
                </div>
            </div>
            <?php
            return ob_get_clean();
        }

        $user_id   = get_current_user_id();
        $user      = wp_get_current_user();
        $wallet    = kovapoint_wallet()->get_wallet($user_id);
        $balance   = $wallet ? (float) $wallet->balance : 0.00;
        $has_pin   = $wallet ? ! empty($wallet->pin_hash) : false;
        $nav_items = self::get_nav_items();
        $valid_map = array();
        foreach ($nav_items as $it) {
            $valid_map[$it['slug']] = $it;
        }

        $hub_meta = array(
            'services' => array('slug' => 'services', 'label' => __('All Services', 'kovapoint-vtu'), 'desc' => __('Browse categorized utilities & tools', 'kovapoint-vtu')),
            'biz'      => array('slug' => 'biz', 'label' => __('Business Hub', 'kovapoint-vtu'), 'desc' => __('Launch portals & printing ventures', 'kovapoint-vtu')),
            'earn'     => array('slug' => 'earn', 'label' => __('Earn & Referrals', 'kovapoint-vtu'), 'desc' => __('Commissions & reseller tools', 'kovapoint-vtu')),
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation query args.
        $active_service = isset($_GET['service']) ? sanitize_key(wp_unslash($_GET['service'])) : (isset($_GET['mode']) ? sanitize_key(wp_unslash($_GET['mode'])) : 'overview');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Return query status indicator.
        if (! empty($_GET['kovapoint_topup_status'])) {
            $active_service = 'wallet';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Return query status indicator.
        } elseif (! empty($_GET['kovapoint_portal_status']) && isset($valid_map['own_portal'])) {
            $active_service = 'own_portal';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Return query status indicator.
        } elseif (! empty($_GET['kovapoint_mp_paid']) && isset($valid_map['assethub'])) {
            $active_service = 'assethub';
        }
        if (! isset($valid_map[$active_service]) && ! isset($hub_meta[$active_service])) {
            $active_service = 'overview';
        }

        $current_item = $valid_map[$active_service] ?? $hub_meta[$active_service];
        $is_pro       = function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('pro_services');
        $is_ent       = function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('enterprise');
        $tier_label   = 'Smart User';
        if ($is_pro) {
            $slug = (string) get_user_meta($user_id, 'kovapoint_reseller_tier', true);
            $tier_label = ! empty($slug) ? ucwords(str_replace('_', ' ', $slug)) : 'Pro Member';
        }
        $ref_earned = floatval(get_user_meta($user_id, 'kovapoint_affiliate_earned', true));
        $ref_url    = add_query_arg('ref', rawurlencode($user->user_login), home_url('/'));

        $dva_accounts = array();
        if ($is_pro && class_exists('Kovapoint_DVA')) {
            $dva_accounts = Kovapoint_DVA::get_user_accounts($user_id);
            if (empty($dva_accounts) && method_exists('Kovapoint_DVA', 'auto_provision_if_optional')) {
                $dva_accounts = Kovapoint_DVA::auto_provision_if_optional($user_id);
            }
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $recent_tx = $wpdb->get_results($wpdb->prepare(
            "SELECT reference, description, recipient, amount, balance_after, status, metadata, created_at FROM {$wpdb->prefix}kovapoint_transactions WHERE user_id = %d ORDER BY id DESC LIMIT 6",
            $user_id
        ));

        $brand_colors = function_exists('kovapoint_get_brand_colors') ? kovapoint_get_brand_colors() : array();
        $kpd_primary  = sanitize_hex_color((string) ($brand_colors['primary'] ?? get_theme_mod('kps_primary_color', ''))) ?: '#0f7640';
        $kpd_accent   = sanitize_hex_color((string) ($brand_colors['accent'] ?? get_theme_mod('kps_accent_color', ''))) ?: '#10b981';
        $full_name   = trim((string) ($user->display_name ?: $user->user_login));
        $name_parts  = preg_split('/\s+/', $full_name);
        $first_name  = ! empty($name_parts[0]) ? $name_parts[0] : $full_name;
        $needs_2fa   = class_exists('Kovapoint_Security') && ! Kovapoint_Security::is_email_2fa_enabled($user_id);
        $active_bc   = class_exists('Kovapoint_Broadcasts') ? Kovapoint_Broadcasts::get_active('logged_in') : array();
        $alert_count = ($needs_2fa ? 1 : 0) + count($active_bc);

        ob_start();
        ?>
        <div class="kpd-shell" id="kp-dashboard-shell" style="--kp-brand-primary:<?php echo esc_attr($kpd_primary); ?>;--kp-brand-accent:<?php echo esc_attr($kpd_accent); ?>;">
            <div class="kpd-overlay" id="kpd-overlay"></div>

            <!-- Left App Sidebar (MSORG / Husmodata style) -->
            <aside class="kpd-sidebar" id="kpd-sidebar">
                <div class="kpd-side-brand">
                    <a href="<?php echo esc_url(home_url('/')); ?>" class="kpd-side-logo">
                        <span class="kpd-side-mark"><?php echo esc_html(strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $biz_name) ?: 'V', 0, 1))); ?></span>
                        <span><?php echo esc_html($biz_name); ?></span>
                    </a>
                    <button type="button" class="kpd-side-close" id="kpd-side-close">&times;</button>
                </div>

                <div class="kpd-side-user">
                    <div class="kpd-side-avatar"><?php echo esc_html(strtoupper(substr($full_name, 0, 1))); ?></div>
                    <div style="min-width:0;">
                        <div class="kpd-side-uname"><?php echo esc_html($full_name); ?></div>
                        <div class="kpd-side-tier">&#9679; <?php echo esc_html($tier_label); ?></div>
                    </div>
                </div>

                <nav class="kpd-side-nav">
                    <?php
                    $groups = array(
                        'main'     => '',
                        'services' => __('Services', 'kovapoint-vtu'),
                        'account'  => __('Wallet & Account', 'kovapoint-vtu'),
                    );
                    foreach ($groups as $g_key => $g_label) :
                        if ('' !== $g_label) :
                            echo '<div class="kpd-nav-group">' . esc_html($g_label) . '</div>';
                        endif;
                        foreach ($nav_items as $it) :
                            if ($it['group'] !== $g_key) {
                                continue;
                            }
                            $url    = ('overview' === $it['slug']) ? remove_query_arg(array('service', 'mode'), $dash_url) : add_query_arg('service', $it['slug'], $dash_url);
                            $active = ($active_service === $it['slug']);
                            ?>
                            <a href="<?php echo esc_url($url); ?>" class="kpd-nav-link <?php echo $active ? 'active' : ''; ?>">
                                <span class="kpd-nav-ico"><?php echo self::get_nav_svg($it['slug']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses() in get_nav_svg(). ?></span>
                                <span><?php echo esc_html($it['label']); ?></span>
                            </a>
                        <?php endforeach; ?>
                        <?php if ('main' === $g_key) : ?>
                            <a href="<?php echo esc_url(add_query_arg('service', 'services', $dash_url)); ?>" class="kpd-nav-link <?php echo 'services' === $active_service ? 'active' : ''; ?>">
                                <span class="kpd-nav-ico"><?php echo self::get_nav_svg('services'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses() in get_nav_svg(). ?></span>
                                <span><?php echo esc_html__('All Services', 'kovapoint-vtu'); ?></span>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>

                <!-- Sticky Sidebar Footer (Logout always visible without clipping) -->
                <div class="kpd-side-footer">
                    <?php do_action('kovapoint_dashboard_sidebar_footer'); ?>
                    <a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>" class="kpd-nav-link kpd-nav-logout" style="margin:0;">
                        <span class="kpd-nav-ico"><?php echo self::get_nav_svg('logout'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses() in get_nav_svg(). ?></span>
                        <span><?php echo esc_html__('Logout', 'kovapoint-vtu'); ?></span>
                    </a>
                </div>
            </aside>

            <!-- Main App Panel -->
            <div class="kpd-body">
                <!-- Desktop Top Bar (> 900px) -->
                <header class="kpd-topbar kpd-desktop-only">
                    <div class="kpd-topbar-left">
                        <button type="button" id="kpd-menu-btn" class="kpd-menu-btn" aria-label="Menu">&#9776;</button>
                        <div>
                            <div class="kpd-page-title"><?php echo esc_html($current_item['label']); ?></div>
                            <div class="kpd-breadcrumb">
                                <a href="<?php echo esc_url(remove_query_arg(array('service', 'mode'), $dash_url)); ?>"><?php echo esc_html__('Dashboard', 'kovapoint-vtu'); ?></a>
                                <?php if ('overview' !== $active_service) : ?>
                                    <span>/</span>
                                    <span><?php echo esc_html($current_item['label']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="kpd-topbar-right">
                        <a href="<?php echo esc_url(home_url('/')); ?>" class="kpd-top-home-btn" title="<?php echo esc_attr__('Back to Storefront', 'kovapoint-vtu'); ?>">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5.5v-6.5h-5V21H4a1 1 0 0 1-1-1v-9.5z"/></svg>
                            <span class="kpd-home-txt"><?php echo esc_html__('Home', 'kovapoint-vtu'); ?></span>
                        </a>
                        <button type="button" id="kpd-theme-toggle" class="kpd-theme-btn" title="<?php echo esc_attr__('Toggle Dark / Light Mode', 'kovapoint-vtu'); ?>" aria-label="<?php echo esc_attr__('Toggle Dark Mode', 'kovapoint-vtu'); ?>">
                            <svg class="kpd-ico-moon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                            <svg class="kpd-ico-sun" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none;" aria-hidden="true"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
                        </button>
                        <a href="<?php echo esc_url(add_query_arg('service', 'wallet', $dash_url)); ?>" class="kpd-top-bal">
                            <span><?php echo esc_html__('Wallet:', 'kovapoint-vtu'); ?></span>
                            <strong>&#8358;<?php echo esc_html(number_format($balance, 2)); ?></strong>
                        </a>
                    </div>
                </header>

                <!-- Mobile App Top Header (<= 900px — Matches Hosted Portal App Bar) -->
                <header class="kpd-mob-header kpd-mobile-only">
                    <div class="kpd-mob-user">
                        <div class="kpd-mob-avatar"><?php echo esc_html(strtoupper(substr($full_name, 0, 1))); ?></div>
                        <div class="kpd-mob-user-meta">
                            <div class="kpd-mob-hi">
                                <?php
                                /* translators: %s: customer first name */
                                printf(esc_html__('Hi, %s', 'kovapoint-vtu'), esc_html($first_name));
                                ?>
                            </div>
                            <a href="<?php echo esc_url(add_query_arg('service', 'profile', $dash_url)); ?>" class="kpd-mob-tier-pill">
                                <span class="kpd-mob-tier-dot" aria-hidden="true"></span>
                                <span><?php echo esc_html($tier_label); ?></span>
                                <span aria-hidden="true">&rsaquo;</span>
                            </a>
                        </div>
                    </div>
                    <div class="kpd-mob-actions">
                        <button type="button" id="kpd-mob-theme-toggle" class="kpd-mob-ico-btn kpd-theme-toggle-btn" title="<?php echo esc_attr__('Toggle Dark / Light Mode', 'kovapoint-vtu'); ?>" aria-label="<?php echo esc_attr__('Toggle Dark Mode', 'kovapoint-vtu'); ?>">
                            <svg class="kpd-ico-moon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                            <svg class="kpd-ico-sun" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none;" aria-hidden="true"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
                        </button>
                        <button type="button" id="kpd-mob-alerts-btn" class="kpd-mob-ico-btn" title="<?php echo esc_attr__('Notifications & Alerts', 'kovapoint-vtu'); ?>" aria-label="<?php echo esc_attr__('Notifications & Alerts', 'kovapoint-vtu'); ?>">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                            <?php if ($alert_count > 0) : ?>
                                <span class="kpd-mob-badge-dot" aria-hidden="true"></span>
                            <?php endif; ?>
                        </button>
                        <button type="button" id="kpd-mob-menu-btn" class="kpd-mob-ico-btn" title="<?php echo esc_attr__('Open Menu', 'kovapoint-vtu'); ?>" aria-label="<?php echo esc_attr__('Open Menu', 'kovapoint-vtu'); ?>">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                        </button>
                    </div>
                </header>

                <?php
                if (class_exists('Kovapoint_Broadcasts')) {
                    Kovapoint_Broadcasts::render_frontend_banners();
                } elseif ($is_ent && class_exists('Kovapoint_Ent_Broadcasts')) {
                    $notices = get_transient('kovapoint_active_broadcasts');
                    if (is_array($notices) && ! empty($notices[0]['title'])) {
                        echo '<div class="kpd-notice-strip">&#128226; <strong>' . esc_html($notices[0]['title']) . ':</strong> ' . esc_html(wp_trim_words($notices[0]['message'] ?? '', 22)) . '</div>';
                    }
                }
                ?>

                <main class="kpd-content">
                    <?php if ('overview' === $active_service) : ?>

                        <?php
                        $primary_dva      = ! empty($dva_accounts[0]) ? $dva_accounts[0] : null;
                        $mob_grid_items   = array();
                        $mob_priority     = array('airtime', 'data', 'electricity', 'cable', 'exam', 'kyc', 'airtime_to_cash', 'data_pin', 'card_printing', 'vnum', 'bulk_sms', 'smm');
                        $services_by_slug = array();
                        foreach ($nav_items as $ni) {
                            if ('services' === ($ni['group'] ?? '')) {
                                $services_by_slug[$ni['slug']] = $ni;
                            }
                        }
                        foreach ($mob_priority as $pslug) {
                            if (isset($services_by_slug[$pslug]) && count($mob_grid_items) < 12) {
                                $mob_grid_items[] = $services_by_slug[$pslug];
                            }
                        }
                        foreach ($services_by_slug as $s_slug => $s_item) {
                            if (count($mob_grid_items) >= 12) {
                                break;
                            }
                            $already = false;
                            foreach ($mob_grid_items as $existing) {
                                if ($existing['slug'] === $s_slug) {
                                    $already = true;
                                    break;
                                }
                            }
                            if (! $already) {
                                $mob_grid_items[] = $s_item;
                            }
                        }
                        ?>

                        <!-- ====================================================== -->
                        <!-- MOBILE APP HOME UI (<= 900px — Matches Hosted Portals) -->
                        <!-- ====================================================== -->
                        <div class="kpd-mobile-only kpd-mob-stack">

                            <!-- 1. Branded Gradient Hero Balance Card -->
                            <div class="kpd-mob-hero">
                                <div class="kpd-mob-hero-top">
                                    <button type="button" id="kpd-mob-eye-btn" class="kpd-mob-eye-toggle" aria-label="<?php echo esc_attr__('Show/Hide Balance', 'kovapoint-vtu'); ?>">
                                        <span><?php echo esc_html__('Total Balance', 'kovapoint-vtu'); ?></span>
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </button>
                                    <?php if ($primary_dva && ! empty($primary_dva->account_number)) : ?>
                                        <button type="button" class="kpd-mob-dva-pill" data-kpd-copy="<?php echo esc_attr($primary_dva->account_number); ?>">
                                            <?php echo esc_html__('DVA:', 'kovapoint-vtu') . ' ' . esc_html($primary_dva->account_number); ?>
                                        </button>
                                    <?php else : ?>
                                        <a href="<?php echo esc_url(add_query_arg('service', 'wallet', $dash_url)); ?>" class="kpd-mob-dva-pill">
                                            <?php echo $is_pro ? esc_html__('Get DVA', 'kovapoint-vtu') : esc_html__('Fund', 'kovapoint-vtu'); ?> &rarr;
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <div class="kpd-mob-hero-bal" id="kpd-mob-balance-fig" data-real="₦<?php echo esc_attr(number_format($balance, 2)); ?>">
                                    &#8358;<?php echo esc_html(number_format($balance, 2)); ?>
                                </div>

                                <div class="kpd-mob-hero-pills">
                                    <a href="<?php echo esc_url(add_query_arg('service', 'pricing', $dash_url)); ?>" class="kpd-mob-hero-pill">
                                        <span>&#128202;</span>
                                        <span><?php echo esc_html__('Rates', 'kovapoint-vtu'); ?></span>
                                    </a>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'earn', $dash_url)); ?>" class="kpd-mob-hero-pill">
                                        <span>&#127873;</span>
                                        <span><?php echo $ref_earned > 0 ? '&#8358;' . esc_html(number_format($ref_earned, 0)) : esc_html__('Commission', 'kovapoint-vtu'); ?></span>
                                    </a>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'transactions', $dash_url)); ?>" class="kpd-mob-hero-pill">
                                        <span>&#129534;</span>
                                        <span><?php echo esc_html__('History', 'kovapoint-vtu'); ?></span>
                                    </a>
                                </div>
                            </div>

                            <!-- 2. Four Quick Action Circles -->
                            <div class="kpd-mob-quick-row">
                                <a href="<?php echo esc_url(add_query_arg('service', 'wallet', $dash_url)); ?>" class="kpd-mob-quick-item">
                                    <span class="kpd-mob-quick-circle primary">
                                        <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                    </span>
                                    <span class="kpd-mob-quick-label primary"><?php echo esc_html__('Fund Wallet', 'kovapoint-vtu'); ?></span>
                                </a>

                                <a href="<?php echo esc_url(add_query_arg('service', isset($valid_map['p2p_growth']) ? 'p2p_growth' : 'wallet', $dash_url)); ?>" class="kpd-mob-quick-item">
                                    <span class="kpd-mob-quick-circle">
                                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="7" y1="17" x2="17" y2="7"/><polyline points="7 7 17 7 17 17"/></svg>
                                    </span>
                                    <span class="kpd-mob-quick-label"><?php echo esc_html__('Transfer', 'kovapoint-vtu'); ?></span>
                                </a>

                                <a href="<?php echo esc_url(add_query_arg('service', 'earn', $dash_url)); ?>" class="kpd-mob-quick-item">
                                    <span class="kpd-mob-quick-circle">
                                        <?php echo self::get_nav_svg('earn'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses() in get_nav_svg(). ?>
                                    </span>
                                    <span class="kpd-mob-quick-label"><?php echo esc_html__('Earn', 'kovapoint-vtu'); ?></span>
                                </a>

                                <a href="<?php echo esc_url(add_query_arg('service', 'services', $dash_url)); ?>" class="kpd-mob-quick-item">
                                    <span class="kpd-mob-quick-circle">
                                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="5" cy="12" r="1.5" fill="currentColor"/><circle cx="12" cy="12" r="1.5" fill="currentColor"/><circle cx="19" cy="12" r="1.5" fill="currentColor"/></svg>
                                    </span>
                                    <span class="kpd-mob-quick-label"><?php echo esc_html__('More', 'kovapoint-vtu'); ?></span>
                                </a>
                            </div>

                            <!-- 3. Compact Dismissible Broadcast Marquee (Only When Active) -->
                            <?php
                            if (class_exists('Kovapoint_Broadcasts')) {
                                Kovapoint_Broadcasts::render_dashboard_marquee();
                            }
                            ?>

                            <!-- 4. Services 4xN Squircle Grid Card -->
                            <div class="kpd-mob-block">
                                <div class="kpd-mob-sec-head">
                                    <h2><?php echo esc_html__('Services', 'kovapoint-vtu'); ?></h2>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'services', $dash_url)); ?>">
                                        <?php echo esc_html__('See all', 'kovapoint-vtu'); ?> &rsaquo;
                                    </a>
                                </div>
                                <div class="kpd-mob-services-card">
                                    <?php foreach ($mob_grid_items as $svc) : ?>
                                        <?php
                                        $sq_bg    = sanitize_hex_color($svc['bg'] ?? '') ?: '#ecfdf5';
                                        $sq_color = sanitize_hex_color($svc['color'] ?? '') ?: '#0f7640';
                                        ?>
                                        <a href="<?php echo esc_url(add_query_arg('service', $svc['slug'], $dash_url)); ?>" class="kpd-mob-svc-tile">
                                            <span class="kpd-mob-svc-sq" style="background:<?php echo esc_attr($sq_bg); ?>;color:<?php echo esc_attr($sq_color); ?>;">
                                                <?php echo self::get_nav_svg($svc['slug']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses() in get_nav_svg(). ?>
                                            </span>
                                            <span class="kpd-mob-svc-lbl"><?php echo esc_html($svc['label']); ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- 5. Entitled Marketplaces Split Cards (Only Shown When Pro Enables Them) -->
                            <?php if (isset($valid_map['socialmart']) || isset($valid_map['assethub'])) : ?>
                                <div class="kpd-mob-block">
                                    <div class="kpd-mob-sec-head">
                                        <h2><?php echo esc_html__('Marketplaces', 'kovapoint-vtu'); ?></h2>
                                    </div>
                                    <div class="kpd-mob-market-grid">
                                        <?php if (isset($valid_map['socialmart'])) : ?>
                                            <a href="<?php echo esc_url(add_query_arg('service', 'socialmart', $dash_url)); ?>" class="kpd-mob-market-card">
                                                <div class="kpd-mob-market-top">
                                                    <span class="kpd-mob-market-ico rose" aria-hidden="true">&#128293;</span>
                                                    <span class="kpd-mob-market-tag rose"><?php echo esc_html__('Hot', 'kovapoint-vtu'); ?></span>
                                                </div>
                                                <strong><?php echo esc_html__('SocialMart', 'kovapoint-vtu'); ?></strong>
                                                <span><?php echo esc_html__('Verified social channels & accounts', 'kovapoint-vtu'); ?></span>
                                            </a>
                                        <?php endif; ?>
                                        <?php if (isset($valid_map['assethub'])) : ?>
                                            <a href="<?php echo esc_url(add_query_arg('service', 'assethub', $dash_url)); ?>" class="kpd-mob-market-card">
                                                <div class="kpd-mob-market-top">
                                                    <span class="kpd-mob-market-ico amber" aria-hidden="true">&#129689;</span>
                                                    <span class="kpd-mob-market-tag emerald"><?php echo esc_html__('Escrow', 'kovapoint-vtu'); ?></span>
                                                </div>
                                                <strong><?php echo esc_html__('AssetHub', 'kovapoint-vtu'); ?></strong>
                                                <span><?php echo esc_html__('Software tools, SaaS & licenses', 'kovapoint-vtu'); ?></span>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- 6. Mobile Native Recent Transactions Feed -->
                            <div class="kpd-mob-block">
                                <div class="kpd-mob-sec-head">
                                    <h2><?php echo esc_html__('Recent Activity', 'kovapoint-vtu'); ?></h2>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'transactions', $dash_url)); ?>">
                                        <?php echo esc_html__('View all', 'kovapoint-vtu'); ?> &rsaquo;
                                    </a>
                                </div>
                                <div class="kpd-mob-tx-card">
                                    <?php if (empty($recent_tx)) : ?>
                                        <div class="kpd-mob-tx-empty">
                                            <?php echo esc_html__('No transactions yet. Select any quick service above to begin.', 'kovapoint-vtu'); ?>
                                        </div>
                                    <?php else : ?>
                                        <?php foreach ($recent_tx as $tx) : ?>
                                            <a href="<?php echo esc_url(add_query_arg('service', 'transactions', $dash_url)); ?>" class="kpd-mob-tx-row">
                                                <div class="kpd-mob-tx-left">
                                                    <span class="kpd-mob-tx-ico <?php echo esc_attr(sanitize_key($tx->status)); ?>" aria-hidden="true">
                                                        <?php echo self::get_nav_svg('airtime'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses() in get_nav_svg(). ?>
                                                    </span>
                                                    <div class="kpd-mob-tx-info">
                                                        <strong><?php echo esc_html($tx->description); ?></strong>
                                                        <span><?php echo esc_html($tx->recipient ?: $tx->reference); ?> &bull; <?php echo esc_html(date_i18n('M j, g:i A', strtotime($tx->created_at))); ?></span>
                                                    </div>
                                                </div>
                                                <div class="kpd-mob-tx-right">
                                                    <strong>&#8358;<?php echo esc_html(number_format((float) $tx->amount, 2)); ?></strong>
                                                    <span class="kpd-status kpd-status-<?php echo esc_attr(sanitize_key($tx->status)); ?>"><?php echo esc_html(ucfirst($tx->status)); ?></span>
                                                </div>
                                            </a>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- ====================================================== -->
                        <!-- DESKTOP OVERVIEW (> 900px — Preserved Unchanged)       -->
                        <!-- ====================================================== -->
                        <div class="kpd-desktop-only">
                            <!-- Greeting & PIN Alert -->
                            <div class="kpd-welcome-row">
                                <div>
                                    <h1><?php
                                    /* translators: %s: value (Welcome back, %s!) */
                                    printf(esc_html__('Welcome back, %s!', 'kovapoint-vtu'), esc_html($full_name)); ?></h1>
                                    <p><?php echo esc_html__('Manage your wallet, fund via bank transfer, and purchase airtime, data & utility bills instantly.', 'kovapoint-vtu'); ?></p>
                                </div>
                                <?php if ($needs_2fa) : ?>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'security', $dash_url)); ?>" class="kpd-pin-alert">
                                        &#128274; <?php echo esc_html__('Enable Email 2FA Security', 'kovapoint-vtu'); ?> &rarr;
                                    </a>
                                <?php endif; ?>
                            </div>

                        <!-- Classic MSORG / Husmodata 3-Card Top Row -->
                        <div class="kpd-stats-grid">
                            <!-- Card 1: Wallet Balance -->
                            <div class="kpd-card kpd-card-wallet">
                                <div class="kpd-card-head">
                                    <span><?php echo esc_html__('Wallet Balance', 'kovapoint-vtu'); ?></span>
                                    <button type="button" id="kpd-eye-btn" class="kpd-eye-btn" title="<?php echo esc_attr__('Show/Hide Balance', 'kovapoint-vtu'); ?>" aria-label="<?php echo esc_attr__('Show/Hide Balance', 'kovapoint-vtu'); ?>">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </button>
                                </div>
                                <div class="kpd-balance-fig" id="kpd-balance-fig" data-real="₦<?php echo esc_attr(number_format($balance, 2)); ?>">
                                    &#8358;<?php echo esc_html(number_format($balance, 2)); ?>
                                </div>
                                <div class="kpd-card-actions">
                                    <a href="<?php echo esc_url(add_query_arg('service', 'wallet', $dash_url)); ?>" class="kpd-btn-primary">+ <?php echo esc_html__('Fund Wallet', 'kovapoint-vtu'); ?></a>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'transactions', $dash_url)); ?>" class="kpd-btn-light"><?php echo esc_html__('Transactions', 'kovapoint-vtu'); ?></a>
                                </div>
                            </div>

                            <!-- Card 2: Automated Bank / Virtual Account Funding -->
                            <div class="kpd-card kpd-card-bank">
                                <div class="kpd-card-head">
                                    <span><?php echo esc_html__('Automated Wallet Funding', 'kovapoint-vtu'); ?></span>
                                    <span class="kpd-tag-green"><?php echo esc_html__('Instant 24/7', 'kovapoint-vtu'); ?></span>
                                </div>
                                <?php if (! empty($dva_accounts[0])) : ?>
                                    <?php
                                    $acc      = $dva_accounts[0];
                                    $acc_bank = function_exists('kovapoint_format_bank_display')
                                        ? kovapoint_format_bank_display($acc->bank_name ?? '', $acc->bank_code ?? '', $acc->provider ?? '')
                                        : ($acc->bank_name ?? 'Dedicated Bank');
                                    ?>
                                    <div class="kpd-bank-num-row">
                                        <div>
                                            <span style="font-size:11px;color:#64748b;display:block;"><?php echo esc_html__('Account No:', 'kovapoint-vtu'); ?></span>
                                            <span class="kpd-bank-num"><?php echo esc_html($acc->account_number ?? ''); ?></span>
                                        </div>
                                        <button type="button" class="kpd-copy-btn" data-kpd-copy="<?php echo esc_attr($acc->account_number ?? ''); ?>"><?php echo esc_html__('Copy', 'kovapoint-vtu'); ?></button>
                                    </div>
                                    <div class="kpd-bank-name" style="margin-top:4px;">
                                        <span style="font-size:11px;color:#64748b;font-weight:500;"><?php echo esc_html__('Bank Name:', 'kovapoint-vtu'); ?></span>
                                        <?php echo esc_html($acc_bank); ?>
                                    </div>
                                    <div class="kpd-bank-holder"><?php echo esc_html__('Account Name:', 'kovapoint-vtu'); ?> <strong><?php echo esc_html($acc->account_name ?? $user->display_name); ?></strong></div>
                                    <?php
                                    $acc_meta = json_decode((string) ($acc->raw_meta ?? ''), true);
                                    if ('payvessel' === ($acc->provider ?? '') && empty($acc_meta['kyc_verified'])) :
                                    ?>
                                        <div style="margin-top:6px;">
                                            <a href="<?php echo esc_url(add_query_arg('service', 'wallet', $dash_url) . '#kp-dva-upgrade-form'); ?>" style="font-size:11px;font-weight:700;color:#b45309;text-decoration:none;">
                                                <?php echo esc_html__('Daily limit: ₦30,000 • Verify BVN & NIN to lift →', 'kovapoint-vtu'); ?>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                <?php else : ?>
                                    <div class="kpd-bank-holder" style="margin:6px 0 12px;">
                                        <?php echo $is_pro
                                            ? esc_html__('Generate your permanent dedicated bank account number or fund immediately via Card / Transfer.', 'kovapoint-vtu')
                                            : esc_html__('Fund your wallet anytime using Paystack, Flutterwave, Monnify or Bank Transfer.', 'kovapoint-vtu'); ?>
                                    </div>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'wallet', $dash_url)); ?>" class="kpd-btn-outline">
                                        <?php echo $is_pro ? esc_html__('Get Bank Account / Fund Now', 'kovapoint-vtu') : esc_html__('Proceed to Fund Wallet', 'kovapoint-vtu'); ?> &rarr;
                                    </a>
                                <?php endif; ?>
                            </div>

                            <!-- Card 3: Account Tier & Referral Bonus -->
                            <div class="kpd-card">
                                <div class="kpd-card-head">
                                    <span><?php echo esc_html__('Referral & Tier Bonus', 'kovapoint-vtu'); ?></span>
                                    <span class="kpd-tag-slate"><?php echo esc_html($tier_label); ?></span>
                                </div>
                                <div class="kpd-balance-fig" style="color:#0f7640;">&#8358;<?php echo esc_html(number_format($ref_earned, 2)); ?></div>
                                <div class="kpd-ref-box">
                                    <input type="text" readonly value="<?php echo esc_attr($ref_url); ?>" class="kpd-ref-input" />
                                    <button type="button" class="kpd-copy-btn" data-kpd-copy="<?php echo esc_attr($ref_url); ?>"><?php echo esc_html__('Copy', 'kovapoint-vtu'); ?></button>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Services Card (Marquee announcement renders cleanly at its top) -->
                        <div class="kpd-section-card">
                            <?php
                            if (class_exists('Kovapoint_Broadcasts')) {
                                Kovapoint_Broadcasts::render_dashboard_marquee();
                            }
                            ?>
                            <div class="kpd-sec-title"><?php echo esc_html__('Quick Services', 'kovapoint-vtu'); ?></div>
                            <div class="kpd-quick-grid">
                                <?php foreach ($nav_items as $it) : ?>
                                    <?php
                                    if ('overview' === $it['slug']) {
                                        continue;
                                    }
                                    $url = add_query_arg('service', $it['slug'], $dash_url);
                                    ?>
                                    <a href="<?php echo esc_url($url); ?>" class="kpd-quick-tile">
                                        <span class="kpd-tile-ico" style="background:<?php echo esc_attr($it['bg']); ?>;color:<?php echo esc_attr($it['color']); ?>;"><?php echo self::get_nav_svg($it['slug']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses() in get_nav_svg(). ?></span>
                                        <strong><?php echo esc_html($it['label']); ?></strong>
                                        <span><?php echo esc_html($it['desc']); ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Recent Transactions Table -->
                        <div class="kpd-section-card">
                            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                                <div class="kpd-sec-title" style="margin:0;"><?php echo esc_html__('Recent Transactions', 'kovapoint-vtu'); ?></div>
                                <a href="<?php echo esc_url(add_query_arg('service', 'transactions', $dash_url)); ?>" style="font-size:12px;font-weight:700;color:#0f7640;"><?php echo esc_html__('View All', 'kovapoint-vtu'); ?> &rarr;</a>
                            </div>
                            <div style="overflow-x:auto;">
                                <table class="kpd-table">
                                    <thead>
                                        <tr>
                                            <th><?php echo esc_html__('Reference', 'kovapoint-vtu'); ?></th>
                                            <th><?php echo esc_html__('Service / Description', 'kovapoint-vtu'); ?></th>
                                            <th><?php echo esc_html__('Recipient', 'kovapoint-vtu'); ?></th>
                                            <th><?php echo esc_html__('Amount', 'kovapoint-vtu'); ?></th>
                                            <th><?php echo esc_html__('Status', 'kovapoint-vtu'); ?></th>
                                            <th><?php echo esc_html__('Date', 'kovapoint-vtu'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($recent_tx)) : ?>
                                            <tr><td colspan="6" style="text-align:center;color:#64748b;padding:20px;"><?php echo esc_html__('No transactions yet. Select any quick service above to begin.', 'kovapoint-vtu'); ?></td></tr>
                                        <?php else : ?>
                                            <?php foreach ($recent_tx as $tx) : ?>
                                                <?php
                                                $tx_meta   = ! empty($tx->metadata) ? json_decode((string) $tx->metadata, true) : array();
                                                $tx_reason = is_array($tx_meta) ? (string) ($tx_meta['failure_reason'] ?? ($tx_meta['api_message'] ?? '')) : '';
                                                ?>
                                                <tr>
                                                    <td><code><?php echo esc_html($tx->reference); ?></code></td>
                                                    <td><?php echo esc_html($tx->description); ?></td>
                                                    <td><?php echo esc_html($tx->recipient ?: 'Wallet'); ?></td>
                                                    <td><strong>&#8358;<?php echo esc_html(number_format((float) $tx->amount, 2)); ?></strong></td>
                                                    <td>
                                                        <span class="kpd-status kpd-status-<?php echo esc_attr($tx->status); ?>"><?php echo esc_html(ucfirst($tx->status)); ?></span>
                                                        <?php if ('' !== $tx_reason) : ?>
                                                            <div style="font-size:11px;color:<?php echo 'failed' === $tx->status ? '#b91c1c' : '#64748b'; ?>;margin-top:3px;max-width:220px;line-height:1.35;">
                                                                <?php echo esc_html($tx_reason); ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?php echo esc_html(date_i18n('M j, g:i A', strtotime($tx->created_at))); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        </div><!-- /.kpd-desktop-only -->

                    <?php elseif ('services' === $active_service) : ?>
                        <?php echo self::render_services_hub($nav_items, $dash_url, $is_pro); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside render_services_hub(). ?>
                    <?php elseif ('biz' === $active_service) : ?>
                        <?php echo self::render_biz_hub($biz_name, $valid_map, $dash_url, $is_pro); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside render_biz_hub(). ?>
                    <?php elseif ('earn' === $active_service) : ?>
                        <?php echo self::render_earn_hub($ref_earned, $ref_url, $dash_url, $is_pro, $valid_map); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside render_earn_hub(). ?>
                    <?php else : ?>
                        <div class="kpd-separated-wrap">
                            <?php
                            if ('wallet' === $active_service) {
                                echo do_shortcode('[kovapoint_wallet]');
                            } elseif ('profile' === $active_service) {
                                echo do_shortcode('[kovapoint_profile embedded="1"]');
                            } elseif ('security' === $active_service) {
                                echo do_shortcode('[kovapoint_security embedded="1"]');
                            } elseif ('developer_api' === $active_service && shortcode_exists('kovapoint_developer_api')) {
                                echo do_shortcode('[kovapoint_developer_api embedded="1"]');
                            } elseif ('transactions' === $active_service) {
                                echo do_shortcode('[kovapoint_transactions]');
                            } elseif ('own_portal' === $active_service) {
                                echo do_shortcode('[kovapoint_own_portal embedded="1"]');
                            } elseif ('pricing' === $active_service) {
                                echo do_shortcode('[kovapoint_pricing]');
                            } elseif ('assethub' === $active_service && shortcode_exists('kovapoint_assethub')) {
                                echo do_shortcode('[kovapoint_assethub]');
                            } elseif ('socialmart' === $active_service && shortcode_exists('kovapoint_socialmart')) {
                                echo do_shortcode('[kovapoint_socialmart]');
                            } else {
                                echo do_shortcode(sprintf('[kovapoint_vtu default_mode="%s" single="1"]', esc_attr($active_service)));
                            }
                            ?>
                        </div>
                    <?php endif; ?>
                </main>

                <?php
                $is_account_tab = in_array($active_service, array('profile', 'security', 'wallet', 'transactions', 'developer_api', 'pricing'), true);
                ?>
                <!-- Mobile App Bottom Navigation Bar (<= 900px — Home | Services | Biz | Earn | Account) -->
                <nav class="kpd-mobile-bottom-nav" aria-label="<?php echo esc_attr__('Mobile App Navigation', 'kovapoint-vtu'); ?>">
                    <a href="<?php echo esc_url(remove_query_arg(array('service', 'mode'), $dash_url)); ?>" class="kpd-mob-tab <?php echo 'overview' === $active_service ? 'active' : ''; ?>">
                        <?php echo self::get_nav_svg('overview'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses(). ?>
                        <span><?php echo esc_html__('Home', 'kovapoint-vtu'); ?></span>
                    </a>
                    <a href="<?php echo esc_url(add_query_arg('service', 'services', $dash_url)); ?>" class="kpd-mob-tab <?php echo 'services' === $active_service ? 'active' : ''; ?>">
                        <?php echo self::get_nav_svg('services'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses(). ?>
                        <span><?php echo esc_html__('Services', 'kovapoint-vtu'); ?></span>
                    </a>
                    <a href="<?php echo esc_url(add_query_arg('service', 'biz', $dash_url)); ?>" class="kpd-mob-tab kpd-mob-fab <?php echo ('biz' === $active_service || 'own_portal' === $active_service) ? 'active' : ''; ?>" aria-label="<?php echo esc_attr__('Business Hub', 'kovapoint-vtu'); ?>">
                        <span class="kpd-mob-fab-circle">
                            <?php echo self::get_nav_svg('biz'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses(). ?>
                        </span>
                    </a>
                    <a href="<?php echo esc_url(add_query_arg('service', 'earn', $dash_url)); ?>" class="kpd-mob-tab <?php echo ('earn' === $active_service || 'p2p_growth' === $active_service) ? 'active' : ''; ?>">
                        <?php echo self::get_nav_svg('earn'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses(). ?>
                        <span><?php echo esc_html__('Earn', 'kovapoint-vtu'); ?></span>
                    </a>
                    <button type="button" id="kpd-mobile-menu-tab" class="kpd-mob-tab <?php echo $is_account_tab ? 'active' : ''; ?>" aria-label="<?php echo esc_attr__('Account Menu', 'kovapoint-vtu'); ?>">
                        <?php echo self::get_nav_svg('profile'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses(). ?>
                        <span><?php echo esc_html__('Account', 'kovapoint-vtu'); ?></span>
                    </button>
                </nav>

                <!-- Dismissible Mobile Notifications & Security Alerts Sheet -->
                <div class="kpd-alerts-modal" id="kpd-alerts-modal" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__('Alerts & Notices', 'kovapoint-vtu'); ?>">
                    <div class="kpd-alerts-backdrop" id="kpd-alerts-backdrop"></div>
                    <div class="kpd-alerts-panel">
                        <div class="kpd-alerts-head">
                            <h3><?php echo esc_html__('Account Alerts & Notices', 'kovapoint-vtu'); ?></h3>
                            <button type="button" class="kpd-alerts-close" id="kpd-alerts-close" aria-label="<?php echo esc_attr__('Dismiss Alerts', 'kovapoint-vtu'); ?>">&times;</button>
                        </div>
                        <div class="kpd-alerts-body">
                            <?php if ($needs_2fa) : ?>
                                <div class="kpd-alert-item warning">
                                    <strong><?php echo esc_html__('Enable Email 2FA Security', 'kovapoint-vtu'); ?></strong>
                                    <p><?php echo esc_html__('Protect your wallet and transactions with email verification & a 4-digit PIN.', 'kovapoint-vtu'); ?></p>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'security', $dash_url)); ?>" class="kpd-alert-link"><?php echo esc_html__('Set Up Security Now', 'kovapoint-vtu'); ?> &rarr;</a>
                                </div>
                            <?php endif; ?>

                            <?php if (! empty($active_bc)) : ?>
                                <?php foreach ($active_bc as $bc_row) : ?>
                                    <div class="kpd-alert-item info">
                                        <strong><?php echo esc_html($bc_row['title'] ?? __('Announcement', 'kovapoint-vtu')); ?></strong>
                                        <p><?php echo esc_html($bc_row['message'] ?? ''); ?></p>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>

                            <?php if (! $needs_2fa && empty($active_bc)) : ?>
                                <div class="kpd-alert-empty"><?php echo esc_html__('You are all caught up — no pending alerts right now.', 'kovapoint-vtu'); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php
            if (class_exists('Kovapoint_Broadcasts')) {
                Kovapoint_Broadcasts::render_dashboard_popups();
            }
            wp_enqueue_script('kovapoint-portal-ui');
            ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Render categorized, tier-filtered All Services Hub (?service=services).
     *
     * @param array<int, array<string, string>> $nav_items Tier-filtered nav items.
     * @param string                            $dash_url  Dashboard base permalink.
     * @param bool                              $is_pro    Whether Pro services are active.
     * @return string Escaped HTML markup.
     */
    protected static function render_services_hub($nav_items, $dash_url, $is_pro) {
        $by_slug = array();
        foreach ($nav_items as $item) {
            $by_slug[$item['slug']] = $item;
        }

        $categories = array(
            array(
                'title' => __('Airtime & Mobile Data', 'kovapoint-vtu'),
                'slugs' => array('data', 'airtime', 'airtime_to_cash'),
            ),
            array(
                'title' => __('Bills, Exams & Identity', 'kovapoint-vtu'),
                'slugs' => array('electricity', 'cable', 'exam', 'kyc', 'vnum', 'bulk_sms', 'smm'),
            ),
            array(
                'title' => __('Business & Printing', 'kovapoint-vtu'),
                'slugs' => array('card_printing', 'data_pin', 'own_portal'),
            ),
            array(
                'title' => __('Digital Marketplaces', 'kovapoint-vtu'),
                'slugs' => array('socialmart', 'assethub'),
            ),
            array(
                'title' => __('Wallet, Growth & Account', 'kovapoint-vtu'),
                'slugs' => array('wallet', 'p2p_growth', 'transactions', 'pricing', 'developer_api', 'profile', 'security'),
            ),
        );

        ob_start();
        ?>
        <div class="kpd-services-hub">
            <div class="kpd-hub-hero">
                <div>
                    <span class="kpd-hub-badge"><?php echo $is_pro ? esc_html__('Full Digital Catalog', 'kovapoint-vtu') : esc_html__('Core Digital Catalog', 'kovapoint-vtu'); ?></span>
                    <h1><?php echo esc_html__('All Services', 'kovapoint-vtu'); ?></h1>
                    <p><?php echo esc_html__('Instant automated purchases across every category enabled on this portal.', 'kovapoint-vtu'); ?></p>
                </div>
            </div>

            <?php foreach ($categories as $cat) : ?>
                <?php
                $cat_items = array();
                foreach ($cat['slugs'] as $c_slug) {
                    if (isset($by_slug[$c_slug])) {
                        $cat_items[] = $by_slug[$c_slug];
                    }
                }
                if (empty($cat_items)) {
                    continue;
                }
                ?>
                <div class="kpd-hub-section">
                    <h2 class="kpd-hub-sec-title"><?php echo esc_html($cat['title']); ?></h2>
                    <div class="kpd-hub-grid">
                        <?php foreach ($cat_items as $it) : ?>
                            <?php
                            $bg  = sanitize_hex_color($it['bg'] ?? '') ?: '#ecfdf5';
                            $clr = sanitize_hex_color($it['color'] ?? '') ?: '#0f7640';
                            ?>
                            <a href="<?php echo esc_url(add_query_arg('service', $it['slug'], $dash_url)); ?>" class="kpd-hub-card">
                                <span class="kpd-tile-ico" style="background:<?php echo esc_attr($bg); ?>;color:<?php echo esc_attr($clr); ?>;">
                                    <?php echo self::get_nav_svg($it['slug']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses() in get_nav_svg(). ?>
                                </span>
                                <div class="kpd-hub-card-txt">
                                    <strong><?php echo esc_html($it['label']); ?></strong>
                                    <span><?php echo esc_html($it['desc']); ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Render Business Hub (?service=biz): Own a Portal first + tier-entitled venture cards only.
     *
     * @param string                             $biz_name  Site business name.
     * @param array<string, array<string,string>> $valid_map Map of enabled nav items by slug.
     * @param string                             $dash_url  Dashboard base permalink.
     * @param bool                               $is_pro    Whether Pro tier features are enabled.
     * @return string Escaped HTML markup.
     */
    protected static function render_biz_hub($biz_name, $valid_map, $dash_url, $is_pro) {
        $has_vouchers = isset($valid_map['card_printing']) || isset($valid_map['data_pin']);
        $has_markets  = isset($valid_map['socialmart']) || isset($valid_map['assethub']);

        ob_start();
        ?>
        <div class="kpd-biz-hub">
            <div class="kpd-hub-hero">
                <div>
                    <span class="kpd-hub-badge"><?php echo esc_html__('Start Your Venture', 'kovapoint-vtu'); ?></span>
                    <h1>
                        <?php
                        /* translators: %s: business brand name */
                        printf(esc_html__('Startup with %s', 'kovapoint-vtu'), esc_html($biz_name));
                        ?>
                    </h1>
                    <p>
                        <?php
                        if ($has_vouchers || $has_markets) {
                            echo esc_html__('Launch your own branded reseller portal, print offline recharge & data vouchers, or trade digital assets.', 'kovapoint-vtu');
                        } else {
                            echo esc_html__('Launch your own branded automated VTU portal ready for instant airtime and data sales.', 'kovapoint-vtu');
                        }
                        ?>
                    </p>
                </div>
            </div>

            <?php if (isset($valid_map['own_portal'])) : ?>
                <div class="kpd-hub-section">
                    <h2 class="kpd-hub-sec-title"><?php echo esc_html__('Reseller Portal Launchpad', 'kovapoint-vtu'); ?></h2>
                    <div class="kpd-biz-cards">
                        <div class="kpd-biz-card featured">
                            <div class="kpd-biz-top">
                                <span class="kpd-tile-ico" style="background:#ecfdf5;color:#0f7640;">
                                    <?php echo self::get_nav_svg('own_portal'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses(). ?>
                                </span>
                                <span class="kpd-tag-green"><?php echo esc_html__('Popular', 'kovapoint-vtu'); ?></span>
                            </div>
                            <h3><?php echo esc_html__('Own a VTU Portal', 'kovapoint-vtu'); ?></h3>
                            <p class="kpd-biz-sub"><?php echo esc_html__('Fully Managed • Ready in Minutes', 'kovapoint-vtu'); ?></p>
                            <p class="kpd-biz-desc"><?php echo esc_html__('Launch a branded VTU business website with custom domain support, automated wallet funding, and instant vending.', 'kovapoint-vtu'); ?></p>
                            <div class="kpd-biz-foot">
                                <span><?php echo esc_html__('Turnkey Cloud Setup', 'kovapoint-vtu'); ?></span>
                                <a href="<?php echo esc_url(add_query_arg('service', 'own_portal', $dash_url)); ?>" class="kpd-btn-primary"><?php echo esc_html__('Launch Portal', 'kovapoint-vtu'); ?> &rarr;</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($has_vouchers) : ?>
                <div class="kpd-hub-section">
                    <h2 class="kpd-hub-sec-title"><?php echo esc_html__('Offline Voucher Printing', 'kovapoint-vtu'); ?></h2>
                    <div class="kpd-biz-cards">
                        <?php if (isset($valid_map['card_printing'])) : ?>
                            <div class="kpd-biz-card">
                                <div class="kpd-biz-top">
                                    <span class="kpd-tile-ico" style="background:#ccfbf1;color:#0f766e;">
                                        <?php echo self::get_nav_svg('card_printing'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses(). ?>
                                    </span>
                                    <span class="kpd-tag-green"><?php echo esc_html__('High Margin', 'kovapoint-vtu'); ?></span>
                                </div>
                                <h3><?php echo esc_html__('Recharge Card Printing', 'kovapoint-vtu'); ?></h3>
                                <p class="kpd-biz-sub"><?php echo esc_html__('Branded e-PINs • All Networks', 'kovapoint-vtu'); ?></p>
                                <p class="kpd-biz-desc"><?php echo esc_html__('Print physical recharge vouchers with your shop header across 58mm, 80mm, and A4 sheets.', 'kovapoint-vtu'); ?></p>
                                <div class="kpd-biz-foot">
                                    <span><?php echo esc_html__('Thermal & A4', 'kovapoint-vtu'); ?></span>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'card_printing', $dash_url)); ?>" class="kpd-btn-primary"><?php echo esc_html__('Print Cards', 'kovapoint-vtu'); ?> &rarr;</a>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php if (isset($valid_map['data_pin'])) : ?>
                            <div class="kpd-biz-card">
                                <div class="kpd-biz-top">
                                    <span class="kpd-tile-ico" style="background:#e0f2fe;color:#0369a1;">
                                        <?php echo self::get_nav_svg('data_pin'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses(). ?>
                                    </span>
                                    <span class="kpd-tag-slate"><?php echo esc_html__('Fast Moving', 'kovapoint-vtu'); ?></span>
                                </div>
                                <h3><?php echo esc_html__('Data PIN Printing', 'kovapoint-vtu'); ?></h3>
                                <p class="kpd-biz-sub"><?php echo esc_html__('Physical Data Cards', 'kovapoint-vtu'); ?></p>
                                <p class="kpd-biz-desc"><?php echo esc_html__('Generate printable offline data PINs with serial numbers for retail shops and campuses.', 'kovapoint-vtu'); ?></p>
                                <div class="kpd-biz-foot">
                                    <span><?php echo esc_html__('Custom Shop Header', 'kovapoint-vtu'); ?></span>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'data_pin', $dash_url)); ?>" class="kpd-btn-primary"><?php echo esc_html__('Print Data', 'kovapoint-vtu'); ?> &rarr;</a>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($has_markets) : ?>
                <div class="kpd-hub-section">
                    <h2 class="kpd-hub-sec-title"><?php echo esc_html__('Digital Assets & Escrow', 'kovapoint-vtu'); ?></h2>
                    <div class="kpd-biz-cards">
                        <?php if (isset($valid_map['socialmart'])) : ?>
                            <div class="kpd-biz-card">
                                <div class="kpd-biz-top">
                                    <span class="kpd-tile-ico" style="background:#ede9fe;color:#6d28d9;">
                                        <?php echo self::get_nav_svg('socialmart'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses(). ?>
                                    </span>
                                    <span class="kpd-tag-slate"><?php echo esc_html__('Escrow Guard', 'kovapoint-vtu'); ?></span>
                                </div>
                                <h3><?php echo esc_html__('SocialMart Escrow', 'kovapoint-vtu'); ?></h3>
                                <p class="kpd-biz-sub"><?php echo esc_html__('Verified Social Accounts', 'kovapoint-vtu'); ?></p>
                                <p class="kpd-biz-desc"><?php echo esc_html__('Buy and sell verified social media channels with automated dispute resolution and escrow protection.', 'kovapoint-vtu'); ?></p>
                                <div class="kpd-biz-foot">
                                    <span><?php echo esc_html__('100% Escrow', 'kovapoint-vtu'); ?></span>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'socialmart', $dash_url)); ?>" class="kpd-btn-primary"><?php echo esc_html__('Open Market', 'kovapoint-vtu'); ?> &rarr;</a>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php if (isset($valid_map['assethub'])) : ?>
                            <div class="kpd-biz-card">
                                <div class="kpd-biz-top">
                                    <span class="kpd-tile-ico" style="background:#dcfce7;color:#0f7640;">
                                        <?php echo self::get_nav_svg('assethub'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by wp_kses(). ?>
                                    </span>
                                    <span class="kpd-tag-green"><?php echo esc_html__('Digital Tools', 'kovapoint-vtu'); ?></span>
                                </div>
                                <h3><?php echo esc_html__('AssetHub', 'kovapoint-vtu'); ?></h3>
                                <p class="kpd-biz-sub"><?php echo esc_html__('Software Tools & Licenses', 'kovapoint-vtu'); ?></p>
                                <p class="kpd-biz-desc"><?php echo esc_html__('Browse verified software licenses, SaaS subscriptions, and developer tools with escrow safety.', 'kovapoint-vtu'); ?></p>
                                <div class="kpd-biz-foot">
                                    <span><?php echo esc_html__('Instant Delivery', 'kovapoint-vtu'); ?></span>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'assethub', $dash_url)); ?>" class="kpd-btn-primary"><?php echo esc_html__('Browse Assets', 'kovapoint-vtu'); ?> &rarr;</a>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Render Earn & Referrals Hub (?service=earn).
     *
     * @param float                              $ref_earned Referral commission earned.
     * @param string                             $ref_url    User referral link.
     * @param string                             $dash_url   Dashboard base permalink.
     * @param bool                               $is_pro     Whether Pro tier features are enabled.
     * @param array<string, array<string,string>> $valid_map  Enabled nav map.
     * @return string Escaped HTML markup.
     */
    protected static function render_earn_hub($ref_earned, $ref_url, $dash_url, $is_pro, $valid_map) {
        ob_start();
        ?>
        <div class="kpd-earn-hub">
            <div class="kpd-hub-hero">
                <div>
                    <span class="kpd-hub-badge"><?php echo esc_html__('Commission & Growth', 'kovapoint-vtu'); ?></span>
                    <h1>&#8358;<?php echo esc_html(number_format((float) $ref_earned, 2)); ?></h1>
                    <p><?php echo esc_html__('Share your referral link with friends and resellers to earn automatic commissions on every funded order.', 'kovapoint-vtu'); ?></p>
                </div>
            </div>

            <div class="kpd-section-card">
                <div class="kpd-sec-title"><?php echo esc_html__('Your Personal Referral Link', 'kovapoint-vtu'); ?></div>
                <div class="kpd-ref-box" style="margin-top:8px;">
                    <input type="text" readonly value="<?php echo esc_attr($ref_url); ?>" class="kpd-ref-input" />
                    <button type="button" class="kpd-copy-btn" data-kpd-copy="<?php echo esc_attr($ref_url); ?>"><?php echo esc_html__('Copy Link', 'kovapoint-vtu'); ?></button>
                </div>
            </div>

            <div class="kpd-biz-cards">
                <div class="kpd-biz-card">
                    <h3><?php echo esc_html__('Compare Rates & Tariffs', 'kovapoint-vtu'); ?></h3>
                    <p class="kpd-biz-desc"><?php echo esc_html__('Inspect live data, airtime, and utility prices across your current account tier.', 'kovapoint-vtu'); ?></p>
                    <div class="kpd-biz-foot">
                        <span><?php echo esc_html__('Live Pricebook', 'kovapoint-vtu'); ?></span>
                        <a href="<?php echo esc_url(add_query_arg('service', 'pricing', $dash_url)); ?>" class="kpd-btn-primary"><?php echo esc_html__('View Rates', 'kovapoint-vtu'); ?> &rarr;</a>
                    </div>
                </div>

                <?php if ($is_pro && isset($valid_map['p2p_growth'])) : ?>
                    <div class="kpd-biz-card">
                        <h3><?php echo esc_html__('Transfers & Payouts', 'kovapoint-vtu'); ?></h3>
                        <p class="kpd-biz-desc"><?php echo esc_html__('Transfer wallet funds peer-to-peer or request commission payouts cleanly.', 'kovapoint-vtu'); ?></p>
                        <div class="kpd-biz-foot">
                            <span><?php echo esc_html__('Instant P2P', 'kovapoint-vtu'); ?></span>
                            <a href="<?php echo esc_url(add_query_arg('service', 'p2p_growth', $dash_url)); ?>" class="kpd-btn-primary"><?php echo esc_html__('Open Transfers', 'kovapoint-vtu'); ?> &rarr;</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Resolve published Dashboard page permalink cleanly.
     */
    public static function get_dashboard_url() {
        $dash_id = absint(get_option('kovapoint_dashboard_page_id', 0));
        if ($dash_id && 'publish' === get_post_status($dash_id)) {
            return get_permalink($dash_id);
        }
        $by_slug = get_page_by_path('dashboard');
        if ($by_slug && 'publish' === $by_slug->post_status) {
            return get_permalink($by_slug);
        }
        return home_url('/dashboard/');
    }
}
