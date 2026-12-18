<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * Popup list (CES 2.3.0): what one row shows — a small picture drawn from the popup's own colours and place, its kind,
 * the When & where rules as badges, the Live switch, the last 7 days (views, conversions, a small chart). Read only.
 */
class PopupListCardsPpsgen
{
  /**
   * @param array $rows     popups (id, name, active, settings, design, created_at, updated_at)
   * @param array $activity getListActivity(): [id => ['views' => 14 ints, 'conv' => 14 ints]]
   * @return array ['cards' => [...], 'kpi' => [...]]
   */
  public static function build(array $rows, array $activity): array
  {
    $cards = [];
    $layouts = self::classicLayouts($rows);
    $tplPreviews = self::templatePreviews();
    $tplOf = get_option('ppsgen_popup_templates', []);
    $tplOf = is_array($tplOf) ? $tplOf : [];
    $thumbNonce = wp_create_nonce('ppsgen_thumb');
    $kpi = ['total' => 0, 'live' => 0, 'classic' => 0, 'views' => 0, 'viewsPrev' => 0, 'conv' => 0, 'convPrev' => 0, 'best' => null];
    foreach ($rows as $row) {
      $id = (int) ($row['id'] ?? 0);
      $settings = self::json($row['settings'] ?? []);
      $design = self::json($row['design'] ?? []);
      $classic = ($settings['layout'] ?? '') === 'classic';
      $act = $activity[$id] ?? ['views' => array_fill(0, 14, 0), 'conv' => array_fill(0, 14, 0)];
      $views7 = array_sum(array_slice($act['views'], 7));
      $conv7 = array_sum(array_slice($act['conv'], 7));
      $rate = $views7 > 0 ? round($conv7 / $views7 * 100, 1) : 0;
      $active = !empty($row['active']);
      $layout = $classic ? ($layouts[$id] ?? []) : [];
      $kind = $classic ? self::classicKind($layout) : self::kind($design, false);
      $code = (string) ($tplOf[$id] ?? '');
      $picture = $classic
        ? (!empty($layout['img_preview']) ? PPSGEN_PLUGIN_URL . 'public/assets/classic/img/preview/' . rawurlencode((string) $layout['img_preview']) : '')
        : ($tplPreviews[$code] ?? '');
      $live = $classic ? '' : add_query_arg(['ppsgen_thumb' => $id, 'ppsgen_tn' => $thumbNonce], home_url('/'));
      $cards[] = [
        'id' => $id,
        'name' => (string) ($row['name'] ?? ''),
        'active' => $active,
        'classic' => $classic,
        'kind' => $kind,
        'kindLabel' => self::kindLabel($kind, $classic),
        'thumb' => self::thumb($design, $kind),
        'picture' => $picture,
        'live' => $live,
        'badges' => self::badges($settings),
        'edited' => self::ago((string) ($row['updated_at'] ?? ($row['created_at'] ?? ''))),
        'editedTs' => strtotime((string) ($row['updated_at'] ?? ($row['created_at'] ?? ''))) ?: 0,
        'views7' => $views7,
        'conv7' => $conv7,
        'rate' => $rate,
        'spark' => array_slice($act['views'], 7),
        'sparkConv' => array_slice($act['conv'], 7),
      ];
      $kpi['total']++;
      $kpi['live'] += $active ? 1 : 0;
      $kpi['classic'] += $classic ? 1 : 0;
      $kpi['views'] += $views7;
      $kpi['viewsPrev'] += array_sum(array_slice($act['views'], 0, 7));
      $kpi['conv'] += $conv7;
      $kpi['convPrev'] += array_sum(array_slice($act['conv'], 0, 7));
      if ($views7 >= 20 && $rate > 0 && (!$kpi['best'] || $rate > $kpi['best']['rate'])) {
        $kpi['best'] = ['name' => (string) ($row['name'] ?? ''), 'rate' => $rate];
      }
    }
    return ['cards' => $cards, 'kpi' => $kpi];
  }

  /** Layout data of the moved Classic popups of the page (one query): img_preview, type_id, tpl */
  protected static function classicLayouts(array $rows): array
  {
    global $wpdb;
    $ids = [];
    foreach ($rows as $row) {
      $st = self::json($row['settings'] ?? []);
      if (($st['layout'] ?? '') === 'classic') {
        $ids[] = (int) $row['id'];
      }
    }
    if (!$ids) {
      return [];
    }
    $out = [];
    $in = implode(',', array_map('intval', $ids));
    $res = $wpdb->get_results("SELECT mod_obj_id, option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'popup' AND option_group = 'classic' AND option_name = 'layout' AND mod_obj_id IN ({$in})", ARRAY_A);
    foreach ((array) $res as $r) {
      $l = json_decode((string) $r['option_value'], true);
      if (is_array($l)) {
        $out[(int) $r['mod_obj_id']] = ['img_preview' => (string) ($l['img_preview'] ?? ''), 'type_id' => (int) ($l['type_id'] ?? 1), 'tpl' => is_array($l['tpl'] ?? null) ? $l['tpl'] : []];
      }
    }
    return $out;
  }

  /** code => picture URL of the popup templates (the template chooser's previews) */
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

  /** Classic's kind: its notification bar type (10) is a bar at the top or bottom, a layered corner a slide-in */
  protected static function classicKind(array $layout): string
  {
    $tpl = $layout['tpl'] ?? [];
    $pos = (string) ($tpl['layered_pos'] ?? '');
    if ((int) ($layout['type_id'] ?? 1) === 10) {
      return strpos($pos, 'bottom') === 0 ? 'bar-bottom' : 'bar-top';
    }
    if (!empty($tpl['enb_layered']) && in_array($pos, ['bottom_left', 'bottom_right'], true)) {
      return 'slide';
    }
    if ((int) ($layout['type_id'] ?? 1) === 8) {
      return 'full';
    }
    return 'modal';
  }

  protected static function json($v): array
  {
    if (is_array($v)) {
      return $v;
    }
    $d = json_decode((string) $v, true);
    return is_array($d) ? $d : [];
  }

  /** modal | bar-top | bar-bottom | slide | corner | classic */
  protected static function kind(array $d, bool $classic): string
  {
    if ($classic) {
      return 'classic';
    }
    $pos = (string) ($d['popup_contaner_position'] ?? 'center');
    $w = (float) ($d['popup_width'] ?? 0);
    $unit = (string) ($d['popup_width_unit'] ?? 'percent');
    $wide = ($d['popup_width_select'] ?? 'manual') === 'manual' && in_array($unit, ['percent', '%', 'vw'], true) && $w >= 90;
    if ($wide && strpos($pos, 'top') === 0) {
      return 'bar-top';
    }
    if ($wide && strpos($pos, 'bottom') === 0) {
      return 'bar-bottom';
    }
    if (in_array($pos, ['bottom-left', 'bottom-right'], true)) {
      return 'slide';
    }
    if (in_array($pos, ['top-left', 'top-right', 'center-left', 'center-right'], true)) {
      return 'corner';
    }
    return 'modal';
  }

  protected static function kindLabel(string $kind, bool $classic): string
  {
    $labels = [
      'modal' => __('Popup', 'popup-by-supsystic'),
      'bar-top' => __('Top bar', 'popup-by-supsystic'),
      'bar-bottom' => __('Bottom bar', 'popup-by-supsystic'),
      'slide' => __('Slide-in', 'popup-by-supsystic'),
      'corner' => __('Side popup', 'popup-by-supsystic'),
      'full' => __('Full screen', 'popup-by-supsystic'),
    ];
    $label = $labels[$kind] ?? $labels['modal'];
    return $classic ? $label . ' · ' . __('Classic', 'popup-by-supsystic') : $label;
  }

  /** Colours of the small picture: the popup's own background, text, button and overlay */
  protected static function thumb(array $d, string $kind): array
  {
    $hex = static function ($v, string $else): string {
      $v = trim((string) $v);
      if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $v)) {
        return $v;
      }
      if (preg_match('/^rgba?\(\s*(\d+)[ ,]+(\d+)[ ,]+(\d+)/', $v, $m)) {
        return sprintf('#%02x%02x%02x', min(255, (int) $m[1]), min(255, (int) $m[2]), min(255, (int) $m[3]));
      }
      return $else;
    };
    return [
      'card' => $hex($d['popup_background'] ?? '', '#ffffff'),
      'text' => $hex($d['popup_font_color'] ?? '', '#1f2937'),
      'accent' => $hex($d['ces_theme_main'] ?? '', '#4f46e5'),
      'image' => ($d['popup_bg_type'] ?? '') === 'image' && !empty($d['popup_bg_image']) ? esc_url_raw((string) $d['popup_bg_image']) : '',
    ];
  }

  /** When & where as small badges: [icon, text, title] */
  protected static function badges(array $s): array
  {
    $out = [];
    $on = (string) ($s['show_on'] ?? 'page_load');
    $sec = static function ($v): string {
      $v = (float) $v;
      return $v >= 1000 ? round($v / 1000) . ' s' : ($v > 0 ? round($v) . ' s' : '0 s');
    };
    switch ($on) {
      case 'page_load':
        $out[] = ['clock', $sec($s['show_on_page_load_delay'] ?? 0), __('When the page loads', 'popup-by-supsystic')];
        break;
      case 'scroll_window':
        $out[] = ['sort', ((int) ($s['show_on_scroll_window_perc_scroll'] ?? 0)) . '%', __('After scrolling', 'popup-by-supsystic')];
        break;
      case 'on_exit':
        $out[] = ['external', __('Exit', 'popup-by-supsystic'), __('On exit intent', 'popup-by-supsystic')];
        break;
      case 'click_on_element':
      case 'click_on_page':
        $out[] = ['admin-links', __('Click', 'popup-by-supsystic'), __('On click', 'popup-by-supsystic')];
        break;
      case 'page_bottom':
        $out[] = ['arrow-down-alt', __('Bottom', 'popup-by-supsystic'), __('At the bottom of the page', 'popup-by-supsystic')];
        break;
      case 'after_inactive':
        $out[] = ['coffee', ((int) ($s['show_on_after_inactive_value'] ?? 0)) . ' s', __('After inactivity', 'popup-by-supsystic')];
        break;
      case 'build_in_page':
        $out[] = ['shortcode', __('In page', 'popup-by-supsystic'), __('Embedded in the page', 'popup-by-supsystic')];
        break;
      default:
        $out[] = ['controls-play', str_replace('_', ' ', $on), __('Trigger', 'popup-by-supsystic')];
    }
    // Where
    if (class_exists('PopupTargetingPpsgen')) {
      $r = PopupTargetingPpsgen::normalize($s);
    } else {
      $r = ['show_pages' => (string) ($s['show_pages'] ?? 'all'), 'show_targets' => (array) ($s['show_pages_list'] ?? []), 'hide_targets' => []];
    }
    if (($r['show_pages'] ?? 'all') === 'show_on_pages') {
      $n = count((array) ($r['show_targets'] ?? []));
      /* translators: %d: number of pages */
      $out[] = ['location', sprintf(_n('%d page', '%d pages', $n, 'popup-by-supsystic'), $n), __('Only on chosen pages', 'popup-by-supsystic')];
    } elseif (!empty($r['hide_targets'])) {
      $n = count((array) $r['hide_targets']);
      /* translators: %d: number of pages */
      $out[] = ['location', sprintf(__('All but %d', 'popup-by-supsystic'), $n), __('Everywhere except some pages', 'popup-by-supsystic')];
    } else {
      $out[] = ['location', __('All pages', 'popup-by-supsystic'), __('Everywhere', 'popup-by-supsystic')];
    }
    // Devices
    $devices = array_values(array_filter((array) ($s['hide_for_devices'] ?? [])));
    if ($devices) {
      $show = ($s['hide_for_devices_action'] ?? 'hide') === 'show';
      $all = ['mobile', 'tablet', 'desktop'];
      $list = $show ? array_intersect($all, $devices) : array_diff($all, $devices);
      $out[] = ['smartphone', implode(' · ', array_map('ucfirst', $list)), __('Devices', 'popup-by-supsystic')];
    }
    // Who
    $to = (string) ($s['show_to'] ?? 'everyone');
    if ($to === 'first_time_visit') {
      $out[] = ['groups', __('New visitors', 'popup-by-supsystic'), __('Who sees it', 'popup-by-supsystic')];
    } elseif ($to === 'until_make_action') {
      $out[] = ['groups', __('Until they act', 'popup-by-supsystic'), __('Who sees it', 'popup-by-supsystic')];
    }
    return $out;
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

  /** The small chart: an SVG polyline of 7 values */
  public static function spark(array $values, int $w = 140, int $h = 30): string
  {
    $values = array_values(array_map('intval', $values));
    $n = count($values);
    if ($n < 2) {
      return '';
    }
    $max = max(1, max($values));
    $pts = [];
    foreach ($values as $i => $v) {
      $x = round($i * ($w - 4) / ($n - 1) + 2, 1);
      $y = round($h - 3 - ($v / $max) * ($h - 8), 1);
      $pts[] = $x . ',' . $y;
    }
    return '<svg class="cesSpark" viewBox="0 0 ' . $w . ' ' . $h . '" width="' . $w . '" height="' . $h . '" aria-hidden="true"><polyline points="' . esc_attr(implode(' ', $pts)) . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/></svg>';
  }
}
