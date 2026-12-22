<?php
/**
 * KovaPoint Reseller Pricebook & Anti-Loss Protection Engine
 *
 * Provides granular retail price management, live wholesale catalog synchronization,
 * upstream price drift detection & alert notifications, hard Anti-Loss safeguards,
 * and hierarchical scoping by Service Types (Data, Airtime, Cable, Electricity, Exam PINs)
 * and Companies / Providers (MTN, Airtel, DStv, IKEDC, WAEC, etc.).
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Pricebook {

    /**
     * Initialize Pricebook hooks & admin notifications
     */
    public static function init() {
        add_action('admin_notices', array(__CLASS__, 'render_drift_alerts_notice'));
        add_action('admin_init', array(__CLASS__, 'handle_actions'));
        add_shortcode('kovapoint_pricing', array(__CLASS__, 'render_public_pricing_shortcode'));
    }

    /**
     * Determine authoritative active tier slug ('free', 'pro', or 'enterprise')
     *
     * @return string
     */
    public static function get_active_tier_slug() {
        if (class_exists('Kovapoint_License')) {
            return Kovapoint_License::get_verified_tier();
        }
        return 'free';
    }

    /**
     * Service type labels and icon identifiers, scoped by active tier
     */
    public static function get_service_types() {
        $all = array(
            'all'             => array('label' => __('All Services', 'kovapoint-vtu'), 'icon' => 'dashicons-grid-view'),
            'data'            => array('label' => __('Mobile Data', 'kovapoint-vtu'), 'icon' => 'dashicons-smartphone'),
            'airtime'         => array('label' => __('Airtime VTU', 'kovapoint-vtu'), 'icon' => 'dashicons-phone'),
            'cable_tv'        => array('label' => __('Cable TV', 'kovapoint-vtu'), 'icon' => 'dashicons-format-video'),
            'electricity'     => array('label' => __('Electricity', 'kovapoint-vtu'), 'icon' => 'dashicons-lightbulb'),
            'exam_pins'       => array('label' => __('Exam PINs', 'kovapoint-vtu'), 'icon' => 'dashicons-welcome-learn-more'),
            'card_printing'   => array('label' => __('Recharge / PIN Printing', 'kovapoint-vtu'), 'icon' => 'dashicons-printer'),
            'sms'             => array('label' => __('Bulk SMS', 'kovapoint-vtu'), 'icon' => 'dashicons-email-alt'),
            'smm'             => array('label' => __('SMM Boost', 'kovapoint-vtu'), 'icon' => 'dashicons-thumbs-up'),
            'kyc_services'    => array('label' => __('Identity & KYC', 'kovapoint-vtu'), 'icon' => 'dashicons-id-alt'),
            'virtual_numbers' => array('label' => __('Virtual / OTP Numbers', 'kovapoint-vtu'), 'icon' => 'dashicons-admin-site-alt3'),
        );

        return $all;
    }

    /**
     * Handle admin actions (Sync, Save Rules, Bulk Apply, Dismiss Drift)
     */
    public static function handle_actions() {
        if (! current_user_can('manage_options')) {
            return;
        }

        // 1. Dismiss Drift Alert
        if (isset($_GET['action']) && 'kovapoint_dismiss_drift' === $_GET['action'] && check_admin_referer('kovapoint_dismiss_drift_nonce')) {
            delete_option('kovapoint_price_drift_alerts');
            wp_safe_redirect(remove_query_arg(array('action', '_wpnonce')));
            exit;
        }

        // 2. Sync Wholesale Prices from KovaPoint API
        if (isset($_POST['kovapoint_sync_wholesale_prices']) && check_admin_referer('kovapoint_pricebook_verify')) {
            $sync_res = self::sync_catalog_and_detect_drift();
            set_transient('kovapoint_pricebook_flash_notice', array(
                'type'    => $sync_res['success'] ? 'success' : 'warning',
                'message' => $sync_res['message'],
            ), 30);
            wp_safe_redirect(admin_url('admin.php?page=kovapoint-pricebook'));
            exit;
        }

        // 3. Save Custom Pricebook Overrides (supports Standard Customers & Per-Package rules)
        if (isset($_POST['kovapoint_save_pricebook']) && check_admin_referer('kovapoint_pricebook_verify')) {
            $target_pkg      = sanitize_key($_POST['target_package'] ?? 'standard');
            if ('' === $target_pkg) {
                $target_pkg = 'standard';
            }

            $submitted_rules = array();
            if (! empty($_POST['price_rules_json'])) {
                $raw_json      = sanitize_textarea_field(wp_unslash((string) $_POST['price_rules_json']));
                $decoded_rules = json_decode($raw_json, true);
                if (is_array($decoded_rules)) {
                    $submitted_rules = $decoded_rules;
                }
            } elseif (isset($_POST['price_rules']) && is_array($_POST['price_rules'])) {
                $submitted_rules = map_deep(wp_unslash($_POST['price_rules']), 'sanitize_text_field');
            }

            if ('standard' === $target_pkg) {
                $existing_rules = get_option('kovapoint_pricebook_rules', array());
                foreach ($submitted_rules as $key => $rule) {
                    if (! is_array($rule)) {
                        continue;
                    }
                    $clean_key = sanitize_key($key);
                    if ('' === $clean_key) {
                        continue;
                    }
                    $type   = sanitize_text_field($rule['type'] ?? 'global');
                    $val    = floatval($rule['value'] ?? 0);
                    $active = ! empty($rule['active']) ? 1 : 0;

                    $existing_rules[$clean_key] = array(
                        'markup_type'  => in_array($type, array('global', 'fixed', 'percent', 'manual'), true) ? $type : 'global',
                        'markup_value' => max(0, $val),
                        'is_active'    => $active,
                    );
                }
                update_option('kovapoint_pricebook_rules', $existing_rules);
            } else {
                $pkg_all   = get_option('kovapoint_package_pricebook_rules', array());
                $pkg_rules = isset($pkg_all[$target_pkg]) && is_array($pkg_all[$target_pkg]) ? $pkg_all[$target_pkg] : array();
                foreach ($submitted_rules as $key => $rule) {
                    if (! is_array($rule)) {
                        continue;
                    }
                    $clean_key = sanitize_key($key);
                    if ('' === $clean_key) {
                        continue;
                    }
                    $type   = sanitize_text_field($rule['type'] ?? 'inherit');
                    $val    = floatval($rule['value'] ?? 0);
                    $active = ! empty($rule['active']) ? 1 : 0;

                    $pkg_rules[$clean_key] = array(
                        'markup_type'  => in_array($type, array('inherit', 'fixed', 'percent', 'manual', 'discount_percent'), true) ? $type : 'inherit',
                        'markup_value' => max(0, $val),
                        'is_active'    => $active,
                    );
                }
                $pkg_all[$target_pkg] = $pkg_rules;
                update_option('kovapoint_package_pricebook_rules', $pkg_all);
            }

            // Also save Anti-Loss global preferences
            $antiloss_buffer = max(0, floatval($_POST['kovapoint_antiloss_buffer'] ?? 5.0));
            $auto_preserve   = ! empty($_POST['kovapoint_auto_preserve_margin']) ? 1 : 0;
            update_option('kovapoint_antiloss_buffer', $antiloss_buffer);
            update_option('kovapoint_auto_preserve_margin', $auto_preserve);

            set_transient('kovapoint_pricebook_flash_notice', array(
                'type'    => 'success',
                'message' => 'standard' === $target_pkg
                    ? __('Standard Customer pricebook rules and Anti-Loss safeguards saved successfully.', 'kovapoint-vtu')
                    /* translators: %s: value (Pricebook overrides saved for package [%s].) */
                    : sprintf(__('Pricebook overrides saved for package [%s].', 'kovapoint-vtu'), strtoupper($target_pkg)),
            ), 30);
            $redir = 'standard' === $target_pkg
                ? admin_url('admin.php?page=kovapoint-pricebook')
                : admin_url('admin.php?page=kovapoint-pricebook&package=' . rawurlencode($target_pkg));
            wp_safe_redirect($redir);
            exit;
        }

        // 4. Bulk Apply Markup (supports Standard Customers, Single Package, or All Packages)
        if (isset($_POST['kovapoint_bulk_apply_markup']) && check_admin_referer('kovapoint_pricebook_verify')) {
            $bulk_pkg   = sanitize_key($_POST['bulk_package'] ?? ($_POST['target_package'] ?? 'standard'));
            if ('' === $bulk_pkg) {
                $bulk_pkg = 'standard';
            }
            $scope      = sanitize_text_field(wp_unslash($_POST['bulk_scope'] ?? 'all'));
            $type       = sanitize_text_field(wp_unslash($_POST['bulk_type'] ?? 'fixed'));
            $val        = max(0, floatval($_POST['bulk_value'] ?? 30));
            $all_items  = self::get_all_master_items();
            $matched    = 0;

            $matched_keys = array();
            foreach ($all_items as $item) {
                $match = false;

                if ('all' === $scope) {
                    $match = true;
                } elseif ('data_all' === $scope && 'data' === $item['service_type']) {
                    $match = true;
                } elseif ('data_mtn_sme' === $scope && 'data' === $item['service_type'] && 'mtn' === $item['company'] && 'sme' === $item['category']) {
                    $match = true;
                } elseif ('data_mtn_corp' === $scope && 'data' === $item['service_type'] && 'mtn' === $item['company'] && 'corporate' === $item['category']) {
                    $match = true;
                } elseif ('data_airtel_sme' === $scope && 'data' === $item['service_type'] && 'airtel' === $item['company'] && 'sme' === $item['category']) {
                    $match = true;
                } elseif ('data_airtel_corp' === $scope && 'data' === $item['service_type'] && 'airtel' === $item['company'] && 'corporate' === $item['category']) {
                    $match = true;
                } elseif ('data_glo' === $scope && 'data' === $item['service_type'] && 'glo' === $item['company']) {
                    $match = true;
                } elseif ('data_9mobile' === $scope && 'data' === $item['service_type'] && '9mobile' === $item['company']) {
                    $match = true;
                } elseif ('airtime_all' === $scope && 'airtime' === $item['service_type']) {
                    $match = true;
                } elseif ('cable_all' === $scope && 'cable_tv' === $item['service_type']) {
                    $match = true;
                } elseif ('cable_dstv' === $scope && 'cable_tv' === $item['service_type'] && 'dstv' === $item['company']) {
                    $match = true;
                } elseif ('cable_gotv' === $scope && 'cable_tv' === $item['service_type'] && 'gotv' === $item['company']) {
                    $match = true;
                } elseif ('cable_startimes' === $scope && 'cable_tv' === $item['service_type'] && 'startimes' === $item['company']) {
                    $match = true;
                } elseif ('electricity_all' === $scope && 'electricity' === $item['service_type']) {
                    $match = true;
                } elseif ('exam_all' === $scope && 'exam_pins' === $item['service_type']) {
                    $match = true;
                }

                if ($match) {
                    $matched++;
                    $matched_keys[] = $item['key'];
                }
            }

            if ('standard' === $bulk_pkg) {
                $curr_rules = get_option('kovapoint_pricebook_rules', array());
                $std_type   = in_array($type, array('fixed', 'percent', 'manual'), true) ? $type : 'fixed';
                foreach ($matched_keys as $mk) {
                    $curr_rules[$mk] = array(
                        'markup_type'  => $std_type,
                        'markup_value' => $val,
                        'is_active'    => isset($curr_rules[$mk]['is_active']) ? $curr_rules[$mk]['is_active'] : 1,
                    );
                }
                update_option('kovapoint_pricebook_rules', $curr_rules);
                $redir_pkg = 'standard';
            } else {
                $pkg_all     = get_option('kovapoint_package_pricebook_rules', array());
                $pkg_type    = in_array($type, array('fixed', 'percent', 'manual', 'discount_percent', 'inherit'), true) ? $type : 'fixed';
                $target_list = array();
                if ('all_packages' === $bulk_pkg && class_exists('Kovapoint_Pro_Growth')) {
                    $target_list = array_keys(Kovapoint_Pro_Growth::get_tiers());
                } else {
                    $target_list = array($bulk_pkg);
                }
                foreach ($target_list as $pslug) {
                    if (! isset($pkg_all[$pslug]) || ! is_array($pkg_all[$pslug])) {
                        $pkg_all[$pslug] = array();
                    }
                    foreach ($matched_keys as $mk) {
                        $pkg_all[$pslug][$mk] = array(
                            'markup_type'  => $pkg_type,
                            'markup_value' => $val,
                            'is_active'    => isset($pkg_all[$pslug][$mk]['is_active']) ? $pkg_all[$pslug][$mk]['is_active'] : 1,
                        );
                    }
                }
                update_option('kovapoint_package_pricebook_rules', $pkg_all);
                $redir_pkg = ('all_packages' === $bulk_pkg && ! empty($target_list)) ? $target_list[0] : $bulk_pkg;
            }

            set_transient('kovapoint_pricebook_flash_notice', array(
                'type'    => 'success',
                /* translators: 1: count/number, 2: value 2, 3: value 3 (Bulk margin applied successfully to %1$d items (%2$s / %3$s).) */
                'message' => sprintf(__('Bulk margin applied successfully to %1$d items (%2$s / %3$s).', 'kovapoint-vtu'), $matched, strtoupper($bulk_pkg), strtoupper(str_replace('_', ' ', $scope))),
            ), 30);
            $redir = 'standard' === $redir_pkg
                ? admin_url('admin.php?page=kovapoint-pricebook')
                : admin_url('admin.php?page=kovapoint-pricebook&package=' . rawurlencode($redir_pkg));
            wp_safe_redirect($redir);
            exit;
        }
    }

    /**
     * Display Wholesale Price Drift Alert Notice across WP Admin
     */
    public static function render_drift_alerts_notice() {
        $alerts = get_option('kovapoint_price_drift_alerts', array());
        if (empty($alerts) || ! is_array($alerts)) {
            return;
        }

        $count = count($alerts);
        $dismiss_url = wp_nonce_url(add_query_arg('action', 'kovapoint_dismiss_drift'), 'kovapoint_dismiss_drift_nonce');
        ?>
        <div class="notice notice-warning is-dismissible" style="border-left-color: #f59e0b; padding: 14px 18px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h3 style="margin: 0 0 4px; color: #b45309; font-size: 15px; display: flex; align-items: center; gap: 6px;">
                        <span class="dashicons dashicons-warning" style="font-size: 20px;"></span>
                        <?php
                        /* translators: %d: count/number (Upstream Wholesale Price Increase Detected (%d Plans Affected)) */
                        printf(esc_html__('Upstream Wholesale Price Increase Detected (%d Plans Affected)', 'kovapoint-vtu'), absint($count)); ?>
                    </h3>
                    <p style="margin: 0; color: #334155; font-size: 13px;">
                        <?php echo esc_html__('KovaPoint central wholesale rates increased for one or more services. Your Anti-Loss Shield automatically locked and protected your selling prices so you never vend at a loss.', 'kovapoint-vtu'); ?>
                    </p>
                </div>
                <div style="display: flex; gap: 8px;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pricebook')); ?>" class="button button-primary" style="background: #b45309; border-color: #b45309;">
                        <?php echo esc_html__('Review Pricebook', 'kovapoint-vtu'); ?> &rarr;
                    </a>
                    <a href="<?php echo esc_url($dismiss_url); ?>" class="button button-secondary">
                        <?php echo esc_html__('Dismiss Notice', 'kovapoint-vtu'); ?>
                    </a>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Synchronize wholesale catalog from KovaPoint API and detect price drift
     *
     * @return array Result message & count.
     */
    public static function sync_catalog_and_detect_drift() {
        $client = kovapoint_api();
        $res = $client->get_services(true);

        if (! $res['success'] || empty($res['data'])) {
            $detail = ! empty($res['message']) ? sanitize_text_field((string) $res['message']) : '';
            return array(
                'success' => false,
                'message' => '' !== $detail
                    /* translators: %s: error detail returned by KovaPoint API */
                    ? sprintf(__('Unable to sync wholesale catalog (%s). Using resilient cached catalog.', 'kovapoint-vtu'), $detail)
                    : __('Unable to reach KovaPoint API. Using resilient cached catalog.', 'kovapoint-vtu'),
            );
        }

        $previous_costs = get_option('kovapoint_wholesale_costs_history', array());
        $new_costs      = array();
        $drift_alerts   = array();

        foreach ($res['data'] as $service) {
            $s_code = $service['code'] ?? '';
            $s_name = $service['name'] ?? '';
            $s_type = $service['service_type'] ?? '';

            if (! empty($service['variations'])) {
                foreach ($service['variations'] as $v) {
                    $meta = self::detect_metadata($s_code, $s_name, $s_type, $v['product_code'] ?? '', $v['name'] ?? '');
                    if (! self::is_service_type_allowed_for_tier($meta['service_type'])) {
                        continue;
                    }

                    $code = sanitize_key($v['product_code'] ?? ($v['id'] ?? ''));
                    if (empty($code)) {
                        continue;
                    }

                    $cost = floatval($v['price'] ?? 0);
                    $new_costs[$code] = $cost;

                    // Check for price drift increase
                    if (isset($previous_costs[$code])) {
                        $old_cost = floatval($previous_costs[$code]);
                        if ($cost > $old_cost) {
                            $diff = round($cost - $old_cost, 2);
                            $drift_alerts[$code] = array(
                                'name'      => sanitize_text_field($v['name'] ?? $code),
                                'old_cost'  => $old_cost,
                                'new_cost'  => $cost,
                                'diff'      => $diff,
                                'timestamp' => current_time('mysql'),
                            );
                        }
                    }
                }
            }
        }

        // Update history
        update_option('kovapoint_wholesale_costs_history', $new_costs);

        // Store alerts if drift occurred
        if (! empty($drift_alerts)) {
            $existing_alerts = get_option('kovapoint_price_drift_alerts', array());
            $merged_alerts   = array_merge($existing_alerts, $drift_alerts);
            update_option('kovapoint_price_drift_alerts', $merged_alerts);
        }

        // Cache live catalog
        set_transient('kovapoint_services_catalog', $res['data'], 12 * HOUR_IN_SECONDS);

        $drift_count = count($drift_alerts);
        $msg = $drift_count > 0
            /* translators: %d: count/number (Catalog synced successfully! Warning: %d item(s) had upstream ...) */
            ? sprintf(__('Catalog synced successfully! Warning: %d item(s) had upstream wholesale price increases and were flagged for review.', 'kovapoint-vtu'), $drift_count)
            : __('Catalog synced successfully! All wholesale prices are up to date with zero upstream price inflation.', 'kovapoint-vtu');

        return array(
            'success'     => true,
            'message'     => $msg,
            'drift_count' => $drift_count,
        );
    }

    /**
     * Check whether a normalized service type belongs in the current edition's Pricebook.
     *
     * Excludes reverse-payout or non-WP services (such as Airtime-to-Cash, Bulk SMS, SMM, KYC, scripts).
     *
     * @param string $service_type
     * @return bool
     */
    /**
     * Check whether a catalog service type may be configured in Pricebook.
     *
     * @param string $service_type Normalized service type slug.
     * @return bool
     */
    public static function is_service_type_allowed_for_tier($service_type) {
        return ! empty($service_type);
    }

    /**
     * Detect normalized metadata (Service Type, Company, Sub-Category, Labels) for any item
     *
     * @param string $service_code
     * @param string $service_name
     * @param string $service_type_raw
     * @param string $var_code
     * @param string $var_name
     * @return array
     */
    public static function detect_metadata($service_code, $service_name, $service_type_raw, $var_code, $var_name) {
        $s_code = strtolower(trim($service_code));
        $s_name = strtolower(trim($service_name));
        $v_code = strtolower(trim($var_code));
        $v_name = strtolower(trim($var_name));
        $s_type = strtolower(trim($service_type_raw));

        $combined = "{$s_code} {$s_name} {$v_code} {$v_name} {$s_type}";

        // 1. Service Type & Label (check specific/non-VTU types before generic 'airtime'/'data' substrings)
        $service_type = 'other';
        $service_type_label = __('Other', 'kovapoint-vtu');

        if (
            'airtime_to_cash' === $s_type
            || false !== strpos($combined, 'airtime_to_cash')
            || false !== strpos($combined, 'airtime to cash')
            || false !== strpos($combined, 'airtime_cash')
            || false !== strpos($combined, 'cash payout')
        ) {
            $service_type = 'airtime_to_cash';
            $service_type_label = __('Airtime to Cash', 'kovapoint-vtu');
        } elseif (in_array($s_type, array('data_pin', 'data_pins'), true) || false !== strpos($combined, 'data_pin') || false !== strpos($combined, 'data pin')) {
            $service_type = 'data_pin';
            $service_type_label = __('Data PINs', 'kovapoint-vtu');
        } elseif (in_array($s_type, array('card_printing', 'recharge_card', 'recharge_cards'), true) || false !== strpos($combined, 'recharge_card') || false !== strpos($combined, 'card_printing') || false !== strpos($combined, 'epin')) {
            $service_type = 'card_printing';
            $service_type_label = __('Card Printing', 'kovapoint-vtu');
        } elseif (in_array($s_type, array('cable_tv', 'cable', 'tv'), true) || false !== strpos($combined, 'cable') || false !== strpos($combined, 'dstv') || false !== strpos($combined, 'gotv') || false !== strpos($combined, 'startimes') || false !== strpos($combined, 'showmax')) {
            $service_type = 'cable_tv';
            $service_type_label = __('Cable TV', 'kovapoint-vtu');
        } elseif ('electricity' === $s_type || false !== strpos($combined, 'electric') || false !== strpos($combined, 'disco') || false !== strpos($combined, 'ikedc') || false !== strpos($combined, 'ekedc') || false !== strpos($combined, 'aedc') || false !== strpos($combined, 'ibedc') || false !== strpos($combined, 'phed') || false !== strpos($combined, 'eedc') || false !== strpos($combined, 'kedco') || false !== strpos($combined, 'jed')) {
            $service_type = 'electricity';
            $service_type_label = __('Electricity', 'kovapoint-vtu');
        } elseif (in_array($s_type, array('exam_pins', 'exam'), true) || false !== strpos($combined, 'exam') || false !== strpos($combined, 'waec') || false !== strpos($combined, 'neco') || false !== strpos($combined, 'jamb') || false !== strpos($combined, 'nabteb')) {
            $service_type = 'exam_pins';
            $service_type_label = __('Exam PINs', 'kovapoint-vtu');
        } elseif (in_array($s_type, array('sms', 'bulk_sms'), true) || false !== strpos($combined, 'bulk_sms') || false !== strpos($combined, 'sms_')) {
            $service_type = 'sms';
            $service_type_label = __('Bulk SMS', 'kovapoint-vtu');
        } elseif ('smm' === $s_type || false !== strpos($combined, 'smm_') || false !== strpos($combined, 'smm ')) {
            $service_type = 'smm';
            $service_type_label = __('SMM Boost', 'kovapoint-vtu');
        } elseif (
            in_array($s_type, array('nin_verification', 'bvn_verification', 'cac_services', 'cac_lookup', 'drivers_license', 'voters_card', 'passport_verify', 'tin_verify', 'credit_bureau'), true)
            || false !== strpos($combined, 'nin_') || false !== strpos($combined, 'bvn_') || false !== strpos($combined, 'cac_')
            || false !== strpos($combined, 'frsc') || false !== strpos($combined, 'voter') || false !== strpos($combined, 'passport')
            || false !== strpos($combined, 'credit_score') || false !== strpos($combined, 'credit bureau')
        ) {
            $service_type = 'kyc_services';
            $service_type_label = __('Identity & KYC', 'kovapoint-vtu');
        } elseif (
            in_array($s_type, array('otp_numbers', 'permanent_numbers'), true)
            || false !== strpos($combined, 'vnum_') || false !== strpos($combined, 'otp_') || false !== strpos($combined, 'virtual number')
        ) {
            $service_type = 'virtual_numbers';
            $service_type_label = __('Virtual / OTP Numbers', 'kovapoint-vtu');
        } elseif ('airtime' === $s_type || false !== strpos($combined, 'airtime') || false !== strpos($combined, 'vtu')) {
            $service_type = 'airtime';
            $service_type_label = __('Airtime VTU', 'kovapoint-vtu');
        } elseif (in_array($s_type, array('', 'data', 'mobile_data', 'data_sme', 'data_cg', 'data_direct'), true) || false !== strpos($combined, 'data')) {
            $service_type = 'data';
            $service_type_label = __('Mobile Data', 'kovapoint-vtu');
        }

        // 2. Company / Provider & Label
        $company = 'other';
        $company_label = 'Other';

        if (false !== strpos($combined, 'mtn')) {
            $company = 'mtn';
            $company_label = 'MTN';
        } elseif (false !== strpos($combined, 'airtel')) {
            $company = 'airtel';
            $company_label = 'Airtel';
        } elseif (false !== strpos($combined, 'glo') && false === strpos($combined, 'global')) {
            $company = 'glo';
            $company_label = 'Glo';
        } elseif (false !== strpos($combined, '9mobile') || false !== strpos($combined, 'etisalat')) {
            $company = '9mobile';
            $company_label = '9mobile';
        } elseif (false !== strpos($combined, 'dstv')) {
            $company = 'dstv';
            $company_label = 'DStv';
        } elseif (false !== strpos($combined, 'gotv')) {
            $company = 'gotv';
            $company_label = 'GOtv';
        } elseif (false !== strpos($combined, 'startimes')) {
            $company = 'startimes';
            $company_label = 'StarTimes';
        } elseif (false !== strpos($combined, 'showmax')) {
            $company = 'showmax';
            $company_label = 'Showmax';
        } elseif (false !== strpos($combined, 'ikedc') || false !== strpos($combined, 'ikeja')) {
            $company = 'ikedc';
            $company_label = 'IKEDC (Ikeja Electric)';
        } elseif (false !== strpos($combined, 'ekedc') || false !== strpos($combined, 'eko')) {
            $company = 'ekedc';
            $company_label = 'EKEDC (Eko Electric)';
        } elseif (false !== strpos($combined, 'aedc') || false !== strpos($combined, 'abuja')) {
            $company = 'aedc';
            $company_label = 'AEDC (Abuja Electric)';
        } elseif (false !== strpos($combined, 'ibedc') || false !== strpos($combined, 'ibadan')) {
            $company = 'ibedc';
            $company_label = 'IBEDC (Ibadan Electric)';
        } elseif (false !== strpos($combined, 'phed') || false !== strpos($combined, 'port harcourt')) {
            $company = 'phed';
            $company_label = 'PHED (Port Harcourt)';
        } elseif (false !== strpos($combined, 'eedc') || false !== strpos($combined, 'enugu')) {
            $company = 'eedc';
            $company_label = 'EEDC (Enugu Electric)';
        } elseif (false !== strpos($combined, 'kedco') || false !== strpos($combined, 'kano')) {
            $company = 'kedco';
            $company_label = 'KEDCO (Kano Electric)';
        } elseif (false !== strpos($combined, 'jed') || false !== strpos($combined, 'jos')) {
            $company = 'jed';
            $company_label = 'JED (Jos Electric)';
        } elseif (false !== strpos($combined, 'waec')) {
            $company = 'waec';
            $company_label = 'WAEC';
        } elseif (false !== strpos($combined, 'neco')) {
            $company = 'neco';
            $company_label = 'NECO';
        } elseif (false !== strpos($combined, 'jamb')) {
            $company = 'jamb';
            $company_label = 'JAMB';
        } elseif (false !== strpos($combined, 'nabteb')) {
            $company = 'nabteb';
            $company_label = 'NABTEB';
        }

        // 3. Category / Sub-Type & Label
        $category = 'standard';
        $category_label = 'Standard';

        if ('data' === $service_type) {
            if (false !== strpos($combined, 'sme')) {
                $category = 'sme';
                $category_label = 'SME Data';
            } elseif (false !== strpos($combined, 'corporate') || false !== strpos($combined, 'cg')) {
                $category = 'corporate';
                $category_label = 'Corporate Gifting';
            } else {
                $category = 'direct';
                $category_label = 'Direct / Retail';
            }
        } elseif ('electricity' === $service_type) {
            if (false !== strpos($combined, 'postpaid')) {
                $category = 'postpaid';
                $category_label = 'Postpaid';
            } else {
                $category = 'prepaid';
                $category_label = 'Prepaid';
            }
        } elseif ('cable_tv' === $service_type) {
            if (false !== strpos($combined, 'monthly') || false !== strpos($combined, '1 month')) {
                $category = 'monthly';
                $category_label = 'Monthly';
            } elseif (false !== strpos($combined, 'quarterly') || false !== strpos($combined, '3 month')) {
                $category = 'quarterly';
                $category_label = 'Quarterly';
            } elseif (false !== strpos($combined, 'annual') || false !== strpos($combined, 'year')) {
                $category = 'annual';
                $category_label = 'Annual';
            } else {
                $category = 'bouquet';
                $category_label = 'Bouquet';
            }
        }

        // Scope Tag (e.g. DATA-SME-MTN or CABLE-DSTV)
        $scope_tag = strtoupper($service_type);
        if ('data' === $service_type) {
            $scope_tag .= '-' . strtoupper($category) . '-' . strtoupper($company);
        } else {
            $scope_tag .= '-' . strtoupper($company);
        }

        return array(
            'service_type'       => $service_type,
            'service_type_label' => $service_type_label,
            'company'            => $company,
            'company_label'      => $company_label,
            'category'           => $category,
            'category_label'     => $category_label,
            'scope_tag'          => $scope_tag,
        );
    }

    /**
     * Get list of all master items across ALL services with wholesale rates, custom rules & anti-loss status.
     *
     * @param string $package_slug Target package ('standard' or Pro/Enterprise reseller package slug).
     * @return array
     */
    public static function get_all_master_items($package_slug = 'standard') {
        $all_items    = array();
        $rules        = get_option('kovapoint_pricebook_rules', array());
        $drift_alerts = get_option('kovapoint_price_drift_alerts', array());
        $min_buffer   = floatval(get_option('kovapoint_antiloss_buffer', 5.0));

        // 1. Attempt to fetch services catalog from transient, live API, or persistent backup
        $catalog = get_transient('kovapoint_services_catalog');
        if (false === $catalog) {
            $client = kovapoint_api();
            $res = $client->get_services();
            if (! empty($res['success']) && ! empty($res['data'])) {
                $catalog = $res['data'];
                set_transient('kovapoint_services_catalog', $catalog, 12 * HOUR_IN_SECONDS);
                update_option('kovapoint_services_catalog_backup', $catalog, false);
            } else {
                $backup = get_option('kovapoint_services_catalog_backup', null);
                if (! empty($backup) && is_array($backup)) {
                    $catalog = $backup;
                }
            }
        } elseif (! empty($catalog) && is_array($catalog)) {
            if (false === get_option('kovapoint_services_catalog_backup', false)) {
                update_option('kovapoint_services_catalog_backup', $catalog, false);
            }
        }

        $raw_items = array();

        if (! empty($catalog) && is_array($catalog)) {
            foreach ($catalog as $service) {
                $s_code = $service['code'] ?? '';
                $s_name = $service['name'] ?? '';
                $s_type = $service['service_type'] ?? '';

                if (! empty($service['variations']) && is_array($service['variations'])) {
                    foreach ($service['variations'] as $v) {
                        $key = sanitize_key($v['product_code'] ?? ($v['id'] ?? ''));
                        if (empty($key)) {
                            continue;
                        }

                        $meta = self::detect_metadata($s_code, $s_name, $s_type, $v['product_code'] ?? '', $v['name'] ?? '');

                        $raw_items[] = array(
                            'key'          => $key,
                            'name'         => $v['name'] ?? '',
                            'meta'         => $meta,
                            'validity'     => $v['validity'] ?? ($meta['service_type'] === 'data' ? '30 Days' : 'Instant'),
                            'wholesale'    => floatval($v['price'] ?? 0),
                        );
                    }
                }
            }
        }

        // If catalog is empty or missing tier-allowed service types (e.g. sms/smm before hub DB sync), backfill from standard fallbacks
        if (empty($raw_items)) {
            $raw_items = self::get_standard_fallback_items();
        } else {
            $present_types = array();
            foreach ($raw_items as $raw) {
                $t = $raw['meta']['service_type'] ?? 'other';
                $present_types[$t] = true;
            }
            foreach (self::get_standard_fallback_items() as $fb) {
                $fb_type = $fb['meta']['service_type'] ?? 'other';
                if (empty($present_types[$fb_type]) && in_array($fb_type, array('sms', 'smm'), true)) {
                    $raw_items[] = $fb;
                }
            }
        }

        // Filter master items by active plugin tier capabilities
        $raw_items = array_values(array_filter($raw_items, function ($raw) {
            return self::is_service_type_allowed_for_tier($raw['meta']['service_type'] ?? 'other');
        }));

        // Apply rules & anti-loss protection
        $global_type = get_option('kovapoint_markup_type', 'fixed');
        $global_val  = floatval(get_option('kovapoint_markup_value', 30));

        foreach ($raw_items as $raw) {
            $key     = $raw['key'];
            $meta    = $raw['meta'];
            $ws_cost = $raw['wholesale'];

            $std_calc = ('standard' !== $package_slug)
                ? Kovapoint_Vending::compute_retail_breakdown($ws_cost, $meta['service_type'], $key, 'standard')
                : null;
            $calc = Kovapoint_Vending::compute_retail_breakdown($ws_cost, $meta['service_type'], $key, $package_slug);
            $rule_type             = $calc['markup_type'];
            $rule_val              = $calc['markup_value'];
            $is_active             = $calc['is_active'];
            $is_antiloss_triggered = $calc['antiloss_triggered'];
            $final_retail          = $calc['retail'];

            $profit = round($final_retail - $ws_cost, 2);
            $profit_pct = $ws_cost > 0 ? round(($profit / $ws_cost) * 100, 1) : 0;

            $has_drift = isset($drift_alerts[$key]);
            $drift_info = $has_drift ? $drift_alerts[$key] : null;

            $all_items[] = array(
                'key'                => $key,
                'name'               => $raw['name'],
                'service_type'       => $meta['service_type'],
                'service_type_label' => $meta['service_type_label'],
                'company'            => $meta['company'],
                'company_label'      => $meta['company_label'],
                'category'           => $meta['category'],
                'category_label'     => $meta['category_label'],
                'scope_tag'          => $meta['scope_tag'],
                'validity'           => $raw['validity'],
                'wholesale_cost'     => $ws_cost,
                'std_retail_price'   => $std_calc ? $std_calc['retail'] : $final_retail,
                'markup_type'        => $rule_type,
                'markup_value'       => $rule_val,
                'retail_price'       => $final_retail,
                'profit'             => $profit,
                'profit_percent'     => $profit_pct,
                'is_active'          => $is_active,
                'is_antiloss_active' => $is_antiloss_triggered,
                'has_drift'          => $has_drift,
                'drift_info'         => $drift_info,
            );
        }

        return $all_items;
    }

    /**
     * Fallback full-catalog items when offline or awaiting initial sync
     *
     * @return array
     */
    public static function get_standard_fallback_items() {
        $raw = array();

        // 1. Data Bundles
        $data_defs = array(
            'mtn' => array(
                'sme' => array(
                    array('500MB', 145.00), array('1.0GB', 270.00), array('2.0GB', 540.00), array('3.0GB', 810.00), array('5.0GB', 1350.00), array('10.0GB', 2700.00),
                ),
                'corporate' => array(
                    array('1.0GB', 285.00), array('2.0GB', 570.00), array('5.0GB', 1425.00), array('10.0GB', 2850.00),
                ),
                'direct' => array(
                    array('1.5GB', 1150.00), array('2.0GB', 1450.00), array('4.5GB', 2400.00), array('10.0GB', 4800.00),
                ),
            ),
            'airtel' => array(
                'sme' => array(
                    array('500MB', 150.00), array('1.0GB', 275.00), array('2.0GB', 550.00), array('5.0GB', 1375.00),
                ),
                'corporate' => array(
                    array('1.0GB', 285.00), array('2.0GB', 570.00), array('5.0GB', 1425.00), array('10.0GB', 2850.00),
                ),
                'direct' => array(
                    array('1.5GB', 1150.00), array('3.0GB', 1950.00), array('10.0GB', 4800.00),
                ),
            ),
            'glo' => array(
                'sme' => array(
                    array('500MB', 145.00), array('1.0GB', 265.00), array('2.0GB', 530.00), array('5.0GB', 1325.00),
                ),
                'corporate' => array(
                    array('1.0GB', 275.00), array('2.0GB', 550.00), array('5.0GB', 1375.00),
                ),
            ),
            '9mobile' => array(
                'sme' => array(
                    array('500MB', 140.00), array('1.0GB', 250.00), array('2.0GB', 500.00), array('5.0GB', 1250.00),
                ),
                'corporate' => array(
                    array('1.0GB', 260.00), array('2.0GB', 520.00), array('5.0GB', 1300.00),
                ),
            ),
        );

        foreach ($data_defs as $net => $types) {
            foreach ($types as $type => $bundles) {
                foreach ($bundles as $b) {
                    $key = sanitize_key("{$net}_data_{$type}_" . str_replace('.', '_', strtolower($b[0])));
                    $name = sprintf('%s %s Data (%s)', strtoupper($net), strtoupper($type), $b[0]);
                    $meta = self::detect_metadata("{$net}_data_{$type}", $name, 'data', $key, $name);
                    $raw[] = array('key' => $key, 'name' => $name, 'meta' => $meta, 'validity' => '30 Days', 'wholesale' => $b[1]);
                }
            }
        }

        // 2. Airtime VTU
        $airtimes = array('mtn' => 'MTN Airtime VTU', 'airtel' => 'Airtel Airtime VTU', 'glo' => 'Glo Airtime VTU', '9mobile' => '9mobile Airtime VTU');
        foreach ($airtimes as $net => $aname) {
            $key = "airtime_{$net}";
            $meta = self::detect_metadata($key, $aname, 'airtime', $key, $aname);
            $raw[] = array('key' => $key, 'name' => "{$aname} (₦100 - ₦50,000 Custom Topup)", 'meta' => $meta, 'validity' => 'Instant', 'wholesale' => 97.50);
        }

        // 3. Cable TV
        $cables = array(
            'dstv' => array(
                array('DStv Padi', 3600.00), array('DStv Yanga', 5100.00), array('DStv Confam', 9300.00),
                array('DStv Compact', 15700.00), array('DStv Compact Plus', 25000.00), array('DStv Premium', 37000.00),
            ),
            'gotv' => array(
                array('GOtv Smallie Monthly', 1995.00), array('GOtv Jinja', 4095.00), array('GOtv Jolli', 6128.50),
                array('GOtv Max', 8925.00), array('GOtv Supa', 11970.00), array('GOtv Supa Plus', 15700.00),
            ),
            'startimes' => array(
                array('StarTimes Nova', 1700.00), array('StarTimes Basic', 3300.00), array('StarTimes Smart', 4200.00),
                array('StarTimes Classic', 5500.00), array('StarTimes Super', 8200.00),
            ),
        );

        foreach ($cables as $comp => $plans) {
            foreach ($plans as $p) {
                $key = sanitize_key("cable_{$comp}_" . strtolower(str_replace(' ', '_', $p[0])));
                $meta = self::detect_metadata("cable_{$comp}", $p[0], 'cable_tv', $key, $p[0]);
                $raw[] = array('key' => $key, 'name' => $p[0] . ' Bouquet', 'meta' => $meta, 'validity' => 'Monthly', 'wholesale' => $p[1]);
            }
        }

        // 4. Electricity DISCOs
        $discos = array(
            'ikedc' => 'IKEDC (Ikeja Electric)',
            'ekedc' => 'EKEDC (Eko Electric)',
            'aedc'  => 'AEDC (Abuja Electric)',
            'ibedc' => 'IBEDC (Ibadan Electric)',
            'phed'  => 'PHED (Port Harcourt Electric)',
            'eedc'  => 'EEDC (Enugu Electric)',
        );
        foreach ($discos as $code => $dname) {
            $key_pre = "electricity_{$code}_prepaid";
            $meta_pre = self::detect_metadata($key_pre, $dname, 'electricity', $key_pre, $dname . ' Prepaid');
            $raw[] = array('key' => $key_pre, 'name' => "{$dname} Prepaid Meter Token", 'meta' => $meta_pre, 'validity' => 'Instant Token', 'wholesale' => 1000.00);

            $key_post = "electricity_{$code}_postpaid";
            $meta_post = self::detect_metadata($key_post, $dname, 'electricity', $key_post, $dname . ' Postpaid');
            $raw[] = array('key' => $key_post, 'name' => "{$dname} Postpaid Bill Payment", 'meta' => $meta_post, 'validity' => 'Instant Receipt', 'wholesale' => 1000.00);
        }

        // 5. Educational Exam PINs
        $exams = array(
            array('waec', 'WAEC Result Checker e-PIN', 3500.00),
            array('neco', 'NECO Result Token', 1200.00),
            array('jamb', 'JAMB UTME Registration e-PIN', 4700.00),
            array('nabteb', 'NABTEB Result Checker e-PIN', 1100.00),
        );
        foreach ($exams as $e) {
            $key = "exam_{$e[0]}";
            $meta = self::detect_metadata($key, $e[1], 'exam_pins', $key, $e[1]);
            $raw[] = array('key' => $key, 'name' => $e[1], 'meta' => $meta, 'validity' => 'Digital PIN', 'wholesale' => $e[2]);
        }

        // 6. Enterprise Identity & KYC Services
        $kycs = array(
            array('nin_services', 'nin_standard_slip', 'Standard NIN Slip (Digital Download)', 'nin_verification', 300.00),
            array('nin_services', 'nin_premium_card', 'Premium NIMC Plastic Card Slip', 'nin_verification', 800.00),
            array('bvn_verification', 'bvn_standard_verify', 'Standard BVN Identity Validation', 'bvn_verification', 35.00),
            array('bvn_verification', 'bvn_full_details', 'Comprehensive BVN Bio-data & Photo', 'bvn_verification', 150.00),
            array('cac_services', 'cac_business_name', 'CAC Business Name Search (BN)', 'cac_services', 150.00),
            array('cac_services', 'cac_limited_company', 'CAC Limited Company Status (RC)', 'cac_services', 350.00),
            array('credit_bureau_kyc', 'frsc_driver_license', 'FRSC Driver License Verification', 'drivers_license', 180.00),
            array('credit_bureau_kyc', 'credit_score_crc', 'CRC Credit Risk Score Report', 'credit_bureau', 1100.00),
        );
        foreach ($kycs as $k) {
            $meta = self::detect_metadata($k[0], $k[2], $k[3], $k[1], $k[2]);
            $raw[] = array('key' => $k[1], 'name' => $k[2], 'meta' => $meta, 'validity' => 'Instant Verify', 'wholesale' => $k[4]);
        }

        // 7. Enterprise Virtual & Disposable OTP Numbers
        $vnums = array(
            array('vnum_otp_temp', 'otp_whatsapp', 'WhatsApp Disposable OTP Number', 'otp_numbers', '20 Mins Window', 350.00),
            array('vnum_otp_temp', 'otp_telegram', 'Telegram Disposable OTP Number', 'otp_numbers', '20 Mins Window', 300.00),
            array('vnum_otp_temp', 'otp_google', 'Google / Gmail OTP Number', 'otp_numbers', '20 Mins Window', 250.00),
            array('vnum_otp_temp', 'otp_openai', 'OpenAI / ChatGPT OTP Number', 'otp_numbers', '20 Mins Window', 400.00),
            array('vnum_permanent', 'vnum_perm_usa', 'USA Permanent Virtual Line (+1)', 'permanent_numbers', '30 Days Rental', 2000.00),
            array('vnum_permanent', 'vnum_perm_uk', 'UK Permanent Virtual Line (+44)', 'permanent_numbers', '30 Days Rental', 2400.00),
        );
        foreach ($vnums as $vn) {
            $meta = self::detect_metadata($vn[0], $vn[2], $vn[3], $vn[1], $vn[2]);
            $raw[] = array('key' => $vn[1], 'name' => $vn[2], 'meta' => $meta, 'validity' => $vn[4], 'wholesale' => $vn[5]);
        }

        // 8. Pro & Enterprise Bulk SMS Routes (per 160-char page)
        $sms_routes = array(
            array('sms_standard_gsm', 'Standard GSM Direct SMS Route (1 Page)', 2.00),
            array('sms_corporate_dnd', 'Corporate SMS Route (Active DND Override)', 2.80),
            array('sms_priority_otp', 'Priority OTP / Transactional SMS Route', 3.50),
        );
        foreach ($sms_routes as $sr) {
            $meta = self::detect_metadata('bulk_sms_corporate', $sr[1], 'sms', $sr[0], $sr[1]);
            $raw[] = array('key' => $sr[0], 'name' => $sr[1], 'meta' => $meta, 'validity' => 'Per Page / Recipient', 'wholesale' => $sr[2]);
        }

        // 9. Pro & Enterprise Social Media Marketing (SMM) Unit Plans
        $smm_plans = array(
            array('smm_tg_members', 'Telegram Channel & Group Members (per 1 unit)', 0.90),
            array('smm_ig_followers', 'Instagram High-Quality Followers (per 1 unit)', 1.35),
            array('smm_ig_likes', 'Instagram Post Likes & Engagement (per 1 unit)', 0.35),
            array('smm_tt_followers', 'TikTok Followers & Active Likes (per 1 unit)', 1.10),
            array('smm_yt_views', 'YouTube High-Retention Video Views (per 1 unit)', 1.90),
            array('smm_tw_followers', 'Twitter (X) Followers & Reposts (per 1 unit)', 1.50),
        );
        foreach ($smm_plans as $sm) {
            $meta = self::detect_metadata('smm_services', $sm[1], 'smm', $sm[0], $sm[1]);
            $raw[] = array('key' => $sm[0], 'name' => $sm[1], 'meta' => $meta, 'validity' => 'Instant Start', 'wholesale' => $sm[2]);
        }

        return $raw;
    }

    /**
     * Render the Pricebook & Anti-Loss Admin Screen with Hierarchical Scoping
     */
    public static function render_admin_screen() {
        $flash = get_transient('kovapoint_pricebook_flash_notice');
        if ($flash) {
            delete_transient('kovapoint_pricebook_flash_notice');
        }

        $has_packages = class_exists('Kovapoint_Pro_Growth');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab parameter.
        $cur_tab      = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'pricebook';
        if ('packages' === $cur_tab && ! $has_packages) {
            $cur_tab = 'pricebook';
        }

        $tiers = $has_packages ? Kovapoint_Pro_Growth::get_tiers() : array();
        include_once KOVAPOINT_VTU_DIR . 'includes/admin/partials/pricebook-admin.php';
        kovapoint_render_partial_pricebook_admin(get_defined_vars());
    }

    /**
     * Render Customer-Facing Public Pricing Table Shortcode [kovapoint_pricing]
     *
     * Supports attributes:
     * - service: 'data', 'airtime', 'cable_tv', 'electricity', 'exam_pins'
     * - company: 'mtn', 'airtel', 'glo', '9mobile', 'dstv', 'gotv', 'startimes', 'ikedc', 'waec'
     * - category: 'sme', 'corporate', 'direct'
     *
     * @param array $atts
     * @return string
     */
    public static function render_public_pricing_shortcode($atts) {
        $atts = shortcode_atts(array(
            'service'  => 'all',
            'company'  => 'all',
            'category' => 'all',
            'network'  => 'all', // backward compatibility
            'package'  => '',
        ), $atts, 'kovapoint_pricing');

        if ('all' !== $atts['network'] && 'all' === $atts['company']) {
            $atts['company'] = $atts['network'];
        }

        $has_packages = class_exists('Kovapoint_Pro_Growth');
        $tiers        = $has_packages ? Kovapoint_Pro_Growth::get_tiers() : array();
        $user_pkg     = is_user_logged_in() ? sanitize_key((string) get_user_meta(get_current_user_id(), 'kovapoint_reseller_tier', true)) : '';
        if ('' === $user_pkg || ! isset($tiers[$user_pkg])) {
            $user_pkg = 'standard';
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public rate table package selector.
        $get_pkg      = isset($_GET['kovapoint_pkg']) ? sanitize_key(wp_unslash($_GET['kovapoint_pkg'])) : '';
        $req_pkg      = sanitize_key($atts['package'] ?: $get_pkg);
        $selected_pkg = ($has_packages && '' !== $req_pkg && ('standard' === $req_pkg || isset($tiers[$req_pkg])))
            ? $req_pkg
            : $user_pkg;

        $items = self::get_all_master_items($selected_pkg);

        // Apply attribute filters
        if ('all' !== $atts['service']) {
            $items = array_filter($items, function ($i) use ($atts) {
                return $i['service_type'] === $atts['service'];
            });
        }
        if ('all' !== $atts['company']) {
            $items = array_filter($items, function ($i) use ($atts) {
                return $i['company'] === $atts['company'];
            });
        }
        if ('all' !== $atts['category']) {
            $items = array_filter($items, function ($i) use ($atts) {
                return $i['category'] === $atts['category'];
            });
        }

        $items = array_values(array_filter($items, function ($i) {
            return ! empty($i['is_active']);
        }));

        // Build available service filter tabs & per-package price lookup cleanly
        $service_tabs = array();
        foreach ($items as &$item) {
            $stype = (string) ($item['service_type'] ?? 'other');
            if (! isset($service_tabs[$stype])) {
                $service_tabs[$stype] = (string) ($item['service_type_label'] ?? ucfirst(str_replace('_', ' ', $stype)));
            }
            $pkg_prices = array('standard' => round((float) ($item['std_retail_price'] ?? $item['retail_price']), 2));
            if ($has_packages && ! empty($tiers)) {
                foreach (array_keys($tiers) as $tslug) {
                    if ($tslug === $selected_pkg) {
                        $pkg_prices[$tslug] = round((float) $item['retail_price'], 2);
                    } else {
                        $calc = Kovapoint_Vending::compute_retail_breakdown((float) ($item['wholesale_cost'] ?? 0), $stype, (string) $item['key'], $tslug);
                        $pkg_prices[$tslug] = round((float) $calc['retail'], 2);
                    }
                }
            }
            $item['_pkg_prices'] = $pkg_prices;
        }
        unset($item);

        $curr_sym = (string) get_option('kovapoint_currency_symbol', '₦');
        $uid_wrap = 'kp-pt-' . wp_rand(1000, 99999);

        ob_start();
        include_once KOVAPOINT_VTU_DIR . 'includes/public/partials/shortcode-pricing.php';
        kovapoint_render_partial_pricing(get_defined_vars());
        return ob_get_clean();
    }
}
