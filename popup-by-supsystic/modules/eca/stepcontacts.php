<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0 (B217): the people of one email step, by state, for the step's Contacts tab. The counts match the step
 * card (B220): waiting = flows waiting for this email, sent = emails sent, opened / clicked = distinct people
 * (suspicious opens and clicks left out), unsubscribed = flows that left from this email, bounced = people of this
 * step marked Bounced (B223).
 */
final class CesStepContactsPpsgen
{
  public const STATES = ['wait', 'sent', 'open', 'click', 'unsub', 'bounce'];
  public const PER_PAGE = 25;

  /** FROM / WHERE of a state, with the columns contact_id and at (one row = one list row) */
  private static function source(string $state, int $stepId, array $bounced): string
  {
    global $wpdb;
    $p = $wpdb->prefix;
    switch ($state) {
      case 'wait':
        return $wpdb->prepare("SELECT f.contact_id, f.next_run_at AS at, f.id AS rid, f.id AS fid FROM {$p}ppsgen_eca_flow f WHERE f.current_step_id = %d AND f.status = 'active' AND f.cron_status = 'waiting'", $stepId);
      case 'sent':
        return $wpdb->prepare("SELECT l.contact_id, l.run_at AS at, l.id AS rid, l.flow_id AS fid FROM {$p}ppsgen_eca_flow_logs l WHERE l.step_id = %d AND l.status = 'success'", $stepId);
      case 'open':
      case 'click':
        return $wpdb->prepare("SELECT e.contact_id, MAX(e.created_at) AS at, MAX(e.id) AS rid, MAX(e.flow_id) AS fid FROM {$p}ppsgen_eca_step_events e WHERE e.step_id = %d AND e.event_type = %s AND e.is_suspicious = 0 GROUP BY e.contact_id", $stepId, $state === 'open' ? 'open' : 'click');
      case 'unsub':
        return $wpdb->prepare("SELECT MAX(l.contact_id) AS contact_id, MAX(l.run_at) AS at, l.flow_id AS rid, l.flow_id AS fid FROM {$p}ppsgen_eca_flow_logs l WHERE l.step_id = %d AND l.status = 'unsubscribed' GROUP BY l.flow_id", $stepId);
      case 'bounce':
        if (!$bounced) {
          return "SELECT 0 AS contact_id, NULL AS at, 0 AS rid, 0 AS fid FROM DUAL WHERE 1 = 0";
        }
        $in = implode(',', array_map('intval', $bounced));
        // people this email went to (or who wait for it) that are Bounced now; at = when it last went to them
        return $wpdb->prepare(
          "SELECT x.contact_id, MAX(x.at) AS at, x.contact_id AS rid, MAX(x.fid) AS fid FROM (
            SELECT l.contact_id, CASE WHEN l.status = 'success' THEN l.run_at END AS at, l.flow_id AS fid FROM {$p}ppsgen_eca_flow_logs l WHERE l.step_id = %d AND l.contact_id IN ({$in})
            UNION ALL
            SELECT f.contact_id, NULL AS at, f.id AS fid FROM {$p}ppsgen_eca_flow f WHERE f.current_step_id = %d AND f.status = 'active' AND f.contact_id IN ({$in})
          ) x GROUP BY x.contact_id",
          $stepId,
          $stepId,
        );
    }
    return '';
  }

  private static function fieldIds(): array
  {
    global $wpdb;
    $rows = $wpdb->get_results("SELECT id, slug FROM {$wpdb->prefix}ppsgen_contact_fields WHERE slug IN ('email', 'first_name', 'last_name')", ARRAY_A);
    return array_map('intval', array_column((array) $rows, 'id', 'slug'));
  }

  private static function searchSql(string $search, array $fields): string
  {
    global $wpdb;
    $search = trim($search);
    if ($search === '') {
      return '';
    }
    $or = [];
    if (ctype_digit(ltrim($search, '#'))) {
      $or[] = $wpdb->prepare('q.contact_id = %d', (int) ltrim($search, '#'));
    }
    if ($fields) {
      $or[] = $wpdb->prepare(
        "q.contact_id IN (SELECT v.contact_id FROM {$wpdb->prefix}ppsgen_contact_field_values v WHERE v.field_id IN (" . implode(',', array_map('intval', $fields)) . ') AND v.value LIKE %s)',
        '%' . $wpdb->esc_like($search) . '%',
      );
    }
    return $or ? ' WHERE (' . implode(' OR ', $or) . ')' : '';
  }

  public static function get(int $stepId, string $state, string $search = '', int $page = 1): array
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $step = $wpdb->get_row($wpdb->prepare("SELECT id, chain_id FROM {$p}ppsgen_eca_chain_step WHERE id = %d", $stepId), ARRAY_A);
    if (!$step) {
      return [];
    }
    require_once PPSGEN_PLUGIN_DIR . 'modules/contact/bounce.php';
    $bounced = class_exists('CesBouncePpsgen') ? CesBouncePpsgen::ids() : [];
    $counts = [];
    foreach (self::STATES as $s) {
      $counts[$s] = (int) $wpdb->get_var('SELECT COUNT(*) FROM (' . self::source($s, $stepId, $bounced) . ') q');
    }
    if (!in_array($state, self::STATES, true)) {
      // the tab opened without a counter: the first state that has people
      $state = 'wait';
      foreach (self::STATES as $s) {
        if ($counts[$s] > 0) {
          $state = $s;
          break;
        }
      }
    }
    $fields = self::fieldIds();
    $where = self::searchSql($search, array_values($fields));
    $base = '(' . self::source($state, $stepId, $bounced) . ') q' . $where;
    $total = $where === '' ? $counts[$state] : (int) $wpdb->get_var("SELECT COUNT(*) FROM {$base}");
    $page = max(1, $page);
    $per = self::PER_PAGE;
    $order = $state === 'wait' ? 'q.at ASC, q.rid ASC' : 'q.at DESC, q.rid DESC';
    $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT q.contact_id, q.at, q.fid FROM {$base} ORDER BY {$order} LIMIT %d OFFSET %d", $per, ($page - 1) * $per), ARRAY_A);

    $ids = array_values(array_unique(array_filter(array_map('intval', array_column($rows, 'contact_id')))));
    $meta = [];
    if ($ids && $fields) {
      $vals = $wpdb->get_results(
        "SELECT contact_id, field_id, value FROM {$p}ppsgen_contact_field_values WHERE contact_id IN (" . implode(',', $ids) . ') AND field_id IN (' . implode(',', array_map('intval', $fields)) . ')',
        ARRAY_A,
      );
      $slugOf = array_flip($fields);
      foreach ((array) $vals as $v) {
        $meta[(int) $v['contact_id']][$slugOf[(int) $v['field_id']] ?? ''] = (string) $v['value'];
      }
    }
    // sent: did this person open / click this email (the list says so next to the date)
    $did = [];
    if ($ids && $state === 'sent') {
      foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT contact_id, MAX(event_type = 'open') o, MAX(event_type = 'click') c FROM {$p}ppsgen_eca_step_events WHERE step_id = %d AND is_suspicious = 0 AND contact_id IN (" . implode(',', $ids) . ') GROUP BY contact_id', $stepId), ARRAY_A) as $d) {
        $did[(int) $d['contact_id']] = ['open' => !empty($d['o']), 'click' => !empty($d['c'])];
      }
    }
    // quick actions (as in the automation's Contacts tab): the flow of each row and whether it still runs
    $fids = array_values(array_unique(array_filter(array_map('intval', array_column($rows, 'fid')))));
    $flowStatus = $fids ? array_column((array) $wpdb->get_results("SELECT id, status FROM {$p}ppsgen_eca_flow WHERE id IN (" . implode(',', $fids) . ')', ARRAY_A), 'status', 'id') : [];
    $chainId = (int) $step['chain_id'];
    $now = (int) current_time('timestamp');
    $fmt = get_option('date_format') . ' ' . get_option('time_format');
    $list = [];
    foreach ($rows as $r) {
      $cid = (int) $r['contact_id'];
      $m = $meta[$cid] ?? [];
      $ts = !empty($r['at']) && $r['at'] !== '0000-00-00 00:00:00' ? strtotime((string) $r['at']) : 0;
      if ($state === 'wait') {
        $when = !$ts || $ts <= $now ? __('due now', 'popup-by-supsystic') : sprintf(__('in %s', 'popup-by-supsystic'), human_time_diff($now, $ts));
      } else {
        $when = $ts ? sprintf(__('%s ago', 'popup-by-supsystic'), human_time_diff($ts, $now)) : '';
      }
      $list[] = [
        'id' => $cid,
        'email' => (string) ($m['email'] ?? ''),
        'name' => trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? '')),
        'url' => admin_url('admin.php?page=ppsgen&tab=contact_edit&id=' . $cid),
        'when' => $when,
        'date' => $ts ? date_i18n($fmt, $ts) : '',
        'open' => !empty($did[$cid]['open']),
        'click' => !empty($did[$cid]['click']),
        'bounced' => $state !== 'bounce' && in_array($cid, $bounced, true),
        'flow' => isset($flowStatus[(int) $r['fid']]) ? (int) $r['fid'] : 0,
        'flowActive' => ($flowStatus[(int) $r['fid']] ?? '') === 'active',
        'flowsUrl' => admin_url('admin.php?page=ppsgen&tab=eca_flows&filter_contact_id=' . $cid . '&filter_chain_id=' . $chainId),
        'logsUrl' => admin_url('admin.php?page=ppsgen&tab=eca_flows_logs&filter_contact_id=' . $cid . '&filter_chain_id=' . $chainId . '&filter_step_id=' . $stepId),
        'eventsUrl' => admin_url('admin.php?page=ppsgen&tab=eca_step_events&filter_contact_id=' . $cid . '&filter_chain_id=' . $chainId . '&filter_step_id=' . $stepId),
      ];
    }
    $chainOn = (int) $wpdb->get_var($wpdb->prepare("SELECT active FROM {$p}ppsgen_eca_chains WHERE id = %d", $chainId)) === 1;
    return [
      'state' => $state,
      'counts' => $counts,
      'total' => $total,
      'page' => $page,
      'more' => $page * $per < $total,
      'rows' => $list,
      'paused' => !$chainOn,
      // everyone in the flow on this step now (finished flows keep their last step), in the automation's Contacts tab
      'allUrl' => admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . $chainId . '&chain_edit_active_tab=contacts&contacts_filter_current_step_id=' . (int) $step['id'] . '&contacts_filter_status=active'),
    ];
  }
}
