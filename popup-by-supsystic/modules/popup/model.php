<?php

if (!defined('ABSPATH')) {
  exit();
}

class PopupModelPpsgen extends BaseModelPpsgen
{
  private $redirectUrl = null;

  public function installTables()
  {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $installer = $this->getFrame()->core('installer');
    if (!$installer->exist('ppsgen_popups')) {
      $tableName = $wpdb->prefix . 'ppsgen_popups';
      $sql = "CREATE TABLE $tableName (
        `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `name` VARCHAR(255) NOT NULL,
        `settings` TEXT NULL,
        `design` TEXT NULL,
        `active` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
      ) $charset;";
      require_once ABSPATH . 'wp-admin/includes/upgrade.php';
      dbDelta($sql);
    }
    if (!$installer->exist('ppsgen_popup_fields')) {
      $tableName = $wpdb->prefix . 'ppsgen_popup_fields';
      $sql = "CREATE TABLE $tableName (
        `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `popup_id` BIGINT(20) UNSIGNED NOT NULL,
        `parent_key` VARCHAR(255) NOT NULL,
        `fkey` VARCHAR(255) NOT NULL,
        `type` VARCHAR(255) NOT NULL,
        `settings` TEXT NULL,
        `order_index` INT(11) NOT NULL DEFAULT 0,
        `created_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
      ) $charset;";
      require_once ABSPATH . 'wp-admin/includes/upgrade.php';
      dbDelta($sql);
    }
    if (!$installer->exist('ppsgen_popup_submits')) {
      global $wpdb;
      $charset = $wpdb->get_charset_collate();
      $tableName = $wpdb->prefix . 'ppsgen_popup_submits';
      $sql = "CREATE TABLE $tableName (
        `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `popup_id` BIGINT(20) UNSIGNED NOT NULL,
        `wp_user_id` BIGINT(20) UNSIGNED DEFAULT NULL,
        `ip` VARCHAR(255) DEFAULT NULL,
        `action_type` VARCHAR(255) DEFAULT NULL,
        `action_meta` VARCHAR(255) DEFAULT NULL,
        `is_unique` TINYINT(1) NOT NULL DEFAULT 0,
        `is_bounce` TINYINT(1) NOT NULL DEFAULT 0,
        `time_on_screen` INT(10) NOT NULL DEFAULT 0,
        `user_agent` ENUM('pc', 'mobile', 'tablet') DEFAULT NULL,
        `utm_source` VARCHAR(100) DEFAULT NULL,
        `utm_medium` VARCHAR(100) DEFAULT NULL,
        `utm_campaign` VARCHAR(100) DEFAULT NULL,
        `utm_term` VARCHAR(100) DEFAULT NULL,
        `utm_content` VARCHAR(100) DEFAULT NULL,
        `referer` VARCHAR(300) DEFAULT NULL,
        `url` VARCHAR(300) DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        INDEX (`popup_id`),
        INDEX (`wp_user_id`),
        INDEX (`action_type`),
        INDEX (`created_at`)
      ) $charset;";
      require_once ABSPATH . 'wp-admin/includes/upgrade.php';
      dbDelta($sql);
    }
    // Day-by-day counts of popups moved from Classic Popup (classic_layout/stats.php owns the table definition)
    if (!$installer->exist('ppsgen_popup_daily')) {
      require_once __DIR__ . '/submodules/classic_layout/stats.php';
      ClassicLayoutStatsPpsgen::installTable();
    }
  }

  public function getPopups(array $args): array
  {
    global $wpdb;
    $defaults = [
      'page' => 1,
      'per_page' => 100,
      'order_by' => 'id',
      'order_dir' => 'ASC',
      'columns' => ['id', 'name', 'created_at', 'updated_at'],
      'filters' => [],
    ];
    $args = wp_parse_args($args, $defaults);
    $whereParts = ['1=1'];
    $params = [];
    if (!empty($args['filters']['id'])) {
      $whereParts[] = 'id = %d';
      $params[] = (int) $args['filters']['id'];
    }
    if (!empty($args['filters']['name'])) {
      $whereParts[] = 'name LIKE %s';
      $params[] = '%' . $wpdb->esc_like($args['filters']['name']) . '%';
    }
    if (!empty($args['filters']['active'])) {
      $val = $args['filters']['active'] === 'x' ? 0 : 1;
      $whereParts[] = 'active = %d';
      $params[] = $val;
    }
    if (!empty($args['filters']['created_at'])) {
      $whereParts[] = 'DATE(created_at) = %s';
      $params[] = $args['filters']['created_at'];
    }
    if (!empty($args['filters']['updated_at'])) {
      $whereParts[] = 'DATE(updated_at) = %s';
      $params[] = $args['filters']['updated_at'];
    }
    $whereSql = implode(' AND ', $whereParts);
    $allowedOrderFields = $defaults['columns'];
    $orderBy = in_array($args['order_by'], $allowedOrderFields, true) ? $args['order_by'] : 'id';
    $orderDir = $args['order_dir'] === 'DESC' ? 'DESC' : 'ASC';
    $limit = (int) $args['per_page'];
    $offset = ($args['page'] - 1) * $limit;
    $params[] = $limit;
    $params[] = $offset;

    // The list (CES 2.3.0) also asks for settings and design: it draws each popup's picture and rules
    $extra = array_values(array_intersect(['settings', 'design'], (array) $args['columns']));
    $select = 'id, name, active, created_at, updated_at' . ($extra ? ', ' . implode(', ', $extra) : '');
    $sql = "
        SELECT {$select}
        FROM {$wpdb->prefix}ppsgen_popups
        WHERE $whereSql
        GROUP BY id
        ORDER BY $orderBy $orderDir
        LIMIT %d OFFSET %d
    ";
    // phpcs:disable WordPress.DB.PreparedSQL
    $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);
    // phpcs:enable

    $params = array_slice($params, 0, -2);
    $params[] = 9999999999999;

    $sql = "
        SELECT COUNT(DISTINCT id)
        FROM {$wpdb->prefix}ppsgen_popups
        WHERE $whereSql
        LIMIT %d
    ";
    // phpcs:disable WordPress.DB.PreparedSQL
    $total = $wpdb->get_var($wpdb->prepare($sql, ...$params));
    // phpcs:enable
    return [
      'rows' => $rows,
      'total' => (int) $total,
    ];
  }

  public function getPopupStatsSummaryByIds(array $popupIds): array
  {
    global $wpdb;

    $popupIds = array_values(array_filter(array_map('intval', $popupIds)));
    if (empty($popupIds)) {
      return [];
    }

    $summaries = [];
    foreach ($popupIds as $popupId) {
      $summaries[$popupId] = [
        'total_views' => 0,
        'unique_views' => 0,
        'actions' => 0,
        'form_submits' => 0,
        // people who acted or sent the form (CES 2.3.2), as unique_views are people who saw the popup
        'conversions' => 0,
        'bounces' => 0,
        'ctr' => 0,
        'bounce_rate' => 0,
        'avg_time_on_screen' => 0,
      ];
    }

    $placeholders = implode(',', array_fill(0, count($popupIds), '%d'));
    $statNames = ['total_views', 'unique_views', 'bounces', 'time_on_screen'];
    $statPlaceholders = implode(',', array_fill(0, count($statNames), '%s'));

    $statsSql = "
      SELECT mod_obj_id, option_name, option_value
      FROM {$wpdb->prefix}ppsgen_options
      WHERE mod_slug = 'popup'
        AND option_group = 'stats'
        AND mod_obj_id IN ($placeholders)
        AND option_name IN ($statPlaceholders)
    ";
    $statsParams = array_merge($popupIds, $statNames);
    $statsRows = $wpdb->get_results($wpdb->prepare($statsSql, ...$statsParams), ARRAY_A);

    foreach ($statsRows as $row) {
      $popupId = (int) $row['mod_obj_id'];
      if (empty($summaries[$popupId])) {
        continue;
      }
      $optionName = $row['option_name'];
      $optionValue = $this->_prepareValueFromStore($row['option_value']);
      if ($optionName === 'time_on_screen') {
        $summaries[$popupId]['time_on_screen_raw'] = (string) $optionValue;
      } else {
        $summaries[$popupId][$optionName] = (int) $optionValue;
      }
    }

    // Until CES 2.3.2 every entry of the log was one conversion; since then they are counted by day (CesStatsPpsgen)
    $submitSql = "
      SELECT popup_id,
             SUM(CASE WHEN action_type = 'submit' THEN 1 ELSE 0 END) AS form_submits,
             SUM(CASE WHEN action_type <> 'submit' THEN 1 ELSE 0 END) AS actions
      FROM {$wpdb->prefix}ppsgen_popup_submits
      WHERE popup_id IN (" . implode(',', $popupIds) . ')' . CesStatsPpsgen::oldLogSql() . '
      GROUP BY popup_id
    ';
    $submitRows = $wpdb->get_results($submitSql, ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- numbers

    foreach ($submitRows as $row) {
      $popupId = (int) $row['popup_id'];
      if (empty($summaries[$popupId])) {
        continue;
      }
      $summaries[$popupId]['form_submits'] = (int) $row['form_submits'];
      $summaries[$popupId]['actions'] = (int) $row['actions'];
      $summaries[$popupId]['conversions'] = (int) $row['form_submits'] + (int) $row['actions'];
    }
    foreach (CesStatsPpsgen::totals('p', $popupIds) as $popupId => $n) {
      $summaries[$popupId]['form_submits'] += $n['sends'];
      $summaries[$popupId]['actions'] += $n['acts'];
      $summaries[$popupId]['conversions'] += $n['actors'];
    }

    foreach ($summaries as $popupId => $summary) {
      $summaries[$popupId]['ctr'] = (int) $summary['unique_views'] > 0 ? min(100, round(((int) $summary['conversions'] / (int) $summary['unique_views']) * 100, 2)) : 0;
      $summaries[$popupId]['bounce_rate'] = (int) $summary['total_views'] > 0 ? round(((int) $summary['bounces'] / (int) $summary['total_views']) * 100, 2) : 0;

      $summaries[$popupId]['avg_time_on_screen'] = self::avgTimeOnScreen((string) ($summary['time_on_screen_raw'] ?? ''));
      unset($summaries[$popupId]['time_on_screen_raw']);
    }

    return $summaries;
  }

  public function updateOptions($data, $group = '')
  {
    global $wpdb;
    if (!empty($data)) {
      foreach ($data as $slug => $module) {
        if (!empty($group)) {
          $wpdb->update("{$wpdb->prefix}ppsgen_options", ['option_value' => ''], ['option_group' => $group, 'mod_slug' => $slug, 'mod_obj_id' => 0]);
        }
        foreach ($module as $keyOpt => $keyVal) {
          $this->updateOption($keyOpt, $group, $keyVal, 0, $slug, 'json');
        }
      }
      return true;
    }
  }

  public function deletePopup($fkey)
  {
    global $wpdb;
    if (!empty($fkey)) {
      $wpdb->delete("{$wpdb->prefix}ppsgen_popup_fields", ['popup_id' => $fkey]);
      $wpdb->delete("{$wpdb->prefix}ppsgen_popup_submits", ['popup_id' => $fkey]);
      $deleted = $wpdb->delete("{$wpdb->prefix}ppsgen_popups", ['id' => $fkey]);
      if ($deleted) {
        // Data other parts keep per popup (classic_layout/stats.php: the day-by-day counts)
        do_action('ppsgen_popup_deleted', (int) $fkey);
      }
      return $deleted;
    }
    return false;
  }

  public function deletePopupSubmit($fkey)
  {
    global $wpdb;
    if (!empty($fkey)) {
      return $wpdb->delete("{$wpdb->prefix}ppsgen_popup_submits", ['id' => $fkey]);
    }
    return false;
  }

  public function resetPopupStats($popupId)
  {
    global $wpdb;

    $popupId = (int) $popupId;
    if (empty($popupId)) {
      return false;
    }

    $wpdb->delete("{$wpdb->prefix}ppsgen_popup_submits", ['popup_id' => $popupId], ['%d']);
    $wpdb->delete(
      "{$wpdb->prefix}ppsgen_options",
      [
        'mod_slug' => 'popup',
        'mod_obj_id' => $popupId,
        'option_group' => 'stats',
      ],
      ['%s', '%d', '%s'],
    );
    // Statistics other parts keep per popup (classic_layout/stats.php: the Classic statistics of a moved popup)
    do_action('ppsgen_popup_stats_reset', $popupId);

    return true;
  }

  public function getPopupById($fkey)
  {
    global $wpdb;
    if (!empty($fkey)) {
      return $wpdb->get_row("SELECT * FROM {$wpdb->prefix}ppsgen_popups WHERE " . $wpdb->prepare('id = %d', [$fkey]), ARRAY_A);
    }
    return false;
  }

  /** Settings › Popups (CES 2.3.0): at most N popups per visit, 0 = no limit (the default) */
  public function getPopupsPerVisit(): int
  {
    return max(0, min(20, (int) $this->getOption('popups_per_visit', 'options', 0, 'popup')));
  }

  /** Settings › Popups (CES 2.3.0): send ces_* events to Tag Manager, GA4 and Meta Pixel when they are on the page */
  public function getAnalyticsEvents(): bool
  {
    return (string) $this->getOption('analytics_events', 'options', 0, 'popup') === '1';
  }

  /** Settings › Popups (CES 2.3.0): the come-back tab title, ['on' => bool, 'text' => string] */
  public function getTabTitle(): array
  {
    $text = (string) $this->getOption('tab_title_text', 'options', 0, 'popup');
    return ['on' => (string) $this->getOption('tab_title_on', 'options', 0, 'popup') === '1', 'text' => $text !== '' ? $text : __('Come back — your offer is waiting!', 'popup-by-supsystic')];
  }

  public function savePopupDefaults(array $data): void
  {
    if (array_key_exists('tab_title_on', $data)) {
      $this->updateOption('tab_title_on', 'options', !empty($data['tab_title_on']) ? '1' : '0', 0, 'popup', 'json');
    }
    if (array_key_exists('tab_title_text', $data)) {
      $this->updateOption('tab_title_text', 'options', mb_substr(sanitize_text_field((string) $data['tab_title_text']), 0, 80), 0, 'popup', 'json');
    }
    if (array_key_exists('analytics_events', $data)) {
      $this->updateOption('analytics_events', 'options', !empty($data['analytics_events']) ? '1' : '0', 0, 'popup', 'json');
    }
    if (array_key_exists('popups_per_visit', $data)) {
      $this->updateOption('popups_per_visit', 'options', (string) max(0, min(20, (int) $data['popups_per_visit'])), 0, 'popup', 'json');
    }
  }

  public function editPopup($data, $obj_id = 0)
  {
    global $wpdb;
    if (!empty($data)) {
      $cdata = !empty($data['popup']) ? $data['popup'] : [];
      $cdataDesign = !empty($data['popup']['design']) ? $data['popup']['design'] : [];
      $cdataSettings = !empty($data['popup']['settings']) ? $data['popup']['settings'] : [];
      $cdataFields = !empty($data['popup']['fields']) ? $data['popup']['fields'] : [];
      if (isset($cdataSettings['custom_css'])) {
        $cdataSettings['custom_css'] = $this->getFrame()->core('helper')->sanitizeCustomCssCode($cdataSettings['custom_css']);
      }
      if (isset($cdataSettings['custom_js'])) {
        $cdataSettings['custom_js'] = $this->getFrame()->core('helper')->sanitizeCustomJsCode($cdataSettings['custom_js']);
      }
      // Where / when / WooCommerce rules: targets in their formats only, dates, times, days, numbers
      if (is_array($cdataSettings)) {
        $cdataSettings = PopupTargetingPpsgen::sanitizeSettings($cdataSettings);
      }
      // A popup moved from Classic Popup (submodules/classic_layout): its layout flag and the Classic-only settings
      // have no inputs in this editor, and the settings are replaced as a whole — keep them, or the popup loses its
      // template on the first save
      if (!empty($obj_id) && is_array($cdataSettings)) {
        $stored = $this->getPopupById($obj_id);
        $storedSettings = $stored ? $this->_prepareValueFromStore($stored['settings']) : [];
        if (is_array($storedSettings) && ($storedSettings['layout'] ?? '') === 'classic') {
          foreach (['layout', 'groups', 'close_on_after_action_enb_close_btn', 'show_in_admin_area', 'classic_where_sig', 'classic_url_sig'] as $key) {
            if (!array_key_exists($key, $cdataSettings) && array_key_exists($key, $storedSettings)) {
              $cdataSettings[$key] = $storedSettings[$key];
            }
          }
        }
      }
      // CES 2.3.0: the AI's JavaScript draft is no input of the editor: a save without it keeps the stored one, until a
      // person inserts or deletes it (Custom JS › AI draft sends ai_js_draft_clear). The AI tools save it with the settings
      if (is_array($cdataSettings)) {
        $clearDraft = !empty($cdataSettings['ai_js_draft_clear']);
        unset($cdataSettings['ai_js_draft_clear']);
        if ($clearDraft) {
          unset($cdataSettings['ai_js_draft'], $cdataSettings['ai_js_draft_at']);
        } elseif (!array_key_exists('ai_js_draft', $cdataSettings) && !empty($obj_id)) {
          $draftRow = $this->getPopupById($obj_id);
          $draftSettings = $draftRow ? $this->_prepareValueFromStore($draftRow['settings']) : [];
          if (is_array($draftSettings) && is_string($draftSettings['ai_js_draft'] ?? null) && trim($draftSettings['ai_js_draft']) !== '') {
            $cdataSettings['ai_js_draft'] = $draftSettings['ai_js_draft'];
            $cdataSettings['ai_js_draft_at'] = (string) ($draftSettings['ai_js_draft_at'] ?? '');
          }
        }
      }
      $cdataPopupName = !empty($data['popup']['name']) ? $data['popup']['name'] : 'Popup ' . current_time('mysql');
      if (!empty($data)) {
        unset($data);
      }
      if (!empty($cdata['design'])) {
        unset($cdata['design']);
      }
      if (!empty($cdata['settings'])) {
        unset($cdata['settings']);
      }
      if (!empty($cdata['fields'])) {
        unset($cdata['fields']);
      }
      $cdata['name'] = $cdataPopupName;
      $cdata['updated_at'] = current_time('mysql');

      $cdata['design'] = $this->_prepareValueToStore($cdataDesign, 'json');
      $cdata['settings'] = $this->_prepareValueToStore($cdataSettings, 'json');
      //$cdata['fields'] = $this->_prepareValueToStore($cdataFields, 'json');

      if (!empty($obj_id)) {
        $statsWas = CesStatsPpsgen::state('p', (int) $obj_id);
        $res = $wpdb->update("{$wpdb->prefix}ppsgen_popups", $cdata, ['id' => $obj_id]);
        // 0 rows = nothing changed (the same data saved again within the same second): saved, not an error; only
        // false is a database error
        if ($res !== false) {
          $res = $res ?: true;
          $this->savePopupFields($obj_id, $cdataFields);
          CesStatsPpsgen::markSaved('p', (int) $obj_id, $statsWas);
          $this->setStatus('success');
          $this->setMessage(__('Popup is updated.', 'popup-by-supsystic'));
          do_action('ppsgen_popup_saved', (int) $obj_id);
          return $res;
        } else {
          $this->setStatus('error');
          $this->setMessage(__('Error! Popup is not updated.', 'popup-by-supsystic'));
          return false;
        }
      } else {
        $cdata['settings'] = PopupTargetingPpsgen::newPopupSettings($cdata['settings']);
        $res = $wpdb->insert("{$wpdb->prefix}ppsgen_popups", $cdata);
        $popup_id = $wpdb->insert_id;
        if (!empty($popup_id)) {
          ppsgen_reset_new_object('popup', (int) $popup_id);
          $this->savePopupFields($popup_id, $cdataFields);
          $this->setStatus('success');
          $this->setMessage(__('Popup is added.', 'popup-by-supsystic'));
          do_action('ppsgen_popup_saved', (int) $popup_id);
          return $popup_id;
        } else {
          $this->setStatus('error');
          $this->setMessage(__('Error! Popup is not added.', 'popup-by-supsystic'));
          return false;
        }
      }
    }
  }

  public function getPopupFields($fkey)
  {
    if (!empty($fkey)) {
      global $wpdb;
      $fields = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_popup_fields WHERE popup_id = %d ORDER BY order_index ASC", $fkey), ARRAY_A);
      $fields = $this->preparePopupFields($fields);
      return $fields;
    }
    return false;
  }

  public function hasUserSubmittedPopup($popupId, $userId)
  {
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_popup_submits WHERE popup_id = %d AND wp_user_id = %d", $popupId, $userId));
  }

  public function hasIpSubmittedPopup($popupId, $ip)
  {
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_popup_submits WHERE popup_id = %d AND ip = %s", $popupId, $ip));
  }

  public function preparePopupFields($fields)
  {
    if (!empty($fields)) {
      global $wpdb;
      foreach ($fields as $key => $field) {
        $fields[$key]['settings'] = $this->_prepareValueFromStore($field['settings'], 'json');
        if (!empty($fields[$key]['settings']['html_textarea_content'])) {
          $fields[$key]['settings']['html_textarea_content'] = htmlspecialchars_decode(stripslashes($fields[$key]['settings']['html_textarea_content']));
        }
      }
      return $fields;
    }
    return false;
  }

  public function savePopupFields($popup_id, $fields)
  {
    if (empty($popup_id) || empty($fields)) {
      return false;
    }

    global $wpdb;
    $popup_id = (int) $popup_id;
    $processedFkeys = [];
    $existingFkeys = $wpdb->get_col($wpdb->prepare("SELECT fkey FROM {$wpdb->prefix}ppsgen_popup_fields WHERE popup_id = %d", $popup_id));

    foreach ($fields as $fkey => $field) {
      if (empty($field['field_key'])) {
        continue;
      }
      $fkey = sanitize_key($field['field_key']);
      $processedFkeys[] = $fkey;
      $settings = $field;
      $exists = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_popup_fields WHERE popup_id = %d AND fkey = %s", $popup_id, $fkey));
      $data = [
        'popup_id' => $popup_id,
        'fkey' => $fkey,
        'parent_key' => $field['parent_key'],
        'type' => $field['field_type'],
        'settings' => $this->_prepareValueToStore($settings, 'json'),
        'order_index' => !empty($field['order_index']) ? $field['order_index'] : 0,
        'updated_date' => current_time('mysql'),
      ];
      if ($exists) {
        $wpdb->update("{$wpdb->prefix}ppsgen_popup_fields", $data, ['popup_id' => $popup_id, 'fkey' => $fkey]);
      } else {
        $data['created_date'] = current_time('mysql');
        $wpdb->insert("{$wpdb->prefix}ppsgen_popup_fields", $data);
      }
    }

    $toDeleteFkeys = array_diff($existingFkeys, $processedFkeys);
    foreach ($toDeleteFkeys as $fkeyToDelete) {
      $wpdb->delete(
        "{$wpdb->prefix}ppsgen_popup_fields",
        [
          'popup_id' => $popup_id,
          'fkey' => sanitize_key($fkeyToDelete),
        ],
        ['%d', '%s'],
      );
    }
    return true;
  }

  public function getPopupSettings($popup_id)
  {
    global $wpdb;
    $res = $wpdb->get_var($wpdb->prepare("SELECT settings FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $popup_id));
    if (!empty($res)) {
      return $this->_prepareValueFromStore($res);
    }
    return false;
  }

  public function savePopupAction($popup_id, $action, $action_meta, $wp_user_id = null, $options = [])
  {
    global $wpdb;
    $popup_id = (int) $popup_id;
    $user_agent = !empty($options['user_agent']) ? substr($options['user_agent'], 0, 1000) : null;
    $is_unique = !empty($options['is_unique']) ? 1 : 0;
    $is_bounce = !empty($options['is_bounce']) ? 1 : 0;
    $time_on_screen = !empty($options['time_on_screen']) ? (int) $options['time_on_screen'] : 0;
    $extra = !empty($options['extra']) ? $options['extra'] : null;
    // The site's administrators and editors, known bots (CES 2.3.2): not a visit
    if (!CesStatsPpsgen::counts()) {
      return true;
    }
    $ago = $options['ago'] ?? null;
    $context = CesStatsPpsgen::context();
    if ($action === 'view') {
      $new = CesStatsPpsgen::isNew('p', $popup_id, $ago) ? 1 : 0;
      $this->statsAddTotalView($popup_id);
      if ($new) {
        $this->statsAddUniqueView($popup_id);
      }
      CesStatsPpsgen::record('p', $popup_id, ['views' => 1, 'people' => $new], $context + ['seen' => CesStatsPpsgen::gap($ago)]);
      $this->countFormViews($popup_id, is_array($options['forms'] ?? null) ? $options['forms'] : []);
      return true;
    }
    if ($action === 'start') {
      // "Started filling in" (CES 2.3.2), for the popup and for the form itself. Not an action: no entry, no conversion
      CesStatsPpsgen::record('p', $popup_id, ['starts' => 1], $context);
      $formModule = $this->getFrame()->getModule('form');
      if ($formModule) {
        $formModule->getModel()->statsAddStart((int) $action_meta);
      }
      return true;
    }
    if ($action === 'close') {
      // The view was counted when the popup opened (before 2.3.2 closing it counted one more)
      CesStatsPpsgen::record('p', $popup_id, ['closes' => 1, 'quick' => $is_bounce, 'ms' => min($time_on_screen, HOUR_IN_SECONDS * 1000)], $context);
      if ($is_bounce) {
        $this->statsAddBounce($popup_id);
      }
      if ($time_on_screen > 0) {
        $this->statsAddTimeOnScreen($popup_id, $time_on_screen);
      }
      return true;
    }
    // The text of a clicked link (CES 2.3.2) may hold characters the column's charset has not (emoji in utf8mb3):
    // wpdb would refuse the whole row
    if (is_string($action_meta) && $action_meta !== '') {
      $fits = $wpdb->strip_invalid_text_for_column("{$wpdb->prefix}ppsgen_popup_submits", 'action_meta', $action_meta);
      $action_meta = is_string($fits) ? $fits : '';
    }
    // Several actions while the popup is open once are one conversion: the first one counts
    $first = empty($options['again']);
    $kind = $action === 'action' ? (in_array($options['kind'] ?? '', CesStatsPpsgen::KINDS, true) ? $options['kind'] : 'click') : $action;
    if (!empty($options['goal'])) {
      CesStatsPpsgen::reach($popup_id, CesGoalPpsgen::reached($kind), $options['goal_ago'] ?? null);
    }
    CesStatsPpsgen::record('p', $popup_id, [
      $action === 'submit' ? 'sends' : 'acts' => 1,
      'conv' => $first ? 1 : 0,
      'actors' => $first && CesStatsPpsgen::isNew('p', $popup_id, $ago) ? 1 : 0,
    ], $context + [
      'what' => $action . ':' . $action_meta,
      'did' => $first ? CesStatsPpsgen::gap($ago) : '',
      'kind' => $kind,
      'kind_first' => !empty($options['kind_first']) || $first,
    ]);
    if (!CesStatsPpsgen::logHasRoom($popup_id)) {
      return true;
    }
    $data = [
      'popup_id' => $popup_id,
      'action_type' => $action,
      'action_meta' => $action_meta,
      'wp_user_id' => $wp_user_id,
      'ip' => null, // not kept since CES 2.3.2
      'created_at' => current_time('mysql'),
    ];
    if (!is_null($is_unique)) {
      $data['is_unique'] = $is_unique;
    }
    if (!is_null($is_bounce)) {
      $data['is_bounce'] = $is_bounce;
    }
    if (!empty($time_on_screen)) {
      $data['time_on_screen'] = $time_on_screen;
    }
    if (!empty($user_agent)) {
      $data['user_agent'] = $user_agent;
    }
    if (!empty($extra)) {
      // The front end sends the UTM tags nested (extra[utm][utm_source]...); flat keys are read too (CES 2.3.0: they
      // were only read flat, so nothing was saved)
      $utm = !empty($extra['utm']) && is_array($extra['utm']) ? $extra['utm'] : [];
      foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'] as $utmKey) {
        $utmValue = !empty($extra[$utmKey]) ? $extra[$utmKey] : ($utm[$utmKey] ?? '');
        $data[$utmKey] = is_scalar($utmValue) ? substr((string) $utmValue, 0, 100) : '';
      }
      $data['referer'] = !empty($extra['referer']) ? $extra['referer'] : '';
      $data['url'] = !empty($extra['url']) ? $extra['url'] : '';
    }
    $result = $wpdb->insert("{$wpdb->prefix}ppsgen_popup_submits", $data, [
      '%d',
      '%s',
      '%s',
      '%d',
      '%s',
      '%s', // popup_id, action_type, action_meta, wp_user_id, ip, created_at
      '%d',
      '%d',
      '%d',
      '%s',
      '%s',
      '%s',
      '%s',
      '%s',
      '%s',
      '%s',
      '%s', // is_unique, is_bounce, time_on_screen, user_agent, extra
    ]);
    if ($result !== false && function_exists('ppsgen_stats_set_country')) {
      $newId = (int) $wpdb->insert_id;
      // CES 2.4.0: the visitor's country, for the stats by country (written apart, the insert above stays as it was)
      ppsgen_stats_set_country('ppsgen_popup_submits', $newId);
      return $newId;
    }
    return $result !== false ? $wpdb->insert_id : false;
  }

  /** The forms of a popup (their main ids, without A/B variants): its form elements and the forms put into its texts */
  public function getPopupFormIds(int $popupId): array
  {
    static $found = [];
    if (!isset($found[$popupId])) {
      global $wpdb;
      $ids = [];
      $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT type, settings FROM {$wpdb->prefix}ppsgen_popup_fields WHERE popup_id = %d AND (type = 'form' OR settings LIKE %s)", $popupId, '%ces-form%'), ARRAY_A);
      foreach ($rows as $row) {
        $settings = $this->_prepareValueFromStore((string) $row['settings'], 'json');
        if ($row['type'] === 'form') {
          $ids[] = (int) ($settings['form_id'] ?? 0);
        } elseif (preg_match_all('/ces-form[^\]>]*?(?:\bid|formId|form_id)\W{1,4}(\d+)/', htmlspecialchars_decode(stripslashes((string) ($settings['html_textarea_content'] ?? ''))), $m)) {
          $ids = array_merge($ids, array_map('intval', $m[1]));
        }
      }
      $found[$popupId] = array_values(array_unique(array_filter($ids)));
    }
    return $found[$popupId];
  }

  /**
   * CES 2.3.2: a form in a popup is seen when the popup is shown, not when the page with the hidden popup is built.
   * $seen = the forms the browser found in the popup (form id => seconds since its previous view of the form): only this
   * popup's own forms and their A/B variants count.
   */
  protected function countFormViews(int $popupId, array $seen): void
  {
    $formModule = $this->getFrame()->getModule('form');
    $formIds = $formModule && $seen ? $this->getPopupFormIds($popupId) : [];
    if (!$formIds) {
      return;
    }
    require_once __DIR__ . '/ab.php';
    foreach (array_slice($seen, 0, 10, true) as $formId => $ago) {
      $formId = (int) $formId;
      if ($formId > 0 && in_array(CesAbPpsgen::baseOf($formId, 'form') ?: $formId, $formIds, true)) {
        $formModule->getModel()->statsAddView($formId, CesStatsPpsgen::ago($ago));
      }
    }
  }

  public function statsAddTotalView($popup_id)
  {
    return CesStatsPpsgen::bump('popup', (int) $popup_id, 'total_views');
  }

  /** A person who sees the popup for the first time (until CES 2.3.2: for the first time in 30 days) */
  public function statsAddUniqueView($popup_id)
  {
    return CesStatsPpsgen::bump('popup', (int) $popup_id, 'unique_views');
  }

  public function statsAddBounce($popup_id)
  {
    return CesStatsPpsgen::bump('popup', (int) $popup_id, 'bounces');
  }

  /**
   * Average time on screen in seconds from the stored "<average ms>_<views>" (statsAddTimeOnScreen keeps a running
   * average). CES 2.3.0: it was divided by the views once more. The total is average × views, if ever needed.
   */
  public static function avgTimeOnScreen(string $raw): float
  {
    if ($raw === '' || strpos($raw, '_') === false) {
      return 0;
    }
    [$avg, $views] = explode('_', $raw, 2);
    return (int) $views > 0 ? round((int) $avg / 1000, 2) : 0;
  }

  public function statsAddTimeOnScreen($popup_id, $duration)
  {
    $current = $this->getOption('time_on_screen', 'stats', $popup_id, 'popup');
    $avg = 0;
    $views = 0;
    if (!empty($current) && strpos($current, '_') !== false) {
      [$avg, $views] = explode('_', $current);
      $avg = (int) $avg;
      $views = (int) $views;
    }
    $views += 1;
    $newAvg = $views > 1 ? floor(($avg * ($views - 1) + $duration) / $views) : (int) $duration;
    $newValue = $newAvg . '_' . $views;
    return $this->updateOption('time_on_screen', 'stats', $newValue, $popup_id, 'popup', 'json');
  }

  public function getPopupsByShowOn(string $showOn): array
  {
    global $wpdb;
    return array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
      "SELECT id FROM {$wpdb->prefix}ppsgen_popups WHERE active = 1 AND settings LIKE %s",
      '%' . $wpdb->esc_like('"show_on":"' . $showOn . '"') . '%'
    )));
  }

  public function getSearchEngines()
  {
    return [
      'google.com' => esc_html__('Google', 'popup-by-supsystic'),
      'yahoo.com' => esc_html__('Yahoo!', 'popup-by-supsystic'),
      'youdao.com' => esc_html__('Youdao', 'popup-by-supsystic'),
      'yandex' => esc_html__('Yandex', 'popup-by-supsystic'),
      'sogou.com' => esc_html__('Sogou', 'popup-by-supsystic'),
      'qwant.com' => esc_html__('Qwant', 'popup-by-supsystic'),
      'bing.com' => esc_html__('Bing', 'popup-by-supsystic'),
      'duckduckgo.com' => esc_html__('DuckDuckGo', 'popup-by-supsystic'),
      'munax.com' => esc_html__('Munax', 'popup-by-supsystic'),
      'facebook.com' => esc_html__('Facebook', 'popup-by-supsystic'),
      'pinterest.com' => esc_html__('Pinterest', 'popup-by-supsystic'),
      'instagram.com' => esc_html__('Instagram', 'popup-by-supsystic'),
      'yelp.com' => esc_html__('Yelp', 'popup-by-supsystic'),
      'vk.com' => esc_html__('VKontakte', 'popup-by-supsystic'),
      'myspace.com' => esc_html__('Myspace', 'popup-by-supsystic'),
      'linkedin.com' => esc_html__('LinkedIn', 'popup-by-supsystic'),
    ];
  }

  public function getAllActivePopups()
  {
    global $wpdb;
    $rows = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}ppsgen_popups WHERE active = 1 AND settings NOT LIKE '%\"show_on\":\"after_checkout\"%' AND settings NOT LIKE '%\"show_on\":\"build_in_page\"%'");
    return $rows;
  }

  public function popupIsEnabled($popup_id)
  {
    global $wpdb;
    return $wpdb->get_var($wpdb->prepare("SELECT active FROM {$wpdb->prefix}ppsgen_popups WHERE active = 1 AND id = %d", $popup_id));
  }

  /** The popup's entries; $latest > 0: only that many, the newest first (the Stats tab counts in SQL, CES 2.3.2) */
  public function getPopupSubmits($popup_id, int $latest = 0)
  {
    global $wpdb;
    if ($latest > 0) {
      return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_popup_submits WHERE popup_id = %d ORDER BY id DESC LIMIT %d", $popup_id, $latest), ARRAY_A);
    }
    return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_popup_submits WHERE popup_id = %d", $popup_id), ARRAY_A);
  }

  /** Where and on what people act: entries by device and the five pages with most of them (counted in SQL) */
  public function getPopupEntriesBy(int $popupId): array
  {
    global $wpdb;
    $table = "{$wpdb->prefix}ppsgen_popup_submits";
    $devices = (array) $wpdb->get_results($wpdb->prepare("SELECT user_agent AS k, COUNT(*) AS n FROM {$table} WHERE popup_id = %d AND user_agent <> '' GROUP BY user_agent", $popupId), ARRAY_A);
    $urls = (array) $wpdb->get_results($wpdb->prepare("SELECT SUBSTRING_INDEX(SUBSTRING_INDEX(url, '?', 1), '#', 1) AS k, COUNT(*) AS n FROM {$table} WHERE popup_id = %d AND url <> '' GROUP BY k ORDER BY n DESC LIMIT 50", $popupId), ARRAY_A);
    $pages = [];
    foreach ($urls as $row) {
      $path = (string) wp_parse_url((string) $row['k'], PHP_URL_PATH);
      $path = $path === '' ? '/' : $path;
      $pages[$path] = ($pages[$path] ?? 0) + (int) $row['n'];
    }
    arsort($pages);
    return ['devices' => array_map('intval', array_column($devices, 'n', 'k')), 'pages' => array_slice($pages, 0, 5, true)];
  }

  protected function getTrendBuckets(string $groupBy, int $range): array
  {
    // Days of the site's time zone, as created_at and the day table are written. current_time('timestamp') is already
    // shifted and wp_date() shifted it once more: in the evening the last column was tomorrow
    $start = current_datetime()->setTime(0, 0);
    if ($groupBy === 'month') {
      $start = $start->modify('first day of this month'); // "-1 month" from the 31st skips a month
    } elseif ($groupBy === 'week') {
      $start = $start->modify('monday this week');
    } else {
      $groupBy = 'day';
    }
    $buckets = [];
    for ($i = $range - 1; $i >= 0; $i--) {
      $date = $start->modify("-{$i} {$groupBy}");
      $buckets[$date->format('Y-m-d')] = [
        'label' => wp_date($groupBy === 'month' ? 'M Y' : 'd M', $date->getTimestamp()),
        'views' => 0,
        'closes' => 0,
        'starts' => 0,
        'entries' => 0,
        'actions' => 0,
        'submits' => 0,
        'bounces' => 0,
      ];
    }
    return $buckets;
  }

  /**
   * The popup list (CES 2.3.0): views and conversions of the last 14 days per popup, by day, in two queries.
   * Views come from the day table (counted since 2.3.0, and the history of popups moved from Classic), conversions
   * (actions and form sends) from the popup's own log, and both from CesStatsPpsgen since 2.3.2.
   * @return array [popupId => ['views' => [14 ints, oldest first], 'conv' => [14 ints]]]
   */
  public function getListActivity(array $popupIds): array
  {
    global $wpdb;
    $ids = array_values(array_filter(array_map('intval', $popupIds)));
    $out = [];
    if (!$ids) {
      return $out;
    }
    $days = [];
    $today = current_datetime();
    for ($i = 13; $i >= 0; $i--) {
      $days[] = $today->modify("-{$i} day")->format('Y-m-d');
    }
    $pos = array_flip($days);
    foreach ($ids as $id) {
      $out[$id] = ['views' => array_fill(0, 14, 0), 'conv' => array_fill(0, 14, 0)];
    }
    $in = implode(',', $ids);
    $daily = $wpdb->prefix . 'ppsgen_popup_daily';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $daily)) === $daily) {
      require_once __DIR__ . '/submodules/classic_layout/stats.php';
      $live = ClassicLayoutStatsPpsgen::withoutResetSql($ids);
      $rows = $wpdb->get_results($wpdb->prepare("SELECT popup_id, stat_date, SUM(total) AS n FROM {$daily} WHERE event_code IN ('show', 'ces_show') AND stat_date >= %s AND popup_id IN ({$in}) {$live} GROUP BY popup_id, stat_date", $days[0]), ARRAY_A);
      foreach ((array) $rows as $r) {
        $d = substr((string) $r['stat_date'], 0, 10);
        if (isset($pos[$d], $out[(int) $r['popup_id']])) {
          $out[(int) $r['popup_id']]['views'][$pos[$d]] += (int) $r['n'];
        }
      }
    }
    $rows = $wpdb->get_results($wpdb->prepare("SELECT popup_id, DATE(created_at) AS d, COUNT(*) AS n FROM {$wpdb->prefix}ppsgen_popup_submits WHERE created_at >= %s AND popup_id IN ({$in})", $days[0] . ' 00:00:00') . CesStatsPpsgen::oldLogSql() . ' GROUP BY popup_id, d', ARRAY_A);
    foreach ((array) $rows as $r) {
      $d = (string) $r['d'];
      if (isset($pos[$d], $out[(int) $r['popup_id']])) {
        $out[(int) $r['popup_id']]['conv'][$pos[$d]] += (int) $r['n'];
      }
    }
    // everything since CES 2.3.2
    foreach (CesStatsPpsgen::days('p', $ids, $days[0]) as $id => $byDay) {
      foreach ($byDay as $d => $n) {
        if (isset($pos[$d], $out[$id])) {
          $out[$id]['views'][$pos[$d]] += $n['views'];
          $out[$id]['conv'][$pos[$d]] += $n['conv'];
        }
      }
    }
    return $out;
  }

  /**
   * The Stats tab's chart: per day, week or month the views, closes, forms started, actions and form sends. Since CES
   * 2.3.2 all of them are in CesStatsPpsgen; before it the actions are in the popup's log and the views (since 2.3.0, and
   * the history of popups moved from Classic Popup) in the day table. 'entries' = actions + submits.
   */
  public function getPopupTrend(int $popup_id, string $groupBy = 'day', int $range = 30): array
  {
    global $wpdb;
    $popup_id = (int) $popup_id;
    if (empty($popup_id)) {
      return [];
    }
    $groupBy = in_array($groupBy, ['day', 'week', 'month'], true) ? $groupBy : 'day';
    $range = in_array($range, [7, 30, 90, 365], true) ? $range : 30;
    $buckets = $this->getTrendBuckets($groupBy, $groupBy === 'month' ? min(12, max(3, (int) ceil($range / 30))) : ($groupBy === 'week' ? min(16, max(4, (int) ceil($range / 7))) : $range));
    $keys = array_keys($buckets);
    $dateFrom = reset($keys);

    $bucketOf = static function (string $column) use ($groupBy): string {
      if ($groupBy === 'month') {
        return "DATE_FORMAT({$column}, '%Y-%m-01')";
      }
      return $groupBy === 'week' ? "DATE_SUB(DATE({$column}), INTERVAL WEEKDAY({$column}) DAY)" : "DATE({$column})";
    };
    $bucketSql = $bucketOf('created_at');

    $rows = $wpdb->get_results(
      $wpdb->prepare(
        "SELECT 
          {$bucketSql} AS bucket_key,
          COUNT(*) AS entries,
          SUM(CASE WHEN action_type != 'submit' THEN 1 ELSE 0 END) AS actions,
          SUM(CASE WHEN action_type = 'submit' THEN 1 ELSE 0 END) AS submits,
          SUM(CASE WHEN is_bounce = 1 THEN 1 ELSE 0 END) AS bounces
        FROM {$wpdb->prefix}ppsgen_popup_submits
        WHERE popup_id = %d AND created_at >= %s",
        $popup_id,
        $dateFrom . ' 00:00:00',
      ) . CesStatsPpsgen::oldLogSql() . ' GROUP BY bucket_key ORDER BY bucket_key ASC',
      ARRAY_A,
    );

    foreach ($rows as $row) {
      $bucketKey = (string) ($row['bucket_key'] ?? '');
      if (!isset($buckets[$bucketKey])) {
        continue;
      }
      $buckets[$bucketKey]['entries'] = (int) $row['entries'];
      $buckets[$bucketKey]['actions'] = (int) $row['actions'];
      $buckets[$bucketKey]['submits'] = (int) $row['submits'];
      $buckets[$bucketKey]['bounces'] = (int) $row['bounces'];
    }

    $daily = $wpdb->prefix . 'ppsgen_popup_daily';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $daily)) === $daily) {
      require_once __DIR__ . '/submodules/classic_layout/stats.php';
      $live = ClassicLayoutStatsPpsgen::withoutResetSql([$popup_id]);
      $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT {$bucketOf('stat_date')} AS bucket_key,
          SUM(CASE WHEN event_code IN ('show', 'ces_show') THEN total ELSE 0 END) AS views,
          SUM(CASE WHEN event_code = 'close' THEN total ELSE 0 END) AS closes
        FROM {$daily}
        WHERE popup_id = %d AND stat_date >= %s {$live}
        GROUP BY bucket_key",
        $popup_id,
        $dateFrom
      ), ARRAY_A);
      foreach ((array) $rows as $row) {
        $bucketKey = (string) ($row['bucket_key'] ?? '');
        if (isset($buckets[$bucketKey])) {
          $buckets[$bucketKey]['views'] = (int) $row['views'];
          $buckets[$bucketKey]['closes'] = (int) $row['closes'];
        }
      }
    }

    foreach (CesStatsPpsgen::days('p', [$popup_id], (string) $dateFrom)[$popup_id] as $day => $n) {
      $date = new DateTimeImmutable($day, wp_timezone());
      $key = $groupBy === 'month' ? $date->format('Y-m-01') : ($groupBy === 'week' ? $date->modify('monday this week')->format('Y-m-d') : $day);
      if (isset($buckets[$key])) {
        foreach (['views' => 'views', 'closes' => 'closes', 'starts' => 'starts', 'actions' => 'acts', 'submits' => 'sends', 'bounces' => 'quick'] as $to => $from) {
          $buckets[$key][$to] += $n[$from];
        }
        $buckets[$key]['entries'] += $n['acts'] + $n['sends'];
      }
    }

    return array_values($buckets);
  }

  public function getPostTypes()
  {
    $post_types = get_post_types(['public' => true, 'show_ui' => true], 'objects');
    $options = [];
    $exclude = ['attachment']; // Exclude media/attachments
    foreach ($post_types as $post_type) {
      if (!in_array($post_type->name, $exclude)) {
        $options[$post_type->name] = $post_type->labels->singular_name;
      }
    }
    return $options;
  }

  public function getPagesAndPosts()
  {
    $args = [
      'post_type' => ['page', 'post'], // Can be expanded to include custom post types
      'post_status' => 'publish',
      'posts_per_page' => -1,
      'orderby' => 'title',
      'order' => 'ASC',
    ];
    $posts = get_posts($args);
    $options = [];
    foreach ($posts as $post) {
      $options[$post->ID] = $post->post_title;
    }
    return $options;
  }

  public function getCategories()
  {
    $categories = get_categories([
      'taxonomy' => 'category',
      'hide_empty' => false,
      'orderby' => 'name',
      'order' => 'ASC',
    ]);
    $options = [];
    foreach ($categories as $category) {
      $options[$category->term_id] = $category->name;
    }
    return $options;
  }

  public function duplicatePopup($obj_id)
  {
    global $wpdb;
    $popup = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $obj_id), ARRAY_A);
    $popup_new = null;
    $now = current_time('mysql');
    if (!empty($popup)) {
      $popup_data = [
        'name' => $popup['name'] . ' Copy',
        'settings' => $popup['settings'] ?? '{}',
        'design' => $popup['design'] ?? '{}',
        'active' => $popup['active'] ?? 0,
        'created_at' => $now,
        'updated_at' => $now,
      ];
      $wpdb->insert("{$wpdb->prefix}ppsgen_popups", $popup_data);
      $popup_id_new = $wpdb->insert_id;
      ppsgen_reset_new_object('popup', (int) $popup_id_new);
      // B239: custom code that names the original by number (".ppsgenPopup-9") names the copy
      $helper = $this->getFrame()->core('helper');
      $rekeyed = $helper->rekeyCustomCodeIds((string) $popup_data['settings'], (int) $obj_id, (int) $popup_id_new);
      if ($popup_id_new && $rekeyed !== (string) $popup_data['settings']) {
        $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['settings' => $rekeyed], ['id' => (int) $popup_id_new]);
      }
      $this->setStatus('success');
      if (!$popup_id_new) {
        return false;
      }
      $popup_fields = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_popup_fields WHERE popup_id = %d", $obj_id), ARRAY_A);
      if (!empty($popup_fields) && is_array($popup_fields)) {
        foreach ($popup_fields as $field) {
          $field_data = [
            'popup_id' => $popup_id_new,
            'parent_key' => $field['parent_key'] ?? '',
            'fkey' => $field['fkey'] ?? '',
            'type' => $field['type'] ?? '',
            'settings' => $helper->rekeyCustomCodeIds((string) ($field['settings'] ?? '{}'), (int) $obj_id, (int) $popup_id_new),
            'order_index' => $field['order_index'] ?? 0,
            'created_date' => $now,
            'updated_date' => $now,
          ];
          $wpdb->insert("{$wpdb->prefix}ppsgen_popup_fields", $field_data);
        }
      }
    }
    return $popup_id_new;
  }
}
