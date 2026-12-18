<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Registry of the newsletter / CRM services and the one subscribe entry point.
 *
 *   $result = apply_filters('ppsgen_list_subscribe', null, 'mailchimp', ['account_id' => 3], $contact, $options);
 *   $result = apply_filters('ppsgen_list_subscribe', null, 'mailchimp', ['api_key' => '…-us21'], $contact, $options);
 *
 * Free registers its own services, stubs for the PRO ones (shown PRO-locked) and the closed services; CES PRO replaces
 * the stubs with real providers through the ppsgen_list_providers filter.
 */
final class PpsgenListProviders
{
  const LOG_OPTION = 'ppsgen_list_log';
  const LOG_SIZE = 50;

  /** @var PpsgenListProvider[]|null */
  private static $providers = null;

  /** Other names a service is known by → its key (keys are the Classic Popup destination codes) */
  private static $aliases = [
    'kit' => 'convertkit',
    'brevo' => 'sendinblue',
    'dotdigital' => 'dotmailer',
    'keap' => 'infusionsoft',
    'emma' => 'myemma',
    'getresponse' => 'get_response',
    'campaign_monitor' => 'campaignmonitor',
    'constant_contact' => 'constantcontact',
    'active_campaign' => 'activecampaign',
    '4dem' => 'fourdem',
    'mad_mimi' => 'madmimi',
    'vertical_response' => 'verticalresponse',
    'arp_reach' => 'arpreach',
  ];

  /** The services of CES PRO (shown PRO-locked until CES PRO registers them) */
  public static function proCatalog(): array
  {
    return [
      'activecampaign' => ['label' => 'ActiveCampaign', 'description' => __('Contacts, lists and tags (API v3).', 'popup-by-supsystic')],
      'benchmarkemail' => ['label' => 'Benchmark Email', 'description' => __('Contacts and lists with an API key.', 'popup-by-supsystic')],
      'campaignmonitor' => ['label' => 'Campaign Monitor', 'description' => __('Subscribers and custom fields (API v3.3).', 'popup-by-supsystic')],
      'constantcontact' => ['label' => 'Constant Contact', 'description' => __('Contacts and lists (API v3, OAuth).', 'popup-by-supsystic')],
      'convertkit' => ['label' => 'Kit (ConvertKit)', 'description' => __('Subscribers, forms and tags (API v4).', 'popup-by-supsystic')],
      'dotmailer' => ['label' => 'Dotdigital (dotmailer)', 'description' => __('Contacts, address books and double opt-in.', 'popup-by-supsystic')],
      'fourdem' => ['label' => '4Dem', 'description' => __('Recipients lists with double opt-in.', 'popup-by-supsystic')],
      'get_response' => ['label' => 'GetResponse', 'description' => __('Contacts, lists, tags and custom fields (API v3).', 'popup-by-supsystic')],
      'icontact' => ['label' => 'iContact', 'description' => __('Contacts and list subscriptions.', 'popup-by-supsystic')],
      'infusionsoft' => ['label' => 'Keap (Infusionsoft)', 'description' => __('Contacts and tags (REST API).', 'popup-by-supsystic')],
      'mailrelay' => ['label' => 'Mailrelay', 'description' => __('Subscribers and groups with double opt-in.', 'popup-by-supsystic')],
      'myemma' => ['label' => 'Emma', 'description' => __('Members, groups and double opt-in.', 'popup-by-supsystic')],
      'salesforce' => ['label' => 'Salesforce (Web-to-Lead)', 'description' => __('New leads through Web-to-Lead.', 'popup-by-supsystic')],
      'sendgrid' => ['label' => 'SendGrid', 'description' => __('Marketing Campaigns contacts and lists.', 'popup-by-supsystic')],
      'sendinblue' => ['label' => 'Brevo (Sendinblue)', 'description' => __('Contacts, lists and double opt-in (API v3).', 'popup-by-supsystic')],
      'sgautorepondeur' => ['label' => 'SG Autorépondeur', 'description' => __('Subscribers of an autoresponder list.', 'popup-by-supsystic')],
      'vision6' => ['label' => 'Vision6', 'description' => __('Contacts of your lists (REST API).', 'popup-by-supsystic')],
      'vtiger' => ['label' => 'vtiger CRM', 'description' => __('New leads or contacts in your CRM.', 'popup-by-supsystic')],
      'ymlp' => ['label' => 'YMLP', 'description' => __('Contacts of your groups.', 'popup-by-supsystic')],
    ];
  }

  /** Services that no longer exist: kept so old settings show why nothing is sent */
  public static function closedCatalog(): array
  {
    return [
      'madmimi' => ['label' => 'Mad Mimi', 'pro' => true, 'reason' => __('Mad Mimi was shut down by GoDaddy on 30 August 2024.', 'popup-by-supsystic')],
      'verticalresponse' => ['label' => 'VerticalResponse', 'pro' => true, 'reason' => __('The VerticalResponse API no longer exists.', 'popup-by-supsystic')],
      'arpreach' => ['label' => 'arpReach', 'pro' => true, 'reason' => __('arpReach is no longer developed (last release in 2021, no PHP 8 support).', 'popup-by-supsystic')],
      'feedblitz' => ['label' => 'FeedBlitz', 'pro' => true, 'reason' => __('FeedBlitz was never switched on in Classic Popup and its old API address no longer works.', 'popup-by-supsystic')],
    ];
  }

  /** @return PpsgenListProvider[] key => provider */
  public static function all(): array
  {
    if (self::$providers !== null) {
      return self::$providers;
    }
    $dir = __DIR__ . DIRECTORY_SEPARATOR . 'providers' . DIRECTORY_SEPARATOR;
    foreach (['mailchimp', 'mailpoet', 'jetpack', 'newsletter', 'aweber', 'stubs'] as $file) {
      require_once $dir . $file . '.php';
    }
    $list = [];
    foreach ([new PpsgenListProviderMailchimp(), new PpsgenListProviderMailpoet(), new PpsgenListProviderJetpack(), new PpsgenListProviderNewsletter(), new PpsgenListProviderAweber()] as $provider) {
      $list[$provider->key()] = $provider;
    }
    foreach (self::proCatalog() as $key => $info) {
      $list[$key] = new PpsgenListProviderProStub($key, $info['label'], $info['description']);
    }
    foreach (self::closedCatalog() as $key => $info) {
      $list[$key] = new PpsgenListProviderClosed($key, $info['label'], $info['reason'], !empty($info['pro']));
    }
    /**
     * Newsletter / CRM services. CES PRO adds its providers here (replacing the PRO-locked stubs).
     * @param PpsgenListProvider[] $list key => provider
     */
    $filtered = apply_filters('ppsgen_list_providers', $list);
    $out = [];
    foreach (is_array($filtered) ? $filtered : $list as $provider) {
      if ($provider instanceof PpsgenListProvider && $provider->key() !== '') {
        $out[$provider->key()] = $provider;
      }
    }
    // A closed service stays closed whatever registers it
    foreach (array_keys(self::closedCatalog()) as $key) {
      if (isset($out[$key]) && $out[$key]->state() !== 'closed') {
        $out[$key] = $list[$key];
      }
    }
    // Before every plugin has loaded, PRO may not have added its providers yet: no caching then
    if (did_action('plugins_loaded')) {
      self::$providers = $out;
    }
    return $out;
  }

  /** Forgets the registry (tests, or after a plugin was switched on in the same request) */
  public static function reset(): void
  {
    self::$providers = null;
  }

  public static function canonicalKey(string $key): string
  {
    $key = strtolower(trim($key));
    $key = (string) preg_replace('/[^a-z0-9_]/', '', str_replace('-', '_', $key));
    return isset(self::$aliases[$key]) ? self::$aliases[$key] : $key;
  }

  public static function get(string $key): ?PpsgenListProvider
  {
    $all = self::all();
    $key = self::canonicalKey($key);
    return isset($all[$key]) ? $all[$key] : null;
  }

  /** ppsgen_list_subscribe filter: another handler's result is kept */
  public static function filterSubscribe($result, $provider = '', $credentials = [], $contact = [], $options = [])
  {
    if (is_array($result) && array_key_exists('ok', $result)) {
      return $result;
    }
    return self::subscribe((string) $provider, is_array($credentials) ? $credentials : [], is_array($contact) ? $contact : [], is_array($options) ? $options : []);
  }

  /**
   * Adds or updates a contact at a service. $credentials = ['account_id' => N] (a saved account) or the raw
   * credentials (e.g. a Classic popup's own keys). Never throws.
   */
  public static function subscribe(string $providerKey, array $credentials, array $contact, array $options = []): array
  {
    $account = null;
    if (isset($credentials['account_id']) && (int) $credentials['account_id'] > 0) {
      $account = PpsgenListAccounts::get((int) $credentials['account_id']);
      if (!$account) {
        return self::finish(null, null, $contact, self::fail(__('The saved integration account was not found. Please choose another one.', 'popup-by-supsystic'), 'reconnect'));
      }
      if ($providerKey === '') {
        $providerKey = (string) $account['provider'];
      } elseif (self::canonicalKey($providerKey) !== self::canonicalKey((string) $account['provider'])) {
        return self::finish(null, $account, $contact, self::fail(__('The saved integration account belongs to another service.', 'popup-by-supsystic')));
      }
    }
    $provider = self::get($providerKey);
    if (!$provider) {
      /* translators: %s: service code */
      return self::finish(null, $account, $contact, self::fail(sprintf(__('Unknown newsletter service "%s".', 'popup-by-supsystic'), $providerKey)));
    }
    if ($provider->state() === 'closed') {
      return self::finish($provider, $account, $contact, $provider->subscribe([], [], []));
    }
    if ($account) {
      $creds = PpsgenListAccounts::credentials($account);
      if ($creds === null) {
        /* translators: %s: service name */
        return self::finish($provider, $account, $contact, self::fail(sprintf(__('%s: the saved keys could not be read (the site security keys changed). Please connect the account again.', 'popup-by-supsystic'), $provider->label()), 'reconnect'));
      }
    } else {
      $creds = $credentials;
      unset($creds['account_id']);
      // The Classic subscribe handler may pass a popup's raw settings (sub_* keys of params['tpl']) as credentials
      if (self::isClassicTpl($creds)) {
        $map = self::fromClassic($provider->key(), $creds);
        $creds = $map['creds'];
        $options = self::mergeOptions($map['options'], $options);
      }
    }
    $contact = PpsgenListProvider::normalizeContact($contact);
    if ($contact['email'] === '' || !is_email($contact['email'])) {
      return self::finish($provider, $account, $contact, self::fail(__('Please enter a valid email address.', 'popup-by-supsystic'), 'invalid_email') + ['field' => 'email']);
    }
    $options = PpsgenListProvider::normalizeOptions($options);
    try {
      $result = $provider->subscribe($creds, $contact, $options);
    } catch (\Throwable $e) {
      $result = self::fail($provider->label() . ': ' . $e->getMessage());
    }
    $result = is_array($result) ? $result : self::fail($provider->label() . ': ' . __('no answer from the integration.', 'popup-by-supsystic'));
    // Refreshed OAuth tokens go back into the saved account, never to the caller
    if ($account && !empty($result['credentials_update']) && is_array($result['credentials_update'])) {
      PpsgenListAccounts::updateCredentials((int) $account['id'], array_merge($creds, $result['credentials_update']));
    }
    unset($result['credentials_update']);
    return self::finish($provider, $account, $contact, $result);
  }

  /** Credentials and options from a Classic popup (params['tpl']) for its destination, or null */
  public static function fromClassic(string $dest, array $tpl): ?array
  {
    $provider = self::get($dest);
    if (!$provider) {
      return null;
    }
    $map = call_user_func([get_class($provider), 'fromClassic'], $tpl);
    return [
      'creds' => isset($map['creds']) && is_array($map['creds']) ? $map['creds'] : [],
      'options' => isset($map['options']) && is_array($map['options']) ? $map['options'] : [],
    ];
  }

  /** Raw Classic popup settings (params['tpl']): every Classic destination key starts with sub_ */
  public static function isClassicTpl(array $credentials): bool
  {
    foreach (array_keys($credentials) as $key) {
      if (strpos((string) $key, 'sub_') === 0) {
        return true;
      }
    }
    return false;
  }

  /** Options mapped from Classic settings, overridden by the caller's own non-empty options */
  private static function mergeOptions(array $mapped, array $options): array
  {
    foreach ($options as $key => $value) {
      if ($value === null || $value === '' || $value === []) {
        continue;
      }
      $mapped[$key] = $value;
    }
    return $mapped;
  }

  /** Subscribes with a Classic popup's own settings (the Classic subscribe handler) */
  public static function subscribeClassic(string $dest, array $tpl, array $contact, array $extraOptions = []): array
  {
    $map = self::fromClassic($dest, $tpl);
    if ($map === null) {
      /* translators: %s: service code */
      return self::fail(sprintf(__('Unknown newsletter service "%s".', 'popup-by-supsystic'), $dest));
    }
    return self::subscribe($dest, $map['creds'], $contact, array_merge($map['options'], $extraOptions));
  }

  public static function fail(string $error, string $status = 'error'): array
  {
    return ['ok' => false, 'status' => $status, 'error' => $error];
  }

  /** Normalises the result, keeps a short log for the admin screen and tells listeners */
  private static function finish(?PpsgenListProvider $provider, ?array $account, array $contact, array $result): array
  {
    $result['ok'] = !empty($result['ok']);
    $result['status'] = isset($result['status']) && is_string($result['status']) && $result['status'] !== '' ? $result['status'] : ($result['ok'] ? 'subscribed' : 'error');
    $result['error'] = isset($result['error']) && is_scalar($result['error']) ? (string) $result['error'] : '';
    // The Classic subscribe handler reads these two: already on the list / the service sends its own confirmation
    $result['already'] = $result['ok'] && $result['status'] === 'exists';
    $result['require_confirm'] = $result['ok'] && $result['status'] === 'pending';
    $key = $provider ? $provider->key() : '';
    $email = isset($contact['email']) && is_scalar($contact['email']) ? (string) $contact['email'] : '';
    self::log($key, $account ? (int) $account['id'] : 0, $email, $result);
    do_action('ppsgen_list_subscribed', $result, $key, $contact, $account ? (int) $account['id'] : 0);
    return $result;
  }

  /** A send that never reached the service (its settings are incomplete), for Recent sends */
  public static function noteFailure(string $provider, string $email, string $error): void
  {
    self::log(self::canonicalKey($provider), 0, $email, ['ok' => false, 'status' => 'error', 'error' => $error]);
  }

  private static function log(string $provider, int $accountId, string $email, array $result): void
  {
    if (!apply_filters('ppsgen_list_log_enabled', true)) {
      return;
    }
    $log = get_option(self::LOG_OPTION, []);
    $log = is_array($log) ? $log : [];
    array_unshift($log, [
      'time' => time(),
      'provider' => $provider,
      'account_id' => $accountId,
      'email' => self::maskEmail($email),
      'ok' => $result['ok'],
      'status' => $result['status'],
      'error' => substr($result['error'], 0, 300),
    ]);
    $log = array_slice($log, 0, self::LOG_SIZE);
    if (get_option(self::LOG_OPTION, null) === null) {
      add_option(self::LOG_OPTION, $log, '', 'no');
    } else {
      update_option(self::LOG_OPTION, $log, false);
    }
  }

  public static function maskEmail(string $email): string
  {
    $at = strrpos($email, '@');
    if ($at === false || $at < 1) {
      return $email === '' ? '' : '***';
    }
    return substr($email, 0, 1) . '***' . substr($email, $at);
  }
}
