<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The banner about the move to CES, made like the banner of Contact Form
 * (contact-form-by-supsystic supsystic_promo cesBanner): the CES mark, "Classic Popup is now part of CES", the progress
 * of the move, one button to the move page of CES (Popups › Move from Classic Popup, where the whole move is done) and
 * the CES PRO offer PopupToCES30 as a code chip with a copy button. Two texts: Classic Popup free, and with the Classic
 * PRO add-on (its PRO popups move into CES Free too). No offer while CES PRO has a working license. The banner cannot be
 * closed: like the Contact Form one, it folds into a one-line strip, kept per user.
 * Two places, one banner: the Classic Popup admin pages in Classic mode (admin_notices), and the Popups list of CES in CES
 * mode while some Classic popups are not moved yet (html('ces'), printed by popup/tpl/list.php).
 */
class PpsgenClassicMoveBanner
{
  const FOLDED_META = 'ppsgen_classic_move_banner_folded';
  const AJAX = 'ppsgen_classic_move_banner_fold';
  /** User meta: "Hide" on the CES popup list (CES 2.3.0) */
  const HIDDEN_META = 'ppsgen_classic_move_banner_hidden';
  const AJAX_HIDE = 'ppsgen_classic_move_banner_hide';

  public static function init(): void
  {
    // Inside the content column of the Classic Popup pages, above the page (as the Contact Form banner)
    add_action('admin_init', [__CLASS__, 'hookClassic']);
    add_action('wp_ajax_' . self::AJAX, [__CLASS__, 'ajaxFold']);
    add_action('wp_ajax_' . self::AJAX_HIDE, [__CLASS__, 'ajaxHide']);
  }

  public static function hookClassic(): void
  {
    if (class_exists('dispatcherPps')) {
      dispatcherPps::addAction('discountMsg', [__CLASS__, 'render'], 1);
    }
  }

  /** Classic Popup pages in Classic mode, for those who can move popups */
  protected static function shouldShow(): bool
  {
    return function_exists('ppsgen_is_legacy_admin_page') && ppsgen_is_legacy_admin_page()
      && function_exists('ppsgen_is_legacy_active') && ppsgen_is_legacy_active()
      && current_user_can('manage_options') && class_exists('FramePpsgen');
  }

  /** The move model of CES (Popups › Move from Classic Popup) */
  protected static function model()
  {
    $frame = FramePpsgen::getInstance();
    $popup = $frame ? $frame->getModule('popup') : null;
    if (!$popup) {
      return null;
    }
    if (!$popup->getSubmod('classic_import')) {
      $popup->registerSubmodule('classic_import');
    }
    $sub = $popup->getSubmod('classic_import');
    return $sub ? $sub->getModel() : null;
  }

  /** The Classic PRO add-on is on this site (its license module runs in Classic mode) */
  protected static function hasClassicPro(): bool
  {
    return (bool) apply_filters('ppsgen_classic_pro_present', class_exists('framePps') && framePps::_() && framePps::_()->getModule('license'));
  }

  public static function isFolded(): bool
  {
    $userId = get_current_user_id();
    if (!$userId) {
      return false;
    }
    // CES 2.3.0: a one-line strip until the user opens it (the lists and editors start right under it); their own
    // choice (open or folded) is kept as before
    $meta = get_user_meta($userId, self::FOLDED_META, true);
    return $meta === '' ? true : (bool) $meta;
  }

  /** AJAX of the "Hide" button (CES list): the banner is not shown to this user any more */
  public static function ajaxHide(): void
  {
    check_ajax_referer(self::AJAX, 'nonce');
    $userId = get_current_user_id();
    if (!$userId || !current_user_can('manage_options')) {
      wp_send_json_error();
    }
    update_user_meta($userId, self::HIDDEN_META, 1);
    wp_send_json_success();
  }

  /** AJAX of the fold button: keeps the choice of the current user */
  public static function ajaxFold(): void
  {
    check_ajax_referer(self::AJAX, 'nonce');
    $userId = get_current_user_id();
    if (!$userId || !current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $folded = isset($_POST['folded']) && sanitize_text_field(wp_unslash($_POST['folded'])) === '1';
    update_user_meta($userId, self::FOLDED_META, $folded ? 1 : 0);
    wp_send_json_success(['folded' => $folded]);
  }

  /**
   * The move and offer state for the Classic Popup Overview (one source with the banner): popups moved / all, the button
   * to the CES move page, the PopupToCES30 offer (null with CES PRO), Classic PRO on the site, CES PRO active.
   */
  public static function state(): array
  {
    $model = class_exists('FramePpsgen') ? self::model() : null;
    $progress = $model && method_exists($model, 'countProgress') ? $model->countProgress() : ['total' => 0, 'moved' => 0];
    $allMoved = $progress['total'] > 0 && $progress['moved'] >= $progress['total'];
    $coupon = $model && method_exists($model, 'getCoupon') ? $model->getCoupon() : null;
    return (array) apply_filters('ppsgen_classic_move_state', [
      'total' => (int) $progress['total'],
      'moved' => (int) $progress['moved'],
      'allMoved' => $allMoved,
      'url' => class_exists('ClassicImportSubmodulePpsgen') ? ClassicImportSubmodulePpsgen::getPageUrl(['from' => 'overview']) : '',
      'label' => $allMoved ? __('Open your popups in CES', 'popup-by-supsystic') : __('Move my popups to CES', 'popup-by-supsystic'),
      'coupon' => $coupon,
      'classicPro' => self::hasClassicPro(),
      'cesPro' => function_exists('ppsgen_is_pro_license_active') && ppsgen_is_pro_license_active(),
    ]);
  }

  /** The PopupToCES30 chip for other places (Overview); empty with CES PRO */
  public static function couponChip(string $context = 'overview'): string
  {
    $model = class_exists('FramePpsgen') ? self::model() : null;
    return $model ? self::couponHtml($model, self::hasClassicPro(), $context) : '';
  }

  /** The CES PRO offer: badge, text, the code chip with a copy button and the button to CES PRO with the code */
  protected static function couponHtml($model, bool $classicPro, string $context = 'classic_banner'): string
  {
    $coupon = $model && method_exists($model, 'getCoupon') ? $model->getCoupon() : null;
    if (!$coupon) {
      return '';
    }
    $text = $classicPro
      /* translators: %d: discount in percent */
      ? sprintf(__('Keep your PRO features in CES: Classic Popup PRO users save %d%% on CES PRO with the code', 'popup-by-supsystic'), (int) $coupon['discount'])
      /* translators: %d: discount in percent */
      : sprintf(__('Classic Popup users save %d%% on CES PRO with the code', 'popup-by-supsystic'), (int) $coupon['discount']);
    $url = add_query_arg(['utm_source' => 'plugin', 'utm_medium' => $context, 'utm_campaign' => 'popup_to_ces30'], $coupon['url']);
    return '<div class="ppsgen-cmb-coupon is-' . esc_attr($context) . '">' .
      '<span class="ppsgen-cmb-coupon-badge">-' . (int) $coupon['discount'] . '%</span>' .
      '<span class="ppsgen-cmb-coupon-text">' . esc_html($text) . '</span>' .
      '<button type="button" class="ppsgen-cmb-coupon-code" data-ppsgen-cmb-copy="' . esc_attr($coupon['code']) . '" data-copied="' . esc_attr__('Copied', 'popup-by-supsystic') . '" title="' . esc_attr__('Copy the code', 'popup-by-supsystic') . '">' .
      '<b>' . esc_html($coupon['code']) . '</b><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><span class="ppsgen-cmb-coupon-copied" aria-live="polite"></span></button>' .
      '<a class="ppsgen-cmb-coupon-buy" href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html__('Get CES PRO', 'popup-by-supsystic') . '<span class="dashicons dashicons-arrow-right-alt" aria-hidden="true"></span></a>' .
      '</div>';
  }

  /** Classic Popup admin pages (Classic mode) */
  public static function render(): void
  {
    if (!self::shouldShow()) {
      return;
    }
    // The Overview tab is the CES landing itself (hero, move steps, coupon): no banner on top of it
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the admin tab to show
    if (isset($_GET['tab']) && is_string($_GET['tab']) && sanitize_key(wp_unslash($_GET['tab'])) === 'overview') {
      return;
    }
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in html()
    echo self::html('classic');
  }

  /**
   * The banner markup with its style and script. $context 'classic': the Classic Popup pages (also when every popup is
   * moved: "Open your popups in CES"); 'ces': the Popups list of CES, only while some Classic popups are not moved.
   * Empty without Classic popups of the user or without the right to move them.
   */
  public static function html(string $context = 'classic'): string
  {
    if (!current_user_can('manage_options') || !class_exists('FramePpsgen')) {
      return '';
    }
    $model = self::model();
    if (!$model || !method_exists($model, 'countProgress') || !class_exists('ClassicImportSubmodulePpsgen')) {
      return '';
    }
    $progress = $model->countProgress();
    $allMoved = $progress['moved'] >= $progress['total'];
    if ($progress['total'] <= 0 || ($context === 'ces' && $allMoved)) {
      return '';
    }
    // CES list (2.3.0): nothing left to do once every Classic popup is moved and runs in CES (the automatic move is done),
    // or when the user hid it
    if ($context === 'ces') {
      $move = get_option('ppsgen_classic_migration');
      if (is_array($move) && ($move['status'] ?? '') === 'done') {
        return '';
      }
      if (get_user_meta(get_current_user_id(), self::HIDDEN_META, true)) {
        return '';
      }
    }
    $classicPro = self::hasClassicPro();
    $url = ClassicImportSubmodulePpsgen::getPageUrl(['from' => $context === 'ces' ? 'popups' : 'classic']);
    $folded = self::isFolded();
    $coupon = self::couponHtml($model, $classicPro);
    ob_start();
    ?>
    <section class="ppsgen-cmb is-<?php echo esc_attr($context); ?><?php echo $folded ? ' is-folded' : ''; ?>" data-ppsgen-cmb data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(self::AJAX)); ?>" aria-label="<?php esc_attr_e('Classic Popup is now part of CES', 'popup-by-supsystic'); ?>">
      <div class="ppsgen-cmb-art" aria-hidden="true">
        <span class="ppsgen-cmb-node is-popup"><span class="dashicons dashicons-welcome-widgets-menus"></span></span>
        <span class="ppsgen-cmb-node is-form"><span class="dashicons dashicons-feedback"></span></span>
        <span class="ppsgen-cmb-node is-crm"><span class="dashicons dashicons-groups"></span></span>
        <span class="ppsgen-cmb-node is-mail"><span class="dashicons dashicons-email-alt"></span></span>
        <span class="ppsgen-cmb-core">CES</span>
      </div>
      <div class="ppsgen-cmb-body">
        <p class="ppsgen-cmb-eyebrow"><span class="dashicons dashicons-migrate" aria-hidden="true"></span><span><?php esc_html_e('Classic Popup is now part of CES', 'popup-by-supsystic'); ?></span></p>
        <h3 class="ppsgen-cmb-title"><?php esc_html_e('Popups, forms, a CRM and email automation in one free plugin', 'popup-by-supsystic'); ?></h3>
        <p class="ppsgen-cmb-text">
          <?php if ($classicPro) { ?>
            <?php esc_html_e('Your Classic PRO popups move into the Customer Engagement System even on CES Free, with every design and setting: what needs CES PRO there is kept and marked. Classic Popup PRO keeps working as it is until you switch each popup.', 'popup-by-supsystic'); ?>
          <?php } else { ?>
            <?php esc_html_e('Move your Classic popups to the Customer Engagement System for free, in one click: designs, display rules and subscribers. Your Classic popups keep working as they are until you switch each one.', 'popup-by-supsystic'); ?>
          <?php } ?>
        </p>
        <?php if ($progress['moved'] > 0) { ?>
          <div class="ppsgen-cmb-progress">
            <span class="ppsgen-cmb-bar"><span style="width: <?php echo (int) round(100 * $progress['moved'] / $progress['total']); ?>%"></span></span>
            <span><?php
            /* translators: 1: moved popups, 2: all popups */
            echo esc_html(sprintf(__('%1$d of %2$d popups moved to CES', 'popup-by-supsystic'), $progress['moved'], $progress['total']));
            ?></span>
          </div>
        <?php } ?>
        <div class="ppsgen-cmb-actions">
          <a class="ppsgen-cmb-cta" href="<?php echo esc_url($url); ?>"><?php echo $allMoved ? esc_html__('Open your popups in CES', 'popup-by-supsystic') : esc_html__('Move your popups to CES', 'popup-by-supsystic'); ?><span class="dashicons dashicons-arrow-right-alt" aria-hidden="true"></span></a>
          <span class="ppsgen-cmb-note"><?php esc_html_e('Everything is done on the move page of CES: move, check, switch each popup or go back.', 'popup-by-supsystic'); ?></span>
        </div>
        <?php echo $coupon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above ?>
      </div>
      <?php if ($context === 'ces') { ?>
      <button type="button" class="ppsgen-cmb-hide" data-ppsgen-cmb-hide title="<?php esc_attr_e('Hide', 'popup-by-supsystic'); ?>" aria-label="<?php esc_attr_e('Hide', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
      <?php } ?>
      <button type="button" class="ppsgen-cmb-fold" data-ppsgen-cmb-fold aria-expanded="<?php echo $folded ? 'false' : 'true'; ?>" title="<?php echo $folded ? esc_attr__('Show more', 'popup-by-supsystic') : esc_attr__('Show less', 'popup-by-supsystic'); ?>" data-title-more="<?php esc_attr_e('Show more', 'popup-by-supsystic'); ?>" data-title-less="<?php esc_attr_e('Show less', 'popup-by-supsystic'); ?>">
        <span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span>
      </button>
    </section>
    <?php
    // The style and the script go to the page footer: the CES admin pages pass their markup through wp_kses
    if (!has_action('admin_footer', [__CLASS__, 'assets'])) {
      add_action('admin_footer', [__CLASS__, 'assets']);
    }
    return (string) ob_get_clean();
  }

  public static function assets(): void
  {
    ?>
    <style>
      .ppsgen-cmb{position:relative;display:flex;align-items:center;gap:22px;margin:12px 20px 14px 2px;padding:20px 56px 20px 22px;overflow:hidden;border:1px solid rgba(74,232,234,.28);border-radius:14px;background:radial-gradient(70% 140% at 100% 0%,rgba(74,232,234,.2) 0,rgba(74,232,234,0) 60%),radial-gradient(60% 120% at 0% 100%,rgba(55,125,255,.24) 0,rgba(55,125,255,0) 60%),linear-gradient(160deg,#26384c 0%,#1d2b3c 100%);box-shadow:0 14px 34px -22px rgba(15,23,42,.8);color:#c9d5e2;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;font-size:14px;line-height:1.5}
      .ppsgen-cmb *,.ppsgen-cmb *::before,.ppsgen-cmb *::after{box-sizing:border-box}
      .ppsgen-cmb .dashicons{width:auto;height:auto;font-size:inherit;line-height:1}
      .ppsgen-cmb-art{position:relative;flex:none;width:96px;height:96px}
      .ppsgen-cmb-core{position:absolute;top:28px;left:28px;display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:linear-gradient(135deg,#4ae8ea 0%,#0e8a93 100%);box-shadow:0 8px 18px -8px rgba(74,232,234,.9);color:#fff;font-size:11px;font-weight:800;letter-spacing:.04em}
      .ppsgen-cmb-node{position:absolute;display:grid;place-items:center;width:28px;height:28px;border:1px solid rgba(255,255,255,.16);border-radius:9px;background:rgba(255,255,255,.08);color:#7ff8ef;font-size:14px;animation:ppsgenCmbNode 4s ease-in-out infinite}
      .ppsgen-cmb-node.is-popup{top:0;left:0}.ppsgen-cmb-node.is-form{top:0;right:0;animation-delay:1s}.ppsgen-cmb-node.is-crm{bottom:0;right:0;animation-delay:2s}.ppsgen-cmb-node.is-mail{bottom:0;left:0;animation-delay:3s}
      @keyframes ppsgenCmbNode{0%,70%,100%{border-color:rgba(255,255,255,.16);background:rgba(255,255,255,.08)}15%,40%{border-color:rgba(127,248,239,.6);background:rgba(74,232,234,.2)}}
      .ppsgen-cmb-body{flex:1 1 auto;min-width:0}
      .ppsgen-cmb .ppsgen-cmb-eyebrow{display:inline-flex;align-items:center;gap:6px;margin:0 0 6px;padding:2px 10px;border:1px solid rgba(74,232,234,.35);border-radius:999px;background:rgba(74,232,234,.12);color:#7ff8ef;font-size:11px;font-weight:700;letter-spacing:.05em;line-height:1.6;text-transform:uppercase}
      .ppsgen-cmb .ppsgen-cmb-title{margin:0;padding:0;color:#fff;font-size:18px;font-weight:700;line-height:1.35}
      .ppsgen-cmb .ppsgen-cmb-text{max-width:780px;margin:4px 0 0;color:#c9d5e2;font-size:13.5px;line-height:1.55}
      .ppsgen-cmb-progress{display:flex;align-items:center;gap:10px;margin-top:10px;color:#e2e9f1;font-size:12.5px;font-weight:600}
      .ppsgen-cmb-bar{display:block;width:160px;height:6px;overflow:hidden;border-radius:999px;background:rgba(255,255,255,.14)}
      .ppsgen-cmb-bar span{display:block;height:100%;border-radius:999px;background:#4ae8ea}
      .ppsgen-cmb-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px 16px;margin-top:14px}
      .ppsgen-cmb a.ppsgen-cmb-cta{display:inline-flex;align-items:center;gap:8px;height:38px;padding:0 18px;border-radius:10px;background:#4ae8ea;box-shadow:0 12px 26px -12px rgba(74,232,234,.7);color:#fff;font-size:14px;font-weight:700;text-decoration:none;text-shadow:0 1px 2px rgba(19,32,46,.35);transition:background-color .15s}
      .ppsgen-cmb a.ppsgen-cmb-cta:hover,.ppsgen-cmb a.ppsgen-cmb-cta:focus{background:#2fd3d6;color:#fff}
      .ppsgen-cmb-note{color:#9fb0c3;font-size:12.5px}
      .ppsgen-cmb .ppsgen-cmb-hide{position:absolute;top:12px;right:48px;display:grid;place-items:center;width:30px;height:30px;margin:0;padding:0;border:0;border-radius:50%;background:rgba(255,255,255,.1);color:#c9d5e2;cursor:pointer}.ppsgen-cmb .ppsgen-cmb-hide:hover{background:rgba(255,255,255,.2);color:#fff}.ppsgen-cmb.is-folded .ppsgen-cmb-hide{top:50%;margin-top:-15px}.ppsgen-cmb.is-ces,.ppsgen-cmb.is-ces.is-folded{padding-right:92px}
      .ppsgen-cmb .ppsgen-cmb-fold{position:absolute;top:12px;right:12px;display:grid;place-items:center;width:30px;height:30px;margin:0;padding:0;border:0;border-radius:50%;background:rgba(255,255,255,.1);color:#c9d5e2;font-size:16px;cursor:pointer}
      .ppsgen-cmb .ppsgen-cmb-fold:hover,.ppsgen-cmb .ppsgen-cmb-fold:focus-visible{background:rgba(255,255,255,.2);color:#fff}
      .ppsgen-cmb-coupon{display:flex;flex-wrap:wrap;align-items:center;gap:8px 10px;margin-top:14px;padding:9px 12px;border:1px dashed rgba(255,210,122,.55);border-radius:10px;background:rgba(255,190,43,.08);color:#f6e7c8;font-size:13px;line-height:1.4}
      .ppsgen-cmb-coupon-badge{padding:1px 8px;border-radius:999px;background:#ffbe2b;color:#1d2b3c;font-size:12px;font-weight:800}
      .ppsgen-cmb-coupon-text{font-weight:600}
      .ppsgen-cmb .ppsgen-cmb-coupon-code{position:relative;display:inline-flex;align-items:center;gap:7px;height:28px;margin:0;padding:0 10px;border:1px solid rgba(255,210,122,.7);border-radius:7px;background:rgba(255,255,255,.08);color:#ffd27a;font-family:Consolas,Monaco,monospace;font-size:13px;letter-spacing:.06em;cursor:pointer}
      .ppsgen-cmb .ppsgen-cmb-coupon-code:hover,.ppsgen-cmb .ppsgen-cmb-coupon-code:focus-visible{border-color:#ffd27a;background:rgba(255,210,122,.16);outline:none}
      .ppsgen-cmb-coupon-code b{font-weight:800}
      .ppsgen-cmb-coupon-copied{position:absolute;bottom:calc(100% + 6px);left:50%;padding:2px 8px;border-radius:6px;background:#0f172a;color:#fff;font-family:inherit;font-size:11px;letter-spacing:0;white-space:nowrap;opacity:0;transform:translateX(-50%);transition:opacity .15s;pointer-events:none}
      .ppsgen-cmb-coupon-code.is-copied .ppsgen-cmb-coupon-copied{opacity:1}
      .ppsgen-cmb a.ppsgen-cmb-coupon-buy{display:inline-flex;align-items:center;gap:6px;margin-left:auto;color:#ffd27a;font-size:13px;font-weight:700;text-decoration:none}
      .ppsgen-cmb a.ppsgen-cmb-coupon-buy:hover{color:#fff}
      /* Folded: one line with the CES mark, "Classic Popup is now part of CES", the code and the unfold button */
      .ppsgen-cmb.is-folded{gap:12px;padding:8px 52px 8px 12px}
      .ppsgen-cmb.is-folded .ppsgen-cmb-art{flex:0 0 30px;width:30px;height:30px}
      .ppsgen-cmb.is-folded .ppsgen-cmb-node{display:none}
      .ppsgen-cmb.is-folded .ppsgen-cmb-core{top:0;left:0;width:30px;height:30px;border-radius:9px;font-size:9px}
      .ppsgen-cmb.is-folded .ppsgen-cmb-body{display:flex;flex-wrap:nowrap;align-items:center;gap:14px}
      .ppsgen-cmb.is-folded .ppsgen-cmb-title,.ppsgen-cmb.is-folded .ppsgen-cmb-text,.ppsgen-cmb.is-folded .ppsgen-cmb-progress,.ppsgen-cmb.is-folded .ppsgen-cmb-note,.ppsgen-cmb.is-folded .ppsgen-cmb-coupon-text,.ppsgen-cmb.is-folded .ppsgen-cmb-coupon-buy{display:none}
      .ppsgen-cmb.is-folded .ppsgen-cmb-eyebrow{margin:0;white-space:nowrap}
      .ppsgen-cmb.is-folded .ppsgen-cmb-actions{margin:0}
      .ppsgen-cmb.is-folded a.ppsgen-cmb-cta{height:28px;padding:0 12px;font-size:12.5px;box-shadow:none}
      .ppsgen-cmb.is-folded .ppsgen-cmb-coupon{flex:0 0 auto;flex-wrap:nowrap;gap:8px;margin:0 0 0 auto;padding:0;border:0;background:none}
      .ppsgen-cmb.is-folded .ppsgen-cmb-coupon-code{height:26px}
      .ppsgen-cmb.is-folded .ppsgen-cmb-fold{top:50%;margin-top:-15px}
      .ppsgen-cmb.is-folded .ppsgen-cmb-fold .dashicons{transform:rotate(180deg)}
      .ppsgen-cmb.is-ces{margin:0 0 18px;border-radius:12px}
      .supsystic-container > .ppsgen-cmb.is-classic{margin:0 0 16px}
      .ppsgen-theme-dark .ppsgen-cmb.is-ces{border-color:rgba(74,232,234,.22);box-shadow:none;background:radial-gradient(70% 140% at 100% 0%,rgba(74,232,234,.16) 0,rgba(74,232,234,0) 60%),radial-gradient(60% 120% at 0% 100%,rgba(55,125,255,.18) 0,rgba(55,125,255,0) 60%),linear-gradient(160deg,#1f2b3a 0%,#171f2b 100%)}
      @media screen and (max-width:782px){.ppsgen-cmb{gap:14px;margin:12px 10px 10px 0;padding:16px 44px 16px 16px}.ppsgen-cmb-art{display:none}.ppsgen-cmb .ppsgen-cmb-title{font-size:16px}.ppsgen-cmb.is-folded .ppsgen-cmb-art{display:block}.ppsgen-cmb.is-folded .ppsgen-cmb-actions,.ppsgen-cmb.is-folded .ppsgen-cmb-coupon-badge{display:none}}
    </style>
    <script>
      (function () {
        var banner = document.querySelector('[data-ppsgen-cmb]');
        if (!banner) { return; }
        banner.addEventListener('click', function (event) {
          var copy = event.target.closest('[data-ppsgen-cmb-copy]');
          if (copy) {
            var code = copy.getAttribute('data-ppsgen-cmb-copy');
            var done = function () {
              copy.querySelector('.ppsgen-cmb-coupon-copied').textContent = copy.getAttribute('data-copied') || 'Copied';
              copy.classList.add('is-copied');
              setTimeout(function () { copy.classList.remove('is-copied'); }, 1600);
            };
            if (navigator.clipboard && window.isSecureContext) {
              navigator.clipboard.writeText(code).then(done, done);
            } else {
              var area = document.createElement('textarea');
              area.value = code;
              document.body.appendChild(area);
              area.select();
              try { document.execCommand('copy'); } catch (e) {}
              document.body.removeChild(area);
              done();
            }
            return;
          }
          var hide = event.target.closest('[data-ppsgen-cmb-hide]');
          if (hide) {
            banner.remove();
            var hb = new FormData();
            hb.append('action', '<?php echo esc_js(self::AJAX_HIDE); ?>');
            hb.append('nonce', banner.getAttribute('data-nonce'));
            fetch(banner.getAttribute('data-ajax-url'), { method: 'POST', credentials: 'same-origin', body: hb });
            return;
          }
          var fold = event.target.closest('[data-ppsgen-cmb-fold]');
          if (!fold) { return; }
          var folded = !banner.classList.contains('is-folded');
          banner.classList.toggle('is-folded', folded);
          fold.setAttribute('aria-expanded', folded ? 'false' : 'true');
          fold.setAttribute('title', fold.getAttribute(folded ? 'data-title-more' : 'data-title-less'));
          var body = new FormData();
          body.append('action', '<?php echo esc_js(self::AJAX); ?>');
          body.append('nonce', banner.getAttribute('data-nonce'));
          body.append('folded', folded ? '1' : '0');
          fetch(banner.getAttribute('data-ajax-url'), { method: 'POST', credentials: 'same-origin', body: body });
        });
      })();
    </script>
    <?php
  }
}

PpsgenClassicMoveBanner::init();
