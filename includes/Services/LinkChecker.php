<?php
namespace FA_Marketplaces\Services;

use FA_Marketplaces\Database\LinkCheckTable;

if (!defined('ABSPATH')) { exit; }

class LinkChecker {

    /**
     * Daily cron entrypoint.
     * Checks Amazon links for all "livre" posts and stores results in DB.
     */
    public static function run_daily(): void {
        $settings = LinkBuilder::get_settings();
        $post_type = $settings['global']['post_type'] ?? 'livre';

        $q = new \WP_Query([
            'post_type' => $post_type,
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);

        $count = 0;
        foreach ($q->posts as $post_id) {
            self::check_post_amazon(intval($post_id));
            $count++;

            // Soft throttle to avoid hammering remote servers
            if ($count % 20 === 0) {
                usleep(250000); // 0.25s
            }
        }
    }

    public static function check_post_amazon(int $post_id): void {
        $settings = LinkBuilder::get_settings();
        $amazon = $settings['amazon'] ?? [];
        if (empty($amazon['enabled']) || empty($amazon['tag'])) return;

        $domain = $amazon['domain'] ?? 'www.amazon.fr';
        $tag = $amazon['tag'];

        $isbns = LinkBuilder::get_isbns_for_post($post_id);
        foreach ($isbns as $isbn) {
            $target = LinkBuilder::amazon_url_from_isbn($isbn, $tag, $domain);
            if (!$target) continue;

            $result = self::verify_amazon_target($target);

            LinkCheckTable::insert_result([
                'marketplace' => 'amazon',
                'post_id' => $post_id,
                'isbn' => $isbn,
                'target_url' => $target,
                'final_url' => $result['final_url'] ?? null,
                'http_code' => $result['http_code'] ?? null,
                'ok' => !empty($result['ok']) ? 1 : 0,
                'error_msg' => $result['error_msg'] ?? null,
            ]);
        }
    }

    /**
     * "Soft" verification:
     * - HTTP code should be 200/301/302
     * - final URL should not look like search results
     */
    public static function verify_amazon_target(string $url): array {
        $resp = wp_remote_head($url, [
            'timeout' => 8,
            'redirection' => 5,
            'user-agent' => 'Mozilla/5.0 (compatible; FeuilleAventure/1.0; +https://feuille-aventure.fr/)',
        ]);

        if (is_wp_error($resp)) {
            return [
                'ok' => false,
                'error_msg' => $resp->get_error_message(),
            ];
        }

        $code = wp_remote_retrieve_response_code($resp);
        $final = wp_remote_retrieve_header($resp, 'location');
        if (!$final) $final = $url;

        $bad = (strpos($final, '/s?') !== false) || (strpos($final, 'ref=sr_') !== false) || (strpos($final, 'search') !== false);

        $ok = in_array($code, [200,301,302], true) && !$bad;

        return [
            'ok' => $ok,
            'http_code' => $code,
            'final_url' => $final,
            'error_msg' => $ok ? null : ('HTTP ' . $code . ($bad ? ' (search-like URL)' : '')),
        ];
    }
}
