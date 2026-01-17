<?php
namespace FA_Marketplaces\Database;

if (!defined('ABSPATH')) { exit; }

class ClickLogTable {

    public static function table_name(): string {
        global $wpdb;
        return $wpdb->prefix . 'fa_mkt_clicks';
    }

    public static function create_table(): void {
        global $wpdb;

        $table = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL,
            marketplace VARCHAR(32) NOT NULL,
            post_id BIGINT(20) UNSIGNED NOT NULL,
            ip_hash CHAR(64) NULL,
            referrer TEXT NULL,
            user_agent TEXT NULL,
            PRIMARY KEY (id),
            KEY marketplace (marketplace),
            KEY post_id (post_id),
            KEY created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public static function log_click(string $marketplace, int $post_id): void {
        global $wpdb;
        $table = self::table_name();

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ip_hash = $ip ? hash('sha256', $ip . wp_salt('auth')) : null;

        $ref = $_SERVER['HTTP_REFERER'] ?? null;
        $ua  = $_SERVER['HTTP_USER_AGENT'] ?? null;

        $wpdb->insert(
            $table,
            [
                'created_at' => current_time('mysql'),
                'marketplace' => sanitize_key($marketplace),
                'post_id' => $post_id,
                'ip_hash' => $ip_hash,
                'referrer' => $ref,
                'user_agent' => $ua,
            ],
            [ '%s', '%s', '%d', '%s', '%s', '%s' ]
        );
    }
}
