<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Automatic move of Classic Popup to CES after the update (user, 2026-12-03): a WP-Cron task moves everything in
 * batches — popups (Classic template kept, settings in CES), subscribers (all, no Free limit), view totals — and an
 * admin who comes in meanwhile sees "N of M moved" (no cancel). Classic's tables are only read: going back to the
 * previous plugin version brings Classic back with all its data. legacy/ code is not needed (decoder.php).
 */
class ClassicLayoutMigratePpsgen
{
  const STATE = 'ppsgen_classic_migration';
  const MAP = 'ppsgen_classic_layout_map';
  const HOOK = 'ppsgen_classic_migrate';
  const LOCK = 'ppsgen_classic_migrate_lock';
  const DONE_HIDDEN = 'ppsgen_classic_migration_notice_hidden';
  const TAG = 'classic-popup';
  /** Seconds one run may work (cron requests have 30–60 s) */
  const BUDGET = 20;
  const SUBSCRIBERS_BATCH = 500;

  /** Hooked on init: schedule the move while Classic data is not moved yet, show progress to admins */
  public static function boot(): void
  {
    // CES 2.3.0+ ships no Classic code, so Classic's popups move on their own. A shared development site can hold the
    // move back (filter ppsgen_classic_migrate_enabled → false, e.g. in a mu-plugin); tests force it with the option
    // ppsgen_classic_migrate_force.
    if (!apply_filters('ppsgen_classic_migrate_enabled', true) && !get_option('ppsgen_classic_migrate_force')) {
      return;
    }
    add_action(self::HOOK, [__CLASS__, 'run']);
    if (is_admin() && !wp_doing_ajax()) {
      add_action('admin_footer', [__CLASS__, 'adminAreaPopups'], 5);
      add_action('admin_page_access_denied', [__CLASS__, 'redirectClassicAdmin']);
    }
    $state = self::state();
    if (($state['status'] ?? '') === 'done') {
      // Once: where the moved popups are now (until the admin hides it)
      if (is_admin() && empty($state['nothing']) && !empty($state['popups_total']) && !get_option(self::DONE_HIDDEN)) {
        add_action('admin_init', [__CLASS__, 'hideDoneNotice']);
        add_action('admin_notices', [__CLASS__, 'doneNotice']);
      }
      return;
    }
    if (!self::hasClassicData()) {
      if (empty($state)) {
        self::saveState(['status' => 'done', 'nothing' => 1, 'finished_at' => time()]);
      }
      return;
    }
    if (!wp_next_scheduled(self::HOOK)) {
      wp_schedule_single_event(time(), self::HOOK);
    }
    if (is_admin()) {
      add_action('admin_notices', [__CLASS__, 'notice']);
    }
  }

  /** Classic id => CES id of the popups the 2.2.x manual move switched to their CES copy (the copy still exists) */
  protected static function switchedToCes(): array
  {
    global $wpdb;
    $alias = get_option('ppsgen_classic_popup_alias', []);
    $out = [];
    foreach (is_array($alias) ? $alias : [] as $classicId => $cesId) {
      if ((int) $cesId > 0 && $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", (int) $cesId))) {
        $out[(int) $classicId] = (int) $cesId;
      }
    }
    return $out;
  }

  /**
   * Classic's "Show in admin area": moved popups with it on open in wp-admin too, as Classic did on every admin page
   * (admin_bar_init). Page rules do not apply there; the other rules do. The CES popup module is started only when
   * such a popup exists (it is not loaded on other plugins' admin pages).
   */
  public static function adminAreaPopups(): void
  {
    global $wpdb;
    $table = $wpdb->prefix . 'ppsgen_popups';
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- moved popups with the option, one query per admin page
    $rows = (array) $wpdb->get_results($wpdb->prepare(
      "SELECT id, settings FROM {$table} WHERE active = 1 AND settings LIKE %s AND settings LIKE %s",
      '%' . $wpdb->esc_like('"layout":"classic"') . '%',
      '%' . $wpdb->esc_like('"show_in_admin_area"') . '%'
    ), ARRAY_A);
    $wpdb->suppress_errors($suppress);
    $ids = [];
    foreach ($rows as $row) {
      $settings = json_decode((string) ($row['settings'] ?? ''), true);
      if (is_array($settings) && !empty($settings['show_in_admin_area'])) {
        $ids[] = (int) $row['id'];
      }
    }
    if (!$ids || !class_exists('FramePpsgen')) {
      return;
    }
    $frame = FramePpsgen::getInstance();
    $popupModule = $frame ? $frame->getModule('popup') : null;
    if (!$popupModule) {
      return;
    }
    foreach ($ids as $id) {
      $popupModule->getView()->renderPopupView(['id' => $id, 'skip_where' => true]);
    }
  }

  /**
   * Links to the Classic PopUp admin (bookmarks, the "Popup (Classic)" block's edit link) open the CES page instead
   * of "not allowed": a popup's edit page → its moved CES popup, "add new" → new popup, anything else → Popups
   */
  public static function redirectClassicAdmin(): void
  {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- a redirect, nothing is changed
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if ($page !== 'popup-wp-supsystic' || !current_user_can('manage_options')) {
      return;
    }
    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    // phpcs:enable
    $url = admin_url('admin.php?page=ppsgen&tab=popup_list');
    if ($tab === 'popup_add_new') {
      $url = admin_url('admin.php?page=ppsgen&tab=template_add&template_type=popup');
    } elseif ($tab === 'popup_edit' && $id > 0) {
      $map = self::map();
      $alias = get_option('ppsgen_classic_popup_alias', []);
      $cesId = !empty($map[$id]) ? (int) $map[$id] : (is_array($alias) && !empty($alias[$id]) ? (int) $alias[$id] : 0);
      if ($cesId > 0) {
        $url = admin_url('admin.php?page=ppsgen&tab=popup_edit&id=' . $cesId);
      }
    }
    wp_safe_redirect($url);
    exit();
  }

  public static function hasClassicData(): bool
  {
    require_once __DIR__ . '/decoder.php';
    global $wpdb;
    return ClassicLayoutDecoderPpsgen::tableExists($wpdb->prefix . 'pps_popup');
  }

  public static function state(): array
  {
    $s = get_option(self::STATE, []);
    return is_array($s) ? $s : [];
  }

  protected static function saveState(array $state): void
  {
    update_option(self::STATE, $state, false);
  }

  public static function map(): array
  {
    $m = get_option(self::MAP, []);
    return is_array($m) ? $m : [];
  }

  /** One batch; schedules the next one until everything is moved */
  public static function run(): void
  {
    if (get_transient(self::LOCK)) {
      return;
    }
    set_transient(self::LOCK, 1, 2 * self::BUDGET + 30);
    $started = microtime(true);
    try {
      $state = self::state() + ['status' => 'running', 'started_at' => time(), 'popups_total' => 0, 'popups_done' => 0, 'subs_total' => 0, 'subs_done' => 0, 'subs_offset' => 0, 'errors' => []];
      $state['status'] = 'running';
      self::saveState($state);
      $classic = self::classicModule();
      if (!$classic) {
        // once, not on every try (the option would grow with each cron run)
        if (end($state['errors']) !== 'CES popup module not available') {
          $state['errors'][] = 'CES popup module not available';
        }
        self::saveState($state);
        return;
      }
      require_once __DIR__ . '/decoder.php';
      $decoder = ClassicLayoutDecoderPpsgen::forSite();
      $model = $classic->getModel();
      global $wpdb;
      $p = $wpdb->prefix;
      // 1. Popups
      $allIds = array_map('intval', (array) $wpdb->get_col("SELECT id FROM {$p}pps_popup WHERE original_id <> 0 ORDER BY id"));
      $map = self::map();
      $state['popups_total'] = count($allIds);
      $switched = self::switchedToCes();
      foreach (array_diff($allIds, array_keys($map)) as $id) {
        if (microtime(true) - $started > self::BUDGET) {
          break;
        }
        // Already shown by its CES copy (2.2.x "Use the CES copy"): that copy stays the popup, no second one. Its
        // links, shortcodes and JS calls keep going to the copy (classic_import/alias.php, popupIdByRuntimeId)
        if (!empty($switched[$id])) {
          $map[$id] = 0;
          update_option(self::MAP, $map, false);
          continue;
        }
        $rows = $decoder->fetchPopups([$id]);
        if (empty($rows[$id])) {
          $map[$id] = 0;
          continue;
        }
        $row = $rows[$id];
        // B178: links, targets and classes CES 2.2.1 broke on WordPress 7.2 come back on the copy (Classic's rows stay)
        $row['params'] = ClassicLayoutDecoderPpsgen::repairKses72($row['params']);
        if (isset($row['html'])) {
          $row['html'] = ClassicLayoutDecoderPpsgen::repairKses72($row['html']);
        }
        // A run stopped after the copy was made but before the map was saved: that copy is the popup, no second one
        $cesId = self::existingCopy($id);
        if (!$cesId) {
          // the popup row and its layout together, or neither (a run stopped half way leaves no empty popup)
          $wpdb->query('START TRANSACTION');
          $cesId = (int) $model->createFromClassic($row, $classic->assetsUrl());
          $wpdb->query($cesId ? 'COMMIT' : 'ROLLBACK');
        }
        if ($cesId) {
          // An A/B variant (Classic PRO) never showed on its own: Classic swapped it in for its base popup. It moves
          // switched off and linked to its base; CES PRO rotates the variants (classic_ab_base in the layout)
          $abBase = (int) ($row['ab_id'] ?? 0);
          if ($abBase > 0) {
            $layout = $model->getLayout($cesId);
            if ($layout) {
              $layout['classic_ab_base'] = $abBase;
              $model->saveLayout($cesId, $layout);
            }
          }
          $wpdb->update("{$p}ppsgen_popups", ['active' => $abBase > 0 ? 0 : ((int) ($row['active'] ?? 0) ? 1 : 0)], ['id' => $cesId]);
          foreach (['total_views' => (int) ($row['views'] ?? 0), 'unique_views' => (int) ($row['unique_views'] ?? 0)] as $option => $value) {
            if ($value > 0) {
              $model->updateOption($option, 'stats', $value, $cesId, 'popup', 'json');
            }
          }
        } else {
          $state['errors'][] = 'popup ' . $id . ': not created';
        }
        $map[$id] = $cesId;
        update_option(self::MAP, $map, false);
      }
      $state['popups_done'] = count(array_intersect($allIds, array_keys($map)));
      // 2. Subscribers (all of them: user 2026-12-03, no Free limit), after the popups
      if ($state['popups_done'] >= $state['popups_total']) {
        $table = $p . 'pps_subscribers';
        if (ClassicLayoutDecoderPpsgen::tableExists($table)) {
          $state['subs_total'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
          while ($state['subs_offset'] < $state['subs_total'] && microtime(true) - $started <= self::BUDGET) {
            $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT id, username, email, activated, date_created FROM {$table} ORDER BY id LIMIT %d OFFSET %d", self::SUBSCRIBERS_BATCH, (int) $state['subs_offset']), ARRAY_A);
            if (!$rows) {
              break;
            }
            foreach ($rows as $row) {
              self::moveSubscriber($row);
              $state['subs_offset']++;
            }
            $state['subs_done'] = $state['subs_offset'];
            self::saveState($state);
          }
        }
      }
      $done = $state['popups_done'] >= $state['popups_total'] && $state['subs_offset'] >= $state['subs_total'];
      if ($done) {
        $state['status'] = 'done';
        $state['finished_at'] = time();
        // CES runs on the site from now on: its front-end modules start without waiting for an admin visit
        if (get_option('ppsgen_modules_ready') === false) {
          update_option('ppsgen_modules_ready', defined('PPSGEN_VERSION') ? PPSGEN_VERSION : '1');
        }
        update_option('ppsgen_is_legacy_active', 0);
        do_action('ppsgen_classic_migration_done', $map);
      }
      self::saveState($state);
      if (!$done) {
        wp_schedule_single_event(time() + 5, self::HOOK);
      }
    } catch (\Throwable $e) {
      $state = self::state();
      $state['errors'][] = get_class($e) . ': ' . $e->getMessage();
      self::saveState($state);
      wp_schedule_single_event(time() + 60, self::HOOK);
    } finally {
      delete_transient(self::LOCK);
    }
  }

  protected static function classicModule()
  {
    if (!class_exists('FramePpsgen')) {
      return null;
    }
    FramePpsgen::_init(true);
    $frame = FramePpsgen::getInstance();
    $popup = $frame ? $frame->getModule('popup') : null;
    // A site updated straight from Classic Popup 1.x: CES installs only when an administrator opens a CES page, and this
    // move (WP-Cron) must not wait for that visit — the visitors would see no popups meanwhile. CES is installed here as
    // that visit would install it (base tables, then every module's tables).
    if (!$popup && $frame && get_option('ppsgen_modules_ready') === false) {
      $frame->core('installer')->init();
      if ($frame->core('moduleManager')->installForClassicMove()) {
        $popup = $frame->getModule('popup');
      }
    }
    return $popup ? $popup->classicLayout() : null;
  }

  /** A Classic subscriber → CES contact with the tag "classic-popup", quietly (no emails, no automations) */
  /** The CES popup already made from Classic popup $classicId (its layout keeps the Classic id), or 0 */
  protected static function existingCopy(int $classicId): int
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $like = '%' . $wpdb->esc_like('"classic_id":' . $classicId . ',') . '%';
    return (int) $wpdb->get_var($wpdb->prepare(
      "SELECT o.mod_obj_id FROM {$p}ppsgen_options o JOIN {$p}ppsgen_popups pp ON pp.id = o.mod_obj_id WHERE o.mod_slug = 'popup' AND o.option_group = 'classic' AND o.option_name = 'layout' AND o.option_value LIKE %s ORDER BY o.mod_obj_id LIMIT 1",
      $like
    ));
  }

  protected static function moveSubscriber(array $row): void
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $email = sanitize_email((string) $row['email']);
    if (!is_email($email)) {
      return;
    }
    $emailField = (int) $wpdb->get_var("SELECT id FROM {$p}ppsgen_contact_fields WHERE slug = 'email'");
    if (!$emailField) {
      return;
    }
    $date = (string) ($row['date_created'] ?? '');
    $date = $date !== '' && $date !== '0000-00-00 00:00:00' ? $date : current_time('mysql');
    $tagId = self::tagId();
    $contactId = (int) $wpdb->get_var($wpdb->prepare("SELECT contact_id FROM {$p}ppsgen_contact_field_values WHERE field_id = %d AND value = %s LIMIT 1", $emailField, $email));
    if (!$contactId) {
      // the contact and its e-mail together, or neither (a run stopped half way leaves no contact without an e-mail)
      $wpdb->query('START TRANSACTION');
      if (!$wpdb->insert("{$p}ppsgen_contacts", ['wp_user_id' => 0, 'verified' => (int) !empty($row['activated']), 'created_at' => $date, 'updated_at' => $date])) {
        $wpdb->query('ROLLBACK');
        return;
      }
      $contactId = (int) $wpdb->insert_id;
      $values = ['email' => $email];
      if (trim((string) $row['username']) !== '') {
        $values['first_name'] = sanitize_text_field((string) $row['username']);
      }
      foreach ($values as $slug => $value) {
        $fieldId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ppsgen_contact_fields WHERE slug = %s", $slug));
        if ($fieldId) {
          $wpdb->replace("{$p}ppsgen_contact_field_values", ['contact_id' => $contactId, 'field_id' => $fieldId, 'value' => (string) $value]);
          $wpdb->insert("{$p}ppsgen_contact_fields_logs", ['contact_id' => $contactId, 'field_id' => $fieldId, 'field_before_value' => '', 'field_value' => (string) $value, 'initiator' => 'classic_import', 'updated_at' => $date]);
        }
      }
      $wpdb->query('COMMIT');
    }
    if ($tagId && !$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ppsgen_contact_to_tags WHERE contact_id = %d AND tag_id = %d", $contactId, $tagId))) {
      $wpdb->insert("{$p}ppsgen_contact_to_tags", ['contact_id' => $contactId, 'tag_id' => $tagId, 'created_at' => $date]);
      $wpdb->insert("{$p}ppsgen_contact_tags_logs", ['contact_id' => $contactId, 'tag_action' => 'added', 'tag_ids' => (string) $tagId, 'initiator' => 'classic_import', 'created_at' => $date]);
    }
  }

  protected static function tagId(): int
  {
    static $id = null;
    if ($id !== null) {
      return $id;
    }
    global $wpdb;
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_tags WHERE slug = %s", self::TAG));
    if (!$id) {
      $now = current_time('mysql');
      $wpdb->insert("{$wpdb->prefix}ppsgen_contact_tags", ['slug' => self::TAG, 'order_index' => 0, 'created_at' => $now, 'updated_at' => $now]);
      $id = (int) $wpdb->insert_id;
    }
    return $id;
  }

  /** "Moving your Classic popups to CES: N of M" while it runs (no cancel: user 2026-12-03) */
  public static function notice(): void
  {
    if (!current_user_can('manage_options')) {
      return;
    }
    $s = self::state();
    $total = (int) ($s['popups_total'] ?? 0) + (int) ($s['subs_total'] ?? 0);
    $done = (int) ($s['popups_done'] ?? 0) + (int) ($s['subs_done'] ?? 0);
    echo '<div class="notice notice-info"><p><strong>' . esc_html__('CES is moving your Classic popups', 'popup-by-supsystic') . '</strong> — ';
    echo esc_html(sprintf(
      /* translators: 1: popups moved, 2: all popups, 3: subscribers moved, 4: all subscribers */
      __('popups %1$d of %2$d, subscribers %3$d of %4$d. Popups show again when it finishes (usually 2–3 minutes).', 'popup-by-supsystic'),
      (int) ($s['popups_done'] ?? 0),
      (int) ($s['popups_total'] ?? 0),
      (int) ($s['subs_done'] ?? 0),
      (int) ($s['subs_total'] ?? 0)
    ));
    echo '</p>';
    if ($total > 0) {
      $pct = (int) floor($done * 100 / $total);
      echo '<div style="height:6px;background:#dcdcde;border-radius:3px;max-width:420px;margin:0 0 10px"><div style="height:6px;width:' . esc_attr((string) $pct) . '%;background:#2271b1;border-radius:3px"></div></div>';
    }
    echo '</div>';
  }

  /** "Your Classic popups are in CES now" after the move, with the way to them */
  public static function doneNotice(): void
  {
    if (!current_user_can('manage_options')) {
      return;
    }
    $s = self::state();
    $hide = wp_nonce_url(add_query_arg('ppsgen_classic_moved_hide', '1'), 'ppsgen_classic_moved_hide');
    echo '<div class="notice notice-success"><p><strong>' . esc_html__('Your Classic popups are in CES now', 'popup-by-supsystic') . '</strong> — ';
    echo esc_html(sprintf(
      /* translators: 1: popups moved, 2: subscribers moved */
      __('%1$d popups and %2$d subscribers moved. They look and work on the site as before; edit them in Popups.', 'popup-by-supsystic'),
      (int) ($s['popups_total'] ?? 0),
      (int) ($s['subs_done'] ?? 0)
    ));
    echo '</p><p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=ppsgen&tab=popup_list')) . '">' . esc_html__('Open Popups', 'popup-by-supsystic') . '</a> ';
    echo '<a class="button" href="' . esc_url($hide) . '">' . esc_html__('Hide this message', 'popup-by-supsystic') . '</a></p></div>';
  }

  public static function hideDoneNotice(): void
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below
    if (empty($_GET['ppsgen_classic_moved_hide']) || !current_user_can('manage_options')) {
      return;
    }
    check_admin_referer('ppsgen_classic_moved_hide');
    update_option(self::DONE_HIDDEN, 1, false);
    wp_safe_redirect(remove_query_arg(['ppsgen_classic_moved_hide', '_wpnonce']));
    exit();
  }
}
