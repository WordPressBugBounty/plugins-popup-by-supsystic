<?php

if (!defined('ABSPATH')) {
  exit();
}

class EcaModulePpsgen extends BaseModulePpsgen
{
  public function init($context = 'backend')
  {
    parent::init();
    if ($context == 'backend') {
      $this->getModel()->maybeMigrate();
      add_action('admin_enqueue_scripts', [$this, 'registerModuleBackendAssets']);
      add_filter('ppsgen_module_pages', [$this, 'registerModulePages']);
      add_filter('ppsgen_module_tab', [$this, 'registerModuleTabMap']);
      add_filter('ppsgen_module_navigation', [$this, 'registerModuleNavigation']);
      add_filter('ppsgen_module_page_meta', [$this, 'registerModulePageMeta']);
      $this->getFrame()
        ->core('eventDispatcher')
        ->addFilter('eca.template.edit.template_html', [$this->getView(), 'renderEcaEditTemplateTemplate'], 10);
      $this->getFrame()
        ->core('eventDispatcher')
        ->addFilter('eca.template.edit.options_html', [$this->getView(), 'renderEcaEditTemplateOptions'], 10);
      $this->getFrame()
        ->core('eventDispatcher')
        ->addFilter('eca.template.edit.design_html', [$this->getView(), 'renderEcaEditTemplateDesign'], 10);
      $this->getFrame()
        ->core('eventDispatcher')
        ->addFilter('eca.chain.edit.steps_html', [$this->getView(), 'renderEcaEditChainSteps'], 10);
      $this->getFrame()
        ->core('eventDispatcher')
        ->addFilter('eca.chain.edit.options_html', [$this->getView(), 'renderEcaEditChainOptions'], 10);
      $this->getFrame()
        ->core('eventDispatcher')
        ->addFilter('eca.chain.edit.contacts_html', [$this->getView(), 'renderEcaEditChainContacts'], 10);
      $this->getFrame()
        ->core('eventDispatcher')
        ->addFilter('eca.chain.edit.stats_html', [$this->getView(), 'renderEcaEditChainStats'], 10);
      $extCronActive = $this->getModel()->getOption('ppsgen_ext_cron', 'cron', 0, 'eca');
      if (empty($extCronActive)) {
        add_action('init', [$this, 'overrideExtCrons'], 1);
        add_action('init', [$this, 'registerEcaFlowCron']); //ppsgen_cron_eca_runEcaFlowCron
        add_action('init', [$this, 'registerEcaApplyChainToContactsCron']); //ppsgen_cron_eca_runEcaApplyChainToContactsCron
        add_action('init', [$this, 'registerEcaSendEmailCron']); //ppsgen_cron_eca_runEcaSendEmailCron
        add_action('init', [$this, 'registerEcaAutoBounceCron']); //ppsgen_cron_eca_runEcaAutoBounceCron
        add_filter('cron_schedules', [$this, 'registerEcaFlowCronSchedule']);
        add_filter('cron_schedules', [$this, 'registerEcaApplyChainToContactsCronSchedule']);
        add_filter('cron_schedules', [$this, 'registerEcaSendEmailCronSchedule']);
        add_filter('cron_schedules', [$this, 'registerEcaAutoBounceCronSchedule']);
      }
    }
    if ($context == 'frontend') {
      $extCronActive = $this->getModel()->getOption('ppsgen_ext_cron', 'cron', 0, 'eca');
      if (empty($extCronActive)) {
        add_action('init', [$this->getView(), 'getEcaActionFromEmail']);
        add_action('init', [$this->getView(), 'getEcaUnsubscribeActionFromEmail']);
      }
    }
  }

  public function deactivatePluginHook()
  {
    global $wpdb;
    $this->overrideFreeCrons();
  }

  public function overrideFreeCrons()
  {
    $hooks = ['ppsgen_cron_eca_runEcaFlowCron', 'ppsgen_cron_eca_runEcaApplyChainToContactsCron', 'ppsgen_cron_eca_runEcaSendEmailCron', 'ppsgen_cron_eca_runEcaAutoBounceCron'];
    foreach ($hooks as $hook) {
      $timestamp = wp_next_scheduled($hook);
      if ($timestamp) {
        wp_unschedule_event($timestamp, $hook);
      }
    }
  }

  public function registerEcaFlowCron()
  {
    if (!wp_next_scheduled('ppsgen_cron_eca_runEcaFlowCron')) {
      wp_schedule_event(time(), 'ppsgen_eca_flow', 'ppsgen_cron_eca_runEcaFlowCron');
    }
  }

  public function registerEcaApplyChainToContactsCron()
  {
    if (!wp_next_scheduled('ppsgen_cron_eca_runEcaApplyChainToContactsCron')) {
      wp_schedule_event(time() + 1, 'ppsgen_eca_chain', 'ppsgen_cron_eca_runEcaApplyChainToContactsCron');
    }
  }

  public function registerEcaSendEmailCron()
  {
    if (!wp_next_scheduled('ppsgen_cron_eca_runEcaSendEmailCron')) {
      wp_schedule_event(time() + 2, 'ppsgen_eca_email', 'ppsgen_cron_eca_runEcaSendEmailCron');
    }
  }

  public function registerEcaAutoBounceCron()
  {
    if (!wp_next_scheduled('ppsgen_cron_eca_runEcaAutoBounceCron')) {
      wp_schedule_event(time() + 3, 'ppsgen_eca_auto_bounce', 'ppsgen_cron_eca_runEcaAutoBounceCron');
    }
  }

  public function overrideExtCrons()
  {
    $hooks = ['ppsgen_cron_ecaExt_runEcaFlowCron', 'ppsgen_cron_ecaExt_runEcaApplyChainToContactsCron', 'ppsgen_cron_ecaExt_runEcaSendEmailCron', 'ppsgen_cron_ecaExt_runEcaAutoBounceCron'];
    foreach ($hooks as $hook) {
      $timestamp = wp_next_scheduled($hook);
      if ($timestamp) {
        wp_unschedule_event($timestamp, $hook);
      }
    }
  }

  public function registerEcaFlowCronSchedule($schedules)
  {
    $schedules['ppsgen_eca_flow'] = [
      'interval' => 55,
      'display' => 'ECA Flow',
    ];
    return $schedules;
  }

  public function registerEcaApplyChainToContactsCronSchedule($schedules)
  {
    $schedules['ppsgen_eca_chain'] = [
      'interval' => 50,
      'display' => 'ECA Apply Campaign',
    ];
    return $schedules;
  }

  public function registerEcaSendEmailCronSchedule($schedules)
  {
    $schedules['ppsgen_eca_email'] = [
      'interval' => 60,
      'display' => 'ECA Send Email',
    ];
    return $schedules;
  }

  public function registerEcaAutoBounceCronSchedule($schedules)
  {
    $schedules['ppsgen_eca_auto_bounce'] = [
      'interval' => 60,
      'display' => 'ECA Auto Bounce',
    ];
    return $schedules;
  }

  public function registerModuleBackendAssets()
  {
    $moduleDashboardAssetsUrl = PPSGEN_MODULES_URL . 'dashboard/assets/';
    $moduleAssetsUrl = PPSGEN_MODULES_URL . 'eca/assets/';
    $tab = $this->getFrame()->isPluginAdminPage();
    switch ($tab) {
      case 'eca_overview':
        wp_register_style('ppsgen-backend-eca-overview', $moduleDashboardAssetsUrl . 'css/backend.overview.css', [], PPSGEN_VERSION);
        wp_enqueue_style('ppsgen-backend-eca-overview');
        break;
      case 'eca_templates':
        wp_register_script('ppsgen-backend-eca-templates', $moduleAssetsUrl . 'js/backend.templates.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.templates.js'), ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-eca-templates');
        break;
      case 'eca_flows':
        wp_register_script('ppsgen-backend-eca-flows', $moduleAssetsUrl . 'js/backend.flows.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-eca-flows');
        break;
      case 'eca_newsletters':
      case 'eca_chains':
        wp_register_style('ppsgen-backend-eca-chains-list', $moduleAssetsUrl . 'css/backend.chains.css', [], PPSGEN_VERSION);
        wp_enqueue_style('ppsgen-backend-eca-chains-list');
        wp_register_script('ppsgen-backend-eca-chains', $moduleAssetsUrl . 'js/backend.chains.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.chains.js'), ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-eca-chains');
        break;
      case 'eca_flows_logs':
        wp_register_script('ppsgen-backend-eca-flows-logs', $moduleAssetsUrl . 'js/backend.flows.logs.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-eca-flows-logs');
        break;
      case 'eca_step_events':
        wp_register_script('ppsgen-backend-eca-steps-event', $moduleAssetsUrl . 'js/backend.steps.event.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-eca-steps-event');
        break;
      case 'eca_conversions':
        wp_register_script('ppsgen-backend-eca-conversions', $moduleAssetsUrl . 'js/backend.conversions.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-eca-conversions');
        break;
      case 'eca_template_edit':
        wp_register_style('ppsgen-backend-eca-template-edit', $moduleAssetsUrl . 'css/backend.template.edit.css', [], PPSGEN_VERSION);
        wp_enqueue_style('ppsgen-backend-eca-template-edit');
        wp_register_script('ppsgen-backend-eca-template-edit', $moduleAssetsUrl . 'js/backend.template.edit.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.template.edit.js'), ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-eca-template-edit');
        $this->getFrame()->core('component')->loadSortable();
        break;
      case 'eca_chain_edit':
        wp_register_style('ppsgen-backend-eca-chain-edit', $moduleAssetsUrl . 'css/backend.chain.edit.css', [], PPSGEN_VERSION);
        wp_enqueue_style('ppsgen-backend-eca-chain-edit');
        wp_register_script('ppsgen-backend-eca-newsletters', $moduleAssetsUrl . 'js/backend.newsletters.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.newsletters.js'), ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-eca-newsletters');
        wp_localize_script('ppsgen-backend-eca-newsletters', 'ppsgenNewsletterL10n', [
          'saving' => __('Saving…', 'popup-by-supsystic'),
          'saved' => __('Saved', 'popup-by-supsystic'),
          'error' => __('Not saved', 'popup-by-supsystic'),
          'badEmail' => __('Enter a valid email address', 'popup-by-supsystic'),
          'saveEmail' => __('Save email', 'popup-by-supsystic'),
        ]);
        wp_register_script('ppsgen-backend-eca-chain-step-fields-edit', $moduleAssetsUrl . 'js/backend.chain.step.fields.edit.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.chain.step.fields.edit.js'), ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-eca-chain-step-fields-edit');
        wp_register_script('ppsgen-backend-eca-chain-step-edit', $moduleAssetsUrl . 'js/backend.chain.step.edit.js', ['jquery', 'ppsgen-backend-eca-chain-step-fields-edit'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.chain.step.edit.js'), ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-eca-chain-step-edit');
        // B217: the step's Contacts tab (the people of this email by state)
        wp_enqueue_script('ppsgen-backend-eca-step-people', $moduleAssetsUrl . 'js/backend.step.people.js', ['jquery', 'ppsgen-backend-eca-chain-step-edit'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.step.people.js'), ['in_footer' => true]);
        wp_localize_script('ppsgen-backend-eca-step-people', 'ppsgenStepPeopleL10n', [
          'wait' => __('Waiting', 'popup-by-supsystic'),
          'sent' => __('Sent', 'popup-by-supsystic'),
          'open' => __('Opened', 'popup-by-supsystic'),
          'click' => __('Clicked', 'popup-by-supsystic'),
          'unsub' => __('Unsubscribed', 'popup-by-supsystic'),
          'bounce' => __('Bounced', 'popup-by-supsystic'),
          'quiet' => __('Not opened', 'popup-by-supsystic'),
          'app' => __('Opened by a mail app', 'popup-by-supsystic'),
          'reply' => __('Replied', 'popup-by-supsystic'),
          'notsent' => __('Not sent', 'popup-by-supsystic'),
          'robot' => __('Opened by a security scanner, not by a person', 'popup-by-supsystic'),
          'search' => __('Search by email or name', 'popup-by-supsystic'),
          'contact' => __('Contact', 'popup-by-supsystic'),
          'contactN' => __('Contact #%d', 'popup-by-supsystic'),
          'when_wait' => __('Next send', 'popup-by-supsystic'),
          'when_sent' => __('Sent', 'popup-by-supsystic'),
          'when_open' => __('Opened', 'popup-by-supsystic'),
          'when_click' => __('Clicked', 'popup-by-supsystic'),
          'when_quiet' => __('Sent', 'popup-by-supsystic'),
          'when_app' => __('Sent', 'popup-by-supsystic'),
          'when_reply' => __('Replied', 'popup-by-supsystic'),
          'when_robot' => __('Sent', 'popup-by-supsystic'),
          'when_unsub' => __('Unsubscribed', 'popup-by-supsystic'),
          'when_bounce' => __('Last sent', 'popup-by-supsystic'),
          'empty_wait' => __('Nobody waits for this email.', 'popup-by-supsystic'),
          'empty_sent' => __('This email has not gone to anyone yet.', 'popup-by-supsystic'),
          'empty_open' => __('Nobody has opened this email yet.', 'popup-by-supsystic'),
          'empty_click' => __('Nobody has clicked in this email yet.', 'popup-by-supsystic'),
          'empty_unsub' => __('Nobody unsubscribed from this email.', 'popup-by-supsystic'),
          'empty_bounce' => __('No bounced contacts on this step.', 'popup-by-supsystic'),
          'noMatch' => __('No one matches this search.', 'popup-by-supsystic'),
          'more' => __('Show more', 'popup-by-supsystic'),
          'all' => __('Everyone on this step in the Contacts tab', 'popup-by-supsystic'),
          'paused' => __('This automation is off: the waiting emails go out once it is on.', 'popup-by-supsystic'),
          'openedMark' => __('opened', 'popup-by-supsystic'),
          'clickedMark' => __('clicked', 'popup-by-supsystic'),
          'bouncedMark' => __('bounced', 'popup-by-supsystic'),
          // the same quick actions (and words) as the automation's Contacts tab
          'aOpen' => __('Open Contact', 'popup-by-supsystic'),
          'aFlows' => __('All Flows', 'popup-by-supsystic'),
          'aLogs' => __('Flow Logs', 'popup-by-supsystic'),
          'aEvents' => __('Step Events', 'popup-by-supsystic'),
          'aUnsub' => __('Unsubscribe', 'popup-by-supsystic'),
          'aExit' => __('Exit Flow', 'popup-by-supsystic'),
          'aDelete' => __('Delete Flow', 'popup-by-supsystic'),
          'qUnsub' => __('Unsubscribe this contact from the current flow?', 'popup-by-supsystic'),
          'qExit' => __('Exit this contact from the current flow?', 'popup-by-supsystic'),
          'qDelete' => __('Delete this flow for the contact? The contact will be removed from this campaign list.', 'popup-by-supsystic'),
          'done' => __('Done', 'popup-by-supsystic'),
          'failed' => __('Failed to update flow', 'popup-by-supsystic'),
        ]);
        // CES 2.3.0: newsletter compose screen, automation Entry panel, email step cards (a wrapper over the same fields)
        wp_register_script('ppsgen-backend-eca-compose', $moduleAssetsUrl . 'js/backend.compose.js', ['jquery', 'ppsgen-backend-eca-chain-step-edit', 'ppsgen-backend-eca-newsletters'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.compose.js'), ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-eca-compose');
        wp_localize_script('ppsgen-backend-eca-compose', 'ppsgenComposeL10n', [
          'listsUrl' => admin_url('admin.php?page=ppsgen&tab=contact_list'),
          'save' => __('Save', 'popup-by-supsystic'),
          'preview' => __('Preview', 'popup-by-supsystic'),
          'compose' => __('Compose', 'popup-by-supsystic'),
          'design' => __('Design', 'popup-by-supsystic'),
          'addTag' => __('Add a tag', 'popup-by-supsystic'),
          'findTag' => __('Find a tag', 'popup-by-supsystic'),
          'noMoreTags' => __('No more tags', 'popup-by-supsystic'),
          'noTags' => __('No tags yet: add them in Contacts › Tags', 'popup-by-supsystic'),
          'remove' => __('Remove', 'popup-by-supsystic'),
          'any' => __('any of them', 'popup-by-supsystic'),
          'all' => __('all of them', 'popup-by-supsystic'),
          'matchAny' => __('Match any', 'popup-by-supsystic'),
          'matchAll' => __('Match all', 'popup-by-supsystic'),
          'addCondition' => __('Add condition', 'popup-by-supsystic'),
          'subjectPh' => __('What is this email about?', 'popup-by-supsystic'),
          'subjectHint' => __('Several subjects? One per line: each contact gets one of them, Stats compares them.', 'popup-by-supsystic'),
          'emailStep' => __('Email step', 'popup-by-supsystic'),
          'editEmail' => __('Edit email', 'popup-by-supsystic'),
          'delayCond' => __('Delay & conditions', 'popup-by-supsystic'),
          'uMin' => __('min', 'popup-by-supsystic'),
          'uHours' => __('hours', 'popup-by-supsystic'),
          'uDays' => __('days', 'popup-by-supsystic'),
          'uDom' => __('day of month', 'popup-by-supsystic'),
          'uDate' => __('date', 'popup-by-supsystic'),
          'afterOpen' => __('After open / click', 'popup-by-supsystic'),
          'tracking' => __('Tracking & expert', 'popup-by-supsystic'),
          'advanced' => __('Advanced', 'popup-by-supsystic'),
          'entryWho' => __('Entry — who starts', 'popup-by-supsystic'),
          'entrySub' => __('Contacts that match all of these start the automation.', 'popup-by-supsystic'),
          'entryOpen' => __('Who starts, time rules, exit', 'popup-by-supsystic'),
          'applyNow' => __('Check all contacts now', 'popup-by-supsystic'),
          'applyHint' => __('Checks every contact against the entry and exit rules now, instead of waiting for them to change', 'popup-by-supsystic'),
          // CES 2.3.0: who the entry rules match now
          'matchNow' => __('contacts match now', 'popup-by-supsystic'),
          'startsOnEvent' => __('Starts when the event happens. Tags and lists only narrow who can enter.', 'popup-by-supsystic'),
          'eventOnly' => __('This automation starts on an event: people enter when it happens, not from the contact list.', 'popup-by-supsystic'),
          'seeWho' => __('See who', 'popup-by-supsystic'),
          'cNew' => __('new', 'popup-by-supsystic'),
          'cAlready' => __('already in it', 'popup-by-supsystic'),
          'cExit' => __('excluded by exit rules', 'popup-by-supsystic'),
          'cUnsub' => __('unsubscribed', 'popup-by-supsystic'),
          'cBeyond' => __('beyond the Free 500-contact limit', 'popup-by-supsystic'),
          'loading' => __('Loading…', 'popup-by-supsystic'),
          'whoEmpty' => __('Nobody matches the entry rules right now.', 'popup-by-supsystic'),
          'whoMore' => __('and %s more', 'popup-by-supsystic'),
          'openContacts' => __('Open in Contacts →', 'popup-by-supsystic'),
          'savedRules' => __('Contacts shows the saved rules: save to include your changes.', 'popup-by-supsystic'),
          'askOnTitle' => __('Switch the automation on', 'popup-by-supsystic'),
          'askText' => __('%s existing contacts match the entry rules now. Add them now?', 'popup-by-supsystic'),
          'addNow' => __('Add them now', 'popup-by-supsystic'),
          'onlyNew' => __('Only new contacts from now on', 'popup-by-supsystic'),
          'cancel' => __('Cancel', 'popup-by-supsystic'),
          'close' => __('Close', 'popup-by-supsystic'),
          'checkNow' => __('Check now', 'popup-by-supsystic'),
          'noneMatch' => __('No existing contacts match the entry rules now.', 'popup-by-supsystic'),
          'noneMatchExit' => __('No new contacts match the entry rules now. Check the people already in it against the exit rules?', 'popup-by-supsystic'),
          'turnOnFirst' => __('Switch the automation on first. You will be asked then whether to add the %s existing contacts.', 'popup-by-supsystic'),
          'timeRules' => __('Time rules', 'popup-by-supsystic'),
          'exitUnsub' => __('Exit & unsubscribe', 'popup-by-supsystic'),
          'campaign' => __('Automation', 'popup-by-supsystic'),
          'running' => __('Running', 'popup-by-supsystic'),
          'off' => __('Off', 'popup-by-supsystic'),
          'sendTo' => __('Send to', 'popup-by-supsystic'),
          'mList' => __('List', 'popup-by-supsystic'),
          'mTags' => __('Tags', 'popup-by-supsystic'),
          'mAll' => __('All contacts', 'popup-by-supsystic'),
          'pickList' => __('Pick a list…', 'popup-by-supsystic'),
          'manageLists' => __('Manage lists', 'popup-by-supsystic'),
          'noLists' => __('No saved lists yet. Filter your contacts and save the filter as a list.', 'popup-by-supsystic'),
          'leaveOut' => __('Leave out tags', 'popup-by-supsystic'),
          'recipients' => __('Recipients', 'popup-by-supsystic'),
          'subjectSender' => __('Subject & sender', 'popup-by-supsystic'),
          'contentCard' => __('Content', 'popup-by-supsystic'),
          'editDesign' => __('Edit design', 'popup-by-supsystic'),
          'changeTemplate' => __('Change template', 'popup-by-supsystic'),
          'emptyEmail' => __('Empty — add the first block', 'popup-by-supsystic'),
          'trackFollow' => __('Tracking & follow-up', 'popup-by-supsystic'),
          'utm' => __('UTM tags on links', 'popup-by-supsystic'),
          'audience' => __('Audience', 'popup-by-supsystic'),
          'audSub' => __('Checked for each contact before the email goes out.', 'popup-by-supsystic'),
          'exitTitle' => __('Stop for a contact when', 'popup-by-supsystic'),
          'sendWindow' => __('Sending window', 'popup-by-supsystic'),
          'theEmail' => __('The email', 'popup-by-supsystic'),
          'sTo' => __('To', 'popup-by-supsystic'),
          'sSubject' => __('Subject', 'popup-by-supsystic'),
          'sContent' => __('Content', 'popup-by-supsystic'),
          'sSend' => __('Send', 'popup-by-supsystic'),
          'noSubjectShort' => __('(no subject yet)', 'popup-by-supsystic'),
          'hasSubject' => __('Has a subject', 'popup-by-supsystic'),
          'noSubject' => __('No subject yet — write it in Subject & sender', 'popup-by-supsystic'),
          'noContent' => __('The email is empty — open Design and add blocks', 'popup-by-supsystic'),
          'hasContent' => __('The email has content', 'popup-by-supsystic'),
          'edited' => __('Edited %s', 'popup-by-supsystic'),
          'blocks' => __('%d blocks', 'popup-by-supsystic'),
          'unsubThis' => __('Add tag(s) on unsubscribe — this email', 'popup-by-supsystic'),
          'unsubAuto' => __('Add tag(s) on unsubscribe — whole automation', 'popup-by-supsystic'),
          'unsubNl' => __('Add tag(s) on unsubscribe — whole newsletter', 'popup-by-supsystic'),
          'emptyCanvas' => __('This email is empty', 'popup-by-supsystic'),
          'addRow' => __('Add a row', 'popup-by-supsystic'),
        ]);
        $this->getFrame()->core('component')->loadSortable();
        break;
      case 'eca_options':
        wp_register_script('ppsgen-backend-eca-options', $moduleAssetsUrl . 'js/backend.options.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-eca-options');
        break;
    }
  }

  public function registerModuleNavigation($data)
  {
    $new = [
      'title' => 'Campaigns',
      'slug' => 'eca_chains',
      'icon' => 'dashicons dashicons-email-alt',
      'children' => [
        [
          'title' => 'Overview',
          'slug' => 'eca_overview',
          'icon' => 'dashicons dashicons-admin-home',
        ],
        [
          'title' => 'Templates',
          'slug' => 'eca_templates',
          'icon' => 'dashicons dashicons-admin-appearance',
        ],
        [
          'title' => 'Campaigns',
          'slug' => 'eca_chains',
          'icon' => 'dashicons dashicons-admin-links',
        ],
        [
          'title' => 'Flows',
          'slug' => 'eca_flows',
          'icon' => 'dashicons dashicons dashicons-randomize',
        ],
        [
          'title' => 'Flow Logs',
          'slug' => 'eca_flows_logs',
          'icon' => 'dashicons dashicons-calendar-alt',
        ],
        [
          'title' => 'Email Events',
          'slug' => 'eca_step_events',
          'icon' => 'dashicons dashicons-visibility',
        ],
        [
          'title' => 'Conversions',
          'slug' => 'eca_conversions',
          'icon' => 'dashicons dashicons-chart-line',
        ],
        [
          'title' => 'Edit Campaign',
          'slug' => 'eca_chain_edit',
          'icon' => 'dashicons dashicons-admin-links',
        ],
        [
          'title' => 'Options',
          'slug' => 'eca_options',
          'icon' => 'dashicons dashicons-admin-settings',
        ],
      ],
    ];
    $data[] = $new;
    return $data;
  }

  public function registerModulePages($pages)
  {
    $pages['eca_overview'] = [$this->getView(), 'renderEcaOverview'];
    $pages['eca_templates'] = [$this->getView(), 'renderEcaTemplates'];
    $pages['eca_chains'] = [$this->getView(), 'renderEcaChains'];
    $pages['eca_newsletters'] = [$this->getView(), 'renderEcaNewsletters'];
    $pages['eca_flows'] = [$this->getView(), 'renderEcaFlows'];
    $pages['eca_flows_logs'] = [$this->getView(), 'renderEcaFlowsLogs'];
    $pages['eca_step_events'] = [$this->getView(), 'renderEcaStepEvents'];
    $pages['eca_conversions'] = [$this->getView(), 'renderEcaConversions'];
    $pages['eca_options'] = [$this->getView(), 'renderEcaOptions'];
    $pages['eca_chain_edit'] = [$this->getView(), 'renderEcaChainEdit'];
    $pages['eca_template_edit'] = [$this->getView(), 'renderEcaTemplateEdit'];
    return $pages;
  }

  public function registerModuleTabMap($tabs)
  {
    $tabs['eca_overview'] = 'eca';
    $tabs['eca_templates'] = 'eca';
    $tabs['eca_template_edit'] = 'eca';
    $tabs['eca_chains'] = 'eca';
    $tabs['eca_newsletters'] = 'eca';
    $tabs['eca_flows'] = 'eca';
    $tabs['eca_chain_edit'] = 'eca';
    $tabs['eca_flows_logs'] = 'eca';
    $tabs['eca_step_events'] = 'eca';
    $tabs['eca_conversions'] = 'eca';
    $tabs['eca_options'] = 'eca';
    return $tabs;
  }

  public function registerModulePageMeta($data)
  {
    $data['eca_overview'] = [
      'page_title' => __('Email Campaigns Overview', 'popup-by-supsystic'),
      'admin_title' => __('Email Campaigns Overview', 'popup-by-supsystic'),
      'menu_title' => __('Overview', 'popup-by-supsystic'),
    ];
    $data['eca_templates'] = [
      'page_title' => __('Email Templates', 'popup-by-supsystic'),
      'admin_title' => __('Email Templates', 'popup-by-supsystic'),
      'menu_title' => __('Templates', 'popup-by-supsystic'),
    ];
    $data['eca_template_edit'] = [
      'page_title' => __('Email Template', 'popup-by-supsystic'),
      'page_title_callback' => [$this, 'getEcaTemplateEditPageTitle'],
      'admin_title_callback' => [$this, 'getEcaTemplateEditPageTitle'],
    ];
    $data['eca_newsletters'] = [
      'page_title' => __('Newsletters', 'popup-by-supsystic'),
      'admin_title' => __('Newsletters', 'popup-by-supsystic'),
      'menu_title' => __('Newsletters', 'popup-by-supsystic'),
    ];
    $data['eca_chains'] = [
      'page_title' => __('Email Campaigns', 'popup-by-supsystic'),
      'admin_title' => __('Email Campaigns', 'popup-by-supsystic'),
      'menu_title' => __('Campaigns', 'popup-by-supsystic'),
    ];
    $data['eca_chain_edit'] = [
      'page_title' => __('Email Campaign', 'popup-by-supsystic'),
      'page_title_callback' => [$this, 'getEcaChainEditPageTitle'],
      'admin_title_callback' => [$this, 'getEcaChainEditPageTitle'],
    ];
    $data['eca_flows'] = [
      'page_title' => __('Email Flows', 'popup-by-supsystic'),
      'admin_title' => __('Email Flows', 'popup-by-supsystic'),
      'menu_title' => __('Flows', 'popup-by-supsystic'),
    ];
    $data['eca_flows_logs'] = [
      'page_title' => __('Email Flow Logs', 'popup-by-supsystic'),
      'admin_title' => __('Email Flow Logs', 'popup-by-supsystic'),
      'menu_title' => __('Flow Logs', 'popup-by-supsystic'),
    ];
    $data['eca_step_events'] = [
      'page_title' => __('Email Events', 'popup-by-supsystic'),
      'admin_title' => __('Email Events', 'popup-by-supsystic'),
      'menu_title' => __('Email Events', 'popup-by-supsystic'),
    ];
    $data['eca_conversions'] = [
      'page_title' => __('Email Conversions', 'popup-by-supsystic'),
      'admin_title' => __('Email Conversions', 'popup-by-supsystic'),
      'menu_title' => __('Conversions', 'popup-by-supsystic'),
    ];
    $data['eca_options'] = [
      'page_title' => __('Email Campaign Options', 'popup-by-supsystic'),
      'admin_title' => __('Email Campaign Options', 'popup-by-supsystic'),
      'menu_title' => __('Options', 'popup-by-supsystic'),
    ];
    return $data;
  }

  public function getEcaChainEditPageTitle(): string
  {
    $chainId = (int) $this->getFrame()->core('request')->getVar('id');
    if ($chainId > 0) {
      $chain = $this->getModel()->getChainById($chainId);
      if (!empty($chain['name'])) {
        return sprintf(
          /* translators: %s: email campaign name */
          __('Edit Email Campaign: %s', 'popup-by-supsystic'),
          (string) $chain['name']
        );
      }
      return __('Edit Email Campaign', 'popup-by-supsystic');
    }
    return __('Email Campaign', 'popup-by-supsystic');
  }

  public function getEcaTemplateEditPageTitle(): string
  {
    $templateId = (int) $this->getFrame()->core('request')->getVar('id');
    if ($templateId > 0) {
      $template = $this->getModel()->getTemplateById($templateId);
      if (!empty($template['name'])) {
        return sprintf(
          /* translators: %s: email template name */
          __('Edit Email Template: %s', 'popup-by-supsystic'),
          (string) $template['name']
        );
      }
      return __('Edit Email Template', 'popup-by-supsystic');
    }
    return __('Create New Email Template', 'popup-by-supsystic');
  }
}
