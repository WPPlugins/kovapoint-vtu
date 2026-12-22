<?php
/**
 * KovaPoint White-Label Transactional Email Notifications
 *
 * Sends clean branded HTML receipts and alerts via wp_mail() for:
 * - Wallet deposits & approved manual bank transfers
 * - VTU order receipts (with Electricity tokens & Exam PINs highlighted)
 * - Auto-refunds on failed orders or reconciled failures
 * - Admin alerts for new manual transfer proofs, A2C & withdrawal requests
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Mailer {

    /**
     * Hook transactional action listeners.
     */
    public static function init() {
        add_action('kovapoint_wallet_credited', array(__CLASS__, 'on_wallet_credited'), 10, 4);
        add_action('kovapoint_vtu_order_completed', array(__CLASS__, 'on_vtu_completed'), 10, 5);
        add_action('kovapoint_vtu_order_failed', array(__CLASS__, 'on_vtu_failed'), 10, 6);
        add_action('kovapoint_vtu_order_reconciled', array(__CLASS__, 'on_vtu_reconciled'), 10, 3);
        add_action('kovapoint_manual_funding_submitted', array(__CLASS__, 'on_manual_funding_submitted'), 10, 5);
        add_action('kovapoint_airtime_cash_submitted', array(__CLASS__, 'on_airtime_cash_submitted'), 10, 3);
        add_action('kovapoint_admin_queue_alert', array(__CLASS__, 'on_admin_queue_alert'), 10, 3);
    }

    /**
     * Check whether transactional emails are enabled.
     *
     * @return bool
     */
    public static function is_enabled() {
        return 'yes' === (string) get_option('kovapoint_email_notifications_enabled', 'yes');
    }

    /**
     * Resolve site admin alert email address.
     *
     * @return string
     */
    public static function get_admin_email() {
        $to = sanitize_email((string) get_option('kovapoint_support_email', ''));
        if ('' === $to) {
            $to = sanitize_email((string) get_option('admin_email', ''));
        }
        return $to;
    }

    /**
     * Send a branded HTML email using a single consistent layout helper.
     *
     * @param string              $to        Recipient email address.
     * @param string              $subject   Email subject.
     * @param string              $heading   Banner heading.
     * @param string              $intro     Intro paragraph.
     * @param array<string,mixed> $rows      Key => value detail table rows.
     * @param string              $cta_label Optional button label.
     * @param string              $cta_url   Optional button URL.
     * @return bool
     */
    public static function send_branded($to, $subject, $heading, $intro, $rows = array(), $cta_label = '', $cta_url = '') {
        if (! self::is_enabled()) {
            return false;
        }
        $to = sanitize_email((string) $to);
        if ('' === $to || ! is_email($to)) {
            return false;
        }

        $biz_name = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        $support  = self::get_admin_email();

        $rows_html = '';
        foreach ($rows as $label => $value) {
            if ('' === (string) $value) {
                continue;
            }
            $rows_html .= '<tr>'
                . '<td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;color:#64748b;font-size:13px;width:40%;">' . esc_html((string) $label) . '</td>'
                . '<td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;color:#0f172a;font-size:13px;font-weight:700;text-align:right;word-break:break-word;">' . esc_html((string) $value) . '</td>'
                . '</tr>';
        }

        $cta_html = '';
        if ('' !== $cta_label && '' !== $cta_url) {
            $cta_html = '<div style="margin-top:20px;text-align:center;">'
                . '<a href="' . esc_url($cta_url) . '" style="display:inline-block;background:#0f7640;color:#ffffff;text-decoration:none;font-weight:700;font-size:13px;padding:11px 22px;border-radius:8px;">'
                . esc_html($cta_label) . ' &rarr;</a></div>';
        }

        $html = '<div style="background:#f8fafc;padding:24px 14px;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;">'
            . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">'
            . '<div style="background:linear-gradient(135deg,#064e26 0%,#0f7640 100%);padding:18px 22px;color:#ffffff;">'
            . '<div style="font-size:11px;font-weight:700;letter-spacing:0.6px;text-transform:uppercase;opacity:0.85;">' . esc_html($biz_name) . '</div>'
            . '<h2 style="margin:4px 0 0;font-size:18px;font-weight:800;color:#ffffff;">' . esc_html($heading) . '</h2>'
            . '</div>'
            . '<div style="padding:20px 22px;">'
            . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#334155;">' . esc_html($intro) . '</p>'
            . ($rows_html ? '<table style="width:100%;border-collapse:collapse;border:1px solid #e2e8f0;border-radius:8px;">' . $rows_html . '</table>' : '')
            . $cta_html
            . '</div>'
            . '<div style="background:#f8fafc;padding:12px 22px;border-top:1px solid #e2e8f0;font-size:11px;color:#64748b;text-align:center;">'
            /* translators: %s: value (Sent automatically by %s) */
            . esc_html(sprintf(__('Sent automatically by %s', 'kovapoint-vtu'), $biz_name))
            . ($support ? ' &bull; ' . esc_html($support) : '')
            . '</div></div></div>';

        $headers = array('Content-Type: text/html; charset=UTF-8');
        if ($support && is_email($support)) {
            $headers[] = 'Reply-To: ' . $biz_name . ' <' . $support . '>';
        }

        return (bool) wp_mail($to, sprintf('[%s] %s', $biz_name, $subject), $html, $headers);
    }

    /**
     * Notify customer when wallet is credited via payment gateway, DVA, or admin approval.
     */
    public static function on_wallet_credited($user_id, $amount, $tx_id, $reference) {
        $user = get_userdata(absint($user_id));
        if (! $user || ! is_email($user->user_email)) {
            return;
        }

        $curr_sym = (string) get_option('kovapoint_currency_symbol', '₦');
        $wallet   = kovapoint_wallet()->get_wallet($user_id);
        $bal      = $wallet ? (float) $wallet->balance : 0.0;

        self::send_branded(
            $user->user_email,
            /* translators: 1: value 1, 2: value 2 (Wallet Credited (%1$s%2$s)) */
            sprintf(__('Wallet Credited (%1$s%2$s)', 'kovapoint-vtu'), $curr_sym, number_format((float) $amount, 2)),
            __('Wallet Deposit Confirmed', 'kovapoint-vtu'),
            /* translators: %s: value (Hi %s, your wallet has been credited successfully.) */
            sprintf(__('Hi %s, your wallet has been credited successfully.', 'kovapoint-vtu'), $user->display_name ?: $user->user_login),
            array(
                __('Amount Credited', 'kovapoint-vtu') => $curr_sym . number_format((float) $amount, 2),
                __('Reference', 'kovapoint-vtu')       => (string) $reference,
                __('New Balance', 'kovapoint-vtu')     => $curr_sym . number_format($bal, 2),
                __('Date', 'kovapoint-vtu')            => current_time('M j, Y g:i A'),
            ),
            __('Open My Wallet', 'kovapoint-vtu'),
            self::portal_dashboard_url()
        );
    }

    /**
     * Notify customer on completed VTU order (always when Electricity Token / Exam PINs / Vouchers exist).
     */
    public static function on_vtu_completed($user_id, $charged_price, $reference, $service_code, $meta = array()) {
        $user = get_userdata(absint($user_id));
        if (! $user || ! is_email($user->user_email)) {
            return;
        }

        $curr_sym  = (string) get_option('kovapoint_currency_symbol', '₦');
        $token     = (string) ($meta['token'] ?? '');
        $units     = (string) ($meta['units'] ?? '');
        $pins      = is_array($meta['pins'] ?? null) ? implode(', ', $meta['pins']) : '';
        $recipient = (string) ($meta['recipient'] ?? '');

        $rows = array(
            __('Service', 'kovapoint-vtu')   => strtoupper(str_replace('_', ' ', (string) $service_code)),
            __('Recipient', 'kovapoint-vtu') => $recipient,
            __('Amount', 'kovapoint-vtu')    => $curr_sym . number_format((float) $charged_price, 2),
            __('Reference', 'kovapoint-vtu') => (string) $reference,
        );
        if ('' !== $token) {
            $rows[__('Meter Token', 'kovapoint-vtu')] = $token;
        }
        if ('' !== $units) {
            $rows[__('Units', 'kovapoint-vtu')] = $units;
        }
        if ('' !== $pins) {
            $rows[__('Delivered PIN(s)', 'kovapoint-vtu')] = $pins;
        }

        self::send_branded(
            $user->user_email,
            /* translators: 1: value 1, 2: value 2 (Order Receipt — %1$s (%2$s)) */
            sprintf(__('Order Receipt — %1$s (%2$s)', 'kovapoint-vtu'), strtoupper(str_replace('_', ' ', (string) $service_code)), (string) $reference),
            __('Order Completed', 'kovapoint-vtu'),
            /* translators: %s: value (Hi %s, your transaction has been completed.) */
            sprintf(__('Hi %s, your transaction has been completed.', 'kovapoint-vtu'), $user->display_name ?: $user->user_login),
            $rows,
            __('View History & Receipts', 'kovapoint-vtu'),
            self::portal_dashboard_url()
        );
    }

    /**
     * Notify customer when an order fails and is immediately refunded to wallet.
     */
    public static function on_vtu_failed($user_id, $charged_price, $reference, $service_code, $recipient, $reason = '') {
        $user = get_userdata(absint($user_id));
        if (! $user || ! is_email($user->user_email)) {
            return;
        }

        $curr_sym = (string) get_option('kovapoint_currency_symbol', '₦');
        self::send_branded(
            $user->user_email,
            /* translators: %s: value (Order Auto-Refunded (%s)) */
            sprintf(__('Order Auto-Refunded (%s)', 'kovapoint-vtu'), (string) $reference),
            __('Order Failed & Wallet Refunded', 'kovapoint-vtu'),
            /* translators: %s: value (Hi %s, your order could not be completed upstream, so your wal...) */
            sprintf(__('Hi %s, your order could not be completed upstream, so your wallet has been refunded automatically.', 'kovapoint-vtu'), $user->display_name ?: $user->user_login),
            array(
                __('Service', 'kovapoint-vtu')         => strtoupper(str_replace('_', ' ', (string) $service_code)),
                __('Recipient', 'kovapoint-vtu')       => (string) $recipient,
                __('Refunded Amount', 'kovapoint-vtu') => $curr_sym . number_format((float) $charged_price, 2),
                __('Reference', 'kovapoint-vtu')       => (string) $reference,
                __('Reason', 'kovapoint-vtu')          => (string) $reason,
            ),
            __('Open Dashboard', 'kovapoint-vtu'),
            self::portal_dashboard_url()
        );
    }

    /**
     * Notify customer when a pending order is resolved by WP-Cron reconciliation.
     */
    public static function on_vtu_reconciled($row, $new_status, $meta = array()) {
        if (! is_object($row)) {
            return;
        }
        if ('completed' === $new_status) {
            $meta['recipient'] = $row->recipient ?? '';
            self::on_vtu_completed($row->user_id, $row->amount, $row->reference, $row->service_code, $meta);
        } elseif ('failed' === $new_status) {
            self::on_vtu_failed($row->user_id, $row->amount, $row->reference, $row->service_code, $row->recipient, (string) ($meta['failure_reason'] ?? ''));
        }
    }

    /**
     * Alert admin when a customer submits a Manual Bank Transfer proof for approval.
     */
    public static function on_manual_funding_submitted($user_id, $amount, $ref, $sender_name, $target_bank = '') {
        $admin_email = self::get_admin_email();
        if ('' === $admin_email) {
            return;
        }
        $user     = get_userdata(absint($user_id));
        $curr_sym = (string) get_option('kovapoint_currency_symbol', '₦');

        self::send_branded(
            $admin_email,
            /* translators: 1: value 1, 2: value 2 (New Manual Deposit Proof (%1$s%2$s)) */
            sprintf(__('New Manual Deposit Proof (%1$s%2$s)', 'kovapoint-vtu'), $curr_sym, number_format((float) $amount, 2)),
            __('Pending Manual Deposit Review', 'kovapoint-vtu'),
            __('A customer submitted a bank transfer notification requiring admin verification.', 'kovapoint-vtu'),
            array(
                __('Customer', 'kovapoint-vtu')    => $user ? ($user->display_name . ' (' . $user->user_email . ')') : ('#' . $user_id),
                __('Amount', 'kovapoint-vtu')      => $curr_sym . number_format((float) $amount, 2),
                __('Sender Name', 'kovapoint-vtu') => (string) $sender_name,
                __('Target Bank', 'kovapoint-vtu') => (string) $target_bank,
                __('Reference', 'kovapoint-vtu')   => (string) $ref,
            ),
            __('Review Pending Deposits', 'kovapoint-vtu'),
            admin_url('admin.php?page=kovapoint-wallets')
        );
    }

    /**
     * Alert admin when a customer submits an Airtime-to-Cash conversion request.
     */
    public static function on_airtime_cash_submitted($user_id, $ref, $meta = array()) {
        $user     = get_userdata(absint($user_id));
        $curr_sym = (string) get_option('kovapoint_currency_symbol', '₦');
        $amt      = floatval($meta['airtime_amount'] ?? 0);
        $net      = strtoupper((string) ($meta['network'] ?? ''));

        self::on_admin_queue_alert(
            /* translators: 1: value 1, 2: value 2, 3: value 3 (New Airtime-to-Cash Request (%1$s %2$s%3$s)) */
            sprintf(__('New Airtime-to-Cash Request (%1$s %2$s%3$s)', 'kovapoint-vtu'), $net, $curr_sym, number_format($amt, 2)),
            array(
                __('Customer', 'kovapoint-vtu')       => $user ? ($user->display_name . ' (' . $user->user_email . ')') : ('#' . $user_id),
                __('Network', 'kovapoint-vtu')        => $net,
                __('Airtime Sent', 'kovapoint-vtu')   => $curr_sym . number_format($amt, 2),
                __('Wallet Payout', 'kovapoint-vtu')  => $curr_sym . number_format(floatval($meta['payout_amount'] ?? 0), 2),
                __('Sender Number', 'kovapoint-vtu')  => (string) ($meta['sender_number'] ?? ''),
                __('Reference', 'kovapoint-vtu')      => (string) $ref,
            ),
            admin_url('admin.php?page=kovapoint-pro-growth&tab=airtime_cash')
        );
    }

    /**
     * Generic admin alert hook used by Pro modules (Airtime-to-Cash & Bank Withdrawals).
     */
    public static function on_admin_queue_alert($subject, $details = array(), $admin_url = '') {
        $admin_email = self::get_admin_email();
        if ('' === $admin_email) {
            return;
        }
        self::send_branded(
            $admin_email,
            (string) $subject,
            (string) $subject,
            __('A new customer queue item requires your review in WordPress Admin.', 'kovapoint-vtu'),
            is_array($details) ? $details : array(),
            __('Review in WP Admin', 'kovapoint-vtu'),
            $admin_url ?: admin_url('admin.php?page=kovapoint-pro-growth')
        );
    }

    /**
     * Return user-facing portal dashboard URL.
     */
    protected static function portal_dashboard_url() {
        $dash_id = absint(get_option('kovapoint_dashboard_page_id', 0));
        if ($dash_id && 'publish' === get_post_status($dash_id)) {
            return get_permalink($dash_id);
        }
        return home_url('/dashboard/');
    }
}
