<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0 (PRO) — back in stock / price drop (works with WooCommerce).
 *  - Form › Submit Options › "Remember the product of the page": a send on a product page keeps that product on the
 *    contact (back in stock, or price drop with the price of that moment). The "Back in Stock Alert" and "Price Drop"
 *    templates come with it on.
 *  - Automation › Starts When: "a watched product is back in stock" / "the price of a watched product drops": the
 *    contact enters when it happens (each watch once; a new send watches again).
 *  - Emails: {{product.name}} {{product.url}} {{product.price}} — the product that started the run.
 */
class CesWatchPpsgen
{
  const DB = 1;

  public static function table(): string
  {
    global $wpdb;
    return $wpdb->prefix . 'ppsgen_product_watch';
  }

  public static function register(): void
  {
    add_action('woocommerce_product_set_stock_status', [__CLASS__, 'stockChanged'], 20, 3);
    add_action('woocommerce_variation_set_stock_status', [__CLASS__, 'stockChanged'], 20, 3);
    add_action('woocommerce_product_object_updated_props', [__CLASS__, 'propsChanged'], 20, 2);
    add_filter('ppsgen_eca_email_html', [__CLASS__, 'fillEmail'], 12, 2);
  }

  public static function ensureTable(): void
  {
    if ((int) get_option('ppsgen_watch_db') >= self::DB) {
      return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $t = self::table();
    dbDelta("CREATE TABLE {$t} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contact_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT 'stock',
  price DECIMAL(14,4) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  notified_at DATETIME NULL,
  PRIMARY KEY  (id),
  KEY product_kind (product_id, kind),
  KEY contact (contact_id)
) " . $wpdb->get_charset_collate() . ';');
    update_option('ppsgen_watch_db', self::DB, false);
  }

  /** A form sent on a product page (the form keeps it: settings watch_product = stock | price) */
  public static function watch(int $contactId, int $productId, string $kind): void
  {
    if ($contactId <= 0 || $productId <= 0 || !in_array($kind, ['stock', 'price'], true) || !defined('PPSGEN_PRO_VERSION') || !function_exists('wc_get_product')) {
      return;
    }
    $product = wc_get_product($productId);
    if (!$product || $product->get_status() !== 'publish') {
      return;
    }
    self::ensureTable();
    global $wpdb;
    $t = self::table();
    $price = (float) $product->get_price();
    $open = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t} WHERE contact_id = %d AND product_id = %d AND kind = %s AND notified_at IS NULL", $contactId, $productId, $kind));
    if ($open) {
      $wpdb->update($t, ['price' => $price], ['id' => $open]);
      return;
    }
    $wpdb->insert($t, ['contact_id' => $contactId, 'product_id' => $productId, 'kind' => $kind, 'price' => $price, 'created_at' => current_time('mysql')]);
  }

  /** In stock again: the watchers of this product (or of its parent) enter the "back in stock" automations */
  public static function stockChanged($productId, $status, $product = null): void
  {
    if ($status !== 'instock' || (int) get_option('ppsgen_watch_db') < self::DB) {
      return;
    }
    $ids = [(int) $productId];
    $parent = (int) wp_get_post_parent_id((int) $productId);
    if ($parent) {
      $ids[] = $parent;
    }
    self::fire('stock', $ids, 'woox_back_in_stock', 'Back in stock');
  }

  /** A new price: watchers who saw a higher one enter the "price drop" automations */
  public static function propsChanged($product, $props): void
  {
    if (!is_object($product) || !array_intersect((array) $props, ['price', 'sale_price', 'regular_price', 'date_on_sale_from', 'date_on_sale_to']) || (int) get_option('ppsgen_watch_db') < self::DB) {
      return;
    }
    $now = (float) $product->get_price();
    if ($now <= 0) {
      return;
    }
    self::fire('price', [(int) $product->get_id()], 'woox_price_drop', 'Price dropped', $now);
  }

  protected static function fire(string $kind, array $productIds, string $event, string $why, float $price = 0): void
  {
    $chains = [];
    foreach (CesCommercePpsgen::chains() as $id => $s) {
      if (($s['entry_event'] ?? '') === $event) {
        $chains[$id] = $s;
      }
    }
    global $wpdb;
    $t = self::table();
    $in = implode(',', array_map('intval', $productIds));
    $sql = "SELECT * FROM {$t} WHERE kind = %s AND notified_at IS NULL AND product_id IN ({$in})";
    $rows = $kind === 'price' ? $wpdb->get_results($wpdb->prepare($sql . ' AND price > %f', $kind, $price + 0.0001), ARRAY_A) : $wpdb->get_results($wpdb->prepare($sql, $kind), ARRAY_A);
    if (!$rows || !$chains || !CesCommercePpsgen::frame() || !CesCommercePpsgen::proActive()) {
      return;
    }
    $now = current_time('mysql');
    foreach ($rows as $row) {
      foreach (array_keys($chains) as $chainId) {
        CesCommercePpsgen::enter((int) $row['contact_id'], (int) $chainId, $why . ': #' . (int) $row['product_id']);
      }
      $wpdb->update($t, ['notified_at' => $now], ['id' => (int) $row['id']]);
    }
  }

  /** {{product.name}} {{product.url}} {{product.price}}: the product of the contact's last alert */
  public static function fillEmail($html, $contactId)
  {
    if (!is_string($html) || strpos($html, 'product.') === false || !preg_match('/\{\{\s*product\./', $html) || (int) get_option('ppsgen_watch_db') < self::DB) {
      return $html;
    }
    global $wpdb;
    $t = self::table();
    $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT product_id FROM {$t} WHERE contact_id = %d ORDER BY (notified_at IS NULL), notified_at DESC, id DESC LIMIT 1", (int) $contactId));
    $p = $pid && function_exists('wc_get_product') ? wc_get_product($pid) : null;
    $values = $p ? [
      'name' => esc_html(wp_strip_all_tags($p->get_name())),
      'url' => esc_url((string) $p->get_permalink()),
      'price' => esc_html(trim(wp_strip_all_tags(html_entity_decode(wc_price(wc_get_price_to_display($p)), ENT_QUOTES, 'UTF-8')))),
    ] : [];
    return preg_replace_callback('/\{\{\s*product\.([a-z_]+)(?:\|([^}]*))?\s*\}\}/', function ($m) use ($values) {
      return ($values[$m[1]] ?? '') !== '' ? $values[$m[1]] : esc_html(trim((string) ($m[2] ?? '')));
    }, $html);
  }
}
