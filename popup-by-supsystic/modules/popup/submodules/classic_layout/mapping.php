<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Settings of a popup moved from Classic Popup live in CES settings (one editor: CES). The Classic front-end runtime
 * still reads Classic's params.main, so it is rebuilt from the CES settings on every render, on top of the Classic
 * snapshot taken at the move (keys CES does not edit keep their Classic value).
 */
class ClassicLayoutMappingPpsgen
{
  /** Classic params.main for the runtime, from CES settings + the snapshot */
  public static function mainFromSettings(array $s, array $snapshot): array
  {
    $m = $snapshot;
    $set = function ($key, $value) use (&$m) {
      $m[$key] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    };
    if (isset($s['show_on'])) {
      $set('show_on', $s['show_on']);
    }
    foreach ([
      // CES key (number, 0 = off) => [Classic enable key, Classic value key]
      'show_on_page_load_delay' => ['show_on_page_load_enb_delay', 'show_on_page_load_delay'],
      'show_on_click_on_el_delay' => ['show_on_click_on_el_enb_delay', 'show_on_click_on_el_delay'],
      'show_on_scroll_window_delay' => ['show_on_scroll_window_enb_delay', 'show_on_scroll_window_delay'],
      'show_on_scroll_window_perc_scroll' => ['show_on_scroll_window_enb_perc_scroll', 'show_on_scroll_window_perc_scroll'],
      'show_on_link_follow_delay' => ['show_on_link_follow_enb_delay', 'show_on_link_follow_delay'],
    ] as $cesKey => $keys) {
      if (!array_key_exists($cesKey, $s)) {
        continue;
      }
      $value = (int) $s[$cesKey];
      $set($keys[0], $value > 0 ? '1' : '0');
      $set($keys[1], $value > 0 ? (string) $value : '0');
    }
    if (array_key_exists('page_load_global_delay', $s)) {
      $set('enb_page_load_global_delay', !empty($s['page_load_global_delay']) ? '1' : '0');
    }
    foreach (['show_on_after_inactive_value', 'visit_page_cnt', 'close_on_after_action_time', 'close_on_after_time_value', 'close_on_after_action_enb_close_btn', 'show_to', 'show_to_first_time_visit_days', 'show_to_until_make_action_days', 'count_times_num', 'count_times_mes', 'hide_other', 'show_in_admin_area'] as $key) {
      if (array_key_exists($key, $s) && !is_array($s[$key])) {
        $set($key, $s[$key]);
      }
    }
    if (isset($s['close_on'])) {
      // The CES Free editor stored the PRO close rules as pro_after_action / pro_after_time
      $set('close_on', preg_replace('/^pro_/', '', (string) $s['close_on']));
    }
    if (isset($s['groups']) && is_array($s['groups'])) {
      $m['groups'] = array_values(array_map('strval', $s['groups']));
    }
    // Time of day: checked in the visitor's browser, like Classic ("h:mmam" strings for its runtime)
    if (array_key_exists('show_time', $s)) {
      $from = self::timeOf($s, 'from');
      $to = self::timeOf($s, 'to');
      $on = !empty($s['show_time']) && $from !== null && $to !== null;
      $set('enb_show_time', $on ? '1' : '0');
      if ($on) {
        $set('show_time_from', self::to12h($from));
        $set('show_time_to', self::to12h($to));
      }
    }
    return $m;
  }

  /** [hours, minutes] from show_time_from ("HH:MM") or the older _hours / _minutes keys */
  public static function timeOf(array $s, string $which): ?array
  {
    $value = (string) ($s['show_time_' . $which] ?? '');
    if (preg_match('/^(\d{1,2}):(\d{2})$/', $value, $m)) {
      return [min(23, (int) $m[1]), min(59, (int) $m[2])];
    }
    if (isset($s['show_time_' . $which . '_hours'])) {
      return [min(23, (int) $s['show_time_' . $which . '_hours']), min(59, (int) ($s['show_time_' . $which . '_minutes'] ?? 0))];
    }
    return null;
  }

  /** 13:30 → "1:30pm", 0:00 → "12:00am" (Classic's own list format) */
  public static function to12h(array $hm): string
  {
    [$h, $min] = $hm;
    $suffix = $h >= 12 ? 'pm' : 'am';
    $h12 = $h % 12;
    if ($h12 === 0) {
      $h12 = 12;
    }
    return $h12 . ':' . str_pad((string) $min, 2, '0', STR_PAD_LEFT) . $suffix;
  }

  /** "1:30pm" → [13, 30] (Classic list: 12:00am … 11:30pm) */
  public static function from12h(string $value): ?array
  {
    if (!preg_match('/^\s*(\d{1,2})[:.](\d{2})\s*(am|pm)\s*$/i', $value, $m)) {
      return null;
    }
    $h = (int) $m[1] % 12;
    if (strtolower($m[3]) === 'pm') {
      $h += 12;
    }
    return [$h, (int) $m[2]];
  }

  /**
   * CES settings for a moved popup, from Classic params.main (the reverse of mainFromSettings for the keys CES edits)
   * and the rows of Classic's page / category side tables ({post_id|term_id, not_show}).
   */
  public static function settingsFromMain(array $main, array $pageRows = [], array $categoryRows = []): array
  {
    $s = self::triggersFromMain($main);
    // Where: the CES targeting normaliser reads these keys (show_pages + lists, ID 0 = the home page)
    $mode = (string) ($main['show_pages'] ?? 'all');
    $s['show_pages'] = in_array($mode, ['all', 'show_on_pages', 'not_show_on_pages', 'show_on_categories', 'not_show_on_categories'], true) ? $mode : 'all';
    $ids = function (array $rows, string $key, bool $notShow) {
      $out = [];
      foreach ($rows as $r) {
        if ((int) ($r['not_show'] ?? 0) === ($notShow ? 1 : 0)) {
          $out[] = (string) (int) ($r[$key] ?? 0);
        }
      }
      return array_values(array_unique($out));
    };
    $s['show_pages_list'] = $ids($pageRows, 'post_id', false);
    $s['not_show_pages_list'] = $ids($pageRows, 'post_id', true);
    $s['show_categories_list'] = $ids($categoryRows, 'term_id', false);
    $s['not_show_categories_list'] = $ids($categoryRows, 'term_id', true);
    // Hide / show-only lists: Classic "<key>" + "<key>_show" (1 = show only) → CES "<key>_action" (show / hide)
    foreach ([
      'hide_for_devices' => 'hide_for_devices_show',
      'hide_for_post_types' => 'hide_for_post_types_show',
      'hide_for_countries' => 'hide_for_countries_show',
      'hide_for_languages' => 'hide_for_languages_show',
      'hide_for_user_roles' => 'hide_for_user_roles_show',
      'hide_for_search_engines' => 'hide_search_engines_show',
    ] as $key => $showKey) {
      $list = isset($main[$key]) ? array_values(array_filter(array_map('strval', (array) $main[$key]), 'strlen')) : [];
      $s[$key] = $list;
      $s[$key . '_action'] = $list ? (!empty($main[$showKey]) ? 'show' : 'hide') : '';
    }
    foreach (['hide_for_ips' => 'hide_for_ips_show', 'hide_preg_url' => 'hide_preg_url_show'] as $key => $showKey) {
      $value = trim((string) ($main[$key] ?? ''));
      $s[$key] = $value;
      $s[$key . '_action'] = $value !== '' ? (!empty($main[$showKey]) ? 'show' : 'hide') : '';
    }
    $s['hide_for_logged_in'] = !empty($main['hide_for_logged_in']) ? 1 : 0;
    $s['show_for_logged_in'] = !empty($main['show_for_logged_in']) ? 1 : 0;
    // Dates: Classic mm/dd/yyyy, end day not included (00:00 of "to") → CES YYYY-MM-DD with the end day included
    $from = self::dateFromClassic((string) ($main['show_date_from'] ?? ''));
    $to = self::dateFromClassic((string) ($main['show_date_to'] ?? ''));
    $s['show_date'] = !empty($main['enb_show_date']) ? 1 : 0;
    $s['show_date_from'] = $from ? gmdate('Y-m-d', $from) : '';
    $s['show_date_to'] = $to ? gmdate('Y-m-d', $to - DAY_IN_SECONDS) : '';
    // Days of the week
    $days = array_values(array_filter(array_map('strtolower', array_map('strval', (array) ($main['show_days'] ?? []))), 'strlen'));
    $s['show_days_enb'] = !empty($main['enb_show_days']) ? 1 : 0;
    $s['show_days'] = $days;
    return $s;
  }

  /** Classic's datepicker value (mm/dd/yyyy, read by strtotime) as a UTC timestamp, or 0 */
  public static function dateFromClassic(string $value): int
  {
    $value = trim($value);
    if ($value === '') {
      return 0;
    }
    $ts = strtotime($value . ' UTC');
    return $ts ? (int) $ts : 0;
  }

  /** Triggers, closing, frequency, time of day (client-side rules of the Classic runtime) */
  protected static function triggersFromMain(array $main): array
  {
    $s = ['layout' => 'classic', 'show_on' => (string) ($main['show_on'] ?? 'page_load')];
    $num = function ($enbKey, $valueKey) use ($main) {
      return !empty($main[$enbKey]) && (int) ($main[$valueKey] ?? 0) > 0 ? (int) $main[$valueKey] : 0;
    };
    $s['show_on_page_load_delay'] = $num('show_on_page_load_enb_delay', 'show_on_page_load_delay');
    $s['page_load_global_delay'] = !empty($main['enb_page_load_global_delay']) ? 1 : 0;
    $s['show_on_click_on_el_delay'] = $num('show_on_click_on_el_enb_delay', 'show_on_click_on_el_delay');
    $s['show_on_scroll_window_delay'] = $num('show_on_scroll_window_enb_delay', 'show_on_scroll_window_delay');
    $s['show_on_scroll_window_perc_scroll'] = $num('show_on_scroll_window_enb_perc_scroll', 'show_on_scroll_window_perc_scroll');
    $s['show_on_link_follow_delay'] = $num('show_on_link_follow_enb_delay', 'show_on_link_follow_delay');
    foreach (['show_on_after_inactive_value', 'visit_page_cnt', 'close_on', 'close_on_after_action_time', 'close_on_after_time_value', 'close_on_after_action_enb_close_btn', 'show_to', 'show_to_first_time_visit_days', 'show_to_until_make_action_days', 'count_times_num', 'count_times_mes', 'hide_other', 'show_in_admin_area'] as $key) {
      if (isset($main[$key]) && !is_array($main[$key])) {
        $s[$key] = (string) $main[$key];
      }
    }
    if (!empty($main['groups']) && is_array($main['groups'])) {
      $s['groups'] = array_values(array_map('strval', $main['groups']));
    }
    $from = self::from12h((string) ($main['show_time_from'] ?? ''));
    $to = self::from12h((string) ($main['show_time_to'] ?? ''));
    $s['show_time'] = !empty($main['enb_show_time']) && $from && $to && ($main['show_time_from'] ?? '') !== ($main['show_time_to'] ?? '') ? 1 : 0;
    if ($from && $to) {
      $s['show_time_from'] = sprintf('%02d:%02d', $from[0], $from[1]);
      $s['show_time_to'] = sprintf('%02d:%02d', $to[0], $to[1]);
    }
    return $s;
  }
}
