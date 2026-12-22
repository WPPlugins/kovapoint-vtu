<?php
/**
 * KovaPoint In-App Broadcasts & Targeted Announcements (Available on All Tiers)
 *
 * Allows site admins across Free Core, Pro, and Enterprise editions to publish
 * dismissible announcement banners inside [kovapoint_vtu] and [kovapoint_wallet],
 * and exposes active announcements for Enterprise Sub-API / App Studio JSON endpoints.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Broadcasts {

    const OPTION_KEY = 'kovapoint_ent_broadcasts';

    /**
     * Wire core admin submenu and frontend terminal banners across all tiers.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'register_admin_menu'), 28);
        add_action('kovapoint_terminal_before_body', array(__CLASS__, 'render_frontend_banners'));
    }

    /**
     * Register "Broadcasts" submenu under KovaPoint VTU.
     */
    public static function register_admin_menu() {
        add_submenu_page(
            'kovapoint-vtu',
            __('Announcements & Broadcasts', 'kovapoint-vtu'),
            __('Announcements', 'kovapoint-vtu'),
            'manage_options',
            'kovapoint-broadcasts',
            array(__CLASS__, 'render_admin_screen')
        );
    }

    /**
     * Return all saved broadcasts.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function get_all() {
        $rows = get_option(self::OPTION_KEY, array());
        return is_array($rows) ? array_values($rows) : array();
    }

    /**
     * Return active broadcasts matching the target audience ('all', 'logged_in', 'guests').
     *
     * @param string|null $audience Override audience check.
     * @return array<int, array<string, mixed>>
     */
    public static function get_active($audience = null) {
        $is_logged = ('logged_in' === $audience) || (null === $audience && is_user_logged_in());
        $is_guest  = ('guests' === $audience) || (null === $audience && ! is_user_logged_in());

        $active = array();
        foreach (self::get_all() as $row) {
            if (empty($row['active'])) {
                continue;
            }
            $target = $row['audience'] ?? 'all';
            if ('logged_in' === $target && ! $is_logged) {
                continue;
            }
            if ('guests' === $target && ! $is_guest) {
                continue;
            }
            $active[] = $row;
        }

        return $active;
    }

    /**
     * Return active broadcasts filtered by display type ('marquee', 'popup', or 'banner').
     *
     * @param string      $display_type Announcement display type.
     * @param string|null $audience     Optional audience override.
     * @return array<int, array<string, mixed>>
     */
    public static function get_active_by_type($display_type, $audience = null) {
        $want = sanitize_key($display_type);
        $list = array();
        foreach (self::get_active($audience) as $row) {
            $row_type = sanitize_key($row['display_type'] ?? 'banner');
            if ($row_type === $want) {
                $list[] = $row;
            }
        }
        return $list;
    }

    /**
     * Normalize & sanitize announcement form fields cleanly for both create & edit.
     *
     * @param array $input Form fields.
     * @return array<string, mixed>|null Null when required title/message is empty.
     */
    protected static function normalize_payload($input) {
        $title = sanitize_text_field($input['title'] ?? '');
        $body  = sanitize_textarea_field($input['message'] ?? '');

        if ('' === $title || '' === $body) {
            return null;
        }

        $display_type = sanitize_key($input['display_type'] ?? 'marquee');
        $style        = sanitize_key($input['style'] ?? 'info');
        $audience     = sanitize_key($input['audience'] ?? 'all');

        return array(
            'display_type' => in_array($display_type, array('marquee', 'popup', 'banner'), true) ? $display_type : 'banner',
            'title'        => $title,
            'message'      => $body,
            'style'        => in_array($style, array('info', 'success', 'warning', 'promo'), true) ? $style : 'info',
            'audience'     => in_array($audience, array('all', 'logged_in', 'guests'), true) ? $audience : 'all',
            'cta_label'    => sanitize_text_field($input['cta_label'] ?? ''),
            'cta_url'      => esc_url_raw($input['cta_url'] ?? ''),
        );
    }

    /**
     * Create a new announcement (Marquee, Popup Modal, or Inline Banner).
     *
     * @param array $input Form fields.
     * @return array{success: bool, message: string}
     */
    public static function create($input) {
        $payload = self::normalize_payload($input);
        if (! $payload) {
            return array('success' => false, 'message' => __('Announcement title and message are required.', 'kovapoint-vtu'));
        }

        $rows   = self::get_all();
        $rows[] = array_merge(array('id' => 'bc_' . strtolower(wp_generate_password(8, false, false))), $payload, array(
            'active'     => true,
            'created_at' => current_time('mysql'),
        ));

        update_option(self::OPTION_KEY, array_values($rows));
        return array('success' => true, 'message' => __('Announcement published successfully.', 'kovapoint-vtu'));
    }

    /**
     * Update an existing announcement by ID.
     *
     * @param string $id    Broadcast ID.
     * @param array  $input Updated form fields.
     * @return array{success: bool, message: string}
     */
    public static function update($id, $input) {
        $id      = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $id);
        $payload = self::normalize_payload($input);
        if (! $payload) {
            return array('success' => false, 'message' => __('Announcement title and message are required.', 'kovapoint-vtu'));
        }

        $rows = self::get_all();
        $hit  = false;
        foreach ($rows as &$row) {
            if (($row['id'] ?? '') === $id) {
                $row               = array_merge($row, $payload);
                $row['updated_at'] = current_time('mysql');
                $hit               = true;
                break;
            }
        }
        unset($row);

        if (! $hit) {
            return array('success' => false, 'message' => __('Announcement not found.', 'kovapoint-vtu'));
        }

        update_option(self::OPTION_KEY, array_values($rows));
        return array('success' => true, 'message' => __('Announcement updated successfully.', 'kovapoint-vtu'));
    }

    /**
     * Toggle active state or delete a broadcast by ID.
     *
     * @param string $id     Broadcast ID.
     * @param string $action 'toggle' or 'delete'.
     * @return array{success: bool, message: string}
     */
    public static function mutate($id, $action) {
        $id   = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $id);
        $rows = self::get_all();
        $next = array();
        $hit  = false;

        foreach ($rows as $row) {
            if (($row['id'] ?? '') !== $id) {
                $next[] = $row;
                continue;
            }
            $hit = true;
            if ('toggle' === $action) {
                $row['active'] = empty($row['active']);
                $next[]        = $row;
            }
        }

        if (! $hit) {
            return array('success' => false, 'message' => __('Broadcast not found.', 'kovapoint-vtu'));
        }

        update_option(self::OPTION_KEY, array_values($next));
        $msg = ('toggle' === $action)
            ? __('Broadcast status updated.', 'kovapoint-vtu')
            : __('Broadcast deleted.', 'kovapoint-vtu');

        return array('success' => true, 'message' => $msg);
    }

    /**
     * Process POST actions when rendered inside a core or add-on admin screen.
     *
     * @return array{type: string, message: string}|null
     */
    public static function handle_post() {
        if (isset($_POST['kovapoint_ent_publish_bc']) && check_admin_referer('kovapoint_ent_bc_nonce')) {
            $res = self::create(wp_unslash($_POST));
            return array('type' => $res['success'] ? 'success' : 'error', 'message' => $res['message']);
        }

        if (isset($_POST['kovapoint_ent_edit_bc']) && check_admin_referer('kovapoint_ent_bc_edit_nonce')) {
            $res = self::update(sanitize_text_field(wp_unslash($_POST['broadcast_id'] ?? '')), wp_unslash($_POST));
            return array('type' => $res['success'] ? 'success' : 'error', 'message' => $res['message']);
        }

        if (isset($_POST['kovapoint_ent_bc_action']) && check_admin_referer('kovapoint_ent_bc_action_nonce')) {
            $res = self::mutate(
                sanitize_text_field(wp_unslash($_POST['broadcast_id'] ?? '')),
                sanitize_key($_POST['kovapoint_ent_bc_action'])
            );
            return array('type' => $res['success'] ? 'success' : 'error', 'message' => $res['message']);
        }

        return null;
    }

    /**
     * Render the reusable Broadcasts publisher & management card.
     */
    public static function render_manager_box() {
        $broadcasts = self::get_all();
        ?>
        <div style="background: #ffffff; border: 1px solid #ccd0d4; border-radius: 10px; padding: 20px; margin-bottom: 24px;">
            <h2 style="margin: 0 0 12px; font-size: 16px; color: #0f172a;"><?php echo esc_html__('In-App Broadcasts & Targeted Announcements', 'kovapoint-vtu'); ?></h2>
            <form method="post" action="" style="display: grid; gap: 12px; margin-bottom: 18px; background: #f8fafc; padding: 16px; border-radius: 8px; border: 1px solid #e2e8f0;">
                <?php wp_nonce_field('kovapoint_ent_bc_nonce'); ?>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px;">
                    <div>
                        <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('Announcement Title', 'kovapoint-vtu'); ?></label>
                        <input type="text" name="title" class="regular-text" style="width:100%;" placeholder="e.g. MTN SME 1GB Promo Live!" required />
                    </div>
                    <div>
                        <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('Display Type', 'kovapoint-vtu'); ?></label>
                        <select name="display_type" style="width:100%;">
                            <option value="marquee"><?php echo esc_html__('Marquee Ticker (Top of Quick Services)', 'kovapoint-vtu'); ?></option>
                            <option value="popup"><?php echo esc_html__('Popup Modal (Dashboard Open Alert)', 'kovapoint-vtu'); ?></option>
                            <option value="banner"><?php echo esc_html__('Inline Notice Banner', 'kovapoint-vtu'); ?></option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('Severity / Color', 'kovapoint-vtu'); ?></label>
                        <select name="style" style="width:100%;">
                            <option value="info"><?php echo esc_html__('Info (Blue)', 'kovapoint-vtu'); ?></option>
                            <option value="success"><?php echo esc_html__('Success (Green)', 'kovapoint-vtu'); ?></option>
                            <option value="warning"><?php echo esc_html__('Alert / Downtime (Amber)', 'kovapoint-vtu'); ?></option>
                            <option value="promo"><?php echo esc_html__('Promo / Launch (Purple)', 'kovapoint-vtu'); ?></option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('Target Audience', 'kovapoint-vtu'); ?></label>
                        <select name="audience" style="width:100%;">
                            <option value="all"><?php echo esc_html__('All Visitors', 'kovapoint-vtu'); ?></option>
                            <option value="logged_in"><?php echo esc_html__('Logged-in Customers Only', 'kovapoint-vtu'); ?></option>
                            <option value="guests"><?php echo esc_html__('Guests Only', 'kovapoint-vtu'); ?></option>
                        </select>
                    </div>
                </div>
                <div>
                    <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('Message Body', 'kovapoint-vtu'); ?></label>
                    <textarea name="message" rows="2" style="width:100%;" placeholder="Enter announcement text shown inside the terminal and wallet..." required></textarea>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; align-items: end;">
                    <div>
                        <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('Optional CTA Button Label', 'kovapoint-vtu'); ?></label>
                        <input type="text" name="cta_label" style="width:100%;" placeholder="e.g. Learn More" />
                    </div>
                    <div>
                        <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('Optional CTA Link URL', 'kovapoint-vtu'); ?></label>
                        <input type="url" name="cta_url" style="width:100%;" placeholder="https://..." />
                    </div>
                    <div>
                        <button type="submit" name="kovapoint_ent_publish_bc" value="1" class="button button-primary" style="background: #0f7640; border-color: #0f7640; font-weight: 700;">
                            <?php echo esc_html__('Publish Broadcast', 'kovapoint-vtu'); ?>
                        </button>
                    </div>
                </div>
            </form>

            <?php if (! empty($broadcasts)) : ?>
                <table class="wp-list-table widefat striped" style="border: 1px solid #e2e8f0;">
                    <thead>
                        <tr>
                            <th><?php echo esc_html__('Title & Message', 'kovapoint-vtu'); ?></th>
                            <th><?php echo esc_html__('Style / Audience', 'kovapoint-vtu'); ?></th>
                            <th><?php echo esc_html__('Status', 'kovapoint-vtu'); ?></th>
                            <th style="text-align: right;"><?php echo esc_html__('Actions', 'kovapoint-vtu'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($broadcasts as $bc) : ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html($bc['title']); ?></strong>
                                    <div style="font-size: 12px; color: #475569;"><?php echo esc_html($bc['message']); ?></div>
                                </td>
                                <td style="font-size: 12px;">
                                    <code><?php echo esc_html(strtoupper($bc['display_type'] ?? 'banner')); ?></code>
                                    &bull; <code><?php echo esc_html($bc['style']); ?></code>
                                    &bull; <?php echo esc_html($bc['audience']); ?>
                                </td>
                                <td>
                                    <span style="padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; background: <?php echo ! empty($bc['active']) ? '#dcfce7;color:#166534;' : '#f1f5f9;color:#475569;'; ?>">
                                        <?php echo ! empty($bc['active']) ? esc_html__('Active', 'kovapoint-vtu') : esc_html__('Paused', 'kovapoint-vtu'); ?>
                                    </span>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <button type="button"
                                            class="button button-secondary kp-bc-edit-btn"
                                            data-bc="<?php echo esc_attr(wp_json_encode($bc)); ?>"
                                            style="margin-right: 4px;">
                                        <?php echo esc_html__('Edit', 'kovapoint-vtu'); ?>
                                    </button>
                                    <form method="post" action="" style="display: inline-flex; gap: 6px;">
                                        <?php wp_nonce_field('kovapoint_ent_bc_action_nonce'); ?>
                                        <input type="hidden" name="broadcast_id" value="<?php echo esc_attr($bc['id']); ?>" />
                                        <button type="submit" name="kovapoint_ent_bc_action" value="toggle" class="button button-secondary">
                                            <?php echo ! empty($bc['active']) ? esc_html__('Pause', 'kovapoint-vtu') : esc_html__('Activate', 'kovapoint-vtu'); ?>
                                        </button>
                                        <button type="submit" name="kovapoint_ent_bc_action" value="delete" class="button button-secondary" style="color: #b91c1c;">
                                            <?php echo esc_html__('Delete', 'kovapoint-vtu'); ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- Edit Announcement Modal -->
        <div id="kp-bc-edit-modal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,0.65);z-index:99999;align-items:center;justify-content:center;padding:18px;">
            <div style="width:100%;max-width:560px;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,0.35);">
                <div style="display:flex;justify-content:space-between;align-items:center;padding:14px 20px;border-bottom:1px solid #e2e8f0;">
                    <strong style="font-size:15px;color:#0f172a;"><?php echo esc_html__('Edit Announcement', 'kovapoint-vtu'); ?></strong>
                    <button type="button" id="kp-bc-edit-close" style="background:none;border:none;font-size:22px;cursor:pointer;color:#64748b;">&times;</button>
                </div>
                <form method="post" action="" style="padding:18px 20px;display:grid;gap:12px;">
                    <?php wp_nonce_field('kovapoint_ent_bc_edit_nonce'); ?>
                    <input type="hidden" name="broadcast_id" id="kp-bc-edit-id" value="" />
                    <div>
                        <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('Announcement Title', 'kovapoint-vtu'); ?></label>
                        <input type="text" name="title" id="kp-bc-edit-title" style="width:100%;" required />
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">
                        <div>
                            <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('Display Type', 'kovapoint-vtu'); ?></label>
                            <select name="display_type" id="kp-bc-edit-type" style="width:100%;">
                                <option value="marquee"><?php echo esc_html__('Marquee Ticker', 'kovapoint-vtu'); ?></option>
                                <option value="popup"><?php echo esc_html__('Popup Modal', 'kovapoint-vtu'); ?></option>
                                <option value="banner"><?php echo esc_html__('Inline Banner', 'kovapoint-vtu'); ?></option>
                            </select>
                        </div>
                        <div>
                            <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('Severity / Color', 'kovapoint-vtu'); ?></label>
                            <select name="style" id="kp-bc-edit-style" style="width:100%;">
                                <option value="info"><?php echo esc_html__('Info (Blue)', 'kovapoint-vtu'); ?></option>
                                <option value="success"><?php echo esc_html__('Success (Green)', 'kovapoint-vtu'); ?></option>
                                <option value="warning"><?php echo esc_html__('Warning (Amber)', 'kovapoint-vtu'); ?></option>
                                <option value="promo"><?php echo esc_html__('Promo (Purple)', 'kovapoint-vtu'); ?></option>
                            </select>
                        </div>
                        <div>
                            <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('Audience', 'kovapoint-vtu'); ?></label>
                            <select name="audience" id="kp-bc-edit-audience" style="width:100%;">
                                <option value="all"><?php echo esc_html__('All Visitors', 'kovapoint-vtu'); ?></option>
                                <option value="logged_in"><?php echo esc_html__('Logged-in Only', 'kovapoint-vtu'); ?></option>
                                <option value="guests"><?php echo esc_html__('Guests Only', 'kovapoint-vtu'); ?></option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('Message Body', 'kovapoint-vtu'); ?></label>
                        <textarea name="message" id="kp-bc-edit-msg" rows="3" style="width:100%;" required></textarea>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                        <div>
                            <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('CTA Label', 'kovapoint-vtu'); ?></label>
                            <input type="text" name="cta_label" id="kp-bc-edit-ctalbl" style="width:100%;" />
                        </div>
                        <div>
                            <label style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php echo esc_html__('CTA Link URL', 'kovapoint-vtu'); ?></label>
                            <input type="url" name="cta_url" id="kp-bc-edit-ctaurl" style="width:100%;" />
                        </div>
                    </div>
                    <div style="display:flex;justify-content:flex-end;gap:8px;padding-top:4px;">
                        <button type="button" id="kp-bc-edit-cancel" class="button button-secondary"><?php echo esc_html__('Cancel', 'kovapoint-vtu'); ?></button>
                        <button type="submit" name="kovapoint_ent_edit_bc" value="1" class="button button-primary" style="background:#0f7640;border-color:#0f7640;">
                            <?php echo esc_html__('Save Changes', 'kovapoint-vtu'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php
    }

    /**
     * Render standalone WP Admin Broadcasts page.
     */
    public static function render_admin_screen() {
        if (! current_user_can('manage_options')) {
            return;
        }
        $notice = self::handle_post();
        ?>
        <div class="wrap" style="max-width: 1040px;">
            <h1 style="display: flex; align-items: center; gap: 10px; font-weight: 800; margin-bottom: 6px;">
                <span class="dashicons dashicons-megaphone" style="font-size: 26px; width: 26px; height: 26px; color: #0f7640;"></span>
                <?php echo esc_html__('In-App Broadcasts & Targeted Announcements', 'kovapoint-vtu'); ?>
            </h1>
            <p style="margin: 0 0 20px; color: #64748b; font-size: 13px;">
                <?php echo esc_html__('Publish targeted promo alerts, carrier notices, and storefront announcements across your VTU terminal and wallet for all customers.', 'kovapoint-vtu'); ?>
            </p>
            <?php if ($notice) : ?>
                <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible" style="padding: 12px 16px;">
                    <p style="margin: 0; font-weight: 600;"><?php echo esc_html($notice['message']); ?></p>
                </div>
            <?php endif; ?>
            <?php self::render_manager_box(); ?>
        </div>
        <?php
    }

    /**
     * Render scrolling Marquee announcements directly at the top of the Quick Services card.
     */
    public static function render_dashboard_marquee() {
        $items = self::get_active_by_type('marquee');
        if (empty($items)) {
            return;
        }
        $segments = array();
        foreach ($items as $bc) {
            $part = '<strong>' . esc_html($bc['title']) . ':</strong> ' . esc_html($bc['message']);
            if (! empty($bc['cta_label']) && ! empty($bc['cta_url'])) {
                $part .= ' <a href="' . esc_url($bc['cta_url']) . '" target="_blank" rel="noopener noreferrer">' . esc_html($bc['cta_label']) . ' &rarr;</a>';
            }
            $segments[] = $part;
        }
        ?>
        <div class="kpd-marquee-bar" role="region" aria-label="<?php echo esc_attr__('Site Announcement Ticker', 'kovapoint-vtu'); ?>">
            <span class="kpd-marquee-badge">&#128226; <?php echo esc_html__('Notice', 'kovapoint-vtu'); ?></span>
            <div class="kpd-marquee-viewport">
                <div class="kpd-marquee-track">
                    <span><?php echo wp_kses(implode(' &nbsp;&nbsp;&bull;&nbsp;&nbsp; ', $segments), array('strong' => array(), 'a' => array('href' => true, 'target' => true, 'rel' => true))); ?></span>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render dismissible Popup Modal announcements inside the Customer Dashboard.
     */
    public static function render_dashboard_popups() {
        $items = self::get_active_by_type('popup');
        if (empty($items)) {
            return;
        }
        wp_enqueue_script('kovapoint-portal-ui');
        ?>
        <?php foreach ($items as $bc) : ?>
            <div class="kpd-popup-overlay" id="kpd-popup-<?php echo esc_attr($bc['id']); ?>" data-popup-id="<?php echo esc_attr($bc['id']); ?>" style="display:none;">
                <div class="kpd-popup-card">
                    <span class="kpd-popup-badge kpd-pop-<?php echo esc_attr($bc['style'] ?? 'info'); ?>"><?php echo esc_html(strtoupper($bc['style'] ?? 'notice')); ?></span>
                    <h3><?php echo esc_html($bc['title']); ?></h3>
                    <p><?php echo nl2br(esc_html($bc['message'])); ?></p>
                    <div class="kpd-popup-actions">
                        <?php if (! empty($bc['cta_label']) && ! empty($bc['cta_url'])) : ?>
                            <a href="<?php echo esc_url($bc['cta_url']); ?>" target="_blank" rel="noopener noreferrer" class="kpd-btn-primary">
                                <?php echo esc_html($bc['cta_label']); ?> &rarr;
                            </a>
                        <?php endif; ?>
                        <button type="button" class="kpd-btn-secondary kpd-popup-dismiss" data-popup-id="<?php echo esc_attr($bc['id']); ?>">
                            <?php echo esc_html__('Got It / Close', 'kovapoint-vtu'); ?>
                        </button>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <?php
    }

    /**
     * Render active targeted inline banner broadcasts once at the top of a terminal/wallet container.
     */
    public static function render_frontend_banners() {
        $items = self::get_active_by_type('banner');
        if (empty($items)) {
            return;
        }
        wp_enqueue_script('kovapoint-portal-ui');

        $palettes = array(
            'info'    => array('bg' => '#eff6ff', 'bd' => '#bfdbfe', 'fg' => '#1e40af'),
            'success' => array('bg' => '#ecfdf5', 'bd' => '#a7f3d0', 'fg' => '#065f46'),
            'warning' => array('bg' => '#fffbeb', 'bd' => '#fde68a', 'fg' => '#92400e'),
            'promo'   => array('bg' => '#f5f3ff', 'bd' => '#ddd6fe', 'fg' => '#5b21b6'),
        );
        ?>
        <div class="kp-ent-broadcasts-wrap" style="padding: 12px 20px 0; display: grid; gap: 8px;">
            <?php foreach ($items as $bc) : ?>
                <?php $pal = $palettes[$bc['style']] ?? $palettes['info']; ?>
                <div class="kp-ent-broadcast-banner"
                     data-broadcast-id="<?php echo esc_attr($bc['id']); ?>"
                     style="background: <?php echo esc_attr($pal['bg']); ?>; border: 1px solid <?php echo esc_attr($pal['bd']); ?>; color: <?php echo esc_attr($pal['fg']); ?>; border-radius: 10px; padding: 10px 14px; display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; font-size: 12px; line-height: 1.45;">
                    <div>
                        <strong style="display: block; font-size: 13px; margin-bottom: 2px;"><?php echo esc_html($bc['title']); ?></strong>
                        <span><?php echo esc_html($bc['message']); ?></span>
                        <?php if (! empty($bc['cta_label']) && ! empty($bc['cta_url'])) : ?>
                            <a href="<?php echo esc_url($bc['cta_url']); ?>" target="_blank" rel="noopener noreferrer" style="margin-left: 8px; font-weight: 700; color: inherit; text-decoration: underline;">
                                <?php echo esc_html($bc['cta_label']); ?> &rarr;
                            </a>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="kp-ent-dismiss-bc" aria-label="<?php echo esc_attr__('Dismiss announcement', 'kovapoint-vtu'); ?>" style="background: none; border: none; color: inherit; font-size: 16px; line-height: 1; cursor: pointer; opacity: 0.75; padding: 0 2px;">&times;</button>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }
}
