<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Newsletter / CRM integrations of CES: one interface for every subscribe destination (CES forms and the popups moved
 * from Classic Popup), saved accounts, and the Settings › Integrations screen.
 *
 * Entry point for other code:
 *   apply_filters('ppsgen_list_subscribe', null, string $provider, array $credentialsOrAccount, array $contact, array $options)
 *   → ['ok' => bool, 'status' => 'subscribed'|'pending'|'updated'|'exists'|…, 'error' => string]
 * Services: apply_filters('ppsgen_list_providers', [key => PpsgenListProvider]) (CES PRO adds its own),
 * PpsgenListProviders::get($key), ::all(). Accounts: option ppsgen_list_accounts (PpsgenListAccounts).
 */
if (defined('PPSGEN_LIST_INTEGRATIONS_DIR')) {
  return;
}
define('PPSGEN_LIST_INTEGRATIONS_DIR', __DIR__ . DIRECTORY_SEPARATOR);

require_once __DIR__ . '/class-list-provider.php';
require_once __DIR__ . '/class-list-accounts.php';
require_once __DIR__ . '/class-list-providers.php';
require_once __DIR__ . '/class-list-classic-links.php';

add_filter('ppsgen_list_subscribe', ['PpsgenListProviders', 'filterSubscribe'], 10, 5);
// The keys of the popups moved from Classic Popup become saved accounts once the move has finished
add_action('ppsgen_classic_migration_done', ['PpsgenListClassicLinks', 'import'], 50, 0);
add_action('ppsgen_popup_deleted', ['PpsgenListClassicLinks', 'popupDeleted'], 30, 1);

if (is_admin()) {
  require_once __DIR__ . '/admin/class-list-admin.php';
  PpsgenListAdmin::register();
}
