<?php

if (!defined('ABSPATH')) {
  exit();
}

class DashboardModelPpsgen extends BaseModelPpsgen
{
  protected $mailConfigStorageChecked = false;

  public function installTables()
  {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $tableName = $this->getMailConfigTable();
    $sql = "CREATE TABLE $tableName (
      `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      `name` VARCHAR(255) NOT NULL,
      `settings` LONGTEXT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`)
    ) $charset;";
    dbDelta($sql);
    $this->migrateLegacyMailConfig();
    $this->ensureDefaultMailConfigId();
  }

  public function ensureMailConfigStorage(): void
  {
    if ($this->mailConfigStorageChecked) {
      return;
    }
    global $wpdb;
    $this->mailConfigStorageChecked = true;
    $table = $this->getMailConfigTable();
    $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
    if ($exists !== $table) {
      $this->installTables();
      return;
    }
    $this->migrateLegacyMailConfig();
    $this->ensureDefaultMailConfigId();
  }

  public function updateOptions($data, $group = '')
  {
    if (!empty($data)) {
      foreach ($data as $slug => $module) {
        foreach ($module as $keyOpt => $keyVal) {
          if ($keyOpt == 'mail_daily_limit') {
            $this->updateOption('mail_remaining', 'options', $keyVal, 0, 'dashboard', 'json');
          }
          if ($slug === 'dashboard' && $keyOpt === 'eca_tracking_query_prefix') {
            $keyVal = function_exists('ppsgen_sanitize_eca_tracking_query_prefix') ? ppsgen_sanitize_eca_tracking_query_prefix($keyVal) : sanitize_key((string) $keyVal);
            if ($keyVal === '' && function_exists('ppsgen_get_default_eca_tracking_query_prefix')) {
              $keyVal = ppsgen_get_default_eca_tracking_query_prefix();
            }
          }
          $this->updateOption($keyOpt, $group, $keyVal, 0, $slug, 'json');
        }
      }
      return true;
    }
  }

  protected function getMailConfigTable(): string
  {
    global $wpdb;
    return $wpdb->prefix . 'ppsgen_mail_configs';
  }

  protected function prepareMailConfigSettingsForRuntime(array $settings, int $configId = 0): array
  {
    $defaults = $this->getMailConfigDefaultSettings();
    $settings = wp_parse_args($settings, $defaults);
    $this->getFrame()->core('helper')->bootProMailProviders();
    $providerOptions = $this->getMailConfigProviderOptions();
    $settings['provider_type'] = sanitize_key((string) ($settings['provider_type'] ?? 'custom_smtp_imap'));
    if (empty($providerOptions[$settings['provider_type']])) {
      $settings['provider_type'] = 'custom_smtp_imap';
    }
    $settings = $this->getFrame()->core('eventDispatcher')->applyFilters(
      'dashboard.mail_config.normalize_settings',
      $settings,
      ['settings' => $settings],
      $configId,
      ['settings' => $settings]
    );
    return wp_parse_args($settings, $defaults);
  }

  public function getMailConfigDefaultSettings(): array
  {
    return [
      'provider_type' => 'custom_smtp_imap',
      'mail_method' => 'mail',
      'mail_from_email' => get_bloginfo('admin_email'),
      'mail_from_name' => get_bloginfo('name'),
      'smtp_server_name' => '',
      'imap_server_name' => '',
      'smtp_login' => '',
      'smtp_password' => '',
      'smtp_port' => 465,
      'imap_port' => 993,
      'smtp_timeout' => 0,
      'smtp_secure' => 'ssl',
      'mail_daily_limit' => 300,
      'mail_delay' => 1,
      'mail_batch_size' => 10,
      'mail_remaining' => 300,
      'mail_reset_ts' => 0,
      'auto_bounce_enabled' => 0,
      'auto_bounce_interval' => 15,
      'auto_bounce_move_to_trash' => 1,
      'auto_bounce_tag_ids' => [],
      'auto_bounce_tag_slugs' => 'email_error',
      'auto_bounce_tag_slug' => 'email_error',
      'auto_bounce_max_messages_per_run' => 50,
      'auto_bounce_create_unknown_contacts' => 0,
      'auto_bounce_unknown_contact_tag_ids' => [],
      'auto_bounce_unknown_contact_tag_slugs' => '',
      'auto_bounce_last_run_ts' => 0,
    ];
  }

  public function getMailConfigAutoBounceIntervalOptions(): array
  {
    return [
      1 => __('Every minute', 'popup-by-supsystic'),
      5 => __('Every 5 minutes', 'popup-by-supsystic'),
      10 => __('Every 10 minutes', 'popup-by-supsystic'),
      15 => __('Every 15 minutes', 'popup-by-supsystic'),
      30 => __('Every 30 minutes', 'popup-by-supsystic'),
      60 => __('Every hour', 'popup-by-supsystic'),
    ];
  }

  public function getMailConfigProviderOptions(): array
  {
    $this->getFrame()->core('helper')->bootProMailProviders();
    $options = [
      'custom_smtp_imap' => __('Custom SMTP / IMAP', 'popup-by-supsystic'),
      'google_workspace' => __('Google Workspace (PRO)', 'popup-by-supsystic'),
      'zoho_mail' => __('Zoho Mail (PRO)', 'popup-by-supsystic'),
      'fastmail' => __('Fastmail (PRO)', 'popup-by-supsystic'),
      'sendgrid' => __('SendGrid (PRO)', 'popup-by-supsystic'),
      'mailgun' => __('Mailgun (PRO)', 'popup-by-supsystic'),
      'brevo' => __('Brevo (PRO)', 'popup-by-supsystic'),
      'postmark' => __('Postmark (PRO)', 'popup-by-supsystic'),
      'smtp2go' => __('SMTP2GO (PRO)', 'popup-by-supsystic'),
      'resend' => __('Resend (PRO)', 'popup-by-supsystic'),
      'amazon_ses' => __('Amazon SES (PRO)', 'popup-by-supsystic'),
      'microsoft_365' => __('Microsoft 365 (PRO)', 'popup-by-supsystic'),
    ];
    return $this->getFrame()->core('eventDispatcher')->applyFilters('dashboard.mail_config.provider_options', $options);
  }

  public function getMailConfigProviderLabel(string $providerType): string
  {
    $options = $this->getMailConfigProviderOptions();
    return !empty($options[$providerType]) ? (string) $options[$providerType] : (string) $options['custom_smtp_imap'];
  }

  public function isProMailConfigProvider(string $providerType): bool
  {
    return in_array($providerType, ['microsoft_365', 'google_workspace', 'zoho_mail', 'fastmail', 'sendgrid', 'mailgun', 'brevo', 'postmark', 'smtp2go', 'resend', 'amazon_ses'], true);
  }

  public function getLegacyMailConfigSettings(): array
  {
    $defaults = $this->getMailConfigDefaultSettings();
    foreach (array_keys($defaults) as $key) {
      $value = $this->getOption($key, 'options', 0, 'dashboard');
      if ($value !== null && $value !== '') {
        $defaults[$key] = $value;
      }
    }
    return $defaults;
  }

  protected function migrateLegacyMailConfig(): void
  {
    global $wpdb;
    $table = $this->getMailConfigTable();
    $exists = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    if ($exists > 0) {
      return;
    }
    $legacy = $this->getLegacyMailConfigSettings();
    $hasLegacyData = false;
    foreach (['smtp_server_name', 'imap_server_name', 'smtp_login', 'smtp_password', 'mail_from_email'] as $key) {
      if (!empty($legacy[$key])) {
        $hasLegacyData = true;
        break;
      }
    }
    if (!$hasLegacyData) {
      return;
    }
    $now = current_time('mysql');
    $wpdb->insert($table, [
      'name' => __('Primary Mail Config', 'popup-by-supsystic'),
      'settings' => $this->_prepareValueToStore($legacy, 'json'),
      'created_at' => $now,
      'updated_at' => $now,
    ]);
    $configId = (int) $wpdb->insert_id;
    if ($configId > 0) {
      $this->updateOption('default_mail_config_id', 'options', $configId, 0, 'dashboard', 'json');
    }
  }

  public function getMailConfigs(): array
  {
    $this->ensureMailConfigStorage();
    global $wpdb;
    $rows = $wpdb->get_results("SELECT * FROM {$this->getMailConfigTable()} ORDER BY id ASC", ARRAY_A);
    if (empty($rows)) {
      return [];
    }
    $defaultId = $this->getDefaultMailConfigId();
    $defaults = $this->getMailConfigDefaultSettings();
    foreach ($rows as $key => $row) {
      $settings = !empty($row['settings']) ? $this->_prepareValueFromStore($row['settings']) : [];
      if (!is_array($settings)) {
        $settings = [];
      }
      $settings = $this->prepareMailConfigSettingsForRuntime($settings, (int) ($row['id'] ?? 0));
      $rows[$key]['settings'] = $settings;
      $rows[$key]['is_default'] = (int) $row['id'] === $defaultId;
    }
    return $rows;
  }

  public function getMailConfigById(int $id): array
  {
    $this->ensureMailConfigStorage();
    global $wpdb;
    if ($id <= 0) {
      return [];
    }
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->getMailConfigTable()} WHERE id = %d", $id), ARRAY_A);
    if (empty($row)) {
      return [];
    }
    $settings = !empty($row['settings']) ? $this->_prepareValueFromStore($row['settings']) : [];
    if (!is_array($settings)) {
      $settings = [];
    }
    $row['settings'] = $this->prepareMailConfigSettingsForRuntime($settings, $id);
    $row['is_default'] = $id === $this->getDefaultMailConfigId();
    return $row;
  }

  public function getMailConfigOptions(bool $includeEmpty = false): array
  {
    $options = [];
    if ($includeEmpty) {
      $options[0] = '';
    }
    foreach ($this->getMailConfigs() as $row) {
      $label = (string) ($row['name'] ?? ('#' . (int) ($row['id'] ?? 0)));
      if (!empty($row['is_default'])) {
        $label .= ' (' . __('Default', 'popup-by-supsystic') . ')';
      }
      $options[(int) $row['id']] = $label;
    }
    return $options;
  }

  public function getDefaultMailConfigId(): int
  {
    $this->ensureMailConfigStorage();
    return (int) $this->getOption('default_mail_config_id', 'options', 0, 'dashboard');
  }

  public function ensureDefaultMailConfigId(): int
  {
    $this->mailConfigStorageChecked = true;
    global $wpdb;
    $defaultId = $this->getDefaultMailConfigId();
    if ($defaultId > 0) {
      $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->getMailConfigTable()} WHERE id = %d", $defaultId));
      if ($exists > 0) {
        return $defaultId;
      }
    }
    $firstId = (int) $wpdb->get_var("SELECT id FROM {$this->getMailConfigTable()} ORDER BY id ASC LIMIT 1");
    if ($firstId > 0) {
      $this->updateOption('default_mail_config_id', 'options', $firstId, 0, 'dashboard', 'json');
      return $firstId;
    }
    $this->updateOption('default_mail_config_id', 'options', 0, 0, 'dashboard', 'json');
    return 0;
  }

  public function normalizeMailConfigPayload(array $data, int $configId = 0): array
  {
    $this->getFrame()->core('helper')->bootProMailProviders();
    $name = !empty($data['name']) ? sanitize_text_field($data['name']) : '';
    $settings = !empty($data['settings']) && is_array($data['settings']) ? $data['settings'] : [];
    $defaults = $this->getMailConfigDefaultSettings();
    $existing = $configId > 0 ? $this->getMailConfigById($configId) : [];
    $settings = wp_parse_args($settings, $defaults);
    $providerOptions = $this->getMailConfigProviderOptions();
    $settings['provider_type'] = sanitize_key((string) ($settings['provider_type'] ?? 'custom_smtp_imap'));
    if (empty($providerOptions[$settings['provider_type']])) {
      $settings['provider_type'] = 'custom_smtp_imap';
    }
    $settings['mail_method'] = ($settings['mail_method'] ?? 'mail') === 'smtp' ? 'smtp' : 'mail';
    $settings['mail_from_email'] = sanitize_email((string) ($settings['mail_from_email'] ?? ''));
    $settings['mail_from_name'] = sanitize_text_field((string) ($settings['mail_from_name'] ?? ''));
    $settings['smtp_server_name'] = sanitize_text_field((string) ($settings['smtp_server_name'] ?? ''));
    $settings['imap_server_name'] = sanitize_text_field((string) ($settings['imap_server_name'] ?? ''));
    $settings['smtp_login'] = sanitize_text_field((string) ($settings['smtp_login'] ?? ''));
    $settings['smtp_password'] = sanitize_text_field((string) ($settings['smtp_password'] ?? ''));
    if ($configId > 0 && $settings['smtp_password'] === '' && !empty($existing['settings']['smtp_password'])) {
      $settings['smtp_password'] = (string) $existing['settings']['smtp_password'];
    }
    $settings['smtp_port'] = max(0, (int) ($settings['smtp_port'] ?? 0));
    $settings['imap_port'] = max(0, (int) ($settings['imap_port'] ?? 0));
    $settings['smtp_timeout'] = max(0, (int) ($settings['smtp_timeout'] ?? 0));
    $settings['smtp_secure'] = in_array(($settings['smtp_secure'] ?? 'ssl'), ['ssl', 'tls'], true) ? $settings['smtp_secure'] : 'ssl';
    $settings['mail_daily_limit'] = max(0, (int) ($settings['mail_daily_limit'] ?? 300));
    $settings['mail_delay'] = max(0, (int) ($settings['mail_delay'] ?? 1));
    $settings['mail_batch_size'] = max(0, (int) ($settings['mail_batch_size'] ?? 10));
    $settings['mail_remaining'] = isset($settings['mail_remaining']) ? max(0, (int) $settings['mail_remaining']) : $settings['mail_daily_limit'];
    $settings['mail_reset_ts'] = isset($settings['mail_reset_ts']) ? (int) $settings['mail_reset_ts'] : 0;
    $autoBounceIntervalOptions = $this->getMailConfigAutoBounceIntervalOptions();
    $settings['auto_bounce_enabled'] = !empty($settings['auto_bounce_enabled']) ? 1 : 0;
    $settings['auto_bounce_interval'] = (int) ($settings['auto_bounce_interval'] ?? 15);
    if (empty($autoBounceIntervalOptions[$settings['auto_bounce_interval']])) {
      $settings['auto_bounce_interval'] = 15;
    }
    $settings['auto_bounce_move_to_trash'] = !empty($settings['auto_bounce_move_to_trash']) ? 1 : 0;
    if ($configId > 0 && !array_key_exists('auto_bounce_tag_ids', $data['settings'] ?? []) && !empty($existing['settings']['auto_bounce_tag_ids']) && is_array($existing['settings']['auto_bounce_tag_ids'])) {
      $settings['auto_bounce_tag_ids'] = $existing['settings']['auto_bounce_tag_ids'];
    }
    $bounceTagIds = !empty($settings['auto_bounce_tag_ids']) && is_array($settings['auto_bounce_tag_ids'])
      ? $settings['auto_bounce_tag_ids']
      : [];
    $settings['auto_bounce_tag_ids'] = array_values(array_unique(array_filter(array_map('absint', $bounceTagIds))));
    if ($configId > 0 && !array_key_exists('auto_bounce_tag_slugs', $data['settings'] ?? []) && !empty($existing['settings']['auto_bounce_tag_slugs'])) {
      $settings['auto_bounce_tag_slugs'] = (string) $existing['settings']['auto_bounce_tag_slugs'];
    }
    $legacyBounceTagSlug = sanitize_key((string) ($settings['auto_bounce_tag_slug'] ?? 'email_error'));
    $bounceTagSlugs = !empty($settings['auto_bounce_tag_slugs']) ? (string) $settings['auto_bounce_tag_slugs'] : '';
    if ($bounceTagSlugs === '' && $legacyBounceTagSlug !== '') {
      $bounceTagSlugs = $legacyBounceTagSlug;
    }
    $bounceTagSlugParts = preg_split('/[\r\n,]+/', $bounceTagSlugs);
    if (!is_array($bounceTagSlugParts)) {
      $bounceTagSlugParts = [];
    }
    $bounceTagSlugParts = array_values(array_unique(array_filter(array_map(static function ($slug) {
      return sanitize_key((string) $slug);
    }, $bounceTagSlugParts))));
    if (empty($bounceTagSlugParts)) {
      $bounceTagSlugParts = ['email_error'];
    }
    $settings['auto_bounce_tag_slugs'] = implode(', ', $bounceTagSlugParts);
    $settings['auto_bounce_tag_slug'] = sanitize_key((string) ($settings['auto_bounce_tag_slug'] ?? 'email_error'));
    $settings['auto_bounce_tag_slug'] = !empty($bounceTagSlugParts[0]) ? (string) $bounceTagSlugParts[0] : 'email_error';
    $settings['auto_bounce_max_messages_per_run'] = max(1, (int) ($settings['auto_bounce_max_messages_per_run'] ?? 50));
    $settings['auto_bounce_create_unknown_contacts'] = !empty($settings['auto_bounce_create_unknown_contacts']) ? 1 : 0;
    if ($configId > 0 && !array_key_exists('auto_bounce_unknown_contact_tag_ids', $data['settings'] ?? []) && !empty($existing['settings']['auto_bounce_unknown_contact_tag_ids']) && is_array($existing['settings']['auto_bounce_unknown_contact_tag_ids'])) {
      $settings['auto_bounce_unknown_contact_tag_ids'] = $existing['settings']['auto_bounce_unknown_contact_tag_ids'];
    }
    $unknownContactTagIds = !empty($settings['auto_bounce_unknown_contact_tag_ids']) && is_array($settings['auto_bounce_unknown_contact_tag_ids'])
      ? $settings['auto_bounce_unknown_contact_tag_ids']
      : [];
    $settings['auto_bounce_unknown_contact_tag_ids'] = array_values(array_unique(array_filter(array_map('absint', $unknownContactTagIds))));
    if ($configId > 0 && !array_key_exists('auto_bounce_unknown_contact_tag_slugs', $data['settings'] ?? []) && !empty($existing['settings']['auto_bounce_unknown_contact_tag_slugs'])) {
      $settings['auto_bounce_unknown_contact_tag_slugs'] = (string) $existing['settings']['auto_bounce_unknown_contact_tag_slugs'];
    }
    $unknownContactTagSlugs = !empty($settings['auto_bounce_unknown_contact_tag_slugs']) ? (string) $settings['auto_bounce_unknown_contact_tag_slugs'] : '';
    $unknownContactTagSlugParts = preg_split('/[\r\n,]+/', $unknownContactTagSlugs);
    if (!is_array($unknownContactTagSlugParts)) {
      $unknownContactTagSlugParts = [];
    }
    $unknownContactTagSlugParts = array_values(array_unique(array_filter(array_map(static function ($slug) {
      return sanitize_key((string) $slug);
    }, $unknownContactTagSlugParts))));
    $settings['auto_bounce_unknown_contact_tag_slugs'] = implode(', ', $unknownContactTagSlugParts);
    $settings['auto_bounce_last_run_ts'] = !empty($existing['settings']['auto_bounce_last_run_ts']) ? (int) $existing['settings']['auto_bounce_last_run_ts'] : 0;
    $settings = $this->getFrame()->core('eventDispatcher')->applyFilters('dashboard.mail_config.normalize_settings', $settings, $data, $configId, $existing);
    return [
      'name' => $name,
      'settings' => $settings,
      'is_default' => !empty($data['is_default']),
    ];
  }

  public function saveMailConfig(array $data, int $configId = 0): int
  {
    $this->ensureMailConfigStorage();
    global $wpdb;
    $normalized = $this->normalizeMailConfigPayload($data, $configId);
    $name = (string) ($normalized['name'] ?? '');
    $settings = is_array($normalized['settings'] ?? null) ? $normalized['settings'] : [];
    if ($name === '') {
      $this->setStatus('error');
      $this->setMessage(__('Config name is required.', 'popup-by-supsystic'));
      return 0;
    }
    $isDefault = !empty($normalized['is_default']);
    $row = [
      'name' => $name,
      'settings' => $this->_prepareValueToStore($settings, 'json'),
    ];
    if ($configId > 0) {
      $res = $wpdb->update($this->getMailConfigTable(), $row, ['id' => $configId]);
      if ($res === false) {
        $this->setStatus('error');
        $this->setMessage(__('Mail config was not updated.', 'popup-by-supsystic'));
        return 0;
      }
    } else {
      $res = $wpdb->insert($this->getMailConfigTable(), $row);
      if (empty($res)) {
        $this->setStatus('error');
        $this->setMessage(__('Mail config was not created.', 'popup-by-supsystic'));
        return 0;
      }
      $configId = (int) $wpdb->insert_id;
    }
    if ($isDefault || $this->getDefaultMailConfigId() <= 0) {
      $this->updateOption('default_mail_config_id', 'options', $configId, 0, 'dashboard', 'json');
    }
    $this->setStatus('success');
    $this->setMessage(__('Mail config is saved.', 'popup-by-supsystic'));
    return $configId;
  }

  public function testMailConfigConnection(array $data, int $configId = 0): array
  {
    $normalized = $this->normalizeMailConfigPayload($data, $configId);
    $settings = is_array($normalized['settings'] ?? null) ? $normalized['settings'] : [];
    $providerType = (string) ($settings['provider_type'] ?? 'custom_smtp_imap');
    $this->getFrame()->core('helper')->bootProMailProviders();
    $providerTestResult = $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('dashboard.mail_config.test_connection', null, $normalized, $configId);
    if (is_array($providerTestResult)) {
      return $providerTestResult;
    }
    if ($this->isProMailConfigProvider($providerType)) {
      $providerLabel = $this->getMailConfigProviderLabel($providerType);
      return [
        'status' => 'error',
        'message' => sprintf(
          __('%s integration is available in the PRO version. Save this config as a placeholder here, then complete provider connection in PRO.', 'popup-by-supsystic'),
          $providerLabel
        ),
        'smtp' => ['status' => 'info', 'message' => __('Provider-specific sending is handled in PRO.', 'popup-by-supsystic')],
        'imap' => ['status' => 'info', 'message' => in_array($providerType, ['google_workspace', 'microsoft_365', 'zoho_mail', 'fastmail'], true) ? __('Mailbox reading and thread sync are handled in PRO.', 'popup-by-supsystic') : __('This provider is send-only in PRO.', 'popup-by-supsystic')],
      ];
    }
    $mailMethod = (string) ($settings['mail_method'] ?? 'mail');
    if ($mailMethod !== 'smtp') {
      return [
        'status' => 'success',
        'message' => __('PHP mail() is selected. SMTP / IMAP connection test is not required for this config.', 'popup-by-supsystic'),
        'smtp' => ['status' => 'info', 'message' => __('SMTP is disabled for this config.', 'popup-by-supsystic')],
        'imap' => ['status' => 'info', 'message' => __('IMAP is disabled for this config.', 'popup-by-supsystic')],
      ];
    }
    $smtpResult = $this->testSmtpConnection($settings);
    $imapResult = $this->testImapConnection($settings);
    $isSuccess = ($smtpResult['status'] ?? 'error') === 'success' && ($imapResult['status'] ?? 'error') === 'success';
    return [
      'status' => $isSuccess ? 'success' : 'error',
      'message' => $isSuccess
        ? __('SMTP and IMAP connections are working correctly.', 'popup-by-supsystic')
        : __('Connection check finished with errors. See details below.', 'popup-by-supsystic'),
      'smtp' => $smtpResult,
      'imap' => $imapResult,
    ];
  }

  protected function testSmtpConnection(array $settings): array
  {
    if (!class_exists('\PHPMailer\PHPMailer\PHPMailer')) {
      $phpmailerDir = trailingslashit(ABSPATH . WPINC . '/PHPMailer');
      if (file_exists($phpmailerDir . 'Exception.php')) {
        require_once $phpmailerDir . 'Exception.php';
      }
      if (file_exists($phpmailerDir . 'PHPMailer.php')) {
        require_once $phpmailerDir . 'PHPMailer.php';
      }
      if (file_exists($phpmailerDir . 'SMTP.php')) {
        require_once $phpmailerDir . 'SMTP.php';
      }
    }
    if (!class_exists('\PHPMailer\PHPMailer\PHPMailer')) {
      return ['status' => 'error', 'message' => __('PHPMailer is not available.', 'popup-by-supsystic')];
    }
    $host = (string) ($settings['smtp_server_name'] ?? '');
    $user = (string) ($settings['smtp_login'] ?? '');
    $pass = (string) ($settings['smtp_password'] ?? '');
    $port = (int) ($settings['smtp_port'] ?? 0);
    $secure = !empty($settings['smtp_secure']) ? (string) $settings['smtp_secure'] : 'ssl';
    $timeout = max(5, (int) ($settings['smtp_timeout'] ?? 10));
    $debugConfig = $this->formatMailConfigTestDebug('smtp', [
      'host' => $host,
      'login' => $user,
      'password_set' => $pass !== '',
      'port' => $port,
      'secure' => $secure,
      'timeout' => $timeout,
      'provider_type' => (string) ($settings['provider_type'] ?? ''),
      'provider_debug_type' => (string) ($settings['provider_debug_type'] ?? ''),
      'mail_method' => (string) ($settings['mail_method'] ?? ''),
    ]);
    if ($host === '' || $user === '' || $pass === '' || $port <= 0) {
      return [
        'status' => 'error',
        'message' => __('SMTP settings are incomplete.', 'popup-by-supsystic'),
        'debug' => $debugConfig,
      ];
    }
    try {
      $phpmailer = new \PHPMailer\PHPMailer\PHPMailer(true);
      $phpmailer->isSMTP();
      $phpmailer->Host = $host;
      $phpmailer->SMTPAuth = true;
      $phpmailer->Username = $user;
      $phpmailer->Password = $pass;
      $phpmailer->Port = $port;
      $phpmailer->SMTPSecure = $secure;
      $phpmailer->Timeout = $timeout;
      $debugLines = [];
      $phpmailer->SMTPDebug = 2;
      $phpmailer->Debugoutput = function ($str, $level) use (&$debugLines) {
        $line = trim(wp_strip_all_tags((string) $str));
        if ($line === '') {
          return;
        }
        $debugLines[] = '[L' . (int) $level . '] ' . $line;
      };
      $connected = $phpmailer->smtpConnect();
      if ($connected) {
        $phpmailer->smtpClose();
        return [
          'status' => 'success',
          'message' => sprintf(__('SMTP connected successfully to %1$s:%2$d.', 'popup-by-supsystic'), $host, $port),
          'debug' => $this->appendMailConfigDebugTranscript($debugConfig, $debugLines),
        ];
      }
      $smtpError = method_exists($phpmailer->getSMTPInstance(), 'getError') ? $phpmailer->getSMTPInstance()->getError() : [];
      $errorCode = !empty($smtpError['smtp_code']) ? ' #' . $smtpError['smtp_code'] : '';
      $errorMessage = !empty($phpmailer->ErrorInfo) ? $phpmailer->ErrorInfo : __('SMTP connection failed.', 'popup-by-supsystic');
      return [
        'status' => 'error',
        'message' => $errorMessage . $errorCode,
        'debug' => $this->appendMailConfigDebugTranscript($debugConfig, $debugLines),
      ];
    } catch (\Exception $e) {
      $code = $e->getCode() ? ' #' . $e->getCode() : '';
      return [
        'status' => 'error',
        'message' => $e->getMessage() . $code,
        'debug' => $debugConfig,
      ];
    }
  }

  protected function testImapConnection(array $settings): array
  {
    if (!function_exists('imap_open')) {
      return ['status' => 'error', 'message' => __('IMAP extension is not available on this server.', 'popup-by-supsystic')];
    }
    $host = (string) ($settings['imap_server_name'] ?? '');
    $user = (string) ($settings['smtp_login'] ?? '');
    $pass = (string) ($settings['smtp_password'] ?? '');
    $port = (int) ($settings['imap_port'] ?? 0);
    $secure = !empty($settings['smtp_secure']) ? (string) $settings['smtp_secure'] : 'ssl';
    $debugConfig = $this->formatMailConfigTestDebug('imap', [
      'host' => $host,
      'login' => $user,
      'password_set' => $pass !== '',
      'port' => $port,
      'secure' => $secure,
      'provider_type' => (string) ($settings['provider_type'] ?? ''),
      'provider_debug_type' => (string) ($settings['provider_debug_type'] ?? ''),
      'mail_method' => (string) ($settings['mail_method'] ?? ''),
    ]);
    if ($host === '' || $user === '' || $pass === '' || $port <= 0) {
      return [
        'status' => 'error',
        'message' => __('IMAP settings are incomplete.', 'popup-by-supsystic'),
        'debug' => $debugConfig,
      ];
    }
    $mailbox = sprintf('{%s:%d/imap/%s}INBOX', $host, $port, $secure);
    imap_timeout(IMAP_OPENTIMEOUT, 20);
    imap_timeout(IMAP_READTIMEOUT, 20);
    $imap = @imap_open($mailbox, $user, $pass);
    if (!$imap) {
      $error = function_exists('imap_last_error') ? (string) imap_last_error() : '';
      return [
        'status' => 'error',
        'message' => $error !== '' ? $error : __('IMAP connection failed.', 'popup-by-supsystic'),
        'debug' => $debugConfig . ' | ' . sprintf(__('Mailbox: %s', 'popup-by-supsystic'), $mailbox),
      ];
    }
    imap_close($imap);
    return [
      'status' => 'success',
      'message' => sprintf(__('IMAP connected successfully to %1$s:%2$d.', 'popup-by-supsystic'), $host, $port),
      'debug' => $debugConfig . ' | ' . sprintf(__('Mailbox: %s', 'popup-by-supsystic'), $mailbox),
    ];
  }

  public function deleteMailConfig(int $configId): bool
  {
    $this->ensureMailConfigStorage();
    global $wpdb;
    if ($configId <= 0) {
      return false;
    }
    $deleted = $wpdb->delete($this->getMailConfigTable(), ['id' => $configId], ['%d']);
    if ($deleted === false) {
      return false;
    }
    if ($this->getDefaultMailConfigId() === $configId) {
      $this->ensureDefaultMailConfigId();
    }
    return true;
  }

  public function getResolvedMailConfigData(int $configId = 0): array
  {
    $this->ensureMailConfigStorage();
    $resolvedId = $configId > 0 ? $configId : $this->ensureDefaultMailConfigId();
    if ($resolvedId > 0) {
      $row = $this->getMailConfigById($resolvedId);
      if (!empty($row)) {
        return [
          'id' => (int) $row['id'],
          'name' => (string) ($row['name'] ?? ''),
          'settings' => is_array($row['settings']) ? $row['settings'] : $this->getMailConfigDefaultSettings(),
          'source' => 'table',
        ];
      }
    }
    return [
      'id' => 0,
      'name' => __('Legacy Mail Settings', 'popup-by-supsystic'),
      'settings' => $this->getLegacyMailConfigSettings(),
      'source' => 'legacy',
    ];
  }

  public function updateResolvedMailConfigSettings(int $configId, array $settings): bool
  {
    global $wpdb;
    if ($configId <= 0) {
      foreach ($settings as $key => $value) {
        $this->updateOption((string) $key, 'options', $value, 0, 'dashboard', 'json');
      }
      return true;
    }
    $row = $this->getMailConfigById($configId);
    if (empty($row)) {
      return false;
    }
    $merged = wp_parse_args($settings, is_array($row['settings']) ? $row['settings'] : []);
    $merged = $this->prepareMailConfigSettingsForRuntime($merged, $configId);
    $updated = $wpdb->update($this->getMailConfigTable(), [
      'settings' => $this->_prepareValueToStore($merged, 'json'),
    ], ['id' => $configId], ['%s'], ['%d']);
    return $updated !== false;
  }

  protected function formatMailConfigTestDebug(string $type, array $data): string
  {
    $parts = [
      strtoupper($type),
      sprintf(__('provider: %s', 'popup-by-supsystic'), (string) ($data['provider_debug_type'] ?? $data['provider_type'] ?? '')),
      sprintf(__('mode: %s', 'popup-by-supsystic'), (string) ($data['mail_method'] ?? '')),
      sprintf(__('host: %s', 'popup-by-supsystic'), (string) ($data['host'] ?? '')),
      sprintf(__('login: %s', 'popup-by-supsystic'), (string) ($data['login'] ?? '')),
      sprintf(__('password: %s', 'popup-by-supsystic'), !empty($data['password_set']) ? __('set', 'popup-by-supsystic') : __('empty', 'popup-by-supsystic')),
      sprintf(__('port: %d', 'popup-by-supsystic'), (int) ($data['port'] ?? 0)),
      sprintf(__('encryption: %s', 'popup-by-supsystic'), (string) ($data['secure'] ?? '')),
    ];
    if (isset($data['timeout'])) {
      $parts[] = sprintf(__('timeout: %d', 'popup-by-supsystic'), (int) $data['timeout']);
    }
    return implode(' | ', $parts);
  }

  protected function appendMailConfigDebugTranscript(string $debugConfig, array $debugLines): string
  {
    $debugLines = array_values(array_filter(array_map('trim', $debugLines)));
    if (empty($debugLines)) {
      return $debugConfig;
    }
    return $debugConfig . ' | ' . implode(' | ', array_slice($debugLines, -6));
  }

  public function getResolvedMailConfigRemaining(int $configId = 0): array
  {
    $config = $this->getResolvedMailConfigData($configId);
    $settings = is_array($config['settings'] ?? null) ? $config['settings'] : [];
    $dailyLimit = max(0, (int) ($settings['mail_daily_limit'] ?? 300));
    $resetTs = (int) ($settings['mail_reset_ts'] ?? 0);
    $now = time();
    if ($resetTs <= 0 || $now >= $resetTs) {
      $settings['mail_remaining'] = $dailyLimit;
      $settings['mail_reset_ts'] = $now + DAY_IN_SECONDS;
      $this->updateResolvedMailConfigSettings((int) ($config['id'] ?? 0), [
        'mail_remaining' => $settings['mail_remaining'],
        'mail_reset_ts' => $settings['mail_reset_ts'],
      ]);
    } else {
      $settings['mail_remaining'] = max(0, (int) ($settings['mail_remaining'] ?? $dailyLimit));
    }
    $config['settings'] = $settings;
    return $config;
  }

  public function consumeResolvedMailConfigLimit(int $configId = 0): array
  {
    $config = $this->getResolvedMailConfigRemaining($configId);
    $settings = is_array($config['settings'] ?? null) ? $config['settings'] : [];
    $remaining = max(0, (int) ($settings['mail_remaining'] ?? 0));
    $newRemaining = max(0, $remaining - 1);
    $settings['mail_remaining'] = $newRemaining;
    $this->updateResolvedMailConfigSettings((int) ($config['id'] ?? 0), ['mail_remaining' => $newRemaining]);
    $config['settings'] = $settings;
    return $config;
  }

  public function hasSmtpMailConfigs(): bool
  {
    $this->ensureMailConfigStorage();
    foreach ($this->getMailConfigs() as $row) {
      if (($row['settings']['mail_method'] ?? 'mail') === 'smtp') {
        return true;
      }
    }
    return ($this->getLegacyMailConfigSettings()['mail_method'] ?? 'mail') === 'smtp';
  }

  public function getBounceMailConfigs(): array
  {
    $this->ensureMailConfigStorage();
    $configs = [];
    foreach ($this->getMailConfigs() as $row) {
      $settings = is_array($row['settings'] ?? null) ? $row['settings'] : [];
      if (($settings['mail_method'] ?? 'mail') !== 'smtp' && !$this->mailConfigSupportsAutoBounce($row)) {
        continue;
      }
      $configs[] = [
        'id' => (int) ($row['id'] ?? 0),
        'name' => (string) ($row['name'] ?? ''),
        'settings' => $settings,
        'source' => 'table',
      ];
    }
    if (empty($configs)) {
      $legacy = $this->getLegacyMailConfigSettings();
      if (($legacy['mail_method'] ?? 'mail') === 'smtp') {
        $configs[] = [
          'id' => 0,
          'name' => __('Legacy Mail Settings', 'popup-by-supsystic'),
          'settings' => $legacy,
          'source' => 'legacy',
        ];
      }
    }
    return $configs;
  }

  public function mailConfigSupportsAutoBounce(array $mailConfig): bool
  {
    $settings = is_array($mailConfig['settings'] ?? null) ? $mailConfig['settings'] : [];
    $supports = (($settings['mail_method'] ?? 'mail') === 'smtp');
    $supports = (bool) $this->getFrame()->core('eventDispatcher')->applyFilters('dashboard.mail_config.supports_auto_bounce', $supports, $mailConfig, $settings);
    if ($supports) {
      return true;
    }
    $providerType = sanitize_key((string) ($settings['provider_type'] ?? ''));
    if ($providerType === '' || $providerType === 'custom_smtp_imap' || !defined('PPSGEN_PRO_PLUGIN_DIR')) {
      return false;
    }
    if (!class_exists('MailProviderManagerPpsgen')) {
      $contractPath = PPSGEN_PRO_PLUGIN_DIR . 'core/api/MailProviderContract.php';
      $abstractPath = PPSGEN_PRO_PLUGIN_DIR . 'core/api/AbstractMailProvider.php';
      $managerPath = PPSGEN_PRO_PLUGIN_DIR . 'core/api/MailProviderManager.php';
      if (!class_exists('MailProviderContractPpsgen') && file_exists($contractPath)) {
        require_once $contractPath;
      }
      if (!class_exists('AbstractMailProviderPpsgen') && file_exists($abstractPath)) {
        require_once $abstractPath;
      }
      if (file_exists($managerPath)) {
        require_once $managerPath;
      }
    }
    $manager = class_exists('MailProviderManagerPpsgen') ? $this->getFrame()->core('MailProviderManager') : null;
    if (!$manager || !method_exists($manager, 'getProviderCapabilities')) {
      return false;
    }
    $capabilities = $manager->getProviderCapabilities($providerType);
    return !empty($capabilities['can_auto_process_mailbox']);
  }

  public function getAutoBounceMailConfigs(int $timestamp = 0): array
  {
    $timestamp = $timestamp > 0 ? $timestamp : time();
    $configs = [];
    foreach ($this->getBounceMailConfigs() as $mailConfig) {
      $settings = is_array($mailConfig['settings'] ?? null) ? $mailConfig['settings'] : [];
      if (!$this->mailConfigSupportsAutoBounce($mailConfig) || empty($settings['auto_bounce_enabled'])) {
        continue;
      }
      $intervalMinutes = max(1, (int) ($settings['auto_bounce_interval'] ?? 15));
      $lastRunTs = (int) ($settings['auto_bounce_last_run_ts'] ?? 0);
      if ($lastRunTs > 0 && ($lastRunTs + ($intervalMinutes * MINUTE_IN_SECONDS)) > $timestamp) {
        continue;
      }
      $configs[] = $mailConfig;
    }
    return $configs;
  }

  public function touchAutoBounceMailConfigRun(int $configId, int $timestamp = 0): bool
  {
    $timestamp = $timestamp > 0 ? $timestamp : time();
    return $this->updateResolvedMailConfigSettings($configId, ['auto_bounce_last_run_ts' => $timestamp]);
  }

  public function activateModule($module)
  {
    if (!empty($module) && !in_array($module, ['dashboard', 'builder', 'contact'])) {
      global $wpdb;
      $moduleStatus = $wpdb->get_row("SELECT active, available, type FROM {$wpdb->prefix}ppsgen_modules WHERE " . $wpdb->prepare(' slug = %s ', [$module]), ARRAY_A);
      if (!empty($moduleStatus)) {
        if (empty($moduleStatus['available']) || !empty($moduleStatus['active'])) {
          return false;
        }
        if (!empty($moduleStatus['available']) && empty($moduleStatus['active'])) {
          $parent = $wpdb->get_var($wpdb->prepare("SELECT parent FROM {$wpdb->prefix}ppsgen_modules WHERE slug = %s", $module));
          if (!empty($parent)) {
            $res = $wpdb->update("{$wpdb->prefix}ppsgen_modules", ['active' => 1], ['slug' => $parent]);
          }
          return $res = $wpdb->update("{$wpdb->prefix}ppsgen_modules", ['active' => 1], ['slug' => $module]);
        }
      }
    }
    return false;
  }

  public function deactivateModule($module)
  {
    if (!empty($module) && !in_array($module, ['dashboard', 'builder', 'contact'])) {
      global $wpdb;
      $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}ppsgen_modules SET active = 0 WHERE parent = %s", $module));
      return $res = $wpdb->update("{$wpdb->prefix}ppsgen_modules", ['active' => 0], ['slug' => $module]);
    }
    return false;
  }

  public function isProAddonActive(): bool
  {
    if (defined('PPSGEN_PRO_PLUGIN_NAME') || class_exists('FrameProPpsgen')) {
      return true;
    }
    if (!function_exists('is_plugin_active')) {
      require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    return function_exists('is_plugin_active') && is_plugin_active('popup-by-supsystic-pro/popup-by-supsystic-pro.php');
  }

  // Renewal reminder in the grace period and the frozen (expired) license state
  public function getProLicenseNoticeData(): array
  {
    if (!function_exists('ppsgen_get_pro_license_info')) {
      return [];
    }
    $info = ppsgen_get_pro_license_info();
    $dateFormat = (string) get_option('date_format', 'Y-m-d');
    if ($info['state'] === 'active') {
      return $this->getProLicenseExpiryNoticeData($info, $dateFormat);
    }
    if (!in_array($info['state'], ['grace', 'expired'], true)) {
      return [];
    }
    return [
      'state' => $info['state'],
      'date_end' => date_i18n($dateFormat, strtotime($info['date_end'])),
      'grace_end' => date_i18n($dateFormat, strtotime($info['grace_end'])),
      'grace_days_left' => (int) $info['grace_days_left'],
      'item_locked' => $info['state'] === 'expired' && ppsgen_is_pro_locked_edit_page(),
      'renew_url' => ppsgen_get_pro_renew_url(),
      'license_url' => admin_url('admin.php?page=ppsgen&tab=license_overview'),
    ];
  }

  // 30, 14 and 7 days before the license ends: what will change if it lapses. Closing it hides it until the next milestone.
  protected function getProLicenseExpiryNoticeData(array $info, string $dateFormat): array
  {
    $dateEnd = strtotime((string) $info['date_end']);
    if (empty($dateEnd)) {
      return [];
    }
    $daysLeft = (int) floor(($dateEnd - strtotime(current_time('Y-m-d'))) / DAY_IN_SECONDS);
    $milestone = $daysLeft <= 7 ? 7 : ($daysLeft <= 14 ? 14 : ($daysLeft <= 30 ? 30 : 0));
    $milestoneKey = $info['date_end'] . '|' . $milestone;
    if ($milestone === 0 || $daysLeft < 0 || (string) get_option('ppsgen_license_expiry_notice_dismissed') === $milestoneKey) {
      return [];
    }
    global $wpdb;
    $count = function (string $table) use ($wpdb): int {
      return $this->ppsgenTableExists($table) ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_{$table}") : 0;
    };
    $eca = $this->getFrame()->getModule('eca');
    $parts = [];
    foreach ([
      [$count('popups'), _n('%d popup', '%d popups', $count('popups'), 'popup-by-supsystic')],
      [$count('forms'), _n('%d form', '%d forms', $count('forms'), 'popup-by-supsystic')],
    ] as [$number, $label]) {
      if ($number > 0) {
        $parts[] = sprintf($label, $number);
      }
    }
    $automations = $eca ? (int) $eca->getModel()->getAutomationLimitSummary()['total'] : 0;
    if ($automations > 0) {
      $parts[] = sprintf(_n('%d automation', '%d automations', $automations, 'popup-by-supsystic'), $automations);
    }
    return [
      'state' => 'expiring',
      'date_end' => date_i18n($dateFormat, $dateEnd),
      'days_left' => $daysLeft,
      'milestone' => $milestoneKey,
      'items' => empty($parts) ? __('your PRO items', 'popup-by-supsystic') : (count($parts) > 1 ? sprintf(__('%1$s and %2$s', 'popup-by-supsystic'), implode(', ', array_slice($parts, 0, -1)), end($parts)) : $parts[0]),
      'item_locked' => false,
      'renew_url' => ppsgen_get_pro_renew_url(),
      'license_url' => admin_url('admin.php?page=ppsgen&tab=license_overview'),
    ];
  }

  public function dismissProLicenseExpiryNotice(string $milestone): bool
  {
    return update_option('ppsgen_license_expiry_notice_dismissed', sanitize_text_field($milestone), false);
  }

  public function getModulesInfo()
  {
    $modulesList = [
      'dashboard' => [
        'default' => true,
        'is_ready' => true,
        'title' => 'Dashboard',
        'short_description' => 'Control center for modules, mail configs, and global plugin settings',
        'description' => 'The Dashboard is the main control panel of Supsystic. Manage enabled modules, configure mail delivery, access global options, and keep your CRM and email workflows organized from one admin area.',
        'highlights' => [
          __('One place to manage modules, options, and mail configs.', 'popup-by-supsystic'),
          __('Quick access to Contacts, Forms, Popups, and Email Campaigns & Automations.', 'popup-by-supsystic'),
          __('Built to keep the modules connected instead of splitting setup across multiple plugins.', 'popup-by-supsystic'),
        ],
        'icon' => 'dashicons dashicons-admin-home',
        'order' => 1,
      ],
      'contact' => [
        'default' => true,
        'is_ready' => true,
        'title' => 'Contacts (CRM)',
        'short_description' => 'Build contact profiles, custom fields, tags, and segmentation inside WordPress',
        'description' => 'Store and manage contact records directly in WordPress. Create custom fields, organize tags, review contact activity, and use this data across Forms, Popups, and Email Campaigns & Automations.',
        'highlights' => [
          __('Create and manage contact profiles with custom fields and tags.', 'popup-by-supsystic'),
          __('Use contact data for segmentation, automation entry rules, and follow-up logic.', 'popup-by-supsystic'),
          __('Prepare your CRM for richer WordPress and WooCommerce-connected data structures as your setup grows.', 'popup-by-supsystic'),
          __('Import, export, and grow a WordPress-based CRM without relying on external SaaS storage.', 'popup-by-supsystic'),
        ],
        'icon' => 'dashicons dashicons-admin-users',
        'order' => 2,
      ],
      'form' => [
        'default' => true,
        'is_ready' => true,
        'title' => 'Form Builder',
        'short_description' => 'Create lead capture, registration, login, and contact forms with CRM mapping',
        'description' => 'Build simple or advanced forms with field controls, validation, email notifications, styling options, and direct mapping into contact profiles. Forms are designed to capture leads and feed the rest of the system.',
        'highlights' => [
          __('Create custom forms using contact fields and reusable field logic.', 'popup-by-supsystic'),
          __('Send admin/contact notifications and capture submits in a dedicated panel.', 'popup-by-supsystic'),
          __('Support WooCommerce-oriented lead capture scenarios when combined with advanced CRM field types in PRO.', 'popup-by-supsystic'),
          __('Use forms for lead capture, registration, login/logout flows, and contact verification workflows.', 'popup-by-supsystic'),
        ],
        'icon' => 'dashicons dashicons-format-aside',
        'order' => 3,
      ],
      'popup' => [
        'default' => true,
        'is_ready' => true,
        'title' => 'Popup Builder',
        'short_description' => 'Launch targeted popups with triggers, behavior rules, and embedded forms',
        'description' => 'Design popups for promotions, lead capture, announcements, and conversion flows. Control when they appear with timing, scroll, exit intent, and visitor behavior rules, and combine them with embedded forms.',
        'highlights' => [
          __('Show or hide popups using behavioral and display conditions.', 'popup-by-supsystic'),
          __('Embed CES forms directly inside popup flows for higher conversions.', 'popup-by-supsystic'),
          __('Track views, interactions, and popup submits from one system.', 'popup-by-supsystic'),
        ],
        'icon' => 'dashicons dashicons-testimonial',
        'order' => 4,
      ],
      'eca' => [
        'default' => false,
        'is_ready' => true,
        'title' => 'Email Campaigns & Automations',
        'short_description' => 'Send campaigns, run automations, and manage contact-driven email flows',
      'description' => 'Create one-time email campaigns, reusable templates, and automated campaigns powered by contact segmentation, tags, and field conditions. This module is fully integrated with the Contacts CRM and mail config system.',
        'highlights' => [
        __('Build email templates, campaigns, and flow-based follow-up logic.', 'popup-by-supsystic'),
          __('Trigger automation using contact tags, fields, and segmentation conditions.', 'popup-by-supsystic'),
          __('Process sending through queue-based workflows with event tracking and logs.', 'popup-by-supsystic'),
        ],
        'icon' => 'dashicons dashicons-email-alt',
        'order' => 5,
      ],
    ];
    $modulesList = $this->getFrame()->core('eventDispatcher')->applyFilters('dashboard.modules_list', $modulesList);
    return $modulesList;
  }

  public function getProModulesInfo(): array
  {
    return [
      'contactExt' => [
        'default' => false,
        'is_ready' => true,
        'is_pro_upsell' => true,
        'title' => 'Contacts (CRM)',
        'short_description' => 'Extend the CRM with advanced field types, richer profiles, and more structured contact data',
        'description' => 'Unlock advanced CRM field types and richer profile management for deeper segmentation and data collection. PRO expands the base Contacts module with additional field controls and more flexible data structures.',
        'highlights' => [
          __('Advanced contact field types such as files, time, color, address search and more (date, range and rating are free).', 'popup-by-supsystic'),
          __('WooCommerce-aware field types for products, product categories, product tags, and attributes.', 'popup-by-supsystic'),
          __('Richer customer profiles for segmentation, form mapping, and automation logic.', 'popup-by-supsystic'),
          __('Extended CRM flexibility for teams that need more than basic lead records.', 'popup-by-supsystic'),
        ],
        'icon' => 'dashicons dashicons-admin-users',
        'order' => 20,
      ],
      'formExt' => [
        'default' => false,
        'is_ready' => true,
        'is_pro_upsell' => true,
        'title' => 'Form Builder',
        'short_description' => 'Extend forms with richer field behavior and advanced workflows',
        'description' => 'PRO adds support for advanced CRM field types and custom code. Conditional logic is included in the free version.',
        'highlights' => [
          __('Use WooCommerce-connected CRM field types inside forms for product-interest and catalog-driven lead capture.', 'popup-by-supsystic'),
          __('Use advanced CRM field types directly inside form workflows.', 'popup-by-supsystic'),
          __('Create more dynamic lead capture, qualification, and submit flows.', 'popup-by-supsystic'),
        ],
        'icon' => 'dashicons dashicons-format-aside',
        'order' => 30,
      ],
      'popupExt' => [
        'default' => false,
        'is_ready' => true,
        'is_pro_upsell' => true,
        'title' => 'Popup Builder',
        'short_description' => 'Extend popups with advanced display logic, action rules, and conversion-focused behavior',
        'description' => 'PRO expands popup targeting and action control, giving you more precise visibility rules, conversion scenarios, and integrated tracking behavior for lead capture campaigns.',
        'highlights' => [
          __('Advanced conditions for showing or hiding popups.', 'popup-by-supsystic'),
          __('More precise trigger logic for targeted conversion campaigns.', 'popup-by-supsystic'),
          __('Custom form actions and richer integration/tracking scenarios.', 'popup-by-supsystic'),
        ],
        'icon' => 'dashicons dashicons-testimonial',
        'order' => 40,
      ],
      'files_list' => [
        'default' => false,
        'is_ready' => true,
        'is_pro_upsell' => true,
        'title' => 'Files',
        'short_description' => 'Manage uploaded files linked to contacts, forms, users, and submits',
        'description' => 'The Files module gives you a dedicated place to review, organize, and manage uploaded assets connected to CRM records and form activity. It is especially useful for upload-based workflows and support teams.',
        'highlights' => [
          __('Browse files attached to contacts, forms, users, and submits.', 'popup-by-supsystic'),
          __('Filter, inspect, download, and clean up uploaded files from one panel.', 'popup-by-supsystic'),
          __('Helpful for richer WooCommerce-related forms and product inquiry workflows that collect supporting documents.', 'popup-by-supsystic'),
          __('Useful for file upload fields, application flows, and support handoff scenarios.', 'popup-by-supsystic'),
        ],
        'icon' => 'dashicons dashicons-media-archive',
        'order' => 45,
      ],
      'ecaExt' => [
        'default' => false,
        'is_ready' => true,
        'is_pro_upsell' => true,
        'title' => 'Email Campaigns & Automations',
        'short_description' => 'Extend email campaigns with deeper logic, more flexibility, and unlimited automation scale',
      'description' => 'PRO removes important automation limits and adds more advanced entry and exit logic for campaigns and steps. This is built for teams that need deeper lifecycle flows and larger campaign structures.',
        'highlights' => [
        __('Additional entry and exit logic for campaigns and steps.', 'popup-by-supsystic'),
          __('Dynamic WooCommerce content blocks for email templates and step templates, including Woo Categories and Woo Products.', 'popup-by-supsystic'),
          __('Build product and category sections inside emails with images, titles, prices, descriptions, and call-to-action buttons.', 'popup-by-supsystic'),
        __('Unlimited numbers of campaigns and steps for larger lifecycle automation.', 'popup-by-supsystic'),
          __('More advanced contact journey control across campaigns and automations.', 'popup-by-supsystic'),
        ],
        'icon' => 'dashicons dashicons-email-alt',
        'order' => 50,
      ],
      'providers' => [
        'default' => false,
        'is_ready' => true,
        'is_pro_upsell' => true,
        'title' => 'Email Providers',
        'short_description' => 'Connect mailbox-style and API-based providers for delivery, inbox reading, and Email Chat workflows',
        'description' => 'PRO adds modern provider integrations for both send-only delivery and full mailbox-style communication. Use built-in SMTP / IMAP, connect full send-and-read mailbox providers, or combine a delivery provider with a separate mailbox config for reply reading in Email Chat.',
        'highlights' => [
          __('Built-in support for classic custom SMTP / IMAP mailbox workflows.', 'popup-by-supsystic'),
          __('Mailbox-style providers: Google Workspace, Zoho Mail, Fastmail, and Microsoft 365.', 'popup-by-supsystic'),
          __('Send-only API providers: SendGrid, Mailgun, Brevo, Postmark, SMTP2GO, Resend, and Amazon SES.', 'popup-by-supsystic'),
          __('Split delivery and reply-reading into separate configs when needed.', 'popup-by-supsystic'),
          __('Support real contact conversations, sent-message sync, reply flows, and provider-specific connection strategies.', 'popup-by-supsystic'),
        ],
        'icon' => 'dashicons dashicons-email-alt2',
        'order' => 55,
      ],
      'geolite' => [
        'default' => false,
        'is_ready' => true,
        'is_pro_upsell' => true,
        'title' => 'GeoLite country database',
        'short_description' => 'More precise country-by-IP detection, included in CES PRO',
        'description' => 'Countries work in Free with the database built into CES. CES PRO adds the MaxMind GeoLite2 Country database for more precise IP-to-country detection, on your own server with no external API calls.',
        'highlights' => [
          __('Run IP-to-country detection locally without external API dependencies.', 'popup-by-supsystic'),
          __('Useful for popup targeting, localization logic, and geo-aware workflows.', 'popup-by-supsystic'),
          __('Designed for speed, privacy, and predictable availability.', 'popup-by-supsystic'),
        ],
        'icon' => 'dashicons dashicons-location-alt',
        'order' => 60,
      ],
    ];
  }

  // CES 2.3.0: the one PRO card (CesProOfferPpsgen::cardHtml)
  public function getProModulesOfferHtml(): string
  {
    require_once __DIR__ . '/pro_offer.php';
    return CesProOfferPpsgen::cardHtml('general', 'features', __('Every PRO module in one licence', 'popup-by-supsystic'), __('Advanced CRM fields, WooCommerce fields, files manager, email services and every automation at once.', 'popup-by-supsystic'), [
      __('Contacts (CRM): advanced field types and no 500-contact limit', 'popup-by-supsystic'),
      __('Popups and forms: countdowns, multi-step popups, popup chains, A/B tests, custom JS', 'popup-by-supsystic'),
      __('Emails: every automation at once, the winning subject, premium email services', 'popup-by-supsystic'),
    ]);
  }

  // Top bar health pill: how CES sends email right now
  public function getEmailSendingStatus(): array
  {
    $url = admin_url('admin.php?page=ppsgen&tab=dashboard_mail_configs');
    $config = $this->getMailConfigById($this->getDefaultMailConfigId());
    $settings = !empty($config['settings']) && is_array($config['settings']) ? $config['settings'] : $this->getLegacyMailConfigSettings();
    $providerType = (string) ($settings['provider_type'] ?? '');
    if ($providerType !== '' && $this->isProMailConfigProvider($providerType)) {
      return [
        'state' => 'ok',
        'label' => sprintf(__('Email sending: %s', 'popup-by-supsystic'), $this->getMailConfigProviderLabel($providerType)),
        'hint' => __('Emails are sent through your email delivery service.', 'popup-by-supsystic'),
        'url' => $url,
      ];
    }
    if (($settings['mail_method'] ?? 'mail') === 'smtp') {
      return [
        'state' => 'ok',
        'label' => __('Email sending: SMTP', 'popup-by-supsystic'),
        'hint' => __('Emails are sent through your own email account.', 'popup-by-supsystic'),
        'url' => $url,
      ];
    }
    return [
      'state' => 'warn',
      'label' => __('Email sending: website mail', 'popup-by-supsystic'),
      'hint' => __('Your website\'s own mail often lands in spam. Set up SMTP so enquiry alerts and follow-ups arrive.', 'popup-by-supsystic'),
      'url' => $url,
    ];
  }

  // Sending domain check (PDF: email deliverability is the major Happy Path risk): SPF and DMARC records of the
  // From domain, and a free mailbox (gmail.com…) sent through the website's own mail. Cached for 12 hours.
  public function getEmailDomainCheck(bool $refresh = false): array
  {
    $config = $this->getMailConfigById($this->getDefaultMailConfigId());
    $settings = !empty($config['settings']) && is_array($config['settings']) ? $config['settings'] : $this->getLegacyMailConfigSettings();
    $providerType = (string) ($settings['provider_type'] ?? '');
    $method = $providerType !== '' && $this->isProMailConfigProvider($providerType) ? 'provider' : ((($settings['mail_method'] ?? 'mail') === 'smtp') ? 'smtp' : 'mail');
    $from = sanitize_email((string) ($settings['mail_from_email'] ?? '')) ?: sanitize_email((string) get_bloginfo('admin_email'));
    $domain = strtolower((string) substr(strrchr($from, '@') ?: '', 1));
    $cached = get_transient('ppsgen_email_domain_check');
    if (!$refresh && is_array($cached) && ($cached['domain'] ?? '') === $domain && ($cached['method'] ?? '') === $method) {
      return $cached;
    }
    $items = [];
    $freeMailboxes = ['gmail.com', 'googlemail.com', 'yahoo.com', 'ymail.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com', 'icloud.com', 'me.com', 'aol.com', 'gmx.com', 'gmx.de', 'proton.me', 'protonmail.com', 'zoho.com', 'yandex.ru', 'yandex.com', 'mail.ru', 'ukr.net'];
    if ($domain === '') {
      $items[] = ['ok' => false, 'title' => __('No sender address', 'popup-by-supsystic'), 'text' => __('Set a "From" email address in your email settings.', 'popup-by-supsystic')];
    } elseif (in_array($domain, $freeMailboxes, true)) {
      $items[] = $method === 'mail'
        ? ['ok' => false, 'title' => sprintf(__('Sending as @%s from your website', 'popup-by-supsystic'), $domain), 'text' => sprintf(__('%s rejects or spams mail that claims to be from its addresses but comes from your website. Set up SMTP with that mailbox, or send from an address on your own domain.', 'popup-by-supsystic'), $domain)]
        : ['ok' => true, 'title' => sprintf(__('Sending through your @%s mailbox', 'popup-by-supsystic'), $domain), 'text' => __('The mailbox provider signs your emails, so no domain records are needed.', 'popup-by-supsystic')];
    } elseif (!function_exists('dns_get_record')) {
      $items[] = ['ok' => null, 'title' => __('Domain records could not be checked', 'popup-by-supsystic'), 'text' => __('This server cannot look up DNS records.', 'popup-by-supsystic')];
    } else {
      $txt = static function (string $host): ?array {
        $records = @dns_get_record($host, DNS_TXT);
        if ($records === false) {
          return null;
        }
        return array_map(static function ($r) {
          return (string) ($r['txt'] ?? implode('', (array) ($r['entries'] ?? [])));
        }, (array) $records);
      };
      $root = $txt($domain);
      $spf = $root === null ? null : array_values(array_filter($root, static function ($t) {
        return stripos(trim($t), 'v=spf1') === 0;
      }));
      if ($spf === null) {
        $items[] = ['ok' => null, 'key' => 'spf', 'title' => __('SPF record could not be checked', 'popup-by-supsystic'), 'text' => __('The DNS lookup failed. Try again later.', 'popup-by-supsystic')];
      } elseif (count($spf) === 0) {
        $items[] = ['ok' => false, 'key' => 'spf', 'title' => sprintf(__('No SPF record for %s', 'popup-by-supsystic'), $domain), 'text' => __('Without SPF, inboxes cannot tell your emails from fakes and often send them to spam. Ask your host or email provider for the SPF record to add to your domain\'s DNS.', 'popup-by-supsystic')];
      } elseif (count($spf) > 1) {
        $items[] = ['ok' => false, 'key' => 'spf', 'title' => sprintf(__('%s has more than one SPF record', 'popup-by-supsystic'), $domain), 'text' => __('Only one SPF record is allowed, so all of them are ignored. Merge them into one.', 'popup-by-supsystic')];
      } else {
        $items[] = ['ok' => true, 'key' => 'spf', 'title' => __('SPF record found', 'popup-by-supsystic'), 'text' => $spf[0]];
      }
      $dmarcTxt = $txt('_dmarc.' . $domain);
      $dmarc = $dmarcTxt === null ? [] : array_values(array_filter($dmarcTxt, static function ($t) {
        return stripos(trim($t), 'v=DMARC1') === 0;
      }));
      $items[] = !empty($dmarc)
        ? ['ok' => true, 'key' => 'dmarc', 'title' => __('DMARC record found', 'popup-by-supsystic'), 'text' => $dmarc[0]]
        : ['ok' => false, 'key' => 'dmarc', 'title' => sprintf(__('No DMARC record for %s', 'popup-by-supsystic'), $domain), 'text' => __('Gmail and Yahoo expect a DMARC record from senders. A basic one is enough: a TXT record named _dmarc with the value v=DMARC1; p=none;', 'popup-by-supsystic')];
      if ($method === 'mail') {
        $items[] = ['ok' => null, 'key' => 'method', 'title' => __('Sent by your website\'s own mail', 'popup-by-supsystic'), 'text' => __('Even with SPF and DMARC, mail from a shared web server often lands in spam. SMTP through your email account is more reliable.', 'popup-by-supsystic')];
      }
    }
    $result = [
      'domain' => $domain,
      'method' => $method,
      'items' => $items,
      'problems' => count(array_filter($items, static function ($i) {
        return $i['ok'] === false;
      })),
      'checked_at' => current_time('timestamp'),
    ];
    set_transient('ppsgen_email_domain_check', $result, 12 * HOUR_IN_SECONDS);
    return $result;
  }

  protected function ppsgenTableExists(string $table): bool
  {
    global $wpdb;
    $name = $wpdb->prefix . 'ppsgen_' . $table;
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $name)) === $name;
  }

  // Numbers and lists for the Home screen. Only reads data CES already stores.
  public function getHomeData(): array
  {
    global $wpdb;
    $prefix = $wpdb->prefix . 'ppsgen_';
    $frame = $this->getFrame();
    $now = current_time('timestamp');
    $weekAgo = date('Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS);
    $twoWeeksAgo = date('Y-m-d H:i:s', $now - 14 * DAY_IN_SECONDS);
    $isPro = $this->isProAddonActive();
    $data = [
      'is_pro' => $isPro,
      'modules' => [
        'popup' => (bool) $frame->getModule('popup'),
        'form' => (bool) $frame->getModule('form'),
        'contact' => (bool) $frame->getModule('contact'),
        'eca' => (bool) $frame->getModule('eca'),
      ],
      'cards' => [],
      'recent' => [],
      'attention' => [],
      'automations' => ['total' => 0, 'running' => 0],
    ];

    if ($data['modules']['form'] && $this->ppsgenTableExists('form_submits')) {
      $week = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$prefix}form_submits WHERE created_date >= %s", $weekAgo));
      $prev = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$prefix}form_submits WHERE created_date >= %s AND created_date < %s", $twoWeeksAgo, $weekAgo));
      $diff = $week - $prev;
      $data['cards'][] = [
        'label' => __('New enquiries', 'popup-by-supsystic'),
        'value' => number_format_i18n($week),
        'sub' => sprintf(__('%s vs previous 7 days', 'popup-by-supsystic'), ($diff >= 0 ? '+' : '') . number_format_i18n($diff)),
        'url' => admin_url('admin.php?page=ppsgen&tab=report_forms'),
      ];
      $rows = $wpdb->get_results(
        "SELECT s.id, s.form_id, s.contact_id, s.created_date, f.name AS form_name
        FROM {$prefix}form_submits AS s
        LEFT JOIN {$prefix}forms AS f ON f.id = s.form_id
        ORDER BY s.id DESC LIMIT 5",
        ARRAY_A
      );
      $contactModel = $data['modules']['contact'] ? $frame->getModule('contact')->getModel() : null;
      foreach ($rows ?: [] as $row) {
        $contactId = (int) $row['contact_id'];
        $email = '';
        $name = '';
        if ($contactModel && $contactId > 0) {
          $email = $contactModel->getContactFieldValueBySlug($contactId, 'email');
          $name = trim($contactModel->getContactFieldValueBySlug($contactId, 'first_name') . ' ' . $contactModel->getContactFieldValueBySlug($contactId, 'last_name'));
        }
        $data['recent'][] = [
          'name' => $name,
          'email' => $email,
          'source' => (string) ($row['form_name'] ?? ''),
          'when' => sprintf(__('%s ago', 'popup-by-supsystic'), human_time_diff(strtotime($row['created_date']), $now)),
          'url' => $contactId > 0 ? admin_url('admin.php?page=ppsgen&tab=contact_edit&id=' . $contactId) : admin_url('admin.php?page=ppsgen&tab=form_edit&id=' . (int) $row['form_id']),
        ];
      }
    }

    if ($data['modules']['contact'] && $this->ppsgenTableExists('contacts')) {
      $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}contacts WHERE deleted_at IS NULL");
      $week = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$prefix}contacts WHERE deleted_at IS NULL AND created_at >= %s", $weekAgo));
      $limitStatus = function_exists('ppsgen_get_contact_limit_status') ? ppsgen_get_contact_limit_status() : [];
      $data['cards'][] = [
        'label' => __('New contacts', 'popup-by-supsystic'),
        'value' => number_format_i18n($week),
        'sub' => !empty($limitStatus['applies'])
          ? sprintf(__('%1$s / %2$s on Free', 'popup-by-supsystic'), number_format_i18n($total), number_format_i18n($limitStatus['limit']))
          : sprintf(__('%s contacts in total', 'popup-by-supsystic'), number_format_i18n($total)),
        'url' => admin_url('admin.php?page=ppsgen&tab=contact_list'),
      ];
    }

    if ($data['modules']['eca'] && $this->ppsgenTableExists('eca_step_events')) {
      ['opened' => $opens, 'clicked' => $clicks] = CesEmailStatsPpsgen::activity($weekAgo);
      $data['cards'][] = [
        'label' => __('Emails opened', 'popup-by-supsystic'),
        'value' => number_format_i18n($opens),
        'sub' => sprintf(__('%s clicked', 'popup-by-supsystic'), number_format_i18n($clicks)),
        'url' => admin_url('admin.php?page=ppsgen&tab=eca_step_events'),
      ];
    }

    if ($data['modules']['eca'] && $this->ppsgenTableExists('eca_chains')) {
      // Newsletters are one-off sends, not automations
      $limitSummary = $frame->getModule('eca')->getModel()->getAutomationLimitSummary();
      $data['automations'] = array_merge($data['automations'], $limitSummary);
    }

    $livePopups = 0;
    if ($data['modules']['popup'] && $this->ppsgenTableExists('popups')) {
      $popupIds = array_map('intval', (array) $wpdb->get_col("SELECT id FROM {$prefix}popups"));
      $livePopups = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}popups WHERE active = 1");
      $views = 0;
      $uniqueViews = 0;
      $conversions = 0;
      if (!empty($popupIds)) {
        $summaries = $frame->getModule('popup')->getModel()->getPopupStatsSummaryByIds($popupIds);
        foreach ($summaries as $summary) {
          $views += (int) ($summary['total_views'] ?? 0);
          $uniqueViews += (int) ($summary['unique_views'] ?? 0);
          $conversions += (int) ($summary['conversions'] ?? 0);
        }
      }
      // Same formula as the popup Stats tab: people who acted per person who saw it
      $data['cards'][] = [
        'label' => __('Popup conversion', 'popup-by-supsystic'),
        'value' => $uniqueViews > 0 ? number_format_i18n(min(100, $conversions / $uniqueViews * 100), 1) . '%' : '—',
        'sub' => sprintf(__('Seen %s times · all time', 'popup-by-supsystic'), number_format_i18n($views)),
        'url' => admin_url('admin.php?page=ppsgen&tab=report_popups'),
      ];
    }

    $limitStatus = function_exists('ppsgen_get_contact_limit_status') ? ppsgen_get_contact_limit_status() : [];
    if (!empty($limitStatus['warn'])) {
      if (function_exists('ppsgen_track_gateway')) {
        ppsgen_track_gateway('contact_limit');
      }
      $data['attention'][] = [
        'title' => sprintf(__('You’re at %1$s of %2$s contacts', 'popup-by-supsystic'), number_format_i18n($limitStatus['total']), number_format_i18n($limitStatus['limit'])),
        'text' => !empty($limitStatus['over'])
          ? sprintf(__('%s contacts are saved but can’t be emailed on Free. Automations and newsletters reach the first 500.', 'popup-by-supsystic'), number_format_i18n($limitStatus['over']))
          : __('New contacts are always saved. Free can email up to 500.', 'popup-by-supsystic'),
        'link' => ppsgen_pro_cta_text(),
        'url' => admin_url('admin.php?page=ppsgen&tab=settings_pro'),
        'pro' => 'contacts_limit',
      ];
    }
    $emailStatus = $this->getEmailSendingStatus();
    if ($emailStatus['state'] !== 'ok' && ($data['modules']['form'] || $data['modules']['eca'])) {
      $data['attention'][] = [
        'title' => __('Emails are sent with your website\'s own mail', 'popup-by-supsystic'),
        'text' => __('This often lands in spam. Every enquiry is still saved in CES, but alerts and follow-ups may not arrive.', 'popup-by-supsystic'),
        'link' => __('Set up email sending →', 'popup-by-supsystic'),
        'url' => $emailStatus['url'],
      ];
    }
    if ($data['modules']['form'] || $data['modules']['eca']) {
      $domainCheck = $this->getEmailDomainCheck();
      $firstProblem = current(array_filter($domainCheck['items'], static function ($i) {
        return $i['ok'] === false;
      }));
      if ($firstProblem) {
        $data['attention'][] = [
          'title' => $firstProblem['title'],
          'text' => $firstProblem['text'],
          'link' => __('Check your email domain →', 'popup-by-supsystic'),
          'url' => admin_url('admin.php?page=ppsgen&tab=dashboard_mail_configs'),
        ];
      }
    }
    if ($data['modules']['popup'] && $livePopups === 0) {
      $data['attention'][] = [
        'title' => __('No popup is live', 'popup-by-supsystic'),
        'text' => __('Visitors only see the forms you placed on pages yourself.', 'popup-by-supsystic'),
        'link' => __('Create a popup →', 'popup-by-supsystic'),
        'url' => admin_url('admin.php?page=ppsgen&tab=template_add&template_type=popup'),
      ];
    }
    if (!empty($data['automations']['held_ids'])) {
      $data['attention'][] = [
        'title' => sprintf(_n('%d automation is switched on but waiting', '%d automations are switched on but waiting', count($data['automations']['held_ids']), 'popup-by-supsystic'), count($data['automations']['held_ids'])),
        'text' => sprintf(ppsgen_automation_limit_text('home_held'), $data['automations']['running_name']),
        'link' => ppsgen_automation_limit_text('home_link'),
        'url' => ppsgen_automation_limit_url(),
        'pro' => ppsgen_automation_limit_pro(),
      ];
    }
    if ($data['modules']['eca'] && $data['automations']['total'] > 0 && $data['automations']['running'] === 0) {
      $data['attention'][] = [
        'title' => __('No automation is running', 'popup-by-supsystic'),
        'text' => __('New contacts are saved, but nobody gets a follow-up email.', 'popup-by-supsystic'),
        'link' => __('Open automations →', 'popup-by-supsystic'),
        'url' => admin_url('admin.php?page=ppsgen&tab=eca_chains'),
      ];
    }
    return $data;
  }

  // Home "This month": the site's own numbers so far this month vs the same days of last month
  public function getMonthlySummary(): array
  {
    $now = current_time('timestamp');
    $thisStart = gmdate('Y-m-01 00:00:00', $now);
    $lastStart = gmdate('Y-m-01 00:00:00', strtotime('first day of last month', $now));
    // Same number of days, so the 3rd of the month is not compared with a whole month
    $lastEnd = min(strtotime($thisStart), strtotime($lastStart) + ($now + 1 - strtotime($thisStart)));
    return [
      'this_label' => date_i18n('F', $now),
      'last_label' => sprintf(__('%1$s 1–%2$s', 'popup-by-supsystic'), date_i18n('M', strtotime('first day of last month', $now)), min((int) gmdate('j', $now), (int) gmdate('t', strtotime('first day of last month', $now)))),
      'rows' => $this->countPeriodMetrics($thisStart, gmdate('Y-m-d H:i:s', $now + 1), $lastStart, gmdate('Y-m-d H:i:s', $lastEnd)),
    ];
  }

  // The same five numbers for two periods ([from, to) in site time)
  protected function countPeriodMetrics(string $thisFrom, string $thisTo, string $lastFrom, string $lastTo): array
  {
    global $wpdb;
    $p = $wpdb->prefix . 'ppsgen_';
    $metrics = [
      ['contacts', __('New contacts', 'popup-by-supsystic'), 'contacts', 'created_at', 'deleted_at IS NULL'],
      ['form', __('Form submissions', 'popup-by-supsystic'), 'form_submits', 'created_date', '1 = 1'],
      ['popup', __('Popup sign-ups and clicks', 'popup-by-supsystic'), 'popup_submits', 'created_at', '1 = 1'],
      ['eca', __('Emails sent by campaigns', 'popup-by-supsystic'), 'eca_flow_logs', 'run_at', ''],
      ['eca', __('Emails opened', 'popup-by-supsystic'), 'eca_step_events', 'created_at', ''],
    ];
    $rows = [];
    foreach ($metrics as [$module, $label, $table, $dateColumn, $where]) {
      if (($module !== 'contacts' && !$this->getFrame()->getModule($module)) || !$this->ppsgenTableExists($table)) {
        continue;
      }
      $count = function (string $from, string $to) use ($wpdb, $p, $table, $dateColumn, $where): int {
        // emails: people per email, as in their Stats
        if ($table === 'eca_flow_logs') {
          return CesEmailStatsPpsgen::total($from, gmdate('Y-m-d H:i:s', strtotime($to) - 1))['sent'];
        }
        if ($table === 'eca_step_events') {
          return CesEmailStatsPpsgen::activity($from, $to)['opened'];
        }
        $old = $table === 'popup_submits' ? CesStatsPpsgen::oldLogSql() : '';
        $n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}{$table} WHERE {$where} AND {$dateColumn} >= %s AND {$dateColumn} < %s", $from, $to) . $old);
        // popup actions since CES 2.3.2 are counted by day
        return $table === 'popup_submits' ? $n + CesStatsPpsgen::actionsBetween(substr($from, 0, 10), gmdate('Y-m-d', strtotime($to) - 1)) : $n;
      };
      $this_month = $count($thisFrom, $thisTo);
      $last_month = $count($lastFrom, $lastTo);
      $rows[] = [
        'label' => $label,
        'this' => $this_month,
        'last' => $last_month,
        'change' => $last_month > 0 ? (int) round(($this_month - $last_month) / $last_month * 100) : null,
      ];
    }
    return $rows;
  }

  //=====================================
  //  MONTHLY REPORT EMAIL (PDF "Route 1": sent from the site itself, nothing leaves it)
  //=====================================

  public function getMonthlyReportSettings(): array
  {
    $settings = get_option('ppsgen_monthly_report', []);
    $settings = is_array($settings) ? $settings : [];
    return [
      'enabled' => !empty($settings['enabled']),
      'to' => is_email($settings['to'] ?? '') ? (string) $settings['to'] : $this->monthlyReportFallbackRecipient(),
      'last_sent' => (string) ($settings['last_sent'] ?? ''),
    ];
  }

  /**
   * B238: who gets the summary when no address was saved: the site's admin email, else the admin who is looking, else
   * the first administrator (a site whose admin email is empty showed "(to )" and could not send)
   */
  protected function monthlyReportFallbackRecipient(): string
  {
    $admin = (string) get_bloginfo('admin_email');
    if (is_email($admin)) {
      return $admin;
    }
    $user = wp_get_current_user();
    if ($user && $user->exists() && user_can($user, 'manage_options') && is_email($user->user_email)) {
      return (string) $user->user_email;
    }
    $admins = get_users(['role' => 'administrator', 'orderby' => 'ID', 'order' => 'ASC', 'number' => 5, 'fields' => ['user_email']]);
    foreach ((array) $admins as $a) {
      if (is_email($a->user_email ?? '')) {
        return (string) $a->user_email;
      }
    }
    return '';
  }

  public function setMonthlyReportEnabled(bool $enabled): void
  {
    $settings = get_option('ppsgen_monthly_report', []);
    $settings = is_array($settings) ? $settings : [];
    $settings['enabled'] = $enabled;
    // B238: the address it goes to is kept from the moment it is switched on (WP-Cron has no current user)
    if ($enabled && !is_email($settings['to'] ?? '')) {
      $to = $this->monthlyReportFallbackRecipient();
      if ($to !== '') {
        $settings['to'] = $to;
      }
    }
    // Switching it on mid-month does not send last month's report straight away
    if ($enabled && empty($settings['last_sent'])) {
      $settings['last_sent'] = gmdate('Y-m', strtotime('first day of last month', current_time('timestamp')));
    }
    update_option('ppsgen_monthly_report', $settings, false);
  }

  // Last full month vs the month before, plus up to two tips from what the site is (not) using
  public function buildMonthlyReport(?int $now = null): array
  {
    $now = $now ?? current_time('timestamp');
    $monthStart = strtotime('first day of last month', strtotime(gmdate('Y-m-01', $now)));
    $monthEnd = strtotime(gmdate('Y-m-01', $now));
    $prevStart = strtotime('first day of last month', $monthStart);
    $rows = $this->countPeriodMetrics(gmdate('Y-m-d 00:00:00', $monthStart), gmdate('Y-m-d 00:00:00', $monthEnd), gmdate('Y-m-d 00:00:00', $prevStart), gmdate('Y-m-d 00:00:00', $monthStart));
    $eca = $this->getFrame()->getModule('eca');
    $runningAutomations = $eca ? (int) $eca->getModel()->getAutomationLimitSummary()['running'] : 0;
    $tips = [];
    $base = admin_url('admin.php?page=ppsgen');
    if ($this->getEmailSendingStatus()['state'] !== 'ok') {
      $tips[] = ['text' => __('Your emails go out through your website\'s own mail and may land in spam. Setting up SMTP takes about five minutes.', 'popup-by-supsystic'), 'url' => $base . '&tab=dashboard_mail_configs', 'link' => __('Set up email sending', 'popup-by-supsystic')];
    }
    $livePopups = 0;
    global $wpdb;
    if ($this->ppsgenTableExists('popups')) {
      $livePopups = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_popups WHERE active = 1");
    }
    if ($livePopups === 0) {
      $tips[] = ['text' => __('No popup is live, so visitors only see the forms you placed yourself. The "Get more enquiries" play sets one up in about three minutes.', 'popup-by-supsystic'), 'url' => $base . '&tab=plays', 'link' => __('Start a play', 'popup-by-supsystic')];
    }
    if ($eca && $runningAutomations === 0) {
      $tips[] = ['text' => __('No automation is running, so new contacts get no follow-up. A short welcome series keeps them warm.', 'popup-by-supsystic'), 'url' => $base . '&tab=plays', 'link' => __('Welcome new leads', 'popup-by-supsystic')];
    }
    return [
      'month' => date_i18n('F Y', $monthStart),
      'month_short' => date_i18n('F', $monthStart),
      'prev' => date_i18n('F', $prevStart),
      'month_key' => gmdate('Y-m', $monthStart),
      'rows' => $rows,
      'tips' => array_slice($tips, 0, 2),
      'url' => $base . '&tab=dashboard',
    ];
  }

  public function sendMonthlyReport(?string $to = null, ?int $now = null): bool
  {
    $report = $this->buildMonthlyReport($now);
    $to = $to ?: $this->getMonthlyReportSettings()['to'];
    $byKey = array_column($report['rows'], 'this', 'label');
    $contacts = (int) ($byKey[__('New contacts', 'popup-by-supsystic')] ?? 0);
    $submissions = (int) ($byKey[__('Form submissions', 'popup-by-supsystic')] ?? 0);
    $subject = sprintf(__('Your %1$s results: %2$s new contacts, %3$s form submissions', 'popup-by-supsystic'), $report['month_short'], number_format_i18n($contacts), number_format_i18n($submissions));
    $rowsHtml = '';
    foreach ($report['rows'] as $row) {
      $change = $row['change'] === null ? '—' : (($row['change'] > 0 ? '+' : '') . $row['change'] . '%');
      $color = $row['change'] === null ? '#888888' : ($row['change'] >= 0 ? '#1f8a4c' : '#b26a00');
      $rowsHtml .= '<tr><td style="padding:8px 12px;border-bottom:1px solid #eeeeee;">' . esc_html($row['label']) . '</td>'
        . '<td style="padding:8px 12px;border-bottom:1px solid #eeeeee;text-align:right;font-weight:bold;">' . esc_html(number_format_i18n($row['this'])) . '</td>'
        . '<td style="padding:8px 12px;border-bottom:1px solid #eeeeee;text-align:right;color:#888888;">' . esc_html(number_format_i18n($row['last'])) . '</td>'
        . '<td style="padding:8px 12px;border-bottom:1px solid #eeeeee;text-align:right;color:' . $color . ';">' . esc_html($change) . '</td></tr>';
    }
    $tipsHtml = '';
    foreach ($report['tips'] as $tip) {
      $tipsHtml .= '<p style="margin:0 0 10px;">' . esc_html($tip['text']) . ' <a href="' . esc_url($tip['url']) . '">' . esc_html($tip['link']) . ' &rarr;</a></p>';
    }
    $html = '<div style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Arial,sans-serif;font-size:15px;line-height:1.5;color:#1c1f2e;max-width:560px;">'
      . '<h2 style="font-size:20px;margin:0 0 4px;">' . esc_html(sprintf(__('%s at a glance', 'popup-by-supsystic'), $report['month'])) . '</h2>'
      . '<p style="margin:0 0 16px;color:#5e6378;">' . esc_html(sprintf(__('%1$s, from Customer Engagement on %2$s.', 'popup-by-supsystic'), wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), wp_parse_url(home_url(), PHP_URL_HOST))) . '</p>'
      . '<table style="border-collapse:collapse;width:100%;margin:0 0 20px;"><tr><th></th>'
      . '<th style="padding:8px 12px;text-align:right;color:#5e6378;font-weight:normal;">' . esc_html($report['month_short']) . '</th>'
      . '<th style="padding:8px 12px;text-align:right;color:#5e6378;font-weight:normal;">' . esc_html($report['prev']) . '</th><th></th></tr>' . $rowsHtml . '</table>'
      . ($tipsHtml !== '' ? '<h3 style="font-size:16px;margin:0 0 8px;">' . esc_html__('Ideas for this month', 'popup-by-supsystic') . '</h3>' . $tipsHtml : '')
      . '<p style="margin:20px 0;"><a href="' . esc_url($report['url']) . '" style="display:inline-block;padding:10px 18px;background:#3f51b5;color:#ffffff;text-decoration:none;border-radius:6px;">' . esc_html__('Open your dashboard', 'popup-by-supsystic') . '</a></p>'
      . '<p style="margin:0;color:#888888;font-size:12px;">' . esc_html__('You get this because the monthly summary is switched on in Customer Engagement (Home › This month). Untick it there to stop.', 'popup-by-supsystic') . '</p>'
      . '</div>';
    $helper = $this->getFrame()->core('helper');
    if (!is_email((string) $to)) {
      return false;
    }
    // B238: sent the way automations and newsletters send (mail config 0 = the default one in Settings › Email sending,
    // checked to exist; its own sender)
    $sent = (bool) $helper->sendEmail($to, '', '', $subject, $html, ['Content-Type: text/html; charset=UTF-8'], [], 0);
    return $sent;
  }

  // Daily cron: on or after the 1st, send last month's report once
  public function maybeSendMonthlyReport(): bool
  {
    $settings = $this->getMonthlyReportSettings();
    $due = gmdate('Y-m', strtotime('first day of last month', current_time('timestamp')));
    if (!$settings['enabled'] || $settings['last_sent'] === $due) {
      return false;
    }
    if (!$this->sendMonthlyReport()) {
      return false;
    }
    $stored = get_option('ppsgen_monthly_report', []);
    $stored = is_array($stored) ? $stored : [];
    $stored['last_sent'] = $due;
    update_option('ppsgen_monthly_report', $stored, false);
    return true;
  }

  // Reports › Popups / Forms: one row per item with the numbers from its Stats tab
  /**
   * CES 2.3.0 Reports: the same numbers for the last 7 / 30 / 90 days, from what is already stored by date.
   * Popups: views (and unique views) from the day table, clicks and submissions from the submits table (the same
   * split as the all-time columns). Forms: successful submissions only (views and errors are all-time counters).
   * A value that is not kept by date is null.
   */
  public function getReportPeriods(string $type, array $ids, array $only = [7, 30, 90]): array
  {
    global $wpdb;
    $ids = array_values(array_filter(array_map('intval', $ids)));
    $out = [];
    if (!$ids || !in_array($type, ['popup', 'form'], true)) {
      return $out;
    }
    $in = implode(',', $ids);
    $today = current_datetime();
    foreach ($only as $days) {
      $since = $today->modify('-' . ($days - 1) . ' day')->format('Y-m-d');
      $period = [];
      foreach ($ids as $id) {
        $period[$id] = $type === 'popup'
          ? ['seen' => 0, 'uniq' => 0, 'clicks' => 0, 'subs' => 0, 'done' => 0, 'bounce' => null]
          : ['views' => null, 'sent' => null, 'success' => 0, 'errors' => null];
      }
      if ($type === 'popup') {
        $daily = $wpdb->prefix . 'ppsgen_popup_daily';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $daily)) === $daily) {
          // the history of a popup whose statistics were reset is not counted (as on its Stats tab)
          $live = class_exists('ClassicLayoutStatsPpsgen') ? ClassicLayoutStatsPpsgen::withoutResetSql($ids) : '';
          $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT popup_id, SUM(total) AS seen, SUM(uniq) AS uniq FROM {$daily} WHERE event_code IN ('show', 'ces_show') AND stat_date >= %s AND popup_id IN ({$in}) {$live} GROUP BY popup_id", $since), ARRAY_A);
          foreach ($rows as $r) {
            if (isset($period[(int) $r['popup_id']])) {
              $period[(int) $r['popup_id']]['seen'] = (int) $r['seen'];
              $period[(int) $r['popup_id']]['uniq'] = (int) $r['uniq'];
            }
          }
        }
        if ($this->ppsgenTableExists('popup_submits')) {
          $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT popup_id, SUM(CASE WHEN action_type = 'submit' THEN 1 ELSE 0 END) AS subs, SUM(CASE WHEN action_type <> 'submit' THEN 1 ELSE 0 END) AS clicks, COUNT(*) AS done FROM {$wpdb->prefix}ppsgen_popup_submits WHERE created_at >= %s AND popup_id IN ({$in})", $since . ' 00:00:00') . CesStatsPpsgen::oldLogSql() . ' GROUP BY popup_id', ARRAY_A);
          foreach ($rows as $r) {
            if (isset($period[(int) $r['popup_id']])) {
              $period[(int) $r['popup_id']]['subs'] = (int) $r['subs'];
              $period[(int) $r['popup_id']]['clicks'] = (int) $r['clicks'];
              $period[(int) $r['popup_id']]['done'] = (int) $r['done'];
            }
          }
        }
        // everything since CES 2.3.2; "uniq" and "done" are people of this very period
        $people = CesStatsPpsgen::people('p', $ids, $since, $today->format('Y-m-d'));
        foreach (CesStatsPpsgen::totals('p', $ids, $since) as $id => $n) {
          $period[$id]['seen'] += $n['views'];
          $period[$id]['uniq'] += $people[$id]['seen'];
          $period[$id]['clicks'] += $n['acts'];
          $period[$id]['subs'] += $n['sends'];
          $period[$id]['done'] += $people[$id]['did'];
        }
      } elseif ($this->ppsgenTableExists('form_submits')) {
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT form_id, COUNT(*) AS n FROM {$wpdb->prefix}ppsgen_form_submits WHERE created_date >= %s AND form_id IN ({$in}) GROUP BY form_id", $since . ' 00:00:00'), ARRAY_A);
        foreach ($rows as $r) {
          if (isset($period[(int) $r['form_id']])) {
            $period[(int) $r['form_id']]['success'] = (int) $r['n'];
          }
        }
        // views, sends and errors by day are kept since CES 2.3.2; 'rate' is of the same days
        foreach (CesStatsPpsgen::totals('f', $ids, $since) as $id => $n) {
          if ($n['views'] + $n['tries'] + $n['sends'] > 0) {
            $period[$id] = ['views' => $n['views'], 'sent' => $n['tries'], 'errors' => $n['fails'], 'rate' => $n['views'] > 0 ? min(100, round($n['sends'] / $n['views'] * 100, 2)) : null] + $period[$id];
          }
        }
      }
      $out[$days] = $period;
    }
    return $out;
  }

  public function getReportRows(string $type): array
  {
    global $wpdb;
    $frame = $this->getFrame();
    if (!in_array($type, ['popup', 'form'], true) || !$frame->getModule($type) || !$this->ppsgenTableExists($type . 's')) {
      return [];
    }
    $items = $wpdb->get_results("SELECT id, name, active FROM {$wpdb->prefix}ppsgen_{$type}s ORDER BY active DESC, id DESC", ARRAY_A);
    if (empty($items)) {
      return [];
    }
    $ids = array_map('intval', array_column($items, 'id'));
    $model = $frame->getModule($type)->getModel();
    $summaries = $type === 'popup' ? $model->getPopupStatsSummaryByIds($ids) : $model->getFormStatsSummaryByIds($ids);
    $rows = [];
    foreach ($items as $item) {
      $id = (int) $item['id'];
      $rows[] = [
        'id' => $id,
        'name' => (string) $item['name'] !== '' ? (string) $item['name'] : __('Untitled', 'popup-by-supsystic'),
        'active' => !empty($item['active']),
        'stats' => $summaries[$id] ?? [],
        'edit_url' => admin_url('admin.php?page=ppsgen&tab=' . $type . '_edit&id=' . $id),
      ];
    }
    return $rows;
  }

  public function sendTestEmail(): array
  {
    $user = wp_get_current_user();
    $to = !empty($user->user_email) ? (string) $user->user_email : (string) get_bloginfo('admin_email');
    $configId = $this->getDefaultMailConfigId();
    $subject = sprintf(__('Test email from %s', 'popup-by-supsystic'), wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES));
    $message = '<p>' . esc_html__('This is a test email from the Customer Engagement System. If you can read it, enquiry alerts, thank-you emails and automations can reach you too.', 'popup-by-supsystic') . '</p>'
      . '<p>' . esc_html__('Tip: if this landed in spam, set up SMTP in Settings › Email sending.', 'popup-by-supsystic') . '</p>';
    $helper = $this->getFrame()->core('helper');
    $sent = (bool) $helper->sendEmail($to, '', '', $subject, $message, [], [], $configId);
    $error = $sent ? '' : $helper->getLastMailProviderError();
    $result = [
      'ok' => $sent,
      'to' => $to,
      'time' => current_time('timestamp'),
      'error' => $error,
    ];
    update_option('ppsgen_mail_test_last', $result, false);
    $result['message'] = $sent
      ? sprintf(__('Test email sent to %s. Check the inbox (and the spam folder).', 'popup-by-supsystic'), $to)
      : ($error !== '' ? $error : __('The email could not be sent. Check the settings of your sending method.', 'popup-by-supsystic'));
    return $result;
  }

  public function getLastTestEmail(): array
  {
    $last = get_option('ppsgen_mail_test_last', []);
    return is_array($last) ? $last : [];
  }
}
