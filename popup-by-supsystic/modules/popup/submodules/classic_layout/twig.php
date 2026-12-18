<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The small part of Twig that Classic Popup templates use, without Twig itself.
 *
 * Classic rendered every popup through Twig 1.x in a sandbox that allowed only the `if` tag, the filters
 * escape / e / raw and the functions adjust_brightness() / hex_to_rgba_str(). Its templates use exactly:
 *   {{ popup.params.tpl.key }}   {{ adjust_brightness(popup.params.tpl.key, -20) }}   {{ hex_to_rgba_str(..., 0.5) }}
 *   {% if a or b %} ... {% elseif ... %} ... {% else %} ... {% endif %}   {{popup.id}}
 * This class gives the same output for that language: Twig's html auto-escaping of {{ }}, PHP truthiness and loose ==
 * (Twig 1 compiles to plain PHP), missing keys read as null. Anything the sandbox refused (other tags, filters,
 * functions) or broken code makes render() fail the same way Classic did: every {{ }}, {% %}, {# #} is stripped.
 */
class ClassicLayoutTwigPpsgen
{
  /** @var callable[] */
  protected $functions = [];
  /** @var array */
  protected $context = [];
  /** @var array tokens of the expression being parsed */
  protected $tokens = [];
  protected $pos = 0;

  public function __construct(array $functions)
  {
    $this->functions = $functions;
  }

  public function render(string $template, array $context): string
  {
    $this->context = $context;
    try {
      $nodes = $this->parseTemplate($template);
      return $this->renderNodes($nodes);
    } catch (ClassicLayoutTwigErrorPpsgen $e) {
      // Not allowed by the sandbox, or broken template code: the popup without its Twig parts, never an error
      return (string) preg_replace('/\{\{.*?\}\}|\{%.*?%\}|\{#.*?#\}/s', '', $template);
    }
  }

  /** Splits the template into text, output and if-blocks: [['t', text] | ['o', expr] | ['if', [[cond|null, nodes], ...]]] */
  protected function parseTemplate(string $template): array
  {
    $parts = $this->lex($template);
    $root = [];
    $stack = [];
    $current = &$root;
    foreach ($parts as $i => $part) {
      if ($i % 2 === 0) {
        if ($part !== '') {
          $current[] = ['t', $part];
        }
        continue;
      }
      $kind = substr($part, 0, 2);
      $inner = trim(substr($part, 2, -2));
      if ($kind === '{#') {
        continue;
      }
      if ($kind === '{{') {
        $current[] = ['o', $this->parseExpression($inner)];
        continue;
      }
      if (!preg_match('/^([a-z_]+)\b\s*(.*)$/s', $inner, $m)) {
        throw new ClassicLayoutTwigErrorPpsgen('tag');
      }
      $tag = $m[1];
      $rest = trim($m[2]);
      if ($tag === 'if') {
        $block = ['if', [[$this->parseExpression($rest), []]]];
        $current[] = $block;
        $stack[] = &$current;
        $idx = count($current) - 1;
        $current = &$current[$idx][1][0][1];
      } elseif ($tag === 'elseif' || $tag === 'else') {
        if (!$stack) {
          throw new ClassicLayoutTwigErrorPpsgen('else without if');
        }
        $parent = &$stack[count($stack) - 1];
        $idx = count($parent) - 1;
        $branches = &$parent[$idx][1];
        $last = count($branches) - 1;
        if ($branches[$last][0] === null) {
          throw new ClassicLayoutTwigErrorPpsgen('branch after else');
        }
        if ($tag === 'else' && $rest !== '') {
          throw new ClassicLayoutTwigErrorPpsgen('else with expression');
        }
        $branches[] = [$tag === 'else' ? null : $this->parseExpression($rest), []];
        unset($current);
        $current = &$branches[count($branches) - 1][1];
        unset($branches, $parent);
      } elseif ($tag === 'endif') {
        if (!$stack || $rest !== '') {
          throw new ClassicLayoutTwigErrorPpsgen('endif');
        }
        unset($current);
        $current = &$stack[count($stack) - 1];
        array_pop($stack);
      } else {
        // for, set, include, block, ...: refused by the Classic sandbox
        throw new ClassicLayoutTwigErrorPpsgen('tag not allowed: ' . $tag);
      }
    }
    if ($stack) {
      throw new ClassicLayoutTwigErrorPpsgen('unclosed if');
    }
    return $root;
  }

  /**
   * Splits the template exactly like the Twig 1.16 lexer Classic used (legacy/classes/Twig/Lexer.php):
   * [text, tag, text, tag, ..., text], tags normalised to "{{ expr }}" / "{% tag expr %}".
   *  - the text before a tag is rtrim()med when Twig's own check isset($positions[2][$i][0]) is true. That check
   *    is meant for "{{-" but, with how preg_match_all() reports an unmatched optional group, it is true for every
   *    tag on the PHP versions Classic runs on — so the same call is made here and gives the same text as Classic;
   *  - "%}" eats one following "\n", "-%}" / "-}}" / "-#}" eat all following whitespace, "#}" eats one "\n";
   *  - {% raw %} / {% verbatim %} blocks are text.
   */
  protected function lex(string $code): array
  {
    // Twig_Lexer::tokenize() starts with this: the whole output has \n line endings
    $code = str_replace(["\r\n", "\r"], "\n", $code);
    $count = (int) preg_match_all('/(\{\{|\{%|\{#)(-)?/s', $code, $positions, PREG_OFFSET_CAPTURE);
    $parts = [];
    $text = '';
    $cursor = 0;
    $end = strlen($code);
    $pos = -1;
    while (true) {
      $pos++;
      while ($pos < $count && $positions[0][$pos][1] < $cursor) {
        $pos++;
      }
      if ($pos >= $count) {
        $parts[] = $text . (string) substr($code, $cursor);
        break;
      }
      $start = $positions[0][$pos][1];
      $chunk = (string) substr($code, $cursor, $start - $cursor);
      if (isset($positions[2][$pos][0])) {
        $chunk = rtrim($chunk);
      }
      $cursor = $start + strlen($positions[0][$pos][0]);
      $kind = $positions[1][$pos][0];
      if ($kind === '{#') {
        if (!preg_match('/(?:-#\}\s*|#\})\n?/s', $code, $m, PREG_OFFSET_CAPTURE, $cursor)) {
          throw new ClassicLayoutTwigErrorPpsgen('unclosed comment');
        }
        $cursor = $m[0][1] + strlen($m[0][0]);
        $text .= $chunk;
        continue;
      }
      if ($kind === '{%' && preg_match('/\s*(raw|verbatim)\s*(?:-%\}\s*|%\})/As', $code, $m, 0, $cursor)) {
        $cursor += strlen($m[0]);
        if (!preg_match('/(\{%-?\s*(?:end' . $m[1] . ')\s*(?:-%\}\s*|%\}))/s', $code, $mm, PREG_OFFSET_CAPTURE, $cursor)) {
          throw new ClassicLayoutTwigErrorPpsgen('unclosed raw');
        }
        $raw = (string) substr($code, $cursor, $mm[0][1] - $cursor);
        $cursor = $mm[0][1] + strlen($mm[0][0]);
        if (strpos($mm[1][0], '-') !== false) {
          $raw = rtrim($raw);
        }
        $text .= $chunk . $raw;
        continue;
      }
      $endRe = $kind === '{%' ? '/\s*(?:-%\}\s*|\s*%\})\n?/A' : '/\s*-\}\}\s*|\s*\}\}/A';
      $i = $cursor;
      $depth = 0;
      $found = null;
      while ($i < $end) {
        if ($depth === 0 && preg_match($endRe, $code, $m, 0, $i)) {
          $found = [$i, strlen($m[0])];
          break;
        }
        $c = $code[$i];
        if ($c === '"' || $c === "'") {
          $j = $i + 1;
          while ($j < $end && $code[$j] !== $c) {
            $j += $code[$j] === '\\' ? 2 : 1;
          }
          $i = $j + 1;
          continue;
        }
        if ($c === '(' || $c === '[' || $c === '{') {
          $depth++;
        } elseif ($c === ')' || $c === ']' || $c === '}') {
          if ($depth === 0) {
            throw new ClassicLayoutTwigErrorPpsgen('unexpected bracket');
          }
          $depth--;
        }
        $i++;
      }
      if ($found === null) {
        throw new ClassicLayoutTwigErrorPpsgen('unclosed tag');
      }
      $inner = (string) substr($code, $cursor, $found[0] - $cursor);
      $parts[] = $text . $chunk;
      $text = '';
      $parts[] = $kind === '{%' ? '{% ' . $inner . ' %}' : '{{ ' . $inner . ' }}';
      $cursor = $found[0] + $found[1];
    }
    return $parts;
  }

  protected function renderNodes(array $nodes): string
  {
    $out = '';
    foreach ($nodes as $node) {
      if ($node[0] === 't') {
        $out .= $node[1];
      } elseif ($node[0] === 'o') {
        $out .= $this->output($node[1]);
      } else {
        foreach ($node[1] as $branch) {
          if ($branch[0] === null || $this->evaluate($branch[0])) {
            $out .= $this->renderNodes($branch[1]);
            break;
          }
        }
      }
    }
    return $out;
  }

  /** Twig 1 auto-escapes every {{ }} for HTML unless the last filter is raw */
  protected function output(array $expr): string
  {
    $raw = false;
    if ($expr[0] === 'filter' && $expr[2] === 'raw') {
      $raw = true;
      $expr = $expr[1];
    }
    $value = $this->evaluate($expr);
    if ($value instanceof ClassicLayoutTwigSafePpsgen) {
      return $value->value;
    }
    $value = $this->toString($value);
    return $raw ? $value : htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  }

  protected function toString($value): string
  {
    if ($value === null || $value === false) {
      return '';
    }
    if ($value === true) {
      return '1';
    }
    if (is_array($value)) {
      return 'Array';
    }
    if (is_float($value)) {
      // PHP's own float to string (Twig 1 printed floats the same way)
      return (string) $value;
    }
    return (string) $value;
  }

  // ---- expressions -------------------------------------------------------------------------------------------

  protected function parseExpression(string $source): array
  {
    $this->tokens = $this->tokenize($source);
    $this->pos = 0;
    if (!$this->tokens) {
      throw new ClassicLayoutTwigErrorPpsgen('empty expression');
    }
    $expr = $this->parseOr();
    if ($this->pos < count($this->tokens)) {
      throw new ClassicLayoutTwigErrorPpsgen('unexpected token');
    }
    return $expr;
  }

  protected function tokenize(string $s): array
  {
    $tokens = [];
    $len = strlen($s);
    $i = 0;
    while ($i < $len) {
      $c = $s[$i];
      if (ctype_space($c)) {
        $i++;
        continue;
      }
      if ($c === '"' || $c === "'") {
        $j = $i + 1;
        $str = '';
        while ($j < $len && $s[$j] !== $c) {
          if ($s[$j] === '\\' && $j + 1 < $len) {
            $j++;
          }
          $str .= $s[$j];
          $j++;
        }
        if ($j >= $len) {
          throw new ClassicLayoutTwigErrorPpsgen('unclosed string');
        }
        $tokens[] = ['str', $str];
        $i = $j + 1;
        continue;
      }
      if (preg_match('/\G\d+(\.\d+)?/', $s, $m, 0, $i)) {
        $tokens[] = ['num', strpos($m[0], '.') !== false ? (float) $m[0] : (int) $m[0]];
        $i += strlen($m[0]);
        continue;
      }
      if (preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $s, $m, 0, $i)) {
        $tokens[] = ['name', $m[0]];
        $i += strlen($m[0]);
        continue;
      }
      foreach (['==', '!=', '<=', '>=', '(', ')', ',', '.', '|', '-', '<', '>', '~', '+', '*', '/', '%'] as $op) {
        if (substr($s, $i, strlen($op)) === $op) {
          $tokens[] = ['op', $op];
          $i += strlen($op);
          continue 2;
        }
      }
      throw new ClassicLayoutTwigErrorPpsgen('bad character');
    }
    return $tokens;
  }

  protected function peek(): ?array
  {
    return $this->tokens[$this->pos] ?? null;
  }

  protected function isOp(string $op): bool
  {
    $t = $this->peek();
    return $t !== null && $t[0] === 'op' && $t[1] === $op;
  }

  protected function isName(string $name): bool
  {
    $t = $this->peek();
    return $t !== null && $t[0] === 'name' && $t[1] === $name;
  }

  protected function expectOp(string $op): void
  {
    if (!$this->isOp($op)) {
      throw new ClassicLayoutTwigErrorPpsgen('expected ' . $op);
    }
    $this->pos++;
  }

  protected function parseOr(): array
  {
    $left = $this->parseAnd();
    while ($this->isName('or')) {
      $this->pos++;
      $left = ['or', $left, $this->parseAnd()];
    }
    return $left;
  }

  protected function parseAnd(): array
  {
    $left = $this->parseNot();
    while ($this->isName('and')) {
      $this->pos++;
      $left = ['and', $left, $this->parseNot()];
    }
    return $left;
  }

  protected function parseNot(): array
  {
    if ($this->isName('not')) {
      $this->pos++;
      return ['not', $this->parseNot()];
    }
    return $this->parseCompare();
  }

  protected function parseCompare(): array
  {
    $left = $this->parseConcat();
    foreach (['==', '!=', '<=', '>=', '<', '>'] as $op) {
      if ($this->isOp($op)) {
        $this->pos++;
        return ['cmp', $op, $left, $this->parseConcat()];
      }
    }
    return $left;
  }

  protected function parseConcat(): array
  {
    $left = $this->parseAdd();
    while ($this->isOp('~')) {
      $this->pos++;
      $left = ['concat', $left, $this->parseAdd()];
    }
    return $left;
  }

  protected function parseAdd(): array
  {
    $left = $this->parseMul();
    while ($this->isOp('+') || $this->isOp('-')) {
      $op = $this->peek()[1];
      $this->pos++;
      $left = ['math', $op, $left, $this->parseMul()];
    }
    return $left;
  }

  protected function parseMul(): array
  {
    $left = $this->parseUnary();
    while ($this->isOp('*') || $this->isOp('/') || $this->isOp('%')) {
      $op = $this->peek()[1];
      $this->pos++;
      $left = ['math', $op, $left, $this->parseUnary()];
    }
    return $left;
  }

  protected function parseUnary(): array
  {
    if ($this->isOp('-')) {
      $this->pos++;
      return ['neg', $this->parseUnary()];
    }
    return $this->parsePostfix($this->parsePrimary());
  }

  protected function parsePrimary(): array
  {
    $t = $this->peek();
    if ($t === null) {
      throw new ClassicLayoutTwigErrorPpsgen('unexpected end');
    }
    if ($t[0] === 'str' || $t[0] === 'num') {
      $this->pos++;
      return ['lit', $t[1]];
    }
    if ($t[0] === 'op' && $t[1] === '(') {
      $this->pos++;
      $expr = $this->parseOr();
      $this->expectOp(')');
      return $expr;
    }
    if ($t[0] === 'name') {
      $this->pos++;
      $name = $t[1];
      $lower = strtolower($name);
      if ($lower === 'true' || $lower === 'false' || $lower === 'null' || $lower === 'none') {
        return ['lit', $lower === 'true' ? true : ($lower === 'false' ? false : null)];
      }
      if ($this->isOp('(')) {
        if (!isset($this->functions[$name])) {
          throw new ClassicLayoutTwigErrorPpsgen('function not allowed: ' . $name);
        }
        $this->pos++;
        $args = [];
        if (!$this->isOp(')')) {
          $args[] = $this->parseOr();
          while ($this->isOp(',')) {
            $this->pos++;
            $args[] = $this->parseOr();
          }
        }
        $this->expectOp(')');
        return ['call', $name, $args];
      }
      return ['var', [$name]];
    }
    throw new ClassicLayoutTwigErrorPpsgen('unexpected token');
  }

  protected function parsePostfix(array $expr): array
  {
    while (true) {
      if ($this->isOp('.')) {
        $this->pos++;
        $t = $this->peek();
        if ($t === null || ($t[0] !== 'name' && $t[0] !== 'num')) {
          throw new ClassicLayoutTwigErrorPpsgen('attribute');
        }
        $this->pos++;
        if ($expr[0] === 'var') {
          $expr[1][] = (string) $t[1];
        } else {
          $expr = ['attr', $expr, (string) $t[1]];
        }
        continue;
      }
      if ($this->isOp('|')) {
        $this->pos++;
        $t = $this->peek();
        if ($t === null || $t[0] !== 'name' || !in_array($t[1], ['escape', 'e', 'raw'], true)) {
          throw new ClassicLayoutTwigErrorPpsgen('filter not allowed');
        }
        $this->pos++;
        // escape('html') / e('html'): only the html strategy, like the templates
        if ($this->isOp('(')) {
          $this->pos++;
          if (!$this->isOp(')')) {
            $arg = $this->parseOr();
            if ($arg[0] !== 'lit' || !in_array($arg[1], ['html', null], true)) {
              throw new ClassicLayoutTwigErrorPpsgen('escape strategy');
            }
          }
          $this->expectOp(')');
        }
        $expr = ['filter', $expr, $t[1]];
        continue;
      }
      return $expr;
    }
  }

  protected function evaluate(array $e)
  {
    switch ($e[0]) {
      case 'lit':
        return $e[1];
      case 'var':
        $value = $this->context;
        foreach ($e[1] as $key) {
          $value = $this->attribute($value, $key);
        }
        return $value;
      case 'attr':
        return $this->attribute($this->evaluate($e[1]), $e[2]);
      case 'or':
        return $this->evaluate($e[1]) || $this->evaluate($e[2]);
      case 'and':
        return $this->evaluate($e[1]) && $this->evaluate($e[2]);
      case 'not':
        return !$this->evaluate($e[1]);
      case 'neg':
        return -$this->number($this->evaluate($e[1]));
      case 'concat':
        return $this->toString($this->evaluate($e[1])) . $this->toString($this->evaluate($e[2]));
      case 'math':
        $a = $this->number($this->evaluate($e[2]));
        $b = $this->number($this->evaluate($e[3]));
        switch ($e[1]) {
          case '+':
            return $a + $b;
          case '-':
            return $a - $b;
          case '*':
            return $a * $b;
          case '/':
            return $b == 0 ? 0 : $a / $b;
          default:
            return (int) $b === 0 ? 0 : (int) $a % (int) $b;
        }
      case 'cmp':
        $a = $this->evaluate($e[2]);
        $b = $this->evaluate($e[3]);
        switch ($e[1]) {
          case '==':
            // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Twig 1 compiled == to PHP ==
            return $a == $b;
          case '!=':
            // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
            return $a != $b;
          case '<':
            return $a < $b;
          case '>':
            return $a > $b;
          case '<=':
            return $a <= $b;
          default:
            return $a >= $b;
        }
      case 'call':
        $args = [];
        foreach ($e[2] as $arg) {
          $args[] = $this->evaluate($arg);
        }
        try {
          return call_user_func_array($this->functions[$e[1]], $args);
        } catch (\Throwable $t) {
          throw new ClassicLayoutTwigErrorPpsgen('function failed');
        }
      case 'filter':
        $value = $this->evaluate($e[1]);
        if ($e[2] === 'raw') {
          return new ClassicLayoutTwigSafePpsgen($this->toString($value));
        }
        if ($value instanceof ClassicLayoutTwigSafePpsgen) {
          return $value;
        }
        return new ClassicLayoutTwigSafePpsgen(htmlspecialchars($this->toString($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }
    throw new ClassicLayoutTwigErrorPpsgen('node');
  }

  protected function number($value)
  {
    if ($value instanceof ClassicLayoutTwigSafePpsgen) {
      $value = $value->value;
    }
    return is_numeric($value) ? $value + 0 : 0;
  }

  /** popup.params.tpl.key: array key or object property; missing → null (Twig with strict_variables off) */
  protected function attribute($value, string $key)
  {
    if (is_array($value)) {
      return array_key_exists($key, $value) ? $value[$key] : null;
    }
    if (is_object($value) && !($value instanceof ClassicLayoutTwigSafePpsgen)) {
      return isset($value->$key) ? $value->$key : null;
    }
    return null;
  }
}

class ClassicLayoutTwigErrorPpsgen extends \Exception
{
}

/** A value already escaped (escape / e) or marked raw: printed as it is */
class ClassicLayoutTwigSafePpsgen
{
  public $value;

  public function __construct(string $value)
  {
    $this->value = $value;
  }

  public function __toString(): string
  {
    return $this->value;
  }
}
