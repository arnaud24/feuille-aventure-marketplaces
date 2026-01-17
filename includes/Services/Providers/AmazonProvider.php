<?php
namespace FA_Marketplaces\Services\Providers;

use FA_Marketplaces\Services\LinkBuilder;

if (!defined('ABSPATH')) { exit; }

class AmazonProvider implements ProviderInterface {

    public function key(): string { return 'amazon'; }
    public function label(): string { return 'Amazon'; }

    public function snapshot(int $post_id, string $isbn): array {
        $settings = LinkBuilder::get_settings();
        $amazon = $settings['amazon'] ?? [];
        $enabled = !empty($amazon['enabled']) && !empty($amazon['tag']);

        $isbn = LinkBuilder::sanitize_isbn($isbn);
        $checked_at = current_time('mysql');

        $data = [
            'partner_name'   => 'Amazon',
            'price'          => null,
            'price_text'     => $enabled ? 'Voir sur Amazon' : '—',
            'condition'      => null,
            'condition_text' => 'Neuf & Occasion',
            'shipping'       => null,
            'shipping_text'  => 'Selon vendeur',
            'total'          => null,
            'total_text'     => '—',
            'action_text'    => $enabled ? "Voir l'offre" : 'Indisponible',
            'action_url'     => $enabled ? LinkBuilder::go_url($post_id, 'amazon', $isbn) : null,
            'enabled'        => $enabled,
                    'best_effort_enabled' => !empty($amazon['best_effort']),
];

        if (!$enabled || $isbn === '') {
            return [
                'marketplace' => $this->key(),
                'post_id' => $post_id,
                'isbn' => $isbn,
                'checked_at' => $checked_at,
                'ok' => 0,
                'http_code' => null,
                'target_url' => null,
                'final_url' => null,
                'data_json' => wp_json_encode($data),
                'error_msg' => !$enabled ? 'amazon_disabled_or_missing_tag' : 'missing_isbn',
            ];
        }

        $domain = $amazon['domain'] ?? 'www.amazon.fr';
        $tag = $amazon['tag'];

        // Prefer a direct product page (/dp/ASIN). For books, ASIN is often ISBN10.
        $isbn10 = $this->isbn13_to_isbn10($isbn);
        if ($isbn10) {
            $target = 'https://' . $domain . '/dp/' . rawurlencode($isbn10) . '/?tag=' . rawurlencode($tag);
        } else {
            // Fallback to search URL (less reliable)
            $target = LinkBuilder::amazon_url_from_isbn($isbn, $tag, $domain);
        }

        $verify = $this->verify_target($target);

// Best-effort extraction (no API): try to fetch a small HTML slice and parse price/shipping/condition.
        if (!empty($amazon['best_effort']) && !empty($verify['ok'])) {
            $parsed = $this->best_effort_parse($target);
            if (!empty($parsed['error'])) {
                $data['best_effort_error'] = $parsed['error'];
            }
            if (!empty($parsed['_debug'])) {
                $data['best_effort_debug'] = $parsed['_debug'];
            }
            if (!empty($parsed['html_snippet'])) {
                $data['best_effort_snippet'] = substr((string) $parsed['html_snippet'], 0, 1200);
            }
    if (!empty($parsed['price_text'])) {
        $data['price_text'] = $parsed['price_text'];
        $data['price'] = $parsed['price'] ?? null;
    }
    if (!empty($parsed['shipping_text'])) {
        $data['shipping_text'] = $parsed['shipping_text'];
        $data['shipping'] = $parsed['shipping'] ?? null;
    }
    if (!empty($parsed['condition_text'])) {
        // keep raw condition string (no conversion as requested)
        $data['condition_text'] = $parsed['condition_text'];
    }
    if (!empty($parsed['total_text'])) {
        $data['total_text'] = $parsed['total_text'];
        $data['total'] = $parsed['total'] ?? null;
    }
}



        // If Amazon rate-limits (429/503), we keep the link visible (treat as unknown, not missing).
        $ok = !empty($verify['ok']) ? 1 : 0;

        return [
            'marketplace' => $this->key(),
            'post_id' => $post_id,
            'isbn' => $isbn,
            'checked_at' => $checked_at,
            'ok' => $ok,
            'http_code' => $verify['http_code'] ?? null,
            'target_url' => $target,
            'final_url' => $verify['final_url'] ?? null,
            'data_json' => wp_json_encode($data),
            'error_msg' => $verify['error_msg'] ?? null,
        ];
    }

    /**
     * Convert ISBN-13 (starting with 978/979) to ISBN-10 when possible.
     * Returns null if not convertible.
     */
    private function isbn13_to_isbn10(string $isbn): ?string {
        $isbn = preg_replace('~[^0-9X]~i', '', $isbn);
        if (strlen($isbn) === 10) return strtoupper($isbn);
        if (strlen($isbn) !== 13) return null;
        if (substr($isbn, 0, 3) !== '978') return null;

        $core = substr($isbn, 3, 9); // 9 digits
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += (10 - $i) * intval($core[$i]);
        }
        $check = 11 - ($sum % 11);
        if ($check === 10) $checkChar = 'X';
        elseif ($check === 11) $checkChar = '0';
        else $checkChar = (string) $check;

        return $core . $checkChar;
    }

    private function verify_target(string $url): array {
    // 1) Try HEAD (fast)
    $resp = wp_remote_head($url, [
        'timeout' => 10,
        'redirection' => 5,
        'user-agent' => 'Mozilla/5.0 (compatible; FeuilleAventure/1.0; +https://feuille-aventure.fr/)',
    ]);

    // Some endpoints may not allow HEAD (405) or may block HEAD (403).
    // In that case, we retry with a lightweight GET.
    if (is_wp_error($resp)) {
        // Retry with GET in case HEAD failed due to transport.
        $resp = wp_remote_get($url, [
            'timeout' => 12,
            'redirection' => 5,
            'user-agent' => 'Mozilla/5.0 (compatible; FeuilleAventure/1.0; +https://feuille-aventure.fr/)',
            'headers' => [
                // Ask for a small response when possible
                'Range' => 'bytes=0-2048',
            ],
        ]);
    } else {
        $code0 = wp_remote_retrieve_response_code($resp);
        if (in_array($code0, [403, 405], true)) {
            $resp = wp_remote_get($url, [
                'timeout' => 12,
                'redirection' => 5,
                'user-agent' => 'Mozilla/5.0 (compatible; FeuilleAventure/1.0; +https://feuille-aventure.fr/)',
                'headers' => [
                    'Range' => 'bytes=0-2048',
                ],
            ]);
        }
    }

    if (is_wp_error($resp)) {
        return [
            'ok' => false,
            'error_msg' => $resp->get_error_message(),
        ];
    }

    $code = wp_remote_retrieve_response_code($resp);

    // Try to get the final URL after redirects when possible
    $final = wp_remote_retrieve_header($resp, 'location');
    if (!$final && isset($resp['http_response']) && is_object($resp['http_response'])) {
        // Best effort: WP_HTTP_Requests_Response has get_response_object()->url in some stacks, but not always.
    }
    if (!$final) $final = $url;

    // Product page heuristic
    $looks_product = (strpos($final, '/dp/') !== false) || (strpos($final, '/gp/product/') !== false);

    // Treat 404/410 as "not found"
    if (in_array($code, [404, 410], true)) {
        return [
            'ok' => false,
            'http_code' => $code,
            'final_url' => $final,
            'error_msg' => 'HTTP ' . $code . ' (not found)',
        ];
    }

    // Rate-limits / blocks: keep link visible in V1 (avoid hiding due to transient protections)
    if (in_array($code, [429, 503], true)) {
        return [
            'ok' => true,
            'http_code' => $code,
            'final_url' => $final,
            'error_msg' => 'HTTP ' . $code . ' (rate-limited/blocked)',
        ];
    }

    $ok = in_array($code, [200, 301, 302, 206], true) && $looks_product;

    return [
        'ok' => $ok,
        'http_code' => $code,
        'final_url' => $final,
        'error_msg' => $ok ? null : ('HTTP ' . $code . ($looks_product ? '' : ' (not a product page)')),
    ];
}










private function extract_eur_amount(string $text): ?float {
    $t = html_entity_decode($text);
    // accept "1,99 €" or "à 1,99 €" or "1.99 EUR"
    if (preg_match('/([0-9]{1,3}(?:[\\.,][0-9]{2})?)/', $t, $m)) {
        $num = str_replace(',', '.', $m[1]);
        return floatval($num);
    }
    return null;
}


private function best_effort_parse(string $url): array {
    $resp = wp_remote_get($url, [
        'timeout' => 12,
        'redirection' => 5,
        'user-agent' => 'Mozilla/5.0 (compatible; FeuilleAventure/1.0; +https://feuille-aventure.fr/)',
        'headers' => [
            'Accept-Language' => 'fr-FR,fr;q=0.9,en;q=0.6',
            'Range' => 'bytes=0-200000',
        ],
    ]);

    if (is_wp_error($resp)) return ['error' => $resp->get_error_message()];

    $code = wp_remote_retrieve_response_code($resp);
    $html = (string) wp_remote_retrieve_body($resp);

    $out = [
        '_debug' => [
            'http_code' => $code,
            'len' => strlen($html),
        ],
    ];

    if (!in_array($code, [200, 206], true)) {
        $out['error'] = 'HTTP ' . $code;
        $out['html_snippet'] = substr($html, 0, 1200);
        return $out;
    }
    if ($html === '') {
        $out['error'] = 'empty';
        return $out;
    }

    $lower = strtolower($html);
    if (strpos($lower, 'robot check') !== false || strpos($lower, 'captcha') !== false) {
        $out['error'] = 'blocked:cors/captcha';
        $out['html_snippet'] = substr($html, 0, 1200);
        return $out;
    }
    if (strpos($lower, '/ap/signin') !== false || strpos($lower, 'identifiez-vous') !== false) {
        $out['error'] = 'blocked:signin';
        $out['html_snippet'] = substr($html, 0, 1200);
        return $out;
    }
    if (strpos($lower, 'consent') !== false && strpos($lower, 'cookies') !== false) {
        $out['error'] = 'blocked:consent';
        $out['html_snippet'] = substr($html, 0, 1200);
        return $out;
    }

    // PRICE (hidden inputs)
    if (preg_match('/name=["\']items\[0\.base\]\[customerVisiblePrice\]\[amount\]["\'][^>]*\svalue=["\']([0-9]+(?:\.[0-9]+)?)["\']/i', $html, $m)) {
        $out['price'] = floatval($m[1]);
        $out['_debug']['price_amount'] = $m[1];
    }
    if (preg_match('/name=["\']items\[0\.base\]\[customerVisiblePrice\]\[displayString\]["\'][^>]*\svalue=["\']([^"\']+)["\']/i', $html, $m)) {
        $out['price_text'] = trim(html_entity_decode(strip_tags($m[1])));
        $out['_debug']['price_display'] = $out['price_text'];
    }

    // PRICE fallback: a-price
    if (empty($out['price_text'])) {
        if (preg_match('/class=["\'][^"\']*a-price-whole[^"\']*["\'][^>]*>\s*([0-9]+)\s*<.*?class=["\'][^"\']*a-price-fraction[^"\']*["\'][^>]*>\s*([0-9]{2})\s*</is', $html, $m)) {
            $out['price_text'] = trim($m[1]) . ',' . trim($m[2]) . ' €';
            $out['_debug']['price_visible'] = $out['price_text'];
        }
    }

    // SHIPPING: data-csa-c-delivery-price
    if (preg_match('/data-csa-c-delivery-price=["\']([^"\']+)["\']/i', $html, $m)) {
        $out['shipping_text'] = trim(html_entity_decode(strip_tags($m[1])));
        $out['_debug']['shipping_attr'] = $out['shipping_text'];
    } elseif (preg_match('/Livraison\s+(?:à|d[e\']?)\s*([0-9]{1,3}(?:[\\.,][0-9]{2})?)\s*&nbsp;?€?/iu', $html, $m)) {
        $out['shipping_text'] = 'à ' . str_replace('.', ',', $m[1]) . ' €';
    }

    if (!empty($out['shipping_text'])) {
        $out['shipping'] = $this->extract_eur_amount($out['shipping_text']);
    }

    // CONDITION raw
    if (preg_match('/D\'occasion:\s*([A-Za-z0-9À-ÿ\- ]+)/u', $html, $m)) {
        $out['condition_text'] = trim($m[1]);
        $out['_debug']['condition'] = $out['condition_text'];
    }

    $price = $out['price'] ?? $this->extract_eur_amount($out['price_text'] ?? '');
    $ship  = array_key_exists('shipping', $out) ? $out['shipping'] : $this->extract_eur_amount($out['shipping_text'] ?? '');

    if ($price !== null && $ship !== null) {
        $total = $price + $ship;
        $out['total'] = $total;
        $out['total_text'] = number_format($total, 2, ',', ' ') . ' €';
    }

    if (isset($out['price']) && empty($out['price_text'])) {
        $out['price_text'] = number_format($out['price'], 2, ',', ' ') . ' €';
    }
    if (isset($out['shipping']) && empty($out['shipping_text'])) {
        $out['shipping_text'] = number_format($out['shipping'], 2, ',', ' ') . ' €';
    }

    $has_any = !empty($out['price_text']) || !empty($out['shipping_text']) || !empty($out['condition_text']);
    if (!$has_any) {
        $out['error'] = 'parsed:no_match';
        $out['html_snippet'] = substr($html, 0, 1200);
    }

    return $out;
}


}
