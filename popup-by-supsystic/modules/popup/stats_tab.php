<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.2: the Stats of a popup ('p') and of a form ('f'), with and without CES PRO: people, actions, new contacts and
 * sales of a period next to the period before it, what to do next, views and actions by day, what people did, where it
 * works, from the form to a sale. The numbers are put together here (data()), public/assets/js/ppsgen.backend.stats.js
 * draws them; the period is changed without a reload. Counted by CesStatsPpsgen since 2.3.2, before it the popup's log and
 * the views by day (since 2.3.0).
 */
final class CesStatsTabPpsgen
{
  const PERIODS = [7, 30, 90, 0];
  /** Views (and starts of a form, copied codes) before CES says anything about them */
  const ENOUGH = 100;
  const FEW = 30;
  /** People who left a form before CES says where */
  const LEFT = 10;
  const LOG_PAGE = 20;

  private static function frame()
  {
    return class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
  }

  private static function model(string $kind)
  {
    $module = self::frame() ? self::frame()->getModule($kind === 'f' ? 'form' : 'popup') : null;
    return $module ? $module->getModel() : null;
  }

  private static function row(string $kind, int $id): array
  {
    global $wpdb;
    $table = $wpdb->prefix . ($kind === 'f' ? 'ppsgen_forms' : 'ppsgen_popups');
    return $id > 0 ? (array) $wpdb->get_row($wpdb->prepare("SELECT id, name, active, created_at FROM {$table} WHERE id = %d", $id), ARRAY_A) : []; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
  }

  private static function num($n, int $decimals = 0): string
  {
    return number_format_i18n((float) $n, $decimals);
  }

  /** "5.5%"; '' when there is nothing to divide by */
  public static function pct(float $part, float $of): string
  {
    return $of > 0 ? self::num(min(100, $part / $of * 100), 1) . '%' : '';
  }

  private static function day(string $date, string $format = 'j M'): string
  {
    return (string) wp_date($format, (new DateTimeImmutable($date, wp_timezone()))->getTimestamp());
  }

  // ---- the tab --------------------------------------------------------------------------------------------------------

  public static function html(string $kind, int $id): string
  {
    $data = self::data($kind, $id, 30);
    if (!$data) {
      return '';
    }
    self::assets();
    wp_localize_script('ppsgen-backend-stats', 'cesStatsData', ['data' => $data, 't' => self::strings($kind), 'ai' => admin_url('admin.php?page=ppsgen&tab=ai_connectors')]);
    return '<div class="cesStats" data-kind="' . esc_attr($kind) . '" data-id="' . $id . '"></div>';
  }

  /** The script and the styles that draw the Stats of popups, forms and emails */
  public static function assets(): void
  {
    $ver = static function (string $file): string {
      return PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . $file);
    };
    wp_enqueue_style('ppsgen-backend-stats', PPSGEN_PLUGIN_URL . 'public/assets/css/ppsgen.backend.stats.css', [], $ver('public/assets/css/ppsgen.backend.stats.css'));
    wp_enqueue_script('ppsgen-backend-stats', PPSGEN_PLUGIN_URL . 'public/assets/js/ppsgen.backend.stats.js', ['jquery'], $ver('public/assets/js/ppsgen.backend.stats.js'), ['in_footer' => true]);
  }

  public static function strings(string $kind): array
  {
    $form = $kind === 'f';
    return [
      'p7' => __('7 days', 'popup-by-supsystic'),
      'p30' => __('30 days', 'popup-by-supsystic'),
      'p90' => __('90 days', 'popup-by-supsystic'),
      'p0' => __('All time', 'popup-by-supsystic'),
      'period' => __('Period', 'popup-by-supsystic'),
      'people' => __('People who saw it', 'popup-by-supsystic'),
      'acted' => $form ? __('Sent it', 'popup-by-supsystic') : __('Acted', 'popup-by-supsystic'),
      'goal' => __('The goal of this popup', 'popup-by-supsystic'),
      'contacts' => __('New contacts', 'popup-by-supsystic'),
      'sales' => __('Sales', 'popup-by-supsystic'),
      'salesOn' => __('Count sales', 'popup-by-supsystic'),
      'salesMore' => __('Count orders after a click too', 'popup-by-supsystic'),
      'salesOff' => $form ? __('Stop counting sales', 'popup-by-supsystic') : __('Stop counting clicks', 'popup-by-supsystic'),
      'salesNote' => $form
        ? __('Records the orders of your shop: one made within 30 days after a person sent the form is its sale. Clicks in popups are counted too, with a 7-day cookie.', 'popup-by-supsystic')
        : __('Records your orders and sets a 7-day cookie after a click in a popup.', 'popup-by-supsystic'),
      'next' => __('What to do next', 'popup-by-supsystic'),
      'ask' => __('Ask AI what to improve', 'popup-by-supsystic'),
      'byDay' => __('By day', 'popup-by-supsystic'),
      'byWeek' => __('By week', 'popup-by-supsystic'),
      'byMonth' => __('By month', 'popup-by-supsystic'),
      'views' => __('Views', 'popup-by-supsystic'),
      'actions' => $form ? __('Sent', 'popup-by-supsystic') : __('Actions', 'popup-by-supsystic'),
      'marks' => [
        'on' => __('Switched on', 'popup-by-supsystic'),
        'off' => __('Switched off', 'popup-by-supsystic'),
        'edit' => __('Edited', 'popup-by-supsystic'),
        'ab' => __('A/B test started', 'popup-by-supsystic'),
        'abend' => __('A/B test ended', 'popup-by-supsystic'),
      ],
      'did' => __('What people did', 'popup-by-supsystic'),
      'nothing' => __('Nothing in this period yet', 'popup-by-supsystic'),
      'where' => __('Where it works', 'popup-by-supsystic'),
      'tabs' => [
        'page' => __('Pages', 'popup-by-supsystic'),
        'device' => __('Devices', 'popup-by-supsystic'),
        'source' => __('Came from', 'popup-by-supsystic'),
        'country' => __('Countries', 'popup-by-supsystic'),
      ],
      'names' => [
        'page' => __('Page', 'popup-by-supsystic'),
        'device' => __('Device', 'popup-by-supsystic'),
        'source' => __('Source', 'popup-by-supsystic'),
        'country' => __('Country', 'popup-by-supsystic'),
      ],
      'shown' => __('Shown', 'popup-by-supsystic'),
      'rate' => __('Rate', 'popup-by-supsystic'),
      'whereNote' => $form ? __('Counted per visit: one person may see the form on several pages.', 'popup-by-supsystic') : __('Counted per showing: one person may see the popup on several pages.', 'popup-by-supsystic'),
      'all' => __('Show all', 'popup-by-supsystic'),
      'path' => __('From the form to a sale', 'popup-by-supsystic'),
      'own' => __('Your own visits and bots are not counted.', 'popup-by-supsystic'),
      'csv' => __('Export CSV', 'popup-by-supsystic'),
      /* translators: %s: a number */
      'log' => __('All actions (%s)', 'popup-by-supsystic'),
      'reset' => __('Reset Stats', 'popup-by-supsystic'),
      'delete' => __('Delete Entry', 'popup-by-supsystic'),
      'deleteAsk' => __('Delete this entry?', 'popup-by-supsystic'),
      'error' => __('Something went wrong. Reload the page and try again.', 'popup-by-supsystic'),
    ];
  }

  // ---- the numbers ----------------------------------------------------------------------------------------------------

  /** Everything the tab shows for a period (days; 0 = all time), ready to print */
  public static function data(string $kind, int $id, int $period): array
  {
    $row = self::row($kind, $id);
    $model = self::model($kind);
    if (!$row || !$model) {
      return [];
    }
    $period = in_array($period, self::PERIODS, true) ? $period : 30;
    $today = current_datetime()->setTime(0, 0);
    $to = $today->format('Y-m-d');
    $from = $period ? $today->modify('-' . ($period - 1) . ' day')->format('Y-m-d') : '';
    $since = substr(CesStatsPpsgen::since(), 0, 10);
    $days = self::days($kind, $id, $from, $to);
    $now = self::numbers($kind, $id, $from, $to, $days);
    $new = CesStatsPpsgen::totals($kind, [$id], $from, $to)[$id];
    $by = ['page' => CesStatsPpsgen::by($kind, $id, 'page', $from, $to, 200), 'device' => CesStatsPpsgen::by($kind, $id, 'device', $from, $to)];

    $out = [
      'kind' => $kind,
      'id' => $id,
      'period' => $period,
      'name' => (string) $row['name'] !== '' ? (string) $row['name'] : __('Untitled', 'popup-by-supsystic'),
      'range' => $days ? self::day((string) array_key_first($days)) . ' – ' . self::day($to) : '',
    ];
    // nothing at all yet: why, and where to look
    if (!$now['ever']) {
      return $out + ['empty' => self::emptyText($kind, (int) $row['active'])];
    }

    // the same length of time before it, when everything was counted then too
    $prev = null;
    if ($period) {
      $prevFrom = $today->modify('-' . (2 * $period - 1) . ' day')->format('Y-m-d');
      $prevTo = $today->modify("-{$period} day")->format('Y-m-d');
      if ($since !== '' && $prevFrom >= $since && substr((string) $row['created_at'], 0, 10) <= $prevFrom) {
        $prev = self::numbers($kind, $id, $prevFrom, $prevTo, self::days($kind, $id, $prevFrom, $prevTo));
      }
    }
    /* translators: %d: a number of days */
    $out['compared'] = $prev ? sprintf(_n('Compared with the day before', 'Compared with the %d days before', $period, 'popup-by-supsystic'), $period) : '';
    $out['cards'] = self::cards($kind, $id, $now, $prev, $from, $to);
    $out['rating'] = self::rating($kind, $id, $period);
    $left = self::left($kind, $id, $from, $to);
    $out['tips'] = self::tips($kind, $id, $new, $by, $days, (int) $row['active'], $left);
    $need = self::ENOUGH - $new['views'];
    if (!$out['tips'] && $need > 0) {
      /* translators: %s: a number of views */
      $out['early'] = sprintf(_n('Too early for advice: %s more view is needed.', 'Too early for advice: %s more views are needed.', $need, 'popup-by-supsystic'), self::num($need));
    }
    $out['ask'] = self::question($kind, $id, $out['name'], $period);

    // by day
    $marks = CesStatsPpsgen::marks($kind, $id, $from, $to);
    $out['days'] = [];
    foreach ($days as $day => $n) {
      $out['days'][] = [$day, self::day($day), $n['views'], $n['acts'], $marks[$day] ?? []];
    }
    $out['months'] = [];
    foreach (array_unique(array_map(static function ($d) {
      return substr($d, 0, 7);
    }, array_keys($days))) as $month) {
      $out['months'][$month] = self::day($month . '-01', 'M Y');
    }
    $out['sums'] = [self::num(array_sum(array_column($days, 'views'))), self::num(array_sum(array_column($days, 'acts')))];
    $undated = $period ? 0 : $now['views'] - array_sum(array_column($days, 'views'));
    /* translators: %s: a number of views */
    $out['undated'] = $undated > 0 ? sprintf(_n('%s older view has no date.', '%s older views have no date.', $undated, 'popup-by-supsystic'), self::num($undated)) : '';

    $out['edited'] = self::edited($kind, $id, (string) $row['created_at']);
    $out['did'] = self::did($kind, $id, $from, $to, $new['starts']);
    $out['where'] = self::where($kind, $id, $from, $to, $by);
    $out['path'] = self::path($kind, $id, $now, $new, $out['cards']);
    if ($left) {
      /* translators: %s: a number of people */
      $out['left'] = ['title' => sprintf(_n('Started and left: %s', 'Started and left: %s', $left['n'], 'popup-by-supsystic'), self::num($left['n'])), 'rows' => $left['rows']];
    }
    $out['log'] = $kind === 'p' ? self::logCount($id) : 0;
    if ($since !== '' && ($from === '' || $from < $since) && substr((string) $row['created_at'], 0, 10) < $since) {
      /* translators: %s: a date */
      $out['note'] = sprintf(__('Pages, devices, sources and people of a period are counted since %s. What came before is in the totals and the chart.', 'popup-by-supsystic'), self::day($since, (string) get_option('date_format')));
    }
    return $out;
  }

  /** [day => views, uniq, acts (actions and sends), sends] from..to without gaps; from '' = since the first day known */
  private static function days(string $kind, int $id, string $from, string $to): array
  {
    global $wpdb;
    $days = [];
    $add = static function (string $day, array $n) use (&$days): void {
      $days[$day] = $days[$day] ?? ['views' => 0, 'uniq' => 0, 'acts' => 0, 'sends' => 0];
      foreach ($n as $k => $v) {
        $days[$day][$k] += (int) $v;
      }
    };
    if ($kind === 'p') {
      $daily = $wpdb->prefix . 'ppsgen_popup_daily';
      if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($daily))) === $daily) {
        $live = ClassicLayoutStatsPpsgen::withoutResetSql([$id]);
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT stat_date, SUM(total) AS views, SUM(uniq) AS uniq FROM {$daily} WHERE popup_id = %d AND event_code IN ('show', 'ces_show') AND stat_date >= %s AND stat_date <= %s {$live} GROUP BY stat_date", $id, $from ?: '1970-01-01', $to), ARRAY_A) as $r) {
          $add((string) $r['stat_date'], ['views' => $r['views'], 'uniq' => $r['uniq']]);
        }
      }
      $rows = $wpdb->get_results($wpdb->prepare("SELECT DATE(created_at) AS d, COUNT(*) AS acts, SUM(action_type = 'submit') AS sends FROM {$wpdb->prefix}ppsgen_popup_submits WHERE popup_id = %d AND created_at >= %s AND created_at <= %s", $id, ($from ?: '1970-01-01') . ' 00:00:00', $to . ' 23:59:59') . CesStatsPpsgen::oldLogSql() . ' GROUP BY d', ARRAY_A);
    } else {
      // the entries from before the day counters
      $rows = $wpdb->get_results($wpdb->prepare("SELECT DATE(created_date) AS d, COUNT(*) AS acts, COUNT(*) AS sends FROM {$wpdb->prefix}ppsgen_form_submits WHERE form_id = %d AND created_date >= %s AND created_date <= %s AND created_date < %s GROUP BY d", $id, ($from ?: '1970-01-01') . ' 00:00:00', $to . ' 23:59:59', CesStatsPpsgen::since() ?: '2100-01-01'), ARRAY_A);
    }
    foreach ((array) $rows as $r) {
      $add((string) $r['d'], ['acts' => $r['acts'], 'sends' => $r['sends']]);
    }
    foreach (CesStatsPpsgen::days($kind, [$id], $from, $to)[$id] as $day => $n) {
      $add($day, ['views' => $n['views'], 'acts' => $n['acts'] + $n['sends'], 'sends' => $n['sends']]);
    }
    ksort($days);
    $start = new DateTimeImmutable($from ?: ((string) array_key_first($days) ?: $to), wp_timezone());
    $end = new DateTimeImmutable($to, wp_timezone());
    // the chart of a young popup still has a month under it
    if ($from === '' && $start > $end->modify('-29 day')) {
      $start = $end->modify('-29 day');
    }
    $all = [];
    for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
      $key = $d->format('Y-m-d');
      $all[$key] = $days[$key] ?? ['views' => 0, 'uniq' => 0, 'acts' => 0, 'sends' => 0];
    }
    return $all;
  }

  /** The numbers of the cards: people, who of them acted, views; ever = anything was counted in its life */
  private static function numbers(string $kind, int $id, string $from, string $to, array $days): array
  {
    $since = substr(CesStatsPpsgen::since(), 0, 10);
    $model = self::model($kind);
    if ($kind === 'p') {
      $sum = $model->getPopupStatsSummaryByIds([$id])[$id];
      $ever = $sum['total_views'] + $sum['actions'] + $sum['form_submits'] > 0;
      if ($from === '') {
        return ['ever' => $ever, 'people' => $sum['unique_views'], 'acted' => $sum['conversions'], 'share' => $sum['conversions'], 'views' => $sum['total_views'], 'sends' => $sum['form_submits']];
      }
      $people = CesStatsPpsgen::people('p', [$id], $from, $to)[$id];
      $old = self::beforeCounters($days, 'p', $id, $from, $to);
      // people who acted on days without counted views are not part of the rate
      $seen = $people['seen'] + (int) array_sum(array_column($days, 'uniq'));
      return ['ever' => $ever, 'people' => $seen, 'acted' => $people['did'] + $old['acts'], 'share' => $people['did'] + $old['rated'], 'views' => (int) array_sum(array_column($days, 'views')), 'sends' => (int) array_sum(array_column($days, 'sends'))];
    }
    $sum = $model->getFormStatsSummaryByIds([$id])[$id];
    $ever = $sum['form_view'] + $sum['submit_total'] > 0;
    $new = CesStatsPpsgen::totals('f', [$id], $from, $to)[$id];
    if ($from === '') {
      // until 2.3.2 a form had views only, not people
      $people = $sum['form_view'] - $new['views'] + $new['people'];
      $acted = $sum['submit_success'] - $new['sends'] + $new['actors'];
      return ['ever' => $ever, 'people' => max(0, $people), 'acted' => max(0, $acted), 'share' => max(0, $acted), 'views' => $sum['form_view'], 'sends' => $sum['submit_success']];
    }
    $people = CesStatsPpsgen::people('f', [$id], $from, $to)[$id];
    $sends = (int) array_sum(array_column($days, 'sends'));
    return ['ever' => $ever || $sends > 0, 'people' => $people['seen'], 'acted' => $people['did'] + max(0, $sends - $new['sends']), 'share' => $people['did'], 'views' => $new['views'], 'sends' => $sends];
  }

  /** Old entries of a popup in these days: all, and those since its views are counted by day */
  private static function beforeCounters(array $days, string $kind, int $id, string $from, string $to): array
  {
    $new = CesStatsPpsgen::days($kind, [$id], $from, $to)[$id];
    $out = ['acts' => 0, 'rated' => 0];
    $seen = false;
    foreach ($days as $day => $n) {
      $seen = $seen || $n['views'] > 0;
      $old = $n['acts'] - (isset($new[$day]) ? $new[$day]['acts'] + $new[$day]['sends'] : 0);
      $out['acts'] += $old;
      $out['rated'] += $seen ? $old : 0;
    }
    return $out;
  }

  // ---- cards ----------------------------------------------------------------------------------------------------------

  /** An arrow with the change: ['up' => bool, 'text' => "12%"], null = nothing to compare */
  public static function change(float $now, float $before, string $how): ?array
  {
    if ($how === 'percent') {
      $diff = $before > 0 ? ($now - $before) / $before * 100 : 0;
      return $before > 0 && round($diff) != 0 ? ['up' => $diff > 0, 'text' => self::num(abs($diff)) . '%'] : null;
    }
    $diff = $now - $before;
    return round(abs($diff), $how === 'points' ? 1 : 0) > 0 ? ['up' => $diff > 0, 'text' => self::num(abs($diff), $how === 'points' ? 1 : 0)] : null;
  }

  private static function cards(string $kind, int $id, array $now, ?array $prev, string $from, string $to): array
  {
    $rate = $now['people'] > 0 ? min(100, $now['share'] / $now['people'] * 100) : 0;
    $prevRate = $prev && $prev['people'] > 0 ? min(100, $prev['share'] / $prev['people'] * 100) : null;
    $contacts = self::contacts($kind, $id, $from, $to);
    $before = null;
    if ($prev) {
      $days = (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days + 1;
      $prevFrom = (new DateTimeImmutable($from))->modify("-{$days} day")->format('Y-m-d');
      $before = self::contacts($kind, $id, $prevFrom, (new DateTimeImmutable($from))->modify('-1 day')->format('Y-m-d'));
    }
    $src = $kind . $id . '.' . ($from ?: '0') . '.' . $to;
    $cards = [
      'people' => ['value' => self::num($now['people']), 'change' => $prev ? self::change($now['people'], $prev['people'], 'percent') : null],
      'acted' => [
        'value' => $now['people'] > 0 ? self::num($rate, 1) . '%' : '—',
        /* translators: %s: a number of people */
        'text' => sprintf(_n('%s person', '%s people', $now['acted'], 'popup-by-supsystic'), self::num($now['acted'])),
        'change' => $prevRate !== null ? self::change($rate, $prevRate, 'points') : null,
      ],
      'contacts' => [
        'value' => self::num($contacts),
        /* translators: %s: a share, "1.8%" */
        'text' => $contacts && $now['people'] >= $contacts ? sprintf(__('%s of people', 'popup-by-supsystic'), self::pct($contacts, $now['people'])) : '',
        'change' => $before !== null ? self::change($contacts, $before, 'count') : null,
        'url' => $contacts ? admin_url('admin.php?page=ppsgen&tab=contact_list&ces_src=' . $src) : '',
      ],
    ];
    if ($kind === 'p') {
      $cards['acted'] = self::goalCard($id, $cards['acted'], $prev, $from, $to);
    }
    $sales = self::sales($kind, $id, $from, $to);
    if ($sales) {
      $cards['sales'] = $sales + ['url' => !empty($sales['orders']) ? admin_url('admin.php?page=ppsgen&tab=eca_conversions&ces_src=' . $src) : ''];
    }
    return $cards;
  }

  /**
   * The "Acted" card by the goal of the popup: its share and people, any action next to it; pick = the goals to choose from
   * ([value, name], none when there is only one).
   */
  private static function goalCard(int $id, array $any, ?array $prev, string $from, string $to): array
  {
    $goal = CesGoalPpsgen::of($id);
    $options = CesGoalPpsgen::options($id);
    $pick = count($options) < 2 ? [] : array_map(static function ($g) {
      return [$g, CesGoalPpsgen::label($g)];
    }, $options);
    if ($goal === CesGoalPpsgen::ANY) {
      return $any + ['pick' => $pick, 'goal' => $goal];
    }
    $share = static function (array $n): float {
      return $n['seen'] > 0 ? min(100, $n['done'] / $n['seen'] * 100) : 0;
    };
    $n = CesGoalPpsgen::counts($id, $goal, $from, $to);
    $before = null;
    if ($prev) {
      $start = new DateTimeImmutable($from);
      $days = $start->diff(new DateTimeImmutable($to))->days + 1;
      $before = CesGoalPpsgen::counts($id, $goal, $start->modify("-{$days} day")->format('Y-m-d'), $start->modify('-1 day')->format('Y-m-d'));
    }
    return [
      'title' => CesGoalPpsgen::label($goal),
      'pick' => $pick,
      'goal' => $goal,
      'value' => $n['seen'] > 0 ? self::num($share($n), 1) . '%' : '—',
      'notes' => array_values(array_filter([
        /* translators: %s: a number */
        ['text' => $goal === 'sale' ? sprintf(_n('%s order', '%s orders', $n['done'], 'popup-by-supsystic'), self::num($n['done'])) : sprintf(_n('%s person', '%s people', $n['done'], 'popup-by-supsystic'), self::num($n['done']))],
        /* translators: %s: a share, "6.2%" */
        $any['value'] !== '—' ? ['text' => sprintf(__('any action %s', 'popup-by-supsystic'), $any['value'])] : null,
        /* translators: %s: a day, "12 Dec" */
        $n['since'] !== '' && !empty($n['seen']) && $from !== '' ? ['text' => sprintf(__('since %s', 'popup-by-supsystic'), self::day($n['since']))] : null,
      ])),
      'change' => $before && $before['seen'] > 0 && $n['seen'] > 0 ? self::change($share($n), $share($before), 'points') : null,
    ];
  }

  /** The sales card, or null without a shop */
  private static function sales(string $kind, int $id, string $from, string $to): ?array
  {
    require_once PPSGEN_PLUGIN_DIR . 'modules/eca/revenue.php';
    $woo = class_exists('WooCommerce');
    if (!$woo && !CesRevenuePpsgen::hasAny()) {
      return null;
    }
    $on = CesSalesPpsgen::on();
    $n = $kind === 'f' ? CesRevenuePpsgen::forForm($id, $from, $to) : CesRevenuePpsgen::forPopup($id, $from, $to);
    // nothing is counted yet: the switch, not a zero
    if (!$on && !$n['orders'] && !CesCommercePpsgen::recordsOrders() && !CesRevenuePpsgen::hasAny()) {
      return ['switch' => 'on', 'off' => true];
    }
    // the orders of people who sent the form, for "From the form to a sale"
    $byForm = count(array_filter(CesRevenuePpsgen::ordersOf($kind, $id, $from, $to), static function ($row) {
      return (int) $row['form_id'] > 0;
    }));
    return [
      'byForm' => $byForm,
      // the clicks in popups have nothing to do with the sales of a form
      'switch' => $kind === 'f' ? CesSalesPpsgen::offSwitch() : ($on ? 'off' : 'on'),
      'value' => CesRevenuePpsgen::money((float) $n['value'], (string) $n['currency']),
      /* translators: %s: a number of orders */
      'text' => sprintf(_n('%s order', '%s orders', $n['orders'], 'popup-by-supsystic'), self::num($n['orders'])),
      'orders' => (int) $n['orders'],
    ];
  }

  /** The sends (form_submits s) of a popup or form, as SQL */
  public static function sendsSql(string $kind, int $id): string
  {
    if ($kind === 'f') {
      return 's.form_id = ' . $id;
    }
    require_once PPSGEN_PLUGIN_DIR . 'modules/eca/revenue.php';
    return CesRevenuePpsgen::sendsOfPopupSql($id);
  }

  /** SQL: the ids of the contacts these sends made (not the people who were contacts already) */
  public static function contactIdsSql(string $kind, int $id, string $from, string $to): string
  {
    global $wpdb;
    $sql = "SELECT s.contact_id FROM {$wpdb->prefix}ppsgen_form_submits s INNER JOIN {$wpdb->prefix}ppsgen_contacts k ON k.id = s.contact_id
      WHERE s.contact_id > 0 AND (" . self::sendsSql($kind, $id) . ') AND k.created_at >= DATE_SUB(s.created_date, INTERVAL 1 HOUR)';
    $sql .= $from !== '' ? $wpdb->prepare(' AND s.created_date >= %s', $from . ' 00:00:00') : '';
    return $sql . $wpdb->prepare(' AND s.created_date <= %s', $to . ' 23:59:59');
  }

  private static function contacts(string $kind, int $id, string $from, string $to): int
  {
    global $wpdb;
    $suppress = $wpdb->suppress_errors(true);
    $n = (int) $wpdb->get_var('SELECT COUNT(DISTINCT n.contact_id) FROM (' . self::contactIdsSql($kind, $id, $from, $to) . ') n'); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared there
    $wpdb->suppress_errors($suppress);
    return $n;
  }

  /** ces_src of a list ("p12.2026-11-20.2026-12-19"): [kind, id, from, to] or []; a / s = an automation or newsletter, a step */
  public static function parseSource(string $src, string $kinds = 'pf'): array
  {
    return preg_match('/^([' . $kinds . '])(\d{1,12})\.(0|\d{4}-\d\d-\d\d)\.(\d{4}-\d\d-\d\d)$/', $src, $m) ? [$m[1], (int) $m[2], $m[3] === '0' ? '' : $m[3], $m[4]] : [];
  }

  /** The line over a list opened from the Stats tab: whose rows these are, and the way back to the whole list */
  public static function sourceNote(string $src, string $listTab): string
  {
    $s = self::parseSource($src, 'pfas');
    if (!$s) {
      return '';
    }
    $mail = in_array($s[0], ['a', 's'], true);
    $row = $mail ? CesEmailStatsPpsgen::source($s[0], $s[1]) : self::row($s[0], $s[1]);
    if (!$row) {
      return '';
    }
    $when = $s[2] !== '' ? self::day($s[2]) . ' – ' . self::day($s[3]) : __('All time', 'popup-by-supsystic');
    $back = $mail ? $row['url'] : admin_url('admin.php?page=ppsgen&tab=' . ($s[0] === 'f' ? 'form_edit&obj_edit_active_tab=submits' : 'popup_edit&obj_edit_active_tab=stats') . '&id=' . $s[1]);
    return '<div class="cesSrcNote"><span>' . esc_html__('From:', 'popup-by-supsystic') . ' <a href="' . esc_url($back) . '">' . esc_html((string) $row['name']) . '</a> · ' . esc_html($when) . '</span> <a href="' . esc_url(admin_url('admin.php?page=ppsgen&tab=' . $listTab)) . '">' . esc_html__('Show all', 'popup-by-supsystic') . '</a></div>';
  }

  // ---- how it does next to the others ----------------------------------------------------------------------------------

  private static function rating(string $kind, int $id, int $period): ?array
  {
    global $wpdb;
    $type = $kind === 'f' ? 'form' : 'popup';
    $ids = array_map('intval', (array) $wpdb->get_col("SELECT id FROM {$wpdb->prefix}ppsgen_{$type}s ORDER BY id DESC LIMIT 300")); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- popup / form
    $dashboard = self::frame()->getModule('dashboard');
    if (count($ids) < 3 || !$dashboard) {
      return null;
    }
    $rates = [];
    if ($period) {
      foreach ((array) ($dashboard->getModel()->getReportPeriods($type, $ids, [$period])[$period] ?? []) as $i => $n) {
        [$base, $done] = $kind === 'f' ? [(int) ($n['views'] ?? 0), (float) ($n['rate'] ?? 0)] : [(int) $n['uniq'], $n['uniq'] > 0 ? min(1, $n['done'] / $n['uniq']) : 0];
        if ($base >= self::ENOUGH) {
          $rates[$i] = (float) $done;
        }
      }
    } else {
      foreach ($kind === 'f' ? self::model('f')->getFormStatsSummaryByIds($ids) : self::model('p')->getPopupStatsSummaryByIds($ids) as $i => $n) {
        [$base, $done] = $kind === 'f' ? [(int) $n['form_view'], (int) $n['submit_success']] : [(int) $n['unique_views'], (int) $n['conversions']];
        if ($base >= self::ENOUGH) {
          $rates[$i] = min(1, $done / $base);
        }
      }
    }
    if (count($rates) < 3 || !isset($rates[$id])) {
      return null;
    }
    $own = $rates[$id];
    $better = count(array_filter($rates, static function ($r) use ($own) {
      return $r < $own;
    }));
    $all = count($rates);
    $good = $better * 2 >= $all - 1;
    if ($good) {
      /* translators: 1: how many it beats, 2: how many there are with enough views */
      $text = $kind === 'f' ? __('Better than %1$d of your %2$d forms', 'popup-by-supsystic') : __('Better than %1$d of your %2$d popups', 'popup-by-supsystic');
    } else {
      /* translators: 1: how many do better, 2: how many there are with enough views */
      $text = $kind === 'f' ? __('%1$d of your %2$d forms do better', 'popup-by-supsystic') : __('%1$d of your %2$d popups do better', 'popup-by-supsystic');
    }
    return ['good' => $good, 'text' => sprintf($text, $good ? $better : $all - 1 - $better, $all)];
  }

  // ---- what to do next ------------------------------------------------------------------------------------------------

  /** Do two shares really differ (95%, the test of A/B)? */
  public static function differ(int $a, int $of, int $b, int $ofB): bool
  {
    if ($of < 1 || $ofB < 1) {
      return false;
    }
    $p = ($a + $b) / ($of + $ofB);
    $se = sqrt(max(1e-12, $p * (1 - $p) * (1 / $of + 1 / $ofB)));
    return abs($a / $of - $b / $ofB) / $se >= 1.96;
  }

  /**
   * Did the last edit help: the share of people who acted (a form: sent it) on as many full days after it as before it, up to
   * 14; days switched off are left out. Edits up to three days apart are one, the edit before it is not reached. ['text', 'up'
   * (null = no clear difference), 'history' = the label of the way back], null = too few days or people, or an A/B test.
   */
  private static function edited(string $kind, int $id, string $created): ?array
  {
    require_once __DIR__ . '/ab.php';
    $marks = CesStatsPpsgen::marks($kind, $id);
    $edits = array_keys(array_filter($marks, static function ($m) {
      return in_array('edit', $m, true);
    }));
    $since = substr(CesStatsPpsgen::since(), 0, 10);
    if (!$edits || $since === '' || CesAbPpsgen::active($id, $kind === 'f' ? 'form' : 'popup')) {
      return null;
    }
    $move = static function (string $day, int $by): string {
      return gmdate('Y-m-d', strtotime($day . ' UTC') + $by * DAY_IN_SECONDS);
    };
    $first = $last = (string) array_pop($edits);
    while ($edits && $move((string) end($edits), 3) >= $first) {
      $first = (string) array_pop($edits);
    }
    // the first full day that may be taken: after the counters, the popup itself and the edit before
    $start = $move((string) max($since, substr($created, 0, 10), (string) end($edits)), 1);
    $yesterday = $move(current_time('Y-m-d'), -1);
    // the days it was on all day long
    $on = [];
    $shown = CesStatsPpsgen::days($kind, [$id])[$id];
    $is = true;
    foreach ($marks as $m) {
      if (array_intersect(['on', 'off'], $m)) {
        $is = !in_array('on', $m, true) || in_array('off', $m, true);
        break;
      }
    }
    for ($d = min($start, (string) array_key_first($marks)); $d <= $yesterday; $d = $move($d, 1)) {
      $turn = array_intersect(['on', 'off'], $marks[$d] ?? []);
      $on[$d] = !$turn && ($is || !empty($shown[$d]['views']));
      $is = count($turn) === 1 ? in_array('on', $turn, true) : $is;
    }
    $take = static function (string $from, string $to, bool $fromEnd) use ($on): array {
      $days = array_keys(array_filter($on, static function ($yes, $day) use ($from, $to) {
        return $yes && $day >= $from && $day <= $to;
      }, ARRAY_FILTER_USE_BOTH));
      return array_slice($fromEnd ? array_reverse($days) : $days, 0, 14);
    };
    $before = $take($start, $move($first, -1), true);
    $after = $take($move($last, 1), $yesterday, false);
    $n = min(count($before), count($after));
    if ($n < 3) {
      return null;
    }
    $before = [$before[$n - 1], $before[0]];
    $after = [$after[0], $after[$n - 1]];
    $test = '';
    foreach ($marks as $day => $m) {
      if (!array_intersect(['ab', 'abend'], $m) || $day > $after[1]) {
        continue;
      }
      if ($day >= $before[0]) {
        return null;
      }
      $test = in_array('abend', $m, true) ? '' : 'on';
    }
    if ($test) {
      return null;
    }
    $share = static function (array $days) use ($kind, $id): array {
      $p = CesStatsPpsgen::people($kind, [$id], $days[0], $days[1])[$id];
      return [min($p['did'], $p['seen']), $p['seen']];
    };
    [$a, $b] = [$share($before), $share($after)];
    if (min($a[1], $b[1]) < self::ENOUGH) {
      return null;
    }
    $clear = self::differ($a[0], $a[1], $b[0], $b[1]);
    $up = $clear ? $b[0] / $b[1] > $a[0] / $a[1] : null;
    if (!$clear) {
      /* translators: 1: a day, "12 Dec", 2: "5.5%", 3: "5.1%" */
      $text = __('Edit on %1$s: no clear difference (%2$s now, %3$s before)', 'popup-by-supsystic');
    } else {
      /* translators: 1: a day, "12 Dec", 2: "5.5%", 3: "3.1%" */
      $text = $kind === 'f' ? __('Edit on %1$s: %2$s send it now, %3$s before', 'popup-by-supsystic') : __('Edit on %1$s: %2$s act now, %3$s before', 'popup-by-supsystic');
    }
    return ['text' => sprintf($text, self::day($last), self::pct($b[0], $b[1]), self::pct($a[0], $a[1])), 'up' => $up, 'history' => $up === false ? __('See the versions before it', 'popup-by-supsystic') : ''];
  }

  /** Up to three: icon, title, text, button, go (the editor's tab, "where" = the pages below, or an address) */
  private static function tips(string $kind, int $id, array $n, array $by, array $days, int $active, ?array $left): array
  {
    $tips = [];
    $form = $kind === 'f';
    $rules = $form ? 'options' : 'options';
    // shown all the time, and nobody acts any more
    if ($active && !$form) {
      $last = 0;
      $views = 0;
      foreach (array_reverse($days, true) as $day) {
        if ($day['acts'] > 0) {
          break;
        }
        $last++;
        $views += $day['views'];
      }
      if ($last >= 14 && $views >= self::ENOUGH) {
        /* translators: %d: a number of days */
        $tips[] = ['icon' => 'clock', 'title' => sprintf(_n('Nobody acted for %d day', 'Nobody acted for %d days', $last, 'popup-by-supsystic'), $last), 'text' => sprintf(_n('It was shown %s time. Try a new offer or title.', 'It was shown %s times. Try a new offer or title.', $views, 'popup-by-supsystic'), self::num($views)), 'button' => __('Change the text', 'popup-by-supsystic'), 'go' => 'template'];
      }
    }
    // phones against computers
    $m = $by['device']['mobile'] ?? null;
    $d = $by['device']['desktop'] ?? null;
    if ($m && $d && $m['views'] >= self::ENOUGH && $d['views'] >= self::ENOUGH && self::differ($m['conv'], $m['views'], $d['conv'], $d['views']) && $m['conv'] / $m['views'] < $d['conv'] / $d['views']) {
      $times = $m['conv'] > 0 ? round(($d['conv'] / $d['views']) / ($m['conv'] / $m['views'])) : 0;
      /* translators: %d: "3" */
      if ($form) {
        $title = $times >= 2 ? sprintf(_n('Phones send it %d time less than computers', 'Phones send it %d times less than computers', $times, 'popup-by-supsystic'), $times) : __('Phones send it less often than computers', 'popup-by-supsystic');
      } else {
        $title = $times >= 2 ? sprintf(_n('Phones act %d time less than computers', 'Phones act %d times less than computers', $times, 'popup-by-supsystic'), $times) : __('Phones act less often than computers', 'popup-by-supsystic');
      }
      /* translators: 1: "2.1%", 2: "6.8%" */
      $tips[] = ['icon' => 'phone', 'title' => $title, 'text' => sprintf(__('%1$s on phones, %2$s on computers.', 'popup-by-supsystic'), self::pct($m['conv'], $m['views']), self::pct($d['conv'], $d['views'])), 'button' => __('Check the phone view', 'popup-by-supsystic'), 'go' => 'phone'];
    }
    // closed before it was read
    if (!$form && $n['views'] >= self::ENOUGH && $n['quick'] / $n['views'] >= 0.4) {
      /* translators: %s: "62%" */
      $tips[] = ['icon' => 'clock', 'title' => sprintf(__('%s close it in under 4 seconds', 'popup-by-supsystic'), self::num(min(100, $n['quick'] / $n['views'] * 100)) . '%'), 'text' => __('Show it later, or make the offer clear in the title.', 'popup-by-supsystic'), 'button' => __('Change the timing', 'popup-by-supsystic'), 'go' => $rules];
    }
    // a form that is begun and left: where, or how many
    if (!empty($left['tip'])) {
      $tips[] = $left['tip'];
    } elseif ($n['starts'] >= self::FEW && $n['sends'] < $n['starts'] * 0.5) {
      $lost = $n['starts'] - $n['sends'];
      /* translators: 1: how many did not send it, 2: how many started */
      $tips[] = ['icon' => 'form', 'title' => sprintf(__('%1$s of %2$s people who started the form did not send it', 'popup-by-supsystic'), self::num($lost), self::num($n['starts'])), 'text' => __('Ask for less: every field you drop brings more sends.', 'popup-by-supsystic'), 'button' => __('Edit the form', 'popup-by-supsystic'), 'go' => $form ? 'fields' : self::formUrl($id)];
    }
    // the code is taken, the button is not
    if (!$form) {
      $kinds = CesStatsPpsgen::by('p', $id, 'kind', (string) array_key_first($days), (string) array_key_last($days));
      $copied = (int) ($kinds['copy']['conv'] ?? 0);
      $clicked = (int) ($kinds['click']['conv'] ?? 0);
      if ($copied >= self::FEW && $clicked < $copied * 0.2) {
        /* translators: 1: how many copied, 2: how many clicked */
        $tips[] = ['icon' => 'code', 'title' => sprintf(__('%1$s copied the code, only %2$s clicked a button', 'popup-by-supsystic'), self::num($copied), self::num($clicked)), 'text' => __('Add a button that opens the shop, right under the code.', 'popup-by-supsystic'), 'button' => __('Edit the content', 'popup-by-supsystic'), 'go' => 'template'];
      }
    }
    // the best and the weakest page, each against all the others
    $views = $n['views'];
    $acts = $n['conv'];
    $best = $worst = null;
    foreach ($by['page'] as $page => $x) {
      if ($page === CesStatsPpsgen::OTHER || $x['views'] < self::ENOUGH || $views - $x['views'] < self::ENOUGH || !self::differ($x['conv'], $x['views'], $acts - $x['conv'], $views - $x['views'])) {
        continue;
      }
      $rate = $x['conv'] / $x['views'];
      $up = $rate > ($acts - $x['conv']) / ($views - $x['views']);
      if ($up && (!$best || $rate > $best[1])) {
        $best = [(string) $page, $rate, $x];
      } elseif (!$up && $x['views'] >= $views * 0.2 && (!$worst || $rate < $worst[1])) {
        $worst = [(string) $page, $rate, $x];
      }
    }
    if ($best) {
      /* translators: 1: a page, 2: "11.1%" */
      $tips[] = ['icon' => 'chart', 'title' => sprintf($form ? __('%1$s works best: %2$s send it', 'popup-by-supsystic') : __('%1$s works best: %2$s act', 'popup-by-supsystic'), self::pageName($best[0]), self::pct($best[2]['conv'], $best[2]['views'])), 'text' => sprintf($form ? __('%1$s of all sends from %2$s of the views.', 'popup-by-supsystic') : __('%1$s of all actions from %2$s of the views.', 'popup-by-supsystic'), self::num($best[2]['conv'] / max(1, $acts) * 100) . '%', self::num($best[2]['views'] / $views * 100) . '%'), 'button' => __('See the pages', 'popup-by-supsystic'), 'go' => 'where'];
    }
    if ($worst) {
      /* translators: 1: a page, 2: "0.4%" */
      $tips[] = ['icon' => 'chart', 'title' => sprintf($form ? __('%1$s works worst: %2$s send it', 'popup-by-supsystic') : __('%1$s works worst: %2$s act', 'popup-by-supsystic'), self::pageName($worst[0]), self::pct($worst[2]['conv'], $worst[2]['views']) ?: '0%'), 'text' => $form ? __('A different text or place may work better there.', 'popup-by-supsystic') : __('Show another popup there, or leave this page out.', 'popup-by-supsystic'), 'button' => $form ? __('See the pages', 'popup-by-supsystic') : __('Choose the pages', 'popup-by-supsystic'), 'go' => $form ? 'where' : $rules];
    }
    return array_slice($tips, 0, 3);
  }

  /**
   * Where people leave the form: ['n' => how many, 'rows' => [name, n] (up to five fields), 'tip' => the advice or null], null
   * = fewer than LEFT of them. The advice: at least 40% of them stopped at one field, and it is not the first one.
   */
  private static function left(string $kind, int $id, string $from, string $to): ?array
  {
    $stops = array_map(static function ($n) {
      return $n['closes'];
    }, CesStatsPpsgen::by($kind, $id, 'field', $from, $to, 200));
    $all = (int) array_sum($stops);
    if ($all < self::LEFT) {
      return null;
    }
    $fields = [];
    foreach ($kind === 'f' ? [$id] : self::model('p')->getPopupFormIds($id) as $formId) {
      $fields += self::formFields((int) $formId);
    }
    $rows = [];
    $gone = 0;
    $tip = null;
    foreach ($stops as $slug => $n) {
      $f = $fields[$slug] ?? null;
      if (!$f) {
        $gone += $n;
        continue;
      }
      $name = $f['name'];
      $rows[$name] = ($rows[$name] ?? 0) + $n;
      if (!$tip && !$f['first'] && $n / $all >= 0.4) {
        $tip = [
          'icon' => 'form',
          /* translators: 1: how many stopped there, 2: how many left, 3: the name of a form field */
          'title' => sprintf(_n('%1$s of %2$s person who left stopped at “%3$s”', '%1$s of %2$s people who left stopped at “%3$s”', $all, 'popup-by-supsystic'), self::num($n), self::num($all), $name),
          'text' => $f['required'] ? __('Make it optional or remove it.', 'popup-by-supsystic') : __('Remove it or move it lower.', 'popup-by-supsystic'),
          'button' => __('Edit the form', 'popup-by-supsystic'),
          'go' => $kind === 'f' ? 'field:' . $f['key'] : admin_url('admin.php?page=ppsgen&tab=form_edit&id=' . $f['form'] . '&obj_edit_active_tab=fields&ces_field=' . rawurlencode($f['key'])),
        ];
      }
    }
    arsort($rows);
    $rows = array_slice($rows, 0, $gone ? 4 : 5, true) + ($gone ? [__('Deleted field', 'popup-by-supsystic') => $gone] : []);
    return ['n' => $all, 'tip' => $tip, 'rows' => array_map(static function ($name, $n) {
      return ['name' => (string) $name, 'n' => $n, 'text' => self::num($n)];
    }, array_keys($rows), $rows)];
  }

  /** [slug => name, key (in the editor), required, first (the first one to fill in), form] of the fields people fill in */
  private static function formFields(int $formId): array
  {
    $out = [];
    foreach ((array) self::model('f')->getFormFields($formId) as $row) {
      $s = is_array($row['settings']) ? $row['settings'] : (array) json_decode((string) $row['settings'], true);
      $slug = (string) ($s['field_slug'] ?? '');
      if ($slug === '' || isset($out[$slug]) || in_array((string) ($s['field_type'] ?? ''), ['hidden', 'submit', 'button', 'captcha', 'recaptcha'], true)) {
        continue;
      }
      $name = trim(wp_strip_all_tags((string) ($s['field_label'] ?? ($s['label'] ?? ''))));
      $out[$slug] = ['name' => $name !== '' ? $name : ucfirst(str_replace('_', ' ', $slug)), 'key' => (string) ($s['field_key'] ?? ''), 'required' => !empty($s['required']), 'first' => !$out, 'form' => $formId];
    }
    return $out;
  }

  private static function formUrl(int $popupId): string
  {
    $forms = self::model('p')->getPopupFormIds($popupId);
    return admin_url('admin.php?page=ppsgen&tab=form_edit&id=' . (int) ($forms[0] ?? 0));
  }

  private static function question(string $kind, int $id, string $name, int $period): string
  {
    /* translators: %d: a number of days */
    $when = $period ? sprintf(__('the last %d days', 'popup-by-supsystic'), $period) : __('all time', 'popup-by-supsystic');
    /* translators: 1: a name, 2: its number, 3: "the last 30 days" */
    $text = $kind === 'f' ? __('Look at the statistics of my form “%1$s” (number %2$d) for %3$s: pages, devices, sources. What should I improve first, and why?', 'popup-by-supsystic') : __('Look at the statistics of my popup “%1$s” (number %2$d) for %3$s: pages, devices, sources. What should I improve first, and why?', 'popup-by-supsystic');
    return sprintf($text, $name, $id, $when);
  }

  // ---- what people did, where ------------------------------------------------------------------------------------------

  private static function did(string $kind, int $id, string $from, string $to, int $starts): array
  {
    global $wpdb;
    $rows = [];
    $add = static function (string $type, string $meta, int $n) use (&$rows): void {
      $rows[$type . ':' . $meta] = ($rows[$type . ':' . $meta] ?? 0) + $n;
    };
    if ($kind === 'p') {
      foreach (CesStatsPpsgen::by('p', $id, 'what', $from, $to, 200) as $what => $n) {
        [$type, $meta] = array_pad(explode(':', (string) $what, 2), 2, '');
        $add($type, $meta, $n['acts'] + $n['sends']);
      }
      $old = $wpdb->get_results($wpdb->prepare("SELECT action_type, action_meta, COUNT(*) AS n FROM {$wpdb->prefix}ppsgen_popup_submits WHERE popup_id = %d AND created_at >= %s AND created_at <= %s", $id, ($from ?: '1970-01-01') . ' 00:00:00', $to . ' 23:59:59') . CesStatsPpsgen::oldLogSql() . ' GROUP BY action_type, action_meta ORDER BY n DESC LIMIT 100', ARRAY_A);
      foreach ((array) $old as $r) {
        $add((string) $r['action_type'], (string) $r['action_meta'], (int) $r['n']);
      }
    }
    arsort($rows);
    $rows = array_slice($rows, 0, 50, true);
    // the paid orders with a code people copied; the code may also have come from an email, so they are not in Sales
    $codes = [];
    foreach (array_keys($rows) as $key) {
      if (preg_match('/^copy:(\S{3,40})$/', (string) $key, $m) && $m[1] !== CesStatsPpsgen::OTHER) {
        $codes[] = $m[1];
      }
    }
    $used = CesSalesPpsgen::codeOrders($codes, $from, $to);
    $out = [];
    foreach ($rows as $key => $n) {
      [$type, $meta] = explode(':', (string) $key, 2);
      $name = self::actionName($type, $meta);
      $orders = $type !== 'copy' ? 0 : ($meta === '' ? CesSalesPpsgen::ownCodeOrders(self::model('p')->getPopupFormIds($id), $from, $to) : $used[$meta] ?? 0);
      if ($orders) {
        /* translators: 1: "Promo code", 2: a number */
        $name['sub'] = sprintf(_n('%1$s · used in %2$s order', '%1$s · used in %2$s orders', $orders, 'popup-by-supsystic'), $name['sub'], self::num($orders));
      }
      $out[] = $name + ['n' => $n, 'text' => self::num($n)];
    }
    if ($starts > 0) {
      $out[] = ['name' => __('Started the form', 'popup-by-supsystic'), 'sub' => $kind === 'p' ? __('Not counted as an action', 'popup-by-supsystic') : __('Touched the first field', 'popup-by-supsystic'), 'n' => $starts, 'text' => self::num($starts), 'grey' => true];
    }
    if ($kind === 'f') {
      $n = CesStatsPpsgen::totals('f', [$id], $from, $to)[$id];
      if ($n['sends']) {
        array_unshift($out, ['name' => __('Sent the form', 'popup-by-supsystic'), 'sub' => '', 'n' => $n['sends'], 'text' => self::num($n['sends'])]);
      }
      if ($n['fails']) {
        $out[] = ['name' => __('Stopped by an error', 'popup-by-supsystic'), 'sub' => __('A field was empty or wrong', 'popup-by-supsystic'), 'n' => $n['fails'], 'text' => self::num($n['fails']), 'grey' => true];
      }
    }
    return $out;
  }

  /** ['name' => what was done, 'sub' => what it is] */
  private static function actionName(string $type, string $meta): array
  {
    static $forms = [];
    if ($meta === CesStatsPpsgen::OTHER) {
      return ['name' => __('Other actions', 'popup-by-supsystic'), 'sub' => ['copy' => __('Promo code', 'popup-by-supsystic'), 'video' => __('Played the video', 'popup-by-supsystic')][$type] ?? __('Click', 'popup-by-supsystic')];
    }
    if ($type === 'submit') {
      $formId = (int) $meta;
      $forms[$formId] = $forms[$formId] ?? (string) (self::row('f', $formId)['name'] ?? '');
      return ['name' => __('Sent the form', 'popup-by-supsystic'), 'sub' => $forms[$formId]];
    }
    if ($type === 'copy') {
      /* translators: %s: a promo code or a text */
      return $meta === '' ? ['name' => __('Copied their own code', 'popup-by-supsystic'), 'sub' => __('Promo code', 'popup-by-supsystic')] : ['name' => sprintf(__('Copied %s', 'popup-by-supsystic'), $meta), 'sub' => preg_match('/^\S{3,40}$/', $meta) ? __('Promo code', 'popup-by-supsystic') : __('Text', 'popup-by-supsystic')];
    }
    if ($type === 'video') {
      return ['name' => $meta !== '' ? $meta : __('Video', 'popup-by-supsystic'), 'sub' => __('Played the video', 'popup-by-supsystic')];
    }
    return ['name' => $meta !== '' ? $meta : __('Click', 'popup-by-supsystic'), 'sub' => __('Click', 'popup-by-supsystic')];
  }

  private static function pageName(string $page): string
  {
    if ($page === CesStatsPpsgen::OTHER) {
      return __('Other pages', 'popup-by-supsystic');
    }
    static $home = null;
    $home = $home ?? CesStatsPpsgen::page(home_url('/'));
    return $page === $home ? __('Home page', 'popup-by-supsystic') : $page;
  }

  private static function sourceName(string $source): string
  {
    if ($source === CesStatsPpsgen::DIRECT) {
      return __('Direct', 'popup-by-supsystic');
    }
    return $source === CesStatsPpsgen::OTHER ? __('Other sites', 'popup-by-supsystic') : (strpos($source, 'utm:') === 0 ? substr($source, 4) : $source);
  }

  /** [page, device, source, country] => rows: name, shown, acted, rate (number and text) */
  private static function where(string $kind, int $id, string $from, string $to, array $by): array
  {
    $by += ['source' => CesStatsPpsgen::by($kind, $id, 'source', $from, $to), 'country' => CesStatsPpsgen::by($kind, $id, 'country', $from, $to)];
    $devices = ['mobile' => __('Phones', 'popup-by-supsystic'), 'tablet' => __('Tablets', 'popup-by-supsystic'), 'desktop' => __('Computers', 'popup-by-supsystic')];
    $out = [];
    foreach (['page', 'device', 'source', 'country'] as $dim) {
      $out[$dim] = [];
      foreach (array_slice($by[$dim], 0, 100, true) as $value => $n) {
        if (!$n['views'] && !$n['conv']) {
          continue;
        }
        $value = (string) $value;
        $name = $dim === 'page' ? self::pageName($value) : ($dim === 'device' ? $devices[$value] ?? $value : ($dim === 'source' ? self::sourceName($value) : $value));
        $rate = $n['views'] > 0 ? min(100, $n['conv'] / $n['views'] * 100) : 0;
        $out[$dim][] = ['name' => $name, 'key' => $value, 'n' => self::num($n['views']), 'acted' => self::num($n['conv']), 'rate' => round($rate, 2), 'text' => $n['views'] > 0 ? self::num($rate, 1) . '%' : '—'];
      }
    }
    return $out;
  }

  /** Saw the form, started it, sent it, bought; null for a popup without a form */
  private static function path(string $kind, int $id, array $now, array $new, array $cards): ?array
  {
    if ($kind === 'p' && !self::model('p')->getPopupFormIds($id)) {
      return null;
    }
    $steps = [['n' => $now['people'], 'text' => __('saw the form', 'popup-by-supsystic'), 'sub' => '']];
    $steps[] = ['n' => $new['starts'], 'text' => __('started it', 'popup-by-supsystic'), 'sub' => $new['starts'] <= $now['people'] ? self::pct($new['starts'], $now['people']) : ''];
    /* translators: %s: "70%" */
    $steps[] = ['n' => $now['sends'], 'text' => __('sent it', 'popup-by-supsystic'), 'sub' => $new['starts'] > 0 && $now['sends'] <= $new['starts'] ? sprintf(__('%s of those who started', 'popup-by-supsystic'), self::num($now['sends'] / $new['starts'] * 100) . '%') : ''];
    if (isset($cards['sales']['byForm'])) {
      $bought = (int) $cards['sales']['byForm'];
      /* translators: %s: "29%" */
      $steps[] = ['n' => $bought, 'text' => __('bought', 'popup-by-supsystic'), 'sub' => $now['sends'] > 0 && $bought <= $now['sends'] ? sprintf(__('%s of those who sent', 'popup-by-supsystic'), self::num($bought / $now['sends'] * 100) . '%') : ''];
    }
    return array_map(static function ($s) {
      return ['n' => self::num($s['n'])] + $s;
    }, $steps);
  }

  /** Why there is nothing yet: title, text, button, go */
  private static function emptyText(string $kind, int $active): array
  {
    if ($kind === 'f') {
      return [
        'title' => __('Nobody has seen this form yet', 'popup-by-supsystic'),
        'text' => $active ? __('Put it on a page or in a popup: views, starts and sends are counted from the first visit. Your own visits and bots are not counted.', 'popup-by-supsystic') : __('The form is switched off. Switch it on and put it on a page or in a popup.', 'popup-by-supsystic'),
        'button' => '',
        'go' => '',
      ];
    }
    return [
      'title' => __('Nobody has seen this popup yet', 'popup-by-supsystic'),
      'text' => $active ? __('Its pages may have had no visits, or its trigger and rules are too strict. Your own visits and bots are not counted.', 'popup-by-supsystic') : __('The popup is switched off. Switch it on at the top, then check where and when it shows.', 'popup-by-supsystic'),
      'button' => __('When & where', 'popup-by-supsystic'),
      'go' => 'options',
    ];
  }

  // ---- the log and the CSV file ----------------------------------------------------------------------------------------

  private static function logCount(int $id): int
  {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_popup_submits WHERE popup_id = %d", $id));
  }

  /** One page of a popup's actions, the newest first: ['rows', 'total', 'page', 'pages', 'size'] */
  public static function log(int $id, int $page): array
  {
    global $wpdb;
    $total = self::logCount($id);
    $pages = max(1, (int) ceil($total / self::LOG_PAGE));
    $page = max(1, min($page, $pages));
    $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_popup_submits WHERE popup_id = %d ORDER BY id DESC LIMIT %d OFFSET %d", $id, self::LOG_PAGE, ($page - 1) * self::LOG_PAGE), ARRAY_A);
    $out = [];
    $devices = ['pc' => __('Computer', 'popup-by-supsystic'), 'mobile' => __('Phone', 'popup-by-supsystic'), 'tablet' => __('Tablet', 'popup-by-supsystic')];
    foreach ($rows as $r) {
      $what = self::actionName((string) $r['action_type'], (string) $r['action_meta']);
      $user = (int) $r['wp_user_id'] ? get_userdata((int) $r['wp_user_id']) : null;
      $utm = implode(' / ', array_filter([$r['utm_source'], $r['utm_medium'], $r['utm_campaign'], $r['utm_term'], $r['utm_content']]));
      $host = (string) wp_parse_url((string) $r['referer'], PHP_URL_HOST);
      $seconds = round((int) $r['time_on_screen'] / 1000);
      $out[] = [
        'id' => (int) $r['id'],
        'when' => wp_date(get_option('date_format') . ' ' . get_option('time_format'), (new DateTimeImmutable((string) $r['created_at'], wp_timezone()))->getTimestamp()),
        'name' => $what['name'],
        'page' => esc_url_raw((string) $r['url']),
        'path' => $r['url'] ? self::pageName(CesStatsPpsgen::page((string) $r['url'])) : '',
        'more' => implode(' · ', array_filter([
          $devices[$r['user_agent']] ?? '',
          !empty($r['country']) ? self::frame()->core('helper')->countryName((string) $r['country']) : '',
          $utm !== '' ? $utm : ($host !== '' && $host !== (string) wp_parse_url(home_url(), PHP_URL_HOST) ? $host : ''),
          /* translators: %s: a number of seconds */
          $seconds > 0 ? sprintf(__('after %s s', 'popup-by-supsystic'), self::num($seconds)) : '',
          $user ? $user->display_name : '',
          (string) $r['ip'],
        ])),
      ];
    }
    return ['rows' => $out, 'total' => $total, 'page' => $page, 'pages' => $pages, 'size' => self::LOG_PAGE];
  }

  /** The tab as a CSV file: the days, then every breakdown */
  public static function csv(string $kind, int $id, int $period): string
  {
    $d = self::data($kind, $id, $period);
    $t = self::strings($kind);
    $rows = [[$d['name'] ?? ''], [$t['byDay'], $t['views'], $t['actions']]];
    foreach ($d['days'] ?? [] as $day) {
      $rows[] = [$day[0], $day[2], $day[3]];
    }
    if (!empty($d['did'])) {
      $rows[] = [];
      $rows[] = [$t['did'], '', ''];
      foreach ($d['did'] as $x) {
        $rows[] = [$x['name'], $x['sub'], $x['n']];
      }
    }
    foreach ($d['where'] ?? [] as $dim => $list) {
      if ($list) {
        $rows[] = [];
        $rows[] = [$t['names'][$dim], $t['shown'], $t['acted'], $t['rate']];
        foreach ($list as $x) {
          $rows[] = [$x['name'], $x['n'], $x['acted'], $x['text']];
        }
      }
    }
    return self::csvText($rows);
  }

  /** Rows as the text of a CSV file */
  public static function csvText(array $rows): string
  {
    $lines = array_map(static function ($row) {
      return implode(',', array_map(static function ($cell) {
        $cell = (string) $cell;
        // a cell that a spreadsheet would run as a formula stays text
        $cell = preg_match('/^[=+\-@\t\r]/', $cell) && !is_numeric($cell) ? "'" . $cell : $cell;
        return '"' . str_replace('"', '""', $cell) . '"';
      }, $row));
    }, $rows);
    return "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
  }
}
