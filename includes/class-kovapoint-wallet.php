<?php
/**
 * KovaPoint User Wallet & Ledger Controller
 *
 * Manages WordPress user digital balances, 4-digit security PINs,
 * atomic debits/credits, and transaction history.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Wallet {

    /**
     * Get or initialize a user's wallet record.
     *
     * @param int $user_id WordPress User ID.
     * @return object|null Wallet row object.
     */
    public function get_wallet($user_id) {
        global $wpdb;

        $user_id = absint($user_id);
        if (! $user_id) {
            return null;
        }

        $table = $wpdb->prefix . 'kovapoint_wallets';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $wallet = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}kovapoint_wallets WHERE user_id = %d LIMIT 1",
            $user_id
        ));

        if (! $wallet) {
            // Auto-provision wallet on first access
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table query requiring live uncached data.
            $wpdb->insert(
                $table,
                array(
                    'user_id'    => $user_id,
                    'balance'    => 0.00,
                    'status'     => 'active',
                    'created_at' => current_time('mysql'),
                ),
                array('%d', '%f', '%s', '%s')
            );

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
            $wallet = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}kovapoint_wallets WHERE user_id = %d LIMIT 1",
                $user_id
            ));
        }

        return $wallet;
    }

    /**
     * Get user's current float balance.
     *
     * @param int $user_id WordPress User ID.
     * @return float
     */
    public function get_balance($user_id) {
        $wallet = $this->get_wallet($user_id);
        return $wallet ? (float) $wallet->balance : 0.00;
    }

    /**
     * Check if user has set up a 4-digit transaction PIN.
     *
     * @param int $user_id WordPress User ID.
     * @return bool
     */
    public function has_pin($user_id) {
        $wallet = $this->get_wallet($user_id);
        return ! empty($wallet->pin_hash);
    }

    /**
     * Validate 4-digit PIN format and reject weak repeating/sequential combinations.
     *
     * @param string $pin 4-digit PIN string.
     * @return array [ 'success' => bool, 'message' => string ]
     */
    public function validate_pin_format($pin) {
        $pin = trim((string) $pin);

        if (! preg_match('/^[0-9]{4}$/', $pin)) {
            return array(
                'success' => false,
                'message' => __('PIN must be exactly 4 numeric digits.', 'kovapoint-vtu'),
            );
        }

        $weak_pins = array('0000', '1111', '1234', '2222', '3333', '4444', '5555', '6666', '7777', '8888', '9999');
        if (in_array($pin, $weak_pins, true)) {
            return array(
                'success' => false,
                'message' => __('Please choose a more secure PIN. Sequential or repeating numbers are not allowed.', 'kovapoint-vtu'),
            );
        }

        return array('success' => true, 'message' => '');
    }

    /**
     * Persist a pre-hashed 4-digit transaction PIN hash on the user's wallet.
     *
     * @param int    $user_id  WordPress User ID.
     * @param string $pin_hash Hashed PIN string.
     * @return array [ 'success' => bool, 'message' => string ]
     */
    public function commit_pin_hash($user_id, $pin_hash) {
        global $wpdb;

        $user_id = absint($user_id);
        $table   = $wpdb->prefix . 'kovapoint_wallets';

        // Ensure wallet exists
        $this->get_wallet($user_id);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $updated = $wpdb->update(
            $table,
            array(
                'pin_hash'            => $pin_hash,
                'pin_failed_attempts' => 0,
                'pin_locked_until'    => null,
            ),
            array('user_id' => $user_id),
            array('%s', '%d', '%s'),
            array('%d')
        );

        if (false === $updated) {
            return array(
                'success' => false,
                'message' => __('Failed to update transaction PIN. Please try again.', 'kovapoint-vtu'),
            );
        }

        do_action('kovapoint_wallet_pin_changed', $user_id);

        return array(
            'success' => true,
            'message' => __('Transaction PIN set successfully.', 'kovapoint-vtu'),
        );
    }

    /**
     * Set or change user's 4-digit transaction PIN.
     *
     * @param int    $user_id WordPress User ID.
     * @param string $pin     4-digit PIN string.
     * @return array [ 'success' => bool, 'message' => string ]
     */
    public function set_pin($user_id, $pin) {
        $check = $this->validate_pin_format($pin);
        if (! $check['success']) {
            return $check;
        }

        return $this->commit_pin_hash($user_id, wp_hash_password(trim((string) $pin)));
    }

    /**
     * Verify user's 4-digit transaction PIN with lockout protection.
     *
     * @param int    $user_id WordPress User ID.
     * @param string $pin     4-digit PIN.
     * @return array [ 'success' => bool, 'message' => string ]
     */
    public function verify_pin($user_id, $pin) {
        global $wpdb;

        $wallet = $this->get_wallet($user_id);
        if (! $wallet || empty($wallet->pin_hash)) {
            return array(
                'success' => false,
                'message' => __('You have not set up a transaction PIN yet. Please create one to continue.', 'kovapoint-vtu'),
            );
        }

        $table = $wpdb->prefix . 'kovapoint_wallets';

        // Check if currently locked
        if (! empty($wallet->pin_locked_until)) {
            $lock_time = strtotime($wallet->pin_locked_until);
            $now       = current_time('timestamp');

            if ($lock_time > $now) {
                $wait_mins = ceil(($lock_time - $now) / 60);
                return array(
                    'success' => false,
                    'message' => sprintf(
                        /* translators: %d: count/number (PIN temporarily locked due to too many failed attempts. Please...) */
                        __('PIN temporarily locked due to too many failed attempts. Please wait %d minute(s).', 'kovapoint-vtu'),
                        $wait_mins
                    ),
                );
            }
        }

        // Verify hash
        if (wp_check_password($pin, $wallet->pin_hash)) {
            // Reset failed counter on success
            if ($wallet->pin_failed_attempts > 0 || ! empty($wallet->pin_locked_until)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
                $wpdb->update(
                    $table,
                    array(
                        'pin_failed_attempts' => 0,
                        'pin_locked_until'    => null,
                    ),
                    array('user_id' => $user_id),
                    array('%d', '%s'),
                    array('%d')
                );
            }

            return array(
                'success' => true,
                'message' => __('PIN verified.', 'kovapoint-vtu'),
            );
        }

        // Increment failed attempts
        $new_attempts = $wallet->pin_failed_attempts + 1;
        $lock_until   = null;

        if ($new_attempts >= 5) {
            // Lock for 15 minutes after 5 consecutive failures
            $lock_until = gmdate('Y-m-d H:i:s', current_time('timestamp') + (15 * 60));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $wpdb->update(
            $table,
            array(
                'pin_failed_attempts' => $new_attempts,
                'pin_locked_until'    => $lock_until,
            ),
            array('user_id' => $user_id),
            array('%d', '%s'),
            array('%d')
        );

        if ($lock_until) {
            return array(
                'success' => false,
                'message' => __('Too many incorrect PIN attempts. Your transaction capability has been locked for 15 minutes.', 'kovapoint-vtu'),
            );
        }

        $remaining = 5 - $new_attempts;
        return array(
            'success' => false,
            'message' => sprintf(
                /* translators: %d: count/number (Incorrect PIN. You have %d attempt(s) remaining before a tempo...) */
                __('Incorrect PIN. You have %d attempt(s) remaining before a temporary lock.', 'kovapoint-vtu'),
                $remaining
            ),
        );
    }

    /**
     * Atomically credit user's wallet with ledger entry and idempotency.
     *
     * @param int    $user_id     WordPress User ID.
     * @param float  $amount      Amount to credit.
     * @param string $description Transaction narrative.
     * @param string $reference   Unique transaction reference.
     * @param string $channel     Channel (e.g. 'dva_webhook', 'admin_deposit', 'manual').
     * @param array  $metadata    Optional extra metadata.
     * @return array [ 'success' => bool, 'message' => string, 'balance' => float ]
     */
    public function credit($user_id, $amount, $description, $reference = '', $channel = 'manual', $metadata = array()) {
        global $wpdb;

        $user_id = absint($user_id);
        $amount  = round(floatval($amount), 2);

        if ($amount <= 0) {
            return array(
                'success' => false,
                'message' => __('Credit amount must be greater than zero.', 'kovapoint-vtu'),
            );
        }

        $ref = ! empty($reference) ? sanitize_text_field($reference) : 'KP_CR_' . strtoupper(wp_generate_password(12, false));

        // Idempotency check: don't process duplicate reference
        $tx_table = $wpdb->prefix . 'kovapoint_transactions';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}kovapoint_transactions WHERE reference = %s LIMIT 1",
            $ref
        ));

        if ($existing) {
            return array(
                'success' => true,
                'message' => __('Duplicate transaction reference acknowledged.', 'kovapoint-vtu'),
                'balance' => $this->get_balance($user_id),
            );
        }

        $wallets_table = $wpdb->prefix . 'kovapoint_wallets';
        $current_wallet = $this->get_wallet($user_id);
        $balance_before = $current_wallet ? (float) $current_wallet->balance : 0.00;

        if ('admin' !== $channel && 'admin_deposit' !== $channel && 'system_refund' !== $channel && (($current_wallet && 'suspended' === ($current_wallet->status ?? 'active')) || '1' === (string) get_user_meta($user_id, 'kovapoint_account_suspended', true))) {
            return array(
                'success' => false,
                'message' => __('Your account is currently suspended. Please contact support.', 'kovapoint-vtu'),
                'balance' => $balance_before,
            );
        }
        $balance_after  = round($balance_before + $amount, 2);

        // Atomic balance update
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}kovapoint_wallets SET balance = balance + %f WHERE user_id = %d",
            $amount,
            $user_id
        ));

        if (false === $updated) {
            return array(
                'success' => false,
                'message' => __('Database error updating wallet balance.', 'kovapoint-vtu'),
            );
        }

        // Record immutable ledger entry
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table query requiring live uncached data.
        $wpdb->insert(
            $tx_table,
            array(
                'user_id'        => $user_id,
                'reference'      => $ref,
                'type'           => 'credit',
                'service_code'   => 'wallet_funding',
                'description'    => sanitize_text_field($description),
                'amount'         => $amount,
                'fee'            => 0.00,
                'balance_before' => $balance_before,
                'balance_after'  => $balance_after,
                'status'         => 'successful',
                'channel'        => sanitize_text_field($channel),
                'metadata'       => ! empty($metadata) ? wp_json_encode($metadata) : null,
                'created_at'     => current_time('mysql'),
            ),
            array('%d', '%s', '%s', '%s', '%s', '%f', '%f', '%f', '%f', '%s', '%s', '%s', '%s')
        );

        $tx_id = $wpdb->insert_id;

        do_action('kovapoint_wallet_credited', $user_id, $amount, $tx_id, $ref);

        return array(
            'success'   => true,
            'message'   => __('Wallet credited successfully.', 'kovapoint-vtu'),
            'balance'   => $balance_after,
            'reference' => $ref,
        );
    }

    /**
     * Atomically debit user's wallet with concurrency guard and balance check.
     *
     * @param int    $user_id      WordPress User ID.
     * @param float  $amount       Amount to debit.
     * @param string $description  Transaction narrative.
     * @param string $reference    Unique transaction reference.
     * @param string $service_code Service code (e.g. 'airtime', 'data').
     * @param string $recipient    Recipient phone/meter number.
     * @param string $channel      Channel ('web_terminal', 'woocommerce').
     * @param array  $metadata     Optional extra metadata.
     * @return array [ 'success' => bool, 'message' => string, 'balance' => float ]
     */
    public function debit($user_id, $amount, $description, $reference = '', $service_code = 'vending', $recipient = '', $channel = 'web_terminal', $metadata = array()) {
        global $wpdb;

        $user_id = absint($user_id);
        $amount  = round(floatval($amount), 2);

        if ($amount <= 0) {
            return array(
                'success' => false,
                'message' => __('Debit amount must be greater than zero.', 'kovapoint-vtu'),
            );
        }

        $ref = ! empty($reference) ? sanitize_text_field($reference) : 'KP_DB_' . strtoupper(wp_generate_password(12, false));

        $wallets_table = $wpdb->prefix . 'kovapoint_wallets';
        $current_wallet = $this->get_wallet($user_id);
        $balance_before = $current_wallet ? (float) $current_wallet->balance : 0.00;

        if ('admin' !== $channel && 'admin_deposit' !== $channel && 'system_refund' !== $channel && (($current_wallet && 'suspended' === ($current_wallet->status ?? 'active')) || '1' === (string) get_user_meta($user_id, 'kovapoint_account_suspended', true))) {
            return array(
                'success' => false,
                'message' => __('Your account is currently suspended. Please contact support.', 'kovapoint-vtu'),
                'balance' => $balance_before,
            );
        }

        if ($balance_before < $amount) {
            return array(
                'success' => false,
                'message' => sprintf(
                    /* translators: 1: value 1, 2: value 2 (Insufficient wallet balance: Required ₦%1$s, Available ₦%2$s. ...) */
                    __('Insufficient wallet balance: Required ₦%1$s, Available ₦%2$s. Please top up your wallet.', 'kovapoint-vtu'),
                    number_format($amount, 2),
                    number_format($balance_before, 2)
                ),
                'balance' => $balance_before,
            );
        }

        // Concurrency Guard: Atomic subtraction requiring balance >= amount
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}kovapoint_wallets SET balance = balance - %f WHERE user_id = %d AND balance >= %f",
            $amount,
            $user_id,
            $amount
        ));

        if (! $updated) {
            return array(
                'success' => false,
                'message' => __('Transaction could not be completed due to insufficient balance or concurrent operation.', 'kovapoint-vtu'),
                'balance' => $this->get_balance($user_id),
            );
        }

        $balance_after = round($balance_before - $amount, 2);
        $tx_table      = $wpdb->prefix . 'kovapoint_transactions';

        // Record immutable ledger entry
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table query requiring live uncached data.
        $wpdb->insert(
            $tx_table,
            array(
                'user_id'        => $user_id,
                'reference'      => $ref,
                'type'           => 'debit',
                'service_code'   => sanitize_text_field($service_code),
                'description'    => sanitize_text_field($description),
                'recipient'      => sanitize_text_field($recipient),
                'amount'         => $amount,
                'fee'            => 0.00,
                'balance_before' => $balance_before,
                'balance_after'  => $balance_after,
                'status'         => 'successful',
                'channel'        => sanitize_text_field($channel),
                'metadata'       => ! empty($metadata) ? wp_json_encode($metadata) : null,
                'created_at'     => current_time('mysql'),
            ),
            array('%d', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%f', '%f', '%s', '%s', '%s', '%s')
        );

        $tx_id = $wpdb->insert_id;

        do_action('kovapoint_wallet_debited', $user_id, $amount, $tx_id, $ref);

        return array(
            'success'   => true,
            'message'   => __('Wallet debited successfully.', 'kovapoint-vtu'),
            'balance'   => $balance_after,
            'reference' => $ref,
            'tx_id'     => $tx_id,
        );
    }

    /**
     * Get paginated transaction history for a user.
     *
     * @param int $user_id WordPress User ID.
     * @param int $limit   Results per page.
     * @param int $offset  Offset.
     * @return array
     */
    public function get_transactions($user_id, $limit = 20, $offset = 0) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}kovapoint_transactions WHERE user_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d",
            absint($user_id),
            absint($limit),
            absint($offset)
        ));
    }

    /**
     * Count total transactions for a user.
     *
     * @param int $user_id WordPress User ID.
     * @return int
     */
    public function count_transactions($user_id) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}kovapoint_transactions WHERE user_id = %d",
            absint($user_id)
        ));
    }

    /**
     * Change an existing 4-digit PIN after verifying the current PIN.
     *
     * @param int    $user_id     WordPress User ID.
     * @param string $current_pin Existing PIN.
     * @param string $new_pin     New 4-digit PIN.
     * @return array{success: bool, message: string}
     */
    public function change_pin($user_id, $current_pin, $new_pin) {
        $check = $this->verify_pin($user_id, $current_pin);
        if (! $check['success']) {
            return $check;
        }

        if (trim((string) $current_pin) === trim((string) $new_pin)) {
            return array(
                'success' => false,
                'message' => __('New PIN must be different from your current PIN.', 'kovapoint-vtu'),
            );
        }

        return $this->set_pin($user_id, $new_pin);
    }

    /**
     * Record a pending manual bank transfer funding proof for admin approval.
     *
     * @param int    $user_id      WordPress User ID.
     * @param float  $amount       Transfer amount.
     * @param string $sender_name  Depositor name on transfer receipt.
     * @param string $bank_ref     Bank session/transfer reference.
     * @return array{success: bool, message: string, reference?: string}
     */
    public function submit_manual_funding($user_id, $amount, $sender_name, $bank_ref = '', $target_bank = '') {
        global $wpdb;

        $user_id     = absint($user_id);
        $amount      = round(floatval($amount), 2);
        $sender_name = sanitize_text_field($sender_name);
        $bank_ref    = sanitize_text_field($bank_ref);
        $target_bank = sanitize_text_field($target_bank);

        if (! $user_id) {
            return array('success' => false, 'message' => __('Authentication required.', 'kovapoint-vtu'));
        }
        if ($amount < 100 || $amount > 10000000) {
            return array('success' => false, 'message' => __('Funding amount must be between ₦100 and ₦10,000,000.', 'kovapoint-vtu'));
        }
        if (empty($sender_name)) {
            return array('success' => false, 'message' => __('Please enter the account/sender name used for the transfer.', 'kovapoint-vtu'));
        }

        $wallet  = $this->get_wallet($user_id);
        $balance = $wallet ? (float) $wallet->balance : 0.00;
        $ref     = 'MNF_' . strtoupper(wp_generate_password(10, false));
        $tx_tbl  = $wpdb->prefix . 'kovapoint_transactions';

        $desc = sprintf('Manual Bank Transfer (%s)', $sender_name);
        if (! empty($target_bank)) {
            $desc .= ' -> ' . $target_bank;
        }
        if (! empty($bank_ref)) {
            $desc .= ' | Ref: ' . $bank_ref;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table query requiring live uncached data.
        $inserted = $wpdb->insert(
            $tx_tbl,
            array(
                'user_id'        => $user_id,
                'reference'      => $ref,
                'type'           => 'credit',
                'service_code'   => 'wallet_funding',
                'description'    => $desc,
                'amount'         => $amount,
                'fee'            => 0.00,
                'balance_before' => $balance,
                'balance_after'  => $balance,
                'status'         => 'pending',
                'channel'        => 'manual_transfer',
                'metadata'       => wp_json_encode(array(
                    'sender_name' => $sender_name,
                    'bank_ref'    => $bank_ref,
                    'target_bank' => $target_bank,
                )),
                'created_at'     => current_time('mysql'),
            ),
            array('%d', '%s', '%s', '%s', '%s', '%f', '%f', '%f', '%f', '%s', '%s', '%s', '%s')
        );

        if (! $inserted) {
            return array('success' => false, 'message' => __('Unable to save funding request. Please try again.', 'kovapoint-vtu'));
        }

        do_action('kovapoint_manual_funding_submitted', $user_id, $amount, $ref, $sender_name, $target_bank);

        return array(
            'success'   => true,
            'reference' => $ref,
            'message'   => __('Transfer notification submitted! Your wallet will be credited once verified by admin.', 'kovapoint-vtu'),
        );
    }

    /**
     * Fetch pending manual funding requests for WP Admin review.
     *
     * @param int $limit Max rows.
     * @return array
     */
    public function get_pending_funding_requests($limit = 30) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        return $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, u.user_email, u.display_name
             FROM {$wpdb->prefix}kovapoint_transactions t
             LEFT JOIN {$wpdb->users} u ON t.user_id = u.ID
             WHERE t.status = 'pending' AND t.type = 'credit' AND t.service_code = 'wallet_funding'
             ORDER BY t.created_at ASC LIMIT %d",
            absint($limit)
        ));
    }

    /**
     * Atomically approve a pending manual funding request and credit the user's wallet.
     *
     * @param int $tx_id Pending transaction ID.
     * @return array{success: bool, message: string, balance?: float}
     */
    public function approve_funding_request($tx_id) {
        global $wpdb;

        $tx_id  = absint($tx_id);
        $tx_tbl = $wpdb->prefix . 'kovapoint_transactions';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $tx     = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}kovapoint_transactions WHERE id = %d LIMIT 1", $tx_id));

        if (! $tx || 'pending' !== $tx->status || 'credit' !== $tx->type) {
            return array('success' => false, 'message' => __('Pending funding request not found or already processed.', 'kovapoint-vtu'));
        }

        $wallet         = $this->get_wallet($tx->user_id);
        $balance_before = $wallet ? (float) $wallet->balance : 0.00;
        $amount         = round((float) $tx->amount, 2);
        $balance_after  = round($balance_before + $amount, 2);
        $wallets_tbl    = $wpdb->prefix . 'kovapoint_wallets';

        // Transition status atomically first to avoid double-approval races
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $marked = $wpdb->update(
            $tx_tbl,
            array(
                'status'         => 'successful',
                'balance_before' => $balance_before,
                'balance_after'  => $balance_after,
            ),
            array('id' => $tx_id, 'status' => 'pending'),
            array('%s', '%f', '%f'),
            array('%d', '%s')
        );

        if (! $marked) {
            return array('success' => false, 'message' => __('Request was already processed.', 'kovapoint-vtu'));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}kovapoint_wallets SET balance = balance + %f WHERE user_id = %d",
            $amount,
            absint($tx->user_id)
        ));

        do_action('kovapoint_wallet_credited', absint($tx->user_id), $amount, $tx_id, $tx->reference);

        return array(
            'success' => true,
            'balance' => $balance_after,
            /* translators: %s: value (Approved & credited ₦%s to wallet.) */
            'message' => sprintf(__('Approved & credited ₦%s to wallet.', 'kovapoint-vtu'), number_format($amount, 2)),
        );
    }

    /**
     * Reject a pending manual funding request.
     *
     * @param int $tx_id Pending transaction ID.
     * @return array{success: bool, message: string}
     */
    public function reject_funding_request($tx_id) {
        global $wpdb;

        $tx_tbl  = $wpdb->prefix . 'kovapoint_transactions';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $updated = $wpdb->update(
            $tx_tbl,
            array('status' => 'failed'),
            array('id' => absint($tx_id), 'status' => 'pending'),
            array('%s'),
            array('%d', '%s')
        );

        if (! $updated) {
            return array('success' => false, 'message' => __('Pending funding request not found or already processed.', 'kovapoint-vtu'));
        }

        return array('success' => true, 'message' => __('Funding request marked as rejected.', 'kovapoint-vtu'));
    }
}
