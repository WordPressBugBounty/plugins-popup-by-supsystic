<?php

if (!defined('ABSPATH')) {
  exit();
}

if (!class_exists('ClassicLayoutSubscribePpsgen')) {
  return;
}

/**
 * Login and registration forms of popups moved from Classic Popup (Classic PopUp PRO legacy/login: controller login() /
 * register(), model login() / register() / _validateLogin()), without Classic's code. The Classic runtime posts to
 * admin-ajax.php: pl=pps, reqType=ajax, mod=login, action=login|register, id=<Classic popup id>, the form fields,
 * _wpnonce (login-<id> / register-<id>); the free ajax.php routes it here (ppsgen_classic_login_request).
 *
 * Login = wp_signon() by username, or by e-mail (looked up, then signed on with its login), Classic's JSON with the
 * optional redirect. Registration = the free plugin's port of Classic's subscribe model with $forReg (this class extends
 * it): reg_fields validation, the black list and captcha hooks, IP anti-spam, a pps_registrations row (table made with
 * Classic's columns when missing), the WP user with the role (never administrator / editor), the confirmation / user /
 * site-owner e-mails, the confirm link (handled by the free plugin, for_reg=1). Added: every registered user is also a
 * CES contact (tag classic-popup, like subscribe.php), verified once no confirmation is needed. Passwords never go into
 * the contact.
 */
class ClassicLayoutLoginHandlerPpsgen extends ClassicLayoutSubscribePpsgen
{
  const LOGIN_TD = 'popup-by-supsystic';

  /** @var array|null Classic loginModelPps::$_lastPopup */
  protected $loginPopup = null;

  /** Answers the request with Classic's JSON and exits */
  public function handle(string $action): void
  {
    // phpcs:disable WordPress.Security.NonceVerification -- the form nonce is checked below, as Classic did
    $raw = isset($_POST) && is_array($_POST) ? $_POST : [];
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared by wp_verify_nonce only
    $nonce = isset($_REQUEST['_wpnonce']) ? $_REQUEST['_wpnonce'] : self::getVar('_wpnonce');
    // phpcs:enable
    $this->clean = self::cleanCopy($raw);
    // Classic reqPps::get('post')
    $data = self::sanitizeArray($raw);
    $id = isset($data['id']) && is_scalar($data['id']) ? (int) $data['id'] : 0;
    if (!is_string($nonce) || !wp_verify_nonce($nonce, ($action === 'login' ? 'login-' : 'register-') . $id)) {
      exit('Some error with your request.........');
    }
    $res = self::response();
    if ($action === 'login') {
      if ($this->login($data)) {
        $tpl = self::tpl($this->loginPopup);
        $redirectUrl = !empty($tpl['login_redirect_url']) ? $tpl['login_redirect_url'] : false;
        if (!empty($redirectUrl)) {
          $res['data']['redirect'] = self::normalUrl((string) $redirectUrl);
        }
        self::addMessage($res, __('Login Success!', self::LOGIN_TD));
      } else {
        self::pushResError($res, $this->errors);
      }
    } else {
      if ($this->register($data)) {
        $tpl = self::tpl($this->loginPopup);
        $withoutConfirm = !empty($tpl['reg_ignore_confirm']);
        if ($withoutConfirm) {
          self::addMessage($res, isset($tpl['reg_txt_success']) ? $tpl['reg_txt_success'] : __('Thank you for registration!', self::LOGIN_TD));
        } else {
          self::addMessage($res, isset($tpl['reg_txt_confirm_sent']) ? $tpl['reg_txt_confirm_sent'] : __('Confirmation link was sent to your email address. Check your email!', self::LOGIN_TD));
        }
        $redirectUrl = !empty($tpl['reg_redirect_url']) ? $tpl['reg_redirect_url'] : false;
        if (!empty($redirectUrl)) {
          $res['data']['redirect'] = self::normalUrl((string) $redirectUrl);
        }
      } else {
        self::pushResError($res, $this->errors);
      }
    }
    self::sendResponse($res);
  }

  /** Classic loginModelPps::login() */
  protected function login(array $d): bool
  {
    $id = isset($d['id']) && is_scalar($d['id']) ? $d['id'] : 0;
    if ($id) {
      $popup = $this->popup((int) $id);
      $tpl = self::tpl($popup);
      if ($popup && isset($tpl['enb_login'])) {
        $d = $this->validateLogin($d, $tpl);
        if ($d) {
          $creds = ['user_password' => $d['password']];
          if (isset($tpl['login_by']) && $tpl['login_by'] == 'email') {
            $user = get_user_by('email', $d['email']);
            if (!$user) {
              $this->pushError($this->invalidEmailMsg(), 'email');
              return false;
            }
            $creds['user_login'] = $user->user_login;
          } else {
            $creds['user_login'] = $d['username'];
          }
          $user = wp_signon($creds, false);
          if (!is_wp_error($user)) {
            $this->loginPopup = $popup;
            return true;
          }
          $this->pushError($user->get_error_message());
        }
        return false;
      }
    }
    $this->pushError(__('Empty or invalid ID', self::LOGIN_TD));
    return false;
  }

  /** Classic loginModelPps::_validateLogin(): the password error is keyed "username", as in Classic */
  protected function validateLogin(array $d, array $tpl)
  {
    $failed = false;
    if (isset($tpl['login_by']) && $tpl['login_by'] == 'email') {
      $d['email'] = isset($d['email']) ? trim(self::scalar($d['email'])) : false;
      if (empty($d['email']) || !is_email($d['email'])) {
        $this->pushError($this->invalidEmailMsg(), 'email');
        $failed = true;
      }
    } else {
      $d['username'] = isset($d['username']) ? trim(self::scalar($d['username'])) : false;
      if (empty($d['username'])) {
        $this->pushError(__('Empty or invalid username', self::LOGIN_TD), 'username');
        $failed = true;
      }
    }
    $d['password'] = isset($d['password']) ? trim(self::scalar($d['password'])) : false;
    if (empty($d['password'])) {
      $this->pushError(__('Empty or invalid password', self::LOGIN_TD), 'username');
      $failed = true;
    }
    return $failed ? false : $d;
  }

  /** Classic loginModelPps::register() */
  protected function register(array $d): bool
  {
    $id = isset($d['id']) && is_scalar($d['id']) ? $d['id'] : 0;
    if ($id) {
      $popup = $this->popup((int) $id);
      $tpl = self::tpl($popup);
      if ($popup && isset($tpl['enb_reg'])) {
        $d = self::prepareHtmlIn($d);
        if (!$this->validateFields($d, $popup, true)) {
          return false;
        }
        self::ensureRegistrationsTable();
        $res = $this->subscribeWordpress($d, $popup, true, true);
        if ($res) {
          $this->checkSendNewNotification($d, $popup, true);
          $this->loginPopup = $popup;
          $this->saveRegistrationContact($popup);
          return true;
        }
        // Just close the popup when such an e-mail exists (Classic kept no popup here: the default message follows)
        return $this->emailExists && !empty($tpl['reg_close_if_email_exists']);
      }
    }
    $this->pushError(__('Empty or invalid ID', self::LOGIN_TD));
    return false;
  }

  /**
   * The registered user as a CES contact: e-mail, name (first_name) and the registration fields whose key is the slug
   * of a CES contact field (no password fields); tag classic-popup; verified when no confirmation is needed (the free
   * confirm link verifies the others). Written into the tables directly, like subscribe.php: no CES automation runs.
   */
  protected function saveRegistrationContact(array $popup): void
  {
    $email = trim(self::scalar($this->clean['email'] ?? ''));
    if (!is_email($email) || !method_exists('ClassicLayoutSubscribePpsgen', 'upsertContact')) {
      return;
    }
    $values = [];
    $name = trim(self::scalar($this->clean['name'] ?? ''));
    if ($name !== '' && empty($this->clean['first_name'])) {
      $values['first_name'] = $name;
    }
    $fields = self::tpl($popup)['reg_fields'] ?? [];
    foreach (is_array($fields) ? $fields : [] as $k => $f) {
      if (in_array($k, ['name', 'email'], true) || !is_array($f) || ($f['html'] ?? '') === 'password' || !isset($this->clean[$k]) || is_array($this->clean[$k])) {
        continue;
      }
      $value = trim((string) $this->clean[$k]);
      if ($value !== '') {
        $values[(string) $k] = $value;
      }
    }
    self::upsertContact($email, $values, (bool) $this->activated, (int) $this->userId);
  }

  /** {prefix}pps_registrations with Classic's columns (Classic PRO loginPps::install()); kept, never dropped */
  public static function ensureRegistrationsTable(): bool
  {
    global $wpdb;
    $table = $wpdb->prefix . 'pps_registrations';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
      return true;
    }
    $wpdb->query(
      "CREATE TABLE IF NOT EXISTS `{$table}` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `username` VARCHAR(128) NULL DEFAULT NULL,
        `email` VARCHAR(128) NOT NULL,
        `hash` VARCHAR(128) NOT NULL,
        `activated` TINYINT(1) NOT NULL DEFAULT '0',
        `popup_id` int(11) NOT NULL DEFAULT '0',
        `date_created` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `all_data` TEXT NOT NULL,
        PRIMARY KEY (`id`)
      ) " . $wpdb->get_charset_collate()
    );
    return ClassicLayoutSubscribePpsgen::tableExists('registrations', true);
  }

  protected static function scalar($value): string
  {
    return is_scalar($value) ? (string) $value : '';
  }
}
