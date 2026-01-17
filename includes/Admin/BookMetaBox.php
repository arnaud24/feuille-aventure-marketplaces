<?php
namespace FA_Marketplaces\Admin;

use FA_Marketplaces\Services\LinkBuilder;

if (!defined('ABSPATH')) { exit; }

class BookMetaBox {

    public function hooks(): void {
        add_action('add_meta_boxes', [$this, 'add_meta_box']);
        add_action('save_post', [$this, 'save_post'], 10, 2);
    }

    public function add_meta_box(): void {
        $settings = LinkBuilder::get_settings();
        $post_type = $settings['global']['post_type'] ?? 'livre';

        add_meta_box('fa_mkt_marketplaces', 'Marketplaces (Affiliation)', [$this, 'render'], $post_type, 'side', 'default');
    }

    public function render(\WP_Post $post): void {
        $settings = LinkBuilder::get_settings();
        $global = $settings['global'] ?? [];
        $asin_key = $global['amazon_asin_meta_key'] ?? 'amazon_asin';

        $asin = get_post_meta($post->ID, $asin_key, true);
        $asin = is_string($asin) ? $asin : '';

        wp_nonce_field('fa_mkt_save', 'fa_mkt_nonce');

        echo '<p><label for="fa_mkt_asin"><strong>ASIN Amazon (optionnel)</strong></label></p>';
        echo '<input type="text" id="fa_mkt_asin" name="fa_mkt_asin" value="' . esc_attr($asin) . '" class="widefat" placeholder="ex: 2075168695" />';

        $isbns = LinkBuilder::get_isbns_for_post($post->ID);
        echo '<p class="description" style="margin-top:8px;"><strong>ISBN détectés :</strong></p>';
        if (!empty($isbns)) {
            echo '<ul style="margin:0 0 8px 18px;">';
            foreach ($isbns as $i) {
                echo '<li><code>' . esc_html($i) . '</code> — <a href="' . esc_url(LinkBuilder::go_url($post->ID, 'amazon', $i)) . '" target="_blank" rel="noopener">go</a></li>';
            }
            echo '</ul>';
        } else {
            echo '<p class="description">Aucun ISBN trouvé (vérifie les clés meta dans Réglages → Marketplaces).</p>';
        }
    }

    public function save_post(int $post_id, \WP_Post $post): void {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!isset($_POST['fa_mkt_nonce']) || !wp_verify_nonce($_POST['fa_mkt_nonce'], 'fa_mkt_save')) return;
        if (!current_user_can('edit_post', $post_id)) return;

        $settings = LinkBuilder::get_settings();
        $post_type = $settings['global']['post_type'] ?? 'livre';
        if ($post->post_type !== $post_type) return;

        $asin = isset($_POST['fa_mkt_asin']) ? sanitize_text_field($_POST['fa_mkt_asin']) : '';
        $asin = LinkBuilder::sanitize_asin($asin);

        $asin_key = $settings['global']['amazon_asin_meta_key'] ?? 'amazon_asin';
        if ($asin !== '') update_post_meta($post_id, $asin_key, $asin);
        else delete_post_meta($post_id, $asin_key);
    }
}
