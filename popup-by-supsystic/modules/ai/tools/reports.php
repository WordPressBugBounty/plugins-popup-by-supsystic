<?php
/**
 * CES AI tools: reports and analytics (read only, numbers from CES data). The AI explains them and gives ideas;
 * with little data it says so and proposes a test instead of a conclusion.
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiReportsPpsgen
{
  // [from, to] as MySQL datetimes (site time) for "last N days" or explicit days
  public static function range(array $a): array
  {
    $now = current_time('timestamp');
    if (!empty($a['from'])) {
      $from = strtotime((string) $a['from'] . ' 00:00:00');
      $to = !empty($a['to']) ? strtotime((string) $a['to'] . ' 23:59:59') : $now;
    } else {
      $days = max(1, min(730, (int) ($a['days'] ?? 30)));
      $from = $now - $days * DAY_IN_SECONDS;
      $to = $now;
    }
    return [gmdate('Y-m-d H:i:s', (int) $from), gmdate('Y-m-d H:i:s', (int) $to)];
  }

  // The numbers of one period
  public static function period(string $from, string $to): array
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $q = function ($sql) use ($wpdb, $from, $to) {
      return (int) $wpdb->get_var($wpdb->prepare($sql, $from, $to));
    };
    $views = 0;
    // popup views are kept per day (ces_show) when the stats table is there
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'ppsgen_popup_daily')) === $p . 'ppsgen_popup_daily') {
      $views = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(total), 0) FROM {$p}ppsgen_popup_daily WHERE event_code = 'ces_show' AND stat_date >= DATE(%s) AND stat_date <= DATE(%s)", $from, $to));
    }
    $out = [
      'contacts_new' => $q("SELECT COUNT(*) FROM {$p}ppsgen_contacts WHERE created_at >= %s AND created_at <= %s"),
      'form_entries' => $q("SELECT COUNT(*) FROM {$p}ppsgen_form_submits WHERE created_date >= %s AND created_date <= %s AND fields_values NOT LIKE '%%\"partial_submit\":\"1\"%%'"),
      'popup_actions' => $q("SELECT COUNT(*) FROM {$p}ppsgen_popup_submits WHERE created_at >= %s AND created_at <= %s"),
      'popup_views' => $views,
      'emails_sent' => $q("SELECT COUNT(*) FROM {$p}ppsgen_eca_flow_logs WHERE status IN ('success', 'success_finished') AND run_at >= %s AND run_at <= %s"),
      'email_opens' => $q("SELECT COUNT(DISTINCT contact_id, step_id) FROM {$p}ppsgen_eca_step_events WHERE event_type = 'open' AND is_suspicious = 0 AND created_at >= %s AND created_at <= %s"),
      'email_clicks' => $q("SELECT COUNT(DISTINCT contact_id, step_id) FROM {$p}ppsgen_eca_step_events WHERE event_type = 'click' AND is_suspicious = 0 AND created_at >= %s AND created_at <= %s"),
      'unsubscribes' => $q("SELECT COUNT(*) FROM {$p}ppsgen_eca_flow_logs WHERE status = 'unsubscribed' AND run_at >= %s AND run_at <= %s"),
    ];
    $conv = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(value), 0) AS v FROM {$p}ppsgen_eca_conversions WHERE converted_at >= %s AND converted_at <= %s", $from, $to), ARRAY_A);
    $out['sales'] = (int) ($conv['n'] ?? 0);
    $out['revenue'] = round((float) ($conv['v'] ?? 0), 2);
    $out['open_rate'] = $out['emails_sent'] ? round($out['email_opens'] / $out['emails_sent'] * 100, 1) : null;
    $out['click_rate'] = $out['emails_sent'] ? round($out['email_clicks'] / $out['emails_sent'] * 100, 1) : null;
    $out['popup_conversion'] = $views ? round($out['popup_actions'] / $views * 100, 2) : null;
    return $out;
  }

  public static function safe(callable $f, $default = null)
  {
    global $wpdb;
    $suppress = $wpdb->suppress_errors(true);
    try {
      $r = $f();
    } catch (Throwable $e) {
      $r = $default;
    }
    $wpdb->suppress_errors($suppress);
    return $r;
  }
}

$S = 'CesAiSchemaPpsgen';
$C = 'CesAiCesPpsgen';
$R = 'CesAiReportsPpsgen';

$periodProps = [
  'days' => $S::int('Last N days (default 30).', ['minimum' => 1, 'maximum' => 730]),
  'from' => $S::str('Or from this day (YYYY-MM-DD).'),
  'to' => $S::str('…to this day (YYYY-MM-DD).'),
  'compare_from' => $S::str('Compare with the period from this day (default: the same length just before).'),
  'compare_to' => $S::str('…to this day (e.g. the same month last year).'),
];

CesAiPpsgen::add('reports-overview', [
  'module' => 'reports',
  'label' => 'Overview report',
  'description' => 'The main numbers of a period: new contacts, form entries, popup views and actions, emails sent / opened / clicked, unsubscribes, sales and revenue brought by CES, rates — and the same numbers of the period before it, to compare.',
  'input' => $periodProps,
  'run' => function ($a) use ($R) {
    list($from, $to) = $R::range($a);
    $len = strtotime($to) - strtotime($from);
    $prevFrom = gmdate('Y-m-d H:i:s', strtotime($from) - $len);
    $prevTo = $from;
    if (!empty($a['compare_from'])) {
      list($prevFrom, $prevTo) = $R::range(['from' => $a['compare_from'], 'to' => $a['compare_to'] ?? $a['compare_from']]);
    }
    $now = $R::safe(function () use ($R, $from, $to) {
      return $R::period($from, $to);
    }, []);
    $before = $R::safe(function () use ($R, $prevFrom, $prevTo) {
      return $R::period($prevFrom, $prevTo);
    }, []);
    $change = [];
    foreach ($now as $k => $v) {
      if (is_numeric($v) && isset($before[$k]) && is_numeric($before[$k]) && $before[$k] > 0) {
        $change[$k] = round(($v - $before[$k]) / $before[$k] * 100, 1);
      }
    }
    return ['from' => $from, 'to' => $to, 'compared_with' => [$prevFrom, $prevTo], 'period' => $now, 'previous_period' => $before, 'change_percent' => $change, 'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : null, 'note' => 'Numbers come from CES data only. If they are small, say the data is too thin for a conclusion and suggest a test.'];
  },
]);

CesAiPpsgen::add('reports-popups', [
  'module' => 'reports',
  'label' => 'Popups report',
  'description' => 'Every popup with views, actions and conversion for the last 7, 30 and 90 days (as Reports › Popups), so the best and the weakest stand out.',
  'run' => function () use ($C) {
    $d = $C::dashboard();
    $rows = (array) $d->getReportRows('popup');
    $periods = $rows ? (array) $d->getReportPeriods('popup', array_column($rows, 'id')) : [];
    foreach ($rows as &$r) {
      $r['periods'] = $periods[(int) $r['id']] ?? null;
    }
    return ['popups' => $rows];
  },
]);

CesAiPpsgen::add('reports-forms', [
  'module' => 'reports',
  'label' => 'Forms report',
  'description' => 'Every form with views, entries and conversion for the last 7, 30 and 90 days (as Reports › Forms).',
  'run' => function () use ($C) {
    $d = $C::dashboard();
    $rows = (array) $d->getReportRows('form');
    $periods = $rows ? (array) $d->getReportPeriods('form', array_column($rows, 'id')) : [];
    foreach ($rows as &$r) {
      $r['periods'] = $periods[(int) $r['id']] ?? null;
    }
    return ['forms' => $rows];
  },
]);

CesAiPpsgen::add('reports-emails', [
  'module' => 'reports',
  'label' => 'Email campaigns report',
  'description' => 'Every newsletter and automation with reached, open and click rates, unsubscribes and revenue — to find the best subjects and the steps people leave at.',
  'run' => function () {
    $m = CesAiCampaignsPpsgen::m();
    $out = [];
    foreach (['newsletter', 'automation'] as $type) {
      $res = $m->getChains(['type' => $type, 'per_page' => 200, 'order_by' => 'id', 'order_dir' => 'DESC']);
      foreach ((array) $res['rows'] as $r) {
        $s = (array) $m->getChainStats((int) $r['id']);
        $reached = (int) ($s['reached'] ?? 0);
        $out[] = ['id' => (int) $r['id'], 'type' => $type, 'name' => (string) $r['name'], 'running' => !empty($r['active']), 'reached' => $reached, 'opened' => (int) ($s['opened_live'] ?? 0), 'clicked' => (int) ($s['clicked_live'] ?? 0), 'open_rate' => $reached ? round(($s['opened_live'] ?? 0) / $reached * 100, 1) : null, 'click_rate' => $reached ? round(($s['clicked_live'] ?? 0) / $reached * 100, 1) : null, 'unsubscribed' => (int) ($s['unsubscribed'] ?? 0), 'revenue' => (string) ($s['conversion_paid_value_label'] ?? '0')];
      }
    }
    return ['campaigns' => $out];
  },
]);

CesAiPpsgen::add('reports-sales', [
  'module' => 'reports',
  'label' => 'Sales brought by CES',
  'description' => 'Orders brought by CES (by email clicks, recent sends, popups and forms), newest first, with their value and how they were attributed. view: ces (default, brought by CES), recent (after a recent email) or all orders.',
  'input' => array_merge(['view' => $S::enum(['ces', 'recent', 'all'], 'Which orders.')], $S::page()),
  'pii' => true,
  'run' => function ($a) {
    $m = CesAiCampaignsPpsgen::m();
    $res = (array) $m->getConversions(['page' => (int) ($a['page'] ?? 1), 'per_page' => (int) ($a['per_page'] ?? 20), 'filters' => ['view' => (string) ($a['view'] ?? 'ces')]]);
    $rows = [];
    foreach ((array) ($res['rows'] ?? []) as $r) {
      $r = (array) $r;
      if (isset($r['conversion_email'])) {
        $r['conversion_email'] = CesAiGuardPpsgen::email($r['conversion_email']);
      }
      $rows[] = $r;
    }
    $res['rows'] = $rows;
    return $res;
  },
]);

CesAiPpsgen::add('reports-monthly', [
  'module' => 'reports',
  'label' => 'This month so far',
  'description' => 'This month compared with the same days of last month (as Home › This month): new contacts, form entries, popup sign-ups and clicks, emails sent and opened.',
  'run' => function () use ($C) {
    return ['month' => (array) $C::dashboard()->getMonthlySummary()];
  },
]);
