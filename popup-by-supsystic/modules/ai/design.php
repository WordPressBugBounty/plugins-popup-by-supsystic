<?php
/**
 * CES AI: the design check. After every tool that makes or changes a popup, form or email, the answer carries
 * design_check (contrast by WCAG, text sizes, the form in the tone of its background, the close button, the phone
 * width, empty elements, a call to action, the unsubscribe link of emails) and preview links (desktop and phone).
 * What can be fixed safely is fixed at once (readable colours, minimum sizes, the form's tone, the close button,
 * the phone width) and reported; the rest comes as issues the AI fixes before it reports.
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiDesignPpsgen
{
  const MIN_TEXT = 14;
  const MIN_TITLE = 22;
  const PHONE = 390;
  const NEXT = 'fix these before you tell the person it is done';

  // The tools whose answer carries the check (the object comes from their _object or ids)
  const TOOLS = ['popups-create', 'popups-create-blank', 'popups-content', 'popups-style', 'popups-timer', 'popups-steps', 'popups-quiz', 'blocks-insert', 'templates-install', 'forms-create', 'forms-create-blank', 'forms-update', 'forms-fields', 'newsletters-create', 'newsletters-update', 'automations-create', 'automations-step-add', 'automations-step-update', 'email-templates-create', 'email-templates-update'];

  /* ---------------------------------------------------------------- colours */

  public static function hex($c, string $over = '#ffffff'): ?string
  {
    $c = strtolower(trim((string) $c));
    $c = preg_replace('/\s*!important\s*$/', '', $c);
    if ($c === '' || in_array($c, ['transparent', 'inherit', 'initial', 'none', 'currentcolor', 'unset'], true)) {
      return null;
    }
    $named = ['white' => '#ffffff', 'black' => '#000000', 'red' => '#ff0000', 'gray' => '#808080', 'grey' => '#808080', 'silver' => '#c0c0c0', 'navy' => '#000080', 'gold' => '#ffd700', 'orange' => '#ffa500', 'yellow' => '#ffff00', 'green' => '#008000', 'blue' => '#0000ff', 'purple' => '#800080', 'pink' => '#ffc0cb'];
    if (isset($named[$c])) {
      return $named[$c];
    }
    if (preg_match('/^#([0-9a-f]{3,4})$/', $c, $m)) {
      $h = $m[1];
      $c = '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2] . (strlen($h) === 4 ? $h[3] . $h[3] : '');
    }
    if (preg_match('/^#([0-9a-f]{6})([0-9a-f]{2})?$/', $c, $m)) {
      if (!empty($m[2])) {
        return self::over('#' . $m[1], hexdec($m[2]) / 255, $over);
      }
      return '#' . $m[1];
    }
    if (preg_match('/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:[\s,\/]+([\d.]+%?))?\s*\)$/', $c, $m)) {
      $hex = sprintf('#%02x%02x%02x', min(255, (int) $m[1]), min(255, (int) $m[2]), min(255, (int) $m[3]));
      if (isset($m[4]) && $m[4] !== '') {
        $a = substr($m[4], -1) === '%' ? (float) $m[4] / 100 : (float) $m[4];
        if ($a <= 0.05) {
          return null;
        }
        return $a < 1 ? self::over($hex, $a, $over) : $hex;
      }
      return $hex;
    }
    return null;
  }

  // A colour with alpha laid over another
  protected static function over(string $hex, float $a, string $base): string
  {
    $base = self::hex($base) ?? '#ffffff';
    return CesAiBlankPpsgen::mix($base, $hex, max(0, min(1, $a)));
  }

  public static function ratio(string $a, string $b): float
  {
    return round(CesAiBlankPpsgen::ratio($a, $b), 2);
  }

  public static function saturation(string $hex): float
  {
    list($R, $G, $B) = CesAiBlankPpsgen::rgb($hex);
    $max = max($R, $G, $B) / 255;
    $min = min($R, $G, $B) / 255;
    $l = ($max + $min) / 2;
    return $max === $min ? 0.0 : ($max - $min) / max(0.0001, 1 - abs(2 * $l - 1));
  }

  public static function distance(string $a, string $b): float
  {
    $x = CesAiBlankPpsgen::rgb($a);
    $y = CesAiBlankPpsgen::rgb($b);
    return sqrt(pow($x[0] - $y[0], 2) + pow($x[1] - $y[1], 2) + pow($x[2] - $y[2], 2));
  }

  public static function dark(string $hex): bool
  {
    return CesAiBlankPpsgen::lum($hex) < 0.22;
  }

  // A text colour on $bg with at least $need contrast, as close to $prefer as possible
  public static function readable(string $bg, ?string $prefer = null, float $need = 4.5): string
  {
    $prefer = $prefer ?: (self::dark($bg) ? '#ffffff' : '#111111');
    if (self::ratio($prefer, $bg) >= $need) {
      return $prefer;
    }
    // a colourful text (an accent) keeps its hue: lighter on dark, darker on light, until it reads
    if (self::saturation($prefer) >= 0.35) {
      $to = self::dark($bg) ? '#ffffff' : '#000000';
      for ($w = 0.1; $w <= 0.9; $w += 0.1) {
        $c = CesAiBlankPpsgen::mix($prefer, $to, $w);
        if (self::ratio($c, $bg) >= $need) {
          return $c;
        }
      }
    }
    // dark text on a dark background (or light on light): the other side, a hint of the old hue, 7:1 or more
    if (self::dark($bg) === (CesAiBlankPpsgen::lum($prefer) < 0.4)) {
      $base = self::dark($bg) ? '#ffffff' : '#141414';
      foreach ([0.14, 0.08, 0.0] as $w) {
        $c = CesAiBlankPpsgen::mix($base, $prefer, $w);
        if (self::ratio($c, $bg) >= max($need, 7)) {
          return $c;
        }
      }
      return $base;
    }
    $to = self::dark($bg) ? '#ffffff' : '#000000';
    for ($w = 0.15; $w <= 1.0; $w += 0.15) {
      $c = CesAiBlankPpsgen::mix($prefer, $to, min(1, $w));
      if (self::ratio($c, $bg) >= $need) {
        return $c;
      }
    }
    return $to;
  }

  public static function px($size, $unit = 'px'): ?float
  {
    if ($size === null || $size === '' || !is_numeric($size)) {
      return null;
    }
    $unit = strtolower((string) $unit);
    if ($unit === '' || $unit === 'px') {
      return (float) $size;
    }
    if ($unit === 'em' || $unit === 'rem') {
      return (float) $size * 16;
    }
    return null;
  }

  /* ---------------------------------------------------------------- custom CSS */

  // [selector => declarations] of custom CSS with {{ID}} / the id as the own number
  protected static function cssRules(string $css, int $id): array
  {
    $css = preg_replace('~/\*.*?\*/~s', '', str_replace('{{ID}}', (string) $id, $css));
    $css = preg_replace('/@media[^{]*\{((?:[^{}]*\{[^{}]*\})*)\s*\}/i', '', (string) $css);
    $out = [];
    if (preg_match_all('/([^{}]+)\{([^{}]*)\}/', (string) $css, $m, PREG_SET_ORDER)) {
      foreach ($m as $r) {
        $out[] = [trim($r[1]), $r[2]];
      }
    }
    return $out;
  }

  protected static function decl(string $decls, string $prop): ?string
  {
    if (preg_match_all('/(?<![-\w])' . preg_quote($prop, '/') . '\s*:\s*([^;]+)/i', $decls, $m)) {
      return trim((string) end($m[1]));
    }
    return null;
  }

  protected static function firstColour(?string $v): ?string
  {
    if ($v === null) {
      return null;
    }
    if (preg_match('/#[0-9a-f]{3,8}\b|rgba?\([^)]*\)|\b(?:white|black)\b/i', $v, $m)) {
      return self::hex($m[0]);
    }
    return null;
  }

  /* ---------------------------------------------------------------- the real markup: classes and the class map */

  // Classes the front end adds while a popup or form works (animations, states)
  const STATE_CLASSES = ['ppsgenAnimated', 'ppsgenPopupFits', 'ppsgenPopupScaled', 'fadeIn', 'fadeOut', 'animated', 'ces-coupon-copied', 'ppsgen-form-input-rating-icon-active', 'ppsgen-popup-fb-frame-field', 'error', 'active'];

  /** The parts of a popup or form as the server draws them (the preview): html, css, styles, scripts; null when none */
  public static function renderParts(string $kind, int $id): ?array
  {
    static $cache = [];
    $key = $kind . ':' . $id;
    if (array_key_exists($key, $cache)) {
      return $cache[$key];
    }
    global $wpdb;
    $res = null;
    if ($kind === 'popup') {
      $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $id), ARRAY_A);
      if ($row) {
        $fields = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT fkey, settings, order_index FROM {$wpdb->prefix}ppsgen_popup_fields WHERE popup_id = %d ORDER BY order_index", $id), ARRAY_A) as $f) {
          $o = CesAiCesPpsgen::json($f['settings']);
          if (!isset($o['order_index'])) {
            $o['order_index'] = $f['order_index'];
          }
          $fields[(string) ($o['field_key'] ?? $f['fkey'])] = $o;
        }
        $m = CesAiCesPpsgen::module('popup');
        $res = $m ? $m->getView()->renderPreview(['settings' => (string) $row['settings'], 'design' => (string) $row['design'], 'fields' => $fields, 'source_id' => $id]) : null;
      }
    } elseif ($kind === 'form') {
      $m = CesAiCesPpsgen::module('form');
      $res = $m ? $m->getView()->renderPreview([], $id) : null;
    }
    $cache[$key] = is_array($res) && !empty($res['html']) ? $res : null;
    return $cache[$key];
  }

  /** Every class in the markup, the number of the item written as {{ID}} (the popup preview draws it as 999) */
  public static function classes(string $kind, int $id): array
  {
    $parts = self::renderParts($kind, $id);
    $out = array_fill_keys(self::STATE_CLASSES, true);
    if ($parts && preg_match_all('/class="([^"]*)"/', (string) $parts['html'], $m)) {
      foreach ($m[1] as $list) {
        foreach (preg_split('/\s+/', trim($list)) as $c) {
          if ($c !== '') {
            $out[preg_replace('/-(999|' . $id . ')$/', '-{{ID}}', $c)] = true;
          }
        }
      }
    }
    return $out;
  }

  /** What to write in custom CSS, by role, as the markup has it (only roles this item has) */
  public static function classMap(string $kind, int $id): array
  {
    $c = self::classes($kind, $id);
    $has = function ($k) use ($c) {
      return isset($c[$k]);
    };
    if ($kind === 'form') {
      $r = '.ppsgenForm-{{ID}}';
      return array_filter([
        'form' => $r,
        'fields' => $has('ppsgen-form-field-container') ? $r . ' .ppsgen-form-field-container' : null,
        'inputs' => $r . ' input:not([type=submit]), ' . $r . ' textarea, ' . $r . ' select',
        'labels' => $r . ' label',
        'submit' => $r . ' [type=submit]',
        'thanks' => $has('ppsgenFormSubmitWrapper') ? $r . ' .ppsgenFormSubmitWrapper' : null,
        'one element' => $r . ' [data-fkey="FIELD-ID"] (field ids: forms-get)',
      ]);
    }
    $r = '.ppsgenPopup-{{ID}}';
    return array_filter([
      'card' => $r,
      'overlay' => '.ppsgenPopupOverlay-{{ID}}',
      'content' => $r . ' .ppsgenPopupContent',
      'body' => $r . ' .ppsgenPopupScrollable',
      'close' => $r . ' .ppsgenPopupClose',
      'columns' => $has('ppsgen-popup-field-column') ? $r . ' .ppsgen-popup-field-column' : null,
      'titles' => $has('ppsgen-popup-field-title') ? $r . ' .ppsgen-popup-field-title' : null,
      'texts' => $has('ppsgen-popup-field-textarea') ? $r . ' .ppsgen-popup-field-textarea' : null,
      'buttons' => $has('ppsgen-popup-field-button') ? $r . ' .ppsgen-popup-field-button button' : null,
      'no-thanks link' => $has('ppsgen-popup-field-button') ? $r . ' .ppsgen-popup-field-button button[data-type="close_popup"]' : null,
      'images' => $has('ppsgen-popup-field-image') ? $r . ' .ppsgen-popup-field-image img' : null,
      'form' => $has('ppsgenForm') ? $r . ' .ppsgenForm' : null,
      'form inputs' => $has('ppsgenForm') ? $r . ' .ppsgenForm input:not([type=submit])' : null,
      'form submit' => $has('ppsgenForm') ? $r . ' .ppsgenForm [type=submit]' : null,
      'one element' => $r . ' [data-fkey="ELEMENT-ID"] (element ids: popups-get › elements)',
    ]);
  }

  // A guess of the role an invented class meant, for the hint
  protected static function roleFor(string $cls, array $map): string
  {
    $guess = [
      'no-thanks link' => '/dismiss|no.?thanks|decline|skip/i', 'form submit' => '/submit/i', 'form inputs' => '/input|field|email/i', 'form' => '/form/i',
      'close' => '/close/i', 'buttons' => '/button|btn|cta/i', 'titles' => '/title|head|big|number|amount|discount/i', 'texts' => '/text|desc|copy|para/i',
      'body' => '/body|inner|scroll/i', 'card' => '/popup$|box|card|modal|wrap/i', 'images' => '/img|image|pic/i',
    ];
    foreach ($guess as $role => $re) {
      if (preg_match($re, $cls) && isset($map[$role])) {
        return $map[$role];
      }
    }
    return implode(', ', array_slice(array_values($map), 0, 6));
  }

  // Service classes of the front end that a given popup or form may not draw right now (positions, states, steps)
  const SERVICE_CLASSES = [
    'ppsgenPopup', 'ppsgenPopupWrapper', 'ppsgenPopupOverlay', 'ppsgenPopupContent', 'ppsgenPopupScrollable', 'ppsgenPopupClose', 'ppsgenPopupSubmit', 'ppsgenPopupEmbed', 'ppsgenPopupFbWrapper',
    'ppsgenPopupForceshow', 'ppsgenPopupScaleMode', 'ppsgenPopupActionTrigger', 'ppsgenPopupShowAction', 'ppsgenPopupTop', 'ppsgenPopupBottom', 'ppsgenPopupCenter',
    'ppsgenPopupTopLeft', 'ppsgenPopupTopCenter', 'ppsgenPopupTopRight', 'ppsgenPopupCenterLeft', 'ppsgenPopupCenterRight', 'ppsgenPopupBottomLeft', 'ppsgenPopupBottomCenter', 'ppsgenPopupBottomRight',
    'ppsgenForm', 'ppsgenFormWrapper', 'ppsgenFormSubmit', 'ppsgenFormSubmitWrapper', 'ppsgenFormSent', 'ppsgenFormSuccess', 'ppsgenFormFields',
  ];

  /** The selectors of a CSS text, one by one, with this item's number written as {{ID}} (@-rules and keyframes left out) */
  public static function selectors(string $css, int $id): array
  {
    // {{ID}} has braces of its own: a plain word while the rules are read
    $css = str_replace('{{ID}}', 'CESAIID', $css);
    if ($id > 0) {
      $css = (string) preg_replace('/-' . $id . '(?![\w-])/', '-CESAIID', $css);
    }
    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
    $css = (string) preg_replace('/@(import|charset|namespace)\b[^;]*;/i', '', $css);
    $css = (string) preg_replace('/@(-webkit-)?keyframes\s+[\w-]+\s*\{(?:[^{}]*\{[^{}]*\})*\s*\}/i', '', $css);
    $css = (string) preg_replace('/@font-face\s*\{[^{}]*\}/i', '', $css);
    $css = (string) preg_replace('/@(media|supports|container|layer)[^{]*\{/i', '', $css);
    $out = [];
    if (preg_match_all('/([^{}]+)\{[^{}]*\}/', $css, $m)) {
      foreach ($m[1] as $list) {
        $list = (string) preg_replace('/(["\'])(?:\\\\.|(?!\1).)*\1/', '""', $list);
        foreach (explode(',', $list) as $sel) {
          $sel = trim((string) preg_replace('/\s+/', ' ', $sel));
          if ($sel !== '' && $sel[0] !== '@' && strpos($sel, ';') === false) {
            $out[] = str_replace('CESAIID', '{{ID}}', $sel);
          }
        }
      }
    }
    return array_values(array_unique($out));
  }

  /**
   * The assistant saved custom CSS: the selectors it added (not in the CSS before) are remembered for a week, so a check
   * later still looks at them. Selectors of a template or of the person stay out of the check unless they name a
   * ppsgen class that does not exist.
   */
  public static function noteCss(string $kind, int $id, string $before, string $after): void
  {
    $key = 'ppsgen_ai_css_new_' . $kind . '_' . $id;
    $now = self::selectors($after, $id);
    $added = array_diff($now, self::selectors($before, $id));
    $kept = array_intersect(self::addedCss($kind, $id), $now);
    $list = array_values(array_unique(array_merge($kept, $added)));
    if ($list) {
      set_transient($key, $list, WEEK_IN_SECONDS);
    } else {
      delete_transient($key);
    }
  }

  /** The selectors the AI added to this item's CSS (none when the note has expired: get_transient() gives false) */
  protected static function addedCss(string $kind, int $id): array
  {
    $v = get_transient('ppsgen_ai_css_new_' . $kind . '_' . $id);
    return is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
  }

  /** Selectors of custom CSS with a class this item does not have: such rules style nothing */
  public static function selectorIssues(string $css, string $kind, int $id): array
  {
    if (trim($css) === '' || !self::renderParts($kind, $id)) {
      return [];
    }
    $known = self::classes($kind, $id) + array_fill_keys(self::SERVICE_CLASSES, true);
    $added = array_flip(self::addedCss($kind, $id));
    $map = self::classMap($kind, $id);
    $root = $kind === 'form' ? '.ppsgenForm-{{ID}}' : '.ppsgenPopup-{{ID}}';
    $out = [];
    $seen = [];
    foreach (self::selectors($css, $id) as $sel) {
      if (preg_match('/(^|[\s>+~(])(\{\{ID\}\}|\d+)(?=[\s.:#\[>+~]|$)/', $sel)) {
        if (!isset($seen['bare-id'])) {
          $seen['bare-id'] = true;
          $out[] = ['what' => sprintf('“%s” starts with the bare number or {{ID}}: it matches nothing.', $sel), 'fix' => 'Start it with ' . $root . '.'];
        }
      }
      if (!preg_match_all('/\.(-?[A-Za-z_][\w-]*(?:\{\{ID\}\})?)/', $sel, $cm)) {
        continue;
      }
      foreach ($cm[1] as $cls) {
        $base = (string) preg_replace('/-\{\{ID\}\}$/', '', $cls);
        if (isset($known[$cls]) || isset($known[$base]) || isset($seen[$cls]) || preg_match('/^ppsgen-(popup-(field|type|col)|form-)/', $cls)) {
          continue;
        }
        // an invented ppsgen class is always wrong; any other unknown class only in a selector the assistant added
        if (stripos($cls, 'ppsgen') !== 0 && !isset($added[$sel])) {
          continue;
        }
        $seen[$cls] = true;
        $out[] = ['what' => sprintf('.%1$s matches nothing on this %2$s, so “%3$s” styles nothing.', $cls, $kind, $sel), 'fix' => 'Use: ' . self::roleFor($cls, $map) . ' (class_map lists the real classes).'];
      }
    }
    return $out;
  }


  /* ---------------------------------------------------------------- popups */

  public static function popup(int $id, bool $fix = true): array
  {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare("SELECT id, name, design, settings FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", $id), ARRAY_A);
    if (!$row) {
      return ['ok' => false, 'issues' => [['what' => 'not_found', 'fix' => '']], 'fixed' => []];
    }
    $design = CesAiCesPpsgen::json($row['design']);
    $settings = CesAiCesPpsgen::json($row['settings']);
    $fields = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT fkey, type, parent_key, settings FROM {$wpdb->prefix}ppsgen_popup_fields WHERE popup_id = %d ORDER BY order_index", $id), ARRAY_A) as $f) {
      $fields[(string) $f['fkey']] = ['type' => (string) $f['type'], 'parent' => (string) $f['parent_key'], 's' => CesAiCesPpsgen::json($f['settings']), 'changed' => false];
    }
    $issues = [];
    $fixed = [];
    $designChanged = false;
    // the background: design, then the custom CSS on the popup itself
    $bgKnown = in_array((string) ($design['popup_bg_type'] ?? 'color'), ['color', ''], true);
    $bg = self::hex($design['popup_background'] ?? '#ffffff') ?? '#ffffff';
    $css = (string) ($settings['custom_css'] ?? '');
    $cssText = [];
    foreach (self::cssRules($css, $id) as [$sel, $decls]) {
      $own = preg_match('/ppsgenPopup(?:Content|Scrollable)?-' . $id . '(?![\w-])/', $sel) && !preg_match('/Overlay|Close/', $sel);
      $root = $own && !preg_match('/\s[^,]/', trim(preg_replace('/\.ppsgenPopup(?:Content|Scrollable)?-' . $id . '/', '', $sel)));
      $b = self::firstColour(self::decl($decls, 'background-color') ?? self::decl($decls, 'background'));
      if ($root && $b) {
        $bg = $b;
        $bgKnown = true;
      } elseif ($root && preg_match('/gradient|url\(/i', (string) self::decl($decls, 'background'))) {
        $bgKnown = false;
      }
      $col = self::firstColour(self::decl($decls, 'color'));
      if ($own && $col) {
        $cssText[] = [$sel, $col];
      }
      $fs = self::decl($decls, 'font-size');
      if ($own && $fs && preg_match('/^([\d.]+)px/', $fs, $mm) && (float) $mm[1] < self::MIN_TEXT) {
        $issues[] = ['what' => sprintf('Custom CSS sets %spx text (%s): under the %dpx minimum.', $mm[1], $sel, self::MIN_TEXT), 'fix' => 'Use at least 14px for text and 22px for titles (popups-style custom_css, or the elements\' font sizes).'];
      }
      if ($own && preg_match('/(?<![-\w])width\s*:\s*(\d+)px/i', $decls, $mw) && (int) $mw[1] > self::PHONE && !preg_match('/max-width/i', $decls)) {
        $issues[] = ['what' => sprintf('Custom CSS gives %s a fixed width of %dpx: wider than a phone (390px).', $sel, (int) $mw[1]), 'fix' => 'Use max-width with % or the design width settings instead of a fixed px width.'];
      }
    }
    $textDefault = self::hex($design['popup_font_color'] ?? '#000000') ?? '#000000';
    foreach ($cssText as [$sel, $col]) {
      if ($bgKnown && self::ratio($col, $bg) < 3) {
        $issues[] = ['what' => sprintf('Custom CSS colour %1$s on %2$s has contrast %3$s:1 on the popup background %4$s.', $col, $sel, self::ratio($col, $bg), $bg), 'fix' => sprintf('Use %s or another colour with at least 4.5:1.', self::readable($bg, $col))];
      }
    }
    // backgrounds of rows and columns
    $bgOf = function (string $key) use (&$bgOf, $fields, $bg) {
      $f = $fields[$key] ?? null;
      if (!$f) {
        return $bg;
      }
      if (in_array($f['type'], ['row', 'column'], true)) {
        $own = self::hex($f['s']['background'] ?? '', $bg);
        if ($own) {
          return $own;
        }
      }
      return $f['parent'] !== '' ? $bgOf($f['parent']) : $bg;
    };
    $cta = false;
    $btnBgs = [];
    $label = function (array $f) {
      $t = (string) ($f['s']['title_text'] ?? $f['s']['button_text'] ?? '');
      if ($t === '') {
        $t = wp_strip_all_tags((string) ($f['s']['html_textarea_content'] ?? ''));
      }
      $t = trim(preg_replace('/\s+/', ' ', $t));
      return $t === '' ? $f['type'] : '“' . mb_substr($t, 0, 40) . '”';
    };
    foreach ($fields as $key => &$f) {
      $s = &$f['s'];
      $ebg = $f['parent'] !== '' ? $bgOf($f['parent']) : $bg;
      $type = $f['type'];
      if ($type === 'title') {
        if (trim((string) ($s['title_text'] ?? '')) === '') {
          $issues[] = ['what' => 'An empty title.', 'fix' => 'Write its text (popups-content) or remove it.'];
          continue;
        }
        $size = self::px($s['font_size'] ?? null, $s['font_size_unit'] ?? 'px');
        if ($size !== null && $size < self::MIN_TITLE) {
          if ($fix) {
            $s['font_size'] = (string) self::MIN_TITLE;
            $s['font_size_unit'] = 'px';
            $f['changed'] = true;
            $fixed[] = sprintf('Title %1$s: %2$spx → %3$dpx.', $label($f), $size, self::MIN_TITLE);
            $size = self::MIN_TITLE;
          } else {
            $issues[] = ['what' => sprintf('Title %1$s is %2$spx: under %3$dpx.', $label($f), $size, self::MIN_TITLE), 'fix' => 'Make it at least 22px.'];
          }
        }
        $col = self::hex($s['font_color'] ?? '', $ebg) ?? $textDefault;
        $need = ($size ?? 28) >= 24 || (($size ?? 0) >= 18.66 && (int) ($s['font_weight'] ?? 400) >= 700) ? 3.0 : 4.5;
        if ($bgKnown && self::ratio($col, $ebg) < $need) {
          $new = self::readable($ebg, $col, max($need, 4.5));
          if ($fix) {
            $s['font_color'] = $new;
            $f['changed'] = true;
            $fixed[] = sprintf('Title %1$s colour %2$s → %3$s (contrast %4$s:1 → %5$s:1 on %6$s).', $label($f), $col, $new, self::ratio($col, $ebg), self::ratio($new, $ebg), $ebg);
          } else {
            $issues[] = ['what' => sprintf('Title %1$s: contrast %2$s:1 on %3$s.', $label($f), self::ratio($col, $ebg), $ebg), 'fix' => sprintf('Use %s.', $new)];
          }
        }
      } elseif (in_array($type, ['textarea', 'description', 'desc', 'text'], true)) {
        $html = (string) ($s['html_textarea_content'] ?? '');
        if (trim(wp_strip_all_tags($html)) === '' && !preg_match('/<(img|iframe|video|svg)\b/i', $html)) {
          $issues[] = ['what' => 'An empty text block.', 'fix' => 'Write its text (popups-content) or remove it.'];
          continue;
        }
        $size = self::px($s['font_size'] ?? null, $s['font_size_unit'] ?? 'px');
        if ($size !== null && $size < self::MIN_TEXT) {
          if ($fix) {
            $s['font_size'] = '16';
            $s['font_size_unit'] = 'px';
            $f['changed'] = true;
            $fixed[] = sprintf('Text %1$s: %2$spx → 16px.', $label($f), $size);
          } else {
            $issues[] = ['what' => sprintf('Text %1$s is %2$spx.', $label($f), $size), 'fix' => 'Make it at least 14px.'];
          }
        }
        $col = self::hex($s['font_color'] ?? '', $ebg) ?? $textDefault;
        if ($bgKnown && self::ratio($col, $ebg) < 4.5) {
          $new = self::readable($ebg, $col);
          if ($fix) {
            $s['font_color'] = $new;
            $f['changed'] = true;
            $fixed[] = sprintf('Text %1$s colour %2$s → %3$s (contrast %4$s:1 → %5$s:1).', $label($f), $col, $new, self::ratio($col, $ebg), self::ratio($new, $ebg));
          } else {
            $issues[] = ['what' => sprintf('Text %1$s: contrast %2$s:1 on %3$s.', $label($f), self::ratio($col, $ebg), $ebg), 'fix' => sprintf('Use %s.', $new)];
          }
        }
        // colours and sizes written inline in its HTML
        if ($bgKnown) {
          $html2 = preg_replace_callback('/(?<![-\w])color\s*:\s*(#[0-9a-f]{3,8}|rgba?\([^)]*\))/i', function ($m) use ($ebg, $fix, &$fixed, &$issues, $label, $f) {
            $c = self::hex($m[1], $ebg);
            if (!$c || self::ratio($c, $ebg) >= 4.5) {
              return $m[0];
            }
            $new = self::readable($ebg, $c);
            if (!$fix) {
              $issues[] = ['what' => sprintf('Text %1$s has an inline colour %2$s with contrast %3$s:1.', $label($f), $m[1], self::ratio($c, $ebg)), 'fix' => sprintf('Use %s.', $new)];
              return $m[0];
            }
            $fixed[] = sprintf('Text %1$s inline colour %2$s → %3$s.', $label($f), $m[1], $new);
            return str_replace($m[1], $new, $m[0]);
          }, $html);
          if ($html2 !== $html) {
            $s['html_textarea_content'] = $html2;
            $f['changed'] = true;
            $html = $html2;
          }
        }
        $html3 = preg_replace_callback('/font-size\s*:\s*([\d.]+)px/i', function ($m) use ($fix, &$fixed, &$issues, $label, $f) {
          if ((float) $m[1] >= self::MIN_TEXT) {
            return $m[0];
          }
          if (!$fix) {
            $issues[] = ['what' => sprintf('Text %1$s has %2$spx inline text.', $label($f), $m[1]), 'fix' => 'Make it at least 14px.'];
            return $m[0];
          }
          $fixed[] = sprintf('Text %1$s inline size %2$spx → 14px.', $label($f), $m[1]);
          return 'font-size:14px';
        }, $html);
        if ($html3 !== $html) {
          $s['html_textarea_content'] = $html3;
          $f['changed'] = true;
        }
        if (preg_match('/<a\s[^>]*href=/i', $html)) {
          $cta = true;
        }
      } elseif ($type === 'button') {
        if (trim((string) ($s['button_text'] ?? '')) === '') {
          $issues[] = ['what' => 'A button without text.', 'fix' => 'Write its text (popups-content) or remove it.'];
          continue;
        }
        if (($s['button_type'] ?? '') !== 'close_popup') {
          $cta = true;
        }
        $bbg = self::hex($s['background'] ?? '', $ebg) ?? $ebg;
        $btnBgs[] = $bbg;
        $col = self::hex($s['font_color'] ?? '', $bbg) ?? '#000000';
        $size = self::px($s['font_size'] ?? null, $s['font_size_unit'] ?? 'px');
        if ($size !== null && $size < self::MIN_TEXT) {
          if ($fix) {
            $s['font_size'] = '15';
            $s['font_size_unit'] = 'px';
            $f['changed'] = true;
            $fixed[] = sprintf('Button %1$s: %2$spx → 15px.', $label($f), $size);
          } else {
            $issues[] = ['what' => sprintf('Button %1$s text is %2$spx.', $label($f), $size), 'fix' => 'Make it at least 14px.'];
          }
        }
        if (self::ratio($col, $bbg) < 4.5) {
          $new = self::readable($bbg, $col);
          if ($fix) {
            $s['font_color'] = $new;
            $f['changed'] = true;
            $fixed[] = sprintf('Button %1$s text %2$s → %3$s on %4$s.', $label($f), $col, $new, $bbg);
          } else {
            $issues[] = ['what' => sprintf('Button %1$s: text contrast %2$s:1.', $label($f), self::ratio($col, $bbg)), 'fix' => sprintf('Use %s for its text.', $new)];
          }
        }
        if ($bgKnown && $bbg !== $ebg && self::ratio($bbg, $ebg) < 1.5 && empty($s['_quiet']) && ($s['button_type'] ?? '') !== 'close_popup' && strpos((string) ($s['class'] ?? ''), 'ces-rb-btn') === false) {
          $issues[] = ['what' => sprintf('Button %1$s hardly stands out from the background (%2$s on %3$s).', $label($f), $bbg, $ebg), 'fix' => 'Give it the brand colour (Brand kit main) or another colour with at least 3:1 against the background.'];
        }
      } elseif ($type === 'form') {
        $fid = (int) ($s['form_id'] ?? 0);
        if ($fid) {
          $cta = true;
          $fr = self::form($fid, $fix, $bgKnown ? $ebg : null);
          foreach ($fr['fixed'] as $x) {
            $fixed[] = 'Form: ' . $x;
          }
          foreach ($fr['issues'] as $x) {
            $x['what'] = 'Form: ' . $x['what'];
            $issues[] = $x;
          }
        } else {
          $issues[] = ['what' => 'A form element without a form.', 'fix' => 'Pick a form for it or remove it.'];
        }
      }
    }
    unset($f, $s);
    // the close button
    if (($settings['hide_close_btn'] ?? '0') === '1' || ($settings['hide_close_btn'] ?? '') === 1) {
      $issues[] = ['what' => 'The close button is hidden: people can close it only another way.', 'fix' => 'Show the close button unless closing by a button or the overlay is enough (popups-rules settings hide_close_btn).'];
    } elseif ($bgKnown) {
      // in the tone of the popup: an icon that reads, on nothing or on a chip that is clearly a chip
      $cbg = self::hex($design['popup_close_bg_color'] ?? '#000000', $bg);
      $on = $cbg ?? $bg;
      $icon = self::hex($design['popup_close_icon_color'] ?? '#ffffff', $on) ?? '#ffffff';
      $chip = $cbg !== null ? self::ratio($cbg, $bg) : 1.0;
      // the popup's own colour (or none), or a chip in the accent / a button colour on purpose
      $deliberate = false;
      foreach (array_merge([CesAiBlankPpsgen::kit()['main']], $btnBgs) as $c) {
        if ($cbg !== null && self::distance($cbg, $c) < 40) {
          $deliberate = true;
        }
      }
      $inTone = $chip <= 1.12 || $deliberate;
      if (self::ratio($icon, $on) < 3 || !$inTone) {
        $text = self::readable($bg, self::hex($design['popup_font_color'] ?? '') ?? null, 7);
        $accent = CesAiBlankPpsgen::kit()['main'];
        if ($fix) {
          $design = array_merge($design, CesAiBlankPpsgen::close($text, $bg, $accent));
          $designChanged = true;
          $fixed[] = sprintf('Close button %1$s on %2$s → round, in the tone of the %3$s background, %4$s icon with a thin outline, in the card corner.', $icon, $cbg ?? 'transparent', $bg, $text);
        } else {
          $issues[] = ['what' => sprintf('The close button (%1$s on %2$s) is not in the tone of the %3$s popup.', $icon, $cbg ?? 'transparent', $bg), 'fix' => 'A round button in the popup colour with a light (on dark) or dark (on light) icon and a thin outline.'];
        }
      }
    }
    // the close button never sits on the content
    if (!(($settings['hide_close_btn'] ?? '0') === '1')) {
      $box = (array) ($design['popup_padding'] ?? []);
      $padTop = (float) ($box['top'] ?? 0);
      $top = (float) ($design['popup_close_position_top'] ?? -12);
      $size = (float) ($design['popup_close_bg_size'] ?? 30);
      if (($design['popup_close_corner'] ?? '') === '1') {
        $need = max(0, $top) + $size + 8;
        if ($top >= 0 && $padTop < $need) {
          if ($fix) {
            $box['top'] = (string) (int) ceil($need);
            $box['top_unit'] = 'px';
            $design['popup_padding'] = $box;
            $designChanged = true;
            $fixed[] = sprintf('Top padding %1$dpx → %2$dpx: the content starts below the close button.', (int) $padTop, (int) ceil($need));
          } else {
            $issues[] = ['what' => 'The close button can sit over the first line.', 'fix' => sprintf('Top padding at least %dpx.', (int) ceil($need))];
          }
        }
      } elseif ($top + $size > 8) {
        $issues[] = ['what' => 'The close button sits inside the content box: on phones it can cover the end of the first line.', 'fix' => 'Put it in the card corner (popups-style design popup_close_corner "1" with popup_close_position_top / right 12 and a top padding of 52px or more), or give the first element right padding.'];
      }
    }
    // a phone is 390px wide
    $w = self::px($design['popup_width'] ?? null, $design['popup_width_unit'] ?? 'px');
    if ($w !== null && $w > self::PHONE && ($design['popup_width_unit'] ?? 'px') !== 'percent') {
      $maxOk = ($design['popup_max_width_select'] ?? '') === 'manual' && (($design['popup_max_width_unit'] ?? '') === 'percent' && (float) ($design['popup_max_width'] ?? 100) <= 100 || (($design['popup_max_width_unit'] ?? 'px') === 'px' && (float) ($design['popup_max_width'] ?? 9999) <= self::PHONE));
      if (!$maxOk) {
        if ($fix) {
          $design['popup_max_width_select'] = 'manual';
          $design['popup_max_width'] = '92';
          $design['popup_max_width_unit'] = 'percent';
          $designChanged = true;
          $fixed[] = sprintf('Width %dpx with no limit: max width set to 92%% so it fits a phone.', (int) $w);
        } else {
          $issues[] = ['what' => sprintf('The popup is %dpx wide with no max width: wider than a phone.', (int) $w), 'fix' => 'Set its max width to 92%.'];
        }
      }
    }
    if (!$cta) {
      $issues[] = ['what' => 'No call to action: no form and no button that does something.', 'fix' => 'Add a form or a button with a link (popups-content / blocks-insert).'];
    }
    if (!$bgKnown) {
      $issues[] = ['what' => 'The background is an image or a gradient: the contrast could not be measured.', 'fix' => 'Open the phone and desktop previews and check that every text reads well.'];
    }
    foreach (self::selectorIssues((string) ($settings['custom_css'] ?? ''), 'popup', $id) as $x) {
      $issues[] = $x;
    }
    // save what was fixed
    if ($fix) {
      foreach ($fields as $key => $f) {
        if ($f['changed']) {
          $wpdb->update("{$wpdb->prefix}ppsgen_popup_fields", ['settings' => wp_json_encode($f['s'])], ['popup_id' => $id, 'fkey' => $key]);
        }
      }
      if ($designChanged) {
        $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['design' => wp_json_encode($design)], ['id' => $id]);
      }
    }
    return ['ok' => !$issues, 'background' => $bgKnown ? $bg : null, 'fixed' => $fixed, 'issues' => $issues];
  }

  /* ---------------------------------------------------------------- forms */

  public static function form(int $id, bool $fix = true, ?string $context = null): array
  {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare("SELECT id, design, settings FROM {$wpdb->prefix}ppsgen_forms WHERE id = %d", $id), ARRAY_A);
    if (!$row) {
      return ['ok' => false, 'issues' => [['what' => 'not_found', 'fix' => '']], 'fixed' => []];
    }
    $d = CesAiCesPpsgen::json($row['design']);
    $issues = [];
    $fixed = [];
    $changed = false;
    $base = $context ?? '#ffffff';
    $fbg = self::hex($d['form_background'] ?? '#ffffff', $base) ?? $base;
    $inBg = self::hex($d['finput_background'] ?? '#f5f5f5', $fbg) ?? $fbg;
    $inText = self::hex($d['finput_font_color'] ?? '#000000', $inBg) ?? '#000000';
    $place = self::hex($d['fplace_font_color'] ?? '#919191', $inBg) ?? '#919191';
    $labelC = self::hex($d['label_font_color'] ?? '#000000', $fbg) ?? '#000000';
    $sBg = self::hex($d['submit_background'] ?? '#eeeeee', $fbg) ?? $fbg;
    $sText = self::hex($d['submit_font_color'] ?? '#333333', $sBg) ?? '#333333';
    $set = function (string $k, string $v) use (&$d, &$changed) {
      $d[$k] = $v;
      $changed = true;
    };
    // the fields in the tone of the background: dark fields on a dark form, light on a light one
    $mismatch = (self::dark($fbg) && CesAiBlankPpsgen::lum($inBg) > 0.6) || (!self::dark($fbg) && CesAiBlankPpsgen::lum($fbg) > 0.6 && self::dark($inBg));
    if ($mismatch) {
      if ($fix) {
        $toneBg = self::dark($fbg) ? CesAiBlankPpsgen::mix($fbg, '#ffffff', 0.1) : CesAiBlankPpsgen::mix($fbg, '#000000', 0.03);
        $toneText = self::readable($toneBg, self::dark($fbg) ? '#ffffff' : '#111111', 7);
        $set('finput_background', $toneBg);
        $set('finput_font_color', $toneText);
        $set('fplace_font_color', self::readable($toneBg, CesAiBlankPpsgen::mix($toneText, $toneBg, 0.4), 3.2));
        $set('finput_border_color', CesAiBlankPpsgen::mix($toneText, $toneBg, 0.72));
        $set('label_font_color', self::readable($fbg, $toneText));
        $set('form_font_color', self::readable($fbg, $toneText));
        $set('radcheck_font_color', self::readable($fbg, $toneText));
        $fixed[] = sprintf('Fields %1$s on the %2$s background → %3$s with %4$s text, in the tone of the background.', $inBg, $fbg, $toneBg, $toneText);
        $inBg = $toneBg;
        $inText = $toneText;
        $place = (string) $d['fplace_font_color'];
        $labelC = (string) $d['label_font_color'];
      } else {
        $issues[] = ['what' => sprintf('The fields (%1$s) are not in the tone of the background (%2$s).', $inBg, $fbg), 'fix' => self::dark($fbg) ? 'Dark fields with light text on a dark background.' : 'Light fields with dark text on a light background.'];
      }
    }
    foreach ([['finput_font_color', $inText, $inBg, 4.5, 'Field text'], ['fplace_font_color', $place, $inBg, 3.0, 'Placeholder'], ['label_font_color', $labelC, $fbg, 4.5, 'Labels'], ['submit_font_color', $sText, $sBg, 4.5, 'Button text']] as [$k, $c, $on, $need, $what]) {
      if (self::ratio($c, $on) < $need) {
        $new = self::readable($on, $c, $need);
        if ($fix) {
          $set($k, $new);
          if ($k === 'submit_font_color') {
            $set('submit_font_color_hover', $new);
          }
          $fixed[] = sprintf('%1$s %2$s → %3$s (contrast %4$s:1 → %5$s:1 on %6$s).', $what, $c, $new, self::ratio($c, $on), self::ratio($new, $on), $on);
        } else {
          $issues[] = ['what' => sprintf('%1$s: contrast %2$s:1 on %3$s.', $what, self::ratio($c, $on), $on), 'fix' => sprintf('Use %s.', $new)];
        }
      }
    }
    if (self::ratio($sBg, $fbg) < 1.5) {
      $issues[] = ['what' => sprintf('The send button (%1$s) hardly stands out from the form background (%2$s).', $sBg, $fbg), 'fix' => 'Give the button the brand colour (forms-update design submit_background) with at least 3:1 against the background.'];
    }
    foreach (['finput_font_size' => 15, 'submit_font_size' => 15] as $k => $min) {
      $size = self::px($d[$k] ?? '14', $d[$k . '_unit'] ?? 'px');
      if ($size !== null && $size < self::MIN_TEXT) {
        if ($fix) {
          $set($k, (string) $min);
          $set($k . '_unit', 'px');
          $fixed[] = sprintf('%1$s %2$spx → %3$dpx.', $k === 'submit_font_size' ? 'Button text' : 'Field text', $size, $min);
        } else {
          $issues[] = ['what' => sprintf('%1$s is %2$spx.', $k, $size), 'fix' => 'At least 14px.'];
        }
      }
    }
    $types = [];
    foreach ((array) $wpdb->get_col($wpdb->prepare("SELECT settings FROM {$wpdb->prefix}ppsgen_form_fields WHERE form_id = %d", $id)) as $fs) {
      $types[] = (string) (CesAiCesPpsgen::json($fs)['field_type'] ?? '');
    }
    if (!in_array('submit', $types, true)) {
      $issues[] = ['what' => 'The form has no send button.', 'fix' => 'Add one (forms-fields).'];
    }
    if (count(array_diff($types, ['submit', 'title', 'description', 'divider', ''])) === 0) {
      $issues[] = ['what' => 'The form has no fields to fill.', 'fix' => 'Add at least an email field (forms-fields).'];
    }
    if ($context === null) {
      foreach (self::selectorIssues((string) (CesAiCesPpsgen::json($row['settings'])['custom_css'] ?? ''), 'form', $id) as $x) {
        $issues[] = $x;
      }
    }
    if ($fix && $changed) {
      $wpdb->update("{$wpdb->prefix}ppsgen_forms", ['design' => wp_json_encode($d)], ['id' => $id]);
    }
    return ['ok' => !$issues, 'background' => $fbg, 'fixed' => $fixed, 'issues' => $issues];
  }

  /* ---------------------------------------------------------------- emails */

  public static function emailStep(int $stepId, bool $fix = true): array
  {
    global $wpdb;
    $fixed = [];
    // the email's own blocks: a button without a background reads as a plain link, small text gets readable
    $tpl = (int) $wpdb->get_var($wpdb->prepare("SELECT c.template_id FROM {$wpdb->prefix}ppsgen_eca_chain_step s JOIN {$wpdb->prefix}ppsgen_eca_chains c ON c.id = s.chain_id WHERE s.id = %d", $stepId));
    $accent = CesAiCampaignsPpsgen::templateAccent($tpl);
    $look = CesAiCampaignsPpsgen::emailLook($accent);
    $pending = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id, type, settings FROM {$wpdb->prefix}ppsgen_eca_fields WHERE owner_type = 'chain_step' AND owner_id = %d", $stepId), ARRAY_A) as $r) {
      $st = CesAiCesPpsgen::json($r['settings']);
      $type = (string) ($st['field_type'] ?? $r['type']);
      $was = $st;
      $local = [];
      if ($type === 'button' && self::hex($st['background'] ?? '') === null) {
        $st = array_merge($st, $look['button']);
        $local[] = sprintf('Button “%s” looked like a plain link: Brand kit colours and padding added.', mb_substr((string) ($st['button_text'] ?? ''), 0, 40));
      } elseif ($type === 'button' && $accent && self::distance((string) self::hex($st['background']), $accent) > 60) {
        $local[] = sprintf('Button “%1$s” %2$s → %3$s: one accent with the template.', mb_substr((string) ($st['button_text'] ?? ''), 0, 40), (string) self::hex($st['background']), $accent);
        $st['background'] = $accent;
        $st['border_color'] = $accent;
        $st['font_color'] = $look['button']['font_color'];
      } elseif ($type === 'button' && self::ratio(self::hex($st['font_color'] ?? '#ffffff') ?? '#ffffff', (string) self::hex($st['background'])) < 4.5) {
        $st['font_color'] = self::readable((string) self::hex($st['background']), self::hex($st['font_color'] ?? '') ?? null);
        $local[] = sprintf('Button “%1$s” text → %2$s for contrast.', mb_substr((string) ($st['button_text'] ?? ''), 0, 40), $st['font_color']);
      }
      $min = $type === 'title' ? self::MIN_TITLE : self::MIN_TEXT;
      if (in_array($type, ['title', 'textarea', 'button'], true) && ($size = self::px($st['font_size'] ?? null, $st['font_size_unit'] ?? 'px')) !== null && $size < $min) {
        $st['font_size'] = (string) ($type === 'title' ? self::MIN_TITLE : 16);
        $st['font_size_unit'] = 'px';
        $local[] = sprintf('%1$s %2$spx → %3$spx.', ucfirst($type === 'textarea' ? 'text' : $type), $size, $st['font_size']);
      }
      if ($st !== $was && $fix) {
        $wpdb->update("{$wpdb->prefix}ppsgen_eca_fields", ['settings' => wp_json_encode($st)], ['id' => (int) $r['id']]);
        $fixed = array_merge($fixed, $local);
      } elseif ($st !== $was) {
        foreach ($local as $m) {
          $pending[] = ['what' => $m, 'fix' => 'Run design-check with fix to correct it.'];
        }
      }
    }
    $html = CesAiCesPpsgen::eca() ? CesAiCesPpsgen::eca()->generateStepHtmlOnSaving($stepId, false) : '';
    if (!is_string($html) || $html === '') {
      return ['ok' => false, 'issues' => [['what' => 'This email has no content yet.', 'fix' => 'Write its content.']], 'fixed' => []];
    }
    $issues = [];
    if (stripos($html, '[unsubscribe_url]') === false && !preg_match('/unsubscrib/i', $html)) {
      $issues[] = ['what' => 'No unsubscribe link.', 'fix' => 'Use an email template with the Unsubscribe element (email-templates-create or the default template); marketing email must have one.'];
    }
    $links = 0;
    if (preg_match_all('/<a\s[^>]*href=["\']([^"\']+)["\']/i', $html, $m)) {
      foreach ($m[1] as $u) {
        if ($u !== '#' && stripos($u, 'unsubscribe') === false && stripos($u, 'mailto:') === false) {
          $links++;
        }
      }
    }
    if (!$links) {
      $issues[] = ['what' => 'No call to action: the email has no link or button.', 'fix' => 'Add a button with a link.'];
    }
    // styles written inline on elements that hold text themselves: text on its own background, small text
    $small = 0;
    if (preg_match_all('/<([a-z0-9]+)\b[^>]*\bstyle=["\']([^"\']*)["\'][^>]*>\s*([^<\s][^<]*)/i', $html, $sm, PREG_SET_ORDER)) {
      foreach ($sm as $one) {
        $st = $one[2];
        $text = trim(html_entity_decode($one[3]));
        if ($text === '' || stripos($text, '[unsubscribe') !== false) {
          continue;
        }
        $c = self::firstColour(self::decl($st, 'color'));
        $b = self::firstColour(self::decl($st, 'background-color') ?? self::decl($st, 'background'));
        if ($c && $b && self::ratio($c, $b) < 4.5) {
          $issues[] = ['what' => sprintf('“%1$s”: text %2$s on %3$s, contrast %4$s:1.', mb_substr($text, 0, 30), $c, $b, self::ratio($c, $b)), 'fix' => sprintf('Use %s for that text.', self::readable($b, $c))];
        }
        $fs = self::decl($st, 'font-size');
        if ($fs && preg_match('/^([\d.]+)px/', $fs, $mm) && (float) $mm[1] < 13) {
          $small++;
        }
      }
    }
    if ($small > 4) {
      $issues[] = ['what' => sprintf('%d places use text under 13px.', $small), 'fix' => 'Use at least 14px for the body text (footers may be 12–13px).'];
    }
    $issues = array_values(array_unique(array_merge($pending, $issues), SORT_REGULAR));
    return ['ok' => !$issues, 'fixed' => $fixed, 'issues' => $issues];
  }

  /* ---------------------------------------------------------------- previews and the answer */

  public static function previewUrls(string $kind, int $id): array
  {
    $base = admin_url('admin-post.php?action=ppsgen_ai_preview&kind=' . rawurlencode($kind) . '&id=' . $id);
    return ['desktop' => $base, 'phone' => $base . '&device=phone'];
  }

  /** The check of one object: kind popup | form | email (a step) | newsletter | automation */
  public static function check(string $kind, int $id, bool $fix = true): array
  {
    $out = ['kind' => $kind, 'id' => $id];
    if ($kind === 'popup') {
      $r = self::popup($id, $fix);
      $out += $r + ['preview' => self::previewUrls('popup', $id)];
    } elseif ($kind === 'form') {
      $r = self::form($id, $fix);
      $out += $r + ['preview' => self::previewUrls('form', $id)];
    } elseif ($kind === 'email') {
      $r = self::emailStep($id, $fix);
      $out += $r + ['preview' => self::previewUrls('email', $id)];
    } elseif ($kind === 'newsletter' || $kind === 'automation') {
      global $wpdb;
      $steps = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_eca_chain_step WHERE chain_id = %d ORDER BY step_order LIMIT 6", $id)));
      $issues = [];
      $previews = [];
      $fixedAll = [];
      foreach ($steps as $i => $sid) {
        $r = self::emailStep($sid, $fix);
        foreach ($r['fixed'] as $x) {
          $fixedAll[] = (count($steps) > 1 ? sprintf('Email %d: ', $i + 1) : '') . $x;
        }
        foreach ($r['issues'] as $x) {
          $x['what'] = (count($steps) > 1 ? sprintf('Email %d: ', $i + 1) : '') . $x['what'];
          $issues[] = $x;
        }
        $previews[] = ['step_id' => $sid] + self::previewUrls('email', $sid);
      }
      $out += ['ok' => !$issues, 'fixed' => $fixedAll, 'issues' => $issues, 'preview' => count($previews) === 1 ? array_diff_key($previews[0], ['step_id' => 1]) : $previews];
    } else {
      $out += ['ok' => true, 'fixed' => [], 'issues' => []];
    }
    if (!empty($out['issues'])) {
      $out['next'] = self::NEXT;
    }
    return $out;
  }

  // The object a tool answered about: [kind, id] or null
  public static function objectOf(string $tool, array $res, array $object): ?array
  {
    $type = (string) ($object['type'] ?? '');
    $id = (int) ($object['id'] ?? 0);
    if (!empty($res['popup_id'])) {
      return ['popup', (int) $res['popup_id']];
    }
    if (in_array($type, ['popup', 'form', 'newsletter', 'automation'], true) && $id) {
      return [$type, $id];
    }
    if (!empty($res['form_id'])) {
      return ['form', (int) $res['form_id']];
    }
    if (strpos($tool, 'automations-') === 0 && !empty($res['automation_id'])) {
      return ['automation', (int) $res['automation_id']];
    }
    return null;
  }

  /** Adds design_check and preview to the answer of a design tool */
  public static function attach(string $tool, array $res, array $object): array
  {
    if (!in_array($tool, self::TOOLS, true)) {
      return $res;
    }
    $o = self::objectOf($tool, $res, $object);
    if (!$o) {
      return $res;
    }
    $c = self::check($o[0], $o[1], true);
    $res['design_check'] = array_intersect_key($c, array_flip(['ok', 'fixed', 'issues', 'next']));
    if (!empty($c['preview'])) {
      $res['preview'] = $c['preview'];
    }
    return $res;
  }

  /* ---------------------------------------------------------------- the preview page */

  /** A preview link without the right to see it: on to the theme's 404 page (the front end renders it) */
  public static function notFound(): void
  {
    wp_safe_redirect(add_query_arg('ces_ai_preview', '404', home_url('/')), 302);
    exit();
  }

  public static function notFoundPage(): void
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only marks the page as not found
    if (!isset($_GET['ces_ai_preview'])) {
      return;
    }
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    nocache_headers();
  }

  /** The preview of a popup, form or email that no longer exists: a short page instead of an empty frame */
  protected static function gonePage(string $kind): void
  {
    $text = [
      'popup' => __('This popup no longer exists.', 'popup-by-supsystic'),
      'form' => __('This form no longer exists.', 'popup-by-supsystic'),
      'email' => __('This email no longer exists.', 'popup-by-supsystic'),
    ];
    status_header(404);
    echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html__('Preview', 'popup-by-supsystic') . '</title><style>html,body{height:100%;margin:0}body{display:grid;place-items:center;padding:24px;box-sizing:border-box;background:#eef0f4;color:#4b5263;font:16px/1.5 -apple-system,Segoe UI,Roboto,sans-serif;text-align:center}.g{max-width:340px}.i{display:grid;place-items:center;width:64px;height:64px;margin:0 auto 16px;border-radius:18px;background:#e1e4ec;color:#8a93a3;font-size:30px}b{display:block;color:#1f2433;font-size:20px}</style></head><body><div class="g"><div class="i" aria-hidden="true">&#8856;</div><b>' . esc_html($text[$kind] ?? __('Nothing to preview.', 'popup-by-supsystic')) . '</b></div></body></html>';
    exit();
  }

  public static function previewPage(): void
  {
    if (!current_user_can('manage_options')) {
      self::notFound();
    }
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only page for administrators
    $kind = sanitize_key((string) ($_GET['kind'] ?? ''));
    $id = (int) ($_GET['id'] ?? 0);
    $device = sanitize_key((string) ($_GET['device'] ?? ''));
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    nocache_headers();
    header('Content-Type: text/html; charset=utf-8');
    // the page runs the item's own scripts in a sandbox (an origin of its own): nothing in it can act as the administrator
    header('Content-Security-Policy: sandbox allow-scripts');
    if ($device === 'phone') {
      $src = add_query_arg(['action' => 'ppsgen_ai_preview', 'kind' => $kind, 'id' => $id, 'device' => 'frame'], admin_url('admin-post.php'));
      $desk = add_query_arg(['action' => 'ppsgen_ai_preview', 'kind' => $kind, 'id' => $id], admin_url('admin-post.php'));
      echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html__('Phone preview', 'popup-by-supsystic') . '</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;gap:14px;background:#1c1f2e;font:14px -apple-system,Segoe UI,Roboto,sans-serif;color:#c9cde6}.ph{width:390px;height:844px;border:12px solid #0b0d18;border-radius:44px;overflow:hidden;background:#fff;box-shadow:0 30px 80px rgba(0,0,0,.45)}.ph iframe{width:100%;height:100%;border:0}a{color:#a5b4fc}</style></head><body><div><div class="ph"><iframe src="' . esc_url($src) . '"></iframe></div><p style="text-align:center">390 × 844 · <a href="' . esc_url($desk) . '">' . esc_html__('Desktop preview', 'popup-by-supsystic') . '</a></p></div></body></html>';
      exit();
    }
    if ($kind === 'email') {
      $html = CesAiCesPpsgen::eca() ? (string) CesAiCesPpsgen::eca()->generateStepHtmlOnSaving($id, false) : '';
      if ($html === '') {
        self::gonePage('email');
      }
      require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/brandkit.php';
      // a preview: merge tags read as a sample contact
      echo str_replace(['{{contact.first_name|there}}', '{{contact.first_name}}'], ['Anna', 'Anna'], CesBrandKitPpsgen::fillEmailFooter($html)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the email's own HTML, for its administrator
      exit();
    }
    $res = in_array($kind, ['popup', 'form'], true) ? self::renderParts($kind, $id) : null;
    if (!is_array($res) || empty($res['html'])) {
      self::gonePage($kind);
    }
    $styles = '';
    foreach ((array) ($res['styles'] ?? []) as $src) {
      $styles .= '<link rel="stylesheet" href="' . esc_url($src) . '">';
    }
    // the sandboxed page has an origin of its own, so a font from the site would need CORS: the plugin's icon font
    // (close buttons, icons) comes inline, the same files ppsgen.frontend.css names, and wins over that one
    foreach (['FAPPSGEN' => ['fa-regular-400-ppsgen.woff2', 400], 'FAPPSGEN9' => ['fa-solid-900-ppsgen.woff2', 900]] as $family => $font) {
      $bin = @file_get_contents(PPSGEN_PLUGIN_DIR . 'public/assets/fonts/' . $font[0]); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a font file of this plugin
      if ($bin) {
        $styles .= "<style>@font-face{font-family:'" . $family . "';font-style:normal;font-weight:" . $font[1] . ";src:url(data:font/woff2;base64," . base64_encode($bin) . ") format('woff2')}</style>";
      }
    }
    $scripts = '';
    foreach ((array) ($res['scripts'] ?? []) as $src) {
      $scripts .= '<script src="' . esc_url($src) . '" defer></script>';
    }
    $mock = '<style>html,body{margin:0;background:#eef0f4}body{font:15px/1.5 -apple-system,Segoe UI,Roboto,sans-serif}#ppsgenAiMock{position:fixed;inset:0;z-index:-1;color:#8a93a3}#ppsgenAiMock header{height:64px;background:#fff;border-bottom:1px solid #e3e6ec}#ppsgenAiMock .h{margin:56px 6% 0;max-width:520px}#ppsgenAiMock .h b{display:block;height:34px;width:80%;border-radius:8px;background:#d3d8e2;margin-bottom:16px}#ppsgenAiMock .h i{display:block;height:12px;border-radius:6px;background:#e1e5ec;margin:10px 0}.ppsgenAiFormBox{min-height:100vh;display:grid;place-items:center;padding:24px;box-sizing:border-box}</style><div id="ppsgenAiMock"><header></header><div class="h"><b></b><i></i><i style="width:70%"></i><i style="width:55%"></i></div></div>';
    $body = $kind === 'form' ? '<div class="ppsgenAiFormBox"><div style="width:100%;max-width:560px">' . $res['html'] . '</div></div>' : $res['html'];
    echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html__('Preview', 'popup-by-supsystic') . '</title>' . $styles . '<style>' . HelperPpsgen::cssSafe((string) $res['css']) . '</style></head><body>' . $mock . $body . $scripts . ($res['inline_scripts'] ?? '') . '</body></html>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CES's own preview parts
    exit();
  }
}

add_action('admin_post_ppsgen_ai_preview', ['CesAiDesignPpsgen', 'previewPage']);
// signed out, or not an administrator: the site's own 404 page — nothing points at wp-admin or the sign-in page
add_action('admin_post_nopriv_ppsgen_ai_preview', ['CesAiDesignPpsgen', 'notFound']);
add_action('template_redirect', ['CesAiDesignPpsgen', 'notFoundPage'], 0);

$S = 'CesAiSchemaPpsgen';
CesAiPpsgen::add('design-check', [
  'module' => 'popups',
  'label' => 'Check a design',
  'description' => 'Checks the design of a popup, form or email (a newsletter, an automation, or one email step): contrast by WCAG (4.5:1, large text 3:1), text at least 14px and titles 22px, form fields in the tone of the background (dark fields with light text on a dark popup), a visible close button, nothing wider than a phone (390px), no empty elements, a call to action, and the unsubscribe link of emails. It fixes what it safely can (fix, default true) and lists the rest with what to do, plus preview links for desktop and phone. Tools that make or change designs already answer with it.',
  'input' => [
    'kind' => $S::enum(['popup', 'form', 'email', 'newsletter', 'automation'], 'What to check (email = one email step).'),
    'id' => $S::int('Its id (for email: the step id).'),
    'fix' => $S::bool('Fix what can be fixed safely (default true).'),
  ],
  'required' => ['kind', 'id'],
  'kind' => 'write',
  'run' => function ($a) {
    $c = CesAiDesignPpsgen::check((string) $a['kind'], (int) $a['id'], !isset($a['fix']) || !empty($a['fix']));
    $c['summary'] = !empty($c['issues'])
      ? sprintf(_n('Design check: %d issue to fix.', 'Design check: %d issues to fix.', count($c['issues']), 'popup-by-supsystic'), count($c['issues']))
      : (!empty($c['fixed']) ? sprintf(_n('Design check: %d thing fixed, nothing left.', 'Design check: %d things fixed, nothing left.', count($c['fixed']), 'popup-by-supsystic'), count($c['fixed'])) : __('Design check: all good.', 'popup-by-supsystic'));
    return $c;
  },
]);
