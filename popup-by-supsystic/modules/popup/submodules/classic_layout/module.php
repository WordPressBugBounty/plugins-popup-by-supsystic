<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Popups moved from Classic Popup keep their own template and run on the Classic front-end runtime, carried by CES
 * (public/assets/classic/): same markup, same CSS, same scripts, same cookies — the visitor sees no change. Settings
 * are edited in CES; the runtime gets Classic's params.main rebuilt from them (mapping.php).
 * Plan: _work/fix/ces/classic-removal/PLAN.md.
 */
class ClassicLayoutSubmodulePpsgen extends BaseModulePpsgen
{
  /** @var array popups for ppsPopups on this page */
  protected $queue = [];
  protected $hooked = false;
  protected $renderer;
  protected $editorRegistered = false;

  public function init($context = 'backend')
  {
    parent::init();
  }

  /**
   * The "Classic layout" panel in the Content and Design tabs of the CES popup editor (view.php) and its save /
   * preview requests (controller.php, mod=popup/classic_layout). Priority 0 runs before CES PRO (1) and CES (10);
   * the panel answers only for moved popups, every other popup passes through to the usual editor.
   */
  public function registerEditor(): void
  {
    if ($this->editorRegistered) {
      return;
    }
    $this->editorRegistered = true;
    $dispatcher = $this->getFrame()->core('eventDispatcher');
    $view = $this->getView();
    $dispatcher->addFilter('popup.edit.template_html', [$view, 'filterEditTemplate'], 0);
    $dispatcher->addFilter('popup.edit.design_html', [$view, 'filterEditDesign'], 0);
    add_action('admin_enqueue_scripts', [$view, 'enqueueEditorAssets'], 20);
    // Stats tab: Classic's day-by-day history appended to whatever screen the rest of the chain gives (stats.php)
    require_once __DIR__ . '/stats.php';
    $dispatcher->addFilter('popup.edit.stats_html', ['ClassicLayoutStatsPpsgen', 'filterStatsHtml'], -100);
    // "Migrate to CES Design" (native.php): the button next to the panel's notice, and "Back to Classic design" above
    // the element builder of a migrated popup (before every other callback: it asks the rest of the chain itself)
    $dispatcher->addFilter('popup.edit.template_html', [$view, 'filterNativeTemplate'], -100);
    add_action('admin_enqueue_scripts', [$view, 'enqueueNativeAssets'], 21);
  }

  public function assetsUrl(): string
  {
    return PPSGEN_PLUGIN_URL . 'public/assets/classic/';
  }

  public function renderer(): ClassicLayoutRenderPpsgen
  {
    if (!$this->renderer) {
      require_once __DIR__ . '/render.php';
      $this->renderer = new ClassicLayoutRenderPpsgen($this->assetsUrl());
    }
    return $this->renderer;
  }

  /**
   * Called by the popup view for a moved popup that may show on this page: renders it the Classic way and puts it in
   * ppsPopups (printed with the footer scripts). Nothing is printed in place.
   */
  public function queuePopup(array $popup, array $params = []): string
  {
    $classic = $this->getModel()->classicPopup($popup);
    if (!$classic) {
      return '';
    }
    foreach ($this->queue as $queued) {
      if ((int) $queued['ces_id'] === (int) $classic['ces_id']) {
        return '';
      }
    }
    // CES PRO adds its Classic PRO features here (A/B variant swap, layered position, fonts...); null = not on the page
    $classic = apply_filters('ppsgen_classic_runtime_popup', $classic, $popup, $params);
    if (!is_array($classic)) {
      return '';
    }
    $this->queue[] = apply_filters('ppsgen_classic_prepared_popup', $this->renderer()->prepare($classic), $popup);
    $this->enqueueLayered($classic);
    // Triggers free in CES (frontend.triggers.js, on_exit, AdBlock bait): before the Classic runtime, as Classic loaded them
    ClassicLayoutTriggersPpsgen::enqueue($classic, $this->assetsUrl());
    $this->enqueueAssets();
    return '';
  }

  /**
   * Classic PRO's layered position (layered_popup module) on sites where it was on (model.php classic_pro_on): part of
   * the popup's look, kept with or without CES PRO; before the Classic runtime, as Classic loaded it
   */
  public function enqueueLayered(array $classic): void
  {
    $tpl = is_array($classic['params']['tpl'] ?? null) ? $classic['params']['tpl'] : [];
    $layered = !empty($tpl['enb_layered']) || (!empty($classic['ab_id']) && !empty($classic['ab_base_params']['tpl']['enb_layered']));
    if (!empty($classic['classic_layered']) && $layered) {
      wp_enqueue_script('ppsgen-classic-layered', $this->assetsUrl() . 'js/frontend.layered_popup.js', ['jquery'], PPSGEN_VERSION, true);
    }
  }

  protected function enqueueAssets(): void
  {
    $url = $this->assetsUrl();
    $ver = PPSGEN_VERSION;
    if (!$this->hooked) {
      $this->hooked = true;
      wp_enqueue_script('jquery');
      wp_enqueue_script('commonPps', $url . 'js/common.min.js', ['jquery'], $ver, true);
      wp_enqueue_script('corePps', $url . 'js/core.min.js', ['jquery', 'commonPps'], $ver, true);
      wp_enqueue_script('ppsgen-classic-popup', $url . 'js/frontend.popup.js', ['jquery', 'corePps'], $ver, true);
      wp_enqueue_style('ppsgen-classic-popup', $url . 'css/classic.popup.css', [], $ver);
      // Late enough for every popup of the page to be in the list (wp-admin: "Show in admin area" popups)
      add_action(is_admin() ? 'admin_print_footer_scripts' : 'wp_print_footer_scripts', [$this, 'printData'], 5);
    }
  }

  /** PPS_DATA and ppsPopups, the way Classic gave them to its scripts (wp_localize_script) */
  public function printData(): void
  {
    if (!$this->queue) {
      return;
    }
    $url = $this->assetsUrl();
    $ver = PPSGEN_VERSION;
    $groups = false;
    $oldAnims = $newAnims = false;
    foreach ($this->queue as $p) {
      $groups = $groups || !empty($p['params']['main']['groups']);
      if (!empty($p['params']['tpl']['anim'])) {
        if (!empty($p['params']['tpl']['anim']['old'])) {
          $oldAnims = true;
        } else {
          $newAnims = true;
        }
      }
    }
    if ($groups) {
      wp_enqueue_style('ppsgen-classic-owl', $url . 'css/owl.carousel.min.css', [], $ver);
      wp_enqueue_style('ppsgen-classic-owl-theme', $url . 'css/owl.theme.default.min.css', [], $ver);
      wp_enqueue_script('ppsgen-classic-owl', $url . 'js/owl.carousel.min.js', ['jquery'], $ver, true);
    }
    if ($oldAnims) {
      wp_enqueue_style('ppsgen-classic-magic', $url . 'css/magic.min.css', [], $ver);
    }
    if ($newAnims) {
      wp_enqueue_style('ppsgen-classic-animate', $url . 'css/animate.min.css', [], $ver);
    }
    $data = [
      'siteUrl' => trailingslashit(get_bloginfo('wpurl')),
      'imgPath' => $url . 'img/',
      'cssPath' => $url . 'css/',
      'loader' => $url . 'img/loading.gif',
      'close' => $url . 'img/cross.gif',
      'ajaxurl' => admin_url('admin-ajax.php'),
      'options' => ['disable_autosave' => '0'],
      'PPS_CODE' => 'pps',
      'jsPath' => $url . 'js/',
    ];
    wp_localize_script('corePps', 'PPS_DATA', apply_filters('ppsgen_classic_js_data', $data));
    wp_localize_script('ppsgen-classic-popup', 'ppsPopups', array_values($this->queue));
    // CES PRO enqueues the Classic PRO runtime (triggers, closing, layered, login...) for these popups
    do_action('ppsgen_classic_enqueue', $this->queue, $url);
  }

  // ---- requests from the Classic runtime (pl=pps), routed here by ajax.php -------------------------------------

  public function handleClassicAjax(string $mod, string $action, int $runtimeId): void
  {
    if ($mod === 'statistics' && $action === 'add') {
      $this->ajaxAddStat($runtimeId);
    } elseif ($mod === 'popup' && $action === 'updatenonce') {
      $this->ajaxUpdateNonce($runtimeId);
    }
  }

  /** Classic statistics/add: show, close and actions of a moved popup go to the CES statistics */
  protected function ajaxAddStat(int $runtimeId): void
  {
    // phpcs:disable WordPress.Security.NonceVerification -- Classic's daily connect_hash
    $hash = isset($_REQUEST['connect_hash']) ? sanitize_text_field(wp_unslash($_REQUEST['connect_hash'])) : '';
    $type = isset($_REQUEST['type']) ? sanitize_key(wp_unslash($_REQUEST['type'])) : '';
    $smType = isset($_REQUEST['sm_type']) ? sanitize_text_field(wp_unslash($_REQUEST['sm_type'])) : '';
    $isUnique = !empty($_REQUEST['is_unique']) ? 1 : 0;
    // phpcs:enable
    $expected = md5(gmdate('m-d-Y') . $runtimeId . (defined('NONCE_KEY') ? NONCE_KEY : ''));
    $popupId = $this->getModel()->popupIdByRuntimeId($runtimeId);
    if (!$popupId || !hash_equals($expected, $hash)) {
      wp_send_json(['error' => true, 'errors' => [], 'messages' => [], 'data' => []]);
    }
    $this->recordStat($popupId, $type, $smType, $isUnique);
    do_action('ppsgen_classic_stat', $popupId, $type, $smType, $isUnique);
    wp_send_json(['error' => false, 'errors' => [], 'messages' => [], 'data' => []]);
  }

  /**
   * Classic events in the CES statistics: show → view (unique), subscribe → submit, share / fb_like / age_verify /
   * login / registration → action (with the network or button as meta). close and subscribe_error have no CES total.
   */
  protected function recordStat(int $popupId, string $type, string $smType, int $isUnique): void
  {
    // The site's administrators and editors, known bots: not a visit (CES 2.3.2, as every CES popup)
    if (!CesStatsPpsgen::counts()) {
      return;
    }
    // Every Classic event also goes to the popup's day-by-day counts (the Classic statistics on its Stats tab)
    try {
      require_once __DIR__ . '/stats.php';
      ClassicLayoutStatsPpsgen::record($popupId, $type, $smType, $isUnique);
    } catch (\Throwable $e) {
      // Never break the runtime's request
    }
    $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
    $popupModule = $frame ? $frame->getModule('popup') : null;
    if (!$popupModule) {
      return;
    }
    $model = $popupModule->getModel();
    $userId = get_current_user_id();
    if ($type === 'show') {
      $model->statsAddTotalView($popupId);
      if ($isUnique) {
        $model->statsAddUniqueView($popupId);
      }
    } elseif ($type === 'subscribe') {
      $model->savePopupAction($popupId, 'submit', 'classic_subscribe', $userId, ['is_unique' => $isUnique]);
    } elseif (in_array($type, ['share', 'fb_like', 'age_verify', 'login', 'registration'], true)) {
      $meta = $type . ($smType !== '' ? ':' . substr($smType, 0, 60) : '');
      $model->savePopupAction($popupId, 'action', $meta, $userId, ['is_unique' => $isUnique]);
    }
  }

  /** Classic popup/updateNonce: fresh form nonces for pages served from a page cache */
  protected function ajaxUpdateNonce(int $runtimeId): void
  {
    // phpcs:ignore WordPress.Security.NonceVerification
    $getFor = isset($_REQUEST['get_for']) ? array_map('sanitize_text_field', (array) wp_unslash($_REQUEST['get_for'])) : [];
    $popupId = $this->getModel()->popupIdByRuntimeId($runtimeId);
    $update = [];
    if ($popupId) {
      $map = ['ppsSubscribeForm' => 'subscribe-', 'ppsLoginForm' => 'login-', 'ppsRegForm' => 'register-'];
      foreach ($getFor as $class) {
        if (isset($map[$class])) {
          $update[$class] = wp_create_nonce($map[$class] . $runtimeId);
        }
      }
    }
    wp_send_json(['error' => false, 'errors' => [], 'messages' => [], 'data' => ['update_for' => $update]]);
  }
}
