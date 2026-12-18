<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Subscribe forms of popups moved from Classic Popup, without Classic's code (legacy/ is gone in 2.3.0+). A port of
 * legacy/modules/subscribe: controller subscribe() / confirm(), model subscribe(), validateFields(), the IP anti-spam,
 * the "WordPress" destination (pps_subscribers row + hash, WP user with a role, the three e-mails), the confirm link
 * and its page, legacy/classes/response.php (the JSON the Classic runtime reads) and legacy/modules/mail (wp_mail).
 *
 * The Classic runtime (public/assets/classic/js) posts to admin-ajax.php: pl=pps, reqType=ajax, mod=subscribe,
 * action=subscribe, id=<Classic popup id>, the form fields as Classic named them, _wpnonce (ajax.php routes it here).
 * Popup settings are the Classic tpl of the moved popup (ClassicLayoutSubmoduleModelPpsgen::getLayout()).
 *
 * Same as Classic, byte for byte: the JSON answer (error flag, messages, errors keyed like Classic, data.redirect /
 * data.emailExistsRedirect), the die() text of the spam filter, pps_subscribers rows (hash, all_data), WP user + role
 * (never administrator / editor), the e-mails (to, subject, body, From / Reply-To, HTML type, attachments).
 * Added: every subscriber is also a CES contact (tag "classic-popup", like the move, migrate.php), written straight
 * into the tables: no CES automation or CES e-mail starts from here (Classic sent only its own three e-mails).
 *
 * Destinations other than "WordPress" go through the integrations layer:
 *   apply_filters('ppsgen_list_subscribe', null, $provider, $credentials, $contact, $options)
 *   - $provider     Classic sub_dest key (mailchimp, mailpoet, jetpack, newsletter, supsystic, or a PRO key)
 *   - $credentials  free: mapped here (mailchimp ['api_key']); PRO destinations: the Classic popup tpl as it is
 *   - $contact      ['email', 'name', 'first_name', 'last_name', 'fields' => [Classic field key => value]]
 *   - $options      see providerOptions(); 'source' => 'classic_popup'
 *   Answer: null = no layer / provider (Classic's generic error), true or ['ok' => true, 'already' => bool (already
 *   on the list: success, like Classic's "Member Exists"), 'require_confirm' => bool (the service e-mails its own
 *   confirmation)], false / WP_Error / ['ok' => false, 'error' => string|string[], 'field' => 'email'] = error.
 * AWeber stays a direct form post to aweber.com (forms.php), as in Classic: no request comes here for it.
 */
class ClassicLayoutSubscribePpsgen
{
  /** Classic's strings keep Classic's text domain (the wp.org language packs of this plugin) */
  const TD = 'popup-by-supsystic';
  const TAG = 'classic-popup';
  /** Classic subscribe model methods subscribe_<dest> (+ newsletter, mapped here; Classic hid it) */
  const INTERNAL = ['wordpress', 'mailchimp', 'mailpoet', 'supsystic', 'jetpack', 'newsletter'];
  /** Classic getDestList() (free) and the PRO subDestList additions: require_confirm; missing key = no dest data */
  const DEST_REQUIRE_CONFIRM = [
    'wordpress' => true,
    'aweber' => false,
    'mailchimp' => true,
    'mailpoet' => true,
    'jetpack' => true,
    'activecampaign' => false,
    'arpreach' => false,
    'benchmarkemail' => false,
    'campaignmonitor' => false,
    'constantcontact' => false,
    'convertkit' => false,
    'dotmailer' => false,
    'feedblitz' => true,
    'fourdem' => false,
    'get_response' => false,
    'icontact' => false,
    'infusionsoft' => false,
    'madmimi' => false,
    'mailrelay' => false,
    'myemma' => false,
    'salesforce' => false,
    'sendgrid' => false,
    'sendinblue' => false,
    'sgautorepondeur' => false,
    'verticalresponse' => false,
    'vtiger' => false,
    'ymlp' => false,
  ];
  /** Destinations whose Classic code marked the IP after a successful subscribe (the others only checked it) */
  const IP_ADD_AFTER = ['mailchimp', 'mailpoet', 'supsystic', 'newsletter', 'campaignmonitor', 'constantcontact'];
  /** Classic pps_opts_data defaults (legacy/modules/options/mod.php) */
  const OPTION_DEFAULTS = ['disable_subscribe_ip_antispam' => '1', 'enable_spam_filter' => '0', 'disable_email_html_type' => '0'];

  /** @var ClassicLayoutSubmoduleModelPpsgen */
  protected $layoutModel;
  /** @var object|null CES popup module (statistics of the no-JS submit) */
  protected $popupModule;
  protected $errors = [];
  protected $dest = '';
  /** @var array|null|false Classic $_lastPopup */
  protected $lastPopup = null;
  protected $subscribedInternal = true;
  protected $emailExists = false;
  protected $alreadySubscribedSuccess = false;
  /** @var bool|null require_confirm the provider reported */
  protected $providerRequireConfirm = null;
  /**
   * The newsletter service could not take the subscriber for a reason that is not the visitor's (CES PRO not active,
   * keys or list missing, the service down or refusing): the contact is kept in CES and the visitor gets the success
   * message; the error is in Settings › Classic Popup integrations › Recent sends
   */
  protected $serviceFailed = false;
  /** @var array the submitted form as sent (unslashed, sanitized) — for the CES contact */
  protected $clean = [];
  /** WP user made by this request (0 = none) */
  protected $userId = 0;
  /** pps_subscribers row of this request was saved as activated */
  protected $activated = false;

  public function __construct($layoutModel, $popupModule = null)
  {
    $this->layoutModel = $layoutModel;
    $this->popupModule = $popupModule;
  }

  /** The handler with the CES frame started (requests the CES frame skips: admin-ajax of other plugins, early init) */
  public static function fromFrame(): ?self
  {
    if (!class_exists('FramePpsgen')) {
      return null;
    }
    FramePpsgen::_init(true);
    $frame = FramePpsgen::getInstance();
    $popupModule = $frame ? $frame->getModule('popup') : null;
    $classic = $popupModule ? $popupModule->classicLayout() : null;
    return $classic ? new self($classic->getModel(), $popupModule) : null;
  }

  // ---- subscribe request (Classic subscribeControllerPps::subscribe) ---------------------------------------------

  /** admin-ajax.php?…pl=pps&mod=subscribe&action=subscribe: answers and exits */
  public function ajaxSubscribe(): void
  {
    // phpcs:disable WordPress.Security.NonceVerification -- Classic checked its nonce only with the spam filter on (below)
    $raw = isset($_POST) && is_array($_POST) ? $_POST : [];
    // phpcs:enable
    $this->clean = self::cleanCopy($raw);
    // Classic read reqPps::get('post') twice; it sanitized $_POST in place, so the model got it sanitized twice
    $data = self::sanitizeArray($raw);
    $id = isset($data['id']) ? (int) $data['id'] : 0;
    if ((int) self::option('enable_spam_filter')) {
      // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared by wp_verify_nonce only
      $nonce = isset($_REQUEST['_wpnonce']) ? $_REQUEST['_wpnonce'] : self::getVar('_wpnonce');
      if (!wp_verify_nonce($nonce, 'subscribe-' . $id)) {
        exit('Some error with your request.........');
      }
    }
    $res = self::response();
    $redirectUrl = false;
    if ($this->subscribe(self::sanitizeArray($data), true)) {
      $dest = $this->dest;
      $tpl = self::tpl($this->lastPopup);
      $withoutConfirm = !empty($tpl['sub_ignore_confirm']) || (!empty($tpl['sub_dsbl_dbl_opt_id']) && $dest == 'mailchimp');
      if (isset($tpl['sub_dest']) && $tpl['sub_dest'] == 'mailpoet' && $this->providerRequireConfirm !== null) {
        // Classic asked MailPoet's own "signup confirmation" setting; the provider reports it
        $withoutConfirm = !$this->providerRequireConfirm;
      }
      // User was subscribed with success before - so just ignore this here
      if (!$withoutConfirm && $this->alreadySubscribedSuccess) {
        $withoutConfirm = true;
      }
      $destRequireConfirm = $this->destRequireConfirm($dest);
      $forceRequireConfirm = false;
      if (!$this->subscribedInternal) {
        // Confirm can be required by other subscribe engines (Classic PRO models: requireConfirm())
        $forceRequireConfirm = $this->providerRequireConfirm !== null ? $this->providerRequireConfirm || (bool) $destRequireConfirm : (bool) $destRequireConfirm;
      } elseif ($dest == 'newsletter') {
        // Not in Classic's list: confirmation follows the Newsletter plugin's own opt-in setting
        $destRequireConfirm = (bool) $this->providerRequireConfirm;
      }
      if ($this->serviceFailed) {
        // Nothing went to the service, so no confirmation e-mail is on its way
        $destRequireConfirm = false;
        $forceRequireConfirm = false;
      }
      if (($destRequireConfirm && !$withoutConfirm) || $forceRequireConfirm) {
        self::addMessage($res, isset($tpl['sub_txt_confirm_sent']) ? $tpl['sub_txt_confirm_sent'] : __('Confirmation link was sent to your email address. Check your email!', self::TD));
      } else {
        self::addMessage($res, isset($tpl['sub_txt_success']) ? $tpl['sub_txt_success'] : __('Thank you for subscribing!', self::TD));
      }
      $redirectUrl = isset($tpl['sub_redirect_url']) && !empty($tpl['sub_redirect_url']) ? $tpl['sub_redirect_url'] : false;
      if (!empty($redirectUrl)) {
        $res['data']['redirect'] = self::normalUrl($redirectUrl);
      }
    } else {
      $tpl = self::tpl($this->lastPopup);
      if ($this->lastPopup && isset($tpl['sub_redirect_email_exists']) && !empty($tpl['sub_redirect_email_exists']) && $this->emailExists) {
        $this->setConfirmedCookie((int) $this->lastPopup['id']);
        $res['data']['emailExistsRedirect'] = $tpl['sub_redirect_email_exists'];
      }
      self::pushResError($res, $this->errors);
    }
    if (self::getVar('reqType') != 'ajax') {
      // A submit without Classic's JS: statistics and a redirect, as Classic did
      if (!$res['error']) {
        $this->addSubmitStat();
      }
      $target = $redirectUrl ? $redirectUrl : get_bloginfo('wpurl') . '/';
      if (headers_sent()) {
        echo '<script type="text/javascript"> document.location.href = "' . esc_js($target) . '"; </script>';
      } else {
        header('Location: ' . esc_url_raw($target));
      }
      exit();
    }
    self::sendResponse($res);
  }

  /** Classic subscribeModelPps::subscribe() */
  public function subscribe(array $d = [], bool $validateIp = false): bool
  {
    $id = isset($d['id']) ? $d['id'] : 0;
    if ($id) {
      $popup = $this->popup((int) $id);
      $tpl = self::tpl($popup);
      if ($popup && isset($tpl['enb_subscribe']) && isset($tpl['sub_dest'])) {
        $dest = (string) $tpl['sub_dest'];
        $this->subscribedInternal = in_array($dest, self::INTERNAL, true);
        // Classic PRO destinations had their own modules; here the integrations layer answers them
        $externalAvailable = !$this->subscribedInternal && $dest !== 'aweber' && has_filter('ppsgen_list_subscribe');
        if ($this->subscribedInternal || $externalAvailable) {
          $this->dest = $dest;
          $this->lastPopup = $popup;
          $d = self::prepareHtmlIn($d);
          if ($this->validateFields($d, $popup)) {
            $res = $dest === 'wordpress' ? $this->subscribeWordpress($d, $popup, $validateIp) : $this->subscribeProvider($dest, $d, $popup, $validateIp);
            if (!$res && $this->serviceFailed) {
              $this->errors = [];
              $res = true;
            }
            if ($res) {
              $this->checkSendNewNotification($d, $popup);
              $this->checkCreateWpUser($d, $popup, $dest);
              $this->saveContact($popup);
            }
            return (bool) $res;
          }
        } else {
          $this->pushError(__('Something goes wrong', self::TD));
        }
      } else {
        $this->pushError(__('Empty or invalid ID', self::TD));
      }
    } else {
      $this->pushError(__('Empty or invalid ID', self::TD));
    }
    return false;
  }

  protected function checkCreateWpUser(array $d, array $popup, string $dest): void
  {
    $tpl = self::tpl($popup);
    if (isset($tpl['sub_create_wp_user']) && $tpl['sub_create_wp_user'] && $dest != 'wordpress') {
      $this->subscribeWordpress($d, $popup, false, false, true);
    }
  }

  /** Classic checkSendNewNotification(): the "new subscriber" e-mail to the site owner */
  protected function checkSendNewNotification(array $d, array $popup, bool $forReg = false): void
  {
    $tpl = self::tpl($popup);
    $pref = $forReg ? 'reg' : 'sub';
    $adminEmail = get_bloginfo('admin_email');
    if (!isset($tpl[$pref . '_new_email'])) {
      $sendTo = $adminEmail; // For case when it was just not existed before, but notification should still come
    } else {
      $sendTo = !empty($tpl[$pref . '_new_email']) ? trim($tpl[$pref . '_new_email']) : false;
    }
    if (empty($sendTo)) {
      return;
    }
    $blogName = self::blogName();
    $defSubject = $forReg ? __('New User notification', self::TD) : __('New Subscriber notification', self::TD);
    $emailSubject = empty($blogName) ? $defSubject : sprintf(__('New Subscriber on %s', self::TD), $blogName);
    if (!empty($tpl[$pref . '_new_subject'])) {
      $emailSubject = $tpl[$pref . '_new_subject'];
    }
    $defContent = $forReg
      ? __('You have new user registration on your site <a href="[siteurl]">[sitename]</a>, here us user information:<br />[subscriber_data]', self::TD)
      : __('You have new subscriber on your site <a href="[siteurl]">[sitename]</a>, here is subscriber information:<br />[subscriber_data]', self::TD);
    $emailContent = !empty($tpl[$pref . '_new_message']) ? $tpl[$pref . '_new_message'] : $defContent;
    $subscriberDataArr = [];
    if (!empty($tpl[$pref . '_fields']) && is_array($tpl[$pref . '_fields'])) {
      foreach ($tpl[$pref . '_fields'] as $k => $f) {
        if (isset($d[$k])) {
          $value = $d[$k];
          if ($k == 'mailchimp_goup' && !empty($tpl['sub_mailchimp_groups_full'])) {
            foreach (explode(';', $tpl['sub_mailchimp_groups_full']) as $g) {
              $gIdLabel = explode(':', $g);
              if ($gIdLabel[0] == $value) {
                // Find MailChimp Group by it's selected ID
                $value = $gIdLabel[1] ?? $value;
                break;
              }
            }
          }
          $label = is_array($f) && isset($f['label']) ? (string) $f['label'] : '';
          try {
            $line = sprintf($label . ': %s', is_array($value) ? implode(', ', $value) : $value);
          } catch (\Throwable $e) {
            // A "%" in the label (Classic: fatal on PHP 8)
            $line = $label . ': ' . (is_array($value) ? implode(', ', $value) : $value);
          }
          $subscriberDataArr[] = $line . '<br />';
        }
      }
    }
    $replaceVariables = [
      'sitename' => $blogName,
      'siteurl' => get_bloginfo('wpurl'),
      'subscriber_data' => implode('<br />', $subscriberDataArr),
      'subscribe_url' => self::prepareHtmlIn((string) self::getVar('HTTP_REFERER', 'server')),
    ];
    foreach ($replaceVariables as $k => $v) {
      $emailSubject = str_replace('[' . $k . ']', $v, $emailSubject);
      $emailContent = str_replace('[' . $k . ']', $v, $emailContent);
    }
    $this->sendMail($sendTo, $emailSubject, $emailContent, $blogName, $adminEmail, $blogName, $adminEmail, self::extractAttach($popup, $pref . '_attach_new_message'));
  }

  /** Classic validateFields() */
  protected function validateFields(array $d, array $popup, bool $forReg = false): bool
  {
    $tpl = self::tpl($popup);
    $pref = $forReg ? 'reg' : 'sub';
    if (!empty($tpl[$pref . '_fields']) && is_array($tpl[$pref . '_fields'])) {
      $errors = [];
      foreach ($tpl[$pref . '_fields'] as $k => $f) {
        if (is_array($f) && !empty($f['enb']) && !empty($f['mandatory'])) {
          $value = isset($d[$k]) ? (is_array($d[$k]) ? array_filter($d[$k]) : trim((string) $d[$k])) : false;
          if (empty($value)) {
            switch ($f['html'] ?? '') {
              case 'selectbox':
                $errors[$k] = __('Please select %s', self::TD);
                break;
              case 'checkbox':
                $errors[$k] = __('Please check %s', self::TD);
                break;
              default:
                $errors[$k] = __('Please enter %s', self::TD);
                break;
            }
            $errors[$k] = sprintf($errors[$k], $f['label'] ?? '');
          }
        }
      }
      // Classic PRO: the e-mail black list (add_options module)
      $errors = (array) apply_filters('ppsgen_classic_sub_validate', $errors, $d, $popup, $forReg);
      if (!empty($errors)) {
        $this->pushError($errors);
        return false;
      }
    }
    if (!empty($tpl['enb_captcha'])) {
      // Classic PRO: reCAPTCHA v2/v3, hCaptcha, Turnstile (sub_fields module); null = not available, as in Classic free
      $captType = !empty($tpl['capt_type']) ? $tpl['capt_type'] : 'recaptcha';
      $captcha = apply_filters('ppsgen_classic_sub_captcha', null, $captType, $tpl, $d);
      if ($captcha !== null && $captcha !== true) {
        $this->pushError(is_array($captcha) ? $captcha : [(string) $captcha]);
        return false;
      }
    }
    return true;
  }

  // ---- IP anti-spam (Classic _checkOftenAccess) -----------------------------------------------------------------

  protected function checkOftenAccess(array $d = []): bool
  {
    if ((int) self::option('disable_subscribe_ip_antispam')) {
      return true;
    }
    $onlyCheck = $d['only_check'] ?? false;
    $onlyAdd = $d['only_add'] ?? false;
    $ip = self::getIp();
    if (empty($ip)) {
      $this->pushError(__('Can\'t detect your IP, please don\'t spam', self::TD));
      return false;
    }
    $accessByIp = get_option('pps_access_py_ip');
    if (empty($accessByIp) || !is_array($accessByIp)) {
      $accessByIp = [];
    }
    $time = time();
    $break = false;
    if ($onlyAdd) {
      $accessByIp[$ip] = $time;
      update_option('pps_access_py_ip', $accessByIp);
      return true;
    }
    // Clear old values
    foreach ($accessByIp as $k => $v) {
      if ($time - (int) $v >= 3600) {
        unset($accessByIp[$k]);
      }
    }
    if (isset($accessByIp[$ip])) {
      if ($time - (int) $accessByIp[$ip] <= 30 * 60) {
        $break = true;
      } else {
        $accessByIp[$ip] = $time;
      }
    } else {
      $accessByIp[$ip] = $time;
    }
    if (!$onlyCheck) {
      update_option('pps_access_py_ip', $accessByIp);
    }
    if ($break) {
      $this->pushError(__('You just subscribed from this IP', self::TD));
      return false;
    }
    return true;
  }

  /** Classic utilsPps::getIP() */
  protected static function getIp(): string
  {
    foreach (['HTTP_CLIENT_IP', 'HTTP_X_REAL_IP', 'HTTP_X_SUCURI_CLIENTIP', 'HTTP_X_FORWARDED_FOR'] as $key) {
      if (!empty($_SERVER[$key])) {
        return (string) self::getVar($key, 'server');
      }
    }
    return (string) self::getVar('REMOTE_ADDR', 'server');
  }

  protected function invalidEmailMsg($popup = [], bool $forReg = false, bool $existsProblem = false): string
  {
    $tpl = self::tpl($popup);
    $pref = $forReg ? 'reg' : 'sub';
    $msg = !empty($popup) && isset($tpl[$pref . '_txt_invalid_email']) ? $tpl[$pref . '_txt_invalid_email'] : __('Empty or invalid email', self::TD);
    if ($existsProblem && !empty($popup) && !empty($tpl[$pref . '_txt_exists_email'])) {
      $msg = $tpl[$pref . '_txt_exists_email'];
    }
    return (string) $msg;
  }

  // ---- "WordPress" destination -----------------------------------------------------------------------------------

  /** Classic subscribe_wordpress(): returns the WP user id (no confirmation) / true (confirmation sent) / false */
  protected function subscribeWordpress(array $d, array $popup, bool $validateIp = false, bool $forReg = false, bool $forceIgnoreConfirm = false)
  {
    $tpl = self::tpl($popup);
    $email = isset($d['email']) ? trim((string) $d['email']) : false;
    if (empty($email) || !is_email($email)) {
      $this->pushError($this->invalidEmailMsg($popup, $forReg), 'email');
      return false;
    }
    if (email_exists($email)) {
      $this->emailExists = true;
      $this->pushError($this->invalidEmailMsg($popup, $forReg, true), 'email');
      return false;
    }
    if ($validateIp && !$this->checkOftenAccess()) {
      return false;
    }
    $username = '';
    $pref = $forReg ? 'reg' : 'sub';
    if (!empty($tpl['enb_sub_name']) || isset($d['name'])) {
      $username = trim((string) ($d['name'] ?? ''));
    }
    $username = self::usernameFromEmail($email, $username);
    $ignoreConfirm = !empty($tpl[$pref . '_ignore_confirm']) || $forceIgnoreConfirm;
    $confirmHash = md5($email . (defined('NONCE_KEY') ? NONCE_KEY : ''));
    $d['_subscribe_url'] = esc_url_raw((string) self::getVar('HTTP_REFERER', 'server'));
    $saveData = [
      'username' => $username,
      'email' => $email,
      'hash' => $confirmHash,
      'popup_id' => (int) $popup['id'],
      'all_data' => serialize($d),
      'activated' => $ignoreConfirm ? 1 : 0,
    ];
    $popupSubId = self::insertRow($forReg ? 'registrations' : 'subscribers', $saveData);
    if ($ignoreConfirm) {
      $this->activated = true;
      return $this->createWpSubscriber($popup, $email, $username, $d, $forReg);
    }
    if ($popupSubId) {
      $this->sendWpUserConfirm($username, $email, $confirmHash, $popup, $forReg, $d);
      return true;
    }
    return false;
  }

  /** Classic createWpSubscriber(): the WP user (role never administrator / editor), extra fields, the user e-mail */
  protected function createWpSubscriber($popup, string $email, string $username, array $d, bool $forReg = false)
  {
    $tpl = self::tpl($popup);
    $pref = $forReg ? 'reg' : 'sub';
    $password = '';
    if (!empty($tpl[$pref . '_fields']) && is_array($tpl[$pref . '_fields'])) {
      foreach ($tpl[$pref . '_fields'] as $k => $f) {
        if (is_array($f) && ($f['html'] ?? '') == 'password' && !empty($d[$k]) && is_string($d[$k])) {
          $password = trim($d[$k]);
        }
      }
    }
    if (empty($password)) {
      $password = wp_generate_password();
    }
    $userId = wp_create_user($username, $password, $email);
    if ($userId && !is_wp_error($userId)) {
      $this->lastPopup = $popup;
      $requestedRole = $tpl[$pref . '_wp_create_user_role'] ?? '';
      if (!empty($requestedRole) && $requestedRole != 'subscriber') {
        // Only roles Classic's role picker offered (never administrator / editor)
        $allowedRoles = self::availableUserRoles();
        if (is_string($requestedRole) && isset($allowedRoles[$requestedRole])) {
          $user = new WP_User($userId);
          $user->set_role($requestedRole);
        }
      }
      if (!empty($tpl[$pref . '_fields']) && is_array($tpl[$pref . '_fields'])) {
        // only profile fields (and the profile's contact methods), text only: a field keyed "role", "ID", "user_pass",
        // "meta_input"… never sets that user field from a visitor's answer
        $profileKeys = array_merge(['first_name', 'last_name', 'nickname', 'description', 'user_url', 'display_name'], array_keys((array) wp_get_user_contact_methods(new WP_User((int) $userId))));
        $profile = [];
        foreach ($tpl[$pref . '_fields'] as $k => $f) {
          if (in_array($k, ['name', 'email'], true)) {
            continue; // Ignore standard fields
          }
          if (isset($d[$k]) && is_scalar($d[$k]) && in_array((string) $k, $profileKeys, true)) {
            $profile[$k] = (string) $d[$k]; // WordPress cleans each one as before (pre_user_* filters)
          }
        }
        if ($profile) {
          wp_update_user(['ID' => $userId] + $profile);
        }
      }
      if (!empty($d['_subscribe_url'])) {
        update_user_meta($userId, '_subscribe_url', $d['_subscribe_url']);
      }
      $this->userId = (int) $userId;
      $this->sendNewUserNotification($popup, (int) $userId, $password, $d, $forReg);
      return (int) $userId;
    }
    $defaultErrorMsg = $forReg ? __('Can\'t registrate for now. Please try again later.', self::TD) : __('Can\'t subscribe for now. Please try again later.', self::TD);
    $this->pushError(is_wp_error($userId) ? $userId->get_error_message() : $defaultErrorMsg);
    return false;
  }

  /** Classic subscribePps::getAvailableUserRolesForSelect() */
  public static function availableUserRoles(): array
  {
    $res = [];
    $editableRoles = apply_filters('editable_roles', wp_roles()->roles);
    if (!empty($editableRoles) && is_array($editableRoles)) {
      foreach ($editableRoles as $role => $data) {
        if (in_array($role, ['administrator', 'editor'], true)) {
          continue;
        }
        if ($role == 'subscriber') {
          $res = [$role => $data['name'] ?? $role] + $res;
        } else {
          $res[$role] = $data['name'] ?? $role;
        }
      }
    }
    return $res;
  }

  protected function sendNewUserNotification($popup, int $userId, string $password, array $d, bool $forReg = false): void
  {
    $tpl = self::tpl($popup);
    $pref = $forReg ? 'reg' : 'sub';
    $emailSubject = isset($tpl[$pref . '_txt_subscriber_mail_subject']) ? $tpl[$pref . '_txt_subscriber_mail_subject'] : false;
    $emailContent = isset($tpl[$pref . '_txt_subscriber_mail_message']) ? $tpl[$pref . '_txt_subscriber_mail_message'] : false;
    if ($emailSubject && $emailContent) {
      $user = get_userdata($userId);
      $blogName = self::blogName();
      $adminEmail = isset($tpl[$pref . '_txt_subscriber_mail_from']) ? $tpl[$pref . '_txt_subscriber_mail_from'] : get_bloginfo('admin_email');
      $replaceVariables = [
        'sitename' => $blogName,
        'siteurl' => get_bloginfo('wpurl'),
        'user_login' => $user->user_login,
        'user_email' => $user->user_email,
        'password' => $password,
        'login_url' => wp_login_url(),
        'subscribe_url' => self::prepareHtmlIn((string) self::getVar('HTTP_REFERER', 'server')),
      ];
      foreach ($d as $k => $v) {
        $replaceVariables['user_' . $k] = $v;
      }
      foreach ($replaceVariables as $k => $v) {
        $emailSubject = self::replaceVar($k, $v, $emailSubject);
        $emailContent = self::replaceVar($k, $v, $emailContent);
      }
      // Classic took the attachments of this e-mail from the sub_ key for registrations too
      $this->sendMail($user->user_email, $emailSubject, $emailContent, $blogName, $adminEmail, $blogName, $adminEmail, self::extractAttach($popup, 'sub_attach_subscriber'));
      return;
    }
    if (isset($tpl[$pref . '_txt_subscriber_mail_subject']) && empty($tpl[$pref . '_txt_subscriber_mail_subject']) && isset($tpl[$pref . '_txt_subscriber_mail_message']) && empty($tpl[$pref . '_txt_subscriber_mail_message'])) {
      // User do not want any notifications - just don't send them at all
      return;
    }
    wp_new_user_notification($userId);
  }

  /** Classic sendWpUserConfirm(): the e-mail with the confirm link */
  protected function sendWpUserConfirm(string $username, string $email, string $confirmHash, array $popup, bool $forReg = false, array $d = []): void
  {
    $tpl = self::tpl($popup);
    $pref = $forReg ? 'reg' : 'sub';
    $blogName = self::blogName();
    $confirmLinkData = ['email' => $email, 'hash' => $confirmHash, '_wpnonce' => wp_create_nonce('pps_subscribe_confirm_' . $confirmHash)];
    if ($forReg) {
      $confirmLinkData['for_reg'] = 1;
    }
    $replaceVariables = [
      'sitename' => $blogName,
      'siteurl' => get_bloginfo('wpurl'),
      'confirm_link' => self::confirmUrl($confirmLinkData),
      'subscribe_url' => self::prepareHtmlIn((string) self::getVar('HTTP_REFERER', 'server')),
    ];
    foreach ($d as $k => $v) {
      $replaceVariables['user_' . $k] = $v;
    }
    $adminEmail = isset($tpl[$pref . '_txt_confirm_mail_from']) ? $tpl[$pref . '_txt_confirm_mail_from'] : get_bloginfo('admin_email');
    $confirmSubject = !empty($tpl[$pref . '_txt_confirm_mail_subject']) ? $tpl[$pref . '_txt_confirm_mail_subject'] : __('Confirm subscription on [sitename]', self::TD);
    $confirmContent = !empty($tpl[$pref . '_txt_confirm_mail_message'])
      ? $tpl[$pref . '_txt_confirm_mail_message']
      : __('You subscribed on site <a href="[siteurl]">[sitename]</a>. Follow <a href="[confirm_link]">this link</a> to complete your subscription. If you did not subscribe here - just ignore this message.', self::TD);
    foreach ($replaceVariables as $k => $v) {
      $confirmSubject = self::replaceVar($k, $v, $confirmSubject);
      $confirmContent = self::replaceVar($k, $v, $confirmContent);
    }
    $this->sendMail($email, $confirmSubject, $confirmContent, $blogName, $adminEmail, $blogName, $adminEmail, self::extractAttach($popup, 'sub_attach_confirm'));
  }

  /** Classic uriPps::mod('subscribe', 'confirm', $data) */
  public static function confirmUrl(array $data): string
  {
    $params = array_merge(['mod' => 'subscribe', 'action' => 'confirm', 'pl' => 'pps'], $data);
    return get_bloginfo('wpurl') . '/?' . http_build_query($params, '', '&');
  }

  /** Classic _getUsernameFromEmail() */
  protected static function usernameFromEmail(string $email, string $username = ''): string
  {
    if (!empty($username)) {
      if (username_exists($username)) {
        return self::usernameFromEmail($email, $username . mt_rand(1, 9999));
      }
      return $username;
    }
    $nameHost = explode('@', $email);
    if (username_exists($nameHost[0])) {
      return self::usernameFromEmail($nameHost[0] . mt_rand(1, 9999) . '@' . ($nameHost[1] ?? ''), $username);
    }
    return $nameHost[0];
  }

  // ---- other destinations (the integrations layer) --------------------------------------------------------------

  /** Classic subscribe_mailchimp / _mailpoet / _jetpack / _supsystic and the PRO models, through ppsgen_list_subscribe */
  protected function subscribeProvider(string $dest, array $d, array $popup, bool $validateIp)
  {
    $tpl = self::tpl($popup);
    $email = isset($d['email']) ? trim((string) $d['email']) : false;
    if (empty($email) || !is_email($email)) {
      $this->pushError($this->invalidEmailMsg($popup), 'email');
      return false;
    }
    $credentials = $tpl;
    $options = $this->providerOptions($dest, $d, $tpl, $popup);
    // The account chosen for this popup in Settings › Classic Popup integrations (its keys came from this popup or
    // were connected there); with none, or one that cannot be used, the popup sends with its own Classic keys
    $accountId = class_exists('PpsgenListClassicLinks') ? PpsgenListClassicLinks::accountFor((int) ($popup['ces_id'] ?? 0), $dest) : 0;
    if ($accountId > 0) {
      $map = PpsgenListProviders::fromClassic($dest, $tpl);
      foreach ($options as $key => $value) {
        if ($value === null || $value === '' || $value === []) {
          continue;
        }
        $map['options'][$key] = $value;
      }
      $options = (array) ($map['options'] ?? []);
      if ($dest === 'mailchimp' && empty($options['lists'])) {
        return $this->serviceFailure($dest, $email, __('No lists to add selected in admin area - contact site owner to resolve this issue.', self::TD));
      }
      $credentials = ['account_id' => $accountId];
    } elseif ($dest === 'mailchimp') {
      $lists = $options['lists'];
      $apiKey = isset($tpl['sub_mailchimp_api_key']) ? trim((string) $tpl['sub_mailchimp_api_key']) : '';
      if (empty($lists)) {
        return $this->serviceFailure($dest, $email, __('No lists to add selected in admin area - contact site owner to resolve this issue.', self::TD));
      }
      if (empty($apiKey)) {
        return $this->serviceFailure($dest, $email, __('No API key entered in admin area - contact site owner to resolve this issue.', self::TD));
      }
      $credentials = ['api_key' => $apiKey];
    } elseif (in_array($dest, ['mailpoet', 'jetpack', 'newsletter', 'supsystic'], true)) {
      $credentials = [];
    }
    if ($validateIp && !$this->checkOftenAccess(['only_check' => true])) {
      return false;
    }
    $result = apply_filters('ppsgen_list_subscribe', null, $dest, $credentials, $this->providerContact($d, $tpl), $options);
    if ($result === null) {
      return $this->serviceFailure($dest, $email, $dest === 'supsystic' ? __('Can\'t find Newsletter by Supsystic plugin on this server', self::TD) : __('Something goes wrong', self::TD));
    }
    if ($result instanceof \WP_Error) {
      return $this->serviceFailure($dest, $email, implode(' ', $result->get_error_messages()));
    }
    $ok = $result === true || (is_array($result) && (!empty($result['ok']) || !empty($result['success'])));
    if (!$ok) {
      $error = is_array($result) ? ($result['error'] ?? ($result['errors'] ?? ($result['message'] ?? ''))) : '';
      if (empty($error)) {
        $error = __('Something goes wrong', self::TD);
      }
      $field = is_array($result) && !empty($result['field']) && is_string($result['field']) ? $result['field'] : '';
      if (is_array($error)) {
        $this->pushError($error);
      } else {
        $this->pushError((string) $error, $field);
      }
      // Only a wrong field is the visitor's to fix; anything else is the service's (already in Recent sends)
      if ($field === '' && !(is_array($result) && ($result['status'] ?? '') === 'invalid_email')) {
        $this->serviceFailed = true;
      }
      return false;
    }
    if (is_array($result)) {
      if (!empty($result['already'])) {
        $this->alreadySubscribedSuccess = true;
      }
      if (array_key_exists('require_confirm', $result) && $result['require_confirm'] !== null) {
        $this->providerRequireConfirm = (bool) $result['require_confirm'];
      }
    }
    if ($validateIp && in_array($dest, self::IP_ADD_AFTER, true)) {
      $this->checkOftenAccess(['only_add' => true]);
    }
    return true;
  }

  /** A failure of the service, not of the visitor: noted for the admin (Recent sends), the contact is still kept */
  protected function serviceFailure(string $dest, string $email, string $error): bool
  {
    $this->pushError($error);
    $this->serviceFailed = true;
    if (class_exists('PpsgenListProviders') && method_exists('PpsgenListProviders', 'noteFailure')) {
      PpsgenListProviders::noteFailure($dest, $email, $error);
    }
    return false;
  }

  /** The subscriber for the provider: clean values (Classic sent its HTML-escaped copies) */
  protected function providerContact(array $d, array $tpl): array
  {
    $email = trim((string) ($this->clean['email'] ?? ''));
    if (!is_email($email)) {
      $email = trim((string) ($d['email'] ?? ''));
    }
    $name = !empty($tpl['enb_sub_name']) ? trim((string) ($this->clean['name'] ?? '')) : '';
    $parts = $name !== '' ? array_map('trim', explode(' ', $name)) : [];
    $lastName = trim((string) ($this->clean['last_name'] ?? ''));
    $fields = [];
    foreach ((array) ($tpl['sub_fields'] ?? []) as $k => $f) {
      if (in_array($k, ['name', 'email'], true) || !isset($d[$k])) {
        continue;
      }
      $fields[$k] = $this->clean[$k] ?? '';
    }
    return [
      'email' => $email,
      'name' => $name,
      'first_name' => $parts[0] ?? '',
      'last_name' => $lastName !== '' ? $lastName : ($parts[1] ?? ''),
      'fields' => $fields,
    ];
  }

  /**
   * Classic keys of the destination, mapped (free) or passed on (PRO: the provider reads its own Classic keys):
   * lists, double_optin, send_welcome, status (Mailchimp subscribed / pending), merge_fields (Classic's FNAME / LNAME /
   * NAME + field keys), interests [list id => [interest ids]] (Classic groups), source, popup ids, tpl.
   */
  protected function providerOptions(string $dest, array $d, array $tpl, array $popup): array
  {
    $options = [
      'source' => 'classic_popup',
      'popup_id' => (int) ($popup['ces_id'] ?? 0),
      'classic_id' => (int) ($popup['id'] ?? 0),
      'ip_checked' => true,
      'tpl' => $tpl,
    ];
    if ($dest === 'mailchimp') {
      $lists = [];
      foreach (isset($tpl['sub_mailchimp_lists']) ? (array) $tpl['sub_mailchimp_lists'] : [] as $listId) {
        if (is_scalar($listId) && (string) $listId !== '') {
          $lists[] = (string) $listId;
        }
      }
      // Classic PRO: the visitor picks the list ("MailChimp Lists" field)
      if (self::isPro() && isset($tpl['sub_fields']['mailchimp_list']['html']) && $tpl['sub_fields']['mailchimp_list']['html'] == 'mailchimp_lists' && isset($this->clean['mailchimp_list'])) {
        $lists = [(string) $this->clean['mailchimp_list']];
      }
      $doubleOptin = empty($tpl['sub_dsbl_dbl_opt_id']);
      $contact = $this->providerContact($d, $tpl);
      $merge = [];
      if ($contact['name'] !== '') {
        $parts = array_map('trim', explode(' ', $contact['name']));
        $merge['FNAME'] = $parts[0];
        if (!empty($parts[1])) {
          $merge['LNAME'] = $parts[1];
        }
        $merge['NAME'] = $contact['name'];
      }
      foreach ($contact['fields'] as $k => $v) {
        $merge[$k] = $v;
      }
      $interests = [];
      if (!empty($tpl['sub_mailchimp_groups'])) {
        foreach ($lists as $listId) {
          $interests[$listId] = [];
          if (isset($this->clean['mailchimp_goup'])) {
            // The "MailChimp Groups List" field: one group for every list (as Classic)
            $ids = explode('|', (string) $this->clean['mailchimp_goup']);
            if (count($ids) == 3) {
              $interests[$listId][] = base64_decode($ids[2]);
            }
          } else {
            foreach ((array) $tpl['sub_mailchimp_groups'] as $group) {
              $ids = explode('|', (string) $group);
              if (count($ids) == 3 && $ids[0] == $listId) {
                $interests[$listId][] = base64_decode($ids[2]);
              }
            }
          }
        }
      }
      $options += [
        'lists' => $lists,
        'double_optin' => $doubleOptin,
        'send_welcome' => !$doubleOptin && !empty($tpl['sub_mc_enb_welcome']),
        'status' => $doubleOptin ? 'pending' : 'subscribed',
        'merge_fields' => $merge,
        'interests' => array_filter($interests),
      ];
    } elseif ($dest === 'mailpoet') {
      $options += ['lists' => isset($tpl['sub_mailpoet_list']) && $tpl['sub_mailpoet_list'] !== '' ? [$tpl['sub_mailpoet_list']] : []];
    } elseif ($dest === 'newsletter') {
      $options += ['lists' => isset($tpl['sub_newsletter_list']) && $tpl['sub_newsletter_list'] !== '' ? array_values((array) $tpl['sub_newsletter_list']) : []];
    } elseif ($dest === 'jetpack') {
      $options += ['lists' => [], 'source_label' => 'supsystic-popup'];
    } elseif ($dest === 'supsystic') {
      $options += ['lists' => isset($tpl['sub_supsystic_list']) ? [$tpl['sub_supsystic_list']] : [], 'send_confirm' => !empty($tpl['sub_sup_send_confirm'])];
    }
    return $options;
  }

  protected static function isPro(): bool
  {
    return (bool) apply_filters('ppsgen_classic_is_pro', function_exists('ppsgen_is_pro_license_active') && ppsgen_is_pro_license_active());
  }

  protected function destRequireConfirm(string $dest): bool
  {
    $list = (array) apply_filters('ppsgen_classic_sub_dest_require_confirm', self::DEST_REQUIRE_CONFIRM);
    return !empty($list[$dest]);
  }

  // ---- CES contact (same tables and tag as the move, migrate.php moveSubscriber) --------------------------------

  /**
   * The subscriber as a CES contact: e-mail, name (first_name, as the move) and the form fields whose key is the slug
   * of a CES contact field; tag "classic-popup"; verified when the subscription needs no confirmation. Written into
   * the tables directly: no CES automation or e-mail runs from here.
   */
  protected function saveContact(array $popup): void
  {
    $email = trim((string) ($this->clean['email'] ?? ''));
    if (!is_email($email)) {
      return;
    }
    $values = [];
    $name = trim((string) ($this->clean['name'] ?? ''));
    if ($name !== '' && empty($this->clean['first_name'])) {
      $values['first_name'] = $name;
    }
    foreach ((array) (self::tpl($popup)['sub_fields'] ?? []) as $k => $f) {
      if (in_array($k, ['name', 'email'], true) || !isset($this->clean[$k]) || is_array($this->clean[$k])) {
        continue;
      }
      $value = trim((string) $this->clean[$k]);
      if ($value !== '') {
        $values[(string) $k] = $value;
      }
    }
    self::upsertContact($email, $values, $this->activated, $this->userId);
  }

  /**
   * Create or update the CES contact of $email; returns its id (0 = CES contacts not installed).
   * $fillExisting = false: $values only for a new contact (an existing one keeps what it has).
   */
  public static function upsertContact(string $email, array $values, bool $verified, int $wpUserId, bool $fillExisting = true): int
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $email = sanitize_email($email);
    if (!is_email($email)) {
      return 0;
    }
    $suppress = $wpdb->suppress_errors(true);
    $fields = (array) $wpdb->get_results("SELECT id, slug FROM {$p}ppsgen_contact_fields", ARRAY_A);
    $wpdb->suppress_errors($suppress);
    $fieldIds = [];
    foreach ($fields as $f) {
      $fieldIds[(string) $f['slug']] = (int) $f['id'];
    }
    if (empty($fieldIds['email'])) {
      return 0;
    }
    $now = current_time('mysql');
    $contactId = (int) $wpdb->get_var($wpdb->prepare("SELECT contact_id FROM {$p}ppsgen_contact_field_values WHERE field_id = %d AND value = %s LIMIT 1", $fieldIds['email'], $email));
    if (!$contactId) {
      if (!$wpdb->insert("{$p}ppsgen_contacts", ['wp_user_id' => $wpUserId, 'verified' => $verified ? 1 : 0, 'created_at' => $now, 'updated_at' => $now])) {
        return 0;
      }
      $contactId = (int) $wpdb->insert_id;
      $values = ['email' => $email] + $values;
    } else {
      $row = $wpdb->get_row($wpdb->prepare("SELECT wp_user_id, verified FROM {$p}ppsgen_contacts WHERE id = %d", $contactId), ARRAY_A);
      $update = ['updated_at' => $now];
      if ($verified && empty($row['verified'])) {
        $update['verified'] = 1;
      }
      if ($wpUserId && empty($row['wp_user_id'])) {
        $update['wp_user_id'] = $wpUserId;
      }
      $wpdb->update("{$p}ppsgen_contacts", $update, ['id' => $contactId]);
      if (!$fillExisting) {
        $values = [];
      }
    }
    foreach ($values as $slug => $value) {
      if (empty($fieldIds[$slug])) {
        continue;
      }
      $fieldId = $fieldIds[$slug];
      $value = (string) $value;
      $before = $wpdb->get_var($wpdb->prepare("SELECT value FROM {$p}ppsgen_contact_field_values WHERE contact_id = %d AND field_id = %d", $contactId, $fieldId));
      if ($before === $value) {
        continue;
      }
      if ($before === null) {
        $wpdb->insert("{$p}ppsgen_contact_field_values", ['contact_id' => $contactId, 'field_id' => $fieldId, 'value' => $value]);
      } else {
        $wpdb->update("{$p}ppsgen_contact_field_values", ['value' => $value], ['contact_id' => $contactId, 'field_id' => $fieldId]);
      }
      $wpdb->insert("{$p}ppsgen_contact_fields_logs", ['contact_id' => $contactId, 'field_id' => $fieldId, 'field_before_value' => (string) $before, 'field_value' => $value, 'initiator' => 'form_submit', 'updated_at' => $now]);
    }
    $tagId = self::tagId();
    if ($tagId && !$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ppsgen_contact_to_tags WHERE contact_id = %d AND tag_id = %d", $contactId, $tagId))) {
      $wpdb->insert("{$p}ppsgen_contact_to_tags", ['contact_id' => $contactId, 'tag_id' => $tagId, 'created_at' => $now]);
      $wpdb->insert("{$p}ppsgen_contact_tags_logs", ['contact_id' => $contactId, 'tag_action' => 'added', 'tag_ids' => (string) $tagId, 'initiator' => 'form_submit', 'created_at' => $now]);
    }
    return $contactId;
  }

  protected static function tagId(): int
  {
    global $wpdb;
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_tags WHERE slug = %s", self::TAG));
    if (!$id) {
      $now = current_time('mysql');
      if ($wpdb->insert("{$wpdb->prefix}ppsgen_contact_tags", ['slug' => self::TAG, 'order_index' => 0, 'created_at' => $now, 'updated_at' => $now])) {
        $id = (int) $wpdb->insert_id;
      }
    }
    return $id;
  }

  // ---- confirm link (Classic subscribeControllerPps::confirm) ---------------------------------------------------

  /**
   * <wpurl>/?mod=subscribe&action=confirm&pl=pps&email=…&hash=…[&for_reg=1]&_wpnonce=… from Classic's e-mails (old
   * and new): the WP user is made, the row activated, the CES contact verified, then Classic's confirmation page.
   * As in Classic the link is matched on e-mail + hash + not activated; the nonce is not checked (a link in an e-mail
   * outlives any nonce). Exits.
   */
  public function confirmRequest(): void
  {
    $forReg = (int) self::getVar('for_reg', 'get');
    $errors = [];
    $get = isset($_GET) && is_array($_GET) ? $_GET : []; // phpcs:ignore WordPress.Security.NonceVerification
    $userId = $this->confirm(self::sanitizeArray($get), (bool) $forReg);
    if ($userId === false) {
      $errors = array_merge([], $this->errors);
    }
    $lastPopup = $this->lastPopup;
    $subscribedUrl = '';
    if (!$errors) {
      if (!empty($lastPopup['id'])) {
        $this->setConfirmedCookie((int) $lastPopup['id']);
      }
      $subscribedUrl = esc_url_raw((string) get_user_meta((int) $userId, '_subscribe_url', true));
      $subscribedHost = $subscribedUrl ? wp_parse_url($subscribedUrl, PHP_URL_HOST) : false;
      $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
      if (!$subscribedHost || strcasecmp($subscribedHost, $host) !== 0) {
        $subscribedUrl = '';
      }
    }
    if (!headers_sent()) {
      nocache_headers();
      header('Content-Type: text/html; charset=' . get_option('blog_charset'));
    }
    // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
    echo $this->successPage($lastPopup ?: null, $errors, (bool) $forReg, $subscribedUrl);
    exit();
  }

  /** Classic subscribeModelPps::confirm(): the WP user id, false on errors */
  protected function confirm(array $d, bool $forReg = false)
  {
    $email = isset($d['email']) && is_string($d['email']) ? trim($d['email']) : '';
    $hash = isset($d['hash']) && is_string($d['hash']) ? trim($d['hash']) : '';
    $popup = [];
    if ($email !== '' && $hash !== '') {
      $table = $forReg ? 'registrations' : 'subscribers';
      $subscriber = self::tableExists($table) ? self::findRow($table, $email, $hash) : null;
      if (!empty($subscriber)) {
        if (!empty($subscriber['popup_id'])) {
          $popup = $this->popup((int) $subscriber['popup_id']);
          $this->lastPopup = $popup ?: false;
        }
        $data = isset($subscriber['all_data']) ? self::unserialize((string) $subscriber['all_data']) : [];
        $data = is_array($data) ? $data : [];
        $res = $this->createWpSubscriber($popup ?: [], (string) $subscriber['email'], (string) $subscriber['username'], $data, $forReg);
        if ($res) {
          global $wpdb;
          $wpdb->update($wpdb->prefix . 'pps_' . $table, ['activated' => 1], ['id' => (int) $subscriber['id']]);
          self::upsertContact((string) $subscriber['email'], self::contactValuesFromRow($subscriber, $data), true, (int) $res, false);
        }
        return $res;
      }
    }
    // One and same error for all other cases
    $this->pushError(__('Send me some info, pls', self::TD));
    return false;
  }

  /** A contact made at the confirmation (subscribed before CES had it): the name as the move takes it */
  protected static function contactValuesFromRow(array $row, array $data): array
  {
    $name = trim(wp_specialchars_decode(stripslashes((string) ($data['name'] ?? $row['username'] ?? '')), ENT_QUOTES));
    return $name !== '' ? ['first_name' => sanitize_text_field($name)] : [];
  }

  /**
   * Classic's views/tpl/subSuccessPage.php, as written. Classic sent the whole page through wp_kses() twice (viewPps
   * getContent + display) with the "comment" tag list: <html>, <head>, <title> and <script> were stripped, so the
   * title and the auto-redirect script showed as text in the card and the redirect never ran. Printed as designed.
   */
  public function successPage(?array $popup, array $errors, bool $forReg, string $subscribedUrl): string
  {
    $tpl = self::tpl($popup);
    ob_start();
    ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> class="no-js">

<head>
  <meta charset="<?php bloginfo('charset'); ?>">
  <meta name="viewport" content="width=device-width">
  <link rel="profile" href="http://gmpg.org/xfn/11">
  <link rel="pingback" href="<?php bloginfo('pingback_url'); ?>">
  <title>
    <?php echo esc_html($forReg ? __('Registration Confirmation', self::TD) : __('Subscribe Confirmation', self::TD)); ?>
  </title>
  <style type="text/css">
    html,
    body {
      background-color: #f1f1f1;
      font-family: Lato, ​ helvetica, sans-serif;
    }

    a {
      color: #2866ff;

    }

    .ppsConfirmMainShell {
      border: 1px solid #a1a1a1;
      border-radius: 6px;
      width: 540px;
      margin: 0 auto;
      background-color: #fff;
      text-align: center;
    }

    .ppsErrorMsg {
      color: #db3611;
    }

    .ppsConfirmContent,
    .ppsConfirmTitle {
      padding: 0 20px;
    }

    .ppsConfirmRedirectShell {
      background-color: #c1e1f7;
      border: 1px solid #7abeef;
      border-right: none;
      border-left: none;
      margin: 20px 0;
      padding: 20px 0;
    }
  </style>
</head>

<body>
  <div class="ppsConfirmMainShell">
    <?php if ($errors) { ?>
    <h1 class="ppsConfirmTitle">
      <?php echo esc_html($forReg ? __('Some errors occured while trying to registrate', self::TD) : __('Some errors occured while trying to subscribe', self::TD)); ?>
    </h1>
    <div class="ppsConfirmContent">
      <div class="ppsErrorMsg"><?php echo wp_kses_post(implode('<br />', array_map('strval', $errors))); ?></div>
    </div>
    <?php
    } else {
      $pref = $forReg ? 'reg' : 'sub';
      $defaultSuccessMsg = $forReg ? __('Thank you for registration!', self::TD) : __('Thank you for subscribing!', self::TD);
      $successMessage = $popup && isset($tpl[$pref . '_txt_success']) ? $tpl[$pref . '_txt_success'] : $defaultSuccessMsg;
      if (!empty($tpl[$pref . '_redirect_url'])) {
        $redirectUrl = $tpl[$pref . '_redirect_url'];
      } elseif (!empty($subscribedUrl)) {
        $redirectUrl = $subscribedUrl;
      } else {
        $redirectUrl = get_bloginfo('wpurl');
      }
      $redirectUrl = esc_url_raw(self::normalUrl((string) $redirectUrl));
      $autoRedirectTime = 10;
      if (!empty($tpl['sub_confirm_reload_time'])) {
        $autoRedirectTime = (int) $tpl['sub_confirm_reload_time'];
      }
      ?>
    <h1 class="ppsConfirmTitle"><?php echo esc_html($forReg ? __('Registration confirmed', self::TD) : __('Subscription confirmed', self::TD)); ?></h1>
    <div class="ppsConfirmContent">
      <?php echo wp_kses_post((string) $successMessage); ?>
    </div>
    <div class="ppsConfirmRedirectShell">
      <?php
      // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Classic's string, WordPress core domain
      printf(wp_kses_post(__('<a href="%s">Back to site</a> in <i id="ppsConfirmBackCounter">%d</i> seconds')), esc_url($redirectUrl), (int) $autoRedirectTime);
      ?>
    </div>
    <script type="text/javascript">
      var ppsAutoRedirectTime = <?php echo (int) $autoRedirectTime; ?> ,
        ppsAutoRedirectTimeLeft = ppsAutoRedirectTime;

      function ppsAutoRedirectWaitClb() {
        ppsAutoRedirectTime--;
        if (ppsAutoRedirectTime > 0) {
          document.getElementById('ppsConfirmBackCounter').innerHTML = ppsAutoRedirectTime;
          setTimeout(ppsAutoRedirectWaitClb, 1000);
        } else {
          window.location.href = '<?php echo esc_js($redirectUrl); ?>';
        }
      }
      setTimeout(ppsAutoRedirectWaitClb, 1000);
    </script>
    <?php
    } ?>
  </div>
</body>

</html>
<?php
    return (string) ob_get_clean();
  }

  /**
   * pps_email_confirmed_<Classic id>: "e-mail confirmed" for Classic PRO's show_to until_email_confirm (read by the
   * runtime with getCookiePps). Classic meant to set it here, but its reqPps::setVar() had no cookie branch, so the
   * cookie never came; set for real (999 days, path /, readable by JS like the runtime's own cookies).
   */
  protected function setConfirmedCookie(int $popupId): void
  {
    if ($popupId <= 0 || headers_sent()) {
      return;
    }
    $name = 'pps_email_confirmed_' . $popupId;
    setcookie($name, '1', time() + 999 * DAY_IN_SECONDS, '/', defined('COOKIE_DOMAIN') && COOKIE_DOMAIN ? COOKIE_DOMAIN : '', is_ssl(), false);
    $_COOKIE[$name] = '1';
  }

  // ---- popups, rows, e-mails ------------------------------------------------------------------------------------

  /** The moved popup for a Classic runtime id, shaped like Classic's getById() for this code */
  protected function popup(int $runtimeId): ?array
  {
    if ($runtimeId <= 0 || !$this->layoutModel) {
      return null;
    }
    $cesId = (int) $this->layoutModel->popupIdByRuntimeId($runtimeId);
    $layout = $cesId ? $this->layoutModel->getLayout($cesId) : null;
    if (!$layout) {
      return null;
    }
    return [
      'id' => $runtimeId,
      'ces_id' => $cesId,
      'label' => (string) ($layout['label'] ?? ''),
      'original_id' => (int) ($layout['original_id'] ?? 0),
      'params' => ['tpl' => is_array($layout['tpl'] ?? null) ? $layout['tpl'] : []],
    ];
  }

  protected static function tpl($popup): array
  {
    return is_array($popup) && isset($popup['params']['tpl']) && is_array($popup['params']['tpl']) ? $popup['params']['tpl'] : [];
  }

  /** Classic _extractAttach(): attachment URLs of the popup → files */
  protected static function extractAttach($popup, string $key): array
  {
    $tpl = self::tpl($popup);
    $res = [];
    if (!empty($tpl[$key]) && is_array($tpl[$key])) {
      // wp-content, and the uploads folder where it is a link to another disk
      $up = wp_upload_dir(null, false);
      $bases = array_filter([realpath(WP_CONTENT_DIR), realpath((string) ($up['basedir'] ?? ''))]);
      foreach ($tpl[$key] as $attach) {
        if (empty($attach) || !is_string($attach)) {
          continue;
        }
        // a file of this site's wp-content given by its URL (the media library): never a path outside it, never code
        if (strpos($attach, content_url() . '/') !== 0) {
          continue;
        }
        $path = realpath(WP_CONTENT_DIR . substr($attach, strlen(content_url())));
        $inside = false;
        foreach ($bases as $base) {
          $inside = $inside || strpos((string) $path, $base . DIRECTORY_SEPARATOR) === 0;
        }
        if (!$path || !$inside || !is_file($path) || preg_match('/\.(php\d?|phtml|phar|pht|phps|inc)$/i', $path)) {
          continue;
        }
        $res[] = $path;
      }
    }
    return $res;
  }

  /** Classic mailPps::sendWpMail(): From / Reply-To headers, HTML unless disable_email_html_type */
  protected function sendMail($to, $subject, $message, $fromName, $fromEmail, $replyToName, $replyToEmail, array $attach = []): bool
  {
    $headersArr = [];
    if (!empty($fromName) && !empty($fromEmail)) {
      $headersArr[] = 'From: ' . $fromName . ' <' . $fromEmail . '>';
    }
    if (!empty($replyToName) && !empty($replyToEmail)) {
      $headersArr[] = 'Reply-To: ' . $replyToName . ' <' . $replyToEmail . '>';
    }
    $html = !self::option('disable_email_html_type');
    if ($html) {
      add_filter('wp_mail_content_type', [__CLASS__, 'mailContentType']);
    }
    $result = empty($attach) ? wp_mail($to, $subject, $message, implode("\r\n", $headersArr)) : wp_mail($to, $subject, $message, implode("\r\n", $headersArr), $attach);
    if ($html) {
      remove_filter('wp_mail_content_type', [__CLASS__, 'mailContentType']);
    }
    return (bool) $result;
  }

  public static function mailContentType($contentType)
  {
    return 'text/html';
  }

  /** Classic pps_subscribers / pps_registrations: the table stays (old confirm links); made with Classic's columns if missing */
  public static function ensureTable(string $table = 'subscribers'): bool
  {
    global $wpdb;
    if (self::tableExists($table)) {
      return true;
    }
    if ($table !== 'subscribers') {
      return false;
    }
    $wpdb->query(
      "CREATE TABLE IF NOT EXISTS `{$wpdb->prefix}pps_subscribers` (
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
    return self::tableExists($table, true);
  }

  protected static function tableExists(string $table, bool $fresh = false): bool
  {
    static $known = [];
    if (!$fresh && isset($known[$table])) {
      return $known[$table];
    }
    global $wpdb;
    $name = $wpdb->prefix . 'pps_' . $table;
    $known[$table] = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($name))) === $name;
    return $known[$table];
  }

  protected static function insertRow(string $table, array $data): int
  {
    global $wpdb;
    if ($table === 'subscribers') {
      self::ensureTable('subscribers');
    } elseif (!self::tableExists($table)) {
      return 0;
    }
    return $wpdb->insert($wpdb->prefix . 'pps_' . $table, $data) ? (int) $wpdb->insert_id : 0;
  }

  protected static function findRow(string $table, string $email, string $hash): ?array
  {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}pps_{$table} WHERE email = %s AND hash = %s AND activated = 0", $email, $hash), ARRAY_A);
    return is_array($row) ? $row : null;
  }

  /** Classic statistics on a submit without JS: CES "submit" action */
  protected function addSubmitStat(): void
  {
    $popupId = (int) ($this->lastPopup['ces_id'] ?? 0);
    if ($popupId && $this->popupModule) {
      $this->popupModule->getModel()->savePopupAction($popupId, 'submit', 'classic_subscribe', get_current_user_id(), ['is_unique' => 0]);
    }
  }

  // ---- Classic helpers --------------------------------------------------------------------------------------------

  protected function pushError($error, string $key = ''): void
  {
    if (is_array($error)) {
      $this->errors = array_merge($this->errors, $error);
    } elseif ($key === '') {
      $this->errors[] = $error;
    } else {
      $this->errors[$key] = $error;
    }
  }

  /** Classic pps_opts_data value (pps_opts_data stays: it is Classic's settings, read only) */
  public static function option(string $key)
  {
    static $values = null;
    if ($values === null) {
      $values = get_option('pps_opts_data');
      $values = is_array($values) ? $values : [];
    }
    if (isset($values[$key]['value'])) {
      return $values[$key]['value'];
    }
    return self::OPTION_DEFAULTS[$key] ?? false;
  }

  protected static function blogName(): string
  {
    return str_replace('&#039;', "'", wp_specialchars_decode(get_bloginfo('name')));
  }

  protected static function replaceVar(string $k, $v, $str)
  {
    return is_array($v) ? $str : str_replace('[' . $k . ']', (string) $v, $str);
  }

  /** Classic uriPps::normal() */
  public static function normalUrl(string $url): string
  {
    $url = trim($url);
    if (strpos($url, 'http') !== 0) {
      $url = 'http://' . $url;
    }
    return $url;
  }

  /** Classic reqPps::getVar() for scalars (get / post / server / all) */
  protected static function getVar(string $name, string $from = 'all')
  {
    // phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
    $from = strtolower($from);
    if ($from === 'all') {
      $from = isset($_GET[$name]) ? 'get' : (isset($_POST[$name]) ? 'post' : '');
    }
    $source = $from === 'get' ? $_GET : ($from === 'post' ? $_POST : ($from === 'server' ? $_SERVER : []));
    // phpcs:enable
    if (!isset($source[$name])) {
      return null;
    }
    if (is_array($source[$name])) {
      $value = $source[$name];
      return self::sanitizeArray($value);
    }
    return sanitize_text_field($source[$name]);
  }

  /** Classic reqPps::sanitize_array() (Twig tags out, wp_kses_post; values stay slashed, as Classic had them) */
  protected static function sanitizeArray(array $array): array
  {
    foreach ($array as $key => $value) {
      if (is_array($value)) {
        $array[$key] = self::sanitizeArray($value);
      } else {
        $array[$key] = wp_kses_post(self::clearTwig((string) $value));
      }
    }
    return $array;
  }

  protected static function clearTwig(string $str): string
  {
    return str_replace(['{{', '&#123;&#123;', '{{', '{%', '&#37;', '}}', '&#125;&#125;', '}}', '%}'], '', $str);
  }

  /** Classic dbPps::prepareHtmlIn(): arrays → esc_html on every value, strings → wp_filter_nohtml_kses */
  protected static function prepareHtmlIn($d)
  {
    if (is_array($d)) {
      foreach ($d as $i => $el) {
        $d[$i] = self::prepareHtml($el);
      }
      return $d;
    }
    return wp_filter_nohtml_kses((string) $d);
  }

  protected static function prepareHtml($d)
  {
    if (is_array($d)) {
      foreach ($d as $i => $el) {
        $d[$i] = self::prepareHtml($el);
      }
      return $d;
    }
    return esc_html((string) $d);
  }

  /** The submitted form for the CES contact and the providers: unslashed, plain text */
  protected static function cleanCopy(array $raw): array
  {
    $clean = [];
    foreach (wp_unslash($raw) as $k => $v) {
      $clean[$k] = is_array($v) ? map_deep($v, 'sanitize_text_field') : sanitize_text_field((string) $v);
    }
    return $clean;
  }

  /** Classic utilsPps::unserialize(): no objects, string lengths repaired */
  protected static function unserialize(string $data)
  {
    $res = @unserialize($data, ['allowed_classes' => false]);
    if ($res === false && $data !== serialize(false)) {
      $fixed = preg_replace_callback('/s:([0-9]+):\"(.*?)\";/', function ($m) {
        return 's:' . strlen($m[2]) . ':"' . $m[2] . '";';
      }, $data);
      $res = is_string($fixed) ? @unserialize($fixed, ['allowed_classes' => false]) : false;
    }
    return $res;
  }

  // ---- Classic responsePps ----------------------------------------------------------------------------------------

  protected static function response(): array
  {
    return ['code' => 0, 'error' => false, 'errors' => [], 'messages' => [], 'html' => '', 'data' => []];
  }

  protected static function addMessage(array &$res, $msg): void
  {
    if (empty($msg)) {
      return;
    }
    if (is_array($msg)) {
      $res['messages'] = array_merge($res['messages'], $msg);
    } else {
      $res['messages'][] = $msg;
    }
  }

  protected static function pushResError(array &$res, $error): void
  {
    if (empty($error)) {
      return;
    }
    $res['error'] = true;
    $res['errors'] = is_array($error) ? array_merge($res['errors'], $error) : array_merge($res['errors'], [$error]);
  }

  /** Classic ajaxExec(): exit(json_encode_utf_normal($response)) */
  protected static function sendResponse(array $res): void
  {
    if (count($res['errors']) > 0) {
      $res['error'] = true;
    }
    exit(self::jsonEncode($res)); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON
  }

  /** Classic json_encode_utf_normal(): "/" as "\/", no \u escapes (the Classic runtime gets the same bytes) */
  public static function jsonEncode($value): string
  {
    if (is_int($value)) {
      return (string) $value;
    } elseif (is_string($value)) {
      return '"' . str_replace(['\\', '/', '"', "\r", "\n", '\b', "\f", "\t"], ['\\\\', '\/', '\"', '\r', '\n', '\b', '\f', '\t'], $value) . '"';
    } elseif (is_float($value)) {
      return str_replace(',', '.', (string) $value);
    } elseif (is_null($value)) {
      return 'null';
    } elseif (is_bool($value)) {
      return $value ? 'true' : 'false';
    } elseif (is_array($value)) {
      $withKeys = false;
      $i = 0;
      foreach ($value as $key => $v) {
        if ($key !== $i) {
          $withKeys = true;
          break;
        }
        $i++;
      }
    } elseif (is_object($value)) {
      $withKeys = true;
      $value = get_object_vars($value);
    } else {
      return '';
    }
    $result = [];
    if ($withKeys) {
      foreach ($value as $key => $v) {
        $result[] = self::jsonEncode((string) $key) . ':' . self::jsonEncode($v);
      }
      return '{' . implode(',', $result) . '}';
    }
    foreach ($value as $v) {
      $result[] = self::jsonEncode($v);
    }
    return '[' . implode(',', $result) . ']';
  }
}
