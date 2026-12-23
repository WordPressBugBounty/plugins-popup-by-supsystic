<?php

/*
Plugin Name: Customer Engagement System – Popups, Forms, CRM & Automation
Plugin URI: https://supsystic.com/plugins/popup-plugin/
Description: Popups, forms, a WordPress CRM and email marketing automation in one plugin. Capture leads, tag every contact and follow up automatically.
Version: 2.3.2
Requires at least: 5.9
Requires PHP: 7.3
Author: supsystic.com
Author URI: https://supsystic.com/
Text Domain: popup-by-supsystic
Domain Path: /languages
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

if (!defined('ABSPATH')) {
  exit();
}

require_once dirname(__FILE__) . DIRECTORY_SEPARATOR . 'functions.php';
require_once dirname(__FILE__) . DIRECTORY_SEPARATOR . 'visitor.php';
require_once dirname(__FILE__) . DIRECTORY_SEPARATOR . 'usage.php';
require_once dirname(__FILE__) . DIRECTORY_SEPARATOR . 'internal-api.php';
require_once PPSGEN_PLUGIN_DIR . 'core/Frame.php';

register_activation_hook(__FILE__, 'ppsgenActivateCallback');

if (!function_exists('ppsgenActivateCallback')) {
  function ppsgenActivateCallback()
  {
    ppsgen_setup_legacy_flags();
  }
}

register_deactivation_hook(__FILE__, 'ppsgenDeactivateCallback');

if (!function_exists('ppsgenDeactivateCallback')) {
  function ppsgenDeactivateCallback()
  {
    if (class_exists('FramePpsgen')) {
      do_action('ppsgen_deactivation', __FILE__);
    }
  }
}

// CES 2.3.0: the plugin's languages (Settings › General › Plugin language; its own files before the WordPress.org pack)
require_once PPSGEN_PLUGIN_DIR . 'core/I18n.php';
// ...and the texts of its scripts (ppsgenT / ppsgenTf / ppsgenTn, core/js-strings.php)
require_once PPSGEN_PLUGIN_DIR . 'core/JsL10n.php';

ppsgen_setup_legacy_flags();
// CES 2.3.0+ ships no Classic Popup code: its popups move to CES (classic_layout/migrate.php)

if (is_admin()) {
  add_action('admin_menu', 'ppsgen_hide_inactive_mode_admin_menu', 999);
  add_action('admin_notices', 'ppsgen_render_legacy_admin_switch_banner', 1);
  // Take the PRO freeze snapshot before any request can create new (Free) items
  add_action('admin_init', 'ppsgen_sync_pro_freeze_snapshot', 1);
}

add_action('init', function () {
  FramePpsgen::_init();
}, 5);

// CES 2.3.0 form webhooks: sent in the background by WP-Cron (any cron request, the frame is not needed)
add_action('ppsgen_form_webhook', 'ppsgen_run_form_webhook', 10, 2);

// CES 2.3.0 purchase triggers for automations (works with WooCommerce): nothing runs until an automation starts on one
require_once __DIR__ . '/modules/eca/commerce.php';
require_once __DIR__ . '/modules/eca/cart.php';
require_once __DIR__ . '/modules/eca/watch.php';
add_action('plugins_loaded', function () {
  if (class_exists('WooCommerce')) {
    CesCommercePpsgen::register();
    CesCartPpsgen::register();
    CesWatchPpsgen::register();
  }
}, 20);

// CES 2.3.0 smart tags in popups and forms ({{contact.first_name|there}}, {{cart.left_for_free_shipping}}…)
require_once __DIR__ . '/modules/popup/smart.php';
CesSmartTagsPpsgen::register();

// Requests of the Classic front-end runtime (admin-ajax.php with pl=pps) for popups moved from Classic Popup
require_once __DIR__ . '/modules/popup/submodules/classic_layout/ajax.php';
add_action('init', ['ClassicLayoutAjaxPpsgen', 'register'], 6);
// Without Classic's code, PRO plugins that still look for Classic's licence (Classic PopUp PRO 1.x, CES PRO 2.x) get it
// from a read-only stand-in, so their update check keeps sending the licence and the PRO update arrives
add_action('plugins_loaded', function () {
  if (!ppsgen_legacy_code_exists()) {
    // Classic PopUp PRO 1.x's updater puts Classic's site URL constant into every update request (fatal without it)
    if (!defined('PPS_SITE_URL')) {
      define('PPS_SITE_URL', get_bloginfo('wpurl') . '/');
    }
    if (!class_exists('framePps')) {
      require_once PPSGEN_PLUGIN_DIR . 'modules/popup/submodules/classic_layout/compat-frame.php';
    }
  }
}, 0);

// CES PRO older than 2.3.0 (or Classic PopUp PRO 1.x) with this CES: paused (licence + update keep working) with a notice
add_action('admin_init', 'ppsgen_pro_version_guard', 1);
add_action('admin_notices', 'ppsgen_pro_version_notice');

// Classic Popup's shortcodes ([supsystic-show-popup], [supsystic-popup], [supsystic-popup-content]) once its code is gone
require_once __DIR__ . '/modules/popup/submodules/classic_layout/shortcodes.php';
add_action('init', ['ClassicLayoutShortcodesPpsgen', 'register'], 20);

// The automatic move of Classic Popup to CES after the update (WP-Cron, batches, progress for admins)
require_once __DIR__ . '/modules/popup/submodules/classic_layout/migrate.php';
add_action('init', ['ClassicLayoutMigratePpsgen', 'boot'], 7);
// Statistics of the moved popups: Classic's day-by-day history copied after the move, daily counts since, CSV export
require_once __DIR__ . '/modules/popup/submodules/classic_layout/stats.php';
ClassicLayoutStatsPpsgen::register();
// CES 2.3.2: popup and form statistics by day, with pages, devices, sources, countries and people of a period
require_once __DIR__ . '/modules/popup/stats_daily.php';
CesStatsPpsgen::register();
require_once __DIR__ . '/modules/popup/stats_tab.php';
// "Count sales": orders after a click in a popup, orders with its promo codes
require_once __DIR__ . '/modules/eca/sales.php';
CesSalesPpsgen::register();
// What a popup is for: the main number of its Stats and the winner of its A/B test
require_once __DIR__ . '/modules/popup/goal.php';
CesGoalPpsgen::register();
// Opens and clicks of emails: a person, a mail app or a scanner; what they start waits for the answer
require_once __DIR__ . '/modules/eca/opens.php';
CesEmailEventsPpsgen::register();
require_once __DIR__ . '/modules/eca/emailstats.php';
require_once __DIR__ . '/modules/eca/stats_tab.php';
// "Migrate to CES Design" of a moved popup: its Classic links / shortcodes, its form's newsletter service, undo
require_once __DIR__ . '/modules/popup/submodules/classic_layout/native.php';
add_action('init', ['ClassicLayoutNativePpsgen', 'register'], 6);
// The triggers of the moved popups that are free in CES (exit, page bottom, inactivity, comment, build-in, AdBlock...)
require_once __DIR__ . '/modules/popup/submodules/classic_layout/triggers.php';
ClassicLayoutTriggersPpsgen::register();
// Their login / registration forms and captcha (free in CES), and Classic's registrations as CES contacts after the move
require_once __DIR__ . '/modules/popup/submodules/classic_layout/login-captcha.php';
ClassicLayoutLoginCaptchaPpsgen::register();
require_once __DIR__ . '/modules/popup/submodules/classic_layout/registrations.php';
ClassicLayoutRegistrationsMovePpsgen::register();

// CES forms and popups as Gutenberg blocks and Elementor widgets, and "Form" / "Popup" in the admin bar "+ New".
// Hooked for every request (FramePpsgen skips most AJAX requests, Elementor's widget render among them).
require_once PPSGEN_PLUGIN_DIR . 'core/BuilderBlocks.php';
PpsgenBuilderBlocks::register();
// "CES Form by Supsystic" / "CES Popup by Supsystic" classic WordPress widgets (sidebars, footers)
require_once PPSGEN_PLUGIN_DIR . 'core/WpWidgets.php';
PpsgenWpWidgets::register();
// "Insert a CES Form / Popup" buttons in the classic editor toolbar (TinyMCE)
require_once PPSGEN_PLUGIN_DIR . 'core/ClassicEditorButtons.php';
PpsgenClassicEditorButtons::register();
// "Popup (Classic)" block, editor button, WP and Elementor widgets (offered in the Classic mode)
require_once PPSGEN_PLUGIN_DIR . 'core/ClassicPopupInsert.php';
PpsgenClassicPopupInsert::register();
// The banner about the move to CES on the Classic Popup pages (Classic mode), with the PopupToCES30 offer
if (is_admin()) {
  require_once PPSGEN_PLUGIN_DIR . 'core/ClassicMoveBanner.php';
}
// The review request after a moment of success and "Rate us" in the Plugins row (same system as the other Supsystic plugins)
require_once PPSGEN_PLUGIN_DIR . 'core/ReviewRequest.php';
PpsgenReviewRequest::register();
// Classic popups switched to their CES copy: what still names them opens the copy (nothing loads without one)
require_once PPSGEN_PLUGIN_DIR . 'modules/popup/submodules/classic_import/alias.php';
add_action('init', ['ClassicImportAliasPpsgen', 'register'], 5);
require_once PPSGEN_PLUGIN_DIR . 'integrations/bootstrap.php';
// CES 2.4.0: the AI tool layer (admin assistant, the plugin's own MCP server, WP Abilities ces/*)
require_once PPSGEN_PLUGIN_DIR . 'modules/ai/ai.php';

add_filter('cron_schedules', 'ppsgen_register_eca_cron_schedules');
add_action('init', 'ppsgen_repair_eca_cron_events', 20);

// Monthly summary email (Home › This month): a daily check sends last month's report once, on or after the 1st
add_action('init', function () {
  if (!wp_next_scheduled('ppsgen_monthly_report')) {
    wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'ppsgen_monthly_report');
  }
}, 20);
add_action('ppsgen_monthly_report', function () {
  $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
  $dashboard = $frame ? $frame->getModule('dashboard') : null;
  if ($dashboard) {
    $dashboard->getModel()->maybeSendMonthlyReport();
  }
});

// Double opt-in confirmation link (?ppsgen_action=verify_submit) works on any page of the site
add_action('init', function () {
  if (is_admin() || ($_GET['ppsgen_action'] ?? '') !== 'verify_submit' || !class_exists('FramePpsgen') || !FramePpsgen::getInstance()) {
    return;
  }
  $form = FramePpsgen::getInstance()->getModule('form', 'frontend');
  if ($form) {
    $form->getModel()->verifyContactByLink();
  }
}, 20);

// CES 2.3.0: the Unsubscribe link of a form's email (?ppsgen_form_unsubscribe=…) works on any page of the site,
// for that form only (modules/form/unsubscribe.php)
add_action('init', function () {
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the link is signed, checked by the handler
  if (is_admin() || empty($_REQUEST['ppsgen_form_unsubscribe']) || !class_exists('FramePpsgen') || !FramePpsgen::getInstance() || !FramePpsgen::getInstance()->getModule('form', 'frontend')) {
    return;
  }
  require_once __DIR__ . '/modules/form/unsubscribe.php';
  FormUnsubscribePpsgen::maybeHandle();
}, 20);
