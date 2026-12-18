<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Server check of the captcha of a Classic subscribe / registration form (Classic PopUp PRO sub_fieldsPps::
 * validateCaptcha, legacy/sub_fields/mod.php): reCAPTCHA v2 (capt_secret_key, g-recaptcha-response), reCAPTCHA v3
 * (recapv3_secret_key, recapv3-response, score >= 0.5), hCaptcha (hcap_secret_key, h-captcha-response), Cloudflare
 * Turnstile (turnstile_secret_key, cf-turnstile-response). Same requests (secret, response, remoteip) and the same
 * error texts as Classic. verify() returns true, or the list of errors Classic pushed.
 */
class ClassicLayoutCaptchaPpsgen
{
  const TD = 'popup-by-supsystic';
  const RECAPTCHA_URL = 'https://www.google.com/recaptcha/api/siteverify';
  const HCAPTCHA_URL = 'https://hcaptcha.com/siteverify';
  const TURNSTILE_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

  /** @return true|array */
  public static function verify(string $type, array $tpl, array $d)
  {
    switch ($type) {
      case 'recaptcha_v3':
        return self::recaptchaV3($tpl, $d);
      case 'hcaptcha':
        return self::hcaptcha($tpl, $d);
      case 'turnstile':
        return self::turnstile($tpl, $d);
      case 'recaptcha':
      default:
        return self::recaptchaV2($tpl['capt_secret_key'] ?? '', $d['g-recaptcha-response'] ?? '');
    }
  }

  protected static function hcaptcha(array $tpl, array $d)
  {
    $response = $d['h-captcha-response'] ?? '';
    if (empty($response)) {
      return [__('Please prove that you are not a robot - check hCaptcha.', self::TD)];
    }
    $res = self::post(self::HCAPTCHA_URL, $tpl['hcap_secret_key'] ?? '', $response);
    if (is_wp_error($res)) {
      return [$res->get_error_message()];
    }
    if (empty($res['body'])) {
      return [__('There was a problem with sending request to the hCaptcha validation server.', self::TD)];
    }
    $resArr = self::json($res['body']);
    if (!empty($resArr['success'])) {
      return true;
    }
    return [__('hCaptcha verification failed. Please try again.', self::TD)];
  }

  protected static function turnstile(array $tpl, array $d)
  {
    $response = $d['cf-turnstile-response'] ?? '';
    if (empty($response)) {
      return [__('Please prove that you are not a robot - check the captcha.', self::TD)];
    }
    $res = self::post(self::TURNSTILE_URL, $tpl['turnstile_secret_key'] ?? '', $response);
    if (is_wp_error($res)) {
      return [$res->get_error_message()];
    }
    if (empty($res['body'])) {
      return [__('There was a problem with sending request to the Cloudflare Turnstile validation server.', self::TD)];
    }
    $resArr = self::json($res['body']);
    if (!empty($resArr['success'])) {
      return true;
    }
    return [__('Turnstile verification failed. Please try again.', self::TD)];
  }

  protected static function recaptchaV3(array $tpl, array $d)
  {
    $token = $d['recapv3-response'] ?? '';
    if (empty($token)) {
      return [__('Please refresh the page and try again (captcha verification token missing).', self::TD)];
    }
    $res = self::post(self::RECAPTCHA_URL, $tpl['recapv3_secret_key'] ?? '', $token);
    if (is_wp_error($res)) {
      return [$res->get_error_message()];
    }
    if (empty($res['body'])) {
      return [__('There was a problem with sending request to Google reCaptcha validation server.', self::TD)];
    }
    $resArr = self::json($res['body']);
    if (empty($resArr['success'])) {
      return [__('reCaptcha verification failed. Please try again.', self::TD)];
    }
    $score = isset($resArr['score']) && is_scalar($resArr['score']) ? (float) $resArr['score'] : 0;
    if ($score < 0.5) {
      return [__('Your submission was flagged as suspicious by reCaptcha. Please try again.', self::TD)];
    }
    return true;
  }

  /** Classic validateReCaptcha(): Google's error codes mapped to Classic's texts, unknown codes as they came */
  protected static function recaptchaV2($secret, $response)
  {
    $res = self::post(self::RECAPTCHA_URL, $secret, $response);
    if (is_wp_error($res)) {
      return [$res->get_error_message()];
    }
    $resArr = !empty($res['body']) ? self::json($res['body']) : null;
    if (empty($resArr)) {
      return [__('There was a problem with sending request to Google reCaptcha validation server. Please make sure that your server have possibility to send server-server requests. Ask your hosting provider about this.', self::TD)];
    }
    if (!empty($resArr['success'])) {
      return true;
    }
    $errorsDesc = [
      'missing-input-secret' => __('reCaptcha: The secret parameter is missing.', self::TD),
      'invalid-input-secret' => __('reCaptcha: The secret parameter is invalid or malformed.', self::TD),
      'missing-input-response' => __('Please prove that you are not a robot - check reCaptcha.', self::TD),
      'invalid-input-response' => __('reCaptcha: The response parameter is invalid or malformed.', self::TD),
    ];
    $codes = is_array($resArr) && isset($resArr['error-codes']) ? $resArr['error-codes'] : null;
    $errors = [];
    foreach (is_array($codes) ? $codes : [] as $errCode) {
      if (is_scalar($errCode) && isset($errorsDesc[$errCode])) {
        $errors[] = $errorsDesc[$errCode];
      }
    }
    if ($errors) {
      return $errors;
    }
    // Classic pushed the raw codes (a list is merged, anything else becomes one entry)
    return is_array($codes) ? array_merge([], $codes) : [$codes];
  }

  /** wp_remote_post() the way Classic sent it */
  protected static function post(string $url, $secret, $response)
  {
    $ip = ClassicLayoutLoginCaptchaPpsgen::classicIp();
    return wp_remote_post($url, [
      'body' => [
        'secret' => $secret,
        'response' => $response,
        'remoteip' => $ip,
      ],
    ]);
  }

  /** Classic utilsPps::jsonDecode() of a response body */
  protected static function json($body)
  {
    if (is_array($body)) {
      return $body;
    }
    return empty($body) ? [] : json_decode((string) $body, true);
  }
}
