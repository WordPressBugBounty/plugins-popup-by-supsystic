<?php

if (!defined('ABSPATH')) {
  exit();
}

require_once __DIR__ . '/editor.php';

/**
 * "Classic layout" panel of the CES popup editor (Content and Design tabs of a popup moved from Classic Popup) and
 * the preview page it shows. The panel goes through the editor page's wpKses like every tab, so it uses plain form
 * markup only; the script (assets/js/backend.classic-editor.js) adds the text editors, code editors, colour and media
 * pickers, the fields editor and the preview.
 */
class ClassicLayoutSubmoduleViewPpsgen extends BaseViewPpsgen
{
  /** @var ClassicLayoutEditorPpsgen */
  protected $editor;

  public function editor(): ClassicLayoutEditorPpsgen
  {
    if (!$this->editor) {
      $this->editor = new ClassicLayoutEditorPpsgen($this->getModule());
    }
    return $this->editor;
  }

  // ---- hooks (registered by the submodule's registerEditor()) -------------------------------------------------------

  /** 'popup.edit.template_html' at priority 0: a moved popup gets the panel, every other popup passes through */
  public function filterEditTemplate($options)
  {
    return ClassicLayoutEditorPpsgen::isClassicPopup($options) ? $this->renderPanel($options, 'template') : $options;
  }

  /** 'popup.edit.design_html' at priority 0 */
  public function filterEditDesign($options)
  {
    return ClassicLayoutEditorPpsgen::isClassicPopup($options) ? $this->renderPanel($options, 'design') : $options;
  }

  /** The popup the editor page is opening when it is a moved popup: [row, layout] or null */
  protected function editedClassicPopup(): ?array
  {
    if ($this->getFrame()->isPluginAdminPage() !== 'popup_edit' || !current_user_can('manage_options')) {
      return null;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which popup the page shows
    $popupId = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
    $popupModule = $popupId ? $this->getFrame()->getModule('popup') : null;
    $row = $popupModule ? $popupModule->getModel()->getPopupById($popupId) : null;
    if (empty($row)) {
      return null;
    }
    $row['settings'] = $popupModule->getModel()->_prepareValueFromStore($row['settings'], 'json');
    if (!ClassicLayoutEditorPpsgen::isClassicPopup($row)) {
      return null;
    }
    $layout = $this->getModel()->getLayout($popupId);
    return $layout ? [$row, $layout] : null;
  }

  /** admin_enqueue_scripts (after the editor's own assets): the panel's styles, script and data */
  public function enqueueEditorAssets(): void
  {
    $found = $this->editedClassicPopup();
    if (!$found) {
      return;
    }
    [$row, $layout] = $found;
    $base = PPSGEN_MODULES_URL . 'popup/submodules/classic_layout/assets/';
    $ver = static function (string $rel): string {
      return PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/' . $rel);
    };
    wp_enqueue_media();
    wp_enqueue_editor();
    $codeHtml = wp_enqueue_code_editor(['type' => 'text/html']);
    $codeCss = wp_enqueue_code_editor(['type' => 'text/css']);
    $component = $this->getFrame()->core('component');
    if ($component && method_exists($component, 'loadColorPicker')) {
      $component->loadColorPicker();
    } else {
      wp_enqueue_style('wp-color-picker');
      wp_enqueue_script('wp-color-picker');
    }
    $deps = ['jquery', 'wp-color-picker', 'editor'];
    foreach (['ppsgen-wp-color-picker-alpha', 'ppsgen-backend-popup-edit', 'ppsgen-backend-popupext-custom-code-edit', 'wp-theme-plugin-editor'] as $handle) {
      if (wp_script_is($handle, 'registered')) {
        $deps[] = $handle;
      }
    }
    wp_enqueue_style('ppsgen-classic-editor', $base . 'css/backend.classic-editor.css', ['wp-color-picker'], $ver('css/backend.classic-editor.css'));
    wp_enqueue_script('ppsgen-classic-editor', $base . 'js/backend.classic-editor.js', $deps, $ver('js/backend.classic-editor.js'), ['in_footer' => true]);
    $tpl = is_array($layout['tpl'] ?? null) ? $layout['tpl'] : [];
    $attach = [];
    foreach (['sub_attach_confirm', 'sub_attach_subscriber', 'sub_attach_new_message'] as $k) {
      $attach['tpl.' . $k] = array_values(array_filter(array_map(static function ($v) {
        return is_scalar($v) ? (string) $v : '';
      }, is_array($tpl[$k] ?? null) ? $tpl[$k] : []), 'strlen'));
    }
    $isPro = ClassicLayoutEditorPpsgen::isPro();
    $config = [
      'popupId' => (int) $row['id'],
      'ajaxUrl' => admin_url('admin-ajax.php'),
      'nonce' => wp_create_nonce('ppsgenAjaxNonce'),
      'isPro' => $isPro,
      'unfiltered' => ClassicLayoutEditorPpsgen::canUnfiltered(),
      'codeEditor' => ['html' => $codeHtml ?: null, 'css' => $codeCss ?: null],
      'fields' => [
        'tpl.sub_fields' => ['items' => ClassicLayoutEditorPpsgen::fieldsForScript($tpl['sub_fields'] ?? []), 'types' => ClassicLayoutEditorPpsgen::subFieldTypes()],
        'tpl.reg_fields' => ['items' => ClassicLayoutEditorPpsgen::fieldsForScript($tpl['reg_fields'] ?? []), 'types' => ClassicLayoutEditorPpsgen::regFieldTypes()],
      ],
      'presets' => ClassicLayoutEditorPpsgen::presets(),
      'attach' => $attach,
      'devices' => [
        'desktop' => ['label' => __('Desktop', 'popup-by-supsystic'), 'width' => 1280, 'height' => 800],
        'tablet' => ['label' => __('Tablet', 'popup-by-supsystic'), 'width' => 820, 'height' => 1000],
        'phone' => ['label' => __('Phone', 'popup-by-supsystic'), 'width' => 390, 'height' => 780],
      ],
      'i18n' => [
        'preview' => __('Preview', 'popup-by-supsystic'),
        'refresh' => __('Refresh', 'popup-by-supsystic'),
        'loading' => __('Updating the preview…', 'popup-by-supsystic'),
        'unsaved' => __('Preview of unsaved changes', 'popup-by-supsystic'),
        'saveFailed' => __('The Classic design of the popup was not saved.', 'popup-by-supsystic'),
        'chooseImage' => __('Choose an image', 'popup-by-supsystic'),
        'chooseFile' => __('Choose a file', 'popup-by-supsystic'),
        'use' => __('Use', 'popup-by-supsystic'),
        'addField' => __('Add a field', 'popup-by-supsystic'),
        'addAttach' => __('Add a file', 'popup-by-supsystic'),
        'remove' => __('Remove', 'popup-by-supsystic'),
        'up' => __('Move up', 'popup-by-supsystic'),
        'down' => __('Move down', 'popup-by-supsystic'),
        'on' => __('On', 'popup-by-supsystic'),
        'required' => __('Required', 'popup-by-supsystic'),
        'label' => __('Label', 'popup-by-supsystic'),
        'name' => __('Name', 'popup-by-supsystic'),
        'type' => __('Type', 'popup-by-supsystic'),
        'value' => __('Value', 'popup-by-supsystic'),
        'preset' => __('Fill with', 'popup-by-supsystic'),
        'options' => __('Options (one per line: value or value|label)', 'popup-by-supsystic'),
        'newFieldName' => __('Name of the new field (letters, digits, _ and -)', 'popup-by-supsystic'),
        'badFieldName' => __('This name is taken or has characters that are not allowed.', 'popup-by-supsystic'),
        'emailAlways' => __('The e-mail field is always on and required.', 'popup-by-supsystic'),
        'proFields' => __('Adding fields, field types, values and presets need CES PRO.', 'popup-by-supsystic'),
      ],
    ];
    wp_add_inline_script('ppsgen-classic-editor', 'window.ppsgenClassicEditor = ' . wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';', 'before');
  }

  /**
   * The panel of one tab (template = Content, design = Design) for a moved popup
   * @param array $options the popup the editor page opened (settings and design decoded)
   */
  public function renderPanel(array $options, string $tab): string
  {
    $popupId = (int) ($options['id'] ?? $options['obj_id'] ?? 0);
    $layout = $popupId ? $this->getModel()->getLayout($popupId) : null;
    $layout = $layout ? ClassicLayoutEditorPpsgen::effectiveLayout($layout) : null;
    $html = '<div class="ppsgenClassicEd" data-cl-tab="' . esc_attr($tab) . '">';
    if ($tab === 'template') {
      // The element builder's script binds its drag-and-drop to this box; there are no elements here
      $html .= '<div class="ppsgenCfbFieldsWrapper ppsgenClassicEdStub" hidden></div>';
    } else {
      // The colour palettes recolour CES design fields, which this popup does not use: their box is taken
      $html .= '<div class="ppsgenPalettes ppsgenClassicEdStub" hidden></div>';
    }
    $html .= '<div class="ppsgenClassicEdNotice"><span class="dashicons dashicons-info-outline"></span><div class="ppsgenClassicEdNoticeText">'
      . esc_html__('This popup was moved from Classic Popup and keeps its original design. Edit its texts and look here; when and where it shows is set in the When & where tab.', 'popup-by-supsystic')
      . '</div>' . ($layout ? $this->nativeButton($popupId) : '') . '</div>';
    if ($tab === 'template') {
      $html .= $this->nativeNote($popupId);
    }
    if (!$layout) {
      $html .= '<div class="ppsgenClassicEdNote ppsgenClassicEdNoteError">' . esc_html__('The Classic Popup design of this popup was not found.', 'popup-by-supsystic') . '</div>';
      return $html . $this->designKeeper($options, $tab) . '</div>';
    }
    $isPro = ClassicLayoutEditorPpsgen::isPro();
    $unfiltered = ClassicLayoutEditorPpsgen::canUnfiltered();
    $html .= '<div class="ppsgenClassicEdLayout"><div class="ppsgenClassicEdForm">';
    foreach ($this->editor()->sections($layout, $isPro) as $section) {
      if ($section['tab'] !== $tab) {
        continue;
      }
      $html .= $this->renderSection($section, $layout, $unfiltered);
    }
    $html .= '</div><div class="ppsgenClassicEdSide"><div class="ppsgenClassicEdPreviewSlot" data-cl-preview-slot="' . esc_attr($tab) . '"></div></div></div>';
    $html .= $this->designKeeper($options, $tab);
    return $html . '</div>';
  }

  /**
   * The CES design of a moved popup has no inputs here: hidden copies keep it as it is when the editor page is saved
   */
  protected function designKeeper(array $options, string $tab): string
  {
    if ($tab !== 'design' || !is_array($options['design'] ?? null)) {
      return '';
    }
    $html = '';
    $walk = function (array $data, string $name) use (&$walk, &$html) {
      foreach ($data as $k => $v) {
        $n = $name . '[' . $k . ']';
        if (is_array($v)) {
          $walk($v, $n);
        } elseif (is_scalar($v) || $v === null) {
          $html .= '<input type="hidden" name="' . esc_attr($n) . '" value="' . esc_attr((string) $v) . '">';
        }
      }
    };
    $walk($options['design'], 'data[popup][design]');
    return $html;
  }

  // ---- "Migrate to CES Design" (native.php) -------------------------------------------------------------------------

  /** The button on the right of the panel's notice (disabled with its reason for A/B popups) */
  protected function nativeButton(int $popupId): string
  {
    if ($popupId <= 0 || !current_user_can('manage_options')) {
      return '';
    }
    require_once __DIR__ . '/native.php';
    $check = ClassicLayoutNativePpsgen::check($popupId);
    $html = '<div class="ppsgenClassicNativeAction">';
    $html .= '<button type="button" class="ppsgenBtnPrimary ppsgenClassicNativeBtn" data-cl-native="migrate"' . ($check['ok'] ? '' : ' disabled title="' . esc_attr($check['reason']) . '"') . '>'
      . '<span class="dashicons dashicons-randomize"></span>' . esc_html__('Migrate to CES Design', 'popup-by-supsystic') . '</button>';
    if (!$check['ok']) {
      $html .= '<span class="ppsgenClassicNativeWhy">' . esc_html($check['reason']) . '</span>';
    }
    return $html . '</div>';
  }

  /** The panel of a moved popup, once after "Back to Classic design" (or a migration that did not go through) */
  protected function nativeNote(int $popupId): string
  {
    require_once __DIR__ . '/native.php';
    $note = $popupId > 0 ? ClassicLayoutNativePpsgen::takeNote($popupId) : null;
    if (!$note || ($note['kind'] ?? '') !== 'undone') {
      return '';
    }
    $html = '<div class="ppsgenClassicNativeResult ppsgenClassicNativeResultUndone"><span class="dashicons dashicons-yes-alt"></span><div><strong>'
      . esc_html__('The Classic design is back.', 'popup-by-supsystic') . '</strong> '
      . esc_html__('The popup looks and works exactly as before the migration.', 'popup-by-supsystic');
    if (!empty($note['kept'])) {
      $html .= '<br>' . esc_html(sprintf(
        /* translators: %s: form ids */
        _n('The CES form #%s made by the migration was kept: it has submissions or is used elsewhere.', 'The CES forms #%s made by the migration were kept: they have submissions or are used elsewhere.', count($note['kept']), 'popup-by-supsystic'),
        implode(', #', array_map('intval', $note['kept']))
      ));
    }
    return $html . '</div></div>';
  }

  /** @var bool filterNativeTemplate() is asking the rest of the chain */
  protected static $nativeInside = false;

  /**
   * 'popup.edit.template_html' at -100: a popup migrated to the CES design gets "Back to Classic design" above its
   * element builder (and once the result of the migration). The filter is applied with applyFiltersOnce (the first
   * callback that changes the value wins), so this one asks the rest of the chain for the builder and adds to it.
   * Every other popup passes through untouched.
   */
  public function filterNativeTemplate($options)
  {
    $popupId = is_array($options) ? (int) ($options['id'] ?? $options['obj_id'] ?? 0) : 0;
    if (self::$nativeInside || $popupId <= 0 || ClassicLayoutEditorPpsgen::isClassicPopup($options) || !current_user_can('manage_options')) {
      return $options;
    }
    require_once __DIR__ . '/native.php';
    $backup = ClassicLayoutNativePpsgen::backup($popupId);
    if (!$backup) {
      return $options;
    }
    self::$nativeInside = true;
    try {
      $html = $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('popup.edit.template_html', $options);
    } finally {
      self::$nativeInside = false;
    }
    return $this->nativeBar($popupId, $backup) . (is_string($html) ? $html : '');
  }

  protected function nativeBar(int $popupId, array $backup): string
  {
    $date = (string) ($backup['migrated_at'] ?? '');
    $ts = $date !== '' ? strtotime($date) : false;
    $html = '<div class="ppsgenClassicNative">';
    $html .= '<div class="ppsgenClassicNativeBar"><span class="dashicons dashicons-info-outline"></span><div class="ppsgenClassicNativeText">';
    $html .= $ts
      /* translators: %s: date */
      ? esc_html(sprintf(__('This popup was migrated from its Classic Popup design to CES elements on %s. You can go back to the Classic design at any time.', 'popup-by-supsystic'), date_i18n(get_option('date_format') ?: 'Y-m-d', $ts)))
      : esc_html__('This popup was migrated from its Classic Popup design to CES elements. You can go back to the Classic design at any time.', 'popup-by-supsystic');
    $html .= '</div><div class="ppsgenClassicNativeAction"><button type="button" class="ppsgenBtnSecondary ppsgenClassicNativeBtn" data-cl-native="undo"><span class="dashicons dashicons-undo"></span>'
      . esc_html__('Back to Classic design', 'popup-by-supsystic') . '</button></div></div>';
    $note = ClassicLayoutNativePpsgen::takeNote($popupId);
    if ($note && ($note['kind'] ?? '') === 'migrated') {
      $html .= $this->nativeResult(is_array($note['report'] ?? null) ? $note['report'] : []);
    }
    return $html . '</div>';
  }

  /** The result of a migration: what moved, what is not possible or works differently, what needs CES PRO */
  protected function nativeResult(array $report): string
  {
    $lists = [
      'skipped' => [__('Not possible or works differently', 'popup-by-supsystic'), true],
      'pro' => [__('Works with CES PRO only', 'popup-by-supsystic'), true],
      'moved' => [__('Moved', 'popup-by-supsystic'), false],
    ];
    $html = '<div class="ppsgenClassicNativeResult"><span class="dashicons dashicons-yes-alt"></span><div><strong>'
      . esc_html__('The popup now has the CES design.', 'popup-by-supsystic') . '</strong> '
      . esc_html__('Check how it looks in the preview; its triggers, rules, statistics and subscribers stay as they were.', 'popup-by-supsystic');
    $html .= '<div class="ppsgenClassicNativeLists">';
    foreach ($lists as $key => [$title, $open]) {
      $items = array_values(array_unique(array_filter(array_map('strval', (array) ($report[$key] ?? [])), 'strlen')));
      if (!$items) {
        continue;
      }
      $html .= '<details class="ppsgenClassicNativeList ppsgenClassicNativeList-' . esc_attr($key) . '"' . ($open ? ' open' : '') . '><summary>' . esc_html($title) . ' (' . count($items) . ')</summary><ul>';
      foreach ($items as $item) {
        $html .= '<li>' . esc_html($item) . '</li>';
      }
      $html .= '</ul></details>';
    }
    return $html . '</div></div></div>';
  }

  /** admin_enqueue_scripts (21): the button's script and styles on the edit page of a moved or migrated popup */
  public function enqueueNativeAssets(): void
  {
    if ($this->getFrame()->isPluginAdminPage() !== 'popup_edit' || !current_user_can('manage_options')) {
      return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which popup the page shows
    $popupId = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
    if ($popupId <= 0) {
      return;
    }
    require_once __DIR__ . '/native.php';
    $migrated = ClassicLayoutNativePpsgen::isMigrated($popupId);
    if (!$migrated && !$this->editedClassicPopup()) {
      return;
    }
    $base = PPSGEN_MODULES_URL . 'popup/submodules/classic_layout/assets/';
    $ver = static function (string $rel): string {
      return PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/' . $rel);
    };
    wp_enqueue_style('ppsgen-classic-native', $base . 'css/backend.classic-native.css', [], $ver('css/backend.classic-native.css'));
    wp_enqueue_script('ppsgen-classic-native', $base . 'js/backend.classic-native.js', ['jquery'], $ver('js/backend.classic-native.js'), ['in_footer' => true]);
    $config = [
      'popupId' => $popupId,
      'ajaxUrl' => admin_url('admin-ajax.php'),
      'nonce' => wp_create_nonce('ppsgenAjaxNonce'),
      'i18n' => [
        'migrateTitle' => __('Migrate this popup to the CES design?', 'popup-by-supsystic'),
        'migrateText' => [
          __('The popup is rebuilt from standard CES elements, so you can edit it in the normal CES editor. Its subscribe form becomes a separate CES form.', 'popup-by-supsystic'),
          __('It keeps its triggers, display rules, statistics, subscribers and newsletter service. Its look may differ a little from the Classic design.', 'popup-by-supsystic'),
          __('You can undo it at any time with "Back to Classic design".', 'popup-by-supsystic'),
        ],
        'migrateOk' => __('Migrate to CES Design', 'popup-by-supsystic'),
        'undoTitle' => __('Go back to the Classic design?', 'popup-by-supsystic'),
        'undoText' => [
          __('The popup gets its Classic design and settings back exactly as they were before the migration.', 'popup-by-supsystic'),
          __('The CES elements made by the migration and the changes made to them since are removed. Its CES form is deleted too, unless it has submissions or is used elsewhere.', 'popup-by-supsystic'),
          __('You can migrate it again later.', 'popup-by-supsystic'),
        ],
        'undoOk' => __('Back to Classic design', 'popup-by-supsystic'),
        'unsaved' => __('This page has unsaved changes: save them first, the popup is migrated as it is saved.', 'popup-by-supsystic'),
        'cancel' => __('Cancel', 'popup-by-supsystic'),
        'working' => __('Working…', 'popup-by-supsystic'),
        'failed' => __('It did not work. Please reload the page and try again.', 'popup-by-supsystic'),
      ],
    ];
    wp_add_inline_script('ppsgen-classic-native', 'window.ppsgenClassicNative = ' . wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';', 'before');
  }

  protected function renderSection(array $section, array $layout, bool $unfiltered): string
  {
    $open = in_array($section['id'], ['size', 'backgrounds', 'texts', 'video', 'iframe', 'pdf', 'facebook'], true);
    $html = '<details class="ppsgenClassicEdSection" data-cl-section="' . esc_attr($section['id']) . '"' . ($open ? ' open' : '') . '>';
    $html .= '<summary class="ppsgenClassicEdSummary">' . esc_html($section['title']);
    // The PRO mark only as an offer: never while CES PRO runs
    if (!empty($section['pro']) && !ClassicLayoutEditorPpsgen::isPro()) {
      $html .= ' <span class="ppsgenClassicEdPro">PRO</span>';
    }
    $html .= '</summary><div class="ppsgenClassicEdRows">';
    if ($section['id'] === 'code' && !$unfiltered) {
      $html .= '<div class="ppsgenClassicEdNote">' . esc_html__('Only users who may post unfiltered HTML can change the code of a popup. You can read it here.', 'popup-by-supsystic') . '</div>';
    }
    if ($section['id'] === 'code') {
      $html .= '<div class="ppsgenClassicEdNote">' . esc_html__('[placeholders] such as [txt_0], [label] or [sub_fields_html] take the settings of this panel; keep them in the code.', 'popup-by-supsystic') . '</div>';
    }
    foreach ($section['rows'] as $def) {
      $html .= $this->renderRow($def, $layout, $unfiltered);
    }
    return $html . '</div></details>';
  }

  protected function renderRow(array $def, array $layout, bool $unfiltered): string
  {
    $classes = ['ppsgenComponentRow', 'ppsgenClassicEdRow'];
    if (!empty($def['sub'])) {
      $classes[] = 'ppsgenClassicEdRowSub';
    }
    if (!empty($def['wide'])) {
      $classes[] = 'ppsgenClassicEdRowWide';
    }
    $attrs = ' class="' . esc_attr(implode(' ', $classes)) . '"';
    if (!empty($def['if'])) {
      $attrs .= ' data-cl-if="' . esc_attr($def['if']) . '"';
    }
    if ($def['type'] === 'heading') {
      return '<h4 class="ppsgenClassicEdHeading"' . (!empty($def['if']) ? ' data-cl-if="' . esc_attr($def['if']) . '"' : '') . '>' . esc_html($def['text']) . '</h4>';
    }
    if ($def['type'] === 'note') {
      return '<div class="ppsgenClassicEdNote"' . (!empty($def['if']) ? ' data-cl-if="' . esc_attr($def['if']) . '"' : '') . '>' . esc_html($def['text']) . '</div>';
    }
    $html = '<div' . $attrs . '>';
    $label = (string) ($def['label'] ?? '');
    if ($label !== '' || !empty($def['desc'])) {
      $html .= '<div class="ppsgenComponentLabel ppsgenClassicEdLabel">';
      $html .= $def['type'] === 'check' ? '<label for="' . esc_attr(self::domId($def['key'])) . '">' . esc_html($label) . '</label>' : esc_html($label);
      if (!empty($def['desc'])) {
        $html .= '<div class="ppsgenClassicEdDesc">' . esc_html($def['desc']) . '</div>';
      }
      $html .= '</div>';
    }
    $html .= '<div class="ppsgenComponentOption ppsgenClassicEdControl"><div class="ppsgenClassicEdInline">' . $this->renderControl($def, $layout, $unfiltered);
    foreach ($def['extra'] ?? [] as $extra) {
      $html .= $this->renderControl($extra, $layout, $unfiltered);
    }
    $html .= '</div></div></div>';
    return $html;
  }

  public static function domId(string $key): string
  {
    return 'ppsgenClassicEd_' . preg_replace('/[^A-Za-z0-9_]/', '_', $key);
  }

  /** The stored value as the form shows it: arrays stay arrays, the rest becomes a string */
  protected static function value(array $def, array $layout)
  {
    $value = ClassicLayoutEditorPpsgen::get($layout, $def['key']);
    if (is_array($value)) {
      return $value;
    }
    if ($value === null || ($value === '' && isset($def['default']) && in_array($def['type'], ['select', 'radio', 'tiles'], true))) {
      return isset($def['default']) ? (string) $def['default'] : '';
    }
    return is_scalar($value) ? (string) $value : '';
  }

  protected function renderControl(array $def, array $layout, bool $unfiltered): string
  {
    $key = $def['key'];
    $id = self::domId($key);
    $value = self::value($def, $layout);
    $data = ' data-cl-key="' . esc_attr($key) . '"';
    $placeholder = isset($def['placeholder']) ? ' placeholder="' . esc_attr($def['placeholder']) . '"' : '';
    $suffix = isset($def['suffix']) ? '<span class="ppsgenClassicEdSuffix">' . esc_html($def['suffix']) . '</span>' : '';
    $str = is_array($value) ? '' : (string) $value;
    switch ($def['type']) {
      case 'number':
        return '<input type="number" step="any" id="' . esc_attr($id) . '" class="ppsgenClassicEdNumber"' . $data . ' data-cl-kind="text" value="' . esc_attr(is_numeric($str) ? $str : '') . '"' . $placeholder . '>' . $suffix;
      case 'range':
        return '<input type="range" id="' . esc_attr($id) . '" min="' . esc_attr((string) $def['min']) . '" max="' . esc_attr((string) $def['max']) . '" step="' . esc_attr((string) $def['step']) . '"' . $data . ' data-cl-kind="text" value="' . esc_attr($str === '' ? (string) ($def['default'] ?? '') : $str) . '">'
          . '<output class="ppsgenClassicEdRangeValue" for="' . esc_attr($id) . '">' . esc_html($str === '' ? (string) ($def['default'] ?? '') : $str) . '</output>';
      case 'url':
      case 'text':
        return '<input type="text" id="' . esc_attr($id) . '" class="ppsgenClassicEdText"' . $data . ' data-cl-kind="text" value="' . esc_attr($str) . '"' . $placeholder . ($def['type'] === 'url' ? ' inputmode="url" spellcheck="false"' : '') . '>' . $suffix;
      case 'textarea':
        return '<textarea id="' . esc_attr($id) . '" class="ppsgenClassicEdTextarea" rows="4"' . $data . ' data-cl-kind="text"' . $placeholder . '>' . esc_textarea($str) . '</textarea>';
      case 'color':
        return '<span class="ppsgenClassicEdColorWrap"><input type="text" id="' . esc_attr($id) . '" class="ppsgenClassicEdColor"' . $data . ' data-cl-kind="text" data-alpha-enabled="true" value="' . esc_attr($str) . '"></span>';
      case 'media':
        $mime = (string) ($def['media'] ?? 'image');
        $preview = $mime === 'image' && $str !== '' ? '<img class="ppsgenClassicEdMediaPreview" src="' . esc_url($str) . '" alt="">' : '<img class="ppsgenClassicEdMediaPreview" alt="" hidden>';
        return '<span class="ppsgenClassicEdMedia"><input type="text" id="' . esc_attr($id) . '" class="ppsgenClassicEdText"' . $data . ' data-cl-kind="text" value="' . esc_attr($str) . '" inputmode="url" spellcheck="false" placeholder="https://">'
          . '<button type="button" class="button ppsgenClassicEdMediaBtn" data-cl-media="' . esc_attr($mime) . '">' . esc_html__('Choose', 'popup-by-supsystic') . '</button>' . ($mime === 'image' ? $preview : '') . '</span>';
      case 'check':
        $on = $str !== '' && $str !== '0';
        return '<div class="ppsgenSwitchWrapper"><div class="ppsgenSwitch"><input type="checkbox" id="' . esc_attr($id) . '" value="1"' . $data . ' data-cl-kind="check"' . ($on ? ' checked' : '') . '><label for="' . esc_attr($id) . '"></label></div></div>';
      case 'select':
        $html = '<select id="' . esc_attr($id) . '" class="ppsgenClassicEdSelect"' . $data . ' data-cl-kind="text">';
        $disabled = $def['disabled_options'] ?? [];
        $options = $def['options'];
        // A stored value the list does not have (an old font, a service of another version) stays shown and kept
        if ($str !== '' && !array_key_exists($str, $options)) {
          $options = [$str => $str] + $options;
        }
        foreach ($options as $optValue => $optLabel) {
          $optValue = (string) $optValue;
          $html .= '<option value="' . esc_attr($optValue) . '"' . ($optValue === $str ? ' selected' : '') . (in_array($optValue, $disabled, true) ? ' disabled' : '') . '>' . esc_html((string) $optLabel) . '</option>';
        }
        return $html . '</select>' . $suffix;
      case 'radio':
        $html = '<div class="ppsgenClassicEdRadios"' . $data . ' data-cl-kind="radio">';
        foreach ($def['options'] as $optValue => $optLabel) {
          $optValue = (string) $optValue;
          $html .= '<label><input type="radio" name="' . esc_attr('ppsgenClassicEd[' . $key . ']') . '" value="' . esc_attr($optValue) . '"' . ($optValue === $str ? ' checked' : '') . '> ' . esc_html((string) $optLabel) . '</label>';
        }
        return $html . '</div>';
      case 'tiles':
        $html = '<div class="ppsgenClassicEdTiles"' . $data . ' data-cl-kind="radio">';
        foreach ($def['options'] as $optValue => $opt) {
          $optValue = (string) $optValue;
          $inner = !empty($opt['img']) ? '<img src="' . esc_url($opt['img']) . '" alt="' . esc_attr($optValue) . '">' : '<span class="ppsgenClassicEdTileText">' . esc_html((string) ($opt['label'] ?? $optValue)) . '</span>';
          $html .= '<label class="ppsgenClassicEdTile" title="' . esc_attr($optValue) . '"><input type="radio" name="' . esc_attr('ppsgenClassicEd[' . $key . ']') . '" value="' . esc_attr($optValue) . '"' . ($optValue === $str ? ' checked' : '') . '><span class="ppsgenClassicEdTileBox">' . $inner . '</span></label>';
        }
        return $html . '</div>';
      case 'checks':
        $selected = array_map('strval', is_array($value) ? $value : []);
        $html = '<div class="ppsgenClassicEdChecks"' . $data . ' data-cl-kind="checks">';
        foreach ($def['options'] as $optValue => $optLabel) {
          $optValue = (string) $optValue;
          $html .= '<label><input type="checkbox" value="' . esc_attr($optValue) . '"' . (in_array($optValue, $selected, true) ? ' checked' : '') . '> ' . esc_html((string) $optLabel) . '</label>';
        }
        return $html . '</div>';
      case 'editor':
        return '<textarea id="' . esc_attr($id) . '" class="ppsgenClassicEdEditor" rows="10"' . $data . ' data-cl-kind="editor">' . esc_textarea($str) . '</textarea>';
      case 'code':
        return '<textarea id="' . esc_attr($id) . '" class="ppsgenClassicEdCode" rows="16" spellcheck="false"' . $data . ' data-cl-kind="code" data-cl-mode="' . esc_attr((string) $def['mode']) . '"' . ($unfiltered ? '' : ' readonly') . '>' . esc_textarea($str) . '</textarea>';
      case 'fields':
        return '<div class="ppsgenClassicEdFields"' . $data . ' data-cl-kind="fields"></div>';
      case 'attach':
        return '<div class="ppsgenClassicEdAttach"' . $data . ' data-cl-kind="attach"></div>';
    }
    return '';
  }

  // ---- preview ------------------------------------------------------------------------------------------------------

  /**
   * A page with only this popup on it, shown by the Classic runtime: the same markup, styles and scripts as on the
   * site, opened at once, with no statistics, cookies of its own or redirects
   * @param array $classic the Classic popup array (model classicPopup() with the unsaved changes)
   */
  public function renderPreviewPage(array $classic): string
  {
    $module = $this->getModule();
    $url = $module->assetsUrl();
    $ver = PPSGEN_VERSION;
    $classic['id'] = ClassicLayoutEditorPpsgen::PREVIEW_ID_BASE + (int) ($classic['ces_id'] ?? 0);
    $classic['view_id'] = $classic['id'] . '_' . wp_rand(1, 999999);
    $main = is_array($classic['params']['main'] ?? null) ? $classic['params']['main'] : [];
    $main = array_merge($main, [
      'show_on' => 'page_load',
      'show_on_page_load_enb_delay' => '0',
      'show_on_page_load_delay' => '0',
      'enb_page_load_global_delay' => '0',
      'show_to' => 'everyone',
      'enb_show_time' => '0',
      'show_in_admin_area' => '1',
      'hide_other' => '0',
    ]);
    unset($main['groups']);
    $classic['params']['main'] = $main;
    $tpl = &$classic['params']['tpl'];
    $tpl['dsbl_stats'] = '1';
    $tpl['reidrect_on_close'] = '';
    unset($tpl['close_redirect_to_btn_url'], $tpl['sub_redirect_to_btn_url']);
    unset($tpl);
    $prepared = $module->renderer()->prepare($classic);

    // Classic PRO's layered position (sites where it was on), CES PRO's Classic PRO scripts: before the Classic runtime
    // as on the site
    $module->enqueueLayered($prepared);
    do_action('ppsgen_classic_enqueue', [$prepared], $url);
    wp_enqueue_script('jquery');
    wp_enqueue_script('commonPps', $url . 'js/common.min.js', ['jquery'], $ver, true);
    wp_enqueue_script('corePps', $url . 'js/core.min.js', ['jquery', 'commonPps'], $ver, true);
    wp_enqueue_script('ppsgen-classic-popup', $url . 'js/frontend.popup.js', ['jquery', 'corePps'], $ver, true);
    wp_enqueue_style('ppsgen-classic-popup', $url . 'css/classic.popup.css', [], $ver);
    if (!empty($prepared['params']['tpl']['anim'])) {
      if (!empty($prepared['params']['tpl']['anim']['old'])) {
        wp_enqueue_style('ppsgen-classic-magic', $url . 'css/magic.min.css', [], $ver);
      } else {
        wp_enqueue_style('ppsgen-classic-animate', $url . 'css/animate.min.css', [], $ver);
      }
    }
    if (!empty($prepared['params']['tpl']['anim_close']) && !empty($prepared['params']['tpl']['anim_close']['old'])) {
      wp_enqueue_style('ppsgen-classic-magic', $url . 'css/magic.min.css', [], $ver);
    } elseif (!empty($prepared['params']['tpl']['anim_close'])) {
      wp_enqueue_style('ppsgen-classic-animate', $url . 'css/animate.min.css', [], $ver);
    }
    $data = [
      'siteUrl' => trailingslashit(get_bloginfo('wpurl')),
      'imgPath' => $url . 'img/',
      'cssPath' => $url . 'css/',
      'loader' => $url . 'img/loading.gif',
      'close' => $url . 'img/cross.gif',
      'ajaxurl' => admin_url('admin-ajax.php'),
      'options' => ['disable_autosave' => '0'],
      'PPS_CODE' => 'pps',
      'jsPath' => $url . 'js/',
    ];
    wp_localize_script('corePps', 'PPS_DATA', apply_filters('ppsgen_classic_js_data', $data));
    wp_localize_script('ppsgen-classic-popup', 'ppsPopups', [$prepared]);

    ob_start();
    ?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php esc_html_e('Preview', 'popup-by-supsystic'); ?></title>
<?php
    wp_print_styles();
    wp_print_head_scripts();
    ?>
<style>html,body{margin:0;min-height:100%;}body{background:#eef0f4;font:15px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;}</style>
</head>
<body class="ppsgenClassicEdPreviewPage">
<?php
    wp_print_footer_scripts();
    ?>
<script>
(function () {
  // Opened again after a close, so the preview never stays empty
  jQuery(document).on('click', '.ppsPopupClose, .ppsPopupBgOverlay', function () {
    setTimeout(function () {
      if (window.ppsPopups && ppsPopups[0] && !ppsPopups[0].is_visible && typeof ppsShowPopup === 'function') {
        ppsShowPopup(ppsPopups[0]);
      }
    }, 1200);
  });
})();
</script>
</body>
</html>
<?php
    return (string) ob_get_clean();
  }
}
