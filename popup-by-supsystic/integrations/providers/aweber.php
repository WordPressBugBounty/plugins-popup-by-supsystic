<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * AWeber the way Classic Popup used it: the visitor's form is posted straight to AWeber's web form handler
 * (addlead.pl) with the list name. There is no API call, so subscribe() sends nothing; formPost() gives the form
 * action and hidden fields for the page.
 */
class PpsgenListProviderAweber extends PpsgenListProvider
{
  const FORM_ACTION = 'https://www.aweber.com/scripts/addlead.pl';

  public function key(): string
  {
    return 'aweber';
  }

  public function label(): string
  {
    return 'AWeber';
  }

  public function state(): string
  {
    return 'form_post';
  }

  public function description(): string
  {
    return __('Form post: the visitor\'s form is sent straight to your AWeber list (no API connection).', 'popup-by-supsystic');
  }

  public function authFields(): array
  {
    return [
      'listname' => [
        'label' => __('List name', 'popup-by-supsystic'),
        'type' => 'text',
        'required' => true,
        'help' => __('The unique list ID from AWeber › List Options › List Settings (for example awlist1234567).', 'popup-by-supsystic'),
      ],
      'adtracking' => [
        'label' => __('Ad tracking', 'popup-by-supsystic'),
        'type' => 'text',
        'required' => false,
      ],
    ];
  }

  public function supports(): array
  {
    return ['lists' => false, 'groups' => false, 'tags' => false, 'fields' => false, 'double_optin' => 'setting'];
  }

  public function test(array $creds): array
  {
    if ($this->cred($creds, 'listname') === '') {
      return $this->failure($this->missingCreds($creds, ['listname']));
    }
    return $this->success('connected', ['account' => $this->cred($creds, 'listname'), 'note' => __('AWeber receives the form directly; there is nothing to test.', 'popup-by-supsystic')]);
  }

  public function subscribe(array $creds, array $contact, array $options): array
  {
    return $this->failure(__('AWeber: subscribers are sent by the form post to AWeber, not through an API.', 'popup-by-supsystic'), 'form_post', ['form' => $this->formPost($creds, '')]);
  }

  /** ['action' => url, 'fields' => [name => value]] for the visitor's form */
  public function formPost(array $creds, string $redirect = ''): array
  {
    $fields = [
      'listname' => $this->cred($creds, 'listname'),
      'meta_message' => '1',
      'meta_required' => 'email',
    ];
    if ($redirect !== '') {
      $fields['redirect'] = $redirect;
    }
    if ($this->cred($creds, 'adtracking') !== '') {
      $fields['meta_adtracking'] = $this->cred($creds, 'adtracking');
    }
    return ['action' => self::FORM_ACTION, 'fields' => $fields];
  }

  public static function fromClassic(array $tpl): array
  {
    return [
      'creds' => [
        'listname' => self::classicValue($tpl, 'sub_aweber_listname'),
        'adtracking' => self::classicValue($tpl, 'sub_aweber_adtracking'),
      ],
      'options' => ['redirect' => self::classicValue($tpl, 'sub_redirect_url')],
    ];
  }
}
