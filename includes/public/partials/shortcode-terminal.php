<?php
if (! defined('WPINC')) {
    die;
}

if (! function_exists('kovapoint_render_partial_terminal')) {
    /**
     * Render the public VTU vending terminal markup.
     *
     * @param array<string, mixed> $ctx Render context variables.
     */
    function kovapoint_render_partial_terminal(array $ctx) {
        $is_single        = ! empty($ctx['is_single']);
        $atts             = is_array($ctx['atts'] ?? null) ? $ctx['atts'] : array('default_network' => 'mtn');
        $mode_from_qs     = (string) ($ctx['mode_from_qs'] ?? 'airtime');
        $terminal_heading = (string) ($ctx['terminal_heading'] ?? '');
        $is_logged        = ! empty($ctx['is_logged']);
        $balance          = (float) ($ctx['balance'] ?? 0);
        $pro_enabled      = ! empty($ctx['pro_enabled']);
        $networks         = is_array($ctx['networks'] ?? null) ? $ctx['networks'] : array();
?>
        <div class="kp-terminal <?php echo $is_single ? 'kp-terminal-single' : ''; ?>" data-default-net="<?php echo esc_attr($atts['default_network']); ?>" data-default-mode="<?php echo esc_attr($mode_from_qs); ?>">
            <!-- Header & Float Balance -->
            <div class="kp-terminal-header">
                <h3 class="kp-terminal-title">
                    <span style="display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: #10b981;"></span>
                    <?php echo esc_html($terminal_heading); ?>
                </h3>
                <?php if ($is_logged) : ?>
                    <div class="kp-wallet-actions">
                        <div class="kp-wallet-badge">
                            <span style="font-size: 11px; opacity: 0.85; font-weight: normal;"><?php echo esc_html__('Balance:', 'kovapoint-vtu'); ?></span>
                            <span id="kp-balance-val">₦<?php echo esc_html(number_format($balance, 2)); ?></span>
                        </div>
                        <button type="button" id="kp-fund-wallet-shortcut" class="kp-fund-pill-btn">
                            + <?php echo esc_html__('Fund Wallet', 'kovapoint-vtu'); ?>
                        </button>
                    </div>
                <?php else : ?>
                    <a href="<?php echo esc_url(wp_login_url(get_permalink())); ?>" class="kp-wallet-badge guest">
                        <?php echo esc_html__('Sign In to Fund & Vend', 'kovapoint-vtu'); ?> &rarr;
                    </a>
                <?php endif; ?>
            </div>

            <!-- Mode Switcher (Grouped Navigation for Pro/Enterprise + Mobile Scroll) -->
            <?php do_action('kovapoint_terminal_before_body'); ?>
            <?php if ($pro_enabled || (function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('enterprise'))) : ?>
                <div id="kp-group-bar" class="kp-group-bar">
                    <button type="button" class="kp-group-pill active" data-kp-group="all"><?php echo esc_html__('All Services', 'kovapoint-vtu'); ?></button>
                    <button type="button" class="kp-group-pill" data-kp-group="telecom"><?php echo esc_html__('Telecom & Bills', 'kovapoint-vtu'); ?></button>
                    <button type="button" class="kp-group-pill" data-kp-group="pins"><?php echo esc_html__('PINs, SMS & SMM', 'kovapoint-vtu'); ?></button>
                    <button type="button" class="kp-group-pill" data-kp-group="business"><?php echo esc_html__('Markets & Pro Biz', 'kovapoint-vtu'); ?></button>
                    <button type="button" class="kp-group-pill" data-kp-group="account"><?php echo esc_html__('Wallet & History', 'kovapoint-vtu'); ?></button>
                </div>
            <?php endif; ?>
            <div class="kp-mode-switcher <?php echo ($pro_enabled || (function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('enterprise'))) ? 'kp-mode-switcher-pro' : 'kp-mode-switcher-4'; ?>">
                <button type="button" class="kp-mode-btn <?php echo 'airtime' === $mode_from_qs ? 'active' : ''; ?>" data-mode="airtime">
                    <span>&#9742;</span> <?php echo esc_html__('Airtime', 'kovapoint-vtu'); ?>
                </button>
                <button type="button" class="kp-mode-btn <?php echo 'data' === $mode_from_qs ? 'active' : ''; ?>" data-mode="data">
                    <span>&#128246;</span> <?php echo esc_html__('Data', 'kovapoint-vtu'); ?>
                </button>
                <?php do_action('kovapoint_terminal_mode_buttons', $mode_from_qs); ?>
                <button type="button" class="kp-mode-btn <?php echo 'wallet' === $mode_from_qs ? 'active' : ''; ?>" data-mode="wallet">
                    <span>&#128179;</span> <?php echo esc_html__('Wallet & Fund', 'kovapoint-vtu'); ?>
                </button>
                <button type="button" class="kp-mode-btn <?php echo 'history' === $mode_from_qs ? 'active' : ''; ?>" data-mode="history">
                    <span>&#128203;</span> <?php echo esc_html__('History', 'kovapoint-vtu'); ?>
                </button>
            </div>

            <!-- Vend Body (Airtime & Data) -->
            <div class="kp-terminal-body kp-vend-panel" style="display: <?php echo in_array($mode_from_qs, array('airtime', 'data'), true) ? 'block' : 'none'; ?>;">
                <!-- Carrier Network Selection -->
                <div class="kp-section-label"><?php echo esc_html__('1. Select Network', 'kovapoint-vtu'); ?></div>
                <div class="kp-network-grid">
                    <?php foreach ($networks as $key => $net) : ?>
                        <div class="kp-network-card <?php echo 'mtn' === $key ? 'active' : ''; ?>" data-network="<?php echo esc_attr($key); ?>">
                            <div class="kp-network-badge-dot" style="background: <?php echo esc_attr($net['color']); ?>; color: <?php echo esc_attr($net['text_color']); ?>;">
                                <?php echo esc_html(substr($net['name'], 0, 1)); ?>
                            </div>
                            <span class="kp-network-name"><?php echo esc_html($net['name']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Recipient Mobile Number -->
                <div class="kp-form-group">
                    <div class="kp-section-label"><?php echo esc_html__('2. Recipient Mobile Number', 'kovapoint-vtu'); ?></div>
                    <div class="kp-input-wrap">
                        <input type="tel" id="kp-phone-input" class="kp-input" placeholder="08012345678" maxlength="14" />
                        <span id="kp-phone-indicator" class="kp-phone-indicator" style="display: none; background: #e8f5e9; color: #0f7640;">MTN</span>
                    </div>
                    <div id="kp-ben-phone" class="kp-ben-row"></div>
                </div>

                <!-- AIRTIME SECTION -->
                <div class="kp-airtime-section">
                    <div class="kp-form-group">
                        <div class="kp-section-label">
                            <?php echo esc_html__('3. Enter Top-up Amount (₦)', 'kovapoint-vtu'); ?>
                            <?php $airtime_disc_pct = floatval(get_option('kovapoint_airtime_discount', 1.5)); ?>
                            <?php if ($airtime_disc_pct > 0) : ?>
                                <span style="float: right; color: #0f7640; font-size: 11px; font-weight: 700;">
                                    <?php
                                    printf(
                                        /* translators: %s: value (Up to %s%% Instant Discount) */
                                        esc_html__('Up to %s%% Instant Discount', 'kovapoint-vtu'),
                                        esc_html(rtrim(rtrim(number_format($airtime_disc_pct, 2), '0'), '.'))
                                    );
                                    ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <input type="number" id="kp-airtime-amount" class="kp-input" min="50" max="50000" step="50" value="500" placeholder="e.g. 1000" />
                        
                        <div class="kp-preset-grid">
                            <button type="button" class="kp-preset-btn" data-amount="100">₦100</button>
                            <button type="button" class="kp-preset-btn" data-amount="200">₦200</button>
                            <button type="button" class="kp-preset-btn active" data-amount="500">₦500</button>
                            <button type="button" class="kp-preset-btn" data-amount="1000">₦1,000</button>
                            <button type="button" class="kp-preset-btn" data-amount="2000">₦2,000</button>
                            <button type="button" class="kp-preset-btn" data-amount="5000">₦5,000</button>
                        </div>
                    </div>
                </div>

                <!-- DATA SECTION (Dual-Scoped Filters & Cards) -->
                <div class="kp-data-section" style="display: none;">
                    <div class="kp-scope-filters">
                        <!-- Primary Category Scoping -->
                        <div class="kp-section-label"><?php echo esc_html__('3. Select Data Plan Type', 'kovapoint-vtu'); ?></div>
                        <div class="kp-category-pills">
                            <button type="button" class="kp-chip active" data-category="all">
                                <?php echo esc_html__('All Bundles', 'kovapoint-vtu'); ?>
                                <span class="kp-chip-count">-</span>
                            </button>
                            <button type="button" class="kp-chip" data-category="sme">
                                <?php echo esc_html__('SME Data', 'kovapoint-vtu'); ?>
                                <span class="kp-chip-count">-</span>
                            </button>
                            <button type="button" class="kp-chip" data-category="corporate">
                                <?php echo esc_html__('Corporate Gifting', 'kovapoint-vtu'); ?>
                                <span class="kp-chip-count">-</span>
                            </button>
                            <button type="button" class="kp-chip" data-category="direct">
                                <?php echo esc_html__('Direct Data', 'kovapoint-vtu'); ?>
                                <span class="kp-chip-count">-</span>
                            </button>
                        </div>

                        <!-- Secondary Duration Scoping -->
                        <div class="kp-section-label" style="margin-top: 10px;"><?php echo esc_html__('Duration Filter', 'kovapoint-vtu'); ?></div>
                        <div class="kp-duration-pills">
                            <button type="button" class="kp-chip active" data-duration="all"><?php echo esc_html__('All Durations', 'kovapoint-vtu'); ?></button>
                            <button type="button" class="kp-chip" data-duration="daily"><?php echo esc_html__('Daily (1-3 Days)', 'kovapoint-vtu'); ?></button>
                            <button type="button" class="kp-chip" data-duration="weekly"><?php echo esc_html__('Weekly (7-14 Days)', 'kovapoint-vtu'); ?></button>
                            <button type="button" class="kp-chip" data-duration="monthly"><?php echo esc_html__('Monthly (30+ Days)', 'kovapoint-vtu'); ?></button>
                        </div>
                    </div>

                    <!-- Plan Cards Grid -->
                    <div id="kp-plans-container" class="kp-plans-container">
                        <!-- Populated by JS -->
                    </div>
                </div>

                <!-- Inline Insufficient Balance Helper -->
                <div id="kp-insufficient-banner" class="kp-notice kp-notice-error" style="display: none; margin-top: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <span id="kp-insufficient-text"></span>
                        <button type="button" id="kp-insufficient-fund-btn" class="kp-fund-pill-btn" style="flex-shrink: 0;">
                            + <?php echo esc_html__('Fund Wallet Now', 'kovapoint-vtu'); ?> &rarr;
                        </button>
                    </div>
                </div>

                <!-- Submit Action Button -->
                <button type="button" id="kp-action-btn" class="kp-action-btn" disabled>
                    <?php echo esc_html__('Select Plan to Continue', 'kovapoint-vtu'); ?>
                </button>
            </div>

            <?php do_action('kovapoint_terminal_extra_panels', $mode_from_qs); ?>

            <!-- Embedded Wallet & Funding Panel -->
            <div class="kp-terminal-wallet-panel" style="display: <?php echo 'wallet' === $mode_from_qs ? 'block' : 'none'; ?>;">
                <?php Kovapoint_Shortcodes::output_wallet_portal(array('embedded' => '1')); ?>
            </div>

            <!-- Embedded Transaction History Panel -->
            <div class="kp-terminal-history-panel" style="display: <?php echo 'history' === $mode_from_qs ? 'block' : 'none'; ?>;">
                <?php Kovapoint_Shortcodes::output_transactions_shortcode(array('limit' => 15, 'embedded' => '1')); ?>
            </div>
        </div>

        <!-- 4-Digit Security PIN Modal -->
        <div id="kp-pin-modal" class="kp-modal-overlay">
            <div class="kp-modal-card">
                <h3 id="kp-pin-modal-title" style="margin: 0 0 6px; font-size: 18px; color: #0f172a;"><?php echo esc_html__('Authorize Transaction', 'kovapoint-vtu'); ?></h3>
                <p id="kp-pin-modal-subtitle" style="margin: 0 0 14px; font-size: 13px; color: #64748b;"><?php echo esc_html__('Enter your 4-digit security PIN to complete wallet deduction.', 'kovapoint-vtu'); ?></p>

                <div id="kp-pin-summary" style="margin-bottom: 14px; text-align: left;"></div>

                <div id="kp-pin-error" style="display: none; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 8px 12px; border-radius: 8px; font-size: 12px; font-weight: 600; margin-bottom: 12px;"></div>

                <input type="text" id="kp-pin-input" name="kovapoint_vtu_pin_entry" class="kp-pin-input kp-pin-masked" maxlength="4" inputmode="numeric" pattern="[0-9]{4}" autocomplete="one-time-code" placeholder="••••" data-kovapoint-unreadonly="1" readonly />

                <div style="display: flex; gap: 10px; margin-top: 16px;">
                    <button type="button" id="kp-pin-close-btn" class="button button-large" style="flex: 1; height: 44px; border-radius: 10px;">
                        <?php echo esc_html__('Cancel', 'kovapoint-vtu'); ?>
                    </button>
                    <button type="button" id="kp-pin-confirm-btn" class="kp-action-btn" style="flex: 2; height: 44px; margin: 0; font-size: 14px;">
                        <?php echo esc_html__('Authorize & Pay', 'kovapoint-vtu'); ?>
                    </button>
                </div>
            </div>
        </div>

        <!-- Transaction Receipt Modal -->
        <div id="kp-receipt-modal" class="kp-modal-overlay">
            <div class="kp-modal-card">
                <div style="width: 50px; height: 50px; background: #e8f5e9; color: #10b981; border-radius: 25px; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; font-size: 26px; font-weight: 800;">
                    &#10003;
                </div>
                <h3 style="margin: 0 0 4px; font-size: 19px; color: #0f172a;"><?php echo esc_html__('Recharge Successful!', 'kovapoint-vtu'); ?></h3>
                <p style="margin: 0 0 16px; font-size: 13px; color: #64748b;"><?php echo esc_html__('Your transaction has been processed and credited by the carrier.', 'kovapoint-vtu'); ?></p>

                <div id="kp-receipt-details" class="kp-receipt-box"></div>

                <div style="display: flex; gap: 8px; margin-top: 18px; flex-wrap: wrap;">
                    <button type="button" class="button button-large kp-print-receipt-btn" data-print-mode="thermal" style="flex: 1; height: 42px; border-radius: 10px;">
                        <?php echo esc_html__('80mm POS', 'kovapoint-vtu'); ?>
                    </button>
                    <button type="button" class="button button-large kp-print-receipt-btn" data-print-mode="a4" style="flex: 1; height: 42px; border-radius: 10px;">
                        <?php echo esc_html__('A4 / PDF', 'kovapoint-vtu'); ?>
                    </button>
                    <button type="button" id="kp-receipt-close-btn" class="kp-action-btn" style="flex: 1; height: 42px; margin: 0; font-size: 14px;">
                        <?php echo esc_html__('Done', 'kovapoint-vtu'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }
}
