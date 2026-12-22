<?php
/**
 * KovaPoint Admin Shortcodes Reference Directory
 *
 * Adds "Shortcodes" under the KovaPoint VTU menu so merchants building custom pages
 * (Elementor, Gutenberg, or Classic Editor) can view and copy shortcodes entitled to their active tier.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Shortcodes_Admin {

    /**
     * Hook submenu registration under KovaPoint VTU.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'register_menu'), 32);
    }

    /**
     * Register KovaPoint VTU -> Shortcodes submenu page.
     */
    public static function register_menu() {
        add_submenu_page(
            null,
            __('Shortcodes Reference', 'kovapoint-vtu'),
            __('Shortcodes', 'kovapoint-vtu'),
            'manage_options',
            'kovapoint-shortcodes',
            array(__CLASS__, 'render_page')
        );
    }

    /**
     * Structured shortcode catalog categorized by license tier ('free', 'pro', 'enterprise').
     *
     * @return array<int, array<string, string>>
     */
    public static function get_catalog() {
        return array(
            array(
                'tier'  => 'free',
                'title' => __('Customer & Reseller User Dashboard (MSORG Style)', 'kovapoint-vtu'),
                'code'  => '[kovapoint_dashboard]',
                'atts'  => 'None',
                'desc'  => __('Full logged-in app dashboard featuring fixed sidebar navigation, wallet & virtual bank summary cards, separated quick service screens & recent history.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('White-Label Edata-Style Storefront Homepage', 'kovapoint-vtu'),
                'code'  => '[kovapoint_home]',
                'atts'  => 'None',
                'desc'  => __('Clean landing hero, live network data plans table, services grid & FAQs automatically filtered to your active tier.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('Branded Customer Login Form', 'kovapoint-vtu'),
                'code'  => '[kovapoint_login]',
                'atts'  => 'None',
                'desc'  => __('White-labeled Sign-In form tied directly to WordPress core authentication.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('Branded Customer Registration Form', 'kovapoint-vtu'),
                'code'  => '[kovapoint_register]',
                'atts'  => 'None',
                'desc'  => __('White-labeled Registration form that creates native WordPress subscriber accounts & auto-provisions wallets.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('All-in-One Interactive VTU Terminal', 'kovapoint-vtu'),
                'code'  => '[kovapoint_vtu]',
                'atts'  => 'default_mode="airtime|data|...", default_network="mtn|airtel|glo|9mobile", single="1"',
                'desc'  => __('Full self-service customer terminal with Carrier auto-detect, Saved Beneficiaries, PIN verification & POS receipts. Pass single="1" to lock onto one service tab.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('Focused Airtime Recharge Page', 'kovapoint-vtu'),
                'code'  => '[kovapoint_airtime]',
                'atts'  => 'default_network="mtn"',
                'desc'  => __('Single-focus Airtime purchase widget without the multi-tab navigation bar—ideal for dedicated Airtime landing pages.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('Focused Data Bundles Page', 'kovapoint-vtu'),
                'code'  => '[kovapoint_data]',
                'atts'  => 'default_network="mtn"',
                'desc'  => __('Single-focus SME, Corporate Gifting & Direct Data bundle purchase form with category/duration pills.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('Customer Wallet & Funding Portal', 'kovapoint-vtu'),
                'code'  => '[kovapoint_wallet]',
                'atts'  => 'None',
                'desc'  => __('Clean wallet funding portal displaying configured Auto Wallet (DVA), Online Card/USSD Checkout, and Manual Bank Transfer.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('Customer Profile & Password Editor', 'kovapoint-vtu'),
                'code'  => '[kovapoint_profile]',
                'atts'  => 'None',
                'desc'  => __('Self-service profile editor allowing customers to update their name, email, phone, and WordPress password.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('Branded Password Reset Form', 'kovapoint-vtu'),
                'code'  => '[kovapoint_lost_password]',
                'atts'  => 'None',
                'desc'  => __('White-labeled Password Reset request & confirmation page tied to WordPress password reset emails.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('Own a VTU Portal Commission Showcase', 'kovapoint-vtu'),
                'code'  => '[kovapoint_own_portal]',
                'atts'  => 'None',
                'desc'  => __('Turnkey VTU Portal offer page routed securely via KovaPoint with automatic platform-owner commission tracking.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('Security PIN & Email 2FA Settings', 'kovapoint-vtu'),
                'code'  => '[kovapoint_security]',
                'atts'  => 'None',
                'desc'  => __('Dedicated customer security panel for managing 4-digit Transaction Security PINs and Email Two-Factor Authentication (2FA).', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('Transaction History & Receipt Reprint', 'kovapoint-vtu'),
                'code'  => '[kovapoint_transactions]',
                'atts'  => 'None',
                'desc'  => __('Searchable customer ledger with instant 80mm POS Thermal & A4 PDF receipt re-printing (including electricity tokens & PINs).', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'free',
                'title' => __('Live Public Retail Price List', 'kovapoint-vtu'),
                'code'  => '[kovapoint_pricing]',
                'atts'  => 'None',
                'desc'  => __('Public pricing table synchronized live with your Pricebook markups and network offerings.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'pro',
                'title' => __('Focused Electricity Token Vending', 'kovapoint-vtu'),
                'code'  => '[kovapoint_electricity]',
                'atts'  => 'None',
                'desc'  => __('Prepaid/Postpaid electricity meter validation, saved meter chips, and instant token delivery.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'pro',
                'title' => __('Focused Cable TV Subscription', 'kovapoint-vtu'),
                'code'  => '[kovapoint_cable]',
                'atts'  => 'None',
                'desc'  => __('DStv, GOtv & StarTimes IUC smartcard verification, saved IUC chips, and instant bouquet renewal.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'pro',
                'title' => __('Focused WAEC / NECO / NABTEB Exam PINs', 'kovapoint-vtu'),
                'code'  => '[kovapoint_exam]',
                'atts'  => 'None',
                'desc'  => __('Result checker and exam registration PIN ordering with printable voucher receipts.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'pro',
                'title' => __('Recharge Card Printing (POS & A4)', 'kovapoint-vtu'),
                'code'  => '[kovapoint_card_printing]',
                'atts'  => 'None',
                'desc'  => __('Bulk telecom recharge card PIN generation formatted with the merchant business name for 80mm POS thermal or A4 printing.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'pro',
                'title' => __('Data e-PIN Voucher Printing', 'kovapoint-vtu'),
                'code'  => '[kovapoint_data_pin]',
                'atts'  => 'None',
                'desc'  => __('Printable data bundle voucher PINs for offline resellers and POS agents.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'pro',
                'title' => __('Bulk SMS Sender', 'kovapoint-vtu'),
                'code'  => '[kovapoint_bulk_sms]',
                'atts'  => 'None',
                'desc'  => __('Multi-recipient SMS composer with live character/page counter and Sender ID support.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'pro',
                'title' => __('SMM Social Media Boosting', 'kovapoint-vtu'),
                'code'  => '[kovapoint_smm]',
                'atts'  => 'None',
                'desc'  => __('Filterable Instagram, TikTok, YouTube & X growth campaign ordering terminal.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'pro',
                'title' => __('Airtime to Cash Converter', 'kovapoint-vtu'),
                'code'  => '[kovapoint_airtime_cash]',
                'atts'  => 'None',
                'desc'  => __('Customer airtime conversion submission with carrier USSD transfer guide & expected wallet payout calculation.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'pro',
                'title' => __('P2P Transfers, Reseller Tiers & Bank Withdrawals', 'kovapoint-vtu'),
                'code'  => '[kovapoint_p2p]',
                'atts'  => 'None',
                'desc'  => __('Wallet-to-Wallet P2P transfers, Reseller discount tier upgrades, referral earnings, and Seller/Affiliate bank payout withdrawal requests.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'pro',
                'title' => __('AssetHub Escrow Marketplace', 'kovapoint-vtu'),
                'code'  => '[kovapoint_assethub]',
                'atts'  => 'None',
                'desc'  => __('Full AssetHub digital marketplace & escrow order flow (local site listings + optional federated KovaPoint network listings).', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'pro',
                'title' => __('SocialMart Account Trading Marketplace', 'kovapoint-vtu'),
                'code'  => '[kovapoint_socialmart]',
                'atts'  => 'None',
                'desc'  => __('Full SocialMart verified social media account escrow storefront for buying & selling with automated settlement.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'enterprise',
                'title' => __('Identity Verification & NIN / BVN / CAC Slips', 'kovapoint-vtu'),
                'code'  => '[kovapoint_kyc]',
                'atts'  => 'None',
                'desc'  => __('Dedicated Enterprise KYC & slip retrieval form with PIN confirmation and printable slip output.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'enterprise',
                'title' => __('Virtual Numbers & Live OTP Inbox', 'kovapoint-vtu'),
                'code'  => '[kovapoint_vnum]',
                'atts'  => 'None',
                'desc'  => __('Disposable & permanent virtual phone number allocation paired with a live refreshable SMS/OTP inbox.', 'kovapoint-vtu'),
            ),
            array(
                'tier'  => 'enterprise',
                'title' => __('Sub-Reseller Developer API & REST Docs', 'kovapoint-vtu'),
                'code'  => '[kovapoint_developer_api]',
                'atts'  => 'None',
                'desc'  => __('Dedicated Developer API portal for generating sub-reseller Bearer API keys, configuring webhooks, and viewing REST API documentation.', 'kovapoint-vtu'),
            ),
        );
    }

    /**
     * Render Shortcodes reference page scoped to the active tier.
     */
    public static function render_page($embedded = false) {
        $is_pro      = function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('pro_services');
        $is_ent      = function_exists('kovapoint_tier_allows') && kovapoint_tier_allows('enterprise');
        $edition_lbl = $is_ent ? __('Core + Enterprise Add-on', 'kovapoint-vtu') : ($is_pro ? __('Core + Pro Add-on', 'kovapoint-vtu') : __('Free Core Engine', 'kovapoint-vtu'));

        $catalog  = self::get_catalog();
        $unlocked = array();
        $locked   = array();

        foreach ($catalog as $item) {
            $ok = ('free' === $item['tier'])
                || ('pro' === $item['tier'] && $is_pro)
                || ('enterprise' === $item['tier'] && $is_ent);
            if ($ok) {
                $unlocked[] = $item;
            } else {
                $locked[] = $item;
            }
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('KovaPoint VTU Shortcodes Reference', 'kovapoint-vtu'); ?></h1>
            <p style="font-size:13px;color:#475569;max-width:780px;">
                <?php echo esc_html__('Use these shortcodes inside Elementor, Gutenberg ("Shortcode" block), or any custom WordPress theme page. All local shortcodes render on any theme; external SaaS endpoints follow your connected KovaPoint service plan.', 'kovapoint-vtu'); ?>
            </p>

            <div style="background:#fff;border:1px solid #cbd5e1;border-left:4px solid #10b981;border-radius:8px;padding:12px 16px;margin:14px 0;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                <div>
                    <strong><?php echo esc_html__('Connected SaaS Plan:', 'kovapoint-vtu'); ?></strong>
                    <span style="display:inline-block;padding:2px 8px;border-radius:999px;background:#ecfdf5;color:#065f46;font-weight:700;text-transform:uppercase;font-size:11px;">
                        <?php echo esc_html($edition_lbl); ?>
                    </span>
                    <span style="color:#64748b;margin-left:8px;font-size:12px;">
                        <?php
                        /* translators: %d: count/number (%d shortcode(s) currently active on your site.) */
                        printf(esc_html__('%d shortcode(s) currently active on your site.', 'kovapoint-vtu'), count($unlocked)); ?>
                    </span>
                </div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-setup')); ?>" class="button button-primary">
                    <?php echo esc_html__('Open Storefront Page Wizard', 'kovapoint-vtu'); ?>
                </a>
            </div>

            <h2><?php echo esc_html__('Shortcodes Available on Your Site', 'kovapoint-vtu'); ?></h2>
            <table class="widefat striped" style="max-width:1100px;background:#fff;">
                <thead>
                    <tr>
                        <th style="width:22%;"><?php echo esc_html__('Service / Block', 'kovapoint-vtu'); ?></th>
                        <th style="width:24%;"><?php echo esc_html__('Shortcode (Click to Copy)', 'kovapoint-vtu'); ?></th>
                        <th style="width:8%;"><?php echo esc_html__('Tier', 'kovapoint-vtu'); ?></th>
                        <th style="width:18%;"><?php echo esc_html__('Attributes', 'kovapoint-vtu'); ?></th>
                        <th><?php echo esc_html__('What It Does', 'kovapoint-vtu'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($unlocked as $it) : ?>
                        <tr>
                            <td><strong><?php echo esc_html($it['title']); ?></strong></td>
                            <td>
                                <code class="kp-sc-code" style="font-size:12px;background:#f1f5f9;padding:3px 7px;border-radius:4px;"><?php echo esc_html($it['code']); ?></code>
                                <button type="button" class="button button-small kp-copy-sc" data-sc="<?php echo esc_attr($it['code']); ?>"><?php echo esc_html__('Copy', 'kovapoint-vtu'); ?></button>
                            </td>
                            <td><span style="text-transform:uppercase;font-size:10px;font-weight:700;color:#0f7640;"><?php echo esc_html($it['tier']); ?></span></td>
                            <td><code style="font-size:11px;"><?php echo esc_html($it['atts']); ?></code></td>
                            <td><?php echo esc_html($it['desc']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if (! empty($locked)) : ?>
                <h2 style="margin-top:28px;"><?php echo esc_html__('Companion SaaS Service Shortcodes (Optional Pro / Enterprise Modules)', 'kovapoint-vtu'); ?></h2>
                <table class="widefat striped" style="max-width:1100px;background:#fff;opacity:0.85;">
                    <thead>
                        <tr>
                            <th style="width:22%;"><?php echo esc_html__('Service / Block', 'kovapoint-vtu'); ?></th>
                            <th style="width:24%;"><?php echo esc_html__('Shortcode', 'kovapoint-vtu'); ?></th>
                            <th style="width:12%;"><?php echo esc_html__('Required Tier', 'kovapoint-vtu'); ?></th>
                            <th><?php echo esc_html__('What It Does', 'kovapoint-vtu'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($locked as $it) : ?>
                            <tr>
                                <td><strong><?php echo esc_html($it['title']); ?></strong></td>
                                <td><code><?php echo esc_html($it['code']); ?></code></td>
                                <td><span style="text-transform:uppercase;font-size:10px;font-weight:700;color:#7c3aed;"><?php echo esc_html($it['tier']); ?></span></td>
                                <td><?php echo esc_html($it['desc']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }
}
