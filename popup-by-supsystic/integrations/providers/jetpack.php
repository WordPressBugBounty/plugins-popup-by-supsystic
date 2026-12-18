<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Jetpack Subscriptions (WordPress.com followers of this site). Email only, one list, WordPress.com always sends the
 * confirmation. Jetpack_Subscriptions::init()->subscribe() is internal to Jetpack, so every answer shape is checked.
 */
class PpsgenListProviderJetpack extends PpsgenListProvider
{
  public function key(): string
  {
    return 'jetpack';
  }

  public function label(): string
  {
    return 'Jetpack Subscriptions';
  }

  public function description(): string
  {
    return __('Followers of this site through Jetpack (email only, WordPress.com sends the confirmation).', 'popup-by-supsystic');
  }

  public function supports(): array
  {
    return ['lists' => false, 'groups' => false, 'tags' => false, 'fields' => false, 'double_optin' => 'always'];
  }

  /** Jetpack_Subscriptions instance, or null */
  protected function subscriptions()
  {
    $obj = apply_filters('ppsgen_list_jetpack_subscriptions', null);
    if (is_object($obj)) {
      return $obj;
    }
    if (!class_exists('Jetpack_Subscriptions') || !method_exists('Jetpack_Subscriptions', 'init')) {
      return null;
    }
    if (class_exists('Jetpack') && method_exists('Jetpack', 'is_module_active') && !Jetpack::is_module_active('subscriptions')) {
      return null;
    }
    return Jetpack_Subscriptions::init();
  }

  public function unavailableReason(): string
  {
    if ($this->subscriptions()) {
      return '';
    }
    return class_exists('Jetpack_Subscriptions') || class_exists('Jetpack')
      ? __('Switch on the Subscriptions module in Jetpack first.', 'popup-by-supsystic')
      : __('The Jetpack plugin is not active on this site.', 'popup-by-supsystic');
  }

  public function test(array $creds): array
  {
    return $this->subscriptions() ? $this->success('connected', ['account' => 'Jetpack']) : $this->failure($this->unavailableReason(), 'unavailable');
  }

  public function subscribe(array $creds, array $contact, array $options): array
  {
    $js = $this->subscriptions();
    if (!$js || !method_exists($js, 'subscribe')) {
      return $this->failure($this->unavailableReason(), 'unavailable');
    }
    $server = [];
    foreach (['REMOTE_ADDR', 'HTTP_USER_AGENT', 'HTTP_REFERER', 'HTTP_ACCEPT_LANGUAGE', 'HTTP_HOST', 'REQUEST_URI'] as $key) {
      if (isset($_SERVER[$key]) && is_string($_SERVER[$key])) {
        $server[$key] = sanitize_text_field(wp_unslash($_SERVER[$key]));
      }
    }
    if ($contact['ip'] !== '') {
      $server['REMOTE_ADDR'] = $contact['ip'];
    }
    $answer = $js->subscribe($contact['email'], 0, false, ['source' => 'ces', 'comment_status' => '', 'server_data' => $server]);
    $first = is_array($answer) ? reset($answer) : $answer;
    if ($first === true) {
      return $this->success('pending');
    }
    if (is_object($first) && method_exists($first, 'get_error_code')) {
      $code = (string) $first->get_error_code();
      if ($code === 'active') {
        return $this->success('exists');
      }
      if ($code === 'pending') {
        return $this->success('pending');
      }
      $messages = [
        'invalid_email' => __('Not a valid email address.', 'popup-by-supsystic'),
        'disabled' => __('Subscriptions are switched off for this site.', 'popup-by-supsystic'),
        'not_subscribed' => __('WordPress.com could not subscribe this email.', 'popup-by-supsystic'),
      ];
      $message = isset($messages[$code]) ? $messages[$code] : (string) $first->get_error_message();
      return $this->failure('Jetpack: ' . ($message !== '' ? $message : $code));
    }
    if ($answer === null || $answer === false || $answer === [] || $first === false) {
      return $this->failure(__('Jetpack: empty answer from WordPress.com.', 'popup-by-supsystic'));
    }
    return $this->success('pending');
  }
}
