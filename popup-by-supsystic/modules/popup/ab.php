<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * Cd (CES 2.3.0) A/B tests of popups. A variant is a copy of the main popup (its own design and elements, kept Off so
 * it never shows by itself); the main popup's When & where, integrations and other settings decide where and when.
 * On the site each visitor is given the main popup or a variant (by the traffic split) and keeps it (cookie), and
 * counts go to the popup they saw. With "pick the winner" on, once every popup has enough views and one converts
 * clearly better (95% confidence), it takes all the traffic.
 * Stored in ppsgen_options (mod popup, group "ab"): the main popup's "config", each variant's "base". Popups moved
 * from Classic keep the Classic A/B (PRO classic/ab) and its statistics untouched.
 */
class CesAbPpsgen
{
  const MAX_VARIANTS = 3;
  const MIN_VIEWS = 300;
  // forms run the same tests (a form's variant is drawn wherever the form shows: pages and popups)
  const KINDS = ['popup' => 'ppsgen_popups', 'form' => 'ppsgen_forms'];

  /** @var array<string,int> kind:main id => variant drawn on this page (cookie written by the page) */
  protected static $drawn = [];

  private static function kind(string $kind): string
  {
    return isset(self::KINDS[$kind]) ? $kind : 'popup';
  }

  public static function available(): bool
  {
    return (bool) apply_filters('ppsgen_ab_available', function_exists('ppsgen_is_pro_license_active') && ppsgen_is_pro_license_active());
  }

  private static function opt(int $id, string $name, string $kind = 'popup')
  {
    global $wpdb;
    $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = %s AND mod_obj_id = %d AND option_group = 'ab' AND option_name = %s LIMIT 1", self::kind($kind), $id, $name));
    return $raw === null ? null : json_decode((string) $raw, true);
  }

  private static function setOpt(int $id, string $name, $value, string $kind = 'popup'): void
  {
    global $wpdb;
    $table = $wpdb->prefix . 'ppsgen_options';
    $mod = self::kind($kind);
    $now = current_time('mysql');
    $json = (string) wp_json_encode($value);
    $exists = $wpdb->get_var($wpdb->prepare("SELECT option_id FROM {$table} WHERE mod_slug = %s AND mod_obj_id = %d AND option_group = 'ab' AND option_name = %s LIMIT 1", $mod, $id, $name));
    if ($value === null) {
      $wpdb->delete($table, ['mod_slug' => $mod, 'mod_obj_id' => $id, 'option_group' => 'ab', 'option_name' => $name]);
    } elseif ($exists) {
      $wpdb->update($table, ['option_value' => $json, 'date_edited' => $now], ['option_id' => (int) $exists]);
    } else {
      $wpdb->insert($table, ['mod_slug' => $mod, 'mod_obj_id' => $id, 'option_group' => 'ab', 'option_name' => $name, 'option_value' => $json, 'date_created' => $now, 'date_edited' => $now]);
    }
  }

  /** Cards already on the page over the Stats: ["form12" => true]; the templates (CES PRO's too) do not print them again */
  public static $shown = [];

  /** Is there a test to look at: variants of this one, or it is a variant itself */
  public static function active(int $id, string $kind = 'popup'): bool
  {
    return self::baseOf($id, $kind) > 0 || (bool) self::config($id, $kind)['variants'];
  }

  public static function config(int $baseId, string $kind = 'popup'): array
  {
    $c = self::opt($baseId, 'config', $kind);
    $c = is_array($c) ? $c : [];
    $c['on'] = !empty($c['on']) ? 1 : 0;
    $c['auto'] = !empty($c['auto']) ? 1 : 0;
    $c['winner'] = (int) ($c['winner'] ?? 0);
    $c['variants'] = array_values(array_filter(array_map('intval', (array) ($c['variants'] ?? []))));
    $c['weights'] = is_array($c['weights'] ?? null) ? array_map('intval', $c['weights']) : [];
    $c['min'] = max(50, (int) ($c['min'] ?? self::MIN_VIEWS));
    return $c;
  }

  public static function saveConfig(int $baseId, array $c, string $kind = 'popup'): void
  {
    self::setOpt($baseId, 'config', $c, $kind);
  }

  public static function baseOf(int $id, string $kind = 'popup'): int
  {
    return (int) self::opt($id, 'base', $kind);
  }

  public static function setBase(int $variantId, int $baseId, string $kind = 'popup'): void
  {
    self::setOpt($variantId, 'base', $baseId ?: null, $kind);
  }

  // the main popup and its variants that still exist
  public static function pool(int $baseId, array $c, string $kind = 'popup'): array
  {
    global $wpdb;
    $ids = array_merge([$baseId], $c['variants']);
    $found = array_map('intval', (array) $wpdb->get_col('SELECT id FROM ' . $wpdb->prefix . self::KINDS[self::kind($kind)] . ' WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')'));
    return array_values(array_filter($ids, static function ($id) use ($found) {
      return in_array($id, $found, true);
    }));
  }

  /**
   * The popup a visitor sees in place of the main popup (the main popup itself when no test runs).
   * Kept per visitor in the cookie ppsgen_ab_<main id>; a new visitor is drawn by the split.
   */
  public static function pick(int $baseId, string $kind = 'popup'): int
  {
    $kind = self::kind($kind);
    $slot = $kind . ':' . $baseId;
    if (isset(self::$drawn[$slot])) {
      return self::$drawn[$slot];
    }
    $c = self::config($baseId, $kind);
    if (!$c['on'] || !$c['variants'] || !self::available()) {
      return $baseId;
    }
    $pool = self::pool($baseId, $c, $kind);
    if (count($pool) < 2) {
      return $baseId;
    }
    if ($c['winner'] && in_array($c['winner'], $pool, true)) {
      return self::$drawn[$slot] = $c['winner'];
    }
    $cookie = 'ppsgen_ab_' . ($kind === 'form' ? 'f' : '') . $baseId;
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read as an int and checked against the pool
    $kept = isset($_COOKIE[$cookie]) ? (int) wp_unslash($_COOKIE[$cookie]) : 0;
    if ($kept && in_array($kept, $pool, true)) {
      return self::$drawn[$slot] = $kept;
    }
    $total = 0;
    foreach ($pool as $id) {
      $total += max(0, (int) ($c['weights'][$id] ?? 100));
    }
    $roll = $total > 0 ? wp_rand(1, $total) : 1;
    $chosen = $pool[0];
    foreach ($pool as $id) {
      $roll -= max(0, (int) ($c['weights'][$id] ?? 100));
      if ($roll <= 0) {
        $chosen = $id;
        break;
      }
    }
    self::$drawn[$slot] = $chosen;
    // the page is already being sent: the visitor's browser keeps the choice
    $js = 'document.cookie="' . $cookie . '=' . $chosen . ';path=/;max-age=7776000;SameSite=Lax";';
    $handle = $kind === 'form' ? 'ppsgen-frontend-forms' : 'ppsgen-frontend-popups';
    if (wp_script_is($handle, 'registered')) {
      wp_add_inline_script($handle, $js, 'before');
    } else {
      add_action('wp_footer', static function () use ($js) {
        echo '<script>' . $js . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ids only
      }, 99);
    }
    return $chosen;
  }

  /** What the winner is chosen by: the goal of the main popup ("any" = any action, as before CES 2.3.2); a form: its sends */
  public static function goal(int $baseId, string $kind = 'popup'): string
  {
    return $kind === 'form' ? CesGoalPpsgen::ANY : CesGoalPpsgen::of($baseId);
  }

  /**
   * Views, actions, form sends and conversion of one popup or form (the same counts as its Stats / Submissions tab). By a
   * goal: the people who reached it and who saw the popup since goals are counted, the same days for both.
   */
  public static function stats(int $id, string $kind = 'popup', string $goal = 'any'): array
  {
    global $wpdb;
    if ($kind !== 'form' && $goal !== CesGoalPpsgen::ANY) {
      $all = CesStatsPpsgen::totals('p', [$id])[$id];
      $n = CesGoalPpsgen::counts($id, $goal);
      return ['views' => $all['views'], 'unique' => $n['seen'], 'submits' => $all['sends'], 'acted' => min($n['done'], $n['seen']), 'conv' => $n['seen'] > 0 ? min(1, $n['done'] / $n['seen']) : 0.0, 'base' => $n['seen']];
    }
    $mod = self::kind($kind);
    $get = static function ($name) use ($wpdb, $id, $mod) {
      return (string) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = %s AND mod_obj_id = %d AND option_group = 'stats' AND option_name = %s LIMIT 1", $mod, $id, $name));
    };
    if ($mod === 'form') {
      $views = (int) trim($get('form_view'), '"');
      $sent = (int) trim($get('submit_success'), '"');
      return ['views' => $views, 'unique' => $views, 'submits' => $sent, 'acted' => $sent, 'conv' => $views > 0 ? $sent / $views : 0.0, 'base' => $views];
    }
    $views = (int) trim($get('total_views'), '"');
    $unique = (int) trim($get('unique_views'), '"');
    $row = (array) $wpdb->get_row($wpdb->prepare("SELECT SUM(CASE WHEN action_type = 'submit' THEN 1 ELSE 0 END) AS submits, SUM(CASE WHEN action_type = 'submit' OR is_bounce = 0 THEN 1 ELSE 0 END) AS acted FROM {$wpdb->prefix}ppsgen_popup_submits WHERE popup_id = %d", $id) . CesStatsPpsgen::oldLogSql(), ARRAY_A);
    // since CES 2.3.2: people who acted, as unique = people who saw it
    $now = CesStatsPpsgen::totals('p', [$id])[$id];
    $base = $unique ?: $views;
    // never more than the people it is measured against (a z-test needs a share)
    $acted = min((int) ($row['acted'] ?? 0) + $now['actors'], $base);
    return ['views' => $views, 'unique' => $unique, 'submits' => (int) ($row['submits'] ?? 0) + $now['sends'], 'acted' => $acted, 'conv' => $base > 0 ? $acted / $base : 0.0, 'base' => $base];
  }

  /**
   * The winner by conversion: every popup has min views, and the best beats each other one at 95% (two-proportion
   * z-test). Returns its id or 0.
   */
  public static function winner(int $baseId, array $c, string $kind = 'popup'): int
  {
    $pool = self::pool($baseId, $c, $kind);
    if (count($pool) < 2) {
      return 0;
    }
    $s = [];
    $goal = self::goal($baseId, $kind);
    foreach ($pool as $id) {
      $s[$id] = self::stats($id, $kind, $goal);
      if ($s[$id]['base'] < $c['min']) {
        return 0;
      }
    }
    uasort($s, static function ($a, $b) {
      return $b['conv'] <=> $a['conv'];
    });
    $bestId = (int) array_key_first($s);
    $best = $s[$bestId];
    foreach ($s as $id => $o) {
      if ($id === $bestId) {
        continue;
      }
      $p = ($best['acted'] + $o['acted']) / ($best['base'] + $o['base']);
      $se = sqrt(max(1e-12, $p * (1 - $p) * (1 / $best['base'] + 1 / $o['base'])));
      if (($best['conv'] - $o['conv']) / $se < 1.96) {
        return 0;
      }
    }
    return $bestId;
  }

  // "pick the winner" on: checked when the Stats tab opens and daily
  public static function decide(int $baseId, string $kind = 'popup'): int
  {
    $c = self::config($baseId, $kind);
    if (!$c['on'] || !$c['auto'] || $c['winner']) {
      return $c['winner'];
    }
    $w = self::winner($baseId, $c, $kind);
    if ($w) {
      $c['winner'] = $w;
      $c['decided'] = current_time('mysql');
      self::saveConfig($baseId, $c, $kind);
      CesStatsPpsgen::mark($kind === 'form' ? 'f' : 'p', $baseId, 'abend');
    }
    return $w;
  }

  public static function decideAll(): void
  {
    global $wpdb;
    foreach (array_keys(self::KINDS) as $kind) {
      $ids = (array) $wpdb->get_col($wpdb->prepare("SELECT mod_obj_id FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = %s AND option_group = 'ab' AND option_name = 'config'", $kind));
      foreach (array_map('intval', $ids) as $id) {
        self::decide($id, $kind);
      }
    }
  }

  // a form variant (kept Off) takes sends while its test runs and its main form is on
  public static function liveVariant(int $id, string $kind = 'form'): bool
  {
    global $wpdb;
    $base = self::baseOf($id, $kind);
    if (!$base || !self::available()) {
      return false;
    }
    $c = self::config($base, $kind);
    if (!$c['on'] || !in_array($id, $c['variants'], true)) {
      return false;
    }
    return (bool) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . $wpdb->prefix . self::KINDS[self::kind($kind)] . ' WHERE id = %d AND active = 1', $base));
  }

  /**
   * The A/B card's requests (popup and form controllers): add a variant, save the switch / split / auto pick, give
   * all the traffic to one, take a variant out. $model is the popup or form model (duplicatePopup / duplicateForm).
   */
  public static function ajax(string $kind, string $op, $model): void
  {
    global $wpdb;
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $kind = self::kind($kind);
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above
    $id = isset($_POST['obj_id']) ? absint(wp_unslash($_POST['obj_id'])) : 0;
    $table = $wpdb->prefix . self::KINDS[$kind];
    $row = $id ? $wpdb->get_row($wpdb->prepare("SELECT id, name FROM {$table} WHERE id = %d", $id), ARRAY_A) : null;
    if (!$row) {
      wp_send_json_error(['message' => __('Not found.', 'popup-by-supsystic')]);
    }
    if (!self::available()) {
      wp_send_json_error(['message' => __('A/B tests come with CES PRO.', 'popup-by-supsystic'), 'pro' => 1]);
    }
    if (self::baseOf($id, $kind)) {
      wp_send_json_error(['message' => __('This is a variant: open the test from its main one.', 'popup-by-supsystic')]);
    }
    $c = self::config($id, $kind);
    if ($op === 'add') {
      if (count($c['variants']) >= self::MAX_VARIANTS) {
        wp_send_json_error(['message' => __('Up to 3 variants.', 'popup-by-supsystic')]);
      }
      $new = (int) ($kind === 'form' ? $model->duplicateForm($id) : $model->duplicatePopup($id));
      if (!$new) {
        wp_send_json_error(['message' => __('The variant could not be made.', 'popup-by-supsystic')]);
      }
      $letter = chr(ord('B') + count($c['variants']));
      $wpdb->update($table, ['active' => 0, 'name' => sprintf(__('%1$s — variant %2$s', 'popup-by-supsystic'), (string) $row['name'], $letter)], ['id' => $new]);
      self::setBase($new, $id, $kind);
      // a new test goes by the goal of the popup; one from before the goals stays as it is
      if (!$c['variants']) {
        $c['by_goal'] = 1;
      }
      $c['variants'][] = $new;
      $c['on'] = 1;
      $c['winner'] = 0;
      self::saveConfig($id, $c, $kind);
      CesStatsPpsgen::mark($kind === 'form' ? 'f' : 'p', $id, 'ab');
      wp_send_json_success(['variant' => $new, 'edit' => admin_url('admin.php?page=ppsgen&tab=' . ($kind === 'form' ? 'form_edit' : 'popup_edit') . '&id=' . $new)]);
    }
    if ($op === 'save') {
      $wasOn = $c['on'];
      $c['on'] = isset($_POST['on']) && (string) wp_unslash($_POST['on']) === '1' ? 1 : 0;
      if ($c['on'] !== $wasOn && $c['variants'] && !$c['winner']) {
        CesStatsPpsgen::mark($kind === 'form' ? 'f' : 'p', $id, $c['on'] ? 'ab' : 'abend');
      }
      $c['auto'] = isset($_POST['auto']) && (string) wp_unslash($_POST['auto']) === '1' ? 1 : 0;
      // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ints only
      $weights = isset($_POST['weights']) && is_array($_POST['weights']) ? array_map('intval', wp_unslash($_POST['weights'])) : [];
      $c['weights'] = [];
      foreach (self::pool($id, $c, $kind) as $pid) {
        $c['weights'][$pid] = max(0, min(100, (int) ($weights[$pid] ?? 100)));
      }
      self::saveConfig($id, $c, $kind);
      if ($c['on'] && $c['auto'] && !wp_next_scheduled('ppsgen_ab_daily')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'ppsgen_ab_daily');
      }
      wp_send_json_success(['message' => __('A/B test saved.', 'popup-by-supsystic')]);
    }
    if ($op === 'winner') {
      $w = isset($_POST['winner']) ? absint(wp_unslash($_POST['winner'])) : 0;
      $was = $c['winner'];
      $c['winner'] = in_array($w, self::pool($id, $c, $kind), true) ? $w : 0;
      self::saveConfig($id, $c, $kind);
      if ($c['on'] && !$was !== !$c['winner']) {
        CesStatsPpsgen::mark($kind === 'form' ? 'f' : 'p', $id, $c['winner'] ? 'abend' : 'ab');
      }
      wp_send_json_success();
    }
    if ($op === 'remove') {
      $v = isset($_POST['variant']) ? absint(wp_unslash($_POST['variant'])) : 0;
      $c['variants'] = array_values(array_diff($c['variants'], [$v]));
      unset($c['weights'][$v]);
      if ($c['winner'] === $v) {
        $c['winner'] = 0;
      }
      if (!$c['variants']) {
        if ($c['on'] && !$c['winner']) {
          CesStatsPpsgen::mark($kind === 'form' ? 'f' : 'p', $id, 'abend');
        }
        $c['on'] = 0;
      }
      self::saveConfig($id, $c, $kind);
      self::setBase($v, 0, $kind);
      wp_send_json_success();
    }
    // phpcs:enable
    wp_send_json_error();
  }
}
