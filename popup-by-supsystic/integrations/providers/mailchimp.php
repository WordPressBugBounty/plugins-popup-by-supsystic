<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Mailchimp Marketing API 3.0. Upsert = PUT /lists/{list}/members/{md5(lowercase email)} with status_if_new, so an
 * existing member keeps their status: people who unsubscribed are never subscribed again. Groups = interests,
 * tags through POST /members/{hash}/tags, double opt-in = status_if_new "pending".
 */
class PpsgenListProviderMailchimp extends PpsgenListProvider
{
  public function key(): string
  {
    return 'mailchimp';
  }

  public function label(): string
  {
    return 'Mailchimp';
  }

  public function description(): string
  {
    return __('Adds or updates audience members, with groups, tags and double opt-in.', 'popup-by-supsystic');
  }

  public function authFields(): array
  {
    return [
      'api_key' => [
        'label' => __('API key', 'popup-by-supsystic'),
        'type' => 'password',
        'required' => true,
        'secret' => true,
        'placeholder' => '0123456789abcdef0123456789abcdef-us21',
        'help' => __('Mailchimp › Profile › Extras › API keys. The part after the dash (us21…) is your data centre.', 'popup-by-supsystic'),
      ],
    ];
  }

  public function supports(): array
  {
    return ['lists' => true, 'groups' => true, 'tags' => true, 'fields' => true, 'double_optin' => 'param'];
  }

  /** https://{dc}.api.mailchimp.com/3.0, dc from the key suffix; '' for a key without one */
  public function baseUrl(array $creds): string
  {
    $key = $this->cred($creds, 'api_key');
    $pos = strrpos($key, '-');
    $dc = $pos === false ? '' : strtolower(substr($key, $pos + 1));
    return preg_match('/^[a-z]+[0-9]+$/', $dc) ? 'https://' . $dc . '.api.mailchimp.com/3.0' : '';
  }

  private function keyProblem(array $creds): string
  {
    if ($this->cred($creds, 'api_key') === '') {
      return __('Mailchimp: please enter your API key.', 'popup-by-supsystic');
    }
    if ($this->baseUrl($creds) === '') {
      return __('Mailchimp: this does not look like an API key; it ends with your data centre, for example -us21.', 'popup-by-supsystic');
    }
    return '';
  }

  private function call(array $creds, string $method, string $path, array $args = []): array
  {
    $args['headers'] = (isset($args['headers']) ? $args['headers'] : []) + ['Authorization' => 'Basic ' . base64_encode('ces:' . $this->cred($creds, 'api_key'))];
    return $this->http($method, $this->baseUrl($creds) . $path, $args);
  }

  public function test(array $creds): array
  {
    $problem = $this->keyProblem($creds);
    if ($problem !== '') {
      return $this->failure($problem);
    }
    $res = $this->call($creds, 'GET', '/', ['query' => ['fields' => 'account_name,email']]);
    if ($res['code'] === 200 && is_array($res['json'])) {
      return $this->success('connected', ['account' => (string) ($res['json']['account_name'] ?? '')]);
    }
    return $this->failure($this->apiError($res), $this->statusForCode($res['code']));
  }

  public function lists(array $creds): array
  {
    $this->lastError = $this->keyProblem($creds);
    if ($this->lastError !== '') {
      return [];
    }
    $res = $this->call($creds, 'GET', '/lists', ['query' => ['count' => 1000, 'fields' => 'lists.id,lists.name']]);
    if ($res['code'] !== 200) {
      $this->lastError = $this->apiError($res);
      return [];
    }
    return self::pairs(self::items($res['json'], ['lists']), ['id'], ['name']);
  }

  public function fields(array $creds, string $listId = ''): array
  {
    if ($listId === '' || $this->keyProblem($creds) !== '') {
      return [];
    }
    $res = $this->call($creds, 'GET', '/lists/' . rawurlencode($listId) . '/merge-fields', ['query' => ['count' => 100, 'fields' => 'merge_fields.tag,merge_fields.name']]);
    if ($res['code'] !== 200) {
      $this->lastError = $this->apiError($res);
      return [];
    }
    return self::pairs(self::items($res['json'], ['merge_fields']), ['tag'], ['name']);
  }

  /** ["listId:interestId" => "Category – Interest"] */
  public function groups(array $creds, string $listId = ''): array
  {
    if ($listId === '' || $this->keyProblem($creds) !== '') {
      return [];
    }
    $base = '/lists/' . rawurlencode($listId) . '/interest-categories';
    $res = $this->call($creds, 'GET', $base, ['query' => ['count' => 100]]);
    if ($res['code'] !== 200) {
      $this->lastError = $this->apiError($res);
      return [];
    }
    $out = [];
    foreach (self::items($res['json'], ['categories']) as $category) {
      if (empty($category['id'])) {
        continue;
      }
      $interests = $this->call($creds, 'GET', $base . '/' . rawurlencode((string) $category['id']) . '/interests', ['query' => ['count' => 100]]);
      foreach (self::items($interests['json'], ['interests']) as $interest) {
        if (!empty($interest['id'])) {
          $out[$listId . ':' . $interest['id']] = (string) ($category['title'] ?? '') . ' – ' . (string) ($interest['name'] ?? $interest['id']);
        }
      }
    }
    return $out;
  }

  public function subscribe(array $creds, array $contact, array $options): array
  {
    $problem = $this->keyProblem($creds);
    if ($problem !== '') {
      return $this->failure($problem);
    }
    if (!$options['lists']) {
      return $this->failure(__('Mailchimp: no audience is selected.', 'popup-by-supsystic'));
    }
    $hash = md5(strtolower($contact['email']));
    $merge = [];
    if ($contact['first_name'] !== '') {
      $merge['FNAME'] = $contact['first_name'];
    }
    if ($contact['last_name'] !== '') {
      $merge['LNAME'] = $contact['last_name'];
    }
    foreach ($this->mapFields($contact['fields'], $options) as $tag => $value) {
      $tag = strtoupper((string) $tag);
      if ($tag !== 'EMAIL' && preg_match('/^[A-Z0-9_]{1,10}$/', $tag)) {
        $merge[$tag] = $value;
      }
    }
    $tags = array_values(array_unique(array_merge($contact['tags'], $options['tags'])));
    $statuses = [];
    foreach ($options['lists'] as $listId) {
      $body = [
        'email_address' => $contact['email'],
        // Only for new members: an existing member keeps their status (never resubscribed)
        'status_if_new' => $options['double_optin'] === false ? 'subscribed' : 'pending',
      ];
      if ($merge) {
        $body['merge_fields'] = $merge;
      }
      $interests = $this->interestsFor($listId, $options['groups']);
      if ($interests) {
        $body['interests'] = $interests;
      }
      if ($contact['ip'] !== '') {
        $body['ip_signup'] = $contact['ip'];
      }
      $path = '/lists/' . rawurlencode($listId) . '/members/' . $hash;
      $res = $this->call($creds, 'PUT', $path, ['query' => ['skip_merge_validation' => 'true'], 'json' => $body]);
      if ($res['code'] === 200 && is_array($res['json'])) {
        $remote = (string) ($res['json']['status'] ?? '');
        if ($remote === 'pending') {
          $statuses[] = 'pending';
        } elseif ($remote === 'subscribed') {
          $statuses[] = self::isNewMember($res['json']) ? 'subscribed' : 'updated';
        } else {
          // unsubscribed / cleaned / transactional: left as they are
          $statuses[] = 'exists';
        }
        if ($tags && in_array($remote, ['pending', 'subscribed'], true)) {
          $this->call($creds, 'POST', $path . '/tags', ['json' => ['tags' => array_map(static function ($tag) {
            return ['name' => $tag, 'status' => 'active'];
          }, $tags)]]);
        }
        continue;
      }
      $title = is_array($res['json']) ? (string) ($res['json']['title'] ?? '') : '';
      if ($res['code'] === 400 && $title === 'Member In Compliance State') {
        $statuses[] = 'exists';
        continue;
      }
      return $this->failure($this->apiError($res), $this->statusForCode($res['code']));
    }
    return $this->success(self::mergeStatuses($statuses));
  }

  /**
   * Interests for one list. Groups may be "listId:interestId" (CES), Classic Popup's "listId|categoryId|base64(interestId)"
   * or a bare interest id (sent to every list).
   */
  private function interestsFor(string $listId, array $groups): array
  {
    $out = [];
    foreach ($groups as $group) {
      if (strpos($group, '|') !== false) {
        $parts = explode('|', $group);
        if (count($parts) === 3 && $parts[0] === $listId) {
          $id = base64_decode($parts[2], true);
          if (is_string($id) && $id !== '') {
            $out[$id] = true;
          }
        }
        continue;
      }
      if (strpos($group, ':') !== false) {
        list($list, $id) = explode(':', $group, 2);
        if ($list === $listId && $id !== '') {
          $out[$id] = true;
        }
        continue;
      }
      $out[$group] = true;
    }
    return $out;
  }

  /** A member created by this call: opted in moments ago and not changed since */
  private static function isNewMember(array $member): bool
  {
    $opt = isset($member['timestamp_opt']) ? strtotime((string) $member['timestamp_opt']) : false;
    $changed = isset($member['last_changed']) ? strtotime((string) $member['last_changed']) : false;
    if (!$opt || !$changed) {
      return true;
    }
    return abs($changed - $opt) <= 10;
  }

  public static function fromClassic(array $tpl): array
  {
    return [
      'creds' => ['api_key' => self::classicValue($tpl, 'sub_mailchimp_api_key')],
      'options' => [
        'lists' => self::classicList($tpl, 'sub_mailchimp_lists'),
        'groups' => self::classicList($tpl, 'sub_mailchimp_groups'),
        // Classic: double opt-in unless "Disable double opt-in" is checked. sub_mc_enb_welcome (welcome email) was
        // an API 2.0 flag: API 3.0 has none, the audience's own welcome email applies
        'double_optin' => empty($tpl['sub_dsbl_dbl_opt_id']),
      ],
    ];
  }
}
