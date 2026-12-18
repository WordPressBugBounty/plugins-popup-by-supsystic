<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * "Migrate to CES Design" (user, 2026-12-04): one popup moved from Classic Popup (settings.layout = classic, its
 * Classic template in ppsgen_options group classic / name layout) becomes, at the user's choice, a native CES popup:
 *  - in place: the same CES popup id (shortcodes, statistics, contacts, reports keep working);
 *  - content: rebuilt from standard CES builder elements by the 2.2.x converter (classic_import/converter.php, used
 *    through ClassicLayoutNativeConverterPpsgen below; its admin page stays off), written as the popup's elements;
 *  - its Classic subscribe form → a separate CES form (login / registration → CES login / sign-up forms); a newsletter
 *    service of the popup keeps getting the subscribers: the Classic destination settings stay with the form
 *    (ppsgen_options mod_slug form, group classic, name list) and the form submit sends them through the integrations
 *    layer first (filter ppsgen_form_submit_pre → ClassicLayoutNativeSubscribePpsgen, the Classic subscribe code);
 *  - settings: the popup's current CES settings; only the keys whose meaning differs between the Classic runtime and
 *    the CES engine are translated (nativeSettings()), the Classic-only keys are dropped;
 *  - old Classic entry points: ppsgen_classic_popup_alias[Classic id] = CES id (classic_import/alias.php answers the
 *    Classic links, hash and JS calls) and the CES front-end script opens a migrated popup from them whatever its
 *    trigger (settings.classic_native, added at render by ppsgen_popup_frontend_settings); [supsystic-show-popup id=N]
 *    puts it on the page whatever its page rules, as Classic did (shortcode() + footer());
 *  - undo ("Back to Classic design"): the Classic layout, settings, design and elements as they were are kept in
 *    ppsgen_options (group classic, name layout_backup) and written back byte for byte; the elements and the CES forms
 *    the migration made go (a form only while nothing else uses it).
 * Not migrated: A/B tests (CES PRO classic/ab: a base with variants or a variant) — CES has no A/B for its own popups.
 */
class ClassicLayoutNativePpsgen
{
  const GROUP = 'classic';
  const LAYOUT = 'layout';
  const BACKUP = 'layout_backup';
  /** CES popup id => Classic id of the migrated popups (autoloaded: the front end reads it on every page) */
  const MAP = 'ppsgen_classic_native';
  const ALIAS = 'ppsgen_classic_popup_alias';
  /** ppsgen_options name (mod_slug form, group classic) of a migrated form: its newsletter destination */
  const LIST_NAME = 'list';
  /** The result shown once in the editor after the reload (transient per user and popup) */
  const NOTE = 'ppsgen_cl_native_note_';
  /** Classic triggers CES knows by the same name */
  const SHOW_ON = ['page_load', 'click_on_page', 'click_on_element', 'scroll_window', 'on_exit', 'page_bottom', 'after_inactive', 'after_comment', 'after_checkout', 'link_follow', 'build_in_page', 'adblock_detected', 'visit_several_pages'];
  /** Classic newsletter destinations the integrations layer serves without CES PRO */
  const FREE_DEST = ['wordpress', 'mailchimp', 'mailpoet', 'jetpack', 'newsletter', 'aweber', 'supsystic'];

  /** @var array CES ids put on this page by Classic's [supsystic-show-popup] (their page rules do not apply) */
  protected static $footer = [];

  /** Hooked on init: the front end of migrated popups, the form submit, a deleted popup */
  public static function register(): void
  {
    add_filter('ppsgen_form_submit_pre', [__CLASS__, 'formSubmitPre'], 10, 4);
    add_action('ppsgen_popup_deleted', [__CLASS__, 'onDelete'], 20, 1);
    if (!self::map()) {
      return;
    }
    add_filter('ppsgen_popup_frontend_settings', [__CLASS__, 'frontendSettings'], 10, 2);
    // Before classic_import/alias.php (10), which keeps the answer of an earlier handler
    add_filter('pre_do_shortcode_tag', [__CLASS__, 'shortcode'], 9, 3);
    // Before the CES popups of the page (PopupModulePpsgen::renderPopupsAuto at 10): the one render of these popups
    add_action('wp_footer', [__CLASS__, 'footer'], 9);
  }

  /** @return array<int,int> CES id => Classic id */
  public static function map(): array
  {
    $map = get_option(self::MAP, []);
    return is_array($map) ? array_filter(array_map('intval', $map)) : [];
  }

  // ---- state -------------------------------------------------------------------------------------------------------

  protected static function optionRow(int $popupId, string $name): ?array
  {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare(
      "SELECT option_id, option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'popup' AND mod_obj_id = %d AND option_group = %s AND option_name = %s LIMIT 1",
      $popupId,
      self::GROUP,
      $name
    ), ARRAY_A);
    return $row ?: null;
  }

  /** The backup of a migrated popup (decoded), or null for every other popup */
  public static function backup(int $popupId): ?array
  {
    if ($popupId <= 0) {
      return null;
    }
    $row = self::optionRow($popupId, self::BACKUP);
    $data = $row ? json_decode((string) $row['option_value'], true) : null;
    return is_array($data) && isset($data['layout']) ? $data : null;
  }

  public static function isMigrated(int $popupId): bool
  {
    return self::backup($popupId) !== null;
  }

  protected static function popupRow(int $popupId): ?array
  {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $popupId), ARRAY_A);
    return $row ?: null;
  }

  /**
   * A/B tests of Classic PopUp PRO (moved by migrate.php, drawn by CES PRO classic/ab): 'variant' when this popup is a
   * variant, 'base' when another moved popup is a variant of it, '' otherwise
   */
  public static function abRole(int $popupId, array $layout): string
  {
    if ((int) ($layout['classic_ab_base'] ?? 0) > 0) {
      return 'variant';
    }
    $classicId = (int) ($layout['classic_id'] ?? 0);
    if ($classicId <= 0) {
      return '';
    }
    global $wpdb;
    $rows = (array) $wpdb->get_results($wpdb->prepare(
      "SELECT mod_obj_id, option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'popup' AND option_group = %s AND option_name IN (%s, %s) AND option_value LIKE %s",
      self::GROUP,
      self::LAYOUT,
      self::BACKUP,
      '%' . $wpdb->esc_like('classic_ab_base') . '%'
    ), ARRAY_A);
    foreach ($rows as $row) {
      if ((int) $row['mod_obj_id'] === $popupId) {
        continue;
      }
      $data = json_decode((string) $row['option_value'], true);
      // A backup keeps the variant's layout as its raw JSON
      if (is_array($data) && isset($data['layout']) && is_string($data['layout'])) {
        $data = json_decode($data['layout'], true);
      }
      if (is_array($data) && (int) ($data['classic_ab_base'] ?? 0) === $classicId) {
        return 'base';
      }
    }
    return '';
  }

  /** Can this popup be migrated now: ['ok' => bool, 'reason' => one line for the disabled button] */
  public static function check(int $popupId): array
  {
    $row = $popupId > 0 ? self::popupRow($popupId) : null;
    $settings = $row ? json_decode((string) $row['settings'], true) : null;
    if (!is_array($settings) || ($settings['layout'] ?? '') !== 'classic') {
      return ['ok' => false, 'reason' => __('This popup does not have the Classic Popup design.', 'popup-by-supsystic')];
    }
    $layoutRow = self::optionRow($popupId, self::LAYOUT);
    $layout = $layoutRow ? json_decode((string) $layoutRow['option_value'], true) : null;
    if (!is_array($layout)) {
      return ['ok' => false, 'reason' => __('The Classic Popup design of this popup was not found.', 'popup-by-supsystic')];
    }
    $ab = self::abRole($popupId, $layout);
    if ($ab !== '') {
      return [
        'ok' => false,
        'reason' => $ab === 'variant'
          ? __('A/B test variants cannot be migrated: CES has no A/B tests for its own popups.', 'popup-by-supsystic')
          : __('Popups with A/B test variants cannot be migrated: CES has no A/B tests for its own popups.', 'popup-by-supsystic'),
      ];
    }
    return ['ok' => true, 'reason' => ''];
  }

  // ---- migrate ------------------------------------------------------------------------------------------------------

  /** CES PRO is on (its features work, also with an expired licence: CES's "frozen" rule) */
  public static function proActive(): bool
  {
    return defined('PPSGEN_PRO_PLUGIN_DIR') && !(function_exists('ppsgen_pro_incompatible') && ppsgen_pro_incompatible());
  }

  protected static function popupModule()
  {
    $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
    return $frame ? $frame->getModule('popup') : null;
  }

  /** The 2.2.x converter with this site's settings (Media Library copies of plugin pictures, the classic-popup tag) */
  protected static function converter($popupModule, bool $classicFonts = false): ClassicLayoutNativeConverterPpsgen
  {
    // The 2.2.x move's model gives copyAsset() and the tag: its submodule is created without init(), so its admin
    // page and banner stay off (a second move of every popup would make duplicates)
    if (!$popupModule->getSubmod('classic_import')) {
      $popupModule->registerSubmodule('classic_import');
    }
    $import = $popupModule->getSubmod('classic_import');
    $importModel = $import ? $import->getModel() : null;
    require_once dirname(__DIR__) . '/classic_import/converter.php';
    require_once __DIR__ . '/native-converter.php';
    $cfMap = [];
    $cfState = get_option('ppsgen_cf_import', []);
    if (is_array($cfState) && !empty($cfState['forms']) && is_array($cfState['forms'])) {
      $cfMap = array_map('intval', $cfState['forms']);
    }
    return new ClassicLayoutNativeConverterPpsgen([
      // What the Classic render showed: Classic PRO's fonts and colours of the texts where its fonts module was on at the
      // move (model.php classic_fonts), or with CES PRO on
      'isPro' => $classicFonts || self::proActive(),
      'copyAsset' => $importModel ? [$importModel, 'copyAsset'] : null,
      'cfFormMap' => $cfMap,
      'tagId' => self::tagId(),
    ]);
  }

  protected static function tagId(): int
  {
    global $wpdb;
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_tags WHERE slug = %s", 'classic-popup'));
    if (!$id) {
      $now = current_time('mysql');
      if ($wpdb->insert("{$wpdb->prefix}ppsgen_contact_tags", ['slug' => 'classic-popup', 'order_index' => 0, 'created_at' => $now, 'updated_at' => $now])) {
        $id = (int) $wpdb->insert_id;
      }
    }
    return $id;
  }

  /**
   * Migrates one popup. Returns ['ok' => true, 'report' => [moved, skipped, pro], 'forms' => [ids]] or
   * ['ok' => false, 'message' => …]. Nothing is changed when it fails.
   */
  public static function migrate(int $popupId): array
  {
    $check = self::check($popupId);
    if (!$check['ok']) {
      return ['ok' => false, 'message' => $check['reason']];
    }
    $popupModule = self::popupModule();
    $classicLayout = $popupModule ? $popupModule->classicLayout() : null;
    if (!$popupModule || !$classicLayout) {
      return ['ok' => false, 'message' => __('The CES popup module is not available.', 'popup-by-supsystic')];
    }
    // The tables of CES contacts and forms: a site that never opened those CES pages may not have them yet (each
    // module creates its tables when it starts in wp-admin)
    foreach (['contact', 'form', 'template'] as $code) {
      $popupModule->getFrame()->getModule($code);
    }
    global $wpdb;
    $p = $wpdb->prefix;
    $row = self::popupRow($popupId);
    $layoutRow = self::optionRow($popupId, self::LAYOUT);
    $layout = json_decode((string) $layoutRow['option_value'], true);
    $settings = json_decode((string) $row['settings'], true);
    $classic = $classicLayout->getModel()->classicPopup(['id' => $popupId, 'name' => (string) $row['name'], 'settings' => $settings]);
    if (!$classic) {
      return ['ok' => false, 'message' => __('The Classic Popup design of this popup was not found.', 'popup-by-supsystic')];
    }
    $tpl = is_array($classic['params']['tpl'] ?? null) ? $classic['params']['tpl'] : [];
    $proActive = self::proActive();
    require_once __DIR__ . '/subscribe.php';
    try {
      $converter = self::converter($popupModule, !empty($classic['classic_fonts']));
      $converted = $converter->convert($classic);
    } catch (\Throwable $e) {
      return ['ok' => false, 'message' => __('The popup could not be rebuilt from CES elements.', 'popup-by-supsystic') . ' ' . $e->getMessage()];
    }
    $package = $converted['package'];
    $report = ['moved' => (array) $converted['moved'], 'skipped' => (array) $converted['skipped'], 'pro' => (array) $converted['pro']];
    $dest = !empty($tpl['enb_subscribe']) ? (string) ($tpl['sub_dest'] ?? 'wordpress') : '';
    $dest = $dest === '' && !empty($tpl['enb_subscribe']) ? 'wordpress' : $dest;
    // The converter's notes that no longer hold here
    $drop = [__('The registration tab: add a CES sign-up form to this popup if you need it', 'popup-by-supsystic')];
    if ($dest !== '') {
      $drop[] = sprintf(__('Sending subscribers to %s: they go to your CES contacts instead', 'popup-by-supsystic'), ucfirst($dest));
    }
    $report['skipped'] = array_values(array_diff($report['skipped'], $drop));

    // Settings: the current CES settings, translated where the Classic runtime read them differently
    $native = self::nativeSettings($settings, $layout, $report, $proActive);
    $packageSettings = json_decode((string) ($package['popup']['settings'] ?? '{}'), true);
    if (is_array($packageSettings) && trim((string) ($packageSettings['custom_css'] ?? '')) !== '') {
      $native['custom_css'] = trim(trim((string) ($native['custom_css'] ?? '')) . "\n" . self::fixLegacyAssets((string) $packageSettings['custom_css'], $converter));
    }
    // The template showed no close button (native-look.php read its render): the CES × stays hidden as well
    if (is_array($packageSettings) && (string) ($packageSettings['hide_close_btn'] ?? '') === '1') {
      $native['hide_close_btn'] = '1';
    }
    $design = self::layeredPosition((string) ($package['popup']['design'] ?? '{}'), $classic, $tpl, $report, $proActive);
    $design = self::smallScreens($design, $tpl);

    // Forms: the subscribe / login form of the package, the sign-up form of a login + registration popup
    $formPackages = [];
    if (!empty($package['form'])) {
      $formPackages['1'] = ['form' => $package['form'], 'form_fields' => $package['form_fields'] ?? [], 'contact_fields' => $package['contact_fields'] ?? [], 'kind' => (string) $converted['form']];
    }
    if (!empty($converter->extraForm)) {
      $formPackages['2'] = $converter->extraForm + ['kind' => 'signup'];
    }
    $listDest = null;
    foreach ($formPackages as $slot => $fp) {
      $formPackages[$slot]['form']['settings'] = self::formSettings((string) $fp['form']['settings'], (string) $fp['kind'], $tpl, $dest, $report, $proActive);
    }
    if ($dest !== '' && $dest !== 'wordpress' && isset($formPackages['1']) && $formPackages['1']['kind'] === 'subscribe') {
      $listDest = self::listDestination($dest, $tpl, $popupId, (int) $layout['classic_id'], $report, $proActive);
    }
    $report['moved'][] = __('Statistics: the same popup, its Classic history stays on the Stats tab', 'popup-by-supsystic');
    $report['moved'][] = __('Links, shortcodes and JS calls of the Classic popup', 'popup-by-supsystic');

    // ---- writing: backup first, then the forms, the elements, the popup; anything failing puts it all back
    $name = (string) $row['name'];
    $fieldsBefore = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$p}ppsgen_popup_fields WHERE popup_id = %d ORDER BY id", $popupId), ARRAY_A);
    $alias = get_option(self::ALIAS, []);
    $alias = is_array($alias) ? $alias : [];
    $classicId = (int) ($layout['classic_id'] ?? 0);
    $backup = [
      'v' => 1,
      'classic_id' => $classicId,
      'layout' => (string) $layoutRow['option_value'],
      'settings' => (string) $row['settings'],
      'design' => (string) $row['design'],
      'fields' => $fieldsBefore,
      'alias_before' => $classicId > 0 && array_key_exists($classicId, $alias) ? $alias[$classicId] : null,
      'forms' => [],
      'migrated_at' => current_time('mysql'),
      'migrated_by' => get_current_user_id(),
      'report' => $report,
    ];
    $created = [];
    $rollback = function () use ($popupId, &$created, $p, $wpdb) {
      foreach ($created as $formId) {
        $wpdb->delete("{$p}ppsgen_form_fields", ['form_id' => $formId]);
        $wpdb->delete("{$p}ppsgen_forms", ['id' => $formId]);
        $wpdb->delete("{$p}ppsgen_options", ['mod_slug' => 'form', 'mod_obj_id' => $formId, 'option_group' => self::GROUP, 'option_name' => self::LIST_NAME]);
      }
      $wpdb->delete("{$p}ppsgen_options", ['mod_slug' => 'popup', 'mod_obj_id' => $popupId, 'option_group' => self::GROUP, 'option_name' => self::BACKUP]);
    };
    if (!self::writeBackup($popupId, $backup)) {
      return ['ok' => false, 'message' => __('The backup of the Classic design could not be saved, nothing was changed.', 'popup-by-supsystic')];
    }
    $template = $popupModule->getFrame()->getModule('template');
    $formIds = [];
    foreach ($formPackages as $slot => $fp) {
      $installed = $template ? $template->getModel()->installTemplate(['form' => $fp['form'], 'form_fields' => $fp['form_fields'], 'contact_fields' => $fp['contact_fields']], self::formName($name, (string) $fp['kind'])) : false;
      $formId = is_array($installed) ? (int) ($installed['form_id'] ?? 0) : 0;
      if (!$formId) {
        $rollback();
        return ['ok' => false, 'message' => __('The CES form of the popup could not be created, nothing was changed.', 'popup-by-supsystic')];
      }
      $created[] = $formId;
      $formIds[$slot] = $formId;
    }
    if ($listDest && !empty($formIds['1'])) {
      $wpdb->insert("{$p}ppsgen_options", ['mod_slug' => 'form', 'mod_obj_id' => $formIds['1'], 'option_group' => self::GROUP, 'option_name' => self::LIST_NAME, 'option_value' => (string) wp_json_encode($listDest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }
    $backup['forms'] = array_values($formIds);
    self::writeBackup($popupId, $backup);
    // Elements: the package's rows in this popup (the form placeholders 1 / 2 → the new forms)
    $now = current_time('mysql');
    $wpdb->delete("{$p}ppsgen_popup_fields", ['popup_id' => $popupId]);
    foreach ($package['popup_fields'] ?? [] as $field) {
      $type = (string) ($field['type'] ?? '');
      $fs = json_decode((string) ($field['settings'] ?? '{}'), true);
      $fs = is_array($fs) ? $fs : [];
      // The form placeholders of the package (1, 2) → the new forms; a Contact Form form moved before keeps its CES id
      if ($type === 'form' && isset($formIds[(string) ($fs['form_id'] ?? '')])) {
        $fs['form_id'] = (string) $formIds[(string) $fs['form_id']];
      }
      $fs = self::actionTrigger($fs, (string) ($layout['type'] ?? ''), $tpl);
      $ok = $wpdb->insert("{$p}ppsgen_popup_fields", [
        'popup_id' => $popupId,
        'parent_key' => (string) ($field['parent_key'] ?? ''),
        'fkey' => (string) ($field['fkey'] ?? ''),
        'type' => $type,
        'settings' => (string) wp_json_encode($fs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        'order_index' => (string) ($field['order_index'] ?? '0'),
        'created_date' => $now,
        'updated_date' => $now,
      ]);
      if (!$ok) {
        $wpdb->delete("{$p}ppsgen_popup_fields", ['popup_id' => $popupId]);
        self::insertFields($fieldsBefore);
        $rollback();
        return ['ok' => false, 'message' => __('The CES elements of the popup could not be saved, nothing was changed.', 'popup-by-supsystic')];
      }
    }
    $settingsJson = wp_json_encode($native);
    if (!is_string($settingsJson) || $wpdb->update("{$p}ppsgen_popups", ['settings' => $settingsJson, 'design' => $design, 'updated_at' => $now], ['id' => $popupId]) === false) {
      $wpdb->delete("{$p}ppsgen_popup_fields", ['popup_id' => $popupId]);
      self::insertFields($fieldsBefore);
      $rollback();
      return ['ok' => false, 'message' => __('The popup could not be saved, nothing was changed.', 'popup-by-supsystic')];
    }
    // The Classic layout row goes (its copy is in the backup): the popup is a CES popup from now on
    $classicLayout->getModel()->deleteLayout($popupId);
    if ($classicId > 0) {
      $alias[$classicId] = $popupId;
      update_option(self::ALIAS, $alias, true);
    }
    $map = self::map();
    $map[$popupId] = $classicId;
    update_option(self::MAP, $map, true);
    do_action('ppsgen_classic_native_migrated', $popupId, $classicId, $backup['forms']);
    return ['ok' => true, 'report' => $report, 'forms' => $backup['forms']];
  }

  /**
   * Classic's layered position (9 places on the screen or next to a page element / the last click; where Classic PRO's
   * module was on at the move, turned on in the editor, or with CES PRO) → the CES popup position and "Place the popup"
   * of the design (Free). A notification bar is placed by the converter.
   */
  protected static function layeredPosition(string $json, array $classic, array $tpl, array &$report, bool $proActive): string
  {
    $design = json_decode($json, true);
    if (!is_array($design) || (int) ($classic['type_id'] ?? 1) === 10 || empty($tpl['enb_layered']) || (empty($classic['classic_layered']) && !$proActive)) {
      return $json;
    }
    $places = [
      'top_left' => 'top-left', 'top' => 'top-center', 'top_right' => 'top-right',
      'center_left' => 'center-left', 'center' => 'center', 'center_right' => 'center-right',
      'bottom_left' => 'bottom-left', 'bottom' => 'bottom-center', 'bottom_right' => 'bottom-right',
    ];
    $pos = (string) ($tpl['layered_pos'] ?? '') ?: 'top';
    if (isset($places[$pos])) {
      $design['popup_contaner_position'] = $places[$pos];
      $report['moved'][] = __('Position on the screen (layered popup)', 'popup-by-supsystic');
    }
    // "Next to another element" / "Next to the clicked element" → CES "Place the popup" (the position = the side)
    if (!empty($tpl['enb_layer_rel'])) {
      $selector = trim(wp_strip_all_tags((string) ($tpl['layer_rel_selectors'] ?? '')));
      if (!empty($tpl['enb_layer_rel_clk'])) {
        $design['popup_anchor'] = 'click';
        $report['moved'][] = __('The position next to the clicked element', 'popup-by-supsystic');
      } elseif ($selector !== '') {
        $design['popup_anchor'] = 'element';
        $design['popup_anchor_selector'] = substr($selector, 0, 500);
        $report['moved'][] = __('The position next to a page element', 'popup-by-supsystic');
      }
    }
    return (string) wp_json_encode($design, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  }

  /**
   * Classic's "Small screens" choice → the CES one (CES 2.3.0): "Scale the whole popup" (Classic default) keeps the
   * desktop layout and scales it down; "Fit the width only" stacks the columns as CES does by default
   */
  protected static function smallScreens(string $json, array $tpl): string
  {
    $design = json_decode($json, true);
    if (!is_array($design)) {
      return $json;
    }
    $design['small_screens'] = ($tpl['responsive_mode'] ?? 'def') === 'width_only' ? 'stack' : 'scale';
    return (string) wp_json_encode($design, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  }

  protected static function writeBackup(int $popupId, array $backup): bool
  {
    global $wpdb;
    $json = wp_json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($json)) {
      return false;
    }
    $table = "{$wpdb->prefix}ppsgen_options";
    $existing = self::optionRow($popupId, self::BACKUP);
    $ok = $existing
      ? $wpdb->update($table, ['option_value' => $json], ['option_id' => (int) $existing['option_id']])
      : $wpdb->insert($table, ['mod_slug' => 'popup', 'mod_obj_id' => $popupId, 'option_group' => self::GROUP, 'option_name' => self::BACKUP, 'option_value' => $json]);
    return $ok !== false;
  }

  /** Rows of ppsgen_popup_fields as they were (their own ids) */
  protected static function insertFields(array $rows): void
  {
    global $wpdb;
    foreach ($rows as $r) {
      if (is_array($r)) {
        $wpdb->insert("{$wpdb->prefix}ppsgen_popup_fields", $r);
      }
    }
  }

  protected static function formName(string $popupName, string $kind): string
  {
    $label = $kind === 'login' ? __('login form', 'popup-by-supsystic') : ($kind === 'signup' ? __('registration form', 'popup-by-supsystic') : __('form', 'popup-by-supsystic'));
    return ($popupName !== '' ? $popupName : __('Classic popup', 'popup-by-supsystic')) . ' — ' . $label;
  }

  /**
   * Plugin pictures the converter names by their Classic path (legacy/…, gone in 2.3.0) → the copies in
   * public/assets/classic/, through the Media Library like the rest
   */
  protected static function fixLegacyAssets(string $css, ClassicLayoutNativeConverterPpsgen $converter): string
  {
    $fixed = preg_replace_callback('#https?://[^"\'\s)]*?/popup-by-supsystic/legacy/modules/popup/img/assets/(close_btns|bullets|arrow)/([A-Za-z0-9_.-]+)#i', function ($m) use ($converter) {
      return esc_url_raw($converter->copyAsset(PPSGEN_PLUGIN_URL . 'public/assets/classic/img/' . strtolower($m[1]) . '/' . $m[2]));
    }, $css);
    return is_string($fixed) ? $fixed : $css;
  }

  /**
   * What counted as an action in Classic (until_make_action, "close after action", the statistics): a share button,
   * an age verification button. The CES front end counts clicks on .ppsgenPopupActionTrigger (the class goes on the
   * element's box, its meta after the underscore)
   */
  protected static function actionTrigger(array $fs, string $type, array $tpl): array
  {
    $ft = (string) ($fs['field_type'] ?? '');
    $class = trim((string) ($fs['class'] ?? ''));
    $add = '';
    if ($ft === 'icon' && strpos($class, 'ppsgen-cpi-sm') !== false) {
      $net = strtolower(preg_replace('/[^A-Za-z0-9]/', '', (string) ($fs['icon_title'] ?? '')));
      $add = 'ppsgenPopupActionTrigger ppsgenPopupActionTrigger_share_' . ($net !== '' ? $net : 'sm');
    } elseif ($ft === 'button' && $type === 'age_verify' && ($fs['button_type'] ?? '') !== '') {
      $add = 'ppsgenPopupActionTrigger ppsgenPopupActionTrigger_age_verify';
    }
    if ($add !== '' && strpos($class, 'ppsgenPopupActionTrigger') === false) {
      $fs['class'] = trim($class . ' ' . $add);
    }
    return $fs;
  }

  /**
   * CES settings of the migrated popup: its current settings (the user may have changed When & where after the move),
   * with the keys the Classic runtime / rules.php read in their Classic meaning translated, the Classic-only keys
   * dropped. Notes about what works differently go to $report.
   */
  public static function nativeSettings(array $s, array $layout, array &$report, bool $proActive): array
  {
    require_once __DIR__ . '/rules.php';
    $tpl = is_array($layout['tpl'] ?? null) ? $layout['tpl'] : [];
    $type = (string) ($layout['type'] ?? 'common');
    $classicWhere = ClassicLayoutRulesPpsgen::usesClassicWhere($s);
    $classicUrl = ClassicLayoutRulesPpsgen::usesClassicUrl($s);
    $out = $s;
    if ($classicWhere && !ClassicLayoutRulesPpsgen::shownByClassicColumn($layout)) {
      // Classic showed it on no page (show_pages column 0): only on the chosen pages, none chosen
      $out['show_pages'] = 'show_on_pages';
      foreach (['show_pages_list', 'not_show_pages_list', 'show_categories_list', 'not_show_categories_list', 'show_targets', 'hide_targets'] as $key) {
        unset($out[$key]);
      }
      $out['show_pages_list'] = [];
    }
    foreach (['layout', 'classic_where_sig', 'classic_url_sig', 'groups', 'show_in_admin_area', 'close_on_after_action_enb_close_btn', 'classic_native'] as $key) {
      unset($out[$key]);
    }
    $moved = function (string $what) use (&$report) {
      $report['moved'][] = $what;
    };
    $skip = function (string $what) use (&$report) {
      $report['skipped'][] = $what;
    };
    $pro = function (string $what) use (&$report, $proActive) {
      if ($proActive) {
        $report['moved'][] = $what;
      } else {
        $report['pro'][] = $what;
      }
    };
    // Trigger: the same names and delays (seconds, 0 = none) in both
    $showOn = (string) ($s['show_on'] ?? 'page_load');
    if (!in_array($showOn, self::SHOW_ON, true)) {
      $out['show_on'] = 'page_load';
      /* translators: %s: Classic trigger code */
      $skip(sprintf(__('Trigger "%s": the popup now opens when the page loads', 'popup-by-supsystic'), $showOn));
    } else {
      $moved(__('Trigger and delays', 'popup-by-supsystic'));
    }
    if ($showOn === 'on_exit') {
      $skip(__('Exit intent opens the popup when the mouse leaves the page (desktop); Classic PRO also asked on phones before leaving', 'popup-by-supsystic'));
    }
    // Closing: the CES Free editor stored the PRO rules as pro_after_action / pro_after_time (mapping.php strips it)
    $close = (string) preg_replace('/^pro_/', '', (string) ($s['close_on'] ?? 'user_close'));
    $close = in_array($close, ['user_close', 'overlay_click', 'after_action', 'after_time'], true) ? $close : 'user_close';
    $out['close_on'] = $close;
    if ($close === 'after_action') {
      $pro(__('Closing after the visitor subscribes or acts in the popup', 'popup-by-supsystic'));
    } elseif ($close === 'after_time') {
      $pro(__('Closing after a time', 'popup-by-supsystic'));
      $skip(__('The countdown text of "close after a time": CES closes the popup without it', 'popup-by-supsystic'));
    }
    // The × : Classic hid it with the template's "no close button", and Classic PRO while "close after action" is on
    // (not for age verification) unless kept. The CES value of hide_close_btn meant nothing to the Classic runtime
    // (the editor's default switch is on), so it is set here
    $hideX = (string) ($tpl['close_btn'] ?? '') === 'none'
      || ($close === 'after_action' && $proActive && $type !== 'age_verify' && empty($s['close_on_after_action_enb_close_btn']));
    $out['hide_close_btn'] = $hideX ? '1' : '0';
    $moved(__('Close button and closing rules', 'popup-by-supsystic'));
    // Who sees it
    $showTo = (string) ($s['show_to'] ?? 'everyone');
    if ($showTo === 'until_email_confirm') {
      $out['show_to'] = 'until_submit_ppsgen';
      $pro(__('Audience "until the subscribe form is sent" (Classic: until the e-mail is confirmed)', 'popup-by-supsystic'));
    } elseif (!in_array($showTo, ['everyone', 'first_time_visit', 'count_times', 'until_make_action', 'until_submit_ppsgen'], true)) {
      $out['show_to'] = 'everyone';
      /* translators: %s: Classic audience code */
      $skip(sprintf(__('Audience "%s": the popup now shows to everyone', 'popup-by-supsystic'), $showTo));
    }
    $moved(__('Who sees it and how often (visitors who already saw or closed the Classic popup are remembered)', 'popup-by-supsystic'));
    // Where: the same pages and categories; CES's own rules from now on
    $moved(__('Where it shows (pages, categories, post types, devices, countries, languages, roles, IPs, URL, dates)', 'popup-by-supsystic'));
    if ($classicWhere && !in_array((string) ($s['show_pages'] ?? 'all'), ['', 'all'], true)) {
      $skip(__('Pages and categories follow the CES rules now: they also apply on archive and list pages (Classic decided them on single posts and the home page only)', 'popup-by-supsystic'));
    }
    if ($classicWhere && (!empty($s['show_date']) || !empty($s['show_days_enb']))) {
      $skip(__('Dates and days of the week use the site\'s time zone (Classic used UTC)', 'popup-by-supsystic'));
    }
    if (!empty($s['show_time'])) {
      $skip(__('The time of day is checked by the site\'s clock (Classic used the visitor\'s clock)', 'popup-by-supsystic'));
    }
    if (!empty($s['hide_for_devices_action']) && !empty($s['hide_for_devices'])) {
      $skip(__('Devices are told apart by the screen width (Classic read the browser name)', 'popup-by-supsystic'));
    }
    if (!empty($s['hide_for_ips_action']) && trim((string) ($s['hide_for_ips'] ?? '')) !== '') {
      $skip(__('IP addresses are compared with the visitor\'s direct address (Classic also read proxy headers)', 'popup-by-supsystic'));
    }
    // URL rule: Classic matched the pattern as a case-insensitive regular expression on the full address; CES takes a
    // delimited expression as one, so the pattern gets the delimiters (it is matched on the address without the domain)
    $url = trim((string) (is_scalar($s['hide_preg_url'] ?? null) ? $s['hide_preg_url'] : ''));
    if ($classicUrl && $url !== '' && !empty($s['hide_preg_url_action'])) {
      if (@preg_match($url, '') === false && !preg_match('/[,\r\n]/', $url)) {
        $out['hide_preg_url'] = '~' . str_replace('~', '\~', $url) . '~i';
      }
      $skip(__('The URL rule is matched on the page address without the domain', 'popup-by-supsystic'));
    }
    if (!empty($s['groups'])) {
      $skip(__('Popup groups (carousel): CES has none, the popup shows on its own', 'popup-by-supsystic'));
    }
    if (!empty($s['show_in_admin_area'])) {
      $skip(__('Showing in the WordPress admin area: CES popups show on the site only', 'popup-by-supsystic'));
    }
    return $out;
  }

  /** The translated placeholders of Classic e-mails for the CES ones */
  protected static function emailText(string $text, bool $withName): string
  {
    $data = __('E-mail', 'popup-by-supsystic') . ': [email]' . ($withName ? '<br />' . __('Name', 'popup-by-supsystic') . ': [first_name]' : '');
    return strtr($text, [
      '[sitename]' => '[website_name]',
      '[siteurl]' => '[website_url]',
      '[confirm_link]' => '[activation_link]',
      '[user_email]' => '[email]',
      '[user_name]' => '[first_name]',
      '[subscriber_data]' => $data,
      '[subscribe_url]' => '',
    ]);
  }

  /** The CES form's settings from the Classic popup: messages, redirects, confirmation and notification e-mails, role */
  protected static function formSettings(string $json, string $kind, array $tpl, string $dest, array &$report, bool $proActive): string
  {
    $fs = json_decode($json, true);
    if (!is_array($fs)) {
      return $json;
    }
    $withName = !empty($tpl['enb_sub_name']) || !empty($tpl['sub_fields']['name']['enb']);
    $pref = $kind === 'signup' ? 'reg' : 'sub';
    if ($kind === 'subscribe') {
      $internal = $dest === 'wordpress';
      $ignore = !empty($tpl['sub_ignore_confirm']) || (!empty($tpl['sub_dsbl_dbl_opt_id']) && $dest === 'mailchimp');
      $requireConfirm = !$ignore && (class_exists('ClassicLayoutSubscribePpsgen') ? !empty(ClassicLayoutSubscribePpsgen::DEST_REQUIRE_CONFIRM[$dest]) : $internal);
      // The CES contact is confirmed by CES only for the WordPress destination; a service sends its own confirmation
      $fs['contact_email_confirmation'] = $internal && !$ignore ? '1' : '0';
      $message = $requireConfirm ? (string) ($tpl['sub_txt_confirm_sent'] ?? __('Confirmation link was sent to your email address. Check your email!', 'popup-by-supsystic')) : (string) ($tpl['sub_txt_success'] ?? __('Thank you for subscribing!', 'popup-by-supsystic'));
      if (trim(wp_strip_all_tags($message)) !== '') {
        $fs['html_success_msg'] = '<p style="text-align:center;">' . wp_kses_post($message) . '</p>';
      }
      if ($internal && !$ignore) {
        $subject = trim((string) ($tpl['sub_txt_confirm_mail_subject'] ?? ''));
        $body = trim((string) ($tpl['sub_txt_confirm_mail_message'] ?? ''));
        $fs['contact_email_confirmation_subject'] = self::emailText($subject !== '' ? $subject : __('Confirm subscription on [sitename]', 'popup-by-supsystic'), $withName);
        $fs['html_contact_email_confirmation_text'] = self::emailText($body !== '' ? $body : __('You subscribed on site <a href="[siteurl]">[sitename]</a>. Follow <a href="[confirm_link]">this link</a> to complete your subscription. If you did not subscribe here - just ignore this message.', 'popup-by-supsystic'), $withName);
        $report['moved'][] = __('Confirmation e-mail of new subscribers (its text)', 'popup-by-supsystic');
      }
      if ($internal) {
        $report['skipped'][] = __('New subscribers do not become WordPress users any more (CES keeps them as contacts); the e-mail with their login and password is not sent', 'popup-by-supsystic');
      }
      if (!empty($tpl['sub_redirect_email_exists'])) {
        $report['skipped'][] = __('The redirect for an e-mail that is already subscribed', 'popup-by-supsystic');
      }
    } elseif ($kind === 'signup') {
      $role = (string) ($tpl['reg_wp_create_user_role'] ?? '');
      $roles = class_exists('ClassicLayoutSubscribePpsgen') ? ClassicLayoutSubscribePpsgen::availableUserRoles() : [];
      $fs['regform_role'] = $role !== '' && isset($roles[$role]) ? $role : 'subscriber';
      if (!empty($tpl['reg_redirect_url'])) {
        $fs['redirect_link'] = esc_url_raw((string) $tpl['reg_redirect_url']);
      }
      $fs['contact_handle_signup'] = '1';
      $report['skipped'][] = __('Registration: CES asks for a username and a password; Classic\'s own registration fields and its confirmation e-mail are not used', 'popup-by-supsystic');
    } elseif ($kind === 'login') {
      $report['skipped'][] = __('Login: CES signs in with the e-mail address (Classic also took the username)', 'popup-by-supsystic');
    }
    // The site owner's "new subscriber / new user" e-mail (Classic: the admin e-mail unless the field was emptied)
    if ($kind === 'subscribe' || $kind === 'signup') {
      $to = !array_key_exists($pref . '_new_email', $tpl) ? (string) get_bloginfo('admin_email') : trim((string) $tpl[$pref . '_new_email']);
      $fs['send_admin'] = $to !== '' ? '1' : '0';
      if ($to !== '') {
        $fs['send_admin_email'] = $to;
        $subject = trim((string) ($tpl[$pref . '_new_subject'] ?? ''));
        $body = trim((string) ($tpl[$pref . '_new_message'] ?? ''));
        $fs['send_admin_subject'] = self::emailText($subject !== '' ? $subject : __('New Subscriber on %s', 'popup-by-supsystic'), $withName);
        $fs['send_admin_subject'] = str_replace('%s', '[website_name]', $fs['send_admin_subject']);
        $default = $kind === 'signup'
          ? __('You have new user registration on your site <a href="[siteurl]">[sitename]</a>, here us user information:<br />[subscriber_data]', 'popup-by-supsystic')
          : __('You have new subscriber on your site <a href="[siteurl]">[sitename]</a>, here is subscriber information:<br />[subscriber_data]', 'popup-by-supsystic');
        $fs['html_send_admin_text'] = self::emailText($body !== '' ? $body : $default, $withName);
        $report['moved'][] = __('The site owner\'s e-mail about new subscribers', 'popup-by-supsystic');
      }
    }
    return (string) wp_json_encode($fs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  }

  /**
   * The newsletter destination kept with the CES form: the Classic sub_* settings the integrations layer maps
   * (fromClassic / the Classic subscribe code), the popup and its Classic id
   */
  protected static function listDestination(string $dest, array $tpl, int $popupId, int $classicId, array &$report, bool $proActive): array
  {
    $keep = [];
    foreach ($tpl as $k => $v) {
      if (strpos((string) $k, 'sub_') === 0 || in_array($k, ['enb_sub_name', 'enb_subscribe'], true)) {
        $keep[$k] = $v;
      }
    }
    $label = $dest;
    if (class_exists('PpsgenListProviders')) {
      $provider = PpsgenListProviders::get($dest);
      $label = $provider ? $provider->label() : ucfirst($dest);
    }
    /* translators: %s: newsletter service */
    $what = sprintf(__('New subscribers keep going to %s (the same list and settings)', 'popup-by-supsystic'), $label);
    $canonical = class_exists('PpsgenListProviders') ? PpsgenListProviders::canonicalKey($dest) : strtolower($dest);
    if (in_array($canonical, self::FREE_DEST, true) || $proActive) {
      $report['moved'][] = $what;
    } else {
      $report['pro'][] = $what;
    }
    return ['v' => 1, 'dest' => $dest, 'tpl' => $keep, 'popup_id' => $popupId, 'classic_id' => $classicId];
  }

  // ---- undo -----------------------------------------------------------------------------------------------------------

  /** A CES form the migration made is used elsewhere: another popup's element, a post, a widget, or it has submissions */
  public static function formInUse(int $formId, int $exceptPopupId): bool
  {
    global $wpdb;
    $p = $wpdb->prefix;
    if ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}ppsgen_popup_fields WHERE type = 'form' AND popup_id <> %d AND (settings LIKE %s OR settings LIKE %s)", $exceptPopupId, '%"form_id":"' . $formId . '"%', '%"form_id":' . $formId . ',%'))) {
      return true;
    }
    if ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}ppsgen_form_submits WHERE form_id = %d", $formId))) {
      return true;
    }
    $like = '%' . $wpdb->esc_like('ces-form') . '%';
    $texts = (array) $wpdb->get_col($wpdb->prepare("SELECT post_content FROM {$p}posts WHERE post_type <> 'revision' AND post_content LIKE %s", $like));
    $texts = array_merge($texts, (array) $wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$p}postmeta WHERE meta_key = '_elementor_data' AND meta_value LIKE %s", $like)));
    $texts = array_merge($texts, (array) $wpdb->get_col($wpdb->prepare("SELECT option_value FROM {$p}options WHERE option_name LIKE %s AND option_value LIKE %s", 'widget_%', $like)));
    $re = '/supsystic[-\/]ces-form[^\]>]*?(?:\bid|formId|form_id)\W{1,4}' . $formId . '(?!\d)/i';
    foreach ($texts as $text) {
      if (preg_match($re, (string) $text)) {
        return true;
      }
    }
    return false;
  }

  /**
   * "Back to Classic design": the popup as it was before the migration, byte for byte (layout row, settings, design,
   * elements); the CES forms of the migration go unless used elsewhere. Returns ['ok', 'kept' => [form ids], 'message']
   */
  public static function undo(int $popupId): array
  {
    $backup = self::backup($popupId);
    $row = $backup ? self::popupRow($popupId) : null;
    if (!$backup || !$row) {
      return ['ok' => false, 'message' => __('This popup has no Classic design to go back to.', 'popup-by-supsystic')];
    }
    global $wpdb;
    $p = $wpdb->prefix;
    $layoutRaw = (string) $backup['layout'];
    if (!is_array(json_decode($layoutRaw, true))) {
      return ['ok' => false, 'message' => __('The saved Classic design of this popup is damaged.', 'popup-by-supsystic')];
    }
    // Elements back as they were (a moved popup has none of its own)
    $wpdb->delete("{$p}ppsgen_popup_fields", ['popup_id' => $popupId]);
    self::insertFields((array) ($backup['fields'] ?? []));
    // Settings and design byte for byte; name and on/off stay as they are now
    if ($wpdb->update("{$p}ppsgen_popups", ['settings' => (string) $backup['settings'], 'design' => (string) $backup['design']], ['id' => $popupId]) === false) {
      return ['ok' => false, 'message' => __('The popup could not be saved.', 'popup-by-supsystic')];
    }
    // The Classic layout row with its stored value as it was
    $table = "{$p}ppsgen_options";
    $existing = self::optionRow($popupId, self::LAYOUT);
    if ($existing) {
      $wpdb->update($table, ['option_value' => $layoutRaw], ['option_id' => (int) $existing['option_id']]);
    } else {
      $wpdb->insert($table, ['mod_slug' => 'popup', 'mod_obj_id' => $popupId, 'option_group' => self::GROUP, 'option_name' => self::LAYOUT, 'option_value' => $layoutRaw]);
    }
    // The CES forms of the migration
    $kept = [];
    foreach (array_map('intval', (array) ($backup['forms'] ?? [])) as $formId) {
      if ($formId <= 0) {
        continue;
      }
      if (self::formInUse($formId, $popupId)) {
        $kept[] = $formId;
        continue;
      }
      $wpdb->delete("{$p}ppsgen_form_fields", ['form_id' => $formId]);
      $wpdb->delete("{$p}ppsgen_forms", ['id' => $formId]);
      $wpdb->delete($table, ['mod_slug' => 'form', 'mod_obj_id' => $formId]);
    }
    // Links and shortcodes of the Classic id: back to the Classic runtime (or to what answered them before)
    $classicId = (int) ($backup['classic_id'] ?? 0);
    $alias = get_option(self::ALIAS, []);
    $alias = is_array($alias) ? $alias : [];
    if ($classicId > 0) {
      if ($backup['alias_before'] === null) {
        unset($alias[$classicId]);
      } else {
        $alias[$classicId] = $backup['alias_before'];
      }
      update_option(self::ALIAS, $alias, true);
    }
    $map = self::map();
    unset($map[$popupId]);
    update_option(self::MAP, $map, true);
    $wpdb->delete($table, ['mod_slug' => 'popup', 'mod_obj_id' => $popupId, 'option_group' => self::GROUP, 'option_name' => self::BACKUP]);
    do_action('ppsgen_classic_native_undone', $popupId, $classicId, $kept);
    return ['ok' => true, 'kept' => $kept];
  }

  /** ppsgen_popup_deleted: the backup, the map and the alias entry of a migrated popup go with it */
  public static function onDelete($popupId): void
  {
    $popupId = (int) $popupId;
    $map = self::map();
    if ($popupId <= 0 || !isset($map[$popupId])) {
      return;
    }
    $classicId = (int) $map[$popupId];
    $backup = self::backup($popupId);
    unset($map[$popupId]);
    update_option(self::MAP, $map, true);
    $alias = get_option(self::ALIAS, []);
    if ($classicId > 0 && is_array($alias) && (int) ($alias[$classicId] ?? 0) === $popupId) {
      if ($backup && $backup['alias_before'] !== null) {
        $alias[$classicId] = $backup['alias_before'];
      } else {
        unset($alias[$classicId]);
      }
      update_option(self::ALIAS, $alias, true);
    }
    global $wpdb;
    $wpdb->delete("{$wpdb->prefix}ppsgen_options", ['mod_slug' => 'popup', 'mod_obj_id' => $popupId, 'option_group' => self::GROUP, 'option_name' => self::BACKUP]);
  }

  // ---- the result shown after the reload ----------------------------------------------------------------------------

  public static function rememberNote(int $popupId, array $note): void
  {
    set_transient(self::NOTE . get_current_user_id() . '_' . $popupId, $note, 15 * MINUTE_IN_SECONDS);
  }

  /** The note of the last migrate / undo of this popup by this user, once */
  public static function takeNote(int $popupId): ?array
  {
    $key = self::NOTE . get_current_user_id() . '_' . $popupId;
    $note = get_transient($key);
    if (!is_array($note)) {
      return null;
    }
    delete_transient($key);
    return $note;
  }

  // ---- front end ------------------------------------------------------------------------------------------------------

  /** ppsgen_popup_frontend_settings: the Classic id of a migrated popup for the CES front-end script */
  public static function frontendSettings($settings, $popupId = 0)
  {
    $map = self::map();
    if (is_array($settings) && !empty($map[(int) $popupId])) {
      $settings['classic_native'] = (int) $map[(int) $popupId];
    }
    return $settings;
  }

  /**
   * pre_do_shortcode_tag: Classic's [supsystic-show-popup id=N] of a migrated popup puts it on this page whatever its
   * page rules (as Classic did) and prints its link target; with load=1 nothing. The other Classic shortcodes are
   * answered by classic_import/alias.php ([supsystic-popup] → the CES popup by its rules, [supsystic-popup-content] →
   * built into the page).
   */
  public static function shortcode($out, $tag, $attr)
  {
    if ($out !== false || $tag !== 'supsystic-show-popup') {
      return $out;
    }
    $attr = is_array($attr) ? $attr : [];
    $classicId = isset($attr['id']) ? (int) $attr['id'] : 0;
    if (!$classicId && isset($attr[0]) && preg_match('/id=(\d+)/', (string) $attr[0], $m)) {
      $classicId = (int) $m[1];
    }
    $cesId = $classicId > 0 ? (int) array_search($classicId, self::map(), true) : 0;
    if ($cesId <= 0) {
      return $out;
    }
    self::$footer[$cesId] = true;
    return !empty($attr['load']) ? '' : '#supsystic-ces-popup-' . $cesId;
  }

  /** wp_footer (9): the popups of Classic shortcodes on this page, before the page's own CES popups */
  public static function footer(): void
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: the Elementor editor canvas
    if (!self::$footer || is_admin() || isset($_GET['elementor-preview'])) {
      return;
    }
    $popupModule = self::popupModule();
    if (!$popupModule) {
      return;
    }
    $helper = $popupModule->getFrame()->core('helper');
    foreach (array_keys(self::$footer) as $cesId) {
      $html = $popupModule->getView()->renderPopupView(['id' => (int) $cesId, 'skip_where' => 1]);
      // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the CES popup markup, through the same kses as renderPopupsAuto
      echo $helper->wpKses((string) $html);
    }
    self::$footer = [];
  }

  // ---- the subscribe form of a migrated popup -------------------------------------------------------------------------

  /** The destination kept with a CES form, or null */
  public static function formList(int $formId): ?array
  {
    if ($formId <= 0) {
      return null;
    }
    global $wpdb;
    $raw = $wpdb->get_var($wpdb->prepare(
      "SELECT option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'form' AND mod_obj_id = %d AND option_group = %s AND option_name = %s LIMIT 1",
      $formId,
      self::GROUP,
      self::LIST_NAME
    ));
    $data = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($data) && !empty($data['dest']) ? $data : null;
  }

  /**
   * ppsgen_form_submit_pre (form controllers, before CES saves the submission): a migrated subscribe form sends the
   * subscriber to the popup's newsletter service first, as Classic did; the service's error stops the submit and shows
   * under the e-mail field (nothing is saved, like Classic). null = go on.
   */
  public static function formSubmitPre($pre, $formId = 0, $fields = [], $formType = '')
  {
    if ($pre !== null || $formType !== 'create_contact' || !is_array($fields)) {
      return $pre;
    }
    $list = self::formList((int) $formId);
    if (!$list) {
      return $pre;
    }
    try {
      require_once __DIR__ . '/subscribe.php';
      require_once __DIR__ . '/native-subscribe.php';
      $result = (new ClassicLayoutNativeSubscribePpsgen(null, null))->send($list, $fields);
    } catch (\Throwable $e) {
      $result = ['ok' => false, 'message' => __('Something goes wrong', 'popup-by-supsystic'), 'field' => 'email'];
    }
    if (!empty($result['ok'])) {
      return $pre;
    }
    return new \WP_Error((string) ($result['field'] ?: 'email'), esc_html((string) $result['message']));
  }
}
