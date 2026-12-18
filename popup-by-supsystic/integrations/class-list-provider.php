<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * One newsletter / CRM service ("list provider"). Every subscribe destination of CES (and of Classic Popup's moved
 * popups) implements this interface, so callers never talk to a service directly: they call
 * apply_filters('ppsgen_list_subscribe', null, $provider, $credentialsOrAccount, $contact, $options).
 *
 * Rules for providers:
 * - HTTP only through $this->http() (wp_remote_request with a timeout, JSON in and out, no SDKs);
 * - never throw to the caller: every problem becomes a readable 'error' string in the result;
 * - PHP 7.3+ syntax (the plugin's floor), no notices on PHP 8.x.
 *
 * Result of subscribe(): ['ok' => bool, 'status' => 'subscribed'|'pending'|'updated'|'exists' (ok) or
 * 'error'|'closed'|'reconnect'|'pro_required'|'unavailable'|'form_post' (not ok), 'error' => string].
 */
abstract class PpsgenListProvider
{
  /** @var string Message of the last failed lists()/fields()/groups()/tags() call */
  protected $lastError = '';

  /** @var array Lookups cached for this request (field ids, account ids, ...) */
  protected $memo = [];

  abstract public function key(): string;

  abstract public function label(): string;

  /** Only in CES PRO */
  public function isPro(): bool
  {
    return false;
  }

  /** available | closed | pro_locked | form_post */
  public function state(): string
  {
    return 'available';
  }

  /** Why the service cannot be used on this site right now (a WordPress plugin it needs is not active), or '' */
  public function unavailableReason(): string
  {
    return '';
  }

  public function description(): string
  {
    return '';
  }

  /**
   * Fields of the "connect an account" form: key => [label, type (text|password|url|select|number), required,
   * secret (encrypted at rest), help, placeholder, options (select), default].
   * "account_id" is reserved (['account_id' => N] means a saved account) and keys starting with "sub_" mean raw
   * Classic Popup settings: never use them as credential keys.
   */
  public function authFields(): array
  {
    return [];
  }

  /** What the service offers: lists, groups, tags, fields; double_optin = param|setting|endpoint|always|none */
  public function supports(): array
  {
    return ['lists' => true, 'groups' => false, 'tags' => false, 'fields' => false, 'double_optin' => 'setting'];
  }

  /** Checks the credentials: ['ok', 'status' => 'connected'|..., 'error', 'account' => name shown to the admin] */
  abstract public function test(array $creds): array;

  /** [id => name]; [] with lastError() on failure */
  public function lists(array $creds): array
  {
    return [];
  }

  /** [key => label] of the fields a contact can carry; [] when the service has none */
  public function fields(array $creds, string $listId = ''): array
  {
    return [];
  }

  /** [id => name] of groups / interests (Mailchimp) */
  public function groups(array $creds, string $listId = ''): array
  {
    return [];
  }

  /** [id => name] of tags */
  public function tags(array $creds): array
  {
    return [];
  }

  /**
   * Adds or updates one contact. $contact and $options arrive normalised (normalizeContact / normalizeOptions):
   * $contact = [email, first_name, last_name, name, fields => [key => value], ip, tags => [...]];
   * $options = [lists, groups, tags, double_optin (null = the service's own setting), update_existing, field_map, ...].
   */
  abstract public function subscribe(array $creds, array $contact, array $options): array;

  /**
   * Credentials and options from the settings of a Classic Popup popup (params['tpl']): ['creds' => [], 'options' => []].
   * The Classic subscribe handler calls it for popups that still keep their own per-popup keys.
   */
  public static function fromClassic(array $tpl): array
  {
    return ['creds' => [], 'options' => []];
  }

  public function lastError(): string
  {
    return $this->lastError;
  }

  /** The service as the admin screen needs it */
  public function definition(): array
  {
    return [
      'key' => $this->key(),
      'label' => $this->label(),
      'pro' => $this->isPro(),
      'state' => $this->state(),
      'unavailable' => $this->unavailableReason(),
      'description' => $this->description(),
      'fields' => $this->authFields(),
      'supports' => $this->supports(),
    ];
  }

  /** Keys of the credentials that are stored encrypted */
  public function secretKeys(): array
  {
    $keys = [];
    foreach ($this->authFields() as $key => $field) {
      if (!empty($field['secret']) || (isset($field['type']) && $field['type'] === 'password')) {
        $keys[] = (string) $key;
      }
    }
    return $keys;
  }

  /* ------------------------------------------------------------------ results */

  protected function result(bool $ok, string $status, string $error = '', array $extra = []): array
  {
    return array_merge(['ok' => $ok, 'status' => $status, 'error' => $error], $extra);
  }

  protected function success(string $status = 'subscribed', array $extra = []): array
  {
    return $this->result(true, $status, '', $extra);
  }

  protected function failure(string $error, string $status = 'error', array $extra = []): array
  {
    return $this->result(false, $status, $error, $extra);
  }

  /** One status for several lists: pending wins, then subscribed, updated, exists */
  public static function mergeStatuses(array $statuses): string
  {
    foreach (['pending', 'subscribed', 'updated', 'exists'] as $status) {
      if (in_array($status, $statuses, true)) {
        return $status;
      }
    }
    return 'subscribed';
  }

  /* ------------------------------------------------------------------ input */

  /** [email, first_name, last_name, name, fields, ip, tags]: names split on the first space, values scalar strings */
  public static function normalizeContact(array $contact): array
  {
    $fields = [];
    if (isset($contact['fields']) && is_array($contact['fields'])) {
      foreach ($contact['fields'] as $key => $value) {
        $key = trim((string) $key);
        if ($key === '') {
          continue;
        }
        $fields[$key] = self::scalar($value);
      }
    }
    $email = trim(self::scalar($contact['email'] ?? ($fields['email'] ?? '')));
    $first = trim(self::scalar($contact['first_name'] ?? ($fields['first_name'] ?? '')));
    $last = trim(self::scalar($contact['last_name'] ?? ($fields['last_name'] ?? '')));
    $name = trim((string) preg_replace('/\s+/u', ' ', self::scalar($contact['name'] ?? ($fields['name'] ?? ''))));
    if ($name !== '' && $first === '' && $last === '') {
      $parts = explode(' ', $name, 2);
      $first = $parts[0];
      $last = isset($parts[1]) ? $parts[1] : '';
    }
    if ($name === '') {
      $name = trim($first . ' ' . $last);
    }
    unset($fields['email'], $fields['name'], $fields['first_name'], $fields['last_name']);
    $tags = [];
    foreach ((array) ($contact['tags'] ?? []) as $tag) {
      $tag = trim(self::scalar($tag));
      if ($tag !== '') {
        $tags[] = $tag;
      }
    }
    $ip = trim(self::scalar($contact['ip'] ?? ''));
    return [
      'email' => $email,
      'first_name' => $first,
      'last_name' => $last,
      'name' => $name,
      'fields' => $fields,
      'ip' => filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '',
      'tags' => array_values(array_unique($tags)),
    ];
  }

  /** Defaults for the subscribe options; lists / groups / tags become arrays of strings */
  public static function normalizeOptions(array $options): array
  {
    $out = $options;
    $out['lists'] = self::idList($options['lists'] ?? []);
    $out['groups'] = self::idList($options['groups'] ?? []);
    $out['tags'] = self::idList($options['tags'] ?? []);
    $dbl = array_key_exists('double_optin', $options) ? $options['double_optin'] : null;
    if ($dbl === null || $dbl === '') {
      $out['double_optin'] = null;
    } else {
      $out['double_optin'] = is_bool($dbl) ? $dbl : (bool) filter_var($dbl, FILTER_VALIDATE_BOOLEAN);
    }
    $out['update_existing'] = !array_key_exists('update_existing', $options) || !empty($options['update_existing']);
    $out['field_map'] = isset($options['field_map']) && is_array($options['field_map']) ? $options['field_map'] : [];
    return $out;
  }

  /** An array or a comma-separated string of ids → unique non-empty strings */
  public static function idList($value): array
  {
    if (is_string($value) || is_int($value)) {
      $value = explode(',', (string) $value);
    }
    $out = [];
    foreach ((array) $value as $item) {
      $item = trim(self::scalar($item));
      if ($item !== '' && !in_array($item, $out, true)) {
        $out[] = $item;
      }
    }
    return $out;
  }

  protected static function scalar($value): string
  {
    if (is_array($value)) {
      return implode(', ', array_map([__CLASS__, 'scalar'], $value));
    }
    if (is_bool($value)) {
      return $value ? '1' : '0';
    }
    return is_scalar($value) ? (string) $value : '';
  }

  /** Custom fields after the field map: [remoteKey => value]; a key mapped to '' is dropped */
  protected function mapFields(array $fields, array $options): array
  {
    $map = isset($options['field_map']) && is_array($options['field_map']) ? $options['field_map'] : [];
    $out = [];
    foreach ($fields as $key => $value) {
      $key = (string) $key;
      if (array_key_exists($key, $map)) {
        $key = trim(self::scalar($map[$key]));
      }
      if ($key === '' || $value === '') {
        continue;
      }
      $out[$key] = $value;
    }
    return $out;
  }

  protected function cred(array $creds, string $key, string $default = ''): string
  {
    if (!isset($creds[$key]) || !is_scalar($creds[$key])) {
      return $default;
    }
    $value = trim((string) $creds[$key]);
    return $value === '' ? $default : $value;
  }

  /** '' or "Enter: API key, …" for required credentials that are empty */
  protected function missingCreds(array $creds, array $keys): string
  {
    $fields = $this->authFields();
    $missing = [];
    foreach ($keys as $key) {
      if ($this->cred($creds, $key) === '') {
        $missing[] = isset($fields[$key]['label']) ? $fields[$key]['label'] : $key;
      }
    }
    if (!$missing) {
      return '';
    }
    /* translators: 1: service name, 2: list of settings */
    return sprintf(__('%1$s: please enter %2$s.', 'popup-by-supsystic'), $this->label(), implode(', ', $missing));
  }

  /* ------------------------------------------------------------------ HTTP */

  /**
   * One HTTP request. $args: headers, json (array → JSON body), form (array → urlencoded body), body (raw), query
   * (array added to the URL), timeout (s, default 15), redirection.
   * Returns ['code' => int (0 = no answer), 'body' => string, 'json' => mixed|null, 'headers' => array, 'error' => string].
   */
  protected function http(string $method, string $url, array $args = []): array
  {
    $headers = isset($args['headers']) && is_array($args['headers']) ? $args['headers'] : [];
    $body = null;
    if (array_key_exists('json', $args)) {
      $body = wp_json_encode($args['json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
      $headers['Content-Type'] = 'application/json';
    } elseif (isset($args['form']) && is_array($args['form'])) {
      $body = http_build_query($args['form'], '', '&');
      $headers['Content-Type'] = 'application/x-www-form-urlencoded';
    } elseif (isset($args['body'])) {
      $body = (string) $args['body'];
    }
    if (!isset($headers['Accept'])) {
      $headers['Accept'] = 'application/json';
    }
    if (!empty($args['query']) && is_array($args['query'])) {
      $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($args['query'], '', '&', PHP_QUERY_RFC3986);
    }
    $request = [
      'method' => strtoupper($method),
      'timeout' => isset($args['timeout']) ? (int) $args['timeout'] : 15,
      'redirection' => isset($args['redirection']) ? (int) $args['redirection'] : 3,
      'headers' => $headers,
      'user-agent' => self::userAgent(),
    ];
    if ($body !== null) {
      $request['body'] = $body;
    }
    $response = wp_remote_request($url, apply_filters('ppsgen_list_http_args', $request, $url, $this->key()));
    if (is_wp_error($response)) {
      return ['code' => 0, 'body' => '', 'json' => null, 'headers' => [], 'error' => $response->get_error_message()];
    }
    $raw = (string) wp_remote_retrieve_body($response);
    $json = null;
    if ($raw !== '') {
      $json = json_decode($raw, true);
    }
    $responseHeaders = wp_remote_retrieve_headers($response);
    if (is_object($responseHeaders) && method_exists($responseHeaders, 'getAll')) {
      $responseHeaders = $responseHeaders->getAll();
    }
    return [
      'code' => (int) wp_remote_retrieve_response_code($response),
      'body' => $raw,
      'json' => $json,
      'headers' => is_array($responseHeaders) ? $responseHeaders : [],
      'error' => '',
    ];
  }

  public static function userAgent(): string
  {
    $ces = defined('PPSGEN_VERSION') ? PPSGEN_VERSION : '2';
    return 'CES/' . $ces . ' (Customer Engagement System for WordPress/' . get_bloginfo('version') . ')';
  }

  /** A readable message from a failed response: "Service: message (HTTP 400)" */
  protected function apiError(array $res, string $fallback = ''): string
  {
    if (!empty($res['error'])) {
      /* translators: 1: service name, 2: connection error */
      return sprintf(__('%1$s could not be reached: %2$s', 'popup-by-supsystic'), $this->label(), $res['error']);
    }
    $msg = self::messageFrom($res['json'] ?? null);
    if ($msg === '') {
      $text = trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags((string) ($res['body'] ?? ''))));
      if ($text !== '' && strlen($text) <= 300) {
        $msg = $text;
      }
    }
    if ($msg === '') {
      $msg = $fallback !== '' ? $fallback : __('unexpected answer', 'popup-by-supsystic');
    }
    $msg = self::shorten($msg, 400);
    $code = (int) ($res['code'] ?? 0);
    return $code > 0 ? sprintf('%s: %s (HTTP %d)', $this->label(), $msg, $code) : sprintf('%s: %s', $this->label(), $msg);
  }

  /** The usual error shapes of REST APIs */
  public static function messageFrom($json): string
  {
    if (is_string($json)) {
      return trim($json);
    }
    if (!is_array($json) || !$json) {
      return '';
    }
    // ["message", "message"]
    if (array_keys($json) === range(0, count($json) - 1) && count(array_filter($json, 'is_scalar')) === count($json)) {
      return implode(' — ', array_map('strval', array_slice($json, 0, 3)));
    }
    $parts = [];
    foreach (['title', 'detail', 'message', 'Message', 'error_description', 'description', 'Output', 'reponse', 'error_message'] as $key) {
      if (isset($json[$key]) && is_string($json[$key]) && trim($json[$key]) !== '' && !in_array(trim($json[$key]), $parts, true)) {
        $parts[] = trim($json[$key]);
      }
    }
    if (isset($json['error'])) {
      if (is_string($json['error']) && trim($json['error']) !== '') {
        $parts[] = trim($json['error']);
      } elseif (is_array($json['error'])) {
        $inner = self::messageFrom($json['error']);
        if ($inner !== '') {
          $parts[] = $inner;
        }
      }
    }
    if (!empty($json['errors'])) {
      $errors = is_array($json['errors']) ? $json['errors'] : [$json['errors']];
      foreach (array_slice($errors, 0, 3, true) as $field => $error) {
        $text = is_array($error) ? self::messageFrom($error) : (is_scalar($error) ? trim((string) $error) : '');
        if (is_array($error) && isset($error['field']) && is_string($error['field']) && $error['field'] !== '' && $text !== '') {
          $text = $error['field'] . ': ' . $text;
        } elseif (is_string($field) && $text !== '') {
          $text = $field . ': ' . $text;
        }
        if ($text !== '') {
          $parts[] = $text;
        }
      }
    }
    if (!$parts && isset($json[0]) && is_array($json[0])) {
      return self::messageFrom($json[0]);
    }
    return implode(' — ', array_unique($parts));
  }

  protected static function shorten(string $text, int $max): string
  {
    if (function_exists('mb_strlen') && mb_strlen($text) > $max) {
      return mb_substr($text, 0, $max - 1) . '…';
    }
    return strlen($text) > $max ? substr($text, 0, $max - 1) . '…' : $text;
  }

  /** 401 / 403 → the admin has to connect the account again */
  protected function statusForCode(int $code): string
  {
    return in_array($code, [401, 403], true) ? 'reconnect' : 'error';
  }

  /** Remembers a successful lookup across requests (transient); nothing is cached when $compute returns empty */
  protected function remember(string $name, int $ttl, callable $compute)
  {
    $key = 'ppsgen_lp_' . md5($this->key() . '|' . $name);
    if (array_key_exists($key, $this->memo)) {
      return $this->memo[$key];
    }
    $cached = get_transient($key);
    if ($cached !== false) {
      return $this->memo[$key] = $cached;
    }
    $value = $compute();
    if (!empty($value)) {
      set_transient($key, $value, $ttl);
      $this->memo[$key] = $value;
    }
    return $value;
  }

  /** Items of a list answer that may be wrapped: [..], {data: [..]}, {<wrap>: [..]} */
  protected static function items($json, array $wraps = []): array
  {
    if (!is_array($json)) {
      return [];
    }
    foreach (array_merge($wraps, ['data', 'items', 'results', 'result', 'list', 'lists']) as $wrap) {
      if (isset($json[$wrap]) && is_array($json[$wrap])) {
        return self::items($json[$wrap], []);
      }
    }
    $isList = array_keys($json) === range(0, count($json) - 1);
    return $isList ? array_values(array_filter($json, 'is_array')) : [];
  }

  /** [id => name] from items, with the first id / name key found */
  protected static function pairs(array $items, array $idKeys, array $nameKeys): array
  {
    $out = [];
    foreach ($items as $item) {
      if (!is_array($item)) {
        continue;
      }
      $id = '';
      foreach ($idKeys as $k) {
        if (isset($item[$k]) && is_scalar($item[$k]) && (string) $item[$k] !== '') {
          $id = (string) $item[$k];
          break;
        }
      }
      if ($id === '') {
        continue;
      }
      $name = $id;
      foreach ($nameKeys as $k) {
        if (isset($item[$k]) && is_scalar($item[$k]) && (string) $item[$k] !== '') {
          $name = (string) $item[$k];
          break;
        }
      }
      $out[$id] = $name;
    }
    return $out;
  }

  /* ------------------------------------------------------------------ Classic Popup settings */

  /** A Classic popup setting (params['tpl'][$key]) as a trimmed string */
  public static function classicValue(array $tpl, string $key): string
  {
    return isset($tpl[$key]) ? trim(self::scalar($tpl[$key])) : '';
  }

  /** A Classic popup list setting: array or comma-separated string */
  public static function classicList(array $tpl, string $key): array
  {
    return isset($tpl[$key]) ? self::idList($tpl[$key]) : [];
  }

  /** A Classic Popup global setting (option pps_opts_data), "_enc" values decoded */
  public static function classicOption(string $key): string
  {
    $opts = get_option('pps_opts_data');
    if (!is_array($opts) || !isset($opts[$key])) {
      return '';
    }
    $value = is_array($opts[$key]) ? ($opts[$key]['value'] ?? '') : $opts[$key];
    if (!is_scalar($value)) {
      return '';
    }
    $value = (string) $value;
    if (substr($value, -4) === '_enc') {
      $decoded = base64_decode(substr($value, 0, -4), true);
      return $decoded === false ? '' : trim($decoded);
    }
    return trim($value);
  }
}
