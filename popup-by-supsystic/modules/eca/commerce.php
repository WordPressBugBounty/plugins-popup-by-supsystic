<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0 — purchase triggers for automations (works with WooCommerce). An automation's "Starts when" (Options ›
 * Conditions & Segmentation) can be a WooCommerce event instead of the tag / list rules:
 *   Free: an order is placed, an order is completed;
 *   PRO:  a first order, a product / a category is bought, an order total reaches N, an order is refunded,
 *         no order for N days (win-back, checked daily), an abandoned cart (cart.php).
 * The contact is the order's billing email (made from the order when there is none). The tag / list rules of the
 * automation still apply as filters. A contact whose earlier run of the automation has finished starts it again with
 * the next order. Nothing happens until an automation uses such a start (everything is off by default).
 */
class CesCommercePpsgen
{
  const DAILY = 'ppsgen_commerce_daily';
  const FREE = ['woo_order_placed', 'woo_order_completed'];

  /** Short names of the WooCommerce starts (the select's group, the flow chart); PRO ones say so on Free */
  public static function labels(bool $pro): array
  {
    $p = $pro ? '' : ' (PRO)';
    return [
      'woo_order_placed' => __('Order placed', 'popup-by-supsystic'),
      'woo_order_completed' => __('Order completed', 'popup-by-supsystic'),
      'woox_abandoned_cart' => __('Cart abandoned', 'popup-by-supsystic') . $p,
      'woox_first_order' => __('First order', 'popup-by-supsystic') . $p,
      'woox_bought_product' => __('Product bought', 'popup-by-supsystic') . $p,
      'woox_bought_category' => __('Category bought', 'popup-by-supsystic') . $p,
      'woox_order_total' => __('Order total ≥', 'popup-by-supsystic') . $p,
      'woox_refunded' => __('Refunded', 'popup-by-supsystic') . $p,
      'woox_no_order_days' => __('No order for N days', 'popup-by-supsystic') . $p,
      'woox_back_in_stock' => __('Back in stock', 'popup-by-supsystic') . $p,
      'woox_price_drop' => __('Price dropped', 'popup-by-supsystic') . $p,
    ];
  }

  /** The starts an automation can have, for the Options select: the rules, then a WooCommerce group */
  public static function events(bool $pro): array
  {
    return [
      '' => __('Contacts who match the rules below', 'popup-by-supsystic'),
      __('WooCommerce', 'popup-by-supsystic') => self::labels($pro),
    ];
  }

  /** Campaigns › Conversions › "Record WooCommerce orders" (CES 2.3.0, Free, off by default) */
  const CONV_OPTION = 'ppsgen_conversions_woo';

  public static function recordsOrders(): bool
  {
    return get_option(self::CONV_OPTION) === '1';
  }

  public static function register(): void
  {
    add_action('woocommerce_order_status_changed', [__CLASS__, 'statusChanged'], 30, 4);
    add_action('admin_init', [__CLASS__, 'toggleConversions']);
    add_action(self::DAILY, [__CLASS__, 'daily']);
    add_action('init', [__CLASS__, 'scheduleDaily'], 30);
  }

  public static function wooActive(): bool
  {
    return class_exists('WooCommerce') && function_exists('wc_get_order');
  }

  /** Active automations whose start is a WooCommerce event: [id => settings] */
  public static function chains(): array
  {
    static $cache = null;
    if ($cache !== null) {
      return $cache;
    }
    global $wpdb;
    $cache = [];
    $rows = $wpdb->get_results("SELECT id, name, settings FROM {$wpdb->prefix}ppsgen_eca_chains WHERE active = 1 AND settings LIKE '%entry_event%'", ARRAY_A);
    foreach ((array) $rows as $row) {
      $s = json_decode((string) $row['settings'], true);
      if (is_array($s) && !empty($s['entry_event']) && strpos((string) $s['entry_event'], 'woo') === 0) {
        $s['_name'] = (string) $row['name'];
        $cache[(int) $row['id']] = $s;
      }
    }
    return $cache;
  }

  public static function scheduleDaily(): void
  {
    if (!self::wooActive() || wp_next_scheduled(self::DAILY)) {
      return;
    }
    foreach (self::chains() as $s) {
      if (($s['entry_event'] ?? '') === 'woox_no_order_days') {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::DAILY);
        return;
      }
    }
  }

  /** An order changed status: placed (processing / on-hold / completed the first time), completed, refunded */
  /** The frame (modules, models) for requests where CES did not start it: payment callbacks, Woo cron, Store API */
  public static function frame(): bool
  {
    if (!FramePpsgen::getInstance()) {
      FramePpsgen::_init(true);
    }
    return (bool) FramePpsgen::getInstance();
  }

  /** PRO starts need CES PRO (it keeps running when the licence ran out) */
  public static function proActive(): bool
  {
    $frame = FramePpsgen::getInstance();
    return $frame && $frame->getModule('ecaExt');
  }

  /** The switch on the Conversions page (a link with a nonce) */
  public static function toggleConversions(): void
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below
    if (!isset($_GET['ces_conv_woo']) || !current_user_can('manage_options')) {
      return;
    }
    check_admin_referer('ppsgen_conv_woo');
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked above
    update_option(self::CONV_OPTION, sanitize_key(wp_unslash((string) $_GET['ces_conv_woo'])) === '1' ? '1' : '0', false);
    wp_safe_redirect(admin_url('admin.php?page=ppsgen&tab=eca_conversions'));
    exit();
  }

  /** A paid / completed / refunded order on the Conversions report, credited to the email that brought it */
  public static function recordConversion($order, string $status): void
  {
    $frame = FramePpsgen::getInstance();
    $eca = $frame ? $frame->getModule('eca') : null;
    if (!$eca || !method_exists($eca->getModel(), 'setEcaConversion')) {
      return;
    }
    $names = [];
    foreach ($order->get_items() as $item) {
      $names[] = $item->get_name();
    }
    $eca->getModel()->setEcaConversion([
      'email' => (string) $order->get_billing_email(),
      'conversion_key' => 'purchase',
      'external_id' => (string) $order->get_id(),
      'status' => $status,
      'value' => (float) $order->get_total() - (float) $order->get_total_refunded(),
      'currency' => (string) $order->get_currency(),
      'source' => 'woocommerce',
      'product_name' => mb_substr(implode(', ', $names), 0, 180),
      // CES 2.3.2 "Count sales": the popup clicked in the 7 days before the order
      'popup_id' => CesSalesPpsgen::popupOfOrder($order),
    ]);
  }

  public static function statusChanged($orderId, $from, $to, $order = null): void
  {
    $conversions = self::recordsOrders();
    if ((!self::chains() && !$conversions) || !self::frame()) {
      return;
    }
    $order = is_object($order) ? $order : wc_get_order($orderId);
    if (!is_object($order) || !method_exists($order, 'get_billing_email')) {
      return;
    }
    if ($conversions && in_array($to, ['processing', 'completed', 'refunded', 'cancelled', 'failed'], true)) {
      self::recordConversion($order, ['processing' => 'paid', 'completed' => 'completed', 'refunded' => 'refunded', 'cancelled' => 'cancelled', 'failed' => 'failed'][$to]);
    }
    if (!self::chains()) {
      return;
    }
    $events = [];
    if (in_array($to, ['processing', 'on-hold', 'completed'], true) && !$order->get_meta('_ppsgen_placed')) {
      $order->update_meta_data('_ppsgen_placed', 1);
      $order->save_meta_data();
      $events[] = 'placed';
    }
    if ($to === 'completed') {
      $events[] = 'completed';
    }
    if ($to === 'refunded') {
      $events[] = 'refunded';
    }
    if ($events) {
      self::fire($events, $order);
    }
  }

  /** Every automation whose start matches one of the events of this order */
  public static function fire(array $events, $order): void
  {
    $contactId = 0;
    $pro = self::proActive();
    foreach (self::chains() as $chainId => $s) {
      $e = (string) $s['entry_event'];
      if (strpos($e, 'woox_') === 0 && !$pro) {
        continue;
      }
      $hit = false;
      if (in_array('placed', $events, true)) {
        if ($e === 'woo_order_placed') {
          $hit = true;
        } elseif ($e === 'woox_first_order') {
          $hit = self::isFirstOrder($order);
        } elseif ($e === 'woox_bought_product') {
          $hit = (bool) array_intersect(self::ids($s['entry_event_products'] ?? []), self::orderProducts($order));
        } elseif ($e === 'woox_bought_category') {
          $hit = (bool) array_intersect(self::ids($s['entry_event_cats'] ?? []), self::orderCategories($order));
        } elseif ($e === 'woox_order_total') {
          $hit = (float) $order->get_total() >= (float) ($s['entry_event_total'] ?? 0) && (float) ($s['entry_event_total'] ?? 0) > 0;
        }
      }
      if (in_array('completed', $events, true) && $e === 'woo_order_completed') {
        $hit = true;
      }
      if (in_array('refunded', $events, true) && $e === 'woox_refunded') {
        $hit = true;
      }
      if (!$hit) {
        continue;
      }
      if (!$contactId) {
        $contactId = self::contactForOrder($order);
      }
      if ($contactId) {
        self::enter($contactId, (int) $chainId, sprintf('Order #%s', (string) $order->get_order_number()));
      }
    }
    // CES 2.3.0 abandoned cart: a placed order ends the "abandoned cart" automations of this contact
    if (in_array('placed', $events, true) && class_exists('CesCartPpsgen')) {
      CesCartPpsgen::orderPlaced($order);
    }
  }

  /** The contact of an order: by its billing email, or made from the order (email, name, phone) */
  public static function contactForOrder($order): int
  {
    $email = sanitize_email((string) $order->get_billing_email());
    if (!is_email($email)) {
      return 0;
    }
    $frame = FramePpsgen::getInstance();
    $contact = $frame ? ($frame->getModule('contactExt') ?: $frame->getModule('contact')) : null;
    if (!$contact) {
      return 0;
    }
    $model = $contact->getModel();
    $id = (int) $model->getContactIdByEmail($email);
    if ($id > 0) {
      return $id;
    }
    $fields = array_filter([
      'email' => $email,
      'first_name' => (string) $order->get_billing_first_name(),
      'last_name' => (string) $order->get_billing_last_name(),
      'phone' => (string) $order->get_billing_phone(),
    ], 'strlen');
    return (int) $model->createContactBySubmit(['fields' => $fields, 'tag_ids' => [], 'verified' => 0, 'user_id' => (int) $order->get_customer_id(), 'initiator' => 'woo_order']);
  }

  /**
   * Into the automation: a new run when the contact passes its tag / list rules, or the same run started again when
   * the last one has finished or exited (never for an unsubscribed one, never while it runs)
   */
  public static function enter(int $contactId, int $chainId, string $why): void
  {
    global $wpdb;
    $frame = FramePpsgen::getInstance();
    $eca = $frame ? ($frame->getModule('ecaExt') ?: $frame->getModule('eca')) : null;
    if (!$eca) {
      return;
    }
    $flow = $wpdb->get_row($wpdb->prepare("SELECT id, status FROM {$wpdb->prefix}ppsgen_eca_flow WHERE contact_id = %d AND chain_id = %d", $contactId, $chainId), ARRAY_A);
    if (!$flow) {
      $model = $eca->getModel();
      $model->eventEntry = true;
      $model->checkContactFlowCondition($contactId, 'entry', $chainId);
      $model->eventEntry = false;
      return;
    }
    if (!in_array((string) $flow['status'], ['finished', 'exited'], true)) {
      return;
    }
    $now = current_time('mysql');
    $wpdb->update("{$wpdb->prefix}ppsgen_eca_flow", ['status' => 'active', 'active' => 1, 'current_step_id' => 0, 'next_run_at' => 0, 'cron_status' => 'waiting', 'updated_at' => $now], ['id' => (int) $flow['id']]);
    $wpdb->insert("{$wpdb->prefix}ppsgen_eca_flow_logs", ['flow_id' => (int) $flow['id'], 'contact_id' => $contactId, 'chain_id' => $chainId, 'step_id' => 0, 'status' => 'entry', 'message' => 'Again: ' . $why, 'run_at' => $now]);
  }

  /** Daily: "no order for N days" — the customers whose last order was N days ago */
  public static function daily(): void
  {
    if (!self::wooActive() || !self::frame() || !self::proActive()) {
      return;
    }
    foreach (self::chains() as $chainId => $s) {
      if (($s['entry_event'] ?? '') !== 'woox_no_order_days') {
        continue;
      }
      $days = max(1, (int) ($s['entry_event_days'] ?? 90));
      $from = gmdate('Y-m-d H:i:s', time() - ($days + 1) * DAY_IN_SECONDS);
      $to = gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
      $orders = wc_get_orders(['status' => ['wc-completed', 'wc-processing'], 'date_created' => strtotime($from) . '...' . strtotime($to), 'limit' => 500, 'return' => 'objects']);
      foreach ((array) $orders as $order) {
        $email = sanitize_email((string) $order->get_billing_email());
        if (!is_email($email)) {
          continue;
        }
        $later = wc_get_orders(['billing_email' => $email, 'status' => ['wc-completed', 'wc-processing', 'wc-on-hold'], 'date_created' => '>' . strtotime($to), 'limit' => 1, 'return' => 'ids']);
        if ($later) {
          continue;
        }
        $contactId = self::contactForOrder($order);
        if ($contactId) {
          self::enter($contactId, (int) $chainId, sprintf('No order for %d days', $days));
        }
      }
    }
  }

  protected static function ids($v): array
  {
    return array_values(array_filter(array_map('intval', is_array($v) ? $v : explode(',', (string) $v))));
  }

  protected static function orderProducts($order): array
  {
    $ids = [];
    foreach ($order->get_items() as $item) {
      if (method_exists($item, 'get_product_id')) {
        $ids[] = (int) $item->get_product_id();
        if ((int) $item->get_variation_id() > 0) {
          $ids[] = (int) $item->get_variation_id();
        }
      }
    }
    return $ids;
  }

  protected static function orderCategories($order): array
  {
    $cats = [];
    foreach (self::orderProducts($order) as $pid) {
      foreach ((array) wp_get_post_terms($pid, 'product_cat', ['fields' => 'ids']) as $cid) {
        $cats[] = (int) $cid;
      }
    }
    return array_values(array_unique($cats));
  }

  protected static function isFirstOrder($order): bool
  {
    $email = sanitize_email((string) $order->get_billing_email());
    if (!is_email($email)) {
      return false;
    }
    $others = wc_get_orders(['billing_email' => $email, 'status' => ['wc-completed', 'wc-processing', 'wc-on-hold'], 'exclude' => [$order->get_id()], 'limit' => 1, 'return' => 'ids']);
    return empty($others);
  }
}
