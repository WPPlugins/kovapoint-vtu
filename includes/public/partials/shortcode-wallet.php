<?php
if (! defined('WPINC')) {
    die;
}

if (! function_exists('kovapoint_render_partial_wallet')) {
    /**
     * Render the public wallet balance and funding panel markup.
     *
     * @param array<string, mixed> $ctx Render context variables.
     */
    function kovapoint_render_partial_wallet(array $ctx) {
        $is_embedded = ! empty($ctx['is_embedded']);
        if (! is_user_logged_in()) {
            ?>
            <div class="<?php echo $is_embedded ? '' : 'kp-terminal '; ?>" style="padding: 36px 24px; text-align: center;">
                <h3 style="margin: 0 0 8px; font-size: 20px; color: #0f172a;"><?php echo esc_html__('Customer Digital Wallet', 'kovapoint-vtu'); ?></h3>
                <p style="margin: 0 0 20px; color: #64748b; font-size: 14px;"><?php echo esc_html__('Sign in to check your wallet balance, fund your account, manage your 4-digit PIN, and view receipts.', 'kovapoint-vtu'); ?></p>
                <div style="display: flex; justify-content: center; gap: 10px; flex-wrap: wrap;">
                    <a href="<?php echo esc_url(wp_login_url(get_permalink())); ?>" class="kp-action-btn" style="display: inline-block; width: auto; padding: 12px 26px; text-decoration: none;">
                        <?php echo esc_html__('Sign In to Wallet', 'kovapoint-vtu'); ?> &rarr;
                    </a>
                    <?php if (get_option('users_can_register')) : ?>
                        <a href="<?php echo esc_url(wp_registration_url()); ?>" class="kp-mode-btn" style="display: inline-flex; padding: 12px 22px; text-decoration: none;">
                            <?php echo esc_html__('Create Account', 'kovapoint-vtu'); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php
            return;
        }

        $user_id       = get_current_user_id();
        $biz_name      = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        $wallet        = kovapoint_wallet()->get_wallet($user_id);
        $balance       = $wallet ? (float) $wallet->balance : 0.00;
        $gateways      = class_exists('Kovapoint_Gateways') ? Kovapoint_Gateways::get_enabled_gateways() : array();
        $manual_on     = function_exists('kovapoint_manual_bank_enabled') ? kovapoint_manual_bank_enabled() : true;
        $manual_banks  = ($manual_on && function_exists('kovapoint_manual_bank_accounts')) ? kovapoint_manual_bank_accounts() : array();
        $dva_data      = apply_filters('kovapoint_wallet_dva_accounts_data', array('active' => false, 'provider' => '', 'accounts' => array()), $user_id);
        $dva_active    = ! empty($dva_data['active']);
        $dva_provider  = sanitize_key((string) ($dva_data['provider'] ?? ''));
        $dva_accounts  = ! empty($dva_data['accounts']) && is_array($dva_data['accounts']) ? $dva_data['accounts'] : array();
        $dva_fee_label = class_exists('Kovapoint_Gateways') ? Kovapoint_Gateways::get_dva_fee_badge_label() : __('Zero Fee Instant', 'kovapoint-vtu');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only wallet checkout return notice parameters.
        $topup_status  = isset($_GET['kovapoint_topup_status']) ? sanitize_key(wp_unslash($_GET['kovapoint_topup_status'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only wallet checkout return notice message.
        $topup_msg     = isset($_GET['kovapoint_topup_msg']) ? sanitize_text_field(rawurldecode(sanitize_text_field(wp_unslash($_GET['kovapoint_topup_msg'])))) : '';
        ?>
        <div class="<?php echo $is_embedded ? 'kp-wallet-portal' : 'kp-terminal kp-wallet-portal'; ?>">
            <!-- Hero Balance Banner -->
            <div class="kp-wallet-hero">
                <div>
                    <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #a7f3d0;">
                        <?php
                        /* translators: %s: value (%s Wallet Balance) */
                        printf(esc_html__('%s Wallet Balance', 'kovapoint-vtu'), esc_html($biz_name)); ?>
                    </div>
                    <div class="kp-wallet-balance-amt">₦<?php echo esc_html(number_format($balance, 2)); ?></div>
                </div>
                <div style="text-align: right;">
                    <span class="kp-status-badge success">
                        <?php echo esc_html__('Prepaid Funding', 'kovapoint-vtu'); ?>
                    </span>
                </div>
            </div>

            <?php if (! $is_embedded) : ?>
                <?php do_action('kovapoint_terminal_before_body'); ?>
            <?php endif; ?>

            <div class="kp-terminal-body">
                <!-- ONLY ACTIVE WALLET FUNDING GATEWAYS (Auto Wallet, Card Funding, Manual Bank Transfer) -->
                <div class="kp-wallet-panel" data-panel="fund" style="display: block;">
                    <?php if (! empty($topup_status) && ! empty($topup_msg)) : ?>
                        <div class="kp-notice <?php echo 'success' === $topup_status ? 'kp-notice-success' : 'kp-notice-error'; ?>" style="margin-bottom: 16px;">
                            <?php echo esc_html($topup_msg); ?>
                        </div>
                    <?php endif; ?>

                    <div id="kp-fund-notice" class="kp-notice" style="display: none; margin-bottom: 16px;"></div>

                    <?php if (! $dva_active && empty($gateways) && empty($manual_banks)) : ?>
                        <div class="kp-wallet-box" style="text-align: center; color: #64748b; font-size: 13px;">
                            <?php echo esc_html__('No wallet funding gateways are enabled or configured right now. Please contact support.', 'kovapoint-vtu'); ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($dva_active) : ?>
                        <!-- Gateway 1: Auto Wallet (Dedicated Virtual Accounts) -->
                        <div class="kp-wallet-box" style="margin-bottom: 16px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; gap: 8px;">
                                <div class="kp-section-label" style="margin: 0;"><?php echo esc_html__('Auto Wallet (Dedicated Bank Account)', 'kovapoint-vtu'); ?></div>
                                <span class="kp-method-badge info"><?php echo esc_html($dva_fee_label); ?></span>
                            </div>
                            <p style="margin: 0 0 12px; font-size: 12px; color: #64748b;">
                                <?php echo esc_html__('Transfer from any banking app or USSD to your personal account below for automatic wallet credit.', 'kovapoint-vtu'); ?>
                            </p>

                            <div id="kp-dva-list" style="display: grid; gap: 10px;">
                                <?php
                                $wp_user        = get_userdata($user_id);
                                $raw_disp_parts = preg_split('/\s+/', trim((string) ($wp_user ? ($wp_user->display_name ?: $wp_user->user_login) : '')));
                                $dva_first_def  = ($wp_user && '' !== trim((string) $wp_user->first_name)) ? trim((string) $wp_user->first_name) : ($raw_disp_parts[0] ?? '');
                                $dva_last_def   = ($wp_user && '' !== trim((string) $wp_user->last_name)) ? trim((string) $wp_user->last_name) : (count($raw_disp_parts) > 1 ? end($raw_disp_parts) : '');
                                ?>
                                <?php if (! empty($dva_accounts)) : ?>
                                    <?php $has_unverified_pv = false; ?>
                                    <?php foreach ($dva_accounts as $dva) : ?>
                                        <?php
                                        $raw_meta = json_decode((string) ($dva->raw_meta ?? ''), true);
                                        $is_pv_unverified = ('payvessel' === ($dva->provider ?? '')) && empty($raw_meta['kyc_verified']);
                                        if ($is_pv_unverified) {
                                            $has_unverified_pv = true;
                                        }
                                        $formatted_bank = function_exists('kovapoint_format_bank_display')
                                            ? kovapoint_format_bank_display($dva->bank_name ?? '', $dva->bank_code ?? '', $dva->provider ?? '')
                                            : ($dva->bank_name ?? '');
                                        ?>
                                        <div class="kp-bank-card">
                                            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:4px;">
                                                <div>
                                                    <span style="font-size:11px;color:#64748b;"><?php echo esc_html__('Account No:', 'kovapoint-vtu'); ?></span>
                                                    <span style="font-family:monospace;font-size:17px;font-weight:800;color:#0f7640;letter-spacing:0.5px;margin-left:4px;">
                                                        <?php echo esc_html($dva->account_number); ?>
                                                    </span>
                                                </div>
                                                <div style="display:flex;align-items:center;gap:6px;">
                                                    <span class="kp-status-badge success"><?php echo esc_html__('Active', 'kovapoint-vtu'); ?></span>
                                                    <button type="button" class="kp-copy-btn kp-copy-acct-btn" data-copy="<?php echo esc_attr($dva->account_number); ?>">
                                                        <?php echo esc_html__('Copy', 'kovapoint-vtu'); ?>
                                                    </button>
                                                </div>
                                            </div>
                                            <div style="font-size:12px;color:#334155;margin-top:4px;">
                                                <span style="color:#64748b;"><?php echo esc_html__('Bank Name:', 'kovapoint-vtu'); ?></span>
                                                <strong><?php echo esc_html($formatted_bank); ?></strong>
                                            </div>
                                            <div style="font-size:11px;color:#64748b;margin-top:4px;">
                                                <?php echo esc_html__('Account Name:', 'kovapoint-vtu'); ?> <strong><?php echo esc_html($dva->account_name); ?></strong>
                                            </div>
                                            <?php if ($is_pv_unverified) : ?>
                                                <div style="margin-top:8px;padding:7px 10px;border-radius:8px;background:#fffbeb;border:1px solid #fde68a;font-size:11px;color:#92400e;">
                                                    <strong><?php echo esc_html__('Daily limit: ₦30,000 (Tier-1)', 'kovapoint-vtu'); ?></strong> &mdash;
                                                    <?php echo esc_html__('Verify both BVN & NIN below to lift your daily limit.', 'kovapoint-vtu'); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php if ($has_unverified_pv) : ?>
                                        <form id="kp-dva-upgrade-form" style="display:grid;gap:8px;padding:12px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;margin-top:4px;">
                                            <div style="font-size:11.5px;font-weight:700;color:#0f172a;">
                                                <?php echo esc_html__('Remove ₦30,000 Daily Limit (PayVessel KYC Upgrade)', 'kovapoint-vtu'); ?>
                                            </div>
                                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:8px;">
                                                <input type="text" id="kp-dva-upgrade-first" class="kp-input" value="<?php echo esc_attr($dva_first_def); ?>" required placeholder="<?php echo esc_attr__('First Name', 'kovapoint-vtu'); ?>" />
                                                <input type="text" id="kp-dva-upgrade-last" class="kp-input" value="<?php echo esc_attr($dva_last_def); ?>" required placeholder="<?php echo esc_attr__('Last Name (Surname)', 'kovapoint-vtu'); ?>" />
                                            </div>
                                            <input type="text" id="kp-dva-upgrade-bvn" class="kp-input" maxlength="11" inputmode="numeric" required placeholder="<?php echo esc_attr__('1. Enter 11-digit BVN', 'kovapoint-vtu'); ?>" />
                                            <input type="text" id="kp-dva-upgrade-nin" class="kp-input" maxlength="11" inputmode="numeric" required placeholder="<?php echo esc_attr__('2. Enter 11-digit NIN', 'kovapoint-vtu'); ?>" />
                                            <button type="submit" id="kp-dva-upgrade-btn" class="kp-action-btn" style="margin:0;height:40px;font-size:12px;">
                                                <?php echo esc_html__('Verify BVN & NIN to Lift Limit', 'kovapoint-vtu'); ?> &rarr;
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else : ?>
                                    <form id="kp-dva-generate-form" style="display: grid; gap: 10px;">
                                        <div style="font-size: 12px; color: #475569;">
                                            <?php echo 'payvessel' === $dva_provider
                                                ? esc_html__('Generate your permanent 9PSB static bank account instantly without BVN or NIN (₦30,000/day limit until verified).', 'kovapoint-vtu')
                                                : esc_html__('Generate your permanent personal transfer account number for instant automated deposits.', 'kovapoint-vtu'); ?>
                                        </div>
                                        <?php if ('payvessel' === $dva_provider) : ?>
                                            <?php $saved_phone = get_user_meta($user_id, 'billing_phone', true) ?: get_user_meta($user_id, 'kovapoint_phone', true); ?>
                                            <div>
                                                <label class="kp-field-label" for="kp-dva-phone"><?php echo esc_html__('Mobile Phone Number (Required for 9PSB Account)', 'kovapoint-vtu'); ?></label>
                                                <input type="tel" id="kp-dva-phone" class="kp-input" value="<?php echo esc_attr((string) $saved_phone); ?>" required placeholder="08012345678" />
                                            </div>
                                        <?php else : ?>
                                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:8px;">
                                                <div>
                                                    <label class="kp-field-label" for="kp-dva-first"><?php echo esc_html__('First Name', 'kovapoint-vtu'); ?></label>
                                                    <input type="text" id="kp-dva-first" class="kp-input" value="<?php echo esc_attr($dva_first_def); ?>" required placeholder="<?php echo esc_attr__('First Name', 'kovapoint-vtu'); ?>" />
                                                </div>
                                                <div>
                                                    <label class="kp-field-label" for="kp-dva-last"><?php echo esc_html__('Last Name', 'kovapoint-vtu'); ?></label>
                                                    <input type="text" id="kp-dva-last" class="kp-input" value="<?php echo esc_attr($dva_last_def); ?>" required placeholder="<?php echo esc_attr__('Last Name', 'kovapoint-vtu'); ?>" />
                                                </div>
                                            </div>
                                            <div>
                                                <label class="kp-field-label"><?php echo esc_html__('Verification Document (BVN or NIN)', 'kovapoint-vtu'); ?></label>
                                                <input type="hidden" id="kp-dva-id-type" value="bvn" />
                                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-bottom:8px;padding:4px;border-radius:10px;background:#f1f5f9;border:1px solid #e2e8f0;">
                                                    <button type="button" class="kp-dva-id-tab kp-mode-btn active" data-id-type="bvn" style="margin:0;padding:8px;font-size:12px;font-weight:700;">
                                                        <?php echo esc_html__('BVN (11 Digits)', 'kovapoint-vtu'); ?>
                                                    </button>
                                                    <button type="button" class="kp-dva-id-tab kp-mode-btn" data-id-type="nin" style="margin:0;padding:8px;font-size:12px;font-weight:700;">
                                                        <?php echo esc_html__('NIN (11 Digits)', 'kovapoint-vtu'); ?>
                                                    </button>
                                                </div>
                                                <input type="text" id="kp-dva-bvn" class="kp-input" maxlength="11" inputmode="numeric" placeholder="<?php echo esc_attr__('Enter 11-digit BVN', 'kovapoint-vtu'); ?>" />
                                                <input type="text" id="kp-dva-nin" class="kp-input" maxlength="11" inputmode="numeric" style="display:none;" placeholder="<?php echo esc_attr__('Enter 11-digit NIN', 'kovapoint-vtu'); ?>" />
                                            </div>
                                        <?php endif; ?>
                                        <button type="submit" id="kp-dva-generate-btn" class="kp-action-btn" style="margin: 0; height: 44px; font-size: 13px;">
                                            <?php echo esc_html__('Generate Dedicated Account', 'kovapoint-vtu'); ?> &rarr;
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (! empty($gateways)) : ?>
                        <!-- Method B: Direct Online Card / Bank / USSD Payment (Paystack / Flutterwave / Monnify) -->
                        <div class="kp-wallet-box" style="margin-bottom: 16px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; gap: 8px;">
                                <div class="kp-section-label" style="margin: 0;"><?php echo esc_html__('Instant Card / USSD / Bank Checkout', 'kovapoint-vtu'); ?></div>
                                <span class="kp-method-badge success"><?php echo esc_html__('Instant Credit', 'kovapoint-vtu'); ?></span>
                            </div>
                            <p style="margin: 0 0 12px; font-size: 12px; color: #64748b;">
                                <?php
                                /* translators: %s: value (Fund your %s Wallet securely via ATM Debit Card, USSD, or inst...) */
                                printf(esc_html__('Fund your %s Wallet securely via ATM Debit Card, USSD, or instant bank payment.', 'kovapoint-vtu'), esc_html($biz_name)); ?>
                            </p>

                            <div style="margin-bottom: 12px;">
                                <label class="kp-field-label" for="kp-online-gateway"><?php echo esc_html__('Payment Gateway', 'kovapoint-vtu'); ?></label>
                                <select id="kp-online-gateway" class="kp-input">
                                    <?php foreach ($gateways as $gw_slug => $gw_label) : ?>
                                        <option value="<?php echo esc_attr($gw_slug); ?>"><?php echo esc_html($gw_label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="kp-preset-grid" style="margin-bottom: 12px;">
                                <button type="button" class="kp-preset-btn kp-online-preset" data-amount="1000">₦1,000</button>
                                <button type="button" class="kp-preset-btn kp-online-preset active" data-amount="2000">₦2,000</button>
                                <button type="button" class="kp-preset-btn kp-online-preset" data-amount="5000">₦5,000</button>
                                <button type="button" class="kp-preset-btn kp-online-preset" data-amount="10000">₦10,000</button>
                            </div>
                            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                <input type="number" id="kp-online-topup-amount" class="kp-input" min="100" step="100" value="2000" style="flex: 1; min-width: 140px;" placeholder="Amount (₦)" />
                                <button type="button" id="kp-online-topup-btn" class="kp-action-btn" style="width: auto; margin: 0; padding: 0 22px; height: 46px; font-size: 14px;">
                                    <?php echo esc_html__('Proceed to Checkout', 'kovapoint-vtu'); ?> &rarr;
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (! empty($manual_banks)) : ?>
                        <!-- Method C: Manual Direct Bank Transfer -->
                        <div class="kp-wallet-box">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; gap: 8px;">
                                <div class="kp-section-label" style="margin: 0;"><?php echo esc_html__('Manual Bank Transfer Deposit', 'kovapoint-vtu'); ?></div>
                                <span class="kp-method-badge warn"><?php echo esc_html__('Admin Verification', 'kovapoint-vtu'); ?></span>
                            </div>

                            <div style="display: grid; gap: 10px; margin-bottom: 14px;">
                                <?php foreach ($manual_banks as $mb) : ?>
                                    <div class="kp-bank-card">
                                        <div style="font-size:12px;color:#475569;margin-bottom:2px;">
                                            <strong><?php echo esc_html($mb['bank_name']); ?></strong>
                                        </div>
                                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                                            <span style="font-family:monospace;font-size:16px;font-weight:800;color:#0f7640;">
                                                <?php echo esc_html($mb['account_number']); ?>
                                            </span>
                                            <button type="button" class="kp-copy-btn kp-copy-acct-btn" data-copy="<?php echo esc_attr($mb['account_number']); ?>">
                                                <?php echo esc_html__('Copy', 'kovapoint-vtu'); ?>
                                            </button>
                                        </div>
                                        <?php if (! empty($mb['account_name'])) : ?>
                                            <div style="font-size:11px;color:#64748b;margin-top:3px;">
                                                <?php echo esc_html__('Account Name:', 'kovapoint-vtu'); ?> <strong><?php echo esc_html($mb['account_name']); ?></strong>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <form id="kp-manual-fund-form" style="display: grid; gap: 12px;">
                                <?php if (count($manual_banks) > 1) : ?>
                                    <div>
                                        <label class="kp-field-label" for="kp-manual-target-bank"><?php echo esc_html__('Transferred To Bank', 'kovapoint-vtu'); ?></label>
                                        <select id="kp-manual-target-bank" class="kp-input">
                                            <?php foreach ($manual_banks as $mb) : ?>
                                                <?php $lbl = $mb['bank_name'] . ' (' . $mb['account_number'] . ')'; ?>
                                                <option value="<?php echo esc_attr($lbl); ?>"><?php echo esc_html($lbl); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <label class="kp-field-label" for="kp-manual-amount"><?php echo esc_html__('Amount Sent (₦)', 'kovapoint-vtu'); ?></label>
                                    <input type="number" id="kp-manual-amount" class="kp-input" min="100" step="0.01" required placeholder="e.g. 5000" />
                                </div>
                                <div>
                                    <label class="kp-field-label" for="kp-manual-sender"><?php echo esc_html__('Sender Account Name', 'kovapoint-vtu'); ?></label>
                                    <input type="text" id="kp-manual-sender" class="kp-input" required placeholder="e.g. Chinedu Okafor" />
                                </div>
                                <div>
                                    <label class="kp-field-label" for="kp-manual-ref"><?php echo esc_html__('Bank Session ID / Reference (Optional)', 'kovapoint-vtu'); ?></label>
                                    <input type="text" id="kp-manual-ref" class="kp-input" placeholder="e.g. NIP/202611..." />
                                </div>
                                <button type="submit" id="kp-manual-submit-btn" class="kp-action-btn" style="margin-top: 4px;">
                                    <?php echo esc_html__('Submit Transfer Notice', 'kovapoint-vtu'); ?>
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }
}
