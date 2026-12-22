<?php
if (! defined('WPINC')) {
    die;
}
/**
 * KovaPoint Admin Settings Screen
 * @package Kovapoint_VTU
 */

/**
 * Admin Settings View with Interactive Handshake Test & Reseller Markup Engine
 */
function kovapoint_vtu_admin_settings() {
    $test_result       = null;
    $sync_result       = null;
    $wh_action_notice  = null;

    if (current_user_can('manage_options') && ! empty($_POST['kovapoint_wh_action']) && check_admin_referer('kovapoint_webhook_recovery_verify', '_kovapoint_wh_nonce')) {
        $wh_action = sanitize_key(wp_unslash($_POST['kovapoint_wh_action']));
        if ('replay_webhook' === $wh_action) {
            $log_id     = absint($_POST['webhook_log_id'] ?? 0);
            $email      = sanitize_email(wp_unslash($_POST['assign_user_email'] ?? ''));
            $manual_uid = 0;
            if ('' !== $email) {
                $matched_user = get_user_by('email', $email);
                if (! $matched_user) {
                    /* translators: %s: submitted customer email address */
                    $wh_action_notice = array('type' => 'error', 'message' => sprintf(__('No WordPress user found with email %s.', 'kovapoint-vtu'), $email));
                } else {
                    $manual_uid = (int) $matched_user->ID;
                }
            }
            if (! $wh_action_notice && class_exists('Kovapoint_Gateways')) {
                $r = Kovapoint_Gateways::process_webhook_log($log_id, $manual_uid, get_current_user_id());
                $wh_action_notice = array(
                    'type'    => (! empty($r['credited']) || 'duplicate_acknowledged' === ($r['status'] ?? '')) ? 'success' : 'error',
                    'message' => $r['message'],
                );
            }
        } elseif ('reconcile_checkout' === $wh_action && class_exists('Kovapoint_Gateways')) {
            $gw   = sanitize_key(wp_unslash($_POST['reconcile_gateway'] ?? ''));
            $ref  = sanitize_text_field(wp_unslash($_POST['reconcile_reference'] ?? ''));
            $mail = sanitize_email(wp_unslash($_POST['reconcile_email'] ?? ''));
            $r    = Kovapoint_Gateways::reconcile_checkout_admin($gw, $ref, $mail);
            $wh_action_notice = array(
                'type'    => ! empty($r['success']) ? 'success' : 'error',
                'message' => $r['message'],
            );
        }
    }

    if ((isset($_POST['kovapoint_save_settings']) || isset($_POST['kovapoint_test_connection']) || isset($_POST['kovapoint_sync_webhook_domain'])) && check_admin_referer('kovapoint_settings_verify')) {
        $submitted_tab = sanitize_key($_POST['kovapoint_settings_tab'] ?? ($_GET['tab'] ?? 'general'));

        if ('general' === $submitted_tab) {
            $biz_name    = sanitize_text_field(wp_unslash($_POST['kovapoint_business_name'] ?? ''));
            $license_key = sanitize_text_field(wp_unslash($_POST['kovapoint_license_key'] ?? ''));
            $api_key     = sanitize_text_field(wp_unslash($_POST['kovapoint_api_key'] ?? ''));
            $api_url     = sanitize_text_field(wp_unslash($_POST['kovapoint_api_url'] ?? ''));

            if (empty($biz_name)) {
                $biz_name = get_bloginfo('name');
            }
            if (empty($api_url)) {
                $api_url = KOVAPOINT_DEFAULT_API_URL;
            }
            $api_url = kovapoint_normalize_api_url($api_url);

            update_option('kovapoint_business_name', $biz_name);
            update_option('kovapoint_support_phone', sanitize_text_field(wp_unslash($_POST['kovapoint_support_phone'] ?? '')));
            update_option('kovapoint_support_email', sanitize_email(wp_unslash($_POST['kovapoint_support_email'] ?? '')));
            update_option('kovapoint_storefront_tagline', sanitize_text_field(wp_unslash($_POST['kovapoint_storefront_tagline'] ?? '')));
            $brand_primary = sanitize_hex_color(wp_unslash($_POST['kovapoint_primary_color'] ?? '')) ?: '#0f7640';
            $brand_accent  = sanitize_hex_color(wp_unslash($_POST['kovapoint_accent_color'] ?? '')) ?: '#10b981';
            update_option('kovapoint_primary_color', $brand_primary);
            update_option('kovapoint_accent_color', $brand_accent);
            set_theme_mod('kps_primary_color', $brand_primary);
            set_theme_mod('kps_accent_color', $brand_accent);
            update_option('kovapoint_license_key', trim($license_key));
            update_option('kovapoint_api_key', trim($api_key));
            update_option('kovapoint_api_url', esc_url_raw(rtrim($api_url, '/')));
            $auth_mode = sanitize_key($_POST['kovapoint_auth_mode'] ?? 'branded');
            update_option('kovapoint_auth_mode', in_array($auth_mode, array('branded', 'legacy'), true) ? $auth_mode : 'branded');
            update_option('kovapoint_own_portal_enabled', ! empty($_POST['kovapoint_own_portal_enabled']) ? '1' : '0');

            if (! empty($_POST['kovapoint_test_connection'])) {
                if (! empty($license_key) && class_exists('Kovapoint_License')) {
                    $lic_act = Kovapoint_License::activate_license($license_key);
                    if (empty($lic_act['success'])) {
                        $test_result = $lic_act;
                    } else {
                        $client      = new Kovapoint_API_Client($api_url, get_option('kovapoint_api_key', $api_key));
                        $test_result = $client->test_connection();
                    }
                } else {
                    $client      = new Kovapoint_API_Client($api_url, $api_key);
                    $test_result = $client->test_connection();
                }
            }
        } elseif ('pricing' === $submitted_tab) {
            // Reseller Markup Settings
            $markup_type  = sanitize_text_field(wp_unslash($_POST['kovapoint_markup_type'] ?? 'fixed'));
            $markup_val   = floatval($_POST['kovapoint_markup_value'] ?? 30);
            $airtime_disc = floatval($_POST['kovapoint_airtime_discount'] ?? 1.5);

            update_option('kovapoint_markup_type', in_array($markup_type, array('fixed', 'percent'), true) ? $markup_type : 'fixed');
            update_option('kovapoint_markup_value', max(0, $markup_val));
            update_option('kovapoint_airtime_discount', max(0, $airtime_disc));
        } elseif ('gateways' === $submitted_tab) {
            // White-label webhook domain slug (locked once; updated only on explicit save/sync)
            if (! empty($_POST['kovapoint_sync_webhook_domain'])) {
                update_option('kovapoint_webhook_namespace', Kovapoint_Gateways::derive_domain_slug(), false);
            } elseif (isset($_POST['kovapoint_webhook_namespace'])) {
                $wh_slug = sanitize_title(wp_unslash($_POST['kovapoint_webhook_namespace']));
                if (! empty($wh_slug) && 'kovapoint' !== $wh_slug) {
                    update_option('kovapoint_webhook_namespace', $wh_slug, false);
                }
            }

            // Direct Customer Wallet Funding Gateways (Paystack, Flutterwave, Monnify, PayVessel)
            $raw_gws  = isset($_POST['kovapoint_gw']) && is_array($_POST['kovapoint_gw']) ? map_deep(wp_unslash($_POST['kovapoint_gw']), 'sanitize_text_field') : array();
            $clean_gw = array();
            foreach (Kovapoint_Gateways::SUPPORTED as $gw) {
                $in = isset($raw_gws[$gw]) && is_array($raw_gws[$gw]) ? $raw_gws[$gw] : array();
                $clean_gw[$gw] = array(
                    'enabled'              => ! empty($in['enabled']),
                    'mode'                 => in_array($in['mode'] ?? 'test', array('test', 'live'), true) ? $in['mode'] : 'test',
                    'public_key'           => sanitize_text_field($in['public_key'] ?? ''),
                    'secret_key'           => sanitize_text_field($in['secret_key'] ?? ''),
                    'api_key'              => sanitize_text_field($in['api_key'] ?? ''),
                    'contract_code'        => sanitize_text_field($in['contract_code'] ?? ''),
                    'secret_hash'          => sanitize_text_field($in['secret_hash'] ?? ''),
                    'enforce_ip_allowlist' => ! empty($in['enforce_ip_allowlist']),
                    'allowed_ips'          => sanitize_text_field($in['allowed_ips'] ?? '3.255.23.38,162.246.254.36'),
                );
            }
            update_option('kovapoint_payment_gateways', $clean_gw);
        } elseif ('banks' === $submitted_tab) {
            update_option('kovapoint_manual_bank_enabled', ! empty($_POST['kovapoint_manual_bank_enabled']) ? 'yes' : 'no');

            // Multiple Manual Bank Transfer Accounts
            $raw_banks   = isset($_POST['kovapoint_manual_banks']) && is_array($_POST['kovapoint_manual_banks']) ? map_deep(wp_unslash($_POST['kovapoint_manual_banks']), 'sanitize_text_field') : array();
            $clean_banks = array();
            foreach ($raw_banks as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $bname = sanitize_text_field($row['bank_name'] ?? '');
                $bacct = sanitize_text_field($row['account_number'] ?? '');
                $bhold = sanitize_text_field($row['account_name'] ?? '');
                if (! empty($bname) && ! empty($bacct)) {
                    $clean_banks[] = array(
                        'bank_name'      => $bname,
                        'account_number' => $bacct,
                        'account_name'   => $bhold,
                    );
                }
            }
            update_option('kovapoint_manual_bank_accounts', $clean_banks);
        } elseif ('advanced' === $submitted_tab) {
            // Dedicated Virtual Account provider & Auto Wallet transaction fee
            if (isset($_POST['kovapoint_dva_provider'])) {
                $dva_provider = sanitize_key($_POST['kovapoint_dva_provider']);
                update_option('kovapoint_dva_provider', in_array($dva_provider, array('none', 'monnify', 'paystack', 'payvessel'), true) ? $dva_provider : 'none');
            }
            $dva_fee_type = sanitize_key($_POST['kovapoint_dva_fee_type'] ?? 'none');
            $dva_fee_val  = max(0.0, floatval($_POST['kovapoint_dva_fee_value'] ?? 0));
            update_option('kovapoint_dva_fee_type', in_array($dva_fee_type, array('none', 'fixed', 'percent'), true) ? $dva_fee_type : 'none');
            update_option('kovapoint_dva_fee_value', $dva_fee_val);
            update_option('kovapoint_dva_apply_vat', ! empty($_POST['kovapoint_dva_apply_vat']) ? 'yes' : 'no');

            // Nigeria 7.5% VAT & Online Gateway Deposit Fee Policy
            $gw_fee_mode = sanitize_key($_POST['kovapoint_gateway_fee_mode'] ?? 'customer_pays');
            update_option('kovapoint_gateway_fee_mode', in_array($gw_fee_mode, array('customer_pays', 'absorb'), true) ? $gw_fee_mode : 'customer_pays');
            update_option('kovapoint_vat_enabled', ! empty($_POST['kovapoint_vat_enabled']) ? 'yes' : 'no');
            $vat_mode = sanitize_key($_POST['kovapoint_vat_pricing_mode'] ?? 'exclusive');
            update_option('kovapoint_vat_pricing_mode', in_array($vat_mode, array('exclusive', 'inclusive'), true) ? $vat_mode : 'exclusive');

            // Optional WooCommerce Store Wallet Checkout toggle
            update_option('kovapoint_wc_wallet_checkout_enabled', ! empty($_POST['kovapoint_wc_wallet_checkout_enabled']) ? 'yes' : 'no');

            // Transactional emails & low float threshold
            update_option('kovapoint_email_notifications_enabled', ! empty($_POST['kovapoint_email_notifications_enabled']) ? 'yes' : 'no');
            update_option('kovapoint_low_float_threshold', max(0.0, floatval($_POST['kovapoint_low_float_threshold'] ?? 5000)));

            // Optional clean uninstall preference (unchecked / 'no' by default)
            update_option('kovapoint_delete_data_on_uninstall', ! empty($_POST['kovapoint_delete_data_on_uninstall']) ? 'yes' : 'no');
            do_action('kovapoint_save_advanced_pro_settings');
        }

        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Settings saved successfully.', 'kovapoint-vtu') . '</p></div>';
    }

    // Handle Manual Catalog Sync
    if (isset($_POST['kovapoint_sync_catalog']) && check_admin_referer('kovapoint_settings_verify')) {
        $sync_result = Kovapoint_Vending::refresh_catalog_cache();
    }

    $biz_name        = kovapoint_business_name();
    $support_phone   = (string) get_option('kovapoint_support_phone', get_theme_mod('kps_support_phone', ''));
    $support_email   = (string) get_option('kovapoint_support_email', get_theme_mod('kps_support_email', get_option('admin_email', '')));
    $sf_tagline      = (string) get_option('kovapoint_storefront_tagline', get_theme_mod('kps_tagline', ''));
    $brand_colors    = function_exists('kovapoint_get_brand_colors') ? kovapoint_get_brand_colors() : array('primary' => '#0f7640', 'accent' => '#10b981');
    $primary_color   = $brand_colors['primary'];
    $accent_color    = $brand_colors['accent'];
    $auth_mode       = get_option('kovapoint_auth_mode', 'branded');
    $own_portal_on   = kovapoint_own_portal_enabled();
    $owner_ref_code  = (string) get_option('kovapoint_owner_referral_code', '');
    $current_license = get_option('kovapoint_license_key', '');
    $current_key     = get_option('kovapoint_api_key', '');
    $current_url     = get_option('kovapoint_api_url', KOVAPOINT_DEFAULT_API_URL);
    $markup_type     = get_option('kovapoint_markup_type', 'fixed');
    $markup_val      = get_option('kovapoint_markup_value', 30);
    $airtime_disc    = get_option('kovapoint_airtime_discount', 1.5);
    $manual_banks       = kovapoint_manual_bank_accounts();
    $manual_bank_on     = kovapoint_manual_bank_enabled();
    $dva_provider       = get_option('kovapoint_dva_provider', 'none');
    $dva_fee_cfg        = class_exists('Kovapoint_Gateways') ? Kovapoint_Gateways::get_dva_fee_config() : array('type' => 'none', 'value' => 0.0);
    $dva_allowed        = kovapoint_tier_allows('dva');
    $wc_checkout_on      = get_option('kovapoint_wc_wallet_checkout_enabled', 'yes');
    $emails_enabled      = get_option('kovapoint_email_notifications_enabled', 'yes');
    $low_float_thresh    = floatval(get_option('kovapoint_low_float_threshold', 5000));
    $delete_on_uninstall = get_option('kovapoint_delete_data_on_uninstall', 'no');
    $ps_cfg          = Kovapoint_Gateways::get_gateway_config('paystack');
    $flw_cfg         = Kovapoint_Gateways::get_gateway_config('flutterwave');
    $mnf_cfg         = Kovapoint_Gateways::get_gateway_config('monnify');
    $pv_cfg          = Kovapoint_Gateways::get_gateway_config('payvessel');
    ?>
    <?php
    $active_tab = sanitize_key($_GET['tab'] ?? 'general');
    $tabs = array(
        'general'       => __('General & API', 'kovapoint-vtu'),
        'pricing'       => __('Pricing & Markup', 'kovapoint-vtu'),
        'gateways'      => __('Payment Gateways', 'kovapoint-vtu'),
        'banks'         => __('Bank Accounts', 'kovapoint-vtu'),
        'advanced'      => __('Advanced', 'kovapoint-vtu'),
        'addons'        => __('Add-ons', 'kovapoint-vtu'),
        'setup'         => __('Setup Wizard', 'kovapoint-vtu'),
        'shortcodes'    => __('Shortcodes', 'kovapoint-vtu'),
        'knowledgebase' => __('Knowledgebase', 'kovapoint-vtu'),
    );
    if (! array_key_exists($active_tab, $tabs)) {
        $active_tab = 'general';
    }
    ?>
    <div class="wrap" style="max-width: 960px;">
        <h1 style="display: flex; align-items: center; gap: 8px; font-weight: 800;">
            <span class="dashicons dashicons-admin-generic" style="font-size: 28px; width: 28px; height: 28px; color: #0f7640;"></span>
            <?php echo esc_html__('KovaPoint VTU & Gateway Settings', 'kovapoint-vtu'); ?>
        </h1>

        <?php if ($test_result) : ?>
            <?php if ($test_result['success']) : ?>
                <div class="notice notice-success is-dismissible" style="padding: 16px 20px; border-left-color: #10b981; border-radius: 8px; margin-top: 16px;">
                    <h3 style="margin: 0 0 6px; color: #0f7640; font-size: 16px; font-weight: 700;">&#10003; <?php echo esc_html__('Handshake Successful & Connected!', 'kovapoint-vtu'); ?></h3>
                    <p style="margin: 0; color: #334155; font-size: 13px; line-height: 1.6;">
                        <?php echo esc_html__('Authenticated platform account: ', 'kovapoint-vtu'); ?>
                        <strong><?php echo esc_html($test_result['data']['user']['name'] ?? 'Reseller'); ?></strong>
                        (<code><?php echo esc_html($test_result['data']['user']['email'] ?? ''); ?></code>) &bull;
                        <?php echo esc_html__('Float Balance: ', 'kovapoint-vtu'); ?>
                        <strong style="color: #0f7640; font-size: 14px;">₦<?php echo esc_html(number_format((float) ($test_result['data']['wallet']['wallet_balance'] ?? 0), 2)); ?></strong>
                        <?php if (! empty($test_result['data']['plugin_license'])) : ?>
                            &bull; <?php echo esc_html__('Connected SaaS Plan: ', 'kovapoint-vtu'); ?>
                            <span style="background: #0f172a; color: #ffffff; padding: 2px 8px; border-radius: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase;">
                                <?php echo esc_html($test_result['data']['plugin_license']['tier'] ?? 'Free Core'); ?>
                            </span>
                        <?php endif; ?>
                    </p>
                </div>
            <?php else : ?>
                <div class="notice notice-error is-dismissible" style="padding: 16px 20px; border-radius: 8px; margin-top: 16px;">
                    <h3 style="margin: 0 0 6px; color: #b91c1c; font-size: 15px; font-weight: 700;">&#9888; <?php echo esc_html__('Connection Test Failed', 'kovapoint-vtu'); ?></h3>
                    <p style="margin: 0; color: #334155; font-size: 13px;"><?php echo esc_html($test_result['message']); ?></p>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($sync_result) : ?>
            <?php if ($sync_result['success']) : ?>
                <div class="notice notice-success is-dismissible" style="padding: 12px 16px; border-left-color: #10b981; border-radius: 8px;">
                    <p style="margin: 0; color: #0f7640; font-weight: 600;">
                        &#10003; <?php echo esc_html__('Wholesale pricing catalog successfully synchronized and refreshed from KovaPoint central API.', 'kovapoint-vtu'); ?>
                    </p>
                </div>
            <?php else : ?>
                <div class="notice notice-warning is-dismissible" style="padding: 12px 16px; border-radius: 8px;">
                    <p style="margin: 0; color: #b45309; font-weight: 500;">
                        <?php echo esc_html__('Wholesale catalog sync notice: ', 'kovapoint-vtu'); ?>
                        <?php echo esc_html($sync_result['message'] ?? 'Using resilient offline catalog cache.'); ?>
                    </p>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- WordPress-Standard Nav Tabs -->
        <nav class="nav-tab-wrapper" style="margin-top: 16px; margin-bottom: 0; border-bottom: 1px solid #c3c4c7;">
            <?php foreach ($tabs as $slug => $label) : ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-settings&tab=' . $slug)); ?>"
                   class="nav-tab <?php echo $active_tab === $slug ? 'nav-tab-active' : ''; ?>"
                   style="<?php echo $active_tab === $slug ? 'border-bottom-color: #ffffff; background: #ffffff; color: #0f7640; font-weight: 700;' : ''; ?>">
                    <?php echo esc_html($label); ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php if ('addons' === $active_tab) : ?>
            <div style="background: #ffffff; padding: 24px; border: 1px solid #ccd0d4; border-top: none; border-radius: 0 0 12px 12px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <?php kovapoint_vtu_render_addons_section(); ?>
            </div>
        <?php elseif ('setup' === $active_tab && class_exists('Kovapoint_Onboarding')) : ?>
            <div style="background: #ffffff; padding: 24px; border: 1px solid #ccd0d4; border-top: none; border-radius: 0 0 12px 12px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <?php Kovapoint_Onboarding::render_wizard(true); ?>
            </div>
        <?php elseif ('shortcodes' === $active_tab && class_exists('Kovapoint_Shortcodes_Admin')) : ?>
            <div style="background: #ffffff; padding: 24px; border: 1px solid #ccd0d4; border-top: none; border-radius: 0 0 12px 12px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <?php Kovapoint_Shortcodes_Admin::render_page(true); ?>
            </div>
        <?php elseif ('knowledgebase' === $active_tab && class_exists('Kovapoint_Knowledgebase_Admin')) : ?>
            <div style="background: #ffffff; padding: 24px; border: 1px solid #ccd0d4; border-top: none; border-radius: 0 0 12px 12px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <?php Kovapoint_Knowledgebase_Admin::render_page(true); ?>
            </div>
        <?php else : ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=kovapoint-settings&tab=' . $active_tab)); ?>" style="margin-top: 0;">
            <?php wp_nonce_field('kovapoint_settings_verify'); ?>
            <input type="hidden" name="kovapoint_settings_tab" value="<?php echo esc_attr($active_tab); ?>" />

            <?php if ('general' === $active_tab) : ?>
            <!-- ═══ TAB: General & API ═══ -->
            <div style="background: #ffffff; padding: 24px; border: 1px solid #ccd0d4; border-top: none; border-radius: 0 0 12px 12px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <h2 style="margin-top: 0; font-size: 16px; color: #0f172a; border-bottom: 1px solid #f1f5f9; padding-bottom: 12px; font-weight: 700;">
                    <span class="dashicons dashicons-admin-network" style="margin-right: 6px; color: #0f7640;"></span>
                    <?php echo esc_html__('KovaPoint SaaS Service Connection', 'kovapoint-vtu'); ?>
                </h2>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">
                            <label for="kovapoint_business_name">
                                <strong><?php echo esc_html__('Business / Brand Name', 'kovapoint-vtu'); ?></strong>
                            </label>
                        </th>
                        <td>
                            <input name="kovapoint_business_name" type="text" id="kovapoint_business_name" value="<?php echo esc_attr($biz_name); ?>" class="regular-text" style="width: 100%; max-width: 480px;" placeholder="e.g. SwiftPay Telecom" />
                            <p class="description" style="margin-top: 5px;">
                                <?php echo esc_html__('Shown to customers across wallets, payment checkouts, receipts, and WooCommerce store checkout ("Pay with {Business Name} Wallet").', 'kovapoint-vtu'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="kovapoint_support_phone">
                                <strong><?php echo esc_html__('Support Phone / WhatsApp', 'kovapoint-vtu'); ?></strong>
                            </label>
                        </th>
                        <td>
                            <input name="kovapoint_support_phone" type="text" id="kovapoint_support_phone" value="<?php echo esc_attr($support_phone); ?>" class="regular-text" style="width: 100%; max-width: 320px;" placeholder="e.g. +234 801 234 5678" />
                            <input name="kovapoint_support_email" type="email" id="kovapoint_support_email" value="<?php echo esc_attr($support_email); ?>" class="regular-text" style="width: 100%; max-width: 320px; margin-left: 6px;" placeholder="support@yourdomain.com" />
                            <p class="description" style="margin-top: 5px;">
                                <?php echo esc_html__('Displayed on your Storefront Homepage, Support section, and Footer so customers reach you directly.', 'kovapoint-vtu'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="kovapoint_storefront_tagline">
                                <strong><?php echo esc_html__('Homepage Tagline / Subheadline', 'kovapoint-vtu'); ?></strong>
                            </label>
                        </th>
                        <td>
                            <input name="kovapoint_storefront_tagline" type="text" id="kovapoint_storefront_tagline" value="<?php echo esc_attr($sf_tagline); ?>" class="regular-text" style="width: 100%; max-width: 480px;" placeholder="e.g. Instant Data Bundles, Airtime &amp; Utility Payments 24/7" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="kovapoint_primary_color">
                                <strong><?php echo esc_html__('Brand Theme Colors', 'kovapoint-vtu'); ?></strong>
                            </label>
                        </th>
                        <td>
                            <div style="display:flex;flex-wrap:wrap;gap:16px;align-items:center;">
                                <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600;font-size:12.5px;">
                                    <input name="kovapoint_primary_color" type="color" id="kovapoint_primary_color" value="<?php echo esc_attr($primary_color); ?>" style="width:44px;height:36px;padding:2px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;cursor:pointer;" />
                                    <span><?php echo esc_html__('Primary Color', 'kovapoint-vtu'); ?> (<code><?php echo esc_html($primary_color); ?></code>)</span>
                                </label>
                                <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600;font-size:12.5px;">
                                    <input name="kovapoint_accent_color" type="color" id="kovapoint_accent_color" value="<?php echo esc_attr($accent_color); ?>" style="width:44px;height:36px;padding:2px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;cursor:pointer;" />
                                    <span><?php echo esc_html__('Accent Highlight', 'kovapoint-vtu'); ?> (<code><?php echo esc_html($accent_color); ?></code>)</span>
                                </label>
                            </div>
                            <p class="description" style="margin-top:6px;">
                                <?php echo esc_html__('Applies across your Storefront Homepage, Customer Dashboard (Desktop & Mobile), Hero Cards, Buttons & Bottom Navigation.', 'kovapoint-vtu'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="kovapoint_auth_mode">
                                <strong><?php echo esc_html__('Customer Auth Pages Mode', 'kovapoint-vtu'); ?></strong>
                            </label>
                        </th>
                        <td>
                            <select name="kovapoint_auth_mode" id="kovapoint_auth_mode" style="min-width: 340px;">
                                <option value="branded" <?php selected($auth_mode, 'branded'); ?>><?php echo esc_html__('KovaPoint Branded Pages (/login/, /register/, /reset-password/)', 'kovapoint-vtu'); ?></option>
                                <option value="legacy" <?php selected($auth_mode, 'legacy'); ?>><?php echo esc_html__('Legacy Default WordPress Pages (wp-login.php)', 'kovapoint-vtu'); ?></option>
                            </select>
                            <p class="description" style="margin-top: 5px;">
                                <?php echo esc_html__('Choose whether storefront login, registration, and password reset links route through branded KovaPoint portal pages or standard WordPress wp-login.php.', 'kovapoint-vtu'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="kovapoint_own_portal_enabled">
                                <strong><?php echo esc_html__('"Own a VTU Portal" Commission', 'kovapoint-vtu'); ?></strong>
                            </label>
                        </th>
                        <td>
                            <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600;">
                                <input type="checkbox" name="kovapoint_own_portal_enabled" id="kovapoint_own_portal_enabled" value="1" <?php checked($own_portal_on); ?> />
                                <?php echo esc_html__('Enable optional "Own a VTU Portal" showcase in User Dashboard (off by default — opt-in connects to KovaPoint to fetch hosted portal packages & domain checks)', 'kovapoint-vtu'); ?>
                            </label>
                            <p class="description" style="margin-top: 5px;">
                                <?php
                                echo $owner_ref_code
                                    /* translators: %s: value (Active KovaPoint Commission Tracking Code: %s — Checkout route...) */
                                    ? sprintf(esc_html__('Active KovaPoint Commission Tracking Code: %s — Checkout routes directly through KovaPoint and commissions credit your KovaPoint wallet.', 'kovapoint-vtu'), '<code>' . esc_html($owner_ref_code) . '</code>')
                                    : esc_html__('Disabled by default for privacy. Check this box and save Settings (or connect your KovaPoint account) to opt into portal reselling commissions.', 'kovapoint-vtu');
                                ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="kovapoint_license_key">
                                <strong><?php echo esc_html__('KovaPoint Service Connection Key', 'kovapoint-vtu'); ?></strong>
                            </label>
                        </th>
                        <td>
                            <input name="kovapoint_license_key" type="text" id="kovapoint_license_key" value="<?php echo esc_attr($current_license); ?>" class="regular-text" style="width: 100%; max-width: 480px; font-family: monospace; font-weight: 700;" placeholder="KP-WP-FREE-XXXX-XXXX" />
                            <p class="description" style="margin-top: 5px;">
                                <?php echo esc_html__('Optional Service Connection Key issued on your KovaPoint account (e.g. KP-WP-FREE-TFB3-FEDI). Used solely to authenticate this site with the external KovaPoint SaaS API service—never required to activate themes, shortcodes, or local WordPress features.', 'kovapoint-vtu'); ?>
                            </p>
                            <?php if (empty($current_license)) : ?>
                                <p class="description" style="margin-top: 6px; color: #065f46;">
                                    <strong><?php echo esc_html__('Need a free service key?', 'kovapoint-vtu'); ?></strong>
                                    <?php echo esc_html__('Sign in free at kovapoint.app -> open WordPress VTU Plugins -> click "Activate Free" -> enter your domain -> copy your KP-WP-FREE connection key here.', 'kovapoint-vtu'); ?>
                                    <a href="<?php echo esc_url(kovapoint_get_portal_url('/portal/wordpress-plugins')); ?>" target="_blank" rel="noopener noreferrer" style="font-weight: 700; color: #0f7640;">
                                        <?php echo esc_html__('Get Free Connection Key', 'kovapoint-vtu'); ?> &rarr;
                                    </a>
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="kovapoint_api_key">
                                <strong><?php echo esc_html__('Reseller API Key', 'kovapoint-vtu'); ?></strong>
                            </label>
                        </th>
                        <td>
                            <input name="kovapoint_api_key" type="password" id="kovapoint_api_key" value="<?php echo esc_attr($current_key); ?>" autocomplete="new-password" class="regular-text" style="width: 100%; max-width: 480px; font-family: monospace;" placeholder="kp_live_..." />
                            <p class="description" style="margin-top: 5px;">
                                <?php echo esc_html__('Your personal API Key / Bearer token from your KovaPoint account used strictly to authenticate live external vending API calls. (If left blank, your Service Connection Key above will authenticate API requests.)', 'kovapoint-vtu'); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <details style="margin-top: 14px; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 16px; background: #f8fafc;">
                    <summary style="font-size: 13px; font-weight: 600; color: #475569; cursor: pointer;">
                        ⚙️ <?php echo esc_html__('Advanced Platform Endpoint Settings (Pre-configured &amp; Automatic)', 'kovapoint-vtu'); ?>
                    </summary>
                    <div style="margin-top: 12px;">
                        <label for="kovapoint_api_url" style="font-weight: 600; font-size: 12px; color: #334155; display: block; margin-bottom: 4px;">
                            <?php echo esc_html__('KovaPoint API Endpoint URL:', 'kovapoint-vtu'); ?>
                        </label>
                        <input name="kovapoint_api_url" type="url" id="kovapoint_api_url" value="<?php echo esc_attr($current_url); ?>" class="regular-text" style="width: 100%; max-width: 480px; font-family: monospace;" />
                        <p class="description" style="margin-top: 5px;">
                            <?php
                            echo ! empty($current_url)
                                ? sprintf(
                                    /* translators: %s: Current pre-configured platform API endpoint URL */
                                    esc_html__('Pre-configured to %s. You do NOT need to change this unless migrating domains or running a staging server.', 'kovapoint-vtu'),
                                    '<code>' . esc_html($current_url) . '</code>'
                                )
                                : esc_html__('Enter your KovaPoint platform /api/v1 URL (auto-populated when downloaded from your portal).', 'kovapoint-vtu');
                            ?>
                        </p>
                    </div>
                </details>

                <div style="display: flex; gap: 14px; align-items: center; margin-top: 24px; padding-top: 18px; border-top: 1px solid #f1f5f9;">
                    <button type="submit" name="kovapoint_test_connection" value="1" class="button button-primary button-large" style="background: #0f7640; border-color: #0f7640; padding: 4px 24px; font-weight: 700; font-size: 14px; display: inline-flex; align-items: center; gap: 6px;">
                        <span class="dashicons dashicons-admin-links" style="font-size: 18px; line-height: 28px;"></span>
                        <?php echo esc_html__('Save & Test Connection', 'kovapoint-vtu'); ?>
                    </button>
                    <input type="submit" name="kovapoint_save_settings" class="button button-secondary button-large" style="padding: 4px 20px; font-weight: 600;" value="<?php echo esc_attr__('Save Settings Only', 'kovapoint-vtu'); ?>">
                </div>
            </div>

            <?php elseif ('pricing' === $active_tab) : ?>
            <!-- ═══ TAB: Pricing & Markup ═══ -->
            <div style="background: #ffffff; padding: 24px; border: 1px solid #ccd0d4; border-top: none; border-radius: 0 0 12px 12px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #f1f5f9; padding-bottom: 12px; margin-bottom: 16px; flex-wrap: wrap; gap: 10px;">
                    <div>
                        <h2 style="margin: 0; font-size: 16px; color: #0f172a;">
                            <span class="dashicons dashicons-chart-line" style="margin-right: 6px; color: #0f7640;"></span>
                            <?php echo esc_html__('Custom Reseller Pricing Markup Engine', 'kovapoint-vtu'); ?>
                        </h2>
                        <p style="margin: 4px 0 0; color: #64748b; font-size: 13px;">
                            <?php echo esc_html__('Set your retail profit margins on wholesale telecom plans. Available in all KovaPoint editions.', 'kovapoint-vtu'); ?>
                        </p>
                    </div>
                    <div>
                        <button type="submit" name="kovapoint_sync_catalog" value="1" class="button button-secondary" style="display: inline-flex; align-items: center; gap: 4px;">
                            <span class="dashicons dashicons-update" style="font-size: 16px; line-height: 20px;"></span>
                            <?php echo esc_html__('Auto-Pull Live Wholesale Prices', 'kovapoint-vtu'); ?>
                        </button>
                    </div>
                </div>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="kovapoint_markup_type"><?php echo esc_html__('Data Markup Strategy', 'kovapoint-vtu'); ?></label></th>
                        <td>
                            <select name="kovapoint_markup_type" id="kovapoint_markup_type" style="min-width: 260px;">
                                <option value="fixed" <?php selected($markup_type, 'fixed'); ?>><?php echo esc_html__('Flat Profit Margin (₦ Naira per plan)', 'kovapoint-vtu'); ?></option>
                                <option value="percent" <?php selected($markup_type, 'percent'); ?>><?php echo esc_html__('Percentage Margin (% markup on wholesale)', 'kovapoint-vtu'); ?></option>
                            </select>
                            <p class="description"><?php echo esc_html__('Choose whether your data markup is added as a flat naira amount or calculated as a percentage of wholesale cost.', 'kovapoint-vtu'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="kovapoint_markup_value"><?php echo esc_html__('Data Markup Amount', 'kovapoint-vtu'); ?></label></th>
                        <td>
                            <input name="kovapoint_markup_value" type="number" step="0.5" id="kovapoint_markup_value" value="<?php echo esc_attr($markup_val); ?>" class="small-text" style="width: 100px;" required />
                            <span style="color: #64748b; margin-left: 6px;"><?php echo 'percent' === $markup_type ? '%' : '₦'; ?></span>
                            <p class="description"><?php echo esc_html__('Example: enter 30 for ₦30 flat markup, or 5 for 5% margin.', 'kovapoint-vtu'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="kovapoint_airtime_discount"><?php echo esc_html__('Airtime Customer Discount (%)', 'kovapoint-vtu'); ?></label></th>
                        <td>
                            <input name="kovapoint_airtime_discount" type="number" step="0.1" id="kovapoint_airtime_discount" value="<?php echo esc_attr($airtime_disc); ?>" class="small-text" style="width: 100px;" required />
                            <span style="color: #64748b; margin-left: 6px;">%</span>
                            <p class="description"><?php echo esc_html__('Discount granted to customers on VTU airtime (Default: 1.5%). Wholesale cost is usually ~2% to ~3% off face value.', 'kovapoint-vtu'); ?></p>
                        </td>
                    </tr>
                </table>

                <!-- Pricing Margin Preview -->
                <div style="margin-top: 20px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px;">
                    <h4 style="margin: 0 0 10px; font-size: 13px; color: #0f172a; text-transform: uppercase; letter-spacing: 0.5px;">
                        <?php echo esc_html__('Live Markup Sample Preview', 'kovapoint-vtu'); ?>
                    </h4>
                    <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                        <thead>
                            <tr style="border-bottom: 2px solid #cbd5e1; text-align: left; color: #475569;">
                                <th style="padding: 6px 8px;"><?php echo esc_html__('Bundle Sample', 'kovapoint-vtu'); ?></th>
                                <th style="padding: 6px 8px; text-align: right;"><?php echo esc_html__('Wholesale Cost', 'kovapoint-vtu'); ?></th>
                                <th style="padding: 6px 8px; text-align: right; color: #0f7640;"><?php echo esc_html__('Your Markup', 'kovapoint-vtu'); ?></th>
                                <th style="padding: 6px 8px; text-align: right; font-weight: 700;"><?php echo esc_html__('Customer Retail Price', 'kovapoint-vtu'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $samples = array(
                                array('MTN 1.0GB SME Data', 280),
                                array('MTN 2.0GB SME Data', 560),
                                array('Airtel 1.0GB Corporate', 285),
                                array('Glo 1.0GB SME Data', 270),
                            );
                            foreach ($samples as $s) :
                                $ws = (float) $s[1];
                                $rt = Kovapoint_Vending::calculate_retail_price($ws, 'data');
                                $profit = $rt - $ws;
                                ?>
                                <tr style="border-bottom: 1px solid #e2e8f0;">
                                    <td style="padding: 8px; font-weight: 500; color: #1e293b;"><?php echo esc_html($s[0]); ?></td>
                                    <td style="padding: 8px; text-align: right; color: #64748b;">₦<?php echo esc_html(number_format($ws, 2)); ?></td>
                                    <td style="padding: 8px; text-align: right; color: #0f7640; font-weight: 600;">+₦<?php echo esc_html(number_format($profit, 2)); ?></td>
                                    <td style="padding: 8px; text-align: right; font-weight: 700; color: #0f172a;">₦<?php echo esc_html(number_format($rt, 2)); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div style="display: flex; gap: 14px; align-items: center; margin-top: 24px; padding-top: 18px; border-top: 1px solid #f1f5f9;">
                    <input type="submit" name="kovapoint_save_settings" class="button button-primary button-large" style="background: #0f7640; border-color: #0f7640; padding: 4px 24px; font-weight: 700;" value="<?php echo esc_attr__('Save Pricing Settings', 'kovapoint-vtu'); ?>">
                </div>
            </div>

            <?php elseif ('gateways' === $active_tab) : ?>
            <!-- ═══ TAB: Payment Gateways ═══ -->
            <div id="kp-gateways" style="background: #ffffff; padding: 24px; border: 1px solid #ccd0d4; border-top: none; border-radius: 0 0 12px 12px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <h2 style="margin-top: 0; font-size: 16px; color: #0f172a; border-bottom: 1px solid #f1f5f9; padding-bottom: 12px; font-weight: 700;">
                    <span class="dashicons dashicons-money-alt" style="margin-right: 6px; color: #0f7640;"></span>
                    <?php echo esc_html__('Direct Wallet Funding Gateways', 'kovapoint-vtu'); ?>
                </h2>
                <p style="margin: 0 0 16px; color: #64748b; font-size: 13px;">
                    <?php echo esc_html__('Configure your own merchant keys so customers fund their wallets directly on your site with Card, Bank Transfer, or USSD — zero WooCommerce required.', 'kovapoint-vtu'); ?>
                </p>

                <!-- White-Label Webhook Slug (locked to owner's domain) -->
                <?php
                $wh_meta       = Kovapoint_Gateways::get_last_webhook_meta();
                $plain_permas  = '' === (string) get_option('permalink_structure', '');
                $all_wh_urls   = "Paystack: " . Kovapoint_Gateways::get_webhook_url('paystack')
                    . "\nFlutterwave: " . Kovapoint_Gateways::get_webhook_url('flutterwave')
                    . "\nMonnify: " . Kovapoint_Gateways::get_webhook_url('monnify')
                    . "\nPayVessel: " . Kovapoint_Gateways::get_webhook_url('payvessel');
                ?>
                <?php if ($plain_permas) : ?>
                    <div style="border: 1px solid #f59e0b; background: #fffbeb; border-radius: 8px; padding: 12px 16px; margin-bottom: 14px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <div style="font-size: 12.5px; color: #92400e;">
                            <strong><?php echo esc_html__('Action Required: Plain Permalinks Detected', 'kovapoint-vtu'); ?></strong> &mdash;
                            <?php echo esc_html__('Pretty permalinks (Post name) are recommended so Paystack, Flutterwave, and Monnify webhooks reach /wp-json/ cleanly.', 'kovapoint-vtu'); ?>
                        </div>
                        <a href="<?php echo esc_url(admin_url('options-permalink.php')); ?>" class="button button-secondary" style="font-size: 12px;">
                            <?php echo esc_html__('Update Permalinks', 'kovapoint-vtu'); ?> &rarr;
                        </a>
                    </div>
                <?php endif; ?>

                <div style="border: 1px solid #d1fae5; background: #f0fdf4; border-radius: 8px; padding: 12px 16px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                    <div style="flex: 1; min-width: 240px;">
                        <label for="kovapoint_webhook_namespace" style="font-weight: 700; font-size: 12px; color: #065f46; display: block; margin-bottom: 4px;">
                            <?php echo esc_html__('White-Label Webhook Route Slug (Locked to Your Domain)', 'kovapoint-vtu'); ?>
                        </label>
                        <input type="text" id="kovapoint_webhook_namespace" name="kovapoint_webhook_namespace" value="<?php echo esc_attr(Kovapoint_Gateways::get_webhook_namespace()); ?>" class="regular-text" style="font-family: monospace; font-size: 12px; max-width: 260px;" />
                        <span style="font-size: 11px; color: #047857; margin-left: 6px;">
                            <?php echo esc_html__('Locked so staging/brand edits never break live webhooks.', 'kovapoint-vtu'); ?>
                        </span>
                    </div>
                    <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                        <button type="button" id="kp-copy-all-webhooks" class="button button-secondary" style="font-size: 12px;" data-urls="<?php echo esc_attr($all_wh_urls); ?>">
                            <?php echo esc_html__('Copy All Webhook URLs', 'kovapoint-vtu'); ?>
                        </button>
                        <button type="submit" name="kovapoint_sync_webhook_domain" value="1" class="button button-secondary" style="font-size: 12px;">
                            <?php echo esc_html__('Sync Slug from Current Domain', 'kovapoint-vtu'); ?>
                        </button>
                    </div>
                </div>
                <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 16px;">
                    <?php foreach (array('paystack' => 'Paystack', 'flutterwave' => 'Flutterwave', 'monnify' => 'Monnify', 'payvessel' => 'PayVessel') as $gslug => $glabel) :
                        $ghit = $wh_meta[$gslug] ?? null;
                        ?>
                        <div style="flex: 1; min-width: 190px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 12px; font-size: 11.5px; color: #475569;">
                            <strong style="color: #0f172a;"><?php echo esc_html($glabel); ?>:</strong>
                            <?php if (! empty($ghit['at'])) : ?>
                                <span style="color: #0f7640; font-weight: 700;">&#10003; <?php
                                /* translators: %s: value (Last verified hit %s) */
                                echo esc_html(sprintf(__('Last verified hit %s', 'kovapoint-vtu'), $ghit['at'])); ?></span>
                            <?php else : ?>
                                <span style="color: #64748b;"><?php echo esc_html__('Awaiting first verified webhook', 'kovapoint-vtu'); ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Paystack -->
                <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-bottom: 14px; background: #f8fafc;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                        <label style="font-weight: 700; font-size: 14px; color: #0f172a;">
                            <input type="checkbox" name="kovapoint_gw[paystack][enabled]" value="1" <?php checked(! empty($ps_cfg['enabled'])); ?> />
                            <?php echo esc_html__('Enable Paystack Direct Funding', 'kovapoint-vtu'); ?>
                        </label>
                        <select name="kovapoint_gw[paystack][mode]" style="font-size: 12px;">
                            <option value="test" <?php selected($ps_cfg['mode'], 'test'); ?>><?php echo esc_html__('Test Mode', 'kovapoint-vtu'); ?></option>
                            <option value="live" <?php selected($ps_cfg['mode'], 'live'); ?>><?php echo esc_html__('Live Mode', 'kovapoint-vtu'); ?></option>
                        </select>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 10px;">
                        <input type="text" name="kovapoint_gw[paystack][public_key]" value="<?php echo esc_attr($ps_cfg['public_key']); ?>" placeholder="Paystack Public Key (pk_...)" class="regular-text" style="width:100%;font-family:monospace;" />
                        <input type="password" name="kovapoint_gw[paystack][secret_key]" value="<?php echo esc_attr($ps_cfg['secret_key']); ?>" placeholder="Paystack Secret Key (sk_...)" autocomplete="new-password" class="regular-text" style="width:100%;font-family:monospace;" />
                    </div>
                    <p class="description" style="margin-top: 6px; font-size: 11px;">
                        <?php echo esc_html__('Webhook URL:', 'kovapoint-vtu'); ?> <code><?php echo esc_html(Kovapoint_Gateways::get_webhook_url('paystack')); ?></code>
                    </p>
                </div>

                <!-- Flutterwave -->
                <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-bottom: 14px; background: #f8fafc;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                        <label style="font-weight: 700; font-size: 14px; color: #0f172a;">
                            <input type="checkbox" name="kovapoint_gw[flutterwave][enabled]" value="1" <?php checked(! empty($flw_cfg['enabled'])); ?> />
                            <?php echo esc_html__('Enable Flutterwave Direct Funding', 'kovapoint-vtu'); ?>
                        </label>
                        <select name="kovapoint_gw[flutterwave][mode]" style="font-size: 12px;">
                            <option value="test" <?php selected($flw_cfg['mode'], 'test'); ?>><?php echo esc_html__('Test Mode', 'kovapoint-vtu'); ?></option>
                            <option value="live" <?php selected($flw_cfg['mode'], 'live'); ?>><?php echo esc_html__('Live Mode', 'kovapoint-vtu'); ?></option>
                        </select>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px;">
                        <input type="text" name="kovapoint_gw[flutterwave][public_key]" value="<?php echo esc_attr($flw_cfg['public_key']); ?>" placeholder="Flutterwave Public Key (FLWPUBK-...)" class="regular-text" style="width:100%;font-family:monospace;" />
                        <input type="password" name="kovapoint_gw[flutterwave][secret_key]" value="<?php echo esc_attr($flw_cfg['secret_key']); ?>" placeholder="Flutterwave Secret Key (FLWSECK-...)" autocomplete="new-password" class="regular-text" style="width:100%;font-family:monospace;" />
                        <input type="text" name="kovapoint_gw[flutterwave][secret_hash]" value="<?php echo esc_attr($flw_cfg['secret_hash']); ?>" placeholder="Webhook Secret Hash (verif-hash)" class="regular-text" style="width:100%;font-family:monospace;" />
                    </div>
                    <p class="description" style="margin-top: 6px; font-size: 11px;">
                        <?php echo esc_html__('Webhook URL:', 'kovapoint-vtu'); ?> <code><?php echo esc_html(Kovapoint_Gateways::get_webhook_url('flutterwave')); ?></code>
                    </p>
                </div>

                <!-- Monnify -->
                <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; background: #f8fafc;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                        <label style="font-weight: 700; font-size: 14px; color: #0f172a;">
                            <input type="checkbox" name="kovapoint_gw[monnify][enabled]" value="1" <?php checked(! empty($mnf_cfg['enabled'])); ?> />
                            <?php echo esc_html__('Enable Monnify Direct Funding', 'kovapoint-vtu'); ?>
                        </label>
                        <select name="kovapoint_gw[monnify][mode]" style="font-size: 12px;">
                            <option value="test" <?php selected($mnf_cfg['mode'], 'test'); ?>><?php echo esc_html__('Sandbox', 'kovapoint-vtu'); ?></option>
                            <option value="live" <?php selected($mnf_cfg['mode'], 'live'); ?>><?php echo esc_html__('Live', 'kovapoint-vtu'); ?></option>
                        </select>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px;">
                        <input type="text" name="kovapoint_gw[monnify][api_key]" value="<?php echo esc_attr($mnf_cfg['api_key']); ?>" placeholder="Monnify API Key (MK_...)" class="regular-text" style="width:100%;font-family:monospace;" />
                        <input type="password" name="kovapoint_gw[monnify][secret_key]" value="<?php echo esc_attr($mnf_cfg['secret_key']); ?>" placeholder="Monnify Secret Key" autocomplete="new-password" class="regular-text" style="width:100%;font-family:monospace;" />
                        <input type="text" name="kovapoint_gw[monnify][contract_code]" value="<?php echo esc_attr($mnf_cfg['contract_code']); ?>" placeholder="Monnify Contract Code" class="regular-text" style="width:100%;font-family:monospace;" />
                    </div>
                    <p class="description" style="margin-top: 6px; font-size: 11px;">
                        <?php echo esc_html__('Webhook URL:', 'kovapoint-vtu'); ?> <code><?php echo esc_html(Kovapoint_Gateways::get_webhook_url('monnify')); ?></code>
                    </p>
                </div>

                <!-- PayVessel -->
                <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-top: 14px; background: #f8fafc;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                        <label style="font-weight: 700; font-size: 14px; color: #0f172a;">
                            <input type="checkbox" name="kovapoint_gw[payvessel][enabled]" value="1" <?php checked(! empty($pv_cfg['enabled'])); ?> />
                            <?php echo esc_html__('Enable PayVessel (Online Checkout & 9PSB Static Accounts)', 'kovapoint-vtu'); ?>
                        </label>
                        <select name="kovapoint_gw[payvessel][mode]" style="font-size: 12px;">
                            <option value="test" <?php selected($pv_cfg['mode'], 'test'); ?>><?php echo esc_html__('Sandbox', 'kovapoint-vtu'); ?></option>
                            <option value="live" <?php selected($pv_cfg['mode'], 'live'); ?>><?php echo esc_html__('Live', 'kovapoint-vtu'); ?></option>
                        </select>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px;">
                        <input type="text" name="kovapoint_gw[payvessel][api_key]" value="<?php echo esc_attr($pv_cfg['api_key']); ?>" placeholder="PayVessel API Key (api-key)" class="regular-text" style="width:100%;font-family:monospace;" />
                        <input type="password" name="kovapoint_gw[payvessel][secret_key]" value="<?php echo esc_attr($pv_cfg['secret_key']); ?>" placeholder="PayVessel Secret Key (PVSECRET-...)" autocomplete="new-password" class="regular-text" style="width:100%;font-family:monospace;" />
                        <input type="text" name="kovapoint_gw[payvessel][contract_code]" value="<?php echo esc_attr($pv_cfg['contract_code']); ?>" placeholder="PayVessel Business ID (businessid)" class="regular-text" style="width:100%;font-family:monospace;" />
                    </div>
                    <div style="margin-top: 10px; padding: 10px 12px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 12px;">
                        <label style="font-weight: 600; display: block; margin-bottom: 6px;">
                            <input type="checkbox" name="kovapoint_gw[payvessel][enforce_ip_allowlist]" value="1" <?php checked(! empty($pv_cfg['enforce_ip_allowlist'])); ?> />
                            <?php echo esc_html__('Enforce PayVessel IP Allowlist (Optional — HMAC-SHA512 signature is always verified)', 'kovapoint-vtu'); ?>
                        </label>
                        <input type="text" name="kovapoint_gw[payvessel][allowed_ips]" value="<?php echo esc_attr($pv_cfg['allowed_ips'] ?: '3.255.23.38,162.246.254.36'); ?>" placeholder="3.255.23.38,162.246.254.36" class="regular-text" style="width:100%;font-family:monospace;font-size:11px;" />
                    </div>
                    <p class="description" style="margin-top: 6px; font-size: 11px;">
                        <?php echo esc_html__('Webhook URL:', 'kovapoint-vtu'); ?> <code><?php echo esc_html(Kovapoint_Gateways::get_webhook_url('payvessel')); ?></code>
                    </p>
                    <?php
                        $pv_aff_url = trim((string) get_option(
                            'kovapoint_payvessel_affiliate_url',
                            defined('KOVAPOINT_PAYVESSEL_AFFILIATE_URL') ? KOVAPOINT_PAYVESSEL_AFFILIATE_URL : ''
                        ));
                    ?>
                    <?php if ($pv_aff_url !== '') : ?>
                        <div style="margin-top: 10px; padding: 10px 12px; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 6px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; font-size: 12px;">
                            <span style="color: #064e3b;">
                                <strong><?php echo esc_html__('Need a PayVessel Merchant Account?', 'kovapoint-vtu'); ?></strong>
                                <?php echo esc_html__('Register via KovaPoint Partner Portal to activate 9PSB static accounts.', 'kovapoint-vtu'); ?>
                            </span>
                            <a href="<?php echo esc_url($pv_aff_url); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary" style="background: #059669; color: #ffffff; border-color: #059669; font-weight: 700;">
                                <?php echo esc_html__('Create PayVessel Account ↗', 'kovapoint-vtu'); ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <div style="display: flex; gap: 14px; align-items: center; margin-top: 24px; padding-top: 18px; border-top: 1px solid #f1f5f9;">
                    <input type="submit" name="kovapoint_save_settings" class="button button-primary button-large" style="background: #0f7640; border-color: #0f7640; padding: 4px 24px; font-weight: 700;" value="<?php echo esc_attr__('Save Gateway Settings', 'kovapoint-vtu'); ?>">
                </div>
            </div>

            <?php elseif ('banks' === $active_tab) : ?>
            <!-- ═══ TAB: Bank Accounts ═══ -->
            <div style="background: #ffffff; padding: 24px; border: 1px solid #ccd0d4; border-top: none; border-radius: 0 0 12px 12px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #f1f5f9; padding-bottom: 12px; margin-bottom: 14px;">
                    <div>
                        <h2 style="margin: 0; font-size: 16px; color: #0f172a; font-weight: 700;">
                            <span class="dashicons dashicons-bank" style="margin-right: 6px; color: #0f7640;"></span>
                            <?php echo esc_html__('Manual Bank Transfer Accounts', 'kovapoint-vtu'); ?>
                        </h2>
                        <p style="margin: 4px 0 0; color: #64748b; font-size: 13px;">
                            <?php echo esc_html__('Add one or more bank accounts for customers who prefer direct bank transfers with admin verification.', 'kovapoint-vtu'); ?>
                        </p>
                    </div>
                    <button type="button" id="kp-add-bank-row" class="button button-secondary">+ <?php echo esc_html__('Add Bank Account', 'kovapoint-vtu'); ?></button>
                </div>

                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 16px; margin-bottom: 16px;">
                    <label style="font-weight: 700; font-size: 13px; color: #0f172a; display: inline-flex; align-items: center; gap: 8px;">
                        <input type="checkbox" name="kovapoint_manual_bank_enabled" value="1" <?php checked($manual_bank_on); ?> />
                        <?php echo esc_html__('Enable Manual Bank Transfer Funding on Storefront Wallet', 'kovapoint-vtu'); ?>
                    </label>
                    <p class="description" style="margin: 4px 0 0;"><?php echo esc_html__('Turn off to hide Manual Bank Funding on customer wallet pages without losing your saved bank accounts below.', 'kovapoint-vtu'); ?></p>
                </div>

                <div id="kp-manual-banks-list" data-next-idx="<?php echo esc_attr((string) count(! empty($manual_banks) ? $manual_banks : array(array('bank_name' => '', 'account_number' => '', 'account_name' => '')))); ?>" style="display: grid; gap: 10px;">
                    <?php
                    $bank_rows = ! empty($manual_banks) ? $manual_banks : array(array('bank_name' => '', 'account_number' => '', 'account_name' => ''));
                    foreach ($bank_rows as $idx => $brow) :
                        ?>
                        <div class="kp-bank-row" style="display: grid; grid-template-columns: 1fr 1fr 1fr auto; gap: 10px; align-items: center;">
                            <input type="text" name="kovapoint_manual_banks[<?php echo esc_attr($idx); ?>][bank_name]" value="<?php echo esc_attr($brow['bank_name']); ?>" placeholder="Bank Name (e.g. Moniepoint MFB)" class="regular-text" style="width:100%;" />
                            <input type="text" name="kovapoint_manual_banks[<?php echo esc_attr($idx); ?>][account_number]" value="<?php echo esc_attr($brow['account_number']); ?>" placeholder="Account Number (10 digits)" class="regular-text" style="width:100%;font-family:monospace;" />
                            <input type="text" name="kovapoint_manual_banks[<?php echo esc_attr($idx); ?>][account_name]" value="<?php echo esc_attr($brow['account_name']); ?>" placeholder="Account Name" class="regular-text" style="width:100%;" />
                            <button type="button" class="button kp-remove-bank-row" style="color: #b91c1c;">&times;</button>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div style="display: flex; gap: 14px; align-items: center; margin-top: 24px; padding-top: 18px; border-top: 1px solid #f1f5f9;">
                    <input type="submit" name="kovapoint_save_settings" class="button button-primary button-large" style="background: #0f7640; border-color: #0f7640; padding: 4px 24px; font-weight: 700;" value="<?php echo esc_attr__('Save Bank Accounts', 'kovapoint-vtu'); ?>">
                </div>
            </div>

            <?php elseif ('advanced' === $active_tab) : ?>
            <!-- ═══ TAB: Advanced ═══ -->
            <div style="background: #ffffff; padding: 24px; border: 1px solid #ccd0d4; border-top: none; border-radius: 0 0 12px 12px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <h2 style="margin-top: 0; font-size: 16px; color: #0f172a; border-bottom: 1px solid #f1f5f9; padding-bottom: 12px; font-weight: 700;">
                    <span class="dashicons dashicons-shield" style="margin-right: 6px; color: #0f7640;"></span>
                    <?php echo esc_html__('Dedicated Virtual Accounts, WooCommerce & Data Management', 'kovapoint-vtu'); ?>
                </h2>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="kovapoint_dva_provider"><?php echo esc_html__('Dedicated Bank Account Provider', 'kovapoint-vtu'); ?></label></th>
                        <td>
                            <select name="kovapoint_dva_provider" id="kovapoint_dva_provider">
                                <option value="none" <?php selected($dva_provider, 'none'); ?>><?php echo esc_html__('Disabled (Manual / Online Checkout Only)', 'kovapoint-vtu'); ?></option>
                                <option value="payvessel" <?php selected($dva_provider, 'payvessel'); ?>><?php echo esc_html__('PayVessel (9PSB Instant Static Accounts — No BVN/NIN for ₦30k/day)', 'kovapoint-vtu'); ?></option>
                                <option value="monnify" <?php selected($dva_provider, 'monnify'); ?>><?php echo esc_html__('Monnify Reserved Virtual Accounts', 'kovapoint-vtu'); ?></option>
                                <option value="paystack" <?php selected($dva_provider, 'paystack'); ?>><?php echo esc_html__('Paystack Dedicated Virtual Accounts', 'kovapoint-vtu'); ?></option>
                            </select>
                            <?php if ($dva_allowed) : ?>
                                <span style="margin-left: 8px; background: #ecfdf5; color: #065f46; padding: 3px 8px; border-radius: 10px; font-size: 11px; font-weight: 700;">
                                    &#10003; <?php echo esc_html__('DVA Module Active', 'kovapoint-vtu'); ?>
                                </span>
                                <p class="description"><?php echo esc_html__('Customers can generate personal permanent bank account numbers using your configured PayVessel, Monnify, or Paystack merchant keys above.', 'kovapoint-vtu'); ?></p>
                            <?php else : ?>
                                <p class="description"><?php echo esc_html__('Automated Dedicated Virtual Account provisioning requires the optional KovaPoint VTU Pro add-on plugin.', 'kovapoint-vtu'); ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="kovapoint_gateway_fee_mode"><?php echo esc_html__('Online Checkout Gateway Fee & 7.5% VAT', 'kovapoint-vtu'); ?></label></th>
                        <td>
                            <?php
                            $gw_fee_mode  = get_option('kovapoint_gateway_fee_mode', 'customer_pays');
                            $vat_on       = get_option('kovapoint_vat_enabled', 'no');
                            $vat_mode_val = get_option('kovapoint_vat_pricing_mode', 'exclusive');
                            ?>
                            <select name="kovapoint_gateway_fee_mode" id="kovapoint_gateway_fee_mode">
                                <option value="customer_pays" <?php selected($gw_fee_mode, 'customer_pays'); ?>><?php echo esc_html__('Customer Pays Gateway Fee + 7.5% Fee VAT (Recommended)', 'kovapoint-vtu'); ?></option>
                                <option value="absorb" <?php selected($gw_fee_mode, 'absorb'); ?>><?php echo esc_html__('Merchant Absorbs Gateway Fee + VAT', 'kovapoint-vtu'); ?></option>
                            </select>
                            <p class="description"><?php echo esc_html__('Controls whether Paystack/Flutterwave/Monnify processing fees plus Nigeria 7.5% VAT on those fees are added at wallet deposit checkout.', 'kovapoint-vtu'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="kovapoint_dva_fee_type"><?php echo esc_html__('Auto Wallet Transaction Fee', 'kovapoint-vtu'); ?></label></th>
                        <td>
                            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                                <select name="kovapoint_dva_fee_type" id="kovapoint_dva_fee_type" <?php disabled(! $dva_allowed); ?>>
                                    <option value="none" <?php selected($dva_fee_cfg['type'], 'none'); ?>><?php echo esc_html__('Zero Fee (Free Instant Credit)', 'kovapoint-vtu'); ?></option>
                                    <option value="fixed" <?php selected($dva_fee_cfg['type'], 'fixed'); ?>><?php echo esc_html__('Flat Fee (₦ Naira)', 'kovapoint-vtu'); ?></option>
                                    <option value="percent" <?php selected($dva_fee_cfg['type'], 'percent'); ?>><?php echo esc_html__('Percentage Fee (%)', 'kovapoint-vtu'); ?></option>
                                </select>
                                <input type="number" step="0.01" min="0" name="kovapoint_dva_fee_value" value="<?php echo esc_attr($dva_fee_cfg['value']); ?>" class="small-text" style="width: 110px;" <?php disabled(! $dva_allowed); ?> />
                                <label style="font-size: 12px;">
                                    <input type="checkbox" name="kovapoint_dva_apply_vat" value="1" <?php checked(! empty($dva_fee_cfg['apply_vat'])); ?> <?php disabled(! $dva_allowed); ?> />
                                    <?php echo esc_html__('Add 7.5% VAT to fee', 'kovapoint-vtu'); ?>
                                </label>
                            </div>
                            <p class="description"><?php echo esc_html__('Fee (+ optional 7.5% VAT) deducted automatically from incoming Auto Wallet (Dedicated Virtual Account) transfers before crediting customer wallets.', 'kovapoint-vtu'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Nigeria Output VAT (7.5%)', 'kovapoint-vtu'); ?></th>
                        <td>
                            <label style="display: inline-block; margin-right: 14px;">
                                <input type="checkbox" name="kovapoint_vat_enabled" value="1" <?php checked($vat_on, 'yes'); ?> />
                                <?php echo esc_html__('Enable 7.5% Output VAT (for VAT-registered businesses)', 'kovapoint-vtu'); ?>
                            </label>
                            <select name="kovapoint_vat_pricing_mode">
                                <option value="exclusive" <?php selected($vat_mode_val, 'exclusive'); ?>><?php echo esc_html__('Exclusive (+7.5% added)', 'kovapoint-vtu'); ?></option>
                                <option value="inclusive" <?php selected($vat_mode_val, 'inclusive'); ?>><?php echo esc_html__('Inclusive (7.5% extracted)', 'kovapoint-vtu'); ?></option>
                            </select>
                            <p class="description"><?php echo esc_html__('Applies only to your site\'s Reseller Tier / Package Upgrades and local listings (never Airtime/Data face value). Leave unchecked if below Nigeria statutory small-business VAT turnover threshold.', 'kovapoint-vtu'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('WooCommerce Store Checkout', 'kovapoint-vtu'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="kovapoint_wc_wallet_checkout_enabled" value="1" <?php checked($wc_checkout_on, 'yes'); ?> />
                                <?php
                                /* translators: %s: value (Enable "Pay with %s Wallet" at WooCommerce checkout so custome...) */
                                printf(esc_html__('Enable "Pay with %s Wallet" at WooCommerce checkout so customers can spend wallet balance on store products.', 'kovapoint-vtu'), esc_html($biz_name)); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Optional. Only applies if WooCommerce is installed. Wallet funding itself never depends on WooCommerce.', 'kovapoint-vtu'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Transactional Email Receipts', 'kovapoint-vtu'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="kovapoint_email_notifications_enabled" value="1" <?php checked($emails_enabled, 'yes'); ?> />
                                <?php echo esc_html__('Send branded email receipts for wallet credits, Electricity tokens, Exam PINs, failed auto-refunds, and admin queue alerts.', 'kovapoint-vtu'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="kovapoint_low_float_threshold"><?php echo esc_html__('Low Float Email Threshold (₦)', 'kovapoint-vtu'); ?></label></th>
                        <td>
                            <input type="number" step="500" min="0" name="kovapoint_low_float_threshold" id="kovapoint_low_float_threshold" value="<?php echo esc_attr((string) $low_float_thresh); ?>" class="small-text" style="width: 140px;" />
                            <p class="description"><?php echo esc_html__('Background hourly monitor alerts admin if KovaPoint upstream balance falls below this amount or customer wallet liability. Set 0 to compare against customer liability only.', 'kovapoint-vtu'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Uninstall Data Cleanup', 'kovapoint-vtu'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="kovapoint_delete_data_on_uninstall" value="1" <?php checked($delete_on_uninstall, 'yes'); ?> />
                                <?php echo esc_html__('Delete ALL KovaPoint database tables, portal pages, Elementor templates, and settings when uninstalling/deleting the plugin.', 'kovapoint-vtu'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Unchecked by default so customer wallets, ledgers, and pages stay safe unless you explicitly opt in.', 'kovapoint-vtu'); ?></p>
                        </td>
                    </tr>
                    <?php do_action('kovapoint_admin_advanced_pro_settings'); ?>
                </table>

                <div style="display: flex; gap: 14px; align-items: center; margin-top: 24px; padding-top: 18px; border-top: 1px solid #f1f5f9;">
                    <input type="submit" name="kovapoint_save_settings" class="button button-primary button-large" style="background: #0f7640; border-color: #0f7640; padding: 4px 24px; font-weight: 700;" value="<?php echo esc_attr__('Save Advanced Settings', 'kovapoint-vtu'); ?>">
                </div>
            </div>
            <?php endif; ?>

        </form>
        <?php endif; ?>

        <?php if ('gateways' === $active_tab && class_exists('Kovapoint_Gateways')) :
            $wh_counts = Kovapoint_Gateways::get_webhook_log_counts();
            $wh_logs   = Kovapoint_Gateways::get_recent_webhook_logs(40);
            ?>
            <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 24px; margin-top: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.03);">
                <h2 style="margin-top: 0; font-size: 16px; color: #0f172a; border-bottom: 1px solid #f1f5f9; padding-bottom: 10px; font-weight: 700;">
                    <span class="dashicons dashicons-backup" style="margin-right: 6px; color: #0f7640;"></span>
                    <?php echo esc_html__('Webhook Logs & Idempotent Deposit Recovery', 'kovapoint-vtu'); ?>
                </h2>
                <p style="margin: 0 0 14px; color: #64748b; font-size: 13px;">
                    <?php echo esc_html__('Inspect signed gateway webhooks, recover unmatched or failed deposits safely, and verify checkout references without double-crediting or cross-user misattribution.', 'kovapoint-vtu'); ?>
                </p>

                <?php if ($wh_action_notice) : ?>
                    <div class="notice notice-<?php echo esc_attr($wh_action_notice['type']); ?>" style="margin: 0 0 14px; padding: 10px 14px;">
                        <p style="margin: 0; font-weight: 600;"><?php echo esc_html($wh_action_notice['message']); ?></p>
                    </div>
                <?php endif; ?>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 16px;">
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;">
                        <div style="font-size:11px;color:#64748b;font-weight:700;text-transform:uppercase;"><?php echo esc_html__('Total Logged', 'kovapoint-vtu'); ?></div>
                        <div style="font-size:20px;font-weight:800;color:#0f172a;"><?php echo esc_html((string) $wh_counts['total']); ?></div>
                    </div>
                    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:10px 12px;">
                        <div style="font-size:11px;color:#15803d;font-weight:700;text-transform:uppercase;"><?php echo esc_html__('Processed', 'kovapoint-vtu'); ?></div>
                        <div style="font-size:20px;font-weight:800;color:#15803d;"><?php echo esc_html((string) $wh_counts['processed']); ?></div>
                    </div>
                    <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:10px 12px;">
                        <div style="font-size:11px;color:#b45309;font-weight:700;text-transform:uppercase;"><?php echo esc_html__('Needs Attention', 'kovapoint-vtu'); ?></div>
                        <div style="font-size:20px;font-weight:800;color:#b45309;"><?php echo esc_html((string) $wh_counts['actionable']); ?></div>
                    </div>
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;">
                        <div style="font-size:11px;color:#64748b;font-weight:700;text-transform:uppercase;"><?php echo esc_html__('Ignored Events', 'kovapoint-vtu'); ?></div>
                        <div style="font-size:20px;font-weight:800;color:#475569;"><?php echo esc_html((string) $wh_counts['ignored']); ?></div>
                    </div>
                </div>

                <form method="post" action="" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;margin-bottom:16px;">
                    <?php wp_nonce_field('kovapoint_webhook_recovery_verify', '_kovapoint_wh_nonce'); ?>
                    <input type="hidden" name="kovapoint_wh_action" value="reconcile_checkout" />
                    <strong style="font-size:12px;color:#0f172a;"><?php echo esc_html__('Verify Missing Checkout:', 'kovapoint-vtu'); ?></strong>
                    <select name="reconcile_gateway" required style="font-size:12px;">
                        <option value="paystack">Paystack</option>
                        <option value="flutterwave">Flutterwave</option>
                        <option value="monnify">Monnify</option>
                        <option value="payvessel">PayVessel</option>
                    </select>
                    <input type="text" name="reconcile_reference" required placeholder="Checkout reference" style="font-size:12px;min-width:190px;" />
                    <input type="email" name="reconcile_email" placeholder="Customer email check (optional)" style="font-size:12px;min-width:190px;" />
                    <button type="submit" class="button button-secondary" style="font-size:12px;"><?php echo esc_html__('Verify & Credit Idempotently', 'kovapoint-vtu'); ?></button>
                </form>

                <div style="overflow-x:auto;">
                    <table class="widefat striped" style="font-size:12px;">
                        <thead>
                            <tr>
                                <th><?php echo esc_html__('ID / Gateway', 'kovapoint-vtu'); ?></th>
                                <th><?php echo esc_html__('Reference & Event', 'kovapoint-vtu'); ?></th>
                                <th><?php echo esc_html__('Amount & Acct', 'kovapoint-vtu'); ?></th>
                                <th><?php echo esc_html__('Resolved Customer', 'kovapoint-vtu'); ?></th>
                                <th><?php echo esc_html__('Status', 'kovapoint-vtu'); ?></th>
                                <th style="text-align:right;"><?php echo esc_html__('Actions', 'kovapoint-vtu'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($wh_logs)) : ?>
                                <tr><td colspan="6" style="text-align:center;color:#64748b;padding:18px;"><?php echo esc_html__('No payment webhooks logged yet.', 'kovapoint-vtu'); ?></td></tr>
                            <?php else : ?>
                                <?php foreach ($wh_logs as $wlog) :
                                    $r_user     = ! empty($wlog->resolved_user_id) ? get_userdata((int) $wlog->resolved_user_id) : false;
                                    $can_replay = ('processed' !== $wlog->status && 'ignored' !== $wlog->status && (float) $wlog->amount > 0);
                                    ?>
                                    <tr>
                                        <td>
                                            <strong>#<?php echo esc_html((string) $wlog->id); ?> &middot; <?php echo esc_html(strtoupper((string) $wlog->provider)); ?></strong>
                                            <div style="font-size:10.5px;color:#64748b;font-family:monospace;"><?php echo esc_html((string) ($wlog->ip_address ?: '—')); ?></div>
                                        </td>
                                        <td>
                                            <div><strong><?php echo esc_html((string) ($wlog->event_type ?: '—')); ?></strong></div>
                                            <code style="font-size:11px;word-break:break-all;"><?php echo esc_html((string) $wlog->event_reference); ?></code>
                                            <?php if (! empty($wlog->error_message)) : ?>
                                                <div style="font-size:10.5px;color:#b91c1c;margin-top:2px;"><?php echo esc_html((string) $wlog->error_message); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong>&#8358;<?php echo esc_html(number_format((float) $wlog->amount, 2)); ?></strong>
                                            <?php if (! empty($wlog->account_number)) : ?>
                                                <div style="font-size:11px;font-family:monospace;color:#475569;"><?php echo esc_html((string) $wlog->account_number); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($r_user) : ?>
                                                <strong><?php echo esc_html($r_user->display_name); ?></strong>
                                                <div style="font-size:10.5px;color:#475569;"><?php echo esc_html($r_user->user_email); ?> (#<?php echo esc_html((string) $r_user->ID); ?>)</div>
                                            <?php else : ?>
                                                <span style="color:#94a3b8;"><?php echo esc_html__('Unassigned', 'kovapoint-vtu'); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?php echo esc_html((string) $wlog->status); ?></strong>
                                            <div style="font-size:10.5px;color:#64748b;"><?php echo esc_html((string) $wlog->created_at); ?></div>
                                        </td>
                                        <td style="text-align:right;">
                                            <details style="display:inline-block;text-align:left;margin-right:4px;">
                                                <summary style="cursor:pointer;font-size:11px;color:#0f172a;font-weight:600;"><?php echo esc_html__('Payload', 'kovapoint-vtu'); ?></summary>
                                                <pre style="max-width:340px;max-height:180px;overflow:auto;background:#0f172a;color:#6ee7b7;padding:8px;border-radius:6px;font-size:10px;white-space:pre-wrap;word-break:break-all;"><?php echo esc_html((string) $wlog->payload); ?></pre>
                                            </details>
                                            <?php if ($can_replay) : ?>
                                                <form method="post" action="" style="display:inline-flex;gap:4px;align-items:center;">
                                                    <?php wp_nonce_field('kovapoint_webhook_recovery_verify', '_kovapoint_wh_nonce'); ?>
                                                    <input type="hidden" name="kovapoint_wh_action" value="replay_webhook" />
                                                    <input type="hidden" name="webhook_log_id" value="<?php echo esc_attr((string) $wlog->id); ?>" />
                                                    <?php if ('user_not_found' === $wlog->status) : ?>
                                                        <input type="email" name="assign_user_email" placeholder="User email" style="width:130px;font-size:11px;" />
                                                    <?php endif; ?>
                                                    <button type="submit" class="button button-primary button-small" style="background:#0f7640;border-color:#0f7640;">
                                                        <?php echo esc_html__('Replay', 'kovapoint-vtu'); ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

