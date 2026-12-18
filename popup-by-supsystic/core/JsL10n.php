<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0: the texts CES's own scripts show, in the plugin's language (core/I18n.php).
 *
 * The scripts call ppsgenT('Save'), ppsgenTf('Delete %s?', name) and ppsgenTn('%d contact', '%d contacts', n). Their
 * texts are listed in core/js-strings.php (generated from the scripts, see _work/fix/ces/i18n) as __() / _n_noop()
 * calls, so they are in the .pot and come back translated here. Before the first CES script of a page this prints one
 * small object with the texts that differ from English (nothing at all in English) and the three functions.
 * Admin pages get the admin texts, the site gets only what visitors see. CES PRO adds its own list
 * (ppsgen_js_l10n_files).
 */
final class CesJsL10nPpsgen
{
  /** @var bool[] admin / front already printed */
  private static $printed = [];

  /** The lists of texts: core/js-strings.php of CES and of CES PRO */
  private static function lists(): array
  {
    $files = (array) apply_filters('ppsgen_js_l10n_files', [PPSGEN_PLUGIN_DIR . 'core/js-strings.php']);
    $all = [];
    foreach ($files as $file) {
      if (is_string($file) && is_readable($file)) {
        $list = include $file;
        if (is_array($list)) {
          $all[] = $list;
        }
      }
    }
    return $all;
  }

  /** [texts, plurals] that differ from English, for 'admin' or 'front' */
  public static function data(string $where): array
  {
    $texts = [];
    $plurals = [];
    foreach (self::lists() as $list) {
      foreach ((array) ($list[$where] ?? []) as $english => $translated) {
        if (is_string($translated) && $translated !== (string) $english) {
          $texts[(string) $english] = $translated;
        }
      }
      foreach ((array) ($list[$where . '_plural'] ?? []) as $noop) {
        if (!is_array($noop) || !isset($noop['singular'], $noop['plural'])) {
          continue;
        }
        // one text per CLDR plural category (Intl.PluralRules in the browser): 0, 1, 2, 3, 11 and 100 stand for
        // zero / one / two / few / many / other in every language WordPress uses
        $forms = [];
        $changed = false;
        foreach (['zero' => 0, 'one' => 1, 'two' => 2, 'few' => 3, 'many' => 11, 'other' => 100] as $category => $n) {
          $forms[$category] = translate_nooped_plural($noop, $n);
          $changed = $changed || $forms[$category] !== ($n === 1 ? $noop['singular'] : $noop['plural']);
        }
        if ($changed) {
          $plurals[$noop['singular'] . "\x04" . $noop['plural']] = $forms;
        }
      }
    }
    return [$texts, $plurals];
  }

  public static function script(string $where): string
  {
    [$texts, $plurals] = self::data($where);
    $locale = str_replace('_', '-', class_exists('CesI18nPpsgen') ? CesI18nPpsgen::locale() : (string) determine_locale());
    $json = static function ($v) {
      return (string) wp_json_encode((object) $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    };
    return 'window.ppsgenI18n=Object.assign(window.ppsgenI18n||{},' . $json($texts) . ');'
      . 'window.ppsgenI18nPlural=Object.assign(window.ppsgenI18nPlural||{},' . $json($plurals) . ');'
      . 'window.ppsgenI18nLocale=' . wp_json_encode($locale) . ';'
      . '(function(w){var own=Object.prototype.hasOwnProperty;'
      . 'function fmt(s,a){var i=0;return String(s).replace(/%(\d+)\$[sd]|%[sd]/g,function(x,n){var v=n?a[n-1]:a[i++];return v===undefined?x:String(v);});}'
      . 'w.ppsgenT=function(s){var m=w.ppsgenI18n||{};return own.call(m,s)?m[s]:s;};'
      . 'w.ppsgenTf=function(s){return fmt(w.ppsgenT(s),[].slice.call(arguments,1));};'
      . 'w.ppsgenTn=function(s,p,n){var f=(w.ppsgenI18nPlural||{})[s+"\u0004"+p],c=n===1?"one":"other",t;'
      . 'if(f){try{c=new Intl.PluralRules(w.ppsgenI18nLocale||"en").select(n);}catch(e){}t=f[c]||f.other;}else{t=n===1?s:p;}'
      . 'return fmt(t,[n].concat([].slice.call(arguments,3)));};})(window);';
  }

  private static function printOnce(string $where): void
  {
    if (!empty(self::$printed[$where])) {
      return;
    }
    self::$printed[$where] = true;
    echo '<script id="ppsgen-i18n-' . esc_attr($where) . '">' . self::script($where) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded data and a fixed script
  }

  /**
   * WordPress is about to print a batch of scripts (head or footer, also one a popup queued late): the texts go first
   * when a CES script is in it, once per page
   */
  public static function beforeScripts($handles)
  {
    foreach ((array) $handles as $handle) {
      if (is_string($handle) && strpos($handle, 'ppsgen') === 0) {
        self::printOnce(is_admin() ? 'admin' : 'front');
        break;
      }
    }
    return $handles;
  }
}

add_filter('print_scripts_array', ['CesJsL10nPpsgen', 'beforeScripts'], 1);
