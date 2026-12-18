<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The subscribe form of a popup migrated to the CES design (native.php) sends the subscriber to the popup's newsletter
 * service with the Classic subscribe code (subscribe.php subscribeProvider(): the same credentials, lists, double
 * opt-in, merge fields, groups through apply_filters('ppsgen_list_subscribe', …)). CES saves the contact itself.
 * Loaded after subscribe.php.
 */
class ClassicLayoutNativeSubscribePpsgen extends ClassicLayoutSubscribePpsgen
{
  /**
   * @param array $list   the destination kept with the form: dest, tpl (the Classic sub_* settings), popup_id, classic_id
   * @param array $fields the CES form submission (field slug => value)
   * @return array ['ok' => bool, 'message' => string, 'field' => string, 'already' => bool]
   */
  public function send(array $list, array $fields): array
  {
    $dest = (string) ($list['dest'] ?? '');
    $tpl = is_array($list['tpl'] ?? null) ? $list['tpl'] : [];
    $email = trim((string) ($fields['email'] ?? ''));
    $name = trim(trim((string) ($fields['first_name'] ?? '')) . ' ' . trim((string) ($fields['last_name'] ?? '')));
    // The submission as the Classic form named it (name / email + the Classic field keys the CES form has)
    $clean = ['email' => sanitize_email($email), 'name' => sanitize_text_field($name)];
    foreach ((array) ($tpl['sub_fields'] ?? []) as $key => $f) {
      if (!in_array($key, ['name', 'email'], true) && isset($fields[$key]) && is_scalar($fields[$key])) {
        $clean[$key] = sanitize_text_field((string) $fields[$key]);
      }
    }
    $this->clean = $clean;
    $this->errors = [];
    $popup = [
      'id' => (int) ($list['classic_id'] ?? 0),
      'ces_id' => (int) ($list['popup_id'] ?? 0),
      'label' => '',
      'original_id' => 0,
      'params' => ['tpl' => $tpl],
    ];
    $ok = $this->subscribeProvider($dest, self::prepareHtmlIn($clean), $popup, false);
    if (!$ok && $this->serviceFailed) {
      // The service could not take the subscriber (see $serviceFailed): the CES form keeps the contact all the same
      $ok = true;
    }
    $message = '';
    $field = '';
    if (!$ok) {
      foreach ($this->errors as $key => $error) {
        $message = is_array($error) ? implode(' ', array_map('strval', $error)) : (string) $error;
        $field = is_string($key) ? $key : '';
        break;
      }
    }
    return ['ok' => (bool) $ok, 'message' => $message !== '' ? $message : __('Something goes wrong', 'popup-by-supsystic'), 'field' => $field !== '' ? $field : 'email', 'already' => $this->alreadySubscribedSuccess];
  }
}
