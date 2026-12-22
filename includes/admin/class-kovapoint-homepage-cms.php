<?php
/**
 * KovaPoint Admin Homepage CMS Manager
 *
 * Allows WordPress site owners to customize & toggle Hero copy, About Us + 3 stats,
 * Mission & Vision, Why Choose Us pillars, Customer Testimonials, and FAQs
 * rendered inside [kovapoint_home] and the companion Storefront homepage.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Homepage_CMS {

    const OPTION_KEY = 'kovapoint_homepage_sections';

    /**
     * Register admin hooks.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'register_menu'), 27);
        add_action('admin_init', array(__CLASS__, 'handle_post_actions'));
    }

    /**
     * Register "Homepage CMS" submenu under KovaPoint VTU.
     */
    public static function register_menu() {
        add_submenu_page(
            'kovapoint-vtu',
            __('Homepage CMS', 'kovapoint-vtu'),
            __('Homepage CMS', 'kovapoint-vtu'),
            'manage_options',
            'kovapoint-homepage-cms',
            array(__CLASS__, 'render_admin_screen')
        );
    }

    /**
     * Resolve effective storefront brand name.
     *
     * @return string
     */
    private static function get_brand_name() {
        $mod = trim((string) get_theme_mod('kps_brand_name', ''));
        if ('' !== $mod) {
            return $mod;
        }
        return function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
    }

    /**
     * Return white-labeled default homepage content matching hosted portals & self-hosted scripts.
     *
     * @param string|null $funding_summary Optional live summary of configured wallet funding methods.
     * @return array<string, mixed>
     */
    public static function get_defaults($funding_summary = null) {
        $biz_name = self::get_brand_name();

        $faq_funding_answer = ! empty($funding_summary)
            /* translators: 1: brand name, 2: configured funding methods */
            ? sprintf(__('Sign in to your %1$s dashboard and fund your wallet via %2$s.', 'kovapoint-vtu'), $biz_name, (string) $funding_summary)
            : __('Sign in to your dashboard and open Fund Wallet to view available bank transfer virtual accounts, card checkout, or manual deposit options.', 'kovapoint-vtu');

        return array(
            'hero_badge'         => '',
            'hero_title'         => '',
            'hero_subtitle'      => '',
            'hero_cta_primary'   => '',
            'hero_cta_secondary' => '',

            'about' => array(
                'enabled'      => true,
                /* translators: %s: business brand name */
                'badge'        => sprintf(__('About %s', 'kovapoint-vtu'), $biz_name),
                'title'        => __('Built to make daily telecom & utility payments effortless.', 'kovapoint-vtu'),
                /* translators: %s: business brand name */
                'description'  => sprintf(__('%s is your always-on digital services hub for affordable SME & corporate data bundles, discounted airtime, prepaid electricity tokens, cable TV renewals, and fast wallet settlement — designed for everyday users and active resellers.', 'kovapoint-vtu'), $biz_name),
                'stat_1_value' => '< 3 sec',
                'stat_1_label' => __('Average Delivery Time', 'kovapoint-vtu'),
                'stat_2_value' => '99.9%',
                'stat_2_label' => __('Automated Switch Uptime', 'kovapoint-vtu'),
                'stat_3_value' => '24/7',
                'stat_3_label' => __('Instant Auto-Refund Guard', 'kovapoint-vtu'),
            ),

            'mission_vision' => array(
                'enabled'       => true,
                'mission_title' => __('Our Mission', 'kovapoint-vtu'),
                'mission_text'  => __('To give every customer and sub-reseller instant access to affordable mobile data, seamless utility bill payments, and zero-stress wallet funding backed by transparent pricing and responsive support.', 'kovapoint-vtu'),
                'vision_title'  => __('Our Vision', 'kovapoint-vtu'),
                'vision_text'   => __('To become the most trusted everyday digital payment platform in your community — delivering speed, fairness, and automated accuracy on every single transaction.', 'kovapoint-vtu'),
            ),

            'why_choose_us' => array(
                'enabled'  => true,
                /* translators: %s: business brand name */
                'badge'    => sprintf(__('Why Choose %s', 'kovapoint-vtu'), $biz_name),
                'title'    => __('Engineered for speed, accuracy & zero hidden losses', 'kovapoint-vtu'),
                'subtitle' => __('Every order runs through redundant switches with automated status checks and instant wallet protection.', 'kovapoint-vtu'),
                'items'    => array(
                    array(
                        'title'       => __('Instant Automated Delivery', 'kovapoint-vtu'),
                        'description' => __('Data bundles, airtime, meter tokens, and exam checkers deliver automatically in seconds around the clock.', 'kovapoint-vtu'),
                    ),
                    array(
                        'title'       => __('Zero-Risk Auto Refunds', 'kovapoint-vtu'),
                        'description' => __('If an upstream network fails to fulfill your request, your wallet is refunded automatically with a clear ledger trail.', 'kovapoint-vtu'),
                    ),
                    array(
                        'title'       => __('Competitive Wholesale Pricing', 'kovapoint-vtu'),
                        'description' => __('Enjoy transparent retail and reseller pricing across MTN, Airtel, Glo, 9mobile, DisCos, and Pay-TV providers.', 'kovapoint-vtu'),
                    ),
                    array(
                        'title'       => __('Flexible Wallet Funding', 'kovapoint-vtu'),
                        'description' => __('Fund anytime via dedicated bank virtual accounts, online card/transfer checkout, or verified bank deposit.', 'kovapoint-vtu'),
                    ),
                    array(
                        'title'       => __('PIN-Protected Security', 'kovapoint-vtu'),
                        'description' => __('Every debit transaction and transfer requires your personal 4-digit Transaction PIN so your wallet stays safe.', 'kovapoint-vtu'),
                    ),
                    array(
                        'title'       => __('Dedicated Support Desk', 'kovapoint-vtu'),
                        'description' => __('Built-in transaction receipts, real-time notifications, and responsive support whenever you need assistance.', 'kovapoint-vtu'),
                    ),
                ),
            ),

            'testimonials' => array(
                'enabled'  => true,
                'badge'    => __('Trusted Feedback', 'kovapoint-vtu'),
                /* translators: %s: business brand name */
                'title'    => sprintf(__('What customers say about %s', 'kovapoint-vtu'), $biz_name),
                'subtitle' => __('Real stories from everyday customers, retail POS shops, and active resellers.', 'kovapoint-vtu'),
                'items'    => array(
                    array(
                        'name'  => __('Adebayo Ogunleye', 'kovapoint-vtu'),
                        'role'  => __('Retail POS Merchant', 'kovapoint-vtu'),
                        /* translators: %s: business brand name */
                        'quote' => sprintf(__('Switching to %s cut down pending data complaints at my shop. Even when MTN fluctuates, failed transactions reverse back to my wallet automatically.', 'kovapoint-vtu'), $biz_name),
                    ),
                    array(
                        'name'  => __('Chidinma Okafor', 'kovapoint-vtu'),
                        'role'  => __('Verified Reseller', 'kovapoint-vtu'),
                        'quote' => __('The wallet funding speed and transparent pricebook make it easy to serve walk-in customers quickly and track my daily margins.', 'kovapoint-vtu'),
                    ),
                    array(
                        'name'  => __('Ibrahim Danjuma', 'kovapoint-vtu'),
                        'role'  => __('Frequent Customer', 'kovapoint-vtu'),
                        'quote' => __('I buy prepaid electricity tokens and DStv subscriptions here every month. My meter token appears right on screen in under five seconds.', 'kovapoint-vtu'),
                    ),
                ),
            ),

            'faqs' => array(
                'enabled'  => true,
                'badge'    => __('Frequently Asked Questions', 'kovapoint-vtu'),
                'title'    => __('Everything you need to know', 'kovapoint-vtu'),
                /* translators: %s: business brand name */
                'subtitle' => sprintf(__('Quick answers about funding your wallet, delivery speed, and transacting on %s.', 'kovapoint-vtu'), $biz_name),
                'items'    => array(
                    array(
                        /* translators: %s: business brand name */
                        'question' => sprintf(__('How fast are data, airtime, and electricity deliveries on %s?', 'kovapoint-vtu'), $biz_name),
                        'answer'   => __('Almost all orders fulfill automatically within 1 to 3 seconds after checkout. Receipts and electricity meter tokens appear immediately on your dashboard and in your transaction history.', 'kovapoint-vtu'),
                    ),
                    array(
                        'question' => __('What happens if a transaction fails after my wallet is debited?', 'kovapoint-vtu'),
                        'answer'   => __('Our automated reconciliation switch reverses failed orders right back to your wallet automatically, and every purchase is protected by your 4-digit Transaction Security PIN.', 'kovapoint-vtu'),
                    ),
                    array(
                        'question' => __('How can I fund my wallet?', 'kovapoint-vtu'),
                        'answer'   => $faq_funding_answer,
                    ),
                    array(
                        'question' => __('Can resellers and agents get discounted pricing?', 'kovapoint-vtu'),
                        'answer'   => __('Yes. Upgraded customer packages configured in your Pricebook & Packages manager automatically unlock wholesale discounts across supported services.', 'kovapoint-vtu'),
                    ),
                ),
            ),
        );
    }

    /**
     * Resolve saved CMS overrides merged cleanly over defaults.
     *
     * @param string|null $funding_summary Optional live funding summary.
     * @return array<string, mixed>
     */
    public static function resolve($funding_summary = null) {
        $defaults = self::get_defaults($funding_summary);
        $saved    = get_option(self::OPTION_KEY, array());

        if (! is_array($saved) || empty($saved)) {
            return $defaults;
        }

        $resolved = $defaults;

        foreach (array('hero_badge', 'hero_title', 'hero_subtitle', 'hero_cta_primary', 'hero_cta_secondary') as $hero_key) {
            if (isset($saved[$hero_key]) && is_string($saved[$hero_key]) && '' !== trim($saved[$hero_key])) {
                $resolved[$hero_key] = trim($saved[$hero_key]);
            }
        }

        if (isset($saved['about']) && is_array($saved['about'])) {
            $resolved['about']['enabled'] = array_key_exists('enabled', $saved['about'])
                ? ! empty($saved['about']['enabled'])
                : $defaults['about']['enabled'];

            foreach (array('badge', 'title', 'description', 'stat_1_value', 'stat_1_label', 'stat_2_value', 'stat_2_label', 'stat_3_value', 'stat_3_label') as $field) {
                if (isset($saved['about'][$field]) && is_string($saved['about'][$field]) && '' !== trim($saved['about'][$field])) {
                    $resolved['about'][$field] = trim($saved['about'][$field]);
                }
            }
        }

        if (isset($saved['mission_vision']) && is_array($saved['mission_vision'])) {
            $resolved['mission_vision']['enabled'] = array_key_exists('enabled', $saved['mission_vision'])
                ? ! empty($saved['mission_vision']['enabled'])
                : $defaults['mission_vision']['enabled'];

            foreach (array('mission_title', 'mission_text', 'vision_title', 'vision_text') as $field) {
                if (isset($saved['mission_vision'][$field]) && is_string($saved['mission_vision'][$field]) && '' !== trim($saved['mission_vision'][$field])) {
                    $resolved['mission_vision'][$field] = trim($saved['mission_vision'][$field]);
                }
            }
        }

        foreach (array(
            'why_choose_us' => array('badge', 'title', 'subtitle'),
            'testimonials'  => array('badge', 'title', 'subtitle'),
            'faqs'          => array('badge', 'title', 'subtitle'),
        ) as $group_key => $meta_fields) {
            if (isset($saved[$group_key]) && is_array($saved[$group_key])) {
                $resolved[$group_key]['enabled'] = array_key_exists('enabled', $saved[$group_key])
                    ? ! empty($saved[$group_key]['enabled'])
                    : $defaults[$group_key]['enabled'];

                foreach ($meta_fields as $field) {
                    if (isset($saved[$group_key][$field]) && is_string($saved[$group_key][$field]) && '' !== trim($saved[$group_key][$field])) {
                        $resolved[$group_key][$field] = trim($saved[$group_key][$field]);
                    }
                }

                if (! empty($saved[$group_key]['items']) && is_array($saved[$group_key]['items'])) {
                    $resolved[$group_key]['items'] = array_values($saved[$group_key]['items']);
                }
            }
        }

        return $resolved;
    }

    /**
     * Filter and sanitize repeater item rows.
     *
     * @param mixed              $raw_rows Raw $_POST array rows.
     * @param array<int, string> $allowed_keys Field keys permitted.
     * @param array<int, string> $required_keys Keys that must be non-empty.
     * @param int                $max_rows Maximum saved items.
     * @return array<int, array<string, string>>
     */
    private static function sanitize_repeater_rows($raw_rows, array $allowed_keys, array $required_keys, $max_rows = 8) {
        if (! is_array($raw_rows)) {
            return array();
        }

        $clean = array();
        foreach ($raw_rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $item = array();
            foreach ($allowed_keys as $k) {
                $val      = isset($row[$k]) ? (string) $row[$k] : '';
                $item[$k] = in_array($k, array('description', 'quote', 'answer'), true)
                    ? trim(sanitize_textarea_field($val))
                    : trim(sanitize_text_field($val));
            }
            $valid = true;
            foreach ($required_keys as $rk) {
                if ('' === ($item[$rk] ?? '')) {
                    $valid = false;
                    break;
                }
            }
            if ($valid) {
                $clean[] = $item;
                if (count($clean) >= $max_rows) {
                    break;
                }
            }
        }

        return $clean;
    }

    /**
     * Return 1-click Storefront Homepage CMS presets tailored to merchant business models.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_presets() {
        $biz_name = self::get_brand_name();

        return array(
            'retail_hub' => array(
                'label' => __('Everyday VTU & Bills Storefront', 'kovapoint-vtu'),
                'desc'  => __('Optimized for everyday retail customers buying cheap data, airtime, electricity & cable TV.', 'kovapoint-vtu'),
                'data'  => array(
                    /* translators: %s: store/business name */
                    'hero_badge'         => sprintf(__('%s • Instant Digital Store', 'kovapoint-vtu'), $biz_name),
                    'hero_title'         => '',
                    /* translators: %s: store/business name */
                    'hero_subtitle'      => sprintf(__('Fund your %s wallet once and pay for MTN, Airtel, Glo & 9mobile data bundles, prepaid electricity tokens, cable TV, and exam PINs in seconds.', 'kovapoint-vtu'), $biz_name),
                    'hero_cta_primary'   => __('Create Free Account →', 'kovapoint-vtu'),
                    'hero_cta_secondary' => __('View Live Prices', 'kovapoint-vtu'),
                    'about'              => array(
                        'enabled'      => true,
                        /* translators: %s: store/business name */
                        'badge'        => sprintf(__('About %s', 'kovapoint-vtu'), $biz_name),
                        'title'        => __('Fast everyday telecom & utility bills without stress.', 'kovapoint-vtu'),
                        /* translators: %s: store/business name */
                        'description'  => sprintf(__('%s delivers reliable SME & corporate data bundles, discounted airtime, prepaid meter tokens, and TV renewals 24/7 with instant wallet refund protection.', 'kovapoint-vtu'), $biz_name),
                        'stat_1_value' => '< 3 sec',
                        'stat_1_label' => __('Average Vending Speed', 'kovapoint-vtu'),
                        'stat_2_value' => '99.9%',
                        'stat_2_label' => __('Automated Fulfillment', 'kovapoint-vtu'),
                        'stat_3_value' => '24/7',
                        'stat_3_label' => __('PIN & Auto-Refund Guard', 'kovapoint-vtu'),
                    ),
                ),
            ),
            'reseller_hub' => array(
                'label' => __('Reseller & POS Agent Wholesale Hub', 'kovapoint-vtu'),
                'desc'  => __('Positions your site for POS agents, bulk vendors & resellers seeking wholesale tariffs & Sub-APIs.', 'kovapoint-vtu'),
                'data'  => array(
                    /* translators: %s: store/business name */
                    'hero_badge'         => sprintf(__('%s • Wholesale Reseller Hub', 'kovapoint-vtu'), $biz_name),
                    /* translators: %s: store/business name */
                    'hero_title'         => sprintf(__('Wholesale VTU & Data Hub Powered by %s', 'kovapoint-vtu'), $biz_name),
                    'hero_subtitle'      => __('Unlock reseller package tiers, automated virtual bank accounts, printable recharge vouchers, and instant failover fulfillment for high-volume vendors.', 'kovapoint-vtu'),
                    'hero_cta_primary'   => __('Become a Reseller →', 'kovapoint-vtu'),
                    'hero_cta_secondary' => __('Compare Wholesale Rates', 'kovapoint-vtu'),
                    'about'              => array(
                        'enabled'      => true,
                        /* translators: %s: store/business name */
                        'badge'        => sprintf(__('%s Reseller Network', 'kovapoint-vtu'), $biz_name),
                        'title'        => __('Built for high-volume POS merchants & digital vendors.', 'kovapoint-vtu'),
                        /* translators: %s: store/business name */
                        'description'  => sprintf(__('%s equips agents and sub-vendors with multi-tier discounted pricebooks, instant transaction receipts, and zero-loss automatic reversals.', 'kovapoint-vtu'), $biz_name),
                        'stat_1_value' => 'Up to 5%',
                        'stat_1_label' => __('Reseller Margin Savings', 'kovapoint-vtu'),
                        'stat_2_value' => '100%',
                        'stat_2_label' => __('Automatic Reversals', 'kovapoint-vtu'),
                        'stat_3_value' => '80mm / A4',
                        'stat_3_label' => __('POS Thermal Receipts', 'kovapoint-vtu'),
                    ),
                ),
            ),
            'campus_vtu' => array(
                'label' => __('Campus & Fast Student VTU Store', 'kovapoint-vtu'),
                'desc'  => __('Streamlined messaging tailored for students purchasing data bundles, airtime, and exam checkers.', 'kovapoint-vtu'),
                'data'  => array(
                    /* translators: %s: store/business name */
                    'hero_badge'         => sprintf(__('%s • Campus Data Express', 'kovapoint-vtu'), $biz_name),
                    'hero_title'         => __('Ultra-Cheap Data Bundles & Exam PINs in 3 Seconds', 'kovapoint-vtu'),
                    'hero_subtitle'      => __('Stay online on campus with budget-friendly MTN SME, Airtel, Glo & 9mobile data bundles, WAEC/NECO result checkers, and instant bank transfer wallet top-up.', 'kovapoint-vtu'),
                    'hero_cta_primary'   => __('Start Saving Today →', 'kovapoint-vtu'),
                    'hero_cta_secondary' => __('Check Data Prices', 'kovapoint-vtu'),
                    'about'              => array(
                        'enabled'      => true,
                        'badge'        => __('Student-Friendly Tariffs', 'kovapoint-vtu'),
                        'title'        => __('Affordable bundles built to stretch every naira.', 'kovapoint-vtu'),
                        /* translators: %s: store/business name */
                        'description'  => sprintf(__('%s keeps data costs low for lectures, streaming, and assignments — with instant delivery even late at night.', 'kovapoint-vtu'), $biz_name),
                        'stat_1_value' => '1GB+',
                        'stat_1_label' => __('Pocket-Friendly Data Plans', 'kovapoint-vtu'),
                        'stat_2_value' => '< 3 sec',
                        'stat_2_label' => __('Instant PIN & Data Delivery', 'kovapoint-vtu'),
                        'stat_3_value' => 'Zero',
                        'stat_3_label' => __('Hidden Wallet Fees', 'kovapoint-vtu'),
                    ),
                ),
            ),
        );
    }

    /**
     * Handle Save / Reset / Preset POST actions cleanly before rendering.
     */
    public static function handle_post_actions() {
        if (! current_user_can('manage_options')) {
            return;
        }

        if (isset($_POST['kovapoint_apply_homepage_preset']) && check_admin_referer('kovapoint_homepage_cms_verify')) {
            $preset_key = sanitize_key(wp_unslash((string) $_POST['kovapoint_apply_homepage_preset']));
            $presets    = self::get_presets();
            if (isset($presets[$preset_key]['data'])) {
                $base   = self::get_defaults();
                $merged = array_replace_recursive($base, $presets[$preset_key]['data']);
                update_option(self::OPTION_KEY, $merged);
                set_transient('kovapoint_homepage_cms_notice', array(
                    'type'    => 'success',
                    /* translators: %s: preset label */
                    'message' => sprintf(__('Applied "%s" homepage preset.', 'kovapoint-vtu'), $presets[$preset_key]['label']),
                ), 30);
            }
            wp_safe_redirect(admin_url('admin.php?page=kovapoint-homepage-cms'));
            exit;
        }

        if (isset($_POST['kovapoint_reset_homepage_cms']) && check_admin_referer('kovapoint_homepage_cms_verify')) {
            delete_option(self::OPTION_KEY);
            set_transient('kovapoint_homepage_cms_notice', array(
                'type'    => 'success',
                'message' => __('Homepage CMS reset to default sections and copy.', 'kovapoint-vtu'),
            ), 30);
            wp_safe_redirect(admin_url('admin.php?page=kovapoint-homepage-cms'));
            exit;
        }

        if (! isset($_POST['kovapoint_save_homepage_cms']) || ! check_admin_referer('kovapoint_homepage_cms_verify')) {
            return;
        }

        $raw_why = isset($_POST['why_items']) && is_array($_POST['why_items']) ? map_deep(wp_unslash($_POST['why_items']), 'sanitize_textarea_field') : array();
        $raw_testimonials = isset($_POST['testimonials_items']) && is_array($_POST['testimonials_items']) ? map_deep(wp_unslash($_POST['testimonials_items']), 'sanitize_textarea_field') : array();
        $raw_faqs = isset($_POST['faqs_items']) && is_array($_POST['faqs_items']) ? map_deep(wp_unslash($_POST['faqs_items']), 'sanitize_textarea_field') : array();

        $payload = array(
            'hero_badge'         => sanitize_text_field(wp_unslash($_POST['hero_badge'] ?? '')),
            'hero_title'         => sanitize_text_field(wp_unslash($_POST['hero_title'] ?? '')),
            'hero_subtitle'      => sanitize_textarea_field(wp_unslash($_POST['hero_subtitle'] ?? '')),
            'hero_cta_primary'   => sanitize_text_field(wp_unslash($_POST['hero_cta_primary'] ?? '')),
            'hero_cta_secondary' => sanitize_text_field(wp_unslash($_POST['hero_cta_secondary'] ?? '')),

            'about' => array(
                'enabled'      => ! empty($_POST['about_enabled']),
                'badge'        => sanitize_text_field(wp_unslash($_POST['about_badge'] ?? '')),
                'title'        => sanitize_text_field(wp_unslash($_POST['about_title'] ?? '')),
                'description'  => sanitize_textarea_field(wp_unslash($_POST['about_description'] ?? '')),
                'stat_1_value' => sanitize_text_field(wp_unslash($_POST['stat_1_value'] ?? '')),
                'stat_1_label' => sanitize_text_field(wp_unslash($_POST['stat_1_label'] ?? '')),
                'stat_2_value' => sanitize_text_field(wp_unslash($_POST['stat_2_value'] ?? '')),
                'stat_2_label' => sanitize_text_field(wp_unslash($_POST['stat_2_label'] ?? '')),
                'stat_3_value' => sanitize_text_field(wp_unslash($_POST['stat_3_value'] ?? '')),
                'stat_3_label' => sanitize_text_field(wp_unslash($_POST['stat_3_label'] ?? '')),
            ),

            'mission_vision' => array(
                'enabled'       => ! empty($_POST['mission_vision_enabled']),
                'mission_title' => sanitize_text_field(wp_unslash($_POST['mission_title'] ?? '')),
                'mission_text'  => sanitize_textarea_field(wp_unslash($_POST['mission_text'] ?? '')),
                'vision_title'  => sanitize_text_field(wp_unslash($_POST['vision_title'] ?? '')),
                'vision_text'   => sanitize_textarea_field(wp_unslash($_POST['vision_text'] ?? '')),
            ),

            'why_choose_us' => array(
                'enabled'  => ! empty($_POST['why_enabled']),
                'badge'    => sanitize_text_field(wp_unslash($_POST['why_badge'] ?? '')),
                'title'    => sanitize_text_field(wp_unslash($_POST['why_title'] ?? '')),
                'subtitle' => sanitize_text_field(wp_unslash($_POST['why_subtitle'] ?? '')),
                'items'    => self::sanitize_repeater_rows($raw_why, array('title', 'description'), array('title', 'description'), 8),
            ),

            'testimonials' => array(
                'enabled'  => ! empty($_POST['testimonials_enabled']),
                'badge'    => sanitize_text_field(wp_unslash($_POST['testimonials_badge'] ?? '')),
                'title'    => sanitize_text_field(wp_unslash($_POST['testimonials_title'] ?? '')),
                'subtitle' => sanitize_text_field(wp_unslash($_POST['testimonials_subtitle'] ?? '')),
                'items'    => self::sanitize_repeater_rows($raw_testimonials, array('name', 'role', 'quote'), array('name', 'quote'), 8),
            ),

            'faqs' => array(
                'enabled'  => ! empty($_POST['faqs_enabled']),
                'badge'    => sanitize_text_field(wp_unslash($_POST['faqs_badge'] ?? '')),
                'title'    => sanitize_text_field(wp_unslash($_POST['faqs_title'] ?? '')),
                'subtitle' => sanitize_text_field(wp_unslash($_POST['faqs_subtitle'] ?? '')),
                'items'    => self::sanitize_repeater_rows($raw_faqs, array('question', 'answer'), array('question', 'answer'), 12),
            ),
        );

        update_option(self::OPTION_KEY, $payload);

        set_transient('kovapoint_homepage_cms_notice', array(
            'type'    => 'success',
            'message' => __('Homepage CMS sections updated successfully.', 'kovapoint-vtu'),
        ), 30);

        wp_safe_redirect(admin_url('admin.php?page=kovapoint-homepage-cms'));
        exit;
    }

    /**
     * Render wp-admin -> KovaPoint VTU -> Homepage CMS screen.
     */
    public static function render_admin_screen() {
        if (! current_user_can('manage_options')) {
            return;
        }

        $notice = get_transient('kovapoint_homepage_cms_notice');
        if ($notice) {
            delete_transient('kovapoint_homepage_cms_notice');
        }

        $hp       = self::resolve();
        $home_id  = absint(get_option('kovapoint_home_page_id', 0));
        $home_url = ($home_id && 'publish' === get_post_status($home_id)) ? get_permalink($home_id) : home_url('/');
        ?>
        <div class="wrap" style="max-width: 1020px;">
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin:12px 0 18px;">
                <div>
                    <h1 style="margin:0 0 4px;font-weight:800;display:flex;align-items:center;gap:8px;">
                        <span class="dashicons dashicons-welcome-widgets-menus" style="font-size:26px;width:26px;height:26px;color:#0f7640;"></span>
                        <?php echo esc_html__('Storefront Homepage CMS', 'kovapoint-vtu'); ?>
                    </h1>
                    <p style="margin:0;color:#64748b;font-size:13px;">
                        <?php echo esc_html__('Customize or toggle sections rendered by [kovapoint_home] across your WordPress storefront homepage.', 'kovapoint-vtu'); ?>
                    </p>
                </div>
                <div style="display:flex;gap:8px;">
                    <a href="<?php echo esc_url($home_url); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary">
                        <?php echo esc_html__('Preview Storefront Homepage', 'kovapoint-vtu'); ?> &nearr;
                    </a>
                </div>
            </div>

            <?php if ($notice && ! empty($notice['message'])) : ?>
                <div class="notice notice-<?php echo esc_attr($notice['type'] ?? 'success'); ?> is-dismissible">
                    <p><strong><?php echo esc_html($notice['message']); ?></strong></p>
                </div>
            <?php endif; ?>

            <div style="background:#ffffff;border:1px solid #dcdcde;border-radius:10px;padding:16px 20px;margin-bottom:18px;">
                <div style="font-size:13px;font-weight:700;color:#0f172a;margin-bottom:4px;"><?php echo esc_html__('1-Click Storefront Copy Presets', 'kovapoint-vtu'); ?></div>
                <p style="margin:0 0 12px;font-size:12px;color:#64748b;"><?php echo esc_html__('Quickly populate Hero, About Us & Trust Metrics tailored to your audience, then fine-tune any field below.', 'kovapoint-vtu'); ?></p>
                <form method="post" action="" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;">
                    <?php wp_nonce_field('kovapoint_homepage_cms_verify'); ?>
                    <?php foreach (self::get_presets() as $pkey => $preset) : ?>
                        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;display:flex;flex-direction:column;justify-content:space-between;gap:8px;">
                            <div>
                                <strong style="display:block;font-size:12.5px;color:#0f172a;"><?php echo esc_html($preset['label']); ?></strong>
                                <span style="font-size:11.5px;color:#64748b;line-height:1.4;display:block;margin-top:3px;"><?php echo esc_html($preset['desc']); ?></span>
                            </div>
                            <button type="submit" name="kovapoint_apply_homepage_preset" value="<?php echo esc_attr($pkey); ?>" class="button button-secondary" style="align-self:flex-start;">
                                <?php echo esc_html__('Apply Preset', 'kovapoint-vtu'); ?>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </form>
            </div>

            <form method="post" action="">
                <?php wp_nonce_field('kovapoint_homepage_cms_verify'); ?>

                <!-- 1. Hero Section -->
                <div class="kp-cms-card">
                    <div class="kp-cms-head">
                        <h2><?php echo esc_html__('1. Hero Section Copy & Buttons', 'kovapoint-vtu'); ?></h2>
                        <span style="font-size:12px;color:#64748b;"><?php echo esc_html__('Leave fields empty to auto-generate copy from your live lowest data rate & brand name.', 'kovapoint-vtu'); ?></span>
                    </div>
                    <div class="kp-cms-grid">
                        <div class="kp-cms-field">
                            <label for="kp-hero-badge"><?php echo esc_html__('Eyebrow Badge', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kp-hero-badge" name="hero_badge" value="<?php echo esc_attr($hp['hero_badge']); ?>" placeholder="<?php echo esc_attr__('e.g. Automated VTU & Digital Services', 'kovapoint-vtu'); ?>" />
                        </div>
                        <div class="kp-cms-field">
                            <label for="kp-hero-title"><?php echo esc_html__('Main Headline', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kp-hero-title" name="hero_title" value="<?php echo esc_attr($hp['hero_title']); ?>" placeholder="<?php echo esc_attr__('Leave blank for auto rate-based headline', 'kovapoint-vtu'); ?>" />
                        </div>
                        <div class="kp-cms-field" style="grid-column: 1 / -1;">
                            <label for="kp-hero-sub"><?php echo esc_html__('Hero Subtitle', 'kovapoint-vtu'); ?></label>
                            <textarea id="kp-hero-sub" name="hero_subtitle" rows="2" placeholder="<?php echo esc_attr__('Automated 24/7 data bundles, discounted airtime, bills & digital services at real owner rates.', 'kovapoint-vtu'); ?>"><?php echo esc_textarea($hp['hero_subtitle']); ?></textarea>
                        </div>
                        <div class="kp-cms-field">
                            <label for="kp-hero-cta1"><?php echo esc_html__('Primary Guest Button Label', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kp-hero-cta1" name="hero_cta_primary" value="<?php echo esc_attr($hp['hero_cta_primary']); ?>" placeholder="<?php echo esc_attr__('Create Free Account →', 'kovapoint-vtu'); ?>" />
                        </div>
                        <div class="kp-cms-field">
                            <label for="kp-hero-cta2"><?php echo esc_html__('Secondary Button Label', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kp-hero-cta2" name="hero_cta_secondary" value="<?php echo esc_attr($hp['hero_cta_secondary']); ?>" placeholder="<?php echo esc_attr__('View Live Prices', 'kovapoint-vtu'); ?>" />
                        </div>
                    </div>
                </div>

                <!-- 2. About Us & 3 Trust Stats -->
                <div class="kp-cms-card">
                    <div class="kp-cms-head">
                        <h2><?php echo esc_html__('2. About Us & Trust Metrics', 'kovapoint-vtu'); ?></h2>
                        <label style="font-size:13px;font-weight:600;">
                            <input type="checkbox" name="about_enabled" value="1" <?php checked(! empty($hp['about']['enabled'])); ?> />
                            <?php echo esc_html__('Show About Us Section', 'kovapoint-vtu'); ?>
                        </label>
                    </div>
                    <div class="kp-cms-grid">
                        <div class="kp-cms-field">
                            <label><?php echo esc_html__('Section Badge', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="about_badge" value="<?php echo esc_attr($hp['about']['badge']); ?>" />
                        </div>
                        <div class="kp-cms-field">
                            <label><?php echo esc_html__('Section Title', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="about_title" value="<?php echo esc_attr($hp['about']['title']); ?>" />
                        </div>
                        <div class="kp-cms-field" style="grid-column: 1 / -1;">
                            <label><?php echo esc_html__('Description', 'kovapoint-vtu'); ?></label>
                            <textarea name="about_description" rows="3"><?php echo esc_textarea($hp['about']['description']); ?></textarea>
                        </div>
                    </div>
                    <div class="kp-cms-grid-3" style="margin-top:12px;">
                        <?php foreach (array(1, 2, 3) as $s) : ?>
                            <div class="kp-cms-row-box" style="margin-bottom:0;">
                                <div class="kp-cms-field" style="margin-bottom:8px;">
                                    <label><?php
                                    /* translators: %d: stat number */
                                    printf(esc_html__('Stat %d Value', 'kovapoint-vtu'), (int) $s); ?></label>
                                    <input type="text" name="stat_<?php echo (int) $s; ?>_value" value="<?php echo esc_attr($hp['about']["stat_{$s}_value"]); ?>" />
                                </div>
                                <div class="kp-cms-field">
                                    <label><?php
                                    /* translators: %d: stat number */
                                    printf(esc_html__('Stat %d Label', 'kovapoint-vtu'), (int) $s); ?></label>
                                    <input type="text" name="stat_<?php echo (int) $s; ?>_label" value="<?php echo esc_attr($hp['about']["stat_{$s}_label"]); ?>" />
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- 3. Mission & Vision -->
                <div class="kp-cms-card">
                    <div class="kp-cms-head">
                        <h2><?php echo esc_html__('3. Mission & Vision', 'kovapoint-vtu'); ?></h2>
                        <label style="font-size:13px;font-weight:600;">
                            <input type="checkbox" name="mission_vision_enabled" value="1" <?php checked(! empty($hp['mission_vision']['enabled'])); ?> />
                            <?php echo esc_html__('Show Mission & Vision', 'kovapoint-vtu'); ?>
                        </label>
                    </div>
                    <div class="kp-cms-grid">
                        <div class="kp-cms-row-box" style="margin-bottom:0;">
                            <div class="kp-cms-field" style="margin-bottom:8px;">
                                <label><?php echo esc_html__('Mission Title', 'kovapoint-vtu'); ?></label>
                                <input type="text" name="mission_title" value="<?php echo esc_attr($hp['mission_vision']['mission_title']); ?>" />
                            </div>
                            <div class="kp-cms-field">
                                <label><?php echo esc_html__('Mission Statement', 'kovapoint-vtu'); ?></label>
                                <textarea name="mission_text" rows="3"><?php echo esc_textarea($hp['mission_vision']['mission_text']); ?></textarea>
                            </div>
                        </div>
                        <div class="kp-cms-row-box" style="margin-bottom:0;">
                            <div class="kp-cms-field" style="margin-bottom:8px;">
                                <label><?php echo esc_html__('Vision Title', 'kovapoint-vtu'); ?></label>
                                <input type="text" name="vision_title" value="<?php echo esc_attr($hp['mission_vision']['vision_title']); ?>" />
                            </div>
                            <div class="kp-cms-field">
                                <label><?php echo esc_html__('Vision Statement', 'kovapoint-vtu'); ?></label>
                                <textarea name="vision_text" rows="3"><?php echo esc_textarea($hp['mission_vision']['vision_text']); ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4. Why Choose Us -->
                <div class="kp-cms-card">
                    <div class="kp-cms-head">
                        <h2><?php echo esc_html__('4. Why Choose Us Pillars', 'kovapoint-vtu'); ?></h2>
                        <label style="font-size:13px;font-weight:600;">
                            <input type="checkbox" name="why_enabled" value="1" <?php checked(! empty($hp['why_choose_us']['enabled'])); ?> />
                            <?php echo esc_html__('Show Why Choose Us', 'kovapoint-vtu'); ?>
                        </label>
                    </div>
                    <div class="kp-cms-grid" style="margin-bottom:14px;">
                        <div class="kp-cms-field">
                            <label><?php echo esc_html__('Section Badge', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="why_badge" value="<?php echo esc_attr($hp['why_choose_us']['badge']); ?>" />
                        </div>
                        <div class="kp-cms-field">
                            <label><?php echo esc_html__('Section Title', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="why_title" value="<?php echo esc_attr($hp['why_choose_us']['title']); ?>" />
                        </div>
                        <div class="kp-cms-field" style="grid-column: 1 / -1;">
                            <label><?php echo esc_html__('Section Subtitle', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="why_subtitle" value="<?php echo esc_attr($hp['why_choose_us']['subtitle']); ?>" />
                        </div>
                    </div>
                    <div id="kp-why-rows">
                        <?php foreach ($hp['why_choose_us']['items'] as $idx => $item) : ?>
                            <div class="kp-cms-row-box kp-repeater-row">
                                <div class="kp-cms-row-top">
                                    <span><?php
                                    /* translators: %d: pillar index */
                                    printf(esc_html__('Pillar #%d', 'kovapoint-vtu'), (int) ($idx + 1)); ?></span>
                                    <button type="button" class="button-link kp-remove-row" style="color:#b91c1c;text-decoration:none;"><?php echo esc_html__('Remove', 'kovapoint-vtu'); ?></button>
                                </div>
                                <div class="kp-cms-grid">
                                    <div class="kp-cms-field">
                                        <label><?php echo esc_html__('Title', 'kovapoint-vtu'); ?></label>
                                        <input type="text" name="why_items[<?php echo (int) $idx; ?>][title]" value="<?php echo esc_attr($item['title'] ?? ''); ?>" />
                                    </div>
                                    <div class="kp-cms-field">
                                        <label><?php echo esc_html__('Description', 'kovapoint-vtu'); ?></label>
                                        <input type="text" name="why_items[<?php echo (int) $idx; ?>][description]" value="<?php echo esc_attr($item['description'] ?? ''); ?>" />
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="button kp-add-row" data-target="kp-why-rows" data-template="tpl-why" data-max="8">+ <?php echo esc_html__('Add Pillar', 'kovapoint-vtu'); ?></button>
                </div>

                <!-- 5. Testimonials -->
                <div class="kp-cms-card">
                    <div class="kp-cms-head">
                        <h2><?php echo esc_html__('5. Customer Testimonials', 'kovapoint-vtu'); ?></h2>
                        <label style="font-size:13px;font-weight:600;">
                            <input type="checkbox" name="testimonials_enabled" value="1" <?php checked(! empty($hp['testimonials']['enabled'])); ?> />
                            <?php echo esc_html__('Show Testimonials', 'kovapoint-vtu'); ?>
                        </label>
                    </div>
                    <div class="kp-cms-grid" style="margin-bottom:14px;">
                        <div class="kp-cms-field">
                            <label><?php echo esc_html__('Section Badge', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="testimonials_badge" value="<?php echo esc_attr($hp['testimonials']['badge']); ?>" />
                        </div>
                        <div class="kp-cms-field">
                            <label><?php echo esc_html__('Section Title', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="testimonials_title" value="<?php echo esc_attr($hp['testimonials']['title']); ?>" />
                        </div>
                        <div class="kp-cms-field" style="grid-column: 1 / -1;">
                            <label><?php echo esc_html__('Section Subtitle', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="testimonials_subtitle" value="<?php echo esc_attr($hp['testimonials']['subtitle']); ?>" />
                        </div>
                    </div>
                    <div id="kp-testimonial-rows">
                        <?php foreach ($hp['testimonials']['items'] as $idx => $rev) : ?>
                            <div class="kp-cms-row-box kp-repeater-row">
                                <div class="kp-cms-row-top">
                                    <span><?php
                                    /* translators: %d: testimonial index */
                                    printf(esc_html__('Review #%d', 'kovapoint-vtu'), (int) ($idx + 1)); ?></span>
                                    <button type="button" class="button-link kp-remove-row" style="color:#b91c1c;text-decoration:none;"><?php echo esc_html__('Remove', 'kovapoint-vtu'); ?></button>
                                </div>
                                <div class="kp-cms-grid">
                                    <div class="kp-cms-field">
                                        <label><?php echo esc_html__('Customer Name', 'kovapoint-vtu'); ?></label>
                                        <input type="text" name="testimonials_items[<?php echo (int) $idx; ?>][name]" value="<?php echo esc_attr($rev['name'] ?? ''); ?>" />
                                    </div>
                                    <div class="kp-cms-field">
                                        <label><?php echo esc_html__('Role / Label', 'kovapoint-vtu'); ?></label>
                                        <input type="text" name="testimonials_items[<?php echo (int) $idx; ?>][role]" value="<?php echo esc_attr($rev['role'] ?? ''); ?>" />
                                    </div>
                                    <div class="kp-cms-field" style="grid-column: 1 / -1;">
                                        <label><?php echo esc_html__('Quote', 'kovapoint-vtu'); ?></label>
                                        <textarea name="testimonials_items[<?php echo (int) $idx; ?>][quote]" rows="2"><?php echo esc_textarea($rev['quote'] ?? ''); ?></textarea>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="button kp-add-row" data-target="kp-testimonial-rows" data-template="tpl-testimonial" data-max="8">+ <?php echo esc_html__('Add Testimonial', 'kovapoint-vtu'); ?></button>
                </div>

                <!-- 6. FAQs -->
                <div class="kp-cms-card">
                    <div class="kp-cms-head">
                        <h2><?php echo esc_html__('6. Frequently Asked Questions (FAQs)', 'kovapoint-vtu'); ?></h2>
                        <label style="font-size:13px;font-weight:600;">
                            <input type="checkbox" name="faqs_enabled" value="1" <?php checked(! empty($hp['faqs']['enabled'])); ?> />
                            <?php echo esc_html__('Show FAQs Section', 'kovapoint-vtu'); ?>
                        </label>
                    </div>
                    <div class="kp-cms-grid" style="margin-bottom:14px;">
                        <div class="kp-cms-field">
                            <label><?php echo esc_html__('Section Badge', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="faqs_badge" value="<?php echo esc_attr($hp['faqs']['badge']); ?>" />
                        </div>
                        <div class="kp-cms-field">
                            <label><?php echo esc_html__('Section Title', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="faqs_title" value="<?php echo esc_attr($hp['faqs']['title']); ?>" />
                        </div>
                        <div class="kp-cms-field" style="grid-column: 1 / -1;">
                            <label><?php echo esc_html__('Section Subtitle', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="faqs_subtitle" value="<?php echo esc_attr($hp['faqs']['subtitle']); ?>" />
                        </div>
                    </div>
                    <div id="kp-faq-rows">
                        <?php foreach ($hp['faqs']['items'] as $idx => $faq) : ?>
                            <div class="kp-cms-row-box kp-repeater-row">
                                <div class="kp-cms-row-top">
                                    <span><?php
                                    /* translators: %d: FAQ index */
                                    printf(esc_html__('FAQ #%d', 'kovapoint-vtu'), (int) ($idx + 1)); ?></span>
                                    <button type="button" class="button-link kp-remove-row" style="color:#b91c1c;text-decoration:none;"><?php echo esc_html__('Remove', 'kovapoint-vtu'); ?></button>
                                </div>
                                <div class="kp-cms-field" style="margin-bottom:8px;">
                                    <label><?php echo esc_html__('Question', 'kovapoint-vtu'); ?></label>
                                    <input type="text" name="faqs_items[<?php echo (int) $idx; ?>][question]" value="<?php echo esc_attr($faq['question'] ?? ''); ?>" />
                                </div>
                                <div class="kp-cms-field">
                                    <label><?php echo esc_html__('Answer', 'kovapoint-vtu'); ?></label>
                                    <textarea name="faqs_items[<?php echo (int) $idx; ?>][answer]" rows="2"><?php echo esc_textarea($faq['answer'] ?? ''); ?></textarea>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="button kp-add-row" data-target="kp-faq-rows" data-template="tpl-faq" data-max="12">+ <?php echo esc_html__('Add FAQ Item', 'kovapoint-vtu'); ?></button>
                </div>

                <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:16px;">
                    <button type="submit" name="kovapoint_reset_homepage_cms" value="1" class="button button-link-delete" data-kovapoint-confirm="<?php echo esc_attr__('Reset all Homepage CMS content back to white-labeled defaults?', 'kovapoint-vtu'); ?>">
                        <?php echo esc_html__('Reset to Defaults', 'kovapoint-vtu'); ?>
                    </button>
                    <button type="submit" name="kovapoint_save_homepage_cms" value="1" class="button button-primary button-large" style="background:#0f7640;border-color:#0f7640;">
                        <?php echo esc_html__('Save Homepage CMS Settings', 'kovapoint-vtu'); ?>
                    </button>
                </div>
            </form>

            <template id="tpl-why">
                <div class="kp-cms-row-box kp-repeater-row">
                    <div class="kp-cms-row-top">
                        <span><?php echo esc_html__('New Pillar', 'kovapoint-vtu'); ?></span>
                        <button type="button" class="button-link kp-remove-row" style="color:#b91c1c;text-decoration:none;"><?php echo esc_html__('Remove', 'kovapoint-vtu'); ?></button>
                    </div>
                    <div class="kp-cms-grid">
                        <div class="kp-cms-field">
                            <label><?php echo esc_html__('Title', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="why_items[__IDX__][title]" value="" />
                        </div>
                        <div class="kp-cms-field">
                            <label><?php echo esc_html__('Description', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="why_items[__IDX__][description]" value="" />
                        </div>
                    </div>
                </div>
            </template>

            <template id="tpl-testimonial">
                <div class="kp-cms-row-box kp-repeater-row">
                    <div class="kp-cms-row-top">
                        <span><?php echo esc_html__('New Review', 'kovapoint-vtu'); ?></span>
                        <button type="button" class="button-link kp-remove-row" style="color:#b91c1c;text-decoration:none;"><?php echo esc_html__('Remove', 'kovapoint-vtu'); ?></button>
                    </div>
                    <div class="kp-cms-grid">
                        <div class="kp-cms-field">
                            <label><?php echo esc_html__('Customer Name', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="testimonials_items[__IDX__][name]" value="" />
                        </div>
                        <div class="kp-cms-field">
                            <label><?php echo esc_html__('Role / Label', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="testimonials_items[__IDX__][role]" value="" />
                        </div>
                        <div class="kp-cms-field" style="grid-column: 1 / -1;">
                            <label><?php echo esc_html__('Quote', 'kovapoint-vtu'); ?></label>
                            <textarea name="testimonials_items[__IDX__][quote]" rows="2"></textarea>
                        </div>
                    </div>
                </div>
            </template>

            <template id="tpl-faq">
                <div class="kp-cms-row-box kp-repeater-row">
                    <div class="kp-cms-row-top">
                        <span><?php echo esc_html__('New FAQ', 'kovapoint-vtu'); ?></span>
                        <button type="button" class="button-link kp-remove-row" style="color:#b91c1c;text-decoration:none;"><?php echo esc_html__('Remove', 'kovapoint-vtu'); ?></button>
                    </div>
                    <div class="kp-cms-field" style="margin-bottom:8px;">
                        <label><?php echo esc_html__('Question', 'kovapoint-vtu'); ?></label>
                        <input type="text" name="faqs_items[__IDX__][question]" value="" />
                    </div>
                    <div class="kp-cms-field">
                        <label><?php echo esc_html__('Answer', 'kovapoint-vtu'); ?></label>
                        <textarea name="faqs_items[__IDX__][answer]" rows="2"></textarea>
                    </div>
                </div>
            </template>
        </div>
        <?php
    }
}
