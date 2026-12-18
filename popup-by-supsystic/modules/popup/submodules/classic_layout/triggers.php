<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The triggers of the popups moved from Classic Popup that are free in CES (CES 2.3.0, decision 12-16: what is free for a
 * CES popup is free for a moved one): exit intent, page bottom, inactivity, after a comment, link follow, build-in page,
 * AdBlock, several pages visited, and the URL pattern rule. Classic had them in Classic PopUp PRO (on_exit and
 * add_options modules); CES PRO up to 2.3.0 carried them for the moved popups. Closing after an action or a time stays
 * CES PRO, as in CES.
 *
 * - Scripts: public/assets/classic/js/frontend.triggers.js (add_options, the free part), frontend.on_exit.js, ads.js
 *   (AdBlock bait), before the Classic runtime, as Classic loaded them.
 * - Server: "after comment" popups only right after a comment (?ppsCtAdded=<time> on the comment redirect, 10 s), and the
 *   URL pattern rule on the full URL with Classic's regex (also in the browser), while the rule is the moved one.
 * - "Click on an element": as Classic, such a popup goes on a page only where it is called — the text of the page's
 *   posts, a menu link, a shortcode — not into the code of every page (while its "where" settings are the moved ones).
 */
final class ClassicLayoutTriggersPpsgen
{
  const HANDLE = 'ppsgen-classic-';

  /** @var bool|null */
  private static $commentWindow;

  /** @var int[]|null Classic runtime ids the text of this page's posts calls, read once (contentCalls) */
  private static $contentCalls = null;

  /** @var int[] Classic runtime ids called on this page otherwise: [supsystic-popup id=N] (its ppsCheckShowPopup(N)) */
  private static $pageCalls = [];

  /** @var int[] Classic runtime ids linked from this page's menus (collectMenuCalls) */
  private static $menuCalls = [];

  public static function register(): void
  {
    add_filter('ppsgen_classic_runtime_popup', [__CLASS__, 'checkPopup'], 4, 3);
    add_filter('comment_post_redirect', [__CLASS__, 'commentRedirect'], 11, 2);
    // "Click on an element" popups linked from menus (Classic checkMenuItemsForPopUps): collected while the menus are
    // printed, put on the page before the page's own popups (renderPopupsAuto, wp_footer 10), as Classic's footer list
    if (!(function_exists('ppsgen_legacy_code_exists') && ppsgen_legacy_code_exists())) {
      add_filter('wp_nav_menu_objects', [__CLASS__, 'collectMenuCalls']);
      add_action('wp_footer', [__CLASS__, 'renderMenuCalls'], 9);
    }
  }

  /** ppsgen_classic_runtime_popup: the server side of "after comment" and of the URL pattern rule */
  public static function checkPopup($classic, $popup = [], $params = [])
  {
    if (!is_array($classic) || !isset($classic['params']['main']) || !is_array($classic['params']['main'])) {
      return $classic;
    }
    $main = $classic['params']['main'];
    $settings = is_array($popup) && is_array($popup['settings'] ?? null) ? $popup['settings'] : [];
    // Classic read only the page's own popup list with these rules; popups put there by [supsystic-show-popup] or
    // [supsystic-popup-content] came through its footer list, which skipped them
    $ownList = !(is_array($params) && !empty($params['skip_where']));

    // "After user comment": only on the page the comment form redirects to, within 10 seconds (add_options
    // popupCheckCondition); the Classic runtime then shows it at once
    if (($main['show_on'] ?? '') === 'after_comment' && $ownList && !self::commentJustAdded()) {
      return null;
    }

    // "Click on an element" (Classic show_on 3): Classic's page list held such a popup only when the text of the page's
    // posts calls it (checkPopupShow: show_on != 3 OR id IN …); menu links (renderMenuCalls) and [supsystic-show-popup]
    // put it on the page through the footer list (skip_where). While its "where" settings are the moved ones.
    if (($main['show_on'] ?? '') === 'click_on_element' && $ownList) {
      require_once __DIR__ . '/rules.php';
      $runtimeId = (int) ($classic['id'] ?? 0);
      if (ClassicLayoutRulesPpsgen::usesClassicWhere($settings) && !in_array($runtimeId, self::contentCalls(), true) && !in_array($runtimeId, self::$pageCalls, true)) {
        return null;
      }
    }

    // URL pattern (add_options popupListFilterBeforeRender + the same check in the browser, frontend.triggers.js).
    // While the rule is the one moved from Classic, Classic's check applies: PHP ~pattern~i on the full URL here, the
    // runtime's RegExp(pattern, 'i') on location.href in the browser. Once changed in the CES editor, CES's own rule
    // (popup view) is the only one: the browser check is switched off.
    $pattern = trim((string) (is_scalar($main['hide_preg_url'] ?? null) ? $main['hide_preg_url'] : ''));
    if ($pattern !== '') {
      $classicAction = !empty($main['hide_preg_url_show']) ? 'show' : 'hide';
      $changed = array_key_exists('hide_preg_url', $settings)
        && (trim((string) (is_scalar($settings['hide_preg_url']) ? $settings['hide_preg_url'] : '')) !== $pattern || (string) ($settings['hide_preg_url_action'] ?? '') !== $classicAction);
      if ($changed) {
        $classic['params']['main']['hide_preg_url'] = '';
      } elseif ($ownList) {
        $matched = self::urlPatternMatched($pattern, self::fullUrl());
        if (($classicAction === 'hide' && $matched) || ($classicAction === 'show' && !$matched)) {
          return null;
        }
      }
    }
    return $classic;
  }

  /**
   * Classic runtime ids the text of the page's posts (the main query: one post or a list) calls, by Classic's patterns:
   * ppsShowPopup(N), ppsShowPopUpOnClick(N, this), "#ppsShowPopUp_N", ppsCheckShowPopup(N). Every match counts (Classic
   * kept only the first pattern that matched), and #ppsShowPopUp_N also in single quotes or a full URL, as the runtime
   * binds any href / title holding it.
   */
  public static function contentCalls(): array
  {
    if (self::$contentCalls === null) {
      self::$contentCalls = [];
      $query = $GLOBALS['wp_the_query'] ?? ($GLOBALS['wp_query'] ?? null);
      $posts = is_object($query) && isset($query->posts) && is_array($query->posts) ? $query->posts : [];
      foreach ($posts as $post) {
        $text = is_object($post) && isset($post->post_content) ? (string) $post->post_content : '';
        if ($text === '' || stripos($text, 'pps') === false) {
          continue;
        }
        if (preg_match_all('/(?:ppsShowPopup|ppsCheckShowPopup)\s*\(\s*(\d+)\s*\)|ppsShowPopUpOnClick\s*\(\s*(\d+)\s*,|#ppsShowPopUp_(\d+)/i', $text, $found, PREG_SET_ORDER)) {
          foreach ($found as $hit) {
            $id = (int) (($hit[1] ?? '') !== '' ? $hit[1] : (($hit[2] ?? '') !== '' ? $hit[2] : ($hit[3] ?? 0)));
            if ($id > 0) {
              self::$contentCalls[] = $id;
            }
          }
        }
      }
      self::$contentCalls = array_values(array_unique(self::$contentCalls));
    }
    return self::$contentCalls;
  }

  /** [supsystic-popup id=N] on this page: its ppsCheckShowPopup(N) calls the popup here */
  public static function calledOnPage(int $runtimeId): void
  {
    if ($runtimeId > 0) {
      self::$pageCalls[] = $runtimeId;
    }
  }

  /** wp_nav_menu_objects: "#ppsShowPopUp_N" in a menu item's link or title attribute (Classic checkMenuItemsForPopUps) */
  public static function collectMenuCalls($items)
  {
    if (is_array($items)) {
      foreach ($items as $item) {
        if (!is_object($item)) {
          continue;
        }
        foreach ([$item->attr_title ?? '', $item->url ?? ''] as $value) {
          if (is_string($value) && strpos($value, '#ppsShowPopUp_') !== false && preg_match('/#ppsShowPopUp_(\d+)/', $value, $m)) {
            self::$menuCalls[] = (int) $m[1];
          }
        }
      }
    }
    return $items;
  }

  /**
   * wp_footer 9: the "click on an element" popups the menus link to go on the page whatever their page rules (Classic's
   * footer list: collectFooterRender). Popups with other triggers, and those whose "where" settings were changed in
   * CES, are left to the page's own list as before.
   */
  public static function renderMenuCalls(): void
  {
    if (!self::$menuCalls || is_admin()) {
      return;
    }
    $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
    $popupModule = $frame ? $frame->getModule('popup') : null;
    $classicLayout = $popupModule ? $popupModule->classicLayout() : null;
    if (!$classicLayout) {
      return;
    }
    require_once __DIR__ . '/rules.php';
    foreach (array_unique(self::$menuCalls) as $runtimeId) {
      $cesId = (int) $classicLayout->getModel()->popupIdByRuntimeId((int) $runtimeId);
      $row = $cesId ? $popupModule->getModel()->getPopupById($cesId) : null;
      if (empty($row)) {
        continue;
      }
      $settings = $popupModule->getModel()->_prepareValueFromStore($row['settings'] ?? '', 'json');
      if (!is_array($settings) || ($settings['layout'] ?? '') !== 'classic' || ($settings['show_on'] ?? '') !== 'click_on_element' || !ClassicLayoutRulesPpsgen::usesClassicWhere($settings)) {
        continue;
      }
      $popupModule->getView()->renderPopupView(['id' => $cesId, 'skip_where' => 1]);
    }
  }

  /** Classic add_options _canShowAfterComment(): ?ppsCtAdded=<time> less than 10 seconds old */
  protected static function commentJustAdded(): bool
  {
    if (self::$commentWindow === null) {
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a time stamp, read only
      $added = isset($_GET['ppsCtAdded']) && is_scalar($_GET['ppsCtAdded']) ? (int) sanitize_text_field(wp_unslash($_GET['ppsCtAdded'])) : 0;
      self::$commentWindow = $added && time() - $added < 10;
    }
    return self::$commentWindow;
  }

  /** Classic uriPps::getFullUrl() (its request helper sanitised the server values, without unslashing them) */
  protected static function fullUrl(): string
  {
    // phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- the exact value Classic matched
    $host = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) ? sanitize_text_field($_SERVER['HTTP_HOST']) : '';
    $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? sanitize_text_field($_SERVER['REQUEST_URI']) : '';
    // phpcs:enable
    return (!empty($_SERVER['HTTPS']) ? 'https://' : 'http://') . $host . $uri;
  }

  /** Classic add_options _isUrlPatternMatched(): the pattern as a case-insensitive regex; a broken pattern never matches */
  public static function urlPatternMatched(string $pattern, string $url): bool
  {
    if ($url === '') {
      return false;
    }
    $pattern = str_replace('~', '\~', $pattern);
    // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a pattern typed by the site owner may be invalid
    return @preg_match('~' . $pattern . '~i', $url) === 1;
  }

  /** Classic add_options: "?ppsCtAdded=<time>" on the redirect after a comment, while an active moved popup waits for it */
  public static function commentRedirect($location, $comment = null)
  {
    if (!is_string($location) || $location === '' || strpos($location, 'ppsCtAdded=') !== false || !self::hasActiveMovedPopup('after_comment')) {
      return $location;
    }
    $parts = explode('#', $location);
    $parts[0] .= (strpos($parts[0], '?') ? '&' : '?') . 'ppsCtAdded=' . time();
    return implode('#', $parts);
  }

  protected static function hasActiveMovedPopup(string $showOn): bool
  {
    global $wpdb;
    $table = $wpdb->prefix . 'ppsgen_popups';
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one count, only when a comment is posted
    $count = (int) $wpdb->get_var($wpdb->prepare(
      "SELECT COUNT(*) FROM {$table} WHERE active = 1 AND settings LIKE %s AND settings LIKE %s",
      '%' . $wpdb->esc_like('"layout":"classic"') . '%',
      '%' . $wpdb->esc_like('"show_on":"' . $showOn . '"') . '%'
    ));
    $wpdb->suppress_errors($suppress);
    return $count > 0;
  }

  /**
   * The trigger scripts one moved popup needs, before the Classic runtime: the free part of add_options always (Classic
   * loaded add_options for every page with a popup), then the AdBlock bait and on_exit when the popup uses them.
   */
  public static function enqueue(array $classic, string $assetsUrl): void
  {
    $main = is_array($classic['params']['main'] ?? null) ? $classic['params']['main'] : [];
    $showOn = (string) ($main['show_on'] ?? '');
    wp_enqueue_script(self::HANDLE . 'triggers', $assetsUrl . 'js/frontend.triggers.js', ['jquery'], PPSGEN_VERSION, true);
    if ($showOn === 'adblock_detected') {
      // No dependency: ad blockers block it by its name, the page must not lose anything else
      wp_enqueue_script(self::HANDLE . 'ads', $assetsUrl . 'js/ads.js', [], PPSGEN_VERSION, true);
    }
    if ($showOn === 'on_exit') {
      wp_enqueue_script(self::HANDLE . 'on-exit', $assetsUrl . 'js/frontend.on_exit.js', ['jquery'], PPSGEN_VERSION, true);
    }
  }
}
