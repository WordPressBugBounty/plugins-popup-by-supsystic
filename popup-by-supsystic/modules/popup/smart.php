<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0 smart tags in popups and forms (Free). The page's text may hold, each with an optional fallback after "|":
 *   {{contact.first_name|there}} {{contact.last_name}}   the recognised contact (logged-in user, the visitor cookie
 *                                                          or an email link; never the IP guess)
 *   {{utm.source}} {{utm.medium}} {{utm.campaign}} {{utm.term}} {{utm.content}}   from the address (kept this visit)
 *   {{visitor.country}}                                     the country of the visitor's IP
 *   {{cart.total}} {{cart.count}} {{cart.left_for_free_shipping|You've got free shipping!}}   works with WooCommerce
 *   {{product.name}} {{product.price}}                      on a product page
 * The browser asks for the values once (ppsgen.frontend.js) and again when the cart changes; nothing is cached in
 * the page, so page caches keep working. Free shipping: the lowest "Free shipping" minimum of the visitor's zone.
 */
class CesSmartTagsPpsgen
{
  public static function register(): void
  {
    add_action('wp_ajax_ppsgen_smart', [__CLASS__, 'ajax']);
    add_action('wp_ajax_nopriv_ppsgen_smart', [__CLASS__, 'ajax']);
  }

  protected static function money($value): string
  {
    return function_exists('wc_price') ? trim(wp_strip_all_tags(html_entity_decode(wc_price((float) $value), ENT_QUOTES, 'UTF-8'))) : number_format_i18n((float) $value, 2);
  }

  public static function ajax(): void
  {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- public values of this visitor only, read-only
    $want = isset($_POST['want']) ? array_map('sanitize_key', (array) wp_unslash($_POST['want'])) : [];
    $productId = isset($_POST['product']) ? absint(wp_unslash($_POST['product'])) : 0;
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    $out = [];
    if (in_array('contact', $want, true)) {
      $out['contact'] = self::contact();
    }
    if (in_array('visitor', $want, true)) {
      $out['visitor'] = self::visitor();
    }
    if (in_array('cart', $want, true)) {
      $out['cart'] = self::cart();
    }
    if (in_array('product', $want, true) && $productId) {
      $out['product'] = self::product($productId);
    }
    nocache_headers();
    wp_send_json_success($out);
  }

  /** First and last name of the recognised contact (not of an IP guess: a shared address must not show a name) */
  protected static function contact(): array
  {
    if (!function_exists('ppsgen_get_visitor_contact')) {
      return [];
    }
    if (class_exists('FramePpsgen') && !FramePpsgen::getInstance()) {
      FramePpsgen::_init(true);
    }
    $v = ppsgen_get_visitor_contact();
    if (empty($v['id']) || $v['source'] === 'ip') {
      if (is_user_logged_in()) {
        $u = wp_get_current_user();
        return array_filter(['first_name' => (string) $u->first_name, 'last_name' => (string) $u->last_name], 'strlen');
      }
      return [];
    }
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT f.slug, v.value FROM {$wpdb->prefix}ppsgen_contact_field_values v JOIN {$wpdb->prefix}ppsgen_contact_fields f ON f.id = v.field_id WHERE v.contact_id = %d AND f.slug IN ('first_name', 'last_name')", (int) $v['id']), ARRAY_A);
    $out = [];
    foreach ((array) $rows as $row) {
      $out[$row['slug']] = sanitize_text_field((string) $row['value']);
    }
    return array_filter($out, 'strlen');
  }

  protected static function visitor(): array
  {
    if (!class_exists('PopupGeoPpsgen')) {
      require_once __DIR__ . '/geo/geo.php';
    }
    if (class_exists('FramePpsgen') && !FramePpsgen::getInstance()) {
      FramePpsgen::_init(true);
    }
    $code = PopupGeoPpsgen::countryCode(PopupGeoPpsgen::ip());
    $name = '';
    if ($code !== '' && function_exists('WC') && WC()->countries) {
      $name = (string) (WC()->countries->get_countries()[$code] ?? '');
    }
    if ($name === '' && $code !== '' && class_exists('Locale')) {
      $name = (string) Locale::getDisplayRegion('-' . $code, determine_locale());
    }
    return $code !== '' ? ['country' => html_entity_decode($name !== '' ? $name : $code, ENT_QUOTES, 'UTF-8'), 'country_code' => $code] : [];
  }

  /** Cart total and count; what is left for free shipping ('' with no free shipping minimum, 0 = reached) */
  public static function cart(): array
  {
    if (!function_exists('WC') || !WC()->cart) {
      return [];
    }
    $cart = WC()->cart;
    $cart->calculate_totals();
    $subtotal = (float) $cart->get_displayed_subtotal();
    $out = ['total' => self::money($subtotal), 'count' => (string) (int) $cart->get_cart_contents_count()];
    $min = self::freeShippingMinimum();
    if ($min !== null) {
      $method = $min['method'];
      $have = $subtotal;
      if (($method->ignore_discounts ?? 'no') !== 'yes') {
        $have -= (float) $cart->get_discount_total();
        if ($cart->display_prices_including_tax()) {
          $have -= (float) $cart->get_discount_tax();
        }
      }
      $left = max(0, round($min['amount'] - $have, wc_get_price_decimals()));
      $out['left_for_free_shipping'] = $left > 0 ? self::money($left) : '';
      $out['free_shipping_reached'] = $left <= 0 ? '1' : '';
      $out['free_shipping_min'] = self::money($min['amount']);
    }
    return $out;
  }

  /** The lowest minimum of an enabled "Free shipping" method (minimum amount, or minimum amount or coupon) */
  protected static function freeShippingMinimum(): ?array
  {
    if (!class_exists('WC_Shipping_Zones')) {
      return null;
    }
    $packages = WC()->cart->get_shipping_packages();
    $package = $packages ? reset($packages) : ['destination' => ['country' => WC()->countries->get_base_country(), 'state' => '', 'postcode' => '']];
    $zone = WC_Shipping_Zones::get_zone_matching_package($package);
    $best = null;
    foreach ((array) $zone->get_shipping_methods(true) as $method) {
      if ($method->id !== 'free_shipping' || !in_array((string) ($method->requires ?? ''), ['min_amount', 'either'], true)) {
        continue;
      }
      $amount = (float) ($method->min_amount ?? 0);
      if ($amount > 0 && ($best === null || $amount < $best['amount'])) {
        $best = ['amount' => $amount, 'method' => $method];
      }
    }
    return $best;
  }

  protected static function product(int $id): array
  {
    $p = function_exists('wc_get_product') ? wc_get_product($id) : null;
    if (!$p) {
      // a page or post anyone may open (never a coupon, whose title is its code, a private type or a protected post)
      $post = get_post($id);
      $open = $post && $post->post_status === 'publish' && $post->post_password === '' && $post->post_type !== 'shop_coupon' && is_post_type_viewable($post->post_type);
      return $open ? ['name' => get_the_title($post)] : [];
    }
    if ($p->get_status() !== 'publish') {
      return [];
    }
    return ['name' => wp_strip_all_tags($p->get_name()), 'price' => self::money(wc_get_price_to_display($p))];
  }
}
