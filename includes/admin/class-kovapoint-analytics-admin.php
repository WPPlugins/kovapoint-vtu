<?php
/**
 * KovaPoint Business Intelligence & Analytics Dashboard
 *
 * Aggregates real-time VTU sales, net profit & margin estimates, gateway funding mix,
 * customer wallet liability vs. upstream float coverage, service success diagnostics,
 * package/affiliate performance, top customer leaderboards, SVG trend charts, and CSV export.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Analytics_Admin {

    /**
     * Wire CSV export & upstream float refresh actions cleanly before headers are sent.
     */
    public static function init() {
        add_action('admin_init', array(__CLASS__, 'handle_actions'));
    }

    /**
     * Handle CSV download & manual float refresh actions on admin_init.
     */
    public static function handle_actions() {
        if (! is_admin() || ! current_user_can('manage_options')) {
            return;
        }

        if (! empty($_GET['kovapoint_refresh_float']) && check_admin_referer('kovapoint_refresh_float_nonce')) {
            if (function_exists('kovapoint_api')) {
                kovapoint_api()->test_connection();
            }
            $back = remove_query_arg(array('kovapoint_refresh_float', '_wpnonce'));
            wp_safe_redirect(add_query_arg('float_refreshed', '1', $back));
            exit;
        }

        if (! empty($_GET['kovapoint_export_analytics_csv']) && check_admin_referer('kovapoint_analytics_csv_nonce')) {
            self::stream_csv_export();
            exit;
        }
    }

    /**
     * Resolve active filter range plus equal-length comparison window.
     *
     * @param string $preset today|7d|30d|month|all|custom.
     * @param string $from   YYYY-MM-DD for custom range.
     * @param string $to     YYYY-MM-DD for custom range.
     * @return array<string, mixed>
     */
    public static function resolve_date_range($preset = '30d', $from = '', $to = '') {
        $now_ts = current_time('timestamp');
        $today  = gmdate('Y-m-d', $now_ts);
        $preset = sanitize_key($preset);

        if ('today' === $preset) {
            $start_d = $today;
            $end_d   = $today;
            $label   = __('Today', 'kovapoint-vtu');
        } elseif ('7d' === $preset) {
            $start_d = gmdate('Y-m-d', $now_ts - (6 * DAY_IN_SECONDS));
            $end_d   = $today;
            $label   = __('Last 7 Days', 'kovapoint-vtu');
        } elseif ('month' === $preset) {
            $start_d = gmdate('Y-m-01', $now_ts);
            $end_d   = $today;
            $label   = __('This Month', 'kovapoint-vtu');
        } elseif ('all' === $preset) {
            $start_d = '2020-01-01';
            $end_d   = $today;
            $label   = __('All Time', 'kovapoint-vtu');
        } elseif ('custom' === $preset && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $start_d = ($from <= $to) ? $from : $to;
            $end_d   = ($from <= $to) ? $to : $from;
            $label   = $start_d . ' → ' . $end_d;
        } else {
            $preset  = '30d';
            $start_d = gmdate('Y-m-d', $now_ts - (29 * DAY_IN_SECONDS));
            $end_d   = $today;
            $label   = __('Last 30 Days', 'kovapoint-vtu');
        }

        $start_ts = strtotime($start_d . ' 00:00:00');
        $end_ts   = strtotime($end_d . ' 23:59:59');
        $span_sec = max(DAY_IN_SECONDS, ($end_ts - $start_ts) + 1);

        $prev_end_ts   = $start_ts - 1;
        $prev_start_ts = $prev_end_ts - $span_sec + 1;

        return array(
            'preset'     => $preset,
            'label'      => $label,
            'from'       => $start_d,
            'to'         => $end_d,
            'start_dt'   => $start_d . ' 00:00:00',
            'end_dt'     => $end_d . ' 23:59:59',
            'prev_start' => gmdate('Y-m-d H:i:s', $prev_start_ts),
            'prev_end'   => gmdate('Y-m-d H:i:s', $prev_end_ts),
            'has_prev'   => 'all' !== $preset,
        );
    }

    /**
     * Normalize service bucket label for cleaner business analytics reporting.
     */
    protected static function categorize_service($service_code, $description = '') {
        $code = strtolower((string) $service_code);
        $desc = strtolower((string) $description);
        $hay  = $code . ' ' . $desc;

        if (false !== strpos($hay, 'upgrade') || false !== strpos($hay, 'tier')) {
            return 'Package Upgrades';
        }
        if (false !== strpos($hay, 'data_pin') || false !== strpos($hay, 'voucher') || false !== strpos($hay, 'card_print') || false !== strpos($hay, 'recharge_pin')) {
            return 'Recharge & Data PINs';
        }
        if (false !== strpos($hay, 'data')) {
            if (false !== strpos($hay, 'mtn')) {
                return 'MTN Data';
            }
            if (false !== strpos($hay, 'airtel')) {
                return 'Airtel Data';
            }
            if (false !== strpos($hay, 'glo')) {
                return 'Glo Data';
            }
            if (false !== strpos($hay, '9mobile')) {
                return '9mobile Data';
            }
            return 'Mobile Data';
        }
        if (false !== strpos($hay, 'airtime')) {
            return 'Airtime VTU';
        }
        if (false !== strpos($hay, 'electric') || false !== strpos($hay, 'bill_') || false !== strpos($hay, 'disco')) {
            return 'Electricity Bills';
        }
        if (false !== strpos($hay, 'cable') || false !== strpos($hay, 'dstv') || false !== strpos($hay, 'gotv') || false !== strpos($hay, 'startimes') || 'tv' === $code) {
            return 'Cable TV';
        }
        if (false !== strpos($hay, 'waec') || false !== strpos($hay, 'neco') || false !== strpos($hay, 'jamb') || false !== strpos($hay, 'nabteb') || false !== strpos($hay, 'exam')) {
            return 'Exam PINs';
        }
        if (false !== strpos($hay, 'sms')) {
            return 'Bulk SMS';
        }
        if (false !== strpos($hay, 'smm')) {
            return 'SMM Boosting';
        }
        if (false !== strpos($hay, 'kyc') || false !== strpos($hay, 'nin') || false !== strpos($hay, 'bvn') || false !== strpos($hay, 'cac')) {
            return 'Identity & KYC';
        }
        if (false !== strpos($hay, 'vnum') || false !== strpos($hay, 'virtual_number') || false !== strpos($hay, 'otp')) {
            return 'Virtual Numbers';
        }
        if (false !== strpos($hay, 'marketplace') || false !== strpos($hay, 'escrow')) {
            return 'Marketplaces';
        }
        return '' !== $code ? ucwords(str_replace('_', ' ', $code)) : 'Other VTU';
    }

    /**
     * Normalize deposit gateway label cleanly.
     */
    protected static function categorize_funding_channel($channel, $service_code = '') {
        $ch = strtolower((string) $channel);
        $sc = strtolower((string) $service_code);
        $h  = $ch . ' ' . $sc;

        if (false !== strpos($h, 'dva') || false !== strpos($h, 'virtual')) {
            return 'Auto Wallet (DVA)';
        }
        if (false !== strpos($h, 'paystack')) {
            return 'Paystack';
        }
        if (false !== strpos($h, 'flutterwave')) {
            return 'Flutterwave';
        }
        if (false !== strpos($h, 'monnify')) {
            return 'Monnify';
        }
        if (false !== strpos($h, 'bank') || false !== strpos($h, 'manual')) {
            return 'Manual Bank Transfer';
        }
        if (false !== strpos($h, 'admin')) {
            return 'Admin Credit';
        }
        if (false !== strpos($h, 'woo')) {
            return 'WooCommerce Top-Up';
        }
        return '' !== $ch ? ucwords(str_replace('_', ' ', $ch)) : 'Other';
    }

    /**
     * Compute net profit for a successful VTU debit row from recorded metadata or wholesale fallback.
     */
    protected static function resolve_row_profit($row, $ws_history, $airtime_disc) {
        $amount = (float) $row->amount;
        $meta   = ! empty($row->metadata) ? json_decode((string) $row->metadata, true) : array();
        if (! is_array($meta)) {
            $meta = array();
        }

        if (isset($meta['net_profit']) && is_numeric($meta['net_profit'])) {
            return array(
                'profit'       => round((float) $meta['net_profit'], 2),
                'package_slug' => sanitize_key((string) ($meta['package_slug'] ?? 'standard')) ?: 'standard',
            );
        }

        $api_debited = $meta['api_response']['data']['amount_debited'] ?? ($meta['wholesale_cost'] ?? null);
        if (null !== $api_debited && is_numeric($api_debited) && (float) $api_debited > 0) {
            return array(
                'profit'       => round($amount - (float) $api_debited, 2),
                'package_slug' => sanitize_key((string) ($meta['package_slug'] ?? 'standard')) ?: 'standard',
            );
        }

        $pcode = sanitize_key((string) ($meta['product_code'] ?? ''));
        if ('' !== $pcode && isset($ws_history[$pcode]) && is_numeric($ws_history[$pcode])) {
            $qty = max(1, absint($meta['quantity'] ?? 1));
            $ws  = (float) $ws_history[$pcode] * $qty;
            return array(
                'profit'       => round(max(0.0, $amount - $ws), 2),
                'package_slug' => sanitize_key((string) ($meta['package_slug'] ?? 'standard')) ?: 'standard',
            );
        }

        $sc = strtolower((string) ($row->service_code ?? ''));
        if (false !== strpos($sc, 'airtime')) {
            // Typical reseller airtime margin = wholesale ~2% discount minus customer discount
            $margin_pct = max(0.0, 2.0 - $airtime_disc);
            return array(
                'profit'       => round($amount * ($margin_pct / 100.0), 2),
                'package_slug' => sanitize_key((string) ($meta['package_slug'] ?? 'standard')) ?: 'standard',
            );
        }

        if (isset($meta['service_fee']) && is_numeric($meta['service_fee'])) {
            return array(
                'profit'       => round((float) $meta['service_fee'], 2),
                'package_slug' => sanitize_key((string) ($meta['package_slug'] ?? 'standard')) ?: 'standard',
            );
        }

        return array(
            'profit'       => 0.0,
            'package_slug' => sanitize_key((string) ($meta['package_slug'] ?? 'standard')) ?: 'standard',
        );
    }

    /**
     * Build complete analytics report array for any date window.
     *
     * @param array<string, mixed> $range Resolved range from resolve_date_range().
     * @return array<string, mixed>
     */
    public static function build_report($range, $include_test = false) {
        global $wpdb;

        $ws_history  = get_option('kovapoint_wholesale_costs_history', array());
        if (! is_array($ws_history)) {
            $ws_history = array();
        }
        $airtime_disc = floatval(get_option('kovapoint_airtime_discount', 1.5));

        $admin_ids = array_values(array_filter(array_map('absint', get_users(array(
            'role'   => 'administrator',
            'fields' => 'ID',
        )))));
        $admin_map = array_fill_keys($admin_ids, true);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, u.user_login, u.user_email, u.display_name
             FROM {$wpdb->prefix}kovapoint_transactions t
             LEFT JOIN {$wpdb->users} u ON t.user_id = u.ID
             WHERE t.created_at >= %s AND t.created_at <= %s
             ORDER BY t.id DESC",
            $range['start_dt'],
            $range['end_dt']
        ));

        $gross_sales       = 0.0;
        $vtu_profit        = 0.0;
        $marketplace_prof  = 0.0;
        $deposit_fee_prof  = 0.0;
        $net_profit        = 0.0;
        $completed_orders  = 0;
        $failed_orders     = 0;
        $failed_amount     = 0.0;
        $pending_orders    = 0;
        $wallet_deposits   = 0.0;
        $deposit_count     = 0;
        $aff_commissions   = 0.0;
        $upgrade_revenue   = 0.0;

        $daily_map         = array();
        $service_map       = array();
        $funding_map       = array();
        $package_map       = array();
        $customer_map      = array();
        $failure_map       = array();
        $active_buyers_set = array();

        $non_sale_debits  = array('admin_deduction', 'p2p_out', 'withdrawal');
        $non_dep_credits  = array('system_refund', 'withdrawal_refund', 'affiliate_commission', 'p2p_in', 'admin_refund');

        foreach ($rows as $r) {
            $uid  = (int) $r->user_id;
            $meta = ! empty($r->metadata) ? json_decode((string) $r->metadata, true) : array();
            if (! is_array($meta)) {
                $meta = array();
            }

            if (! $include_test) {
                $is_admin_uid = isset($admin_map[$uid]);
                $is_mock_row  = ! empty($meta['is_sandbox']) || ! empty($meta['is_test']) || ! empty($meta['is_demo']);
                if ($is_admin_uid || $is_mock_row) {
                    continue;
                }
            }

            $day = substr((string) $r->created_at, 0, 10);
            if (! isset($daily_map[$day])) {
                $daily_map[$day] = array('date' => $day, 'sales' => 0.0, 'profit' => 0.0, 'deposits' => 0.0, 'orders' => 0);
            }

            $sc     = strtolower((string) ($r->service_code ?? ''));
            $status = strtolower((string) ($r->status ?? ''));
            $amount = (float) $r->amount;

            if ('credit' === $r->type) {
                if ('affiliate_commission' === $sc && 'successful' === $status) {
                    $aff_commissions += $amount;
                    continue;
                }
                if ('successful' === $status && ! in_array($sc, $non_dep_credits, true) && false === strpos($sc, 'refund')) {
                    $wallet_deposits += $amount;
                    $deposit_count++;
                    $daily_map[$day]['deposits'] += $amount;
                    if (! empty($meta['platform_fee']) && is_numeric($meta['platform_fee'])) {
                        $deposit_fee_prof += max(0.0, (float) $meta['platform_fee']);
                    }

                    $f_lbl = self::categorize_funding_channel($r->channel, $sc);
                    if (! isset($funding_map[$f_lbl])) {
                        $funding_map[$f_lbl] = array('channel' => $f_lbl, 'count' => 0, 'amount' => 0.0);
                    }
                    $funding_map[$f_lbl]['count']++;
                    $funding_map[$f_lbl]['amount'] += $amount;
                }
                continue;
            }

            if ('debit' !== $r->type || in_array($sc, $non_sale_debits, true)) {
                continue;
            }

            $svc_lbl = self::categorize_service($sc, (string) $r->description);
            if (! isset($service_map[$svc_lbl])) {
                $service_map[$svc_lbl] = array('service' => $svc_lbl, 'orders' => 0, 'failed' => 0, 'revenue' => 0.0, 'profit' => 0.0);
            }

            if ('successful' === $status) {
                $completed_orders++;
                $gross_sales += $amount;
                $active_buyers_set[$uid] = true;

                $p_info   = self::resolve_row_profit($r, $ws_history, $airtime_disc);
                $row_prof = (float) $p_info['profit'];
                $pkg_slug = $p_info['package_slug'];
                $net_profit += $row_prof;

                if ('Package Upgrades' === $svc_lbl) {
                    $upgrade_revenue += $amount;
                } elseif ('Marketplaces' === $svc_lbl) {
                    $marketplace_prof += $row_prof;
                } else {
                    $vtu_profit += $row_prof;
                }

                $daily_map[$day]['sales']  += $amount;
                $daily_map[$day]['profit'] += $row_prof;
                $daily_map[$day]['orders']++;

                $service_map[$svc_lbl]['orders']++;
                $service_map[$svc_lbl]['revenue'] += $amount;
                $service_map[$svc_lbl]['profit']  += $row_prof;

                if (! isset($package_map[$pkg_slug])) {
                    $package_map[$pkg_slug] = array('slug' => $pkg_slug, 'orders' => 0, 'revenue' => 0.0, 'profit' => 0.0);
                }
                $package_map[$pkg_slug]['orders']++;
                $package_map[$pkg_slug]['revenue'] += $amount;
                $package_map[$pkg_slug]['profit']  += $row_prof;

                if (! isset($customer_map[$uid])) {
                    $customer_map[$uid] = array(
                        'user_id' => $uid,
                        'login'   => $r->user_login ?: ('#' . $uid),
                        'email'   => $r->user_email ?: '',
                        'name'    => $r->display_name ?: ($r->user_login ?: ('#' . $uid)),
                        'orders'  => 0,
                        'spend'   => 0.0,
                        'profit'  => 0.0,
                    );
                }
                $customer_map[$uid]['orders']++;
                $customer_map[$uid]['spend']  += $amount;
                $customer_map[$uid]['profit'] += $row_prof;
            } elseif ('failed' === $status) {
                $failed_orders++;
                $failed_amount += $amount;
                $service_map[$svc_lbl]['failed']++;

                $meta   = ! empty($r->metadata) ? json_decode((string) $r->metadata, true) : array();
                $reason = is_array($meta) ? trim((string) ($meta['failure_reason'] ?? ($meta['api_message'] ?? 'Provider error'))) : 'Provider error';
                $fkey   = $svc_lbl . '|' . substr($reason, 0, 90);
                if (! isset($failure_map[$fkey])) {
                    $failure_map[$fkey] = array('service' => $svc_lbl, 'reason' => $reason ?: 'Unknown failure', 'count' => 0, 'amount' => 0.0);
                }
                $failure_map[$fkey]['count']++;
                $failure_map[$fkey]['amount'] += $amount;
            } else {
                $pending_orders++;
            }
        }

        // Fill contiguous days for clean SVG chart (capped to max 45 days on chart for readability)
        $chart_days = array();
        $end_ts     = strtotime($range['to'] . ' 00:00:00');
        $start_ts   = strtotime($range['from'] . ' 00:00:00');
        $day_span   = max(1, (int) round(($end_ts - $start_ts) / DAY_IN_SECONDS) + 1);
        $chart_span = min(45, $day_span);
        for ($i = $chart_span - 1; $i >= 0; $i--) {
            $d = gmdate('Y-m-d', $end_ts - ($i * DAY_IN_SECONDS));
            $chart_days[] = $daily_map[$d] ?? array('date' => $d, 'sales' => 0.0, 'profit' => 0.0, 'deposits' => 0.0, 'orders' => 0);
        }

        // Previous period comparison totals
        $prev_sales    = 0.0;
        $prev_orders   = 0;
        $prev_deposits = 0.0;
        if (! empty($range['has_prev'])) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
            $prev_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT
                    user_id,
                    COALESCE(SUM(CASE WHEN type = 'debit' AND status = 'successful' AND COALESCE(service_code,'') NOT IN ('admin_deduction','p2p_out','withdrawal') THEN amount ELSE 0 END), 0) AS sales,
                    SUM(CASE WHEN type = 'debit' AND status = 'successful' AND COALESCE(service_code,'') NOT IN ('admin_deduction','p2p_out','withdrawal') THEN 1 ELSE 0 END) AS orders,
                    COALESCE(SUM(CASE WHEN type = 'credit' AND status = 'successful' AND COALESCE(service_code,'') NOT IN ('system_refund','withdrawal_refund','affiliate_commission','p2p_in','admin_refund') THEN amount ELSE 0 END), 0) AS deposits
                 FROM {$wpdb->prefix}kovapoint_transactions
                 WHERE created_at >= %s AND created_at <= %s
                 GROUP BY user_id",
                $range['prev_start'],
                $range['prev_end']
            ));
            if (! empty($prev_rows)) {
                foreach ($prev_rows as $prev_row) {
                    $prev_uid = (int) $prev_row->user_id;
                    if (! $include_test && isset($admin_map[$prev_uid])) {
                        continue;
                    }
                    $prev_sales    += (float) $prev_row->sales;
                    $prev_orders   += (int) $prev_row->orders;
                    $prev_deposits += (float) $prev_row->deposits;
                }
            }
        }

        // Wallet Liability, Users, Float & Pending Actions Queue (excluding admin test balances by default)
        $wallet_liability      = 0.0;
        $admin_wallet_excluded = 0.0;
        $total_wallets         = 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $wallet_rows = $wpdb->get_results("SELECT user_id, balance FROM {$wpdb->prefix}kovapoint_wallets");
        if (! empty($wallet_rows)) {
            foreach ($wallet_rows as $wallet_row) {
                $w_uid = (int) $wallet_row->user_id;
                $w_bal = (float) $wallet_row->balance;
                if (isset($admin_map[$w_uid])) {
                    $admin_wallet_excluded += $w_bal;
                    if (! $include_test) {
                        continue;
                    }
                }
                $wallet_liability += $w_bal;
                $total_wallets++;
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $total_users      = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $new_users        = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_registered >= %s AND user_registered <= %s",
            $range['start_dt'],
            $range['end_dt']
        ));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $pending_deposits = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}kovapoint_transactions WHERE type = 'credit' AND status = 'pending'");
        $pending_wd       = 0;
        $wd_tbl           = $wpdb->prefix . 'kovapoint_withdrawals';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wd_tbl)) === $wd_tbl) {
            $pending_wd = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}kovapoint_withdrawals WHERE status = 'pending'");
        }
        $pending_a2c = (class_exists('Kovapoint_Airtime_Cash') && method_exists('Kovapoint_Airtime_Cash', 'count_pending_requests'))
            ? (int) Kovapoint_Airtime_Cash::count_pending_requests()
            : 0;

        $conn           = get_transient('kovapoint_connection_status');
        $is_connected   = ! empty($conn['connected']);
        $upstream_float = ($is_connected && isset($conn['wallet']['wallet_balance'])) ? (float) $conn['wallet']['wallet_balance'] : null;

        // Sort breakdowns & hydrate top 10 customer wallet balances
        usort($service_map, function ($a, $b) { return $b['revenue'] <=> $a['revenue']; });
        usort($funding_map, function ($a, $b) { return $b['amount'] <=> $a['amount']; });
        usort($package_map, function ($a, $b) { return $b['revenue'] <=> $a['revenue']; });
        usort($customer_map, function ($a, $b) { return $b['spend'] <=> $a['spend']; });
        usort($failure_map, function ($a, $b) { return $b['count'] <=> $a['count']; });

        $top_customers = array_slice($customer_map, 0, 10);
        if (! empty($top_customers)) {
            $top_user_ids = array_values(array_filter(array_map('absint', wp_list_pluck($top_customers, 'user_id'))));
            $w_idx        = array();
            if (! empty($top_user_ids)) {
                $ids_padded = array_pad(array_slice($top_user_ids, 0, 10), 10, 0);
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
                $w_rows     = $wpdb->get_results($wpdb->prepare(
                    "SELECT user_id, balance FROM {$wpdb->prefix}kovapoint_wallets WHERE user_id IN (%d, %d, %d, %d, %d, %d, %d, %d, %d, %d)",
                    $ids_padded[0],
                    $ids_padded[1],
                    $ids_padded[2],
                    $ids_padded[3],
                    $ids_padded[4],
                    $ids_padded[5],
                    $ids_padded[6],
                    $ids_padded[7],
                    $ids_padded[8],
                    $ids_padded[9]
                ));
                foreach ($w_rows as $wr) {
                    $w_idx[(int) $wr->user_id] = (float) $wr->balance;
                }
            }
            foreach ($top_customers as &$tc) {
                $tc['balance'] = $w_idx[$tc['user_id']] ?? 0.0;
                $tier_slug     = (string) get_user_meta($tc['user_id'], 'kovapoint_reseller_tier', true);
                $tc['package'] = '' !== $tier_slug ? ucwords(str_replace('_', ' ', $tier_slug)) : 'Standard';
            }
            unset($tc);
        }

        $attempt_cnt  = $completed_orders + $failed_orders;
        $success_rate = $attempt_cnt > 0 ? round(($completed_orders / $attempt_cnt) * 100, 1) : 100.0;
        $margin_pct   = $gross_sales > 0 ? round(($net_profit / $gross_sales) * 100, 1) : 0.0;

        $calc_delta = function ($cur, $prev) use ($range) {
            if (empty($range['has_prev'])) {
                return null;
            }
            if ($prev <= 0) {
                return $cur > 0 ? 100.0 : 0.0;
            }
            return round((($cur - $prev) / $prev) * 100, 1);
        };

        $drift_alerts = get_option('kovapoint_price_drift_alerts', array());
        $net_retained_profit = round(($vtu_profit + $upgrade_revenue + $marketplace_prof + $deposit_fee_prof) - $aff_commissions, 2);
        $net_float_position  = (null !== $upstream_float) ? round($upstream_float - $wallet_liability, 2) : null;
        $float_coverage_pct  = (null !== $upstream_float && $wallet_liability > 0)
            ? round(($upstream_float / $wallet_liability) * 100, 1)
            : (null !== $upstream_float ? 100.0 : null);

        return array(
            'range' => $range,
            'kpis'  => array(
                'gross_sales'           => round($gross_sales, 2),
                'sales_delta'           => $calc_delta($gross_sales, $prev_sales),
                'completed_orders'      => $completed_orders,
                'orders_delta'          => $calc_delta($completed_orders, $prev_orders),
                'net_profit'            => $net_retained_profit,
                'vtu_profit'            => round($vtu_profit, 2),
                'deposit_fee_profit'    => round($deposit_fee_prof, 2),
                'marketplace_profit'    => round($marketplace_prof, 2),
                'margin_pct'            => $margin_pct,
                'wallet_deposits'       => round($wallet_deposits, 2),
                'deposits_delta'        => $calc_delta($wallet_deposits, $prev_deposits),
                'deposit_count'         => $deposit_count,
                'wallet_liability'      => round($wallet_liability, 2),
                'admin_wallet_excluded' => round($admin_wallet_excluded, 2),
                'upstream_float'        => $upstream_float,
                'net_float_position'    => $net_float_position,
                'float_coverage_pct'    => $float_coverage_pct,
                'is_connected'          => $is_connected,
                'success_rate'          => $success_rate,
                'failed_orders'         => $failed_orders,
                'failed_amount'         => round($failed_amount, 2),
                'pending_orders'        => $pending_orders,
                'total_users'           => $total_users,
                'total_wallets'         => $total_wallets,
                'new_users'             => $new_users,
                'active_buyers'         => count($active_buyers_set),
                'aff_commissions'       => round($aff_commissions, 2),
                'upgrade_revenue'       => round($upgrade_revenue, 2),
                'pending_deposits'      => $pending_deposits,
                'pending_a2c'           => $pending_a2c,
                'pending_wd'            => $pending_wd,
                'pending_total'         => $pending_deposits + $pending_a2c + $pending_wd,
                'drift_count'           => is_array($drift_alerts) ? count($drift_alerts) : 0,
                'include_test'          => (bool) $include_test,
            ),
            'chart_days'    => $chart_days,
            'services'      => array_values($service_map),
            'funding'       => array_values($funding_map),
            'packages'      => array_values($package_map),
            'top_customers' => $top_customers,
            'failures'      => array_slice(array_values($failure_map), 0, 8),
            'raw_rows'      => $rows,
        );
    }

    /**
     * Neutralize spreadsheet formula prefixes cleanly before writing CSV cells.
     */
    protected static function safe_csv_cell($val) {
        $str = (string) $val;
        if ('' !== $str && in_array($str[0], array('=', '+', '-', '@', "\t", "\r"), true)) {
            return "'" . $str;
        }
        return $str;
    }

    /**
     * Write a CSV row cleanly with formula-injection protection.
     */
    protected static function put_csv_row($fh, $cells) {
        fputcsv($fh, array_map(array(__CLASS__, 'safe_csv_cell'), $cells));
    }

    /**
     * Stream a complete Business Analytics + Transactions CSV download.
     */
    public static function stream_csv_export() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified via kovapoint_analytics_csv_nonce in admin_init handler before calling.
        $preset = isset($_GET['range']) ? sanitize_key(wp_unslash($_GET['range'])) : '30d';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified via kovapoint_analytics_csv_nonce in admin_init handler before calling.
        $from   = isset($_GET['from']) ? sanitize_text_field(wp_unslash($_GET['from'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified via kovapoint_analytics_csv_nonce in admin_init handler before calling.
        $to     = isset($_GET['to']) ? sanitize_text_field(wp_unslash($_GET['to'])) : '';
        $range  = self::resolve_date_range($preset, $from, $to);
        $report = self::build_report($range);
        $k      = $report['kpis'];

        $filename = sprintf('kovapoint-analytics-%s-to-%s.csv', $range['from'], $range['to']);
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');

        $fh = fopen('php://output', 'w');
        echo "\xEF\xBB\xBF";

        self::put_csv_row($fh, array('KovaPoint Business Analytics Report', $range['label'], $range['from'] . ' to ' . $range['to']));
        self::put_csv_row($fh, array());

        self::put_csv_row($fh, array('=== SUMMARY KPIs (REAL FUNDS ONLY) ===', 'Value'));
        self::put_csv_row($fh, array('Gross VTU Sales (NGN)', number_format($k['gross_sales'], 2, '.', '')));
        self::put_csv_row($fh, array('Completed VTU Orders', $k['completed_orders']));
        self::put_csv_row($fh, array('VTU Markup Profit (NGN)', number_format($k['vtu_profit'], 2, '.', '')));
        self::put_csv_row($fh, array('Package Upgrade Revenue (NGN)', number_format($k['upgrade_revenue'], 2, '.', '')));
        self::put_csv_row($fh, array('Marketplace Escrow Profit (NGN)', number_format($k['marketplace_profit'], 2, '.', '')));
        self::put_csv_row($fh, array('Deposit Surcharge Fees (NGN)', number_format($k['deposit_fee_profit'], 2, '.', '')));
        self::put_csv_row($fh, array('Affiliate Commissions Paid (NGN)', '-' . number_format($k['aff_commissions'], 2, '.', '')));
        self::put_csv_row($fh, array('Net Profit Earned (NGN)', number_format($k['net_profit'], 2, '.', '')));
        self::put_csv_row($fh, array('Average Margin (%)', $k['margin_pct'] . '%'));
        self::put_csv_row($fh, array('Wallet Deposits (NGN)', number_format($k['wallet_deposits'], 2, '.', '')));
        self::put_csv_row($fh, array('Customer Wallet Liability (NGN)', number_format($k['wallet_liability'], 2, '.', '')));
        self::put_csv_row($fh, array('KovaPoint Upstream Float (NGN)', null !== $k['upstream_float'] ? number_format($k['upstream_float'], 2, '.', '') : 'Not Synced'));
        self::put_csv_row($fh, array('Order Success Rate (%)', $k['success_rate'] . '%'));
        self::put_csv_row($fh, array('Failed / Auto-Refunded Orders', $k['failed_orders']));
        self::put_csv_row($fh, array('New Customer Signups', $k['new_users']));
        self::put_csv_row($fh, array('Active Buying Customers', $k['active_buyers']));
        self::put_csv_row($fh, array('Affiliate Commissions Credited (NGN)', number_format($k['aff_commissions'], 2, '.', '')));
        self::put_csv_row($fh, array());

        self::put_csv_row($fh, array('=== DAILY PERFORMANCE ===', 'Sales (NGN)', 'Net Profit (NGN)', 'Deposits (NGN)', 'Completed Orders'));
        foreach ($report['chart_days'] as $d) {
            self::put_csv_row($fh, array($d['date'], number_format($d['sales'], 2, '.', ''), number_format($d['profit'], 2, '.', ''), number_format($d['deposits'], 2, '.', ''), $d['orders']));
        }
        self::put_csv_row($fh, array());

        self::put_csv_row($fh, array('=== SERVICE BREAKDOWN ===', 'Completed Orders', 'Failed Orders', 'Success Rate (%)', 'Gross Sales (NGN)', 'Net Profit (NGN)', 'Margin (%)'));
        foreach ($report['services'] as $s) {
            $att = $s['orders'] + $s['failed'];
            $sr  = $att > 0 ? round(($s['orders'] / $att) * 100, 1) : 100.0;
            $mp  = $s['revenue'] > 0 ? round(($s['profit'] / $s['revenue']) * 100, 1) : 0.0;
            self::put_csv_row($fh, array($s['service'], $s['orders'], $s['failed'], $sr . '%', number_format($s['revenue'], 2, '.', ''), number_format($s['profit'], 2, '.', ''), $mp . '%'));
        }
        self::put_csv_row($fh, array());

        self::put_csv_row($fh, array('=== FUNDING CHANNELS ===', 'Deposits Count', 'Total Amount (NGN)'));
        foreach ($report['funding'] as $f) {
            self::put_csv_row($fh, array($f['channel'], $f['count'], number_format($f['amount'], 2, '.', '')));
        }
        self::put_csv_row($fh, array());

        self::put_csv_row($fh, array('=== TOP CUSTOMERS ===', 'Email', 'Package', 'Orders', 'Total Spend (NGN)', 'Profit Generated (NGN)', 'Current Wallet Balance (NGN)'));
        foreach ($report['top_customers'] as $c) {
            self::put_csv_row($fh, array($c['name'] . ' (@' . $c['login'] . ')', $c['email'], $c['package'], $c['orders'], number_format($c['spend'], 2, '.', ''), number_format($c['profit'], 2, '.', ''), number_format($c['balance'], 2, '.', '')));
        }
        self::put_csv_row($fh, array());

        self::put_csv_row($fh, array('=== TRANSACTIONS LEDGER ===', 'Date', 'Reference', 'Customer', 'Type', 'Service', 'Recipient', 'Amount (NGN)', 'Status', 'Channel', 'Description'));
        foreach ($report['raw_rows'] as $row) {
            self::put_csv_row($fh, array(
                $row->id,
                $row->created_at,
                $row->reference,
                $row->user_email ?: ($row->user_login ?: ('#' . $row->user_id)),
                $row->type,
                $row->service_code,
                $row->recipient,
                number_format((float) $row->amount, 2, '.', ''),
                $row->status,
                $row->channel,
                $row->description,
            ));
        }

        unset($fh);
    }

    /**
     * Render zero-dependency responsive SVG chart for Daily Revenue, Net Profit & Deposits.
     */
    protected static function render_svg_chart($days, $curr_sym = '₦') {
        $count = count($days);
        $w     = 840;
        $h     = 220;
        $pad_l = 52;
        $pad_r = 16;
        $pad_t = 18;
        $pad_b = 34;
        $pw    = $w - $pad_l - $pad_r;
        $ph    = $h - $pad_t - $pad_b;

        $max_val = 100.0;
        foreach ($days as $d) {
            $max_val = max($max_val, (float) $d['sales'], (float) $d['deposits'], (float) $d['profit']);
        }
        $max_val = ceil($max_val * 1.15);
        if ($max_val <= 0) {
            $max_val = 100;
        }

        $slot_w = $pw / max(1, $count);
        $bar_w  = max(3, min(18, ($slot_w * 0.36)));

        $profit_pts = array();
        ?>
        <div style="position:relative;">
            <svg viewBox="0 0 <?php echo (int) $w; ?> <?php echo (int) $h; ?>" style="width:100%;height:auto;max-height:250px;display:block;overflow:visible;" id="kp-analytics-svg">
                <?php for ($g = 0; $g <= 4; $g++) :
                    $y = $pad_t + ($ph * ($g / 4));
                    $v = $max_val * (1 - ($g / 4));
                    ?>
                    <line x1="<?php echo (int) $pad_l; ?>" y1="<?php echo esc_attr((string) round($y, 1)); ?>" x2="<?php echo (int) ($w - $pad_r); ?>" y2="<?php echo esc_attr((string) round($y, 1)); ?>" stroke="#e2e8f0" stroke-dasharray="3,3" />
                    <text x="<?php echo (int) ($pad_l - 8); ?>" y="<?php echo esc_attr((string) round($y + 4, 1)); ?>" text-anchor="end" font-size="10" fill="#64748b">
                        <?php echo esc_html($curr_sym . ($v >= 1000 ? round($v / 1000, 1) . 'k' : round($v))); ?>
                    </text>
                <?php endfor; ?>

                <?php foreach ($days as $idx => $d) :
                    $cx     = $pad_l + ($slot_w * ($idx + 0.5));
                    $h_sale = ($d['sales'] / $max_val) * $ph;
                    $h_dep  = ($d['deposits'] / $max_val) * $ph;
                    $y_sale = $pad_t + $ph - $h_sale;
                    $y_dep  = $pad_t + $ph - $h_dep;
                    $y_prof = $pad_t + $ph - (($d['profit'] / $max_val) * $ph);
                    $profit_pts[] = round($cx, 1) . ',' . round($y_prof, 1);
                    ?>
                    <g class="kp-chart-col"
                       data-date="<?php echo esc_attr($d['date']); ?>"
                       data-sales="<?php echo esc_attr($curr_sym . number_format($d['sales'], 2)); ?>"
                       data-profit="<?php echo esc_attr($curr_sym . number_format($d['profit'], 2)); ?>"
                       data-deposits="<?php echo esc_attr($curr_sym . number_format($d['deposits'], 2)); ?>"
                       data-orders="<?php echo esc_attr((string) $d['orders']); ?>">
                        <rect x="<?php echo esc_attr((string) round($cx - $bar_w - 1, 1)); ?>" y="<?php echo esc_attr((string) round($y_sale, 1)); ?>" width="<?php echo esc_attr((string) round($bar_w, 1)); ?>" height="<?php echo esc_attr((string) max(1, round($h_sale, 1))); ?>" rx="2" fill="#0f7640" opacity="0.9" />
                        <rect x="<?php echo esc_attr((string) round($cx + 1, 1)); ?>" y="<?php echo esc_attr((string) round($y_dep, 1)); ?>" width="<?php echo esc_attr((string) round($bar_w, 1)); ?>" height="<?php echo esc_attr((string) max(1, round($h_dep, 1))); ?>" rx="2" fill="#2563eb" opacity="0.65" />
                        <circle cx="<?php echo esc_attr((string) round($cx, 1)); ?>" cy="<?php echo esc_attr((string) round($y_prof, 1)); ?>" r="3" fill="#f59e0b" />
                        <rect x="<?php echo esc_attr((string) round($cx - ($slot_w / 2), 1)); ?>" y="<?php echo (int) $pad_t; ?>" width="<?php echo esc_attr((string) round($slot_w, 1)); ?>" height="<?php echo (int) $ph; ?>" fill="transparent" style="cursor:crosshair;" />
                    </g>
                    <?php if (0 === $idx || $idx === $count - 1 || ($count <= 14) || (0 === $idx % max(1, (int) ceil($count / 7)))) : ?>
                        <text x="<?php echo esc_attr((string) round($cx, 1)); ?>" y="<?php echo (int) ($h - 10); ?>" text-anchor="middle" font-size="10" fill="#64748b">
                            <?php echo esc_html(gmdate('M j', strtotime($d['date']))); ?>
                        </text>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if (count($profit_pts) > 1) : ?>
                    <polyline fill="none" stroke="#f59e0b" stroke-width="2.2" points="<?php echo esc_attr(implode(' ', $profit_pts)); ?>" pointer-events="none" />
                <?php endif; ?>
            </svg>
            <div id="kp-analytics-tip" style="display:none;position:absolute;top:6px;right:10px;background:#0f172a;color:#fff;padding:8px 12px;border-radius:8px;font-size:11.5px;line-height:1.5;pointer-events:none;box-shadow:0 6px 18px rgba(0,0,0,.2);"></div>
        </div>
        <?php
    }

    /**
     * Render Business Analytics Dashboard UI cleanly (standalone or embedded inside Dashboard tab).
     *
     * @param bool $embedded Whether rendered inside kovapoint_vtu_admin_dashboard() tabs.
     */
    public static function render_page($embedded = false) {
        if (! current_user_can('manage_options')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only analytics date-range filter parameters.
        $preset   = isset($_GET['range']) ? sanitize_key(wp_unslash($_GET['range'])) : '30d';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only analytics date-range filter parameter.
        $from     = isset($_GET['from']) ? sanitize_text_field(wp_unslash($_GET['from'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only analytics date-range filter parameter.
        $to       = isset($_GET['to']) ? sanitize_text_field(wp_unslash($_GET['to'])) : '';
        $range    = self::resolve_date_range($preset, $from, $to);
        $report   = self::build_report($range);
        $k        = $report['kpis'];
        $curr_sym = (string) get_option('kovapoint_currency_symbol', '₦');

        $csv_url = wp_nonce_url(
            add_query_arg(array(
                'page'                          => 'kovapoint-vtu',
                'kovapoint_export_analytics_csv' => '1',
                'range'                         => $range['preset'],
                'from'                          => $range['from'],
                'to'                            => $range['to'],
            ), admin_url('admin.php')),
            'kovapoint_analytics_csv_nonce'
        );
        $refresh_float_url = wp_nonce_url(
            add_query_arg(array(
                'page'                    => 'kovapoint-vtu',
                'kovapoint_refresh_float' => '1',
                'range'                   => $range['preset'],
                'from'                    => $range['from'],
                'to'                      => $range['to'],
            ), admin_url('admin.php')),
            'kovapoint_refresh_float_nonce'
        );

        $render_delta_badge = static function ($delta) {
            if (null === $delta) {
                return;
            }
            $up  = $delta >= 0;
            $bg  = $up ? '#ecfdf5' : '#fef2f2';
            $fg  = $up ? '#0f7640' : '#b91c1c';
            $sym = $up ? '↑ +' : '↓ ';
            echo '<span style="font-size:11px;font-weight:700;padding:2px 7px;border-radius:999px;background:' . esc_attr($bg) . ';color:' . esc_attr($fg) . ';">' . esc_html($sym . $delta . '%') . '</span>';
        };
        ?>
        <div class="<?php echo $embedded ? '' : 'wrap'; ?>" style="max-width: 1240px;">
            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice flag after nonce-verified action. ?>
            <?php if (! empty($_GET['float_refreshed'])) : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html__('Upstream KovaPoint float balance refreshed.', 'kovapoint-vtu'); ?></p></div>
            <?php endif; ?>

            <!-- Date Range Filter & CSV Export Bar -->
            <div style="background:#fff;border:1px solid #ccd0d4;border-radius:10px;padding:14px 18px;margin-bottom:18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                    <strong style="font-size:12.5px;color:#334155;margin-right:4px;"><?php echo esc_html__('Period:', 'kovapoint-vtu'); ?></strong>
                    <?php
                    $presets = array(
                        'today' => __('Today', 'kovapoint-vtu'),
                        '7d'    => __('7 Days', 'kovapoint-vtu'),
                        '30d'   => __('30 Days', 'kovapoint-vtu'),
                        'month' => __('This Month', 'kovapoint-vtu'),
                        'all'   => __('All Time', 'kovapoint-vtu'),
                    );
                    foreach ($presets as $pk => $plbl) :
                        $p_url = add_query_arg(array('page' => 'kovapoint-vtu', 'range' => $pk), admin_url('admin.php'));
                        $is_on = ($range['preset'] === $pk);
                        ?>
                        <a href="<?php echo esc_url($p_url); ?>" class="button <?php echo $is_on ? 'button-primary' : 'button-secondary'; ?>" style="<?php echo $is_on ? 'background:#0f7640;border-color:#0f7640;' : ''; ?>">
                            <?php echo esc_html($plbl); ?>
                        </a>
                    <?php endforeach; ?>

                    <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" style="display:inline-flex;gap:5px;align-items:center;margin-left:6px;">
                        <input type="hidden" name="page" value="kovapoint-vtu" />
                        <input type="hidden" name="range" value="custom" />
                        <input type="date" name="from" value="<?php echo esc_attr($range['from']); ?>" style="height:28px;font-size:12px;" />
                        <span>–</span>
                        <input type="date" name="to" value="<?php echo esc_attr($range['to']); ?>" style="height:28px;font-size:12px;" />
                        <button type="submit" class="button button-secondary"><?php echo esc_html__('Filter', 'kovapoint-vtu'); ?></button>
                    </form>
                </div>

                <div style="display:flex;gap:8px;align-items:center;">
                    <a href="<?php echo esc_url($refresh_float_url); ?>" class="button button-secondary">
                        &#8635; <?php echo esc_html__('Refresh Float', 'kovapoint-vtu'); ?>
                    </a>
                    <a href="<?php echo esc_url($csv_url); ?>" class="button button-primary" style="background:#0f172a;border-color:#0f172a;font-weight:700;">
                        &#8681; <?php echo esc_html__('Export CSV Report', 'kovapoint-vtu'); ?>
                    </a>
                </div>
            </div>

            <!-- Actionable Operational Alerts -->
            <?php
            $low_float = (null !== $k['upstream_float'] && $k['upstream_float'] < $k['wallet_liability']);
            if ($low_float || $k['pending_total'] > 0 || $k['drift_count'] > 0) :
                ?>
                <div style="display:grid;gap:10px;margin-bottom:18px;">
                    <?php if ($low_float) : ?>
                        <div style="background:#fef2f2;border:1px solid #fecaca;border-left:5px solid #dc2626;border-radius:8px;padding:12px 16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                            <div style="font-size:13px;color:#991b1b;">
                                <strong>&#9888; <?php echo esc_html__('Low Upstream Float Warning:', 'kovapoint-vtu'); ?></strong>
                                <?php printf(
                                    /* translators: 1: value 1, 2: value 2 (Your KovaPoint float (%1$s) is below total unspent customer wa...) */
                                    esc_html__('Your KovaPoint float (%1$s) is below total unspent customer wallet balances (%2$s). Top up your KovaPoint wallet so customer purchases never fail.', 'kovapoint-vtu'),
                                    '<strong>' . esc_html($curr_sym . number_format($k['upstream_float'], 2)) . '</strong>',
                                    '<strong>' . esc_html($curr_sym . number_format($k['wallet_liability'], 2)) . '</strong>'
                                ); ?>
                            </div>
                            <a href="<?php echo esc_url(kovapoint_get_portal_url('/portal/wallet')); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary" style="background:#dc2626;border-color:#dc2626;">
                                <?php echo esc_html__('Fund KovaPoint Wallet', 'kovapoint-vtu'); ?> &rarr;
                            </a>
                        </div>
                    <?php endif; ?>

                    <?php if ($k['pending_total'] > 0 || $k['drift_count'] > 0) : ?>
                        <div style="background:#fffbeb;border:1px solid #fde68a;border-left:5px solid #f59e0b;border-radius:8px;padding:12px 16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;font-size:13px;color:#92400e;">
                            <div>
                                <strong>&#128276; <?php echo esc_html__('Pending Business Actions:', 'kovapoint-vtu'); ?></strong>
                                <?php if ($k['pending_deposits'] > 0) : ?>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-customers&tab=wallets')); ?>" style="color:#92400e;font-weight:700;margin-left:8px;">
                                        <?php
                                        /* translators: %d: count/number (%d Manual Deposit(s)) */
                                        printf(esc_html__('%d Manual Deposit(s)', 'kovapoint-vtu'), absint($k['pending_deposits'])); ?> &rarr;
                                    </a>
                                <?php endif; ?>
                                <?php if ($k['pending_a2c'] > 0) : ?>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-transactions&tab=airtime_cash')); ?>" style="color:#92400e;font-weight:700;margin-left:8px;">
                                        <?php
                                        /* translators: %d: count/number (%d Airtime-to-Cash Request(s)) */
                                        printf(esc_html__('%d Airtime-to-Cash Request(s)', 'kovapoint-vtu'), absint($k['pending_a2c'])); ?> &rarr;
                                    </a>
                                <?php endif; ?>
                                <?php if ($k['pending_wd'] > 0) : ?>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pro-growth')); ?>" style="color:#92400e;font-weight:700;margin-left:8px;">
                                        <?php
                                        /* translators: %d: count/number (%d Withdrawal Payout(s)) */
                                        printf(esc_html__('%d Withdrawal Payout(s)', 'kovapoint-vtu'), absint($k['pending_wd'])); ?> &rarr;
                                    </a>
                                <?php endif; ?>
                                <?php if ($k['drift_count'] > 0) : ?>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pricebook')); ?>" style="color:#92400e;font-weight:700;margin-left:8px;">
                                        <?php
                                        /* translators: %d: count/number (%d Wholesale Price Drift Alert(s)) */
                                        printf(esc_html__('%d Wholesale Price Drift Alert(s)', 'kovapoint-vtu'), absint($k['drift_count'])); ?> &rarr;
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Executive KPI Cards Grid -->
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:20px;">
                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:16px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                        <span style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;">Gross VTU Sales</span>
                        <?php $render_delta_badge($k['sales_delta']); ?>
                    </div>
                    <div style="font-size:24px;font-weight:800;color:#0f172a;"><?php echo esc_html($curr_sym . number_format($k['gross_sales'], 2)); ?></div>
                    <div style="font-size:12px;color:#64748b;margin-top:4px;"><?php echo esc_html(number_format($k['completed_orders']) . ' completed orders'); ?></div>
                </div>

                <div style="background:#fff;border:1px solid #cbd5e1;border-left:4px solid #0f7640;border-radius:10px;padding:16px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                        <span style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;">Net Profit (Real Users)</span>
                        <span style="font-size:11px;font-weight:700;padding:2px 7px;border-radius:999px;background:#ecfdf5;color:#0f7640;"><?php echo esc_html($k['margin_pct']); ?>% Margin</span>
                    </div>
                    <div style="font-size:24px;font-weight:800;color:#0f7640;"><?php echo esc_html($curr_sym . number_format($k['net_profit'], 2)); ?></div>
                    <div style="font-size:11px;color:#475569;margin-top:4px;line-height:1.45;">
                        <?php echo esc_html__('VTU:', 'kovapoint-vtu') . ' ' . esc_html($curr_sym . number_format($k['vtu_profit'], 2)); ?>
                        &bull; <?php echo esc_html__('Upgrades:', 'kovapoint-vtu') . ' ' . esc_html($curr_sym . number_format($k['upgrade_revenue'], 2)); ?>
                        <br/><?php echo esc_html__('Escrow/Fees:', 'kovapoint-vtu') . ' ' . esc_html($curr_sym . number_format($k['marketplace_profit'] + $k['deposit_fee_profit'], 2)); ?>
                        &bull; <?php echo esc_html__('Aff:', 'kovapoint-vtu') . ' -' . esc_html($curr_sym . number_format($k['aff_commissions'], 2)); ?>
                    </div>
                </div>

                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:16px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                        <span style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;">Wallet Deposits</span>
                        <?php $render_delta_badge($k['deposits_delta']); ?>
                    </div>
                    <div style="font-size:24px;font-weight:800;color:#1d4ed8;"><?php echo esc_html($curr_sym . number_format($k['wallet_deposits'], 2)); ?></div>
                    <div style="font-size:12px;color:#64748b;margin-top:4px;"><?php echo esc_html(number_format($k['deposit_count']) . ' funded credits'); ?></div>
                </div>

                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:16px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                        <span style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;">Float vs. Customer Wallets</span>
                        <?php if (null !== $k['float_coverage_pct']) : ?>
                            <span style="font-size:10.5px;font-weight:700;padding:2px 7px;border-radius:999px;background:<?php echo $k['float_coverage_pct'] >= 100 ? '#ecfdf5' : '#fef2f2'; ?>;color:<?php echo $k['float_coverage_pct'] >= 100 ? '#0f7640' : '#b91c1c'; ?>;">
                                <?php echo esc_html($k['float_coverage_pct']); ?>% Covered
                            </span>
                        <?php endif; ?>
                    </div>
                    <div style="font-size:20px;font-weight:800;color:#0f172a;">
                        <?php echo null !== $k['upstream_float'] ? esc_html($curr_sym . number_format($k['upstream_float'], 2)) : esc_html__('Not Synced', 'kovapoint-vtu'); ?>
                    </div>
                    <div style="font-size:12px;color:#64748b;margin-top:4px;">
                        <?php echo esc_html__('User Liability: ', 'kovapoint-vtu'); ?><strong><?php echo esc_html($curr_sym . number_format($k['wallet_liability'], 2)); ?></strong>
                        <?php if (null !== $k['net_float_position']) : ?>
                            <div style="font-size:11px;margin-top:2px;font-weight:700;color:<?php echo $k['net_float_position'] >= 0 ? '#0f7640' : '#b91c1c'; ?>;">
                                <?php echo ($k['net_float_position'] >= 0 ? '+' : '-') . esc_html($curr_sym . number_format(abs($k['net_float_position']), 2)); ?> net float
                            </div>
                        <?php endif; ?>
                        <?php if ($k['admin_wallet_excluded'] > 0) : ?>
                            <div style="font-size:10.5px;color:#b45309;margin-top:2px;">
                                <?php echo esc_html__('Admin wallet excluded: ', 'kovapoint-vtu') . esc_html($curr_sym . number_format($k['admin_wallet_excluded'], 2)); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:16px;">
                    <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;margin-bottom:6px;">Success Rate</div>
                    <div style="font-size:24px;font-weight:800;color:<?php echo $k['success_rate'] >= 95 ? '#0f7640' : ($k['success_rate'] >= 85 ? '#b45309' : '#b91c1c'); ?>;">
                        <?php echo esc_html($k['success_rate']); ?>%
                    </div>
                    <div style="font-size:12px;color:#64748b;margin-top:4px;"><?php echo esc_html($k['failed_orders'] . ' failed • ' . $k['pending_orders'] . ' pending'); ?></div>
                </div>

                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:16px;">
                    <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;margin-bottom:6px;">Customers &amp; Activity</div>
                    <div style="font-size:24px;font-weight:800;color:#0f172a;"><?php echo esc_html(number_format($k['total_users'])); ?></div>
                    <div style="font-size:12px;color:#64748b;margin-top:4px;"><?php echo esc_html($k['active_buyers'] . ' buyers • +' . $k['new_users'] . ' new'); ?></div>
                </div>
            </div>

            <!-- Interactive Daily Trend Chart -->
            <div style="background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:18px 20px;margin-bottom:20px;">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
                    <div>
                        <h3 style="margin:0;font-size:15px;color:#0f172a;"><?php echo esc_html__('Daily Revenue, Net Profit & Wallet Deposits', 'kovapoint-vtu'); ?></h3>
                        <span style="font-size:12px;color:#64748b;"><?php echo esc_html__('Hover any day bar to inspect exact figures.', 'kovapoint-vtu'); ?></span>
                    </div>
                    <div style="display:flex;gap:14px;font-size:12px;font-weight:600;color:#475569;">
                        <span><span style="display:inline-block;width:10px;height:10px;background:#0f7640;border-radius:2px;margin-right:4px;"></span>Sales</span>
                        <span><span style="display:inline-block;width:10px;height:10px;background:#2563eb;opacity:.7;border-radius:2px;margin-right:4px;"></span>Deposits</span>
                        <span><span style="display:inline-block;width:10px;height:3px;background:#f59e0b;vertical-align:middle;margin-right:4px;"></span>Net Profit</span>
                    </div>
                </div>
                <?php self::render_svg_chart($report['chart_days'], $curr_sym); ?>
            </div>

            <!-- Service Breakdown & Funding Channels -->
            <div style="display:grid;grid-template-columns:1.35fr 1fr;gap:16px;margin-bottom:20px;">
                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:10px;overflow:hidden;">
                    <div style="padding:14px 18px;border-bottom:1px solid #e2e8f0;background:#f8fafc;">
                        <strong style="font-size:14px;color:#0f172a;"><?php echo esc_html__('Service Performance & Profitability', 'kovapoint-vtu'); ?></strong>
                    </div>
                    <table class="widefat striped" style="border:none;">
                        <thead>
                            <tr>
                                <th>Service</th>
                                <th style="text-align:center;">Orders</th>
                                <th style="text-align:center;">Success</th>
                                <th style="text-align:right;">Sales</th>
                                <th style="text-align:right;">Net Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($report['services'])) : ?>
                                <tr><td colspan="5" style="text-align:center;padding:24px;color:#64748b;">No service orders recorded in this period.</td></tr>
                            <?php else : ?>
                                <?php foreach ($report['services'] as $s) :
                                    $att = $s['orders'] + $s['failed'];
                                    $sr  = $att > 0 ? round(($s['orders'] / $att) * 100, 1) : 100.0;
                                    ?>
                                    <tr>
                                        <td><strong><?php echo esc_html($s['service']); ?></strong></td>
                                        <td style="text-align:center;"><?php echo esc_html((string) $s['orders']); ?><?php echo $s['failed'] > 0 ? ' <span style="color:#b91c1c;font-size:11px;">(' . (int) $s['failed'] . ' fail)</span>' : ''; ?></td>
                                        <td style="text-align:center;font-weight:700;color:<?php echo $sr >= 95 ? '#0f7640' : '#b45309'; ?>;"><?php echo esc_html($sr); ?>%</td>
                                        <td style="text-align:right;"><?php echo esc_html($curr_sym . number_format($s['revenue'], 2)); ?></td>
                                        <td style="text-align:right;font-weight:700;color:#0f7640;"><?php echo esc_html($curr_sym . number_format($s['profit'], 2)); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:10px;overflow:hidden;">
                    <div style="padding:14px 18px;border-bottom:1px solid #e2e8f0;background:#f8fafc;">
                        <strong style="font-size:14px;color:#0f172a;"><?php echo esc_html__('Wallet Funding Gateways Mix', 'kovapoint-vtu'); ?></strong>
                    </div>
                    <div style="padding:14px 18px;">
                        <?php if (empty($report['funding'])) : ?>
                            <p style="color:#64748b;font-size:13px;margin:8px 0;">No completed wallet deposits recorded in this period.</p>
                        <?php else : ?>
                            <div style="display:grid;gap:12px;">
                                <?php foreach ($report['funding'] as $f) :
                                    $pct = $k['wallet_deposits'] > 0 ? round(($f['amount'] / $k['wallet_deposits']) * 100, 1) : 0;
                                    ?>
                                    <div>
                                        <div style="display:flex;justify-content:space-between;font-size:12.5px;margin-bottom:4px;">
                                            <strong><?php echo esc_html($f['channel']); ?> <span style="color:#64748b;font-weight:500;">(<?php echo esc_html((string) $f['count']); ?>)</span></strong>
                                            <span><strong><?php echo esc_html($curr_sym . number_format($f['amount'], 2)); ?></strong> (<?php echo esc_html($pct); ?>%)</span>
                                        </div>
                                        <div style="height:8px;background:#f1f5f9;border-radius:999px;overflow:hidden;">
                                            <div style="height:100%;width:<?php echo esc_attr(min(100, $pct)); ?>%;background:#2563eb;border-radius:999px;"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (! empty($report['packages'])) : ?>
                            <div style="margin-top:20px;padding-top:14px;border-top:1px solid #e2e8f0;">
                                <strong style="display:block;font-size:13px;color:#0f172a;margin-bottom:8px;"><?php echo esc_html__('Sales by Customer Package', 'kovapoint-vtu'); ?></strong>
                                <?php foreach ($report['packages'] as $pkg) : ?>
                                    <div style="display:flex;justify-content:space-between;font-size:12px;padding:4px 0;border-bottom:1px dashed #f1f5f9;">
                                        <span><?php echo esc_html(ucwords(str_replace('_', ' ', $pkg['slug']))); ?> (<?php echo esc_html((string) $pkg['orders']); ?>)</span>
                                        <strong><?php echo esc_html($curr_sym . number_format($pkg['revenue'], 2)); ?></strong>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Top Customers & Failure Diagnostics -->
            <div style="display:grid;grid-template-columns:1.35fr 1fr;gap:16px;">
                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:10px;overflow:hidden;">
                    <div style="padding:14px 18px;border-bottom:1px solid #e2e8f0;background:#f8fafc;display:flex;justify-content:space-between;align-items:center;">
                        <strong style="font-size:14px;color:#0f172a;"><?php echo esc_html__('Top Customers / Agents in Period', 'kovapoint-vtu'); ?></strong>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-customers')); ?>" style="font-size:12px;font-weight:600;text-decoration:none;">Manage All &rarr;</a>
                    </div>
                    <table class="widefat striped" style="border:none;">
                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th>Package</th>
                                <th style="text-align:center;">Orders</th>
                                <th style="text-align:right;">Total Spend</th>
                                <th style="text-align:right;">Wallet</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($report['top_customers'])) : ?>
                                <tr><td colspan="5" style="text-align:center;padding:24px;color:#64748b;">No purchasing customers in this period.</td></tr>
                            <?php else : ?>
                                <?php foreach ($report['top_customers'] as $c) : ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo esc_html($c['name']); ?></strong>
                                            <div style="font-size:11px;color:#64748b;">@<?php echo esc_html($c['login']); ?></div>
                                        </td>
                                        <td><span style="font-size:11px;font-weight:600;background:#f1f5f9;padding:2px 7px;border-radius:999px;"><?php echo esc_html($c['package']); ?></span></td>
                                        <td style="text-align:center;font-weight:700;"><?php echo esc_html((string) $c['orders']); ?></td>
                                        <td style="text-align:right;font-weight:700;color:#0f7640;"><?php echo esc_html($curr_sym . number_format($c['spend'], 2)); ?></td>
                                        <td style="text-align:right;color:#334155;"><?php echo esc_html($curr_sym . number_format($c['balance'], 2)); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:10px;overflow:hidden;">
                    <div style="padding:14px 18px;border-bottom:1px solid #e2e8f0;background:#f8fafc;display:flex;justify-content:space-between;align-items:center;">
                        <strong style="font-size:14px;color:#0f172a;"><?php echo esc_html__('Failure Diagnostics (Auto-Refunded)', 'kovapoint-vtu'); ?></strong>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-transactions&tx_status=failed')); ?>" style="font-size:12px;font-weight:600;text-decoration:none;">Inspect Logs &rarr;</a>
                    </div>
                    <div style="padding:14px 18px;">
                        <?php if (empty($report['failures'])) : ?>
                            <p style="color:#0f7640;font-weight:600;font-size:13px;margin:8px 0;">&#10003; Zero failed orders recorded in this period.</p>
                        <?php else : ?>
                            <div style="display:grid;gap:10px;">
                                <?php foreach ($report['failures'] as $fl) : ?>
                                    <div style="border:1px solid #fecaca;background:#fef2f2;border-radius:8px;padding:10px 12px;font-size:12px;">
                                        <div style="display:flex;justify-content:space-between;font-weight:700;color:#991b1b;margin-bottom:3px;">
                                            <span><?php echo esc_html($fl['service']); ?></span>
                                            <span><?php echo esc_html($fl['count'] . 'x (' . $curr_sym . number_format($fl['amount'], 2) . ')'); ?></span>
                                        </div>
                                        <div style="color:#7f1d1d;line-height:1.4;"><?php echo esc_html($fl['reason']); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}
