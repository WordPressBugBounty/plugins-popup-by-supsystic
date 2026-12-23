<?php
/**
 * CES AI: the plugin's own OAuth 2.1 authorization server for its MCP server — dynamic client registration (RFC 7591),
 * authorization code with PKCE S256, rotating refresh tokens, revocation. Tokens are random and kept only as SHA-256
 * hashes; each connection (grant) belongs to one WordPress administrator and can be disconnected.
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiOauthPpsgen
{
  const DB_VERSION = '1';
  const DB_OPT = 'ppsgen_ai_oauth_db';
  const ACCESS_TTL = 3600;
  const REFRESH_TTL = 2592000; // 30 days
  const CODE_TTL = 600;
  const SCOPE = 'ces';
  /** The secret last part of the MCP address (/wp-json/ces/v1/mcp/<key>) */
  const KEY_OPT = 'ppsgen_ai_mcp_key';
  /** Set once when the update gave a site with AI apps connected its secret address: administrators are told (admin.php) */
  const KEY_NOTICE_OPT = 'ppsgen_ai_mcp_key_notice';
  const KEY_MIN = 16;
  const KEY_MAX = 64;

  public static function clientsTable(): string
  {
    global $wpdb;
    return $wpdb->prefix . 'ppsgen_ai_clients';
  }

  public static function tokensTable(): string
  {
    global $wpdb;
    return $wpdb->prefix . 'ppsgen_ai_tokens';
  }

  public static function ensureTables(): void
  {
    if (get_option(self::DB_OPT) === self::DB_VERSION) {
      return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $c = self::clientsTable();
    $t = self::tokensTable();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$c} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  client_id varchar(64) NOT NULL,
  name varchar(200) NOT NULL DEFAULT '',
  redirect_uris text NULL,
  created_at datetime NOT NULL,
  last_used_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY client_id (client_id)
) {$charset};");
    dbDelta("CREATE TABLE {$t} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(10) NOT NULL DEFAULT '',
  token_hash char(64) NOT NULL,
  grant_id varchar(40) NOT NULL DEFAULT '',
  client_id varchar(64) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  scope varchar(100) NOT NULL DEFAULT '',
  redirect_uri text NULL,
  code_challenge varchar(128) NOT NULL DEFAULT '',
  resource_uri varchar(255) NOT NULL DEFAULT '',
  expires_at datetime NOT NULL,
  created_at datetime NOT NULL,
  last_used_at datetime NULL,
  revoked tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY grant_id (grant_id),
  KEY user_client (user_id, client_id)
) {$charset};");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $c)) === $c) {
      update_option(self::DB_OPT, self::DB_VERSION, false);
    }
  }

  public static function now(int $plus = 0): string
  {
    return gmdate('Y-m-d H:i:s', time() + $plus);
  }

  public static function random(string $prefix, int $bytes): string
  {
    return $prefix . bin2hex(random_bytes($bytes));
  }

  public static function hash(string $token): string
  {
    return hash('sha256', $token);
  }

  public static function issuer(): string
  {
    return untrailingslashit(home_url());
  }

  /** The MCP address: /wp-json/ces/v1/mcp/<secret> */
  public static function mcpUrl(): string
  {
    return rest_url('ces/v1/mcp/' . self::mcpKey());
  }

  /**
   * The secret part of the MCP address, made once on every site (a new one, or the update from 2.3.0, whose
   * /wp-json/ces/v1/mcp then stops answering): random (128 bits), so the server cannot be found by trying addresses.
   * Where the MCP server was on with AI apps connected, administrators are told once (KEY_NOTICE_OPT).
   */
  public static function mcpKey(): string
  {
    $key = get_option(self::KEY_OPT, false);
    if (is_string($key) && self::validKey($key)) {
      return $key;
    }
    $tell = CesAiSettingsPpsgen::on('mcp_enabled') && self::liveGrants() > 0;
    $key = self::newKey();
    // two first requests at once: the one stored first wins
    if (!add_option(self::KEY_OPT, $key, '', true)) {
      $saved = get_option(self::KEY_OPT, false);
      if (is_string($saved) && self::validKey($saved)) {
        return $saved;
      }
      update_option(self::KEY_OPT, $key, true);
    }
    if ($tell) {
      update_option(self::KEY_NOTICE_OPT, 1, true);
    }
    return $key;
  }

  public static function newKey(): string
  {
    try {
      return bin2hex(random_bytes(16));
    } catch (\Throwable $e) {
      return strtolower(wp_generate_password(32, false, false));
    }
  }

  /** Lowercase letters, digits and hyphens, 16–64 characters */
  public static function validKey(string $key): bool
  {
    return (bool) preg_match('/^[a-z0-9-]{' . self::KEY_MIN . ',' . self::KEY_MAX . '}$/', $key);
  }

  /** Easy to guess: few different characters, a run or a sequence, or under ~72 bits for its kind of characters */
  public static function weakKey(string $key): bool
  {
    $pool = (preg_match('/[a-z]/', $key) ? 26 : 0) + (preg_match('/[0-9]/', $key) ? 10 : 0) + (strpos($key, '-') !== false ? 1 : 0);
    $bits = strlen(str_replace('-', '', $key)) * log(max(2, $pool), 2);
    if ($bits < 72 || count(array_unique(str_split($key))) < 8 || preg_match('/(.)\1{3,}/', $key)) {
      return true;
    }
    foreach (['0123', '1234', '2345', '3456', '4567', '5678', '6789', 'abcd', 'qwer', 'asdf', 'password', 'secret', 'admin', 'mcp'] as $easy) {
      if (strpos($key, $easy) !== false) {
        return true;
      }
    }
    return false;
  }

  public static function setKey(string $key): void
  {
    update_option(self::KEY_OPT, $key, true);
  }

  /**
   * Where the 401 answer points AI apps for the sign-in (RFC 9728 resource_metadata): the metadata of this very address
   * (/.well-known/oauth-protected-resource + its path)
   */
  public static function prmUrl(): string
  {
    $key = self::mcpKey();
    $path = (string) wp_parse_url(self::mcpUrl(), PHP_URL_PATH);
    if (strpos($path, '/ces/v1/mcp/') === false) {
      // plain permalinks (?rest_route=): the route itself
      $path = '/ces/v1/mcp/' . $key;
    }
    return home_url('/.well-known/oauth-protected-resource' . $path);
  }

  /** Access or refresh tokens still alive (an AI app connected and not disconnected) */
  public static function liveGrants(): int
  {
    global $wpdb;
    $t = self::tokensTable();
    $suppress = $wpdb->suppress_errors(true);
    $n = 0;
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($t))) === $t) {
      $n = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE revoked = 0 AND type IN ('access', 'refresh') AND expires_at > UTC_TIMESTAMP()");
    }
    $wpdb->suppress_errors($suppress);
    return $n;
  }

  public static function authorizeUrl(): string
  {
    return admin_url('admin.php?page=ces-mcp-authorize');
  }

  /* ---------------------------------------------------------------- clients (RFC 7591) */

  // Redirect URIs a client may register: https, or http on this computer (local tools such as the MCP Inspector)
  public static function validRedirect(string $uri): bool
  {
    $p = wp_parse_url($uri);
    if (!$p || empty($p['scheme']) || empty($p['host']) || isset($p['fragment'])) {
      return false;
    }
    if ($p['scheme'] === 'https') {
      return true;
    }
    return $p['scheme'] === 'http' && in_array($p['host'], ['localhost', '127.0.0.1', '[::1]'], true);
  }

  public static function register(array $meta)
  {
    self::ensureTables();
    $uris = array_values(array_unique(array_filter(array_map('strval', (array) ($meta['redirect_uris'] ?? [])))));
    if (!$uris || count($uris) > 10) {
      return new WP_Error('invalid_redirect_uri', 'redirect_uris: 1 to 10 are needed.');
    }
    foreach ($uris as $u) {
      if (!self::validRedirect($u)) {
        return new WP_Error('invalid_redirect_uri', 'Redirect URIs must be https (or http on localhost): ' . $u);
      }
    }
    $auth = (string) ($meta['token_endpoint_auth_method'] ?? 'none');
    if ($auth !== 'none') {
      // public clients with PKCE only (what Claude and ChatGPT use); no client secrets are kept
      $auth = 'none';
    }
    // registrations per hour, so the table cannot be flooded
    $key = 'ppsgen_ai_dcr_' . gmdate('YmdH');
    $n = (int) get_transient($key);
    if ($n >= 30) {
      return new WP_Error('temporarily_unavailable', 'Too many registrations, try again later.');
    }
    set_transient($key, $n + 1, HOUR_IN_SECONDS);
    global $wpdb;
    $id = self::random('ces_', 16);
    $name = mb_substr(sanitize_text_field((string) ($meta['client_name'] ?? 'AI client')), 0, 200);
    $wpdb->insert(self::clientsTable(), ['client_id' => $id, 'name' => $name !== '' ? $name : 'AI client', 'redirect_uris' => wp_json_encode($uris), 'created_at' => self::now()]);
    return [
      'client_id' => $id,
      'client_id_issued_at' => time(),
      'client_name' => $name,
      'redirect_uris' => $uris,
      'grant_types' => ['authorization_code', 'refresh_token'],
      'response_types' => ['code'],
      'token_endpoint_auth_method' => $auth,
      'scope' => self::SCOPE,
    ];
  }

  public static function client(string $clientId): ?array
  {
    global $wpdb;
    self::ensureTables();
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::clientsTable() . ' WHERE client_id = %s', $clientId), ARRAY_A);
    if (!$row) {
      return null;
    }
    $row['redirect_uris'] = (array) json_decode((string) $row['redirect_uris'], true);
    return $row;
  }

  /* ---------------------------------------------------------------- codes and tokens */

  public static function makeCode(array $c, int $userId): string
  {
    global $wpdb;
    $code = self::random('ces_code_', 24);
    $wpdb->insert(self::tokensTable(), [
      'type' => 'code',
      'token_hash' => self::hash($code),
      'grant_id' => '',
      'client_id' => (string) $c['client_id'],
      'user_id' => $userId,
      'scope' => self::SCOPE,
      'redirect_uri' => (string) $c['redirect_uri'],
      'code_challenge' => (string) $c['code_challenge'],
      'resource_uri' => substr((string) ($c['resource'] ?? ''), 0, 255),
      'expires_at' => self::now(self::CODE_TTL),
      'created_at' => self::now(),
    ]);
    return $code;
  }

  protected static function find(string $token, string $type): ?array
  {
    global $wpdb;
    self::ensureTables();
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::tokensTable() . ' WHERE token_hash = %s AND type = %s', self::hash($token), $type), ARRAY_A);
    return $row ?: null;
  }

  protected static function issue(string $grantId, string $clientId, int $userId, string $resource): array
  {
    global $wpdb;
    $access = self::random('ces_at_', 24);
    $refresh = self::random('ces_rt_', 32);
    $base = ['grant_id' => $grantId, 'client_id' => $clientId, 'user_id' => $userId, 'scope' => self::SCOPE, 'resource_uri' => substr($resource, 0, 255), 'created_at' => self::now()];
    $wpdb->insert(self::tokensTable(), $base + ['type' => 'access', 'token_hash' => self::hash($access), 'expires_at' => self::now(self::ACCESS_TTL)]);
    $wpdb->insert(self::tokensTable(), $base + ['type' => 'refresh', 'token_hash' => self::hash($refresh), 'expires_at' => self::now(self::REFRESH_TTL)]);
    $wpdb->update(self::clientsTable(), ['last_used_at' => self::now()], ['client_id' => $clientId]);
    return ['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => self::ACCESS_TTL, 'refresh_token' => $refresh, 'scope' => self::SCOPE];
  }

  public static function revokeGrant(string $grantId): void
  {
    global $wpdb;
    if ($grantId !== '') {
      $wpdb->update(self::tokensTable(), ['revoked' => 1], ['grant_id' => $grantId]);
    }
  }

  /** The token endpoint: ['status' => int, 'body' => array] */
  public static function token(array $p): array
  {
    $err = function (string $code, string $desc, int $status = 400) {
      return ['status' => $status, 'body' => ['error' => $code, 'error_description' => $desc]];
    };
    global $wpdb;
    $grant = (string) ($p['grant_type'] ?? '');
    $clientId = (string) ($p['client_id'] ?? '');
    if ($grant === 'authorization_code') {
      $row = self::find((string) ($p['code'] ?? ''), 'code');
      if (!$row || (int) $row['revoked'] || strtotime($row['expires_at'] . ' UTC') < time()) {
        return $err('invalid_grant', 'The code is wrong, used or expired.');
      }
      // a code works once
      $wpdb->update(self::tokensTable(), ['revoked' => 1], ['id' => (int) $row['id']]);
      if ($clientId !== '' && $clientId !== $row['client_id']) {
        return $err('invalid_grant', 'The code belongs to another client.');
      }
      if ((string) ($p['redirect_uri'] ?? $row['redirect_uri']) !== (string) $row['redirect_uri']) {
        return $err('invalid_grant', 'redirect_uri does not match.');
      }
      $verifier = (string) ($p['code_verifier'] ?? '');
      $calc = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
      if ($verifier === '' || !hash_equals((string) $row['code_challenge'], $calc)) {
        return $err('invalid_grant', 'PKCE check failed.');
      }
      if (!CesAiSettingsPpsgen::userAllowed((int) $row['user_id'])) {
        return $err('access_denied', 'This user may not use the CES AI tools.', 403);
      }
      $out = self::issue(substr(self::random('g', 12), 0, 40), (string) $row['client_id'], (int) $row['user_id'], (string) $row['resource_uri']);
      $c = self::client((string) $row['client_id']);
      CesAiLogPpsgen::add(['user_id' => (int) $row['user_id'], 'source' => 'mcp', 'client' => $c ? $c['name'] : '', 'tool' => 'mcp-connect', 'status' => 'ok', 'summary' => sprintf(__('%s connected to CES.', 'popup-by-supsystic'), $c ? $c['name'] : 'AI client')]);
      return ['status' => 200, 'body' => $out];
    }
    if ($grant === 'refresh_token') {
      $row = self::find((string) ($p['refresh_token'] ?? ''), 'refresh');
      if (!$row) {
        return $err('invalid_grant', 'Unknown refresh token.');
      }
      if ((int) $row['revoked']) {
        // a used refresh token again: someone has a copy — the whole connection goes
        self::revokeGrant((string) $row['grant_id']);
        return $err('invalid_grant', 'The refresh token was used before; the connection is closed.');
      }
      if (strtotime($row['expires_at'] . ' UTC') < time() || ($clientId !== '' && $clientId !== $row['client_id'])) {
        return $err('invalid_grant', 'The refresh token is expired or belongs to another client.');
      }
      if (!CesAiSettingsPpsgen::userAllowed((int) $row['user_id'])) {
        self::revokeGrant((string) $row['grant_id']);
        return $err('access_denied', 'This user may not use the CES AI tools any more.', 403);
      }
      $wpdb->update(self::tokensTable(), ['revoked' => 1], ['id' => (int) $row['id']]);
      return ['status' => 200, 'body' => self::issue((string) $row['grant_id'], (string) $row['client_id'], (int) $row['user_id'], (string) $row['resource_uri'])];
    }
    return $err('unsupported_grant_type', 'authorization_code or refresh_token.');
  }

  /** The user of a valid access token, with its client and connection; null when not valid */
  public static function bearer(string $token): ?array
  {
    if (strpos($token, 'ces_at_') !== 0) {
      return null;
    }
    $row = self::find($token, 'access');
    if (!$row || (int) $row['revoked'] || strtotime($row['expires_at'] . ' UTC') < time()) {
      return null;
    }
    if (!CesAiSettingsPpsgen::userAllowed((int) $row['user_id'])) {
      return null;
    }
    global $wpdb;
    if (empty($row['last_used_at']) || strtotime($row['last_used_at'] . ' UTC') < time() - 60) {
      $wpdb->update(self::tokensTable(), ['last_used_at' => self::now()], ['id' => (int) $row['id']]);
    }
    $c = self::client((string) $row['client_id']);
    return ['user_id' => (int) $row['user_id'], 'client_id' => (string) $row['client_id'], 'client' => $c ? (string) $c['name'] : 'AI client', 'grant_id' => (string) $row['grant_id'], 'resource' => (string) $row['resource_uri']];
  }

  public static function revoke(string $token): void
  {
    foreach (['access', 'refresh'] as $type) {
      $row = self::find($token, $type);
      if ($row) {
        self::revokeGrant((string) $row['grant_id']);
      }
    }
  }

  /** Connections (one per grant still alive): client, user, when made, last used */
  public static function connections(): array
  {
    global $wpdb;
    self::ensureTables();
    $t = self::tokensTable();
    $c = self::clientsTable();
    $rows = $wpdb->get_results("SELECT t.grant_id, t.client_id, t.user_id, MIN(t.created_at) AS since, MAX(COALESCE(t.last_used_at, t.created_at)) AS last_used, c.name, c.redirect_uris FROM {$t} t LEFT JOIN {$c} c ON c.client_id = t.client_id WHERE t.grant_id <> '' AND t.revoked = 0 AND t.expires_at > UTC_TIMESTAMP() GROUP BY t.grant_id, t.client_id, t.user_id, c.name, c.redirect_uris ORDER BY last_used DESC", ARRAY_A);
    $out = [];
    foreach ((array) $rows as $r) {
      $u = get_userdata((int) $r['user_id']);
      $uris = (array) json_decode((string) $r['redirect_uris'], true);
      $host = $uris ? (string) wp_parse_url((string) $uris[0], PHP_URL_HOST) : '';
      $out[] = ['grant_id' => (string) $r['grant_id'], 'client' => (string) ($r['name'] ?: 'AI client'), 'host' => $host, 'user' => $u ? $u->display_name : '#' . (int) $r['user_id'], 'since' => get_date_from_gmt((string) $r['since']), 'last_used' => get_date_from_gmt((string) $r['last_used'])];
    }
    return $out;
  }

  public static function disconnectAll(): int
  {
    global $wpdb;
    self::ensureTables();
    return (int) $wpdb->query('UPDATE ' . self::tokensTable() . " SET revoked = 1 WHERE revoked = 0 AND type IN ('access', 'refresh', 'code')");
  }
}
