<?php

class optionsViewPps extends viewPps
{
  private $_news = [];
  public function getNewFeatures()
  {
    $res = [];
    $readmePath = PPS_DIR . 'readme.txt';
    if (file_exists($readmePath)) {
      $readmeContent = @file_get_contents($readmePath);
      if (!empty($readmeContent)) {
        $matchedData = '';
        if (preg_match('/= ' . PPS_VERSION . ' =(.+)=.+=/isU', $readmeContent, $matches)) {
          $matchedData = $matches[1];
        } elseif (preg_match('/= ' . PPS_VERSION . ' =(.+)/is', $readmeContent, $matches)) {
          $matchedData = $matches[1];
        }
        $matchedData = trim($matchedData);
        if (!empty($matchedData)) {
          $res = array_map('trim', explode("\n", $matchedData));
        }
      }
    }
    return $res;
  }
  // Places in the page for markup printed after the kses pass of display(): the banner of the move to CES
  // (discountMsg: data attributes, buttons) and the Overview landing (inline SVG, details/summary). Both are templates of
  // the plugin with escaped values; everything else of the page is filtered as before.
  const DISCOUNT_SLOT = '%%PPS_DISCOUNT_MSG%%';
  const OVERVIEW_SLOT = '%%PPS_OVERVIEW_LANDING%%';
  public function getAdminPage()
  {
    $tabs = $this->getModule()->getTabs();
    $activeTab = $this->getModule()->getActiveTab();
    $content = 'No tab content found - ERROR';
    if (isset($tabs[$activeTab]) && isset($tabs[$activeTab]['callback'])) {
      $content = call_user_func($tabs[$activeTab]['callback']);
    }
    $raw = [];
    if ($activeTab === 'overview' && is_string($content) && strpos($content, 'pps-overview') !== false) {
      $raw[self::OVERVIEW_SLOT] = $content;
      $content = self::OVERVIEW_SLOT;
    }
    ob_start();
    dispatcherPps::doAction('discountMsg');
    $raw[self::DISCOUNT_SLOT] = (string) ob_get_clean();
    $activeParentTabs = [];
    foreach ($tabs as $tabKey => $tab) {
      if ($tabKey == $activeTab && isset($tab['child_of'])) {
        $activeTab = $tab['child_of'];
        //$activeParentTabs[] = $tab['child_of'];
      }
    }
    framePps::_()->addJSVar('adminOptionsPps', 'ppsActiveTab', $activeTab);
    $this->assign('tabs', $tabs);
    $this->assign('activeTab', $activeTab);
    $this->assign('content', $content);
    $this->assign('mainUrl', $this->getModule()->getTabUrl());
    $this->assign('activeParentTabs', $activeParentTabs);
    $this->assign('breadcrumbs', framePps::_()->getModule('admin_nav')->getView()->getBreadcrumbs());
    $this->assign('mainLink', framePps::_()->getModule('supsystic_promo')->getMainLink());

    ob_start();
    parent::display('optionsAdminPage');
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the page went through kses in display()
    echo strtr((string) ob_get_clean(), $raw);
  }
  public function sortOptsSet($a, $b)
  {
    if ($a['weight'] > $b['weight']) {
      return -1;
    }
    if ($a['weight'] < $b['weight']) {
      return 1;
    }
    return 0;
  }
  public function getTabContent()
  {
    framePps::_()->addScript('admin.mainoptions', $this->getModule()->getModPath() . 'js/admin.mainoptions.js');
    return parent::getContent('optionsAdminMain');
  }
  public function serverSettings()
  {
    global $wpdb;
    $this->assign('systemInfo', [
      'Operating System' => ['value' => PHP_OS],
      'PHP Version' => ['value' => PHP_VERSION],
      'Server Software' => ['value' => reqPps::getVar('SERVER_SOFTWARE', 'server')],
      'MySQL' => ['value' => $wpdb->db_version()],
      'PHP Allow URL Fopen' => ['value' => ini_get('allow_url_fopen') ? 'Yes' : 'No'],
      'PHP Memory Limit' => ['value' => ini_get('memory_limit')],
      'PHP Max Post Size' => ['value' => ini_get('post_max_size')],
      'PHP Max Upload Filesize' => ['value' => ini_get('upload_max_filesize')],
      'PHP Max Script Execute Time' => ['value' => ini_get('max_execution_time')],
      'PHP EXIF Support' => ['value' => extension_loaded('exif') ? 'Yes' : 'No'],
      'PHP EXIF Version' => ['value' => phpversion('exif')],
      'PHP XML Support' => ['value' => extension_loaded('libxml') ? 'Yes' : 'No', 'error' => !extension_loaded('libxml')],
      'PHP CURL Support' => ['value' => extension_loaded('curl') ? 'Yes' : 'No', 'error' => !extension_loaded('curl')],
    ]);
    return parent::display('_serverSettings');
  }
  public function getSettingsTabContent()
  {
    framePps::_()->addScript('admin.settings', $this->getModule()->getModPath() . 'js/admin.settings.js');
    framePps::_()->getModule('templates')->loadJqueryUi();

    $options = framePps::_()->getModule('options')->getAll();
    $this->assign('options', $options);
    $this->assign('exportAllSubscribersUrl', uriPps::mod('subscribe', 'getWpCsvList', '_wpnonce=' . wp_create_nonce('pps_nonce_export')));
    return parent::getContent('optionsSettingsTabContent');
  }
}
