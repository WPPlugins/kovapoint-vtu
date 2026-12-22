<?php
if (! defined('WPINC')) {
    die;
}

if (! function_exists('kovapoint_render_partial_home')) {
    /**
     * Render the public homepage showcase markup.
     *
     * @param array<string, mixed> $ctx Render context variables.
     */
    function kovapoint_render_partial_home(array $ctx) {
        $primary_col        = (string) ($ctx['primary_col'] ?? '#0f7640');
        $accent_col         = (string) ($ctx['accent_col'] ?? '#10b981');
        $hero_badge         = (string) ($ctx['hero_badge'] ?? '');
        $hero_title         = (string) ($ctx['hero_title'] ?? '');
        $hero_sub           = (string) ($ctx['hero_sub'] ?? '');
        $min_data_price     = $ctx['min_data_price'] ?? null;
        $fmt_price          = $ctx['fmt_price'] ?? static function ($v) { return (string) $v; };
        $airtime_disc       = (float) ($ctx['airtime_disc'] ?? 0);
        $is_logged          = ! empty($ctx['is_logged']);
        $dash_url           = (string) ($ctx['dash_url'] ?? '');
        $hero_cta_primary   = (string) ($ctx['hero_cta_primary'] ?? '');
        $hero_cta_secondary = (string) ($ctx['hero_cta_secondary'] ?? '');
        $biz_name           = (string) ($ctx['biz_name'] ?? '');
        $net_buckets        = is_array($ctx['net_buckets'] ?? null) ? $ctx['net_buckets'] : array();
        $cards              = is_array($ctx['cards'] ?? null) ? $ctx['cards'] : array();
        $is_pro             = ! empty($ctx['is_pro']);
        $cable_preview      = is_array($ctx['cable_preview'] ?? null) ? $ctx['cable_preview'] : array();
        $exam_plans         = is_array($ctx['exam_plans'] ?? null) ? $ctx['exam_plans'] : array();
        $elec_discos        = is_array($ctx['elec_discos'] ?? null) ? $ctx['elec_discos'] : array();
        $sms_plans          = is_array($ctx['sms_plans'] ?? null) ? $ctx['sms_plans'] : array();
        $smm_plans          = is_array($ctx['smm_plans'] ?? null) ? $ctx['smm_plans'] : array();
        $min_sms_price      = $ctx['min_sms_price'] ?? null;
        $min_smm_price      = $ctx['min_smm_price'] ?? null;
        $price_url          = (string) ($ctx['price_url'] ?? '');
        $hp                 = is_array($ctx['hp'] ?? null) ? $ctx['hp'] : array();
?>
        <div class="kp-edata" style="--kp-edata-primary:<?php echo esc_attr($primary_col); ?>;--kp-edata-accent:<?php echo esc_attr($accent_col); ?>;">
            <?php
            if (class_exists('Kovapoint_Broadcasts') && method_exists('Kovapoint_Broadcasts', 'render_dashboard_marquee')) {
                ob_start();
                Kovapoint_Broadcasts::render_dashboard_marquee();
                $marquee_markup = trim((string) ob_get_clean());
                if ('' !== $marquee_markup) {
                    echo '<div class="kp-edata-inner" style="padding-top:10px;padding-bottom:6px;">' . $marquee_markup . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered & escaped by render_dashboard_marquee().
                }
            }
            ?>

            <!-- 1. Full-Width Commercial Storefront Hero Band -->
            <section class="kp-edata-band kp-edata-band-hero">
                <div class="kp-edata-inner">
                    <div class="kp-edata-hero-grid">
                        <div>
                            <span class="kp-edata-eyebrow">&#9889; <?php echo esc_html($hero_badge); ?></span>
                            <h1><?php echo esc_html($hero_title); ?></h1>
                            <p class="kp-edata-hero-sub"><?php echo esc_html($hero_sub); ?></p>
                            <ul class="kp-edata-checks">
                                <li>&#10003; <?php echo esc_html__('Instant Automated Delivery (24/7)', 'kovapoint-vtu'); ?></li>
                                <?php if (null !== $min_data_price) : ?>
                                    <li>&#10003; <?php
                                    /* translators: %s: value (Data Starting at %s) */
                                    printf(esc_html__('Data Starting at %s', 'kovapoint-vtu'), esc_html($fmt_price($min_data_price))); ?></li>
                                <?php endif; ?>
                                <?php if ($airtime_disc > 0) : ?>
                                    <li>&#10003; <?php
                                    /* translators: %s: value (%s%% Airtime Discount) */
                                    printf(esc_html__('%s%% Airtime Discount', 'kovapoint-vtu'), esc_html(rtrim(rtrim(number_format($airtime_disc, 2), '0'), '.'))); ?></li>
                                <?php endif; ?>
                            </ul>
                            <div class="kp-edata-cta-row">
                                <?php if ($is_logged) : ?>
                                    <a href="<?php echo esc_url($dash_url); ?>" class="kp-edata-btn-primary"><?php echo esc_html__('Open My Dashboard', 'kovapoint-vtu'); ?> &rarr;</a>
                                <?php else : ?>
                                    <?php if (get_option('users_can_register')) : ?>
                                        <a href="<?php echo esc_url(wp_registration_url()); ?>" class="kp-edata-btn-primary"><?php echo esc_html($hero_cta_primary); ?></a>
                                        <a href="<?php echo esc_url(wp_login_url($dash_url)); ?>" class="kp-edata-btn-outline"><?php echo esc_html__('Login to Portal', 'kovapoint-vtu'); ?></a>
                                    <?php else : ?>
                                        <a href="<?php echo esc_url(wp_login_url($dash_url)); ?>" class="kp-edata-btn-primary"><?php echo esc_html__('Login to Portal', 'kovapoint-vtu'); ?> &rarr;</a>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <a href="#kp-data-plans" class="kp-edata-btn-outline"><?php echo esc_html($hero_cta_secondary); ?></a>
                            </div>
                        </div>

                        <div class="kp-edata-snapshot">
                            <div class="kp-edata-snap-head">
                                <strong><?php echo esc_html__('Live Starting Data Rates', 'kovapoint-vtu'); ?></strong>
                                <span class="kp-edata-live-dot">&#9679; <?php echo esc_html($biz_name . ' Live'); ?></span>
                            </div>
                            <div class="kp-edata-snap-rows">
                                <?php foreach ($net_buckets as $net_slug => $nb) :
                                    if (empty($nb['plans'])) {
                                        continue;
                                    }
                                    $first_plan = $nb['plans'][0];
                                    ?>
                                    <a href="<?php echo esc_url(add_query_arg('service', 'data', $dash_url)); ?>" class="kp-edata-snap-row">
                                        <span class="kp-edata-net-pill" style="background:<?php echo esc_attr($nb['color']); ?>;"><?php echo esc_html(strtoupper($net_slug)); ?></span>
                                        <span style="flex:1;font-size:13px;font-weight:600;color:#1e293b;"><?php echo esc_html($first_plan['name']); ?></span>
                                        <strong style="color:var(--kp-edata-primary, #0f7640);font-size:14px;"><?php echo esc_html($fmt_price($first_plan['retail_price'])); ?></strong>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                            <a href="<?php echo esc_url(add_query_arg('service', 'data', $dash_url)); ?>" class="kp-edata-btn-primary" style="width:100%;justify-content:center;margin-top:14px;">
                                <?php echo esc_html__('Buy Data Now', 'kovapoint-vtu'); ?> &rarr;
                            </a>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 2. Services Directory Band -->
            <section class="kp-edata-band" id="kp-services-directory">
                <div class="kp-edata-inner">
                    <div class="kp-edata-sec-head">
                        <span class="kp-edata-eyebrow"><?php echo esc_html__('Automated Services', 'kovapoint-vtu'); ?></span>
                        <h2><?php
                        /* translators: %s: value (%s Services) */
                        printf(esc_html__('%s Services', 'kovapoint-vtu'), esc_html($biz_name)); ?></h2>
                        <p><?php echo esc_html__('Live pricing and active services tailored for your account.', 'kovapoint-vtu'); ?></p>
                    </div>
                    <div class="kp-edata-services-grid">
                        <?php foreach ($cards as $c) : ?>
                            <?php $target = add_query_arg('service', $c['slug'], $dash_url); ?>
                            <a href="<?php echo esc_url($target); ?>" class="kp-edata-svc-card">
                                <div class="kp-edata-svc-top">
                                    <span class="kp-edata-svc-ico" style="background:<?php echo esc_attr($c['bg']); ?>;color:<?php echo esc_attr($c['color']); ?>;"><?php echo esc_html(html_entity_decode((string) $c['icon'], ENT_QUOTES, 'UTF-8')); ?></span>
                                    <?php if (! empty($c['badge'])) : ?>
                                        <span class="kp-edata-svc-badge"><?php echo esc_html($c['badge']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <h3><?php echo esc_html($c['title']); ?></h3>
                                <p><?php echo esc_html($c['desc']); ?></p>
                                <span class="kp-edata-svc-cta"><?php echo esc_html__('Open Service', 'kovapoint-vtu'); ?> &rarr;</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>

            <!-- 3. Live Data Plans & Pro/Utility Rates Band -->
            <section class="kp-edata-band kp-edata-band-muted" id="kp-data-plans">
                <div class="kp-edata-inner">
                    <div class="kp-edata-sec-head">
                        <span class="kp-edata-eyebrow"><?php echo esc_html__('Wholesale & Retail Tariffs', 'kovapoint-vtu'); ?></span>
                        <h2><?php echo esc_html__('Live Data Plans & Prices', 'kovapoint-vtu'); ?></h2>
                        <p><?php
                        /* translators: %s: value (Exact customer prices currently active on %s.) */
                        printf(esc_html__('Exact customer prices currently active on %s.', 'kovapoint-vtu'), esc_html($biz_name)); ?></p>
                    </div>
                    <div class="kp-edata-plans-4col">
                        <?php foreach ($net_buckets as $net_slug => $nb) : ?>
                            <?php if (empty($nb['plans'])) { continue; } ?>
                            <div class="kp-edata-net-card">
                                <div class="kp-edata-net-head" style="background:<?php echo esc_attr($nb['color']); ?>;">
                                    <?php echo esc_html($nb['label']); ?>
                                </div>
                                <div class="kp-edata-net-body">
                                    <?php foreach ($nb['plans'] as $p) : ?>
                                        <div class="kp-edata-plan-row">
                                            <span><?php echo esc_html($p['name']); ?></span>
                                            <strong><?php echo esc_html($fmt_price($p['retail_price'])); ?></strong>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="kp-edata-net-foot">
                                    <a href="<?php echo esc_url(add_query_arg('service', 'data', $dash_url)); ?>" class="kp-edata-order-btn" style="background:<?php echo esc_attr($nb['color']); ?>;"><?php echo esc_html__('Order Now', 'kovapoint-vtu'); ?></a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($is_pro && (! empty($cable_preview) || ! empty($exam_plans) || ! empty($elec_discos) || ! empty($sms_plans) || ! empty($smm_plans))) : ?>
                        <div class="kp-edata-rates-grid">
                            <?php if (! empty($cable_preview)) : ?>
                                <div class="kp-edata-net-card">
                                    <div class="kp-edata-net-head" style="background:#7c3aed;"><?php echo esc_html__('CABLE TV BOUQUETS', 'kovapoint-vtu'); ?></div>
                                    <div class="kp-edata-net-body">
                                        <?php foreach (array_slice($cable_preview, 0, 6) as $cp) : ?>
                                            <div class="kp-edata-plan-row">
                                                <span><?php echo esc_html($cp['name']); ?></span>
                                                <strong><?php echo esc_html($fmt_price($cp['retail_price'])); ?></strong>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="kp-edata-net-foot">
                                        <a href="<?php echo esc_url(add_query_arg('service', 'cable', $dash_url)); ?>" class="kp-edata-order-btn" style="background:#7c3aed;"><?php echo esc_html__('Renew Cable TV', 'kovapoint-vtu'); ?></a>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (! empty($exam_plans)) : ?>
                                <div class="kp-edata-net-card">
                                    <div class="kp-edata-net-head" style="background:#047857;"><?php echo esc_html__('EXAM RESULT PINS', 'kovapoint-vtu'); ?></div>
                                    <div class="kp-edata-net-body">
                                        <?php foreach (array_slice($exam_plans, 0, 6) as $ep) : ?>
                                            <div class="kp-edata-plan-row">
                                                <span><?php echo esc_html($ep['name']); ?></span>
                                                <strong><?php echo esc_html($fmt_price($ep['retail_price'])); ?></strong>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="kp-edata-net-foot">
                                        <a href="<?php echo esc_url(add_query_arg('service', 'exam', $dash_url)); ?>" class="kp-edata-order-btn" style="background:#047857;"><?php echo esc_html__('Buy Exam PIN', 'kovapoint-vtu'); ?></a>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (! empty($elec_discos) || ! empty($sms_plans) || ! empty($smm_plans)) : ?>
                                <div class="kp-edata-net-card">
                                    <div class="kp-edata-net-head" style="background:#b45309;"><?php echo esc_html__('UTILITIES & DIGITAL FEES', 'kovapoint-vtu'); ?></div>
                                    <div class="kp-edata-net-body">
                                        <?php foreach (array_slice($elec_discos, 0, 4) as $ed) : ?>
                                            <div class="kp-edata-plan-row">
                                                <span><?php echo esc_html(($ed['short'] ?? '') . ' Electricity Fee'); ?></span>
                                                <strong><?php echo esc_html($fmt_price($ed['fee_prepaid'] ?? 0)); ?></strong>
                                            </div>
                                        <?php endforeach; ?>
                                        <?php if (null !== $min_sms_price) : ?>
                                            <div class="kp-edata-plan-row">
                                                <span><?php echo esc_html__('Bulk SMS (per unit)', 'kovapoint-vtu'); ?></span>
                                                <strong><?php echo esc_html($fmt_price($min_sms_price)); ?></strong>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (null !== $min_smm_price) : ?>
                                            <div class="kp-edata-plan-row">
                                                <span><?php echo esc_html__('SMM Growth (from)', 'kovapoint-vtu'); ?></span>
                                                <strong><?php echo esc_html($fmt_price($min_smm_price)); ?></strong>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="kp-edata-net-foot">
                                        <a href="<?php echo esc_url(add_query_arg('service', ! empty($elec_discos) ? 'electricity' : 'bulk_sms', $dash_url)); ?>" class="kp-edata-order-btn" style="background:#b45309;"><?php echo esc_html__('Pay Bills Now', 'kovapoint-vtu'); ?></a>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div style="text-align:center;margin-top:24px;">
                        <a href="<?php echo esc_url($price_url); ?>" class="kp-edata-btn-outline"><?php echo esc_html__('See Complete Rate Schedule', 'kovapoint-vtu'); ?> &rarr;</a>
                    </div>
                </div>
            </section>

            <?php if (! empty($hp['about']['enabled']) || ! empty($hp['mission_vision']['enabled'])) : ?>
                <!-- 4. About Us & Mission / Vision Band -->
                <section class="kp-edata-band" id="kp-about-us">
                    <div class="kp-edata-inner" style="display:grid;gap:24px;">
                        <?php if (! empty($hp['about']['enabled'])) : ?>
                            <div class="kp-edata-about-card">
                                <div class="kp-edata-about-grid">
                                    <div>
                                        <?php if (! empty($hp['about']['badge'])) : ?>
                                            <span class="kp-edata-eyebrow"><?php echo esc_html($hp['about']['badge']); ?></span>
                                        <?php endif; ?>
                                        <h2 class="kp-edata-about-title"><?php echo esc_html($hp['about']['title'] ?? ''); ?></h2>
                                        <p class="kp-edata-about-desc"><?php echo esc_html($hp['about']['description'] ?? ''); ?></p>
                                    </div>
                                    <div class="kp-edata-stats-col">
                                        <?php foreach (array(1, 2, 3) as $stat_num) :
                                            $val = $hp['about']["stat_{$stat_num}_value"] ?? '';
                                            $lbl = $hp['about']["stat_{$stat_num}_label"] ?? '';
                                            if ('' === $val && '' === $lbl) {
                                                continue;
                                            }
                                            ?>
                                            <div class="kp-edata-stat-row">
                                                <span class="kp-edata-stat-lbl"><?php echo esc_html($lbl); ?></span>
                                                <strong class="kp-edata-stat-val"><?php echo esc_html($val); ?></strong>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (! empty($hp['mission_vision']['enabled'])) : ?>
                            <div class="kp-edata-mv-grid">
                                <div class="kp-edata-mv-card">
                                    <div class="kp-edata-mv-ico" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                    </div>
                                    <h3><?php echo esc_html($hp['mission_vision']['mission_title'] ?? ''); ?></h3>
                                    <p><?php echo esc_html($hp['mission_vision']['mission_text'] ?? ''); ?></p>
                                </div>
                                <div class="kp-edata-mv-card">
                                    <div class="kp-edata-mv-ico" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    </div>
                                    <h3><?php echo esc_html($hp['mission_vision']['vision_title'] ?? ''); ?></h3>
                                    <p><?php echo esc_html($hp['mission_vision']['vision_text'] ?? ''); ?></p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if (! empty($hp['why_choose_us']['enabled']) && ! empty($hp['why_choose_us']['items'])) : ?>
                <!-- 5. Why Choose Us Pillars Band -->
                <section class="kp-edata-band kp-edata-band-muted" id="kp-why-choose-us">
                    <div class="kp-edata-inner">
                        <div class="kp-edata-sec-head">
                            <?php if (! empty($hp['why_choose_us']['badge'])) : ?>
                                <span class="kp-edata-eyebrow"><?php echo esc_html($hp['why_choose_us']['badge']); ?></span>
                            <?php endif; ?>
                            <h2><?php echo esc_html($hp['why_choose_us']['title'] ?? ''); ?></h2>
                            <?php if (! empty($hp['why_choose_us']['subtitle'])) : ?>
                                <p><?php echo esc_html($hp['why_choose_us']['subtitle']); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="kp-edata-pillars-grid">
                            <?php foreach ($hp['why_choose_us']['items'] as $idx => $pillar) : ?>
                                <div class="kp-edata-pillar-card">
                                    <span class="kp-edata-pillar-num"><?php echo esc_html(sprintf('%02d', $idx + 1)); ?></span>
                                    <h3><?php echo esc_html($pillar['title'] ?? ''); ?></h3>
                                    <p><?php echo esc_html($pillar['description'] ?? ''); ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <?php if (! empty($hp['testimonials']['enabled']) && ! empty($hp['testimonials']['items'])) : ?>
                <!-- 6. Customer Testimonials Band -->
                <section class="kp-edata-band" id="kp-testimonials">
                    <div class="kp-edata-inner">
                        <div class="kp-edata-sec-head">
                            <?php if (! empty($hp['testimonials']['badge'])) : ?>
                                <span class="kp-edata-eyebrow"><?php echo esc_html($hp['testimonials']['badge']); ?></span>
                            <?php endif; ?>
                            <h2><?php echo esc_html($hp['testimonials']['title'] ?? ''); ?></h2>
                            <?php if (! empty($hp['testimonials']['subtitle'])) : ?>
                                <p><?php echo esc_html($hp['testimonials']['subtitle']); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="kp-edata-testimonials-grid">
                            <?php foreach ($hp['testimonials']['items'] as $rev) :
                                $rev_name = trim((string) ($rev['name'] ?? 'Customer'));
                                $initial  = '' !== $rev_name ? strtoupper(substr($rev_name, 0, 1)) : 'K';
                                ?>
                                <div class="kp-edata-review-card">
                                    <div>
                                        <div class="kp-edata-stars" aria-label="5 out of 5 stars">&#9733;&#9733;&#9733;&#9733;&#9733;</div>
                                        <p class="kp-edata-review-quote">&ldquo;<?php echo esc_html($rev['quote'] ?? ''); ?>&rdquo;</p>
                                    </div>
                                    <div class="kp-edata-review-author">
                                        <span class="kp-edata-review-avatar"><?php echo esc_html($initial); ?></span>
                                        <div>
                                            <strong><?php echo esc_html($rev_name); ?></strong>
                                            <span><?php echo esc_html(! empty($rev['role']) ? $rev['role'] : __('Verified User', 'kovapoint-vtu')); ?></span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <?php if (! empty($hp['faqs']['enabled']) && ! empty($hp['faqs']['items'])) : ?>
                <!-- 7. FAQs Band -->
                <section class="kp-edata-band kp-edata-band-muted" id="kp-faqs">
                    <div class="kp-edata-inner">
                        <div class="kp-edata-sec-head">
                            <?php if (! empty($hp['faqs']['badge'])) : ?>
                                <span class="kp-edata-eyebrow"><?php echo esc_html($hp['faqs']['badge']); ?></span>
                            <?php endif; ?>
                            <h2><?php echo esc_html($hp['faqs']['title'] ?? ''); ?></h2>
                            <?php if (! empty($hp['faqs']['subtitle'])) : ?>
                                <p><?php echo esc_html($hp['faqs']['subtitle']); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="kp-edata-faq-list">
                            <?php foreach ($hp['faqs']['items'] as $idx => $faq) : ?>
                                <details<?php echo 0 === (int) $idx ? ' open' : ''; ?>>
                                    <summary><?php echo esc_html($faq['question'] ?? ''); ?></summary>
                                    <p><?php echo esc_html($faq['answer'] ?? ''); ?></p>
                                </details>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>
        </div>
        <?php
    }
}
