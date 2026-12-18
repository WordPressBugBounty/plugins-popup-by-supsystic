<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0: the sales a popup or a form brought. An order (a conversion that is paid or completed) belongs to the
 * last form the contact sent in the WINDOW_DAYS before it, and to the popup that form was sent from.
 * - New sends keep the popup they came from (form_submits.popup_id, written when the form is sent in a popup).
 * - Sends from before that column existed have no popup: a form that sits in exactly one popup gives it to that popup.
 * Read only: nothing is stored on the orders, so the past orders count too, and an order is never counted twice for
 * popups (or twice for forms).
 */
class CesRevenuePpsgen
{
  const WINDOW_DAYS = 30;
  const STATUSES = "'paid','completed'";

  public static function available(): bool
  {
    global $wpdb;
    static $ok = null;
    if ($ok === null) {
      $ok = (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . 'ppsgen_eca_conversions')) === $wpdb->prefix . 'ppsgen_eca_conversions'
        && (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . 'ppsgen_form_submits')) === $wpdb->prefix . 'ppsgen_form_submits';
    }
    return $ok;
  }

  /** Does form_submits have the popup column yet (added by the form module's tables update)? */
  public static function hasPopupColumn(): bool
  {
    global $wpdb;
    static $has = null;
    if ($has === null) {
      $has = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$wpdb->prefix}ppsgen_form_submits LIKE %s", 'popup_id'));
    }
    return $has;
  }

  /** form id => the one popup it sits in (forms in several popups, or in none, are left out) */
  public static function formOwners(): array
  {
    global $wpdb;
    static $owners = null;
    if ($owners !== null) {
      return $owners;
    }
    $in = [];
    // an A/B variant shares its form with the main popup: they count as the main popup
    if (!class_exists('CesAbPpsgen') && defined('PPSGEN_PLUGIN_DIR') && is_readable(PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php')) {
      require_once PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php';
    }
    foreach ((array) $wpdb->get_results("SELECT popup_id, settings FROM {$wpdb->prefix}ppsgen_popup_fields WHERE type = 'form'", ARRAY_A) as $row) {
      $settings = json_decode((string) ($row['settings'] ?? ''), true);
      $formId = is_array($settings) ? (int) ($settings['form_id'] ?? 0) : 0;
      if ($formId > 0) {
        $popupId = (int) $row['popup_id'];
        $base = class_exists('CesAbPpsgen') ? (int) CesAbPpsgen::baseOf($popupId) : 0;
        $in[$formId][$base > 0 ? $base : $popupId] = true;
      }
    }
    $owners = [];
    foreach ($in as $formId => $popups) {
      if (count($popups) === 1) {
        $owners[$formId] = (int) array_key_first($popups);
      }
    }
    return $owners;
  }

  /**
   * The orders with the send they belong to: conv_id, value, currency, form_id, popup_id (0 = no popup).
   * $where narrows the sends (SQL on s, with its params), e.g. one popup's or one form's.
   */
  protected static function credited(string $where = '1=1', array $params = [], array $conversionIds = []): array
  {
    global $wpdb;
    if (!self::available()) {
      return [];
    }
    $conv = $wpdb->prefix . 'ppsgen_eca_conversions';
    $subs = $wpdb->prefix . 'ppsgen_form_submits';
    $popupCol = self::hasPopupColumn() ? 's.popup_id' : '0';
    $convWhere = '';
    if ($conversionIds) {
      $convWhere = ' AND c.id IN (' . implode(',', array_map('intval', $conversionIds)) . ')';
    }
    $sql = "SELECT c.id AS conv_id, c.value, c.currency, s.form_id, {$popupCol} AS popup_id, s.created_date
      FROM {$conv} c
      INNER JOIN {$subs} s ON s.id = (
        SELECT s2.id FROM {$subs} s2
        WHERE s2.contact_id = c.contact_id AND s2.created_date <= c.converted_at
          AND s2.created_date >= DATE_SUB(c.converted_at, INTERVAL " . (int) self::WINDOW_DAYS . " DAY)
        ORDER BY s2.created_date DESC, s2.id DESC LIMIT 1
      )
      WHERE c.contact_id > 0 AND c.status IN (" . self::STATUSES . "){$convWhere} AND ({$where})";
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the parts are built above, values go through prepare
    $rows = $params ? $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A) : $wpdb->get_results($sql, ARRAY_A);
    $rows = is_array($rows) ? $rows : [];
    $since = (string) get_option('ppsgen_form_submits_popup_since', '');
    $owners = self::formOwners();
    foreach ($rows as &$row) {
      $row['popup_id'] = (int) $row['popup_id'];
      // a send from before popups were recorded: the popup its form sits in
      if (!$row['popup_id'] && ($since === '' || (string) $row['created_date'] < $since)) {
        $row['popup_id'] = (int) ($owners[(int) $row['form_id']] ?? 0);
      }
    }
    unset($row);
    return $rows;
  }

  protected static function total(array $rows): array
  {
    $value = 0.0;
    $currency = '';
    foreach ($rows as $row) {
      $value += (float) $row['value'];
      $currency = $currency ?: (string) $row['currency'];
    }
    return ['orders' => count($rows), 'value' => $value, 'currency' => $currency];
  }

  /** ['orders' => n, 'value' => sum, 'currency' => …] of one popup */
  public static function forPopup(int $popupId): array
  {
    if ($popupId <= 0) {
      return self::total([]);
    }
    $forms = array_keys(array_filter(self::formOwners(), static function ($owner) use ($popupId) {
      return $owner === $popupId;
    }));
    $where = self::hasPopupColumn() ? 's.popup_id = %d' : '0 = %d';
    $params = [$popupId];
    if ($forms) {
      $where .= ' OR s.form_id IN (' . implode(',', array_map('intval', $forms)) . ')';
    }
    return self::total(array_values(array_filter(self::credited($where, $params), static function ($row) use ($popupId) {
      return (int) $row['popup_id'] === $popupId;
    })));
  }

  /** ['orders' => n, 'value' => sum, 'currency' => …] of one form (in popups and on pages) */
  public static function forForm(int $formId): array
  {
    return $formId > 0 ? self::total(self::credited('s.form_id = %d', [$formId])) : self::total([]);
  }

  /** conversion id => ['popup_id' => …, 'form_id' => …] for the orders that came from a form */
  public static function sources(array $conversionIds): array
  {
    $conversionIds = array_values(array_filter(array_map('intval', $conversionIds)));
    if (!$conversionIds) {
      return [];
    }
    $out = [];
    foreach (self::credited('1=1', [], $conversionIds) as $row) {
      $out[(int) $row['conv_id']] = ['popup_id' => (int) $row['popup_id'], 'form_id' => (int) $row['form_id']];
    }
    return $out;
  }

  /** The form's Stats rows (free and PRO templates): orders, revenue, orders per send; '' when it brought none */
  public static function formStatsHtml(int $formId, int $successSends): string
  {
    $sales = self::forForm($formId);
    if ($sales['orders'] <= 0) {
      return '';
    }
    $rate = $successSends > 0 ? number_format_i18n(round($sales['orders'] / $successSends * 100, 1), 1) . '%' : '—';
    return '<div class="ppsgenFormStatsWrapper" title="' . esc_attr(sprintf(__('Paid or completed orders within %d days after the person sent this form. Each order in Reports › Conversions.', 'popup-by-supsystic'), self::WINDOW_DAYS)) . '">'
      . '<div class="ppsgenFormStatsRow"><span class="dashicons dashicons-cart"></span> ' . esc_html__('Orders:', 'popup-by-supsystic') . ' <span>' . esc_html(number_format_i18n((int) $sales['orders'])) . '</span></div>'
      . '<div class="ppsgenFormStatsRow"><span class="dashicons dashicons-money-alt"></span> ' . esc_html__('Revenue:', 'popup-by-supsystic') . ' <span>' . esc_html(self::money((float) $sales['value'], (string) $sales['currency'])) . '</span></div>'
      . '<div class="ppsgenFormStatsRow"><span class="dashicons dashicons-chart-line"></span> ' . esc_html__('Orders per send:', 'popup-by-supsystic') . ' <span>' . esc_html($rate) . '</span></div>'
      . '</div>';
  }

  /** "$1,234.50" in the shop's format when WooCommerce is there, else "1,234.50 USD" */
  public static function money(float $value, string $currency = ''): string
  {
    if (function_exists('wc_price') && function_exists('get_woocommerce_currency') && ($currency === '' || $currency === get_woocommerce_currency())) {
      return trim(wp_strip_all_tags(html_entity_decode(wc_price($value), ENT_QUOTES)));
    }
    return number_format_i18n($value, 2) . ($currency !== '' ? ' ' . $currency : '');
  }
}
