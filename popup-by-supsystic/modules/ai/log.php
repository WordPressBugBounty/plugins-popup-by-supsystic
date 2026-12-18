<?php
/**
 * CES AI › Activity: every call of a tool (time, source, client, user, tool, what changed, result).
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiLogPpsgen
{
  const DB_VERSION = '2';
  const DB_OPT = 'ppsgen_ai_log_db';

  public static function table(): string
  {
    global $wpdb;
    return $wpdb->prefix . 'ppsgen_ai_log';
  }

  public static function ensureTable(): void
  {
    if (get_option(self::DB_OPT) === self::DB_VERSION) {
      return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $t = self::table();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$t} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source varchar(20) NOT NULL DEFAULT '',
  client varchar(100) NOT NULL DEFAULT '',
  tool varchar(80) NOT NULL DEFAULT '',
  status varchar(24) NOT NULL DEFAULT '',
  summary text NULL,
  args longtext NULL,
  object_type varchar(30) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  undo_data longtext NULL,
  tokens_in int(10) unsigned NOT NULL DEFAULT 0,
  tokens_out int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY user_tool (user_id, tool),
  KEY source (source)
) {$charset};");
    // remembered only when the table is there (a failed create is tried again next time)
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
      update_option(self::DB_OPT, self::DB_VERSION, false);
    }
  }

  public static function add(array $row): int
  {
    global $wpdb;
    self::ensureTable();
    $args = isset($row['args']) ? wp_json_encode(CesAiGuardPpsgen::scrub($row['args'])) : '';
    if (strlen((string) $args) > 8000) {
      $args = substr($args, 0, 8000) . '…';
    }
    $wpdb->insert(self::table(), [
      'created_at' => current_time('mysql'),
      'user_id' => (int) ($row['user_id'] ?? get_current_user_id()),
      'source' => substr((string) ($row['source'] ?? ''), 0, 20),
      'client' => substr((string) ($row['client'] ?? ''), 0, 100),
      'tool' => substr((string) ($row['tool'] ?? ''), 0, 80),
      'status' => substr((string) ($row['status'] ?? ''), 0, 24),
      'summary' => mb_substr((string) ($row['summary'] ?? ''), 0, 1000),
      'args' => $args,
      'object_type' => substr((string) ($row['object_type'] ?? ''), 0, 30),
      'object_id' => (int) ($row['object_id'] ?? 0),
      'undo_data' => isset($row['undo']) ? wp_json_encode($row['undo']) : null,
      'tokens_in' => (int) ($row['tokens_in'] ?? 0),
      'tokens_out' => (int) ($row['tokens_out'] ?? 0),
    ]);
    return (int) $wpdb->insert_id;
  }

  /** Rows for AI › Activity and the ai-activity tool: filters source, tool, status, user_id, since (Y-m-d) */
  public static function rows(array $f = [], int $page = 1, int $per = 50): array
  {
    global $wpdb;
    self::ensureTable();
    $t = self::table();
    $where = ['1=1'];
    $vals = [];
    foreach (['source', 'tool', 'status'] as $k) {
      if (!empty($f[$k])) {
        $where[] = "{$k} = %s";
        $vals[] = (string) $f[$k];
      }
    }
    if (!empty($f['user_id'])) {
      $where[] = 'user_id = %d';
      $vals[] = (int) $f['user_id'];
    }
    if (!empty($f['since'])) {
      $where[] = 'created_at >= %s';
      $vals[] = gmdate('Y-m-d 00:00:00', strtotime((string) $f['since']));
    }
    $sqlWhere = implode(' AND ', $where);
    $per = max(1, min(500, $per));
    $off = (max(1, $page) - 1) * $per;
    $count = "SELECT COUNT(*) FROM {$t} WHERE {$sqlWhere}";
    $list = "SELECT id, created_at, user_id, source, client, tool, status, summary, object_type, object_id, tokens_in, tokens_out, (undo_data IS NOT NULL) AS has_undo FROM {$t} WHERE {$sqlWhere} ORDER BY id DESC LIMIT {$per} OFFSET {$off}";
    $total = (int) ($vals ? $wpdb->get_var($wpdb->prepare($count, $vals)) : $wpdb->get_var($count));
    $rows = $vals ? $wpdb->get_results($wpdb->prepare($list, $vals), ARRAY_A) : $wpdb->get_results($list, ARRAY_A);
    return ['total' => $total, 'rows' => (array) $rows];
  }

  public static function get(int $id): ?array
  {
    global $wpdb;
    self::ensureTable();
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', $id), ARRAY_A);
    return $row ?: null;
  }

  public static function markUndone(int $id): void
  {
    global $wpdb;
    $wpdb->update(self::table(), ['undo_data' => null, 'status' => 'undone'], ['id' => $id]);
  }

  /* ---------------------------------------------------------------- cleaning (people only: no AI tool does it) */

  const CLEANUP_OPT = 'ppsgen_ai_log_cleanup';
  const CRON = 'ppsgen_ai_log_cleanup';
  const KEEP = ['day' => 1, 'week' => 7, 'month' => 30, 'quarter' => 91];

  public static function count(): int
  {
    global $wpdb;
    self::ensureTable();
    return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . self::table());
  }

  // AI › Activity › Clear log: every entry (their Undo goes with them)
  public static function clear(): int
  {
    global $wpdb;
    self::ensureTable();
    $n = self::count();
    $wpdb->query('DELETE FROM ' . self::table());
    return $n;
  }

  public static function purgeOlder(int $days): int
  {
    global $wpdb;
    self::ensureTable();
    $before = gmdate('Y-m-d H:i:s', current_time('timestamp') - max(1, $days) * DAY_IN_SECONDS);
    return (int) $wpdb->query($wpdb->prepare('DELETE FROM ' . self::table() . ' WHERE created_at < %s', $before));
  }

  /** ['on' => off by default, 'keep' => day | week | month (default) | quarter] */
  public static function cleanup(): array
  {
    $s = get_option(self::CLEANUP_OPT, []);
    $s = is_array($s) ? $s : [];
    return ['on' => !empty($s['on']), 'keep' => isset(self::KEEP[$s['keep'] ?? '']) ? $s['keep'] : 'month'];
  }

  public static function saveCleanup(bool $on, string $keep): array
  {
    $s = ['on' => $on, 'keep' => isset(self::KEEP[$keep]) ? $keep : 'month'];
    update_option(self::CLEANUP_OPT, $s, false);
    if ($on && !wp_next_scheduled(self::CRON)) {
      wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON);
    } elseif (!$on) {
      wp_clear_scheduled_hook(self::CRON);
    }
    return $s;
  }

  // Once a day: entries older than the chosen period go, the latest period stays
  public static function cron(): void
  {
    $s = self::cleanup();
    if (!$s['on']) {
      wp_clear_scheduled_hook(self::CRON);
      return;
    }
    self::purgeOlder(self::KEEP[$s['keep']]);
  }
}

add_action(CesAiLogPpsgen::CRON, ['CesAiLogPpsgen', 'cron']);
