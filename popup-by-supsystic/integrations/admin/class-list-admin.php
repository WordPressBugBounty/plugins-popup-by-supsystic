<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES › Settings › Integrations (admin.php?page=ppsgen&tab=integrations): connect an account (pick a service, fill
 * its fields, test, save), saved accounts with test / lists / delete, every service with its state (PRO-locked,
 * closed, plugin not active) and the recent sends. Registered like the other CES pages (ppsgen_module_pages,
 * ppsgen_module_tab, ppsgen_module_page_meta, ppsgen_admin_sections). Every action: manage_options + nonce.
 */
final class PpsgenListAdmin
{
  const TAB = 'integrations';
  const NONCE = 'ppsgen_integrations';

  /**
   * CES 2.3.0 (user decision 12-10): the newsletter services serve the popups moved from Classic Popup only, so the
   * screen exists only on sites that had Classic Popup (its tables at setup, or popups moved from it)
   */
  public static function available(): bool
  {
    if (function_exists('ppsgen_is_legacy_user') && ppsgen_is_legacy_user()) {
      return true;
    }
    return !empty(get_option('ppsgen_classic_layout_map', []));
  }

  public static function register(): void
  {
    if (!self::available()) {
      return;
    }
    add_filter('ppsgen_module_pages', [__CLASS__, 'registerPages']);
    add_filter('ppsgen_module_tab', [__CLASS__, 'registerTabMap']);
    add_filter('ppsgen_module_page_meta', [__CLASS__, 'registerPageMeta']);
    add_filter('ppsgen_admin_sections', [__CLASS__, 'registerSection']);
    add_action('admin_enqueue_scripts', [__CLASS__, 'enqueueAssets'], 20);
    foreach (['test', 'save', 'delete', 'lists', 'link'] as $action) {
      add_action('wp_ajax_ppsgen_integrations_' . $action, [__CLASS__, 'ajax' . ucfirst($action)]);
    }
  }

  public static function getPageUrl(array $args = []): string
  {
    return add_query_arg(array_merge(['page' => 'ppsgen', 'tab' => self::TAB], $args), admin_url('admin.php'));
  }

  public static function registerPages($pages)
  {
    $pages = is_array($pages) ? $pages : [];
    if (current_user_can('manage_options')) {
      $pages[self::TAB] = [__CLASS__, 'renderPage'];
    }
    return $pages;
  }

  public static function registerTabMap($tabs)
  {
    $tabs = is_array($tabs) ? $tabs : [];
    $tabs[self::TAB] = 'dashboard';
    return $tabs;
  }

  public static function registerPageMeta($data)
  {
    $data = is_array($data) ? $data : [];
    $data[self::TAB] = [
      'page_title' => __('Classic Popup integrations', 'popup-by-supsystic'),
      'admin_title' => __('Classic Popup integrations', 'popup-by-supsystic'),
      'menu_title' => __('Classic Popup integrations', 'popup-by-supsystic'),
    ];
    return $data;
  }

  /** Settings › Setup › Integrations, right after Email sending */
  public static function registerSection($sections)
  {
    if (!is_array($sections) || !isset($sections['settings']['items']) || !is_array($sections['settings']['items'])) {
      return $sections;
    }
    $item = ['title' => __('Classic Popup integrations', 'popup-by-supsystic'), 'tab' => self::TAB];
    $items = [];
    $added = false;
    // after Email sending, or after Spam protection when that follows it (B234: Spam protection stays right under Email sending)
    $after = in_array('settings_spam', array_column($sections['settings']['items'], 'tab'), true) ? 'settings_spam' : 'dashboard_mail_configs';
    foreach ($sections['settings']['items'] as $existing) {
      $items[] = $existing;
      if (!$added && isset($existing['tab']) && $existing['tab'] === $after) {
        $items[] = $item;
        $added = true;
      }
    }
    if (!$added) {
      $items[] = $item;
    }
    $sections['settings']['items'] = $items;
    return $sections;
  }

  private static function isPage(): bool
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page routing only
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page routing only
    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
    return $page === 'ppsgen' && $tab === self::TAB;
  }

  public static function enqueueAssets(): void
  {
    if (!self::isPage() || !current_user_can('manage_options')) {
      return;
    }
    $url = defined('PPSGEN_PLUGIN_URL') ? PPSGEN_PLUGIN_URL . 'integrations/admin/assets/' : plugins_url('assets/', __FILE__);
    $dir = __DIR__ . '/assets/';
    $ver = (defined('PPSGEN_VERSION') ? PPSGEN_VERSION : '2') . '.' . (int) @filemtime($dir . 'integrations.js');
    wp_enqueue_style('ppsgen-integrations', $url . 'integrations.css', [], (defined('PPSGEN_VERSION') ? PPSGEN_VERSION : '2') . '.' . (int) @filemtime($dir . 'integrations.css'));
    wp_enqueue_script('ppsgen-integrations', $url . 'integrations.js', [], $ver, true);
    $providers = [];
    foreach (self::sortedProviders() as $provider) {
      $providers[] = $provider->definition();
    }
    wp_localize_script('ppsgen-integrations', 'ppsgenIntegrations', [
      'ajaxUrl' => admin_url('admin-ajax.php'),
      'nonce' => wp_create_nonce(self::NONCE),
      'providers' => $providers,
      'i18n' => [
        'choose' => __('Choose a service…', 'popup-by-supsystic'),
        'testing' => __('Testing the connection…', 'popup-by-supsystic'),
        'saving' => __('Saving…', 'popup-by-supsystic'),
        'connected' => __('Connected', 'popup-by-supsystic'),
        'connectedTo' => __('Connected: %s', 'popup-by-supsystic'),
        'saved' => __('Account saved.', 'popup-by-supsystic'),
        'failed' => __('Something went wrong. Please try again.', 'popup-by-supsystic'),
        'required' => __('Please fill in: %s', 'popup-by-supsystic'),
        'deleteConfirm' => __('Delete this account? Popups that use it go back to the keys they had in Classic Popup.', 'popup-by-supsystic'),
        'linkSaved' => __('Saved.', 'popup-by-supsystic'),
        'deleted' => __('Account deleted.', 'popup-by-supsystic'),
        'lists' => __('Lists', 'popup-by-supsystic'),
        'tags' => __('Tags', 'popup-by-supsystic'),
        'noLists' => __('No lists found in this account.', 'popup-by-supsystic'),
        'loading' => __('Loading…', 'popup-by-supsystic'),
        'pickService' => __('Please choose a service.', 'popup-by-supsystic'),
        'proLocked' => __('This service works with CES PRO.', 'popup-by-supsystic'),
        'closed' => __('This service is closed.', 'popup-by-supsystic'),
        'id' => __('ID', 'popup-by-supsystic'),
        'name' => __('Name', 'popup-by-supsystic'),
      ],
    ]);
  }

  /** Free services first, then PRO, then closed; by name inside each group */
  public static function sortedProviders(): array
  {
    $providers = array_values(PpsgenListProviders::all());
    usort($providers, static function ($a, $b) {
      $rank = static function ($p) {
        if ($p->state() === 'closed') {
          return 3;
        }
        return $p->isPro() ? 2 : 1;
      };
      $diff = $rank($a) - $rank($b);
      return $diff !== 0 ? $diff : strcasecmp($a->label(), $b->label());
    });
    return $providers;
  }

  public static function renderPage($params = []): string
  {
    if (!current_user_can('manage_options')) {
      return '';
    }
    $providers = self::sortedProviders();
    // Keys of moved popups not brought over yet (e.g. their service came with CES PRO later)
    PpsgenListClassicLinks::import();
    $classicPopups = PpsgenListClassicLinks::popups();
    $classicLinks = PpsgenListClassicLinks::links();
    $usedBy = PpsgenListClassicLinks::usedBy($classicPopups);
    $accounts = [];
    $accountsByService = [];
    foreach (PpsgenListAccounts::all() as $account) {
      $view = PpsgenListAccounts::publicView($account);
      $accounts[] = $view;
      $accountsByService[PpsgenListProviders::canonicalKey($view['provider'])][] = $view;
    }
    $log = get_option(PpsgenListProviders::LOG_OPTION, []);
    $log = is_array($log) ? array_slice($log, 0, 15) : [];
    $labels = [];
    foreach ($providers as $provider) {
      $labels[$provider->key()] = $provider->label();
    }
    ob_start();
    include __DIR__ . '/tpl/integrations.php';
    return (string) ob_get_clean();
  }

  /* ------------------------------------------------------------------ AJAX */

  private static function guard(): void
  {
    if (!check_ajax_referer(self::NONCE, 'nonce', false)) {
      wp_send_json_error(['message' => __('Your session has expired. Please reload the page.', 'popup-by-supsystic')], 403);
    }
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('You are not allowed to do this.', 'popup-by-supsystic')], 403);
    }
  }

  private static function postString(string $name): string
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard()
    return isset($_POST[$name]) && is_scalar($_POST[$name]) ? trim((string) wp_unslash($_POST[$name])) : '';
  }

  /** The posted credentials, only the provider's own fields */
  private static function postCreds(PpsgenListProvider $provider): array
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in guard(), each value cleaned below
    $raw = isset($_POST['creds']) && is_array($_POST['creds']) ? wp_unslash($_POST['creds']) : [];
    $creds = [];
    foreach ($provider->authFields() as $key => $field) {
      $value = isset($raw[$key]) && is_scalar($raw[$key]) ? (string) $raw[$key] : '';
      $value = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', $value));
      $type = isset($field['type']) ? $field['type'] : 'text';
      if ($type === 'url' && $value !== '') {
        $value = esc_url_raw($value);
      } elseif ($type === 'number' && $value !== '') {
        $value = (string) (int) $value;
      } elseif ($type === 'select' && isset($field['options']) && is_array($field['options']) && !array_key_exists($value, $field['options'])) {
        $value = isset($field['default']) ? (string) $field['default'] : '';
      } elseif ($type !== 'password' && empty($field['secret'])) {
        $value = sanitize_text_field($value);
      }
      $creds[$key] = substr($value, 0, 2000);
    }
    return $creds;
  }

  private static function providerFromPost(): PpsgenListProvider
  {
    $provider = PpsgenListProviders::get(sanitize_key(self::postString('provider')));
    if (!$provider) {
      wp_send_json_error(['message' => __('Please choose a service.', 'popup-by-supsystic')]);
    }
    if ($provider->state() === 'closed') {
      wp_send_json_error(['message' => $provider->description()]);
    }
    if ($provider->state() === 'pro_locked') {
      /* translators: %s: service name */
      wp_send_json_error(['message' => sprintf(__('%s works with CES PRO.', 'popup-by-supsystic'), $provider->label())]);
    }
    return $provider;
  }

  /** A saved account and its provider + decrypted credentials, or a JSON error */
  private static function accountFromPost(): array
  {
    $account = PpsgenListAccounts::get((int) self::postString('account_id'));
    $provider = $account ? PpsgenListProviders::get((string) $account['provider']) : null;
    if (!$account || !$provider) {
      wp_send_json_error(['message' => __('The account was not found.', 'popup-by-supsystic')]);
    }
    $creds = PpsgenListAccounts::credentials($account);
    if ($creds === null) {
      wp_send_json_error(['message' => __('The saved keys could not be read (the site security keys changed). Please connect the account again.', 'popup-by-supsystic')]);
    }
    return [$account, $provider, $creds];
  }

  private static function runTest(PpsgenListProvider $provider, array $creds): array
  {
    $missing = [];
    foreach ($provider->authFields() as $key => $field) {
      if (!empty($field['required']) && (!isset($creds[$key]) || $creds[$key] === '')) {
        $missing[] = isset($field['label']) ? $field['label'] : $key;
      }
    }
    if ($missing) {
      /* translators: %s: list of settings */
      return ['ok' => false, 'status' => 'error', 'error' => sprintf(__('Please fill in: %s', 'popup-by-supsystic'), implode(', ', $missing))];
    }
    try {
      $result = $provider->test($creds);
    } catch (\Throwable $e) {
      $result = ['ok' => false, 'status' => 'error', 'error' => $provider->label() . ': ' . $e->getMessage()];
    }
    unset($result['credentials_update']);
    return is_array($result) ? $result : ['ok' => false, 'status' => 'error', 'error' => ''];
  }

  private static function listsOf(PpsgenListProvider $provider, array $creds): array
  {
    $out = ['lists' => [], 'tags' => [], 'error' => ''];
    $supports = $provider->supports();
    try {
      if (!empty($supports['lists'])) {
        foreach ($provider->lists($creds) as $id => $name) {
          $out['lists'][] = ['id' => (string) $id, 'name' => (string) $name];
        }
        $out['error'] = $provider->lastError();
      }
      if (!empty($supports['tags'])) {
        foreach ($provider->tags($creds) as $id => $name) {
          $out['tags'][] = ['id' => (string) $id, 'name' => (string) $name];
        }
      }
    } catch (\Throwable $e) {
      $out['error'] = $provider->label() . ': ' . $e->getMessage();
    }
    return $out;
  }

  public static function ajaxTest(): void
  {
    self::guard();
    if ((int) self::postString('account_id') > 0) {
      list(, $provider, $creds) = self::accountFromPost();
    } else {
      $provider = self::providerFromPost();
      $creds = self::postCreds($provider);
    }
    $result = self::runTest($provider, $creds);
    if (empty($result['ok'])) {
      wp_send_json_error(['message' => $result['error'] !== '' ? $result['error'] : __('The connection test failed.', 'popup-by-supsystic'), 'status' => $result['status'] ?? 'error']);
    }
    wp_send_json_success([
      'status' => $result['status'] ?? 'connected',
      'account' => isset($result['account']) ? (string) $result['account'] : '',
      'note' => isset($result['note']) ? (string) $result['note'] : '',
    ] + self::listsOf($provider, $creds));
  }

  public static function ajaxSave(): void
  {
    self::guard();
    $provider = self::providerFromPost();
    $creds = self::postCreds($provider);
    $result = self::runTest($provider, $creds);
    if (empty($result['ok'])) {
      wp_send_json_error(['message' => $result['error'] !== '' ? $result['error'] : __('The connection test failed, so the account was not saved.', 'popup-by-supsystic')]);
    }
    $label = sanitize_text_field(self::postString('label'));
    if ($label === '') {
      $label = $provider->label() . (!empty($result['account']) ? ' – ' . sanitize_text_field((string) $result['account']) : '');
    }
    $id = PpsgenListAccounts::save($provider->key(), $creds, $label);
    if ($id <= 0) {
      wp_send_json_error(['message' => __('The account could not be saved.', 'popup-by-supsystic')]);
    }
    wp_send_json_success(['id' => $id, 'account' => PpsgenListAccounts::publicView((array) PpsgenListAccounts::get($id))]);
  }

  public static function ajaxDelete(): void
  {
    self::guard();
    $id = (int) self::postString('account_id');
    if ($id <= 0 || !PpsgenListAccounts::delete($id)) {
      wp_send_json_error(['message' => __('The account was not found.', 'popup-by-supsystic')]);
    }
    PpsgenListClassicLinks::accountDeleted($id);
    wp_send_json_success(['id' => $id]);
  }

  /** A moved popup sends with this account (0 = its own keys from Classic Popup) */
  public static function ajaxLink(): void
  {
    self::guard();
    if (!PpsgenListClassicLinks::link((int) self::postString('popup_id'), (int) self::postString('account_id'))) {
      wp_send_json_error(['message' => __('The popup or the account was not found.', 'popup-by-supsystic')]);
    }
    wp_send_json_success([]);
  }

  public static function ajaxLists(): void
  {
    self::guard();
    list(, $provider, $creds) = self::accountFromPost();
    $data = self::listsOf($provider, $creds);
    if (!$data['lists'] && !$data['tags'] && $data['error'] !== '') {
      wp_send_json_error(['message' => $data['error']]);
    }
    wp_send_json_success($data);
  }
}
