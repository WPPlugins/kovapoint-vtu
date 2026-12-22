<?php
/**
 * KovaPoint Customer Self-Service Profile Editor ([kovapoint_profile])
 *
 * Lets logged-in customers edit their First/Last Name, Display Name, Email,
 * Phone Number, and Account Password cleanly from the User Dashboard.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Profile {

    /**
     * Wire shortcode and AJAX profile update endpoint.
     */
    public static function init() {
        add_shortcode('kovapoint_profile', array(__CLASS__, 'render_shortcode'));
        add_action('wp_ajax_kovapoint_update_profile', array(__CLASS__, 'ajax_update_profile'));
    }

    /**
     * AJAX: Save customer profile fields and optional account password change.
     */
    public static function ajax_update_profile() {
        check_ajax_referer('kovapoint_profile_nonce', 'nonce');
        if (! is_user_logged_in()) {
            wp_send_json_error(array('message' => __('Authentication required.', 'kovapoint-vtu')));
        }

        $user_id    = get_current_user_id();
        $user       = get_userdata($user_id);
        $first_name = trim(sanitize_text_field(wp_unslash($_POST['first_name'] ?? '')));
        $last_name  = trim(sanitize_text_field(wp_unslash($_POST['last_name'] ?? '')));
        $disp_name  = trim(sanitize_text_field(wp_unslash($_POST['display_name'] ?? '')));
        $email      = trim(sanitize_email(wp_unslash($_POST['user_email'] ?? '')));
        $phone      = trim(sanitize_text_field(wp_unslash($_POST['phone'] ?? '')));

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw passwords must preserve special characters cleanly.
        $cur_pass = (string) wp_unslash($_POST['current_password'] ?? '');
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw passwords must preserve special characters cleanly.
        $new_pass = (string) wp_unslash($_POST['new_password'] ?? '');
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw passwords must preserve special characters cleanly.
        $cfm_pass = (string) wp_unslash($_POST['confirm_password'] ?? '');

        if (! is_email($email)) {
            wp_send_json_error(array('message' => __('Please enter a valid email address.', 'kovapoint-vtu')));
        }

        $owner_id = email_exists($email);
        if ($owner_id && absint($owner_id) !== $user_id) {
            wp_send_json_error(array('message' => __('This email address is already linked to another account.', 'kovapoint-vtu')));
        }

        $changing_pass = ('' !== $new_pass || '' !== $cfm_pass);
        if ($changing_pass) {
            if ('' === $cur_pass || ! wp_check_password($cur_pass, $user->user_pass, $user_id)) {
                wp_send_json_error(array('message' => __('Your current password is incorrect.', 'kovapoint-vtu')));
            }
            if (strlen($new_pass) < 6) {
                wp_send_json_error(array('message' => __('New password must be at least 6 characters long.', 'kovapoint-vtu')));
            }
            if ($new_pass !== $cfm_pass) {
                wp_send_json_error(array('message' => __('New password and confirmation do not match.', 'kovapoint-vtu')));
            }
        }

        $full_fallback = trim($first_name . ' ' . $last_name);
        $update_data   = array(
            'ID'           => $user_id,
            'first_name'   => $first_name,
            'last_name'    => $last_name,
            'display_name' => $disp_name ?: ($full_fallback ?: $user->user_login),
            'user_email'   => $email,
        );

        $res = wp_update_user($update_data);
        if (is_wp_error($res)) {
            wp_send_json_error(array('message' => wp_strip_all_tags($res->get_error_message())));
        }

        update_user_meta($user_id, 'kovapoint_phone', $phone);
        update_user_meta($user_id, 'billing_phone', $phone);

        if ($changing_pass) {
            wp_set_password($new_pass, $user_id);
            wp_signon(array(
                'user_login'    => $user->user_login,
                'user_password' => $new_pass,
                'remember'      => true,
            ), is_ssl());
        }

        wp_send_json_success(array(
            'display_name' => $update_data['display_name'],
            'message'      => $changing_pass
                ? __('Profile and account password updated successfully.', 'kovapoint-vtu')
                : __('Profile updated successfully.', 'kovapoint-vtu'),
        ));
    }

    /**
     * Render [kovapoint_profile] self-service editor.
     */
    public static function render_shortcode($atts = array()) {
        $atts = shortcode_atts(array('embedded' => '0'), $atts, 'kovapoint_profile');

        if (class_exists('Kovapoint_Shortcodes')) {
            Kovapoint_Shortcodes::enqueue_wallet_assets();
        }

        if (! is_user_logged_in()) {
            return '<div class="kpd-auth-gate"><div class="kpd-auth-card"><h2>' . esc_html__('My Profile', 'kovapoint-vtu') . '</h2><p style="color:#64748b;font-size:13px;">' . esc_html__('Please sign in to edit your profile details.', 'kovapoint-vtu') . '</p><div class="kpd-auth-actions"><a href="' . esc_url(wp_login_url(get_permalink())) . '" class="kpd-btn-primary">' . esc_html__('Sign In', 'kovapoint-vtu') . ' &rarr;</a></div></div></div>';
        }

        $user_id = get_current_user_id();
        $user    = get_userdata($user_id);
        $phone   = (string) get_user_meta($user_id, 'kovapoint_phone', true);
        if ('' === $phone) {
            $phone = (string) get_user_meta($user_id, 'billing_phone', true);
        }
        $nonce   = wp_create_nonce('kovapoint_profile_nonce');
        $is_emb  = '1' === (string) $atts['embedded'];

        ob_start();
        ?>
        <div class="<?php echo $is_emb ? 'kp-profile-wrap' : 'kp-terminal kp-profile-wrap'; ?>" style="padding: <?php echo $is_emb ? '0' : '22px'; ?>;">
            <div class="kp-wallet-box" style="margin:0;">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
                    <div>
                        <div class="kp-section-label" style="margin:0;"><?php echo esc_html__('Account Profile & Contact Details', 'kovapoint-vtu'); ?></div>
                        <p style="margin:3px 0 0;font-size:12px;color:#64748b;">
                            <?php
                            /* translators: 1: value 1, 2: value 2 (Username: @%1$s • Member since %2$s) */
                            printf(esc_html__('Username: @%1$s • Member since %2$s', 'kovapoint-vtu'), esc_html($user->user_login), esc_html(date_i18n('M Y', strtotime($user->user_registered)))); ?>
                        </p>
                    </div>
                    <span class="kp-status-badge success"><?php echo esc_html__('Verified WP Account', 'kovapoint-vtu'); ?></span>
                </div>

                <div id="kp-profile-notice" class="kp-notice" style="display:none;margin-bottom:14px;"></div>

                <form id="kp-profile-form" data-ajax-url="<?php echo esc_attr(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr($nonce); ?>" style="display:grid;gap:14px;">
                    <div class="kp-sec-grid">
                        <div>
                            <label class="kp-field-label" for="kp-prof-first"><?php echo esc_html__('First Name', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kp-prof-first" class="kp-input" value="<?php echo esc_attr($user->first_name); ?>" placeholder="Chinedu" />
                        </div>
                        <div>
                            <label class="kp-field-label" for="kp-prof-last"><?php echo esc_html__('Last Name', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kp-prof-last" class="kp-input" value="<?php echo esc_attr($user->last_name); ?>" placeholder="Okafor" />
                        </div>
                    </div>

                    <div class="kp-sec-grid">
                        <div>
                            <label class="kp-field-label" for="kp-prof-display"><?php echo esc_html__('Display Name', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kp-prof-display" class="kp-input" value="<?php echo esc_attr($user->display_name); ?>" required />
                        </div>
                        <div>
                            <label class="kp-field-label" for="kp-prof-phone"><?php echo esc_html__('Phone Number', 'kovapoint-vtu'); ?></label>
                            <input type="tel" id="kp-prof-phone" class="kp-input" value="<?php echo esc_attr($phone); ?>" placeholder="08031234567" />
                        </div>
                    </div>

                    <div>
                        <label class="kp-field-label" for="kp-prof-email"><?php echo esc_html__('Email Address', 'kovapoint-vtu'); ?></label>
                        <input type="email" id="kp-prof-email" class="kp-input" value="<?php echo esc_attr($user->user_email); ?>" required />
                    </div>

                    <div style="border-top:1px solid #e2e8f0;padding-top:14px;display:grid;gap:12px;">
                        <div class="kp-section-label" style="margin:0;"><?php echo esc_html__('Change Account Password (Optional)', 'kovapoint-vtu'); ?></div>
                        <div class="kp-sec-grid">
                            <div>
                                <label class="kp-field-label" for="kp-prof-curpw"><?php echo esc_html__('Current Password', 'kovapoint-vtu'); ?></label>
                                <?php Kovapoint_Auth::render_password_input('kp-prof-curpw', 'current_password', array('autocomplete' => 'current-password', 'placeholder' => 'Required only to change password')); ?>
                            </div>
                            <div>
                                <label class="kp-field-label" for="kp-prof-newpw"><?php echo esc_html__('New Password (Min 6 chars)', 'kovapoint-vtu'); ?></label>
                                <?php Kovapoint_Auth::render_password_input('kp-prof-newpw', 'new_password', array('autocomplete' => 'new-password', 'placeholder' => 'Leave blank to keep current')); ?>
                            </div>
                        </div>
                        <div>
                            <label class="kp-field-label" for="kp-prof-cfmpw"><?php echo esc_html__('Confirm New Password', 'kovapoint-vtu'); ?></label>
                            <?php Kovapoint_Auth::render_password_input('kp-prof-cfmpw', 'confirm_password', array('autocomplete' => 'new-password', 'placeholder' => 'Re-enter new password')); ?>
                        </div>
                    </div>

                    <button type="submit" id="kp-prof-save-btn" class="kp-action-btn" style="margin-top:4px;">
                        <?php echo esc_html__('Save Profile Changes', 'kovapoint-vtu'); ?>
                    </button>
                </form>
                <?php
                Kovapoint_Auth::render_password_toggle_script();
                wp_enqueue_script('kovapoint-portal-ui');
                ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}
