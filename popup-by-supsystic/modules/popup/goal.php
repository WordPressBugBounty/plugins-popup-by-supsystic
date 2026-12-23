<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.2: the goal of a popup: what its owner wants from it. The "Acted" card of its Stats shows the people who reached
 * it, and the winner of its A/B test is chosen by it. any = any action (as before 2.3.2), submit = its form is sent, click =
 * a click on a button or link, copy = a promo code copied, sale = an order ("Count sales" on).
 *
 * Until the owner picks one (kept in ppsgen_options, not a part of the look): a popup with a form wants it sent, the others
 * any action. A test that was there before the goals stays on any action until then. A variant has the goal of its main popup.
 *
 * Counted by CesStatsPpsgen: dim "g:submit", "g:click", "g:copy", people by the days since the browser did the same before.
 */
final class CesGoalPpsgen
{
  const ANY = 'any';
  /** The goals the browser counts, and the kinds of actions (CesStatsPpsgen::KINDS) that reach them */
  const KINDS = ['submit' => ['submit'], 'click' => ['click', 'phone', 'email', 'social'], 'copy' => ['copy']];

  public static function register(): void
  {
    add_action('ppsgen_popup_deleted', static function ($id) {
      self::keep((int) $id, '');
    });
  }

  /** The goal an action reaches, '' = none of its own */
  public static function reached(string $kind): string
  {
    foreach (self::KINDS as $goal => $kinds) {
      if (in_array($kind, $kinds, true)) {
        return $goal;
      }
    }
    return '';
  }

  public static function label(string $goal): string
  {
    $all = [
      'any' => __('Any action', 'popup-by-supsystic'),
      'submit' => __('Form sent', 'popup-by-supsystic'),
      'click' => _x('Click', 'the goal of a popup', 'popup-by-supsystic'),
      'copy' => __('Code copied', 'popup-by-supsystic'),
      'sale' => _x('Sale', 'the goal of a popup: an order', 'popup-by-supsystic'),
    ];
    return $all[$goal] ?? $all[self::ANY];
  }

  private static function main(int $popupId): int
  {
    require_once __DIR__ . '/ab.php';
    return CesAbPpsgen::baseOf($popupId) ?: $popupId;
  }

  /** What people can do in this popup, "any" first */
  public static function options(int $popupId): array
  {
    static $found = [];
    $id = self::main($popupId);
    if (isset($found[$id])) {
      return $found[$id];
    }
    global $wpdb;
    $kinds = CesStatsPpsgen::by('p', $id, 'kind');
    $seen = static function (string $goal) use ($kinds): bool {
      return (bool) array_intersect(self::KINDS[$goal], array_keys($kinds));
    };
    $fields = (array) $wpdb->get_results($wpdb->prepare("SELECT type, settings FROM {$wpdb->prefix}ppsgen_popup_fields WHERE popup_id = %d", $id), ARRAY_A);
    $html = implode(' ', array_column($fields, 'settings'));
    $out = [self::ANY];
    if (FramePpsgen::getInstance()->getModule('popup')->getModel()->getPopupFormIds($id)) {
      $out[] = 'submit';
    }
    if ($seen('click') || in_array('button', array_column($fields, 'type'), true) || preg_match('/<a[\s\\\\]|<button/i', $html)) {
      $out[] = 'click';
    }
    if ($seen('copy') || stripos($html, 'copy') !== false) {
      $out[] = 'copy';
    }
    if (CesSalesPpsgen::on()) {
      $out[] = 'sale';
    }
    return $found[$id] = $out;
  }

  public static function of(int $popupId): string
  {
    $id = self::main($popupId);
    $options = self::options($id);
    $own = self::kept($id);
    if ($own !== '' && in_array($own, $options, true)) {
      return $own;
    }
    $test = CesAbPpsgen::config($id);
    if ($test['variants'] && empty($test['by_goal'])) {
      return self::ANY;
    }
    return in_array('submit', $options, true) ? 'submit' : self::ANY;
  }

  public static function set(int $popupId, string $goal): void
  {
    $id = self::main($popupId);
    if (in_array($goal, self::options($id), true)) {
      self::keep($id, $goal);
    }
  }

  private static function kept(int $id): string
  {
    global $wpdb;
    return (string) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'popup' AND mod_obj_id = %d AND option_group = 'goal' AND option_name = 'goal' LIMIT 1", $id));
  }

  private static function keep(int $id, string $goal): void
  {
    global $wpdb;
    $row = ['mod_slug' => 'popup', 'mod_obj_id' => $id, 'option_group' => 'goal', 'option_name' => 'goal'];
    $wpdb->delete($wpdb->prefix . 'ppsgen_options', $row);
    if ($goal !== '') {
      $now = current_time('mysql');
      $wpdb->insert($wpdb->prefix . 'ppsgen_options', $row + ['option_value' => $goal, 'date_created' => $now, 'date_edited' => $now]);
    }
  }

  /**
   * Who reached the goal and who saw the popup in the same days: ['done', 'seen', 'since' => the first day counted when it is
   * later than $from, else '']. From '' = all time since this is counted; a sale = an order, so one person may have several.
   */
  public static function counts(int $popupId, string $goal, string $from = '', string $to = ''): array
  {
    $first = substr(CesStatsPpsgen::since(), 0, 10);
    $late = $first !== '' && $from < $first;
    $start = $late ? '' : $from;
    $to = $to ?: current_time('Y-m-d');
    $seen = $start === '' ? CesStatsPpsgen::totals('p', [$popupId], '', $to)[$popupId]['people'] : CesStatsPpsgen::people('p', [$popupId], $start, $to)[$popupId]['seen'];
    if ($goal === 'sale') {
      require_once PPSGEN_PLUGIN_DIR . 'modules/eca/revenue.php';
      $done = (int) CesRevenuePpsgen::forPopup($popupId, $start ?: $first, $to)['orders'];
    } else {
      $done = CesStatsPpsgen::reached($popupId, $goal, $start, $to);
    }
    return ['done' => $done, 'seen' => $seen, 'since' => $late ? $first : ''];
  }
}
