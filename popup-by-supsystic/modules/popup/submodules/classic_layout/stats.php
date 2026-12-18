<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Statistics of popups moved from Classic Popup by Supsystic: the day-by-day history Classic kept in pps_statistics
 * (one row per event) and the same counts after the move, on the Stats tab of the moved popup (chart by day / week /
 * month, table, CSV export with Classic's columns).
 *
 * Storage: {prefix}ppsgen_popup_daily, one row per popup, day, event, detail (network / button) and part:
 *  - part 0  counted by CES after the move (record(), called by the Classic runtime's statistics/add, module.php);
 *  - part k  Classic's history, copied once after the move from pps_statistics ids ((k-1)*CHUNK, k*CHUNK]. Each part is
 *            deleted and written again as a whole, so a run that stops half way is simply repeated (no double counts).
 * Classic's tables are only read. Days are the database's dates (Classic grouped by DATE(date_created) the same way).
 * The Stats tab shows the section for moved popups only (settings.layout = classic, or migrated to the CES design
 * since: native.php keeps its Classic layout as a backup); every other popup is untouched.
 */
class ClassicLayoutStatsPpsgen
{
  const TABLE = 'ppsgen_popup_daily';
  const DB_OPTION = 'ppsgen_popup_daily_db';
  const DB_VERSION = '1';
  const IMPORT = 'ppsgen_classic_stats_import';
  const HOOK = 'ppsgen_classic_stats_import';
  const LOCK = 'ppsgen_classic_stats_import_lock';
  /** Seconds one WP-Cron run may work; the Stats tab gives it a short slice itself */
  const BUDGET = 20;
  const VIEW_BUDGET = 3;
  /** pps_statistics ids per part: one bounded primary-key range per query */
  const CHUNK = 50000;
  const CSV_ACTION = 'ppsgen_classic_stats_csv';
  /** ppsgen_options name (group classic) set by CES's "Reset Stats": Classic's history is not shown any more */
  const RESET_NAME = 'classic_stats_reset';
  /** Classic's statistics types (legacy/modules/statistics/mod.php getTypes): type id => code */
  const TYPES = [1 => 'show', 2 => 'subscribe', 3 => 'share', 4 => 'fb_like', 5 => 'login', 6 => 'registration', 7 => 'age_verify', 8 => 'close', 9 => 'subscribe_error'];
  /** Columns of a day: views and unique views of 'show', then the other events */
  const COLS = ['show', 'unique', 'subscribe', 'share', 'fb_like', 'login', 'registration', 'age_verify', 'close', 'subscribe_error'];
  /** Events Classic counted as actions (its table and conversion: all but show, close and subscribe_error) */
  const ACTIONS = ['subscribe', 'share', 'fb_like', 'login', 'registration', 'age_verify'];

  /** @var bool the Stats tab section is being rendered (the filter calls the rest of the chain once) */
  protected static $inside = false;

  public static function register(): void
  {
    add_action(self::HOOK, [__CLASS__, 'cron'], 10, 0);
    add_action('ppsgen_classic_migration_done', [__CLASS__, 'startImport'], 40, 0);
    add_action('admin_post_' . self::CSV_ACTION, [__CLASS__, 'csv'], 10, 0);
    add_action('ppsgen_popup_stats_reset', [__CLASS__, 'onReset'], 10, 1);
    add_action('ppsgen_popup_deleted', [__CLASS__, 'onDelete'], 10, 1);
  }

  // ---- table ---------------------------------------------------------------------------------------------------------

  public static function table(): string
  {
    global $wpdb;
    return $wpdb->prefix . self::TABLE;
  }

  /** Creates (or brings up to date) the daily table, the dbDelta way of the other CES tables */
  public static function installTable(): bool
  {
    global $wpdb;
    $table = self::table();
    $charset = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $sql = "CREATE TABLE {$table} (
      popup_id BIGINT(20) UNSIGNED NOT NULL,
      stat_date DATE NOT NULL,
      event_code VARCHAR(20) NOT NULL,
      detail SMALLINT(6) NOT NULL DEFAULT 0,
      part INT(10) UNSIGNED NOT NULL DEFAULT 0,
      total INT(10) UNSIGNED NOT NULL DEFAULT 0,
      uniq INT(10) UNSIGNED NOT NULL DEFAULT 0,
      PRIMARY KEY  (popup_id,stat_date,event_code,detail,part),
      KEY part (part)
    ) {$charset};";
    $suppress = $wpdb->suppress_errors(true);
    dbDelta($sql);
    $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    $wpdb->suppress_errors($suppress);
    if ($exists) {
      update_option(self::DB_OPTION, self::DB_VERSION, true);
    }
    return $exists;
  }

  /** The table is there (checked once, then remembered in an autoloaded option) */
  public static function ensureTable(): bool
  {
    return get_option(self::DB_OPTION) === self::DB_VERSION || self::installTable();
  }

  protected static function classicTable(): string
  {
    global $wpdb;
    return $wpdb->prefix . 'pps_statistics';
  }

  protected static function classicTableExists(): bool
  {
    global $wpdb;
    $table = self::classicTable();
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
  }

  // ---- counting after the move ---------------------------------------------------------------------------------------

  /**
   * One event of a moved popup sent by the Classic runtime (statistics/add): today's row of the popup + 1. The detail is
   * what Classic stored in sm_id: the network of a share, the button of an age verification.
   */
  public static function record(int $popupId, string $type, string $smType, int $isUnique): void
  {
    if ($popupId <= 0 || !in_array($type, self::TYPES, true) || !self::ensureTable()) {
      return;
    }
    global $wpdb;
    $uniq = $isUnique ? 1 : 0;
    $suppress = $wpdb->suppress_errors(true);
    $ok = $wpdb->query($wpdb->prepare(
      'INSERT INTO ' . self::table() . ' (popup_id, stat_date, event_code, detail, part, total, uniq) VALUES (%d, CURDATE(), %s, %d, 0, 1, %d) ON DUPLICATE KEY UPDATE total = total + 1, uniq = uniq + %d',
      $popupId,
      $type,
      self::detail($type, $smType),
      $uniq,
      $uniq
    ));
    $wpdb->suppress_errors($suppress);
    if ($ok === false) {
      // The table went away (or never came): made again on the next event
      delete_option(self::DB_OPTION);
    }
  }

  /**
   * CES 2.3.0: one view counted by the CES runtime (the popup list's 7-day chart). Its own code, not 'show': the Classic
   * history of a moved / migrated popup (data(), CSV) keeps only what the Classic runtime counted.
   */
  public static function recordCesView(int $popupId, int $isUnique): void
  {
    if ($popupId <= 0 || !self::ensureTable()) {
      return;
    }
    global $wpdb;
    $uniq = $isUnique ? 1 : 0;
    $suppress = $wpdb->suppress_errors(true);
    $ok = $wpdb->query($wpdb->prepare(
      'INSERT INTO ' . self::table() . " (popup_id, stat_date, event_code, detail, part, total, uniq) VALUES (%d, CURDATE(), 'ces_show', 0, 0, 1, %d) ON DUPLICATE KEY UPDATE total = total + 1, uniq = uniq + %d",
      $popupId,
      $uniq,
      $uniq
    ));
    $wpdb->suppress_errors($suppress);
    if ($ok === false) {
      delete_option(self::DB_OPTION);
    }
  }

  /** Classic's sm_id for an event: share → network id by code, a number (age verification button) → that number */
  protected static function detail(string $type, string $smType): int
  {
    if ($smType === '' || $smType === '0') {
      return 0;
    }
    if ($type === 'share') {
      $networks = self::networks();
      return isset($networks[$smType]) ? (int) $networks[$smType]['id'] : 0;
    }
    return is_numeric($smType) ? max(-32768, min(32767, (int) $smType)) : 0;
  }

  /** Classic Popup's social networks (legacy/modules/sm/mod.php getAvailableLinks): code => [id, label] */
  protected static function networks(): array
  {
    static $list = null;
    if ($list === null) {
      $list = [
        'facebook' => ['id' => 1, 'label' => 'Facebook'],
        'googleplus' => ['id' => 2, 'label' => 'Google+'],
        'twitter' => ['id' => 3, 'label' => 'X'],
        'pinterest' => ['id' => 4, 'label' => 'Pinterest'],
        'linkedin' => ['id' => 5, 'label' => 'LinkedIn'],
        'reddit' => ['id' => 6, 'label' => 'Reddit'],
        'whatsapp' => ['id' => 7, 'label' => 'WhatsApp'],
        'telegram' => ['id' => 8, 'label' => 'Telegram'],
        'tumblr' => ['id' => 9, 'label' => 'Tumblr'],
        'vkontakte' => ['id' => 10, 'label' => 'VK'],
        'viber' => ['id' => 12, 'label' => 'Viber'],
        'livejournal' => ['id' => 13, 'label' => 'LiveJournal'],
      ];
      // Classic's own filter of its network list (sites that added networks keep their ids)
      $filtered = apply_filters('supsystic_popup_sm_available_links', $list);
      if (is_array($filtered)) {
        foreach ($filtered as $code => $network) {
          if (is_array($network) && isset($network['id'])) {
            $list[(string) $code] = ['id' => (int) $network['id'], 'label' => (string) ($network['label'] ?? $code)];
          }
        }
      }
    }
    return $list;
  }

  // ---- Classic's history: copied once after the move (WP-Cron, batches, lock) ----------------------------------------

  public static function importState(): array
  {
    $state = get_option(self::IMPORT, []);
    return is_array($state) ? $state : [];
  }

  protected static function saveImportState(array $state): void
  {
    update_option(self::IMPORT, $state, false);
  }

  protected static function migrationDone(): bool
  {
    return class_exists('ClassicLayoutMigratePpsgen') && (ClassicLayoutMigratePpsgen::state()['status'] ?? '') === 'done';
  }

  /** ppsgen_classic_migration_done (and catch-up): queued, never run inside the move */
  public static function startImport(): void
  {
    try {
      if ((self::importState()['status'] ?? '') !== 'done' && !wp_next_scheduled(self::HOOK)) {
        wp_schedule_single_event(time(), self::HOOK);
      }
    } catch (\Throwable $e) {
      // Never stops the move: the Stats tab queues it again
    }
  }

  public static function cron(): void
  {
    self::runImport(self::BUDGET);
  }

  /** Copies parts of Classic's history for $budget seconds; queues the next run until all of it is copied */
  public static function runImport(float $budget = self::BUDGET): void
  {
    if (get_transient(self::LOCK) || (self::importState()['status'] ?? '') === 'done' || !self::migrationDone()) {
      return;
    }
    set_transient(self::LOCK, 1, 2 * self::BUDGET + 30);
    $started = microtime(true);
    global $wpdb;
    $suppress = $wpdb->suppress_errors(true);
    try {
      $state = self::importState();
      if (!self::classicTableExists()) {
        self::saveImportState(['status' => 'done', 'nothing' => 1, 'max_id' => 0, 'finished_at' => time()]);
        return;
      }
      if (!self::ensureTable()) {
        $state['status'] = 'waiting';
        $state['errors'] = array_slice(array_merge((array) ($state['errors'] ?? []), ['daily table not created']), -5);
        self::saveImportState($state);
        wp_schedule_single_event(time() + 300, self::HOOK);
        return;
      }
      $source = self::classicTable();
      if (!isset($state['max_id'], $state['next'])) {
        $maxId = (int) $wpdb->get_var("SELECT MAX(id) FROM {$source}");
        $minId = (int) $wpdb->get_var("SELECT MIN(id) FROM {$source}");
        $first = $maxId > 0 ? intdiv(max(1, $minId) - 1, self::CHUNK) + 1 : 1;
        $state = ['status' => 'running', 'started_at' => time(), 'max_id' => $maxId, 'first' => $first, 'next' => $first, 'last' => $maxId > 0 ? intdiv($maxId - 1, self::CHUNK) + 1 : 0, 'errors' => (array) ($state['errors'] ?? [])];
        self::saveImportState($state);
      }
      $map = [];
      foreach ((array) get_option('ppsgen_classic_layout_map', []) as $classicId => $cesId) {
        if ((int) $cesId > 0) {
          $map[(int) $classicId] = (int) $cesId;
        }
      }
      while ((int) $state['next'] <= (int) $state['last'] && microtime(true) - $started < $budget) {
        self::importPart((int) $state['next'], $map);
        $state['next'] = (int) $state['next'] + 1;
        self::saveImportState($state);
      }
      if ((int) $state['next'] > (int) $state['last']) {
        $state['status'] = 'done';
        $state['finished_at'] = time();
        self::saveImportState($state);
        return;
      }
      if (!wp_next_scheduled(self::HOOK)) {
        wp_schedule_single_event(time() + 5, self::HOOK);
      }
    } catch (\Throwable $e) {
      $state = self::importState();
      $state['errors'] = array_slice(array_merge((array) ($state['errors'] ?? []), [get_class($e) . ': ' . $e->getMessage()]), -5);
      self::saveImportState($state);
      wp_schedule_single_event(time() + 60, self::HOOK);
    } finally {
      $wpdb->suppress_errors($suppress);
      delete_transient(self::LOCK);
    }
  }

  /** Part $k of Classic's history (ids ((k-1)*CHUNK, k*CHUNK]) for every moved popup, written again as a whole */
  protected static function importPart(int $k, array $map): void
  {
    global $wpdb;
    $table = self::table();
    $rows = (array) $wpdb->get_results($wpdb->prepare(
      'SELECT popup_id, DATE(date_created) AS d, type, sm_id, COUNT(*) AS t, SUM(is_unique) AS u FROM ' . self::classicTable() . ' WHERE id > %d AND id <= %d GROUP BY popup_id, d, type, sm_id',
      ($k - 1) * self::CHUNK,
      $k * self::CHUNK
    ), ARRAY_A);
    if ($wpdb->last_error !== '') {
      throw new \RuntimeException('pps_statistics part ' . $k . ': ' . $wpdb->last_error);
    }
    $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE part = %d", $k));
    $values = [];
    foreach ($rows as $row) {
      $cesId = $map[(int) $row['popup_id']] ?? 0;
      $code = self::TYPES[(int) $row['type']] ?? '';
      $day = (string) $row['d'];
      // Rows of popups that were not moved, unknown types and zero dates stay out
      if (!$cesId || $code === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || $day < '1971-01-01') {
        continue;
      }
      $values[] = $wpdb->prepare('(%d, %s, %s, %d, %d, %d, %d)', $cesId, $day, $code, (int) $row['sm_id'], $k, (int) $row['t'], (int) $row['u']);
      if (count($values) >= 500) {
        self::writeValues($values);
        $values = [];
      }
    }
    if ($values) {
      self::writeValues($values);
    }
  }

  protected static function writeValues(array $values): void
  {
    global $wpdb;
    $ok = $wpdb->query('REPLACE INTO ' . self::table() . ' (popup_id, stat_date, event_code, detail, part, total, uniq) VALUES ' . implode(', ', $values));
    if ($ok === false) {
      throw new \RuntimeException('daily table: ' . $wpdb->last_error);
    }
  }

  /**
   * The Stats tab (and the CSV) make sure Classic's history is there: queued if the move finished without it, a short
   * slice copied right away (most sites need less than a second), copied again if Classic's table grew since (a site
   * that went back to the previous version for a while). Returns the import state.
   */
  public static function prepareHistory(float $budget = self::VIEW_BUDGET): array
  {
    if (!self::migrationDone()) {
      return self::importState();
    }
    $state = self::importState();
    if (($state['status'] ?? '') === 'done' && empty($state['nothing']) && self::classicTableExists()) {
      global $wpdb;
      $maxId = (int) $wpdb->get_var('SELECT MAX(id) FROM ' . self::classicTable());
      if ($maxId !== (int) ($state['max_id'] ?? 0) && !get_transient(self::LOCK)) {
        // Copied again from the start: Classic's rows may also have been cleared meanwhile
        $wpdb->query('DELETE FROM ' . self::table() . ' WHERE part > 0');
        self::saveImportState(['status' => 'running', 'restarted_at' => time()]);
        $state = self::importState();
      }
    }
    if (($state['status'] ?? '') !== 'done') {
      self::runImport($budget);
      $state = self::importState();
      if (($state['status'] ?? '') !== 'done') {
        self::startImport();
      }
    }
    return $state;
  }

  // ---- reading -------------------------------------------------------------------------------------------------------

  /**
   * A popup's numbers: 'days' => [Y-m-d => [col => n]] (COLS, days with data only, oldest first),
   * 'details' => ['share' => [network id => n], 'age_verify' => [button => n]].
   */
  public static function data(int $popupId): array
  {
    $out = ['days' => [], 'details' => ['share' => [], 'age_verify' => []]];
    if ($popupId <= 0 || !self::ensureTable()) {
      return $out;
    }
    global $wpdb;
    $onlyLive = self::isReset($popupId) ? ' AND part = 0' : '';
    $suppress = $wpdb->suppress_errors(true);
    $rows = (array) $wpdb->get_results($wpdb->prepare(
      'SELECT stat_date, event_code, detail, SUM(total) AS t, SUM(uniq) AS u FROM ' . self::table() . " WHERE popup_id = %d{$onlyLive} GROUP BY stat_date, event_code, detail ORDER BY stat_date",
      $popupId
    ), ARRAY_A);
    $wpdb->suppress_errors($suppress);
    $empty = array_fill_keys(self::COLS, 0);
    foreach ($rows as $row) {
      $day = (string) $row['stat_date'];
      $code = (string) $row['event_code'];
      if (!in_array($code, self::TYPES, true)) {
        continue;
      }
      if (!isset($out['days'][$day])) {
        $out['days'][$day] = $empty;
      }
      $total = (int) $row['t'];
      $out['days'][$day][$code] += $total;
      if ($code === 'show') {
        $out['days'][$day]['unique'] += (int) $row['u'];
      }
      $detail = (int) $row['detail'];
      if (isset($out['details'][$code]) && ($code === 'age_verify' || $detail !== 0)) {
        $out['details'][$code][$detail] = ($out['details'][$code][$detail] ?? 0) + $total;
      }
    }
    return $out;
  }

  /** The key of the bucket a day falls in: the day, the Monday of its week (as the CES trend), the 1st of its month */
  public static function bucketKey(string $day, string $group): string
  {
    if ($group === 'month') {
      return substr($day, 0, 8) . '01';
    }
    if ($group === 'week') {
      $date = date_create_immutable($day . ' 00:00:00', new \DateTimeZone('UTC'));
      return $date ? $date->modify('-' . (((int) $date->format('N')) - 1) . ' days')->format('Y-m-d') : $day;
    }
    return $day;
  }

  /** Days grouped into buckets (only the ones with data), newest first: [key => [col => n, 'actions' => n]] */
  public static function buckets(array $days, string $group): array
  {
    $out = [];
    foreach ($days as $day => $cols) {
      $key = self::bucketKey((string) $day, $group);
      if (!isset($out[$key])) {
        $out[$key] = array_fill_keys(self::COLS, 0) + ['actions' => 0];
      }
      foreach (self::COLS as $col) {
        $out[$key][$col] += (int) ($cols[$col] ?? 0);
      }
      foreach (self::ACTIONS as $col) {
        $out[$key]['actions'] += (int) ($cols[$col] ?? 0);
      }
    }
    krsort($out, SORT_STRING);
    return $out;
  }

  public static function isReset(int $popupId): bool
  {
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare(
      "SELECT option_id FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'popup' AND mod_obj_id = %d AND option_group = 'classic' AND option_name = %s LIMIT 1",
      $popupId,
      self::RESET_NAME
    ));
  }

  /** The moved popup (CES row with decoded settings) or null */
  protected static function movedPopup(int $popupId): ?array
  {
    if ($popupId <= 0) {
      return null;
    }
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare("SELECT id, name, settings FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $popupId), ARRAY_A);
    if (!$row) {
      return null;
    }
    $settings = json_decode((string) $row['settings'], true);
    if (!is_array($settings) || (($settings['layout'] ?? '') !== 'classic' && !self::migratedToCes($popupId))) {
      return null;
    }
    $row['settings'] = $settings;
    return $row;
  }

  /** Migrated to the CES design ("Migrate to CES Design", native.php): its Classic history stays on its Stats tab */
  protected static function migratedToCes(int $popupId): bool
  {
    return class_exists('ClassicLayoutNativePpsgen') && $popupId > 0 && ClassicLayoutNativePpsgen::isMigrated($popupId);
  }

  protected static function layout(int $popupId): array
  {
    global $wpdb;
    $raw = $wpdb->get_var($wpdb->prepare(
      "SELECT option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'popup' AND mod_obj_id = %d AND option_group = 'classic' AND option_name = 'layout' LIMIT 1",
      $popupId
    ));
    $layout = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($layout) && self::migratedToCes($popupId)) {
      // A migrated popup: its Classic layout is in the backup
      $backup = ClassicLayoutNativePpsgen::backup($popupId);
      $layout = $backup ? json_decode((string) $backup['layout'], true) : null;
    }
    return is_array($layout) ? $layout : [];
  }

  // ---- CES "Reset Stats" / popup deleted -----------------------------------------------------------------------------

  /** ppsgen_popup_stats_reset: the counts after the move are cleared, Classic's history is not shown any more */
  public static function onReset($popupId): void
  {
    $popupId = (int) $popupId;
    if ($popupId <= 0) {
      return;
    }
    global $wpdb;
    if (!self::movedPopup($popupId)) {
      // A CES popup: only the views of its list chart are here
      if (get_option(self::DB_OPTION) === self::DB_VERSION) {
        $suppress = $wpdb->suppress_errors(true);
        $wpdb->delete(self::table(), ['popup_id' => $popupId, 'event_code' => 'ces_show'], ['%d', '%s']);
        $wpdb->suppress_errors($suppress);
      }
      return;
    }
    $suppress = $wpdb->suppress_errors(true);
    if (self::ensureTable()) {
      $wpdb->delete(self::table(), ['popup_id' => $popupId, 'part' => 0], ['%d', '%d']);
    }
    if (!self::isReset($popupId)) {
      $wpdb->insert("{$wpdb->prefix}ppsgen_options", ['mod_slug' => 'popup', 'mod_obj_id' => $popupId, 'option_group' => 'classic', 'option_name' => self::RESET_NAME, 'option_value' => wp_json_encode(current_time('mysql'))]);
    }
    $wpdb->suppress_errors($suppress);
  }

  /** ppsgen_popup_deleted: its rows go too */
  public static function onDelete($popupId): void
  {
    $popupId = (int) $popupId;
    if ($popupId <= 0 || get_option(self::DB_OPTION) !== self::DB_VERSION) {
      return;
    }
    global $wpdb;
    $suppress = $wpdb->suppress_errors(true);
    $wpdb->delete(self::table(), ['popup_id' => $popupId], ['%d']);
    $wpdb->delete("{$wpdb->prefix}ppsgen_options", ['mod_slug' => 'popup', 'mod_obj_id' => $popupId, 'option_group' => 'classic', 'option_name' => self::RESET_NAME]);
    $wpdb->suppress_errors($suppress);
  }

  // ---- the Stats tab -------------------------------------------------------------------------------------------------

  /**
   * 'popup.edit.stats_html' at a priority before every other callback. The filter is applied with applyFiltersOnce
   * (the first callback that changes the value wins), so a later callback would never run: for a moved popup this one
   * asks the rest of the chain for its screen (CES PRO A/B block at 0, CES PRO at 1, CES at 10 — whatever answers) and
   * appends the Classic section to it. Every other popup passes through untouched.
   */
  public static function filterStatsHtml($options)
  {
    if (self::$inside || !is_array($options) || !is_array($options['settings'] ?? null)) {
      return $options;
    }
    $popupId = (int) ($options['obj_id'] ?? ($options['id'] ?? 0));
    if (($options['settings']['layout'] ?? '') !== 'classic' && !self::migratedToCes($popupId)) {
      return $options;
    }
    $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
    $dispatcher = $frame ? $frame->core('eventDispatcher') : null;
    if ($popupId <= 0 || !$dispatcher) {
      return $options;
    }
    self::$inside = true;
    try {
      $html = $dispatcher->applyFiltersOnce('popup.edit.stats_html', $options);
    } finally {
      self::$inside = false;
    }
    try {
      $section = self::renderSection($popupId);
    } catch (\Throwable $e) {
      $section = '';
    }
    if ($section === '') {
      return $html;
    }
    return (is_string($html) ? $html : '') . $section;
  }

  /** The Classic statistics section (goes through the editor page's wpKses: plain markup, the script draws the chart) */
  public static function renderSection(int $popupId): string
  {
    if (!current_user_can('manage_options')) {
      return '';
    }
    $state = self::prepareHistory();
    $popup = self::movedPopup($popupId);
    if (!$popup) {
      return '';
    }
    $html = '<div class="ppsgenStatsTrendPanel ppsgenClassicStats" id="ppsgenClassicStats">';
    $html .= '<div class="ppsgenClassicStatsHead"><span class="ppsgenClassicStatsTitle">' . esc_html__('Classic Popup statistics', 'popup-by-supsystic') . '</span>';
    $migration = class_exists('ClassicLayoutMigratePpsgen') ? ClassicLayoutMigratePpsgen::state() : [];
    global $wpdb;
    $dates = $wpdb->get_row($wpdb->prepare('SELECT CURDATE() AS today, DATE(FROM_UNIXTIME(%d)) AS moved', max(0, (int) ($migration['finished_at'] ?? 0))), ARRAY_A);
    $today = (string) ($dates['today'] ?? current_time('Y-m-d'));
    $movedOn = !empty($migration['finished_at']) ? (string) ($dates['moved'] ?? '') : '';
    $reset = self::isReset($popupId);
    $native = ($popup['settings']['layout'] ?? '') !== 'classic' ? ClassicLayoutNativePpsgen::backup($popupId) : null;
    if ($reset) {
      $sub = __('Day-by-day views and actions of this popup since its statistics were reset.', 'popup-by-supsystic');
    } elseif ($native) {
      $migratedOn = substr((string) ($native['migrated_at'] ?? ''), 0, 10);
      /* translators: %s: date the popup got the CES design */
      $sub = sprintf(__('Day-by-day views and actions of its Classic design, up to the migration to the CES design on %s. Since then the CES statistics above count them.', 'popup-by-supsystic'), self::dateLabel(preg_match('/^\d{4}-\d{2}-\d{2}$/', $migratedOn) ? $migratedOn : $today));
    } elseif ($movedOn !== '') {
      /* translators: %s: date the popups were moved to CES */
      $sub = sprintf(__('Day-by-day views and actions from Classic Popup by Supsystic, counted the same way by CES since the move on %s.', 'popup-by-supsystic'), self::dateLabel($movedOn));
    } else {
      $sub = __('Day-by-day views and actions, counted the way Classic Popup by Supsystic counted them.', 'popup-by-supsystic');
    }
    $html .= '<span class="ppsgenClassicStatsSub">' . esc_html($sub) . '</span></div>';
    if (!$reset && self::migrationDone() && ($state['status'] ?? '') !== 'done') {
      $first = (int) ($state['first'] ?? 1);
      $last = (int) ($state['last'] ?? 0);
      $pct = $last >= $first ? (int) floor(100 * max(0, (int) ($state['next'] ?? $first) - $first) / ($last - $first + 1)) : 0;
      /* translators: %d: percent done */
      $html .= '<div class="ppsgenStatsTrendEmpty">' . esc_html(sprintf(__('CES is copying the Classic Popup history of your popups (%d%%). Reload this page in a minute to see it.', 'popup-by-supsystic'), $pct)) . '</div></div>';
      return $html;
    }
    $data = self::data($popupId);
    if (!$data['days']) {
      $html .= '<div class="ppsgenStatsTrendEmpty">' . esc_html__('No statistics for this popup yet. Its views and actions show here day by day.', 'popup-by-supsystic') . '</div></div>';
      return $html;
    }
    $totals = array_fill_keys(self::COLS, 0);
    foreach ($data['days'] as $cols) {
      foreach (self::COLS as $col) {
        $totals[$col] += (int) $cols[$col];
      }
    }
    $actions = 0;
    foreach (self::ACTIONS as $col) {
      $actions += $totals[$col];
    }
    $labels = self::labels();
    $html .= '<div class="ppsgenPopupStatsWrapper ppsgenClassicStatsTotals">';
    $summary = [
      ['dashicons-visibility', $labels['show'], number_format_i18n($totals['show'])],
      ['dashicons-admin-users', $labels['unique'], number_format_i18n($totals['unique'])],
      ['dashicons-button', $labels['actions'], number_format_i18n($actions)],
      ['dashicons-dismiss', $labels['close'], number_format_i18n($totals['close'])],
      ['dashicons-chart-line', $labels['conversion'], $totals['unique'] > 0 ? number_format_i18n(100 * $actions / $totals['unique'], 2) . '%' : '—'],
    ];
    foreach ($summary as [$icon, $label, $value]) {
      $html .= '<div class="ppsgenPopupStatsRow"><span class="dashicons ' . esc_attr($icon) . '"></span> ' . esc_html($label) . ': <span>' . esc_html($value) . '</span></div>';
    }
    $html .= '</div>';
    $csvUrl = add_query_arg(['action' => self::CSV_ACTION, 'id' => $popupId, 'group' => 'day', '_wpnonce' => wp_create_nonce(self::CSV_ACTION . '_' . $popupId)], admin_url('admin-post.php'));
    $html .= '<div class="ppsgenStatsTrendToolbar"><div class="ppsgenStatsTrendGroup"><strong>' . esc_html__('Group:', 'popup-by-supsystic') . '</strong>';
    foreach (['day' => __('Day', 'popup-by-supsystic'), 'week' => __('Week', 'popup-by-supsystic'), 'month' => __('Month', 'popup-by-supsystic')] as $group => $label) {
      $html .= '<a href="#" class="ppsgenStatsTrendBtn ppsgenClassicStatsGroupBtn' . ($group === 'day' ? ' ppsgenStatsTrendBtnActive' : '') . '" data-ppsgen-classic-group="' . esc_attr($group) . '">' . esc_html($label) . '</a>';
    }
    $html .= '</div><div class="ppsgenStatsTrendGroup"><a class="ppsgenStatsTrendBtn ppsgenClassicStatsCsv" href="' . esc_url($csvUrl) . '"><span class="dashicons dashicons-download"></span> ' . esc_html__('Export CSV', 'popup-by-supsystic') . '</a></div></div>';
    $html .= '<div class="ppsgenStatsTrendLegend">';
    foreach ([['Primary', $labels['show']], ['Tertiary', $labels['unique']], ['Secondary', $labels['actions']], ['Danger', $labels['close']]] as [$color, $label]) {
      $html .= '<span class="ppsgenStatsTrendLegendItem"><i class="ppsgenStatsTrendColor ppsgenStatsTrendColor' . esc_attr($color) . '"></i>' . esc_html($label) . '</span>';
    }
    $html .= '</div>';
    $html .= '<div class="ppsgenStatsTrendChart ppsgenClassicStatsChart"><div class="ppsgenStatsTrendEmpty">' . esc_html__('Loading the chart…', 'popup-by-supsystic') . '</div></div>';
    $html .= '<div class="ppsgenClassicStatsTableWrap"></div>';
    $html .= self::renderBreakdowns($data, $totals, $popupId, $labels);
    $html .= '</div>';
    self::enqueue($popupId, $data, $today, $movedOn, $labels);
    return $html;
  }

  /** Actions by type, shares by network, age verification by button (Classic's pie charts) */
  protected static function renderBreakdowns(array $data, array $totals, int $popupId, array $labels): string
  {
    $boxes = [];
    $byType = [];
    foreach (self::ACTIONS as $col) {
      if ($totals[$col] > 0) {
        $byType[$labels[$col]] = $totals[$col];
      }
    }
    if ($byType) {
      $boxes[__('Actions by type', 'popup-by-supsystic')] = $byType;
    }
    if ($data['details']['share']) {
      $names = [];
      foreach (self::networks() as $network) {
        $names[(int) $network['id']] = $network['label'];
      }
      $rows = [];
      foreach ($data['details']['share'] as $id => $n) {
        /* translators: %d: network number */
        $rows[$names[$id] ?? sprintf(__('Network %d', 'popup-by-supsystic'), $id)] = $n;
      }
      $boxes[__('Shares by network', 'popup-by-supsystic')] = $rows;
    }
    if ($data['details']['age_verify']) {
      $tpl = (array) (self::layout($popupId)['tpl'] ?? []);
      $rows = [];
      foreach ($data['details']['age_verify'] as $button => $n) {
        $text = isset($tpl['btn_txt_' . $button]) && is_scalar($tpl['btn_txt_' . $button]) ? trim(wp_strip_all_tags((string) $tpl['btn_txt_' . $button])) : '';
        /* translators: %d: button number */
        $rows[$text !== '' ? $text : sprintf(__('Button %d', 'popup-by-supsystic'), (int) $button + 1)] = $n;
      }
      $boxes[__('Verification by button', 'popup-by-supsystic')] = $rows;
    }
    if (!$boxes) {
      return '';
    }
    $html = '<div class="ppsgenClassicStatsBreakdowns">';
    foreach ($boxes as $title => $rows) {
      arsort($rows);
      $max = max(1, (int) max($rows));
      $html .= '<div class="ppsgenClassicStatsBreakdown"><strong>' . esc_html($title) . '</strong>';
      foreach ($rows as $label => $n) {
        $html .= '<div class="ppsgenClassicStatsBarRow"><span class="ppsgenClassicStatsBarLabel">' . esc_html((string) $label) . '</span><span class="ppsgenClassicStatsBarTrack"><span class="ppsgenClassicStatsBarFill" style="width: ' . esc_attr((string) max(2, (int) round(100 * $n / $max))) . '%;"></span></span><span class="ppsgenClassicStatsBarValue">' . esc_html(number_format_i18n($n)) . '</span></div>';
      }
      $html .= '</div>';
    }
    return $html . '</div>';
  }

  protected static function labels(): array
  {
    return [
      'date' => __('Date', 'popup-by-supsystic'),
      'show' => __('Views', 'popup-by-supsystic'),
      'unique' => __('Unique views', 'popup-by-supsystic'),
      'subscribe' => __('Subscribed', 'popup-by-supsystic'),
      'share' => __('Shared', 'popup-by-supsystic'),
      'fb_like' => __('Facebook likes', 'popup-by-supsystic'),
      'login' => __('Logins', 'popup-by-supsystic'),
      'registration' => __('Registrations', 'popup-by-supsystic'),
      'age_verify' => __('Verifications', 'popup-by-supsystic'),
      'close' => __('Closed', 'popup-by-supsystic'),
      'subscribe_error' => __('Subscribe errors', 'popup-by-supsystic'),
      'actions' => __('Actions', 'popup-by-supsystic'),
      'conversion' => __('Conversion', 'popup-by-supsystic'),
    ];
  }

  protected static function dateLabel(string $day): string
  {
    $ts = strtotime($day . ' 12:00:00 UTC');
    return $ts ? wp_date(get_option('date_format') ?: 'Y-m-d', $ts, new \DateTimeZone('UTC')) : $day;
  }

  protected static function enqueue(int $popupId, array $data, string $today, string $movedOn, array $labels): void
  {
    $base = PPSGEN_MODULES_URL . 'popup/submodules/classic_layout/assets/';
    $ver = static function (string $rel): string {
      return PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/' . $rel);
    };
    $deps = wp_style_is('ppsgen-backend-popup-submits-edit', 'registered') ? ['ppsgen-backend-popup-submits-edit'] : [];
    wp_enqueue_style('ppsgen-classic-stats', $base . 'css/backend.classic-stats.css', $deps, $ver('css/backend.classic-stats.css'));
    wp_enqueue_script('ppsgen-classic-stats', $base . 'js/backend.classic-stats.js', [], $ver('js/backend.classic-stats.js'), ['in_footer' => true]);
    $days = [];
    foreach ($data['days'] as $day => $cols) {
      $row = [(string) $day];
      foreach (self::COLS as $col) {
        $row[] = (int) $cols[$col];
      }
      $days[] = $row;
    }
    global $wp_locale;
    $months = [];
    for ($m = 1; $m <= 12; $m++) {
      $months[] = $wp_locale ? $wp_locale->get_month_abbrev($wp_locale->get_month($m)) : gmdate('M', gmmktime(0, 0, 0, $m, 1, 2000));
    }
    $payload = [
      'popupId' => $popupId,
      'today' => $today,
      'movedOn' => $movedOn,
      'cols' => self::COLS,
      'actions' => self::ACTIONS,
      'days' => $days,
      'labels' => $labels,
      'months' => $months,
      'i18n' => [
        'more' => __('Show more', 'popup-by-supsystic'),
        'moved' => __('Moved to CES', 'popup-by-supsystic'),
        /* translators: %s: date of the first day of the week */
        'weekOf' => __('Week of %s', 'popup-by-supsystic'),
        'none' => __('No statistics for this period.', 'popup-by-supsystic'),
      ],
    ];
    wp_add_inline_script('ppsgen-classic-stats', 'window.ppsgenClassicStats = ' . wp_json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';', 'before');
  }

  // ---- CSV export (admin-post.php?action=ppsgen_classic_stats_csv&id=&group=&_wpnonce=) -------------------------------

  /** Classic's CSV: "Date";"Views";"Unique Views";"Actions";"Conversion", newest first, streamed */
  public static function csv(): void
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below, after the capability
    $popupId = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
    if (!current_user_can('manage_options')) {
      wp_die(esc_html__('You are not allowed to do this.', 'popup-by-supsystic'), '', ['response' => 403]);
    }
    check_admin_referer(self::CSV_ACTION . '_' . $popupId);
    $popup = self::movedPopup($popupId);
    if (!$popup) {
      wp_die(esc_html__('This popup has no Classic Popup statistics.', 'popup-by-supsystic'), '', ['response' => 404]);
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked above
    $group = isset($_GET['group']) ? sanitize_key(wp_unslash($_GET['group'])) : 'day';
    $group = in_array($group, ['day', 'week', 'month'], true) ? $group : 'day';
    if (function_exists('set_time_limit')) {
      @set_time_limit(300);
    }
    $state = self::prepareHistory(self::BUDGET);
    if (!self::isReset($popupId) && ($state['status'] ?? '') !== 'done') {
      wp_die(esc_html__('CES is still copying the Classic Popup history. Please try again in a minute.', 'popup-by-supsystic'), '', ['response' => 503]);
    }
    $buckets = self::buckets(self::data($popupId)['days'], $group);
    $name = trim((string) preg_replace('/[^A-Za-z0-9 ._()-]+/', '', remove_accents('Statistics for ' . (string) $popup['name'])));
    $name = $name !== '' ? $name : 'Statistics';
    // Streamed: no output buffers in between (a buffer that cannot be removed, e.g. zlib compression, stays)
    while (ob_get_level() > 0 && @ob_end_clean()) {
      // next level
    }
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '.csv"; filename*=UTF-8\'\'' . rawurlencode('Statistics for ' . (string) $popup['name']) . '.csv');
    header('X-Content-Type-Options: nosniff');
    $cell = static function ($value): string {
      return '"' . str_replace('"', '""', (string) $value) . '"';
    };
    echo implode(';', array_map($cell, [__('Date', 'popup-by-supsystic'), __('Views', 'popup-by-supsystic'), __('Unique Views', 'popup-by-supsystic'), __('Actions', 'popup-by-supsystic'), __('Conversion', 'popup-by-supsystic')])) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file
    $n = 0;
    foreach ($buckets as $key => $row) {
      $date = substr($key, 5, 2) . '-' . substr($key, 8, 2) . '-' . substr($key, 0, 4);
      $conversion = $row['unique'] > 0 ? $row['actions'] / $row['unique'] : 0;
      echo implode(';', array_map($cell, [$date, $row['show'], $row['unique'], $row['actions'], number_format($conversion, 3, '.', '')])) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file
      if (++$n % 500 === 0) {
        flush();
      }
    }
    exit();
  }
}
