<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0: every module is always on (Settings › Features has no Activate / Deactivate any more).
 *
 * A site where someone had turned modules off is moved once, before the modules load, without anything new appearing
 * on the site or any email going out by itself:
 *  - Popups was off  → every Live popup is set Off (they were not on the site);
 *  - Forms was off   → every Live form is set Off (shortcodes and blocks draw nothing instead of their raw text);
 *  - Campaigns was off → every running automation / newsletter is set Off (as its switch does: its flows stop) and
 *    the emails that waited in the queue are held: they go only when the owner presses "Send them" (or are deleted
 *    with "Delete them"); without a choice they wait, the notice stays;
 *  - PRO extensions are turned on and named in the notice (their items are already on the site).
 * A one-time notice on the CES pages says what was turned on and what is Off.
 */
class CesModulesOnPpsgen
{
  const DONE = 'ppsgen_modules_all_on';
  const REPORT = 'ppsgen_modules_turned_on';
  const HOLD = 'ppsgen_eca_queue_hold';
  const BASE = ['dashboard', 'contact', 'template', 'form', 'popup', 'eca'];

  protected static function table(string $name): string
  {
    global $wpdb;
    $t = $wpdb->prefix . $name;
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($t))) === $t ? $t : '';
  }

  /** Once per site, before the modules load (ModuleManager::loadModules) */
  public static function migrate(): void
  {
    if (get_option(self::DONE)) {
      return;
    }
    global $wpdb;
    $modules = self::table('ppsgen_modules');
    if ($modules === '') {
      return; // not installed yet: the installer writes every module on
    }
    if (get_transient('ppsgen_modules_all_on_lock')) {
      return;
    }
    set_transient('ppsgen_modules_all_on_lock', 1, 120);
    $off = $wpdb->get_results("SELECT slug FROM {$modules} WHERE type IN (0,3) AND available = 1 AND active = 0", ARRAY_A);
    $slugs = array_values(array_unique(array_map(static function ($r) {
      return (string) $r['slug'];
    }, (array) $off)));
    if (!empty($slugs)) {
      $report = ['modules' => [], 'ext' => [], 'popups' => 0, 'forms' => 0, 'chains' => 0, 'held' => 0, 'at' => current_time('mysql')];
      foreach ($slugs as $slug) {
        if (in_array($slug, self::BASE, true)) {
          $report['modules'][] = $slug;
        } else {
          $report['ext'][] = $slug;
        }
      }
      if (in_array('popup', $slugs, true) && ($t = self::table('ppsgen_popups')) !== '') {
        $report['popups'] = (int) $wpdb->query("UPDATE {$t} SET active = 0 WHERE active = 1");
      }
      if (in_array('form', $slugs, true) && ($t = self::table('ppsgen_forms')) !== '') {
        $report['forms'] = (int) $wpdb->query("UPDATE {$t} SET active = 0 WHERE active = 1");
      }
      if (in_array('eca', $slugs, true) && ($chains = self::table('ppsgen_eca_chains')) !== '') {
        $now = current_time('mysql');
        $flow = self::table('ppsgen_eca_flow');
        foreach ($wpdb->get_results("SELECT id, settings FROM {$chains} WHERE active = 1", ARRAY_A) as $row) {
          // the same as the automation's switch (eca model setChainActive)
          $settings = json_decode((string) $row['settings'], true);
          $settings = is_array($settings) ? $settings : [];
          $settings['active'] = '0';
          $settings['updated_at'] = $now;
          $wpdb->update($chains, ['active' => 0, 'settings' => wp_json_encode($settings), 'updated_at' => $now], ['id' => (int) $row['id']]);
          if ($flow !== '') {
            $wpdb->update($flow, ['active' => 0], ['chain_id' => (int) $row['id']]);
          }
          $report['chains']++;
        }
        $queue = self::table('ppsgen_eca_mail_queue');
        if ($queue !== '') {
          $q = $wpdb->get_row("SELECT MAX(id) AS max_id, COUNT(*) AS n FROM {$queue}", ARRAY_A);
          if (!empty($q['n'])) {
            update_option(self::HOLD, (int) $q['max_id'], false);
            $report['held'] = (int) $q['n'];
          }
        }
      }
      $wpdb->query("UPDATE {$modules} SET active = 1 WHERE type IN (0,3) AND available = 1 AND active = 0");
      update_option(self::REPORT, $report, false);
    }
    update_option(self::DONE, defined('PPSGEN_VERSION') ? PPSGEN_VERSION : '1', true);
    delete_transient('ppsgen_modules_all_on_lock');
  }

  /** The emails held from before (0 = none); a hold with nothing left under it ends by itself */
  public static function heldId(): int
  {
    return (int) get_option(self::HOLD, 0);
  }

  public static function heldCount(): int
  {
    $hold = self::heldId();
    if ($hold <= 0) {
      return 0;
    }
    global $wpdb;
    $queue = self::table('ppsgen_eca_mail_queue');
    $n = $queue !== '' ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$queue} WHERE id <= %d", $hold)) : 0;
    if ($n === 0) {
      delete_option(self::HOLD);
    }
    return $n;
  }

  /** "Send them": the held emails go with the next sending run */
  public static function release(): void
  {
    delete_option(self::HOLD);
  }

  /** "Delete them": the held emails are removed from the queue */
  public static function drop(): int
  {
    $hold = self::heldId();
    $n = 0;
    if ($hold > 0 && ($queue = self::table('ppsgen_eca_mail_queue')) !== '') {
      global $wpdb;
      $n = (int) $wpdb->query($wpdb->prepare("DELETE FROM {$queue} WHERE id <= %d AND locked_at IS NULL", $hold));
    }
    delete_option(self::HOLD);
    return $n;
  }

  public static function names(array $slugs): array
  {
    $map = [
      'popup' => __('Popups', 'popup-by-supsystic'),
      'form' => __('Forms', 'popup-by-supsystic'),
      'eca' => __('Campaigns', 'popup-by-supsystic'),
      'template' => __('Templates', 'popup-by-supsystic'),
      'files' => __('Files', 'popup-by-supsystic'),
      'popupExt' => __('Popups PRO', 'popup-by-supsystic'),
      'formExt' => __('Forms PRO', 'popup-by-supsystic'),
      'contactExt' => __('Contacts PRO', 'popup-by-supsystic'),
      'templateExt' => __('Templates PRO', 'popup-by-supsystic'),
      'ecaExt' => __('Campaigns PRO', 'popup-by-supsystic'),
      'geolite' => __('GeoLite', 'popup-by-supsystic'),
    ];
    return array_map(static function ($s) use ($map) {
      return $map[$s] ?? ucfirst((string) $s);
    }, $slugs);
  }

  /** What the CES pages show: [report or null, held emails count] */
  public static function notice(): array
  {
    $report = get_option(self::REPORT);
    return [is_array($report) && empty($report['dismissed']) ? $report : null, self::heldCount()];
  }

  public static function dismiss(): void
  {
    $report = get_option(self::REPORT);
    if (is_array($report)) {
      $report['dismissed'] = 1;
      update_option(self::REPORT, $report, false);
    }
  }
}
