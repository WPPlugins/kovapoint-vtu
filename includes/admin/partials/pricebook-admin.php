<?php
if (! defined('WPINC')) {
    die;
}

if (! function_exists('kovapoint_render_partial_pricebook_admin')) {
    /**
     * Render admin Pricebook management screen.
     *
     * @param array<string, mixed> $ctx Render context variables.
     */
    function kovapoint_render_partial_pricebook_admin(array $ctx) {
        $flash        = $ctx['flash'] ?? null;
        $has_packages = ! empty($ctx['has_packages']);
        $cur_tab      = (string) ($ctx['cur_tab'] ?? 'pricebook');
        $tiers        = is_array($ctx['tiers'] ?? null) ? $ctx['tiers'] : array();

        if ('packages' === $cur_tab) {
            ?>
            <div class="wrap" style="max-width: 1240px;">
                <h1 style="display:flex;align-items:center;gap:10px;margin:0 0 12px;font-size:24px;font-weight:800;color:#0f172a;">
                    <span class="dashicons dashicons-tag" style="font-size:28px;width:28px;height:28px;color:#0f7640;"></span>
                    <?php echo esc_html__('Pricebook & Customer Packages', 'kovapoint-vtu'); ?>
                </h1>
                <h2 class="nav-tab-wrapper" style="margin-bottom:20px;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pricebook')); ?>" class="nav-tab"><?php echo esc_html__('Service Pricebook & Bulk Markup', 'kovapoint-vtu'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pricebook&tab=packages')); ?>" class="nav-tab nav-tab-active"><?php echo esc_html__('Customer Packages (Pro/Enterprise)', 'kovapoint-vtu'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-settings&tab=pricing')); ?>" class="nav-tab"><?php echo esc_html__('Global Markup Defaults', 'kovapoint-vtu'); ?></a>
                </h2>
                <?php Kovapoint_Pro_Growth::render_packages_page(true); ?>
            </div>
            <?php
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin package filter parameter.
        $selected_pkg = isset($_GET['package']) ? sanitize_key(wp_unslash($_GET['package'])) : 'standard';
        if ('standard' !== $selected_pkg && ! isset($tiers[$selected_pkg])) {
            $selected_pkg = 'standard';
        }
        $selected_pkg_cfg = ('standard' !== $selected_pkg && isset($tiers[$selected_pkg])) ? $tiers[$selected_pkg] : null;

        $items              = Kovapoint_Pricebook::get_all_master_items($selected_pkg);
        $drift_alerts       = get_option('kovapoint_price_drift_alerts', array());
        $antiloss_buffer    = floatval(get_option('kovapoint_antiloss_buffer', 5.0));
        $auto_preserve      = (bool) get_option('kovapoint_auto_preserve_margin', 1);
        $global_type        = get_option('kovapoint_markup_type', 'fixed');
        $global_val         = floatval(get_option('kovapoint_markup_value', 30));
        $available_services = Kovapoint_Pricebook::get_service_types();

        // Group metadata for filtering options
        $companies_by_service = array();
        $categories_by_service = array();
        $service_counts = array('all' => count($items));

        foreach ($items as $item) {
            $st = $item['service_type'];
            $comp = $item['company'];
            $comp_lbl = $item['company_label'];
            $cat = $item['category'];
            $cat_lbl = $item['category_label'];

            if (! isset($service_counts[$st])) {
                $service_counts[$st] = 0;
            }
            $service_counts[$st]++;

            if (! isset($companies_by_service[$st])) {
                $companies_by_service[$st] = array();
            }
            if (! isset($companies_by_service[$st][$comp])) {
                $companies_by_service[$st][$comp] = $comp_lbl;
            }

            if (! isset($categories_by_service[$st])) {
                $categories_by_service[$st] = array();
            }
            if (! isset($categories_by_service[$st][$cat])) {
                $categories_by_service[$st][$cat] = $cat_lbl;
            }
        }
        ?>
        <div class="wrap" style="max-width: 1240px;">
            <!-- Header Section -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 14px;">
                <div>
                    <h1 style="display: flex; align-items: center; gap: 10px; margin: 0; font-size: 24px; font-weight: 800; color: #0f172a;">
                        <span class="dashicons dashicons-tag" style="font-size: 28px; width: 28px; height: 28px; color: #0f7640;"></span>
                        <?php echo esc_html__('Reseller Pricebook & Anti-Loss Engine', 'kovapoint-vtu'); ?>
                    </h1>
                    <p style="margin: 4px 0 0; color: #64748b; font-size: 13px;">
                        <?php echo esc_html__('Manage granular retail prices across all service types and companies (Data SME/Corp, Cable TV, Electricity, Exam PINs) with guaranteed zero-loss safeguards.', 'kovapoint-vtu'); ?>
                    </p>
                </div>
                <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                    <button type="button" id="kp-btn-whatsapp-copy" class="button button-secondary" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                        <span class="dashicons dashicons-share-alt" style="color: #25D366; font-size: 16px;"></span>
                        <?php echo esc_html__('Copy WhatsApp Price List', 'kovapoint-vtu'); ?>
                    </button>
                    <form method="post" action="" style="display: inline;">
                        <?php wp_nonce_field('kovapoint_pricebook_verify'); ?>
                        <button type="submit" name="kovapoint_sync_wholesale_prices" value="1" class="button button-primary" style="background: #0f7640; border-color: #0f7640; display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                            <span class="dashicons dashicons-update" style="font-size: 16px; line-height: 20px;"></span>
                            <?php echo esc_html__('Sync Wholesale Rates', 'kovapoint-vtu'); ?>
                        </button>
                    </form>
                </div>
            </div>

            <?php if ($flash) : ?>
                <div class="notice notice-<?php echo esc_attr($flash['type']); ?> is-dismissible" style="padding: 12px 16px;">
                    <p style="margin: 0; font-weight: 500;"><?php echo esc_html($flash['message']); ?></p>
                </div>
            <?php endif; ?>

            <!-- Anti-Loss Engine & Wholesale Drift Status -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 18px; margin-bottom: 24px;">
                <!-- Anti-Loss Shield Box -->
                <div style="background: #ffffff; border: 1px solid #ccd0d4; border-radius: 12px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); border-left: 5px solid #10b981;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <h3 style="margin: 0; font-size: 15px; color: #0f172a; display: flex; align-items: center; gap: 6px;">
                            <span class="dashicons dashicons-shield" style="color: #10b981; font-size: 20px;"></span>
                            <?php echo esc_html__('Anti-Loss Protection System', 'kovapoint-vtu'); ?>
                        </h3>
                        <span style="background: #dcfce7; color: #166534; font-weight: 700; padding: 3px 10px; border-radius: 12px; font-size: 11px;">
                            <?php echo esc_html__('ACTIVE & SAFE', 'kovapoint-vtu'); ?>
                        </span>
                    </div>
                    <p style="margin: 0 0 12px; color: #64748b; font-size: 12px; line-height: 1.5;">
                        <?php echo esc_html__('Guarantees your terminal never vends any service below KovaPoint wholesale cost. Automatically locks prices with a configurable profit safety buffer.', 'kovapoint-vtu'); ?>
                    </p>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 14px; font-size: 12px; color: #334155;">
                        <strong><?php echo esc_html__('Floor Buffer:', 'kovapoint-vtu'); ?></strong>
                        <span style="color: #0f7640; font-weight: 700;">+₦<?php echo esc_html(number_format($antiloss_buffer, 2)); ?></span>
                        <span style="color: #94a3b8; margin: 0 6px;">&bull;</span>
                        <strong><?php echo esc_html__('Default Global Markup:', 'kovapoint-vtu'); ?></strong>
                        <span style="color: #0284c7; font-weight: 700;"><?php echo 'percent' === $global_type ? esc_html($global_val) . '%' : '+₦' . esc_html(number_format($global_val, 2)); ?></span>
                    </div>
                </div>

                <!-- Wholesale Price Drift Status Box -->
                <div style="background: #ffffff; border: 1px solid #ccd0d4; border-radius: 12px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); border-left: 5px solid <?php echo ! empty($drift_alerts) ? '#f59e0b' : '#3b82f6'; ?>;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <h3 style="margin: 0; font-size: 15px; color: #0f172a; display: flex; align-items: center; gap: 6px;">
                            <span class="dashicons dashicons-chart-line" style="color: <?php echo ! empty($drift_alerts) ? '#f59e0b' : '#3b82f6'; ?>; font-size: 20px;"></span>
                            <?php echo esc_html__('Upstream Price Drift Monitor', 'kovapoint-vtu'); ?>
                        </h3>
                        <span style="background: <?php echo ! empty($drift_alerts) ? '#fef3c7' : '#eff6ff'; ?>; color: <?php echo ! empty($drift_alerts) ? '#92400e' : '#1d4ed8'; ?>; font-weight: 700; padding: 3px 10px; border-radius: 12px; font-size: 11px;">
                            <?php
                            /* translators: %d: count/number (%d DRIFTS DETECTED) */
                            echo ! empty($drift_alerts) ? sprintf(esc_html__('%d DRIFTS DETECTED', 'kovapoint-vtu'), count($drift_alerts)) : esc_html__('PRICES STABLE', 'kovapoint-vtu'); ?>
                        </span>
                    </div>
                    <p style="margin: 0 0 12px; color: #64748b; font-size: 12px; line-height: 1.5;">
                        <?php echo esc_html__('Monitors KovaPoint wholesale price changes. If telecom carriers increase bundle costs, you receive immediate dashboard notifications.', 'kovapoint-vtu'); ?>
                    </p>
                    <div style="font-size: 12px; color: #334155;">
                        <?php if (! empty($drift_alerts)) : ?>
                            <span style="color: #b45309; font-weight: 700;">
                                <?php
                                /* translators: %d: count/number (Action Recommended: %d bundle(s) had price increases on upstre...) */
                                printf(esc_html__('Action Recommended: %d bundle(s) had price increases on upstream carrier servers.', 'kovapoint-vtu'), count($drift_alerts)); ?>
                            </span>
                        <?php else : ?>
                            <span style="color: #10b981; font-weight: 700;">
                                &#10003; <?php echo esc_html__('All wholesale costs match baseline records. Profit margins are intact.', 'kovapoint-vtu'); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ONE-CLICK QUICK SCOPE PILLS -->
            <div style="margin-bottom: 20px;">
                <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: #64748b; letter-spacing: 0.5px; margin-bottom: 8px;">
                    <?php echo esc_html__('⚡ Quick Scopes (Instant Jump):', 'kovapoint-vtu'); ?>
                </div>
                <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                    <button type="button" class="kp-quick-pill button active" data-service="all" data-company="all" data-cat="all">
                        <?php echo esc_html__('All Services', 'kovapoint-vtu'); ?> (<?php echo count($items); ?>)
                    </button>
                    <button type="button" class="kp-quick-pill button" data-service="data" data-company="mtn" data-cat="sme">
                        DATA-SME-MTN
                    </button>
                    <button type="button" class="kp-quick-pill button" data-service="data" data-company="mtn" data-cat="corporate">
                        DATA-CORP-MTN
                    </button>
                    <button type="button" class="kp-quick-pill button" data-service="data" data-company="airtel" data-cat="sme">
                        DATA-SME-AIRTEL
                    </button>
                    <button type="button" class="kp-quick-pill button" data-service="data" data-company="glo" data-cat="all">
                        DATA-GLO
                    </button>
                    <button type="button" class="kp-quick-pill button" data-service="data" data-company="9mobile" data-cat="all">
                        DATA-9MOBILE
                    </button>
                    <button type="button" class="kp-quick-pill button" data-service="airtime" data-company="all" data-cat="all">
                        AIRTIME-ALL
                    </button>
                    <button type="button" class="kp-quick-pill button" data-service="cable_tv" data-company="dstv" data-cat="all">
                        CABLE-DSTV
                    </button>
                    <button type="button" class="kp-quick-pill button" data-service="cable_tv" data-company="gotv" data-cat="all">
                        CABLE-GOTV
                    </button>
                    <button type="button" class="kp-quick-pill button" data-service="cable_tv" data-company="startimes" data-cat="all">
                        CABLE-STARTIMES
                    </button>
                    <button type="button" class="kp-quick-pill button" data-service="electricity" data-company="ikedc" data-cat="all">
                        ELECTRICITY-IKEDC
                    </button>
                    <button type="button" class="kp-quick-pill button" data-service="electricity" data-company="ekedc" data-cat="all">
                        ELECTRICITY-EKEDC
                    </button>
                    <button type="button" class="kp-quick-pill button" data-service="exam_pins" data-company="all" data-cat="all">
                        EXAM PINS (WAEC/NECO/JAMB)
                    </button>
                </div>
            </div>

            <!-- Top Tabs & Package Target Switcher -->
            <?php if ($has_packages) : ?>
                <h2 class="nav-tab-wrapper" style="margin-bottom:16px;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pricebook')); ?>" class="nav-tab nav-tab-active"><?php echo esc_html__('Service Pricebook & Bulk Markup', 'kovapoint-vtu'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pricebook&tab=packages')); ?>" class="nav-tab"><?php echo esc_html__('Customer Packages (Pro/Enterprise)', 'kovapoint-vtu'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-settings&tab=pricing')); ?>" class="nav-tab"><?php echo esc_html__('Global Markup Defaults', 'kovapoint-vtu'); ?></a>
                </h2>

                <div style="background:#ffffff;border:1px solid #ccd0d4;border-left:5px solid #0f7640;border-radius:10px;padding:14px 18px;margin-bottom:18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                        <strong style="font-size:13px;color:#0f172a;margin-right:4px;"><?php echo esc_html__('Editing Prices For Package:', 'kovapoint-vtu'); ?></strong>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pricebook')); ?>"
                           class="button <?php echo 'standard' === $selected_pkg ? 'button-primary' : 'button-secondary'; ?>"
                           style="<?php echo 'standard' === $selected_pkg ? 'background:#0f7640;border-color:#0f7640;' : ''; ?>">
                            <?php echo esc_html__('Standard Customers', 'kovapoint-vtu'); ?>
                        </a>
                        <?php foreach ($tiers as $tslug => $tinfo) : ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pricebook&package=' . rawurlencode($tslug))); ?>"
                               class="button <?php echo $tslug === $selected_pkg ? 'button-primary' : 'button-secondary'; ?>"
                               style="<?php echo $tslug === $selected_pkg ? 'background:#0f7640;border-color:#0f7640;' : ''; ?>">
                                <?php echo esc_html($tinfo['name']); ?>
                                <?php if (empty($tinfo['active'])) : ?> (Paused)<?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-pricebook&tab=packages')); ?>" style="font-size:12px;font-weight:700;color:#0f7640;text-decoration:none;">
                        + <?php echo esc_html__('Create / Manage Packages', 'kovapoint-vtu'); ?>
                    </a>
                </div>
            <?php endif; ?>

            <!-- Bulk Pricing Rule Application Bar -->
            <div style="background: #ffffff; border: 1px solid #ccd0d4; border-radius: 12px; padding: 18px 24px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <form method="post" action="" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
                    <?php wp_nonce_field('kovapoint_pricebook_verify'); ?>
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <strong style="color: #0f172a; font-size: 13px; display: flex; align-items: center; gap: 5px;">
                            <span class="dashicons dashicons-admin-settings" style="color: #64748b;"></span>
                            <?php echo esc_html__('Bulk Margin Tool:', 'kovapoint-vtu'); ?>
                        </strong>

                        <?php if ($has_packages) : ?>
                            <span><?php echo esc_html__('Target:', 'kovapoint-vtu'); ?></span>
                            <select name="bulk_package" style="min-width: 155px; height: 32px; border-radius: 6px;">
                                <option value="standard" <?php selected($selected_pkg, 'standard'); ?>><?php echo esc_html__('Standard Customers', 'kovapoint-vtu'); ?></option>
                                <?php foreach ($tiers as $tslug => $tinfo) : ?>
                                    <option value="<?php echo esc_attr($tslug); ?>" <?php selected($selected_pkg, $tslug); ?>>
                                        <?php echo esc_html($tinfo['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                                <?php if (! empty($tiers)) : ?>
                                    <option value="all_packages"><?php echo esc_html__('All Custom Packages', 'kovapoint-vtu'); ?></option>
                                <?php endif; ?>
                            </select>
                        <?php else : ?>
                            <input type="hidden" name="bulk_package" value="standard" />
                        <?php endif; ?>

                        <span><?php echo esc_html__('Scope:', 'kovapoint-vtu'); ?></span>
                        <select name="bulk_scope" id="kp-bulk-scope-select" style="min-width: 170px; height: 32px; border-radius: 6px;">
                            <option value="all"><?php echo esc_html__('All Items in Catalog', 'kovapoint-vtu'); ?></option>
                            <optgroup label="Mobile Data">
                                <option value="data_all"><?php echo esc_html__('All Mobile Data', 'kovapoint-vtu'); ?></option>
                                <option value="data_mtn_sme">MTN Data (SME Only)</option>
                                <option value="data_mtn_corp">MTN Data (Corporate Only)</option>
                                <option value="data_airtel_sme">Airtel Data (SME Only)</option>
                                <option value="data_airtel_corp">Airtel Data (Corporate Only)</option>
                                <option value="data_glo">Glo Data (All)</option>
                                <option value="data_9mobile">9mobile Data (All)</option>
                            </optgroup>
                            <optgroup label="Airtime VTU">
                                <option value="airtime_all"><?php echo esc_html__('All Airtime VTU', 'kovapoint-vtu'); ?></option>
                            </optgroup>
                            <optgroup label="Cable TV">
                                <option value="cable_all"><?php echo esc_html__('All Cable TV Bouquets', 'kovapoint-vtu'); ?></option>
                                <option value="cable_dstv">DStv Bouquets Only</option>
                                <option value="cable_gotv">GOtv Bouquets Only</option>
                                <option value="cable_startimes">StarTimes Bouquets Only</option>
                            </optgroup>
                            <optgroup label="Utilities &amp; Exams">
                                <option value="electricity_all"><?php echo esc_html__('All Electricity DISCOs', 'kovapoint-vtu'); ?></option>
                                <option value="exam_all"><?php echo esc_html__('All Exam PINs (WAEC/NECO/JAMB)', 'kovapoint-vtu'); ?></option>
                            </optgroup>
                        </select>

                        <span><?php echo esc_html__('Strategy:', 'kovapoint-vtu'); ?></span>
                        <select name="bulk_type" style="min-width: 145px; height: 32px; border-radius: 6px;">
                            <option value="fixed"><?php echo esc_html__('Fixed ₦ Margin', 'kovapoint-vtu'); ?></option>
                            <option value="percent"><?php echo esc_html__('Percent (%) Margin', 'kovapoint-vtu'); ?></option>
                            <?php if ($has_packages) : ?>
                                <option value="discount_percent"><?php echo esc_html__('% Off Std Retail (Packages)', 'kovapoint-vtu'); ?></option>
                            <?php endif; ?>
                        </select>

                        <input type="number" step="any" name="bulk_value" value="30" class="small-text" style="width: 80px; height: 32px; border-radius: 6px;" required />
                    </div>
                    <div>
                        <button type="submit" name="kovapoint_bulk_apply_markup" value="1" class="button button-secondary" style="font-weight: 600; height: 32px; line-height: 30px;">
                            <?php echo esc_html__('Apply Margin in Bulk', 'kovapoint-vtu'); ?>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Granular Pricebook Table Form with HIERARCHICAL SCOPING -->
            <?php
            $pb_config = wp_json_encode(array(
                'globalType'     => $global_type,
                'globalVal'      => floatval($global_val),
                'antiLossBuffer' => floatval($antiloss_buffer),
                'selectedPkg'    => $selected_pkg,
                'pkgDefType'     => $selected_pkg_cfg ? ($selected_pkg_cfg['markup_type'] ?? 'discount_percent') : 'global',
                'pkgDefVal'      => floatval($selected_pkg_cfg ? ($selected_pkg_cfg['markup_value'] ?? ($selected_pkg_cfg['discount_percent'] ?? 0)) : 0),
            ));
            ?>
            <form id="kp-pricebook-form" method="post" action="" data-pb-config="<?php echo esc_attr($pb_config); ?>">
                <?php wp_nonce_field('kovapoint_pricebook_verify'); ?>
                <input type="hidden" name="target_package" value="<?php echo esc_attr($selected_pkg); ?>" />
                <input type="hidden" name="price_rules_json" id="kp-price-rules-json" value="" />

                <div style="background: #ffffff; border: 1px solid #ccd0d4; border-radius: 12px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">

                    <!-- Top Filter Bar: Service Type Tabs -->
                    <div style="padding: 12px 18px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                        <div style="display: flex; gap: 6px; flex-wrap: wrap;" id="kp-service-type-tabs">
                            <?php foreach ($available_services as $st_key => $st_info) : ?>
                                <button type="button" class="button kp-service-tab <?php echo 'all' === $st_key ? 'active' : ''; ?>" data-service="<?php echo esc_attr($st_key); ?>">
                                    <span class="dashicons <?php echo esc_attr($st_info['icon'] ?? 'dashicons-admin-generic'); ?>" style="font-size: 15px; width: 16px; height: 16px; vertical-align: middle;"></span>
                                    <strong><?php echo esc_html($st_info['label']); ?></strong> (<?php echo absint($service_counts[$st_key] ?? 0); ?>)
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Secondary Filter Bar: Company Dropdown, Category Dropdown & Search -->
                    <div style="padding: 12px 18px; background: #ffffff; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <!-- Company Selector -->
                            <div style="display: flex; align-items: center; gap: 4px;">
                                <label style="font-size: 12px; font-weight: 600; color: #475569;"><?php echo esc_html__('Company / Provider:', 'kovapoint-vtu'); ?></label>
                                <select id="kp-filter-company" style="font-size: 12px; height: 30px; border-radius: 6px;">
                                    <option value="all"><?php echo esc_html__('All Companies', 'kovapoint-vtu'); ?></option>
                                    <optgroup label="Telecom Networks" id="kp-optgroup-telecom">
                                        <option value="mtn">MTN</option>
                                        <option value="airtel">Airtel</option>
                                        <option value="glo">Glo</option>
                                        <option value="9mobile">9mobile</option>
                                    </optgroup>
                                    <optgroup label="Cable TV Providers" id="kp-optgroup-cable">
                                        <option value="dstv">DStv</option>
                                        <option value="gotv">GOtv</option>
                                        <option value="startimes">StarTimes</option>
                                    </optgroup>
                                    <optgroup label="Electricity DISCOs" id="kp-optgroup-electric">
                                        <option value="ikedc">IKEDC (Ikeja Electric)</option>
                                        <option value="ekedc">EKEDC (Eko Electric)</option>
                                        <option value="aedc">AEDC (Abuja Electric)</option>
                                        <option value="ibedc">IBEDC (Ibadan Electric)</option>
                                        <option value="phed">PHED (Port Harcourt)</option>
                                        <option value="eedc">EEDC (Enugu Electric)</option>
                                    </optgroup>
                                    <optgroup label="Examination Bodies" id="kp-optgroup-exams">
                                        <option value="waec">WAEC</option>
                                        <option value="neco">NECO</option>
                                        <option value="jamb">JAMB</option>
                                        <option value="nabteb">NABTEB</option>
                                    </optgroup>
                                </select>
                            </div>

                            <!-- Category / Plan Type Selector -->
                            <div style="display: flex; align-items: center; gap: 4px;">
                                <label style="font-size: 12px; font-weight: 600; color: #475569;"><?php echo esc_html__('Plan Type / Category:', 'kovapoint-vtu'); ?></label>
                                <select id="kp-filter-category" style="font-size: 12px; height: 30px; border-radius: 6px;">
                                    <option value="all"><?php echo esc_html__('All Categories', 'kovapoint-vtu'); ?></option>
                                    <option value="sme">SME Data</option>
                                    <option value="corporate">Corporate Gifting</option>
                                    <option value="direct">Direct / Retail</option>
                                    <option value="prepaid">Prepaid Meter</option>
                                    <option value="postpaid">Postpaid Bill</option>
                                    <option value="monthly">Monthly Bouquet</option>
                                </select>
                            </div>
                        </div>

                        <!-- Live Search Input -->
                        <div>
                            <input type="text" id="kp-pricebook-search" placeholder="<?php echo esc_attr__('Search by name or code...', 'kovapoint-vtu'); ?>" style="padding: 4px 10px; border-radius: 6px; border: 1px solid #cbd5e1; width: 220px; font-size: 12px; height: 30px;" />
                        </div>
                    </div>

                    <!-- Scope Status Badge -->
                    <div style="padding: 8px 18px; background: #f1f5f9; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; font-size: 12px; color: #475569;">
                        <div>
                            <span><?php echo esc_html__('Active Scope:', 'kovapoint-vtu'); ?></span>
                            <strong id="kp-scope-breadcrumb" style="color: #0f172a; margin-left: 4px;">All Services › All Companies › All Categories</strong>
                        </div>
                        <div>
                            <span id="kp-scope-count-badge" style="background: #e2e8f0; color: #0f172a; font-weight: 700; padding: 2px 8px; border-radius: 10px; font-size: 11px;">
                                Showing <?php echo count($items); ?> of <?php echo count($items); ?> items
                            </span>
                            <button type="button" id="kp-reset-filters-btn" class="button-link" style="margin-left: 10px; font-size: 12px; color: #0284c7; text-decoration: none;">
                                <?php echo esc_html__('Reset Filters', 'kovapoint-vtu'); ?>
                            </button>
                        </div>
                    </div>

                    <!-- Main Pricebook Table -->
                    <table class="wp-list-table widefat striped table-view-list" style="border: none;">
                        <thead>
                            <tr style="background: #f1f5f9;">
                                <th style="font-weight: 700; width: 50px; text-align: center;"><?php echo esc_html__('Status', 'kovapoint-vtu'); ?></th>
                                <th style="font-weight: 700; width: 30%;"><?php echo esc_html__('Service / Plan Variation', 'kovapoint-vtu'); ?></th>
                                <th style="font-weight: 700; text-align: right; width: 14%;"><?php echo esc_html__('Wholesale Cost', 'kovapoint-vtu'); ?></th>
                                <th style="font-weight: 700; width: 24%;"><?php echo esc_html__('Pricing Strategy & Margin', 'kovapoint-vtu'); ?></th>
                                <th style="font-weight: 700; text-align: right; width: 15%;"><?php echo esc_html__('Customer Retail', 'kovapoint-vtu'); ?></th>
                                <th style="font-weight: 700; text-align: right; width: 17%;"><?php echo esc_html__('Net Profit', 'kovapoint-vtu'); ?></th>
                            </tr>
                        </thead>
                        <tbody id="kp-pricebook-body">
                            <?php foreach ($items as $item) : ?>
                                <tr class="kp-plan-row"
                                    data-key="<?php echo esc_attr($item['key']); ?>"
                                    data-wholesale="<?php echo esc_attr($item['wholesale_cost']); ?>"
                                    data-std-retail="<?php echo esc_attr($item['std_retail_price'] ?? $item['retail_price']); ?>"
                                    data-service="<?php echo esc_attr($item['service_type']); ?>"
                                    data-company="<?php echo esc_attr($item['company']); ?>"
                                    data-category="<?php echo esc_attr($item['category']); ?>"
                                    data-scope="<?php echo esc_attr($item['scope_tag']); ?>"
                                    data-name="<?php echo esc_attr(strtolower($item['name'])); ?>">

                                    <!-- Active Toggle -->
                                    <td style="text-align: center; vertical-align: middle;">
                                        <input type="checkbox" name="price_rules[<?php echo esc_attr($item['key']); ?>][active]" value="1" <?php checked($item['is_active']); ?> title="<?php echo esc_attr__('Toggle active status', 'kovapoint-vtu'); ?>" />
                                    </td>

                                    <!-- Plan Name & Scoped Metadata Tags -->
                                    <td style="vertical-align: middle;">
                                        <div style="font-weight: 700; color: #0f172a; font-size: 13px;"><?php echo esc_html($item['name']); ?></div>
                                        <div style="display: flex; gap: 5px; margin-top: 4px; font-size: 11px; flex-wrap: wrap;">
                                            <span style="background: #0f172a; color: #ffffff; padding: 1px 6px; border-radius: 4px; font-weight: 700; font-size: 10px;">
                                                <?php echo esc_html($item['scope_tag']); ?>
                                            </span>
                                            <span style="background: #e2e8f0; color: #334155; padding: 1px 6px; border-radius: 4px; font-weight: 600;">
                                                <?php echo esc_html($item['company_label']); ?>
                                            </span>
                                            <span style="background: #f1f5f9; color: #475569; padding: 1px 6px; border-radius: 4px;">
                                                <?php echo esc_html($item['category_label']); ?>
                                            </span>
                                            <span style="color: #64748b; margin-left: 2px;">
                                                <?php echo esc_html($item['validity']); ?>
                                            </span>
                                        </div>
                                    </td>

                                    <!-- Wholesale Cost with Drift Indicators -->
                                    <td style="text-align: right; vertical-align: middle;">
                                        <strong style="color: #334155; font-size: 14px;">₦<?php echo esc_html(number_format($item['wholesale_cost'], 2)); ?></strong>
                                        <?php if ($item['has_drift']) : ?>
                                            <div style="color: #b45309; font-size: 11px; font-weight: 700; margin-top: 2px;">
                                                ↗ +₦<?php echo esc_html(number_format($item['drift_info']['diff'], 2)); ?> <?php echo esc_html__('rise', 'kovapoint-vtu'); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Pricing Strategy & Margin Inputs -->
                                    <td style="vertical-align: middle;">
                                        <div style="display: flex; gap: 6px; align-items: center;">
                                            <select name="price_rules[<?php echo esc_attr($item['key']); ?>][type]" class="kp-row-type" style="font-size: 12px; height: 30px; border-radius: 6px;">
                                                <?php if ('standard' !== $selected_pkg) : ?>
                                                    <option value="inherit" <?php selected($item['markup_type'], 'inherit'); ?>><?php echo esc_html__('Package Default', 'kovapoint-vtu'); ?></option>
                                                    <option value="discount_percent" <?php selected($item['markup_type'], 'discount_percent'); ?>><?php echo esc_html__('% Off Std Retail', 'kovapoint-vtu'); ?></option>
                                                <?php else : ?>
                                                    <option value="global" <?php selected($item['markup_type'], 'global'); ?>><?php echo esc_html__('Global Default', 'kovapoint-vtu'); ?></option>
                                                <?php endif; ?>
                                                <option value="fixed" <?php selected($item['markup_type'], 'fixed'); ?>><?php echo esc_html__('Manual Fixed (₦)', 'kovapoint-vtu'); ?></option>
                                                <option value="percent" <?php selected($item['markup_type'], 'percent'); ?>><?php echo esc_html__('Manual Margin (%)', 'kovapoint-vtu'); ?></option>
                                                <option value="manual" <?php selected($item['markup_type'], 'manual'); ?>><?php echo esc_html__('Manual Exact Price (₦)', 'kovapoint-vtu'); ?></option>
                                            </select>

                                            <input type="number" step="any" min="0" name="price_rules[<?php echo esc_attr($item['key']); ?>][value]" value="<?php echo esc_attr($item['markup_value']); ?>" class="small-text kp-row-val" style="width: 78px; height: 30px; font-size: 12px; border-radius: 6px; <?php echo in_array($item['markup_type'], array('global', 'inherit'), true) ? 'display: none;' : ''; ?>" />
                                        </div>
                                    </td>

                                    <!-- Final Customer Retail Price & Anti-Loss Protection Badge -->
                                    <td style="text-align: right; vertical-align: middle;">
                                        <div style="display: inline-flex; align-items: center; justify-content: flex-end; gap: 4px;">
                                            <span style="font-weight: 700; color: #475569; font-size: 13px;">₦</span>
                                            <input type="number" step="0.01" min="0" value="<?php echo esc_attr(number_format($item['retail_price'], 2, '.', '')); ?>" class="small-text kp-row-retail" style="width: 92px; height: 30px; font-size: 13px; font-weight: 700; color: #0f172a; text-align: right; border-radius: 6px; padding: 0 6px;" title="<?php echo esc_attr__('Type a custom retail price directly to override.', 'kovapoint-vtu'); ?>" />
                                        </div>
                                        <?php if ($item['is_antiloss_active']) : ?>
                                            <div style="margin-top: 3px;">
                                                <span style="background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 2px 6px; border-radius: 4px; font-size: 10px; font-weight: 700; display: inline-block;" title="<?php echo esc_attr__('Anti-Loss clamped this price so you never vend below wholesale cost.', 'kovapoint-vtu'); ?>">
                                                    🛡️ <?php echo esc_html__('Anti-Loss Shield', 'kovapoint-vtu'); ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Profit Margin -->
                                    <td style="text-align: right; vertical-align: middle;">
                                        <span class="kp-row-profit-val" style="color: #0f7640; font-weight: 700; font-size: 13px;">
                                            +₦<?php echo esc_html(number_format($item['profit'], 2)); ?>
                                        </span>
                                        <div class="kp-row-profit-pct" style="color: #64748b; font-size: 11px;">
                                            (<?php echo esc_html($item['profit_percent']); ?>%)
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <!-- Table Footer Save Controls -->
                    <div style="padding: 16px 20px; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                        <div style="display: flex; align-items: center; gap: 14px; font-size: 13px; color: #475569; flex-wrap: wrap;">
                            <label style="display: flex; align-items: center; gap: 6px; font-weight: 500;">
                                <input type="checkbox" name="kovapoint_auto_preserve_margin" value="1" <?php checked($auto_preserve); ?> />
                                <?php echo esc_html__('Auto-Preserve Profit Margins when wholesale rises', 'kovapoint-vtu'); ?>
                            </label>

                            <label style="display: flex; align-items: center; gap: 6px; font-weight: 500;">
                                <?php echo esc_html__('Anti-Loss Minimum Buffer:', 'kovapoint-vtu'); ?>
                                <span>₦</span>
                                <input type="number" step="1" name="kovapoint_antiloss_buffer" value="<?php echo esc_attr($antiloss_buffer); ?>" class="small-text" style="width: 65px; height: 28px; border-radius: 6px;" />
                            </label>
                        </div>
                        <div>
                            <input type="submit" name="kovapoint_save_pricebook" class="button button-primary" style="background: #0f7640; border-color: #0f7640; padding: 4px 24px; font-weight: 700; font-size: 14px; border-radius: 6px;" value="<?php echo esc_attr__('Save Custom Pricebook', 'kovapoint-vtu'); ?>">
                        </div>
                    </div>
                </div>
            </form>
        </div>
        <?php
    }
}
