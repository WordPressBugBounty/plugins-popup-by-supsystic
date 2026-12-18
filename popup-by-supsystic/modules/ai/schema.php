<?php
/**
 * Small JSON Schema helpers for the CES AI tools, and a light validator (the same rules on every entry: the
 * Abilities API validates too, MCP and the assistant do not).
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiSchemaPpsgen
{
  public static function str(string $d, array $x = []): array
  {
    return array_merge(['type' => 'string', 'description' => $d], $x);
  }

  public static function int(string $d, array $x = []): array
  {
    return array_merge(['type' => 'integer', 'description' => $d], $x);
  }

  public static function num(string $d, array $x = []): array
  {
    return array_merge(['type' => 'number', 'description' => $d], $x);
  }

  public static function bool(string $d, array $x = []): array
  {
    return array_merge(['type' => 'boolean', 'description' => $d], $x);
  }

  public static function enum(array $values, string $d, array $x = []): array
  {
    return array_merge(['type' => 'string', 'enum' => array_values($values), 'description' => $d], $x);
  }

  public static function arr(array $items, string $d, array $x = []): array
  {
    return array_merge(['type' => 'array', 'items' => $items, 'description' => $d], $x);
  }

  public static function ids(string $d): array
  {
    return self::arr(['type' => 'integer'], $d);
  }

  public static function strs(string $d): array
  {
    return self::arr(['type' => 'string'], $d);
  }

  // A free-form map (field slug => value…)
  public static function map(string $d): array
  {
    return ['type' => 'object', 'description' => $d, 'additionalProperties' => true];
  }

  public static function obj(array $props, string $d = '', array $required = []): array
  {
    $o = ['type' => 'object', 'properties' => $props ? $props : new stdClass()];
    if ($d !== '') {
      $o['description'] = $d;
    }
    if ($required) {
      $o['required'] = array_values($required);
    }
    return $o;
  }

  public static function page(): array
  {
    return [
      'page' => self::int('Page number, from 1.', ['minimum' => 1]),
      'per_page' => self::int('Items per page (1–100, default 20).', ['minimum' => 1, 'maximum' => 100]),
    ];
  }

  /**
   * Checks and tidies the input of a tool: unknown keys go, types are coerced where it is safe ("5" → 5,
   * "true" → true), required keys and enums are checked. Returns the clean array or a WP_Error.
   */
  public static function clean(array $schema, $input)
  {
    if ($input === null || $input === '') {
      $input = [];
    }
    if (is_object($input)) {
      $input = json_decode(wp_json_encode($input), true);
    }
    if (!is_array($input)) {
      return new WP_Error('invalid_input', __('The input must be an object.', 'popup-by-supsystic'));
    }
    return self::value($schema, $input, 'input');
  }

  private static function value(array $s, $v, string $path)
  {
    $type = $s['type'] ?? null;
    if (is_array($type)) {
      $type = $type[0];
    }
    switch ($type) {
      case 'object':
        if (is_object($v)) {
          $v = json_decode(wp_json_encode($v), true);
        }
        if (!is_array($v)) {
          return self::bad($path, 'object');
        }
        $props = isset($s['properties']) && is_array($s['properties']) ? $s['properties'] : [];
        $out = [];
        if (!$props) {
          // a free map: keep it (values as they are)
          return !empty($s['additionalProperties']) || !isset($s['properties']) ? $v : [];
        }
        foreach ($props as $k => $ps) {
          if (!array_key_exists($k, $v) || $v[$k] === null) {
            continue;
          }
          $c = self::value($ps, $v[$k], $path . '.' . $k);
          if (is_wp_error($c)) {
            return $c;
          }
          $out[$k] = $c;
        }
        foreach ((array) ($s['required'] ?? []) as $k) {
          if (!array_key_exists($k, $out) || $out[$k] === '' || $out[$k] === []) {
            return new WP_Error('invalid_input', sprintf(__('%s is required.', 'popup-by-supsystic'), $path . '.' . $k));
          }
        }
        return $out;
      case 'array':
        if (is_string($v) && $v !== '' && ($s['items']['type'] ?? '') !== 'object') {
          // "1,2,3" from a lenient client
          $v = array_map('trim', explode(',', $v));
        }
        if (!is_array($v)) {
          return self::bad($path, 'array');
        }
        $out = [];
        foreach (array_values($v) as $i => $item) {
          $c = isset($s['items']) ? self::value($s['items'], $item, $path . '[' . $i . ']') : $item;
          if (is_wp_error($c)) {
            return $c;
          }
          $out[] = $c;
        }
        if (isset($s['maxItems']) && count($out) > (int) $s['maxItems']) {
          return new WP_Error('invalid_input', sprintf(_n('%1$s: at most %2$d item.', '%1$s: at most %2$d items.', (int) $s['maxItems'], 'popup-by-supsystic'), $path, (int) $s['maxItems']));
        }
        return $out;
      case 'integer':
        if (is_bool($v) || !is_numeric($v) || (float) $v != (int) $v) {
          return self::bad($path, 'integer');
        }
        $v = (int) $v;
        if (isset($s['minimum']) && $v < $s['minimum']) {
          return new WP_Error('invalid_input', sprintf(__('%1$s must be at least %2$s.', 'popup-by-supsystic'), $path, $s['minimum']));
        }
        if (isset($s['maximum']) && $v > $s['maximum']) {
          $v = (int) $s['maximum'];
        }
        return $v;
      case 'number':
        if (is_bool($v) || !is_numeric($v)) {
          return self::bad($path, 'number');
        }
        return $v + 0;
      case 'boolean':
        if (is_bool($v)) {
          return $v;
        }
        if (in_array($v, [1, '1', 'true', 'yes', 'on'], true)) {
          return true;
        }
        if (in_array($v, [0, '0', 'false', 'no', 'off', ''], true)) {
          return false;
        }
        return self::bad($path, 'boolean');
      case 'string':
        if (is_array($v) || is_object($v)) {
          return self::bad($path, 'string');
        }
        $v = is_bool($v) ? ($v ? '1' : '0') : (string) $v;
        if (isset($s['enum']) && !in_array($v, $s['enum'], true)) {
          return new WP_Error('invalid_input', sprintf(__('%1$s must be one of: %2$s.', 'popup-by-supsystic'), $path, implode(', ', $s['enum'])));
        }
        if (isset($s['maxLength']) && strlen($v) > (int) $s['maxLength']) {
          return new WP_Error('invalid_input', sprintf(__('%1$s is too long (at most %2$d characters).', 'popup-by-supsystic'), $path, (int) $s['maxLength']));
        }
        return $v;
      default:
        return $v;
    }
  }

  private static function bad(string $path, string $type): WP_Error
  {
    return new WP_Error('invalid_input', sprintf(__('%1$s must be a %2$s.', 'popup-by-supsystic'), $path, $type));
  }
}
