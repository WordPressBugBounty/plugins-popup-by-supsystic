<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Login / registration forms and the captcha of the popups moved from Classic Popup (CES 2.3.0, decision 12-16: what is
 * free for a CES popup is free for a moved one — CES forms log in, sign up and carry a captcha in Free). Classic had them
 * in Classic PopUp PRO (login and sub_fields modules); CES PRO carried them for the moved popups until 2.3.0 was
 * finished. On the free plugin's own hooks (forms.php, render.php, subscribe.php, ajax.php, module.php):
 *
 * - ppsgen_classic_login_markup     → ClassicLayoutLoginMarkupPpsgen (Classic loginPps render methods, login-markup.php)
 * - ppsgen_classic_before_render    → login / registration button label (Classic loginPps::beforePopUpRender)
 * - ppsgen_classic_enqueue          → Classic's login / registration script
 * - ppsgen_classic_login_request    → AJAX login / registration (login.php, Classic's JSON)
 * - ppsgen_classic_captcha_markup   → Classic's captcha markup + its scripts (reCAPTCHA v2 / v3, hCaptcha, Turnstile)
 * - ppsgen_classic_sub_captcha      → the server check of the captcha (captcha.php)
 * Registrations (pps_registrations) become CES contacts after the move: registrations.php.
 */
final class ClassicLayoutLoginCaptchaPpsgen
{
  /** @var ClassicLayoutLoginMarkupPpsgen|null */
  private static $markup;

  public static function register(): void
  {
    add_filter('ppsgen_classic_login_markup', [__CLASS__, 'loginMarkup']);
    add_filter('ppsgen_classic_before_render', [__CLASS__, 'beforeRender']);
    add_action('ppsgen_classic_enqueue', [__CLASS__, 'enqueue'], 10, 2);
    add_action('ppsgen_classic_login_request', [__CLASS__, 'loginRequest'], 10, 3);
    add_filter('ppsgen_classic_captcha_markup', [__CLASS__, 'captchaMarkup'], 10, 3);
    add_filter('ppsgen_classic_sub_captcha', [__CLASS__, 'verifyCaptcha'], 10, 4);
  }

  // ---- login / registration ---------------------------------------------------------------------------------------

  /** The Classic login module for the form builder (forms.php) */
  public static function loginMarkup($provider)
  {
    if (is_object($provider)) {
      return $provider;
    }
    return self::markup();
  }

  public static function markup(): ClassicLayoutLoginMarkupPpsgen
  {
    if (!self::$markup) {
      require_once __DIR__ . '/login-markup.php';
      self::$markup = new ClassicLayoutLoginMarkupPpsgen();
    }
    return self::$markup;
  }

  /** Classic loginPps::beforePopUpRender(): the form's submit button gets the login / registration label */
  public static function beforeRender($popup)
  {
    if (!is_array($popup) || !isset($popup['params']['tpl']) || !is_array($popup['params']['tpl'])) {
      return $popup;
    }
    if (self::markup()->isUserLoggedIn() && !is_admin()) {
      return $popup;
    }
    $tpl = &$popup['params']['tpl'];
    if (!empty($tpl['enb_login']) && !empty($tpl['login_btn_label'])) {
      $tpl['original_sub_label'] = isset($tpl['sub_btn_label']) ? $tpl['sub_btn_label'] : '';
      $tpl['sub_btn_label'] = $tpl['login_btn_label'];
    } elseif (!empty($tpl['enb_reg']) && !empty($tpl['reg_btn_label'])) {
      $tpl['original_sub_label'] = isset($tpl['sub_btn_label']) ? $tpl['sub_btn_label'] : '';
      $tpl['sub_btn_label'] = $tpl['reg_btn_label'];
    }
    unset($tpl);
    return $popup;
  }

  /**
   * admin-ajax.php?pl=pps&mod=login&action=login|register (routed by ajax.php): answers with Classic's JSON and exits.
   * The handler extends the Classic subscribe handler (registration = its "WordPress" destination).
   */
  public static function loginRequest($action, $layoutModel = null, $popupModule = null): void
  {
    if (!in_array($action, ['login', 'register'], true) || !$layoutModel) {
      return;
    }
    require_once __DIR__ . '/subscribe.php';
    require_once __DIR__ . '/login.php';
    (new ClassicLayoutLoginHandlerPpsgen($layoutModel, $popupModule))->handle((string) $action);
  }

  /** Classic loginPps::checkPopupListBeforeRender(): the login / registration script for logged-out visitors */
  public static function enqueue($queue, $url = ''): void
  {
    if (!is_array($queue) || (self::markup()->isUserLoggedIn() && !is_admin())) {
      return;
    }
    foreach ($queue as $p) {
      if (!empty($p['params']['tpl']['enb_login']) || !empty($p['params']['tpl']['enb_reg'])) {
        wp_enqueue_script('ppsgen-classic-login', self::url('js/frontend.login.js'), ['jquery', 'ppsgen-classic-popup'], PPSGEN_VERSION, true);
        return;
      }
    }
  }

  // ---- captcha ------------------------------------------------------------------------------------------------------

  /** Server check of the captcha: true, or the errors (Classic sub_fieldsPps::validateCaptcha) */
  public static function verifyCaptcha($result, $captType = 'recaptcha', $tpl = [], $d = [])
  {
    if ($result !== null) {
      return $result;
    }
    require_once __DIR__ . '/captcha.php';
    return ClassicLayoutCaptchaPpsgen::verify((string) $captType, is_array($tpl) ? $tpl : [], is_array($d) ? $d : []);
  }

  /** Classic's captcha markup (forms.php has it) and the captcha's scripts, as Classic's htmlPps enqueued them */
  public static function captchaMarkup($html, $captType = 'recaptcha', $popup = [])
  {
    if ($html !== null) {
      return $html;
    }
    $popup = is_array($popup) ? $popup : [];
    $tpl = isset($popup['params']['tpl']) && is_array($popup['params']['tpl']) ? $popup['params']['tpl'] : [];
    $ver = PPSGEN_VERSION;
    switch ($captType) {
      case 'recaptcha_v3':
        wp_enqueue_script('ppsgen-classic-captcha', self::url('js/frontend.captcha.js'), ['jquery'], $ver, true);
        $sitekey = isset($tpl['recapv3_site_key']) && is_scalar($tpl['recapv3_site_key']) ? (string) $tpl['recapv3_site_key'] : '';
        // One handle, as Classic: the first v3 site key of the page loads the API
        // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's API, as in Classic
        wp_enqueue_script('ppsgen-classic-recaptcha-v3-api', 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode($sitekey), ['ppsgen-classic-captcha'], null, true);
        break;
      case 'hcaptcha':
        wp_enqueue_script('ppsgen-classic-captcha', self::url('js/frontend.captcha.js'), ['jquery'], $ver, true);
        // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- hCaptcha's API, as in Classic
        wp_enqueue_script('ppsgen-classic-hcaptcha-api', 'https://js.hcaptcha.com/1/api.js?render=explicit&onload=ppsHcaptchaApiLoaded', ['ppsgen-classic-captcha'], null, true);
        break;
      case 'turnstile':
        wp_enqueue_script('ppsgen-classic-captcha', self::url('js/frontend.captcha.js'), ['jquery'], $ver, true);
        // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Cloudflare's API, as in Classic
        wp_enqueue_script('ppsgen-classic-turnstile-api', 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=ppsTurnstileApiLoaded', ['ppsgen-classic-captcha'], null, true);
        break;
      default:
        wp_enqueue_script('ppsgen-classic-recaptcha', self::url('js/google.recaptcha.js'), ['jquery'], $ver, true);
        // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's API, as in Classic
        wp_enqueue_script('ppsgen-classic-recaptcha-api', 'https://www.google.com/recaptcha/api.js?onload=ppsInitCaptcha&render=explicit', ['ppsgen-classic-recaptcha'], null, true);
        break;
    }
    return ClassicLayoutFormsPpsgen::captchaMarkup($captType, $popup);
  }

  // ---- helpers ----------------------------------------------------------------------------------------------------

  /** Classic utilsPps::getIP(): proxy headers first, values as Classic read them (sanitize_text_field, still slashed) */
  public static function classicIp(): string
  {
    foreach (['HTTP_CLIENT_IP', 'HTTP_X_REAL_IP', 'HTTP_X_SUCURI_CLIENTIP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
      // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Classic's exact value
      if (!empty($_SERVER[$key]) && is_scalar($_SERVER[$key])) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Classic's exact value
        return sanitize_text_field((string) $_SERVER[$key]);
      }
    }
    return '';
  }

  private static function url(string $path): string
  {
    return PPSGEN_PLUGIN_URL . 'public/assets/classic/' . $path;
  }
}
