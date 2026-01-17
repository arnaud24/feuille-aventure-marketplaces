<?php
namespace FA_Marketplaces\Services;

use FA_Marketplaces\Database\ClickLogTable;

if (!defined('ABSPATH')) { exit; }

class RedirectController {

    public function hooks(): void {
        add_action('init', [self::class, 'add_rewrite_rules']);
        add_filter('query_vars', function ($vars) {
            $vars[] = 'fa_go_post';
            return $vars;
        });

        add_action('template_redirect', [$this, 'handle_redirect']);
    }

    public static function add_rewrite_rules(): void {
        $settings = LinkBuilder::get_settings();
        $global = $settings['global'] ?? [];
        $base = $global['redirect_base'] ?? 'go';

        add_rewrite_rule('^' . preg_quote($base, '~') . '/([0-9]+)/?$', 'index.php?fa_go_post=$matches[1]', 'top');
    }

    public function handle_redirect(): void {
        $post_id = intval(get_query_var('fa_go_post'));
        if (!$post_id) return;

        $settings = LinkBuilder::get_settings();
        $global = $settings['global'] ?? [];
        if (empty($global['use_redirect_links'])) return;

        $param = $global['redirect_param'] ?? 'mkt';
        $isbn_param = $global['redirect_isbn_param'] ?? 'isbn';

        $mkt = isset($_GET[$param]) ? sanitize_key(wp_unslash($_GET[$param])) : '';
        if ($mkt === '') { status_header(404); exit; }

        $isbn = isset($_GET[$isbn_param]) ? LinkBuilder::sanitize_isbn(wp_unslash($_GET[$isbn_param])) : '';

        if (!get_post($post_id)) { status_header(404); exit; }

        $target = '';
        if ($mkt === 'amazon') {
            $links = LinkBuilder::amazon_links_for_post($post_id);

            if ($isbn !== '') {
                foreach ($links as $l) {
                    if ($l['type'] === 'isbn' && $l['value'] === $isbn) { $target = $l['url']; break; }
                }
                if (!$target) {
                    foreach ($links as $l) {
                        if ($l['type'] === 'isbn') { $target = $l['url']; break; }
                    }
                }
            }
            if (!$target) $target = $links[0]['url'] ?? '';
        }

        if (!$target) { status_header(404); exit; }

        try { ClickLogTable::log_click($mkt, $post_id); } catch (\Throwable $e) {}
        wp_redirect($target, 302);
        exit;
    }
}
