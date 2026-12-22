<?php
/**
 * KovaPoint WP Admin Transactions & API Payload Inspector
 *
 * Adds "Transactions" under KovaPoint VTU so site owners can filter all customer orders
 * (successful, failed, pending, refunds), view exact failure/success reasons, and inspect
 * the full raw JSON metadata returned from the KovaPoint upstream API.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Transactions_Admin {

    /**
     * Hook submenu registration under KovaPoint VTU.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'register_menu'), 15);
    }

    /**
     * Register KovaPoint VTU -> Transactions submenu page (with pending Airtime-to-Cash indicator).
     */
    public static function register_menu() {
        $badge = '';
        if (class_exists('Kovapoint_Airtime_Cash') && method_exists('Kovapoint_Airtime_Cash', 'count_pending_requests')) {
            $pending_count = Kovapoint_Airtime_Cash::count_pending_requests();
            if ($pending_count > 0) {
                $badge = sprintf(' <span class="awaiting-mod count-%1$d"><span class="pending-count">%1$d</span></span>', $pending_count);
            }
        }
        add_submenu_page(
            'kovapoint-vtu',
            __('Transactions, API Logs & Queues', 'kovapoint-vtu'),
            __('Transactions', 'kovapoint-vtu') . $badge,
            'manage_options',
            'kovapoint-transactions',
            array(__CLASS__, 'render_page')
        );
    }

    /**
     * Render searchable, filterable WP Admin transactions ledger + JSON payload inspector modal.
     */
    public static function render_page() {
        $has_a2c    = class_exists('Kovapoint_Airtime_Cash');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab selector.
        $active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'transactions';
        if ('airtime_cash' === $active_tab && $has_a2c) {
            ?>
            <div class="wrap" style="max-width: 1220px;">
                <h1 style="margin-bottom:12px;"><?php echo esc_html__('Transactions & Airtime-to-Cash Queue', 'kovapoint-vtu'); ?></h1>
                <h2 class="nav-tab-wrapper" style="margin-bottom:18px;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-transactions')); ?>" class="nav-tab"><?php echo esc_html__('VTU Orders & API Logs', 'kovapoint-vtu'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-transactions&tab=airtime_cash')); ?>" class="nav-tab nav-tab-active"><?php echo esc_html__('Airtime to Cash Queue', 'kovapoint-vtu'); ?></a>
                    <?php if (class_exists('Kovapoint_Pro_Growth')) : ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pro-growth')); ?>" class="nav-tab"><?php echo esc_html__('Withdrawal Payouts', 'kovapoint-vtu'); ?> &rarr;</a>
                    <?php endif; ?>
                </h2>
                <?php Kovapoint_Airtime_Cash::render_admin_screen(true); ?>
            </div>
            <?php
            return;
        }

        global $wpdb;

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status filter query parameter.
        $status_filter = isset($_GET['tx_status']) ? sanitize_key(wp_unslash($_GET['tx_status'])) : 'all';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search query parameter.
        $search_q      = isset($_GET['s']) ? trim(sanitize_text_field(wp_unslash($_GET['s']))) : '';
        $has_status    = in_array($status_filter, array('successful', 'failed', 'pending'), true);
        $has_search    = '' !== $search_q;
        $like          = $has_search ? '%' . $wpdb->esc_like($search_q) . '%' : '';

        if ($has_status && $has_search) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT t.*, u.user_login, u.user_email, u.display_name
                 FROM {$wpdb->prefix}kovapoint_transactions t
                 LEFT JOIN {$wpdb->users} u ON t.user_id = u.ID
                 WHERE t.status = %s
                   AND (t.reference LIKE %s OR t.recipient LIKE %s OR t.description LIKE %s OR t.service_code LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s)
                 ORDER BY t.id DESC
                 LIMIT 100",
                $status_filter,
                $like,
                $like,
                $like,
                $like,
                $like,
                $like
            ));
        } elseif ($has_status) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT t.*, u.user_login, u.user_email, u.display_name
                 FROM {$wpdb->prefix}kovapoint_transactions t
                 LEFT JOIN {$wpdb->users} u ON t.user_id = u.ID
                 WHERE t.status = %s
                 ORDER BY t.id DESC
                 LIMIT 100",
                $status_filter
            ));
        } elseif ($has_search) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT t.*, u.user_login, u.user_email, u.display_name
                 FROM {$wpdb->prefix}kovapoint_transactions t
                 LEFT JOIN {$wpdb->users} u ON t.user_id = u.ID
                 WHERE (t.reference LIKE %s OR t.recipient LIKE %s OR t.description LIKE %s OR t.service_code LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s)
                 ORDER BY t.id DESC
                 LIMIT 100",
                $like,
                $like,
                $like,
                $like,
                $like,
                $like
            ));
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
            $rows = $wpdb->get_results(
                "SELECT t.*, u.user_login, u.user_email, u.display_name
                 FROM {$wpdb->prefix}kovapoint_transactions t
                 LEFT JOIN {$wpdb->users} u ON t.user_id = u.ID
                 ORDER BY t.id DESC
                 LIMIT 100"
            );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $counts = $wpdb->get_row("SELECT COUNT(*) AS total, SUM(CASE WHEN status='successful' THEN 1 ELSE 0 END) AS ok_cnt, SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) AS fail_cnt, COALESCE(SUM(CASE WHEN status='successful' AND type='debit' THEN amount ELSE 0 END), 0) AS vend_vol FROM {$wpdb->prefix}kovapoint_transactions");
        ?>
        <div class="wrap" style="max-width: 1220px;">
            <h1 style="margin-bottom:12px;"><?php echo esc_html__('Transactions & KovaPoint API Payload Inspector', 'kovapoint-vtu'); ?></h1>
            <?php if ($has_a2c || class_exists('Kovapoint_Pro_Growth')) : ?>
                <h2 class="nav-tab-wrapper" style="margin-bottom:18px;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-transactions')); ?>" class="nav-tab nav-tab-active"><?php echo esc_html__('VTU Orders & API Logs', 'kovapoint-vtu'); ?></a>
                    <?php if ($has_a2c) : ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-transactions&tab=airtime_cash')); ?>" class="nav-tab"><?php echo esc_html__('Airtime to Cash Queue', 'kovapoint-vtu'); ?></a>
                    <?php endif; ?>
                    <?php if (class_exists('Kovapoint_Pro_Growth')) : ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pro-growth')); ?>" class="nav-tab"><?php echo esc_html__('Withdrawal Payouts', 'kovapoint-vtu'); ?> &rarr;</a>
                    <?php endif; ?>
                </h2>
            <?php endif; ?>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:18px;">
                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:8px;padding:14px;">
                    <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;">Total Ledger Entries</div>
                    <div style="font-size:22px;font-weight:800;color:#0f172a;"><?php echo esc_html((string) ($counts->total ?? 0)); ?></div>
                </div>
                <div style="background:#fff;border:1px solid #bbf7d0;border-radius:8px;padding:14px;">
                    <div style="font-size:11px;font-weight:700;color:#0f7640;text-transform:uppercase;">Successful</div>
                    <div style="font-size:22px;font-weight:800;color:#0f7640;"><?php echo esc_html((string) ($counts->ok_cnt ?? 0)); ?></div>
                </div>
                <div style="background:#fff;border:1px solid #fecaca;border-radius:8px;padding:14px;">
                    <div style="font-size:11px;font-weight:700;color:#b91c1c;text-transform:uppercase;">Failed Orders</div>
                    <div style="font-size:22px;font-weight:800;color:#b91c1c;"><?php echo esc_html((string) ($counts->fail_cnt ?? 0)); ?></div>
                </div>
                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:8px;padding:14px;">
                    <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;">Successful Vend Volume</div>
                    <div style="font-size:22px;font-weight:800;color:#0f172a;">&#8358;<?php echo esc_html(number_format((float) ($counts->vend_vol ?? 0), 2)); ?></div>
                </div>
            </div>

            <form method="get" style="background:#fff;border:1px solid #cbd5e1;border-radius:8px;padding:12px 14px;margin-bottom:16px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                <input type="hidden" name="page" value="kovapoint-transactions" />
                <input type="search" name="s" value="<?php echo esc_attr($search_q); ?>" placeholder="Search ref, recipient, email, service..." style="min-width:260px;" />
                <select name="tx_status">
                    <option value="all" <?php selected($status_filter, 'all'); ?>>All Statuses</option>
                    <option value="successful" <?php selected($status_filter, 'successful'); ?>>Successful Only</option>
                    <option value="failed" <?php selected($status_filter, 'failed'); ?>>Failed Only</option>
                    <option value="pending" <?php selected($status_filter, 'pending'); ?>>Pending Only</option>
                </select>
                <button type="submit" class="button button-primary">Filter Ledger</button>
                <?php if ('' !== $search_q || 'all' !== $status_filter) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-transactions')); ?>" class="button button-secondary">Reset</a>
                <?php endif; ?>
            </form>

            <table class="widefat striped" style="background:#fff;">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Reference &amp; Upstream Ref</th>
                        <th>Customer</th>
                        <th>Service &amp; Recipient</th>
                        <th style="text-align:right;">Amount</th>
                        <th>Status &amp; Failure/Success Reason</th>
                        <th>API JSON</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)) : ?>
                        <tr><td colspan="7" style="text-align:center;padding:24px;color:#64748b;">No transactions match this filter.</td></tr>
                    <?php else : ?>
                        <?php foreach ($rows as $row) : ?>
                            <?php
                            $tx_info  = self::extract_tx_summary($row);
                            $up_ref   = $tx_info['up_ref'];
                            $reason   = $tx_info['reason'];
                            $payload  = $tx_info['payload'];
                            $st_color = 'successful' === $row->status ? '#0f7640' : ('failed' === $row->status ? '#b91c1c' : '#b45309');
                            ?>
                            <tr>
                                <td style="font-size:12px;color:#475569;"><?php echo esc_html(date_i18n('M j, Y H:i', strtotime($row->created_at))); ?></td>
                                <td>
                                    <code><?php echo esc_html($row->reference); ?></code>
                                    <?php if ('' !== $up_ref) : ?>
                                        <div style="font-size:11px;color:#64748b;margin-top:2px;">API Ref: <code><?php echo esc_html($up_ref); ?></code></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo esc_html($row->display_name ?: ($row->user_login ?: '#' . $row->user_id)); ?></strong>
                                    <?php if ($row->user_email) : ?>
                                        <div style="font-size:11px;color:#64748b;"><?php echo esc_html($row->user_email); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight:600;"><?php echo esc_html($row->description); ?></div>
                                    <?php if ($row->recipient) : ?>
                                        <div style="font-size:11px;color:#475569;">Recipient: <strong><?php echo esc_html($row->recipient); ?></strong></div>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:right;font-weight:700;color:<?php echo 'credit' === $row->type ? '#0f7640' : '#0f172a'; ?>;">
                                    <?php echo 'credit' === $row->type ? '+' : '-'; ?>&#8358;<?php echo esc_html(number_format((float) $row->amount, 2)); ?>
                                    <div style="font-size:11px;font-weight:400;color:#64748b;">Bal: &#8358;<?php echo esc_html(number_format((float) $row->balance_after, 2)); ?></div>
                                </td>
                                <td style="max-width:260px;">
                                    <span style="display:inline-block;font-size:10px;font-weight:800;text-transform:uppercase;color:<?php echo esc_attr($st_color); ?>;background:#f8fafc;border:1px solid <?php echo esc_attr($st_color); ?>;padding:2px 7px;border-radius:999px;">
                                        <?php echo esc_html($row->status); ?>
                                    </span>
                                    <?php if ('' !== $reason) : ?>
                                        <div style="font-size:11.5px;color:<?php echo 'failed' === $row->status ? '#991b1b' : '#334155'; ?>;margin-top:4px;">
                                            <?php echo esc_html($reason); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button type="button"
                                            class="button button-small kp-inspect-json-btn"
                                            data-ref="<?php echo esc_attr($row->reference); ?>"
                                            data-json="<?php echo esc_attr($payload); ?>">
                                        Inspect JSON
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php
        self::render_json_modal_assets();
    }

    /**
     * Extract decoded metadata, upstream ref, status reason, and pretty JSON payload for a ledger row.
     *
     * @param object $row Row from kovapoint_transactions.
     * @return array
     */
    public static function extract_tx_summary($row) {
        $meta = array();
        if (! empty($row->metadata)) {
            $decoded = json_decode((string) $row->metadata, true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }
        $up_ref  = (string) ($meta['upstream_reference'] ?? ($meta['provider_reference'] ?? ''));
        $reason  = (string) ($meta['failure_reason'] ?? ($meta['api_message'] ?? ''));
        $payload = wp_json_encode(array(
            'local_reference'  => $row->reference,
            'status'           => $row->status,
            'type'             => $row->type,
            'service_code'     => $row->service_code,
            'recipient'        => $row->recipient,
            'amount'           => (float) $row->amount,
            'balance_before'   => (float) $row->balance_before,
            'balance_after'    => (float) $row->balance_after,
            'channel'          => $row->channel,
            'description'      => $row->description,
            'created_at'       => $row->created_at,
            'metadata_and_api' => $meta,
        ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return array(
            'meta'    => $meta,
            'up_ref'  => $up_ref,
            'reason'  => $reason,
            'payload' => $payload ?: '{}',
        );
    }

    /**
     * Render reusable JSON payload inspector modal and trigger listener.
     */
    public static function render_json_modal_assets() {
        ?>
        <div id="kp-json-modal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,0.72);z-index:99999;align-items:center;justify-content:center;padding:20px;">
            <div style="width:100%;max-width:760px;background:#0f172a;color:#e2e8f0;border-radius:12px;overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,0.45);">
                <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 18px;border-bottom:1px solid #334155;">
                    <strong id="kp-json-title" style="font-size:14px;color:#ffffff;">Transaction JSON</strong>
                    <button type="button" id="kp-json-close" style="background:none;border:none;color:#cbd5e1;font-size:22px;cursor:pointer;">&times;</button>
                </div>
                <pre id="kp-json-pre" style="margin:0;padding:16px 18px;max-height:70vh;overflow:auto;font-size:12px;line-height:1.5;color:#a7f3d0;background:#020617;"></pre>
            </div>
        </div>
        <?php
    }
}
