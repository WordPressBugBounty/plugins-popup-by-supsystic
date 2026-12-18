<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0 version history of popups, forms and email templates: every save keeps what was saved (the editor's
 * own save data) in the ppsgen_options table (group "versions"), the last 10 per item, a save that changed nothing
 * is not kept twice. Restoring replays that save through the item's own save routine; its Live / Off state stays.
 */
class CesVersionsPpsgen
{
  const KEEP = 10;
  const MAX_BYTES = 1048576;
  const KINDS = [
    'popup' => ['key' => 'popup', 'table' => 'ppsgen_popups'],
    'form' => ['key' => 'form', 'table' => 'ppsgen_forms'],
    'eca' => ['key' => 'template', 'table' => 'ppsgen_eca_templates'],
  ];

  private static function table(): string
  {
    global $wpdb;
    return $wpdb->prefix . 'ppsgen_options';
  }

  public static function record(string $kind, int $id, array $data): void
  {
    global $wpdb;
    if (!isset(self::KINDS[$kind]) || $id <= 0 || empty($data[self::KINDS[$kind]['key']])) {
      return;
    }
    $json = (string) wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === '' || strlen($json) > self::MAX_BYTES) {
      return;
    }
    $last = (string) $wpdb->get_var($wpdb->prepare('SELECT option_value FROM ' . self::table() . " WHERE mod_slug = %s AND mod_obj_id = %d AND option_group = 'versions' ORDER BY option_id DESC LIMIT 1", $kind, $id));
    $hash = md5($json);
    if ($last !== '' && md5((string) (json_decode($last, true)['data'] ?? '')) === $hash) {
      return;
    }
    $now = current_time('mysql');
    $wpdb->insert(self::table(), [
      'mod_slug' => $kind,
      'mod_obj_id' => $id,
      'option_group' => 'versions',
      'option_name' => 'v' . gmdate('YmdHis') . substr($hash, 0, 6),
      'option_value' => (string) wp_json_encode(['user' => get_current_user_id(), 'data' => $json]),
      'date_created' => $now,
      'date_edited' => $now,
    ]);
    $ids = $wpdb->get_col($wpdb->prepare('SELECT option_id FROM ' . self::table() . " WHERE mod_slug = %s AND mod_obj_id = %d AND option_group = 'versions' ORDER BY option_id DESC", $kind, $id));
    $old = array_slice(array_map('intval', (array) $ids), self::KEEP);
    if ($old) {
      $wpdb->query('DELETE FROM ' . self::table() . ' WHERE option_id IN (' . implode(',', $old) . ')');
    }
  }

  public static function all(string $kind, int $id): array
  {
    global $wpdb;
    if (!isset(self::KINDS[$kind]) || $id <= 0) {
      return [];
    }
    $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT option_id, option_value, date_created FROM ' . self::table() . " WHERE mod_slug = %s AND mod_obj_id = %d AND option_group = 'versions' ORDER BY option_id DESC", $kind, $id), ARRAY_A);
    $out = [];
    foreach ($rows as $i => $r) {
      $v = json_decode((string) $r['option_value'], true);
      $user = get_userdata((int) ($v['user'] ?? 0));
      $ts = strtotime((string) $r['date_created']);
      $out[] = [
        'id' => (int) $r['option_id'],
        'current' => $i === 0,
        'when' => $ts ? sprintf(__('%s ago', 'popup-by-supsystic'), human_time_diff($ts, current_time('timestamp'))) : '',
        'date' => $ts ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $ts) : '',
        'user' => $user ? $user->display_name : '',
      ];
    }
    return $out;
  }

  public static function get(string $kind, int $id, int $versionId): array
  {
    global $wpdb;
    $raw = (string) $wpdb->get_var($wpdb->prepare('SELECT option_value FROM ' . self::table() . " WHERE option_id = %d AND mod_slug = %s AND mod_obj_id = %d AND option_group = 'versions'", $versionId, $kind, $id));
    $v = json_decode($raw, true);
    $data = json_decode((string) ($v['data'] ?? ''), true);
    return is_array($data) ? $data : [];
  }

  // the item's Live / Off state stays as it is now
  public static function keepActive(string $kind, int $id, array $data): array
  {
    global $wpdb;
    $key = self::KINDS[$kind]['key'];
    $active = $wpdb->get_var($wpdb->prepare('SELECT active FROM ' . $wpdb->prefix . self::KINDS[$kind]['table'] . ' WHERE id = %d', $id));
    if ($active !== null && isset($data[$key]) && is_array($data[$key])) {
      $data[$key]['active'] = (string) $active;
    }
    return $data;
  }
}
