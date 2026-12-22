<?php
/**
 * KovaPoint Scheduled Reconciliation & Operational Monitors (WP-Cron)
 *
 * 1. Reconciles pending VTU debit orders older than 2 minutes via KovaPoint API
 *    (completes confirmed orders or auto-refunds confirmed upstream failures).
 * 2. Monitors upstream KovaPoint float balance against customer wallet liability
 *    and alerts the business owner via email (throttled every 6 hours).
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Cron {

    const HOOK_RECONCILE     = 'kovapoint_cron_reconcile_hook';
    const HOOK_FLOAT_MONITOR = 'kovapoint_cron_float_monitor_hook';

    /**
     * Register WP-Cron schedule interval, event hooks, and activation check.
     */
    public static function init() {
        add_filter('cron_schedules', array(__CLASS__, 'add_schedules'));
        add_action('init', array(__CLASS__, 'ensure_scheduled'));
        add_action(self::HOOK_RECONCILE, array(__CLASS__, 'run_reconciliation'));
        add_action(self::HOOK_FLOAT_MONITOR, array(__CLASS__, 'run_float_monitor'));
    }

    /**
     * Register custom 15-minute WP-Cron recurrence interval.
     *
     * @param array<string, array<string, mixed>> $schedules Existing WP schedules.
     * @return array<string, array<string, mixed>>
     */
    public static function add_schedules($schedules) {
        if (! isset($schedules['kovapoint_every_15m'])) {
            $schedules['kovapoint_every_15m'] = array(
                'interval' => 15 * MINUTE_IN_SECONDS,
                'display'  => __('Every 15 Minutes (KovaPoint VTU)', 'kovapoint-vtu'),
            );
        }
        return $schedules;
    }

    /**
     * Schedule recurring events once without duplicate cron entries.
     */
    public static function ensure_scheduled() {
        if (! wp_next_scheduled(self::HOOK_RECONCILE)) {
            wp_schedule_event(time() + 120, 'kovapoint_every_15m', self::HOOK_RECONCILE);
        }
        if (! wp_next_scheduled(self::HOOK_FLOAT_MONITOR)) {
            wp_schedule_event(time() + 300, 'hourly', self::HOOK_FLOAT_MONITOR);
        }
    }

    /**
     * Clear scheduled events cleanly on plugin deactivation.
     */
    public static function clear_scheduled() {
        wp_clear_scheduled_hook(self::HOOK_RECONCILE);
        wp_clear_scheduled_hook(self::HOOK_FLOAT_MONITOR);
    }

    /**
     * Reconcile stuck pending VTU orders against KovaPoint upstream transaction status.
     *
     * @param object|null $api_override Optional mock/override API client implementing get_transaction().
     * @return array<string, int> Summary counters: checked, completed, refunded, still_pending.
     */
    public static function run_reconciliation($api_override = null) {
        global $wpdb;

        $summary = array(
            'checked'       => 0,
            'completed'     => 0,
            'refunded'      => 0,
            'still_pending' => 0,
        );

        $api_key = trim((string) get_option('kovapoint_api_key', ''));
        if (! $api_override && '' === $api_key) {
            return $summary;
        }

        $api = $api_override ?: kovapoint_api();
        if (! is_object($api) || ! method_exists($api, 'get_transaction')) {
            return $summary;
        }

        $tx_tbl = $wpdb->prefix . 'kovapoint_transactions';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tx_tbl)) !== $tx_tbl) {
            return $summary;
        }

        $cutoff_old = gmdate('Y-m-d H:i:s', time() - (7 * DAY_IN_SECONDS));
        $cutoff_new = gmdate('Y-m-d H:i:s', time() - (2 * MINUTE_IN_SECONDS));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}kovapoint_transactions
             WHERE type = 'debit'
               AND status = 'pending'
               AND service_code NOT IN ('wallet_funding', 'p2p_transfer', 'withdrawal', 'package_upgrade', 'airtime_to_cash', 'own_portal')
               AND created_at >= %s
               AND created_at <= %s
             ORDER BY id ASC
             LIMIT 20",
            $cutoff_old,
            $cutoff_new
        ));

        if (empty($rows)) {
            $health = get_option('kovapoint_cron_health', array());
            if (! is_array($health)) {
                $health = array();
            }
            $health['last_reconcile_at'] = current_time('mysql');
            $health['last_summary']      = $summary;
            update_option('kovapoint_cron_health', $health, false);
            return $summary;
        }

        $wallet_mgr = new Kovapoint_Wallet();
        $success_states = array('completed', 'success', 'successful', 'delivered');
        $failed_states  = array('failed', 'error', 'reversed', 'refunded', 'cancelled', 'canceled');

        foreach ($rows as $row) {
            $summary['checked']++;
            $meta = json_decode((string) ($row->metadata ?? ''), true);
            if (! is_array($meta)) {
                $meta = array();
            }

            $lookup_ref = ! empty($meta['upstream_reference']) ? (string) $meta['upstream_reference'] : (string) $row->reference;
            $res        = $api->get_transaction($lookup_ref);
            if (empty($res['success']) || empty($res['data']) || ! is_array($res['data'])) {
                $summary['still_pending']++;
                continue;
            }

            $data   = $res['data'];
            $dmeta  = is_array($data['metadata'] ?? null) ? $data['metadata'] : array();
            $status = strtolower(trim((string) ($data['status'] ?? '')));

            if (in_array($status, $success_states, true)) {
                $meta['upstream_status'] = sanitize_text_field($status);
                $meta['reconciled_at']   = current_time('mysql');

                $token = sanitize_text_field((string) ($data['token'] ?? ($dmeta['token'] ?? ($dmeta['purchased_token'] ?? ($data['purchased_code'] ?? '')))));
                if ('' !== $token && empty($meta['token'])) {
                    $meta['token'] = $token;
                }
                if (! empty($data['provider_reference']) && empty($meta['provider_reference'])) {
                    $meta['provider_reference'] = sanitize_text_field((string) $data['provider_reference']);
                }

                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
                $wpdb->update(
                    $tx_tbl,
                    array(
                        'status'   => 'completed',
                        'metadata' => wp_json_encode($meta),
                    ),
                    array('id' => (int) $row->id, 'status' => 'pending'),
                    array('%s', '%s'),
                    array('%d', '%s')
                );
                $summary['completed']++;
                do_action('kovapoint_vtu_order_reconciled', $row, 'completed', $meta);
            } elseif (in_array($status, $failed_states, true)) {
                $reason = sanitize_text_field((string) ($data['failure_reason'] ?? ($data['message'] ?? __('Upstream transaction failed during reconciliation.', 'kovapoint-vtu'))));
                $meta['upstream_status'] = sanitize_text_field($status);
                $meta['failure_reason']  = $reason;
                $meta['reconciled_at']   = current_time('mysql');

                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
                $updated = $wpdb->update(
                    $tx_tbl,
                    array(
                        'status'   => 'failed',
                        'metadata' => wp_json_encode($meta),
                    ),
                    array('id' => (int) $row->id, 'status' => 'pending'),
                    array('%s', '%s'),
                    array('%d', '%s')
                );

                if ($updated) {
                    $wallet_mgr->credit(
                        (int) $row->user_id,
                        (float) $row->amount,
                        'Auto-Refund: Upstream failed (' . $row->recipient . ')',
                        'REF_' . $row->reference,
                        'system_refund',
                        array(
                            'related_reference' => $row->reference,
                            'failure_reason'    => $reason,
                            'reconciled'        => true,
                        )
                    );
                    $summary['refunded']++;
                    do_action('kovapoint_vtu_order_reconciled', $row, 'failed', $meta);
                }
            } else {
                $summary['still_pending']++;
            }
        }

        $health = get_option('kovapoint_cron_health', array());
        if (! is_array($health)) {
            $health = array();
        }
        $health['last_reconcile_at'] = current_time('mysql');
        $health['last_summary']      = $summary;
        update_option('kovapoint_cron_health', $health, false);

        return $summary;
    }

    /**
     * Return WP-Cron scheduling and last-run health diagnostics.
     *
     * @return array<string, mixed>
     */
    public static function get_health_status() {
        $saved            = get_option('kovapoint_cron_health', array());
        $next_reconcile   = wp_next_scheduled(self::HOOK_RECONCILE);
        $next_float       = wp_next_scheduled(self::HOOK_FLOAT_MONITOR);
        $last_reconcile   = is_array($saved) ? ($saved['last_reconcile_at'] ?? null) : null;
        $last_float       = is_array($saved) ? ($saved['last_float_at'] ?? null) : null;
        $wp_cron_disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;

        return array(
            'last_reconcile_at' => $last_reconcile,
            'last_float_at'     => $last_float,
            'next_reconcile_at' => $next_reconcile ? gmdate('Y-m-d H:i:s', (int) $next_reconcile) : null,
            'next_float_at'     => $next_float ? gmdate('Y-m-d H:i:s', (int) $next_float) : null,
            'wp_cron_disabled'  => $wp_cron_disabled,
            'last_summary'      => is_array($saved) ? ($saved['last_summary'] ?? array()) : array(),
        );
    }

    /**
     * Check upstream KovaPoint wallet float vs customer liability and notify admin when low.
     *
     * @param float|null $override_float Optional float override for deterministic tests.
     * @return array<string, mixed>
     */
    public static function run_float_monitor($override_float = null) {
        global $wpdb;

        $result = array(
            'checked'        => false,
            'alert_sent'     => false,
            'upstream_float' => null,
            'liability'      => 0.0,
        );

        $api_key = trim((string) get_option('kovapoint_api_key', ''));
        if (null === $override_float && '' === $api_key) {
            return $result;
        }

        $float_val = $override_float;
        if (null === $float_val) {
            $res = kovapoint_api()->get_wallet_balance();
            if (empty($res['success']) || ! isset($res['data']['wallet_balance'])) {
                return $result;
            }
            $float_val = floatval($res['data']['wallet_balance']);

            $conn = get_transient('kovapoint_connection_status');
            if (is_array($conn)) {
                $conn['wallet'] = $res['data'];
                set_transient('kovapoint_connection_status', $conn, 30 * MINUTE_IN_SECONDS);
            }
        } else {
            $float_val = floatval($float_val);
        }

        $wallets_tbl = $wpdb->prefix . 'kovapoint_wallets';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $liability   = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wallets_tbl)) === $wallets_tbl)
            ? floatval($wpdb->get_var("SELECT COALESCE(SUM(balance), 0) FROM {$wpdb->prefix}kovapoint_wallets WHERE balance > 0"))
            : 0.0;

        $threshold = max(0.0, floatval(get_option('kovapoint_low_float_threshold', 5000)));
        $is_low    = ($float_val < $liability) || ($threshold > 0 && $float_val < $threshold);

        $result['checked']        = true;
        $result['upstream_float'] = round($float_val, 2);
        $result['liability']      = round($liability, 2);
        $result['is_low']         = $is_low;

        $health                   = get_option('kovapoint_cron_health', array());
        if (! is_array($health)) {
            $health = array();
        }
        $health['last_float_at'] = current_time('mysql');
        update_option('kovapoint_cron_health', $health, false);

        if ($is_low && ! get_transient('kovapoint_low_float_alert_sent')) {
            $to = sanitize_email((string) get_option('kovapoint_support_email', ''));
            if ('' === $to) {
                $to = sanitize_email((string) get_option('admin_email', ''));
            }
            if ('' !== $to) {
                $biz      = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
                $curr_sym = (string) get_option('kovapoint_currency_symbol', '₦');
                $subject  = sprintf('[%s] Low Upstream Float Warning (%s%s remaining)', $biz, $curr_sym, number_format($float_val, 2));
                $body     = sprintf(
                    "Hello %s Admin,\n\nYour KovaPoint upstream wallet balance is running low and may prevent automated VTU orders:\n\n"
                    . "- Current Upstream Float: %s%s\n"
                    . "- Total Customer Wallet Liability: %s%s\n"
                    . "- Alert Threshold: %s%s\n\n"
                    . "Please fund your KovaPoint reseller wallet and refresh your Analytics dashboard:\n%s\n",
                    $biz,
                    $curr_sym,
                    number_format($float_val, 2),
                    $curr_sym,
                    number_format($liability, 2),
                    $curr_sym,
                    number_format($threshold, 2),
                    admin_url('admin.php?page=kovapoint-vtu')
                );
                $sent = wp_mail($to, $subject, $body);
                if ($sent) {
                    set_transient('kovapoint_low_float_alert_sent', 1, 6 * HOUR_IN_SECONDS);
                    $result['alert_sent'] = true;
                }
            }
        }

        return $result;
    }
}
