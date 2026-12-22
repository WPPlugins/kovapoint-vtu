<?php
if (! defined('WPINC')) {
    die;
}

if (! function_exists('kovapoint_render_partial_own_portal')) {
    /**
     * Render the Own a VTU Portal wizard markup.
     *
     * @param array<string, mixed> $ctx Render context variables.
     */
    function kovapoint_render_partial_own_portal(array $ctx) {
        $is_emb     = ! empty($ctx['is_emb']);
        $ret_status = (string) ($ctx['ret_status'] ?? '');
        $ret_msg    = (string) ($ctx['ret_msg'] ?? '');
        $ret_name   = (string) ($ctx['ret_name'] ?? '');
        $ret_ref    = (string) ($ctx['ret_ref'] ?? '');
        $ret_url    = (string) ($ctx['ret_url'] ?? '');
        $ret_domain = (string) ($ctx['ret_domain'] ?? '');
        $biz_name   = (string) ($ctx['biz_name'] ?? '');
        $ajax_url   = (string) ($ctx['ajax_url'] ?? '');
        $nonce      = (string) ($ctx['nonce'] ?? '');
        $clean_back = (string) ($ctx['clean_back'] ?? '');
        $first_plan = is_array($ctx['first_plan'] ?? null) ? $ctx['first_plan'] : null;
        $first_ext  = (string) ($ctx['first_ext'] ?? '.com.ng');
        $exts       = is_array($ctx['exts'] ?? null) ? $ctx['exts'] : array();
        $plans      = is_array($ctx['plans'] ?? null) ? $ctx['plans'] : array();
        $catalog    = is_array($ctx['catalog'] ?? null) ? $ctx['catalog'] : array();
        $pref_name  = (string) ($ctx['pref_name'] ?? '');
        $pref_email = (string) ($ctx['pref_email'] ?? '');
        $pref_phone = (string) ($ctx['pref_phone'] ?? '');
        $gateways   = is_array($ctx['gateways'] ?? null) ? $ctx['gateways'] : array();
        $def_gw     = (string) ($ctx['def_gw'] ?? 'paystack');
?>
        <div class="<?php echo $is_emb ? 'kp-own-portal-wrap' : 'kp-terminal kp-own-portal-wrap'; ?>" style="padding: <?php echo $is_emb ? '0' : '22px'; ?>;">

            <?php if ('success' === $ret_status) : ?>
                <div style="background:#ecfdf5;border:2px solid #10b981;border-radius:14px;padding:18px 20px;margin-bottom:18px;color:#064e3b;">
                    <div style="font-size:16px;font-weight:800;margin-bottom:6px;">&#127881; <?php echo esc_html__('Your Portal is Ready & Live!', 'kovapoint-vtu'); ?></div>
                    <p style="margin:0 0 10px;font-size:13px;line-height:1.55;">
                        <?php
                        printf(
                            /* translators: 1: value 1, 2: value 2 (Congratulations! %1$s has been provisioned and your login cred...) */
                            esc_html__('Congratulations! %1$s has been provisioned and your login credentials were sent to your email. Ref: %2$s', 'kovapoint-vtu'),
                            '<strong>' . esc_html($ret_name ?: 'Your new portal') . '</strong>',
                            '<code>' . esc_html($ret_ref) . '</code>'
                        );
                        ?>
                    </p>
                    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
                        <?php if (! empty($ret_url)) : ?>
                            <a href="<?php echo esc_url($ret_url); ?>" target="_blank" rel="noopener noreferrer" class="kp-action-btn" style="display:inline-block;width:auto;margin:0;padding:10px 16px;text-decoration:none;">
                                <?php echo esc_html__('Open Your Live Staging URL', 'kovapoint-vtu'); ?> &rarr;
                            </a>
                        <?php endif; ?>
                        <?php if (! empty($ret_domain)) : ?>
                            <span style="font-size:12px;background:#fff;border:1px solid #a7f3d0;padding:7px 12px;border-radius:8px;">
                                <?php echo esc_html__('Custom Domain Queued:', 'kovapoint-vtu'); ?> <strong><?php echo esc_html($ret_domain); ?></strong>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif ('error' === $ret_status && '' !== $ret_msg) : ?>
                <div class="kp-notice kp-notice-error" style="display:block;margin-bottom:16px;"><?php echo esc_html($ret_msg); ?></div>
            <?php endif; ?>

            <div class="kp-wallet-hero" style="margin-bottom:16px;">
                <div>
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.8px;color:#fbbf24;">
                        <?php echo esc_html__('Portal Builder Platform', 'kovapoint-vtu'); ?>
                    </div>
                    <div style="font-size:22px;font-weight:800;margin-top:4px;"><?php echo esc_html__('Launch Your Own Branded Digital Portal', 'kovapoint-vtu'); ?></div>
                    <p style="margin:4px 0 0;font-size:12.5px;color:#d1fae5;">
                        <?php
                        /* translators: %s: value (Powered via %s • Pick a brand name, check domain availability...) */
                        printf(esc_html__('Powered via %s • Pick a brand name, check domain availability, select a package & go live.', 'kovapoint-vtu'), esc_html($biz_name)); ?>
                    </p>
                </div>
            </div>

                <?php
                wp_enqueue_script('kovapoint-portal-ui');
                $op_config = wp_json_encode(array(
                    'ajaxUrl'      => $ajax_url,
                    'nonce'        => $nonce,
                    'retUrl'       => $clean_back,
                    'planId'       => absint($first_plan['id'] ?? 0),
                    'planName'     => (string) ($first_plan['name'] ?? ''),
                    'planPrice'    => floatval($first_plan['hosted_price'] ?? 0),
                    'ext'          => $first_ext,
                    'isFreeDomain' => (! empty($exts[0]['is_free_tier_eligible']) || ! empty($exts[0]['is_free_with_portal'])),
                    'domainPrice'  => floatval($exts[0]['purchase_price'] ?? ($exts[0]['price'] ?? 0)),
                ));
                ?>
                <div id="kp-own-portal-app" data-config="<?php echo esc_attr($op_config); ?>">
                    <!-- Wizard Stepper Header -->
                    <div class="kp-op-stepper" id="kp-op-stepper">
                        <button type="button" class="kp-op-step-tab active" data-step="1">
                            <span class="kp-op-step-num" id="kp-op-snum-1">1</span>
                            <span>
                                <span style="display:block;font-size:10px;text-transform:uppercase;letter-spacing:.5px;opacity:.75;"><?php echo esc_html__('Step 1', 'kovapoint-vtu'); ?></span>
                                <span><?php echo esc_html__('Name & Domain Checker', 'kovapoint-vtu'); ?></span>
                            </span>
                        </button>
                        <button type="button" class="kp-op-step-tab locked" data-step="2">
                            <span class="kp-op-step-num" id="kp-op-snum-2">2</span>
                            <span>
                                <span style="display:block;font-size:10px;text-transform:uppercase;letter-spacing:.5px;opacity:.75;"><?php echo esc_html__('Step 2', 'kovapoint-vtu'); ?></span>
                                <span><?php echo esc_html__('Select Package', 'kovapoint-vtu'); ?></span>
                            </span>
                        </button>
                        <button type="button" class="kp-op-step-tab locked" data-step="3">
                            <span class="kp-op-step-num" id="kp-op-snum-3">3</span>
                            <span>
                                <span style="display:block;font-size:10px;text-transform:uppercase;letter-spacing:.5px;opacity:.75;"><?php echo esc_html__('Step 3', 'kovapoint-vtu'); ?></span>
                                <span><?php echo esc_html__('Payment & Launch', 'kovapoint-vtu'); ?></span>
                            </span>
                        </button>
                    </div>

                    <!-- STEP 1: Name & Domain Checker -->
                    <div class="kp-op-step-panel active" id="kp-op-step-1">
                        <div class="kp-op-card">
                            <div style="margin-bottom:14px;">
                                <div class="kp-section-label" style="margin:0;"><?php echo esc_html__('1. Choose Brand Name & Check Domain Availability', 'kovapoint-vtu'); ?></div>
                                <p style="margin:4px 0 0;font-size:12.5px;color:#64748b;"><?php echo esc_html__('Enter your desired brand name and pick a domain extension to verify live availability before selecting a package.', 'kovapoint-vtu'); ?></p>
                            </div>

                            <div class="kp-op-domain-row">
                                <div>
                                    <label class="kp-field-label" for="kp-op-biz-name"><?php echo esc_html__('Business / Portal Name', 'kovapoint-vtu'); ?></label>
                                    <input type="text" id="kp-op-biz-name" class="kp-input" style="width:100%;padding:11px 14px;border:1px solid #cbd5e1;border-radius:10px;" placeholder="e.g. SwiftPay Hub" autocomplete="off" />
                                </div>
                                <button type="button" id="kp-op-check-btn" class="kp-action-btn" style="width:auto;margin:0;padding:11px 18px;">
                                    <?php echo esc_html__('Check Domain', 'kovapoint-vtu'); ?>
                                </button>
                            </div>

                            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                                <span style="font-size:12px;font-weight:700;color:#475569;"><?php echo esc_html__('Domain Extension:', 'kovapoint-vtu'); ?></span>
                                <?php foreach ($exts as $idx => $ex) :
                                    $ext_name = (string) ($ex['extension'] ?? '.com.ng');
                                    $is_free  = ! empty($ex['is_free_tier_eligible']) || ! empty($ex['is_free_with_portal']);
                                    $ext_pr   = floatval($ex['purchase_price'] ?? ($ex['price'] ?? 0));
                                    ?>
                                    <button type="button"
                                            class="kp-op-ext-btn<?php echo 0 === $idx ? ' active' : ''; ?>"
                                            data-ext="<?php echo esc_attr($ext_name); ?>"
                                            data-free="<?php echo $is_free ? '1' : '0'; ?>"
                                            data-price="<?php echo esc_attr($ext_pr); ?>">
                                        <?php echo esc_html($ext_name); ?>
                                        (<?php echo $is_free ? esc_html__('FREE', 'kovapoint-vtu') : '+&#8358;' . esc_html(number_format($ext_pr)); ?>)
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <div id="kp-op-domain-status" class="kp-op-status"></div>
                            <div id="kp-op-domain-suggestions" class="kp-op-sugg-row" style="display:none;"></div>

                            <div class="kp-op-wizard-footer">
                                <span style="font-size:12px;color:#64748b;" id="kp-op-step1-hint">
                                    <?php echo esc_html__('Confirm an available domain to proceed to packages.', 'kovapoint-vtu'); ?>
                                </span>
                                <button type="button" id="kp-op-to-step-2" class="kp-action-btn" style="width:auto;margin:0;padding:11px 22px;" disabled>
                                    <?php echo esc_html__('Continue to Select Package', 'kovapoint-vtu'); ?> &rarr;
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 2: Select Package -->
                    <div class="kp-op-step-panel" id="kp-op-step-2">
                        <div class="kp-op-card">
                            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:10px 14px;margin-bottom:16px;font-size:13px;">
                                <div>
                                    <span style="color:#166534;font-weight:700;">&#10003; <?php echo esc_html__('Domain Reserved for Checkout:', 'kovapoint-vtu'); ?></span>
                                    <strong id="kp-op-step2-domain-badge" style="color:#0f172a;margin-left:4px;">—</strong>
                                </div>
                                <button type="button" id="kp-op-edit-domain-btn" style="background:none;border:none;color:#0f7640;font-weight:700;font-size:12px;cursor:pointer;text-decoration:underline;padding:0;">
                                    <?php echo esc_html__('Change Domain', 'kovapoint-vtu'); ?>
                                </button>
                            </div>

                            <div style="margin-bottom:12px;">
                                <div class="kp-section-label" style="margin:0;"><?php echo esc_html__('2. Select a Portal Package', 'kovapoint-vtu'); ?></div>
                                <p style="margin:3px 0 0;font-size:12px;color:#64748b;"><?php echo esc_html__('Choose the hosting tier that fits your VTU business.', 'kovapoint-vtu'); ?></p>
                            </div>

                            <?php if (empty($plans)) : ?>
                                <div style="text-align:center;padding:24px;background:#fffbeb;border:1px solid #fde68a;border-radius:12px;margin-bottom:12px;">
                                    <p style="margin:0 0 12px;color:#92400e;font-size:13px;">
                                        <?php echo esc_html($catalog['message'] ?? __('Unable to load portal packages right now. Please click below to retry.', 'kovapoint-vtu')); ?>
                                    </p>
                                    <a href="<?php echo esc_url(add_query_arg('kovapoint_refresh_portals', '1', $clean_back)); ?>" class="kp-action-btn" style="display:inline-block;width:auto;margin:0;padding:10px 18px;text-decoration:none;">
                                        <?php echo esc_html__('Reload Packages', 'kovapoint-vtu'); ?>
                                    </a>
                                </div>
                            <?php else : ?>
                                <div class="kp-op-grid" id="kp-op-plans-grid">
                                    <?php foreach ($plans as $idx => $pl) :
                                        $p_id    = absint($pl['id'] ?? 0);
                                        $p_name  = (string) ($pl['name'] ?? '');
                                        $p_desc  = (string) ($pl['description'] ?? '');
                                        $p_price = floatval($pl['hosted_price'] ?? ($pl['price'] ?? 0));
                                        $p_renew = floatval($pl['hosted_renewal_price'] ?? $p_price);
                                        $p_tier  = absint($pl['tier_level'] ?? ($idx + 1));
                                        $p_feats = is_array($pl['features'] ?? null) ? $pl['features'] : array();
                                        ?>
                                        <div class="kp-op-plan<?php echo 0 === $idx ? ' active' : ''; ?>"
                                             data-plan-id="<?php echo esc_attr($p_id); ?>"
                                             data-plan-name="<?php echo esc_attr($p_name); ?>"
                                             data-plan-price="<?php echo esc_attr($p_price); ?>"
                                             data-plan-renew="<?php echo esc_attr($p_renew); ?>">
                                            <div>
                                                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;">
                                                    <span class="kp-method-badge info"><?php
                                                    /* translators: %d: count/number (Tier %d) */
                                                    printf(esc_html__('Tier %d', 'kovapoint-vtu'), absint($p_tier)); ?></span>
                                                    <?php if (1 === $idx || (count($plans) === 1 && 0 === $idx)) : ?>
                                                        <span class="kp-method-badge success"><?php echo esc_html__('Popular', 'kovapoint-vtu'); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <h3 style="margin:6px 0 4px;font-size:17px;font-weight:800;color:#0f172a;"><?php echo esc_html($p_name); ?></h3>
                                                <div style="font-size:24px;font-weight:900;color:#0f7640;margin:6px 0;">
                                                    &#8358;<?php echo esc_html(number_format($p_price, 2)); ?>
                                                </div>
                                                <div style="font-size:11.5px;color:#64748b;margin-bottom:10px;">
                                                    <?php
                                                    /* translators: %s: value (Annual hosting renewal: ₦%s/yr) */
                                                    printf(esc_html__('Annual hosting renewal: ₦%s/yr', 'kovapoint-vtu'), esc_html(number_format($p_renew, 2))); ?>
                                                </div>
                                                <?php if ('' !== $p_desc) : ?>
                                                    <p style="margin:0 0 10px;font-size:12.5px;color:#475569;line-height:1.5;"><?php echo esc_html($p_desc); ?></p>
                                                <?php endif; ?>
                                                <?php if (! empty($p_feats)) : ?>
                                                    <ul style="margin:0;padding-left:18px;font-size:12px;color:#334155;line-height:1.65;">
                                                        <?php foreach ($p_feats as $ft) : ?>
                                                            <li><?php echo esc_html((string) $ft); ?></li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                <?php endif; ?>
                                            </div>
                                            <button type="button" class="kp-action-btn kp-op-select-plan-btn" style="margin:0;">
                                                <?php echo 0 === $idx ? esc_html__('Selected Package ✓', 'kovapoint-vtu') : esc_html__('Select Package', 'kovapoint-vtu'); ?>
                                            </button>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="kp-op-wizard-footer">
                                <button type="button" id="kp-op-back-1" class="kp-op-btn-back">&larr; <?php echo esc_html__('Back to Domain Checker', 'kovapoint-vtu'); ?></button>
                                <button type="button" id="kp-op-to-step-3" class="kp-action-btn" style="width:auto;margin:0;padding:11px 22px;" <?php echo empty($plans) ? 'disabled' : ''; ?>>
                                    <?php echo esc_html__('Continue to Payment', 'kovapoint-vtu'); ?> &rarr;
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 3: Payment & Launch -->
                    <div class="kp-op-step-panel" id="kp-op-step-3">
                        <div class="kp-op-card" id="kp-op-checkout-card">
                            <div class="kp-section-label" style="margin-bottom:12px;"><?php echo esc_html__('3. Review Order & Complete Payment', 'kovapoint-vtu'); ?></div>

                            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;margin-bottom:16px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;font-size:13px;">
                                <div style="display:grid;gap:4px;">
                                    <div>
                                        <strong><?php echo esc_html__('Selected Package:', 'kovapoint-vtu'); ?></strong>
                                        <span id="kp-op-sum-plan"><?php echo esc_html($first_plan['name'] ?? ''); ?></span>
                                        <button type="button" id="kp-op-edit-plan-btn" style="background:none;border:none;color:#0f7640;font-weight:700;font-size:11.5px;cursor:pointer;text-decoration:underline;margin-left:6px;padding:0;"><?php echo esc_html__('Change', 'kovapoint-vtu'); ?></button>
                                    </div>
                                    <div style="font-size:12.5px;color:#475569;">
                                        <strong><?php echo esc_html__('Domain:', 'kovapoint-vtu'); ?></strong>
                                        <span id="kp-op-sum-domain"><?php echo esc_html__('Enter business name in Step 1', 'kovapoint-vtu'); ?></span>
                                        <button type="button" id="kp-op-edit-dom3-btn" style="background:none;border:none;color:#0f7640;font-weight:700;font-size:11.5px;cursor:pointer;text-decoration:underline;margin-left:6px;padding:0;"><?php echo esc_html__('Edit', 'kovapoint-vtu'); ?></button>
                                    </div>
                                </div>
                                <div style="text-align:right;">
                                    <div style="font-size:11px;text-transform:uppercase;color:#64748b;font-weight:700;"><?php echo esc_html__('Total Payable', 'kovapoint-vtu'); ?></div>
                                    <div id="kp-op-sum-total" style="font-size:22px;font-weight:900;color:#0f7640;">
                                        &#8358;<?php echo esc_html(number_format(floatval($first_plan['hosted_price'] ?? 0), 2)); ?>
                                    </div>
                                </div>
                            </div>

                            <div id="kp-op-checkout-notice" class="kp-notice" style="display:none;margin-bottom:12px;"></div>

                            <form id="kp-op-checkout-form" style="display:grid;gap:12px;">
                                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:10px;">
                                    <div>
                                        <label class="kp-field-label" for="kp-op-cust-name"><?php echo esc_html__('Portal Owner Full Name', 'kovapoint-vtu'); ?></label>
                                        <input type="text" id="kp-op-cust-name" class="kp-input" value="<?php echo esc_attr($pref_name); ?>" required placeholder="e.g. Chinedu Okafor" />
                                    </div>
                                    <div>
                                        <label class="kp-field-label" for="kp-op-cust-email"><?php echo esc_html__('Email Address (for Portal Credentials)', 'kovapoint-vtu'); ?></label>
                                        <input type="email" id="kp-op-cust-email" class="kp-input" value="<?php echo esc_attr($pref_email); ?>" required placeholder="owner@example.com" />
                                    </div>
                                    <div>
                                        <label class="kp-field-label" for="kp-op-cust-phone"><?php echo esc_html__('Phone Number', 'kovapoint-vtu'); ?></label>
                                        <input type="tel" id="kp-op-cust-phone" class="kp-input" value="<?php echo esc_attr($pref_phone); ?>" required placeholder="08012345678" />
                                    </div>
                                </div>

                                <div>
                                    <label class="kp-field-label" for="kp-op-gateway"><?php echo esc_html__('Payment Gateway (Secured Checkout)', 'kovapoint-vtu'); ?></label>
                                    <select id="kp-op-gateway" class="kp-input">
                                        <?php foreach ($gateways as $gw) :
                                            $gslug = (string) ($gw['slug'] ?? '');
                                            $glbl  = (string) ($gw['label'] ?? ucfirst($gslug));
                                            ?>
                                            <option value="<?php echo esc_attr($gslug); ?>" <?php selected($def_gw, $gslug); ?>>
                                                <?php echo esc_html($glbl); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="kp-op-wizard-footer">
                                    <button type="button" id="kp-op-back-2" class="kp-op-btn-back">&larr; <?php echo esc_html__('Back to Packages', 'kovapoint-vtu'); ?></button>
                                    <button type="submit" id="kp-op-pay-btn" class="kp-action-btn" style="width:auto;margin:0;padding:12px 24px;">
                                        <?php echo esc_html__('Pay & Launch My Portal', 'kovapoint-vtu'); ?> &rarr;
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
        </div>
        <?php
    }
}
