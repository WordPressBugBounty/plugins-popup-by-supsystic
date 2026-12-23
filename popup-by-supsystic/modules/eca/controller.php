<?php

if (!defined('ABSPATH')) {
  exit();
}

class EcaControllerPpsgen extends BaseControllerPpsgen
{
  public function editTemplate()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = $this->getFrame()->core('helper')->prepareRequestPayloadData();

    $obj_id = $this->getFrame()->core('request')->getVar('obj_id', 'post');
    ppsgen_reject_locked_pro_item('eca_template', $obj_id);
    $model = $this->getModel();
    $res = $model->editTemplate($data, $obj_id);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success') {
      // version history (CES 2.3.0): what was just saved
      require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/versions.php';
      CesVersionsPpsgen::record('eca', (int) (!empty($obj_id) ? $obj_id : $res), is_array($data) ? $data : []);
      if (!empty($obj_id)) {
        wp_send_json_success(['message' => $resModelMsg]);
      } else {
        wp_send_json_success(['message' => $resModelMsg, 'obj_id' => $res]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function renderTemplatePreview()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = $this->getFrame()->core('helper')->prepareRequestPayloadData();
    $this->getView()->setLoadForPreview(true);
    $res = $this->getView()->renderTemplateByData($data);
    if (!empty($res)) {
      require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/brandkit.php';
      wp_send_json_success(['preview' => CesBrandKitPpsgen::fillEmailFooter((string) $res)]);
    }
    wp_send_json_error();
    wp_die();
  }

  public function renderChainPreview()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $template_id = $this->getFrame()->core('request')->getVar('template_id', 'post');
    $data = $this->getFrame()->core('helper')->prepareRequestPayloadData();
    $data['template_id'] = !empty($template_id) ? $template_id : 1;
    $this->getView()->setLoadForPreview(true);
    $res = $this->getView()->renderChainPreviewByData($data);
    if (!empty($res)) {
      require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/brandkit.php';
      wp_send_json_success(['preview' => CesBrandKitPpsgen::fillEmailFooter((string) $res)]);
    }
    wp_send_json_error();
    wp_die();
  }

  public function editTemplateOptions()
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

  public function editEcaOptions()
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
    if (!empty($data['eca']['eca_tracking_query_prefix']) && function_exists('ppsgen_sanitize_eca_tracking_query_prefix')) {
      $data['eca']['eca_tracking_query_prefix'] = ppsgen_sanitize_eca_tracking_query_prefix($data['eca']['eca_tracking_query_prefix']);
    }
    if (empty($data['eca']['eca_tracking_query_prefix']) && function_exists('ppsgen_get_default_eca_tracking_query_prefix')) {
      $data['eca']['eca_tracking_query_prefix'] = ppsgen_get_default_eca_tracking_query_prefix();
    }
    $res = $this->getModel()->updateOptions($data, 'options');
    if (!empty($res)) {
      wp_send_json_success(['message' => __('Data is updated!', 'popup-by-supsystic')]);
    } else {
      wp_send_json_error();
    }
    wp_die();
  }

  public function updateChainStepsOrder()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $steps = $this->getFrame()->core('request')->getVar('steps', 'post');
    if (empty($steps)) {
      wp_send_json_error();
      wp_die();
    }
    foreach ((array) $steps as $step) {
      ppsgen_reject_locked_pro_item('eca_chain', $this->getModel()->getChainIdByStepId($step['id'] ?? 0));
    }
    $res = $this->getModel()->updateChainStepsOrder($steps, 'options');
    if (!empty($res)) {
      wp_send_json_success(['message' => __('Data is updated!', 'popup-by-supsystic')]);
    } else {
      wp_send_json_error();
    }
    wp_die();
  }

  public function deleteTemplate()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj)) {
      $res = $this->getModel()->deleteTemplate($obj);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Template is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteTemplateList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $objs = $this->getFrame()->core('request')->getVar('objs', 'post');
    if (!empty($objs) && is_array($objs)) {
      foreach ($objs as $obj) {
        $res = $this->getModel()->deleteTemplate((int) $obj);
      }
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Template List is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteFlow()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj)) {
      $res = $this->getModel()->deleteFlows($obj);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Flow is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteFlowsList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $objs = $this->getFrame()->core('request')->getVar('objs', 'post');
    if (!empty($objs) && is_array($objs)) {
      foreach ($objs as $obj) {
        $res = $this->getModel()->deleteFlows((int) $obj);
      }
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Flow List is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteFlowsLogs()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj)) {
      $res = $this->getModel()->deleteFlowLog($obj);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Flow Log is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteFlowLogAll()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $res = $this->getModel()->deleteFlowLogAll();
    if ($res === true) {
      wp_send_json_success(['message' => __('Flows Logs is Deleted', 'popup-by-supsystic')]);
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteStepsEventList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $objs = $this->getFrame()->core('request')->getVar('objs', 'post');
    if (!empty($objs) && is_array($objs)) {
      foreach ($objs as $obj) {
        $res = $this->getModel()->deleteStepsEvent((int) $obj);
      }
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Steps Event Log List is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteStepsEvent()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj)) {
      $res = $this->getModel()->deleteStepsEvent($obj);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Steps Event Log is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteConversionList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $objs = $this->getFrame()->core('request')->getVar('objs', 'post');
    if (!empty($objs) && is_array($objs)) {
      $res = false;
      foreach ($objs as $obj) {
        $res = $this->getModel()->deleteConversion((int) $obj);
      }
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Conversion List is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteConversion()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj)) {
      $res = $this->getModel()->deleteConversion($obj);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Conversion is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteFlowsLogsList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $objs = $this->getFrame()->core('request')->getVar('objs', 'post');
    if (!empty($objs) && is_array($objs)) {
      foreach ($objs as $obj) {
        $res = $this->getModel()->deleteFlowLog((int) $obj);
      }
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Flow Logs List is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteChainStep()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $step_id = $this->getFrame()->core('request')->getVar('step_id', 'post');
    ppsgen_reject_locked_pro_item('eca_chain', $this->getModel()->getChainIdByStepId($step_id));
    if (!empty($step_id)) {
      $res = $this->getModel()->deleteStep($step_id);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Step is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function addNewChainStep()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $chain_id = $this->getFrame()->core('request')->getVar('chain_id', 'post');
    ppsgen_reject_locked_pro_item('eca_chain', $chain_id);
    if ($this->getModel()->isNewsletter($chain_id) && !empty($this->getModel()->getChainStep($chain_id))) {
      wp_send_json_error(['message' => __('A newsletter is a single email. Create an automation for a sequence of emails.', 'popup-by-supsystic')]);
    }
    // CES 2.3.0: no name prompt — a new step is "Email 3" (its type and number); renamed later in Step Name
    $step_name = trim(sanitize_text_field((string) $this->getFrame()->core('request')->getVar('step_name', 'post')));
    $step_name = $step_name !== '' ? $step_name : $this->getModel()->newChainStepName((int) $chain_id);
    if (!empty($chain_id)) {
      $res = $this->getModel()->addNewChainStep($chain_id, $step_name);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Step is Created', 'popup-by-supsystic'), 'step_id' => $res, 'name' => $step_name]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function saveChainStepFields()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $step_id = $this->getFrame()->core('request')->getVar('step_id', 'post');
    ppsgen_reject_locked_pro_item('eca_chain', $this->getModel()->getChainIdByStepId($step_id));
    $data = $this->getFrame()->core('helper')->prepareRequestPayloadData();

    $model = $this->getModel();
    $res = $model->saveChainStepFields($step_id, $data);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success') {
      wp_send_json_success(['message' => $resModelMsg]);
    }
    wp_send_json_error();
    wp_die();
  }

  public function unsubscribeContactAction()
  {
    check_ajax_referer('ppsgenAjaxNonceUnsubscribe', 'nonce_code');
    $data = $this->getFrame()->core('request')->getVar('data', 'post');
    if (empty($data['hash']) || empty($data['unsubscribe'])) {
      wp_send_json_error(['message' => __('Invalid request', 'popup-by-supsystic')]);
    }
    $decodedHash = $this->getModel()->parseUnsubscribeHash($data['hash']);
    if ($decodedHash === false) {
      wp_send_json_error(['message' => __('Invalid Hash', 'popup-by-supsystic')]);
    }
    if (!$this->getModel()->unsubscribeContact($decodedHash['contact_id'], $decodedHash['chain_id'], $decodedHash['step_id'] ?? 0)) {
      // Nothing to record (the flow was deleted): never say it worked when it did not
      wp_send_json_error(['message' => __('This unsubscribe link is no longer valid.', 'popup-by-supsystic')]);
    }
    wp_send_json_success(['message' => __('You have been successfully unsubscribed!', 'popup-by-supsystic')]);
  }

  public function saveChainStepOptions()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $step_id = $this->getFrame()->core('request')->getVar('step_id', 'post');
    ppsgen_reject_locked_pro_item('eca_chain', $this->getModel()->getChainIdByStepId($step_id));
    $data = $this->getFrame()->core('helper')->prepareRequestPayloadData();
    $model = $this->getModel();
    // CES 2.4.0: without PRO, the PRO-only step rules keep what is saved (the same check as the editor's)
    if (isset($data['chain']['step_options']) && is_array($data['chain']['step_options'])) {
      $data['chain']['step_options'] = $model->keepProOnlyValues('step', (int) $step_id, $data['chain']['step_options']);
    }
    $res = $model->saveChainStepOptions($step_id, $data);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success') {
      wp_send_json_success(['message' => $resModelMsg]);
    }
    wp_send_json_error();
    wp_die();
  }

  /** CES 2.3.0 automation list switch: the same Free rule as saving the automation with "active" on */
  public function setChainActive()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $request = $this->getFrame()->core('request');
    $chainId = (int) $request->getVar('obj', 'post');
    $active = (int) $request->getVar('active', 'post') ? 1 : 0;
    $model = $this->getModel();
    if ($active) {
      $conflict = $model->getAutomationConflict($chainId);
      if (!empty($conflict)) {
        if (function_exists('ppsgen_track_gateway')) {
          ppsgen_track_gateway('second_automation');
        }
        wp_send_json_error(['message' => sprintf(ppsgen_automation_limit_text('conflict_save'), $conflict['name']), 'conflict' => $conflict]);
      }
    }
    ppsgen_save_locked_pro_item_status('eca_chain', $chainId, (string) $active);
    if (!$chainId || !$model->setChainActive($chainId, $active)) {
      wp_send_json_error(['message' => __('The automation was not found.', 'popup-by-supsystic')]);
    }
    wp_send_json_success(['message' => $active ? __('Automation is running.', 'popup-by-supsystic') : __('Automation is off.', 'popup-by-supsystic')]);
  }

  // CES 2.3.0 Entry panel: "N contacts match now" for the saved rules or the unsaved values of the panel
  // (preview=1 also returns the first 20 of them for "See who")
  public function countEntryAudience()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $request = $this->getFrame()->core('request');
    $chainId = (int) $request->getVar('chain_id', 'post');
    if ($chainId <= 0) {
      wp_send_json_error(['message' => __('The automation was not found.', 'popup-by-supsystic')]);
    }
    // The rules apply as the active model applies them (PRO adds "verified only", field conditions and exit rules)
    $module = $this->getFrame()->getModule('ecaExt') ?: $this->getFrame()->getModule('eca');
    $model = $module->getModel();
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by normalizeEntrySettings()
    $posted = isset($_POST['data']['chain']['options']) && is_array($_POST['data']['chain']['options']) ? wp_unslash($_POST['data']['chain']['options']) : null;
    $counts = $model->countEntryAudience($chainId, $posted);
    if (!empty($request->getVar('preview', 'post'))) {
      $counts['people'] = $model->getEntryAudiencePreview($chainId, $posted, 20);
    }
    $counts['contacts_url'] = admin_url('admin.php?page=ppsgen&tab=contact_list&eca_entry=' . $chainId);
    wp_send_json_success($counts);
  }

  public function saveChainOptions()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $chain_id = $this->getFrame()->core('request')->getVar('chain_id', 'post');
    $data = $this->getFrame()->core('helper')->prepareRequestPayloadData();
    $model = $this->getModel();
    // Free runs 1 automation at a time: switching on a second one is the PRO moment
    if ((string) ($data['chain']['options']['active'] ?? '1') === '1') {
      $conflict = $model->getAutomationConflict((int) $chain_id);
      if (!empty($conflict)) {
        if (function_exists('ppsgen_track_gateway')) {
          ppsgen_track_gateway('second_automation');
        }
        wp_send_json_error([
          'message' => sprintf(ppsgen_automation_limit_text('conflict_save'), $conflict['name']),
          'conflict' => $conflict,
        ]);
      }
    }
    ppsgen_save_locked_pro_item_status('eca_chain', $chain_id, $data['chain']['options']['active'] ?? null);
    // CES 2.4.0: without PRO, the PRO-only automation rules keep what is saved (the same check as the editor's)
    if (isset($data['chain']['options']) && is_array($data['chain']['options'])) {
      $data['chain']['options'] = $model->keepProOnlyValues('chain', (int) $chain_id, $data['chain']['options']);
    }
    $res = $model->saveChainOptions($chain_id, $data);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success') {
      wp_send_json_success(['message' => $resModelMsg]);
    }
    wp_send_json_error();
    wp_die();
  }

    public function getChainStepData()
    {
      check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
      if (!current_user_can('manage_options')) {
        wp_send_json_error();
      }
      $request = $this->getFrame()->core('request');
      $step_id = $request->getVar('step_id', 'post');
      if (empty($step_id)) {
        wp_send_json_error();
      }
      $model = $this->getModel();
      $res = $model->getChainStepData($step_id);
      $resModel = $model->getStatus();
      $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success') {
      wp_send_json_success(['message' => $resModelMsg, 'data' => $res]);
    }
    wp_send_json_error();
    wp_die();
  }

  /** B217: the people of one email step by state (the step's Contacts tab) */
  public function getChainStepContacts()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $request = $this->getFrame()->core('request');
    $stepId = (int) $request->getVar('step_id', 'post');
    $state = sanitize_key((string) $request->getVar('state', 'post'));
    $search = sanitize_text_field((string) $request->getVar('search', 'post'));
    $page = max(1, (int) $request->getVar('page', 'post'));
    require_once PPSGEN_PLUGIN_DIR . 'modules/eca/stepcontacts.php';
    $res = $stepId > 0 ? CesStepContactsPpsgen::get($stepId, $state, mb_substr($search, 0, 100), $page) : [];
    if (!$res) {
      wp_send_json_error();
    }
    wp_send_json_success($res);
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
    return [$request->getVar('kind', 'post') === 's' ? 's' : 'a', $id, absint($request->getVar('period', 'post'))];
  }

  /** The Stats of a newsletter, an automation or a step (CES 2.3.2) */
  public function statsTab()
  {
    wp_send_json_success(CesEmailStatsTabPpsgen::data(...$this->statsRequest()));
  }

  public function statsCsv()
  {
    [$kind, $id, $period] = $this->statsRequest();
    wp_send_json_success(['name' => 'ces-' . ($kind === 's' ? 'email' : 'campaign') . "-{$id}-" . ($period ? $period . 'd-' : 'all-') . current_time('Y-m-d') . '.csv', 'csv' => CesEmailStatsTabPpsgen::csv($kind, $id, $period)]);
  }

  /** "Count sales" in the card of sales */
  public function statsSales()
  {
    $request = $this->statsRequest();
    CesSalesPpsgen::set((string) $this->getFrame()->core('request')->getVar('on', 'post') === '1');
    wp_send_json_success(CesEmailStatsTabPpsgen::data(...$request));
  }

  /** "Send to them": a draft copy of the newsletter for those who did not open it */
  public function statsQuiet()
  {
    [, $id] = $this->statsRequest();
    $copy = CesEmailStatsTabPpsgen::copyForQuiet($id);
    if (!$copy) {
      wp_send_json_error();
    }
    wp_send_json_success(['url' => admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . $copy)]);
  }

  public function resetChainStepLogs()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $step_id = (int) $this->getFrame()->core('request')->getVar('step_id', 'post');
    if (empty($step_id)) {
      wp_send_json_error();
    }
    $res = $this->getModel()->resetChainStepLogs($step_id);
    if ($res !== false) {
      wp_send_json_success(['message' => __('Step logs reset successfully.', 'popup-by-supsystic')]);
    }
    wp_send_json_error(['message' => __('Failed to reset step logs.', 'popup-by-supsystic')]);
    wp_die();
  }

  public function resetChainStepEvents()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $step_id = (int) $this->getFrame()->core('request')->getVar('step_id', 'post');
    if (empty($step_id)) {
      wp_send_json_error();
    }
    $res = $this->getModel()->resetChainStepEvents($step_id);
    if ($res !== false) {
      wp_send_json_success(['message' => __('Step events reset successfully.', 'popup-by-supsystic')]);
    }
    wp_send_json_error(['message' => __('Failed to reset step events.', 'popup-by-supsystic')]);
    wp_die();
  }

  public function resetChainLogs()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $chain_id = (int) $this->getFrame()->core('request')->getVar('chain_id', 'post');
    if (empty($chain_id)) {
      wp_send_json_error();
    }
    $res = $this->getModel()->resetChainLogs($chain_id);
    if ($res !== false) {
      wp_send_json_success(['message' => __('Campaign logs reset successfully.', 'popup-by-supsystic')]);
    }
    wp_send_json_error(['message' => __('Failed to reset campaign logs.', 'popup-by-supsystic')]);
    wp_die();
  }

  public function resetChainEvents()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $chain_id = (int) $this->getFrame()->core('request')->getVar('chain_id', 'post');
    if (empty($chain_id)) {
      wp_send_json_error();
    }
    $res = $this->getModel()->resetChainEvents($chain_id);
    if ($res !== false) {
      wp_send_json_success(['message' => __('Campaign events reset successfully.', 'popup-by-supsystic')]);
    }
    wp_send_json_error(['message' => __('Failed to reset campaign events.', 'popup-by-supsystic')]);
    wp_die();
  }

  public function exitChainContactFlow()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $flow_id = (int) $this->getFrame()->core('request')->getVar('flow_id', 'post');
    if (empty($flow_id)) {
      wp_send_json_error(['message' => __('Invalid flow.', 'popup-by-supsystic')]);
    }
    $res = $this->getModel()->exitFlowById($flow_id);
    if ($res) {
      wp_send_json_success(['message' => __('Contact flow exited successfully.', 'popup-by-supsystic')]);
    }
    wp_send_json_error(['message' => __('Unable to exit this flow.', 'popup-by-supsystic')]);
  }

  public function unsubscribeChainContactFlow()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $flow_id = (int) $this->getFrame()->core('request')->getVar('flow_id', 'post');
    if (empty($flow_id)) {
      wp_send_json_error(['message' => __('Invalid flow.', 'popup-by-supsystic')]);
    }
    $res = $this->getModel()->unsubscribeFlowById($flow_id);
    if ($res) {
      wp_send_json_success(['message' => __('Contact unsubscribed from flow successfully.', 'popup-by-supsystic')]);
    }
    wp_send_json_error(['message' => __('Unable to unsubscribe this flow.', 'popup-by-supsystic')]);
  }

  public function deleteChainContactFlow()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $flow_id = (int) $this->getFrame()->core('request')->getVar('flow_id', 'post');
    if (empty($flow_id)) {
      wp_send_json_error(['message' => __('Invalid flow.', 'popup-by-supsystic')]);
    }
    $res = $this->getModel()->deleteFlowByIdWithLog($flow_id);
    if ($res) {
      wp_send_json_success(['message' => __('Contact flow deleted successfully.', 'popup-by-supsystic')]);
    }
    wp_send_json_error(['message' => __('Unable to delete this flow.', 'popup-by-supsystic')]);
  }

  public function createChain()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    // CES 2.3.0: no name prompt — "Automation — <today>" (renamed later in the editor); a taken name gets " (2)"
    $chain_name = trim(sanitize_text_field((string) $this->getFrame()->core('request')->getVar('chain_name', 'post')));
    $chain_name = $this->getModel()->uniqueChainName($chain_name !== '' ? $chain_name : ppsgen_dated_name(__('Automation — %s', 'popup-by-supsystic')));
    if (!empty($chain_name)) {
      $res = $this->getModel()->createChain($chain_name);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Campaign is Created', 'popup-by-supsystic'), 'obj_id' => $res]);
      }
    }
    wp_send_json_error();
    wp_die();
  }
  public function deleteChainList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $objs = $this->getFrame()->core('request')->getVar('objs', 'post');
    if (!empty($objs) && is_array($objs)) {
      foreach ($objs as $obj) {
        $res = $this->getModel()->deleteChain((int) $obj);
      }
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Campaign List is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }
  public function deleteChain()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj)) {
      $res = $this->getModel()->deleteChain($obj);
      if (!empty($res)) {
      wp_send_json_success(['message' => __('Campaign is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function duplicateChain()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj_id = $this->getFrame()->core('request')->getVar('obj', 'post');
    ppsgen_reject_locked_pro_item('eca_chain', $obj_id);
    $model = $this->getModel();
    $res = $model->duplicateChain($obj_id);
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

  // CRON - Run Flow Main Cron Logic 'ppsgen_cron_eca_runEcaFlowCron'
  public function runEcaFlowCron()
  {
    if (!(defined('DOING_CRON') && DOING_CRON)) {
      return;
    }
    $this->getModel()->runEcaFlowCron();
  }

  // CRON - Apply Chain Conditions to Contacts (Entry/Exit) 'ppsgen_cron_eca_runEcaApplyChainToContactsCron'
  public function runEcaApplyChainToContactsCron()
  {
    if (!(defined('DOING_CRON') && DOING_CRON)) {
      return;
    }
    $this->getModel()->runEcaApplyChainToContactsCron();
  }

  // CRON - Apply Chain Conditions to Contacts (Entry/Exit) 'ppsgen_cron_eca_runEcaSendEmailCron'
  public function runEcaSendEmailCron()
  {
    if (!(defined('DOING_CRON') && DOING_CRON)) {
      return;
    }
    $this->getModel()->runEcaSendEmailCron();
  }

  // CRON - Scan mailbox for bounced emails 'ppsgen_cron_eca_runEcaAutoBounceCron'
  public function runEcaAutoBounceCron()
  {
    if (!(defined('DOING_CRON') && DOING_CRON)) {
      return;
    }
    $this->getModel()->runEcaAutoBounceCron();
  }

  public function applyChainToContacts()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $chainId = (int) $this->getFrame()->core('request')->getVar('chain_id', 'post');
    if ($chainId <= 0) {
      wp_send_json_error();
    }
    $cronChainId = $this->getModel()->getOption('ppsgen_eca_apply_chain_id', 'cron', 0, 'eca');
    if (!empty($cronChainId) && $cronChainId != $chainId) {
      wp_send_json_error(['message' => 'wait_for_other_chain']);
    }
    $cronStatus = $this->getModel()->getOption('ppsgen_eca_apply_chain_status', 'cron', 0, 'eca');
    if (!empty($cronStatus) && $cronStatus == 'processing') {
      wp_send_json_error(['message' => 'already_running']);
    }
    $this->getModel()->updateOption('ppsgen_eca_apply_chain_id', 'cron', $chainId, 0, 'eca', 'json');
    $this->getModel()->updateOption('ppsgen_eca_apply_chain_status', 'cron', 'processing', 0, 'eca', 'json');
    wp_send_json_success();
  }

  public function applyChainToContactsProgress()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $chainId = (int) $this->getFrame()->core('request')->getVar('chain_id', 'post');
    if ($chainId <= 0) {
      wp_send_json_error();
    }
    $cronChainId = $this->getModel()->getOption('ppsgen_eca_apply_chain_id', 'cron', 0, 'eca');
    if (!empty($cronChainId) && $cronChainId != $chainId) {
      wp_send_json_error(['message' => 'wait_for_other_chain']);
    }
    $cronStatus = $this->getModel()->getOption('ppsgen_eca_apply_chain_status', 'cron', 0, 'eca');
    if (!empty($cronStatus) && $cronStatus == 'processing') {
      $progress = $this->getModel()->applyChainGetProgress();
      wp_send_json_success(['status' => $progress['status'], 'total' => $progress['total'], 'processed' => $progress['processed']]);
    }
    if (!empty($cronStatus) && $cronStatus == 'done') {
      wp_send_json_success(['status' => 'done']);
    }
  }

  public function deleteUndeliveredEmails()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    if (empty($this->getFrame()->getModule('dashboard')->getModel()->getBounceMailConfigs())) {
      wp_send_json_error(['message' => __('Bounce email processing requires a mail config that can read the mailbox. PHP mail() does not support bounce tracking.', 'popup-by-supsystic')]);
    }
    $res = $this->getModel()->deleteUndeliveredEmails();
    if (!empty($res['error'])) {
      wp_send_json_error(['message' => esc_html($res['error'])]);
    }
    wp_send_json_success(['data' => $res]);
  }

  public function duplicateTemplate()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj_id = $this->getFrame()->core('request')->getVar('obj', 'post');
    ppsgen_reject_locked_pro_item('eca_template', $obj_id);
    $model = $this->getModel();
    $res = $model->duplicateTemplate($obj_id);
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

  //=====================================
  //       NEWSLETTERS
  //=====================================

  protected function checkNewsletterRequest(): int
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $chainId = (int) $this->getFrame()->core('request')->getVar('chain_id', 'post');
    if ($chainId <= 0 || !$this->getModel()->isNewsletter($chainId)) {
      wp_send_json_error(['message' => __('Newsletter not found.', 'popup-by-supsystic')]);
    }
    // A frozen PRO newsletter can still be sent, scheduled and tested; only changing it needs a renewal
    return $chainId;
  }

  protected function sendNewsletterResult(array $result): void
  {
    if (!empty($result['ok'])) {
      wp_send_json_success(['message' => $result['message'] ?? '']);
    }
    wp_send_json_error(['message' => $result['message'] ?? __('An error occurred.', 'popup-by-supsystic')]);
  }

  // Newsletters never count toward the Free automation limit
  public function createNewsletter()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    // CES 2.3.0: no name prompt — "Newsletter — <today>" (renamed later in the editor); a taken name gets " (2)"
    $name = trim(sanitize_text_field((string) $this->getFrame()->core('request')->getVar('chain_name', 'post')));
    $name = $this->getModel()->uniqueChainName($name !== '' ? $name : ppsgen_dated_name(__('Newsletter — %s', 'popup-by-supsystic')));
    $chainId = $this->getModel()->createNewsletter($name);
    if (empty($chainId)) {
      wp_send_json_error(['message' => __('The newsletter could not be created.', 'popup-by-supsystic')]);
    }
    wp_send_json_success(['message' => __('Newsletter is created', 'popup-by-supsystic'), 'obj_id' => $chainId]);
  }

  public function sendNewsletterNow()
  {
    $chainId = $this->checkNewsletterRequest();
    $this->sendNewsletterResult($this->getModel()->sendNewsletterNow($chainId));
  }

  public function scheduleNewsletter()
  {
    $chainId = $this->checkNewsletterRequest();
    $sendAt = (string) $this->getFrame()->core('request')->getVar('send_at', 'post');
    // datetime-local value in the site's timezone
    $date = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $sendAt, wp_timezone());
    if (!$date) {
      wp_send_json_error(['message' => __('Pick a date and time.', 'popup-by-supsystic')]);
    }
    $timestamp = strtotime($date->format('Y-m-d H:i:s'));
    $this->sendNewsletterResult($this->getModel()->scheduleNewsletter($chainId, (int) $timestamp));
  }

  public function setNewsletterList()
  {
    $chainId = $this->checkNewsletterRequest();
    ppsgen_reject_locked_pro_item('eca_chain', $chainId);
    $listId = sanitize_key((string) $this->getFrame()->core('request')->getVar('list_id', 'post'));
    $this->sendNewsletterResult($this->getModel()->setNewsletterList($chainId, $listId));
  }

  // Tagging clickers is a PRO step option today; Free sees it as an upgrade in the panel
  public function setNewsletterClickTag()
  {
    $chainId = $this->checkNewsletterRequest();
    ppsgen_reject_locked_pro_item('eca_chain', $chainId);
    $dashboardModel = $this->getFrame()->getModule('dashboard')->getModel();
    $frozen = function_exists('ppsgen_is_pro_license_frozen') && ppsgen_is_pro_license_frozen();
    if (!$dashboardModel->isProAddonActive() || $frozen) {
      wp_send_json_error(['message' => __('Tagging people who click is a PRO feature.', 'popup-by-supsystic')]);
    }
    $this->sendNewsletterResult($this->getModel()->setNewsletterClickTag($chainId, (string) $this->getFrame()->core('request')->getVar('tag', 'post')));
  }

  public function setNewsletterExtras()
  {
    $chainId = $this->checkNewsletterRequest();
    ppsgen_reject_locked_pro_item('eca_chain', $chainId);
    $request = $this->getFrame()->core('request');
    $this->sendNewsletterResult($this->getModel()->setNewsletterExtras(
      $chainId,
      (string) $request->getVar('preview_text', 'post'),
      (string) $request->getVar('reply_to', 'post'),
      !empty($request->getVar('utm', 'post'))
    ));
  }

  public function cancelNewsletterSchedule()
  {
    $chainId = $this->checkNewsletterRequest();
    $this->sendNewsletterResult($this->getModel()->cancelNewsletterSchedule($chainId));
  }

  public function sendNewsletterTest()
  {
    $chainId = $this->checkNewsletterRequest();
    $user = wp_get_current_user();
    $to = !empty($user->user_email) ? (string) $user->user_email : (string) get_bloginfo('admin_email');
    $this->sendNewsletterResult($this->getModel()->sendNewsletterTest($chainId, $to));
  }
}
