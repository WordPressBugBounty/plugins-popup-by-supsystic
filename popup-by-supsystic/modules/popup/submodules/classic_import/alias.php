<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * While a Classic popup is switched to its CES copy, what still names the Classic popup and was not found in the
 * content (a theme template, another plugin, a hard-coded link) opens the CES copy:
 * - the shortcodes [supsystic-show-popup], [supsystic-popup], [supsystic-popup-content] with its id print the CES ones;
 * - a click on "#ppsShowPopUp_5" (link or menu title), the page opened with that hash, and the Classic JS calls
 *   ppsShowPopup(5) / ppsShowPopUpOnClick(5, el) / ppsCheckShowPopup(5) open the CES copy.
 * Nothing is loaded on sites without switched popups (one autoloaded option, empty there).
 */
class ClassicImportAliasPpsgen
{
  /** @var array Classic id => CES id */
  protected static $map = [];

  public static function register(): void
  {
    $map = get_option('ppsgen_classic_popup_alias', []);
    if (!is_array($map) || !$map) {
      return;
    }
    self::$map = array_filter(array_map('intval', $map));
    if (!self::$map) {
      return;
    }
    add_filter('pre_do_shortcode_tag', [__CLASS__, 'shortcode'], 10, 3);
    if (!is_admin()) {
      add_action('wp_footer', [__CLASS__, 'script'], 1000);
    }
  }

  protected static function cesIdFor($attr): int
  {
    $attr = is_array($attr) ? $attr : [];
    $id = isset($attr['id']) ? (int) $attr['id'] : 0;
    if (!$id && isset($attr[0]) && preg_match('/id=(\d+)/', (string) $attr[0], $m)) {
      $id = (int) $m[1];
    }
    return $id && !empty(self::$map[$id]) ? (int) self::$map[$id] : 0;
  }

  /** The Classic shortcodes of a switched popup print the CES ones */
  public static function shortcode($out, $tag, $attr)
  {
    // An earlier handler answered (a popup migrated to the CES design: classic_layout/native.php)
    if ($out !== false || !in_array($tag, ['supsystic-show-popup', 'supsystic-popup', 'supsystic-popup-content'], true)) {
      return $out;
    }
    $cesId = self::cesIdFor($attr);
    if (!$cesId) {
      return $out;
    }
    if ($tag === 'supsystic-show-popup') {
      // A link target ("#…", the CES copy is on the page by its own rules), or with load=1 the popup itself
      return is_array($attr) && !empty($attr['load']) ? do_shortcode('[supsystic-ces-popup id=' . $cesId . ']') : '#supsystic-ces-popup-' . $cesId;
    }
    return do_shortcode('[supsystic-ces-popup id=' . $cesId . ($tag === 'supsystic-popup-content' ? ' embed=1 forceshow=1' : '') . ']');
  }

  /** Clicks, the page hash and the Classic JS calls for switched popups open the CES copy */
  public static function script(): void
  {
    $map = wp_json_encode(array_map('intval', self::$map));
    echo "<script id=\"ppsgen-classic-alias\">(function(map){"
      . "function open(id){if(window.supsysticCesShowPopup){window.supsysticCesShowPopup(id);}else if(window.jQuery){jQuery(document).trigger('supsysticCesShowPopup_'+id);}}"
      . "function ces(s){var m=/#ppsShowPopUp_(\\d+)/.exec(s||'');return m&&map[m[1]]?map[m[1]]:0;}"
      . "document.addEventListener('click',function(e){var a=e.target&&e.target.closest?e.target.closest('[href*=\"#ppsShowPopUp_\"],[title*=\"#ppsShowPopUp_\"]'):null;if(!a)return;var id=ces(a.getAttribute('href'))||ces(a.getAttribute('title'));if(!id)return;e.preventDefault();e.stopImmediatePropagation();open(id);},true);"
      . "function wrap(n){var o=window[n];if(o&&o.ppsgenAlias)return;var f=function(id){if(map[id]){open(map[id]);return false;}return o?o.apply(this,arguments):false;};f.ppsgenAlias=1;window[n]=f;}"
      . "function wrapAll(){wrap('ppsShowPopup');wrap('ppsShowPopUpOnClick');wrap('ppsCheckShowPopup');}"
      . "wrapAll();window.addEventListener('load',function(){wrapAll();var id=ces(window.location.hash);if(id){setTimeout(function(){open(id);},300);}});"
      . "})(" . $map . ");</script>\n";
  }
}
