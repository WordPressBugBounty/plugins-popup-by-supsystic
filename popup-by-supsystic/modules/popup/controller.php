<?php

if (!defined('ABSPATH')) {
  exit();
}

class PopupControllerPpsgen extends BaseControllerPpsgen
{
  public function editPopup()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = $this->getFrame()->core('helper')->prepareRequestPayloadData();

    $obj_id = $this->getFrame()->core('request')->getVar('obj_id', 'post');
    ppsgen_save_locked_pro_item_status('popup', $obj_id, $data['popup']['active'] ?? null);
    $model = $this->getModel();
    $res = $model->editPopup($data, $obj_id);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success') {
      // version history (CES 2.3.0): what was just saved
      require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/versions.php';
      CesVersionsPpsgen::record('popup', (int) (!empty($obj_id) ? $obj_id : $res), is_array($data) ? $data : []);
      if (!empty($obj_id)) {
        wp_send_json_success(['message' => $resModelMsg]);
      } else {
        wp_send_json_success(['message' => $resModelMsg, 'obj_id' => $res]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function duplicatePopup()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj_id = $this->getFrame()->core('request')->getVar('obj', 'post');
    ppsgen_reject_locked_pro_item('popup', $obj_id);
    $model = $this->getModel();
    $res = $model->duplicatePopup($obj_id);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success' && !empty($res)) {
      wp_send_json_success(['message' => $resModelMsg, 'obj_id' => $res]);
    }
    wp_send_json_error();
    wp_die();
  }

  public function editPopupOptions()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    // CES 2.3.0: Settings › Popups saves "Popups per visit" only (the model had no generic save). The page posts the
    // form as it is (data[popup][...]); the request helper flattens arrays, so the one number is read here
    $popup = null;
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
    if (isset($_POST['data']['popup']['popups_per_visit'])) {
      // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a number
      $popup = ['popups_per_visit' => absint(wp_unslash($_POST['data']['popup']['popups_per_visit']))];
      // the analytics switch (a hidden 0 + the checkbox 1)
      // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- 0 / 1
      $popup['analytics_events'] = !empty($_POST['data']['popup']['analytics_events']) ? 1 : 0;
      // "Count sales" (CES 2.3.2)
      // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
      if (isset($_POST['data']['popup']['count_sales'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
        CesSalesPpsgen::set(!empty($_POST['data']['popup']['count_sales']));
      }
      // the come-back tab title (CES 2.3.0)
      // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
      $popup['tab_title_on'] = !empty($_POST['data']['popup']['tab_title_on']) ? 1 : 0;
      // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
      $popup['tab_title_text'] = isset($_POST['data']['popup']['tab_title_text']) ? sanitize_text_field(wp_unslash((string) $_POST['data']['popup']['tab_title_text'])) : '';
    } else {
      $payload = $this->getFrame()->core('helper')->prepareRequestPayloadData();
      $popup = is_array($payload) && is_array($payload['popup'] ?? null) ? $payload['popup'] : null;
    }
    if ($popup === null) {
      wp_send_json_error();
    }
    $this->getModel()->savePopupDefaults($popup);
    wp_send_json_success(['message' => __('Data is updated!', 'popup-by-supsystic')]);
  }

  /** The popup list's Live switch (CES 2.3.0): turns one popup on or off, as its editor's switch + Save does */
  public function setPopupActive()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $request = $this->getFrame()->core('request');
    $id = absint($request->getVar('obj', 'post'));
    $active = absint($request->getVar('active', 'post')) ? 1 : 0;
    if (!$id) {
      wp_send_json_error();
    }
    // A PRO popup kept view-only by an expired licence: only its status is saved (answers and stops there)
    if (function_exists('ppsgen_save_locked_pro_item_status')) {
      ppsgen_save_locked_pro_item_status('popup', $id, $active);
    }
    global $wpdb;
    $done = $wpdb->update($wpdb->prefix . 'ppsgen_popups', ['active' => $active, 'updated_at' => current_time('mysql')], ['id' => $id]);
    if ($done === false) {
      wp_send_json_error();
    }
    do_action('ppsgen_popup_active_changed', $id, $active);
    wp_send_json_success(['active' => $active]);
  }

  public function deletePopup()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj)) {
      $res = $this->getModel()->deletePopup($obj);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Popup is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function deletePopupSubmit()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj)) {
      $res = $this->getModel()->deletePopupSubmit($obj);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Popup Submit is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function resetPopupStats()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = (int) $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj) && $this->getModel()->resetPopupStats($obj)) {
      wp_send_json_success(['message' => __('Popup statistics were reset.', 'popup-by-supsystic')]);
    }
    wp_send_json_error();
    wp_die();
  }

  /** CES 2.3.2: the Stats of a popup or form for another period (stats_tab.php) */
  public function statsTab()
  {
    [$kind, $id, $period] = $this->statsRequest();
    wp_send_json_success(CesStatsTabPpsgen::data($kind, $id, $period));
  }

  /** A page of a popup's actions */
  public function statsLog()
  {
    [, $id] = $this->statsRequest();
    wp_send_json_success(CesStatsTabPpsgen::log($id, max(1, absint($this->getFrame()->core('request')->getVar('page_no', 'post')))));
  }

  /** "Count sales" on or off (the Sales card) */
  public function statsSales()
  {
    [$kind, $id, $period] = $this->statsRequest();
    CesSalesPpsgen::set((string) $this->getFrame()->core('request')->getVar('on', 'post') === '1');
    wp_send_json_success(CesStatsTabPpsgen::data($kind, $id, $period));
  }

  /** The goal of the popup, picked in the "Acted" card */
  public function statsGoal()
  {
    [$kind, $id, $period] = $this->statsRequest();
    if ($kind !== 'p') {
      wp_send_json_error();
    }
    CesGoalPpsgen::set($id, sanitize_key((string) $this->getFrame()->core('request')->getVar('goal', 'post')));
    wp_send_json_success(CesStatsTabPpsgen::data($kind, $id, $period));
  }

  public function statsCsv()
  {
    [$kind, $id, $period] = $this->statsRequest();
    wp_send_json_success(['name' => 'ces-' . ($kind === 'f' ? 'form' : 'popup') . "-{$id}-" . ($period ? $period . 'd-' : 'all-') . current_time('Y-m-d') . '.csv', 'csv' => CesStatsTabPpsgen::csv($kind, $id, $period)]);
  }

  /** [kind, id, period] of a request of the Stats tab: administrators only */
  protected function statsRequest(): array
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    $request = $this->getFrame()->core('request');
    $id = absint($request->getVar('obj', 'post'));
    if (!current_user_can('manage_options') || !$id) {
      wp_send_json_error();
    }
    return [$request->getVar('kind', 'post') === 'f' ? 'f' : 'p', $id, absint($request->getVar('period', 'post'))];
  }

  public function deletePopupList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $objs = $this->getFrame()->core('request')->getVar('objs', 'post');
    if (!empty($objs) && is_array($objs)) {
      foreach ($objs as $obj) {
        $res = $this->getModel()->deletePopup((int) $obj);
      }
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Popup List is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function frontendPopupStatsSubmit()
  {
    $request = $this->getFrame()->core('request');
    $popup_id = absint($request->getVar('popup_id', 'post'));
    $nonce = sanitize_text_field($request->getVar('nonce_code', 'post'));
    if (!$popup_id || !wp_verify_nonce($nonce, 'ppsgenPopupSubmit' . $popup_id)) {
      wp_send_json_error(['message' => esc_html__('Access restricted', 'popup-by-supsystic')]);
    }
    // An A/B variant stays Off while its test runs: its views and actions were refused (CES 2.3.2, as a form's variant)
    require_once __DIR__ . '/ab.php';
    if (!$this->getModel()->popupIsEnabled((int) $popup_id) && !CesAbPpsgen::liveVariant((int) $popup_id, 'popup')) {
      wp_send_json_error(['message' => esc_html__('Access for Popup is restricted', 'popup-by-supsystic')]);
    }
    $action_type_raw = $request->getVar('action_type', 'post');
    $action_meta_raw = $request->getVar('action_meta', 'post');
    $action_type = is_string($action_type_raw) ? substr(sanitize_key($action_type_raw), 0, 30) : '';
    $action_meta = is_string($action_meta_raw) ? substr(sanitize_text_field($action_meta_raw), 0, 255) : '';
    if (empty($action_type)) {
      wp_send_json_error(['message' => esc_html__('Missing action type', 'popup-by-supsystic')]);
    }
    $is_bounce = absint($request->getVar('is_bounce', 'post'));
    $is_unique = absint($request->getVar('is_unique', 'post'));
    $time_on_screen = absint($request->getVar('time_on_screen', 'post'));
    $user_agent_raw = $request->getVar('user_agent', 'post');
    $user_agent = is_string($user_agent_raw) ? substr(sanitize_text_field($user_agent_raw), 0, 30) : '';
    $extra_raw = $request->getVar('extra', 'post');
    $extra = null;
    if (is_array($extra_raw)) {
      $allowed_extra = [];
      if (!empty($extra_raw['utm']) && is_array($extra_raw['utm'])) {
        $allowed_extra['utm'] = [];
        foreach ($extra_raw['utm'] as $key => $val) {
          $allowed_extra['utm'][$key] = substr(sanitize_text_field($val), 0, 100);
        }
      }
      if (!empty($extra_raw['url']) && is_string($extra_raw['url'])) {
        $allowed_extra['url'] = substr(esc_url_raw($extra_raw['url']), 0, 300);
      }
      if (!empty($extra_raw['referer']) && is_string($extra_raw['referer'])) {
        $allowed_extra['referer'] = substr(esc_url_raw($extra_raw['referer']), 0, 300);
      }
      $extra = $allowed_extra;
    }
    $wp_user_id = get_current_user_id();
    $model = $this->getModel();
    $result = $model->savePopupAction($popup_id, $action_type, $action_meta, $wp_user_id, [
      'is_bounce' => $is_bounce,
      'is_unique' => $is_unique,
      'time_on_screen' => $time_on_screen,
      'user_agent' => $user_agent,
      'extra' => $extra,
      // CES 2.3.2: not the first action of this showing; seconds since this browser's previous view / action (none =
      // never), the forms in the popup with the same
      'again' => absint($request->getVar('again', 'post')),
      'ago' => CesStatsPpsgen::ago($request->getVar('ppsgen_ago', 'post')),
      'forms' => (array) $request->getVar('ppsgen_forms', 'post'),
      'kind' => sanitize_key((string) $request->getVar('ppsgen_kind', 'post')),
      'kind_first' => absint($request->getVar('ppsgen_kind_first', 'post')),
      // the first of this goal in this showing, and the seconds since the last one
      'goal' => absint($request->getVar('ppsgen_goal', 'post')),
      'goal_ago' => CesStatsPpsgen::ago($request->getVar('ppsgen_goal_ago', 'post')),
    ]);
    if ($result) {
      wp_send_json_success(['message' => esc_html__('Saved', 'popup-by-supsystic')]);
    } else {
      wp_send_json_error(['message' => esc_html__('Save failed', 'popup-by-supsystic')]);
    }
  }

  /** The target picker's search (When & where tab): pages, posts, products, terms and special pages, grouped */
  public function searchTargets()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => esc_html__('Access restricted', 'popup-by-supsystic')], 403);
    }
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above
    $term = isset($_POST['term']) && is_string($_POST['term']) ? sanitize_text_field(wp_unslash($_POST['term'])) : '';
    $scope = isset($_POST['scope']) && in_array($_POST['scope'], ['products', 'shop'], true) ? sanitize_key(wp_unslash($_POST['scope'])) : 'all';
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    $term = function_exists('mb_substr') ? mb_substr($term, 0, 100) : substr($term, 0, 100);
    wp_send_json_success(['groups' => PopupTargetingPpsgen::search($term, $scope)]);
  }

  public function renderPreview()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = $this->getFrame()->core('helper')->prepareRequestPayloadData();
    // B239: the popup's own id, so custom code that names it by number also styles the preview (drawn as 999)
    $data['popup']['source_id'] = (int) $this->getFrame()->core('request')->getVar('obj_id', 'post');
    $res = $this->getView()->renderPreview($data['popup']);
    // A popup without elements gets a text ("Popup is empty"), not the preview parts: answer it as an error (it was
    // read as an array and stopped the request with a PHP fatal error)
    if (is_string($res)) {
      wp_send_json_error(['message' => $res]);
    }
    if (!empty($res)) {
      wp_send_json_success(['preview' => $res['html'], 'css' => $res['css'], 'styles' => $res['styles'], 'scripts' => $res['scripts'], 'inline_scripts' => $res['inline_scripts']]);
    }
    wp_send_json_error();
    wp_die();
  }

  // ---- Cd A/B test of a popup (the Stats tab's A/B card): modules/popup/ab.php CesAbPpsgen::ajax -----------------
  public function abAddVariant()
  {
    require_once __DIR__ . '/ab.php';
    CesAbPpsgen::ajax('popup', 'add', $this->getModel());
  }

  public function abSave()
  {
    require_once __DIR__ . '/ab.php';
    CesAbPpsgen::ajax('popup', 'save', $this->getModel());
  }

  public function abUseWinner()
  {
    require_once __DIR__ . '/ab.php';
    CesAbPpsgen::ajax('popup', 'winner', $this->getModel());
  }

  public function abRemoveVariant()
  {
    require_once __DIR__ . '/ab.php';
    CesAbPpsgen::ajax('popup', 'remove', $this->getModel());
  }
}
