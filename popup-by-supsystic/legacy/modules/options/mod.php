<?php

class optionsPps extends modulePps
{
  private $_tabs = [];
  private $_options = [];
  private $_optionsToCategoires = []; // For faster search

  public function init()
  {
    //dispatcherPps::addAction('afterModulesInit', array($this, 'initAllOptValues'));
    add_action('init', [$this, 'initAllOptValues'], 99); // It should be init after all languages was inited (frame::connectLang)
    dispatcherPps::addFilter('mainAdminTabs', [$this, 'addAdminTab']);
    if (is_admin()) {
      // One modern look for all Classic Popup pages (the same design as Contact Form Classic, Photo Gallery, Data Tables)
      add_action('admin_enqueue_scripts', [$this, 'enqueueDesign'], 100);
      add_filter('admin_body_class', [$this, 'addDesignBodyClass']);
    }
  }
  public function isDesignPage()
  {
    return framePps::_()->isAdminPlugPage();
  }
  public function enqueueDesign()
  {
    if (!$this->isDesignPage()) {
      return;
    }
    $ver = PPS_VERSION . '-ds-' . max((int) @filemtime(__DIR__ . '/css/admin.design.css'), (int) @filemtime(__DIR__ . '/js/admin.design.js'));
    wp_enqueue_style('pps-admin-design', $this->getModPath() . 'css/admin.design.css', [], $ver);
    wp_enqueue_script('pps-admin-design', $this->getModPath() . 'js/admin.design.js', ['jquery'], $ver, true);
  }
  public function addDesignBodyClass($classes)
  {
    return $this->isDesignPage() ? $classes . ' pps-ui ' : $classes;
  }
  public function initAllOptValues()
  {
    // Just to make sure - that we loaded all default options values
    $this->getAll();
  }
  /**
   * This method provides fast access to options model method get
   * @see optionsModel::get($d)
   */
  public function get($code)
  {
    return $this->getModel()->get($code);
  }
  /**
   * This method provides fast access to options model method get
   * @see optionsModel::get($d)
   */
  public function isEmpty($code)
  {
    return $this->getModel()->isEmpty($code);
  }
  public function getAllowedPublicOptions()
  {
    $allowKeys = ['disable_autosave'];
    $res = [];
    foreach ($allowKeys as $k) {
      $res[$k] = $this->get($k);
    }
    return $res;
  }
  public function getAdminPage()
  {
    if (installerPps::isUsed()) {
      return $this->getView()->getAdminPage();
    } else {
      installerPps::setUsed(); // Show this welcome page - only one time
      framePps::_()->getModule('options')->getModel()->save('plug_welcome_show', time()); // Remember this
      return framePps::_()->getModule('supsystic_promo')->showWelcomePage();
    }
  }
  public function addAdminTab($tabs)
  {
    $tabs['settings'] = [
      'label' => __('Settings', PPS_LANG_CODE),
      'callback' => [$this, 'getSettingsTabContent'],
      'fa_icon' => 'fa-gear',
      'sort_order' => 30,
    ];
    return $tabs;
  }
  public function getSettingsTabContent()
  {
    return $this->getView()->getSettingsTabContent();
  }
  public function getTabs()
  {
    if (empty($this->_tabs)) {
      $this->_tabs = dispatcherPps::applyFilters('mainAdminTabs', [
        //'main_page' => array('label' => __('Main Page', PPS_LANG_CODE), 'callback' => array($this, 'getTabContent'), 'wp_icon' => 'dashicons-admin-home', 'sort_order' => 0),
      ]);
      foreach ($this->_tabs as $tabKey => $tab) {
        if (!isset($this->_tabs[$tabKey]['url'])) {
          $this->_tabs[$tabKey]['url'] = $this->getTabUrl($tabKey);
        }
      }
      uasort($this->_tabs, [$this, 'sortTabsClb']);
    }
    return $this->_tabs;
  }
  public function sortTabsClb($a, $b)
  {
    if (isset($a['sort_order']) && isset($b['sort_order'])) {
      if ($a['sort_order'] > $b['sort_order']) {
        return 1;
      }
      if ($a['sort_order'] < $b['sort_order']) {
        return -1;
      }
    }
    return 0;
  }
  public function getTab($tabKey)
  {
    $this->getTabs();
    return isset($this->_tabs[$tabKey]) ? $this->_tabs[$tabKey] : false;
  }
  public function getTabContent()
  {
    return $this->getView()->getTabContent();
  }
  public function getActiveTab()
  {
    $rawTab = reqPps::getVar('tab');
    $reqTab = is_string($rawTab) ? sanitize_key(wp_unslash($rawTab)) : '';
    $tabs = $this->getTabs();
    return isset($tabs[$reqTab]) ? $reqTab : 'popup';
  }
  public function getTabUrl($tab = '')
  {
    static $mainUrl;
    if (empty($mainUrl)) {
      $mainUrl = framePps::_()->getModule('adminmenu')->getMainLink();
    }
    return empty($tab) ? $mainUrl : $mainUrl . '&tab=' . $tab;
  }
  public function getRolesList()
  {
    if (!function_exists('get_editable_roles')) {
      require_once ABSPATH . '/wp-admin/includes/user.php';
    }
    return get_editable_roles();
  }
  public function getAvailableUserRolesSelect()
  {
    $rolesList = $this->getRolesList();
    $rolesListForSelect = [];
    foreach ($rolesList as $rKey => $rData) {
      $rolesListForSelect[$rKey] = $rData['name'];
    }
    return $rolesListForSelect;
  }
  public function getAll()
  {
    if (empty($this->_options)) {
      $defSendmailPath = @ini_get('sendmail_path');
      if (empty($defSendmailPath) && !stristr($defSendmailPath, 'sendmail')) {
        $defSendmailPath = '/usr/sbin/sendmail';
      }
      $this->_options = dispatcherPps::applyFilters('optionsDefine', [
        'general' => [
          'label' => __('General', PPS_LANG_CODE),
          'opts' => [
            'disable_subscribe_ip_antispam' => [
              'label' => __('Disable blocking Subscription from same IP', PPS_LANG_CODE),
              'desc' => __('By default our plugin have feature to block subscriptions from same IP more then one time per hour - to avoid spam subscribers. But you can disable this feature here.', PPS_LANG_CODE),
              'def' => '1',
              'html' => 'checkboxHiddenVal',
            ],
            'enable_spam_filter' => [
              'label' => __('Enable additional spam filter', PPS_LANG_CODE),
              'desc' => __('This will enable additional subscribe spam filter. After enable this - just test it from browser, where you are not logged-in - can be conflicts with some cache plugins.', PPS_LANG_CODE),
              'def' => '0',
              'html' => 'checkboxHiddenVal',
            ],
            'disable_autosave' => [
              'label' => __('Disable autosave on PopUp Edit', PPS_LANG_CODE),
              'desc' => __('By default our plugin will make autosave all your changes that you do in PopUp edit screen, but you can disable this feature here. Just don\'t forget to save your PopUp each time you make any changes in it.', PPS_LANG_CODE),
              'def' => '0',
              'html' => 'checkboxHiddenVal',
            ],
            'access_roles' => [
              'label' => __('User role can use plugin', PPS_LANG_CODE),
              'desc' => __('User with next roles will have access to whole plugin from admin area.', PPS_LANG_CODE),
              'def' => 'administrator',
              'html' => 'selectlist',
              'options' => [$this, 'getAvailableUserRolesSelect'],
              'pro' => '',
            ],
            'foot_assets' => [
              'label' => __('Load Assets in Footer', PPS_LANG_CODE),
              'desc' => __('Force load all plugin CSS and JavaScript files in footer - to increase page load speed. Please make sure that you have correct footer.php file in your WordPress theme with wp_footer() function call in it.', PPS_LANG_CODE),
              'def' => '0',
              'html' => 'checkboxHiddenVal',
            ],
            'disable_email_html_type' => [
              'label' => __('Disable HTML Emails content type', PPS_LANG_CODE),
              'desc' => __('Some servers fail send emails with HTML content type: content-type = "text/html", so if you have problems with sending emails from our plugn - try to disable this feature here.', PPS_LANG_CODE),
              'def' => '0',
              'html' => 'checkboxHiddenVal',
            ],
            'mail_send_engine' => [
              'label' => __('Send With', PPS_LANG_CODE),
              'desc' => __('You can send your emails with different email sendng engines.', PPS_LANG_CODE),
              'def' => 'wp_mail',
              'html' => 'selectbox',
              'options' => ['wp_mail' => __('WordPress PHP Mail', PPS_LANG_CODE), 'smtp' => __('Third party providers (SMTP)', PPS_LANG_CODE), 'sendmail' => __('Sendmail', PPS_LANG_CODE)],
            ],
            'smtp_host' => ['label' => __('SMTP Hostname', PPS_LANG_CODE), 'desc' => __('e.g. smtp.mydomain.com', PPS_LANG_CODE), 'html' => 'text', 'connect' => 'mail_send_engine:smtp'],
            'smtp_login' => ['label' => __('SMTP Login', PPS_LANG_CODE), 'desc' => __('Your email login', PPS_LANG_CODE), 'html' => 'text', 'connect' => 'mail_send_engine:smtp'],
            'smtp_pass' => ['label' => __('SMTP Password', PPS_LANG_CODE), 'desc' => __('Your emaail password', PPS_LANG_CODE), 'html' => 'password', 'connect' => 'mail_send_engine:smtp'],
            'smtp_port' => ['label' => __('SMTP Port', PPS_LANG_CODE), 'desc' => __('Port for your SMTP provider', PPS_LANG_CODE), 'html' => 'text', 'connect' => 'mail_send_engine:smtp'],
            'smtp_secure' => [
              'label' => __('SMTP Secure', PPS_LANG_CODE),
              'desc' => __('Use secure SMTP connection. If you enable this option - make sure that your server support such secure connections.', PPS_LANG_CODE),
              'html' => 'selectbox',
              'connect' => 'mail_send_engine:smtp',
              'options' => ['' => __('No', PPS_LANG_CODE), 'ssl' => 'SSL', 'tls' => 'TLS'],
              'def' => '',
            ],

            'sendmail_path' => ['label' => __('Sendmail Path', PPS_LANG_CODE), 'desc' => __('You can check it on your server, or ask about it - in your hosting provider.', PPS_LANG_CODE), 'html' => 'text', 'connect' => 'mail_send_engine:sendmail', 'def' => $defSendmailPath],
            'disable_wp_footer_fix' => [
              'label' => __('Disable WP Footer Fix', PPS_LANG_CODE),
              'desc' => __(
                sprintf(
                  'Standard WP theme must call the wp_footer() function in site footer. But sometimes it is not happen in custom themes. In this case our plugin will call its function forced, because it needs it for correct work as the many other plugins. But if you have the problems in your site because of this feature - just enable this option to disable force call of wp_footer() function by our plugin.',
                ),
                PPS_LANG_CODE,
              ),
              'def' => '0',
              'html' => 'checkboxHiddenVal',
            ],
            'groups' => [],
          ],
        ],
      ]);
      $isPro = framePps::_()->getModule('supsystic_promo')->isPro();
      foreach ($this->_options as $catKey => $cData) {
        foreach ($cData['opts'] as $optKey => $opt) {
          $this->_optionsToCategoires[$optKey] = $catKey;
          if (isset($opt['pro']) && !$isPro) {
            $this->_options[$catKey]['opts'][$optKey]['pro'] = framePps::_()
              ->getModule('supsystic_promo')
              ->generateMainLink('utm_source=plugin&utm_medium=' . $optKey . '&utm_campaign=popup');
          }
        }
      }
      $this->getModel()->fillInValues($this->_options);
    }
    return $this->_options;
  }
  public function getFullCat($cat)
  {
    $this->getAll();
    return isset($this->_options[$cat]) ? $this->_options[$cat] : false;
  }
  public function getCatOpts($cat)
  {
    $opts = $this->getFullCat($cat);
    return $opts ? $opts['opts'] : false;
  }
}
