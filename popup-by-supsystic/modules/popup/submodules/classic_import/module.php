<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Popups › Move from Classic Popup (admin.php?page=ppsgen&tab=popup_import_classic): copies Classic PopUp popups into
 * CES popups made of standard builder elements, with their display settings, subscribers and view totals.
 * Same flow and look as Forms › Move from Contact Form (form/submodules/cf_import). Design: fix/ces/classic-popup-migration.md.
 */
class ClassicImportSubmodulePpsgen extends BaseModulePpsgen
{
  const TAB = 'popup_import_classic';

  public function init($context = 'backend')
  {
    parent::init();
    if ($context !== 'backend') {
      return;
    }
    add_filter('ppsgen_module_pages', [$this, 'registerPages']);
    add_filter('ppsgen_module_tab', [$this, 'registerTabMap']);
    add_filter('ppsgen_module_page_meta', [$this, 'registerPageMeta']);
    add_filter('ppsgen_admin_sections', [$this, 'registerSection']);
    add_action('admin_enqueue_scripts', [$this, 'registerAssets']);
  }

  public static function getPageUrl(array $args = []): string
  {
    return add_query_arg(array_merge(['page' => 'ppsgen', 'tab' => self::TAB], $args), admin_url('admin.php'));
  }

  public function registerPages($pages)
  {
    $pages[self::TAB] = [$this->getView(), 'renderImportPage'];
    return $pages;
  }

  public function registerTabMap($tabs)
  {
    $tabs[self::TAB] = 'popup';
    return $tabs;
  }

  public function registerPageMeta($data)
  {
    $data[self::TAB] = [
      'page_title' => __('Move from Classic Popup', 'popup-by-supsystic'),
      'admin_title' => __('Move from Classic Popup', 'popup-by-supsystic'),
      'menu_title' => __('Move from Classic Popup', 'popup-by-supsystic'),
    ];
    return $data;
  }

  /** The page belongs to Popups in the CES top bar */
  public function registerSection($sections)
  {
    if (isset($sections['popups']['tabs']) && is_array($sections['popups']['tabs'])) {
      $sections['popups']['tabs'][] = self::TAB;
    }
    return $sections;
  }

  public function registerAssets()
  {
    $tab = $this->getFrame()->isPluginAdminPage();
    // The same look as the Contact Form move (its stylesheet), plus a few rules of this page
    $cfCss = PPSGEN_MODULES_URL . 'form/submodules/cf_import/assets/css/backend.import.css';
    $url = PPSGEN_MODULES_URL . 'popup/submodules/classic_import/assets/';
    if ($tab !== self::TAB) {
      return;
    }
    wp_enqueue_style('ppsgen-backend-cf-import', $cfCss, [], PPSGEN_VERSION);
    wp_enqueue_style('ppsgen-backend-classic-import', $url . 'css/backend.classic-import.css', ['ppsgen-backend-cf-import'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/css/backend.classic-import.css'));
    wp_enqueue_script('ppsgen-backend-classic-import', $url . 'js/backend.classic-import.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/js/backend.classic-import.js'), ['in_footer' => true]);
    wp_localize_script('ppsgen-backend-classic-import', 'ppsgenClassicImport', [
      'ajaxUrl' => admin_url('admin-ajax.php'),
      'nonce' => wp_create_nonce('ppsgenAjaxNonce'),
      'i18n' => $this->getView()->getJsStrings(),
    ]);
  }

  /**
   * The banner on the CES Popups list while Classic Popup has popups that were not moved: the same banner as on the
   * Classic Popup pages (core/ClassicMoveBanner.php), gone once every popup is moved
   */
  public function getBannerHtml(): string
  {
    return class_exists('PpsgenClassicMoveBanner') ? PpsgenClassicMoveBanner::html('ces') : '';
  }
}
