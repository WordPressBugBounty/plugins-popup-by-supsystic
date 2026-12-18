<?php

if (!defined('ABSPATH')) {
  exit();
}

class ContactFieldValidatorPpsgen
{
  // the anti-spam result of this request: [ok, message] (one check per send)
  protected $captchaResult = null;

  protected $errors = [];
  protected $_frame;

  public function __construct(FramePpsgen $frame, string $token)
  {
    if ($token !== $frame->getInternalToken()) {
      throw new \Exception('Direct instantiation not allowed');
    }
    $this->_frame = $frame;
  }

  public function getFrame(): FramePpsgen
  {
    return $this->_frame;
  }

  public function validate(array $fields)
  {
    $this->errors = [];
    $contactModule = $this->getFrame()->getModule('contact');
    $contactFieldSubMod = $contactModule->getSubmod('contact_field');
    $contactFieldSubModModel = $contactFieldSubMod->getModel();
    foreach ($fields as $slug => $fieldVal) {
      $slug = preg_replace('/[^a-zA-Z0-9_]/', '', $slug);
      $fieldObj = $contactFieldSubModModel->getContactFieldBySlug($slug);
      if (!empty($fieldObj)) {
        $value = $fieldVal ?? null;
        $type = $fieldObj['field_type'];
        $settings = $contactFieldSubModModel->_prepareValueFromStore($fieldObj['settings'], 'json') ?? [];
        $options = ppsgen_field_options($contactFieldSubModModel->_prepareValueFromStore($fieldObj['options'], 'json') ?? []);
        unset($fieldObj);
        // CES 2.3.0: a contact with a phone may have no email
        if ($slug === 'email' && is_array($settings) && class_exists('ContactModelPpsgen') && ContactModelPpsgen::normalizePhone($fields['phone'] ?? '') !== '') {
          $settings['required'] = '0';
        }
        $this->validateField($slug, $type, $value, $settings, $options);
      } else {
        $this->errors[$slug] = esc_html__('Specific name field can not be found in system', 'popup-by-supsystic');
      }
    }
    return empty($this->errors);
  }

  public function validateFrontend(array $fields, $form_id)
  {
    $this->errors = [];
    $this->captchaResult = null;
    $contactModule = $this->getFrame()->getModule('contact');
    $contactFieldSubMod = $contactModule->getSubmod('contact_field');
    $contactFieldSubModModel = $contactFieldSubMod->getModel();
    $formFields = $this->getFrame()->getModule('form')->getModel()->getFormFields($form_id, 'merge');
    $clearedFields = [];
    $clHidden = $this->conditionalLogicHidden($form_id, $fields, (array) $formFields);
    foreach ($formFields as $key => $formField) {
      $fieldExistInData = false;
      $formFieldSettings = !empty($formField['settings']) ? $formField['settings'] : [];
      // A field the form's Conditional Logic hides from this visitor is not required (they could not fill it in)
      $formFieldKey = (string) ($formField['fkey'] ?? ($formFieldSettings['field_key'] ?? ''));
      if ($formFieldKey !== '' && isset($clHidden[$formFieldKey]) && is_array($formFieldSettings)) {
        $formFieldSettings['required'] = '0';
        $formField['settings']['required'] = '0';
      }
      $formFieldOptions = !empty($formField['options']) ? ppsgen_field_options($formField['options']) : [];
      $formFieldSlug = !empty($formFieldSettings['field_slug']) ? $formFieldSettings['field_slug'] : '';
      $formFieldType = !empty($formFieldSettings['field_type']) ? $formFieldSettings['field_type'] : '';
      if ($formFieldType == 'captcha') {
        $this->validateCaptcha();
        continue;
      }
      $fieldDataVal = '';
      if (!empty($formFieldSlug) && isset($fields[$formFieldSlug])) {
        $fieldExistInData = true;
        $fieldDataVal = $fields[$formFieldSlug];
      }
      if (!$fieldExistInData) {
        if (!empty($formField['settings']['required'])) {
          $this->errors[$formFieldSlug] = esc_html__('This field is required.', 'popup-by-supsystic'); //Specific name field can not be found in your data.
          continue;
        }
        $clearedFields[$formFieldSlug] = '';
      }
      // CES 2.3.0: a number typed without the mask's format (no input mask ran, e.g. in a popup) is written in it
      $fieldDataVal = $this->fitToInputMask((string) ($formFieldSettings['mask'] ?? ''), $fieldDataVal);
      $res = $this->validateField($formFieldSlug, $formFieldType, $fieldDataVal, $formFieldSettings, $formFieldOptions);
      if ($res) {
        $clearedFields[$formFieldSlug] = $fieldDataVal;
      }
    }
    if (empty($this->errors)) {
      return $clearedFields;
    }
    return false;
  }

  /** Field keys hidden by the form's Conditional Logic for these posted values (set: key => true). */
  protected function conditionalLogicHidden($form_id, array $fields, array $formFields): array
  {
    $form = $this->getFrame()->getModule('form');
    $cl = $form && method_exists($form, 'getSubmod') ? $form->getSubmod('conditional_logic') : null;
    if (!$cl || !method_exists($cl->getModel(), 'hiddenFieldKeys')) {
      return [];
    }
    $map = [];
    foreach ($formFields as $f) {
      $settings = is_array($f['settings'] ?? null) ? $f['settings'] : [];
      $fkey = (string) ($f['fkey'] ?? ($settings['field_key'] ?? ''));
      if ($fkey !== '') {
        $map[$fkey] = (string) ($settings['field_slug'] ?? '');
      }
    }
    $request = $this->getFrame()->core('request');
    $url = (string) $request->getVar('ppsgen_cl_url', 'post');
    if ($url === '') {
      $url = (string) $request->getServerVar('HTTP_REFERER');
    }
    $keys = $cl->getModel()->hiddenFieldKeys((int) $form_id, $fields, $map, esc_url_raw($url));
    return array_fill_keys(array_map('strval', $keys), true);
  }

  protected function validateField(string $name, string $type, $value, $settings = [], $options = [])
  {
    $label = !empty($settings['label']) ? $settings['label'] : $name;
    if (!empty($settings['required']) && $this->isEmptyValue($value)) {
      $this->errors[$name] = esc_html__('This field is required.', 'popup-by-supsystic');
      return false;
    }

    if (in_array($type, ['text', 'textarea', 'email', 'phone'])) {
      if (is_string($value) && $value !== null && $value !== '') {
        $len = mb_strlen($value);
        if (!empty($settings['min_length']) && $len < (int) $settings['min_length']) {
          // translators: %d - Minimum length in characters
          $this->errors[$name] = sprintf(esc_html__('Minimum length is %d characters.', 'popup-by-supsystic'), $settings['min_length']);
          return false;
        }
        if (!empty($settings['max_length']) && $len > (int) $settings['max_length']) {
          // translators: %d - Maximum length in characters
          $this->errors[$name] = sprintf(esc_html__('Maximum length is %d characters.', 'popup-by-supsystic'), $settings['max_length']);
          return false;
        }
      }
    }

    if ($type === 'date' && is_string($value) && $value !== '') {
      $date = DateTime::createFromFormat('Y-m-d', $value);
      if (!$date || $date->format('Y-m-d') !== $value) {
        $this->errors[$name] = esc_html__('Please enter a valid date.', 'popup-by-supsystic');
        return false;
      }
    }
    if (in_array($type, ['range', 'rating'], true) && $value !== null && $value !== '' && !is_numeric($value)) {
      $this->errors[$name] = esc_html__('This field must be a number.', 'popup-by-supsystic');
      return false;
    }

    if ($type === 'number' && $value !== null && $value !== '') {
      if (!is_numeric($value)) {
        $this->errors[$name] = esc_html__('This field must be a number.', 'popup-by-supsystic');
        return false;
      }
      if (isset($settings['min']) && $value < $settings['min']) {
        // translators: %s - Minimum allowed value in numeric
        $this->errors[$name] = sprintf(esc_html__('Minimum allowed value is %s.', 'popup-by-supsystic'), $settings['min']);
        return false;
      }
      if (isset($settings['max']) && $value > $settings['max']) {
        // translators: %s - Maximum allowed value in numeric
        $this->errors[$name] = sprintf(esc_html__('Maximum allowed value is %s.', 'popup-by-supsystic'), $settings['max']);
        return false;
      }
    }

    if ($type === 'email' && !empty($value)) {
      if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
        $this->errors[$name] = esc_html__('Invalid email address format.', 'popup-by-supsystic');
        return false;
      }
    }

    if (in_array($type, ['password', 'text', 'textarea'])) {
      if (!empty($settings['pattern']) && !empty($value)) {
        // The field editor stores "\" as "@@BL@@" (quotes too): decode like the HTML pattern attribute does,
        // then escape only the "/" delimiters that are not escaped yet
        $rule = $this->getFrame()->core('helper')->backslashDecode((string) $settings['pattern']);
        $pattern = '/' . preg_replace('~(?<!\\\\)((?:\\\\\\\\)*)/~', '$1\\/', $rule) . '/u';
        if (!preg_match($pattern, $value)) {
          // translators: %s - The field has an invalid format
          $this->errors[$name] = sprintf(esc_html__('The field "%s" has an invalid format.', 'popup-by-supsystic'), $label);
          return false;
        }
      }
    }

    if (!empty($settings['mask']) && !$this->validateByInputMask($settings['mask'], (string) $value) && $value !== null && $value !== '') {
      // translators: %s - Field does not match mask format
      $this->errors[$name] = sprintf(esc_html__('Field "%s" does not match mask format.', 'popup-by-supsystic'), $label);
      return false;
    }

    if (in_array($type, ['checkbox', 'radio', 'select'], true)) {
      $filteredOptions = array_filter($options, function ($opt) {
        return empty($opt['remove']) || $opt['remove'] === '0';
      });

      $allowedValues = array_column($filteredOptions, 'value');
      $isMultiple = !empty($settings['multiple_select']);
      if ($type == 'checkbox') {
        $isMultiple = true;
      }
      $selected = is_array($value) ? $value : (array) $value;

      foreach ($selected as $selectedValue) {
        if (empty($selectedValue)) {
          continue;
        }
        if (!in_array($selectedValue, $allowedValues, true)) {
          $this->errors[$name] = esc_html__('Selected value is not allowed.', 'popup-by-supsystic');
          return false;
        }
      }

      if (!$isMultiple && count($selected) > 1) {
        $this->errors[$name] = esc_html__('Multiple selections are not allowed for this field.', 'popup-by-supsystic');
        return false;
      }
    }

    return true;
  }

  protected function validateCaptcha()
  {
    // A form with two Captcha fields is checked once: a provider's token (and an ALTCHA answer) works only once
    if ($this->captchaResult !== null) {
      if (!$this->captchaResult[0]) {
        $this->errors['captcha'] = $this->captchaResult[1];
      }
      return $this->captchaResult[0];
    }
    $this->captchaResult = [true, ''];
    // CES 2.3.0: one check for every provider (core/Captcha.php); a provider without keys draws nothing and checks nothing
    $s = CesCaptchaPpsgen::settings();
    if ($s['type'] === 'none' || !CesCaptchaPpsgen::ready($s)) {
      return true;
    }
    $request = $this->getFrame()->core('request');
    $post = [];
    foreach (['hnp', 'altcha', 'g-recaptcha-response', 'cf-turnstile-response', 'h-captcha-response'] as $k) {
      $v = $request->getVar($k, 'post');
      $post[$k] = is_string($v) ? $v : '';
    }
    $res = CesCaptchaPpsgen::verify($s, $post, (string) $request->getServerVar('REMOTE_ADDR'));
    $this->captchaResult = [!empty($res[0]), (string) ($res[1] ?? '')];
    if (empty($res[0])) {
      $this->errors['captcha'] = $res[1];
      return false;
    }
    return true;
  }

  // Before CES 2.3.0 (kept for anything that calls it)
  protected function validateCaptchaLegacy()
  {
    $formModule = $this->getFrame()->getModule('form');
    $formModel = $formModule->getModel();
    $recaptchaType = $formModel->getOption('bot_protection', 'options', 0, 'form');
    if ($recaptchaType == 'google_recaptcha_v2') {
      $skey = $formModel->getOption('google_recaptchav2_secret', 'options', 0, 'form');
    }
    if ($recaptchaType == 'google_recaptcha_v2_hidden') {
      $skey = $formModel->getOption('google_recaptchav2_hidden_secret', 'options', 0, 'form');
    }
    if ($recaptchaType == 'honeypot') {
      $honeypot = $this->getFrame()->core('request')->getVar('hnp', 'post');
      if (!empty($honeypot)) {
        $this->errors['captcha'] = esc_html__('Bot is detected.', 'popup-by-supsystic');
        return false;
      }
      return true;
    }
    if (in_array($recaptchaType, ['google_recaptcha_v2', 'google_recaptcha_v2_hidden'])) {
      return $this->verifyGrecaptchaV2($skey);
    }
    return false;
  }

  protected function verifyGrecaptchaV2(string $secretKey = ''): bool
  {
    $captcha = $this->getFrame()->core('request')->getVar('g-recaptcha-response', 'post');
    $captcha = !empty($captcha) ? $captcha : '';
    if (empty($captcha)) {
      $this->errors['captcha'] = esc_html__('Captcha is required.', 'popup-by-supsystic');
      return false;
    }
    $verifyUrl = 'https://www.google.com/recaptcha/api/siteverify';
    $response = wp_remote_post($verifyUrl, [
      'body' => [
        'secret' => $secretKey,
        'response' => $captcha,
        'remoteip' => $this->getFrame()->core('request')->getServerVar('REMOTE_ADDR'),
      ],
    ]);
    if (is_wp_error($response)) {
      return false;
    }
    $responseBody = json_decode(wp_remote_retrieve_body($response), true);
    if (!empty($responseBody['success']) && $responseBody['success'] === true) {
      return true;
    } else {
      $this->errors['captcha'] = esc_html__('Captcha error.', 'popup-by-supsystic');
      return false;
    }
  }

  /**
   * CES 2.3.0: a value whose digits fill the mask's digit slots ("9"), with or without the mask's own digits (the
   * "+42" of "+42(099)999-99-99"), comes back written in the mask; anything else comes back as it was (and the mask
   * check rejects it as before). Only for digit masks and values made of digits and phone punctuation.
   */
  protected function fitToInputMask(string $mask, $value)
  {
    if ($mask === '' || !is_scalar($value)) {
      return $value;
    }
    $raw = trim((string) $value);
    if ($raw === '' || strpos($mask, '9') === false || preg_match('/[^0-9+\s().\-]/', $raw) || $this->validateByInputMask($mask, $raw)) {
      return $value;
    }
    $chars = preg_split('//u', $mask, -1, PREG_SPLIT_NO_EMPTY);
    foreach ($chars as $ch) {
      if (preg_match('/^[aAlcCku*&#]$/', $ch)) {
        return $value;
      }
    }
    $digits = preg_replace('/\D+/', '', $raw);
    $slots = count(array_filter($chars, static function ($c) {
      return $c === '9';
    }));
    $literals = implode('', array_filter($chars, static function ($c) {
      return ctype_digit($c) && $c !== '9';
    }));
    foreach ([false, true] as $withLiterals) {
      if (strlen($digits) !== $slots + ($withLiterals ? strlen($literals) : 0)) {
        continue;
      }
      $i = 0;
      $out = '';
      foreach ($chars as $c) {
        if ($c === '9') {
          $out .= $digits[$i++];
        } elseif ($withLiterals && ctype_digit($c)) {
          if ($digits[$i] !== $c) {
            continue 2;
          }
          $out .= $c;
          $i++;
        } else {
          $out .= $c;
        }
      }
      if ($i === strlen($digits) && $this->validateByInputMask($mask, $out)) {
        return $out;
      }
    }
    return $value;
  }

  protected function validateByInputMask(string $mask, string $value): bool
  {
    $map = [
      '9' => '[0-9]',
      'a' => '[a-zA-Z]',
      'A' => '[A-Z]',
      'l' => '[a-z]',
      'c' => '[а-яё]',
      'C' => '[А-ЯЁ]',
      'k' => '[А-Яа-яЁё]',
      'u' => '\p{L}',
      '*' => '[a-zA-ZА-Яа-яЁё0-9]',
      '&' => '[A-ZА-ЯЁ0-9]',
      '#' => '[\p{L}\d!@#$%^&*()\-_=+,.<>?]',
    ];
    $regex = '';
    $len = mb_strlen($mask);
    for ($i = 0; $i < $len; $i++) {
      $char = mb_substr($mask, $i, 1);
      $regex .= $map[$char] ?? preg_quote($char, '/');
    }
    $pattern = '/^' . $regex . '$/u';
    return (bool) preg_match($pattern, $value);
  }

  protected function isEmptyValue($value): bool
  {
    if (is_array($value)) {
      return count($value) === 0 || !array_filter($value, function ($v) {
        return $v !== '0';
      });
    }
    return $value === null || $value === '';
  }

  public function getErrors(): array
  {
    return $this->errors;
  }

  public function hasErrors(): bool
  {
    return !empty($this->errors);
  }
}
