<?php
namespace FA_Marketplaces\Database;

if (!defined('ABSPATH')) { exit; }

class OffersTable {

    public static function current_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'fa_mkt_offers_current';
    }

    public static function log_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'fa_mkt_offers_log';
    }

    public static function create_tables(): void {
        self::create_current_table();
        self::create_log_table();
    }

    /**
     * Ensure tables exist (safe to call repeatedly).
     * Useful when plugin updated without re-running activation hook.
     */
    public static function ensure_tables(): void {
        if (!self::table_exists(self::current_table()) || !self::table_exists(self::log_table())) {
            self::create_tables();
        }
    }

    private static function table_exists(string $table): bool {
        global $wpdb;
        $like = $wpdb->esc_like($table);
        $sql = $wpdb->prepare('SHOW TABLES LIKE %s', $like);
        $found = $wpdb->get_var($sql);
        return !empty($found);
    }

    private static function create_current_table(): void {
        global $wpdb;
        $table = self::current_table();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            marketplace VARCHAR(32) NOT NULL,
            post_id BIGINT(20) UNSIGNED NOT NULL,
            isbn VARCHAR(32) NOT NULL DEFAULT '',
            checked_at DATETIME NOT NULL,
            ok TINYINT(1) NOT NULL DEFAULT 0,
            http_code SMALLINT UNSIGNED NULL,
            target_url TEXT NULL,
            final_url TEXT NULL,
            data_json LONGTEXT NULL,
            error_msg TEXT NULL,
            PRIMARY KEY (marketplace, post_id, isbn),
            KEY post_id (post_id),
            KEY checked_at (checked_at),
            KEY ok (ok)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    private static function create_log_table(): void {
        global $wpdb;
        $table = self::log_table();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            marketplace VARCHAR(32) NOT NULL,
            post_id BIGINT(20) UNSIGNED NOT NULL,
            isbn VARCHAR(32) NOT NULL DEFAULT '',
            checked_at DATETIME NOT NULL,
            ok TINYINT(1) NOT NULL DEFAULT 0,
            http_code SMALLINT UNSIGNED NULL,
            target_url TEXT NULL,
            final_url TEXT NULL,
            data_json LONGTEXT NULL,
            error_msg TEXT NULL,
            PRIMARY KEY (id),
            KEY marketplace (marketplace),
            KEY post_id (post_id),
            KEY isbn (isbn),
            KEY checked_at (checked_at),
            KEY ok (ok)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public static function store_snapshot(array $row): void {
        global $wpdb;
        $row = self::sanitize_row($row);

        $wpdb->replace(
            self::current_table(),
            $row,
            [ '%s','%d','%s','%s','%d','%d','%s','%s','%s','%s' ]
        );

        $wpdb->insert(
            self::log_table(),
            $row,
            [ '%s','%d','%s','%s','%d','%d','%s','%s','%s','%s' ]
        );
    }

    private static function sanitize_row(array $row): array {
        $defaults = [
            'marketplace' => '',
            'post_id' => 0,
            'isbn' => '',
            'checked_at' => current_time('mysql'),
            'ok' => 0,
            'http_code' => null,
            'target_url' => null,
            'final_url' => null,
            'data_json' => null,
            'error_msg' => null,
        ];
        $row = array_merge($defaults, $row);

        $row['marketplace'] = sanitize_key($row['marketplace']);
        $row['post_id'] = intval($row['post_id']);
        $row['isbn'] = substr(sanitize_text_field((string) $row['isbn']), 0, 32);
        $row['checked_at'] = is_string($row['checked_at']) ? $row['checked_at'] : current_time('mysql');
        $row['ok'] = !empty($row['ok']) ? 1 : 0;
        $row['http_code'] = ($row['http_code'] === null) ? null : intval($row['http_code']);
        $row['target_url'] = $row['target_url'] ? esc_url_raw($row['target_url']) : null;
        $row['final_url']  = $row['final_url'] ? esc_url_raw($row['final_url']) : null;
        $row['data_json']  = $row['data_json'] !== null ? (string) $row['data_json'] : null;
        $row['error_msg']  = $row['error_msg'] ? (string) $row['error_msg'] : null;

        return $row;
    }

    public static function get_current_offers(int $post_id, string $isbn): array {
        global $wpdb;
        $table = self::current_table();
        $post_id = intval($post_id);
        $isbn = substr(sanitize_text_field($isbn), 0, 32);

        $sql = $wpdb->prepare(
            "SELECT * FROM {$table} WHERE post_id=%d AND isbn=%s",
            $post_id, $isbn
        );
        $rows = $wpdb->get_results($sql, ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}
