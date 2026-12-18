<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0: the plugin's languages.
 *
 * Settings › General › "Plugin language" (WordPress option ppsgen_plugin_language): '' = Default (auto) — the admin in
 * the WordPress user's language, the site, forms and emails in the site's language (determine_locale()); or one
 * language for CES everywhere. Only CES's own text domain (popup-by-supsystic, shared by CES PRO) follows it: the
 * language of WordPress itself never changes.
 *
 * Which files: the plugin's own translations in languages/ (popup-by-supsystic-<locale>.l10n.php or .mo, the newest
 * and complete) come first, CES PRO's (popup-by-supsystic-pro-<locale>) next, and the WordPress.org language pack for
 * this slug (wp-content/languages/plugins/, older and partial) last, only for what the first ones lack. WordPress
 * looks a string up in the files of a domain in the order they were loaded. A locale without its own file takes the
 * file of its language (fr_CA → fr_FR, de_CH / de_DE_formal → de_DE, pt_PT → pt_BR, es_MX → es_ES…).
 * The list of languages is the files in languages/: a new popup-by-supsystic-nl_NL file adds Nederlands by itself.
 */
final class CesI18nPpsgen
{
  const DOMAIN = 'popup-by-supsystic';
  const OPTION = 'ppsgen_plugin_language';

  /** Native names of the languages CES may ship (anything else: PHP intl, else the locale code) */
  const NAMES = [
    'en_US' => 'English', 'fr_FR' => 'Français', 'de_DE' => 'Deutsch', 'es_ES' => 'Español', 'pt_BR' => 'Português',
    'pt_PT' => 'Português (Portugal)', 'it_IT' => 'Italiano', 'nl_NL' => 'Nederlands', 'pl_PL' => 'Polski',
    'zh_CN' => '简体中文', 'zh_TW' => '繁體中文', 'ru_RU' => 'Русский', 'uk' => 'Українська', 'ja' => '日本語',
    'ko_KR' => '한국어', 'tr_TR' => 'Türkçe', 'sv_SE' => 'Svenska', 'da_DK' => 'Dansk', 'nb_NO' => 'Norsk bokmål',
    'fi' => 'Suomi', 'cs_CZ' => 'Čeština', 'sk_SK' => 'Slovenčina', 'hu_HU' => 'Magyar', 'ro_RO' => 'Română',
    'el' => 'Ελληνικά', 'he_IL' => 'עברית', 'ar' => 'العربية', 'id_ID' => 'Bahasa Indonesia', 'vi' => 'Tiếng Việt',
    'th' => 'ไทย', 'bg_BG' => 'Български', 'hr' => 'Hrvatski', 'sr_RS' => 'Српски', 'sl_SI' => 'Slovenščina',
    'lt_LT' => 'Lietuvių', 'lv' => 'Latviešu', 'et' => 'Eesti', 'ca' => 'Català', 'hi_IN' => 'हिन्दी',
  ];

  /** The folders whose files CES loads into its text domain, in order: dir => file prefix (CES PRO adds its own) */
  public static function dirs(): array
  {
    $dirs = [PPSGEN_PLUGIN_DIR . 'languages/' => self::DOMAIN];
    return (array) apply_filters('ppsgen_translation_dirs', $dirs);
  }

  /** The locales that have a translation file in a folder (popup-by-supsystic-fr_FR.mo / .l10n.php) */
  public static function localesIn(string $dir, string $prefix): array
  {
    static $cache = [];
    $key = $dir . '|' . $prefix;
    if (isset($cache[$key])) {
      return $cache[$key];
    }
    $out = [];
    $files = is_dir($dir) ? (array) @scandir($dir) : [];
    foreach ($files as $file) {
      if (preg_match('/^' . preg_quote($prefix, '/') . '-([a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?)\.(?:mo|l10n\.php)$/', (string) $file, $m)) {
        $out[$m[1]] = true;
      }
    }
    return $cache[$key] = array_keys($out);
  }

  /** The file to use for a locale: its own, else its language's main one (fr_CA → fr_FR), else any of its language */
  public static function bestLocale(string $locale, array $have): string
  {
    if ($locale === '' || !$have) {
      return '';
    }
    if (in_array($locale, $have, true)) {
      return $locale;
    }
    $lang = strtolower((string) strtok($locale, '_'));
    $preferred = ['pt' => 'pt_BR', 'es' => 'es_ES', 'zh' => 'zh_CN', 'en' => 'en_US'];
    foreach ([$preferred[$lang] ?? '', $lang . '_' . strtoupper($lang), $lang] as $try) {
      if ($try !== '' && in_array($try, $have, true)) {
        return $try;
      }
    }
    $same = array_values(array_filter($have, static function ($l) use ($lang) {
      return strtolower((string) strtok($l, '_')) === $lang;
    }));
    sort($same);
    return $same[0] ?? '';
  }

  /** Settings › General: Default (auto), English and every language CES has a file for — names in their own language */
  public static function languages(): array
  {
    $list = ['en_US' => self::name('en_US')];
    foreach (self::localesIn(PPSGEN_PLUGIN_DIR . 'languages/', self::DOMAIN) as $locale) {
      $list[$locale] = self::name($locale);
    }
    $en = array_shift($list);
    asort($list, SORT_NATURAL | SORT_FLAG_CASE);
    return ['en_US' => $en] + $list;
  }

  public static function name(string $locale): string
  {
    if (isset(self::NAMES[$locale])) {
      return self::NAMES[$locale];
    }
    $lang = (string) strtok($locale, '_');
    if (class_exists('Locale')) {
      $name = (string) \Locale::getDisplayName($locale, $locale);
      if ($name !== '' && $name !== $locale) {
        return function_exists('mb_convert_case') ? mb_convert_case(mb_substr($name, 0, 1), MB_CASE_UPPER) . mb_substr($name, 1) : ucfirst($name);
      }
    }
    foreach (self::NAMES as $code => $name) {
      if ((string) strtok($code, '_') === $lang) {
        return $name . ' (' . $locale . ')';
      }
    }
    return $locale;
  }

  /** '' = Default (auto) */
  public static function setting(): string
  {
    $value = (string) get_option(self::OPTION, '');
    return preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?$/', $value) ? $value : '';
  }

  /** The language CES speaks now: the one chosen in Settings, else the user's (admin) or the site's (front, emails) */
  public static function locale(): string
  {
    $chosen = self::setting();
    return $chosen !== '' ? $chosen : (string) determine_locale();
  }

  /**
   * Loads the text domain: CES's files, CES PRO's, then the WordPress.org pack. Everything is kept under WordPress's
   * current locale (only the files differ), so WordPress's own strings and its language stay as they are.
   */
  public static function load(): void
  {
    $domain = self::DOMAIN;
    $want = self::locale();
    $current = (string) determine_locale();
    // the plugin's languages folder, as WordPress expects it (its just-in-time loading)
    load_plugin_textdomain($domain, false, dirname(plugin_basename(PPSGEN_PLUGIN_DIR . 'pps.php')) . '/languages');
    unload_textdomain($domain, true);
    $loaded = false;
    if (strtolower((string) strtok($want, '_')) !== 'en') {
      $used = [];
      foreach (self::dirs() as $dir => $prefix) {
        $use = self::bestLocale($want, self::localesIn((string) $dir, (string) $prefix));
        if ($use !== '' && load_textdomain($domain, $dir . $prefix . '-' . $use . '.mo', $current)) {
          $loaded = true;
          $used[] = $use;
        }
      }
      // the WordPress.org language pack of this slug: older and partial, so only for what CES's own files do not have
      foreach (array_unique(array_merge([$want, $current], $used)) as $pack) {
        if (strtolower((string) strtok($pack, '_')) !== strtolower((string) strtok($want, '_'))) {
          continue;
        }
        $mo = WP_LANG_DIR . '/plugins/' . $domain . '-' . $pack . '.mo';
        $php = WP_LANG_DIR . '/plugins/' . $domain . '-' . $pack . '.l10n.php';
        if ((is_readable($mo) || is_readable($php)) && load_textdomain($domain, $mo, $current)) {
          $loaded = true;
          break;
        }
      }
    }
    if (!$loaded) {
      // English, or a language with no file at all: no other language's pack may fill the gap (WordPress would load
      // the pack of its own locale just in time)
      $GLOBALS['l10n'][$domain] = new NOOP_Translations();
    }
  }

  /** Settings › General: save the choice (admin, nonce) */
  public static function ajaxSave(): void
  {
    if (!current_user_can('manage_options') || !check_ajax_referer('ppsgen_plugin_language', 'nonce', false)) {
      wp_send_json_error(['message' => __('You are not allowed to do this.', 'popup-by-supsystic')], 403);
    }
    $value = isset($_POST['language']) ? sanitize_text_field(wp_unslash($_POST['language'])) : '';
    if ($value !== '' && !isset(self::languages()[$value])) {
      wp_send_json_error(['message' => __('This language is not available.', 'popup-by-supsystic')], 400);
    }
    update_option(self::OPTION, $value, true);
    wp_send_json_success();
  }
}

add_action('init', ['CesI18nPpsgen', 'load'], 1);
// switch_to_locale() (an email in another user's language) reloads every domain just in time: CES's order again
add_action('change_locale', ['CesI18nPpsgen', 'load']);
add_action('wp_ajax_ppsgen_save_plugin_language', ['CesI18nPpsgen', 'ajaxSave']);
