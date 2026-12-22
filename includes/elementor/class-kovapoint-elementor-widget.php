<?php
/**
 * Generic Free Elementor Widget Wrapper for KovaPoint Shortcodes
 *
 * Loaded only during elementor/widgets/register so it safely inherits \Elementor\Widget_Base.
 *
 * @package Kovapoint_VTU
 */

if (! defined('WPINC')) {
    die;
}

class Kovapoint_Elementor_Shortcode_Widget extends \Elementor\Widget_Base {

    /**
     * Widget descriptor array.
     *
     * @var array<string, string>
     */
    protected $kp_spec = array();

    /**
     * Constructor.
     *
     * @param array      $data Widget data.
     * @param array|null $args Widget args.
     * @param array      $spec Custom descriptor.
     */
    public function __construct($data = array(), $args = null, $spec = array()) {
        $this->kp_spec = $spec;
        parent::__construct($data, $args);
    }

    public function get_name() {
        return $this->kp_spec['slug'] ?? 'kovapoint_vtu_terminal';
    }

    public function get_title() {
        return $this->kp_spec['title'] ?? __('VTU Portal Terminal', 'kovapoint-vtu');
    }

    public function get_icon() {
        return $this->kp_spec['icon'] ?? 'eicon-flash';
    }

    public function get_categories() {
        return array('kovapoint-portal');
    }

    protected function render() {
        $sc = $this->kp_spec['shortcode'] ?? '[kovapoint_vtu]';
        echo do_shortcode($sc);
    }
}
