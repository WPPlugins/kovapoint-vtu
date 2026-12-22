<?php
/**
 * KovaPoint Frontend Shortcodes & Terminal Renderer
 *
 * Provides the [kovapoint_vtu] shortcode for embedding the self-service
 * vending terminal on any WordPress page or post.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Shortcodes {

    /**
     * Focused single-service shortcode map: shortcode tag => [mode, required_tier].
     */
    public static function get_service_shortcode_map() {
        return array(
            'kovapoint_airtime'       => array('mode' => 'airtime', 'tier' => 'free'),
            'kovapoint_data'          => array('mode' => 'data', 'tier' => 'free'),
            'kovapoint_electricity'   => array('mode' => 'electricity', 'tier' => 'pro'),
            'kovapoint_cable'         => array('mode' => 'cable', 'tier' => 'pro'),
            'kovapoint_exam'          => array('mode' => 'exam', 'tier' => 'pro'),
            'kovapoint_card_printing' => array('mode' => 'card_printing', 'tier' => 'pro'),
            'kovapoint_data_pin'      => array('mode' => 'data_pin', 'tier' => 'pro'),
            'kovapoint_bulk_sms'      => array('mode' => 'bulk_sms', 'tier' => 'pro'),
            'kovapoint_smm'           => array('mode' => 'smm', 'tier' => 'pro'),
            'kovapoint_airtime_cash'  => array('mode' => 'airtime_to_cash', 'tier' => 'pro'),
            'kovapoint_p2p'           => array('mode' => 'p2p_growth', 'tier' => 'pro'),
            'kovapoint_kyc'           => array('mode' => 'kyc', 'tier' => 'enterprise'),
            'kovapoint_vnum'          => array('mode' => 'vnum', 'tier' => 'enterprise'),
        );
    }

    /**
     * Initialize shortcode hooks
     */
    public static function init() {
        add_shortcode('kovapoint_vtu', array(__CLASS__, 'render_terminal'));
        add_shortcode('kovapoint_vending', array(__CLASS__, 'render_terminal'));
        add_shortcode('kovapoint_home', array(__CLASS__, 'render_home_shortcode'));
        add_shortcode('kovapoint_wallet', array(__CLASS__, 'render_wallet_portal'));
        add_shortcode('kovapoint_transactions', array(__CLASS__, 'render_transactions_shortcode'));
        add_shortcode('kovapoint_history', array(__CLASS__, 'render_transactions_shortcode'));
        add_shortcode('kovapoint_own_portal', array(__CLASS__, 'render_own_portal_shortcode'));

        foreach (array_keys(self::get_service_shortcode_map()) as $tag) {
            add_shortcode($tag, array(__CLASS__, 'render_focused_service_shortcode'));
        }
    }

    /**
     * Render any focused single-service shortcode registered in get_service_shortcode_map().
     *
     * @param array|string $atts Shortcode attributes.
     * @param string|null  $content Inner content.
     * @param string       $tag Shortcode name invoked.
     * @return string
     */
    public static function render_focused_service_shortcode($atts = array(), $content = null, $tag = '') {
        $map = self::get_service_shortcode_map();
        if (! isset($map[$tag])) {
            return '';
        }

        $spec = $map[$tag];
        $tier = $spec['tier'];
        if ('pro' === $tier && (! function_exists('kovapoint_tier_allows') || ! kovapoint_tier_allows('pro_services'))) {
            return '<div class="kp-notice kp-notice-error" style="max-width:680px;margin:20px auto;">' . esc_html__('This service module is provided by the KovaPoint VTU Pro Add-on plugin.', 'kovapoint-vtu') . '</div>';
        }
        if ('enterprise' === $tier && (! function_exists('kovapoint_tier_allows') || ! kovapoint_tier_allows('enterprise'))) {
            return '<div class="kp-notice kp-notice-error" style="max-width:680px;margin:20px auto;">' . esc_html__('This service module is provided by the KovaPoint VTU Enterprise Add-on plugin.', 'kovapoint-vtu') . '</div>';
        }

        $merged = is_array($atts) ? $atts : array();
        $merged['default_mode'] = $spec['mode'];
        $merged['single']       = '1';
        return self::render_terminal($merged);
    }

    /**
     * Render the clean Edata-style commercial VTU homepage (no bloated gradient sliders).
     * Automatically filters visible services to the active tier and pulls live data rates.
     */
    public static function render_home_shortcode($atts = array()) {
        wp_enqueue_style(
            'kovapoint-terminal-css',
            KOVAPOINT_VTU_URL . 'assets/css/kovapoint-terminal.css',
            array(),
            KOVAPOINT_VTU_VERSION
        );

        $biz_override = trim((string) get_theme_mod('kps_brand_name', ''));
        $biz_name     = '' !== $biz_override ? $biz_override : (function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name'));
        $curr_sym     = (string) get_option('kovapoint_currency_symbol', '₦');
        $dash_url     = class_exists('Kovapoint_Dashboard') ? Kovapoint_Dashboard::get_dashboard_url() : home_url('/dashboard/');
        $price_id     = absint(get_option('kovapoint_pricing_page_id', 0));
        $price_url    = ($price_id && 'publish' === get_post_status($price_id)) ? get_permalink($price_id) : add_query_arg('service', 'pricing', $dash_url);
        $is_logged    = is_user_logged_in();

        $brand_colors  = function_exists('kovapoint_get_brand_colors') ? kovapoint_get_brand_colors() : array();
        $primary_col   = sanitize_hex_color((string) ($brand_colors['primary'] ?? get_theme_mod('kps_primary_color', ''))) ?: '#0f7640';
        $support_phone = trim((string) (get_theme_mod('kps_support_phone', '') ?: get_option('kovapoint_support_phone', '')));
        $support_email = trim((string) (get_theme_mod('kps_support_email', '') ?: get_option('kovapoint_support_email', get_option('admin_email', ''))));
        $airtime_disc  = max(0.0, floatval(get_option('kovapoint_airtime_discount', 1.5)));

        $is_pro = function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('pro_services');
        $is_ent = function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('enterprise');

        $fmt_price = function ($val) use ($curr_sym) {
            $num = floatval($val);
            $dec = (abs($num - round($num)) >= 0.005) ? 2 : 0;
            return $curr_sym . number_format($num, $dec);
        };

        // 1. Pull live active items across ALL Pricebook services
        $master_items = (class_exists('Kovapoint_Pricebook') && method_exists('Kovapoint_Pricebook', 'get_all_master_items'))
            ? Kovapoint_Pricebook::get_all_master_items()
            : array();

        $net_buckets = array(
            'mtn'     => array('label' => 'MTN DATA', 'short' => 'MTN', 'color' => '#d97706', 'bg' => '#fffbeb', 'plans' => array()),
            'airtel'  => array('label' => 'AIRTEL DATA', 'short' => 'Airtel', 'color' => '#dc2626', 'bg' => '#fef2f2', 'plans' => array()),
            'glo'     => array('label' => 'GLO DATA', 'short' => 'Glo', 'color' => '#16a34a', 'bg' => '#f0fdf4', 'plans' => array()),
            '9mobile' => array('label' => '9MOBILE DATA', 'short' => '9mobile', 'color' => '#065f46', 'bg' => '#ecfdf5', 'plans' => array()),
        );

        $active_airtime_nets = array();
        $by_service          = array();
        foreach ($master_items as $item) {
            if (empty($item['is_active'])) {
                continue;
            }
            $stype = (string) ($item['service_type'] ?? '');
            $comp  = strtolower((string) ($item['company'] ?? ''));
            if ('data' === $stype && isset($net_buckets[$comp])) {
                $net_buckets[$comp]['plans'][] = $item;
            } elseif ('airtime' === $stype && '' !== $comp) {
                $active_airtime_nets[$comp] = $item['company_label'] ?: strtoupper($comp);
            }
            $by_service[$stype][] = $item;
        }

        // Sort each network's data plans lowest retail price first so owner rate updates & cheapest tier show accurately
        $min_data_price  = null;
        $active_data_nets = array();
        foreach ($net_buckets as $ns => &$nb) {
            if (! empty($nb['plans'])) {
                usort($nb['plans'], function ($a, $b) {
                    return floatval($a['retail_price']) <=> floatval($b['retail_price']);
                });
                $first_p = floatval($nb['plans'][0]['retail_price']);
                if (null === $min_data_price || $first_p < $min_data_price) {
                    $min_data_price = $first_p;
                }
                $active_data_nets[] = $nb['short'];
                $nb['plans'] = array_slice($nb['plans'], 0, 6);
            }
        }
        unset($nb);

        if (empty($active_airtime_nets)) {
            $active_airtime_nets = array('mtn' => 'MTN', 'airtel' => 'Airtel', 'glo' => 'Glo', '9mobile' => '9mobile');
        }

        // 2. Pull Pro service retail catalogs when Pro tier is active
        $pro_cat = ($is_pro && class_exists('Kovapoint_Pro_Services') && method_exists('Kovapoint_Pro_Services', 'get_full_catalog'))
            ? Kovapoint_Pro_Services::get_full_catalog()
            : array();

        $elec_discos  = is_array($pro_cat['electricity'] ?? null) ? $pro_cat['electricity'] : array();
        $cable_brands = is_array($pro_cat['cable_tv'] ?? null) ? $pro_cat['cable_tv'] : array();
        $exam_plans   = is_array($pro_cat['exam_pins'] ?? null) ? $pro_cat['exam_pins'] : array();
        $sms_plans    = is_array($pro_cat['bulk_sms'] ?? null) ? $pro_cat['bulk_sms'] : ($by_service['bulk_sms'] ?? array());
        $smm_plans    = is_array($pro_cat['smm'] ?? null) ? $pro_cat['smm'] : ($by_service['smm'] ?? array());
        $voucher_list = array_merge(
            is_array($pro_cat['card_printing'] ?? null) ? $pro_cat['card_printing'] : ($by_service['card_printing'] ?? array()),
            is_array($pro_cat['data_pin'] ?? null) ? $pro_cat['data_pin'] : ($by_service['data_pin'] ?? array())
        );
        $a2c_cfg      = is_array($pro_cat['airtime_to_cash'] ?? null) ? $pro_cat['airtime_to_cash'] : array('enabled' => false, 'networks' => array());

        $min_elec_fee = null;
        foreach ($elec_discos as $ed) {
            $f = floatval($ed['fee_prepaid'] ?? 0);
            if (null === $min_elec_fee || $f < $min_elec_fee) {
                $min_elec_fee = $f;
            }
        }

        $cable_preview    = array();
        $min_cable_price  = null;
        $cable_brand_lbls = array();
        foreach ($cable_brands as $cb) {
            $bplans = is_array($cb['plans'] ?? null) ? $cb['plans'] : array();
            if (empty($bplans)) {
                continue;
            }
            usort($bplans, function ($a, $b) {
                return floatval($a['retail_price']) <=> floatval($b['retail_price']);
            });
            $cable_brand_lbls[] = $cb['name'];
            $low_c = floatval($bplans[0]['retail_price']);
            if (null === $min_cable_price || $low_c < $min_cable_price) {
                $min_cable_price = $low_c;
            }
            foreach (array_slice($bplans, 0, 2) as $bp) {
                $cable_preview[] = $bp;
            }
        }

        $min_exam_price = null;
        $exam_labels    = array();
        if (! empty($exam_plans)) {
            usort($exam_plans, function ($a, $b) {
                return floatval($a['retail_price']) <=> floatval($b['retail_price']);
            });
            $min_exam_price = floatval($exam_plans[0]['retail_price']);
            foreach ($exam_plans as $ep) {
                $lbl = strtoupper((string) ($ep['brand'] ?? ($ep['name'] ?? '')));
                if ('' !== $lbl && ! in_array($lbl, $exam_labels, true)) {
                    $exam_labels[] = $lbl;
                }
            }
        }

        $min_sms_price = ! empty($sms_plans) ? min(array_map(function ($x) { return floatval($x['retail_price'] ?? 0); }, $sms_plans)) : null;
        $min_smm_price = ! empty($smm_plans) ? min(array_map(function ($x) { return floatval($x['retail_price'] ?? 0); }, $smm_plans)) : null;
        $min_vch_price = ! empty($voucher_list) ? min(array_map(function ($x) { return floatval($x['retail_price'] ?? 0); }, $voucher_list)) : null;

        // 3. Determine ACTUAL owner-configured wallet funding methods
        $funding_methods = array();
        $dva_prov        = strtolower((string) get_option('kovapoint_dva_provider', 'none'));
        $dva_active      = function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('dva') && in_array($dva_prov, array('monnify', 'paystack', 'payvessel', 'flutterwave'), true);
        if ($dva_active) {
            $dva_fee_lbl       = class_exists('Kovapoint_Gateways') ? Kovapoint_Gateways::get_dva_fee_badge_label() : '';
            /* translators: 1: value 1, 2: value 2 (Automated %1$s Virtual Account%2$s) */
            $funding_methods[] = sprintf(__('Automated %1$s Virtual Account%2$s', 'kovapoint-vtu'), ucfirst($dva_prov), $dva_fee_lbl ? ' (' . $dva_fee_lbl . ')' : '');
        }
        $enabled_gws = class_exists('Kovapoint_Gateways') ? Kovapoint_Gateways::get_enabled_gateways() : array();
        if (! empty($enabled_gws)) {
            $gw_names = array();
            foreach (array_keys($enabled_gws) as $gslug) {
                $gw_names[] = ucfirst($gslug);
            }
            /* translators: %s: value (Online Card/Bank Checkout (%s)) */
            $funding_methods[] = sprintf(__('Online Card/Bank Checkout (%s)', 'kovapoint-vtu'), implode(', ', $gw_names));
        }
        $bank_accounts = function_exists('kovapoint_manual_bank_accounts') ? kovapoint_manual_bank_accounts() : array();
        $bank_enabled  = (! function_exists('kovapoint_manual_bank_enabled') || kovapoint_manual_bank_enabled()) && ! empty($bank_accounts);
        if ($bank_enabled) {
            $bnames = array_unique(array_filter(array_map(function ($a) { return (string) ($a['bank_name'] ?? ''); }, $bank_accounts)));
            $funding_methods[] = ! empty($bnames)
                /* translators: %s: value (Bank Transfer (%s)) */
                ? sprintf(__('Bank Transfer (%s)', 'kovapoint-vtu'), implode(', ', array_slice($bnames, 0, 2)))
                : __('Direct Bank Transfer', 'kovapoint-vtu');
        }

        // 4. Build service cards strictly from active owner services & real prices
        $cards = array();
        if (! empty($active_data_nets)) {
            $cards[] = array(
                'slug'  => 'data',
                'icon'  => '&#128246;',
                'bg'    => '#fef3c7',
                'color' => '#d97706',
                /* translators: %s: value (From %s) */
                'badge' => null !== $min_data_price ? sprintf(__('From %s', 'kovapoint-vtu'), $fmt_price($min_data_price)) : __('Live Rates', 'kovapoint-vtu'),
                'title' => __('Buy Cheap Data', 'kovapoint-vtu'),
                /* translators: %s: value (Instant SME, Corporate Gifting & Direct data bundles across %s.) */
                'desc'  => sprintf(__('Instant SME, Corporate Gifting & Direct data bundles across %s.', 'kovapoint-vtu'), implode(', ', $active_data_nets)),
            );
        }
        $cards[] = array(
            'slug'  => 'airtime',
            'icon'  => '&#9742;',
            'bg'    => '#dbeafe',
            'color' => '#2563eb',
            /* translators: %s: value (Save %s%%) */
            'badge' => $airtime_disc > 0 ? sprintf(__('Save %s%%', 'kovapoint-vtu'), rtrim(rtrim(number_format($airtime_disc, 2), '0'), '.')) : __('Instant VTU', 'kovapoint-vtu'),
            'title' => __('Airtime Top-Up', 'kovapoint-vtu'),
            'desc'  => $airtime_disc > 0
                /* translators: 1: value 1, 2: value 2 (Instant VTU airtime on %1$s with %2$s%% customer discount.) */
                ? sprintf(__('Instant VTU airtime on %1$s with %2$s%% customer discount.', 'kovapoint-vtu'), implode(', ', array_values($active_airtime_nets)), rtrim(rtrim(number_format($airtime_disc, 2), '0'), '.'))
                /* translators: %s: value (Instant VTU airtime recharge across %s.) */
                : sprintf(__('Instant VTU airtime recharge across %s.', 'kovapoint-vtu'), implode(', ', array_values($active_airtime_nets))),
        );

        if ($is_pro) {
            if (! empty($elec_discos)) {
                $cards[] = array(
                    'slug'  => 'electricity',
                    'icon'  => '&#9889;',
                    'bg'    => '#fef3c7',
                    'color' => '#b45309',
                    /* translators: %s: value (%s Fee) */
                    'badge' => (null !== $min_elec_fee && $min_elec_fee > 0) ? sprintf(__('%s Fee', 'kovapoint-vtu'), $fmt_price($min_elec_fee)) : __('Zero Extra Fee', 'kovapoint-vtu'),
                    'title' => __('Electricity Payment', 'kovapoint-vtu'),
                    /* translators: %d: count/number (Prepaid & Postpaid meter verification and instant tokens acros...) */
                    'desc'  => sprintf(__('Prepaid & Postpaid meter verification and instant tokens across %d active DisCos.', 'kovapoint-vtu'), count($elec_discos)),
                );
            }
            if (! empty($cable_brand_lbls)) {
                $cards[] = array(
                    'slug'  => 'cable',
                    'icon'  => '&#128250;',
                    'bg'    => '#ede9fe',
                    'color' => '#7c3aed',
                    /* translators: %s: value (From %s) */
                    'badge' => null !== $min_cable_price ? sprintf(__('From %s', 'kovapoint-vtu'), $fmt_price($min_cable_price)) : __('Instant Renewal', 'kovapoint-vtu'),
                    'title' => __('Cable TV Renewal', 'kovapoint-vtu'),
                    /* translators: %s: value (Verify smartcard & renew %s bouquets instantly.) */
                    'desc'  => sprintf(__('Verify smartcard & renew %s bouquets instantly.', 'kovapoint-vtu'), implode(', ', $cable_brand_lbls)),
                );
            }
            if (! empty($exam_plans)) {
                $cards[] = array(
                    'slug'  => 'exam',
                    'icon'  => '&#127891;',
                    'bg'    => '#d1fae5',
                    'color' => '#047857',
                    /* translators: %s: value (From %s) */
                    'badge' => null !== $min_exam_price ? sprintf(__('From %s', 'kovapoint-vtu'), $fmt_price($min_exam_price)) : __('Instant e-PIN', 'kovapoint-vtu'),
                    'title' => __('Exam Result PINs', 'kovapoint-vtu'),
                    /* translators: %s: value (Instant %s scratch card & registration PIN delivery.) */
                    'desc'  => sprintf(__('Instant %s scratch card & registration PIN delivery.', 'kovapoint-vtu'), ! empty($exam_labels) ? implode(', ', $exam_labels) : 'Exam'),
                );
            }
            if (! empty($voucher_list)) {
                $cards[] = array(
                    'slug'  => 'card_printing',
                    'icon'  => '&#128424;',
                    'bg'    => '#ccfbf1',
                    'color' => '#0f766e',
                    /* translators: %s: value (From %s) */
                    'badge' => null !== $min_vch_price ? sprintf(__('From %s', 'kovapoint-vtu'), $fmt_price($min_vch_price)) : __('POS Ready', 'kovapoint-vtu'),
                    'title' => __('Recharge & Data PIN', 'kovapoint-vtu'),
                    'desc'  => __('Generate & print branded telecom recharge cards & data vouchers.', 'kovapoint-vtu'),
                );
            }
            if (! empty($sms_plans)) {
                $cards[] = array(
                    'slug'  => 'bulk_sms',
                    'icon'  => '&#128172;',
                    'bg'    => '#e0e7ff',
                    'color' => '#4338ca',
                    /* translators: %s: value (%s / SMS) */
                    'badge' => null !== $min_sms_price ? sprintf(__('%s / SMS', 'kovapoint-vtu'), $fmt_price($min_sms_price)) : __('Custom ID', 'kovapoint-vtu'),
                    'title' => __('Bulk SMS', 'kovapoint-vtu'),
                    'desc'  => __('Send high-delivery bulk messages with your custom Sender ID.', 'kovapoint-vtu'),
                );
            }
            if (! empty($smm_plans)) {
                $cards[] = array(
                    'slug'  => 'smm',
                    'icon'  => '&#128640;',
                    'bg'    => '#fce7f3',
                    'color' => '#be185d',
                    /* translators: %s: value (From %s / unit) */
                    'badge' => null !== $min_smm_price ? sprintf(__('From %s / unit', 'kovapoint-vtu'), $fmt_price($min_smm_price)) : __('Social Growth', 'kovapoint-vtu'),
                    'title' => __('SMM Boosting', 'kovapoint-vtu'),
                    'desc'  => __('Boost followers, views & engagement across major social platforms.', 'kovapoint-vtu'),
                );
            }
            if (! empty($a2c_cfg['enabled']) && ! empty($a2c_cfg['networks'])) {
                $max_pct = max(array_map(function ($n) { return floatval($n['payout_percent'] ?? 0); }, $a2c_cfg['networks']));
                $cards[] = array(
                    'slug'  => 'airtime_to_cash',
                    'icon'  => '&#128176;',
                    'bg'    => '#dcfce7',
                    'color' => '#15803d',
                    /* translators: %s: value (Up to %s%%) */
                    'badge' => $max_pct > 0 ? sprintf(__('Up to %s%%', 'kovapoint-vtu'), rtrim(rtrim(number_format($max_pct, 1), '0'), '.')) : __('Cashout', 'kovapoint-vtu'),
                    'title' => __('Airtime to Cash', 'kovapoint-vtu'),
                    'desc'  => __('Convert excess airtime credit cleanly into spendable wallet balance.', 'kovapoint-vtu'),
                );
            }
            if (shortcode_exists('kovapoint_socialmart') || shortcode_exists('kovapoint_assethub')) {
                $cards[] = array(
                    'slug'  => 'socialmart',
                    'icon'  => '&#128722;',
                    'bg'    => '#ede9fe',
                    'color' => '#6d28d9',
                    'badge' => __('Escrow Protected', 'kovapoint-vtu'),
                    'title' => __('SocialMart & AssetHub', 'kovapoint-vtu'),
                    'desc'  => __('Buy and sell verified digital accounts & software securely.', 'kovapoint-vtu'),
                );
            }
        }

        if ($is_ent) {
            $cards[] = array(
                'slug'  => 'kyc',
                'icon'  => '&#128196;',
                'bg'    => '#f3e8ff',
                'color' => '#7c3aed',
                'badge' => __('Verified Lookup', 'kovapoint-vtu'),
                'title' => __('Identity & KYC Slips', 'kovapoint-vtu'),
                'desc'  => __('Verify BVN, NIN & CAC business records with printable slips.', 'kovapoint-vtu'),
            );
            $cards[] = array(
                'slug'  => 'vnum',
                'icon'  => '&#127760;',
                'bg'    => '#ccfbf1',
                'color' => '#0f766e',
                'badge' => __('Live Inbox', 'kovapoint-vtu'),
                'title' => __('Virtual OTP Numbers', 'kovapoint-vtu'),
                'desc'  => __('Get temporary or dedicated virtual numbers with real-time SMS inbox.', 'kovapoint-vtu'),
            );
        }

        if (! function_exists('kovapoint_own_portal_enabled') || kovapoint_own_portal_enabled()) {
            $cards[] = array(
                'slug'  => 'own_portal',
                'icon'  => '&#127970;',
                'bg'    => '#fef3c7',
                'color' => '#b45309',
                'badge' => __('Turnkey Portal', 'kovapoint-vtu'),
                'title' => __('Own a VTU Website', 'kovapoint-vtu'),
                /* translators: %s: value (Launch your own automated VTU website with domain setup via %s.) */
                'desc'  => sprintf(__('Launch your own automated VTU website with domain setup via %s.', 'kovapoint-vtu'), $biz_name),
            );
        }

        // 5. Resolve Homepage CMS sections & template hero copy cleanly
        $funding_summary = ! empty($funding_methods) ? implode(', ', $funding_methods) : '';
        $hp              = class_exists('Kovapoint_Homepage_CMS')
            ? Kovapoint_Homepage_CMS::resolve($funding_summary)
            : array();

        $default_title = __('Buy Cheap Data, Airtime & Pay Utility Bills Instantly', 'kovapoint-vtu');

        $hero_badge_cms = ! empty($hp['hero_badge']) ? (string) $hp['hero_badge'] : '';
        $hero_badge     = '' !== $hero_badge_cms
            ? $hero_badge_cms
            /* translators: %s: business brand name */
            : sprintf(__('%s • Automated VTU Platform', 'kovapoint-vtu'), $biz_name);

        $hero_title_cms = ! empty($hp['hero_title']) ? (string) $hp['hero_title'] : '';
        $hero_title_mod = trim((string) get_theme_mod('kps_hero_title', ''));
        $hero_title     = '' !== $hero_title_cms
            ? $hero_title_cms
            : ('' !== $hero_title_mod ? $hero_title_mod : $default_title);

        $hero_sub_cms = ! empty($hp['hero_subtitle']) ? (string) $hp['hero_subtitle'] : '';
        $tagline_opt  = trim((string) get_option('kovapoint_storefront_tagline', ''));
        $hero_sub_mod = trim((string) get_theme_mod('kps_hero_subtitle', ''));
        $hero_sub     = '' !== $hero_sub_cms
            ? $hero_sub_cms
            : ('' !== $hero_sub_mod
                ? $hero_sub_mod
                : ('' !== $tagline_opt
                    ? $tagline_opt
                    /* translators: %s: value (%s delivers automated 24/7 data bundles, discounted airtime, b...) */
                    : sprintf(__('%s delivers automated 24/7 data bundles, discounted airtime, bills & digital services at real owner rates.', 'kovapoint-vtu'), $biz_name)));

        $hero_cta_primary   = ! empty($hp['hero_cta_primary']) ? (string) $hp['hero_cta_primary'] : __('Create Free Account →', 'kovapoint-vtu');
        $hero_cta_secondary = ! empty($hp['hero_cta_secondary']) ? (string) $hp['hero_cta_secondary'] : __('View Live Prices', 'kovapoint-vtu');

        $accent_col = sanitize_hex_color((string) ($brand_colors['accent'] ?? get_theme_mod('kps_accent_color', ''))) ?: '#10b981';

        ob_start();
        include_once KOVAPOINT_VTU_DIR . 'includes/public/partials/shortcode-home.php';
        kovapoint_render_partial_home(get_defined_vars());

        return ob_get_clean();
    }

    /**
     * Render the interactive frontend terminal
     *
     * @param array $atts Shortcode attributes.
     * @return string HTML output.
     */
    public static function render_terminal($atts) {
        $atts = shortcode_atts(array(
            'default_network' => 'mtn',
            'default_mode'    => 'airtime',
            'single'          => '',
        ), $atts, 'kovapoint_vtu');

        self::enqueue_wallet_assets();

        wp_enqueue_script(
            'kovapoint-terminal-js',
            KOVAPOINT_VTU_URL . 'assets/js/kovapoint-terminal.js',
            array(),
            KOVAPOINT_VTU_VERSION,
            true
        );

        $user_id   = get_current_user_id();
        $is_logged = is_user_logged_in();
        $wallet    = $is_logged ? kovapoint_wallet()->get_wallet($user_id) : null;
        $balance   = $wallet ? (float) $wallet->balance : 0.00;
        $has_pin   = $wallet ? ! empty($wallet->pin_hash) : false;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Payment gateway callback indicator parameters.
        $has_cb     = ! empty($_GET['kovapoint_topup_status']);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Marketplace checkout return indicator parameter.
        $has_mp_cb  = ! empty($_GET['kovapoint_mp_paid']);
        $biz_name   = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');

        $pro_enabled   = function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('pro_services');
        $allowed_modes = apply_filters('kovapoint_terminal_allowed_modes', array('airtime', 'data', 'wallet', 'history'));
        $is_single     = ! empty($atts['single']) && '0' !== (string) $atts['single'] && 'false' !== strtolower((string) $atts['single']);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL service tab selector.
        $qs_mode       = (! $is_single && ! empty($_GET['mode'])) ? sanitize_key(wp_unslash($_GET['mode'])) : '';

        $mode_from_qs = ($has_mp_cb && $pro_enabled)
            ? 'marketplaces'
            : ($has_cb ? 'wallet' : ($qs_mode ?: sanitize_key($atts['default_mode'])));
        if (! in_array($mode_from_qs, $allowed_modes, true)) {
            $mode_from_qs = 'airtime';
        }

        $js_config = apply_filters('kovapoint_terminal_js_config', array(
            'ajax_url'             => admin_url('admin-ajax.php'),
            'nonce'                => wp_create_nonce('kovapoint_terminal_nonce'),
            'user_logged_in'       => $is_logged,
            'user_balance'         => $balance,
            'has_pin'              => $has_pin,
            'login_url'            => wp_login_url(get_permalink()),
            'currency_sym'         => '₦',
            'airtime_discount'     => floatval(get_option('kovapoint_airtime_discount', 1.5)),
            'pro_services_enabled' => $pro_enabled,
            'mp_paid_return'       => $has_mp_cb,
            'beneficiaries'        => $is_logged ? Kovapoint_Vending::get_user_beneficiaries($user_id) : array(),
        ));
        wp_localize_script('kovapoint-terminal-js', 'kovapoint_config', $js_config);
        wp_enqueue_script('kovapoint-portal-ui');

        $networks = Kovapoint_Vending::get_networks();

        $mode_titles = array(
            'airtime'         => __('Buy Airtime', 'kovapoint-vtu'),
            'data'            => __('Buy Data Bundles', 'kovapoint-vtu'),
            'electricity'     => __('Pay Electricity Bill', 'kovapoint-vtu'),
            'cable'           => __('Cable TV Subscription', 'kovapoint-vtu'),
            'exam'            => __('Exam Result PINs', 'kovapoint-vtu'),
            'card_printing'   => __('Recharge Card Printing', 'kovapoint-vtu'),
            'data_pin'        => __('Data PIN Generation', 'kovapoint-vtu'),
            'bulk_sms'        => __('Send Bulk SMS', 'kovapoint-vtu'),
            'smm'             => __('Social Media Boosting (SMM)', 'kovapoint-vtu'),
            'airtime_to_cash' => __('Airtime to Cash Converter', 'kovapoint-vtu'),
            'marketplaces'    => __('Escrow Marketplaces', 'kovapoint-vtu'),
            'p2p_growth'      => __('P2P Transfers, Tiers & Bank Payouts', 'kovapoint-vtu'),
            'kyc'             => __('Identity Verification & KYC Slips', 'kovapoint-vtu'),
            'vnum'            => __('Virtual Numbers & OTP Inbox', 'kovapoint-vtu'),
            'wallet'          => __('Wallet & Funding', 'kovapoint-vtu'),
            'history'         => __('Transaction History', 'kovapoint-vtu'),
        );
        $terminal_heading = $is_single && isset($mode_titles[$mode_from_qs])
            ? $mode_titles[$mode_from_qs]
            /* translators: %s: value (%s Recharge Hub) */
            : sprintf(__('%s Recharge Hub', 'kovapoint-vtu'), $biz_name);

        ob_start();
        include_once KOVAPOINT_VTU_DIR . 'includes/public/partials/shortcode-terminal.php';
        kovapoint_render_partial_terminal(get_defined_vars());

        return ob_get_clean();
    }

    /**
     * Enqueue shared terminal CSS + wallet JS bundle cleanly.
     */
    public static function enqueue_wallet_assets() {
        wp_enqueue_script('kovapoint-portal-ui');
        wp_enqueue_style(
            'kovapoint-terminal-css',
            KOVAPOINT_VTU_URL . 'assets/css/kovapoint-terminal.css',
            array(),
            KOVAPOINT_VTU_VERSION
        );
        wp_enqueue_script(
            'kovapoint-wallet-js',
            KOVAPOINT_VTU_URL . 'assets/js/kovapoint-wallet.js',
            array(),
            KOVAPOINT_VTU_VERSION,
            true
        );

        $user_id   = get_current_user_id();
        $is_logged = is_user_logged_in();
        $wallet    = $is_logged ? kovapoint_wallet()->get_wallet($user_id) : null;

        wp_localize_script('kovapoint-wallet-js', 'kovapoint_wallet_config', array(
            'ajax_url'       => admin_url('admin-ajax.php'),
            'nonce'          => wp_create_nonce('kovapoint_terminal_nonce'),
            'user_logged_in' => $is_logged,
            'user_balance'   => $wallet ? (float) $wallet->balance : 0.00,
            'has_pin'        => $wallet ? ! empty($wallet->pin_hash) : false,
        ));
    }

    /**
     * Render Customer Wallet Dashboard, Funding & Security PIN Shortcode: [kovapoint_wallet]
     *
     * @param array $atts Shortcode attributes.
     * @return string HTML output.
     */
    public static function render_wallet_portal($atts = array()) {
        ob_start();
        self::output_wallet_portal($atts);
        return ob_get_clean();
    }

    /**
     * Echo Customer Digital Wallet & Multi-Gateway Funding markup cleanly.
     *
     * @param array $atts Shortcode attributes.
     */
    public static function output_wallet_portal($atts = array()) {
        $atts = shortcode_atts(array(
            'history_limit' => 5,
            'embedded'      => '0',
        ), $atts, 'kovapoint_wallet');

        $is_embedded = '1' === (string) $atts['embedded'];
        self::enqueue_wallet_assets();

        include_once KOVAPOINT_VTU_DIR . 'includes/public/partials/shortcode-wallet.php';
        kovapoint_render_partial_wallet(get_defined_vars());

    }

    /**
     * Render Customer Transaction History & Receipt Shortcode: [kovapoint_transactions] / [kovapoint_history]
     *
     * @param array $atts Shortcode attributes.
     * @return string HTML output.
     */
    public static function render_transactions_shortcode($atts = array()) {
        ob_start();
        self::output_transactions_shortcode($atts);
        return ob_get_clean();
    }

    /**
     * Echo Customer Transaction History & Receipt markup cleanly.
     *
     * @param array $atts Shortcode attributes.
     */
    public static function output_transactions_shortcode($atts = array()) {
        $atts = shortcode_atts(array(
            'limit'    => 15,
            'embedded' => '0',
        ), $atts, 'kovapoint_transactions');

        self::enqueue_wallet_assets();

        if (! is_user_logged_in()) {
            echo '<div class="kp-terminal" style="padding:28px;text-align:center;"><p style="color:#64748b;font-size:14px;">' . esc_html__('Please sign in to view your transaction history.', 'kovapoint-vtu') . '</p><a href="' . esc_url(wp_login_url(get_permalink())) . '" class="kp-action-btn" style="display:inline-block;width:auto;padding:10px 24px;text-decoration:none;">' . esc_html__('Sign In', 'kovapoint-vtu') . '</a></div>';
            return;
        }

        $is_embedded = '1' === (string) $atts['embedded'];
        ?>
        <div class="<?php echo $is_embedded ? 'kp-transactions-wrap' : 'kp-terminal kp-transactions-wrap'; ?>" data-per-page="<?php echo esc_attr(absint($atts['limit'])); ?>">
            <?php if (! $is_embedded) : ?>
                <div class="kp-terminal-header">
                    <h3 class="kp-terminal-title"><?php echo esc_html__('Transaction History & Receipts', 'kovapoint-vtu'); ?></h3>
                </div>
            <?php endif; ?>
            <div class="kp-tx-list"></div>
            <div class="kp-tx-pager"></div>
        </div>

        <!-- History Receipt Modal (Single instance safe) -->
        <?php if (! did_action('kovapoint_history_modal_rendered')) : ?>
            <?php do_action('kovapoint_history_modal_rendered'); ?>
            <div id="kp-history-receipt-modal" class="kp-modal-overlay">
                <div class="kp-modal-card">
                    <h3 style="margin: 0 0 6px; font-size: 18px; color: #0f172a;"><?php echo esc_html__('Transaction Receipt', 'kovapoint-vtu'); ?></h3>
                    <div id="kp-history-receipt-body" class="kp-receipt-box"></div>
                    <div style="display: flex; gap: 8px; margin-top: 16px; flex-wrap: wrap;">
                        <button type="button" class="button button-large kp-hist-print-btn" data-print-mode="thermal" style="flex: 1; height: 42px; border-radius: 10px;">
                            <?php echo esc_html__('80mm POS', 'kovapoint-vtu'); ?>
                        </button>
                        <button type="button" class="button button-large kp-hist-print-btn" data-print-mode="a4" style="flex: 1; height: 42px; border-radius: 10px;">
                            <?php echo esc_html__('A4 / PDF', 'kovapoint-vtu'); ?>
                        </button>
                        <button type="button" id="kp-history-receipt-close" class="kp-action-btn" style="flex: 1; height: 42px; margin: 0; font-size: 14px;">
                            <?php echo esc_html__('Close', 'kovapoint-vtu'); ?>
                        </button>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <?php
    }

    /**
     * Render [kovapoint_own_portal] live SuperAdmin portal showcase, domain checker,
     * and on-site checkout routed through KovaPoint payment gateway with site-owner commission tracking.
     */
    public static function render_own_portal_shortcode($atts = array()) {
        $atts = shortcode_atts(array('embedded' => '0'), $atts, 'kovapoint_own_portal');

        if (function_exists('kovapoint_own_portal_enabled') && ! kovapoint_own_portal_enabled()) {
            return '';
        }

        self::enqueue_wallet_assets();

        $is_emb   = '1' === (string) $atts['embedded'];
        $biz_name = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only catalog refresh query flag.
        $force    = ! empty($_GET['kovapoint_refresh_portals']);

        $client   = new Kovapoint_API_Client();
        $catalog  = $client->get_portal_catalog($force);
        $plans    = is_array($catalog['plans'] ?? null) ? $catalog['plans'] : array();
        $exts     = is_array($catalog['extensions'] ?? null) ? $catalog['extensions'] : array();
        $gateways = is_array($catalog['gateways'] ?? null) ? $catalog['gateways'] : array();
        $def_gw   = (string) ($catalog['default_gateway'] ?? ($gateways[0]['slug'] ?? 'paystack'));

        if (empty($exts)) {
            $exts = array(
                array('extension' => '.com.ng', 'price' => 0, 'is_free_with_portal' => true),
            );
        }

        $first_ext  = (string) ($exts[0]['extension'] ?? '.com.ng');
        $first_plan = $plans[0] ?? null;

        // Pre-fill customer details if signed into WordPress
        $cur_user   = is_user_logged_in() ? wp_get_current_user() : null;
        $pref_name  = $cur_user ? trim((string) ($cur_user->display_name ?: $cur_user->user_login)) : '';
        $pref_email = $cur_user ? (string) $cur_user->user_email : '';
        $pref_phone = $cur_user ? (string) (get_user_meta($cur_user->ID, 'kovapoint_phone', true) ?: get_user_meta($cur_user->ID, 'billing_phone', true)) : '';

        $req_uri    = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
        $clean_back = remove_query_arg(
            array('kovapoint_portal_status', 'kovapoint_portal_ref', 'kovapoint_portal_name', 'kovapoint_portal_url', 'kovapoint_portal_domain', 'kovapoint_portal_msg', 'kovapoint_refresh_portals'),
            home_url($req_uri)
        );
        $ajax_url   = admin_url('admin-ajax.php');
        $nonce      = wp_create_nonce('kovapoint_terminal_nonce');

        // Gateway callback notification status on this exact WP page
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Portal checkout return notification parameters.
        $ret_status = isset($_GET['kovapoint_portal_status']) ? sanitize_key(wp_unslash($_GET['kovapoint_portal_status'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Portal checkout return reference parameter.
        $ret_ref    = isset($_GET['kovapoint_portal_ref']) ? sanitize_text_field(wp_unslash($_GET['kovapoint_portal_ref'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Portal checkout return brand name parameter.
        $ret_name   = isset($_GET['kovapoint_portal_name']) ? sanitize_text_field(wp_unslash($_GET['kovapoint_portal_name'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Portal checkout return staging URL parameter.
        $ret_url    = isset($_GET['kovapoint_portal_url']) ? esc_url_raw(wp_unslash($_GET['kovapoint_portal_url'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Portal checkout return domain parameter.
        $ret_domain = isset($_GET['kovapoint_portal_domain']) ? sanitize_text_field(wp_unslash($_GET['kovapoint_portal_domain'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Portal checkout return status message parameter.
        $ret_msg    = isset($_GET['kovapoint_portal_msg']) ? sanitize_text_field(wp_unslash($_GET['kovapoint_portal_msg'])) : '';

        ob_start();
        include_once KOVAPOINT_VTU_DIR . 'includes/public/partials/shortcode-own-portal.php';
        kovapoint_render_partial_own_portal(get_defined_vars());

        return ob_get_clean();
    }
}
