<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * A small CSS cascade for "Migrate to CES Design" (native-builder.php): the rendered Classic template (its HTML and CSS
 * with the placeholders and the Twig resolved by render.php) read the way a browser reads it, so the CES elements get
 * the values Classic showed: fonts, colours, sizes, backgrounds and gradients, borders, shadows, spacing.
 *
 * Selectors: type, #id, .class, [attr], [attr=|~=|^=|$=|*=|\|=value], :first-child, :last-child, :nth-child(),
 * :first-of-type, :last-of-type, :not(), :empty and the four combinators. Rules for :hover / :focus are kept apart (the
 * hover look of a button), rules of ::before / ::after / ::placeholder per pseudo-element. @media blocks that hold on a
 * 1440 px wide screen apply; the others are kept as they are for the phone. Not a browser: no layout, no counting of
 * lines; the closed set of Classic templates does not need more.
 */
class ClassicLayoutNativeCssPpsgen
{
  /** Properties a child gets from its parent */
  const INHERITED = [
    'color', 'font-family', 'font-size', 'font-weight', 'font-style', 'font-variant', 'line-height', 'letter-spacing',
    'word-spacing', 'text-align', 'text-transform', 'text-shadow', 'text-indent', 'white-space', 'visibility',
    'list-style-type', 'list-style-image', 'list-style-position', 'direction', 'cursor',
  ];
  const STATES = ['hover', 'focus', 'active', 'visited', 'focus-within', 'focus-visible', 'checked', 'link', 'target', 'disabled', 'enabled', 'invalid', 'valid', 'required', 'optional'];
  const PSEUDO_ELEMENTS = ['before', 'after', 'placeholder', '-webkit-input-placeholder', '-moz-placeholder', '-ms-input-placeholder', 'first-letter', 'first-line', 'selection', 'marker'];

  /** @var array [[parts, spec, order, pseudo, state, decls, media, sel]] */
  protected $rules = [];
  /** @var string[] URLs of @import rules (Google Fonts) */
  public $imports = [];
  /** @var string[] @font-face blocks as written */
  public $fontFaces = [];
  /** @var string[] @keyframes blocks as written (a template's own animation) */
  public $keyframes = [];
  /** @var array [media query, css] of the blocks that do not hold at 1440 px (phone rules) */
  public $narrow = [];
  protected $order = 0;
  /** @var array node path => computed style (DOM wrappers are not kept: their object ids get reused) */
  protected $computedCache = [];
  /** @var int the screen width the @media blocks are read for */
  protected $screen;

  public function __construct(string $css, int $screen = 1440)
  {
    $this->screen = $screen;
    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
    $this->parseBlock($css, '');
  }

  // ---- parsing ---------------------------------------------------------------------------------------------------------

  /** Index of the brace closing the one at $open */
  protected static function closeBrace(string $s, int $open): int
  {
    $depth = 0;
    $n = strlen($s);
    $quote = '';
    for ($i = $open; $i < $n; $i++) {
      $c = $s[$i];
      if ($quote !== '') {
        if ($c === $quote && $s[$i - 1] !== '\\') {
          $quote = '';
        }
        continue;
      }
      if ($c === '"' || $c === "'") {
        $quote = $c;
      } elseif ($c === '{') {
        $depth++;
      } elseif ($c === '}' && --$depth === 0) {
        return $i;
      }
    }
    return $n - 1;
  }

  protected function parseBlock(string $css, string $media): void
  {
    $n = strlen($css);
    $i = 0;
    while ($i < $n) {
      while ($i < $n && ctype_space($css[$i])) {
        $i++;
      }
      if ($i >= $n) {
        break;
      }
      if ($css[$i] === '@') {
        if (!preg_match('/@([\w-]+)/A', $css, $m, 0, $i)) {
          $i++;
          continue;
        }
        $name = strtolower($m[1]);
        $semi = strpos($css, ';', $i);
        $brace = strpos($css, '{', $i);
        if ($brace === false || ($semi !== false && $semi < $brace)) {
          $stmt = substr($css, $i, ($semi === false ? $n : $semi) - $i);
          if ($name === 'import' && preg_match('/(?:url\(\s*)?["\']?([^"\')\s]+)["\']?/', substr($stmt, 7), $u)) {
            $this->imports[] = $u[1];
          }
          $i = $semi === false ? $n : $semi + 1;
          continue;
        }
        $end = self::closeBrace($css, $brace);
        $prelude = trim(substr($css, $i + strlen($m[0]), $brace - $i - strlen($m[0])));
        $body = substr($css, $brace + 1, $end - $brace - 1);
        if ($name === 'media') {
          if ($this->mediaHolds($prelude)) {
            $this->parseBlock($body, $prelude);
          } else {
            $this->narrow[] = [$prelude, $body];
          }
        } elseif ($name === 'font-face') {
          $this->fontFaces[] = '@font-face{' . trim($body) . '}';
        } elseif (substr($name, -9) === 'keyframes') {
          $this->keyframes[] = '@' . $m[1] . ' ' . $prelude . '{' . $body . '}';
        } elseif ($name === 'supports') {
          $this->parseBlock($body, $media);
        }
        $i = $end + 1;
        continue;
      }
      $brace = strpos($css, '{', $i);
      if ($brace === false) {
        break;
      }
      $end = strpos($css, '}', $brace);
      $end = $end === false ? $n : $end;
      $sel = trim(substr($css, $i, $brace - $i));
      $body = substr($css, $brace + 1, $end - $brace - 1);
      if ($sel !== '') {
        $this->addRule($sel, $body, $media);
      }
      $i = $end + 1;
    }
  }

  /** Does a media query hold on the screen this cascade is read for (screen, min-width / max-width in px) */
  protected function mediaHolds(string $q): bool
  {
    $q = strtolower($q);
    if (preg_match('/\bprint\b/', $q) && !preg_match('/\b(screen|all)\b/', $q)) {
      return false;
    }
    foreach (explode(',', $q) as $one) {
      $ok = true;
      if (preg_match_all('/\((min|max)-(?:device-)?width\s*:\s*([\d.]+)(px|em)?\s*\)/', $one, $mm, PREG_SET_ORDER)) {
        foreach ($mm as $c) {
          $px = (float) $c[2] * (($c[3] ?? 'px') === 'em' ? 16 : 1);
          if (($c[1] === 'min' && $this->screen < $px) || ($c[1] === 'max' && $this->screen > $px)) {
            $ok = false;
          }
        }
      }
      if (strpos($one, 'orientation: portrait') !== false || strpos($one, 'orientation:portrait') !== false) {
        $ok = $ok && $this->screen < 768;
      }
      if ($ok) {
        return true;
      }
    }
    return false;
  }

  /** Split on a separator outside brackets, parentheses and quotes */
  public static function split(string $s, string $sep): array
  {
    $out = [];
    $cur = '';
    $depth = 0;
    $quote = '';
    $n = strlen($s);
    for ($i = 0; $i < $n; $i++) {
      $c = $s[$i];
      if ($quote !== '') {
        $cur .= $c;
        if ($c === $quote) {
          $quote = '';
        }
        continue;
      }
      if ($c === '"' || $c === "'") {
        $quote = $c;
      } elseif ($c === '(' || $c === '[') {
        $depth++;
      } elseif (($c === ')' || $c === ']') && $depth > 0) {
        $depth--;
      } elseif ($c === $sep && $depth === 0) {
        $out[] = $cur;
        $cur = '';
        continue;
      }
      $cur .= $c;
    }
    $out[] = $cur;
    return $out;
  }

  /** Declarations of a rule body: [[prop, value, important]], shorthands expanded */
  public static function declarations(string $body): array
  {
    $out = [];
    foreach (self::split($body, ';') as $d) {
      $colon = strpos($d, ':');
      if ($colon === false) {
        continue;
      }
      $prop = strtolower(trim(substr($d, 0, $colon)));
      $value = trim(substr($d, $colon + 1));
      if ($prop === '' || $value === '' || !preg_match('/^-?[a-z][a-z0-9-]*$/', $prop)) {
        continue;
      }
      $important = false;
      if (preg_match('/\s*!\s*important\s*$/i', $value, $m)) {
        $important = true;
        $value = trim(substr($value, 0, -strlen($m[0])));
      }
      if (!self::valid($value)) {
        continue;
      }
      foreach (self::expand($prop, $value) as $p => $v) {
        $out[] = [$p, $v, $important];
      }
    }
    return $out;
  }

  /**
   * A value Chrome keeps: balanced parentheses, no other browser's prefixed functions (-moz-, -o-, -ms-), no IE filters.
   * A rule with a broken value keeps the value before it, as in the browser.
   */
  public static function valid(string $value): bool
  {
    if (substr_count($value, '(') !== substr_count($value, ')')) {
      return false;
    }
    if (preg_match('/(^|[\s,(])-(moz|o|ms)-[\w-]+\(/i', $value) || stripos($value, 'progid:') !== false || stripos($value, 'expression(') !== false) {
      return false;
    }
    // A template token left unresolved ("[bg_color_2]") or a colour without its digits ("# 63%")
    if (strpos($value, '[') !== false || preg_match('/#(?![0-9a-f]{3,8}(?![0-9a-z]))/i', preg_replace('/url\([^)]*\)/i', '', $value))) {
      return false;
    }
    $depth = 0;
    $n = strlen($value);
    for ($i = 0; $i < $n; $i++) {
      if ($value[$i] === '(') {
        $depth++;
      } elseif ($value[$i] === ')' && --$depth < 0) {
        return false;
      }
    }
    return true;
  }

  /** Space-separated tokens outside parentheses */
  public static function tokens(string $v): array
  {
    $out = [];
    foreach (self::split(trim((string) preg_replace('/\s+/', ' ', $v)), ' ') as $t) {
      if (trim($t) !== '') {
        $out[] = trim($t);
      }
    }
    return $out;
  }

  public static function isColor(string $t): bool
  {
    static $named = ['transparent', 'black', 'white', 'red', 'green', 'blue', 'yellow', 'orange', 'gray', 'grey', 'silver', 'maroon', 'purple', 'fuchsia', 'lime', 'olive', 'navy', 'teal', 'aqua', 'pink', 'brown', 'gold', 'currentcolor', 'darkgray', 'darkgrey', 'lightgray', 'lightgrey', 'whitesmoke', 'gainsboro', 'darkred', 'darkblue', 'darkgreen', 'crimson', 'tomato', 'coral', 'salmon', 'khaki', 'beige', 'ivory', 'indigo', 'violet', 'cyan', 'magenta', 'skyblue', 'steelblue', 'royalblue', 'dimgray', 'dimgrey', 'lightblue', 'lightgreen', 'darkorange', 'orangered', 'firebrick', 'seagreen', 'navajowhite', 'wheat', 'tan', 'chocolate', 'sienna', 'snow', 'linen', 'lavender'];
    $t = strtolower(trim($t));
    return (bool) preg_match('/^#[0-9a-f]{3,8}$|^(rgba?|hsla?)\(/', $t) || in_array($t, $named, true);
  }

  protected static function isLength(string $t): bool
  {
    return (bool) preg_match('/^-?(\d+(\.\d+)?|\.\d+)(px|em|rem|%|pt|vh|vw)?$|^(thin|medium|thick|auto|calc\()/i', $t);
  }

  /** @return array [prop => value] */
  public static function expand(string $prop, string $value): array
  {
    $sides = ['top', 'right', 'bottom', 'left'];
    $four = static function (array $t): array {
      $t = array_values($t);
      switch (count($t)) {
        case 1:
          return [$t[0], $t[0], $t[0], $t[0]];
        case 2:
          return [$t[0], $t[1], $t[0], $t[1]];
        case 3:
          return [$t[0], $t[1], $t[2], $t[1]];
        default:
          return [$t[0], $t[1], $t[2], $t[3]];
      }
    };
    $lower = strtolower($value);
    switch ($prop) {
      case 'margin':
      case 'padding':
        $t = self::tokens($value);
        if (!$t) {
          return [];
        }
        $v = $four($t);
        return [$prop . '-top' => $v[0], $prop . '-right' => $v[1], $prop . '-bottom' => $v[2], $prop . '-left' => $v[3]];
      case 'border-width':
      case 'border-style':
      case 'border-color':
        $t = self::tokens($value);
        if (!$t) {
          return [];
        }
        $v = $four($t);
        $what = substr($prop, 7);
        return ['border-top-' . $what => $v[0], 'border-right-' . $what => $v[1], 'border-bottom-' . $what => $v[2], 'border-left-' . $what => $v[3]];
      case 'border':
      case 'border-top':
      case 'border-right':
      case 'border-bottom':
      case 'border-left':
        $w = 'medium';
        $s = 'none';
        $c = 'currentcolor';
        if ($lower === 'none' || $lower === '0') {
          $w = '0';
        } else {
          foreach (self::tokens($value) as $t) {
            $tl = strtolower($t);
            if (in_array($tl, ['none', 'hidden', 'solid', 'dashed', 'dotted', 'double', 'groove', 'ridge', 'inset', 'outset'], true)) {
              $s = $tl;
            } elseif (self::isColor($t)) {
              $c = $t;
            } elseif (self::isLength($t)) {
              $w = $t;
            }
          }
        }
        $out = [];
        foreach ($prop === 'border' ? $sides : [substr($prop, 7)] as $side) {
          $out['border-' . $side . '-width'] = $w;
          $out['border-' . $side . '-style'] = $s;
          $out['border-' . $side . '-color'] = $c;
        }
        return $out;
      case 'border-radius':
        $main = trim(explode('/', $value)[0]);
        $t = self::tokens($main);
        if (!$t) {
          return [];
        }
        $v = $four($t);
        return ['border-top-left-radius' => $v[0], 'border-top-right-radius' => $v[1], 'border-bottom-right-radius' => $v[2], 'border-bottom-left-radius' => $v[3]];
      case '-webkit-border-radius':
      case '-moz-border-radius':
        return self::expand('border-radius', $value);
      case '-webkit-box-shadow':
      case '-moz-box-shadow':
        return ['box-shadow' => $value];
      case 'background':
        return self::expandBackground($value);
      case 'font':
        return self::expandFont($value);
      case 'list-style':
        return ['list-style-type' => in_array($lower, ['none', 'disc', 'circle', 'square', 'decimal'], true) ? $lower : 'disc', 'list-style-raw' => $value];
      default:
        return [$prop => $value];
    }
  }

  /** The background shorthand: colour, image(s) (url / gradients), repeat, position / size, attachment */
  public static function expandBackground(string $value): array
  {
    $out = ['background-color' => 'transparent', 'background-image' => 'none', 'background-repeat' => 'repeat', 'background-position' => '0% 0%', 'background-size' => 'auto', 'background-attachment' => 'scroll'];
    $layers = self::split($value, ',');
    $images = [];
    foreach ($layers as $k => $layer) {
      $rest = [];
      foreach (self::tokens($layer) as $t) {
        $tl = strtolower($t);
        if (preg_match('/^(url\(|(-\w+-)?(repeating-)?(linear|radial|conic)-gradient\()/i', $t)) {
          $images[] = $t;
        } elseif ($k === count($layers) - 1 && self::isColor($t)) {
          $out['background-color'] = $t;
        } elseif (in_array($tl, ['repeat', 'no-repeat', 'repeat-x', 'repeat-y', 'space', 'round'], true)) {
          $out['background-repeat'] = $tl;
        } elseif (in_array($tl, ['fixed', 'scroll', 'local'], true)) {
          $out['background-attachment'] = $tl;
        } elseif ($tl === 'none') {
          continue;
        } else {
          $rest[] = $t;
        }
      }
      if ($rest && $k === count($layers) - 1) {
        $pos = implode(' ', $rest);
        if (strpos($pos, '/') !== false) {
          [$p, $s] = array_map('trim', explode('/', $pos, 2));
          $out['background-position'] = $p !== '' ? $p : '0% 0%';
          $out['background-size'] = $s !== '' ? $s : 'auto';
        } else {
          $out['background-position'] = $pos;
        }
      }
    }
    if ($images) {
      $out['background-image'] = implode(', ', $images);
    }
    return $out;
  }

  public static function expandFont(string $value): array
  {
    $v = trim($value);
    if (!preg_match('/^(.*?)\s*((?:[\d.]+)(?:px|em|rem|%|pt)|xx-small|x-small|small|medium|large|x-large|xx-large|larger|smaller)(?:\s*\/\s*([\d.]+(?:px|em|rem|%)?|normal))?\s+(.+)$/i', $v, $m)) {
      return [];
    }
    $out = ['font-style' => 'normal', 'font-weight' => 'normal', 'font-size' => $m[2], 'line-height' => $m[3] !== '' ? $m[3] : 'normal', 'font-family' => trim($m[4])];
    foreach (self::tokens($m[1]) as $t) {
      $tl = strtolower($t);
      if (in_array($tl, ['italic', 'oblique'], true)) {
        $out['font-style'] = $tl;
      } elseif (preg_match('/^(bold|bolder|lighter|[1-9]00)$/', $tl)) {
        $out['font-weight'] = $tl;
      }
    }
    return $out;
  }

  /** Compiles a selector: [[combinator before, compound]] left to right, or null when it can never match statically */
  protected static function compile(string $sel): ?array
  {
    $parts = [];
    $comb = '';
    $n = strlen($sel);
    $i = 0;
    $cur = null;
    $flush = function () use (&$parts, &$cur, &$comb) {
      if ($cur !== null) {
        $parts[] = ['comb' => $comb, 'c' => $cur];
        $cur = null;
        $comb = ' ';
      }
    };
    $new = static function (): array {
      return ['tag' => '', 'id' => '', 'classes' => [], 'attrs' => [], 'pseudos' => [], 'pseudoEl' => '', 'states' => []];
    };
    while ($i < $n) {
      $c = $sel[$i];
      if (ctype_space($c) || $c === '>' || $c === '+' || $c === '~') {
        $j = $i;
        $op = ' ';
        while ($j < $n && (ctype_space($sel[$j]) || in_array($sel[$j], ['>', '+', '~'], true))) {
          if ($sel[$j] !== ' ' && !ctype_space($sel[$j])) {
            $op = $sel[$j];
          }
          $j++;
        }
        if ($cur !== null) {
          $flush();
          $comb = $op;
        }
        $i = $j;
        continue;
      }
      if ($cur === null) {
        $cur = $new();
      }
      if ($c === '*') {
        $i++;
      } elseif ($c === '#' || $c === '.') {
        if (!preg_match('/[\w-]+/A', $sel, $m, 0, $i + 1)) {
          return null;
        }
        if ($c === '#') {
          $cur['id'] = $m[0];
        } else {
          $cur['classes'][] = $m[0];
        }
        $i += 1 + strlen($m[0]);
      } elseif ($c === '[') {
        $end = strpos($sel, ']', $i);
        if ($end === false) {
          return null;
        }
        $body = substr($sel, $i + 1, $end - $i - 1);
        if (preg_match('/^\s*([\w-]+)\s*(?:([~|^$*]?=)\s*["\']?(.*?)["\']?\s*(?:\s+i)?)?\s*$/', $body, $m)) {
          $cur['attrs'][] = [strtolower($m[1]), $m[2] ?? '', $m[3] ?? ''];
        }
        $i = $end + 1;
      } elseif ($c === ':') {
        $double = ($sel[$i + 1] ?? '') === ':';
        $i += $double ? 2 : 1;
        if (!preg_match('/[\w-]+/A', $sel, $m, 0, $i)) {
          return null;
        }
        $name = strtolower($m[0]);
        $i += strlen($m[0]);
        $arg = '';
        if (($sel[$i] ?? '') === '(') {
          $depth = 0;
          for ($j = $i; $j < $n; $j++) {
            if ($sel[$j] === '(') {
              $depth++;
            } elseif ($sel[$j] === ')' && --$depth === 0) {
              break;
            }
          }
          $arg = substr($sel, $i + 1, $j - $i - 1);
          $i = $j + 1;
        }
        if ($double || in_array($name, self::PSEUDO_ELEMENTS, true)) {
          $cur['pseudoEl'] = in_array($name, ['placeholder', '-webkit-input-placeholder', '-moz-placeholder', '-ms-input-placeholder'], true) ? 'placeholder' : $name;
        } elseif (in_array($name, self::STATES, true)) {
          $cur['states'][] = $name;
        } else {
          $cur['pseudos'][] = [$name, $arg];
        }
      } elseif (preg_match('/[\w-]+/A', $sel, $m, 0, $i)) {
        $cur['tag'] = strtolower($m[0]);
        $i += strlen($m[0]);
      } else {
        return null;
      }
    }
    $flush();
    return $parts ?: null;
  }

  protected static function specificity(array $parts): int
  {
    $a = $b = $c = 0;
    foreach ($parts as $p) {
      $x = $p['c'];
      $a += $x['id'] !== '' ? 1 : 0;
      $b += count($x['classes']) + count($x['attrs']) + count($x['states']);
      foreach ($x['pseudos'] as [$name, $arg]) {
        if ($name === 'not') {
          $inner = self::compile($arg);
          $s = $inner ? self::specificity($inner) : 0;
          $a += intdiv($s, 1000000);
          $b += intdiv($s, 1000) % 1000;
          $c += $s % 1000;
        } else {
          $b++;
        }
      }
      $c += ($x['tag'] !== '' ? 1 : 0) + ($x['pseudoEl'] !== '' ? 1 : 0);
    }
    return $a * 1000000 + $b * 1000 + $c;
  }

  protected function addRule(string $selectors, string $body, string $media): void
  {
    $decls = self::declarations($body);
    if (!$decls) {
      return;
    }
    $this->order++;
    foreach (self::split($selectors, ',') as $sel) {
      $sel = trim($sel);
      $parts = $sel !== '' ? self::compile($sel) : null;
      if (!$parts) {
        continue;
      }
      // States of an ancestor (a:hover .x) never hold statically; a state of the subject is a state rule
      $states = [];
      foreach ($parts as $k => $p) {
        if ($p['c']['states'] && $k < count($parts) - 1) {
          continue 2;
        }
        $states = $p['c']['states'];
      }
      $last = $parts[count($parts) - 1]['c'];
      $this->rules[] = [
        'parts' => $parts,
        'spec' => self::specificity($parts),
        'order' => $this->order,
        'pseudo' => $last['pseudoEl'],
        'state' => $states ? $states[0] : '',
        'decls' => $decls,
        'media' => $media,
        'sel' => $sel,
        'key' => $last['id'] !== '' ? '#' . $last['id'] : ($last['classes'] ? '.' . $last['classes'][0] : ($last['tag'] !== '' ? $last['tag'] : '*')),
      ];
    }
  }

  // ---- matching --------------------------------------------------------------------------------------------------------

  protected static function parentEl(DOMNode $n): ?DOMElement
  {
    $p = $n->parentNode;
    return $p instanceof DOMElement ? $p : null;
  }

  protected static function prevEl(DOMNode $n): ?DOMElement
  {
    for ($s = $n->previousSibling; $s; $s = $s->previousSibling) {
      if ($s instanceof DOMElement) {
        return $s;
      }
    }
    return null;
  }

  protected static function nextEl(DOMNode $n): ?DOMElement
  {
    for ($s = $n->nextSibling; $s; $s = $s->nextSibling) {
      if ($s instanceof DOMElement) {
        return $s;
      }
    }
    return null;
  }

  public static function classes(DOMElement $el): array
  {
    $c = trim((string) $el->getAttribute('class'));
    return $c === '' ? [] : preg_split('/\s+/', $c);
  }

  protected static function nth(string $arg, int $pos): bool
  {
    $arg = strtolower(str_replace(' ', '', $arg));
    if ($arg === 'odd') {
      return $pos % 2 === 1;
    }
    if ($arg === 'even') {
      return $pos % 2 === 0;
    }
    if (preg_match('/^(-?\d*)n([+-]\d+)?$/', $arg, $m)) {
      $a = $m[1] === '' ? 1 : ($m[1] === '-' ? -1 : (int) $m[1]);
      $b = (int) ($m[2] ?? 0);
      if ($a === 0) {
        return $pos === $b;
      }
      $k = ($pos - $b) / $a;
      return $k >= 0 && floor($k) == $k;
    }
    return is_numeric($arg) && (int) $arg === $pos;
  }

  protected static function matchCompound(DOMElement $el, array $c): bool
  {
    if ($c['tag'] !== '' && strtolower($el->tagName) !== $c['tag']) {
      return false;
    }
    if ($c['id'] !== '' && $el->getAttribute('id') !== $c['id']) {
      return false;
    }
    if ($c['classes']) {
      $have = self::classes($el);
      foreach ($c['classes'] as $cl) {
        if (!in_array($cl, $have, true)) {
          return false;
        }
      }
    }
    foreach ($c['attrs'] as [$name, $op, $val]) {
      if (!$el->hasAttribute($name)) {
        return false;
      }
      $a = (string) $el->getAttribute($name);
      if ($op === '=' && strcasecmp($a, $val) !== 0) {
        return false;
      }
      if ($op === '~=' && !in_array($val, preg_split('/\s+/', $a), true)) {
        return false;
      }
      if ($op === '^=' && strpos($a, $val) !== 0) {
        return false;
      }
      if ($op === '$=' && substr($a, -strlen($val)) !== $val) {
        return false;
      }
      if ($op === '*=' && strpos($a, $val) === false) {
        return false;
      }
      if ($op === '|=' && $a !== $val && strpos($a, $val . '-') !== 0) {
        return false;
      }
    }
    foreach ($c['pseudos'] as [$name, $arg]) {
      switch ($name) {
        case 'first-child':
          if (self::prevEl($el)) {
            return false;
          }
          break;
        case 'last-child':
          if (self::nextEl($el)) {
            return false;
          }
          break;
        case 'only-child':
          if (self::prevEl($el) || self::nextEl($el)) {
            return false;
          }
          break;
        case 'nth-child':
        case 'nth-last-child':
          $pos = 1;
          for ($s = $name === 'nth-child' ? self::prevEl($el) : self::nextEl($el); $s; $s = $name === 'nth-child' ? self::prevEl($s) : self::nextEl($s)) {
            $pos++;
          }
          if (!self::nth($arg, $pos)) {
            return false;
          }
          break;
        case 'first-of-type':
        case 'last-of-type':
        case 'nth-of-type':
          $pos = 1;
          $back = $name !== 'last-of-type';
          for ($s = $back ? self::prevEl($el) : self::nextEl($el); $s; $s = $back ? self::prevEl($s) : self::nextEl($s)) {
            $pos += $s->tagName === $el->tagName ? 1 : 0;
          }
          if ($name === 'nth-of-type' ? !self::nth($arg, $pos) : $pos !== 1) {
            return false;
          }
          break;
        case 'not':
          foreach (self::split($arg, ',') as $one) {
            $inner = self::compile(trim($one));
            if ($inner && count($inner) === 1 && self::matchCompound($el, $inner[0]['c'])) {
              return false;
            }
          }
          break;
        case 'empty':
          if ($el->hasChildNodes() && trim($el->textContent) !== '') {
            return false;
          }
          break;
        case 'root':
          return false;
        default:
          // Unknown pseudo-classes (vendor ones) never match
          return false;
      }
    }
    return true;
  }

  protected static function matchFrom(DOMElement $el, array $parts, int $i): bool
  {
    if ($i === 0) {
      return true;
    }
    $comb = $parts[$i]['comb'];
    $prev = $parts[$i - 1]['c'];
    if ($comb === '>') {
      $p = self::parentEl($el);
      return $p && self::matchCompound($p, $prev) && self::matchFrom($p, $parts, $i - 1);
    }
    if ($comb === '+') {
      $s = self::prevEl($el);
      return $s && self::matchCompound($s, $prev) && self::matchFrom($s, $parts, $i - 1);
    }
    if ($comb === '~') {
      for ($s = self::prevEl($el); $s; $s = self::prevEl($s)) {
        if (self::matchCompound($s, $prev) && self::matchFrom($s, $parts, $i - 1)) {
          return true;
        }
      }
      return false;
    }
    for ($p = self::parentEl($el); $p; $p = self::parentEl($p)) {
      if (self::matchCompound($p, $prev) && self::matchFrom($p, $parts, $i - 1)) {
        return true;
      }
    }
    return false;
  }

  public static function matches(DOMElement $el, array $parts): bool
  {
    $i = count($parts) - 1;
    $last = $parts[$i]['c'];
    // The subject's own states and pseudo-element were split off: match it as an element
    $last['states'] = [];
    $last['pseudoEl'] = '';
    return self::matchCompound($el, $last) && self::matchFrom($el, $parts, $i);
  }

  // ---- values ------------------------------------------------------------------------------------------------------------

  /**
   * The declared values of an element (the cascade winner per property, no inheritance). $pseudo: '' | before | after |
   * placeholder; $state: '' | hover | focus (only the rules of that state).
   */
  public function own(DOMElement $el, string $pseudo = '', string $state = ''): array
  {
    $ck = $el->getNodePath() . '|' . $pseudo . '|' . $state;
    if (isset($this->ownCache[$ck])) {
      return $this->ownCache[$ck];
    }
    $won = [];
    foreach ($this->rules as $r) {
      if ($r['pseudo'] !== $pseudo || $r['state'] !== $state || !self::matches($el, $r['parts'])) {
        continue;
      }
      foreach ($r['decls'] as [$prop, $value, $imp]) {
        $rank = [$imp ? 1 : 0, $r['spec'], $r['order']];
        if (!isset($won[$prop]) || $rank >= $won[$prop][1]) {
          $won[$prop] = [$value, $rank];
        }
      }
    }
    if ($pseudo === '' && $state === '' && $el->hasAttribute('style')) {
      foreach (self::declarations((string) $el->getAttribute('style')) as [$prop, $value, $imp]) {
        $rank = [$imp ? 1 : 0, 1000000000, 0];
        if (!isset($won[$prop]) || $rank >= $won[$prop][1]) {
          $won[$prop] = [$value, $rank];
        }
      }
    }
    $out = [];
    foreach ($won as $prop => [$value]) {
      $out[$prop] = $value;
    }
    return $this->ownCache[$ck] = $out;
  }

  /** @var array node path|pseudo|state => declared values */
  protected $ownCache = [];

  /** Rules that apply to an element (for the report / debugging): [selector => order] */
  public function matchingSelectors(DOMElement $el, string $pseudo = '', string $state = ''): array
  {
    $out = [];
    foreach ($this->rules as $r) {
      if ($r['pseudo'] === $pseudo && $r['state'] === $state && self::matches($el, $r['parts'])) {
        $out[] = $r['sel'];
      }
    }
    return $out;
  }

  /**
   * The computed style of an element: its own values, the inherited ones from its parents (only properties the
   * template sets somewhere up the tree; what the page's theme gives is left out), font sizes in px.
   */
  public function computed(DOMElement $el): array
  {
    $id = (string) $el->getNodePath();
    if (isset($this->computedCache[$id])) {
      return $this->computedCache[$id];
    }
    $parent = self::parentEl($el);
    $pc = $parent ? $this->computed($parent) : [];
    $own = $this->own($el);
    $out = [];
    foreach (self::INHERITED as $p) {
      if (isset($pc[$p])) {
        $out[$p] = $pc[$p];
      }
    }
    foreach ($own as $p => $v) {
      if (strtolower($v) === 'inherit') {
        if (isset($pc[$p])) {
          $out[$p] = $pc[$p];
        }
        continue;
      }
      if (strtolower($v) === 'initial' || strtolower($v) === 'unset') {
        unset($out[$p]);
        continue;
      }
      $out[$p] = $v;
    }
    // Font size in px (em / % of the parent's, rem of 16)
    $parentSize = isset($pc['font-size']) ? (float) $pc['font-size'] : 16.0;
    if (isset($own['font-size'])) {
      $px = self::toPx($own['font-size'], $parentSize, $parentSize);
      if ($px !== null) {
        $out['font-size'] = self::num($px) . 'px';
      }
    }
    // Line height in em / % → px (a plain number stays a factor)
    if (isset($own['line-height']) && preg_match('/(em|%|rem)$/', $own['line-height'])) {
      $size = isset($out['font-size']) ? (float) $out['font-size'] : 16.0;
      $px = self::toPx($own['line-height'], $size, $size);
      if ($px !== null) {
        $out['line-height'] = self::num($px) . 'px';
      }
    }
    return $this->computedCache[$id] = $out;
  }

  public static function num(float $v): string
  {
    $s = rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    return $s === '-0' ? '0' : $s;
  }

  /** A length in px: px, pt, em / % (of $em / $pct), rem; null for anything else */
  public static function toPx(string $v, float $em = 16.0, float $pct = 0.0): ?float
  {
    $v = strtolower(trim($v));
    if ($v === '0') {
      return 0.0;
    }
    if (!preg_match('/^(-?[\d.]+)(px|pt|em|rem|%)?$/', $v, $m)) {
      $named = ['xx-small' => 9, 'x-small' => 10, 'small' => 13, 'medium' => 16, 'large' => 18, 'x-large' => 24, 'xx-large' => 32];
      return isset($named[$v]) ? (float) $named[$v] : null;
    }
    $n = (float) $m[1];
    switch ($m[2] ?? '') {
      case 'pt':
        return $n * 4 / 3;
      case 'em':
        return $n * $em;
      case 'rem':
        return $n * 16;
      case '%':
        return $n * $pct / 100;
      case 'px':
        return $n;
      default:
        return $n === 0.0 ? 0.0 : null;
    }
  }

  /** All rules (read only) */
  public function rules(): array
  {
    return $this->rules;
  }
}
