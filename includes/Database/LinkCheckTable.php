<?php
namespace FA_Marketplaces\Database;

if (!defined('ABSPATH')) { exit; }

class LinkCheckTable {

    public static function table_name(): string {
        global $wpdb;
        return $wpdb->prefix . 'fa_mkt_link_checks';
    }

    public static function create_table(): void {
        global $wpdb;

        $table = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            checked_at DATETIME NOT NULL,
            marketplace VARCHAR(32) NOT NULL,
            post_id BIGINT(20) UNSIGNED NOT NULL,
            isbn VARCHAR(32) NULL,
            target_url TEXT NULL,
            final_url TEXT NULL,
            http_code SMALLINT UNSIGNED NULL,
            ok TINYINT(1) NOT NULL DEFAULT 0,
            error_msg TEXT NULL,
            PRIMARY KEY (id),
            KEY marketplace (marketplace),
            KEY post_id (post_id),
            KEY isbn (isbn),
            KEY checked_at (checked_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public static function insert_result(array $row): void {
        global $wpdb;
        $table = self::table_name();

        $defaults = [
            'checked_at' => current_time('mysql'),
            'marketplace' => '',
            'post_id' => 0,
            'isbn' => null,
            'target_url' => null,
            'final_url' => null,
            'http_code' => null,
            'ok' => 0,
            'error_msg' => null,
        ];
        $row = array_merge($defaults, $row);

        $wpdb->insert(
            $table,
            [
                'checked_at' => $row['checked_at'],
                'marketplace' => sanitize_key($row['marketplace']),
                'post_id' => intval($row['post_id']),
                'isbn' => $row['isbn'] ? substr(sanitize_text_field($row['isbn']), 0, 32) : null,
                'target_url' => $row['target_url'],
                'final_url' => $row['final_url'],
                'http_code' => $row['http_code'] !== null ? intval($row['http_code']) : null,
                'ok' => !empty($row['ok']) ? 1 : 0,
                'error_msg' => $row['error_msg'],
            ],
            [ '%s','%s','%d','%s','%s','%s','%d','%d','%s' ]
        );
    }

    public static function latest_status(string $marketplace, int $post_id, ?string $isbn = null): ?array {
        global $wpdb;
        $table = self::table_name();

        $marketplace = sanitize_key($marketplace);
        $post_id = intval($post_id);

        if ($isbn !== null && $isbn !== '') {
            $isbn = substr(sanitize_text_field($isbn), 0, 32);
            $sql = $wpdb->prepare(
                "SELECT * FROM {$table} WHERE marketplace=%s AND post_id=%d AND isbn=%s ORDER BY id DESC LIMIT 1",
                $marketplace, $post_id, $isbn
            );
        } else {
            $sql = $wpdb->prepare(
                "SELECT * FROM {$table} WHERE marketplace=%s AND post_id=%d ORDER BY id DESC LIMIT 1",
                $marketplace, $post_id
            );
        }

        $row = $wpdb->get_row($sql, ARRAY_A);
        return $row ?: null;
    }
}
