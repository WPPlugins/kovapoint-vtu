<?php
/**
 * KovaPoint Free-Compatible Elementor Integration & Page Builder Layouts
 *
 * Uses strictly FREE Elementor core elements (Section, Column, Heading, Text Editor,
 * Shortcode, and lightweight KovaPoint Free widgets) so site owners never require
 * Elementor Pro.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Elementor {

    /**
     * Hook into Elementor when available.
     */
    public static function init() {
        add_action('elementor/elements/categories_registered', array(__CLASS__, 'register_category'));
        add_action('elementor/widgets/register', array(__CLASS__, 'register_widgets'));
    }

    /**
     * Register widget category using merchant's Business Name.
     *
     * @param \Elementor\Elements_Manager $elements_manager Elementor manager.
     */
    public static function register_category($elements_manager) {
        $biz_name = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        $elements_manager->add_category('kovapoint-portal', array(
            /* translators: %s: value (%s Self-Service) */
            'title' => sprintf(__('%s Self-Service', 'kovapoint-vtu'), $biz_name),
            'icon'  => 'eicon-wallet',
        ));
    }

    /**
     * Register lightweight free Elementor widgets wrapping KovaPoint shortcodes.
     *
     * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
     */
    public static function register_widgets($widgets_manager) {
        if (! class_exists('\Elementor\Widget_Base')) {
            return;
        }

        if (! class_exists('Kovapoint_Elementor_Shortcode_Widget')) {
            require_once KOVAPOINT_VTU_DIR . 'includes/elementor/class-kovapoint-elementor-widget.php';
        }

        $specs = array(
            array(
                'slug'      => 'kovapoint_vtu_terminal',
                'title'     => __('VTU & Digital Portal Terminal', 'kovapoint-vtu'),
                'icon'      => 'eicon-flash',
                'shortcode' => '[kovapoint_vtu]',
            ),
            array(
                'slug'      => 'kovapoint_wallet_card',
                'title'     => __('Digital Wallet & Multi-Method Funding', 'kovapoint-vtu'),
                'icon'      => 'eicon-wallet',
                'shortcode' => '[kovapoint_wallet]',
            ),
            array(
                'slug'      => 'kovapoint_tx_history',
                'title'     => __('Transaction History & Receipts', 'kovapoint-vtu'),
                'icon'      => 'eicon-post-list',
                'shortcode' => '[kovapoint_transactions]',
            ),
            array(
                'slug'      => 'kovapoint_rate_table',
                'title'     => __('Live Retail Pricebook', 'kovapoint-vtu'),
                'icon'      => 'eicon-price-table',
                'shortcode' => '[kovapoint_pricing]',
            ),
        );

        foreach ($specs as $spec) {
            $widgets_manager->register(new Kovapoint_Elementor_Shortcode_Widget(array(), array(), $spec));
        }
    }

    /**
     * Build 100% Free Elementor JSON structure (Section -> Column -> Heading/Text/Shortcode).
     * Never emits any Elementor Pro element types.
     *
     * @param string $slug Page slug.
     * @param array  $spec Page metadata array.
     * @return array
     */
    public static function build_free_page_data($slug, $spec = array()) {
        $biz_name  = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        $shortcode = $spec['shortcode'] ?? '[kovapoint_vtu]';

        $hero_titles = array(
            /* translators: %s: value (%s Instant Recharge & Digital Hub) */
            'vtu-portal'       => sprintf(__('%s Instant Recharge & Digital Hub', 'kovapoint-vtu'), $biz_name),
            /* translators: %s: value (%s Digital Wallet & Funding) */
            'my-wallet'        => sprintf(__('%s Digital Wallet & Funding', 'kovapoint-vtu'), $biz_name),
            /* translators: %s: value (%s Transaction History & Receipts) */
            'vtu-transactions' => sprintf(__('%s Transaction History & Receipts', 'kovapoint-vtu'), $biz_name),
            /* translators: %s: value (%s Live Rates & Plans) */
            'vtu-pricing'      => sprintf(__('%s Live Rates & Plans', 'kovapoint-vtu'), $biz_name),
        );

        $hero_subtitles = array(
            'vtu-portal'       => __('Fund your wallet, recharge airtime, purchase SME/Direct data bundles, and download instant receipts.', 'kovapoint-vtu'),
            'my-wallet'        => __('Top up seamlessly via bank transfer, instant card/bank checkout, or dedicated bank account.', 'kovapoint-vtu'),
            'vtu-transactions' => __('Inspect all deposits, telecom purchases, and printable payment receipts in real time.', 'kovapoint-vtu'),
            'vtu-pricing'      => __('Transparent live pricing across MTN, Airtel, Glo, and 9mobile bundles.', 'kovapoint-vtu'),
        );

        $heading_text = $hero_titles[$slug] ?? ($spec['title'] ?? $biz_name);
        $sub_text     = $hero_subtitles[$slug] ?? '';

        $app_shell_slugs = array('home', 'dashboard', 'login', 'register', 'reset-password');
        if (in_array($slug, $app_shell_slugs, true)) {
            return array(
                array(
                    'id'       => substr(md5($slug . '_sec_1'), 0, 8),
                    'elType'   => 'section',
                    'settings' => array(
                        'layout'  => 'full_width',
                        'padding' => array(
                            'unit'   => 'px',
                            'top'    => '0',
                            'right'  => '0',
                            'bottom' => '0',
                            'left'   => '0',
                        ),
                    ),
                    'elements' => array(
                        array(
                            'id'       => substr(md5($slug . '_col_1'), 0, 8),
                            'elType'   => 'column',
                            'settings' => array(
                                '_column_size' => 100,
                            ),
                            'elements' => array(
                                array(
                                    'id'         => substr(md5($slug . '_sc'), 0, 8),
                                    'elType'     => 'widget',
                                    'widgetType' => 'shortcode',
                                    'settings'   => array(
                                        'shortcode' => $shortcode,
                                    ),
                                ),
                            ),
                        ),
                    ),
                ),
            );
        }

        return array(
            array(
                'id'       => substr(md5($slug . '_sec_1'), 0, 8),
                'elType'   => 'section',
                'settings' => array(
                    'layout'  => 'boxed',
                    'padding' => array(
                        'unit'   => 'px',
                        'top'    => '28',
                        'right'  => '16',
                        'bottom' => '40',
                        'left'   => '16',
                    ),
                ),
                'elements' => array(
                    array(
                        'id'       => substr(md5($slug . '_col_1'), 0, 8),
                        'elType'   => 'column',
                        'settings' => array(
                            '_column_size' => 100,
                        ),
                        'elements' => array(
                            array(
                                'id'         => substr(md5($slug . '_hd'), 0, 8),
                                'elType'     => 'widget',
                                'widgetType' => 'heading',
                                'settings'   => array(
                                    'title'       => $heading_text,
                                    'align'       => 'center',
                                    'header_size' => 'h2',
                                ),
                            ),
                            array(
                                'id'         => substr(md5($slug . '_txt'), 0, 8),
                                'elType'     => 'widget',
                                'widgetType' => 'text-editor',
                                'settings'   => array(
                                    'editor' => '<p style="text-align:center;color:#64748b;max-width:640px;margin:0 auto 20px;">' . esc_html($sub_text) . '</p>',
                                ),
                            ),
                            array(
                                'id'         => substr(md5($slug . '_sc'), 0, 8),
                                'elType'     => 'widget',
                                'widgetType' => 'shortcode',
                                'settings'   => array(
                                    'shortcode' => $shortcode,
                                ),
                            ),
                        ),
                    ),
                ),
            ),
        );
    }

    /**
     * Save Elementor Free template metadata onto a provisioned WordPress page.
     *
     * @param int    $page_id WordPress Page ID.
     * @param string $slug    Page slug.
     * @param array  $spec    Page spec.
     */
    public static function apply_free_template_to_page($page_id, $slug, $spec = array()) {
        $page_id = absint($page_id);
        if (! $page_id) {
            return;
        }

        $data    = self::build_free_page_data($slug, $spec);
        $version = defined('ELEMENTOR_VERSION') ? ELEMENTOR_VERSION : '3.20.0';

        update_post_meta($page_id, '_elementor_edit_mode', 'builder');
        update_post_meta($page_id, '_elementor_template_type', 'wp-page');
        update_post_meta($page_id, '_elementor_version', $version);
        update_post_meta($page_id, '_elementor_data', wp_slash(wp_json_encode($data)));
    }
}
