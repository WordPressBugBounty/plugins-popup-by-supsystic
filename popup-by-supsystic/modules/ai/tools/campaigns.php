<?php
/**
 * CES AI tools: newsletters, automations (with their steps), email templates (wrappers) and email content.
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiCampaignsPpsgen
{
  // Step settings the Free edition does not run (the editor marks them PRO; the tools refuse them without PRO)
  const PRO_STEP = ['tag_not', 'add_tag_view', 'delete_tag_view', 'add_tag_click', 'delete_tag_click', 'add_tag_unsubscribe', 'is_loop'];
  const PRO_CHAIN = ['is_verified', 'entry_field', 'exit_tag_yes', 'exit_tag_not', 'exit_field', 'add_tag_unsubscribe'];

  public static function m()
  {
    return CesAiCesPpsgen::eca();
  }

  public static function chain(int $id): array
  {
    $row = $id > 0 ? self::m()->getChainById($id) : null;
    if (!$row) {
      return [];
    }
    $row = (array) $row;
    $row['settings'] = CesAiCesPpsgen::json($row['settings'] ?? '');
    return $row;
  }

  public static function isNewsletter(int $id): bool
  {
    return (bool) self::m()->isNewsletter($id);
  }

  public static function steps(int $chainId): array
  {
    $steps = (array) self::m()->getChainStep($chainId);
    usort($steps, function ($a, $b) {
      return ((int) $a['step_order'] <=> (int) $b['step_order']) ?: ((int) $a['id'] <=> (int) $b['id']);
    });
    foreach ($steps as &$s) {
      $s['settings'] = CesAiCesPpsgen::json($s['settings'] ?? '');
    }
    return $steps;
  }

  // Merge the changes into the chain settings and save (the model replaces the whole set, so read first)
  public static function saveChain(int $id, array $changes): bool
  {
    $c = self::chain($id);
    if (!$c) {
      return false;
    }
    $s = array_merge($c['settings'], $changes);
    $s['name'] = (string) ($changes['name'] ?? $c['name']);
    $s['active'] = (string) ($changes['active'] ?? $c['active']);
    $s['template_id'] = (string) ($changes['template_id'] ?? ($c['template_id'] ?: 1));
    return self::m()->saveChainOptions($id, ['chain' => ['options' => $s]]) !== false;
  }

  public static function saveStep(int $stepId, array $current, array $changes): bool
  {
    $s = array_merge($current, $changes);
    if (!isset($s['active'])) {
      $s['active'] = 1;
    }
    if (empty($s['name'])) {
      $s['name'] = 'Email';
    }
    return self::m()->saveChainStepOptions($stepId, ['chain' => ['step_options' => $s]]) !== false;
  }

  public static function key(): string
  {
    return strtolower(substr(str_shuffle('abcdefghijklmnopqrstuvwxyz0123456789'), 0, 11));
  }

  /**
   * Email content as blocks: html (one text block) or blocks [{type: title|text|button|image|divider, text, html,
   * url, src, alt}] → the step's row / column / block tree. Returns the step_fields array.
   */
  /**
   * The accent of an email template (its button, else its most colourful header or band), so the blocks the AI
   * writes into an email use the same colour as the template around them; null when the template has none
   */
  public static function templateAccent(int $templateId): ?string
  {
    global $wpdb;
    if ($templateId <= 0) {
      return null;
    }
    $best = null;
    $bestScore = 0.0;
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT type, settings FROM {$wpdb->prefix}ppsgen_eca_fields WHERE owner_type = 'template' AND owner_id = %d", $templateId), ARRAY_A) as $r) {
      $st = CesAiCesPpsgen::json($r['settings']);
      $c = CesAiDesignPpsgen::hex($st['background'] ?? '');
      if (!$c) {
        continue;
      }
      list($R, $G, $B) = CesAiBlankPpsgen::rgb($c);
      $max = max($R, $G, $B) / 255;
      $min = min($R, $G, $B) / 255;
      $l = ($max + $min) / 2;
      $sat = $max === $min ? 0 : ($max - $min) / (1 - abs(2 * $l - 1));
      $lum = CesAiBlankPpsgen::lum($c);
      if ($sat < 0.35 || $lum < 0.03 || $lum > 0.8) {
        continue;
      }
      $score = $sat + ((string) ($st['field_type'] ?? $r['type']) === 'button' ? 1 : 0);
      if ($score > $bestScore) {
        $bestScore = $score;
        $best = $c;
      }
    }
    return $best;
  }

  public static function blocks(array $content, ?string $accent = null): array
  {
    $row = self::key();
    $col = self::key();
    $fields = [
      $row => ['field_key' => $row, 'field_type' => 'row', 'parent_key' => '', 'order_index' => 1, 'width_select' => 'manual', 'width' => '100', 'width_unit' => '%'],
      $col => ['field_key' => $col, 'field_type' => 'column', 'parent_key' => $row, 'order_index' => 1, 'width_select' => 'manual', 'width' => '100', 'width_unit' => '%'],
    ];
    $items = [];
    if (!empty($content['blocks']) && is_array($content['blocks'])) {
      $items = $content['blocks'];
    } elseif (isset($content['html']) && $content['html'] !== '') {
      $items = [['type' => 'text', 'html' => (string) $content['html']]];
    }
    $i = 0;
    // the look of the email editor's blocks, in the template's accent or the Brand kit (a button is a button)
    $look = self::emailLook($accent);
    foreach ($items as $b) {
      $b = (array) $b;
      $k = self::key();
      $base = ['field_key' => $k, 'parent_key' => $col, 'order_index' => ++$i];
      switch ($b['type'] ?? 'text') {
        case 'title':
          $fields[$k] = $base + ['field_type' => 'title', 'title_text' => sanitize_text_field((string) ($b['text'] ?? ''))] + $look['title'];
          break;
        case 'button':
          $fields[$k] = $base + ['field_type' => 'button', 'button_text' => sanitize_text_field((string) ($b['text'] ?? '')), 'button_url' => esc_url_raw((string) ($b['url'] ?? ''))] + $look['button'];
          break;
        case 'coupon':
          $fields[$k] = $base + ['field_type' => 'textarea', 'html_textarea_content' => self::couponHtml((string) ($b['text'] ?? ''), (string) ($b['label'] ?? ''), $look)] + $look['text'];
          break;
        case 'image':
          $fields[$k] = $base + ['field_type' => 'image', 'image_src' => esc_url_raw((string) ($b['src'] ?? '')), 'image_url' => esc_url_raw((string) ($b['url'] ?? '')), 'image_alt' => sanitize_text_field((string) ($b['alt'] ?? ''))];
          break;
        case 'divider':
          $fields[$k] = $base + ['field_type' => 'divider'];
          break;
        default:
          $html = isset($b['html']) ? (string) $b['html'] : wpautop(esc_html((string) ($b['text'] ?? '')));
          $fields[$k] = $base + ['field_type' => 'textarea', 'html_textarea_content' => wp_kses_post($html)] + $look['text'];
      }
    }
    return $fields;
  }

  /** A coupon box: a tinted card with a dashed border in the accent colour and the code in large letters */
  public static function couponHtml(string $code, string $label, array $look): string
  {
    $acc = $look['accent'];
    $tint = CesAiBlankPpsgen::mix($acc, '#ffffff', 0.9);
    $codeColour = CesAiDesignPpsgen::readable($tint, $acc, 4.5);
    $muted = CesAiDesignPpsgen::readable($tint, $look['muted'], 4.5);
    $label = $label !== '' ? $label : __('Your code', 'popup-by-supsystic');
    return '<div style="margin:6px 0 10px;padding:18px 16px;border:2px dashed ' . $acc . ';border-radius:12px;background:' . $tint . ';text-align:center">'
      . '<div style="font-size:13px;line-height:18px;letter-spacing:.14em;text-transform:uppercase;font-weight:700;color:' . $muted . '">' . esc_html($label) . '</div>'
      . '<div style="margin-top:6px;font-size:32px;line-height:40px;font-weight:800;letter-spacing:.16em;color:' . $codeColour . '">' . esc_html(strtoupper(trim($code))) . '</div>'
      . '</div>';
  }

  /** Settings of email title / text / button blocks: readable sizes, the accent of the template or the Brand kit */
  public static function emailLook(?string $accent = null): array
  {
    $t = CesAiBlankPpsgen::tokens();
    if ($accent) {
      $t['main'] = $accent;
      $t['onMain'] = CesAiBlankPpsgen::ratio('#ffffff', $accent) >= 4.5 ? '#ffffff' : CesAiDesignPpsgen::readable($accent, '#ffffff', 4.5);
      $t['ink'] = CesAiDesignPpsgen::readable('#ffffff', $accent, 4.5);
    }
    $pad = function ($top, $right, $bottom, $left) {
      return ['padding_top' => (string) $top, 'padding_top_unit' => 'px', 'padding_right' => (string) $right, 'padding_right_unit' => 'px', 'padding_bottom' => (string) $bottom, 'padding_bottom_unit' => 'px', 'padding_left' => (string) $left, 'padding_left_unit' => 'px'];
    };
    return [
      'title' => ['title_tag' => 'h2', 'font_size' => '28', 'font_size_unit' => 'px', 'font_lh' => '34', 'font_lh_unit' => 'px', 'font_weight' => 'bold', 'font_color' => $t['text']] + $pad(6, 0, 10, 0),
      'text' => ['font_size' => '16', 'font_size_unit' => 'px', 'font_lh' => '26', 'font_lh_unit' => 'px', 'font_color' => $t['textSoft'], 'link_color' => $t['ink']] + $pad(0, 0, 8, 0),
      'accent' => $t['main'],
      'muted' => $t['muted'],
      'button' => ['text_align' => 'center', 'background' => $t['main'], 'font_color' => $t['onMain'], 'font_size' => '16', 'font_size_unit' => 'px', 'font_lh' => '22', 'font_lh_unit' => 'px', 'font_weight' => 'bold', 'border_radius' => (string) min((int) $t['rb'], 28), 'border_radius_unit' => 'px', 'margin_top' => '12', 'margin_top_unit' => 'px', 'margin_bottom' => '12', 'margin_bottom_unit' => 'px', 'link_text_decoration' => 'none'] + $pad(15, 24, 15, 24),
    ];
  }

  public static function setContent(int $stepId, array $content): bool
  {
    global $wpdb;
    $tpl = (int) $wpdb->get_var($wpdb->prepare("SELECT c.template_id FROM {$wpdb->prefix}ppsgen_eca_chain_step s JOIN {$wpdb->prefix}ppsgen_eca_chains c ON c.id = s.chain_id WHERE s.id = %d", $stepId));
    $fields = self::blocks($content, self::templateAccent($tpl));
    if (count($fields) <= 2) {
      return false;
    }
    return (bool) self::m()->saveChainStepFields($stepId, ['chain' => ['step_fields' => $fields]]);
  }

  // What an email says, for reading: its blocks as simple items
  public static function content(int $stepId, string $owner = 'chain_step'): array
  {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT fkey, parent_key, type, settings, order_index FROM {$wpdb->prefix}ppsgen_eca_fields WHERE owner_type = %s AND owner_id = %d ORDER BY order_index ASC, id ASC", $owner, $stepId), ARRAY_A);
    $out = [];
    foreach ((array) $rows as $r) {
      $s = CesAiCesPpsgen::json($r['settings']);
      switch ($r['type']) {
        case 'title':
          $out[] = ['block' => $r['fkey'], 'type' => 'title', 'text' => (string) ($s['title_text'] ?? '')];
          break;
        case 'textarea':
          $out[] = ['block' => $r['fkey'], 'type' => 'text', 'html' => (string) ($s['html_textarea_content'] ?? '')];
          break;
        case 'button':
          $out[] = ['block' => $r['fkey'], 'type' => 'button', 'text' => (string) ($s['button_text'] ?? ''), 'url' => (string) ($s['button_url'] ?? '')];
          break;
        case 'image':
          $out[] = ['block' => $r['fkey'], 'type' => 'image', 'src' => (string) ($s['image_src'] ?? ''), 'url' => (string) ($s['image_url'] ?? '')];
          break;
        case 'divider':
        case 'email_content':
        case 'unsubscribe':
          $out[] = ['block' => $r['fkey'], 'type' => $r['type']];
          break;
      }
    }
    return $out;
  }

  public static function contentProps(): array
  {
    $S = 'CesAiSchemaPpsgen';
    return $S::obj([
      'html' => $S::str('The email body as HTML (one text block). Use {{contact.first_name|there}} for the first name with a fallback.'),
      'blocks' => $S::arr($S::obj([
        'type' => $S::enum(['title', 'text', 'button', 'coupon', 'image', 'divider'], 'Block type. coupon = a highlighted coupon box: put the code in text (and a label like "Your code").'),
        'text' => $S::str('Title, button or plain text; for coupon: the code.'),
        'label' => $S::str('For coupon: the line above the code (default "Your code").'),
        'html' => $S::str('For text: HTML.'),
        'url' => $S::str('For button and image: the link.'),
        'src' => $S::str('For image: the picture URL.'),
        'alt' => $S::str('For image: alternative text.'),
      ]), 'Or the body as blocks, top to bottom.'),
    ], 'Email body: html or blocks.');
  }

  public static function deadlineTs(string $when)
  {
    $ts = strtotime($when . ' ' . wp_timezone_string());
    if (!$ts) {
      $ts = strtotime($when);
    }
    return $ts && $ts > time() ? $ts : false;
  }

  // Entry / exit rules from the AI shape
  public static function rules(array $a, string $prefix): array
  {
    $s = [];
    if (isset($a['tags'])) {
      $s[$prefix . '_tag_yes'] = array_map('strval', CesAiCesPpsgen::tagIds((array) $a['tags'], true));
      $s[$prefix . '_tag_yes_condition'] = ($a['tags_match'] ?? 'any') === 'all' ? 'and' : 'or';
    }
    if (isset($a['not_tags'])) {
      $s[$prefix . '_tag_not'] = array_map('strval', CesAiCesPpsgen::tagIds((array) $a['not_tags'], true));
      $s[$prefix . '_tag_not_condition'] = 'or';
    }
    if (isset($a['fields'])) {
      $s[$prefix . '_field'] = array_values(array_map(function ($f) {
        return ['slug' => sanitize_key((string) ($f['slug'] ?? '')), 'operator' => (string) ($f['operator'] ?? 'equals'), 'value' => sanitize_text_field((string) ($f['value'] ?? ''))];
      }, (array) $a['fields']));
      $s[$prefix . '_field_condition'] = ($a['fields_match'] ?? 'all') === 'any' ? 'or' : 'and';
    }
    if ($prefix === 'entry') {
      if (array_key_exists('event', $a)) {
        $s['entry_event'] = (string) $a['event'];
      }
      if (array_key_exists('list_id', $a)) {
        $s['entry_list_id'] = (string) $a['list_id'];
      }
      if (isset($a['verified'])) {
        $s['is_verified'] = $a['verified'] ? '1' : '0';
      }
    }
    return $s;
  }

  public static function rulesProps(bool $entry): array
  {
    $S = 'CesAiSchemaPpsgen';
    $p = [
      'tags' => $S::strs($entry ? 'Contacts with these tags enter (names or ids; new names are created).' : 'Contacts who get any of these tags leave.'),
      'tags_match' => $S::enum(['any', 'all'], 'any (default) or all of the tags.'),
      'not_tags' => $S::strs($entry ? 'Contacts with any of these tags do not enter.' : 'Contacts who lose these tags leave.'),
      'fields' => $S::arr($S::obj([
        'slug' => $S::str('Field slug.'),
        'operator' => $S::enum(['equals', 'not_equals', 'contains', 'not_contains', 'starts_with', 'ends_with', 'empty', 'not_empty', 'greater', 'greater_equal', 'less', 'less_equal'], 'How to compare.'),
        'value' => $S::str('Value.'),
      ]), 'Field conditions.'),
      'fields_match' => $S::enum(['all', 'any'], 'all (default) or any of the field conditions.'),
    ];
    if ($entry) {
      $p['event'] = $S::enum(['', 'woo_order_placed', 'woo_order_completed'], 'Start on a WooCommerce order placed / completed (other shop events: automations-shop-trigger, PRO). Without an event contacts enter when they get the tags, join the list or send a form that gives them.');
      $p['list_id'] = $S::str('Only contacts on this list (id; empty string: any contact).');
      $p['verified'] = $S::bool('Only verified contacts.');
    }
    return $p;
  }

  public static function proIn(array $settings, array $keys): string
  {
    foreach ($keys as $k) {
      if (!empty($settings[$k]) && $settings[$k] !== '0' && $settings[$k] !== []) {
        return $k;
      }
    }
    return '';
  }

  public static function stepView(array $s): array
  {
    $set = $s['settings'];
    return [
      'id' => (int) $s['id'],
      'order' => (int) $s['step_order'],
      'name' => (string) $s['name'],
      'on' => !empty($s['active']),
      'action' => (string) ($set['step_action'] ?? 'email'),
      'subject' => (string) ($set['email_subject'] ?? ''),
      'delay' => ['value' => $set['delay_time'] ?? null, 'unit' => (string) ($set['delay_unit'] ?? 'days')],
      'conditions' => ['tags' => CesAiCesPpsgen::tagNames((array) ($set['tag_yes'] ?? [])), 'not_tags' => CesAiCesPpsgen::tagNames((array) ($set['tag_not'] ?? [])), 'on_false' => (string) ($set['on_false_condition'] ?? '')],
      'content' => self::content((int) $s['id']),
    ];
  }

  // Step settings from the AI shape (subject, delay, conditions, tag actions, webhook)
  public static function stepSettings(array $a): array
  {
    $s = [];
    if (isset($a['name'])) {
      $s['name'] = sanitize_text_field((string) $a['name']);
    }
    if (isset($a['subject'])) {
      $s['email_subject'] = sanitize_textarea_field((string) $a['subject']);
    }
    if (isset($a['delay_value'])) {
      $s['delay_time'] = max(0, (int) $a['delay_value']);
    }
    if (isset($a['delay_unit'])) {
      $s['delay_unit'] = (string) $a['delay_unit'];
    }
    $dateKeys = ['day_of_month' => 'delay_day_of_month', 'date' => 'delay_specific_date', 'date_field' => 'delay_field', 'date_field_amount' => 'delay_field_amount', 'date_field_unit' => 'delay_field_unit', 'date_field_when' => 'delay_field_dir', 'date_field_time_field' => 'delay_field_time', 'send_time' => 'delay_field_send_time', 'if_past' => 'delay_field_past'];
    foreach ($dateKeys as $in => $key) {
      if (isset($a[$in])) {
        $s[$key] = is_int($a[$in]) ? $a[$in] : sanitize_text_field((string) $a[$in]);
      }
    }
    if (isset($a['yearly'])) {
      $s['delay_field_yearly'] = $a['yearly'] ? '1' : '0';
    }
    if (isset($a['tags'])) {
      $s['tag_yes'] = array_map('strval', CesAiCesPpsgen::tagIds((array) $a['tags'], true));
      $s['tag_yes_condition'] = 'or';
    }
    if (isset($a['not_tags'])) {
      $s['tag_not'] = array_map('strval', CesAiCesPpsgen::tagIds((array) $a['not_tags'], true));
      $s['tag_not_condition'] = 'or';
    }
    if (isset($a['on_false'])) {
      $s['on_false_condition'] = (string) $a['on_false'];
    }
    foreach (['add_tags_on_open' => 'add_tag_view', 'add_tags_on_click' => 'add_tag_click', 'remove_tags_on_open' => 'delete_tag_view', 'remove_tags_on_click' => 'delete_tag_click', 'add_tags_on_unsubscribe' => 'add_tag_unsubscribe'] as $in => $key) {
      if (isset($a[$in])) {
        $s[$key] = array_map('strval', CesAiCesPpsgen::tagIds((array) $a[$in], strpos($key, 'add_') === 0));
      }
    }
    if (isset($a['on'])) {
      $s['active'] = $a['on'] ? 1 : 0;
    }
    if (!empty($a['webhook_url'])) {
      $s['step_action'] = 'webhook';
      $s['webhook_url'] = esc_url_raw((string) $a['webhook_url']);
    }
    return $s;
  }

  public static function stepProps(): array
  {
    $S = 'CesAiSchemaPpsgen';
    return [
      'name' => $S::str('Step name.'),
      'subject' => $S::str('Email subject. Several lines = A/B test of subjects. {{contact.first_name|there}} works.'),
      'content' => self::contentProps(),
      'delay_value' => $S::int('Wait this long before sending (0 = right away).', ['minimum' => 0]),
      'delay_unit' => $S::enum(['minutes', 'hours', 'days', 'specific_day_of_month', 'specific_date', 'date_field'], 'Wait in minutes / hours / days, or until a day of the month, a date, or a contact\'s date field (birthday, appointment, renewal) — default days.'),
      'day_of_month' => $S::int('specific_day_of_month: the day (1–31).', ['minimum' => 1, 'maximum' => 31]),
      'date' => $S::str('specific_date: YYYY-MM-DD.'),
      'date_field' => $S::str('date_field: the contact field slug with the date.'),
      'date_field_amount' => $S::int('date_field: how long before / after it.', ['minimum' => 0]),
      'date_field_unit' => $S::enum(['minutes', 'hours', 'days'], 'date_field: unit of that.'),
      'date_field_when' => $S::enum(['before', 'after'], 'date_field: before or after the date.'),
      'date_field_time_field' => $S::str('date_field: a time field slug to use with the date (optional).'),
      'send_time' => $S::str('date_field: send at HH:MM (default 09:00).'),
      'if_past' => $S::enum(['skip', 'now'], 'date_field: when the moment has passed: skip or send now.'),
      'yearly' => $S::bool('date_field: every year (birthdays, anniversaries).'),
      'tags' => $S::strs('Send only to contacts with any of these tags.'),
      'not_tags' => $S::strs('Do not send to contacts with any of these tags (PRO).'),
      'on_false' => $S::enum(['try_after_hours', 'try_after_day', 'skip', 'exit'], 'When the tags do not match: try later, skip this email, or leave the automation.'),
      'add_tags_on_open' => $S::strs('Tag contacts who open it (PRO).'),
      'add_tags_on_click' => $S::strs('Tag contacts who click a link (PRO).'),
      'remove_tags_on_open' => $S::strs('Remove these tags on open (PRO).'),
      'remove_tags_on_click' => $S::strs('Remove these tags on click (PRO).'),
      'add_tags_on_unsubscribe' => $S::strs('Tag contacts who unsubscribe from this email (PRO).'),
      'webhook_url' => $S::str('Instead of an email: call this URL with the contact (PRO).'),
      'on' => $S::bool('Step switched on (default true).'),
    ];
  }

  public static function checkStepPro(array $s)
  {
    if (CesAiCesPpsgen::pro()) {
      return true;
    }
    $hit = self::proIn($s, self::PRO_STEP);
    if ($hit === '' && ($s['step_action'] ?? '') === 'webhook') {
      $hit = 'webhook';
    }
    return $hit === '' ? true : new WP_Error('pro_required', sprintf(__('%s in an email step needs CES PRO.', 'popup-by-supsystic'), $hit), ['upgrade_url' => CesAiCesPpsgen::proUrl()]);
  }

  public static function checkChainPro(array $s)
  {
    if (!empty($s['entry_event']) && strpos((string) $s['entry_event'], 'woox_') === 0) {
      return new WP_Error('invalid_input', __('Shop events other than order placed / completed are set with automations-shop-trigger.', 'popup-by-supsystic'));
    }
    if (CesAiCesPpsgen::pro()) {
      return true;
    }
    $hit = self::proIn($s, self::PRO_CHAIN);
    return $hit === '' ? true : new WP_Error('pro_required', sprintf(__('%s needs CES PRO.', 'popup-by-supsystic'), $hit), ['upgrade_url' => CesAiCesPpsgen::proUrl()]);
  }

  public static function audienceView(array $set): array
  {
    $out = ['list_id' => (string) ($set['entry_list_id'] ?? ''), 'tags' => CesAiCesPpsgen::tagNames((array) ($set['entry_tag_yes'] ?? [])), 'tags_match' => ($set['entry_tag_yes_condition'] ?? 'or') === 'and' ? 'all' : 'any', 'not_tags' => CesAiCesPpsgen::tagNames((array) ($set['entry_tag_not'] ?? []))];
    if ($out['list_id'] !== '') {
      $out['list_name'] = CesAiContactsPpsgen::listName($out['list_id']);
    }
    return $out;
  }

  public static function addMatching(int $chainId): string
  {
    $m = self::m();
    $busy = (int) $m->getOption('ppsgen_eca_apply_chain_id', 'cron', 0, 'eca');
    $status = (string) $m->getOption('ppsgen_eca_apply_chain_status', 'cron', 0, 'eca');
    if ($status === 'processing' && $busy && $busy !== $chainId) {
      return 'busy';
    }
    $m->updateOption('ppsgen_eca_apply_chain_id', 'cron', $chainId, 0, 'eca', 'json');
    $m->updateOption('ppsgen_eca_apply_chain_status', 'cron', 'processing', 0, 'eca', 'json');
    return 'queued';
  }
}

$S = 'CesAiSchemaPpsgen';
$C = 'CesAiCesPpsgen';
$K = 'CesAiCampaignsPpsgen';

/* ---------------------------------------------------------------- newsletters */

CesAiPpsgen::add('newsletters-list', [
  'module' => 'campaigns',
  'label' => 'List newsletters',
  'description' => 'Newsletters (one email to many contacts) with status (draft, scheduled, preparing, sending, sent), recipients, opens and clicks.',
  'input' => array_merge(['query' => $S::str('Part of the name.'), 'status' => $S::enum(['draft', 'scheduled', 'preparing', 'sending', 'sent'], 'Only this status.')], $S::page()),
  'run' => function ($a) use ($K) {
    $f = [];
    if (!empty($a['query'])) {
      $f['name'] = '%' . $GLOBALS['wpdb']->esc_like((string) $a['query']) . '%';
    }
    $page = max(1, (int) ($a['page'] ?? 1));
    $per = (int) ($a['per_page'] ?? 20) ?: 20;
    // the status is no column: with it every newsletter of the name filter is read and the page is cut after the
    // status (it was cut before: a page could come back short or empty while total counted every newsletter)
    if (!empty($a['status'])) {
      $all = $K::m()->getChains(['type' => 'newsletter', 'filters' => $f, 'page' => 1, 'per_page' => 100000, 'order_by' => 'id', 'order_dir' => 'DESC']);
      $match = [];
      foreach ((array) $all['rows'] as $r) {
        $st = $K::m()->getNewsletterState((int) $r['id']);
        if ($st['status'] === $a['status']) {
          $match[] = [$r, $st];
        }
      }
      $res = ['total' => count($match), 'rows' => array_slice($match, ($page - 1) * $per, $per)];
    } else {
      $res = $K::m()->getChains(['type' => 'newsletter', 'filters' => $f, 'page' => $page, 'per_page' => $per, 'order_by' => 'id', 'order_dir' => 'DESC']);
      $res['rows'] = array_map(function ($r) use ($K) {
        return [$r, $K::m()->getNewsletterState((int) $r['id'])];
      }, (array) $res['rows']);
    }
    $out = [];
    foreach ($res['rows'] as list($r, $st)) {
      $out[] = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'status' => $st['status'], 'send_at' => $st['send_at'] ? wp_date('Y-m-d H:i', $st['send_at']) : null, 'sent_at' => $st['sent_at'] ? wp_date('Y-m-d H:i', $st['sent_at']) : null, 'recipients' => $st['recipients'], 'opened_rate' => $st['opened_rate'], 'clicked_rate' => $st['clicked_rate'], 'edit_url' => CesAiCesPpsgen::url('newsletter', (int) $r['id'])];
    }
    return ['total' => (int) $res['total'], 'newsletters' => $out];
  },
]);

CesAiPpsgen::add('newsletters-get', [
  'module' => 'campaigns',
  'label' => 'Get a newsletter',
  'description' => 'One newsletter: subject(s), preview text, reply-to, audience (list or tags, left-out tags), the email content blocks, the email template, status, schedule, results and how many contacts it would go to now.',
  'input' => ['id' => $S::int('Newsletter id.')],
  'required' => ['id'],
  'run' => function ($a) use ($K) {
    $id = (int) $a['id'];
    $c = $K::chain($id);
    if (!$c || !$K::isNewsletter($id)) {
      return new WP_Error('not_found', __('No such newsletter.', 'popup-by-supsystic'));
    }
    $m = $K::m();
    $steps = $K::steps($id);
    $step = $steps[0] ?? null;
    return [
      'id' => $id,
      'name' => (string) $c['name'],
      'state' => $m->getNewsletterState($id),
      // a newsletter keeps its list apart from the settings an automation has it in
      'audience' => $K::audienceView(['entry_list_id' => $m->getNewsletterListId($id)] + (array) $c['settings']),
      'would_send_to' => (int) $m->countNewsletterAudience($id),
      'subject' => $step ? (string) ($step['settings']['email_subject'] ?? '') : '',
      'preview_text' => (string) $m->getOption('preview_text', 'newsletter', $id, 'eca'),
      'reply_to' => (string) $m->getOption('reply_to', 'newsletter', $id, 'eca'),
      'template_id' => (int) $c['template_id'],
      'step_id' => $step ? (int) $step['id'] : 0,
      'content' => $step ? $K::content((int) $step['id']) : [],
      'edit_url' => CesAiCesPpsgen::url('newsletter', $id),
    ];
  },
]);

final class CesAiNewsletterPpsgen
{
  public static function apply(int $id, array $a)
  {
    $K = 'CesAiCampaignsPpsgen';
    $m = $K::m();
    $chain = [];
    if (isset($a['name'])) {
      $chain['name'] = sanitize_text_field((string) $a['name']);
    }
    if (isset($a['template_id'])) {
      $chain['template_id'] = (string) (int) $a['template_id'];
    }
    if (isset($a['audience'])) {
      $aud = (array) $a['audience'];
      $mode = (string) ($aud['mode'] ?? (!empty($aud['list_id']) ? 'list' : (!empty($aud['tags']) ? 'tags' : 'all')));
      $chain['entry_tag_yes'] = $mode === 'tags' ? array_map('strval', CesAiCesPpsgen::tagIds((array) ($aud['tags'] ?? []))) : [];
      $chain['entry_tag_yes_condition'] = ($aud['tags_match'] ?? 'any') === 'all' ? 'and' : 'or';
      $chain['entry_tag_not'] = array_map('strval', CesAiCesPpsgen::tagIds((array) ($aud['exclude_tags'] ?? [])));
      $chain['entry_tag_not_condition'] = 'or';
      $m->setNewsletterList($id, $mode === 'list' ? (string) ($aud['list_id'] ?? '') : '');
    }
    if ($chain && !$K::saveChain($id, $chain)) {
      return new WP_Error('not_saved', __('The newsletter was not saved.', 'popup-by-supsystic'));
    }
    if (isset($a['preview_text']) || isset($a['reply_to']) || isset($a['utm'])) {
      $pt = isset($a['preview_text']) ? (string) $a['preview_text'] : (string) $m->getOption('preview_text', 'newsletter', $id, 'eca');
      $rt = isset($a['reply_to']) ? (string) $a['reply_to'] : (string) $m->getOption('reply_to', 'newsletter', $id, 'eca');
      $utm = isset($a['utm']) ? (bool) $a['utm'] : (bool) $m->getOption('utm', 'newsletter', $id, 'eca');
      $r = (array) $m->setNewsletterExtras($id, $pt, $rt, $utm);
      if (isset($r['ok']) && !$r['ok']) {
        return new WP_Error('not_saved', (string) ($r['message'] ?? ''));
      }
    }
    $steps = $K::steps($id);
    $step = $steps[0] ?? null;
    if ($step && (isset($a['subject']) || isset($a['content']))) {
      if (isset($a['subject'])) {
        $K::saveStep((int) $step['id'], $step['settings'], ['email_subject' => sanitize_textarea_field((string) $a['subject']), 'name' => $step['settings']['name'] ?? $step['name']]);
      }
      if (isset($a['content'])) {
        if (!$K::setContent((int) $step['id'], (array) $a['content'])) {
          return new WP_Error('invalid_input', __('The content is empty: give html or blocks.', 'popup-by-supsystic'));
        }
      }
    }
    return true;
  }

  public static function props(): array
  {
    $S = 'CesAiSchemaPpsgen';
    return [
      'name' => $S::str('Newsletter name (for you; contacts see the subject).'),
      'subject' => $S::str('Email subject. Several lines = A/B test of subjects. {{contact.first_name|there}} works.'),
      'preview_text' => $S::str('Preview text shown next to the subject in the inbox.'),
      'reply_to' => $S::str('Reply-to address (empty: the sender).'),
      'utm' => $S::bool('Add UTM tags to links to the site.'),
      'content' => CesAiCampaignsPpsgen::contentProps(),
      'template_id' => $S::int('Email template (header and footer around the content, see email-templates-list).'),
      'audience' => $S::obj([
        'mode' => $S::enum(['list', 'tags', 'all'], 'Send to a list, to contacts with tags, or to all contacts.'),
        'list_id' => $S::str('For list: the list id.'),
        'tags' => $S::strs('For tags: tag names or ids.'),
        'tags_match' => $S::enum(['any', 'all'], 'any (default) or all of the tags.'),
        'exclude_tags' => $S::strs('Leave out contacts with any of these tags.'),
      ], 'Who gets it. Unsubscribed, bounced and contacts without email are always left out.'),
    ];
  }
}

CesAiPpsgen::add('newsletters-create', [
  'module' => 'campaigns',
  'label' => 'Create a newsletter',
  'description' => 'Makes a newsletter draft: name, subject, preview text, reply-to, content (HTML or blocks), email template and audience. Nothing is sent: use newsletters-send-test and newsletters-send.',
  'input' => CesAiNewsletterPpsgen::props(),
  'required' => ['name'],
  'kind' => 'write',
  'run' => function ($a) use ($K) {
    $id = (int) $K::m()->createNewsletter(sanitize_text_field((string) $a['name']));
    if (!$id) {
      return new WP_Error('not_saved', __('The newsletter was not created.', 'popup-by-supsystic'));
    }
    $r = CesAiNewsletterPpsgen::apply($id, $a);
    if (is_wp_error($r)) {
      return $r;
    }
    return ['ok' => true, 'id' => $id, 'summary' => sprintf(__('Newsletter draft “%s” created (not sent).', 'popup-by-supsystic'), $a['name']), 'would_send_to' => (int) $K::m()->countNewsletterAudience($id), 'edit_url' => CesAiCesPpsgen::url('newsletter', $id), '_object' => ['type' => 'newsletter', 'id' => $id], '_undo' => ['tool' => 'newsletters-delete', 'id' => $id]];
  },
]);

CesAiPpsgen::add('newsletters-update', [
  'module' => 'campaigns',
  'label' => 'Update a newsletter',
  'description' => 'Changes a newsletter that is not sent yet (only the parts given).',
  'input' => array_merge(['id' => $S::int('Newsletter id.')], CesAiNewsletterPpsgen::props()),
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($K) {
    $id = (int) $a['id'];
    if (!$K::chain($id) || !$K::isNewsletter($id)) {
      return new WP_Error('not_found', __('No such newsletter.', 'popup-by-supsystic'));
    }
    $st = $K::m()->getNewsletterState($id);
    if (in_array($st['status'], ['preparing', 'sending', 'sent'], true)) {
      return new WP_Error('already_sent', __('This newsletter is sent or being sent: duplicate it to change it.', 'popup-by-supsystic'));
    }
    // the person said yes to this audience and this email: a change after the yes needs a new yes
    if ($st['status'] === 'scheduled') {
      return new WP_Error('scheduled', __('This newsletter is scheduled: cancel the schedule first (newsletters-cancel-schedule), change it, then schedule it again — the person confirms the new plan.', 'popup-by-supsystic'));
    }
    $r = CesAiNewsletterPpsgen::apply($id, $a);
    if (is_wp_error($r)) {
      return $r;
    }
    return ['ok' => true, 'id' => $id, 'summary' => sprintf(__('Newsletter #%d updated.', 'popup-by-supsystic'), $id), 'would_send_to' => (int) $K::m()->countNewsletterAudience($id), 'edit_url' => CesAiCesPpsgen::url('newsletter', $id), '_object' => ['type' => 'newsletter', 'id' => $id]];
  },
]);

CesAiPpsgen::add('newsletters-send-test', [
  'module' => 'campaigns',
  'label' => 'Send a test newsletter',
  'description' => 'Sends one test copy (subject starts with [Test], no tracking) to an address; by default to the current user.',
  'input' => ['id' => $S::int('Newsletter id.'), 'to' => $S::str('Email address (default: you).')],
  'required' => ['id'],
  'kind' => 'send',
  'confirm' => function ($a) {
    $me = (string) wp_get_current_user()->user_email;
    $to = !empty($a['to']) ? (string) $a['to'] : $me;
    return strtolower($to) === strtolower($me) ? null : ['category' => 'send', 'count' => 1, 'summary' => sprintf(__('Send a test copy of newsletter #%1$d to %2$s.', 'popup-by-supsystic'), (int) $a['id'], $to)];
  },
  'run' => function ($a) use ($K) {
    $to = !empty($a['to']) ? (string) $a['to'] : (string) wp_get_current_user()->user_email;
    if (!is_email($to)) {
      return new WP_Error('bad_email', __('That is not an email address.', 'popup-by-supsystic'));
    }
    $r = (array) $K::m()->sendNewsletterTest((int) $a['id'], $to);
    if (empty($r['ok'])) {
      return new WP_Error('not_sent', wp_strip_all_tags((string) ($r['message'] ?? __('The test was not sent.', 'popup-by-supsystic'))));
    }
    return ['ok' => true, 'summary' => sprintf(__('Test sent to %s.', 'popup-by-supsystic'), CesAiGuardPpsgen::email($to))];
  },
]);

CesAiPpsgen::add('newsletters-send', [
  'module' => 'campaigns',
  'label' => 'Send or schedule a newsletter',
  'description' => 'Sends a newsletter now or at a time (site time zone). Always shows the number of recipients first and waits for a yes.',
  'input' => ['id' => $S::int('Newsletter id.'), 'at' => $S::str('When: "now" (default) or a date and time like 2027-01-05 10:00 (site time).')],
  'required' => ['id'],
  'kind' => 'send',
  'confirm' => function ($a) use ($K) {
    $id = (int) $a['id'];
    if (!$K::chain($id) || !$K::isNewsletter($id)) {
      return new WP_Error('not_found', __('No such newsletter.', 'popup-by-supsystic'));
    }
    $n = (int) $K::m()->countNewsletterAudience($id);
    $c = $K::chain($id);
    $at = (string) ($a['at'] ?? 'now');
    $when = $at === 'now' || $at === '' ? __('now', 'popup-by-supsystic') : sprintf(__('on %s (site time)', 'popup-by-supsystic'), $at);
    return ['category' => 'send', 'count' => $n, 'summary' => sprintf(_n('Send the newsletter “%1$s” to %2$d contact %3$s.', 'Send the newsletter “%1$s” to %2$d contacts %3$s.', $n, 'popup-by-supsystic'), $c['name'], $n, $when)];
  },
  'run' => function ($a) use ($K) {
    $id = (int) $a['id'];
    $at = (string) ($a['at'] ?? 'now');
    if ($at === '' || $at === 'now') {
      $r = (array) $K::m()->sendNewsletterNow($id);
    } else {
      $ts = $K::deadlineTs($at);
      if (!$ts) {
        return new WP_Error('invalid_input', __('The time is not understood or is in the past (use YYYY-MM-DD HH:MM).', 'popup-by-supsystic'));
      }
      $r = (array) $K::m()->scheduleNewsletter($id, $ts);
    }
    if (empty($r['ok'])) {
      return new WP_Error('not_sent', wp_strip_all_tags((string) ($r['message'] ?? __('The newsletter was not sent.', 'popup-by-supsystic'))));
    }
    return ['ok' => true, 'id' => $id, 'state' => $K::m()->getNewsletterState($id), 'summary' => wp_strip_all_tags((string) ($r['message'] ?? __('Newsletter on its way.', 'popup-by-supsystic'))), 'edit_url' => CesAiCesPpsgen::url('newsletter', $id), '_object' => ['type' => 'newsletter', 'id' => $id]];
  },
]);

CesAiPpsgen::add('newsletters-cancel-schedule', [
  'module' => 'campaigns',
  'label' => 'Cancel a scheduled newsletter',
  'description' => 'A scheduled newsletter goes back to draft.',
  'input' => ['id' => $S::int('Newsletter id.')],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($K) {
    $r = (array) $K::m()->cancelNewsletterSchedule((int) $a['id']);
    return ['ok' => !empty($r['ok']), 'summary' => wp_strip_all_tags((string) ($r['message'] ?? ''))];
  },
]);

/* ---------------------------------------------------------------- automations */

CesAiPpsgen::add('automations-list', [
  'module' => 'campaigns',
  'label' => 'List automations',
  'description' => 'Automations (series of emails sent by rules) with running state, number of steps, contacts in them and results. Free runs one automation at a time.',
  'input' => array_merge(['query' => $S::str('Part of the name.'), 'running' => $S::bool('Only running (true) or only stopped (false).')], $S::page()),
  'run' => function ($a) use ($K) {
    $f = [];
    if (!empty($a['query'])) {
      $f['name'] = '%' . $GLOBALS['wpdb']->esc_like((string) $a['query']) . '%';
    }
    if (isset($a['running'])) {
      $f['active'] = $a['running'] ? '1' : 'x';
    }
    $res = $K::m()->getChains(['type' => 'automation', 'filters' => $f, 'page' => (int) ($a['page'] ?? 1), 'per_page' => (int) ($a['per_page'] ?? 20), 'order_by' => 'id', 'order_dir' => 'DESC']);
    $out = [];
    $all = $K::m()->getChainsStats(array_column((array) $res['rows'], 'id'));
    foreach ((array) $res['rows'] as $r) {
      $stats = $all[(int) $r['id']];
      $out[] = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'running' => !empty($r['active']), 'steps' => count((array) $K::m()->getChainStep((int) $r['id'])), 'stats' => $stats, 'edit_url' => CesAiCesPpsgen::url('automation', (int) $r['id'])];
    }
    $limit = method_exists($K::m(), 'getAutomationLimitSummary') ? (array) $K::m()->getAutomationLimitSummary() : [];
    return ['total' => (int) $res['total'], 'automations' => $out, 'free_limit' => $limit];
  },
]);

CesAiPpsgen::add('automations-get', [
  'module' => 'campaigns',
  'label' => 'Get an automation',
  'description' => 'One automation: who enters (tags, list, verified, field conditions, shop event), who leaves, sending days and hours, its steps (subject, wait, conditions, content), results and how many contacts match the entry rules now.',
  'input' => ['id' => $S::int('Automation id.')],
  'required' => ['id'],
  'run' => function ($a) use ($K) {
    $id = (int) $a['id'];
    $c = $K::chain($id);
    if (!$c || $K::isNewsletter($id)) {
      return new WP_Error('not_found', __('No such automation.', 'popup-by-supsystic'));
    }
    $s = $c['settings'];
    return [
      'id' => $id,
      'name' => (string) $c['name'],
      'running' => !empty($c['active']),
      'entry' => array_merge($K::audienceView($s), ['verified' => !empty($s['is_verified']), 'fields' => (array) ($s['entry_field'] ?? []), 'event' => (string) ($s['entry_event'] ?? '')]),
      'exit' => ['tags' => CesAiCesPpsgen::tagNames((array) ($s['exit_tag_yes'] ?? [])), 'not_tags' => CesAiCesPpsgen::tagNames((array) ($s['exit_tag_not'] ?? [])), 'fields' => (array) ($s['exit_field'] ?? [])],
      'time' => ['days' => (array) ($s['time_days'] ?? []), 'hours_start' => $s['time_hours_start'] ?? null, 'hours_end' => $s['time_hours_end'] ?? null],
      'template_id' => (int) $c['template_id'],
      'steps' => array_map([$K, 'stepView'], $K::steps($id)),
      'matching_now' => (array) $K::m()->countEntryAudience($id),
      'stats' => (array) $K::m()->getChainStats($id),
      'free_conflict' => (array) $K::m()->getAutomationConflict($id),
      'edit_url' => CesAiCesPpsgen::url('automation', $id),
    ];
  },
]);

CesAiPpsgen::add('automations-create', [
  'module' => 'campaigns',
  'label' => 'Create an automation',
  'description' => 'Makes an automation (switched off) with entry and exit rules, sending days and hours, and its email steps (subject, content, wait before each). Switch it on with automations-switch.',
  'input' => [
    'name' => $S::str('Automation name.'),
    'entry' => $S::obj($K::rulesProps(true), 'Who enters.'),
    'exit' => $S::obj($K::rulesProps(false), 'Who leaves early (PRO).'),
    'days' => $S::arr(['type' => 'string', 'enum' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']], 'Send only on these days.'),
    'hours_start' => $S::int('Send from this hour (0–23).', ['minimum' => 0, 'maximum' => 23]),
    'hours_end' => $S::int('Send until this hour (1–24).', ['minimum' => 1, 'maximum' => 24]),
    'template_id' => $S::int('Email template for all its emails.'),
    'unsubscribe_tags' => $S::strs('Tag contacts who unsubscribe (PRO).'),
    'steps' => $S::arr($S::obj($K::stepProps()), 'The emails, in order.'),
  ],
  'required' => ['name'],
  'kind' => 'write',
  'confirm' => function ($a) {
    $urls = [];
    foreach ((array) ($a['steps'] ?? []) as $st) {
      $u = esc_url_raw((string) ($st['webhook_url'] ?? ''));
      if ($u !== '') {
        $urls[] = $u;
      }
    }
    return $urls ? CesAiCesPpsgen::destinationPlan([], implode(', ', array_unique($urls)), __('Each contact that reaches its webhook steps (all fields and tags)', 'popup-by-supsystic')) : null;
  },
  'run' => function ($a) use ($K) {
    $settings = array_merge($K::rules((array) ($a['entry'] ?? []), 'entry'), $K::rules((array) ($a['exit'] ?? []), 'exit'));
    if (isset($a['days'])) {
      $settings['time_days'] = array_values((array) $a['days']);
    }
    foreach (['hours_start' => 'time_hours_start', 'hours_end' => 'time_hours_end'] as $in => $k) {
      if (isset($a[$in])) {
        $settings[$k] = (string) (int) $a[$in];
      }
    }
    if (isset($a['unsubscribe_tags'])) {
      $settings['add_tag_unsubscribe'] = array_map('strval', CesAiCesPpsgen::tagIds((array) $a['unsubscribe_tags'], true));
    }
    $pro = $K::checkChainPro($settings);
    if (is_wp_error($pro)) {
      return $pro;
    }
    $stepSets = [];
    foreach ((array) ($a['steps'] ?? []) as $st) {
      $ss = $K::stepSettings((array) $st);
      $p = $K::checkStepPro($ss);
      if (is_wp_error($p)) {
        return $p;
      }
      $stepSets[] = [$ss, (array) ($st['content'] ?? [])];
    }
    $id = (int) $K::m()->createChain(sanitize_text_field((string) $a['name']));
    if (!$id) {
      return new WP_Error('not_saved', __('The automation was not created.', 'popup-by-supsystic'));
    }
    $settings['active'] = '0';
    $settings['name'] = sanitize_text_field((string) $a['name']);
    if (isset($a['template_id'])) {
      $settings['template_id'] = (string) (int) $a['template_id'];
    }
    $K::saveChain($id, $settings);
    $order = 0;
    foreach ($stepSets as $pair) {
      list($ss, $content) = $pair;
      $sid = (int) $K::m()->addNewChainStep($id, (string) ($ss['name'] ?? sprintf(__('Email %d', 'popup-by-supsystic'), $order + 1)));
      if (!$sid) {
        continue;
      }
      $K::saveStep($sid, [], array_merge(['delay_unit' => 'days', 'delay_time' => $order ? 1 : 0, 'name' => sprintf(__('Email %d', 'popup-by-supsystic'), $order + 1)], $ss));
      if ($content) {
        $K::setContent($sid, $content);
      }
      $K::m()->updateChainStepsOrder([['id' => $sid, 'order' => ++$order]]);
    }
    return ['ok' => true, 'id' => $id, 'running' => false, 'steps' => $order, 'summary' => sprintf(_n('Automation “%1$s” created with %2$d email (switched off).', 'Automation “%1$s” created with %2$d emails (switched off).', $order, 'popup-by-supsystic'), $a['name'], $order), 'edit_url' => CesAiCesPpsgen::url('automation', $id), '_object' => ['type' => 'automation', 'id' => $id], '_undo' => ['tool' => 'automations-delete', 'id' => $id]];
  },
]);

CesAiPpsgen::add('automations-update', [
  'module' => 'campaigns',
  'label' => 'Update an automation',
  'description' => 'Changes an automation\'s name, entry and exit rules, sending days and hours, email template or unsubscribe tags (only the parts given). Steps change with the automations-step tools.',
  'input' => [
    'id' => $S::int('Automation id.'),
    'name' => $S::str('New name.'),
    'entry' => $S::obj($K::rulesProps(true), 'Who enters (the parts given replace the old ones).'),
    'exit' => $S::obj($K::rulesProps(false), 'Who leaves early (PRO).'),
    'days' => $S::arr(['type' => 'string', 'enum' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']], 'Send only on these days.'),
    'hours_start' => $S::int('Send from this hour.', ['minimum' => 0, 'maximum' => 23]),
    'hours_end' => $S::int('Send until this hour.', ['minimum' => 1, 'maximum' => 24]),
    'template_id' => $S::int('Email template.'),
    'unsubscribe_tags' => $S::strs('Tag contacts who unsubscribe (PRO).'),
  ],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($K) {
    $id = (int) $a['id'];
    $c = $K::chain($id);
    if (!$c || $K::isNewsletter($id)) {
      return new WP_Error('not_found', __('No such automation.', 'popup-by-supsystic'));
    }
    $ch = array_merge($K::rules((array) ($a['entry'] ?? []), 'entry'), $K::rules((array) ($a['exit'] ?? []), 'exit'));
    if (isset($a['name'])) {
      $ch['name'] = sanitize_text_field((string) $a['name']);
    }
    if (isset($a['days'])) {
      $ch['time_days'] = array_values((array) $a['days']);
    }
    foreach (['hours_start' => 'time_hours_start', 'hours_end' => 'time_hours_end', 'template_id' => 'template_id'] as $in => $k) {
      if (isset($a[$in])) {
        $ch[$k] = (string) (int) $a[$in];
      }
    }
    if (isset($a['unsubscribe_tags'])) {
      $ch['add_tag_unsubscribe'] = array_map('strval', CesAiCesPpsgen::tagIds((array) $a['unsubscribe_tags'], true));
    }
    $pro = $K::checkChainPro($ch);
    if (is_wp_error($pro)) {
      return $pro;
    }
    $before = array_intersect_key($c['settings'], $ch);
    $K::saveChain($id, $ch);
    return ['ok' => true, 'id' => $id, 'summary' => sprintf(__('Automation “%s” updated.', 'popup-by-supsystic'), $ch['name'] ?? $c['name']), 'matching_now' => (array) $K::m()->countEntryAudience($id), 'edit_url' => CesAiCesPpsgen::url('automation', $id), '_object' => ['type' => 'automation', 'id' => $id], '_undo' => ['tool' => 'chain-settings', 'id' => $id, 'settings' => $before]];
  },
]);

CesAiPpsgen::add('automations-step-add', [
  'module' => 'campaigns',
  'label' => 'Add an email to an automation',
  'description' => 'Adds an email step (subject, content, wait, conditions, tag actions) at the end of an automation or at a position.',
  'input' => array_merge(['automation_id' => $S::int('Automation id.'), 'position' => $S::int('Place it at this position (1 = first; default last).', ['minimum' => 1])], $K::stepProps()),
  'required' => ['automation_id'],
  'kind' => 'write',
  // a webhook step sends every contact that reaches it (all fields and tags) to its URL: the person says yes to it
  'confirm' => function ($a) {
    $url = esc_url_raw((string) ($a['webhook_url'] ?? ''));
    return CesAiCesPpsgen::destinationPlan([], $url, __('Each contact that reaches this step (all fields and tags)', 'popup-by-supsystic'));
  },
  'run' => function ($a) use ($K) {
    $id = (int) $a['automation_id'];
    if (!$K::chain($id) || $K::isNewsletter($id)) {
      return new WP_Error('not_found', __('No such automation.', 'popup-by-supsystic'));
    }
    $ss = $K::stepSettings($a);
    $p = $K::checkStepPro($ss);
    if (is_wp_error($p)) {
      return $p;
    }
    $steps = $K::steps($id);
    $name = (string) ($ss['name'] ?? sprintf(__('Email %d', 'popup-by-supsystic'), count($steps) + 1));
    $sid = (int) $K::m()->addNewChainStep($id, $name);
    if (!$sid) {
      return new WP_Error('not_saved', __('The step was not added.', 'popup-by-supsystic'));
    }
    $K::saveStep($sid, [], array_merge(['delay_unit' => 'days', 'delay_time' => 1, 'name' => $name], $ss));
    if (!empty($a['content'])) {
      $K::setContent($sid, (array) $a['content']);
    }
    $ids = array_map(function ($s) {
      return (int) $s['id'];
    }, $steps);
    $pos = isset($a['position']) ? max(0, min(count($ids), (int) $a['position'] - 1)) : count($ids);
    array_splice($ids, $pos, 0, [$sid]);
    $K::m()->updateChainStepsOrder(array_map(function ($sid, $i) {
      return ['id' => $sid, 'order' => $i + 1];
    }, $ids, array_keys($ids)));
    return ['ok' => true, 'step_id' => $sid, 'summary' => sprintf(__('Email “%1$s” added to automation #%2$d.', 'popup-by-supsystic'), $name, $id), 'edit_url' => CesAiCesPpsgen::url('automation', $id), '_object' => ['type' => 'automation', 'id' => $id], '_undo' => ['tool' => 'automations-step-delete', 'step_id' => $sid]];
  },
]);

CesAiPpsgen::add('automations-step-update', [
  'module' => 'campaigns',
  'label' => 'Update an automation email',
  'description' => 'Changes one step of an automation (or the email of a newsletter): subject, content, wait, conditions, tag actions, on/off (only the parts given).',
  'input' => array_merge(['step_id' => $S::int('Step id (see automations-get).')], $K::stepProps()),
  'confirm' => function ($a) {
    global $wpdb;
    $url = esc_url_raw((string) ($a['webhook_url'] ?? ''));
    if ($url === '') {
      return null;
    }
    $cur = CesAiCesPpsgen::json((string) $wpdb->get_var($wpdb->prepare("SELECT settings FROM {$wpdb->prefix}ppsgen_eca_chain_step WHERE id = %d", (int) $a['step_id'])));
    return $url === (string) ($cur['webhook_url'] ?? '') ? null : CesAiCesPpsgen::destinationPlan([], $url, __('Each contact that reaches this step (all fields and tags)', 'popup-by-supsystic'));
  },
  'required' => ['step_id'],
  'kind' => 'write',
  'run' => function ($a) use ($K) {
    global $wpdb;
    $sid = (int) $a['step_id'];
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_eca_chain_step WHERE id = %d", $sid), ARRAY_A);
    if (!$row) {
      return new WP_Error('not_found', __('No such step.', 'popup-by-supsystic'));
    }
    $chainId = (int) $row['chain_id'];
    if ($K::isNewsletter($chainId) && in_array($K::m()->getNewsletterState($chainId)['status'], ['preparing', 'sending', 'sent'], true)) {
      return new WP_Error('already_sent', __('This newsletter is sent or being sent.', 'popup-by-supsystic'));
    }
    if ($K::isNewsletter($chainId) && $K::m()->getNewsletterState($chainId)['status'] === 'scheduled') {
      return new WP_Error('scheduled', __('This newsletter is scheduled: cancel the schedule first (newsletters-cancel-schedule), change it, then schedule it again — the person confirms the new plan.', 'popup-by-supsystic'));
    }
    $cur = CesAiCesPpsgen::json($row['settings']);
    $ss = $K::stepSettings($a);
    $p = $K::checkStepPro($ss);
    if (is_wp_error($p)) {
      return $p;
    }
    // the webhook secret goes only where a person put it: a new host gets none until a person sets it
    if (isset($ss['webhook_url']) && !CesAiCesPpsgen::sameHost((string) $ss['webhook_url'], (string) ($cur['webhook_url'] ?? ''))) {
      $ss['webhook_secret'] = '';
    }
    if (!isset($ss['active'])) {
      $ss['active'] = (int) $row['active'];
    }
    if ($ss) {
      $K::saveStep($sid, $cur, $ss);
    }
    if (!empty($a['content'])) {
      if (!$K::setContent($sid, (array) $a['content'])) {
        return new WP_Error('invalid_input', __('The content is empty: give html or blocks.', 'popup-by-supsystic'));
      }
    }
    return ['ok' => true, 'step_id' => $sid, 'summary' => sprintf(__('Step “%s” updated.', 'popup-by-supsystic'), $ss['name'] ?? $row['name']), 'edit_url' => CesAiCesPpsgen::url('automation', $chainId), '_object' => ['type' => 'automation', 'id' => $chainId], '_undo' => ['tool' => 'step-settings', 'step_id' => $sid, 'settings' => $cur]];
  },
]);

CesAiPpsgen::add('automations-step-delete', [
  'module' => 'campaigns',
  'label' => 'Delete an automation email',
  'description' => 'Deletes one step of an automation. Contacts waiting on it move on.',
  'input' => ['step_id' => $S::int('Step id.')],
  'required' => ['step_id'],
  'kind' => 'delete',
  'confirm' => function ($a) {
    global $wpdb;
    $name = (string) $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}ppsgen_eca_chain_step WHERE id = %d", (int) $a['step_id']));
    return ['category' => 'delete', 'count' => 1, 'summary' => sprintf(__('Delete the email step “%s”. This cannot be undone.', 'popup-by-supsystic'), $name)];
  },
  'run' => function ($a) use ($K) {
    global $wpdb;
    $sid = (int) $a['step_id'];
    $chainId = (int) $wpdb->get_var($wpdb->prepare("SELECT chain_id FROM {$wpdb->prefix}ppsgen_eca_chain_step WHERE id = %d", $sid));
    if (!$chainId || $K::isNewsletter($chainId)) {
      return new WP_Error('not_found', __('No such automation step.', 'popup-by-supsystic'));
    }
    $K::m()->deleteStep($sid);
    return ['ok' => true, 'summary' => sprintf(__('Step #%d deleted.', 'popup-by-supsystic'), $sid), '_object' => ['type' => 'automation', 'id' => $chainId]];
  },
]);

CesAiPpsgen::add('automations-steps-reorder', [
  'module' => 'campaigns',
  'label' => 'Reorder automation emails',
  'description' => 'Puts the steps of an automation in the given order.',
  'input' => ['automation_id' => $S::int('Automation id.'), 'step_ids' => $S::ids('All step ids in the new order.')],
  'required' => ['automation_id', 'step_ids'],
  'kind' => 'write',
  'run' => function ($a) use ($K) {
    $have = array_map(function ($s) {
      return (int) $s['id'];
    }, $K::steps((int) $a['automation_id']));
    $want = array_values(array_unique(array_map('intval', (array) $a['step_ids'])));
    sort($have);
    $check = $want;
    sort($check);
    if ($have !== $check) {
      return new WP_Error('invalid_input', __('Give every step id of this automation exactly once.', 'popup-by-supsystic'));
    }
    $K::m()->updateChainStepsOrder(array_map(function ($sid, $i) {
      return ['id' => $sid, 'order' => $i + 1];
    }, $want, array_keys($want)));
    return ['ok' => true, 'summary' => __('Steps reordered.', 'popup-by-supsystic'), '_object' => ['type' => 'automation', 'id' => (int) $a['automation_id']]];
  },
]);

CesAiPpsgen::add('automations-switch', [
  'module' => 'campaigns',
  'label' => 'Switch an automation on or off',
  'description' => 'Switches an automation on (new matching contacts enter it and get its emails; add_matching also adds the contacts who match now) or off (nobody new enters; emails already queued still go). Free runs one automation at a time.',
  'input' => ['id' => $S::int('Automation id.'), 'on' => $S::bool('On (true) or off (false).'), 'add_matching' => $S::bool('When switching on: also add the contacts who match the entry rules now.')],
  'required' => ['id', 'on'],
  'kind' => 'live',
  'confirm' => function ($a) use ($K) {
    if (empty($a['on'])) {
      return null;
    }
    $c = $K::chain((int) $a['id']);
    if (!$c) {
      return new WP_Error('not_found', __('No such automation.', 'popup-by-supsystic'));
    }
    $match = (array) $K::m()->countEntryAudience((int) $a['id']);
    $n = (int) ($match['match'] ?? 0);
    $s = !empty($a['add_matching'])
      ? sprintf(_n('Switch on the automation “%1$s” and add the %2$d contact who matches now: they start getting its emails.', 'Switch on the automation “%1$s” and add the %2$d contacts who match now: they start getting its emails.', $n, 'popup-by-supsystic'), $c['name'], $n)
      : sprintf(_n('Switch on the automation “%1$s”: new contacts who match start getting its emails (the %2$d who matches now is not added).', 'Switch on the automation “%1$s”: new contacts who match start getting its emails (the %2$d who match now are not added).', $n, 'popup-by-supsystic'), $c['name'], $n);
    return ['category' => !empty($a['add_matching']) ? 'send' : 'live', 'count' => $n, 'summary' => $s];
  },
  'run' => function ($a) use ($K) {
    $id = (int) $a['id'];
    $c = $K::chain($id);
    if (!$c || $K::isNewsletter($id)) {
      return new WP_Error('not_found', __('No such automation.', 'popup-by-supsystic'));
    }
    if (!empty($a['on'])) {
      $conflict = (array) $K::m()->getAutomationConflict($id);
      if ($conflict) {
        return new WP_Error('free_limit', sprintf(__('CES Free runs one automation at a time and “%s” is running: switch it off first or get CES PRO.', 'popup-by-supsystic'), $conflict['name'] ?? ''), ['running_id' => (int) ($conflict['id'] ?? 0), 'upgrade_url' => CesAiCesPpsgen::proUrl()]);
      }
      if (!count($K::steps($id))) {
        return new WP_Error('no_steps', __('The automation has no emails yet.', 'popup-by-supsystic'));
      }
    }
    $K::m()->setChainActive($id, !empty($a['on']) ? 1 : 0);
    $added = '';
    if (!empty($a['on']) && !empty($a['add_matching'])) {
      $added = $K::addMatching($id);
    }
    $sum = !empty($a['on']) ? sprintf(__('Automation “%s” is on.', 'popup-by-supsystic'), $c['name']) : sprintf(__('Automation “%s” is off.', 'popup-by-supsystic'), $c['name']);
    if ($added === 'queued') {
      $sum .= ' ' . __('The matching contacts are being added (a few minutes).', 'popup-by-supsystic');
    } elseif ($added === 'busy') {
      $sum .= ' ' . __('Another automation is adding its contacts now: add them later from the automation page.', 'popup-by-supsystic');
    }
    return ['ok' => true, 'id' => $id, 'running' => !empty($a['on']), 'summary' => $sum, 'edit_url' => CesAiCesPpsgen::url('automation', $id), '_object' => ['type' => 'automation', 'id' => $id], '_undo' => ['tool' => 'automations-switch', 'id' => $id, 'on' => empty($a['on'])]];
  },
]);

CesAiPpsgen::add('automations-contacts', [
  'module' => 'campaigns',
  'label' => 'Who is in an automation step',
  'description' => 'Contacts of one automation step by state: waiting, sent, opened, clicked, unsubscribed, bounced.',
  'input' => array_merge(['step_id' => $S::int('Step id.'), 'state' => $S::enum(['wait', 'sent', 'open', 'click', 'unsub', 'bounce'], 'State (default sent).'), 'search' => $S::str('Email or name text.')], ['page' => $S::int('Page.', ['minimum' => 1])]),
  'required' => ['step_id'],
  'pii' => true,
  'run' => function ($a) {
    if (!class_exists('CesStepContactsPpsgen')) {
      require_once PPSGEN_PLUGIN_DIR . 'modules/eca/stepcontacts.php';
    }
    $search = trim((string) ($a['search'] ?? ''));
    // personal data off: only a contact id or a whole email (a part of a name or email would spell it out)
    if ($search !== '' && !CesAiGuardPpsgen::pii() && !ctype_digit(ltrim($search, '#'))) {
      if (!is_email($search)) {
        return new WP_Error('pii_off', __('Personal data is off for the AI: search by contact id or by the whole email.', 'popup-by-supsystic'));
      }
      $cid = (int) CesAiCesPpsgen::contacts()->getContactIdByEmail($search);
      $search = '#' . ($cid ?: 0);
    }
    $r = (array) CesStepContactsPpsgen::get((int) $a['step_id'], (string) ($a['state'] ?? 'sent'), $search, max(1, (int) ($a['page'] ?? 1)));
    $rows = [];
    foreach ((array) ($r['rows'] ?? $r['items'] ?? []) as $row) {
      $row = (array) $row;
      foreach (['email' => 'email', 'name' => 'text', 'first_name' => 'text', 'last_name' => 'text', 'phone' => 'phone'] as $k => $how) {
        if (isset($row[$k])) {
          $row[$k] = CesAiGuardPpsgen::$how($row[$k]);
        }
      }
      $rows[] = $row;
    }
    $r['rows'] = $rows;
    unset($r['items'], $r['html']);
    $r['note'] = CesAiGuardPpsgen::UNTRUSTED;
    return $r;
  },
]);

foreach (['newsletters' => 'newsletter', 'automations' => 'automation'] as $plural => $one) {
  CesAiPpsgen::add($plural . '-duplicate', [
    'module' => 'campaigns',
    'label' => 'Duplicate a ' . $one,
    'description' => 'Makes a copy (switched off / draft) with all its emails and rules.',
    'input' => ['id' => $S::int(ucfirst($one) . ' id.')],
    'required' => ['id'],
    'kind' => 'write',
    'run' => function ($a) use ($K, $one) {
      $id = (int) $a['id'];
      if (!$K::chain($id) || $K::isNewsletter($id) !== ($one === 'newsletter')) {
        return new WP_Error('not_found', sprintf(__('No such %s.', 'popup-by-supsystic'), $one));
      }
      $new = (int) $K::m()->duplicateChain($id);
      if (!$new) {
        return new WP_Error('not_saved', __('The copy was not made.', 'popup-by-supsystic'));
      }
      if ($one === 'automation') {
        $K::m()->setChainActive($new, 0);
      }
      return ['ok' => true, 'id' => $new, 'summary' => sprintf(__('Copy #%1$d of #%2$d made.', 'popup-by-supsystic'), $new, $id), 'edit_url' => CesAiCesPpsgen::url($one, $new), '_object' => ['type' => $one, 'id' => $new], '_undo' => ['tool' => $one . 's-delete', 'id' => $new]];
    },
  ]);

  CesAiPpsgen::add($plural . '-delete', [
    'module' => 'campaigns',
    'label' => 'Delete a ' . $one,
    'description' => 'Deletes it with its emails, contact progress and results. Cannot be undone.',
    'input' => ['id' => $S::int(ucfirst($one) . ' id.')],
    'required' => ['id'],
    'kind' => 'delete',
    'confirm' => function ($a) use ($K, $one) {
      $c = $K::chain((int) $a['id']);
      if (!$c) {
        return new WP_Error('not_found', sprintf(__('No such %s.', 'popup-by-supsystic'), $one));
      }
      return ['category' => 'delete', 'count' => 1, 'summary' => sprintf(__('Delete “%s” with its emails, contact progress and results. This cannot be undone.', 'popup-by-supsystic'), $c['name'])];
    },
    'run' => function ($a) use ($K, $one) {
      $id = (int) $a['id'];
      $c = $K::chain($id);
      if (!$c || $K::isNewsletter($id) !== ($one === 'newsletter')) {
        return new WP_Error('not_found', sprintf(__('No such %s.', 'popup-by-supsystic'), $one));
      }
      $K::m()->deleteChain($id);
      return ['ok' => true, 'summary' => sprintf(__('“%s” deleted.', 'popup-by-supsystic'), $c['name'])];
    },
  ]);
}

CesAiPpsgen::add('campaigns-stats', [
  'module' => 'campaigns',
  'label' => 'Results of a newsletter or automation',
  'description' => 'Reached, opens, clicks, unsubscribes, bounces and revenue of a newsletter or automation, per step, with the trend by day of sending (emails sent that day, and how many of them were opened and clicked) and the A/B subject test.',
  'input' => ['id' => $S::int('Newsletter or automation id.'), 'days' => $S::int('Trend period in days (default 30).', ['minimum' => 1, 'maximum' => 365])],
  'required' => ['id'],
  'run' => function ($a) use ($K) {
    $id = (int) $a['id'];
    $m = $K::m();
    if (!$K::chain($id)) {
      return new WP_Error('not_found', __('No such campaign.', 'popup-by-supsystic'));
    }
    $steps = [];
    foreach ($K::steps($id) as $s) {
      $steps[] = ['id' => (int) $s['id'], 'name' => (string) $s['name'], 'stats' => method_exists($m, 'getChainStepStats') ? (array) $m->getChainStepStats((int) $s['id']) : []];
    }
    $days = (int) ($a['days'] ?? 30);
    return [
      'id' => $id,
      'newsletter' => $K::isNewsletter($id),
      'summary_stats' => (array) $m->getChainStats($id),
      'engagement' => method_exists($m, 'getChainEngagement') ? (array) $m->getChainEngagement($id) : [],
      'state' => $K::isNewsletter($id) ? $m->getNewsletterState($id) : null,
      'steps' => $steps,
      'trend' => CesEmailStatsPpsgen::days('chain_id', [$id], current_datetime()->modify('-' . ($days - 1) . ' day')->format('Y-m-d 00:00:00')),
      'subject_test' => method_exists($m, 'getSubjectTest') ? $m->getSubjectTest($id) : null,
    ];
  },
]);

/* ---------------------------------------------------------------- email templates (header and footer around the content) */

CesAiPpsgen::add('email-templates-list', [
  'module' => 'campaigns',
  'label' => 'List email templates',
  'description' => 'Email templates: the header and footer every email of a campaign is put in (the [email content] block is where the email goes).',
  'input' => ['query' => $S::str('Part of the name.')],
  'run' => function ($a) use ($K) {
    $q = trim((string) ($a['query'] ?? ''));
    $out = [];
    foreach ((array) $K::m()->getTemplatesList(true) as $id => $name) {
      if ($q !== '' && mb_stripos((string) $name, $q) === false) {
        continue;
      }
      $out[] = ['id' => (int) $id, 'name' => (string) $name, 'default' => (int) $id === 1, 'edit_url' => CesAiCesPpsgen::url('email_template', (int) $id)];
    }
    return ['total' => count($out), 'templates' => $out];
  },
]);

CesAiPpsgen::add('email-templates-get', [
  'module' => 'campaigns',
  'label' => 'Get an email template',
  'description' => 'One email template with its blocks (titles, texts, buttons, images; email_content marks where each email goes).',
  'input' => ['id' => $S::int('Template id.')],
  'required' => ['id'],
  'run' => function ($a) use ($K) {
    $t = $K::m()->getTemplateById((int) $a['id']);
    if (!$t) {
      return new WP_Error('not_found', __('No such email template.', 'popup-by-supsystic'));
    }
    $t = (array) $t;
    return ['id' => (int) $t['id'], 'name' => (string) $t['name'], 'design' => CesAiCesPpsgen::json($t['design'] ?? ''), 'blocks' => $K::content((int) $t['id'], 'template'), 'edit_url' => CesAiCesPpsgen::url('email_template', (int) $t['id'])];
  },
]);

CesAiPpsgen::add('email-templates-duplicate', [
  'module' => 'campaigns',
  'label' => 'Copy an email template',
  'description' => 'Makes a new email template from an existing one (then change its texts with email-templates-update).',
  'input' => ['id' => $S::int('Template to copy (1 = the default).'), 'name' => $S::str('Name of the copy.')],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($K) {
    global $wpdb;
    $new = (int) $K::m()->duplicateTemplate((int) $a['id']);
    if (!$new) {
      return new WP_Error('not_saved', __('The template was not copied.', 'popup-by-supsystic'));
    }
    if (!empty($a['name'])) {
      $wpdb->update("{$wpdb->prefix}ppsgen_eca_templates", ['name' => sanitize_text_field((string) $a['name'])], ['id' => $new]);
    }
    return ['ok' => true, 'id' => $new, 'summary' => sprintf(__('Email template #%d made.', 'popup-by-supsystic'), $new), 'edit_url' => CesAiCesPpsgen::url('email_template', $new), '_object' => ['type' => 'email_template', 'id' => $new], '_undo' => ['tool' => 'email-templates-delete', 'id' => $new]];
  },
]);

CesAiPpsgen::add('email-templates-update', [
  'module' => 'campaigns',
  'label' => 'Update an email template',
  'description' => 'Renames an email template and changes the texts, links and pictures of its blocks (block ids from email-templates-get). Every campaign using it is updated.',
  'input' => [
    'id' => $S::int('Template id.'),
    'name' => $S::str('New name.'),
    'blocks' => $S::arr($S::obj(['block' => $S::str('Block id.'), 'text' => $S::str('Title or button text.'), 'html' => $S::str('Text block HTML.'), 'url' => $S::str('Button or image link.'), 'src' => $S::str('Image URL.')]), 'Block changes.'),
  ],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($K) {
    global $wpdb;
    $id = (int) $a['id'];
    if (!$K::m()->getTemplateById($id)) {
      return new WP_Error('not_found', __('No such email template.', 'popup-by-supsystic'));
    }
    if (isset($a['name'])) {
      $wpdb->update("{$wpdb->prefix}ppsgen_eca_templates", ['name' => sanitize_text_field((string) $a['name'])], ['id' => $id]);
    }
    $n = 0;
    foreach ((array) ($a['blocks'] ?? []) as $b) {
      $row = $wpdb->get_row($wpdb->prepare("SELECT id, type, settings FROM {$wpdb->prefix}ppsgen_eca_fields WHERE owner_type = 'template' AND owner_id = %d AND fkey = %s", $id, sanitize_key((string) ($b['block'] ?? ''))), ARRAY_A);
      if (!$row) {
        continue;
      }
      $s = CesAiCesPpsgen::json($row['settings']);
      if ($row['type'] === 'title' && isset($b['text'])) {
        $s['title_text'] = sanitize_text_field((string) $b['text']);
      } elseif ($row['type'] === 'textarea' && isset($b['html'])) {
        $s['html_textarea_content'] = wp_kses_post((string) $b['html']);
      } elseif ($row['type'] === 'button') {
        if (isset($b['text'])) {
          $s['button_text'] = sanitize_text_field((string) $b['text']);
        }
        if (isset($b['url'])) {
          $s['button_url'] = esc_url_raw((string) $b['url']);
        }
      } elseif ($row['type'] === 'image') {
        if (isset($b['src'])) {
          $s['image_src'] = esc_url_raw((string) $b['src']);
        }
        if (isset($b['url'])) {
          $s['image_url'] = esc_url_raw((string) $b['url']);
        }
      } else {
        continue;
      }
      $wpdb->update("{$wpdb->prefix}ppsgen_eca_fields", ['settings' => wp_json_encode($s), 'updated_date' => current_time('mysql')], ['id' => (int) $row['id']]);
      $n++;
    }
    if (method_exists($K::m(), 'updateStepHtmlByTemplate')) {
      $K::m()->updateStepHtmlByTemplate($id);
    }
    return ['ok' => true, 'id' => $id, 'changed_blocks' => $n, 'summary' => sprintf(_n('Email template #%1$d updated (%2$d block).', 'Email template #%1$d updated (%2$d blocks).', $n, 'popup-by-supsystic'), $id, $n), 'edit_url' => CesAiCesPpsgen::url('email_template', $id), '_object' => ['type' => 'email_template', 'id' => $id]];
  },
]);

CesAiPpsgen::add('email-templates-delete', [
  'module' => 'campaigns',
  'label' => 'Delete an email template',
  'description' => 'Deletes an email template; campaigns that used it move to the default template. The default template cannot be deleted.',
  'input' => ['id' => $S::int('Template id.')],
  'required' => ['id'],
  'kind' => 'delete',
  'confirm' => function ($a) {
    return ['category' => 'delete', 'count' => 1, 'summary' => sprintf(__('Delete email template #%d (its campaigns use the default one).', 'popup-by-supsystic'), (int) $a['id'])];
  },
  'run' => function ($a) use ($K) {
    if ((int) $a['id'] === 1) {
      return new WP_Error('built_in', __('The default email template cannot be deleted.', 'popup-by-supsystic'));
    }
    $K::m()->deleteTemplate((int) $a['id']);
    return ['ok' => true, 'summary' => sprintf(__('Email template #%d deleted.', 'popup-by-supsystic'), (int) $a['id'])];
  },
]);

CesAiPpsgen::add('emails-preview', [
  'module' => 'campaigns',
  'label' => 'Preview an email',
  'description' => 'The full HTML of an email step (newsletter or automation) inside its template, as contacts get it (merge tags not filled).',
  'input' => ['step_id' => $S::int('Step id (newsletters-get › step_id or automations-get › steps).')],
  'required' => ['step_id'],
  'run' => function ($a) use ($K) {
    $html = $K::m()->generateStepHtmlOnSaving((int) $a['step_id'], false);
    if (!is_string($html) || $html === '') {
      return new WP_Error('not_found', __('No such email step.', 'popup-by-supsystic'));
    }
    return ['step_id' => (int) $a['step_id'], 'html' => strlen($html) > 60000 ? substr($html, 0, 60000) . '…' : $html];
  },
]);
