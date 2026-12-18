<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * MailPoet on this site (PHP API v1). addSubscriber; when the subscriber exists (API error 12) the data is updated
 * and the lists added. Double opt-in follows MailPoet's own sign-up confirmation setting unless the caller says.
 */
class PpsgenListProviderMailpoet extends PpsgenListProvider
{
  public function key(): string
  {
    return 'mailpoet';
  }

  public function label(): string
  {
    return 'MailPoet';
  }

  public function description(): string
  {
    return __('Subscribers and lists of the MailPoet plugin on this site.', 'popup-by-supsystic');
  }

  public function supports(): array
  {
    return ['lists' => true, 'groups' => false, 'tags' => true, 'fields' => true, 'double_optin' => 'setting'];
  }

  /** MailPoet API v1 object, or null when MailPoet is not active */
  protected function api()
  {
    $api = apply_filters('ppsgen_list_mailpoet_api', null);
    if (is_object($api)) {
      return $api;
    }
    if (class_exists('\MailPoet\API\API')) {
      try {
        return \MailPoet\API\API::MP('v1');
      } catch (\Throwable $e) {
        $this->lastError = 'MailPoet: ' . $e->getMessage();
      }
    }
    return null;
  }

  public function unavailableReason(): string
  {
    return $this->api() ? '' : __('The MailPoet plugin is not active on this site.', 'popup-by-supsystic');
  }

  public function test(array $creds): array
  {
    $api = $this->api();
    if (!$api) {
      return $this->failure($this->unavailableReason(), 'unavailable');
    }
    return $this->success('connected', ['account' => 'MailPoet' . (defined('MAILPOET_VERSION') ? ' ' . MAILPOET_VERSION : '')]);
  }

  public function lists(array $creds): array
  {
    $api = $this->api();
    if (!$api) {
      $this->lastError = $this->unavailableReason();
      return [];
    }
    try {
      return self::pairs((array) $api->getLists(), ['id'], ['name']);
    } catch (\Throwable $e) {
      $this->lastError = 'MailPoet: ' . $e->getMessage();
      return [];
    }
  }

  public function fields(array $creds, string $listId = ''): array
  {
    $api = $this->api();
    if (!$api || !method_exists($api, 'getSubscriberFields')) {
      return [];
    }
    try {
      return self::pairs((array) $api->getSubscriberFields(), ['id'], ['name']);
    } catch (\Throwable $e) {
      $this->lastError = 'MailPoet: ' . $e->getMessage();
      return [];
    }
  }

  public function subscribe(array $creds, array $contact, array $options): array
  {
    $api = $this->api();
    if (!$api) {
      return $this->failure($this->unavailableReason(), 'unavailable');
    }
    $data = ['email' => $contact['email']];
    if ($contact['first_name'] !== '') {
      $data['first_name'] = $contact['first_name'];
    }
    if ($contact['last_name'] !== '') {
      $data['last_name'] = $contact['last_name'];
    }
    foreach ($this->mapFields($contact['fields'], $options) as $key => $value) {
      // MailPoet custom fields are cf_<id>; Classic Popup prefixed every extra field the same way
      $key = (string) $key;
      $data[strpos($key, 'cf_') === 0 ? $key : 'cf_' . $key] = $value;
    }
    $tags = array_values(array_unique(array_merge($contact['tags'], $options['tags'])));
    if ($tags) {
      $data['tags'] = $tags;
    }
    $mpOptions = [];
    if ($options['double_optin'] !== null) {
      $mpOptions['send_confirmation_email'] = (bool) $options['double_optin'];
    }
    $lists = $options['lists'];
    try {
      $subscriber = $api->addSubscriber($data, $lists, $mpOptions);
      return $this->success(self::statusOf($subscriber, 'subscribed'));
    } catch (\Throwable $e) {
      if ((int) $e->getCode() !== 12 && stripos($e->getMessage(), 'already exists') === false) {
        return $this->failure('MailPoet: ' . $e->getMessage());
      }
    }
    // Already a subscriber
    if (!$options['update_existing']) {
      return $this->success('exists');
    }
    try {
      $existing = $api->getSubscriber($contact['email']);
      $id = is_array($existing) && !empty($existing['id']) ? $existing['id'] : $contact['email'];
      if (is_array($existing) && isset($existing['status']) && in_array($existing['status'], ['unsubscribed', 'bounced'], true)) {
        return $this->success('exists');
      }
      $update = $data;
      unset($update['email']);
      if ($update && method_exists($api, 'updateSubscriber')) {
        $api->updateSubscriber($id, $update);
      }
      if ($lists) {
        $existing = $api->subscribeToLists($id, $lists, $mpOptions);
      }
      return $this->success(self::statusOf($existing, 'updated') === 'pending' ? 'pending' : 'updated');
    } catch (\Throwable $e) {
      return $this->failure('MailPoet: ' . $e->getMessage());
    }
  }

  private static function statusOf($subscriber, string $default): string
  {
    $status = is_array($subscriber) && isset($subscriber['status']) ? (string) $subscriber['status'] : '';
    return $status === 'unconfirmed' ? 'pending' : $default;
  }

  public static function fromClassic(array $tpl): array
  {
    return ['creds' => [], 'options' => ['lists' => self::classicList($tpl, 'sub_mailpoet_list')]];
  }
}
