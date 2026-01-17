<?php
namespace FA_Marketplaces\Admin;

use FA_Marketplaces\Services\LinkBuilder;
use FA_Marketplaces\Services\CronRunner;
use FA_Marketplaces\Database\OffersTable;
use WP_Query;

if (!defined('ABSPATH')) { exit; }

class SettingsPage {

    public function hooks(): void {
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_post_fa_mkt_run_cron', [$this, 'handle_run_cron']);
        add_action('admin_post_fa_mkt_test_offer', [$this, 'handle_test_offer']);
        add_action('admin_post_fa_mkt_refresh_post', [$this, 'handle_refresh_post']);
        add_action('admin_post_fa_mkt_manual_capture', [$this, 'handle_manual_capture']);
        add_action('admin_post_fa_mkt_capture_queue_build', [$this, 'handle_capture_queue_build']);
        add_action('admin_post_fa_mkt_capture_queue_clear', [$this, 'handle_capture_queue_clear']);
        add_action('admin_post_fa_mkt_capture_queue_next', [$this, 'handle_capture_queue_next']);
        add_action('admin_notices', [$this, 'admin_notices']);
    }

    public function admin_menu(): void {
        add_options_page('Marketplaces', 'Marketplaces', 'manage_options', 'fa-marketplaces', [$this, 'render']);
    }

    public function register_settings(): void {
        register_setting('fa_marketplaces_group', LinkBuilder::OPTION_KEY, [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitize_settings'],
            'default' => LinkBuilder::get_settings(),
        ]);

        add_settings_section('fa_mkt_global', 'Réglages globaux', '__return_false', 'fa-marketplaces');
        add_settings_section('fa_mkt_amazon', 'Amazon', '__return_false', 'fa-marketplaces');

        add_settings_field('fa_mkt_post_type', 'Post type', [$this, 'field_post_type'], 'fa-marketplaces', 'fa_mkt_global');
        add_settings_field('fa_mkt_isbn_meta_keys', 'Clés meta ISBN', [$this, 'field_isbn_meta_keys'], 'fa-marketplaces', 'fa_mkt_global');
        add_settings_field('fa_mkt_asin_meta_key', 'Clé meta ASIN Amazon', [$this, 'field_asin_meta_key'], 'fa-marketplaces', 'fa_mkt_global');
        add_settings_field('fa_mkt_redirect', 'Redirections neutres', [$this, 'field_redirect'], 'fa-marketplaces', 'fa_mkt_global');

        add_settings_field('fa_mkt_amazon_enabled', 'Activer Amazon', [$this, 'field_amazon_enabled'], 'fa-marketplaces', 'fa_mkt_amazon');
        add_settings_field('fa_mkt_amazon_tag', 'Partner tag', [$this, 'field_amazon_tag'], 'fa-marketplaces', 'fa_mkt_amazon');
        add_settings_field('fa_mkt_amazon_domain', 'Domaine Amazon', [$this, 'field_amazon_domain'], 'fa-marketplaces', 'fa_mkt_amazon');
        add_settings_field('fa_mkt_amazon_mode', 'Mode de lien', [$this, 'field_amazon_mode'], 'fa-marketplaces', 'fa_mkt_amazon');
            add_settings_field('fa_mkt_amazon_best_effort', 'Récupération best‑effort', [$this, 'field_amazon_best_effort'], 'fa-marketplaces', 'fa_mkt_amazon');
}

    public function sanitize_settings($input): array {
        $settings = LinkBuilder::get_settings();
        if (!is_array($input)) return $settings;

        $global_in = $input['global'] ?? [];
        $amazon_in = $input['amazon'] ?? [];

        $settings['global']['post_type'] = sanitize_key($global_in['post_type'] ?? $settings['global']['post_type']);

        $keys_raw = $global_in['isbn_meta_keys'] ?? $settings['global']['isbn_meta_keys'];
        if (is_string($keys_raw)) $keys = array_filter(array_map('trim', explode(',', $keys_raw)));
        elseif (is_array($keys_raw)) $keys = $keys_raw;
        else $keys = ['isbn_1','isbn_2','isbn_3','isbn_4','isbn_5'];
        $keys = array_values(array_filter(array_map('sanitize_key', $keys)));
        if (empty($keys)) $keys = ['isbn_1','isbn_2','isbn_3','isbn_4','isbn_5'];
        $settings['global']['isbn_meta_keys'] = $keys;

        $settings['global']['amazon_asin_meta_key'] = sanitize_key($global_in['amazon_asin_meta_key'] ?? $settings['global']['amazon_asin_meta_key']);
        $settings['global']['use_redirect_links'] = !empty($global_in['use_redirect_links']);
        $settings['global']['redirect_base'] = sanitize_key($global_in['redirect_base'] ?? $settings['global']['redirect_base']);
        $settings['global']['redirect_param'] = sanitize_key($global_in['redirect_param'] ?? $settings['global']['redirect_param']);
        $settings['global']['redirect_isbn_param'] = sanitize_key($global_in['redirect_isbn_param'] ?? $settings['global']['redirect_isbn_param']);

        $settings['amazon']['enabled'] = !empty($amazon_in['enabled']);
        $settings['amazon']['tag'] = sanitize_text_field($amazon_in['tag'] ?? '');
        $settings['amazon']['domain'] = sanitize_text_field($amazon_in['domain'] ?? 'www.amazon.fr');

        $mode = sanitize_key($amazon_in['default_mode'] ?? 'dp_then_search');
        if (!in_array($mode, ['dp_then_search','search_only','dp_only'], true)) $mode = 'dp_then_search';
        $settings['amazon']['default_mode'] = $mode;
        $settings['amazon']['best_effort'] = !empty($amazon_in['best_effort']);

        return $settings;
    }

    private function settings(): array { return LinkBuilder::get_settings(); }

    

public function admin_notices(): void {
    if (!current_user_can('manage_options')) return;
    if (empty($_GET['page']) || $_GET['page'] !== 'fa-marketplaces') return;
    if (!empty($_GET['fa_mkt_test_ran'])) {
                $tkey = 'fa_mkt_last_test_' . get_current_user_id();
                $data = get_transient($tkey);
                delete_transient($tkey);
                if ($data) {
                    echo '<div class="notice notice-info is-dismissible"><p><strong>Test Amazon (best-effort)</strong></p><pre style="max-height:420px; overflow:auto;">' . esc_html(wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</pre></div>';
                } else {
                    echo '<div class="notice notice-warning is-dismissible"><p>Test exécuté, mais aucun résultat disponible (transient expiré).</p></div>';
                }
            }
            if (!empty($_GET['fa_mkt_capture_saved'])) {
                echo '<div class="notice notice-success is-dismissible"><p>Capture Amazon enregistrée.</p></div>';
            }
            if (!empty($_GET['fa_mkt_capture_queue_built'])) {
                echo '<div class="notice notice-success is-dismissible"><p>File de capture construite.</p></div>';
            }
            if (!empty($_GET['fa_mkt_capture_queue_cleared'])) {
                echo '<div class="notice notice-info is-dismissible"><p>File de capture vidée.</p></div>';
            }
            if (!empty($_GET['fa_mkt_refresh_post_ran'])) {
                echo '<div class="notice notice-success is-dismissible"><p>Livre rafraîchi (snapshots régénérés).</p></div>';
            }
            if (!empty($_GET['fa_mkt_cron_ran'])) {
        echo '<div class="notice notice-success is-dismissible"><p>Cron Marketplaces exécuté : offres rafraîchies.</p></div>';
    }
    if (!empty($_GET['fa_mkt_cron_error'])) {
        $msg = sanitize_text_field(wp_unslash($_GET['fa_mkt_cron_error']));
        echo '<div class="notice notice-error is-dismissible"><p>Erreur cron Marketplaces : ' . esc_html($msg) . '</p></div>';
    }
}



public function handle_test_offer(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden', 403);
    }
    check_admin_referer('fa_mkt_test_offer');

    $isbn = isset($_POST['isbn']) ? sanitize_text_field(wp_unslash($_POST['isbn'])) : '';
    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    $mkt = isset($_POST['marketplace']) ? sanitize_key(wp_unslash($_POST['marketplace'])) : 'amazon';

    if ($isbn === '') {
        $url = add_query_arg(['page' => 'fa-marketplaces', 'fa_mkt_cron_error' => rawurlencode('ISBN manquant')], admin_url('options-general.php'));
        wp_safe_redirect($url);
        exit;
    }

    OffersTable::ensure_tables();

    // Select provider
    $providers = CronRunner::providers();
    $provider = null;
    foreach ($providers as $p) {
        if ($p->key() === $mkt) { $provider = $p; break; }
    }
    if (!$provider) {
        $url = add_query_arg(['page' => 'fa-marketplaces', 'fa_mkt_cron_error' => rawurlencode('Marketplace inconnue')], admin_url('options-general.php'));
        wp_safe_redirect($url);
        exit;
    }

    try {
        $snap = $provider->snapshot($post_id, $isbn);
        // Store snapshot for display/front
        OffersTable::store_snapshot($snap);
        set_transient('fa_mkt_last_test_' . get_current_user_id(), $snap, 300);
        $url = add_query_arg(['page' => 'fa-marketplaces', 'fa_mkt_test_ran' => 1], admin_url('options-general.php'));
        wp_safe_redirect($url);
        exit;
    } catch (\Throwable $e) {
        $url = add_query_arg(['page' => 'fa-marketplaces', 'fa_mkt_cron_error' => rawurlencode($e->getMessage())], admin_url('options-general.php'));
        wp_safe_redirect($url);
        exit;
    }
}

public function handle_refresh_post(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden', 403);
    }
    check_admin_referer('fa_mkt_refresh_post');

    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    if ($post_id <= 0) {
        $url = add_query_arg(['page' => 'fa-marketplaces', 'fa_mkt_cron_error' => rawurlencode('post_id manquant')], admin_url('options-general.php'));
        wp_safe_redirect($url);
        exit;
    }

    OffersTable::ensure_tables();

    $isbns = LinkBuilder::get_isbns_for_post($post_id);
    $providers = CronRunner::providers();
    foreach ($isbns as $isbn) {
        foreach ($providers as $p) {
            try {
                $snap = $p->snapshot($post_id, $isbn);
                OffersTable::store_snapshot($snap);
            } catch (\Throwable $e) {
                OffersTable::store_snapshot([
                    'marketplace' => $p->key(),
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
    }

    $url = add_query_arg(['page' => 'fa-marketplaces', 'fa_mkt_refresh_post_ran' => 1], admin_url('options-general.php'));
    wp_safe_redirect($url);
    exit;
}



private function capture_token(): string {
    $key = 'fa_mkt_capture_token';
    $tok = get_option($key);
    if (!is_string($tok) || strlen($tok) < 16) {
        $tok = wp_generate_password(32, false, false);
        update_option($key, $tok, false);
    }
    return $tok;
}

private function user_queue_key(): string {
    return 'fa_mkt_capture_queue_' . get_current_user_id();
}



public function handle_manual_capture(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden', 403);
    }
    $token = isset($_POST['fa_mkt_token']) ? sanitize_text_field(wp_unslash($_POST['fa_mkt_token'])) : '';
    if ($token === '' || !hash_equals($this->capture_token(), $token)) {
        wp_die('Invalid token', 403);
    }

    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    $isbn = isset($_POST['isbn']) ? sanitize_text_field(wp_unslash($_POST['isbn'])) : '';
    $isbn = LinkBuilder::sanitize_isbn($isbn);

    $price_text = isset($_POST['price_text']) ? sanitize_text_field(wp_unslash($_POST['price_text'])) : '';
    $shipping_text = isset($_POST['shipping_text']) ? sanitize_text_field(wp_unslash($_POST['shipping_text'])) : '';
    $condition_text = isset($_POST['condition_text']) ? sanitize_text_field(wp_unslash($_POST['condition_text'])) : '';
    $source_url = isset($_POST['source_url']) ? esc_url_raw(wp_unslash($_POST['source_url'])) : '';

    $price = $this->extract_eur_amount($price_text);
    $shipping = $this->extract_eur_amount($shipping_text);
    $total = null;
    $total_text = '—';
    if ($price !== null && $shipping !== null) {
        $total = $price + $shipping;
        $total_text = number_format($total, 2, ',', ' ') . ' €';
    }

    OffersTable::ensure_tables();

    $data = [
        'partner_name' => 'Amazon',
        'price' => $price,
        'price_text' => $price_text !== '' ? $price_text : 'Voir sur Amazon',
        'condition' => null,
        'condition_text' => $condition_text !== '' ? $condition_text : 'Neuf & Occasion',
        'shipping' => $shipping,
        'shipping_text' => $shipping_text !== '' ? $shipping_text : 'Selon vendeur',
        'total' => $total,
        'total_text' => $total_text,
        'action_text' => "Voir l'offre",
        'action_url' => LinkBuilder::go_url($post_id, 'amazon', $isbn),
        'enabled' => true,
        'manual_lock' => true,
        'manual_updated_at' => current_time('mysql'),
        'manual_source_url' => $source_url,
        'source' => 'manual',
    ];

    $snap = [
        'marketplace' => 'amazon',
        'post_id' => $post_id,
        'isbn' => $isbn,
        'checked_at' => current_time('mysql'),
        'ok' => 1,
        'http_code' => 200,
        'target_url' => $source_url ?: null,
        'final_url' => $source_url ?: null,
        'data_json' => wp_json_encode($data),
        'error_msg' => null,
    ];

    OffersTable::store_snapshot($snap);

    // Advance queue if head matches
    $qkey = $this->user_queue_key();
    $queue = get_transient($qkey);
    if (is_array($queue) && !empty($queue)) {
        $head = $queue[0];
        if (isset($head['post_id'], $head['isbn']) && intval($head['post_id']) === $post_id && (string)$head['isbn'] === $isbn) {
            array_shift($queue);
            set_transient($qkey, array_values($queue), DAY_IN_SECONDS);
        }
    }

    echo 'OK';
    exit;
}

public function handle_capture_queue_build(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden', 403);
    }
    check_admin_referer('fa_mkt_capture_queue_build');

    $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'missing_price';
    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;

    $items = [];

    if ($mode === 'post' && $post_id > 0) {
        $isbns = LinkBuilder::get_isbns_for_post($post_id);
        foreach ($isbns as $isbn) {
            $isbn = LinkBuilder::sanitize_isbn((string)$isbn);
            if ($isbn) $items[] = ['post_id' => $post_id, 'isbn' => $isbn];
        }
    } else {
        $q = new WP_Query([
            'post_type' => 'livre',
            'posts_per_page' => 300,
            'post_status' => 'publish',
            'fields' => 'ids',
        ]);
        foreach ($q->posts as $pid) {
            $pid = intval($pid);
            $isbns = LinkBuilder::get_isbns_for_post($pid);
            foreach ($isbns as $isbn) {
                $isbn = LinkBuilder::sanitize_isbn((string)$isbn);
                if (!$isbn) continue;
                $cur = OffersTable::get_current('amazon', $pid, $isbn);
                if ($cur && !empty($cur['data_json'])) {
                    $dj = json_decode((string)$cur['data_json'], true);
                    $locked = is_array($dj) && !empty($dj['manual_lock']);
                    $has_price = is_array($dj) && (!empty($dj['price']) || (!empty($dj['price_text']) && $dj['price_text'] !== 'Voir sur Amazon'));
                    if ($locked && $has_price) continue;
                }
                $items[] = ['post_id' => $pid, 'isbn' => $isbn];
            }
        }
    }

    set_transient($this->user_queue_key(), array_values($items), DAY_IN_SECONDS);

    $url = add_query_arg(['page' => 'fa-marketplaces', 'tab' => 'capture', 'fa_mkt_capture_queue_built' => 1], admin_url('options-general.php'));
    wp_safe_redirect($url);
    exit;
}

public function handle_capture_queue_clear(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden', 403);
    }
    check_admin_referer('fa_mkt_capture_queue_clear');
    delete_transient($this->user_queue_key());
    $url = add_query_arg(['page' => 'fa-marketplaces', 'tab' => 'capture', 'fa_mkt_capture_queue_cleared' => 1], admin_url('options-general.php'));
    wp_safe_redirect($url);
    exit;
}

public function handle_capture_queue_next(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden', 403);
    }
    check_admin_referer('fa_mkt_capture_queue_next');

    $queue = get_transient($this->user_queue_key());
    if (!is_array($queue) || empty($queue)) {
        $url = add_query_arg(['page' => 'fa-marketplaces', 'tab' => 'capture'], admin_url('options-general.php'));
        wp_safe_redirect($url);
        exit;
    }
    $head = $queue[0];
    $post_id = intval($head['post_id'] ?? 0);
    $isbn = (string)($head['isbn'] ?? '');

    $settings = LinkBuilder::get_settings();
    $amazon = $settings['amazon'] ?? [];
    $domain = $amazon['domain'] ?? 'www.amazon.fr';
    $tag = $amazon['tag'] ?? '';

    // Use dp/ASIN link when possible (LinkBuilder already handles mode). 
    $target = LinkBuilder::amazon_url_from_isbn($isbn, $tag, $domain);

    set_transient('fa_mkt_capture_target_' . get_current_user_id(), [
        'post_id' => $post_id,
        'isbn' => $isbn,
        'target' => $target,
    ], 600);

    $url = add_query_arg(['page' => 'fa-marketplaces', 'tab' => 'capture', 'open' => 1], admin_url('options-general.php'));
    wp_safe_redirect($url);
    exit;
}

private function extract_eur_amount(string $text): ?float {
    $t = html_entity_decode($text);
    if (preg_match('/([0-9]{1,3}(?:[\\.,][0-9]{2})?)/', $t, $m)) {
        $num = str_replace(',', '.', $m[1]);
        return floatval($num);
    }
    return null;
}

public function handle_run_cron(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden', 403);
    }
    check_admin_referer('fa_mkt_run_cron');

    // Avoid timeouts for small batches (30-100 livres)
    if (function_exists('set_time_limit')) { @set_time_limit(0); }

    try {
        OffersTable::ensure_tables();
            CronRunner::run_daily();
        $url = add_query_arg(['page' => 'fa-marketplaces', 'fa_mkt_cron_ran' => 1], admin_url('options-general.php'));
        wp_safe_redirect($url);
        exit;
    } catch (\Throwable $e) {
        $url = add_query_arg(['page' => 'fa-marketplaces', 'fa_mkt_cron_error' => rawurlencode($e->getMessage())], admin_url('options-general.php'));
        wp_safe_redirect($url);
        exit;
    }
}

public function render(): void {
        if (!current_user_can('manage_options')) return;
        echo '<div class="wrap"><h1>Marketplaces</h1>';
        echo '<p>V1 : liens Amazon (sans API) + redirections neutres + fonction d\'affichage.</p>';
        echo '<form method="post" action="options.php">';
        settings_fields('fa_marketplaces_group');
        do_settings_sections('fa-marketplaces');
        submit_button('Enregistrer');
        echo '</form>';

        // Manual cron trigger
        echo '<hr />';
        echo '<h2>Maintenance</h2>';
        echo '<h3>Tester une offre (debug)</h3>';
        echo '<p>Effectue une seule requête (Amazon best-effort) pour diagnostiquer la récupération prix/livraison/état. Le résultat est affiché ci-dessous.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="fa_mkt_test_offer" />';
        wp_nonce_field('fa_mkt_test_offer');
        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr><th scope="row"><label for="fa_mkt_test_post_id">Post ID (optionnel)</label></th><td><input name="post_id" id="fa_mkt_test_post_id" type="number" class="small-text" value="" /></td></tr>';
        echo '<tr><th scope="row"><label for="fa_mkt_test_isbn">ISBN (10 ou 13)</label></th><td><input name="isbn" id="fa_mkt_test_isbn" type="text" class="regular-text" placeholder="978... ou 207..." /></td></tr>';
        echo '<tr><th scope="row"><label for="fa_mkt_test_mkt">Marketplace</label></th><td><select name="marketplace" id="fa_mkt_test_mkt"><option value="amazon">Amazon</option></select></td></tr>';
        echo '</tbody></table>';
        submit_button('Lancer le test', 'secondary');
        echo '</form>';
        echo '<h3>Rafraîchir un livre (post_id)</h3>';
        echo '<p>Relance les snapshots (Amazon + placeholders) uniquement pour un livre donné.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="fa_mkt_refresh_post" />';
        wp_nonce_field('fa_mkt_refresh_post');
        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr><th scope="row"><label for="fa_mkt_refresh_post_id">Post ID</label></th><td><input name="post_id" id="fa_mkt_refresh_post_id" type="number" class="small-text" required /></td></tr>';
        echo '</tbody></table>';
        submit_button('Rafraîchir ce livre', 'secondary');
        echo '</form>';
        echo '<hr />';
        echo '<p>Permet de rafraîchir immédiatement les offres (équivalent du cron quotidien).</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="fa_mkt_run_cron" />';
        wp_nonce_field('fa_mkt_run_cron');
        submit_button('Lancer le cron maintenant', 'secondary');
        echo '</form>';

        echo '</div>';
    }

    public function field_post_type(): void {
        $s = $this->settings();
        $v = esc_attr($s['global']['post_type'] ?? 'livre');
        echo "<input type='text' name='".esc_attr(LinkBuilder::OPTION_KEY)."[global][post_type]' value='{$v}' class='regular-text' />";
    }

    public function field_isbn_meta_keys(): void {
        $s = $this->settings();
        $keys = $s['global']['isbn_meta_keys'] ?? ['isbn_1','isbn_2','isbn_3','isbn_4','isbn_5'];
        if (is_array($keys)) $keys = implode(', ', $keys);
        $v = esc_attr($keys);
        echo "<input type='text' name='".esc_attr(LinkBuilder::OPTION_KEY)."[global][isbn_meta_keys]' value='{$v}' class='regular-text' />";
        echo "<p class='description'>Ex: <code>isbn_ca, isbn_a, isbn_5, isbn_4, isbn_3, isbn_2, isbn_1</code></p>";
    }

    public function field_asin_meta_key(): void {
        $s = $this->settings();
        $v = esc_attr($s['global']['amazon_asin_meta_key'] ?? 'amazon_asin');
        echo "<input type='text' name='".esc_attr(LinkBuilder::OPTION_KEY)."[global][amazon_asin_meta_key]' value='{$v}' class='regular-text' />";
    }

    public function field_redirect(): void {
        $s = $this->settings();
        $g = $s['global'] ?? [];

        $checked = !empty($g['use_redirect_links']) ? 'checked' : '';
        echo "<label><input type='checkbox' name='".esc_attr(LinkBuilder::OPTION_KEY)."[global][use_redirect_links]' value='1' {$checked} /> Activer les liens de redirection</label>";

        $base = esc_attr($g['redirect_base'] ?? 'go');
        $param = esc_attr($g['redirect_param'] ?? 'mkt');
        $isbn_param = esc_attr($g['redirect_isbn_param'] ?? 'isbn');

        echo "<p style='margin-top:8px;'><label><strong>Base URL</strong> </label> ";
        echo "<input type='text' name='".esc_attr(LinkBuilder::OPTION_KEY)."[global][redirect_base]' value='{$base}' class='small-text' /> ";
        echo "<span class='description'>Ex: <code>/go/123/</code></span></p>";

        echo "<p><label><strong>Param marketplace</strong> </label> ";
        echo "<input type='text' name='".esc_attr(LinkBuilder::OPTION_KEY)."[global][redirect_param]' value='{$param}' class='small-text' /> ";
        echo "<span class='description'>Ex: <code>?mkt=amazon</code></span></p>";

        echo "<p><label><strong>Param ISBN</strong> </label> ";
        echo "<input type='text' name='".esc_attr(LinkBuilder::OPTION_KEY)."[global][redirect_isbn_param]' value='{$isbn_param}' class='small-text' /> ";
        echo "<span class='description'>Ex: <code>&amp;isbn=978...</code></span></p>";
    }

    public function field_amazon_enabled(): void {
        $s = $this->settings();
        $checked = !empty($s['amazon']['enabled']) ? 'checked' : '';
        echo "<label><input type='checkbox' name='".esc_attr(LinkBuilder::OPTION_KEY)."[amazon][enabled]' value='1' {$checked} /> Amazon activé</label>";
    }

    public function field_amazon_tag(): void {
        $s = $this->settings();
        $v = esc_attr($s['amazon']['tag'] ?? '');
        echo "<input type='text' name='".esc_attr(LinkBuilder::OPTION_KEY)."[amazon][tag]' value='{$v}' class='regular-text' placeholder='ex: fricorpaventu-21' />";
    }

    public function field_amazon_domain(): void {
        $s = $this->settings();
        $v = esc_attr($s['amazon']['domain'] ?? 'www.amazon.fr');
        echo "<input type='text' name='".esc_attr(LinkBuilder::OPTION_KEY)."[amazon][domain]' value='{$v}' class='regular-text' />";
    }

    public function field_amazon_mode(): void {
        $s = $this->settings();
        $v = $s['amazon']['default_mode'] ?? 'dp_then_search';

        echo "<select name='" . esc_attr(LinkBuilder::OPTION_KEY) . "[amazon][default_mode]'>";

        $opts = [
            'dp_then_search' => 'dp/ASIN en priorité, puis recherche par ISBN (fallback)',
            'dp_only'        => 'dp/ASIN uniquement',
            'search_only'    => 'Recherche par ISBN uniquement',
        ];

        foreach ($opts as $key => $label) {
            $sel = selected($v, $key, false);
            echo "<option value='" . esc_attr($key) . "' {$sel}>" . esc_html($label) . "</option>";
        }

        echo "</select>";
    }

    public function field_amazon_best_effort(): void {
        $s = $this->settings();
        $val = !empty($s['amazon']['best_effort']);

        echo '<label><input type="checkbox" name="' . esc_attr(LinkBuilder::OPTION_KEY) . '[amazon][best_effort]" value="1" ' . checked(true, $val, false) . ' /> ';
        echo 'Tenter de récupérer automatiquement prix / livraison / état depuis la page Amazon (expérimental, peut échouer si Amazon bloque).</label>';
    }


private function render_capture_tab(): void {
    OffersTable::ensure_tables();
    $token = $this->capture_token();
    $queue = get_transient($this->user_queue_key());
    if (!is_array($queue)) $queue = [];
    $head = $queue[0] ?? null;

    $target_info = get_transient('fa_mkt_capture_target_' . get_current_user_id());
    if (is_array($target_info)) {
        delete_transient('fa_mkt_capture_target_' . get_current_user_id());
    } else {
        $target_info = null;
    }

    echo '<h2>Capture Amazon (manuel, une seule fenêtre)</h2>';
    echo '<p>Le cron quotidien reste stable (lien + disponibilité). Les prix/livraisons/états Amazon sont capturés <strong>manuellement</strong> dans ton navigateur admin puis verrouillés en base.</p>';

    echo '<h3>1) Construire la file</h3>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="fa_mkt_capture_queue_build" />';
    wp_nonce_field('fa_mkt_capture_queue_build');
    echo '<p><label><input type="radio" name="mode" value="missing_price" checked> Tous les livres sans capture</label></p>';
    echo '<p><label><input type="radio" name="mode" value="post"> Un livre (post_id)</label> ';
    echo '<input type="number" name="post_id" class="small-text" placeholder="604" /></p>';
    submit_button('Construire la file', 'secondary', 'submit', false);
    echo '</form>';

    echo '<h3>2) File actuelle</h3>';
    echo '<p><strong>' . esc_html((string)count($queue)) . '</strong> élément(s) dans la file.</p>';
    if ($head) {
        echo '<p>Prochain : post_id <strong>' . esc_html((string)$head['post_id']) . '</strong> — ISBN <strong>' . esc_html((string)$head['isbn']) . '</strong></p>';
    }

    echo '<form method="post" style="display:inline-block; margin-right:10px;" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="fa_mkt_capture_queue_next" />';
    wp_nonce_field('fa_mkt_capture_queue_next');
    submit_button('Ouvrir la fiche Amazon (prochain)', 'primary', 'submit', false);
    echo '</form>';

    echo '<form method="post" style="display:inline-block;" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="fa_mkt_capture_queue_clear" />';
    wp_nonce_field('fa_mkt_capture_queue_clear');
    submit_button('Vider la file', 'secondary', 'submit', false);
    echo '</form>';

    echo '<h3>3) Bookmarklet</h3>';
    echo '<p>Glisse ce lien dans ta barre de favoris, puis clique-le sur une page produit Amazon (dans la fenêtre Amazon).</p>';

    $endpoint = admin_url('admin-post.php?action=fa_mkt_manual_capture');
    $fallback_post = $head ? (string)$head['post_id'] : '';
    $fallback_isbn = $head ? (string)$head['isbn'] : '';

    $bm = "(function(){try{var d=document;var g=function(sel){var el=d.querySelector(sel);return el?el.value:''};"
        . "var txt=function(sel){var el=d.querySelector(sel);return el?el.textContent.trim():''};"
        . "var asin='';var m=location.pathname.match(/\\/dp\\/([A-Z0-9]{10})/i); if(m){asin=m[1];}"
        . "var price=g('input[name=\"items[0.base][customerVisiblePrice][displayString]\"]')||txt('.a-price .a-offscreen')||'';"
        . "var ship='';var shipEl=d.querySelector('[data-csa-c-delivery-price]'); if(shipEl){ship=shipEl.getAttribute('data-csa-c-delivery-price')||'';}"
        . "var cond='';var m2=d.body.innerText.match(/D\\x27occasion:\\s*([^\\n\\r]+)/); if(m2){cond=m2[1].trim();}"
        . "var f=d.createElement('form');f.method='POST';f.action='" + endpoint.replace("'", "\\'") + "';f.target='fa_mkt_iframe';"
        . "var add=function(k,v){var i=d.createElement('input');i.type='hidden';i.name=k;i.value=v||'';f.appendChild(i);};"
        . "add('fa_mkt_token','" + token + "');"
        . "add('post_id','" + fallback_post + "');"
        . "add('isbn',asin||'" + fallback_isbn + "');"
        . "add('price_text',price);add('shipping_text',ship);add('condition_text',cond);add('source_url',location.href);"
        . "var ifr=d.getElementById('fa_mkt_iframe'); if(!ifr){ifr=d.createElement('iframe');ifr.name='fa_mkt_iframe';ifr.id='fa_mkt_iframe';ifr.style.display='none';d.body.appendChild(ifr);} "
        . "d.body.appendChild(f);f.submit();setTimeout(function(){alert('Capture envoyée à Feuille Aventure.');},250);}"
        . "catch(e){alert('Erreur capture: '+e);}})();";

    echo '<p><a class="button" href="javascript:' . esc_attr($bm) . '">Capturer Amazon (Feuille Aventure)</a></p>';
    echo '<p><small>Après capture : reviens sur cet onglet WP, puis clique “Ouvrir la fiche Amazon (prochain)” pour enchaîner. La fenêtre Amazon est réutilisée.</small></p>';

    if ($target_info && !empty($target_info['target'])) {
        $t = esc_js((string)$target_info['target']);
        echo "<script>(function(){var w=window.open('', 'fa_amazon_window'); if(!w||w.closed){w=window.open('{$t}','fa_amazon_window');}else{w.location='{$t}'; w.focus();}})();</script>";
        echo '<div class="notice notice-info"><p>Fiche ouverte dans la fenêtre Amazon : post_id <strong>' . esc_html((string)$target_info['post_id']) . '</strong>, ISBN <strong>' . esc_html((string)$target_info['isbn']) . '</strong>.</p></div>';
    }
}

}
