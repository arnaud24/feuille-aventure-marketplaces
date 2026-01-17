<?php
namespace FA_Marketplaces;

use FA_Marketplaces\Services\LinkBuilder;

if (!defined('ABSPATH')) { exit; }

class TemplateLoader {

    public function hooks(): void {
        add_filter('template_include', [$this, 'template_include']);
    }

    public function template_include($template) {
        if (!is_singular()) return $template;

        $settings = LinkBuilder::get_settings();
        $global = $settings['global'] ?? [];
        $post_type = $global['post_type'] ?? 'livre';

        if (empty($global['use_plugin_template'])) return $template;
        if (!is_singular($post_type)) return $template;

        // If the theme provides single-livre.php, keep it.
        $theme_template = locate_template(['single-' . $post_type . '.php']);
        if ($theme_template) return $template;

        $plugin_template = FA_MKT_PLUGIN_DIR . 'templates/single-livre.php';
        if (file_exists($plugin_template)) return $plugin_template;

        return $template;
    }
}
