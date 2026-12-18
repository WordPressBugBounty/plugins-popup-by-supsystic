<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Bot protection of CES forms (also the forms inside popups): Settings › Forms › bot_protection.
 * Types: none, honeypot, google_recaptcha_v2 (checkbox), google_recaptcha_v2_hidden (invisible), recaptcha_v3 (score),
 * turnstile (Cloudflare), hcaptcha, altcha (proof of work on this server: no account, no keys, no cookies).
 * The site side is public/assets/js/ppsgen.frontend.captcha.js; the posted answer is checked here.
 */
class CesCaptchaPpsgen
{
  const TYPES = ['none', 'honeypot', 'google_recaptcha_v2', 'google_recaptcha_v2_hidden', 'recaptcha_v3', 'turnstile', 'hcaptcha', 'altcha'];

  // site key option, secret option, field the widget posts, check URL
  const PROVIDERS = [
    'google_recaptcha_v2' => ['google_recaptchav2_public', 'google_recaptchav2_secret', 'g-recaptcha-response', 'https://www.google.com/recaptcha/api/siteverify'],
    'google_recaptcha_v2_hidden' => ['google_recaptchav2_hidden_public', 'google_recaptchav2_hidden_secret', 'g-recaptcha-response', 'https://www.google.com/recaptcha/api/siteverify'],
    'recaptcha_v3' => ['recaptcha_v3_public', 'recaptcha_v3_secret', 'g-recaptcha-response', 'https://www.google.com/recaptcha/api/siteverify'],
    'turnstile' => ['turnstile_public', 'turnstile_secret', 'cf-turnstile-response', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'],
    'hcaptcha' => ['hcaptcha_public', 'hcaptcha_secret', 'h-captcha-response', 'https://api.hcaptcha.com/siteverify'],
  ];

  const V3_ACTION = 'ppsgen_form';
  const ALTCHA_MAX = 50000;
  const ALTCHA_TTL = 1200;

  /** The saved settings: ['type', 'site', 'secret', 'score'] */
  public static function settings(): array
  {
    $model = FramePpsgen::getInstance()->getModule('form')->getModel();
    $get = static function ($key) use ($model) {
      $v = $model->getOption($key, 'options', 0, 'form');
      return is_scalar($v) ? trim((string) $v) : '';
    };
    $type = $get('bot_protection');
    if (!in_array($type, self::TYPES, true)) {
      $type = 'none';
    }
    $site = '';
    $secret = '';
    if (isset(self::PROVIDERS[$type])) {
      $site = $get(self::PROVIDERS[$type][0]);
      $secret = $get(self::PROVIDERS[$type][1]);
    }
    $score = (float) ($get('recaptcha_v3_score') !== '' ? $get('recaptcha_v3_score') : 0.5);
    return ['type' => $type, 'site' => $site, 'secret' => $secret, 'score' => max(0.0, min(1.0, $score))];
  }

  /** Is the protection set up enough to draw and to check (a provider without keys stays off, as before) */
  public static function ready(array $s): bool
  {
    if (in_array($s['type'], ['honeypot', 'altcha'], true)) {
      return true;
    }
    return isset(self::PROVIDERS[$s['type']]) && $s['site'] !== '' && $s['secret'] !== '';
  }

  /**
   * Check the answer posted with a form. $post: the raw POST array. Returns [ok, message for the visitor].
   * $override (the admin "Test" button): type / secret / score to use instead of the saved ones.
   */
  public static function verify(array $s, array $post, string $ip = '', array $override = []): array
  {
    $s = array_merge($s, $override);
    $type = $s['type'];
    if ($type === 'honeypot') {
      return empty($post['hnp']) ? [true, ''] : [false, esc_html__('Bot is detected.', 'popup-by-supsystic')];
    }
    if ($type === 'altcha') {
      $payload = isset($post['altcha']) && is_string($post['altcha']) ? wp_unslash($post['altcha']) : '';
      if ($payload === '') {
        return [false, esc_html__('Please wait a moment: the anti-spam check is still running, then send again.', 'popup-by-supsystic')];
      }
      return self::altchaVerify($payload) ? [true, ''] : [false, esc_html__('The anti-spam check did not pass. Please send the form again.', 'popup-by-supsystic')];
    }
    if (!isset(self::PROVIDERS[$type])) {
      return [true, ''];
    }
    [, , $field, $url] = self::PROVIDERS[$type];
    $token = isset($post[$field]) && is_string($post[$field]) ? trim(wp_unslash($post[$field])) : '';
    if ($token === '') {
      return [false, esc_html__('Please confirm that you are not a robot.', 'popup-by-supsystic')];
    }
    $body = ['secret' => $s['secret'], 'response' => $token];
    if ($ip !== '') {
      $body['remoteip'] = $ip;
    }
    if ($type === 'hcaptcha' && $s['site'] !== '') {
      $body['sitekey'] = $s['site'];
    }
    $res = wp_remote_post($url, ['timeout' => 10, 'body' => $body]);
    if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) >= 500) {
      return [false, esc_html__('We could not reach the anti-spam check. Please try again in a moment.', 'popup-by-supsystic'), ['http' => is_wp_error($res) ? $res->get_error_message() : wp_remote_retrieve_response_code($res)]];
    }
    $data = json_decode((string) wp_remote_retrieve_body($res), true);
    $data = is_array($data) ? $data : [];
    $codes = isset($data['error-codes']) && is_array($data['error-codes']) ? array_map('strval', $data['error-codes']) : [];
    if (empty($data['success'])) {
      return [false, esc_html__('The anti-spam check did not pass. Please try again.', 'popup-by-supsystic'), ['codes' => $codes]];
    }
    if ($type === 'recaptcha_v3') {
      $score = isset($data['score']) ? (float) $data['score'] : 0.0;
      $action = isset($data['action']) ? (string) $data['action'] : '';
      if ($action !== '' && $action !== self::V3_ACTION) {
        return [false, esc_html__('The anti-spam check did not pass. Please try again.', 'popup-by-supsystic'), ['codes' => ['action-mismatch'], 'score' => $score]];
      }
      if ($score < $s['score']) {
        return [false, esc_html__('Our anti-spam check thinks this may be automated. Please try again.', 'popup-by-supsystic'), ['codes' => ['low-score'], 'score' => $score]];
      }
      return [true, '', ['score' => $score]];
    }
    return [true, '', ['codes' => $codes]];
  }

  /* ---------------------------------------------------------------- ALTCHA (proof of work, this server only) */

  protected static function altchaKey(): string
  {
    $key = (string) get_option('ppsgen_altcha_key', '');
    if (strlen($key) < 32) {
      $key = wp_generate_password(48, false, false);
      update_option('ppsgen_altcha_key', $key, false);
    }
    return $key;
  }

  /** A new challenge (the ALTCHA format: the site finds the number, the server checks hash + signature + expiry) */
  public static function altchaChallenge(): array
  {
    $max = (int) apply_filters('ppsgen_altcha_maxnumber', self::ALTCHA_MAX);
    $max = max(1000, min(1000000, $max));
    $salt = bin2hex(random_bytes(12)) . '?expires=' . (time() + self::ALTCHA_TTL);
    $number = random_int(0, $max);
    $challenge = hash('sha256', $salt . $number);
    return [
      'algorithm' => 'SHA-256',
      'challenge' => $challenge,
      'maxnumber' => $max,
      'salt' => $salt,
      'signature' => hash_hmac('sha256', $challenge, self::altchaKey()),
    ];
  }

  public static function altchaVerify(string $payload): bool
  {
    $json = base64_decode($payload, true);
    $d = $json !== false ? json_decode($json, true) : null;
    if (!is_array($d)) {
      return false;
    }
    foreach (['algorithm', 'challenge', 'number', 'salt', 'signature'] as $k) {
      if (!isset($d[$k]) || !is_scalar($d[$k])) {
        return false;
      }
    }
    if ($d['algorithm'] !== 'SHA-256' || !preg_match('/^\d+$/', (string) $d['number'])) {
      return false;
    }
    $salt = (string) $d['salt'];
    $challenge = (string) $d['challenge'];
    if (!preg_match('/[?&]expires=(\d+)/', $salt, $m) || (int) $m[1] < time()) {
      return false;
    }
    if (!hash_equals($challenge, hash('sha256', $salt . $d['number']))) {
      return false;
    }
    if (!hash_equals(hash_hmac('sha256', $challenge, self::altchaKey()), (string) $d['signature'])) {
      return false;
    }
    // each solved challenge counts once
    $used = 'ppsgen_altcha_' . substr($challenge, 0, 40);
    if (get_transient($used)) {
      return false;
    }
    set_transient($used, 1, max(60, (int) $m[1] - time()));
    return true;
  }
}
