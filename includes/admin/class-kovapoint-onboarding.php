<?php
/**
 * KovaPoint Permission-Based Onboarding & Setup Wizard
 *
 * Runs upon fresh plugin activation (or anytime from the Dashboard) to obtain explicit
 * administrator consent before installing Elementor (required for free-element storefront
 * templates), optional WooCommerce store checkout integration, and portal pages.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Onboarding {

    /**
     * Register admin redirect and wizard menu page.
     */
    public static function init() {
        add_action('admin_init', array(__CLASS__, 'maybe_redirect_on_activation'));
        add_action('admin_init', array(__CLASS__, 'handle_wizard_post'));
        add_action('admin_menu', array(__CLASS__, 'register_menu'), 20);
        add_action('wp_ajax_kovapoint_wizard_install_plugin', array(__CLASS__, 'ajax_install_plugin'));
        add_action('wp_ajax_kovapoint_wizard_import_templates', array(__CLASS__, 'ajax_import_templates'));
    }

    /**
     * Process Setup Wizard POST forms cleanly on admin_init before any output headers are sent.
     */
    public static function handle_wizard_post() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page slug check before verifying admin nonce on POST below.
        $req_page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if (! is_admin() || wp_doing_ajax() || 'kovapoint-setup' !== $req_page) {
            return;
        }
        $req_method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : '';
        if ('POST' !== $req_method || ! current_user_can('manage_options')) {
            return;
        }
        check_admin_referer('kovapoint_onboarding_step');

        $action    = isset($_POST['wizard_action']) ? sanitize_key(wp_unslash($_POST['wizard_action'])) : '';
        $flash_key = 'kovapoint_wiz_flash_' . get_current_user_id();

        if ('save_step_1' === $action) {
            if (! empty($_POST['kovapoint_reset_existing_data'])) {
                Kovapoint_Activator::purge_all_data(true);
            }

            $biz_name = sanitize_text_field(wp_unslash($_POST['kovapoint_business_name'] ?? ''));
            $lic_key  = sanitize_text_field(wp_unslash($_POST['kovapoint_license_key'] ?? ''));
            $api_key  = sanitize_text_field(wp_unslash($_POST['kovapoint_api_key'] ?? ''));

            if (empty($biz_name)) {
                $biz_name = get_bloginfo('name');
            }

            update_option('kovapoint_business_name', $biz_name);
            update_option('kovapoint_license_key', trim($lic_key));
            update_option('kovapoint_api_key', trim($api_key));

            if (empty(get_option('kovapoint_api_url', '')) && '' !== KOVAPOINT_DEFAULT_API_URL) {
                update_option('kovapoint_api_url', KOVAPOINT_DEFAULT_API_URL);
            }

            if (empty($lic_key) && empty($api_key)) {
                set_transient($flash_key, array(
                    'notice' => array(
                        'type'    => 'error',
                        'message' => __('Please enter at least a KovaPoint Service Connection Key or Reseller API Key to test the connection.', 'kovapoint-vtu'),
                    ),
                ), 60);
            } else {
                if (! empty($lic_key) && class_exists('Kovapoint_License')) {
                    $lic_act = Kovapoint_License::activate_license($lic_key);
                    if (empty($lic_act['success'])) {
                        set_transient($flash_key, array(
                            'notice' => array(
                                'type'    => 'error',
                                'message' => $lic_act['message'] ?? __('License key could not be activated on this domain.', 'kovapoint-vtu'),
                            ),
                        ), 60);
                        wp_safe_redirect(admin_url('admin.php?page=kovapoint-setup&step=1'));
                        exit;
                    }
                }
                $api_url = get_option('kovapoint_api_url', KOVAPOINT_DEFAULT_API_URL);
                $client  = new Kovapoint_API_Client($api_url, trim(get_option('kovapoint_api_key', $api_key)));
                $conn    = $client->test_connection();
                if (! empty($conn['success'])) {
                    set_transient($flash_key, array(
                        'handshake_modal' => $conn['data'] ?? array(),
                    ), 60);
                } else {
                    set_transient($flash_key, array(
                        'notice' => array(
                            'type'    => 'error',
                            'message' => __('Settings saved, but connection handshake failed: ', 'kovapoint-vtu') . ($conn['message'] ?? __('Unknown error', 'kovapoint-vtu')),
                        ),
                    ), 60);
                }
            }

            wp_safe_redirect(admin_url('admin.php?page=kovapoint-setup&step=1'));
            exit;
        }

        if ('save_step_2' === $action) {
            $wc_on = ! empty($_POST['kovapoint_wc_wallet_checkout_enabled']) ? 'yes' : 'no';
            update_option('kovapoint_wc_wallet_checkout_enabled', $wc_on);

            wp_safe_redirect(admin_url('admin.php?page=kovapoint-setup&step=3'));
            exit;
        }

        if ('finish_wizard' === $action) {
            $bname = sanitize_text_field(wp_unslash($_POST['first_bank_name'] ?? ''));
            $bacct = sanitize_text_field(wp_unslash($_POST['first_bank_account'] ?? ''));
            $bhold = sanitize_text_field(wp_unslash($_POST['first_bank_holder'] ?? ''));

            if (! empty($bname) && ! empty($bacct)) {
                $existing   = function_exists('kovapoint_manual_bank_accounts') ? kovapoint_manual_bank_accounts() : array();
                $existing[] = array(
                    'bank_name'      => $bname,
                    'account_number' => $bacct,
                    'account_name'   => $bhold,
                );
                update_option('kovapoint_manual_bank_accounts', $existing);
            }

            update_option('kovapoint_onboarding_completed', 'yes');
            wp_safe_redirect(admin_url('admin.php?page=kovapoint-vtu&setup_done=1'));
            exit;
        }
    }

    /**
     * AJAX: Install & activate Elementor (Free) or optional WooCommerce in real-time stages.
     * Stages: 'lookup' -> 'download' -> 'unpack' -> 'activate' (or single-shot when omitted).
     */
    public static function ajax_install_plugin() {
        check_ajax_referer('kovapoint_onboarding_ajax', 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions.', 'kovapoint-vtu')));
        }

        $target = sanitize_key($_POST['plugin'] ?? '');
        $stage  = sanitize_key($_POST['stage'] ?? 'full');
        $map    = array(
            'elementor'   => array('slug' => 'elementor', 'file' => 'elementor/elementor.php', 'label' => 'Elementor (Free)'),
            'woocommerce' => array('slug' => 'woocommerce', 'file' => 'woocommerce/woocommerce.php', 'label' => 'WooCommerce'),
        );

        if (! isset($map[$target])) {
            wp_send_json_error(array('message' => __('Invalid companion plugin specified.', 'kovapoint-vtu')));
        }

        $slug   = $map[$target]['slug'];
        $file   = $map[$target]['file'];
        $label  = $map[$target]['label'];
        $status = self::get_plugin_status($file);

        if ('full' === $stage) {
            $res = self::install_and_activate_plugin($slug, $file);
            if (! empty($res['success'])) {
                if ('woocommerce' === $target) {
                    update_option('kovapoint_wc_wallet_checkout_enabled', 'yes');
                }
                wp_send_json_success(array('plugin' => $target, 'active' => true, 'percent' => 100, 'message' => $res['message']));
            }
            wp_send_json_error(array('message' => $res['message']));
        }

        $uid       = get_current_user_id();
        $pkg_tkey  = 'kovapoint_wiz_pkg_' . $uid . '_' . $target;

        if ('lookup' === $stage) {
            if ($status['active']) {
                wp_send_json_success(array(
                    'done'    => true,
                    'active'  => true,
                    'percent' => 100,
                    /* translators: %s: value (%s is already installed and active.) */
                    'message' => sprintf(__('%s is already installed and active.', 'kovapoint-vtu'), $label),
                ));
            }
            if ($status['installed']) {
                wp_send_json_success(array(
                    'next_stage' => 'activate',
                    'percent'    => 75,
                    /* translators: %s: value (%s files found locally. Activating plugin...) */
                    'message'    => sprintf(__('%s files found locally. Activating plugin...', 'kovapoint-vtu'), $label),
                ));
            }
            if (! current_user_can('install_plugins')) {
                wp_send_json_error(array('message' => __('Plugin installation permission is required.', 'kovapoint-vtu')));
            }

            require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
            $api = plugins_api('plugin_information', array(
                'slug'   => $slug,
                'fields' => array('sections' => false),
            ));

            if (is_wp_error($api) || empty($api->download_link)) {
                wp_send_json_error(array(
                    'message' => sprintf(
                        /* translators: 1: value 1, 2: value 2 (Could not reach WordPress.org for %1$s (%2$s).) */
                        __('Could not reach WordPress.org for %1$s (%2$s).', 'kovapoint-vtu'),
                        $label,
                        is_wp_error($api) ? $api->get_error_message() : 'No download link'
                    ),
                ));
            }

            set_transient($pkg_tkey, array(
                'download_link' => esc_url_raw($api->download_link),
                'version'       => sanitize_text_field($api->version ?? ''),
            ), 15 * MINUTE_IN_SECONDS);

            $ver = ! empty($api->version) ? ' v' . $api->version : '';
            wp_send_json_success(array(
                'next_stage' => 'download',
                'percent'    => 25,
                'version'    => $api->version ?? '',
                /* translators: 1: value 1, 2: value 2 (Found %1$s%2$s on WordPress.org. Downloading package...) */
                'message'    => sprintf(__('Found %1$s%2$s on WordPress.org. Downloading package...', 'kovapoint-vtu'), $label, $ver),
            ));
        }

        if ('download' === $stage) {
            if (! current_user_can('install_plugins')) {
                wp_send_json_error(array('message' => __('Plugin installation permission is required.', 'kovapoint-vtu')));
            }

            $info = get_transient($pkg_tkey);
            if (empty($info['download_link'])) {
                wp_send_json_error(array('message' => __('Package download session expired. Please retry.', 'kovapoint-vtu')));
            }

            require_once ABSPATH . 'wp-admin/includes/file.php';
            $tmp_zip = download_url($info['download_link'], 300);
            if (is_wp_error($tmp_zip) || ! file_exists($tmp_zip)) {
                delete_transient($pkg_tkey);
                wp_send_json_error(array(
                    'message' => __('Package download failed: ', 'kovapoint-vtu') . (is_wp_error($tmp_zip) ? $tmp_zip->get_error_message() : __('Temporary zip missing.', 'kovapoint-vtu')),
                ));
            }

            $size_mb = round(filesize($tmp_zip) / 1048576, 1);
            $info['zip_path'] = $tmp_zip;
            set_transient($pkg_tkey, $info, 15 * MINUTE_IN_SECONDS);

            wp_send_json_success(array(
                'next_stage' => 'unpack',
                'percent'    => 60,
                /* translators: 1: value 1, 2: value 2 (Downloaded %1$s (%2$s MB). Unpacking into plugins directory...) */
                'message'    => sprintf(__('Downloaded %1$s (%2$s MB). Unpacking into plugins directory...', 'kovapoint-vtu'), $label, number_format($size_mb, 1)),
            ));
        }

        if ('unpack' === $stage) {
            if (! current_user_can('install_plugins')) {
                wp_send_json_error(array('message' => __('Plugin installation permission is required.', 'kovapoint-vtu')));
            }

            $info     = get_transient($pkg_tkey);
            $zip_path = $info['zip_path'] ?? '';
            delete_transient($pkg_tkey);

            if (empty($zip_path) || ! file_exists($zip_path)) {
                wp_send_json_error(array('message' => __('Downloaded package file not found. Please retry.', 'kovapoint-vtu')));
            }

            if (! class_exists('Plugin_Upgrader', false)) {
                require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            }
            if (! function_exists('WP_Filesystem')) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }

            $skin     = new Automatic_Upgrader_Skin();
            $upgrader = new Plugin_Upgrader($skin);
            $result   = $upgrader->install($zip_path);
            if (file_exists($zip_path)) {
                wp_delete_file($zip_path);
            }

            if (is_wp_error($result) || ! $result) {
                wp_send_json_error(array(
                    'message' => __('Failed unpacking package: ', 'kovapoint-vtu') . (is_wp_error($result) ? $result->get_error_message() : __('Filesystem permissions or directory error.', 'kovapoint-vtu')),
                ));
            }

            wp_send_json_success(array(
                'next_stage' => 'activate',
                'percent'    => 85,
                /* translators: %s: value (Files unpacked cleanly. Activating %s...) */
                'message'    => sprintf(__('Files unpacked cleanly. Activating %s...', 'kovapoint-vtu'), $label),
            ));
        }

        if ('activate' === $stage) {
            if (! current_user_can('activate_plugins')) {
                wp_send_json_error(array('message' => __('Permission to activate plugins is required.', 'kovapoint-vtu')));
            }
            if (! function_exists('activate_plugin')) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }

            $act = activate_plugin($file);
            if (is_wp_error($act)) {
                wp_send_json_error(array('message' => $act->get_error_message()));
            }

            if ('woocommerce' === $target) {
                update_option('kovapoint_wc_wallet_checkout_enabled', 'yes');
            }

            wp_send_json_success(array(
                'done'    => true,
                'plugin'  => $target,
                'active'  => true,
                'percent' => 100,
                /* translators: %s: value (%s is now installed and active!) */
                'message' => sprintf(__('%s is now installed and active!', 'kovapoint-vtu'), $label),
            ));
        }

        wp_send_json_error(array('message' => __('Unsupported installation stage.', 'kovapoint-vtu')));
    }

    /**
     * AJAX: Import selected Free Elementor storefront templates on the same wizard screen.
     */
    public static function ajax_import_templates() {
        check_ajax_referer('kovapoint_onboarding_ajax', 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions.', 'kovapoint-vtu')));
        }

        $el_status     = self::get_plugin_status('elementor/elementor.php');
        $use_elementor = ! empty($el_status['active']);

        $selected = isset($_POST['pages']) && is_array($_POST['pages'])
            ? array_map('sanitize_key', wp_unslash($_POST['pages']))
            : array();

        if (empty($selected)) {
            wp_send_json_error(array('message' => __('Select at least one page to create.', 'kovapoint-vtu')));
        }

        $specs           = Kovapoint_Activator::get_portal_page_specs();
        $app_shell_slugs = array('home', 'dashboard', 'login', 'register', 'reset-password');
        $already_map     = array();

        foreach ($selected as $slug) {
            if (! isset($specs[$slug])) {
                continue;
            }
            $opt_id = absint(get_option($specs[$slug]['option_key'], 0));
            $by_id  = $opt_id ? get_post($opt_id) : null;
            $by_url = (! $by_id || 'page' !== $by_id->post_type) ? get_page_by_path($specs[$slug]['slug']) : null;
            if ($by_url && ! Kovapoint_Activator::is_owned_portal_page($by_url->ID)) {
                $alt_page = get_page_by_path('kovapoint-' . $specs[$slug]['slug']);
                $by_url   = ($alt_page && Kovapoint_Activator::is_owned_portal_page($alt_page->ID)) ? $alt_page : null;
            }
            $found  = ($by_id && 'page' === $by_id->post_type) ? $by_id : $by_url;
            if ($found && 'publish' === $found->post_status) {
                $needs_el = $use_elementor && Kovapoint_Activator::is_owned_portal_page($found->ID) && ! in_array($slug, $app_shell_slugs, true) && '' === get_post_meta($found->ID, '_elementor_edit_mode', true);
                if (! $needs_el) {
                    $already_map[$slug] = true;
                }
            }
        }

        $created = Kovapoint_Activator::ensure_portal_pages($selected, $use_elementor);
        $set_front_page = ! isset($_POST['set_home_front']) || '1' === sanitize_text_field(wp_unslash($_POST['set_home_front']));
        $front_updated  = false;
        if ($set_front_page && in_array('home', $selected, true)) {
            $home_id = absint($created['kovapoint_home_page_id'] ?? get_option('kovapoint_home_page_id', 0));
            if ($home_id && method_exists('Kovapoint_Activator', 'set_storefront_homepage')) {
                $front_updated = (bool) Kovapoint_Activator::set_storefront_homepage($home_id);
            }
        }
        $links   = array();
        $imported_count = 0;
        $already_count  = 0;

        foreach ($selected as $slug) {
            if (! isset($specs[$slug])) {
                continue;
            }
            $opt_key = $specs[$slug]['option_key'];
            $pid     = absint($created[$opt_key] ?? 0);
            if ($pid) {
                $is_already = ! empty($already_map[$slug]);
                if ($is_already) {
                    $already_count++;
                } else {
                    $imported_count++;
                }
                $links[] = array(
                    'slug'    => $slug,
                    'title'   => $specs[$slug]['title'],
                    'url'     => get_permalink($pid),
                    'already' => $is_already,
                );
            }
        }

        if ($imported_count > 0 && $already_count > 0) {
            /* translators: 1: number of newly imported pages, 2: number of already published pages */
            $msg = sprintf(__('%1$d storefront page(s) imported cleanly (%2$d already published).', 'kovapoint-vtu'), $imported_count, $already_count);
        } elseif ($imported_count > 0) {
            /* translators: %d: number of newly imported storefront pages */
            $msg = sprintf(__('%d storefront page(s) imported and published cleanly.', 'kovapoint-vtu'), $imported_count);
        } elseif ($already_count > 0) {
            /* translators: %d: number of already published storefront pages */
            $msg = sprintf(__('All %d selected storefront page(s) are already published.', 'kovapoint-vtu'), $already_count);
        } else {
            $msg = __('No storefront pages could be imported. Please check your page permissions.', 'kovapoint-vtu');
        }

        if ($front_updated) {
            $msg .= ' ' . __('Site Front Page has been set to Home (you can change this anytime in Settings -> Reading).', 'kovapoint-vtu');
        }

        wp_send_json_success(array(
            'message'        => $msg,
            'imported_count' => $imported_count,
            'already_count'  => $already_count,
            'front_updated'  => $front_updated,
            'pages'          => $links,
        ));
    }

    /**
     * Redirect once on initial activation into Setup Wizard.
     */
    public static function maybe_redirect_on_activation() {
        if (! get_transient('kovapoint_do_activation_redirect')) {
            return;
        }
        delete_transient('kovapoint_do_activation_redirect');

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Standard WP Core bulk activation query flag.
        if (wp_doing_ajax() || is_network_admin() || isset($_GET['activate-multi']) || ! current_user_can('manage_options')) {
            return;
        }

        wp_safe_redirect(admin_url('admin.php?page=kovapoint-setup'));
        exit;
    }

    /**
     * Register Setup Wizard submenu page.
     */
    public static function register_menu() {
        add_submenu_page(
            null,
            __('Setup Wizard', 'kovapoint-vtu'),
            __('Setup Wizard', 'kovapoint-vtu'),
            'manage_options',
            'kovapoint-setup',
            array(__CLASS__, 'render_wizard')
        );
    }

    /**
     * Check plugin installation/activation status safely.
     *
     * @param string $plugin_file Relative plugin file (e.g. 'elementor/elementor.php').
     * @return array{installed: bool, active: bool}
     */
    public static function get_plugin_status($plugin_file) {
        if (! function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $installed = file_exists(WP_PLUGIN_DIR . '/' . $plugin_file);
        $active    = is_plugin_active($plugin_file);
        if ('elementor/elementor.php' === $plugin_file && did_action('elementor/loaded')) {
            $active = true;
        }
        if ('woocommerce/woocommerce.php' === $plugin_file && class_exists('WooCommerce')) {
            $active = true;
        }
        return array(
            'installed' => $installed,
            'active'    => $active,
        );
    }

    /**
     * Install and activate a WordPress.org repository plugin ONLY upon explicit admin consent.
     *
     * @param string $slug        WP.org plugin slug ('elementor' or 'woocommerce').
     * @param string $plugin_file Relative plugin bootstrap file.
     * @return array{success: bool, message: string}
     */
    protected static function install_and_activate_plugin($slug, $plugin_file) {
        if (! current_user_can('install_plugins') || ! current_user_can('activate_plugins')) {
            return array('success' => false, 'message' => __('Your account requires both install_plugins and activate_plugins permissions.', 'kovapoint-vtu'));
        }

        $status = self::get_plugin_status($plugin_file);
        if (! function_exists('activate_plugin')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        if (! $status['installed']) {
            if (! function_exists('plugins_api')) {
                require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
            }
            if (! function_exists('WP_Filesystem')) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }
            if (! class_exists('Plugin_Upgrader', false)) {
                require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            }

            $api = plugins_api('plugin_information', array(
                'slug'   => $slug,
                'fields' => array('sections' => false),
            ));

            if (is_wp_error($api) || empty($api->download_link)) {
                return array(
                    'success' => false,
                    'message' => sprintf(
                        /* translators: 1: value 1, 2: value 2 (Could not fetch %1$s from WordPress.org (%2$s). Install it via...) */
                        __('Could not fetch %1$s from WordPress.org (%2$s). Install it via Plugins -> Add New and return here.', 'kovapoint-vtu'),
                        ucfirst($slug),
                        is_wp_error($api) ? $api->get_error_message() : 'No package link'
                    ),
                );
            }

            $skin     = new Automatic_Upgrader_Skin();
            $upgrader = new Plugin_Upgrader($skin);
            $result   = $upgrader->install($api->download_link);

            if (is_wp_error($result) || ! $result) {
                return array(
                    'success' => false,
                    /* translators: %s: value (Automatic installation of %s failed. Please install it via Plu...) */
                    'message' => sprintf(__('Automatic installation of %s failed. Please install it via Plugins -> Add New.', 'kovapoint-vtu'), ucfirst($slug)),
                );
            }
        }

        if (! current_user_can('activate_plugins')) {
            return array('success' => false, 'message' => __('Permission to activate plugins is required.', 'kovapoint-vtu'));
        }

        $act = activate_plugin($plugin_file);
        if (is_wp_error($act)) {
            return array('success' => false, 'message' => $act->get_error_message());
        }

        return array(
            'success' => true,
            /* translators: %s: value (%s (Free) is now installed and active.) */
            'message' => sprintf(__('%s (Free) is now installed and active.', 'kovapoint-vtu'), ucfirst($slug)),
        );
    }

    /**
     * Render and handle the 4-step Setup Wizard UI.
     */
    public static function render_wizard($embedded = false) {
        if (! current_user_can('manage_options')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only wizard step navigation query arg.
        $step            = isset($_GET['step']) ? absint(wp_unslash($_GET['step'])) : 1;
        $step            = max(1, min(3, $step));
        $notice          = null;
        $handshake_modal = null;

        $flash_key = 'kovapoint_wiz_flash_' . get_current_user_id();
        $flash     = get_transient($flash_key);
        if (is_array($flash)) {
            delete_transient($flash_key);
            if (! empty($flash['notice']) && is_array($flash['notice'])) {
                $notice = $flash['notice'];
            }
            if (isset($flash['handshake_modal']) && is_array($flash['handshake_modal'])) {
                $handshake_modal = $flash['handshake_modal'];
            }
        }

        $biz_name   = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        $lic_key    = get_option('kovapoint_license_key', '');
        $api_key    = get_option('kovapoint_api_key', '');
        $wc_on      = get_option('kovapoint_wc_wallet_checkout_enabled', 'yes');
        $el_status  = self::get_plugin_status('elementor/elementor.php');
        $wc_status  = self::get_plugin_status('woocommerce/woocommerce.php');
        $page_specs = Kovapoint_Activator::get_portal_page_specs();
        ?>
        <div class="wrap" style="max-width: 100%; margin: 0; padding: 24px 20px; min-height: calc(100vh - 90px); display: flex; flex-direction: column; align-items: center; justify-content: center; box-sizing: border-box;">
            <div style="width: 100%; max-width: 820px; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 14px; overflow: hidden; box-shadow: 0 6px 24px rgba(15,23,42,0.06);">
                <!-- Header -->
                <div style="background: linear-gradient(135deg, #064e26 0%, #0f7640 100%); color: #ffffff; padding: 24px 28px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <div>
                        <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.9px; color: #a7f3d0; font-weight: 700;">
                            <?php echo esc_html__('KovaPoint Setup Wizard', 'kovapoint-vtu'); ?> &bull; <?php
                            /* translators: %d: count/number (Step %d of 3) */
                            printf(esc_html__('Step %d of 3', 'kovapoint-vtu'), absint($step)); ?>
                        </div>
                        <h1 style="color: #ffffff; margin: 4px 0 0; font-size: 22px; font-weight: 800;">
                            <?php echo esc_html__('Configure Your Portal & Wallet Engine', 'kovapoint-vtu'); ?>
                        </h1>
                    </div>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-vtu')); ?>" style="color: #d1fae5; text-decoration: none; font-size: 13px; font-weight: 600;">
                        <?php echo esc_html__('Exit to Dashboard', 'kovapoint-vtu'); ?> &rarr;
                    </a>
                </div>

                <!-- Stepper Pills -->
                <div style="display: grid; grid-template-columns: repeat(3, 1fr); background: #f8fafc; border-bottom: 1px solid #e2e8f0; font-size: 12px; font-weight: 700;">
                    <?php
                    $step_names = array(
                        1 => __('1. Brand & API', 'kovapoint-vtu'),
                        2 => __('2. Plugins & Templates', 'kovapoint-vtu'),
                        3 => __('3. Funding Ready', 'kovapoint-vtu'),
                    );
                    foreach ($step_names as $num => $lbl) :
                        $active = ($num === $step);
                        $done   = ($num < $step);
                        ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-setup&step=' . $num)); ?>" style="padding: 12px; text-align: center; text-decoration: none; border-bottom: 3px solid <?php echo $active ? '#0f7640' : ($done ? '#10b981' : 'transparent'); ?>; color: <?php echo $active ? '#0f7640' : ($done ? '#065f46' : '#64748b'); ?>;">
                            <?php echo $done ? '&#10003; ' : ''; ?><?php echo esc_html($lbl); ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <div style="padding: 28px;">
                    <?php if ($notice) : ?>
                        <div class="notice notice-<?php echo esc_attr($notice['type']); ?>" style="margin: 0 0 20px; padding: 12px 16px;">
                            <p style="margin: 0; font-weight: 600;"><?php echo esc_html($notice['message']); ?></p>
                        </div>
                    <?php endif; ?>

                    <?php if (1 === $step) : ?>
                        <form method="post" action="">
                            <?php wp_nonce_field('kovapoint_onboarding_step'); ?>
                            <input type="hidden" name="wizard_action" value="save_step_1" />
                            <h2 style="margin-top: 0; font-size: 18px; color: #0f172a;"><?php echo esc_html__('White-Label Brand & KovaPoint Connection', 'kovapoint-vtu'); ?></h2>
                            <p style="color: #64748b; font-size: 13px; margin-bottom: 16px;">
                                <?php echo esc_html__('Customers on your storefront always see your Business Name (e.g. "Pay with SwiftPay Wallet"), never KovaPoint.', 'kovapoint-vtu'); ?>
                            </p>

                            <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 14px 16px; margin-bottom: 18px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 8px;">
                                    <strong style="font-size: 13px; color: #064e3b;">
                                        <?php echo esc_html__('Connect Your KovaPoint SaaS API Account (Free to Sign Up)', 'kovapoint-vtu'); ?>
                                    </strong>
                                    <a href="<?php echo esc_url(kovapoint_get_portal_url('/portal/wordpress-plugins')); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary button-small" style="border-color: #10b981; color: #065f46; font-weight: 700;">
                                        <?php echo esc_html__('Open KovaPoint Portal', 'kovapoint-vtu'); ?> &#8599;
                                    </a>
                                </div>
                                <ol style="margin: 0; padding-left: 18px; color: #1e293b; font-size: 12.5px; line-height: 1.65;">
                                    <li><?php echo esc_html__('Create a free account or sign in on KovaPoint (kovapoint.app) to obtain your Reseller API Key for live airtime, data & bill fulfillment.', 'kovapoint-vtu'); ?></li>
                                    <li><?php echo esc_html__('Paste your Reseller API Key below (and optional Service Connection Key solely to authenticate with KovaPoint\'s external API), then click "Save & Test Connection".', 'kovapoint-vtu'); ?></li>
                                    <li><?php echo esc_html__('You can also skip connection for now and publish your WordPress portal pages immediately in Step 2.', 'kovapoint-vtu'); ?></li>
                                </ol>
                            </div>

                            <table class="form-table" role="presentation">
                                <tr>
                                    <th><label for="wiz_biz_name"><?php echo esc_html__('Your Business / Brand Name', 'kovapoint-vtu'); ?></label></th>
                                    <td>
                                        <input type="text" id="wiz_biz_name" name="kovapoint_business_name" value="<?php echo esc_attr($biz_name); ?>" class="regular-text" required placeholder="e.g. SwiftPay Telecom" />
                                        <p class="description"><?php echo esc_html__('Used across customer wallets, payment descriptions, receipts, and WooCommerce store checkout.', 'kovapoint-vtu'); ?></p>
                                    </td>
                                </tr>
                                <tr>
                                    <th><label for="wiz_lic"><?php echo esc_html__('KovaPoint Service Connection Key (Optional)', 'kovapoint-vtu'); ?></label></th>
                                    <td>
                                        <input type="text" id="wiz_lic" name="kovapoint_license_key" value="<?php echo esc_attr($lic_key); ?>" class="regular-text" style="font-family: monospace;" placeholder="KP-WP-FREE-XXXX-XXXX" />
                                    </td>
                                </tr>
                                <tr>
                                    <th><label for="wiz_api"><?php echo esc_html__('Reseller API Key', 'kovapoint-vtu'); ?></label></th>
                                    <td>
                                        <input type="password" id="wiz_api" name="kovapoint_api_key" value="<?php echo esc_attr($api_key); ?>" autocomplete="new-password" class="regular-text" style="font-family: monospace;" placeholder="kp_live_..." />
                                    </td>
                                </tr>
                                <tr>
                                    <th><?php echo esc_html__('Fresh Installation Reset', 'kovapoint-vtu'); ?></th>
                                    <td>
                                        <label style="display: inline-flex; align-items: flex-start; gap: 8px; cursor: pointer;">
                                            <input type="checkbox" name="kovapoint_reset_existing_data" value="1" style="margin-top: 3px;" />
                                            <span style="font-size: 13px; color: #475569;">
                                                <?php echo esc_html__('Delete all previous installation data (database tables, old portal pages, Elementor templates & cached settings) before connecting.', 'kovapoint-vtu'); ?>
                                            </span>
                                        </label>
                                        <p class="description"><?php echo esc_html__('Unchecked by default. Leave unchecked to keep existing customer wallets and pages.', 'kovapoint-vtu'); ?></p>
                                    </td>
                                </tr>
                            </table>

                            <div style="margin-top: 22px; display: flex; justify-content: flex-end; gap: 10px; align-items: center;">
                                <?php if (! empty($lic_key) || ! empty($api_key)) : ?>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-setup&step=2')); ?>" class="button button-secondary button-large">
                                        <?php echo esc_html__('Skip Test & Continue', 'kovapoint-vtu'); ?> &rarr;
                                    </a>
                                <?php endif; ?>
                                <button type="submit" class="button button-primary button-large" style="background: #0f7640; border-color: #0f7640; display: inline-flex; align-items: center; gap: 6px;">
                                    <span class="dashicons dashicons-admin-links" style="font-size: 16px; line-height: 28px;"></span>
                                    <?php echo esc_html__('Save & Test Connection', 'kovapoint-vtu'); ?>
                                </button>
                            </div>
                        </form>

                        <?php if (is_array($handshake_modal)) : ?>
                            <?php
                            $hm_user   = $handshake_modal['user'] ?? array();
                            $hm_wallet = $handshake_modal['wallet'] ?? array();
                            $hm_lic    = $handshake_modal['plugin_license'] ?? array();
                            $hm_tier   = $hm_lic['tier'] ?? Kovapoint_Pricebook::get_active_tier_slug();
                            ?>
                            <div id="kp-handshake-modal" style="position: fixed; inset: 0; background: rgba(15, 23, 42, 0.58); z-index: 99999; display: flex; align-items: center; justify-content: center; padding: 20px;">
                                <div style="width: 100%; max-width: 440px; background: #ffffff; border-radius: 16px; padding: 28px 26px; box-shadow: 0 24px 50px rgba(15, 23, 42, 0.25); text-align: center;">
                                    <div style="width: 54px; height: 54px; border-radius: 50%; background: #ecfdf5; color: #0f7640; font-size: 28px; font-weight: 800; display: flex; align-items: center; justify-content: center; margin: 0 auto 14px;">
                                        &#10003;
                                    </div>
                                    <h3 style="margin: 0 0 6px; font-size: 20px; font-weight: 800; color: #0f172a;">
                                        <?php echo esc_html__('Handshake Successful!', 'kovapoint-vtu'); ?>
                                    </h3>
                                    <p style="margin: 0 0 18px; font-size: 13px; color: #64748b; line-height: 1.5;">
                                        <?php echo esc_html__('Your storefront branding has been saved and API authentication is verified.', 'kovapoint-vtu'); ?>
                                    </p>

                                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; text-align: left; font-size: 13px; margin-bottom: 20px; display: grid; gap: 8px;">
                                        <div style="display: flex; justify-content: space-between; gap: 8px;">
                                            <span style="color: #64748b;"><?php echo esc_html__('Storefront Brand:', 'kovapoint-vtu'); ?></span>
                                            <strong style="color: #0f172a;"><?php echo esc_html($biz_name); ?></strong>
                                        </div>
                                        <?php if (! empty($hm_user['name'])) : ?>
                                            <div style="display: flex; justify-content: space-between; gap: 8px;">
                                                <span style="color: #64748b;"><?php echo esc_html__('Platform Account:', 'kovapoint-vtu'); ?></span>
                                                <strong style="color: #0f172a;"><?php echo esc_html($hm_user['name']); ?></strong>
                                            </div>
                                        <?php endif; ?>
                                        <div style="display: flex; justify-content: space-between; gap: 8px; align-items: center;">
                                            <span style="color: #64748b;"><?php echo esc_html__('Active License Tier:', 'kovapoint-vtu'); ?></span>
                                            <span style="background: #0f172a; color: #ffffff; padding: 2px 8px; border-radius: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase;">
                                                <?php echo esc_html($hm_tier); ?>
                                            </span>
                                        </div>
                                        <?php if (isset($hm_wallet['wallet_balance'])) : ?>
                                            <div style="display: flex; justify-content: space-between; gap: 8px;">
                                                <span style="color: #64748b;"><?php echo esc_html__('Reseller Float Balance:', 'kovapoint-vtu'); ?></span>
                                                <strong style="color: #0f7640;">₦<?php echo esc_html(number_format((float) $hm_wallet['wallet_balance'], 2)); ?></strong>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <div style="display: flex; gap: 10px;">
                                        <button type="button" data-kovapoint-close="kp-handshake-modal" class="button button-secondary button-large" style="flex: 1;">
                                            <?php echo esc_html__('Close', 'kovapoint-vtu'); ?>
                                        </button>
                                        <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-setup&step=2')); ?>" class="button button-primary button-large" style="flex: 2; background: #0f7640; border-color: #0f7640; font-weight: 700;">
                                            <?php echo esc_html__('Continue to Step 2', 'kovapoint-vtu'); ?> &rarr;
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                    <?php elseif (2 === $step) : ?>
                        <?php
                        $ajax_nonce = wp_create_nonce('kovapoint_onboarding_ajax');
                        ?>
                        <div id="kp-wiz-step2-wrap" data-ajax-url="<?php echo esc_attr(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr($ajax_nonce); ?>">
                        <div id="kp-wiz-step2-notice" class="notice" style="display: none; margin: 0 0 18px; padding: 12px 16px;"></div>

                        <h2 style="margin-top: 0; font-size: 18px; color: #0f172a;"><?php echo esc_html__('Storefront Pages & Optional Integrations', 'kovapoint-vtu'); ?></h2>
                        <p style="color: #64748b; font-size: 13px; margin-bottom: 18px;">
                            <?php echo esc_html__('Create your core portal pages below — they work seamlessly with any active WordPress theme (or pair cleanly with the optional KovaPoint Storefront theme).', 'kovapoint-vtu'); ?>
                        </p>

                        <!-- Optional: Elementor Free (Only if building custom layouts) -->
                        <div id="kp-elementor-card" style="border: 1px solid <?php echo $el_status['active'] ? '#bbf7d0' : '#e2e8f0'; ?>; background: <?php echo $el_status['active'] ? '#f0fdf4' : '#ffffff'; ?>; border-radius: 10px; padding: 18px; margin-bottom: 16px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                                <div style="max-width: 500px;">
                                    <div style="font-size: 15px; font-weight: 700; color: #0f172a;">
                                        Elementor Website Builder (Free)
                                        <span style="margin-left: 8px; background: #e2e8f0; color: #334155; font-size: 10px; padding: 2px 8px; border-radius: 10px; text-transform: uppercase;">
                                            <?php echo esc_html__('Optional', 'kovapoint-vtu'); ?>
                                        </span>
                                    </div>
                                    <p style="margin: 6px 0 0; font-size: 13px; color: #475569;">
                                        <?php echo esc_html__('Optional drag-and-drop builder if you prefer customizing page wrappers in Elementor instead of standard shortcodes.', 'kovapoint-vtu'); ?>
                                    </p>
                                </div>
                                <div id="kp-elementor-action-area">
                                    <?php if ($el_status['active']) : ?>
                                        <span style="color: #0f7640; font-weight: 700; font-size: 13px;">&#10003; <?php echo esc_html__('Installed & Active', 'kovapoint-vtu'); ?></span>
                                    <?php else : ?>
                                        <button type="button" id="kp-wiz-install-elementor" class="button button-secondary">
                                            <?php echo $el_status['installed'] ? esc_html__('Activate Elementor (Free)', 'kovapoint-vtu') : esc_html__('Install & Activate Elementor', 'kovapoint-vtu'); ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div id="kp-elementor-progress" style="display: none; margin-top: 14px; padding-top: 12px; border-top: 1px dashed rgba(15, 23, 42, 0.12);">
                                <div style="display: flex; justify-content: space-between; align-items: center; font-size: 12px; margin-bottom: 6px;">
                                    <span id="kp-elementor-progress-text" style="font-weight: 600; color: #0f172a;">Connecting...</span>
                                    <strong id="kp-elementor-progress-pct" style="color: #0f7640; font-family: monospace;">0%</strong>
                                </div>
                                <div style="width: 100%; height: 8px; background: #e2e8f0; border-radius: 999px; overflow: hidden;">
                                    <div id="kp-elementor-progress-bar" style="width: 0%; height: 100%; background: linear-gradient(90deg, #0f7640, #10b981); border-radius: 999px; transition: width 0.35s ease;"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Inline Portal Pages Publisher -->
                        <div style="border: 1px solid #e2e8f0; background: #ffffff; border-radius: 10px; padding: 18px; margin-bottom: 16px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
                                <div>
                                    <div style="font-size: 15px; font-weight: 700; color: #0f172a;">
                                        <?php echo esc_html__('Storefront & VTU Portal Pages', 'kovapoint-vtu'); ?>
                                    </div>
                                    <div id="kp-import-hint" style="font-size: 12px; color: #64748b; margin-top: 2px;">
                                        <?php echo esc_html__('Publish or refresh all core pages (Home, VTU Terminal, Wallet, History, Pricing).', 'kovapoint-vtu'); ?>
                                    </div>
                                </div>
                                <button type="button" id="kp-wiz-import-templates" class="button button-primary" style="background: #0f7640; border-color: #0f7640;">
                                    <?php echo esc_html__('Publish Storefront Pages', 'kovapoint-vtu'); ?>
                                </button>
                            </div>

                            <div id="kp-wiz-pages-feedback" style="display: none; margin-bottom: 12px; padding: 10px 14px; border-radius: 8px; font-size: 13px; font-weight: 600;"></div>

                            <?php
                            $cur_show_front   = get_option('show_on_front', 'posts');
                            $cur_front_id     = absint(get_option('page_on_front', 0));
                            $kp_home_id       = absint(get_option('kovapoint_home_page_id', 0));
                            $has_custom_front = ('page' === $cur_show_front && $cur_front_id > 0 && $cur_front_id !== $kp_home_id);
                            $custom_title     = $has_custom_front ? get_the_title($cur_front_id) : '';
                            ?>
                            <div style="margin-bottom: 14px; padding: 11px 14px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc;">
                                <label style="display: flex; align-items: flex-start; gap: 8px; cursor: pointer; font-size: 13px; color: #0f172a; font-weight: 600;">
                                    <input type="checkbox" id="kp-wiz-set-home-front" value="1" <?php checked(! $has_custom_front); ?> style="margin-top: 3px;" />
                                    <span>
                                        <?php echo esc_html__('Set the published Home ([kovapoint_home]) page as my default site Front Page (/)', 'kovapoint-vtu'); ?>
                                        <span style="display: block; font-size: 11.5px; font-weight: 400; color: #64748b; margin-top: 2px;">
                                            <?php
                                            if ($has_custom_front) {
                                                /* translators: %s: custom front page title */
                                                printf(esc_html__('Your site currently uses your custom Front Page "%s". Keep unchecked to keep your custom design, or check to switch to the KovaPoint Home page. Changeable anytime in Settings -> Reading.', 'kovapoint-vtu'), esc_html($custom_title ?: '#' . $cur_front_id));
                                            } else {
                                                echo esc_html__('Works with KovaPoint Storefront Theme and any WordPress theme. You can switch to your own custom-designed homepage anytime under WordPress Settings -> Reading.', 'kovapoint-vtu');
                                            }
                                            ?>
                                        </span>
                                    </span>
                                </label>
                            </div>

                            <div id="kp-wiz-pages-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 10px;">
                                <?php foreach ($page_specs as $slug => $spec) : ?>
                                    <?php
                                    $checked  = true;
                                    $existing = get_page_by_path($slug);
                                    ?>
                                    <label style="display: flex; align-items: flex-start; gap: 8px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; cursor: pointer;">
                                        <input type="checkbox" class="kp-wiz-page-cb" value="<?php echo esc_attr($slug); ?>" <?php checked($checked); ?> style="margin-top: 3px;" />
                                        <div style="min-width: 0; flex: 1;">
                                            <div style="font-weight: 700; color: #0f172a; font-size: 13px;">
                                                <?php echo esc_html($spec['title']); ?>
                                                <code style="font-size: 10px; margin-left: 4px;"><?php echo esc_html($spec['shortcode']); ?></code>
                                            </div>
                                            <div class="kp-wiz-page-link" data-slug="<?php echo esc_attr($slug); ?>" style="font-size: 11px; color: #64748b; margin-top: 2px;">
                                                <?php if ($existing && 'publish' === $existing->post_status) : ?>
                                                    <a href="<?php echo esc_url(get_permalink($existing)); ?>" target="_blank" rel="noopener noreferrer" style="color: #0f7640; font-weight: 600;">&#10003; <?php echo esc_html__('Published — View Page', 'kovapoint-vtu'); ?> &#8599;</a>
                                                <?php else : ?>
                                                    <?php echo esc_html($spec['description']); ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Optional: WooCommerce Store Checkout -->
                        <form method="post" action="">
                            <?php wp_nonce_field('kovapoint_onboarding_step'); ?>

                            <div style="border: 1px solid #e2e8f0; background: #ffffff; border-radius: 10px; padding: 18px; margin-bottom: 20px;">
                                <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
                                    <div style="max-width: 500px;">
                                        <div style="font-size: 15px; font-weight: 700; color: #0f172a;">
                                            WooCommerce Store Checkout
                                            <span style="margin-left: 8px; background: #e2e8f0; color: #334155; font-size: 10px; padding: 2px 8px; border-radius: 10px; text-transform: uppercase;">
                                                <?php echo esc_html__('Optional', 'kovapoint-vtu'); ?>
                                            </span>
                                        </div>
                                        <p style="margin: 6px 0 10px; font-size: 13px; color: #475569;">
                                            <?php echo esc_html__('Not needed for wallet funding. Enable only if you sell store products with WooCommerce and want customers to pay using their wallet balance.', 'kovapoint-vtu'); ?>
                                        </p>
                                        <label style="font-weight: 600; font-size: 13px; color: #0f172a;">
                                            <input type="checkbox" name="kovapoint_wc_wallet_checkout_enabled" value="1" <?php checked($wc_on, 'yes'); ?> />
                                            <?php
                                            /* translators: %s: value (Allow customers to pay for WooCommerce store products with "%s...) */
                                            printf(esc_html__('Allow customers to pay for WooCommerce store products with "%s Wallet"', 'kovapoint-vtu'), esc_html($biz_name)); ?>
                                        </label>
                                    </div>
                                    <div id="kp-wc-action-area">
                                        <?php if ($wc_status['active']) : ?>
                                            <span style="color: #0f7640; font-weight: 700; font-size: 13px;">&#10003; <?php echo esc_html__('WooCommerce Active', 'kovapoint-vtu'); ?></span>
                                        <?php else : ?>
                                            <button type="button" id="kp-wiz-install-wc" class="button button-secondary">
                                                <?php echo $wc_status['installed'] ? esc_html__('Activate WooCommerce', 'kovapoint-vtu') : esc_html__('Install & Activate WooCommerce', 'kovapoint-vtu'); ?>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div id="kp-wc-progress" style="display: none; margin-top: 14px; padding-top: 12px; border-top: 1px dashed rgba(15, 23, 42, 0.12);">
                                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 12px; margin-bottom: 6px;">
                                        <span id="kp-wc-progress-text" style="font-weight: 600; color: #0f172a;">Connecting...</span>
                                        <strong id="kp-wc-progress-pct" style="color: #0f7640; font-family: monospace;">0%</strong>
                                    </div>
                                    <div style="width: 100%; height: 8px; background: #e2e8f0; border-radius: 999px; overflow: hidden;">
                                        <div id="kp-wc-progress-bar" style="width: 0%; height: 100%; background: linear-gradient(90deg, #0f7640, #10b981); border-radius: 999px; transition: width 0.35s ease;"></div>
                                    </div>
                                </div>
                            </div>

                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-setup&step=1')); ?>" class="button button-secondary">&larr; <?php echo esc_html__('Back', 'kovapoint-vtu'); ?></a>
                                <button type="submit" name="wizard_action" value="save_step_2" class="button button-primary button-large" style="background: #0f7640; border-color: #0f7640;">
                                    <?php echo esc_html__('Continue to Step 3: Funding Ready', 'kovapoint-vtu'); ?> &rarr;
                                </button>
                            </div>
                        </form>
                        </div>

                    <?php elseif (3 === $step) : ?>
                        <form method="post" action="">
                            <?php wp_nonce_field('kovapoint_onboarding_step'); ?>
                            <input type="hidden" name="wizard_action" value="finish_wizard" />

                            <h2 style="margin-top: 0; font-size: 18px; color: #0f172a;"><?php echo esc_html__('Configure Customer Wallet Funding', 'kovapoint-vtu'); ?></h2>
                            <p style="color: #64748b; font-size: 13px; margin-bottom: 18px;">
                                <?php echo esc_html__('Customers fund wallets directly via your site using Paystack, Flutterwave, Monnify, PayVessel, Manual Bank Transfer, or Dedicated Virtual Accounts (optional KovaPoint VTU Pro add-on). Add an optional manual bank account now or configure payment gateway keys right after.', 'kovapoint-vtu'); ?>
                            </p>

                            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 18px; margin-bottom: 20px;">
                                <h3 style="margin: 0 0 10px; font-size: 14px; color: #0f172a;"><?php echo esc_html__('Quick Add: Manual Bank Transfer Account (Optional)', 'kovapoint-vtu'); ?></h3>
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px;">
                                    <input type="text" name="first_bank_name" placeholder="Bank Name (e.g. Moniepoint)" class="regular-text" style="width: 100%;" />
                                    <input type="text" name="first_bank_account" placeholder="Account Number (10 digits)" class="regular-text" style="width: 100%; font-family: monospace;" />
                                    <input type="text" name="first_bank_holder" placeholder="Account Name" class="regular-text" style="width: 100%;" />
                                </div>
                            </div>

                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                                <div style="display: flex; gap: 8px;">
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-setup&step=2')); ?>" class="button button-secondary">&larr; <?php echo esc_html__('Back', 'kovapoint-vtu'); ?></a>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=kovapoint-settings#kp-gateways')); ?>" class="button button-secondary">
                                        <?php echo esc_html__('Configure Paystack / Flutterwave / Monnify Keys', 'kovapoint-vtu'); ?>
                                    </a>
                                </div>
                                <button type="submit" class="button button-primary button-large" style="background: #0f7640; border-color: #0f7640;">
                                    &#10003; <?php echo esc_html__('Finish Setup & Open Dashboard', 'kovapoint-vtu'); ?>
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }
}
