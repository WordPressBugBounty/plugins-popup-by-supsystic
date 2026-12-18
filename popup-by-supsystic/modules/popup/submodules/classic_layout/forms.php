<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Subscribe / login / registration form parts of a popup moved from Classic Popup ([sub_form_start], [sub_form_end],
 * [sub_fields_html]), built exactly the way Classic did: legacy/modules/subscribe/mod.php generateFormStart(),
 * generateFormEnd(), generateFields(), _addDuplicateRegSubmitBtns(), the subscribe view's generateFormStart_* /
 * generateFormEnd_* / *Common methods and the htmlPps helpers they used.
 *
 * What came from Classic PRO modules is a filter here; with nothing hooked the result is Classic Free's:
 * - ppsgen_classic_login_markup (null): object with the Classic PRO login module methods (generateLoginFormStart,
 *   generateLoginFormEnd, generateLoginFields, generateRegFormStart, generateRegFields, generateRegFormEnd,
 *   isUserLoggedIn); null = no login module.
 * - ppsgen_classic_field_preset (null, $preset, $popup): value of a field with a preset; null = do_shortcode(value).
 * - ppsgen_classic_captcha_markup (null, $captType, $popup): captcha HTML (self::captchaMarkup() is Classic's markup);
 *   null = no captcha.
 * - ppsgen_classic_dest_form_start / ppsgen_classic_dest_form_end (null, $subDest, $popup): form start / end of a
 *   destination that had its own module (arpReach); null = the common form.
 * - ppsgen_classic_mailchimp_lists ([], $apiKey): options of the "MailChimp Lists" field.
 * - ppsgen_classic_sub_form_start / ppsgen_classic_sub_form_end ($html, $popup): Classic pps_subFormStart / pps_subFormEnd.
 */
class ClassicLayoutFormsPpsgen
{
  /** Classic subscribePps::generateFormStart() */
  public function formStart(array $popup, bool $onlyForceSub = false): string
  {
    $res = '';
    $tpl = self::tpl($popup);
    $enbLogin = !empty($tpl['enb_login']);
    $enbReg = !empty($tpl['enb_reg']);
    $enbSub = !empty($tpl['enb_subscribe']);
    $login = self::loginProvider();
    if (($enbLogin || $enbReg) && $login && !$onlyForceSub) {
      if ($enbLogin) {
        $res .= $login->generateLoginFormStart($popup);
      }
      if ($enbReg && !$enbLogin) {
        $res .= $login->generateRegFormStart($popup);
      }
    }
    // Without the login module and with login/registration on, the form start is left out while formEnd() still
    // closes the form and fields() still prints the subscribe fields (Classic bug, kept)
    if ($enbSub && !empty($tpl['sub_dest']) && ($onlyForceSub || (!$enbLogin && !$enbReg))) {
      $res = $this->destFormStart($popup, $tpl['sub_dest']);
      $res = apply_filters('ppsgen_classic_sub_form_start', $res, $popup);
    }
    return (string) $res;
  }

  /** Classic subscribePps::generateFormEnd() */
  public function formEnd(array $popup): string
  {
    $res = '';
    $tpl = self::tpl($popup);
    $enbLogin = !empty($tpl['enb_login']);
    $enbReg = !empty($tpl['enb_reg']);
    $enbSub = !empty($tpl['enb_subscribe']);
    $login = self::loginProvider();
    $logRegFormShown = false;
    if (($enbLogin || $enbReg) && $login) {
      if ($enbLogin) {
        $res .= $login->generateLoginFormEnd($popup);
      }
      if ($enbReg) {
        if ($enbLogin) {
          $res .= $login->generateRegFormStart($popup);
          $res .= $login->generateRegFields($popup);
          $res .= $this->addDuplicateRegSubmitBtns($popup);
        }
        $res .= $login->generateRegFormEnd($popup);
      }
      $logRegFormShown = true;
    }
    if ($enbSub && !empty($tpl['sub_dest'])) {
      if ($logRegFormShown) {
        $res .= $this->formStart($popup, true);
        $res .= $this->fields($popup, true);
        $res .= $this->addDuplicateRegSubmitBtns($popup, true, $login->isUserLoggedIn());
      }
      $res .= $this->destFormEnd($popup, $tpl['sub_dest']);
      $res = apply_filters('ppsgen_classic_sub_form_end', $res, $popup);
    }
    return (string) $res;
  }

  /** Classic subscribePps::generateFields() */
  public function fields(array $popup, bool $onlyForceSub = false): string
  {
    $resHtml = '';
    $tpl = self::tpl($popup);
    $enbLogin = !empty($tpl['enb_login']);
    $enbReg = !empty($tpl['enb_reg']);
    $enbSub = !empty($tpl['enb_subscribe']);
    $enbRecaptcha = !empty($tpl['enb_captcha']);
    $login = self::loginProvider();
    if (($enbLogin || $enbReg) && $login && !$onlyForceSub) {
      if ($enbLogin) {
        $resHtml .= $login->generateLoginFields($popup);
      }
      if ($enbReg && !$enbLogin) {
        $resHtml .= $login->generateRegFields($popup);
      }
    } elseif ($enbSub) {
      $subDest = $tpl['sub_dest'] ?? null;
      $subFields = isset($tpl['sub_fields']) && is_array($tpl['sub_fields']) ? $tpl['sub_fields'] : [];
      foreach ($subFields as $k => $f) {
        if (!is_array($f) || empty($f['enb'])) {
          continue;
        }
        $htmlType = $f['html'] ?? null;
        $name = $k;
        if ($k == 'email') {
          $htmlType = 'email';
        }
        if ($subDest == 'aweber' && !in_array($name, ['name', 'email']) && strpos((string) $name, 'custom ') !== 0) {
          $name = 'custom ' . $name; // aweber custom fields
        }
        if ($subDest == 'arpreach' && in_array($name, ['email'])) {
          $name .= '_address';
        }
        $htmlParams = [
          'placeholder' => $f['label'] ?? null,
        ];
        if ($htmlType == 'selectbox' && !empty($f['options'])) {
          $htmlParams['options'] = [];
          foreach (is_array($f['options']) ? $f['options'] : [] as $opt) {
            if (!is_array($opt)) {
              continue;
            }
            $htmlParams['options'][$opt['name'] ?? ''] = isset($opt['label']) ? $opt['label'] : ($opt['name'] ?? null);
          }
        }
        if ($htmlType == 'mailchimp_lists') {
          $htmlType = 'selectbox';
          $htmlParams['options'] = apply_filters('ppsgen_classic_mailchimp_lists', [], $tpl['sub_mailchimp_api_key'] ?? '');
        }
        if ($htmlType == 'mailchimp_groups_list') {
          $htmlType = 'selectbox';
          $htmlParams['options'] = [];
          if (!empty($tpl['sub_mailchimp_groups_full'])) {
            foreach (explode(';', (string) $tpl['sub_mailchimp_groups_full']) as $g) {
              $gIdLabel = explode(':', $g);
              $htmlParams['options'][$gIdLabel[0]] = $gIdLabel[1] ?? null;
            }
          }
        }
        if (!empty($f['value'])) {
          $preset = null;
          if (!empty($f['set_preset'])) {
            $preset = apply_filters('ppsgen_classic_field_preset', null, $f['set_preset'], $popup);
          }
          $htmlParams['value'] = $preset !== null ? $preset : do_shortcode($f['value']);
        }
        if (!empty($f['mandatory']) && (int) $f['mandatory']) {
          $htmlParams['required'] = true;
        }
        if (in_array($htmlType, ['checkbox'])) {
          $htmlParams['attrs'] = 'style="height: auto; width: auto; margin: 0; padding: 0;"';
        }
        $inputHtml = self::htmlField($htmlType, $name, $htmlParams);
        if ($htmlType == 'selectbox') {
          $inputHtml = '<label class="ppsSubSelect"><span class="ppsSubSelectLabel">' . ($f['label'] ?? '') . ': </span>' . $inputHtml . '</label>';
        } elseif (in_array($htmlType, ['checkbox'])) {
          $inputHtml = '<label class="ppsSubCheck" style="cursor: pointer;">' . $inputHtml . '&nbsp;' . ($f['label'] ?? '') . '</label>';
        }
        $resHtml .= $inputHtml;
      }
    }
    if (!empty($resHtml) && $enbRecaptcha) {
      $captType = !empty($tpl['capt_type']) ? $tpl['capt_type'] : 'recaptcha';
      $captcha = apply_filters('ppsgen_classic_captcha_markup', null, $captType, $popup);
      if ($captcha !== null) {
        $resHtml .= $captcha;
      }
    }
    return (string) $resHtml;
  }

  /**
   * Classic captcha markup of generateFields() (htmlPps::recaptcha / recaptchaV3 / hcaptcha / turnstile) for a
   * ppsgen_classic_captcha_markup provider; the provider loads the captcha scripts itself
   */
  public static function captchaMarkup($captType, array $popup): string
  {
    $tpl = self::tpl($popup);
    switch ($captType) {
      case 'recaptcha_v3':
        return self::recaptchaV3('recapv3', ['sitekey' => $tpl['recapv3_site_key'] ?? '']);
      case 'hcaptcha':
        return self::hcaptcha('hcap', ['sitekey' => $tpl['hcap_site_key'] ?? '']);
      case 'turnstile':
        return self::turnstile('turnstile', ['sitekey' => $tpl['turnstile_site_key'] ?? '']);
      case 'recaptcha':
      default:
        return self::recaptcha('recap', ['sitekey' => $tpl['capt_site_key'] ?? '']);
    }
  }

  /** Classic htmlPps::$htmlType($name, $params) for the field types Classic offered */
  public static function htmlField($htmlType, $name, array $params): string
  {
    switch (is_string($htmlType) ? strtolower($htmlType) : '') {
      case 'text':
        return self::text($name, $params);
      case 'email':
        return self::email($name, $params);
      case 'password':
        return self::password($name, $params);
      case 'hidden':
        return self::hidden($name, $params);
      case 'textarea':
        return self::textarea($name, $params);
      case 'selectbox':
        return self::selectbox($name, $params);
      case 'checkbox':
        return self::checkbox($name, $params);
    }
    // Classic called any htmlPps method by this name (a fatal error for unknown ones); its admin offered only the above
    return '';
  }

  // ---- subscribe view (legacy/modules/subscribe/views/subscribe.php) ---------------------------------------------

  /** generateFormStart_<dest> of the view, then the destination's own module, then the common form */
  protected function destFormStart(array $popup, $subDest): string
  {
    // Classic found the view method by name, and PHP method names ignore case
    switch (strtolower((string) $subDest)) {
      case 'wordpress':
        return $this->formStartCommon($popup, 'wordpress');
      case 'mailchimp':
        return $this->formStartCommon($popup, 'mailchimp');
      case 'mailpoet':
        return $this->formStartCommon($popup, 'mailpoet');
      case 'newsletter':
        return $this->formStartCommon($popup, 'newsletter');
      case 'aweber':
        return '<form class="ppsSubscribeForm ppsSubscribeForm_aweber" method="post" action="https://www.aweber.com/scripts/addlead.pl">';
    }
    $res = apply_filters('ppsgen_classic_dest_form_start', null, $subDest, $popup);
    return $res !== null ? (string) $res : $this->formStartCommon($popup, $subDest);
  }

  /** generateFormEnd_<dest> of the view, then the destination's own module, then the common form end */
  protected function destFormEnd(array $popup, $subDest): string
  {
    switch (strtolower((string) $subDest)) {
      case 'wordpress':
      case 'mailchimp':
      case 'mailpoet':
      case 'newsletter':
        return $this->formEndCommon($popup);
      case 'aweber':
        return $this->aweberFormEnd($popup);
    }
    $res = apply_filters('ppsgen_classic_dest_form_end', null, $subDest, $popup);
    return $res !== null ? (string) $res : $this->formEndCommon($popup);
  }

  /** Classic generateFormEnd_aweber() */
  protected function aweberFormEnd(array $popup): string
  {
    $tpl = self::tpl($popup);
    $redirectUrl = !empty($tpl['sub_redirect_url']) ? $tpl['sub_redirect_url'] : false;
    if (!empty($redirectUrl)) {
      $redirectUrl = trim((string) $redirectUrl);
      if (strpos($redirectUrl, 'http') !== 0) {
        $redirectUrl = 'http://' . $redirectUrl;
      }
    }
    if (empty($redirectUrl)) {
      $redirectUrl = self::fullUrl();
    }
    $res = '';
    $res .= self::hidden('listname', ['value' => $tpl['sub_aweber_listname'] ?? null]);
    $res .= self::hidden('meta_message', ['value' => '1']);
    $res .= self::hidden('meta_required', ['value' => 'email']);
    $res .= self::hidden('redirect', ['value' => $redirectUrl]);
    if (!empty($tpl['sub_aweber_adtracking'])) {
      $res .= self::hidden('meta_adtracking', ['value' => $tpl['sub_aweber_adtracking']]);
    }
    $res .= '</form>';
    return $res;
  }

  /** Classic _generateFormStartCommon() */
  protected function formStartCommon(array $popup, $key = ''): string
  {
    // Classic PPS_SITE_URL
    $res = '<form class="ppsSubscribeForm' . (empty($key) ? '' : ' ppsSubscribeForm_' . $key) . '" action="' . get_bloginfo('wpurl') . '/' . '" method="post">';
    if (in_array($popup['original_id'] ?? null, [31])) {
      // For those templates - put message up to the form
      $res .= '<div class="ppsSubMsg"></div>';
    }
    return $res;
  }

  /** Classic _generateFormEndCommon() */
  protected function formEndCommon(array $popup): string
  {
    $id = $popup['id'] ?? null;
    $res = '';
    $res .= self::hidden('mod', ['value' => 'subscribe']);
    $res .= self::hidden('action', ['value' => 'subscribe']);
    $res .= self::hidden('id', ['value' => $id]);
    $res .= self::hidden('_wpnonce', ['value' => wp_create_nonce('subscribe-' . $id)]);
    if (!in_array($popup['original_id'] ?? null, [31])) {
      $res .= '<div class="ppsSubMsg"></div>';
    }
    $res .= '</form>';
    return $res;
  }

  /** Classic _addDuplicateRegSubmitBtns(): one submit button, copied into the registration / subscribe form */
  protected function addDuplicateRegSubmitBtns(array $popup, bool $forSubscribe = false, $isAlreadyLoggedIn = false): string
  {
    $tpl = self::tpl($popup);
    $pref = $forSubscribe ? 'sub' : 'reg';
    $formClass = $forSubscribe ? 'ppsSubscribeForm' : 'ppsRegForm';
    $btnLabel = '';
    if ($forSubscribe && isset($tpl['original_sub_label'])) {
      $btnLabel = $tpl['original_sub_label'];
    } elseif (!empty($tpl[$pref . '_btn_label'])) {
      $btnLabel = $tpl[$pref . '_btn_label'];
    }
    $shellId = $popup['view_html_id'] ?? '';
    return '<script type="text/javascript">' .
      'jQuery(function(){ ' .
      'var $originalBtns;' .
      'var needClone;' .
      ($isAlreadyLoggedIn
        ? '$originalBtns = jQuery("#' . $shellId . '").find(".ppsSubscribeShell input[type=submit]:not(.ppsPopupClose)");' . 'needClone = false;'
        : '$originalBtns = jQuery("#' .
          $shellId .
          '").find(".ppsLoginForm input[type=submit]:not(.ppsPopupClose)");' .
          'if(!$originalBtns || !$originalBtns.length) {' .
          '$originalBtns = jQuery("#' .
          $shellId .
          '").find(".ppsRegForm input[type=submit]:not(.ppsPopupClose)");' .
          '}' .
          'needClone = true;') .
      'var $btns = needClone ? $originalBtns.clone() : $originalBtns;' .
      (!empty($btnLabel) ? '$btns.attr("value", "' . $btnLabel . '");' : '') .
      'jQuery("#' .
      $shellId .
      '").find(".' .
      $formClass .
      '").append( $btns );' .
      ' });' .
      '</script>';
  }

  // ---- helpers ----------------------------------------------------------------------------------------------------

  protected static function tpl(array $popup): array
  {
    return isset($popup['params']['tpl']) && is_array($popup['params']['tpl']) ? $popup['params']['tpl'] : [];
  }

  /** Classic framePps::_()->getModule('login') (a Classic PRO module) */
  protected static function loginProvider()
  {
    $provider = apply_filters('ppsgen_classic_login_markup', null);
    return is_object($provider) ? $provider : null;
  }

  /** Classic uriPps::getFullUrl(); server values through sanitize_text_field() without wp_unslash(), as Classic read them */
  protected static function fullUrl(): string
  {
    $url = isset($_SERVER['HTTPS']) && !empty($_SERVER['HTTPS']) ? 'https://' : 'http://';
    return $url . self::serverVar('HTTP_HOST') . self::serverVar('REQUEST_URI');
  }

  protected static function serverVar(string $name): string
  {
    return isset($_SERVER[$name]) && is_scalar($_SERVER[$name]) ? sanitize_text_field($_SERVER[$name]) : '';
  }

  // ---- htmlPps (legacy/classes/html.php) --------------------------------------------------------------------------

  protected static function nameToClassId($name): string
  {
    return str_replace(['[', ']'], '', (string) $name);
  }

  protected static function input($name, array $params): string
  {
    $params['attrs'] = isset($params['attrs']) ? $params['attrs'] : '';
    $params['attrs'] .= self::dataToAttrs($params);
    if (!empty($params['required'])) {
      $params['attrs'] .= ' required '; // HTML5 "required" validation attr
    }
    // every value is escaped (a field label, a preset from a proxy header or the page address never adds attributes)
    if (!empty($params['placeholder'])) {
      $params['attrs'] .= ' placeholder="' . esc_attr((string) $params['placeholder']) . '"';
    }
    $params['value'] = isset($params['value']) ? $params['value'] : '';
    return '<input type="' . esc_attr((string) $params['type']) . '" name="' . esc_attr((string) $name) . '" value="' . esc_attr((string) $params['value']) . '" ' . $params['attrs'] . ' />';
  }

  protected static function dataToAttrs(array $params): string
  {
    $res = '';
    foreach ($params as $k => $v) {
      if (strpos((string) $k, 'data-') === 0 && preg_match('/^data-[a-z0-9_.:-]+$/i', (string) $k) && is_scalar($v)) {
        $res .= ' ' . $k . '="' . esc_attr((string) $v) . '"';
      }
    }
    return $res;
  }

  protected static function text($name, array $params): string
  {
    $params['type'] = 'text';
    return self::input($name, $params);
  }

  protected static function email($name, array $params): string
  {
    $params['type'] = 'email';
    return self::input($name, $params);
  }

  protected static function password($name, array $params): string
  {
    $params['type'] = 'password';
    return self::input($name, $params);
  }

  protected static function hidden($name, array $params): string
  {
    $params['type'] = 'hidden';
    return self::input($name, $params);
  }

  protected static function checkbox($name, array $params): string
  {
    $params['type'] = 'checkbox';
    if (!empty($params['checked'])) {
      $params['checked'] = 'checked';
    }
    if (!isset($params['value'])) {
      $params['value'] = 1;
    }
    if (!isset($params['attrs'])) {
      $params['attrs'] = '';
    }
    $params['attrs'] .= ' ' . (isset($params['checked']) ? $params['checked'] : '');
    return self::input($name, $params);
  }

  protected static function textarea($name, array $params): string
  {
    $params['rows'] = isset($params['rows']) ? $params['rows'] : 3;
    $params['cols'] = isset($params['cols']) ? $params['cols'] : 50;
    $params['attrs'] = isset($params['attrs']) ? $params['attrs'] : '';
    if (isset($params['placeholder'])) {
      $params['attrs'] .= ' placeholder="' . esc_attr((string) $params['placeholder']) . '"';
    }
    if (isset($params['required'])) {
      $params['attrs'] .= ' required ';
    }
    return '<textarea name="' . esc_attr((string) $name) . '" ' . $params['attrs'] . ' rows="' . (int) $params['rows'] . '" cols="' . (int) $params['cols'] . '">' . esc_textarea(isset($params['value']) ? (string) $params['value'] : '') . '</textarea>';
  }

  /** Classic htmlPps::selectbox(): no required / placeholder on a select */
  protected static function selectbox($name, array $params): string
  {
    $out = '';
    $params['attrs'] = isset($params['attrs']) ? $params['attrs'] : '';
    $params['attrs'] .= self::dataToAttrs($params);
    $out .= '<select name="' . esc_attr((string) $name) . '" ' . $params['attrs'] . '>';
    if (!empty($params['options']) && is_array($params['options'])) {
      foreach ($params['options'] as $k => $v) {
        $selected = isset($params['value']) && $k == $params['value'] ? 'selected="true"' : '';
        $out .= '<option value="' . esc_attr((string) $k) . '" ' . $selected . '>' . esc_html((string) $v) . '</option>';
      }
    }
    $out .= '</select>';
    return $out;
  }

  protected static function recaptcha($name, array $params): string
  {
    $params['attrs'] = isset($params['attrs']) ? $params['attrs'] : '';
    $params['attrs'] .= ' data-sitekey="' . esc_attr(isset($params['sitekey']) ? $params['sitekey'] : '') . '"';
    if (!empty($params['theme'])) {
      $params['attrs'] .= ' data-theme="' . esc_attr($params['theme']) . '"';
    }
    if (!empty($params['size'])) {
      $params['attrs'] .= ' data-size="' . esc_attr($params['size']) . '"';
    }
    return '<div class="g-recaptcha ' . self::nameToClassId($name) . '" ' . $params['attrs'] . '></div>';
  }

  protected static function hcaptcha($name, array $params): string
  {
    $params['attrs'] = isset($params['attrs']) ? $params['attrs'] : '';
    $params['attrs'] .= ' data-sitekey="' . esc_attr(isset($params['sitekey']) ? $params['sitekey'] : '') . '"';
    return '<div class="h-captcha ' . self::nameToClassId($name) . '" ' . $params['attrs'] . '></div>';
  }

  protected static function turnstile($name, array $params): string
  {
    $params['attrs'] = isset($params['attrs']) ? $params['attrs'] : '';
    $params['attrs'] .= ' data-sitekey="' . esc_attr(isset($params['sitekey']) ? $params['sitekey'] : '') . '"';
    return '<div class="cf-turnstile ' . self::nameToClassId($name) . '" ' . $params['attrs'] . '></div>';
  }

  protected static function recaptchaV3($name, array $params): string
  {
    $params['attrs'] = isset($params['attrs']) ? $params['attrs'] : '';
    $sitekey = isset($params['sitekey']) ? $params['sitekey'] : '';
    $params['attrs'] .= ' data-sitekey="' . esc_attr($sitekey) . '"';
    $params['attrs'] .= ' data-action="' . esc_attr(isset($params['action']) ? $params['action'] : 'pps_form_submit') . '"';
    return '<div class="ppsRecaptchaV3 ' . self::nameToClassId($name) . '" ' . $params['attrs'] . '></div>' . self::hidden('recapv3-response', ['attrs' => 'class="ppsRecaptchaV3Value"']);
  }
}
