<?php
/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation,
 * specifically database schema provisioning for wallets and transaction ledgers.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Activator {

    /**
     * Current schema version checked automatically after in-place plugin updates.
     */
    const DB_VERSION = '1.2.2';

    /**
     * Run table creation and initial configuration migrations.
     */
    public static function activate() {
        self::create_tables();

        // Mark DB version
        update_option('kovapoint_vtu_db_version', self::DB_VERSION);

        self::ensure_default_options();
        self::migrate_legacy_manual_banks();

        // Trigger interactive Onboarding Wizard redirect once (pages require explicit admin permission)
        if ('yes' !== get_option('kovapoint_onboarding_completed', 'no')) {
            set_transient('kovapoint_do_activation_redirect', '1', 60);
        }
    }

    /**
     * Automatically run non-destructive dbDelta migrations after WordPress in-place updates.
     */
    public static function maybe_upgrade() {
        $installed = (string) get_option('kovapoint_vtu_db_version', '0.0.0');
        if (version_compare($installed, self::DB_VERSION, '>=')) {
            return;
        }

        self::create_tables();
        self::ensure_default_options();
        self::migrate_legacy_manual_banks();
        self::strip_auto_elementor_from_app_pages();
        self::retire_legacy_vtu_portal_page();
        update_option('kovapoint_vtu_db_version', self::DB_VERSION);
    }

    /**
     * Remove legacy auto-provisioned /vtu-portal/ page and its nav menu links
     * (all self-service flows live inside the unified /dashboard/ shell).
     */
    public static function retire_legacy_vtu_portal_page() {
        $legacy_id = absint(get_option('kovapoint_portal_page_id', 0));
        $by_path   = get_page_by_path('vtu-portal');
        $target_id = 0;

        if ($legacy_id && (self::is_owned_portal_page($legacy_id) || false !== strpos((string) get_post_field('post_content', $legacy_id), '[kovapoint_vtu'))) {
            $target_id = $legacy_id;
        } elseif ($by_path && self::is_owned_portal_page($by_path->ID)) {
            $target_id = absint($by_path->ID);
        }

        if ($target_id) {
            if (! empty($GLOBALS['wp_rewrite']) && did_action('init') && function_exists('wp_get_nav_menus')) {
                foreach (wp_get_nav_menus() as $menu) {
                    $items = wp_get_nav_menu_items($menu->term_id);
                    if (! empty($items)) {
                        foreach ($items as $item) {
                            if ((int) ($item->object_id ?? 0) === $target_id) {
                                wp_delete_post($item->ID, true);
                            }
                        }
                    }
                }
            }

            $post_obj = get_post($target_id);
            if ($post_obj && 'page' === $post_obj->post_type && (self::is_owned_portal_page($target_id) || false !== strpos((string) $post_obj->post_content, '[kovapoint_vtu'))) {
                wp_trash_post($target_id);
            }
        }

        delete_option('kovapoint_portal_page_id');
    }

    /**
     * Remove auto-generated boxed Elementor builder meta from full-app portal pages
     * (Dashboard, Home, Login, Register, Reset Password) so they render full-bleed.
     */
    public static function strip_auto_elementor_from_app_pages() {
        $all_specs       = self::get_portal_page_specs();
        $app_shell_slugs = array('home', 'dashboard', 'login', 'register', 'reset-password');

        foreach ($app_shell_slugs as $slug) {
            if (! isset($all_specs[$slug])) {
                continue;
            }
            $spec    = $all_specs[$slug];
            $page_id = absint(get_option($spec['option_key'], 0));
            if (! $page_id || ! self::is_owned_portal_page($page_id)) {
                continue;
            }

            $raw_data = (string) get_post_meta($page_id, '_elementor_data', true);
            $auto_id  = substr(md5($slug . '_sec_1'), 0, 8);
            if ('' !== $raw_data && false !== strpos($raw_data, $auto_id)) {
                delete_post_meta($page_id, '_elementor_edit_mode');
                delete_post_meta($page_id, '_elementor_data');
                delete_post_meta($page_id, '_elementor_template_type');
                delete_post_meta($page_id, '_elementor_version');
            }
        }
    }

    /**
     * Provision default plugin options non-destructively when absent.
     */
    protected static function ensure_default_options() {
        if (! get_option('kovapoint_api_url')) {
            update_option('kovapoint_api_url', KOVAPOINT_DEFAULT_API_URL);
        }
        if (! get_option('kovapoint_currency')) {
            update_option('kovapoint_currency', 'NGN');
        }
        if (! get_option('kovapoint_currency_symbol')) {
            update_option('kovapoint_currency_symbol', '₦');
        }
        if ('' === trim((string) get_option('kovapoint_business_name', ''))) {
            update_option('kovapoint_business_name', sanitize_text_field(get_bloginfo('name')));
        }
        if (false === get_option('kovapoint_wc_wallet_checkout_enabled', false)) {
            update_option('kovapoint_wc_wallet_checkout_enabled', 'yes');
        }
        if (false === get_option('kovapoint_delete_data_on_uninstall', false)) {
            update_option('kovapoint_delete_data_on_uninstall', 'no');
        }
        if (false === get_option('kovapoint_email_notifications_enabled', false)) {
            update_option('kovapoint_email_notifications_enabled', 'yes');
        }
        if (false === get_option('kovapoint_own_portal_enabled', false)) {
            update_option('kovapoint_own_portal_enabled', '0');
        }
    }

    /**
     * Create custom database tables safely via dbDelta.
     */
    public static function create_tables() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();

        // 1. Wallets Table
        $wallets_table = $wpdb->prefix . 'kovapoint_wallets';
        $sql_wallets = "CREATE TABLE $wallets_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            balance decimal(14,2) NOT NULL DEFAULT 0.00,
            pin_hash varchar(255) DEFAULT NULL,
            pin_failed_attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
            pin_locked_until datetime DEFAULT NULL,
            dva_account_number varchar(50) DEFAULT NULL,
            dva_bank_name varchar(100) DEFAULT NULL,
            dva_account_name varchar(150) DEFAULT NULL,
            status varchar(20) NOT NULL DEFAULT 'active',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY user_id (user_id),
            KEY status (status)
        ) $charset_collate;";
        dbDelta($sql_wallets);

        // 2. Transactions & Ledger Table
        $transactions_table = $wpdb->prefix . 'kovapoint_transactions';
        $sql_transactions = "CREATE TABLE $transactions_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            reference varchar(64) NOT NULL,
            type varchar(20) NOT NULL DEFAULT 'debit',
            service_code varchar(50) DEFAULT NULL,
            description text NOT NULL,
            recipient varchar(100) DEFAULT NULL,
            amount decimal(14,2) NOT NULL,
            fee decimal(14,2) NOT NULL DEFAULT 0.00,
            balance_before decimal(14,2) NOT NULL,
            balance_after decimal(14,2) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'successful',
            channel varchar(30) NOT NULL DEFAULT 'web_terminal',
            metadata longtext DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY reference (reference),
            KEY user_id (user_id),
            KEY status (status),
            KEY service_code (service_code),
            KEY created_at (created_at)
        ) $charset_collate;";
        dbDelta($sql_transactions);

        // 3. Dedicated Virtual Accounts Table (Pro / Enterprise tier)
        $dva_table = $wpdb->prefix . 'kovapoint_virtual_accounts';
        $sql_dva = "CREATE TABLE $dva_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            provider varchar(30) NOT NULL DEFAULT 'monnify',
            bank_name varchar(120) NOT NULL,
            bank_code varchar(30) DEFAULT NULL,
            account_number varchar(30) NOT NULL,
            account_name varchar(160) NOT NULL,
            account_reference varchar(100) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'active',
            raw_meta longtext DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY account_number (account_number),
            KEY user_id (user_id),
            KEY account_reference (account_reference),
            KEY status (status)
        ) $charset_collate;";
        dbDelta($sql_dva);

        // 4. Payment Webhook Logs & Idempotent Replay Table
        $wh_table = $wpdb->prefix . 'kovapoint_webhook_logs';
        $sql_wh   = "CREATE TABLE $wh_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            provider varchar(40) NOT NULL,
            event_type varchar(100) DEFAULT NULL,
            event_reference varchar(150) NOT NULL,
            payload longtext NOT NULL,
            status varchar(30) NOT NULL DEFAULT 'received',
            resolved_user_id bigint(20) unsigned DEFAULT NULL,
            account_number varchar(40) DEFAULT NULL,
            amount decimal(14,2) NOT NULL DEFAULT 0.00,
            error_message text DEFAULT NULL,
            ip_address varchar(45) DEFAULT NULL,
            replayed_by bigint(20) unsigned DEFAULT NULL,
            replay_count int(11) unsigned NOT NULL DEFAULT 0,
            processed_at datetime DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY provider_ref (provider, event_reference),
            KEY status (status),
            KEY resolved_user_id (resolved_user_id)
        ) $charset_collate;";
        dbDelta($sql_wh);
    }

    /**
     * Verify whether a WordPress Page ID was explicitly created and owned by this plugin.
     *
     * @param int $post_id WordPress Post ID.
     * @return bool
     */
    public static function is_owned_portal_page($post_id) {
        $post_id = absint($post_id);
        if (! $post_id || 'page' !== get_post_type($post_id)) {
            return false;
        }
        return '' !== trim((string) get_post_meta($post_id, '_kovapoint_owned_page', true));
    }

    /**
     * Stamp plugin ownership post meta onto a KovaPoint-created portal page.
     *
     * @param int    $post_id WordPress Page ID.
     * @param string $slug    Canonical portal page slug key.
     */
    public static function mark_owned_portal_page($post_id, $slug) {
        $post_id = absint($post_id);
        if ($post_id && 'page' === get_post_type($post_id)) {
            update_post_meta($post_id, '_kovapoint_owned_page', sanitize_key((string) $slug));
            $tracked = get_option('kovapoint_owned_page_ids', array());
            if (! is_array($tracked)) {
                $tracked = array();
            }
            if (! in_array($post_id, $tracked, true)) {
                $tracked[] = $post_id;
                update_option('kovapoint_owned_page_ids', array_values(array_map('absint', $tracked)), false);
            }
        }
    }

    /**
     * Permanently delete all plugin database tables, plugin-owned portal pages, Elementor templates, and options.
     *
     * @param bool $recreate_empty_tables Recreate empty schema tables (used during clean re-install).
     */
    public static function purge_all_data($recreate_empty_tables = false) {
        global $wpdb;

        // 1. Delete provisioned portal pages strictly verified as KovaPoint-owned
        $page_option_keys = array_merge(
            array('kovapoint_portal_page_id'),
            array_column(self::get_portal_page_specs(), 'option_key')
        );
        $candidate_ids = array();
        foreach (array_unique($page_option_keys) as $opt) {
            $pid = absint(get_option($opt, 0));
            if ($pid) {
                $candidate_ids[] = $pid;
            }
        }

        $tracked_ids = get_option('kovapoint_owned_page_ids', array());
        if (is_array($tracked_ids)) {
            foreach ($tracked_ids as $tid) {
                if (absint($tid)) {
                    $candidate_ids[] = absint($tid);
                }
            }
        }

        foreach (self::get_portal_page_specs() as $slug => $spec) {
            foreach (array($spec['slug'], 'kovapoint-' . $spec['slug']) as $path_slug) {
                $page = get_page_by_path($path_slug);
                if ($page instanceof WP_Post) {
                    $candidate_ids[] = absint($page->ID);
                }
            }
        }

        $deleted_ids = array();
        foreach (array_unique($candidate_ids) as $cid) {
            if ($cid && self::is_owned_portal_page($cid) && ! in_array($cid, $deleted_ids, true)) {
                wp_delete_post($cid, true);
                $deleted_ids[] = $cid;
            }
        }

        // Delete any Elementor Library templates created by the plugin
        $el_templates = get_posts(array(
            'post_type'      => 'elementor_library',
            'post_status'    => 'any',
            'posts_per_page' => 200,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ));
        if (! empty($el_templates)) {
            foreach ($el_templates as $tpl_id) {
                if ('1' === (string) get_post_meta((int) $tpl_id, '_kovapoint_template', true)) {
                    wp_delete_post((int) $tpl_id, true);
                }
            }
        }

        // 2. Drop custom plugin database tables
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Explicit uninstall schema teardown requested by admin.
        $wpdb->query("DROP TABLE IF EXISTS `{$wpdb->prefix}kovapoint_wallets`");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Explicit uninstall schema teardown requested by admin.
        $wpdb->query("DROP TABLE IF EXISTS `{$wpdb->prefix}kovapoint_transactions`");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Explicit uninstall schema teardown requested by admin.
        $wpdb->query("DROP TABLE IF EXISTS `{$wpdb->prefix}kovapoint_virtual_accounts`");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Explicit uninstall schema teardown requested by admin.
        $wpdb->query("DROP TABLE IF EXISTS `{$wpdb->prefix}kovapoint_webhook_logs`");

        // 3. Remove all plugin options & transients
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table query requiring live uncached data.
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'kovapoint_%' OR option_name LIKE '_transient_kovapoint_%' OR option_name LIKE '_transient_timeout_kovapoint_%'");
        delete_option('woocommerce_kovapoint_wallet_settings');

        // 4. Optional clean re-install table rebuild
        if ($recreate_empty_tables) {
            self::create_tables();
            update_option('kovapoint_vtu_db_version', self::DB_VERSION);
            self::ensure_default_options();
        }
    }

    /**
     * Migrate legacy single-bank option into multi-account array without overwriting existing entries.
     */
    public static function migrate_legacy_manual_banks() {
        $existing = get_option('kovapoint_manual_bank_accounts', null);
        if (is_array($existing) && ! empty($existing)) {
            return;
        }

        $bname = trim((string) get_option('kovapoint_manual_bank_name', ''));
        $bacct = trim((string) get_option('kovapoint_manual_account_number', ''));
        $bhold = trim((string) get_option('kovapoint_manual_account_name', ''));

        if (! empty($bname) && ! empty($bacct)) {
            update_option('kovapoint_manual_bank_accounts', array(
                array(
                    'bank_name'      => sanitize_text_field($bname),
                    'account_number' => sanitize_text_field($bacct),
                    'account_name'   => sanitize_text_field($bhold),
                ),
            ));
        } elseif (! is_array($existing)) {
            update_option('kovapoint_manual_bank_accounts', array());
        }
    }

    /**
     * Return canonical specification of optional storefront portal pages.
     *
     * @return array<string, array<string, string>>
     */
    public static function get_portal_page_specs() {
        return array(
            'home' => array(
                'option_key'  => 'kovapoint_home_page_id',
                'tag'         => 'KP Home',
                'title'       => 'Home',
                'slug'        => 'home',
                'shortcode'   => '[kovapoint_home]',
                'description' => 'White-labeled Edata-style Storefront Homepage showing services active for your tier.',
            ),
            'dashboard' => array(
                'option_key'  => 'kovapoint_dashboard_page_id',
                'tag'         => 'KP Dashboard',
                'title'       => 'Dashboard',
                'slug'        => 'dashboard',
                'shortcode'   => '[kovapoint_dashboard]',
                'description' => 'Logged-in User & Reseller Dashboard with sidebar, wallet/bank cards & separated service screens.',
            ),
            'login' => array(
                'option_key'  => 'kovapoint_login_page_id',
                'tag'         => 'KP Login',
                'title'       => 'Sign In',
                'slug'        => 'login',
                'shortcode'   => '[kovapoint_login]',
                'description' => 'White-labeled Sign-In page linked directly to WordPress Core user accounts.',
            ),
            'register' => array(
                'option_key'  => 'kovapoint_register_page_id',
                'tag'         => 'KP Register',
                'title'       => 'Create Account',
                'slug'        => 'register',
                'shortcode'   => '[kovapoint_register]',
                'description' => 'White-labeled Registration page creating genuine WordPress users in WP Admin -> Users.',
            ),
            'reset-password' => array(
                'option_key'  => 'kovapoint_lostpassword_page_id',
                'tag'         => 'KP Reset Password',
                'title'       => 'Reset Password',
                'slug'        => 'reset-password',
                'shortcode'   => '[kovapoint_lost_password]',
                'description' => 'White-labeled Password Reset page linked to WordPress email reset links.',
            ),
            'my-wallet' => array(
                'option_key'  => 'kovapoint_wallet_page_id',
                'tag'         => 'KP Wallet',
                'title'       => 'My Wallet',
                'slug'        => 'my-wallet',
                'shortcode'   => '[kovapoint_wallet]',
                'description' => 'Dedicated customer wallet funding portal (Auto Wallet, Card Checkout & Manual Transfer).',
            ),
            'vtu-transactions' => array(
                'option_key'  => 'kovapoint_history_page_id',
                'tag'         => 'KP Transactions',
                'title'       => 'Transaction History',
                'slug'        => 'vtu-transactions',
                'shortcode'   => '[kovapoint_transactions]',
                'description' => 'Searchable customer ledger and printable transaction receipts.',
            ),
            'vtu-pricing' => array(
                'option_key'  => 'kovapoint_pricing_page_id',
                'tag'         => 'KP Pricing',
                'title'       => 'Service Pricing',
                'slug'        => 'vtu-pricing',
                'shortcode'   => '[kovapoint_pricing]',
                'description' => 'Live public retail price list synchronized with your markup rules.',
            ),
        );
    }

    /**
     * Label KovaPoint portal pages cleanly in the WP Admin -> Pages list (KP Login, KP Dashboard, etc.).
     *
     * @param array<string, string> $post_states Existing post states.
     * @param WP_Post               $post        Current page object.
     * @return array<string, string>
     */
    public static function filter_display_post_states($post_states, $post) {
        if (! is_object($post) || 'page' !== ($post->post_type ?? '')) {
            return $post_states;
        }
        $specs = self::get_portal_page_specs();
        foreach ($specs as $slug => $spec) {
            $opt_id = absint(get_option($spec['option_key'], 0));
            $sc     = (string) ($spec['shortcode'] ?? '');
            if (($opt_id && absint($post->ID) === $opt_id) || ($sc && false !== strpos((string) $post->post_content, $sc))) {
                $post_states['kovapoint_' . $slug] = $spec['tag'];
                break;
            }
        }
        return $post_states;
    }

    /**
     * Create selected storefront portal pages explicitly requested by admin (optionally built with Free Elementor JSON).
     *
     * @param array|null $selected_slugs Slugs to create (null creates the 3 core pages).
     * @param bool       $use_elementor  Attach Free Elementor template layout when Elementor is active.
     * @return array<string, int> Created/verified page IDs keyed by option name.
     */
    public static function ensure_portal_pages($selected_slugs = null, $use_elementor = true) {
        $all_specs = self::get_portal_page_specs();
        if (null === $selected_slugs) {
            $selected_slugs = array('dashboard', 'my-wallet', 'vtu-transactions');
        }
        $selected_slugs = array_map('sanitize_key', (array) $selected_slugs);

        if (! function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $elementor_ready = $use_elementor && class_exists('Kovapoint_Elementor') && (did_action('elementor/loaded') || is_plugin_active('elementor/elementor.php'));
        $app_shell_slugs = array('home', 'dashboard', 'login', 'register', 'reset-password');
        $results         = array();
        $created_any     = false;

        foreach ($selected_slugs as $slug) {
            if (! isset($all_specs[$slug])) {
                continue;
            }
            $spec            = $all_specs[$slug];
            $option_key      = $spec['option_key'];
            $allow_elementor = $elementor_ready && ! in_array($slug, $app_shell_slugs, true);

            $page_id = absint(get_option($option_key, 0));
            if ($page_id && 'page' === get_post_type($page_id) && 'publish' === get_post_status($page_id)) {
                if ($allow_elementor && self::is_owned_portal_page($page_id) && '' === get_post_meta($page_id, '_elementor_edit_mode', true)) {
                    Kovapoint_Elementor::apply_free_template_to_page($page_id, $slug, $spec);
                }
                $results[$option_key] = $page_id;
                continue;
            }

            $target_slug = $spec['slug'];
            $existing    = get_page_by_path($spec['slug']);
            if ($existing && 'trash' !== $existing->post_status) {
                if (self::is_owned_portal_page($existing->ID)) {
                    update_option($option_key, absint($existing->ID));
                    if ($allow_elementor && '' === get_post_meta($existing->ID, '_elementor_edit_mode', true)) {
                        Kovapoint_Elementor::apply_free_template_to_page(absint($existing->ID), $slug, $spec);
                    }
                    $results[$option_key] = absint($existing->ID);
                    continue;
                }

                // Never adopt or overwrite an existing site page we do not own; look for or create a dedicated KovaPoint slug instead.
                $target_slug = 'kovapoint-' . $spec['slug'];
                $owned_alt   = get_page_by_path($target_slug);
                if ($owned_alt && 'trash' !== $owned_alt->post_status && self::is_owned_portal_page($owned_alt->ID)) {
                    update_option($option_key, absint($owned_alt->ID));
                    if ($allow_elementor && '' === get_post_meta($owned_alt->ID, '_elementor_edit_mode', true)) {
                        Kovapoint_Elementor::apply_free_template_to_page(absint($owned_alt->ID), $slug, $spec);
                    }
                    $results[$option_key] = absint($owned_alt->ID);
                    continue;
                }
            }

            $created_id = wp_insert_post(array(
                'post_title'   => $spec['title'],
                'post_name'    => $target_slug,
                'post_content' => $spec['shortcode'],
                'post_status'  => 'publish',
                'post_type'    => 'page',
            ));

            if ($created_id && ! is_wp_error($created_id)) {
                self::mark_owned_portal_page(absint($created_id), $slug);
                update_option($option_key, absint($created_id));
                if ($allow_elementor) {
                    Kovapoint_Elementor::apply_free_template_to_page(absint($created_id), $slug, $spec);
                }
                $results[$option_key] = absint($created_id);
                $created_any          = true;
            }
        }

        // Flush rules cleanly only when new pages were created — never alter the site's permalink_structure setting.
        if ($created_any) {
            flush_rewrite_rules(false);
        }

        return $results;
    }

    /**
     * Back up existing WordPress Reading front-page configuration once and point `/` to the theme Homepage.
     * Only executes on explicit theme activation or wizard trigger so user overrides afterwards are preserved.
     *
     * @param int $home_page_id Published WordPress Page ID containing the storefront homepage.
     */
    public static function set_storefront_homepage($home_page_id) {
        $home_page_id = absint($home_page_id);
        if (! $home_page_id || 'page' !== get_post_type($home_page_id)) {
            return false;
        }

        if (false === get_option('kovapoint_prev_front_page', false)) {
            update_option('kovapoint_prev_front_page', array(
                'show_on_front' => get_option('show_on_front', 'posts'),
                'page_on_front' => absint(get_option('page_on_front', 0)),
            ), false);
        }

        update_option('show_on_front', 'page');
        update_option('page_on_front', $home_page_id);
        return true;
    }
}
