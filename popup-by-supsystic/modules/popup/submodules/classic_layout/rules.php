<?php

if (!defined('ABSPATH')) {
  exit();
}

require_once dirname(__DIR__, 2) . '/geo/geo.php';

/**
 * Server-side rules of a popup moved from Classic Popup, the way Classic decided them (legacy/modules/popup/mod.php
 * getPopupsForPage SQL + _beforeRender), while its "where" settings are still the moved ones (classic_where_sig).
 * Once the popup's pages are changed in CES, CES's own rules apply. The Classic runtime checks time of day and the
 * "show to" rules in the browser; devices are checked here for every moved popup (CES checks them in its own script,
 * which moved popups do not use).
 */
class ClassicLayoutRulesPpsgen
{
  /** Signature of the "where" rules at the move: while it matches, Classic's page semantics apply */
  public static function whereSignature(array $settings): string
  {
    if (!class_exists('PopupTargetingPpsgen')) {
      return '';
    }
    return md5((string) wp_json_encode(PopupTargetingPpsgen::normalize($settings)));
  }

  public static function usesClassicWhere(array $settings): bool
  {
    return !empty($settings['classic_where_sig']) && hash_equals((string) $settings['classic_where_sig'], self::whereSignature($settings));
  }

  /** @var array|null Classic popup id => the show_pages column of Classic's pps_popup table (read once per request) */
  protected static $classicShowPages = null;

  /**
   * Classic loaded a popup only by the show_pages column of its pps_popup row (legacy mod.php checkPopupShow: 1 = every
   * page, 2–5 = chosen pages / categories). 0 — a popup never saved with its page settings, e.g. a draft made from a
   * template and left as it was — showed on no page. Its params.main has no show_pages, which the 2.3.0 move read as
   * "all". The column at the move is kept in the layout (classic_cols); popups moved before that read it from
   * Classic's table, which stays after the move. Without either: null (the moved settings decide).
   */
  public static function classicShowPagesColumn(array $layout): ?int
  {
    if (isset($layout['classic_cols']['show_pages'])) {
      return (int) $layout['classic_cols']['show_pages'];
    }
    $classicId = (int) ($layout['classic_id'] ?? 0);
    if ($classicId <= 0) {
      return null;
    }
    if (self::$classicShowPages === null) {
      self::$classicShowPages = [];
      global $wpdb;
      $table = $wpdb->prefix . 'pps_popup';
      $suppress = $wpdb->suppress_errors(true);
      if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Classic's own table, one small query per request
        foreach ((array) $wpdb->get_results("SELECT id, show_pages FROM {$table} WHERE original_id <> 0", ARRAY_A) as $row) {
          self::$classicShowPages[(int) $row['id']] = (int) $row['show_pages'];
        }
      }
      $wpdb->suppress_errors($suppress);
    }
    return self::$classicShowPages[$classicId] ?? null;
  }

  /**
   * False for a moved popup Classic showed on no page (show_pages column 0), see classicShowPagesColumn. An A/B variant
   * (Classic PRO) is left alone: Classic swapped it in for its base popup whatever its own column.
   */
  public static function shownByClassicColumn(?array $layout): bool
  {
    if (!$layout || !empty($layout['classic_ab_base'])) {
      return true;
    }
    $column = self::classicShowPagesColumn($layout);
    return $column === null || ($column >= 1 && $column <= 5);
  }

  /**
   * Classic: page and category rules are decided only on a single post / page (incl. the blog page and the WooCommerce
   * shop) or on the front page (id 0; page 2+ of the front page is not "home"). Everywhere else only "all" popups load.
   */
  public static function passesPages(array $settings): bool
  {
    $mode = (string) ($settings['show_pages'] ?? 'all');
    if ($mode === 'all' || $mode === '') {
      return true;
    }
    global $wp_query;
    $posts = $wp_query && is_object($wp_query) && isset($wp_query->posts) && is_array($wp_query->posts) ? $wp_query->posts : [];
    $currentId = !empty($posts[0]) && is_object($posts[0]) ? (int) $posts[0]->ID : (int) get_the_ID();
    $isHome = function_exists('is_front_page') ? is_front_page() : is_home();
    $isShop = function_exists('is_shop') && is_shop();
    $havePosts = !empty($posts);
    $onlyOne = count($posts) === 1;
    if ($isShop) {
      $currentId = function_exists('wc_get_page_id') ? (int) wc_get_page_id('shop') : $currentId;
      $havePosts = true;
      $onlyOne = true;
    }
    if ($currentId && $havePosts && !$onlyOne && is_home()) {
      $blog = (int) get_option('page_for_posts');
      if ($blog) {
        $onlyOne = true;
        $currentId = $blog;
      }
    }
    if (!(($currentId && $havePosts && $onlyOne) || $isHome)) {
      return false;
    }
    if ($isHome && isset($wp_query->query['paged']) && (int) $wp_query->query['paged'] > 1) {
      $isHome = false;
    }
    if ($isHome && !$isShop) {
      $currentId = 0;
    }
    $ids = function ($list) {
      return array_map('intval', is_array($list) ? $list : array_filter(array_map('trim', explode(',', (string) $list)), 'strlen'));
    };
    $show = $ids($settings['show_pages_list'] ?? []);
    $notShow = $ids($settings['not_show_pages_list'] ?? []);
    switch ($mode) {
      case 'show_on_pages':
        return in_array($currentId, $show, true);
      case 'not_show_on_pages':
        return !in_array($currentId, $notShow, true);
      case 'show_on_categories':
      case 'not_show_on_categories':
        if ($isHome) {
          return false;
        }
        $terms = [];
        foreach (['category', 'post_tag', 'products_categories', 'product_cat'] as $tax) {
          $list = taxonomy_exists($tax) ? get_the_terms($currentId, $tax) : false;
          if ($list && !is_wp_error($list)) {
            foreach ($list as $t) {
              $terms[] = (int) $t->term_id;
            }
          }
        }
        if (!$terms) {
          return false;
        }
        if ($mode === 'show_on_categories') {
          return (bool) array_intersect($terms, $ids($settings['show_categories_list'] ?? []));
        }
        return !array_intersect($terms, $ids($settings['not_show_categories_list'] ?? []));
    }
    return true;
  }

  /** Classic: hide only when the page shows exactly one post of a listed type; "show only" hides everywhere else */
  public static function passesPostTypes(array $settings): bool
  {
    $action = (string) ($settings['hide_for_post_types_action'] ?? '');
    $types = array_map('strval', (array) ($settings['hide_for_post_types'] ?? []));
    if ($action === '' || !$types) {
      return true;
    }
    global $wp_query;
    $posts = $wp_query && isset($wp_query->posts) && is_array($wp_query->posts) ? $wp_query->posts : null;
    if ($posts === null) {
      return true;
    }
    $type = (string) get_post_type();
    $one = count($posts) === 1;
    if ($action === 'hide') {
      return !($one && in_array($type, $types, true));
    }
    return $one && in_array($type, $types, true);
  }

  /** Classic compared the whole IP value (proxy header chain) with the list */
  public static function passesIps(array $settings): bool
  {
    $action = (string) ($settings['hide_for_ips_action'] ?? '');
    $list = array_map('trim', explode(',', (string) ($settings['hide_for_ips'] ?? '')));
    $list = array_values(array_filter($list, 'strlen'));
    return PopupGeoPpsgen::listRule($action, $list, PopupGeoPpsgen::ip(true));
  }

  /** Classic: the first two letters of the Accept-Language header (the site language when there is none) */
  public static function passesLanguages(array $settings): bool
  {
    $action = (string) ($settings['hide_for_languages_action'] ?? '');
    $list = (array) ($settings['hide_for_languages'] ?? []);
    if ($action === '' || !$list) {
      return true;
    }
    $header = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT_LANGUAGE'])) : '';
    $code = $header !== '' ? strtolower(substr($header, 0, 2)) : substr(get_locale(), 0, 2);
    return PopupGeoPpsgen::listRule($action, $list, $code);
  }

  /** Classic: dates in UTC, the "to" day itself not included (the move stored "to" one day earlier); days in UTC */
  public static function passesSchedule(array $settings): bool
  {
    $now = time();
    if (!empty($settings['show_date'])) {
      $from = !empty($settings['show_date_from']) ? strtotime($settings['show_date_from'] . ' 00:00:00 UTC') : false;
      $to = !empty($settings['show_date_to']) ? strtotime($settings['show_date_to'] . ' 00:00:00 UTC') + DAY_IN_SECONDS : false;
      if (($from && $now < $from) || ($to && $now > $to)) {
        return false;
      }
    }
    $daysOn = !empty($settings['show_days_enb']);
    $days = array_map('strtolower', array_map('strval', (array) ($settings['show_days'] ?? [])));
    if ($daysOn && $days && !in_array(strtolower(gmdate('l', $now)), $days, true)) {
      return false;
    }
    return true;
  }

  /** Signature of the URL rule at the move: while it matches, Classic's URL check applies */
  public static function urlSignature(array $settings): string
  {
    return md5(trim((string) (is_scalar($settings['hide_preg_url'] ?? null) ? $settings['hide_preg_url'] : '')) . '|' . (string) ($settings['hide_preg_url_action'] ?? ''));
  }

  public static function usesClassicUrl(array $settings): bool
  {
    return !empty($settings['classic_url_sig']) && hash_equals((string) $settings['classic_url_sig'], self::urlSignature($settings));
  }

  /**
   * Classic PRO (add_options): the pattern as a case-insensitive regex ~pattern~i on the full URL (uriPps::getFullUrl,
   * server values sanitised but not unslashed); an invalid pattern never matches
   */
  public static function passesUrl(array $settings): bool
  {
    $pattern = trim((string) (is_scalar($settings['hide_preg_url'] ?? null) ? $settings['hide_preg_url'] : ''));
    $action = (string) ($settings['hide_preg_url_action'] ?? '');
    if ($pattern === '' || ($action !== 'show' && $action !== 'hide')) {
      return true;
    }
    // phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- the exact value Classic matched
    $host = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) ? sanitize_text_field($_SERVER['HTTP_HOST']) : '';
    $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? sanitize_text_field($_SERVER['REQUEST_URI']) : '';
    // phpcs:enable
    $url = (!empty($_SERVER['HTTPS']) ? 'https://' : 'http://') . $host . $uri;
    // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a pattern typed by the site owner may be invalid
    $matched = @preg_match('~' . str_replace('~', '\~', $pattern) . '~i', $url) === 1;
    return $action === 'show' ? $matched : !$matched;
  }

  /** Devices by the user agent, as Classic decided them on the server */
  public static function passesDevices(array $settings): bool
  {
    return PopupGeoPpsgen::listRule((string) ($settings['hide_for_devices_action'] ?? ''), (array) ($settings['hide_for_devices'] ?? []), PopupGeoPpsgen::device());
  }
}
