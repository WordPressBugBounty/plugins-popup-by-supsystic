<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Editor of a popup moved from Classic Popup (settings.layout = classic): the CES Content and Design tabs show the
 * Classic template settings instead of the element builder and the CES design form. One field list drives the panel
 * (view.php), the save (controller.php: getLayout → change only the posted keys → saveLayout) and the preview.
 *
 * What Classic's editor tabs had, minus Main (When & where is the CES tab): Design (size, backgrounds, overlay, close
 * button, bullets, responsive mode, scroll, redirect), Texts, type settings (video, iframe, PDF, Facebook page),
 * Subscribe, Social, Animation, Contact Form, CSS / HTML code; PRO: fonts, layered position, login / registration,
 * captcha, blacklist, custom subscribe fields and presets.
 *
 * Values are stored as strings, like Classic's form posts. An unchecked box removes its key (Classic did not post it;
 * the front-end script reads "0" as on). Raw HTML / CSS needs unfiltered_html; without it texts go through
 * wp_kses_post and code changes are refused.
 */
class ClassicLayoutEditorPpsgen
{
  /** Runtime id of the popup in the preview, so its cookies (pps_show_<id>…) never touch the real popup */
  const PREVIEW_ID_BASE = 9000000;

  const FIELD_KEY_RE = '/^[A-Za-z0-9_\-]{1,64}$/';

  /** @var ClassicLayoutSubmodulePpsgen */
  protected $module;

  public function __construct($module)
  {
    $this->module = $module;
  }

  // ---- who may edit what ------------------------------------------------------------------------------------------

  /** PRO-only settings are shown and saved only while CES PRO runs with its editing tools */
  public static function isPro(): bool
  {
    $pro = defined('PPSGEN_PRO_PLUGIN_DIR');
    if ($pro && function_exists('ppsgen_pro_incompatible') && ppsgen_pro_incompatible()) {
      $pro = false;
    }
    if ($pro && function_exists('ppsgen_is_pro_editing_restricted') && ppsgen_is_pro_editing_restricted()) {
      $pro = false;
    }
    return (bool) apply_filters('ppsgen_classic_editor_is_pro', $pro);
  }

  /**
   * Classic's "Position on the page" (9 places, next to an element or the last click) works for this popup: where
   * Classic PRO's layered module was on at the move, with CES PRO, or once turned on in this editor (Free since 2.3.0)
   */
  public static function layeredOn(array $layout): bool
  {
    return self::isPro() || in_array('layered_popup', (array) ($layout['classic_pro_on'] ?? []), true);
  }

  /** The layout as the editor shows it: a stored position that never showed on the site (layered module off) is off */
  public static function effectiveLayout(array $layout): array
  {
    if (!empty($layout['tpl']['enb_layered']) && !self::layeredOn($layout)) {
      $layout['tpl']['enb_layered'] = 0;
    }
    return $layout;
  }

  /** Turned on in the editor: from now on the popup gets the position on the site (free layered script) */
  public static function markLayered(array $layout): array
  {
    if (!empty($layout['tpl']['enb_layered']) && !in_array('layered_popup', (array) ($layout['classic_pro_on'] ?? []), true)) {
      $layout['classic_pro_on'] = array_values(array_merge((array) ($layout['classic_pro_on'] ?? []), ['layered_popup']));
    }
    return $layout;
  }

  public static function canUnfiltered(): bool
  {
    return current_user_can('unfiltered_html');
  }

  public static function isClassicPopup($options): bool
  {
    return is_array($options) && is_array($options['settings'] ?? null) && ($options['settings']['layout'] ?? '') === 'classic';
  }

  // ---- lists --------------------------------------------------------------------------------------------------------

  protected function renderer(): ClassicLayoutRenderPpsgen
  {
    return $this->module->renderer();
  }

  public function closeButtons(array $layout): array
  {
    $res = [];
    foreach ($this->renderer()->closeButtons() as $key => $data) {
      // Classic: the age verification template (52) has no close button to choose
      if ((int) ($layout['original_id'] ?? 0) === 52 && ($layout['type'] ?? '') === 'age_verify' && $key !== 'none') {
        continue;
      }
      $res[$key] = ['label' => $data['label'] ?? $key, 'img' => $data['img_url'] ?? ''];
    }
    return $res;
  }

  public function bullets(): array
  {
    $res = [];
    foreach ($this->renderer()->bullets() as $key => $data) {
      $res[$key] = ['label' => $data['label'] ?? $key, 'img' => $data['img_url'] ?? ''];
    }
    return $res;
  }

  /** Classic's editor offered the animate.css list; an older (magic.css) choice stays selectable while it is set */
  public function animations(string $current, bool $close): array
  {
    $res = [];
    foreach ($this->renderer()->animations() as $key => $data) {
      if (!empty($data['old']) && $key !== $current) {
        continue;
      }
      $res[$key] = (string) ($data['label'] ?? $key);
    }
    if ($close) {
      $res['none'] = __('Same as opening', 'popup-by-supsystic');
    }
    return $res;
  }

  public function socialNetworks(): array
  {
    require_once __DIR__ . '/social.php';
    $social = new ClassicLayoutSocialPpsgen($this->module->assetsUrl());
    $res = [];
    foreach ($social->getAvailableLinks() as $key => $data) {
      $res[(string) $key] = (string) ($data['label'] ?? $key);
    }
    return $res;
  }

  /** Classic's "Subscribe to" list; PRO services are listed and need CES PRO */
  public function destinations(): array
  {
    $free = [
      'wordpress' => __('WordPress', 'popup-by-supsystic'),
      'aweber' => __('Aweber', 'popup-by-supsystic'),
      'mailchimp' => __('MailChimp', 'popup-by-supsystic'),
      'mailpoet' => __('MailPoet', 'popup-by-supsystic'),
      'jetpack' => __('Jetpack', 'popup-by-supsystic'),
    ];
    $pro = [
      'activecampaign' => __('Active Campaign', 'popup-by-supsystic'),
      'arpreach' => __('arpReach', 'popup-by-supsystic'),
      'benchmarkemail' => __('Benchmark', 'popup-by-supsystic'),
      'campaignmonitor' => __('Campaign Monitor', 'popup-by-supsystic'),
      'constantcontact' => __('Constant Contact', 'popup-by-supsystic'),
      'convertkit' => __('ConvertKit (Kit)', 'popup-by-supsystic'),
      'dotmailer' => __('Dotdigital (dotmailer)', 'popup-by-supsystic'),
      'get_response' => __('GetResponse', 'popup-by-supsystic'),
      'icontact' => __('iContact', 'popup-by-supsystic'),
      'infusionsoft' => __('Keap (Infusionsoft)', 'popup-by-supsystic'),
      'madmimi' => __('Mad Mimi', 'popup-by-supsystic'),
      'mailrelay' => __('Mailrelay', 'popup-by-supsystic'),
      'myemma' => __('Emma', 'popup-by-supsystic'),
      'salesforce' => __('Salesforce', 'popup-by-supsystic'),
      'sendgrid' => __('SendGrid', 'popup-by-supsystic'),
      'sendinblue' => __('Brevo (Sendinblue)', 'popup-by-supsystic'),
      'sgautorepondeur' => __('SG Autorépondeur', 'popup-by-supsystic'),
      'verticalresponse' => __('Vertical Response', 'popup-by-supsystic'),
      'vision6' => __('Vision6', 'popup-by-supsystic'),
      'vtiger' => __('vtiger', 'popup-by-supsystic'),
      'ymlp' => __('Your Mailing List Provider (YMLP)', 'popup-by-supsystic'),
      'fourdem' => __('4Dem', 'popup-by-supsystic'),
    ];
    $list = [];
    foreach ($free as $k => $label) {
      $list[$k] = ['label' => $label, 'pro' => false];
    }
    foreach ($pro as $k => $label) {
      $list[$k] = ['label' => $label, 'pro' => true];
    }
    // The integrations module can rename, add or drop services here
    $list = apply_filters('ppsgen_classic_editor_destinations', $list);
    return is_array($list) ? $list : [];
  }

  public function roles(): array
  {
    $res = [];
    if (function_exists('wp_roles')) {
      foreach (wp_roles()->get_names() as $role => $name) {
        $res[(string) $role] = translate_user_role($name);
      }
    }
    return $res;
  }

  public function fonts(): array
  {
    $res = ['default' => __('Default', 'popup-by-supsystic')];
    $component = $this->module->getFrame()->core('component');
    if ($component && method_exists($component, 'getGoogleFontsList')) {
      foreach ($component->getGoogleFontsList() as $font) {
        $res[(string) $font] = (string) $font;
      }
    }
    return $res;
  }

  /** Contact Form by Supsystic forms (Classic listed the user's forms: original_id != 0, no A/B variants) */
  public function contactForms(): ?array
  {
    if (!class_exists('frameCfs')) {
      return null;
    }
    global $wpdb;
    $table = $wpdb->prefix . 'cfs_forms';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
      return [];
    }
    $rows = $wpdb->get_results("SELECT id, label FROM {$table} WHERE original_id != 0 AND ab_id = 0 ORDER BY id", ARRAY_A);
    $res = [];
    foreach ((array) $rows as $r) {
      $res[(string) (int) $r['id']] = (string) $r['label'];
    }
    return $res;
  }

  public static function subFieldTypes(): array
  {
    return [
      'text' => __('Text', 'popup-by-supsystic'),
      'email' => __('E-mail', 'popup-by-supsystic'),
      'textarea' => __('Text area', 'popup-by-supsystic'),
      'selectbox' => __('Drop-down list', 'popup-by-supsystic'),
      'checkbox' => __('Checkbox', 'popup-by-supsystic'),
      'hidden' => __('Hidden', 'popup-by-supsystic'),
      'password' => __('Password', 'popup-by-supsystic'),
      'mailchimp_lists' => __('MailChimp lists', 'popup-by-supsystic'),
      'mailchimp_groups_list' => __('MailChimp groups', 'popup-by-supsystic'),
    ];
  }

  public static function regFieldTypes(): array
  {
    return [
      'text' => __('Text', 'popup-by-supsystic'),
      'textarea' => __('Text area', 'popup-by-supsystic'),
      'selectbox' => __('Drop-down list', 'popup-by-supsystic'),
      'hidden' => __('Hidden', 'popup-by-supsystic'),
      'password' => __('Password', 'popup-by-supsystic'),
    ];
  }

  public static function presets(): array
  {
    return [
      '' => __('None', 'popup-by-supsystic'),
      'user_ip' => __('Visitor IP', 'popup-by-supsystic'),
      'user_country_code' => __('Visitor country code', 'popup-by-supsystic'),
      'user_country_label' => __('Visitor country', 'popup-by-supsystic'),
      'page_url' => __('Page URL', 'popup-by-supsystic'),
      'page_title' => __('Page title', 'popup-by-supsystic'),
    ];
  }

  /** Names Classic gave the backgrounds of its templates (by template id) */
  public static function bgNames(int $originalId): array
  {
    $n = [
      1 => ['Left side background', 'Right side background', 'Subscribe button background'],
      2 => ['Background', 'Sign up button background'],
      3 => ['Background', 'Button background', 'Right side background'],
      5 => ['Left side background', 'Right side background', 'Button background'],
      6 => ['Background', 'Button background'],
      7 => ['Main Background', 'Down background', 'Button background'],
      9 => ['Background', 'Button background'],
      10 => ['Background', 'Button background'],
      11 => ['Left Side Background', 'Right Side background', 'Button background'],
      12 => ['Background', 'Button background'],
      13 => ['Background', 'Sign-up button background', 'Close button background'],
      14 => ['Main background', 'Middle side background', 'Down side background'],
      15 => ['Main background', 'Fields background', 'Right side background', 'Button background'],
      16 => ['Main background', 'Left picture background', 'Background image', 'Button background', 'Additional background'],
      17 => ['Main background', 'Button background', 'Frame background'],
      18 => ['Main background', 'Button background', 'Middle side background'],
      19 => ['Main background', 'Additional background', 'Button background'],
      20 => ['Main background', 'Exit button background', 'Left image background', 'Submit button background', 'Additional background', 'Right image background'],
      21 => ['Main background', 'Button background', 'Left side background'],
      22 => ['Left side background', 'Right side background', 'Button background', 'Image background'],
      23 => ['Main background', 'Field background', 'Image background', 'Go button background'],
      24 => ['Main background', 'Close button background', 'Middle side background', 'Submit button background'],
      25 => ['Main background', 'Submit button background', 'Right Image background', 'Right background'],
      26 => ['Main background', 'Button background', 'Image background'],
      27 => ['Left side background', 'Right side background', 'Button background'],
      28 => ['Main background', 'Field background', 'Left image background', 'Get it now button background'],
      29 => ['Main background', 'Button background'],
      30 => ['Main background', 'Upper background', 'Right image background', 'Bottom background', 'Button background'],
      31 => ['Main background', 'Button background'],
      33 => ['Main background', 'Frame background'],
      34 => ['Main background', 'Frame background'],
      43 => ['Main background', 'Field background', 'Image', 'Button Background', 'Button text color', 'Email text color', 'Header text color 2'],
      44 => ['Main background', 'Image 1', 'Image 2', 'Button background', 'Email background'],
      45 => ['Main background', 'Image 1', 'Top background', 'Button background', 'Email background'],
      46 => ['Main background', 'Image 1', 'Button background'],
      47 => ['Main background', 'Top Image', 'Top overlay', 'Bottom background'],
      48 => ['Main background', 'Image 1', 'Email background', 'Border color'],
      49 => ['Main background', 'Top background', 'Email background', 'Button background'],
      50 => ['Additional background', 'Main background', 'Button background'],
      52 => ['Upper background', 'Main background', 'Yes button background', 'No button background'],
      53 => ['Main background', 'Image background', 'Button background'],
      54 => ['Main background', 'Image background', 'Button background'],
      55 => ['Main background', 'Image background', 'Button background'],
      56 => ['Main background', 'Frame background'],
      57 => ['Main background', 'Button background'],
      58 => ['Main background', 'Field background', 'Button background', 'Left image background'],
      60 => ['Top background', 'Top overlap background', 'Image 1', 'Image 2', 'Main background', 'Button background', 'Field background'],
      61 => ['Main background', 'Button background', 'Email background'],
      62 => ['Main background', 'Image 1', 'Left background', 'E-mail background'],
      63 => ['Main background', 'Overlay background', 'E-mail background', 'Button background', 'Image'],
      64 => ['Main background', 'Left background', 'Right background', 'Women button background', 'Men button background'],
      65 => ['Background 1', 'Background 2', 'Left image', 'Button background'],
      66 => ['Main background', 'Field background', 'Button background'],
      67 => ['Main background', 'Left image', 'Right image', 'Top image', 'Bottom image', 'Text image', 'Form top image', 'Form background', 'Form border', 'Field background', 'Button background'],
      68 => ['Background 1', 'Background 2', 'Field background', 'Button background'],
      69 => ['Main background', 'Image', 'Image background', 'Field background', 'Submit button background', 'Exit button background'],
      70 => ['Main background', 'Field background', 'Submit button background', 'Exit button background'],
      71 => ['Main background', 'Image', 'Field background', 'Submit button background', 'Name icon', 'Email icon', 'Exit button background'],
      72 => ['Main background', 'Field background', 'Submit button background', 'Name icon', 'Email icon', 'Right Image'],
    ];
    return isset($n[$originalId]) ? array_map(function ($label) {
      // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- Classic's own list of names
      return __($label, 'popup-by-supsystic');
    }, $n[$originalId]) : [];
  }

  // ---- the field list ---------------------------------------------------------------------------------------------

  /**
   * Sections of the panel: [['id', 'tab' => template|design, 'title', 'rows' => [def…]]]. A def: key (path in the
   * layout: html, css, tpl.<key>, tpl.<key>.<sub>), type (text, textarea, number, range, url, color, media, check,
   * select, radio, checks, tiles, editor, code, fields, attach, note), label, options, if (condition on another key:
   * "tpl.key=a|b", "!tpl.key=a"), pro, clean (how a saved value is cleaned), extra (more defs in the same row).
   */
  public function sections(array $layout, bool $isPro): array
  {
    $type = (string) ($layout['type'] ?? 'common');
    $tpl = is_array($layout['tpl'] ?? null) ? $layout['tpl'] : [];
    $opts = is_array($layout['opts_attrs'] ?? null) ? $layout['opts_attrs'] : [];
    $bgNumber = max(0, min(30, (int) ($opts['bg_number'] ?? 0)));
    $txtNumber = max(0, min(30, (int) ($opts['txt_block_number'] ?? 0)));
    $btnNumber = max(0, min(30, (int) ($opts['btns_number'] ?? 0)));
    $commonTabs = in_array($type, ['common', 'video', 'bar'], true);
    $s = [];

    // == Design ==
    $size = [];
    $width = ['key' => 'tpl.width', 'type' => 'number', 'label' => __('Width', 'popup-by-supsystic')];
    if (in_array($type, ['common', 'bar'], true)) {
      $width['extra'] = [['key' => 'tpl.width_measure', 'type' => 'radio', 'options' => ['%' => __('Percent', 'popup-by-supsystic'), 'px' => __('Pixels', 'popup-by-supsystic')], 'default' => 'px']];
    } else {
      $width['suffix'] = 'px';
    }
    $size[] = $width;
    if (in_array($type, ['fb_like', 'video', 'iframe', 'pdf'], true)) {
      $size[] = ['key' => 'tpl.height', 'type' => 'number', 'label' => __('Height', 'popup-by-supsystic'), 'suffix' => 'px'];
    }
    $s[] = ['id' => 'size', 'tab' => 'design', 'title' => __('Size', 'popup-by-supsystic'), 'rows' => $size];

    if ($bgNumber) {
      $names = self::bgNames((int) ($layout['original_id'] ?? 0));
      $rows = [];
      for ($i = 0; $i < $bgNumber; $i++) {
        $label = !empty($names[$i]) ? $names[$i] : ($bgNumber === 1 ? __('Background', 'popup-by-supsystic') : sprintf(__('Background %d', 'popup-by-supsystic'), $i + 1));
        $rows[] = ['key' => "tpl.bg_type_$i", 'type' => 'select', 'label' => $label, 'options' => ['none' => __('None', 'popup-by-supsystic'), 'img' => __('Image', 'popup-by-supsystic'), 'color' => __('Colour', 'popup-by-supsystic')], 'default' => 'none'];
        $rows[] = ['key' => "tpl.bg_img_$i", 'type' => 'media', 'label' => __('Image', 'popup-by-supsystic'), 'if' => "tpl.bg_type_$i=img", 'sub' => true];
        $rows[] = ['key' => "tpl.bg_color_$i", 'type' => 'color', 'label' => __('Colour', 'popup-by-supsystic'), 'if' => "tpl.bg_type_$i=color", 'sub' => true];
      }
      $s[] = ['id' => 'backgrounds', 'tab' => 'design', 'title' => __('Backgrounds', 'popup-by-supsystic'), 'rows' => $rows];
    }

    $s[] = ['id' => 'overlay', 'tab' => 'design', 'title' => __('Overlay', 'popup-by-supsystic'), 'rows' => [
      ['key' => 'tpl.bg_overlay_opacity', 'type' => 'range', 'label' => __('Opacity', 'popup-by-supsystic'), 'min' => 0, 'max' => 1, 'step' => 0.1, 'default' => '0.5'],
      ['key' => 'tpl.bg_overlay_type', 'type' => 'select', 'label' => __('Type', 'popup-by-supsystic'), 'options' => ['color' => __('Colour', 'popup-by-supsystic'), 'img' => __('Image', 'popup-by-supsystic'), 'snow' => __('Snow', 'popup-by-supsystic')], 'default' => 'color'],
      ['key' => 'tpl.bg_overlay_color', 'type' => 'color', 'label' => __('Colour', 'popup-by-supsystic'), 'if' => 'tpl.bg_overlay_type=color', 'default' => '#000', 'sub' => true],
      ['key' => 'tpl.bg_overlay_img', 'type' => 'media', 'label' => __('Image', 'popup-by-supsystic'), 'if' => 'tpl.bg_overlay_type=img', 'sub' => true],
      ['key' => 'tpl.bg_overlay_img_pos', 'type' => 'select', 'label' => __('Image position', 'popup-by-supsystic'), 'options' => ['stretch' => __('Stretch', 'popup-by-supsystic'), 'center' => __('Center', 'popup-by-supsystic'), 'tile' => __('Tile', 'popup-by-supsystic')], 'if' => 'tpl.bg_overlay_type=img', 'default' => 'stretch', 'sub' => true],
      ['key' => '', 'type' => 'note', 'text' => __('Falling snow over the page while the popup is open.', 'popup-by-supsystic'), 'if' => 'tpl.bg_overlay_type=snow', 'sub' => true],
    ]];

    $s[] = ['id' => 'close', 'tab' => 'design', 'title' => __('Close button', 'popup-by-supsystic'), 'rows' => [
      ['key' => 'tpl.close_btn', 'type' => 'tiles', 'label' => __('Close button', 'popup-by-supsystic'), 'options' => $this->closeButtons($layout), 'default' => 'none', 'wide' => true],
    ]];
    if (in_array($type, ['common', 'bar'], true)) {
      $s[] = ['id' => 'bullets', 'tab' => 'design', 'title' => __('List bullets', 'popup-by-supsystic'), 'rows' => [
        ['key' => 'tpl.bullets', 'type' => 'tiles', 'label' => __('Bullets', 'popup-by-supsystic'), 'options' => $this->bullets(), 'default' => 'none', 'wide' => true],
      ]];
    }

    $s[] = ['id' => 'behaviour', 'tab' => 'design', 'title' => __('Screen and closing', 'popup-by-supsystic'), 'rows' => [
      ['key' => 'tpl.responsive_mode', 'type' => 'radio', 'label' => __('Small screens', 'popup-by-supsystic'), 'options' => ['def' => __('Scale the whole popup down', 'popup-by-supsystic'), 'width_only' => __('Fit the width, text keeps its size', 'popup-by-supsystic')], 'default' => 'def', 'desc' => __('Only when the popup does not fit the window. Scale: the whole design gets smaller, down to 60%; below that the content reflows. Fit the width: the popup takes the screen width, columns stack and fields, buttons and pictures get fluid. A popup taller than the screen scrolls with the page. Try Tablet and Phone in the preview.', 'popup-by-supsystic')],
      ['key' => 'tpl.dsbl_wnd_scroll', 'type' => 'check', 'label' => __('Stop page scrolling while open', 'popup-by-supsystic')],
      ['key' => 'tpl.reidrect_on_close', 'type' => 'url', 'label' => __('Go to this URL after closing', 'popup-by-supsystic'), 'placeholder' => 'https://example.com'],
      ['key' => 'tpl.reidrect_on_close_new_wnd', 'type' => 'check', 'label' => __('Open it in a new tab', 'popup-by-supsystic'), 'sub' => true],
      ['key' => 'tpl.close_redirect_to_btn_url', 'type' => 'check', 'label' => __('After closing, go to the URL of the link that opened the popup', 'popup-by-supsystic')],
    ]];

    $animKey = (string) ($tpl['anim_key'] ?? 'none');
    $animCloseKey = (string) ($tpl['anim_close_key'] ?? '');
    $s[] = ['id' => 'animation', 'tab' => 'design', 'title' => __('Animation', 'popup-by-supsystic'), 'rows' => [
      ['key' => 'tpl.anim_key', 'type' => 'select', 'label' => __('Opening animation', 'popup-by-supsystic'), 'options' => $this->animations($animKey, false), 'default' => 'none'],
      ['key' => 'tpl.anim_duration', 'type' => 'number', 'label' => __('Duration', 'popup-by-supsystic'), 'suffix' => __('ms', 'popup-by-supsystic'), 'placeholder' => '1000', 'if' => '!tpl.anim_key=none', 'sub' => true],
      ['key' => 'tpl.anim_close_key', 'type' => 'select', 'label' => __('Closing animation', 'popup-by-supsystic'), 'options' => $this->animations($animCloseKey, true), 'default' => 'none', 'if' => '!tpl.anim_key=none'],
      ['key' => 'tpl.anim_close_duration', 'type' => 'number', 'label' => __('Duration', 'popup-by-supsystic'), 'suffix' => __('ms', 'popup-by-supsystic'), 'if' => '!tpl.anim_close_key=none|', 'sub' => true],
    ]];

    if ($isPro && !in_array($type, ['fb_like', 'iframe', 'simple_html', 'pdf'], true)) {
      $fonts = $this->fonts();
      $rows = [['key' => 'tpl.font_label', 'type' => 'select', 'label' => __('Headline', 'popup-by-supsystic'), 'options' => $fonts, 'default' => 'default', 'pro' => true, 'extra' => [['key' => 'tpl.label_font_color', 'type' => 'color', 'pro' => true, 'default' => '#000000']]]];
      for ($i = 0; $i < $txtNumber; $i++) {
        $rows[] = ['key' => "tpl.font_txt_$i", 'type' => 'select', 'label' => $txtNumber === 1 ? __('Text', 'popup-by-supsystic') : sprintf(__('Text block %d', 'popup-by-supsystic'), $i + 1), 'options' => $fonts, 'default' => 'default', 'pro' => true, 'extra' => [['key' => "tpl.text_font_color_$i", 'type' => 'color', 'pro' => true, 'default' => '#000000']]];
      }
      if (!in_array($type, ['simple_html', 'pdf'], true)) {
        $rows[] = ['key' => 'tpl.font_footer', 'type' => 'select', 'label' => __('Foot note', 'popup-by-supsystic'), 'options' => $fonts, 'default' => 'default', 'pro' => true, 'extra' => [['key' => 'tpl.footer_font_color', 'type' => 'color', 'pro' => true, 'default' => '#000000']]];
      }
      $s[] = ['id' => 'fonts', 'tab' => 'design', 'title' => __('Fonts and text colours', 'popup-by-supsystic'), 'pro' => true, 'rows' => $rows];
    }
    // Free since CES 2.3.0, as the popup position and "Place the popup" of CES popups (Classic: PRO layered module)
    {
      $positions = [
        'top_left' => __('Top left', 'popup-by-supsystic'), 'top' => __('Top', 'popup-by-supsystic'), 'top_right' => __('Top right', 'popup-by-supsystic'),
        'center_left' => __('Middle left', 'popup-by-supsystic'), 'center' => __('Middle', 'popup-by-supsystic'), 'center_right' => __('Middle right', 'popup-by-supsystic'),
        'bottom_left' => __('Bottom left', 'popup-by-supsystic'), 'bottom' => __('Bottom', 'popup-by-supsystic'), 'bottom_right' => __('Bottom right', 'popup-by-supsystic'),
      ];
      $s[] = ['id' => 'layered', 'tab' => 'design', 'title' => __('Position on the page', 'popup-by-supsystic'), 'rows' => [
        ['key' => 'tpl.enb_layered', 'type' => 'check', 'label' => __('Place the popup at a fixed position', 'popup-by-supsystic')],
        ['key' => 'tpl.layered_pos', 'type' => 'select', 'label' => __('Position', 'popup-by-supsystic'), 'options' => $positions, 'default' => 'top', 'if' => 'tpl.enb_layered=1', 'sub' => true],
        ['key' => 'tpl.enb_layer_rel', 'type' => 'check', 'label' => __('Next to another element', 'popup-by-supsystic'), 'if' => 'tpl.enb_layered=1', 'sub' => true],
        ['key' => 'tpl.enb_layer_rel_clk', 'type' => 'check', 'label' => __('Next to the clicked element', 'popup-by-supsystic'), 'if' => 'tpl.enb_layer_rel=1', 'sub' => true],
        ['key' => 'tpl.layer_rel_selectors', 'type' => 'text', 'label' => __('Element (CSS selector)', 'popup-by-supsystic'), 'placeholder' => '#my-element', 'clean' => 'selector', 'if' => 'tpl.enb_layer_rel=1', 'sub' => true],
      ]];
    }

    // == Content ==
    if ($commonTabs || in_array($type, ['simple_html', 'age_verify', 'full_screen', 'login_register'], true)) {
      $rows = [];
      if (in_array($type, ['common', 'video', 'age_verify', 'full_screen', 'bar'], true)) {
        $rows[] = ['key' => 'tpl.enb_label', 'type' => 'check', 'label' => __('Headline', 'popup-by-supsystic')];
        $rows[] = ['key' => 'tpl.label', 'type' => 'text', 'label' => __('Headline text', 'popup-by-supsystic'), 'clean' => 'html', 'if' => 'tpl.enb_label=1', 'sub' => true];
      }
      for ($i = 0; $i < $txtNumber; $i++) {
        $rows[] = ['key' => "tpl.enb_txt_$i", 'type' => 'check', 'label' => $txtNumber === 1 ? __('Text block', 'popup-by-supsystic') : sprintf(__('Text block %d', 'popup-by-supsystic'), $i + 1)];
        $rows[] = ['key' => "tpl.txt_$i", 'type' => 'editor', 'label' => '', 'if' => "tpl.enb_txt_$i=1", 'wide' => true, 'sub' => true];
      }
      for ($i = 0; $i < $btnNumber; $i++) {
        $rows[] = ['key' => "tpl.enb_btn_$i", 'type' => 'check', 'label' => $btnNumber === 1 ? __('Button', 'popup-by-supsystic') : sprintf(__('Button %d', 'popup-by-supsystic'), $i + 1)];
        $rows[] = ['key' => "tpl.btn_txt_$i", 'type' => 'text', 'label' => __('Button text', 'popup-by-supsystic'), 'if' => "tpl.enb_btn_$i=1", 'sub' => true];
        $rows[] = ['key' => "tpl.btn_url_$i", 'type' => 'url', 'label' => __('Button URL', 'popup-by-supsystic'), 'placeholder' => 'https://', 'if' => "tpl.enb_btn_$i=1", 'sub' => true];
        $rows[] = ['key' => "tpl.is_close_btn_$i", 'type' => 'check', 'label' => __('Close the popup on click', 'popup-by-supsystic'), 'if' => "tpl.enb_btn_$i=1", 'sub' => true];
        $rows[] = ['key' => "tpl.is_btn_primary_$i", 'type' => 'check', 'label' => __('Counts as the action', 'popup-by-supsystic'), 'desc' => __('Used by "Until the visitor takes an action" in When & where.', 'popup-by-supsystic'), 'if' => "tpl.enb_btn_$i=1", 'sub' => true];
      }
      if (!in_array($type, ['simple_html', 'full_screen', 'login_register'], true)) {
        $rows[] = ['key' => 'tpl.enb_foot_note', 'type' => 'check', 'label' => __('Foot note', 'popup-by-supsystic')];
        $rows[] = ['key' => 'tpl.foot_note', 'type' => 'textarea', 'label' => '', 'clean' => 'html', 'if' => 'tpl.enb_foot_note=1', 'wide' => true, 'sub' => true];
      }
      if ($rows) {
        $s[] = ['id' => 'texts', 'tab' => 'template', 'title' => __('Texts and buttons', 'popup-by-supsystic'), 'rows' => $rows];
      }
    }

    if ($type === 'video') {
      $rows = [
        ['key' => 'tpl.video_url', 'type' => 'url', 'label' => __('Video URL', 'popup-by-supsystic'), 'placeholder' => 'https://www.youtube.com/watch?v=…', 'required' => true],
        ['key' => 'tpl.video_autoplay', 'type' => 'check', 'label' => __('Play when the popup opens', 'popup-by-supsystic')],
        ['key' => 'tpl.vide_hide_controls', 'type' => 'check', 'label' => __('Hide the player controls', 'popup-by-supsystic')],
      ];
      if ($isPro) {
        $rows[] = ['key' => 'tpl.video_extra_full_screen', 'type' => 'check', 'label' => __('Vimeo: play full screen', 'popup-by-supsystic'), 'pro' => true];
      }
      $s[] = ['id' => 'video', 'tab' => 'template', 'title' => __('Video', 'popup-by-supsystic'), 'rows' => $rows];
    } elseif ($type === 'iframe') {
      $rows = [['key' => 'tpl.iframe_url', 'type' => 'url', 'label' => __('Page URL', 'popup-by-supsystic'), 'placeholder' => 'https://', 'desc' => __('Some sites do not allow being shown in a frame.', 'popup-by-supsystic')]];
      if ($isPro) {
        $rows[] = ['key' => 'tpl.iframe_display_only', 'type' => 'text', 'label' => __('Show only this part (CSS selector)', 'popup-by-supsystic'), 'placeholder' => '#content', 'clean' => 'selector', 'pro' => true, 'desc' => __('Works for pages of this site only.', 'popup-by-supsystic')];
      }
      $s[] = ['id' => 'iframe', 'tab' => 'template', 'title' => __('Page in a frame', 'popup-by-supsystic'), 'rows' => $rows];
    } elseif ($type === 'pdf') {
      $s[] = ['id' => 'pdf', 'tab' => 'template', 'title' => __('PDF', 'popup-by-supsystic'), 'rows' => [
        ['key' => 'tpl.pdf_url', 'type' => 'media', 'label' => __('PDF URL', 'popup-by-supsystic'), 'media' => 'application/pdf'],
      ]];
    } elseif ($type === 'fb_like') {
      $s[] = ['id' => 'facebook', 'tab' => 'template', 'title' => __('Facebook page', 'popup-by-supsystic'), 'rows' => [
        ['key' => 'tpl.fb_like_opts.href', 'type' => 'url', 'label' => __('Facebook page URL', 'popup-by-supsystic'), 'placeholder' => 'https://www.facebook.com/…', 'required' => true],
        ['key' => 'tpl.fb_like_opts.tabs', 'type' => 'checks', 'label' => __('Tabs', 'popup-by-supsystic'), 'options' => ['timeline' => __('Timeline', 'popup-by-supsystic'), 'events' => __('Events', 'popup-by-supsystic'), 'messages' => __('Messages', 'popup-by-supsystic')]],
        ['key' => 'tpl.fb_like_opts.hide_cover', 'type' => 'check', 'label' => __('Hide the cover photo', 'popup-by-supsystic')],
        ['key' => 'tpl.fb_like_opts.show_facepile', 'type' => 'check', 'label' => __('Show friends who like the page', 'popup-by-supsystic')],
        ['key' => 'tpl.fb_like_opts.hide_cta', 'type' => 'check', 'label' => __('Hide the call to action button', 'popup-by-supsystic')],
        ['key' => 'tpl.fb_like_opts.small_header', 'type' => 'check', 'label' => __('Small header', 'popup-by-supsystic')],
        ['key' => 'tpl.fb_like_opts.adapt_container_width', 'type' => 'check', 'label' => __('Fit the popup width', 'popup-by-supsystic')],
        ['key' => 'tpl.fb_enb_label', 'type' => 'check', 'label' => __('Show the popup name above', 'popup-by-supsystic')],
      ]];
    }

    if ($commonTabs) {
      $s[] = ['id' => 'subscribe', 'tab' => 'template', 'title' => __('Subscribe form', 'popup-by-supsystic'), 'rows' => $this->subscribeRows($tpl, $isPro)];
    }
    if ($isPro && !in_array($type, ['fb_like', 'iframe', 'simple_html', 'pdf', 'age_verify', 'full_screen'], true)) {
      $s[] = ['id' => 'login', 'tab' => 'template', 'title' => __('Login and registration', 'popup-by-supsystic'), 'pro' => true, 'rows' => $this->loginRows()];
    }
    if ($commonTabs) {
      $transparency = [];
      for ($i = 0; $i <= 10; $i++) {
        $transparency[(string) round(1 - $i / 10, 1)] = ($i * 10) . '%';
      }
      $s[] = ['id' => 'social', 'tab' => 'template', 'title' => __('Social buttons', 'popup-by-supsystic'), 'rows' => [
        ['key' => 'tpl.enb_sm', 'type' => 'check', 'label' => __('Show social buttons', 'popup-by-supsystic')],
        ['key' => 'tpl.sm_icons', 'type' => 'checks', 'label' => __('Networks', 'popup-by-supsystic'), 'options' => $this->socialNetworks(), 'if' => 'tpl.enb_sm=1', 'sub' => true],
        ['key' => 'tpl.sm_boxsize', 'type' => 'number', 'label' => __('Button size', 'popup-by-supsystic'), 'suffix' => 'px', 'placeholder' => '30', 'if' => 'tpl.enb_sm=1', 'sub' => true],
        ['key' => 'tpl.sm_fontsize', 'type' => 'number', 'label' => __('Icon size', 'popup-by-supsystic'), 'suffix' => 'px', 'placeholder' => '18', 'if' => 'tpl.enb_sm=1', 'sub' => true],
        ['key' => 'tpl.sm_transparency', 'type' => 'select', 'label' => __('Transparency', 'popup-by-supsystic'), 'options' => $transparency, 'default' => '1', 'if' => 'tpl.enb_sm=1', 'sub' => true],
        ['key' => 'tpl.sm_style_radius', 'type' => 'select', 'label' => __('Shape', 'popup-by-supsystic'), 'options' => ['square' => __('Square', 'popup-by-supsystic'), 'rounded' => __('Rounded', 'popup-by-supsystic'), 'circle' => __('Round', 'popup-by-supsystic')], 'default' => 'rounded', 'if' => 'tpl.enb_sm=1', 'sub' => true],
        ['key' => 'tpl.sm_style_color', 'type' => 'select', 'label' => __('Colours', 'popup-by-supsystic'), 'options' => ['brand' => __('Brand colours', 'popup-by-supsystic'), 'black' => __('Black', 'popup-by-supsystic'), 'white' => __('White', 'popup-by-supsystic'), 'custom' => __('Custom', 'popup-by-supsystic')], 'default' => 'brand', 'if' => 'tpl.enb_sm=1', 'sub' => true],
        ['key' => 'tpl.sm_background_color', 'type' => 'color', 'label' => __('Background', 'popup-by-supsystic'), 'default' => '#ffffff', 'if' => 'tpl.sm_style_color=custom', 'sub' => true],
        ['key' => 'tpl.sm_icon_color', 'type' => 'color', 'label' => __('Icon', 'popup-by-supsystic'), 'default' => '#000000', 'if' => 'tpl.sm_style_color=custom', 'sub' => true],
        ['key' => 'tpl.sm_border_type', 'type' => 'select', 'label' => __('Border', 'popup-by-supsystic'), 'options' => ['none' => __('None', 'popup-by-supsystic'), 'solid' => __('Solid', 'popup-by-supsystic'), 'dotted' => __('Dotted', 'popup-by-supsystic'), 'dashed' => __('Dashed', 'popup-by-supsystic'), 'double' => __('Double', 'popup-by-supsystic'), 'groove' => __('Groove', 'popup-by-supsystic'), 'ridge' => __('Ridge', 'popup-by-supsystic'), 'inset' => __('Inset', 'popup-by-supsystic'), 'outset' => __('Outset', 'popup-by-supsystic')], 'default' => 'none', 'if' => 'tpl.sm_style_color=custom', 'sub' => true],
        ['key' => 'tpl.sm_border_color', 'type' => 'color', 'label' => __('Border colour', 'popup-by-supsystic'), 'default' => '#ffffff', 'if' => 'tpl.sm_style_color=custom', 'sub' => true],
        ['key' => 'tpl.sm_border_width', 'type' => 'number', 'label' => __('Border width', 'popup-by-supsystic'), 'suffix' => 'px', 'placeholder' => '1', 'if' => 'tpl.sm_style_color=custom', 'sub' => true],
      ]];
      $forms = $this->contactForms();
      if ($forms !== null) {
        $s[] = ['id' => 'contact_form', 'tab' => 'template', 'title' => __('Contact form', 'popup-by-supsystic'), 'rows' => [
          ['key' => 'tpl.enb_contact_form', 'type' => 'check', 'label' => __('Show a Contact Form by Supsystic form', 'popup-by-supsystic'), 'desc' => __('It replaces the subscribe, login and registration forms of this popup.', 'popup-by-supsystic')],
          $forms
            ? ['key' => 'tpl.contact_form', 'type' => 'select', 'label' => __('Form', 'popup-by-supsystic'), 'options' => ['' => __('Choose a form', 'popup-by-supsystic')] + $forms, 'if' => 'tpl.enb_contact_form=1', 'sub' => true]
            : ['key' => '', 'type' => 'note', 'text' => __('You have no forms in Contact Form by Supsystic yet.', 'popup-by-supsystic'), 'if' => 'tpl.enb_contact_form=1', 'sub' => true],
        ]];
      }
    }

    $s[] = ['id' => 'code', 'tab' => 'template', 'title' => __('HTML and CSS', 'popup-by-supsystic'), 'rows' => [
      ['key' => 'html', 'type' => 'code', 'label' => __('HTML', 'popup-by-supsystic'), 'mode' => 'html', 'wide' => true],
      ['key' => 'css', 'type' => 'code', 'label' => __('CSS', 'popup-by-supsystic'), 'mode' => 'css', 'wide' => true],
    ]];

    return $s;
  }

  protected function subscribeRows(array $tpl, bool $isPro): array
  {
    $dest = [];
    $current = (string) ($tpl['sub_dest'] ?? '');
    $disabled = [];
    foreach ($this->destinations() as $key => $d) {
      $label = (string) ($d['label'] ?? $key);
      if (!empty($d['pro']) && !$isPro) {
        $label .= ' (PRO)';
        if ($key !== $current) {
          $disabled[] = (string) $key;
        }
      }
      $dest[(string) $key] = $label;
    }
    if ($current !== '' && !isset($dest[$current])) {
      $dest[$current] = $current;
    }
    $on = 'tpl.enb_subscribe=1';
    $rows = [
      ['key' => 'tpl.enb_subscribe', 'type' => 'check', 'label' => __('Show the subscribe form', 'popup-by-supsystic')],
      ['key' => 'tpl.sub_dest', 'type' => 'select', 'label' => __('Subscribe to', 'popup-by-supsystic'), 'options' => $dest, 'disabled_options' => $disabled, 'default' => 'wordpress', 'if' => $on],
      ['key' => 'tpl.sub_wp_create_user_role', 'type' => 'select', 'label' => __('Create a WordPress user with the role', 'popup-by-supsystic'), 'options' => $this->roles(), 'default' => 'subscriber', 'if' => 'tpl.sub_dest=wordpress', 'sub' => true],
      ['key' => 'tpl.sub_ignore_confirm', 'type' => 'check', 'label' => __('Subscribe without the confirmation e-mail', 'popup-by-supsystic'), 'if' => 'tpl.sub_dest=wordpress', 'sub' => true],
      ['key' => 'tpl.sub_confirm_reload_time', 'type' => 'number', 'label' => __('Confirmation page redirect after', 'popup-by-supsystic'), 'suffix' => __('sec', 'popup-by-supsystic'), 'placeholder' => '10', 'if' => 'tpl.sub_dest=wordpress', 'sub' => true],
      ['key' => 'tpl.sub_aweber_listname', 'type' => 'text', 'label' => __('Aweber list ID', 'popup-by-supsystic'), 'clean' => 'plain', 'if' => 'tpl.sub_dest=aweber', 'sub' => true],
      ['key' => 'tpl.sub_aweber_adtracking', 'type' => 'text', 'label' => __('Aweber ad tracking', 'popup-by-supsystic'), 'clean' => 'plain', 'if' => 'tpl.sub_dest=aweber', 'sub' => true],
      ['key' => 'tpl.sub_mailchimp_api_key', 'type' => 'text', 'label' => __('MailChimp API key', 'popup-by-supsystic'), 'clean' => 'plain', 'if' => 'tpl.sub_dest=mailchimp', 'sub' => true, 'desc' => __('The lists and groups picked in Classic Popup are kept. If an account is chosen for this popup in Settings › Classic Popup integrations, its key is used.', 'popup-by-supsystic')],
      ['key' => 'tpl.sub_dsbl_dbl_opt_id', 'type' => 'check', 'label' => __('No double opt-in', 'popup-by-supsystic'), 'if' => 'tpl.sub_dest=mailchimp', 'sub' => true],
      ['key' => 'tpl.sub_mc_enb_welcome', 'type' => 'check', 'label' => __('Send the MailChimp welcome e-mail', 'popup-by-supsystic'), 'if' => 'tpl.sub_dest=mailchimp', 'sub' => true],
      ['key' => '', 'type' => 'note', 'text' => __('The account of this service (the keys from Classic Popup) is in Settings › Classic Popup integrations. The lists and the other settings are kept as they were in Classic Popup.', 'popup-by-supsystic'), 'if' => '!tpl.sub_dest=wordpress|aweber|mailchimp', 'sub' => true],
      ['key' => 'tpl.sub_create_wp_user', 'type' => 'check', 'label' => __('Also create a WordPress user', 'popup-by-supsystic'), 'if' => '!tpl.sub_dest=wordpress', 'sub' => true],
      ['key' => 'tpl.sub_fields', 'type' => 'fields', 'label' => __('Form fields', 'popup-by-supsystic'), 'field_types' => self::subFieldTypes(), 'if' => $on, 'wide' => true],
    ];
    if ($isPro) {
      $rows[] = ['key' => 'tpl.enb_captcha', 'type' => 'check', 'label' => __('Anti-bot protection', 'popup-by-supsystic'), 'pro' => true, 'if' => $on];
      $rows[] = ['key' => 'tpl.capt_type', 'type' => 'select', 'label' => __('Captcha', 'popup-by-supsystic'), 'options' => ['recaptcha' => 'reCAPTCHA v2', 'recaptcha_v3' => 'reCAPTCHA v3', 'hcaptcha' => 'hCaptcha', 'turnstile' => 'Cloudflare Turnstile'], 'default' => 'recaptcha', 'pro' => true, 'if' => 'tpl.enb_captcha=1', 'sub' => true];
      foreach ([
        'recaptcha' => ['capt_site_key', 'capt_secret_key'],
        'recaptcha_v3' => ['recapv3_site_key', 'recapv3_secret_key'],
        'hcaptcha' => ['hcap_site_key', 'hcap_secret_key'],
        'turnstile' => ['turnstile_site_key', 'turnstile_secret_key'],
      ] as $captType => $keys) {
        $rows[] = ['key' => 'tpl.' . $keys[0], 'type' => 'text', 'label' => __('Site key', 'popup-by-supsystic'), 'clean' => 'plain', 'pro' => true, 'if' => 'tpl.capt_type=' . $captType . ($captType === 'recaptcha' ? '|' : ''), 'sub' => true];
        $rows[] = ['key' => 'tpl.' . $keys[1], 'type' => 'text', 'label' => __('Secret key', 'popup-by-supsystic'), 'clean' => 'plain', 'pro' => true, 'if' => 'tpl.capt_type=' . $captType . ($captType === 'recaptcha' ? '|' : ''), 'sub' => true];
      }
      $rows[] = ['key' => 'tpl.blacklist', 'type' => 'textarea', 'label' => __('Blocked e-mails', 'popup-by-supsystic'), 'clean' => 'plain', 'pro' => true, 'if' => $on, 'desc' => __('Comma separated; *@example.com blocks a whole domain.', 'popup-by-supsystic')];
      $rows[] = ['key' => 'tpl.blacklist_error', 'type' => 'text', 'label' => __('Blocked e-mail message', 'popup-by-supsystic'), 'placeholder' => __('Your email is in blacklist', 'popup-by-supsystic'), 'pro' => true, 'if' => $on, 'sub' => true];
    }
    $rows = array_merge($rows, [
      ['key' => 'tpl.sub_btn_label', 'type' => 'text', 'label' => __('Button text', 'popup-by-supsystic'), 'if' => $on],
      ['key' => '', 'type' => 'heading', 'text' => __('Messages', 'popup-by-supsystic'), 'if' => $on],
      ['key' => 'tpl.sub_txt_confirm_sent', 'type' => 'text', 'label' => __('Confirmation sent', 'popup-by-supsystic'), 'clean' => 'html', 'placeholder' => __('Confirmation link was sent to your email address. Check your email!', 'popup-by-supsystic'), 'if' => $on],
      ['key' => 'tpl.sub_txt_success', 'type' => 'text', 'label' => __('Subscribed', 'popup-by-supsystic'), 'clean' => 'html', 'placeholder' => __('Thank you for subscribing!', 'popup-by-supsystic'), 'if' => $on],
      ['key' => 'tpl.sub_txt_invalid_email', 'type' => 'text', 'label' => __('Invalid e-mail', 'popup-by-supsystic'), 'clean' => 'html', 'placeholder' => __('Empty or invalid email', 'popup-by-supsystic'), 'if' => $on],
      ['key' => 'tpl.sub_txt_exists_email', 'type' => 'text', 'label' => __('E-mail already subscribed', 'popup-by-supsystic'), 'clean' => 'html', 'placeholder' => __('Empty or invalid email', 'popup-by-supsystic'), 'if' => $on],
      ['key' => '', 'type' => 'heading', 'text' => __('After subscribing', 'popup-by-supsystic'), 'if' => $on],
      ['key' => 'tpl.sub_redirect_url', 'type' => 'url', 'label' => __('Go to this URL', 'popup-by-supsystic'), 'placeholder' => 'https://example.com', 'if' => $on],
      ['key' => 'tpl.sub_redirect_new_wnd', 'type' => 'check', 'label' => __('Open it in a new tab', 'popup-by-supsystic'), 'if' => $on, 'sub' => true],
      ['key' => 'tpl.sub_redirect_to_btn_url', 'type' => 'check', 'label' => __('Go to the URL of the link that opened the popup', 'popup-by-supsystic'), 'if' => $on, 'sub' => true],
      ['key' => 'tpl.sub_redirect_email_exists', 'type' => 'url', 'label' => __('If the e-mail is already subscribed, go to', 'popup-by-supsystic'), 'placeholder' => 'https://example.com', 'if' => $on],
      ['key' => '', 'type' => 'heading', 'text' => __('Confirmation e-mail', 'popup-by-supsystic'), 'if' => $on],
      ['key' => 'tpl.sub_txt_confirm_mail_subject', 'type' => 'text', 'label' => __('Subject', 'popup-by-supsystic'), 'clean' => 'plain', 'placeholder' => __('Confirm subscription on [sitename]', 'popup-by-supsystic'), 'if' => $on],
      ['key' => 'tpl.sub_txt_confirm_mail_from', 'type' => 'text', 'label' => __('From', 'popup-by-supsystic'), 'clean' => 'plain', 'placeholder' => get_bloginfo('admin_email'), 'if' => $on],
      ['key' => 'tpl.sub_txt_confirm_mail_message', 'type' => 'textarea', 'label' => __('Message', 'popup-by-supsystic'), 'clean' => 'html', 'desc' => '[sitename], [siteurl], [confirm_link], [subscribe_url], [user_FIELD]', 'if' => $on],
      ['key' => 'tpl.sub_attach_confirm', 'type' => 'attach', 'label' => __('Attachments', 'popup-by-supsystic'), 'if' => $on],
      ['key' => '', 'type' => 'heading', 'text' => __('E-mail to the new subscriber', 'popup-by-supsystic'), 'if' => $on],
      ['key' => 'tpl.sub_txt_subscriber_mail_subject', 'type' => 'text', 'label' => __('Subject', 'popup-by-supsystic'), 'clean' => 'plain', 'placeholder' => __('[sitename] Your username and password', 'popup-by-supsystic'), 'if' => $on],
      ['key' => 'tpl.sub_txt_subscriber_mail_from', 'type' => 'text', 'label' => __('From', 'popup-by-supsystic'), 'clean' => 'plain', 'placeholder' => get_bloginfo('admin_email'), 'if' => $on],
      ['key' => 'tpl.sub_txt_subscriber_mail_message', 'type' => 'textarea', 'label' => __('Message', 'popup-by-supsystic'), 'clean' => 'html', 'desc' => '[user_login], [user_email], [password], [login_url], [sitename], [siteurl], [subscribe_url], [user_FIELD]', 'if' => $on],
      ['key' => 'tpl.sub_attach_subscriber', 'type' => 'attach', 'label' => __('Attachments', 'popup-by-supsystic'), 'if' => $on],
      ['key' => '', 'type' => 'heading', 'text' => __('New subscriber notification (to you)', 'popup-by-supsystic'), 'if' => $on],
      ['key' => 'tpl.sub_new_email', 'type' => 'text', 'label' => __('Send to', 'popup-by-supsystic'), 'clean' => 'plain', 'placeholder' => get_bloginfo('admin_email'), 'desc' => __('Comma separated. Empty: no notification.', 'popup-by-supsystic'), 'if' => $on],
      ['key' => 'tpl.sub_new_subject', 'type' => 'text', 'label' => __('Subject', 'popup-by-supsystic'), 'clean' => 'plain', 'if' => $on],
      ['key' => 'tpl.sub_new_message', 'type' => 'textarea', 'label' => __('Message', 'popup-by-supsystic'), 'clean' => 'html', 'desc' => '[sitename], [siteurl], [subscriber_data], [subscribe_url]', 'if' => $on],
      ['key' => 'tpl.sub_attach_new_message', 'type' => 'attach', 'label' => __('Attachments', 'popup-by-supsystic'), 'if' => $on],
    ]);
    return $rows;
  }

  protected function loginRows(): array
  {
    $login = 'tpl.enb_login=1';
    $reg = 'tpl.enb_reg=1';
    $rows = [
      ['key' => 'tpl.enb_login', 'type' => 'check', 'label' => __('Login form', 'popup-by-supsystic')],
      ['key' => 'tpl.login_by', 'type' => 'select', 'label' => __('Log in with', 'popup-by-supsystic'), 'options' => ['username' => __('Username', 'popup-by-supsystic'), 'email' => __('E-mail', 'popup-by-supsystic')], 'default' => 'username', 'if' => $login, 'sub' => true],
      ['key' => 'tpl.login_btn_label', 'type' => 'text', 'label' => __('Button text', 'popup-by-supsystic'), 'placeholder' => __('Login', 'popup-by-supsystic'), 'if' => $login, 'sub' => true],
      ['key' => 'tpl.enb_login_re_pass', 'type' => 'check', 'label' => __('"Lost your password?" link', 'popup-by-supsystic'), 'if' => $login, 'sub' => true],
      ['key' => 'tpl.login_redirect_url', 'type' => 'url', 'label' => __('After login go to', 'popup-by-supsystic'), 'placeholder' => 'https://example.com', 'if' => $login, 'sub' => true],
      ['key' => 'tpl.login_redirect_new_wnd', 'type' => 'check', 'label' => __('Open it in a new tab', 'popup-by-supsystic'), 'if' => $login, 'sub' => true],
      ['key' => 'tpl.enb_reg', 'type' => 'check', 'label' => __('Registration form', 'popup-by-supsystic')],
      ['key' => 'tpl.reg_wp_create_user_role', 'type' => 'select', 'label' => __('Role of new users', 'popup-by-supsystic'), 'options' => $this->roles(), 'default' => 'subscriber', 'if' => $reg, 'sub' => true],
      ['key' => 'tpl.reg_ignore_confirm', 'type' => 'check', 'label' => __('Register without the confirmation e-mail', 'popup-by-supsystic'), 'if' => $reg, 'sub' => true],
      ['key' => 'tpl.reg_btn_label', 'type' => 'text', 'label' => __('Button text', 'popup-by-supsystic'), 'placeholder' => __('Register', 'popup-by-supsystic'), 'if' => $reg, 'sub' => true],
      ['key' => 'tpl.reg_fields', 'type' => 'fields', 'label' => __('Registration fields', 'popup-by-supsystic'), 'field_types' => self::regFieldTypes(), 'if' => $reg, 'wide' => true],
      ['key' => 'tpl.reg_txt_confirm_sent', 'type' => 'text', 'label' => __('Confirmation sent', 'popup-by-supsystic'), 'clean' => 'html', 'if' => $reg],
      ['key' => 'tpl.reg_txt_success', 'type' => 'text', 'label' => __('Registered', 'popup-by-supsystic'), 'clean' => 'html', 'if' => $reg],
      ['key' => 'tpl.reg_txt_invalid_email', 'type' => 'text', 'label' => __('Invalid e-mail', 'popup-by-supsystic'), 'clean' => 'html', 'if' => $reg],
      ['key' => 'tpl.reg_close_if_email_exists', 'type' => 'check', 'label' => __('Close the popup if the e-mail is already registered', 'popup-by-supsystic'), 'if' => $reg],
      ['key' => 'tpl.reg_redirect_url', 'type' => 'url', 'label' => __('After registration go to', 'popup-by-supsystic'), 'placeholder' => 'https://example.com', 'if' => $reg],
      ['key' => 'tpl.reg_redirect_new_wnd', 'type' => 'check', 'label' => __('Open it in a new tab', 'popup-by-supsystic'), 'if' => $reg, 'sub' => true],
      ['key' => '', 'type' => 'heading', 'text' => __('Registration e-mails', 'popup-by-supsystic'), 'if' => $reg],
      ['key' => 'tpl.reg_txt_confirm_mail_subject', 'type' => 'text', 'label' => __('Confirmation subject', 'popup-by-supsystic'), 'clean' => 'plain', 'if' => $reg],
      ['key' => 'tpl.reg_txt_confirm_mail_from', 'type' => 'text', 'label' => __('Confirmation from', 'popup-by-supsystic'), 'clean' => 'plain', 'if' => $reg],
      ['key' => 'tpl.reg_txt_confirm_mail_message', 'type' => 'textarea', 'label' => __('Confirmation message', 'popup-by-supsystic'), 'clean' => 'html', 'desc' => '[sitename], [siteurl], [confirm_link]', 'if' => $reg],
      ['key' => 'tpl.reg_txt_subscriber_mail_subject', 'type' => 'text', 'label' => __('New user subject', 'popup-by-supsystic'), 'clean' => 'plain', 'if' => $reg],
      ['key' => 'tpl.reg_txt_subscriber_mail_from', 'type' => 'text', 'label' => __('New user from', 'popup-by-supsystic'), 'clean' => 'plain', 'if' => $reg],
      ['key' => 'tpl.reg_txt_subscriber_mail_message', 'type' => 'textarea', 'label' => __('New user message', 'popup-by-supsystic'), 'clean' => 'html', 'desc' => '[user_login], [user_email], [password], [login_url], [sitename], [siteurl]', 'if' => $reg],
      ['key' => 'tpl.reg_new_email', 'type' => 'text', 'label' => __('Notify about new users', 'popup-by-supsystic'), 'clean' => 'plain', 'desc' => __('Comma separated. Empty: no notification.', 'popup-by-supsystic'), 'if' => $reg],
      ['key' => 'tpl.reg_new_message', 'type' => 'textarea', 'label' => __('Notification message', 'popup-by-supsystic'), 'clean' => 'html', 'desc' => '[sitename], [siteurl], [subscriber_data]', 'if' => $reg],
    ];
    foreach ($rows as $i => $row) {
      $rows[$i]['pro'] = true;
    }
    return $rows;
  }

  /** Every editable key → its definition (with the section's PRO flag) */
  public function schema(array $layout, bool $isPro): array
  {
    $map = [];
    foreach ($this->sections($layout, $isPro) as $section) {
      foreach ($section['rows'] as $def) {
        foreach (array_merge([$def], $def['extra'] ?? []) as $d) {
          if (!empty($d['key'])) {
            $d['pro'] = !empty($d['pro']) || !empty($section['pro']);
            $map[$d['key']] = $d;
          }
        }
      }
    }
    return $map;
  }

  // ---- reading values -----------------------------------------------------------------------------------------------

  public static function get(array $layout, string $path)
  {
    $node = $layout;
    foreach (explode('.', $path) as $part) {
      if (!is_array($node) || !array_key_exists($part, $node)) {
        return null;
      }
      $node = $node[$part];
    }
    return $node;
  }

  protected static function set(array &$layout, string $path, $value, bool $remove = false): void
  {
    $parts = explode('.', $path);
    $last = array_pop($parts);
    $node = &$layout;
    foreach ($parts as $part) {
      if (!isset($node[$part]) || !is_array($node[$part])) {
        if ($remove) {
          return;
        }
        $node[$part] = [];
      }
      $node = &$node[$part];
    }
    if ($remove) {
      unset($node[$last]);
    } else {
      $node[$last] = $value;
    }
    unset($node);
  }

  // ---- saving -------------------------------------------------------------------------------------------------------

  /**
   * The stored layout with the posted changes (path => value) merged in. Keys that were not posted stay as they are;
   * a key outside the panel, a PRO key without PRO and a code change without unfiltered_html are refused.
   * @return array [layout, changed paths, refused [path => reason]]
   */
  public function applyChanges(array $layout, array $changes, bool $isPro, bool $unfiltered): array
  {
    $schema = $this->schema($layout, $isPro);
    $proSchema = null;
    $changed = [];
    $refused = [];
    foreach ($changes as $path => $value) {
      $path = (string) $path;
      if (!isset($schema[$path])) {
        if ($proSchema === null) {
          $proSchema = $isPro ? [] : $this->schema($layout, true);
        }
        $refused[$path] = !empty($proSchema[$path]['pro']) ? 'pro' : 'unknown';
        continue;
      }
      $def = $schema[$path];
      if (!empty($def['pro']) && !$isPro) {
        $refused[$path] = 'pro';
        continue;
      }
      if ($def['type'] === 'code' && !$unfiltered) {
        $refused[$path] = 'unfiltered_html';
        continue;
      }
      $current = self::get($layout, $path);
      $result = $this->clean($def, $value, $current, $unfiltered, $isPro);
      if ($result === false) {
        $refused[$path] = 'invalid';
        continue;
      }
      [$new, $remove] = $result;
      if ($remove) {
        if ($current === null) {
          continue;
        }
        self::set($layout, $path, null, true);
      } else {
        if ($current === $new || (is_scalar($current) && is_string($new) && (string) $current === $new)) {
          continue;
        }
        self::set($layout, $path, $new);
      }
      $changed[] = $path;
      // Classic worked the video source out of the URL on every save
      if ($path === 'tpl.video_url') {
        $videoType = 'other';
        foreach (['youtube', 'vimeo'] as $t) {
          if (strpos((string) $new, $t) !== false) {
            $videoType = $t;
            break;
          }
        }
        if ((string) self::get($layout, 'tpl.video_type') !== $videoType) {
          self::set($layout, 'tpl.video_type', $videoType);
          $changed[] = 'tpl.video_type';
        }
      }
    }
    return [$layout, $changed, $refused];
  }

  /** @return array|false [value, remove] or false when the value is not accepted */
  protected function clean(array $def, $value, $current, bool $unfiltered, bool $isPro)
  {
    $type = $def['type'];
    switch ($type) {
      case 'check':
        return !empty($value) && $value !== '0' ? ['1', false] : [null, true];
      case 'select':
      case 'radio':
      case 'tiles':
        if (!is_scalar($value)) {
          return false;
        }
        $value = (string) $value;
        $options = array_map('strval', array_keys($def['options'] ?? []));
        if (!in_array($value, $options, true) && $value !== (string) (is_scalar($current) ? $current : '')) {
          return false;
        }
        if (in_array($value, $def['disabled_options'] ?? [], true)) {
          return false;
        }
        return [$value, false];
      case 'checks':
        $list = [];
        $options = array_map('strval', array_keys($def['options'] ?? []));
        foreach ((array) $value as $v) {
          if (is_scalar($v) && in_array((string) $v, $options, true) && !in_array((string) $v, $list, true)) {
            $list[] = (string) $v;
          }
        }
        return [$list, false];
      case 'number':
      case 'range':
        if (!is_scalar($value)) {
          return false;
        }
        $value = trim((string) $value);
        return $value === '' || is_numeric($value) ? [$value, false] : false;
      case 'color':
        if (!is_scalar($value)) {
          return false;
        }
        $value = trim((string) $value);
        if (!$unfiltered && $value !== '' && !preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\(\s*[0-9.%\s,]+\)|hsla?\(\s*[0-9.%\s,deg]+\)|[a-zA-Z]{3,20})$/', $value)) {
          return false;
        }
        return [$value, false];
      case 'url':
      case 'media':
        if (!is_scalar($value)) {
          return false;
        }
        $value = trim((string) $value);
        if (!empty($def['required']) && $value === '') {
          return false;
        }
        return [$unfiltered ? $value : self::cleanUrl($value), false];
      case 'attach':
        $list = [];
        foreach ((array) $value as $v) {
          $v = is_scalar($v) ? trim((string) $v) : '';
          $v = self::cleanUrl($v);
          // an attachment is a file of this site's wp-content (the media library), by its http(s) URL
          if ($v !== '' && strpos($v, content_url() . '/') === 0 && preg_match('#^https?://#i', $v) && strpos($v, '..') === false) {
            $list[] = $v;
          }
        }
        return [$list, false];
      case 'code':
        return is_scalar($value) ? [(string) $value, false] : false;
      case 'editor':
        if (!is_scalar($value)) {
          return false;
        }
        // Classic saved its text blocks without Twig delimiters
        $value = ClassicLayoutRenderPpsgen::clearTwig((string) $value);
        return [$unfiltered ? $value : wp_kses_post($value), false];
      case 'fields':
        $fields = $this->cleanFields($def, $value, is_array($current) ? $current : [], $unfiltered, $isPro);
        return $fields === null ? false : [$fields, false];
      default:
        // text, textarea
        if (!is_scalar($value)) {
          return false;
        }
        return [$this->cleanText((string) $value, (string) ($def['clean'] ?? ($type === 'textarea' ? 'html' : 'text')), $unfiltered), false];
    }
  }

  /** text: a short text that may also land in an attribute; html: markup; plain: no markup; selector: a CSS selector */
  protected function cleanText(string $value, string $how, bool $unfiltered): string
  {
    if ($unfiltered) {
      return $value;
    }
    switch ($how) {
      case 'plain':
        return sanitize_text_field($value);
      case 'selector':
        return trim(str_replace(['<', '>', '"', '`'], '', wp_strip_all_tags($value)));
      case 'html':
        return wp_kses_post($value);
      default:
        return str_replace(['"', "'"], ['&quot;', '&#039;'], wp_kses_post($value));
    }
  }

  protected static function cleanUrl(string $value): string
  {
    if ($value === '' || $value === '#') {
      return $value;
    }
    return (string) esc_url_raw($value);
  }

  /**
   * Subscribe / registration fields from the fields editor: a list in the new order. Each field keeps the stored
   * keys the editor does not know. Without PRO only the label, on/off, required and the order change (Classic free).
   * @return array|null the fields (name => data) or null when the list is not accepted
   */
  protected function cleanFields(array $def, $value, array $stored, bool $unfiltered, bool $isPro): ?array
  {
    if (!is_array($value)) {
      return null;
    }
    $types = array_map('strval', array_keys($def['field_types'] ?? []));
    $presets = array_map('strval', array_keys(self::presets()));
    $res = [];
    foreach ($value as $item) {
      if (!is_array($item)) {
        continue;
      }
      $key = (string) ($item['key'] ?? '');
      if (!preg_match(self::FIELD_KEY_RE, $key) || isset($res[$key])) {
        continue;
      }
      $isNew = !isset($stored[$key]);
      if ($isNew && !$isPro) {
        continue;
      }
      $field = $isNew ? ['name' => $key, 'html' => 'text', 'custom' => '1'] : (is_array($stored[$key]) ? $stored[$key] : []);
      if (!isset($field['name'])) {
        $field['name'] = $key;
      }
      // A property the field did not have is added only when it gets a value (the stored field stays as it was)
      $put = function (string $prop, $value, bool $emptyValue) use (&$field) {
        if ($emptyValue && !array_key_exists($prop, $field)) {
          return;
        }
        $field[$prop] = $value;
      };
      $label = $this->cleanText((string) ($item['label'] ?? ''), 'text', $unfiltered);
      $put('label', $label, $label === $key);
      if ($key === 'email' || !empty($item['enb'])) {
        $field['enb'] = '1';
      } else {
        unset($field['enb']);
      }
      $mandatory = $key === 'email' || !empty($item['mandatory']);
      $put('mandatory', $mandatory ? '1' : '0', !$mandatory);
      if ($isPro) {
        if ($key !== 'email' && isset($item['html']) && in_array((string) $item['html'], $types, true)) {
          $field['html'] = (string) $item['html'];
        }
        if (array_key_exists('value', $item)) {
          $fieldValue = $this->cleanText((string) $item['value'], 'text', $unfiltered);
          $put('value', $fieldValue, $fieldValue === '');
        }
        if (array_key_exists('set_preset', $item)) {
          $preset = (string) $item['set_preset'];
          $preset = in_array($preset, $presets, true) ? $preset : '';
          $put('set_preset', $preset, $preset === '');
          if ($preset !== '') {
            $field['value'] = '[' . $preset . ']';
          }
        }
        if (isset($item['options']) && is_array($item['options'])) {
          $options = [];
          foreach ($item['options'] as $opt) {
            if (!is_array($opt) || !isset($opt['name']) || (string) $opt['name'] === '') {
              continue;
            }
            $options[] = [
              'name' => $this->cleanText((string) $opt['name'], 'text', $unfiltered),
              'label' => $this->cleanText((string) ($opt['label'] ?? $opt['name']), 'text', $unfiltered),
            ];
          }
          $put('options', $options, !$options);
        }
      }
      $res[$key] = $field;
    }
    // Without PRO fields can not be removed (Classic free had no delete): the ones left out go back at the end
    if (!$isPro) {
      foreach ($stored as $key => $field) {
        if (!isset($res[$key])) {
          $res[$key] = $field;
        }
      }
    }
    if (!isset($res['email']) && isset($stored['email'])) {
      $res = ['email' => $stored['email']] + $res;
    }
    return $res;
  }

  // ---- data for the script ------------------------------------------------------------------------------------------

  /** Fields of the fields editor as the script reads them */
  public static function fieldsForScript($fields): array
  {
    $res = [];
    foreach (is_array($fields) ? $fields : [] as $key => $f) {
      if (!is_array($f)) {
        continue;
      }
      $options = [];
      foreach (is_array($f['options'] ?? null) ? $f['options'] : [] as $opt) {
        if (is_array($opt)) {
          $options[] = ['name' => (string) ($opt['name'] ?? ''), 'label' => (string) ($opt['label'] ?? '')];
        }
      }
      $res[] = [
        'key' => (string) $key,
        'label' => (string) ($f['label'] ?? $key),
        'html' => (string) ($f['html'] ?? 'text'),
        'enb' => !empty($f['enb']) || (string) $key === 'email',
        'mandatory' => !empty($f['mandatory']) && (int) $f['mandatory'],
        'value' => is_scalar($f['value'] ?? null) ? (string) $f['value'] : '',
        'set_preset' => is_scalar($f['set_preset'] ?? null) ? (string) $f['set_preset'] : '',
        'custom' => !empty($f['custom']),
        'options' => $options,
      ];
    }
    return $res;
  }
}
