<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Classic PopUp PRO login / registration sign-ups (pps_registrations) → CES contacts with the tag "classic-popup", the
 * same way the free move takes pps_subscribers (migrate.php moveSubscriber): one contact per e-mail, activated →
 * verified, the name as first name, quietly (no e-mails, no automations), Classic's table only read. A contact made
 * here is linked to the WordPress user of that e-mail (the registration made it) unless another contact has that user.
 * Fields of all_data are not copied: they may hold the registration password.
 * Batches in its own WP-Cron task with a lock; running again is safe.
 */
class ClassicLayoutRegistrationsMovePpsgen
{
  const STATE = 'ppsgen_pro_classic_registrations';
  const HOOK = 'ppsgen_classic_registrations';
  const LOCK = 'ppsgen_classic_registrations_lock';
  const TAG = 'classic-popup';
  const BATCH = 500;
  /** Seconds one run may work */
  const BUDGET = 20;

  /** @var array<string,int> */
  protected static $fields = [];
  /** @var int|null */
  protected static $tagId = null;

  public static function register(): void
  {
    add_action('ppsgen_classic_migration_done', [__CLASS__, 'start'], 20, 0);
    add_action(self::HOOK, [__CLASS__, 'run']);
    add_action('init', [__CLASS__, 'catchUp'], 30);
  }

  public static function state(): array
  {
    $state = get_option(self::STATE, []);
    return is_array($state) ? $state : [];
  }

  protected static function saveState(array $state): void
  {
    update_option(self::STATE, $state, true);
  }

  /** ppsgen_classic_migration_done (and catch-up): the task is queued, never run inside the move */
  public static function start(): void
  {
    try {
      if ((self::state()['status'] ?? '') !== 'done' && !wp_next_scheduled(self::HOOK)) {
        wp_schedule_single_event(time(), self::HOOK);
      }
    } catch (\Throwable $e) {
      // Never stops the move: catchUp() queues it again
    }
  }

  /** CES PRO arrived after the move, or the task was lost: admin / cron requests queue what is left */
  public static function catchUp(): void
  {
    if (!(is_admin() || wp_doing_cron()) || (self::state()['status'] ?? '') === 'done' || (ClassicLayoutMigratePpsgen::state()['status'] ?? '') !== 'done') {
      return;
    }
    self::start();
  }

  /** One run: moves registrations for BUDGET seconds, queues the next run until all are moved */
  public static function run(): void
  {
    if (get_transient(self::LOCK) || (self::state()['status'] ?? '') === 'done') {
      return;
    }
    set_transient(self::LOCK, 1, 2 * self::BUDGET + 30);
    $started = microtime(true);
    try {
      global $wpdb;
      $table = $wpdb->prefix . 'pps_registrations';
      $state = self::state() + ['status' => 'running', 'started_at' => time(), 'last_id' => 0, 'total' => 0, 'done' => 0, 'new' => 0, 'skipped' => 0];
      $state['status'] = 'running';
      if (!self::tableExists($table)) {
        // No Classic PopUp PRO login module ever ran here: nothing to move
        self::saveState(['status' => 'done', 'nothing' => 1, 'finished_at' => time()]);
        return;
      }
      if (!self::tableExists($wpdb->prefix . 'ppsgen_contacts') || !self::fieldId('email')) {
        // CES contacts are not installed yet (first admin visit installs them): try again later
        $state['waiting'] = 'contacts';
        self::saveState($state);
        wp_schedule_single_event(time() + 300, self::HOOK);
        return;
      }
      unset($state['waiting']);
      $state['total'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
      while (microtime(true) - $started <= self::BUDGET) {
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT id, username, email, activated, date_created FROM {$table} WHERE id > %d ORDER BY id LIMIT %d", (int) $state['last_id'], self::BATCH), ARRAY_A);
        if (!$rows) {
          break;
        }
        foreach ($rows as $row) {
          $result = self::moveOne($row);
          if ($result === 'new') {
            $state['new']++;
          } elseif ($result === 'skip') {
            $state['skipped']++;
          }
          $state['last_id'] = (int) $row['id'];
          $state['done']++;
        }
        self::saveState($state);
      }
      $left = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE id > %d", (int) $state['last_id']));
      if ($left === 0) {
        $state['status'] = 'done';
        $state['finished_at'] = time();
      }
      self::saveState($state);
      if ($left > 0) {
        wp_schedule_single_event(time() + 5, self::HOOK);
      }
    } catch (\Throwable $e) {
      $state = self::state();
      $errors = (array) ($state['errors'] ?? []);
      $errors[] = get_class($e) . ': ' . $e->getMessage();
      $state['errors'] = array_slice($errors, -5);
      self::saveState($state);
      wp_schedule_single_event(time() + 60, self::HOOK);
    } finally {
      delete_transient(self::LOCK);
    }
  }

  /** One registration → contact: 'new' (contact made), 'existing' (tag added if missing) or 'skip' (no valid e-mail) */
  protected static function moveOne(array $row): string
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $email = sanitize_email((string) $row['email']);
    $emailField = self::fieldId('email');
    if (!is_email($email) || !$emailField) {
      return 'skip';
    }
    $date = (string) ($row['date_created'] ?? '');
    $date = $date !== '' && $date !== '0000-00-00 00:00:00' ? $date : current_time('mysql');
    $result = 'existing';
    $contactId = (int) $wpdb->get_var($wpdb->prepare("SELECT contact_id FROM {$p}ppsgen_contact_field_values WHERE field_id = %d AND value = %s LIMIT 1", $emailField, $email));
    if (!$contactId) {
      $user = get_user_by('email', $email);
      $userId = $user ? (int) $user->ID : 0;
      if ($userId && $wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ppsgen_contacts WHERE wp_user_id = %d LIMIT 1", $userId))) {
        $userId = 0;
      }
      if (!$wpdb->insert("{$p}ppsgen_contacts", ['wp_user_id' => $userId, 'verified' => (int) !empty($row['activated']), 'created_at' => $date, 'updated_at' => $date])) {
        return 'skip';
      }
      $contactId = (int) $wpdb->insert_id;
      $values = ['email' => $email];
      if (trim((string) $row['username']) !== '') {
        $values['first_name'] = sanitize_text_field((string) $row['username']);
      }
      foreach ($values as $slug => $value) {
        $fieldId = self::fieldId($slug);
        if ($fieldId) {
          $wpdb->replace("{$p}ppsgen_contact_field_values", ['contact_id' => $contactId, 'field_id' => $fieldId, 'value' => (string) $value]);
          $wpdb->insert("{$p}ppsgen_contact_fields_logs", ['contact_id' => $contactId, 'field_id' => $fieldId, 'field_before_value' => '', 'field_value' => (string) $value, 'initiator' => 'classic_import', 'updated_at' => $date]);
        }
      }
      $result = 'new';
    }
    $tagId = self::tagId();
    if ($tagId && !$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ppsgen_contact_to_tags WHERE contact_id = %d AND tag_id = %d", $contactId, $tagId))) {
      $wpdb->insert("{$p}ppsgen_contact_to_tags", ['contact_id' => $contactId, 'tag_id' => $tagId, 'created_at' => $date]);
      $wpdb->insert("{$p}ppsgen_contact_tags_logs", ['contact_id' => $contactId, 'tag_action' => 'added', 'tag_ids' => (string) $tagId, 'initiator' => 'classic_import', 'created_at' => $date]);
    }
    return $result;
  }

  protected static function fieldId(string $slug): int
  {
    if (!isset(self::$fields[$slug])) {
      global $wpdb;
      self::$fields[$slug] = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_fields WHERE slug = %s", $slug));
    }
    return self::$fields[$slug];
  }

  /** The "classic-popup" tag of the free move (made here if the move had no subscribers) */
  protected static function tagId(): int
  {
    if (self::$tagId !== null) {
      return self::$tagId;
    }
    global $wpdb;
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_tags WHERE slug = %s", self::TAG));
    if (!$id) {
      $now = current_time('mysql');
      $wpdb->insert("{$wpdb->prefix}ppsgen_contact_tags", ['slug' => self::TAG, 'order_index' => 0, 'created_at' => $now, 'updated_at' => $now]);
      $id = (int) $wpdb->insert_id;
    }
    return self::$tagId = $id;
  }

  protected static function tableExists(string $table): bool
  {
    global $wpdb;
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
  }
}
