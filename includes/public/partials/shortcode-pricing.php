<?php
if (! defined('WPINC')) {
    die;
}

if (! function_exists('kovapoint_render_partial_pricing')) {
    /**
     * Render the public pricing table markup.
     *
     * @param array<string, mixed> $ctx Render context variables.
     */
    function kovapoint_render_partial_pricing(array $ctx) {
        $uid_wrap     = (string) ($ctx['uid_wrap'] ?? 'kp-pt');
        $curr_sym     = (string) ($ctx['curr_sym'] ?? '₦');
        $has_packages = ! empty($ctx['has_packages']);
        $tiers        = is_array($ctx['tiers'] ?? null) ? $ctx['tiers'] : array();
        $selected_pkg = (string) ($ctx['selected_pkg'] ?? 'standard');
        $user_pkg     = (string) ($ctx['user_pkg'] ?? 'standard');
        $items        = is_array($ctx['items'] ?? null) ? $ctx['items'] : array();
        $service_tabs = is_array($ctx['service_tabs'] ?? null) ? $ctx['service_tabs'] : array();
?>
        <?php wp_enqueue_script('kovapoint-portal-ui'); ?>
        <div id="<?php echo esc_attr($uid_wrap); ?>" class="kp-public-pricing-table" data-curr-sym="<?php echo esc_attr($curr_sym); ?>" style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; margin: 20px 0; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; background: #ffffff;">
            <div style="padding: 16px 20px; background: #0f7640; color: #ffffff; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <div>
                    <h3 style="margin: 0; color: #ffffff; font-size: 16px; font-weight: 700;">
                        <?php echo esc_html__('Live Service Tariff & Pricebook Schedule', 'kovapoint-vtu'); ?>
                    </h3>
                    <span style="font-size: 12px; opacity: 0.9;"><?php echo esc_html__('Instant Automated Vending & Delivery', 'kovapoint-vtu'); ?></span>
                </div>
                <?php if ($has_packages && ! empty($tiers)) : ?>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                        <label for="<?php echo esc_attr($uid_wrap); ?>-pkg" style="font-size:12px;font-weight:700;color:#d1fae5;margin:0;"><?php echo esc_html__('Package:', 'kovapoint-vtu'); ?></label>
                        <select id="<?php echo esc_attr($uid_wrap); ?>-pkg" class="kp-pt-pkg-select" style="padding:6px 10px;border-radius:8px;border:1px solid #a7f3d0;background:#ffffff;color:#0f172a;font-size:12px;font-weight:700;">
                            <option value="standard" <?php selected($selected_pkg, 'standard'); ?>>
                                <?php echo esc_html__('Standard Customer', 'kovapoint-vtu'); ?><?php echo 'standard' === $user_pkg && is_user_logged_in() ? ' (' . esc_html__('Your Plan', 'kovapoint-vtu') . ')' : ''; ?>
                            </option>
                            <?php foreach ($tiers as $tslug => $tinfo) : ?>
                                <option value="<?php echo esc_attr($tslug); ?>" <?php selected($selected_pkg, $tslug); ?>>
                                    <?php echo esc_html($tinfo['name'] ?? $tslug); ?><?php echo $tslug === $user_pkg && is_user_logged_in() ? ' (' . esc_html__('Your Plan', 'kovapoint-vtu') . ')' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (! empty($items)) : ?>
                <div style="padding:12px 16px;background:#f8fafc;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                    <?php if (count($service_tabs) > 1) : ?>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;" class="kp-pt-tabs">
                            <button type="button" class="kp-pt-tab active" data-type="all" style="padding:5px 11px;border-radius:999px;border:1px solid #0f7640;background:#0f7640;color:#ffffff;font-size:11.5px;font-weight:700;cursor:pointer;">
                                <?php echo esc_html__('All', 'kovapoint-vtu'); ?>
                            </button>
                            <?php foreach ($service_tabs as $stype => $slabel) : ?>
                                <button type="button" class="kp-pt-tab" data-type="<?php echo esc_attr($stype); ?>" style="padding:5px 11px;border-radius:999px;border:1px solid #cbd5e1;background:#ffffff;color:#334155;font-size:11.5px;font-weight:600;cursor:pointer;">
                                    <?php echo esc_html($slabel); ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <input type="search" class="kp-pt-search" placeholder="<?php echo esc_attr__('Search plan or network...', 'kovapoint-vtu'); ?>" style="padding:6px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:12.5px;min-width:210px;background:#ffffff;color:#0f172a;" />
                </div>
            <?php endif; ?>

            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;">
                    <thead>
                        <tr style="background: #f8fafc; border-bottom: 2px solid #e2e8f0; color: #475569;">
                            <th style="padding: 12px 16px;"><?php echo esc_html__('Scope / Category', 'kovapoint-vtu'); ?></th>
                            <th style="padding: 12px 16px;"><?php echo esc_html__('Service / Package', 'kovapoint-vtu'); ?></th>
                            <th style="padding: 12px 16px;"><?php echo esc_html__('Validity / Type', 'kovapoint-vtu'); ?></th>
                            <th style="padding: 12px 16px; text-align: right;"><?php echo esc_html__('Price', 'kovapoint-vtu'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)) : ?>
                            <tr>
                                <td colspan="4" style="padding: 24px; text-align: center; color: #64748b;">
                                    <?php echo esc_html__('No services match the selected criteria.', 'kovapoint-vtu'); ?>
                                </td>
                            </tr>
                        <?php else : ?>
                            <?php foreach ($items as $item) :
                                $cur_price = (float) ($item['_pkg_prices'][$selected_pkg] ?? $item['retail_price']);
                                $std_price = (float) ($item['_pkg_prices']['standard'] ?? $cur_price);
                                $search_hay = strtolower(trim($item['scope_tag'] . ' ' . $item['name'] . ' ' . $item['validity'] . ' ' . $item['company_label']));
                                ?>
                                <tr class="kp-pt-row"
                                    data-type="<?php echo esc_attr((string) $item['service_type']); ?>"
                                    data-search="<?php echo esc_attr($search_hay); ?>"
                                    data-prices="<?php echo esc_attr(wp_json_encode($item['_pkg_prices'])); ?>"
                                    style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 10px 16px;">
                                        <span style="background: #0f172a; color: #ffffff; padding: 2px 6px; border-radius: 4px; font-size: 10px; font-weight: 700;">
                                            <?php echo esc_html($item['scope_tag']); ?>
                                        </span>
                                    </td>
                                    <td style="padding: 10px 16px; font-weight: 600; color: #1e293b;">
                                        <?php echo esc_html($item['name']); ?>
                                    </td>
                                    <td style="padding: 10px 16px; color: #64748b;">
                                        <?php echo esc_html($item['validity']); ?>
                                    </td>
                                    <td style="padding: 10px 16px; text-align: right; font-weight: 700; color: #0f7640; font-size: 14px;">
                                        <span class="kp-pt-price"><?php echo esc_html($curr_sym . number_format($cur_price, 2)); ?></span>
                                        <span class="kp-pt-std" style="display:<?php echo ($cur_price < $std_price - 0.01) ? 'inline' : 'none'; ?>;font-size:11px;color:#94a3b8;text-decoration:line-through;margin-left:5px;font-weight:500;">
                                            <?php echo esc_html($curr_sym . number_format($std_price, 2)); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="kp-pt-empty" style="display:none;">
                                <td colspan="4" style="padding: 24px; text-align: center; color: #64748b;">
                                    <?php echo esc_html__('No matching plans found.', 'kovapoint-vtu'); ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }
}
