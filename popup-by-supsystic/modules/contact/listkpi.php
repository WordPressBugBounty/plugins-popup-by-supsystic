<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * Contact list (CES 2.3.0): the numbers over the list — all contacts, new in 7 days (and the 7 before),
 * confirmed emails, contacts in a running automation. Read only, four cheap counts.
 */
class ContactListKpiPpsgen
{
  public static function get(): array
  {
    global $wpdb;
    $contacts = $wpdb->prefix . 'ppsgen_contacts';
    $now = current_time('mysql');
    $weekAgo = wp_date('Y-m-d H:i:s', strtotime('-7 days', current_time('timestamp')));
    $twoWeeksAgo = wp_date('Y-m-d H:i:s', strtotime('-14 days', current_time('timestamp')));
    $row = $wpdb->get_row(
      $wpdb->prepare(
        "SELECT COUNT(*) AS total,
          SUM(created_at >= %s AND created_at <= %s) AS new7,
          SUM(created_at >= %s AND created_at < %s) AS prev7,
          SUM(verified = 1) AS verified
        FROM {$contacts} WHERE deleted_at IS NULL",
        $weekAgo,
        $now,
        $twoWeeksAgo,
        $weekAgo
      ),
      ARRAY_A
    );
    $out = [
      'total' => (int) ($row['total'] ?? 0),
      'new7' => (int) ($row['new7'] ?? 0),
      'prev7' => (int) ($row['prev7'] ?? 0),
      'verified' => (int) ($row['verified'] ?? 0),
      'inFlows' => null,
    ];
    $flows = $wpdb->prefix . 'ppsgen_eca_flow';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $flows)) === $flows) {
      $out['inFlows'] = (int) $wpdb->get_var("SELECT COUNT(DISTINCT f.contact_id) FROM {$flows} f JOIN {$contacts} c ON c.id = f.contact_id AND c.deleted_at IS NULL WHERE f.active = 1");
    }
    return $out;
  }

  /** Two letters for the avatar: first + last name, else the e-mail */
  public static function initials(array $row): string
  {
    $first = trim((string) ($row['first_name'] ?? ''));
    $last = trim((string) ($row['last_name'] ?? ''));
    $mail = trim((string) ($row['email'] ?? ''));
    $pick = static function (string $s): string {
      return function_exists('mb_substr') ? mb_strtoupper(mb_substr($s, 0, 1)) : strtoupper(substr($s, 0, 1));
    };
    if ($first !== '' || $last !== '') {
      return $pick($first !== '' ? $first : $last) . ($first !== '' && $last !== '' ? $pick($last) : '');
    }
    return $mail !== '' ? $pick($mail) : '?';
  }

  /** A steady colour per contact */
  public static function tone(int $id): int
  {
    return $id % 6;
  }
}
