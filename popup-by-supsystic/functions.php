<?php

if (!defined('ABSPATH')) {
  exit();
}

define('PPSGEN_VERSION', '2.3.3');
define('PPSGEN_DS', DIRECTORY_SEPARATOR);
define('PPSGEN_PLUGIN_NAME', 'ppsgen');
define('PPSGEN_PLUGIN_SHORTNAME', 'ppsgen');
define('PPSGEN_PLUGIN_DEBUG', false);
define('PPSGEN_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PPSGEN_PLUGIN_URL', plugin_dir_url(__FILE__));
define('PPSGEN_MODULES_URL', PPSGEN_PLUGIN_URL . 'modules' . '/');
define('PPSGEN_LEGACY_USER_OPTION', 'ppsgen_is_legacy_user');
define('PPSGEN_LEGACY_ACTIVE_OPTION', 'ppsgen_is_legacy_active');
define('PPSGEN_LEGACY_SWITCH_DISMISSED_OPTION', 'ppsgen_legacy_switch_dismissed');
define('PPSGEN_LEGACY_UPGRADE_MODAL_DISMISSED_META', 'ppsgen_legacy_upgrade_modal_dismissed_until');

if (!function_exists('ppsgen_esc_attr')) {
  function ppsgen_esc_attr($string)
  {
    echo esc_attr($string);
  }
}

if (!function_exists('ppsgenlog')) {
  function ppsgenlog($string)
  {
    if (!empty(PPSGEN_PLUGIN_DEBUG)) {
      ob_start();
      var_dump($string);
      error_log(ob_get_clean());
    }
  }
}

if (!function_exists('ppsgen_sanitize_eca_tracking_query_prefix')) {
  function ppsgen_sanitize_eca_tracking_query_prefix($prefix): string
  {
    $prefix = strtolower((string) $prefix);
    $prefix = preg_replace('/[^a-z0-9_]/', '', $prefix);
    $prefix = trim((string) $prefix, '_');
    if ($prefix === '' || in_array($prefix, ['ppsgen', 'eca', 'ppsgen_eca'], true)) {
      return '';
    }
    if (!preg_match('/^[a-z]/', $prefix)) {
      $prefix = 'p' . $prefix;
    }
    return substr($prefix, 0, 24);
  }
}

if (!function_exists('ppsgen_get_default_eca_tracking_query_prefix')) {
  function ppsgen_get_default_eca_tracking_query_prefix(): string
  {
    return 'x' . substr(hash('sha256', home_url('/') . '|' . wp_salt('auth')), 0, 10);
  }
}

if (!function_exists('ppsgen_get_eca_tracking_query_prefix')) {
  function ppsgen_get_eca_tracking_query_prefix($prefixOverride = ''): string
  {
    $override = ppsgen_sanitize_eca_tracking_query_prefix($prefixOverride);
    if ($override !== '') {
      return $override;
    }
    static $prefix = null;
    if ($prefix !== null) {
      return $prefix;
    }
    $prefix = '';
    global $wpdb;
    if (!empty($wpdb)) {
      $table = $wpdb->prefix . 'ppsgen_options';
      $tableExists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
      if ($tableExists === $table) {
        foreach (['eca', 'dashboard'] as $modSlug) {
          $stored = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$table} WHERE mod_slug = %s AND mod_obj_id = %d AND option_name = %s AND option_group = %s LIMIT 1",
            $modSlug,
            0,
            'eca_tracking_query_prefix',
            'options'
          ));
          $prefix = ppsgen_sanitize_eca_tracking_query_prefix($stored);
          if ($prefix !== '') {
            break;
          }
        }
      }
    }
    if ($prefix === '') {
      $prefix = ppsgen_get_default_eca_tracking_query_prefix();
    }
    return $prefix;
  }
}

if (!function_exists('ppsgen_get_eca_tracking_query_arg')) {
  function ppsgen_get_eca_tracking_query_arg(string $type, $prefixOverride = ''): string
  {
    $suffix = $type === 'unsubscribe' ? 'u' : 'a';
    return ppsgen_get_eca_tracking_query_prefix($prefixOverride) . '_' . $suffix;
  }
}

if (!function_exists('ppsgen_get_eca_tracking_request_key')) {
  function ppsgen_get_eca_tracking_request_key(string $type): string
  {
    $suffix = $type === 'unsubscribe' ? 'u' : 'a';
    $keys = [ppsgen_get_eca_tracking_query_arg($type)];
    $keys[] = $type === 'unsubscribe' ? 'ppsgen_eca_unsubscribe' : 'ppsgen_eca_action';
    foreach (array_unique($keys) as $key) {
      if (isset($_REQUEST[$key]) && $_REQUEST[$key] !== '') {
        return $key;
      }
    }
    foreach ($_REQUEST as $key => $value) {
      $key = (string) $key;
      if ($value === '' || !preg_match('/^[a-z][a-z0-9_]{0,24}_' . preg_quote($suffix, '/') . '$/', $key)) {
        continue;
      }
      return $key;
    }
    return '';
  }
}

if (!function_exists('ppsgen_get_eca_tracking_request_value')) {
  function ppsgen_get_eca_tracking_request_value(string $type): string
  {
    $key = function_exists('ppsgen_get_eca_tracking_request_key') ? ppsgen_get_eca_tracking_request_key($type) : '';
    if ($key !== '' && isset($_REQUEST[$key])) {
      return sanitize_text_field(wp_unslash($_REQUEST[$key]));
    }
    return '';
  }
}

if (!function_exists('ppsgen_request_has_eca_tracking_params')) {
  function ppsgen_request_has_eca_tracking_params(): bool
  {
    return ppsgen_get_eca_tracking_request_key('action') !== '' || ppsgen_get_eca_tracking_request_key('unsubscribe') !== '';
  }
}

if (!function_exists('ppsgen_legacy_table_exists')) {
  function ppsgen_legacy_table_exists(): bool
  {
    global $wpdb;
    $table = $wpdb->prefix . 'pps_modules';
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
  }
}

if (!function_exists('ppsgen_setup_legacy_flags')) {
  function ppsgen_setup_legacy_flags(): void
  {
    $legacyUser = get_option(PPSGEN_LEGACY_USER_OPTION, null);
    if ($legacyUser === null || $legacyUser === false) {
      $legacyUser = ppsgen_legacy_table_exists() ? 1 : 0;
      update_option(PPSGEN_LEGACY_USER_OPTION, $legacyUser, false);
    }

    $legacyActive = get_option(PPSGEN_LEGACY_ACTIVE_OPTION, null);
    if ($legacyActive === null || $legacyActive === false) {
      update_option(PPSGEN_LEGACY_ACTIVE_OPTION, !empty($legacyUser) ? 1 : 0, false);
    }
  }
}

if (!function_exists('ppsgen_is_legacy_user')) {
  function ppsgen_is_legacy_user(): bool
  {
    ppsgen_setup_legacy_flags();
    return (bool) get_option(PPSGEN_LEGACY_USER_OPTION, 0);
  }
}

if (!function_exists('ppsgen_is_legacy_active')) {
  function ppsgen_is_legacy_active(): bool
  {
    // Without Classic's code (2.3.0+: legacy/ removed, popups moved to CES) there is no Classic mode
    return ppsgen_is_legacy_user() && (bool) get_option(PPSGEN_LEGACY_ACTIVE_OPTION, 0) && ppsgen_legacy_code_exists();
  }
}

/**
 * CES runs in CES mode (not the Classic PopUp mode of old installs). Other Supsystic plugins (Contact Form) ask this to
 * leave out their Classic items (the "+ New" menu) while CES is the active builder; without CES the function is absent.
 */
if (!function_exists('ppsgen_is_ces_mode')) {
  function ppsgen_is_ces_mode(): bool
  {
    return !ppsgen_is_legacy_active();
  }
}

if (!function_exists('ppsgen_should_load_legacy_runtime')) {
  function ppsgen_should_load_legacy_runtime(): bool
  {
    // Older CES PRO builds ask this before loading their own legacy/ files: never true without Classic's code
    return ppsgen_is_legacy_user() && ppsgen_legacy_code_exists();
  }
}

/*
 * CES 2.3.0+ and CES PRO 2.3.0+ go together (user, 2026-12-03). With an older PRO (CES PRO 2.0–2.2 or Classic PopUp
 * PRO 1.x) this CES does not load the PRO modules (no mixed code runs) and asks to update PRO. PRO itself stays
 * switched on: its own updater (loaded by its main file) must keep running, or the PRO update would never arrive.
 * Only in builds without Classic's code (the 2.3.0 release), so development copies with legacy/ keep their PRO running.
 */
if (!defined('PPSGEN_PRO_MIN_VERSION')) {
  define('PPSGEN_PRO_MIN_VERSION', '2.3.0');
}

if (!function_exists('ppsgen_pro_plugin_file')) {
  function ppsgen_pro_plugin_file(): string
  {
    return 'popup-by-supsystic-pro/popup-by-supsystic-pro.php';
  }
}

if (!function_exists('ppsgen_installed_pro_version')) {
  /** Version of the installed PRO plugin ('' when it is not installed) */
  function ppsgen_installed_pro_version(): string
  {
    static $version = null;
    if ($version === null) {
      $file = WP_PLUGIN_DIR . '/' . ppsgen_pro_plugin_file();
      $version = '';
      if (is_file($file)) {
        $data = get_file_data($file, ['Version' => 'Version']);
        $version = trim((string) ($data['Version'] ?? ''));
      }
    }
    return $version;
  }
}

if (!function_exists('ppsgen_pro_incompatible')) {
  /** PRO is switched on but older than this CES needs: its modules are not loaded */
  function ppsgen_pro_incompatible(): bool
  {
    if (ppsgen_legacy_code_exists()) {
      return false;
    }
    if (!function_exists('is_plugin_active')) {
      require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $version = ppsgen_installed_pro_version();
    return $version !== '' && is_plugin_active(ppsgen_pro_plugin_file()) && version_compare($version, PPSGEN_PRO_MIN_VERSION, '<');
  }
}

if (!function_exists('ppsgen_pro_version_guard')) {
  /** admin_init: Classic PopUp PRO 1.x says "install the base plugin" once Classic's code is gone — replaced by ours */
  function ppsgen_pro_version_guard(): void
  {
    if (!ppsgen_legacy_code_exists()) {
      remove_action('admin_notices', 'popupBySupsysticProInstallBaseMsg');
    }
  }
}

if (!function_exists('ppsgen_pro_version_notice')) {
  function ppsgen_pro_version_notice(): void
  {
    if (!current_user_can('update_plugins') || !ppsgen_pro_incompatible()) {
      return;
    }
    $text = sprintf(
      /* translators: 1: installed PRO version, 2: required version */
      __('CES PRO %1$s is paused: this version of CES needs CES PRO %2$s or newer. Please update CES PRO to the latest version (your licence works for it) — your PRO features come back right after the update.', 'popup-by-supsystic'),
      ppsgen_installed_pro_version(),
      PPSGEN_PRO_MIN_VERSION
    );
    echo '<div class="notice notice-warning"><p>' . esc_html($text) . ' <a href="' . esc_url(admin_url('update-core.php')) . '">' . esc_html__('Updates', 'popup-by-supsystic') . '</a></p></div>';
  }
}

if (!function_exists('ppsgen_legacy_code_exists')) {
  /** Classic Popup's code was shipped up to 2.2.x; 2.3.0+ has none (kept for older CES PRO builds that ask) */
  function ppsgen_legacy_code_exists(): bool
  {
    return false;
  }
}

if (!function_exists('ppsgen_classic_switch_available')) {
  /**
   * The Classic PopUp admin can be switched on and off (CES up to 2.2.x on sites that came from Classic PopUp).
   * 2.3.0+ has no Classic code: every Classic popup is moved to CES, so the switch, its banners and the manual move
   * page are not shown.
   */
  function ppsgen_classic_switch_available(): bool
  {
    // 2.3.0: never, even where a legacy/ folder is still on disk (dev copies, a half-finished update) — the
    // "Prefer Classic PopUp? / Switch to Classic PopUp" banner and the Settings › Classic PopUp page are gone
    return false;
  }
}

// CES PRO license lifecycle (see ppsgen_get_pro_license_info):
// none    - PRO was never activated (or the stored data is invalid): PRO is fully gated.
// active  - valid license: full PRO.
// grace   - license expired less than PPSGEN_PRO_LICENSE_GRACE_DAYS ago: full PRO + renewal reminders. Only a license
//           that ran out gets it; a key the license server does not accept (lk_status "revoked") is frozen at once.
// expired - "frozen" mode: nothing breaks (front end, tracking, stats, emails, providers keep working),
//           but PRO items built before the freeze are view-only and anything new is Free-only.
//           No updates and no support until renewal.
if (!defined('PPSGEN_PRO_LICENSE_GRACE_DAYS')) {
  define('PPSGEN_PRO_LICENSE_GRACE_DAYS', 14);
}
if (!defined('PPSGEN_PRO_FREEZE_OPTION')) {
  define('PPSGEN_PRO_FREEZE_OPTION', 'ppsgen_pro_freeze');
}

if (!function_exists('ppsgen_get_pro_license_info')) {
  function ppsgen_get_pro_license_info(): array
  {
    $info = ['state' => 'none', 'date_end' => '', 'grace_end' => '', 'grace_days_left' => 0];
    if (!function_exists('is_plugin_active')) {
      require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    if (!is_plugin_active('popup-by-supsystic-pro/popup-by-supsystic-pro.php')) {
      return $info;
    }

    $data = get_option('ppsgen_pro_data');
    if (empty($data) || !is_array($data) || !in_array($data['lk_status'] ?? '', ['active', 'expired', 'revoked'], true)) {
      return $info;
    }

    foreach (['license_email', 'license_key', 'lk_date_start', 'lk_date_end', 'lk_code', 'lk_days', 'lk_parts', 'license_signature'] as $requiredKey) {
      if (!isset($data[$requiredKey])) {
        return $info;
      }
    }

    $signatureData = [
      'lk_status' => $data['lk_status'],
      'lk_date_start' => $data['lk_date_start'],
      'lk_date_end' => $data['lk_date_end'],
      'lk_code' => $data['lk_code'],
      'lk_days' => $data['lk_days'],
      'lk_parts' => $data['lk_parts'],
    ];
    $expectedSig = hash_hmac('sha256', json_encode($signatureData), (string) $data['license_key']);
    if (!hash_equals($expectedSig, (string) $data['license_signature'])) {
      return $info;
    }

    $today = strtotime(date('Y-m-d'));
    $dateEnd = strtotime((string) $data['lk_date_end']);
    if (empty($dateEnd)) {
      return $info;
    }
    $graceEnd = $dateEnd + PPSGEN_PRO_LICENSE_GRACE_DAYS * DAY_IN_SECONDS;
    $info['date_end'] = date('Y-m-d', $dateEnd);
    $info['grace_end'] = date('Y-m-d', $graceEnd);

    if ($data['lk_status'] === 'active' && $today <= $dateEnd) {
      $info['state'] = 'active';
    } elseif ($data['lk_status'] === 'revoked') {
      $info['state'] = 'expired';
    } elseif ($today <= $graceEnd) {
      $info['state'] = 'grace';
      $info['grace_days_left'] = (int) round(($graceEnd - $today) / DAY_IN_SECONDS);
    } else {
      $info['state'] = 'expired';
    }
    return $info;
  }
}

if (!function_exists('ppsgen_get_pro_license_state')) {
  function ppsgen_get_pro_license_state(): string
  {
    return ppsgen_get_pro_license_info()['state'];
  }
}

// Full PRO is available (valid license or grace period)
if (!function_exists('ppsgen_is_pro_license_active')) {
  function ppsgen_is_pro_license_active(): bool
  {
    return in_array(ppsgen_get_pro_license_state(), ['active', 'grace'], true);
  }
}

// License expired and the grace period is over: PRO keeps running, PRO editing is frozen
if (!function_exists('ppsgen_is_pro_license_frozen')) {
  function ppsgen_is_pro_license_frozen(): bool
  {
    return ppsgen_get_pro_license_state() === 'expired';
  }
}

// Free contact limit (Free-to-PRO model): Free stores every contact, but automations and newsletters
// only email the first 500 contacts by date added. Form emails (thank-you, owner alert) are not affected.
if (!defined('PPSGEN_FREE_REACHABLE_CONTACTS')) {
  define('PPSGEN_FREE_REACHABLE_CONTACTS', 500);
}

if (!function_exists('ppsgen_contact_limit_applies')) {
  function ppsgen_contact_limit_applies(): bool
  {
    // A lapsed (frozen) PRO licence keeps sending as in PRO: only editing PRO items is frozen
    if (function_exists('ppsgen_is_pro_license_frozen') && ppsgen_is_pro_license_frozen()) {
      $applies = false;
    } elseif (defined('PPSGEN_PRO_PLUGIN_NAME') || class_exists('FrameProPpsgen')) {
      $applies = false;
    } else {
      if (!function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
      }
      $applies = !is_plugin_active('popup-by-supsystic-pro/popup-by-supsystic-pro.php');
    }
    return (bool) apply_filters('ppsgen_contact_limit_applies', $applies);
  }
}

if (!function_exists('ppsgen_get_reachable_contact_ids')) {
  // The first 500 contacts by date added. Deleting contacts frees their places.
  function ppsgen_get_reachable_contact_ids(bool $refresh = false): array
  {
    static $ids = null;
    if ($ids === null || $refresh) {
      global $wpdb;
      $ids = array_flip(array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}ppsgen_contacts WHERE deleted_at IS NULL ORDER BY created_at ASC, id ASC LIMIT %d",
        PPSGEN_FREE_REACHABLE_CONTACTS
      ))));
    }
    return $ids;
  }
}

if (!function_exists('ppsgen_is_contact_reachable')) {
  function ppsgen_is_contact_reachable(int $contactId): bool
  {
    if (!ppsgen_contact_limit_applies()) {
      return true;
    }
    return isset(ppsgen_get_reachable_contact_ids()[$contactId]);
  }
}

if (!function_exists('ppsgen_get_contact_limit_status')) {
  function ppsgen_get_contact_limit_status(): array
  {
    global $wpdb;
    $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_contacts WHERE deleted_at IS NULL");
    $applies = ppsgen_contact_limit_applies();
    $limit = PPSGEN_FREE_REACHABLE_CONTACTS;
    return [
      'applies' => $applies,
      'limit' => $limit,
      'total' => $total,
      'reachable' => $applies ? min($total, $limit) : $total,
      'over' => $applies ? max(0, $total - $limit) : 0,
      // Warn from about 400 so the limit never comes as a cliff edge
      'warn' => $applies && $total >= (int) round($limit * 0.8),
      'percent' => $applies ? min(100, (int) round($total / $limit * 100)) : 0,
    ];
  }
}

if (!function_exists('ppsgen_contact_import_allows_new')) {
  // Bulk imports (CSV, existing WordPress users, past WooCommerce orders) stop at 500 contacts in total on Free.
  // Website capture and auto-import of new customers are never blocked.
  function ppsgen_contact_import_allows_new(): bool
  {
    if (!ppsgen_contact_limit_applies()) {
      return true;
    }
    global $wpdb;
    return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_contacts WHERE deleted_at IS NULL") < PPSGEN_FREE_REACHABLE_CONTACTS;
  }
}

if (!function_exists('ppsgen_get_contact_import_limit_message')) {
  function ppsgen_get_contact_import_limit_message(int $notImported): string
  {
    if (function_exists('ppsgen_track_gateway')) {
      ppsgen_track_gateway('import_limit');
    }
    // the import answer tells the page to open the PRO window (Import) after its notice (CES 2.3.0)
    $GLOBALS['ppsgen_pro_offer_after'] = 'import';
    return sprintf(
      /* translators: %d: number of contacts not imported */
      _n(
        "%d contact was not imported: Free brings in up to 500 contacts in total. You're bringing an existing list into CES — PRO handles lists of any size, with a 30-day money-back guarantee.",
        "%d contacts were not imported: Free brings in up to 500 contacts in total. You're bringing an existing list into CES — PRO handles lists of any size, with a 30-day money-back guarantee.",
        $notImported,
        'popup-by-supsystic'
      ),
      $notImported
    );
  }
}

if (!function_exists('ppsgen_get_pro_renew_url')) {
  function ppsgen_get_pro_renew_url(): string
  {
    return 'https://supsystic.com/plugins/wordpress-popup-plugin/?utm_source=ces_plugin&utm_medium=license&utm_campaign=renew_pro';
  }
}

// Wording of the "1 running automation" rule: Free is offered PRO, an expired (frozen) PRO license is offered a renewal
if (!function_exists('ppsgen_automation_limit_text')) {
  function ppsgen_automation_limit_text(string $key): string
  {
    if (function_exists('ppsgen_is_pro_license_frozen') && ppsgen_is_pro_license_frozen()) {
      $texts = [
        'conflict_save' => __('“%s” is running, and while your PRO licence is expired new automations run one at a time. Turn it off first, or renew your licence to run both. Nothing was saved.', 'popup-by-supsystic'),
        'conflict_play' => __('“%s” is running, and while your PRO licence is expired new automations run one at a time. Switch it off and run this play’s follow-up instead? Renew your licence to run both.', 'popup-by-supsystic'),
        'switch_title' => __('New automations run one at a time while your PRO licence is expired: turning this on switches off “%s”.', 'popup-by-supsystic'),
        'review_note' => __('New automations run one at a time while your PRO licence is expired. Nothing is deleted: switch it back on whenever you like, or renew your licence to run both.', 'popup-by-supsystic'),
        'held_title' => __('New automations run one at a time while your PRO licence is expired, and “%s” is the one running. People here wait at their current step and continue when you switch the other one off or renew your licence.', 'popup-by-supsystic'),
        'held_label' => __('Waiting · renew to run', 'popup-by-supsystic'),
        'home_held' => __('While your PRO licence is expired, new automations run one at a time, so only “%s” sends. People in the others wait at their step and nothing is lost.', 'popup-by-supsystic'),
        'badge' => __('%d of 1 new automation running', 'popup-by-supsystic'),
        'more_link' => __('Renew PRO to run them all', 'popup-by-supsystic'),
        'cta' => __('Renew licence', 'popup-by-supsystic'),
        'home_link' => __('Renew your licence →', 'popup-by-supsystic'),
      ];
    } else {
      $texts = [
        'conflict_save' => __('Free runs 1 automation at a time and “%s” is running. Turn it off first, or upgrade to PRO to run both. Nothing was saved.', 'popup-by-supsystic'),
        'conflict_play' => __('Free runs 1 automation at a time and “%s” is running. Switch it off and run this play’s follow-up instead? Upgrade to PRO to run both.', 'popup-by-supsystic'),
        'switch_title' => __('Free runs 1 automation at a time: turning this on switches off “%s”.', 'popup-by-supsystic'),
        'review_note' => __('Free runs 1 automation at a time. Nothing is deleted: switch it back on whenever you like, or run both with PRO.', 'popup-by-supsystic'),
        'held_title' => __('Free runs 1 automation at a time and “%s” is the one running. People here wait at their current step and continue when you switch the other one off or upgrade to PRO.', 'popup-by-supsystic'),
        'held_label' => __('Waiting · Free runs 1', 'popup-by-supsystic'),
        'home_held' => __('Free runs 1 automation at a time, so only “%s” sends. People in the others wait at their step and nothing is lost.', 'popup-by-supsystic'),
        'badge' => __('%d of 1 Free automation running', 'popup-by-supsystic'),
        // one CTA everywhere (CES 2.3.0); the link opens the PRO window (ppsgen_automation_limit_pro)
        'more_link' => ppsgen_pro_cta_text(),
        'cta' => ppsgen_pro_cta_text(),
        'home_link' => ppsgen_pro_cta_text(),
      ];
    }
    return $texts[$key] ?? '';
  }
}

// The one PRO button text: "Get CES PRO — $59/year" (price from the pricing config)
if (!function_exists('ppsgen_pro_cta_text')) {
  function ppsgen_pro_cta_text(): string
  {
    require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/pro_offer.php';
    $prices = CesProOfferPpsgen::prices();
    return sprintf(__('Get CES PRO — %s/year', 'popup-by-supsystic'), CesProOfferPpsgen::money($prices['ces']['year']));
  }
}

// The PRO window feature of the automation limit links ('' while an expired PRO licence is offered a renewal instead)
if (!function_exists('ppsgen_automation_limit_pro')) {
  function ppsgen_automation_limit_pro(): string
  {
    return function_exists('ppsgen_is_pro_license_frozen') && ppsgen_is_pro_license_frozen() ? '' : 'automations';
  }
}

if (!function_exists('ppsgen_automation_limit_url')) {
  function ppsgen_automation_limit_url(): string
  {
    if (function_exists('ppsgen_is_pro_license_frozen') && ppsgen_is_pro_license_frozen()) {
      return ppsgen_get_pro_renew_url();
    }
    return admin_url('admin.php?page=ppsgen&tab=settings_pro');
  }
}

// Free email branding (the Three B's "Burden"): every email CES sends on Free, and on an expired PRO license,
// carries a small footer. Active and grace-period PRO licenses send without it.
if (!function_exists('ppsgen_email_branding_applies')) {
  function ppsgen_email_branding_applies(): bool
  {
    $applies = !in_array(ppsgen_get_pro_license_state(), ['active', 'grace'], true);
    return (bool) apply_filters('ppsgen_email_branding_applies', $applies);
  }
}

if (!function_exists('ppsgen_get_email_branding_html')) {
  function ppsgen_get_email_branding_html(): string
  {
    if (!ppsgen_email_branding_applies()) {
      return '';
    }
    // The utm_medium=email_footer link also marks the footer, so it is never added twice
    return '<div style="display:block; position:relative;"><a href="https://supsystic.com/?utm_source=ces_plugin&amp;utm_medium=email_footer" style="display:block; position:relative; padding:10px; text-align:center; color:#9e9e9e; text-decoration:none; font-size:12px; font-weight:normal;">' . esc_html__("Powered by Supsystic's Customer Engagement System", 'popup-by-supsystic') . '</a></div>';
  }
}

if (!function_exists('ppsgen_get_pro_lockable_tables')) {
  function ppsgen_get_pro_lockable_tables(): array
  {
    return [
      'popup' => 'ppsgen_popups',
      'form' => 'ppsgen_forms',
      'eca_chain' => 'ppsgen_eca_chains',
      'eca_template' => 'ppsgen_eca_templates',
    ];
  }
}

// Items that already exist when the freeze starts are PRO items (view-only), items created later are Free items.
// The snapshot keeps the last ID of every lockable table at the freeze moment and is dropped after renewal.
if (!function_exists('ppsgen_sync_pro_freeze_snapshot')) {
  function ppsgen_sync_pro_freeze_snapshot(): array
  {
    $snapshot = get_option(PPSGEN_PRO_FREEZE_OPTION);
    $state = ppsgen_get_pro_license_state();
    if ($state !== 'expired') {
      // Only a renewal ends the freeze; a deactivated PRO addon keeps the snapshot for when it comes back
      if ($snapshot !== false && in_array($state, ['active', 'grace'], true)) {
        delete_option(PPSGEN_PRO_FREEZE_OPTION);
      }
      return [];
    }
    if (is_array($snapshot) && isset($snapshot['ids'])) {
      return $snapshot;
    }
    global $wpdb;
    $ids = [];
    foreach (ppsgen_get_pro_lockable_tables() as $type => $table) {
      $table = $wpdb->prefix . $table;
      $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
      $ids[$type] = $exists ? (int) $wpdb->get_var("SELECT MAX(id) FROM {$table}") : 0;
    }
    $snapshot = ['frozen_at' => current_time('mysql'), 'ids' => $ids];
    update_option(PPSGEN_PRO_FREEZE_OPTION, $snapshot, false);
    return $snapshot;
  }
}

if (!function_exists('ppsgen_is_pro_item_locked')) {
  function ppsgen_is_pro_item_locked(string $type, $id): bool
  {
    $id = (int) $id;
    if ($id <= 0) {
      return false;
    }
    $snapshot = ppsgen_sync_pro_freeze_snapshot();
    return !empty($snapshot['ids'][$type]) && $id <= (int) $snapshot['ids'][$type];
  }
}

if (!function_exists('ppsgen_get_pro_item_locked_message')) {
  function ppsgen_get_pro_item_locked_message(): string
  {
    return __('Your PRO licence has expired, so this PRO item is view-only. It keeps working on your site exactly as before. Renew your licence to edit it.', 'popup-by-supsystic');
  }
}

// Ajax guard for actions that modify a PRO item
if (!function_exists('ppsgen_reject_locked_pro_item')) {
  function ppsgen_reject_locked_pro_item(string $type, $id): void
  {
    if (ppsgen_is_pro_item_locked($type, $id)) {
      wp_send_json_error(['message' => ppsgen_get_pro_item_locked_message(), 'pro_locked' => 1]);
    }
  }
}

// Frozen PRO items stay view-only but can still be enabled or disabled: only the Enabled status is saved
if (!function_exists('ppsgen_save_locked_pro_item_status')) {
  function ppsgen_save_locked_pro_item_status(string $type, $id, $active): void
  {
    if (!ppsgen_is_pro_item_locked($type, $id)) {
      return;
    }
    $tables = ppsgen_get_pro_lockable_tables();
    if ($active !== null && in_array($type, ['popup', 'form', 'eca_chain'], true)) {
      global $wpdb;
      $id = (int) $id;
      $active = empty($active) ? 0 : 1;
      $table = $wpdb->prefix . $tables[$type];
      $wpdb->update($table, ['active' => $active], ['id' => $id]);
      if ($type === 'eca_chain') {
        $settings = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT settings FROM {$table} WHERE id = %d", $id)), true);
        if (is_array($settings)) {
          $settings['active'] = $active;
          $wpdb->update($table, ['settings' => wp_json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)], ['id' => $id]);
        }
        $wpdb->update($wpdb->prefix . 'ppsgen_eca_flow', ['active' => $active], ['chain_id' => $id]);
      }
    }
    wp_send_json_success([
      'message' => __('Only the Enabled status was saved: this PRO item is view-only while your licence is expired. Renew your licence to edit it.', 'popup-by-supsystic'),
      'pro_locked' => 1,
    ]);
  }
}

// Edit page of the current admin request: ['type' => ..., 'id' => ...] or null
if (!function_exists('ppsgen_get_pro_lockable_edit_page')) {
  function ppsgen_get_pro_lockable_edit_page(): ?array
  {
    if (!is_admin() || wp_doing_ajax()) {
      return null;
    }
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
    $tabs = [
      'popup_edit' => 'popup',
      'form_edit' => 'form',
      'eca_chain_edit' => 'eca_chain',
      'eca_template_edit' => 'eca_template',
    ];
    if ($page !== 'ppsgen' || empty($tabs[$tab])) {
      return null;
    }
    return ['type' => $tabs[$tab], 'id' => isset($_GET['id']) ? (int) $_GET['id'] : 0];
  }
}

// Frozen PRO + edit page of a PRO item: the page is rendered read-only
if (!function_exists('ppsgen_is_pro_locked_edit_page')) {
  function ppsgen_is_pro_locked_edit_page(): bool
  {
    $editPage = ppsgen_get_pro_lockable_edit_page();
    return !empty($editPage) && ppsgen_is_pro_item_locked($editPage['type'], $editPage['id']);
  }
}

// Frozen PRO + edit page of a new/Free item: PRO editing tools are not loaded (Free-only)
if (!function_exists('ppsgen_is_pro_editing_restricted')) {
  function ppsgen_is_pro_editing_restricted(): bool
  {
    if (!ppsgen_is_pro_license_frozen()) {
      return false;
    }
    $editPage = ppsgen_get_pro_lockable_edit_page();
    return !empty($editPage) && !ppsgen_is_pro_item_locked($editPage['type'], $editPage['id']);
  }
}

if (!function_exists('ppsgen_collect_background_asset_choices')) {
  function ppsgen_collect_background_asset_choices(string $baseDir, string $baseUrl, string $label): array
  {
    $baseDir = wp_normalize_path($baseDir);
    if (!is_dir($baseDir)) {
      return [];
    }

    $baseUrl = trailingslashit($baseUrl);
    $basePath = wp_parse_url($baseUrl, PHP_URL_PATH);
    $basePath = $basePath ? trailingslashit($basePath) : $baseUrl;
    $extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
    $items = [];
    $iterator = new RecursiveIteratorIterator(
      new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $fileInfo) {
      if (!$fileInfo->isFile()) {
        continue;
      }
      $extension = strtolower((string) $fileInfo->getExtension());
      if (!in_array($extension, $extensions, true)) {
        continue;
      }

      $filePath = wp_normalize_path($fileInfo->getPathname());
      $relative = ltrim(substr($filePath, strlen($baseDir)), '/');
      $relative = str_replace('\\', '/', $relative);
      $items[] = [
        'label' => $fileInfo->getBasename(),
        'source' => $label,
        'path' => $basePath . $relative,
        'preview' => $baseUrl . $relative,
      ];
    }

    usort($items, static function ($a, $b) {
      return strnatcasecmp(($a['source'] ?? '') . ($a['label'] ?? ''), ($b['source'] ?? '') . ($b['label'] ?? ''));
    });

    return $items;
  }
}

if (!function_exists('ppsgen_get_background_asset_choices')) {
  function ppsgen_get_background_asset_choices(): array
  {
    static $items = null;
    if ($items !== null) {
      return $items;
    }

    $items = ppsgen_collect_background_asset_choices(
      PPSGEN_PLUGIN_DIR . 'public/assets/img/bg',
      PPSGEN_PLUGIN_URL . 'public/assets/img/bg',
      __('Free backgrounds', 'popup-by-supsystic')
    );

    if (ppsgen_is_pro_license_active()) {
      $items = array_merge(
        $items,
        ppsgen_collect_background_asset_choices(
          WP_PLUGIN_DIR . '/popup-by-supsystic-pro/public/assets/img/bg',
          plugins_url('popup-by-supsystic-pro/public/assets/img/bg'),
          __('PRO backgrounds', 'popup-by-supsystic')
        )
      );
    }

    return $items;
  }
}

if (!function_exists('ppsgen_unique_name')) {
  /**
   * CES 2.3.0 names without a browser prompt: a new automation, newsletter, step, list or block gets its name at once
   * (it is renamed later in place). A name that is taken already gets " (2)", then " (3)" … (letter case does not count).
   */
  function ppsgen_unique_name(string $name, array $taken): string
  {
    $key = static function ($s): string {
      $s = trim((string) $s);
      return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    };
    $name = trim($name);
    $seen = [];
    foreach ($taken as $t) {
      $seen[$key($t)] = true;
    }
    if (!isset($seen[$key($name)])) {
      return $name;
    }
    for ($n = 2; isset($seen[$key($name . ' (' . $n . ')')]); $n++) {
    }
    return $name . ' (' . $n . ')';
  }
}

if (!function_exists('ppsgen_dated_name')) {
  /** "Automation — December 16, 2026": a label (with %s) and today in the site's date format */
  function ppsgen_dated_name(string $label): string
  {
    return sprintf($label, date_i18n((string) get_option('date_format', 'F j, Y')));
  }
}

if (!function_exists('ppsgen_send_webhook')) {
  /**
   * CES 2.3.0 webhooks (forms Free, automation steps PRO): one JSON POST. With a secret, X-CES-Secret carries it and
   * X-CES-Signature = sha256 HMAC of the body. wp_safe_remote_post: public addresses only. Returns ok / code / error.
   */
  function ppsgen_send_webhook(string $url, string $secret, array $payload): array
  {
    $url = esc_url_raw(trim($url), ['http', 'https']);
    if ($url === '') {
      return ['ok' => false, 'code' => 0, 'error' => 'no url'];
    }
    $body = (string) wp_json_encode($payload);
    $headers = ['Content-Type' => 'application/json; charset=utf-8', 'User-Agent' => 'CES-Webhook/' . (defined('PPSGEN_VERSION') ? PPSGEN_VERSION : '2')];
    if ($secret !== '') {
      $headers['X-CES-Secret'] = $secret;
      $headers['X-CES-Signature'] = 'sha256=' . hash_hmac('sha256', $body, $secret);
    }
    $r = wp_safe_remote_post($url, ['headers' => $headers, 'body' => $body, 'timeout' => 10, 'redirection' => 2]);
    if (is_wp_error($r)) {
      return ['ok' => false, 'code' => 0, 'error' => $r->get_error_message()];
    }
    $code = (int) wp_remote_retrieve_response_code($r);
    return ['ok' => $code >= 200 && $code < 300, 'code' => $code, 'error' => $code >= 200 && $code < 300 ? '' : 'HTTP ' . $code];
  }
}

if (!function_exists('ppsgen_render_smart_tag_chips')) {
  /** CES 2.3.0 smart tags under a builder text field ($target: the field name): a click puts the tag at the cursor */
  function ppsgen_render_smart_tag_chips(string $target): void
  {
    $tags = [
      '{{contact.first_name|there}}' => __('First name', 'popup-by-supsystic'),
      '{{utm.source|direct}}' => __('UTM source', 'popup-by-supsystic'),
      '{{utm.campaign}}' => __('UTM campaign', 'popup-by-supsystic'),
      '{{visitor.country|your country}}' => __('Country', 'popup-by-supsystic'),
      '{{product.name}}' => __('Product', 'popup-by-supsystic'),
      '{{cart.total}}' => __('Cart total', 'popup-by-supsystic'),
      '{{cart.left_for_free_shipping}}' => __('Left for free shipping', 'popup-by-supsystic'),
    ];
    echo '<div class="cesSmartChips" data-for="' . esc_attr($target) . '"><span class="cesSmartChipsHint">' . esc_html__('Smart tags:', 'popup-by-supsystic') . '</span>';
    foreach ($tags as $tag => $label) {
      echo '<button type="button" class="cesSmartChip" data-tag="' . esc_attr($tag) . '" title="' . esc_attr($tag) . '">' . esc_html($label) . '</button>';
    }
    echo '</div>';
  }
}

if (!function_exists('ppsgen_render_secret_input')) {
  /** CES 2.3.0: a secret (webhook) shown as dots, with an eye to show it; the saved value is the same */
  function ppsgen_render_secret_input($component, string $name, ?string $value = null): void
  {
    echo '<span class="cesSecret">';
    $params = ['type' => 'password', 'attrs' => 'autocomplete="new-password" spellcheck="false"'];
    if ($value !== null) {
      $params['value'] = $value;
    }
    $component->input($name, $params);
    echo '<button type="button" class="cesSecretEye" aria-label="' . esc_attr__('Show', 'popup-by-supsystic') . '" data-show="' . esc_attr__('Show', 'popup-by-supsystic') . '" data-hide="' . esc_attr__('Hide', 'popup-by-supsystic') . '"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button>';
    echo '</span>';
  }
}

if (!function_exists('ppsgen_render_form_partial_row')) {
  /** CES 2.3.0 (PRO): Form › Submit Options › "Save partly filled forms" (on Free a PRO setting) */
  function ppsgen_render_form_partial_row($component, array $settings, bool $pro): void
  {
    echo '<div class="ppsgenComponentRow' . ($pro ? '' : ' ppsgenExtFeature') . '"' . ($pro ? '' : ' data-ces-pro-set="partial_entries"') . '>';
    echo '<div class="ppsgenComponentLabel" data-notice-label="' . esc_attr__('Save partly filled forms', 'popup-by-supsystic') . '" data-notice-label-desc="' . esc_attr__('What a visitor types is kept even if they never press the button: Submits shows it with a "Partial" badge until they send. A typed email becomes a contact with the tag "form-partial", so an automation can follow up (Entry › Contact has tag form-partial). The send replaces the partial row.', 'popup-by-supsystic') . '"></div>';
    echo '<div class="ppsgenComponentOption">';
    $component->checkboxToggle('[partial_save]', ['checked' => (string) ($settings['partial_save'] ?? '0') === '1']);
    echo '</div></div>';
  }
}

if (!function_exists('ppsgen_render_form_watch_row')) {
  /** CES 2.3.0 (PRO, works with WooCommerce): Form › Submit Options › "Remember the product of the page" */
  function ppsgen_render_form_watch_row($component, array $settings, bool $pro): void
  {
    $value = (string) ($settings['watch_product'] ?? '');
    if (!class_exists('WooCommerce') && $value === '') {
      return;
    }
    echo '<div class="ppsgenComponentRow' . ($pro ? '' : ' ppsgenExtFeature') . '"' . ($pro ? '' : ' data-ces-pro-set="product_alerts" data-ces-pro-select="1"') . '>';
    echo '<div class="ppsgenComponentLabel" data-notice-label="' . esc_attr__('Remember the product of the page', 'popup-by-supsystic') . '" data-notice-label-desc="' . esc_attr__('A send on a product page keeps that product on the contact. An automation that starts on "a watched product is back in stock" or "the price of a watched product drops" then writes to them, with {{product.name}}, {{product.url}} and {{product.price}} in the email.', 'popup-by-supsystic') . '"></div>';
    echo '<div class="ppsgenComponentOption">';
    $component->select('[watch_product]', ['options' => ['' => __('Off', 'popup-by-supsystic'), 'stock' => __('For a back-in-stock alert', 'popup-by-supsystic'), 'price' => __('For a price drop alert', 'popup-by-supsystic')], 'selected' => $value]);
    echo '</div></div>';
  }
}

if (!function_exists('ppsgen_quiz_tag_on_send')) {
  /**
   * CES PRO 2.3.0 quiz: the popup's form was sent with the quiz score → the tag of the matching result (popup ›
   * Options › Quiz results) goes to the contact. The tag comes from the popup's own rules, never from the browser.
   */
  function ppsgen_quiz_tag_on_send(int $popupId, $score, string $email): void
  {
    if ($popupId <= 0 || !is_numeric($score) || !is_email($email) || !defined('PPSGEN_PRO_VERSION')) {
      return;
    }
    global $wpdb;
    $settings = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT settings FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $popupId)), true);
    $score = (float) $score;
    foreach ((array) ($settings['quiz_results'] ?? []) as $r) {
      if (!is_array($r) || (trim((string) ($r['from'] ?? '')) === '' && trim((string) ($r['to'] ?? '')) === '')) {
        continue;
      }
      $from = trim((string) ($r['from'] ?? '')) === '' ? -INF : (float) $r['from'];
      $to = trim((string) ($r['to'] ?? '')) === '' ? INF : (float) $r['to'];
      if ($score < $from || $score > $to) {
        continue;
      }
      $slug = sanitize_title((string) ($r['tag'] ?? ''));
      if ($slug === '') {
        return;
      }
      $frame = FramePpsgen::getInstance();
      $contact = $frame ? $frame->getModule('contact')->getModel() : null;
      $contactId = $contact ? (int) $contact->getContactIdByEmail($email) : 0;
      if (!$contactId) {
        return;
      }
      $tagId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_tags WHERE slug = %s", $slug));
      if (!$tagId) {
        $now = current_time('mysql');
        $wpdb->insert("{$wpdb->prefix}ppsgen_contact_tags", ['slug' => $slug, 'order_index' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $tagId = (int) $wpdb->insert_id;
      }
      if ($tagId && method_exists($contact, 'addContactTags')) {
        $contact->addContactTags([$tagId], $contactId, 'quiz');
      }
      return;
    }
  }
}

if (!function_exists('ppsgen_render_form_coupon_rows')) {
  /**
   * CES 2.3.0 (PRO, works with WooCommerce): Form › Submit Options › "Give a unique coupon" and its settings. Shown
   * when WooCommerce is active or the option is already on; on Free the switch is a PRO setting (Save says Needs PRO).
   */
  function ppsgen_render_form_coupon_rows($component, array $settings, string $sprefix, bool $pro): void
  {
    $on = (string) ($settings['coupon_on'] ?? '0') === '1';
    if (!class_exists('WooCommerce') && !$on) {
      return;
    }
    $toggle = esc_attr($sprefix . '[coupon_on]');
    $row = function (string $label, string $desc, callable $control, bool $sub = true) use ($toggle) {
      echo '<div class="ppsgenComponentRow"' . ($sub ? ' data-toggle-name="' . $toggle . '" data-toggle-val="1"' : '') . '>';
      echo '<div class="ppsgenComponentLabel" data-notice-label="' . esc_attr($label) . '"' . ($desc !== '' ? ' data-notice-label-desc="' . esc_attr($desc) . '"' : '') . '></div>';
      echo '<div class="ppsgenComponentOption">';
      $control();
      echo '</div></div>';
    };
    echo '<div class="ppsgenComponentRow' . ($pro ? '' : ' ppsgenExtFeature') . '"' . ($pro ? '' : ' data-ces-pro-set="unique_coupons"') . '>';
    echo '<div class="ppsgenComponentLabel" data-notice-label="' . esc_attr__('Give a unique coupon', 'popup-by-supsystic') . '" data-notice-label-desc="' . esc_attr__('Each send makes a WooCommerce coupon for the email given. Put {{coupon.code}} in the success message, in the popup (the "Unique coupon" block shows it after the send) and in the emails. A spin-to-win prize ("15% OFF", "$10 OFF", "Free shipping") sets the discount.', 'popup-by-supsystic') . '"></div>';
    echo '<div class="ppsgenComponentOption">';
    $component->checkboxToggle('[coupon_on]', ['checked' => $on, 'class' => 'data-option-toggle-trigger']);
    echo '</div></div>';
    $row(__('Discount', 'popup-by-supsystic'), '', function () use ($component, $settings) {
      echo '<div class="ppsgenComponentOptionInline">';
      $component->input('[coupon_amount]', ['type' => 'number', 'attrs' => 'min="0" step="1" style="max-width:110px"', 'value' => $component->value($settings['coupon_amount'] ?? null, '10')]);
      $component->select('[coupon_type]', ['options' => ['percent' => __('% off', 'popup-by-supsystic'), 'fixed' => __('Fixed amount off', 'popup-by-supsystic')], 'selected' => $component->value($settings['coupon_type'] ?? null, 'percent')]);
      echo '</div>';
    });
    $row(__('Valid for, days', 'popup-by-supsystic'), __('0 = no end date.', 'popup-by-supsystic'), function () use ($component, $settings) {
      $component->input('[coupon_days]', ['type' => 'number', 'attrs' => 'min="0" max="365" step="1"', 'value' => $component->value($settings['coupon_days'] ?? null, '7')]);
    });
    $row(__('Code prefix', 'popup-by-supsystic'), __('Letters and digits, e.g. WELCOME → WELCOME-7KQ2M9XA.', 'popup-by-supsystic'), function () use ($component, $settings) {
      $component->text('[coupon_prefix]', ['value' => $component->value($settings['coupon_prefix'] ?? null, 'WELCOME'), 'attrs' => 'maxlength="12" spellcheck="false"']);
    });
    $row(__('Free shipping', 'popup-by-supsystic'), __('The coupon also gives free shipping (with a "Free shipping" method that needs a coupon).', 'popup-by-supsystic'), function () use ($component, $settings) {
      $component->checkboxToggle('[coupon_free_shipping]', ['checked' => (string) ($settings['coupon_free_shipping'] ?? '0') === '1']);
    });
    $row(__('Only for this email', 'popup-by-supsystic'), __('WooCommerce checks the billing email at checkout.', 'popup-by-supsystic'), function () use ($component, $settings) {
      $component->checkboxToggle('[coupon_email_lock]', ['checked' => (string) ($settings['coupon_email_lock'] ?? '1') === '1']);
    });
    $row(__('One use', 'popup-by-supsystic'), __('Sending the form again with the same email gives the same code while it is unused.', 'popup-by-supsystic'), function () use ($component, $settings) {
      $component->checkboxToggle('[coupon_one_use]', ['checked' => (string) ($settings['coupon_one_use'] ?? '1') === '1']);
    });
  }
}

if (!function_exists('ppsgen_form_coupon')) {
  /**
   * CES 2.3.0 (PRO): the form's unique coupon for this send ('' when the form gives none). The same email gets its
   * unused, unexpired code again; a spin-to-win prize in the answers ("15% OFF", "$10 OFF", "Free shipping") sets
   * the discount.
   */
  function ppsgen_form_coupon(int $formId, array $settings, array $fields, int $popupId = 0): string
  {
    if ((string) ($settings['coupon_on'] ?? '0') !== '1' || !defined('PPSGEN_PRO_VERSION') || !class_exists('WC_Coupon')) {
      return '';
    }
    $email = sanitize_email((string) ($fields[$settings['form_logic_email_field'] ?? 'email'] ?? ($fields['email'] ?? '')));
    if (!is_email($email)) {
      return '';
    }
    $old = get_posts(['post_type' => 'shop_coupon', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'DESC', 'meta_query' => [['key' => '_ces_form', 'value' => (string) $formId], ['key' => '_ces_email', 'value' => strtolower($email)]]]);
    if ($old) {
      $c = new WC_Coupon((int) $old[0]);
      $expires = $c->get_date_expires();
      if ((!$c->get_usage_limit() || $c->get_usage_count() < $c->get_usage_limit()) && (!$expires || $expires->getTimestamp() > time())) {
        return strtoupper((string) $c->get_code());
      }
    }
    $o = [
      'email' => $email,
      'type' => ($settings['coupon_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent',
      'amount' => (float) ($settings['coupon_amount'] ?? 10),
      'days' => (int) ($settings['coupon_days'] ?? 7),
      'prefix' => (string) ($settings['coupon_prefix'] ?? 'WELCOME'),
      'free_shipping' => (string) ($settings['coupon_free_shipping'] ?? '0') === '1',
      'email_lock' => (string) ($settings['coupon_email_lock'] ?? '1') === '1',
      'one_use' => (string) ($settings['coupon_one_use'] ?? '1') === '1',
      'source' => 'form #' . $formId,
    ];
    // a prize won in the popup (spin to win, scratch card…) is written into the answers: it sets the discount only when
    // the answer names a prize this popup really shows (its own blocks, same discount). Anything else a visitor types
    // gets the form's own discount (old PRO calls without the popup: the popup the form was sent from)
    if ($popupId <= 0) {
      $popupId = absint($_POST['ppsgen_popup_id'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read inside the form submit, which checked its nonce
    }
    $prizes = ppsgen_prize_texts($popupId, $formId);
    foreach ($fields as $key => $value) {
      $text = is_array($value) ? implode(' ', array_filter($value, 'is_scalar')) : (string) $value;
      if ($text === '' || (stripos((string) $key, 'prize') === false && !preg_match('/\b(prize|won|win|you got)\b/i', $text))) {
        continue;
      }
      $offer = ppsgen_prize_offer($text);
      if ($offer['type'] === '' && !$offer['free_shipping']) {
        break;
      }
      // the same discount must be in a block of the popup that the answer quotes word for word
      $norm = mb_strtolower(ppsgen_prize_norm($text));
      $hasAmount = $offer['type'] === '';
      $hasShipping = !$offer['free_shipping'];
      foreach ($prizes as $p) {
        if (mb_strpos($norm, mb_strtolower($p)) === false) {
          continue;
        }
        $po = ppsgen_prize_offer($p);
        $hasAmount = $hasAmount || ($po['type'] === $offer['type'] && abs($po['amount'] - $offer['amount']) < 0.001);
        $hasShipping = $hasShipping || $po['free_shipping'];
      }
      if (!$hasAmount || !$hasShipping) {
        break;
      }
      if ($offer['free_shipping']) {
        $o['free_shipping'] = true;
      }
      if ($offer['type'] !== '') {
        $o['type'] = $offer['type'];
        $o['amount'] = $offer['amount'];
      } elseif ($offer['free_shipping'] && !preg_match('/\d/', $text)) {
        $o['amount'] = 0;
      }
      break;
    }
    if ($o['type'] === 'percent') {
      $o['amount'] = min(100.0, max(0.0, (float) $o['amount']));
    }
    $code = ppsgen_wc_make_coupon($o);
    if ($code !== '') {
      $id = wc_get_coupon_id_by_code($code);
      update_post_meta($id, '_ces_form', (string) $formId);
      update_post_meta($id, '_ces_email', strtolower($email));
    }
    return $code;
  }
}

if (!function_exists('ppsgen_client_ip')) {
  /**
   * The visitor's IP address for the rate limits (CES 2.3.0). A direct visit: REMOTE_ADDR, which a header cannot fake.
   * When REMOTE_ADDR is a proxy on the site's side (a private or reserved address, or Cloudflare's published ranges),
   * the address that proxy passed on: CF-Connecting-IP from Cloudflare; X-Forwarded-For read from the right (a proxy
   * adds the address it saw at the end, a visitor can only write at the start), skipping private, reserved and Cloudflare
   * hops; then X-Real-IP. A site whose proxy works another way sets it with the filter ppsgen_client_ip.
   */
  function ppsgen_client_ip(): string
  {
    $remote = isset($_SERVER['REMOTE_ADDR']) ? trim((string) $_SERVER['REMOTE_ADDR']) : '';
    $ip = filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '';
    $public = static function ($v) {
      return (bool) filter_var($v, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    };
    $header = static function ($name) {
      return isset($_SERVER[$name]) && is_string($_SERVER[$name]) ? $_SERVER[$name] : '';
    };
    $viaCloudflare = $ip !== '' && ppsgen_ip_is_cloudflare($ip);
    if ($ip !== '' && ($viaCloudflare || !$public($ip))) {
      $found = '';
      $cf = trim($header('HTTP_CF_CONNECTING_IP'));
      if ($viaCloudflare && $public($cf)) {
        $found = $cf;
      }
      if ($found === '') {
        foreach (array_reverse(array_map('trim', explode(',', $header('HTTP_X_FORWARDED_FOR')))) as $hop) {
          if ($public($hop) && !ppsgen_ip_is_cloudflare($hop)) {
            $found = $hop;
            break;
          }
        }
      }
      if ($found === '') {
        $real = trim($header('HTTP_X_REAL_IP'));
        $found = $public($real) ? $real : '';
      }
      if ($found !== '') {
        $ip = $found;
      }
    }
    return (string) apply_filters('ppsgen_client_ip', $ip, $remote);
  }
}

if (!function_exists('ppsgen_ip_is_cloudflare')) {
  /** Is the address one of Cloudflare's published ranges (cloudflare.com/ips) */
  function ppsgen_ip_is_cloudflare(string $ip): bool
  {
    $bin = @inet_pton($ip);
    if ($bin === false) {
      return false;
    }
    $ranges = strlen($bin) === 4
      ? ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22']
      : ['2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32'];
    foreach ($ranges as $range) {
      list($net, $bits) = explode('/', $range);
      $netBin = inet_pton($net);
      $bits = (int) $bits;
      $bytes = intdiv($bits, 8);
      if (substr($bin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
        continue;
      }
      $rest = $bits % 8;
      if ($rest === 0 || ((ord($bin[$bytes]) ^ ord($netBin[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0) {
        return true;
      }
    }
    return false;
  }
}

if (!function_exists('ppsgen_prize_norm')) {
  /** A prize text as a visitor's browser reads it: tags out, entities decoded, one space between words */
  function ppsgen_prize_norm(string $t): string
  {
    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($t), ENT_QUOTES, 'UTF-8')));
  }
}

if (!function_exists('ppsgen_prize_offer')) {
  /**
   * The discount a prize text names: ['type' => percent|fixed|'', 'amount', 'free_shipping']. A sum after "over",
   * "above", "from", "min", "spend" is a condition ("orders over $50"), not the prize.
   */
  function ppsgen_prize_offer(string $text): array
  {
    $o = ['type' => '', 'amount' => 0.0, 'free_shipping' => (bool) preg_match('/free\s+shipping/i', $text)];
    if (preg_match('/(\d{1,3})\s*%/', $text, $m)) {
      $o['type'] = 'percent';
      $o['amount'] = (float) $m[1];
      return $o;
    }
    $cond = '(?<!over |above |from |min |min\. |minimum |spend |spend over |orders of )';
    if (preg_match('/' . $cond . '(?:[$€£]\s*(\d{1,4})|\b(\d{1,4})\s*[$€£])/iu', $text, $m)) {
      $o['type'] = 'fixed';
      $o['amount'] = (float) ($m[1] !== '' ? $m[1] : $m[2]);
    }
    return $o;
  }
}

if (!function_exists('ppsgen_prize_texts')) {
  /**
   * The prizes a game popup offers, for a coupon from a visitor's answer. Only when the popup is on (or the main popup
   * of this A/B variant is), holds this form, and only from its game blocks — the wheel's prizes, the scratch card, the
   * cards, the deals, the advent doors — whose class the popup's own game script reads. Other texts of the popup
   * ("100% natural", "Up to 50% off") are never prizes. One line or "|" part each.
   */
  function ppsgen_prize_texts(int $popupId, int $formId): array
  {
    global $wpdb;
    if ($popupId <= 0 || $formId <= 0) {
      return [];
    }
    $popup = $wpdb->get_row($wpdb->prepare("SELECT id, settings, active FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $popupId), ARRAY_A);
    if (!$popup) {
      return [];
    }
    $on = (int) $popup['active'] === 1;
    if (!$on) {
      if (!class_exists('CesAbPpsgen') && is_file(PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php')) {
        require_once PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php';
      }
      $base = class_exists('CesAbPpsgen') ? (int) CesAbPpsgen::baseOf($popupId) : 0;
      $on = $base > 0 && (int) $wpdb->get_var($wpdb->prepare("SELECT active FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $base)) === 1;
    }
    if (!$on) {
      return [];
    }
    $settings = json_decode((string) $popup['settings'], true);
    $js = is_array($settings) && is_string($settings['custom_js'] ?? null) ? $settings['custom_js'] : '';
    $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT fkey, parent_key, type, settings FROM {$wpdb->prefix}ppsgen_popup_fields WHERE popup_id = %d", $popupId), ARRAY_A);
    $byKey = [];
    $hasForm = false;
    foreach ($rows as $i => $row) {
      $s = json_decode((string) $row['settings'], true);
      $rows[$i]['s'] = is_array($s) ? $s : [];
      $byKey[(string) $row['fkey']] = $rows[$i];
      if ($row['type'] === 'form' && (int) ($rows[$i]['s']['form_id'] ?? 0) === $formId) {
        $hasForm = true;
      }
    }
    if (!$hasForm || $js === '') {
      return [];
    }
    // the prize blocks of the game templates (spin wheel, scratch card, pick a card, daily deal, advent calendar)
    $game = ['ces-prize', 'ces-prizes', 'ces-ptext', 'ces-plabel', 'ces-card', 'ces-pcard', 'ces-deck', 'ces-pprize', 'ces-pwhat', 'ces-deal', 'ces-deals', 'ces-dtitle', 'ces-ddesc', 'ces-gifts-src'];
    $classes = function ($r) {
      return preg_split('/\s+/', trim((string) ($r['s']['class'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
    };
    $out = [];
    foreach ($rows as $row) {
      // the block, its parent or the one above: a game class the popup's script reads
      $chain = [$row];
      $up = $byKey[(string) $row['parent_key']] ?? null;
      if ($up) {
        $chain[] = $up;
        $up2 = $byKey[(string) $up['parent_key']] ?? null;
        if ($up2) {
          $chain[] = $up2;
        }
      }
      $isPrize = false;
      foreach ($chain as $r) {
        foreach ($classes($r) as $c) {
          if (in_array($c, $game, true) && preg_match('/\.' . preg_quote($c, '/') . '(?![\w-])/', $js)) {
            $isPrize = true;
          }
        }
      }
      if (!$isPrize) {
        continue;
      }
      // a card or a deal: its script joins the titles in it (not the code), e.g. "Free" + "shipping, any order"
      if (array_intersect($classes($row), ['ces-prize', 'ces-card', 'ces-pcard', 'ces-deal'])) {
        $words = [];
        foreach ($rows as $kid) {
          if ((string) $kid['parent_key'] === (string) $row['fkey'] && !preg_grep('/code/', $classes($kid))) {
            $w = ppsgen_prize_norm(is_scalar($kid['s']['title_text'] ?? null) ? (string) $kid['s']['title_text'] : '');
            if ($w !== '') {
              $words[] = $w;
            }
          }
        }
        $joined = implode(' ', $words);
        if ($joined !== '' && preg_match('/\d\s*%|[$€£]\s*\d|\d\s*[$€£]|free\s+shipping/i', $joined)) {
          $out[] = $joined;
        }
      }
      foreach (['title_text', 'html_textarea_content'] as $k) {
        $raw = is_scalar($row['s'][$k] ?? null) ? (string) $row['s'][$k] : '';
        foreach (preg_split('/<br\s*\/?>|<\/(?:p|div|li|h\d)>|\r?\n|\|/i', $raw) as $part) {
          $part = ppsgen_prize_norm($part);
          if ($part !== '' && preg_match('/\d\s*%|[$€£]\s*\d|\d\s*[$€£]|free\s+shipping/i', $part)) {
            $out[] = $part;
          }
        }
      }
    }
    return array_values(array_unique($out));
  }
}

if (!function_exists('ppsgen_coupon_until')) {
  /** "Valid until" date of a coupon in the site's date format ('' when it has no end) */
  function ppsgen_coupon_until(string $code): string
  {
    if ($code === '' || !class_exists('WC_Coupon')) {
      return '';
    }
    $date = (new WC_Coupon($code))->get_date_expires();
    return $date ? (string) date_i18n((string) get_option('date_format'), $date->getTimestamp()) : '';
  }
}

if (!function_exists('ppsgen_fill_coupon_email')) {
  /** {{coupon.code}} in an automation email: the contact's newest CES coupon */
  function ppsgen_fill_coupon_email($html, $contactId)
  {
    if (!is_string($html) || strpos($html, 'coupon.code') === false || !preg_match('/\{\{\s*coupon\.code/', $html)) {
      return $html;
    }
    global $wpdb;
    $email = (int) $contactId > 0 ? (string) $wpdb->get_var($wpdb->prepare("SELECT v.value FROM {$wpdb->prefix}ppsgen_contact_field_values v JOIN {$wpdb->prefix}ppsgen_contact_fields f ON f.id = v.field_id WHERE v.contact_id = %d AND f.slug = 'email' LIMIT 1", (int) $contactId)) : '';
    $code = '';
    if (is_email($email) && post_type_exists('shop_coupon')) {
      $ids = get_posts(['post_type' => 'shop_coupon', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'DESC', 'meta_query' => [['key' => '_ces_email', 'value' => strtolower($email)]]]);
      $code = $ids ? (string) get_the_title((int) $ids[0]) : '';
    }
    return preg_replace_callback('/\{\{\s*coupon\.code(?:\|([^}]*))?\s*\}\}/', function ($m) use ($code) {
      return $code !== '' ? esc_html(strtoupper($code)) : esc_html(trim((string) ($m[1] ?? '')));
    }, $html);
  }
  add_filter('ppsgen_eca_email_html', 'ppsgen_fill_coupon_email', 10, 2);
}

if (!function_exists('ppsgen_wc_make_coupon')) {
  /**
   * CES 2.3.0 (works with WooCommerce): a unique coupon. $o: email, type (percent|fixed), amount, days (0 = no end),
   * prefix, one_use (default on), email_lock (default on), free_shipping, source (a note in the coupon). Returns the
   * code, or '' without WooCommerce.
   */
  function ppsgen_wc_make_coupon(array $o): string
  {
    if (!class_exists('WC_Coupon') || !function_exists('wc_get_coupon_id_by_code')) {
      return '';
    }
    $prefix = strtoupper(substr((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($o['prefix'] ?? '')), 0, 12));
    $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($try = 0; $try < 5; $try++) {
      $rand = '';
      for ($i = 0; $i < 8; $i++) {
        $rand .= $abc[random_int(0, strlen($abc) - 1)];
      }
      $code = ($prefix !== '' ? $prefix . '-' : '') . $rand;
      if (!wc_get_coupon_id_by_code($code)) {
        break;
      }
    }
    $coupon = new WC_Coupon();
    $coupon->set_code($code);
    $coupon->set_discount_type(($o['type'] ?? 'percent') === 'fixed' ? 'fixed_cart' : 'percent');
    $coupon->set_amount(max(0, (float) ($o['amount'] ?? 10)));
    $days = (int) ($o['days'] ?? 0);
    if ($days > 0) {
      $coupon->set_date_expires(time() + $days * DAY_IN_SECONDS);
    }
    if (!isset($o['one_use']) || !empty($o['one_use'])) {
      $coupon->set_usage_limit(1);
      $coupon->set_usage_limit_per_user(1);
    }
    $email = sanitize_email((string) ($o['email'] ?? ''));
    if ((!isset($o['email_lock']) || !empty($o['email_lock'])) && is_email($email)) {
      $coupon->set_email_restrictions([$email]);
    }
    if (!empty($o['free_shipping'])) {
      $coupon->set_free_shipping(true);
    }
    $coupon->set_description('CES: ' . sanitize_text_field((string) ($o['source'] ?? 'unique coupon')) . ($email !== '' ? ' · ' . $email : ''));
    $coupon->save();
    return $coupon->get_id() ? $code : '';
  }
}

if (!function_exists('ppsgen_run_form_webhook')) {
  /**
   * WP-Cron (hook ppsgen_form_webhook, registered in pps.php so it runs in any cron request): one try of a queued
   * form webhook; a failure is tried again after 5 and 30 minutes; the last result is kept for the form's settings
   */
  function ppsgen_run_form_webhook($key, $attempt = 0): void
  {
    $key = (string) $key;
    $job = get_transient($key);
    if (!is_array($job) || empty($job['url'])) {
      return;
    }
    $r = ppsgen_send_webhook((string) $job['url'], (string) ($job['secret'] ?? ''), (array) ($job['payload'] ?? []));
    $attempt = (int) $attempt;
    update_option('ppsgen_form_webhook_last_' . (int) ($job['form_id'] ?? 0), ['ok' => !empty($r['ok']), 'code' => (int) $r['code'], 'error' => (string) $r['error'], 'time' => time(), 'attempt' => $attempt + 1], false);
    $retry = [300, 1800];
    if (!empty($r['ok']) || !isset($retry[$attempt])) {
      delete_transient($key);
      return;
    }
    wp_schedule_single_event(time() + $retry[$attempt], 'ppsgen_form_webhook', [$key, $attempt + 1]);
  }
}

if (!function_exists('ppsgen_webhook_clean_fields')) {
  /** Form answers for a webhook: uploaded files as their names only (never a temporary path) */
  function ppsgen_webhook_clean_fields(array $fields): array
  {
    $out = [];
    foreach ($fields as $k => $v) {
      if ((string) $k === '' || in_array((string) $k, ['unverified_submit', 'empty_field', 'partial_submit', 'partial_token'], true)) {
        continue;
      }
      if (is_array($v) && isset($v['tmp_name'])) {
        $v = $v['name'] ?? '';
      } elseif (is_array($v)) {
        $v = array_map(static function ($x) {
          return is_array($x) && isset($x['tmp_name']) ? ($x['name'] ?? '') : $x;
        }, $v);
      }
      $out[(string) $k] = $v;
    }
    return $out;
  }
}

if (!function_exists('ppsgen_render_background_image_picker')) {
  /**
   * CES 2.3.0 image picker (Design › Background image of popups, overlays and forms): a preview tile the picture fills,
   * Media Library / presets / Remove, and the path folded under "Image URL". The field keeps its name and value; the
   * script in ppsgen.backend.js fills the preview (classes ppsgenBgImageInput / ppsgenBgImagePreview / *Btn kept).
   */
  function ppsgen_render_background_image_picker($component, string $name, $value = ''): void
  {
    ?>
    <div class="ppsgenBgImagePicker cesImgPick">
      <div class="cesImgPickTile">
        <img class="ppsgenBgImagePreview" alt="" />
        <span class="cesImgPickEmpty"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><?php esc_html_e('No image yet', 'popup-by-supsystic'); ?></span>
        <button type="button" class="cesImgPickRemove" title="<?php esc_attr_e('Remove the image', 'popup-by-supsystic'); ?>" aria-label="<?php esc_attr_e('Remove the image', 'popup-by-supsystic'); ?>">&times;</button>
      </div>
      <div class="cesImgPickSide">
        <button type="button" class="ppsgenBgMediaBtn">
          <span class="dashicons dashicons-format-image" aria-hidden="true"></span>
          <?php esc_html_e('Media Library', 'popup-by-supsystic'); ?>
        </button>
        <button type="button" class="ppsgenBgAssetsBtn">
          <span class="dashicons dashicons-images-alt2" aria-hidden="true"></span>
          <?php esc_html_e('Choose from presets', 'popup-by-supsystic'); ?>
        </button>
        <button type="button" class="cesImgPickUrlToggle" aria-expanded="false"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span><?php esc_html_e('Image URL', 'popup-by-supsystic'); ?></button>
      </div>
      <div class="cesImgPickUrl" hidden>
        <?php $component->text($name, [
          'value' => $value,
          'attrs' => 'class="ppsgenBgImageInput" placeholder="https://… or /wp-content/…" spellcheck="false"',
        ]); ?>
      </div>
    </div>
    <?php
  }
}

if (!function_exists('ppsgen_render_background_image_props')) {
  /**
   * The settings under the image picker, labelled: Size / Repeat / Position in one row, Opacity as slider + value + %,
   * the colour laid over the image. Fields [<key>_bg_size|repeat|position|opacity|img_color] with their old values.
   */
  function ppsgen_render_background_image_props($component, string $key, array $design, string $colorDefault = 'rgba(255,255,255,0.2)'): void
  {
    $f = static function (string $part) use ($key): string {
      return '[' . $key . '_bg_' . $part . ']';
    };
    ?>
    <div class="cesImgProps">
      <label class="cesImgProp"><span><?php esc_html_e('Size', 'popup-by-supsystic'); ?></span>
        <?php $component->select($f('size'), [
          'options' => ['cover' => __('Fill', 'popup-by-supsystic'), 'contain' => __('Fit', 'popup-by-supsystic'), 'auto' => __('Original size', 'popup-by-supsystic')],
          'selected' => $component->value($design[$key . '_bg_size'] ?? null, 'cover'),
        ]); ?>
      </label>
      <label class="cesImgProp"><span><?php esc_html_e('Repeat', 'popup-by-supsystic'); ?></span>
        <?php $component->select($f('repeat'), [
          'options' => ['no-repeat' => __('No repeat', 'popup-by-supsystic'), 'repeat' => __('Tile', 'popup-by-supsystic'), 'repeat-x' => __('Across', 'popup-by-supsystic'), 'repeat-y' => __('Down', 'popup-by-supsystic')],
          'selected' => $component->value($design[$key . '_bg_repeat'] ?? null, 'no-repeat'),
        ]); ?>
      </label>
      <label class="cesImgProp"><span><?php esc_html_e('Position', 'popup-by-supsystic'); ?></span>
        <?php $component->select($f('position'), [
          'options' => ['center center' => __('Center', 'popup-by-supsystic'), 'top center' => __('Top', 'popup-by-supsystic'), 'bottom center' => __('Bottom', 'popup-by-supsystic'), 'left center' => __('Left', 'popup-by-supsystic'), 'right center' => __('Right', 'popup-by-supsystic')],
          'selected' => $component->value($design[$key . '_bg_position'] ?? null, 'center center'),
        ]); ?>
      </label>
    </div>
    <div class="cesImgRow cesImgOpacity">
      <span class="cesImgRowLabel"><?php esc_html_e('Opacity', 'popup-by-supsystic'); ?></span>
      <?php $component->number($f('opacity'), [
        'value' => $component->value($design[$key . '_bg_opacity'] ?? null, '100'),
        'attrs' => 'min="0" max="100" class="ppsgenW60"',
      ]); ?>
      <span class="cesImgPct">%</span>
    </div>
    <div class="cesImgRow cesImgTint">
      <span class="cesImgRowLabel"><?php esc_html_e('Colour over the image', 'popup-by-supsystic'); ?></span>
      <?php $component->colorpicker($f('img_color'), [
        'value' => $component->value($design[$key . '_bg_img_color'] ?? null, $colorDefault),
      ]); ?>
    </div>
    <?php
  }
}

if (!function_exists('ppsgen_is_legacy_switch_banner_dismissed')) {
  function ppsgen_is_legacy_switch_banner_dismissed(): bool
  {
    return (bool) get_option(PPSGEN_LEGACY_SWITCH_DISMISSED_OPTION, 0);
  }
}

if (!function_exists('ppsgen_dismiss_legacy_switch_banner')) {
  function ppsgen_dismiss_legacy_switch_banner(): bool
  {
    return update_option(PPSGEN_LEGACY_SWITCH_DISMISSED_OPTION, 1, false);
  }
}

if (!function_exists('ppsgen_should_show_legacy_upgrade_modal')) {
  function ppsgen_should_show_legacy_upgrade_modal(): bool
  {
    if (!ppsgen_is_legacy_admin_page() || !ppsgen_is_legacy_active() || !current_user_can('manage_options')) {
      return false;
    }
    if (!empty($_COOKIE['ppsgen_legacy_upgrade_modal_closed'])) {
      return false;
    }
    $dismissedUntil = (int) get_user_meta(get_current_user_id(), PPSGEN_LEGACY_UPGRADE_MODAL_DISMISSED_META, true);
    return $dismissedUntil < time();
  }
}

if (!function_exists('ppsgen_dismiss_legacy_upgrade_modal')) {
  function ppsgen_dismiss_legacy_upgrade_modal(): bool
  {
    return (bool) update_user_meta(get_current_user_id(), PPSGEN_LEGACY_UPGRADE_MODAL_DISMISSED_META, time() + DAY_IN_SECONDS);
  }
}

if (!function_exists('ppsgen_set_legacy_active')) {
  function ppsgen_set_legacy_active(bool $active): bool
  {
    if (!ppsgen_is_legacy_user()) {
      update_option(PPSGEN_LEGACY_ACTIVE_OPTION, 0, false);
      return false;
    }
    return update_option(PPSGEN_LEGACY_ACTIVE_OPTION, $active ? 1 : 0, false);
  }
}

if (!function_exists('ppsgen_redirect_legacy_plugin_activation_target')) {
  function ppsgen_redirect_legacy_plugin_activation_target(): void
  {
    if (!is_admin() || !current_user_can('activate_plugins')) {
      return;
    }
    if (($GLOBALS['pagenow'] ?? '') !== 'plugins.php' || ($_GET['action'] ?? '') !== 'activate' || empty($_GET['plugin'])) {
      return;
    }
    $plugin = sanitize_text_field(wp_unslash($_GET['plugin']));
    $replacements = [
      'popup-by-supsystic/legacy/pps.php' => 'popup-by-supsystic/pps.php',
      'popup-by-supsystic-pro/legacy/popup-by-supsystic-pro.php' => 'popup-by-supsystic-pro/popup-by-supsystic-pro.php',
    ];
    if (empty($replacements[$plugin])) {
      return;
    }
    $targetPlugin = $replacements[$plugin];
    $targetUrl = add_query_arg(
      [
        'action' => 'activate',
        'plugin' => $targetPlugin,
        '_wpnonce' => wp_create_nonce('activate-plugin_' . $targetPlugin),
      ],
      admin_url('plugins.php'),
    );
    wp_safe_redirect($targetUrl);
    exit;
  }
}

add_action('admin_init', 'ppsgen_redirect_legacy_plugin_activation_target', 1);

if (!function_exists('ppsgen_is_plugin_admin_page')) {
  function ppsgen_is_plugin_admin_page(): bool
  {
    if (empty($_GET['page'])) {
      return false;
    }
    $page = sanitize_key(wp_unslash($_GET['page']));
    return in_array($page, ['ppsgen', 'popup-wp-supsystic'], true);
  }
}

if (!function_exists('ppsgen_disable_wp_screen_meta')) {
  function ppsgen_disable_wp_screen_meta($screen): void
  {
    if (!ppsgen_is_plugin_admin_page()) {
      return;
    }
    add_filter('screen_options_show_screen', '__return_false', 1000);
    if (is_object($screen) && method_exists($screen, 'remove_help_tabs')) {
      $screen->remove_help_tabs();
    }
  }
}

add_action('current_screen', 'ppsgen_disable_wp_screen_meta', 1000);

if (!function_exists('ppsgen_hide_wp_screen_meta')) {
  function ppsgen_hide_wp_screen_meta(): void
  {
    if (!ppsgen_is_plugin_admin_page()) {
      return;
    }
    ?>
    <style>
      #screen-meta,
      #screen-meta-links {
        display: none !important;
      }
    </style>
    <?php
  }
}

add_action('admin_head', 'ppsgen_hide_wp_screen_meta', 1);

if (!function_exists('ppsgen_is_legacy_admin_page')) {
  function ppsgen_is_legacy_admin_page(): bool
  {
    if (empty($_GET['page'])) {
      return false;
    }
    return sanitize_key(wp_unslash($_GET['page'])) === 'popup-wp-supsystic';
  }
}

if (!function_exists('ppsgen_render_legacy_admin_switch_banner')) {
  function ppsgen_render_legacy_admin_switch_banner(): void
  {
    if (!ppsgen_is_legacy_admin_page() || !ppsgen_is_legacy_active() || !current_user_can('manage_options')) {
      return;
    }
    $showUpgradeModal = ppsgen_should_show_legacy_upgrade_modal();
    $nonce = wp_create_nonce('ppsgenAjaxNonce');
    $newAdminUrl = admin_url('admin.php?page=ppsgen&tab=dashboard&ppsgen_new_preview=1');
    $activateUrl = admin_url('admin.php?page=ppsgen&tab=dashboard&ppsgen_new_activated=1');
    ?>
    <div class="ppsgenLegacyAdminSwitchBanner">
      <div class="ppsgenLegacyAdminSwitchBannerText">
        <strong><?php esc_html_e('Classic PopUp is active', 'popup-by-supsystic'); ?></strong>
        <span><?php esc_html_e('Switch to the new Customer Engagement System – Popups, Forms, CRM & Automation admin panel when you are ready.', 'popup-by-supsystic'); ?></span>
      </div>
      <div class="ppsgenLegacyAdminSwitchBannerActions">
        <a class="ppsgenLegacyAdminSwitchLink" href="<?php echo esc_url($newAdminUrl); ?>">
          <span class="dashicons dashicons-visibility"></span>
          <?php esc_html_e('Preview new interface and features', 'popup-by-supsystic'); ?>
        </a>
        <button type="button" class="ppsgenLegacyAdminSwitchBtn ppsgenLegacyAdminActivateBtn">
          <span class="dashicons dashicons-migrate"></span>
          <?php esc_html_e('Activate new interface and features', 'popup-by-supsystic'); ?>
        </button>
      </div>
    </div>
    <?php if ($showUpgradeModal) { ?>
    <div class="ppsgenLegacyUpgradeModalOverlay" role="presentation">
      <div class="ppsgenLegacyUpgradeModal" role="dialog" aria-modal="true" aria-labelledby="ppsgenLegacyUpgradeModalTitle">
        <button type="button" class="ppsgenLegacyUpgradeModalClose" aria-label="<?php esc_attr_e('Close for today', 'popup-by-supsystic'); ?>">
          <span class="dashicons dashicons-no-alt"></span>
        </button>
        <div class="ppsgenLegacyUpgradeModalVisual" aria-hidden="true">
          <div class="ppsgenLegacyUpgradeModalIcon">
            <img src="<?php echo esc_url(PPSGEN_MODULES_URL . 'dashboard/assets/img/header-logo.webp'); ?>" alt="">
          </div>
          <div class="ppsgenLegacyUpgradeModalMetric">
            <strong>4-in-1</strong>
            <span><?php esc_html_e('Popups, Forms, CRM, Email', 'popup-by-supsystic'); ?></span>
          </div>
        </div>
        <div class="ppsgenLegacyUpgradeModalContent">
          <div class="ppsgenLegacyUpgradeModalEyebrow"><?php esc_html_e('A new Supsystic workspace is ready', 'popup-by-supsystic'); ?></div>
          <h2 id="ppsgenLegacyUpgradeModalTitle"><?php esc_html_e('Move faster with Customer Engagement System – Popups, Forms, CRM & Automation', 'popup-by-supsystic'); ?></h2>
          <p><?php esc_html_e('The new interface brings popups, forms, contacts, email campaigns, templates, statistics, and PRO tools into one clean workflow built for modern WordPress marketing.', 'popup-by-supsystic'); ?></p>
          <ul>
            <li><?php esc_html_e('Build conversion popups and forms with a faster visual editor.', 'popup-by-supsystic'); ?></li>
            <li><?php esc_html_e('Connect every submit to CRM contacts, tags, campaigns, and automations.', 'popup-by-supsystic'); ?></li>
            <li><?php esc_html_e('Keep your current Classic PopUp popups safe: after activation they will still work on the site and remain available for editing in Classic PopUp.', 'popup-by-supsystic'); ?></li>
          </ul>
          <div class="ppsgenLegacyUpgradeModalActions">
            <a class="ppsgenLegacyUpgradeModalBtn ppsgenLegacyUpgradeModalBtnSecondary" href="<?php echo esc_url($newAdminUrl); ?>">
              <span class="dashicons dashicons-visibility"></span>
              <?php esc_html_e('Preview new interface and features', 'popup-by-supsystic'); ?>
            </a>
            <button type="button" class="ppsgenLegacyUpgradeModalBtn ppsgenLegacyUpgradeModalBtnPrimary">
              <span class="dashicons dashicons-migrate"></span>
              <?php esc_html_e('Activate new interface and features', 'popup-by-supsystic'); ?>
            </button>
          </div>
          <p class="ppsgenLegacyUpgradeModalNote"><?php esc_html_e('You can switch back to Classic PopUp anytime from Settings › Classic PopUp.', 'popup-by-supsystic'); ?></p>
        </div>
      </div>
    </div>
    <?php } ?>
    <style>
      .ppsgenLegacyAdminSwitchBanner {
        position: sticky;
        top: 32px;
        z-index: 1000;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        min-height: 58px;
        margin: 12px 20px 16px 2px;
        padding: 12px 14px 12px 18px;
        border: 1px solid rgba(31, 94, 255, 0.18);
        border-radius: 8px;
        background: rgba(255, 255, 255, 0.96);
        box-shadow: 0 14px 32px rgba(25, 52, 110, 0.18);
        color: #172554;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
      }
      .folded .ppsgenLegacyAdminSwitchBanner,
      .auto-fold .ppsgenLegacyAdminSwitchBanner {
        margin-right: 20px;
      }
      .ppsgenLegacyAdminSwitchBannerText {
        display: flex;
        flex-direction: column;
        gap: 2px;
        min-width: 0;
      }
      .ppsgenLegacyAdminSwitchBannerText strong {
        font-size: 14px;
        line-height: 1.25;
      }
      .ppsgenLegacyAdminSwitchBannerText span {
        color: #52607a;
        font-size: 12px;
        font-weight: 600;
        line-height: 1.35;
      }
      .ppsgenLegacyAdminSwitchBannerActions {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        flex: 0 0 auto;
      }
      .ppsgenLegacyAdminSwitchLink,
      .ppsgenLegacyAdminSwitchBtn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        flex: 0 0 auto;
        min-height: 36px;
        padding: 0 13px;
        border: 1px solid #1f5eff;
        border-radius: 6px;
        cursor: pointer;
        font-size: 12px;
        font-weight: 800;
        line-height: 1;
        text-decoration: none;
      }
      .ppsgenLegacyAdminSwitchBtn {
        background: #1f5eff;
        color: #fff;
      }
      .ppsgenLegacyAdminSwitchLink {
        background: #eef4ff;
        color: #1f3f98;
        border-color: rgba(31, 94, 255, 0.22);
      }
      .ppsgenLegacyAdminSwitchBtn:hover {
        background: #174bd0;
        color: #fff;
      }
      .ppsgenLegacyAdminSwitchLink:hover {
        background: #e2ebff;
        color: #17337e;
      }
      .ppsgenLegacyAdminSwitchBtn[disabled] {
        cursor: wait;
        opacity: 0.72;
      }
      .ppsgenLegacyAdminSwitchLink .dashicons,
      .ppsgenLegacyAdminSwitchBtn .dashicons {
        width: 16px;
        height: 16px;
        font-size: 16px;
        line-height: 16px;
      }
      .ppsgenLegacyUpgradeModalOverlay {
        position: fixed;
        inset: 0;
        z-index: 1000000;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 34px 20px;
        background: rgba(7, 16, 35, 0.56);
        backdrop-filter: blur(8px);
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
      }
      .ppsgenLegacyUpgradeModal {
        position: relative;
        display: grid;
        grid-template-columns: 260px minmax(0, 1fr);
        width: min(860px, 100%);
        overflow: hidden;
        border: 1px solid rgba(255, 255, 255, 0.22);
        border-radius: 18px;
        background: #ffffff;
        box-shadow: 0 28px 80px rgba(3, 12, 30, 0.38);
        color: #172554;
      }
      .ppsgenLegacyUpgradeModalClose {
        position: absolute;
        top: 14px;
        right: 14px;
        z-index: 2;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        padding: 0;
        border: 1px solid rgba(23, 37, 84, 0.12);
        border-radius: 999px;
        background: #f8fafc;
        color: #334155;
        cursor: pointer;
      }
      .ppsgenLegacyUpgradeModalClose:hover {
        background: #eef4ff;
        color: #1f5eff;
      }
      .ppsgenLegacyUpgradeModalVisual {
        position: relative;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        min-height: 430px;
        padding: 34px 26px;
        background: linear-gradient(160deg, #16347d 0%, #1f5eff 58%, #31c7d4 100%);
        color: #ffffff;
      }
      .ppsgenLegacyUpgradeModalVisual::after {
        content: "";
        position: absolute;
        right: -60px;
        bottom: -70px;
        width: 220px;
        height: 220px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.22);
      }
      .ppsgenLegacyUpgradeModalIcon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 76px;
        height: 76px;
        border-radius: 18px;
        background: rgba(255, 255, 255, 0.94);
        box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.2);
      }
      .ppsgenLegacyUpgradeModalIcon img {
        display: block;
        width: 46px;
        height: 46px;
        object-fit: contain;
      }
      .ppsgenLegacyUpgradeModalMetric {
        position: relative;
        z-index: 1;
        display: flex;
        flex-direction: column;
        gap: 4px;
      }
      .ppsgenLegacyUpgradeModalMetric strong {
        font-size: 42px;
        line-height: 1;
      }
      .ppsgenLegacyUpgradeModalMetric span {
        max-width: 170px;
        font-size: 13px;
        font-weight: 700;
        line-height: 1.35;
        color: rgba(255, 255, 255, 0.86);
      }
      .ppsgenLegacyUpgradeModalContent {
        padding: 42px 42px 34px;
        min-width: 0;
      }
      .ppsgenLegacyUpgradeModalEyebrow {
        margin-bottom: 10px;
        color: #1f5eff;
        font-size: 12px;
        font-weight: 900;
        letter-spacing: .08em;
        text-transform: uppercase;
      }
      .ppsgenLegacyUpgradeModal h2 {
        margin: 0 28px 12px 0;
        color: #0f1f46;
        font-size: 30px;
        line-height: 1.12;
      }
      .ppsgenLegacyUpgradeModal p {
        margin: 0 0 14px;
        color: #475569;
        font-size: 14px;
        line-height: 1.62;
      }
      .ppsgenLegacyUpgradeModal ul {
        display: grid;
        gap: 9px;
        margin: 0 0 22px;
        padding: 0;
        list-style: none;
      }
      .ppsgenLegacyUpgradeModal li {
        position: relative;
        margin: 0;
        padding-left: 24px;
        color: #26344f;
        font-size: 13px;
        font-weight: 650;
        line-height: 1.45;
      }
      .ppsgenLegacyUpgradeModal li::before {
        content: "✓";
        position: absolute;
        left: 0;
        top: 0;
        color: #1f8f64;
        font-weight: 900;
      }
      .ppsgenLegacyUpgradeModalActions {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
        align-items: center;
      }
      .ppsgenLegacyUpgradeModalBtn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 44px;
        padding: 0 16px;
        border-radius: 8px;
        border: 1px solid rgba(31, 94, 255, 0.24);
        cursor: pointer;
        font-size: 13px;
        font-weight: 850;
        line-height: 1;
        text-decoration: none;
      }
      .ppsgenLegacyUpgradeModalBtnPrimary {
        background: #1f5eff;
        color: #ffffff;
        border-color: #1f5eff;
      }
      .ppsgenLegacyUpgradeModalBtnSecondary {
        background: #eef4ff;
        color: #1f3f98;
      }
      .ppsgenLegacyUpgradeModalBtn:hover {
        transform: translateY(-1px);
      }
      .ppsgenLegacyUpgradeModalBtnPrimary:hover {
        background: #174bd0;
        color: #ffffff;
      }
      .ppsgenLegacyUpgradeModalBtnSecondary:hover {
        background: #e2ebff;
        color: #17337e;
      }
      .ppsgenLegacyUpgradeModalBtn[disabled] {
        cursor: wait;
        opacity: 0.72;
      }
      .ppsgenLegacyUpgradeModalBtn .dashicons {
        width: 16px;
        height: 16px;
        font-size: 16px;
        line-height: 16px;
      }
      .ppsgenLegacyUpgradeModalNote {
        margin-top: 14px !important;
        color: #64748b !important;
        font-size: 12px !important;
      }
      @media screen and (max-width: 782px) {
        .ppsgenLegacyAdminSwitchBanner {
          top: 46px;
          margin: 10px 12px 14px 0;
          flex-direction: column;
          align-items: stretch;
        }
        .ppsgenLegacyAdminSwitchBannerActions {
          align-items: stretch;
        }
        .ppsgenLegacyAdminSwitchLink,
        .ppsgenLegacyAdminSwitchBtn {
          flex: 1 1 0;
          min-width: 0;
          padding: 0 10px;
          white-space: nowrap;
        }
        .ppsgenLegacyUpgradeModalOverlay {
          align-items: flex-start;
          overflow-y: auto;
          padding-top: 20px;
        }
        .ppsgenLegacyUpgradeModal {
          grid-template-columns: 1fr;
        }
        .ppsgenLegacyUpgradeModalVisual {
          min-height: 170px;
        }
        .ppsgenLegacyUpgradeModalContent {
          padding: 28px 22px 24px;
        }
        .ppsgenLegacyUpgradeModal h2 {
          font-size: 24px;
        }
        .ppsgenLegacyUpgradeModalActions,
        .ppsgenLegacyUpgradeModalBtn {
          width: 100%;
        }
      }
    </style>
    <script>
      (function () {
        var modal = document.querySelector('.ppsgenLegacyUpgradeModalOverlay');
        var closeBtn = document.querySelector('.ppsgenLegacyUpgradeModalClose');
        var activateBtns = document.querySelectorAll('.ppsgenLegacyAdminActivateBtn, .ppsgenLegacyUpgradeModalBtnPrimary');
        function postDashboardAction(actionName, extra, done, fail) {
          var data = new URLSearchParams();
          data.append('action', actionName);
          data.append('mod', 'dashboard');
          data.append('plugin', 'ppsgen');
          data.append('nonce_code', <?php echo wp_json_encode($nonce); ?>);
          Object.keys(extra || {}).forEach(function (key) {
            data.append(key, extra[key]);
          });
          fetch(ajaxurl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
            body: data.toString()
          }).then(done).catch(fail || function () {});
        }
        function closeForToday() {
          if (!modal) {
            return;
          }
          modal.style.display = 'none';
          postDashboardAction('dismissLegacyUpgradeModal', {}, function () {}, function () {
            document.cookie = 'ppsgen_legacy_upgrade_modal_closed=1; path=/; max-age=' + (60 * 60 * 24);
          });
        }
        if (modal && closeBtn) {
          closeBtn.addEventListener('click', closeForToday);
          modal.addEventListener('click', function (event) {
            if (event.target === modal) {
              closeForToday();
            }
          });
          document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' || event.keyCode === 27) {
              closeForToday();
            }
          });
        }
        activateBtns.forEach(function (activateBtn) {
          activateBtn.addEventListener('click', function () {
            activateBtns.forEach(function (btn) {
              btn.disabled = true;
            });
            postDashboardAction('toggleLegacyMode', {legacy_active: '0'}, function () {
              window.location.href = <?php echo wp_json_encode($activateUrl); ?>;
            }, function () {
              activateBtns.forEach(function (btn) {
                btn.disabled = false;
              });
            });
          });
        });
      }());
    </script>
    <?php
  }
}

if (!function_exists('ppsgen_hide_inactive_mode_admin_menu')) {
  function ppsgen_hide_inactive_mode_admin_menu(): void
  {
    if (!is_admin()) {
      return;
    }
    if (ppsgen_is_legacy_active()) {
      remove_menu_page('ppsgen');
      // The page still opens (Classic PopUp links to it), but without its menu entry WordPress finds no title for
      // it and passes null to strip_tags() in admin-header.php (deprecated since PHP 8.1)
      add_action('current_screen', function () {
        global $title;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which screen is open
        if (empty($title) && isset($_GET['page']) && $_GET['page'] === 'ppsgen') {
          // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the admin page title WordPress lacks here
          $title = __('Customer Engagement System', 'popup-by-supsystic');
        }
      });
      return;
    }
    if (ppsgen_is_legacy_user()) {
      remove_menu_page('popup-wp-supsystic');
    }
  }
}

// ECA background tasks. The schedules are always registered, not only when the ECA module is loaded:
// WordPress drops a recurring event whose schedule it does not know, which used to wipe every plugin task
// on the first cron run without PRO (license 'none'). Free and PRO (ecaExt) run the same tasks under their own hooks.
if (!function_exists('ppsgen_get_eca_cron_map')) {
  function ppsgen_get_eca_cron_map(): array
  {
    return [
      'free' => [
        'ppsgen_cron_eca_runEcaFlowCron' => ['ppsgen_eca_flow', 55, 'ECA Flow', 0],
        'ppsgen_cron_eca_runEcaApplyChainToContactsCron' => ['ppsgen_eca_chain', 50, 'ECA Apply Campaign', 1],
        'ppsgen_cron_eca_runEcaSendEmailCron' => ['ppsgen_eca_email', 60, 'ECA Send Email', 2],
        'ppsgen_cron_eca_runEcaAutoBounceCron' => ['ppsgen_eca_auto_bounce', 60, 'ECA Auto Bounce', 3],
      ],
      'pro' => [
        'ppsgen_cron_ecaExt_runEcaFlowCron' => ['ppsgen_eca_pro_flow', 55, 'ECA PRO Flow', 0],
        'ppsgen_cron_ecaExt_runEcaApplyChainToContactsCron' => ['ppsgen_eca_pro_chain', 50, 'ECA PRO Apply Chain', 1],
        'ppsgen_cron_ecaExt_runEcaSendEmailCron' => ['ppsgen_eca_pro_email', 60, 'ECA PRO Send Email', 2],
        'ppsgen_cron_ecaExt_runEcaAutoBounceCron' => ['ppsgen_eca_pro_auto_bounce', 60, 'ECA PRO Auto Bounce', 3],
      ],
    ];
  }
}

if (!function_exists('ppsgen_register_eca_cron_schedules')) {
  function ppsgen_register_eca_cron_schedules($schedules)
  {
    foreach (ppsgen_get_eca_cron_map() as $hooks) {
      foreach ($hooks as $hook) {
        if (!isset($schedules[$hook[0]])) {
          $schedules[$hook[0]] = ['interval' => $hook[1], 'display' => $hook[2]];
        }
      }
    }
    return $schedules;
  }
}

// Keeps exactly one set of tasks scheduled: PRO's while a PRO license is present (active, grace or frozen),
// Free's otherwise. Runs on every request, so tasks come back without anyone opening the admin.
if (!function_exists('ppsgen_repair_eca_cron_events')) {
  function ppsgen_repair_eca_cron_events(): void
  {
    if (!function_exists('wp_next_scheduled')) {
      return;
    }
    $map = ppsgen_get_eca_cron_map();
    $usePro = ppsgen_get_pro_license_state() !== 'none';
    foreach ($map[$usePro ? 'free' : 'pro'] as $hookName => $hook) {
      if (wp_next_scheduled($hookName)) {
        wp_clear_scheduled_hook($hookName);
      }
    }
    foreach ($map[$usePro ? 'pro' : 'free'] as $hookName => $hook) {
      if (!wp_next_scheduled($hookName)) {
        wp_schedule_event(time() + $hook[3], $hook[0], $hookName);
      }
    }
  }
}

// Default validation rule of the CRM name fields: letters of any alphabet (with accents), spaces, hyphens and
// apostrophes (' and ’), e.g. "José", "Ольга Петрова", "Anne-Marie", "O’Brien". To change it, edit the brackets here
// (write "-" as "\-": browsers compile the HTML pattern with the "v" flag). Fields that still hold an older default
// get the new rule on the next admin page load (InstallerPpsgen::maybeMigrateNameRule); custom rules stay.
if (!defined('PPSGEN_NAME_PATTERN')) {
  define('PPSGEN_NAME_PATTERN', '^[\p{L}\p{M} \'’\-]{1,255}$');
}

if (!function_exists('ppsgen_contact_entry_chains')) {
  /**
   * CES 2.3.0 form "What to do with the contact": the automations a form's tags / manual lists can start — those whose
   * entry has tag rules or "Contact is on list" (not newsletters, not the ones started by an event), for the
   * read-only "Starts: …" line (computed in the editor from the picked tags and lists)
   */
  function ppsgen_contact_entry_chains(): array
  {
    global $wpdb;
    $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
    $eca = $frame ? $frame->getModule('eca') : null;
    if (!$eca) {
      return [];
    }
    $skip = method_exists($eca->getModel(), 'getNewsletterIds') ? array_map('intval', (array) $eca->getModel()->getNewsletterIds()) : [];
    $out = [];
    foreach ((array) $wpdb->get_results("SELECT id, name, active, settings FROM {$wpdb->prefix}ppsgen_eca_chains ORDER BY id", ARRAY_A) as $c) {
      if (in_array((int) $c['id'], $skip, true)) {
        continue;
      }
      $set = json_decode((string) $c['settings'], true);
      $set = is_array($set) ? $set : [];
      if (!empty($set['entry_event'])) {
        continue;
      }
      $tags = $set['entry_tag_yes'] ?? [];
      $tags = array_values(array_filter(array_map('strval', array_map('intval', is_array($tags) ? $tags : explode(',', (string) $tags)))));
      $list = sanitize_key((string) ($set['entry_list_id'] ?? ''));
      if (!$tags && $list === '') {
        continue;
      }
      $out[] = [
        'id' => (int) $c['id'],
        'name' => (string) $c['name'],
        'url' => admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . (int) $c['id']),
        'active' => !empty($c['active']),
        'tags' => $tags,
        'cond' => ($set['entry_tag_yes_condition'] ?? 'or') === 'and' ? 'and' : 'or',
        'list' => $list,
      ];
    }
    return $out;
  }
}

if (!function_exists('ppsgen_field_options')) {
  /**
   * CES 2.3.0: a choice field's options (checkbox / radio / select) as one "key => option" map. Older installs wrote the
   * default "User Agreement" field's options wrapped in a list ([{"key_…": {"value": …}}]), so its choice never
   * matched and a form with it could not be sent. Both shapes are read the same; nothing stored is rewritten here (the
   * plain shape is written the next time the field or the form is saved).
   */
  function ppsgen_field_options($options): array
  {
    if (!is_array($options)) {
      return [];
    }
    if ($options && array_keys($options) === range(0, count($options) - 1)) {
      $merged = [];
      foreach ($options as $el) {
        // a plain list of options ({value, label}) stays as it is
        if (!is_array($el) || !$el || array_key_exists('value', $el) || array_key_exists('label', $el)) {
          return $options;
        }
        foreach ($el as $k => $o) {
          if (!is_array($o) || !array_key_exists('value', $o)) {
            return $options;
          }
          $merged[$k] = $o;
        }
      }
      return $merged;
    }
    return $options;
  }
}

if (!function_exists('ppsgen_name_pattern_stored')) {
  // The default name rule as written into field settings: plain backslashes, not the editor's "@@BL@@" codes, so the
  // server check of CES 2.1.0 (which does not decode them) still accepts names if a site rolls back after the update
  function ppsgen_name_pattern_stored(): string
  {
    return PPSGEN_NAME_PATTERN;
  }
}

if (!function_exists('ppsgen_upgrade_name_rule_settings')) {
  // Field settings JSON → the same JSON with an old shipped default name rule replaced by PPSGEN_NAME_PATTERN.
  // Only exact old defaults are replaced, so a custom rule stays; the old "a-Z letters" tooltip goes with it.
  function ppsgen_upgrade_name_rule_settings(string $json): string
  {
    if ($json === '' || strpos($json, '"pattern"') === false) {
      return $json;
    }
    $settings = json_decode($json, true);
    if (!is_array($settings) || !isset($settings['pattern']) || !is_string($settings['pattern'])) {
      return $json;
    }
    $rule = strtr($settings['pattern'], ['@@BL@@' => '\\', '@@SQ@@' => "'", '@@DQ@@' => '"']);
    // ASCII defaults of CES ≤ 2.1.0 and of template packages, plus the letters-and-spaces rule used before hyphens/apostrophes
    $oldDefaults = ['^[a-zA-Z]{1,255}$', '^[a-zA-Z ]{1,255}$', '^[\p{L}\p{M} ]{1,255}$'];
    if ($rule === PPSGEN_NAME_PATTERN || !in_array($rule, $oldDefaults, true)) {
      return $json;
    }
    $replace = ['"pattern":' . wp_json_encode($settings['pattern']) => '"pattern":' . wp_json_encode(ppsgen_name_pattern_stored())];
    $settings['pattern'] = ppsgen_name_pattern_stored();
    $titles = [
      'Enter your first name from 1 to 255 symbols support a-Z letters' => 'Enter your first name',
      'Enter your last name from 1 to 255 symbols support a-Z letters' => 'Enter your last name',
      'Enter your name from 1 to 255 symbols support a-Z letters and space symbol' => 'Enter your name',
    ];
    foreach ($titles as $oldTitle => $newTitle) {
      // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- the old default tooltips, as translated at install
      if (isset($settings['title']) && ($settings['title'] === $oldTitle || $settings['title'] === __($oldTitle, 'popup-by-supsystic'))) {
        // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
        $replace['"title":' . wp_json_encode($settings['title'])] = '"title":' . wp_json_encode(__($newTitle, 'popup-by-supsystic'));
        $settings['title'] = __($newTitle, 'popup-by-supsystic');
        break;
      }
    }
    // Change only these values and keep the rest of the stored JSON byte for byte; re-encode if the JSON is written differently
    $count = 0;
    $out = $json;
    foreach ($replace as $from => $to) {
      $out = str_replace($from, $to, $out, $n);
      $count += $n;
    }
    return $count === count($replace) ? $out : (string) wp_json_encode($settings);
  }
}


/**
 * B224 (CES 2.3.0): a new form or popup starts with empty statistics. The id of a deleted form / popup can be given
 * again (the database hands out the next id after the highest one left, e.g. after a restart or a database move), and
 * what was kept under that id outlived the deleted object: its views, submits, A/B setup, day-by-day counts and form
 * logic showed on the new one. Called right after the new row is added, before it writes anything of its own.
 */
function ppsgen_reset_new_object(string $kind, int $id): void
{
  global $wpdb;
  if ($id <= 0 || !in_array($kind, ['form', 'popup'], true)) {
    return;
  }
  $p = $wpdb->prefix;
  $wpdb->delete("{$p}ppsgen_options", ['mod_slug' => $kind, 'mod_obj_id' => $id]);
  $tables = $kind === 'form'
    ? ['ppsgen_form_fields' => 'form_id', 'ppsgen_form_submits' => 'form_id', 'ppsgen_form_conditional_logic' => 'form_id', 'ppsgen_temp_users' => 'form_id']
    : ['ppsgen_popup_fields' => 'popup_id', 'ppsgen_popup_submits' => 'popup_id', 'ppsgen_popup_daily' => 'popup_id'];
  foreach ($tables as $table => $column) {
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($p . $table))) === $p . $table) {
      $wpdb->delete($p . $table, [$column => $id]);
    }
  }
  CesStatsPpsgen::delete($kind === 'form' ? 'f' : 'p', $id);
}

if (!function_exists('ppsgen_tag_line_html')) {
  /**
   * CES 2.3.0 (B202, B229): a contact's tags in one row in the lists (Contacts › All contacts, Automations › Contacts):
   * the first 3 chips, then "+N" that carries the whole list (data-tags, title) for its popover
   * (ppsgen.backend.tagrow.js). The other tags are not in the page as chips and nothing is measured in the browser, so a
   * list of thousands of contacts with dozens of tags each loads like a plain table.
   */
  function ppsgen_tag_line_html(array $tags, int $shown = 3): string
  {
    $tags = array_values(array_filter(array_map('strval', $tags), 'strlen'));
    if (!$tags) {
      return '<span class="cesDash">—</span>';
    }
    $html = '<span class="cesTagLine">';
    foreach (array_slice($tags, 0, $shown) as $tag) {
      $html .= '<span class="cesTagChip" title="' . esc_attr($tag) . '">' . esc_html($tag) . '</span>';
    }
    $rest = count($tags) - $shown;
    if ($rest > 0) {
      $all = implode(', ', $tags);
      $html .= '<button type="button" class="cesTagMore" aria-haspopup="dialog" aria-expanded="false" data-tags="' . esc_attr((string) wp_json_encode($tags)) . '" title="' . esc_attr($all) . '" aria-label="' . esc_attr(count($tags) . ': ' . $all) . '">+' . $rest . '</button>';
    }
    return $html . '</span>';
  }
}

// B232 (CES 2.3.0): each admin list's "Sort" menu remembers the choice per WordPress user (user meta
// ppsgen_list_sort, one entry per list); saved by wp_ajax_ppsgen_save_list_sort from ppsgen.backend.lists.js
if (!function_exists('ppsgen_list_sort_select')) {
  function ppsgen_list_sort_select(string $list, array $options): void
  {
    $saved = get_user_meta(get_current_user_id(), 'ppsgen_list_sort', true);
    $choice = is_array($saved) && isset($saved[$list], $options[$saved[$list]]) ? (string) $saved[$list] : (string) array_key_first($options);
    echo '<select class="cesListSort" data-list="' . esc_attr($list) . '" aria-label="' . esc_attr__('Sort', 'popup-by-supsystic') . '">';
    foreach ($options as $value => $label) {
      echo '<option value="' . esc_attr((string) $value) . '"' . selected($choice, (string) $value, false) . '>' . esc_html((string) $label) . '</option>';
    }
    echo '</select>';
  }
}

if (!function_exists('ppsgen_ajax_save_list_sort')) {
  function ppsgen_ajax_save_list_sort(): void
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above
    $list = sanitize_key(wp_unslash((string) ($_POST['list'] ?? '')));
    $sort = sanitize_key(wp_unslash((string) ($_POST['sort'] ?? '')));
    // phpcs:enable
    if ($list === '' || $sort === '' || strlen($list) > 40 || strlen($sort) > 20) {
      wp_send_json_error();
    }
    $saved = get_user_meta(get_current_user_id(), 'ppsgen_list_sort', true);
    $saved = is_array($saved) ? $saved : [];
    $saved[$list] = $sort;
    update_user_meta(get_current_user_id(), 'ppsgen_list_sort', array_slice($saved, -20, null, true));
    wp_send_json_success();
  }
  add_action('wp_ajax_ppsgen_save_list_sort', 'ppsgen_ajax_save_list_sort');
}

// CES 2.4.0: the visitor's country (two letters, '' when unknown) for the stats of popup actions and form entries,
// found the way the country rules find it — Cloudflare's header, else the GeoLite add-on / CES PRO / the Free database
// in the plugin; never an outside request
if (!function_exists('ppsgen_visitor_country')) {
  function ppsgen_visitor_country(): string
  {
    $cf = isset($_SERVER['HTTP_CF_IPCOUNTRY']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['HTTP_CF_IPCOUNTRY']))) : '';
    if (preg_match('/^[A-Z]{2}$/', $cf) && !in_array($cf, ['XX', 'T1'], true)) {
      return $cf;
    }
    if (!class_exists('PopupGeoPpsgen') && is_file(PPSGEN_PLUGIN_DIR . 'modules/popup/geo/geo.php')) {
      require_once PPSGEN_PLUGIN_DIR . 'modules/popup/geo/geo.php';
    }
    if (!class_exists('PopupGeoPpsgen')) {
      return '';
    }
    $code = PopupGeoPpsgen::countryCode(PopupGeoPpsgen::ip());
    return preg_match('/^[A-Z]{2}$/', $code) ? $code : '';
  }
}

// CES 2.4.0: the country column of popup actions and form entries, added once (rows saved before keep it empty)
if (!function_exists('ppsgen_stats_country_ready')) {
  function ppsgen_stats_country_ready(): bool
  {
    if (get_option('ppsgen_stats_country_cols') === '1') {
      return true;
    }
    global $wpdb;
    $ok = true;
    foreach (['ppsgen_popup_submits', 'ppsgen_form_submits'] as $t) {
      $table = $wpdb->prefix . $t;
      if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
        $ok = false;
        continue;
      }
      if (!$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", 'country'))) {
        $ok = $wpdb->query("ALTER TABLE {$table} ADD COLUMN country CHAR(2) NOT NULL DEFAULT ''") !== false && $ok;
      }
    }
    if ($ok) {
      update_option('ppsgen_stats_country_cols', '1', true);
    }
    return $ok;
  }
}

// CES 2.4.0: write the country to a stats row just saved
if (!function_exists('ppsgen_stats_set_country')) {
  function ppsgen_stats_set_country(string $table, int $id): void
  {
    if ($id <= 0 || !ppsgen_stats_country_ready()) {
      return;
    }
    $cc = ppsgen_visitor_country();
    if ($cc !== '') {
      global $wpdb;
      $wpdb->update($wpdb->prefix . $table, ['country' => $cc], ['id' => $id], ['%s'], ['%d']);
    }
  }
}
