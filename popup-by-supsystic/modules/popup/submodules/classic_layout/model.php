<?php

if (!defined('ABSPATH')) {
  exit();
}

require_once __DIR__ . '/mapping.php';

/**
 * Storage of a popup moved from Classic Popup: the CES popup row (name, settings with layout = classic, active) plus
 * the Classic template data in ppsgen_options (mod_slug popup, obj id = CES popup id, group classic, name layout):
 *   classic_id   the Classic popup id (cookies pps_show_<id>, links #ppsShowPopUp_<id>, JS ppsShowPopup(<id>))
 *   label, original_id, type_id, type, img_preview, html, css, tpl, opts_attrs
 *   main         Classic params.main at the move (keys the CES editor does not edit keep these values)
 * LONGTEXT, so the 64 KB limit of the popup settings column does not apply, and the CES editor never rewrites it.
 */
class ClassicLayoutSubmoduleModelPpsgen extends BaseModelPpsgen
{
  const GROUP = 'classic';
  const NAME = 'layout';
  /** Copies of a moved popup made in CES get a runtime id above every Classic id */
  const COPY_ID_BASE = 1000000;

  /** @var array */
  protected $cache = [];

  public function getLayout(int $popupId): ?array
  {
    if (!array_key_exists($popupId, $this->cache)) {
      global $wpdb;
      $raw = $wpdb->get_var($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'popup' AND mod_obj_id = %d AND option_group = %s AND option_name = %s LIMIT 1",
        $popupId,
        self::GROUP,
        self::NAME
      ));
      $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
      $this->cache[$popupId] = is_array($data) ? $data : null;
    }
    return $this->cache[$popupId];
  }

  public function saveLayout(int $popupId, array $data): bool
  {
    global $wpdb;
    $json = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($json)) {
      return false;
    }
    $table = "{$wpdb->prefix}ppsgen_options";
    $where = ['mod_slug' => 'popup', 'mod_obj_id' => $popupId, 'option_group' => self::GROUP, 'option_name' => self::NAME];
    $exists = $wpdb->get_var($wpdb->prepare("SELECT option_id FROM {$table} WHERE mod_slug = 'popup' AND mod_obj_id = %d AND option_group = %s AND option_name = %s LIMIT 1", $popupId, self::GROUP, self::NAME));
    $ok = $exists ? $wpdb->update($table, ['option_value' => $json], ['option_id' => (int) $exists]) : $wpdb->insert($table, $where + ['option_value' => $json]);
    unset($this->cache[$popupId]);
    return $ok !== false;
  }

  public function deleteLayout(int $popupId): void
  {
    global $wpdb;
    $wpdb->delete("{$wpdb->prefix}ppsgen_options", ['mod_slug' => 'popup', 'mod_obj_id' => $popupId, 'option_group' => self::GROUP, 'option_name' => self::NAME]);
    unset($this->cache[$popupId]);
  }

  /** The id the Classic runtime knows this popup by */
  public function runtimeId(int $popupId, array $layout): int
  {
    $id = (int) ($layout['classic_id'] ?? 0);
    return $id > 0 ? $id : self::COPY_ID_BASE + $popupId;
  }

  /** CES popup id for an id the Classic runtime sent (Classic id, or a copy's runtime id) */
  public function popupIdByRuntimeId(int $runtimeId): int
  {
    if ($runtimeId > self::COPY_ID_BASE) {
      return $runtimeId - self::COPY_ID_BASE;
    }
    $moved = get_option('ppsgen_classic_layout_map', []);
    if (is_array($moved) && !empty($moved[$runtimeId])) {
      return (int) $moved[$runtimeId];
    }
    $alias = get_option('ppsgen_classic_popup_alias', []);
    if (is_array($alias) && !empty($alias[$runtimeId])) {
      return (int) $alias[$runtimeId];
    }
    global $wpdb;
    // Moved popups store their Classic id in the layout JSON
    $like = '%' . $wpdb->esc_like('"classic_id":' . $runtimeId . ',') . '%';
    return (int) $wpdb->get_var($wpdb->prepare(
      "SELECT mod_obj_id FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'popup' AND option_group = %s AND option_name = %s AND option_value LIKE %s LIMIT 1",
      self::GROUP,
      self::NAME,
      $like
    ));
  }

  /**
   * The Classic popup array the renderer and the runtime use, from the CES popup (settings already decoded)
   * @param array $popup CES popup row with decoded settings
   */
  public function classicPopup(array $popup): ?array
  {
    $popupId = (int) $popup['id'];
    $layout = $this->getLayout($popupId);
    if (!$layout) {
      return null;
    }
    $id = $this->runtimeId($popupId, $layout);
    $settings = is_array($popup['settings'] ?? null) ? $popup['settings'] : [];
    return [
      'id' => $id,
      'label' => (string) ($layout['label'] ?? $popup['name'] ?? ''),
      'active' => 1,
      'original_id' => (int) ($layout['original_id'] ?? 0),
      'type_id' => (int) ($layout['type_id'] ?? 1),
      'type' => (string) ($layout['type'] ?? 'common'),
      'img_preview' => (string) ($layout['img_preview'] ?? ''),
      'html' => (string) ($layout['html'] ?? ''),
      'css' => (string) ($layout['css'] ?? ''),
      'params' => [
        'main' => ClassicLayoutMappingPpsgen::mainFromSettings($settings, is_array($layout['main'] ?? null) ? $layout['main'] : []),
        'tpl' => is_array($layout['tpl'] ?? null) ? $layout['tpl'] : [],
        'opts_attrs' => is_array($layout['opts_attrs'] ?? null) ? $layout['opts_attrs'] : [],
      ],
      'view_id' => $id . '_' . mt_rand(1, 999999),
      'ces_id' => $popupId,
      'classic_fonts' => in_array('fonts', (array) ($layout['classic_pro_on'] ?? []), true),
      'classic_layered' => in_array('layered_popup', (array) ($layout['classic_pro_on'] ?? []), true),
    ];
  }

  /**
   * A CES popup made from a Classic popup (already decoded: params with base64/slashes/URL tokens resolved).
   * Returns the new CES popup id. The copy is created switched off; the caller switches it on.
   */
  public function createFromClassic(array $classic, string $assetsUrl): int
  {
    global $wpdb;
    $main = is_array($classic['params']['main'] ?? null) ? $classic['params']['main'] : [];
    $settings = ClassicLayoutMappingPpsgen::settingsFromMain($main, (array) ($classic['show_pages_list'] ?? []), (array) ($classic['show_categories_list'] ?? []));
    // Classic chose the pages by the row's columns, not by params.main (rules.php classicShowPagesColumn)
    $cols = [];
    foreach (['show_pages', 'show_on'] as $col) {
      if (isset($classic[$col]) && is_numeric($classic[$col])) {
        $cols[$col] = (int) $classic[$col];
      }
    }
    if (isset($cols['show_pages']) && ($cols['show_pages'] < 1 || $cols['show_pages'] > 5) && (int) ($classic['ab_id'] ?? 0) <= 0) {
      // Classic showed it on no page: only on the chosen pages, none chosen (the CES editor shows it so). Not an A/B
      // variant: Classic swapped it in for its base popup whatever its own column
      $settings['show_pages'] = 'show_on_pages';
      $settings['show_pages_list'] = [];
      $settings['not_show_pages_list'] = [];
      $settings['show_categories_list'] = [];
      $settings['not_show_categories_list'] = [];
    }
    // While the "where" settings stay as moved, Classic's page semantics apply (rules.php)
    require_once __DIR__ . '/rules.php';
    $settings['classic_where_sig'] = ClassicLayoutRulesPpsgen::whereSignature($settings);
    $settings['classic_url_sig'] = ClassicLayoutRulesPpsgen::urlSignature($settings);
    $now = current_time('mysql');
    $ok = $wpdb->insert("{$wpdb->prefix}ppsgen_popups", [
      'name' => (string) ($classic['label'] ?? ''),
      'settings' => wp_json_encode($settings),
      'design' => wp_json_encode(['show_overlay' => 0]),
      'active' => 0,
      'created_at' => $now,
      'updated_at' => $now,
    ]);
    if (!$ok) {
      return 0;
    }
    $popupId = (int) $wpdb->insert_id;
    ppsgen_reset_new_object('popup', $popupId);
    $tpl = is_array($classic['params']['tpl'] ?? null) ? $classic['params']['tpl'] : [];
    $this->saveLayout($popupId, [
      'classic_id' => (int) ($classic['id'] ?? 0),
      'label' => (string) ($classic['label'] ?? ''),
      'original_id' => (int) ($classic['original_id'] ?? 0),
      'type_id' => (int) ($classic['type_id'] ?? 1),
      'type' => (string) ($classic['type'] ?? 'common'),
      'img_preview' => (string) ($classic['img_preview'] ?? ''),
      'html' => self::moveAssetUrls((string) ($classic['html'] ?? ''), $assetsUrl),
      'css' => self::moveAssetUrls((string) ($classic['css'] ?? ''), $assetsUrl),
      'tpl' => self::moveAssetUrlsDeep($tpl, $assetsUrl),
      'opts_attrs' => is_array($classic['params']['opts_attrs'] ?? null) ? $classic['params']['opts_attrs'] : [],
      'main' => $main,
      'classic_cols' => $cols,
      // Classic PRO modules that were on (licence working): their look stays with or without CES PRO — fonts and text
      // colours (render.php), the layered position (module.php)
      'classic_pro_on' => self::classicProModulesOn(),
    ]);
    return $popupId;
  }

  /**
   * The Classic PopUp PRO modules switched on on this site, of those that shape the popup's look (Classic's module
   * table: PRO modules are on while the PRO licence works; an expired licence switched them off)
   */
  public static function classicProModulesOn(): array
  {
    static $on = null;
    if ($on === null) {
      global $wpdb;
      $table = $wpdb->prefix . 'pps_modules';
      $suppress = $wpdb->suppress_errors(true);
      $on = [];
      if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Classic's own table, read once per request
        $on = array_values(array_map('strval', (array) $wpdb->get_col("SELECT code FROM {$table} WHERE active = 1 AND code IN ('fonts', 'layered_popup')")));
      }
      $wpdb->suppress_errors($suppress);
    }
    return $on;
  }

  /** Classic plugin URLs of template pictures → the copies in public/assets/classic/ (legacy/ goes away) */
  public static function moveAssetUrls(string $text, string $assetsUrl): string
  {
    if ($text === '') {
      return $text;
    }
    $moved = preg_replace(
      [
        '#https?://[^"\'\s)]*?/popup-by-supsystic/(?:legacy/)?assets/popup/img/assets/#i',
        '#https?://[^"\'\s)]*?/popup-by-supsystic/(?:legacy/)?modules/popup/img/assets/(close_btns|bullets|arrow)/#i',
        '#https?://[^"\'\s)]*?/popup-by-supsystic/(?:legacy/)?modules/sm/img/#i',
      ],
      [$assetsUrl . 'img/assets/', $assetsUrl . 'img/$1/', $assetsUrl . 'img/sm/'],
      $text
    );
    // Never lose the text: on any regex failure keep it as it was
    return is_string($moved) ? self::demoUploads($moved, $assetsUrl) : $text;
  }

  /**
   * Classic's template "HTML 2 Columns" (34) shows a picture of the Supsystic demo site
   * ([PPS_SITE_URL]wp-content/uploads/2015/11/rain-girl…), missing on every other site (broken in Classic too). When
   * the site has no such upload and the plugin ships the picture (or a smaller size of it), the plugin's copy is used.
   */
  protected static function demoUploads(string $text, string $assetsUrl): string
  {
    if (stripos($text, '/wp-content/uploads/') === false) {
      return $text;
    }
    $assetsDir = (defined('PPSGEN_PLUGIN_DIR') ? PPSGEN_PLUGIN_DIR : dirname(__DIR__, 4) . '/') . 'public/assets/classic/img/assets/';
    $uploads = function_exists('wp_upload_dir') ? wp_upload_dir(null, false) : [];
    $baseDir = is_array($uploads) && !empty($uploads['basedir']) ? rtrim((string) $uploads['basedir'], '/\\') . '/' : '';
    $fixed = preg_replace_callback('#https?://[^"\'\s)]*?/wp-content/uploads/(\d{4}/\d{2})/([A-Za-z0-9._-]+?)(-\d+x\d+)?\.(jpe?g|png|gif)#i', function ($m) use ($assetsDir, $assetsUrl, $baseDir) {
      $file = $m[2] . ($m[3] ?? '') . '.' . $m[4];
      if ($baseDir !== '' && is_file($baseDir . $m[1] . '/' . $file)) {
        return $m[0];
      }
      if (is_file($assetsDir . $file)) {
        return $assetsUrl . 'img/assets/' . $file;
      }
      // The full-size picture is not shipped: its smaller size is
      $sizes = glob($assetsDir . $m[2] . '-*x*.' . $m[4]);
      return $sizes ? $assetsUrl . 'img/assets/' . basename($sizes[0]) : $m[0];
    }, $text);
    return is_string($fixed) ? $fixed : $text;
  }

  public static function moveAssetUrlsDeep($value, string $assetsUrl)
  {
    if (is_array($value)) {
      foreach ($value as $k => $v) {
        $value[$k] = self::moveAssetUrlsDeep($v, $assetsUrl);
      }
      return $value;
    }
    return is_string($value) ? self::moveAssetUrls($value, $assetsUrl) : $value;
  }
}
