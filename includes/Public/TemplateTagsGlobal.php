<?php
/**
 * Fonctions globales (sans namespace) pour l'appel depuis le thème.
 */

if (!defined('ABSPATH')) { exit; }

if (!function_exists('fa_mkt_render_merchants_table')) {
    /**
     * Affiche (ou retourne) le tableau des marchands.
     *
     * @param int   $post_id
     * @param array $args ['isbn' => string|null, 'echo' => bool, 'title' => string]
     * @return string
     */
    function fa_mkt_render_merchants_table(int $post_id, array $args = []): string {
        if (function_exists('\\FA_Marketplaces\\Public\\render_merchants_table')) {
            return \FA_Marketplaces\Public\render_merchants_table($post_id, $args);
        }
        return '';
    }
}
