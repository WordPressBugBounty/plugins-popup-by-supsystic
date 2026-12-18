<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Popups › Move from Classic Popup: reads Classic PopUp popups (read only, through the Classic model so texts and
 * links are decoded as Classic shows them), builds CES popups (ClassicImportConverterPpsgen + installTemplate),
 * moves subscribers into CES contacts and the view totals into the CES statistics. A copy: the Classic popup is not
 * changed. The CES copy starts switched off; "Use the CES copy" switches it on and the Classic popup off (and back).
 */
class ClassicImportSubmoduleModelPpsgen extends BaseModelPpsgen
{
  const OPTION = 'ppsgen_classic_popup_import';
  const TAG = 'classic-popup';
  /** @var array what the last switch did with the links (for the answer to the page) */
  public $lastLinks = [];
  const ASSETS_DIR = 'ppsgen-classic-import';
  const FREE_CONTACT_LIMIT = 500;

  protected $tagIdCache = null;

  public function installTables() {}

  /* ---------------------------------------------------------------- state */

  public function getState(): array
  {
    $state = get_option(self::OPTION, []);
    return is_array($state) ? $state + ['popups' => [], 'forms' => [], 'reports' => []] : ['popups' => [], 'forms' => [], 'reports' => []];
  }

  protected function saveState(array $state): void
  {
    update_option(self::OPTION, $state, false);
  }

  /** Classic id => CES id, for CES popups that still exist (a deleted copy can be moved again) */
  public function getMap(): array
  {
    global $wpdb;
    $state = $this->getState();
    $map = [];
    foreach ((array) $state['popups'] as $classicId => $cesId) {
      if ((int) $cesId > 0 && $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", (int) $cesId))) {
        $map[(int) $classicId] = (int) $cesId;
      }
    }
    return $map;
  }

  /* ---------------------------------------------------------------- source */

  protected function classicTable(): string
  {
    global $wpdb;
    return $wpdb->prefix . 'pps_popup';
  }

  protected function tableExists(string $table): bool
  {
    global $wpdb;
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
  }

  /** The Classic model (loaded for every site that has Classic PopUp data) */
  protected function classicModel()
  {
    if (!class_exists('framePps')) {
      return null;
    }
    $module = framePps::_()->getModule('popup');
    return $module ? $module->getModel() : null;
  }

  public function sourceExists(): bool
  {
    return $this->tableExists($this->classicTable()) && $this->classicModel() !== null;
  }

  /** User popups (Classic templates have original_id 0) */
  protected function classicIds(): array
  {
    global $wpdb;
    if (!$this->tableExists($this->classicTable())) {
      return [];
    }
    return array_map('intval', (array) $wpdb->get_col("SELECT id FROM {$this->classicTable()} WHERE original_id <> 0 ORDER BY id"));
  }

  public function getClassic(int $id): ?array
  {
    $model = $this->classicModel();
    $row = $model ? $model->getById($id) : null;
    return is_array($row) && !empty($row['id']) && (int) ($row['original_id'] ?? 0) !== 0 ? $row : null;
  }

  protected function typeLabel(int $type): string
  {
    $labels = [
      1 => __('Common', 'popup-by-supsystic'), 2 => __('Facebook Like', 'popup-by-supsystic'), 3 => __('Video', 'popup-by-supsystic'), 4 => __('iFrame', 'popup-by-supsystic'),
      5 => __('Simple HTML', 'popup-by-supsystic'), 6 => __('PDF', 'popup-by-supsystic'), 7 => __('Age Verification', 'popup-by-supsystic'), 8 => __('Full Screen', 'popup-by-supsystic'),
      9 => __('Login / Registration', 'popup-by-supsystic'), 10 => __('Notification Bar', 'popup-by-supsystic'), 11 => __('Christmas', 'popup-by-supsystic'),
    ];
    return $labels[$type] ?? __('Popup', 'popup-by-supsystic');
  }

  protected function subscribersCount(int $id): int
  {
    global $wpdb;
    $table = $wpdb->prefix . 'pps_subscribers';
    return $this->tableExists($table) ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE popup_id = %d", $id)) : 0;
  }

  public function scan(): array
  {
    global $wpdb;
    $map = $this->getMap();
    $state = $this->getState();
    $rows = [];
    if ($this->tableExists($this->classicTable())) {
      $list = (array) $wpdb->get_results("SELECT id, label, active, type_id, views, unique_views, actions FROM {$this->classicTable()} WHERE original_id <> 0 ORDER BY id", ARRAY_A);
      foreach ($list as $r) {
        $id = (int) $r['id'];
        $cesId = (int) ($map[$id] ?? 0);
        $rows[] = [
          'id' => $id,
          'name' => (string) $r['label'],
          'type' => $this->typeLabel((int) $r['type_id']),
          'active' => !empty($r['active']),
          'views' => (int) $r['views'],
          'subscribers' => $this->subscribersCount($id),
          'cesId' => $cesId,
          'cesActive' => $cesId ? (bool) $wpdb->get_var($wpdb->prepare("SELECT active FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $cesId)) : false,
          'cesEditUrl' => $cesId ? admin_url('admin.php?page=ppsgen&tab=popup_edit&id=' . $cesId) : '',
          'report' => $state['reports'][$id] ?? null,
          'links' => $cesId ? $this->links()->places($id) : [],
        ];
      }
    }
    return [
      'source' => $this->sourceExists(),
      'popups' => $rows,
      'notMoved' => count(array_filter($rows, static function ($r) {
        return empty($r['cesId']);
      })),
    ];
  }

  /** Popups of the user in Classic Popup and how many of them have a CES copy (the banner in Classic Popup) */
  public function countProgress(): array
  {
    if (!$this->tableExists($this->classicTable())) {
      return ['total' => 0, 'moved' => 0];
    }
    $ids = $this->classicIds();
    return ['total' => count($ids), 'moved' => count(array_intersect($ids, array_keys($this->getMap())))];
  }

  public function countNotMoved(): int
  {
    if (!$this->tableExists($this->classicTable())) {
      return 0;
    }
    return count(array_diff($this->classicIds(), array_keys($this->getMap())));
  }

  /* ---------------------------------------------------------------- import */

  protected function getTagId(): int
  {
    if ($this->tagIdCache !== null) {
      return $this->tagIdCache;
    }
    global $wpdb;
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_tags WHERE slug = %s", self::TAG));
    if (!$id) {
      $now = current_time('mysql');
      $wpdb->insert("{$wpdb->prefix}ppsgen_contact_tags", ['slug' => self::TAG, 'order_index' => 0, 'created_at' => $now, 'updated_at' => $now]);
      $id = (int) $wpdb->insert_id;
    }
    return $this->tagIdCache = $id;
  }

  protected function isPro(): bool
  {
    return function_exists('ppsgen_is_pro_license_active') && ppsgen_is_pro_license_active();
  }

  /** Images of the plugin (Classic template pictures) → uploads/ppsgen-classic-import, so they outlive the Classic code */
  public function copyAsset(string $url): string
  {
    $base = preg_replace('#^https?:#i', '', plugins_url('popup-by-supsystic/'));
    $plain = preg_replace('#^https?:#i', '', $url);
    if (strpos($plain, $base) !== 0) {
      return $url;
    }
    $path = preg_replace('/[?#].*$/', '', substr($plain, strlen($base)));
    if (strpos($path, '..') !== false || !preg_match('/\.(png|jpe?g|gif|webp|svg|pdf)$/i', $path)) {
      return $url;
    }
    $uploads = wp_upload_dir();
    if (!empty($uploads['error'])) {
      return $url;
    }
    // Popups made with Classic 1.13.x keep URLs of its own files: since CES 2.3.0 their copies live in
    // public/assets/classic/
    require_once __DIR__ . '/converter.php';
    $source = ClassicImportConverterPpsgen::pluginFile($path);
    if ($source === '') {
      return $url;
    }
    $path = ltrim(substr($source, strlen(WP_PLUGIN_DIR . '/popup-by-supsystic/')), '/');
    // The Media Library first: the copy keeps working whatever the plugin ships later
    $media = $this->mediaAsset($source);
    if ($media !== '') {
      return $media;
    }
    $target = trailingslashit($uploads['basedir']) . self::ASSETS_DIR . '/' . $path;
    $targetUrl = trailingslashit($uploads['baseurl']) . self::ASSETS_DIR . '/' . $path;
    if (file_exists($target)) {
      return $targetUrl;
    }
    if (!wp_mkdir_p(dirname($target)) || !@copy($source, $target)) {
      return $url;
    }
    return $targetUrl;
  }

  /** @var array source file => Media Library URL, for one run */
  protected $mediaCache = [];

  /**
   * A plugin file as a Media Library item, imported once: the same file (by its hash) is reused by every popup and
   * every later move. File types WordPress does not allow in the Library (SVG) return '' and stay a plain uploads copy.
   */
  protected function mediaAsset(string $source): string
  {
    if (isset($this->mediaCache[$source])) {
      return $this->mediaCache[$source];
    }
    $hash = (string) @sha1_file($source);
    $found = $hash !== '' ? get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_ppsgen_cpi_hash', 'meta_value' => $hash]) : [];
    $url = $found ? (string) wp_get_attachment_url((int) $found[0]) : '';
    $type = wp_check_filetype(basename($source));
    if ($url === '' && $hash !== '' && !empty($type['type'])) {
      require_once ABSPATH . 'wp-admin/includes/file.php';
      require_once ABSPATH . 'wp-admin/includes/media.php';
      require_once ABSPATH . 'wp-admin/includes/image.php';
      $tmp = wp_tempnam(basename($source));
      if ($tmp && @copy($source, $tmp)) {
        $id = media_handle_sideload(['name' => basename($source), 'tmp_name' => $tmp], 0, sprintf(__('Classic popup image: %s', 'popup-by-supsystic'), pathinfo($source, PATHINFO_FILENAME)));
        if (is_wp_error($id)) {
          @unlink($tmp);
        } else {
          update_post_meta((int) $id, '_ppsgen_cpi_hash', $hash);
          $url = (string) wp_get_attachment_url((int) $id);
        }
      }
    }
    return $this->mediaCache[$source] = $url;
  }

  public function links(): ClassicImportLinksPpsgen
  {
    require_once __DIR__ . '/links.php';
    return new ClassicImportLinksPpsgen();
  }

  /** CES PRO in the shop of supsystic.com (as in the move from Contact Form) */
  const CES_PRO_PID = 30155;

  /**
   * The offer for people moving from Classic Popup (user, 2026-11-20): PopupToCES30 (−30% on CES PRO, the coupon the
   * Classic PRO add-on offers too), nothing with an active CES PRO licence. The button puts CES PRO in the cart.
   */
  public function getCoupon(): ?array
  {
    if (function_exists('ppsgen_is_pro_license_active') && ppsgen_is_pro_license_active()) {
      return null;
    }
    $code = 'PopupToCES30';
    return [
      'code' => $code,
      'discount' => 30,
      'url' => add_query_arg(
        ['mod' => 'user', 'addQty' => 1, 'goto' => 'checkout', 'lang' => 'en', 'action' => 'addToCart', 'pid' => self::CES_PRO_PID, 'coupon' => $code],
        'https://supsystic.com/'
      ),
    ];
  }

  public function getConverter(): ClassicImportConverterPpsgen
  {
    require_once __DIR__ . '/converter.php';
    $cfMap = [];
    $cfState = get_option('ppsgen_cf_import', []);
    if (is_array($cfState) && !empty($cfState['forms']) && is_array($cfState['forms'])) {
      $cfMap = array_map('intval', $cfState['forms']);
    }
    return new ClassicImportConverterPpsgen([
      'isPro' => $this->isPro(),
      'copyAsset' => [$this, 'copyAsset'],
      'cfFormMap' => $cfMap,
      'tagId' => $this->getTagId(),
    ]);
  }

  /**
   * @param int[] $ids     Classic popup ids (empty: all not moved yet)
   * @param array $options subscribers (bool), again (bool: replace an existing CES copy)
   */
  public function import(array $ids, array $options): array
  {
    $state = $this->getState();
    $map = $this->getMap();
    $ids = $ids ?: $this->classicIds();
    $results = [];
    $totals = ['moved' => 0, 'already' => 0, 'failed' => 0, 'contacts' => 0];
    foreach ($ids as $id) {
      $id = (int) $id;
      $classic = $this->getClassic($id);
      if (!$classic) {
        continue;
      }
      if (!empty($map[$id]) && empty($options['again'])) {
        $totals['already']++;
        $results[] = ['id' => $id, 'name' => $classic['label'], 'status' => 'already', 'cesId' => $map[$id]];
        continue;
      }
      // One popup that cannot be converted does not stop the others
      try {
        $res = $this->importOne($classic, !empty($options['subscribers']));
      } catch (\Throwable $e) {
        $res = ['cesId' => 0];
      }
      if (empty($res['cesId'])) {
        $totals['failed']++;
        $results[] = ['id' => $id, 'name' => $classic['label'], 'status' => 'failed'];
        continue;
      }
      // "Move again": the old copy goes only once the new one exists; a copy already used on the site stays on
      if (!empty($map[$id]) && !empty($options['again'])) {
        global $wpdb;
        $wasOn = (int) $wpdb->get_var($wpdb->prepare("SELECT active FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", (int) $map[$id]));
        if ($wasOn) {
          $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['active' => 1], ['id' => (int) $res['cesId']]);
          // The links switched to the old copy now name the new one
          $links = $this->links();
          $links->backToClassic($id);
          $links->switchToCes($id, (int) $res['cesId']);
        }
        $this->deleteCesPopup((int) $map[$id], (int) ($state['forms'][$id] ?? 0));
      }
      $state['popups'][$id] = $res['cesId'];
      $state['forms'][$id] = (int) ($res['formId'] ?? 0);
      $state['reports'][$id] = ['moved' => $res['moved'], 'skipped' => $res['skipped'], 'pro' => $res['pro'] ?? [], 'contacts' => $res['contacts'], 'date' => current_time('mysql')];
      $totals['moved']++;
      $totals['contacts'] += $res['contacts']['created'];
      $results[] = ['id' => $id, 'name' => $classic['label'], 'status' => 'moved'] + $res;
      // Saved after every popup: a time-out halfway leaves every copy made so far recorded (no duplicates on retry)
      $this->saveState($state);
    }
    $this->saveState($state);
    return ['results' => $results, 'totals' => $totals, 'coupon' => $totals['moved'] > 0 ? $this->getCoupon() : null];
  }

  protected function importOne(array $classic, bool $withSubscribers): array
  {
    global $wpdb;
    $converted = $this->getConverter()->convert($classic);
    $template = $this->getFrame()->getModule('template');
    if (!$template) {
      return ['cesId' => 0];
    }
    $name = $converted['name'] !== '' ? $converted['name'] : sprintf(__('Classic popup #%d', 'popup-by-supsystic'), (int) $classic['id']);
    $created = $template->getModel()->installTemplate($converted['package'], $name);
    $cesId = is_array($created) ? (int) ($created['popup_id'] ?? 0) : 0;
    if (!$cesId) {
      return ['cesId' => 0];
    }
    // Starts switched off: the Classic popup keeps showing until "Use the CES copy" (no popup shows twice)
    $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['active' => 0], ['id' => $cesId]);
    if (!empty($created['form_id'])) {
      $wpdb->update("{$wpdb->prefix}ppsgen_forms", ['name' => $name . ' — ' . __('form', 'popup-by-supsystic')], ['id' => (int) $created['form_id']]);
    }
    // View totals of the Classic popup
    $popupModel = $this->getFrame()->getModule('popup')->getModel();
    foreach (['total_views' => (int) ($classic['views'] ?? 0), 'unique_views' => (int) ($classic['unique_views'] ?? 0)] as $option => $value) {
      if ($value > 0) {
        $popupModel->updateOption($option, 'stats', $value, $cesId, 'popup', 'json');
      }
    }
    $converted['moved'][] = __('View statistics (totals)', 'popup-by-supsystic');
    $contacts = $withSubscribers ? $this->importSubscribers((int) $classic['id']) : ['created' => 0, 'linked' => 0, 'limit' => false];
    if ($contacts['created'] || $contacts['linked']) {
      $converted['moved'][] = sprintf(__('Subscribers → CES contacts (tag "%s")', 'popup-by-supsystic'), self::TAG);
    }
    return ['cesId' => $cesId, 'formId' => (int) ($created['form_id'] ?? 0), 'moved' => $converted['moved'], 'skipped' => $converted['skipped'], 'pro' => $converted['pro'] ?? [], 'contacts' => $contacts, 'cesEditUrl' => admin_url('admin.php?page=ppsgen&tab=popup_edit&id=' . $cesId)];
  }

  /** "Move again": the old CES copy and the form the move made for it (unless another popup uses that form now) */
  protected function deleteCesPopup(int $cesId, int $formId = 0): void
  {
    global $wpdb;
    $wpdb->delete("{$wpdb->prefix}ppsgen_popup_fields", ['popup_id' => $cesId]);
    $wpdb->delete("{$wpdb->prefix}ppsgen_popups", ['id' => $cesId]);
    if ($formId > 0) {
      $usedElsewhere = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_popup_fields WHERE type = 'form' AND settings LIKE %s", '%"form_id":"' . $formId . '"%'));
      if (!$usedElsewhere) {
        $wpdb->delete("{$wpdb->prefix}ppsgen_form_fields", ['form_id' => $formId]);
        $wpdb->delete("{$wpdb->prefix}ppsgen_forms", ['id' => $formId]);
      }
    }
  }

  /* ---------------------------------------------------------------- subscribers */

  /** Classic subscribers of this popup → CES contacts with the tag, quietly (no emails, no automations) */
  public function importSubscribers(int $classicId): array
  {
    global $wpdb;
    $out = ['created' => 0, 'linked' => 0, 'limit' => false];
    $table = $wpdb->prefix . 'pps_subscribers';
    if (!$this->tableExists($table)) {
      return $out;
    }
    $tagId = $this->getTagId();
    $emailField = (int) $wpdb->get_var("SELECT id FROM {$wpdb->prefix}ppsgen_contact_fields WHERE slug = 'email'");
    $limit = $this->isPro() ? 0 : self::FREE_CONTACT_LIMIT;
    $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT username, email, date_created FROM {$table} WHERE popup_id = %d ORDER BY id", $classicId), ARRAY_A);
    foreach ($rows as $row) {
      $email = sanitize_email((string) $row['email']);
      if (!is_email($email)) {
        continue;
      }
      $contactId = $emailField ? (int) $wpdb->get_var($wpdb->prepare("SELECT contact_id FROM {$wpdb->prefix}ppsgen_contact_field_values WHERE field_id = %d AND value = %s LIMIT 1", $emailField, $email)) : 0;
      if ($contactId) {
        $this->addTag($contactId, $tagId, (string) $row['date_created']);
        $out['linked']++;
        continue;
      }
      if ($limit && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_contacts") >= $limit) {
        $out['limit'] = true;
        break;
      }
      $values = ['email' => $email];
      if (trim((string) $row['username']) !== '') {
        $values['first_name'] = sanitize_text_field((string) $row['username']);
      }
      if ($this->createContact($values, $tagId, (string) $row['date_created'])) {
        $out['created']++;
      }
    }
    return $out;
  }

  protected function createContact(array $values, int $tagId, string $date): int
  {
    global $wpdb;
    $date = $date !== '' && $date !== '0000-00-00 00:00:00' ? $date : current_time('mysql');
    if (!$wpdb->insert("{$wpdb->prefix}ppsgen_contacts", ['wp_user_id' => 0, 'verified' => 0, 'created_at' => $date, 'updated_at' => $date])) {
      return 0;
    }
    $contactId = (int) $wpdb->insert_id;
    foreach ($values as $slug => $value) {
      $fieldId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_fields WHERE slug = %s", $slug));
      if ($fieldId) {
        $wpdb->replace("{$wpdb->prefix}ppsgen_contact_field_values", ['contact_id' => $contactId, 'field_id' => $fieldId, 'value' => (string) $value]);
        $wpdb->insert("{$wpdb->prefix}ppsgen_contact_fields_logs", ['contact_id' => $contactId, 'field_id' => $fieldId, 'field_before_value' => '', 'field_value' => (string) $value, 'initiator' => 'classic_import', 'updated_at' => $date]);
      }
    }
    $this->addTag($contactId, $tagId, $date);
    return $contactId;
  }

  protected function addTag(int $contactId, int $tagId, string $date = ''): void
  {
    global $wpdb;
    if ($contactId <= 0 || $tagId <= 0 || $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_to_tags WHERE contact_id = %d AND tag_id = %d", $contactId, $tagId))) {
      return;
    }
    $date = $date !== '' && $date !== '0000-00-00 00:00:00' ? $date : current_time('mysql');
    $wpdb->insert("{$wpdb->prefix}ppsgen_contact_to_tags", ['contact_id' => $contactId, 'tag_id' => $tagId, 'created_at' => $date]);
    $wpdb->insert("{$wpdb->prefix}ppsgen_contact_tags_logs", ['contact_id' => $contactId, 'tag_action' => 'added', 'tag_ids' => (string) $tagId, 'initiator' => 'classic_import', 'created_at' => $date]);
  }

  /* ---------------------------------------------------------------- which one shows on the site */

  /**
   * "Use the CES copy": the CES popup on, the Classic one off. $useCes false puts it back (Classic on, CES copy off).
   * Only the active flags change; both popups and their settings stay.
   */
  public function useCesCopy(int $classicId, bool $useCes): bool
  {
    global $wpdb;
    $map = $this->getMap();
    $cesId = (int) ($map[$classicId] ?? 0);
    if (!$cesId) {
      return false;
    }
    $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['active' => $useCes ? 1 : 0], ['id' => $cesId]);
    $wpdb->update($this->classicTable(), ['active' => $useCes ? 0 : 1], ['id' => $classicId]);
    // Links, menu items and shortcodes that open the popup follow it (and come back exactly)
    $links = $this->links();
    $this->lastLinks = $useCes ? $links->switchToCes($classicId, $cesId) : $links->backToClassic($classicId);
    return true;
  }
}
