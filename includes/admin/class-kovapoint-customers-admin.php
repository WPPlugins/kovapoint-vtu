<?php
/**
 * KovaPoint WP Admin Customer Directory & Account Control
 *
 * Lets site owners view all registered site users alongside wallet balances & order counts,
 * edit user profiles/tiers/passwords, suspend or reactivate accounts, delete non-admin users,
 * and manually credit, debit, or set exact wallet balances with audit ledger trails.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Customers_Admin {

    const META_SUSPENDED = 'kovapoint_account_suspended';

    /**
     * Wire submenu registration and login suspension check.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'register_menu'), 12);
        add_filter('authenticate', array(__CLASS__, 'block_suspended_login'), 30, 3);
    }

    /**
     * Register KovaPoint VTU -> Customers & Wallets submenu page.
     */
    public static function register_menu() {
        add_submenu_page(
            'kovapoint-vtu',
            __('Customers, Wallets & Deposits', 'kovapoint-vtu'),
            __('Customers & Wallets', 'kovapoint-vtu'),
            'manage_options',
            'kovapoint-customers',
            array(__CLASS__, 'render_page')
        );
    }

    /**
     * Determine whether a WordPress user is suspended from signing in or vending.
     *
     * @param int $user_id WordPress User ID.
     * @return bool
     */
    public static function is_suspended($user_id) {
        $uid = absint($user_id);
        if (! $uid) {
            return false;
        }
        if ('1' === (string) get_user_meta($uid, self::META_SUSPENDED, true)) {
            return true;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $status = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}kovapoint_wallets WHERE user_id = %d LIMIT 1", $uid));
        return 'suspended' === $status;
    }

    /**
     * Block WordPress login if an administrator suspended the user's account.
     *
     * @param WP_User|WP_Error|null $user     Authenticated user or error.
     * @param string                $username Login identifier.
     * @param string                $password Password.
     * @return WP_User|WP_Error|null
     */
    public static function block_suspended_login($user, $username, $password) {
        if ($user instanceof WP_User && ! user_can($user, 'manage_options') && self::is_suspended($user->ID)) {
            return new WP_Error(
                'kovapoint_suspended',
                __('Your account is currently suspended. Please contact the site administrator.', 'kovapoint-vtu')
            );
        }
        return $user;
    }

    /**
     * Apply a manual wallet adjustment ('credit', 'debit', or 'set') via Kovapoint_Wallet ledger.
     *
     * @param int    $user_id User ID.
     * @param string $mode    credit|debit|set.
     * @param float  $amount  Amount in Naira.
     * @param string $reason  Audit narrative.
     * @return array{success: bool, message: string}
     */
    protected static function apply_wallet_adjustment($user_id, $mode, $amount, $reason) {
        $wallet_mgr = kovapoint_wallet();
        $wallet     = $wallet_mgr->get_wallet($user_id);
        $current    = $wallet ? (float) $wallet->balance : 0.00;
        $amount     = round(max(0.0, floatval($amount)), 2);
        $reason     = '' !== trim($reason) ? trim($reason) : __('Manual Admin Adjustment', 'kovapoint-vtu');

        if ('set' === $mode) {
            $diff = round($amount - $current, 2);
            if (abs($diff) < 0.01) {
                /* translators: %s: value (Wallet balance is already ₦%s.) */
                return array('success' => true, 'message' => sprintf(__('Wallet balance is already ₦%s.', 'kovapoint-vtu'), number_format($current, 2)));
            }
            if ($diff > 0) {
                $ref = 'ADM_SET_' . strtoupper(wp_generate_password(8, false));
                return $wallet_mgr->credit($user_id, $diff, $reason . ' (Set Balance)', $ref, 'admin_deposit');
            }
            $ref = 'ADM_SET_' . strtoupper(wp_generate_password(8, false));
            return $wallet_mgr->debit($user_id, abs($diff), $reason . ' (Set Balance)', $ref, 'admin_deduction', '', 'admin');
        }

        if ($amount <= 0) {
            return array('success' => false, 'message' => __('Adjustment amount must be greater than zero.', 'kovapoint-vtu'));
        }

        if ('credit' === $mode) {
            $ref = 'ADM_CR_' . strtoupper(wp_generate_password(8, false));
            return $wallet_mgr->credit($user_id, $amount, $reason, $ref, 'admin_deposit');
        }

        $ref = 'ADM_DB_' . strtoupper(wp_generate_password(8, false));
        return $wallet_mgr->debit($user_id, $amount, $reason, $ref, 'admin_deduction', '', 'admin');
    }

    /**
     * Process POST management actions cleanly.
     *
     * @return array{type: string, message: string}|null
     */
    protected static function handle_post() {
        if (empty($_POST['kovapoint_cust_action']) || ! check_admin_referer('kovapoint_customer_action', '_kovapoint_cust_nonce')) {
            return null;
        }
        if (! current_user_can('manage_options')) {
            return array('type' => 'error', 'message' => __('Unauthorized.', 'kovapoint-vtu'));
        }

        global $wpdb;
        $action  = sanitize_key($_POST['kovapoint_cust_action']);
        $uid     = absint($_POST['target_user_id'] ?? 0);
        $target  = $uid ? get_userdata($uid) : false;

        if (! $target) {
            return array('type' => 'error', 'message' => __('Customer account not found.', 'kovapoint-vtu'));
        }

        $wallets_tbl = $wpdb->prefix . 'kovapoint_wallets';

        if ('edit_customer' === $action) {
            if (! current_user_can('edit_user', $uid)) {
                return array('type' => 'error', 'message' => __('You do not have permission to edit this user account.', 'kovapoint-vtu'));
            }
            $display_name = trim(sanitize_text_field(wp_unslash($_POST['display_name'] ?? '')));
            $email        = trim(sanitize_email(wp_unslash($_POST['user_email'] ?? '')));
            $phone        = trim(sanitize_text_field(wp_unslash($_POST['phone'] ?? '')));
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must preserve special characters cleanly.
            $new_pass     = (string) wp_unslash($_POST['new_password'] ?? '');

            if (! is_email($email)) {
                return array('type' => 'error', 'message' => __('Enter a valid email address.', 'kovapoint-vtu'));
            }
            $existing_email_owner = email_exists($email);
            if ($existing_email_owner && absint($existing_email_owner) !== $uid) {
                return array('type' => 'error', 'message' => __('That email address belongs to another user.', 'kovapoint-vtu'));
            }

            $update = array(
                'ID'           => $uid,
                'display_name' => $display_name ?: $target->display_name,
                'user_email'   => $email,
            );
            if ('' !== $new_pass) {
                if (strlen($new_pass) < 6) {
                    return array('type' => 'error', 'message' => __('New password must be at least 6 characters.', 'kovapoint-vtu'));
                }
                $update['user_pass'] = $new_pass;
            }

            $res = wp_update_user($update);
            if (is_wp_error($res)) {
                return array('type' => 'error', 'message' => $res->get_error_message());
            }

            update_user_meta($uid, 'kovapoint_phone', $phone);
            update_user_meta($uid, 'billing_phone', $phone);

            if (isset($_POST['reseller_tier'])) {
                update_user_meta($uid, 'kovapoint_reseller_tier', sanitize_key($_POST['reseller_tier']));
            }

            $wallet_mode = sanitize_key($_POST['wallet_mode'] ?? 'none');
            if (in_array($wallet_mode, array('credit', 'debit', 'set'), true)) {
                $adj_amt    = floatval($_POST['wallet_amount'] ?? 0);
                $adj_reason = sanitize_text_field(wp_unslash($_POST['wallet_reason'] ?? 'Admin Profile & Wallet Update'));
                $w_res      = self::apply_wallet_adjustment($uid, $wallet_mode, $adj_amt, $adj_reason);
                if (empty($w_res['success'])) {
                    return array('type' => 'error', 'message' => __('Profile saved, but wallet adjustment failed: ', 'kovapoint-vtu') . $w_res['message']);
                }
            }

            /* translators: %s: value (Customer %s updated successfully.) */
            return array('type' => 'success', 'message' => sprintf(__('Customer %s updated successfully.', 'kovapoint-vtu'), $target->user_login));
        }

        if ('toggle_suspend' === $action) {
            if ($uid === get_current_user_id() || user_can($target, 'manage_options') || ! current_user_can('edit_user', $uid)) {
                return array('type' => 'error', 'message' => __('You cannot suspend or modify this user account.', 'kovapoint-vtu'));
            }

            $currently_suspended = self::is_suspended($uid);
            $next_state          = $currently_suspended ? 'active' : 'suspended';

            update_user_meta($uid, self::META_SUSPENDED, 'suspended' === $next_state ? '1' : '0');
            kovapoint_wallet()->get_wallet($uid);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
            $wpdb->update(
                $wallets_tbl,
                array('status' => $next_state),
                array('user_id' => $uid),
                array('%s'),
                array('%d')
            );

            $msg = ('suspended' === $next_state)
                /* translators: %s: value (Account %s has been suspended.) */
                ? sprintf(__('Account %s has been suspended.', 'kovapoint-vtu'), $target->user_login)
                /* translators: %s: value (Account %s has been reactivated.) */
                : sprintf(__('Account %s has been reactivated.', 'kovapoint-vtu'), $target->user_login);

            return array('type' => 'success', 'message' => $msg);
        }

        if ('delete_customer' === $action) {
            if ($uid === get_current_user_id() || user_can($target, 'manage_options') || ! current_user_can('delete_user', $uid)) {
                return array('type' => 'error', 'message' => __('You do not have permission to delete this user account.', 'kovapoint-vtu'));
            }
            $login = $target->user_login;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
            $wpdb->delete($wallets_tbl, array('user_id' => $uid), array('%d'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
            $wpdb->delete($wpdb->prefix . 'kovapoint_virtual_accounts', array('user_id' => $uid), array('%d'));
            if (function_exists('wp_delete_user')) {
                wp_delete_user($uid);
            }

            /* translators: %s: value (Customer %s and their wallet record were deleted.) */
            return array('type' => 'success', 'message' => sprintf(__('Customer %s and their wallet record were deleted.', 'kovapoint-vtu'), $login));
        }

        if ('regenerate_dva' === $action && class_exists('Kovapoint_DVA')) {
            $res = Kovapoint_DVA::regenerate_for_user($uid);
            return array(
                'type'    => ! empty($res['success']) ? 'success' : 'error',
                'message' => $res['message'] ?? __('Unable to regenerate virtual account.', 'kovapoint-vtu'),
            );
        }

        if ('revoke_kyc' === $action && class_exists('Kovapoint_DVA')) {
            $scope = sanitize_key(wp_unslash($_POST['revoke_scope'] ?? 'full'));
            $res   = Kovapoint_DVA::revoke_kyc($uid, $scope);
            return array(
                'type'    => ! empty($res['success']) ? 'success' : 'error',
                'message' => $res['message'] ?? __('KYC verification updated.', 'kovapoint-vtu'),
            );
        }

        return null;
    }

    /**
     * Render searchable Customer Management table and Edit/Wallet modal.
     */
    public static function render_page() {
        if (! current_user_can('manage_options')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab selector.
        $active_tab   = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'customers';
        $has_packages = class_exists('Kovapoint_Pro_Growth') && function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('pro_services');

        if ('wallets' === $active_tab && function_exists('kovapoint_vtu_admin_wallets')) {
            ?>
            <div class="wrap" style="max-width: 1220px;">
                <h1 style="margin:0 0 12px;"><?php echo esc_html__('Customers, Wallets & Manual Deposits', 'kovapoint-vtu'); ?></h1>
                <h2 class="nav-tab-wrapper" style="margin-bottom:20px;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-customers')); ?>" class="nav-tab"><?php echo esc_html__('Customers Directory', 'kovapoint-vtu'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-customers&tab=wallets')); ?>" class="nav-tab nav-tab-active"><?php echo esc_html__('User Wallets & Deposits', 'kovapoint-vtu'); ?></a>
                    <?php if ($has_packages) : ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pricebook&tab=packages')); ?>" class="nav-tab"><?php echo esc_html__('Customer Packages', 'kovapoint-vtu'); ?> &rarr;</a>
                    <?php endif; ?>
                </h2>
                <?php kovapoint_vtu_admin_wallets(true); ?>
            </div>
            <?php
            return;
        }

        global $wpdb;
        $notice      = self::handle_post();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search/filter parameters.
        $search_q    = isset($_GET['s']) ? trim(sanitize_text_field(wp_unslash($_GET['s']))) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status filter parameter.
        $status_flt  = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : 'all';

        $args = array(
            'number'  => 150,
            'orderby' => 'registered',
            'order'   => 'DESC',
        );
        if ('' !== $search_q) {
            $args['search']         = '*' . $search_q . '*';
            $args['search_columns'] = array('user_login', 'user_email', 'display_name');
        }
        $users = get_users($args);

        $wallets_map = array();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        foreach ($wpdb->get_results("SELECT user_id, balance, status FROM {$wpdb->prefix}kovapoint_wallets") as $w) {
            $wallets_map[(int) $w->user_id] = $w;
        }

        $tx_counts = array();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        foreach ($wpdb->get_results("SELECT user_id, COUNT(*) AS cnt FROM {$wpdb->prefix}kovapoint_transactions WHERE type = 'debit' GROUP BY user_id") as $tc) {
            $tx_counts[(int) $tc->user_id] = (int) $tc->cnt;
        }

        $total_cnt     = count($users);
        $suspended_cnt = 0;
        $total_float   = 0.0;
        $filtered      = array();

        $cust_meta = array();
        foreach ($users as $u) {
            $w_row  = $wallets_map[$u->ID] ?? null;
            $bal    = $w_row ? (float) $w_row->balance : 0.0;
            $is_sus = ('1' === (string) get_user_meta($u->ID, self::META_SUSPENDED, true)) || ($w_row && 'suspended' === $w_row->status);
            $total_float += $bal;
            if ($is_sus) {
                $suspended_cnt++;
            }
            if ('active' === $status_flt && $is_sus) {
                continue;
            }
            if ('suspended' === $status_flt && ! $is_sus) {
                continue;
            }
            $cust_meta[$u->ID] = array(
                'bal'   => $bal,
                'sus'   => $is_sus,
                'txs'   => $tx_counts[$u->ID] ?? 0,
                'phone' => (string) get_user_meta($u->ID, 'kovapoint_phone', true),
                'tier'  => (string) get_user_meta($u->ID, 'kovapoint_reseller_tier', true),
            );
            $filtered[] = $u;
        }

        $pro_tiers = class_exists('Kovapoint_Pro_Growth') ? Kovapoint_Pro_Growth::get_tiers() : array();
        ?>
        <div class="wrap" style="max-width: 1220px;">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:12px;">
                <div>
                    <h1 style="margin:0 0 4px;"><?php echo esc_html__('Customers, Wallets & Accounts', 'kovapoint-vtu'); ?></h1>
                    <p style="margin:0;color:#64748b;font-size:13px;"><?php echo esc_html__('Edit registered customers, assign reseller packages, adjust wallet balances manually, or suspend accounts.', 'kovapoint-vtu'); ?></p>
                </div>
                <a href="<?php echo esc_url(admin_url('user-new.php')); ?>" class="button button-primary">+ <?php echo esc_html__('Add New WP User', 'kovapoint-vtu'); ?></a>
            </div>
            <h2 class="nav-tab-wrapper" style="margin-bottom:18px;">
                <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-customers')); ?>" class="nav-tab nav-tab-active"><?php echo esc_html__('Customers Directory', 'kovapoint-vtu'); ?></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-customers&tab=wallets')); ?>" class="nav-tab"><?php echo esc_html__('User Wallets & Deposits', 'kovapoint-vtu'); ?></a>
                <?php if ($has_packages) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pricebook&tab=packages')); ?>" class="nav-tab"><?php echo esc_html__('Customer Packages', 'kovapoint-vtu'); ?> &rarr;</a>
                <?php endif; ?>
            </h2>

            <?php if ($notice) : ?>
                <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible" style="padding:10px 14px;">
                    <p style="margin:0;font-weight:600;"><?php echo esc_html($notice['message']); ?></p>
                </div>
            <?php endif; ?>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin:16px 0;">
                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:8px;padding:14px;">
                    <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;">Matched Users</div>
                    <div style="font-size:22px;font-weight:800;color:#0f172a;"><?php echo esc_html((string) $total_cnt); ?></div>
                </div>
                <div style="background:#fff;border:1px solid #bbf7d0;border-radius:8px;padding:14px;">
                    <div style="font-size:11px;font-weight:700;color:#0f7640;text-transform:uppercase;">Active Accounts</div>
                    <div style="font-size:22px;font-weight:800;color:#0f7640;"><?php echo esc_html((string) max(0, $total_cnt - $suspended_cnt)); ?></div>
                </div>
                <div style="background:#fff;border:1px solid #fecaca;border-radius:8px;padding:14px;">
                    <div style="font-size:11px;font-weight:700;color:#b91c1c;text-transform:uppercase;">Suspended</div>
                    <div style="font-size:22px;font-weight:800;color:#b91c1c;"><?php echo esc_html((string) $suspended_cnt); ?></div>
                </div>
                <div style="background:#fff;border:1px solid #cbd5e1;border-radius:8px;padding:14px;">
                    <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;">Wallet Float</div>
                    <div style="font-size:22px;font-weight:800;color:#0f172a;">&#8358;<?php echo esc_html(number_format($total_float, 2)); ?></div>
                </div>
            </div>

            <form method="get" style="background:#fff;border:1px solid #cbd5e1;border-radius:8px;padding:12px 14px;margin-bottom:16px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                <input type="hidden" name="page" value="kovapoint-customers" />
                <input type="search" name="s" value="<?php echo esc_attr($search_q); ?>" placeholder="Search name, username or email..." style="min-width:260px;" />
                <select name="status">
                    <option value="all" <?php selected($status_flt, 'all'); ?>>All Statuses</option>
                    <option value="active" <?php selected($status_flt, 'active'); ?>>Active Only</option>
                    <option value="suspended" <?php selected($status_flt, 'suspended'); ?>>Suspended Only</option>
                </select>
                <button type="submit" class="button button-primary">Search Customers</button>
                <?php if ('' !== $search_q || 'all' !== $status_flt) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-customers')); ?>" class="button button-secondary">Reset</a>
                <?php endif; ?>
            </form>

            <table class="widefat striped" style="background:#fff;">
                <thead>
                    <tr>
                        <th>User &amp; Role</th>
                        <th>Email &amp; Phone</th>
                        <th>Tier</th>
                        <th style="text-align:right;">Wallet Balance</th>
                        <th style="text-align:center;">Orders</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($filtered)) : ?>
                        <tr><td colspan="7" style="text-align:center;padding:24px;color:#64748b;">No customers match this filter.</td></tr>
                    <?php else : ?>
                        <?php foreach ($filtered as $u) : ?>
                            <?php
                            $cm       = $cust_meta[$u->ID];
                            $is_admin = user_can($u, 'manage_options');
                            $payload  = wp_json_encode(array(
                                'id'           => $u->ID,
                                'login'        => $u->user_login,
                                'display_name' => $u->display_name,
                                'email'        => $u->user_email,
                                'phone'        => $cm['phone'],
                                'tier'         => $cm['tier'],
                                'balance'      => number_format($cm['bal'], 2),
                            ));
                            ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html($u->display_name ?: $u->user_login); ?></strong>
                                    <div style="font-size:11px;color:#64748b;">
                                        <code>@<?php echo esc_html($u->user_login); ?></code>
                                        &bull; <?php echo esc_html(implode(', ', $u->roles)); ?>
                                    </div>
                                </td>
                                <td>
                                    <div><?php echo esc_html($u->user_email); ?></div>
                                    <?php if ('' !== $cm['phone']) : ?>
                                        <div style="font-size:11px;color:#475569;"><?php echo esc_html($cm['phone']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:12px;">
                                    <?php echo $cm['tier'] ? esc_html(ucwords(str_replace('_', ' ', $cm['tier']))) : 'Standard'; ?>
                                </td>
                                <td style="text-align:right;font-weight:800;color:#0f7640;">
                                    &#8358;<?php echo esc_html(number_format($cm['bal'], 2)); ?>
                                </td>
                                <td style="text-align:center;font-weight:600;"><?php echo esc_html((string) $cm['txs']); ?></td>
                                <td>
                                    <span style="display:inline-block;font-size:10px;font-weight:800;text-transform:uppercase;padding:2px 8px;border-radius:999px;border:1px solid <?php echo $cm['sus'] ? '#b91c1c;color:#b91c1c;background:#fef2f2;' : '#0f7640;color:#0f7640;background:#ecfdf5;'; ?>">
                                        <?php echo $cm['sus'] ? 'Suspended' : 'Active'; ?>
                                    </span>
                                </td>
                                <td style="text-align:right;white-space:nowrap;">
                                    <button type="button" class="button button-small kp-cust-edit-btn" data-user="<?php echo esc_attr($payload); ?>">
                                        Edit / Wallet
                                    </button>
                                    <?php if (class_exists('Kovapoint_DVA') && Kovapoint_DVA::is_tier_allowed()) : ?>
                                        <form method="post" action="" style="display:inline;" data-kovapoint-confirm="<?php echo esc_attr(sprintf('Regenerate dedicated virtual account for @%s?', $u->user_login)); ?>">
                                            <?php wp_nonce_field('kovapoint_customer_action', '_kovapoint_cust_nonce'); ?>
                                            <input type="hidden" name="target_user_id" value="<?php echo esc_attr($u->ID); ?>" />
                                            <button type="submit" name="kovapoint_cust_action" value="regenerate_dva" class="button button-small">
                                                Regen DVA
                                            </button>
                                        </form>
                                        <form method="post" action="" style="display:inline;" data-kovapoint-confirm="<?php echo esc_attr(sprintf('Revoke KYC verification for @%s?', $u->user_login)); ?>">
                                            <?php wp_nonce_field('kovapoint_customer_action', '_kovapoint_cust_nonce'); ?>
                                            <input type="hidden" name="target_user_id" value="<?php echo esc_attr($u->ID); ?>" />
                                            <input type="hidden" name="revoke_scope" value="full" />
                                            <button type="submit" name="kovapoint_cust_action" value="revoke_kyc" class="button button-small" style="color:#9f1239;">
                                                Revoke KYC
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (! $is_admin && $u->ID !== get_current_user_id()) : ?>
                                        <form method="post" action="" style="display:inline;">
                                            <?php wp_nonce_field('kovapoint_customer_action', '_kovapoint_cust_nonce'); ?>
                                            <input type="hidden" name="target_user_id" value="<?php echo esc_attr($u->ID); ?>" />
                                            <button type="submit" name="kovapoint_cust_action" value="toggle_suspend" class="button button-small" style="color:<?php echo $cm['sus'] ? '#0f7640' : '#b45309'; ?>;">
                                                <?php echo $cm['sus'] ? 'Unsuspend' : 'Suspend'; ?>
                                            </button>
                                        </form>
                                        <form method="post" action="" style="display:inline;" data-kovapoint-confirm="<?php echo esc_attr(sprintf('Permanently delete user @%s and their wallet?', $u->user_login)); ?>">
                                            <?php wp_nonce_field('kovapoint_customer_action', '_kovapoint_cust_nonce'); ?>
                                            <input type="hidden" name="target_user_id" value="<?php echo esc_attr($u->ID); ?>" />
                                            <button type="submit" name="kovapoint_cust_action" value="delete_customer" class="button button-small" style="color:#b91c1c;">
                                                Delete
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

        <!-- Edit Customer & Wallet Adjustment Modal -->
        <div id="kp-cust-modal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,0.65);z-index:99999;align-items:center;justify-content:center;padding:18px;">
            <div style="width:100%;max-width:520px;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,0.35);">
                <div style="display:flex;justify-content:space-between;align-items:center;padding:14px 20px;border-bottom:1px solid #e2e8f0;">
                    <strong id="kp-cust-modal-title" style="font-size:15px;color:#0f172a;">Edit Customer</strong>
                    <button type="button" id="kp-cust-modal-close" style="background:none;border:none;font-size:22px;cursor:pointer;color:#64748b;">&times;</button>
                </div>
                <form method="post" action="" style="padding:18px 20px;display:grid;gap:12px;">
                    <?php wp_nonce_field('kovapoint_customer_action', '_kovapoint_cust_nonce'); ?>
                    <input type="hidden" name="kovapoint_cust_action" value="edit_customer" />
                    <input type="hidden" name="target_user_id" id="kp-edit-uid" value="" />

                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                        <div>
                            <label style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">Display Name</label>
                            <input type="text" name="display_name" id="kp-edit-name" class="regular-text" style="width:100%;" required />
                        </div>
                        <div>
                            <label style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">Phone</label>
                            <input type="text" name="phone" id="kp-edit-phone" class="regular-text" style="width:100%;" />
                        </div>
                    </div>

                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                        <div>
                            <label style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">Email Address</label>
                            <input type="email" name="user_email" id="kp-edit-email" class="regular-text" style="width:100%;" required />
                        </div>
                        <div>
                            <label style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">New Password (Optional)</label>
                            <input type="text" name="new_password" class="regular-text" style="width:100%;" placeholder="Leave blank to keep" />
                        </div>
                    </div>

                    <?php if (! empty($pro_tiers)) : ?>
                        <div>
                            <label style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">Reseller Tier</label>
                            <select name="reseller_tier" id="kp-edit-tier" style="width:100%;">
                                <option value="">Standard User</option>
                                <?php foreach ($pro_tiers as $tslug => $tinfo) : ?>
                                    <option value="<?php echo esc_attr($tslug); ?>"><?php echo esc_html($tinfo['name'] ?? $tslug); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;display:grid;gap:10px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;">
                            <strong style="font-size:12.5px;color:#0f172a;">Alter Wallet Balance</strong>
                            <span id="kp-edit-cur-bal" style="font-size:12px;font-weight:700;color:#0f7640;"></span>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                            <select name="wallet_mode" id="kp-edit-wmode" style="width:100%;">
                                <option value="none">No Balance Change</option>
                                <option value="credit">+ Credit Wallet (₦)</option>
                                <option value="debit">- Debit Wallet (₦)</option>
                                <option value="set">= Set Exact Balance (₦)</option>
                            </select>
                            <input type="number" step="0.01" min="0" name="wallet_amount" id="kp-edit-wamt" placeholder="0.00" style="width:100%;" />
                        </div>
                        <input type="text" name="wallet_reason" placeholder="Audit reason (e.g. Manual adjustment / refund)" style="width:100%;" />
                    </div>

                    <div style="display:flex;justify-content:flex-end;gap:8px;">
                        <button type="button" id="kp-cust-modal-cancel" class="button button-secondary">Cancel</button>
                        <button type="submit" class="button button-primary" style="background:#0f7640;border-color:#0f7640;">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
        <?php
    }
}
