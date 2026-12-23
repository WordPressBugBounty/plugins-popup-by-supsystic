<?php
/**
 * CES AI tools: analytics with breakdowns (read only) — what the AI needs to explain results and give marketing
 * ideas from the site's own numbers: popups by page / device / source / UTM / day / hour, forms by day / hour /
 * popup, emails by link / hour / weekday and automations by step, contacts by growth / source / state / sleeping,
 * A/B tests with their significance.
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiAnalyticsPpsgen
{
  public static function group(string $sql, array $args, string $label = 'key'): array
  {
    global $wpdb;
    $suppress = $wpdb->suppress_errors(true);
    $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql, ARRAY_A);
    $wpdb->suppress_errors($suppress);
    return array_map(function ($r) {
      foreach ($r as $k => $v) {
        if (is_numeric($v) && $k !== 'key') {
          $r[$k] = $v + 0;
        }
      }
      return $r;
    }, (array) $rows);
  }

  // the country column exists (it is added with the first popup action or form entry saved by CES 2.4.0)
  public static function hasCountry(): bool
  {
    return get_option('ppsgen_stats_country_cols') === '1';
  }

  public static function period(array $a): array
  {
    return CesAiReportsPpsgen::range($a);
  }

  // A period's SQL grouping expression for a time column
  public static function timeKey(string $by, string $col): string
  {
    switch ($by) {
      case 'hour':
        return "HOUR({$col})";
      case 'weekday':
        return "DAYNAME({$col})";
      case 'week':
        return "YEARWEEK({$col}, 1)";
      case 'month':
        return "DATE_FORMAT({$col}, '%Y-%m')";
      default:
        return "DATE({$col})";
    }
  }

  public static function z(int $a1, int $n1, int $a2, int $n2): ?float
  {
    if ($n1 < 1 || $n2 < 1) {
      return null;
    }
    $p = ($a1 + $a2) / ($n1 + $n2);
    $se = sqrt(max(1e-12, $p * (1 - $p) * (1 / $n1 + 1 / $n2)));
    return round(($a1 / $n1 - $a2 / $n2) / $se, 2);
  }
}

$S = 'CesAiSchemaPpsgen';
$C = 'CesAiCesPpsgen';
$A = 'CesAiAnalyticsPpsgen';
$period = [
  'days' => $S::int('Last N days (default 30).', ['minimum' => 1, 'maximum' => 730]),
  'from' => $S::str('Or from this day (YYYY-MM-DD).'),
  'to' => $S::str('…to this day.'),
  'limit' => $S::int('Most rows (default 20).', ['minimum' => 1, 'maximum' => 200]),
];

CesAiPpsgen::add('analytics-popups', [
  'module' => 'reports',
  'label' => 'Popup analytics by page, device, source, UTM and time',
  'description' => 'Popup views, showings with an action, the rate and sign-ups broken down by: page, device, country, source (the site or "utm:source / campaign" a visit came from), day or popup (counted since CES 2.3.2); the entries alone also by utm_source / utm_medium / utm_campaign, hour of day and weekday. For one popup or all. Use it to see where and when popups work, and where they do not: compare rates only with enough views.',
  'input' => array_merge(['popup_id' => $S::int('Only this popup.'), 'by' => $S::enum(['page', 'device', 'country', 'source', 'utm_source', 'utm_medium', 'utm_campaign', 'day', 'hour', 'weekday', 'popup'], 'Break down by (default page).')], $period),
  'run' => function ($a) use ($A) {
    global $wpdb;
    list($from, $to) = $A::period($a);
    $by = (string) ($a['by'] ?? 'page');
    $counted = CesStatsPpsgen::since();
    $dims = ['page' => 'page', 'device' => 'device', 'country' => 'country', 'source' => 'source', 'day' => 'day', 'popup' => 'object'];
    if (isset($dims[$by]) && $counted !== '' && $from >= substr($counted, 0, 10)) {
      return ['from' => $from, 'to' => $to, 'by' => $by, 'rows' => CesStatsPpsgen::report('p', (int) ($a['popup_id'] ?? 0), $dims[$by], substr($from, 0, 10), substr($to, 0, 10), (int) ($a['limit'] ?? 20)), 'note' => 'with_action = showings in which the visitor did something or sent the form; rate = with_action / views, in percent. Visits of the owner and bots are not counted.'];
    }
    $exprs = [
      'page' => "SUBSTRING_INDEX(SUBSTRING_INDEX(REPLACE(REPLACE(url, 'https://', ''), 'http://', ''), '?', 1), '#', 1)",
      'device' => 'user_agent',
      'source' => "IF(referer = '' OR referer IS NULL, '(direct)', SUBSTRING_INDEX(REPLACE(REPLACE(REPLACE(referer, 'https://', ''), 'http://', ''), 'www.', ''), '/', 1))",
      'utm_source' => "IF(utm_source = '', '(none)', utm_source)",
      'utm_medium' => "IF(utm_medium = '', '(none)', utm_medium)",
      'utm_campaign' => "IF(utm_campaign = '', '(none)', utm_campaign)",
      'popup' => 'popup_id',
      'country' => "IF(country = '', '(unknown)', country)",
    ];
    if ($by === 'country' && !$A::hasCountry()) {
      return ['by' => 'country', 'rows' => [], 'note' => 'No country data yet: CES records it from version 2.3.0 on.'];
    }
    $key = $exprs[$by] ?? $A::timeKey($by, 'created_at');
    $where = 'created_at >= %s AND created_at <= %s';
    $args = [$from, $to];
    if (!empty($a['popup_id'])) {
      $where .= ' AND popup_id = %d';
      $args[] = (int) $a['popup_id'];
    }
    $limit = (int) ($a['limit'] ?? 20);
    $order = in_array($by, ['day', 'hour', 'weekday', 'week', 'month'], true) ? '`key` ASC' : 'actions DESC';
    $rows = $A::group("SELECT {$key} AS `key`, COUNT(*) AS actions, SUM(action_type = 'submit') AS signups, SUM(is_unique = 1) AS unique_visitors, ROUND(AVG(NULLIF(time_on_screen, 0)) / 1000, 1) AS avg_seconds_on_screen FROM {$wpdb->prefix}ppsgen_popup_submits WHERE {$where} GROUP BY `key` ORDER BY {$order} LIMIT {$limit}", $args);
    $views = null;
    if ($by === 'day') {
      $vargs = [$from, $to];
      $vw = '';
      if (!empty($a['popup_id'])) {
        $vw = ' AND popup_id = %d';
        $vargs[] = (int) $a['popup_id'];
      }
      $views = $A::group("SELECT stat_date AS `key`, SUM(total) AS views, SUM(uniq) AS unique_views FROM {$wpdb->prefix}ppsgen_popup_daily WHERE event_code = 'ces_show' AND stat_date >= DATE(%s) AND stat_date <= DATE(%s){$vw} GROUP BY stat_date ORDER BY stat_date ASC", $vargs);
    }
    $out = ['from' => $from, 'to' => $to, 'by' => $by, 'rows' => $rows, 'views_by_day' => $views, 'note' => 'Actions are clicks and sign-ups in popups. Country is recorded since CES 2.3.0 (older rows: unknown).'];
    if (isset($dims[$by]) && $counted !== '' && $to >= $counted) {
      $out['rows_with_views'] = CesStatsPpsgen::report('p', (int) ($a['popup_id'] ?? 0), $dims[$by], substr($counted, 0, 10), substr($to, 0, 10), $limit);
      $out['rows_with_views_since'] = $counted;
    }
    return $out;
  },
]);

CesAiPpsgen::add('analytics-forms', [
  'module' => 'reports',
  'label' => 'Form analytics by time and popup',
  'description' => 'Form entries (full and partial) broken down by day, week, month, hour of day, weekday, country, the form or the popup the form was in; and by page, device and source with views, people who started, sends and the rate (counted since CES 2.3.2).',
  'input' => array_merge(['form_id' => $S::int('Only this form.'), 'by' => $S::enum(['day', 'week', 'month', 'hour', 'weekday', 'country', 'form', 'popup', 'page', 'device', 'source'], 'Break down by (default day).')], $period),
  'run' => function ($a) use ($A) {
    global $wpdb;
    list($from, $to) = $A::period($a);
    $by = (string) ($a['by'] ?? 'day');
    if (in_array($by, ['page', 'device', 'source'], true)) {
      return ['from' => $from, 'to' => $to, 'by' => $by, 'rows' => CesStatsPpsgen::report('f', (int) ($a['form_id'] ?? 0), $by, substr($from, 0, 10), substr($to, 0, 10), (int) ($a['limit'] ?? 60)), 'counted_since' => CesStatsPpsgen::since(), 'note' => 'started = people who touched a field; signups = sends; rate = sends / views, in percent.'];
    }
    if ($by === 'country' && !$A::hasCountry()) {
      return ['by' => 'country', 'rows' => [], 'note' => 'No country data yet: CES records it from version 2.3.0 on.'];
    }
    $key = $by === 'form' ? 'form_id' : ($by === 'popup' ? 'popup_id' : ($by === 'country' ? "IF(country = '', '(unknown)', country)" : $A::timeKey($by, 'created_date')));
    $where = 'created_date >= %s AND created_date <= %s';
    $args = [$from, $to];
    if (!empty($a['form_id'])) {
      $where .= ' AND form_id = %d';
      $args[] = (int) $a['form_id'];
    }
    $limit = (int) ($a['limit'] ?? 60);
    $order = in_array($by, ['form', 'popup', 'country'], true) ? 'entries DESC' : '`key` ASC';
    $rows = $A::group("SELECT {$key} AS `key`, SUM(fields_values NOT LIKE '%%\"partial_submit\":\"1\"%%') AS entries, SUM(fields_values LIKE '%%\"partial_submit\":\"1\"%%') AS partial, COUNT(DISTINCT contact_id) AS contacts FROM {$wpdb->prefix}ppsgen_form_submits WHERE {$where} GROUP BY `key` ORDER BY {$order} LIMIT {$limit}", $args);
    return ['from' => $from, 'to' => $to, 'by' => $by, 'rows' => $rows];
  },
]);

CesAiPpsgen::add('analytics-emails', [
  'module' => 'reports',
  'label' => 'Email analytics by link, time and step',
  'description' => 'Opens and clicks of newsletters and automations (scanner hits left out) broken down by: link (which links get clicked), hour of day and weekday (when people open — the best time to send), day, the campaign, or the step of an automation (sent, opened, clicked, unsubscribed per step — where people drop off).',
  'input' => array_merge(['campaign_id' => $S::int('Only this newsletter or automation.'), 'by' => $S::enum(['link', 'hour', 'weekday', 'day', 'campaign', 'step'], 'Break down by (default hour).')], $period),
  'run' => function ($a) use ($A) {
    global $wpdb;
    $p = $wpdb->prefix;
    list($from, $to) = $A::period($a);
    $by = (string) ($a['by'] ?? 'hour');
    // people only: no scanners, no mail apps that open every email by themselves
    $where = "e.is_suspicious = 0 AND (e.event_type = 'click' OR COALESCE(e.user_agent, '') <> 'Mozilla/5.0') AND e.created_at >= %s AND e.created_at <= %s";
    $args = [$from, $to];
    if (!empty($a['campaign_id'])) {
      $where .= ' AND e.chain_id = %d';
      $args[] = (int) $a['campaign_id'];
    }
    $limit = (int) ($a['limit'] ?? 30);
    if ($by === 'step') {
      $chain = (int) ($a['campaign_id'] ?? 0);
      if (!$chain) {
        return new WP_Error('invalid_input', __('by step needs campaign_id.', 'popup-by-supsystic'));
      }
      $steps = [];
      $all = CesAiCampaignsPpsgen::steps($chain);
      $numbers = CesEmailStatsPpsgen::steps(array_column($all, 'id'), $from, $to);
      foreach ($all as $s) {
        $sid = (int) $s['id'];
        $n = $numbers[$sid];
        $exited = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT contact_id) FROM {$p}ppsgen_eca_flow_logs WHERE step_id = %d AND status = 'exit' AND run_at >= %s AND run_at <= %s", $sid, $from, $to));
        $steps[] = ['step_id' => $sid, 'name' => (string) $s['name'], 'subject' => (string) ($s['settings']['email_subject'] ?? ''), 'sent' => $n['sent'], 'delivered' => $n['delivered'], 'opened' => $n['opened'], 'opened_by_mail_app_only' => $n['app'], 'clicked' => $n['clicked'], 'unsubscribed' => $n['unsub'], 'left' => $exited, 'open_rate' => $n['delivered'] ? round($n['opened'] / $n['delivered'] * 100, 1) : null, 'click_rate' => $n['delivered'] ? round($n['clicked'] / $n['delivered'] * 100, 1) : null];
      }
      return ['from' => $from, 'to' => $to, 'by' => 'step', 'steps' => $steps];
    }
    if ($by === 'link') {
      $rows = $A::group("SELECT SUBSTRING_INDEX(e.clicked_url, '?', 1) AS `key`, COUNT(*) AS clicks, COUNT(DISTINCT e.contact_id) AS people FROM {$p}ppsgen_eca_step_events e WHERE {$where} AND e.event_type = 'click' AND e.clicked_url <> '' GROUP BY `key` ORDER BY clicks DESC LIMIT {$limit}", $args);
    } else {
      $key = $by === 'campaign' ? 'e.chain_id' : $A::timeKey($by, 'e.created_at');
      $order = $by === 'campaign' ? 'opens DESC' : '`key` ASC';
      $rows = $A::group("SELECT {$key} AS `key`, SUM(e.event_type = 'open') AS opens, SUM(e.event_type = 'click') AS clicks, COUNT(DISTINCT e.contact_id) AS people FROM {$p}ppsgen_eca_step_events e WHERE {$where} GROUP BY `key` ORDER BY {$order} LIMIT {$limit}", $args);
    }
    return ['from' => $from, 'to' => $to, 'by' => $by, 'rows' => $rows];
  },
]);

CesAiPpsgen::add('analytics-contacts', [
  'module' => 'reports',
  'label' => 'Contact analytics',
  'description' => 'Contacts: growth by day, week or month; where they came from (form, partial form, import, WooCommerce, WordPress users, admin, AI…); engagement states (hot, medium, warm, cold, unsubscribed, bounced, inactive); "sleeping" contacts with no open, click or form entry for N days; the most used tags.',
  'input' => array_merge(['growth_by' => $S::enum(['day', 'week', 'month'], 'Growth step (default week).'), 'sleeping_days' => $S::int('No activity for this many days = sleeping (default 90).', ['minimum' => 7, 'maximum' => 1000])], $period),
  'run' => function ($a) use ($A) {
    global $wpdb;
    $p = $wpdb->prefix;
    list($from, $to) = $A::period(array_merge(['days' => 180], $a));
    $by = (string) ($a['growth_by'] ?? 'week');
    $growth = $A::group('SELECT ' . $A::timeKey($by, 'created_at') . " AS `key`, COUNT(*) AS new_contacts FROM {$p}ppsgen_contacts WHERE created_at >= %s AND created_at <= %s GROUP BY `key` ORDER BY `key` ASC", [$from, $to]);
    $sources = $A::group("SELECT l.initiator AS `key`, COUNT(*) AS contacts FROM {$p}ppsgen_contact_fields_logs l INNER JOIN (SELECT contact_id, MIN(id) AS first_id FROM {$p}ppsgen_contact_fields_logs GROUP BY contact_id) f ON f.first_id = l.id INNER JOIN {$p}ppsgen_contacts c ON c.id = l.contact_id WHERE c.created_at >= %s AND c.created_at <= %s GROUP BY l.initiator ORDER BY contacts DESC", [$from, $to]);
    $states = null;
    if (CesAiCesPpsgen::need('ContactStatesPpsgen', 'modules/contact/states.php') && method_exists('ContactStatesPpsgen', 'counts')) {
      $states = ContactStatesPpsgen::counts(CesAiCesPpsgen::contactsFree());
    }
    $days = (int) ($a['sleeping_days'] ?? 90);
    $since = gmdate('Y-m-d H:i:s', current_time('timestamp') - $days * DAY_IN_SECONDS);
    $sleeping = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}ppsgen_contacts c WHERE c.created_at < %s AND NOT EXISTS (SELECT 1 FROM {$p}ppsgen_eca_step_events e WHERE e.contact_id = c.id AND e.is_suspicious = 0 AND e.created_at >= %s) AND NOT EXISTS (SELECT 1 FROM {$p}ppsgen_form_submits s WHERE s.contact_id = c.id AND s.created_date >= %s)", $since, $since, $since));
    $tags = $A::group("SELECT t.slug AS `key`, COUNT(DISTINCT ct.contact_id) AS contacts FROM {$p}ppsgen_contact_to_tags ct INNER JOIN {$p}ppsgen_contact_tags t ON t.id = ct.tag_id GROUP BY t.id ORDER BY contacts DESC LIMIT 15", []);
    $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}ppsgen_contacts");
    return ['total' => $total, 'from' => $from, 'to' => $to, 'growth' => $growth, 'sources' => $sources, 'states' => $states, 'sleeping' => ['days' => $days, 'contacts' => $sleeping, 'share' => $total ? round($sleeping / $total * 100, 1) : null, 'find_them' => 'contacts-search state=inactive or cold'], 'top_tags' => $tags];
  },
]);

CesAiPpsgen::add('analytics-ab', [
  'module' => 'reports',
  'label' => 'A/B test results',
  'description' => 'Every A/B test of popups and forms (each variant\'s views, conversions and rate, the z-score against the leader, whether the difference is significant at 95%) and the subject tests of newsletters. With few views it says the data is not enough yet.',
  'run' => function () use ($A, $C) {
    global $wpdb;
    $tests = [];
    if ($C::need('CesAbPpsgen', 'modules/popup/ab.php')) {
      foreach ((array) $wpdb->get_results("SELECT mod_slug, mod_obj_id FROM {$wpdb->prefix}ppsgen_options WHERE option_group = 'ab' AND option_name = 'config'", ARRAY_A) as $r) {
        $kind = (string) $r['mod_slug'];
        $id = (int) $r['mod_obj_id'];
        $c = CesAbPpsgen::config($id, $kind);
        if (empty($c['variants'])) {
          continue;
        }
        $items = [];
        $goal = CesAbPpsgen::goal($id, $kind);
        foreach (CesAbPpsgen::pool($id, $c, $kind) as $pid) {
          $items[$pid] = ['id' => $pid] + CesAbPpsgen::stats($pid, $kind, $goal);
        }
        $lead = null;
        foreach ($items as $pid => $it) {
          if ($lead === null || $it['conv'] > $items[$lead]['conv']) {
            $lead = $pid;
          }
        }
        foreach ($items as $pid => &$it) {
          if ($pid !== $lead) {
            $it['z_vs_leader'] = $A::z((int) $items[$lead]['acted'], (int) $items[$lead]['base'], (int) $it['acted'], (int) $it['base']);
            $it['significant'] = $it['z_vs_leader'] !== null && $it['z_vs_leader'] >= 1.96 && $it['base'] >= $c['min'] && $items[$lead]['base'] >= $c['min'];
          }
        }
        unset($it);
        $tests[] = ['kind' => $kind, 'id' => $id, 'counted_by' => $kind === 'form' ? 'submit' : $goal, 'on' => (bool) $c['on'], 'auto' => (bool) $c['auto'], 'min_views' => (int) $c['min'], 'winner' => (int) $c['winner'], 'leader' => $lead, 'items' => array_values($items), 'enough_data' => min(array_column($items, 'base') ?: [0]) >= $c['min']];
      }
    }
    $subjects = [];
    $m = CesAiCampaignsPpsgen::m();
    foreach ((array) $m->getNewsletterIds() as $nid) {
      $t = method_exists($m, 'getSubjectTest') ? $m->getSubjectTest((int) $nid) : null;
      if (!empty($t) && !empty($t['variants'] ?? $t['subjects'] ?? null)) {
        $subjects[] = ['newsletter_id' => (int) $nid, 'test' => $t];
      }
    }
    return ['popup_form_tests' => $tests, 'subject_tests' => $subjects];
  },
]);
