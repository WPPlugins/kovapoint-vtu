<?php
/**
 * Optional WooCommerce My Account Wallet Tab Integration
 *
 * Strictly decoupled from wallet funding: customers NEVER fund their wallet via WooCommerce.
 * When WooCommerce is active and "Pay with {Business Name} Wallet" store checkout is enabled,
 * this adds a convenient "My Wallet" tab inside WooCommerce My Account.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_WC_Topup {

    /**
     * Register optional WooCommerce My Account endpoint hooks.
     */
    public static function init() {
        add_action('init', array(__CLASS__, 'register_my_account_endpoint'));
        add_filter('woocommerce_account_menu_items', array(__CLASS__, 'add_my_account_menu_item'));
        add_action('woocommerce_account_kova-wallet_endpoint', array(__CLASS__, 'render_my_account_wallet'));
    }

    /**
     * Register WooCommerce My Account /kova-wallet endpoint when WC is installed.
     */
    public static function register_my_account_endpoint() {
        if (self::is_available()) {
            add_rewrite_endpoint('kova-wallet', EP_ROOT | EP_PAGES);
        }
    }

    /**
     * Add My Wallet link inside WooCommerce My Account navigation.
     *
     * @param array $items Existing My Account items.
     * @return array
     */
    public static function add_my_account_menu_item($items) {
        if (! self::is_available()) {
            return $items;
        }

        $label_text = __('My Wallet', 'kovapoint-vtu');
        $new_items  = array();
        foreach ($items as $key => $label) {
            $new_items[$key] = $label;
            if ('dashboard' === $key) {
                $new_items['kova-wallet'] = $label_text;
            }
        }
        if (! isset($new_items['kova-wallet'])) {
            $new_items['kova-wallet'] = $label_text;
        }

        return $new_items;
    }

    /**
     * Render [kovapoint_wallet] inside WooCommerce My Account.
     */
    public static function render_my_account_wallet() {
        if (class_exists('Kovapoint_Shortcodes')) {
            Kovapoint_Shortcodes::output_wallet_portal();
        }
    }

    /**
     * Return true only if WooCommerce is active and store wallet checkout is enabled by admin.
     *
     * @return bool
     */
    public static function is_available() {
        return class_exists('WooCommerce') && 'yes' === get_option('kovapoint_wc_wallet_checkout_enabled', 'yes');
    }
}
