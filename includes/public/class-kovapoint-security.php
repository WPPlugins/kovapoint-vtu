<?php
/**
 * KovaPoint Customer Security Settings ([kovapoint_security])
 *
 * Houses 4-digit Transaction Security PIN management and Email Two-Factor
 * Authentication (Email 2FA) setup & login OTP challenges outside the Wallet
 * funding screen so Wallet remains dedicated purely to funding gateways.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Security {

    const META_EMAIL_2FA = 'kovapoint_email_2fa_enabled';

    /**
     * Wire shortcode and AJAX handlers.
     */
    public static function init() {
        add_shortcode('kovapoint_security', array(__CLASS__, 'render_shortcode'));
        add_action('wp_ajax_kovapoint_2fa_send_code', array(__CLASS__, 'ajax_send_setup_code'));
        add_action('wp_ajax_kovapoint_2fa_confirm', array(__CLASS__, 'ajax_confirm_toggle'));
    }

    /**
     * Return whether a WordPress user has activated Email 2FA.
     *
     * @param int $user_id WordPress User ID.
     * @return bool
     */
    public static function is_email_2fa_enabled($user_id) {
        return '1' === (string) get_user_meta(absint($user_id), self::META_EMAIL_2FA, true);
    }

    /**
     * Issue a 6-digit Email 2FA challenge for login verification.
     *
     * @param int    $user_id  WordPress User ID.
     * @param bool   $remember Keep signed in.
     * @param string $redirect Target redirect URL after verification.
     * @return array{success: bool, token?: string, message: string}
     */
    public static function issue_login_challenge($user_id, $remember = true, $redirect = '') {
        $user = get_userdata(absint($user_id));
        if (! $user || empty($user->user_email)) {
            return array('success' => false, 'message' => __('No email address found on your account for 2FA.', 'kovapoint-vtu'));
        }

        $code  = str_pad((string) wp_rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $token = wp_generate_password(32, false, false);

        set_transient('kovapoint_2fa_login_' . $token, array(
            'user_id'  => $user->ID,
            'remember' => (bool) $remember,
            'redirect' => $redirect,
            'hash'     => wp_hash_password($code),
            'attempts' => 0,
            'expires'  => time() + 600,
        ), 600);

        $biz_name = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        /* translators: 1: value 1, 2: value 2 ([%1$s] Your Login Verification Code: %2$s) */
        $subject  = sprintf(__('[%1$s] Your Login Verification Code: %2$s', 'kovapoint-vtu'), $biz_name, $code);
        $body     = sprintf(
            /* translators: 1: value 1, 2: value 2, 3: value 3 (Hello %1$s,  Your 6-digit Email Two-Factor Authentication code...) */
            __("Hello %1\$s,\n\nYour 6-digit Email Two-Factor Authentication code to sign in to %2\$s is:\n\n%3\$s\n\nThis code expires in 10 minutes. If you did not attempt to log in, please change your password immediately.", 'kovapoint-vtu'),
            $user->display_name ?: $user->user_login,
            $biz_name,
            $code
        );

        wp_mail($user->user_email, $subject, $body);

        return array(
            'success' => true,
            'token'   => $token,
            /* translators: %s: value (A 6-digit verification code has been sent to %s.) */
            'message' => sprintf(__('A 6-digit verification code has been sent to %s.', 'kovapoint-vtu'), self::mask_email($user->user_email)),
        );
    }

    /**
     * Verify a submitted 6-digit Email 2FA code for an active login challenge.
     *
     * @param string $token Challenge token.
     * @param string $code  6-digit code entered by user.
     * @return array{success: bool, user_id?: int, remember?: bool, redirect?: string, expired?: bool, message?: string}
     */
    public static function verify_login_challenge($token, $code) {
        $token = preg_replace('/[^A-Za-z0-9]/', '', (string) $token);
        $code  = preg_replace('/\D/', '', (string) $code);
        $key   = 'kovapoint_2fa_login_' . $token;
        $data  = $token ? get_transient($key) : false;

        if (! is_array($data) || time() > (int) ($data['expires'] ?? 0)) {
            if ($token) {
                delete_transient($key);
            }
            return array(
                'success' => false,
                'expired' => true,
                'message' => __('Your verification session expired. Please sign in again.', 'kovapoint-vtu'),
            );
        }

        if (6 !== strlen($code)) {
            return array(
                'success' => false,
                'message' => __('Please enter the 6-digit verification code sent to your email.', 'kovapoint-vtu'),
            );
        }

        if (wp_check_password($code, (string) ($data['hash'] ?? ''))) {
            delete_transient($key);
            return array(
                'success'  => true,
                'user_id'  => absint($data['user_id']),
                'remember' => ! empty($data['remember']),
                'redirect' => (string) ($data['redirect'] ?? ''),
            );
        }

        $data['attempts'] = (int) ($data['attempts'] ?? 0) + 1;
        if ($data['attempts'] >= 5) {
            delete_transient($key);
            return array(
                'success' => false,
                'expired' => true,
                'message' => __('Too many incorrect 2FA attempts. Please sign in again.', 'kovapoint-vtu'),
            );
        }

        $ttl = max(30, (int) ($data['expires'] ?? time()) - time());
        set_transient($key, $data, $ttl);

        return array(
            'success' => false,
            /* translators: %d: count/number (Incorrect verification code (%d attempt(s) remaining).) */
            'message' => sprintf(__('Incorrect verification code (%d attempt(s) remaining).', 'kovapoint-vtu'), 5 - $data['attempts']),
        );
    }

    /**
     * AJAX: Send 6-digit Email OTP to enable or disable Email 2FA.
     */
    public static function ajax_send_setup_code() {
        check_ajax_referer('kovapoint_security_nonce', 'nonce');
        if (! is_user_logged_in()) {
            wp_send_json_error(array('message' => __('Authentication required.', 'kovapoint-vtu')));
        }

        $user_id = get_current_user_id();
        $user    = get_userdata($user_id);
        if (! $user || empty($user->user_email)) {
            wp_send_json_error(array('message' => __('No email address found on your account.', 'kovapoint-vtu')));
        }

        $cd_key = 'kovapoint_2fa_cd_' . $user_id;
        if (get_transient($cd_key)) {
            wp_send_json_error(array('message' => __('Please wait 60 seconds before requesting another verification code.', 'kovapoint-vtu')));
        }

        $intent = self::is_email_2fa_enabled($user_id) ? 'disable' : 'enable';
        $code   = str_pad((string) wp_rand(0, 999999), 6, '0', STR_PAD_LEFT);

        set_transient('kovapoint_2fa_setup_' . $user_id, array(
            'hash'     => wp_hash_password($code),
            'intent'   => $intent,
            'attempts' => 0,
            'expires'  => time() + 600,
        ), 600);
        set_transient($cd_key, '1', 60);

        $biz_name = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        $action_lbl = 'enable' === $intent ? __('Enable Email 2FA', 'kovapoint-vtu') : __('Disable Email 2FA', 'kovapoint-vtu');
        /* translators: 1: value 1, 2: value 2, 3: value 3 ([%1$s] %2$s Verification Code: %3$s) */
        $subject  = sprintf(__('[%1$s] %2$s Verification Code: %3$s', 'kovapoint-vtu'), $biz_name, $action_lbl, $code);
        $body     = sprintf(
            /* translators: 1: value 1, 2: value 2, 3: value 3, 4: value 4 (Hello %1$s,  Your 6-digit verification code to %2$s on %3$s is...) */
            __("Hello %1\$s,\n\nYour 6-digit verification code to %2\$s on %3\$s is:\n\n%4\$s\n\nThis code expires in 10 minutes.", 'kovapoint-vtu'),
            $user->display_name ?: $user->user_login,
            strtolower($action_lbl),
            $biz_name,
            $code
        );

        $sent = wp_mail($user->user_email, $subject, $body);
        if (! $sent) {
            wp_send_json_error(array('message' => __('Email dispatch failed on this server. Verify WordPress mail delivery.', 'kovapoint-vtu')));
        }

        wp_send_json_success(array(
            'intent'  => $intent,
            /* translators: %s: value (Verification code sent to %s. Enter the 6-digit code below to ...) */
            'message' => sprintf(__('Verification code sent to %s. Enter the 6-digit code below to confirm.', 'kovapoint-vtu'), self::mask_email($user->user_email)),
        ));
    }

    /**
     * AJAX: Verify 6-digit Email OTP and toggle Email 2FA state.
     */
    public static function ajax_confirm_toggle() {
        check_ajax_referer('kovapoint_security_nonce', 'nonce');
        if (! is_user_logged_in()) {
            wp_send_json_error(array('message' => __('Authentication required.', 'kovapoint-vtu')));
        }

        $user_id = get_current_user_id();
        $code    = preg_replace('/\D/', '', sanitize_text_field(wp_unslash($_POST['code'] ?? '')));
        $key     = 'kovapoint_2fa_setup_' . $user_id;
        $data    = get_transient($key);

        if (! is_array($data) || time() > (int) ($data['expires'] ?? 0)) {
            delete_transient($key);
            wp_send_json_error(array('message' => __('Verification code expired. Click Send Verification Code again.', 'kovapoint-vtu')));
        }

        if (6 !== strlen($code)) {
            wp_send_json_error(array('message' => __('Enter the full 6-digit code sent to your email.', 'kovapoint-vtu')));
        }

        if (! wp_check_password($code, (string) ($data['hash'] ?? ''))) {
            $data['attempts'] = (int) ($data['attempts'] ?? 0) + 1;
            if ($data['attempts'] >= 5) {
                delete_transient($key);
                wp_send_json_error(array('message' => __('Too many failed attempts. Request a new code.', 'kovapoint-vtu')));
            }
            set_transient($key, $data, max(30, (int) ($data['expires'] ?? time()) - time()));
            wp_send_json_error(array('message' => __('Invalid verification code.', 'kovapoint-vtu')));
        }

        delete_transient($key);
        $enable = ('enable' === ($data['intent'] ?? 'enable'));
        update_user_meta($user_id, self::META_EMAIL_2FA, $enable ? '1' : '0');

        wp_send_json_success(array(
            'enabled' => $enable,
            'message' => $enable
                ? __('Email Two-Factor Authentication is now ACTIVE on your account.', 'kovapoint-vtu')
                : __('Email Two-Factor Authentication has been disabled.', 'kovapoint-vtu'),
        ));
    }

    /**
     * Render [kovapoint_security] panel with 4-Digit Transaction PIN & Email 2FA controls.
     */
    public static function render_shortcode($atts = array()) {
        $atts = shortcode_atts(array(
            'embedded' => '0',
        ), $atts, 'kovapoint_security');

        if (class_exists('Kovapoint_Shortcodes')) {
            Kovapoint_Shortcodes::enqueue_wallet_assets();
        }

        if (! is_user_logged_in()) {
            return '<div class="kpd-auth-gate"><div class="kpd-auth-card"><h2>' . esc_html__('Security Settings', 'kovapoint-vtu') . '</h2><p style="color:#64748b;font-size:13px;">' . esc_html__('Please sign in to manage your transaction PIN and Email 2FA.', 'kovapoint-vtu') . '</p><div class="kpd-auth-actions"><a href="' . esc_url(wp_login_url(get_permalink())) . '" class="kpd-btn-primary">' . esc_html__('Sign In', 'kovapoint-vtu') . ' &rarr;</a></div></div></div>';
        }

        $user_id   = get_current_user_id();
        $user      = get_userdata($user_id);
        $wallet    = function_exists('kovapoint_wallet') ? kovapoint_wallet()->get_wallet($user_id) : null;
        $has_pin   = $wallet && ! empty($wallet->pin_hash);
        $has_2fa   = self::is_email_2fa_enabled($user_id);
        $sec_nonce = wp_create_nonce('kovapoint_security_nonce');
        $is_emb    = '1' === (string) $atts['embedded'];

        ob_start();
        ?>
        <div id="kp-security-wrap" data-ajax-url="<?php echo esc_attr(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr($sec_nonce); ?>" class="<?php echo $is_emb ? 'kp-security-wrap' : 'kp-terminal kp-security-wrap'; ?>" style="padding: <?php echo $is_emb ? '0' : '22px'; ?>;">
            <div class="kp-sec-grid">
                <!-- Card 1: 4-Digit Transaction PIN -->
                <div class="kp-wallet-box" style="margin:0;">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;">
                        <div>
                            <div class="kp-section-label" style="margin:0;"><?php echo esc_html__('Transaction Security PIN', 'kovapoint-vtu'); ?></div>
                            <p style="margin:3px 0 0;font-size:12px;color:#64748b;"><?php echo esc_html__('Required to authorize airtime, data, bill payments & wallet transfers.', 'kovapoint-vtu'); ?></p>
                        </div>
                        <span id="kp-pin-status-badge" class="kp-status-badge <?php echo $has_pin ? 'success' : 'pending'; ?>">
                            <?php echo $has_pin ? esc_html__('PIN Active', 'kovapoint-vtu') : esc_html__('PIN Not Set', 'kovapoint-vtu'); ?>
                        </span>
                    </div>

                    <div id="kp-pin-save-notice" class="kp-notice" style="display:none;margin-bottom:12px;"></div>

                    <form id="kp-wallet-pin-form" style="display:grid;gap:12px;">
                        <div id="kp-cur-pin-wrap" style="<?php echo $has_pin ? '' : 'display:none;'; ?>">
                            <label class="kp-field-label" for="kp-cur-pin"><?php echo esc_html__('Current 4-Digit PIN', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kp-cur-pin" name="kovapoint_wallet_cur_pin" class="kp-input kp-pin-masked" maxlength="4" inputmode="numeric" pattern="[0-9]{4}" autocomplete="one-time-code" placeholder="••••" data-kovapoint-unreadonly="1" readonly <?php echo $has_pin ? 'required' : ''; ?> />
                        </div>
                        <div>
                            <label class="kp-field-label" for="kp-new-pin"><?php echo esc_html__('New 4-Digit PIN', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kp-new-pin" name="kovapoint_wallet_new_pin" class="kp-input kp-pin-masked" maxlength="4" inputmode="numeric" pattern="[0-9]{4}" autocomplete="one-time-code" placeholder="••••" data-kovapoint-unreadonly="1" readonly required />
                        </div>
                        <div>
                            <label class="kp-field-label" for="kp-cfm-pin"><?php echo esc_html__('Confirm 4-Digit PIN', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kp-cfm-pin" name="kovapoint_wallet_cfm_pin" class="kp-input kp-pin-masked" maxlength="4" inputmode="numeric" pattern="[0-9]{4}" autocomplete="one-time-code" placeholder="••••" data-kovapoint-unreadonly="1" readonly required />
                        </div>
                        <button type="submit" id="kp-pin-save-btn" class="kp-action-btn" style="margin-top:4px;">
                            <?php echo $has_pin ? esc_html__('Verify PIN & Send Email Code', 'kovapoint-vtu') : esc_html__('Save 4-Digit PIN', 'kovapoint-vtu'); ?>
                        </button>
                    </form>

                    <form id="kp-pin-confirm-form" style="display:none;gap:10px;border-top:1px solid #e2e8f0;padding-top:12px;margin-top:12px;">
                        <div>
                            <label class="kp-field-label" for="kp-pin-email-code"><?php echo esc_html__('6-Digit Email Confirmation Code', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kp-pin-email-code" class="kp-input" maxlength="6" inputmode="numeric" pattern="[0-9]{6}" placeholder="123456" autocomplete="one-time-code" required />
                        </div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <button type="submit" id="kp-pin-confirm-btn" class="kp-action-btn" style="margin:0;flex:1;">
                                <?php echo esc_html__('Confirm Code & Change PIN', 'kovapoint-vtu'); ?>
                            </button>
                            <button type="button" id="kp-pin-confirm-cancel" class="button" style="background:#f1f5f9;border:1px solid #cbd5e1;color:#334155;border-radius:10px;padding:10px 14px;font-weight:600;cursor:pointer;">
                                <?php echo esc_html__('Cancel', 'kovapoint-vtu'); ?>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Card 2: Email Two-Factor Authentication (Email 2FA) -->
                <div class="kp-wallet-box" style="margin:0;">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;">
                        <div>
                            <div class="kp-section-label" style="margin:0;"><?php echo esc_html__('Email Two-Factor Authentication (2FA)', 'kovapoint-vtu'); ?></div>
                            <p style="margin:3px 0 0;font-size:12px;color:#64748b;">
                                <?php
                                /* translators: %s: value (Protect sign-ins with a one-time 6-digit OTP sent to %s.) */
                                printf(esc_html__('Protect sign-ins with a one-time 6-digit OTP sent to %s.', 'kovapoint-vtu'), esc_html($user->user_email)); ?>
                            </p>
                        </div>
                        <span id="kp-2fa-status-badge" class="kp-status-badge <?php echo $has_2fa ? 'success' : 'pending'; ?>">
                            <?php echo $has_2fa ? esc_html__('2FA Active', 'kovapoint-vtu') : esc_html__('Disabled', 'kovapoint-vtu'); ?>
                        </span>
                    </div>

                    <div id="kp-2fa-notice" class="kp-notice" style="display:none;margin-bottom:12px;"></div>

                    <div style="display:grid;gap:12px;">
                        <button type="button" id="kp-2fa-send-btn" class="kp-action-btn" style="margin:0;background:<?php echo $has_2fa ? '#b91c1c' : '#0f7640'; ?>;">
                            <?php echo $has_2fa ? esc_html__('Send Code to Disable Email 2FA', 'kovapoint-vtu') : esc_html__('Send Code to Enable Email 2FA', 'kovapoint-vtu'); ?>
                        </button>

                        <form id="kp-2fa-confirm-form" style="display:none;gap:10px;border-top:1px solid #e2e8f0;padding-top:12px;">
                            <div>
                                <label class="kp-field-label" for="kp-2fa-code"><?php echo esc_html__('6-Digit Email Verification Code', 'kovapoint-vtu'); ?></label>
                                <input type="text" id="kp-2fa-code" class="kp-input" maxlength="6" inputmode="numeric" pattern="[0-9]{6}" placeholder="123456" autocomplete="one-time-code" required />
                            </div>
                            <button type="submit" id="kp-2fa-confirm-btn" class="kp-action-btn" style="margin:0;">
                                <?php echo esc_html__('Verify Code & Update 2FA', 'kovapoint-vtu'); ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <?php
        wp_enqueue_script('kovapoint-portal-ui');
        return ob_get_clean();
    }

    /**
     * Mask email address cleanly for OTP notices.
     */
    public static function mask_email($email) {
        $parts = explode('@', (string) $email, 2);
        if (count($parts) !== 2) {
            return (string) $email;
        }
        $local = $parts[0];
        $keep  = min(2, strlen($local));
        return substr($local, 0, $keep) . str_repeat('*', max(2, strlen($local) - $keep)) . '@' . $parts[1];
    }
}
