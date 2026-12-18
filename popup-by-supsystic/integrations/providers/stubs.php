<?php

if (!defined('ABSPATH')) {
  exit();
}

/** A CES PRO service while CES PRO is not active: listed, locked, never sends anything */
class PpsgenListProviderProStub extends PpsgenListProvider
{
  /** @var string */
  private $serviceKey;
  /** @var string */
  private $serviceLabel;
  /** @var string */
  private $serviceDescription;

  public function __construct(string $key, string $label, string $description = '')
  {
    $this->serviceKey = $key;
    $this->serviceLabel = $label;
    $this->serviceDescription = $description;
  }

  public function key(): string
  {
    return $this->serviceKey;
  }

  public function label(): string
  {
    return $this->serviceLabel;
  }

  public function isPro(): bool
  {
    return true;
  }

  public function state(): string
  {
    return 'pro_locked';
  }

  public function description(): string
  {
    return $this->serviceDescription;
  }

  public function test(array $creds): array
  {
    return $this->locked();
  }

  public function subscribe(array $creds, array $contact, array $options): array
  {
    return $this->locked();
  }

  private function locked(): array
  {
    /* translators: %s: service name */
    return $this->failure(sprintf(__('%s works with CES PRO. Activate CES PRO to send subscribers there.', 'popup-by-supsystic'), $this->label()), 'pro_required');
  }
}

/** A service that no longer exists: old settings keep working in CES (contacts are saved), nothing is sent */
class PpsgenListProviderClosed extends PpsgenListProvider
{
  /** @var string */
  private $serviceKey;
  /** @var string */
  private $serviceLabel;
  /** @var string */
  private $reason;
  /** @var bool */
  private $pro;

  public function __construct(string $key, string $label, string $reason, bool $pro = false)
  {
    $this->serviceKey = $key;
    $this->serviceLabel = $label;
    $this->reason = $reason;
    $this->pro = $pro;
  }

  public function key(): string
  {
    return $this->serviceKey;
  }

  public function label(): string
  {
    return $this->serviceLabel;
  }

  public function isPro(): bool
  {
    return $this->pro;
  }

  public function state(): string
  {
    return 'closed';
  }

  public function description(): string
  {
    return $this->reason;
  }

  public function supports(): array
  {
    return ['lists' => false, 'groups' => false, 'tags' => false, 'fields' => false, 'double_optin' => 'none'];
  }

  public function test(array $creds): array
  {
    return $this->closed();
  }

  public function subscribe(array $creds, array $contact, array $options): array
  {
    return $this->closed();
  }

  private function closed(): array
  {
    return ['ok' => false, 'status' => 'closed', 'error' => 'service closed', 'reason' => $this->reason, 'already' => false, 'require_confirm' => false];
  }
}
