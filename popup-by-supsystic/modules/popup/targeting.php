<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Where and when a popup shows (the When & where tab): one data model for the editor (free and PRO), the save and
 * the site.
 *
 * Where: show_pages 'all' (Everywhere) | 'show_on_pages' (only on show_targets), plus hide_targets (never on, in every
 * mode). A target is 'post:<ID>' (any post type: pages, posts, products...), 'term:<taxonomy>:<term_id>' (its archive
 * and every single post that has the term) or 'special:<key>' (see SPECIAL_KEYS).
 * Popups saved before keep their keys (show_pages_list, not_show_pages_list, show_categories_list,
 * not_show_categories_list and the modes not_show_on_pages, show_on_categories, not_show_on_categories): normalize()
 * reads them, for the editor and for the site alike.
 *
 * When: show_date_from / show_date_to (YYYY-MM-DD, the end day counts in full), show_time_from / show_time_to (HH:MM,
 * older popups: show_time_*_hours / _minutes; a start later than the end runs past midnight), show_days_enb +
 * show_days[] (none picked: every day). Site time zone throughout.
 *
 * WooCommerce (checked only while WooCommerce is active): woo_cart_rule, woo_cart_min_total, woo_cart_contains[],
 * woo_customer.
 */
class PopupTargetingPpsgen
{
  const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

  /** Every show_pages value ever saved; the editor writes only 'all' and 'show_on_pages' */
  const SHOW_PAGES_MODES = ['all', 'show_on_pages', 'not_show_on_pages', 'show_on_categories', 'not_show_on_categories'];

  const SPECIAL_KEYS = [
    'front_page',
    'blog_page',
    'single_post',
    'single_page',
    'archives',
    'search',
    'not_found',
    'woo_shop',
    'woo_single_product',
    'woo_product_taxonomy',
    'woo_cart',
    'woo_checkout',
    'woo_account',
    'woo_order_received',
  ];

  const WOO_CART_RULES = ['not_empty', 'empty'];
  const WOO_CUSTOMER_RULES = ['never_ordered', 'has_ordered'];
  // CES 2.3.0 (PRO): purchase history and product page rules
  const WOO_BOUGHT_RULES = ['bought', 'not_bought'];
  const WOO_PRODUCT_STATES = ['on_sale', 'out_of_stock', 'in_stock'];
  /** The PRO shop rules: their rows say PRO on Free, and they are checked only while CES PRO is active */
  const WOO_PRO_KEYS = ['woo_cart_cats', 'woo_bought_rule', 'woo_bought', 'woo_spent_min', 'woo_orders_min', 'woo_hide_bought_this', 'woo_product_state'];

  /** Most targets one list keeps */
  const MAX_TARGETS = 1000;

  /** @var array|null the page being viewed, worked out once per request */
  protected static $context = null;

  /** @var bool[] special key => the page being viewed is one */
  protected static $specialCache = [];

  /** @var bool[] user ID => has a paid WooCommerce order */
  protected static $hasOrdered = [];

  /** @var array|null the visitor's paid orders, worked out once per request (CES 2.3.0) */
  protected static $history = null;

  public static function isWooActive(): bool
  {
    return class_exists('WooCommerce', false) && function_exists('WC');
  }

  /** Special targets: ['wp' => [key => label], 'woo' => [key => label]] */
  public static function specialTargets(): array
  {
    return [
      'wp' => [
        'front_page' => __('Front page', 'popup-by-supsystic'),
        'blog_page' => __('Blog page (latest posts)', 'popup-by-supsystic'),
        'single_post' => __('Every single post', 'popup-by-supsystic'),
        'single_page' => __('Every single page', 'popup-by-supsystic'),
        'archives' => __('Every archive (categories, tags, dates, authors)', 'popup-by-supsystic'),
        'search' => __('Search results', 'popup-by-supsystic'),
        'not_found' => __('404 page (not found)', 'popup-by-supsystic'),
      ],
      'woo' => [
        'woo_shop' => __('Shop page', 'popup-by-supsystic'),
        'woo_single_product' => __('Every single product', 'popup-by-supsystic'),
        'woo_product_taxonomy' => __('Product category and tag archives', 'popup-by-supsystic'),
        'woo_cart' => __('Cart', 'popup-by-supsystic'),
        'woo_checkout' => __('Checkout', 'popup-by-supsystic'),
        'woo_account' => __('My account', 'popup-by-supsystic'),
        'woo_order_received' => __('Order received (thank-you page)', 'popup-by-supsystic'),
      ],
    ];
  }

  // ---------------------------------------------------------------------------------------------------------------
  // Values

  /** One target in its stored form, or '' when it is not one ('post:<ID>', 'term:<taxonomy>:<ID>', 'special:<key>') */
  public static function sanitizeTarget($raw, bool $postsOnly = false): string
  {
    if (!is_scalar($raw)) {
      return '';
    }
    $raw = strtolower(trim((string) $raw));
    if (preg_match('/^post:(\d{1,20})$/', $raw, $m)) {
      return (int) $m[1] > 0 ? 'post:' . (int) $m[1] : '';
    }
    if ($postsOnly) {
      return '';
    }
    if (preg_match('/^term:([a-z0-9_\-]{1,32}):(\d{1,20})$/', $raw, $m)) {
      return (int) $m[2] > 0 ? 'term:' . $m[1] . ':' . (int) $m[2] : '';
    }
    if (preg_match('/^special:([a-z_]{1,40})$/', $raw, $m) && in_array($m[1], self::SPECIAL_KEYS, true)) {
      return 'special:' . $m[1];
    }
    return '';
  }

  /** Products and product categories only (CES 2.3.0: cart categories, bought products / categories) */
  public static function sanitizeShopTargets($list): array
  {
    return array_values(array_filter(self::sanitizeTargets($list), static function ($t) {
      return strpos($t, 'post:') === 0 || strpos($t, 'term:product_cat:') === 0;
    }));
  }

  /** A list of targets: valid ones only, each once, order kept */
  public static function sanitizeTargets($list, bool $postsOnly = false): array
  {
    if (is_string($list)) {
      $list = $list === '' ? [] : explode(',', $list);
    }
    $out = [];
    foreach (is_array($list) ? $list : [] as $raw) {
      $target = self::sanitizeTarget($raw, $postsOnly);
      if ($target !== '') {
        $out[$target] = true;
      }
      if (count($out) >= self::MAX_TARGETS) {
        break;
      }
    }
    return array_keys($out);
  }

  /** IDs of an older list: an array or "1,2,3" (never explode() an array); Classic rows (['post_id' => ..]) too */
  public static function legacyIds($list): array
  {
    if (is_string($list) || is_int($list)) {
      $list = explode(',', (string) $list);
    }
    $ids = [];
    foreach (is_array($list) ? $list : [] as $id) {
      if (is_array($id)) {
        $id = $id['post_id'] ?? ($id['term_id'] ?? ($id['category_id'] ?? null));
      }
      if (!is_scalar($id) || is_bool($id)) {
        continue;
      }
      $id = trim((string) $id);
      if (preg_match('/^\d{1,20}$/', $id)) {
        $ids[(int) $id] = true;
      }
    }
    return array_keys($ids);
  }

  /** Old page lists: post IDs; 0 is Classic's "Main Home page" (PPS_HOME_PAGE_ID), now special:front_page */
  protected static function legacyPostTargets($list): array
  {
    $targets = [];
    foreach (self::legacyIds($list) as $id) {
      $targets[] = $id === 0 ? 'special:front_page' : 'post:' . $id;
    }
    return array_values(array_unique($targets));
  }

  /** Old category lists: WordPress category term IDs */
  protected static function legacyCategoryTargets($list): array
  {
    $targets = [];
    foreach (self::legacyIds($list) as $id) {
      if ($id > 0) {
        $targets[] = 'term:category:' . $id;
      }
    }
    return $targets;
  }

  /** "YYYY-MM-DD" or '' (an older free-text date is read the way strtotime() reads it) */
  public static function dateValue($value): string
  {
    if (!is_scalar($value) || is_bool($value)) {
      return '';
    }
    $value = trim((string) $value);
    if ($value === '') {
      return '';
    }
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $value, $m)) {
      return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : '';
    }
    $ts = strtotime($value);
    return $ts ? gmdate('Y-m-d', $ts) : '';
  }

  /** "HH:MM" or '' */
  public static function clockValue($value): string
  {
    if (!is_scalar($value) || is_bool($value)) {
      return '';
    }
    if (preg_match('/^\s*(\d{1,2}):(\d{2})(?::\d{2})?\s*$/', (string) $value, $m) && (int) $m[1] <= 23 && (int) $m[2] <= 59) {
      return sprintf('%02d:%02d', $m[1], $m[2]);
    }
    return '';
  }

  /** show_time_from / show_time_to ("HH:MM"), or the older show_time_*_hours / _minutes pair, or '' */
  protected static function timeOf(array $s, string $which): string
  {
    $value = self::clockValue($s['show_time_' . $which] ?? '');
    if ($value !== '') {
      return $value;
    }
    $hours = $s['show_time_' . $which . '_hours'] ?? null;
    if (is_scalar($hours) && !is_bool($hours) && is_numeric($hours)) {
      $minutes = $s['show_time_' . $which . '_minutes'] ?? 0;
      $minutes = is_scalar($minutes) && is_numeric($minutes) ? (int) $minutes : 0;
      return sprintf('%02d:%02d', min(23, max(0, (int) $hours)), min(59, max(0, $minutes)));
    }
    return '';
  }

  protected static function minutesOf(string $clock, int $default): int
  {
    if ($clock === '') {
      return $default;
    }
    [$h, $m] = explode(':', $clock);
    return (int) $h * 60 + (int) $m;
  }

  /** Day keys from a list, lower case, each once */
  protected static function days($list): array
  {
    $days = [];
    foreach (is_array($list) ? $list : [] as $day) {
      if (is_scalar($day)) {
        $day = strtolower(trim((string) $day));
        if (in_array($day, self::DAYS, true)) {
          $days[$day] = true;
        }
      }
    }
    return array_keys($days);
  }

  protected static function isOn($value): bool
  {
    return is_scalar($value) && !empty($value) && (string) $value !== '0';
  }

  /** A non-negative amount as a string ("" = not set) */
  protected static function amountValue($value): string
  {
    if (!is_scalar($value) || is_bool($value)) {
      return '';
    }
    $value = str_replace(',', '.', trim((string) $value));
    if ($value === '' || !is_numeric($value)) {
      return '';
    }
    $amount = max(0.0, (float) $value);
    return rtrim(rtrim(number_format($amount, 4, '.', ''), '0'), '.');
  }

  // ---------------------------------------------------------------------------------------------------------------
  // Settings → rules (editor pre-fill and site, the same reading)

  /**
   * Where: ['show_pages' => 'all'|'show_on_pages', 'show_targets' => [], 'hide_targets' => []].
   *
   * Saved by this editor (show_targets or hide_targets present, even empty): read as is.
   * Older popups:
   * - show_on_pages: only on show_pages_list (post IDs; 0 = front page);
   * - not_show_on_pages: everywhere except not_show_pages_list, or except show_pages_list when that list is empty
   *   (the Classic importer and the old runtime used show_pages_list for both modes);
   * - show_on_categories: only on show_categories_list (array or "1,2,3"; their archives and posts in them);
   * - not_show_on_categories: everywhere except not_show_categories_list (same fallback to show_categories_list).
   */
  public static function normalize($settings): array
  {
    $s = is_array($settings) ? $settings : [];
    $mode = isset($s['show_pages']) && is_scalar($s['show_pages']) ? (string) $s['show_pages'] : 'all';
    if (array_key_exists('show_targets', $s) || array_key_exists('hide_targets', $s)) {
      return [
        'show_pages' => $mode === 'show_on_pages' ? 'show_on_pages' : 'all',
        'show_targets' => self::sanitizeTargets($s['show_targets'] ?? []),
        'hide_targets' => self::sanitizeTargets($s['hide_targets'] ?? []),
      ];
    }
    $rules = ['show_pages' => 'all', 'show_targets' => [], 'hide_targets' => []];
    switch ($mode) {
      case 'show_on_pages':
        $rules['show_pages'] = 'show_on_pages';
        $rules['show_targets'] = self::legacyPostTargets($s['show_pages_list'] ?? []);
        break;
      case 'not_show_on_pages':
        $list = !empty(self::legacyIds($s['not_show_pages_list'] ?? [])) ? $s['not_show_pages_list'] : ($s['show_pages_list'] ?? []);
        $rules['hide_targets'] = self::legacyPostTargets($list);
        break;
      case 'show_on_categories':
        $rules['show_pages'] = 'show_on_pages';
        $rules['show_targets'] = self::legacyCategoryTargets($s['show_categories_list'] ?? []);
        break;
      case 'not_show_on_categories':
        $list = !empty(self::legacyCategoryTargets($s['not_show_categories_list'] ?? [])) ? $s['not_show_categories_list'] : ($s['show_categories_list'] ?? []);
        $rules['hide_targets'] = self::legacyCategoryTargets($list);
        break;
    }
    return $rules;
  }

  /**
   * When: dates "YYYY-MM-DD" or '', times "HH:MM" or '' (older _hours / _minutes keys read when the new ones are
   * empty), days. Older popups stored the days switch and the day list under one key (show_days): '1' / 1 / true
   * there is "on, no day picked" = every day.
   */
  public static function normalizeSchedule($settings): array
  {
    $s = is_array($settings) ? $settings : [];
    $rawDays = $s['show_days'] ?? null;
    $days = self::days($rawDays);
    if (array_key_exists('show_days_enb', $s)) {
      $daysOn = self::isOn($s['show_days_enb']);
    } else {
      $daysOn = is_array($rawDays) ? !empty($days) : self::isOn($rawDays);
    }
    return [
      'show_date' => self::isOn($s['show_date'] ?? ''),
      'show_date_from' => self::dateValue($s['show_date_from'] ?? ''),
      'show_date_to' => self::dateValue($s['show_date_to'] ?? ''),
      'show_time' => self::isOn($s['show_time'] ?? ''),
      'show_time_from' => self::timeOf($s, 'from'),
      'show_time_to' => self::timeOf($s, 'to'),
      'show_days_enb' => $daysOn,
      'show_days' => $days,
    ];
  }

  /** WooCommerce rules with only valid values */
  public static function normalizeWoo($settings): array
  {
    $s = is_array($settings) ? $settings : [];
    $cartRule = isset($s['woo_cart_rule']) && is_scalar($s['woo_cart_rule']) ? (string) $s['woo_cart_rule'] : '';
    $customer = isset($s['woo_customer']) && is_scalar($s['woo_customer']) ? (string) $s['woo_customer'] : '';
    return [
      'woo_cart_rule' => in_array($cartRule, self::WOO_CART_RULES, true) ? $cartRule : '',
      'woo_cart_min_total' => self::amountValue($s['woo_cart_min_total'] ?? ''),
      // products and product categories (CES 2.3.0; a category is a PRO rule); "Cart has something from"
      // (woo_cart_cats, one 2.3.0 build only) is read in here
      'woo_cart_contains' => array_values(array_unique(array_merge(self::sanitizeShopTargets($s['woo_cart_contains'] ?? []), self::sanitizeShopTargets($s['woo_cart_cats'] ?? [])))),
      'woo_customer' => in_array($customer, self::WOO_CUSTOMER_RULES, true) ? $customer : '',
      // CES 2.3.0 (PRO)
      'woo_cart_cats' => self::sanitizeShopTargets($s['woo_cart_cats'] ?? []),
      'woo_bought_rule' => in_array((string) ($s['woo_bought_rule'] ?? ''), self::WOO_BOUGHT_RULES, true) ? (string) $s['woo_bought_rule'] : '',
      'woo_bought' => self::sanitizeShopTargets($s['woo_bought'] ?? []),
      'woo_spent_min' => self::amountValue($s['woo_spent_min'] ?? ''),
      'woo_orders_min' => self::amountValue($s['woo_orders_min'] ?? ''),
      'woo_hide_bought_this' => self::isOn($s['woo_hide_bought_this'] ?? '') ? '1' : '',
      'woo_product_state' => in_array((string) ($s['woo_product_state'] ?? ''), self::WOO_PRODUCT_STATES, true) ? (string) $s['woo_product_state'] : '',
    ];
  }

  /** Settings from the editor, before they are stored: the keys handled here keep only valid values */
  public static function sanitizeSettings($settings): array
  {
    $s = is_array($settings) ? $settings : [];
    if (array_key_exists('show_pages', $s)) {
      $mode = is_scalar($s['show_pages']) ? (string) $s['show_pages'] : '';
      $s['show_pages'] = in_array($mode, self::SHOW_PAGES_MODES, true) ? $mode : 'all';
    }
    foreach (['show_targets', 'hide_targets'] as $key) {
      if (array_key_exists($key, $s)) {
        $s[$key] = self::sanitizeTargets($s[$key]);
      }
    }
    if (array_key_exists('woo_cart_contains', $s)) {
      $s['woo_cart_contains'] = self::sanitizeShopTargets($s['woo_cart_contains']);
      // the merged "Cart contains" now holds them
      $s['woo_cart_cats'] = [];
    }
    // Older keys (an older PRO editor still saves them): numbers only, in the shape they had
    foreach (['show_pages_list', 'not_show_pages_list'] as $key) {
      if (array_key_exists($key, $s)) {
        $s[$key] = array_map('strval', self::legacyIds($s[$key]));
      }
    }
    foreach (['show_categories_list', 'not_show_categories_list'] as $key) {
      if (array_key_exists($key, $s)) {
        $ids = array_values(array_filter(self::legacyIds($s[$key])));
        $s[$key] = is_array($s[$key]) ? array_map('strval', $ids) : implode(',', $ids);
      }
    }
    foreach (['show_date_from', 'show_date_to'] as $key) {
      if (array_key_exists($key, $s)) {
        $s[$key] = self::dateValue($s[$key]);
      }
    }
    foreach (['show_time_from', 'show_time_to'] as $key) {
      if (array_key_exists($key, $s)) {
        $s[$key] = self::clockValue($s[$key]);
      }
    }
    foreach (['show_time_from_hours' => 23, 'show_time_to_hours' => 23, 'show_time_from_minutes' => 59, 'show_time_to_minutes' => 59] as $key => $max) {
      if (array_key_exists($key, $s)) {
        $s[$key] = (string) min($max, max(0, is_scalar($s[$key]) ? (int) $s[$key] : 0));
      }
    }
    if (array_key_exists('show_days', $s)) {
      $s['show_days'] = is_array($s['show_days']) ? self::days($s['show_days']) : (self::isOn($s['show_days']) ? '1' : '0');
    }
    if (array_key_exists('show_days_enb', $s)) {
      $s['show_days_enb'] = self::isOn($s['show_days_enb']) ? '1' : '0';
    }
    $woo = self::normalizeWoo($s);
    foreach (array_merge(['woo_cart_rule', 'woo_cart_min_total', 'woo_customer'], self::WOO_PRO_KEYS) as $key) {
      if (array_key_exists($key, $s)) {
        $s[$key] = $woo[$key];
      }
    }
    return self::sanitizeConditions($s);
  }

  /** CES 2.3.0 triggers and "+ Add condition" rules (worked out in the browser): plain values in their shapes only */
  const CONDITION_ENUMS = [
    'referrer_match' => ['contains', 'equals', 'external', 'internal'],
    'visitor_type' => ['new', 'returning', 'nth'],
    'popup_history_event' => ['saw', 'closed', 'sent'],
  ];
  // Free and PRO rules ("<rule>_action" = show | hide | '')
  const CONDITION_RULES = ['referrer', 'query_param', 'visitor_type', 'browsers', 'os', 'popup_history', 'visited_pages', 'cookie', 'js_var', 'page_element', 'page_title', 'woo_cart_count'];
  const CONDITION_LISTS = [
    'browsers' => ['chrome', 'safari', 'edge', 'firefox', 'samsung', 'opera', 'other'],
    'os' => ['windows', 'macos', 'ios', 'android', 'linux', 'chromeos', 'other'],
  ];

  public static function sanitizeConditions(array $s): array
  {
    foreach (self::CONDITION_RULES as $rule) {
      $key = $rule . '_action';
      if (array_key_exists($key, $s)) {
        $s[$key] = in_array($s[$key], ['show', 'hide'], true) ? $s[$key] : '';
      }
    }
    foreach (self::CONDITION_ENUMS as $key => $allowed) {
      if (array_key_exists($key, $s)) {
        $s[$key] = in_array($s[$key], $allowed, true) ? $s[$key] : $allowed[0];
      }
    }
    foreach (self::CONDITION_LISTS as $key => $allowed) {
      if (array_key_exists($key, $s)) {
        $s[$key] = array_values(array_intersect(array_map('strval', (array) $s[$key]), $allowed));
      }
    }
    if (array_key_exists('popup_history_items', $s)) {
      $s['popup_history_items'] = array_values(array_filter(array_map('strval', (array) $s['popup_history_items']), static function ($v) {
        return (bool) preg_match('/^[pf]:\d+$/', $v);
      }));
    }
    foreach (['woo_cart_items_min', 'woo_cart_items_max', 'woo_cart_total_min', 'woo_cart_total_max'] as $key) {
      if (array_key_exists($key, $s)) {
        $v = is_scalar($s[$key]) ? trim((string) $s[$key]) : '';
        $s[$key] = $v === '' || !is_numeric($v) ? '' : (string) max(0, strpos($key, 'items') !== false ? (int) $v : round((float) $v, 2));
      }
    }
    foreach (['referrer_value', 'query_param', 'visited_pages', 'cookie', 'js_var', 'page_title'] as $key) {
      if (array_key_exists($key, $s)) {
        $s[$key] = substr(sanitize_textarea_field(is_scalar($s[$key]) ? (string) $s[$key] : ''), 0, 2000);
      }
    }
    foreach (['show_on_scroll_element', 'show_on_hover_element', 'page_element'] as $key) {
      if (array_key_exists($key, $s)) {
        $s[$key] = substr(sanitize_text_field(is_scalar($s[$key]) ? (string) $s[$key] : ''), 0, 200);
      }
    }
    if (array_key_exists('show_on_js_event', $s)) {
      $s['show_on_js_event'] = substr(preg_replace('/[^A-Za-z0-9:._-]/', '', is_scalar($s['show_on_js_event']) ? (string) $s['show_on_js_event'] : ''), 0, 60);
    }
    foreach (['visitor_type_nth' => [2, 999], 'priority' => [0, 100]] as $key => [$min, $max]) {
      if (array_key_exists($key, $s)) {
        $s[$key] = (string) min($max, max($min, is_scalar($s[$key]) ? (int) $s[$key] : $min));
      }
    }
    foreach (['on_exit_mobile', 'on_exit_top', 'schedule_visitor_tz'] as $key) {
      if (array_key_exists($key, $s)) {
        $s[$key] = self::isOn($s[$key]) ? '1' : '0';
      }
    }
    return $s;
  }

  /**
   * Settings of a popup made now (from a template, a play or a blank one): "On exit" also works on phones and, on
   * computers, only through the top edge. Popups made before 2.3.0 have neither key and keep the old exit behaviour; a
   * popup moved from Classic Popup gets both off from its converter.
   *
   * @param array|string $settings array or JSON, returned in the same form
   */
  public static function newPopupSettings($settings)
  {
    $isJson = is_string($settings);
    $s = $isJson ? json_decode($settings, true) : $settings;
    if (!is_array($s)) {
      return $settings;
    }
    foreach (['on_exit_mobile' => '1', 'on_exit_top' => '1'] as $key => $value) {
      if (!array_key_exists($key, $s)) {
        $s[$key] = $value;
      }
    }
    return $isJson ? wp_json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $s;
  }

  // ---------------------------------------------------------------------------------------------------------------
  // The site

  /** Where, when and WooCommerce rules together */
  public static function passes($settings): bool
  {
    return self::passesWhere($settings) && self::passesSchedule($settings) && self::passesWoo($settings);
  }

  /**
   * The page being viewed, or null outside a front-end page view (wp-admin, AJAX, REST, cron, before the main query):
   * there the page rules are not checked, as before.
   */
  public static function context(): ?array
  {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST) || !did_action('wp')) {
      return null;
    }
    if (self::$context !== null) {
      return self::$context;
    }
    $ctx = ['post_id' => 0, 'singular_id' => 0, 'term' => null];
    if (is_singular()) {
      $ctx['post_id'] = $ctx['singular_id'] = (int) get_queried_object_id();
    } elseif (is_home() && !is_front_page()) {
      // The posts page picked in Settings › Reading is chosen by its page
      $ctx['post_id'] = (int) get_option('page_for_posts');
    } elseif (function_exists('is_shop') && is_shop() && function_exists('wc_get_page_id')) {
      // WooCommerce shows the shop as a product archive; it is chosen by its page
      $ctx['post_id'] = max(0, (int) wc_get_page_id('shop'));
    }
    if (is_category() || is_tag() || is_tax()) {
      $term = get_queried_object();
      if ($term instanceof WP_Term) {
        $ctx['term'] = [$term->taxonomy, (int) $term->term_id];
      }
    }
    self::$context = $ctx;
    return $ctx;
  }

  /** Forget the page worked out for this request (tests, a second main query) */
  public static function resetContext(): void
  {
    self::$context = null;
    self::$specialCache = [];
    self::$hasOrdered = [];
    self::$history = null;
  }

  public static function matchesTarget(string $target, array $ctx): bool
  {
    $parts = explode(':', $target);
    switch ($parts[0]) {
      case 'post':
        return $ctx['post_id'] > 0 && (int) ($parts[1] ?? 0) === $ctx['post_id'];
      case 'term':
        if (count($parts) !== 3) {
          return false;
        }
        $taxonomy = $parts[1];
        $termId = (int) $parts[2];
        if ($ctx['term'] && $ctx['term'][0] === $taxonomy && $ctx['term'][1] === $termId) {
          return true;
        }
        return $ctx['singular_id'] > 0 && taxonomy_exists($taxonomy) && has_term($termId, $taxonomy, $ctx['singular_id']);
      case 'special':
        $key = $parts[1] ?? '';
        if (!array_key_exists($key, self::$specialCache)) {
          self::$specialCache[$key] = self::isSpecial($key);
        }
        return self::$specialCache[$key];
    }
    return false;
  }

  protected static function isSpecial(string $key): bool
  {
    switch ($key) {
      case 'front_page':
        return is_front_page();
      case 'blog_page':
        return is_home();
      case 'single_post':
        return is_singular('post');
      case 'single_page':
        return is_page();
      case 'archives':
        return is_archive();
      case 'search':
        return is_search();
      case 'not_found':
        return is_404();
    }
    if (!self::isWooActive()) {
      return false;
    }
    $orderReceived = function_exists('is_order_received_page') && is_order_received_page();
    switch ($key) {
      case 'woo_shop':
        return function_exists('is_shop') && is_shop();
      case 'woo_single_product':
        return function_exists('is_product') && is_product();
      case 'woo_product_taxonomy':
        return function_exists('is_product_taxonomy') && is_product_taxonomy();
      case 'woo_cart':
        return function_exists('is_cart') && is_cart();
      case 'woo_checkout':
        return function_exists('is_checkout') && is_checkout() && !$orderReceived;
      case 'woo_account':
        return function_exists('is_account_page') && is_account_page();
      case 'woo_order_received':
        return $orderReceived;
    }
    return false;
  }

  /** Everywhere / only on the chosen targets; never on the excluded ones */
  public static function passesWhere($settings): bool
  {
    $ctx = self::context();
    if ($ctx === null) {
      return true;
    }
    $rules = self::normalize($settings);
    foreach ($rules['hide_targets'] as $target) {
      if (self::matchesTarget($target, $ctx)) {
        return false;
      }
    }
    if ($rules['show_pages'] !== 'show_on_pages') {
      return true;
    }
    foreach ($rules['show_targets'] as $target) {
      if (self::matchesTarget($target, $ctx)) {
        return true;
      }
    }
    return false;
  }

  /** Dates (end day included), time of day (past midnight when start > end) and days of the week, site time zone */
  public static function passesSchedule($settings, ?DateTimeInterface $now = null): bool
  {
    $when = self::normalizeSchedule($settings);
    if (!$when['show_date'] && !$when['show_time'] && !$when['show_days_enb']) {
      return true;
    }
    if ($now === null) {
      $now = function_exists('current_datetime') ? current_datetime() : new DateTimeImmutable('now', wp_timezone());
    }
    // "Visitor's time" (PRO, CES 2.3.0): the visitor's browser checks dates, hours and days in their own time zone;
    // here only the dates, a day wider on each side (time zones run from -12 to +14 hours). Without PRO the
    // filter says no and the site time zone counts, as before.
    if (is_array($settings) && self::isOn($settings['schedule_visitor_tz'] ?? '') && apply_filters('ppsgen_popup_visitor_time', false, $settings)) {
      if ($when['show_date']) {
        $from = $when['show_date_from'] !== '' ? gmdate('Y-m-d', strtotime($when['show_date_from'] . ' -1 day')) : '';
        $to = $when['show_date_to'] !== '' ? gmdate('Y-m-d', strtotime($when['show_date_to'] . ' +1 day')) : '';
        $today = $now->format('Y-m-d');
        if (($from !== '' && $today < $from) || ($to !== '' && $today > $to)) {
          return false;
        }
      }
      return true;
    }
    if ($when['show_date']) {
      $today = $now->format('Y-m-d');
      if (($when['show_date_from'] !== '' && $today < $when['show_date_from']) || ($when['show_date_to'] !== '' && $today > $when['show_date_to'])) {
        return false;
      }
    }
    if ($when['show_time']) {
      $current = (int) $now->format('G') * 60 + (int) $now->format('i');
      $from = self::minutesOf($when['show_time_from'], 0);
      $to = self::minutesOf($when['show_time_to'], 23 * 60 + 59);
      $inside = $from <= $to ? $current >= $from && $current <= $to : $current >= $from || $current <= $to;
      if (!$inside) {
        return false;
      }
    }
    if ($when['show_days_enb'] && !empty($when['show_days']) && !in_array(strtolower($now->format('l')), $when['show_days'], true)) {
      return false;
    }
    return true;
  }

  /** Cart and customer rules; always true while WooCommerce is not active */
  public static function passesWoo($settings): bool
  {
    if (!self::isWooActive()) {
      return true;
    }
    $woo = self::normalizeWoo($settings);
    if ($woo['woo_cart_rule'] !== '' || $woo['woo_cart_min_total'] !== '' || !empty($woo['woo_cart_contains'])) {
      $cart = self::cartFacts();
      if ($woo['woo_cart_rule'] === 'not_empty' && $cart['count'] < 1) {
        return false;
      }
      if ($woo['woo_cart_rule'] === 'empty' && $cart['count'] > 0) {
        return false;
      }
      if ($woo['woo_cart_min_total'] !== '' && $cart['subtotal'] + 0.000001 < (float) $woo['woo_cart_min_total']) {
        return false;
      }
      if (!empty($woo['woo_cart_contains'])) {
        // categories count with CES PRO only; without it a list of categories alone is no rule
        $targets = defined('PPSGEN_PRO_VERSION') ? $woo['woo_cart_contains'] : array_values(array_filter($woo['woo_cart_contains'], static function ($t) {
          return strpos($t, 'post:') === 0;
        }));
        if ($targets && !array_intersect(self::targetsToProducts($targets, $cart['ids']), $cart['ids'])) {
          return false;
        }
      }
    }
    if ($woo['woo_customer'] !== '') {
      $hasOrdered = self::customerHasOrdered();
      if (($woo['woo_customer'] === 'has_ordered' && !$hasOrdered) || ($woo['woo_customer'] === 'never_ordered' && $hasOrdered)) {
        return false;
      }
    }
    return defined('PPSGEN_PRO_VERSION') ? self::passesWooPro($woo) : true;
  }

  /**
   * CES 2.3.0 (PRO): cart has a product of a category; the product page is on sale / out of stock / in stock; the
   * visitor has (not) bought products or categories, spent at least N, ordered at least N times; hide from people who
   * bought the product of this page. The visitor: the logged-in customer, else the billing email the shop knows from
   * this browser (checkout); nobody known = no orders.
   */
  protected static function passesWooPro(array $woo): bool
  {
    if ($woo['woo_product_state'] !== '') {
      $product = is_singular('product') && function_exists('wc_get_product') ? wc_get_product(get_queried_object_id()) : null;
      if (!$product) {
        return false;
      }
      $state = $woo['woo_product_state'];
      if (($state === 'on_sale' && !$product->is_on_sale()) || ($state === 'out_of_stock' && $product->is_in_stock()) || ($state === 'in_stock' && !$product->is_in_stock())) {
        return false;
      }
    }
    $needHistory = ($woo['woo_bought_rule'] !== '' && !empty($woo['woo_bought'])) || $woo['woo_spent_min'] !== '' || $woo['woo_orders_min'] !== '' || $woo['woo_hide_bought_this'] === '1';
    if (!$needHistory) {
      return true;
    }
    $h = self::history();
    if ($woo['woo_bought_rule'] !== '' && !empty($woo['woo_bought'])) {
      $hit = (bool) array_intersect(self::targetsToProducts($woo['woo_bought'], $h['ids']), $h['ids']);
      if (($woo['woo_bought_rule'] === 'bought' && !$hit) || ($woo['woo_bought_rule'] === 'not_bought' && $hit)) {
        return false;
      }
    }
    if ($woo['woo_spent_min'] !== '' && $h['spent'] + 0.000001 < (float) $woo['woo_spent_min']) {
      return false;
    }
    if ($woo['woo_orders_min'] !== '' && $h['count'] < (int) $woo['woo_orders_min']) {
      return false;
    }
    if ($woo['woo_hide_bought_this'] === '1' && is_singular('product') && in_array((int) get_queried_object_id(), $h['ids'], true)) {
      return false;
    }
    return true;
  }

  /** Product IDs a list of products / product categories stands for, among the given products */
  protected static function targetsToProducts(array $targets, array $products): array
  {
    $out = [];
    $cats = [];
    foreach ($targets as $t) {
      if (strpos($t, 'post:') === 0) {
        $out[] = (int) substr($t, 5);
      } elseif (strpos($t, 'term:product_cat:') === 0) {
        $cats[] = (int) substr($t, 17);
      }
    }
    if ($cats) {
      foreach (array_unique($products) as $pid) {
        $parent = (int) wp_get_post_parent_id($pid);
        $terms = wp_get_post_terms($parent ?: $pid, 'product_cat', ['fields' => 'ids']);
        if (!is_wp_error($terms)) {
          foreach ((array) $terms as $termId) {
            $tree = array_merge([(int) $termId], array_map('intval', get_ancestors((int) $termId, 'product_cat', 'taxonomy')));
            if (array_intersect($cats, $tree)) {
              $out[] = (int) $pid;
              break;
            }
          }
        }
      }
    }
    return $out;
  }

  /** The visitor's paid orders: product IDs (and their variations), money spent, order count */
  protected static function history(): array
  {
    if (self::$history !== null) {
      return self::$history;
    }
    $h = ['ids' => [], 'spent' => 0.0, 'count' => 0];
    if (!function_exists('wc_get_orders') || !did_action('wp_loaded')) {
      return self::$history = $h;
    }
    $userId = get_current_user_id();
    $email = '';
    if ($userId < 1 && function_exists('WC') && WC()->customer) {
      $email = (string) WC()->customer->get_billing_email();
    }
    if ($userId < 1 && !is_email($email)) {
      return self::$history = $h;
    }
    $key = 'ppsgen_wh_' . md5($userId . '|' . strtolower($email));
    $cached = get_transient($key);
    if (is_array($cached)) {
      return self::$history = $cached;
    }
    $statuses = function_exists('wc_get_is_paid_statuses') ? (array) wc_get_is_paid_statuses() : ['processing', 'completed'];
    $args = ['status' => $statuses, 'limit' => 200, 'return' => 'objects'];
    if ($userId > 0) {
      $args['customer_id'] = $userId;
    } else {
      $args['billing_email'] = $email;
    }
    foreach ((array) wc_get_orders($args) as $order) {
      $h['count']++;
      $h['spent'] += (float) $order->get_total() - (float) $order->get_total_refunded();
      foreach ($order->get_items() as $item) {
        if (method_exists($item, 'get_product_id')) {
          $h['ids'][] = (int) $item->get_product_id();
          if ((int) $item->get_variation_id() > 0) {
            $h['ids'][] = (int) $item->get_variation_id();
          }
        }
      }
    }
    $h['ids'] = array_values(array_unique($h['ids']));
    set_transient($key, $h, 5 * MINUTE_IN_SECONDS);
    return self::$history = $h;
  }

  /** Items, displayed subtotal and product IDs of the visitor's cart; an empty cart when there is none (AJAX, REST, early hooks) */
  protected static function cartFacts(): array
  {
    $facts = ['count' => 0, 'subtotal' => 0.0, 'ids' => []];
    if (!did_action('wp_loaded') || !function_exists('WC')) {
      return $facts;
    }
    $wc = WC();
    $cart = is_object($wc) && isset($wc->cart) ? $wc->cart : null;
    if (!is_object($cart) || !method_exists($cart, 'get_cart')) {
      return $facts;
    }
    foreach ((array) $cart->get_cart() as $item) {
      if (!is_array($item)) {
        continue;
      }
      $facts['count'] += max(0, (int) ($item['quantity'] ?? 0));
      foreach (['product_id', 'variation_id'] as $key) {
        if (!empty($item[$key])) {
          $facts['ids'][] = (int) $item[$key];
        }
      }
    }
    if (method_exists($cart, 'get_displayed_subtotal')) {
      $facts['subtotal'] = (float) $cart->get_displayed_subtotal();
    } elseif (method_exists($cart, 'get_subtotal')) {
      $facts['subtotal'] = (float) $cart->get_subtotal();
    }
    return $facts;
  }

  /** A logged-in customer with a paid order; guests count as never ordered */
  protected static function customerHasOrdered(): bool
  {
    $userId = get_current_user_id();
    if ($userId < 1 || !function_exists('wc_get_orders')) {
      return false;
    }
    if (!isset(self::$hasOrdered[$userId])) {
      $statuses = function_exists('wc_get_is_paid_statuses') ? (array) wc_get_is_paid_statuses() : ['processing', 'completed'];
      $orders = wc_get_orders([
        'customer_id' => $userId,
        'status' => $statuses,
        'limit' => 1,
        'return' => 'ids',
      ]);
      self::$hasOrdered[$userId] = is_array($orders) && !empty($orders);
    }
    return self::$hasOrdered[$userId];
  }

  // ---------------------------------------------------------------------------------------------------------------
  // The editor: labels of chosen targets and the picker's search

  protected static function plainText($text): string
  {
    return trim(html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, get_bloginfo('charset') ?: 'UTF-8'));
  }

  protected static function postTypeLabel(string $postType): string
  {
    $own = ['page' => __('Page', 'popup-by-supsystic'), 'post' => __('Post', 'popup-by-supsystic'), 'product' => __('Product', 'popup-by-supsystic')];
    if (isset($own[$postType])) {
      return $own[$postType];
    }
    $object = get_post_type_object($postType);
    return $object && !empty($object->labels->singular_name) ? (string) $object->labels->singular_name : $postType;
  }

  protected static function taxonomyLabel(string $taxonomy): string
  {
    $own = [
      'category' => __('Category', 'popup-by-supsystic'),
      'post_tag' => __('Tag', 'popup-by-supsystic'),
      'product_cat' => __('Product category', 'popup-by-supsystic'),
      'product_tag' => __('Product tag', 'popup-by-supsystic'),
    ];
    if (isset($own[$taxonomy])) {
      return $own[$taxonomy];
    }
    $object = get_taxonomy($taxonomy);
    return $object && !empty($object->labels->singular_name) ? (string) $object->labels->singular_name : $taxonomy;
  }

  protected static function postHint(WP_Post $post): string
  {
    $hint = [];
    if ($post->post_parent) {
      $parent = get_post($post->post_parent);
      if ($parent) {
        $hint[] = self::plainText($parent->post_title);
      }
    }
    if ($post->post_status !== 'publish') {
      $status = get_post_status_object($post->post_status);
      $hint[] = $status && !empty($status->label) ? (string) $status->label : $post->post_status;
    }
    $hint[] = '#' . $post->ID;
    return implode(' · ', array_filter($hint, 'strlen'));
  }

  protected static function postItem(WP_Post $post): array
  {
    $title = self::plainText($post->post_title);
    return [
      'value' => 'post:' . $post->ID,
      'label' => $title !== '' ? $title : __('(no title)', 'popup-by-supsystic'),
      'type' => self::postTypeLabel($post->post_type),
      'hint' => self::postHint($post),
    ];
  }

  protected static function termItem(WP_Term $term): array
  {
    $hint = [];
    if ($term->parent) {
      $parent = get_term($term->parent, $term->taxonomy);
      if ($parent instanceof WP_Term) {
        $hint[] = self::plainText($parent->name);
      }
    }
    $hint[] = '#' . $term->term_id;
    return [
      'value' => 'term:' . $term->taxonomy . ':' . $term->term_id,
      'label' => self::plainText($term->name),
      'type' => self::taxonomyLabel($term->taxonomy),
      'hint' => implode(' · ', $hint),
    ];
  }

  /** target => ['label' => .., 'type' => ..] for chosen targets (chips shown when the editor opens) */
  public static function describeTargets(array $targets): array
  {
    $postIds = [];
    foreach ($targets as $target) {
      if (strpos($target, 'post:') === 0) {
        $postIds[] = (int) substr($target, 5);
      }
    }
    if ($postIds && function_exists('_prime_post_caches')) {
      _prime_post_caches($postIds, false, false);
    }
    $specials = self::specialTargets();
    $out = [];
    foreach ($targets as $target) {
      $parts = explode(':', $target);
      $item = ['label' => $target, 'type' => ''];
      if ($parts[0] === 'post') {
        $post = get_post((int) $parts[1]);
        if ($post instanceof WP_Post) {
          $postItem = self::postItem($post);
          $item = ['label' => $postItem['label'], 'type' => $postItem['type']];
        } else {
          /* translators: %d: ID of a page, post or product that no longer exists */
          $item = ['label' => sprintf(__('#%d (deleted)', 'popup-by-supsystic'), (int) $parts[1]), 'type' => __('Item', 'popup-by-supsystic')];
        }
      } elseif ($parts[0] === 'term' && count($parts) === 3) {
        $term = taxonomy_exists($parts[1]) ? get_term((int) $parts[2], $parts[1]) : null;
        if ($term instanceof WP_Term) {
          $item = ['label' => self::plainText($term->name), 'type' => self::taxonomyLabel($term->taxonomy)];
        } elseif (!taxonomy_exists($parts[1])) {
          // A taxonomy of a plugin that is switched off now (WooCommerce product categories...): kept as saved
          /* translators: %d: ID of a category or tag whose plugin is not active */
          $item = ['label' => sprintf(__('#%d (not available now)', 'popup-by-supsystic'), (int) $parts[2]), 'type' => self::taxonomyLabel($parts[1])];
        } else {
          /* translators: %d: ID of a category or tag that no longer exists */
          $item = ['label' => sprintf(__('#%d (deleted)', 'popup-by-supsystic'), (int) $parts[2]), 'type' => self::taxonomyLabel($parts[1])];
        }
      } elseif ($parts[0] === 'special') {
        $key = $parts[1] ?? '';
        if (isset($specials['wp'][$key])) {
          $item = ['label' => $specials['wp'][$key], 'type' => __('Special page', 'popup-by-supsystic')];
        } elseif (isset($specials['woo'][$key])) {
          $item = ['label' => $specials['woo'][$key], 'type' => __('WooCommerce', 'popup-by-supsystic')];
        }
      }
      $out[$target] = $item;
    }
    return $out;
  }

  /** Public post types in picker order: pages, posts, products, then the rest by name */
  protected static function searchPostTypes(string $scope): array
  {
    if ($scope === 'products' || $scope === 'shop') {
      return post_type_exists('product') ? ['product' => __('Products', 'popup-by-supsystic')] : [];
    }
    $own = ['page' => __('Pages', 'popup-by-supsystic'), 'post' => __('Posts', 'popup-by-supsystic'), 'product' => __('Products', 'popup-by-supsystic')];
    $types = [];
    $rest = [];
    foreach (get_post_types(['public' => true], 'objects') as $name => $object) {
      if ($name === 'attachment') {
        continue;
      }
      if (isset($own[$name])) {
        $types[$name] = $own[$name];
      } else {
        $rest[$name] = !empty($object->labels->name) ? (string) $object->labels->name : $name;
      }
    }
    uksort($types, static function ($a, $b) {
      return array_search($a, ['page', 'post', 'product'], true) <=> array_search($b, ['page', 'post', 'product'], true);
    });
    asort($rest, SORT_NATURAL | SORT_FLAG_CASE);
    return $types + $rest;
  }

  /** Public taxonomies in picker order: categories, tags, product categories, product tags, then the rest by name */
  protected static function searchTaxonomies(): array
  {
    $own = [
      'category' => __('Categories', 'popup-by-supsystic'),
      'post_tag' => __('Tags', 'popup-by-supsystic'),
      'product_cat' => __('Product categories', 'popup-by-supsystic'),
      'product_tag' => __('Product tags', 'popup-by-supsystic'),
    ];
    $taxonomies = [];
    $rest = [];
    foreach (get_taxonomies(['public' => true], 'objects') as $name => $object) {
      if ($name === 'post_format') {
        continue;
      }
      if (isset($own[$name])) {
        $taxonomies[$name] = $own[$name];
      } else {
        $rest[$name] = !empty($object->labels->name) ? (string) $object->labels->name : $name;
      }
    }
    $order = array_keys($own);
    uksort($taxonomies, static function ($a, $b) use ($order) {
      return array_search($a, $order, true) <=> array_search($b, $order, true);
    });
    asort($rest, SORT_NATURAL | SORT_FLAG_CASE);
    return $taxonomies + $rest;
  }

  protected static function containsText(string $haystack, string $needle): bool
  {
    if ($needle === '') {
      return true;
    }
    return function_exists('mb_stripos') ? mb_stripos($haystack, $needle) !== false : stripos($haystack, $needle) !== false;
  }

  /**
   * The picker's search: [['label' => group, 'items' => [['value', 'label', 'type', 'hint'], ..]], ..], at most
   * $limit items a group (10 while nothing is typed). $scope 'products' searches products only.
   */
  public static function search(string $term, string $scope = 'all', int $limit = 30): array
  {
    $term = trim($term);
    $limit = $term === '' ? min($limit, 10) : max(1, $limit);
    $groups = [];
    $exactId = preg_match('/^#?(\d{1,20})$/', $term, $idMatch) ? (int) $idMatch[1] : 0;

    foreach (self::searchPostTypes($scope) as $postType => $groupLabel) {
      $args = [
        'post_type' => $postType,
        'post_status' => ['publish', 'future', 'private', 'draft', 'pending'],
        'posts_per_page' => $limit,
        'no_found_rows' => true,
        'ignore_sticky_posts' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'suppress_filters' => true,
        'orderby' => $term === '' ? 'date' : 'relevance',
        'order' => 'DESC',
      ];
      if ($term !== '') {
        $args['s'] = $term;
        $args['search_columns'] = ['post_title'];
      }
      $posts = (new WP_Query($args))->posts;
      if ($exactId) {
        $byId = get_post($exactId);
        if ($byId instanceof WP_Post && $byId->post_type === $postType && in_array($byId->post_status, $args['post_status'], true)) {
          array_unshift($posts, $byId);
        }
      }
      $items = [];
      foreach ($posts as $post) {
        if ($post instanceof WP_Post && !isset($items[$post->ID])) {
          $items[$post->ID] = self::postItem($post);
        }
      }
      if ($items) {
        $groups[] = ['label' => $groupLabel, 'items' => array_slice(array_values($items), 0, $limit)];
      }
    }
    if ($scope === 'products') {
      return $groups;
    }

    foreach (self::searchTaxonomies() as $taxonomy => $groupLabel) {
      if ($scope === 'shop' && $taxonomy !== 'product_cat') {
        continue;
      }
      $args = ['taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => $limit, 'orderby' => 'name', 'order' => 'ASC'];
      if ($term !== '') {
        $args['search'] = $term;
      }
      $terms = get_terms($args);
      if (is_wp_error($terms)) {
        continue;
      }
      if ($exactId) {
        $byId = get_term($exactId, $taxonomy);
        if ($byId instanceof WP_Term) {
          array_unshift($terms, $byId);
        }
      }
      $items = [];
      foreach ($terms as $termObject) {
        if ($termObject instanceof WP_Term && !isset($items[$termObject->term_id])) {
          $items[$termObject->term_id] = self::termItem($termObject);
        }
      }
      if ($items) {
        $groups[] = ['label' => $groupLabel, 'items' => array_slice(array_values($items), 0, $limit)];
      }
    }

    if ($scope === 'shop') {
      return $groups;
    }
    $specials = self::specialTargets();
    $specialGroups = ['wp' => [__('Special pages', 'popup-by-supsystic'), __('Special page', 'popup-by-supsystic')]];
    if (self::isWooActive()) {
      $specialGroups['woo'] = [__('WooCommerce pages', 'popup-by-supsystic'), __('WooCommerce', 'popup-by-supsystic')];
    }
    foreach ($specialGroups as $groupKey => $labels) {
      $items = [];
      foreach ($specials[$groupKey] as $key => $label) {
        if (self::containsText($label, $term) || self::containsText($key, $term)) {
          $items[] = ['value' => 'special:' . $key, 'label' => $label, 'type' => $labels[1], 'hint' => ''];
        }
      }
      if ($items) {
        $groups[] = ['label' => $labels[0], 'items' => $items];
      }
    }
    return $groups;
  }
}
