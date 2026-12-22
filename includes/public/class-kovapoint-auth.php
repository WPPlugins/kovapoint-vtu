<?php
/**
 * White-Labeled WordPress Core Authentication ([kovapoint_login] & [kovapoint_register])
 *
 * Tied directly to native WordPress wp_users via wp_signon() and wp_insert_user(),
 * ensuring registered users appear immediately in WP Admin -> Users and receive
 * wallets & affiliate attribution automatically.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Auth {

    protected static $auth_error = '';
    protected static $auth_notice = '';
    protected static $auth_old = array();
    protected static $auth_2fa_token = '';
    protected static $auth_reset_done = false;
    protected static $reg_start_step = 1;

    /**
     * Wire shortcodes, form handlers on template_redirect (before output), and URL filters.
     */
    public static function init() {
        add_shortcode('kovapoint_login', array(__CLASS__, 'render_login'));
        add_shortcode('kovapoint_register', array(__CLASS__, 'render_register'));
        add_shortcode('kovapoint_lost_password', array(__CLASS__, 'render_lost_password'));

        add_action('template_redirect', array(__CLASS__, 'handle_post_requests'), 5);
        add_filter('login_url', array(__CLASS__, 'filter_login_url'), 20, 3);
        add_filter('register_url', array(__CLASS__, 'filter_register_url'), 20);
        add_filter('lostpassword_url', array(__CLASS__, 'filter_lostpassword_url'), 20, 2);
        add_filter('retrieve_password_message', array(__CLASS__, 'filter_reset_email_link'), 20, 4);
    }

    /**
     * Return true when the site owner chose KovaPoint branded auth pages over legacy wp-login.php.
     */
    public static function is_branded_auth_enabled() {
        return 'legacy' !== (string) get_option('kovapoint_auth_mode', 'branded');
    }

    /**
     * Resolve published Login page permalink or fallback to native wp-login.php.
     */
    public static function get_login_url($redirect = '') {
        if (! self::is_branded_auth_enabled()) {
            return wp_login_url($redirect);
        }
        $id  = absint(get_option('kovapoint_login_page_id', 0));
        $url = ($id && 'publish' === get_post_status($id)) ? get_permalink($id) : wp_login_url();
        if (! empty($redirect) && $id && 'publish' === get_post_status($id)) {
            $url = add_query_arg('redirect_to', rawurlencode($redirect), $url);
        }
        return $url;
    }

    /**
     * Resolve published Register page permalink.
     */
    public static function get_register_url() {
        static $resolving = false;
        $id = absint(get_option('kovapoint_register_page_id', 0));
        if (self::is_branded_auth_enabled() && $id && 'publish' === get_post_status($id)) {
            return get_permalink($id);
        }
        if ($resolving) {
            return wp_login_url();
        }
        $resolving = true;
        $url       = wp_registration_url();
        $resolving = false;
        return $url;
    }

    /**
     * Resolve published Password Reset page permalink or fallback to wp_lostpassword_url().
     */
    public static function get_lostpassword_url() {
        static $resolving = false;
        $id = absint(get_option('kovapoint_lostpassword_page_id', 0));
        if (self::is_branded_auth_enabled() && $id && 'publish' === get_post_status($id)) {
            return get_permalink($id);
        }
        if ($resolving) {
            return wp_login_url();
        }
        $resolving = true;
        $url       = wp_lostpassword_url();
        $resolving = false;
        return $url;
    }

    /**
     * Route non-admin login_url calls cleanly to the branded /login/ page when enabled & published.
     */
    public static function filter_login_url($login_url, $redirect = '', $force_reauth = false) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Explicit query flag allowing admin fallback login.
        if (! self::is_branded_auth_enabled() || is_admin() || false !== strpos((string) $redirect, 'wp-admin') || ! empty($_GET['wp_admin_login'])) {
            return $login_url;
        }
        $id = absint(get_option('kovapoint_login_page_id', 0));
        if (! $id || 'publish' !== get_post_status($id)) {
            return $login_url;
        }
        $branded = get_permalink($id);
        if (! empty($redirect)) {
            $branded = add_query_arg('redirect_to', rawurlencode($redirect), $branded);
        }
        return $branded;
    }

    /**
     * Route registration links cleanly to the branded /register/ page when enabled & published.
     */
    public static function filter_register_url($url) {
        if (! self::is_branded_auth_enabled() || is_admin()) {
            return $url;
        }
        $id = absint(get_option('kovapoint_register_page_id', 0));
        return ($id && 'publish' === get_post_status($id)) ? get_permalink($id) : $url;
    }

    /**
     * Route password reset links cleanly to branded /reset-password/ page when enabled & published.
     */
    public static function filter_lostpassword_url($url, $redirect = '') {
        if (! self::is_branded_auth_enabled() || is_admin()) {
            return $url;
        }
        $id = absint(get_option('kovapoint_lostpassword_page_id', 0));
        return ($id && 'publish' === get_post_status($id)) ? get_permalink($id) : $url;
    }

    /**
     * Point emailed WordPress password-reset links to the branded /reset-password/ page when enabled.
     */
    public static function filter_reset_email_link($message, $key, $user_login, $user_data) {
        if (! self::is_branded_auth_enabled()) {
            return $message;
        }
        $id = absint(get_option('kovapoint_lostpassword_page_id', 0));
        if (! $id || 'publish' !== get_post_status($id)) {
            return $message;
        }
        $branded_link = add_query_arg(array(
            'action' => 'rp',
            'key'    => rawurlencode((string) $key),
            'login'  => rawurlencode((string) $user_login),
        ), get_permalink($id));

        return preg_replace(
            '#https?://[^\s>]+wp-login\.php\?action=rp[^\s>]+#i',
            esc_url_raw($branded_link),
            (string) $message
        );
    }

    /**
     * Process login & registration POST submissions cleanly before headers are sent.
     */
    public static function handle_post_requests() {
        $req_method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : '';
        if ('POST' !== $req_method || wp_doing_ajax()) {
            return;
        }

        $action = isset($_POST['kovapoint_auth_action']) ? sanitize_key(wp_unslash($_POST['kovapoint_auth_action'])) : '';
        if (! in_array($action, array('login', 'verify_2fa', 'register', 'lostpassword', 'resetpass'), true)) {
            return;
        }

        $dash_url = class_exists('Kovapoint_Dashboard') ? Kovapoint_Dashboard::get_dashboard_url() : home_url('/dashboard/');

        if ('login' === $action) {
            if (! isset($_POST['_kovapoint_auth_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kovapoint_auth_nonce'])), 'kovapoint_auth_login')) {
                self::flash_error('Security check failed. Please refresh and try again.');
                return;
            }

            $ident    = trim(sanitize_text_field(wp_unslash($_POST['user_login'] ?? '')));
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must preserve special characters cleanly.
            $pass     = (string) wp_unslash($_POST['user_pass'] ?? '');
            $remember = ! empty($_POST['rememberme']);

            if ('' === $ident || '' === $pass) {
                self::flash_error(__('Please enter your username or email and password.', 'kovapoint-vtu'));
                return;
            }

            // Allow seamless login via Email OR Username
            if (is_email($ident)) {
                $by_email = get_user_by('email', $ident);
                if ($by_email) {
                    $ident = $by_email->user_login;
                }
            }

            $user = wp_authenticate($ident, $pass);

            if (is_wp_error($user)) {
                self::flash_error(wp_strip_all_tags($user->get_error_message()));
                return;
            }

            $req_redirect = ! empty($_POST['redirect_to']) ? esc_url_raw(wp_unslash($_POST['redirect_to'])) : '';
            $target       = (! empty($req_redirect) && false === strpos($req_redirect, 'wp-admin'))
                ? wp_validate_redirect($req_redirect, $dash_url)
                : (user_can($user, 'manage_options') ? admin_url('admin.php?page=kovapoint-vtu') : $dash_url);

            if (class_exists('Kovapoint_Security') && Kovapoint_Security::is_email_2fa_enabled($user->ID)) {
                $challenge = Kovapoint_Security::issue_login_challenge($user->ID, $remember, $target);
                if (empty($challenge['success'])) {
                    self::flash_error($challenge['message']);
                    return;
                }
                self::$auth_2fa_token = $challenge['token'];
                self::$auth_notice    = $challenge['message'];
                return;
            }

            $signed = wp_signon(array(
                'user_login'    => $ident,
                'user_password' => $pass,
                'remember'      => $remember,
            ), is_ssl());

            if (is_wp_error($signed)) {
                self::flash_error(wp_strip_all_tags($signed->get_error_message()));
                return;
            }

            wp_safe_redirect($target);
            exit;
        }

        if ('verify_2fa' === $action) {
            if (! isset($_POST['_kovapoint_auth_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kovapoint_auth_nonce'])), 'kovapoint_auth_2fa')) {
                self::flash_error('Security check failed. Please sign in again.');
                return;
            }

            $token = sanitize_text_field(wp_unslash($_POST['kovapoint_2fa_token'] ?? ''));
            $code  = sanitize_text_field(wp_unslash($_POST['kovapoint_2fa_code'] ?? ''));
            $res   = class_exists('Kovapoint_Security') ? Kovapoint_Security::verify_login_challenge($token, $code) : array('success' => false, 'message' => '2FA module unavailable.');

            if (empty($res['success'])) {
                self::flash_error($res['message'] ?? 'Verification failed.');
                if (empty($res['expired'])) {
                    self::$auth_2fa_token = $token;
                }
                return;
            }

            $uid = absint($res['user_id']);
            wp_set_current_user($uid);
            wp_set_auth_cookie($uid, ! empty($res['remember']), is_ssl());

            wp_safe_redirect(! empty($res['redirect']) ? $res['redirect'] : $dash_url);
            exit;
        }

        if ('register' === $action) {
            if (! isset($_POST['_kovapoint_auth_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kovapoint_auth_nonce'])), 'kovapoint_auth_register')) {
                self::flash_error('Security check failed. Please refresh and try again.');
                return;
            }

            $full_name = trim(sanitize_text_field(wp_unslash($_POST['full_name'] ?? '')));
            $username  = sanitize_user(trim(sanitize_text_field(wp_unslash($_POST['username'] ?? ''))), true);
            $email     = trim(sanitize_email(wp_unslash($_POST['email'] ?? '')));
            $phone     = trim(sanitize_text_field(wp_unslash($_POST['phone'] ?? '')));
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must preserve special characters cleanly.
            $pass      = (string) wp_unslash($_POST['password'] ?? '');
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must preserve special characters cleanly.
            $pass_conf = (string) wp_unslash($_POST['password_confirm'] ?? '');
            $tx_pin    = trim(sanitize_text_field(wp_unslash($_POST['transaction_pin'] ?? '')));
            $tx_pin2   = trim(sanitize_text_field(wp_unslash($_POST['transaction_pin_confirm'] ?? '')));

            self::set_old(array(
                'full_name' => $full_name,
                'username'  => $username,
                'email'     => $email,
                'phone'     => $phone,
            ));

            if (strlen($username) < 3) {
                self::flash_error(__('Username must be at least 3 valid characters.', 'kovapoint-vtu'));
                return;
            }
            if (! is_email($email)) {
                self::flash_error(__('Please enter a valid email address.', 'kovapoint-vtu'));
                return;
            }
            if (strlen($pass) < 6) {
                self::flash_error(__('Password must be at least 6 characters long.', 'kovapoint-vtu'));
                return;
            }
            if ($pass !== $pass_conf) {
                self::flash_error(__('Passwords do not match.', 'kovapoint-vtu'));
                return;
            }
            if (username_exists($username)) {
                self::flash_error(__('This username is already taken. Please choose another.', 'kovapoint-vtu'));
                return;
            }
            if (email_exists($email)) {
                self::flash_error(__('An account with this email already exists. Please log in instead.', 'kovapoint-vtu'));
                return;
            }
            if ($tx_pin !== $tx_pin2) {
                self::$reg_start_step = 2;
                self::flash_error(__('Transaction PIN and confirmation PIN do not match.', 'kovapoint-vtu'));
                return;
            }
            if (function_exists('kovapoint_wallet')) {
                $pin_check = kovapoint_wallet()->validate_pin_format($tx_pin);
                if (empty($pin_check['success'])) {
                    self::$reg_start_step = 2;
                    self::flash_error($pin_check['message']);
                    return;
                }
            } elseif (! preg_match('/^[0-9]{4}$/', $tx_pin)) {
                self::$reg_start_step = 2;
                self::flash_error(__('Transaction PIN must be exactly 4 numeric digits.', 'kovapoint-vtu'));
                return;
            }

            $parts      = preg_split('/\s+/', $full_name, 2);
            $first_name = $parts[0] ?? $username;
            $last_name  = $parts[1] ?? '';

            $user_id = wp_insert_user(array(
                'user_login'   => $username,
                'user_email'   => $email,
                'user_pass'    => $pass,
                'display_name' => $full_name ?: $username,
                'first_name'   => $first_name,
                'last_name'    => $last_name,
                'role'         => 'subscriber',
            ));

            if (is_wp_error($user_id)) {
                self::flash_error($user_id->get_error_message());
                return;
            }

            if ('' !== $phone) {
                update_user_meta($user_id, 'kovapoint_phone', $phone);
                update_user_meta($user_id, 'billing_phone', $phone);
            }

            // Provision wallet & save initial 4-digit Transaction Security PIN
            if (function_exists('kovapoint_wallet')) {
                kovapoint_wallet()->set_pin($user_id, $tx_pin);
            }

            wp_signon(array(
                'user_login'    => $username,
                'user_password' => $pass,
                'remember'      => true,
            ), is_ssl());

            wp_safe_redirect($dash_url);
            exit;
        }

        if ('lostpassword' === $action) {
            if (! isset($_POST['_kovapoint_auth_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kovapoint_auth_nonce'])), 'kovapoint_auth_lostpass')) {
                self::flash_error('Security check failed. Please refresh and try again.');
                return;
            }
            $ident = trim(sanitize_text_field(wp_unslash($_POST['user_login'] ?? '')));
            if ('' === $ident) {
                self::flash_error(__('Enter your username or email address.', 'kovapoint-vtu'));
                return;
            }
            $res = retrieve_password($ident);
            if (is_wp_error($res)) {
                self::flash_error(wp_strip_all_tags($res->get_error_message()));
                return;
            }
            self::$auth_notice = __('Check your email inbox for your password reset link.', 'kovapoint-vtu');
            return;
        }

        if ('resetpass' === $action) {
            if (! isset($_POST['_kovapoint_auth_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kovapoint_auth_nonce'])), 'kovapoint_auth_resetpass')) {
                self::flash_error('Security check failed. Please request a new reset link.');
                return;
            }
            $rp_login = sanitize_text_field(wp_unslash($_POST['rp_login'] ?? ''));
            $rp_key   = sanitize_text_field(wp_unslash($_POST['rp_key'] ?? ''));
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must preserve special characters cleanly.
            $p1       = (string) wp_unslash($_POST['pass1'] ?? '');
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must preserve special characters cleanly.
            $p2       = (string) wp_unslash($_POST['pass2'] ?? '');

            if (strlen($p1) < 6 || $p1 !== $p2) {
                self::flash_error(__('Password must be at least 6 characters and match confirmation.', 'kovapoint-vtu'));
                return;
            }
            $user = check_password_reset_key($rp_key, $rp_login);
            if (is_wp_error($user)) {
                self::flash_error(__('This password reset link has expired or is invalid. Please request a new one.', 'kovapoint-vtu'));
                return;
            }
            reset_password($user, $p1);
            self::$auth_notice     = __('Your password has been reset! You can now sign in with your new password.', 'kovapoint-vtu');
            self::$auth_reset_done = true;
            return;
        }
    }

    /**
     * In-request flash storage so form stays on exact URL and shows errors cleanly.
     */
    protected static function flash_error($msg) {
        self::$auth_error = $msg;
    }

    protected static function set_old($data) {
        self::$auth_old = $data;
    }

    /**
     * Render a password input wrapped with an accessible eye visibility toggle button.
     *
     * @param string $id    HTML id attribute.
     * @param string $name  Input name attribute.
     * @param array  $attrs Optional HTML attributes (required, minlength, autocomplete, placeholder).
     */
    public static function render_password_input($id, $name, $attrs = array()) {
        $is_required = ! empty($attrs['required']);
        unset($attrs['required']);
        ?>
        <div class="kp-pw-wrap">
            <input type="password"
                   id="<?php echo esc_attr($id); ?>"
                   name="<?php echo esc_attr($name); ?>"
                   class="kp-input"
                   <?php echo $is_required ? 'required' : ''; ?>
                   <?php
                   foreach ($attrs as $k => $v) {
                       if (is_bool($v)) {
                           if ($v) {
                               echo ' ' . esc_attr($k);
                           }
                       } elseif ('' !== (string) $v) {
                           echo ' ' . esc_attr($k) . '="' . esc_attr((string) $v) . '"';
                       }
                   }
                   ?>
            />
            <button type="button" class="kp-pw-toggle" data-pw-target="<?php echo esc_attr($id); ?>" aria-label="<?php echo esc_attr__('Toggle password visibility', 'kovapoint-vtu'); ?>">
                <svg class="kp-eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                <svg class="kp-eye-off" style="display:none;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
            </button>
        </div>
        <?php
    }

    /**
     * Print shared password-eye toggle script once per request.
     */
    public static function render_password_toggle_script() {
        wp_enqueue_script('kovapoint-portal-ui');
    }

    /**
     * Render [kovapoint_login] white-labeled Sign-In card.
     */
    public static function render_login($atts = array()) {
        wp_enqueue_style(
            'kovapoint-terminal-css',
            KOVAPOINT_VTU_URL . 'assets/css/kovapoint-terminal.css',
            array(),
            KOVAPOINT_VTU_VERSION
        );

        $dash_url = class_exists('Kovapoint_Dashboard') ? Kovapoint_Dashboard::get_dashboard_url() : home_url('/dashboard/');
        if (is_user_logged_in()) {
            return '<div class="kpd-auth-gate"><div class="kpd-auth-card"><h2>' . esc_html__('You are already signed in', 'kovapoint-vtu') . '</h2><p style="color:#64748b;font-size:13px;">' . esc_html__('Continue to your VTU User Dashboard.', 'kovapoint-vtu') . '</p><div class="kpd-auth-actions"><a href="' . esc_url($dash_url) . '" class="kpd-btn-primary">' . esc_html__('Open Dashboard', 'kovapoint-vtu') . ' &rarr;</a></div></div></div>';
        }

        $biz_name   = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        $err        = self::$auth_error;
        $notice     = self::$auth_notice;
        $twofa_tok  = self::$auth_2fa_token;
        $reg_url    = self::get_register_url();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Standard login redirect query arg.
        $redirect   = isset($_GET['redirect_to']) ? esc_url_raw(wp_unslash($_GET['redirect_to'])) : '';

        ob_start();
        ?>
        <div class="kp-auth-wrap">
            <div class="kp-auth-box">
                <div class="kp-auth-head">
                    <span class="kp-auth-pill"><?php echo esc_html($biz_name); ?></span>
                    <h2><?php echo $twofa_tok ? esc_html__('Email 2FA Verification', 'kovapoint-vtu') : esc_html__('Welcome Back', 'kovapoint-vtu'); ?></h2>
                    <p><?php echo $twofa_tok ? esc_html__('Enter the 6-digit verification code sent to your email address.', 'kovapoint-vtu') : esc_html__('Sign in with your username or email to access your wallet and instant terminals.', 'kovapoint-vtu'); ?></p>
                </div>

                <?php if (! empty($notice)) : ?>
                    <div class="kp-notice kp-notice-success" style="display:block;margin-bottom:14px;"><?php echo esc_html($notice); ?></div>
                <?php endif; ?>

                <?php if (! empty($err)) : ?>
                    <div class="kp-notice kp-notice-error" style="display:block;margin-bottom:14px;"><?php echo esc_html($err); ?></div>
                <?php endif; ?>

                <?php if ($twofa_tok) : ?>
                    <form method="post" action="" class="kp-auth-form">
                        <?php wp_nonce_field('kovapoint_auth_2fa', '_kovapoint_auth_nonce'); ?>
                        <input type="hidden" name="kovapoint_auth_action" value="verify_2fa" />
                        <input type="hidden" name="kovapoint_2fa_token" value="<?php echo esc_attr($twofa_tok); ?>" />

                        <div class="kp-form-group">
                            <label for="kovapoint_2fa_code" class="kp-section-label"><?php echo esc_html__('6-Digit Email Code', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kovapoint_2fa_code" name="kovapoint_2fa_code" class="kp-input" maxlength="6" inputmode="numeric" pattern="[0-9]{6}" required autocomplete="one-time-code" placeholder="123456" />
                        </div>

                        <button type="submit" class="kp-action-btn" style="margin-top:0;"><?php echo esc_html__('Verify & Sign In', 'kovapoint-vtu'); ?> &rarr;</button>
                    </form>
                    <div class="kp-auth-foot">
                        <a href="<?php echo esc_url(self::get_login_url()); ?>">&larr; <?php echo esc_html__('Back to Sign In', 'kovapoint-vtu'); ?></a>
                    </div>
                <?php else : ?>
                    <form method="post" action="" class="kp-auth-form">
                        <?php wp_nonce_field('kovapoint_auth_login', '_kovapoint_auth_nonce'); ?>
                        <input type="hidden" name="kovapoint_auth_action" value="login" />
                        <?php if (! empty($redirect)) : ?>
                            <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect); ?>" />
                        <?php endif; ?>

                        <div class="kp-form-group">
                            <label for="kovapoint_login_user" class="kp-section-label"><?php echo esc_html__('Username or Email', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kovapoint_login_user" name="user_login" class="kp-input" required autocomplete="username" placeholder="username or email@example.com" />
                        </div>

                        <div class="kp-form-group">
                            <label for="kovapoint_login_pass" class="kp-section-label"><?php echo esc_html__('Password', 'kovapoint-vtu'); ?></label>
                            <?php self::render_password_input('kovapoint_login_pass', 'user_pass', array('required' => true, 'autocomplete' => 'current-password', 'placeholder' => '••••••••')); ?>
                        </div>

                        <div style="display:flex;justify-content:space-between;align-items:center;font-size:12.5px;margin-bottom:16px;">
                            <label style="display:inline-flex;align-items:center;gap:6px;color:#475569;">
                                <input type="checkbox" name="rememberme" value="1" checked /> <?php echo esc_html__('Keep me signed in', 'kovapoint-vtu'); ?>
                            </label>
                            <a href="<?php echo esc_url(wp_lostpassword_url()); ?>" style="color:#0f7640;font-weight:600;"><?php echo esc_html__('Forgot Password?', 'kovapoint-vtu'); ?></a>
                        </div>

                        <button type="submit" class="kp-action-btn" style="margin-top:0;"><?php echo esc_html__('Sign In to Account', 'kovapoint-vtu'); ?> &rarr;</button>
                    </form>

                    <div class="kp-auth-foot">
                        <?php echo esc_html__("Don't have an account yet?", 'kovapoint-vtu'); ?>
                        <a href="<?php echo esc_url($reg_url); ?>"><?php echo esc_html__('Create Free Account', 'kovapoint-vtu'); ?></a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
        self::render_password_toggle_script();
        return ob_get_clean();
    }

    /**
     * Render [kovapoint_register] white-labeled WordPress User Registration card.
     */
    public static function render_register($atts = array()) {
        wp_enqueue_style(
            'kovapoint-terminal-css',
            KOVAPOINT_VTU_URL . 'assets/css/kovapoint-terminal.css',
            array(),
            KOVAPOINT_VTU_VERSION
        );

        $dash_url = class_exists('Kovapoint_Dashboard') ? Kovapoint_Dashboard::get_dashboard_url() : home_url('/dashboard/');
        if (is_user_logged_in()) {
            return '<div class="kpd-auth-gate"><div class="kpd-auth-card"><h2>' . esc_html__('Account Active', 'kovapoint-vtu') . '</h2><p style="color:#64748b;font-size:13px;">' . esc_html__('You are already logged in.', 'kovapoint-vtu') . '</p><div class="kpd-auth-actions"><a href="' . esc_url($dash_url) . '" class="kpd-btn-primary">' . esc_html__('Go to Dashboard', 'kovapoint-vtu') . ' &rarr;</a></div></div></div>';
        }

        $biz_name   = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        $err        = self::$auth_error;
        $old        = self::$auth_old;
        $start_step = 2 === self::$reg_start_step ? 2 : 1;
        $login_url  = self::get_login_url($dash_url);

        ob_start();
        ?>
        <div class="kp-auth-wrap">
            <div class="kp-auth-box">
                <div class="kp-auth-head">
                    <span class="kp-auth-pill"><?php echo esc_html($biz_name); ?></span>
                    <h2><?php echo esc_html__('Create Your Account', 'kovapoint-vtu'); ?></h2>
                    <p><?php echo esc_html__('Register in seconds for instant cheap data, airtime discounts & automated bill payments.', 'kovapoint-vtu'); ?></p>
                </div>

                <?php if (! empty($err)) : ?>
                    <div class="kp-notice kp-notice-error" style="display:block;margin-bottom:14px;"><?php echo esc_html($err); ?></div>
                <?php endif; ?>
                <div id="kp-reg-client-err" class="kp-notice kp-notice-error" style="display:none;margin-bottom:14px;"></div>

                <div style="display:flex;justify-content:space-between;align-items:center;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;padding:9px 12px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;margin-bottom:14px;color:#64748b;">
                    <span id="kp-reg-ind-1" style="color:<?php echo 1 === $start_step ? '#0f7640' : '#94a3b8'; ?>;">1. <?php echo esc_html__('Account Details', 'kovapoint-vtu'); ?></span>
                    <span style="color:#cbd5e1;">&rarr;</span>
                    <span id="kp-reg-ind-2" style="color:<?php echo 2 === $start_step ? '#0f7640' : '#94a3b8'; ?>;">2. <?php echo esc_html__('Transaction PIN', 'kovapoint-vtu'); ?></span>
                </div>

                <form method="post" action="" class="kp-auth-form" id="kp-reg-form">
                    <?php wp_nonce_field('kovapoint_auth_register', '_kovapoint_auth_nonce'); ?>
                    <input type="hidden" name="kovapoint_auth_action" value="register" />

                    <div id="kp-reg-step-1" style="<?php echo 2 === $start_step ? 'display:none;' : ''; ?>">
                        <div class="kp-form-group">
                            <label for="kovapoint_reg_name" class="kp-section-label"><?php echo esc_html__('Full Name', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kovapoint_reg_name" name="full_name" class="kp-input" required value="<?php echo esc_attr($old['full_name'] ?? ''); ?>" placeholder="e.g. Chinedu Okafor" />
                        </div>

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                            <div class="kp-form-group">
                                <label for="kovapoint_reg_user" class="kp-section-label"><?php echo esc_html__('Username', 'kovapoint-vtu'); ?></label>
                                <input type="text" id="kovapoint_reg_user" name="username" class="kp-input" required value="<?php echo esc_attr($old['username'] ?? ''); ?>" placeholder="chinedu01" />
                            </div>
                            <div class="kp-form-group">
                                <label for="kovapoint_reg_phone" class="kp-section-label"><?php echo esc_html__('Phone Number', 'kovapoint-vtu'); ?></label>
                                <input type="tel" id="kovapoint_reg_phone" name="phone" class="kp-input" required value="<?php echo esc_attr($old['phone'] ?? ''); ?>" placeholder="08012345678" />
                            </div>
                        </div>

                        <div class="kp-form-group">
                            <label for="kovapoint_reg_email" class="kp-section-label"><?php echo esc_html__('Email Address', 'kovapoint-vtu'); ?></label>
                            <input type="email" id="kovapoint_reg_email" name="email" class="kp-input" required value="<?php echo esc_attr($old['email'] ?? ''); ?>" placeholder="you@example.com" />
                        </div>

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                            <div class="kp-form-group">
                                <label for="kovapoint_reg_pass" class="kp-section-label"><?php echo esc_html__('Password', 'kovapoint-vtu'); ?></label>
                                <?php self::render_password_input('kovapoint_reg_pass', 'password', array('required' => true, 'minlength' => '6', 'autocomplete' => 'new-password', 'placeholder' => 'Min 6 chars')); ?>
                            </div>
                            <div class="kp-form-group">
                                <label for="kovapoint_reg_pass2" class="kp-section-label"><?php echo esc_html__('Confirm Password', 'kovapoint-vtu'); ?></label>
                                <?php self::render_password_input('kovapoint_reg_pass2', 'password_confirm', array('required' => true, 'minlength' => '6', 'autocomplete' => 'new-password', 'placeholder' => 'Repeat password')); ?>
                            </div>
                        </div>

                        <button type="button" id="kp-reg-next-btn" class="kp-action-btn" style="margin-top:4px;"><?php echo esc_html__('Continue to Security PIN', 'kovapoint-vtu'); ?> &rarr;</button>
                    </div>

                    <div id="kp-reg-step-2" style="<?php echo 2 === $start_step ? '' : 'display:none;'; ?>">
                        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:10px 12px;font-size:12px;color:#166534;margin-bottom:14px;line-height:1.5;">
                            <strong><?php echo esc_html__('Final Step:', 'kovapoint-vtu'); ?></strong>
                            <?php echo esc_html__('Create a 4-digit Transaction Security PIN to authorize airtime, data, bill payments & wallet transfers. Avoid simple codes like 1234 or 0000.', 'kovapoint-vtu'); ?>
                        </div>

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                            <div class="kp-form-group">
                                <label for="kovapoint_reg_pin" class="kp-section-label"><?php echo esc_html__('4-Digit Transaction PIN', 'kovapoint-vtu'); ?></label>
                                <?php self::render_password_input('kovapoint_reg_pin', 'transaction_pin', array('required' => (2 === (int) $start_step), 'maxlength' => '4', 'pattern' => '[0-9]{4}', 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'placeholder' => '••••')); ?>
                            </div>
                            <div class="kp-form-group">
                                <label for="kovapoint_reg_pin2" class="kp-section-label"><?php echo esc_html__('Confirm 4-Digit PIN', 'kovapoint-vtu'); ?></label>
                                <?php self::render_password_input('kovapoint_reg_pin2', 'transaction_pin_confirm', array('required' => (2 === (int) $start_step), 'maxlength' => '4', 'pattern' => '[0-9]{4}', 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'placeholder' => '••••')); ?>
                            </div>
                        </div>

                        <div style="display:flex;gap:10px;margin-top:6px;">
                            <button type="button" id="kp-reg-back-btn" style="background:#f1f5f9;border:1px solid #cbd5e1;color:#334155;border-radius:10px;padding:12px 16px;font-weight:700;cursor:pointer;">
                                &larr; <?php echo esc_html__('Back', 'kovapoint-vtu'); ?>
                            </button>
                            <button type="submit" class="kp-action-btn" style="margin-top:0;flex:1;"><?php echo esc_html__('Complete Registration', 'kovapoint-vtu'); ?> &rarr;</button>
                        </div>
                    </div>
                </form>

                <div class="kp-auth-foot">
                    <?php echo esc_html__('Already have an account?', 'kovapoint-vtu'); ?>
                    <a href="<?php echo esc_url($login_url); ?>"><?php echo esc_html__('Login Here', 'kovapoint-vtu'); ?></a>
                </div>
            </div>
        </div>
        <?php
        self::render_password_toggle_script();
        return ob_get_clean();
    }

    /**
     * Render [kovapoint_lost_password] white-labeled Password Reset request & confirmation card.
     */
    public static function render_lost_password($atts = array()) {
        wp_enqueue_style(
            'kovapoint-terminal-css',
            KOVAPOINT_VTU_URL . 'assets/css/kovapoint-terminal.css',
            array(),
            KOVAPOINT_VTU_VERSION
        );

        $biz_name   = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        $err        = self::$auth_error;
        $notice     = self::$auth_notice;
        $reset_done = self::$auth_reset_done;
        $login_url  = self::get_login_url();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Standard WP password reset link query parameters verified by check_password_reset_key().
        $rp_action = isset($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Standard WP password reset link token.
        $rp_key    = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Standard WP password reset link login.
        $rp_login  = isset($_GET['login']) ? sanitize_text_field(wp_unslash($_GET['login'])) : '';
        $is_rp     = ('rp' === $rp_action || 'resetpass' === $rp_action) && '' !== $rp_key && '' !== $rp_login && ! $reset_done;
        $rp_valid  = $is_rp && ! is_wp_error(check_password_reset_key($rp_key, $rp_login));

        ob_start();
        ?>
        <div class="kp-auth-wrap">
            <div class="kp-auth-box">
                <div class="kp-auth-head">
                    <span class="kp-auth-pill"><?php echo esc_html($biz_name); ?></span>
                    <h2><?php echo $is_rp ? esc_html__('Set New Password', 'kovapoint-vtu') : esc_html__('Reset Password', 'kovapoint-vtu'); ?></h2>
                    <p><?php echo $is_rp ? esc_html__('Enter and confirm your new account password below.', 'kovapoint-vtu') : esc_html__('Enter your registered username or email to receive a password reset link.', 'kovapoint-vtu'); ?></p>
                </div>

                <?php if (! empty($notice)) : ?>
                    <div class="kp-notice kp-notice-success" style="display:block;margin-bottom:14px;"><?php echo esc_html($notice); ?></div>
                <?php endif; ?>

                <?php if (! empty($err)) : ?>
                    <div class="kp-notice kp-notice-error" style="display:block;margin-bottom:14px;"><?php echo esc_html($err); ?></div>
                <?php endif; ?>

                <?php if ($reset_done) : ?>
                    <div class="kpd-auth-actions" style="justify-content:center;margin-top:10px;">
                        <a href="<?php echo esc_url($login_url); ?>" class="kpd-btn-primary"><?php echo esc_html__('Proceed to Sign In', 'kovapoint-vtu'); ?> &rarr;</a>
                    </div>
                <?php elseif ($is_rp && ! $rp_valid) : ?>
                    <div class="kp-notice kp-notice-error" style="display:block;margin-bottom:14px;">
                        <?php echo esc_html__('This password reset link is invalid or has expired. Please request a fresh link below.', 'kovapoint-vtu'); ?>
                    </div>
                    <div class="kpd-auth-actions" style="justify-content:center;">
                        <a href="<?php echo esc_url(self::get_lostpassword_url()); ?>" class="kpd-btn-primary"><?php echo esc_html__('Request New Link', 'kovapoint-vtu'); ?></a>
                    </div>
                <?php elseif ($rp_valid) : ?>
                    <form method="post" action="" class="kp-auth-form">
                        <?php wp_nonce_field('kovapoint_auth_resetpass', '_kovapoint_auth_nonce'); ?>
                        <input type="hidden" name="kovapoint_auth_action" value="resetpass" />
                        <input type="hidden" name="rp_login" value="<?php echo esc_attr($rp_login); ?>" />
                        <input type="hidden" name="rp_key" value="<?php echo esc_attr($rp_key); ?>" />

                        <div class="kp-form-group">
                            <label for="kovapoint_rp_pass1" class="kp-section-label"><?php echo esc_html__('New Password (Min 6 chars)', 'kovapoint-vtu'); ?></label>
                            <?php self::render_password_input('kovapoint_rp_pass1', 'pass1', array('required' => true, 'minlength' => '6', 'autocomplete' => 'new-password')); ?>
                        </div>

                        <div class="kp-form-group">
                            <label for="kovapoint_rp_pass2" class="kp-section-label"><?php echo esc_html__('Confirm New Password', 'kovapoint-vtu'); ?></label>
                            <?php self::render_password_input('kovapoint_rp_pass2', 'pass2', array('required' => true, 'minlength' => '6', 'autocomplete' => 'new-password')); ?>
                        </div>

                        <button type="submit" class="kp-action-btn" style="margin-top:0;"><?php echo esc_html__('Update Password', 'kovapoint-vtu'); ?> &rarr;</button>
                    </form>
                <?php else : ?>
                    <form method="post" action="" class="kp-auth-form">
                        <?php wp_nonce_field('kovapoint_auth_lostpass', '_kovapoint_auth_nonce'); ?>
                        <input type="hidden" name="kovapoint_auth_action" value="lostpassword" />

                        <div class="kp-form-group">
                            <label for="kovapoint_lp_ident" class="kp-section-label"><?php echo esc_html__('Username or Email', 'kovapoint-vtu'); ?></label>
                            <input type="text" id="kovapoint_lp_ident" name="user_login" class="kp-input" required autocomplete="username" placeholder="username or email@example.com" />
                        </div>

                        <button type="submit" class="kp-action-btn" style="margin-top:0;"><?php echo esc_html__('Send Password Reset Email', 'kovapoint-vtu'); ?> &rarr;</button>
                    </form>
                <?php endif; ?>

                <div class="kp-auth-foot">
                    <?php echo esc_html__('Remembered your password?', 'kovapoint-vtu'); ?>
                    <a href="<?php echo esc_url($login_url); ?>"><?php echo esc_html__('Back to Sign In', 'kovapoint-vtu'); ?></a>
                </div>
            </div>
        </div>
        <?php
        self::render_password_toggle_script();
        return ob_get_clean();
    }
}
