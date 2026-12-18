<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Saved connections to newsletter / CRM services (CES › Settings › Integrations).
 * Option ppsgen_list_accounts (not autoloaded): [id => [id, provider, label, credentials, created_at, updated_at]].
 * Secret credentials are encrypted at rest with AES-256 (OpenSSL) under a key derived from wp_salt('auth'), with an
 * HMAC so a changed salt is detected; without OpenSSL they are stored as they are.
 */
final class PpsgenListAccounts
{
  const OPTION = 'ppsgen_list_accounts';
  const PREFIX = 'ppsgenenc1:';
  const CIPHER = 'aes-256-cbc';

  /** All accounts as stored (secrets still encrypted) */
  public static function all(): array
  {
    $value = get_option(self::OPTION, []);
    if (!is_array($value)) {
      return [];
    }
    $out = [];
    foreach ($value as $id => $account) {
      if (is_array($account) && !empty($account['provider'])) {
        $account['id'] = (int) $id;
        $out[(int) $id] = $account;
      }
    }
    return $out;
  }

  public static function get(int $id): ?array
  {
    $all = self::all();
    return isset($all[$id]) ? $all[$id] : null;
  }

  /**
   * Adds ($id = 0) or replaces an account. Returns its id, 0 when nothing was saved.
   * Credentials: [key => scalar]; the provider's secret fields are encrypted.
   */
  public static function save(string $provider, array $credentials, string $label = '', int $id = 0): int
  {
    $providerObj = class_exists('PpsgenListProviders') ? PpsgenListProviders::get($provider) : null;
    $key = $providerObj ? $providerObj->key() : sanitize_key($provider);
    if ($key === '') {
      return 0;
    }
    $secret = $providerObj ? $providerObj->secretKeys() : array_keys($credentials);
    $stored = [];
    foreach ($credentials as $name => $value) {
      $name = sanitize_key((string) $name);
      if ($name === '' || !is_scalar($value)) {
        continue;
      }
      $value = trim((string) $value);
      $stored[$name] = $value !== '' && in_array($name, $secret, true) ? self::encrypt($value) : $value;
    }
    $all = self::all();
    if ($id <= 0 || !isset($all[$id])) {
      $id = $all ? max(array_keys($all)) + 1 : 1;
    }
    $now = gmdate('Y-m-d H:i:s');
    $label = trim(wp_strip_all_tags($label));
    $all[$id] = [
      'id' => $id,
      'provider' => $key,
      'label' => $label !== '' ? $label : ($providerObj ? $providerObj->label() : $key),
      'credentials' => $stored,
      'created_at' => isset($all[$id]['created_at']) ? $all[$id]['created_at'] : $now,
      'updated_at' => $now,
    ];
    return self::write($all) ? $id : 0;
  }

  /** New credentials for an account (refreshed OAuth tokens), label and dates kept */
  public static function updateCredentials(int $id, array $credentials): bool
  {
    $account = self::get($id);
    if (!$account) {
      return false;
    }
    return self::save($account['provider'], $credentials, (string) $account['label'], $id) === $id;
  }

  public static function delete(int $id): bool
  {
    $all = self::all();
    if (!isset($all[$id])) {
      return false;
    }
    unset($all[$id]);
    return self::write($all);
  }

  /** Decrypted credentials, or null when a secret can no longer be decrypted (salts changed: connect again) */
  public static function credentials(array $account): ?array
  {
    $out = [];
    foreach ((array) ($account['credentials'] ?? []) as $name => $value) {
      if (!is_scalar($value)) {
        continue;
      }
      $plain = self::decrypt((string) $value);
      if ($plain === null) {
        return null;
      }
      $out[(string) $name] = $plain;
    }
    return $out;
  }

  /** For the admin list: secrets masked to their last 4 characters */
  public static function publicView(array $account): array
  {
    $provider = class_exists('PpsgenListProviders') ? PpsgenListProviders::get((string) $account['provider']) : null;
    $fields = $provider ? $provider->authFields() : [];
    $secret = $provider ? $provider->secretKeys() : array_keys((array) ($account['credentials'] ?? []));
    $creds = self::credentials($account);
    $details = [];
    foreach ((array) ($account['credentials'] ?? []) as $name => $value) {
      $label = isset($fields[$name]['label']) ? $fields[$name]['label'] : $name;
      if (in_array($name, $secret, true)) {
        $plain = $creds !== null && isset($creds[$name]) ? (string) $creds[$name] : '';
        if ($plain === '') {
          continue;
        }
        $details[$label] = '••••' . (strlen($plain) > 8 ? substr($plain, -4) : '');
      } elseif ((string) $value !== '') {
        $details[$label] = (string) $value;
      }
    }
    return [
      'id' => (int) $account['id'],
      'provider' => (string) $account['provider'],
      'provider_label' => $provider ? $provider->label() : (string) $account['provider'],
      'label' => (string) ($account['label'] ?? ''),
      'created_at' => (string) ($account['created_at'] ?? ''),
      'details' => $details,
      'readable' => $creds !== null,
    ];
  }

  public static function canEncrypt(): bool
  {
    static $can = null;
    if ($can === null) {
      $can = function_exists('openssl_encrypt') && function_exists('openssl_get_cipher_methods') && in_array(self::CIPHER, array_map('strtolower', (array) openssl_get_cipher_methods()), true);
    }
    return $can;
  }

  public static function encrypt(string $plain): string
  {
    if ($plain === '' || !self::canEncrypt()) {
      return $plain;
    }
    try {
      $iv = random_bytes(16);
    } catch (\Throwable $e) {
      return $plain;
    }
    $cipher = openssl_encrypt($plain, self::CIPHER, self::key('enc'), OPENSSL_RAW_DATA, $iv);
    if ($cipher === false) {
      return $plain;
    }
    $mac = hash_hmac('sha256', $iv . $cipher, self::key('mac'), true);
    return self::PREFIX . base64_encode($iv . $mac . $cipher);
  }

  /** Plain text; values saved without OpenSSL come back as they are; null = cannot be decrypted */
  public static function decrypt(string $value): ?string
  {
    if (strpos($value, self::PREFIX) !== 0) {
      return $value;
    }
    if (!function_exists('openssl_decrypt')) {
      return null;
    }
    $raw = base64_decode(substr($value, strlen(self::PREFIX)), true);
    if ($raw === false || strlen($raw) < 49) {
      return null;
    }
    $iv = substr($raw, 0, 16);
    $mac = substr($raw, 16, 32);
    $cipher = substr($raw, 48);
    if (!hash_equals(hash_hmac('sha256', $iv . $cipher, self::key('mac'), true), $mac)) {
      return null;
    }
    $plain = openssl_decrypt($cipher, self::CIPHER, self::key('enc'), OPENSSL_RAW_DATA, $iv);
    return $plain === false ? null : $plain;
  }

  private static function key(string $purpose): string
  {
    return hash_hmac('sha256', 'ppsgen_list_accounts|' . $purpose, wp_salt('auth'), true);
  }

  private static function write(array $all): bool
  {
    ksort($all);
    if (get_option(self::OPTION, null) === null) {
      return add_option(self::OPTION, $all, '', 'no');
    }
    update_option(self::OPTION, $all, false);
    return true;
  }
}
