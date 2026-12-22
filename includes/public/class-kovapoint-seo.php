<?php
/**
 * KovaPoint Search Engine Optimization (SEO) & Indexing Guards
 *
 * 1. Enforces `noindex, nofollow` via `wp_robots` on private customer dashboard,
 *    wallet, transaction history, security, profile, and login/registration pages.
 * 2. Emits white-label meta descriptions, Open Graph, Twitter cards, and
 *    Schema.org JSON-LD on public VTU storefront & pricing pages when no
 *    third-party SEO plugin (Yoast, RankMath, AIOSEO, SEOPress) is active.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_SEO {

    /**
     * Hook WordPress robots and head meta generators.
     */
    public static function init() {
        add_filter('wp_robots', array(__CLASS__, 'filter_wp_robots'), 20);
        add_action('wp_head', array(__CLASS__, 'render_head_tags'), 5);
    }

    /**
     * Detect whether a dedicated third-party SEO plugin already manages meta/OG tags.
     *
     * @return bool
     */
    public static function has_third_party_seo() {
        return defined('WPSEO_VERSION')
            || defined('RANK_MATH_VERSION')
            || defined('AIOSEO_VERSION')
            || defined('SEOPRESS_VERSION');
    }

    /**
     * Determine whether the current page is a private authenticated portal / auth page.
     *
     * @return bool
     */
    public static function is_private_portal_page() {
        if (! is_singular('page') && ! is_page()) {
            return false;
        }

        $post_id = absint(get_queried_object_id());
        $private_option_keys = array(
            'kovapoint_dashboard_page_id',
            'kovapoint_wallet_page_id',
            'kovapoint_history_page_id',
            'kovapoint_login_page_id',
            'kovapoint_register_page_id',
            'kovapoint_security_page_id',
            'kovapoint_profile_page_id',
        );

        foreach ($private_option_keys as $opt) {
            if ($post_id > 0 && absint(get_option($opt, 0)) === $post_id) {
                return true;
            }
        }

        $post = get_post($post_id);
        if (! ($post instanceof WP_Post)) {
            return false;
        }

        $content = (string) $post->post_content;
        foreach (array(
            '[kovapoint_dashboard',
            '[kovapoint_wallet',
            '[kovapoint_transactions',
            '[kovapoint_history',
            '[kovapoint_login',
            '[kovapoint_register',
            '[kovapoint_lost_password',
            '[kovapoint_profile',
            '[kovapoint_security',
        ) as $tag) {
            if (false !== strpos($content, $tag)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prevent search engines from indexing customer portal & auth pages.
     *
     * @param array<string, bool|string> $robots WordPress robots directives.
     * @return array<string, bool|string>
     */
    public static function filter_wp_robots($robots) {
        if (self::is_private_portal_page()) {
            $robots['noindex']   = true;
            $robots['nofollow']  = true;
            $robots['noarchive'] = true;
        }
        return $robots;
    }

    /**
     * Render meta description, Open Graph, Twitter Card, and Schema.org JSON-LD on public pages.
     */
    public static function render_head_tags() {
        if (is_admin() || self::is_private_portal_page() || self::has_third_party_seo()) {
            return;
        }

        $post_id = absint(get_queried_object_id());
        $post    = $post_id ? get_post($post_id) : null;
        $content = ($post instanceof WP_Post) ? (string) $post->post_content : '';

        $is_kp_public = is_front_page()
            || ($post_id > 0 && absint(get_option('kovapoint_home_page_id', 0)) === $post_id)
            || ($post_id > 0 && absint(get_option('kovapoint_pricing_page_id', 0)) === $post_id)
            || ($post_id > 0 && absint(get_option('kovapoint_portal_page_id', 0)) === $post_id)
            || false !== strpos($content, '[kovapoint_home')
            || false !== strpos($content, '[kovapoint_pricing')
            || false !== strpos($content, '[kovapoint_vtu')
            || false !== strpos($content, '[kovapoint_own_portal');

        if (! $is_kp_public) {
            return;
        }

        $biz_name = function_exists('kovapoint_business_name') ? kovapoint_business_name() : get_bloginfo('name');
        $tagline  = trim((string) get_option('kovapoint_storefront_tagline', ''));
        $title    = wp_get_document_title();
        $url      = is_front_page() ? home_url('/') : (get_permalink($post_id) ?: home_url('/'));

        $desc = $tagline;
        if ('' === $desc) {
            $desc = sprintf(
                /* translators: %s: value (%s — Buy cheap SME data bundles, discounted airtime, electrici...) */
                __('%s — Buy cheap SME data bundles, discounted airtime, electricity tokens, cable TV subscriptions & exam PINs 24/7 with instant delivery.', 'kovapoint-vtu'),
                $biz_name
            );
        }
        $desc = wp_html_excerpt(wp_strip_all_tags($desc), 160, '');

        $img = '';
        $custom_logo_id = absint(get_theme_mod('custom_logo', 0));
        if ($custom_logo_id) {
            $img = (string) wp_get_attachment_image_url($custom_logo_id, 'full');
        }
        if ('' === $img) {
            $img = (string) get_site_icon_url(512);
        }
        if ('' === $img) {
            $img = plugins_url('assets/images/icon-green.png', KOVAPOINT_VTU_FILE);
        }

        echo "\n<!-- KovaPoint VTU SEO Meta -->\n";
        echo '<meta name="description" content="' . esc_attr($desc) . '" />' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr($biz_name) . '" />' . "\n";
        echo '<meta property="og:type" content="website" />' . "\n";
        echo '<meta property="og:title" content="' . esc_attr($title) . '" />' . "\n";
        echo '<meta property="og:description" content="' . esc_attr($desc) . '" />' . "\n";
        echo '<meta property="og:url" content="' . esc_url($url) . '" />' . "\n";
        if ('' !== $img) {
            echo '<meta property="og:image" content="' . esc_url($img) . '" />' . "\n";
        }
        echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
        echo '<meta name="twitter:title" content="' . esc_attr($title) . '" />' . "\n";
        echo '<meta name="twitter:description" content="' . esc_attr($desc) . '" />' . "\n";
        if ('' !== $img) {
            echo '<meta name="twitter:image" content="' . esc_url($img) . '" />' . "\n";
        }

        $schema = array(
            '@context' => 'https://schema.org',
            '@type'    => 'Organization',
            'name'     => $biz_name,
            'url'      => home_url('/'),
            'description' => $desc,
        );
        if ('' !== $img) {
            $schema['logo'] = $img;
        }
        echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>' . "\n";
    }
}
