<?php

if (!defined('ABSPATH')) {
  exit();
}

require_once __DIR__ . '/native-css.php';

/**
 * The look of "Migrate to CES Design" (native-converter.php): the popup's Classic render (render.php: the template HTML
 * and CSS with every placeholder, [if] block and Twig resolved, Classic PRO's fonts included) read through a small CSS
 * cascade (native-css.php) and rebuilt as CES builder elements that look the same:
 *  - the boxes of the template (inner panels, side-by-side columns, coloured bands) → CES columns, laid out on the
 *    12-column grid as Classic laid them out (floats / table cells / inline blocks side by side, auto-width cells as a
 *    flex row);
 *  - the label → a Title (a Text element when it carries inline HTML), the texts and the foot note → Text elements with
 *    their HTML as written (bold, italic, colours, links, lists), pictures → Text elements with the <img>, buttons →
 *    Button elements, the form → the CES form, social buttons → Icon elements, video / iframe → Iframe elements;
 *  - values CES has a setting for go to the settings (fonts, sizes, colours, spacing, borders, radius, background colour,
 *    text shadow, popup width, close button); the rest goes to the popup's Custom CSS, one commented rule per element
 *    class (ppsgen-cl-*), scoped to this popup: gradients and background pictures, box shadows, line height, letter
 *    spacing, the template's rules for the lists / links / paragraphs inside a text, positioned badges, the Classic
 *    close button picture. The form's inputs and button get the form design + the form's Custom CSS the same way.
 * CSS never draws content: every text, picture and button stays an element the user edits in the builder.
 * Returns null when the render cannot be read (the 2.2.x rebuild stays).
 */
class ClassicLayoutNativeLookPpsgen
{
  /** Style keys of a CES element reset before the Classic values are written (the prototypes carry demo values) */
  const RESET = [
    'padding_top' => '0', 'padding_right' => '0', 'padding_bottom' => '0', 'padding_left' => '0',
    'padding_top_unit' => 'px', 'padding_right_unit' => 'px', 'padding_bottom_unit' => 'px', 'padding_left_unit' => 'px',
    'margin_top' => '0', 'margin_right' => '0', 'margin_bottom' => '0', 'margin_left' => '0',
    'margin_top_unit' => 'px', 'margin_right_unit' => 'px', 'margin_bottom_unit' => 'px', 'margin_left_unit' => 'px',
    'title_text_align' => '', 'width_select' => 'auto', 'width' => '100', 'width_unit' => 'percent',
    'max_width_select' => 'auto', 'max_width' => '100', 'max_width_unit' => 'percent',
    'height_select' => 'auto', 'height' => '100', 'height_unit' => 'percent',
    'max_height_select' => 'auto', 'max_height' => '100', 'max_height_unit' => 'percent',
    'border' => '0', 'border_unit' => 'px', 'border_style' => 'solid', 'border_color' => '',
    'border_radius' => '0', 'border_radius_unit' => 'px', 'overflow' => '', 'overflow_x' => '', 'overflow_y' => '',
    'background' => '', 'background_hover' => '',
    'box_shadow_top' => '0', 'box_shadow_right' => '0', 'box_shadow_bottom' => '0', 'box_shadow_left' => '0', 'box_shadow_color' => '',
    'text_shadow_top' => '0', 'text_shadow_right' => '0', 'text_shadow_left' => '0', 'text_shadow_color' => '',
    'font_family' => '', 'font_size' => '', 'font_size_unit' => 'px', 'font_color' => '', 'font_color_hover' => '', 'font_style' => '', 'font_weight' => '',
    'link_color' => '', 'link_hover_color' => '',
    'grid_type' => '', 'grid_flex_direction' => '', 'grid_flex_wrap' => '', 'grid_align_content' => '', 'grid_justify_content' => '',
    'grid_align_items' => '', 'grid_justify_items' => '', 'gap' => '0', 'gap_unit' => 'px',
    'show_mob' => '1', 'show_tab' => '1', 'show_pc' => '1', 'class' => '', 'id' => '',
  ];
  /** Classes of the Classic parts */
  const PARTS = [
    'label' => '/^(ppsPopupLabel)$/',
    'text' => '/^(ppsPopupTxt)$/',
    'foot' => '/^(ppsFootNote)$/',
    'form' => '/^(ppsSubscribeShell)$/',
    'social' => '/^(ppsSm|ppsSmLinksShell|ppsSmShell)$/',
    'button' => '/^(ppsBtn)$/',
    'media' => '/^(ppsPopupVideo|ppsMainFrame|fb-page|fb-like|ppsPopupFb\w*|ppsPdf\w*)$/',
  ];

  /** @var ClassicLayoutNativeConverterPpsgen */
  protected $cv;
  /** @var ClassicLayoutNativeCssPpsgen */
  protected $css;
  /** @var DOMXPath */
  protected $xp;
  /** @var DOMElement */
  protected $shell;
  protected $classic = [];
  protected $tpl = [];
  protected $type = 1;
  /** @var array CES element rows */
  protected $fields = [];
  /** @var array Custom CSS rules of the popup: [comment, selector, declarations] */
  protected $rules = [];
  /** @var array Custom CSS of the form */
  protected $formRules = [];
  /** @var array class name => count */
  protected $names = [];
  /** @var array node path of a Classic element => CES key (DOM wrappers are not kept: their object ids get reused) */
  protected $keyOf = [];
  /** @var array CES key => content width in px */
  protected $widthOf = [];
  /** @var array CES key => list of pseudo elements used (before / after) */
  protected $pseudoUsed = [];
  protected $order = 0;
  /** @var ?DOMElement the Classic subscribe / login form (for the form design) */
  protected $formEl = null;
  protected $formShell = null;
  /** @var int the shell's content width in px */
  protected $shellW = 0;
  protected $shellPad = [0, 0, 0, 0];
  protected $fontLinks = [];
  protected $keyframes = [];
  protected $popupFont = [];
  protected $usedForm = false;
  protected $usedSocial = false;
  protected $assetsCss = '';
  /** @var string the converter's form placeholder ('1') when the 2.2.x package has a form */
  protected $formSlot = '';
  protected $formKind = '';
  protected $cfFormId = 0;

  public function __construct(ClassicLayoutNativeConverterPpsgen $cv)
  {
    $this->cv = $cv;
  }

  /** The order index of the last element made (the converter goes on from it) */
  public function lastOrder(): int
  {
    return $this->order;
  }

  // ---- entry -----------------------------------------------------------------------------------------------------------

  /**
   * @param array $classic the Classic popup (classicPopup())
   * @param array $out the 2.2.x result (convert()): its package carries the CES form(s) and the settings
   * @return array|null the result with the rebuilt elements, design and Custom CSS
   */
  public function build(array $classic, array $out): ?array
  {
    if (!class_exists('DOMDocument') || !class_exists('FramePpsgen')) {
      return null;
    }
    $frame = FramePpsgen::getInstance();
    $popupModule = $frame ? $frame->getModule('popup') : null;
    $layout = $popupModule && method_exists($popupModule, 'classicLayout') ? $popupModule->classicLayout() : null;
    if (!$layout || !method_exists($layout, 'renderer')) {
      return null;
    }
    $this->classic = $classic;
    $this->tpl = is_array($classic['params']['tpl'] ?? null) ? $classic['params']['tpl'] : [];
    $this->type = (int) ($classic['type_id'] ?? 1);
    $cp = $classic;
    $cp['view_id'] = (int) ($classic['id'] ?? 0) . '_cesn';
    $rendered = (string) $layout->renderer()->generateHtml($cp, false);
    if (!preg_match('#^<style type="text/css">(.*?)</style>(.*)$#s', $rendered, $m)) {
      return null;
    }
    $assets = PPSGEN_PLUGIN_URL . 'public/assets/classic/';
    $base = (string) @file_get_contents(PPSGEN_PLUGIN_DIR . 'public/assets/classic/css/classic.popup.css');
    $base = str_replace(["url('../", 'url("../', 'url(../'], ["url('" . $assets, 'url("' . $assets, 'url(' . $assets], $base);
    $this->css = new ClassicLayoutNativeCssPpsgen($base . "\n" . $m[1]);
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><html><body>' . $m[2] . '</body></html>');
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $this->xp = new DOMXPath($doc);
    $shell = $this->xp->query('//*[@id="ppsPopupShell_' . $cp['view_id'] . '"]')->item(0);
    if (!$shell instanceof DOMElement) {
      return null;
    }
    $this->shell = $shell;
    foreach ($this->xp->query('//link[@href]') as $link) {
      $this->fontLinks[] = (string) $link->getAttribute('href');
    }
    $this->formSlot = !empty($out['package']['form']) ? '1' : '';
    $this->formKind = (string) ($out['form'] ?? '');
    foreach ($out['package']['popup_fields'] ?? [] as $f) {
      $fs = json_decode((string) ($f['settings'] ?? '{}'), true);
      if (($f['type'] ?? '') === 'form' && is_array($fs) && !in_array((string) ($fs['form_id'] ?? ''), ['1', '2'], true)) {
        $this->cfFormId = (int) $fs['form_id'];
      }
    }

    $design = json_decode((string) ($out['package']['popup']['design'] ?? '{}'), true);
    $design = is_array($design) ? $design : [];
    $design = $this->popupBox($design);
    $top = $this->column('', 'frame', $this->shellW, [], ['col_pc' => '12', 'col_tab' => '12', 'col_mob' => '12', 'grid_align_content' => 'start', 'grid_align_items' => 'start']);
    // A captcha field of the CES form package only where the Classic form had one
    if (empty($this->tpl['enb_captcha'])) {
      $noCaptcha = static function (array $rows): array {
        return array_values(array_filter($rows, static function ($f) {
          $fs = json_decode((string) ($f['settings'] ?? '{}'), true);
          return !is_array($fs) || ($fs['field_type'] ?? '') !== 'captcha';
        }));
      };
      if (!empty($out['package']['form_fields'])) {
        $out['package']['form_fields'] = $noCaptcha($out['package']['form_fields']);
      }
      if (is_array($this->cv->extraForm) && !empty($this->cv->extraForm['form_fields'])) {
        $this->cv->extraForm['form_fields'] = $noCaptcha($this->cv->extraForm['form_fields']);
      }
    }
    $this->keyOf[self::nid($shell)] = $top;
    $this->children($shell, $top, $this->shellW, $shell);
    $this->closeButton($design);
    if (!$this->usedForm && $this->formSlot !== '') {
      // The template had no place for the form (a type without a form block): under the content
      $this->formElement($top, null, $this->shellW, ['col_pc' => '12', 'col_tab' => '12', 'col_mob' => '12'], []);
    }
    $out['package']['popup_fields'] = $this->fields;
    $out['package']['popup']['design'] = (string) wp_json_encode($design, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $settings = json_decode((string) ($out['package']['popup']['settings'] ?? '{}'), true);
    $settings = is_array($settings) ? $settings : [];
    $settings['custom_css'] = $this->customCss($this->rules, 'popup');
    if ($this->hideClose) {
      $settings['hide_close_btn'] = '1';
    }
    $out['package']['popup']['settings'] = (string) wp_json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!empty($out['package']['form']) && $this->formEl) {
      $out['package']['form'] = $this->formLook($out['package']['form'], $this->formEl, $this->formShell);
      $out['package']['form_fields'] = $this->formSpans((array) ($out['package']['form_fields'] ?? []), $this->formEl);
    }
    if ($this->extraPlaced && $this->secondFormEl && is_array($this->cv->extraForm) && !empty($this->cv->extraForm['form'])) {
      $this->cv->extraForm['form'] = $this->formLook($this->cv->extraForm['form'], $this->secondFormEl, $this->formShell);
      $this->cv->extraForm['form_fields'] = $this->formSpans((array) ($this->cv->extraForm['form_fields'] ?? []), $this->secondFormEl);
    }
    return $out;
  }

  // ---- helpers ----------------------------------------------------------------------------------------------------------

  protected function px($v, float $basis = 0.0, float $em = 16.0): ?float
  {
    return ClassicLayoutNativeCssPpsgen::toPx((string) $v, $em, $basis);
  }

  protected static function n(float $v): string
  {
    return ClassicLayoutNativeCssPpsgen::num($v);
  }

  /** Computed value of a property of an element ('' when the template does not set it) */
  protected function cv(DOMElement $el, string $prop): string
  {
    $c = $this->css->computed($el);
    return isset($c[$prop]) ? trim((string) $c[$prop]) : '';
  }

  protected function fontPx(DOMElement $el): float
  {
    $v = $this->cv($el, 'font-size');
    return $v !== '' ? (float) $v : 16.0;
  }

  /** A box value (margin / padding / border width) in px */
  protected function boxPx(DOMElement $el, string $prop, float $basis): float
  {
    $v = $this->cv($el, $prop);
    if ($v === '' || $v === 'auto') {
      return 0.0;
    }
    if (strpos($prop, 'border') === 0 && substr($prop, -6) === '-width') {
      $side = substr($prop, 7, -6);
      $style = strtolower($this->cv($el, 'border-' . $side . '-style'));
      if ($style === '' || $style === 'none' || $style === 'hidden') {
        return 0.0;
      }
      $named = ['thin' => 1, 'medium' => 3, 'thick' => 5];
      if (isset($named[strtolower($v)])) {
        return (float) $named[strtolower($v)];
      }
    }
    $px = $this->px($v, $basis, $this->fontPx($el));
    return $px === null ? 0.0 : $px;
  }

  protected function box(DOMElement $el, string $what, float $basis): array
  {
    $out = [];
    foreach (['top', 'right', 'bottom', 'left'] as $side) {
      $prop = $what === 'border' ? 'border-' . $side . '-width' : $what . '-' . $side;
      $out[] = $this->boxPx($el, $prop, $basis);
    }
    return $out;
  }

  public static function classes(DOMElement $el): array
  {
    return ClassicLayoutNativeCssPpsgen::classes($el);
  }

  /** A stable id of a DOM node */
  protected static function nid(DOMNode $n): string
  {
    return (string) $n->getNodePath();
  }

  protected function hasClass(DOMElement $el, string $re): bool
  {
    foreach (self::classes($el) as $c) {
      if (preg_match($re, $c)) {
        return true;
      }
    }
    return false;
  }

  /** A unique CSS class for the element made from a Classic part */
  protected function name(string $base): string
  {
    $base = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $base));
    $base = trim($base, '-') ?: 'part';
    $this->names[$base] = ($this->names[$base] ?? 0) + 1;
    return 'ppsgen-cl-' . $base . ($this->names[$base] > 1 ? '-' . $this->names[$base] : '');
  }

  protected function sel(string $class, string $tail = ''): string
  {
    return '.ppsgenPopup.ppsgenPopup-{{ID}} .ppsgen-popup-field.' . $class . $tail;
  }

  protected function addRule(string $selector, array $decls, string $comment = ''): void
  {
    $decls = array_filter($decls, static function ($v) {
      return $v !== null && $v !== '';
    });
    if ($decls) {
      $this->rules[] = [$comment, $selector, $decls];
    }
  }

  /** The visible elements a node holds (not hidden by the template, not scripts or preloads) */
  protected function hidden(DOMElement $el): bool
  {
    $tag = strtolower($el->tagName);
    if (in_array($tag, ['script', 'style', 'link', 'meta', 'noscript', 'template'], true)) {
      return true;
    }
    if ($tag === 'input' && strtolower((string) $el->getAttribute('type')) === 'hidden') {
      return true;
    }
    if ($this->hasClass($el, '/^(ppsPopupPreloadImg|ppsSubMsg|ppsLoginMsg|ppsRegMsg|ppsPopupClose_none)/')) {
      return true;
    }
    $own = $this->css->own($el);
    if (strtolower((string) ($own['display'] ?? '')) === 'none' && $el !== $this->shell) {
      return true;
    }
    if (strtolower((string) ($own['visibility'] ?? '')) === 'hidden') {
      return true;
    }
    return false;
  }

  /** Which Classic part an element is */
  protected function partOf(DOMElement $el): string
  {
    $tag = strtolower($el->tagName);
    foreach (self::classes($el) as $c) {
      if ($c === 'ppsPopupClose' && !$this->hasClass($el, '/^ppsPopupLabel$/') && !$this->hasClass($el, '/^ppsBtn/')) {
        return 'close';
      }
      foreach (self::PARTS as $part => $re) {
        if (preg_match($re, $c)) {
          return $part;
        }
      }
    }
    if ($tag === 'form') {
      return 'form';
    }
    if (in_array($tag, ['iframe', 'video', 'object', 'embed'], true)) {
      return 'media';
    }
    if ($tag === 'img') {
      return 'picture';
    }
    return '';
  }

  /** The element holds a Classic part (a container, not a text) */
  protected function holdsParts(DOMElement $el): bool
  {
    foreach ($el->getElementsByTagName('*') as $d) {
      if (!$d instanceof DOMElement || $this->hidden($d)) {
        continue;
      }
      $p = $this->partOf($d);
      if ($p !== '' && $p !== 'picture' && $p !== 'close') {
        return true;
      }
    }
    return false;
  }

  /** Visible text or pictures inside */
  protected function hasContent(DOMElement $el): bool
  {
    if (trim(str_replace("\xC2\xA0", ' ', $el->textContent)) !== '') {
      return true;
    }
    foreach (['img', 'iframe', 'video', 'svg', 'input', 'select', 'textarea', 'button', 'hr'] as $t) {
      if ($el->getElementsByTagName($t)->length) {
        return true;
      }
    }
    return false;
  }

  /** The element paints something itself: background colour / picture / gradient, border, shadow */
  protected function decorated(DOMElement $el): bool
  {
    $c = $this->css->computed($el);
    $bg = strtolower(trim((string) ($c['background-color'] ?? '')));
    if ($bg !== '' && $bg !== 'transparent' && !preg_match('/^rgba\([^)]*,\s*0(\.0+)?\s*\)$/', $bg)) {
      return true;
    }
    if (($c['background-image'] ?? 'none') !== 'none' && trim((string) ($c['background-image'] ?? '')) !== '') {
      return true;
    }
    if (array_sum($this->box($el, 'border', 0)) > 0) {
      return true;
    }
    $sh = strtolower(trim((string) ($c['box-shadow'] ?? '')));
    return $sh !== '' && $sh !== 'none';
  }

  /** A tpl picture slot value (bg_img_N) */
  protected function slotPicture(string $url): bool
  {
    $plain = (string) preg_replace(['#^https?:#i', '/[?#].*$/'], '', trim($url));
    for ($i = 0; $i < 10; $i++) {
      $v = (string) ($this->tpl['bg_img_' . $i] ?? '');
      if ($v !== '' && (string) preg_replace(['#^https?:#i', '/[?#].*$/'], '', trim($v)) === $plain) {
        return true;
      }
    }
    return false;
  }

  protected static function urlOf(string $bgImage): string
  {
    return preg_match('/url\(\s*["\']?([^"\')]+)["\']?\s*\)/i', $bgImage, $m) ? trim($m[1]) : '';
  }

  /** A Media Library copy of a plugin picture (the converter's asset copy) */
  protected function asset(string $url): string
  {
    if ($url === '' || strpos($url, 'data:') === 0) {
      return $url;
    }
    return (string) $this->cv->copyAsset($url);
  }

  /** CSS url() values with the plugin pictures moved to the Media Library */
  protected function assetUrls(string $value): string
  {
    return (string) preg_replace_callback('/url\(\s*(["\']?)([^"\')]+)\1\s*\)/i', function ($m) {
      return 'url("' . esc_url_raw($this->asset(trim($m[2]))) . '")';
    }, $value);
  }

  // ---- popup box -------------------------------------------------------------------------------------------------------

  /** The popup box: the shell's width, background, frame, padding, shadow; text defaults for the popup */
  protected function popupBox(array $d): array
  {
    $sh = $this->shell;
    $tplW = (string) ($this->tpl['width'] ?? '');
    $pct = in_array((string) ($this->tpl['width_measure'] ?? 'px'), ['%', 'percent'], true);
    $wDecl = $this->cv($sh, 'width');
    $screen = 1440.0;
    $outer = 0.0;
    if (preg_match('/^([\d.]+)%$/', $wDecl, $m)) {
      $pct = true;
      $tplW = $m[1];
    }
    if ($pct) {
      $outer = $screen * (float) ($tplW !== '' ? $tplW : 100) / 100;
    } else {
      $outer = (float) ($this->px($wDecl, $screen) ?? (is_numeric($tplW) ? (float) $tplW : 600));
    }
    $pad = $this->box($sh, 'padding', $outer);
    $bor = $this->box($sh, 'border', $outer);
    // A shell without border-box sizing: its width is its content, the padding comes on top
    if (strtolower((string) ($this->css->own($sh)['box-sizing'] ?? 'content-box')) !== 'border-box') {
      $outer += $pad[1] + $pad[3] + $bor[1] + $bor[3];
    }
    $this->shellPad = $pad;
    $decorated = $this->decorated($sh);
    $this->shellW = max(100, (int) round($outer - $pad[1] - $pad[3] - $bor[1] - $bor[3]));
    // A box inside wider than the shell (a 100% wide panel with its own padding on top): the popup is as wide as it
    if (!$decorated) {
      $widest = $this->widestChild($sh, (float) $this->shellW);
      if ($widest > $this->shellW + 1) {
        $outer += $widest - $this->shellW;
        $this->shellPad[1] = max(0, $this->shellPad[1] - ($widest - $this->shellW));
        $this->shellW = (int) round($widest);
      }
    }
    // The CES popup box: the shell's padding box when the shell paints itself, else its content box
    if ($pct) {
      $d['popup_width_select'] = 'manual';
      $d['popup_width'] = $tplW !== '' ? (string) (float) $tplW : '100';
      $d['popup_width_unit'] = 'percent';
    } else {
      $d['popup_width_select'] = 'manual';
      $d['popup_width'] = (string) $this->shellW;
      $d['popup_width_unit'] = 'px';
    }
    $d['popup_max_width_select'] = 'manual';
    $d['popup_max_width'] = '100';
    $d['popup_max_width_unit'] = 'percent';
    $this->compact = !$pct && $this->shellW <= 520;
    // The shell's padding stays the popup's (see-through where the shell paints nothing): the box stands where Classic
    // put it, a template with more room on one side (a badge sticking out) is centred the same
    $d['popup_padding'] = ['top' => self::n($pad[0]), 'right' => self::n($this->shellPad[1]), 'bottom' => self::n($pad[2]), 'left' => self::n($pad[3])];
    $c = $this->css->computed($sh);
    $bgc = strtolower(trim((string) ($c['background-color'] ?? '')));
    $d['popup_bg_type'] = 'color';
    $d['popup_background'] = $bgc !== '' && $bgc !== 'transparent' ? (string) $c['background-color'] : 'rgba(0,0,0,0)';
    $img = trim((string) ($c['background-image'] ?? 'none'));
    if ($img !== '' && $img !== 'none') {
      $url = self::urlOf($img);
      if ($url !== '' && strpos($img, 'gradient') === false && strpos($img, ',') === false) {
        $d['popup_bg_type'] = 'image';
        $d['popup_bg_image'] = $this->asset($url);
        $d['popup_bg_size'] = $this->bgSize((string) ($c['background-size'] ?? 'auto'));
        $d['popup_bg_repeat'] = (string) ($c['background-repeat'] ?? 'repeat');
        $d['popup_bg_position'] = (string) ($c['background-position'] ?? '0% 0%');
        $d['popup_bg_opacity'] = '100';
        $d['popup_bg_img_color'] = 'rgba(255,255,255,0)';
      } else {
        $this->addRule('.ppsgenPopup.ppsgenPopup-{{ID}}', ['background-image' => $this->assetUrls($img), 'background-size' => $c['background-size'] ?? '', 'background-position' => $c['background-position'] ?? '', 'background-repeat' => $c['background-repeat'] ?? ''], 'Classic popup background (gradient)');
      }
    }
    // Frame
    $border = $this->borderSettings($sh, $outer);
    $d['popup_border'] = $border['border'];
    $d['popup_border_unit'] = 'px';
    $d['popup_border_style'] = $border['border_style'];
    $d['popup_border_color'] = $border['border_color'] !== '' ? $border['border_color'] : '#dddddd';
    if ($border['css']) {
      $this->addRule('.ppsgenPopup.ppsgenPopup-{{ID}}', $border['css'], 'Classic popup frame');
    }
    $radius = $this->radius($sh, $outer);
    $d['popup_border_radius'] = $radius['value'];
    $d['popup_border_radius_unit'] = $radius['unit'];
    if ($radius['css'] !== '') {
      $this->addRule('.ppsgenPopup.ppsgenPopup-{{ID}}', ['border-radius' => $radius['css']], 'Classic popup corners');
    }
    $d['popup_box_shadow'] = ['top' => '0', 'top_unit' => 'px', 'right' => '0', 'right_unit' => 'px', 'bottom' => '0', 'bottom_unit' => 'px', 'left' => '0', 'left_unit' => 'px'];
    $d['popup_box_shadow_color'] = '';
    $shadow = trim((string) ($c['box-shadow'] ?? ''));
    if ($shadow !== '' && strtolower($shadow) !== 'none' && $decorated) {
      $this->addRule('.ppsgenPopup.ppsgenPopup-{{ID}}', ['box-shadow' => $shadow], 'Classic popup shadow');
    }
    $d['popup_text_shadow'] = ['top' => '0', 'top_unit' => 'px', 'right' => '0', 'right_unit' => 'px', 'left' => '0', 'left_unit' => 'px'];
    $d['popup_text_shadow_color'] = '';
    // Text defaults of the popup (the elements set their own as well)
    $font = $this->fontSetting((string) ($c['font-family'] ?? ''));
    $d['popup_font_family'] = $font['setting'] !== '' ? $font['setting'] : 'Default';
    $size = $this->px((string) ($c['font-size'] ?? ''), 16);
    $d['popup_font_size'] = $size ? self::n($size) : '14';
    $d['popup_font_size_unit'] = 'px';
    $color = $this->color((string) ($c['color'] ?? ''));
    $d['popup_font_color'] = $color !== '' ? $color : '#000000';
    $d['popup_font_weight'] = 'normal';
    $d['popup_font_style'] = 'normal';
    // Full screen (type 8) covers the page with its overlay; the box itself is as high as Classic's (its content,
    // centred on the screen)
    $d['popup_height_select'] = 'auto';
    if (preg_match('/^(\d+)px$/', $this->cv($sh, 'height'), $hm) && (int) $hm[1] > 0) {
      $d['popup_height_select'] = 'manual';
      $d['popup_height'] = (string) max(10, (int) $hm[1] - ($decorated ? (int) ($pad[0] + $pad[2]) : 0));
      $d['popup_height_unit'] = 'px';
    }
    // Classic's overlay is a plain colour (no blur of the page under it)
    $d['overlay_bg_filter_size'] = '0';
    $d['popup_bg_filter_size'] = '0';
    // The overlay as Classic showed it (its notification bars too)
    $opacity = isset($this->tpl['bg_overlay_opacity']) ? (float) $this->tpl['bg_overlay_opacity'] : 0.5;
    $opacity = $opacity > 1 ? $opacity / 100 : $opacity;
    $d['show_overlay'] = $opacity > 0 ? '1' : '0';
    // Nothing of the CES popup scrolls away what Classic showed outside the box (badges, the close button)
    $this->addRule('.ppsgenPopup.ppsgenPopup-{{ID}} .ppsgenPopupScrollable.ppsgenPopupFits', ['overflow' => 'visible'], '');
    return $d;
  }

  /** The outer width of the widest box in the shell's flow (through boxes that paint nothing) */
  protected function widestChild(DOMElement $box, float $width): float
  {
    $max = 0.0;
    foreach ($box->childNodes as $ch) {
      if (!$ch instanceof DOMElement || $this->hidden($ch) || $this->partOf($ch) === 'close') {
        continue;
      }
      $flow = $this->flowOf($ch, $width);
      if ($flow['abs'] || $flow['float'] !== 'none') {
        continue;
      }
      if ($flow['width'] !== null) {
        $max = max($max, $flow['width'] + max(0, $flow['margin'][1]) + max(0, $flow['margin'][3]));
      } elseif (!$this->decorated($ch) && $this->holdsParts($ch)) {
        $max = max($max, $this->widestChild($ch, $width));
      }
    }
    return $max;
  }

  protected function bgSize(string $v): string
  {
    $v = strtolower(trim($v));
    return in_array($v, ['cover', 'contain', 'auto'], true) ? $v : ($v === '100% 100%' ? '100% 100%' : 'cover');
  }

  // ---- colours, fonts ---------------------------------------------------------------------------------------------------

  protected function color(string $v): string
  {
    $v = trim($v);
    if ($v === '' || strtolower($v) === 'currentcolor' || strtolower($v) === 'inherit') {
      return '';
    }
    return ClassicLayoutNativeCssPpsgen::isColor($v) ? $v : '';
  }

  /**
   * A font stack → the CES setting (google:Name / a system font CES lists / '') and the exact stack for the Custom CSS
   * when the setting cannot say it (the first font is neither)
   */
  protected function fontSetting(string $stack): array
  {
    $stack = trim($stack);
    if ($stack === '' || strtolower($stack) === 'inherit') {
      return ['setting' => '', 'css' => ''];
    }
    $fonts = array_values(array_filter(array_map(static function ($f) {
      return trim(trim($f), "\"' ");
    }, explode(',', $stack)), 'strlen'));
    if (!$fonts) {
      return ['setting' => '', 'css' => ''];
    }
    $first = $fonts[0];
    $setting = '';
    foreach ($fonts as $i => $f) {
      $s = $this->cv->fontValue($f);
      if ($s !== '') {
        $setting = $s;
        break;
      }
    }
    $firstSetting = $this->cv->fontValue($first);
    // The setting says it when the first font is the one CES loads / lists; else the stack goes to the CSS as written
    $css = $firstSetting !== '' ? '' : $stack;
    return ['setting' => $setting, 'css' => $css];
  }

  /** The text look of an element: CES settings + the rest as CSS */
  protected function textLook(DOMElement $el, string $type): array
  {
    $c = $this->css->computed($el);
    // Form controls take nothing from their parents (the browser gives them its own font, colour and alignment)
    if (in_array(strtolower($el->tagName), ['input', 'select', 'textarea', 'button'], true)) {
      $c = $this->css->own($el);
      if (isset($c['font-size'])) {
        $c['font-size'] = self::n((float) ($this->px((string) $c['font-size'], 13.33, 13.33) ?? 13.33)) . 'px';
      } else {
        $c['font-size'] = '13.33px';
      }
      if (isset($c['line-height']) && preg_match('/(em|%)$/', (string) $c['line-height'])) {
        $c['line-height'] = self::n((float) ($this->px((string) $c['line-height'], (float) $c['font-size'], (float) $c['font-size']) ?? 0)) . 'px';
      }
    }
    $s = [];
    $css = [];
    $font = $this->fontSetting((string) ($c['font-family'] ?? ''));
    $s['font_family'] = $font['setting'];
    if ($font['css'] !== '') {
      $css['font-family'] = $font['css'];
    }
    $size = isset($c['font-size']) ? (float) $c['font-size'] : 0;
    if ($size > 0) {
      $s['font_size'] = self::n($size);
      $s['font_size_unit'] = 'px';
    }
    $w = strtolower(trim((string) ($c['font-weight'] ?? '')));
    if ($w !== '') {
      $s['font_weight'] = $w === 'bold' || $w === 'bolder' ? '700' : ($w === 'normal' || $w === 'lighter' ? '400' : (is_numeric($w) ? $w : ''));
    }
    $st = strtolower(trim((string) ($c['font-style'] ?? '')));
    if (in_array($st, ['italic', 'oblique', 'normal'], true)) {
      $s['font_style'] = $st;
    }
    $color = $this->color((string) ($c['color'] ?? ''));
    if ($color !== '') {
      $s['font_color'] = $color;
    }
    $align = strtolower(trim((string) ($c['text-align'] ?? '')));
    if (in_array($align, ['left', 'center', 'right', 'justify'], true)) {
      if ($type === 'title') {
        $s['title_text_align'] = $align;
      } else {
        $css['text-align'] = $align;
      }
    }
    foreach (['line-height', 'letter-spacing', 'text-transform', 'word-spacing', 'text-decoration', 'white-space', 'text-indent', 'font-variant'] as $p) {
      if (isset($c[$p]) && trim((string) $c[$p]) !== '') {
        $css[$p] = (string) $c[$p];
      }
    }
    // A text shadow: CES has one shadow without spread; anything else as written (CES resets every child's shadow)
    $ts = trim((string) ($c['text-shadow'] ?? ''));
    if ($ts !== '' && strtolower($ts) !== 'none') {
      $css['text-shadow'] = $ts;
    }
    return ['settings' => $s, 'css' => $css];
  }

  /** border → CES settings when all sides are the same, else CSS */
  protected function borderSettings(DOMElement $el, float $basis): array
  {
    $w = $this->box($el, 'border', $basis);
    $out = ['border' => '0', 'border_style' => 'solid', 'border_color' => '', 'css' => []];
    if (max($w) <= 0) {
      return $out;
    }
    $styles = [];
    $colors = [];
    foreach (['top', 'right', 'bottom', 'left'] as $side) {
      $styles[] = strtolower($this->cv($el, 'border-' . $side . '-style') ?: 'none');
      $col = $this->color($this->cv($el, 'border-' . $side . '-color'));
      $colors[] = $col !== '' ? $col : ($this->color($this->cv($el, 'color')) ?: '#000000');
    }
    if (count(array_unique($w)) === 1 && count(array_unique($styles)) === 1 && count(array_unique($colors)) === 1) {
      $out['border'] = self::n($w[0]);
      $out['border_style'] = $styles[0];
      $out['border_color'] = $colors[0];
      return $out;
    }
    foreach (['top', 'right', 'bottom', 'left'] as $i => $side) {
      $out['css']['border-' . $side] = $w[$i] > 0 && $styles[$i] !== 'none' ? self::n($w[$i]) . 'px ' . $styles[$i] . ' ' . $colors[$i] : '0';
    }
    return $out;
  }

  /** border-radius → one CES value or CSS */
  protected function radius(DOMElement $el, float $basis): array
  {
    $vals = [];
    foreach (['top-left', 'top-right', 'bottom-right', 'bottom-left'] as $corner) {
      $vals[] = strtolower($this->cv($el, 'border-' . $corner . '-radius') ?: '0');
    }
    $out = ['value' => '0', 'unit' => 'px', 'css' => ''];
    if (count(array_unique($vals)) === 1) {
      if (preg_match('/^([\d.]+)(px|%)?$/', $vals[0], $m)) {
        $out['value'] = $m[1];
        $out['unit'] = ($m[2] ?? '') === '%' ? 'percent' : 'px';
        return $out;
      }
      if (preg_match('/^([\d.]+)em$/', $vals[0], $m)) {
        $out['value'] = self::n((float) $m[1] * $this->fontPx($el));
        return $out;
      }
    }
    if (array_filter($vals, static function ($v) {
      return $v !== '0' && $v !== '0px';
    })) {
      $out['css'] = implode(' ', $vals);
    }
    return $out;
  }

  /**
   * The box look of an element (background, frame, corners, shadow, padding / margins in px) → CES settings + CSS.
   * $basis: the width percentages refer to.
   */
  protected function boxLook(DOMElement $el, float $basis, bool $margins = true): array
  {
    $c = $this->css->computed($el);
    $s = [];
    $css = [];
    $pad = $this->box($el, 'padding', $basis);
    foreach (['top', 'right', 'bottom', 'left'] as $i => $side) {
      $s['padding_' . $side] = self::n(max(0, $pad[$i]));
    }
    if ($margins) {
      $mar = $this->box($el, 'margin', $basis);
      foreach (['top', 'right', 'bottom', 'left'] as $i => $side) {
        $s['margin_' . $side] = self::n($mar[$i]);
      }
    }
    $bgc = $this->color((string) ($c['background-color'] ?? ''));
    if ($bgc !== '' && strtolower($bgc) !== 'transparent') {
      $s['background'] = $bgc;
    }
    $img = trim((string) ($c['background-image'] ?? ''));
    if ($img !== '' && strtolower($img) !== 'none') {
      $css['background-image'] = $this->assetUrls($img);
      foreach (['background-size', 'background-position', 'background-repeat', 'background-attachment'] as $p) {
        if (isset($c[$p]) && !in_array(strtolower((string) $c[$p]), ['', 'auto', '0% 0%', 'repeat', 'scroll'], true)) {
          $css[$p] = (string) $c[$p];
        }
      }
      // The colour setting writes the "background" shorthand: the picture / gradient goes on top of it
      if ($bgc === '' && preg_match('/gradient\(/i', $img) && preg_match('/(#[0-9a-f]{3,8}|rgba?\([^)]*\))\s*(?:\d+%?)?\s*\)\s*$/i', $img, $gm)) {
        $s['background'] = $gm[1];
      }
    }
    $border = $this->borderSettings($el, $basis);
    $s['border'] = $border['border'];
    $s['border_style'] = $border['border_style'];
    $s['border_color'] = $border['border_color'];
    $css += $border['css'];
    $radius = $this->radius($el, $basis);
    $s['border_radius'] = $radius['value'];
    $s['border_radius_unit'] = $radius['unit'];
    if ($radius['css'] !== '') {
      $css['border-radius'] = $radius['css'];
    }
    $sh = trim((string) ($c['box-shadow'] ?? ''));
    if ($sh !== '' && strtolower($sh) !== 'none') {
      $css['box-shadow'] = $sh;
    }
    // A fixed height (a picture box, a band, a text of a set height)
    $ownH = trim((string) ($this->css->own($el)['height'] ?? ''));
    if (preg_match('/^[\d.]+px$/', $ownH) && (float) $ownH > 0 && !in_array(strtolower($el->tagName), ['input', 'select', 'textarea', 'button'], true)) {
      $sizing = strtolower(trim((string) ($this->css->own($el)['box-sizing'] ?? 'content-box')));
      $vp = $this->box($el, 'padding', $basis);
      $vb = $this->box($el, 'border', $basis);
      $css['height'] = $sizing === 'border-box' ? $ownH : self::n((float) $ownH + $vp[0] + $vp[2] + $vb[0] + $vb[2]) . 'px';
      $css['box-sizing'] = 'border-box';
    }
    // Shifted from its place (position: relative with offsets)
    if (strtolower(trim((string) ($c['position'] ?? ''))) === 'relative') {
      foreach (['top', 'right', 'bottom', 'left'] as $p) {
        $v = trim((string) ($this->css->own($el)[$p] ?? ''));
        if ($v !== '' && $v !== 'auto' && $v !== '0' && $v !== '0px') {
          $css['position'] = 'relative';
          $css[$p] = $v;
        }
      }
    }
    foreach (['opacity', 'transform', 'z-index', 'overflow', 'min-height', 'max-width', 'filter'] as $p) {
      if (isset($c[$p]) && trim((string) $c[$p]) !== '' && !in_array(strtolower(trim((string) $c[$p])), ['none', 'auto', 'visible', '1', 'normal'], true)) {
        $css[$p] = $p === 'filter' && stripos((string) $c[$p], 'progid') !== false ? '' : (string) $c[$p];
      }
    }
    return ['settings' => $s, 'css' => $css];
  }

  // ---- elements --------------------------------------------------------------------------------------------------------

  /** A CES element row: the prototype of its type, every style key reset, then $settings */
  protected function element(string $type, string $parentKey, array $settings, string $class): string
  {
    $proto = $this->cv->prototype($type);
    $key = $this->cv->newKey();
    $this->order++;
    $s = array_merge($proto, self::RESET, ['col_pc' => '12', 'col_tab' => '12', 'col_mob' => '12'], $settings, [
      'field_key' => $key,
      'field_type' => $type,
      'field_id' => '',
      'parent_key' => $parentKey,
      'order_index' => (string) $this->order,
      'class' => trim(($settings['class'] ?? '') . ' ' . $class),
    ]);
    $this->fields[] = [
      'parent_key' => $parentKey,
      'fkey' => $key,
      'type' => $type,
      'settings' => (string) wp_json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
      'order_index' => (string) $this->order,
    ];
    return $key;
  }

  /** A column (CES grid box) */
  protected function column(string $parentKey, string $name, float $width, array $settings, array $layout, ?DOMElement $el = null, string $comment = ''): string
  {
    $class = $this->name($name);
    $key = $this->element('column', $parentKey, $layout + $settings, $class);
    $this->widthOf[$key] = $width;
    $this->classOf[$key] = $class;
    return $key;
  }

  /** @var array CES key => its class */
  protected $classOf = [];

  // ---- the walk --------------------------------------------------------------------------------------------------------

  /**
   * Layout of one element inside its parent box: its outer width in px (null = the full line), whether it stands in a
   * line with its siblings (float, inline-block, table cell), absolute
   */
  protected function flowOf(DOMElement $el, float $parentW): array
  {
    $own = $this->css->own($el);
    $c = $this->css->computed($el);
    $display = strtolower(trim((string) ($own['display'] ?? '')));
    $tag = strtolower($el->tagName);
    if ($display === '') {
      $display = in_array($tag, ['a', 'span', 'img', 'input', 'button', 'select', 'label', 'i', 'b', 'strong', 'em', 'iframe', 'small'], true) ? 'inline' : 'block';
    }
    $float = strtolower(trim((string) ($own['float'] ?? 'none')));
    $pos = strtolower(trim((string) ($c['position'] ?? 'static')));
    $w = trim((string) ($own['width'] ?? ''));
    $wpx = null;
    if ($w !== '' && $w !== 'auto') {
      if (preg_match('/^calc\(/i', $w)) {
        $wpx = $this->calcPx($w, $parentW);
      } else {
        $wpx = $this->px($w, $parentW, $this->fontPx($el));
        // A width without a unit (a typo in a template: "width: 95") is dropped by the browser
        if ($wpx !== null && preg_match('/^[\d.]+$/', $w) && (float) $w !== 0.0) {
          $wpx = null;
        }
      }
    }
    // Table cells have no margins
    $mar = $display === 'table-cell' ? [0.0, 0.0, 0.0, 0.0] : $this->box($el, 'margin', $parentW);
    $sizing = strtolower((string) ($c['box-sizing'] ?? 'content-box'));
    if ($wpx !== null && $sizing !== 'border-box') {
      $pad = $this->box($el, 'padding', $parentW);
      $bor = $this->box($el, 'border', $parentW);
      $wpx += $pad[1] + $pad[3] + $bor[1] + $bor[3];
    }
    $inline = in_array($float, ['left', 'right'], true) || in_array($display, ['inline-block', 'table-cell', 'inline-table', 'inline-flex', 'inline'], true);
    return [
      'display' => $display,
      'float' => $float,
      'position' => $pos,
      'width' => $wpx,
      'margin' => $mar,
      'inline' => $inline,
      'abs' => in_array($pos, ['absolute', 'fixed'], true),
      'autoMargin' => strtolower(trim((string) ($own['margin-left'] ?? ''))) === 'auto' && strtolower(trim((string) ($own['margin-right'] ?? ''))) === 'auto',
    ];
  }

  /** The simple calc() widths of the templates: calc(A% ± Bpx), calc((A% ± Bpx) / K) */
  protected function calcPx(string $v, float $basis): ?float
  {
    $e = strtolower(str_replace(' ', '', $v));
    if (preg_match('/^calc\(\(?([\d.]+)%(?:([+-])([\d.]+)px)?\)?(?:\/([\d.]+))?\)$/', $e, $m)) {
      $px = (float) $m[1] * $basis / 100;
      if (($m[2] ?? '') !== '') {
        $px += ($m[2] === '-' ? -1 : 1) * (float) $m[3];
      }
      if (($m[4] ?? '') !== '' && (float) $m[4] > 0) {
        $px /= (float) $m[4];
      }
      return $px;
    }
    return null;
  }

  /** Can a container be left out (its children go to its parent box): it paints nothing and spans its parent */
  protected function flattenable(DOMElement $el, array $flow, float $parentW): bool
  {
    if ($this->decorated($el) || $flow['abs'] || $flow['inline']) {
      return false;
    }
    if ($flow['width'] !== null && abs($flow['width'] - $parentW) > 2) {
      return false;
    }
    if (array_sum(array_map('abs', $this->box($el, 'padding', $parentW))) > 0 || array_sum(array_map('abs', $flow['margin'])) > 0) {
      return false;
    }
    $own = $this->css->own($el);
    if (isset($own['height']) && !in_array(strtolower(trim((string) $own['height'])), ['auto', '100%'], true)) {
      return false;
    }
    if (strtolower(trim((string) ($own['position'] ?? ''))) === 'relative' && $this->positionedChildren($el)) {
      return false;
    }
    return true;
  }

  protected function positionedChildren(DOMElement $el): bool
  {
    foreach ($el->childNodes as $ch) {
      if ($ch instanceof DOMElement && !$this->hidden($ch) && in_array(strtolower((string) ($this->css->computed($ch)['position'] ?? '')), ['absolute'], true)) {
        return true;
      }
    }
    return false;
  }

  /** The items a box lays out: its visible children, flattened through boxes that paint nothing */
  protected function items(DOMElement $box, float $width): array
  {
    $items = [];
    foreach ($box->childNodes as $n) {
      if ($n instanceof DOMText) {
        $t = trim(str_replace("\xC2\xA0", ' ', $n->nodeValue));
        if ($t !== '') {
          $items[] = ['el' => null, 'text' => $n->nodeValue, 'kind' => 'html', 'flow' => ['display' => 'inline', 'float' => 'none', 'position' => 'static', 'width' => null, 'margin' => [0, 0, 0, 0], 'inline' => false, 'abs' => false, 'autoMargin' => false], 'from' => $box];
        }
        continue;
      }
      if (!$n instanceof DOMElement || $this->hidden($n)) {
        continue;
      }
      $part = $this->partOf($n);
      if ($part === 'close') {
        continue;
      }
      $flow = $this->flowOf($n, $width);
      if ($part === '' || $part === 'picture') {
        $tag = strtolower($n->tagName);
        if ($part === '' && $this->holdsParts($n)) {
          if ($this->flattenable($n, $flow, $width)) {
            $items = array_merge($items, $this->items($n, $width));
            continue;
          }
          $part = 'box';
        } elseif ($part === '' && !$this->hasContent($n)) {
          // Empty: a clearing div, a picture drawn as a background (a logo, a badge), or a decoration (snow, a line)
          $url = self::urlOf((string) ($this->css->computed($n)['background-image'] ?? ''));
          $pic = $flow['abs'] ? null : $this->pictureInside($n);
          if ($url !== '' && $this->slotPicture($url)) {
            $part = 'bgpicture';
          } elseif ($pic) {
            $items[] = ['el' => $pic, 'kind' => 'bgpicture', 'flow' => $pic === $n ? $flow : $this->flowOf($pic, $width), 'from' => $box];
            continue;
          } elseif (!$this->decorated($n) && !$this->hasPseudo($n)) {
            continue;
          } else {
            $part = $flow['abs'] ? 'decor' : 'emptybox';
          }
        } elseif ($part === '') {
          $part = in_array($tag, ['div', 'section', 'article', 'header', 'footer', 'aside', 'main', 'nav', 'table', 'tbody', 'tr', 'td', 'center'], true) && $this->onlyBlocks($n) ? 'box' : 'html';
        }
      }
      $items[] = ['el' => $n, 'kind' => $part, 'flow' => $flow, 'from' => $box];
    }
    return $items;
  }

  /** A table whose cells have their own widths */
  protected function sizedCells(DOMElement $table): bool
  {
    foreach ($table->childNodes as $ch) {
      if ($ch instanceof DOMElement && !$this->hidden($ch) && trim((string) ($this->css->own($ch)['width'] ?? '')) !== '') {
        return true;
      }
    }
    return false;
  }

  /** An empty element (or one inside it) drawing a picture as its background, of a set size: a picture of the content */
  protected function pictureInside(DOMElement $n): ?DOMElement
  {
    $all = [$n];
    foreach ($n->getElementsByTagName('*') as $d) {
      $all[] = $d;
    }
    foreach ($all as $d) {
      if (!$d instanceof DOMElement || $this->hidden($d)) {
        continue;
      }
      $c = $this->css->computed($d);
      $img = (string) ($c['background-image'] ?? '');
      if (self::urlOf($img) !== '' && stripos($img, 'gradient') === false && strpos($img, '),') === false
        && preg_match('/^[\d.]+px$/', (string) ($c['width'] ?? '')) && preg_match('/^[\d.]+px$/', (string) ($c['height'] ?? ''))) {
        return $d;
      }
    }
    return null;
  }

  /** A box of block children (texts in divs) rather than an inline text */
  protected function onlyBlocks(DOMElement $el): bool
  {
    $blocks = 0;
    foreach ($el->childNodes as $ch) {
      if ($ch instanceof DOMText && trim($ch->nodeValue) !== '') {
        return false;
      }
      if ($ch instanceof DOMElement && !$this->hidden($ch)) {
        $tag = strtolower($ch->tagName);
        if (!in_array($tag, ['div', 'section', 'img', 'a', 'table'], true) || $this->partOf($ch) === 'picture') {
          return false;
        }
        $blocks++;
      }
    }
    return $blocks > 1;
  }

  protected function hasPseudo(DOMElement $el): bool
  {
    return (bool) ($this->css->own($el, 'before') || $this->css->own($el, 'after'));
  }

  /**
   * Lays out the children of a Classic box inside the CES box $parentKey (content width $width px): side-by-side
   * groups → grid spans (or a flex row for auto widths), block children → full lines
   */
  protected function children(DOMElement $box, string $parentKey, float $width, DOMElement $boxEl): void
  {
    $items = $this->items($box, $width);
    // Lines of side-by-side items
    $lines = [];
    $line = [];
    $lineW = 0.0;
    foreach ($items as $it) {
      if ($it['flow']['abs']) {
        $lines[] = [$it];
        continue;
      }
      $inline = $it['flow']['inline'] && !($it['flow']['width'] !== null && $it['flow']['width'] >= $width - 2);
      if (!$inline) {
        if ($line) {
          $lines[] = $line;
          $line = [];
          $lineW = 0.0;
        }
        $lines[] = [$it];
        continue;
      }
      $w = $it['flow']['width'];
      $outer = ($w ?? 0) + max(0, $it['flow']['margin'][1]) + max(0, $it['flow']['margin'][3]);
      // The cells of one table share its row whatever their widths add up to
      $cellRow = $line && $it['flow']['display'] === 'table-cell' && $line[count($line) - 1]['flow']['display'] === 'table-cell';
      if ($line && $w !== null && $lineW + $outer > $width + 2 && !$cellRow) {
        $lines[] = $line;
        $line = [];
        $lineW = 0.0;
      }
      $line[] = $it;
      $lineW += $outer;
    }
    if ($line) {
      $lines[] = $line;
    }
    // Auto-width cells in a line (a table of cells sized by their content): a flex row of their own
    $prevBottom = null;
    $afterFloat = false;
    foreach ($lines as $line) {
      if (count($line) > 1 && array_filter($line, static function ($it) {
        return $it['flow']['width'] === null;
      })) {
        $row = $this->column($parentKey, 'row', $width, [], ['grid_type' => 'flex', 'grid_flex_wrap' => 'wrap', 'grid_align_items' => 'stretch', 'grid_align_content' => 'start', 'col_pc' => '12', 'col_tab' => '12', 'col_mob' => '12']);
        $align = strtolower($this->cv($boxEl, 'text-align'));
        if ($align === 'center' || $this->flowOf($boxEl, $width)['autoMargin'] || array_filter($line, static function ($it) {
          return $it['flow']['autoMargin'];
        })) {
          $this->setSetting($row, ['grid_justify_content' => 'center']);
        }
        foreach ($line as $it) {
          $this->item($it, $row, $width, ['col_pc' => '12', 'col_tab' => '12', 'col_mob' => '12', 'flexAuto' => true], $boxEl);
        }
        $prevBottom = null;
        continue;
      }
      if (count($line) > 1) {
        // Table cells fill their table (a single 50% cell is as wide as the table): the widths scaled to the line
        $cells = !array_filter($line, static function ($it) {
          return $it['flow']['display'] !== 'table-cell';
        });
        if ($cells) {
          $total = 0.0;
          foreach ($line as $it) {
            $total += (float) $it['flow']['width'];
          }
          if ($total > 0 && abs($total - $width) > 2) {
            foreach ($line as $i => $it) {
              $line[$i]['flow']['width'] = $it['flow']['width'] * $width / $total;
            }
          }
        }
        // Spans of the 12-column grid from the widths
        $spans = [];
        $sum = 0;
        foreach ($line as $i => $it) {
          $outer = ($it['flow']['width'] ?? $width / count($line)) + max(0, $it['flow']['margin'][1]) + max(0, $it['flow']['margin'][3]);
          $spans[$i] = max(1, min(12, (int) round($outer / max(1, $width) * 12)));
          $sum += $spans[$i];
        }
        while ($sum > 12) {
          $big = array_search(max($spans), $spans, true);
          $spans[$big]--;
          $sum--;
        }
        $rightOnly = count($line) === 1 && $line[0]['flow']['float'] === 'right';
        $centred = count($line) === 1 && (strtolower($this->cv($boxEl, 'text-align')) === 'center' || $line[0]['flow']['autoMargin']) && $line[0]['flow']['float'] === 'none';
        foreach ($line as $i => $it) {
          $span = (string) $spans[$i];
          $extra = ['col_pc' => $span, 'col_tab' => $span, 'col_mob' => '12'];
          if ($cells && count($line) > 1) {
            // Table cells of one row are as tall as the row
            $extra['stretch'] = true;
          }
          if ($rightOnly && $spans[$i] < 12) {
            $extra['justify'] = 'end';
            $extra['col_pc'] = $extra['col_tab'] = '12';
            $extra['fixedWidth'] = $it['flow']['width'];
          } elseif ($centred && $spans[$i] < 12) {
            $extra['justify'] = 'center';
            $extra['col_pc'] = $extra['col_tab'] = '12';
            $extra['fixedWidth'] = $it['flow']['width'];
          }
          $extra['outer'] = $it['flow']['width'] ?? $width * $spans[$i] / 12;
          $this->item($it, $parentKey, $width, $extra, $boxEl);
        }
        $prevBottom = null;
        continue;
      }
      $it = $line[0];
      $extra = ['col_pc' => '12', 'col_tab' => '12', 'col_mob' => '12'];
      if (!$it['flow']['abs'] && $it['flow']['width'] !== null && $it['flow']['width'] < $width - 2) {
        // A box narrower than the line: its width, on the side Classic put it (a table cell alone fills its table)
        if ($it['flow']['display'] === 'table-cell') {
          $it['flow']['width'] = null;
        } else {
          $extra['fixedWidth'] = $it['flow']['width'];
          $ta = strtolower($this->cv($boxEl, 'text-align'));
          $inlineBox = $it['flow']['inline'] && $it['flow']['float'] === 'none';
          if ($it['flow']['autoMargin'] || ($ta === 'center' && $inlineBox)) {
            $extra['justify'] = 'center';
          } elseif ($it['flow']['float'] === 'right' || ($ta === 'right' && $inlineBox)) {
            $extra['justify'] = 'end';
          } else {
            $extra['justify'] = 'start';
          }
        }
      } elseif (!$it['flow']['abs'] && $it['flow']['width'] === null && $it['flow']['autoMargin'] && $it['el'] instanceof DOMElement
        && in_array($it['flow']['display'], ['table', 'inline-table'], true) && !$this->sizedCells($it['el'])) {
        // A centred table as wide as its cells (sized by their content): shrinks to them
        $extra['justify'] = 'center';
        $extra['shrink'] = true;
      } elseif (!$it['flow']['abs'] && $it['flow']['inline'] && $it['flow']['width'] === null && in_array($it['kind'], ['button', 'box', 'emptybox', 'form', 'html', 'picture', 'bgpicture'], true)) {
        // An inline box of its content's width (a button, a badge)
        $align = strtolower($this->cv($boxEl, 'text-align'));
        $extra['justify'] = $align === 'center' ? 'center' : ($align === 'right' || $it['flow']['float'] === 'right' ? 'end' : 'start');
        $extra['shrink'] = true;
      }
      // Margins between blocks collapse in Classic (the bigger one counts), CES columns add them up
      if (!$it['flow']['abs'] && !$it['flow']['inline']) {
        $extra['collapseAbove'] = $prevBottom;
      }
      if (isset($extra['fixedWidth'])) {
        $extra['outer'] = $extra['fixedWidth'];
      }
      $made = $this->item($it, $parentKey, $width, $extra, $boxEl);
      // A block right after a float (not cleared) starts beside it: its top space lies along the float, its content
      // comes under it
      if ($made && $afterFloat && !$it['flow']['abs'] && !$it['flow']['inline'] && $it['el'] instanceof DOMElement
        && !in_array(strtolower(trim((string) ($this->css->own($it['el'])['clear'] ?? ''))), ['both', 'left', 'right'], true)) {
        $this->setSetting($made, ['margin_top' => '0', 'padding_top' => '0']);
      }
      $afterFloat = !$it['flow']['abs'] && $it['flow']['float'] !== 'none';
      $prevBottom = !$it['flow']['abs'] && !$it['flow']['inline'] && $made ? $made : null;
    }
  }

  /** Margin collapsing between two blocks: the second one's top margin shrinks by the first one's bottom margin */
  protected function collapse(?string $prevKey, string $key): void
  {
    if ($prevKey === null) {
      return;
    }
    $a = $this->settingsOf($prevKey);
    $b = $this->settingsOf($key);
    if (!$a || !$b) {
      return;
    }
    $mb = (float) ($a['margin_bottom'] ?? 0);
    $mt = (float) ($b['margin_top'] ?? 0);
    if ($mb > 0 && $mt > 0) {
      $this->setSetting($key, ['margin_top' => self::n(max($mb, $mt) - $mb)]);
    }
  }

  protected function settingsOf(string $key): ?array
  {
    foreach ($this->fields as $f) {
      if ($f['fkey'] === $key) {
        return json_decode($f['settings'], true);
      }
    }
    return null;
  }

  protected function setSetting(string $key, array $values): void
  {
    foreach ($this->fields as $i => $f) {
      if ($f['fkey'] === $key) {
        $s = json_decode($f['settings'], true);
        $this->fields[$i]['settings'] = (string) wp_json_encode(array_merge($s, $values), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return;
      }
    }
  }

  /** Grid placement and width of an item, as settings + CSS */
  protected function placement(array $extra, array &$s, array &$css): void
  {
    foreach (['col_pc', 'col_tab', 'col_mob'] as $k) {
      if (isset($extra[$k])) {
        $s[$k] = $extra[$k];
      }
    }
    // A small popup keeps its columns on phones (Classic scaled it down whole)
    if ($this->compact && isset($extra['col_pc'])) {
      $s['col_mob'] = $extra['col_pc'];
    }
    if (!empty($extra['flexAuto'])) {
      $css['flex'] = '0 1 auto';
    }
    if (!empty($extra['stretch'])) {
      $css['align-self'] = 'stretch';
    }
    if (isset($extra['fixedWidth']) && $extra['fixedWidth'] !== null) {
      // The width is the outer one (padding and border inside, as the Classic box took them)
      $css['box-sizing'] = 'border-box';
      $s['width_select'] = 'manual';
      $s['width'] = self::n((float) $extra['fixedWidth']);
      $s['width_unit'] = 'px';
      $s['max_width_select'] = 'manual';
      $s['max_width'] = '100';
      $s['max_width_unit'] = 'percent';
    }
    if (!empty($extra['justify'])) {
      $css['justify-self'] = $extra['justify'];
      if (!empty($extra['shrink'])) {
        $css['width'] = 'auto';
      }
    }
  }

  /** One item: a box (column) or a part (element) */
  protected function item(array $it, string $parentKey, float $width, array $extra, DOMElement $boxEl): ?string
  {
    $el = $it['el'];
    if ($el === null) {
      // A text straight in a box
      return $this->htmlElement(null, $parentKey, $width, $extra, esc_html(trim((string) $it['text'])), $boxEl);
    }
    if ($it['flow']['abs']) {
      return $this->positioned($it, $parentKey, $width);
    }
    switch ($it['kind']) {
      case 'box':
      case 'emptybox':
        return $this->boxElement($el, $parentKey, $width, $extra);
      case 'label':
        return $this->labelElement($el, $parentKey, $width, $extra);
      case 'text':
      case 'foot':
        return $this->textElement($el, $parentKey, $width, $extra, $it['kind'] === 'foot' ? 'foot' : 'txt');
      case 'form':
        // Texts the template put inside the form block (a "Save up to 75%" line): Text elements before the form
        foreach ($el->getElementsByTagName('div') as $d) {
          if ($d instanceof DOMElement && !$this->hidden($d) && in_array($this->partOf($d), ['label', 'text', 'foot'], true)) {
            $kind = $this->partOf($d);
            $sub = ['col_pc' => '12', 'col_tab' => '12', 'col_mob' => '12'];
            if ($kind === 'label') {
              $this->labelElement($d, $parentKey, $width, $sub);
            } else {
              $this->textElement($d, $parentKey, $width, $sub, $kind === 'foot' ? 'foot' : 'txt');
            }
          }
        }
        return $this->formElement($parentKey, $el, $width, $extra, []);
      case 'social':
        return $this->socialElement($el, $parentKey, $width, $extra);
      case 'button':
        return $this->buttonElement($el, $parentKey, $width, $extra);
      case 'media':
        return $this->mediaElement($el, $parentKey, $width, $extra);
      case 'picture':
      case 'bgpicture':
        return $this->pictureElement($el, $parentKey, $width, $extra, $it['kind'] === 'bgpicture');
      default:
        return $this->htmlElement($el, $parentKey, $width, $extra, null, $boxEl);
    }
  }

  /** A box of the template → a CES column with its look; its children inside */
  protected function boxElement(DOMElement $el, string $parentKey, float $width, array $extra): string
  {
    $look = $this->boxLook($el, $width);
    $s = $look['settings'];
    $css = $look['css'];
    $this->placement($extra, $s, $css);
    $own = $this->css->own($el);
    $va = strtolower($this->cv($el, 'vertical-align'));
    $display = strtolower(trim((string) ($own['display'] ?? '')));
    if ($display === 'table-cell' && $va === 'middle') {
      $s['grid_align_content'] = 'center';
    }
    $base = $this->hasClass($el, '/^ppsPopupInner$/') ? 'inner' : ($this->hasClass($el, '/(RightCol|LeftCol|Col)$/') ? 'col' : 'box');
    $pad = $this->box($el, 'padding', $width);
    $bor = $this->box($el, 'border', $width);
    $inner = max(20, (float) ($extra['outer'] ?? $width) - $pad[1] - $pad[3] - $bor[1] - $bor[3]);
    $s['grid_align_items'] = 'start';
    if (($s['grid_align_content'] ?? '') === '') {
      $s['grid_align_content'] = 'start';
    }
    $class = $this->name($base);
    $key = $this->element('column', $parentKey, $s, $class);
    $this->classOf[$key] = $class;
    $this->widthOf[$key] = $inner;
    $this->keyOf[self::nid($el)] = $key;
    if (!empty($extra['collapseAbove'])) {
      $this->collapse($extra['collapseAbove'], $key);
    }
    $this->cssFor($class, $css, $this->describe($el));
    $this->pseudos($el, $class);
    $this->children($el, $key, $inner, $el);
    $this->collapseThrough($el, $key, $s);
    return $key;
  }

  /**
   * A box without padding or border at its top (bottom): its first (last) child's margin goes through it in Classic
   * (the box itself starts lower); CES grid items keep their margins inside, so the margin moves to the box
   */
  protected function collapseThrough(DOMElement $el, string $key, array $s): void
  {
    $own = $this->css->own($el);
    $flow = $this->flowOf($el, 100);
    $ov = strtolower(trim((string) ($own['overflow'] ?? 'visible')));
    if ($flow['inline'] || $flow['abs'] || $flow['float'] !== 'none' || !in_array($ov, ['visible', ''], true) || in_array($flow['display'], ['flex', 'grid', 'table', 'table-cell'], true)) {
      return;
    }
    $kids = [];
    foreach ($this->fields as $f) {
      if ($f['parent_key'] === $key) {
        $kids[] = $f;
      }
    }
    if (!$kids) {
      return;
    }
    usort($kids, static function ($a, $b) {
      return (int) $a['order_index'] <=> (int) $b['order_index'];
    });
    $border = (float) ($s['border'] ?? 0);
    foreach (['top' => $kids[0], 'bottom' => $kids[count($kids) - 1]] as $side => $kid) {
      if ((float) ($s['padding_' . $side] ?? 0) > 0 || $border > 0) {
        continue;
      }
      if ($side === 'bottom' && isset($own['height']) && strtolower(trim((string) $own['height'])) !== 'auto') {
        continue;
      }
      $ks = json_decode((string) $kid['settings'], true);
      $m = (float) ($ks['margin_' . $side] ?? 0);
      if ($m <= 0 || strpos((string) ($ks['class'] ?? ''), 'ppsgen-cl-') === false || (string) ($ks['col_pc'] ?? '12') !== '12') {
        continue;
      }
      $mine = $this->settingsOf($key);
      $this->setSetting($key, ['margin_' . $side => self::n(max((float) ($mine['margin_' . $side] ?? 0), $m))]);
      $this->setSetting($kid['fkey'], ['margin_' . $side => '0']);
    }
  }

  /** ::before / ::after of a template box (a corner, an arrow, a line) → the same on the CES element */
  protected function pseudos(DOMElement $el, string $class): void
  {
    foreach (['before', 'after'] as $ps) {
      $own = $this->css->own($el, $ps);
      if (!$own || !isset($own['content'])) {
        continue;
      }
      $decls = [];
      foreach ($own as $p => $v) {
        $decls[$p] = $this->assetUrls((string) $v);
      }
      $this->addRule($this->sel($class, '::' . $ps), $decls, '');
      $this->pseudoUsed[$class][] = $ps;
    }
  }

  protected function describe(DOMElement $el): string
  {
    $cls = array_filter(self::classes($el), static function ($c) {
      return strpos($c, 'pps') === 0;
    });
    return 'Classic ' . ($cls ? implode('.', array_slice($cls, 0, 2)) : strtolower($el->tagName));
  }

  /** Writes the CSS of an element class (only what the settings cannot say) */
  protected function cssFor(string $class, array $css, string $comment, string $tail = ''): void
  {
    $this->addRule($this->sel($class, $tail), $css, $comment);
  }

  /** The label: a Title, or a Text when it carries inline HTML (italic, colours, links) */
  protected function labelElement(DOMElement $el, string $parentKey, float $width, array $extra): string
  {
    $html = $this->innerHtml($el);
    $plain = trim(wp_strip_all_tags($html));
    $hasTags = (bool) preg_match('/<[a-z]/i', $html);
    $type = $hasTags ? 'textarea' : 'title';
    $box = $this->boxLook($el, $width);
    $text = $this->textLook($el, $type);
    $s = $box['settings'] + $text['settings'];
    $css = $box['css'] + $text['css'];
    $this->placement($extra, $s, $css);
    if ($type === 'title') {
      $s['title_text'] = html_entity_decode($plain, ENT_QUOTES, 'UTF-8');
    } else {
      $s['html_textarea_content'] = $html;
    }
    $class = $this->name('label');
    $key = $this->element($type, $parentKey, $s, $class);
    $this->keyOf[self::nid($el)] = $key;
    if (!empty($extra['collapseAbove'])) {
      $this->collapse($extra['collapseAbove'], $key);
    }
    $this->textCss($class, $css, $el, 'Classic label');
    $this->descendants($el, $class);
    $this->pseudos($el, $class);
    $this->cv->noteMoved(__('Title', 'popup-by-supsystic'));
    return $key;
  }

  /** A text / the foot note: a Text element with the Classic HTML as written */
  protected function textElement(DOMElement $el, string $parentKey, float $width, array $extra, string $base): string
  {
    $html = $this->cv->textHtml($this->innerHtml($el));
    $box = $this->boxLook($el, $width);
    $text = $this->textLook($el, 'textarea');
    $s = $box['settings'] + $text['settings'] + ['html_textarea_content' => $html];
    $css = $box['css'] + $text['css'];
    $this->placement($extra, $s, $css);
    $n = '';
    foreach (self::classes($el) as $c) {
      if (preg_match('/^ppsPopupTxt_(\d+)$/', $c, $m)) {
        $n = $m[1];
      }
    }
    $class = $this->name($base . $n);
    $this->firstLastMargins($el, $s, $width);
    $key = $this->element('textarea', $parentKey, $s, $class);
    $this->keyOf[self::nid($el)] = $key;
    if (!empty($extra['collapseAbove'])) {
      $this->collapse($extra['collapseAbove'], $key);
    }
    $this->textCss($class, $css, $el, $base === 'foot' ? 'Classic foot note' : 'Classic text ' . ($n !== '' ? (int) $n + 1 : ''));
    $this->descendants($el, $class);
    $this->pseudos($el, $class);
    $this->cv->noteMoved($base === 'foot' ? __('Foot note', 'popup-by-supsystic') : __('Texts', 'popup-by-supsystic'));
    return $key;
  }

  /**
   * The paragraphs of a text: CES clears their margins, Classic kept the page's (1em) unless the template set them; the
   * first and last ones' margins collapse through the text box in Classic (no padding / border there)
   */
  protected function firstLastMargins(DOMElement $el, array &$s, float $width): void
  {
    $this->collapsed = ['top' => false, 'bottom' => false];
    // A float, an inline block, a table cell or a box that clips keeps its children's margins inside
    $flow = $this->flowOf($el, $width);
    $ov = strtolower(trim((string) ($this->css->own($el)['overflow'] ?? 'visible')));
    if ($flow['float'] !== 'none' || $flow['abs'] || in_array($flow['display'], ['inline-block', 'table-cell', 'flex', 'grid', 'table', 'inline-flex'], true) || !in_array($ov, ['visible', ''], true)) {
      return;
    }
    $pad = $this->box($el, 'padding', $width);
    $bor = $this->box($el, 'border', $width);
    $kids = [];
    foreach ($el->childNodes as $ch) {
      if ($ch instanceof DOMElement && !$this->hidden($ch)) {
        $kids[] = $ch;
      } elseif ($ch instanceof DOMText && trim($ch->nodeValue) !== '') {
        return;
      }
    }
    if (!$kids) {
      return;
    }
    $first = $kids[0];
    $last = $kids[count($kids) - 1];
    if ($pad[0] <= 0 && $bor[0] <= 0) {
      $mt = $this->childMargin($first, 'top');
      $s['margin_top'] = self::n(max((float) ($s['margin_top'] ?? 0), $mt));
      $this->collapsed['top'] = true;
    }
    if ($pad[2] <= 0 && $bor[2] <= 0) {
      $mb = $this->childMargin($last, 'bottom');
      $s['margin_bottom'] = self::n(max((float) ($s['margin_bottom'] ?? 0), $mb));
      $this->collapsed['bottom'] = true;
    }
  }

  /** @var array the sides whose first / last child margin went to the text element (firstLastMargins) */
  protected $collapsed = ['top' => false, 'bottom' => false];

  /** A block's margin as the browser gives it: the template's, else the page default of paragraphs, lists, headings */
  protected function childMargin(DOMElement $el, string $side): float
  {
    $own = $this->css->own($el);
    $fs = $this->fontPx($el);
    if (isset($own['margin-' . $side])) {
      return (float) ($this->px((string) $own['margin-' . $side], 0, $fs) ?? 0);
    }
    $ua = ['p' => 1.0, 'ul' => 1.0, 'ol' => 1.0, 'blockquote' => 1.0, 'h1' => 0.67, 'h2' => 0.83, 'h3' => 1.0, 'h4' => 1.33, 'h5' => 1.67, 'h6' => 2.33];
    $tag = strtolower($el->tagName);
    if (!isset($ua[$tag])) {
      return 0.0;
    }
    $size = $fs;
    $hs = ['h1' => 2.0, 'h2' => 1.5, 'h3' => 1.17, 'h4' => 1.0, 'h5' => 0.83, 'h6' => 0.67];
    if (isset($hs[$tag]) && !isset($own['font-size'])) {
      $size = $fs * $hs[$tag];
    }
    return $ua[$tag] * $size;
  }

  /** CSS of a text element + its shadow on every child (CES resets the children's text shadow) */
  protected function textCss(string $class, array $css, DOMElement $el, string $comment): void
  {
    $shadow = $css['text-shadow'] ?? '';
    $this->cssFor($class, $css, $comment);
    if ($shadow !== '') {
      $this->addRule($this->sel($class, ' *'), ['text-shadow' => $shadow], '');
    }
    // Paragraphs: CES clears their margins; the page's default comes back between them (the outer ones are on the box)
    $hasP = false;
    foreach ($el->getElementsByTagName('p') as $p) {
      $hasP = true;
      // The template sets the paragraphs' margins itself (its rule goes to them below)
      foreach (array_keys($this->css->own($p)) as $prop) {
        if (strpos($prop, 'margin-') === 0) {
          $hasP = false;
          break 2;
        }
      }
    }
    if ($hasP) {
      $this->addRule($this->sel($class, ' p'), ['margin' => '1em 0'], '');
    }
    if ($this->collapsed['top']) {
      $this->addRule($this->sel($class, ' > :first-child'), ['margin-top' => '0'], '');
    }
    if ($this->collapsed['bottom']) {
      $this->addRule($this->sel($class, ' > :last-child'), ['margin-bottom' => '0'], '');
    }
    $this->collapsed = ['top' => false, 'bottom' => false];
  }

  /**
   * The template's rules for what is inside a text (lists, list markers, links, paragraphs, headings): the same values
   * on the same tags inside the CES element, by their tag path
   */
  protected function descendants(DOMElement $part, string $class): void
  {
    $byPath = [];
    $every = [];
    $walk = function (DOMElement $el, string $path) use (&$walk, &$byPath, &$every) {
      foreach ($el->childNodes as $ch) {
        if (!$ch instanceof DOMElement) {
          continue;
        }
        $tag = strtolower($ch->tagName);
        // The tag with its classes as written in the text (p.line1, p.line2: each its own look)
        $cls = array_filter(self::classes($ch), static function ($c) {
          return preg_match('/^[A-Za-z_][\w-]*$/', $c);
        });
        $seg = $tag . ($cls ? '.' . implode('.', $cls) : '');
        $p = $path === '' ? $seg : $path . ' ' . $seg;
        $decls = $this->ownDecls($ch);
        $every[] = $decls;
        if (!isset($byPath[$p])) {
          $byPath[$p] = $decls;
        }
        $walk($ch, $p);
      }
    };
    $walk($part, '');
    // What every element inside gets (Classic PRO's "label *" colour, a font for all): one rule for all
    $common = [];
    if (count($every) > 1) {
      $common = $every[0];
      foreach ($every as $d) {
        $common = array_intersect_assoc($common, $d);
      }
    }
    if ($common) {
      $this->addRule($this->sel($class, ' *'), $common, '');
    }
    foreach ($byPath as $path => $decls) {
      $this->addRule($this->sel($class, ' ' . $path), array_diff_assoc($decls, $common), '');
    }
  }

  /**
   * The template's own declarations of an element inside a text (what its rules give; its inline style stays in the
   * HTML), with !important where the template's rule had it, without other browsers' prefixed properties
   */
  protected function ownDecls(DOMElement $el): array
  {
    $own = $this->css->own($el);
    if ($el->hasAttribute('style')) {
      foreach (ClassicLayoutNativeCssPpsgen::declarations((string) $el->getAttribute('style')) as [$prop]) {
        if (!$this->importantRule($el, $prop)) {
          unset($own[$prop]);
        }
      }
    }
    $sized = isset($own['width']) || isset($own['height']);
    $decls = [];
    foreach ($own as $prop => $v) {
      if ($prop === 'list-style-raw' || preg_match('/^-(webkit|moz|ms|o)-/', $prop) || ($prop === 'box-sizing' && !$sized)) {
        continue;
      }
      // A width without a unit is dropped by the browser
      if (in_array($prop, ['width', 'height'], true) && preg_match('/^[\d.]+$/', trim((string) $v)) && (float) $v !== 0.0) {
        continue;
      }
      $decls[$prop] = $this->assetUrls((string) $v) . ($this->importantRule($el, $prop) ? ' !important' : '');
    }
    if (isset($own['list-style-raw']) && !isset($decls['list-style-type'])) {
      $decls['list-style'] = (string) $own['list-style-raw'];
    }
    return $decls;
  }

  /** The winning value of a property comes from an !important rule */
  protected function importantRule(DOMElement $el, string $prop): bool
  {
    foreach ($this->css->rules() as $r) {
      if ($r['pseudo'] !== '' || $r['state'] !== '') {
        continue;
      }
      foreach ($r['decls'] as [$p, , $imp]) {
        if ($p === $prop && $imp && ClassicLayoutNativeCssPpsgen::matches($el, $r['parts'])) {
          return true;
        }
      }
    }
    return false;
  }

  protected function innerHtml(DOMElement $el): string
  {
    $html = '';
    foreach ($el->childNodes as $ch) {
      $html .= $el->ownerDocument->saveHTML($ch);
    }
    return trim($html);
  }

  /** Any other content of the template (a heading, a link around a picture, a separator text): a Text element */
  protected function htmlElement(?DOMElement $el, string $parentKey, float $width, array $extra, ?string $html, DOMElement $boxEl): string
  {
    $src = $el ?: $boxEl;
    $s = [];
    $css = [];
    if ($el) {
      $tag = strtolower($el->tagName);
      $keepTag = !in_array($tag, ['div', 'span', 'section', 'center'], true);
      $box = $keepTag ? ['settings' => [], 'css' => []] : $this->boxLook($el, $width);
      $text = $this->textLook($keepTag ? $boxEl : $el, 'textarea');
      $s = $box['settings'] + $text['settings'];
      $css = $box['css'] + $text['css'];
      if ($keepTag) {
        $clone = $el->cloneNode(true);
        if ($clone instanceof DOMElement) {
          $clone->removeAttribute('class');
          $clone->removeAttribute('id');
        }
        $html = $el->ownerDocument->saveHTML($clone);
      } else {
        $html = $this->innerHtml($el);
      }
    } else {
      $text = $this->textLook($boxEl, 'textarea');
      $s = $text['settings'];
      $css = $text['css'];
    }
    $this->placement($extra, $s, $css);
    if ($el && !in_array(strtolower($el->tagName), ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'a', 'span', 'img'], true)) {
      $this->firstLastMargins($el, $s, $width);
    }
    $s['html_textarea_content'] = $this->cv->textHtml((string) $html);
    $class = $this->name('html');
    $key = $this->element('textarea', $parentKey, $s, $class);
    if ($el) {
      $this->keyOf[self::nid($el)] = $key;
    }
    if (!empty($extra['collapseAbove'])) {
      $this->collapse($extra['collapseAbove'], $key);
    }
    $this->textCss($class, $css, $src, $el ? $this->describe($el) : '');
    if ($el) {
      $tag = strtolower($el->tagName);
      if (!in_array($tag, ['div', 'span', 'section', 'center'], true)) {
        // The tag itself is kept: its own look goes to it
        $own = $this->css->own($el);
        $decls = [];
        foreach ($own as $p => $v) {
          if ($p !== 'list-style-raw') {
            $decls[$p] = $this->assetUrls((string) $v);
          }
        }
        $this->addRule($this->sel($class, ' > ' . $tag), $decls, '');
      }
      $this->descendants($el, $class);
    }
    return $key;
  }

  /** A picture of the template → a Text element with the <img> (the user changes it in the editor) */
  protected function pictureElement(DOMElement $el, string $parentKey, float $width, array $extra, bool $fromBackground): string
  {
    $c = $this->css->computed($el);
    $s = [];
    $css = [];
    $imgCss = ['display' => 'block', 'max-width' => '100%'];
    if ($fromBackground) {
      $url = self::urlOf((string) ($c['background-image'] ?? ''));
      $box = $this->boxLook($el, $width);
      $s = $box['settings'];
      unset($box['css']['background-image']);
      $css = $box['css'];
      $w = $this->px((string) ($c['width'] ?? ''), $width);
      $h = $this->px((string) ($c['height'] ?? ''), 0);
      $html = '<img src="' . esc_url($this->asset($url)) . '" alt="" />';
      $size = strtolower((string) ($c['background-size'] ?? 'auto'));
      $imgCss = ['display' => 'block', 'width' => '100%', 'height' => $h ? self::n($h) . 'px' : 'auto', 'object-fit' => $size === 'contain' ? 'contain' : ($size === 'cover' || $size === '100% 100%' ? 'cover' : 'none'), 'object-position' => (string) ($c['background-position'] ?? 'center')];
      if ($w && !isset($extra['fixedWidth'])) {
        $extra['fixedWidth'] = $w;
      }
      $s['background'] = $this->color((string) ($c['background-color'] ?? ''));
    } else {
      $src = (string) $el->getAttribute('src');
      $alt = (string) $el->getAttribute('alt');
      $html = '<img src="' . esc_url($this->asset($src)) . '" alt="' . esc_attr($alt) . '" />';
      $box = $this->boxLook($el, $width);
      $s = $box['settings'];
      $css = $box['css'];
      $w = trim((string) ($c['width'] ?? ''));
      $h = trim((string) ($c['height'] ?? ''));
      if ($w !== '' && $w !== 'auto') {
        $imgCss['width'] = $w;
      } elseif ($el->hasAttribute('width') && is_numeric($el->getAttribute('width'))) {
        $imgCss['width'] = (int) $el->getAttribute('width') . 'px';
      }
      $imgCss['height'] = $h !== '' && $h !== 'auto' ? $h : 'auto';
      foreach (['max-width', 'max-height', 'border-radius', 'box-shadow'] as $p) {
        if (isset($c[$p])) {
          $imgCss[$p] = (string) $c[$p];
        }
      }
      // The picture's box is the element: no padding / border twice
      foreach (['border-radius', 'box-shadow'] as $p) {
        unset($css[$p]);
      }
      $align = strtolower($this->cv($el, 'text-align'));
      if ($align === 'center' || !empty($extra['justify']) && $extra['justify'] === 'center') {
        $imgCss['margin-left'] = 'auto';
        $imgCss['margin-right'] = 'auto';
      } elseif ($align === 'right') {
        $imgCss['margin-left'] = 'auto';
      }
    }
    $this->placement($extra, $s, $css);
    $s['html_textarea_content'] = '<p>' . $html . '</p>';
    $class = $this->name('img');
    $key = $this->element('textarea', $parentKey, $s, $class);
    $this->keyOf[self::nid($el)] = $key;
    $this->cssFor($class, $css + ['line-height' => '0'], 'Classic picture');
    $this->addRule($this->sel($class, ' img'), $imgCss, '');
    $this->addRule($this->sel($class, ' p'), ['margin' => '0'], '');
    $this->cv->noteMoved(__('Picture of the template', 'popup-by-supsystic'));
    return $key;
  }

  /** A box drawn out of the flow (a badge, a ribbon, snow): placed as Classic placed it */
  protected function positioned(array $it, string $parentKey, float $width): ?string
  {
    $el = $it['el'];
    $c = $this->css->computed($el);
    $pos = [];
    foreach (['top', 'right', 'bottom', 'left', 'width', 'height', 'z-index'] as $p) {
      if (isset($c[$p]) && trim((string) $c[$p]) !== '' && strtolower(trim((string) $c[$p])) !== 'auto') {
        $pos[$p] = (string) $c[$p];
      }
    }
    // The Classic box it is placed in: the nearest positioned ancestor; offsets from the shell's padding box move by the
    // shell's padding when the CES popup is the shell's content box
    $cb = null;
    for ($p = $el->parentNode; $p instanceof DOMElement; $p = $p->parentNode) {
      if ($p === $this->shell || in_array(strtolower((string) ($this->css->computed($p)['position'] ?? '')), ['relative', 'absolute', 'fixed'], true)) {
        $cb = $p;
        break;
      }
    }
    $target = $parentKey;
    if ($cb && isset($this->keyOf[self::nid($cb)])) {
      $target = $this->keyOf[self::nid($cb)];
    }
    if ($cb === $this->shell || ($cb && !isset($this->keyOf[self::nid($cb)]))) {
      foreach (['top' => 0, 'right' => 1, 'bottom' => 2, 'left' => 3] as $side => $i) {
        if (isset($pos[$side]) && preg_match('/^(-?[\d.]+)px$/', $pos[$side], $m) && $cb === $this->shell) {
          $pos[$side] = self::n((float) $m[1] - $this->shellPad[$i]) . 'px';
        }
      }
    }
    $kind = $it['kind'];
    if ($kind === 'decor' || ($kind === 'emptybox' && !$this->hasContent($el))) {
      // A decoration (snow, a corner): the CES box's ::before / ::after
      $class = $this->classOf[$target] ?? '';
      $used = $this->pseudoUsed[$class] ?? [];
      $ps = !in_array('before', $used, true) ? 'before' : (!in_array('after', $used, true) ? 'after' : '');
      if ($class === '' || $ps === '') {
        return null;
      }
      $this->pseudoUsed[$class][] = $ps;
      $look = $this->boxLook($el, $width);
      $decls = ['content' => '""', 'position' => 'absolute', 'pointer-events' => 'none'] + $pos;
      foreach ($look['settings'] as $k => $v) {
        if ($k === 'background' && $v !== '') {
          $decls['background-color'] = $v;
        }
      }
      $decls += $look['css'];
      $anim = trim((string) ($c['animation'] ?? ($c['-webkit-animation'] ?? '')));
      if ($anim !== '') {
        $decls['animation'] = $anim;
        foreach ($this->css->keyframes as $kf) {
          if (preg_match('/^@keyframes\s+([\w-]+)/', $kf, $km) && strpos($anim, $km[1]) !== false) {
            $this->keyframes[$km[1]] = $kf;
          }
        }
      }
      $border = $this->borderSettings($el, $width);
      if ((float) $border['border'] > 0) {
        $decls['border'] = $border['border'] . 'px ' . $border['border_style'] . ' ' . $border['border_color'];
      }
      if ((float) ($look['settings']['border_radius'] ?? 0) > 0) {
        $decls['border-radius'] = $look['settings']['border_radius'] . ($look['settings']['border_radius_unit'] === 'percent' ? '%' : 'px');
      }
      $this->addRule($this->sel($class, '::' . $ps), $decls, $this->describe($el) . ' (decoration)');
      $this->addRule($this->sel($class), ['position' => 'relative'], '');
      return null;
    }
    $extra = ['col_pc' => '12', 'col_tab' => '12', 'col_mob' => '12'];
    $it['flow']['abs'] = false;
    $key = $this->item($it, $target, (float) ($this->px($pos['width'] ?? '', $width) ?? $width), $extra, $el->parentNode instanceof DOMElement ? $el->parentNode : $this->shell);
    if ($key) {
      $s = $this->settingsOf($key);
      $class = '';
      foreach (preg_split('/\s+/', (string) ($s['class'] ?? '')) as $cl) {
        if (strpos($cl, 'ppsgen-cl-') === 0) {
          $class = $cl;
        }
      }
      if ($class !== '') {
        $this->addRule($this->sel($class), ['position' => 'absolute'] + $pos, 'Classic position of ' . $this->describe($el));
        if (isset($c['margin-left']) && preg_match('/^-?[\d.]+px$/', (string) $c['margin-left'])) {
          $this->setSetting($key, ['margin_left' => self::n((float) $c['margin-left'])]);
        }
      }
    }
    return $key;
  }

  /** Buttons of the template (Age Verification yes / no, links) → Button elements with the Classic look */
  protected function buttonElement(DOMElement $el, string $parentKey, float $width, array $extra): string
  {
    $i = 0;
    foreach (self::classes($el) as $c) {
      if (preg_match('/^ppsBtn_(\d)$/', $c, $m)) {
        $i = (int) $m[1];
      }
    }
    $text = trim(html_entity_decode(wp_strip_all_tags($this->innerHtml($el)), ENT_QUOTES, 'UTF-8'));
    $close = $this->hasClass($el, '/^ppsPopupClose$/') || !empty($this->tpl['is_close_btn_' . $i]);
    $url = (string) ($this->tpl['btn_url_' . $i] ?? $el->getAttribute('href'));
    $box = $this->boxLook($el, $width, false);
    $look = $this->textLook($el, 'button');
    $s = $box['settings'] + $look['settings'];
    $css = $box['css'] + $look['css'];
    unset($css['text-align']);
    $mar = $this->box($el, 'margin', $width);
    $s += ['button_text' => $text, 'button_url' => $close ? '#' : esc_url_raw($url), 'button_target' => '', 'button_type' => $close ? 'close_popup' : 'default'];
    $hover = $this->css->own($el, '', 'hover');
    if (isset($hover['background-color']) && $this->color((string) $hover['background-color']) !== '') {
      $s['background_hover'] = $this->color((string) $hover['background-color']);
    }
    if (isset($hover['color']) && $this->color((string) $hover['color']) !== '') {
      $s['font_color_hover'] = $this->color((string) $hover['color']);
    }
    $this->placement($extra, $s, $css);
    $wrap = [];
    if (isset($css['justify-self'])) {
      $wrap['justify-self'] = $css['justify-self'];
      unset($css['justify-self']);
      if (isset($css['width'])) {
        $wrap['width'] = $css['width'];
        unset($css['width']);
      }
    }
    if (isset($css['flex'])) {
      $wrap['flex'] = $css['flex'];
      unset($css['flex']);
    }
    // The margins of an inline link stand around the button inside the element's box; an inline link's own padding
    // above and below paints out of its line (the line stays as high as the text)
    $display = strtolower(trim((string) ($this->css->own($el)['display'] ?? 'inline')));
    $vt = $display === 'inline' ? (float) ($s['padding_top'] ?? 0) + (float) ($s['border'] ?? 0) : 0.0;
    $vb = $display === 'inline' ? (float) ($s['padding_bottom'] ?? 0) + (float) ($s['border'] ?? 0) : 0.0;
    $wrap['padding'] = self::n(max(0, $mar[0])) . 'px ' . self::n(max(0, $mar[1])) . 'px ' . self::n(max(0, $mar[2])) . 'px ' . self::n(max(0, $mar[3])) . 'px';
    if ($vt > 0 || $vb > 0) {
      $css['margin-top'] = self::n(-$vt) . 'px';
      $css['margin-bottom'] = self::n(-$vb) . 'px';
      $css['vertical-align'] = 'baseline';
      $wrap['line-height'] = $this->cv($el, 'line-height') ?: 'normal';
    }
    $class = $this->name('btn' . $i);
    $s['width_select'] = 'auto';
    $key = $this->element('button', $parentKey, $s, $class);
    $this->keyOf[self::nid($el)] = $key;
    $this->addRule($this->sel($class), $wrap, 'Classic button ' . ($i + 1));
    $this->addRule($this->sel($class, ' a'), ['text-decoration' => 'none'], '');
    $css += ['cursor' => 'pointer', 'display' => 'inline-block'];
    if ((float) ($s['border'] ?? 0) <= 0 && empty($css['border-top'])) {
      $css['border'] = '0';
    }
    if (($s['background'] ?? '') === '' && !isset($css['background-image'])) {
      $css['background-color'] = 'transparent';
    }
    $this->addRule($this->sel($class, ' a button'), $css, '');
    if (isset($css['text-shadow'])) {
      $this->addRule($this->sel($class, ' a button *'), ['text-shadow' => $css['text-shadow']], '');
    }
    $hoverCss = [];
    foreach ($hover as $p => $v) {
      if (!in_array($p, ['background-color', 'color'], true)) {
        $hoverCss[$p] = $this->assetUrls((string) $v);
      }
    }
    if ($hoverCss) {
      $this->addRule($this->sel($class, ' a:hover button'), $hoverCss, '');
    }
    $this->cv->noteMoved($close ? __('Button that closes the popup', 'popup-by-supsystic') : __('Button', 'popup-by-supsystic'));
    return $key;
  }

  /** Video / iframe / PDF / Facebook page: an Iframe element of the Classic size */
  protected function mediaElement(DOMElement $el, string $parentKey, float $width, array $extra): ?string
  {
    $tpl = $this->tpl;
    $url = '';
    $h = 0;
    $iframe = strtolower($el->tagName) === 'iframe' ? $el : $el->getElementsByTagName('iframe')->item(0);
    if ($this->type === 3 && !empty($tpl['video_url'])) {
      $url = $this->cv->embedUrl((string) $tpl['video_url']);
    } elseif ($this->type === 4 && !empty($tpl['iframe_url'])) {
      $url = (string) $tpl['iframe_url'];
    } elseif ($this->type === 6 && !empty($tpl['pdf_url'])) {
      $url = $this->asset((string) $tpl['pdf_url']);
    } elseif ($this->type === 2 && !empty($tpl['fb_like_opts']['href'])) {
      $url = (string) $tpl['fb_like_opts']['href'];
      $h = 400;
    } elseif ($iframe instanceof DOMElement) {
      $url = (string) $iframe->getAttribute('src');
    }
    if ($url === '') {
      return null;
    }
    $box = $this->boxLook($el, $width);
    $s = $box['settings'];
    $css = $box['css'];
    $c = $this->css->computed($iframe instanceof DOMElement ? $iframe : $el);
    $hv = trim((string) ($c['height'] ?? ''));
    if (preg_match('/^([\d.]+)px$/', $hv, $m)) {
      $h = (int) $m[1];
    } elseif ($iframe instanceof DOMElement && is_numeric($iframe->getAttribute('height'))) {
      $h = (int) $iframe->getAttribute('height');
    } elseif ($hv === '100%' && preg_match('/^(\d+)px$/', $this->cv($this->shell, 'height'), $sm)) {
      $h = (int) $sm[1];
    }
    $responsive = $this->type === 3 && $h <= 0;
    if (!$responsive && $h <= 0) {
      $h = (int) ($tpl['height'] ?? 0) ?: 450;
    }
    $s += ['iframe_url' => esc_url_raw($url), 'iframe_responsive' => $responsive ? '1' : '0'];
    if (!$responsive) {
      $s += ['height_select' => 'manual', 'height' => (string) $h, 'height_unit' => 'px'];
    }
    // The frame's own border (Simple iFrame: 8px dark frame) goes on the element
    if ($iframe instanceof DOMElement && $iframe !== $el) {
      $ib = $this->boxLook($iframe, $width, false);
      foreach (['border', 'border_style', 'border_color', 'border_radius', 'border_radius_unit'] as $k) {
        if (!empty($ib['settings'][$k]) && $ib['settings'][$k] !== '0') {
          $s[$k] = $ib['settings'][$k];
        }
      }
    }
    $this->placement($extra, $s, $css);
    $class = $this->name('media');
    $key = $this->element('iframe', $parentKey, $s, $class);
    $this->keyOf[self::nid($el)] = $key;
    $this->cssFor($class, $css + ['box-sizing' => 'border-box'], 'Classic ' . ($this->type === 3 ? 'video' : 'frame'));
    $this->cv->noteMoved($this->type === 3 ? __('Video', 'popup-by-supsystic') : __('Iframe', 'popup-by-supsystic'));
    return $key;
  }

  /** Social share buttons: the converter's Icon elements in a row of the Classic place */
  protected function socialElement(DOMElement $el, string $parentKey, float $width, array $extra): ?string
  {
    if ($this->usedSocial) {
      return null;
    }
    $this->usedSocial = true;
    $before = count($this->fields);
    $made = $this->cv->socialRow($this->tpl, $parentKey);
    foreach ($made as $row) {
      $this->order++;
      $s = json_decode($row['settings'], true);
      $s['order_index'] = (string) $this->order;
      $row['order_index'] = (string) $this->order;
      $row['settings'] = (string) wp_json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
      $this->fields[] = $row;
    }
    $css = $this->cv->socialCss();
    if ($css !== '') {
      $this->rules[] = ['Classic social buttons', '', $css];
    }
    if (count($this->fields) <= $before) {
      return null;
    }
    // The row's spacing as Classic had it: the block's and the links row's margins (they collapse), the links' margins
    $row = $this->fields[$before]['fkey'];
    $shell = null;
    foreach ($el->getElementsByTagName('div') as $d) {
      if ($d instanceof DOMElement && $this->hasClass($d, '/^ppsSmLinksShell$/')) {
        $shell = $d;
        break;
      }
    }
    $m1 = $this->box($el, 'margin', $width);
    $m2 = $shell ? $this->box($shell, 'margin', $width) : [0, 0, 0, 0];
    $link = null;
    foreach ($el->getElementsByTagName('a') as $a) {
      if ($a instanceof DOMElement && $this->hasClass($a, '/^ppsSmLink$/')) {
        $link = $a;
        break;
      }
    }
    $lm = $link ? $this->box($link, 'margin', $width) : [0, 0, 0, 0];
    $justify = strtolower($this->cv($shell ?: $el, 'text-align'));
    $this->setSetting($row, [
      'margin_top' => self::n(max($m1[0], $m2[0])),
      'margin_bottom' => self::n(max($m1[2], $m2[2])),
      'padding_top' => self::n(max(0, $lm[0])),
      'padding_bottom' => self::n(max(0, $lm[2])),
      'gap' => self::n(max(0, $lm[1]) + max(0, $lm[3])),
      'grid_justify_content' => $justify === 'left' ? 'start' : ($justify === 'right' ? 'end' : 'center'),
    ]);
    return $row;
  }

  // ---- the form --------------------------------------------------------------------------------------------------------

  /** The CES form element in the place of the Classic form, with the box of the form block */
  protected function formElement(string $parentKey, ?DOMElement $el, float $width, array $extra, array $unused): ?string
  {
    if ($this->usedForm) {
      return null;
    }
    $formId = $this->formSlot !== '' ? $this->formSlot : ($this->cfFormId ? (string) $this->cfFormId : '');
    if ($formId === '') {
      return null;
    }
    $this->usedForm = true;
    $s = [];
    $css = [];
    if ($el) {
      $form = strtolower($el->tagName) === 'form' ? $el : null;
      if (!$form) {
        foreach ($el->getElementsByTagName('form') as $f) {
          if ($f instanceof DOMElement && !$this->hidden($f)) {
            $form = $f;
            break;
          }
        }
      }
      $this->formEl = $form;
      $this->formShell = $el;
      $box = $this->boxLook($el, $width);
      $s = $box['settings'];
      $css = $box['css'];
      // The form's own box (padding, background) adds to the block's
      if ($form && $form !== $el) {
        $fb = $this->boxLook($form, $width, true);
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
          $s['padding_' . $side] = self::n((float) ($s['padding_' . $side] ?? 0) + (float) ($fb['settings']['padding_' . $side] ?? 0) + (float) ($fb['settings']['margin_' . $side] ?? 0));
        }
        if (($s['background'] ?? '') === '' && ($fb['settings']['background'] ?? '') !== '') {
          $s['background'] = $fb['settings']['background'];
        }
        $css += $fb['css'];
        // A form narrower than its block (width: 60%; margin: 0 auto): the CES form element as wide, in the same place
        $ff = $this->flowOf($form, (float) ($extra['outer'] ?? $width));
        if ($ff['width'] !== null && $ff['width'] < (float) ($extra['outer'] ?? $width) - 2 && !isset($extra['fixedWidth'])) {
          $extra['fixedWidth'] = $ff['width'];
          $extra['outer'] = $ff['width'];
          $extra['justify'] = $ff['autoMargin'] ? 'center' : ($ff['float'] === 'right' ? 'end' : 'start');
          foreach (['left', 'right'] as $side) {
            if ((float) ($fb['settings']['margin_' . $side] ?? 0) > 0 && !$ff['autoMargin']) {
              $s['margin_' . $side] = $fb['settings']['margin_' . $side];
            }
            $s['padding_' . $side] = $fb['settings']['padding_' . $side] ?? '0';
          }
        }
      }
    }
    $this->placement($extra, $s, $css);
    $this->formWidth = max(60.0, (float) ($extra['outer'] ?? $width) - (float) ($s['padding_left'] ?? 0) - (float) ($s['padding_right'] ?? 0));
    $s['form_id'] = $formId;
    $class = $this->name('form');
    // A second Classic form in the block (login + registration / subscribe): the second CES form right under it
    $second = null;
    if ($el && is_array($this->cv->extraForm) && !$this->extraPlaced) {
      $forms = [];
      foreach ($el->getElementsByTagName('form') as $f) {
        $forms[] = $f;
      }
      $second = $forms[1] ?? null;
    }
    $bottom = (string) ($s['padding_bottom'] ?? '0');
    if ($second) {
      $s['padding_bottom'] = '0';
    }
    $key = $this->element('form', $parentKey, $s, $class);
    if ($el) {
      $this->keyOf[self::nid($el)] = $key;
    }
    if (!empty($extra['collapseAbove'])) {
      $this->collapse($extra['collapseAbove'], $key);
    }
    $this->cssFor($class, $css, 'Classic form block');
    // Close buttons inside the Classic form ("No, thanks"): Button elements that close the popup, under the form
    if ($el) {
      foreach ($el->getElementsByTagName('*') as $in) {
        if ($in instanceof DOMElement && in_array(strtolower($in->tagName), ['input', 'a', 'button'], true) && !$this->hidden($in) && $this->hasClass($in, '/^ppsPopupClose$/')) {
          $this->closeInput($in, $parentKey, $s);
        }
      }
    }
    if ($second instanceof DOMElement) {
      $s2 = $s;
      $s2['form_id'] = '2';
      $s2['padding_top'] = '0';
      $s2['padding_bottom'] = $bottom;
      $s2['margin_top'] = '0';
      $class2 = $this->name('form');
      $this->element('form', $parentKey, $s2, $class2);
      $this->cssFor($class2, $css, 'Classic second form');
      $this->extraPlaced = true;
      $this->secondFormEl = $second;
    }
    return $key;
  }

  /** A Classic "close" button of the form → a CES Button that closes the popup, with the button's look */
  protected function closeInput(DOMElement $in, string $parentKey, array $formSettings): void
  {
    $width = $this->formWidth;
    $box = $this->boxLook($in, $width, false);
    $look = $this->textLook($in, 'button');
    $s = $box['settings'] + $look['settings'];
    $css = $box['css'] + $look['css'];
    unset($css['text-align']);
    $flow = $this->flowOf($in, $width);
    $label = strtolower($in->tagName) === 'input' ? (string) $in->getAttribute('value') : trim(html_entity_decode(wp_strip_all_tags($this->innerHtml($in)), ENT_QUOTES, 'UTF-8'));
    $s += ['button_text' => $label, 'button_url' => '#', 'button_target' => '', 'button_type' => 'close_popup'];
    if (strtolower($in->tagName) === 'a') {
      // A link that closes ("No, thank you"): its text look, centred like the form
      $wrapAlign = strtolower($this->cv($in, 'text-align'));
      $flow = $this->flowOf($in, $width);
      $flow['float'] = $wrapAlign === 'right' ? 'right' : 'none';
      $css['background-color'] = $css['background-color'] ?? 'transparent';
      $css['text-decoration'] = $this->cv($in, 'text-decoration') ?: 'none';
    }
    $class = $this->name('close-btn');
    $ta = strtolower($this->cv($in->parentNode instanceof DOMElement ? $in->parentNode : $in, 'text-align'));
    $wrap = ['justify-self' => $flow['float'] === 'right' ? 'end' : ($ta === 'center' && $flow['float'] === 'none' ? 'center' : 'start')];
    if ($flow['width'] !== null) {
      $css['width'] = self::n($flow['width']) . 'px';
    }
    $h = trim($this->cv($in, 'height'));
    if (preg_match('/^[\d.]+px$/', $h)) {
      $css['height'] = $h;
    }
    if ((float) ($s['border'] ?? 0) <= 0) {
      $css['border'] = '0';
    }
    $css['cursor'] = 'pointer';
    $mar = $this->box($in, 'margin', $width);
    $s['margin_top'] = self::n(max(0, $mar[0]));
    $s['margin_bottom'] = self::n(max(0, $mar[2]));
    $s['margin_left'] = self::n((float) ($formSettings['padding_left'] ?? 0));
    $s['margin_right'] = self::n((float) ($formSettings['padding_right'] ?? 0));
    // In the submit button's line (Submit | Exit): beside it, over the form's last line
    $prev = $in->previousSibling;
    while ($prev && !$prev instanceof DOMElement) {
      $prev = $prev->previousSibling;
    }
    if ($prev instanceof DOMElement && strtolower((string) $prev->getAttribute('type')) === 'submit' && ($flow['inline'] || $flow['float'] !== 'none')) {
      $pf = $this->flowOf($prev, $width);
      if ($pf['width'] !== null && $flow['width'] !== null && $pf['width'] + $flow['width'] <= $width + 2) {
        $ph = (float) ($this->px($this->cv($prev, 'height'), 0) ?? 40);
        $s['margin_top'] = self::n(-($ph + (float) ($formSettings['padding_bottom'] ?? 0) + max(0, (float) ($formSettings['margin_bottom'] ?? 0))));
        $s['margin_bottom'] = '0';
        // A box of no height under the form: the button stands up in the form's last line
        $wrap = ['height' => '0', 'overflow' => 'visible'];
        $css['display'] = 'block';
        if ($flow['float'] === 'right') {
          $css['margin-left'] = 'auto';
        }
      }
    }
    $this->element('button', $parentKey, $s, $class);
    $this->addRule($this->sel($class), $wrap, 'Classic close button of the form');
    $this->addRule($this->sel($class, ' a'), ['text-decoration' => 'none'], '');
    $this->addRule($this->sel($class, ' a button'), $css, '');
    $this->cv->noteMoved(__('Button that closes the popup', 'popup-by-supsystic'));
  }

  /** @var bool Classic showed no close button */
  protected $hideClose = false;

  /** @var bool the second form (login + registration / subscribe) has its place */
  protected $extraPlaced = false;
  /** @var ?DOMElement the second Classic form */
  protected $secondFormEl = null;

  public function extraFormPlaced(): bool
  {
    return $this->extraPlaced;
  }

  /** The Classic inputs and submit button → the CES form design + the form's Custom CSS */
  protected function formLook(array $form, DOMElement $formEl, ?DOMElement $shellEl): array
  {
    $this->formRules = [];
    $design = json_decode((string) ($form['design'] ?? '{}'), true);
    $design = is_array($design) ? $design : [];
    $inputs = [];
    $submit = null;
    foreach ($formEl->getElementsByTagName('*') as $d) {
      if (!$d instanceof DOMElement || $this->hidden($d)) {
        continue;
      }
      $tag = strtolower($d->tagName);
      $t = strtolower((string) $d->getAttribute('type'));
      if ($this->hasClass($d, '/^ppsPopupClose$/')) {
        continue;
      }
      if (($tag === 'input' && in_array($t, ['submit', 'button', 'image'], true)) || $tag === 'button') {
        $submit = $submit ?: $d;
      } elseif (($tag === 'input' && !in_array($t, ['checkbox', 'radio', 'hidden'], true)) || $tag === 'textarea' || $tag === 'select') {
        $inputs[] = $d;
      }
    }
    $w = max(100.0, (float) ($this->shellW ?: 400));
    $sides = ['top', 'right', 'bottom', 'left'];
    $design['form_padding'] = ['top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0'];
    $design['form_margin'] = ['top' => '0', 'top_unit' => 'px', 'right' => '0', 'right_unit' => 'px', 'bottom' => '0', 'bottom_unit' => 'px', 'left' => '0', 'left_unit' => 'px'];
    $design['form_border'] = '0';
    $design['form_border_radius'] = '0';
    $design['form_background'] = 'rgba(255,255,255,0)';
    $design['form_bg_type'] = 'color';
    $design['form_box_shadow_color'] = 'rgba(255,255,255,0)';
    $design['form_width_select'] = 'manual';
    $design['form_width'] = '100';
    $design['form_width_unit'] = 'percent';
    $design['form_max_width_select'] = 'manual';
    $design['form_max_width'] = '100';
    $design['form_max_width_unit'] = 'percent';
    $fc = $this->css->computed($formEl);
    $fontForm = $this->fontSetting((string) ($fc['font-family'] ?? ''));
    if ($fontForm['setting'] !== '') {
      $design['form_font_family'] = $fontForm['setting'];
    }
    if ($inputs) {
      $in = $inputs[0];
      $look = $this->boxLook($in, $w);
      $text = $this->textLook($in, 'input');
      $ls = $look['settings'];
      $design['finput_padding'] = [];
      foreach ($sides as $side) {
        $design['finput_padding'][$side] = (string) ($ls['padding_' . $side] ?? '0');
        $design['finput_padding'][$side . '_unit'] = 'px';
      }
      $design['finput_border'] = (string) $ls['border'];
      $design['finput_border_unit'] = 'px';
      $design['finput_border_style'] = (string) ($ls['border_style'] ?: 'solid');
      $design['finput_border_color'] = (string) ($ls['border_color'] ?: '#c5c5c5');
      $design['finput_border_radius'] = (string) $ls['border_radius'];
      $design['finput_border_radius_unit'] = $ls['border_radius_unit'] === 'percent' ? 'percent' : 'px';
      $design['finput_background'] = (string) (($ls['background'] ?? '') !== '' ? $ls['background'] : '#ffffff');
      $ts = $text['settings'];
      $design['finput_font_size'] = (string) ($ts['font_size'] ?? '14');
      $design['finput_font_size_unit'] = 'px';
      $design['finput_font_color'] = (string) ($ts['font_color'] ?? '#000000');
      $design['finput_font_weight'] = (string) ($ts['font_weight'] ?? 'normal');
      $design['finput_font_style'] = (string) ($ts['font_style'] ?? 'normal');
      $design['finput_font_family'] = (string) ($ts['font_family'] !== '' ? $ts['font_family'] : 'Default');
      $design['finput_box_shadow'] = ['top' => '0', 'top_unit' => 'px', 'right' => '0', 'right_unit' => 'px', 'bottom' => '0', 'bottom_unit' => 'px', 'left' => '0', 'left_unit' => 'px'];
      $design['finput_box_shadow_color'] = '';
      $icss = $this->controlCss($in, $w);
      // Placeholder
      $ph = [];
      foreach ($inputs as $x) {
        $ph = $this->css->own($x, 'placeholder');
        if ($ph) {
          break;
        }
      }
      if (isset($ph['color']) && $this->color((string) $ph['color']) !== '') {
        $design['fplace_font_color'] = $this->color((string) $ph['color']);
      } elseif (isset($ts['font_color'])) {
        // No placeholder rule: the browser greys the input's colour
        $design['fplace_font_color'] = '#757575';
      }
      $design['fplace_font_size'] = $design['finput_font_size'];
      $design['fplace_font_size_unit'] = 'px';
      $design['fplace_font_family'] = $design['finput_font_family'];
      $sel = '.ppsgenForm-{{ID}}.ppsgenForm-{{ID}} input:not([type=submit]):not([type=checkbox]):not([type=radio]):not([type=hidden]), .ppsgenForm-{{ID}}.ppsgenForm-{{ID}} textarea, .ppsgenForm-{{ID}}.ppsgenForm-{{ID}} select';
      $this->formRules[] = ['Classic fields', $sel, $icss];
      // A field of its own look (its own icon): the CES field of the same meaning
      foreach (array_slice($inputs, 1) as $x) {
        $diff = array_diff_assoc($this->controlCss($x, $w), $icss);
        $fsel = $this->cesFieldSelector($x);
        if ($diff && $fsel !== '') {
          // As specific as the rule for all fields above, plus the field's name: it wins over it
          $this->formRules[] = ['', '.ppsgenForm-{{ID}}.ppsgenForm-{{ID}} ' . preg_replace('/^input/', 'input:not([type=submit]):not([type=checkbox]):not([type=radio]):not([type=hidden])', $fsel), $diff];
        }
      }

      // Gap between the fields: the Classic space between two fields one under the other (margins collapse), or side by
      // side in one line (a bar)
      $design['form_gap'] = self::n($this->formGap(array_merge($inputs, $submit ? [$submit] : []), $w));
      $design['form_gap_unit'] = 'px';
      $focus = $this->css->own($in, '', 'focus');
      if ($focus) {
        $fcss = [];
        foreach ($focus as $p => $v) {
          $fcss[$p] = $this->assetUrls((string) $v);
        }
        $this->formRules[] = ['', '.ppsgenForm-{{ID}}.ppsgenForm-{{ID}} input:not([type=submit]):focus, .ppsgenForm-{{ID}}.ppsgenForm-{{ID}} textarea:focus', $fcss];
      }
    }
    if ($submit) {
      $look = $this->boxLook($submit, $w);
      $text = $this->textLook($submit, 'button');
      $ls = $look['settings'];
      $ts = $text['settings'];
      $design['submit_padding'] = [];
      foreach ($sides as $side) {
        $design['submit_padding'][$side] = (string) ($ls['padding_' . $side] ?? '0');
        $design['submit_padding'][$side . '_unit'] = 'px';
      }
      $design['submit_border'] = (string) $ls['border'];
      $design['submit_border_unit'] = 'px';
      $design['submit_border_style'] = (string) ($ls['border_style'] ?: 'solid');
      $design['submit_border_color'] = (string) ($ls['border_color'] ?: 'transparent');
      $design['submit_border_color_hover'] = $design['submit_border_color'];
      $design['submit_border_radius'] = (string) $ls['border_radius'];
      $design['submit_border_radius_unit'] = $ls['border_radius_unit'] === 'percent' ? 'percent' : 'px';
      $bg = (string) ($ls['background'] ?? '');
      $design['submit_background'] = $bg !== '' ? $bg : '#eeeeee';
      $hover = $this->css->own($submit, '', 'hover');
      $hbg = $this->color((string) ($hover['background-color'] ?? ''));
      $design['submit_background_hover'] = $hbg !== '' ? $hbg : $design['submit_background'];
      $design['submit_font_size'] = (string) ($ts['font_size'] ?? '14');
      $design['submit_font_size_unit'] = 'px';
      $design['submit_font_color'] = (string) ($ts['font_color'] ?? '#000000');
      $hcol = $this->color((string) ($hover['color'] ?? ''));
      $design['submit_font_color_hover'] = $hcol !== '' ? $hcol : $design['submit_font_color'];
      $design['submit_font_weight'] = (string) ($ts['font_weight'] ?? 'normal');
      $design['submit_font_style'] = (string) ($ts['font_style'] ?? 'normal');
      $design['submit_font_family'] = (string) ($ts['font_family'] !== '' ? $ts['font_family'] : 'Default');
      $design['submit_box_shadow'] = ['top' => '0', 'top_unit' => 'px', 'right' => '0', 'right_unit' => 'px', 'bottom' => '0', 'bottom_unit' => 'px', 'left' => '0', 'left_unit' => 'px'];
      $design['submit_box_shadow_color'] = '';
      $design['submit_text_shadow'] = ['top' => '0', 'top_unit' => 'px', 'right' => '0', 'right_unit' => 'px', 'left' => '0', 'left_unit' => 'px'];
      $design['submit_text_shadow_color'] = '';
      $scss = $look['css'] + $text['css'];
      if ((float) $ls['border'] <= 0 && empty($look['css']['border-top']) && $this->setsBorder($submit)) {
        $scss['border'] = '0';
      }
      $h = trim($this->cv($submit, 'height'));
      if (preg_match('/^[\d.]+px$/', $h)) {
        $scss['height'] = $h;
      }
      $sw = $this->flowOf($submit, $w);
      $scss['box-sizing'] = 'border-box';
      if ($sw['width'] !== null && strpos((string) $this->cv($submit, 'width'), '%') !== false && (float) $this->cv($submit, 'width') < 99) {
        $scss['width'] = $this->cv($submit, 'width');
      } elseif ($this->cv($submit, 'width') === '' || strtolower($this->cv($submit, 'width')) === 'auto') {
        $scss['width'] = 'auto';
      } elseif (preg_match('/^[\d.]+px$/', $this->cv($submit, 'width'))) {
        $scss['width'] = $this->cv($submit, 'width');
      }
      $align = strtolower($this->cv($submit->parentNode instanceof DOMElement ? $submit->parentNode : $formEl, 'text-align'));
      if (($scss['width'] ?? '100%') !== '100%') {
        $wrapAlign = $sw['float'] === 'right' || $align === 'right' ? 'right' : ($align === 'center' ? 'center' : 'left');
        $scss['display'] = 'block';
        $scss['margin-left'] = $wrapAlign === 'left' ? '0' : 'auto';
        $scss['margin-right'] = $wrapAlign === 'right' ? '0' : ($wrapAlign === 'center' ? 'auto' : '0');
      }
      $scss['cursor'] = 'pointer';
      $this->formRules[] = ['Classic submit button', ".ppsgenForm-{{ID}}.ppsgenForm-{{ID}} button[type='submit']", $scss];
      if (isset($scss['text-shadow'])) {
        $this->formRules[] = ['', ".ppsgenForm-{{ID}}.ppsgenForm-{{ID}} button[type='submit'] *", ['text-shadow' => $scss['text-shadow']]];
      }
      $hcss = [];
      foreach ($hover as $p => $v) {
        if (!in_array($p, ['background-color', 'color'], true)) {
          $hcss[$p] = $this->assetUrls((string) $v);
        }
      }
      if ($hcss) {
        $this->formRules[] = ['', ".ppsgenForm-{{ID}}.ppsgenForm-{{ID}} button[type='submit']:hover", $hcss];
      }
    }
    $form['design'] = (string) wp_json_encode($design, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $settings = json_decode((string) ($form['settings'] ?? '{}'), true);
    if (is_array($settings) && $this->formRules) {
      $settings['custom_css'] = $this->customCss($this->formRules, 'form');
      $form['settings'] = (string) wp_json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    $this->cv->noteMoved(__('Look of the form fields and the button', 'popup-by-supsystic'));
    return $form;
  }

  /**
   * The Classic fields that stand in one line (a flex form, floated or inline-block fields that fit): the CES form fields
   * share the 12 columns the same way (on phones each takes the line)
   */
  protected function formSpans(array $rows, DOMElement $formEl): array
  {
    $controls = [];
    foreach ($formEl->getElementsByTagName('*') as $d) {
      if (!$d instanceof DOMElement || $this->hidden($d)) {
        continue;
      }
      $tag = strtolower($d->tagName);
      $t = strtolower((string) $d->getAttribute('type'));
      if (in_array($tag, ['input', 'select', 'textarea', 'button'], true) && !in_array($t, ['checkbox', 'radio', 'hidden'], true) && !$this->hasClass($d, '/^ppsPopupClose$/')) {
        $controls[] = $d;
      }
    }
    if (count($controls) < 2) {
      return $rows;
    }
    $fw = $this->formWidth;
    $flex = in_array(strtolower(trim((string) ($this->css->own($formEl)['display'] ?? ''))), ['flex', 'inline-flex'], true)
      && strtolower(trim((string) ($this->css->own($formEl)['flex-direction'] ?? 'row'))) === 'row';
    // Widths in px of each control on its line (auto = its text)
    $items = [];
    foreach ($controls as $c) {
      $flow = $this->flowOf($c, $fw);
      $w = $flow['width'];
      $t = strtolower((string) $c->getAttribute('type'));
      if ($w === null && in_array($t, ['submit', 'button'], true) || ($w === null && strtolower($c->tagName) === 'button')) {
        $label = (string) ($c->getAttribute('value') ?: $c->textContent);
        $fs = (float) ($this->textLook($c, 'button')['settings']['font_size'] ?? 13.33);
        $pad = $this->box($c, 'padding', $fw);
        $w = mb_strlen($label) * $fs * 0.56 + $pad[1] + $pad[3] + 4;
      }
      // A field without a width: the browser's default size (20 characters)
      if ($w === null && !in_array($t, ['submit', 'button', 'image'], true) && strtolower($c->tagName) !== 'button' && ($flow['inline'] || $flow['float'] !== 'none')) {
        $fs = (float) ($this->textLook($c, 'input')['settings']['font_size'] ?? 13.33);
        $pad = $this->box($c, 'padding', $fw);
        $bor = $this->box($c, 'border', $fw);
        $w = $fs * 11.5 + $pad[1] + $pad[3] + ($bor[1] + $bor[3] ?: 4);
      }
      $basis = strtolower(trim((string) ($this->css->own($c)['flex'] ?? '')));
      $inline = ($flex && !preg_match('/(^|\s)100%$/', $basis)) || $flow['float'] !== 'none' || in_array($flow['display'], ['inline', 'inline-block'], true);
      if ($flex && preg_match('/^\d+(\.\d+)?\s+\d+(\.\d+)?\s+0(px|%)?$/', $basis)) {
        // flex: 1 1 0 — takes what the others leave
        $w = null;
      }
      $items[] = ['el' => $c, 'w' => $w, 'inline' => $inline, 'm' => max(0, $flow['margin'][1]) + max(0, $flow['margin'][3])];
    }
    // Lines
    $lines = [];
    $line = [];
    $used = 0.0;
    foreach ($items as $it) {
      $w = $it['w'] ?? ($flex ? null : $fw);
      if (!$it['inline'] || ($line && $w !== null && $used + $w + $it['m'] > $fw + 2 && !$flex)) {
        if ($line) {
          $lines[] = $line;
        }
        $line = [];
        $used = 0.0;
      }
      $line[] = $it;
      $used += ($w ?? 0) + $it['m'];
      if (!$it['inline']) {
        $lines[] = $line;
        $line = [];
        $used = 0.0;
      }
    }
    if ($line) {
      $lines[] = $line;
    }
    $spans = [];
    foreach ($lines as $line) {
      if (count($line) < 2) {
        continue;
      }
      $known = 0.0;
      $unknown = 0;
      foreach ($line as $it) {
        if ($it['w'] === null) {
          $unknown++;
        } else {
          $known += $it['w'] + $it['m'];
        }
      }
      $rest = max(0, $fw - $known);
      $sum = 0;
      $made = [];
      foreach ($line as $i => $it) {
        $w = $it['w'] !== null ? $it['w'] + $it['m'] : $rest / max(1, $unknown);
        $made[$i] = max(2, min(11, (int) round($w / max(1, $fw) * 12)));
        $sum += $made[$i];
      }
      while ($sum > 12) {
        $big = array_search(max($made), $made, true);
        $made[$big]--;
        $sum--;
      }
      // A line that does not fill the 12 columns: the free ones go to the widest field (the browser lines up the rest)
      if ($sum < 12 && $unknown) {
        foreach ($line as $i => $it) {
          if ($it['w'] === null) {
            $made[$i] += 12 - $sum;
            break;
          }
        }
      }
      foreach ($line as $i => $it) {
        $spans[] = [$this->cesFieldKind($it['el']), $made[$i]];
      }
    }
    if (!$spans) {
      return $rows;
    }
    foreach ($rows as $k => $row) {
      $fs = json_decode((string) ($row['settings'] ?? '{}'), true);
      if (!is_array($fs)) {
        continue;
      }
      $kind = ($fs['field_type'] ?? '') === 'submit' ? 'submit' : (string) ($fs['field_slug'] ?? '');
      foreach ($spans as $j => [$want, $span]) {
        if ($want === $kind) {
          $fs['col_pc'] = $fs['col_tab'] = (string) $span;
          $fs['col_mob'] = $this->compact ? (string) $span : '12';
          unset($spans[$j]);
          break;
        }
      }
      $rows[$k]['settings'] = (string) wp_json_encode($fs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    return $rows;
  }

  /** What a Classic form control is in CES terms: email, first_name, password, user_login, submit */
  protected function cesFieldKind(DOMElement $in): string
  {
    $tag = strtolower($in->tagName);
    $type = strtolower((string) $in->getAttribute('type'));
    if ($tag === 'button' || in_array($type, ['submit', 'button', 'image'], true)) {
      return 'submit';
    }
    $sel = $this->cesFieldSelector($in);
    if (preg_match('/ppsgen_form\[(\w+)\]/', $sel, $m)) {
      return $m[1];
    }
    return $type === 'password' ? 'password' : '';
  }

  /** @var bool a small popup (up to 520 px): its columns stay side by side on phones */
  protected $compact = false;

  /** @var float the content width of the Classic form in px */
  protected $formWidth = 300.0;

  /** The space between the Classic form fields: under each other (collapsed margins) first, else side by side */
  protected function formGap(array $controls, float $w): float
  {
    $h = null;
    for ($i = 0; $i + 1 < count($controls); $i++) {
      $a = $this->flowOf($controls[$i], $w);
      $b = $this->flowOf($controls[$i + 1], $w);
      $line = ($a['float'] !== 'none' || in_array($a['display'], ['inline', 'inline-block'], true))
        && ($b['float'] !== 'none' || in_array($b['display'], ['inline', 'inline-block'], true))
        && $a['width'] !== null && $b['width'] !== null && $a['width'] + $b['width'] < $w;
      if ($line) {
        $h = $h ?? max(0, $a['margin'][1]) + max(0, $b['margin'][3]);
        continue;
      }
      return max(0, max($a['margin'][2], $b['margin'][0]));
    }
    return (float) ($h ?? 0);
  }

  /** The look of one Classic input the form design cannot say (icons, shadows, height, no border) */
  protected function controlCss(DOMElement $in, float $w): array
  {
    $look = $this->boxLook($in, $w);
    $text = $this->textLook($in, 'input');
    $css = $look['css'] + $text['css'];
    unset($css['height']);
    // Text fields are content-box unless the template says otherwise (buttons are border-box): the CES fields are
    // border-box, so the padding and border go into the sizes
    $tag = strtolower($in->tagName);
    $type = strtolower((string) $in->getAttribute('type'));
    $sizing = strtolower(trim((string) ($this->css->own($in)['box-sizing'] ?? (($tag === 'button' || in_array($type, ['submit', 'button', 'image'], true)) ? 'border-box' : 'content-box'))));
    $pad = $this->box($in, 'padding', $w);
    $bor = $this->box($in, 'border', $w);
    $h = trim($this->cv($in, 'height'));
    if (preg_match('/^([\d.]+)px$/', $h, $hm)) {
      $css['height'] = $sizing === 'border-box' ? $h : self::n((float) $hm[1] + $pad[0] + $pad[2] + $bor[0] + $bor[2]) . 'px';
    }
    $wv = trim($this->cv($in, 'width'));
    $extraW = $sizing === 'border-box' ? 0.0 : $pad[1] + $pad[3] + $bor[1] + $bor[3];
    if (preg_match('/^([\d.]+)(px|%)$/', $wv, $wm) && !($wm[2] === '%' && (float) $wm[1] >= 100 && $extraW <= 0)) {
      $css['sizedWidth'] = $extraW > 0 ? 'calc(' . $wv . ' + ' . self::n($extraW) . 'px)' : $wv;
    }
    // No border only where the template says so (a field it never mentions keeps the browser's frame)
    if ((float) $look['settings']['border'] <= 0 && empty($look['css']['border-top']) && $this->setsBorder($in)) {
      $css['border'] = '0';
    }
    if (($look['settings']['background'] ?? '') === '' && !isset($look['css']['background-image'])) {
      $own = $this->css->own($in);
      if (isset($own['background-color']) && strtolower(trim((string) $own['background-color'])) === 'transparent') {
        $css['background-color'] = 'transparent';
      }
    }
    $css['box-sizing'] = 'border-box';
    if (strtolower(trim((string) ($css['text-align'] ?? ''))) === '') {
      $css['text-align'] = 'start';
    }
    // The width the template gave the field (80% of the form, 155px…), else the whole field cell
    $css['width'] = $css['sizedWidth'] ?? '100%';
    unset($css['sizedWidth']);
    return $css;
  }

  /** The template's rules mention the element's border */
  protected function setsBorder(DOMElement $el): bool
  {
    foreach ($this->css->own($el) as $p => $v) {
      if (strpos($p, 'border-') === 0 && strpos($p, 'radius') === false) {
        return true;
      }
    }
    return false;
  }

  /** The CES form field that stands for a Classic input */
  protected function cesFieldSelector(DOMElement $in): string
  {
    $name = strtolower((string) $in->getAttribute('name'));
    $type = strtolower((string) $in->getAttribute('type'));
    if ($name === 'email' || $type === 'email' || $name === 'log') {
      return 'input[name="ppsgen_form[email]"]';
    }
    if ($name === 'name' || $name === 'first_name') {
      return 'input[name="ppsgen_form[first_name]"]';
    }
    if ($type === 'password' || $name === 'pwd') {
      return 'input[type=password]';
    }
    if ($name === 'username' || $name === 'user_login') {
      return 'input[name="ppsgen_form[user_login]"]';
    }
    return '';
  }

  // ---- close button ----------------------------------------------------------------------------------------------------

  /** The Classic close button picture and place on the CES × */
  protected function closeButton(array &$d): void
  {
    $close = null;
    foreach ($this->shell->childNodes as $ch) {
      if ($ch instanceof DOMElement && $this->hasClass($ch, '/^ppsPopupClose$/') && !$this->hasClass($ch, '/^ppsPopupLabel$/')) {
        $close = $ch;
        break;
      }
    }
    if (!$close || $this->hidden($close)) {
      // Classic showed no close button (the template has none, or hides it)
      $this->hideClose = true;
      return;
    }
    $c = $this->css->computed($close);
    $url = self::urlOf((string) ($c['background-image'] ?? ''));
    $w = (float) ($this->px((string) ($c['width'] ?? ''), 0) ?? 0);
    $h = (float) ($this->px((string) ($c['height'] ?? ''), 0) ?? 0);
    if ($url === '' || $w <= 0 || $h <= 0) {
      return;
    }
    $top = isset($c['top']) ? $this->px((string) $c['top'], 0) : null;
    $right = isset($c['right']) ? $this->px((string) $c['right'], 0) : null;
    $left = isset($c['left']) ? $this->px((string) $c['left'], (float) $this->shellW) : null;
    $top = ($top ?? 0) - $this->shellPad[0];
    if ($right === null && $left !== null) {
      $right = $this->shellW + $this->shellPad[1] + $this->shellPad[3] - $left - $w - $this->shellPad[1];
    } else {
      $right = ($right ?? 0) - $this->shellPad[1];
    }
    $d['popup_close_bg_size'] = (string) (int) round(max($w, $h));
    $d['popup_close_position_top'] = self::n($top);
    $d['popup_close_position_right'] = self::n($right);
    $d['popup_close_border'] = '0';
    $d['popup_close_bg_color'] = $d['popup_close_bg_color_hover'] = 'rgba(0,0,0,0)';
    $d['popup_close_icon_color'] = $d['popup_close_icon_color_hover'] = 'rgba(0,0,0,0)';
    $sel = '.ppsgenPopup.ppsgenPopup-{{ID}} .ppsgenPopupClose';
    $this->addRule($sel, [
      'width' => self::n($w) . 'px',
      'height' => self::n($h) . 'px',
      'background' => 'transparent url("' . esc_url_raw($this->asset($url)) . '") no-repeat',
      'background-position' => (string) ($c['background-position'] ?? '0 0'),
      'background-size' => (string) ($c['background-size'] ?? 'auto'),
      'border' => '0',
      'border-radius' => '0',
      'box-shadow' => 'none',
    ], 'Classic close button');
    $this->addRule($sel . ' span', ['display' => 'none'], '');
    $hover = $this->css->own($close, '', 'hover');
    $this->addRule($sel . ':hover', ['background-color' => 'transparent', 'opacity' => (string) ($hover['opacity'] ?? '0.8')], '');
    $this->cv->noteMoved(__('Close button look', 'popup-by-supsystic'));
  }

  // ---- CSS out ----------------------------------------------------------------------------------------------------------

  protected function customCss(array $rules, string $what): string
  {
    $lines = [];
    $lines[] = $what === 'form'
      ? '/* The look of the Classic Popup form (Migrate to CES Design): what the form design has no setting for */'
      : '/* The look of the Classic Popup design (Migrate to CES Design): what the element settings cannot say. Each rule names the element class it styles (Advanced › Class). */';
    if ($what === 'popup') {
      foreach ($this->keyframes as $kf) {
        $lines[] = $kf;
      }
    }
    foreach ($rules as [$comment, $sel, $decls]) {
      if ($sel === '' && is_string($decls)) {
        $lines[] = ($comment !== '' ? '/* ' . $comment . ' */' . "\n" : '') . $decls;
        continue;
      }
      $body = [];
      foreach ($decls as $p => $v) {
        $v = trim((string) $v);
        if ($v === '' || preg_match('/[{}<>]/', $v)) {
          continue;
        }
        $body[] = $p . ':' . $v;
      }
      if ($body) {
        $lines[] = ($comment !== '' ? '/* ' . str_replace('*/', '', $comment) . ' */' . "\n" : '') . $sel . '{' . implode(';', $body) . '}';
      }
    }
    return implode("\n", $lines);
  }
}
