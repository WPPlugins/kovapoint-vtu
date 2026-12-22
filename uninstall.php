<?php
/**
 * Fired when the plugin is uninstalled (deleted) from WordPress Plugins screen.
 *
 * Deletes database tables, provisioned portal pages, Elementor template meta,
 * and plugin options ONLY if the administrator explicitly opted in to data removal
 * (unchecked by default).
 *
 * @package Kovapoint_VTU
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

if ('yes' !== get_option('kovapoint_delete_data_on_uninstall', 'no')) {
    return;
}

require_once plugin_dir_path(__FILE__) . 'includes/class-kovapoint-activator.php';
Kovapoint_Activator::purge_all_data(false);
