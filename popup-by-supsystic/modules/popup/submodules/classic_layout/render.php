<?php

if (!defined('ABSPATH')) {
  exit();
}

require_once __DIR__ . '/twig.php';

/**
 * Renders a popup moved from Classic Popup exactly the way Classic did (legacy/modules/popup/views/popup.php
 * generateHtml() and mod.php renderList()): the template's own HTML and CSS, its [placeholders], [if] blocks and the
 * Twig in its CSS. The result goes to the Classic front-end runtime (public/assets/classic/js/classic.popup.js) as
 * ppsPopups[i].rendered_html, like Classic. Golden tests compare this output with Classic's byte for byte.
 *
 * $popup is the Classic popup array: id (the Classic id), label, original_id, type (code), view_id,
 * params {main, tpl, opts_attrs}, html, css.
 */
class ClassicLayoutRenderPpsgen
{
  /** Settings that never go to the page (credentials of the subscribe services) — Classic's list */
  const PRIVATE_TPL_KEYS = [
    'sub_aweber_listname', 'sub_aweber_adtracking', 'sub_mailchimp_api_key', 'sub_mailchimp_lists', 'sub_ar_form_action',
    'sub_sga_id', 'sub_sga_list_id', 'sub_sga_activate_code', 'sub_gr_api_key', 'sub_ac_api_url', 'sub_ac_api_key',
    'sub_ac_lists', 'sub_mr_lists', 'sub_gr_lists', 'cycle_day', 'sub_ic_app_id', 'sub_ic_app_user', 'sub_ic_app_pass',
    'sub_ic_lists', 'sub_ck_api_key', 'sub_mem_acc_id', 'sub_mem_pud_key', 'sub_mem_priv_key', 'sub_4d_name', 'sub_4d_pass',
    'sub_ymlp_api_key', 'sub_ymlp_name', 'sub_vtig_url', 'sub_vtig_name', 'sub_vtig_key', 'sub_v6_api_key', 'sub_dms_api_user',
    'sub_dms_api_password', 'capt_site_key', 'capt_secret_key', 'sub_mm_username', 'sub_mm_api_key', 'sub_mm_lists',
    // the other captcha secrets (Classic printed them; never on the page in CES)
    'recapv3_secret_key', 'hcap_secret_key', 'turnstile_secret_key',
  ];

  /**
   * The subscribe settings the Classic scripts read on the page (public/assets/classic/js, CES PRO classic/): only these
   * "sub_*" keys go to ppsPopups. Service keys, lists, the owner's addresses and email texts stay on the server.
   */
  const PUBLIC_SUB_KEYS = ['sub_dest', 'sub_fields', 'sub_redirect_new_wnd', 'sub_redirect_to_btn_url'];

  /** @var string URL of public/assets/classic/ with a trailing slash */
  protected $assetsUrl;
  protected $twig;
  protected $animations;
  protected $closeButtons;
  protected $bullets;

  public function __construct(string $assetsUrl)
  {
    $this->assetsUrl = $assetsUrl;
  }

  /** One popup ready for ppsPopups on the page (Classic renderList() for one popup) */
  public function prepare(array $popup): array
  {
    $tpl = &$popup['params']['tpl'];
    if (!empty($tpl['anim_key']) && $tpl['anim_key'] != 'none') {
      $tpl['anim'] = $this->animationByKey($tpl['anim_key']);
    }
    if (isset($tpl['anim_duration']) && !empty($tpl['anim_duration'])) {
      $tpl['anim_duration'] = (float) $tpl['anim_duration'];
    }
    if (!isset($tpl['anim_duration']) || $tpl['anim_duration'] <= 0) {
      $tpl['anim_duration'] = 1000;
    }
    if (!empty($tpl['anim_close_key']) && $tpl['anim_close_key'] != 'none') {
      $tpl['anim_close'] = $this->animationByKey($tpl['anim_close_key']);
    }
    if (isset($tpl['anim_close_duration']) && !empty($tpl['anim_close_duration'])) {
      $tpl['anim_close_duration'] = (float) $tpl['anim_close_duration'];
    }
    unset($tpl);
    $popup['rendered_html'] = $this->generateHtml($popup, true);
    unset($popup['css'], $popup['html']);
    foreach (self::PRIVATE_TPL_KEYS as $key) {
      unset($popup['params']['tpl'][$key]);
    }
    // the popup's HTML is made above with every setting; the page gets only the subscribe settings its scripts read
    foreach (array_keys(is_array($popup['params']['tpl'] ?? null) ? $popup['params']['tpl'] : []) as $key) {
      if (strpos((string) $key, 'sub_') === 0 && !in_array($key, self::PUBLIC_SUB_KEYS, true)) {
        unset($popup['params']['tpl'][$key]);
      }
    }
    $popup['connect_hash'] = md5(gmdate('m-d-Y') . $popup['id'] . (defined('NONCE_KEY') ? NONCE_KEY : ''));
    return $popup;
  }

  /** @var string[] fonts already linked on this page (Classic linked each Google font once) */
  protected $linkedFonts = [];

  /**
   * Classic PRO fonts module modifyPopupCss(): fonts and colours of the label, the foot note and the text blocks.
   * Returns [css, fonts to link].
   */
  public static function fontsCss(array $popup): array
  {
    $shell = '#ppsPopupShell_' . $popup['view_id'];
    $tpl = is_array($popup['params']['tpl'] ?? null) ? $popup['params']['tpl'] : [];
    $fontSelectors = ['font_label' => '.ppsPopupLabel, .ppsPopupLabel *', 'font_footer' => '.ppsFootNote'];
    $colorSelectors = ['label_font_color' => '.ppsPopupLabel, .ppsPopupLabel *', 'footer_font_color' => '.ppsFootNote'];
    $blocks = $popup['params']['opts_attrs']['txt_block_number'] ?? null;
    if (is_scalar($blocks) && $blocks > 0 && $blocks < 100) {
      for ($i = 0; $i < $blocks; $i++) {
        $fontSelectors['font_txt_' . $i] = '.ppsPopupTxt_' . $i;
        $colorSelectors['text_font_color_' . $i] = '.ppsPopupTxt_' . $i;
      }
    }
    $css = '';
    $fonts = [];
    foreach ($fontSelectors as $key => $selector) {
      $font = $tpl[$key] ?? false;
      if (is_scalar($font) && $font && $font != 'default') {
        $css .= $shell . ' ' . $selector . ', ' . $shell . ' ' . $selector . ' * {font-family: ' . $font . ' !important;}';
        if (!in_array($font, $fonts)) {
          $fonts[] = $font;
        }
      }
    }
    foreach ($colorSelectors as $key => $selector) {
      $color = $tpl[$key] ?? false;
      if (is_scalar($color) && $color) {
        $css .= $shell . ' ' . $selector . ', ' . $shell . ' ' . $selector . ' * {color: ' . $color . ' !important;}';
      }
    }
    return [$css, $fonts];
  }

  /** Classic PRO fonts module modifyPopupHtml(): a Google Fonts link for the fonts not linked yet on this page */
  protected function fontLinks(array $fonts): string
  {
    $load = [];
    foreach ($fonts as $font) {
      if (!in_array($font, $this->linkedFonts)) {
        $this->linkedFonts[] = $font;
        $load[] = $font;
      }
    }
    // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- part of the popup's own markup, as in Classic
    return $load ? '<link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=' . implode('|', array_map('urlencode', $load)) . '">' : '';
  }

  /**
   * Fixes of Classic templates that never looked as their preview (CES 2.3.0), wrapped in ces-fix comment markers:
   * 10 "Informed": the e-mail field and the button were meant on one line, the default "Subscribe" button did not fit.
   * 20, 45, 47: fields stood out of the form. No ">" in these rules: the Classic runtime moves the CSS through a hidden element, where ">" becomes "&gt;".
   */
  public static function templateFixes(int $originalId, string $shell): string
  {
    if ($originalId === 10) {
      $f = $shell . ' .ppsSubscribeShell form';
      return '/*ces-fix*/' . $f . ' { display: flex; flex-wrap: wrap; align-items: flex-start; width: 100%; box-sizing: border-box; }'
        . $f . ' * { flex: 0 0 100%; }'
        . $f . ' input[type=email] { flex: 1 1 0; min-width: 0; width: auto !important; max-width: none; }'
        . $f . ' input[type=submit] { flex: 0 0 auto; }/*/ces-fix*/';
    }
    if (in_array($originalId, [20, 45, 47], true)) {
      // 20 "Discount", 45 "X-Mas Sale", 47 "Christmas": fields of 100% width plus their padding and border stood out
      // of the form (8-32px); counted inside the width as the templates meant
      $f = $shell . ' .ppsSubscribeShell';
      return '/*ces-fix*/' . $f . ' input[type=text], ' . $f . ' input[type=email], ' . $f . ' input[type=password], ' . $f . ' select, '
        . $f . ' textarea { box-sizing: border-box; }/*/ces-fix*/';
    }
    return '';
  }

  public function generateHtml(array $popup, bool $replaceStyleTag = true): string
  {
    $popup['html'] = (string) ($popup['html'] ?? '');
    $popup['css'] = (string) ($popup['css'] ?? '');
    if (!isset($popup['params']['tpl']) || !is_array($popup['params']['tpl'])) {
      $popup['params']['tpl'] = [];
    }
    $popup['view_html_id'] = 'ppsPopupShell_' . $popup['view_id'];
    $popup = apply_filters('ppsgen_classic_before_render', $popup);

    $popup['css'] .= $this->closeButtonCss($popup);
    $popup['css'] .= $this->bulletsCss($popup);
    $tpl = &$popup['params']['tpl'];
    if (!empty($tpl['enb_contact_form'])) {
      $popup['html'] = preg_replace('/<\s* input(.*?)type\=\"submit\"(.*?) >/xi', '', $popup['html']);
      if (class_exists('frameCfs')) {
        $tpl['sub_form_start'] = frameCfs::_()->getModule('forms')->showForm(['id' => $tpl['contact_form'] ?? 0]);
      } else {
        $tpl['sub_form_start'] = sprintf(
          /* translators: %s: link to the Contact Form plugin */
          __('Please enable <a href="%s" target="_blank">Contact Form plugin</a> to use this feature', 'popup-by-supsystic'),
          '//wordpress.org/support/plugin/contact-form-by-supsystic'
        );
      }
      $tpl['sub_form_end'] = $tpl['sub_fields_html'] = '';
    } elseif (!empty($tpl['enb_subscribe']) || !empty($tpl['enb_login']) || !empty($tpl['enb_reg'])) {
      $forms = $this->forms();
      unset($tpl);
      $start = $forms->formStart($popup);
      $end = $forms->formEnd($popup);
      $fields = $forms->fields($popup);
      $tpl = &$popup['params']['tpl'];
      $tpl['sub_form_start'] = $start;
      $tpl['sub_form_end'] = $end;
      $tpl['sub_fields_html'] = $fields;
    }
    // [if enb_subscribe] shows the form block for login and registration too
    if (empty($tpl['enb_subscribe']) && (!empty($tpl['enb_login']) || !empty($tpl['enb_reg']))) {
      $tpl['enb_subscribe'] = 1;
    }
    unset($tpl);
    if (!empty($popup['params']['tpl']['enb_sm'])) {
      $social = $this->social();
      $popup['params']['tpl']['sm_html'] = $social->html($popup);
      $popup['css'] .= $social->css($popup);
      // The brand icons are Font Awesome glyphs: its font on every page and preview that shows the buttons
      if (function_exists('wp_enqueue_style') && defined('PPSGEN_PLUGIN_URL')) {
        wp_enqueue_style('ppsgen-fa', PPSGEN_PLUGIN_URL . 'public/assets/libs/ppsgenfa/ppsgen-fa-all.min.css', [], PPSGEN_VERSION);
      }
    }
    if (($popup['type'] ?? '') === 'fb_like') {
      $popup['params']['tpl']['fb_like_widget_html'] = $this->fbLikeWidget($popup);
    }
    if (($popup['type'] ?? '') === 'video') {
      $popup['params']['tpl']['video_html'] = $this->videoHtml($popup);
    }

    $popup['html'] = self::clearTwig($popup['html']);
    $popup['css'] = $this->replaceTags($popup['css'], $popup);
    $popup['html'] = $this->replaceTags($popup['html'], $popup);
    $popup['html'] .= $this->imagesPreload($popup);

    // Two templates got a rule from Classic's own popupCss filters (popup/mod.php for 67, subscribe/mod.php for 54)
    $originalId = (int) ($popup['original_id'] ?? 0);
    if ($originalId === 67) {
      $popup['css'] .= '#ppsPopupShell_' . $popup['view_id'] . ' .ppsPopupClose { z-index: 101; }';
    } elseif ($originalId === 54) {
      $popup['css'] .= '#ppsPopupShell_' . $popup['view_id'] . ' .g-recaptcha { background-color: transparent; height: auto; }';
    }
    $popup['css'] .= self::templateFixes($originalId, '#ppsPopupShell_' . $popup['view_id']);
    // Fonts and text colours of Classic PRO's fonts module, for sites where it was on (model.php classic_fonts): they are
    // the popup's look, kept with or without CES PRO; CES PRO's runtime then leaves them to this
    $fonts = !empty($popup['classic_fonts']) ? self::fontsCss($popup) : ['', []];
    $popup['css'] .= $fonts[0];
    $popup['css'] = (string) apply_filters('ppsgen_classic_popup_css', $popup['css'], $popup);
    $popup['html'] = $this->fontLinks($fonts[1]) . $popup['html'];
    $popup['html'] = (string) apply_filters('ppsgen_classic_popup_html', $popup['html'], $popup);
    $tpl = ($replaceStyleTag ? '<span style="display: none;" id="ppsPopupStylesHidden_' . $popup['view_id'] . '">' : '<style type="text/css">') . $popup['css'] . ($replaceStyleTag ? '</span>' : '</style>') . $popup['html'];
    return $this->twig()->render($tpl, ['popup' => $popup]);
  }

  /** Classic reqPps::clearTwig(): template HTML never carries its own Twig */
  public static function clearTwig(string $str): string
  {
    return str_replace(['{{', '&#123;&#123;', '{{', '{%', '&#37;', '}}', '&#125;&#125;', '}}', '%}'], '', $str);
  }

  protected function twig(): ClassicLayoutTwigPpsgen
  {
    if (!$this->twig) {
      $this->twig = new ClassicLayoutTwigPpsgen([
        'adjust_brightness' => [__CLASS__, 'adjustBrightness'],
        'hex_to_rgba_str' => [__CLASS__, 'hexToRgbaStr'],
      ]);
    }
    return $this->twig;
  }

  public static function adjustBrightness($hex, $steps)
  {
    $steps = max(-255, min(255, (int) $steps));
    $hex = str_replace('#', '', (string) $hex);
    if (strlen($hex) == 3) {
      $hex = str_repeat(substr($hex, 0, 1), 2) . str_repeat(substr($hex, 1, 1), 2) . str_repeat(substr($hex, 2, 1), 2);
    }
    $return = '#';
    foreach (str_split($hex, 2) as $color) {
      $color = self::hexdecQuiet($color);
      $color = max(0, min(255, $color + $steps));
      $return .= str_pad(dechex($color), 2, '0', STR_PAD_LEFT);
    }
    return $return;
  }

  /** hexdec() without the PHP 7.4+ "invalid characters" deprecation; the same number for the same input */
  protected static function hexdecQuiet($str): int
  {
    $clean = preg_replace('/[^0-9a-fA-F]/', '', (string) $str);
    return $clean === '' ? 0 : (int) hexdec($clean);
  }

  public static function hexToRgbaStr($hex, $alpha = 1)
  {
    return 'rgba(' . implode(',', self::hexToRgb((string) $hex)) . ',' . $alpha . ')';
  }

  /** Classic utilsPps::hexToRgb() (an rgb()/rgba() value is read as it is) */
  public static function hexToRgb(string $hex): array
  {
    if (strpos($hex, 'rgb') !== false) {
      $nums = [];
      preg_match_all('/[\d.]+/', $hex, $m);
      foreach (array_slice($m[0], 0, 3) as $n) {
        $nums[] = (int) $n;
      }
      return $nums;
    }
    $hex = str_replace('#', '', $hex);
    if (strlen($hex) == 3) {
      $r = self::hexdecQuiet(substr($hex, 0, 1) . substr($hex, 0, 1));
      $g = self::hexdecQuiet(substr($hex, 1, 1) . substr($hex, 1, 1));
      $b = self::hexdecQuiet(substr($hex, 2, 1) . substr($hex, 2, 1));
    } else {
      $r = self::hexdecQuiet(substr($hex, 0, 2));
      $g = self::hexdecQuiet(substr($hex, 2, 2));
      $b = self::hexdecQuiet(substr($hex, 4, 2));
    }
    return [$r, $g, $b];
  }

  /** [key] placeholders, [if] blocks, [ID], [endif], [else], [wp_logout_url] (Classic _replaceTagsWithTwig) */
  protected function replaceTags(string $string, array &$popup): string
  {
    $string = (string) preg_replace_callback('/\[(if|elseif) (.+)\]/iU', function ($m) {
      return '{% ' . strtolower($m[1]) . ' ' . self::twigCondition($m[2]) . ' %}';
    }, $string);

    $from = ['ID', 'endif', 'else', 'wp_logout_url'];
    $to = [$popup['view_id'], '{% endif %}', '{% else %}', wp_logout_url()];
    add_shortcode('embed', [$this, 'processEmbedCode']);
    if (isset($popup['params']['tpl']) && is_array($popup['params']['tpl'])) {
      foreach ($popup['params']['tpl'] as $key => $val) {
        if (is_array($val)) {
          foreach ($val as $key2 => $val2) {
            if (is_array($val2)) {
              foreach ($val2 as $key3 => $val3) {
                if (is_array($val3)) {
                  continue;
                }
                $from[] = $key . '_' . $key2 . '_' . $key3;
                $to[] = $val3;
              }
            } else {
              $from[] = $key . '_' . $key2;
              $to[] = $val2;
            }
          }
        } else {
          // Shortcodes run in every text of the popup once (Classic: keys starting with txt_ / label; foot_note only
          // where "foot_note" is not at the start of the key, kept as it was)
          $key = (string) $key;
          if (!isset($popup['params_replaced']) && (strpos($key, 'txt_') === 0 || strpos($key, 'label') === 0 || strpos($key, 'foot_note'))) {
            $val = $popup['params']['tpl'][$key] = do_shortcode((string) $val);
          }
          $from[] = $key;
          $to[] = $val;
        }
      }
      $popup['params_replaced'] = true;
    }
    foreach ($to as $i => $v) {
      if ($i >= 4 && is_string($v)) {
        $to[$i] = str_replace(['{{', '{%', '{#', '}}', '%}', '#}'], ['&#123;&#123;', '&#123;%', '&#123;#', '&#125;&#125;', '%&#125;', '#&#125;'], $v);
      }
    }
    remove_shortcode('embed');
    foreach ($from as $i => $v) {
      $from[$i] = '[' . $v . ']';
    }
    // str_replace() wants strings: Classic values may be numbers, null or booleans
    foreach ($to as $i => $v) {
      $to[$i] = is_scalar($v) || $v === null ? (string) $v : '';
    }
    return str_replace($from, $to, $string);
  }

  /** [if name] / [if name == 'value'] / != / double quotes; anything else is a false condition */
  protected static function twigCondition(string $expr): string
  {
    $expr = trim(str_replace(['\\\'', '\\"'], ["'", '"'], $expr));
    if (preg_match('/^([A-Za-z0-9_]+)(?:\s*(==|!=)\s*(?:\'([A-Za-z0-9 _#.\-]*)\'|"([A-Za-z0-9 _#.\-]*)"))?$/', $expr, $m)) {
      $cond = 'popup.params.tpl.' . $m[1];
      if (!empty($m[2])) {
        $value = isset($m[4]) && $m[4] !== '' ? $m[4] : ($m[3] ?? '');
        $cond .= ' ' . $m[2] . " '" . $value . "'";
      }
      return $cond;
    }
    return 'false';
  }

  public function processEmbedCode($attrs, $url = '')
  {
    if (empty($url) && !empty($attrs['src'])) {
      $url = trim($attrs['src']);
    }
    if (empty($url)) {
      return false;
    }
    return wp_oembed_get($url, is_array($attrs) ? $attrs : []);
  }

  protected function imagesPreload(array $popup): string
  {
    $res = '';
    $count = (int) ($popup['params']['opts_attrs']['bg_number'] ?? 0);
    for ($i = 0; $i < $count; $i++) {
      if (($popup['params']['tpl']['bg_type_' . $i] ?? '') == 'img' && !empty($popup['params']['tpl']['bg_img_' . $i])) {
        $res .= '<img class="ppsPopupPreloadImg ppsPopupPreloadImg_' . $popup['view_id'] . '" src="' . $popup['params']['tpl']['bg_img_' . $i] . '" />';
      }
    }
    return $res;
  }

  // ---- close buttons, bullets, animations -------------------------------------------------------------------------

  public function closeButtons(): array
  {
    if ($this->closeButtons === null) {
      $big = ['top' => '-16px', 'right' => '-16px', 'width' => '42px', 'height' => '42px'];
      $this->closeButtons = [
        'none' => ['label' => __('None', 'popup-by-supsystic')],
        'classy_grey' => ['img' => 'classy_grey.png', 'add_style' => $big],
        'close-orange' => ['img' => 'close-orange.png', 'add_style' => $big],
        'close-red-in-circle' => ['img' => 'close-red-in-circle.png', 'add_style' => $big],
        'exclusive_close' => ['img' => 'exclusive_close.png', 'add_style' => ['top' => '-10px', 'right' => '-35px', 'width' => '31px', 'height' => '31px']],
        'lists_black' => ['img' => 'lists_black.png', 'add_style' => ['top' => '-10px', 'right' => '-10px', 'width' => '25px', 'height' => '25px']],
        'while_close' => ['img' => 'while_close.png', 'add_style' => ['top' => '15px', 'right' => '15px', 'width' => '20px', 'height' => '19px']],
        'red_close' => ['img' => 'close-red.png', 'add_style' => ['top' => '15px', 'right' => '20px', 'width' => '25px', 'height' => '25px']],
        'yellow_close' => ['img' => 'close-yellow.png', 'add_style' => $big],
        'sqr_close' => ['img' => 'sqr-close.png', 'add_style' => ['top' => '25px', 'right' => '20px', 'width' => '25px', 'height' => '25px']],
        'close-black-in-white-circle' => ['img' => 'close-black-in-white-circle.png', 'add_style' => ['top' => '16px', 'right' => '16px', 'width' => '32px', 'height' => '32px']],
        'circle_big_new_close' => ['img' => 'circle_big_new_close.png', 'add_style' => ['top' => '0', 'right' => '0', 'width' => '31px', 'height' => '31px']],
      ];
      foreach ($this->closeButtons as $key => $data) {
        if (isset($data['img'])) {
          $this->closeButtons[$key]['img_url'] = $this->assetsUrl . 'img/close_btns/' . $data['img'];
        }
      }
      $this->closeButtons = apply_filters('ppsgen_classic_close_buttons', $this->closeButtons);
    }
    return $this->closeButtons;
  }

  public function bullets(): array
  {
    if ($this->bullets === null) {
      $base = ['list-style' => 'none', 'background-repeat' => 'no-repeat', 'padding-left' => '30px'];
      $this->bullets = [
        'none' => ['label' => __('None (standard)', 'popup-by-supsystic')],
        'classy_blue' => ['img' => 'classy_blue.png', 'add_style' => $base + ['line-height' => '100%', 'margin-bottom' => '10px', 'min-height' => '18px']],
        'circle_green' => ['img' => 'circle_green.png', 'add_style' => $base + ['min-height' => '18px']],
        'lists_green' => ['img' => 'lists_green.png', 'add_style' => $base + ['margin-bottom' => '10px', 'min-height' => '25px']],
        'tick' => ['img' => 'tick.png', 'add_style' => $base + ['line-height' => '100%', 'margin-bottom' => '10px', 'min-height' => '18px']],
        'tick_blue' => ['img' => 'tick_blue.png', 'add_style' => $base + ['line-height' => '100%', 'margin-bottom' => '10px', 'min-height' => '18px']],
        'ticks' => ['img' => 'ticks.png', 'add_style' => $base + ['line-height' => '100%', 'margin-bottom' => '10px', 'min-height' => '18px']],
        'pop_icon' => ['img' => 'pop_icon.jpg', 'add_style' => $base + ['line-height' => '100%', 'background-position' => 'left center', 'margin-bottom' => '15px']],
        // Classic listed line-height twice; the second value (30px) is the one that stays, in the first place
        'circle_big_new' => ['img' => 'circle_big_new.png', 'add_style' => ['list-style' => 'none', 'background-repeat' => 'no-repeat', 'padding-left' => '40px', 'line-height' => '30px', 'background-position' => 'left center', 'margin-bottom' => '5px']],
      ];
      foreach ($this->bullets as $key => $data) {
        if (isset($data['img'])) {
          $this->bullets[$key]['img_url'] = $this->assetsUrl . 'img/bullets/' . $data['img'];
        }
        $this->bullets[$key]['rtl_style'] = ['padding-left' => '0', 'padding-right' => '30px', 'background-position' => 'top right'];
      }
    }
    return $this->bullets;
  }

  protected static function arrToCss(array $data): string
  {
    $res = '';
    foreach ($data as $k => $v) {
      $res .= $k . ':' . $v . ';';
    }
    return $res;
  }

  protected function closeButtonCss(array $popup): string
  {
    $key = $popup['params']['tpl']['close_btn'] ?? '';
    $buttons = $this->closeButtons();
    if (!empty($key) && $key !== 'none' && isset($buttons[$key]['img_url'])) {
      $btn = $buttons[$key];
      $styles = ['position' => 'absolute', 'background-image' => 'url("' . $btn['img_url'] . '")', 'background-repeat' => 'no-repeat'];
      if (isset($btn['add_style'])) {
        $styles = array_merge($styles, $btn['add_style']);
      }
      return '#ppsPopupShell_' . $popup['view_id'] . ' .ppsPopupClose { ' . self::arrToCss($styles) . ' }';
    }
    if (!empty($key) && $key !== 'none') {
      // A close button Classic did not know: Classic printed a rule with an empty picture
      return '#ppsPopupShell_' . $popup['view_id'] . ' .ppsPopupClose { position:absolute;background-image:url("");background-repeat:no-repeat; }';
    }
    return '#ppsPopupShell_' . $popup['view_id'] . ' .ppsPopupClose { display: none; }';
  }

  protected function bulletsCss(array $popup): string
  {
    $key = $popup['params']['tpl']['bullets'] ?? '';
    $all = $this->bullets();
    if (empty($key) || $key === 'none' || !isset($all[$key]['img_url'])) {
      return '';
    }
    $bullets = $all[$key];
    $styles = ['background-image' => 'url("' . $bullets['img_url'] . '");'];
    if (isset($bullets['add_style'])) {
      foreach ($bullets['add_style'] as $i => $s) {
        $bullets['add_style'][$i] = $s . ' !important';
      }
      $styles = array_merge($styles, $bullets['add_style']);
    }
    if (function_exists('is_rtl') && is_rtl()) {
      foreach ($bullets['rtl_style'] as $i => $s) {
        $bullets['rtl_style'][$i] = $s . ' !important';
      }
      $styles = array_merge($styles, $bullets['rtl_style']);
    }
    return '#ppsPopupShell_' . $popup['view_id'] . ' ul li { ' . self::arrToCss($styles) . ' }';
  }

  public function animations(): array
  {
    if ($this->animations === null) {
      $old = [
        'puff' => ['Puff', 'puffIn', 'puffOut'], 'vanish' => ['Vanish', 'vanishIn', 'vanishOut'],
        'open_down_left' => ['Open down left', 'openDownLeftRetourn', 'openDownLeft'], 'open_down_right' => ['Open down right', 'openDownRightRetourn', 'openDownRight'],
        'perspective_down' => ['Perspective down', 'perspectiveDownRetourn', 'perspectiveDown'], 'perspective_up' => ['Perspective up', 'perspectiveUpRetourn', 'perspectiveUp'],
        'slide_down' => ['Slide down', 'slideDownRetourn', 'slideDown'], 'slide_up' => ['Slide up', 'slideUpRetourn', 'slideUp'],
        'swash' => ['Swash', 'swashIn', 'swashOut'], 'foolis' => ['Foolis', 'foolishIn', 'foolishOut'],
        'tin_right' => ['Tin right', 'tinRightIn', 'tinRightOut'], 'tin_left' => ['Tin left', 'tinLeftIn', 'tinLeftOut'],
        'tin_up' => ['Tin up', 'tinUpIn', 'tinUpOut'], 'tin_down' => ['Tin down', 'tinDownIn', 'tinDownOut'],
        'boing' => ['Boing', 'boingInUp', 'boingOutDown'],
        'space_right' => ['Space right', 'spaceInRight', 'spaceOutRight'], 'space_left' => ['Space left', 'spaceInLeft', 'spaceOutLeft'],
        'space_up' => ['Space up', 'spaceInUp', 'spaceOutUp'], 'space_down' => ['Space down', 'spaceInDown', 'spaceOutDown'],
      ];
      $new = [
        'bounce' => ['Bounce', 'bounceIn', 'bounceOut'], 'bounce_up' => ['Bounce Up', 'bounceInUp', 'bounceOutUp'],
        'bounce_down' => ['Bounce Down', 'bounceInDown', 'bounceOutDown'], 'bounce_left' => ['Bounce Left', 'bounceInLeft', 'bounceOutLeft'],
        'bounce_right' => ['Bounce Right', 'bounceInRight', 'bounceOutRight'],
        'fade' => ['Fade', 'fadeIn', 'fadeOut'], 'fade_up' => ['Fade Up', 'fadeInUp', 'fadeOutUp'], 'fade_down' => ['Fade Down', 'fadeInDown', 'fadeOutDown'],
        'fade_left' => ['Fade Left', 'fadeInLeft', 'fadeOutLeft'], 'fade_right' => ['Fade Right', 'fadeInRight', 'fadeOutRight'],
        'flip_x' => ['Flip X', 'flipInX', 'flipOutX'], 'flip_y' => ['Flip Y', 'flipInY', 'flipOutY'],
        'rotate' => ['Rotate', 'rotateIn', 'rotateOut'], 'rotate_up_left' => ['Rotate Up Left', 'rotateInUpLeft', 'rotateOutUpLeft'],
        'rotate_up_right' => ['Rotate Up Right', 'rotateInUpRight', 'rotateOutUpRight'], 'rotate_down_left' => ['Rotate Down Left', 'rotateInDownLeft', 'rotateOutDownLeft'],
        'rotate_down_right' => ['Rotate Down Right', 'rotateInDownRight', 'rotateOutDownRight'],
        // Classic merged these over the old slide_up / slide_down: the animate.css versions are the ones used
        'slide_up' => ['Slide Up', 'slideInUp', 'slideOutUp'], 'slide_down' => ['Slide Down', 'slideInDown', 'slideOutDown'],
        'slide_left' => ['Slide Left', 'slideInLeft', 'slideOutLeft'], 'slide_right' => ['Slide Right', 'slideInRight', 'slideOutRight'],
        'zoom' => ['Zoom', 'zoomIn', 'zoomOut'], 'zoom_up' => ['Zoom Up', 'zoomInUp', 'zoomOutUp'], 'zoom_down' => ['Zoom Down', 'zoomInDown', 'zoomOutDown'],
        'zoom_left' => ['Zoom Left', 'zoomInLeft', 'zoomOutLeft'], 'zoom_right' => ['Zoom Right', 'zoomInRight', 'zoomOutRight'],
        'light_speed' => ['Light Speed', 'lightSpeedIn', 'lightSpeedOut'], 'roll' => ['Rolling!', 'rollIn', 'rollOut'],
      ];
      $list = ['none' => ['label' => __('None', 'popup-by-supsystic')]];
      foreach ($old as $key => $a) {
        $list[$key] = ['label' => $a[0], 'show_class' => $a[1], 'hide_class' => $a[2], 'old' => true];
      }
      foreach ($new as $key => $a) {
        $list[$key] = ['label' => $a[0], 'show_class' => $a[1], 'hide_class' => $a[2]];
      }
      $this->animations = $list;
    }
    return $this->animations;
  }

  public function animationByKey(string $key)
  {
    $list = $this->animations();
    return $list[$key] ?? false;
  }

  // ---- types ------------------------------------------------------------------------------------------------------

  protected function fbLikeWidget(array $popup): string
  {
    $tpl = $popup['params']['tpl'];
    $res = '';
    if (!empty($tpl['fb_enb_label'])) {
      $res .= '<div>' . ($popup['label'] ?? '') . '</div>';
    }
    $res .=
      '<div id="fb-root"></div>
		<script>(function(d, s, id) {
		  var js, fjs = d.getElementsByTagName(s)[0];
		  if (d.getElementById(id)) return;
		  js = d.createElement(s); js.id = id;
		  js.src = "//connect.facebook.net/' .
      get_locale() .
      '/sdk.js#xfbml=1&version=v2.5&appId=1612081092370131";
		  fjs.parentNode.insertBefore(js, fjs);
		}(document, \'script\', \'facebook-jssdk\'));</script>';
    $res .= '<div class="fb-page fb_iframe_widget"';
    $opts = [
      'href' => ['html' => 'text'],
      'tabs' => ['html' => 'selectlist'],
      'hide_cover' => ['html' => 'checkbox'],
      'show_facepile' => ['html' => 'checkbox'],
      'hide_cta' => ['html' => 'checkbox'],
      'small_header' => ['html' => 'checkbox'],
      'adapt_container_width' => ['html' => 'checkbox'],
    ];
    $fb = $tpl['fb_like_opts'] ?? [];
    foreach ($opts as $key => $data) {
      if ($data['html'] == 'checkbox') {
        $value = !empty($fb[$key]) ? 'true' : 'false';
      } else {
        $value = $fb[$key] ?? '';
      }
      if (is_array($value)) {
        $value = implode(',', $value);
      }
      $res .= ' data-' . str_replace('_', '-', $key) . '="' . $value . '"';
    }
    if (!empty($tpl['width'])) {
      $res .= ' data-width="' . $tpl['width'] . '"';
    }
    if (!empty($tpl['height'])) {
      $res .= ' data-height="' . $tpl['height'] . '"';
    }
    return $res . '></div>';
  }

  protected function videoHtml(array $popup): string
  {
    $tpl = $popup['params']['tpl'];
    $url = (string) ($tpl['video_url'] ?? '');
    if ($url === '') {
      return '';
    }
    // wp_oembed_get() does not read YouTube /embed/ addresses: use the watch address
    if (strpos($url, 'www.youtube.com/embed/') !== false) {
      if (preg_match("/^(?:http(?:s)?:\/\/)?(?:www\.)?(?:m\.)?(?:youtu\.be\/|youtube\.com\/(?:(?:watch)?\?(?:.*&)?v(?:i)?=|(?:embed|v|vi|user)\/))([^\?&\"'>]+)/", $url, $m) && $m[1]) {
        $url = 'https://www.youtube.com/watch?v=' . $m[1];
      }
    }
    $attrs = [];
    $opts = $popup['params']['opts_attrs'] ?? [];
    if (!empty($opts['video_width_as_popup'])) {
      $attrs['width'] = $tpl['width'] ?? '';
    }
    if (!empty($opts['video_height_as_popup'])) {
      $attrs['height'] = $tpl['height'] ?? '';
    }
    // YouTube starts from the front-end script
    if (!empty($tpl['video_autoplay']) && (!isset($tpl['video_type']) || $tpl['video_type'] !== 'youtube')) {
      $attrs['autoplay'] = 1;
    }
    if (!empty($tpl['vide_hide_controls'])) {
      $attrs['vide_hide_controls'] = 1;
    }
    if (!empty($tpl['video_hide_rel'])) {
      $attrs['video_hide_rel'] = 1;
    }
    add_filter('oembed_result', [$this, 'modifyEmbedResult'], 10, 3);
    $res = (string) wp_oembed_get($url, $attrs);
    remove_filter('oembed_result', [$this, 'modifyEmbedResult'], 10);
    if ($res === '' && strpos($url, site_url()) === 0) {
      $res = $this->selfHostedVideo($url, $attrs);
    }
    return $res;
  }

  protected function selfHostedVideo(string $url, array $attrs): string
  {
    $list = [];
    if (isset($attrs['width'])) {
      $list['width'] = $attrs['width'];
    }
    if (isset($attrs['height'])) {
      $list['height'] = $attrs['height'];
    }
    if (!empty($attrs['autoplay'])) {
      $list['autoplay'] = 1;
    }
    if (empty($attrs['vide_hide_controls'])) {
      $list['controls'] = 1;
    }
    $list['autobuffer'] = 1;
    $list['src'] = $url;
    $str = '';
    foreach ($list as $k => $v) {
      $str .= $k . '="' . $v . '" ';
    }
    return '<video ' . $str . '>
			<div class="fallback">
				<p>You must have an HTML5 capable browser.</p>
			</div>
		</video>';
  }

  public function modifyEmbedResult($html, $url, $attrs)
  {
    $add = [];
    foreach ((array) $attrs as $k => $v) {
      if ($k == 'autoplay' && $v) {
        $add['autoplay'] = '1';
      } elseif ($k == 'vide_hide_controls' && $v) {
        $add['controls'] = '0';
      } elseif ($k == 'video_hide_rel' && $v) {
        $add['rel'] = '0';
      }
    }
    if ($add && preg_match('/\<iframe.+src\=\"(?P<SRC>.+)\"/iUs', (string) $html, $m) && !empty($m['SRC'])) {
      $newSrc = $m['SRC'] . (strpos($m['SRC'], '?') ? '&' : '?') . http_build_query($add);
      $html = str_replace($m['SRC'], $newSrc, $html);
    }
    return $html;
  }

  // ---- parts in their own files -----------------------------------------------------------------------------------

  protected function forms(): ClassicLayoutFormsPpsgen
  {
    require_once __DIR__ . '/forms.php';
    return new ClassicLayoutFormsPpsgen();
  }

  protected function social(): ClassicLayoutSocialPpsgen
  {
    require_once __DIR__ . '/social.php';
    return new ClassicLayoutSocialPpsgen($this->assetsUrl);
  }
}
