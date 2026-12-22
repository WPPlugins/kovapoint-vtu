<?php
/**
 * KovaPoint Native Gutenberg Block Wrappers
 *
 * Exposes native WordPress Block Editor (Gutenberg & Full Site Editing) blocks
 * wrapping KovaPoint storefront and VTU shortcodes with server-side rendering.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Blocks {

    /**
     * Hook Gutenberg block category and block registration.
     */
    public static function init() {
        add_filter('block_categories_all', array(__CLASS__, 'register_category'), 10, 2);
        add_action('init', array(__CLASS__, 'register_blocks'), 20);
    }

    /**
     * Add KovaPoint VTU category to the WordPress Block Inserter.
     *
     * @param array<int, array<string, mixed>> $categories Existing categories.
     * @return array<int, array<string, mixed>>
     */
    public static function register_category($categories) {
        $biz_name = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');

        return array_merge(
            array(
                array(
                    'slug'  => 'kovapoint-vtu',
                    'title' => $biz_name,
                    'icon'  => 'smartphone',
                ),
            ),
            $categories
        );
    }

    /**
     * Register all native Gutenberg server-rendered blocks cleanly.
     */
    public static function register_blocks() {
        if (! function_exists('register_block_type')) {
            return;
        }

        wp_register_script(
            'kovapoint-blocks-editor',
            KOVAPOINT_VTU_URL . 'assets/js/kovapoint-blocks.js',
            array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n'),
            KOVAPOINT_VTU_VERSION,
            true
        );

        $blocks = array(
            'kovapoint/home' => array(
                'tag'      => 'kovapoint_home',
                'supports' => array('align' => array('wide', 'full')),
            ),
            'kovapoint/vtu' => array(
                'tag'        => 'kovapoint_vtu',
                'attributes' => array(
                    'default_network' => array('type' => 'string', 'default' => 'mtn'),
                    'default_mode'    => array('type' => 'string', 'default' => 'airtime'),
                    'single'          => array('type' => 'string', 'default' => ''),
                ),
                'supports'   => array('align' => array('wide')),
            ),
            'kovapoint/pricing' => array(
                'tag'        => 'kovapoint_pricing',
                'attributes' => array(
                    'service' => array('type' => 'string', 'default' => 'all'),
                    'company' => array('type' => 'string', 'default' => 'all'),
                ),
                'supports'   => array('align' => array('wide', 'full')),
            ),
            'kovapoint/wallet' => array(
                'tag'      => 'kovapoint_wallet',
                'supports' => array('align' => array('wide')),
            ),
            'kovapoint/dashboard' => array(
                'tag'      => 'kovapoint_dashboard',
                'supports' => array('align' => array('full')),
            ),
            'kovapoint/own-portal' => array(
                'tag'      => 'kovapoint_own_portal',
                'supports' => array('align' => array('wide', 'full')),
            ),
        );

        foreach ($blocks as $name => $spec) {
            $tag = $spec['tag'];
            register_block_type($name, array(
                'api_version'     => 2,
                'editor_script'   => 'kovapoint-blocks-editor',
                'attributes'      => $spec['attributes'] ?? array(),
                'supports'        => $spec['supports'] ?? array(),
                'render_callback' => function ($attributes = array()) use ($tag) {
                    $pairs = array();
                    if (is_array($attributes)) {
                        foreach ($attributes as $k => $v) {
                            if (is_scalar($v) && '' !== (string) $v && 'align' !== $k) {
                                $pairs[] = sanitize_key($k) . '="' . esc_attr((string) $v) . '"';
                            }
                        }
                    }
                    $sc = '[' . $tag . (! empty($pairs) ? ' ' . implode(' ', $pairs) : '') . ']';
                    return do_shortcode($sc);
                },
            ));
        }
    }
}
