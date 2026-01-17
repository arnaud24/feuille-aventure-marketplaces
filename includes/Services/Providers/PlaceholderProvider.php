<?php
namespace FA_Marketplaces\Services\Providers;

if (!defined('ABSPATH')) { exit; }

class PlaceholderProvider implements ProviderInterface {

    private string $key;
    private string $label;

    public function __construct(string $key, string $label) {
        $this->key = sanitize_key($key);
        $this->label = $label;
    }

    public function key(): string { return $this->key; }
    public function label(): string { return $this->label; }

    public function snapshot(int $post_id, string $isbn): array {
        $checked_at = current_time('mysql');

        $data = [
            'partner_name'   => $this->label,
            'price'          => null,
            'price_text'     => 'Bientôt',
            'condition'      => null,
            'condition_text' => '—',
            'shipping'       => null,
            'shipping_text'  => '—',
            'total'          => null,
            'total_text'     => '—',
            'action_text'    => 'Bientôt',
            'action_url'     => null,
            'enabled'        => true,
        ];

        return [
            'marketplace' => $this->key(),
            'post_id' => $post_id,
            'isbn' => substr(sanitize_text_field($isbn), 0, 32),
            'checked_at' => $checked_at,
            'ok' => 0,
            'http_code' => null,
            'target_url' => null,
            'final_url' => null,
            'data_json' => wp_json_encode($data),
            'error_msg' => 'placeholder',
        ];
    }
}
