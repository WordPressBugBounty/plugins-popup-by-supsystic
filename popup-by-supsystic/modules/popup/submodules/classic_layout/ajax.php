<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The Classic front-end runtime (moved popups, and pages a page cache saved with Classic's markup) posts to
 * admin-ajax.php with pl=pps, mod=<module>, action=<method> — Classic's own routing. CES answers these requests while
 * Classic's code is not loaded. The CES frame skips AJAX requests of other plugins, so it is started here on demand.
 */
class ClassicLayoutAjaxPpsgen
{
  /**
   * WordPress ajax actions the Classic runtime calls on the site (Classic registered them only for pl=pps); login and
   * register are the Classic PRO login / registration forms (answered by CES PRO)
   */
  const ACTIONS = ['add', 'updateNonce', 'subscribe', 'login', 'register'];

  public static function register(): void
  {
    self::confirmLink();
    // Classic's own code answers these requests while it is shipped (CES up to 2.2.x)
    if (!wp_doing_ajax() || (function_exists('ppsgen_legacy_code_exists') && ppsgen_legacy_code_exists())) {
      return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification -- routing only; each handler checks its own token
    $pl = isset($_REQUEST['pl']) ? sanitize_key(wp_unslash($_REQUEST['pl'])) : '';
    if ($pl !== 'pps') {
      return;
    }
    foreach (self::ACTIONS as $action) {
      add_action('wp_ajax_' . $action, [__CLASS__, 'handle']);
      add_action('wp_ajax_nopriv_' . $action, [__CLASS__, 'handle']);
    }
  }

  public static function handle(): void
  {
    // phpcs:disable WordPress.Security.NonceVerification -- statistics use Classic's daily connect_hash, nonces are read-only
    $mod = isset($_REQUEST['mod']) ? sanitize_key(wp_unslash($_REQUEST['mod'])) : '';
    $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
    $runtimeId = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
    // phpcs:enable
    $classic = null;
    if (class_exists('FramePpsgen')) {
      FramePpsgen::_init(true);
      $frame = FramePpsgen::getInstance();
      $popup = $frame ? $frame->getModule('popup') : null;
      $classic = $popup ? $popup->classicLayout() : null;
    }
    if ($classic && $mod === 'subscribe' && $action === 'subscribe') {
      // Classic subscribe forms (subscribe.php answers with Classic's JSON and exits)
      require_once __DIR__ . '/subscribe.php';
      (new ClassicLayoutSubscribePpsgen($classic->getModel(), $popup))->ajaxSubscribe();
    }
    if ($classic && $mod === 'login' && in_array($action, ['login', 'register'], true)) {
      // Classic PRO login / registration forms: CES PRO (classic/forms) extends the subscribe handler, answers with
      // Classic's JSON and exits; without CES PRO the generic error below answers
      require_once __DIR__ . '/subscribe.php';
      do_action('ppsgen_classic_login_request', $action, $classic->getModel(), $popup);
    }
    if ($classic) {
      $classic->handleClassicAjax($mod, $action, $runtimeId);
    }
    wp_send_json(['error' => true, 'errors' => [], 'messages' => [], 'data' => []]);
  }

  /**
   * Confirm links of Classic subscribe e-mails: <wpurl>/?mod=subscribe&action=confirm&pl=pps&email=…&hash=…
   * (Classic routed them on init). Answered by subscribe.php while Classic's code is not shipped; exits.
   */
  public static function confirmLink(): void
  {
    if (wp_doing_ajax() || (function_exists('ppsgen_legacy_code_exists') && ppsgen_legacy_code_exists())) {
      return;
    }
    // phpcs:disable WordPress.Security.NonceVerification -- routing only (Classic matched the link on e-mail + hash)
    $var = static function (string $key): string {
      $value = isset($_GET[$key]) ? $_GET[$key] : (isset($_POST[$key]) ? $_POST[$key] : '');
      return is_string($value) ? sanitize_text_field(wp_unslash($value)) : '';
    };
    // phpcs:enable
    $mod = $var('mod') !== '' ? $var('mod') : $var('page');
    if ($var('pl') !== 'pps' || $mod !== 'subscribe' || $var('action') !== 'confirm') {
      return;
    }
    require_once __DIR__ . '/subscribe.php';
    $handler = ClassicLayoutSubscribePpsgen::fromFrame();
    if ($handler) {
      $handler->confirmRequest();
    }
  }
}
