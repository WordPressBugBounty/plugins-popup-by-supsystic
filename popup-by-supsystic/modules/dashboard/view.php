<?php

if (!defined('ABSPATH')) {
  exit();
}

class DashboardViewPpsgen extends BaseViewPpsgen
{
  public function renderDashboardLayout($params)
  {
    if (empty($params['content']) && empty($params['tab'])) {
      return '';
    }
    $moduleContent = $params['content'];
    $moduleTab = $params['tab'];
    $dashboardModule = $this->getFrame()->getModule('dashboard');
    $sections = $dashboardModule->getAdminSections();
    $current = $dashboardModule->getAdminSectionForTab((string) $moduleTab, $sections);
    $isHome = $current['section'] === 'home';
    $this->assign('moduleTab', $moduleTab);
    $this->assign('sections', $sections);
    $this->assign('currentSection', $current['section']);
    $this->assign('currentSectionItem', $current['item']);
    $this->assign('isHome', $isHome);
    $this->assign('emailStatus', $this->getModel()->getEmailSendingStatus());
    // the Licence page has its own renewal (status + Renew card): no second notice above it
    $this->assign('proLicenseNotice', $moduleTab === 'license_overview' ? [] : $this->getModel()->getProLicenseNoticeData());
    $navigationHtml = $this->renderTpl('navigation', 'dashboard');
    $this->assign('moduleContent', $moduleContent);
    $contentHtml = $this->renderTpl('content', 'dashboard');
    $this->assign('navigationHtml', $navigationHtml);
    $this->assign('contentHtml', $contentHtml);
    $html = $this->renderTpl('layout', 'dashboard');
    return $html;
  }

  public function renderDashboardModules($params)
  {
    $modulesList = $this->getFrame()->core('moduleManager')->getModulesList();
    $modulesInfo = $this->getModel()->getModulesInfo();
    if (!$this->getModel()->isProAddonActive()) {
      $modulesInfo = array_merge($modulesInfo, $this->getModel()->getProModulesInfo());
    }
    uasort($modulesInfo, function ($a, $b) {
      return ($a['order'] ?? 0) <=> ($b['order'] ?? 0);
    });
    $this->assign('modulesList', $modulesList);
    $this->assign('modulesInfo', $modulesInfo);
    $this->assign('proModulesOfferHtml', $this->getModel()->getProModulesOfferHtml());
    $html = $this->renderTpl('modules', 'dashboard');
    return $html;
  }

  public function renderDashboardHome($params)
  {
    $this->assign('home', $this->getModel()->getHomeData());
    $this->assign('monthly', $this->getModel()->getMonthlySummary());
    $this->assign('monthlyReport', $this->getModel()->getMonthlyReportSettings());
    $plays = $this->getFrame()->getModule('dashboard')->getPlays();
    $homePlays = [];
    foreach (array_slice($plays->getPlays(), 0, 5) as $play) {
      $play['stats'] = in_array($play['status'] ?? '', ['live', 'paused'], true) ? $plays->getStats($play) : [];
      $play['chips'] = array_column($plays->getParts($play), 'type');
      $play['picture'] = $plays->getPlayPicture($play);
      $homePlays[] = $play;
    }
    $this->assign('homePlays', $homePlays);
    // CES 2.3.0: the first run — goals, the FREE templates, a recommended play — until the first play or "Hide"
    $firstRun = empty($plays->getPlays()) && !get_user_meta(get_current_user_id(), 'ppsgen_home_welcome_hidden', true);
    $this->assign('firstRun', $firstRun);
    if ($firstRun) {
      $this->assign('welcome', $this->getWelcomeData($plays));
    }
    $this->assign('proTemplates', $this->getProTemplatesLink());
    // CES 2.3.0: the PRO banner on top (Free), or the renewal of a licence that ends within 30 days
    require_once __DIR__ . '/pro_offer.php';
    $this->assign('proBanner', CesProOfferPpsgen::homeBanner($firstRun));
    // CES 2.3.0: "What's new in 2.3.0" after the update (not on a first run), until closed or for 14 days
    $wnKey = CesProOfferPpsgen::whatsNewKey();
    $wnSeen = get_user_meta(get_current_user_id(), $wnKey, true);
    $wnShow = !$firstRun && $wnSeen !== 'closed' && (!is_numeric($wnSeen) || time() - (int) $wnSeen < 14 * DAY_IN_SECONDS);
    if ($wnShow && !is_numeric($wnSeen)) {
      update_user_meta(get_current_user_id(), $wnKey, time());
    }
    $this->assign('whatsNew', $wnShow ? CesProOfferPpsgen::whatsNew() : []);
    $notLive = array_values(array_filter($plays->getPlays(), function ($play) {
      return in_array($play['status'] ?? 'draft', ['draft', 'built'], true);
    }));
    if (!empty($notLive)) {
      $home = $this->home;
      array_unshift($home['attention'], [
        'title' => sprintf(_n('%d play not live yet', '%d plays not live yet', count($notLive), 'popup-by-supsystic'), count($notLive)),
        'text' => sprintf(__('%s is still waiting for you.', 'popup-by-supsystic'), $notLive[0]['name'] ?? ''),
        'link' => __('Finish →', 'popup-by-supsystic'),
        'url' => admin_url('admin.php?page=ppsgen&tab=' . (($notLive[0]['status'] ?? '') === 'built' ? 'play_review' : 'play_setup') . '&id=' . $notLive[0]['id']),
      ]);
      $this->assign('home', $home);
    }
    $this->assign('playDefinitions', $plays->getDefinitions());
    return $this->renderTpl('home', 'dashboard');
  }

  // CES 2.3.0: Free and PRO compared (the prices come in from the footer, see printOverviewPricing)
  public function renderSettingsPro($params)
  {
    require_once __DIR__ . '/pro_offer.php';
    $c = CesProOfferPpsgen::prices()['ces'];
    $this->assign('compare', [
      'title' => sprintf(__('Get every PRO tool for %s/year', 'popup-by-supsystic'), CesProOfferPpsgen::money($c['year'])),
      'price' => CesProOfferPpsgen::money($c['year']),
      'cta' => sprintf(__('Get CES PRO — %s/year', 'popup-by-supsystic'), CesProOfferPpsgen::money($c['year'])),
      'lifeLine' => sprintf(__('Lifetime %s — PRO forever', 'popup-by-supsystic'), CesProOfferPpsgen::money($c['life'])),
      'landingUrl' => CesProOfferPpsgen::landingUrl('general', 'settings_pro', 'compare'),
      'rating' => CesProOfferPpsgen::wporgRating(),
      'rows' => CesProOfferPpsgen::compareRows(),
    ]);
    return $this->renderTpl('settings_pro', 'dashboard');
  }

  public function renderReportPopups($params)
  {
    $this->assign('reportType', 'popup');
    $reportRows = $this->getModel()->getReportRows('popup');
    $this->assign('reportRows', $reportRows);
    $this->assign('reportPeriods', $this->getModel()->getReportPeriods('popup', array_column($reportRows, 'id')));
    return $this->renderTpl('report_items', 'dashboard');
  }

  public function renderReportForms($params)
  {
    $this->assign('reportType', 'form');
    $reportRows = $this->getModel()->getReportRows('form');
    $this->assign('reportRows', $reportRows);
    $this->assign('reportPeriods', $this->getModel()->getReportPeriods('form', array_column($reportRows, 'id')));
    return $this->renderTpl('report_items', 'dashboard');
  }

  public function renderSettingsBrand($params)
  {
    require_once __DIR__ . '/brandkit.php';
    $this->assign('brandKit', CesBrandKitPpsgen::get());
    return $this->renderTpl('settings_brand', 'dashboard');
  }

  public function renderSettingsUsage($params)
  {
    $this->assign('usageSnapshot', function_exists('ppsgen_collect_usage_snapshot') ? ppsgen_collect_usage_snapshot() : []);
    return $this->renderTpl('settings_usage', 'dashboard');
  }

  public function renderSettingsClassic($params)
  {
    if (!(function_exists('ppsgen_classic_switch_available') && ppsgen_classic_switch_available())) {
      return '';
    }
    return $this->renderTpl('settings_classic', 'dashboard');
  }

  // CES 2.3.0: the one PRO card (CesProOfferPpsgen::cardHtml)
  public function renderDashboardFilesPro($params)
  {
    require_once __DIR__ . '/pro_offer.php';
    return CesProOfferPpsgen::cardHtml('files', 'files', __('File uploads and a files manager', 'popup-by-supsystic'), __('Collect files with your forms: secure uploads, size and format rules, and one place to find every file by contact, user or send.', 'popup-by-supsystic'), [
      __('One or several files per field, with size and format rules', 'popup-by-supsystic'),
      __('A files manager with downloads and cleanup', 'popup-by-supsystic'),
      __('Files linked to sends, contacts and users', 'popup-by-supsystic'),
    ]);
  }

  public function renderDashboardOptions($params)
  {
    $dashboardOptions = $this->getModel()->getAllOptions();
    $this->assign('dashboardOptions', $dashboardOptions);
    $html = $this->renderTpl('options', 'dashboard');
    return $html;
  }

  public function renderDashboardMailConfigs($params)
  {
    $this->assign('domainCheck', $this->getModel()->getEmailDomainCheck());
    $rows = $this->getModel()->getMailConfigs();
    foreach ($rows as $key => $row) {
      $resolved = $this->getModel()->getResolvedMailConfigRemaining((int) ($row['id'] ?? 0));
      if (!empty($resolved['settings']) && is_array($resolved['settings'])) {
        $rows[$key]['settings'] = $resolved['settings'];
      }
    }
    $this->assign('mailConfigs', $rows);
    $this->assign('emailStatus', $this->getModel()->getEmailSendingStatus());
    $this->assign('lastTestEmail', $this->getModel()->getLastTestEmail());
    $this->assign('defaultMailConfigId', $this->getModel()->getDefaultMailConfigId());
    return $this->renderTpl('mail_configs', 'dashboard');
  }

  public function renderDashboardMailConfigEdit($params)
  {
    $this->getFrame()->core('component')->loadPpsgenselect();
    $configId = !empty($params['id']) ? (int) $params['id'] : 0;
    $mailConfig = $configId > 0 ? $this->getModel()->getMailConfigById($configId) : [
      'id' => 0,
      'name' => '',
      'settings' => $this->getModel()->getMailConfigDefaultSettings(),
      'is_default' => $this->getModel()->getDefaultMailConfigId() <= 0,
    ];
    if ($configId > 0 && empty($mailConfig)) {
      return esc_html__('Cant find Mail Config with specific ID for editing', 'popup-by-supsystic');
    }
    $contactTagOptions = [];
    if ($this->getFrame()->useModule('contact')) {
      $contactTagOptions = $this->getFrame()->getModule('contact')->getSubmod('contact_tag')->getModel()->getAllContactTags(true);
    }
    $this->assign('mailConfig', $mailConfig);
    $this->assign('contactTagOptions', $contactTagOptions);
    return $this->renderTpl('mail_config_edit', 'dashboard');
  }

  //=====================================
  //       PLAYS
  //=====================================

  protected function getPlaysService(): PlaysPpsgen
  {
    return $this->getFrame()->getModule('dashboard')->getPlays();
  }

  public function renderPlays($params)
  {
    $plays = $this->getPlaysService();
    $availability = [];
    $cards = [];
    $running = [];
    foreach ($plays->getPlays() as $play) {
      if (($play['status'] ?? '') === 'live') {
        $running[$play['type']] = true;
      }
    }
    foreach (array_keys($plays->getDefinitions()) as $type) {
      $availability[$type] = $plays->isAvailable($type);
      $cards[$type] = $this->getPlayCard($plays, $type);
      $cards[$type]['running'] = !empty($running[$type]);
    }
    $this->assign('definitions', $plays->getDefinitions());
    $this->assign('availability', $availability);
    $this->assign('cards', $cards);
    $this->assign('plays', $plays->getPlays());
    $this->assign('proTemplates', $this->getProTemplatesLink());
    return $this->renderTpl('plays', 'dashboard');
  }

  // CES 2.3.0: what a play card shows — the FREE template it starts from and its email designs
  protected function getPlayCard(PlaysPpsgen $plays, string $type): array
  {
    $designs = $plays->getDesigns($type);
    $emails = array_values(array_filter([$plays->getEmailDesign($type, 'contact'), $plays->getEmailDesign($type, 'chain'), $plays->getEmailDesign($type, 'campaign')]));
    $definition = $plays->getDefinition($type);
    return [
      'design' => $designs[0] ?? [],
      'emails' => $emails,
      'goal' => (string) ($definition['goal'] ?? ''),
      'questions' => count($definition['questions'] ?? []) + (empty($designs) ? 0 : 1),
      'url' => add_query_arg(array_filter(['tab' => 'play_setup', 'type' => $type, 'design' => $designs[0]['popup'] ?? '']), admin_url('admin.php?page=ppsgen')),
    ];
  }

  // The goal tiles and recommended plays of the first run
  protected function getWelcomeData(PlaysPpsgen $plays): array
  {
    $goals = [
      'build_email_list' => __('Signup popup + welcome email', 'popup-by-supsystic'),
      'get_more_enquiries' => __('Contact popup, alerts, follow-up', 'popup-by-supsystic'),
      'promote_offer' => __('Offer popup + email with the code', 'popup-by-supsystic'),
      'welcome_new_lead' => __('Welcome series for new contacts', 'popup-by-supsystic'),
    ];
    $titles = [
      'build_email_list' => __('Grow my email list', 'popup-by-supsystic'),
      'get_more_enquiries' => __('Get more enquiries', 'popup-by-supsystic'),
      'promote_offer' => __('Sell more', 'popup-by-supsystic'),
      'welcome_new_lead' => __('Keep customers coming back', 'popup-by-supsystic'),
    ];
    $out = [];
    foreach ($goals as $type => $sub) {
      if (!$plays->isAvailable($type)) {
        continue;
      }
      $card = $this->getPlayCard($plays, $type);
      $definition = $plays->getDefinition($type);
      $creates = [];
      if (!empty($card['design'])) {
        $creates[] = ['icon' => 'popup', 'text' => sprintf(__('Popup from the “%s” template — off until you switch it on', 'popup-by-supsystic'), $card['design']['name'])];
        $creates[] = ['icon' => 'form', 'text' => __('A form that saves every contact with a tag', 'popup-by-supsystic')];
      }
      foreach ($card['emails'] as $index => $email) {
        $creates[] = ['icon' => 'email', 'text' => !empty($card['design']) && $index === 0
          ? sprintf(__('An email in the “%s” design, sent at once', 'popup-by-supsystic'), $email['name'])
          : sprintf(__('An automation in the “%s” email design — off until you switch it on', 'popup-by-supsystic'), $email['name'])];
      }
      $out[$type] = array_merge($card, [
        'tile' => $titles[$type],
        'sub' => $sub,
        'title' => $definition['title'],
        'description' => $definition['description'],
        'creates' => $creates,
      ]);
    }
    // The showcase: more FREE templates, each opens in the template window
    $templateModule = $this->getFrame()->getModule('template');
    $list = $templateModule ? array_column($templateModule->getModel()->getTemplateList(), null, 'code') : [];
    $show = [];
    foreach (['popup_free_seasonal_sale', 'popup_free_exit_offer', 'popup_free_webinar', 'popup_free_launch_waitlist', 'popup_free_review_stars', 'popup_free_video_promo', 'popup_free_callback', 'popup_free_appointment', 'popup_free_lead_magnet', 'popup_free_new_arrival', 'popup_free_quick_survey', 'popup_free_we_miss_you', 'popup_free_shipping_bar', 'popup_free_slidein_subscribe'] as $code) {
      if (!empty($list[$code])) {
        $show[] = [
          'code' => $code,
          'name' => $list[$code]['name'],
          'picture' => $plays->templatePicture($list[$code]['preview']),
          'url' => add_query_arg(['tab' => 'template_add', 'template_type' => 'popup', 'code' => $code], admin_url('admin.php?page=ppsgen')),
        ];
      }
    }
    return ['goals' => $out, 'show' => $show];
  }

  // "Get more in PRO": the template window filtered to PRO; with PRO every template is open already
  protected function getProTemplatesLink(): array
  {
    $isPro = function_exists('ppsgen_is_pro_license_active') && ppsgen_is_pro_license_active();
    return [
      'is_pro' => $isPro,
      'text' => $isPro ? __('Browse 300+ templates →', 'popup-by-supsystic') : __('Get more in PRO — 300+ templates →', 'popup-by-supsystic'),
      'url' => add_query_arg(array_filter(['tab' => 'template_add', 'template_type' => 'popup', 'tag' => $isPro ? '' : 'PRO']), admin_url('admin.php?page=ppsgen')),
    ];
  }

  public function renderPlaySetup($params)
  {
    $plays = $this->getPlaysService();
    $id = sanitize_key((string) ($params['id'] ?? ''));
    $play = $id !== '' ? $plays->getPlay($id) : [];
    $type = !empty($play['type']) ? $play['type'] : sanitize_key((string) ($params['type'] ?? 'get_more_enquiries'));
    $definitions = $plays->getDefinitions();
    if (empty($definitions[$type])) {
      return '<p class="ppsgenEmpty">' . esc_html__('Play not found.', 'popup-by-supsystic') . '</p>';
    }
    $this->assign('play', $play);
    $this->assign('type', $type);
    $this->assign('definition', $definitions[$type]);
    $this->assign('available', $plays->isAvailable($type));
    $answers = !empty($play['answers']) ? array_merge($plays->getDefaultAnswers($type), $play['answers']) : $plays->getDefaultAnswers($type);
    // A draft saved before 2.3.0 keeps its plain popup and emails until the owner picks a template
    if (!empty($play['answers']) && !array_key_exists('design', $play['answers'])) {
      $answers['design'] = '';
    }
    // A template picked on the Plays page or Home (?design=…)
    $picked = sanitize_key((string) ($params['design'] ?? ''));
    if (empty($play) && $picked !== '' && !empty($plays->getDesign($type, $picked))) {
      $answers['design'] = $picked;
    }
    $this->assign('answers', $answers);
    $this->assign('designs', $plays->getDesigns($type));
    $this->assign('contactEmailDesign', $plays->getEmailDesign($type, 'contact'));
    $this->assign('chainEmailDesign', $plays->getEmailDesign($type, 'chain'));
    $this->assign('campaignEmailDesign', $plays->getEmailDesign($type, 'campaign'));
    $this->assign('existingTags', $plays->getExistingTags());
    $this->assign('hasAutomation', (bool) $this->getFrame()->getModule('eca'));
    $this->assign('emailStatus', $this->getModel()->getEmailSendingStatus());
    $this->assign('isPro', $this->getModel()->isProAddonActive());
    return $this->renderTpl('play_setup', 'dashboard');
  }

  public function renderPlayReview($params)
  {
    $plays = $this->getPlaysService();
    $play = $plays->getPlay(sanitize_key((string) ($params['id'] ?? '')));
    if (empty($play) || ($play['status'] ?? 'draft') === 'draft') {
      return '<p class="ppsgenEmpty">' . esc_html__('Answer the questions first.', 'popup-by-supsystic') . ' <a href="' . esc_url(admin_url('admin.php?page=ppsgen&tab=plays')) . '">' . esc_html__('All plays', 'popup-by-supsystic') . '</a></p>';
    }
    $this->assign('play', $play);
    $this->assign('parts', $plays->getParts($play));
    $this->assign('automationConflict', $plays->getAutomationConflict($play));
    $this->assign('emailStatus', $this->getModel()->getEmailSendingStatus());
    $this->assign('isPro', $this->getModel()->isProAddonActive());
    return $this->renderTpl('play_review', 'dashboard');
  }

  public function renderPlaySummary($params)
  {
    $plays = $this->getPlaysService();
    $play = $plays->getPlay(sanitize_key((string) ($params['id'] ?? '')));
    if (empty($play) || ($play['status'] ?? 'draft') === 'draft') {
      return '<p class="ppsgenEmpty">' . esc_html__('Play not found.', 'popup-by-supsystic') . ' <a href="' . esc_url(admin_url('admin.php?page=ppsgen&tab=plays')) . '">' . esc_html__('All plays', 'popup-by-supsystic') . '</a></p>';
    }
    $this->assign('play', $play);
    $this->assign('definition', $plays->getDefinitions()[$play['type']] ?? []);
    $this->assign('parts', $plays->getParts($play));
    $this->assign('stats', $plays->getStats($play));
    $this->assign('people', $plays->getPeople($play));
    $this->assign('automationConflict', ($play['status'] ?? '') === 'live' ? [] : $plays->getAutomationConflict($play));
    $this->assign('isPro', $this->getModel()->isProAddonActive());
    return $this->renderTpl('play_summary', 'dashboard');
  }
}
