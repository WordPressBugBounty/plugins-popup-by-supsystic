<?php

if (!defined('ABSPATH')) {
  exit();
}

class InstallerPpsgen
{
  protected $_frame;

  public function __construct(FramePpsgen $frame, string $token)
  {
    if ($token !== $frame->getInternalToken()) {
      throw new \Exception('Direct instantiation not allowed');
    }
    $this->_frame = $frame;
  }

  public function getFrame(): FramePpsgen
  {
    return $this->_frame;
  }

  public function init()
  {
    global $wpdb;
    add_action('ppsgen_install_addon', [$this, 'handleAddonInstall']);
    add_action('ppsgen_deactivation_addon', [$this, 'handleAddonDeactivation']);
    add_action('ppsgen_deactivation', [$this, 'handleDeactivation']);

    if (!$this->exist('ppsgen_modules')) {
      $charset = $wpdb->get_charset_collate();
      $tableName = $wpdb->prefix . 'ppsgen_modules';
      $sql = "CREATE TABLE $tableName (
            `module_id` int(11) NOT NULL AUTO_INCREMENT,
            `slug` varchar(255) NOT NULL,
            `parent` varchar(255) NOT NULL,
            `addon_name` varchar(255) NOT NULL,
            `addon_folder` varchar(255) NOT NULL,
            `addon_path` varchar(255) NOT NULL,
            `active` tinyint(1) NOT NULL DEFAULT '0',
            `available` tinyint(1) NOT NULL DEFAULT '0',
            `type` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`module_id`)
          ) $charset";
      require_once ABSPATH . 'wp-admin/includes/upgrade.php';
      dbDelta($sql);
      $wpdb->insert($tableName, [
        'slug' => 'dashboard',
        'active' => 1,
        'available' => 1,
      ]);
      $wpdb->insert($tableName, [
        'slug' => 'contact',
        'active' => 1,
        'available' => 1,
      ]);
      $wpdb->insert($tableName, [
        'slug' => 'template',
        'active' => 1,
        'available' => 1,
      ]);
      $wpdb->insert($tableName, [
        'slug' => 'form',
        'active' => 1,
        'available' => 1,
      ]);
      $wpdb->insert($tableName, [
        'slug' => 'popup',
        'active' => 1,
        'available' => 1,
      ]);
      // Emails and automations are on from the first install (sites that switched it off keep their choice)
      $wpdb->insert($tableName, [
        'slug' => 'eca',
        'active' => 1,
        'available' => 1,
      ]);
      if (!get_option('ppsgen_greetings_oneday')) {
        update_option('ppsgen_greetings_oneday', date('Y-m-d H:i:s', time() + 86400));
      }
      // A clean install (not a site coming from the classic PopUp plugin): the first visit to the plugin opens the
      // Overview, later visits the Dashboard (see DashboardModulePpsgen::maybeOpenOverviewFirst)
      if (!ppsgen_is_legacy_user()) {
        add_option('ppsgen_overview_first', 1, '', false);
      }
    }
    if (!$this->exist('ppsgen_options')) {
      global $wpdb;
      $charset = $wpdb->get_charset_collate();
      $tableName = $wpdb->prefix . 'ppsgen_options';
      $sql = "CREATE TABLE $tableName (
          `option_id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
          `mod_slug` VARCHAR(100) NOT NULL,
          `mod_obj_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
          `option_group` VARCHAR(255) NOT NULL,
          `option_name`  VARCHAR(255) NOT NULL,
          `option_value` LONGTEXT NOT NULL,
          `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `date_edited` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`option_id`),
          UNIQUE KEY `mod_option` (`mod_slug`, `mod_obj_id`, `option_name`),
          KEY `mod_lookup` (`mod_slug`, `mod_obj_id`)
      ) $charset;";
      require_once ABSPATH . 'wp-admin/includes/upgrade.php';
      dbDelta($sql);
    }

    $this->maybeMigrate();
    $this->maybeMigrateNameRule();
    $this->maybeRelinkFormContactFields();
    $this->maybeSplitLegacyCommaSubjects();
    $this->maybeClearInheritedStats();
    // B223: once, contacts that have a bounce tag now get the delivery-failure mark (after the modules are up: it
    // reads the mail settings)
    if (!get_option('ppsgen_bounce_marks_done')) {
      add_action('admin_init', static function () {
        require_once PPSGEN_PLUGIN_DIR . 'modules/contact/bounce.php';
        CesBouncePpsgen::migrate();
      });
    }
  }

  // CES 2.3.0 (B224): a form / popup that got the id of a deleted one showed that one's statistics (views, submits,
  // A/B). New ones start empty now (ppsgen_reset_new_object). Once, for those made before: only what can be told apart
  // for sure goes: a statistics or A/B row written more than a day BEFORE the form / popup itself was made (its own
  // rows are written after it; the day covers the database and WordPress clocks). Day-by-day popup counts are kept
  // (popups moved from Classic carry their older days on purpose).
  public function maybeClearInheritedStats(): bool
  {
    global $wpdb;
    if (get_option('ppsgen_inherited_stats_cleared') || !$this->exist('ppsgen_options')) {
      return false;
    }
    $p = $wpdb->prefix;
    $n = 0;
    foreach (['form' => ['ppsgen_forms', "'stats'"], 'popup' => ['ppsgen_popups', "'stats', 'ab'"]] as $slug => [$table, $groups]) {
      if (!$this->exist($table)) {
        continue;
      }
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and groups are fixed here
      $n += (int) $wpdb->query($wpdb->prepare("DELETE o FROM {$p}ppsgen_options o INNER JOIN {$p}{$table} t ON t.id = o.mod_obj_id WHERE o.mod_slug = %s AND o.mod_obj_id > 0 AND o.option_group IN ({$groups}) AND t.created_at > '2000-01-01' AND o.date_created < DATE_SUB(t.created_at, INTERVAL 1 DAY)", $slug));
    }
    update_option('ppsgen_inherited_stats_cleared', 1, false);
    return $n > 0;
  }

  // CES 2.3.0 (B216): up to 2.2.x the email subject field said "several subject variants separated by commas or new
  // lines" and the sender split on both, so "Thank you, and 40% off" went out as two subjects. From 2.3.0 only a new line
  // separates, a comma is part of the subject. Once: a step saved before keeps what it sent: a ONE-line subject with
  // commas becomes those variants, one per line (as the field now shows them). Subjects with line breaks were written
  // one per line and are not changed: they are sent whole from now on.
  public function maybeSplitLegacyCommaSubjects(): bool
  {
    global $wpdb;
    if (get_option('ppsgen_subject_lines') || !$this->exist('ppsgen_eca_chain_step')) {
      return false;
    }
    $changed = 0;
    $rows = $wpdb->get_results("SELECT id, settings FROM {$wpdb->prefix}ppsgen_eca_chain_step WHERE settings LIKE '%email_subject%'", ARRAY_A);
    foreach ((array) $rows as $row) {
      $raw = (string) $row['settings'];
      $settings = json_decode($raw, true);
      $isJson = is_array($settings);
      if (!$isJson && is_serialized($raw)) {
        $settings = @unserialize(trim($raw), ['allowed_classes' => false]);
      }
      if (!is_array($settings) || !isset($settings['email_subject']) || !is_string($settings['email_subject'])) {
        continue;
      }
      $subject = $settings['email_subject'];
      if (strpos($subject, ',') === false || preg_match('/[\r\n]/', $subject)) {
        continue;
      }
      $variants = array_values(array_filter(array_map('trim', explode(',', $subject)), 'strlen'));
      if (count($variants) < 2) {
        continue;
      }
      $settings['email_subject'] = implode("\n", $variants);
      $wpdb->update($wpdb->prefix . 'ppsgen_eca_chain_step', [
        'settings' => $isJson ? (string) wp_json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : maybe_serialize($settings),
      ], ['id' => (int) $row['id']]);
      $changed++;
    }
    update_option('ppsgen_subject_lines', 1, false);
    return $changed > 0;
  }

  // CES 2.3.0 (B211): form fields installed from a template kept the template site's contact field id in their
  // settings ("field_id": 3 = email there). Saving such a form took the type and the link of this site's field
  // number 3 (maybe a "message" textarea): the email field became a textarea linked to the wrong contact field.
  // Once: every form field that names its contact field by slug is linked again to this site's field with that slug,
  // with that field's type. Only fields whose id does not match are changed; submissions (kept by field key) are not.
  public function maybeRelinkFormContactFields(): bool
  {
    global $wpdb;
    if (get_option('ppsgen_form_fields_relinked') || !$this->exist('ppsgen_form_fields') || !$this->exist('ppsgen_contact_fields')) {
      return false;
    }
    $byslug = [];
    foreach ((array) $wpdb->get_results("SELECT id, slug, field_type FROM {$wpdb->prefix}ppsgen_contact_fields", ARRAY_A) as $row) {
      $byslug[(string) $row['slug']] = $row;
    }
    $changed = 0;
    $rows = $wpdb->get_results("SELECT id, cf_id, settings FROM {$wpdb->prefix}ppsgen_form_fields WHERE settings LIKE '%\"field_slug\"%'", ARRAY_A);
    foreach ((array) $rows as $row) {
      $settings = json_decode((string) $row['settings'], true);
      $slug = is_array($settings) ? (string) ($settings['field_slug'] ?? '') : '';
      if ($slug === '' || empty($byslug[$slug])) {
        continue;
      }
      $cf = $byslug[$slug];
      $id = (int) $cf['id'];
      if ((int) ($settings['field_id'] ?? 0) === $id && (int) $row['cf_id'] === $id) {
        continue;
      }
      $settings['field_id'] = (string) $id;
      if ((string) $cf['field_type'] !== '') {
        $settings['field_type'] = (string) $cf['field_type'];
      }
      $wpdb->update($wpdb->prefix . 'ppsgen_form_fields', [
        'cf_id' => $id,
        'settings' => (string) wp_json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
      ], ['id' => (int) $row['id']]);
      $changed++;
    }
    update_option('ppsgen_form_fields_relinked', 1, false);
    return $changed > 0;
  }

  // Moves CRM and form fields that still hold an old default name rule ("a-Z letters") to PPSGEN_NAME_PATTERN.
  // Runs once per rule value on an admin page load, so changing PPSGEN_NAME_PATTERN updates existing sites too.
  // Only exact old defaults change (ppsgen_upgrade_name_rule_settings); custom rules are never touched.
  public function maybeMigrateNameRule(): bool
  {
    global $wpdb;
    if (!function_exists('ppsgen_upgrade_name_rule_settings')) {
      return false;
    }
    $target = ppsgen_name_pattern_stored();
    if ((string) get_option('ppsgen_name_rule', '') === $target) {
      return false;
    }
    $changed = 0;
    foreach (['ppsgen_contact_fields', 'ppsgen_form_fields'] as $table) {
      if (!$this->exist($table)) {
        continue;
      }
      $tableName = $wpdb->prefix . $table;
      $rows = $wpdb->get_results("SELECT id, settings FROM {$tableName} WHERE settings LIKE '%\"pattern\"%'", ARRAY_A);
      foreach ($rows ?: [] as $row) {
        $settings = ppsgen_upgrade_name_rule_settings((string) $row['settings']);
        if ($settings !== (string) $row['settings']) {
          $wpdb->update($tableName, ['settings' => $settings], ['id' => (int) $row['id']]);
          $changed++;
        }
      }
    }
    update_option('ppsgen_name_rule', $target, true);
    return $changed > 0;
  }

  public function maybeMigrate(): bool
  {
    $currentVersion = defined('PPSGEN_VERSION') ? (string) PPSGEN_VERSION : '0';
    $optionKey = 'ppsgen_installer_last_version';
    $lastVersion = (string) get_option($optionKey, '0');

    if (version_compare($lastVersion, $currentVersion, '>=')) {
      return false;
    }

    $migrated = false;
    if ($this->maybeMigrateTemplateModuleRegistration()) {
      $migrated = true;
    }

    update_option($optionKey, $currentVersion);
    return $migrated;
  }

  protected function maybeMigrateTemplateModuleRegistration(): bool
  {
    global $wpdb;

    if (!$this->exist('ppsgen_modules')) {
      return false;
    }

    $tableName = $wpdb->prefix . 'ppsgen_modules';
    $templateModuleId = $wpdb->get_var(
      $wpdb->prepare("SELECT module_id FROM {$tableName} WHERE slug = %s LIMIT 1", 'template')
    );

    if (!empty($templateModuleId)) {
      return false;
    }

    $inserted = $wpdb->insert($tableName, [
      'slug' => 'template',
      'active' => 1,
      'available' => 1,
    ]);

    return $inserted !== false;
  }

  public function exist(string $table): bool
  {
    global $wpdb;
    $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    if (empty($safeTable)) {
      return false;
    }
    $tableName = $wpdb->prefix . $safeTable;
    $res = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tableName));
    return !empty($res);
  }

  public function handleAddonInstall($filePath)
  {
    if (!$this->isAddonFileTrusted($filePath)) {
      return;
    }
    $this->registerAddon($filePath);
  }

  /**
   * WP-Cron: an add-on (CES PRO) that came while nobody opened wp-admin (automatic updates) gets its modules registered
   * here, so the next run loads them (the Classic licence import waits for the PRO licence module). Once: an add-on
   * that has its rows already is left alone, the rows stay what the admin pages made them.
   */
  public function handleAddonInstallIfMissing($filePath)
  {
    global $wpdb;
    if (!$this->isAddonFileTrusted($filePath) || !$this->exist('ppsgen_modules')) {
      return;
    }
    $folder = basename(dirname((string) realpath($filePath)));
    if ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_modules WHERE addon_folder = %s", $folder)) > 0) {
      return;
    }
    $this->registerAddon($filePath);
  }

  public function handleAddonDeactivation($filePath)
  {
    if (!$this->isAddonFileTrusted($filePath)) {
      return;
    }
    $this->deactivateAddon($filePath);
  }

  public function handleDeactivation()
  {
    global $wpdb;
    $this->_frame->deactivatePlugin();
  }

  private function registerAddon($filePath)
  {
    global $wpdb;
    $realPath = realpath($filePath);
    $addonFolder = basename(dirname($realPath));
    $addonName = strtolower(preg_replace('/[^a-z_-]/', '', basename($realPath, '.php')));
    $xmlPath = dirname($realPath) . DIRECTORY_SEPARATOR . 'addon.xml';
    if (!file_exists($xmlPath)) {
      return;
    }
    $xml = simplexml_load_file($xmlPath);
    if (!$xml || !isset($xml->modules->module)) {
      return;
    }
    foreach ($xml->modules->module as $mod) {
      $slug = (string) $mod->slug;
      $parent = isset($mod->parent) ? (string) $mod->parent : '';
      $active = (int) $mod->active;
      $type = (int) $mod->type;
      // CES 2.3.0: a feature module of an add-on (GeoLite, PRO extensions) is always on, whatever its addon.xml says
      if (in_array($type, [0, 3], true)) {
        $active = 1;
      }
      $addonPath = '';
      if ($type === 4) {
        $addonPath = isset($mod->path) ? (string) $mod->path : '';
      }
      $exists = $wpdb->get_var($wpdb->prepare("SELECT module_id FROM {$wpdb->prefix}ppsgen_modules WHERE slug = %s AND addon_name = %s", $slug, $addonName));
      $data = [
        'slug' => $slug,
        'parent' => $parent,
        'addon_name' => $addonName,
        'addon_folder' => $addonFolder,
        'addon_path' => $addonPath,
        'available' => 1,
        'type' => $type,
      ];
      if ($exists) {
        if ($active === 1) {
          $data['active'] = 1;
        }
        $wpdb->update("{$wpdb->prefix}ppsgen_modules", $data, ['module_id' => $exists]);
      } else {
        $data['active'] = $active;
        $wpdb->insert("{$wpdb->prefix}ppsgen_modules", $data);
      }
    }
  }

  private function deactivateAddon($filePath)
  {
    global $wpdb;
    $realPath = realpath($filePath);
    $addonFolder = basename(dirname($realPath));
    $addonName = strtolower(preg_replace('/[^a-z_-]/', '', basename($realPath, '.php')));
    $xmlPath = dirname($realPath) . DIRECTORY_SEPARATOR . 'addon.xml';
    if (!file_exists($xmlPath)) {
      return;
    }
    $xml = simplexml_load_file($xmlPath);
    if (!$xml || !isset($xml->modules->module)) {
      return;
    }
    foreach ($xml->modules->module as $mod) {
      $slug = (string) $mod->slug;
      if (!empty($this->_frame->getModule($slug))) {
        $this->_frame->getModule($slug)->deactivatePluginHook();
      }
    }
  }

  private function isAddonFileTrusted($filePath): bool
  {
    if (!is_file($filePath)) {
      return false;
    }
    $realPath = realpath($filePath);
    if (!$realPath) {
      return false;
    }
    $isPpsgenAddon = stripos($realPath, 'ppsgen') !== false;
    $isPopupSupsysticAddon = stripos($realPath, 'popup-by-supsystic') !== false;
    if (!$isPpsgenAddon && !$isPopupSupsysticAddon) {
      return false;
    }
    $dirName = basename(dirname($realPath));
    $baseName = basename($realPath);
    $isKnownAddonName =
      stripos($dirName, 'ppsgen') !== false ||
      stripos($baseName, 'ppsgen') !== false ||
      stripos($dirName, 'popup-by-supsystic') !== false ||
      stripos($baseName, 'popup-by-supsystic') !== false;
    if (!$isKnownAddonName) {
      return false;
    }
    if (!function_exists('get_plugins')) {
      require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $pluginBasename = plugin_basename($realPath);
    $allPlugins = get_plugins();
    if (!isset($allPlugins[$pluginBasename])) {
      return false;
    }
    return true;
  }
}
