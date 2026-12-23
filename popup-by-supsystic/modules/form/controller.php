<?php

if (!defined('ABSPATH')) {
  exit();
}

class FormControllerPpsgen extends BaseControllerPpsgen
{
  public function editForm()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = $this->getFrame()->core('helper')->prepareRequestPayloadData();

    $obj_id = $this->getFrame()->core('request')->getVar('obj_id', 'post');
    ppsgen_save_locked_pro_item_status('form', $obj_id, $data['form']['active'] ?? null);
    $model = $this->getModel();
    $res = $model->editForm($data, $obj_id);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success') {
      // version history (CES 2.3.0): what was just saved
      require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/versions.php';
      CesVersionsPpsgen::record('form', (int) (!empty($obj_id) ? $obj_id : $res), is_array($data) ? $data : []);
      if (!empty($obj_id)) {
        wp_send_json_success(['message' => $resModelMsg]);
      } else {
        wp_send_json_success(['message' => $resModelMsg, 'obj_id' => $res]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function editFormOptions()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = $this->getFrame()->core('request')->getVar('data', 'post');
    if (empty($data)) {
      wp_send_json_error();
      wp_die();
    }
    $res = $this->getModel()->updateOptions($data, 'options');
    if (!empty($res)) {
      wp_send_json_success(['message' => __('Data is updated!', 'popup-by-supsystic')]);
    } else {
      wp_send_json_error();
    }
    wp_die();
  }

  /** The form list's Live switch (CES 2.3.0): turns one form on or off, as its editor's switch + Save does */
  public function setFormActive()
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
    if (function_exists('ppsgen_save_locked_pro_item_status')) {
      ppsgen_save_locked_pro_item_status('form', $id, $active);
    }
    global $wpdb;
    $done = $wpdb->update($wpdb->prefix . 'ppsgen_forms', ['active' => $active, 'updated_at' => current_time('mysql')], ['id' => $id]);
    if ($done === false) {
      wp_send_json_error();
    }
    do_action('ppsgen_form_active_changed', $id, $active);
    wp_send_json_success(['active' => $active]);
  }

  public function deleteForm()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj)) {
      $res = $this->getModel()->deleteForm($obj);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Form is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function duplicateForm()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj_id = $this->getFrame()->core('request')->getVar('obj', 'post');
    ppsgen_reject_locked_pro_item('form', $obj_id);
    $model = $this->getModel();
    $res = $model->duplicateForm($obj_id);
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

  public function deleteFormSubmit()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj)) {
      $res = $this->getModel()->deleteFormSubmit($obj);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Form Submit is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  /** CES 2.3.2: another page of a form's entries, or the entries that match the filters and the search */
  public function formSubmitsPage()
  {
    [$id, $filter] = $this->submitsRequest();
    $found = $this->getModel()->findFormSubmits($id, $filter, max(1, absint($this->getFrame()->core('request')->getVar('page_no', 'post'))));
    $html = $found['rows'] ? $this->getModule()->getView()->submitsHtml(['id' => $id], $found['rows']) : '';
    wp_send_json_success(['html' => $this->getFrame()->core('helper')->wpKses($html), 'total' => $found['total'], 'page' => $found['page'], 'pages' => $found['pages']]);
  }

  /** All entries that match, as a CSV file */
  public function formSubmitsCsv()
  {
    [$id, $filter] = $this->submitsRequest();
    wp_send_json_success(['csv' => $this->getModel()->formSubmitsCsv($id, $filter), 'name' => 'form-' . $id . '-submissions-' . current_time('Y-m-d') . '.csv']);
  }

  /** [form id, filters] of a request of the Submissions: administrators only */
  protected function submitsRequest(): array
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    $request = $this->getFrame()->core('request');
    $id = absint($request->getVar('obj', 'post'));
    if (!current_user_can('manage_options') || !$id) {
      wp_send_json_error();
    }
    return [$id, ['s' => sanitize_key((string) $request->getVar('s', 'post')), 'd' => sanitize_key((string) $request->getVar('d', 'post')), 'q' => mb_substr(wp_unslash((string) $request->getVar('q', 'post')), 0, 100)]];
  }

  public function resetFormStats()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = (int) $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj) && $this->getModel()->resetFormStats($obj)) {
      wp_send_json_success(['message' => __('Form statistics were reset.', 'popup-by-supsystic')]);
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteFormList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $objs = $this->getFrame()->core('request')->getVar('objs', 'post');
    if (!empty($objs) && is_array($objs)) {
      foreach ($objs as $obj) {
        $res = $this->getModel()->deleteForm((int) $obj);
      }
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Form List is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  /** CES 2.3.0 (PRO) "Save partly filled forms": the answers typed so far (the form's own nonce, rate limited) */
  public function frontendFormPartial()
  {
    $formId = absint($this->getFrame()->core('request')->getVar('form_id', 'post'));
    $nonce = (string) $this->getFrame()->core('request')->getVar('nonce_code', 'post');
    if (!$formId || !wp_verify_nonce($nonce, 'ppsgenFormSubmit' . $formId) || !defined('PPSGEN_PRO_VERSION')) {
      wp_send_json_error();
    }
    $model = $this->getModel();
    $settings = (array) $model->getFormSettings($formId);
    if ((string) ($settings['partial_save'] ?? '0') !== '1' || !$model->formIsEnabled($formId)) {
      wp_send_json_error();
    }
    $token = sanitize_key((string) $this->getFrame()->core('request')->getVar('partial_token', 'post'));
    if (strlen($token) < 16 || strlen($token) > 40) {
      wp_send_json_error();
    }
    $ipKey = 'ppsgen_pt_' . md5(function_exists('ppsgen_client_ip') ? ppsgen_client_ip() : (string) $this->getFrame()->core('request')->getServerVar('REMOTE_ADDR'));
    $count = (int) get_transient($ipKey);
    if ($count > 60) {
      wp_send_json_error();
    }
    set_transient($ipKey, $count + 1, HOUR_IN_SECONDS);
    $data = $this->getFrame()->core('request')->getVar('ppsgen_form', 'post');
    $model->savePartialSubmit($formId, is_array($data) ? (array) wp_unslash($data) : [], $token);
    wp_send_json_success();
  }

  /**
   * B247: fresh nonces for the forms and popups of a page that a page cache, or a tab left open, kept longer than a nonce
   * lives (12 to 24 hours). Only for the ones that are switched on, never cached; another site can not read the answer.
   */
  public function frontendNonces()
  {
    $request = $this->getFrame()->core('request');
    require_once PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php';
    $popups = $this->getFrame()->getModule('popup');
    $out = ['forms' => [], 'popups' => []];
    foreach (['forms', 'popups'] as $kind) {
      foreach (array_slice(array_unique(array_filter(array_map('absint', (array) $request->getVar($kind, 'post')))), 0, 30) as $id) {
        $on = $kind === 'forms' ? $this->getModel()->formIsEnabled($id) : ($popups && $popups->getModel()->popupIsEnabled($id));
        if ($on || CesAbPpsgen::liveVariant($id, $kind === 'forms' ? 'form' : 'popup')) {
          $out[$kind][$id] = wp_create_nonce(($kind === 'forms' ? 'ppsgenFormSubmit' : 'ppsgenPopupSubmit') . $id);
        }
      }
    }
    nocache_headers();
    wp_send_json_success($out);
  }

  /** B247: a send with an old nonce is told apart from any other refusal; the page takes a fresh one and sends again */
  public function answerStaleNonce()
  {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- this is the check
    $mine = isset($_POST['plugin'], $_POST['mod']) && $_POST['plugin'] === 'ppsgen' && in_array($_POST['mod'], ['form', 'formExt'], true);
    $nonce = isset($_POST['nonce_code']) && is_string($_POST['nonce_code']) ? sanitize_text_field(wp_unslash($_POST['nonce_code'])) : '';
    if ($mine && !wp_verify_nonce($nonce, 'ppsgenFormSubmit' . absint($_POST['form_id'] ?? 0))) {
      wp_send_json_error(['message' => esc_html__('This page was open for too long. Reload it and send the form again.', 'popup-by-supsystic'), 'stale_nonce' => 1]);
    }
    // phpcs:enable WordPress.Security.NonceVerification.Missing
  }

  /** CES 2.3.2: a form on a page is seen (the form's own nonce) */
  public function frontendFormView()
  {
    $formId = $this->statsFormId();
    if ($formId) {
      $this->getModel()->statsAddView($formId, CesStatsPpsgen::ago($this->getFrame()->core('request')->getVar('ppsgen_ago', 'post')));
    }
    wp_send_json_success();
  }

  /** CES 2.3.2 "Started filling in": the first touch of a field of a form on a page (no answers are sent) */
  public function frontendFormStart()
  {
    $formId = $this->statsFormId();
    if ($formId) {
      $this->getModel()->statsAddStart($formId);
    }
    wp_send_json_success();
  }

  /** CES 2.3.2: a form was started and left without sending: the last field touched (its name only) */
  public function frontendFormLeave()
  {
    $formId = $this->statsFormId();
    $field = (string) $this->getFrame()->core('request')->getVar('ppsgen_field', 'post');
    if ($formId && $field !== '') {
      $this->getModel()->statsAddLeave($formId, $field, absint($this->getFrame()->core('request')->getVar('ppsgen_popup_id', 'post')));
    }
    wp_send_json_success();
  }

  /** The form of a statistics request: its own nonce, and the form takes sends now */
  protected function statsFormId(): int
  {
    $formId = absint($this->getFrame()->core('request')->getVar('form_id', 'post'));
    $nonce = (string) $this->getFrame()->core('request')->getVar('nonce_code', 'post');
    if (!$formId || !wp_verify_nonce($nonce, 'ppsgenFormSubmit' . $formId)) {
      wp_send_json_error();
    }
    require_once PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php';
    return $this->getModel()->formIsEnabled($formId) || CesAbPpsgen::liveVariant($formId, 'form') ? $formId : 0;
  }

  public function frontendFormSubmit()
  {
    $form_id = $this->getFrame()->core('request')->getVar('form_id', 'post');
    $form_id = !empty($form_id) ? absint($form_id) : 0;
    $nonce = $this->getFrame()->core('request')->getVar('nonce_code', 'post');
    $nonce = !empty($nonce) ? $nonce : '';
    if (!wp_verify_nonce($nonce, 'ppsgenFormSubmit' . $form_id)) {
      wp_send_json_error(['message' => esc_html__('Access restricted', 'popup-by-supsystic')]);
    }
    $data = $this->getFrame()->core('request')->getVar('ppsgen_form', 'post');
    $data = $this->getModel()->keepTextareaLineBreaks($form_id, $data);
    // WordPress adds slashes to posted data: answers are stored as typed (say "hi", not say \"hi\")
    $data = is_array($data) ? wp_unslash($data) : $data;
    $formIsEnabled = $this->getModel()->formIsEnabled($form_id);
    // Cd: an A/B variant of a form stays Off and takes sends while its test runs
    if (empty($formIsEnabled) && is_readable(PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php')) {
      require_once PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php';
      $formIsEnabled = CesAbPpsgen::liveVariant((int) $form_id, 'form');
    }
    if (empty($data) || empty($formIsEnabled)) {
      wp_send_json_error();
      wp_die();
    }
    $validator = $this->getFrame()->getCfv();
    $clearedFields = $validator->validateFrontend($data, $form_id);
    // A send stopped only by the anti-spam check is not a send (bots and retries do not count; CES 2.3.0)
    $errors = empty($clearedFields) ? (array) $validator->getErrors() : [];
    $captchaOnly = !empty($errors) && array_keys($errors) === ['captcha'];
    if (!$captchaOnly) {
      $this->getModel()->statsAddSubmit($form_id);
    }
    if (empty($clearedFields)) {
      $errors['submit'] = $captchaOnly ? $errors['captcha'] : esc_html__('Some fields contain errors. Please correct them and then submit the form again.', 'popup-by-supsystic');
      if (!$captchaOnly) {
        $this->getModel()->statsAddSubmitError($form_id);
      }
      wp_send_json_error(['fields_error' => $errors]);
    }
    $model = $this->getModel();
    $formType = $model->getFormType($form_id);
    // Another part may send the submission elsewhere first and stop it with an error (WP_Error: field slug => message),
    // e.g. the newsletter service of a popup migrated from Classic Popup (popup/submodules/classic_layout/native.php)
    $pre = apply_filters('ppsgen_form_submit_pre', null, (int) $form_id, $clearedFields, (string) $formType);
    if (is_wp_error($pre)) {
      $this->getModel()->statsAddSubmitError($form_id);
      wp_send_json_error(['fields_error' => [$pre->get_error_code() => $pre->get_error_message()]]);
    }
    // CES 2.3.0: the popup the form was sent from, kept on the sends this request saves (sales per popup)
    global $wpdb;
    $sentFromPopup = absint($this->getFrame()->core('request')->getVar('ppsgen_popup_id', 'post'));
    $lastSubmitId = $sentFromPopup ? (int) $wpdb->get_var("SELECT MAX(id) FROM {$wpdb->prefix}ppsgen_form_submits") : 0;
    $res = $model->frontendFormSubmit($form_id, $clearedFields, $formType);
    if ($sentFromPopup && !empty($res) && $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $sentFromPopup))
      && $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$wpdb->prefix}ppsgen_form_submits LIKE %s", 'popup_id'))) {
      $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->prefix}ppsgen_form_submits SET popup_id = %d WHERE id > %d AND form_id = %d AND ip = %s",
        $sentFromPopup,
        $lastSubmitId,
        $form_id,
        (string) $this->getFrame()->core('request')->getServerVar('REMOTE_ADDR')
      ));
    }
    $errors = $model->getErrors();
    if (empty($res) || !empty($errors)) {
      $this->getModel()->statsAddSubmitError($form_id);
      wp_send_json_error(['fields_error' => $errors]);
    }
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success') {
      $this->getModel()->statsAddSubmitSuccess($form_id);
      $this->getModel()->queueFormWebhook($form_id, (array) $clearedFields, (string) $formType);
      // CES 2.3.0 partial entries: the send replaces the partly filled row
      $partialToken = sanitize_key((string) $this->getFrame()->core('request')->getVar('ppsgen_partial_token', 'post'));
      if ($partialToken !== '' || isset($clearedFields['email'])) {
        $this->getModel()->closePartialSubmit((int) $form_id, $partialToken, (string) ($clearedFields[$model->getFormSettings($form_id)['form_logic_email_field'] ?? 'email'] ?? ''));
      }
      // CES 2.3.0 back in stock / price drop: the product of the page on the contact
      if (class_exists('CesWatchPpsgen') && method_exists($model, 'getFormSettings')) {
        $watchSet = (array) $model->getFormSettings($form_id);
        $watchKind = (string) ($watchSet['watch_product'] ?? '');
        $watchProduct = absint($this->getFrame()->core('request')->getVar('ppsgen_page_product', 'post'));
        if ($watchKind !== '' && $watchProduct) {
          $watchEmail = sanitize_email((string) ($clearedFields[$watchSet['form_logic_email_field'] ?? 'email'] ?? ''));
          $watchContact = is_email($watchEmail) ? (int) $this->getFrame()->getModule('contact')->getModel()->getContactIdByEmail($watchEmail) : 0;
          CesWatchPpsgen::watch($watchContact, $watchProduct, $watchKind);
        }
      }
      // CES PRO 2.3.0 quiz: the tag of the result (the popup's own rules)
      $quizPopup = absint($this->getFrame()->core('request')->getVar('ppsgen_quiz_popup', 'post'));
      if ($quizPopup && function_exists('ppsgen_quiz_tag_on_send')) {
        $quizSet = method_exists($model, 'getFormSettings') ? (array) $model->getFormSettings($form_id) : [];
        ppsgen_quiz_tag_on_send($quizPopup, $this->getFrame()->core('request')->getVar('ppsgen_quiz_score', 'post'), sanitize_email((string) ($clearedFields[$quizSet['form_logic_email_field'] ?? 'email'] ?? '')));
      }
      // CES 2.3.0 unique coupon (PRO, works with WooCommerce): {{coupon.code}} in the message and on the page
      $coupon = function_exists('ppsgen_form_coupon') ? ppsgen_form_coupon((int) $form_id, (array) $model->getFormSettings($form_id), (array) $clearedFields, (int) $sentFromPopup) : '';
      $answer = ['message' => $coupon !== '' ? (string) preg_replace('/\{\{\s*coupon\.code[^}]*\}\}/', esc_html($coupon), (string) $resModelMsg) : $resModelMsg];
      if ($coupon !== '') {
        $answer['coupon'] = $coupon;
        $answer['coupon_until'] = function_exists('ppsgen_coupon_until') ? ppsgen_coupon_until($coupon) : '';
      }
      $redirectUrl = $model->getRedirectUrl();
      if (!empty($redirectUrl)) {
        $answer['redirect'] = $redirectUrl;
      }
      wp_send_json_success($answer);
    }
    wp_send_json_error();
    wp_die();
  }

  /** Settings › Forms: put the Captcha field into every form that has none (the owner's button, with a confirm) */
  public function addCaptchaToForms()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $n = $this->getModel()->addCaptchaToForms();
    wp_send_json_success(['added' => $n, 'left' => count($this->getModel()->formsWithoutCaptcha()), 'message' => sprintf(_n('The Captcha field was added to %d form.', 'The Captcha field was added to %d forms.', $n, 'popup-by-supsystic'), $n)]);
  }

  /** ALTCHA (Settings › Forms bot protection): a new challenge for a visitor's browser to solve. Public, read-only. */
  public function captchaChallenge()
  {
    nocache_headers();
    $s = CesCaptchaPpsgen::settings();
    $test = current_user_can('manage_options') && $this->getFrame()->core('request')->getVar('test', 'post');
    if ($s['type'] !== 'altcha' && !$test) {
      wp_send_json_error(['message' => 'off'], 404);
    }
    wp_send_json_success(CesCaptchaPpsgen::altchaChallenge());
  }

  /** Settings › Forms › "Test": checks a token with the keys typed on the page (saved or not). Admins only. */
  public function captchaTest()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $request = $this->getFrame()->core('request');
    $type = (string) $request->getVar('type', 'post');
    if (!in_array($type, CesCaptchaPpsgen::TYPES, true) || in_array($type, ['none', 'honeypot'], true)) {
      wp_send_json_error(['message' => __('Choose a check that has a widget to test.', 'popup-by-supsystic')]);
    }
    $post = [];
    foreach (['altcha', 'g-recaptcha-response', 'cf-turnstile-response', 'h-captcha-response'] as $k) {
      $v = isset($_POST[$k]) ? wp_unslash($_POST[$k]) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a provider token, checked by the provider
      $post[$k] = is_string($v) ? trim($v) : '';
    }
    $s = [
      'type' => $type,
      'site' => trim((string) $request->getVar('site', 'post')),
      'secret' => trim((string) wp_unslash($_POST['secret'] ?? '')), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sent only to the provider
      'score' => (float) ($request->getVar('score', 'post') !== '' ? $request->getVar('score', 'post') : 0.5),
    ];
    if ($type !== 'altcha' && ($s['site'] === '' || $s['secret'] === '')) {
      wp_send_json_error(['message' => __('Enter both keys first.', 'popup-by-supsystic')]);
    }
    $res = CesCaptchaPpsgen::verify($s, $post, (string) $request->getServerVar('REMOTE_ADDR'));
    $extra = $res[2] ?? [];
    if (!empty($res[0])) {
      if ($type === 'altcha') {
        wp_send_json_success(['message' => __('It works: the task was solved here and checked on your server.', 'popup-by-supsystic')]);
      }
      wp_send_json_success(['message' => isset($extra['score']) ? sprintf(__('It works. Score of this visit: %s', 'popup-by-supsystic'), number_format_i18n((float) $extra['score'], 1)) : __('It works: the check passed and the secret key is right.', 'popup-by-supsystic')]);
    }
    $codes = !empty($extra['codes']) ? implode(', ', array_map('sanitize_text_field', (array) $extra['codes'])) : '';
    wp_send_json_error(['message' => $res[1] . ($codes !== '' ? ' (' . $codes . ')' : '')]);
  }

  public function renderPreview()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = $this->getFrame()->core('helper')->prepareRequestPayloadData();
    if (!empty($this->getFrame()->core('request')->getVar('obj_id', 'post'))) {
      $data['form']['obj_id'] = $this->getFrame()->core('request')->getVar('obj_id', 'post');
    }
    $res = $this->getView()->renderPreview($data['form']);
    if (!empty($res)) {
      wp_send_json_success(['preview' => $res['html'], 'css' => $res['css'], 'styles' => $res['styles'], 'scripts' => $res['scripts'], 'inline_scripts' => $res['inline_scripts']]);
    }
    wp_send_json_error();
    wp_die();
  }

  // ---- Cd A/B test of a form (the Submissions tab's A/B card): modules/popup/ab.php CesAbPpsgen::ajax -----------------
  public function abAddVariant()
  {
    require_once PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php';
    CesAbPpsgen::ajax('form', 'add', $this->getModel());
  }

  public function abSave()
  {
    require_once PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php';
    CesAbPpsgen::ajax('form', 'save', $this->getModel());
  }

  public function abUseWinner()
  {
    require_once PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php';
    CesAbPpsgen::ajax('form', 'winner', $this->getModel());
  }

  public function abRemoveVariant()
  {
    require_once PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php';
    CesAbPpsgen::ajax('form', 'remove', $this->getModel());
  }

  /**
   * CES 2.3.0, the popup editor's form card: the form's name, its fields and where else it is used (other popups, pages:
   * an edit changes them too). POST form_id, popup_id (the popup being edited, not counted).
   */
  public function formPanelCard()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('You are not allowed to do this.', 'popup-by-supsystic')], 403);
    }
    global $wpdb;
    $p = $wpdb->prefix;
    $id = absint($_POST['form_id'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
    $popupId = absint($_POST['popup_id'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
    $form = $id ? $wpdb->get_row($wpdb->prepare("SELECT id, name FROM {$p}ppsgen_forms WHERE id = %d", $id), ARRAY_A) : null;
    if (!$form) {
      wp_send_json_error(['message' => __('No such form.', 'popup-by-supsystic')], 404);
    }
    $fields = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}ppsgen_form_fields WHERE form_id = %d AND settings NOT LIKE %s", $id, '%' . $wpdb->esc_like('"field_type":"submit"') . '%'));
    // other popups with this form in one of their form elements
    $popups = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT popup_id, settings FROM {$p}ppsgen_popup_fields WHERE type = 'form' AND popup_id <> %d", $popupId), ARRAY_A) as $row) {
      $s = json_decode((string) $row['settings'], true);
      if (is_array($s) && (int) ($s['form_id'] ?? 0) === $id) {
        $popups[(int) $row['popup_id']] = true;
      }
    }
    // pages: its shortcode or block in the content, or a page builder's copy of either
    $like = '%' . $wpdb->esc_like('ces-form') . '%';
    $re = '/ces-form[^\]>]*?(?:\bid|formId|form_id)\W{1,4}' . $id . '\b/';
    $pages = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status NOT IN ('trash', 'auto-draft', 'inherit') AND post_type NOT IN ('revision', 'nav_menu_item') AND post_content LIKE %s", $like), ARRAY_A) as $post) {
      if (preg_match($re, (string) $post['post_content'])) {
        $pages[(int) $post['ID']] = true;
      }
    }
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", $like), ARRAY_A) as $meta) {
      if (preg_match($re, (string) $meta['meta_value'])) {
        $pages[(int) $meta['post_id']] = true;
      }
    }
    $edit = admin_url('admin.php?page=ppsgen&tab=form_edit&id=' . $id);
    $np = count($popups);
    $ng = count($pages);
    $popupsText = sprintf(_n('%d popup', '%d popups', $np, 'popup-by-supsystic'), $np);
    $pagesText = sprintf(_n('%d page', '%d pages', $ng, 'popup-by-supsystic'), $ng);
    if ($np && $ng) {
      $used = sprintf(__('Also in %1$s and %2$s: your changes show there too.', 'popup-by-supsystic'), $popupsText, $pagesText);
    } elseif ($np || $ng) {
      $used = sprintf(__('Also in %s: your changes show there too.', 'popup-by-supsystic'), $np ? $popupsText : $pagesText);
    } else {
      $used = __('Only this popup uses it.', 'popup-by-supsystic');
    }
    wp_send_json_success([
      'id' => $id,
      'name' => (string) $form['name'],
      'fields' => $fields,
      'fields_text' => sprintf(_n('%d field', '%d fields', $fields, 'popup-by-supsystic'), $fields),
      'popups' => $np,
      'pages' => $ng,
      'used_text' => $used,
      'edit_url' => $edit,
      'panel_url' => add_query_arg('ppsgen_embed', '1', $edit),
    ]);
  }

  /** CES 2.3.0, the popup editor's "+ New form": an empty form (email + its button, in the Brand kit look). POST name. */
  public function formPanelNew()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('You are not allowed to do this.', 'popup-by-supsystic')], 403);
    }
    if (!class_exists('CesAiPpsgen')) {
      wp_send_json_error(['message' => __('The form was not created.', 'popup-by-supsystic')]);
    }
    CesAiPpsgen::tools(); // the blank-form builder the AI uses too (fields from Contacts, the Brand kit look)
    $name = sanitize_text_field(wp_unslash($_POST['name'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
    $id = CesAiBlankPpsgen::form($name !== '' ? $name : __('New form', 'popup-by-supsystic'), ['email'], '', true);
    if (!$id) {
      wp_send_json_error(['message' => __('The form was not created.', 'popup-by-supsystic')]);
    }
    global $wpdb;
    wp_send_json_success(['id' => $id, 'name' => (string) $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}ppsgen_forms WHERE id = %d", $id))]);
  }
}
