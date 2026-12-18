<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * One Classic PopUp popup → a CES template package (the format of modules/template/data/*.json), installed by
 * TemplateModelPpsgen::installTemplate(). The popup is rebuilt from the Classic settings with standard CES elements
 * (column, title, textarea, button, form, iframe, icon), copied from the FREE template packages, so every part stays
 * editable in the popup builder. The Classic template HTML/CSS is not copied. See fix/ces/classic-popup-migration.md.
 */
class ClassicImportConverterPpsgen
{
  /** @var array prototypes: element type => settings array; popup settings/design; forms */
  protected $proto = [];
  /** @var array env: isPro, copyAsset callable, cfFormMap [cfId => cesId], tagId */
  protected $env = [];
  protected $moved = [];
  protected $skipped = [];
  /** @var array what moved but works only with CES PRO (kept in the popup, listed for the user) */
  protected $pro = [];
  protected $order = 0;
  /** @var array slot => role of the Classic template (slotRoles) */
  protected $roles = [];
  /** @var string the CES popup background colour ('' for an image or none) */
  protected $bgColor = '';
  /** @var ?int the slot that is the popup background */
  protected $popupSlot = 0;
  /** @var bool a Classic Notification Bar: a full-width strip with the form fields in one line */
  protected $bar = false;
  /** @var ?ClassicImportLayoutPpsgen the template's CSS read as layout (columns, form line, label size) */
  protected $lay = null;
  /** @var bool the template stands in side-by-side columns */
  protected $split = false;
  /** @var string the Google Fonts links of the template HTML */
  protected $googleLinks = '';
  /** @var array popup Custom CSS pieces for what CES elements can't express (list markers, icon centring) */
  protected $css = [];
  /** @var bool the moved texts have lists */
  protected $hasLists = false;
  /** @var string the Classic part the elements made now belong to (label, txt_0, form, …): their order follows the template */
  protected $tag = '';
  /** @var array element key => Classic part */
  protected $partOf = [];
  /** @var int the width of the popup frame drawn in a slot colour (slotRoles 'frame') */
  protected $frameWidth = 0;

  public function __construct(array $env = [])
  {
    $this->env = $env + ['isPro' => false, 'copyAsset' => null, 'cfFormMap' => [], 'tagId' => 0];
    $this->proto = $this->loadPrototypes();
  }

  /* ------------------------------------------------------------------ prototypes */

  protected function package(string $code): array
  {
    $file = PPSGEN_PLUGIN_DIR . 'modules/template/data/' . $code . '.json';
    $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    return is_array($data) && isset($data['template']) ? $data['template'] : [];
  }

  protected function loadPrototypes(): array
  {
    $proto = ['elements' => [], 'popup' => [], 'forms' => []];
    $sources = ['popup_form_alpha', 'popup_bar_announcement', 'popup_bottom_subscribe_social_alpha', 'popup_gmaps_appointment_form_alpha'];
    foreach ($sources as $code) {
      $tpl = $this->package($code);
      foreach ($tpl['popup_fields'] ?? [] as $field) {
        $type = (string) ($field['type'] ?? '');
        if ($type === '' || isset($proto['elements'][$type])) {
          continue;
        }
        $settings = json_decode((string) ($field['settings'] ?? '{}'), true);
        if (is_array($settings)) {
          $proto['elements'][$type] = $this->cleanElement($settings);
        }
      }
      if ($code === 'popup_form_alpha' && !empty($tpl['popup'])) {
        $proto['popup'] = [
          'settings' => json_decode((string) $tpl['popup']['settings'], true) ?: [],
          'design' => json_decode((string) $tpl['popup']['design'], true) ?: [],
        ];
      }
    }
    foreach (['subscribe' => 'form_subscribe_alpha', 'login' => 'form_login_alpha', 'signup' => 'form_signup_alpha'] as $key => $code) {
      $proto['forms'][$key] = $this->package($code);
    }
    return $proto;
  }

  /** A prototype element without its demo content, links, classes and stray numeric keys */
  protected function cleanElement(array $s): array
  {
    foreach ($s as $k => $v) {
      if (is_int($k) || ctype_digit((string) $k)) {
        unset($s[$k]);
      }
    }
    foreach (['title_text', 'html_textarea_content', 'iframe_url', 'button_text', 'button_url', 'form_id', 'icon_class', 'icon_url', 'icon_title', 'svg_icon', 'class', 'id'] as $k) {
      if (array_key_exists($k, $s)) {
        $s[$k] = '';
      }
    }
    return $s;
  }

  protected function key(): string
  {
    return strtolower(wp_generate_password(11, false, false));
  }

  /** A CES element from a prototype: [field_type, settings overrides] → popup_fields row */
  protected function element(string $type, string $parentKey, array $overrides = []): array
  {
    $base = $this->proto['elements'][$type] ?? ($this->proto['elements']['textarea'] ?? []);
    $key = $this->key();
    $this->order++;
    if ($this->tag !== '') {
      $this->partOf[$key] = $this->tag;
    }
    // Full width unless told otherwise (the prototypes come from designs with narrower texts and forms)
    $width = in_array($type, ['icon', 'svg_icon'], true) ? [] : ['col_pc' => '12', 'col_tab' => '12', 'col_mob' => '12'];
    $settings = array_merge($base, $width, $overrides, [
      'field_key' => $key,
      'field_type' => $type,
      'field_id' => '',
      'parent_key' => $parentKey,
      'order_index' => (string) $this->order,
    ]);
    return [
      'parent_key' => $parentKey,
      'fkey' => $key,
      'type' => $type,
      'settings' => wp_json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
      'order_index' => (string) $this->order,
    ];
  }

  /* ------------------------------------------------------------------ helpers */

  protected function moved(string $what): void
  {
    $this->moved[] = $what;
  }

  protected function skip(string $what): void
  {
    $this->skipped[] = $what;
  }

  /**
   * A Classic PRO setting that CES has only in PRO: it is moved all the same (kept in the popup settings), so nothing is
   * lost, and listed as "works with CES PRO". With CES PRO active it is simply moved.
   */
  protected function proOnly(string $what): void
  {
    if (!empty($this->env['isPro'])) {
      $this->moved[] = $what;
      return;
    }
    $this->pro[] = $what;
  }

  /**
   * The file of a plugin picture named by its Classic path ("assets/popup/img/…", "modules/sm/img/…"): as it is, or
   * its copy in public/assets/classic/ (Classic's own folders are not shipped since CES 2.3.0); '' = none
   */
  public static function pluginFile(string $path): string
  {
    $dir = WP_PLUGIN_DIR . '/popup-by-supsystic/';
    $path = ltrim((string) preg_replace('#^legacy/#', '', $path), '/');
    if ($path === '' || strpos($path, '..') !== false) {
      return '';
    }
    if (is_file($dir . $path)) {
      return $dir . $path;
    }
    $map = [
      '#^assets/popup/img/assets/#i' => 'public/assets/classic/img/assets/',
      '#^modules/popup/img/assets/(close_btns|bullets|arrow)/#i' => 'public/assets/classic/img/$1/',
      '#^modules/sm/img/#i' => 'public/assets/classic/img/sm/',
    ];
    $moved = (string) preg_replace(array_keys($map), array_values($map), $path);
    return $moved !== $path && is_file($dir . $moved) ? $dir . $moved : '';
  }

  protected function asset(string $url): string
  {
    $url = trim($url);
    if ($url === '' || !is_callable($this->env['copyAsset'])) {
      return $url;
    }
    return (string) call_user_func($this->env['copyAsset'], $url);
  }

  /**
   * A font for CES: Classic fonts are Google fonts ("Open Sans") → "google:Open Sans" when CES knows it, a system font
   * CES lists stays as it is; "Default"/empty/unknown keep the theme font
   */
  protected function font($name): string
  {
    $name = trim(trim((string) $name), "\"' ");
    if ($name === '' || strcasecmp($name, 'default') === 0) {
      return '';
    }
    $component = FramePpsgen::getInstance()->getModule('popup')->getView()->getComponent();
    foreach ($component->getGoogleFontsList() as $font) {
      if (strcasecmp((string) $font, $name) === 0) {
        return 'google:' . $font;
      }
    }
    return $component->getSystemFontInlineCss($name) !== '' ? $name : '';
  }

  /**
   * What Classic showed: its PRO add-on applies the font/colour options of the popup (legacy/fonts), without it the
   * template CSS decides. A template font counts when the template loads it from Google Fonts.
   */
  protected function tplFont(array $tpl, string $key, string $class): string
  {
    if (!empty($this->env['isPro']) && ($font = $this->font($tpl[$key] ?? '')) !== '') {
      return $font;
    }
    $family = $this->lay ? $this->lay->valueOf($class, 'font-family') : '';
    $first = trim((string) strtok($family, ','), "\"' ");
    return $first !== '' && stripos($this->googleLinks, str_replace(' ', '+', $first)) !== false ? $this->font($first) : '';
  }

  protected function tplColor(array $tpl, string $key): string
  {
    return !empty($this->env['isPro']) ? $this->color($tpl[$key] ?? '') : '';
  }

  protected function color($value): string
  {
    $value = trim((string) $value);
    return preg_match('/^(#[0-9a-f]{3,8}|rgba?\([0-9.,\s%]+\))$/i', $value) ? $value : '';
  }

  protected function rgb(string $hex): ?array
  {
    if (!preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', trim($hex), $m)) {
      return null;
    }
    $h = strlen($m[1]) === 3 ? $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2] : $m[1];
    return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
  }

  protected function luminance(string $hex): ?float
  {
    $rgb = $this->rgb($hex);
    if (!$rgb) {
      return null;
    }
    $l = array_map(static function ($v) {
      $v /= 255;
      return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
    }, $rgb);
    return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
  }

  /** A Classic text colour, unless it would vanish on the background it sits on in CES (then the default colour) */
  protected function readable(string $text, string $bg): string
  {
    $a = $this->luminance($text);
    $b = $this->luminance($bg);
    if ($a === null || $b === null) {
      return $text;
    }
    return (max($a, $b) + 0.05) / (min($a, $b) + 0.05) < 1.6 ? '' : $text;
  }

  /**
   * Which part of the Classic template each background slot (bg_type_N / bg_color_N / bg_img_N) paints, read from the
   * template CSS: popup, title, btn_N, submit or part (a band or picture of the template)
   */
  protected function slotRoles(string $css): array
  {
    $css = (string) preg_replace(['~/\*.*?\*/~s', '/\{\{.*?\}\}/s'], '', $css);
    $roles = [];
    if (!preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER)) {
      return $roles;
    }
    foreach ($rules as $rule) {
      // Slots used as a background (a text "color: [bg_color_N]" is the text colour, a shadow is a glow: not a band)
      $body = (string) preg_replace(['/(?<![\w-])color\s*:\s*\[bg_color_\d\]/i', '/(?<![\w-])(?:-\w+-)?(?:text|box)-shadow\s*:[^;{}]*;?/i'], '', $rule[2]);
      if (!preg_match_all('/\[bg_(?:color|img)_(\d)\]/', $body, $slots)) {
        continue;
      }
      $sel = trim($rule[1]);
      // States (hover, focus) and form fields claim no slot; a pseudo-element draws a decoration: a colour there is an
      // underline or a corner (Ready: "ppsPopupLabel h2:after"), a picture there is still a picture of the template
      if (preg_match('/:(hover|focus|active)\b/i', $sel)
        || (preg_match('/\b(input|select|textarea)\b|ppsSubSelect/i', $sel) && !preg_match('/submit/i', $sel))) {
        continue;
      }
      if (preg_match('/:(after|before)\b/i', $sel)) {
        foreach (array_unique($slots[1]) as $slot) {
          if (!isset($roles[(int) $slot]) && strpos($body, '[bg_img_' . $slot . ']') !== false) {
            $roles[(int) $slot] = 'part';
          }
        }
        continue;
      }
      if (preg_match('/ppsBtn_(\d)/', $sel, $b)) {
        $role = 'btn_' . $b[1];
      } elseif (preg_match('/submit/i', $sel)) {
        $role = 'submit';
      } elseif (preg_match('/ppsPopupLabel|label-window/i', $sel)) {
        $role = 'title';
      } elseif (preg_match('/(ppsPopupInner|ppsInnerTblContent|ppsPopupListsInner)\s*$|ppsPopupShell(_\[ID\])?\s*$/i', $sel)) {
        $role = 'popup';
        // A slot in the popup box's border is its frame colour (Simple HTML: "border: 8px solid [bg_color_1]")
        if (preg_match('/(?<![\w-])border(?:-color)?\s*:\s*(?:(\d+)px\s+\w+\s+)?\[bg_color_(\d)\]/i', $body, $fm) && !isset($roles[(int) $fm[2]])) {
          $roles[(int) $fm[2]] = 'frame';
          $this->frameWidth = (int) $fm[1] ?: 1;
          $body = str_replace($fm[0], '', $body);
          if (!preg_match('/\[bg_(?:color|img)_\d\]/', $body)) {
            continue;
          }
          preg_match_all('/\[bg_(?:color|img)_(\d)\]/', $body, $slots);
        }
      } else {
        $role = 'part';
      }
      foreach (array_unique($slots[1]) as $slot) {
        if (!isset($roles[(int) $slot])) {
          $roles[(int) $slot] = $role;
        }
      }
    }
    return $roles;
  }

  /** A CSS colour value of the template: "#fff", "rgba(…)" or a slot "[bg_color_N]" */
  protected function cssColor(array $tpl, string $value): string
  {
    $value = trim($value);
    if (preg_match('/^\[bg_color_(\d)\]$/', $value, $m)) {
      return $this->color($tpl['bg_color_' . $m[1]] ?? '');
    }
    return $this->color($value);
  }

  /** The text colour the template's box of a part sets ("color" of ppsPopupRightCol, …) */
  protected function boxColor(array $layout, string $part): string
  {
    $i = $layout['place'][$part] ?? null;
    $class = $i !== null ? (string) ($layout['cols'][$i]['class'] ?? '') : '';
    return $class !== '' ? $this->lay->valueOf($class, 'color') : '';
  }

  /** The slot a role uses (or null) */
  protected function slotFor(string $role): ?int
  {
    $slot = array_search($role, $this->roles, true);
    return $slot === false ? null : (int) $slot;
  }

  /**
   * The text size and weight the template's CSS gives a text box (START popup: the uppercase 20px call to action),
   * only when it sets them in pixels: otherwise the CES default stays
   */
  protected function textStyle(string $class, string $generic): array
  {
    $o = [];
    $size = $this->lay->valueOf($class, 'font-size');
    if (preg_match('/^(\d+)px$/', $size, $m) && (int) $m[1] >= 10 && (int) $m[1] <= 72) {
      $o['font_size'] = $m[1];
      $o['font_size_unit'] = 'px';
    }
    $weight = strtolower($this->lay->valueOf($class, 'font-weight'));
    if ($weight === 'bold' || $weight === 'bolder' || (int) $weight >= 600) {
      $o['font_weight'] = '700';
    }
    return $o;
  }

  /** A slot's colour when it is a colour slot; with $fromImage an image slot gives the average colour of its picture */
  protected function slotColor(array $tpl, ?int $slot, bool $fromImage = false): string
  {
    if ($slot !== null && $fromImage && ($tpl['bg_type_' . $slot] ?? '') === 'img' && !empty($tpl['bg_img_' . $slot])) {
      return $this->imageColor((string) $tpl['bg_img_' . $slot]);
    }
    if ($slot === null || ($tpl['bg_type_' . $slot] ?? '') !== 'color') {
      return '';
    }
    return $this->color($tpl['bg_color_' . $slot] ?? '');
  }

  /** A plugin picture that is mostly see-through (a glass panel) rather than a texture */
  protected function imageTranslucent(string $url): bool
  {
    $base = (string) preg_replace('#^https?:#i', '', plugins_url('popup-by-supsystic/'));
    $plain = (string) preg_replace(['#^https?:#i', '/[?#].*$/'], '', trim($url));
    if (strpos($plain, $base) !== 0 || strpos($plain, '..') !== false || !function_exists('imagecreatefromstring')) {
      return true;
    }
    $file = self::pluginFile(substr($plain, strlen($base)));
    $im = $file !== '' && filesize($file) < 4 * 1024 * 1024 ? @imagecreatefromstring((string) file_get_contents($file)) : false;
    if (!$im) {
      return true;
    }
    $w = imagesx($im);
    $h = imagesy($im);
    $step = max(1, (int) floor(max($w, $h) / 60));
    $see = 0;
    $all = 0;
    for ($x = 0; $x < $w; $x += $step) {
      for ($y = 0; $y < $h; $y += $step) {
        $c = imagecolorsforindex($im, imagecolorat($im, $x, $y));
        $see += $c['alpha'] > 40 ? 1 : 0;
        $all++;
      }
    }
    imagedestroy($im);
    return $all > 0 && $see / $all > 0.2;
  }

  /**
   * The average colour of a plugin picture (opaque pixels): Classic paints some buttons with a picture of a button
   * (a yellow gradient, a red pill…), CES buttons take a colour
   */
  protected function imageColor(string $url): string
  {
    $base = (string) preg_replace('#^https?:#i', '', plugins_url('popup-by-supsystic/'));
    $plain = (string) preg_replace(['#^https?:#i', '/[?#].*$/'], '', trim($url));
    if (strpos($plain, $base) !== 0 || strpos($plain, '..') !== false || !function_exists('imagecreatefromstring')) {
      return '';
    }
    $file = self::pluginFile(substr($plain, strlen($base)));
    $im = $file !== '' && filesize($file) < 4 * 1024 * 1024 ? @imagecreatefromstring((string) file_get_contents($file)) : false;
    if (!$im) {
      return '';
    }
    $w = imagesx($im);
    $h = imagesy($im);
    $step = max(1, (int) floor(max($w, $h) / 60));
    $sum = [0, 0, 0];
    $n = 0;
    for ($x = 0; $x < $w; $x += $step) {
      for ($y = 0; $y < $h; $y += $step) {
        $c = imagecolorsforindex($im, imagecolorat($im, $x, $y));
        if ($c['alpha'] > 40) {
          continue;
        }
        $sum[0] += $c['red'];
        $sum[1] += $c['green'];
        $sum[2] += $c['blue'];
        $n++;
      }
    }
    imagedestroy($im);
    return $n ? sprintf('#%02x%02x%02x', (int) round($sum[0] / $n), (int) round($sum[1] / $n), (int) round($sum[2] / $n)) : '';
  }

  /**
   * A picture the template draws on a coloured shape (a white envelope on a pink circle): the element's box colour,
   * corner radius and size from its CSS rule, so the <img> keeps the shape
   */
  protected function pictureBox(array $tpl, int $slot): string
  {
    $class = $this->lay ? $this->lay->classWithImageSlot($slot) : '';
    if ($class === '') {
      return '';
    }
    $color = '';
    foreach ($this->lay->slotsOf($class) as $other) {
      if ($other !== $slot && ($color = $this->slotColor($tpl, $other)) !== '') {
        break;
      }
    }
    if ($color === '') {
      return '';
    }
    $style = 'background-color:' . $color . ';object-fit:' . $this->pictureFit((string) ($tpl['bg_img_' . $slot] ?? ''), $class) . ';object-position:center;';
    $radius = $this->lay->valueOf($class, 'border-radius');
    if (preg_match('/^\d+(\.\d+)?(px|%)$/', $radius)) {
      $style .= 'border-radius:' . $radius . ';';
    }
    foreach (['width', 'height'] as $prop) {
      $v = $this->lay->valueOf($class, $prop);
      if (preg_match('/^(\d+)px$/', $v, $m) && (int) $m[1] >= 16 && (int) $m[1] <= 600) {
        $style .= $prop . ':' . $m[1] . 'px;';
      }
    }
    return $style;
  }

  /**
   * Classic stores images in its HTML texts with absolute URLs: the plugin's own pictures (an <img>, a link to the
   * full picture) go to the Media Library
   */
  protected function copyImagesInHtml(string $html): string
  {
    $html = (string) preg_replace_callback('/(<img[^>]+src=["\'])([^"\']+)(["\'])/i', function ($m) {
      return $m[1] . esc_url_raw($this->asset($m[2])) . $m[3];
    }, $html);
    return (string) preg_replace_callback('/(<a[^>]+href=["\'])([^"\']+\.(?:png|jpe?g|gif|webp|svg|pdf))(["\'])/i', function ($m) {
      return $m[1] . esc_url_raw($this->asset($m[2])) . $m[3];
    }, $html);
  }

  /**
   * How the picture fills its shape: a small icon stays its size in the middle (Pink: the envelope on the circle),
   * a picture larger than the shape fills it (Discount: the badge)
   */
  protected function pictureFit(string $url, string $class): string
  {
    $base = (string) preg_replace('#^https?:#i', '', plugins_url('popup-by-supsystic/'));
    $plain = (string) preg_replace(['#^https?:#i', '/[?#].*$/'], '', trim($url));
    $path = strpos($plain, $base) === 0 ? substr($plain, strlen($base)) : '';
    $file = $path !== '' ? self::pluginFile($path) : '';
    $size = $file !== '' ? @getimagesize($file) : false;
    $w = (int) $this->lay->valueOf($class, 'width');
    $h = (int) $this->lay->valueOf($class, 'height');
    return $size && (($w > 0 && $size[0] > $w) || ($h > 0 && $size[1] > $h)) ? 'cover' : 'none';
  }

  /** A URL of the plugin's own folder whose file is not there (a picture some Classic templates name but never shipped) */
  protected function missingPluginFile(string $url): bool
  {
    $base = (string) preg_replace('#^https?:#i', '', plugins_url('popup-by-supsystic/'));
    $plain = (string) preg_replace(['#^https?:#i', '/[?#].*$/'], '', trim($url));
    if (strpos($plain, $base) !== 0) {
      return false;
    }
    return self::pluginFile(substr($plain, strlen($base))) === '';
  }

  protected function youtubeEmbed(string $url): string
  {
    if (preg_match('~(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([A-Za-z0-9_-]{6,})~', $url, $m)) {
      return 'https://www.youtube.com/embed/' . $m[1];
    }
    if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
      return 'https://player.vimeo.com/video/' . $m[1];
    }
    return $url;
  }

  /* ------------------------------------------------------------------ settings (display) */

  protected function settings(array $classic): array
  {
    $main = is_array($classic['params']['main'] ?? null) ? $classic['params']['main'] : [];
    $s = $this->proto['popup']['settings'] ?? [];
    $showOnKeys = ['page_load', 'click_on_page', 'click_on_element', 'scroll_window', 'on_exit', 'page_bottom', 'after_inactive', 'after_comment', 'after_checkout', 'link_follow', 'build_in_page', 'adblock_detected', 'visit_several_pages'];
    $showOn = (string) ($main['show_on'] ?? 'page_load');
    $s['show_on'] = in_array($showOn, $showOnKeys, true) ? $showOn : 'page_load';
    if ($s['show_on'] !== $showOn) {
      $this->skip(sprintf(__('Trigger "%s" (the CES popup opens when the page loads)', 'popup-by-supsystic'), $showOn));
    }
    foreach (['show_on_page_load_delay', 'show_on_click_on_el_delay', 'show_on_scroll_window_delay', 'show_on_scroll_window_perc_scroll', 'show_on_after_inactive_value', 'show_on_link_follow_delay', 'visit_page_cnt', 'show_to_first_time_visit_days', 'show_to_until_make_action_days', 'count_times_num', 'count_times_mes', 'close_on_after_time_value'] as $k) {
      if (isset($main[$k]) && !is_array($main[$k])) {
        $s[$k] = (string) $main[$k];
      }
    }
    $this->moved(__('Trigger and delays', 'popup-by-supsystic'));
    // Closing
    $closeMap = ['overlay_click' => 'overlay_click', 'after_action' => 'pro_after_action', 'after_time' => 'pro_after_time'];
    $closeOn = (string) ($main['close_on'] ?? '');
    $s['close_on'] = $closeMap[$closeOn] ?? 'user_close';
    if ($closeOn === 'after_action') {
      $this->proOnly(__('Closing after the form is sent', 'popup-by-supsystic'));
    } elseif ($closeOn === 'after_time') {
      $this->proOnly(__('Closing after a time', 'popup-by-supsystic'));
    }
    // Pages and categories
    $showPages = (string) ($main['show_pages'] ?? 'all');
    $s['show_pages'] = in_array($showPages, ['all', 'show_on_pages', 'not_show_on_pages', 'show_on_categories', 'not_show_on_categories'], true) ? $showPages : 'all';
    // Classic chose the pages by the row's show_pages column: 0 (a draft never saved with its page settings) = no page
    $noPage = isset($classic['show_pages']) && is_numeric($classic['show_pages']) && ((int) $classic['show_pages'] < 1 || (int) $classic['show_pages'] > 5);
    $pages = [];
    foreach ((array) ($classic['show_pages_list'] ?? []) as $row) {
      if (!empty($row['post_id'])) {
        $pages[] = (string) (int) $row['post_id'];
      }
    }
    $cats = [];
    foreach ((array) ($classic['show_categories_list'] ?? []) as $row) {
      $id = $row['term_id'] ?? ($row['category_id'] ?? 0);
      if ($id) {
        $cats[] = (int) $id;
      }
    }
    $s['show_pages_list'] = array_values(array_unique($pages));
    $s['show_categories_list'] = implode(',', array_unique($cats));
    if ($noPage) {
      $s['show_pages'] = 'show_on_pages';
      $s['show_pages_list'] = [];
      $s['show_categories_list'] = '';
    }
    if ($s['show_pages'] !== 'all') {
      $this->moved(__('Pages and categories', 'popup-by-supsystic'));
    }
    // Audience
    $showTo = (string) ($main['show_to'] ?? 'everyone');
    if (in_array($showTo, ['everyone', 'first_time_visit', 'count_times'], true)) {
      $s['show_to'] = $showTo;
    } elseif ($showTo === 'until_make_action') {
      $s['show_to'] = 'until_make_action';
      $this->proOnly(__('Audience "until the visitor acts in the popup"', 'popup-by-supsystic'));
    } else {
      $s['show_to'] = 'everyone';
      $this->skip(sprintf(__('Audience "%s" (the CES popup shows to everyone)', 'popup-by-supsystic'), $showTo));
    }
    // Show only / hide for: devices, post types, IPs, languages, search engines, user roles, URL patterns
    foreach (['devices', 'post_types', 'languages', 'user_roles'] as $what) {
      $list = $main['hide_for_' . $what] ?? [];
      if (!empty($list)) {
        $s['hide_for_' . $what] = array_values((array) $list);
        $s['hide_for_' . $what . '_action'] = !empty($main['hide_for_' . $what . '_show']) ? 'show' : 'hide';
      }
    }
    // Logged-in visitors
    $s['hide_for_logged_in'] = !empty($main['hide_for_logged_in']) ? '1' : '0';
    $s['show_for_logged_in'] = !empty($main['show_for_logged_in']) ? '1' : '0';
    if (!empty($main['hide_for_ips'])) {
      $s['hide_for_ips'] = (string) $main['hide_for_ips'];
      $s['hide_for_ips_action'] = !empty($main['hide_for_ips_show']) ? 'show' : 'hide';
    }
    if (!empty($main['hide_search_engines_show'])) {
      $s['hide_for_search_engines_action'] = 'hide';
    }
    if (!empty($main['hide_preg_url'])) {
      $s['hide_preg_url'] = (string) $main['hide_preg_url'];
      $s['hide_preg_url_action'] = !empty($main['hide_preg_url_show']) ? 'show' : 'hide';
    }
    // Countries: Classic checked them for free, and CES does too since 2.3.0 (user, 2026-12-03)
    if (!empty($main['hide_for_countries'])) {
      $s['hide_for_countries'] = array_values((array) $main['hide_for_countries']);
      $s['hide_for_countries_action'] = !empty($main['hide_for_countries_show']) ? 'show' : 'hide';
    }
    // Date, days and time windows: only those switched on in Classic (its values stay saved when switched off)
    $s['show_date'] = '0';
    $s['show_time'] = '0';
    if (!empty($main['enb_show_date']) && (!empty($main['show_date_from']) || !empty($main['show_date_to']))) {
      $s['show_date'] = '1';
      // An empty edge means "no limit" (CES reads an empty date as 0)
      $s['show_date_from'] = !empty($main['show_date_from']) ? (string) $main['show_date_from'] : '1970-01-01';
      $s['show_date_to'] = !empty($main['show_date_to']) ? (string) $main['show_date_to'] : '2038-01-01';
    }
    $days = array_values(array_intersect(array_map('strtolower', (array) ($main['show_days'] ?? [])), ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']));
    $s['show_days'] = !empty($main['enb_show_days']) && $days ? $days : '0';
    $from = $this->time24((string) ($main['show_time_from'] ?? ''));
    $to = $this->time24((string) ($main['show_time_to'] ?? ''));
    if (!empty($main['enb_show_time']) && $from && $to && $from !== $to) {
      $s['show_time'] = '1';
      [$s['show_time_from_hours'], $s['show_time_from_minutes']] = $from;
      [$s['show_time_to_hours'], $s['show_time_to_minutes']] = $to;
    }
    $this->moved(__('Who sees it, where and when', 'popup-by-supsystic'));
    if (!empty($classic['show_in_admin_area'])) {
      $this->skip(__('Showing in the WordPress admin area', 'popup-by-supsystic'));
    }
    unset($s['created_at'], $s['updated_at']);
    // Classic's "On exit" was the mouse leaving the page anywhere, computers only: keep it so (new CES popups get
    // the phone and top-edge exit, PopupTargetingPpsgen::newPopupSettings)
    $s['on_exit_mobile'] = '0';
    $s['on_exit_top'] = '0';
    return $s;
  }

  /** Classic time "1:30pm" / "12:00am" / "13:30" → [hours, minutes] in 24 hours, or null */
  protected function time24(string $t): ?array
  {
    if (!preg_match('/^\s*(\d{1,2})[:.](\d{2})\s*(am|pm)?\s*$/i', $t, $m)) {
      return null;
    }
    $h = (int) $m[1];
    $ampm = strtolower($m[3] ?? '');
    if ($ampm === 'am' && $h === 12) {
      $h = 0;
    } elseif ($ampm === 'pm' && $h < 12) {
      $h += 12;
    }
    return $h > 23 ? null : [(string) $h, $m[2]];
  }

  /* ------------------------------------------------------------------ design */

  protected function design(array $classic, array $tpl): array
  {
    $d = $this->proto['popup']['design'] ?? [];
    $type = (int) ($classic['type_id'] ?? 1);
    $width = (string) ($tpl['width'] ?? '');
    if ($width !== '' && is_numeric($width)) {
      $d['popup_width_select'] = 'manual';
      $d['popup_width'] = $width;
      $d['popup_width_unit'] = in_array($tpl['width_measure'] ?? 'px', ['%', 'percent'], true) ? 'percent' : 'px';
      // The Classic width is kept and never wider than the screen (a phone shows the popup at full width)
      $d['popup_max_width_select'] = 'manual';
      $d['popup_max_width'] = '100';
      $d['popup_max_width_unit'] = 'percent';
    }
    // Overlay: the Classic colour (black by default) at the Classic opacity
    $opacity = isset($tpl['bg_overlay_opacity']) ? (float) $tpl['bg_overlay_opacity'] : 0.5;
    $opacity = round(min(1, max(0, $opacity > 1 ? $opacity / 100 : $opacity)), 2);
    $d['show_overlay'] = $opacity > 0 ? '1' : '0';
    $rgb = $this->rgb((string) ($tpl['bg_overlay_color'] ?? '')) ?: [0, 0, 0];
    $d['overlay_bg_type'] = 'color';
    $d['popup_background_overlay'] = 'rgba(' . implode(',', $rgb) . ',' . $opacity . ')';
    if (($tpl['bg_overlay_type'] ?? '') === 'img' && !empty($tpl['bg_overlay_img'])) {
      $d['overlay_bg_type'] = 'image';
      $d['overlay_bg_image'] = $this->asset((string) $tpl['bg_overlay_img']);
    }
    // Popup background: the slot the Classic template paints its body with (slotRoles)
    $slot = $this->popupSlot;
    $bgType = $slot === null ? '' : (string) ($tpl['bg_type_' . $slot] ?? '');
    if ($bgType === 'img' && !empty($tpl['bg_img_' . $slot]) && !$this->missingPluginFile((string) $tpl['bg_img_' . $slot])) {
      $d['popup_bg_type'] = 'image';
      $d['popup_bg_image'] = $this->asset((string) $tpl['bg_img_' . $slot]);
      $d['popup_bg_size'] = 'cover';
      $this->moved(__('Background image', 'popup-by-supsystic'));
    } elseif ($this->bgColor !== '') {
      $d['popup_bg_type'] = 'color';
      $d['popup_background'] = $this->bgColor;
      $this->moved(__('Background colour', 'popup-by-supsystic'));
    } elseif ($this->lay && strtolower($this->lay->valueOf('ppsInnerTblContent', 'background-color')) === 'transparent') {
      // A see-through popup over its overlay (Clear PopUp, Full Screen Transparent)
      $d['popup_bg_type'] = 'color';
      $d['popup_background'] = 'rgba(0,0,0,0)';
      $this->moved(__('Transparent background', 'popup-by-supsystic'));
    }
    // The text colour the popup shell gives every part that has none of its own
    $shellColor = $this->lay ? $this->color($this->lay->shellValue('color')) : '';
    $under = ($d['popup_bg_type'] ?? '') === 'image' || ($d['popup_background'] ?? '') === 'rgba(0,0,0,0)' ? '' : ($this->bgColor !== '' ? $this->bgColor : '#ffffff');
    if ($shellColor !== '' && $this->readable($shellColor, $under) !== '') {
      $d['popup_font_color'] = $shellColor;
    }
    // A frame in a slot colour around the popup box
    $frame = $this->slotColor($tpl, $this->slotFor('frame'));
    if ($frame !== '') {
      $d['popup_border'] = (string) max(1, min(20, $this->frameWidth));
      $d['popup_border_unit'] = 'px';
      $d['popup_border_style'] = 'solid';
      $d['popup_border_color'] = $frame;
      $this->moved(__('Frame colour', 'popup-by-supsystic'));
    }
    // Animations (animate.css names in both)
    foreach (['anim_key' => 'popup_anim_show', 'anim_close_key' => 'popup_anim_hide'] as $from => $to) {
      $anim = (string) ($tpl[$from] ?? '');
      if ($anim !== '' && $anim !== 'none' && preg_match('/^[A-Za-z]+$/', $anim)) {
        $d[$to] = $anim;
      }
    }
    // Close button: the Classic picture variants as the CES × settings (shape, colours, size, place)
    $closes = [
      // key => [style, background, icon colour, size, icon size, top, right, border colour]
      'classy_grey' => ['circle', '#e6e6e6', '#999999', 32, 14, -14, -14, '#d0d0d0'],
      'close-orange' => ['circle', '#ffffff', '#e8622a', 32, 16, -14, -14, '#ffffff'],
      'close-red-in-circle' => ['circle', '#ffffff', '#dd3333', 32, 16, -14, -14, '#ffffff'],
      'exclusive_close' => ['circle', '#000000', '#ffffff', 30, 14, -10, -12, '#ffffff'],
      'lists_black' => ['circle', '#000000', '#ffffff', 25, 11, -10, -10, '#000000'],
      'while_close' => ['square', 'transparent', '#ffffff', 22, 18, 12, 12, 'transparent'],
      'red_close' => ['square', 'transparent', '#e02b2b', 25, 20, 12, 16, 'transparent'],
      'yellow_close' => ['square', '#ffd800', '#1f5fbf', 32, 18, -14, -14, '#ffd800'],
      'sqr_close' => ['square', 'transparent', '#555555', 25, 13, 20, 18, '#bbbbbb'],
      'close-black-in-white-circle' => ['circle', '#ffffff', '#000000', 30, 14, 14, 14, '#ffffff'],
      'circle_big_new_close' => ['circle', '#4ed9de', '#ffffff', 31, 15, 0, 0, '#4ed9de'],
    ];
    $close = $closes[(string) ($tpl['close_btn'] ?? '')] ?? null;
    if ($close) {
      [$style, $bg, $icon, $size, $iconSize, $top, $right, $border] = $close;
      $d['popup_close_style'] = $style;
      $d['popup_close_bg_color'] = $d['popup_close_bg_color_hover'] = $bg;
      $d['popup_close_icon_color'] = $d['popup_close_icon_color_hover'] = $icon;
      $d['popup_close_bg_size'] = (string) $size;
      $d['popup_close_icon_size'] = (string) $iconSize;
      $d['popup_close_position_top'] = (string) $top;
      $d['popup_close_position_right'] = (string) $right;
      $d['popup_close_border'] = $border === 'transparent' ? '0' : '1';
      $d['popup_close_border_color'] = $d['popup_close_border_color_hover'] = $border;
      $this->moved(__('Close button look', 'popup-by-supsystic'));
    }
    // Layout of the Classic type
    if ($type === 8) {
      $d['popup_width_select'] = 'manual';
      $d['popup_width'] = '100';
      $d['popup_width_unit'] = 'percent';
      $d['popup_height_select'] = 'manual';
      $d['popup_height'] = '100';
      $d['popup_height_unit'] = 'vh';
      $d['popup_max_width_select'] = 'manual';
      $d['popup_max_width'] = '100';
      $d['popup_max_width_unit'] = 'percent';
      $this->moved(__('Full-screen size', 'popup-by-supsystic'));
    } elseif ($type === 10) {
      $d['popup_contaner_position'] = ($tpl['layered_pos'] ?? 'top') === 'bottom' ? 'bottom-center' : 'top-center';
      $d['popup_width_select'] = 'manual';
      $d['popup_width'] = '100';
      $d['popup_width_unit'] = 'percent';
      $d['popup_max_width_select'] = 'manual';
      $d['popup_max_width'] = '100';
      $d['popup_max_width_unit'] = 'percent';
      // A full-width bar keeps its spacing inside (padding on a 100% wide box would push it off the screen)
      $d['popup_padding'] = ['top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0'];
      $d['popup_border_radius'] = '0';
      $d['popup_close_position_top'] = '8';
      $d['popup_close_position_right'] = '14';
      $d['show_overlay'] = '0';
      $this->moved(__('Notification bar position', 'popup-by-supsystic'));
    }
    if ($this->split && !$this->bar) {
      $d['popup_padding'] = ['top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0'];
    }
    // A frame drawn with a picture (border-image, the airmail stripes of Exclusive Listings): CES has no picture
    // border, so it goes to the popup Custom CSS with the picture in the Media Library
    foreach (['ppsPopupInner', 'ppsPopupListsInner', 'ppsInnerTblContent', 'ppsPopupShell'] as $class) {
      $frame = $this->lay ? $this->lay->rawValueOf($class, 'border-image') : '';
      if (preg_match('/url\(\s*["\']?\[bg_img_(\d)\]["\']?\s*\)\s*([\w.%\s]*)$/', $frame, $m) && ($tpl['bg_type_' . $m[1]] ?? '') === 'img' && !empty($tpl['bg_img_' . $m[1]])) {
        $width = (int) $this->lay->valueOf($class, 'border-width') ?: 5;
        $this->css['frame'] = "/* Classic picture frame (border-image) */\n.ppsgenPopup-{{ID}}{border:{$width}px solid transparent;border-image:url(\"" . esc_url_raw($this->asset((string) $tpl['bg_img_' . $m[1]])) . '") ' . trim($m[2]) . ';}';
        $this->moved(__('Picture frame', 'popup-by-supsystic'));
        break;
      }
    }
    $this->moved(__('Size, overlay and animation', 'popup-by-supsystic'));
    return $d;
  }

  /* ------------------------------------------------------------------ content */

  protected function buttonOverrides(array $tpl, string $text, string $url, bool $close, int $index = 0): array
  {
    $o = [
      'col_pc' => '12',
      'col_tab' => '12',
      'col_mob' => '12',
      'margin_top' => '6',
      'margin_bottom' => '6',
      'button_text' => $text,
      'button_url' => $close ? '#' : $url,
      'button_target' => '',
      'class' => '',
      'button_type' => $close ? 'close_popup' : 'default',
      'title_text_align' => 'center',
      'border_radius' => '4',
      'padding_top' => '10',
      'padding_bottom' => '10',
      'padding_left' => '24',
      'padding_right' => '24',
    ];
    // Text size and padding the template's CSS gives its buttons (Age Verification: big Yes / No)
    if ($this->lay) {
      $size = $this->lay->valueOf('ppsBtn_' . $index, 'font-size') ?: $this->lay->valueOf('ppsBtn', 'font-size');
      if (preg_match('/^(\d+)px$/', $size, $m) && (int) $m[1] >= 12 && (int) $m[1] <= 36) {
        $o['font_size'] = $m[1];
        $o['font_size_unit'] = 'px';
      }
      $pad = $this->lay->valueOf('ppsBtn_' . $index, 'padding') ?: $this->lay->valueOf('ppsBtn', 'padding');
      if (preg_match('/^(\d+)px(?:\s+(\d+)px)?$/', trim($pad), $m)) {
        $o['padding_top'] = $o['padding_bottom'] = (string) min(30, (int) $m[1]);
        $o['padding_left'] = $o['padding_right'] = (string) min(60, (int) ($m[2] ?? $m[1]));
      }
    }
    // The colour the Classic template gives this button (its slot), else a neutral dark button: always readable
    $bg = $this->slotColor($tpl, $this->slotFor('btn_' . $index), true);
    $o['background'] = $bg !== '' ? $bg : '#333333';
    $lum = $this->luminance($o['background']);
    $o['font_color'] = $lum !== null && $lum > 0.6 ? '#222222' : '#ffffff';
    return $o;
  }

  /**
   * @return array [package, name, moved[], skipped[], form] form: 'subscribe' when the package carries a new form
   */
  public function convert(array $classic): array
  {
    $this->moved = [];
    $this->skipped = [];
    $this->pro = [];
    $this->order = 0;
    $this->css = [];
    $this->hasLists = false;
    $this->tag = '';
    $this->partOf = [];
    $this->frameWidth = 0;
    $tpl = is_array($classic['params']['tpl'] ?? null) ? $classic['params']['tpl'] : [];
    $type = (int) ($classic['type_id'] ?? 1);
    $fields = [];
    $this->bar = $type === 10;
    $package = [];
    $formKind = '';
    // What each background slot of the Classic template paints (popup, title band, buttons, pictures)
    $this->roles = $this->slotRoles((string) ($classic['css'] ?? ''));
    $this->popupSlot = $this->slotFor('popup');
    if ($this->popupSlot === null && (!isset($this->roles[0]) || ($this->bar && $this->roles[0] === 'part'))) {
      // No rule paints the popup box: slot 0 is the template's main colour (a bar paints its columns with it)
      $this->popupSlot = 0;
    }
    $this->bgColor = $this->slotColor($tpl, $this->popupSlot);
    $popupImage = $this->popupSlot !== null && ($tpl['bg_type_' . $this->popupSlot] ?? '') === 'img';
    $textBg = $this->bgColor !== '' ? $this->bgColor : ($popupImage ? '' : '#ffffff');

    // The template's layout on the CES 12-column grid: its side-by-side boxes become columns, each part goes to its box
    require_once __DIR__ . '/layout.php';
    $layout = ClassicImportLayoutPpsgen::analyse((string) ($classic['html'] ?? ''), (string) ($classic['css'] ?? ''), ($tpl['width_measure'] ?? 'px') === 'px' ? (int) ($tpl['width'] ?? 0) : 0);
    $this->lay = $layout['me'];
    $this->googleLinks = preg_match_all('/fonts\.googleapis\.com\/css\?family=([^"\'>]+)/i', (string) ($classic['html'] ?? ''), $gm) ? implode('|', $gm[1]) : '';
    $cols = $layout['cols'];
    $place = $layout['place'];
    $defaultCol = 0;
    // Pictures of the template (an image slot that is not the popup background): editable images
    $pictures = [];
    // A slot that paints one of the columns is that column's background, not a picture
    $colSlots = $this->split || count($cols) > 1 ? array_filter(array_column($cols, 'slot'), 'is_int') : [];
    $htmlSlots = preg_match_all('/<img[^>]+src=["\']\[bg_img_(\d)\]/i', (string) ($classic['html'] ?? ''), $m) ? array_map('intval', $m[1]) : [];
    for ($slot = 0; $slot < 10; $slot++) {
      $role = $this->roles[$slot] ?? (in_array($slot, $htmlSlots, true) ? 'part' : '');
      // An <img src="[bg_img_N]"> of the template HTML is a picture whatever else the CSS does with that slot's colour
      // (Business: slot 2 is also the submit gradient colour)
      if (($role === 'part' || in_array($slot, $htmlSlots, true)) && $slot !== $this->popupSlot && !in_array($slot, $colSlots, true) && ($tpl['bg_type_' . $slot] ?? '') === 'img' && !empty($tpl['bg_img_' . $slot])) {
        if ($this->missingPluginFile((string) $tpl['bg_img_' . $slot])) {
          // Classic shows a broken picture here (Bright Girl: girl-2.png was never shipped)
          $this->skip(sprintf(__('Picture %s: the file is missing in the plugin (Classic shows it broken too)', 'popup-by-supsystic'), basename((string) $tpl['bg_img_' . $slot])));
          continue;
        }
        $pictures[$slot] = esc_url($this->asset((string) $tpl['bg_img_' . $slot]));
      }
    }
    if ($this->bar && $pictures && count($cols) === 1) {
      // A bar: the picture in a narrow column on the left of the content
      $cols = [['class' => '', 'w' => 3, 'slot' => null], ['class' => '', 'w' => 9, 'slot' => null]];
      $place = [];
      foreach (array_keys($pictures) as $slot) {
        $place['img_' . $slot] = 0;
      }
      $defaultCol = 1;
    }
    // Texts side by side (Classy): a row of columns inside the popup; the label and the form stay full width around it
    $inner = !empty($layout['inner']) && count($cols) > 1;
    $this->split = count($cols) > 1 && !$inner;
    $top = $this->element('column', '', ['col_pc' => '12', 'col_tab' => '12', 'col_mob' => '12', 'grid_align_items' => $this->split ? 'stretch' : '']
      + ($this->bar ? ['padding_top' => '10', 'padding_right' => '56', 'padding_bottom' => '10', 'padding_left' => '20'] : []));
    $fields[] = $top;
    $colKeys = [];
    $colBg = [];
    if ($inner) {
      $row = $this->element('column', $top['fkey'], ['grid_align_items' => 'start']);
      $fields[] = $row;
      $this->partOf[$row['fkey']] = 'cols';
      foreach ($cols as $i => $c) {
        // A panel keeps its own background (a dark see-through panel over the picture)
        $bg = $this->color($c['bg'] ?? '');
        $el = $this->element('column', $row['fkey'], ['col_pc' => (string) $c['w'], 'col_tab' => (string) $c['w'], 'col_mob' => '12', 'grid_align_content' => 'start']
          + ($bg !== '' ? ['background' => $bg, 'padding_top' => '20', 'padding_right' => '20', 'padding_bottom' => '20', 'padding_left' => '20'] : []));
        $fields[] = $el;
        $this->partOf[$el['fkey']] = 'cols';
        $colKeys[$i] = $el['fkey'];
        $colBg[$i] = $bg;
      }
      // Parts the template does not put in a text column stay in the popup's main column
      $colKeys['main'] = $top['fkey'];
      $colBg['main'] = '';
      $defaultCol = 'main';
      $this->moved(__('Texts side by side', 'popup-by-supsystic'));
    } elseif ($this->split) {
      $colPicture = [];
      foreach ($cols as $i => $c) {
        $bg = $c['slot'] !== null && $c['slot'] !== $this->popupSlot ? $this->slotColor($tpl, $c['slot']) : '';
        if ($bg === '' && $c['slot'] !== null && ($tpl['bg_type_' . $c['slot']] ?? '') === 'img' && !empty($tpl['bg_img_' . $c['slot']])) {
          $img = (string) $tpl['bg_img_' . $c['slot']];
          if (!in_array($i, $place, true) && !$this->missingPluginFile($img)) {
            // A column that is only its picture (Winter Sale: the couple on the left): the picture itself
            $colPicture[$i] = esc_url($this->asset($img));
          } elseif ($this->imageTranslucent($img)) {
            // A glass panel (a see-through picture): a light see-through panel
            $bg = 'rgba(255,255,255,0.18)';
          } else {
            // A texture behind the column's texts: its average colour
            $bg = $this->imageColor($img) ?: 'rgba(255,255,255,0.18)';
          }
        }
        $pad = $this->bar || isset($colPicture[$i]) ? '0' : '20';
        $el = $this->element('column', $top['fkey'], [
          'col_pc' => (string) $c['w'],
          'col_tab' => (string) $c['w'],
          'col_mob' => '12',
          'grid_align_content' => 'start',
          'background' => $bg,
          'padding_top' => $pad,
          'padding_bottom' => $pad,
          'padding_left' => $pad,
          'padding_right' => $pad,
          'border_radius' => '0',
        ]);
        $fields[] = $el;
        $colKeys[$i] = $el['fkey'];
        $colBg[$i] = $bg;
        if (isset($colPicture[$i])) {
          $this->tag = 'cols';
          $fields[] = $this->element('textarea', $el['fkey'], ['html_textarea_content' => '<p style="margin:0;line-height:0;"><img src="' . $colPicture[$i] . '" alt="" style="display:block;width:100%;height:100%;min-height:220px;object-fit:cover;"></p>']);
          $this->tag = '';
          $this->moved(__('Picture of the template', 'popup-by-supsystic'));
        }
      }
      $this->moved(__('Layout in columns', 'popup-by-supsystic'));
    } else {
      $colKeys[0] = $top['fkey'];
      $colBg[0] = '';
    }
    // The column of a part: where the template puts it; parts it does not place stay in the main column,
    // social buttons and the foot note go with the form
    // Bands: a box the template paints with its own colour around some parts (a strip with the social buttons and the
    // foot note, a coloured form box) becomes a column with that background; the innermost band of a part wins
    $bandOf = [];
    $bandBg = [];
    foreach ($this->bar ? [] : $layout['bands'] as $b => $band) {
      $slot = (int) $band['slot'];
      $bg = $slot !== $this->popupSlot && !in_array($slot, $colSlots, true) && ($this->roles[$slot] ?? 'part') === 'part' ? $this->slotColor($tpl, $slot) : '';
      if ($bg === '' || strcasecmp($bg, $this->bgColor) === 0) {
        continue;
      }
      $bandBg[$b] = $bg;
      foreach ($band['parts'] as $part) {
        $bandOf[$part] = $b;
      }
    }
    $bandKeys = [];
    $at = function (string $part, string $fallback = '') use ($place, $colKeys, $defaultCol, $bandOf, $bandBg, &$bandKeys, &$fields): string {
      $i = $place[$part] ?? ($fallback !== '' && isset($place[$fallback]) ? $place[$fallback] : $defaultCol);
      $key = $colKeys[$i] ?? $colKeys[0];
      // Only parts the band really holds (a text placed "with the label" is not in the label's band)
      $b = $bandOf[$part] ?? null;
      if ($b === null) {
        return $key;
      }
      if (!isset($bandKeys[$b])) {
        $el = $this->element('column', $key, ['background' => $bandBg[$b], 'padding_top' => '12', 'padding_bottom' => '12', 'padding_left' => '20', 'padding_right' => '20', 'margin_top' => '10']);
        $fields[] = $el;
        $bandKeys[$b] = $el['fkey'];
        $this->moved(__('Coloured band of the template', 'popup-by-supsystic'));
      }
      return $bandKeys[$b];
    };
    $bgAt = function (string $part, string $fallback = '') use ($place, $colBg, $defaultCol, $textBg, $bandOf, $bandBg): string {
      // Only parts the band really holds (a text placed "with the label" is not in the label's band)
      $b = $bandOf[$part] ?? null;
      if ($b !== null) {
        return $bandBg[$b];
      }
      $i = $place[$part] ?? ($fallback !== '' && isset($place[$fallback]) ? $place[$fallback] : $defaultCol);
      return ($colBg[$i] ?? '') !== '' ? $colBg[$i] : $textBg;
    };
    $col = $colKeys[$place['label'] ?? $defaultCol] ?? $colKeys[0];
    $imgStyle = 'display:block;margin:0 auto;max-width:100%;height:auto;' . ($this->bar ? 'max-height:160px;' : '');
    foreach ($pictures as $slot => $src) {
      $this->tag = 'img_' . $slot;
      $fields[] = $this->element('textarea', $at('img_' . $slot), ['html_textarea_content' => '<p style="text-align:center;margin:0;"><img src="' . $src . '" alt="" style="' . $imgStyle . $this->pictureBox($tpl, $slot) . '"></p>']);
      $this->moved(__('Picture of the template', 'popup-by-supsystic'));
    }

    // Title (on its own band colour when the template gives it one) and texts
    if (!empty($tpl['enb_label']) && trim((string) ($tpl['label'] ?? '')) !== '') {
      $this->tag = 'label';
      $titleBg = $this->slotColor($tpl, $this->slotFor('title')) ?: $this->color($this->lay->labelBg);
      $labelColor = $this->tplColor($tpl, 'label_font_color') ?: $this->cssColor($tpl, $this->lay->valueOf('ppsPopupLabel', 'color'))
        ?: $this->cssColor($tpl, $this->boxColor($layout, 'label'));
      $weight = strtolower($this->lay->valueOf('ppsPopupLabel', 'font-weight'));
      $titleColor = $this->readable($labelColor, $titleBg !== '' ? $titleBg : $bgAt('label'));
      // Classic labels are plain divs: left unless the template (the label or a box around it) aligns them
      $align = $this->lay->labelAlign !== '' ? $this->lay->labelAlign : 'left';
      $size = (int) $this->lay->valueOf('ppsPopupLabel', 'font-size');
      $fields[] = $this->element('title', $at('label'), [
        'title_text' => wp_strip_all_tags((string) $tpl['label']),
        'title_text_align' => in_array($align, ['left', 'center', 'right'], true) ? $align : ($this->bar || $this->split ? 'left' : 'center'),
        'font_size' => $size > 0 ? (string) max(16, min(56, $size)) : '',
        'font_size_unit' => 'px',
        // Classic labels are plain divs: bold only when the template's CSS says so
        'font_weight' => $weight === 'bold' || $weight === 'bolder' || (int) $weight >= 600 ? '700' : '400',
        'font_family' => $this->tplFont($tpl, 'font_label', 'ppsPopupLabel'),
        'font_color' => $titleColor,
        'background' => $titleBg,
        'padding_top' => $titleBg !== '' ? '12' : '',
        'padding_bottom' => $titleBg !== '' ? '12' : '',
      ]);
      $this->moved(__('Title', 'popup-by-supsystic'));
    }
    // Type-specific content, then texts
    $this->tag = 'media';
    if ($type === 3 && !empty($tpl['video_url'])) {
      // As in the CES video templates: a responsive 16:9 frame
      $fields[] = $this->element('iframe', $at('video'), ['iframe_url' => esc_url_raw($this->youtubeEmbed((string) $tpl['video_url'])), 'iframe_responsive' => '1']);
      $this->moved(__('Video', 'popup-by-supsystic'));
    } elseif ($type === 4 && !empty($tpl['iframe_url'])) {
      $fields[] = $this->element('iframe', $col, ['iframe_url' => esc_url_raw((string) $tpl['iframe_url']), 'height_select' => 'manual', 'height' => (string) ((int) ($tpl['height'] ?? 0) ?: 450), 'height_unit' => 'px']);
      $this->moved(__('Iframe', 'popup-by-supsystic'));
    } elseif ($type === 6 && !empty($tpl['pdf_url'])) {
      $fields[] = $this->element('iframe', $col, ['iframe_url' => esc_url_raw($this->asset((string) $tpl['pdf_url'])), 'height_select' => 'manual', 'height' => (string) ((int) ($tpl['height'] ?? 0) ?: 600), 'height_unit' => 'px']);
      $this->moved(__('PDF', 'popup-by-supsystic'));
    } elseif ($type === 2 && !empty($tpl['fb_like_opts']['href'])) {
      // CES builds the Facebook page box itself from the page address (frontend initFacebookPage): the iframe
      // element takes the Facebook page URL, as Classic's fb_like_opts.href
      $fields[] = $this->element('iframe', $col, ['iframe_url' => esc_url_raw((string) $tpl['fb_like_opts']['href']), 'height_select' => 'manual', 'height' => '400', 'height_unit' => 'px']);
      $this->moved(__('Facebook page box', 'popup-by-supsystic'));
    }
    for ($i = 0; $i < 10; $i++) {
      if (empty($tpl['enb_txt_' . $i]) && !($type === 5 && $i === 0)) {
        continue;
      }
      $html = trim((string) ($tpl['txt_' . $i] ?? ''));
      if ($html === '') {
        continue;
      }
      $this->hasLists = $this->hasLists || stripos($html, '<li') !== false;
      $this->tag = 'txt_' . $i;
      // A Google Maps Easy map in the text: CES strips the map's script from texts, so it becomes a map frame
      $html = $this->mapFrames($html, $at('txt_' . $i, 'label'), $fields);
      if (trim(wp_strip_all_tags($html)) === '' && stripos($html, '<img') === false) {
        continue;
      }
      $fields[] = $this->element('textarea', $at('txt_' . $i, 'label'), [
        'html_textarea_content' => $this->copyImagesInHtml($html),
        'font_family' => $this->tplFont($tpl, 'font_txt_' . $i, 'ppsPopupTxt_' . $i),
        'font_color' => $this->readable($this->tplColor($tpl, 'text_font_color_' . $i) ?: $this->cssColor($tpl, $this->lay->valueOf('ppsPopupTxt_' . $i, 'color'))
          ?: $this->cssColor($tpl, $this->lay->valueOf('ppsPopupTxt', 'color')) ?: $this->cssColor($tpl, $this->boxColor($layout, 'txt_' . $i)), $bgAt('txt_' . $i, 'label')),
      ] + $this->textStyle('ppsPopupTxt_' . $i, 'ppsPopupTxt'));
      $this->moved($type === 5 ? __('HTML content', 'popup-by-supsystic') : sprintf(__('Text %d', 'popup-by-supsystic'), $i + 1));
    }
    // "bullets" in Classic is the style of the template's lists, e.g. "lists_green": the lists themselves are in the texts
    $this->bullets($tpl);

    // Forms: subscribe, login / registration, or a Contact Form form moved before
    $cfId = (int) ($tpl['contact_form'] ?? 0);
    $this->tag = 'form';
    if ($type === 9 && (!empty($tpl['enb_login']) || !empty($tpl['enb_reg']))) {
      // Login / registration popup; with both switched off (Logout Reminder) Classic shows no form either
      $formKind = !empty($tpl['enb_login']) ? 'login' : 'signup';
    } elseif (!empty($tpl['enb_subscribe'])) {
      $formKind = 'subscribe';
    }
    if ($formKind !== '') {
      $built = $this->buildForm($formKind, $classic, $tpl);
      if ($built) {
        $package['form'] = $built['form'];
        $package['form_fields'] = $built['form_fields'];
        $package['contact_fields'] = $built['contact_fields'];
        $fields[] = $this->element('form', $at('form'), ['form_id' => '1']);
      }
    } elseif ($cfId) {
      $cesForm = (int) ($this->env['cfFormMap'][$cfId] ?? 0);
      if ($cesForm) {
        $fields[] = $this->element('form', $at('form'), ['form_id' => (string) $cesForm]);
        $this->moved(sprintf(__('Contact Form form (CES form #%d)', 'popup-by-supsystic'), $cesForm));
      } else {
        $this->skip(__('Contact Form form: move it first in Forms › Move from Contact Form, then add it to this popup', 'popup-by-supsystic'));
      }
    }

    // Buttons (Age Verification: "yes" closes, "no" leaves)
    $closeButtons = 0;
    $buttons = 0;
    for ($i = 0; $i < 4; $i++) {
      $buttons += !empty($tpl['enb_btn_' . $i]) && trim((string) ($tpl['btn_txt_' . $i] ?? '')) !== '' ? 1 : 0;
    }
    // Several buttons stand side by side (Yes / No), as in the Classic templates
    $btnCols = (string) ($buttons > 1 ? max(3, intdiv(12, $buttons)) : 12);
    for ($i = 0; $i < 4; $i++) {
      if (empty($tpl['enb_btn_' . $i]) || trim((string) ($tpl['btn_txt_' . $i] ?? '')) === '') {
        continue;
      }
      $close = !empty($tpl['is_close_btn_' . $i]);
      $closeButtons += $close ? 1 : 0;
      $this->tag = 'btn_' . $i;
      $fields[] = $this->element('button', $at('btn_' . $i, 'label'), ['col_pc' => $btnCols, 'col_tab' => $btnCols] + $this->buttonOverrides($tpl, wp_strip_all_tags((string) $tpl['btn_txt_' . $i]), esc_url_raw((string) ($tpl['btn_url_' . $i] ?? '')), $close, $i));
      $this->moved($close ? __('Button that closes the popup', 'popup-by-supsystic') : __('Button', 'popup-by-supsystic'));
    }

    $this->tag = 'sm';
    $this->social($tpl, $fields, $at('sm', 'form'));

    // Foot note
    if (!empty($tpl['enb_foot_note']) && trim((string) ($tpl['foot_note'] ?? '')) !== '') {
      $this->tag = 'foot';
      $fields[] = $this->element('textarea', $at('foot', 'form'), [
        'html_textarea_content' => '<p style="text-align:center;font-size:12px;">' . wp_kses_post((string) $tpl['foot_note']) . '</p>',
        'font_family' => $this->tplFont($tpl, 'font_footer', 'ppsFootNote'),
        'font_color' => $this->readable($this->tplColor($tpl, 'footer_font_color') ?: $this->cssColor($tpl, $this->lay->valueOf('ppsFootNote', 'color'))
          ?: $this->cssColor($tpl, $this->boxColor($layout, 'foot')), $bgAt('foot', 'form')),
      ]);
      $this->moved(__('Foot note', 'popup-by-supsystic'));
    }

    $this->tag = '';
    $fields = $this->inTemplateOrder($fields, (string) ($classic['html'] ?? ''), $type);

    $settings = $this->settings($classic);
    $design = $this->design($classic, $tpl);
    // What CES elements can't express (list markers, a picture frame, icon centring), commented, in the Custom CSS tab
    if ($this->css) {
      $settings['custom_css'] = trim(($settings['custom_css'] ?? '') . "\n" . implode("\n", $this->css));
    }
    // A button that closes the popup is a CES PRO element action: in Free the × of CES stays, so the popup can always be closed
    if ($closeButtons && empty($this->env['isPro'])) {
      // The buttons keep their "close the popup" action; until CES PRO the × of CES stays, so the popup can be closed
      $this->proOnly(__('Buttons that close the popup (the × closes it in CES Free)', 'popup-by-supsystic'));
    } elseif (($tpl['close_btn'] ?? '') === 'none') {
      $settings['hide_close_btn'] = '1';
    }
    $package['popup'] = [
      'settings' => wp_json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
      'design' => wp_json_encode($design, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    ];
    $package['popup_fields'] = $fields;

    // What a Classic popup has and CES does not take over
    $dest = (string) ($tpl['sub_dest'] ?? '');
    if ($formKind === 'subscribe' && $dest !== '' && $dest !== 'wordpress' && $dest !== 'supsystic') {
      $this->skip(sprintf(__('Sending subscribers to %s: they go to your CES contacts instead', 'popup-by-supsystic'), ucfirst($dest)));
    }
    if (!empty($tpl['sub_create_wp_user'])) {
      $this->skip(__('Creating WordPress users from subscribers', 'popup-by-supsystic'));
    }
    if ($type === 9 && !empty($tpl['enb_login']) && !empty($tpl['enb_reg'])) {
      $this->skip(__('The registration tab: add a CES sign-up form to this popup if you need it', 'popup-by-supsystic'));
    }
    if (!empty($classic['ab_id'])) {
      $this->skip(__('A/B test variant', 'popup-by-supsystic'));
    }
    if (trim((string) ($classic['css'] ?? '')) !== '') {
      $this->skip(__('The look of the Classic template (its CSS): rebuilt with CES elements, colours, fonts and backgrounds', 'popup-by-supsystic'));
    }
    return [
      'name' => (string) ($classic['label'] ?? ''),
      'package' => $package,
      'moved' => array_values(array_unique($this->moved)),
      'skipped' => array_values(array_unique($this->skipped)),
      'pro' => array_values(array_unique($this->pro)),
      'form' => $formKind,
    ];
  }

  /**
   * The parts in the order the Classic template HTML shows them (a title above or under its picture, a form before or
   * after the texts…): the siblings of every column are sorted by where their part's marker stands in the HTML.
   * Elements of no part (the columns of the layout) keep their place.
   */
  protected function inTemplateOrder(array $fields, string $html, int $type): array
  {
    $html = rawurldecode($html);
    $where = function (string $part) use ($html, $type): ?int {
      $markers = [
        'label' => ['[label]'],
        'form' => ['[sub_form_start]', '[if enb_subscribe]'],
        'sm' => ['[sm_html]'],
        'foot' => ['[foot_note]'],
        'media' => ['[video_html]', '[fb_like_widget_html]', '[iframe', '[pdf', '[html_content]'],
      ];
      if (preg_match('/^(txt|btn|img)_(\d)$/', $part, $m)) {
        $markers[$part] = $m[1] === 'txt' ? ['[txt_' . $m[2] . ']'] : ($m[1] === 'btn' ? ['ppsBtn_' . $m[2], '[btn_txt_' . $m[2] . ']'] : ['[bg_img_' . $m[2] . ']']);
        if ($m[1] === 'img' && $this->lay && ($class = $this->lay->classWithImageSlot((int) $m[2])) !== '') {
          $markers[$part][] = $class;
        }
      }
      foreach ($markers[$part] ?? [] as $marker) {
        $at = strpos($html, $marker);
        if ($at !== false) {
          return $at;
        }
      }
      return null;
    };
    // Position of every element: its part's marker; a column made for parts (a band, the social row) stands where
    // its first child does; anything else follows the element before it
    $rows = [];
    foreach ($fields as $i => $f) {
      $rows[$f['fkey']] = ['i' => $i, 'parent' => (string) $f['parent_key'], 'pos' => isset($this->partOf[$f['fkey']]) ? $where($this->partOf[$f['fkey']]) : null];
    }
    foreach (array_reverse(array_keys($rows)) as $key) {
      $pos = $rows[$key]['pos'];
      $parent = $rows[$key]['parent'];
      if ($pos !== null && isset($rows[$parent]) && isset($this->partOf[$parent])) {
        $p = $rows[$parent]['pos'];
        $rows[$parent]['pos'] = $p === null ? $pos : min($p, $pos);
      }
    }
    $groups = [];
    foreach ($rows as $key => $r) {
      $groups[$r['parent']][] = $key;
    }
    foreach ($groups as $keys) {
      $last = -1;
      $sort = [];
      foreach ($keys as $n => $key) {
        $last = $rows[$key]['pos'] ?? $last;
        $sort[$key] = [$last, $n];
      }
      $slots = array_map(static function ($key) use ($fields, $rows) {
        return (int) $fields[$rows[$key]['i']]['order_index'];
      }, $keys);
      sort($slots);
      uasort($sort, static function ($a, $b) {
        return $a <=> $b;
      });
      foreach (array_keys($sort) as $n => $key) {
        $i = $rows[$key]['i'];
        $fields[$i]['order_index'] = (string) $slots[$n];
        $s = json_decode($fields[$i]['settings'], true);
        $s['order_index'] = (string) $slots[$n];
        $fields[$i]['settings'] = wp_json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
      }
    }
    usort($fields, static function ($a, $b) {
      return (int) $a['order_index'] <=> (int) $b['order_index'];
    });
    return $fields;
  }

  /**
   * [google_map_easy id=N] in a Classic text: CES texts keep no scripts, so the map would print its settings as text.
   * Like the CES map template, it becomes an iframe element with the Google map at the map's centre and zoom
   * (keyless embed); the markers stay in Google Maps Easy. Without the plugin or the map the shortcode is left out.
   */
  protected function mapFrames(string $html, string $parent, array &$fields): string
  {
    return (string) preg_replace_callback('/\[google_map_easy(\s[^\]]*)?\]/i', function ($m) use ($parent, &$fields) {
      $a = (array) shortcode_parse_atts(trim($m[1] ?? ''));
      $id = (int) ($a['id'] ?? 0);
      $mod = $id && class_exists('frameGmp') ? frameGmp::_()->getModule('gmap') : null;
      $map = $mod ? $mod->getModel()->getMapById($id) : null;
      $c = is_array($map) ? ($map['params']['map_center'] ?? []) : [];
      if (!is_numeric($c['coord_x'] ?? null) || !is_numeric($c['coord_y'] ?? null)) {
        $this->skip(sprintf(__('Google Maps Easy map #%d: the plugin or the map is not there', 'popup-by-supsystic'), $id));
        return '';
      }
      $zoom = max(1, min(21, (int) ($map['params']['zoom'] ?? 13)));
      $height = (int) ($a['height'] ?? 0) ?: (int) ($map['html_options']['height'] ?? 300);
      $url = add_query_arg(['q' => $c['coord_x'] . ',' . $c['coord_y'], 'z' => $zoom, 'output' => 'embed'], 'https://maps.google.com/maps');
      $fields[] = $this->element('iframe', $parent, ['iframe_url' => esc_url_raw($url), 'iframe_responsive' => '0', 'height_select' => 'manual', 'height' => (string) max(200, min(500, $height)), 'height_unit' => 'px']);
      $this->moved(__('Google Maps Easy map (as a Google map frame)', 'popup-by-supsystic'));
      $this->skip(__('The markers of the Google Maps Easy map: the CES frame shows the map at its centre', 'popup-by-supsystic'));
      return '';
    }, $html);
  }

  /**
   * Social share buttons. Classic shows them only with "Social share" on (enb_sm); the networks come from sm_icons, or
   * from the old enb_sm_* switches in the order of the Classic list (legacy/modules/sm generateHtml). Each one becomes a
   * CES icon element with the Classic look: brand / black / white / custom colours, square / rounded / round box,
   * box and icon size; together in a centred flex row with the Classic spacing. Classic shares the page it is on,
   * a CES icon has a fixed link, so the buttons share the site.
   */
  protected function social(array $tpl, array &$fields, string $parent): void
  {
    if (empty($tpl['enb_sm'])) {
      return;
    }
    $nets = [
      'facebook' => ['fa-facebook-f', '#3b5998', 'https://www.facebook.com/sharer/sharer.php?u={url}'],
      'twitter' => ['fa-x-twitter', '#55acee', 'https://twitter.com/intent/tweet?url={url}'],
      'pinterest' => ['fa-pinterest-p', '#cc2127', 'https://pinterest.com/pin/create/link/?url={url}'],
      'linkedin' => ['fa-linkedin-in', '#3399ff', 'https://www.linkedin.com/sharing/share-offsite/?url={url}'],
      'reddit' => ['fa-reddit-alien', '#cee3f8', 'https://reddit.com/submit?url={url}'],
      'whatsapp' => ['fa-whatsapp', '#43c353', 'https://api.whatsapp.com/send?text={url}'],
      'telegram' => ['fa-telegram', '#229ed9', 'https://t.me/share/url?url={url}'],
      'tumblr' => ['fa-tumblr', '#36465d', 'https://www.tumblr.com/share/link?url={url}'],
      'vkontakte' => ['fa-vk', '#45668e', 'https://vk.com/share.php?url={url}'],
      'viber' => ['fa-viber', '#7360f2', ''],
      'livejournal' => ['', '#3399ff', ''],
    ];
    $list = is_array($tpl['sm_icons'] ?? null) ? array_values($tpl['sm_icons']) : array_keys(array_filter($nets, static function ($k) use ($tpl) {
      return !empty($tpl['enb_sm_' . $k]);
    }, ARRAY_FILTER_USE_KEY));
    $list = array_values(array_filter($list, static function ($k) use ($nets) {
      return isset($nets[$k]);
    }));
    if (!$list) {
      return;
    }
    $style = (string) ($tpl['sm_style_color'] ?? '') ?: 'brand';
    $shape = (string) ($tpl['sm_style_radius'] ?? '') ?: 'rounded';
    $box = isset($tpl['sm_boxsize']) && $tpl['sm_boxsize'] !== '' ? max(16, (int) $tpl['sm_boxsize']) : 30;
    $font = isset($tpl['sm_fontsize']) && $tpl['sm_fontsize'] !== '' ? max(8, (int) $tpl['sm_fontsize']) : 18;
    $row = $this->element('column', $parent, [
      'grid_type' => 'flex',
      'grid_flex_wrap' => 'wrap',
      'grid_justify_content' => 'center',
      'grid_align_items' => 'center',
      'gap' => '8',
      'margin_top' => '10',
      'margin_bottom' => '10',
    ]);
    $fields[] = $row;
    $site = rawurlencode(home_url('/'));
    foreach ($list as $net) {
      [$icon, $brand, $link] = $nets[$net];
      if ($icon === '' || $link === '') {
        $this->skip(sprintf(__('%s share button (no matching CES icon link)', 'popup-by-supsystic'), ucfirst($net)));
        continue;
      }
      if ($style === 'black') {
        [$bg, $fg] = ['#000000', '#ffffff'];
      } elseif ($style === 'white') {
        [$bg, $fg] = ['#ffffff', '#000000'];
      } elseif ($style === 'custom') {
        [$bg, $fg] = [$this->color($tpl['sm_background_color'] ?? '') ?: '#ffffff', $this->color($tpl['sm_icon_color'] ?? '') ?: '#000000'];
      } else {
        [$bg, $fg] = [$brand, '#ffffff'];
      }
      $o = [
        'class' => 'ppsgen-cpi-sm',
        'icon_class' => 'ppsgen-fa-brands ' . $icon,
        'icon_url' => str_replace('{url}', $site, $link),
        'icon_title' => ucfirst($net),
        'icon_target' => '_blank',
        'icon_rel' => 'nofollow noopener',
        'width_select' => 'manual',
        'width' => (string) $box,
        'width_unit' => 'px',
        'height_select' => 'manual',
        'height' => (string) $box,
        'height_unit' => 'px',
        'font_size' => (string) $font,
        'font_size_unit' => 'px',
        'font_color' => $fg,
        'link_color' => $fg,
        'link_hover_color' => $fg,
        'background' => $bg,
        'border_radius' => $shape === 'square' ? '0' : ($shape === 'circle' ? '50' : '10'),
        'border_radius_unit' => $shape === 'square' ? 'px' : 'percent',
      ];
      if ($style === 'custom' && (int) ($tpl['sm_border_width'] ?? 0) > 0 && ($tpl['sm_border_type'] ?? 'none') !== 'none') {
        $o += ['border' => (string) (int) $tpl['sm_border_width'], 'border_style' => (string) $tpl['sm_border_type'], 'border_color' => $this->color($tpl['sm_border_color'] ?? '') ?: '#ffffff'];
      }
      $fields[] = $this->element('icon', $row['fkey'], $o);
      $this->moved(sprintf(__('%s share button', 'popup-by-supsystic'), ucfirst($net)));
    }
    // CES icons have no alignment setting: the glyph is centred in its box like the Classic buttons
    $this->css['sm'] = "/* Classic social buttons: the icon centred in its box */\n.ppsgenPopup-{{ID}} .ppsgen-cpi-sm{display:flex;align-items:center;justify-content:center;line-height:1;}\n.ppsgenPopup-{{ID}} .ppsgen-cpi-sm a{display:flex;align-items:center;justify-content:center;width:100%;height:100%;text-decoration:none;}";
  }

  /**
   * The Classic list style ("bullets": lists_green, tick, …) is a picture marker on every list item of the popup
   * (legacy popup view _generateBulletsCss). CES has no list style setting: the same rule goes to the popup Custom CSS,
   * with the picture in the Media Library.
   */
  protected function bullets(array $tpl): void
  {
    $key = (string) ($tpl['bullets'] ?? '');
    $all = [
      'classy_blue' => ['classy_blue.png', 'padding-left:30px;line-height:100%;margin-bottom:10px;min-height:18px;'],
      'circle_green' => ['circle_green.png', 'padding-left:30px;min-height:18px;'],
      'lists_green' => ['lists_green.png', 'padding-left:30px;margin-bottom:10px;min-height:25px;'],
      'tick' => ['tick.png', 'padding-left:30px;line-height:100%;margin-bottom:10px;min-height:18px;'],
      'tick_blue' => ['tick_blue.png', 'padding-left:30px;line-height:100%;margin-bottom:10px;min-height:18px;'],
      'ticks' => ['ticks.png', 'padding-left:30px;line-height:100%;margin-bottom:10px;min-height:18px;'],
      'pop_icon' => ['pop_icon.jpg', 'padding-left:30px;line-height:100%;background-position:left center;margin-bottom:15px;'],
      'circle_big_new' => ['circle_big_new.png', 'padding-left:40px;line-height:30px;background-position:left center;margin-bottom:5px;'],
    ];
    if (!isset($all[$key]) || !$this->hasLists) {
      return;
    }
    $url = $this->asset(plugins_url('popup-by-supsystic/public/assets/classic/img/bullets/' . $all[$key][0]));
    $rtl = is_rtl() ? 'padding-left:0;padding-right:30px;background-position:top right;' : '';
    $this->css['bullets'] = "/* Classic list style \"{$key}\": a picture marker on the list items */\n.ppsgenPopup-{{ID}} ul li{list-style:none;background-image:url(\"" . esc_url_raw($url) . "\");background-repeat:no-repeat;" . $all[$key][1] . $rtl . "}";
    $this->moved(__('List style', 'popup-by-supsystic'));
  }

  /* ------------------------------------------------------------------ forms */

  /** A CES form from the FREE package of its kind, with the Classic texts */
  protected function buildForm(string $kind, array $classic, array $tpl): ?array
  {
    $base = $this->proto['forms'][$kind] ?? [];
    if (empty($base['form'])) {
      $this->skip(__('The form (its CES template is missing)', 'popup-by-supsystic'));
      return null;
    }
    $formSettings = json_decode((string) $base['form']['settings'], true) ?: [];
    $out = [];
    $wantName = $kind === 'subscribe' && (!empty($tpl['enb_sub_name']) || !empty($tpl['sub_fields']['name']['enb']));
    foreach ($base['form_fields'] ?? [] as $field) {
      $s = json_decode((string) $field['settings'], true) ?: [];
      $ft = (string) ($s['field_type'] ?? '');
      // The popup shows its own title and texts
      if (in_array($ft, ['title', 'description'], true)) {
        continue;
      }
      if ($ft === 'submit') {
        if ($wantName) {
          $name = $this->nameField();
          $nameLabel = trim(wp_strip_all_tags((string) ($tpl['sub_fields']['name']['label'] ?? '')));
          if ($nameLabel !== '') {
            $name['placeholder'] = $nameLabel;
          }
          $name['required'] = !empty($tpl['sub_fields']['name']['mandatory']) ? '1' : '0';
          // Where Classic shows the name: before the email when its field list says so
          $keys = array_keys((array) ($tpl['sub_fields'] ?? []));
          $nameFirst = array_search('name', $keys, true) !== false && array_search('email', $keys, true) !== false
            && array_search('name', $keys, true) < array_search('email', $keys, true);
          $emailAt = null;
          foreach ($out as $k => $o) {
            if (($o['field_type'] ?? '') === 'email') {
              $emailAt = $k;
            }
          }
          if ($nameFirst && $emailAt !== null) {
            array_splice($out, $emailAt, 0, [$name]);
          } else {
            $out[] = $name;
          }
        }
        $label = (string) ($kind === 'subscribe' ? ($tpl['sub_btn_label'] ?? '') : ($kind === 'login' ? ($tpl['login_btn_label'] ?? '') : ($tpl['reg_btn_label'] ?? '')));
        if (trim($label) !== '') {
          $s['submit_text'] = wp_strip_all_tags($label);
        }
      }
      if ($ft === 'email' && $kind === 'subscribe') {
        $label = (string) ($tpl['sub_fields']['email']['label'] ?? '');
        if ($label !== '') {
          $s['placeholder'] = wp_strip_all_tags($label);
        }
      }
      $out[] = $s;
    }
    // Extra fields of a Classic subscribe form (phone, city…) are not CES contact fields yet: named in the report
    $extra = [];
    foreach ((array) ($tpl['sub_fields'] ?? []) as $key => $f) {
      if ($kind === 'subscribe' && !in_array($key, ['email', 'name'], true) && !empty($f['enb'])) {
        $extra[] = wp_strip_all_tags((string) ($f['label'] ?? $key));
      }
    }
    if ($extra) {
      $this->skip(sprintf(__('Extra form fields (%s): add them to the CES form', 'popup-by-supsystic'), implode(', ', $extra)));
    }
    $out = $this->lineFields($out);
    foreach ($out as $i => $s) {
      $out[$i] = $this->formField($s, $i + 1);
    }
    if ($kind === 'subscribe') {
      if (!empty($tpl['sub_txt_success'])) {
        $formSettings['html_success_msg'] = '<p style="text-align:center;">' . wp_kses_post((string) $tpl['sub_txt_success']) . '</p>';
      }
      if (!empty($tpl['sub_redirect_url'])) {
        $formSettings['redirect_link'] = esc_url_raw((string) $tpl['sub_redirect_url']);
      }
      // Classic asked subscribers to confirm their email unless that was switched off
      $formSettings['contact_email_confirmation'] = empty($tpl['sub_ignore_confirm']) ? '1' : '0';
      if (!empty($this->env['tagId'])) {
        $formSettings['specific_tags'] = [(string) (int) $this->env['tagId']];
      }
      $this->moved(__('Subscribe form (new subscribers become CES contacts)', 'popup-by-supsystic'));
    } else {
      $redirect = (string) ($kind === 'login' ? ($tpl['login_redirect_url'] ?? '') : ($tpl['reg_redirect_url'] ?? ''));
      if ($redirect !== '') {
        $formSettings['redirect_link'] = esc_url_raw($redirect);
      }
      $this->moved($kind === 'login' ? __('Login form', 'popup-by-supsystic') : __('Registration form', 'popup-by-supsystic'));
    }
    return [
      'form' => [
        'form_type' => (string) ($base['form']['form_type'] ?? 'create_contact'),
        'settings' => wp_json_encode($formSettings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        'design' => $this->formDesign((string) ($base['form']['design'] ?? '{}'), $tpl),
      ],
      'form_fields' => $out,
      'contact_fields' => $base['contact_fields'] ?? [],
    ];
  }

  /**
   * The form fields on the 12-column grid as the Classic template sets them: inputs and the submit button in one line
   * when the template puts them so (input widths of a third or a half, a narrow submit button, a bar), else one under
   * another. Other fields (the captcha) go below, full width.
   */
  protected function lineFields(array $fields): array
  {
    [$per, $submit, $floatLine] = $this->lay ? $this->lay->formLine() : [1, 0, false];
    $inputCount = count(array_filter($fields, static function ($s) {
      return in_array((string) ($s['field_type'] ?? ''), ['email', 'text'], true);
    }));
    // A narrow submit under full-width fields stays under them (Innovation, Pink, …): fields that share the line
    // themselves, one floated field with a floated submit, or a bar put the form in one line
    if (!$this->bar && $per <= 1 && !($floatLine && $inputCount === 1)) {
      return $fields;
    }
    $inputs = [];
    $button = null;
    $rest = [];
    foreach ($fields as $s) {
      $ft = (string) ($s['field_type'] ?? '');
      if ($ft === 'submit') {
        $button = $s;
      } elseif (in_array($ft, ['email', 'text'], true)) {
        $inputs[] = $s;
      } else {
        $rest[] = $s;
      }
    }
    if (!$inputs || $button === null) {
      return $fields;
    }
    $n = count($inputs);
    $sub = $submit > 0 && $submit <= 6 ? max(4, $submit) : max(3, intdiv(12, $n + 1));
    $each = max(2, intdiv(12 - $sub, $n));
    $sub = max(2, 12 - $each * $n);
    foreach ($inputs as $i => $s) {
      $inputs[$i]['col_pc'] = $inputs[$i]['col_tab'] = (string) $each;
      $inputs[$i]['col_mob'] = '12';
    }
    $button['col_pc'] = $button['col_tab'] = (string) $sub;
    $button['col_mob'] = '12';
    $this->moved(__('Form fields in one line', 'popup-by-supsystic'));
    return array_merge($inputs, [$button], $rest);
  }

  /** The form's submit button in the colour the Classic template gives it (its slot), with readable text */
  protected function formDesign(string $json, array $tpl): string
  {
    $design = json_decode($json, true);
    if (is_array($design)) {
      // As in the CES templates: the form is part of the popup (no card of its own), full width in a column or a bar
      $design['form_width_select'] = 'manual';
      $design['form_width'] = '100';
      $design['form_width_unit'] = 'percent';
      $design['form_max_width_select'] = 'manual';
      $design['form_max_width'] = $this->bar || $this->split ? '100' : '480';
      $design['form_max_width_unit'] = $this->bar || $this->split ? 'percent' : 'px';
      $design['form_background'] = 'rgba(255,255,255,0)';
      $design['form_box_shadow_color'] = 'rgba(255,255,255,0)';
      $design['form_padding'] = ['top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0'];
      $design['form_margin'] = ['top' => '6', 'top_unit' => 'px', 'right' => '0', 'right_unit' => 'px', 'bottom' => '6', 'bottom_unit' => 'px', 'left' => '0', 'left_unit' => 'px'];
      $json = (string) wp_json_encode($design, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    $color = $this->slotColor($tpl, $this->slotFor('submit'), true);
    if (!is_array($design) || $color === '') {
      return $json;
    }
    $design['submit_background'] = $color;
    $design['submit_background_hover'] = $color;
    $lum = $this->luminance($color);
    $design['submit_font_color'] = $lum !== null && $lum > 0.6 ? '#222222' : '#ffffff';
    $this->moved(__('Submit button colour', 'popup-by-supsystic'));
    return (string) wp_json_encode($design, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  }

  /** The first-name field of the sign-up package (a standard CRM field) */
  protected function nameField(): array
  {
    foreach ($this->proto['forms']['signup']['form_fields'] ?? [] as $field) {
      $s = json_decode((string) $field['settings'], true) ?: [];
      if (($s['field_slug'] ?? '') === 'first_name') {
        $s['placeholder'] = __('Your name', 'popup-by-supsystic');
        $s['required'] = '0';
        $s['col_pc'] = $s['col_tab'] = $s['col_mob'] = '12';
        return $s;
      }
    }
    return ['field_type' => 'text', 'field_slug' => 'first_name', 'placeholder' => __('Your name', 'popup-by-supsystic'), 'hide_label' => '1'];
  }

  protected function formField(array $s, int $order): array
  {
    $key = $this->key();
    $s['field_key'] = $key;
    $s['order_index'] = (string) $order;
    return [
      'fkey' => $key,
      'settings' => wp_json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
      'options' => '[]',
      'order_index' => (string) $order,
    ];
  }
}
