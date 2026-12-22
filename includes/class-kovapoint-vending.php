<?php
/**
 * KovaPoint Telecom & Vending Service Router
 *
 * Manages carrier network identification, wholesale-to-retail pricing markups,
 * and telecom service variation filtering.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Vending {

    /**
     * Network definitions with brand colors, codes, and carrier metadata
     *
     * @var array
     */
    protected static $networks = array(
        'mtn' => array(
            'name'         => 'MTN',
            'code'         => 'mtn',
            'airtime_code' => 'mtn_airtime',
            'data_code'    => 'mtn_data_sme',
            'color'        => '#FFCC00',
            'text_color'   => '#0F172A',
            'prefixes'     => array('0803', '0806', '0703', '0706', '0813', '0816', '0810', '0814', '0903', '0906', '0913', '0916'),
        ),
        'airtel' => array(
            'name'         => 'Airtel',
            'code'         => 'airtel',
            'airtime_code' => 'airtel_airtime',
            'data_code'    => 'airtel_data_sme',
            'color'        => '#E60000',
            'text_color'   => '#FFFFFF',
            'prefixes'     => array('0802', '0808', '0708', '0812', '0701', '0902', '0901', '0904', '0907', '0912'),
        ),
        'glo' => array(
            'name'         => 'Glo',
            'code'         => 'glo',
            'airtime_code' => 'glo_airtime',
            'data_code'    => 'glo_data_sme',
            'color'        => '#00843D',
            'text_color'   => '#FFFFFF',
            'prefixes'     => array('0805', '0807', '0705', '0815', '0811', '0905', '0915'),
        ),
        '9mobile' => array(
            'name'         => '9mobile',
            'code'         => '9mobile',
            'airtime_code' => '9mobile_airtime',
            'data_code'    => '9mobile_data_sme',
            'color'        => '#005B41',
            'text_color'   => '#FFFFFF',
            'prefixes'     => array('0809', '0817', '0818', '0909', '0908'),
        ),
    );

    /**
     * Get list of supported telecom networks
     *
     * @return array
     */
    public static function get_networks() {
        return self::$networks;
    }

    /**
     * Detect carrier network from Nigerian phone number
     *
     * @param string $phone Phone number (e.g. '08031234567' or '+234803...').
     * @return string Network key ('mtn', 'airtel', 'glo', '9mobile') or '' if unknown.
     */
    public static function detect_network($phone) {
        $clean = preg_replace('/\D/', '', $phone);

        // Normalize +234 or 234 to 0
        if (0 === strpos($clean, '234') && strlen($clean) >= 13) {
            $clean = '0' . substr($clean, 3);
        }

        if (strlen($clean) < 4) {
            return '';
        }

        $prefix = substr($clean, 0, 4);

        foreach (self::$networks as $key => $net) {
            if (in_array($prefix, $net['prefixes'], true)) {
                return $key;
            }
        }

        return '';
    }

    /**
     * Resolve effective package slug for runtime retail pricing ('standard' when guest/admin context).
     *
     * @param string|null $package_slug Explicit package slug or null for current user context.
     * @return string
     */
    public static function resolve_runtime_package_slug($package_slug = null) {
        if (null !== $package_slug) {
            $clean = sanitize_key((string) $package_slug);
            return '' !== $clean ? $clean : 'standard';
        }
        if ((! is_admin() || wp_doing_ajax()) && is_user_logged_in()) {
            $slug = sanitize_key((string) get_user_meta(get_current_user_id(), 'kovapoint_reseller_tier', true));
            if ('' !== $slug) {
                return $slug;
            }
        }
        return 'standard';
    }

    /**
     * Compute authoritative retail price and Anti-Loss status without duplicating markup logic.
     * Supports package-specific overrides and fallback package rules for Pro/Enterprise tiers.
     *
     * @param float       $wholesale_cost Upstream wholesale rate.
     * @param string      $service_type   Normalized service type slug.
     * @param string|null $item_key       Optional Pricebook item key.
     * @param string|null $package_slug   Optional target package slug ('standard' or reseller package slug).
     * @return array{retail: float, markup_type: string, markup_value: float, is_active: bool, antiloss_triggered: bool}
     */
    public static function compute_retail_breakdown($wholesale_cost, $service_type = 'data', $item_key = null, $package_slug = null) {
        $wholesale_cost = floatval($wholesale_cost);
        if ($wholesale_cost <= 0) {
            return array('retail' => 0.00, 'markup_type' => 'global', 'markup_value' => 0.0, 'is_active' => true, 'antiloss_triggered' => false);
        }

        $rules     = get_option('kovapoint_pricebook_rules', array());
        $rule      = ($item_key && isset($rules[$item_key]) && is_array($rules[$item_key])) ? $rules[$item_key] : null;
        $rule_type = $rule ? ($rule['markup_type'] ?? 'global') : 'global';
        $rule_val  = $rule ? floatval($rule['markup_value'] ?? 0) : 0.0;
        $is_active = $rule ? (bool) ($rule['is_active'] ?? 1) : true;
        $is_micro  = in_array($service_type, array('sms', 'smm'), true);

        $std_raw = 0.00;
        if ('manual' === $rule_type) {
            $std_raw = $rule_val;
        } elseif ('fixed' === $rule_type) {
            $std_raw = $wholesale_cost + $rule_val;
        } elseif ('percent' === $rule_type) {
            $std_raw = $wholesale_cost * (1 + ($rule_val / 100));
        } else {
            $global_type = get_option('kovapoint_markup_type', 'fixed');
            $global_val  = floatval(get_option('kovapoint_markup_value', 30));

            if ($is_micro && 'percent' !== $global_type) {
                // Micro per-unit pricing (SMS page / SMM unit): apply 20% default margin instead of flat +₦30/unit
                $std_raw = $wholesale_cost * 1.20;
            } elseif ('percent' === $global_type) {
                $std_raw = $wholesale_cost * (1 + ($global_val / 100));
            } else {
                $std_raw = $wholesale_cost + $global_val;
            }
        }

        $resolved_pkg = self::resolve_runtime_package_slug($package_slug);
        $raw_retail   = $std_raw;
        $out_type     = $rule_type;
        $out_val      = $rule_val;

        if ('standard' !== $resolved_pkg) {
            $pkg_rules_all = get_option('kovapoint_package_pricebook_rules', array());
            $pkg_rule      = ($item_key && isset($pkg_rules_all[$resolved_pkg][$item_key]) && is_array($pkg_rules_all[$resolved_pkg][$item_key]))
                ? $pkg_rules_all[$resolved_pkg][$item_key]
                : null;

            $out_type = $pkg_rule ? ($pkg_rule['markup_type'] ?? 'inherit') : 'inherit';
            $out_val  = $pkg_rule ? floatval($pkg_rule['markup_value'] ?? 0) : 0.0;
            if ($pkg_rule && isset($pkg_rule['is_active'])) {
                $is_active = (bool) $pkg_rule['is_active'];
            }

            if ('manual' === $out_type) {
                $raw_retail = $out_val;
            } elseif ('fixed' === $out_type) {
                $raw_retail = $wholesale_cost + $out_val;
            } elseif ('percent' === $out_type) {
                $raw_retail = $wholesale_cost * (1 + ($out_val / 100));
            } elseif ('discount_percent' === $out_type) {
                $raw_retail = $std_raw * max(0.0, 1 - ($out_val / 100.0));
            } else {
                // Inherit package default rule from saved packages catalog
                $out_type = 'inherit';
                $tiers    = class_exists('Kovapoint_Pro_Growth') ? Kovapoint_Pro_Growth::get_tiers() : get_option('kovapoint_reseller_tiers', array());
                $tier_cfg = (is_array($tiers) && isset($tiers[$resolved_pkg]) && is_array($tiers[$resolved_pkg])) ? $tiers[$resolved_pkg] : null;
                if ($tier_cfg) {
                    $def_type = sanitize_key((string) ($tier_cfg['markup_type'] ?? 'discount_percent'));
                    $def_val  = floatval($tier_cfg['markup_value'] ?? ($tier_cfg['discount_percent'] ?? 0));
                    if ('fixed' === $def_type) {
                        $raw_retail = $wholesale_cost + $def_val;
                    } elseif ('percent' === $def_type) {
                        $raw_retail = $wholesale_cost * (1 + ($def_val / 100));
                    } else {
                        $pct        = max(0.0, floatval($tier_cfg['discount_percent'] ?? $def_val));
                        $raw_retail = $std_raw * max(0.5, 1 - ($pct / 100.0));
                    }
                }
            }
        } else {
            $raw_retail = floatval(apply_filters('kovapoint_user_retail_price', $std_raw, $wholesale_cost, $service_type, $item_key));
        }

        $min_buffer = $is_micro
            ? max(0.05, round($wholesale_cost * 0.05, 2))
            : floatval(get_option('kovapoint_antiloss_buffer', 5.0));
        $floor_price = $wholesale_cost + $min_buffer;
        $triggered   = $raw_retail < $floor_price;
        $final       = round($triggered ? $floor_price : $raw_retail, 2);

        return array(
            'retail'             => $final,
            'markup_type'        => $out_type,
            'markup_value'       => $out_val,
            'is_active'          => $is_active,
            'antiloss_triggered' => $triggered,
        );
    }

    /**
     * Apply reseller custom markup margin to wholesale price with Anti-Loss protection
     *
     * @param float       $wholesale_cost Cost price from KovaPoint.
     * @param string      $service_type   Normalized service type slug.
     * @param string|null $item_key       Optional specific variation/product key.
     * @param string|null $package_slug   Optional target package slug.
     * @return float Retail price charged to customer (guaranteed above wholesale).
     */
    public static function calculate_retail_price($wholesale_cost, $service_type = 'data', $item_key = null, $package_slug = null) {
        $calc = self::compute_retail_breakdown($wholesale_cost, $service_type, $item_key, $package_slug);
        return $calc['retail'];
    }

    /**
     * Get telecom plans for a specific carrier, applying custom reseller markups
     *
     * @param string $network Carrier key ('mtn', 'airtel', 'glo', '9mobile').
     * @param string $category Data category ('all', 'sme', 'corporate', 'direct').
     * @return array List of variations with retail pricing.
     */
    public static function get_carrier_data_plans($network, $category = 'all') {
        $catalog_data = get_transient('kovapoint_services_catalog');

        if (false === $catalog_data) {
            $client = kovapoint_api();
            $catalog_res = $client->get_services();
            if ($catalog_res['success'] && ! empty($catalog_res['data'])) {
                $catalog_data = $catalog_res['data'];
                set_transient('kovapoint_services_catalog', $catalog_data, 12 * HOUR_IN_SECONDS);
            } else {
                $catalog_data = array();
            }
        }

        $plans = array();
        $rules = get_option('kovapoint_pricebook_rules', array());

        if (! empty($catalog_data)) {
            foreach ($catalog_data as $service) {
                $code = strtolower($service['code'] ?? '');
                $type = strtolower($service['service_type'] ?? '');
                $is_data_service = in_array($type, array('data', 'mobile_data', 'data_sme', 'data_cg', 'data_direct'), true)
                    || ('' === $type && false !== strpos($code, 'data') && false === strpos($code, 'pin'));
                if ($is_data_service && false !== strpos($code, $network)) {
                    if (! empty($service['variations'])) {
                        foreach ($service['variations'] as $v) {
                            $plan_key = sanitize_key($v['product_code'] ?? ($v['id'] ?? ''));

                            // Check active status toggle from Pricebook
                            if (isset($rules[$plan_key]['is_active']) && ! $rules[$plan_key]['is_active']) {
                                continue;
                            }

                            $wholesale = floatval($v['price'] ?? 0);
                            $retail    = self::calculate_retail_price($wholesale, 'data', $plan_key);

                            // Determine plan category
                            $v_name = strtolower($v['name'] ?? '');
                            $cat = 'direct';
                            if (false !== strpos($v_name, 'sme') || false !== strpos($code, 'sme')) {
                                $cat = 'sme';
                            } elseif (false !== strpos($v_name, 'corporate') || false !== strpos($v_name, 'cg')) {
                                $cat = 'corporate';
                            }

                            // Determine duration validity type
                            $validity_type = ! empty($v['validity_type']) ? strtolower($v['validity_type']) : 'monthly';
                            if (false !== strpos($v_name, '1 day') || false !== strpos($v_name, '2 day') || false !== strpos($v_name, 'daily')) {
                                $validity_type = 'daily';
                            } elseif (false !== strpos($v_name, '7 day') || false !== strpos($v_name, '14 day') || false !== strpos($v_name, 'weekly')) {
                                $validity_type = 'weekly';
                            }

                            // Category filter
                            if ('all' !== $category && $cat !== $category) {
                                continue;
                            }

                            $plans[] = array(
                                'id'             => $v['id'] ?? '',
                                'product_code'   => $v['product_code'] ?? '',
                                'service_code'   => $service['code'] ?? ($network . '-data'),
                                'name'           => $v['name'] ?? '',
                                'category'       => $cat,
                                'validity'       => $v['validity'] ?? '30 Days',
                                'validity_type'  => $validity_type,
                                'wholesale_cost' => $wholesale,
                                'retail_price'   => $retail,
                            );
                        }
                    }
                }
            }
        }

        // Standard production fallback bundles if catalog is not yet populated
        if (empty($plans)) {
            $plans = self::get_fallback_data_bundles($network, $category);
        }

        return $plans;
    }

    /**
     * Flush and refresh wholesale price catalog from central KovaPoint API
     *
     * @return array Result of API fetch.
     */
    public static function refresh_catalog_cache() {
        delete_transient('kovapoint_services_catalog');
        $client = kovapoint_api();
        $res = $client->get_services();
        if ($res['success'] && ! empty($res['data'])) {
            set_transient('kovapoint_services_catalog', $res['data'], 12 * HOUR_IN_SECONDS);
        }
        return $res;
    }

    /**
     * Resolve authoritative airtime service code & variation for a network from synced catalog.
     *
     * @param string $network Carrier key ('mtn', 'airtel', 'glo', '9mobile').
     * @return array{service_code: string, variation_id: int|null, product_code: string}
     */
    public static function get_carrier_airtime_info($network) {
        $network = strtolower(trim($network));
        $fallback_code = self::$networks[$network]['airtime_code'] ?? ($network . '_airtime');
        $catalog_data = get_transient('kovapoint_services_catalog');

        if (is_array($catalog_data)) {
            foreach ($catalog_data as $service) {
                $code = strtolower($service['code'] ?? '');
                $type = strtolower($service['service_type'] ?? '');
                $is_airtime_service = 'airtime' === $type
                    || ('' === $type && false !== strpos($code, 'airtime') && false === strpos($code, 'cash') && false === strpos($code, 'pin'));
                if ($is_airtime_service && false !== strpos($code, $network)) {
                    $first_var = ! empty($service['variations'][0]) ? $service['variations'][0] : null;
                    return array(
                        'service_code' => $service['code'] ?? $fallback_code,
                        'variation_id' => $first_var ? absint($first_var['id'] ?? 0) : null,
                        'product_code' => $first_var ? sanitize_text_field($first_var['product_code'] ?? '') : '',
                    );
                }
            }
        }

        return array(
            'service_code' => $fallback_code,
            'variation_id' => null,
            'product_code' => '',
        );
    }

    /**
     * Fallback standard bundles when offline or awaiting initial API handshake
     *
     * @param string $network Carrier key.
     * @param string $category Category filter.
     * @return array
     */
    protected static function get_fallback_data_bundles($network, $category = 'all') {
        $defaults = array(
            'mtn' => array(
                array('id' => 'mtn_500mb_sme', 'product_code' => '500', 'service_code' => 'mtn_data_sme', 'name' => 'MTN 500MB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 140),
                array('id' => 'mtn_1gb_sme', 'product_code' => '1000', 'service_code' => 'mtn_data_sme', 'name' => 'MTN 1.0GB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 280),
                array('id' => 'mtn_2gb_sme', 'product_code' => '2000', 'service_code' => 'mtn_data_sme', 'name' => 'MTN 2.0GB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 560),
                array('id' => 'mtn_3gb_sme', 'product_code' => '3000', 'service_code' => 'mtn_data_sme', 'name' => 'MTN 3.0GB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 840),
                array('id' => 'mtn_5gb_sme', 'product_code' => '5000', 'service_code' => 'mtn_data_sme', 'name' => 'MTN 5.0GB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 1400),
                array('id' => 'mtn_10gb_sme', 'product_code' => '10000', 'service_code' => 'mtn_data_sme', 'name' => 'MTN 10.0GB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 2800),
                array('id' => 'mtn_1gb_daily', 'product_code' => 'D1GB', 'service_code' => 'mtn_data_direct', 'name' => 'MTN 1.0GB Daily Direct', 'category' => 'direct', 'validity' => '1 Day', 'validity_type' => 'daily', 'wholesale_cost' => 320),
                array('id' => 'mtn_2gb_2days', 'product_code' => 'D2GB', 'service_code' => 'mtn_data_direct', 'name' => 'MTN 2.0GB 2-Day Direct', 'category' => 'direct', 'validity' => '2 Days', 'validity_type' => 'daily', 'wholesale_cost' => 550),
                array('id' => 'mtn_6gb_7days', 'product_code' => 'W6GB', 'service_code' => 'mtn_data_direct', 'name' => 'MTN 6.0GB Weekly Direct', 'category' => 'direct', 'validity' => '7 Days', 'validity_type' => 'weekly', 'wholesale_cost' => 1450),
            ),
            'airtel' => array(
                array('id' => 'airtel_500mb_cg', 'product_code' => 'AIR500', 'service_code' => 'airtel_data_corporate', 'name' => 'Airtel 500MB Corporate', 'category' => 'corporate', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 145),
                array('id' => 'airtel_1gb_cg', 'product_code' => 'AIR1GB', 'service_code' => 'airtel_data_corporate', 'name' => 'Airtel 1.0GB Corporate', 'category' => 'corporate', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 285),
                array('id' => 'airtel_2gb_cg', 'product_code' => 'AIR2GB', 'service_code' => 'airtel_data_corporate', 'name' => 'Airtel 2.0GB Corporate', 'category' => 'corporate', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 570),
                array('id' => 'airtel_5gb_cg', 'product_code' => 'AIR5GB', 'service_code' => 'airtel_data_corporate', 'name' => 'Airtel 5.0GB Corporate', 'category' => 'corporate', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 1425),
                array('id' => 'airtel_1gb_daily', 'product_code' => 'AIRD1', 'service_code' => 'airtel_data_direct', 'name' => 'Airtel 1.0GB Daily', 'category' => 'direct', 'validity' => '1 Day', 'validity_type' => 'daily', 'wholesale_cost' => 330),
            ),
            'glo' => array(
                array('id' => 'glo_1gb_sme', 'product_code' => 'GLO1GB', 'service_code' => 'glo_data_sme', 'name' => 'Glo 1.0GB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 270),
                array('id' => 'glo_2gb_sme', 'product_code' => 'GLO2GB', 'service_code' => 'glo_data_sme', 'name' => 'Glo 2.0GB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 540),
                array('id' => 'glo_3gb_sme', 'product_code' => 'GLO3GB', 'service_code' => 'glo_data_sme', 'name' => 'Glo 3.0GB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 810),
                array('id' => 'glo_5gb_sme', 'product_code' => 'GLO5GB', 'service_code' => 'glo_data_sme', 'name' => 'Glo 5.0GB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 1350),
            ),
            '9mobile' => array(
                array('id' => '9mob_1gb_sme', 'product_code' => '9M1GB', 'service_code' => '9mobile_data_sme', 'name' => '9mobile 1.0GB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 260),
                array('id' => '9mob_2gb_sme', 'product_code' => '9M2GB', 'service_code' => '9mobile_data_sme', 'name' => '9mobile 2.0GB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 520),
                array('id' => '9mob_5gb_sme', 'product_code' => '9M5GB', 'service_code' => '9mobile_data_sme', 'name' => '9mobile 5.0GB SME Data', 'category' => 'sme', 'validity' => '30 Days', 'validity_type' => 'monthly', 'wholesale_cost' => 1300),
            ),
        );

        $network_plans = isset($defaults[$network]) ? $defaults[$network] : array();

        if ('all' !== $category) {
            $network_plans = array_filter($network_plans, function ($item) use ($category) {
                return $item['category'] === $category;
            });
        }

        // Dynamically compute retail price with current Reseller Markup settings and Anti-Loss safeguards
        $rules = get_option('kovapoint_pricebook_rules', array());
        $output = array();
        foreach ($network_plans as $item) {
            $key = sanitize_key($item['product_code'] ?? $item['id']);
            if (isset($rules[$key]['is_active']) && ! $rules[$key]['is_active']) {
                continue;
            }
            $item['retail_price'] = self::calculate_retail_price($item['wholesale_cost'], 'data', $key);
            $output[] = $item;
        }

        return $output;
    }

    /**
     * Get authoritative feature matrix dynamically (synced from KovaPoint API or fallback)
     *
     * Allows KovaPoint superadmin to alter feature assignments remotely without code edits.
     *
     * @param bool $force_refresh
     * @return array
     */
    public static function get_feature_matrix($force_refresh = false) {
        $cache_key = 'kovapoint_remote_feature_matrix';

        if (! $force_refresh) {
            $cached = get_transient($cache_key);
            if (! empty($cached) && is_array($cached)) {
                return apply_filters('kovapoint_feature_matrix', $cached);
            }
        }

        // Try pulling live from central server
        $client = kovapoint_api();
        $res = $client->get_feature_matrix($force_refresh);
        if ($res['success'] && ! empty($res['data']) && is_array($res['data'])) {
            set_transient($cache_key, $res['data'], 30 * MINUTE_IN_SECONDS);
            return apply_filters('kovapoint_feature_matrix', $res['data']);
        }

        // Authoritative fallback matrix according to exact platform specifications
        $fallback = array(
            array('Airtime VTU Top-up (MTN, Airtel, Glo, 9mobile)', true, true, true),
            array('Mobile Data Bundles (SME, Corporate Gifting & Direct)', true, true, true),
            array('Dual-Scoped Data Engine (Daily, Weekly, Monthly Filter)', true, true, true),
            array('Custom Reseller Pricing Markup Engine (Auto-Pull Wholesale & Custom Retail Margins)', true, true, true),
            array('Automated User Digital Wallet with 4-Digit Concurrency PIN', true, true, true),
            array('WooCommerce "Pay with Wallet" Checkout Gateway', true, true, true),
            array('Manual Bank Wallet Funding (Proof of Payment Ledger & Approval)', true, true, true),
            array('Card Wallet Funding (Paystack, Flutterwave & Monnify Inline)', true, true, true),
            array('Audit Logs & Security Tamper Detection', true, true, true),
            array('Affiliate & Referral System (Basic 1-Tier Link & 1st Fund Bonus)', true, true, true),
            array('Automated Dedicated Virtual Account (DVA Bank Transfer Auto-Funding)', false, true, true),
            array('Wallet-to-Wallet (P2P) Fund Transfer with Custom Admin Fees', false, true, true),
            array('Turnkey Elementor 5-Page Fintech Template Kit', true, true, true),
            array('Packages & Membership Tiers (Reseller Upgrades & Differential Pricing)', false, true, true),
            array('Advanced Multi-Action Affiliate Engine (Per-Sale Commissions & Upgrade Bounties)', false, true, true),
            array('Electricity Token Vending (Prepaid & Postpaid DisCos)', false, true, true),
            array('Cable TV Subscriptions (DStv, GOtv, StarTimes)', false, true, true),
            array('Educational Exam PINs (WAEC, NECO, JAMB, NABTEB)', false, true, true),
            array('Physical Recharge Card & Universal Data PIN Printing', false, true, true),
            array('Corporate GSM Bulk SMS Messaging Gateway', false, true, true),
            array('Thermal 58mm/80mm POS & A4 PDF Printable Receipts', false, true, true),
            array('Automated Airtime to Cash Liquidation Terminal', false, true, true),
            array('AssetHub Marketplace (Escrow-Backed Trading of Premium Apps & Creative Software)', false, true, true),
            array('SocialMart Marketplace (Escrow-Backed Buying & Selling of Social Media Accounts & Pages)', false, true, true),
            array('Social Media Marketing (SMM Follower, Likes & Engagement Boost Services)', false, true, true),
            array('KovaPoint App Studio (Native Mobile Android APK & iOS App Generation)', false, false, true),
            array('Government KYC Verification (NIN Slip, BVN, CAC, FRSC)', false, false, true),
            array('Disposable Temporary OTP Numbers (eSIM SMS Verification)', false, false, true),
            array('Permanent Dedicated Virtual Numbers (US, UK, Nigeria Long-Term Lines & Calling)', false, false, true),
            array('Sub-Reseller Developer API Suite (REST Endpoints & Webhooks)', false, false, true),
            array('In-App Broadcasts & Targeted Announcements', true, true, true),
            array('100% Whitelabeling & Custom Branding', false, false, true),
        );

        return apply_filters('kovapoint_feature_matrix', $fallback);
    }

    /**
     * Execute a PIN-verified, idempotent wallet-to-API vending order with instant auto-refund on failure.
     *
     * Shared across core telecom (airtime/data) and Pro services (electricity, cable TV, exam PINs).
     *
     * @param int    $user_id WordPress User ID.
     * @param string $pin     4-digit wallet PIN.
     * @param array  $order   Normalized order specification.
     * @return array<string, mixed>
     */
    public static function execute_wallet_order($user_id, $pin, $order) {
        global $wpdb;

        if (! function_exists('kovapoint_api') || ! kovapoint_api()->is_authorized_connection()) {
            return array(
                'success'       => false,
                'auth_required' => true,
                'message'       => __('Live vending requires an authorized KovaPoint API connection. Configure your API key under KovaPoint VTU -> Settings.', 'kovapoint-vtu'),
            );
        }

        $wallet_mgr    = kovapoint_wallet();
        $charged_price = round(floatval($order['charged_price'] ?? 0), 2);
        $vend_amount   = round(floatval($order['vend_amount'] ?? $charged_price), 2);
        $service_code  = sanitize_text_field($order['service_code'] ?? '');
        $recipient     = sanitize_text_field($order['recipient'] ?? '');
        $narrative     = sanitize_text_field($order['narrative'] ?? '');
        $product_code  = sanitize_text_field($order['product_code'] ?? '');
        $variation_id  = ! empty($order['variation_id']) && is_numeric($order['variation_id']) ? absint($order['variation_id']) : null;
        $quantity      = max(1, absint($order['quantity'] ?? 1));
        $channel       = sanitize_key($order['channel'] ?? 'web_terminal');
        $meta          = isset($order['metadata']) && is_array($order['metadata']) ? $order['metadata'] : array();
        $order_ws      = isset($order['wholesale_cost']) ? round(max(0.0, floatval($order['wholesale_cost'])), 2) : null;
        $user_pkg      = sanitize_key((string) get_user_meta($user_id, 'kovapoint_reseller_tier', true));

        if (! empty($product_code)) {
            $meta['product_code'] = $product_code;
        }
        $meta['package_slug'] = '' !== $user_pkg ? $user_pkg : 'standard';
        if (null !== $order_ws) {
            $meta['wholesale_cost'] = $order_ws;
        }

        // 1. Verify 4-Digit Security PIN (may be skipped strictly for key-authenticated Enterprise Sub-Reseller API calls)
        if (empty($order['skip_pin'])) {
            $pin_check = $wallet_mgr->verify_pin($user_id, $pin);
            if (empty($pin_check['success'])) {
                return array('success' => false, 'message' => $pin_check['message']);
            }
        }

        // 2. Atomically Debit Customer Wallet
        $reference = 'WP_' . strtoupper(wp_generate_password(10, false));
        $debit_res = $wallet_mgr->debit(
            $user_id,
            $charged_price,
            $narrative,
            $reference,
            $service_code,
            $recipient,
            $channel,
            $meta
        );

        if (empty($debit_res['success'])) {
            return array(
                'success' => false,
                'message' => $debit_res['message'],
                'balance' => $debit_res['balance'] ?? 0.00,
            );
        }

        // 3. Dispatch Order to Upstream API
        $api_payload = array(
            'service_code' => $service_code,
            'recipient'    => $recipient,
            'amount'       => $vend_amount,
            'product_code' => $product_code,
            'request_id'   => $reference,
        );
        if (! empty($variation_id)) {
            $api_payload['variation_id'] = $variation_id;
        }
        if ($quantity > 1) {
            $api_payload['quantity'] = $quantity;
        }
        foreach (array('sender_id', 'message', 'platform', 'target_link', 'business_name', 'country', 'otp_service', 'service', 'forwarding_phone') as $ext) {
            if (! empty($order[$ext])) {
                $api_payload[$ext] = sanitize_text_field((string) $order[$ext]);
            }
        }

        $api_res = kovapoint_api()->vend($api_payload);

        // 4. Auto-Refund on Upstream Failure
        if (empty($api_res['success'])) {
            $clean_error = ! empty($api_res['message'])
                ? $api_res['message']
                : __('Unable to complete delivery right now. Your wallet has been refunded immediately.', 'kovapoint-vtu');

            $up_ref   = sanitize_text_field((string) ($api_res['data']['reference'] ?? ($api_res['reference'] ?? '')));
            $prov_ref = sanitize_text_field((string) ($api_res['data']['provider_reference'] ?? ($api_res['data']['metadata']['provider_reference'] ?? '')));
            $up_stat  = sanitize_text_field((string) ($api_res['status'] ?? ($api_res['data']['status'] ?? 'failed')));

            $fail_meta = array_merge($meta, array(
                'failure_reason'     => sanitize_text_field((string) $clean_error),
                'upstream_status'    => $up_stat,
                'upstream_reference' => $up_ref,
                'provider_reference' => $prov_ref,
                'api_response'       => $api_res,
            ));

            $tx_tbl = $wpdb->prefix . 'kovapoint_transactions';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
            $wpdb->update(
                $tx_tbl,
                array(
                    'status'   => 'failed',
                    'metadata' => wp_json_encode($fail_meta),
                ),
                array('reference' => $reference),
                array('%s', '%s'),
                array('%s')
            );

            $wallet_mgr->credit(
                $user_id,
                $charged_price,
                'Auto-Refund: Delivery failed for ' . $recipient,
                'REF_' . $reference,
                'system_refund',
                array(
                    'related_reference' => $reference,
                    'failure_reason'    => sanitize_text_field((string) $clean_error),
                    'api_response'      => $api_res,
                )
            );

            do_action('kovapoint_vtu_order_failed', $user_id, $charged_price, $reference, $service_code, $recipient, $clean_error);

            return array(
                'success'   => false,
                'message'   => $clean_error,
                'refunded'  => true,
                'balance'   => $wallet_mgr->get_balance($user_id),
                'reference' => $reference,
            );
        }

        // 5. Extract Upstream References, API Message, JSON Payload & Tokens/PINs
        $api_data = is_array($api_res['data'] ?? null) ? $api_res['data'] : array();
        $api_meta = is_array($api_data['metadata'] ?? null) ? $api_data['metadata'] : array();
        if (! empty($api_data['reference'])) {
            $meta['upstream_reference'] = sanitize_text_field((string) $api_data['reference']);
        }
        $prov_ref = sanitize_text_field((string) ($api_data['provider_reference'] ?? ($api_meta['provider_reference'] ?? '')));
        if ('' !== $prov_ref) {
            $meta['provider_reference'] = $prov_ref;
        }
        $upstream_status        = sanitize_key((string) ($api_data['status'] ?? ($api_res['status'] ?? 'successful')));
        $meta['upstream_status'] = $upstream_status;
        $meta['charged_price']   = $charged_price;
        $meta['api_message']     = sanitize_text_field((string) ($api_res['message'] ?? __('Transaction completed successfully.', 'kovapoint-vtu')));
        $meta['api_response']    = $api_res;

        $upstream_debited = isset($api_data['charged_amount'])
            ? floatval($api_data['charged_amount'])
            : (isset($api_data['amount_debited']) ? floatval($api_data['amount_debited']) : (isset($api_data['wholesale_cost']) ? floatval($api_data['wholesale_cost']) : null));
        $resolved_ws      = (null !== $upstream_debited && $upstream_debited > 0) ? round($upstream_debited, 2) : ($order_ws ?? $charged_price);
        $meta['wholesale_cost'] = $resolved_ws;
        $meta['net_profit']     = round($charged_price - $resolved_ws, 2);

        $token = sanitize_text_field(
            $api_data['token']
            ?? $api_meta['token']
            ?? $api_meta['purchased_token']
            ?? $api_data['purchased_code']
            ?? ''
        );
        $units = sanitize_text_field($api_data['units'] ?? ($api_meta['units'] ?? ''));

        $raw_pins   = $api_data['pins'] ?? ($api_meta['pins'] ?? ($api_data['pin'] ?? ($api_meta['pin'] ?? null)));
        $card_pins  = is_array($api_meta['card_pins'] ?? null) ? $api_meta['card_pins'] : (is_array($api_data['card_pins'] ?? null) ? $api_data['card_pins'] : array());
        $pins       = array();
        if (is_array($raw_pins)) {
            foreach ($raw_pins as $p_item) {
                $pins[] = is_array($p_item) ? sanitize_text_field(implode(' | ', array_filter($p_item))) : sanitize_text_field((string) $p_item);
            }
        } elseif (is_string($raw_pins) && '' !== trim($raw_pins)) {
            $pins[] = sanitize_text_field(trim($raw_pins));
        }

        $vnum_assigned  = sanitize_text_field($api_data['assigned_number'] ?? ($api_meta['assigned_number'] ?? ($api_data['virtual_number'] ?? ($api_meta['virtual_number'] ?? ($api_data['phone_number'] ?? ($api_meta['phone_number'] ?? ''))))));
        $perm_num_id    = absint($api_data['permanent_virtual_number_id'] ?? ($api_meta['permanent_virtual_number_id'] ?? 0));
        $vnum_otp       = sanitize_text_field($api_data['otp_code'] ?? ($api_meta['otp_code'] ?? ($api_meta['otp'] ?? '')));
        $vnum_full_sms  = sanitize_text_field($api_data['full_sms'] ?? ($api_meta['full_sms'] ?? ''));
        $vnum_otp_stat  = sanitize_key($api_data['otp_status'] ?? ($api_meta['otp_status'] ?? (('pending' === $upstream_status && '' !== $vnum_assigned) ? 'waiting' : '')));
        $vnum_expires   = sanitize_text_field($api_data['expires_at'] ?? ($api_meta['expires_at'] ?? ''));
        $vnum_can_cncl  = isset($api_data['can_cancel'])
            ? (bool) $api_data['can_cancel']
            : ('pending' === $upstream_status && '' === $vnum_otp);
        $vnum_msgs      = is_array($api_meta['sms_messages'] ?? null) ? $api_meta['sms_messages'] : (is_array($api_data['sms_messages'] ?? null) ? $api_data['sms_messages'] : array());

        if (! empty($token)) {
            $meta['token'] = $token;
        }
        if (! empty($units)) {
            $meta['units'] = $units;
        }
        if (! empty($pins)) {
            $meta['pins'] = $pins;
        }
        if (! empty($card_pins)) {
            $meta['card_pins'] = $card_pins;
        }
        if ('' !== $vnum_assigned) {
            $meta['assigned_number'] = $vnum_assigned;
        }
        if ($perm_num_id > 0) {
            $meta['permanent_virtual_number_id'] = $perm_num_id;
        }
        if ('' !== $vnum_otp) {
            $meta['otp_code'] = $vnum_otp;
        }
        if ('' !== $vnum_full_sms) {
            $meta['full_sms'] = $vnum_full_sms;
        }
        if ('' !== $vnum_otp_stat) {
            $meta['otp_status'] = $vnum_otp_stat;
        }
        if ('' !== $vnum_expires) {
            $meta['expires_at'] = $vnum_expires;
        }
        if (! empty($order['otp_service'])) {
            $meta['otp_service'] = sanitize_text_field((string) $order['otp_service']);
        }
        if (! empty($order['country'])) {
            $meta['country'] = sanitize_text_field((string) $order['country']);
        }
        $meta['can_cancel'] = $vnum_can_cncl;
        if (! empty($vnum_msgs)) {
            $meta['sms_messages'] = $vnum_msgs;
        }

        $final_tx_status = in_array($upstream_status, array('pending', 'processing'), true) ? 'pending' : 'successful';
        $tx_tbl = $wpdb->prefix . 'kovapoint_transactions';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $wpdb->update(
            $tx_tbl,
            array(
                'status'   => $final_tx_status,
                'metadata' => wp_json_encode($meta),
            ),
            array('reference' => $reference),
            array('%s', '%s'),
            array('%s')
        );

        $email_meta              = $meta;
        $email_meta['recipient'] = $recipient;
        if ('successful' === $final_tx_status) {
            do_action('kovapoint_vtu_order_completed', $user_id, $charged_price, $reference, $service_code, $email_meta);
        }

        return array(
            'success'           => true,
            'message'           => ('pending' === $final_tx_status && '' !== $vnum_assigned)
                ? __('Virtual number allocated! Waiting for incoming SMS verification code.', 'kovapoint-vtu')
                : __('Transaction completed successfully!', 'kovapoint-vtu'),
            'status'            => $final_tx_status,
            'upstream_status'   => $upstream_status,
            'reference'         => $reference,
            'recipient'         => $recipient,
            'amount_charged'    => number_format($charged_price, 2),
            'remaining_balance' => number_format((float) $debit_res['balance'], 2),
            'date'              => current_time('mysql'),
            'token'             => $token,
            'units'             => $units,
            'pins'              => $pins,
            'card_pins'         => $card_pins,
            'assigned_number'             => $vnum_assigned,
            'permanent_virtual_number_id' => $perm_num_id,
            'otp_code'                    => $vnum_otp,
            'full_sms'          => $vnum_full_sms,
            'otp_status'        => $vnum_otp_stat,
            'expires_at'        => $vnum_expires,
            'can_cancel'        => $vnum_can_cncl,
            'sms_messages'      => $vnum_msgs,
            'api_data'          => $api_data,
            'api_meta'          => $api_meta,
        );
    }

    /**
     * Fetch user's saved recent beneficiaries (phone, electricity, cable).
     *
     * @param int $user_id WordPress User ID.
     * @return array<string, array<int, array{value: string, label: string}>>
     */
    public static function get_user_beneficiaries($user_id) {
        $raw = get_user_meta(absint($user_id), 'kovapoint_beneficiaries', true);
        if (! is_array($raw)) {
            return array('phone' => array(), 'electricity' => array(), 'cable' => array());
        }
        foreach (array('phone', 'electricity', 'cable') as $k) {
            if (! isset($raw[$k]) || ! is_array($raw[$k])) {
                $raw[$k] = array();
            }
        }
        return $raw;
    }

    /**
     * Save or promote a recent beneficiary chip (max 5 per bucket).
     */
    public static function save_user_beneficiary($user_id, $bucket, $value, $label = '') {
        $user_id = absint($user_id);
        $bucket  = sanitize_key($bucket);
        $value   = trim(sanitize_text_field($value));
        if (! $user_id || '' === $value || ! in_array($bucket, array('phone', 'electricity', 'cable'), true)) {
            return array();
        }
        $all  = self::get_user_beneficiaries($user_id);
        $list = array_values(array_filter($all[$bucket], function ($item) use ($value) {
            return ($item['value'] ?? '') !== $value;
        }));
        array_unshift($list, array(
            'value' => $value,
            'label' => trim(sanitize_text_field($label)),
        ));
        $all[$bucket] = array_slice($list, 0, 5);
        update_user_meta($user_id, 'kovapoint_beneficiaries', $all);
        return $all;
    }
}
