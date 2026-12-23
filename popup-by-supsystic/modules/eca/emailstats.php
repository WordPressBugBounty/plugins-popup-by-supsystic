<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.2: the numbers of emails, the same in the Stats of a newsletter, an automation and a step, on their cards and
 * lists, in Reports and for the AI. Always people: one person counts once for one email.
 *
 * sent = the mail server took it: queued (the log's "success"), not in the queue any more and not refused. A webhook step is
 * not an email. Bounced = the address failed within 14 days after this email, the last one the person got. Delivered = sent
 * without bounced; every share is of the delivered. Opened = a person opened it or clicked (a click is an open). App = only a
 * mail app that loads every picture opened it. Robot = only a security scanner did. Quiet = got it, and neither a person
 * nor a mail app opened it. Sale = a paid order after a click.
 *
 * The old log is read, never rewritten: the last step used to be logged twice (success and success_finished), a refusal
 * after the success, a webhook as a success.
 */
final class CesEmailStatsPpsgen
{
  const BOUNCE_DAYS = 14;
  const REPLY_DAYS = 14;
  const AFTER_CLICK = "('browser_token', 'email_last_click', 'manual')";
  const PAID = "('paid', 'completed')";
  const NONE = ['sent' => 0, 'bounced' => 0, 'delivered' => 0, 'opened' => 0, 'app' => 0, 'robot' => 0, 'clicked' => 0, 'unsub' => 0, 'quiet' => 0, 'letters' => 0];

  private static $primed = [];
  private static $bounces = null;

  // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- names of our own tables, integers and prepared dates

  /** "e.step_id IN (1,2)"; no ids = every email of the site */
  private static function scope(string $alias, string $by, array $ids): string
  {
    $ids = array_filter(array_map('intval', $ids));
    return $ids ? "{$alias}." . ($by === 'step_id' ? 'step_id' : 'chain_id') . ' IN (' . implode(',', $ids) . ')' : "{$alias}.chain_id > 0";
  }

  /** The log entry of an email that was given to the mail server */
  private static function isEmail(string $alias): string
  {
    return "({$alias}.status = 'success' AND COALESCE({$alias}.message, '') NOT LIKE 'Webhook%')";
  }

  /** SQL: the emails people got (step_id, contact_id, chain_id, sent_at), in the order of nothing; from/to = when sent */
  private static function lettersSql(string $by, array $ids, string $from = '', string $to = ''): string
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $email = self::isEmail('l');
    $when = $from !== '' ? $wpdb->prepare(' AND l.run_at >= %s', $from) : '';
    $until = $to !== '' ? $wpdb->prepare(' AND sent_at <= %s', $to) : '';
    return "SELECT l.step_id, l.contact_id, MAX(l.chain_id) AS chain_id, MAX(CASE WHEN {$email} THEN l.run_at END) AS sent_at
      FROM {$p}ppsgen_eca_flow_logs l LEFT JOIN (SELECT step_id, contact_id, COUNT(*) AS n FROM {$p}ppsgen_eca_mail_queue GROUP BY step_id, contact_id) q ON q.step_id = l.step_id AND q.contact_id = l.contact_id
      WHERE " . self::scope('l', $by, $ids) . " AND l.step_id > 0 AND l.status IN ('success', 'error'){$when}
      GROUP BY l.step_id, l.contact_id
      HAVING SUM(CASE WHEN {$email} THEN 1 ELSE 0 END) > SUM(CASE WHEN l.status = 'error' AND COALESCE(l.message, '') LIKE 'Not sent:%' THEN 1 ELSE 0 END) + COALESCE(MAX(q.n), 0){$until}";
  }

  /** SQL: these emails with what the person did: opened_at, clicked_at (NULL = did not), app, robot, unsub, bounced (0 / 1) */
  public static function peopleSql(string $by, array $ids, string $from = '', string $to = ''): string
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $app = $wpdb->prepare('%s', CesEmailEventsPpsgen::MAIL_APP);
    $human = "e.is_suspicious = 0 AND (e.event_type = 'click' OR COALESCE(e.user_agent, '') <> {$app})";
    $after = $from !== '' ? $wpdb->prepare(' AND e.created_at >= %s', $from) : '';
    $left = $from !== '' ? $wpdb->prepare(' AND u.run_at >= %s', $from) : '';
    $pairs = [];
    foreach (self::bounces() as $contact => $b) {
      if (!$ids || in_array($b[$by === 'step_id' ? 'step' : 'chain'], array_map('intval', $ids), true)) {
        $pairs[] = '(' . $b['step'] . ',' . (int) $contact . ')';
      }
    }
    $bounced = $pairs ? 'CASE WHEN (l.step_id, l.contact_id) IN (' . implode(',', $pairs) . ') THEN 1 ELSE 0 END' : '0';
    return "SELECT l.step_id, l.contact_id, l.chain_id, l.sent_at, {$bounced} AS bounced, o.opened_at, o.clicked_at, COALESCE(o.app, 0) AS app, COALESCE(o.robot, 0) AS robot, CASE WHEN n.contact_id IS NULL THEN 0 ELSE 1 END AS unsub, n.unsub_at
      FROM (" . self::lettersSql($by, $ids, $from, $to) . ") l
      LEFT JOIN (SELECT e.step_id, e.contact_id, MIN(CASE WHEN {$human} THEN e.created_at END) AS opened_at, MIN(CASE WHEN e.is_suspicious = 0 AND e.event_type = 'click' THEN e.created_at END) AS clicked_at,
          MAX(CASE WHEN e.is_suspicious = 0 AND e.event_type = 'open' AND e.user_agent = {$app} THEN 1 ELSE 0 END) AS app, MAX(e.is_suspicious) AS robot
        FROM {$p}ppsgen_eca_step_events e WHERE " . self::scope('e', $by, $ids) . "{$after} GROUP BY e.step_id, e.contact_id) o ON o.step_id = l.step_id AND o.contact_id = l.contact_id
      LEFT JOIN (SELECT u.step_id, u.contact_id, MIN(u.run_at) AS unsub_at FROM {$p}ppsgen_eca_flow_logs u WHERE " . self::scope('u', $by, $ids) . " AND u.status = 'unsubscribed'{$left} GROUP BY u.step_id, u.contact_id) n ON n.step_id = l.step_id AND n.contact_id = l.contact_id";
  }

  /** The sums of peopleSql() x, per email */
  const SUMS = 'COUNT(*) AS sent, COUNT(*) AS letters, SUM(x.bounced) AS bounced, SUM(x.opened_at IS NOT NULL) AS opened, SUM(x.opened_at IS NULL AND x.app = 1) AS app, SUM(x.opened_at IS NULL AND x.app = 0 AND x.robot = 1) AS robot, SUM(x.clicked_at IS NOT NULL) AS clicked, SUM(x.unsub) AS unsub, SUM(x.opened_at IS NULL AND x.app = 0 AND x.bounced = 0) AS quiet';

  private static function numbers(array $r): array
  {
    $n = array_map('intval', array_intersect_key($r, self::NONE)) + self::NONE;
    $n['delivered'] = max(0, $n['sent'] - $n['bounced']);
    return $n;
  }

  /** [step id => numbers] of emails sent from..to ("Y-m-d H:i:s", '' = all); $who = SQL over x, only these people */
  public static function steps(array $stepIds, string $from = '', string $to = '', string $who = ''): array
  {
    global $wpdb;
    $stepIds = array_values(array_unique(array_filter(array_map('intval', $stepIds))));
    $out = array_fill_keys($stepIds, self::NONE);
    if ($stepIds) {
      foreach ((array) $wpdb->get_results('SELECT x.step_id, ' . self::SUMS . ' FROM (' . self::peopleSql('step_id', $stepIds, $from, $to) . ') x' . ($who !== '' ? " WHERE {$who}" : '') . ' GROUP BY x.step_id', ARRAY_A) as $r) {
        $out[(int) $r['step_id']] = self::numbers($r);
      }
    }
    return $out;
  }

  /** [newsletter or automation => numbers]: people who got at least one email of it; letters = the emails themselves */
  public static function chains(array $chainIds, string $from = '', string $to = ''): array
  {
    global $wpdb;
    $chainIds = array_values(array_unique(array_filter(array_map('intval', $chainIds))));
    if ($from === '' && $to === '' && $chainIds && !array_diff($chainIds, array_keys(self::$primed))) {
      return array_intersect_key(self::$primed, array_flip($chainIds));
    }
    $out = array_fill_keys($chainIds, self::NONE);
    if ($chainIds) {
      $sql = 'SELECT y.chain_id, COUNT(*) AS sent, SUM(y.letters) AS letters, SUM(y.lost = y.letters) AS bounced, SUM(y.opened) AS opened, SUM(y.opened = 0 AND y.app = 1) AS app, SUM(y.opened = 0 AND y.app = 0 AND y.robot = 1) AS robot, SUM(y.clicked) AS clicked, SUM(y.unsub) AS unsub, SUM(y.opened = 0 AND y.app = 0 AND y.lost < y.letters) AS quiet
        FROM (SELECT x.chain_id, x.contact_id, COUNT(*) AS letters, SUM(x.bounced) AS lost, MAX(x.opened_at IS NOT NULL) AS opened, MAX(x.clicked_at IS NOT NULL) AS clicked, MAX(x.app) AS app, MAX(x.robot) AS robot, MAX(x.unsub) AS unsub
          FROM (' . self::peopleSql('chain_id', $chainIds, $from, $to) . ') x GROUP BY x.chain_id, x.contact_id) y GROUP BY y.chain_id';
      foreach ((array) $wpdb->get_results($sql, ARRAY_A) as $r) {
        $out[(int) $r['chain_id']] = self::numbers($r);
      }
    }
    return $out;
  }

  /** A list is about to ask for each of these one by one: read them together */
  public static function prime(array $chainIds): void
  {
    self::$primed = self::chains($chainIds) + self::$primed;
  }

  /** [day of sending => numbers] of a step or a newsletter / automation ($by: step_id, chain_id; no ids = the whole site) */
  public static function days(string $by, array $ids, string $from = '', string $to = ''): array
  {
    global $wpdb;
    $out = [];
    foreach ((array) $wpdb->get_results('SELECT DATE(x.sent_at) AS d, ' . self::SUMS . ' FROM (' . self::peopleSql($by, $ids, $from, $to) . ') x GROUP BY d ORDER BY d', ARRAY_A) as $r) {
      $out[(string) $r['d']] = self::numbers($r);
    }
    return $out;
  }

  /** Every email of the site sent in these days, as one line of numbers (people per email) */
  public static function total(string $from, string $to): array
  {
    $sum = self::NONE;
    foreach (self::days('chain_id', [], $from, $to) as $n) {
      foreach ($n as $k => $v) {
        $sum[$k] += $v;
      }
    }
    return $sum;
  }

  /** How many emails people opened and clicked in these days, whenever they were sent: ['opened', 'clicked'] */
  public static function activity(string $from, string $to = ''): array
  {
    global $wpdb;
    $app = $wpdb->prepare('%s', CesEmailEventsPpsgen::MAIL_APP);
    $until = $to !== '' ? $wpdb->prepare(' AND e.created_at < %s', $to) : '';
    $r = (array) $wpdb->get_row($wpdb->prepare("SELECT COUNT(DISTINCT e.contact_id, e.step_id) AS opened, COUNT(DISTINCT e.contact_id, CASE WHEN e.event_type = 'click' THEN e.step_id END) AS clicked FROM {$wpdb->prefix}ppsgen_eca_step_events e WHERE e.is_suspicious = 0 AND e.created_at >= %s", $from) . "{$until} AND (e.event_type = 'click' OR COALESCE(e.user_agent, '') <> {$app})", ARRAY_A);
    return ['opened' => (int) ($r['opened'] ?? 0), 'clicked' => (int) ($r['clicked'] ?? 0)];
  }

  // ---- what came back -----------------------------------------------------------------------------------------------------

  /** [contact => step, chain, at]: whose address failed, and the email that came back: the last one before it */
  public static function bounces(): array
  {
    global $wpdb;
    if (self::$bounces !== null) {
      return self::$bounces;
    }
    require_once PPSGEN_PLUGIN_DIR . 'modules/contact/bounce.php';
    $marks = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT mod_obj_id, option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'contact' AND option_group = %s AND option_name = %s", CesBouncePpsgen::GROUP, CesBouncePpsgen::NAME), ARRAY_A) as $r) {
      $at = strtotime((string) ((json_decode((string) $r['option_value'], true) ?: [])['at'] ?? ''));
      if ($at) {
        $marks[(int) $r['mod_obj_id']] = $at;
      }
    }
    self::$bounces = [];
    foreach (array_chunk(array_keys($marks), 1000) as $ids) {
      foreach ((array) $wpdb->get_results("SELECT l.contact_id, l.step_id, l.chain_id, l.run_at FROM {$wpdb->prefix}ppsgen_eca_flow_logs l WHERE l.contact_id IN (" . implode(',', $ids) . ') AND ' . self::isEmail('l') . ' ORDER BY l.run_at, l.id', ARRAY_A) as $l) {
        $contact = (int) $l['contact_id'];
        $sent = strtotime((string) $l['run_at']);
        if ($sent <= $marks[$contact] && $sent >= $marks[$contact] - self::BOUNCE_DAYS * DAY_IN_SECONDS) {
          self::$bounces[$contact] = ['step' => (int) $l['step_id'], 'chain' => (int) $l['chain_id'], 'at' => (string) $l['run_at']];
        }
      }
    }
    return self::$bounces;
  }

  /** Does CES read a mailbox: without one nobody knows what bounced or was answered */
  public static function hasMailbox(): bool
  {
    $dashboard = FramePpsgen::getInstance()->getModule('dashboard');
    $model = $dashboard ? $dashboard->getModel() : null;
    foreach ($model && method_exists($model, 'getMailConfigs') ? (array) $model->getMailConfigs() : [] as $config) {
      if (!empty($config['settings']['auto_bounce_enabled']) && $model->mailConfigSupportsAutoBounce($config)) {
        return true;
      }
    }
    return false;
  }

  /** SQL: who answered within 14 days, the answer belongs to the last email the person got before it: step_id, contact_id, at */
  public static function repliesSql(string $by, array $ids, string $from = '', string $to = ''): string
  {
    global $wpdb;
    $p = $wpdb->prefix;
    return 'SELECT l.step_id, l.contact_id, MIN(i.received_at) AS at FROM (' . self::lettersSql($by, $ids, $from, $to) . ") l
      INNER JOIN {$p}ppsgen_eca_contact_incoming_emails i ON i.contact_id = l.contact_id AND i.received_at >= l.sent_at AND i.received_at <= DATE_ADD(l.sent_at, INTERVAL " . self::REPLY_DAYS . " DAY)
      WHERE NOT EXISTS (SELECT 1 FROM {$p}ppsgen_eca_flow_logs k WHERE k.contact_id = l.contact_id AND k.run_at > l.sent_at AND k.run_at <= i.received_at AND k.step_id <> l.step_id AND " . self::isEmail('k') . ') GROUP BY l.step_id, l.contact_id';
  }

  // ---- who did not get it ------------------------------------------------------------------------------------------------

  /** SQL: people who passed an email without getting it: step_id, contact_id, log_id (the entry that says why) */
  public static function notSentSql(string $by, array $ids, string $from = '', string $to = ''): string
  {
    global $wpdb;
    $when = ($from !== '' ? $wpdb->prepare(' AND g.run_at >= %s', $from) : '') . ($to !== '' ? $wpdb->prepare(' AND g.run_at <= %s', $to) : '');
    return "SELECT g.step_id, g.contact_id, MAX(g.id) AS log_id FROM {$wpdb->prefix}ppsgen_eca_flow_logs g
      LEFT JOIN (" . self::lettersSql($by, $ids) . ') l ON l.step_id = g.step_id AND l.contact_id = g.contact_id
      WHERE ' . self::scope('g', $by, $ids) . " AND g.step_id > 0 AND (g.status = 'skipped' OR (g.status = 'error' AND COALESCE(g.message, '') LIKE 'Not sent:%')){$when} AND l.contact_id IS NULL
      GROUP BY g.step_id, g.contact_id";
  }

  /** [step id => [reason => people]]; $who = SQL over x, only these people */
  public static function notSent(string $by, array $ids, string $from = '', string $to = '', string $who = ''): array
  {
    global $wpdb;
    $out = [];
    foreach ((array) $wpdb->get_results("SELECT x.step_id, COALESCE(m.message, '') AS why, COUNT(*) AS n FROM (" . self::notSentSql($by, $ids, $from, $to) . ") x INNER JOIN {$wpdb->prefix}ppsgen_eca_flow_logs m ON m.id = x.log_id" . ($who !== '' ? " WHERE {$who}" : '') . ' GROUP BY x.step_id, why', ARRAY_A) as $r) {
      $why = self::reason((string) $r['why']);
      $out[(int) $r['step_id']][$why] = ($out[(int) $r['step_id']][$why] ?? 0) + (int) $r['n'];
    }
    foreach ($out as $step => $list) {
      arsort($list);
      $out[$step] = $list;
    }
    return $out;
  }

  /** The kind of a log entry "not sent" */
  public static function reason(string $message): string
  {
    foreach ([['date', 'the date field'], ['date', 'already passed'], ['bounce', 'email bounced'], ['limit', 'beyond the'], ['refused', 'refused'], ['noemail', 'no email'], ['address', 'email address'], ['broken', 'put together']] as [$key, $words]) {
      if (stripos($message, $words) !== false) {
        return $key;
      }
    }
    return 'rules';
  }

  /** "bounced before", "no email"… for a line like "21 bounced before · 9 no email" */
  public static function reasonText(string $key): string
  {
    $all = [
      'bounce' => __('bounced before', 'popup-by-supsystic'),
      'limit' => __('over the 500 contacts of the Free plan', 'popup-by-supsystic'),
      'refused' => __('refused by the mail server', 'popup-by-supsystic'),
      'noemail' => __('no email', 'popup-by-supsystic'),
      'address' => __('wrong address', 'popup-by-supsystic'),
      'broken' => __('the email could not be built', 'popup-by-supsystic'),
      'date' => __('no date or it has passed', 'popup-by-supsystic'),
      'rules' => __('did not match the rules of the email', 'popup-by-supsystic'),
    ];
    return $all[$key] ?? $all['rules'];
  }

  // ---- one email ----------------------------------------------------------------------------------------------------------

  /** When people opened and clicked after the email came to them: 24 columns of 2 hours, and how many came later */
  public static function hours(int $stepId): array
  {
    global $wpdb;
    $out = ['open' => array_fill(0, 24, 0), 'click' => array_fill(0, 24, 0), 'openLater' => 0, 'clickLater' => 0];
    foreach (['open' => 'opened_at', 'click' => 'clicked_at'] as $what => $at) {
      foreach ((array) $wpdb->get_results("SELECT LEAST(24, GREATEST(0, FLOOR(TIMESTAMPDIFF(SECOND, x.sent_at, x.{$at}) / 7200))) AS col, COUNT(*) AS n FROM (" . self::peopleSql('step_id', [$stepId]) . ") x WHERE x.{$at} IS NOT NULL GROUP BY col", ARRAY_A) as $r) {
        if ((int) $r['col'] === 24) {
          $out[$what . 'Later'] = (int) $r['n'];
        } else {
          $out[$what][(int) $r['col']] = (int) $r['n'];
        }
      }
    }
    return $out;
  }

  /** [address => people who clicked it], the most clicked first, in the emails sent since $from */
  public static function links(array $stepIds, string $from = ''): array
  {
    global $wpdb;
    $out = [];
    foreach ((array) $wpdb->get_results("SELECT e.clicked_url, COUNT(DISTINCT e.contact_id, e.step_id) AS n FROM {$wpdb->prefix}ppsgen_eca_step_events e INNER JOIN (" . self::lettersSql('step_id', $stepIds, $from) . ') l ON l.step_id = e.step_id AND l.contact_id = e.contact_id WHERE ' . self::scope('e', 'step_id', $stepIds) . " AND e.event_type = 'click' AND e.is_suspicious = 0 GROUP BY e.clicked_url ORDER BY n DESC LIMIT 200", ARRAY_A) as $r) {
      $address = self::address((string) $r['clicked_url']);
      $out[$address] = ($out[$address] ?? 0) + (int) $r['n'];
    }
    arsort($out);
    return $out;
  }

  /** "/shop/gifts/?size=2" of an address of this site: without the domain, the slash at the end and our own marks */
  public static function address(string $url): string
  {
    $parts = wp_parse_url(html_entity_decode($url, ENT_QUOTES));
    $path = '/' . trim((string) ($parts['path'] ?? ''), '/');
    $base = '/' . trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
    if ($base !== '/' && strpos($path . '/', $base . '/') === 0) {
      $path = '/' . ltrim(substr($path, strlen($base)), '/');
    }
    wp_parse_str((string) ($parts['query'] ?? ''), $query);
    foreach (array_keys($query) as $key) {
      if (preg_match('/^(utm_|ppsgen_)/', (string) $key)) {
        unset($query[$key]);
      }
    }
    return $path . ($path !== '/' && strpos(basename($path), '.') === false ? '/' : '') . ($query ? '?' . urldecode(http_build_query($query)) : '');
  }

  /** How many answered an email sent since $from */
  public static function replies(int $stepId, string $from = ''): int
  {
    global $wpdb;
    return (int) $wpdb->get_var('SELECT COUNT(*) FROM (' . self::repliesSql('step_id', [$stepId], $from) . ') r');
  }

  // ---- sales ----------------------------------------------------------------------------------------------------------------

  /** [id => orders, buyers, emails, values (currency => sum), helped (orders without a click, not part of them)] */
  public static function sales(string $by, array $ids, string $from = '', string $to = ''): array
  {
    global $wpdb;
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $out = array_fill_keys($ids, ['orders' => 0, 'buyers' => 0, 'emails' => 0, 'values' => [], 'helped' => 0]);
    if (!$ids || !FramePpsgen::getInstance()->core('installer')->exist('ppsgen_eca_conversions')) {
      return $out;
    }
    $by = $by === 'step_id' ? 'step_id' : 'chain_id';
    $when = ($from !== '' ? $wpdb->prepare(' AND c.converted_at >= %s', $from) : '') . ($to !== '' ? $wpdb->prepare(' AND c.converted_at <= %s', $to) : '');
    $where = "FROM {$wpdb->prefix}ppsgen_eca_conversions c WHERE " . self::scope('c', $by, $ids) . ' AND c.status IN ' . self::PAID . $when;
    $click = 'c.attribution_method IN ' . self::AFTER_CLICK;
    foreach ((array) $wpdb->get_results("SELECT c.{$by} AS id, SUM({$click}) AS orders, COUNT(DISTINCT CASE WHEN {$click} AND c.contact_id > 0 THEN c.contact_id END) AS buyers, COUNT(DISTINCT CASE WHEN {$click} THEN NULLIF(c.conversion_email, '') END) AS emails, SUM(c.attribution_method = 'email_recent_send') AS helped {$where} GROUP BY c.{$by}", ARRAY_A) as $r) {
      $out[(int) $r['id']] = ['orders' => (int) $r['orders'], 'buyers' => (int) $r['buyers'], 'emails' => (int) $r['emails'], 'values' => [], 'helped' => (int) $r['helped']];
    }
    foreach ((array) $wpdb->get_results("SELECT c.{$by} AS id, c.currency, SUM(c.value) AS v {$where} AND {$click} GROUP BY c.{$by}, c.currency ORDER BY c.currency", ARRAY_A) as $r) {
      $out[(int) $r['id']]['values'][(string) $r['currency']] = (float) $r['v'];
    }
    return $out;
  }

  /** The orders of a number in the Stats, for the list of conversions: their ids */
  public static function orderIds(string $kind, int $id, string $from, string $to): array
  {
    global $wpdb;
    $when = $from !== '' ? $wpdb->prepare(' AND c.converted_at >= %s', $from . ' 00:00:00') : '';
    return array_map('intval', (array) $wpdb->get_col("SELECT c.id FROM {$wpdb->prefix}ppsgen_eca_conversions c WHERE " . self::scope('c', $kind === 's' ? 'step_id' : 'chain_id', [$id]) . ' AND c.status IN ' . self::PAID . ' AND c.attribution_method IN ' . self::AFTER_CLICK . $when . $wpdb->prepare(' AND c.converted_at <= %s', $to . ' 23:59:59')));
  }

  /** The name and the Stats of a newsletter, automation ('a') or step ('s') */
  public static function source(string $kind, int $id): array
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $row = (array) $wpdb->get_row($wpdb->prepare($kind === 's' ? "SELECT name, chain_id FROM {$p}ppsgen_eca_chain_step WHERE id = %d" : "SELECT name, id AS chain_id FROM {$p}ppsgen_eca_chains WHERE id = %d", $id), ARRAY_A);
    return $row ? $row + ['url' => admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . (int) $row['chain_id'] . ($kind === 's' ? "&ces_step={$id}&ces_people=stats" : '&chain_edit_active_tab=stats'))] : [];
  }

  // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
}
