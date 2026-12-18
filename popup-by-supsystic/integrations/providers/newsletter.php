<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The Newsletter plugin by Stefano Lissa on this site. NewsletterSubscription::subscribe2() with the lists, profile
 * fields and opt-in mode; without double_optin the plugin's own opt-in setting applies.
 */
class PpsgenListProviderNewsletter extends PpsgenListProvider
{
  public function key(): string
  {
    return 'newsletter';
  }

  public function label(): string
  {
    return 'Newsletter (The Newsletter Plugin)';
  }

  public function description(): string
  {
    return __('Subscribers and lists of the Newsletter plugin on this site.', 'popup-by-supsystic');
  }

  public function supports(): array
  {
    return ['lists' => true, 'groups' => false, 'tags' => false, 'fields' => true, 'double_optin' => 'setting'];
  }

  /** NewsletterSubscription instance, or null */
  protected function engine()
  {
    $engine = apply_filters('ppsgen_list_newsletter_api', null);
    if (is_object($engine)) {
      return $engine;
    }
    if (class_exists('NewsletterSubscription') && method_exists('NewsletterSubscription', 'instance')) {
      return NewsletterSubscription::instance();
    }
    return null;
  }

  /** The Newsletter main object (lists, fields) */
  protected function main()
  {
    $engine = $this->engine();
    if ($engine && method_exists($engine, 'get_lists')) {
      return $engine;
    }
    return class_exists('Newsletter') && method_exists('Newsletter', 'instance') ? Newsletter::instance() : null;
  }

  public function unavailableReason(): string
  {
    return $this->engine() ? '' : __('The Newsletter plugin is not active on this site.', 'popup-by-supsystic');
  }

  public function test(array $creds): array
  {
    return $this->engine() ? $this->success('connected', ['account' => 'Newsletter']) : $this->failure($this->unavailableReason(), 'unavailable');
  }

  public function lists(array $creds): array
  {
    $main = $this->main();
    if (!$main || !method_exists($main, 'get_lists')) {
      $this->lastError = $this->unavailableReason();
      return [];
    }
    $out = [];
    foreach ((array) $main->get_lists() as $list) {
      $list = (array) $list;
      if (isset($list['id'])) {
        $out[(string) $list['id']] = isset($list['name']) && $list['name'] !== '' ? (string) $list['name'] : (string) $list['id'];
      }
    }
    return $out;
  }

  public function fields(array $creds, string $listId = ''): array
  {
    $main = $this->main();
    if (!$main || !method_exists($main, 'get_customfields')) {
      return [];
    }
    $out = [];
    foreach ((array) $main->get_customfields() as $field) {
      $field = (array) $field;
      if (isset($field['id'])) {
        $out['profile_' . $field['id']] = (string) ($field['name'] ?? $field['id']);
      }
    }
    return $out;
  }

  public function subscribe(array $creds, array $contact, array $options): array
  {
    $engine = $this->engine();
    if (!$engine) {
      return $this->failure($this->unavailableReason(), 'unavailable');
    }
    if (!method_exists($engine, 'get_default_subscription') || !method_exists($engine, 'subscribe2')) {
      return $this->failure(__('Newsletter: this version of the plugin is too old; please update it.', 'popup-by-supsystic'));
    }
    $subscription = $engine->get_default_subscription();
    if (!is_object($subscription) || !isset($subscription->data) || !is_object($subscription->data)) {
      return $this->failure(__('Newsletter: the plugin did not prepare a subscription.', 'popup-by-supsystic'));
    }
    $data = $subscription->data;
    $data->email = $contact['email'];
    if ($contact['first_name'] !== '') {
      $data->name = $contact['first_name'];
    }
    if ($contact['last_name'] !== '') {
      $data->surname = $contact['last_name'];
    }
    if ($contact['ip'] !== '') {
      $data->ip = $contact['ip'];
    }
    $lists = isset($data->lists) && is_array($data->lists) ? $data->lists : [];
    foreach ($options['lists'] as $id) {
      $lists[(string) (int) $id] = 1;
    }
    $data->lists = $lists;
    $profiles = isset($data->profiles) && is_array($data->profiles) ? $data->profiles : [];
    foreach ($this->mapFields($contact['fields'], $options) as $key => $value) {
      if (preg_match('/^(?:profile_)?(\d+)$/', (string) $key, $m)) {
        $profiles[$m[1]] = $value;
      }
    }
    $data->profiles = $profiles;
    if ($options['double_optin'] !== null) {
      $subscription->optin = $options['double_optin'] ? 'double' : 'single';
    }
    $subscription->send_emails = true;
    $user = $engine->subscribe2($subscription);
    if (is_wp_error($user)) {
      $code = (string) $user->get_error_code();
      if (in_array($code, ['exists', 'unsubscribed'], true)) {
        return $this->success('exists');
      }
      $message = (string) $user->get_error_message();
      return $this->failure('Newsletter: ' . ($message !== '' ? $message : $code));
    }
    if (!$user) {
      return $this->failure(__('Newsletter: the subscriber was not added.', 'popup-by-supsystic'));
    }
    $status = is_object($user) && isset($user->status) ? (string) $user->status : '';
    return $this->success($status === 'S' ? 'pending' : 'subscribed');
  }

  public static function fromClassic(array $tpl): array
  {
    return ['creds' => [], 'options' => ['lists' => self::classicList($tpl, 'sub_newsletter_list')]];
  }
}
