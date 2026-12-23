<?php
/**
 * CES AI tools: popups (content, design, when and where they show, live / off, history, A/B, results).
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiPopupsPpsgen
{
  // Content keys an element may carry (the AI reads and writes only these; layout and style stay)
  const TEXT_KEYS = ['title_text' => 'text', 'html_textarea_content' => 'html', 'button_text' => 'text', 'button_url' => 'url', 'iframe_url' => 'url', 'icon_url' => 'url', 'form_id' => 'int', 'timer_date' => 'text', 'timer_duration' => 'text'];
  // Settings that are PRO in the editor
  const PRO_KEYS = ['popup_history_action', 'visited_pages_action', 'cookie_action', 'js_var_action', 'page_element_action', 'page_title_action', 'woo_cart_count_action', 'schedule_visitor_tz', 'quiz_results'];
  const PRO_VALUES = ['show_on' => ['pro_added_to_cart', 'added_to_cart'], 'close_on' => ['pro_after_action', 'pro_after_time', 'after_action', 'after_time']];
  // Never through the settings map (own tools, or secrets)
  const LOCKED = ['custom_js', 'custom_css', 'created_at', 'updated_at', 'def_step_slug'];

  public static function m()
  {
    return CesAiCesPpsgen::popups();
  }

  public static function row(int $id): array
  {
    $r = $id > 0 ? self::m()->getPopupById($id) : null;
    if (!$r) {
      return [];
    }
    $r = (array) $r;
    $r['settings'] = CesAiCesPpsgen::json($r['settings'] ?? '');
    $r['design'] = CesAiCesPpsgen::json($r['design'] ?? '');
    return $r;
  }

  /**
   * CES 2.3.0: the forms made together with this popup, its own: the popup was made by an AI create tool that was
   * not given the form (no form_id in its arguments, Activity log), the form is in this popup only, on no page
   * (shortcode, block, page builder data) and made within minutes of it. A popup made by hand keeps its forms.
   * [['id' => …, 'name' => …]]
   */
  public static function ownForms(int $id): array
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $popupAt = strtotime((string) $wpdb->get_var($wpdb->prepare("SELECT created_at FROM {$p}ppsgen_popups WHERE id = %d", $id)));
    if (!$popupAt) {
      return [];
    }
    $formIds = function ($rows): array {
      $ids = [];
      foreach ((array) $rows as $s) {
        $fid = (int) (CesAiCesPpsgen::json($s)['form_id'] ?? 0);
        if ($fid) {
          $ids[$fid] = true;
        }
      }
      return array_keys($ids);
    };
    $made = class_exists('CesAiLogPpsgen') ? $wpdb->get_var($wpdb->prepare('SELECT args FROM ' . CesAiLogPpsgen::table() . " WHERE object_type = 'popup' AND object_id = %d AND status = 'ok' AND tool IN ('popups-create', 'popups-create-blank') ORDER BY id ASC LIMIT 1", $id)) : null;
    if ($made === null) {
      return [];
    }
    // a form the tool was given is the person's (the arguments may be cut at 8000 characters: read as text)
    preg_match_all('/"form_id"\s*:\s*"?(\d+)/', (string) $made, $given);
    $given = array_map('intval', $given[1]);
    $mine = array_values(array_diff($formIds($wpdb->get_col($wpdb->prepare("SELECT settings FROM {$p}ppsgen_popup_fields WHERE type = 'form' AND popup_id = %d", $id))), $given));
    if (!$mine) {
      return [];
    }
    $elsewhere = $formIds($wpdb->get_col($wpdb->prepare("SELECT settings FROM {$p}ppsgen_popup_fields WHERE type = 'form' AND popup_id <> %d", $id)));
    $like = '%' . $wpdb->esc_like('ces-form') . '%';
    $pages = array_merge(
      (array) $wpdb->get_col($wpdb->prepare("SELECT post_content FROM {$wpdb->posts} WHERE post_status NOT IN ('trash', 'auto-draft') AND post_content LIKE %s", $like)),
      (array) $wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", $like))
    );
    $out = [];
    foreach ($mine as $fid) {
      if (in_array($fid, $elsewhere, true)) {
        continue;
      }
      $form = $wpdb->get_row($wpdb->prepare("SELECT id, name, created_at FROM {$p}ppsgen_forms WHERE id = %d", $fid), ARRAY_A);
      if (!$form || abs((int) strtotime((string) $form['created_at']) - $popupAt) > 300) {
        continue;
      }
      // [supsystic-ces-form id="12"], the block's {"formId":"12"}, a page builder's copy of either
      $re = '/ces-form[^\]>]*?(?:\bid|formId|form_id)\W{1,4}' . $fid . '\b/';
      foreach ($pages as $text) {
        if (preg_match($re, (string) $text)) {
          continue 2;
        }
      }
      $out[] = ['id' => (int) $form['id'], 'name' => (string) $form['name']];
    }
    return $out;
  }

  // Fields keyed by fkey (settings decoded), as savePopupFields wants them back
  public static function fields(int $id): array
  {
    $out = [];
    foreach ((array) self::m()->getPopupFields($id) as $f) {
      $s = is_array($f['settings'] ?? null) ? $f['settings'] : CesAiCesPpsgen::json($f['settings'] ?? '');
      $s['field_key'] = (string) $f['fkey'];
      $s['field_type'] = (string) $f['type'];
      $s['parent_key'] = (string) $f['parent_key'];
      $s['order_index'] = (string) $f['order_index'];
      $out[(string) $f['fkey']] = $s;
    }
    return $out;
  }

  public static function elements(array $fields): array
  {
    $out = [];
    foreach ($fields as $k => $s) {
      $type = (string) $s['field_type'];
      if (in_array($type, ['row', 'column'], true)) {
        continue;
      }
      $e = ['element' => $k, 'type' => $type, 'parent' => (string) $s['parent_key']];
      foreach (self::TEXT_KEYS as $key => $how) {
        if (isset($s[$key]) && $s[$key] !== '' && self::keyFor($type, $key)) {
          $e[$key] = $s[$key];
        }
      }
      $out[] = $e;
    }
    return $out;
  }

  public static function keyFor(string $type, string $key): bool
  {
    $map = ['title' => ['title_text'], 'textarea' => ['html_textarea_content'], 'button' => ['button_text', 'button_url'], 'iframe' => ['iframe_url'], 'icon' => ['icon_url'], 'form' => ['form_id'], 'timer' => ['timer_date', 'timer_duration']];
    return in_array($key, $map[$type] ?? [], true);
  }

  public static function summary(array $r): array
  {
    $s = $r['settings'];
    return [
      'trigger' => ['on' => (string) ($s['show_on'] ?? 'page_load'), 'delay_seconds' => $s['show_on_page_load_delay'] ?? null, 'scroll_percent' => $s['show_on_scroll_window_perc_scroll'] ?? null],
      'where' => ['pages' => (string) ($s['show_pages'] ?? 'all'), 'show_on' => (array) ($s['show_targets'] ?? []), 'hide_on' => (array) ($s['hide_targets'] ?? [])],
      'frequency' => ['show_to' => (string) ($s['show_to'] ?? 'everyone'), 'times' => $s['count_times_num'] ?? null, 'per' => $s['count_times_mes'] ?? null],
      'audience' => ['mode' => (string) ($s['audience'] ?? 'unknown'), 'list_id' => (string) ($s['audience_list_id'] ?? ''), 'tags' => CesAiCesPpsgen::tagNames((array) ($s['audience_tags'] ?? []))],
      'schedule' => ['dates' => !empty($s['show_date']) ? [$s['show_date_from'] ?? '', $s['show_date_to'] ?? ''] : null, 'days' => !empty($s['show_days_enb']) ? (array) ($s['show_days'] ?? []) : null],
    ];
  }

  public static function save(int $id, array $r, array $fields = null): bool
  {
    $data = ['popup' => ['name' => $r['name'], 'active' => (int) $r['active'], 'settings' => $r['settings'], 'design' => $r['design']]];
    if ($fields !== null) {
      $data['popup']['fields'] = $fields;
    }
    $res = self::m()->editPopup($data, $id);
    if ($res !== false && self::versions()) {
      CesVersionsPpsgen::record('popup', $id, $data);
    }
    return $res !== false;
  }

  public static function versions(): bool
  {
    if (!class_exists('CesVersionsPpsgen') && file_exists(PPSGEN_PLUGIN_DIR . 'modules/dashboard/versions.php')) {
      require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/versions.php';
    }
    return class_exists('CesVersionsPpsgen');
  }

  public static function proHit(array $settings): string
  {
    foreach (self::PRO_KEYS as $k) {
      if (!empty($settings[$k]) && !in_array($settings[$k], ['0', 'disable', 'off', ''], true)) {
        return $k;
      }
    }
    foreach (self::PRO_VALUES as $k => $vals) {
      foreach ((array) ($settings[$k] ?? []) as $v) {
        if (in_array($v, $vals, true)) {
          return $k . '=' . $v;
        }
      }
    }
    return '';
  }

  // New content as elements in the popup's first content column (its frame, design and steps stay)
  public static function replaceContent(array $fields, array $blocks)
  {
    $parent = '';
    $cols = [];
    foreach ($fields as $k => $s) {
      if ($s['field_type'] === 'column') {
        $cols[$k] = $s;
      }
    }
    // the deepest column that holds content elements
    foreach ($fields as $k => $s) {
      if (!in_array($s['field_type'], ['row', 'column'], true) && isset($cols[$s['parent_key']])) {
        $parent = $s['parent_key'];
        break;
      }
    }
    if ($parent === '') {
      $parent = $cols ? (string) array_key_last($cols) : '';
    }
    if ($parent === '') {
      return new WP_Error('no_column', __('This popup has no content column: pick a template first.', 'popup-by-supsystic'));
    }
    // a model element of each type to copy its layout keys from
    $models = [];
    foreach ($fields as $k => $s) {
      if ($s['parent_key'] === $parent && !in_array($s['field_type'], ['row', 'column'], true)) {
        if (!isset($models[$s['field_type']])) {
          $models[$s['field_type']] = $s;
        }
        unset($fields[$k]);
      }
    }
    $i = 0;
    foreach ($blocks as $b) {
      $b = (array) $b;
      $type = ['title' => 'title', 'text' => 'textarea', 'html' => 'textarea', 'button' => 'button', 'form' => 'form', 'image' => 'textarea', 'divider' => 'divider', 'video' => 'iframe'][$b['type'] ?? 'text'] ?? 'textarea';
      $k = CesAiCampaignsPpsgen::key();
      $base = $models[$type] ?? ($models['textarea'] ?? []);
      foreach (array_keys(self::TEXT_KEYS) as $tk) {
        unset($base[$tk]);
      }
      $s = array_merge($base, ['field_key' => $k, 'field_type' => $type, 'parent_key' => $parent, 'order_index' => (string) (++$i), 'field_id' => '']);
      switch ($b['type'] ?? 'text') {
        case 'title':
          $s['title_text'] = sanitize_text_field((string) ($b['text'] ?? ''));
          break;
        case 'button':
          $s['button_text'] = sanitize_text_field((string) ($b['text'] ?? ''));
          $s['button_url'] = esc_url_raw((string) ($b['url'] ?? ''));
          $s['button_type'] = !empty($b['url']) ? 'link' : ($s['button_type'] ?? 'close');
          break;
        case 'form':
          $s['form_id'] = (string) (int) ($b['form_id'] ?? 0);
          break;
        case 'image':
          $s['html_textarea_content'] = '<p><img src="' . esc_url((string) ($b['src'] ?? '')) . '" alt="' . esc_attr((string) ($b['alt'] ?? '')) . '" style="max-width:100%;height:auto" /></p>';
          break;
        case 'video':
          $s['iframe_url'] = esc_url_raw((string) ($b['url'] ?? ''));
          break;
        case 'divider':
          break;
        default:
          $html = isset($b['html']) ? (string) $b['html'] : wpautop(esc_html((string) ($b['text'] ?? '')));
          $s['html_textarea_content'] = wp_kses_post($html);
      }
      $fields[$k] = $s;
    }
    return $fields;
  }
}

$S = 'CesAiSchemaPpsgen';
$C = 'CesAiCesPpsgen';
$P = 'CesAiPopupsPpsgen';

CesAiPpsgen::add('popups-list', [
  'module' => 'popups',
  'label' => 'List popups',
  'description' => 'Popups with live state, trigger, views, conversions and conversion rate.',
  'input' => array_merge(['query' => $S::str('Part of the name.'), 'live' => $S::bool('Only live (true) or only off (false).')], $S::page()),
  'run' => function ($a) use ($P, $C) {
    $f = [];
    if (!empty($a['query'])) {
      // getPopups makes the LIKE pattern itself (a pattern given here was escaped again: no popup ever matched)
      $f['name'] = (string) $a['query'];
    }
    if (isset($a['live'])) {
      $f['active'] = $a['live'] ? '1' : 'x';
    }
    $res = $P::m()->getPopups(['filters' => $f, 'page' => (int) ($a['page'] ?? 1), 'per_page' => (int) ($a['per_page'] ?? 20), 'order_by' => 'id', 'order_dir' => 'DESC', 'columns' => ['settings']]);
    $rows = (array) ($res['rows'] ?? []);
    $ids = array_map(function ($r) {
      return (int) $r['id'];
    }, $rows);
    $stats = $ids ? (array) $P::m()->getPopupStatsSummaryByIds($ids) : [];
    $out = [];
    foreach ($rows as $r) {
      $s = CesAiCesPpsgen::json($r['settings'] ?? '');
      $st = (array) ($stats[(int) $r['id']] ?? []);
      $out[] = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'live' => !empty($r['active']), 'trigger' => (string) ($s['show_on'] ?? ''), 'stats' => $st, 'edit_url' => $C::url('popup', (int) $r['id'])];
    }
    return ['total' => (int) ($res['total'] ?? 0), 'popups' => $out];
  },
]);

CesAiPpsgen::add('popups-get', [
  'module' => 'popups',
  'label' => 'Get a popup',
  'description' => 'One popup: its content elements (titles, texts, buttons, form, timer; element ids for popups-content), trigger, pages, audience, frequency, schedule, design values, custom CSS / JS, results.',
  'input' => ['id' => $S::int('Popup id.')],
  'required' => ['id'],
  'run' => function ($a) use ($P, $C) {
    $id = (int) $a['id'];
    $r = $P::row($id);
    if (!$r) {
      return new WP_Error('not_found', __('No such popup.', 'popup-by-supsystic'));
    }
    $stats = (array) $P::m()->getPopupStatsSummaryByIds([$id]);
    return array_merge([
      'id' => $id,
      'name' => (string) $r['name'],
      'live' => !empty($r['active']),
      'elements' => $P::elements($P::fields($id)),
    ], $P::summary($r), [
      'design' => $r['design'],
      'custom_css' => (string) ($r['settings']['custom_css'] ?? ''),
      'custom_js' => (string) ($r['settings']['custom_js'] ?? ''),
      'ai_js_draft' => (string) ($r['settings']['ai_js_draft'] ?? ''),
      'settings' => array_diff_key($r['settings'], array_flip(['custom_css', 'custom_js', 'ai_js_draft'])),
      'stats' => (array) ($stats[$id] ?? []),
      'class_map' => CesAiDesignPpsgen::classMap('popup', $id),
      'shortcode' => '[supsystic-ces-popup id=' . $id . ']',
      'edit_url' => $C::url('popup', $id),
    ]);
  },
]);

CesAiPpsgen::add('popups-create', [
  'module' => 'popups',
  'label' => 'Create a popup from a template',
  'description' => 'Makes a popup from one of the 300+ CES templates (find one with templates-search; a template with a form makes the form too). The popup is created OFF; change its texts with popups-content, its look with popups-style, when it shows with popups-rules, then popups-switch to go live.',
  'input' => ['template' => $S::str('Template code (templates-search › code).'), 'name' => $S::str('Popup name.')],
  'required' => ['template'],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $r = CesAiTemplatesPpsgen::install((string) $a['template'], (string) ($a['name'] ?? ''), 'popup');
    if (is_wp_error($r)) {
      return $r;
    }
    if (empty($r['popup_id'])) {
      return new WP_Error('wrong_template', __('That template has no popup (it is a form or an email template).', 'popup-by-supsystic'));
    }
    global $wpdb;
    $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['active' => 0], ['id' => (int) $r['popup_id']]);
    return ['ok' => true, 'popup_id' => (int) $r['popup_id'], 'form_id' => (int) ($r['form_id'] ?? 0), 'live' => false, 'summary' => sprintf(__('Popup #%d created from the template (off).', 'popup-by-supsystic'), (int) $r['popup_id']), 'edit_url' => $C::url('popup', (int) $r['popup_id']), '_object' => ['type' => 'popup', 'id' => (int) $r['popup_id']], '_undo' => ['tool' => 'popups-delete', 'id' => (int) $r['popup_id']]];
  },
]);

CesAiPpsgen::add('popups-content', [
  'module' => 'popups',
  'label' => 'Change a popup\'s content',
  'description' => 'Changes texts, links and the form of existing elements (element ids from popups-get), or replaces the whole content with new blocks (title, text/html, button, form, image, video, divider) — the popup\'s frame and design stay. HTML is cleaned (no scripts). Write in the brand voice (ai-brand-voice-get).',
  'input' => [
    'id' => $S::int('Popup id.'),
    'name' => $S::str('New popup name.'),
    'elements' => $S::arr($S::obj([
      'element' => $S::str('Element id.'),
      'title_text' => $S::str('Title text.'),
      'html_textarea_content' => $S::str('Text block HTML.'),
      'button_text' => $S::str('Button text.'),
      'button_url' => $S::str('Button link.'),
      'form_id' => $S::int('Form shown in a form element.'),
      'iframe_url' => $S::str('Video or page URL of an iframe element.'),
      'timer_date' => $S::str('Countdown end (YYYY-MM-DD HH:MM).'),
    ]), 'Changes to existing elements.'),
    'blocks' => $S::arr($S::obj([
      'type' => $S::enum(['title', 'text', 'html', 'button', 'form', 'image', 'video', 'divider'], 'Block type.'),
      'text' => $S::str('Title, button or plain text.'),
      'html' => $S::str('HTML for text blocks.'),
      'url' => $S::str('Button link or video URL.'),
      'src' => $S::str('Image URL.'),
      'alt' => $S::str('Image alternative text.'),
      'form_id' => $S::int('For form: the form id.'),
    ]), 'Or replace the whole content with these blocks, top to bottom.'),
  ],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($P, $C) {
    $id = (int) $a['id'];
    $r = $P::row($id);
    if (!$r) {
      return new WP_Error('not_found', __('No such popup.', 'popup-by-supsystic'));
    }
    if (function_exists('ppsgen_is_pro_item_locked') && ppsgen_is_pro_item_locked('popup', $id)) {
      return new WP_Error('pro_locked', __('This PRO popup is locked while the PRO licence is not active.', 'popup-by-supsystic'));
    }
    $fields = $P::fields($id);
    $before = $fields;
    $n = 0;
    if (!empty($a['blocks'])) {
      $fields = $P::replaceContent($fields, (array) $a['blocks']);
      if (is_wp_error($fields)) {
        return $fields;
      }
      $n = count((array) $a['blocks']);
    }
    foreach ((array) ($a['elements'] ?? []) as $e) {
      $k = sanitize_key((string) ($e['element'] ?? ''));
      if (!isset($fields[$k])) {
        return new WP_Error('not_found', sprintf(__('The popup has no element %s (see popups-get).', 'popup-by-supsystic'), $k));
      }
      foreach (CesAiPopupsPpsgen::TEXT_KEYS as $key => $how) {
        if (!array_key_exists($key, $e) || !$P::keyFor((string) $fields[$k]['field_type'], $key)) {
          continue;
        }
        $v = $e[$key];
        $fields[$k][$key] = $how === 'html' ? wp_kses_post((string) $v) : ($how === 'url' ? esc_url_raw((string) $v) : ($how === 'int' ? (string) (int) $v : sanitize_text_field((string) $v)));
      }
      $n++;
    }
    if (isset($a['name'])) {
      $r['name'] = sanitize_text_field((string) $a['name']);
    }
    if (!$P::save($id, $r, $fields)) {
      return new WP_Error('not_saved', __('The popup was not saved.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'id' => $id, 'changed' => $n, 'summary' => sprintf(_n('Popup “%1$s”: %2$d content change saved (version kept in its history).', 'Popup “%1$s”: %2$d content changes saved (version kept in its history).', $n, 'popup-by-supsystic'), $r['name'], $n), 'edit_url' => $C::url('popup', $id), '_object' => ['type' => 'popup', 'id' => $id], '_undo' => ['tool' => 'popups-restore', 'id' => $id, 'fields' => $before]];
  },
]);

CesAiPpsgen::add('popups-style', [
  'module' => 'popups',
  'label' => 'Change a popup\'s look',
  'description' => 'Sets design values (the keys popups-get › design lists: popup_width, popup_background, popup_font_color, popup_border_radius, overlay…), custom CSS, or applies the site\'s Brand kit colours and fonts.',
  'input' => [
    'id' => $S::int('Popup id.'),
    'design' => $S::map('Design key → value (only keys the popup has).'),
    'custom_css' => $S::str('Custom CSS over the design settings. Start every selector with .ppsgenPopup-{{ID}} and use only the classes of class_map (popups-get answers it); never the number, never invented classes.'),
    'brand_kit' => $S::bool('Apply the Brand kit colours and fonts.'),
  ],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($P, $C) {
    $id = (int) $a['id'];
    $r = $P::row($id);
    if (!$r) {
      return new WP_Error('not_found', __('No such popup.', 'popup-by-supsystic'));
    }
    $before = ['design' => $r['design'], 'custom_css' => (string) ($r['settings']['custom_css'] ?? '')];
    $unknown = [];
    foreach ((array) ($a['design'] ?? []) as $k => $v) {
      if (!array_key_exists($k, $r['design']) || is_array($v)) {
        $unknown[] = (string) $k;
        continue;
      }
      $r['design'][$k] = sanitize_text_field((string) $v);
    }
    $idFixed = 0;
    if (isset($a['custom_css'])) {
      list($css, $idFixed) = CesAiCesPpsgen::fixIdSelectors(CesAiCesPpsgen::idToken(wp_strip_all_tags((string) $a['custom_css']), $id), 'popup');
      $r['settings']['custom_css'] = $css;
    }
    $fields = null;
    if (!empty($a['brand_kit'])) {
      if (!CesAiCesPpsgen::brand()) {
        return new WP_Error('no_brand_kit', __('The Brand kit is not available.', 'popup-by-supsystic'));
      }
      list($r['design'], $fields) = CesTemplateBrandPpsgen::popup($r['design'], $P::fields($id), CesBrandKitPpsgen::get());
    }
    if (!$P::save($id, $r, $fields)) {
      return new WP_Error('not_saved', __('The popup was not saved.', 'popup-by-supsystic'));
    }
    if (isset($a['custom_css'])) {
      CesAiDesignPpsgen::noteCss('popup', $id, $before['custom_css'], (string) $r['settings']['custom_css']);
    }
    return ['ok' => true, 'id' => $id, 'ignored_keys' => $unknown, 'summary' => sprintf(__('Popup “%s”: look updated.', 'popup-by-supsystic'), $r['name']), 'css_fixed' => !empty($idFixed) ? sprintf('%d selectors started with {{ID}} alone (no selector): .ppsgenPopup-{{ID}} added in front.', $idFixed) : null, 'class_map' => CesAiDesignPpsgen::classMap('popup', $id), 'edit_url' => $C::url('popup', $id), '_object' => ['type' => 'popup', 'id' => $id], '_undo' => ['tool' => 'popups-restore', 'id' => $id, 'design' => $before['design'], 'custom_css' => $before['custom_css']]];
  },
]);

CesAiPpsgen::add('popups-js', [
  'module' => 'popups',
  'label' => 'Suggest JavaScript for a popup',
  'description' => 'Saves JavaScript for a popup as a DRAFT only: it never runs until a person reviews it in the popup editor (Custom JS › AI draft), inserts it into the code and saves. Tell the person that. Allowed only when the site owner switched on "AI may write JavaScript" in AI › Permissions.',
  'input' => ['id' => $S::int('Popup id.'), 'js' => $S::str('The JavaScript (runs in jQuery(function($){ … })). Selectors start with .ppsgenPopup-{{ID}} and use only the classes of class_map (popups-get); never the number.')],
  'required' => ['id', 'js'],
  'edition' => 'pro',
  'kind' => 'write',
  'run' => function ($a) use ($P, $C) {
    if (!CesAiSettingsPpsgen::on('js')) {
      return new WP_Error('js_off', __('JavaScript from the AI is off (AI › Permissions): a person writes it in the popup editor.', 'popup-by-supsystic'));
    }
    $id = (int) $a['id'];
    $r = $P::row($id);
    if (!$r) {
      return new WP_Error('not_found', __('No such popup.', 'popup-by-supsystic'));
    }
    $r['settings']['ai_js_draft'] = CesAiCesPpsgen::fixIdSelectors(CesAiCesPpsgen::idToken((string) $a['js'], $id), 'popup', true)[0];
    $r['settings']['ai_js_draft_at'] = current_time('mysql');
    if (!$P::save($id, $r)) {
      return new WP_Error('not_saved', __('The draft was not saved.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'id' => $id, 'draft' => true, 'where' => 'Popup editor › Custom JS › AI draft', 'summary' => __('JavaScript saved as a draft — it does not run. In the popup editor open Custom JS › AI draft, insert it into your code and save.', 'popup-by-supsystic'), 'edit_url' => $C::url('popup', $id), '_object' => ['type' => 'popup', 'id' => $id]];
  },
]);

CesAiPpsgen::add('popups-rules', [
  'module' => 'popups',
  'label' => 'Set when and where a popup shows',
  'description' => 'Trigger (page load with a delay, exit intent, scroll %, click on an element, inactivity, page bottom…), pages (all or chosen: "post:ID", "term:category:ID", "special:front_page"), audience (unknown visitors, known contacts, on a list, with or without tags), frequency, and dates, hours and days. For other keys use settings (only keys the popup has; popups-get › settings).',
  'input' => [
    'id' => $S::int('Popup id.'),
    'trigger' => $S::enum(['page_load', 'on_exit', 'scroll_window', 'click_on_element', 'click_on_page', 'after_inactive', 'page_bottom', 'after_comment', 'after_checkout', 'link_follow', 'build_in_page', 'adblock_detected', 'visit_several_pages', 'js_event'], 'When it opens.'),
    'delay_seconds' => $S::int('For page_load: seconds after the page opens.', ['minimum' => 0]),
    'scroll_percent' => $S::int('For scroll_window: how far down (%).', ['minimum' => 0, 'maximum' => 100]),
    'pages' => $S::enum(['all', 'chosen'], 'All pages, or only the chosen ones (show_on).'),
    'show_on' => $S::strs('Targets to show on: "post:ID", "term:category:ID", "special:front_page"…'),
    'hide_on' => $S::strs('Targets to hide on.'),
    'audience' => $S::enum(['unknown', 'known', 'in_list', 'not_in_list', 'with_tags', 'without_tags'], 'Who sees it (unknown = everyone).'),
    'audience_list_id' => $S::str('For in_list / not_in_list.'),
    'audience_tags' => $S::strs('For with_tags / without_tags.'),
    'show_to' => $S::enum(['everyone', 'first_time_visit', 'count_times', 'until_make_action'], 'How often.'),
    'date_from' => $S::str('Show from this day (YYYY-MM-DD).'),
    'date_to' => $S::str('Show until this day (YYYY-MM-DD).'),
    'days' => $S::strs('Only on these week days (monday…sunday).'),
    'countries_rule' => $S::enum(['', 'show', 'hide'], 'Countries: show only in / hide in the countries given ("" = off).'),
    'countries' => $S::strs('ISO country codes (DE, AT, CH…).'),
    'devices_rule' => $S::enum(['', 'show', 'hide'], 'Devices: show only on / hide on ("" = off).'),
    'devices' => $S::strs('mobile, tablet, desktop.'),
    'logged_in' => $S::enum(['', 'only', 'hide'], 'Only for logged-in users, or hide for them ("" = both).'),
    'woo_cart' => $S::enum(['', 'not_empty', 'empty'], 'WooCommerce: cart not empty / empty.'),
    'woo_cart_min_total' => $S::num('WooCommerce: cart total at least.'),
    'woo_cart_contains' => $S::strs('WooCommerce: cart has these products ("post:ID").'),
    'woo_customer' => $S::enum(['', 'never_ordered', 'has_ordered'], 'WooCommerce: customer never ordered / has ordered.'),
    'settings' => $S::map('Other settings keys → values.'),
  ],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($P, $C) {
    $id = (int) $a['id'];
    $r = $P::row($id);
    if (!$r) {
      return new WP_Error('not_found', __('No such popup.', 'popup-by-supsystic'));
    }
    $before = $r['settings'];
    $s = &$r['settings'];
    if (isset($a['trigger'])) {
      $s['show_on'] = (string) $a['trigger'];
    }
    if (isset($a['delay_seconds'])) {
      $s['show_on_page_load_delay'] = (string) (int) $a['delay_seconds'];
    }
    if (isset($a['scroll_percent'])) {
      $s['show_on_scroll_window_perc_scroll'] = (string) (int) $a['scroll_percent'];
    }
    if (isset($a['pages'])) {
      $s['show_pages'] = $a['pages'] === 'chosen' ? 'show_on_pages' : 'all';
    }
    foreach (['show_on' => 'show_targets', 'hide_on' => 'hide_targets'] as $in => $key) {
      if (isset($a[$in])) {
        $s[$key] = array_values(array_filter(array_map('sanitize_text_field', (array) $a[$in])));
      }
    }
    if (isset($a['audience'])) {
      $s['audience'] = (string) $a['audience'];
    }
    if (isset($a['audience_list_id'])) {
      $s['audience_list_id'] = (string) $a['audience_list_id'];
    }
    if (isset($a['audience_tags'])) {
      $s['audience_tags'] = array_map('strval', CesAiCesPpsgen::tagIds((array) $a['audience_tags']));
    }
    if (isset($a['show_to'])) {
      $s['show_to'] = (string) $a['show_to'];
    }
    if (isset($a['date_from']) || isset($a['date_to'])) {
      $s['show_date'] = '1';
      $s['show_date_from'] = (string) ($a['date_from'] ?? ($s['show_date_from'] ?? ''));
      $s['show_date_to'] = (string) ($a['date_to'] ?? ($s['show_date_to'] ?? ''));
    }
    if (isset($a['days'])) {
      $s['show_days_enb'] = '1';
      $s['show_days'] = array_values((array) $a['days']);
    }
    if (isset($a['countries_rule'])) {
      $s['hide_for_countries_action'] = (string) $a['countries_rule'];
    }
    if (isset($a['countries'])) {
      $s['hide_for_countries'] = array_values(array_filter(array_map(function ($c) {
        return strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) $c), 0, 2));
      }, (array) $a['countries'])));
    }
    if (isset($a['devices_rule'])) {
      $s['hide_for_devices_action'] = (string) $a['devices_rule'];
    }
    if (isset($a['devices'])) {
      $s['hide_for_devices'] = array_values(array_intersect(['mobile', 'tablet', 'desktop'], (array) $a['devices']));
    }
    if (isset($a['logged_in'])) {
      $s['show_for_logged_in'] = $a['logged_in'] === 'only' ? '1' : '0';
      $s['hide_for_logged_in'] = $a['logged_in'] === 'hide' ? '1' : '0';
    }
    foreach (['woo_cart' => 'woo_cart_rule', 'woo_customer' => 'woo_customer'] as $in => $key) {
      if (isset($a[$in])) {
        $s[$key] = (string) $a[$in];
      }
    }
    if (isset($a['woo_cart_min_total'])) {
      $s['woo_cart_min_total'] = (string) ($a['woo_cart_min_total'] + 0);
    }
    if (isset($a['woo_cart_contains'])) {
      $s['woo_cart_contains'] = array_values(array_filter(array_map('sanitize_text_field', (array) $a['woo_cart_contains'])));
    }
    $ignored = [];
    foreach ((array) ($a['settings'] ?? []) as $k => $v) {
      if (!array_key_exists($k, $before) || in_array($k, CesAiPopupsPpsgen::LOCKED, true)) {
        $ignored[] = (string) $k;
        continue;
      }
      $s[$k] = is_array($v) ? array_map('sanitize_text_field', $v) : sanitize_text_field((string) $v);
    }
    unset($s);
    if (!$C::pro()) {
      // a PRO rule newly set (one the popup had already keeps working as before)
      $hit = $P::proHit($r['settings']);
      if ($hit !== '' && $P::proHit($before) !== $hit) {
        return new WP_Error('pro_required', sprintf(__('%s needs CES PRO.', 'popup-by-supsystic'), $hit), ['upgrade_url' => $C::proUrl()]);
      }
    }
    if (!$P::save($id, $r)) {
      return new WP_Error('not_saved', __('The popup was not saved.', 'popup-by-supsystic'));
    }
    $fresh = $P::row($id);
    return array_merge(['ok' => true, 'id' => $id, 'ignored_keys' => $ignored, 'summary' => sprintf(__('Popup “%s”: display rules saved.', 'popup-by-supsystic'), $r['name'])], $P::summary($fresh), ['edit_url' => $C::url('popup', $id), '_object' => ['type' => 'popup', 'id' => $id], '_undo' => ['tool' => 'popups-restore', 'id' => $id, 'settings' => $before]]);
  },
]);

CesAiPpsgen::add('popups-switch', [
  'module' => 'popups',
  'label' => 'Put a popup live or off',
  'description' => 'Live: visitors start seeing it by its rules. Off: it stops showing.',
  'input' => ['id' => $S::int('Popup id.'), 'live' => $S::bool('Live (true) or off (false).')],
  'required' => ['id', 'live'],
  'kind' => 'live',
  'confirm' => function ($a) use ($P) {
    if (empty($a['live'])) {
      return null;
    }
    $r = $P::row((int) $a['id']);
    if (!$r) {
      return new WP_Error('not_found', __('No such popup.', 'popup-by-supsystic'));
    }
    $sum = $P::summary($r);
    return ['category' => 'live', 'count' => 1, 'summary' => sprintf(__('Put the popup “%1$s” live: it shows on %2$s pages, trigger %3$s, to %4$s.', 'popup-by-supsystic'), $r['name'], $sum['where']['pages'], $sum['trigger']['on'], $sum['audience']['mode'] === 'unknown' ? __('every visitor', 'popup-by-supsystic') : $sum['audience']['mode'])];
  },
  'run' => function ($a) use ($P, $C) {
    global $wpdb;
    $id = (int) $a['id'];
    $r = $P::row($id);
    if (!$r) {
      return new WP_Error('not_found', __('No such popup.', 'popup-by-supsystic'));
    }
    $on = !empty($a['live']) ? 1 : 0;
    $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['active' => $on, 'updated_at' => current_time('mysql')], ['id' => $id]);
    do_action('ppsgen_popup_active_changed', $id, $on);
    return ['ok' => true, 'id' => $id, 'live' => (bool) $on, 'summary' => $on ? sprintf(__('Popup “%s” is live.', 'popup-by-supsystic'), $r['name']) : sprintf(__('Popup “%s” is off.', 'popup-by-supsystic'), $r['name']), 'edit_url' => $C::url('popup', $id), '_object' => ['type' => 'popup', 'id' => $id], '_undo' => ['tool' => 'popups-switch', 'id' => $id, 'live' => !$on]];
  },
]);

CesAiPpsgen::add('popups-duplicate', [
  'module' => 'popups',
  'label' => 'Duplicate a popup',
  'description' => 'Makes an off copy of a popup with its content, design and rules.',
  'input' => ['id' => $S::int('Popup id.')],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($P, $C) {
    global $wpdb;
    $new = (int) $P::m()->duplicatePopup((int) $a['id']);
    if (!$new) {
      return new WP_Error('not_saved', __('The copy was not made.', 'popup-by-supsystic'));
    }
    $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['active' => 0], ['id' => $new]);
    return ['ok' => true, 'id' => $new, 'summary' => sprintf(__('Popup copy #%d made (off).', 'popup-by-supsystic'), $new), 'edit_url' => $C::url('popup', $new), '_object' => ['type' => 'popup', 'id' => $new], '_undo' => ['tool' => 'popups-delete', 'id' => $new]];
  },
]);

CesAiPpsgen::add('popups-delete', [
  'module' => 'popups',
  'label' => 'Delete a popup',
  'description' => 'Deletes a popup with its results. A form made together with it (used nowhere else) goes with it, named in the plan. Cannot be undone.',
  'input' => ['id' => $S::int('Popup id.')],
  'required' => ['id'],
  'kind' => 'delete',
  'confirm' => function ($a) use ($P) {
    $r = $P::row((int) $a['id']);
    if (!$r) {
      return new WP_Error('not_found', __('No such popup.', 'popup-by-supsystic'));
    }
    // the form made with it goes too (it would be an orphan); the plan names it, so the yes covers both
    $own = $P::ownForms((int) $a['id']);
    if ($own) {
      return ['category' => 'delete', 'count' => 1 + count($own), 'summary' => sprintf(__('Delete the popup “%1$s” and its form “%2$s” with their results. This cannot be undone.', 'popup-by-supsystic'), $r['name'], implode('”, “', array_column($own, 'name')))];
    }
    return ['category' => 'delete', 'count' => 1, 'summary' => sprintf(__('Delete the popup “%s” with its results. This cannot be undone.', 'popup-by-supsystic'), $r['name'])];
  },
  'run' => function ($a) use ($P) {
    $r = $P::row((int) $a['id']);
    if (!$r) {
      return new WP_Error('not_found', __('No such popup.', 'popup-by-supsystic'));
    }
    $own = $P::ownForms((int) $a['id']);
    $P::m()->deletePopup((int) $a['id']);
    if ($own) {
      foreach ($own as $f) {
        CesAiFormsPpsgen::m()->deleteForm((int) $f['id']);
      }
      return ['ok' => true, 'deleted_forms' => array_column($own, 'id'), 'summary' => sprintf(__('Popup “%1$s” and its form “%2$s” deleted.', 'popup-by-supsystic'), $r['name'], implode('”, “', array_column($own, 'name')))];
    }
    return ['ok' => true, 'summary' => sprintf(__('Popup “%s” deleted.', 'popup-by-supsystic'), $r['name'])];
  },
]);

CesAiPpsgen::add('popups-history', [
  'module' => 'popups',
  'label' => 'Popup history',
  'description' => 'The last saved versions of a popup (restore one with popups-restore).',
  'input' => ['id' => $S::int('Popup id.')],
  'required' => ['id'],
  'run' => function ($a) {
    if (!CesAiPopupsPpsgen::versions()) {
      return ['versions' => []];
    }
    $out = [];
    foreach ((array) CesVersionsPpsgen::all('popup', (int) $a['id']) as $v) {
      $out[] = ['version' => (int) $v['id'], 'current' => !empty($v['current']), 'saved_at' => (string) $v['date'], 'by' => (string) $v['user']];
    }
    return ['versions' => $out];
  },
]);

CesAiPpsgen::add('popups-restore', [
  'module' => 'popups',
  'label' => 'Restore a popup version',
  'description' => 'Puts back a saved version of a popup (version id from popups-history). Undo of an AI change is the Undo button in AI › Activity.',
  // the undo of an AI change gets its stored before-state from AI › Activity ($ctx undo_payload), never from arguments
  'input' => ['id' => $S::int('Popup id.'), 'version' => $S::int('Version id from popups-history.')],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a, $ctx = []) use ($P, $C) {
    $id = (int) $a['id'];
    $r = $P::row($id);
    if (!$r) {
      return new WP_Error('not_found', __('No such popup.', 'popup-by-supsystic'));
    }
    $u = CesAiCesPpsgen::undoPayload($ctx);
    // the popup's JavaScript stays as it is: neither a version nor an undo brings code back through the AI
    $keepJs = array_intersect_key((array) $r['settings'], array_flip(CesAiCesPpsgen::JS_KEYS));
    $fields = null;
    if (!empty($a['version']) && CesAiPopupsPpsgen::versions()) {
      $data = CesVersionsPpsgen::keepActive('popup', $id, CesVersionsPpsgen::get('popup', $id, (int) $a['version']));
      $data = isset($data['popup']) && is_array($data['popup']) ? $data['popup'] : null;
      if (!$data) {
        return new WP_Error('not_found', __('No such version.', 'popup-by-supsystic'));
      }
      $r['settings'] = CesAiCesPpsgen::json($data['settings'] ?? $r['settings']);
      $r['design'] = CesAiCesPpsgen::json($data['design'] ?? $r['design']);
      $r['active'] = (int) ($data['active'] ?? $r['active']);
      $fields = isset($data['fields']) && is_array($data['fields']) ? $data['fields'] : null;
    } elseif ($u) {
      if (isset($u['fields']) && is_array($u['fields'])) {
        $fields = $u['fields'];
      }
      if (isset($u['design']) && is_array($u['design'])) {
        $r['design'] = $u['design'];
      }
      if (isset($u['settings']) && is_array($u['settings'])) {
        $r['settings'] = $u['settings'];
      }
      if (isset($u['custom_css'])) {
        $r['settings']['custom_css'] = (string) $u['custom_css'];
      }
    } else {
      return new WP_Error('invalid_input', __('Give the version id from popups-history.', 'popup-by-supsystic'));
    }
    $r['settings'] = array_merge(array_diff_key((array) $r['settings'], array_flip(CesAiCesPpsgen::JS_KEYS)), $keepJs);
    if (!$P::save($id, $r, $fields)) {
      return new WP_Error('not_saved', __('The popup was not restored.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'id' => $id, 'summary' => sprintf(__('Popup “%s” restored.', 'popup-by-supsystic'), $r['name']), 'edit_url' => $C::url('popup', $id), '_object' => ['type' => 'popup', 'id' => $id]];
  },
]);

CesAiPpsgen::add('popups-stats', [
  'module' => 'popups',
  'label' => 'Popup results',
  'description' => 'Views, unique views, conversions, conversion rate, time on screen and the trend by day for one popup; its goal (any action, form sent, click, code copied, sale) with the people who reached it and their share; with an A/B test, each variant and the winner.',
  'input' => ['id' => $S::int('Popup id.'), 'days' => $S::int('Trend period in days (default 30).', ['minimum' => 1, 'maximum' => 365])],
  'required' => ['id'],
  'run' => function ($a) use ($P) {
    $id = (int) $a['id'];
    if (!$P::row($id)) {
      return new WP_Error('not_found', __('No such popup.', 'popup-by-supsystic'));
    }
    $stats = (array) $P::m()->getPopupStatsSummaryByIds([$id]);
    $ab = CesAiCesPpsgen::need('CesAbPpsgen', 'modules/popup/ab.php') ? CesAbPpsgen::stats($id, 'popup', CesAbPpsgen::goal($id)) : null;
    $goal = CesGoalPpsgen::of($id);
    $reached = CesGoalPpsgen::counts($id, $goal);
    if ($goal === CesGoalPpsgen::ANY) {
      $reached['done'] = CesStatsPpsgen::totals('p', [$id])[$id]['actors'];
    }
    return ['id' => $id, 'goal' => ['goal' => $goal, 'name' => CesGoalPpsgen::label($goal), 'people' => $reached['done'], 'of_people_who_saw_it' => $reached['seen'], 'rate' => $reached['seen'] > 0 ? round(min(1, $reached['done'] / $reached['seen']) * 100, 2) : null, 'since' => CesStatsPpsgen::since()], 'summary_stats' => (array) ($stats[$id] ?? []), 'trend' => $P::m()->getPopupTrend($id, 'day', (int) ($a['days'] ?? 30)), 'ab' => $ab, 'revenue' => CesAiCesPpsgen::need('CesRevenuePpsgen', 'modules/eca/revenue.php') ? CesRevenuePpsgen::forPopup($id) : null];
  },
]);
