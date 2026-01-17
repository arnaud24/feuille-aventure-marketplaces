<?php
namespace FA_Marketplaces\Services\Providers;

if (!defined('ABSPATH')) { exit; }

interface ProviderInterface {
    public function key(): string;
    public function label(): string;
    public function snapshot(int $post_id, string $isbn): array;
}
