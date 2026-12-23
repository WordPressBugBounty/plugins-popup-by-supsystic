<?php

if (!defined('ABSPATH')) {
  exit();
}

class DashboardControllerPpsgen extends BaseControllerPpsgen
{
  public function editDashboardOptions()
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

  public function activateModule()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    // CES 2.3.0: every module is always on
    wp_send_json_success(['message' => __('Every module is always on.', 'popup-by-supsystic')]);
  }

  public function deactivateModule()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    // CES 2.3.0: every module is always on (an old page or script asking to turn one off gets a clear answer)
    wp_send_json_error(['message' => __('Every module is always on and cannot be turned off.', 'popup-by-supsystic')]);
  }

  /** The notice after modules were turned on (CES 2.3.0): op = dismiss | send (held emails go) | delete (held emails) */
  public function modulesNotice()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $op = (string) $this->getFrame()->core('request')->getVar('op', 'post');
    if ($op === 'send') {
      CesModulesOnPpsgen::release();
      wp_send_json_success(['message' => __('The emails will go out with the next sending run.', 'popup-by-supsystic')]);
    }
    if ($op === 'delete') {
      $n = CesModulesOnPpsgen::drop();
      wp_send_json_success(['message' => sprintf(_n('%d email deleted from the queue.', '%d emails deleted from the queue.', $n, 'popup-by-supsystic'), $n)]);
    }
    CesModulesOnPpsgen::dismiss();
    wp_send_json_success();
  }

  public function toggleLegacyMode()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('Permission denied.', 'popup-by-supsystic')]);
    }
    if (!(function_exists('ppsgen_classic_switch_available') && ppsgen_classic_switch_available())) {
      wp_send_json_error(['message' => __('Legacy mode is not available for this site.', 'popup-by-supsystic')]);
    }
    $active = (int) $this->getFrame()->core('request')->getVar('legacy_active', 'post') === 1;
    ppsgen_set_legacy_active($active);
    wp_send_json_success([
      'message' => __('Legacy mode updated.', 'popup-by-supsystic'),
      'legacy_active' => $active ? 1 : 0,
    ]);
  }

  public function dismissLegacySwitchBanner()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('Permission denied.', 'popup-by-supsystic')]);
    }
    if (!function_exists('ppsgen_dismiss_legacy_switch_banner')) {
      wp_send_json_error(['message' => __('Legacy switch banner cannot be dismissed.', 'popup-by-supsystic')]);
    }
    ppsgen_dismiss_legacy_switch_banner();
    wp_send_json_success(['message' => __('Legacy switch banner hidden.', 'popup-by-supsystic')]);
  }

  public function dismissLegacyUpgradeModal()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('Permission denied.', 'popup-by-supsystic')]);
    }
    if (!function_exists('ppsgen_dismiss_legacy_upgrade_modal')) {
      wp_send_json_error(['message' => __('Legacy upgrade popup cannot be dismissed.', 'popup-by-supsystic')]);
    }
    ppsgen_dismiss_legacy_upgrade_modal();
    wp_send_json_success(['message' => __('Legacy upgrade popup hidden for today.', 'popup-by-supsystic')]);
  }

  public function saveMailConfig()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = $this->getFrame()->core('request')->getVar('data', 'post');
    $configId = (int) $this->getFrame()->core('request')->getVar('config_id', 'post');
    $payload = !empty($data['mail_config']) && is_array($data['mail_config']) ? $data['mail_config'] : [];
    if (empty($payload)) {
      wp_send_json_error(['message' => __('Mail config data is required.', 'popup-by-supsystic')]);
      wp_die();
    }
    $resultId = $this->getModel()->saveMailConfig($payload, $configId);
    if ($this->getModel()->getStatus() === 'success' && $resultId > 0) {
      wp_send_json_success([
        'message' => $this->getModel()->getMessage(),
        'config_id' => $resultId,
      ]);
      wp_die();
    }
    wp_send_json_error(['message' => $this->getModel()->getMessage()]);
    wp_die();
  }

  public function deleteMailConfig()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $configId = (int) $this->getFrame()->core('request')->getVar('config_id', 'post');
    if ($configId <= 0) {
      wp_send_json_error(['message' => __('Mail config ID is required.', 'popup-by-supsystic')]);
      wp_die();
    }
    $res = $this->getModel()->deleteMailConfig($configId);
    if ($res) {
      wp_send_json_success(['message' => __('Mail config was deleted.', 'popup-by-supsystic')]);
      wp_die();
    }
    wp_send_json_error(['message' => __('Failed to delete mail config.', 'popup-by-supsystic')]);
    wp_die();
  }

  public function testMailConfigConnection()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $data = $this->getFrame()->core('request')->getVar('data', 'post');
    $configId = (int) $this->getFrame()->core('request')->getVar('config_id', 'post');
    $payload = !empty($data['mail_config']) && is_array($data['mail_config']) ? $data['mail_config'] : [];
    if (empty($payload)) {
      wp_send_json_error(['message' => __('Mail config data is required.', 'popup-by-supsystic')]);
      wp_die();
    }
    $result = $this->getModel()->testMailConfigConnection($payload, $configId);
    if (($result['status'] ?? 'error') === 'success') {
      wp_send_json_success($result);
      wp_die();
    }
    wp_send_json_error($result);
    wp_die();
  }

  // Cc "My blocks": an element with everything inside it, saved once and inserted into other popups and emails.
  // Kept in the ppsgen_options table (group "blocks"); the elements go through the normal save when the item is saved.
  public function getBlocks()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    global $wpdb;
    $rows = (array) $wpdb->get_results("SELECT option_id, option_value, date_created FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'blocks' AND option_group = 'blocks' ORDER BY option_id DESC LIMIT 200", ARRAY_A);
    $out = [];
    foreach ($rows as $r) {
      $v = json_decode((string) $r['option_value'], true);
      if (!is_array($v) || empty($v['fields'])) {
        continue;
      }
      $out[] = ['id' => (int) $r['option_id'], 'name' => (string) ($v['name'] ?? ''), 'kind' => (string) ($v['kind'] ?? ''), 'types' => array_values(array_map('strval', (array) ($v['types'] ?? []))), 'root' => (string) ($v['root'] ?? ''), 'count' => count((array) $v['fields']), 'fields' => (array) $v['fields']];
    }
    wp_send_json_success(['blocks' => $out, 'ready' => $this->readyBlocks()]);
  }

  // CES 2.3.0 Ready blocks: the plugin's own set (blocks/ready.json, made by the design tools; strings.php lists the
  // texts for translators). Read-only: an inserted block is a copy like a saved one. Colours are theme tokens the
  // editor fills in (ppsgen.backend.blocks.js).
  protected function readyBlocks(): array
  {
    $file = __DIR__ . '/blocks/ready.json';
    $data = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
    if (!is_array($data)) {
      return [];
    }
    $texts = ['title_text', 'button_text', 'html_textarea_content', '_rb_html', 'icon_title', 'unsubscribe_text', 'timer_label_hour', 'timer_label_minute', 'timer_label_second'];
    $url = trailingslashit(PPSGEN_PLUGIN_URL);
    $out = ['cats' => [], 'popup' => [], 'email' => [], 'form' => []];
    foreach ((array) ($data['cats'] ?? []) as $k => $v) {
      // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- the texts are listed in blocks/strings.php
      $out['cats'][sanitize_key((string) $k)] = __((string) $v, 'popup-by-supsystic');
    }
    foreach (['popup', 'email', 'form'] as $kind) {
      foreach ((array) ($data[$kind] ?? []) as $b) {
        if (!is_array($b) || empty($b['fields']) || !is_array($b['fields'])) {
          continue;
        }
        $fields = [];
        foreach ($b['fields'] as $f) {
          if (!is_array($f)) {
            continue;
          }
          foreach ($texts as $k) {
            if (isset($f[$k]) && is_string($f[$k]) && $f[$k] !== '') {
              // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- the texts are listed in blocks/strings.php
              $f[$k] = __($f[$k], 'popup-by-supsystic');
            }
          }
          // CES 2.3.0 form blocks: the field's label, placeholder, button text and the preview's choices
          if ($kind === 'form') {
            foreach (['label', 'placeholder', 'submit_text'] as $k) {
              if (isset($f[$k]) && is_string($f[$k]) && $f[$k] !== '') {
                // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- the texts are listed in blocks/strings.php
                $f[$k] = __($f[$k], 'popup-by-supsystic');
              }
            }
            foreach ((array) ($f['options'] ?? []) as $ok => $o) {
              if (is_array($o) && isset($o['label']) && is_string($o['label'])) {
                // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- the texts are listed in blocks/strings.php
                $f['options'][$ok]['label'] = __($o['label'], 'popup-by-supsystic');
              }
            }
          }
          if (isset($f['image_src']) && is_string($f['image_src'])) {
            $f['image_src'] = str_replace('{{ppsgen_url}}', $url, $f['image_src']);
          }
          $fields[] = $f;
        }
        $out[$kind][] = [
          'id' => sanitize_key((string) ($b['id'] ?? '')),
          'cat' => sanitize_key((string) ($b['cat'] ?? '')),
          // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- the texts are listed in blocks/strings.php
          'name' => __((string) ($b['name'] ?? ''), 'popup-by-supsystic'),
          'kw' => (string) ($b['kw'] ?? ''),
          'pro' => !empty($b['pro']),
          // CES 2.3.0: the PRO feature a locked block stands for (its own PRO window)
          'feature' => sanitize_key((string) ($b['feature'] ?? '')),
          'types' => array_values(array_map('strval', (array) ($b['types'] ?? []))),
          'fields' => $fields,
        ];
      }
    }
    return $out;
  }

  /**
   * CES 2.3.0 Ready blocks of the form builder: the block's contact fields on this site — the ones it doesn't have yet
   * are made (form answers, like a template's fields) — with their id, type, label and settings, so the editor can
   * insert real fields. A PRO block needs CES PRO.
   */
  public function ensureReadyFormFields()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    global $wpdb;
    $id = sanitize_key((string) $this->getFrame()->core('request')->getVar('id', 'post'));
    $file = __DIR__ . '/blocks/ready.json';
    $data = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
    $block = null;
    foreach ((array) ($data['form'] ?? []) as $b) {
      if (is_array($b) && (string) ($b['id'] ?? '') === $id) {
        $block = $b;
        break;
      }
    }
    if (!$block) {
      wp_send_json_error(['message' => __('This block is not available.', 'popup-by-supsystic')]);
    }
    if (!empty($block['pro']) && !defined('PPSGEN_PRO_VERSION')) {
      wp_send_json_error(['message' => __('Needs CES PRO', 'popup-by-supsystic'), 'pro' => sanitize_key((string) ($block['feature'] ?? ''))]);
    }
    $defs = [];
    foreach ((array) ($block['contact_fields'] ?? []) as $def) {
      if (is_array($def) && !empty($def['slug'])) {
        $defs[(string) $def['slug']] = $def;
      }
    }
    $table = $wpdb->prefix . 'ppsgen_contact_fields';
    $cfModel = $this->getFrame()->getModule('contact')->getSubmod('contact_field')->getModel();
    $now = current_time('mysql');
    $out = [];
    foreach ((array) ($block['fields'] ?? []) as $f) {
      $slug = sanitize_key((string) ($f['field_slug'] ?? ''));
      if ($slug === '' || isset($out[$slug])) {
        continue;
      }
      $row = $wpdb->get_row($wpdb->prepare("SELECT id, label, field_type FROM {$table} WHERE slug = %s LIMIT 1", $slug), ARRAY_A);
      $created = false;
      if (!$row && isset($defs[$slug])) {
        $def = $defs[$slug];
        // the choices in this site's language
        $options = json_decode((string) ($def['options'] ?? ''), true);
        if (is_array($options)) {
          foreach ($options as $ok => $o) {
            if (is_array($o) && isset($o['label'])) {
              // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- the texts are listed in blocks/strings.php
              $options[$ok]['label'] = __((string) $o['label'], 'popup-by-supsystic');
            }
          }
        }
        $settings = json_decode((string) ($def['settings'] ?? '{}'), true);
        if (is_array($settings) && !empty($settings['placeholder'])) {
          // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- the texts are listed in blocks/strings.php
          $settings['placeholder'] = __((string) $settings['placeholder'], 'popup-by-supsystic');
        }
        $wpdb->insert($table, [
          'slug' => $slug,
          // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- the texts are listed in blocks/strings.php
          'label' => __((string) ($def['label'] ?? $slug), 'popup-by-supsystic'),
          'field_type' => sanitize_key((string) ($def['field_type'] ?? 'text')),
          'is_enabled' => 1,
          'is_default' => 0,
          'only_form' => !empty($def['only_form']) ? 1 : 0,
          'options' => is_array($options) ? (string) wp_json_encode($options, JSON_UNESCAPED_UNICODE) : '',
          'settings' => (string) wp_json_encode(is_array($settings) ? $settings : [], JSON_UNESCAPED_UNICODE),
          'order_index' => 0,
          'created_at' => $now,
          'updated_at' => $now,
        ]);
        $row = $wpdb->insert_id ? ['id' => (int) $wpdb->insert_id, 'label' => __((string) ($def['label'] ?? $slug), 'popup-by-supsystic'), 'field_type' => sanitize_key((string) ($def['field_type'] ?? 'text'))] : null; // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
        $created = (bool) $row;
      }
      if (!$row) {
        continue;
      }
      $settings = $cfModel->getContactFieldSettingJson($slug);
      $out[$slug] = ['id' => (int) $row['id'], 'type' => (string) $row['field_type'], 'label' => (string) $row['label'], 'created' => $created, 'settings' => is_array($settings) ? $settings : []];
    }
    wp_send_json_success(['fields' => $out]);
  }

  public function saveBlock()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    global $wpdb;
    $request = $this->getFrame()->core('request');
    $name = sanitize_text_field((string) $request->getVar('name', 'post'));
    // the builder it was saved in: popup, form or email (popup and email blocks cannot go into a form)
    $kind = (string) $request->getVar('kind', 'post');
    $kind = in_array($kind, ['popup', 'form', 'email'], true) ? $kind : '';
    // the elements come base64-packed like the editors' own saves (texts may hold HTML); they are only stored here and
    // go through the item's normal save when it is saved
    // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above, decoded and checked below
    $packed = isset($_POST['fields']) ? (string) wp_unslash($_POST['fields']) : '';
    $fields = json_decode((string) base64_decode($packed, true), true);
    if (!is_array($fields) || !$fields || count($fields) > 200) {
      wp_send_json_error(['message' => __('This element cannot be saved as a block.', 'popup-by-supsystic')]);
    }
    $types = [];
    foreach ($fields as $f) {
      if (!is_array($f) || empty($f['field_type']) || empty($f['field_key'])) {
        wp_send_json_error(['message' => __('This element cannot be saved as a block.', 'popup-by-supsystic')]);
      }
      $types[] = sanitize_key((string) $f['field_type']);
    }
    // CES 2.3.0: no name prompt — the name is the element's text (or its type); a taken name gets " (2)"; the pencil in
    // My blocks renames it
    $name = ppsgen_unique_name($name !== '' ? $name : __('My block', 'popup-by-supsystic'), $this->blockNames());
    $json = (string) wp_json_encode(['name' => $name, 'kind' => $kind, 'root' => $types[0], 'types' => array_values(array_unique($types)), 'fields' => $fields], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (strlen($json) > 524288) {
      wp_send_json_error(['message' => __('This block is too big to keep.', 'popup-by-supsystic')]);
    }
    $now = current_time('mysql');
    $wpdb->insert($wpdb->prefix . 'ppsgen_options', ['mod_slug' => 'blocks', 'mod_obj_id' => 0, 'option_group' => 'blocks', 'option_name' => 'b' . gmdate('YmdHis') . wp_rand(100, 999), 'option_value' => $json, 'date_created' => $now, 'date_edited' => $now]);
    wp_send_json_success(['id' => (int) $wpdb->insert_id, 'name' => $name, 'message' => sprintf(__('Saved to My blocks as “%s”.', 'popup-by-supsystic'), $name)]);
  }

  // The names of the saved blocks ([option_id => name]), for " (2)" on a taken name
  protected function blockNames(int $skipId = 0): array
  {
    global $wpdb;
    $names = [];
    foreach ((array) $wpdb->get_results("SELECT option_id, option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'blocks' AND option_group = 'blocks'", ARRAY_A) as $r) {
      $v = json_decode((string) $r['option_value'], true);
      if ((int) $r['option_id'] !== $skipId && is_array($v) && isset($v['name'])) {
        $names[(int) $r['option_id']] = (string) $v['name'];
      }
    }
    return $names;
  }

  // CES 2.3.0: the pencil on a card in My blocks
  public function renameBlock()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    global $wpdb;
    $request = $this->getFrame()->core('request');
    $id = (int) $request->getVar('id', 'post');
    $name = trim(sanitize_text_field((string) $request->getVar('name', 'post')));
    $raw = $id > 0 ? $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->prefix}ppsgen_options WHERE option_id = %d AND mod_slug = 'blocks' AND option_group = 'blocks'", $id)) : null;
    $v = $raw !== null ? json_decode((string) $raw, true) : null;
    if (!is_array($v)) {
      wp_send_json_error(['message' => __('This block is not in My blocks any more.', 'popup-by-supsystic')]);
    }
    if ($name === '') {
      wp_send_json_error(['message' => __('Give the block a name.', 'popup-by-supsystic')]);
    }
    $v['name'] = ppsgen_unique_name(mb_substr($name, 0, 80), $this->blockNames($id));
    $wpdb->update($wpdb->prefix . 'ppsgen_options', ['option_value' => (string) wp_json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'date_edited' => current_time('mysql')], ['option_id' => $id, 'mod_slug' => 'blocks', 'option_group' => 'blocks']);
    wp_send_json_success(['id' => $id, 'name' => $v['name']]);
  }

  /**
   * CES 2.3.2: the pencil next to the name in the editors of popups, forms, newsletters, automations and email
   * templates (tpl/rename_button.php). Only the name changes; an automation keeps it in its settings too.
   */
  public function renameItem()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $tables = function_exists('ppsgen_get_pro_lockable_tables') ? ppsgen_get_pro_lockable_tables() : [];
    // phpcs:disable WordPress.Security.NonceVerification -- checked above
    $type = isset($_POST['type']) ? sanitize_key(wp_unslash($_POST['type'])) : '';
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $name = isset($_POST['name']) ? trim(sanitize_text_field(wp_unslash($_POST['name']))) : '';
    // phpcs:enable
    global $wpdb;
    $table = isset($tables[$type]) ? $wpdb->prefix . $tables[$type] : '';
    $row = $table !== '' && $id > 0 ? $wpdb->get_row($wpdb->prepare("SELECT id, settings FROM {$table} WHERE id = %d", $id), ARRAY_A) : null;
    if (empty($row)) {
      wp_send_json_error(['message' => __('This item was not found. Reload the page.', 'popup-by-supsystic')]);
    }
    if ($name === '') {
      wp_send_json_error(['message' => __('Give it a name.', 'popup-by-supsystic')]);
    }
    ppsgen_reject_locked_pro_item($type, $id);
    $name = function_exists('mb_substr') ? mb_substr($name, 0, 190) : substr($name, 0, 190);
    $now = current_time('mysql');
    $update = ['name' => $name, 'updated_at' => $now];
    if ($type === 'eca_chain') {
      $settings = json_decode((string) $row['settings'], true);
      if (is_array($settings)) {
        $settings['name'] = $name;
        $settings['updated_at'] = $now;
        $update['settings'] = wp_json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      }
    }
    if ($wpdb->update($table, $update, ['id' => $id]) === false) {
      wp_send_json_error(['message' => __('The name was not saved. Please try again.', 'popup-by-supsystic')]);
    }
    wp_send_json_success(['name' => $name]);
  }

  public function deleteBlock()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    global $wpdb;
    $wpdb->delete($wpdb->prefix . 'ppsgen_options', ['option_id' => (int) $this->getFrame()->core('request')->getVar('id', 'post'), 'mod_slug' => 'blocks', 'option_group' => 'blocks']);
    wp_send_json_success();
  }

  // Version history of popups, forms and email templates (the editor's History menu)
  public function getVersions()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    require_once __DIR__ . '/versions.php';
    $request = $this->getFrame()->core('request');
    wp_send_json_success(['versions' => CesVersionsPpsgen::all(sanitize_key((string) $request->getVar('kind', 'post')), (int) $request->getVar('obj_id', 'post'))]);
  }

  public function restoreVersion()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    require_once __DIR__ . '/versions.php';
    $request = $this->getFrame()->core('request');
    $kind = sanitize_key((string) $request->getVar('kind', 'post'));
    $id = (int) $request->getVar('obj_id', 'post');
    $data = CesVersionsPpsgen::get($kind, $id, (int) $request->getVar('version', 'post'));
    if (!$data) {
      wp_send_json_error(['message' => __('This version is not there any more.', 'popup-by-supsystic')]);
    }
    $data = CesVersionsPpsgen::keepActive($kind, $id, $data);
    // the same checks and the same save as the editor's Save button
    if ($kind === 'popup') {
      ppsgen_save_locked_pro_item_status('popup', $id, $data['popup']['active'] ?? null);
      $model = $this->getFrame()->getModule('popup')->getModel();
      $model->editPopup($data, $id);
    } elseif ($kind === 'form') {
      ppsgen_save_locked_pro_item_status('form', $id, $data['form']['active'] ?? null);
      $model = $this->getFrame()->getModule('form')->getModel();
      $model->editForm($data, $id);
    } else {
      ppsgen_reject_locked_pro_item('eca_template', $id);
      $model = $this->getFrame()->getModule('eca')->getModel();
      $model->editTemplate($data, $id);
    }
    if ($model->getStatus() !== 'success') {
      wp_send_json_error(['message' => (string) $model->getMessage()]);
    }
    CesVersionsPpsgen::record($kind, $id, $data);
    wp_send_json_success(['message' => __('Version restored.', 'popup-by-supsystic')]);
  }

  // Settings › Brand kit: save, and read the colours / font of the WordPress theme (filled in, saved only on Save)
  public function saveBrandKit()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    require_once __DIR__ . '/brandkit.php';
    // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; every value is validated in CesBrandKitPpsgen::sanitize()
    $raw = isset($_POST['kit']) && is_array($_POST['kit']) ? map_deep(wp_unslash($_POST['kit']), 'sanitize_text_field') : [];
    $kit = CesBrandKitPpsgen::save($raw, $this->getBrandFonts());
    wp_send_json_success(['kit' => $kit, 'message' => __('Brand kit saved.', 'popup-by-supsystic')]);
  }

  public function getThemeBrand()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    require_once __DIR__ . '/brandkit.php';
    $found = CesBrandKitPpsgen::fromTheme($this->getFrame()->core('component')->getGoogleFontsList());
    if (!$found) {
      wp_send_json_error(['message' => __('Your theme has no colour palette to take. Pick the colours here.', 'popup-by-supsystic')]);
    }
    wp_send_json_success(['kit' => $found, 'message' => __('Colours taken from your theme. Check them and press Save.', 'popup-by-supsystic')]);
  }

  // the font values the builders' font lists accept
  protected function getBrandFonts(): array
  {
    $component = $this->getFrame()->core('component');
    $fonts = array_map('strval', array_keys((array) $component->getEmailFonts(true)));
    foreach ((array) $component->getGoogleFontsList() as $g) {
      $fonts[] = 'google:' . (string) $g;
    }
    return $fonts;
  }

  // Optional anonymous usage data: the one-time question and the Settings › Usage data switch
  public function setUsageTracking()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options') || !function_exists('ppsgen_set_usage_tracking')) {
      wp_send_json_error();
    }
    $enabled = (string) $this->getFrame()->core('request')->getVar('value', 'post') === 'yes';
    ppsgen_set_usage_tracking($enabled);
    wp_send_json_success([
      'enabled' => $enabled,
      'message' => $enabled ? __('Thanks! Anonymous counts will be shared.', 'popup-by-supsystic') : __('Got it. Nothing will be shared.', 'popup-by-supsystic'),
    ]);
  }

  // Home › This month: switch the monthly email on or off, or send a sample now
  public function setMonthlyReport()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $request = $this->getFrame()->core('request');
    if ((string) $request->getVar('sample', 'post') === '1') {
      $to = (string) wp_get_current_user()->user_email;
      if (!is_email($to)) {
        $to = (string) $this->getModel()->getMonthlyReportSettings()['to'];
      }
      // B238: say what is wrong: no address, or what the email service answered
      if (!is_email($to)) {
        wp_send_json_error(['message' => __('There is no email address to send it to. Add one to your profile in Users › Profile.', 'popup-by-supsystic')]);
      }
      if ($this->getModel()->sendMonthlyReport($to)) {
        wp_send_json_success(['message' => sprintf(__('Sample sent to %s.', 'popup-by-supsystic'), $to)]);
      }
      $why = trim(wp_strip_all_tags((string) $this->getFrame()->core('helper')->getLastMailProviderError()));
      wp_send_json_error(['message' => $why !== ''
        ? sprintf(__('The email could not be sent: %s', 'popup-by-supsystic'), mb_substr($why, 0, 200))
        : __('The email could not be sent. Check Settings › Email sending.', 'popup-by-supsystic')]);
    }
    $enabled = !empty($request->getVar('enabled', 'post'));
    $this->getModel()->setMonthlyReportEnabled($enabled);
    wp_send_json_success(['message' => $enabled
      ? sprintf(__('You will get the summary on the 1st of each month to %s.', 'popup-by-supsystic'), $this->getModel()->getMonthlyReportSettings()['to'])
      : __('Monthly summary switched off.', 'popup-by-supsystic')]);
  }

  public function recheckEmailDomain()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    wp_send_json_success($this->getModel()->getEmailDomainCheck(true));
  }

  public function dismissLicenseExpiryNotice()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $this->getModel()->dismissProLicenseExpiryNotice((string) $this->getFrame()->core('request')->getVar('milestone', 'post'));
    wp_send_json_success();
  }

  // Settings › Email sending: send a real test email with the default config and remember the result
  public function sendTestEmail()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $result = $this->getModel()->sendTestEmail();
    if (!empty($result['ok'])) {
      wp_send_json_success($result);
    }
    wp_send_json_error($result);
  }

  //=====================================
  //       PLAYS
  //=====================================

  protected function checkPlayRequest(): void
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
  }

  // Save answers; with build=1 also build every part (switched off) and go to Review
  public function playSave()
  {
    $this->checkPlayRequest();
    $request = $this->getFrame()->core('request');
    $plays = $this->getModule()->getPlays();
    // Each answer is sanitized by its question in sanitizeAnswers() (the email messages keep their line breaks;
    // getVar() would flatten them into one line)
    // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $answers = isset($_POST['answers']) && is_array($_POST['answers']) ? wp_unslash($_POST['answers']) : [];
    $result = $plays->saveAnswers(
      sanitize_key((string) $request->getVar('type', 'post')),
      $answers,
      sanitize_key((string) $request->getVar('play_id', 'post'))
    );
    if (empty($result['ok'])) {
      wp_send_json_error($result);
    }
    if (!empty($request->getVar('build', 'post'))) {
      $built = $plays->build($result['id']);
      if (empty($built['ok'])) {
        wp_send_json_error($built);
      }
      wp_send_json_success(['id' => $result['id'], 'url' => admin_url('admin.php?page=ppsgen&tab=play_review&id=' . $result['id'])]);
    }
    wp_send_json_success(['id' => $result['id'], 'url' => admin_url('admin.php?page=ppsgen&tab=plays')]);
  }

  public function playSetLive()
  {
    $this->checkPlayRequest();
    $request = $this->getFrame()->core('request');
    $id = sanitize_key((string) $request->getVar('play_id', 'post'));
    $result = $this->getModule()->getPlays()->setLive($id, !empty($request->getVar('live', 'post')), !empty($request->getVar('replace', 'post')));
    if (empty($result['ok'])) {
      wp_send_json_error($result);
    }
    $play = $this->getModule()->getPlays()->getPlay($id);
    $parts = $play['parts'] ?? [];
    // A play that only prepared a newsletter is sent from the newsletter editor
    $result['url'] = !empty($parts['newsletter_id']) && empty($parts['popup_id']) && empty($parts['chain_id']) && !empty($request->getVar('live', 'post'))
      ? admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . (int) $parts['newsletter_id'])
      : admin_url('admin.php?page=ppsgen&tab=play_summary&id=' . $id);
    wp_send_json_success($result);
  }

  public function playSendTestEnquiry()
  {
    $this->checkPlayRequest();
    $play = $this->getModule()->getPlays()->getPlay(sanitize_key((string) $this->getFrame()->core('request')->getVar('play_id', 'post')));
    $formId = (int) ($play['parts']['form_id'] ?? 0);
    $form = $this->getFrame()->getModule('form');
    if ($formId <= 0 || !$form) {
      wp_send_json_error(['message' => __('This play has no form to test.', 'popup-by-supsystic')]);
    }
    $user = wp_get_current_user();
    $result = $form->getModel()->sendTestEnquiryEmails($formId, (string) $user->user_email);
    if (empty($result['ok'])) {
      wp_send_json_error($result);
    }
    wp_send_json_success($result);
  }

  public function playMarkStopped()
  {
    $this->checkPlayRequest();
    $request = $this->getFrame()->core('request');
    $result = $this->getModule()->getPlays()->markStopped(sanitize_key((string) $request->getVar('play_id', 'post')), (int) $request->getVar('contact_id', 'post'));
    if (empty($result['ok'])) {
      wp_send_json_error($result);
    }
    wp_send_json_success($result);
  }

  // Home: close "What's new in 2.3.0" for this user
  public function homeWhatsNewHide()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('Permission denied.', 'popup-by-supsystic')]);
    }
    require_once __DIR__ . '/pro_offer.php';
    update_user_meta(get_current_user_id(), CesProOfferPpsgen::whatsNewKey(), 'closed');
    wp_send_json_success();
  }

  // Home: hide the first-run welcome for this user (CES 2.3.0)
  public function homeWelcomeHide()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('Permission denied.', 'popup-by-supsystic')]);
    }
    update_user_meta(get_current_user_id(), 'ppsgen_home_welcome_hidden', 1);
    wp_send_json_success();
  }

  // A moment of value closed: that note is done, and no note comes back for 14 days
  public function proMoment()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    require_once __DIR__ . '/pro_offer.php';
    CesProOfferPpsgen::closeMoment((string) $this->getFrame()->core('request')->getVar('key', 'post'));
    wp_send_json_success();
  }

  // Home PRO banner: collapse / expand (remembered per user) or "remind me tomorrow"
  public function proBanner()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('Permission denied.', 'popup-by-supsystic')]);
    }
    $do = sanitize_key((string) $this->getFrame()->core('request')->getVar('do', 'post'));
    if (!in_array($do, ['collapse', 'expand', 'snooze'], true)) {
      wp_send_json_error();
    }
    require_once __DIR__ . '/pro_offer.php';
    CesProOfferPpsgen::saveBannerState(get_current_user_id(), $do);
    wp_send_json_success();
  }

  public function playDelete()
  {
    $this->checkPlayRequest();
    $this->getModule()->getPlays()->deletePlay(sanitize_key((string) $this->getFrame()->core('request')->getVar('play_id', 'post')));
    wp_send_json_success(['message' => __('Play removed. Its popup, form and emails are still in Popups, Forms and Campaigns.', 'popup-by-supsystic')]);
  }

  /* ---------------------------------------------------------------- B219: a popup made from scratch */
  const STARTER_FORMS = 'ppsgen_starter_forms';

  /**
   * The form of a popup made from scratch (ppsgen.backend.starter.js): a small CES form (name, email, button) in the
   * popup's colours. form_id = 0: a new one, or one made earlier for a new popup that was left without saving (no
   * popup uses it, no submissions); form_id = a starter form: only its look changes (the popup's palette, roundness).
   * Only forms made here are ever changed by this.
   */
  public function starterForm()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    global $wpdb;
    $request = $this->getFrame()->core('request');
    $design = json_decode((string) wp_unslash($request->getVar('design', 'post')), true);
    $design = $this->starterDesign(is_array($design) ? $design : []);
    $starters = array_values(array_filter(array_map('intval', (array) get_option(self::STARTER_FORMS, []))));
    $formId = (int) $request->getVar('form_id', 'post');
    if ($formId > 0) {
      if (!in_array($formId, $starters, true)) {
        wp_send_json_error(['message' => __('This form was not made for this popup.', 'popup-by-supsystic')]);
      }
      $this->starterSetDesign($formId, $design);
      wp_send_json_success(['id' => $formId]);
    }
    $table = $wpdb->prefix . 'ppsgen_forms';
    foreach ($starters as $id) {
      $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id = %d", $id));
      $used = $exists && ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_popup_fields WHERE type = 'form' AND settings LIKE %s", '%"form_id":"' . $id . '"%'))
        || (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_form_submits WHERE form_id = %d", $id)));
      if ($exists && !$used) {
        $this->starterSetDesign($id, $design);
        wp_send_json_success(['id' => $id, 'reused' => true]);
      }
    }
    $fields = [];
    $order = 0;
    $cf = function ($slug) use ($wpdb) {
      return $wpdb->get_row($wpdb->prepare("SELECT id, slug, label, field_type FROM {$wpdb->prefix}ppsgen_contact_fields WHERE slug = %s AND is_enabled = 1 LIMIT 1", $slug), ARRAY_A);
    };
    $base = ['col_mob' => '12', 'col_tab' => '12', 'col_pc' => '12', 'show_mob' => '1', 'show_tab' => '1', 'show_pc' => '1', 'class' => '', 'id' => '', 'hide_label' => '1', 'show_tooltip' => '0'];
    foreach ([['first_name', __('Your name', 'popup-by-supsystic'), '0'], ['email', __('Your email', 'popup-by-supsystic'), '1']] as [$slug, $placeholder, $required]) {
      $row = $cf($slug);
      if (!$row) {
        continue;
      }
      $key = 'st' . (++$order);
      $fields[$key] = array_merge($base, [
        'field_key' => $key,
        'field_type' => (string) $row['field_type'],
        'field_id' => (string) $row['id'],
        'field_slug' => $slug,
        'field_label' => (string) $row['label'],
        'label' => (string) $row['label'],
        'placeholder' => $placeholder,
        'required' => $required,
        'order_index' => (string) $order,
      ]);
    }
    $key = 'st' . (++$order);
    $fields[$key] = array_merge($base, ['field_key' => $key, 'field_type' => 'submit', 'field_id' => '0', 'field_slug' => '', 'label' => '', 'submit_text' => __('Subscribe', 'popup-by-supsystic'), 'order_index' => (string) $order]);
    $model = $this->getFrame()->getModule('form')->getModel();
    $id = (int) $model->editForm(['form' => [
      'name' => __('Popup signup form', 'popup-by-supsystic'),
      'design' => $design,
      'settings' => [],
      'fields' => $fields,
    ]]);
    if ($id <= 0) {
      wp_send_json_error(['message' => __('The form could not be made. Try again.', 'popup-by-supsystic')]);
    }
    $starters[] = $id;
    update_option(self::STARTER_FORMS, array_values(array_unique($starters)), false);
    wp_send_json_success(['id' => $id]);
  }

  // only the look of a form: colours, sizes, corners, spacing (no custom CSS, no settings)
  protected function starterDesign(array $in): array
  {
    $out = [];
    foreach ($in as $k => $v) {
      if (!is_string($k) || !preg_match('/^(form|finput|fplace|ftitle|ferror|label|requiredicon|submit|radcheck|tooltip(icon|text))_[a-z_]+$/', $k)) {
        continue;
      }
      if (is_array($v)) {
        $out[$k] = array_map(static function ($x) {
          return sanitize_text_field(is_scalar($x) ? (string) $x : '');
        }, array_filter($v, 'is_scalar'));
      } elseif (is_scalar($v)) {
        $out[$k] = sanitize_text_field((string) $v);
      }
    }
    return $out;
  }

  protected function starterSetDesign(int $id, array $design): void
  {
    global $wpdb;
    if (!$design) {
      return;
    }
    $model = $this->getFrame()->getModule('form')->getModel();
    $cur = $model->_prepareValueFromStore((string) $wpdb->get_var($wpdb->prepare("SELECT design FROM {$wpdb->prefix}ppsgen_forms WHERE id = %d", $id)));
    $cur = is_array($cur) ? $cur : [];
    $wpdb->update($wpdb->prefix . 'ppsgen_forms', ['design' => $model->_prepareValueToStore(array_replace_recursive($cur, $design), 'json')], ['id' => $id]);
  }
}
