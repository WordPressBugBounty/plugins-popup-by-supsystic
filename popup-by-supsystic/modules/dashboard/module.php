<?php

if (!defined('ABSPATH')) {
  exit();
}

class DashboardModulePpsgen extends BaseModulePpsgen
{
  public function init($context = 'backend')
  {
    parent::init();
    if ($context == 'backend') {
      $this->registerDeactivationDialog();
      $this->getModel()->maybeMigrate();
      $this->getModel()->ensureMailConfigStorage();
      add_action('admin_menu', [$this, 'registerPluginPages']);
      add_action('admin_menu', [$this, 'markMenuGroup'], 999);
      add_action('admin_init', [$this, 'maybeOpenOverviewFirst']);
      add_action('admin_init', [$this, 'redirectOldGeneralPage']);
      add_action('admin_init', [$this, 'redirectOldHelpPage']);
      add_filter('option_page_capability_' . 'ppsgen', 'manage_options');
      add_action('admin_enqueue_scripts', [$this, 'registerPluginBackendLayoutAssets']);
      add_action('admin_enqueue_scripts', [$this, 'addAjaxSettings']);
      add_action('admin_head', [$this, 'printBackendThemeInitScript']);
      add_action('admin_head', [$this, 'printMenuIconStyle']);
      add_filter('admin_body_class', [$this, 'addBackendThemeBodyClass']);
      add_filter('ppsgen_module_pages', [$this, 'registerModulePages']);
      add_filter('ppsgen_module_tab', [$this, 'registerModuleTabMap']);
      add_filter('ppsgen_module_navigation', [$this, 'registerModuleNavigation']);
      add_filter('ppsgen_module_page_meta', [$this, 'registerModulePageMeta']);
      // Runs after every module so the plain-English labels win
      add_filter('ppsgen_module_page_meta', [$this, 'relabelModulePageMeta'], 100);
    }
  }

  public function registerPluginBackendLayoutAssets()
  {
    $moduleAssetsUrl = PPSGEN_MODULES_URL . 'dashboard/assets/';
    $pluginAssetsUrl = PPSGEN_PLUGIN_URL . 'public/assets/';
    $tab = $this->getFrame()->isPluginAdminPage();
    if ($tab) {
      wp_register_style('ppsgen-backend', $pluginAssetsUrl . 'css/ppsgen.backend.css', [], PPSGEN_VERSION);
      wp_enqueue_style('ppsgen-backend');
      wp_register_style('ppsgen-backend-shell', $moduleAssetsUrl . 'css/backend.shell.css', ['ppsgen-backend'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/css/backend.shell.css'));
      wp_enqueue_style('ppsgen-backend-shell');
      wp_register_style('ppsgen-backend-dark', $pluginAssetsUrl . 'css/ppsgen.backend.dark.css', ['ppsgen-backend-shell'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/css/ppsgen.backend.dark.css'));
      wp_enqueue_style('ppsgen-backend-dark');
      // The PRO offer dialog (template catalogues, PRO palettes and other PRO gates in the editors)
      wp_enqueue_style('ppsgen-backend-prooffer', $pluginAssetsUrl . 'css/ppsgen.backend.prooffer.css', ['ppsgen-backend-dark'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/css/ppsgen.backend.prooffer.css'));
      // The CES 2.4 look (light C / dark D): colours and shapes over all of the above and the module styles
      wp_enqueue_style('ppsgen-backend-theme', $pluginAssetsUrl . 'css/ppsgen.backend.theme.css', ['ppsgen-backend-prooffer'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/css/ppsgen.backend.theme.css'));
      // CES 2.3.0 (B202): tags in one row with "+N" in the contact lists
      wp_enqueue_script('ppsgen-backend-tagrow', $pluginAssetsUrl . 'js/ppsgen.backend.tagrow.js', [], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.tagrow.js'), ['in_footer' => true]);
      // CES 2.3.0 lists: search, segments, sort, list / grid, bulk bar, Live switch
      wp_enqueue_script('ppsgen-backend-lists', $pluginAssetsUrl . 'js/ppsgen.backend.lists.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.lists.js'), ['in_footer' => true]);
      /* translators: %d: number of selected rows */
      wp_localize_script('ppsgen-backend-lists', 'ppsgenListsL10n', ['selected' => __('%d selected', 'popup-by-supsystic')]);
      // CES 2.3.0 popup When & where: steps, cards, tiles and the live sentence
      wp_enqueue_script('ppsgen-backend-whenwhere', $pluginAssetsUrl . 'js/ppsgen.backend.whenwhere.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.whenwhere.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-backend-whenwhere', 'ppsgenWhenWhereL10n', [
        's_trigger' => __('Trigger', 'popup-by-supsystic'),
        'd_trigger' => __('what opens the popup', 'popup-by-supsystic'),
        's_audience' => __('Audience', 'popup-by-supsystic'),
        'd_audience' => __('who and on what', 'popup-by-supsystic'),
        's_pages' => __('Pages', 'popup-by-supsystic'),
        'd_pages' => __('where it shows', 'popup-by-supsystic'),
        's_schedule' => __('Schedule', 'popup-by-supsystic'),
        'd_schedule' => __('dates, hours, days', 'popup-by-supsystic'),
        's_frequency' => __('Frequency', 'popup-by-supsystic'),
        'd_frequency' => __('how often one visitor sees it', 'popup-by-supsystic'),
        'fq_every' => __('Every time', 'popup-by-supsystic'),
        'fq_every_d' => __('each time its trigger fires', 'popup-by-supsystic'),
        'fq_first' => __('Only on the first visit', 'popup-by-supsystic'),
        'fq_first_d' => __('once per visitor', 'popup-by-supsystic'),
        'fq_count' => __('A limited number of times', 'popup-by-supsystic'),
        'fq_count_d' => __('per hour, day, week or month', 'popup-by-supsystic'),
        'fq_action' => __('Until the visitor acts in it', 'popup-by-supsystic'),
        'fq_action_d' => __('clicks a marked element', 'popup-by-supsystic'),
        'fq_submit' => __('Until the visitor sends its form', 'popup-by-supsystic'),
        'fq_submit_d' => __('a form in this popup', 'popup-by-supsystic'),
        'fq_remember' => __('Remember for', 'popup-by-supsystic'),
        'fq_priority' => __('Priority', 'popup-by-supsystic'),
        'fq_days' => /* translators: %d: number */ __('%d days', 'popup-by-supsystic'),
        'fq_per' => __('times per', 'popup-by-supsystic'),
        'fp_shows' => __('Shows', 'popup-by-supsystic'),
        'fp_every' => __('every time its trigger fires', 'popup-by-supsystic'),
        'fp_first' => /* translators: %d: number */ __('only on the first visit, remembered for %d days', 'popup-by-supsystic'),
        'fp_once' => __('at most once', 'popup-by-supsystic'),
        'fp_times' => /* translators: %d: number */ __('at most %d times', 'popup-by-supsystic'),
        'fp_hour' => __('an hour', 'popup-by-supsystic'),
        'fp_day' => __('a day', 'popup-by-supsystic'),
        'fp_week' => __('a week', 'popup-by-supsystic'),
        'fp_month' => __('a month', 'popup-by-supsystic'),
        'fp_action' => /* translators: %d: number */ __('until the visitor acts in it, remembered for %d days', 'popup-by-supsystic'),
        'fp_submit' => __('until the visitor sends its form', 'popup-by-supsystic'),
        'shows_on' => __('Shows on', 'popup-by-supsystic'),
        'to_guests' => __('to guests', 'popup-by-supsystic'),
        'to_users' => __('to logged-in users', 'popup-by-supsystic'),
        'warn_who' => __('Hidden for logged-in users and shown only to them: nobody will see it.', 'popup-by-supsystic'),
        'au_who' => __('Who sees it', 'popup-by-supsystic'),
        'au_all' => __('Everyone', 'popup-by-supsystic'),
        'au_all_d' => __('guests and logged-in users', 'popup-by-supsystic'),
        'au_guests' => __('Guests only', 'popup-by-supsystic'),
        'au_guests_d' => __('not logged in', 'popup-by-supsystic'),
        'au_users' => __('Logged-in only', 'popup-by-supsystic'),
        'au_users_d' => __('people with an account', 'popup-by-supsystic'),
        'au_contacts' => __('Contacts', 'popup-by-supsystic'),
        'au_any' => __('All', 'popup-by-supsystic'),
        'au_show' => __('Show only', 'popup-by-supsystic'),
        'au_hide' => __('Hide', 'popup-by-supsystic'),
        'au_devices' => __('Devices', 'popup-by-supsystic'),
        'au_types' => __('Post types', 'popup-by-supsystic'),
        'au_ips' => __('IP addresses', 'popup-by-supsystic'),
        'au_countries' => __('Countries', 'popup-by-supsystic'),
        'au_langs' => __('Languages', 'popup-by-supsystic'),
        'au_search' => __('Search engines & social media', 'popup-by-supsystic'),
        'au_url' => __('URL match', 'popup-by-supsystic'),
        'au_roles' => __('User roles', 'popup-by-supsystic'),
        'au_add' => __('Add', 'popup-by-supsystic'),
        'au_find' => __('Find', 'popup-by-supsystic'),
        'au_nomore' => __('Nothing more to add', 'popup-by-supsystic'),
        'au_none' => __('Nothing to pick', 'popup-by-supsystic'),
        'au_remove' => __('Remove', 'popup-by-supsystic'),
        'au_addCond' => __('Add condition', 'popup-by-supsystic'),
        // CES 2.3.0 condition groups and rules
        'g_traffic' => __('Traffic source', 'popup-by-supsystic'),
        'g_visitor' => __('Visitor', 'popup-by-supsystic'),
        'g_contacts' => __('Contacts', 'popup-by-supsystic'),
        'g_behaviour' => __('Behaviour', 'popup-by-supsystic'),
        'g_advanced' => __('Advanced', 'popup-by-supsystic'),
        'g_shop' => __('Shop', 'popup-by-supsystic'),
        'au_referrer' => __('Came from (referrer)', 'popup-by-supsystic'),
        'au_query' => __('UTM and link parameters', 'popup-by-supsystic'),
        'au_visitor' => __('New or returning visitor', 'popup-by-supsystic'),
        'au_browsers' => __('Browsers', 'popup-by-supsystic'),
        'au_os' => __('Operating systems', 'popup-by-supsystic'),
        'au_crm' => __('CRM contacts', 'popup-by-supsystic'),
        'au_history' => __('Saw, closed or sent a popup or form', 'popup-by-supsystic'),
        'au_visited' => __('Visited pages before', 'popup-by-supsystic'),
        'au_cookie' => __('Cookie', 'popup-by-supsystic'),
        'au_jsvar' => __('JavaScript variable', 'popup-by-supsystic'),
        'au_element' => __('Element on the page', 'popup-by-supsystic'),
        'au_title' => __('Page title contains', 'popup-by-supsystic'),
        'au_cart' => __('Cart: items and total', 'popup-by-supsystic'),
        'au_geo' => __('Countries come from the visitor\'s IP address. For more precise results add the free CES PRO GeoLite add-on.', 'popup-by-supsystic'),
        'au_geo_link' => __('Get it on your account page', 'popup-by-supsystic'),
        's_closing' => __('Closing', 'popup-by-supsystic'),
        'd_closing' => __('how it closes', 'popup-by-supsystic'),
        'summary' => __('In short', 'popup-by-supsystic'),
        'dev_mobile' => __('phones', 'popup-by-supsystic'),
        'dev_tablet' => __('tablets', 'popup-by-supsystic'),
        'dev_desktop' => __('computers', 'popup-by-supsystic'),
        'dev_all' => __('every device', 'popup-by-supsystic'),
        'pg_only' => __('only on the chosen pages', 'popup-by-supsystic'),
        'pg_all' => __('on all pages', 'popup-by-supsystic'),
        'pg_except' => __('except', 'popup-by-supsystic'),
        'after' => __('after', 'popup-by-supsystic'),
        'sec' => __('s', 'popup-by-supsystic'),
        'pg_load' => __('when the page loads', 'popup-by-supsystic'),
        'between' => __('between', 'popup-by-supsystic'),
        'from_time' => __('from', 'popup-by-supsystic'),
        'to_time' => __('to', 'popup-by-supsystic'),
        'on_days' => __('on', 'popup-by-supsystic'),
        'warn_devices' => __('No device is left: the popup will not show anywhere.', 'popup-by-supsystic'),
        'warn_close' => __('The close button is hidden and nothing else closes the popup.', 'popup-by-supsystic'),
        'warn_off' => __('The popup is off: it is not shown on the site.', 'popup-by-supsystic'),
      ]);
      // CES 2.3.0 form Options: menu, cards, form type tiles, contact scheme, notification boxes
      wp_enqueue_script('ppsgen-backend-formoptions', $pluginAssetsUrl . 'js/ppsgen.backend.formoptions.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.formoptions.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-backend-formoptions', 'ppsgenFormOptionsL10n', [
        'audience' => __('Audience', 'popup-by-supsystic'),
        's_general' => __('General', 'popup-by-supsystic'),
        'd_general' => __('name, form type', 'popup-by-supsystic'),
        's_who' => __('Who sees it', 'popup-by-supsystic'),
        'd_who' => __('restrictions, roles', 'popup-by-supsystic'),
        's_where' => __('Where', 'popup-by-supsystic'),
        'd_where' => __('in your posts, no shortcode', 'popup-by-supsystic'),
        's_crm' => __('Contacts & CRM', 'popup-by-supsystic'),
        'd_crm' => __('contact, tags, opt-in', 'popup-by-supsystic'),
        's_after' => __('After submit', 'popup-by-supsystic'),
        'd_after' => __('message or page', 'popup-by-supsystic'),
        's_notify' => __('Notifications', 'popup-by-supsystic'),
        'd_notify' => __('emails to you and the contact', 'popup-by-supsystic'),
        's_advanced' => __('Advanced', 'popup-by-supsystic'),
        'd_advanced' => __('class, id, dates', 'popup-by-supsystic'),
        'sch1' => __('Form sent', 'popup-by-supsystic'),
        'sch1s' => __('Email field', 'popup-by-supsystic'),
        'sch2' => __('Contact found?', 'popup-by-supsystic'),
        'sch2s' => __('Yes: what to do · No: a new contact', 'popup-by-supsystic'),
        'sch3' => __('Tags', 'popup-by-supsystic'),
        'sch3s' => __('added to the contact', 'popup-by-supsystic'),
        'logicUpd' => __('Update the contact', 'popup-by-supsystic'),
        'logicUpdS' => __('with the new data (signed-in user or after email confirmation)', 'popup-by-supsystic'),
        'logicAdd' => __('Keep the contact as it is', 'popup-by-supsystic'),
        'logicAddS' => __('only add this submission to it', 'popup-by-supsystic'),
        'then' => __('Then', 'popup-by-supsystic'),
        'then_msg' => __('Show a message', 'popup-by-supsystic'),
        'then_page' => __('Go to a page', 'popup-by-supsystic'),
        'to_you' => __('To you', 'popup-by-supsystic'),
        'to_you_s' => __('the submitted data by email', 'popup-by-supsystic'),
        'to_contact' => __('To the contact', 'popup-by-supsystic'),
        'to_contact_s' => __('a message to the email they entered', 'popup-by-supsystic'),
      ]);
      // CES 2.3.0 (review 12-09): the older lists (filter row → search + chips, KPI cards, bulk bar)
      wp_enqueue_script('ppsgen-backend-tables', $pluginAssetsUrl . 'js/ppsgen.backend.tables.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.tables.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-backend-tables', 'ppsgenTablesL10n', [
        'search' => __('Search by email', 'popup-by-supsystic'),
        'apply' => __('Apply', 'popup-by-supsystic'),
        'clear' => __('Clear', 'popup-by-supsystic'),
        'selected' => __('%d selected', 'popup-by-supsystic'),
        'nothing' => __('Nothing here yet.', 'popup-by-supsystic'),
        'emptyFiltered' => __('Nothing matches these filters.', 'popup-by-supsystic'),
        'any' => __('Any', 'popup-by-supsystic'),
        'uniqueVisitors' => __('%s unique visitors', 'popup-by-supsystic'),
      ]);
      wp_enqueue_script('ppsgen-backend-contacts', $pluginAssetsUrl . 'js/ppsgen.backend.contacts.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.contacts.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-backend-contacts', 'ppsgenContactsL10n', [
        'selected' => __('%d selected', 'popup-by-supsystic'),
      ]);
      wp_enqueue_script('ppsgen-backend-ui', $pluginAssetsUrl . 'js/ppsgen.backend.ui.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.ui.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-backend-ui', 'ppsgenUiL10n', [
        'opacity' => __('Opacity', 'popup-by-supsystic'),
        'margin' => __('margin', 'popup-by-supsystic'),
        'padding' => __('padding', 'popup-by-supsystic'),
        'linkSides' => __('Link sides: one value for all four', 'popup-by-supsystic'),
        'group_overlay' => __('Overlay', 'popup-by-supsystic'),
        'group_animation' => __('Animation', 'popup-by-supsystic'),
        'group_position' => __('Position', 'popup-by-supsystic'),
        'group_scroll' => __('Scrolling', 'popup-by-supsystic'),
        'group_border' => __('Border', 'popup-by-supsystic'),
        'group_shadow' => __('Shadow', 'popup-by-supsystic'),
        'group_spacing' => __('Spacing', 'popup-by-supsystic'),
        'group_size' => __('Size', 'popup-by-supsystic'),
        'group_background' => __('Background', 'popup-by-supsystic'),
        'group_text' => __('Text', 'popup-by-supsystic'),
        'group_close' => __('Close button', 'popup-by-supsystic'),
        'group_buttons' => __('Buttons', 'popup-by-supsystic'),
        'group_fields' => __('Fields', 'popup-by-supsystic'),
        'group_more' => __('More', 'popup-by-supsystic'),
        'none' => __('None', 'popup-by-supsystic'),
        'width' => __('Width', 'popup-by-supsystic'),
        'size' => __('Size', 'popup-by-supsystic'),
        'weight' => __('Weight', 'popup-by-supsystic'),
        'style' => __('Style', 'popup-by-supsystic'),
        'case' => __('Case', 'popup-by-supsystic'),
        'decoration' => __('Decoration', 'popup-by-supsystic'),
        'align' => __('Align', 'popup-by-supsystic'),
        'default' => __('Default', 'popup-by-supsystic'),
        'color' => __('Colour', 'popup-by-supsystic'),
        'lineHeight' => __('Line height', 'popup-by-supsystic'),
        'letterSpacing' => __('Letter spacing', 'popup-by-supsystic'),
        'maxWidth' => __('Max width', 'popup-by-supsystic'),
        'height' => __('Height', 'popup-by-supsystic'),
        'radius' => __('Radius', 'popup-by-supsystic'),
        'gap' => __('Gap', 'popup-by-supsystic'),
        'trendEmpty' => __('Nothing in this period yet', 'popup-by-supsystic'),
        'entries' => __('Entries', 'popup-by-supsystic'),
        'submissions' => __('Submissions', 'popup-by-supsystic'),
        'searchEntries' => __('Search entries', 'popup-by-supsystic'),
        /* translators: 1: first entry on the page, 2: last, 3: all */
        'subRange' => __('%1$s–%2$s of %3$s', 'popup-by-supsystic'),
        'subPrev' => __('Previous page', 'popup-by-supsystic'),
        'subNext' => __('Next page', 'popup-by-supsystic'),
        'subPages' => __('Pages', 'popup-by-supsystic'),
        'subError' => __('Something went wrong. Reload the page and try again.', 'popup-by-supsystic'),
        'showMore' => __('Show %d more', 'popup-by-supsystic'),
        'moreActions' => __('More actions', 'popup-by-supsystic'),
        'mpSearch' => __('Search', 'popup-by-supsystic'),
        'mpAll' => __('Select all', 'popup-by-supsystic'),
        'mpNone' => __('Clear', 'popup-by-supsystic'),
        'mpNothing' => __('Nothing matches', 'popup-by-supsystic'),
        'mpNoOptions' => __('Nothing to pick yet', 'popup-by-supsystic'),
        'mpRemove' => __('Remove', 'popup-by-supsystic'),
        'mpSelected' => __('%d selected', 'popup-by-supsystic'),
        'optAdd' => __('Add option', 'popup-by-supsystic'),
        'optPaste' => __('Paste a list', 'popup-by-supsystic'),
        'optPastePh' => __('One option per line. "value | label" if they differ.', 'popup-by-supsystic'),
        'optPasteGo' => __('Add these', 'popup-by-supsystic'),
        'optDefault' => __('Default', 'popup-by-supsystic'),
        'optDefaultTitle' => __('Checked / selected by default', 'popup-by-supsystic'),
        'optDisabled' => __('Disabled', 'popup-by-supsystic'),
        'optDisabledTitle' => __('Disabled by default', 'popup-by-supsystic'),
        'optRemove' => __('Not in this form', 'popup-by-supsystic'),
        'optRemoveTitle' => __('Remove the option from this form', 'popup-by-supsystic'),
        'optFromField' => __('Values and order come from the contact field.', 'popup-by-supsystic'),
        'optEditField' => __('Edit the field', 'popup-by-supsystic'),
        'subConfirmed' => __('Confirmed', 'popup-by-supsystic'),
        'subUnconfirmed' => __('Not confirmed', 'popup-by-supsystic'),
        'subContactOk' => __('Contact verified', 'popup-by-supsystic'),
        'subContactNo' => __('Contact not verified', 'popup-by-supsystic'),
        'subNoContact' => __('No contact', 'popup-by-supsystic'),
        'subConfirm' => __('Confirm', 'popup-by-supsystic'),
        'subVerifyContact' => __('Verify contact', 'popup-by-supsystic'),
        'subAll' => __('All', 'popup-by-supsystic'),
        'subWithContact' => __('With a contact', 'popup-by-supsystic'),
        'sub7' => __('7 days', 'popup-by-supsystic'),
        'sub30' => __('30 days', 'popup-by-supsystic'),
        'subAllTime' => __('All time', 'popup-by-supsystic'),
        'subExport' => __('Export CSV', 'popup-by-supsystic'),
        'close' => __('Close', 'popup-by-supsystic'),
        'subId' => __('Submit ID', 'popup-by-supsystic'),
        'subDate' => __('Sent', 'popup-by-supsystic'),
        'subOpenContact' => __('Open the contact', 'popup-by-supsystic'),
        'subNoContactLong' => __('This submission is not linked to a contact.', 'popup-by-supsystic'),
        'nothingHere' => __('Nothing here yet.', 'popup-by-supsystic'),
        'clRule' => __('Rule', 'popup-by-supsystic'),
        'clIf' => __('If', 'popup-by-supsystic'),
        'clThen' => __('Then', 'popup-by-supsystic'),
        'clAnd' => __('and', 'popup-by-supsystic'),
        'clEmpty' => __('No rules yet. A rule shows, hides or fills fields depending on the answers, or sends people to another page.', 'popup-by-supsystic'),
      ]);
      wp_enqueue_script('ppsgen-backend-elpanel', $pluginAssetsUrl . 'js/ppsgen.backend.elpanel.js', ['jquery', 'ppsgen-backend-ui'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.elpanel.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-backend-elpanel', 'ppsgenElPanelL10n', [
        'duplicate' => __('Duplicate', 'popup-by-supsystic'),
        'saveBlock' => __('Save as block', 'popup-by-supsystic'),
        'delete' => __('Delete', 'popup-by-supsystic'),
        'general' => __('General', 'popup-by-supsystic'),
        'design' => __('Design', 'popup-by-supsystic'),
        'layout' => __('Layout', 'popup-by-supsystic'),
        'advanced' => __('Advanced', 'popup-by-supsystic'),
        'icon' => __('Icon', 'popup-by-supsystic'),
        'alignment' => __('Alignment', 'popup-by-supsystic'),
        'width' => __('Width', 'popup-by-supsystic'),
        'screen' => __('Screen', 'popup-by-supsystic'),
        'full' => __('Full', 'popup-by-supsystic'),
        'custom' => __('Custom', 'popup-by-supsystic'),
        'colsHint' => __('Columns out of 12', 'popup-by-supsystic'),
        'showOn' => __('Show on', 'popup-by-supsystic'),
        'dev_mob' => __('Phone', 'popup-by-supsystic'),
        'dev_tab' => __('Tablet', 'popup-by-supsystic'),
        'dev_pc' => __('Desktop', 'popup-by-supsystic'),
        'newTab' => __('New tab', 'popup-by-supsystic'),
        'sameTab' => __('Same tab', 'popup-by-supsystic'),
        'default' => __('Default', 'popup-by-supsystic'),
        'auto' => __('Auto', 'popup-by-supsystic'),
        'none' => __('None', 'popup-by-supsystic'),
        'element' => __('Element', 'popup-by-supsystic'),
        'close' => __('Close', 'popup-by-supsystic'),
        'pickTitle' => __('Choose an icon', 'popup-by-supsystic'),
        'pickSearch' => __('Search icons: mail, cart, arrow…', 'popup-by-supsystic'),
        'pickAll' => __('All', 'popup-by-supsystic'),
        'pickSolid' => __('Solid', 'popup-by-supsystic'),
        'pickRegular' => __('Regular', 'popup-by-supsystic'),
        'pickBrands' => __('Brands', 'popup-by-supsystic'),
        'pickRecent' => __('Recent', 'popup-by-supsystic'),
        'pickIcons' => __('Icons', 'popup-by-supsystic'),
        'pickNone' => __('No icons found. Try another word.', 'popup-by-supsystic'),
        'pickOwn' => __('Own class', 'popup-by-supsystic'),
        'pickUse' => __('Use', 'popup-by-supsystic'),
        'iconChange' => __('Change icon', 'popup-by-supsystic'),
        'iconChangeBtn' => __('Change', 'popup-by-supsystic'),
        'iconClear' => __('Remove icon', 'popup-by-supsystic'),
        'iconNone' => __('No icon', 'popup-by-supsystic'),
        'svgTitle' => __('Choose an illustration', 'popup-by-supsystic'),
        'addElement' => __('Add element', 'popup-by-supsystic'),
        'svgSearch' => __('Search: team, mail, shopping…', 'popup-by-supsystic'),
        'svgNone' => __('Nothing found. Try another word.', 'popup-by-supsystic'),
        'svgChange' => __('Change illustration', 'popup-by-supsystic'),
        'svgClear' => __('Remove illustration', 'popup-by-supsystic'),
        'svgNoneSet' => __('No illustration', 'popup-by-supsystic'),
        'svgTopic_people' => __('People', 'popup-by-supsystic'),
        'svgTopic_work' => __('Work', 'popup-by-supsystic'),
        'svgTopic_shop' => __('Shopping', 'popup-by-supsystic'),
        'svgTopic_tech' => __('Tech', 'popup-by-supsystic'),
        'svgTopic_mail' => __('Mail and chat', 'popup-by-supsystic'),
        'svgTopic_out' => __('Travel and outdoors', 'popup-by-supsystic'),
        'svgTopic_fun' => __('Celebrate', 'popup-by-supsystic'),
        'type_text' => __('Text field', 'popup-by-supsystic'),
        'type_textarea' => __('Text area', 'popup-by-supsystic'),
        'type_email' => __('Email field', 'popup-by-supsystic'),
        'type_phone' => __('Phone field', 'popup-by-supsystic'),
        'type_number' => __('Number field', 'popup-by-supsystic'),
        'type_hidden' => __('Hidden field', 'popup-by-supsystic'),
        'type_password' => __('Password field', 'popup-by-supsystic'),
        'type_select' => __('Dropdown', 'popup-by-supsystic'),
        'type_radio' => __('Radio buttons', 'popup-by-supsystic'),
        'type_checkbox' => __('Checkboxes', 'popup-by-supsystic'),
        'type_file' => __('File upload', 'popup-by-supsystic'),
        'type_date' => __('Date field', 'popup-by-supsystic'),
        'type_datetime' => __('Date and time', 'popup-by-supsystic'),
        'type_time' => __('Time field', 'popup-by-supsystic'),
        'type_url' => __('URL field', 'popup-by-supsystic'),
        'type_range' => __('Range slider', 'popup-by-supsystic'),
        'type_rating' => __('Rating', 'popup-by-supsystic'),
        'type_color' => __('Colour field', 'popup-by-supsystic'),
        'type_submit' => __('Submit button', 'popup-by-supsystic'),
        'type_captcha' => __('Captcha', 'popup-by-supsystic'),
        'type_title' => __('Title', 'popup-by-supsystic'),
        'type_description' => __('Text', 'popup-by-supsystic'),
        'type_divider' => __('Divider', 'popup-by-supsystic'),
        'type_empty' => __('Spacer', 'popup-by-supsystic'),
        'type_image' => __('Image', 'popup-by-supsystic'),
        'type_icon' => __('Icon', 'popup-by-supsystic'),
        'type_svg_icon' => __('Illustration', 'popup-by-supsystic'),
        'type_button' => __('Button', 'popup-by-supsystic'),
        'type_column' => __('Column', 'popup-by-supsystic'),
        'type_row' => __('Row', 'popup-by-supsystic'),
        'type_form' => __('Form', 'popup-by-supsystic'),
        'type_video' => __('Video', 'popup-by-supsystic'),
        'type_iframe' => __('Embed', 'popup-by-supsystic'),
        'type_countdown' => __('Countdown', 'popup-by-supsystic'),
        'type_html' => __('HTML', 'popup-by-supsystic'),
        'type_email_content' => __('Email content', 'popup-by-supsystic'),
        'type_social' => __('Social links', 'popup-by-supsystic'),
        'type_close' => __('Close button', 'popup-by-supsystic'),
      ]);
      wp_enqueue_script('ppsgen-backend-prooffer', $pluginAssetsUrl . 'js/ppsgen.backend.prooffer.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.prooffer.js'), ['in_footer' => true]);
      // CES 2.3.0: the one PRO window (prices from the pricing configs, landing pages, what each PRO feature does)
      require_once __DIR__ . '/pro_offer.php';
      wp_localize_script('ppsgen-backend-prooffer', 'ppsgenProOfferL10n', CesProOfferPpsgen::windowData());
      wp_register_script('ppsgen-backend', $pluginAssetsUrl . 'js/ppsgen.backend.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.js'), ['in_footer' => true]);
      wp_enqueue_script('ppsgen-backend');
      // File time in the version so browsers pick up preview fixes without a plugin version bump
      $livePreviewFile = PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.livepreview.js';
      $livePreviewVersion = PPSGEN_VERSION . (is_file($livePreviewFile) ? '.' . filemtime($livePreviewFile) : '');
      wp_register_script('ppsgen-backend-live-preview', $pluginAssetsUrl . 'js/ppsgen.backend.livepreview.js', ['jquery', 'ppsgen-backend'], $livePreviewVersion, ['in_footer' => true]);
      wp_enqueue_script('ppsgen-backend-live-preview');
      // Cc: My blocks (popup and email template builders)
      wp_enqueue_script('ppsgen-backend-blocks', $pluginAssetsUrl . 'js/ppsgen.backend.blocks.js', ['jquery', 'ppsgen-backend-live-preview'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.blocks.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-backend-blocks', 'ppsgenBlocksL10n', [
        'save' => __('Save as block', 'popup-by-supsystic'),
        'blocks' => __('My blocks', 'popup-by-supsystic'),
        'blocksBtn' => __('Blocks', 'popup-by-supsystic'),
        'blocksTip' => __('Ready & my blocks', 'popup-by-supsystic'),
        'formHas' => __('This form already has every field of this block.', 'popup-by-supsystic'),
        'insertedSkip' => __('Block inserted. Already in this form, left out:', 'popup-by-supsystic'),
        'ready' => __('Ready blocks', 'popup-by-supsystic'),
        'search' => __('Search blocks…', 'popup-by-supsystic'),
        'all' => __('All', 'popup-by-supsystic'),
        'close' => __('Close', 'popup-by-supsystic'),
        'nothing' => __('Nothing found. Try another word.', 'popup-by-supsystic'),
        'proNote' => __('Needs CES PRO', 'popup-by-supsystic'),
        'pick' => __('Select an element first.', 'popup-by-supsystic'),
        // CES 2.3.0: blocks are saved without a name prompt and renamed in My blocks
        'rename' => __('Rename', 'popup-by-supsystic'),
        'blockName' => __('Block name', 'popup-by-supsystic'),
        'loading' => __('Loading…', 'popup-by-supsystic'),
        'insert' => __('Insert', 'popup-by-supsystic'),
        'del' => __('Delete', 'popup-by-supsystic'),
        'element' => __('element', 'popup-by-supsystic'),
        'elements' => __('elements', 'popup-by-supsystic'),
        'empty' => __('No blocks yet. Select an element and press Save as block.', 'popup-by-supsystic'),
        'other' => __('Blocks with elements this editor does not have are not shown.', 'popup-by-supsystic'),
        'noPlace' => __('Add a row and a column first, then insert the block.', 'popup-by-supsystic'),
        'inserted' => __('Block inserted. Save to keep it.', 'popup-by-supsystic'),
        'confirmDel' => __('Delete this block? Popups and emails that use a copy keep it.', 'popup-by-supsystic'),
        'error' => __('Something went wrong. Try again.', 'popup-by-supsystic'),
        't_row' => __('Row', 'popup-by-supsystic'),
        't_column' => __('Column', 'popup-by-supsystic'),
        't_button' => __('Button', 'popup-by-supsystic'),
        't_title' => __('Title', 'popup-by-supsystic'),
        't_textarea' => __('Text', 'popup-by-supsystic'),
        't_image' => __('Image', 'popup-by-supsystic'),
        't_form' => __('Form', 'popup-by-supsystic'),
      ]);
      // Cb: Undo / Redo and History (popup, form and email template editors)
      wp_enqueue_script('ppsgen-backend-history', $pluginAssetsUrl . 'js/ppsgen.backend.history.js', ['jquery', 'ppsgen-backend-live-preview'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.history.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-backend-history', 'ppsgenHistoryL10n', [
        'undo' => __('Undo', 'popup-by-supsystic'),
        'redo' => __('Redo', 'popup-by-supsystic'),
        'history' => __('History', 'popup-by-supsystic'),
        'loading' => __('Loading…', 'popup-by-supsystic'),
        'current' => __('Current', 'popup-by-supsystic'),
        'restore' => __('Restore', 'popup-by-supsystic'),
        'none' => __('Saves show up here, the last 10.', 'popup-by-supsystic'),
        'note' => __('Restoring saves that version again; the one you have now stays in the list.', 'popup-by-supsystic'),
        'confirm' => __('Restore this version? Changes you have not saved will be lost.', 'popup-by-supsystic'),
        'error' => __('Something went wrong. Try again.', 'popup-by-supsystic'),
      ]);
      // Ca3: Check before you publish (popup and form editors)
      wp_enqueue_script('ppsgen-backend-checks', $pluginAssetsUrl . 'js/ppsgen.backend.checks.js', ['jquery', 'ppsgen-backend-live-preview'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.checks.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-backend-checks', 'ppsgenChecksL10n', [
        'check' => __('Check', 'popup-by-supsystic'),
        'title' => __('Before you publish', 'popup-by-supsystic'),
        'ok' => __('All good: easy to read, easy to tap, fits a phone.', 'popup-by-supsystic'),
        'note' => __('Fixes change the settings you see in the editor. Nothing is saved until Save.', 'popup-by-supsystic'),
        'fix' => __('Fix', 'popup-by-supsystic'),
        'show' => __('Show', 'popup-by-supsystic'),
        'contrast' => __('Text is hard to read on its background', 'popup-by-supsystic'),
        'btnContrast' => __('Button text is hard to read', 'popup-by-supsystic'),
        'tap' => __('Button is too small to tap on a phone', 'popup-by-supsystic'),
        'tapNeed' => __('needs 44px', 'popup-by-supsystic'),
        'noLink' => __('Button goes nowhere', 'popup-by-supsystic'),
        'noLinkNote' => __('add a link in its settings', 'popup-by-supsystic'),
        'emptyLink' => __('Text has a link that goes nowhere', 'popup-by-supsystic'),
        'close' => __('Close button is hard to see', 'popup-by-supsystic'),
        'phone' => __('Popup is wider than a phone', 'popup-by-supsystic'),
      ]);
      // Colour styles on the Design tab of popups, forms and email templates (8 Free, 16 more with PRO)
      wp_register_script('ppsgen-backend-palettes', $pluginAssetsUrl . 'js/ppsgen.backend.palettes.js', ['jquery', 'ppsgen-backend-live-preview'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.palettes.js'), ['in_footer' => true]);
      wp_enqueue_script('ppsgen-backend-palettes');
      // CES 2.4 Design tab: Styles (theme, close buttons, buttons, lists) / Fine-tuning
      wp_enqueue_script('ppsgen-backend-styles', $pluginAssetsUrl . 'js/ppsgen.backend.styles.js', ['jquery', 'ppsgen-backend-palettes'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.styles.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-backend-styles', 'ppsgenStylesL10n', [
        'palAll' => __('Show all %d', 'popup-by-supsystic'),
        'palLess' => __('Show fewer', 'popup-by-supsystic'),
        'styles' => __('Styles', 'popup-by-supsystic'),
        'stylesSub' => __('ready-made sets', 'popup-by-supsystic'),
        'fine' => __('Fine-tuning', 'popup-by-supsystic'),
        'fineSub' => __('every setting', 'popup-by-supsystic'),
        'theme' => __('Theme', 'popup-by-supsystic'),
        'themeSub' => __('colours of this design — they colour every style below', 'popup-by-supsystic'),
        'c_main' => __('Main', 'popup-by-supsystic'),
        'c_accent' => __('Accent', 'popup-by-supsystic'),
        'c_text' => __('Text', 'popup-by-supsystic'),
        'c_bg' => __('Background', 'popup-by-supsystic'),
        'roundness' => __('Roundness', 'popup-by-supsystic'),
        'applyColours' => __('Apply my colours', 'popup-by-supsystic'),
        'yourColours' => __('Your colours', 'popup-by-supsystic'),
        'closeTitle' => __('Close button', 'popup-by-supsystic'),
        'closeSub' => __('16 styles · always in the corner', 'popup-by-supsystic'),
        'buttonsTitle' => __('Buttons', 'popup-by-supsystic'),
        'buttonsSub' => __('20 styles · new buttons take the chosen one', 'popup-by-supsystic'),
        'listsTitle' => __('Lists', 'popup-by-supsystic'),
        'listsSub' => __('checks, numbers, markers in texts', 'popup-by-supsystic'),
        'note' => __('A style fills the same settings you see in Fine-tuning; adjust anything there afterwards. Nothing is saved until Save.', 'popup-by-supsystic'),
        'applied' => __('Applied', 'popup-by-supsystic'),
        'undo' => __('Undo', 'popup-by-supsystic'),
        'undone' => __('The previous look is back.', 'popup-by-supsystic'),
        'themeApplied' => __('Your colours are applied, and the chosen styles follow them.', 'popup-by-supsystic'),
        'btnSample' => __('Get offer', 'popup-by-supsystic'),
        'li1' => __('Free', 'popup-by-supsystic'),
        'li2' => __('Fast', 'popup-by-supsystic'),
        // Ca1 brand kit: Theme › Use my brand kit; a new item opened with ces_brand=1 starts in it
        'brand' => (static function () {
          require_once __DIR__ . '/brandkit.php';
          $k = CesBrandKitPpsgen::get();
          return CesBrandKitPpsgen::isSet($k) ? ['main' => $k['main'], 'accent' => $k['accent'], 'text' => $k['text'], 'bg' => $k['bg'], 'radius' => $k['radius'], 'font' => $k['font']] : ['main' => ''];
        })(),
        'brandUrl' => admin_url('admin.php?page=ppsgen&tab=settings_brand'),
        'useBrand' => __('Use my brand kit', 'popup-by-supsystic'),
        'setBrand' => __('Set up your brand kit', 'popup-by-supsystic'),
        'brandApplied' => __('Your brand kit is applied. Press Save to keep it.', 'popup-by-supsystic'),
      ]);
      // B219: a popup or form made from scratch (the editor without an id) opens with a ready layout
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which admin screen is open
      $starterTab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which admin screen is open
      if (in_array($starterTab, ['popup_edit', 'form_edit'], true) && empty($_GET['id'])) {
        wp_enqueue_script('ppsgen-backend-starter', $pluginAssetsUrl . 'js/ppsgen.backend.starter.js', ['jquery', 'ppsgen-backend-styles', 'ppsgen-backend-blocks'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.backend.starter.js'), ['in_footer' => true]);
        wp_localize_script('ppsgen-backend-starter', 'ppsgenStarterL10n', [
          'title' => __('Join our newsletter', 'popup-by-supsystic'),
          'text' => __('Get our best offers and news first. No spam, unsubscribe any time.', 'popup-by-supsystic'),
          'noThanks' => __('No thanks', 'popup-by-supsystic'),
          'name' => __('Name', 'popup-by-supsystic'),
          'namePh' => __('Your name', 'popup-by-supsystic'),
          'email' => __('Email', 'popup-by-supsystic'),
          'emailPh' => __('you@example.com', 'popup-by-supsystic'),
          'send' => __('Send', 'popup-by-supsystic'),
        ]);
      }
      wp_localize_script('ppsgen-backend-palettes', 'ppsgenPalettesL10n', [
        'pro' => $this->getModel()->isProAddonActive() && !(function_exists('ppsgen_is_pro_license_frozen') && ppsgen_is_pro_license_frozen()),
        'upgradeUrl' => admin_url('admin.php?page=ppsgen&tab=settings_pro'),
        'title' => __('Color style', 'popup-by-supsystic'),
        'hint_popup' => __('Pick a palette: the popup, its overlay and every title, text, button and icon change to match. The form inside keeps its own colors (style it in the form). Save to keep it.', 'popup-by-supsystic'),
        'hint_form' => __('Pick a palette: the form, its fields, labels, button and tooltips change to match. Save to keep it.', 'popup-by-supsystic'),
        'hint_template' => __('Pick a palette: the email background, the content box and every title, text and button change to match. Save to keep it.', 'popup-by-supsystic'),
        'proTitle' => __('More palettes', 'popup-by-supsystic'),
        'upgrade' => ppsgen_pro_cta_text(),
        'proOnly' => __('This palette is part of PRO.', 'popup-by-supsystic'),
        'offerEyebrow' => __('This palette comes with PRO', 'popup-by-supsystic'),
        'offerTitle' => __('Every color style, one click away', 'popup-by-supsystic'),
        'offerText' => __('PRO adds 16 more designer palettes for popups, forms and emails. Pick one and every title, text, button and background changes to match.', 'popup-by-supsystic'),
        // the preview of a locked palette in the PRO window (a small popup in its colours)
        'prevTitle' => __('Get 10% off', 'popup-by-supsystic'),
        'prevText' => __('Join the list and get your code by email.', 'popup-by-supsystic'),
        'prevInput' => __('Your email', 'popup-by-supsystic'),
        'prevButton' => __('Get my code', 'popup-by-supsystic'),
        'keepImage' => __('Keep the background image', 'popup-by-supsystic'),
        'applied' => __('Applied', 'popup-by-supsystic'),
        'undo' => __('Undo', 'popup-by-supsystic'),
        'undone' => __('Previous colors are back.', 'popup-by-supsystic'),
        'name_white' => __('White', 'popup-by-supsystic'),
        'name_gray' => __('Gray', 'popup-by-supsystic'),
        'name_black' => __('Black', 'popup-by-supsystic'),
        'name_blue' => __('Blue', 'popup-by-supsystic'),
        'name_green' => __('Green', 'popup-by-supsystic'),
        'name_sunset' => __('Sunset', 'popup-by-supsystic'),
        'name_rose' => __('Rose', 'popup-by-supsystic'),
        'name_lavender' => __('Lavender', 'popup-by-supsystic'),
        'name_ocean' => __('Ocean', 'popup-by-supsystic'),
        'name_sand' => __('Sand', 'popup-by-supsystic'),
        'name_citrus' => __('Citrus', 'popup-by-supsystic'),
        'name_midnight' => __('Midnight', 'popup-by-supsystic'),
        'name_forest' => __('Forest', 'popup-by-supsystic'),
        'name_neon' => __('Neon night', 'popup-by-supsystic'),
        'name_royal' => __('Royal', 'popup-by-supsystic'),
        'name_red' => __('Red', 'popup-by-supsystic'),
        'name_orange' => __('Orange', 'popup-by-supsystic'),
        'name_purple' => __('Purple', 'popup-by-supsystic'),
        'name_mint' => __('Mint', 'popup-by-supsystic'),
        'name_peach' => __('Peach', 'popup-by-supsystic'),
        'name_olive' => __('Olive', 'popup-by-supsystic'),
        'name_coffee' => __('Coffee', 'popup-by-supsystic'),
        'name_slate' => __('Slate', 'popup-by-supsystic'),
        'name_berry' => __('Berry', 'popup-by-supsystic'),
      ]);
      wp_localize_script('ppsgen-backend-live-preview', 'ppsgenLivePreviewL10n', [
        // Preview frames open this page before their HTML is written (see ppsgenFrameWrite)
        'blankUrl' => PPSGEN_PLUGIN_URL . 'public/preview-blank.html',
        'title' => __('Live preview', 'popup-by-supsystic'),
        'selectEl' => __('Select an element or add one', 'popup-by-supsystic'),
        'updating' => __('Updating…', 'popup-by-supsystic'),
        'error' => __('Couldn’t update the preview', 'popup-by-supsystic'),
        'nothingYet' => __('Add the first block to see it here', 'popup-by-supsystic'),
        'refresh' => __('Refresh', 'popup-by-supsystic'),
        'full' => __('Full preview', 'popup-by-supsystic'),
        'fold' => __('Fold or unfold the preview', 'popup-by-supsystic'),
        'reset' => __('Start over', 'popup-by-supsystic'),
        'resetText' => __('The preview remembers what you picked or won', 'popup-by-supsystic'),
        'resetHint' => __('Forget it and play again as a new visitor', 'popup-by-supsystic'),
        'steps' => __('Steps', 'popup-by-supsystic'),
        'step' => __('Step', 'popup-by-supsystic'),
        'stepPrev' => __('Show the previous step', 'popup-by-supsystic'),
        'stepNext' => __('Show the next step', 'popup-by-supsystic'),
        'hide' => __('Hide preview', 'popup-by-supsystic'),
        'show' => __('Show live preview', 'popup-by-supsystic'),
        'pc' => __('Desktop', 'popup-by-supsystic'),
        'tablet' => __('Tablet', 'popup-by-supsystic'),
        'mobile' => __('Mobile', 'popup-by-supsystic'),
        'toggle' => __('Show or hide what is inside', 'popup-by-supsystic'),
        'empty' => __('empty', 'popup-by-supsystic'),
        'up' => __('Move up', 'popup-by-supsystic'),
        'defaultTitle' => __('Title', 'popup-by-supsystic'),
        'defaultText' => __('Text', 'popup-by-supsystic'),
        'defaultButton' => __('Get started', 'popup-by-supsystic'),
        'defaultIcon' => __('Gift', 'popup-by-supsystic'),
        'mockSite' => __('Your website', 'popup-by-supsystic'),
        'mockNavHome' => __('Home', 'popup-by-supsystic'),
        'mockNavShop' => __('Shop', 'popup-by-supsystic'),
        'mockNavAbout' => __('About', 'popup-by-supsystic'),
        'mockNavContact' => __('Contact', 'popup-by-supsystic'),
        'mockButton' => __('Get started', 'popup-by-supsystic'),
        'mockTitle' => __('Your page content', 'popup-by-supsystic'),
        'mockText' => __('Visitors read your page here. The popup appears on top of it, just like in this preview.', 'popup-by-supsystic'),
        'mockMore' => __('Learn more', 'popup-by-supsystic'),
        'mockFormTitle' => __('Your page content', 'popup-by-supsystic'),
        'unsaved' => __('Unsaved changes', 'popup-by-supsystic'),
        'dblEdit' => __('double-click to edit', 'popup-by-supsystic'),
        'down' => __('Move down', 'popup-by-supsystic'),
        'types' => [
          'row' => __('Row', 'popup-by-supsystic'),
          'column' => __('Column', 'popup-by-supsystic'),
          'title' => __('Title', 'popup-by-supsystic'),
          'textarea' => __('Text', 'popup-by-supsystic'),
          'description' => __('Description', 'popup-by-supsystic'),
          'desc' => __('Description', 'popup-by-supsystic'),
          'image' => __('Image', 'popup-by-supsystic'),
          'svg_icon' => __('Icon', 'popup-by-supsystic'),
          'icon' => __('Icon', 'popup-by-supsystic'),
          'button' => __('Button', 'popup-by-supsystic'),
          'submit' => __('Submit button', 'popup-by-supsystic'),
          'form' => __('Form', 'popup-by-supsystic'),
          'socials' => __('Social links', 'popup-by-supsystic'),
          'social' => __('Social links', 'popup-by-supsystic'),
          'divider' => __('Divider', 'popup-by-supsystic'),
          'iframe' => __('Embed', 'popup-by-supsystic'),
          'video' => __('Video', 'popup-by-supsystic'),
          'email_content' => __('Email content', 'popup-by-supsystic'),
          'unsubscribe' => __('Unsubscribe link', 'popup-by-supsystic'),
          'captcha' => __('Captcha', 'popup-by-supsystic'),
          'pro' => __('Posts', 'popup-by-supsystic'),
          'empty' => __('Spacer', 'popup-by-supsystic'),
          'woo_categories' => __('Woo categories', 'popup-by-supsystic'),
          'woo_tags' => __('Woo tags', 'popup-by-supsystic'),
          'woo_attributes' => __('Woo attributes', 'popup-by-supsystic'),
          'woo_products' => __('Woo products', 'popup-by-supsystic'),
          'email' => __('Email', 'popup-by-supsystic'),
          'text' => __('Text field', 'popup-by-supsystic'),
          'phone' => __('Phone', 'popup-by-supsystic'),
          'select' => __('Dropdown', 'popup-by-supsystic'),
          'checkbox' => __('Checkboxes', 'popup-by-supsystic'),
          'radio' => __('Choice', 'popup-by-supsystic'),
          'date' => __('Date', 'popup-by-supsystic'),
          'range' => __('Range', 'popup-by-supsystic'),
          'rating' => __('Rating', 'popup-by-supsystic'),
          'number' => __('Number', 'popup-by-supsystic'),
          'hidden' => __('Hidden field', 'popup-by-supsystic'),
        ],
      ]);
      wp_register_style('ppsgen-backend-dashboard-tour', $moduleAssetsUrl . 'css/backend.tour.css', [], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/css/backend.tour.css'));
      wp_enqueue_style('ppsgen-backend-dashboard-tour');
      wp_register_script('ppsgen-backend-dashboard-tour', $moduleAssetsUrl . 'js/backend.tour.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.tour.js'), ['in_footer' => true]);
      wp_enqueue_script('ppsgen-backend-dashboard-tour');
      wp_enqueue_media();
      $this->getFrame()->core('component')->loadPpsgenselect();
      $this->getFrame()->core('component')->initFrontendScripts();
      $this->getFrame()->core('component')->loadFA();
      $this->getFrame()->core('component')->loadUndr();
    }
    if ($tab == 'dashboard_modules') {
      wp_register_style('ppsgen-backend-dashboard-modules', $moduleAssetsUrl . 'css/backend.modules.css', [], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/css/backend.modules.css'));
      wp_enqueue_style('ppsgen-backend-dashboard-modules');
      wp_register_script('ppsgen-backend-dashboard-modules', $moduleAssetsUrl . 'js/backend.modules.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
      wp_enqueue_script('ppsgen-backend-dashboard-modules');
    }
    if ($tab == 'dashboard_options' || $tab == 'settings_language') {
      wp_register_script('ppsgen-backend-dashboard-options', $moduleAssetsUrl . 'js/backend.options.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.options.js'), ['in_footer' => true]);
      wp_enqueue_script('ppsgen-backend-dashboard-options');
    }
    if ($tab == 'settings_brand') {
      wp_enqueue_media();
      wp_enqueue_script('ppsgen-backend-dashboard-brand', $moduleAssetsUrl . 'js/backend.brand.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.brand.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-backend-dashboard-brand', 'ppsgenBrandL10n', [
        'pickLogo' => __('Choose your logo', 'popup-by-supsystic'),
        'useLogo' => __('Use this logo', 'popup-by-supsystic'),
        'saving' => __('Saving…', 'popup-by-supsystic'),
        'taking' => __('Reading your theme…', 'popup-by-supsystic'),
        'error' => __('Something went wrong. Try again.', 'popup-by-supsystic'),
      ]);
    }
    if ($tab == 'dashboard_mail_configs') {
      wp_register_script('ppsgen-backend-dashboard-mail-configs', $moduleAssetsUrl . 'js/backend.mail_configs.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
      wp_enqueue_script('ppsgen-backend-dashboard-mail-configs');
    }
    if ($tab == 'dashboard_mail_config_edit') {
      wp_register_script('ppsgen-backend-dashboard-mail-config-edit', $moduleAssetsUrl . 'js/backend.mail_config_edit.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
      wp_enqueue_script('ppsgen-backend-dashboard-mail-config-edit');
    }
    // Home too (CES 2.3.0): the first-run goals and the "Hide" link
    if (in_array($tab, ['dashboard', 'plays', 'play_setup', 'play_review', 'play_summary'], true)) {
      wp_register_script('ppsgen-backend-dashboard-plays', $moduleAssetsUrl . 'js/backend.plays.js', ['jquery', 'ppsgen-backend'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.plays.js'), ['in_footer' => true]);
      wp_enqueue_script('ppsgen-backend-dashboard-plays');
    }
    // Home ends with what the Help page said (#ces-about) and the PRO prices; Free vs PRO has the prices too
    if ($tab == 'dashboard' || $tab == 'settings_pro') {
      if ($tab == 'dashboard') {
        wp_register_style('ppsgen-backend-dashboard-overview', $moduleAssetsUrl . 'css/backend.overview.css', [], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/css/backend.overview.css'));
        wp_enqueue_style('ppsgen-backend-dashboard-overview');
      }
      if (!(function_exists('ppsgen_is_pro_license_active') && ppsgen_is_pro_license_active())) {
        // CES PRO prices and the Bundle (pricing component of supsystic.com)
        wp_enqueue_style('ppsgen-sup-pricing', PPSGEN_PLUGIN_URL . 'public/assets/pricing-component/sup-pricing.css', [], PPSGEN_VERSION);
        wp_enqueue_script('ppsgen-sup-pricing', PPSGEN_PLUGIN_URL . 'public/assets/pricing-component/sup-pricing.js', [], PPSGEN_VERSION, true);
        add_action('admin_footer', [$this, 'printOverviewPricing']);
      }
    }
  }

  /**
   * The CES PRO price cards and the Bundle at the bottom of Home and on Free vs PRO: printed here, outside the tab content (that runs through
   * wp_kses, which would drop the SVG and data attributes of the block), and moved into its section.
   */
  public function printOverviewPricing()
  {
    if (!current_user_can('manage_options')) {
      return;
    }
    require_once PPSGEN_PLUGIN_DIR . 'public/assets/pricing-component/sup-pricing.php';
    require_once __DIR__ . '/pro_offer.php';
    $html = sup_pr_render_file(PPSGEN_PLUGIN_DIR . 'public/assets/pricing-component/configs/ces.json', [
      'title' => __('Get CES PRO', 'popup-by-supsystic'),
      'sub' => __('One licence for popups, forms, CRM and email automation on your sites.', 'popup-by-supsystic'),
      'labels' => CesProOfferPpsgen::pricingLabels(),
    ]);
    // Who sold it: Home or the Free vs PRO page (utm_source=ces_plugin, as every CES link)
    $screen = $this->getFrame()->isPluginAdminPage() === 'settings_pro' ? 'settings_pro' : 'home';
    $utm = '&amp;utm_source=ces_plugin&amp;utm_medium=' . $screen . '&amp;utm_campaign=prices';
    $html = preg_replace('/(action=addToCart&amp;pid=\d+)"/', '$1' . $utm . '"', $html);
    echo '<template id="ppsgen-overview-pricing-src">' . $html . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from the plugin's own config, values escaped by the renderer
    echo "<script>(function(){var s=document.getElementById('ppsgen-overview-pricing-src'),t=document.getElementById('ppsgen-overview-pricing');if(s&&t){t.appendChild(s.content.cloneNode(true));if(window.supPrInit){window.supPrInit();}}})();</script>";
  }

  /** CES 2.3.0: Settings › General became Settings › Plugin language; the old address opens the new page */
  public function redirectOldGeneralPage()
  {
    if ($this->getFrame()->isPluginAdminPage() !== 'dashboard_options' || wp_doing_ajax() || !empty($_POST)) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only checks that nothing is posted
      return;
    }
    wp_safe_redirect(admin_url('admin.php?page=ppsgen&tab=settings_language'));
    exit;
  }

  /** CES 2.3.0: Help (tab=dashboard_overview) is the bottom of Home now; bookmarks and links in old emails open it there */
  public function redirectOldHelpPage()
  {
    if ($this->getFrame()->isPluginAdminPage() !== 'dashboard_overview' || wp_doing_ajax() || !empty($_POST)) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only checks that nothing is posted
      return;
    }
    wp_safe_redirect(admin_url('admin.php?page=ppsgen#ces-about'));
    exit;
  }

  /**
   * The first visit to the plugin (its menu entry, or the Dashboard) opens "How CES works" at the bottom of Home, which
   * starts with what moved from Classic PopUp. It happens once, and only on sites that had Classic: a new site opens Home.
   */
  public function maybeOpenOverviewFirst()
  {
    $tab = $this->getFrame()->isPluginAdminPage();
    if (!$tab || !get_option('ppsgen_overview_first') || wp_doing_ajax() || !current_user_can('manage_options')) {
      return;
    }
    if ($tab === 'dashboard_overview') {
      delete_option('ppsgen_overview_first');
      return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which screen was asked for
    if ($tab === 'dashboard' && empty($_GET['action']) && empty($_POST)) {
      delete_option('ppsgen_overview_first');
      if (!(function_exists('ppsgen_is_legacy_user') && ppsgen_is_legacy_user())) {
        return;
      }
      wp_safe_redirect(admin_url('admin.php?page=ppsgen#ces-about'));
      exit;
    }
  }

  /** Marks the CES sidebar item as part of the Supsystic group (spacing around the group: printMenuIconStyle) */
  public function markMenuGroup()
  {
    global $menu;
    foreach ((array) $menu as $k => $item) {
      if (isset($item[2]) && $item[2] === 'ppsgen' && strpos((string) ($item[4] ?? ''), 'supsystic-menu-group') === false) {
        $menu[$k][4] = trim(($item[4] ?? '') . ' supsystic-menu-group');
      }
    }
  }

  public function registerPluginPages()
  {
    // One WordPress menu entry, right under Dashboard, with the Supsystic logo: the CES top bar handles everything inside the plugin
    add_menu_page(
      __('Customer Engagement', 'popup-by-supsystic'),
      // "CES" with two small captions (printMenuIconStyle places them above and below it). Screen readers read
      // "CES Forms, Popups, CRM, Email & Marketing Automation"; where WordPress hides menu names the item is just "CES"
      '<span class="ppsgenMenuTitle"><span class="ppsgenMenuMain">CES</span> <span class="ppsgenMenuTag">' . esc_html__('Forms, Popups, CRM', 'popup-by-supsystic') . '</span><span class="screen-reader-text">,</span> <span class="ppsgenMenuBy">' . esc_html__('Email & Marketing Automation', 'popup-by-supsystic') . '</span></span>',
      'manage_options',
      'ppsgen',
      [$this, 'renderPluginPage'],
      PPSGEN_MODULES_URL . 'dashboard/assets/img/menu-logo.png',
      '2.1'
    );
  }

  // The logo is a 40px picture (sharp on HiDPI screens): show it at the size of the other menu icons, in full colour
  public function printMenuIconStyle()
  {
    ?>
    <style id="ppsgen-menu-icon">
      /* Monochrome like the WordPress menu icons: the logo is a mask painted with currentColor, so the admin colour
         scheme colours it (grey, hover, current). The <img> stays as the fallback for browsers without mask support. */
      #adminmenu #toplevel_page_ppsgen .wp-menu-image img { display: none; }
      #adminmenu #toplevel_page_ppsgen .wp-menu-image::before {
        content: ""; display: block; box-sizing: content-box;
        width: 20px; height: 20px; padding: 7px 0 0; margin: 0 auto;
        background-color: currentColor;
        /* content-box: the mask fills the 20px box under the padding, like a dashicon glyph (not centred in padding + box) */
        -webkit-mask: url("<?php echo esc_url(PPSGEN_MODULES_URL . 'dashboard/assets/img/menu-logo.png'); ?>") center / 20px 20px no-repeat content-box;
                mask: url("<?php echo esc_url(PPSGEN_MODULES_URL . 'dashboard/assets/img/menu-logo.png'); ?>") center / 20px 20px no-repeat content-box;
        /* The gear turns once on hover and back on leave, like the supsystic.com logo; the centre of the 20px icon box
           (the padding is on top only, 7px or 13px for the tall item) */
        transform-origin: 50% calc(100% - 10px);
        transition: transform .6s cubic-bezier(.4, 0, .2, 1), background-color .2s ease, color .1s ease-in;
      }
      #adminmenu #toplevel_page_ppsgen:hover .wp-menu-image::before,
      #adminmenu #toplevel_page_ppsgen > a:focus .wp-menu-image::before { transform: rotate(360deg); background-color: #4ae8ea; }
      @media (prefers-reduced-motion: reduce) {
        #adminmenu #toplevel_page_ppsgen .wp-menu-image::before { transition: background-color .2s ease, color .1s ease-in; }
        #adminmenu #toplevel_page_ppsgen:hover .wp-menu-image::before,
        #adminmenu #toplevel_page_ppsgen > a:focus .wp-menu-image::before { transform: none; }
      }
      /* The Supsystic items (right under Dashboard) set apart: space above the first and below the last (same rules in every Supsystic plugin) */
      #adminmenu li:not(.supsystic-menu-group) + li.supsystic-menu-group { margin-top: 8px; }
      #adminmenu li.supsystic-menu-group + li:not(.supsystic-menu-group) { margin-top: 8px; }
      /* Menu name: "CES", "Forms, Popups, CRM" above it and "Email & Marketing Automation" below it. The captions show only where WordPress
         shows menu names (wide screens with the menu open, and the phone menu); everywhere else the item is "CES". */
      #adminmenu #toplevel_page_ppsgen .ppsgenMenuTitle { position: relative; display: block; }
      #adminmenu #toplevel_page_ppsgen .ppsgenMenuTag,
      #adminmenu #toplevel_page_ppsgen .ppsgenMenuBy { display: none; }
      @media screen and (min-width: 961px), screen and (max-width: 782px) {
        body:not(.folded) #adminmenu #toplevel_page_ppsgen div.wp-menu-name { padding-top: 14px; padding-bottom: 14px; }
        body:not(.folded) #adminmenu #toplevel_page_ppsgen div.wp-menu-image { height: 46px; }
        body:not(.folded) #adminmenu #toplevel_page_ppsgen .wp-menu-image::before { padding-top: 13px; }
        body:not(.folded) #adminmenu #toplevel_page_ppsgen .ppsgenMenuTag,
        /* One line each, never wider than the menu: up to its right edge (the 8px padding of the name), a longer
           translation ends with an ellipsis */
        body:not(.folded) #adminmenu #toplevel_page_ppsgen .ppsgenMenuBy { display: block; position: absolute; left: 0; right: -8px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 8.5px; line-height: 11px; font-weight: 400; letter-spacing: 0; opacity: .75; }
        body:not(.folded) #adminmenu #toplevel_page_ppsgen .ppsgenMenuTag { bottom: 100%; }
        body:not(.folded) #adminmenu #toplevel_page_ppsgen .ppsgenMenuBy { top: 100%; }
      }
    </style>
    <?php
  }

  protected $plays = null;

  public function getPlays(): PlaysPpsgen
  {
    if ($this->plays === null) {
      require_once __DIR__ . '/plays/plays.php';
      $this->plays = new PlaysPpsgen($this->getFrame());
    }
    return $this->plays;
  }

  // Top bar sections. "items" are the visible sub-tabs, "tabs" are pages that belong to the section without a sub-tab
  public function getAdminSections(): array
  {
    $isPro = $this->getModel()->isProAddonActive();
    $isLegacyUser = function_exists('ppsgen_is_legacy_user') && ppsgen_is_legacy_user();
    // The Classic PopUp switch exists only while Classic's code is shipped (up to 2.2.x)
    $classicSwitch = function_exists('ppsgen_classic_switch_available') && ppsgen_classic_switch_available();
    $sections = [
      'home' => [
        'title' => __('Home', 'popup-by-supsystic'),
        'tabs' => ['dashboard'],
      ],
      'plays' => [
        'title' => __('Plays', 'popup-by-supsystic'),
        'tabs' => ['plays', 'play_setup', 'play_review', 'play_summary'],
      ],
      'popups' => [
        'title' => __('Popups', 'popup-by-supsystic'),
        'tabs' => ['popup_list', 'popup_edit', 'popup_overview'],
        'template_type' => 'popup',
      ],
      'forms' => [
        'title' => __('Forms', 'popup-by-supsystic'),
        'tabs' => ['form_list', 'form_edit', 'form_overview'],
        'template_type' => 'form',
      ],
      'contacts' => [
        'title' => __('Contacts', 'popup-by-supsystic'),
        'tabs' => ['contact_overview'],
        'items' => [
          ['title' => __('All contacts', 'popup-by-supsystic'), 'tab' => 'contact_list', 'tabs' => ['contact_edit']],
          ['title' => __('Tags', 'popup-by-supsystic'), 'tab' => 'contact_tag', 'tabs' => ['contact_tag_edit']],
          ['title' => __('Contact fields', 'popup-by-supsystic'), 'tab' => 'contact_field', 'tabs' => ['contact_field_edit']],
          ['title' => __('Import', 'popup-by-supsystic'), 'tab' => 'contact_import'],
          ['title' => __('Files', 'popup-by-supsystic'), 'tab' => 'files_list'],
          ['title' => __('Files', 'popup-by-supsystic'), 'tab' => 'dashboard_files_pro', 'pro' => true, 'hide' => $isPro],
        ],
      ],
      'campaigns' => [
        'title' => __('Campaigns', 'popup-by-supsystic'),
        'tabs' => ['eca_overview'],
        'template_type' => 'email_template',
        'items' => [
          ['title' => __('Newsletters', 'popup-by-supsystic'), 'tab' => 'eca_newsletters'],
          ['title' => __('Automations', 'popup-by-supsystic'), 'tab' => 'eca_chains', 'tabs' => ['eca_chain_edit', 'eca_flows']],
          ['title' => __('Email templates', 'popup-by-supsystic'), 'tab' => 'eca_templates', 'tabs' => ['eca_template_edit']],
        ],
      ],
      'reports' => [
        'title' => __('Reports', 'popup-by-supsystic'),
        'items' => [
          ['title' => __('Popups', 'popup-by-supsystic'), 'tab' => 'report_popups', 'hide' => !$this->getFrame()->getModule('popup')],
          ['title' => __('Forms', 'popup-by-supsystic'), 'tab' => 'report_forms', 'hide' => !$this->getFrame()->getModule('form')],
          ['title' => __('Email activity', 'popup-by-supsystic'), 'tab' => 'eca_step_events'],
          ['title' => __('Conversions', 'popup-by-supsystic'), 'tab' => 'eca_conversions'],
        ],
      ],
      'settings' => [
        'title' => __('Settings', 'popup-by-supsystic'),
        'layout' => 'side',
        // The Settings link opens Email sending, even though Account is listed first
        'entry' => 'dashboard_mail_configs',
        'items' => [
          ['group' => __('Account', 'popup-by-supsystic')],
          ['title' => __('Licence & PRO', 'popup-by-supsystic'), 'tab' => 'license_overview'],
          ['title' => __('Licence & PRO', 'popup-by-supsystic'), 'tab' => 'settings_pro', 'hide' => $isPro],
          ['group' => __('Setup', 'popup-by-supsystic')],
          ['title' => __('Email sending', 'popup-by-supsystic'), 'tab' => 'dashboard_mail_configs', 'tabs' => ['dashboard_mail_config_edit']],
          // B234: one spam check for every form on the site (was a card in Form defaults)
          ['title' => __('Spam protection', 'popup-by-supsystic'), 'tab' => 'settings_spam'],
          ['title' => __('Brand kit', 'popup-by-supsystic'), 'tab' => 'settings_brand'],
          // the plugin's language (CES 2.3.0); the old "General" address (dashboard_options) opens it
          ['title' => __('Plugin language', 'popup-by-supsystic'), 'tab' => 'settings_language', 'tabs' => ['dashboard_options']],
          ['group' => __('Defaults for new items', 'popup-by-supsystic')],
          ['title' => __('Contacts', 'popup-by-supsystic'), 'tab' => 'contact_options'],
          ['title' => __('Forms', 'popup-by-supsystic'), 'tab' => 'form_options'],
          ['title' => __('Popups', 'popup-by-supsystic'), 'tab' => 'popup_options'],
          ['title' => __('Campaigns', 'popup-by-supsystic'), 'tab' => 'eca_options'],
          ['group' => __('Advanced', 'popup-by-supsystic')],
          // Flow logs belong to campaigns (each campaign lists its contacts and their flow), so they are not in Settings
          ['title' => __('Logs & scheduled tasks', 'popup-by-supsystic'), 'tab' => 'eca_flows_logs', 'hide' => true],
          // Features (the modules on / off) sits with the advanced settings, the page address stays
          ['title' => __('Features', 'popup-by-supsystic'), 'tab' => 'dashboard_modules'],
          ['title' => __('Usage data', 'popup-by-supsystic'), 'tab' => 'settings_usage'],
          // Shown on its own as a button at the very bottom of the menu
          ['title' => __('Classic PopUp', 'popup-by-supsystic'), 'tab' => 'settings_classic', 'hide' => !$classicSwitch, 'button' => 'dashicons-backup'],
        ],
      ],
    ];
    $sections = apply_filters('ppsgen_admin_sections', $sections);

    // Drop items whose page is not registered (module switched off, PRO missing) and sections left empty
    $pages = apply_filters('ppsgen_module_pages', []);
    $adminBase = admin_url('admin.php?page=ppsgen');
    foreach ($sections as $key => $section) {
      $items = [];
      foreach ($section['items'] ?? [] as $item) {
        if (!empty($item['group'])) {
          $items[] = $item;
          continue;
        }
        if (!empty($item['hide']) || empty($pages[$item['tab']])) {
          continue;
        }
        $item['url'] = add_query_arg('tab', $item['tab'], $adminBase);
        $items[] = $item;
      }
      // A group label is kept only when at least one item follows it
      $visibleItems = [];
      foreach ($items as $index => $item) {
        if (!empty($item['group']) && (empty($items[$index + 1]) || !empty($items[$index + 1]['group']))) {
          continue;
        }
        $visibleItems[] = $item;
      }
      $tabs = array_values(array_filter($section['tabs'] ?? [], function ($tab) use ($pages) {
        return !empty($pages[$tab]);
      }));
      $entryTab = '';
      foreach ($visibleItems as $item) {
        if (!empty($section['entry']) && empty($item['group']) && $item['tab'] === $section['entry']) {
          $entryTab = $item['tab'];
          break;
        }
      }
      foreach ($entryTab === '' ? $visibleItems : [] as $item) {
        if (empty($item['group'])) {
          $entryTab = $item['tab'];
          break;
        }
      }
      if ($entryTab === '' && !empty($tabs)) {
        $entryTab = $tabs[0];
      }
      if ($entryTab === '') {
        unset($sections[$key]);
        continue;
      }
      $sections[$key]['items'] = $visibleItems;
      $sections[$key]['tabs'] = $tabs;
      $sections[$key]['url'] = add_query_arg('tab', $entryTab, $adminBase);
    }
    return $sections;
  }

  // Which top bar section (and which sub-tab) a plugin tab belongs to
  public function getAdminSectionForTab(string $tab, array $sections): array
  {
    $templateType = '';
    if ($tab === 'template_add') {
      $templateType = sanitize_key((string) $this->getFrame()->core('request')->getVar('template_type'));
    }
    // A newsletter is edited in the campaign editor but belongs under Newsletters
    if ($tab === 'eca_chain_edit' && !empty($sections['campaigns'])) {
      $eca = $this->getFrame()->getModule('eca');
      $chainId = (int) $this->getFrame()->core('request')->getVar('id');
      if ($eca && method_exists($eca->getModel(), 'isNewsletter') && $eca->getModel()->isNewsletter($chainId)) {
        return ['section' => 'campaigns', 'item' => 'eca_newsletters'];
      }
    }
    foreach ($sections as $key => $section) {
      if ($templateType !== '' && ($section['template_type'] ?? '') === $templateType) {
        return ['section' => $key, 'item' => ''];
      }
      foreach ($section['items'] ?? [] as $item) {
        if (empty($item['group']) && ($item['tab'] === $tab || in_array($tab, $item['tabs'] ?? [], true))) {
          return ['section' => $key, 'item' => $item['tab']];
        }
      }
      if (in_array($tab, $section['tabs'] ?? [], true)) {
        return ['section' => $key, 'item' => ''];
      }
    }
    return ['section' => '', 'item' => ''];
  }

  public function renderPluginPage()
  {
    $urlParams = !empty($this->getFrame()->core('request')->getServerVar('REQUEST_URI')) ? wp_parse_url($this->getFrame()->core('request')->getServerVar('REQUEST_URI')) : [];
    parse_str($urlParams['query'], $urlParams);
    $tab = !empty($urlParams['tab']) ? $urlParams['tab'] : 'dashboard';
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo $this->getFrame()->core('helper')->wpKses($this->_renderPluginPage($tab, $urlParams));
  }

  public function _renderPluginPage($tab, $urlParams)
  {
    $tabToModule = $this->getFrame()->core('moduleManager')->getTabToModuleMap();
    if (!empty($tabToModule[$tab])) {
      $this->getFrame()->getModule($tabToModule[$tab]);
    }
    $pages = apply_filters('ppsgen_module_pages', []);
    if (!empty($pages[$tab]) && is_callable($pages[$tab])) {
      $content = call_user_func($pages[$tab], $urlParams);
    } else {
      $content = '<h2>Module page not found for tab: ' . esc_html($tab) . '</h2>';
    }
    $html = $this->getView()->renderDashboardLayout([
      'tab' => $tab,
      'content' => $content,
    ]);
    return $html;
  }

  public function addAjaxSettings()
  {
    $tab = $this->getFrame()->isPluginAdminPage();
    $pluginAssetsUrl = PPSGEN_PLUGIN_URL . 'public/assets/';
    if ($tab) {
      wp_localize_script('ppsgen-backend', 'ppsgenAjax', [
        'url' => admin_url('admin-ajax.php'),
        'admin_url' => admin_url('admin.php'),
        'prefix' => 'ppsgen',
        'nonce' => wp_create_nonce('ppsgenAjaxNonce'),
        'maxlength' => max(10, (int) ini_get('max_input_vars')),
        'confirmDeleteText' => esc_html__('Are you sure you want to delete this object? This action cannot be undone.', 'popup-by-supsystic'),
        'confirmResetText' => esc_html__('Are you sure you want to reset this statistics data? This action cannot be undone.', 'popup-by-supsystic'),
        'confirmVerifyText' => esc_html__('Are you sure you want to verify this contact?', 'popup-by-supsystic'),
        'confirmVerifySubmitText' => esc_html__('Are you sure you want to verify this submit?', 'popup-by-supsystic'),
        'confirmVerifySubmitRewrite' => esc_html__('Would you like to overwrite the Contact’s field values from this submit?', 'popup-by-supsystic'),
        'links' => [
          'icon_list_url' => $pluginAssetsUrl . 'libs/ppsgensvg/',
          'add_form_template' => admin_url('admin.php?page=ppsgen&tab=template_add&template_type=form'),
          'add_popup_template' => admin_url('admin.php?page=ppsgen&tab=template_add&template_type=popup'),
          'add_email_template' => admin_url('admin.php?page=ppsgen&tab=template_add&template_type=email_template'),
        ],
        'background_assets' => function_exists('ppsgen_get_background_asset_choices') ? ppsgen_get_background_asset_choices() : [],
        'notice_statuses' => [
          'success' => [
            'edit' => esc_html__('Changes saved successfully.', 'popup-by-supsystic'),
            'delete' => esc_html__('Delete successful.', 'popup-by-supsystic'),
            'default' => esc_html__('Operation completed successfully.', 'popup-by-supsystic'),
          ],
          'error' => [
            'edit' => esc_html__('Error saving changes.', 'popup-by-supsystic'),
            'delete' => esc_html__('Error deleting.', 'popup-by-supsystic'),
            'default' => esc_html__('An error occurred.', 'popup-by-supsystic'),
          ],
          'warning' => [
            'edit' => esc_html__('Warning: changes not saved.', 'popup-by-supsystic'),
            'delete' => esc_html__('Warning: deletion not completed.', 'popup-by-supsystic'),
            'default' => esc_html__('Warning', 'popup-by-supsystic'),
          ],
        ],
        'cfvNotices' => [
          'required' => esc_html__('This field is required.', 'popup-by-supsystic'),
        ],
        'cfvInputMaskDef' => $this->getFrame()->core('component')->getInputMaskDef(),
        'legacy' => [
          'is_user' => function_exists('ppsgen_is_legacy_user') && ppsgen_is_legacy_user(),
          'is_active' => function_exists('ppsgen_is_legacy_active') && ppsgen_is_legacy_active(),
          'admin_url' => admin_url('admin.php?page=popup-wp-supsystic'),
        ],
      ]);
      wp_localize_script('ppsgen-backend-dashboard-tour', 'ppsgenTourData', $this->getDashboardTourData());
    }
  }

  protected function getDashboardTourData(): array
  {
    $adminBase = admin_url('admin.php?page=ppsgen');
    $makeUrl = static function (string $tab, array $extra = []) use ($adminBase): string {
      return add_query_arg(array_merge(['tab' => $tab], $extra), $adminBase);
    };
    $step = static function (string $tab, string $selector, string $title, string $text, string $placement = 'bottom', array $extra = []) use ($makeUrl): array {
      return array_merge([
        'tab' => $tab,
        'url' => $makeUrl($tab),
        'selector' => $selector,
        'title' => $title,
        'text' => $text,
        'placement' => $placement,
      ], $extra);
    };
    $editStep = static function (string $tab, string $selector, string $title, string $text, string $placement = 'bottom', array $extra = []): array {
      return array_merge([
        'tab' => $tab,
        'selector' => $selector,
        'title' => $title,
        'text' => $text,
        'placement' => $placement,
      ], $extra);
    };

    return [
      'default_tour_id' => 'dashboard',
      'active_tour_key' => 'ppsgen_active_tour_id',
      'active_step_key' => 'ppsgen_active_tour_step',
      'seen_prefix' => 'ppsgen_tour_seen_',
      'auto_start' => false,
      'auto_tour_map' => [
        'popup_edit' => 'popup_edit',
        'form_edit' => 'form_edit',
        'contact_edit' => 'contact_edit',
        'contact_import' => 'contact_import',
        'eca_template_edit' => 'eca_template_edit',
        'eca_chain_edit' => 'eca_chain_edit',
      ],
      'start_url' => $makeUrl('dashboard', ['ppsgen_tour' => '1', 'ppsgen_tour_step' => '0']),
      'finish_text' => __('Finish', 'popup-by-supsystic'),
      'next_text' => __('Next', 'popup-by-supsystic'),
      'prev_text' => __('Prev', 'popup-by-supsystic'),
      'close_text' => __('Close tutorial', 'popup-by-supsystic'),
      'tours' => [
        'dashboard' => [
          'start_url' => $makeUrl('dashboard'),
          'steps' => [
            $step('dashboard', '.ppsgenAboutHero', __('Start from the new marketing workspace', 'popup-by-supsystic'), __('This dashboard explains the new Customer Engagement System: popups, forms, CRM contacts, templates, mail configs, and email campaigns now work together from one admin panel.', 'popup-by-supsystic')),
            $step('dashboard', '.ppsgenAboutGrid', __('Four modules, one flow', 'popup-by-supsystic'), __('A visitor sees a popup, submits a form, becomes a CRM contact, and can enter an email campaign. The new plugin is designed around that complete conversion path.', 'popup-by-supsystic'), 'top'),
            $step('dashboard', '.ppsgenDashNavigationWrapper nav', __('Use the left navigation to move through the workflow', 'popup-by-supsystic'), __('The navigation exposes active modules and their subpages. Legacy users can still manage the old admin from Dashboard Options while building new flows here.', 'popup-by-supsystic'), 'right'),
            $step('dashboard_modules', '.ppsgenModulesListWrapper', __('Everything is on', 'popup-by-supsystic'), __('CRM, forms, popups, email campaigns, files and the PRO extensions are all ready: nothing to switch on. Each card says what the part does.', 'popup-by-supsystic'), 'top'),
            $step('template_add', '.ppsgenTemplateGrid', __('Start from templates when you want speed', 'popup-by-supsystic'), __('Templates give users a ready structure for popups, forms, and emails. Choose a layout, name it, and then customize it in the builder.', 'popup-by-supsystic'), 'top', ['url' => $makeUrl('template_add', ['template_type' => 'popup'])]),
            $step('contact_list', '.ppsgenModuleContactTableList, .ppsgenBulkAssignTagsScope', __('Contacts are the center of the system', 'popup-by-supsystic'), __('The CRM stores leads, tags, custom fields, verification status, imports, exports, and engagement activity so follow-up can be based on real contact data.', 'popup-by-supsystic'), 'top'),
            $step('form_list', '.ppsgenModuleFormTableList, .ppsgenTableListTopButtons', __('Forms collect structured data', 'popup-by-supsystic'), __('Forms can create or update contacts, collect custom fields, show validation, use templates, and connect submits directly to CRM workflows.', 'popup-by-supsystic'), 'top'),
            $step('popup_list', '.ppsgenModulePopupTableList, .ppsgenTableListTopButtons', __('Popups become conversion entry points', 'popup-by-supsystic'), __('The popup builder includes responsive design, targeting controls, form blocks, statistics, custom code, and reusable templates for campaign launches.', 'popup-by-supsystic'), 'top'),
            $step('eca_chains', '.ppsgenModulechainTableList, .ppsgenTableListTopButtons', __('Email campaigns continue the conversation', 'popup-by-supsystic'), __('Campaign chains, flows, waits, logs, opens, clicks, and templates let the plugin follow up after a submit without leaving WordPress.', 'popup-by-supsystic'), 'top'),
            $step('dashboard_mail_configs', '.ppsgenOptionsWrapper, .ppsgenModuleTableList, .ppsgenModulePageTitleWrapper', __('Mail configs control delivery identities', 'popup-by-supsystic'), __('SMTP / IMAP configs let users manage multiple mail identities, provider settings, daily limits, and reply handling for campaigns and notifications.', 'popup-by-supsystic'), 'top'),
          ],
        ],
        'popup_module' => [
          'start_url' => $makeUrl('popup_overview'),
          'steps' => [
            $step('popup_overview', '.overviewContentStyle', __('Popup module overview', 'popup-by-supsystic'), __('Popups are the visible campaign entry point: they can show offers, embed forms, collect clicks, and send visitors into the CRM and email workflow.', 'popup-by-supsystic')),
            $step('popup_list', '.ppsgenTableListTopButtons', __('Create and manage popups', 'popup-by-supsystic'), __('Use Add to start from a popup template, duplicate proven popups, delete old variants, and keep the list clean while testing campaigns.', 'popup-by-supsystic'), 'bottom'),
            $step('popup_list', '.ppsgenModulePopupTableList', __('Read popup performance quickly', 'popup-by-supsystic'), __('The list shows status, dates, views, unique views, CTR, actions, submits, bounce rate, and average time on screen so you can spot weak popups fast.', 'popup-by-supsystic'), 'top'),
            $step('template_add', '.ppsgenTemplateGrid', __('Pick a popup template', 'popup-by-supsystic'), __('Choose a ready popup layout, use the preview magnifier to inspect details, name it, and then open the builder for final design and targeting.', 'popup-by-supsystic'), 'top', ['url' => $makeUrl('template_add', ['template_type' => 'popup'])]),
            $step('popup_edit', '.ppsgenModulePageTitleWrapper', __('The popup editor is the main workspace', 'popup-by-supsystic'), __('Here you edit content, design, display logic, statistics, and PRO custom code. First-time popup edit pages also launch the detailed builder tutorial automatically.', 'popup-by-supsystic'), 'bottom'),
          ],
        ],
        'popup_edit' => [
          'steps' => [
            $editStep('popup_edit', '.ppsgenModulePageTitleWrapper', __('Popup title, shortcode, preview, and save', 'popup-by-supsystic'), __('The header shows the popup name and shortcode when the popup is saved. Use Load Preview to render the current state and Save before placing it on the site.', 'popup-by-supsystic')),
            $editStep('popup_edit', '.ppsgenObjEditTabsButtons', __('Work through the popup tabs', 'popup-by-supsystic'), __('Template controls the popup content, Design controls visual styling, Options controls triggers and targeting, Stats shows performance, and PRO tabs add custom CSS/JS.', 'popup-by-supsystic'), 'bottom'),
            $editStep('popup_edit', '.ppsgenObjEditTabButton[data-tab="template"]', __('Build popup content from elements', 'popup-by-supsystic'), __('The Template tab is where rows, columns, titles, text, buttons, icons, dividers, iframes, and embedded CES Forms are added to the popup.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'template']),
            $editStep('popup_edit', '.ppsgenCfbAddFieldWrapper', __('Choose an element and add it', 'popup-by-supsystic'), __('Select an element type, add it to the popup, then drag it into the needed row or column. Rows and columns create the layout structure.', 'popup-by-supsystic'), 'right', ['inner_tab' => 'template']),
            $editStep('popup_edit', '.ppsgenCfbFieldsWrapper', __('Arrange the layout visually', 'popup-by-supsystic'), __('Drag elements to reorder them. Click any element to open its settings in the right panel, including spacing, alignment, visibility, typography, and links.', 'popup-by-supsystic'), 'top', ['inner_tab' => 'template']),
            $editStep('popup_edit', '.ppsgenCfbFieldsWrapperSizeChanger', __('Tune desktop, tablet, and mobile rules', 'popup-by-supsystic'), __('Use the screen buttons to preview and edit responsive column sizes. The eye toggle exposes field visibility rules by screen size.', 'popup-by-supsystic'), 'right', ['inner_tab' => 'template']),
            $editStep('popup_edit', '.ppsgenObjEditTabButton[data-tab="design"]', __('Design the overlay and popup container', 'popup-by-supsystic'), __('The Design tab controls overlay color or image, popup background, borders, size, positioning, animation, Google fonts, and scrollable popup styling.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'design']),
            $editStep('popup_edit', '.ppsgenObjEditTabButton[data-tab="options"]', __('Set when and where the popup appears', 'popup-by-supsystic'), __('Options define the trigger: page load, click, scroll, exit intent, bottom of page, and PRO behavioral conditions. This is where targeting and frequency rules live.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'options']),
            $editStep('popup_edit', '.ppsgenObjEditTabButton[data-tab="stats"]', __('Use stats to improve conversion', 'popup-by-supsystic'), __('After the popup runs, the Stats tab helps compare views, actions, submits, bounce, and engagement over time.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'stats']),
            $editStep('popup_edit', '.ppsgenLoadPreview, .ppsgenObjEditSaveBtn', __('Preview, then save', 'popup-by-supsystic'), __('Load Preview is for visual checking before publishing. Save writes the current tab settings, content order, custom code, and design options to the database.', 'popup-by-supsystic'), 'left'),
          ],
        ],
        'form_module' => [
          'start_url' => $makeUrl('form_overview'),
          'steps' => [
            $step('form_overview', '.overviewContentStyle', __('Form module overview', 'popup-by-supsystic'), __('Forms collect structured visitor data and can create or update CRM contacts, save submits, verify leads, and trigger email campaign entry.', 'popup-by-supsystic')),
            $step('form_list', '.ppsgenTableListTopButtons', __('Create, duplicate, and remove forms', 'popup-by-supsystic'), __('Use Add to start from a template, duplicate forms for A/B variants, and delete obsolete forms when a funnel changes.', 'popup-by-supsystic')),
            $step('form_list', '.ppsgenModuleFormTableList', __('Review form performance', 'popup-by-supsystic'), __('The form list includes views, submits, success count, errors, CTR, and success per view, which helps find forms that need design or validation changes.', 'popup-by-supsystic'), 'top'),
            $step('template_add', '.ppsgenTemplateGrid', __('Start from a form template', 'popup-by-supsystic'), __('Templates create the initial field structure quickly. After installation, open the form editor to connect CRM fields and final options.', 'popup-by-supsystic'), 'top', ['url' => $makeUrl('template_add', ['template_type' => 'form'])]),
            $step('form_edit', '.ppsgenModulePageTitleWrapper', __('Open the detailed form builder', 'popup-by-supsystic'), __('The form editor tutorial starts automatically on the first visit and explains fields, design, form logic, submits, preview, and saving.', 'popup-by-supsystic')),
          ],
        ],
        'form_edit' => [
          'steps' => [
            $editStep('form_edit', '.ppsgenModulePageTitleWrapper', __('Form title, shortcode, preview, and save', 'popup-by-supsystic'), __('The header gives the shortcode after saving. Load Preview renders the current form, and Save stores fields, design, options, and custom code.', 'popup-by-supsystic')),
            $editStep('form_edit', '.ppsgenObjEditTabsButtons', __('The form editor has four core tabs', 'popup-by-supsystic'), __('Fields builds the form, Design styles it, Options controls logic and actions, and Submits stores responses for contact-related forms.', 'popup-by-supsystic')),
            $editStep('form_edit', '.ppsgenCfbAddContactFieldList, .ppsgenCfbAddContactFieldBtn', __('Add CRM contact fields', 'popup-by-supsystic'), __('Contact fields come from the Contacts module. Adding them to the form decides what customer data this form collects or updates.', 'popup-by-supsystic'), 'right', ['inner_tab' => 'fields']),
            $editStep('form_edit', '.ppsgenCfbAddOtherFieldList, .ppsgenCfbAddOtherFieldBtn', __('Add special form elements', 'popup-by-supsystic'), __('Special fields add submit buttons, captcha, titles, descriptions, dividers, and layout helpers that are not stored as CRM data.', 'popup-by-supsystic'), 'right', ['inner_tab' => 'fields']),
            $editStep('form_edit', '.ppsgenCfbFieldsWrapper', __('Order fields and choose field settings', 'popup-by-supsystic'), __('Drag fields to change order. Click a field to edit label, placeholder, validation, default values, styles, visibility, and PRO field behavior.', 'popup-by-supsystic'), 'top', ['inner_tab' => 'fields']),
            $editStep('form_edit', '.ppsgenCfbFieldsWrapperSizeChanger', __('Check responsive columns', 'popup-by-supsystic'), __('Desktop, tablet, and mobile controls let one form keep a different column layout on each screen size without separate forms.', 'popup-by-supsystic'), 'right', ['inner_tab' => 'fields']),
            $editStep('form_edit', '.ppsgenObjEditTabButton[data-tab="design"]', __('Style the form globally', 'popup-by-supsystic'), __('Design controls the form container, background, borders, spacing, typography, Google fonts, and default field appearance.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'design']),
            $editStep('form_edit', '.ppsgenObjEditTabButton[data-tab="options"]', __('Choose what the form does after submit', 'popup-by-supsystic'), __('Options define the form type, restrictions, success behavior, contact creation or identification, tags, submit saving, notifications, and campaign triggers.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'options']),
            $editStep('form_edit', '.ppsgenObjEditTabButton[data-tab="submits"]', __('Review saved submits', 'popup-by-supsystic'), __('The Submits tab is available for saved contact-related forms and helps verify, inspect, and connect submissions to CRM contacts.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'submits']),
            $editStep('form_edit', '.ppsgenLoadPreview, .ppsgenObjEditSaveBtn', __('Preview before placing the shortcode', 'popup-by-supsystic'), __('Preview checks field layout and custom styling. Save first, then place the shortcode in a page, popup, widget, or builder block.', 'popup-by-supsystic'), 'left'),
          ],
        ],
        'contact_module' => [
          'start_url' => $makeUrl('contact_overview'),
          'steps' => [
            $step('contact_overview', '.overviewContentStyle', __('Contacts module overview', 'popup-by-supsystic'), __('Contacts are the CRM layer: fields, tags, verification, activity, submits, campaign state, imports, exports, and engagement are kept together.', 'popup-by-supsystic')),
            $step('contact_list', '.ppsgenTableListTopButtons', __('List actions for CRM work', 'popup-by-supsystic'), __('Add creates a contact, Export downloads selected data, and bulk tag actions let you segment contacts without opening each profile.', 'popup-by-supsystic')),
            $step('contact_list', '.ppsgenSelectFilterColumnsWrapper', __('Choose visible CRM columns', 'popup-by-supsystic'), __('Select Specific Contact Fields controls which custom fields appear in the table, so large databases stay readable.', 'popup-by-supsystic'), 'left'),
            $step('contact_list', '.ppsgenModuleContactTableList', __('Filter, sort, and open contact profiles', 'popup-by-supsystic'), __('Use filters for tags, fields, user, verification, and dates. Activity sorting brings the most recently engaged or replied contacts to the top.', 'popup-by-supsystic'), 'top'),
            $step('contact_list', '.ppsgenContactEngagementMini', __('Read engagement without opening the contact', 'popup-by-supsystic'), __('The expanded row summarizes form submits, email state, opens, clicks, active flows, WooCommerce stats, and last activity.', 'popup-by-supsystic'), 'top'),
            $step('contact_import', '.ppsgenObjEditWrapper', __('Import contacts when starting from existing data', 'popup-by-supsystic'), __('The import page can generate contacts from WordPress users, WooCommerce customers, or a CSV file with duplicate handling and tags.', 'popup-by-supsystic'), 'top'),
          ],
        ],
        'contact_edit' => [
          'steps' => [
            $editStep('contact_edit', '.ppsgenModulePageTitleWrapper', __('Contact header and save button', 'popup-by-supsystic'), __('The contact header shows verification, email, tags, engagement score, incoming email attention, and the Save button for profile changes.', 'popup-by-supsystic')),
            $editStep('contact_edit', '.ppsgenObjEditTabsButtons', __('Each contact has operational tabs', 'popup-by-supsystic'), __('Fields stores CRM values, Tags manages segments, Options controls the contact state, Stats summarizes engagement, Logs shows history, and Email Chat handles replies.', 'popup-by-supsystic')),
            $editStep('contact_edit', '.ppsgenObjEditTabButton[data-tab="contact_field"]', __('Edit CRM field values', 'popup-by-supsystic'), __('The Fields tab is the contact profile itself. These values can be filled manually, imported, submitted by forms, or used by email campaign conditions.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'contact_field']),
            $editStep('contact_edit', '.ppsgenObjEditTabButton[data-tab="contact_tag"]', __('Assign tags for segmentation', 'popup-by-supsystic'), __('Tags are reusable labels for campaigns, form logic, popup targeting, imports, exports, and manual follow-up.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'contact_tag']),
            $editStep('contact_edit', '.ppsgenObjEditTabButton[data-tab="email_campaigns"]', __('See related email campaigns', 'popup-by-supsystic'), __('When Campaigns are switched on, this tab shows which campaigns and flows are connected to the contact and what state they are in.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'email_campaigns']),
            $editStep('contact_edit', '.ppsgenObjEditTabButton[data-tab="email_chat"]', __('Handle incoming and outgoing email', 'popup-by-supsystic'), __('Email Chat uses configured mail identities to reply from WordPress and keep the conversation attached to the contact timeline.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'email_chat']),
            $editStep('contact_edit', '.ppsgenObjEditTabButton[data-tab="stats"]', __('Measure contact health', 'popup-by-supsystic'), __('Stats combine form submits, email opens, clicks, flow progress, incoming email, WooCommerce activity, and lead temperature.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'stats']),
            $editStep('contact_edit', '.ppsgenObjEditSaveBtn', __('Save after manual CRM changes', 'popup-by-supsystic'), __('Save writes field values, tags, options, and manual changes so the rest of the toolkit can use the updated contact data.', 'popup-by-supsystic'), 'left'),
          ],
        ],
        'contact_import' => [
          'steps' => [
            $editStep('contact_import', '.ppsgenModulePageTitleWrapper', __('Import contacts from several sources', 'popup-by-supsystic'), __('Use this page when contacts already exist in WordPress, WooCommerce, or a CSV file and need to be moved into the CRM.', 'popup-by-supsystic')),
            $editStep('contact_import', '.ppsgenObjEditTabsButtons', __('Choose the import source', 'popup-by-supsystic'), __('WordPress user import maps user fields, WooCommerce import maps customer data, and CSV import reads an uploaded file.', 'popup-by-supsystic')),
            $editStep('contact_import', '#ppsgenGenerateContactSubmitForm, .ppsgenObjEditTab[data-tab="generate_contact"]', __('Map WordPress users into CRM fields', 'popup-by-supsystic'), __('Select which contact field should receive email, nickname, display name, role, and tags, then generate contacts from existing users.', 'popup-by-supsystic'), 'top', ['inner_tab' => 'generate_contact']),
            $editStep('contact_import', '.ppsgenContactAutoImportToggleBtn', __('Optional automatic WordPress user import', 'popup-by-supsystic'), __('The auto-import toggle keeps new WordPress users synchronized with the CRM using the mapping selected on this tab.', 'popup-by-supsystic'), 'top', ['inner_tab' => 'generate_contact']),
            $editStep('contact_import', '#ppsgenCsvContactSubmitForm, .ppsgenObjEditTab[data-tab="import_csv"]', __('Import from CSV', 'popup-by-supsystic'), __('CSV import supports duplicate logic and optional tags. Use the example file to keep delimiter and encoding compatible.', 'popup-by-supsystic'), 'top', ['inner_tab' => 'import_csv']),
            $editStep('contact_import', '.ppsgenCsvContactSubmitBtn', __('Run the import after mapping', 'popup-by-supsystic'), __('After choosing the file, duplicate behavior, and tags, Import Contacts creates or updates CRM rows and keeps field values connected.', 'popup-by-supsystic'), 'top', ['inner_tab' => 'import_csv']),
            $step('contact_list', '.ppsgenTableListContactExport', __('Export contacts from the list page', 'popup-by-supsystic'), __('Export is managed from Contacts List. Select contacts or apply filters, then use Export to download CRM data for backup or migration.', 'popup-by-supsystic'), 'bottom'),
          ],
        ],
        'eca_module' => [
          'start_url' => $makeUrl('eca_overview'),
          'steps' => [
            $step('eca_overview', '.overviewContentStyle', __('Email Campaigns overview', 'popup-by-supsystic'), __('Campaigns send newsletters and automated sequences based on contact data, tags, delays, conditions, reusable email templates, and queue processing.', 'popup-by-supsystic')),
            $step('eca_templates', '.ppsgenTableListTopButtons', __('Create reusable email templates', 'popup-by-supsystic'), __('Templates define the outer email layout. Campaign steps inject their own content into the required Email Step/Campaign Content element.', 'popup-by-supsystic')),
            $step('eca_templates', '.ppsgenModuleTemplateTableList', __('Manage template versions', 'popup-by-supsystic'), __('Edit, duplicate, delete, and enable templates here. Updating a linked template can regenerate related campaign step emails.', 'popup-by-supsystic'), 'top'),
            $step('eca_chains', '.ppsgenTableListTopButtons', __('Create campaign chains', 'popup-by-supsystic'), __('Campaigns are automation containers. Each campaign can contain one or more email steps, conditions, delays, and contact entry rules.', 'popup-by-supsystic')),
            $step('eca_chains', '.ppsgenModulechainTableList', __('Read campaign health from the list', 'popup-by-supsystic'), __('The chain list shows processing state, finished contacts, exits, unsubscribes, total emails, opens, clicks, and suspicious tracking signals.', 'popup-by-supsystic'), 'top'),
            $step('eca_flows', '.ppsgenTableList, .ppsgenModulePageTitleWrapper', __('Monitor active flows', 'popup-by-supsystic'), __('Flows show where each contact currently sits inside a campaign and when the next run is scheduled.', 'popup-by-supsystic'), 'top'),
            $step('eca_flows_logs', '.ppsgenTableList, .ppsgenModulePageTitleWrapper', __('Audit delivery logs', 'popup-by-supsystic'), __('Flow Logs explain what the automation did: processed steps, skipped conditions, exits, errors, and queue behavior.', 'popup-by-supsystic'), 'top'),
            $step('eca_step_events', '.ppsgenTableList, .ppsgenModulePageTitleWrapper', __('Review opens and clicks', 'popup-by-supsystic'), __('Email Events show engagement tracking, including opens, clicks, user agent, referrer, and suspicious activity signals.', 'popup-by-supsystic'), 'top'),
          ],
        ],
        'eca_template_edit' => [
          'steps' => [
            $editStep('eca_template_edit', '.ppsgenModulePageTitleWrapper', __('Template editor header', 'popup-by-supsystic'), __('Use Load Preview to render the email frame and Save to store structure, global design, and options.', 'popup-by-supsystic')),
            $editStep('eca_template_edit', '.ppsgenObjEditTabsButtons', __('Template, options, and design', 'popup-by-supsystic'), __('Template builds the email layout, Options controls template-level settings, and Design defines global email typography, spacing, and colors.', 'popup-by-supsystic')),
            $editStep('eca_template_edit', '.ppsgenCfbAddFieldWrapper', __('Add email-safe layout elements', 'popup-by-supsystic'), __('Build emails in order: Row, Column, then content elements. Email clients are stricter than browsers, so this builder keeps structure table-friendly.', 'popup-by-supsystic'), 'right', ['inner_tab' => 'template']),
            $editStep('eca_template_edit', '.ppsgenCfbFieldsWrapper', __('Keep required email placeholders', 'popup-by-supsystic'), __('Every campaign template should include Email Step/Campaign Content and Unsubscribe. The campaign step content is injected into that placeholder before sending.', 'popup-by-supsystic'), 'top', ['inner_tab' => 'template']),
            $editStep('eca_template_edit', '.ppsgenTemplateFieldsRight, .ppsgenCffOptionContainer', __('Edit selected element options', 'popup-by-supsystic'), __('Click an element to adjust width, spacing, colors, text, image source, links, and other options in the right settings panel.', 'popup-by-supsystic'), 'left', ['inner_tab' => 'template']),
            $editStep('eca_template_edit', '.ppsgenObjEditTabButton[data-tab="design"]', __('Set default email styling', 'popup-by-supsystic'), __('Design applies default font, text color, background, body width, and spacing used by the email template unless an element overrides it.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'design']),
            $editStep('eca_template_edit', '.ppsgenLoadTemplatePreview, .ppsgenObjEditSaveBtn', __('Preview the generated email', 'popup-by-supsystic'), __('Always preview email templates after changing rows, images, links, or required elements so campaigns inherit a valid layout.', 'popup-by-supsystic'), 'left'),
          ],
        ],
        'eca_chain_edit' => [
          'steps' => [
            $editStep('eca_chain_edit', '.ppsgenModulePageTitleWrapper', __('Campaign header and delivery status', 'popup-by-supsystic'), __('The header shows the campaign, server time, next CRON runs, queue size, and mail limit status so you can diagnose delivery timing.', 'popup-by-supsystic')),
            $editStep('eca_chain_edit', '.ppsgenObjEditTabsButtons', __('Campaign tabs control the whole automation', 'popup-by-supsystic'), __('Emails & Steps edits the sequence, Options controls entry and exit rules, Contacts shows assigned contacts, and Stats summarizes performance.', 'popup-by-supsystic')),
            $editStep('eca_chain_edit', '.ppsgenChainStepsContainer', __('Campaign steps are the email timeline', 'popup-by-supsystic'), __('Each step is one email in the campaign. Select a step to edit content and conditions, drag to reorder, or add another step for a longer sequence.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'steps']),
            $editStep('eca_chain_edit', '.ppsgenChainStepsBtns', __('Add or remove email steps', 'popup-by-supsystic'), __('Add New Step creates another email. Delete Selected removes the chosen step, so use it carefully after checking linked stats or live flows.', 'popup-by-supsystic'), 'top', ['inner_tab' => 'steps']),
            $editStep('eca_chain_edit', '.ppsgenChainStepBtns', __('Step tabs: content, options, and stats', 'popup-by-supsystic'), __('Template & Content edits the message, Options controls subject, delay, tags and false-condition behavior, and Stats shows how the step performed.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'steps']),
            $editStep('eca_chain_edit', '.ppsgenLoadChainPreview, .ppsgenChainStepBtnSave', __('Preview and save the current step', 'popup-by-supsystic'), __('Load Preview renders the selected email using the chosen template. Save Current Step writes only the active step, not the whole campaign options tab.', 'popup-by-supsystic'), 'left', ['inner_tab' => 'steps']),
            $editStep('eca_chain_edit', '.ppsgenObjEditTabButton[data-tab="options"]', __('Define who enters and exits the campaign', 'popup-by-supsystic'), __('Campaign Options set active state, template, mail config, verification rules, required tags, forbidden tags, field conditions, and exit conditions.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'options']),
            $editStep('eca_chain_edit', '.ppsgenChainOptionsBtnSave, .ppsgenChainOptionsBtnApplyChain', __('Save options, then apply to contacts', 'popup-by-supsystic'), __('Save Campaign Options stores the rules. Apply Campaign to Contacts scans existing contacts and starts flows for contacts that match the entry conditions.', 'popup-by-supsystic'), 'top', ['inner_tab' => 'options']),
            $editStep('eca_chain_edit', '.ppsgenObjEditTabButton[data-tab="contacts"]', __('Review contacts in this campaign', 'popup-by-supsystic'), __('The Contacts tab shows contacts currently related to this campaign so you can inspect state and activity without leaving the automation.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'contacts']),
            $editStep('eca_chain_edit', '.ppsgenObjEditTabButton[data-tab="stats"]', __('Use campaign stats after launch', 'popup-by-supsystic'), __('Stats combines flow totals, processing state, delivery results, opens, clicks, suspicious activity, exits, and unsubscribe behavior.', 'popup-by-supsystic'), 'bottom', ['inner_tab' => 'stats']),
          ],
        ],
      ],
    ];
  }

  public function addBackendThemeBodyClass($classes)
  {
    if (!$this->getFrame()->isPluginAdminPage()) {
      return $classes;
    }
    $classes .= ' ppsgen-ui';
    // CES 2.3.0: Free (no PRO tools in the editors): PRO settings show the PRO chip and "Needs PRO" on Save
    $proTools = $this->getFrame()->getModule('ecaExt') && !(function_exists('ppsgen_is_pro_editing_restricted') && ppsgen_is_pro_editing_restricted());
    if (!$proTools) {
      $classes .= ' cesNoPro';
    }
    $cookieTheme = !empty($_COOKIE['ppsgen_backend_theme']) ? sanitize_key(wp_unslash($_COOKIE['ppsgen_backend_theme'])) : '';
    if ($cookieTheme === 'dark') {
      $classes .= ' ppsgen-theme-dark';
    }
    return $classes;
  }

  public function printBackendThemeInitScript()
  {
    if (!$this->getFrame()->isPluginAdminPage()) {
      return;
    }
    ?>
    <script>
      (function () {
        var storageKey = 'ppsgen_backend_theme';
        var className = 'ppsgen-theme-dark';
        var docEl = document.documentElement;
        var cookieMatch = document.cookie.match(/(?:^|; )ppsgen_backend_theme=([^;]+)/);
        var cookieTheme = cookieMatch ? decodeURIComponent(cookieMatch[1]) : '';
        var storedTheme = '';
        try {
          storedTheme = window.localStorage.getItem(storageKey) || '';
        } catch (e) {}
        var theme = cookieTheme || storedTheme;
        if (theme === 'dark') {
          docEl.classList.add(className);
          window.addEventListener('DOMContentLoaded', function () {
            document.body.classList.add(className);
          });
          if (!cookieTheme) {
            document.cookie = 'ppsgen_backend_theme=dark; path=/; max-age=' + (60 * 60 * 24 * 365);
          }
        }
      })();
    </script>
    <?php
  }

  public function registerModuleNavigation($data)
  {
    $new = [
      'title' => 'Overview',
      'slug' => 'dashboard',
      'icon' => 'dashicons dashicons-admin-home',
    ];
    $data[] = $new;
    $new = [
      'title' => 'Modules',
      'slug' => 'dashboard_modules',
      'icon' => 'dashicons dashicons-admin-generic',
    ];
    $data[] = $new;
    if (function_exists('ppsgen_is_legacy_user') && ppsgen_is_legacy_user()) {
      $new = [
        'title' => 'Options',
        'slug' => 'dashboard_options',
        'icon' => 'dashicons dashicons-admin-settings',
      ];
      $data[] = $new;
    }
    $new = [
      'title' => 'SMTP / IMAP',
      'slug' => 'dashboard_mail_configs',
      'icon' => 'dashicons dashicons-email-alt2',
    ];
    $data[] = $new;
    $new = [
      'title' => 'Files',
      'slug' => 'dashboard_files_pro',
      'icon' => 'dashicons dashicons-media-archive',
    ];
    $data[] = $new;
    return $data;
  }

  public function registerModulePages($pages)
  {
    $pages['dashboard'] = [$this->getView(), 'renderDashboardHome'];
    $pages['dashboard_modules'] = [$this->getView(), 'renderDashboardModules'];
    $pages['dashboard_options'] = [$this->getView(), 'renderDashboardOptions'];
    $pages['settings_language'] = [$this->getView(), 'renderDashboardOptions'];
    $pages['dashboard_mail_configs'] = [$this->getView(), 'renderDashboardMailConfigs'];
    $pages['dashboard_mail_config_edit'] = [$this->getView(), 'renderDashboardMailConfigEdit'];
    $pages['dashboard_files_pro'] = [$this->getView(), 'renderDashboardFilesPro'];
    $pages['settings_pro'] = [$this->getView(), 'renderSettingsPro'];
    $pages['settings_classic'] = [$this->getView(), 'renderSettingsClassic'];
    $pages['settings_usage'] = [$this->getView(), 'renderSettingsUsage'];
    $pages['settings_brand'] = [$this->getView(), 'renderSettingsBrand'];
    $pages['report_popups'] = [$this->getView(), 'renderReportPopups'];
    $pages['plays'] = [$this->getView(), 'renderPlays'];
    $pages['play_setup'] = [$this->getView(), 'renderPlaySetup'];
    $pages['play_review'] = [$this->getView(), 'renderPlayReview'];
    $pages['play_summary'] = [$this->getView(), 'renderPlaySummary'];
    $pages['report_forms'] = [$this->getView(), 'renderReportForms'];
    return $pages;
  }

  public function registerModuleTabMap($tabs)
  {
    $tabs['dashboard'] = 'dashboard';
    $tabs['dashboard_modules'] = 'dashboard';
    $tabs['dashboard_options'] = 'dashboard';
    $tabs['settings_language'] = 'dashboard';
    $tabs['dashboard_mail_configs'] = 'dashboard';
    $tabs['dashboard_mail_config_edit'] = 'dashboard';
    $tabs['dashboard_files_pro'] = 'dashboard';
    $tabs['settings_pro'] = 'dashboard';
    $tabs['settings_classic'] = 'dashboard';
    $tabs['settings_usage'] = 'dashboard';
    $tabs['settings_brand'] = 'dashboard';
    $tabs['report_popups'] = 'dashboard';
    $tabs['plays'] = 'dashboard';
    $tabs['play_setup'] = 'dashboard';
    $tabs['play_review'] = 'dashboard';
    $tabs['play_summary'] = 'dashboard';
    $tabs['report_forms'] = 'dashboard';
    return $tabs;
  }

  public function registerModulePageMeta($data)
  {
    $data['dashboard'] = [
      'page_title' => __('Home', 'popup-by-supsystic'),
      'admin_title' => __('Home', 'popup-by-supsystic'),
      'menu_title' => __('Home', 'popup-by-supsystic'),
    ];
    $data['dashboard_modules'] = [
      'page_title' => __('Features', 'popup-by-supsystic'),
      'admin_title' => __('Features', 'popup-by-supsystic'),
      'menu_title' => __('Features', 'popup-by-supsystic'),
    ];
    $data['dashboard_options'] = [
      'page_title' => __('Plugin language', 'popup-by-supsystic'),
      'admin_title' => __('Plugin language', 'popup-by-supsystic'),
      'menu_title' => __('Plugin language', 'popup-by-supsystic'),
    ];
    $data['settings_language'] = $data['dashboard_options'];
    $data['dashboard_mail_configs'] = [
      'page_title' => __('Email sending', 'popup-by-supsystic'),
      'admin_title' => __('Email sending', 'popup-by-supsystic'),
      'menu_title' => __('Email sending', 'popup-by-supsystic'),
    ];
    $data['settings_pro'] = [
      'page_title' => __('Licence & PRO', 'popup-by-supsystic'),
      'admin_title' => __('Licence & PRO', 'popup-by-supsystic'),
      'menu_title' => __('Licence & PRO', 'popup-by-supsystic'),
    ];
    $data['plays'] = [
      'page_title' => __('Plays', 'popup-by-supsystic'),
      'admin_title' => __('Plays', 'popup-by-supsystic'),
      'menu_title' => __('Plays', 'popup-by-supsystic'),
    ];
    $data['play_setup'] = [
      'page_title' => __('Set up a play', 'popup-by-supsystic'),
      'admin_title' => __('Set up a play', 'popup-by-supsystic'),
    ];
    $data['play_review'] = [
      'page_title' => __("Review what we'll build", 'popup-by-supsystic'),
      'admin_title' => __("Review what we'll build", 'popup-by-supsystic'),
    ];
    $data['play_summary'] = [
      'page_title' => __('Play summary', 'popup-by-supsystic'),
      'admin_title' => __('Play summary', 'popup-by-supsystic'),
    ];
    $data['report_popups'] = [
      'page_title' => __('Popup report', 'popup-by-supsystic'),
      'admin_title' => __('Popup report', 'popup-by-supsystic'),
      'menu_title' => __('Popups', 'popup-by-supsystic'),
    ];
    $data['report_forms'] = [
      'page_title' => __('Form report', 'popup-by-supsystic'),
      'admin_title' => __('Form report', 'popup-by-supsystic'),
      'menu_title' => __('Forms', 'popup-by-supsystic'),
    ];
    $data['settings_usage'] = [
      'page_title' => __('Usage data', 'popup-by-supsystic'),
      'admin_title' => __('Usage data', 'popup-by-supsystic'),
      'menu_title' => __('Usage data', 'popup-by-supsystic'),
    ];
    $data['settings_brand'] = [
      'page_title' => __('Brand kit', 'popup-by-supsystic'),
      'admin_title' => __('Brand kit', 'popup-by-supsystic'),
      'menu_title' => __('Brand kit', 'popup-by-supsystic'),
    ];
    $data['settings_classic'] = [
      'page_title' => __('Classic PopUp', 'popup-by-supsystic'),
      'admin_title' => __('Classic PopUp', 'popup-by-supsystic'),
      'menu_title' => __('Classic PopUp', 'popup-by-supsystic'),
    ];
    $data['dashboard_mail_config_edit'] = [
      'page_title' => __('Mail Config', 'popup-by-supsystic'),
      'page_title_callback' => [$this, 'getDashboardMailConfigEditPageTitle'],
      'admin_title_callback' => [$this, 'getDashboardMailConfigEditPageTitle'],
    ];
    $data['dashboard_files_pro'] = [
      'page_title' => __('Files', 'popup-by-supsystic'),
      // the browser tab title has no room for the chip
      'admin_title' => __('Files — CES PRO', 'popup-by-supsystic'),
      'menu_title' => __('Files', 'popup-by-supsystic'),
    ];
    return $data;
  }

  // Plain words in page titles: Automation instead of Campaign/Chain, no "Flow" or "ECA"
  public function relabelModulePageMeta($data)
  {
    $labels = [
      'eca_overview' => __('How campaigns work', 'popup-by-supsystic'),
      'eca_chains' => __('Automations', 'popup-by-supsystic'),
      'eca_chain_edit' => __('Automation', 'popup-by-supsystic'),
      'eca_templates' => __('Email templates', 'popup-by-supsystic'),
      'eca_template_edit' => __('Email template', 'popup-by-supsystic'),
      'eca_flows' => __('People in automations', 'popup-by-supsystic'),
      'eca_flows_logs' => __('Logs & scheduled tasks', 'popup-by-supsystic'),
      'eca_step_events' => __('Email activity', 'popup-by-supsystic'),
      'eca_conversions' => __('Conversions', 'popup-by-supsystic'),
      'eca_options' => __('Campaign defaults', 'popup-by-supsystic'),
      'popup_options' => __('Popup defaults', 'popup-by-supsystic'),
      'form_options' => __('Form defaults', 'popup-by-supsystic'),
      'contact_options' => __('Contact defaults', 'popup-by-supsystic'),
      'contact_field' => __('Contact fields', 'popup-by-supsystic'),
      'license_overview' => __('Licence & PRO', 'popup-by-supsystic'),
    ];
    foreach ($labels as $tab => $label) {
      $meta = isset($data[$tab]) && is_array($data[$tab]) ? $data[$tab] : [];
      // Edit pages keep their dynamic title callbacks (they include the item name)
      $meta['page_title'] = $label;
      $meta['menu_title'] = $label;
      if (empty($meta['admin_title_callback'])) {
        $meta['admin_title'] = $label;
      }
      $data[$tab] = $meta;
    }
    return $data;
  }

  public function getDashboardMailConfigEditPageTitle(): string
  {
    $configId = (int) $this->getFrame()->core('request')->getVar('id');
    if ($configId > 0) {
      $mailConfig = $this->getModel()->getMailConfigById($configId);
      if (!empty($mailConfig['name'])) {
        return sprintf(
          /* translators: %s: mail config name */
          __('Edit Mail Config: %s', 'popup-by-supsystic'),
          (string) $mailConfig['name']
        );
      }
      return __('Edit Mail Config', 'popup-by-supsystic');
    }
    return __('Create Mail Config', 'popup-by-supsystic');
  }

  /**
   * Why the plugin is deactivated: the short dialog shared by the Supsystic plugins (deactivation-v1/deactivation.php
   * in this folder says what is sent and when). Nothing is sent unless the user sends the answer.
   */
  public function registerDeactivationDialog()
  {
    if (!is_admin()) {
      return;
    }
    require_once __DIR__ . '/deactivation-v1/deactivation.php';
    Supsystic_Deactivation_V1::register([
      'slug' => 'popup-by-supsystic',
      'name' => 'Customer Engagement System',
      'file' => dirname(__DIR__, 2) . '/pps.php',
      'tables' => ['ppsgen_modules', 'ppsgen_options', 'pps_modules'],
      'pro' => [
        'slug' => 'popup-by-supsystic-pro',
        'name' => 'Customer Engagement System PRO',
        'email' => function () {
          $data = get_option('ppsgen_pro_data');
          if (is_array($data) && !empty($data['license_email'])) {
            return (string) $data['license_email'];
          }
          $license = class_exists('framePps') ? framePps::_()->getModule('license') : null;
          return $license ? (string) $license->getModel()->getEmail() : '';
        },
      ],
    ]);
  }
}
