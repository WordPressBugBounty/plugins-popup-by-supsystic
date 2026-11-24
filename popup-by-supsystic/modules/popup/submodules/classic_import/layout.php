<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The layout of a Classic PopUp template, read from its HTML and CSS, in the terms of the CES 12-column grid.
 *
 * Every Classic template is built the same way: a shell with up to two side-by-side boxes (ppsPopupInner + ppsRightCol,
 * ppsPopupLeftCol + ppsPopupRightCol, …) sized in percent, holding the same parts: pictures (bg_img_N), the label,
 * texts txt_N, the subscribe form, social buttons, a foot note and buttons. The Classic templates are a closed set,
 * so this reads them as they are: which box each part sits in, how wide the boxes are, which background slot paints a
 * box, and whether the form fields stand in one line.
 */
class ClassicImportLayoutPpsgen
{
  /** @var array class => CSS declarations of the rules that end with that class (no @media variants) */
  protected $rules = [];
  /** @var array all [selector, body] pairs */
  protected $all = [];
  /** @var array class => the other classes of the elements that carry it (ppsPopupLabel => ppsPopupListsLabel, …) */
  protected $co = [];
  /** @var array class => how many elements carry it (a class on one element only shares its rules with the others there) */
  protected $uses = [];
  /** @var string the background colour of the box right around the label (Nature: a dark see-through plate) */
  public $labelBg = '';
  /** @var string the label's text alignment as the browser gets it: its own rule, else the nearest box that sets one */
  public $labelAlign = '';

  public function __construct(string $css)
  {
    $css = (string) preg_replace(['~/\*.*?\*/~s', '/\{\{.*?\}\}/s', '/\{%.*?%\}/s'], '', $css);
    $css = $this->stripMedia($css);
    if (preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER)) {
      foreach ($m as $rule) {
        foreach (explode(',', $rule[1]) as $sel) {
          $sel = trim($sel);
          if ($sel === '' || strpos($sel, '[data-') !== false) {
            continue;
          }
          $this->all[] = [$sel, $rule[2]];
          if (preg_match('/\.([A-Za-z0-9_-]+)\s*$/', $sel, $c)) {
            $this->rules[$c[1]] = ($this->rules[$c[1]] ?? '') . ';' . $rule[2];
          }
        }
      }
    }
  }

  /** CSS without its @media blocks (the narrow-screen variants: CES has its own mobile columns) */
  protected function stripMedia(string $css): string
  {
    $out = '';
    $len = strlen($css);
    $i = 0;
    while ($i < $len) {
      $at = stripos($css, '@media', $i);
      if ($at === false) {
        $out .= substr($css, $i);
        break;
      }
      $out .= substr($css, $i, $at - $i);
      $open = strpos($css, '{', $at);
      if ($open === false) {
        break;
      }
      $depth = 0;
      for ($j = $open; $j < $len; $j++) {
        if ($css[$j] === '{') {
          $depth++;
        } elseif ($css[$j] === '}' && --$depth === 0) {
          break;
        }
      }
      $i = $j + 1;
    }
    return $out;
  }

  /** The first width in percent of a class (the [if …] branch of a Classic rule comes first) */
  public function widthOf(string $class): ?float
  {
    $body = $this->rules[$class] ?? '';
    if ($body !== '' && preg_match('/(?<![\w-])width\s*:\s*(\d+(?:\.\d+)?)%/i', $body, $m)) {
      return (float) $m[1];
    }
    // A box sized in pixels (Winter Sale: a 234px picture part) as a share of the popup width
    if ($body !== '' && $this->popupWidth > 0 && preg_match('/(?<![\w-])width\s*:\s*(\d+)px/i', $body, $m)) {
      return round((int) $m[1] * 100 / $this->popupWidth, 1);
    }
    return null;
  }

  /** @var int the Classic popup width in pixels (0 when it is in percent) */
  protected $popupWidth = 0;

  /** The background slot a class is painted with */
  public function slotOf(string $class): ?int
  {
    $body = $this->rules[$class] ?? '';
    return $body !== '' && preg_match('/\[bg_(?:color|img)_(\d)\]/', $body, $m) ? (int) $m[1] : null;
  }

  /** A CSS value of a class as written, up to the semicolon (keeps url("[bg_img_N]") and slot tags) */
  public function rawValueOf(string $class, string $prop): string
  {
    $body = $this->rules[$class] ?? '';
    return $body !== '' && preg_match('/(?<![\w-])' . preg_quote($prop, '/') . '\s*:\s*([^;
]+)/i', $body, $m) ? trim(str_replace('!important', '', $m[1])) : '';
  }

  /** A value the popup shell itself sets ("#ppsPopupShell_[ID] { color: #fff }"), the last rule wins */
  public function shellValue(string $prop): string
  {
    $found = '';
    foreach ($this->all as [$sel, $body]) {
      if (preg_match('/^(#ppsPopupShell_\[ID\]|\.ppsPopupShell)$/', $sel) && preg_match('/(?<![\w-])' . preg_quote($prop, '/') . '\s*:\s*([^;\[
]+)/i', $body, $m)) {
        $found = trim(str_replace('!important', '', $m[1]));
      }
    }
    return $found;
  }

  /** Every background slot a class's rule uses */
  public function slotsOf(string $class): array
  {
    $body = $this->rules[$class] ?? '';
    return $body !== '' && preg_match_all('/\[bg_(?:color|img)_(\d)\]/', $body, $m) ? array_values(array_unique(array_map('intval', $m[1]))) : [];
  }

  /**
   * A CSS value of a class (font-size, text-align, color, …). The template's own classes on the same element count
   * too (ppsPopupLabel ppsPopupListsLabel): the last rule that sets the property wins, as in the browser
   */
  public function valueOf(string $class, string $prop): string
  {
    // Co-classes only of a class that sits on one element: a shared class (ppsPopupTxt on every text) would mix the
    // rules of different texts
    $classes = ($this->uses[$class] ?? 0) === 1 ? array_merge([$class], $this->co[$class] ?? []) : [$class];
    $found = '';
    foreach ($this->all as [$sel, $body]) {
      if (!preg_match('/\.([A-Za-z0-9_-]+)\s*$/', $sel, $c) || !in_array($c[1], $classes, true)) {
        continue;
      }
      if (preg_match('/(?<![\w-])' . preg_quote($prop, '/') . '\s*:\s*(\[bg_color_\d\]|[^;\[
]+)/i', $body, $m)) {
        $found = trim(str_replace('!important', '', $m[1]));
      }
    }
    return $found;
  }

  /** The class whose rule paints a background slot with an image (a picture drawn by CSS, not by an <img>) */
  public function classWithImageSlot(int $slot): string
  {
    foreach ($this->rules as $class => $body) {
      if (strpos($body, '[bg_img_' . $slot . ']') !== false) {
        return $class;
      }
    }
    return '';
  }

  /**
   * How many form inputs stand in one line, and the submit button's share of the line (12ths, 0 = full line)
   * @return array [perLine, submitCols, floatLine (one floated field + floated submit share a line)]
   */
  public function formLine(): array
  {
    $per = 1;
    $submit = 0;
    foreach ($this->all as [$sel, $body]) {
      if (!preg_match('/ppsSubscribeShell\s+(input|\.ppsSubSelect)/', $sel) || preg_match('/submit|radio|checkbox|hidden|:/', $sel)) {
        continue;
      }
      if (preg_match('/(?<![\w-])width\s*:\s*calc\(\s*\(\s*100%[^)]*\)\s*\/\s*(\d)\s*\)/i', $body, $m)) {
        $per = max($per, (int) $m[1]);
      } elseif (preg_match('/(?<![\w-])width\s*:\s*(\d+(?:\.\d+)?)%/i', $body, $m) && (float) $m[1] > 0) {
        $w = (float) $m[1];
        $per = max($per, $w <= 34 ? 3 : ($w <= 51 ? 2 : 1));
      }
    }
    $floatField = false;
    $floatSubmit = false;
    foreach ($this->all as [$sel, $body]) {
      if (preg_match('/ppsSubscribeShell\s+input\[type=.?submit/', $sel) && strpos($sel, ':') === false
        && preg_match('/(?<![\w-])width\s*:\s*(\d+(?:\.\d+)?)%/i', $body, $m) && (float) $m[1] < 90) {
        $submit = max(2, min(12, (int) round((float) $m[1] * 12 / 100)));
        $floatSubmit = $floatSubmit || preg_match('/(?<![\w-])float\s*:\s*left/i', $body);
      } elseif (preg_match('/ppsSubscribeShell\s+input\[type=.?(text|email)/', $sel) && strpos($sel, ':') === false
        && preg_match('/(?<![\w-])float\s*:\s*left/i', $body) && preg_match('/(?<![\w-])max-width\s*:\s*\d+px/i', $body)) {
        $floatField = true;
      }
    }
    // A field of a fixed width and the submit both floated left stand in one line (Exclusive Listings, Eco Style)
    return [$per, $submit, $floatField && $floatSubmit];
  }

  /**
   * The side-by-side boxes of a template and the box of each part.
   * @return array ['cols' => [['class', 'w' (12ths), 'slot']], 'place' => [part => col index]]; one col = no split
   */
  public static function analyse(string $html, string $css, int $popupWidth = 0): array
  {
    $me = new self($css);
    $me->popupWidth = $popupWidth;
    $result = ['cols' => [['class' => '', 'w' => 12, 'slot' => null]], 'place' => [], 'me' => $me, 'bands' => [], 'inner' => false];
    if (trim($html) === '' || !class_exists('DOMDocument')) {
      return $result;
    }
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>');
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $xp = new DOMXPath($doc);
    foreach ($xp->query('//*[@class]') as $el) {
      $list = array_values(array_filter(preg_split('/\s+/', (string) $el->getAttribute('class')), static function ($c) {
        return $c !== '' && strpos($c, '[') === false;
      }));
      foreach ($list as $c) {
        $me->co[$c] = array_values(array_unique(array_merge($me->co[$c] ?? [], array_diff($list, [$c]))));
        $me->uses[$c] = ($me->uses[$c] ?? 0) + 1;
      }
    }

    // The plate around the label: its own (not slot) background colour
    foreach ($xp->query('//*[contains(concat(" ", normalize-space(@class), " "), " ppsPopupLabel ")]') as $label) {
      for ($el = $label; $el instanceof DOMElement && $me->labelAlign === ''; $el = $el->parentNode) {
        foreach (preg_split('/\s+/', (string) $el->getAttribute('class')) as $c) {
          $a = $c !== '' ? strtolower($me->valueOf($c, 'text-align')) : '';
          if (in_array($a, ['left', 'center', 'right'], true)) {
            $me->labelAlign = $a;
            break;
          }
        }
      }
      // The popup shell itself ("#ppsPopupShell_[ID] { text-align: center }") when no box sets it
      if ($me->labelAlign === '') {
        foreach ($me->all as [$sel, $body]) {
          if (preg_match('/^(#ppsPopupShell_\[ID\]|\.ppsPopupShell)$/', $sel) && preg_match('/(?<![\w-])text-align\s*:\s*(left|center|right)/i', $body, $m)) {
            $me->labelAlign = strtolower($m[1]);
          }
        }
      }
      $wrap = $label->parentNode;
      if ($wrap instanceof DOMElement && $wrap->hasAttribute('class')) {
        foreach (preg_split('/\s+/', (string) $wrap->getAttribute('class')) as $c) {
          $bg = $c !== '' && !preg_match('/^(ppsPopupInner|ppsPopupListsInner|ppsInnerTblContent|ppsPopupShell|ppsRightCol|ppsLeftCol)/', $c) ? $me->valueOf($c, 'background-color') : '';
          if (preg_match('/^(#[0-9a-f]{3,8}|rgba?\([0-9.,\s%]+\))$/i', $bg)) {
            $me->labelBg = $bg;
            break 2;
          }
        }
      }
    }

    // Boxes: a div with a width under 100% whose sibling is a box too
    $cols = [];
    foreach ($xp->query('//div[@class]') as $div) {
      $parent = $div->parentNode;
      $siblings = [];
      foreach ($parent->childNodes as $child) {
        if ($child instanceof DOMElement && $child->tagName === 'div' && $child->hasAttribute('class')) {
          $box = $me->box($child);
          // The part next to a pixel box that starts where it ends ("margin-left: 234px") takes the rest
          if ($box === null && $siblings && ($prev = end($siblings)) && $me->popupWidth > 0) {
            foreach (preg_split('/\s+/', (string) $child->getAttribute('class')) as $c) {
              if ($c !== '' && preg_match('/^(\d+)px$/', $me->valueOf($c, 'margin-left'), $ml) && abs((int) $ml[1] * 100 / $me->popupWidth - $prev[1]) < 2) {
                $box = [100 - $prev[1], $c];
                break;
              }
            }
          }
          // A box is a container of parts, not a part itself (a form, a text, a separator line); a box painted with a
          // picture slot is a picture column even when it holds nothing
          $inner = rawurldecode((string) $doc->saveHTML($child));
          if ($box !== null && !preg_match('/^(ppsSubscribeShell|ppsFootNote|ppsSm|ppsPopupLabel|ppsPopupTxt|ppsTxt\d)/', $box[1])
            && (preg_match('/\[(label|txt_\d|sub_form_start|sm_html|foot_note|bg_img_\d|btn_txt_\d|video_html)\]|ppsBtn_\d/', $inner)
              || preg_match('/\[bg_img_\d\]/', $me->rules[$box[1]] ?? ''))) {
            $siblings[] = [$child, $box[0], $box[1]];
          }
        }
      }
      if (count($siblings) >= 2 && $siblings[0][0] === $div) {
        $sum = array_sum(array_column($siblings, 1));
        if ($sum >= 70 && $sum <= 110) {
          $cols = $siblings;
          break;
        }
      }
    }
    // No boxes: texts standing side by side (Classy: a text 70% and a picture text 30%) are columns inside the popup,
    // the parts around them (label, form) keep the full width above and under them
    $inner = false;
    if (!$cols) {
      foreach ($xp->query('//div[@class]') as $div) {
        $siblings = [];
        foreach ($div->parentNode->childNodes as $child) {
          $box = $child instanceof DOMElement && $child->tagName === 'div' && $child->hasAttribute('class') ? $me->box($child) : null;
          if ($box !== null && preg_match('/^ppsPopupTxt_?\d/', $box[1]) && preg_match('/\[txt_\d\]/', rawurldecode((string) $doc->saveHTML($child)))) {
            $siblings[] = [$child, $box[0], $box[1]];
          }
        }
        if (count($siblings) >= 2 && $siblings[0][0] === $div) {
          $sum = array_sum(array_column($siblings, 1));
          if ($sum >= 70 && $sum <= 110) {
            $cols = $siblings;
            $inner = true;
            break;
          }
        }
      }
    }
    // One panel floated to a side over the picture (Nature, Business: the text and the form in a dark or light panel
    // on the right): an empty column and the panel column, the panel keeps its own background
    if (!$cols) {
      foreach ($xp->query('//div[@class]') as $div) {
        $box = $me->box($div);
        if ($box === null || preg_match('/^(ppsSubscribeShell|ppsFootNote|ppsSm|ppsPopupLabel|ppsPopupTxt|ppsTxt\d|ppsPopupInner|ppsPopupListsInner|ppsInnerTblContent)/', $box[1])) {
          continue;
        }
        $float = strtolower($me->valueOf($box[1], 'float'));
        if (!in_array($float, ['left', 'right'], true) || !preg_match('/\[(txt_\d|sub_form_start)\]/', rawurldecode((string) $doc->saveHTML($div)))) {
          continue;
        }
        $spacer = [$doc->createElement('div'), 100 - $box[0], ''];
        $cols = $float === 'right' ? [$spacer, [$div, $box[0], $box[1]]] : [[$div, $box[0], $box[1]], $spacer];
        $inner = true;
        break;
      }
    }
    $result['bands'] = $me->bands($doc, $xp, array_column($cols, 2));
    if (!$cols) {
      return $result;
    }
    $out = [];
    $used = 0;
    foreach ($cols as $i => [$node, $w, $class]) {
      $n = $i === count($cols) - 1 ? 12 - $used : max(2, min(10, (int) round($w * 12 / 100)));
      $used += $n;
      $out[] = ['class' => $class, 'w' => $n, 'slot' => $class !== '' ? $me->slotOf($class) : null, 'node' => $node,
        'bg' => $inner && $class !== '' ? $me->valueOf($class, 'background-color') : ''];
    }
    // Which box holds each part
    $place = [];
    $parts = [
      'label' => '[label]',
      'form' => '[sub_form_start]',
      'sm' => '[sm_html]',
      'foot' => '[foot_note]',
      'video' => '[video_html]',
    ];
    foreach ($out as $i => $col) {
      $text = rawurldecode($col["node"]->textContent . " " . $doc->saveHTML($col["node"]));
      foreach ($parts as $part => $marker) {
        if (!isset($place[$part]) && strpos($text, $marker) !== false) {
          $place[$part] = $i;
        }
      }
      if (preg_match_all('/\[txt_(\d)\]/', $text, $m)) {
        foreach ($m[1] as $n) {
          $place['txt_' . $n] = $place['txt_' . $n] ?? $i;
        }
      }
      if (preg_match_all('/ppsBtn_(\d)|\[btn_txt_(\d)\]/', $text, $m)) {
        foreach (array_filter(array_merge($m[1], $m[2]), 'strlen') as $n) {
          $place['btn_' . $n] = $place['btn_' . $n] ?? $i;
        }
      }
      if (preg_match_all('/\[bg_img_(\d)\]/', $text, $m)) {
        foreach ($m[1] as $n) {
          $place['img_' . $n] = $place['img_' . $n] ?? $i;
        }
      }
      // Pictures drawn by CSS on an element of this box
      foreach ($xp->query('.//*[@class]', $col['node']) as $el) {
        foreach (preg_split('/\s+/', (string) $el->getAttribute('class')) as $c) {
          if ($c !== '' && preg_match('/\[bg_img_(\d)\]/', $me->rules[$c] ?? '', $m)) {
            $place['img_' . $m[1]] = $place['img_' . $m[1]] ?? $i;
          }
        }
      }
    }
    foreach ($out as $i => $col) {
      unset($out[$i]['node']);
    }
    return ['cols' => $out, 'place' => $place, 'me' => $me, 'bands' => $result['bands'], 'inner' => $inner];
  }

  /** The parts a node holds: label, form, sm, foot, video, txt_N, btn_N */
  protected function partsIn(DOMDocument $doc, DOMElement $node): array
  {
    $text = rawurldecode($node->textContent . ' ' . $doc->saveHTML($node));
    $parts = [];
    foreach (['label' => '[label]', 'form' => '[sub_form_start]', 'sm' => '[sm_html]', 'foot' => '[foot_note]', 'video' => '[video_html]'] as $part => $marker) {
      if (strpos($text, $marker) !== false) {
        $parts[] = $part;
      }
    }
    if (preg_match_all('/\[txt_(\d)\]/', $text, $m)) {
      foreach (array_unique($m[1]) as $n) {
        $parts[] = 'txt_' . $n;
      }
    }
    if (preg_match_all('/ppsBtn_(\d)|\[btn_txt_(\d)\]/', $text, $m)) {
      foreach (array_unique(array_filter(array_merge($m[1], $m[2]), 'strlen')) as $n) {
        $parts[] = 'btn_' . $n;
      }
    }
    return $parts;
  }

  /** The background slot a class paints its box with (background / background-color / gradient), not a text colour */
  public function bgSlotOf(string $class): ?int
  {
    $body = $this->rules[$class] ?? '';
    return $body !== '' && preg_match('/(?<![\w-])background(?:-color|-image)?\s*:[^;]*\[bg_(?:color|img)_(\d)\]/i', $body, $m) ? (int) $m[1] : null;
  }

  /**
   * Bands: boxes the template paints with a background slot that hold some of the parts but not all of them (a strip
   * under the form with the social buttons and the foot note, a coloured form box…). Side-by-side boxes are columns,
   * not bands. @return array [['class', 'slot', 'parts' => [...]]] in document order (outer before inner)
   */
  public function bands(DOMDocument $doc, DOMXPath $xp, array $colClasses): array
  {
    $body = $xp->query('//body')->item(0);
    $all = $body instanceof DOMElement ? $this->partsIn($doc, $body) : [];
    $bands = [];
    foreach ($xp->query('//div[@class]') as $div) {
      foreach (preg_split('/\s+/', (string) $div->getAttribute('class')) as $c) {
        if ($c === '' || strpos($c, '[') !== false || in_array($c, $colClasses, true) || preg_match('/^(ppsPopupShell|ppsPopupInner|ppsInnerTblContent|ppsPopupListsInner|ppsPopupLabel|ppsPopupTxt|ppsPopupClose)/', $c)) {
          continue;
        }
        $slot = $this->bgSlotOf($c);
        if ($slot === null) {
          continue;
        }
        $parts = $this->partsIn($doc, $div);
        if ($parts && count($parts) < count($all)) {
          $bands[] = ['class' => $c, 'slot' => $slot, 'parts' => $parts];
        }
        break;
      }
    }
    return $bands;
  }

  /** The width of a box element in percent and the class that gives it, or null when it is not a box */
  protected function box(DOMElement $el): ?array
  {
    foreach (preg_split('/\s+/', (string) $el->getAttribute('class')) as $c) {
      if ($c === '' || strpos($c, '[') !== false) {
        continue;
      }
      $w = $this->widthOf($c);
      if ($w !== null && $w >= 15 && $w <= 85) {
        return [$w, $c];
      }
    }
    return null;
  }
}
