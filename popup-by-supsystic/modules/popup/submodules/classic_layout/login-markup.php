<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The Classic PopUp PRO login module's form markup (legacy/login/mod.php), given to the free form builder through
 * ppsgen_classic_login_markup: the free ClassicLayoutFormsPpsgen calls these methods exactly where Classic's
 * subscribePps called framePps::_()->getModule('login'). Forms and fields are output only for logged-out visitors (and
 * in wp-admin), as in Classic. Fields go through the free plugin's port of Classic's htmlPps.
 */
class ClassicLayoutLoginMarkupPpsgen
{
  const TD = 'popup-by-supsystic';

  protected $isUserLoggedIn = null;

  public function isUserLoggedIn(): bool
  {
    if ($this->isUserLoggedIn === null) {
      $this->isUserLoggedIn = is_user_logged_in();
    }
    return $this->isUserLoggedIn;
  }

  protected function visible(): bool
  {
    return !$this->isUserLoggedIn() || is_admin();
  }

  public function generateLoginFormStart($popup): string
  {
    return $this->visible() ? $this->commonFormStart((array) $popup, 'login') : '';
  }

  public function generateLoginFormEnd($popup): string
  {
    return $this->visible() ? $this->commonFormEnd((array) $popup, 'login') : '';
  }

  public function generateLoginFields($popup): string
  {
    if (!$this->visible()) {
      return '';
    }
    $tpl = self::tpl((array) $popup);
    $fields = [];
    if (isset($tpl['login_by']) && $tpl['login_by'] == 'email') {
      $fields['email'] = ['html' => 'text', 'label' => __('E-Mail', self::TD)];
    } else {
      $fields['username'] = ['html' => 'text', 'label' => __('Username', self::TD)];
    }
    $fields['password'] = ['html' => 'password', 'label' => __('Password', self::TD)];
    foreach ($fields as $k => $f) {
      $fields[$k]['mandatory'] = true; // All fields are required on the login form
      $fields[$k]['enb'] = true;
    }
    $res = $this->commonFields($fields);
    if (!empty($tpl['enb_login_re_pass'])) {
      $res .= '<a href="' . wp_lostpassword_url() . '" class="ppsRePassLnk" target="_blank">' . __('Lost your password?', self::TD) . '</a>';
    }
    return $res;
  }

  public function generateRegFormStart($popup, $bothForms = false): string
  {
    return $this->visible() ? $this->commonFormStart((array) $popup, 'registration') : '';
  }

  public function generateRegFormEnd($popup, $bothForms = false): string
  {
    return $this->visible() ? $this->commonFormEnd((array) $popup, 'registration') : '';
  }

  public function generateRegFields($popup): string
  {
    if (!$this->visible()) {
      return '';
    }
    $tpl = self::tpl((array) $popup);
    return $this->commonFields(isset($tpl['reg_fields']) && is_array($tpl['reg_fields']) ? $tpl['reg_fields'] : []);
  }

  /** Classic _geenerateCommonFormStart(): the form posts to the site root (Classic PPS_SITE_URL) */
  protected function commonFormStart(array $popup, string $key): string
  {
    $formClass = $key == 'login' ? 'ppsLoginForm' : 'ppsRegForm';
    $msgClass = $key == 'login' ? 'ppsLoginMsg' : 'ppsRegMsg';
    $res = '<form class="' . $formClass . '" action="' . get_bloginfo('wpurl') . '/' . '" method="post">';
    if (in_array($popup['original_id'] ?? null, [31])) {
      // For those templates the message goes above the form
      $res .= '<div class="' . $msgClass . '"></div>';
    }
    return $res;
  }

  /** Classic _generateCommonFormEnd(): mod=login, action=login|register, the popup id and the form nonce */
  protected function commonFormEnd(array $popup, string $key): string
  {
    $action = $key == 'login' ? 'login' : 'register';
    $msgClass = $key == 'login' ? 'ppsLoginMsg' : 'ppsRegMsg';
    $id = $popup['id'] ?? null;
    $res = '';
    $res .= self::field('hidden', 'mod', ['value' => 'login']);
    $res .= self::field('hidden', 'action', ['value' => $action]);
    $res .= self::field('hidden', 'id', ['value' => $id]);
    $res .= self::field('hidden', '_wpnonce', ['value' => wp_create_nonce($action . '-' . $id)]);
    if (!in_array($popup['original_id'] ?? null, [31])) {
      $res .= '<div class="' . $msgClass . '"></div>';
    }
    $res .= '</form>';
    return $res;
  }

  /** Classic _generateCommonFields() */
  protected function commonFields(array $fields): string
  {
    $resHtml = '';
    foreach ($fields as $k => $f) {
      if (!is_array($f) || empty($f['enb'])) {
        continue;
      }
      $htmlType = $f['html'] ?? '';
      $name = $k;
      $htmlParams = [
        'placeholder' => $f['label'] ?? null,
      ];
      if ($htmlType == 'selectbox' && !empty($f['options'])) {
        $htmlParams['options'] = [];
        foreach (is_array($f['options']) ? $f['options'] : [] as $opt) {
          if (is_array($opt)) {
            $htmlParams['options'][$opt['name'] ?? ''] = $opt['label'] ?? null;
          }
        }
      }
      if (!empty($f['value'])) {
        $htmlParams['value'] = $f['value'];
      }
      if (!empty($f['mandatory']) && (int) $f['mandatory']) {
        $htmlParams['required'] = true;
      }
      $inputHtml = self::field($htmlType, $name, $htmlParams);
      if ($htmlType == 'selectbox') {
        $inputHtml = '<label class="ppsSubSelect"><span class="ppsSubSelectLabel">' . ($f['label'] ?? '') . ': </span>' . $inputHtml . '</label>';
      }
      $resHtml .= $inputHtml;
    }
    return $resHtml;
  }

  /** Classic htmlPps::$htmlType() — the free plugin's port */
  protected static function field($htmlType, $name, array $params): string
  {
    if (!class_exists('ClassicLayoutFormsPpsgen') || !method_exists('ClassicLayoutFormsPpsgen', 'htmlField')) {
      return '';
    }
    return ClassicLayoutFormsPpsgen::htmlField($htmlType, $name, $params);
  }

  protected static function tpl(array $popup): array
  {
    return isset($popup['params']['tpl']) && is_array($popup['params']['tpl']) ? $popup['params']['tpl'] : [];
  }
}
