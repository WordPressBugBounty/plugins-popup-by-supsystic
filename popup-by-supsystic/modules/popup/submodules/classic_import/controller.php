<?php

if (!defined('ABSPATH')) {
  exit();
}

class ClassicImportSubmoduleControllerPpsgen extends BaseControllerPpsgen
{
  protected function guard(): void
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('You are not allowed to do this.', 'popup-by-supsystic')], 403);
    }
  }

  protected function postIds(string $name): array
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard()
    $raw = isset($_POST[$name]) ? wp_unslash($_POST[$name]) : [];
    return array_values(array_filter(array_map('intval', (array) $raw)));
  }

  protected function postFlag(string $name, bool $default): bool
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard()
    if (!isset($_POST[$name])) {
      return $default;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard()
    return in_array((string) wp_unslash($_POST[$name]), ['1', 'true', 'on', 'yes'], true);
  }

  public function classicImportScan()
  {
    $this->guard();
    wp_send_json_success($this->getModel()->scan());
  }

  public function classicImportRun()
  {
    $this->guard();
    $model = $this->getModel();
    if (!$model->sourceExists()) {
      wp_send_json_error(['message' => __('Classic Popup data was not found on this site.', 'popup-by-supsystic')]);
    }
    $result = $model->import($this->postIds('ids'), [
      'subscribers' => $this->postFlag('subscribers', true),
      'again' => $this->postFlag('again', false),
    ]);
    $result['scan'] = $model->scan();
    wp_send_json_success($result);
  }

  /** "Use the CES copy on the site" (use=1) or back to the Classic popup (use=0) */
  public function classicImportUseCes()
  {
    $this->guard();
    $model = $this->getModel();
    $ids = $this->postIds('ids');
    $ok = !empty($ids) && $model->useCesCopy($ids[0], $this->postFlag('use', true));
    if (!$ok) {
      wp_send_json_error(['message' => __('This popup has no CES copy yet.', 'popup-by-supsystic')]);
    }
    wp_send_json_success(['scan' => $model->scan(), 'links' => $model->lastLinks]);
  }
}
