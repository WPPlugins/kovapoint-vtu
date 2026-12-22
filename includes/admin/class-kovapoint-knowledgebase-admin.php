<?php
/**
 * KovaPoint Knowledgebase Video Tutorial Library (WordPress Admin Menu)
 *
 * Adds "Knowledgebase" under KovaPoint VTU displaying all uploaded how-to videos
 * (Cloudflare R2 MP4 streams and YouTube guides) synced from KovaPoint.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Knowledgebase_Admin {

    /**
     * Hook Knowledgebase submenu page.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'register_menu'), 34);
    }

    /**
     * Register KovaPoint VTU -> Knowledgebase submenu page.
     */
    public static function register_menu() {
        add_submenu_page(
            null,
            __('Knowledgebase & Video Guides', 'kovapoint-vtu'),
            __('Knowledgebase', 'kovapoint-vtu'),
            'manage_options',
            'kovapoint-knowledgebase',
            array(__CLASS__, 'render_page')
        );
    }

    /**
     * Render searchable how-to video library with inline lightbox player.
     */
    public static function render_page($embedded = false) {
        if (! current_user_can('manage_options')) {
            return;
        }

        if (! empty($_GET['kb_opt_in']) && check_admin_referer('kovapoint_kb_load', '_kovapoint_kb_nonce')) {
            update_option('kovapoint_kb_opt_in', 'yes', false);
        }

        $force = ! empty($_GET['refresh']) && check_admin_referer('kovapoint_kb_load', '_kovapoint_kb_nonce');
        $api   = function_exists('kovapoint_api') ? kovapoint_api() : null;
        $res   = ($api && method_exists($api, 'get_knowledgebase')) ? $api->get_knowledgebase($force) : array('success' => false);

        $opt_in_url  = wp_nonce_url(admin_url('admin.php?page=kovapoint-knowledgebase&kb_opt_in=1&refresh=1'), 'kovapoint_kb_load', '_kovapoint_kb_nonce');
        $refresh_url = wp_nonce_url(admin_url('admin.php?page=kovapoint-knowledgebase&refresh=1'), 'kovapoint_kb_load', '_kovapoint_kb_nonce');

        $videos = (! empty($res['success']) && is_array($res['data']['videos'] ?? null))
            ? $res['data']['videos']
            : array();

        $categories = array();
        foreach ($videos as $v) {
            if (! empty($v['category'])) {
                $categories[$v['category']] = true;
            }
        }
        $cat_list = array_keys($categories);
        ?>
        <div class="wrap">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:14px;">
                <div>
                    <h1 style="margin-bottom:4px;"><?php echo esc_html__('KovaPoint Knowledgebase & How-To Videos', 'kovapoint-vtu'); ?></h1>
                    <p style="margin:0;color:#64748b;font-size:13px;">
                        <?php echo esc_html__('Step-by-step video walkthroughs covering license setup, storefront theme customization, gateway keys, card printing, marketplaces & APIs.', 'kovapoint-vtu'); ?>
                    </p>
                </div>
                <?php if (empty($res['opt_in_required'])) : ?>
                    <a href="<?php echo esc_url($refresh_url); ?>" class="button button-secondary">
                        &#8635; <?php echo esc_html__('Refresh Videos', 'kovapoint-vtu'); ?>
                    </a>
                <?php endif; ?>
            </div>

            <?php if (! empty($res['opt_in_required'])) : ?>
                <div style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:10px;padding:20px;margin-bottom:16px;">
                    <h3 style="margin:0 0 6px;font-size:15px;color:#0f172a;"><?php echo esc_html__('Load Remote Video Tutorials (Optional Opt-In)', 'kovapoint-vtu'); ?></h3>
                    <p style="margin:0 0 12px;font-size:13px;color:#475569;">
                        <?php echo esc_html__('Tutorial videos are hosted on KovaPoint / YouTube and are never fetched automatically until you connect an API key or click the button below.', 'kovapoint-vtu'); ?>
                    </p>
                    <a href="<?php echo esc_url($opt_in_url); ?>" class="button button-primary" style="background:#0f7640;border-color:#0f7640;">
                        <?php echo esc_html__('Load Tutorial Library', 'kovapoint-vtu'); ?> &rarr;
                    </a>
                </div>
            <?php elseif (empty($res['success'])) : ?>
                <div class="notice notice-warning" style="padding:12px 16px;">
                    <p style="margin:0;">
                        <?php echo esc_html__('Connect your KovaPoint API / License key in Setup Wizard to sync the latest tutorial videos.', 'kovapoint-vtu'); ?>
                    </p>
                </div>
            <?php endif; ?>

            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:14px 0 18px;">
                <input type="search" id="kp-kb-search" placeholder="<?php echo esc_attr__('Search tutorials...', 'kovapoint-vtu'); ?>" style="min-width:260px;padding:6px 10px;border-radius:6px;border:1px solid #cbd5e1;" />
                <button type="button" class="button kp-kb-cat-btn button-primary" data-cat="all"><?php echo esc_html__('All Videos', 'kovapoint-vtu'); ?> (<?php echo count($videos); ?>)</button>
                <?php foreach ($cat_list as $cat) : ?>
                    <button type="button" class="button kp-kb-cat-btn" data-cat="<?php echo esc_attr($cat); ?>"><?php echo esc_html($cat); ?></button>
                <?php endforeach; ?>
            </div>

            <?php if (empty($videos)) : ?>
                <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:30px;text-align:center;color:#64748b;">
                    <?php echo esc_html__('No tutorial videos are currently published for your connected tier yet.', 'kovapoint-vtu'); ?>
                </div>
            <?php else : ?>
                <div id="kp-kb-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:16px;">
                    <?php foreach ($videos as $v) : ?>
                        <?php
                        $source_type = ($v['source_type'] ?? 'youtube');
                        $thumb       = (string) ($v['thumbnail_url'] ?? '');
                        $embed_url   = (string) ($v['embed_url'] ?? ($v['video_url'] ?? ''));
                        ?>
                        <div class="kp-kb-card"
                             data-cat="<?php echo esc_attr($v['category'] ?? 'General'); ?>"
                             data-search="<?php echo esc_attr(strtolower(($v['title'] ?? '') . ' ' . ($v['description'] ?? '') . ' ' . ($v['category'] ?? ''))); ?>"
                             style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;display:flex;flex-direction:column;">
                            <div style="position:relative;aspect-ratio:16/9;background:#0f172a;display:grid;place-items:center;cursor:pointer;"
                                 class="kp-kb-play-trigger"
                                 data-title="<?php echo esc_attr($v['title'] ?? ''); ?>"
                                 data-desc="<?php echo esc_attr($v['description'] ?? ''); ?>"
                                 data-type="<?php echo esc_attr($source_type); ?>"
                                 data-src="<?php echo esc_url($embed_url); ?>">
                                <?php if (! empty($thumb)) : ?>
                                    <img src="<?php echo esc_url($thumb); ?>" alt="<?php echo esc_attr($v['title'] ?? ''); ?>" style="width:100%;height:100%;object-fit:cover;opacity:0.85;" />
                                <?php else : ?>
                                    <div style="color:#a7f3d0;font-weight:800;font-size:13px;padding:12px;text-align:center;"><?php echo esc_html($v['category'] ?? 'Tutorial'); ?></div>
                                <?php endif; ?>
                                <span style="position:absolute;width:48px;height:48px;border-radius:50%;background:rgba(16,185,129,0.92);color:#06281c;display:grid;place-items:center;font-size:18px;font-weight:900;box-shadow:0 8px 20px rgba(0,0,0,0.35);">&#9654;</span>
                                <?php if (! empty($v['duration_label'])) : ?>
                                    <span style="position:absolute;right:8px;bottom:8px;background:rgba(15,23,42,0.85);color:#fff;font-size:11px;font-weight:700;padding:2px 6px;border-radius:4px;"><?php echo esc_html($v['duration_label']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div style="padding:14px;flex:1;display:flex;flex-direction:column;justify-content:space-between;">
                                <div>
                                    <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#0f7640;margin-bottom:4px;">
                                        <?php echo esc_html($v['category'] ?? 'Guide'); ?> &bull; <?php echo esc_html('youtube' === $source_type ? 'YouTube' : 'HD Video'); ?>
                                    </div>
                                    <h3 style="margin:0 0 6px;font-size:14px;color:#0f172a;"><?php echo esc_html($v['title'] ?? ''); ?></h3>
                                    <?php if (! empty($v['description'])) : ?>
                                        <p style="margin:0 0 12px;font-size:12px;color:#64748b;line-height:1.5;"><?php echo esc_html($v['description']); ?></p>
                                    <?php endif; ?>
                                </div>
                                <button type="button"
                                        class="button button-primary kp-kb-play-trigger"
                                        style="background:#0f7640;border-color:#0f7640;"
                                        data-title="<?php echo esc_attr($v['title'] ?? ''); ?>"
                                        data-desc="<?php echo esc_attr($v['description'] ?? ''); ?>"
                                        data-type="<?php echo esc_attr($source_type); ?>"
                                        data-src="<?php echo esc_url($embed_url); ?>">
                                    &#9654; <?php echo esc_html__('Watch Tutorial', 'kovapoint-vtu'); ?>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div id="kp-kb-modal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,0.78);z-index:99999;align-items:center;justify-content:center;padding:20px;">
            <div style="width:100%;max-width:860px;background:#0f172a;color:#fff;border-radius:14px;overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,0.45);">
                <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 18px;border-bottom:1px solid rgba(255,255,255,0.1);">
                    <strong id="kp-kb-modal-title" style="font-size:15px;"></strong>
                    <button type="button" id="kp-kb-modal-close" style="background:none;border:none;color:#cbd5e1;font-size:22px;cursor:pointer;">&times;</button>
                </div>
                <div id="kp-kb-player-wrap" style="background:#000;aspect-ratio:16/9;"></div>
                <div id="kp-kb-modal-desc" style="padding:12px 18px;font-size:13px;color:#cbd5e1;"></div>
            </div>
        </div>
        <?php
    }
}
