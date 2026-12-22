<?php
if (! defined('WPINC')) {
    die;
}
/**
 * KovaPoint Admin Dashboard, Add-ons & Wallets Screens
 * @package Kovapoint_VTU
 */

/**
 * Admin Dashboard View with Feature Comparison Matrix
 */
function kovapoint_vtu_admin_dashboard() {
    $pages_created_notice = false;
    $cron_ran_notice      = null;
    if (isset($_POST['kovapoint_create_pages']) && current_user_can('manage_options') && check_admin_referer('kovapoint_create_pages_nonce')) {
        Kovapoint_Activator::ensure_portal_pages();
        $pages_created_notice = true;
    }
    if (isset($_POST['kovapoint_run_cron_now']) && current_user_can('manage_options') && check_admin_referer('kovapoint_run_cron_nonce')) {
        $rec_res  = class_exists('Kovapoint_Cron') ? Kovapoint_Cron::run_reconciliation() : array();
        $flt_res  = class_exists('Kovapoint_Cron') ? Kovapoint_Cron::run_float_monitor() : array();
        $cron_ran_notice = sprintf(
            /* translators: 1: checked count, 2: completed count, 3: refunded count */
            __('Cron sweep executed cleanly: checked %1$d pending order(s), completed %2$d, refunded %3$d.', 'kovapoint-vtu'),
            intval($rec_res['checked'] ?? 0),
            intval($rec_res['completed'] ?? 0),
            intval($rec_res['refunded'] ?? 0)
        );
        unset($flt_res);
    }

    $conn = get_transient('kovapoint_connection_status');
    $is_connected = ! empty($conn['connected']);
    $user_info = $is_connected ? $conn['user'] : null;
    $wallet_info = $is_connected ? $conn['wallet'] : null;
    $active_tab = sanitize_key($_GET['tab'] ?? 'analytics');
    ?>
    <div class="wrap" style="max-width: 1240px;">
        <h1 style="display: flex; align-items: center; gap: 12px; margin-bottom: 14px;">
            <img src="<?php echo esc_url(plugins_url('assets/images/icon-green.png', KOVAPOINT_VTU_FILE)); ?>" style="width: 32px; height: 32px; object-fit: contain; flex-shrink: 0;" alt="KovaPoint">
            <?php echo esc_html__('KovaPoint VTU & Digital Services Hub', 'kovapoint-vtu'); ?>
        </h1>

        <h2 class="nav-tab-wrapper" style="margin-bottom: 20px;">
            <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-vtu')); ?>" class="nav-tab <?php echo 'system' !== $active_tab ? 'nav-tab-active' : ''; ?>">
                &#128202; <?php echo esc_html__('Business Analytics', 'kovapoint-vtu'); ?>
            </a>
            <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-vtu&tab=system')); ?>" class="nav-tab <?php echo 'system' === $active_tab ? 'nav-tab-active' : ''; ?>">
                &#9881; <?php echo esc_html__('System & Capabilities', 'kovapoint-vtu'); ?>
            </a>
        </h2>

        <?php if ($pages_created_notice) : ?>
            <div class="notice notice-success is-dismissible"><p><?php echo esc_html__('Default KovaPoint portal pages checked and provisioned.', 'kovapoint-vtu'); ?></p></div>
        <?php endif; ?>
        <?php if (! empty($cron_ran_notice)) : ?>
            <div class="notice notice-success is-dismissible"><p><?php echo esc_html($cron_ran_notice); ?></p></div>
        <?php endif; ?>

        <?php if ('yes' !== get_option('kovapoint_onboarding_completed', 'no')) : ?>
            <div style="background: #eff6ff; border: 1px solid #bfdbfe; padding: 16px 20px; border-radius: 10px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                <div>
                    <strong style="color: #1e3a8a; font-size: 14px;"><?php echo esc_html__('Complete Your Setup Wizard', 'kovapoint-vtu'); ?></strong>
                    <p style="margin: 2px 0 0; font-size: 13px; color: #3b82f6;">
                        <?php echo esc_html__('Set your white-label Business Name, verify Elementor Free templates, select pages to install, and choose optional WooCommerce checkout.', 'kovapoint-vtu'); ?>
                    </p>
                </div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-setup')); ?>" class="button button-primary">
                    <?php echo esc_html__('Launch Setup Wizard', 'kovapoint-vtu'); ?> &rarr;
                </a>
            </div>
        <?php endif; ?>

        <?php
        if ('system' !== $active_tab) {
            Kovapoint_Analytics_Admin::render_page(true);
            echo '</div>';
            return;
        }
        ?>

        <!-- Connection Banner -->
        <div style="background: #ffffff; border: 1px solid #ccd0d4; padding: 20px 24px; border-radius: 10px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
            <div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span style="display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: <?php echo $is_connected ? '#10b981' : '#f59e0b'; ?>;"></span>
                    <h3 style="margin: 0; font-size: 16px; color: #0f172a;">
                        <?php echo $is_connected ? esc_html__('Backend Status: Handshake Authenticated', 'kovapoint-vtu') : esc_html__('Backend Status: Awaiting API Key Handshake', 'kovapoint-vtu'); ?>
                    </h3>
                </div>
                <p style="margin: 4px 0 0; color: #64748b; font-size: 13px;">
                    <?php if ($is_connected && ! empty($user_info['name'])) : ?>
                        <?php echo esc_html__('Connected as: ', 'kovapoint-vtu'); ?><strong><?php echo esc_html($user_info['name']); ?></strong> (<?php echo esc_html($user_info['email']); ?>)
                        <?php if (isset($wallet_info['wallet_balance'])) : ?>
                            &bull; <?php echo esc_html__('Float Balance: ', 'kovapoint-vtu'); ?><strong style="color: #0f7640;">₦<?php echo esc_html(number_format((float) $wallet_info['wallet_balance'], 2)); ?></strong>
                        <?php endif; ?>
                    <?php else : ?>
                        <?php echo esc_html__('Go to Settings to enter your KovaPoint Reseller API key and initiate live connection.', 'kovapoint-vtu'); ?>
                    <?php endif; ?>
                </p>
            </div>
            <div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-settings')); ?>" class="button button-primary" style="background: #0f7640; border-color: #0f7640;">
                    <?php echo $is_connected ? esc_html__('Manage API Settings', 'kovapoint-vtu') : esc_html__('Connect API Key', 'kovapoint-vtu'); ?>
                </a>
            </div>
        </div>

        <!-- Add-ons & License Activation (top of Dashboard for instant visibility) -->
        <div style="margin-bottom: 24px;">
            <?php kovapoint_vtu_render_addons_section(); ?>
        </div>

        <!-- Edition Feature Matrix -->
        <div style="background: #ffffff; border: 1px solid #ccd0d4; padding: 24px; border-radius: 10px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid #f1f5f9; padding-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                <div>
                    <h2 style="margin: 0; font-size: 18px; color: #0f172a;"><?php echo esc_html__('KovaPoint SaaS Service Plan & Companion Modules', 'kovapoint-vtu'); ?></h2>
                    <p style="margin: 4px 0 0; color: #64748b; font-size: 13px;"><?php echo esc_html__('All local WordPress pages, themes, and shortcodes work without any key. External telecom & utility API endpoints depend on your connected KovaPoint SaaS plan.', 'kovapoint-vtu'); ?></p>
                </div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <form method="post" action="" style="display: inline;">
                        <?php wp_nonce_field('kovapoint_matrix_sync_verify'); ?>
                        <button type="submit" name="kovapoint_sync_matrix" value="1" class="button button-secondary" style="display: inline-flex; align-items: center; gap: 4px; font-size: 12px; height: 30px;">
                            <span class="dashicons dashicons-cloud" style="font-size: 15px; line-height: 18px;"></span>
                            <?php echo esc_html__('Sync Capabilities', 'kovapoint-vtu'); ?>
                        </button>
                    </form>
                    <?php
                    $is_ent_ext  = (bool) apply_filters('kovapoint_enterprise_unlocked', false);
                    $is_pro_ext  = defined('KOVAPOINT_VTU_PRO_VERSION') || class_exists('Kovapoint_Pro_Services');
                    $tier_badge  = $is_ent_ext
                        ? __('Active: Core + Enterprise Add-on', 'kovapoint-vtu')
                        : ($is_pro_ext ? __('Active: Core + Pro Add-on', 'kovapoint-vtu') : __('Active: Free (Core Engine)', 'kovapoint-vtu'));
                    ?>
                    <span style="background: #eff6ff; color: #1d4ed8; font-weight: 700; padding: 5px 12px; border-radius: 16px; font-size: 12px; border: 1px solid #bfdbfe;">
                        <?php echo esc_html($tier_badge); ?>
                    </span>
                </div>
            </div>

            <table class="wp-list-table widefat striped table-view-list" style="border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden;">
                <thead>
                    <tr style="background: #f8fafc;">
                        <th style="font-weight: 700; width: 40%; padding: 12px 16px;"><?php echo esc_html__('Service / Capability', 'kovapoint-vtu'); ?></th>
                        <th style="font-weight: 700; text-align: center; width: 20%; padding: 12px; color: #0f7640;">
                            <?php echo esc_html__('Free (Lite Core)', 'kovapoint-vtu'); ?>
                            <div style="font-size: 11px; font-weight: normal; color: #64748b;"><?php echo esc_html__('Current Installation', 'kovapoint-vtu'); ?></div>
                        </th>
                        <th style="font-weight: 700; text-align: center; width: 20%; padding: 12px; color: #0284c7;">
                            <?php echo esc_html__('KovaPoint Pro', 'kovapoint-vtu'); ?>
                            <div style="font-size: 11px; font-weight: normal; color: #64748b;"><?php echo esc_html__('Commercial Add-on', 'kovapoint-vtu'); ?></div>
                        </th>
                        <th style="font-weight: 700; text-align: center; width: 20%; padding: 12px; color: #7c3aed;">
                            <?php echo esc_html__('Enterprise', 'kovapoint-vtu'); ?>
                            <div style="font-size: 11px; font-weight: normal; color: #64748b;"><?php echo esc_html__('Whitelabel Suite', 'kovapoint-vtu'); ?></div>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $features = Kovapoint_Vending::get_feature_matrix(! empty($_POST['kovapoint_sync_matrix']));

                    foreach ($features as $f) :
                        ?>
                        <tr>
                            <td style="padding: 10px 16px; font-weight: 500; color: #1e293b;"><?php echo esc_html($f[0]); ?></td>
                            <td style="text-align: center; padding: 10px;">
                                <?php if ($f[1]) : ?>
                                    <span style="color: #0f7640; font-weight: 700;">&#10003; <?php echo esc_html__('Included', 'kovapoint-vtu'); ?></span>
                                <?php else : ?>
                                    <span style="color: #94a3b8;">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center; padding: 10px;">
                                <?php if ($f[2]) : ?>
                                    <span style="color: #0284c7; font-weight: 700;">&#10003; <?php echo esc_html__('Included', 'kovapoint-vtu'); ?></span>
                                <?php else : ?>
                                    <span style="color: #94a3b8;">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center; padding: 10px;">
                                <?php if ($f[3]) : ?>
                                    <span style="color: #7c3aed; font-weight: 700;">&#10003; <?php echo esc_html__('Included', 'kovapoint-vtu'); ?></span>
                                <?php else : ?>
                                    <span style="color: #94a3b8;">&mdash;</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php
                    endforeach;
                    ?>
                </tbody>
            </table>
        </div>

        <!-- Portal Pages & Shortcodes -->
        <?php
        $portal_pages = array(
            array(
                'title'      => __('User Dashboard', 'kovapoint-vtu'),
                'shortcode'  => '[kovapoint_dashboard]',
                'slug'       => 'dashboard',
                'option_key' => 'kovapoint_dashboard_page_id',
            ),
            array(
                'title'      => __('My Wallet & Funding', 'kovapoint-vtu'),
                'shortcode'  => '[kovapoint_wallet]',
                'slug'       => 'my-wallet',
                'option_key' => 'kovapoint_wallet_page_id',
            ),
            array(
                'title'      => __('Transaction History', 'kovapoint-vtu'),
                'shortcode'  => '[kovapoint_transactions]',
                'slug'       => 'vtu-transactions',
                'option_key' => 'kovapoint_history_page_id',
            ),
            array(
                'title'      => __('Public Price List', 'kovapoint-vtu'),
                'shortcode'  => '[kovapoint_pricing]',
                'slug'       => 'vtu-pricing',
                'option_key' => '',
            ),
        );
        ?>
        <div style="background: #ffffff; border: 1px solid #ccd0d4; padding: 24px; border-radius: 10px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                <div>
                    <h2 style="margin: 0; font-size: 17px; color: #0f172a;"><?php echo esc_html__('Shortcodes & Storefront Portal Pages', 'kovapoint-vtu'); ?></h2>
                    <p style="margin: 4px 0 0; color: #64748b; font-size: 13px;"><?php echo esc_html__('Embed these shortcodes on any page, or auto-provision default customer pages in one click.', 'kovapoint-vtu'); ?></p>
                </div>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-setup')); ?>" class="button button-secondary">
                        <?php echo esc_html__('Open Setup Wizard', 'kovapoint-vtu'); ?>
                    </a>
                    <form method="post" action="" style="display:inline;">
                        <?php wp_nonce_field('kovapoint_create_pages_nonce'); ?>
                        <button type="submit" name="kovapoint_create_pages" value="1" class="button button-secondary">
                            <?php echo esc_html__('Create / Repair Core Pages', 'kovapoint-vtu'); ?>
                        </button>
                    </form>
                </div>
            </div>

            <table class="wp-list-table widefat striped" style="border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden;">
                <thead>
                    <tr>
                        <th><?php echo esc_html__('Feature', 'kovapoint-vtu'); ?></th>
                        <th><?php echo esc_html__('Shortcode', 'kovapoint-vtu'); ?></th>
                        <th><?php echo esc_html__('Page Link', 'kovapoint-vtu'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($portal_pages as $pp) : ?>
                        <?php
                        $page_obj = null;
                        if (! empty($pp['option_key'])) {
                            $stored_id = absint(get_option($pp['option_key'], 0));
                            if ($stored_id) {
                                $page_obj = get_post($stored_id);
                            }
                        }
                        if (! ($page_obj instanceof WP_Post) || 'trash' === $page_obj->post_status) {
                            $page_obj = get_page_by_path($pp['slug']);
                        }
                        ?>
                        <tr>
                            <td><strong><?php echo esc_html($pp['title']); ?></strong></td>
                            <td><code><?php echo esc_html($pp['shortcode']); ?></code></td>
                            <td>
                                <?php if ($page_obj instanceof WP_Post && 'publish' === $page_obj->post_status) : ?>
                                    <a href="<?php echo esc_url(get_permalink($page_obj)); ?>" target="_blank" rel="noopener noreferrer">
                                        <?php echo esc_html($page_obj->post_title); ?> &#8599;
                                    </a>
                                <?php elseif ('vtu-pricing' === $pp['slug']) : ?>
                                    <span style="color: #64748b; font-size: 12px;"><?php echo esc_html__('Optional (paste shortcode on pricing page)', 'kovapoint-vtu'); ?></span>
                                <?php else : ?>
                                    <span style="color: #b45309; font-size: 12px;"><?php echo esc_html__('Not created yet — click Create / Repair Portal Pages', 'kovapoint-vtu'); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php
        $cron_health = class_exists('Kovapoint_Cron') ? Kovapoint_Cron::get_health_status() : array();
        $last_rec    = ! empty($cron_health['last_reconcile_at']) ? $cron_health['last_reconcile_at'] : __('Not run yet', 'kovapoint-vtu');
        $last_flt    = ! empty($cron_health['last_float_at']) ? $cron_health['last_float_at'] : __('Not run yet', 'kovapoint-vtu');
        $next_rec    = ! empty($cron_health['next_reconcile_at']) ? $cron_health['next_reconcile_at'] . ' UTC' : __('Not scheduled', 'kovapoint-vtu');
        ?>
        <!-- Background WP-Cron & Real-Cron Diagnostics -->
        <div style="background: #ffffff; border: 1px solid #ccd0d4; padding: 24px; border-radius: 10px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                <div>
                    <h2 style="margin: 0; font-size: 17px; color: #0f172a;"><?php echo esc_html__('WP-Cron Reconciliation & Float Telemetry', 'kovapoint-vtu'); ?></h2>
                    <p style="margin: 4px 0 0; color: #64748b; font-size: 13px;">
                        <?php echo esc_html__('Tracks automated 15-minute order polling and hourly float monitoring. For high-volume sites, point a cPanel cron job to wp-cron.php.', 'kovapoint-vtu'); ?>
                    </p>
                </div>
                <form method="post" action="" style="display: inline;">
                    <?php wp_nonce_field('kovapoint_run_cron_nonce'); ?>
                    <button type="submit" name="kovapoint_run_cron_now" value="1" class="button button-secondary">
                        <?php echo esc_html__('Run Reconciliation & Float Check Now', 'kovapoint-vtu'); ?>
                    </button>
                </form>
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;">
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;">
                    <span style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;display:block;"><?php echo esc_html__('Last Pending Order Sweep', 'kovapoint-vtu'); ?></span>
                    <strong style="font-size:13px;color:#0f172a;display:block;margin-top:4px;"><?php echo esc_html($last_rec); ?></strong>
                </div>
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;">
                    <span style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;display:block;"><?php echo esc_html__('Last Float Monitor Run', 'kovapoint-vtu'); ?></span>
                    <strong style="font-size:13px;color:#0f172a;display:block;margin-top:4px;"><?php echo esc_html($last_flt); ?></strong>
                </div>
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;">
                    <span style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;display:block;"><?php echo esc_html__('Next Scheduled Poll', 'kovapoint-vtu'); ?></span>
                    <strong style="font-size:13px;color:#0f7640;display:block;margin-top:4px;"><?php echo esc_html($next_rec); ?></strong>
                </div>
            </div>
            <div style="margin-top:12px;font-size:12px;color:#475569;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:8px;padding:10px 12px;">
                <strong><?php echo esc_html__('Recommended cPanel / Server Cron (5 min):', 'kovapoint-vtu'); ?></strong>
                <code style="display:block;margin-top:4px;word-break:break-all;">*/5 * * * * curl -fsS <?php echo esc_html(home_url('/wp-cron.php?doing_wp_cron')); ?> &gt;/dev/null 2&gt;&amp;1</code>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Dedicated Admin Submenu Page: KovaPoint VTU -> Add-ons
 */
function kovapoint_vtu_admin_addons() {
    ?>
    <div class="wrap" style="max-width: 1100px;">
        <h1 style="display: flex; align-items: center; gap: 10px; margin-bottom: 18px;">
            <span class="dashicons dashicons-admin-plugins" style="font-size: 28px; width: 28px; height: 28px; color: #0f7640;"></span>
            <?php echo esc_html__('KovaPoint Pro & Enterprise Add-ons', 'kovapoint-vtu'); ?>
        </h1>
        <?php kovapoint_vtu_render_addons_section(); ?>
    </div>
    <?php
}

/**
 * Shared renderer for Pro & Enterprise Add-on cards + One-Click License Activation modal.
 */
function kovapoint_vtu_render_addons_section() {
    if (! function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $pro_file        = 'kovapoint-vtu-pro/kovapoint-vtu-pro.php';
    $ent_file        = 'kovapoint-vtu-enterprise/kovapoint-vtu-enterprise.php';
    $pro_installed   = file_exists(WP_PLUGIN_DIR . '/' . $pro_file);
    $ent_installed   = file_exists(WP_PLUGIN_DIR . '/' . $ent_file);
    $pro_active_plg  = is_plugin_active($pro_file);
    $ent_active_plg  = is_plugin_active($ent_file);
    $pro_verified    = class_exists('Kovapoint_License') && Kovapoint_License::is_tier_verified('pro');
    $ent_verified    = class_exists('Kovapoint_License') && Kovapoint_License::is_tier_verified('enterprise');
    $addon_nonce     = wp_create_nonce('kovapoint_dashboard_addon_nonce');
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only add-on modal pre-open query param.
    $preopen_addon   = isset($_GET['activate_addon']) ? sanitize_key(wp_unslash($_GET['activate_addon'])) : '';
    ?>
    <div style="background: #ffffff; border: 1px solid #ccd0d4; padding: 24px; border-radius: 10px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 16px; border-bottom: 1px solid #f1f5f9; padding-bottom: 14px;">
            <div>
                <h2 style="margin: 0; font-size: 18px; color: #0f172a;"><?php echo esc_html__('Companion SaaS Modules & Service Connections', 'kovapoint-vtu'); ?></h2>
                <p style="margin: 4px 0 0; color: #64748b; font-size: 13px;">
                    <?php if (kovapoint_is_wporg_edition()) : ?>
                        <?php echo esc_html__('If your KovaPoint SaaS account uses Pro or Enterprise remote API services, upload the companion plugin .zip via Plugins -> Add New -> Upload Plugin and connect your Service Connection Key below.', 'kovapoint-vtu'); ?>
                    <?php else : ?>
                        <?php echo esc_html__('Click Connect Companion Module to enter your KovaPoint Service Connection Key — KovaPoint will verify your SaaS service connection automatically. Or upload a downloaded .zip via Plugins -> Add New and connect below.', 'kovapoint-vtu'); ?>
                    <?php endif; ?>
                </p>
            </div>
            <a href="<?php echo esc_url(kovapoint_get_portal_url('/portal/wordpress-plugins')); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary">
                <?php echo esc_html__('Manage SaaS Service Plans', 'kovapoint-vtu'); ?> &rarr;
            </a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px;">
            <!-- Pro Add-on Card -->
            <div style="border: 1px solid <?php echo ($pro_active_plg && $pro_verified) ? '#bbf7d0' : '#bae6fd'; ?>; background: <?php echo ($pro_active_plg && $pro_verified) ? '#f0fdf4' : '#f0f9ff'; ?>; border-radius: 10px; padding: 20px; display: flex; flex-direction: column; justify-content: space-between; gap: 14px;">
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 8px;">
                        <strong style="font-size: 16px; color: #0f172a;"><?php echo esc_html__('KovaPoint Pro Add-on', 'kovapoint-vtu'); ?></strong>
                        <?php if ($pro_active_plg && $pro_verified) : ?>
                            <span style="background: #dcfce7; color: #166534; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700;">&#10003; <?php echo esc_html__('Active & Verified', 'kovapoint-vtu'); ?></span>
                        <?php elseif ($pro_installed && ! $pro_verified) : ?>
                            <span style="background: #fef3c7; color: #92400e; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700;"><?php echo esc_html__('Service Connection Key Required', 'kovapoint-vtu'); ?></span>
                        <?php else : ?>
                            <span style="background: #e0f2fe; color: #0369a1; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700;"><?php echo esc_html__('Pro SaaS Service', 'kovapoint-vtu'); ?></span>
                        <?php endif; ?>
                    </div>
                    <p style="margin: 0; font-size: 13px; color: #475569; line-height: 1.5;">
                        <?php echo esc_html__('Connects your storefront to Electricity DisCo Tokens, Cable TV (DStv/GOtv/StarTimes), Educational Exam PINs (WAEC/NECO/JAMB), and Automated Dedicated Virtual Accounts (DVA) via the KovaPoint SaaS API.', 'kovapoint-vtu'); ?>
                    </p>
                </div>
                <div>
                    <?php if ($pro_active_plg && $pro_verified) : ?>
                        <button type="button" class="button button-secondary kp-open-addon-modal" data-addon="pro" data-title="<?php echo esc_attr__('Manage Pro Service Connection', 'kovapoint-vtu'); ?>">
                            <?php echo esc_html__('Manage Pro Connection', 'kovapoint-vtu'); ?>
                        </button>
                    <?php else : ?>
                        <button type="button" class="button button-primary kp-open-addon-modal" data-addon="pro" data-title="<?php echo esc_attr__('Connect KovaPoint Pro Service Module', 'kovapoint-vtu'); ?>" style="background: #0284c7; border-color: #0284c7; font-weight: 700;">
                            <?php echo $pro_installed ? esc_html__('Connect Pro Service Key', 'kovapoint-vtu') : esc_html__('Connect Pro Module', 'kovapoint-vtu'); ?> &rarr;
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Enterprise Add-on Card -->
            <div style="border: 1px solid <?php echo ($ent_active_plg && $ent_verified) ? '#bbf7d0' : '#ddd6fe'; ?>; background: <?php echo ($ent_active_plg && $ent_verified) ? '#f0fdf4' : '#faf5ff'; ?>; border-radius: 10px; padding: 20px; display: flex; flex-direction: column; justify-content: space-between; gap: 14px;">
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 8px;">
                        <strong style="font-size: 16px; color: #0f172a;"><?php echo esc_html__('KovaPoint Enterprise Add-on', 'kovapoint-vtu'); ?></strong>
                        <?php if ($ent_active_plg && $ent_verified) : ?>
                            <span style="background: #dcfce7; color: #166534; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700;">&#10003; <?php echo esc_html__('Active & Verified', 'kovapoint-vtu'); ?></span>
                        <?php elseif ($ent_installed && ! $ent_verified) : ?>
                            <span style="background: #fef3c7; color: #92400e; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700;"><?php echo esc_html__('Service Connection Key Required', 'kovapoint-vtu'); ?></span>
                        <?php else : ?>
                            <span style="background: #f3e8ff; color: #6d28d9; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700;"><?php echo esc_html__('Enterprise SaaS Service', 'kovapoint-vtu'); ?></span>
                        <?php endif; ?>
                    </div>
                    <p style="margin: 0; font-size: 13px; color: #475569; line-height: 1.5;">
                        <?php echo esc_html__('Connects your site to Sub-Reseller Developer REST API & Webhooks, Identity/KYC Verification, Disposable OTP & Permanent Virtual Numbers, and App Studio Integration via the KovaPoint SaaS API.', 'kovapoint-vtu'); ?>
                    </p>
                </div>
                <div>
                    <?php if ($ent_active_plg && $ent_verified) : ?>
                        <button type="button" class="button button-secondary kp-open-addon-modal" data-addon="enterprise" data-title="<?php echo esc_attr__('Manage Enterprise Service Connection', 'kovapoint-vtu'); ?>">
                            <?php echo esc_html__('Manage Enterprise Connection', 'kovapoint-vtu'); ?>
                        </button>
                    <?php else : ?>
                        <button type="button" class="button button-primary kp-open-addon-modal" data-addon="enterprise" data-title="<?php echo esc_attr__('Connect KovaPoint Enterprise Service Module', 'kovapoint-vtu'); ?>" style="background: #7c3aed; border-color: #7c3aed; font-weight: 700;">
                            <?php echo $ent_installed ? esc_html__('Connect Enterprise Service Key', 'kovapoint-vtu') : esc_html__('Connect Enterprise Module', 'kovapoint-vtu'); ?> &rarr;
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Companion Module Service Connection Modal -->
    <div id="kp-addon-activate-modal"
         data-nonce="<?php echo esc_attr($addon_nonce); ?>"
         data-preopen="<?php echo esc_attr($preopen_addon); ?>"
         data-submit-label="<?php echo esc_attr(kovapoint_is_wporg_edition() ? __('Verify Service Connection', 'kovapoint-vtu') : __('Verify & Connect Module', 'kovapoint-vtu')); ?>"
         style="display:none;position:fixed;inset:0;background:rgba(15,23,42,0.58);z-index:99999;align-items:center;justify-content:center;padding:20px;">
        <div style="width:100%;max-width:460px;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 24px 50px rgba(15,23,42,0.28);">
            <div style="background:linear-gradient(135deg,#064e26 0%,#0f7640 100%);color:#ffffff;padding:18px 22px;display:flex;justify-content:space-between;align-items:center;">
                <h3 id="kp-addon-modal-title" style="margin:0;color:#ffffff;font-size:17px;font-weight:700;"><?php echo esc_html__('Connect Companion SaaS Module', 'kovapoint-vtu'); ?></h3>
                <button type="button" id="kp-addon-modal-close" style="background:none;border:none;color:#d1fae5;font-size:20px;cursor:pointer;">&times;</button>
            </div>
            <form id="kp-addon-activate-form" style="padding:22px;">
                <input type="hidden" id="kp-addon-target" value="pro" />
                <p style="margin:0 0 12px;font-size:13px;color:#475569;line-height:1.5;">
                    <?php if (kovapoint_is_wporg_edition()) : ?>
                        <?php echo esc_html__('Enter your KovaPoint Service Connection Key solely to authenticate this WordPress site with your external KovaPoint SaaS plan. Upload any companion module .zip via Plugins -> Add New.', 'kovapoint-vtu'); ?>
                    <?php else : ?>
                        <?php echo esc_html__('Enter your KovaPoint Service Connection Key to authenticate your SaaS service connection for this site.', 'kovapoint-vtu'); ?>
                    <?php endif; ?>
                </p>
                <label for="kp-addon-license-input" style="display:block;font-weight:700;font-size:12px;color:#0f172a;margin-bottom:6px;">
                    <?php echo esc_html__('KovaPoint Service Connection Key', 'kovapoint-vtu'); ?>
                </label>
                <input type="text" id="kp-addon-license-input" value="" autocomplete="off" class="regular-text" style="width:100%;font-family:monospace;font-weight:700;margin-bottom:12px;" placeholder="KP-WP-P**********" required />

                <div id="kp-addon-status" style="display:none;padding:10px 12px;border-radius:8px;font-size:12px;font-weight:600;margin-bottom:14px;"></div>

                <div style="display:flex;justify-content:flex-end;gap:10px;">
                    <button type="button" id="kp-addon-cancel-btn" class="button button-secondary"><?php echo esc_html__('Cancel', 'kovapoint-vtu'); ?></button>
                    <button type="submit" id="kp-addon-submit-btn" class="button button-primary" style="background:#0f7640;border-color:#0f7640;font-weight:700;">
                        <?php echo kovapoint_is_wporg_edition() ? esc_html__('Verify Service Connection', 'kovapoint-vtu') : esc_html__('Verify & Connect Module', 'kovapoint-vtu'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php
}


/**
 * Admin Wallets & Customer Ledger Management View
 *
 * @param bool $embedded Whether rendered inside Customers & Wallets tab.
 */
function kovapoint_vtu_admin_wallets($embedded = false) {
    global $wpdb;

    $notice = null;
    $wallet_mgr = kovapoint_wallet();

    // Handle Pending Bank Funding Review
    if (isset($_POST['kovapoint_funding_decision']) && check_admin_referer('kovapoint_funding_review_nonce')) {
        $req_id   = absint($_POST['funding_tx_id'] ?? 0);
        $decision = sanitize_text_field(wp_unslash($_POST['kovapoint_funding_decision']));
        if ('approve' === $decision) {
            $res = $wallet_mgr->approve_funding_request($req_id);
        } else {
            $res = $wallet_mgr->reject_funding_request($req_id);
        }
        $notice = array(
            'type'    => $res['success'] ? 'success' : 'error',
            'message' => $res['message'],
        );
    }

    // Handle Manual Credit / Debit Adjustment
    if (isset($_POST['kovapoint_adjust_wallet']) && check_admin_referer('kovapoint_wallet_adjust_verify')) {
        $target_user_id = absint($_POST['target_user_id'] ?? 0);
        $action_type    = sanitize_text_field(wp_unslash($_POST['action_type'] ?? 'credit'));
        $adjust_amount  = round(floatval($_POST['adjust_amount'] ?? 0), 2);
        $reason         = sanitize_text_field(wp_unslash($_POST['adjust_reason'] ?? 'Manual Admin Adjustment'));

        if (! $target_user_id) {
            $notice = array('type' => 'error', 'message' => __('Please select a valid WordPress user.', 'kovapoint-vtu'));
        } elseif ($adjust_amount <= 0) {
            $notice = array('type' => 'error', 'message' => __('Amount must be greater than zero.', 'kovapoint-vtu'));
        } else {
            $wallet_mgr = kovapoint_wallet();
            if ('credit' === $action_type) {
                $ref = 'ADM_CR_' . strtoupper(wp_generate_password(8, false));
                $res = $wallet_mgr->credit($target_user_id, $adjust_amount, $reason, $ref, 'admin_deposit');
                if ($res['success']) {
                    /* translators: 1: value 1, 2: value 2 (Successfully credited ₦%1$s to user wallet. New balance: ₦%2$s) */
                    $notice = array('type' => 'success', 'message' => sprintf(__('Successfully credited ₦%1$s to user wallet. New balance: ₦%2$s', 'kovapoint-vtu'), number_format($adjust_amount, 2), number_format($res['balance'], 2)));
                } else {
                    $notice = array('type' => 'error', 'message' => $res['message']);
                }
            } else {
                $ref = 'ADM_DB_' . strtoupper(wp_generate_password(8, false));
                $res = $wallet_mgr->debit($target_user_id, $adjust_amount, $reason, $ref, 'admin_deduction', '', 'admin');
                if ($res['success']) {
                    /* translators: 1: value 1, 2: value 2 (Successfully deducted ₦%1$s from user wallet. Remaining balanc...) */
                    $notice = array('type' => 'success', 'message' => sprintf(__('Successfully deducted ₦%1$s from user wallet. Remaining balance: ₦%2$s', 'kovapoint-vtu'), number_format($adjust_amount, 2), number_format($res['balance'], 2)));
                } else {
                    $notice = array('type' => 'error', 'message' => $res['message']);
                }
            }
        }
    }

    // Wallet Stats
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
    $total_wallets = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}kovapoint_wallets");
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
    $total_float   = (float) $wpdb->get_var("SELECT COALESCE(SUM(balance), 0) FROM {$wpdb->prefix}kovapoint_wallets");
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
    $total_txs     = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}kovapoint_transactions");

    // Fetch Wallets
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
    $wallets = $wpdb->get_results(
        "SELECT w.*, u.user_login, u.user_email, u.display_name 
         FROM {$wpdb->prefix}kovapoint_wallets w 
         LEFT JOIN {$wpdb->users} u ON w.user_id = u.ID 
         ORDER BY w.balance DESC, w.created_at DESC LIMIT 50"
    );

    // Fetch Recent Transactions
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
    $recent_txs = $wpdb->get_results(
        "SELECT t.*, u.user_email 
         FROM {$wpdb->prefix}kovapoint_transactions t 
         LEFT JOIN {$wpdb->users} u ON t.user_id = u.ID 
         ORDER BY t.created_at DESC LIMIT 20"
    );

    // Get list of users for dropdown
    $wp_users = get_users(array('number' => 100, 'orderby' => 'display_name'));
    $pending_funding = $wallet_mgr->get_pending_funding_requests(30);
    ?>
    <div class="<?php echo $embedded ? '' : 'wrap'; ?>" style="max-width: 1100px;">
        <?php if (! $embedded) : ?>
        <h1 style="display: flex; align-items: center; gap: 12px; margin-bottom: 20px; flex-wrap: wrap;">
            <img src="<?php echo esc_url(plugins_url('assets/images/icon-green.png', KOVAPOINT_VTU_FILE)); ?>" style="width: 28px; height: 28px; object-fit: contain; flex-shrink: 0;" alt="KovaPoint">
            <?php echo esc_html__('Customer Digital Wallets & Audit Ledger', 'kovapoint-vtu'); ?>
            <span style="margin-left: auto; display: flex; gap: 8px; flex-wrap: wrap;">
                <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-customers')); ?>" class="button button-secondary">
                    <?php echo esc_html__('Manage Customers (Edit / Suspend / Password)', 'kovapoint-vtu'); ?> &rarr;
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-transactions')); ?>" class="button button-primary">
                    <?php echo esc_html__('Open Full Transactions & API Inspector', 'kovapoint-vtu'); ?> &rarr;
                </a>
            </span>
        </h1>
        <?php endif; ?>

        <?php if ($notice) : ?>
            <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible" style="padding: 12px 16px;">
                <p style="margin: 0; font-weight: 500;"><?php echo esc_html($notice['message']); ?></p>
            </div>
        <?php endif; ?>

        <?php if (! empty($pending_funding)) : ?>
            <div style="background: #fffbeb; border: 1px solid #fcd34d; border-radius: 8px; padding: 18px 22px; margin-bottom: 24px;">
                <h3 style="margin: 0 0 12px; color: #92400e;">
                    <?php
                    /* translators: %d: count/number (Pending Bank Funding Requests (%d)) */
                    printf(esc_html__('Pending Bank Funding Requests (%d)', 'kovapoint-vtu'), count($pending_funding)); ?>
                </h3>
                <table class="wp-list-table widefat striped" style="background: #ffffff; border: 1px solid #fde68a;">
                    <thead>
                        <tr>
                            <th style="padding: 8px 12px;"><?php echo esc_html__('Date', 'kovapoint-vtu'); ?></th>
                            <th style="padding: 8px 12px;"><?php echo esc_html__('Customer', 'kovapoint-vtu'); ?></th>
                            <th style="padding: 8px 12px;"><?php echo esc_html__('Reference & Transfer Info', 'kovapoint-vtu'); ?></th>
                            <th style="padding: 8px 12px; text-align: right;"><?php echo esc_html__('Amount', 'kovapoint-vtu'); ?></th>
                            <th style="padding: 8px 12px; text-align: right;"><?php echo esc_html__('Action', 'kovapoint-vtu'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pending_funding as $req) : ?>
                            <tr>
                                <td style="padding: 8px 12px; font-size: 12px; color: #64748b;"><?php echo esc_html(date_i18n('M j, Y H:i', strtotime($req->created_at))); ?></td>
                                <td style="padding: 8px 12px;">
                                    <strong><?php echo esc_html($req->display_name ?: '#' . $req->user_id); ?></strong>
                                    <div style="font-size: 11px; color: #64748b;"><?php echo esc_html($req->user_email); ?></div>
                                </td>
                                <td style="padding: 8px 12px;">
                                    <code><?php echo esc_html($req->reference); ?></code>
                                    <div style="font-size: 12px; color: #334155;"><?php echo esc_html($req->description); ?></div>
                                </td>
                                <td style="padding: 8px 12px; text-align: right; font-weight: 700; color: #0f7640;">
                                    ₦<?php echo esc_html(number_format((float) $req->amount, 2)); ?>
                                </td>
                                <td style="padding: 8px 12px; text-align: right; white-space: nowrap;">
                                    <form method="post" action="" style="display: inline-flex; gap: 6px;">
                                        <?php wp_nonce_field('kovapoint_funding_review_nonce'); ?>
                                        <input type="hidden" name="funding_tx_id" value="<?php echo esc_attr($req->id); ?>" />
                                        <button type="submit" name="kovapoint_funding_decision" value="approve" class="button button-primary" style="background: #0f7640; border-color: #0f7640;">
                                            <?php echo esc_html__('Approve & Credit', 'kovapoint-vtu'); ?>
                                        </button>
                                        <button type="submit" name="kovapoint_funding_decision" value="reject" class="button button-secondary" style="color: #b91c1c;">
                                            <?php echo esc_html__('Reject', 'kovapoint-vtu'); ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- Stat Highlights -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 24px;">
            <div style="background: #ffffff; border: 1px solid #ccd0d4; border-radius: 8px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div style="color: #64748b; font-size: 13px; font-weight: 600; text-transform: uppercase;"><?php echo esc_html__('Total Active Wallets', 'kovapoint-vtu'); ?></div>
                <div style="font-size: 26px; font-weight: 800; color: #0f172a; margin-top: 6px;"><?php echo esc_html(number_format($total_wallets)); ?></div>
            </div>
            <div style="background: #ffffff; border: 1px solid #ccd0d4; border-radius: 8px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div style="color: #64748b; font-size: 13px; font-weight: 600; text-transform: uppercase;"><?php echo esc_html__('Total Customer Float', 'kovapoint-vtu'); ?></div>
                <div style="font-size: 26px; font-weight: 800; color: #0f7640; margin-top: 6px;">₦<?php echo esc_html(number_format($total_float, 2)); ?></div>
            </div>
            <div style="background: #ffffff; border: 1px solid #ccd0d4; border-radius: 8px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div style="color: #64748b; font-size: 13px; font-weight: 600; text-transform: uppercase;"><?php echo esc_html__('Ledger Transactions', 'kovapoint-vtu'); ?></div>
                <div style="font-size: 26px; font-weight: 800; color: #0284c7; margin-top: 6px;"><?php echo esc_html(number_format($total_txs)); ?></div>
            </div>
        </div>

        <!-- Manual Adjustment Form Card -->
        <div style="background: #ffffff; border: 1px solid #ccd0d4; border-radius: 8px; padding: 20px 24px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <h3 style="margin: 0 0 12px; color: #0f172a;"><?php echo esc_html__('Manual Wallet Adjustment (Credit / Debit)', 'kovapoint-vtu'); ?></h3>
            <p style="margin: 0 0 16px; color: #64748b; font-size: 13px;"><?php echo esc_html__('Manually credit or deduct user balances with an immutable audit narrative (e.g. offline bank transfer funding, refunds).', 'kovapoint-vtu'); ?></p>

            <form method="post" action="" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) auto; gap: 14px; align-items: flex-end;">
                <?php wp_nonce_field('kovapoint_wallet_adjust_verify'); ?>

                <div>
                    <label style="display: block; font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px;"><?php echo esc_html__('Select Customer', 'kovapoint-vtu'); ?></label>
                    <select name="target_user_id" style="width: 100%; height: 38px;" required>
                        <option value=""><?php echo esc_html__('-- Select WordPress User --', 'kovapoint-vtu'); ?></option>
                        <?php foreach ($wp_users as $u) : ?>
                            <option value="<?php echo esc_attr($u->ID); ?>">
                                <?php echo esc_html($u->display_name . ' (' . $u->user_email . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label style="display: block; font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px;"><?php echo esc_html__('Action Type', 'kovapoint-vtu'); ?></label>
                    <select name="action_type" style="width: 100%; height: 38px;">
                        <option value="credit"><?php echo esc_html__('+ Credit Wallet (Add Funds)', 'kovapoint-vtu'); ?></option>
                        <option value="debit"><?php echo esc_html__('- Debit Wallet (Deduct)', 'kovapoint-vtu'); ?></option>
                    </select>
                </div>

                <div>
                    <label style="display: block; font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px;"><?php echo esc_html__('Amount (₦)', 'kovapoint-vtu'); ?></label>
                    <input type="number" step="0.01" min="1" name="adjust_amount" placeholder="e.g. 5000" style="width: 100%; height: 38px;" required />
                </div>

                <div>
                    <label style="display: block; font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px;"><?php echo esc_html__('Audit Reason / Narrative', 'kovapoint-vtu'); ?></label>
                    <input type="text" name="adjust_reason" placeholder="e.g. Manual Bank Transfer #84930" style="width: 100%; height: 38px;" required />
                </div>

                <div>
                    <button type="submit" name="kovapoint_adjust_wallet" value="1" class="button button-primary" style="height: 38px; background: #0f7640; border-color: #0f7640; padding: 0 18px; font-weight: 600;">
                        <?php echo esc_html__('Execute Adjustment', 'kovapoint-vtu'); ?>
                    </button>
                </div>
            </form>
        </div>

        <!-- Wallets Table -->
        <div style="background: #ffffff; border: 1px solid #ccd0d4; border-radius: 8px; padding: 20px 24px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <h3 style="margin: 0 0 16px; color: #0f172a;"><?php echo esc_html__('Customer Digital Float Wallets', 'kovapoint-vtu'); ?></h3>
            <table class="wp-list-table widefat striped table-view-list" style="border: 1px solid #e2e8f0; border-radius: 6px;">
                <thead>
                    <tr style="background: #f8fafc;">
                        <th style="font-weight: 700; padding: 10px 14px;"><?php echo esc_html__('Customer', 'kovapoint-vtu'); ?></th>
                        <th style="font-weight: 700; padding: 10px 14px; text-align: right;"><?php echo esc_html__('Available Balance', 'kovapoint-vtu'); ?></th>
                        <th style="font-weight: 700; padding: 10px 14px; text-align: center;"><?php echo esc_html__('4-Digit PIN', 'kovapoint-vtu'); ?></th>
                        <th style="font-weight: 700; padding: 10px 14px; text-align: center;"><?php echo esc_html__('Status', 'kovapoint-vtu'); ?></th>
                        <th style="font-weight: 700; padding: 10px 14px;"><?php echo esc_html__('Created', 'kovapoint-vtu'); ?></th>
                        <th style="font-weight: 700; padding: 10px 14px; text-align: right;"><?php echo esc_html__('Manage', 'kovapoint-vtu'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (! empty($wallets)) : ?>
                        <?php foreach ($wallets as $w) : ?>
                            <tr>
                                <td style="padding: 10px 14px;">
                                    <strong><?php echo esc_html($w->display_name ?: $w->user_login); ?></strong>
                                    <div style="font-size: 12px; color: #64748b;"><?php echo esc_html($w->user_email); ?></div>
                                </td>
                                <td style="padding: 10px 14px; text-align: right; font-weight: 700; color: #0f7640; font-size: 15px;">
                                    ₦<?php echo esc_html(number_format((float) $w->balance, 2)); ?>
                                </td>
                                <td style="padding: 10px 14px; text-align: center;">
                                    <?php if (! empty($w->pin_hash)) : ?>
                                        <span style="color: #0f7640; font-weight: 600;">&#10003; <?php echo esc_html__('Configured', 'kovapoint-vtu'); ?></span>
                                    <?php else : ?>
                                        <span style="color: #94a3b8; font-size: 12px;"><?php echo esc_html__('Not Set', 'kovapoint-vtu'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 10px 14px; text-align: center;">
                                    <span style="background: #e8f5e9; color: #0f7640; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 700; text-transform: uppercase;">
                                        <?php echo esc_html($w->status); ?>
                                    </span>
                                </td>
                                <td style="padding: 10px 14px; font-size: 12px; color: #64748b;">
                                    <?php echo esc_html(date_i18n('M j, Y H:i', strtotime($w->created_at))); ?>
                                </td>
                                <td style="padding: 10px 14px; text-align: right; white-space: nowrap;">
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-customers&s=' . rawurlencode((string) ($w->user_email ?: $w->user_login)))); ?>" class="button button-small">
                                        <?php echo esc_html__('Manage', 'kovapoint-vtu'); ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 24px; color: #64748b;">
                                <?php echo esc_html__('No customer wallets provisioned yet. Wallets are auto-created when users register or visit the vending terminal.', 'kovapoint-vtu'); ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Recent Audit Ledger -->
        <div style="background: #ffffff; border: 1px solid #ccd0d4; border-radius: 8px; padding: 20px 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 style="margin: 0; color: #0f172a;"><?php echo esc_html__('Recent Transaction & Vending Ledger', 'kovapoint-vtu'); ?></h3>
                <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-transactions')); ?>" class="button button-secondary"><?php echo esc_html__('View All & Filter', 'kovapoint-vtu'); ?> &rarr;</a>
            </div>
            <table class="wp-list-table widefat striped table-view-list" style="border: 1px solid #e2e8f0; border-radius: 6px;">
                <thead>
                    <tr style="background: #f8fafc;">
                        <th style="font-weight: 700; padding: 10px 14px;"><?php echo esc_html__('Date & Time', 'kovapoint-vtu'); ?></th>
                        <th style="font-weight: 700; padding: 10px 14px;"><?php echo esc_html__('Reference', 'kovapoint-vtu'); ?></th>
                        <th style="font-weight: 700; padding: 10px 14px;"><?php echo esc_html__('Customer', 'kovapoint-vtu'); ?></th>
                        <th style="font-weight: 700; padding: 10px 14px;"><?php echo esc_html__('Service / Status & Reason', 'kovapoint-vtu'); ?></th>
                        <th style="font-weight: 700; padding: 10px 14px; text-align: right;"><?php echo esc_html__('Amount', 'kovapoint-vtu'); ?></th>
                        <th style="font-weight: 700; padding: 10px 14px; text-align: right;"><?php echo esc_html__('Balance (After)', 'kovapoint-vtu'); ?></th>
                        <th style="font-weight: 700; padding: 10px 14px;"><?php echo esc_html__('API JSON', 'kovapoint-vtu'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (! empty($recent_txs)) : ?>
                        <?php foreach ($recent_txs as $tx) : ?>
                            <?php
                            $tx_info  = class_exists('Kovapoint_Transactions_Admin') ? Kovapoint_Transactions_Admin::extract_tx_summary($tx) : array('reason' => '', 'payload' => '{}');
                            $st_color = 'successful' === $tx->status ? '#0f7640' : ('failed' === $tx->status ? '#b91c1c' : '#b45309');
                            ?>
                            <tr>
                                <td style="padding: 10px 14px; font-size: 12px; color: #64748b;">
                                    <?php echo esc_html(date_i18n('M j, Y H:i', strtotime($tx->created_at))); ?>
                                </td>
                                <td style="padding: 10px 14px;"><code><?php echo esc_html($tx->reference); ?></code></td>
                                <td style="padding: 10px 14px; font-size: 13px;"><?php echo esc_html($tx->user_email ?: '#' . $tx->user_id); ?></td>
                                <td style="padding: 10px 14px;">
                                    <span style="font-weight: 600; color: <?php echo 'credit' === $tx->type ? '#0f7640' : '#b91c1c'; ?>;">
                                        <?php echo 'credit' === $tx->type ? '+ Credit' : '- Debit'; ?>
                                    </span>
                                    <span style="display:inline-block;margin-left:6px;font-size:10px;font-weight:800;text-transform:uppercase;color:<?php echo esc_attr($st_color); ?>;border:1px solid <?php echo esc_attr($st_color); ?>;padding:1px 6px;border-radius:999px;">
                                        <?php echo esc_html($tx->status); ?>
                                    </span>
                                    <div style="font-size: 11px; color: #64748b;"><?php echo esc_html($tx->description); ?></div>
                                    <?php if (! empty($tx_info['reason'])) : ?>
                                        <div style="font-size: 11px; color: <?php echo 'failed' === $tx->status ? '#b91c1c' : '#334155'; ?>; margin-top: 2px;"><?php echo esc_html($tx_info['reason']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 10px 14px; text-align: right; font-weight: 700; color: <?php echo 'credit' === $tx->type ? '#0f7640' : '#b91c1c'; ?>;">
                                    <?php echo 'credit' === $tx->type ? '+' : '-'; ?>₦<?php echo esc_html(number_format((float) $tx->amount, 2)); ?>
                                </td>
                                <td style="padding: 10px 14px; text-align: right; font-weight: 600; color: #334155;">
                                    ₦<?php echo esc_html(number_format((float) $tx->balance_after, 2)); ?>
                                </td>
                                <td style="padding: 10px 14px;">
                                    <button type="button" class="button button-small kp-inspect-json-btn" data-ref="<?php echo esc_attr($tx->reference); ?>" data-json="<?php echo esc_attr($tx_info['payload']); ?>">
                                        <?php echo esc_html__('Inspect JSON', 'kovapoint-vtu'); ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 24px; color: #64748b;">
                                <?php echo esc_html__('No ledger transactions recorded yet.', 'kovapoint-vtu'); ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php
        $cron_health = class_exists('Kovapoint_Cron') ? Kovapoint_Cron::get_health_status() : array();
        $last_rec    = ! empty($cron_health['last_reconcile_at']) ? $cron_health['last_reconcile_at'] : __('Not run yet', 'kovapoint-vtu');
        $last_flt    = ! empty($cron_health['last_float_at']) ? $cron_health['last_float_at'] : __('Not run yet', 'kovapoint-vtu');
        $next_rec    = ! empty($cron_health['next_reconcile_at']) ? $cron_health['next_reconcile_at'] . ' UTC' : __('Not scheduled', 'kovapoint-vtu');
        ?>
        <!-- Background WP-Cron & Real-Cron Diagnostics -->
        <div style="background: #ffffff; border: 1px solid #ccd0d4; padding: 24px; border-radius: 10px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                <div>
                    <h2 style="margin: 0; font-size: 17px; color: #0f172a;"><?php echo esc_html__('WP-Cron Reconciliation & Float Telemetry', 'kovapoint-vtu'); ?></h2>
                    <p style="margin: 4px 0 0; color: #64748b; font-size: 13px;">
                        <?php echo esc_html__('Tracks automated 15-minute order polling and hourly float monitoring. For high-volume sites, point a cPanel cron job to wp-cron.php.', 'kovapoint-vtu'); ?>
                    </p>
                </div>
                <form method="post" action="" style="display: inline;">
                    <?php wp_nonce_field('kovapoint_run_cron_nonce'); ?>
                    <button type="submit" name="kovapoint_run_cron_now" value="1" class="button button-secondary">
                        <?php echo esc_html__('Run Reconciliation & Float Check Now', 'kovapoint-vtu'); ?>
                    </button>
                </form>
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;">
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;">
                    <span style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;display:block;"><?php echo esc_html__('Last Pending Order Sweep', 'kovapoint-vtu'); ?></span>
                    <strong style="font-size:13px;color:#0f172a;display:block;margin-top:4px;"><?php echo esc_html($last_rec); ?></strong>
                </div>
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;">
                    <span style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;display:block;"><?php echo esc_html__('Last Float Monitor Run', 'kovapoint-vtu'); ?></span>
                    <strong style="font-size:13px;color:#0f172a;display:block;margin-top:4px;"><?php echo esc_html($last_flt); ?></strong>
                </div>
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;">
                    <span style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;display:block;"><?php echo esc_html__('Next Scheduled Poll', 'kovapoint-vtu'); ?></span>
                    <strong style="font-size:13px;color:#0f7640;display:block;margin-top:4px;"><?php echo esc_html($next_rec); ?></strong>
                </div>
            </div>
            <div style="margin-top:12px;font-size:12px;color:#475569;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:8px;padding:10px 12px;">
                <strong><?php echo esc_html__('Recommended cPanel / Server Cron (5 min):', 'kovapoint-vtu'); ?></strong>
                <code style="display:block;margin-top:4px;word-break:break-all;">*/5 * * * * curl -fsS <?php echo esc_html(home_url('/wp-cron.php?doing_wp_cron')); ?> &gt;/dev/null 2&gt;&amp;1</code>
            </div>
        </div>
    </div>
    <?php
    if (class_exists('Kovapoint_Transactions_Admin')) {
        Kovapoint_Transactions_Admin::render_json_modal_assets();
    }
}

/**
 * Hide WordPress admin bar for non-administrator users and refresh stale catalog caches on version upgrade.
 */
add_filter('show_admin_bar', function ($show) {
    if (! is_user_logged_in() || ! current_user_can('manage_options')) {
        return false;
    }
    return $show;
}, 999);

add_action('init', function () {
    if (get_option('kovapoint_vtu_cached_ver') !== KOVAPOINT_VTU_VERSION) {
        delete_transient('kovapoint_wp_portal_catalog');
        delete_option('kovapoint_wp_portal_catalog_backup');
        update_option('kovapoint_vtu_cached_ver', KOVAPOINT_VTU_VERSION, false);
    }
});


