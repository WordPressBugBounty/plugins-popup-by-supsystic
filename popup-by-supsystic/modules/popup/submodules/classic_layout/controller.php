<?php

if (!defined('ABSPATH')) {
  exit();
}

require_once __DIR__ . '/editor.php';

/**
 * Requests of the "Classic layout" panel (admin-ajax.php, plugin=ppsgen, mod=popup/classic_layout):
 *   classicLayoutSave     the changed settings (changes = JSON {path: value}) merged into the stored layout
 *   classicLayoutPreview  a page with the popup and the unsaved changes, for the preview frame
 *   classicNativeMigrate  "Migrate to CES Design" of the popup (native.php)
 *   classicNativeUndo     "Back to Classic design" of a migrated popup
 */
class ClassicLayoutSubmoduleControllerPpsgen extends BaseControllerPpsgen
{
  protected function guard(): void
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('You are not allowed to do this.', 'popup-by-supsystic')], 403);
    }
  }

  protected function postedPopupId(): int
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard()
    return isset($_POST['id']) ? absint(wp_unslash($_POST['id'])) : 0;
  }

  /** The posted changes: {"tpl.width": "600", "tpl.close_btn": "classy_grey", ...} */
  protected function postedChanges(): ?array
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in guard(); JSON, every value is cleaned by the editor
    $raw = isset($_POST['changes']) ? wp_unslash($_POST['changes']) : '';
    if (!is_string($raw)) {
      return null;
    }
    if ($raw === '') {
      return [];
    }
    $changes = json_decode($raw, true);
    return is_array($changes) ? $changes : null;
  }

  /** The CES popup row (settings decoded) of a moved popup, or null */
  protected function classicPopupRow(int $popupId): ?array
  {
    if (!$popupId) {
      return null;
    }
    $popupModule = $this->getFrame()->getModule('popup');
    $row = $popupModule ? $popupModule->getModel()->getPopupById($popupId) : null;
    if (empty($row)) {
      return null;
    }
    $row['settings'] = $popupModule->getModel()->_prepareValueFromStore($row['settings'], 'json');
    return ClassicLayoutEditorPpsgen::isClassicPopup($row) ? $row : null;
  }

  public function classicLayoutSave()
  {
    $this->guard();
    $popupId = $this->postedPopupId();
    if (function_exists('ppsgen_reject_locked_pro_item')) {
      ppsgen_reject_locked_pro_item('popup', $popupId);
    }
    $changes = $this->postedChanges();
    $row = $this->classicPopupRow($popupId);
    $model = $this->getModel();
    $layout = $row ? $model->getLayout($popupId) : null;
    if (!$layout || $changes === null) {
      wp_send_json_error(['message' => __('This popup has no Classic Popup design to save.', 'popup-by-supsystic')]);
    }
    $editor = $this->getView()->editor();
    $layout = ClassicLayoutEditorPpsgen::effectiveLayout($layout);
    [$merged, $changed, $refused] = $editor->applyChanges($layout, $changes, ClassicLayoutEditorPpsgen::isPro(), ClassicLayoutEditorPpsgen::canUnfiltered());
    if (in_array('tpl.enb_layered', $changed, true)) {
      $merged = ClassicLayoutEditorPpsgen::markLayered($merged);
    }
    if ($changed && !$model->saveLayout($popupId, $merged)) {
      wp_send_json_error(['message' => __('The design of the popup could not be saved.', 'popup-by-supsystic')]);
    }
    if ($changed) {
      do_action('ppsgen_classic_layout_saved', $popupId, $changed);
    }
    $message = '';
    if (!empty($refused)) {
      $message = in_array('unfiltered_html', $refused, true)
        ? __('The HTML / CSS code was not saved: your account may not post unfiltered HTML.', 'popup-by-supsystic')
        : __('Some settings were not saved because their values are not allowed.', 'popup-by-supsystic');
    }
    wp_send_json_success(['changed' => $changed, 'refused' => $refused, 'message' => $message]);
  }

  /**
   * "Migrate to CES Design" (native.php): the popup becomes a native CES popup; the answer carries the report and
   * the address to reload, where the editor shows the result once
   */
  public function classicNativeMigrate()
  {
    $this->guard();
    $popupId = $this->postedPopupId();
    if (function_exists('ppsgen_reject_locked_pro_item')) {
      ppsgen_reject_locked_pro_item('popup', $popupId);
    }
    require_once __DIR__ . '/native.php';
    $res = ClassicLayoutNativePpsgen::migrate($popupId);
    if (empty($res['ok'])) {
      wp_send_json_error(['message' => (string) ($res['message'] ?? __('The popup could not be migrated.', 'popup-by-supsystic'))]);
    }
    ClassicLayoutNativePpsgen::rememberNote($popupId, ['kind' => 'migrated', 'report' => $res['report']]);
    wp_send_json_success(['report' => $res['report'], 'forms' => $res['forms'], 'redirect' => admin_url('admin.php?page=ppsgen&tab=popup_edit&id=' . $popupId)]);
  }

  /** "Back to Classic design": the popup as it was before the migration */
  public function classicNativeUndo()
  {
    $this->guard();
    $popupId = $this->postedPopupId();
    if (function_exists('ppsgen_reject_locked_pro_item')) {
      ppsgen_reject_locked_pro_item('popup', $popupId);
    }
    require_once __DIR__ . '/native.php';
    $res = ClassicLayoutNativePpsgen::undo($popupId);
    if (empty($res['ok'])) {
      wp_send_json_error(['message' => (string) ($res['message'] ?? __('The Classic design could not be restored.', 'popup-by-supsystic'))]);
    }
    ClassicLayoutNativePpsgen::rememberNote($popupId, ['kind' => 'undone', 'kept' => $res['kept']]);
    wp_send_json_success(['kept' => $res['kept'], 'redirect' => admin_url('admin.php?page=ppsgen&tab=popup_edit&id=' . $popupId)]);
  }

  public function classicLayoutPreview()
  {
    $this->guard();
    $popupId = $this->postedPopupId();
    $changes = $this->postedChanges();
    $row = $this->classicPopupRow($popupId);
    $model = $this->getModel();
    $layout = $row ? $model->getLayout($popupId) : null;
    if (!$layout || $changes === null) {
      wp_die(esc_html__('This popup has no Classic Popup design to show.', 'popup-by-supsystic'), '', ['response' => 404]);
    }
    [$merged] = $this->getView()->editor()->applyChanges(ClassicLayoutEditorPpsgen::effectiveLayout($layout), $changes, ClassicLayoutEditorPpsgen::isPro(), ClassicLayoutEditorPpsgen::canUnfiltered());
    $classic = $model->classicPopup($row);
    if (!$classic) {
      wp_die(esc_html__('This popup has no Classic Popup design to show.', 'popup-by-supsystic'), '', ['response' => 404]);
    }
    $classic['html'] = (string) ($merged['html'] ?? '');
    $classic['css'] = (string) ($merged['css'] ?? '');
    $classic['params']['tpl'] = is_array($merged['tpl'] ?? null) ? $merged['tpl'] : [];
    if (!empty($classic['params']['tpl']['enb_layered'])) {
      $classic['classic_layered'] = true;
    }
    nocache_headers();
    header('Content-Type: text/html; charset=' . get_option('blog_charset'));
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a whole page; the popup markup is the template's own, like on the site
    echo $this->getView()->renderPreviewPage($classic);
    exit();
  }
}
