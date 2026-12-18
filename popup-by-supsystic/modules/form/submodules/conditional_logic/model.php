<?php

if (!defined('ABSPATH')) {
  exit();
}

class ConditionalLogicSubmoduleModelPpsgen extends BaseModelPpsgen
{
  public function installTables()
  {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $installer = $this->getFrame()->core('installer');
    if (!$installer->exist('ppsgen_form_conditional_logic')) {
      $tableName = $wpdb->prefix . 'ppsgen_form_conditional_logic';
      $sql = "CREATE TABLE $tableName (
        `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `form_id` BIGINT(20) UNSIGNED NOT NULL,
        `logic_data` TEXT NULL,
        `hidden_fields` TEXT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        INDEX (`form_id`)
      ) $charset;";
      require_once ABSPATH . 'wp-admin/includes/upgrade.php';
      dbDelta($sql);
    }
  }

  public function saveCondtitionalLogic($form_id, $data)
  {
    global $wpdb;
    $data = !empty($data['addons']['conditional_logic']) ? $data['addons']['conditional_logic'] : [];
    if (empty($form_id) || empty($data)) {
      $this->setStatus('error');
      $this->setMessage(__('Form ID is required', 'popup-by-supsystic'));
      return false;
    }
    $existing = $this->getFormConditionalLogic($form_id);
    $logic_data = !empty($data['logic_data']) ? $data['logic_data'] : null;
    $hidden_fields = !empty($data['hidden_fields']) ? $this->_prepareValueToStore($data['hidden_fields'], 'json') : null;
    if (!empty($existing)) {
      $res = $wpdb->update(
        "{$wpdb->prefix}ppsgen_form_conditional_logic",
        [
          'logic_data' => $logic_data,
          'hidden_fields' => $hidden_fields,
        ],
        ['form_id' => $form_id],
        ['%s', '%s'],
        ['%d'],
      );
    } else {
      $res = $wpdb->insert(
        "{$wpdb->prefix}ppsgen_form_conditional_logic",
        [
          'form_id' => $form_id,
          'logic_data' => $logic_data,
          'hidden_fields' => $hidden_fields,
        ],
        ['%d', '%s', '%s'],
      );
    }
    if ($res !== false) {
      $this->setStatus('success');
      $this->setMessage(__('Conditional Logic updated', 'popup-by-supsystic'));
      return true;
    }
    $this->setStatus('error');
    $this->setMessage(__('Error updating Conditional Logic', 'popup-by-supsystic'));
    return false;
  }

  public function getFormConditionalLogic($form_id)
  {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_form_conditional_logic WHERE form_id = %d", $form_id), ARRAY_A);
    if (!empty($row)) {
      $row['logic_data'] = $row['logic_data'];
      $row['hidden_fields'] = $this->_prepareValueFromStore($row['hidden_fields'], 'json');
    }
    return $row;
  }

  public function applyServerSideLogic($form_id, $fields)
  {
    return $fields;
  }

  /**
   * logic_data as an array. The editor posts JSON.stringify() and it is stored as is; older saves went through slashed
   * POST data. Plain JSON is read first, the stripslashes() reading only when that fails (a quote or a backslash in a
   * rule used to break the whole set).
   */
  public function decodeLogicData($raw): array
  {
    if (is_array($raw)) {
      return $raw;
    }
    if (!is_string($raw) || $raw === '') {
      return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
      $data = json_decode(stripslashes($raw), true);
    }
    return is_array($data) ? $data : [];
  }

  /**
   * Field keys the site's logic hides for these posted values (the same rules as ppsgen.frontend.forms.logic.js:
   * "hidden by default", then every rule in order). The server uses it so a required field the visitor could not see
   * does not stop the send. $values: posted ppsgen_form values by slug; $fkeyToSlug: field key => slug.
   */
  public function hiddenFieldKeys($form_id, array $values, array $fkeyToSlug, string $pageUrl = ''): array
  {
    $row = $this->getFormConditionalLogic((int) $form_id);
    if (empty($row)) {
      return [];
    }
    $logics = $this->decodeLogicData($row['logic_data'] ?? '');
    $hidden = [];
    foreach ((array) ($row['hidden_fields'] ?? []) as $key) {
      if (is_string($key) && $key !== '') {
        $hidden[$key] = true;
      }
    }
    if (empty($logics)) {
      return array_keys($hidden);
    }
    $ctx = ['values' => $values, 'map' => $fkeyToSlug, 'url' => $pageUrl, 'lang' => $this->visitorLang()];
    foreach ($logics as $logic) {
      if (!is_array($logic) || empty($logic['actions']) || !$this->conditionsMet((array) ($logic['conditions'] ?? []), $ctx)) {
        continue;
      }
      foreach ((array) $logic['actions'] as $act) {
        if (!is_array($act) || ($act['type'] ?? '') !== 'field' || empty($act['subType'])) {
          continue;
        }
        if (($act['operator'] ?? '') === 'Hide') {
          $hidden[(string) $act['subType']] = true;
        } elseif (($act['operator'] ?? '') === 'Show') {
          unset($hidden[(string) $act['subType']]);
        }
      }
    }
    return array_keys($hidden);
  }

  protected function visitorLang(): string
  {
    $accept = (string) $this->getFrame()->core('request')->getServerVar('HTTP_ACCEPT_LANGUAGE');
    $first = trim((string) (explode(',', $accept)[0] ?? ''));
    return $first !== '' ? substr($first, 0, 2) : '';
  }

  protected function conditionsMet(array $conditions, array $ctx): bool
  {
    if (empty($conditions)) {
      return true;
    }
    $met = null;
    foreach (array_values($conditions) as $i => $cond) {
      $one = is_array($cond) && $this->conditionMet($cond, $ctx);
      if ($i === 0) {
        $met = $one;
      } elseif (strtoupper((string) ($cond['operator_between'] ?? 'AND')) === 'OR') {
        $met = $met || $one;
      } else {
        $met = $met && $one;
      }
    }
    return (bool) $met;
  }

  protected function conditionMet(array $cond, array $ctx): bool
  {
    $op = (string) ($cond['operator'] ?? '');
    $want = (string) ($cond['value'] ?? '');
    if (($cond['type'] ?? '') === 'user') {
      switch ((string) ($cond['subType'] ?? '')) {
        case 'Url':
          $url = (string) $ctx['url'];
          return $op === 'Equal' ? $url === $want : ($op === 'Not Equal' ? $url !== $want : ($op === 'Like' ? ($want === '' || strpos($url, $want) !== false) : false));
        case 'Language':
          return $op === 'Equal' ? $ctx['lang'] === $want : ($op === 'Not Equal' ? $ctx['lang'] !== $want : false);
        case 'Logged In':
          return is_user_logged_in();
        case 'Not Logged In':
          return !is_user_logged_in();
      }
      return false;
    }
    $slug = $ctx['map'][(string) ($cond['subType'] ?? '')] ?? '';
    $val = $slug !== '' && isset($ctx['values'][$slug]) ? $ctx['values'][$slug] : '';
    if (is_array($val)) {
      $val = array_map('strval', array_values(array_filter($val, 'is_scalar')));
      switch ($op) {
        case 'Equal':
          return in_array($want, $val, true);
        case 'Not Equal':
          return !in_array($want, $val, true);
        case 'Like':
          foreach ($val as $v) {
            if ($want === '' || strpos($v, $want) !== false) {
              return true;
            }
          }
          return false;
        case 'More':
        case 'Less':
          foreach ($val as $v) {
            if ($this->numCompare($v, $want, $op)) {
              return true;
            }
          }
          return false;
      }
      return false;
    }
    $val = is_scalar($val) ? (string) $val : '';
    switch ($op) {
      case 'Equal':
        return $val === $want;
      case 'Not Equal':
        return $val !== $want;
      case 'Like':
        return $want === '' || strpos($val, $want) !== false;
      case 'More':
      case 'Less':
        return $this->numCompare($val, $want, $op);
    }
    return false;
  }

  // As the site's parseFloat(): a leading number counts ("12 pcs" = 12), no number = never true
  protected function numCompare($a, $b, string $op): bool
  {
    $x = $this->leadingNumber((string) $a);
    $y = $this->leadingNumber((string) $b);
    if ($x === null || $y === null) {
      return false;
    }
    return $op === 'More' ? $x > $y : $x < $y;
  }

  protected function leadingNumber(string $s): ?float
  {
    return preg_match('/^\s*[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?/', $s, $m) ? (float) $m[0] : null;
  }
}
