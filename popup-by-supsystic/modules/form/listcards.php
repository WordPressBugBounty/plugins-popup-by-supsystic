<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * Form list (CES 2.3.0): what one row shows — a live picture of the form (or its template's picture), its kind, the
 * popups it is placed in, the Live switch, submissions of the last 7 days. Read only.
 */
class FormListCardsPpsgen
{
  /**
   * @param array $rows  forms (id, name, active, settings, created_at, updated_at)
   * @param array $stats getFormStatsSummaryByIds()
   * @return array ['cards' => [...], 'kpi' => [...]]
   */
  public static function build(array $rows, array $stats): array
  {
    $ids = array_map(static function ($r) {
      return (int) ($r['id'] ?? 0);
    }, $rows);
    $activity = self::activity($ids);
    $inPopups = self::inPopups();
    $tplOf = get_option('ppsgen_form_templates', []);
    $tplOf = is_array($tplOf) ? $tplOf : [];
    $tplPreviews = self::templatePreviews();
    $nonce = wp_create_nonce('ppsgen_thumb');
    $cards = [];
    $kpi = ['total' => 0, 'live' => 0, 'subs' => 0, 'subsPrev' => 0, 'contacts' => 0, 'best' => null];
    foreach ($rows as $row) {
      $id = (int) ($row['id'] ?? 0);
      $settings = json_decode((string) ($row['settings'] ?? ''), true);
      $settings = is_array($settings) ? $settings : [];
      $act = $activity[$id] ?? ['subs' => array_fill(0, 14, 0), 'contacts' => 0];
      $subs7 = array_sum(array_slice($act['subs'], 7));
      $st = $stats[$id] ?? [];
      $views = (int) ($st['form_view'] ?? 0);
      $rate = $views > 0 ? round(((int) ($st['submit_success'] ?? 0)) / $views * 100, 1) : 0;
      $active = !empty($row['active']);
      $type = (string) ($row['form_type'] ?? ($settings['form_type'] ?? 'submit'));
      $popups = $inPopups[$id] ?? [];
      $code = (string) ($tplOf[$id] ?? '');
      $cards[] = [
        'id' => $id,
        'name' => (string) ($row['name'] ?? ''),
        'active' => $active,
        'type' => $type,
        'typeLabel' => self::typeLabel($type),
        'popups' => $popups,
        'picture' => $tplPreviews[$code] ?? '',
        'live' => add_query_arg(['ppsgen_thumb' => $id, 'ppsgen_thumb_kind' => 'form', 'ppsgen_tn' => $nonce], home_url('/')),
        'edited' => self::ago((string) ($row['updated_at'] ?? ($row['created_at'] ?? ''))),
        'editedTs' => strtotime((string) ($row['updated_at'] ?? ($row['created_at'] ?? ''))) ?: 0,
        'subs7' => $subs7,
        'views' => $views,
        'rate' => $rate,
        'spark' => array_slice($act['subs'], 7),
      ];
      $kpi['total']++;
      $kpi['live'] += $active ? 1 : 0;
      $kpi['subs'] += $subs7;
      $kpi['subsPrev'] += array_sum(array_slice($act['subs'], 0, 7));
      $kpi['contacts'] += (int) $act['contacts'];
      if ($views >= 20 && $rate > 0 && (!$kpi['best'] || $rate > $kpi['best']['rate'])) {
        $kpi['best'] = ['name' => (string) ($row['name'] ?? ''), 'rate' => $rate];
      }
    }
    return ['cards' => $cards, 'kpi' => $kpi];
  }

  /** Submissions of the last 14 days by day, and contacts made in the last 7 */
  protected static function activity(array $ids): array
  {
    global $wpdb;
    $ids = array_values(array_filter(array_map('intval', $ids)));
    $out = [];
    if (!$ids) {
      return $out;
    }
    $days = [];
    $today = current_time('timestamp');
    for ($i = 13; $i >= 0; $i--) {
      $days[] = wp_date('Y-m-d', strtotime("-{$i} day", $today));
    }
    $pos = array_flip($days);
    foreach ($ids as $id) {
      $out[$id] = ['subs' => array_fill(0, 14, 0), 'contacts' => 0];
    }
    $in = implode(',', $ids);
    $rows = $wpdb->get_results($wpdb->prepare("SELECT form_id, DATE(created_date) AS d, COUNT(*) AS n, COUNT(DISTINCT contact_id) AS c FROM {$wpdb->prefix}ppsgen_form_submits WHERE created_date >= %s AND form_id IN ({$in}) GROUP BY form_id, d", $days[0] . ' 00:00:00'), ARRAY_A);
    foreach ((array) $rows as $r) {
      $id = (int) $r['form_id'];
      if (isset($pos[$r['d']], $out[$id])) {
        $out[$id]['subs'][$pos[$r['d']]] += (int) $r['n'];
        if ($pos[$r['d']] >= 7) {
          $out[$id]['contacts'] += (int) $r['c'];
        }
      }
    }
    return $out;
  }

  /** form id => [popup id => popup name] of the popups that carry it */
  protected static function inPopups(): array
  {
    global $wpdb;
    $out = [];
    $rows = $wpdb->get_results("SELECT f.popup_id, f.settings, p.name FROM {$wpdb->prefix}ppsgen_popup_fields f JOIN {$wpdb->prefix}ppsgen_popups p ON p.id = f.popup_id WHERE f.type = 'form'", ARRAY_A);
    foreach ((array) $rows as $r) {
      $s = json_decode((string) $r['settings'], true);
      $formId = is_array($s) ? (int) ($s['form_id'] ?? 0) : 0;
      if ($formId) {
        $out[$formId][(int) $r['popup_id']] = (string) $r['name'];
      }
    }
    return $out;
  }

  protected static function templatePreviews(): array
  {
    $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
    $tm = $frame ? $frame->getModule('template') : null;
    if (!$tm || !method_exists($tm->getModel(), 'getTemplateList')) {
      return [];
    }
    $out = [];
    foreach ((array) $tm->getModel()->getTemplateList() as $t) {
      if (!empty($t['code']) && !empty($t['preview'])) {
        $out[(string) $t['code']] = PPSGEN_MODULES_URL . '/template/assets/img/' . $t['preview'];
      }
    }
    return $out;
  }

  public static function typeLabel(string $type): string
  {
    $labels = [
      'submit' => __('Form', 'popup-by-supsystic'),
      'create_contact' => __('Contact form', 'popup-by-supsystic'),
      'login' => __('Login', 'popup-by-supsystic'),
      'logout' => __('Logout', 'popup-by-supsystic'),
      'signup' => __('Sign-up', 'popup-by-supsystic'),
      'reset_password' => __('Password reset', 'popup-by-supsystic'),
    ];
    return $labels[$type] ?? $labels['submit'];
  }

  protected static function ago(string $date): string
  {
    $ts = strtotime($date);
    if (!$ts) {
      return '';
    }
    /* translators: %s: time, e.g. "2 days" */
    return sprintf(__('edited %s ago', 'popup-by-supsystic'), human_time_diff($ts, current_time('timestamp')));
  }
}
