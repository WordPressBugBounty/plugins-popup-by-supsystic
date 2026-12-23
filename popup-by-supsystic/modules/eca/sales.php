<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.2 "Count sales" (off by default; the Sales card of a popup's or form's Stats, and Settings › Popups): an order
 * made within 7 days after a click in a popup belongs to that popup. Switched on it also records WooCommerce orders
 * (Reports › Conversions). The browser then keeps one cookie, set only by a click in a popup: the popup's number and the
 * time. The WP Consent API, when a site has it, is asked first (statistics). An order that came from a form the person
 * sent stays with that form's popup (CesRevenuePpsgen), so no order counts twice.
 */
final class CesSalesPpsgen
{
  const OPTION = 'ppsgen_count_sales';
  const COOKIE = 'ppsgen_popup_click';
  const META = '_ppsgen_popup_click';
  const DAYS = 7;

  public static function on(): bool
  {
    return in_array((string) get_option(self::OPTION, ''), ['1', '2'], true);
  }

  /** The switch back for a form or an email: there only if the orders are recorded because of it */
  public static function offSwitch(): string
  {
    return (string) get_option(self::OPTION) === '2' ? 'off' : '';
  }

  /** '1' = orders were recorded before, '2' = recording was switched on with it (and goes off with it) */
  public static function set(bool $on): void
  {
    if ($on === self::on()) {
      return;
    }
    if (!$on) {
      if ((string) get_option(self::OPTION) === '2') {
        update_option(CesCommercePpsgen::CONV_OPTION, '0', false);
      }
      update_option(self::OPTION, '0', true);
      return;
    }
    $recorded = CesCommercePpsgen::recordsOrders();
    if (!$recorded) {
      update_option(CesCommercePpsgen::CONV_OPTION, '1', false);
    }
    self::columnReady();
    update_option(self::OPTION, $recorded ? '1' : '2', true);
  }

  public static function register(): void
  {
    add_action('woocommerce_checkout_order_processed', [__CLASS__, 'keepOnOrder'], 5);
    add_action('woocommerce_store_api_checkout_order_processed', [__CLASS__, 'keepOnOrder'], 5);
    add_filter('wp_consent_api_registered_' . plugin_basename(PPSGEN_PLUGIN_DIR . 'pps.php'), '__return_true');
    add_action('init', [__CLASS__, 'describeCookie'], 20);
  }

  /** For the cookie list of consent plugins (WP Consent API) */
  public static function describeCookie(): void
  {
    if (function_exists('wp_add_cookie_info') && self::on()) {
      wp_add_cookie_info(self::COOKIE, 'Customer Engagement System', 'statistics', __('7 days', 'popup-by-supsystic'), __('Which popup was clicked before an order', 'popup-by-supsystic'));
    }
  }

  /** The popup this browser clicked in the last 7 days, 0 = none */
  public static function clicked(string $mark, int $at): int
  {
    if (!preg_match('/^(\d{1,12})\.(\d{10})$/', $mark, $m)) {
      return 0;
    }
    $age = $at - (int) $m[2];
    return $age >= -HOUR_IN_SECONDS && $age <= self::DAYS * DAY_IN_SECONDS ? (int) $m[1] : 0;
  }

  /** The mark of the buyer's own request; nothing for the site's administrators and editors */
  public static function mark(): string
  {
    if (!self::on() || !isset($_COOKIE[self::COOKIE]) || !is_string($_COOKIE[self::COOKIE]) || current_user_can('edit_others_posts')) {
      return '';
    }
    $mark = sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE]));
    return self::clicked($mark, time()) ? $mark : '';
  }

  /** Checkout: the order keeps the click (it is paid later, often by a request of the payment service) */
  public static function keepOnOrder($order): void
  {
    $mark = self::mark();
    $order = $mark !== '' && !is_object($order) && function_exists('wc_get_order') ? wc_get_order($order) : $order;
    if ($mark !== '' && is_object($order) && method_exists($order, 'update_meta_data')) {
      $order->update_meta_data(self::META, $mark);
      $order->save_meta_data();
    }
  }

  /** The popup whose click brought this order; a renewal of a subscription is not a new sale of the popup */
  public static function popupOfOrder($order): int
  {
    if (function_exists('wcs_order_contains_renewal') && wcs_order_contains_renewal($order)) {
      return 0;
    }
    $created = $order->get_date_created();
    return self::clicked((string) $order->get_meta(self::META), $created ? $created->getTimestamp() : time());
  }

  /** ppsgen_eca_conversions.popup_id: the popup clicked before the order */
  public static function columnReady(bool $add = true): bool
  {
    static $has = null;
    if ($has) {
      return true;
    }
    global $wpdb;
    $table = $wpdb->prefix . 'ppsgen_eca_conversions';
    $suppress = $wpdb->suppress_errors(true);
    $has = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", 'popup_id')); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if (!$has && $add) {
      $has = $wpdb->query("ALTER TABLE {$table} ADD COLUMN `popup_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0, ADD INDEX `popup_id` (`popup_id`)") !== false; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
    }
    $wpdb->suppress_errors($suppress);
    return $has;
  }

  // ---- promo codes ------------------------------------------------------------------------------------------------------

  /** [code => paid orders that used it, from..to], only for codes that are WooCommerce coupons */
  public static function codeOrders(array $codes, string $from, string $to): array
  {
    $out = [];
    if (!function_exists('wc_get_coupon_id_by_code') || !$codes) {
      return $out;
    }
    foreach ($codes as $code) {
      if (wc_get_coupon_id_by_code($code)) {
        $out[$code] = self::ordersWith([$code], $from, $to);
      }
    }
    return $out;
  }

  /** The same for the visitors' own codes a form makes (CES PRO) */
  public static function ownCodeOrders(array $formIds, string $from, string $to): int
  {
    global $wpdb;
    $formIds = array_filter(array_map('intval', $formIds));
    if (!$formIds || !class_exists('WooCommerce')) {
      return 0;
    }
    $codes = (array) $wpdb->get_col("SELECT p.post_title FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_ces_form' WHERE p.post_type = 'shop_coupon' AND m.meta_value IN ('" . implode("','", $formIds) . "') ORDER BY p.ID DESC LIMIT 2000"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- numbers
    return $codes ? self::ordersWith($codes, $from, $to) : 0;
  }

  private static function ordersWith(array $codes, string $from, string $to): int
  {
    global $wpdb;
    $hpos = class_exists('Automattic\\WooCommerce\\Utilities\\OrderUtil') && Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
    [$table, $id, $status, $date, $type] = $hpos ? ["{$wpdb->prefix}wc_orders", 'id', 'status', 'date_created_gmt', 'type'] : [$wpdb->posts, 'ID', 'post_status', 'post_date_gmt', 'post_type'];
    $paid = array_map(static function ($s) {
      return 'wc-' . $s;
    }, function_exists('wc_get_is_paid_statuses') ? wc_get_is_paid_statuses() : ['processing', 'completed']);
    $sql = "SELECT COUNT(DISTINCT o.{$id}) FROM {$wpdb->prefix}woocommerce_order_items i INNER JOIN {$table} o ON o.{$id} = i.order_id
      WHERE i.order_item_type = 'coupon' AND o.{$type} = 'shop_order' AND o.{$status} IN (" . implode(',', array_fill(0, count($paid), '%s')) . ') AND i.order_item_name IN (' . implode(',', array_fill(0, count($codes), '%s')) . ')';
    $args = array_merge($paid, array_map('strval', $codes));
    if ($from !== '') {
      $sql .= " AND o.{$date} >= %s";
      $args[] = get_gmt_from_date($from . ' 00:00:00');
    }
    $sql .= " AND o.{$date} <= %s";
    $args[] = get_gmt_from_date($to . ' 23:59:59');
    $suppress = $wpdb->suppress_errors(true);
    $n = (int) $wpdb->get_var($wpdb->prepare($sql, ...$args)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- names from above, values prepared
    $wpdb->suppress_errors($suppress);
    return $n;
  }
}
