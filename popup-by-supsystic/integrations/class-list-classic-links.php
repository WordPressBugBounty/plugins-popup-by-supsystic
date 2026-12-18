<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The newsletter / CRM keys of the popups moved from Classic Popup as saved accounts (Settings › Classic Popup
 * integrations), and which account each moved popup sends with.
 *
 * Option ppsgen_classic_list_links (not autoloaded): [CES popup id => account id]; 0 = the popup keeps its own keys
 * from Classic Popup (chosen on the page, or its account was deleted); no entry = not looked at yet.
 * import() makes one account per service + keys (the same keys in many popups = one account) and links the popups.
 * The popup's own keys stay where they were: a popup whose account is gone or cannot be read sends with them.
 */
final class PpsgenListClassicLinks
{
  const OPTION = 'ppsgen_classic_list_links';

  /** [CES popup id => account id] */
  public static function links(): array
  {
    $value = get_option(self::OPTION, []);
    $out = [];
    foreach (is_array($value) ? $value : [] as $popupId => $accountId) {
      $out[(int) $popupId] = (int) $accountId;
    }
    return $out;
  }

  private static function write(array $links): void
  {
    ksort($links);
    if (get_option(self::OPTION, null) === null) {
      add_option(self::OPTION, $links, '', 'no');
    } else {
      update_option(self::OPTION, $links, false);
    }
  }

  /**
   * A service the page can hold keys for: it exists, signs in with keys, is not closed. AWeber is left out: the
   * visitor's browser posts the form to AWeber itself, no keys are used. A service of CES PRO without CES PRO is
   * listed (its keys stay in the popup until CES PRO runs).
   */
  private static function keyedProvider(string $dest): ?PpsgenListProvider
  {
    $provider = $dest !== '' ? PpsgenListProviders::get($dest) : null;
    if ($provider && $provider->state() === 'pro_locked') {
      return $provider;
    }
    if (!$provider || in_array($provider->state(), ['closed', 'form_post'], true) || !$provider->authFields()) {
      return null;
    }
    return $provider;
  }

  /**
   * Moved popups that send subscribers to a service with keys: [CES popup id => [id, name, dest, tpl, design]].
   * Popups with the Classic layout keep the destination in the layout; popups changed to the CES design keep it
   * with their form.
   */
  public static function popups(): array
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $table = $p . 'ppsgen_options';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
      return [];
    }
    $out = [];
    $rows = (array) $wpdb->get_results("SELECT mod_slug, mod_obj_id, option_name, option_value FROM {$table} WHERE option_group = 'classic' AND ((mod_slug = 'popup' AND option_name = 'layout') OR (mod_slug = 'form' AND option_name = 'list'))", ARRAY_A);
    foreach ($rows as $row) {
      $data = json_decode((string) $row['option_value'], true);
      if (!is_array($data)) {
        continue;
      }
      if ($row['mod_slug'] === 'popup') {
        $popupId = (int) $row['mod_obj_id'];
        $tpl = is_array($data['tpl'] ?? null) ? $data['tpl'] : [];
        if (empty($tpl['enb_subscribe'])) {
          continue;
        }
        $dest = (string) ($tpl['sub_dest'] ?? '');
        $design = 'classic';
      } else {
        $popupId = (int) ($data['popup_id'] ?? 0);
        $tpl = is_array($data['tpl'] ?? null) ? $data['tpl'] : [];
        $dest = (string) ($data['dest'] ?? '');
        $design = 'ces';
      }
      if ($popupId <= 0 || isset($out[$popupId]) || !self::keyedProvider($dest)) {
        continue;
      }
      $out[$popupId] = ['id' => $popupId, 'name' => '', 'dest' => $dest, 'tpl' => $tpl, 'design' => $design];
    }
    if ($out) {
      $ids = implode(',', array_map('intval', array_keys($out)));
      foreach ((array) $wpdb->get_results("SELECT id, name FROM {$p}ppsgen_popups WHERE id IN ({$ids})", ARRAY_A) as $row) {
        $out[(int) $row['id']]['name'] = (string) $row['name'];
      }
      // A layout left behind by a deleted popup is not a popup
      foreach ($out as $id => $item) {
        if ($item['name'] === '' && !$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ppsgen_popups WHERE id = %d", $id))) {
          unset($out[$id]);
        }
      }
      ksort($out);
    }
    return $out;
  }

  /** The keys a moved popup brought from Classic Popup, mapped to the service's account fields ([] = none) */
  private static function ownCreds(string $dest, array $tpl): array
  {
    $map = PpsgenListProviders::fromClassic($dest, $tpl);
    $creds = [];
    foreach ((array) ($map['creds'] ?? []) as $key => $value) {
      if (is_scalar($value) && trim((string) $value) !== '') {
        $creds[(string) $key] = trim((string) $value);
      }
    }
    return $creds;
  }

  /**
   * Accounts for the keys of the moved popups not looked at yet. Safe to run again: popups already linked (or set to
   * their own keys) are left alone, and keys that already have an account reuse it.
   * Returns the number of popups linked.
   */
  public static function import(): int
  {
    if (!class_exists('PpsgenListAccounts')) {
      return 0;
    }
    $links = self::links();
    $known = [];
    foreach (PpsgenListAccounts::all() as $account) {
      $creds = PpsgenListAccounts::credentials($account);
      if ($creds !== null) {
        $known[PpsgenListProviders::canonicalKey((string) $account['provider']) . '|' . self::fingerprint($creds)] = (int) $account['id'];
      }
    }
    $linked = 0;
    foreach (self::popups() as $popupId => $item) {
      if (array_key_exists($popupId, $links)) {
        continue;
      }
      $provider = self::keyedProvider($item['dest']);
      // Services of CES PRO: their keys are read once CES PRO runs (the page runs this again)
      if (!$provider || $provider->state() === 'pro_locked') {
        continue;
      }
      $creds = self::ownCreds($provider->key(), $item['tpl']);
      if (!$creds) {
        // Nothing to bring over (e.g. a token Classic kept that the service no longer takes): the popup waits for an
        // account chosen on the page
        continue;
      }
      $creds = array_intersect_key($creds, $provider->authFields());
      if (!$creds) {
        continue;
      }
      $creds += array_fill_keys(array_keys($provider->authFields()), '');
      $key = PpsgenListProviders::canonicalKey($provider->key()) . '|' . self::fingerprint($creds);
      if (empty($known[$key])) {
        /* translators: %s: service name */
        $id = PpsgenListAccounts::save($provider->key(), $creds, sprintf(__('%s (from Classic Popup)', 'popup-by-supsystic'), $provider->label()));
        if ($id <= 0) {
          continue;
        }
        $known[$key] = $id;
      }
      $links[$popupId] = $known[$key];
      $linked++;
    }
    if ($linked) {
      self::write($links);
    }
    return $linked;
  }

  private static function fingerprint(array $creds): string
  {
    $clean = [];
    foreach ($creds as $key => $value) {
      if (is_scalar($value) && trim((string) $value) !== '') {
        $clean[(string) $key] = trim((string) $value);
      }
    }
    ksort($clean);
    return md5((string) wp_json_encode($clean));
  }

  /**
   * The saved account a moved popup sends with, or 0 = its own keys from Classic Popup (no account, the account is
   * gone, belongs to another service, or its keys cannot be read)
   */
  public static function accountFor(int $popupId, string $dest): int
  {
    if ($popupId <= 0 || !class_exists('PpsgenListAccounts')) {
      return 0;
    }
    $links = self::links();
    $id = (int) ($links[$popupId] ?? 0);
    $account = $id > 0 ? PpsgenListAccounts::get($id) : null;
    if (!$account || PpsgenListProviders::canonicalKey((string) $account['provider']) !== PpsgenListProviders::canonicalKey($dest)) {
      return 0;
    }
    return PpsgenListAccounts::credentials($account) === null ? 0 : $id;
  }

  /** Links a moved popup to an account of its service, or to its own keys (0) */
  public static function link(int $popupId, int $accountId): bool
  {
    $popups = self::popups();
    if (!isset($popups[$popupId])) {
      return false;
    }
    if ($accountId > 0) {
      $account = PpsgenListAccounts::get($accountId);
      if (!$account || PpsgenListProviders::canonicalKey((string) $account['provider']) !== PpsgenListProviders::canonicalKey($popups[$popupId]['dest'])) {
        return false;
      }
    }
    $links = self::links();
    $links[$popupId] = max(0, $accountId);
    self::write($links);
    return true;
  }

  /** An account was deleted: its popups go back to their own keys from Classic Popup */
  public static function accountDeleted(int $accountId): void
  {
    $links = self::links();
    $changed = false;
    foreach ($links as $popupId => $id) {
      if ($id === $accountId) {
        $links[$popupId] = 0;
        $changed = true;
      }
    }
    if ($changed) {
      self::write($links);
    }
  }

  /** A popup was deleted: its link goes */
  public static function popupDeleted($popupId): void
  {
    $links = self::links();
    if (isset($links[(int) $popupId])) {
      unset($links[(int) $popupId]);
      self::write($links);
    }
  }

  /** [account id => [[id, name]]] */
  public static function usedBy(array $popups): array
  {
    $out = [];
    foreach (self::links() as $popupId => $accountId) {
      if ($accountId > 0 && isset($popups[$popupId])) {
        $out[$accountId][] = ['id' => $popupId, 'name' => $popups[$popupId]['name']];
      }
    }
    return $out;
  }
}
