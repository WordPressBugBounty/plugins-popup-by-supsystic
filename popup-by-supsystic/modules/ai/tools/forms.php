<?php
/**
 * CES AI tools: forms (fields, show / hide logic, what happens after sending, live / off), their entries and results.
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiFormsPpsgen
{
  // After-sending settings the AI may change (by their form keys)
  const AFTER = [
    'success_message' => 'html_success_msg',
    'redirect_url' => 'redirect_link',
    'notify_admin' => 'send_admin',
    'admin_email' => 'send_admin_email',
    'admin_subject' => 'send_admin_subject',
    'admin_text' => 'html_send_admin_text',
    'reply_to_contact' => 'send_contact',
    'contact_subject' => 'send_contact_subject',
    'contact_text' => 'html_send_contact_text',
    'double_opt_in' => 'contact_email_confirmation',
    'double_opt_in_subject' => 'contact_email_confirmation_subject',
    'double_opt_in_text' => 'html_contact_email_confirmation_text',
  ];
  const PRO_KEYS = ['partial_save', 'watch_product', 'auto_insert', 'content_lock', 'coupon_on'];

  public static function m()
  {
    return CesAiCesPpsgen::forms();
  }

  public static function row(int $id): array
  {
    $r = $id > 0 ? self::m()->getFormById($id) : null;
    if (!$r) {
      return [];
    }
    $r = (array) $r;
    $r['settings'] = CesAiCesPpsgen::json($r['settings'] ?? '');
    $r['design'] = CesAiCesPpsgen::json($r['design'] ?? '');
    return $r;
  }

  public static function fields(int $id): array
  {
    global $wpdb;
    $out = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT fkey, cf_id, settings, options, order_index FROM {$wpdb->prefix}ppsgen_form_fields WHERE form_id = %d ORDER BY order_index ASC, id ASC", $id), ARRAY_A) as $f) {
      $s = CesAiCesPpsgen::json($f['settings']);
      $s['field_key'] = (string) $f['fkey'];
      $s['order_index'] = (string) $f['order_index'];
      $opts = CesAiCesPpsgen::json($f['options']);
      if ($opts) {
        $s['options'] = $opts;
      }
      $out[(string) $f['fkey']] = $s;
    }
    return $out;
  }

  public static function fieldView(array $s): array
  {
    return [
      'field' => (string) $s['field_key'],
      'type' => (string) ($s['field_type'] ?? ''),
      'slug' => (string) ($s['field_slug'] ?? ''),
      'label' => (string) ($s['label'] ?? ''),
      'placeholder' => (string) ($s['placeholder'] ?? ''),
      'required' => !empty($s['required']),
      'submit_text' => ($s['field_type'] ?? '') === 'submit' ? (string) ($s['submit_text'] ?? '') : null,
    ];
  }

  public static function save(int $id, array $r, array $fields = null): bool
  {
    $data = ['form' => ['name' => $r['name'], 'form_type' => $r['form_type'], 'active' => (int) $r['active'], 'settings' => $r['settings'], 'design' => $r['design']]];
    if ($fields !== null) {
      $data['form']['fields'] = $fields;
    }
    $res = self::m()->editForm($data, $id);
    if ($res !== false && CesAiPopupsPpsgen::versions()) {
      CesVersionsPpsgen::record('form', $id, $data);
    }
    return $res !== false;
  }
}

$S = 'CesAiSchemaPpsgen';
$C = 'CesAiCesPpsgen';
$F = 'CesAiFormsPpsgen';

CesAiPpsgen::add('forms-list', [
  'module' => 'forms',
  'label' => 'List forms',
  'description' => 'Forms with live state, kind, views, entries and conversion, and the shortcode to place each.',
  'input' => array_merge(['query' => $S::str('Part of the name.'), 'live' => $S::bool('Only live (true) or only off (false).')], $S::page()),
  'run' => function ($a) use ($F, $C) {
    $f = [];
    if (!empty($a['query'])) {
      $f['name'] = '%' . $GLOBALS['wpdb']->esc_like((string) $a['query']) . '%';
    }
    if (isset($a['live'])) {
      $f['active'] = $a['live'] ? '1' : 'x';
    }
    $res = $F::m()->getForms(['filters' => $f, 'page' => (int) ($a['page'] ?? 1), 'per_page' => (int) ($a['per_page'] ?? 20), 'order_by' => 'id', 'order_dir' => 'DESC']);
    $rows = (array) ($res['rows'] ?? []);
    $ids = array_map(function ($r) {
      return (int) $r['id'];
    }, $rows);
    $stats = $ids ? (array) $F::m()->getFormStatsSummaryByIds($ids) : [];
    $out = [];
    foreach ($rows as $r) {
      $out[] = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'kind' => (string) ($r['form_type'] ?? ''), 'live' => !empty($r['active']), 'stats' => (array) ($stats[(int) $r['id']] ?? []), 'shortcode' => '[supsystic-ces-form id=' . (int) $r['id'] . ']', 'edit_url' => $C::url('form', (int) $r['id'])];
    }
    return ['total' => (int) ($res['total'] ?? 0), 'forms' => $out];
  },
]);

CesAiPpsgen::add('forms-get', [
  'module' => 'forms',
  'label' => 'Get a form',
  'description' => 'One form: its fields (field ids for forms-fields), the show / hide logic, what happens after sending (message, redirect, tags, lists, emails), the shortcode and results.',
  'input' => ['id' => $S::int('Form id.')],
  'required' => ['id'],
  'run' => function ($a) use ($F, $C) {
    $id = (int) $a['id'];
    $r = $F::row($id);
    if (!$r) {
      return new WP_Error('not_found', __('No such form.', 'popup-by-supsystic'));
    }
    $after = [];
    foreach (CesAiFormsPpsgen::AFTER as $k => $key) {
      if (isset($r['settings'][$key])) {
        $after[$k] = $r['settings'][$key];
      }
    }
    $after['tags'] = CesAiCesPpsgen::tagNames((array) ($r['settings']['specific_tags'] ?? []));
    $after['lists'] = (array) ($r['settings']['specific_lists'] ?? []);
    $logic = [];
    $lm = CesAiCesPpsgen::module('form');
    $sub = $lm ? $lm->getSubmod('conditional_logic') : null;
    if ($sub) {
      $row = (array) $sub->getModel()->getFormConditionalLogic($id);
      $logic = ['rules' => $sub->getModel()->decodeLogicData($row['logic_data'] ?? ''), 'hidden_by_default' => (array) ($row['hidden_fields'] ?? [])];
    }
    $stats = (array) $F::m()->getFormStatsSummaryByIds([$id]);
    return ['id' => $id, 'name' => (string) $r['name'], 'kind' => (string) $r['form_type'], 'live' => !empty($r['active']), 'fields' => array_values(array_map([$F, 'fieldView'], $F::fields($id))), 'logic' => $logic, 'after_send' => $after, 'design' => $r['design'], 'custom_css' => (string) ($r['settings']['custom_css'] ?? ''), 'stats' => (array) ($stats[$id] ?? []), 'class_map' => CesAiDesignPpsgen::classMap('form', $id), 'shortcode' => '[supsystic-ces-form id=' . $id . ']', 'edit_url' => $C::url('form', $id)];
  },
]);

CesAiPpsgen::add('forms-create', [
  'module' => 'forms',
  'label' => 'Create a form from a template',
  'description' => 'Makes a form from a CES template (templates-search kind form). Then change its fields with forms-fields, its texts and after-sending actions with forms-update, and place it with its shortcode or inside a popup (popups-content form block).',
  'input' => ['template' => $S::str('Template code.'), 'name' => $S::str('Form name.')],
  'required' => ['template'],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $r = CesAiTemplatesPpsgen::install((string) $a['template'], (string) ($a['name'] ?? ''), 'form');
    if (is_wp_error($r)) {
      return $r;
    }
    if (empty($r['form_id'])) {
      return new WP_Error('wrong_template', __('That template has no form.', 'popup-by-supsystic'));
    }
    if (!empty($r['popup_id'])) {
      global $wpdb;
      $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['active' => 0], ['id' => (int) $r['popup_id']]);
    }
    $id = (int) $r['form_id'];
    return ['ok' => true, 'form_id' => $id, 'popup_id' => (int) ($r['popup_id'] ?? 0), 'shortcode' => '[supsystic-ces-form id=' . $id . ']', 'summary' => sprintf(__('Form #%d created from the template.', 'popup-by-supsystic'), $id), 'edit_url' => $C::url('form', $id), '_object' => ['type' => 'form', 'id' => $id], '_undo' => ['tool' => 'forms-delete', 'id' => $id]];
  },
]);

CesAiPpsgen::add('forms-update', [
  'module' => 'forms',
  'label' => 'Change a form\'s texts and after-sending actions',
  'description' => 'Name, thank-you message or redirect, tags and manual lists given to people who send it (tags and lists can start automations), the notification email to you, the reply to the contact, double opt-in, custom CSS, design values.',
  'input' => [
    'id' => $S::int('Form id.'),
    'name' => $S::str('Form name.'),
    'success_message' => $S::str('Thank-you message (HTML).'),
    'redirect_url' => $S::str('Go to this page after sending (instead of the message).'),
    'tags' => $S::strs('Tags given to people who send it (names are created when new).'),
    'lists' => $S::strs('Manual list ids they are added to.'),
    'notify_admin' => $S::bool('Email you each entry.'),
    'admin_email' => $S::str('Where entries go.'),
    'admin_subject' => $S::str('Subject of that email.'),
    'admin_text' => $S::str('Text of that email (HTML; field values with [field slug] tags).'),
    'reply_to_contact' => $S::bool('Send the contact a reply.'),
    'contact_subject' => $S::str('Subject of the reply.'),
    'contact_text' => $S::str('Text of the reply (HTML).'),
    'double_opt_in' => $S::bool('Ask the contact to confirm the email.'),
    'double_opt_in_subject' => $S::str('Subject of the confirmation email.'),
    'double_opt_in_text' => $S::str('Text of the confirmation email (HTML).'),
    'webhook' => $S::bool('Send each entry to a webhook URL (Zapier, Make, your app).'),
    'webhook_url' => $S::str('The webhook URL (its secret is set by a person in the form editor).'),
    'custom_css' => $S::str('Custom CSS over the form\'s design. Start every selector with .ppsgenForm-{{ID}} and use only the classes of class_map (forms-get answers it); never the number, never invented classes.'),
    'design' => $S::map('Design key → value (only keys the form has).'),
  ],
  'required' => ['id'],
  'kind' => 'write',
  // a new address for the entries (notification email, webhook URL) asks the person, naming it
  'confirm' => function ($a) use ($F) {
    $r = $F::row((int) $a['id']);
    if (!$r) {
      return null;
    }
    $now = array_map('strtolower', array_filter(array_map('trim', explode(',', (string) ($r['settings']['send_admin_email'] ?? '')))));
    $new = [];
    if (isset($a['admin_email'])) {
      foreach (array_filter(array_map('sanitize_email', explode(',', (string) $a['admin_email']))) as $e) {
        if (!in_array(strtolower($e), $now, true)) {
          $new[] = $e;
        }
      }
    }
    $url = isset($a['webhook_url']) ? esc_url_raw((string) $a['webhook_url']) : '';
    $url = $url !== '' && $url !== (string) ($r['settings']['webhook_url'] ?? '') ? $url : '';
    return CesAiCesPpsgen::destinationPlan($new, $url, sprintf(__('Every entry of the form “%s”', 'popup-by-supsystic'), $r['name']));
  },
  'run' => function ($a) use ($F, $C) {
    $id = (int) $a['id'];
    $r = $F::row($id);
    if (!$r) {
      return new WP_Error('not_found', __('No such form.', 'popup-by-supsystic'));
    }
    $before = ['settings' => $r['settings'], 'design' => $r['design'], 'name' => $r['name']];
    if (isset($a['name'])) {
      $r['name'] = sanitize_text_field((string) $a['name']);
    }
    foreach (CesAiFormsPpsgen::AFTER as $k => $key) {
      if (!array_key_exists($k, $a)) {
        continue;
      }
      $v = $a[$k];
      if (is_bool($v)) {
        $r['settings'][$key] = $v ? '1' : '0';
      } elseif (strpos($key, 'html_') === 0) {
        $r['settings'][$key] = wp_kses_post((string) $v);
      } elseif ($k === 'redirect_url') {
        $r['settings'][$key] = esc_url_raw((string) $v);
      } elseif ($k === 'admin_email') {
        $r['settings'][$key] = implode(',', array_filter(array_map('sanitize_email', explode(',', (string) $v))));
      } else {
        $r['settings'][$key] = sanitize_text_field((string) $v);
      }
    }
    if (isset($a['tags'])) {
      $r['settings']['specific_tags'] = array_map('strval', CesAiCesPpsgen::tagIds((array) $a['tags'], true));
    }
    if (isset($a['lists'])) {
      $r['settings']['specific_lists'] = array_values(array_filter((array) $a['lists'], function ($l) {
        return CesAiContactsPpsgen::isManual((string) $l);
      }));
    }
    if (isset($a['custom_css'])) {
      $cssBefore = (string) ($r['settings']['custom_css'] ?? '');
      $r['settings']['custom_css'] = CesAiCesPpsgen::fixIdSelectors(CesAiCesPpsgen::idToken(wp_strip_all_tags((string) $a['custom_css']), $id), 'form')[0];
      CesAiDesignPpsgen::noteCss('form', $id, $cssBefore, $r['settings']['custom_css']);
    }
    if (isset($a['webhook'])) {
      $r['settings']['webhook_on'] = $a['webhook'] ? '1' : '0';
    }
    if (isset($a['webhook_url'])) {
      $u = esc_url_raw((string) $a['webhook_url']);
      if ($u !== '' && !wp_http_validate_url($u)) {
        return new WP_Error('bad_url', __('The webhook URL must be a public http(s) address.', 'popup-by-supsystic'));
      }
      // the webhook secret goes only where a person put it: a new host gets none until a person sets it in the editor
      if (!CesAiCesPpsgen::sameHost($u, (string) ($r['settings']['webhook_url'] ?? ''))) {
        $r['settings']['webhook_secret'] = '';
      }
      $r['settings']['webhook_url'] = $u;
    }
    foreach ((array) ($a['design'] ?? []) as $k => $v) {
      if (array_key_exists($k, $r['design']) && !is_array($v)) {
        $r['design'][$k] = sanitize_text_field((string) $v);
      }
    }
    if (!$F::save($id, $r)) {
      return new WP_Error('not_saved', __('The form was not saved.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'id' => $id, 'summary' => sprintf(__('Form “%s” updated.', 'popup-by-supsystic'), $r['name']), 'edit_url' => $C::url('form', $id), '_object' => ['type' => 'form', 'id' => $id], '_undo' => ['tool' => 'forms-restore', 'id' => $id, 'state' => $before]];
  },
]);

CesAiPpsgen::add('forms-fields', [
  'module' => 'forms',
  'label' => 'Change a form\'s fields',
  'description' => 'Adds fields (by contact field slug, see fields-list; make new contact fields with fields-create), changes labels, placeholders, required and the send button text, removes fields, or sets the order. Field ids from forms-get.',
  'input' => [
    'id' => $S::int('Form id.'),
    'add' => $S::arr($S::obj(['slug' => $S::str('Contact field slug.'), 'label' => $S::str('Label.'), 'placeholder' => $S::str('Placeholder.'), 'required' => $S::bool('Required.'), 'position' => $S::int('Position (1 = first; default before the send button).')]), 'Fields to add.'),
    'update' => $S::arr($S::obj(['field' => $S::str('Field id.'), 'label' => $S::str('Label.'), 'placeholder' => $S::str('Placeholder.'), 'required' => $S::bool('Required.'), 'submit_text' => $S::str('For the send button: its text.')]), 'Fields to change.'),
    'remove' => $S::strs('Field ids to remove.'),
    'order' => $S::strs('All field ids in the new order.'),
  ],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($F, $C) {
    $id = (int) $a['id'];
    $r = $F::row($id);
    if (!$r) {
      return new WP_Error('not_found', __('No such form.', 'popup-by-supsystic'));
    }
    $fields = $F::fields($id);
    $before = $fields;
    $defs = CesAiContactsPpsgen::fieldDefs();
    foreach ((array) ($a['remove'] ?? []) as $k) {
      if (isset($fields[$k]) && ($fields[$k]['field_type'] ?? '') !== 'submit') {
        unset($fields[$k]);
      }
    }
    foreach ((array) ($a['update'] ?? []) as $u) {
      $k = (string) ($u['field'] ?? '');
      if (!isset($fields[$k])) {
        return new WP_Error('not_found', sprintf(__('The form has no field %s (see forms-get).', 'popup-by-supsystic'), $k));
      }
      foreach (['label', 'placeholder', 'submit_text'] as $t) {
        if (isset($u[$t])) {
          $fields[$k][$t] = sanitize_text_field((string) $u[$t]);
        }
      }
      if (isset($u['required'])) {
        $fields[$k]['required'] = $u['required'] ? '1' : '0';
      }
    }
    $proTypes = CesAiFieldsPpsgen::PRO_TYPES;
    foreach ((array) ($a['add'] ?? []) as $n) {
      $slug = (string) ($n['slug'] ?? '');
      if (!isset($defs[$slug]) || $defs[$slug]['field_type'] === 'password') {
        return new WP_Error('unknown_field', sprintf(__('There is no contact field %s (see fields-list, or make it with fields-create).', 'popup-by-supsystic'), $slug));
      }
      $type = (string) $defs[$slug]['field_type'];
      if (in_array($type, $proTypes, true) && !$C::pro()) {
        return new WP_Error('pro_required', sprintf(__('The field type %s needs CES PRO.', 'popup-by-supsystic'), $type), ['upgrade_url' => $C::proUrl()]);
      }
      // the layout keys of an existing field of the form
      $model = [];
      foreach ($fields as $f) {
        if (($f['field_type'] ?? '') !== 'submit') {
          $model = $f;
          break;
        }
      }
      unset($model['options']);
      $k = CesAiCampaignsPpsgen::key();
      $fields[$k] = array_merge($model, [
        'field_key' => $k,
        'field_type' => $type,
        'field_id' => (string) $defs[$slug]['id'],
        'field_slug' => $slug,
        'label' => sanitize_text_field((string) ($n['label'] ?? $defs[$slug]['label'])),
        'hide_label' => isset($n['label']) ? '0' : ($model['hide_label'] ?? '0'),
        'placeholder' => sanitize_text_field((string) ($n['placeholder'] ?? '')),
        'required' => !empty($n['required']) ? '1' : '0',
        'submit_text' => '',
      ]);
      $opts = CesAiCesPpsgen::json($defs[$slug]['options'] ?? '');
      if ($opts) {
        $fields[$k]['options'] = $opts;
      }
      // where: at the position, else before the send button
      $keys = array_keys($fields);
      array_pop($keys);
      $submitAt = null;
      foreach ($keys as $i => $kk) {
        if (($fields[$kk]['field_type'] ?? '') === 'submit') {
          $submitAt = $i;
        }
      }
      $pos = isset($n['position']) ? max(0, (int) $n['position'] - 1) : ($submitAt !== null ? $submitAt : count($keys));
      array_splice($keys, min($pos, count($keys)), 0, [$k]);
      $ordered = [];
      foreach ($keys as $kk) {
        $ordered[$kk] = $fields[$kk];
      }
      $fields = $ordered;
    }
    if (!empty($a['order'])) {
      $want = array_values(array_filter((array) $a['order'], function ($k) use ($fields) {
        return isset($fields[$k]);
      }));
      $ordered = [];
      foreach (array_merge($want, array_diff(array_keys($fields), $want)) as $kk) {
        $ordered[$kk] = $fields[$kk];
      }
      $fields = $ordered;
    }
    $i = 0;
    foreach ($fields as $k => $f) {
      $fields[$k]['order_index'] = (string) (++$i);
    }
    if (!$F::save($id, $r, $fields)) {
      return new WP_Error('not_saved', __('The form was not saved.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'id' => $id, 'fields' => array_values(array_map([$F, 'fieldView'], $F::fields($id))), 'summary' => sprintf(__('Form “%s”: fields saved.', 'popup-by-supsystic'), $r['name']), 'edit_url' => $C::url('form', $id), '_object' => ['type' => 'form', 'id' => $id], '_undo' => ['tool' => 'forms-restore', 'id' => $id, 'fields' => $before]];
  },
]);

CesAiPpsgen::add('forms-logic', [
  'module' => 'forms',
  'label' => 'Set a form\'s show / hide logic',
  'description' => 'Rules that show or hide fields while the visitor fills the form: when field X equals / contains / is more or less than a value, show or hide fields Y. Fields hidden by default show only when a rule shows them. Replaces the form\'s rules.',
  'input' => [
    'id' => $S::int('Form id.'),
    'rules' => $S::arr($S::obj([
      'when' => $S::arr($S::obj(['field' => $S::str('Field id.'), 'is' => $S::enum(['equal', 'not_equal', 'contains', 'more', 'less'], 'Compare.'), 'value' => $S::str('Value.'), 'join' => $S::enum(['and', 'or'], 'With the condition before it.')]), 'Conditions.'),
      'show' => $S::strs('Field ids to show.'),
      'hide' => $S::strs('Field ids to hide.'),
    ]), 'The rules, in order.'),
    'hidden_by_default' => $S::strs('Field ids hidden until a rule shows them.'),
  ],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($F, $C) {
    $id = (int) $a['id'];
    if (!$F::row($id)) {
      return new WP_Error('not_found', __('No such form.', 'popup-by-supsystic'));
    }
    $fields = $F::fields($id);
    $ops = ['equal' => 'Equal', 'not_equal' => 'Not Equal', 'contains' => 'Like', 'more' => 'More', 'less' => 'Less'];
    $logic = [];
    foreach ((array) ($a['rules'] ?? []) as $rule) {
      $conds = [];
      foreach ((array) ($rule['when'] ?? []) as $w) {
        if (!isset($fields[$w['field'] ?? ''])) {
          return new WP_Error('not_found', sprintf(__('The form has no field %s.', 'popup-by-supsystic'), $w['field'] ?? ''));
        }
        $conds[] = ['type' => 'field', 'subType' => (string) $w['field'], 'operator' => $ops[$w['is'] ?? 'equal'], 'value' => sanitize_text_field((string) ($w['value'] ?? '')), 'operator_between' => strtoupper((string) ($w['join'] ?? 'and'))];
      }
      $acts = [];
      foreach (['show' => 'Show', 'hide' => 'Hide'] as $k => $op) {
        foreach ((array) ($rule[$k] ?? []) as $f) {
          if (isset($fields[$f])) {
            $acts[] = ['type' => 'field', 'subType' => (string) $f, 'operator' => $op];
          }
        }
      }
      if ($acts) {
        $logic[] = ['conditions' => $conds, 'actions' => $acts];
      }
    }
    $hidden = array_values(array_filter((array) ($a['hidden_by_default'] ?? []), function ($f) use ($fields) {
      return isset($fields[$f]);
    }));
    $sub = CesAiCesPpsgen::module('form')->getSubmod('conditional_logic');
    $ok = $sub && $sub->getModel()->saveCondtitionalLogic($id, ['addons' => ['conditional_logic' => ['logic_data' => wp_json_encode($logic), 'hidden_fields' => $hidden ?: ['']]]]);
    if (!$ok) {
      return new WP_Error('not_saved', __('The logic was not saved.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'id' => $id, 'rules' => count($logic), 'summary' => sprintf(_n('Form #%1$d: %2$d show / hide rule saved.', 'Form #%1$d: %2$d show / hide rules saved.', count($logic), 'popup-by-supsystic'), $id, count($logic)), 'edit_url' => $C::url('form', $id), '_object' => ['type' => 'form', 'id' => $id]];
  },
]);

CesAiPpsgen::add('forms-switch', [
  'module' => 'forms',
  'label' => 'Put a form live or off',
  'description' => 'An off form shows nothing where it is placed.',
  'input' => ['id' => $S::int('Form id.'), 'live' => $S::bool('Live or off.')],
  'required' => ['id', 'live'],
  'kind' => 'live',
  'confirm' => function ($a) use ($F) {
    if (empty($a['live'])) {
      return null;
    }
    $r = $F::row((int) $a['id']);
    return $r ? ['category' => 'live', 'count' => 1, 'summary' => sprintf(__('Put the form “%s” live.', 'popup-by-supsystic'), $r['name'])] : new WP_Error('not_found', __('No such form.', 'popup-by-supsystic'));
  },
  'run' => function ($a) use ($F, $C) {
    global $wpdb;
    $id = (int) $a['id'];
    $r = $F::row($id);
    if (!$r) {
      return new WP_Error('not_found', __('No such form.', 'popup-by-supsystic'));
    }
    $on = !empty($a['live']) ? 1 : 0;
    $wpdb->update("{$wpdb->prefix}ppsgen_forms", ['active' => $on], ['id' => $id]);
    do_action('ppsgen_form_active_changed', $id, $on);
    return ['ok' => true, 'id' => $id, 'live' => (bool) $on, 'summary' => $on ? sprintf(__('Form “%s” is live.', 'popup-by-supsystic'), $r['name']) : sprintf(__('Form “%s” is off.', 'popup-by-supsystic'), $r['name']), '_object' => ['type' => 'form', 'id' => $id], '_undo' => ['tool' => 'forms-switch', 'id' => $id, 'live' => !$on]];
  },
]);

CesAiPpsgen::add('forms-duplicate', [
  'module' => 'forms',
  'label' => 'Duplicate a form',
  'description' => 'Makes a copy of a form with its fields, logic and after-sending actions.',
  'input' => ['id' => $S::int('Form id.')],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($F, $C) {
    $new = (int) $F::m()->duplicateForm((int) $a['id']);
    if (!$new) {
      return new WP_Error('not_saved', __('The copy was not made.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'id' => $new, 'shortcode' => '[supsystic-ces-form id=' . $new . ']', 'summary' => sprintf(__('Form copy #%d made.', 'popup-by-supsystic'), $new), 'edit_url' => $C::url('form', $new), '_object' => ['type' => 'form', 'id' => $new], '_undo' => ['tool' => 'forms-delete', 'id' => $new]];
  },
]);

CesAiPpsgen::add('forms-delete', [
  'module' => 'forms',
  'label' => 'Delete a form',
  'description' => 'Deletes a form with its entries and results; where it was placed nothing shows. Cannot be undone.',
  'input' => ['id' => $S::int('Form id.')],
  'required' => ['id'],
  'kind' => 'delete',
  'confirm' => function ($a) use ($F) {
    $r = $F::row((int) $a['id']);
    return $r ? ['category' => 'delete', 'count' => 1, 'summary' => sprintf(__('Delete the form “%s” with its entries. This cannot be undone.', 'popup-by-supsystic'), $r['name'])] : new WP_Error('not_found', __('No such form.', 'popup-by-supsystic'));
  },
  'run' => function ($a) use ($F) {
    $r = $F::row((int) $a['id']);
    if (!$r) {
      return new WP_Error('not_found', __('No such form.', 'popup-by-supsystic'));
    }
    $F::m()->deleteForm((int) $a['id']);
    return ['ok' => true, 'summary' => sprintf(__('Form “%s” deleted.', 'popup-by-supsystic'), $r['name'])];
  },
]);

CesAiPpsgen::add('forms-restore', [
  'module' => 'forms',
  'label' => 'Restore a form',
  'description' => 'Puts back a saved version of a form (version id from forms-history). Undo of an AI change is the Undo button in AI › Activity.',
  // the undo of an AI change gets its stored before-state from AI › Activity ($ctx undo_payload), never from arguments
  'input' => ['id' => $S::int('Form id.'), 'version' => $S::int('Version id.')],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a, $ctx = []) use ($F, $C) {
    $id = (int) $a['id'];
    $r = $F::row($id);
    if (!$r) {
      return new WP_Error('not_found', __('No such form.', 'popup-by-supsystic'));
    }
    $u = CesAiCesPpsgen::undoPayload($ctx);
    // the form's JavaScript stays as it is: neither a version nor an undo brings code back through the AI
    $keepJs = array_intersect_key((array) $r['settings'], array_flip(CesAiCesPpsgen::JS_KEYS));
    $fields = null;
    if (!empty($a['version']) && CesAiPopupsPpsgen::versions()) {
      $data = CesVersionsPpsgen::keepActive('form', $id, CesVersionsPpsgen::get('form', $id, (int) $a['version']));
      $data = isset($data['form']) && is_array($data['form']) ? $data['form'] : null;
      if (!$data) {
        return new WP_Error('not_found', __('No such version.', 'popup-by-supsystic'));
      }
      $r['settings'] = CesAiCesPpsgen::json($data['settings'] ?? $r['settings']);
      $r['design'] = CesAiCesPpsgen::json($data['design'] ?? $r['design']);
      $r['name'] = (string) ($data['name'] ?? $r['name']);
      $fields = isset($data['fields']) && is_array($data['fields']) ? $data['fields'] : null;
    } elseif ($u) {
      if (isset($u['fields']) && is_array($u['fields'])) {
        $fields = $u['fields'];
      }
      if (isset($u['state']) && is_array($u['state'])) {
        $st = $u['state'];
        $r['settings'] = (array) ($st['settings'] ?? $r['settings']);
        $r['design'] = (array) ($st['design'] ?? $r['design']);
        $r['name'] = (string) ($st['name'] ?? $r['name']);
      }
    } else {
      return new WP_Error('invalid_input', __('Give the version id from forms-history.', 'popup-by-supsystic'));
    }
    $r['settings'] = array_merge(array_diff_key((array) $r['settings'], array_flip(CesAiCesPpsgen::JS_KEYS)), $keepJs);
    if (!$F::save($id, $r, $fields)) {
      return new WP_Error('not_saved', __('The form was not restored.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'id' => $id, 'summary' => sprintf(__('Form “%s” restored.', 'popup-by-supsystic'), $r['name']), 'edit_url' => $C::url('form', $id), '_object' => ['type' => 'form', 'id' => $id]];
  },
]);

CesAiPpsgen::add('forms-history', [
  'module' => 'forms',
  'label' => 'Form history',
  'description' => 'The last saved versions of a form (restore one with forms-restore).',
  'input' => ['id' => $S::int('Form id.')],
  'required' => ['id'],
  'run' => function ($a) {
    if (!CesAiPopupsPpsgen::versions()) {
      return ['versions' => []];
    }
    $out = [];
    foreach ((array) CesVersionsPpsgen::all('form', (int) $a['id']) as $v) {
      $out[] = ['version' => (int) $v['id'], 'current' => !empty($v['current']), 'saved_at' => (string) $v['date'], 'by' => (string) $v['user']];
    }
    return ['versions' => $out];
  },
]);

CesAiPpsgen::add('forms-entries', [
  'module' => 'forms',
  'label' => 'Read form entries',
  'description' => 'Entries sent with a form (newest first): time, contact id, the values (masked unless personal data is allowed), whether it was a partial entry.',
  'input' => ['id' => $S::int('Form id.'), 'limit' => $S::int('Most entries (default 50).', ['minimum' => 1, 'maximum' => 500]), 'partial' => $S::bool('Only partial entries (true) or only full ones (false).')],
  'required' => ['id'],
  'pii' => true,
  'run' => function ($a) {
    global $wpdb;
    $limit = (int) ($a['limit'] ?? 50);
    $rows = $wpdb->get_results($wpdb->prepare("SELECT id, contact_id, fields_values, created_date, popup_id FROM {$wpdb->prefix}ppsgen_form_submits WHERE form_id = %d ORDER BY id DESC LIMIT %d", (int) $a['id'], $limit * (isset($a['partial']) ? 4 : 1)), ARRAY_A);
    $out = [];
    foreach ((array) $rows as $r) {
      $vals = CesAiCesPpsgen::json($r['fields_values']);
      $partial = !empty($vals['partial_submit']);
      if (isset($a['partial']) && $partial !== (bool) $a['partial']) {
        continue;
      }
      unset($vals['partial_submit'], $vals['partial_token']);
      $clean = [];
      foreach ($vals as $slug => $v) {
        if (CesAiGuardPpsgen::isSecretKey($slug) || in_array($slug, ['password', 'user_login'], true)) {
          continue;
        }
        $clean[$slug] = CesAiGuardPpsgen::field((string) $slug, CesAiContactsPpsgen::fieldType((string) $slug), $v);
      }
      $out[] = ['entry_id' => (int) $r['id'], 'sent_at' => (string) $r['created_date'], 'contact_id' => (int) $r['contact_id'], 'popup_id' => (int) $r['popup_id'], 'partial' => $partial, 'values' => $clean];
      if (count($out) >= $limit) {
        break;
      }
    }
    return ['entries' => $out, 'note' => CesAiGuardPpsgen::UNTRUSTED];
  },
]);

CesAiPpsgen::add('forms-entries-delete', [
  'module' => 'forms',
  'label' => 'Delete form entries',
  'description' => 'Deletes form entries (the contacts stay). Cannot be undone.',
  'input' => ['ids' => $S::ids('Entry ids (forms-entries).')],
  'required' => ['ids'],
  'kind' => 'delete',
  'confirm' => function ($a) {
    $n = count((array) $a['ids']);
    return ['category' => 'delete', 'count' => $n, 'summary' => sprintf(_n('Delete %d form entry (the contact stays). This cannot be undone.', 'Delete %d form entries (the contacts stay). This cannot be undone.', $n, 'popup-by-supsystic'), $n)];
  },
  'run' => function ($a) use ($F) {
    $n = 0;
    foreach (array_map('intval', (array) $a['ids']) as $id) {
      if ($F::m()->deleteFormSubmit($id) !== false) {
        $n++;
      }
    }
    return ['ok' => true, 'deleted' => $n, 'summary' => sprintf(_n('%d entry deleted.', '%d entries deleted.', $n, 'popup-by-supsystic'), $n)];
  },
]);

CesAiPpsgen::add('forms-stats', [
  'module' => 'forms',
  'label' => 'Form results',
  'description' => 'Views, entries, errors, conversion and the trend by day for one form, and the revenue it brought.',
  'input' => ['id' => $S::int('Form id.'), 'days' => $S::int('Trend period in days (default 30).', ['minimum' => 1, 'maximum' => 365])],
  'required' => ['id'],
  'run' => function ($a) use ($F) {
    $id = (int) $a['id'];
    if (!$F::row($id)) {
      return new WP_Error('not_found', __('No such form.', 'popup-by-supsystic'));
    }
    $stats = (array) $F::m()->getFormStatsSummaryByIds([$id]);
    return ['id' => $id, 'summary_stats' => (array) ($stats[$id] ?? []), 'trend' => $F::m()->getFormSubmitTrend($id, 'day', (int) ($a['days'] ?? 30)), 'revenue' => CesAiCesPpsgen::need('CesRevenuePpsgen', 'modules/eca/revenue.php') ? CesRevenuePpsgen::forForm($id) : null];
  },
]);
