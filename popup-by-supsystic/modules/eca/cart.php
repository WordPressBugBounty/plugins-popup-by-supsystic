<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0 (PRO) — abandoned cart (works with WooCommerce). Runs only while an active automation starts on
 * "a cart is abandoned" (Options › Starts When):
 *  - the checkout email (typed or the logged-in customer's) is kept with the cart: items, total, a restore link;
 *  - hourly: a cart with no order for N hours → the contact (made when there is none, tag "abandoned-cart") enters
 *    the automation, with an optional unique coupon;
 *  - an order from that email ends it: the cart is closed, the run exits ("placed an order"), the tag goes;
 *  - emails: {{cart.items}} (a table of the products), {{cart.total}}, {{cart.restore_url}}, {{cart.coupon}}.
 */
class CesCartPpsgen
{
  const EVENT = 'woox_abandoned_cart';
  const HOURLY = 'ppsgen_cart_hourly';
  const TAG = 'abandoned-cart';
  const DB = 1;

  public static function table(): string
  {
    global $wpdb;
    return $wpdb->prefix . 'ppsgen_carts';
  }

  /** Active "abandoned cart" automations: [id => settings] */
  public static function chains(): array
  {
    $out = [];
    foreach (CesCommercePpsgen::chains() as $id => $s) {
      if (($s['entry_event'] ?? '') === self::EVENT) {
        $out[$id] = $s;
      }
    }
    return $out;
  }

  public static function register(): void
  {
    // a restore link keeps working after the automation is switched off
    add_action('wp_loaded', [__CLASS__, 'restore'], 20);
    add_filter('ppsgen_eca_email_html', [__CLASS__, 'fillEmail'], 10, 2);
    add_action(self::HOURLY, [__CLASS__, 'hourly']);
    // capture only with CES PRO active and an "abandoned cart" automation on
    if (!defined('PPSGEN_PRO_VERSION') || !self::chains()) {
      return;
    }
    self::ensureTable();
    add_action('woocommerce_cart_updated', [__CLASS__, 'saveCart']);
    add_action('wp_footer', [__CLASS__, 'captureScript']);
    add_action('wp_ajax_ppsgen_cart_email', [__CLASS__, 'ajaxEmail']);
    add_action('wp_ajax_nopriv_ppsgen_cart_email', [__CLASS__, 'ajaxEmail']);
    if (!wp_next_scheduled(self::HOURLY)) {
      wp_schedule_event(time() + 300, 'hourly', self::HOURLY);
    }
  }

  public static function ensureTable(): void
  {
    if ((int) get_option('ppsgen_carts_db') >= self::DB) {
      return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $t = self::table();
    dbDelta("CREATE TABLE {$t} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(190) NOT NULL DEFAULT '',
  contact_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  token VARCHAR(40) NOT NULL DEFAULT '',
  items LONGTEXT NULL,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  currency VARCHAR(10) NOT NULL DEFAULT '',
  status VARCHAR(20) NOT NULL DEFAULT 'open',
  chains VARCHAR(190) NOT NULL DEFAULT '',
  coupon VARCHAR(60) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY email (email),
  KEY token (token),
  KEY status_updated (status, updated_at)
) " . $wpdb->get_charset_collate() . ';');
    update_option('ppsgen_carts_db', self::DB, false);
  }

  /** The email of this cart: the logged-in customer's, else the one typed at checkout (kept in the Woo session) */
  protected static function email(): string
  {
    if (!function_exists('WC') || !WC()->session) {
      return '';
    }
    $email = (string) WC()->session->get('ppsgen_cart_email');
    if ($email === '' && is_user_logged_in()) {
      $email = (string) wp_get_current_user()->user_email;
    }
    return is_email($email) ? $email : '';
  }

  public static function saveCart(): void
  {
    if (!function_exists('WC') || !WC()->cart || !WC()->session) {
      return;
    }
    $email = self::email();
    if ($email === '') {
      return;
    }
    global $wpdb;
    $t = self::table();
    $now = current_time('mysql');
    // one open cart per checkout session: a new email typed in it replaces the old one (never a cart per typed address)
    $row = null;
    $sessionRow = (int) WC()->session->get('ppsgen_cart_row');
    if ($sessionRow > 0) {
      $row = $wpdb->get_row($wpdb->prepare("SELECT id, items, email FROM {$t} WHERE id = %d AND status IN ('open', 'recovered')", $sessionRow), ARRAY_A);
    }
    if (!$row) {
      $row = $wpdb->get_row($wpdb->prepare("SELECT id, items, email FROM {$t} WHERE email = %s AND status IN ('open', 'recovered') ORDER BY id DESC LIMIT 1", $email), ARRAY_A);
    }
    $items = [];
    foreach (WC()->cart->get_cart() as $item) {
      $product = $item['data'] ?? null;
      if (!is_object($product)) {
        continue;
      }
      $imageId = (int) $product->get_image_id();
      $items[] = [
        'product_id' => (int) ($item['product_id'] ?? 0),
        'variation_id' => (int) ($item['variation_id'] ?? 0),
        'variation' => (array) ($item['variation'] ?? []),
        'qty' => (int) ($item['quantity'] ?? 1),
        'name' => wp_strip_all_tags($product->get_name()),
        'price' => (float) ($item['line_total'] ?? 0) + (float) ($item['line_tax'] ?? 0),
        'image' => $imageId ? (string) wp_get_attachment_image_url($imageId, 'woocommerce_thumbnail') : '',
        'url' => (string) get_permalink((int) ($item['product_id'] ?? 0)),
      ];
    }
    if (!$items) {
      // an emptied cart is not abandoned
      if ($row) {
        $wpdb->update($t, ['status' => 'cleared', 'updated_at' => $now], ['id' => (int) $row['id']]);
      }
      return;
    }
    $data = [
      'items' => wp_json_encode($items),
      'total' => (float) WC()->cart->get_total('edit'),
      'currency' => get_woocommerce_currency(),
    ];
    if ($row) {
      $change = (string) $row['items'] !== $data['items'] ? $data : [];
      if ((string) ($row['email'] ?? '') !== $email) {
        $change['email'] = $email;
        $change['contact_id'] = 0;
      }
      if ($change) {
        $wpdb->update($t, $change + ['updated_at' => $now], ['id' => (int) $row['id']]);
      }
      WC()->session->set('ppsgen_cart_row', (int) $row['id']);
      return;
    }
    $wpdb->insert($t, $data + ['email' => $email, 'token' => wp_generate_password(32, false, false), 'status' => 'open', 'created_at' => $now, 'updated_at' => $now]);
    WC()->session->set('ppsgen_cart_row', (int) $wpdb->insert_id);
  }

  /** Checkout: the email the visitor typed (classic and block checkout) */
  public static function captureScript(): void
  {
    if (!function_exists('is_checkout') || !is_checkout() || is_user_logged_in() || (function_exists('is_order_received_page') && is_order_received_page())) {
      return;
    }
    $url = admin_url('admin-ajax.php');
    ?>
<script id="ppsgen-cart-email">(function(){var last='';function send(v){v=String(v||'').trim();if(v===last||!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v))return;last=v;var b=new FormData();b.append('action','ppsgen_cart_email');b.append('email',v);try{navigator.sendBeacon?navigator.sendBeacon(<?php echo wp_json_encode($url); ?>,b):fetch(<?php echo wp_json_encode($url); ?>,{method:'POST',body:b,credentials:'same-origin'});}catch(e){}}document.addEventListener('change',function(e){var t=e.target;if(t&&t.matches&&t.matches('#billing_email, #email, input[type=email][autocomplete=email]'))send(t.value);},true);document.addEventListener('blur',function(e){var t=e.target;if(t&&t.matches&&t.matches('#billing_email, #email, input[type=email][autocomplete=email]'))send(t.value);},true);})();</script>
    <?php
  }

  /** A checkout email typed by a visitor: at most 20 an hour from one IP address */
  public static function emailRateOk(): bool
  {
    $ip = function_exists('ppsgen_client_ip') ? ppsgen_client_ip() : (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $key = 'ppsgen_cart_email_' . md5($ip);
    $n = (int) get_transient($key);
    if ($n >= 20) {
      return false;
    }
    set_transient($key, $n + 1, HOUR_IN_SECONDS);
    return true;
  }

  public static function ajaxEmail(): void
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- a guest's checkout email, like the checkout form itself
    $email = sanitize_email(wp_unslash((string) ($_POST['email'] ?? '')));
    if (!is_email($email) || !function_exists('WC') || !WC()->session) {
      wp_send_json_error();
    }
    // only a cart with something in it takes an email, and not without end from one address
    if (!WC()->cart || WC()->cart->is_empty() || !self::emailRateOk()) {
      wp_send_json_error();
    }
    if (!WC()->session->has_session()) {
      WC()->session->set_customer_session_cookie(true);
    }
    WC()->session->set('ppsgen_cart_email', $email);
    if (WC()->cart && !WC()->cart->is_empty()) {
      self::saveCart();
    }
    wp_send_json_success();
  }

  /** Hourly: carts with no order for the automation's hours → into the automation */
  public static function hourly(): void
  {
    $chains = self::chains();
    if (!$chains || !CesCommercePpsgen::frame() || !CesCommercePpsgen::proActive()) {
      return;
    }
    self::ensureTable();
    global $wpdb;
    $t = self::table();
    $minHours = 720;
    foreach ($chains as $s) {
      $minHours = min($minHours, max(1, (int) ($s['entry_event_hours'] ?? 1)));
    }
    // updated_at is site time (current_time): compare in site time
    $before = wp_date('Y-m-d H:i:s', time() - $minHours * HOUR_IN_SECONDS);
    $since = wp_date('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS);
    $carts = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} WHERE status = 'open' AND updated_at <= %s AND updated_at >= %s ORDER BY id LIMIT 200", $before, $since), ARRAY_A);
    foreach ((array) $carts as $cart) {
      $done = array_filter(array_map('intval', explode(',', (string) $cart['chains'])));
      $age = time() - strtotime(get_gmt_from_date((string) $cart['updated_at']));
      foreach ($chains as $chainId => $s) {
        if (in_array((int) $chainId, $done, true) || $age < max(1, (int) ($s['entry_event_hours'] ?? 1)) * HOUR_IN_SECONDS) {
          continue;
        }
        $contactId = self::contactFor($cart);
        if (!$contactId) {
          continue;
        }
        $percent = (int) ($s['entry_event_coupon'] ?? 0);
        if ($percent > 0 && (string) $cart['coupon'] === '' && function_exists('ppsgen_wc_make_coupon')) {
          $cart['coupon'] = ppsgen_wc_make_coupon(['email' => (string) $cart['email'], 'type' => 'percent', 'amount' => $percent, 'days' => 7, 'prefix' => 'CART']);
        }
        CesCommercePpsgen::enter($contactId, (int) $chainId, 'Abandoned cart');
        $done[] = (int) $chainId;
      }
      $wpdb->update($t, ['chains' => implode(',', $done), 'contact_id' => (int) ($contactId ?? 0), 'coupon' => (string) $cart['coupon']], ['id' => (int) $cart['id']]);
    }
  }

  /** The cart's contact (made when there is none) with the "abandoned-cart" tag */
  protected static function contactFor(array $cart): int
  {
    $frame = FramePpsgen::getInstance();
    $contact = $frame ? ($frame->getModule('contactExt') ?: $frame->getModule('contact')) : null;
    if (!$contact) {
      return 0;
    }
    $model = $contact->getModel();
    $id = (int) $model->getContactIdByEmail((string) $cart['email']);
    if (!$id) {
      $id = (int) $model->createContactBySubmit(['fields' => ['email' => (string) $cart['email']], 'tag_ids' => [], 'verified' => 0, 'initiator' => 'woo_cart']);
    }
    if ($id) {
      global $wpdb;
      $tagId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_tags WHERE slug = %s", self::TAG));
      if (!$tagId) {
        $now = current_time('mysql');
        $wpdb->insert("{$wpdb->prefix}ppsgen_contact_tags", ['slug' => self::TAG, 'order_index' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $tagId = (int) $wpdb->insert_id;
      }
      if ($tagId && method_exists($model, 'addContactTags')) {
        $model->addContactTags([$tagId], $id, 'woo_cart');
      }
    }
    return $id;
  }

  /** An order from this email: the cart is closed and the "abandoned cart" runs end (the built-in exit) */
  public static function orderPlaced($order): void
  {
    $email = sanitize_email((string) $order->get_billing_email());
    if (!is_email($email)) {
      return;
    }
    global $wpdb;
    if ((int) get_option('ppsgen_carts_db') >= self::DB) {
      $wpdb->query($wpdb->prepare('UPDATE ' . self::table() . " SET status = 'ordered', updated_at = %s WHERE email = %s AND status IN ('open', 'recovered')", current_time('mysql'), $email));
    }
    $chains = array_keys(self::chains());
    $frame = FramePpsgen::getInstance();
    $model = $frame ? $frame->getModule('contact')->getModel() : null;
    $contactId = $model ? (int) $model->getContactIdByEmail($email) : 0;
    if (!$contactId) {
      return;
    }
    $p = $wpdb->prefix;
    if ($chains) {
      $now = current_time('mysql');
      $in = implode(',', array_map('intval', $chains));
      foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id, chain_id FROM {$p}ppsgen_eca_flow WHERE contact_id = %d AND status = 'active' AND chain_id IN ({$in})", $contactId), ARRAY_A) as $flow) {
        $wpdb->update("{$p}ppsgen_eca_flow", ['status' => 'exited', 'active' => 0, 'updated_at' => $now], ['id' => (int) $flow['id']]);
        $wpdb->insert("{$p}ppsgen_eca_flow_logs", ['flow_id' => (int) $flow['id'], 'contact_id' => $contactId, 'chain_id' => (int) $flow['chain_id'], 'step_id' => 0, 'status' => 'exit', 'message' => 'Placed an order', 'run_at' => $now]);
      }
    }
    $tagId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ppsgen_contact_tags WHERE slug = %s", self::TAG));
    if ($tagId) {
      $wpdb->delete("{$p}ppsgen_contact_to_tags", ['contact_id' => $contactId, 'tag_id' => $tagId]);
    }
  }

  /** The restore link: the cart's products back in the cart, then the checkout */
  public static function restore(): void
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a link from an email; the token is the key
    $token = isset($_GET['ces_cart']) ? sanitize_key(wp_unslash((string) $_GET['ces_cart'])) : '';
    if ($token === '' || strlen($token) < 20 || !function_exists('WC') || !WC()->cart || (int) get_option('ppsgen_carts_db') < self::DB) {
      return;
    }
    global $wpdb;
    $cart = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE token = %s', $token), ARRAY_A);
    if (!$cart) {
      wp_safe_redirect(wc_get_cart_url());
      exit();
    }
    if (in_array($cart['status'], ['open', 'recovered'], true)) {
      WC()->cart->empty_cart();
      foreach ((array) json_decode((string) $cart['items'], true) as $item) {
        WC()->cart->add_to_cart((int) $item['product_id'], max(1, (int) $item['qty']), (int) $item['variation_id'], (array) ($item['variation'] ?? []));
      }
      if ((string) $cart['coupon'] !== '' && !WC()->cart->has_discount($cart['coupon'])) {
        WC()->cart->apply_coupon((string) $cart['coupon']);
      }
      if (WC()->session) {
        WC()->session->set('ppsgen_cart_email', (string) $cart['email']);
      }
      $wpdb->update(self::table(), ['status' => 'recovered'], ['id' => (int) $cart['id']]);
    }
    wp_safe_redirect(wc_get_checkout_url());
    exit();
  }

  /** {{cart.items}} {{cart.total}} {{cart.restore_url}} {{cart.coupon}} in an email: the contact's last cart */
  public static function fillEmail($html, $contactId)
  {
    if (!is_string($html) || strpos($html, '{{') === false || !preg_match('/\{\{\s*cart\./', $html)) {
      return $html;
    }
    global $wpdb;
    $cart = null;
    if ((int) get_option('ppsgen_carts_db') >= self::DB && (int) $contactId > 0) {
      $p = $wpdb->prefix;
      $email = (string) $wpdb->get_var($wpdb->prepare("SELECT v.value FROM {$p}ppsgen_contact_field_values v JOIN {$p}ppsgen_contact_fields f ON f.id = v.field_id WHERE v.contact_id = %d AND f.slug = 'email' LIMIT 1", (int) $contactId));
      $cart = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE (contact_id = %d OR email = %s) ORDER BY updated_at DESC, id DESC LIMIT 1', (int) $contactId, $email), ARRAY_A);
    }
    $items = $cart ? (array) json_decode((string) $cart['items'], true) : [];
    $money = function ($v) use ($cart) {
      return function_exists('wc_price') ? wp_strip_all_tags(html_entity_decode(wc_price((float) $v, ['currency' => $cart['currency'] ?? '']), ENT_QUOTES)) : number_format((float) $v, 2);
    };
    $rows = '';
    foreach ($items as $it) {
      $img = !empty($it['image']) ? '<img src="' . esc_url($it['image']) . '" width="64" height="64" alt="" style="display:block;width:64px;height:64px;object-fit:cover;border-radius:8px;border:0">' : '';
      $rows .= '<tr><td style="padding:8px 12px 8px 0;width:64px;vertical-align:middle">' . $img . '</td><td style="padding:8px 0;vertical-align:middle;font-size:15px;line-height:1.4"><a href="' . esc_url((string) ($it['url'] ?? '')) . '" style="color:inherit;text-decoration:none;font-weight:600">' . esc_html((string) $it['name']) . '</a><br><span style="opacity:.7;font-size:13px">× ' . (int) $it['qty'] . '</span></td><td style="padding:8px 0 8px 12px;text-align:right;vertical-align:middle;font-size:15px;white-space:nowrap">' . esc_html($money($it['price'] ?? 0)) . '</td></tr>';
    }
    $table = $rows !== '' ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;width:100%">' . $rows . '</table>' : '';
    $restore = $cart ? add_query_arg('ces_cart', (string) $cart['token'], home_url('/')) : (function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/'));
    $values = [
      'items' => $table,
      'total' => $cart ? esc_html($money($cart['total'])) : '',
      'restore_url' => esc_url($restore),
      'coupon' => $cart ? esc_html((string) $cart['coupon']) : '',
    ];
    // a merge tag wrapped in <p> by the editor: the table must not sit inside a paragraph
    $html = preg_replace('#<p[^>]*>\s*\{\{\s*cart\.items\s*\}\}\s*</p>#', $values['items'], $html);
    return preg_replace_callback('/\{\{\s*cart\.([a-z_]+)(?:\|([^}]*))?\s*\}\}/', function ($m) use ($values) {
      $v = $values[$m[1]] ?? '';
      return $v !== '' ? $v : esc_html(trim((string) ($m[2] ?? '')));
    }, $html);
  }
}
