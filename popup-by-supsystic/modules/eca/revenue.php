<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0: the sales a popup or a form brought. An order (a conversion that is paid or completed) belongs to the
 * last form the contact sent in the WINDOW_DAYS before it, and to the popup that form was sent from.
 * - New sends keep the popup they came from (form_submits.popup_id, written when the form is sent in a popup).
 * - Sends from before that column existed have no popup: a form that sits in exactly one popup gives it to that popup.
 * - CES 2.3.2 "Count sales" (sales.php, off by default): an order after a click in a popup, when no form brought it.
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
  protected static function credited(string $where = '1=1', array $params = [], array $conversionIds = [], string $bought = ''): array
  {
    global $wpdb;
    if (!self::available()) {
      return [];
    }
    $conv = $wpdb->prefix . 'ppsgen_eca_conversions';
    $subs = $wpdb->prefix . 'ppsgen_form_submits';
    $popupCol = self::hasPopupColumn() ? 's.popup_id' : '0';
    $convWhere = $bought;
    if ($conversionIds) {
      $convWhere .= ' AND c.id IN (' . implode(',', array_map('intval', $conversionIds)) . ')';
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

  /** Has anything been sold here at all (a shop of any kind)? */
  public static function hasAny(): bool
  {
    global $wpdb;
    return self::available() && (bool) $wpdb->get_var("SELECT id FROM {$wpdb->prefix}ppsgen_eca_conversions LIMIT 1");
  }

  /** SQL for form_submits s: the sends from a popup, also those from before the popup was kept with each */
  public static function sendsOfPopupSql(int $popupId): string
  {
    global $wpdb;
    $sql = self::hasPopupColumn() ? 's.popup_id = ' . $popupId : '0';
    $forms = array_keys(array_filter(self::formOwners(), static function ($owner) use ($popupId) {
      return $owner === $popupId;
    }));
    if ($forms) {
      $since = (string) get_option('ppsgen_form_submits_popup_since', '');
      $old = 's.form_id IN (' . implode(',', array_map('intval', $forms)) . ')';
      $old .= $since !== '' ? $wpdb->prepare(' AND s.created_date < %s', $since) : '';
      $sql .= self::hasPopupColumn() ? " OR (s.popup_id = 0 AND {$old})" : " OR ({$old})";
    }
    return $sql;
  }

  /** SQL for conversions c: bought from..to (days, '' = no limit) */
  protected static function boughtSql(string $from, string $to): string
  {
    global $wpdb;
    return ($from !== '' ? $wpdb->prepare(' AND c.converted_at >= %s', $from . ' 00:00:00') : '') . ($to !== '' ? $wpdb->prepare(' AND c.converted_at <= %s', $to . ' 23:59:59') : '');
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

  /** The orders of one popup or form, bought from..to: the rows of credited() */
  public static function ordersOf(string $kind, int $id, string $from = '', string $to = ''): array
  {
    if ($id <= 0) {
      return [];
    }
    $bought = self::boughtSql($from, $to);
    if ($kind === 'f') {
      return self::credited('s.form_id = %d', [$id], [], $bought);
    }
    $forms = array_keys(array_filter(self::formOwners(), static function ($owner) use ($id) {
      return $owner === $id;
    }));
    $where = self::hasPopupColumn() ? 's.popup_id = %d' : '0 = %d';
    if ($forms) {
      $where .= ' OR s.form_id IN (' . implode(',', array_map('intval', $forms)) . ')';
    }
    $rows = array_values(array_filter(self::credited($where, [$id], [], $bought), static function ($row) use ($id) {
      return (int) $row['popup_id'] === $id;
    }));
    return array_merge($rows, self::clickedOrders($id, $bought));
  }

  /** CES 2.3.2 "Count sales": the orders after a click in the popup that no sent form of a popup brought */
  protected static function clickedOrders(int $popupId, string $bought): array
  {
    if (!self::available() || !CesSalesPpsgen::columnReady(false)) {
      return [];
    }
    global $wpdb;
    $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT c.id AS conv_id, c.value, c.currency, 0 AS form_id, c.popup_id, c.converted_at AS created_date FROM {$wpdb->prefix}ppsgen_eca_conversions c WHERE c.popup_id = %d AND c.status IN (" . self::STATUSES . ')', $popupId) . $bought, ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $byForm = [];
    foreach ($rows ? self::credited('1=1', [], array_column($rows, 'conv_id')) : [] as $row) {
      if ($row['popup_id']) {
        $byForm[(int) $row['conv_id']] = true;
      }
    }
    return array_values(array_filter($rows, static function ($row) use ($byForm) {
      return !isset($byForm[(int) $row['conv_id']]);
    }));
  }

  /** ['orders' => n, 'value' => sum, 'currency' => …] of one popup (bought from..to; '' = all time) */
  public static function forPopup(int $popupId, string $from = '', string $to = ''): array
  {
    return self::total(self::ordersOf('p', $popupId, $from, $to));
  }

  /** ['orders' => n, 'value' => sum, 'currency' => …] of one form (in popups and on pages) */
  public static function forForm(int $formId, string $from = '', string $to = ''): array
  {
    return self::total(self::ordersOf('f', $formId, $from, $to));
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
    // CES 2.3.2: a click in a popup before the order, when no popup's form was sent
    if (CesSalesPpsgen::columnReady(false)) {
      global $wpdb;
      foreach ((array) $wpdb->get_results("SELECT id, popup_id FROM {$wpdb->prefix}ppsgen_eca_conversions WHERE popup_id > 0 AND status IN (" . self::STATUSES . ') AND id IN (' . implode(',', $conversionIds) . ')', ARRAY_A) as $row) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- numbers
        if (empty($out[(int) $row['id']]['popup_id'])) {
          $out[(int) $row['id']] = ['popup_id' => (int) $row['popup_id'], 'form_id' => 0];
        }
      }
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
