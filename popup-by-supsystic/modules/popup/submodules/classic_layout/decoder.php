<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Reads Classic Popup's own tables without Classic's code (legacy/ is gone): the same row Classic's
 * popupModelPps::getById() gave (legacy/modules/popup/models/popup.php _afterGetFromTbl + getById), step by step:
 * stripslashes of html/css, params base64 → unserialize (with Classic's repair of broken string lengths) →
 * stripslashes of every value (so every value is a string, as in Classic), txt_N base64, the test-server e-mail →
 * admin e-mail, preview name, view id, URL tokens, type code, default subscribe / registration fields, video type,
 * plus the page / category lists of the side tables. Golden test: same array as Classic's getById().
 * URLs come out as Classic had them (its legacy/assets/popup/ folder); the move rewrites them to public/assets/classic/.
 */
class ClassicLayoutDecoderPpsgen
{
  const TYPES = [
    1 => 'common', 2 => 'fb_like', 3 => 'video', 4 => 'iframe', 5 => 'simple_html', 6 => 'pdf',
    7 => 'age_verify', 8 => 'full_screen', 9 => 'login_register', 10 => 'bar', 11 => 'common',
  ];

  /** @var string */
  protected $siteUrl;
  /** @var string Classic's assets URL (…/popup-by-supsystic/legacy/assets/popup/) */
  protected $assetsUrl;
  /** @var string Classic's popup module URL (…/popup-by-supsystic/legacy/modules/popup/) */
  protected $modUrl;
  protected $replaceFrom;
  protected $replaceTo;

  public function __construct(string $siteUrl, string $assetsUrl, string $modUrl)
  {
    $this->siteUrl = $siteUrl;
    $this->assetsUrl = $assetsUrl;
    $this->modUrl = $modUrl;
  }

  /** The URLs Classic used on this site */
  public static function forSite(): self
  {
    $plugin = plugins_url() . '/popup-by-supsystic/legacy/';
    return new self(get_bloginfo('wpurl') . '/', $plugin . 'assets/popup/', $plugin . 'modules/popup/');
  }

  public static function tableExists(string $table): bool
  {
    global $wpdb;
    return (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
  }

  /** User popups (not templates), switched on or off, decoded; id => popup */
  public function fetchPopups(array $ids = []): array
  {
    global $wpdb;
    $p = $wpdb->prefix;
    if (!self::tableExists($p . 'pps_popup')) {
      return [];
    }
    $sql = "SELECT * FROM {$p}pps_popup WHERE original_id <> 0";
    if ($ids) {
      $sql .= ' AND id IN (' . implode(',', array_map('intval', $ids)) . ')';
    }
    $rows = (array) $wpdb->get_results($sql . ' ORDER BY id', ARRAY_A);
    $out = [];
    foreach ($rows as $row) {
      $out[(int) $row['id']] = $this->withLists($this->decodeRow($row));
    }
    return $out;
  }

  /** Classic getById() adds the rows of its two side tables */
  public function withLists(array $popup): array
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $id = (int) $popup['id'];
    $popup['show_pages_list'] = self::tableExists($p . 'pps_popup_show_pages')
      ? (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$p}pps_popup_show_pages WHERE popup_id = %d", $id), ARRAY_A)
      : [];
    $popup['show_categories_list'] = self::tableExists($p . 'pps_popup_show_categories')
      ? (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$p}pps_popup_show_categories WHERE popup_id = %d", $id), ARRAY_A)
      : [];
    return $popup;
  }

  public function decodeRow(array $row, ?int $viewRand = null): array
  {
    foreach (['html', 'css'] as $field) {
      if (isset($row[$field]) && is_string($row[$field])) {
        $row[$field] = stripslashes($row[$field]);
      }
    }
    if (isset($row['params'])) {
      $raw = (string) $row['params'];
      $decoded = base64_decode($raw, true);
      $row['params'] = self::stripDeep(self::unserialize($decoded ? $decoded : $raw));
      if (is_array($row['params'])) {
        for ($i = 0; $i < 10; $i++) {
          $key = 'txt_' . $i;
          if (isset($row['params']['tpl'][$key]) && !empty($row['params']['tpl'][$key])) {
            $txt = base64_decode((string) $row['params']['tpl'][$key], true);
            if ($txt) {
              $row['params']['tpl'][$key] = stripslashes($txt);
            }
          }
        }
        if (!empty($row['params']['tpl']) && is_array($row['params']['tpl'])) {
          foreach (['sub_txt_subscriber_mail_from', 'sub_new_email', 'sub_txt_confirm_mail_from', 'reg_txt_subscriber_mail_from', 'reg_txt_confirm_mail_from', 'reg_new_email'] as $key) {
            if (isset($row['params']['tpl'][$key]) && $row['params']['tpl'][$key] == 'admin@mail.com') {
              // The address of Classic's own test server: the site's admin e-mail
              $row['params']['tpl'][$key] = get_bloginfo('admin_email');
            }
          }
        }
      }
    }
    if (empty($row['img_preview'])) {
      $row['img_preview'] = str_replace(' ', '-', strtolower(trim((string) ($row['label'] ?? '')))) . '.jpg';
    }
    $row['img_preview_url'] = $this->assetsUrl . 'img/preview/' . $row['img_preview'];
    $row['view_id'] = $row['id'] . '_' . ($viewRand ?? mt_rand(1, 999999));
    $row = $this->afterDbReplace($row);
    $typeId = isset($row['type_id']) ? (int) $row['type_id'] : 0;
    $row['type'] = self::TYPES[$typeId] ?? 'common';
    if (!is_array($row['params'] ?? null)) {
      // Classic wrote into the string params here (a PHP error); a broken params value is read as empty settings
      $row['params'] = [];
    }
    if (!isset($row['params']['tpl']['sub_fields'])) {
      $row['params']['tpl']['sub_fields'] = [
        'email' => ['label' => __('E-Mail', 'popup-by-supsystic'), 'html' => 'text', 'enb' => true, 'mandatory' => true, 'name' => 'email'],
        'name' => ['label' => __('Name', 'popup-by-supsystic'), 'html' => 'text', 'enb' => isset($row['params']['tpl']['enb_sub_name']) && $row['params']['tpl']['enb_sub_name'], 'name' => 'name'],
      ];
    } elseif (!empty($row['params']['tpl']['sub_fields']['name']['enb'])) {
      $row['params']['tpl']['enb_sub_name'] = 1;
    }
    if (!isset($row['params']['tpl']['reg_fields'])) {
      $row['params']['tpl']['reg_fields'] = [
        'name' => ['label' => __('Name', 'popup-by-supsystic'), 'html' => 'text', 'enb' => 1, 'name' => 'name'],
        'email' => ['label' => __('E-Mail', 'popup-by-supsystic'), 'html' => 'text', 'enb' => true, 'mandatory' => true, 'name' => 'email'],
      ];
    }
    if ($row['type'] === 'video' && !isset($row['params']['tpl']['video_type'])) {
      $row['params']['tpl']['video_type'] = 'other';
      foreach (['youtube', 'vimeo'] as $t) {
        if (isset($row['params']['tpl']['video_url']) && strpos((string) $row['params']['tpl']['video_url'], $t) !== false) {
          $row['params']['tpl']['video_type'] = $t;
          break;
        }
      }
    }
    return $row;
  }

  /** Classic utilsPps::unserialize(): repairs s:N lengths broken by a charset change; never creates objects */
  public static function unserialize($data)
  {
    $data = (string) $data;
    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- plain data only, no objects
    $value = @unserialize($data, ['allowed_classes' => false]);
    if ($value) {
      return $value;
    }
    $fixed = preg_replace_callback('/s:([0-9]+):\"(.*?)\";/', function ($m) {
      return 's:' . strlen($m[2]) . ':"' . $m[2] . '";';
    }, $data);
    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
    return @unserialize((string) $fixed, ['allowed_classes' => false]);
  }

  /** Classic _prepareParamsAfterDb(): stripslashes() on every value — numbers, booleans and null become strings */
  public static function stripDeep($value)
  {
    if (is_array($value)) {
      foreach ($value as $k => $v) {
        $value[$k] = self::stripDeep($v);
      }
      return $value;
    }
    return stripslashes(is_scalar($value) ? (string) $value : '');
  }

  /**
   * B178: CES 2.2.1 in Classic mode on WordPress 7.2 sent slashed request data to wp_kses_post(), and 7.2 no longer
   * removes the backslash before a quote inside tags. Every attribute of a saved tag came out wrapped in &quot; (as
   * read back here, after Classic's stripslashes): href="&quot;&#x5B;confirm_link&#x5D;&quot;" (the confirmation
   * link of the subscribe e-mail), target="&quot;_blank&quot;"; a link lost its protocol (href="//example.com/&quot;",
   * href="info@example.com&quot;"); a class or alt kept only its first word; style was dropped.
   * The tags with that mark get their attribute values back: the &quot; wrap goes, a cut link gets https: (mailto: for
   * an e-mail address, tel: for a phone number), [ ] of the [shortcode] tokens are plain again. What WordPress dropped
   * (style, the other words of a class) cannot come back. A tag changes only when every attribute in it has the mark
   * (a damaged value never has a space: the parser cut it there), only on WordPress 7.2+ where the damage could happen;
   * text outside tags never changes. Used on the copy the move makes; Classic's own rows stay as they are.
   */
  public static function repairKses72($value)
  {
    if (is_array($value)) {
      foreach ($value as $k => $v) {
        $value[$k] = self::repairKses72($v);
      }
      return $value;
    }
    if (!is_string($value) || strpos($value, '&quot;') === false || strpos($value, '<') === false) {
      return $value;
    }
    if (!version_compare((string) get_bloginfo('version'), '7.2-alpha', '>=')) {
      return $value;
    }
    $res = preg_replace_callback('/<([a-zA-Z][a-zA-Z0-9-]*)((?:\s+[a-zA-Z_:][-a-zA-Z0-9_:.]*="[^"<>]*")+)\s*(\/?)>/', function ($m) {
      preg_match_all('/\s+([a-zA-Z_:][-a-zA-Z0-9_:.]*)="([^"<>]*)"/', $m[2], $attrs, PREG_SET_ORDER);
      foreach ($attrs as $a) {
        if (!self::ksesDamaged(strtolower($a[1]), $a[2])) {
          return $m[0];
        }
      }
      $out = '<' . $m[1];
      foreach ($attrs as $a) {
        $out .= ' ' . $a[1] . '="' . self::ksesRepairValue(strtolower($a[1]), $a[2]) . '"';
      }
      return $out . ($m[3] !== '' ? ' /' : '') . '>';
    }, $value);
    return is_string($res) ? $res : $value;
  }

  const KSES_URL_ATTRS = ['href', 'src', 'action', 'cite', 'poster', 'formaction', 'background', 'data', 'longdesc', 'usemap'];

  /** An attribute value as WordPress 7.2 left it from a slashed one: no space, &quot; in front (or a cut link) */
  protected static function ksesDamaged(string $name, string $v): bool
  {
    if ($v === '' || preg_match('/\s/', $v)) {
      return false;
    }
    if (strncmp($v, '&quot;', 6) === 0) {
      return true;
    }
    return in_array($name, self::KSES_URL_ATTRS, true) && strlen($v) > 6 && substr($v, -6) === '&quot;';
  }

  protected static function ksesRepairValue(string $name, string $v): string
  {
    $open = strncmp($v, '&quot;', 6) === 0;
    if ($open) {
      $v = (string) substr($v, 6);
    }
    $close = strlen($v) >= 6 && substr($v, -6) === '&quot;';
    if ($close) {
      $v = (string) substr($v, 0, -6);
    }
    if (!$open && $close && in_array($name, self::KSES_URL_ATTRS, true)) {
      // the protocol went with the backslash: https: for //host, mailto: / tel: for an address or a number
      if (strncmp($v, '//', 2) === 0) {
        $v = 'https:' . $v;
      } elseif ($name === 'href' && preg_match('/^[^\s@\/:]+@[^\s@\/:]+\.[a-z]{2,}$/i', $v)) {
        $v = 'mailto:' . $v;
      } elseif ($name === 'href' && preg_match('/^\+?[0-9][0-9().-]{4,}$/', $v)) {
        $v = 'tel:' . $v;
      }
    }
    return str_ireplace(['&#x5B;', '&#x5D;'], ['[', ']'], $v);
  }

  /** Classic _afterDbReplace(): [PPS_*_URL] tokens and pre-2.0 asset URLs, on every string of the row */
  protected function afterDbReplace($data)
  {
    if (is_array($data)) {
      foreach ($data as $k => $v) {
        $data[$k] = $this->afterDbReplace($v);
      }
      return $data;
    }
    if ($data === null) {
      // str_replace() on a NULL column gave '' in Classic
      return '';
    }
    if (!is_string($data)) {
      return $data;
    }
    if ($this->replaceFrom === null) {
      $from = ['[PPS_MOD_URL]', $this->assetsUrl];
      $to = ['[PPS_ASSETS_URL]', $this->assetsUrl];
      $oldAssets = str_replace('/legacy/assets/', '/assets/', $this->assetsUrl);
      if ($oldAssets !== $this->assetsUrl && strpos($oldAssets, $this->siteUrl) === 0) {
        array_unshift($from, '[PPS_SITE_URL]' . substr($oldAssets, strlen($this->siteUrl)));
        array_unshift($to, $this->assetsUrl);
      }
      foreach (['PPS_MOD_URL' => $this->modUrl, 'PPS_SITE_URL' => $this->siteUrl, 'PPS_ASSETS_URL' => $this->assetsUrl, 'PPS_OLD_ASSETS_URL' => $this->assetsUrl] as $key => $url) {
        $from[] = '[' . $key . ']';
        $to[] = $url;
      }
      if ($oldAssets !== $this->assetsUrl) {
        $from[] = $oldAssets;
        $to[] = $this->assetsUrl;
      }
      $this->replaceFrom = $from;
      $this->replaceTo = $to;
    }
    return str_replace($this->replaceFrom, $this->replaceTo, $data);
  }
}
