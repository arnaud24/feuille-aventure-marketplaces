<?php
namespace FA_Marketplaces\Services;

if (!defined('ABSPATH')) { exit; }

class LinkBuilder {

    public const OPTION_KEY = 'fa_marketplaces';

    public static function get_settings(): array {
        $defaults = [
            'amazon' => [
                'enabled' => true,
                'tag' => '',
                'domain' => 'www.amazon.fr',
                'default_mode' => 'dp_then_search', // dp_then_search | search_only | dp_only
                'best_effort' => false, // try to extract price/shipping/condition from HTML (experimental)
            ],
            'global' => [
                'post_type' => 'livre',
                'isbn_meta_keys' => ['isbn_1','isbn_2','isbn_3','isbn_4','isbn_5'],
                'amazon_asin_meta_key' => 'amazon_asin',
                'use_redirect_links' => true,
                'redirect_param' => 'mkt',
                'redirect_base' => 'go',
                'redirect_isbn_param' => 'isbn',
            ],
        ];

        $saved = get_option(self::OPTION_KEY, []);
        if (!is_array($saved)) { $saved = []; }

        $settings = $defaults;

        if (isset($saved['global']) && is_array($saved['global'])) {
            $settings['global'] = array_merge($settings['global'], $saved['global']);
        }
        if (isset($saved['amazon']) && is_array($saved['amazon'])) {
            $settings['amazon'] = array_merge($settings['amazon'], $saved['amazon']);
        }

        $keys = $settings['global']['isbn_meta_keys'] ?? [];
        if (is_string($keys)) $keys = array_filter(array_map('trim', explode(',', $keys)));
        if (!is_array($keys) || empty($keys)) $keys = $defaults['global']['isbn_meta_keys'];
        $settings['global']['isbn_meta_keys'] = array_values(array_map('sanitize_key', $keys));

        $settings['global']['redirect_param'] = sanitize_key($settings['global']['redirect_param'] ?? 'mkt');
        $settings['global']['redirect_base'] = sanitize_key($settings['global']['redirect_base'] ?? 'go');
        $settings['global']['redirect_isbn_param'] = sanitize_key($settings['global']['redirect_isbn_param'] ?? 'isbn');

        return $settings;
    }

    public static function sanitize_isbn(string $isbn): string {
        $isbn = strtoupper($isbn);
        return preg_replace('/[^0-9X]/', '', $isbn);
    }


/**
 * Convert ISBN-13 (starting with 978) to ISBN-10.
 * Returns '' if conversion is not possible (e.g. 979...).
 */
public static function isbn13_to_isbn10(string $isbn13): string {
    $isbn13 = self::sanitize_isbn($isbn13);
    if (!preg_match('/^978[0-9]{10}$/', $isbn13)) return '';
    // take 9 digits after 978, drop last check digit of ISBN13
    $core9 = substr($isbn13, 3, 9);

    $sum = 0;
    for ($i = 0; $i < 9; $i++) {
        $sum += (10 - $i) * intval($core9[$i]);
    }
    $rem = 11 - ($sum % 11);

    if ($rem === 10) $check = 'X';
    elseif ($rem === 11) $check = '0';
    else $check = (string) $rem;

    return $core9 . $check;
}


    public static function sanitize_asin(string $asin): string {
        $asin = strtoupper(trim($asin));
        if (preg_match('/^[A-Z0-9]{10}$/', $asin)) return $asin;
        if (preg_match('/^[0-9]{9}[0-9X]$/', $asin)) return $asin;
        return '';
    }

    public static function amazon_url_from_asin(string $asin, string $tag, string $domain = 'www.amazon.fr'): string {
        $asin = self::sanitize_asin($asin);
        $tag  = trim($tag);
        if ($asin === '' || $tag === '') return '';
        $domain = trim($domain) ?: 'www.amazon.fr';
        return 'https://' . $domain . '/dp/' . rawurlencode($asin) . '/?tag=' . rawurlencode($tag);
    }

    public static function amazon_url_from_isbn(string $isbn, string $tag, string $domain = 'www.amazon.fr'): string {
        $isbn = self::sanitize_isbn($isbn);
        $tag  = trim($tag);
        if ($isbn === '' || $tag === '') return '';
        $domain = trim($domain) ?: 'www.amazon.fr';

        // Prefer direct product page when possible:
        // - ISBN10 can be used as ASIN for many books
        // - ISBN13 starting with 978 can be converted to ISBN10
        $mode = self::get_settings()['amazon']['default_mode'] ?? 'dp_then_search'; // dp_then_search | search_only | dp_only

        $isbn10 = '';
        if (preg_match('/^[0-9]{9}[0-9X]$/', $isbn)) {
            $isbn10 = $isbn;
        } elseif (preg_match('/^978[0-9]{10}$/', $isbn)) {
            $isbn10 = self::isbn13_to_isbn10($isbn);
        }

        if ($mode !== 'search_only' && $isbn10 !== '') {
            return 'https://' . $domain . '/dp/' . rawurlencode($isbn10) . '/?tag=' . rawurlencode($tag);
        }

        if ($mode === 'dp_only') {
            return '';
        }

        // Fallback: search
        return 'https://' . $domain . '/s?k=' . rawurlencode($isbn) . '&tag=' . rawurlencode($tag);
    }

public static function get_isbns_for_post(int $post_id): array {
        $settings = self::get_settings();
        $keys = $settings['global']['isbn_meta_keys'] ?? [];
        $isbns = [];

        foreach ($keys as $k) {
            $v = get_post_meta($post_id, $k, true);
            if (!is_string($v) || trim($v) === '') continue;
            $isbn = self::sanitize_isbn($v);
            if ($isbn === '') continue;
            if (!in_array($isbn, $isbns, true)) $isbns[] = $isbn;
        }
        return $isbns;
    }

    public static function amazon_links_for_post(int $post_id): array {
        $settings = self::get_settings();
        $amazon = $settings['amazon'] ?? [];
        $global = $settings['global'] ?? [];

        if (empty($amazon['enabled']) || empty($amazon['tag'])) return [];

        $domain = $amazon['domain'] ?? 'www.amazon.fr';
        $mode = $amazon['default_mode'] ?? 'dp_then_search';

        $asin_key = $global['amazon_asin_meta_key'] ?? 'amazon_asin';
        $asin = get_post_meta($post_id, $asin_key, true);
        $asin = is_string($asin) ? self::sanitize_asin($asin) : '';

        $links = [];

        if ($mode !== 'search_only' && $asin !== '') {
            $u = self::amazon_url_from_asin($asin, $amazon['tag'], $domain);
            if ($u) $links[] = ['type' => 'asin', 'value' => $asin, 'url' => $u];
            if ($mode === 'dp_only') return $links;
        }

        $isbns = self::get_isbns_for_post($post_id);
        foreach ($isbns as $isbn) {
            $u = self::amazon_url_from_isbn($isbn, $amazon['tag'], $domain);
            if ($u) $links[] = ['type' => 'isbn', 'value' => $isbn, 'url' => $u];
        }

        return $links;
    }

    public static function go_url(int $post_id, string $marketplace, ?string $isbn = null): string {
        $settings = self::get_settings();
        $global = $settings['global'] ?? [];
        $base = $global['redirect_base'] ?? 'go';
        $param = $global['redirect_param'] ?? 'mkt';
        $isbn_param = $global['redirect_isbn_param'] ?? 'isbn';

        $marketplace = sanitize_key($marketplace);
        $url = home_url('/' . trim($base, '/') . '/' . intval($post_id) . '/');

        $args = [$param => $marketplace];
        if ($isbn !== null && $isbn !== '') {
            $isbn = self::sanitize_isbn($isbn);
            if ($isbn !== '') $args[$isbn_param] = $isbn;
        }

        return add_query_arg($args, $url);
    }
}
