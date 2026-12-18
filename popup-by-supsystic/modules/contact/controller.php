<?php

if (!defined('ABSPATH')) {
  exit();
}

class ContactControllerPpsgen extends BaseControllerPpsgen
{
  public function editContact()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = $this->getFrame()->core('request')->getVar('data', 'post');
    $data = $this->getModel()->keepTextareaLineBreaks($data);
    $obj_id = $this->getFrame()->core('request')->getVar('obj_id', 'post');
    if (empty($data) || empty($data['contact']['contact_fields'])) {
      wp_send_json_error();
      wp_die();
    }
    $validator = $this->getFrame()->getCfv();
    if (!$validator->validate($data['contact']['contact_fields'])) {
      $errors = $validator->getErrors();
      wp_send_json_error(['fields_error' => $errors]);
    }
    $model = $this->getModel();
    $res = $model->editContact($data, $obj_id);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success') {
      if (!empty($obj_id)) {
        wp_send_json_success(['message' => $resModelMsg]);
      } else {
        wp_send_json_success(['message' => $resModelMsg, 'obj_id' => $res]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function editContactOptions()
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
    $data = $this->getModel()->sanitizeContactOptionsPayload((array) $data);
    $res = $this->getModel()->updateOptions($data, 'options');
    if (!empty($res)) {
      wp_send_json_success(['message' => __('Data is updated!', 'popup-by-supsystic')]);
    } else {
      wp_send_json_error();
    }
    wp_die();
  }

  public function runManualSuspiciousActivityScan()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    if (!$this->getFrame()->useModule('eca')) {
      wp_send_json_error(['message' => __('Email Campaigns module is not active.', 'popup-by-supsystic')]);
      wp_die();
    }
    $data = $this->getFrame()->core('request')->getVar('data', 'post');
    $data = is_array($data) ? $this->getModel()->sanitizeContactOptionsPayload($data) : [];
    if (!empty($data)) {
      $this->getModel()->updateOptions($data, 'options');
    }
    $result = $this->getFrame()->getModule('eca')->getModel()->runManualSuspiciousActivityScan();
    $ecaModel = $this->getFrame()->getModule('eca')->getModel();
    if ($ecaModel->getStatus() === 'error') {
      wp_send_json_error(['message' => $ecaModel->getMessage()]);
      wp_die();
    }
    wp_send_json_success([
      'message' => $ecaModel->getMessage(),
      'result' => $result,
    ]);
    wp_die();
  }

  public function importGenerateContacts()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = $this->getFrame()->core('request')->getVar('data', 'post');
    if (empty($data['contact_migration'])) {
      wp_send_json_error();
      wp_die();
    }
    $model = $this->getModel();
    $res = $model->importGenerateContacts($data['contact_migration']);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success') {
      wp_send_json_success(['message' => $resModelMsg, 'proOffer' => (string) ($GLOBALS['ppsgen_pro_offer_after'] ?? '')]);
    }
    wp_send_json_error();
    wp_die();
  }

  public function importGenerateWooContacts()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = isset($_POST['data']['woo_contact_migration']) ? wp_unslash($_POST['data']['woo_contact_migration']) : [];
    if (empty($data) || !is_array($data)) {
      wp_send_json_error();
      wp_die();
    }
    $model = $this->getModel();
    $res = $model->importGenerateWooContacts($data);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success') {
      wp_send_json_success(['message' => $resModelMsg, 'result' => $res, 'proOffer' => (string) ($GLOBALS['ppsgen_pro_offer_after'] ?? '')]);
    }
    wp_send_json_error();
    wp_die();
  }

  public function saveContactAutoImportSettings()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $source = isset($_POST['autoimport_source']) ? sanitize_key(wp_unslash($_POST['autoimport_source'])) : '';
    $enabled = !empty($_POST['autoimport_enabled']) ? 1 : 0;
    $data = isset($_POST['data']) && is_array($_POST['data']) ? wp_unslash($_POST['data']) : [];
    if (empty($source) || empty($data)) {
      wp_send_json_error();
      wp_die();
    }
    $model = $this->getModel();
    $result = $model->saveContactAutoImportSettings($source, $data, (bool) $enabled);
    if ($model->getStatus() === 'error') {
      wp_send_json_error(['message' => $model->getMessage()]);
      wp_die();
    }
    wp_send_json_success([
      'message' => $model->getMessage(),
      'enabled' => !empty($result['enabled']),
      'source' => $source,
    ]);
    wp_die();
  }

  public function importCsvContacts()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = $this->getFrame()->core('request')->getVar('data', 'post');
    if (empty($data['contact_migration'])) {
      wp_send_json_error();
      wp_die();
    }
    if (empty($_FILES['data']['name']['contact_migration']['csv_file']) || empty($_FILES['data']['tmp_name']['contact_migration']['csv_file'])) {
      wp_send_json_error(['message' => esc_html__('No CSV uploaded', 'popup-by-supsystic')]);
      wp_die();
    }
    // Security checks for uploaded file
    $file['file'] = isset($_FILES['data']['tmp_name']['contact_migration']['csv_file']) ? sanitize_text_field($_FILES['data']['tmp_name']['contact_migration']['csv_file']) : '';
    $file['name'] = isset($_FILES['data']['name']['contact_migration']['csv_file']) ? sanitize_file_name($_FILES['data']['name']['contact_migration']['csv_file']) : '';
    $file['size'] = isset($_FILES['data']['size']['contact_migration']['csv_file']) ? intval($_FILES['data']['size']['contact_migration']['csv_file']) : 0;
    $model = $this->getModel();
    $res = $model->importCsvContacts($data['contact_migration'], $file);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
    }
    if ($resModel == 'success') {
      wp_send_json_success(['message' => $resModelMsg, 'proOffer' => (string) ($GLOBALS['ppsgen_pro_offer_after'] ?? '')]);
    }
    wp_send_json_error();
    wp_die();
  }

  public function deleteContact()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj)) {
      $res = $this->getModel()->deleteContact($obj);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Contact is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function verifyContact()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    if (!empty($obj)) {
      $res = $this->getModel()->verifyContact($obj);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Contact Now is Verified', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function verifySubmit()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $obj = $this->getFrame()->core('request')->getVar('obj', 'post');
    $rewrite = $this->getFrame()->core('request')->getVar('rewrite', 'post');
    $rewrite = !empty($rewrite) ? true : false;
    if (!empty($obj)) {
      $res = $this->getModel()->verifySubmit($obj, $rewrite);
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Submit Now is Verified', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function clearContactFieldsAndTagsLogs()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $contactId = (int) $this->getFrame()->core('request')->getVar('contact_id', 'post');
    if (empty($contactId)) {
      wp_send_json_error(['message' => __('Contact ID is required.', 'popup-by-supsystic')]);
      wp_die();
    }
    $res = $this->getModel()->clearContactFieldsAndTagsLogs($contactId);
    if ($res) {
      wp_send_json_success(['message' => __('Fields and tags logs were cleared.', 'popup-by-supsystic')]);
      wp_die();
    }
    wp_send_json_error(['message' => __('Failed to clear fields and tags logs.', 'popup-by-supsystic')]);
    wp_die();
  }

  public function deleteContactList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $objs = $this->getFrame()->core('request')->getVar('objs', 'post');
    if (!empty($objs) && is_array($objs)) {
      foreach ($objs as $obj) {
        $res = $this->getModel()->deleteContact((int) $obj);
      }
      if (!empty($res)) {
        wp_send_json_success(['message' => __('Contact List is Deleted', 'popup-by-supsystic')]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  public function bulkAddTagsToContacts()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $contactIds = isset($_POST['contact_ids']) && is_array($_POST['contact_ids']) ? wp_unslash($_POST['contact_ids']) : [];
    $tagIds = isset($_POST['tag_ids']) && is_array($_POST['tag_ids']) ? wp_unslash($_POST['tag_ids']) : [];
    if (empty($contactIds) || empty($tagIds)) {
      wp_send_json_error(['message' => __('Please select contacts and at least one tag.', 'popup-by-supsystic')]);
      wp_die();
    }
    $model = $this->getModel();
    $result = $model->bulkAddTagsToContacts($contactIds, $tagIds, 'admin');
    if ($model->getStatus() === 'error') {
      wp_send_json_error(['message' => $model->getMessage()]);
      wp_die();
    }
    wp_send_json_success([
      'message' => $model->getMessage(),
      'result' => $result,
    ]);
    wp_die();
  }

  public function bulkDeleteTagsFromContacts()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $contactIds = isset($_POST['contact_ids']) && is_array($_POST['contact_ids']) ? wp_unslash($_POST['contact_ids']) : [];
    $tagIds = isset($_POST['tag_ids']) && is_array($_POST['tag_ids']) ? wp_unslash($_POST['tag_ids']) : [];
    if (empty($contactIds) || empty($tagIds)) {
      wp_send_json_error(['message' => __('Please select contacts and at least one tag.', 'popup-by-supsystic')]);
      wp_die();
    }
    $model = $this->getModel();
    $result = $model->bulkDeleteTagsFromContacts($contactIds, $tagIds, 'admin');
    if ($model->getStatus() === 'error') {
      wp_send_json_error(['message' => $model->getMessage()]);
      wp_die();
    }
    wp_send_json_success([
      'message' => $model->getMessage(),
      'result' => $result,
    ]);
    wp_die();
  }

  public function searchContactLookup()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $query = $this->getFrame()->core('request')->getVar('query', 'post', '');
    $limit = (int) $this->getFrame()->core('request')->getVar('limit', 'post', 10);
    $items = $this->getModel()->searchContactLookupItems((string) $query, $limit);
    wp_send_json_success([
      'items' => $items,
    ]);
    wp_die();
  }

  // CES 2.3.0 (B204): the contact card's tag editor: tags whose name has the text (20 at most)
  public function searchContactTagsLookup()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    global $wpdb;
    $query = trim(sanitize_text_field((string) $this->getFrame()->core('request')->getVar('query', 'post', '')));
    $items = [];
    if ($query !== '') {
      $like = '%' . $wpdb->esc_like($query) . '%';
      $starts = $wpdb->esc_like($query) . '%';
      $rows = $wpdb->get_results($wpdb->prepare("SELECT id, slug FROM {$wpdb->prefix}ppsgen_contact_tags WHERE slug LIKE %s ORDER BY (slug LIKE %s) DESC, slug ASC LIMIT 20", $like, $starts), ARRAY_A);
      foreach ((array) $rows as $row) {
        $items[] = ['id' => (int) $row['id'], 'label' => (string) $row['slug']];
      }
    }
    wp_send_json_success(['items' => $items]);
  }

  // CES 2.3.0 (B204): a new tag from the contact card's tag editor (an existing one with that slug is returned as it is)
  public function createContactTagLookup()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    global $wpdb;
    $slug = sanitize_title((string) $this->getFrame()->core('request')->getVar('name', 'post', ''));
    if ($slug === '') {
      wp_send_json_error(['message' => esc_html__('Please enter a tag name.', 'popup-by-supsystic')]);
    }
    $table = $wpdb->prefix . 'ppsgen_contact_tags';
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE slug = %s LIMIT 1", $slug));
    if (!$id) {
      $now = current_time('mysql');
      $wpdb->insert($table, ['slug' => $slug, 'created_at' => $now, 'updated_at' => $now]);
      $id = (int) $wpdb->insert_id;
    }
    if (!$id) {
      wp_send_json_error(['message' => esc_html__('The tag could not be created.', 'popup-by-supsystic')]);
    }
    wp_send_json_success(['id' => $id, 'label' => $slug]);
  }

  // B223: "Mark email as deliverable" on a bounced contact: its delivery-failure mark and its bounce tags go, so
  // newsletters and automation emails go to it again (a new permanent failure marks it again)
  public function markContactDeliverable()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $id = (int) $this->getFrame()->core('request')->getVar('id', 'post');
    if ($id <= 0) {
      wp_send_json_error();
    }
    require_once dirname(__FILE__) . '/bounce.php';
    CesBouncePpsgen::markDeliverable($id);
    wp_send_json_success(['bounced' => CesBouncePpsgen::isBounced($id)]);
  }

  // CES 2.3.0 (B203): Options › "Link a contact to a specified WP user" finds users as you type (by name, login, email
  // or ID), ten at a time: no list of every user on the site
  public function searchWpUserLookup()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $query = trim(sanitize_text_field((string) $this->getFrame()->core('request')->getVar('query', 'post', '')));
    $limit = max(1, min(10, (int) $this->getFrame()->core('request')->getVar('limit', 'post', 10)));
    $items = [];
    if ($query !== '') {
      $found = [];
      if (ctype_digit($query) && ($byId = get_userdata((int) $query))) {
        $found[(int) $byId->ID] = $byId;
      }
      $users = get_users([
        'search' => '*' . $query . '*',
        'search_columns' => ['user_login', 'user_email', 'user_nicename', 'display_name'],
        'number' => $limit,
        'orderby' => 'display_name',
        'fields' => ['ID', 'display_name', 'user_email', 'user_login'],
      ]);
      foreach ((array) $users as $user) {
        $found[(int) $user->ID] = $user;
      }
      foreach (array_slice($found, 0, $limit, true) as $id => $user) {
        $items[] = ['id' => (int) $id, 'label' => $this->getModel()->wpUserLabel($user)];
      }
    }
    wp_send_json_success(['items' => $items]);
  }

  public function exportContactList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => esc_html__('Permission denied.', 'popup-by-supsystic')]);
      wp_die();
    }
    $objs = $this->getFrame()->core('request')->getVar('objs', 'post');
    $objs = !empty($objs) && is_array($objs) ? array_map('intval', $objs) : [];
    $model = $this->getModel();
    $result = $model->exportContactList($objs);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel === 'error') {
      wp_send_json_error(['message' => $resModelMsg]);
      wp_die();
    }
    // CES 2.3.0: the CSV comes from memory (no file in the uploads folder)
    if ($resModel === 'success' && isset($result['content']) && !empty($result['file_name'])) {
      nocache_headers();
      header('Content-Type: text/csv; charset=UTF-8');
      header('Content-Disposition: attachment; filename="' . sanitize_file_name((string) $result['file_name']) . '"');
      header('Content-Length: ' . strlen((string) $result['content']));
      echo (string) $result['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw CSV file output
      wp_die();
    }
    if ($resModel === 'success' && !empty($result['file_url']) && !empty($result['file_name'])) {
      $upload_dir = wp_upload_dir();
      $file_path = trailingslashit($upload_dir['path']) . $result['file_name'];
      require_once ABSPATH . 'wp-admin/includes/file.php';
      WP_Filesystem();
      global $wp_filesystem;
      if ($wp_filesystem->exists($file_path)) {
        $content = $wp_filesystem->get_contents($file_path);
        if ($content !== false) {
          // Set headers for file download
          nocache_headers();
          header('Content-Type: text/csv; charset=UTF-8');
          header('Content-Disposition: attachment; filename="' . $result['file_name'] . '"');
          header('Content-Length: ' . strlen($content));
          // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe, raw CSV file output
          echo $content;
          $wp_filesystem->delete($file_path);
          wp_die();
        }
      }
    }
    wp_send_json_error(['message' => esc_html__('Failed to export contacts.', 'popup-by-supsystic')]);
    wp_die();
  }

  public function loadContactEmailThread()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $contactId = (int) $this->getFrame()->core('request')->getVar('contact_id', 'post');
    $mailConfigId = (int) $this->getFrame()->core('request')->getVar('mail_config_id', 'post');
    if (empty($contactId)) {
      wp_send_json_error(['message' => __('Contact ID is required.', 'popup-by-supsystic')]);
      wp_die();
    }
    $threadData = $this->getModel()->getContactEmailThread($contactId, $mailConfigId);
    $html = $this->getView()->renderContactEmailChatThread($threadData);
    $incomingSummary = [
      'tracking_enabled' => false,
      'selected_unhandled_total' => 0,
      'selected_last_received_at' => '',
      'all_unhandled_total' => 0,
      'all_last_received_at' => '',
    ];
    if ($this->getFrame()->useModule('eca')) {
      $incomingSummary = $this->getFrame()->getModule('eca')->getModel()->getContactIncomingMailboxSummary($contactId, $mailConfigId);
    }
    $incomingSummaryHtml = $this->getView()->renderContactEmailChatIncomingSummary($incomingSummary);
    wp_send_json_success([
      'html' => $html,
      'suggested_subject' => (string) ($threadData['suggested_subject'] ?? ''),
      'incoming_summary' => $incomingSummary,
      'incoming_summary_html' => $incomingSummaryHtml,
    ]);
    wp_die();
  }

  public function getContactEmailMessageView()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $contactId = (int) $this->getFrame()->core('request')->getVar('contact_id', 'post');
    $mailConfigId = (int) $this->getFrame()->core('request')->getVar('mail_config_id', 'post');
    $mailboxKey = (string) $this->getFrame()->core('request')->getVar('mailbox_key', 'post');
    $messageId = (string) $this->getFrame()->core('request')->getVar('message_id', 'post');
    if (empty($contactId) || empty($mailboxKey) || $messageId === '') {
      wp_send_json_error(['message' => __('Email message parameters are incomplete.', 'popup-by-supsystic')]);
      wp_die();
    }
    $message = $this->getModel()->getContactEmailMessageView($contactId, $mailboxKey, $messageId, $mailConfigId);
    if (($message['status'] ?? 'error') !== 'success') {
      wp_send_json_error(['message' => (string) ($message['message'] ?? __('Unable to load email message.', 'popup-by-supsystic'))]);
      wp_die();
    }
    if ($this->getFrame()->useModule('eca') && ctype_digit($messageId)) {
      $this->getFrame()->getModule('eca')->getModel()->markIncomingMailboxMessageSeen($contactId, $mailConfigId, $mailboxKey, (int) $messageId);
    }
    wp_send_json_success([
      'html' => (string) ($message['html'] ?? ''),
      'seen' => !empty($message['seen']),
      'reply_subject' => (string) ($message['reply_subject'] ?? ''),
    ]);
    wp_die();
  }

  public function markContactIncomingEmailsHandled()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $contactId = (int) $this->getFrame()->core('request')->getVar('contact_id', 'post');
    $mailConfigId = (int) $this->getFrame()->core('request')->getVar('mail_config_id', 'post');
    if (empty($contactId) || !$this->getFrame()->useModule('eca')) {
      wp_send_json_error(['message' => __('Incoming email tracking is unavailable.', 'popup-by-supsystic')]);
      wp_die();
    }
    $handled = $this->getFrame()->getModule('eca')->getModel()->markContactIncomingEmailsHandled($contactId, $mailConfigId, get_current_user_id());
    $incomingSummary = $this->getFrame()->getModule('eca')->getModel()->getContactIncomingMailboxSummary($contactId, $mailConfigId);
    $incomingSummaryHtml = $this->getView()->renderContactEmailChatIncomingSummary($incomingSummary);
    wp_send_json_success([
      'message' => $handled > 0 ? __('Incoming emails were marked as handled.', 'popup-by-supsystic') : __('There are no pending incoming emails for this mailbox.', 'popup-by-supsystic'),
      'incoming_summary' => $incomingSummary,
      'incoming_summary_html' => $incomingSummaryHtml,
    ]);
    wp_die();
  }

  public function sendContactEmailMessage()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $contactId = (int) $this->getFrame()->core('request')->getVar('contact_id', 'post');
    $data = $this->getFrame()->core('request')->getVar('data', 'post');
    $payload = !empty($data['contact_email_chat']) && is_array($data['contact_email_chat']) ? $data['contact_email_chat'] : [];
    if (empty($contactId) || empty($payload)) {
      wp_send_json_error(['message' => __('Email data is required.', 'popup-by-supsystic')]);
      wp_die();
    }
    $result = $this->getModel()->sendContactEmailMessage($contactId, $payload);
    if (($result['status'] ?? 'error') !== 'success') {
      wp_send_json_error(['message' => (string) ($result['message'] ?? __('Failed to send the email.', 'popup-by-supsystic'))]);
      wp_die();
    }
    wp_send_json_success(['message' => (string) ($result['message'] ?? __('Email has been sent.', 'popup-by-supsystic'))]);
    wp_die();
  }

  public function markContactReplied()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $contactId = (int) $this->getFrame()->core('request')->getVar('contact_id', 'post');
    if (!$this->getModel()->markContactReplied($contactId)) {
      wp_send_json_error(['message' => __('Contact not found.', 'popup-by-supsystic')]);
    }
    wp_send_json_success([
      'message' => __('Marked as replied: follow-ups that stop on a reply won’t email this person again.', 'popup-by-supsystic'),
      'html' => $this->getView()->renderContactPreview($this->getModel()->getContactPreview($contactId)),
    ]);
  }

  public function addContactToAutomation()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $request = $this->getFrame()->core('request');
    $contactId = (int) $request->getVar('contact_id', 'post');
    $result = $this->getModel()->addContactToAutomation($contactId, (int) $request->getVar('chain_id', 'post'));
    if (empty($result['ok'])) {
      wp_send_json_error($result);
    }
    $result['html'] = $this->getView()->renderContactPreview($this->getModel()->getContactPreview($contactId));
    wp_send_json_success($result);
  }

  /** CES 2.3.0 contact list: how many contacts are in each state (left panel) */
  public function getContactStateCounts()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    require_once __DIR__ . '/states.php';
    wp_send_json_success(['counts' => ContactStatesPpsgen::counts($this->getModel())]);
  }

  public function getContactPreview()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $contactId = (int) $this->getFrame()->core('request')->getVar('contact_id', 'post');
    $preview = $this->getModel()->getContactPreview($contactId);
    if (empty($preview)) {
      wp_send_json_error(['message' => __('Contact not found.', 'popup-by-supsystic')]);
    }
    wp_send_json_success(['html' => $this->getView()->renderContactPreview($preview)]);
  }

  public function saveSavedContactList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $request = $this->getFrame()->core('request');
    $filters = json_decode(wp_unslash((string) $request->getVar('filters', 'post')), true);
    $result = $this->getModel()->saveSavedContactList((string) $request->getVar('name', 'post'), $filters);
    if (!empty($result['ok'])) {
      wp_send_json_success($result);
    }
    wp_send_json_error($result);
  }

  /**
   * CES 2.3.0 manual lists: put the ticked contacts in a list (an existing manual list, or a new one by name) or take
   * them out; also used by the contact panel (one contact) and returns the list and its count
   */
  public function manualListMembers()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $request = $this->getFrame()->core('request');
    $model = $this->getModel();
    $mode = (string) $request->getVar('mode', 'post') === 'remove' ? 'remove' : 'add';
    $listId = sanitize_key((string) $request->getVar('list_id', 'post'));
    // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above, integers only
    $ids = isset($_POST['contact_ids']) ? array_values(array_filter(array_map('intval', (array) wp_unslash($_POST['contact_ids'])))) : [];
    if (!$ids) {
      wp_send_json_error(['message' => __('Select at least one contact first.', 'popup-by-supsystic')]);
    }
    $newName = trim((string) $request->getVar('new_name', 'post'));
    if ($mode === 'add' && $listId === '' && $newName !== '') {
      $made = $model->createManualList($newName);
      if (empty($made['ok'])) {
        wp_send_json_error($made);
      }
      $listId = $made['id'];
    }
    $list = $model->getSavedContactList($listId);
    if (($list['kind'] ?? '') !== 'manual') {
      wp_send_json_error(['message' => __('Choose a list.', 'popup-by-supsystic')]);
    }
    if ($mode === 'add') {
      $n = $model->addContactsToManualList($listId, $ids);
      // translators: 1: how many contacts, 2: the list name
      $message = sprintf(_n('%1$d contact added to “%2$s”.', '%1$d contacts added to “%2$s”.', $n, 'popup-by-supsystic'), $n, $list['name']);
    } else {
      $n = $model->removeContactsFromManualList($listId, $ids);
      // translators: 1: how many contacts, 2: the list name
      $message = sprintf(_n('%1$d contact removed from “%2$s”.', '%1$d contacts removed from “%2$s”.', $n, 'popup-by-supsystic'), $n, $list['name']);
    }
    $out = ['list_id' => $listId, 'name' => $list['name'], 'count' => count($model->getManualListContactIds($listId)), 'changed' => $n, 'message' => $message];
    $contactId = (int) $request->getVar('preview_contact_id', 'post');
    if ($contactId > 0) {
      $out['html'] = $this->getView()->renderContactPreview($model->getContactPreview($contactId));
    }
    wp_send_json_success($out);
  }

  public function deleteSavedContactList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $this->getModel()->deleteSavedContactList(sanitize_key((string) $this->getFrame()->core('request')->getVar('list_id', 'post')));
    wp_send_json_success();
  }

  // CES 2.3.0: the pencil on a list renames it (lists are saved without a name prompt)
  public function renameSavedContactList()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $request = $this->getFrame()->core('request');
    $result = $this->getModel()->renameSavedContactList(sanitize_key((string) $request->getVar('list_id', 'post')), (string) $request->getVar('name', 'post'));
    if (!empty($result['ok'])) {
      wp_send_json_success($result);
    }
    wp_send_json_error($result);
  }
}
