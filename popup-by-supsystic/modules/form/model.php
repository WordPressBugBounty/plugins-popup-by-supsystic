<?php

if (!defined('ABSPATH')) {
  exit();
}

class FormModelPpsgen extends BaseModelPpsgen
{
  private $redirectUrl = null;

  public function installTables()
  {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $installer = $this->getFrame()->core('installer');
    if (!$installer->exist('ppsgen_forms')) {
      $tableName = $wpdb->prefix . 'ppsgen_forms';
      $sql = "CREATE TABLE $tableName (
        `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `name` VARCHAR(255) NOT NULL,
        `form_type` VARCHAR(255) NOT NULL DEFAULT 'submit',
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
    if (!$installer->exist('ppsgen_form_fields')) {
      $tableName = $wpdb->prefix . 'ppsgen_form_fields';
      $sql = "CREATE TABLE $tableName (
        `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `form_id` BIGINT(20) UNSIGNED NOT NULL,
        `cf_id` BIGINT(20) UNSIGNED NOT NULL,
        `fkey` VARCHAR(255) NOT NULL,
        `settings` TEXT NULL,
        `options` TEXT NULL,
        `order_index` INT(11) NOT NULL DEFAULT 0,
        `created_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        INDEX (`form_id`),
        INDEX (`cf_id`)
      ) $charset;";
      require_once ABSPATH . 'wp-admin/includes/upgrade.php';
      dbDelta($sql);
    }
    if (!$installer->exist('ppsgen_form_submits')) {
      $tableName = $wpdb->prefix . 'ppsgen_form_submits';
      $sql = "CREATE TABLE $tableName (
        `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `form_id` BIGINT(20) UNSIGNED NOT NULL,
        `wp_user_id` BIGINT(20) UNSIGNED DEFAULT NULL,
        `contact_id` BIGINT(20) UNSIGNED DEFAULT NULL,
        `ip` VARCHAR(255) DEFAULT NULL,
        `fields_values` TEXT NULL,
        `created_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        INDEX (`form_id`),
        INDEX (`wp_user_id`),
        INDEX (`contact_id`)
      ) $charset;";
      require_once ABSPATH . 'wp-admin/includes/upgrade.php';
      dbDelta($sql);
    }
    // CES 2.3.0: the popup a form was sent from (sales per popup, modules/eca/revenue.php); older sends keep 0
    if ($installer->exist('ppsgen_form_submits')) {
      $tableName = $wpdb->prefix . 'ppsgen_form_submits';
      if (!$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$tableName} LIKE %s", 'popup_id'))) {
        if ($wpdb->query("ALTER TABLE {$tableName} ADD COLUMN `popup_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0, ADD INDEX `popup_id` (`popup_id`)") !== false) {
          update_option('ppsgen_form_submits_popup_since', current_time('mysql'), false);
        }
      }
    }
  }

  public function getForms(array $args): array
  {
    global $wpdb;
    $defaults = [
      'page' => 1,
      'per_page' => 100,
      'order_by' => 'id',
      'order_dir' => 'ASC',
      'columns' => ['id', 'name', 'active', 'created_at', 'updated_at'],
      'filters' => [],
    ];
    $args = wp_parse_args($args, $defaults);
    $whereParts = ['1=1'];
    $params = [];
    if (!empty($args['filters']['id'])) {
      $whereParts[] = 'id = %d';
      $params[] = (int) $args['filters']['id'];
    }
    if (!empty($args['filters']['active'])) {
      $val = $args['filters']['active'] === 'x' ? 0 : 1;
      $whereParts[] = 'active = %d';
      $params[] = $val;
    }
    if (!empty($args['filters']['name'])) {
      $whereParts[] = 'name LIKE %s';
      $params[] = $args['filters']['name'];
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

    // The list (CES 2.3.0) also asks for settings: the form's kind
    $select = 'id, name, active, created_at, updated_at' . (in_array('settings', (array) $args['columns'], true) ? ', settings, form_type' : '');
    $sql = "
        SELECT {$select}
        FROM {$wpdb->prefix}ppsgen_forms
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
        FROM {$wpdb->prefix}ppsgen_forms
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

  public function getFormStatsSummaryByIds(array $formIds): array
  {
    global $wpdb;

    $formIds = array_values(array_filter(array_map('intval', $formIds)));
    if (empty($formIds)) {
      return [];
    }

    $summaries = [];
    foreach ($formIds as $formId) {
      $summaries[$formId] = [
        'form_view' => 0,
        'form_start' => 0,
        'submit_total' => 0,
        'submit_error' => 0,
        'submit_success' => 0,
        'ctr' => 0,
        'success_rate' => 0,
        'error_rate' => 0,
        'view_to_success_rate' => 0,
      ];
    }

    $placeholders = implode(',', array_fill(0, count($formIds), '%d'));
    $statNames = ['form_view', 'form_start', 'submit_total', 'submit_error', 'submit_success'];
    $statPlaceholders = implode(',', array_fill(0, count($statNames), '%s'));

    $sql = "
      SELECT mod_obj_id, option_name, option_value
      FROM {$wpdb->prefix}ppsgen_options
      WHERE mod_slug = 'form'
        AND option_group = 'stats'
        AND mod_obj_id IN ($placeholders)
        AND option_name IN ($statPlaceholders)
    ";
    $params = array_merge($formIds, $statNames);
    $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);

    foreach ($rows as $row) {
      $formId = (int) $row['mod_obj_id'];
      if (empty($summaries[$formId])) {
        continue;
      }
      $summaries[$formId][$row['option_name']] = (int) $this->_prepareValueFromStore($row['option_value']);
    }

    foreach ($summaries as $formId => $summary) {
      $views = (int) $summary['form_view'];
      $submits = (int) $summary['submit_total'];
      $success = (int) $summary['submit_success'];
      $errors = (int) $summary['submit_error'];

      $summaries[$formId]['ctr'] = $views > 0 ? round(($submits / $views) * 100, 2) : 0;
      $summaries[$formId]['success_rate'] = $submits > 0 ? round(($success / $submits) * 100, 2) : 0;
      $summaries[$formId]['error_rate'] = $submits > 0 ? round(($errors / $submits) * 100, 2) : 0;
      $summaries[$formId]['view_to_success_rate'] = $views > 0 ? round(($success / $views) * 100, 2) : 0;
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

  public function deleteForm($cf_id)
  {
    global $wpdb;
    if (!empty($cf_id)) {
      $wpdb->delete("{$wpdb->prefix}ppsgen_form_fields", ['form_id' => $cf_id]);
      $wpdb->delete("{$wpdb->prefix}ppsgen_form_submits", ['form_id' => $cf_id]);
      CesStatsPpsgen::delete('f', (int) $cf_id);
      return $wpdb->delete("{$wpdb->prefix}ppsgen_forms", ['id' => $cf_id]);
    }
    return false;
  }

  public function deleteFormSubmit($cf_id)
  {
    global $wpdb;
    if (!empty($cf_id)) {
      return $wpdb->delete("{$wpdb->prefix}ppsgen_form_submits", ['id' => $cf_id]);
    }
    return false;
  }

  public function resetFormStats($formId)
  {
    global $wpdb;

    $formId = (int) $formId;
    if (empty($formId)) {
      return false;
    }

    $wpdb->delete("{$wpdb->prefix}ppsgen_form_submits", ['form_id' => $formId], ['%d']);
    $wpdb->delete(
      "{$wpdb->prefix}ppsgen_options",
      [
        'mod_slug' => 'form',
        'mod_obj_id' => $formId,
        'option_group' => 'stats',
      ],
      ['%s', '%d', '%s'],
    );

    CesStatsPpsgen::reset('f', $formId);
    return true;
  }

  public function getFormById($cf_id)
  {
    global $wpdb;
    if (!empty($cf_id)) {
      return $wpdb->get_row("SELECT * FROM {$wpdb->prefix}ppsgen_forms WHERE " . $wpdb->prepare('id = %d', [$cf_id]), ARRAY_A);
    }
    return false;
  }

  public function editForm($data, $obj_id = 0)
  {
    global $wpdb;
    if (!empty($data)) {
      $cdata = !empty($data['form']) ? $data['form'] : [];
      $cdataDesign = !empty($data['form']['design']) ? $data['form']['design'] : [];
      $cdataSettings = !empty($data['form']['settings']) ? $data['form']['settings'] : [];
      $cdataFields = !empty($data['form']['fields']) ? $data['form']['fields'] : [];
      if (isset($cdataSettings['custom_css'])) {
        $cdataSettings['custom_css'] = $this->getFrame()->core('helper')->sanitizeCustomCssCode($cdataSettings['custom_css']);
      }
      if (isset($cdataSettings['custom_js'])) {
        $cdataSettings['custom_js'] = $this->getFrame()->core('helper')->sanitizeCustomJsCode($cdataSettings['custom_js']);
      }
      // CES 2.3.0: the AI's JavaScript draft is no input of the editor: a save without it keeps the stored one, until a
      // person inserts or deletes it (Custom JS › AI draft sends ai_js_draft_clear). The AI tools save it with the settings
      if (is_array($cdataSettings)) {
        $clearDraft = !empty($cdataSettings['ai_js_draft_clear']);
        unset($cdataSettings['ai_js_draft_clear']);
        if ($clearDraft) {
          unset($cdataSettings['ai_js_draft'], $cdataSettings['ai_js_draft_at']);
        } elseif (!array_key_exists('ai_js_draft', $cdataSettings) && !empty($obj_id)) {
          $draftRow = $wpdb->get_row($wpdb->prepare("SELECT settings FROM {$wpdb->prefix}ppsgen_forms WHERE id = %d", (int) $obj_id), ARRAY_A);
          $draftSettings = $draftRow ? $this->_prepareValueFromStore($draftRow['settings']) : [];
          if (is_array($draftSettings) && is_string($draftSettings['ai_js_draft'] ?? null) && trim($draftSettings['ai_js_draft']) !== '') {
            $cdataSettings['ai_js_draft'] = $draftSettings['ai_js_draft'];
            $cdataSettings['ai_js_draft_at'] = (string) ($draftSettings['ai_js_draft_at'] ?? '');
          }
        }
      }
      $cdataFormName = !empty($data['form']['name']) ? $data['form']['name'] : 'Form ' . current_time('mysql');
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
      $cdata['name'] = $cdataFormName;
      $cdata['updated_at'] = current_time('mysql');
      $formData = $cdata;
      if (!empty($cdata['addons'])) {
        unset($cdata['addons']);
      }
      $cdata['design'] = $this->_prepareValueToStore($cdataDesign, 'json');
      $cdata['settings'] = $this->_prepareValueToStore($cdataSettings, 'json');
      //$cdata['fields'] = $this->_prepareValueToStore($cdataFields, 'json');
      if (!empty($obj_id)) {
        $statsWas = CesStatsPpsgen::state('f', (int) $obj_id);
        $res = $wpdb->update("{$wpdb->prefix}ppsgen_forms", $cdata, ['id' => $obj_id]);
        // 0 rows = nothing changed (the same data saved again within the same second): saved, not an error; only
        // false is a database error
        if ($res !== false) {
          $res = $res ?: true;
          $this->saveFormFields($obj_id, $cdataFields);
          CesStatsPpsgen::markSaved('f', (int) $obj_id, $statsWas);
          $this->setStatus('success');
          $this->setMessage(__('Form is updated.', 'popup-by-supsystic'));
          $this->getFrame()->core('eventDispatcher')->doAction('form.edit.action.model.saved', $obj_id, $formData);
          do_action('ppsgen_form_saved', (int) $obj_id);
          return $res;
        } else {
          $this->setStatus('error');
          $this->setMessage(__('Error! Form is not updated.', 'popup-by-supsystic'));
          return false;
        }
      } else {
        $res = $wpdb->insert("{$wpdb->prefix}ppsgen_forms", $cdata);
        $cf_id = $wpdb->insert_id;
        if (!empty($cf_id)) {
          ppsgen_reset_new_object('form', (int) $cf_id);
          $this->saveFormFields($cf_id, $cdataFields);
          $this->setStatus('success');
          $this->setMessage(__('Form is added.', 'popup-by-supsystic'));
          $this->getFrame()->core('eventDispatcher')->doAction('form.edit.action.model.saved', $cf_id, $formData);
          do_action('ppsgen_form_saved', (int) $cf_id);
          return $cf_id;
        } else {
          $this->setStatus('error');
          $this->setMessage(__('Error! Form is not added.', 'popup-by-supsystic'));
          return false;
        }
      }
    }
  }

  public function changeFormFieldData($cf_id, $data)
  {
    if (!empty($cf_id) && !empty($data)) {
      global $wpdb;
      $fields = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_form_fields WHERE cf_id = %d", $cf_id), ARRAY_A);
      foreach ($fields as $field) {
        if (!empty($field)) {
          $field['settings'] = $this->_prepareValueFromStore($field['settings'], 'json');
          $field['settings']['field_type'] = $data['type'];
          $field['settings']['field_slug'] = $data['slug'];
          $field['settings'] = $this->_prepareValueToStore($field['settings'], 'json');
          $wpdb->update("{$wpdb->prefix}ppsgen_form_fields", ['settings' => $field['settings']], ['cf_id' => $cf_id, 'form_id' => $field['form_id']]);
        }
      }
      return true;
    }
    return false;
  }

  public function removeContactFieldFromForms($cf_id)
  {
    global $wpdb;
    $cf_id = (int) $cf_id;
    if (empty($cf_id)) {
      return false;
    }
    $wpdb->delete("{$wpdb->prefix}ppsgen_form_fields", ['cf_id' => $cf_id], ['%d']);
    return true;
  }

  public function getFormFields($cf_id, $context = 'merge')
  {
    if (!empty($cf_id)) {
      global $wpdb;
      $fields = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_form_fields WHERE form_id = %d ORDER BY order_index ASC", $cf_id), ARRAY_A);
      $fields = $this->prepareFormFields($fields, $context);
      return $fields;
    }
    return false;
  }

  public function hasUserSubmittedForm($formId, $userId)
  {
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_form_submits WHERE form_id = %d AND wp_user_id = %d", $formId, $userId));
  }

  public function hasIpSubmittedForm($formId, $ip)
  {
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_form_submits WHERE form_id = %d AND ip = %s", $formId, $ip));
  }

  public function prepareFormFields($fields, $context = 'merge')
  {
    if (!empty($fields)) {
      global $wpdb;
      foreach ($fields as $key => $field) {
        if (!empty($field['cf_id'])) {
          $origCf = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_contact_fields WHERE id = %d", $field['cf_id']), ARRAY_A);
          if (empty($origCf) || !is_array($origCf)) {
            if (!empty($field['settings'])) {
              $fields[$key]['settings'] = $this->_prepareValueFromStore($field['settings'], 'json');
            } else {
              $fields[$key]['settings'] = [];
            }
            $fields[$key]['options'] = !empty($field['options']) ? ppsgen_field_options($this->_prepareValueFromStore($field['options'], 'json')) : [];
            continue;
          }
          // CES 2.3.0: the wrapped options of older installs read as the plain map (saved plain with the form)
          $origOptions = !empty($origCf['options']) ? ppsgen_field_options($this->_prepareValueFromStore($origCf['options'], 'json')) : [];
          $fieldOptions = !empty($field['options']) ? ppsgen_field_options($this->_prepareValueFromStore($field['options'], 'json')) : [];
          if (!is_array($origOptions)) {
            $origOptions = [];
          }
          if (!is_array($fieldOptions)) {
            $fieldOptions = [];
          }
          $fields[$key]['options'] = $this->mergeFormFieldOptions($origOptions, $fieldOptions);
          if (!empty($field['settings'])) {
            $origCf['settings'] = !empty($origCf['settings']) ? $this->_prepareValueFromStore($origCf['settings'], 'json') : [];
            $field['settings'] = $this->_prepareValueFromStore($field['settings'], 'json');
            if (!is_array($origCf['settings'])) {
              $origCf['settings'] = [];
            }
            if (!is_array($field['settings'])) {
              $field['settings'] = [];
            }
            $allowedSettingsKeys = [
              'field_key',
              'field_type',
              'field_id',
              'order_index',
              'field_slug',
              'required',
              'col_mob',
              'col_tab',
              'col_pc',
              'show_mob',
              'show_tab',
              'show_pc',
              'class',
              'id',
              'label',
              'hide_label',
              'placeholder',
              'show_tooltip',
              'title',
              'text_align',
              'title_text',
              'html_description_text',
              'submit_text',
              'predefined_value',
              'min',
              'max',
              'include_ids',
              'exclude_ids',
              'multiple_select',
              'custom_select',
              'show_thumbnail_in_custom_select',
              'show_product_price',
              'source_parent_id',
              'source_include_children',
              'show_with_children',
              'show_name_hierarchically',
              'sort_by',
              'sort_order',
              'file_multiple',
              'file_min_size',
              'file_max_size',
              'file_max_qty',
              'file_formats',
              'file_dropbox',
              'icon_class',
              'icon_position',
            ];
            if ($context == 'merge') {
              $fields[$key]['settings'] = array_merge($origCf['settings'], $field['settings']);
            } else {
              $fields[$key]['settings'] = [];
              foreach ($allowedSettingsKeys as $sKey) {
                if (isset($field['settings'][$sKey])) {
                  $fields[$key]['settings'][$sKey] = $field['settings'][$sKey];
                } elseif (isset($origCf['settings'][$sKey])) {
                  $fields[$key]['settings'][$sKey] = $origCf['settings'][$sKey];
                }
              }
            }
          } else {
            $fields[$key]['settings'] = !empty($origCf['settings']) ? $this->_prepareValueFromStore($origCf['settings'], 'json') : [];
            if (!is_array($fields[$key]['settings'])) {
              $fields[$key]['settings'] = [];
            }
          }
        } else {
          if (!empty($field['settings'])) {
            $fields[$key]['settings'] = $this->_prepareValueFromStore($field['settings'], 'json');
            if (!is_array($fields[$key]['settings'])) {
              $fields[$key]['settings'] = [];
            }
          } else {
            $fields[$key]['settings'] = [];
          }
        }
      }
      return $fields;
    }
    return false;
  }

  protected function mergeFormFieldOptions($origOptions, $fieldOptions): array
  {
    $origOptions = is_array($origOptions) ? $origOptions : [];
    $fieldOptions = is_array($fieldOptions) ? $fieldOptions : [];

    if (empty($origOptions)) {
      return $fieldOptions;
    }

    $fieldOptionsByValue = [];
    foreach ($fieldOptions as $fieldOption) {
      if (!is_array($fieldOption) || !array_key_exists('value', $fieldOption)) {
        continue;
      }
      $fieldOptionsByValue[(string) $fieldOption['value']] = $fieldOption;
    }

    $preparedOptions = [];
    foreach ($origOptions as $origKey => $origOption) {
      if (!is_array($origOption) || !array_key_exists('value', $origOption)) {
        continue;
      }

      $valueKey = (string) $origOption['value'];
      $mergedOption = $origOption;

      if (isset($fieldOptionsByValue[$valueKey]) && is_array($fieldOptionsByValue[$valueKey])) {
        foreach ($fieldOptionsByValue[$valueKey] as $optionKey => $optionValue) {
          if ($optionKey === 'value') {
            continue;
          }
          $mergedOption[$optionKey] = $optionValue;
        }
      }

      $mergedOption['value'] = $origOption['value'];
      $preparedOptions[$origKey] = $mergedOption;
    }

    return $preparedOptions;
  }

  public function saveFormFields($cf_id, $fields)
  {
    if (!empty($cf_id) && !empty($fields)) {
      global $wpdb;
      $form_id = (int) $cf_id;
      $processedFkeys = [];

      foreach ($fields as $fkey => $field) {
        if (empty($field['field_key']) && empty($field['field_type']) && empty($field['field_id']) && empty($field['field_slug'])) {
          continue;
        }
        $fkey = sanitize_key($fkey);
        $processedFkeys[] = $fkey;
        $options = !empty($field['options']) ? $field['options'] : [];
        // Clean garbage option keys
        if (!empty($field['options'])) {
          unset($field['options']);
        }
        foreach ($field as $k => $v) {
          if (strpos($k, 'options[') === 0) {
            unset($field[$k]);
          }
        }
        // CES 2.3.0 (B211): a field that names its contact field by slug belongs to this site's field with that slug
        // (forms from templates could carry another site's id); the editor sets slug and id together
        if (!empty($field['field_slug'])) {
          $slugFieldId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_fields WHERE slug = %s LIMIT 1", (string) $field['field_slug']));
          if ($slugFieldId > 0 && (int) ($field['field_id'] ?? 0) !== $slugFieldId) {
            $field['field_id'] = (string) $slugFieldId;
          }
        }
        // If user change field type in original field and save Form at the same time
        if (!empty($field['field_type']) && !empty($field['field_id'])) {
          $currentOriginalFieldType = $wpdb->get_var($wpdb->prepare("SELECT field_type FROM {$wpdb->prefix}ppsgen_contact_fields WHERE id = %d", $field['field_id']));
          if ($currentOriginalFieldType != $field['field_type']) {
            $field['field_type'] = $currentOriginalFieldType;
          }
        }
        $settings = $field;
        if (!empty($field['field_type']) && $this->getFrame()->getModule('contact')->getSubmod('contact_field')->getModel()->isObjectFieldType((string) $field['field_type'])) {
          $settings = $this->getFrame()->getModule('contact')->getSubmod('contact_field')->getModel()->normalizeObjectFieldSettings((string) $field['field_type'], $settings);
        }
        $exists = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_form_fields WHERE form_id = %d AND fkey = %s", $form_id, $fkey));
        $data = [
          'form_id' => $form_id,
          'cf_id' => !empty($field['field_id']) ? $field['field_id'] : 0,
          'fkey' => $fkey,
          'settings' => $this->_prepareValueToStore($settings, 'json'),
          'options' => $this->_prepareValueToStore($options, 'json'),
          'order_index' => !empty($field['order_index']) ? $field['order_index'] : 0,
          'updated_date' => current_time('mysql'),
        ];
        if ($exists) {
          $wpdb->update("{$wpdb->prefix}ppsgen_form_fields", $data, ['form_id' => $form_id, 'fkey' => $fkey]);
        } else {
          $data['created_date'] = current_time('mysql');
          $wpdb->insert("{$wpdb->prefix}ppsgen_form_fields", $data);
        }
      }

      $existingFkeys = $wpdb->get_col($wpdb->prepare("SELECT fkey FROM {$wpdb->prefix}ppsgen_form_fields WHERE form_id = %d", $form_id));
      $toDeleteFkeys = array_diff($existingFkeys, $processedFkeys);
      foreach ($toDeleteFkeys as $fkeyToDelete) {
        $wpdb->delete(
          "{$wpdb->prefix}ppsgen_form_fields",
          [
            'form_id' => $form_id,
            'fkey' => sanitize_key($fkeyToDelete),
          ],
          ['%d', '%s'],
        );
      }
    }
    return false;
  }

  public function setRedirectUrl($url)
  {
    $this->redirectUrl = esc_url_raw($url);
  }

  public function getRedirectUrl()
  {
    return $this->redirectUrl;
  }

  public function getFormSettings($form_id)
  {
    global $wpdb;
    $res = $wpdb->get_var($wpdb->prepare("SELECT settings FROM {$wpdb->prefix}ppsgen_forms WHERE id = %d", $form_id));
    if (!empty($res)) {
      return $this->_prepareValueFromStore($res);
    }
    return false;
  }

  protected function getFormMailConfigId(array $formSettings): int
  {
    return !empty($formSettings['mail_config_id']) ? (int) $formSettings['mail_config_id'] : 0;
  }

  protected function sendFormEmail($to, $subject, $message, array $formSettings, $headers = '', array $attachments = []): bool
  {
    // CES 2.3.0: an email to the address a visitor typed (thank-you, confirmation, sign-up, reset) is limited, so a form
    // is never a relay: 3 to one address in 10 minutes, 10 such emails an hour from one IP. Emails to the site owner,
    // and anything sent from wp-admin or WP-Cron, are not counted
    if (!$this->visitorMailAllowed((string) $to, $formSettings)) {
      return false;
    }
    // Subjects take the same placeholders as the message ("New table request: [first_name]"), as plain text
    $subject = $this->replaceSubjectPlaceholders((string) $subject);
    // A form email never sends the raw [unsubscribe_url]: without its own link (above) the link is taken out
    require_once __DIR__ . '/unsubscribe.php';
    $message = FormUnsubscribePpsgen::strip((string) $message);
    $mailConfigId = $this->getFormMailConfigId($formSettings);
    $sent = $this->getFrame()->core('helper')->sendEmail($to, '', '', $subject, $message, $headers, $attachments, $mailConfigId);
    if ($sent) {
      $this->getFrame()->getModule('dashboard')->getModel()->consumeResolvedMailConfigLimit($mailConfigId);
    }
    return (bool) $sent;
  }

  protected function visitorMailAllowed(string $to, array $formSettings): bool
  {
    if ((is_admin() && !wp_doing_ajax()) || wp_doing_cron() || current_user_can('manage_options')) {
      return true;
    }
    $owner = array_map('strtolower', array_filter(array_map('trim', explode(',', (string) ($formSettings['send_admin_email'] ?? '')))));
    $to = strtolower(trim($to));
    if ($to === '' || in_array($to, $owner, true)) {
      return true;
    }
    $ip = function_exists('ppsgen_client_ip') ? ppsgen_client_ip() : (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $byIp = 'ppsgen_mail_ip_' . md5($ip);
    $byTo = 'ppsgen_mail_to_' . md5($to);
    $nIp = (int) get_transient($byIp);
    $nTo = (int) get_transient($byTo);
    if ($nIp >= 10 || $nTo >= 3) {
      return false;
    }
    set_transient($byIp, $nIp + 1, HOUR_IN_SECONDS);
    set_transient($byTo, $nTo + 1, 10 * MINUTE_IN_SECONDS);
    return true;
  }

  public function frontendFormSubmitSignup($form_id, $fields)
  {
    global $wpdb;
    $formSettings = $this->getFormSettings($form_id);
    if (!empty($formSettings)) {
      $user_login_key = !empty($formSettings['regform_user_login']) ? $formSettings['regform_user_login'] : 'user_login';
      $email_key = !empty($formSettings['regform_field_email']) ? $formSettings['regform_field_email'] : 'email';
      $password_key = !empty($formSettings['regform_field_password']) ? $formSettings['regform_field_password'] : 'password';
      $first_name_key = !empty($formSettings['regform_first_name']) ? $formSettings['regform_first_name'] : 'first_name';
      $last_name_key = !empty($formSettings['regform_last_name']) ? $formSettings['regform_last_name'] : 'last_name';
      $nick_name_key = !empty($formSettings['regform_nick_name']) ? $formSettings['regform_nick_name'] : 'nick_name';
      $display_name_key = !empty($formSettings['regform_display_name']) ? $formSettings['regform_display_name'] : 'display_name';
      $role = !empty($formSettings['regform_role']) ? $formSettings['regform_role'] : 'subscriber';
      $email = isset($fields[$email_key]) ? sanitize_email($fields[$email_key]) : '';
      $user_login = isset($fields[$user_login_key]) ? $fields[$user_login_key] : '';
      $password = isset($fields[$password_key]) ? $fields[$password_key] : '';
      $first_name = isset($fields[$first_name_key]) ? $fields[$first_name_key] : '';
      $last_name = isset($fields[$last_name_key]) ? $fields[$last_name_key] : '';
      $nick_name = isset($fields[$nick_name_key]) ? $fields[$nick_name_key] : '';
      $display_name = isset($fields[$display_name_key]) ? $fields[$display_name_key] : '';
      $redirectLink = !empty($formSettings['redirect_link']) ? esc_url_raw($formSettings['redirect_link']) : '';
      if (empty($email) || empty($password) || empty($user_login)) {
        $this->addError('submit', __('Error! Required registration fields are missing.', 'popup-by-supsystic'));
        return false;
      }
      if (!is_email($email)) {
        $this->addError('submit', __('Error! Invalid email address.', 'popup-by-supsystic'));
        return false;
      }
      if (username_exists($user_login)) {
        $this->addError('submit', __('Error! Username already exists.', 'popup-by-supsystic'));
        return false;
      }
      if (email_exists($email)) {
        $this->addError('submit', __('Error! Email already registered.', 'popup-by-supsystic'));
        return false;
      }
      $user_id = wp_create_user($user_login, $password, $email);
      if (is_wp_error($user_id)) {
        $this->addError('submit', __('Error! Could not create user: ', 'popup-by-supsystic') . $user_id->get_error_message());
        return false;
      }
      wp_update_user([
        'ID' => $user_id,
        'first_name' => $first_name,
        'last_name' => $last_name,
        'nickname' => $nick_name,
        'display_name' => $display_name ?: $user_login,
        'role' => $role,
      ]);
      $contact_id = 0;
      if (!empty($formSettings['contact_handle_signup'])) {
        $data['fields'] = $fields;
        $data['user_id'] = $user_id;
        $data['tag_ids'] = !empty($formSettings['specific_tags']) ? $formSettings['specific_tags'] : [];
        $contact_id = $this->getFrame()->getModule('contact')->getModel()->createContactBySubmit($data);
        $this->addContactToFormLists($formSettings, (int) $contact_id);
      }
      if (!empty($formSettings['send_admin'])) {
        $sendToEmail = !empty($formSettings['send_admin_email']) ? $formSettings['send_admin_email'] : '';
        if (!empty($sendToEmail)) {
          $standard_subject = __('Successful registration on the site', 'popup-by-supsystic');
          $standard_template = __('You have new registered user on the site: [email]', 'popup-by-supsystic');
          $html_template = !empty($formSettings['html_send_admin_text']) ? $this->getFrame()->core('helper')->wpKses($formSettings['html_send_admin_text']) : '';
          $message = !empty($html_template) ? $html_template : $standard_template;
          $message = $this->replaceEmailPlaceholders($message, $fields);
          $subject = !empty($formSettings['send_admin_subject']) ? $formSettings['send_admin_subject'] : '';
          $subject = !empty($subject) ? $subject : $standard_subject;
          $template_id = !empty($formSettings['template_id']) ? $formSettings['template_id'] : 0;
          if (!empty($template_id) && !empty($this->getFrame()->getModule('eca'))) {
            $message = $this->getFrame()->getModule('eca')->getView()->renderTemplateById($template_id, $message);
          }
          $sendRes = $this->sendFormEmail($sendToEmail, $subject, $message, $formSettings);
        }
      }
      if (!empty($formSettings['send_contact'])) {
        $standard_subject = __('Successful registration on the site', 'popup-by-supsystic');
        $standard_template = __('You have just been successfully registered on the site.', 'popup-by-supsystic');
        $html_template = !empty($formSettings['html_send_contact_text']) ? $this->getFrame()->core('helper')->wpKses($formSettings['html_send_contact_text']) : '';
        $message = !empty($html_template) ? $html_template : $standard_template;
        $message = $this->replaceEmailPlaceholders($message, $fields);
        $subject = !empty($formSettings['send_contact_subject']) ? $formSettings['send_contact_subject'] : '';
        $subject = !empty($subject) ? $subject : $standard_subject;
        $template_id = !empty($formSettings['template_id']) ? $formSettings['template_id'] : 0;
        if (!empty($template_id) && !empty($this->getFrame()->getModule('eca'))) {
          $message = $this->getFrame()->getModule('eca')->getView()->renderTemplateById($template_id, $message);
        }
        $sendRes = $this->sendFormEmail($email, $subject, $message, $formSettings);
      }
      $this->setRedirectUrl($redirectLink);
      if (!empty($fields[$password_key])) {
        unset($fields[$password_key]);
      }
      $submit_id = $this->saveFormSubmit($form_id, $fields, $user_id, $contact_id);
      return true;
    }
    return false;
  }

  public function frontendFormSubmitLogin($form_id, $fields)
  {
    global $wpdb;
    $formSettings = $this->getFormSettings($form_id);
    if (!empty($formSettings)) {
      $emailKey = !empty($formSettings['logform_field_email']) ? $formSettings['logform_field_email'] : 'email';
      $passwordKey = !empty($formSettings['logform_field_password']) ? $formSettings['logform_field_password'] : 'password';
      $email = isset($fields[$emailKey]) ? sanitize_email($fields[$emailKey]) : '';
      $password = isset($fields[$passwordKey]) ? $fields[$passwordKey] : '';
      $redirectLink = !empty($formSettings['redirect_link']) ? esc_url_raw($formSettings['redirect_link']) : '';
      if (empty($email) || empty($password)) {
        $this->addError('submit', __('Error! Login Form Fields is not recognized in Data.', 'popup-by-supsystic'));
        return false;
      }
      // CES 2.3.0: a few wrong tries for this email from one visitor, then a pause (others sign in meanwhile)
      $ip = function_exists('ppsgen_client_ip') ? ppsgen_client_ip() : (string) ($_SERVER['REMOTE_ADDR'] ?? '');
      $triesKey = 'ppsgen_login_' . md5($ip . '|' . strtolower($email));
      $tries = (int) get_transient($triesKey);
      if ($tries >= 10) {
        $this->addError('submit', __('Too many tries. Please wait a few minutes and try again.', 'popup-by-supsystic'));
        return false;
      }
      $user = get_user_by('email', $email);
      if (!$user) {
        set_transient($triesKey, $tries + 1, 15 * MINUTE_IN_SECONDS);
        $this->addError('submit', __('Error! We did not find this email and password combination.', 'popup-by-supsystic'));
        return false;
      }
      // the WordPress sign-in itself: its checks (two-factor, lockout and limit-login plugins) have their say
      $signed = wp_signon(['user_login' => $user->user_login, 'user_password' => (string) $password, 'remember' => false], is_ssl());
      if (is_wp_error($signed)) {
        set_transient($triesKey, $tries + 1, 15 * MINUTE_IN_SECONDS);
        $wrong = in_array($signed->get_error_code(), ['incorrect_password', 'invalid_username', 'invalid_email', 'empty_password'], true);
        $this->addError('submit', $wrong ? __('Error! We did not find this email and password combination.', 'popup-by-supsystic') : wp_strip_all_tags($signed->get_error_message()));
        return false;
      }
      delete_transient($triesKey);
      $submit_id = $this->saveFormSubmit($form_id, [$emailKey => $email], $signed->ID, 0);
      wp_set_current_user($signed->ID);
      $this->setRedirectUrl($redirectLink);
      return true;
    }
    return false;
  }

  public function frontendFormSubmitResetPassword($form_id, $fields)
  {
    global $wpdb;
    $formSettings = $this->getFormSettings($form_id);
    if (!empty($formSettings)) {
      $emailKey = !empty($formSettings['resform_field_email']) ? $formSettings['resform_field_email'] : 'email';
      $email = isset($fields[$emailKey]) ? sanitize_email($fields[$emailKey]) : '';
      $redirectLink = !empty($formSettings['redirect_link']) ? esc_url_raw($formSettings['redirect_link']) : '';
      if (empty($email)) {
        $this->addError('submit', __('Error! Email field is required.', 'popup-by-supsystic'));
        return false;
      }
      $user = get_user_by('email', $email);
      if (!$user) {
        $this->addError('submit', __('Error! No user found with this email.', 'popup-by-supsystic'));
        return false;
      }
      $resetKey = get_password_reset_key($user);
      if (is_wp_error($resetKey)) {
        $this->addError('submit', __('Error! Failed to generate reset key.', 'popup-by-supsystic'));
        return false;
      }
      if (!empty($formSettings['send_admin'])) {
        $sendToEmail = !empty($formSettings['send_admin_email']) ? $formSettings['send_admin_email'] : '';
        if (!empty($sendToEmail)) {
          $standard_subject = __('Password Reset Requested for a User Account', 'popup-by-supsystic');
          $standard_template = __('This is to inform you that a password reset request was submitted on your site for the following user: [email]', 'popup-by-supsystic');
          $html_template = !empty($formSettings['html_send_admin_text']) ? $this->getFrame()->core('helper')->wpKses($formSettings['html_send_admin_text']) : '';
          $message = !empty($html_template) ? $html_template : $standard_template;
          $message = str_replace('[email]', $email, $message);
          $message = str_replace('[website_name]', get_bloginfo('name'), $message);
          $subject = !empty($formSettings['send_admin_subject']) ? $formSettings['send_admin_subject'] : '';
          $subject = !empty($subject) ? $subject : $standard_subject;
          $template_id = !empty($formSettings['template_id']) ? $formSettings['template_id'] : 0;
          if (!empty($template_id) && !empty($this->getFrame()->getModule('eca'))) {
            $message = $this->getFrame()->getModule('eca')->getView()->renderTemplateById($template_id, $message);
          }
          $sendRes = $this->sendFormEmail($sendToEmail, $subject, $message, $formSettings);
        }
      }
      $resetUrl = network_site_url("wp-login.php?action=rp&key=$resetKey&login=" . rawurlencode($user->user_login), 'login');
      $standard_subject = __('Password Reset Request', 'popup-by-supsystic');
      // translators: %s - Reset Password Link
      $standard_template = sprintf(__('To reset your password, click the following link: %s', 'popup-by-supsystic'), $resetUrl);
      $html_template = !empty($formSettings['html_send_contact_text']) ? $this->getFrame()->core('helper')->wpKses($formSettings['html_send_contact_text']) : '';
      $message = !empty($html_template) ? $html_template : $standard_template;
      $message = $this->replaceEmailPlaceholders($message, $fields);
      $message = str_replace('[reset_password_link]', $resetUrl, $message);
      $subject = !empty($formSettings['send_contact_subject']) ? $formSettings['send_contact_subject'] : '';
      $subject = !empty($subject) ? $subject : $standard_subject;
      $template_id = !empty($formSettings['template_id']) ? $formSettings['template_id'] : 0;
      if (!empty($template_id) && !empty($this->getFrame()->getModule('eca'))) {
        $message = $this->getFrame()->getModule('eca')->getView()->renderTemplateById($template_id, $message);
      }
      $sendRes = $this->sendFormEmail($email, $subject, $message, $formSettings);
      if (!empty($redirectLink)) {
        $this->setRedirectUrl($redirectLink);
      }
      $submit_id = $this->saveFormSubmit($form_id, $fields, 0, 0);
      return true;
    }
    return false;
  }

  public function frontendFormSubmitLogout($form_id)
  {
    global $wpdb;
    $formSettings = $this->getFormSettings($form_id);
    if (!empty($formSettings)) {
      $redirectLink = !empty($formSettings['redirect_link']) ? esc_url_raw($formSettings['redirect_link']) : '';
      wp_logout();
      $this->setRedirectUrl($redirectLink);
      return true;
    }
    return false;
  }

  public function frontendFormSubmitSimpleSubmit($form_id, $fields)
  {
    global $wpdb;
    $formSettings = $this->getFormSettings($form_id);
    if (empty($formSettings)) {
      $this->addError('submit', __('Error! Form settings not found.', 'popup-by-supsystic'));
      return false;
    }
    $redirectLink = !empty($formSettings['redirect_link']) ? esc_url_raw($formSettings['redirect_link']) : '';
    $user_id = null;
    if (is_user_logged_in()) {
      $current_user = wp_get_current_user();
      $user_id = $current_user->ID;
    }
    $submit_id = $this->saveFormSubmit($form_id, $fields, $user_id, 0);
    if ($submit_id === false) {
      $this->addError('submit', __('Error! Could not save form submission.', 'popup-by-supsystic'));
      return false;
    }
    if (!empty($formSettings['send_admin']) && !empty($formSettings['send_admin_email'])) {
      $standard_subject = __('New form submission', 'popup-by-supsystic');
      $standard_template = __('New form submission from: [email]', 'popup-by-supsystic');
      $html_template = !empty($formSettings['html_send_admin_text']) ? $this->getFrame()->core('helper')->wpKses($formSettings['html_send_admin_text']) : '';
      $message = !empty($html_template) ? $html_template : $standard_template;
      $message = $this->replaceEmailPlaceholders($message, $fields);
      $subject = !empty($formSettings['send_admin_subject']) ? $formSettings['send_admin_subject'] : $standard_subject;
      $template_id = !empty($formSettings['template_id']) ? $formSettings['template_id'] : 0;
      if (!empty($template_id) && !empty($this->getFrame()->getModule('eca'))) {
        $message = $this->getFrame()->getModule('eca')->getView()->renderTemplateById($template_id, $message);
      }
      $this->sendFormEmail($formSettings['send_admin_email'], $subject, $message, $formSettings);
    }
    $emailFieldKey = !empty($formSettings['send_contact_email_field']) ? $formSettings['send_contact_email_field'] : 'email';
    $email = isset($fields[$emailFieldKey]) ? sanitize_email($fields[$emailFieldKey]) : '';
    if (!empty($formSettings['send_contact']) && !empty($email)) {
      $standard_subject = __('Form submission confirmed', 'popup-by-supsystic');
      $standard_template = __('Thank you for submitting the form on [website_name].', 'popup-by-supsystic');
      $html_template = !empty($formSettings['html_send_contact_text']) ? $this->getFrame()->core('helper')->wpKses($formSettings['html_send_contact_text']) : '';
      $message = !empty($html_template) ? $html_template : $standard_template;
      $message = $this->replaceEmailPlaceholders($message, $fields);
      $subject = !empty($formSettings['send_contact_subject']) ? $formSettings['send_contact_subject'] : $standard_subject;
      $template_id = !empty($formSettings['template_id']) ? $formSettings['template_id'] : 0;
      if (!empty($template_id) && !empty($this->getFrame()->getModule('eca'))) {
        $message = $this->getFrame()->getModule('eca')->getView()->renderTemplateById($template_id, $message);
      }
      $this->sendFormEmail($email, $subject, $message, $formSettings);
    }
    $this->setRedirectUrl($redirectLink);
    return true;
  }

  public function frontendFormSubmitCreateContact($form_id, $fields)
  {
    global $wpdb;
    $formSettings = $this->getFormSettings($form_id);
    if (empty($formSettings)) {
      $this->addError('submit', __('Error! Form settings not found.', 'popup-by-supsystic'));
      return false;
    }
    $email_key = !empty($formSettings['form_logic_email_field']) ? $formSettings['form_logic_email_field'] : 'email';
    $email = isset($fields[$email_key]) ? sanitize_email($fields[$email_key]) : '';
    $redirectLink = !empty($formSettings['redirect_link']) ? esc_url_raw($formSettings['redirect_link']) : '';
    $form_logic = !empty($formSettings['form_logic']) ? $formSettings['form_logic'] : 'add_submit';
    // Double opt-in: the contact is saved now, its form tags are added once the email is confirmed
    $contact_email_confirmation = !empty($formSettings['contact_email_confirmation']);
    $form_tag_ids = !empty($formSettings['specific_tags']) && is_array($formSettings['specific_tags']) ? $formSettings['specific_tags'] : [];
    $unverified_submit_id = 0;
    $identify_contact_fields = [$email_key];

    // CES 2.3.0: a form whose email is optional (or that has none, e.g. Callback) may be sent with a phone only;
    // the phone is who they are then. A form with a required email works as before.
    $contactModel = $this->getContactModel();
    $rawEmail = isset($fields[$email_key]) && is_scalar($fields[$email_key]) ? trim((string) $fields[$email_key]) : '';
    $phone = isset($fields['phone']) && is_scalar($fields['phone']) ? (string) $fields['phone'] : '';
    $hasPhone = method_exists($contactModel, 'getContactIdByPhone') && ContactModelPpsgen::normalizePhone($phone) !== '';
    if ($rawEmail === '' && $hasPhone && !$this->formRequiresEmail((int) $form_id, $email_key)) {
      return $this->frontendFormSubmitNoEmail((int) $form_id, $fields, $formSettings, $email_key, $phone, $redirectLink);
    }

    if (empty($email) || !is_email($email)) {
      $this->addError('submit', __('Error! Invalid or missing email address.', 'popup-by-supsystic'));
      return false;
    }
    $current_user = is_user_logged_in() ? wp_get_current_user() : null;
    $user_id = $current_user ? (int) $current_user->ID : 0;
    $is_same_email = $current_user && strtolower($email) === strtolower(sanitize_email($current_user->user_email));

    // A contact who came without an email before (same phone) takes this one, or is merged into its contact — only
    // when the email is proven (the signed-in owner of it now, or its confirmation link later): a phone is no secret
    $adoptPhone = '';
    if ($hasPhone) {
      if ($user_id && $is_same_email) {
        $contactModel->adoptNoEmailContact($email, $phone);
      } else {
        $adoptPhone = $phone;
      }
    }

    $contact_data = [
      'fields' => $fields,
      'tag_ids' => !empty($formSettings['specific_tags']) ? $formSettings['specific_tags'] : [],
      'verified' => 0,
      'user_id' => 0,
    ];

    $auto_verify = false;
    if ($user_id && $is_same_email) {
      $auto_verify = true;
      $contact_data['verified'] = 1;
      $contact_data['user_id'] = $user_id;
    } else {
      $contact_data['verified'] = 0;
      $contact_data['user_id'] = 0;
    }

    $defer_tags = $contact_email_confirmation && !$auto_verify;
    $contact_ids = $this->getContactModel()->getContactIdsByFields($identify_contact_fields, $fields);

    $user_id = $is_same_email ? $user_id : 0;

    // If contact found
    if (!empty($contact_ids)) {
      $contact_id = $contact_ids[0];
      $contact_info = $this->getContactModel()->getContactById($contact_id);
      // Confirmed earlier: their tags apply now; only changes to their details still need the link
      $already_confirmed = !empty($contact_info['verified']);
      if ($already_confirmed) {
        $defer_tags = false;
      }
      if (!empty($form_tag_ids) && !$defer_tags) {
        $this->getContactModel()
          ->addContactTags($formSettings['specific_tags'], (int) $contact_id, 'form_submit');
      }
      // If updates fields of found contact
      if ($form_logic == 'change_contact_field') {
        // If updates fields of found contact and user is verified
        if ($auto_verify) {
          $update_fields = !empty($formSettings['form_logic_update_fields']) ? $formSettings['form_logic_update_fields'] : array_keys($fields);
          $filtered_fields = array_intersect_key($fields, array_flip($update_fields));
          if (!empty($filtered_fields)) {
            $this->getContactModel()
              ->saveContactFieldValues([
                  'fields' => $filtered_fields,
                  'contact_id' => $contact_id,
                  'user_id' => $user_id,
                  'form_id' => $form_id,
                  'initiator' => 'form_submit',
                ]);
          }
          $this->saveFormSubmit($form_id, $fields, $user_id, $contact_id);
        } else {
          // If updates fields of found contact and user is unverified
          $fields['unverified_submit'] = '1';
          $unverified_submit_id = $this->saveFormSubmit($form_id, $fields, 0, $contact_id);
        }
      }
      // If adding only submit to Form/Contact
      if ($form_logic == 'add_submit') {
        // If adding only submit to Form/Contact and user is verified
        if ($auto_verify) {
          $this->saveFormSubmit($form_id, $fields, $user_id, $contact_id);
        } else {
          // If adding only submit to Form/Contact and user is unverified
          $fields['unverified_submit'] = '1';
          $unverified_submit_id = $this->saveFormSubmit($form_id, $fields, 0, $contact_id);
        }
      }
    }

    // If contact not found
    if (empty($contact_ids)) {
      // If update contact fields but contact not found, creating new contact
      if ($form_logic == 'change_contact_field') {
        // If user is verified create new contact
        if ($auto_verify) {
          $contact_data['fields'] = $fields;
          $contact_data['user_id'] = $user_id;
          $contact_data['verified'] = 1;
          $contact_data['tag_ids'] = !empty($formSettings['specific_tags']) ? $formSettings['specific_tags'] : [];
          $contact_id = $this->getContactModel()->createContactBySubmit($contact_data);
          $this->saveFormSubmit($form_id, $fields, $user_id, $contact_id);
        } else {
          // If user is unverified create new contact with verify = 0 and submit with unverified_submit = 1
          $contact_data['fields'] = $fields;
          $contact_data['user_id'] = $user_id;
          $contact_data['verified'] = 0;
          $contact_data['tag_ids'] = $defer_tags ? [] : $form_tag_ids;
          $contact_id = $this->getContactModel()->createContactBySubmit($contact_data);
          // If create new contact and user is unverified, adding submit with flag unverified_submit = 1
          $fields['unverified_submit'] = '1';
          $unverified_submit_id = $this->saveFormSubmit($form_id, $fields, 0, $contact_id);
        }
      }
      // If create new submit to form/contact if contact not created
      if ($form_logic == 'add_submit') {
        // Create new contact if user is verified
        if ($auto_verify) {
          $contact_data['fields'] = $fields;
          $contact_data['user_id'] = $user_id;
          $contact_data['verified'] = 1;
          $contact_data['tag_ids'] = !empty($formSettings['specific_tags']) ? $formSettings['specific_tags'] : [];
          $contact_id = $this->getContactModel()->createContactBySubmit($contact_data);
          $this->saveFormSubmit($form_id, $fields, $user_id, $contact_id);
        } else {
          // If user is unverfied create new contact/submit with unverified flags
          $contact_data['fields'] = $fields;
          $contact_data['user_id'] = $user_id;
          $contact_data['verified'] = 0;
          $contact_data['tag_ids'] = $defer_tags ? [] : $form_tag_ids;
          $contact_id = $this->getContactModel()->createContactBySubmit($contact_data);
          // If user is unverfied create new submit with unverified flag
          $fields['unverified_submit'] = '1';
          $unverified_submit_id = $this->saveFormSubmit($form_id, $fields, 0, $contact_id);
        }
      }
    }

    // CES 2.3.0 "Add to list": the form's manual lists, by the same rule as its tags (now, or after the email is
    // confirmed when double opt-in waits for it)
    if (!$defer_tags && !empty($contact_id)) {
      $this->addContactToFormLists($formSettings, (int) $contact_id);
    }

    // CES 2.3.0 re-booking (a form with rebook_confirm_fields, e.g. the Book appointments play): an existing contact
    // who sends new values for those fields gets "Confirm your new time"; only the link changes their contact
    // (the public form never does), and the automation waiting for that date moves
    $rebookPending = false;
    $rebookSlugs = array_values(array_filter(array_map('sanitize_key', (array) ($formSettings['rebook_confirm_fields'] ?? []))));
    if (!empty($rebookSlugs) && !empty($contact_ids) && !$auto_verify && !empty($contact_id) && !empty($unverified_submit_id)) {
      $rebook = array_intersect_key($fields, array_flip($rebookSlugs));
      if (!empty($rebook) && $this->rebookChangesContact((int) $contact_id, $rebook)) {
        $this->sendContactEmailConfirmation([
          'email' => $email,
          'form_id' => $form_id,
          'submit_id' => $unverified_submit_id,
          'contact_id' => $contact_id,
          'fields' => $fields,
          'update_fields' => $rebook,
          'tag_ids' => $form_tag_ids,
          'list_ids' => $this->formListIds($formSettings),
          'rebook' => 1,
          'contact_email_confirmation_subject' => $formSettings['rebook_confirm_subject'] ?? __('Confirm your new time', 'popup-by-supsystic'),
          'html_contact_email_confirmation_text' => $formSettings['html_rebook_confirm_text'] ?? '',
          'template_id' => !empty($formSettings['template_id']) ? $formSettings['template_id'] : 0,
        ]);
        $rebookPending = true;
      }
    }

    // Double opt-in: one confirmation email, whatever the form does with the contact
    if (!$rebookPending && $contact_email_confirmation && !$auto_verify && !empty($unverified_submit_id) && !empty($contact_id) && !(!empty($already_confirmed) && $form_logic == 'add_submit')) {
      $update_fields = [];
      if ($form_logic == 'change_contact_field') {
        $update_fields = !empty($formSettings['form_logic_update_fields']) ? $formSettings['form_logic_update_fields'] : array_keys($fields);
        $update_fields = array_intersect_key($fields, array_flip($update_fields));
        unset($update_fields['unverified_submit']);
      }
      $this->sendContactEmailConfirmation([
        'email' => $email,
        'form_id' => $form_id,
        'submit_id' => $unverified_submit_id,
        'contact_id' => $contact_id,
        'fields' => $fields,
        'update_fields' => $update_fields,
        'tag_ids' => $form_tag_ids,
        'list_ids' => $this->formListIds($formSettings),
        'adopt_phone' => $adoptPhone,
        'contact_email_confirmation_subject' => $formSettings['contact_email_confirmation_subject'] ?? '',
        'html_contact_email_confirmation_text' => $formSettings['html_contact_email_confirmation_text'] ?? '',
        'template_id' => !empty($formSettings['template_id']) ? $formSettings['template_id'] : 0,
      ]);
    }

    // Admin email notice
    $this->sendCreateContactAdminNotice($formSettings, $fields);

    // Contact email notice (not while a re-booking waits for its confirmation: that email is the one they get)
    // if ($auto_verify) {
    if (!$rebookPending && !empty($formSettings['send_contact']) && !empty($email)) {
      $subject = !empty($formSettings['send_contact_subject']) ? $formSettings['send_contact_subject'] : __('Thank you for your submission', 'popup-by-supsystic');
      $message = !empty($formSettings['html_send_contact_text']) ? $this->getFrame()->core('helper')->wpKses($formSettings['html_send_contact_text']) : __('Your form has been successfully submitted.', 'popup-by-supsystic');
      $message = $this->replaceEmailPlaceholders($message, $fields, !empty($contact_id) ? (int) $contact_id : 0);
      $template_id = !empty($formSettings['template_id']) ? $formSettings['template_id'] : 0;
      if (!empty($template_id) && !empty($this->getFrame()->getModule('eca'))) {
        $message = $this->getFrame()->getModule('eca')->getView()->renderTemplateById($template_id, $message);
      }
      // CES 2.3.0: the form's own Unsubscribe link for this contact (forms with contact_unsubscribe), else none
      require_once __DIR__ . '/unsubscribe.php';
      $message = FormUnsubscribePpsgen::fill((string) $message, (int) $form_id, !empty($contact_id) ? (int) $contact_id : 0, (string) $email, $formSettings);
      $this->sendFormEmail($email, $subject, $message, $formSettings);
    }
    // }

    // Form Redirect after Success Submit
    $this->setRedirectUrl($redirectLink);
    return true;
  }

  protected function sendCreateContactAdminNotice(array $formSettings, array $fields): void
  {
    if (!empty($formSettings['send_admin']) && !empty($formSettings['send_admin_email'])) {
      $subject = !empty($formSettings['send_admin_subject']) ? $formSettings['send_admin_subject'] : __('New contact form submission', 'popup-by-supsystic');
      $message = !empty($formSettings['html_send_admin_text']) ? $this->getFrame()->core('helper')->wpKses($formSettings['html_send_admin_text']) : __('New contact form submission: [email]', 'popup-by-supsystic');
      $message = $this->replaceEmailPlaceholders($message, $fields);
      $template_id = !empty($formSettings['template_id']) ? $formSettings['template_id'] : 0;
      if (!empty($template_id) && !empty($this->getFrame()->getModule('eca'))) {
        $message = $this->getFrame()->getModule('eca')->getView()->renderTemplateById($template_id, $message);
      }
      $this->sendFormEmail($formSettings['send_admin_email'], $subject, $message, $formSettings);
    }
  }

  // Is the email a required field of this form? (no email field = not required)
  protected function formRequiresEmail(int $formId, string $emailKey): bool
  {
    foreach ((array) $this->getFormFields($formId, 'merge') as $field) {
      $settings = is_array($field['settings'] ?? null) ? $field['settings'] : [];
      if ((string) ($settings['field_slug'] ?? '') === $emailKey) {
        return !empty($settings['required']);
      }
    }
    return false;
  }

  /**
   * CES 2.3.0: a "create contact" form sent with a phone and no email. The contact with this phone (any of them, the
   * oldest) gets the form's tags; with none, a new contact is made with the "no-email" tag. The submission is kept,
   * the admin is told, and nothing is emailed to the visitor (no address). Their details are not changed by the
   * public form, as for a contact with an email that has not confirmed it.
   */
  protected function frontendFormSubmitNoEmail(int $formId, array $fields, array $formSettings, string $emailKey, string $phone, string $redirectLink): bool
  {
    $contactModel = $this->getContactModel();
    $tagIds = !empty($formSettings['specific_tags']) && is_array($formSettings['specific_tags']) ? $formSettings['specific_tags'] : [];
    $contactFields = $fields;
    unset($contactFields[$emailKey], $contactFields['unverified_submit']);
    $contactId = (int) $contactModel->getContactIdByPhone($phone);
    if ($contactId > 0) {
      if (!empty($tagIds)) {
        $contactModel->addContactTags($tagIds, $contactId, 'form_submit');
      }
    } else {
      $contactId = (int) $contactModel->createContactBySubmit(['fields' => $contactFields, 'tag_ids' => $tagIds, 'verified' => 0, 'user_id' => 0, 'form_id' => $formId]);
      if ($contactId <= 0) {
        $this->addError('submit', __('Error! The form could not be saved. Please try again.', 'popup-by-supsystic'));
        return false;
      }
    }
    $contactModel->syncNoEmailTag($contactId);
    $this->addContactToFormLists($formSettings, $contactId);
    $this->saveFormSubmit($formId, $fields, 0, $contactId);
    $this->sendCreateContactAdminNotice($formSettings, $fields);
    $this->setRedirectUrl($redirectLink);
    return true;
  }

  //=====================================
  //  CES 2.3.0 form webhooks (Free): after a successful send, the answers go to a URL as JSON in the background
  //  (WP-Cron), tried again after 5 and 30 minutes when the URL does not answer 2xx; the last result shows in the form
  //=====================================

  const WEBHOOK_HOOK = 'ppsgen_form_webhook';
  const WEBHOOK_RETRY = [300, 1800];

  public function queueFormWebhook($formId, array $fields, string $formType = ''): void
  {
    $formId = (int) $formId;
    $settings = (array) $this->getFormSettings($formId);
    $url = trim((string) ($settings['webhook_url'] ?? ''));
    if (empty($settings['webhook_on']) || $url === '') {
      return;
    }
    global $wpdb;
    $email = sanitize_email((string) ($fields[$settings['form_logic_email_field'] ?? 'email'] ?? ''));
    $contactId = 0;
    $contact = $this->getContactModel();
    if ($email !== '' && method_exists($contact, 'getContactIdByEmail')) {
      $contactId = (int) $contact->getContactIdByEmail($email);
    }
    if (!$contactId && method_exists($contact, 'getContactIdByPhone') && !empty($fields['phone'])) {
      $contactId = (int) $contact->getContactIdByPhone((string) $fields['phone']);
    }
    $payload = [
      'event' => 'form_submit',
      'form' => ['id' => $formId, 'name' => (string) $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}ppsgen_forms WHERE id = %d", $formId)), 'type' => $formType],
      'fields' => ppsgen_webhook_clean_fields($fields),
      'contact_id' => $contactId,
      'page_url' => esc_url_raw((string) wp_get_referer()),
      'site' => home_url('/'),
      'sent_at' => gmdate('c'),
    ];
    $key = 'ppsgen_wh_' . wp_generate_password(12, false, false);
    set_transient($key, ['form_id' => $formId, 'url' => $url, 'secret' => (string) ($settings['webhook_secret'] ?? ''), 'payload' => $payload], 2 * DAY_IN_SECONDS);
    wp_schedule_single_event(time(), self::WEBHOOK_HOOK, [$key, 0]);
    if (function_exists('spawn_cron')) {
      spawn_cron();
    }
  }

  /** WP-Cron: one try of a queued form webhook (ppsgen_run_form_webhook, registered by pps.php without the frame) */
  public function runFormWebhook($key, $attempt = 0): void
  {
    ppsgen_run_form_webhook((string) $key, (int) $attempt);
  }

  public function getAllFormsList($asList = false, $asCol = false)
  {
    global $wpdb;
    $rows = $wpdb->get_results("SELECT id, name FROM {$wpdb->prefix}ppsgen_forms WHERE 1 = 1", ARRAY_A);
    if ($asList) {
      return array_column($rows, 'name', 'id');
    } elseif ($asCol) {
      return array_column($rows, 'id');
    }
    return $rows;
  }

  /** CES 2.3.0 (PRO) partial entries: the tag of contacts who typed an email and did not send yet */
  const PARTIAL_TAG = 'form-partial';

  /**
   * A partly filled form (PRO, "Save partly filled forms"): one Submits row per visitor (its token), shown with a
   * "Partial" badge and updated as they type; a valid email makes the contact with the tag "form-partial" (an
   * automation can start on it). The real send removes the row and the tag (closePartialSubmit).
   */
  public function savePartialSubmit(int $formId, array $data, string $token): bool
  {
    global $wpdb;
    $settings = (array) $this->getFormSettings($formId);
    $allowed = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT cf.slug, cf.field_type FROM {$wpdb->prefix}ppsgen_form_fields ff JOIN {$wpdb->prefix}ppsgen_contact_fields cf ON cf.id = ff.cf_id WHERE ff.form_id = %d", $formId), ARRAY_A) as $f) {
      if (!in_array((string) $f['field_type'], ['password', 'file', 'captcha', 'submit', 'button', 'recaptcha'], true) && (string) $f['slug'] !== '') {
        $allowed[(string) $f['slug']] = true;
      }
    }
    $values = [];
    foreach ($data as $key => $value) {
      $key = (string) $key;
      if (!isset($allowed[$key])) {
        continue;
      }
      if (is_array($value)) {
        $value = array_values(array_filter(array_map(static function ($v) {
          return is_scalar($v) ? mb_substr(sanitize_text_field((string) $v), 0, 200) : '';
        }, $value), 'strlen'));
        if ($value) {
          $values[$key] = $value;
        }
      } elseif (is_scalar($value) && trim((string) $value) !== '') {
        $values[$key] = mb_substr(sanitize_textarea_field((string) $value), 0, 2000);
      }
    }
    if (!$values) {
      return false;
    }
    $emailKey = (string) ($settings['form_logic_email_field'] ?? 'email');
    $email = sanitize_email((string) ($values[$emailKey] ?? ($values['email'] ?? '')));
    $contactId = 0;
    // the contact and its "form-partial" tag (an automation may start on it) only past the site's spam check
    if (is_email($email) && $this->partialContactAllowed()) {
      $contact = $this->getContactModel();
      $contactId = (int) $contact->getContactIdByEmail($email);
      if (!$contactId) {
        $cf = array_intersect_key($values, ['email' => 1, 'first_name' => 1, 'last_name' => 1, 'phone' => 1]);
        $cf['email'] = $email;
        $contactId = (int) $contact->createContactBySubmit(['fields' => $cf, 'tag_ids' => [], 'verified' => 0, 'initiator' => 'form_partial']);
      }
      if ($contactId) {
        $tagId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_tags WHERE slug = %s", self::PARTIAL_TAG));
        if (!$tagId) {
          $now = current_time('mysql');
          $wpdb->insert("{$wpdb->prefix}ppsgen_contact_tags", ['slug' => self::PARTIAL_TAG, 'order_index' => 0, 'created_at' => $now, 'updated_at' => $now]);
          $tagId = (int) $wpdb->insert_id;
        }
        $has = (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$wpdb->prefix}ppsgen_contact_to_tags WHERE contact_id = %d AND tag_id = %d", $contactId, $tagId));
        if ($tagId && !$has && method_exists($contact, 'addContactTags')) {
          $contact->addContactTags([$tagId], $contactId, 'form_partial');
        }
      }
    }
    $values['partial_submit'] = '1';
    $values['partial_token'] = $token;
    $row = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_form_submits WHERE form_id = %d AND fields_values LIKE %s ORDER BY id DESC LIMIT 1", $formId, '%' . $wpdb->esc_like('"partial_token":"' . $token . '"') . '%'));
    if ($row) {
      return false !== $wpdb->update("{$wpdb->prefix}ppsgen_form_submits", ['fields_values' => (string) wp_json_encode($values), 'contact_id' => $contactId ?: null, 'created_date' => current_time('mysql')], ['id' => $row]);
    }
    return false !== $wpdb->insert("{$wpdb->prefix}ppsgen_form_submits", ['form_id' => $formId, 'wp_user_id' => get_current_user_id() ?: null, 'contact_id' => $contactId ?: null, 'ip' => $this->getFrame()->core('request')->getServerVar('REMOTE_ADDR'), 'fields_values' => (string) wp_json_encode($values), 'created_date' => current_time('mysql')]);
  }

  /**
   * May a partly filled form make a contact (or give one the "form-partial" tag)? A captcha cannot be checked on a
   * partial save (its token is single-use), so with a captcha on the site only signed-in visitors do; the real send makes
   * the contact. Without one, a few an hour from one IP address.
   */
  protected function partialContactAllowed(): bool
  {
    if (is_user_logged_in()) {
      return true;
    }
    if (!class_exists('CesCaptchaPpsgen') && is_file(PPSGEN_PLUGIN_DIR . 'core/Captcha.php')) {
      require_once PPSGEN_PLUGIN_DIR . 'core/Captcha.php';
    }
    if (class_exists('CesCaptchaPpsgen')) {
      $s = CesCaptchaPpsgen::settings();
      if (!in_array($s['type'], ['none', 'honeypot'], true) && CesCaptchaPpsgen::ready($s)) {
        return false;
      }
    }
    $key = 'ppsgen_ptc_' . md5(function_exists('ppsgen_client_ip') ? ppsgen_client_ip() : (string) $this->getFrame()->core('request')->getServerVar('REMOTE_ADDR'));
    $n = (int) get_transient($key);
    if ($n >= 5) {
      return false;
    }
    set_transient($key, $n + 1, HOUR_IN_SECONDS);
    return true;
  }

  /** The form was sent: its partial row goes, and the "form-partial" tag of that email */
  public function closePartialSubmit(int $formId, string $token, string $email = ''): void
  {
    global $wpdb;
    if ($token !== '') {
      $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}ppsgen_form_submits WHERE form_id = %d AND fields_values LIKE %s", $formId, '%' . $wpdb->esc_like('"partial_token":"' . $token . '"') . '%'));
    }
    $email = sanitize_email($email);
    if (is_email($email)) {
      $contactId = (int) $this->getContactModel()->getContactIdByEmail($email);
      $tagId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_tags WHERE slug = %s", self::PARTIAL_TAG));
      if ($contactId && $tagId) {
        $wpdb->delete("{$wpdb->prefix}ppsgen_contact_to_tags", ['contact_id' => $contactId, 'tag_id' => $tagId]);
      }
    }
  }

  /**
   * CES 2.3.0: may this browser be remembered as the contact (smart tags, "Who sees it")? Only when the send proves it:
   * the contact was made by this very request, or the signed-in user is the contact (its user or its email). Typing
   * someone's email or phone into a form proves nothing; their confirmation link and email clicks still remember them.
   */
  protected function sendProvesContact(int $contactId): bool
  {
    global $wpdb;
    if ($contactId <= 0) {
      return false;
    }
    $row = $wpdb->get_row($wpdb->prepare("SELECT created_at, wp_user_id FROM {$wpdb->prefix}ppsgen_contacts WHERE id = %d", $contactId), ARRAY_A);
    if (!$row) {
      return false;
    }
    $start = isset($_SERVER['REQUEST_TIME']) ? (int) $_SERVER['REQUEST_TIME'] : time();
    if ((string) $row['created_at'] >= wp_date('Y-m-d H:i:s', $start)) {
      return true;
    }
    if (!is_user_logged_in()) {
      return false;
    }
    $user = wp_get_current_user();
    if ((int) $row['wp_user_id'] > 0 && (int) $row['wp_user_id'] === (int) $user->ID) {
      return true;
    }
    $email = (string) $wpdb->get_var($wpdb->prepare("SELECT v.value FROM {$wpdb->prefix}ppsgen_contact_field_values v JOIN {$wpdb->prefix}ppsgen_contact_fields f ON f.id = v.field_id WHERE v.contact_id = %d AND f.slug = 'email' LIMIT 1", $contactId));
    return $email !== '' && strtolower($email) === strtolower((string) $user->user_email);
  }

  public function saveFormSubmit($form_id, $fields, $wp_user_id = null, $contact_id = null)
  {
    global $wpdb;
    $ip = $this->getFrame()->core('request')->getServerVar('REMOTE_ADDR');
    $fields_values = !empty($fields) ? $this->_prepareValueToStore($fields, 'json') : null;
    if ($fields_values === false) {
      return false;
    }
    $result = $wpdb->insert(
      "{$wpdb->prefix}ppsgen_form_submits",
      [
        'form_id' => $form_id,
        'wp_user_id' => $wp_user_id,
        'contact_id' => $contact_id,
        'ip' => $ip,
        'fields_values' => $fields_values,
        'created_date' => current_time('mysql'),
      ],
      ['%d', '%d', '%d', '%s', '%s', '%s'],
    );
    // CES 2.4.0: the visitor's country, for the stats by country (the new row's id stays what callers read)
    if ($result !== false && function_exists('ppsgen_stats_set_country')) {
      $newId = (int) $wpdb->insert_id;
      ppsgen_stats_set_country('ppsgen_form_submits', $newId);
      $wpdb->insert_id = $newId;
    }
    // The browser that submitted is now a known contact for "Who sees it" — only when the send proves it is them
    if ($result !== false && !empty($contact_id) && function_exists('ppsgen_remember_visitor') && $this->sendProvesContact((int) $contact_id)) {
      ppsgen_remember_visitor((int) $contact_id);
    }
    return $result !== false ? $wpdb->insert_id : false;
  }

  public function frontendFormSubmit($form_id, $fields, $form_type)
  {
    if ($form_type == 'submit') {
      $res = $this->frontendFormSubmitSimpleSubmit($form_id, $fields);
    }
    if ($form_type == 'create_contact') {
      $res = $this->frontendFormSubmitCreateContact($form_id, $fields);
    }
    if ($form_type == 'login') {
      $res = $this->frontendFormSubmitLogin($form_id, $fields);
    }
    if ($form_type == 'logout') {
      $res = $this->frontendFormSubmitLogout($form_id);
    }
    if ($form_type == 'reset_password') {
      $res = $this->frontendFormSubmitResetPassword($form_id, $fields);
    }
    if ($form_type == 'signup') {
      $res = $this->frontendFormSubmitSignup($form_id, $fields);
    }
    return $res;
  }

  public function getFormType($form_id)
  {
    global $wpdb;
    return $wpdb->get_var($wpdb->prepare("SELECT form_type FROM {$wpdb->prefix}ppsgen_forms WHERE id = %d", $form_id));
  }

  /** Forms without a Captcha field (Settings › Forms "Add the Captcha field to all forms"; a logout form needs none) */
  public function formsWithoutCaptcha(): array
  {
    global $wpdb;
    $p = $wpdb->prefix;
    return array_map('intval', (array) $wpdb->get_col("SELECT f.id FROM {$p}ppsgen_forms f WHERE (f.form_type IS NULL OR f.form_type <> 'logout') AND NOT EXISTS (SELECT 1 FROM {$p}ppsgen_form_fields ff WHERE ff.form_id = f.id AND ff.settings LIKE '%\"field_type\":\"captcha\"%')"));
  }

  /**
   * Adds the Captcha field right before the Submit button of every form that has none (only when the owner presses
   * the button; nothing else of the forms changes, the fields after it move one place down). Returns how many.
   */
  public function addCaptchaToForms(): int
  {
    global $wpdb;
    $table = $wpdb->prefix . 'ppsgen_form_fields';
    $done = 0;
    foreach ($this->formsWithoutCaptcha() as $formId) {
      $rows = $wpdb->get_results($wpdb->prepare("SELECT id, settings, order_index FROM {$table} WHERE form_id = %d ORDER BY order_index ASC, id ASC", $formId), ARRAY_A);
      $at = 0;
      foreach ($rows as $row) {
        $s = json_decode((string) $row['settings'], true);
        if (is_array($s) && ($s['field_type'] ?? '') === 'submit') {
          $at = (int) $row['order_index'];
          break;
        }
      }
      if (!$at) {
        $at = count($rows) ? (int) end($rows)['order_index'] + 1 : 1;
      }
      $wpdb->query($wpdb->prepare("UPDATE {$table} SET order_index = order_index + 1 WHERE form_id = %d AND order_index >= %d", $formId, $at));
      do {
        $key = strtolower(wp_generate_password(11, false, false));
      } while ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE form_id = %d AND fkey = %s", $formId, $key)));
      $settings = [
        'field_key' => $key, 'field_type' => 'captcha', 'field_id' => '0', 'order_index' => (string) $at, 'field_slug' => '', 'required' => '0',
        'col_mob' => '12', 'col_tab' => '12', 'col_pc' => '12', 'show_mob' => '1', 'show_tab' => '1', 'show_pc' => '1',
        'class' => '', 'id' => '', 'captcha_align' => 'center',
      ];
      $ok = $wpdb->insert($table, ['form_id' => $formId, 'cf_id' => 0, 'fkey' => $key, 'settings' => wp_json_encode($settings), 'options' => '[]', 'order_index' => $at, 'created_date' => current_time('mysql'), 'updated_date' => current_time('mysql')]);
      if ($ok) {
        $done++;
      }
    }
    return $done;
  }

  public function statsAddSubmitError($form_id)
  {
    return $this->statsAdd((int) $form_id, 'submit_error', ['fails' => 1]);
  }

  public function statsAddSubmit($form_id)
  {
    return $this->statsAdd((int) $form_id, 'submit_total', ['tries' => 1]);
  }

  public function statsAddSubmitSuccess($form_id)
  {
    $this->keepPopupOfSend((int) $form_id);
    $ago = CesStatsPpsgen::ago($this->getFrame()->core('request')->getVar('ppsgen_ago', 'post'));
    return $this->statsAdd((int) $form_id, 'submit_success', [
      'sends' => 1,
      'conv' => 1,
      'actors' => CesStatsPpsgen::isNew('f', (int) $form_id, $ago) ? 1 : 0,
    ], ['did' => CesStatsPpsgen::gap($ago)]);
  }

  /** The form is seen: on a page, or in a popup that was shown. $ago = seconds since this browser's previous view of it */
  public function statsAddView($form_id, ?int $ago = null)
  {
    return $this->statsAdd((int) $form_id, 'form_view', [
      'views' => 1,
      'people' => CesStatsPpsgen::isNew('f', (int) $form_id, $ago) ? 1 : 0,
    ], ['seen' => CesStatsPpsgen::gap($ago)]);
  }

  /** CES 2.3.2: a visitor started filling in the form (on a page, or in any popup) */
  public function statsAddStart(int $formId): void
  {
    global $wpdb;
    if ($formId > 0 && $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_forms WHERE id = %d", $formId))) {
      $this->statsAdd($formId, 'form_start', ['starts' => 1]);
    }
  }

  /** CES 2.3.2: started and left without sending; $field = the last field touched, one of the form's own; $popupId = in a popup */
  public function statsAddLeave(int $formId, string $field, int $popupId = 0): void
  {
    foreach ((array) $this->getFormFields($formId, 'merge') as $row) {
      $settings = is_array($row['settings']) ? $row['settings'] : $this->_prepareValueFromStore($row['settings'], 'json');
      if ((string) ($settings['field_slug'] ?? '') === $field) {
        $popup = $popupId ? $this->getFrame()->getModule('popup') : null;
        if ($this->statsAdd($formId, 'form_left', ['closes' => 1], ['field' => $field]) && $popup && in_array($formId, $popup->getModel()->getPopupFormIds($popupId), true)) {
          CesStatsPpsgen::left($popupId, $field);
        }
        return;
      }
    }
  }

  /** One event of a form: its all-time counter, and the day with its page, device, source and country */
  protected function statsAdd(int $formId, string $counter, array $inc, array $context = []): bool
  {
    if (!CesStatsPpsgen::counts() || !apply_filters('ppsgen_count_form_view', true, $formId)) {
      return false;
    }
    CesStatsPpsgen::record('f', $formId, $inc, $context + CesStatsPpsgen::context());
    return CesStatsPpsgen::bump('form', $formId, $counter);
  }

  /**
   * The popup a form was just sent from, kept on its entry (sales and new contacts per popup). The free form controller
   * does it itself; CES PRO saves its entries on its own, without the popup (up to 2.3.1).
   */
  protected function keepPopupOfSend(int $formId): void
  {
    $popupId = absint($this->getFrame()->core('request')->getVar('ppsgen_popup_id', 'post'));
    if (!$popupId || !defined('PPSGEN_PRO_VERSION')) {
      return;
    }
    global $wpdb;
    $suppress = $wpdb->suppress_errors(true);
    $row = $wpdb->get_row($wpdb->prepare(
      "SELECT id, popup_id, created_date FROM {$wpdb->prefix}ppsgen_form_submits WHERE form_id = %d AND ip = %s ORDER BY id DESC LIMIT 1",
      $formId,
      (string) $this->getFrame()->core('request')->getServerVar('REMOTE_ADDR')
    ), ARRAY_A);
    if ($row && !(int) $row['popup_id'] && strtotime((string) $row['created_date']) > current_time('timestamp') - MINUTE_IN_SECONDS
      && $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $popupId))) {
      $wpdb->update("{$wpdb->prefix}ppsgen_form_submits", ['popup_id' => $popupId], ['id' => (int) $row['id']], ['%d'], ['%d']);
    }
    $wpdb->suppress_errors($suppress);
  }

  public function formIsEnabled($form_id)
  {
    global $wpdb;
    return $wpdb->get_var($wpdb->prepare("SELECT active FROM {$wpdb->prefix}ppsgen_forms WHERE active = 1 AND id = %d", $form_id));
  }

  /** Entries on one page of a form's Submissions */
  const SUBMITS_PAGE = 20;

  /** The page of entries getFormSubmits() gives while the Submissions are drawn (also by CES PRO's own view) */
  protected static $submitsPage = null;

  public function getFormSubmits($form_id)
  {
    global $wpdb;
    if (is_array(self::$submitsPage)) {
      return self::$submitsPage;
    }
    return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_form_submits WHERE form_id = %d", $form_id), ARRAY_A);
  }

  /** Draws something with only these entries of the form */
  public function withSubmits(array $rows, callable $draw)
  {
    self::$submitsPage = $rows;
    try {
      return $draw();
    } finally {
      self::$submitsPage = null;
    }
  }

  /**
   * CES 2.3.2: a form's entries, the newest first. $filter: s (all, ok = confirmed, wait, contact), d (7, 30, all days),
   * q (a search in the answers, the number, the IP, the date). $page 0 = all that match. ['rows', 'total', 'page', 'pages']
   */
  public function findFormSubmits(int $formId, array $filter, int $page = 1): array
  {
    global $wpdb;
    $table = $wpdb->prefix . 'ppsgen_form_submits';
    $where = $wpdb->prepare('form_id = %d', $formId);
    $waits = $wpdb->prepare('fields_values LIKE %s', '%' . $wpdb->esc_like('"unverified_submit":"1"') . '%');
    $status = (string) ($filter['s'] ?? 'all');
    if ($status === 'ok') {
      $where .= " AND (fields_values IS NULL OR NOT ({$waits}))";
    } elseif ($status === 'wait') {
      $where .= " AND {$waits}";
    } elseif ($status === 'contact') {
      $where .= " AND contact_id IN (SELECT id FROM {$wpdb->prefix}ppsgen_contacts)";
    }
    if (in_array((string) ($filter['d'] ?? 'all'), ['7', '30'], true)) {
      $where .= $wpdb->prepare(' AND created_date >= %s', current_datetime()->modify('-' . (int) $filter['d'] . ' day')->format('Y-m-d H:i:s'));
    }
    $term = trim((string) ($filter['q'] ?? ''));
    if ($term !== '') {
      // the answers are kept as JSON: quotes and backslashes are escaped there, other letters in some rows
      $find = [];
      foreach (array_unique([substr((string) wp_json_encode($term, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1), substr((string) wp_json_encode($term), 1, -1)]) as $text) {
        $find[] = $wpdb->prepare('fields_values LIKE %s', '%' . $wpdb->esc_like($text) . '%');
      }
      $find[] = $wpdb->prepare('ip LIKE %s OR created_date LIKE %s', $wpdb->esc_like($term) . '%', $wpdb->esc_like($term) . '%');
      if (ctype_digit($term)) {
        $find[] = $wpdb->prepare('id = %d OR contact_id = %d', $term, $term);
      }
      $where .= ' AND (' . implode(' OR ', $find) . ')';
    }
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- every value above is prepared
    $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE {$where}");
    $pages = max(1, (int) ceil($total / self::SUBMITS_PAGE));
    $limit = '';
    if ($page > 0) {
      $page = min($page, $pages);
      $limit = ' LIMIT ' . self::SUBMITS_PAGE . ' OFFSET ' . ($page - 1) * self::SUBMITS_PAGE;
    }
    $rows = (array) $wpdb->get_results("SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC{$limit}", ARRAY_A);
    // phpcs:enable
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
  }

  /** The entries that match as a CSV file: the same columns as the list, then every field of the form */
  public function formSubmitsCsv(int $formId, array $filter): string
  {
    global $wpdb;
    $rows = $this->findFormSubmits($formId, $filter, 0)['rows'];
    // the names of the files people sent (CES PRO)
    $files = [];
    $table = $wpdb->prefix . 'ppsgen_files';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
      foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT f.submit_id, f.name, k.slug FROM {$table} f INNER JOIN {$wpdb->prefix}ppsgen_contact_fields k ON k.id = f.field_id WHERE f.form_id = %d", $formId), ARRAY_A) as $f) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $files[(int) $f['submit_id']][(string) $f['slug']][] = (string) $f['name'];
      }
    }
    // the country by the address: the GeoLite database of CES PRO, else the one in the free plugin
    $helper = $this->getFrame()->core('helper');
    $keys = [];
    $lines = [];
    foreach ($rows as $row) {
      $fields = $this->_prepareValueFromStore((string) $row['fields_values']);
      $fields = is_array($fields) ? $fields : [];
      foreach ($files[(int) $row['id']] ?? [] as $slug => $names) {
        $fields[$slug] = implode(', ', $names);
      }
      foreach ($fields as $key => $value) {
        if ((string) $key === '' || preg_match('/^(unverified_submit|partial_submit|partial_token|g-recaptcha.*|_.*)$/i', (string) $key)) {
          unset($fields[$key]);
          continue;
        }
        $keys[(string) $key] = true;
        if (is_array($value)) {
          $fields[$key] = implode(', ', array_filter(array_map(static function ($v) {
            return is_scalar($v) ? (string) $v : (string) wp_json_encode($v, JSON_UNESCAPED_UNICODE);
          }, $value), 'strlen'));
        }
      }
      $lines[] = [[$row['id'], $row['created_date'], $row['ip'], $row['contact_id'], $row['wp_user_id'], strpos((string) $row['fields_values'], '"unverified_submit":"1"') === false ? '1' : '0', $helper->getGeoLiteLocationLabelByIp((string) $row['ip'])], $fields];
    }
    $keys = array_map('strval', array_keys($keys));
    $cell = static function ($value): string {
      $value = (string) $value;
      // a spreadsheet must not run a value as a formula
      return '"' . str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value) . '"';
    };
    $out = [implode(';', array_map($cell, array_merge(['submit_id', 'date', 'ip', 'contact_id', 'wp_user_id', 'confirmed', 'country'], $keys)))];
    foreach ($lines as [$meta, $fields]) {
      foreach ($keys as $key) {
        $meta[] = $fields[$key] ?? '';
      }
      $out[] = implode(';', array_map($cell, $meta));
    }
    return "\xEF\xBB\xBF" . implode("\r\n", $out);
  }

  public function getContactFormSubmits($contact_id)
  {
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_form_submits WHERE contact_id = %d", $contact_id), ARRAY_A);
  }

  protected function getTrendBuckets(string $groupBy, int $range): array
  {
    $buckets = [];
    $today = current_time('timestamp');
    if ($groupBy === 'month') {
      for ($i = $range - 1; $i >= 0; $i--) {
        $ts = strtotime("-{$i} month", $today);
        $key = wp_date('Y-m-01', $ts);
        $buckets[$key] = [
          'label' => wp_date('M Y', $ts),
          'submits' => 0,
          'unique_contacts' => 0,
        ];
      }
      return $buckets;
    }
    if ($groupBy === 'week') {
      $monday = strtotime('monday this week', $today);
      for ($i = $range - 1; $i >= 0; $i--) {
        $ts = strtotime('-' . $i . ' week', $monday);
        $key = wp_date('Y-m-d', $ts);
        $buckets[$key] = [
          'label' => wp_date('d M', $ts),
          'submits' => 0,
          'unique_contacts' => 0,
        ];
      }
      return $buckets;
    }
    for ($i = $range - 1; $i >= 0; $i--) {
      $ts = strtotime("-{$i} day", $today);
      $key = wp_date('Y-m-d', $ts);
      $buckets[$key] = [
        'label' => wp_date('d M', $ts),
        'submits' => 0,
        'unique_contacts' => 0,
      ];
    }
    return $buckets;
  }

  public function getFormSubmitTrend(int $form_id, string $groupBy = 'day', int $range = 30): array
  {
    global $wpdb;
    $form_id = (int) $form_id;
    if (empty($form_id)) {
      return [];
    }
    $groupBy = in_array($groupBy, ['day', 'week', 'month'], true) ? $groupBy : 'day';
    $range = in_array($range, [7, 30, 90, 365], true) ? $range : 30;
    $buckets = $this->getTrendBuckets($groupBy, $groupBy === 'month' ? min(12, max(3, (int) ceil($range / 30))) : ($groupBy === 'week' ? min(16, max(4, (int) ceil($range / 7))) : $range));
    $keys = array_keys($buckets);
    $dateFrom = reset($keys);

    if ($groupBy === 'month') {
      $bucketSql = "DATE_FORMAT(created_date, '%Y-%m-01')";
    } elseif ($groupBy === 'week') {
      $bucketSql = "DATE_SUB(DATE(created_date), INTERVAL WEEKDAY(created_date) DAY)";
    } else {
      $bucketSql = 'DATE(created_date)';
    }

    $rows = $wpdb->get_results(
      $wpdb->prepare(
        "SELECT 
          {$bucketSql} AS bucket_key,
          COUNT(*) AS submits,
          COUNT(DISTINCT CASE 
            WHEN contact_id IS NOT NULL AND contact_id > 0 THEN CONCAT('c:', contact_id)
            WHEN wp_user_id IS NOT NULL AND wp_user_id > 0 THEN CONCAT('u:', wp_user_id)
            ELSE CONCAT('ip:', ip)
          END) AS unique_contacts
        FROM {$wpdb->prefix}ppsgen_form_submits
        WHERE form_id = %d AND created_date >= %s
        GROUP BY bucket_key
        ORDER BY bucket_key ASC",
        $form_id,
        $dateFrom . ' 00:00:00',
      ),
      ARRAY_A,
    );

    foreach ($rows as $row) {
      $bucketKey = (string) ($row['bucket_key'] ?? '');
      if (!isset($buckets[$bucketKey])) {
        continue;
      }
      $buckets[$bucketKey]['submits'] = (int) $row['submits'];
      $buckets[$bucketKey]['unique_contacts'] = (int) $row['unique_contacts'];
    }

    return array_values($buckets);
  }

  // Play review "Send me a test enquiry": the form's real owner alert and thank-you email, with sample answers,
  // sent to the site owner. Nothing is saved: no contact, no submission, no tags, no automation.
  public function sendTestEnquiryEmails(int $formId, string $to): array
  {
    $formSettings = $this->getFormSettings($formId);
    if (empty($formSettings) || !is_email($to)) {
      return ['ok' => false, 'message' => __('The form or your email address was not found.', 'popup-by-supsystic')];
    }
    $sample = ['email' => $to, 'first_name' => __('Alex', 'popup-by-supsystic'), 'last_name' => __('Sample', 'popup-by-supsystic'), 'phone' => '555 0100'];
    foreach ((array) $this->getFormFields($formId) as $field) {
      $slug = (string) ($field['field_slug'] ?? $field['slug'] ?? '');
      if ($slug !== '' && !isset($sample[$slug])) {
        $sample[$slug] = __('This is a test enquiry sent from the play review.', 'popup-by-supsystic');
      }
    }
    $render = function (string $html, string $fallback) use ($formSettings, $sample) {
      $message = $html !== '' ? $this->getFrame()->core('helper')->wpKses($html) : $fallback;
      $message = $this->replaceEmailPlaceholders($message, $sample);
      $templateId = !empty($formSettings['template_id']) ? $formSettings['template_id'] : 0;
      if (!empty($templateId) && $this->getFrame()->getModule('eca')) {
        $message = $this->getFrame()->getModule('eca')->getView()->renderTemplateById($templateId, $message);
      }
      return $message;
    };
    $sent = [];
    if (!empty($formSettings['send_admin']) && !empty($formSettings['send_admin_email'])) {
      $subject = '[' . __('Test', 'popup-by-supsystic') . '] ' . (!empty($formSettings['send_admin_subject']) ? $formSettings['send_admin_subject'] : __('New form submission', 'popup-by-supsystic'));
      if ($this->sendFormEmail($formSettings['send_admin_email'], $subject, $render((string) ($formSettings['html_send_admin_text'] ?? ''), __('New form submission from: [email]', 'popup-by-supsystic')), $formSettings)) {
        $sent[] = sprintf(__('the new enquiry alert to %s', 'popup-by-supsystic'), $formSettings['send_admin_email']);
      }
    }
    if (!empty($formSettings['send_contact'])) {
      $subject = '[' . __('Test', 'popup-by-supsystic') . '] ' . (!empty($formSettings['send_contact_subject']) ? $formSettings['send_contact_subject'] : __('Thank you for your submission', 'popup-by-supsystic'));
      if ($this->sendFormEmail($to, $subject, $render((string) ($formSettings['html_send_contact_text'] ?? ''), __('Your form has been successfully submitted.', 'popup-by-supsystic')), $formSettings)) {
        $sent[] = sprintf(__('the thank-you email to %s', 'popup-by-supsystic'), $to);
      }
    }
    if (empty($sent)) {
      return ['ok' => false, 'message' => __('Nothing was sent. This form sends no emails, or sending failed: check Settings › Email sending.', 'popup-by-supsystic')];
    }
    return ['ok' => true, 'message' => sprintf(__('Sent %s. Check your inbox (and spam folder).', 'popup-by-supsystic'), implode(__(' and ', 'popup-by-supsystic'), $sent))];
  }

  // Front-end submits are read through RequestPpsgen::getVar(), which turns line breaks into spaces. A textarea field
  // with line breaks is cleaned with sanitize_textarea_field() instead, from the same posted value (same slashes as
  // before). Values without a line break and every other field type stay exactly as getVar() gave them.
  public function keepTextareaLineBreaks($formId, $data)
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller has checked the form nonce
    if (!is_array($data) || empty($_POST['ppsgen_form']) || !is_array($_POST['ppsgen_form'])) {
      return $data;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- sanitized below per field
    $raw = $_POST['ppsgen_form'];
    foreach ($this->getFormFields((int) $formId, 'merge') ?: [] as $field) {
      $settings = !empty($field['settings']) && is_array($field['settings']) ? $field['settings'] : [];
      $slug = (string) ($settings['field_slug'] ?? '');
      if (($settings['field_type'] ?? '') !== 'textarea' || $slug === '' || !isset($data[$slug], $raw[$slug]) || !is_string($raw[$slug])) {
        continue;
      }
      if (preg_match("/[\r\n]/", $raw[$slug])) {
        $data[$slug] = sanitize_textarea_field($raw[$slug]);
      }
    }
    return $data;
  }

  public function replaceEmailPlaceholders($message, $fields, int $contactId = 0)
  {
    // Kept for the subject of the email being built (see sendFormEmail)
    $this->emailPlaceholderFields = is_array($fields) ? $fields : [];
    $this->emailPlaceholderContactId = $contactId;
    $this->emailPlaceholderSaved = null;
    foreach ($fields as $key => $value) {
      $value = $this->emailPlaceholderValue($value);
      if ($value === null) {
        continue;
      }
      // A multi-line answer (textarea) keeps its lines in the HTML email; one-line values are unchanged
      $message = str_replace("[$key]", nl2br(esc_html($value)), $message);
    }
    $message = str_replace('[website_name]', esc_html(get_bloginfo('name')), $message);
    // The site's address, for links and buttons in form emails ("back to the shop")
    $message = str_replace('[website_url]', esc_url(home_url('/')), $message);
    // CES 2.3.0: {{contact.slug|fallback}}, as in automation emails (the Plays greeting "Hi {{contact.first_name|there}},")
    $message = $this->fillContactMergeTags((string) $message, false);
    return $message;
  }

  /** The contact the email being built is for (0 = not known): {{contact.*}} also reads its saved values */
  protected $emailPlaceholderContactId = 0;
  protected $emailPlaceholderSaved = null;

  /**
   * CES 2.3.0: {{contact.slug|fallback}} in a form email: what they typed in this form, else what their contact
   * already has, else the fallback (else nothing). A tag is never sent as it is. Inside a link address the
   * filled-in address is checked as a URL. $plain: for the subject (text, no HTML).
   */
  protected function fillContactMergeTags(string $text, bool $plain): string
  {
    if (strpos($text, '{{') === false) {
      return $text;
    }
    $pattern = '/\{\{\s*contact\.([a-zA-Z0-9_]+)(?:\|([^}]*))?\s*\}\}/';
    $valueFor = function (string $slug, string $default): string {
      $value = isset($this->emailPlaceholderFields[$slug]) ? (string) $this->emailPlaceholderValue($this->emailPlaceholderFields[$slug]) : '';
      if (trim($value) === '' && $this->emailPlaceholderContactId > 0) {
        if ($this->emailPlaceholderSaved === null) {
          $this->emailPlaceholderSaved = $this->getContactSavedValues($this->emailPlaceholderContactId);
        }
        $value = (string) ($this->emailPlaceholderSaved[$slug] ?? '');
      }
      return trim($value) !== '' ? $value : trim($default);
    };
    if (!$plain) {
      $text = (string) preg_replace_callback('/(\shref=)(["\'])([^"\']*\{\{\s*contact\.[^"\']*)\2/i', function ($m) use ($pattern, $valueFor) {
        $url = preg_replace_callback($pattern, function ($t) use ($valueFor) {
          return $valueFor($t[1], (string) ($t[2] ?? ''));
        }, html_entity_decode($m[3], ENT_QUOTES));
        return $m[1] . $m[2] . esc_url((string) $url) . $m[2];
      }, $text);
    }
    $filled = preg_replace_callback($pattern, function ($m) use ($valueFor, $plain) {
      $value = $valueFor($m[1], (string) ($m[2] ?? ''));
      return $plain ? trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags($value))) : nl2br(esc_html($value));
    }, $text);
    return is_string($filled) ? $filled : $text;
  }

  // A contact's saved values by field slug (a list answer as "a, b")
  protected function getContactSavedValues(int $contactId): array
  {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT f.slug, v.value FROM {$wpdb->prefix}ppsgen_contact_field_values v INNER JOIN {$wpdb->prefix}ppsgen_contact_fields f ON f.id = v.field_id WHERE v.contact_id = %d", $contactId), ARRAY_A);
    $values = [];
    foreach ((array) $rows as $row) {
      $value = (string) ($row['value'] ?? '');
      if ($value !== '' && $value[0] === '[') {
        $list = json_decode($value, true);
        if (is_array($list)) {
          $value = implode(', ', array_map('strval', array_filter($list, 'is_scalar')));
        }
      }
      $values[(string) $row['slug']] = $value;
    }
    return $values;
  }

  // An answer as email text: a list answer (a select or checkboxes, e.g. the appointment time) reads "a, b";
  // anything else that is not plain text stays out
  protected function emailPlaceholderValue($value): ?string
  {
    if (is_scalar($value)) {
      return (string) $value;
    }
    if (is_array($value) && $value === array_filter($value, 'is_scalar')) {
      return implode(', ', array_map('strval', $value));
    }
    return null;
  }

  /** The submission's fields for the email subject: the last ones replaceEmailPlaceholders() was given */
  protected $emailPlaceholderFields = [];

  protected function replaceSubjectPlaceholders(string $subject): string
  {
    if (strpos($subject, '[') === false && strpos($subject, '{{') === false) {
      return $subject;
    }
    foreach ($this->emailPlaceholderFields as $key => $value) {
      $value = $this->emailPlaceholderValue($value);
      if ($value !== null) {
        $subject = str_replace("[$key]", wp_strip_all_tags($value), $subject);
      }
    }
    $subject = str_replace('[website_name]', wp_strip_all_tags(get_bloginfo('name')), $subject);
    $subject = str_replace('[website_url]', home_url('/'), $subject);
    $subject = $this->fillContactMergeTags($subject, true);
    // A field the visitor left empty: drop its placeholder rather than send "[form_guests]"
    $subject = preg_replace('/\[[a-z0-9_]+\]/i', '', $subject);
    // (ASCII only: trim() works on bytes and would cut multibyte characters such as emoji)
    return trim(preg_replace('/\s{2,}/', ' ', $subject), " ,:-");
  }

  public function duplicateForm($obj_id)
  {
    global $wpdb;
    $form = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_forms WHERE id = %d", $obj_id), ARRAY_A);
    $form_id_new = null;
    $now = current_time('mysql');
    if (!empty($form)) {
      $form_data = [
        'name' => $form['name'] . ' Copy',
        'form_type' => $form['form_type'] ?? 'submit',
        'settings' => $form['settings'] ?? '{}',
        'design' => $form['design'] ?? '{}',
        'active' => $form['active'] ?? 0,
        'created_at' => $now,
        'updated_at' => $now,
      ];
      $wpdb->insert("{$wpdb->prefix}ppsgen_forms", $form_data);
      $form_id_new = $wpdb->insert_id;
      ppsgen_reset_new_object('form', (int) $form_id_new);
      // B239: custom code that names the original by number (".ppsgenForm-9") names the copy
      $helper = $this->getFrame()->core('helper');
      $rekeyed = $helper->rekeyCustomCodeIds((string) $form_data['settings'], (int) $obj_id, (int) $form_id_new);
      if ($form_id_new && $rekeyed !== (string) $form_data['settings']) {
        $wpdb->update("{$wpdb->prefix}ppsgen_forms", ['settings' => $rekeyed], ['id' => (int) $form_id_new]);
      }
      $this->setStatus('success');
      if (!$form_id_new) {
        return false;
      }
      $form_fields = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_form_fields WHERE form_id = %d", $obj_id), ARRAY_A);
      if (!empty($form_fields) && is_array($form_fields)) {
        foreach ($form_fields as $field) {
          $settings = json_decode($field['settings'] ?? '{}', true);
          $slug = $settings['field_slug'] ?? '';
          $field_data = [
            'form_id' => $form_id_new,
            'cf_id' => $field['cf_id'] ?? '',
            'fkey' => $field['fkey'] ?? '',
            'settings' => $helper->rekeyCustomCodeIds((string) ($field['settings'] ?? '{}'), (int) $obj_id, (int) $form_id_new),
            'options' => $field['options'] ?? '[]',
            'order_index' => $field['order_index'] ?? 0,
            'created_date' => $now,
            'updated_date' => $now,
          ];
          $wpdb->insert("{$wpdb->prefix}ppsgen_form_fields", $field_data);
        }
      }
      $table_name = $wpdb->prefix . 'ppsgen_form_conditional_logic';
      $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
      if ($table_exists === $table_name) {
        $conditional_logic = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_form_conditional_logic WHERE form_id = %d", $obj_id), ARRAY_A);
        if (!empty($conditional_logic) && is_array($conditional_logic)) {
          $conditional_logic_data = [
            'form_id' => $form_id_new,
            'logic_data' => $conditional_logic['logic_data'] ?? '[]',
            'hidden_fields' => $conditional_logic['hidden_fields'] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
          ];
          $wpdb->insert("{$wpdb->prefix}ppsgen_form_conditional_logic", $conditional_logic_data);
        }
      }
    }
    return $form_id_new;
  }

  /** CES 2.3.0 "Add to list": the manual lists a form puts its contacts in (setting specific_lists) */
  protected function formListIds(array $formSettings): array
  {
    return array_values(array_unique(array_filter(array_map('sanitize_key', (array) ($formSettings['specific_lists'] ?? [])))));
  }

  /**
   * CES 2.3.0: put a contact in the form's manual lists — the same code as Contacts › Add to list, so automations
   * whose entry is "Contact is on list" start
   */
  public function addContactToFormLists(array $formSettings, int $contactId): void
  {
    $lists = $this->formListIds($formSettings);
    if ($contactId <= 0 || !$lists) {
      return;
    }
    $contact = $this->getFrame()->getModule('contact');
    if (!$contact || !method_exists($contact->getModel(), 'addContactsToManualList')) {
      return;
    }
    foreach ($lists as $listId) {
      $contact->getModel()->addContactsToManualList($listId, [$contactId]);
    }
  }

  // The PRO contact model when PRO is active (richer field types), the Free one otherwise
  protected function getContactModel()
  {
    $module = $this->getFrame()->getModule('contactExt') ?: $this->getFrame()->getModule('contact');
    return $module->getModel();
  }

  protected function ensureTempUsersTable(): void
  {
    global $wpdb;
    $installer = $this->getFrame()->core('installer');
    if ($installer->exist('ppsgen_temp_users')) {
      return;
    }
    $tableName = $wpdb->prefix . 'ppsgen_temp_users';
    $charset = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta("CREATE TABLE $tableName (
      `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      `form_id` BIGINT(20) NOT NULL DEFAULT 0,
      `submit_id` BIGINT(20) NOT NULL DEFAULT 0,
      `contact_id` BIGINT(20) NOT NULL DEFAULT 0,
      `data` TEXT NOT NULL,
      `activation_code` VARCHAR(255) NOT NULL,
      `status` ENUM('pending', 'activated', 'expired') NOT NULL DEFAULT 'pending',
      `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `date_updated` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      INDEX `activation_code` (`activation_code`)
    ) $charset;");
  }

  // Double opt-in (Free): email with a one-time link; the form tags wait in the pending row until it is clicked
  public function sendContactEmailConfirmation($data)
  {
    global $wpdb;
    $this->ensureTempUsersTable();
    $activation_code = wp_generate_password(20, false);
    $wpdb->insert($wpdb->prefix . 'ppsgen_temp_users', [
      'form_id' => (int) $data['form_id'],
      'submit_id' => (int) $data['submit_id'],
      'contact_id' => (int) $data['contact_id'],
      'data' => (string) wp_json_encode([
        'update_fields' => !empty($data['update_fields']) ? $data['update_fields'] : [],
        'tag_ids' => array_values(array_map('intval', (array) ($data['tag_ids'] ?? []))),
        'list_ids' => array_values(array_filter(array_map('sanitize_key', (array) ($data['list_ids'] ?? [])))),
        'rebook' => !empty($data['rebook']) ? 1 : 0,
        'adopt_phone' => isset($data['adopt_phone']) && is_scalar($data['adopt_phone']) ? (string) $data['adopt_phone'] : '',
      ]),
      'activation_code' => $activation_code,
      'status' => 'pending',
      'date_created' => current_time('mysql'),
    ]);
    $activation_link = add_query_arg(['ppsgen_action' => 'verify_submit', 'code' => $activation_code, 'tuid' => (int) $wpdb->insert_id], home_url('/'));
    $subject = !empty($data['contact_email_confirmation_subject']) ? $data['contact_email_confirmation_subject'] : __('Please confirm your email', 'popup-by-supsystic');
    $defaultText = !empty($data['rebook'])
      ? __('Hi,<br><br>You asked to change your booking with [website_name]. Please confirm the new time by clicking the link below:<br><br><a href="[activation_link]">Confirm my new time</a><br><br>If you didn\'t ask for this, just ignore this email: nothing changes.', 'popup-by-supsystic')
      : __('Hi,<br><br>Thanks for signing up with [website_name]. Please confirm your email address by clicking the link below:<br><br><a href="[activation_link]">Confirm my email</a>', 'popup-by-supsystic');
    $message = !empty($data['html_contact_email_confirmation_text'])
      ? $this->getFrame()->core('helper')->wpKses($data['html_contact_email_confirmation_text'])
      : $defaultText;
    if (strpos($message, '[activation_link]') === false) {
      $message .= '<p><a href="[activation_link]">[activation_link]</a></p>';
    }
    $fields = (array) ($data['fields'] ?? []);
    $fields['user_email'] = $data['email'];
    $fields['website_name'] = get_bloginfo('name');
    $fields['activation_link'] = $activation_link;
    $message = $this->replaceEmailPlaceholders($message, $fields);
    $template_id = !empty($data['template_id']) ? $data['template_id'] : 0;
    if (!empty($template_id) && !empty($this->getFrame()->getModule('eca'))) {
      $message = $this->getFrame()->getModule('eca')->getView()->renderTemplateById($template_id, $message);
    }
    $formSettings = $this->getFormSettings((int) ($data['form_id'] ?? 0));
    return $this->sendFormEmail($data['email'], $subject, $message, is_array($formSettings) ? $formSettings : []);
  }

  // The confirmation link: verify the contact and the submit, apply the deferred tags and field updates
  public function verifyContactByLink()
  {
    global $wpdb;
    $request = $this->getFrame()->core('request');
    $temp_user_id = (int) $request->getVar('tuid', 'get');
    $activation_code = sanitize_text_field((string) $request->getVar('code', 'get'));
    $this->ensureTempUsersTable();
    $temp_user = $temp_user_id > 0 && $activation_code !== ''
      ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_temp_users WHERE id = %d AND activation_code = %s AND status = 'pending'", $temp_user_id, $activation_code), ARRAY_A)
      : null;
    if (!$temp_user) {
      $this->showConfirmationMessage(__('This confirmation link is invalid or has already been used.', 'popup-by-supsystic'), 'error', 0, ['title' => __('This link doesn’t work', 'popup-by-supsystic')]);
      return false;
    }
    $contact_id = (int) $temp_user['contact_id'];
    $wpdb->update($wpdb->prefix . 'ppsgen_contacts', ['verified' => 1], ['id' => $contact_id]);
    $submit_id = (int) $temp_user['submit_id'];
    $submit_fields = $this->_prepareValueFromStore($wpdb->get_var($wpdb->prepare("SELECT fields_values FROM {$wpdb->prefix}ppsgen_form_submits WHERE id = %d", $submit_id)), 'json') ?: [];
    unset($submit_fields['unverified_submit']);
    $wpdb->update($wpdb->prefix . 'ppsgen_form_submits', ['fields_values' => $this->_prepareValueToStore($submit_fields, 'json')], ['id' => $submit_id]);
    $wpdb->update($wpdb->prefix . 'ppsgen_temp_users', ['status' => 'activated'], ['id' => $temp_user_id]);

    $pending = json_decode((string) $temp_user['data'], true);
    // Rows written by older versions only stored the fields to update
    $update_fields = is_array($pending) && array_key_exists('update_fields', $pending) ? (array) $pending['update_fields'] : (is_array($pending) ? $pending : []);
    $tag_ids = is_array($pending) && !empty($pending['tag_ids']) ? array_map('intval', (array) $pending['tag_ids']) : [];
    $formSettings = $this->getFormSettings((int) $temp_user['form_id']);
    $isRebook = is_array($pending) && !empty($pending['rebook']);
    // a confirmed re-booking changes only the form's re-booking fields (its date and time)
    if ($isRebook) {
      $allowed = array_values(array_filter(array_map('sanitize_key', (array) ($formSettings['rebook_confirm_fields'] ?? []))));
      $update_fields = array_intersect_key($update_fields, array_flip($allowed));
    }
    if ((($formSettings['form_logic'] ?? '') == 'change_contact_field' || $isRebook) && !empty($update_fields)) {
      $this->getContactModel()->saveContactFieldValues(['contact_id' => $contact_id, 'fields' => $update_fields, 'initiator' => 'form_submit']);
    }
    if (!empty($tag_ids)) {
      $this->getContactModel()->addContactTags($tag_ids, $contact_id, 'form_submit');
    }
    // CES 2.3.0: the form's manual lists, deferred like its tags
    $list_ids = is_array($pending) && !empty($pending['list_ids']) ? (array) $pending['list_ids'] : [];
    if (!empty($list_ids)) {
      $this->addContactToFormLists(['specific_lists' => $list_ids], (int) $contact_id);
    }
    // CES 2.3.0: the email is proven now: the contact that came with this phone and no email joins it
    if (is_array($pending) && !empty($pending['adopt_phone'])) {
      $confirmedEmail = (string) $wpdb->get_var($wpdb->prepare("SELECT v.value FROM {$wpdb->prefix}ppsgen_contact_field_values v JOIN {$wpdb->prefix}ppsgen_contact_fields f ON f.id = v.field_id WHERE v.contact_id = %d AND f.slug = 'email' LIMIT 1", $contact_id));
      if (is_email($confirmedEmail) && method_exists($this->getContactModel(), 'adoptNoEmailContact')) {
        $this->getContactModel()->adoptNoEmailContact($confirmedEmail, (string) $pending['adopt_phone']);
      }
    }
    if (function_exists('ppsgen_remember_visitor')) {
      ppsgen_remember_visitor($contact_id);
    }
    // CES 2.3.0: the result as a card — a re-booking shows its new date and time like the email did
    $card = $isRebook
      ? ['title' => __('Your new time is confirmed', 'popup-by-supsystic'), 'details' => $this->confirmationDetails($update_fields)]
      : ['title' => __('Your email is confirmed', 'popup-by-supsystic')];
    $card['accent'] = $this->confirmationAccent($formSettings);
    $this->showConfirmationMessage($isRebook ? __('We’ve updated your booking. See you then!', 'popup-by-supsystic') : __('Thanks for confirming. You’re all set!', 'popup-by-supsystic'), 'success', (int) $temp_user['form_id'], $card);
    return true;
  }

  /**
   * CES 2.3.0: the confirmed re-booking values as label → value rows for the card (DATE / TIME like the email; other
   * fields by their label), dates and times in the site's formats
   */
  protected function confirmationDetails(array $fields): array
  {
    global $wpdb;
    $rows = [];
    foreach ($fields as $slug => $value) {
      $slug = sanitize_key((string) $slug);
      if (is_string($value) && $value !== '' && $value[0] === '[') {
        $list = json_decode($value, true);
        $value = is_array($list) ? $list : $value;
      }
      $value = trim(is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value);
      if ($slug === '' || $value === '') {
        continue;
      }
      $field = $wpdb->get_row($wpdb->prepare("SELECT label, field_type FROM {$wpdb->prefix}ppsgen_contact_fields WHERE slug = %s LIMIT 1", $slug), ARRAY_A);
      $type = strtolower((string) ($field['field_type'] ?? ''));
      $isDate = strpos($type, 'date') !== false || strpos($slug, 'date') !== false;
      $isTime = !$isDate && (strpos($type, 'time') !== false || strpos($slug, 'time') !== false);
      $label = $isDate ? __('Date', 'popup-by-supsystic') : ($isTime ? __('Time', 'popup-by-supsystic') : (string) ($field['label'] ?? $slug));
      $stamp = ($isDate || $isTime) ? strtotime(($isTime ? '2000-01-01 ' : '') . $value) : false;
      if ($stamp !== false && $isDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        $value = date_i18n((string) get_option('date_format', 'F j, Y'), $stamp);
      } elseif ($stamp !== false && $isTime && preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $value)) {
        $value = date_i18n((string) get_option('time_format', 'g:i a'), $stamp);
      }
      $rows[] = ['label' => $label, 'value' => $value];
    }
    return $rows;
  }

  /** CES 2.3.0: the card's accent — the form's email design button, else the brand kit, else the CES indigo */
  protected function confirmationAccent(array $formSettings): string
  {
    foreach (['html_rebook_confirm_text', 'html_contact_email_confirmation_text', 'html_send_contact_text'] as $key) {
      if (!empty($formSettings[$key]) && preg_match('/\[activation_link\][^>]*background:\s*(#[0-9a-fA-F]{6})/', (string) $formSettings[$key], $m)) {
        return strtolower($m[1]);
      }
    }
    if (class_exists('CesBrandKitPpsgen')) {
      $kit = CesBrandKitPpsgen::get();
      foreach (['accent', 'main'] as $key) {
        if (preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($kit[$key] ?? ''))) {
          return strtolower((string) $kit[$key]);
        }
      }
    }
    return '#4f46e5';
  }

  /** CES 2.3.0: the confirmation card over the site page (icon, title, optional details, line, Close) */
  protected function confirmationCardHtml(string $message, string $type, array $card): string
  {
    $ok = $type === 'success';
    $accent = preg_match('/^#[0-9a-f]{6}$/i', (string) ($card['accent'] ?? '')) ? strtolower((string) $card['accent']) : '#4f46e5';
    $tone = $ok ? $accent : '#dc2626';
    [$r, $g, $b] = array_map('hexdec', str_split(substr($tone, 1), 2));
    $tint = sprintf('#%02x%02x%02x', (int) round($r * 0.1 + 255 * 0.9), (int) round($g * 0.1 + 255 * 0.9), (int) round($b * 0.1 + 255 * 0.9));
    // dark text on a light accent button
    $btnText = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) > 165 ? '#111827' : '#ffffff';
    $icon = $ok
      ? '<svg viewBox="0 0 24 24" width="30" height="30" aria-hidden="true" focusable="false"><path d="M5 12.5l4.2 4.2L19 7" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>'
      : '<svg viewBox="0 0 24 24" width="30" height="30" aria-hidden="true" focusable="false"><path d="M12 7v6.5M12 17.2v.1" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg>';
    $details = '';
    foreach ((array) ($card['details'] ?? []) as $row) {
      $details .= '<div class="ppsgenCfmRow"><div class="ppsgenCfmLabel">' . esc_html((string) $row['label']) . '</div><div class="ppsgenCfmValue">' . esc_html((string) $row['value']) . '</div></div>';
    }
    $title = (string) ($card['title'] ?? '');
    $css = '#ppsgenCfm,#ppsgenCfm *{box-sizing:border-box;margin:0;padding:0;border:0;text-transform:none;letter-spacing:normal;text-align:center;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;}'
      . '#ppsgenCfmBack{position:fixed;inset:0;z-index:2147483000;background:rgba(17,24,39,.5);}'
      . '#ppsgenCfm{position:fixed;z-index:2147483001;top:50%;left:50%;transform:translate(-50%,-50%);width:min(420px,calc(100% - 32px));max-height:calc(100% - 32px);overflow:auto;padding:32px 28px 26px;border-radius:20px;background:#fff;color:#111827;box-shadow:0 24px 60px rgba(17,24,39,.28);}'
      . '#ppsgenCfm .ppsgenCfmIcon{display:flex;align-items:center;justify-content:center;width:60px;height:60px;margin:0 auto 16px;border-radius:50%;background:' . $tint . ';color:' . $tone . ';}'
      . '#ppsgenCfm .ppsgenCfmTitle{font-size:22px;line-height:1.3;font-weight:700;color:#111827;}'
      . '#ppsgenCfm .ppsgenCfmBox{margin:18px 0 0;padding:14px 18px;border-left:4px solid ' . $tone . ';border-radius:12px;background:' . $tint . ';}'
      . '#ppsgenCfm .ppsgenCfmBox,#ppsgenCfm .ppsgenCfmBox *{text-align:left;}'
      . '#ppsgenCfm .ppsgenCfmRow+.ppsgenCfmRow{margin-top:10px;}'
      . '#ppsgenCfm .ppsgenCfmLabel{font-size:12px;line-height:18px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:' . $tone . ';}'
      . '#ppsgenCfm .ppsgenCfmValue{margin-top:2px;font-size:19px;line-height:26px;font-weight:700;color:#111827;}'
      . '#ppsgenCfm .ppsgenCfmText{margin-top:14px;font-size:16px;line-height:1.55;color:#4b5563;}'
      . '#ppsgenCfm .ppsgenCfmBtn{display:block;width:100%;margin-top:22px;padding:14px 20px;border-radius:12px;background:' . $tone . ';color:' . $btnText . ';font-size:16px;line-height:1.2;font-weight:700;cursor:pointer;box-shadow:none;text-decoration:none;}'
      . '#ppsgenCfm .ppsgenCfmBtn:hover{filter:brightness(1.08);}'
      . '#ppsgenCfm .ppsgenCfmBtn:focus-visible{outline:3px solid ' . $tint . ';outline-offset:2px;}';
    return '<style id="ppsgenCfmCss">' . $css . '</style>'
      . '<div id="ppsgenCfmBack" class="ppsgen-confirmation-popup-overlay"></div>'
      . '<div id="ppsgenCfm" class="ppsgen-confirmation-popup ppsgenCfm-' . ($ok ? 'ok' : 'error') . '" role="dialog" aria-modal="true" aria-labelledby="ppsgenCfmTitle" aria-describedby="ppsgenCfmText">'
      . '<div class="ppsgenCfmIcon">' . $icon . '</div>'
      . ($title !== '' ? '<h2 class="ppsgenCfmTitle" id="ppsgenCfmTitle">' . esc_html($title) . '</h2>' : '')
      . ($details !== '' ? '<div class="ppsgenCfmBox">' . $details . '</div>' : '')
      . '<p class="ppsgenCfmText" id="ppsgenCfmText">' . esc_html($message) . '</p>'
      . '<button type="button" class="ppsgenCfmBtn">' . esc_html__('Close', 'popup-by-supsystic') . '</button>'
      . '</div>'
      // Close, a click outside or Esc closes it; the one-time link leaves the address bar (a reload shows the page)
      . '<script>(function(){var c=document.getElementById("ppsgenCfm"),b=document.getElementById("ppsgenCfmBack");if(!c)return;function x(){c.remove();if(b)b.remove();document.removeEventListener("keydown",k);}function k(e){if(e.key==="Escape")x();}c.querySelector(".ppsgenCfmBtn").addEventListener("click",x);if(b)b.addEventListener("click",x);document.addEventListener("keydown",k);try{c.querySelector(".ppsgenCfmBtn").focus({preventScroll:true});}catch(e){}try{var u=new URL(location.href);["ppsgen_action","code","tuid"].forEach(function(n){u.searchParams.delete(n);});history.replaceState(null,"",u.toString());}catch(e){}})();</script>';
  }

  // Do the sent re-booking values differ from the contact's? (["10:30"] and "10:30" are the same answer)
  protected function rebookChangesContact(int $contactId, array $values): bool
  {
    $cf = $this->getFrame()->getModule('contact')->getSubmod('contact_field')->getModel();
    $norm = static function ($v): string {
      if (is_string($v) && $v !== '' && $v[0] === '[') {
        $list = json_decode($v, true);
        $v = is_array($list) ? $list : $v;
      }
      return is_array($v) ? implode(',', array_map('strval', $v)) : trim((string) $v);
    };
    foreach ($values as $slug => $value) {
      $fieldId = $cf->getContactFieldIdBySlug($slug);
      $current = $fieldId ? $cf->getContactFieldsValuesByContactId($contactId, $fieldId) : '';
      if ($norm($current) !== $norm($value)) {
        return true;
      }
    }
    return false;
  }

  protected function showConfirmationMessage(string $message, string $type = 'error', int $formId = 0, array $card = []): void
  {
    // CES 2.3.0: the confirmation is the page's message — no popup opens over it (a booking popup covered it)
    $GLOBALS['ppsgen_confirmation_page'] = true;
    $color = $type === 'success' ? '#2e7d32' : '#d32f2f';
    // this browser has now sent the form: its popups ("until the visitor sends its form") and "sent form" rules
    // treat it so on the next pages
    $sent = '';
    if ($formId > 0 && $type === 'success') {
      global $wpdb;
      $popupIds = [];
      foreach ((array) $wpdb->get_results("SELECT popup_id, settings FROM {$wpdb->prefix}ppsgen_popup_fields WHERE type = 'form'", ARRAY_A) as $row) {
        $s = json_decode((string) $row['settings'], true);
        if ((int) ($s['form_id'] ?? 0) === $formId) {
          $popupIds[] = (int) $row['popup_id'];
        }
      }
      // and in this visit those popups do not open by themselves again (a click that opens one still works)
      $sent = '<script>(function(){try{var n=String(Date.now());localStorage.setItem("ppsgen_form_' . $formId . '_sent",n);' . wp_json_encode(array_values(array_unique($popupIds))) . '.forEach(function(id){localStorage.setItem("ppsgen_popup_"+id+"_form_submitted",n);sessionStorage.setItem("ppsgen_popup_"+id+"_confirmed",n);});}catch(e){}})();</script>';
    }
    $html = $this->confirmationCardHtml($message, $type, $card) . $sent;
    add_action('wp_footer', static function () use ($html) {
      // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
      echo $html;
    });
  }
}
