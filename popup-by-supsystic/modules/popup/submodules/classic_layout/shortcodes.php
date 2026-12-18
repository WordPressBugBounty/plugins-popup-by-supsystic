<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Classic Popup's shortcodes, answered by CES once Classic's code is gone (2.3.0+). Pages, widgets and theme files
 * keep them; they work as before for the popups moved from Classic (ids = Classic ids):
 *   [supsystic-show-popup id=N]          "#ppsShowPopUp_N" (link target) and popup N on this page whatever its page rules
 *   [supsystic-show-popup id=N load=1]   the same, printing nothing
 *   [supsystic-popup id=N]               (Classic PRO) opens popup N on this page (after checkout)
 *   [supsystic-popup-content id=N]       (Classic PRO) popup N built into the page at this place
 * Popups moved by the older manual move ("Use the CES copy") are answered by classic_import/alias.php first.
 */
class ClassicLayoutShortcodesPpsgen
{
  public static function register(): void
  {
    if (function_exists('ppsgen_legacy_code_exists') && ppsgen_legacy_code_exists()) {
      return;
    }
    add_shortcode('supsystic-show-popup', [__CLASS__, 'showOnClick']);
    add_shortcode('supsystic-popup', [__CLASS__, 'showScript']);
    add_shortcode('supsystic-popup-content', [__CLASS__, 'buildIn']);
  }

  /** Classic read id=N, and also "id=N" glued into the first attribute when a space became %20 */
  protected static function classicId($atts): int
  {
    $atts = is_array($atts) ? $atts : [];
    $id = isset($atts['id']) ? (int) $atts['id'] : 0;
    if (!$id && !empty($atts[0])) {
      $parts = explode('=', (string) $atts[0]);
      $id = isset($parts[1]) ? (int) $parts[1] : 0;
    }
    return $id;
  }

  protected static function classicModule()
  {
    $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
    $popup = $frame ? $frame->getModule('popup') : null;
    return $popup ? [$popup, $popup->classicLayout()] : [null, null];
  }

  /** Puts the moved popup on this page (its own rules apply; $skipWhere = its page rules do not) */
  protected static function queue(int $classicId, bool $skipWhere): void
  {
    [$popupModule, $classic] = self::classicModule();
    if (!$popupModule || !$classic || $classicId <= 0) {
      return;
    }
    $cesId = (int) $classic->getModel()->popupIdByRuntimeId($classicId);
    if ($cesId) {
      $popupModule->getView()->renderPopupView(['id' => $cesId, 'skip_where' => $skipWhere ? 1 : 0]);
    }
  }

  public static function showOnClick($atts)
  {
    $id = self::classicId($atts);
    self::queue($id, true);
    return is_array($atts) && !empty($atts['load']) ? '' : '#ppsShowPopUp_' . $id;
  }

  public static function showScript($atts)
  {
    $id = self::classicId($atts);
    // its ppsCheckShowPopup(N) calls the popup on this page: a "click on an element" popup stays on it (triggers.php)
    if (class_exists('ClassicLayoutTriggersPpsgen')) {
      ClassicLayoutTriggersPpsgen::calledOnPage($id);
    }
    self::queue($id, false);
    return '<script> jQuery(document).ready(function(){ setTimeout(function(){ ppsCheckShowPopup(' . (int) $id . '); }, 100) }); </script>';
  }

  public static function buildIn($atts)
  {
    $id = self::classicId($atts);
    if (!$id) {
      return '';
    }
    self::queue($id, true);
    return '<div class="ppsBuildInPopup" data-id="' . (int) $id . '"></div>';
  }
}
