<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES forms and popups in the page builders:
 * - Gutenberg blocks "supsystic/ces-form" and "supsystic/ces-popup" (public/assets/js/ppsgen.blocks.js);
 * - Elementor widgets "supsystic-ces-form" and "supsystic-ces-popup" (core/BuilderElementorWidgets.php);
 * - "Form" and "Popup" in the admin bar "+ New".
 *
 * Hooked for every request from pps.php, apart from FramePpsgen (which skips most AJAX requests, Elementor's among them).
 *
 * In the editors the form or popup is shown in its own small iframe, built from the CES editor preview
 * (FormViewPpsgen / PopupViewPpsgen::renderPreview): only that form's or popup's files load, nothing goes into the
 * statistics, a submit is not sent ("Preview — nothing was sent."), and a popup is drawn in place, open, without its
 * trigger. On the site the block or widget prints the existing shortcode, which loads only that form's or popup's files.
 * The names are new: the Classic editor and Contact Form by Supsystic register no blocks or widgets.
 */
class PpsgenBuilderBlocks
{
  const PREVIEW_ACTION = 'ppsgen_builder_preview';
  const SCRIPT = 'ppsgen-blocks';

  /** @var bool */
  private static $elementorRegistered = false;

  public static function register(): void
  {
    add_action('init', [__CLASS__, 'registerBlocks'], 20);
    // The shared "Supsystic" block category, first in the inserter (the same idempotent code in every Supsystic plugin)
    if (function_exists('get_default_block_categories')) {
      add_filter('block_categories_all', [__CLASS__, 'supsysticBlockCategory'], 5);
    } else {
      add_filter('block_categories', [__CLASS__, 'supsysticBlockCategory'], 5);
    }
    add_action('enqueue_block_editor_assets', [__CLASS__, 'addEditorData']);
    add_action('wp_ajax_' . self::PREVIEW_ACTION, [__CLASS__, 'ajaxPreview']);
    add_action('admin_bar_menu', [__CLASS__, 'addAdminBarNewItems'], 300);
    add_action('plugins_loaded', [__CLASS__, 'hookElementor'], 20);
  }

  /** Adds the "Supsystic" category first, unless another Supsystic plugin added it already (plugins/.claude/fix/shared/gutenberg-supsystic-category.md) */
  public static function supsysticBlockCategory($categories)
  {
    $categories = is_array($categories) ? $categories : [];
    foreach ($categories as $c) {
      if (isset($c['slug']) && $c['slug'] === 'supsystic') {
        return $categories;
      }
    }
    array_unshift($categories, ['slug' => 'supsystic', 'title' => 'Supsystic', 'icon' => null]);
    return $categories;
  }

  /** CES (not Classic PopUp) is the admin the site uses: our items are offered in the inserter, panel and "+ New" */
  public static function isCesMode(): bool
  {
    return !function_exists('ppsgen_is_legacy_active') || !ppsgen_is_legacy_active();
  }

  /* ------------------------------------------------------------------ Gutenberg */

  public static function registerBlocks(): void
  {
    if (!function_exists('register_block_type')) {
      return;
    }
    $file = PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.blocks.js';
    if (!is_file($file)) {
      return;
    }
    wp_register_script(self::SCRIPT, PPSGEN_PLUGIN_URL . 'public/assets/js/ppsgen.blocks.js', ['wp-blocks', 'wp-element', 'wp-components', 'wp-i18n', 'wp-block-editor'], (string) filemtime($file), true);
    // Offered in the inserter only in CES mode; existing blocks still render (and stay editable) in Classic mode
    // Offered in both modes (in the Classic mode too: the way to the new forms and popups)
    $supports = ['html' => false, 'inserter' => true];
    register_block_type('supsystic/ces-form', [
      'api_version' => 3,
      'title' => __('CES Form', 'popup-by-supsystic'),
      'description' => __('Show a form made in CES: contacts go to your CES CRM and automations.', 'popup-by-supsystic'),
      'category' => 'supsystic',
      'editor_script' => self::SCRIPT,
      'render_callback' => [__CLASS__, 'renderFormBlock'],
      'supports' => $supports,
      'attributes' => [
        'formId' => ['type' => 'string', 'default' => ''],
      ],
    ]);
    register_block_type('supsystic/ces-popup', [
      'api_version' => 3,
      'title' => __('CES Popup', 'popup-by-supsystic'),
      'description' => __('Show a popup made in CES inside the page, or open it on this page by its own trigger.', 'popup-by-supsystic'),
      'category' => 'supsystic',
      'editor_script' => self::SCRIPT,
      'render_callback' => [__CLASS__, 'renderPopupBlock'],
      'supports' => $supports,
      'attributes' => [
        'popupId' => ['type' => 'string', 'default' => ''],
        'display' => ['type' => 'string', 'default' => 'embed'],
      ],
    ]);
  }

  /** The lists and links the blocks need, only on the block editor screen */
  public static function addEditorData(): void
  {
    wp_add_inline_script(self::SCRIPT, 'window.ppsgenBlocks = ' . wp_json_encode(self::editorData()) . ';', 'before');
  }

  public static function editorData(): array
  {
    return [
      'forms' => self::objects('form'),
      'popups' => self::objects('popup'),
      'previewUrl' => self::previewUrl(),
      'nonce' => wp_create_nonce(self::PREVIEW_ACTION),
      'icon' => PPSGEN_MODULES_URL . 'dashboard/assets/img/menu-logo.png',
      'canManage' => current_user_can('manage_options'),
      'cesMode' => self::isCesMode(),
      'urls' => [
        'formEdit' => admin_url('admin.php?page=ppsgen&tab=form_edit&id='),
        'popupEdit' => admin_url('admin.php?page=ppsgen&tab=popup_edit&id='),
        'formNew' => admin_url('admin.php?page=ppsgen&tab=template_add&template_type=form'),
        'popupNew' => admin_url('admin.php?page=ppsgen&tab=template_add&template_type=popup'),
      ],
    ];
  }

  public static function renderFormBlock($attributes): string
  {
    $id = absint($attributes['formId'] ?? 0);
    $html = $id ? self::renderObject('form', $id) : '';
    return $html === '' ? '' : '<div ' . get_block_wrapper_attributes(['class' => 'ppsgen-block ppsgen-block-form']) . '>' . $html . '</div>';
  }

  public static function renderPopupBlock($attributes): string
  {
    $id = absint($attributes['popupId'] ?? 0);
    $html = $id ? self::renderObject('popup', $id, (string) ($attributes['display'] ?? 'embed')) : '';
    return $html === '' ? '' : '<div ' . get_block_wrapper_attributes(['class' => 'ppsgen-block ppsgen-block-popup']) . '>' . $html . '</div>';
  }

  /**
   * The form or popup on the site, through the existing shortcodes:
   * - form: [supsystic-ces-form id="N"];
   * - popup "embed": [supsystic-ces-popup id="N" embed="1" forceshow="1"] (inside the content, open at once, as a
   *   "Build-in page" popup; the block placement replaces its page rules);
   * - popup "popup": [supsystic-ces-popup id="N"] (opens on this page by its own trigger and rules).
   */
  public static function renderObject(string $type, int $id, string $display = 'embed'): string
  {
    $tag = $type === 'popup' ? 'supsystic-ces-popup' : 'supsystic-ces-form';
    if ($id <= 0 || !shortcode_exists($tag)) {
      return '';
    }
    $atts = ' id="' . $id . '"';
    // "Display by popup rules": as set in the popup itself. A popup with the trigger "Build-in page" is embedded with
    // the code its settings give ([supsystic-ces-popup id="…" embed="1"]); any other popup gets the plain shortcode and
    // shows by its trigger, pages, frequency, devices…
    // "Display as embedded element": the popup's own embed + forceshow parameters (listed under the shortcode on the
    // popup edit screen)
    if ($type === 'popup') {
      if ($display !== 'popup') {
        $atts .= ' embed="1" forceshow="1"';
      } elseif (self::popupShowOn($id) === 'build_in_page') {
        $atts .= ' embed="1"';
      }
    }
    return (string) do_shortcode('[' . $tag . $atts . ']');
  }

  /** The trigger set in a CES popup (show_on) */
  public static function popupShowOn(int $id): string
  {
    global $wpdb;
    $settings = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT settings FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $id)), true);
    return is_array($settings) ? (string) ($settings['show_on'] ?? '') : '';
  }

  /* ------------------------------------------------------------------ lists */

  /** Forms or popups for the pickers: id, name, active (popups: trigger label too); newest first */
  public static function objects(string $type): array
  {
    global $wpdb;
    $table = $wpdb->prefix . ($type === 'popup' ? 'ppsgen_popups' : 'ppsgen_forms');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
      return [];
    }
    $rows = $wpdb->get_results('SELECT id, name, active' . ($type === 'popup' ? ', settings' : '') . " FROM {$table} ORDER BY id DESC", ARRAY_A);
    $list = [];
    foreach ((array) $rows as $row) {
      $item = ['id' => (int) $row['id'], 'name' => (string) $row['name'] !== '' ? (string) $row['name'] : '#' . (int) $row['id'], 'active' => !empty($row['active'])];
      if ($type === 'popup') {
        $settings = json_decode((string) $row['settings'], true);
        $item['trigger'] = self::triggerLabel(is_array($settings) ? (string) ($settings['show_on'] ?? 'page_load') : 'page_load');
      }
      $list[] = $item;
    }
    return $list;
  }

  /** "When the page loads", "Exit intent"…: the trigger names of the popup editor */
  public static function triggerLabel(string $showOn): string
  {
    $labels = [
      'page_load' => __('When the page loads', 'popup-by-supsystic'),
      'click_on_page' => __('Click anywhere on the page', 'popup-by-supsystic'),
      'click_on_element' => __('Click on an element', 'popup-by-supsystic'),
      'scroll_window' => __('Scroll', 'popup-by-supsystic'),
      'on_exit' => __('Exit intent', 'popup-by-supsystic'),
      'page_bottom' => __('Bottom of the page', 'popup-by-supsystic'),
      'after_inactive' => __('After inactivity', 'popup-by-supsystic'),
      'after_comment' => __('After a comment or review', 'popup-by-supsystic'),
      'after_checkout' => __('After checkout', 'popup-by-supsystic'),
      'link_follow' => __('On link follow', 'popup-by-supsystic'),
      'build_in_page' => __('Inside the page', 'popup-by-supsystic'),
      'adblock_detected' => __('AdBlock detected', 'popup-by-supsystic'),
      'visit_several_pages' => __('Several pages visited', 'popup-by-supsystic'),
    ];
    return $labels[$showOn] ?? $showOn;
  }

  /* ------------------------------------------------------------------ editor preview (iframe) */

  public static function previewUrl(): string
  {
    return admin_url('admin-ajax.php?action=' . self::PREVIEW_ACTION);
  }

  /** The iframe the Elementor widget shows in the editor (the Gutenberg block builds the same one in JS) */
  public static function previewIframe(string $type, int $id): string
  {
    $src = add_query_arg(['type' => $type === 'popup' ? 'popup' : 'form', 'id' => $id, 'nonce' => wp_create_nonce(self::PREVIEW_ACTION)], self::previewUrl());
    // The preview page sizes this iframe itself when it can reach it (window.frameElement). In a cross-origin isolated
    // editor it cannot: it posts its height instead, and this listener (once per window) applies it. On load the
    // iframe gets the font and colour of the place it sits in.
    $listener = '<script>(function () { if (window.ppsgenPreviewSizer) { return; } window.ppsgenPreviewSizer = 1;'
      . 'window.addEventListener("message", function (e) { var d = e.data; if (!d || d.ppsgenPreview !== "height") { return; }'
      . 'var fs = document.querySelectorAll("iframe.ppsgen-builder-preview-frame"); for (var i = 0; i < fs.length; i++) { if (fs[i].contentWindow === e.source) { fs[i].style.height = Math.max(40, Math.min(4000, parseInt(d.height, 10) || 0)) + "px"; } } });'
      . '})();</script>';
    $onload = 'try { var cs = window.getComputedStyle(this); this.contentWindow.postMessage({ ppsgenPreview: \'style\', font: cs.fontFamily, color: cs.color }, \'*\'); } catch (e) {}';
    return $listener . '<iframe class="ppsgen-builder-preview-frame" src="' . esc_url($src) . '" title="' . esc_attr($type === 'popup' ? __('CES Popup preview', 'popup-by-supsystic') : __('CES Form preview', 'popup-by-supsystic')) . '" style="display:block;width:100%;height:120px;border:0;background:transparent;" loading="eager" onload="' . esc_attr($onload) . '"></iframe>';
  }

  /**
   * admin-ajax.php?action=ppsgen_builder_preview&type=form|popup&id=N&nonce=…: a whole HTML page with the form or popup
   * as in the CES editor preview. Only that object's files are listed; a form submit is not sent; a popup is open in place.
   */
  public static function ajaxPreview(): void
  {
    nocache_headers();
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    // The block editor can be cross-origin isolated (WordPress client-side media): an iframe in it needs a COEP of its own
    header('Cross-Origin-Embedder-Policy: credentialless');
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked right here
    $nonce = isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '';
    if (!current_user_can('edit_posts') || !wp_verify_nonce($nonce, self::PREVIEW_ACTION)) {
      status_header(403);
      echo self::previewMessage(__('The preview needs you to be signed in. Reload the editor.', 'popup-by-supsystic'));
      exit();
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $type = isset($_GET['type']) && $_GET['type'] === 'popup' ? 'popup' : 'form';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
    if (class_exists('FramePpsgen')) {
      FramePpsgen::_init(true);
    }
    $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
    $module = $frame ? $frame->getModule($type) : null;
    if (!$module) {
      echo self::previewMessage(__('CES is not set up yet: open CES in wp-admin once, then reload the editor.', 'popup-by-supsystic'));
      exit();
    }
    // A preview is not a visit: a form inside a popup is drawn through its shortcode, which would count a view
    add_filter('ppsgen_count_form_view', '__return_false');
    if ($type === 'popup') {
      $res = self::popupPreviewData($module, $id);
    } else {
      $res = $id && $module->getModel()->getFormById($id) ? $module->getView()->renderPreview([], $id) : null;
    }
    if (!is_array($res) || empty($res['html'])) {
      echo self::previewMessage(is_string($res) && $res !== '' ? $res : ($type === 'popup' ? __('This popup was not found.', 'popup-by-supsystic') : __('This form was not found.', 'popup-by-supsystic')));
      exit();
    }
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a whole page made of CES's own preview parts
    echo self::previewDocument($res, $frame);
    exit();
  }

  /** The popup as the popup editor previews it, read from the database and drawn in place ("embed") */
  private static function popupPreviewData($module, int $id)
  {
    $model = $module->getModel();
    $popup = $id ? $model->getPopupById($id) : null;
    if (empty($popup)) {
      return null;
    }
    $settings = $model->_prepareValueFromStore($popup['settings'] ?? '');
    $design = $model->_prepareValueFromStore($popup['design'] ?? '');
    $settings = is_array($settings) ? $settings : [];
    $design = is_array($design) ? $design : [];
    // As on the site (PopupViewPpsgen::renderPopupView)
    foreach (['show_overlay', 'popup_anim_show', 'popup_anim_hide'] as $key) {
      if (!empty($design[$key])) {
        $settings[$key] = $design[$key];
      }
    }
    // The editor preview takes each element flat (its settings next to field_type, form_id…)
    $fields = [];
    foreach ((array) $model->getPopupFields($id) as $field) {
      if (!is_array($field)) {
        continue;
      }
      $fieldSettings = is_array($field['settings'] ?? null) ? $field['settings'] : [];
      unset($field['settings']);
      $fields[] = array_merge($fieldSettings, $field);
    }
    $popup['settings'] = $settings;
    $popup['design'] = $design;
    $popup['fields'] = $fields;
    $view = $module->getView();
    $view->assign('embed', true);
    return $view->renderPreview($popup);
  }

  private static function previewDocument(array $res, $frame): string
  {
    $styles = array_values(array_unique(array_filter((array) ($res['styles'] ?? []))));
    $scripts = array_values(array_unique(array_filter((array) ($res['scripts'] ?? []))));
    $html = (string) $res['html'];
    $component = $frame ? $frame->core('component') : null;
    $ajax = [
      'url' => admin_url('admin-ajax.php'),
      'prefix' => 'ppsgen',
      'cookiePath' => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/',
      'cfvNotices' => [
        'captchaRequired' => esc_html__('Captcha is required.', 'popup-by-supsystic'),
        'required' => esc_html__('This field is required.', 'popup-by-supsystic'),
      ],
      'cfvInputMaskDef' => $component && method_exists($component, 'getInputMaskDef') ? $component->getInputMaskDef() : [],
    ];
    // Fields with an input mask (phone…): the same library and setup as on the site
    if (strpos($html, 'data-mask') !== false) {
      $scripts[] = PPSGEN_PLUGIN_URL . 'public/assets/libs/inputmask/inputmask.min.js';
      $scripts[] = PPSGEN_PLUGIN_URL . 'public/assets/libs/inputmask/jquery.inputmask.min.js';
      $res['inline_scripts'] = (string) ($res['inline_scripts'] ?? '') . '<script>jQuery(function () {'
        . 'if (window.Inputmask && ppsgenFrontendAjax.cfvInputMaskDef) { Inputmask.extendDefinitions(ppsgenFrontendAjax.cfvInputMaskDef); }'
        . 'jQuery("input[data-mask]").each(function () { var m = jQuery(this).data("mask"); if (m && window.Inputmask) { new Inputmask({ mask: m, regex: true }).mask(this); } });'
        . '});</script>';
    }
    $out = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">';
    // Links open in a new tab instead of inside the editor
    $out .= '<base target="_blank">';
    foreach ($styles as $src) {
      $out .= '<link rel="stylesheet" href="' . esc_url($src) . '">';
    }
    $out .= '<style>html,body{margin:0;padding:0;background:transparent;}body{padding:2px 0;overflow:hidden;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;}</style>';
    $css = (string) ($res['css'] ?? '');
    if (strpos($html, 'ppsgenPopup') !== false) {
      // A popup is sized in vh (max-height 90vh…). In this iframe vh would be the iframe's own height, which follows the
      // content: the popup would shrink with it. Measure vh against a 900px-high screen instead, as on a laptop.
      $css = (string) preg_replace_callback('/(\d*\.?\d+)vh\b/', static function ($m) {
        return round((float) $m[1] * 9, 2) . 'px';
      }, $css);
      $out .= '<style>.ppsgenPopup,.ppsgenPopupScrollable{max-height:810px;}</style>';
    }
    $out .= '<style id="ppsgen-preview-style">' . str_replace('</', '<\/', $css) . '</style>';
    $out .= '</head><body class="ppsgen-builder-preview">';
    // Texts without a font of their own take the page's font and colour, as on the site (the iframe has no theme CSS)
    $out .= '<script>(function () { try { var cs = window.frameElement && window.getComputedStyle(window.frameElement); if (cs && cs.fontFamily) { document.body.style.fontFamily = cs.fontFamily; } if (cs && cs.color) { document.body.style.color = cs.color; } } catch (e) {} })();</script>';
    $out .= $html;
    $out .= '<script>window.ppsgenFrontendAjax = ' . wp_json_encode($ajax) . ';</script>';
    foreach ($scripts as $src) {
      $out .= '<script src="' . esc_url($src) . '"></script>';
    }
    $out .= (string) ($res['inline_scripts'] ?? '');
    // Size the iframe to the content, on load and whenever the content changes size: directly (window.frameElement),
    // and by a message to the page around it, for editors where the iframe cannot reach it (a cross-origin isolated
    // block editor). That page answers with its font and colour (ppsgen.blocks.js).
    $out .= '<script>(function () {'
      . 'var f = null; try { f = window.frameElement; } catch (e) {}'
      . 'var last = 0;'
      . 'window.addEventListener("message", function (e) { var d = e.data; if (!d || d.ppsgenPreview !== "style") { return; } if (d.font) { document.body.style.fontFamily = d.font; } if (d.color) { document.body.style.color = d.color; } last = 0; setTimeout(fit, 30); });'
      . 'function fit() { var b = document.body; if (!b) { return; } var h = Math.ceil(Math.max(b.scrollHeight, b.offsetHeight)); h = Math.min(Math.max(h, 40), 4000); if (Math.abs(h - last) > 1) { last = h; if (f) { f.style.height = h + "px"; } try { window.parent.postMessage({ ppsgenPreview: "height", height: h }, "*"); } catch (e) {} } }'
      . 'window.addEventListener("load", fit); document.addEventListener("DOMContentLoaded", fit);'
      . 'if (window.ResizeObserver) { new ResizeObserver(fit).observe(document.body); }'
      . 'setTimeout(fit, 150); setTimeout(fit, 800); fit();'
      . '})();</script>';
    $out .= '</body></html>';
    return $out;
  }

  private static function previewMessage(string $text): string
  {
    return '<!doctype html><html><head><meta charset="utf-8"></head><body style="margin:0;padding:12px;font:13px/1.5 -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;color:#50575e;">'
      . esc_html($text)
      . '<script>if (window.frameElement) { window.frameElement.style.height = (document.body.scrollHeight + 4) + "px"; }</script></body></html>';
  }

  /* ------------------------------------------------------------------ Elementor */

  public static function hookElementor(): void
  {
    if (defined('ELEMENTOR_VERSION') && version_compare(ELEMENTOR_VERSION, '3.5.0', '<')) {
      add_action('elementor/widgets/widgets_registered', [__CLASS__, 'registerElementorWidgets']);
    } else {
      add_action('elementor/widgets/register', [__CLASS__, 'registerElementorWidgets']);
    }
    add_action('elementor/editor/after_enqueue_styles', [__CLASS__, 'elementorIconStyle']);
    add_action('elementor/elements/categories_registered', [__CLASS__, 'elementorCategory'], 5);
    add_action('elementor/editor/before_enqueue_scripts', [__CLASS__, 'elementorEditorScript']);
  }

  /** A new "CES Popup" widget shows its popup by the popup's rules (widgets saved before keep "embed", the stored default) */
  public static function elementorEditorScript(): void
  {
    wp_register_script('ppsgen-elementor-editor', false, ['jquery'], PPSGEN_VERSION, true);
    wp_enqueue_script('ppsgen-elementor-editor');
    wp_add_inline_script('ppsgen-elementor-editor', "jQuery(window).on('elementor:init',function(){if(!window.elementor||!elementor.hooks){return;}"
      . "elementor.hooks.addAction('panel/open_editor/widget/supsystic-ces-popup',function(panel,model){var s=model&&model.get('settings');"
      . "if(!s||s.get('object_id')||s.get('display')==='popup'){return;}"
      . "var c=elementor.getContainer?elementor.getContainer(model.get('id')):null;"
      . "if(c&&window.\$e){\$e.run('document/elements/settings',{container:c,settings:{display:'popup'},options:{external:true}});}else{s.set('display','popup');}});});");
  }

  /**
   * The shared "Supsystic" category at the top of the Elementor panel, unless another Supsystic plugin added it.
   * Elementor has no public API for the order: the move uses reflection and, if anything differs in an Elementor
   * version, the category just stays where add_category put it (plugins/.claude/fix/shared/gutenberg-supsystic-category.md)
   */
  public static function elementorCategory($em): void
  {
    if (!is_object($em) || !method_exists($em, 'add_category')) {
      return;
    }
    $cats = method_exists($em, 'get_categories') ? $em->get_categories() : [];
    if (isset($cats['supsystic'])) {
      return;
    }
    $em->add_category('supsystic', ['title' => 'Supsystic', 'icon' => 'supsystic-el-icon']);
    try {
      $p = new \ReflectionProperty($em, 'categories');
      $p->setAccessible(true);
      $all = $p->getValue($em);
      if (is_array($all) && isset($all['supsystic'])) {
        $p->setValue($em, ['supsystic' => $all['supsystic']] + $all);
      }
    } catch (\Throwable $e) {
      // The category stays where Elementor put it
    }
  }

  /** The Supsystic icon for the widgets in the Elementor panel: a mask in the colour of the other widget icons */
  public static function elementorIconStyle(): void
  {
    $url = esc_url(PPSGEN_MODULES_URL . 'dashboard/assets/img/menu-logo.png');
    wp_register_style('ppsgen-elementor-icon', false, [], PPSGEN_VERSION);
    wp_enqueue_style('ppsgen-elementor-icon');
    wp_add_inline_style('ppsgen-elementor-icon', '.elementor-element .icon .supsystic-el-icon::before,.supsystic-el-icon::before{content:"";display:inline-block;width:1em;height:1em;vertical-align:middle;background-color:currentColor;'
      . '-webkit-mask:url("' . $url . '") center / contain no-repeat;mask:url("' . $url . '") center / contain no-repeat;}');
  }

  public static function registerElementorWidgets($widgetsManager = null): void
  {
    if (self::$elementorRegistered || !class_exists('\Elementor\Widget_Base')) {
      return;
    }
    require_once PPSGEN_PLUGIN_DIR . 'core/BuilderElementorWidgets.php';
    if (!class_exists('PpsgenElementorFormWidget')) {
      return;
    }
    self::$elementorRegistered = true;
    foreach ([new PpsgenElementorFormWidget(), new PpsgenElementorPopupWidget()] as $widget) {
      if ($widgetsManager && method_exists($widgetsManager, 'register')) {
        $widgetsManager->register($widget);
      } elseif ($widgetsManager && method_exists($widgetsManager, 'register_widget_type')) {
        $widgetsManager->register_widget_type($widget);
      }
    }
  }

  /** The Elementor editor (its AJAX widget render) or its preview page: show the preview iframe, not the shortcode */
  public static function isElementorEditor(): bool
  {
    if (!class_exists('\Elementor\Plugin') || !isset(\Elementor\Plugin::$instance) || !is_object(\Elementor\Plugin::$instance)) {
      return false;
    }
    $el = \Elementor\Plugin::$instance;
    if (isset($el->editor) && is_object($el->editor) && method_exists($el->editor, 'is_edit_mode') && $el->editor->is_edit_mode()) {
      return true;
    }
    return isset($el->preview) && is_object($el->preview) && method_exists($el->preview, 'is_preview_mode') && $el->preview->is_preview_mode();
  }

  /* ------------------------------------------------------------------ admin bar "+ New" */

  public static function addAdminBarNewItems($wpAdminBar): void
  {
    if (!is_object($wpAdminBar) || !self::isCesMode() || !current_user_can('manage_options')) {
      return;
    }
    // The Supsystic icon of the "+ New" items, as in every Supsystic plugin (fix/shared/adminbar-new-items.md)
    $icon = '<img src="' . esc_url(PPSGEN_MODULES_URL . 'dashboard/assets/img/menu-logo.png') . '" alt="" width="16" height="16" style="width:16px;height:16px;vertical-align:middle;margin:-3px 6px 0 0;display:inline-block;">';
    $wpAdminBar->add_menu([
      'parent' => 'new-content',
      'id' => 'ppsgen-admin-bar-new-form',
      'title' => $icon . esc_html__('Form', 'popup-by-supsystic'),
      'href' => admin_url('admin.php?page=ppsgen&tab=template_add&template_type=form'),
    ]);
    $wpAdminBar->add_menu([
      'parent' => 'new-content',
      'id' => 'ppsgen-admin-bar-new-popup',
      'title' => $icon . esc_html__('Popup', 'popup-by-supsystic'),
      'href' => admin_url('admin.php?page=ppsgen&tab=template_add&template_type=popup'),
    ]);
  }
}
