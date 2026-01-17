<?php
namespace FA_Marketplaces\Public;

use FA_Marketplaces\Database\OffersTable;
use FA_Marketplaces\Services\LinkBuilder;

if (!defined('ABSPATH')) { exit; }

function render_merchants_table(int $post_id, array $args = []): string {
    $args = wp_parse_args($args, [
        'isbn'  => null,
        'echo'  => true,
        'title' => '',
        'show_placeholders' => true,
        'hide_invalid' => true,
    ]);

    $isbn = is_string($args['isbn']) ? $args['isbn'] : '';
    $isbn = $isbn ? LinkBuilder::sanitize_isbn($isbn) : '';

    if ($isbn === '') {
        $html = '';
        if (!empty($args['echo'])) echo $html;
        return $html;
    }

    $rows = OffersTable::get_current_offers(intval($post_id), $isbn);

    $by = [];
    foreach ($rows as $r) {
        $by[$r['marketplace']] = $r;
    }

    $order = ['amazon', 'fnac', 'ebay'];

    ob_start();
    ?>
    <div class="margin-bottom-md">
      <?php if (!empty($args['title'])): ?>
        <h2><?php echo esc_html($args['title']); ?></h2>
      <?php endif; ?>

      <table class="table table--expanded@sm tv5-position-relative tv5-z-index-1 tv5-width-100% tv5-text-sm js-table" aria-label="Comparateur de prix">
        <thead class="table__header table__header--sticky">
          <tr class="table__row">
            <th class="table__cell tv5-text-left" scope="col">Sites partenaires</th>
            <th class="table__cell tv5-text-left" scope="col">Prix</th>
            <th class="table__cell tv5-text-left" scope="col">État</th>
            <th class="table__cell tv5-text-left" scope="col">Livraison</th>
            <th class="table__cell tv5-text-left" scope="col">Total</th>
            <th class="table__cell tv5-text-left" scope="col">Action</th>
          </tr>
        </thead>

        <tbody class="table__body">
          <?php foreach ($order as $mkt): ?>
            <?php
              if (!isset($by[$mkt])) continue;

              $row = $by[$mkt];
              $ok  = intval($row['ok']) === 1;

              $data = [];
              if (!empty($row['data_json'])) {
                $decoded = json_decode($row['data_json'], true);
                if (is_array($decoded)) $data = $decoded;
              }

              $partner = $data['partner_name'] ?? strtoupper($mkt);
              $price_text = $data['price_text'] ?? '—';
              $cond_text = $data['condition_text'] ?? '—';
              $ship_text = $data['shipping_text'] ?? '—';
              $total_text = $data['total_text'] ?? '—';
              $action_text = $data['action_text'] ?? '—';
              $action_url = $data['action_url'] ?? null;

              if ($mkt === 'amazon' && !empty($args['hide_invalid']) && !$ok) continue;
              if ($mkt !== 'amazon' && empty($args['show_placeholders']) && !$ok) continue;

              if ($action_url) {
                $action_html = '<a class="tv5-btn tv5-btn--subtle" href="' . esc_url($action_url) . '" target="_blank" rel="nofollow noopener sponsored">' . esc_html($action_text) . '</a>';
              } else {
                $action_html = '<button class="tv5-btn tv5-btn--subtle" type="button" disabled>' . esc_html($action_text) . '</button>';
              }
            ?>
            <tr class="table__row">
              <td class="table__cell" role="cell">
                <span class="table__label" aria-hidden="true">Partenaire:</span> <?php echo esc_html($partner); ?>
              </td>

              <td class="table__cell" role="cell">
                <span class="table__label" aria-hidden="true">Prix:</span> <?php echo esc_html($price_text); ?>
              </td>

              <td class="table__cell tv5-text-center" role="cell">
                <span class="table__label" aria-hidden="true">État:</span> <?php echo esc_html($cond_text); ?>
              </td>

              <td class="table__cell tv5-ws-nowrap" role="cell">
                <span class="table__label" aria-hidden="true">Livraison:</span> <?php echo esc_html($ship_text); ?>
              </td>

              <td class="table__cell tv5-ws-nowrap" role="cell">
                <span class="table__label" aria-hidden="true">Total:</span> <?php echo esc_html($total_text); ?>
              </td>

              <td class="table__cell" role="cell">
                <span class="table__label" aria-hidden="true">Action:</span>
                <?php echo $action_html; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <p class="text-sm color-contrast-medium margin-top-xs">
        Données rafraîchies par cron (1×/jour). Les prix/états/livraisons seront enrichis à l’API en V2.
      </p>
    </div>
    <?php

    $html = (string) ob_get_clean();
    if (!empty($args['echo'])) echo $html;
    return $html;
}
