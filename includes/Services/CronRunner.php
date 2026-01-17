<?php
namespace FA_Marketplaces\Services;

use FA_Marketplaces\Database\OffersTable;
use FA_Marketplaces\Services\Providers\AmazonProvider;
use FA_Marketplaces\Services\Providers\PlaceholderProvider;
use FA_Marketplaces\Services\Providers\ProviderInterface;

if (!defined('ABSPATH')) { exit; }

class CronRunner {

    public static function run_daily(): void {
        // Ensure DB tables exist (in case plugin was updated without re-activation)
        OffersTable::ensure_tables();
        $settings = LinkBuilder::get_settings();
        $post_type = $settings['global']['post_type'] ?? 'livre';

        $providers = self::providers();

        $q = new \WP_Query([
            'post_type' => $post_type,
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);

        $count = 0;

        foreach ($q->posts as $post_id) {
            $post_id = intval($post_id);
            $isbns = LinkBuilder::get_isbns_for_post($post_id);

            foreach ($isbns as $isbn) {
                foreach ($providers as $provider) {
                    try {
                        $snap = $provider->snapshot($post_id, $isbn);
                        OffersTable::store_snapshot($snap);
                    } catch (\Throwable $e) {
                        OffersTable::store_snapshot([
                            'marketplace' => $provider->key(),
                            'post_id' => $post_id,
                            'isbn' => $isbn,
                            'checked_at' => current_time('mysql'),
                            'ok' => 0,
                            'http_code' => null,
                            'target_url' => null,
                            'final_url' => null,
                            'data_json' => null,
                            'error_msg' => 'exception: ' . $e->getMessage(),
                        ]);
                    }
                }

                $count++;
                if ($count % 20 === 0) {
                    usleep(250000);
                }
            }
        }
    }

    /** @return ProviderInterface[] */
    public static function providers(): array {
        return [
            new AmazonProvider(),
            new PlaceholderProvider('fnac', 'Fnac'),
            new PlaceholderProvider('ebay', 'eBay'),
        ];
    }
}
