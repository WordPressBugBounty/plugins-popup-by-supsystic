<?php

if (!defined('ABSPATH')) {
  exit();
}

class PopupModulePpsgen extends BaseModulePpsgen
{
  public function init($context = 'backend')
  {
    parent::init();
    // Cd A/B tests: "pick the winner" is checked daily (scheduled when a test with it is switched on)
    add_action('ppsgen_ab_daily', static function () {
      require_once __DIR__ . '/ab.php';
      CesAbPpsgen::decideAll();
    });
    if ($context == 'backend') {
      // Popups › Move from Classic Popup (Classic PopUp → CES popups), while Classic's code is shipped (up to 2.2.x):
      // 2.3.0+ moves every Classic popup itself (classic_layout/migrate.php), a second copy would be a duplicate
      if ((!function_exists('ppsgen_legacy_code_exists') || ppsgen_legacy_code_exists()) && $this->registerSubmodule('classic_import')) {
        $this->getSubmod('classic_import')->init($context);
      }
      // Popups moved from Classic Popup: the "Classic layout" panel of the editor and its requests (classic_layout)
      $classicLayout = $this->classicLayout();
      if ($classicLayout && method_exists($classicLayout, 'registerEditor')) {
        $classicLayout->registerEditor();
      }
      $this->getModel()->maybeMigrate();
      add_action('admin_init', [$this, 'redirectEmptyList']);
      add_action('admin_enqueue_scripts', [$this, 'registerModuleBackendAssets']);
      add_filter('ppsgen_module_pages', [$this, 'registerModulePages']);
      add_filter('ppsgen_module_tab', [$this, 'registerModuleTabMap']);
      add_filter('ppsgen_module_navigation', [$this, 'registerModuleNavigation']);
      add_filter('ppsgen_module_page_meta', [$this, 'registerModulePageMeta']);
      $this->getFrame()
        ->core('eventDispatcher')
        ->addFilter('popup.edit.template_html', [$this->getView(), 'renderPopupEditTemplate'], 10);
      $this->getFrame()
        ->core('eventDispatcher')
        ->addFilter('popup.edit.options_html', [$this->getView(), 'renderPopupEditOptions'], 10);
      $this->getFrame()
        ->core('eventDispatcher')
        ->addFilter('popup.edit.design_html', [$this->getView(), 'renderPopupEditDesign'], 10);
      $this->getFrame()
        ->core('eventDispatcher')
        ->addFilter('popup.edit.stats_html', [$this->getView(), 'renderPopupEditStats'], 10);
      $this->getFrame()
        ->core('eventDispatcher')
        ->addFilter('popup.edit.stats_html', [$this->getView(), 'renderCesPopupStats'], 0);
      add_filter('tiny_mce_before_init', [$this, 'disableTinyMceAutop'], 99);
    }
    if ($context == 'frontend') {
      add_action('wp_enqueue_scripts', [$this->getFrame()->core('component'), 'initFrontendScripts']);
      // The popup list's live thumbnails (admins only)
      add_action('template_redirect', [$this, 'renderThumbPage'], 0);
      add_action('wp_footer', [$this, 'renderPopupsAuto']);
      // Settings › Popups › Analytics events (CES 2.3.0): the front-end scripts send ces_* events when this is on
      add_action('wp_footer', [$this, 'printAnalyticsSwitch'], 1);
      // Extra triggers (Free): after a WooCommerce purchase, after a comment or review
      add_action('woocommerce_thankyou', [$this, 'renderPopupsAfterCheckout'], 10, 1);
      add_action('comment_post', [$this, 'rememberCommentForPopups'], 10, 1);
    }
  }

  public function printAnalyticsSwitch()
  {
    if ($this->getModel()->getAnalyticsEvents()) {
      echo "<script>window.ppsgenAnalytics = 1;</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant
    }
    // Settings › Popups › Come-back tab title (CES 2.3.0)
    $tab = $this->getModel()->getTabTitle();
    if ($tab['on']) {
      // the handler itself, for pages without popups (the popups script has the same one; whichever runs first counts)
      echo '<script>window.ppsgenTabTitle = ' . wp_json_encode((string) $tab['text']) . ';(function(){if(window.__cesTabTitle)return;window.__cesTabTitle=1;var t=null,o="";document.addEventListener("visibilitychange",function(){var s=window.ppsgenTabTitlePopup||window.ppsgenTabTitle||"";if(document.hidden&&s&&!t){o=document.title;var f=false;document.title=s;t=setInterval(function(){f=!f;document.title=f?o:s;},1500);}else if(!document.hidden&&t){clearInterval(t);t=null;document.title=o;}});})();' . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON and a constant script
    }
  }

  /** Popups moved from Classic Popup with their own template (submodules/classic_layout), loaded on first use */
  public function classicLayout()
  {
    if (!$this->getSubmod('classic_layout') && $this->registerSubmodule('classic_layout')) {
      $this->getSubmod('classic_layout')->init(is_admin() && !wp_doing_ajax() ? 'backend' : 'frontend');
    }
    return $this->getSubmod('classic_layout');
  }

  public static function getFrontendShortcodes()
  {
    return ['supsystic-ces-popup' => ['slug' => 'popup', 'method' => 'renderPopupShortcode']];
  }

  /** An empty popup list has nothing to show: open the template catalogue instead */
  public function redirectEmptyList()
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
    if (wp_doing_ajax() || sanitize_key(wp_unslash($_GET['page'] ?? '')) !== 'ppsgen' || sanitize_key(wp_unslash($_GET['tab'] ?? '')) !== 'popup_list') {
      return;
    }
    if (!current_user_can('manage_options')) {
      return;
    }
    global $wpdb;
    if ((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_popups") > 0) {
      return;
    }
    // Someone coming from Classic Popup gets their own popups first
    $classicImport = $this->getSubmod('classic_import');
    if ($classicImport && $classicImport->getModel()->countNotMoved() > 0) {
      wp_safe_redirect(ClassicImportSubmodulePpsgen::getPageUrl());
      exit();
    }
    wp_safe_redirect(admin_url('admin.php?page=ppsgen&tab=template_add&template_type=popup'));
    exit();
  }

  public function registerModuleBackendAssets()
  {
    $moduleDashboardAssetsUrl = PPSGEN_MODULES_URL . 'dashboard/assets/';
    $moduleAssetsUrl = PPSGEN_MODULES_URL . 'popup/assets/';
    $tab = $this->getFrame()->isPluginAdminPage();
    switch ($tab) {
      case 'popup_overview':
        wp_register_style('ppsgen-backend-popup-overview', $moduleDashboardAssetsUrl . 'css/backend.overview.css', [], PPSGEN_VERSION);
        wp_enqueue_style('ppsgen-backend-popup-overview');
        break;
      case 'popup_list':
        wp_register_style('ppsgen-backend-popup-list', $moduleAssetsUrl . 'css/backend.list.css', [], PPSGEN_VERSION);
        wp_enqueue_style('ppsgen-backend-popup-list');
        wp_register_script('ppsgen-backend-popup-list', $moduleAssetsUrl . 'js/backend.list.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-popup-list');
        break;
      case 'popup_edit':
        wp_register_style('ppsgen-backend-popup-edit', $moduleAssetsUrl . 'css/backend.edit.css', [], PPSGEN_VERSION);
        wp_enqueue_style('ppsgen-backend-popup-edit');
        wp_register_script('ppsgen-backend-popup-edit', $moduleAssetsUrl . 'js/backend.edit.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-popup-edit');
        // Cd: the A/B card on the Stats tab
        wp_enqueue_script('ppsgen-backend-popup-ab', $moduleAssetsUrl . 'js/backend.ab.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.ab.js'), ['in_footer' => true]);
        wp_localize_script('ppsgen-backend-popup-ab', 'ppsgenAbL10n', [
          'openNew' => __('The variant is ready, a copy of this popup. Open it now to change its look?', 'popup-by-supsystic'),
          'remove' => __('Take this variant out of the test? The popup itself stays, switched off.', 'popup-by-supsystic'),
          'error' => __('Something went wrong. Try again.', 'popup-by-supsystic'),
        ]);
        $this->enqueueCustomCssEditor();
        $this->getFrame()->core('component')->loadSortable();
        $this->getFrame()->core('component')->loadAnimate();
        // When & where: the page / post / product / category picker
        $this->getFrame()->core('component')->loadTargetPicker();
        break;
      case 'popup_options':
        wp_register_script('ppsgen-backend-popup-options', $moduleAssetsUrl . 'js/backend.options.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-popup-options');
        break;
    }
  }

  private function enqueueCustomCssEditor(): void
  {
    $editorSettings = wp_enqueue_code_editor(['type' => 'text/css']);
    wp_enqueue_style('code-editor');
    wp_enqueue_script('code-editor');
    wp_enqueue_script('wp-theme-plugin-editor');
    wp_register_script('ppsgen-backend-popup-custom-css-edit', PPSGEN_PLUGIN_URL . 'modules/popup/assets/js/backend.custom_css_edit.js', ['jquery', 'code-editor', 'wp-theme-plugin-editor'], PPSGEN_VERSION, ['in_footer' => true]);
    wp_enqueue_script('ppsgen-backend-popup-custom-css-edit');
    wp_localize_script('ppsgen-backend-popup-custom-css-edit', 'ppsgenPopupCustomCssEditor', ['css' => $editorSettings ?: new stdClass()]);
  }

  public function registerModuleNavigation($data)
  {
    $new = [
      'title' => 'Popups',
      'slug' => 'popup_list',
      'icon' => 'dashicons dashicons-testimonial',
      'children' => [
        [
          'title' => 'Overview',
          'slug' => 'popup_overview',
          'icon' => 'dashicons dashicons-admin-home',
        ],
        [
          'title' => 'Create New',
          'slug' => 'popup_edit',
          'icon' => 'dashicons dashicons-plus',
        ],
        [
          'title' => 'Options',
          'slug' => 'popup_options',
          'icon' => 'dashicons dashicons-admin-settings',
        ],
      ],
    ];
    $data[] = $new;
    return $data;
  }

  public function registerModulePages($pages)
  {
    $pages['popup_overview'] = [$this->getView(), 'renderPopupOverview'];
    $pages['popup_list'] = [$this->getView(), 'renderPopupList'];
    $pages['popup_edit'] = [$this->getView(), 'renderPopupEdit'];
    $pages['popup_options'] = [$this->getView(), 'renderPopupOptions'];
    return $pages;
  }

  public function registerModuleTabMap($tabs)
  {
    $tabs['popup_overview'] = 'popup';
    $tabs['popup_list'] = 'popup';
    $tabs['popup_edit'] = 'popup';
    $tabs['popup_options'] = 'popup';
    return $tabs;
  }

  public function registerModulePageMeta($data)
  {
    $data['popup_overview'] = [
      'page_title' => __('Popups Overview', 'popup-by-supsystic'),
      'admin_title' => __('Popups Overview', 'popup-by-supsystic'),
      'menu_title' => __('Overview', 'popup-by-supsystic'),
    ];
    $data['popup_list'] = [
      'page_title' => __('Popups', 'popup-by-supsystic'),
      'admin_title' => __('Popups', 'popup-by-supsystic'),
      'menu_title' => __('Popups', 'popup-by-supsystic'),
    ];
    $data['popup_edit'] = [
      'page_title' => __('Popup', 'popup-by-supsystic'),
      'page_title_callback' => [$this, 'getPopupEditPageTitle'],
      'admin_title_callback' => [$this, 'getPopupEditPageTitle'],
      'menu_title' => __('Create New', 'popup-by-supsystic'),
    ];
    $data['popup_options'] = [
      'page_title' => __('Popup Options', 'popup-by-supsystic'),
      'admin_title' => __('Popup Options', 'popup-by-supsystic'),
      'menu_title' => __('Options', 'popup-by-supsystic'),
    ];
    return $data;
  }

  public function getPopupEditPageTitle(): string
  {
    $popupId = (int) $this->getFrame()->core('request')->getVar('id');
    if ($popupId > 0) {
      $popup = $this->getModel()->getPopupById($popupId);
      if (!empty($popup['name'])) {
        return sprintf(
          /* translators: %s: popup name */
          __('Edit Popup: %s', 'popup-by-supsystic'),
          (string) $popup['name']
        );
      }
      return __('Edit Popup', 'popup-by-supsystic');
    }
    return __('Create New Popup', 'popup-by-supsystic');
  }

  /**
   * The popup list's live thumbnail (CES 2.3.0): ?ppsgen_thumb=ID&ppsgen_tn=nonce prints the popup alone, embedded at
   * its real size, for an admin only; the list shows it scaled down in an iframe (loaded when the row is in view).
   */
  public function renderThumbPage()
  {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked right below
    if (empty($_GET['ppsgen_thumb']) || is_admin()) {
      return;
    }
    $id = absint(wp_unslash($_GET['ppsgen_thumb']));
    $nonce = isset($_GET['ppsgen_tn']) ? sanitize_text_field(wp_unslash($_GET['ppsgen_tn'])) : '';
    // phpcs:enable
    if (!$id || !current_user_can('manage_options') || !wp_verify_nonce($nonce, 'ppsgen_thumb')) {
      return;
    }
    show_admin_bar(false);
    nocache_headers();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked above
    $kind = isset($_GET['ppsgen_thumb_kind']) ? sanitize_key(wp_unslash($_GET['ppsgen_thumb_kind'])) : 'popup';
    if ($kind === 'form') {
      $formModule = $this->getFrame()->getModule('form');
      $html = $formModule ? $formModule->getView()->renderFormView(['id' => $id, 'thumb' => 1]) : '';
    } elseif ($kind === 'email') {
      // Campaigns › Email templates (B230): the template as an email shows it, three grey lines where the message goes
      $eca = $this->getFrame()->getModule('ecaExt') ?: $this->getFrame()->getModule('eca');
      $slot = '<div style="padding:6px 0"><div style="height:10px;width:62%;margin:0 0 9px;border-radius:5px;background:rgba(127,127,127,.28)"></div><div style="height:10px;width:88%;margin:0 0 9px;border-radius:5px;background:rgba(127,127,127,.2)"></div><div style="height:10px;width:74%;border-radius:5px;background:rgba(127,127,127,.2)"></div></div>';
      $html = $eca ? (string) $eca->getView()->renderTemplateById($id, $slot) : '';
      if ($html !== '') {
        require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/brandkit.php';
        $html = '<div class="ppsgenThumbEmail" style="width:640px">' . CesBrandKitPpsgen::fillEmailFooter($html) . '</div>';
      }
    } elseif ($kind === 'newsletter') {
      // Campaigns › Newsletters: the newsletter's own email — its subject on top, then the email as it goes out (the
      // template frame, the text, buttons, the Brand kit footer); an email not written yet: the frame with grey lines
      $eca = $this->getFrame()->getModule('ecaExt') ?: $this->getFrame()->getModule('eca');
      $html = '';
      if ($eca) {
        $model = $eca->getModel();
        $steps = (array) $model->getChainStep($id);
        usort($steps, static function ($a, $b) {
          return ((int) ($a['step_order'] ?? 0) <=> (int) ($b['step_order'] ?? 0)) ?: ((int) $a['id'] <=> (int) $b['id']);
        });
        $step = $steps[0] ?? [];
        $set = json_decode((string) ($step['settings'] ?? ''), true);
        $subject = is_array($set) ? trim((string) strtok(str_replace("\r", '', (string) ($set['email_subject'] ?? '')), "\n")) : '';
        $body = (string) ($step['html'] ?? '');
        if (trim(wp_strip_all_tags($body)) === '' && strpos($body, '<img') === false) {
          $chain = $model->getChainById($id);
          $slot = '<div style="padding:6px 0"><div style="height:10px;width:62%;margin:0 0 9px;border-radius:5px;background:rgba(127,127,127,.28)"></div><div style="height:10px;width:88%;margin:0 0 9px;border-radius:5px;background:rgba(127,127,127,.2)"></div><div style="height:10px;width:74%;border-radius:5px;background:rgba(127,127,127,.2)"></div></div>';
          $body = (string) $eca->getView()->renderTemplateById((int) ($chain['template_id'] ?? 0), $slot);
        }
        if ($body !== '') {
          require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/brandkit.php';
          $head = $subject !== '' ? '<div style="padding:14px 22px;background:#fff;border-bottom:1px solid #e6e8ef;font:600 22px/1.35 -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Arial,sans-serif;color:#1f2430;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' . esc_html($subject) . '</div>' : '';
          $html = '<div class="ppsgenThumbEmail" style="width:640px">' . $head . CesBrandKitPpsgen::fillEmailFooter($body) . '</div>';
        }
      }
    } else {
      $html = $this->getView()->renderPopupView(['id' => $id, 'embed' => 1, 'forceshow' => 1, 'thumb' => 1]);
    }
    ?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>">
<meta name="robots" content="noindex, nofollow">
<?php wp_head(); ?>
<style>html,body{margin:0!important;padding:0!important;background:transparent!important;min-height:0!important}body>*:not(.ppsgenThumbBox):not(script):not(style):not(link){display:none!important}.ppsgenThumbBox{display:flex;align-items:center;justify-content:center;width:100vw;min-height:100vh;padding:24px;box-sizing:border-box}.ppsgenThumbBox .ppsgenPopupWrapper{display:block!important;position:static!important}.ppsgenThumbBox .ppsgenPopup{position:relative!important;transform:none!important;top:auto!important;left:auto!important;right:auto!important;bottom:auto!important;margin:0!important;max-height:none!important}</style>
</head>
<body class="ppsgenThumbPage">
<div class="ppsgenThumbBox"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the popup's own markup, as on the site ?></div>
<?php wp_footer(); ?>
</body>
</html>
<?php
    exit();
  }

  public function renderPopupShortcode($atts)
  {
    $atts = shortcode_atts(
      [
        'id' => 0,
        'embed' => 0,
        'hideoverlay' => 0,
        'forceshow' => 0,
      ],
      $atts,
      'supsystic-ces-popup',
    );
    $popupId = (int) $atts['id'];
    if (!$popupId) {
      return '<div class="ppsgen-error">Invalid popup ID</div>';
    }
    return $this->getView()->renderPopupView([
      'id' => $popupId,
      'embed' => (int) $atts['embed'],
      'hideoverlay' => (int) $atts['hideoverlay'],
      'forceshow' => (int) $atts['forceshow'],
    ]);
  }

  public function disableTinyMceAutop($init)
  {
    if (!empty($init['selector']) && $init['selector'] !== '#html_textarea_content') {
      return $init;
    }
    $init['wpautop'] = false;
    $init['force_p_newlines'] = false;
    $init['forced_root_block'] = 'div';
    $init['apply_source_formatting'] = true;
    return $init;
  }

  // "After purchasing (Checkout)": shown on WooCommerce's order-received page only
  public function renderPopupsAfterCheckout($orderId)
  {
    if (!function_exists('wc_get_order') || !wc_get_order($orderId)) {
      return;
    }
    foreach ($this->getModel()->getPopupsByShowOn('after_checkout') as $popupId) {
      $html = $this->getView()->renderPopupView(['id' => $popupId]);
      // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
      echo $this->getFrame()->core('helper')->wpKses($html);
    }
  }

  // "After user comment, review": the page the visitor lands on next shows the popup (cookie lives for a minute)
  public function rememberCommentForPopups($commentId)
  {
    $popups = $this->getModel()->getPopupsByShowOn('after_comment');
    if (empty($popups) || headers_sent()) {
      return;
    }
    setcookie('ppsgen_after_comment', wp_json_encode(array_map('strval', $popups)), time() + 60, defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/');
  }

  public function renderPopupsAuto()
  {
    // The Elementor editor canvas is not a visit: popups there would cover the page being edited, open on "exit
    // intent" whenever the pointer moves to the Elementor panel and count views. Published pages are unchanged.
    if ($this->isElementorEditorPreview()) {
      return;
    }
    // CES 2.3.0: an email confirmation page shows its message, no popup over it
    if (!empty($GLOBALS['ppsgen_confirmation_page'])) {
      return;
    }
    $popups = $this->getModel()->getAllActivePopups();
    foreach ($popups as $popup) {
      $html = $this->getView()->renderPopupView(['id' => $popup]);
      // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
      echo $this->getFrame()->core('helper')->wpKses($html);
    }
  }

  /** True inside the Elementor editor's preview frame (Elementor's own check: ?elementor-preview + the user may edit) */
  protected function isElementorEditorPreview(): bool
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check, decided by Elementor below
    if (!isset($_GET['elementor-preview']) || !class_exists('\Elementor\Plugin') || !isset(\Elementor\Plugin::$instance)) {
      return false;
    }
    $preview = \Elementor\Plugin::$instance->preview ?? null;
    return is_object($preview) && method_exists($preview, 'is_preview_mode') && (bool) $preview->is_preview_mode();
  }
}
