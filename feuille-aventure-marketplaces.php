<?php
/**
 * Plugin Name: Feuille Aventure – Marketplaces (Affiliation)
 * Description: Gestion des marketplaces (Amazon en V1) + liens de redirection neutres + helper d'affichage pour le CPT "livre".
 * Version: 0.7.0
 * Author: Feuille aventure
 * License: GPLv2 or later
 */

if (!defined('ABSPATH')) { exit; }

define('FA_MKT_VERSION', '0.7.0');
define('FA_MKT_PLUGIN_FILE', __FILE__);
define('FA_MKT_PLUGIN_DIR', plugin_dir_path(__FILE__));

require_once FA_MKT_PLUGIN_DIR . 'includes/Services/LinkBuilder.php';
require_once FA_MKT_PLUGIN_DIR . 'includes/Services/RedirectController.php';
require_once FA_MKT_PLUGIN_DIR . 'includes/Services/CronRunner.php';
require_once FA_MKT_PLUGIN_DIR . 'includes/Services/Providers/ProviderInterface.php';
require_once FA_MKT_PLUGIN_DIR . 'includes/Services/Providers/AmazonProvider.php';
require_once FA_MKT_PLUGIN_DIR . 'includes/Services/Providers/PlaceholderProvider.php';
require_once FA_MKT_PLUGIN_DIR . 'includes/Database/ClickLogTable.php';
require_once FA_MKT_PLUGIN_DIR . 'includes/Database/OffersTable.php';
require_once FA_MKT_PLUGIN_DIR . 'includes/Public/TemplateTags.php';
require_once FA_MKT_PLUGIN_DIR . 'includes/Public/TemplateTagsGlobal.php';
require_once FA_MKT_PLUGIN_DIR . 'includes/Admin/SettingsPage.php';
require_once FA_MKT_PLUGIN_DIR . 'includes/Admin/BookMetaBox.php';

register_activation_hook(__FILE__, function () {
    \FA_Marketplaces\Database\ClickLogTable::create_table();
    \FA_Marketplaces\Database\OffersTable::create_tables();
    \FA_Marketplaces\Services\RedirectController::add_rewrite_rules();
    flush_rewrite_rules();

    // Schedule daily offers refresh (WP-Cron) – default 03:00 site time
    if (!wp_next_scheduled('fa_mkt_daily_offers_refresh')) {
        $ts = strtotime('tomorrow 03:00');
        if (!$ts) { $ts = time() + HOUR_IN_SECONDS; }
        wp_schedule_event($ts, 'daily', 'fa_mkt_daily_offers_refresh');
    }
});

register_deactivation_hook(__FILE__, function () {
    $ts = wp_next_scheduled('fa_mkt_daily_link_check');
    if ($ts) {
        wp_unschedule_event($ts, 'fa_mkt_daily_link_check');
    }
    flush_rewrite_rules();
});

add_action('plugins_loaded', function () {
    if (is_admin()) {
        (new \FA_Marketplaces\Admin\SettingsPage())->hooks();
        (new \FA_Marketplaces\Admin\BookMetaBox())->hooks();
    }
    (new \FA_Marketplaces\Services\RedirectController())->hooks();
});
