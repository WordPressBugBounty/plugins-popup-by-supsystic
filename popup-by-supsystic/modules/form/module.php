<?php

if (!defined('ABSPATH')) {
  exit();
}

class FormModulePpsgen extends BaseModulePpsgen
{
  public function init($context = 'backend')
  {
    parent::init();
    // Conditional logic is a Free feature (submodules/conditional_logic)
    if ($this->registerSubmodule('conditional_logic')) {
      $this->getSubmod('conditional_logic')->init($context);
    }
    if ($context == 'backend') {
      // Forms › Move from Contact Form (Contact Form by Supsystic → CES)
      if ($this->registerSubmodule('cf_import')) {
        $this->getSubmod('cf_import')->init($context);
      }
      add_action('admin_init', [$this, 'redirectEmptyList']);
      $this->getModel()->maybeMigrate();
      add_action('admin_enqueue_scripts', [$this, 'registerModuleBackendAssets']);
      add_filter('ppsgen_module_pages', [$this, 'registerModulePages']);
      add_filter('ppsgen_module_tab', [$this, 'registerModuleTabMap']);
      add_filter('ppsgen_module_navigation', [$this, 'registerModuleNavigation']);
      add_filter('ppsgen_module_page_meta', [$this, 'registerModulePageMeta']);
      $dispatcher = $this->getFrame()->core('eventDispatcher');
      $dispatcher->addFilter('form.edit.fields_html', [$this->getView(), 'renderFormEditFields']);
      $dispatcher->addFilter('form.edit.design_html', [$this->getView(), 'renderFormEditDesign']);
      $dispatcher->addFilter('form.edit.options_html', [$this->getView(), 'renderFormEditOptions'], 10);
      $dispatcher->addFilter('form.edit.submits_html', [$this->getView(), 'renderFormEditSubmits'], 10);
      $dispatcher->addFilter('form.edit.submits_html', [$this->getView(), 'renderCesFormStats'], 0);
      $dispatcher->addFilter('form.edit.fields_html.options', [$this->getView(), 'renderFormEditFieldsOptions'], 10);
      $dispatcher->addFilter('contact.form_submits.options_html', [$this->getView(), 'renderContactFormSubmits'], 10);
      $dispatcher->addFilter('form.edit.design_html.options', [$this->getView(), 'renderFormEditDesignOptions'], 10);
    }
    // B247: before the form's own controller, the free one and CES PRO's
    add_action('wp_ajax_frontendFormSubmit', [$this->getController(), 'answerStaleNonce'], 1);
    add_action('wp_ajax_nopriv_frontendFormSubmit', [$this->getController(), 'answerStaleNonce'], 1);
    if ($context == 'frontend') {
      $this->getFrame()->core('component')->initFrontendScripts();
    }
  }

  public static function getFrontendShortcodes()
  {
    return ['supsystic-ces-form' => ['slug' => 'form', 'method' => 'renderFormShortcode']];
  }

  /** An empty form list has nothing to show: open the form template catalogue instead */
  public function redirectEmptyList()
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
    if (wp_doing_ajax() || sanitize_key(wp_unslash($_GET['page'] ?? '')) !== 'ppsgen' || sanitize_key(wp_unslash($_GET['tab'] ?? '')) !== 'form_list') {
      return;
    }
    if (!current_user_can('manage_options')) {
      return;
    }
    global $wpdb;
    if ((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_forms") > 0) {
      return;
    }
    // Someone coming from Contact Form by Supsystic gets their own forms first
    $cfImport = $this->getSubmod('cf_import');
    if ($cfImport && $cfImport->getModel()->countNotMoved() > 0) {
      wp_safe_redirect(CfImportSubmodulePpsgen::getPageUrl());
      exit();
    }
    wp_safe_redirect(admin_url('admin.php?page=ppsgen&tab=template_add&template_type=form'));
    exit();
  }

  public function registerModuleBackendAssets()
  {
    $moduleDashboardAssetsUrl = PPSGEN_MODULES_URL . 'dashboard/assets/';
    $moduleAssetsUrl = PPSGEN_MODULES_URL . 'form/assets/';
    $tab = $this->getFrame()->isPluginAdminPage();
    switch ($tab) {
      case 'form_overview':
        wp_register_style('ppsgen-backend-form-overview', $moduleDashboardAssetsUrl . 'css/backend.overview.css', [], PPSGEN_VERSION);
        wp_enqueue_style('ppsgen-backend-form-overview');
        break;
      case 'form_list':
        wp_register_style('ppsgen-backend-form-list', $moduleAssetsUrl . 'css/backend.list.css', [], PPSGEN_VERSION);
        wp_enqueue_style('ppsgen-backend-form-list');
        wp_register_script('ppsgen-backend-form-list', $moduleAssetsUrl . 'js/backend.list.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-form-list');
        break;
      case 'form_edit':
        wp_register_style('ppsgen-backend-form-edit', $moduleAssetsUrl . 'css/backend.edit.css', [], PPSGEN_VERSION);
        wp_enqueue_style('ppsgen-backend-form-edit');
        wp_register_script('ppsgen-backend-form-edit', $moduleAssetsUrl . 'js/backend.edit.js', ['jquery'], PPSGEN_VERSION, ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-form-edit');
        // Cd: the A/B card on the Submissions tab (the same script as the popup's)
        wp_enqueue_script('ppsgen-backend-popup-ab', PPSGEN_MODULES_URL . 'popup/assets/js/backend.ab.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'modules/popup/assets/js/backend.ab.js'), ['in_footer' => true]);
        wp_localize_script('ppsgen-backend-popup-ab', 'ppsgenAbL10n', [
          'openNew' => __('The variant is ready, a copy of this form. Open it now to change it?', 'popup-by-supsystic'),
          'remove' => __('Take this variant out of the test? The form itself stays, switched off.', 'popup-by-supsystic'),
          'error' => __('Something went wrong. Try again.', 'popup-by-supsystic'),
        ]);
        $this->enqueueCustomCssEditor();
        $this->getFrame()->core('component')->loadSortable();
        break;
      // B234: Settings › Spam protection is the same screen as the old Form defaults card
      case 'settings_spam':
      case 'form_options':
        wp_register_script('ppsgen-backend-form-options', $moduleAssetsUrl . 'js/backend.options.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'modules/form/assets/js/backend.options.js'), ['in_footer' => true]);
        wp_enqueue_script('ppsgen-backend-form-options');
        wp_localize_script('ppsgen-backend-form-options', 'ppsgenCapAdminL10n', [
          'checking' => __('Asking the provider…', 'popup-by-supsystic'),
          'ok' => __('It works.', 'popup-by-supsystic'),
          'bad' => __('The check did not pass.', 'popup-by-supsystic'),
          'noAnswer' => __('No answer from the site. Try again.', 'popup-by-supsystic'),
          'solving' => __('Solving the task in this browser…', 'popup-by-supsystic'),
          'solved' => __('Solved in %s ms.', 'popup-by-supsystic'),
          'altchaFail' => __('The task could not run in this browser.', 'popup-by-supsystic'),
          'keys' => __('Enter both keys first.', 'popup-by-supsystic'),
          'loading' => __('Loading the check…', 'popup-by-supsystic'),
          'solve' => __('Complete the check above.', 'popup-by-supsystic'),
          'blocked' => __("The provider's script did not load (network or a content blocker).", 'popup-by-supsystic'),
          'badKey' => __('The check could not start: is the site key right for this domain?', 'popup-by-supsystic'),
        ]);
        break;
    }
    // CES 2.3.0: the form inside the popup editor (a card under the form list, Edit form in a side panel) and the form
    // editor telling the popup editor it saved (in the panel, or in another tab). ppsgen_embed=1 is the panel's
    // iframe: the same form editor (page, nonce, rights) without the WordPress and CES bars, look only
    if ($tab === 'popup_edit' || $tab === 'form_edit') {
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
      $embed = $tab === 'form_edit' && !empty($_GET['ppsgen_embed']);
      if ($embed) {
        add_filter('admin_body_class', function ($classes) {
          return $classes . ' ppsgen-embed';
        });
      }
      $ver = PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'modules/form/assets/js/backend.form_panel.js');
      wp_enqueue_style('ppsgen-backend-form-panel', $moduleAssetsUrl . 'css/backend.form_panel.css', [], $ver);
      wp_enqueue_script('ppsgen-backend-form-panel', $moduleAssetsUrl . 'js/backend.form_panel.js', ['jquery'], $ver, ['in_footer' => true]);
      wp_localize_script('ppsgen-backend-form-panel', 'ppsgenFormPanel', [
        'page' => $tab,
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
        'id' => absint($_GET['id'] ?? 0),
        'embed' => $embed,
        'ajax' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('ppsgenAjaxNonce'),
        'l10n' => [
          'editForm' => __('Edit form', 'popup-by-supsystic'),
          'newTab' => __('Open in a new tab', 'popup-by-supsystic'),
          'refresh' => __('Refresh the preview', 'popup-by-supsystic'),
          'newForm' => __('New form', 'popup-by-supsystic'),
          'noForm' => __('Pick a form above, or make a new one.', 'popup-by-supsystic'),
          'panelTitle' => __('Form: %s', 'popup-by-supsystic'),
          'close' => __('Close', 'popup-by-supsystic'),
          'saved' => __('Form updated', 'popup-by-supsystic'),
          'unsaved' => __('The form has changes that are not saved. Close it anyway?', 'popup-by-supsystic'),
          'loading' => __('Loading…', 'popup-by-supsystic'),
          'error' => __('Something went wrong. Try again.', 'popup-by-supsystic'),
          // the "%s — form" name of a popup's own form (the AI and Plays use it too)
          'formOf' => __('%s — form', 'popup-by-supsystic'),
        ],
      ]);
    }
  }

  private function enqueueCustomCssEditor(): void
  {
    $editorSettings = wp_enqueue_code_editor(['type' => 'text/css']);
    wp_enqueue_style('code-editor');
    wp_enqueue_script('code-editor');
    wp_enqueue_script('wp-theme-plugin-editor');
    wp_register_script('ppsgen-backend-form-custom-css-edit', PPSGEN_PLUGIN_URL . 'modules/form/assets/js/backend.custom_css_edit.js', ['jquery', 'code-editor', 'wp-theme-plugin-editor'], PPSGEN_VERSION, ['in_footer' => true]);
    wp_enqueue_script('ppsgen-backend-form-custom-css-edit');
    wp_localize_script('ppsgen-backend-form-custom-css-edit', 'ppsgenFormCustomCssEditor', ['css' => $editorSettings ?: new stdClass()]);
  }

  public function registerModuleNavigation($data)
  {
    $new = [
      'title' => 'Forms',
      'slug' => 'form_list',
      'icon' => 'dashicons dashicons-format-aside',
      'children' => [
        [
          'title' => 'Overview',
          'slug' => 'form_overview',
          'icon' => 'dashicons dashicons-admin-home',
        ],
        [
          'title' => 'Create New',
          'slug' => 'form_edit',
          'icon' => 'dashicons dashicons-plus',
        ],
        [
          'title' => 'Options',
          'slug' => 'form_options',
          'icon' => 'dashicons dashicons-admin-settings',
        ],
      ],
    ];
    $data[] = $new;
    return $data;
  }

  public function registerModulePages($pages)
  {
    $pages['form_overview'] = [$this->getView(), 'renderFormOverview'];
    $pages['form_list'] = [$this->getView(), 'renderFormList'];
    $pages['form_edit'] = [$this->getView(), 'renderFormEdit'];
    $pages['form_options'] = [$this->getView(), 'renderFormOptions'];
    $pages['settings_spam'] = [$this->getView(), 'renderSpamProtection'];
    return $pages;
  }

  public function registerModuleTabMap($tabs)
  {
    $tabs['form_overview'] = 'form';
    $tabs['form_list'] = 'form';
    $tabs['form_edit'] = 'form';
    $tabs['form_options'] = 'form';
    $tabs['settings_spam'] = 'form';
    return $tabs;
  }

  public function registerModulePageMeta($data)
  {
    $data['form_overview'] = [
      'page_title' => __('Forms Overview', 'popup-by-supsystic'),
      'admin_title' => __('Forms Overview', 'popup-by-supsystic'),
      'menu_title' => __('Overview', 'popup-by-supsystic'),
    ];
    $data['form_list'] = [
      'page_title' => __('Forms', 'popup-by-supsystic'),
      'admin_title' => __('Forms', 'popup-by-supsystic'),
      'menu_title' => __('Forms', 'popup-by-supsystic'),
    ];
    $data['form_edit'] = [
      'page_title' => __('Form', 'popup-by-supsystic'),
      'page_title_callback' => [$this, 'getFormEditPageTitle'],
      'admin_title_callback' => [$this, 'getFormEditPageTitle'],
      'menu_title' => __('Create New', 'popup-by-supsystic'),
    ];
    $data['settings_spam'] = [
      'page_title' => __('Spam protection', 'popup-by-supsystic'),
      'admin_title' => __('Spam protection', 'popup-by-supsystic'),
      'menu_title' => __('Spam protection', 'popup-by-supsystic'),
    ];
    $data['form_options'] = [
      'page_title' => __('Form Options', 'popup-by-supsystic'),
      'admin_title' => __('Form Options', 'popup-by-supsystic'),
      'menu_title' => __('Options', 'popup-by-supsystic'),
    ];
    return $data;
  }

  public function getFormEditPageTitle(): string
  {
    $formId = (int) $this->getFrame()->core('request')->getVar('id');
    if ($formId > 0) {
      $form = $this->getModel()->getFormById($formId);
      if (!empty($form['name'])) {
        return sprintf(
          /* translators: %s: form name */
          __('Edit Form: %s', 'popup-by-supsystic'),
          (string) $form['name']
        );
      }
      return __('Edit Form', 'popup-by-supsystic');
    }
    return __('Create New Form', 'popup-by-supsystic');
  }

  public function renderFormShortcode($atts)
  {
    $atts = shortcode_atts(
      [
        'id' => 0,
      ],
      $atts,
      'id',
    );
    $formId = (int) $atts['id'];
    if (!$formId) {
      return '<div class="ppsgen-error">Invalid form ID</div>';
    }
    return $this->getView()->renderFormView(['id' => $formId]);
  }
}
