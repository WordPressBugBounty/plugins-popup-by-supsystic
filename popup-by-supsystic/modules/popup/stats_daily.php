<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.2: the statistics of popups and forms by day, with their breakdowns (page, device, source, country, what was
 * clicked) and the people of any period.
 *
 * Storage: {prefix}ppsgen_stats_daily, counters only: one row per popup or form, breakdown, day and value. No IP address
 * and nothing that names a visitor. Every event adds to its rows in one INSERT ... ON DUPLICATE KEY UPDATE, so visitors
 * at the same moment never lose each other's counts. dim:
 *  - all      the whole day (val = '');
 *  - page     a path of this site, source a site, "utm:source / campaign" or "direct", device, country;
 *  - what     what was done: "action:See deals", "copy:SAVE20", "submit:12"; kind: click, phone, email, social, quiz, game,
 *             copy, video, submit, where conv = showings with at least one of that kind;
 *  - g:submit, g:click, g:copy   people who reached a goal of the popup (goal.php), like did: by the days since the last time;
 *  - field    a form left without sending: the name of the last field that was touched, never its value (a popup: its form
 *             was left there);
 *  - seen     views by the days since this browser's previous view (0-91, n = its first one); did: the same for actions;
 *  - mark     on / off / edit / ab (a test began) / abend (it ended): what the owner did that day. Never cut, kept by Reset
 *             Stats.
 *
 * People of a period [a..b] = the views of each day d whose previous view was before a, i.e. more than d - a days ago:
 * every person has exactly one such view in the period. The browser sends the seconds since its previous view, the days
 * are counted here, in the site's time zone.
 *
 * The time before this table (get_option(SINCE)) is in the popup's log and in ppsgen_popup_daily: oldLogSql().
 */
class CesStatsPpsgen
{
  const TABLE = 'ppsgen_stats_daily';
  const SINCE = 'ppsgen_stats_since';
  /** The last entry of the popup log at that moment */
  const LOG_ID = 'ppsgen_stats_log_id';
  /**
   * views, people (first time since the statistics began), acts (clicks, copied codes, videos), conv (showings with an
   * action or a send), actors (people who acted, first time), starts, sends, tries and fails (form), closes (a form:
   * started and left without sending), quick (closed within 4 seconds, nothing done), ms (time on screen)
   */
  const COLS = ['views', 'people', 'acts', 'conv', 'actors', 'starts', 'sends', 'tries', 'fails', 'closes', 'quick', 'ms'];
  /** Different values kept per popup and day: the address is public, its answers must not grow the table */
  const LIMITS = ['page' => 100, 'source' => 50, 'what' => 60, 'field' => 60];
  const KINDS = ['click', 'phone', 'email', 'social', 'quiz', 'game', 'copy', 'video', 'submit'];
  const OTHER = '(other)';
  const DIRECT = 'direct';
  /** The longest gap kept: a period is 90 days at most */
  const GAP_MAX = 91;
  /** Entries a popup's log takes in a day; the counters above go on */
  const LOG_PER_DAY = 2000;
  const DEVICES = ['mobile', 'tablet', 'desktop'];
  const MARKS = ['on', 'off', 'edit', 'ab', 'abend'];

  public static function table(): string
  {
    global $wpdb;
    return $wpdb->prefix . self::TABLE;
  }

  public static function register(): void
  {
    add_action('ppsgen_popup_stats_reset', static function ($id) {
      self::reset('p', (int) $id);
    });
    add_action('ppsgen_popup_deleted', static function ($id) {
      self::delete('p', (int) $id);
    });
    add_action('ppsgen_popup_active_changed', static function ($id, $on) {
      self::mark('p', (int) $id, $on ? 'on' : 'off');
    }, 10, 2);
    add_action('ppsgen_form_active_changed', static function ($id, $on) {
      self::mark('f', (int) $id, $on ? 'on' : 'off');
    }, 10, 2);
  }

  /** The table is there (made on first use: a new empty table, nothing is moved or converted) */
  public static function ready(): bool
  {
    return self::since() !== '' || self::install();
  }

  /** "Y-m-d H:i:s" (site time) from when everything is counted here, '' = the table is not there */
  public static function since(): string
  {
    return (string) get_option(self::SINCE, '');
  }

  public static function install(): bool
  {
    global $wpdb;
    $table = self::table();
    $cols = '';
    foreach (self::COLS as $col) {
      $cols .= "`{$col}` " . ($col === 'ms' ? 'BIGINT(20)' : 'INT(10)') . ' UNSIGNED NOT NULL DEFAULT 0, ';
    }
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- names from this class
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$table} (
      `kind` CHAR(1) NOT NULL,
      `obj_id` BIGINT(20) UNSIGNED NOT NULL,
      `dim` VARCHAR(8) NOT NULL,
      `stat_date` DATE NOT NULL,
      `val` VARCHAR(190) NOT NULL DEFAULT '',
      {$cols}
      PRIMARY KEY (`kind`, `obj_id`, `dim`, `stat_date`, `val`)
    ) " . $wpdb->get_charset_collate());
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    $ok = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    $lastEntry = $ok ? (int) $wpdb->get_var("SELECT MAX(id) FROM {$wpdb->prefix}ppsgen_popup_submits") : 0;
    $wpdb->suppress_errors($suppress);
    if ($ok && self::since() === '') {
      update_option(self::LOG_ID, $lastEntry, true);
      update_option(self::SINCE, current_time('mysql'), true);
      self::findPopupsOfSends();
    }
    return $ok;
  }

  /**
   * Once, with the table: CES PRO 2.3.0 - 2.3.1 did not keep the popup a form was sent from. The popup's own log did: the
   * same form, the same address, within seconds. Only a send and an entry that have nobody else to go with are a pair;
   * every other send stays without a popup (the form may be on a page as well).
   */
  protected static function findPopupsOfSends(): void
  {
    global $wpdb;
    $since = (string) get_option('ppsgen_form_submits_popup_since', '');
    if ($since === '') {
      return;
    }
    $suppress = $wpdb->suppress_errors(true);
    $sends = (array) $wpdb->get_results($wpdb->prepare("SELECT id, form_id, ip, created_date FROM {$wpdb->prefix}ppsgen_form_submits WHERE popup_id = 0 AND created_date >= %s AND ip <> '' ORDER BY id DESC LIMIT 5000", $since), ARRAY_A);
    $log = $sends ? (array) $wpdb->get_results($wpdb->prepare("SELECT id, popup_id, action_meta, ip, created_at FROM {$wpdb->prefix}ppsgen_popup_submits WHERE action_type = 'submit' AND created_at >= %s AND ip <> '' ORDER BY id DESC LIMIT 5000", $since), ARRAY_A) : [];
    $entries = [];
    foreach ($log as $row) {
      $entries[$row['action_meta'] . '|' . $row['ip']][(int) $row['id']] = [(int) $row['popup_id'], strtotime((string) $row['created_at'])];
    }
    $pairs = [];
    $taken = [];
    foreach ($sends as $send) {
      foreach ($entries[$send['form_id'] . '|' . $send['ip']] ?? [] as $entry => [$popupId, $at]) {
        if (abs($at - strtotime((string) $send['created_date'])) <= 10) {
          $pairs[(int) $send['id']][$entry] = $popupId;
          $taken[$entry] = ($taken[$entry] ?? 0) + 1;
        }
      }
    }
    foreach ($pairs as $send => $found) {
      if (count($found) === 1 && $taken[(int) key($found)] === 1) {
        $wpdb->update("{$wpdb->prefix}ppsgen_form_submits", ['popup_id' => (int) reset($found)], ['id' => $send], ['%d'], ['%d']);
      }
    }
    $wpdb->suppress_errors($suppress);
  }

  /**
   * SQL: the entries of a popup's log that are not in the counters here: versions before 2.3.2 kept an IP with each (also
   * when one of them is put back for a while); without one, the entries from before the table. By number and time, as the
   * site's time zone may change and an emptied table may give its numbers again.
   */
  public static function oldLogSql(): string
  {
    global $wpdb;
    return self::ready() ? $wpdb->prepare(' AND (ip IS NOT NULL OR (id <= %d AND created_at < %s))', (int) get_option(self::LOG_ID, 0), self::since()) : '';
  }

  // ---- who is counted ------------------------------------------------------------------------------------------------

  /** A visit: not an administrator or editor of the site, not a known bot */
  public static function counts(): bool
  {
    static $counts = [];
    $user = get_current_user_id();
    if (!isset($counts[$user])) {
      $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
      // "Cubot" is a phone
      $bot = $ua === '' || preg_match('~(?<!cu)bot\b|(?<!cu)bot[/;_-]|crawl|spider|slurp|mediapartners|facebookexternalhit|embedly|bingpreview|lighthouse|pagespeed|gtmetrix|pingdom|uptime|headless|phantomjs|python-|curl/|wget|scrapy|go-http~i', $ua);
      $counts[$user] = !$bot && !($user && (current_user_can('manage_options') || current_user_can('edit_others_posts')));
    }
    return (bool) apply_filters('ppsgen_stats_count_visit', $counts[$user]);
  }

  // ---- what a request says about the visit ------------------------------------------------------------------------------

  /** page, device, source and country of this request (sent by ppsgenStats.send(); the page also from the referrer) */
  public static function context(): array
  {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- the popup's or form's nonce is checked by the controller
    $page = isset($_POST['ppsgen_page']) && is_string($_POST['ppsgen_page']) ? esc_url_raw(wp_unslash($_POST['ppsgen_page'])) : '';
    $source = isset($_POST['ppsgen_src']) && is_string($_POST['ppsgen_src']) ? sanitize_text_field(wp_unslash($_POST['ppsgen_src'])) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    return [
      'page' => self::page($page !== '' ? $page : (string) wp_get_raw_referer()),
      'device' => self::device(),
      'source' => self::source($source),
      'country' => function_exists('ppsgen_visitor_country') ? ppsgen_visitor_country() : '',
    ];
  }

  protected static function host(string $url): string
  {
    return (string) preg_replace('/^www\./', '', strtolower((string) wp_parse_url($url, PHP_URL_HOST)));
  }

  protected static function ownHost(string $host): bool
  {
    $here = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
    return $host !== '' && in_array($host, [self::host(home_url('/')), self::host('http://' . $here)], true);
  }

  /** A path of this site ("/pricing/"), with the page's number on a site without pretty links; else OTHER */
  public static function page(string $url): string
  {
    if (!self::ownHost(self::host($url))) {
      return self::OTHER;
    }
    $path = rawurldecode((string) wp_parse_url($url, PHP_URL_PATH));
    $path = trim((string) preg_replace('/[\x00-\x1F\x7F<>"]+/', '', wp_check_invalid_utf8($path, true)));
    wp_parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);
    foreach (['p', 'page_id', 'cat'] as $key) {
      if (isset($query[$key]) && is_string($query[$key]) && ctype_digit($query[$key])) {
        $path .= "?{$key}=" . (int) $query[$key];
        break;
      }
    }
    return $path === '' ? '/' : $path;
  }

  /** The site a visit came from, "utm:source / campaign", or "direct" */
  public static function source(string $source): string
  {
    if (strpos($source, 'utm:') === 0) {
      $name = trim(mb_substr(substr($source, 4), 0, 100));
      return $name === '' ? self::DIRECT : 'utm:' . $name;
    }
    $host = (string) preg_replace('/^(www|m|l|lm)\.(?=[^.]+\.)/', '', strtolower($source));
    return !preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host) || strlen($host) > 100 || self::ownHost($host) ? self::DIRECT : $host;
  }

  public static function device(): string
  {
    if (!class_exists('PopupGeoPpsgen') && is_file(__DIR__ . '/geo/geo.php')) {
      require_once __DIR__ . '/geo/geo.php';
    }
    $device = class_exists('PopupGeoPpsgen') && method_exists('PopupGeoPpsgen', 'device') ? PopupGeoPpsgen::device() : '';
    return in_array($device, self::DEVICES, true) ? $device : 'desktop';
  }

  // ---- people --------------------------------------------------------------------------------------------------------

  /** Seconds since this browser's previous view or action, as sent; null = never before */
  public static function ago($raw): ?int
  {
    return is_scalar($raw) && preg_match('/^\d{1,10}$/', (string) $raw) ? (int) $raw : null;
  }

  /** The same in the site's days, for dim seen / did */
  public static function gap(?int $ago): string
  {
    if ($ago === null) {
      return 'n';
    }
    $now = current_datetime();
    $before = $now->setTimestamp($now->getTimestamp() - $ago);
    return (string) min(self::GAP_MAX, (int) $before->setTime(0, 0)->diff($now->setTime(0, 0))->days);
  }

  /** Not counted yet in the statistics of this popup or form (they may have been reset since that view) */
  public static function isNew(string $kind, int $id, ?int $ago): bool
  {
    return $ago === null || time() - $ago < (int) self::option($kind, $id, 'reset_at');
  }

  // ---- counting -------------------------------------------------------------------------------------------------------

  /**
   * Adds to the counters of one popup ('p') or form ('f'): $inc = [column => how many], $context = the breakdown values
   * (context(), what, seen, did, field); kind = the kind of an action, kind_first = the first of it in this showing.
   */
  public static function record(string $kind, int $id, array $inc, array $context): bool
  {
    $inc = array_filter(array_map('intval', array_intersect_key($inc, array_flip(self::COLS))), static function ($n) {
      return $n > 0;
    });
    if ($id <= 0 || !$inc || !in_array($kind, ['p', 'f'], true) || !self::ready()) {
      return false;
    }
    global $wpdb;
    $table = self::table();
    $day = current_time('Y-m-d');
    $suppress = $wpdb->suppress_errors(true);
    $values = [];
    foreach (['page', 'source', 'device', 'country', 'what', 'seen', 'did', 'field'] as $dim) {
      $value = (string) ($context[$dim] ?? '');
      if ($value === '') {
        continue;
      }
      $value = $wpdb->strip_invalid_text_for_column($table, 'val', mb_substr($value, 0, 190));
      $values[$dim] = is_string($value) && trim($value) !== '' ? trim($value) : self::OTHER;
    }
    $ok = self::add($kind, $id, $day, ['all' => ''] + self::within($kind, $id, $day, $values), $inc);
    if ($ok && in_array($context['kind'] ?? '', self::KINDS, true)) {
      unset($inc['conv'], $inc['actors']);
      self::add($kind, $id, $day, ['kind' => $context['kind']], $inc + (empty($context['kind_first']) ? [] : ['conv' => 1]));
    }
    if (!$ok && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
      // The table went away: made again on the next event
      delete_option(self::SINCE);
    }
    $wpdb->suppress_errors($suppress);
    return $ok;
  }

  /** A goal of the popup was reached in this showing; $ago = seconds since this browser reached it before */
  public static function reach(int $popupId, string $goal, ?int $ago): void
  {
    global $wpdb;
    if ($popupId > 0 && $goal !== '' && self::ready()) {
      $suppress = $wpdb->suppress_errors(true);
      self::add('p', $popupId, current_time('Y-m-d'), ['g:' . $goal => self::isNew('p', $popupId, $ago) ? 'n' : self::gap($ago)], ['conv' => 1]);
      $wpdb->suppress_errors($suppress);
    }
  }

  /** People who reached it in the days from..to, each once ('' = since the statistics began) */
  public static function reached(int $popupId, string $goal, string $from = '', string $to = ''): int
  {
    global $wpdb;
    if ($popupId <= 0 || !self::ready()) {
      return 0;
    }
    $first = $from === '' ? "val = 'n'" : $wpdb->prepare("(val = 'n' OR CAST(val AS UNSIGNED) > DATEDIFF(stat_date, %s))", $from);
    return (int) (self::rows('SELECT SUM(conv) AS n FROM ' . self::table() . ' WHERE ' . self::where('p', [$popupId], 'g:' . $goal, $from, $to) . " AND {$first}")[0]['n'] ?? 0);
  }

  /** The form of a popup was left without sending at this field (the closes of the popup itself are another thing) */
  public static function left(int $popupId, string $field): void
  {
    global $wpdb;
    if ($popupId > 0 && $field !== '' && self::ready()) {
      $day = current_time('Y-m-d');
      $suppress = $wpdb->suppress_errors(true);
      self::add('p', $popupId, $day, self::within('p', $popupId, $day, ['field' => mb_substr($field, 0, 190)]), ['closes' => 1]);
      $wpdb->suppress_errors($suppress);
    }
  }

  /** The same numbers to several rows of a day: [dim => val] */
  protected static function add(string $kind, int $id, string $day, array $values, array $inc): bool
  {
    global $wpdb;
    $rows = [];
    foreach ($values as $dim => $value) {
      $rows[] = $wpdb->prepare('(%s, %d, %s, %s, %s', $kind, $id, $dim, $day, $value) . ', ' . implode(', ', $inc) . ')';
    }
    $add = [];
    foreach ($inc as $col => $n) {
      $add[] = "`{$col}` = `{$col}` + {$n}";
    }
    $sql = 'INSERT INTO ' . self::table() . " (kind, obj_id, dim, stat_date, val, `" . implode('`, `', array_keys($inc)) . '`) VALUES ' . implode(', ', $rows) . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $add);
    // two visitors writing the same rows may stop each other once (a deadlock): tried again
    for ($try = 0, $ok = false; $try < 3 && $ok === false; $try++) {
      // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above, numbers and column names from COLS
      $ok = $wpdb->query($sql);
    }
    return $ok !== false;
  }

  /** The values, with OTHER in place of a new one when the popup has as many different ones today as LIMITS allows */
  protected static function within(string $kind, int $id, string $day, array $values): array
  {
    global $wpdb;
    $check = array_intersect_key($values, self::LIMITS);
    if (!$check) {
      return $values;
    }
    $known = [];
    foreach ($check as $dim => $value) {
      $known[] = $wpdb->prepare('(dim = %s AND val = %s)', $dim, $value);
    }
    $dims = "'" . implode("', '", array_keys($check)) . "'";
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- prepared above
    $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT dim, COUNT(*) AS n, MAX(' . str_replace('%', '%%', implode(' OR ', $known)) . ') AS known FROM ' . self::table() . " WHERE kind = %s AND obj_id = %d AND dim IN ({$dims}) AND stat_date = %s GROUP BY dim", $kind, $id, $day), ARRAY_A);
    foreach ($rows as $row) {
      if (!(int) $row['known'] && (int) $row['n'] >= self::LIMITS[$row['dim']]) {
        // what was done keeps its type: "action:(other)", "copy:(other)"
        $values[$row['dim']] = ($row['dim'] === 'what' ? strtok($values['what'], ':') . ':' : '') . self::OTHER;
      }
    }
    return $values;
  }

  /** The popup's log takes this entry: not more than LOG_PER_DAY a day */
  public static function logHasRoom(int $popupId): bool
  {
    $today = current_time('Y-m-d');
    $day = self::totals('p', [$popupId], $today, $today)[$popupId] ?? [];
    return (int) ($day['acts'] ?? 0) + (int) ($day['sends'] ?? 0) <= self::LOG_PER_DAY;
  }

  /** An all-time counter in ppsgen_options (group stats), added to in the database itself */
  public static function bump(string $slug, int $id, string $name, int $by = 1): bool
  {
    if ($id <= 0) {
      return false;
    }
    global $wpdb;
    $table = $wpdb->prefix . 'ppsgen_options';
    $done = $wpdb->query($wpdb->prepare("UPDATE {$table} SET option_value = CAST(TRIM(BOTH '\"' FROM option_value) AS UNSIGNED) + %d WHERE mod_slug = %s AND mod_obj_id = %d AND option_group = 'stats' AND option_name = %s", $by, $slug, $id, $name));
    if (!$done) {
      $done = $wpdb->insert($table, ['mod_slug' => $slug, 'mod_obj_id' => $id, 'option_group' => 'stats', 'option_name' => $name, 'option_value' => (string) $by], ['%s', '%d', '%s', '%s', '%s']);
    }
    return (bool) $done;
  }

  /** The owner switched it on or off / changed its text or design / began an A/B test: a mark on the day */
  public static function mark(string $kind, int $id, string $what): void
  {
    if ($id <= 0 || !in_array($what, self::MARKS, true) || !self::ready()) {
      return;
    }
    global $wpdb;
    $suppress = $wpdb->suppress_errors(true);
    $wpdb->query($wpdb->prepare('INSERT INTO ' . self::table() . " (kind, obj_id, dim, stat_date, val, views) VALUES (%s, %d, 'mark', %s, %s, 1) ON DUPLICATE KEY UPDATE views = views + 1", $kind, $id, current_time('Y-m-d'), $what));
    $wpdb->suppress_errors($suppress);
  }

  /** What marks() tells apart: is it on, and its look and elements (not where and when it shows) */
  public static function state(string $kind, int $id): array
  {
    global $wpdb;
    [$main, $fields, $column] = $kind === 'f' ? ['ppsgen_forms', 'ppsgen_form_fields', 'form_id'] : ['ppsgen_popups', 'ppsgen_popup_fields', 'popup_id'];
    $row = $id > 0 ? $wpdb->get_row($wpdb->prepare("SELECT active, design FROM {$wpdb->prefix}{$main} WHERE id = %d", $id), ARRAY_A) : null;
    if (!$row) {
      return [];
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- names from above
    $texts = $wpdb->get_col($wpdb->prepare("SELECT settings FROM {$wpdb->prefix}{$fields} WHERE {$column} = %d ORDER BY order_index, id", $id));
    return ['on' => (int) $row['active'], 'look' => md5($row['design'] . implode('|', (array) $texts))];
  }

  /** After a save: marks what changed since $was (state() before it) */
  public static function markSaved(string $kind, int $id, array $was): void
  {
    $now = $was ? self::state($kind, $id) : [];
    if (!$now) {
      return;
    }
    if ($now['on'] !== $was['on']) {
      self::mark($kind, $id, $now['on'] ? 'on' : 'off');
    }
    if ($now['look'] !== $was['look']) {
      self::mark($kind, $id, 'edit');
    }
  }

  // ---- reading --------------------------------------------------------------------------------------------------------

  protected static function where(string $kind, array $ids, string $dim, string $from, string $to): string
  {
    global $wpdb;
    $ids = implode(',', array_map('intval', $ids));
    $sql = $wpdb->prepare('kind = %s AND dim = %s', $kind, $dim) . " AND obj_id IN ({$ids})";
    $sql .= $from !== '' ? $wpdb->prepare(' AND stat_date >= %s', $from) : '';
    return $sql . ($to !== '' ? $wpdb->prepare(' AND stat_date <= %s', $to) : '');
  }

  protected static function sums(): string
  {
    return implode(', ', array_map(static function ($col) {
      return "SUM(`{$col}`) AS `{$col}`";
    }, self::COLS));
  }

  protected static function ids(array $ids): array
  {
    return array_values(array_unique(array_filter(array_map('intval', $ids))));
  }

  protected static function rows(string $sql): array
  {
    global $wpdb;
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- where() prepares the values
    return (array) $wpdb->get_results($sql, ARRAY_A);
  }

  /** [id => [column => sum]] of the days from..to ('' = no limit) */
  public static function totals(string $kind, array $ids, string $from = '', string $to = ''): array
  {
    $ids = self::ids($ids);
    $out = array_fill_keys($ids, array_fill_keys(self::COLS, 0));
    if ($ids && self::ready()) {
      foreach (self::rows('SELECT obj_id, ' . self::sums() . ' FROM ' . self::table() . ' WHERE ' . self::where($kind, $ids, 'all', $from, $to) . ' GROUP BY obj_id') as $row) {
        $out[(int) $row['obj_id']] = array_map('intval', array_intersect_key($row, array_flip(self::COLS)));
      }
    }
    return $out;
  }

  /** Actions and sends of all popups in the days from..to */
  public static function actionsBetween(string $from, string $to): int
  {
    global $wpdb;
    return self::ready() ? (int) $wpdb->get_var($wpdb->prepare('SELECT SUM(acts) + SUM(sends) FROM ' . self::table() . " WHERE kind = 'p' AND dim = 'all' AND stat_date >= %s AND stat_date <= %s", $from, $to)) : 0;
  }

  /**
   * One breakdown for the AI tools: [[key, views, with_action (showings with an action or a send), rate %, actions,
   * signups, started]], of one popup / form or (id 0) of all; dim day = by day, dim object = by popup / form
   */
  public static function report(string $kind, int $id, string $dim, string $from, string $to, int $limit): array
  {
    if (!self::ready()) {
      return [];
    }
    global $wpdb;
    $key = ['day' => 'stat_date', 'object' => 'obj_id'][$dim] ?? 'val';
    $sql = $wpdb->prepare("SELECT {$key} AS `key`, SUM(views) AS views, SUM(conv) AS with_action, SUM(acts) AS actions, SUM(sends) AS signups, SUM(starts) AS started FROM " . self::table() . ' WHERE kind = %s AND dim = %s AND stat_date >= %s AND stat_date <= %s', $kind, $key === 'val' ? $dim : 'all', $from, $to); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a column name
    $sql .= $id > 0 ? $wpdb->prepare(' AND obj_id = %d', $id) : '';
    return array_map(static function ($r) {
      $r = ['key' => (string) $r['key']] + array_map('intval', $r);
      $r['rate'] = $r['views'] > 0 ? min(100, round($r['with_action'] / $r['views'] * 100, 2)) : null;
      return $r;
    }, self::rows($sql . ($dim === 'day' ? ' GROUP BY `key` ORDER BY `key`' : ' GROUP BY `key` ORDER BY views DESC') . ' LIMIT ' . max(1, $limit)));
  }

  /** [id => [day => [column => n]]]: the days that have anything, oldest first */
  public static function days(string $kind, array $ids, string $from = '', string $to = ''): array
  {
    $ids = self::ids($ids);
    $out = array_fill_keys($ids, []);
    if ($ids && self::ready()) {
      foreach (self::rows('SELECT * FROM ' . self::table() . ' WHERE ' . self::where($kind, $ids, 'all', $from, $to) . ' ORDER BY stat_date') as $row) {
        $out[(int) $row['obj_id']][(string) $row['stat_date']] = array_map('intval', array_intersect_key($row, array_flip(self::COLS)));
      }
    }
    return $out;
  }

  /** The values of a breakdown: [value => [column => sum]], the most viewed first (what: the most done, field: the most left) */
  public static function by(string $kind, int $id, string $dim, string $from = '', string $to = '', int $limit = 100): array
  {
    $out = [];
    if ($id > 0 && self::ready()) {
      $order = ['what' => 'SUM(acts) + SUM(sends)', 'field' => 'SUM(closes)'][$dim] ?? 'SUM(views)';
      foreach (self::rows('SELECT val, ' . self::sums() . ' FROM ' . self::table() . ' WHERE ' . self::where($kind, [$id], $dim, $from, $to) . " GROUP BY val ORDER BY {$order} DESC, val LIMIT " . max(1, $limit)) as $row) {
        $out[(string) $row['val']] = array_map('intval', array_intersect_key($row, array_flip(self::COLS)));
      }
    }
    return $out;
  }

  /** [id => ['seen' => people who saw it, 'did' => people who acted]] in the days from..to (90 days at most) */
  public static function people(string $kind, array $ids, string $from, string $to): array
  {
    global $wpdb;
    $ids = self::ids($ids);
    $out = array_fill_keys($ids, ['seen' => 0, 'did' => 0]);
    if ($ids && self::ready()) {
      foreach (['seen' => 'views', 'did' => 'conv'] as $dim => $col) {
        $first = $wpdb->prepare("CASE WHEN val = 'n' OR CAST(val AS UNSIGNED) > DATEDIFF(stat_date, %s) THEN `{$col}` ELSE 0 END", $from); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a column name
        foreach (self::rows("SELECT obj_id, SUM({$first}) AS n FROM " . self::table() . ' WHERE ' . self::where($kind, $ids, $dim, $from, $to) . ' GROUP BY obj_id') as $row) {
          $out[(int) $row['obj_id']][$dim] = (int) $row['n'];
        }
      }
    }
    return $out;
  }

  /** [day => [on, off, edit, ab, abend]] */
  public static function marks(string $kind, int $id, string $from = '', string $to = ''): array
  {
    $out = [];
    if ($id > 0 && self::ready()) {
      foreach (self::rows('SELECT stat_date, val FROM ' . self::table() . ' WHERE ' . self::where($kind, [$id], 'mark', $from, $to) . ' ORDER BY stat_date') as $row) {
        $out[(string) $row['stat_date']][] = (string) $row['val'];
      }
    }
    return $out;
  }

  // ---- reset, delete --------------------------------------------------------------------------------------------------

  protected static function option(string $kind, int $id, string $name): string
  {
    global $wpdb;
    return (string) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = %s AND mod_obj_id = %d AND option_group = 'stats_meta' AND option_name = %s LIMIT 1", $kind === 'f' ? 'form' : 'popup', $id, $name));
  }

  /** "Reset Stats": everything counted goes; visitors from before are counted as new ones from now on */
  public static function reset(string $kind, int $id): void
  {
    global $wpdb;
    self::delete($kind, $id, true);
    if ($id > 0) {
      $wpdb->insert($wpdb->prefix . 'ppsgen_options', ['mod_slug' => $kind === 'f' ? 'form' : 'popup', 'mod_obj_id' => $id, 'option_group' => 'stats_meta', 'option_name' => 'reset_at', 'option_value' => (string) time()], ['%s', '%d', '%s', '%s', '%s']);
    }
  }

  public static function delete(string $kind, int $id, bool $keepMarks = false): void
  {
    if ($id <= 0) {
      return;
    }
    global $wpdb;
    if (self::since() !== '') {
      $wpdb->query($wpdb->prepare('DELETE FROM ' . self::table() . ' WHERE kind = %s AND obj_id = %d' . ($keepMarks ? " AND dim <> 'mark'" : ''), $kind, $id));
    }
    $wpdb->delete($wpdb->prefix . 'ppsgen_options', ['mod_slug' => $kind === 'f' ? 'form' : 'popup', 'mod_obj_id' => $id, 'option_group' => 'stats_meta'], ['%s', '%d', '%s']);
  }
}
