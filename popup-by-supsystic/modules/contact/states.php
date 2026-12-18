<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * Contact list (CES 2.3.0): the state of every contact (hot / medium / warm / cold / unsubscribed / inactive) and
 * "new incoming email", taken from the same engagement stats the list rows show. Kept for 15 minutes, so the counts
 * in the left panel and the state filter cost one pass, not one per page. Read only.
 */
class ContactStatesPpsgen
{
  const CACHE = 'ppsgen_contact_states';
  const TTL = 900;
  const CHUNK = 400;
  const KEYS = ['hot', 'medium', 'warm', 'cold', 'unsubscribed', 'bounced', 'inactive'];

  /** Label printed by the stats (translated) → key */
  public static function keyFromLabel(string $label): string
  {
    $map = [
      'hot' => __('Hot', 'popup-by-supsystic'),
      'medium' => __('Medium', 'popup-by-supsystic'),
      'warm' => __('Warm', 'popup-by-supsystic'),
      'cold' => __('Cold', 'popup-by-supsystic'),
      'unsubscribed' => __('Unsubscribed', 'popup-by-supsystic'),
      'bounced' => __('Bounced', 'popup-by-supsystic'),
    ];
    $key = array_search($label, $map, true);
    return $key !== false ? (string) $key : 'inactive';
  }

  /** ['states' => [id => key], 'incoming' => [id, …]] */
  public static function data($model): array
  {
    $cached = get_transient(self::CACHE);
    if (is_array($cached) && isset($cached['states'], $cached['incoming'])) {
      return $cached;
    }
    global $wpdb;
    $ids = array_map('intval', (array) $wpdb->get_col("SELECT id FROM {$wpdb->prefix}ppsgen_contacts WHERE deleted_at IS NULL ORDER BY id"));
    $states = [];
    $incoming = [];
    foreach (array_chunk($ids, self::CHUNK) as $chunk) {
      $stats = (array) $model->getContactsEngagementStatsByIds($chunk);
      foreach ($chunk as $id) {
        $s = $stats[$id] ?? [];
        $states[$id] = self::keyFromLabel((string) ($s['label'] ?? ''));
        if (!empty($s['has_unhandled_incoming_email'])) {
          $incoming[] = $id;
        }
      }
    }
    $data = ['states' => $states, 'incoming' => $incoming];
    set_transient(self::CACHE, $data, self::TTL);
    return $data;
  }

  public static function counts($model): array
  {
    $data = self::data($model);
    $out = array_fill_keys(self::KEYS, 0);
    foreach ($data['states'] as $key) {
      if (isset($out[$key])) {
        $out[$key]++;
      }
    }
    // B208: incoming email straight from the mailbox table (not the 15-minute cache): "New incoming email" drops a
    // contact as soon as their mail is marked as handled; "All incoming email" = everyone who ever wrote back
    $out['incoming'] = count(self::incomingIds(false));
    $out['incoming_all'] = count(self::incomingIds(true));
    return $out;
  }

  /** Contacts with incoming email: unhandled only (the default) or all of it */
  public static function incomingIds(bool $all = false): array
  {
    global $wpdb;
    $table = $wpdb->prefix . 'ppsgen_eca_contact_incoming_emails';
    if ((string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
      return [];
    }
    $where = $all ? '' : ' AND i.handled_at IS NULL';
    return array_map('intval', (array) $wpdb->get_col("SELECT DISTINCT i.contact_id FROM {$table} i INNER JOIN {$wpdb->prefix}ppsgen_contacts c ON c.id = i.contact_id AND c.deleted_at IS NULL WHERE i.contact_id > 0{$where}"));
  }

  /** Contact ids for a state key, "incoming" or "incoming_all"; null = unknown key (no filter) */
  public static function ids($model, string $key): ?array
  {
    if ($key === 'incoming' || $key === 'incoming_all') {
      return self::incomingIds($key === 'incoming_all');
    }
    if (!in_array($key, self::KEYS, true)) {
      return null;
    }
    return array_keys(array_filter(self::data($model)['states'], static function ($k) use ($key) {
      return $k === $key;
    }));
  }

  public static function forget(): void
  {
    delete_transient(self::CACHE);
  }
}
