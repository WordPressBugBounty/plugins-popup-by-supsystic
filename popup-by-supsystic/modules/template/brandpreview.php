<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * Ca2 "My colours" on the template page: a template's design recoloured in the brand kit (Settings › Brand kit),
 * the same way the Design tab does it (ppsgen.backend.styles.js paletteFrom + ppsgen.backend.palettes.js maps,
 * roundness and font). Used for the live card previews only; an installed template gets the brand in its editor.
 * Background pictures stay.
 */
class CesTemplateBrandPpsgen
{
  private static function rgb(string $c): ?array
  {
    $c = trim($c);
    if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $c, $m)) {
      $h = $m[1];
      if (strlen($h) === 3) {
        $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
      }
      return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
    }
    return null;
  }

  private static function hex(array $rgb): string
  {
    return '#' . implode('', array_map(static function ($v) {
      return str_pad(dechex((int) max(0, min(255, round($v)))), 2, '0', STR_PAD_LEFT);
    }, $rgb));
  }

  private static function mix(string $a, string $b, float $w): string
  {
    $x = self::rgb($a) ?? [0, 0, 0];
    $y = self::rgb($b) ?? [255, 255, 255];
    return self::hex([$x[0] * (1 - $w) + $y[0] * $w, $x[1] * (1 - $w) + $y[1] * $w, $x[2] * (1 - $w) + $y[2] * $w]);
  }

  private static function rgba(string $c, float $a): string
  {
    $x = self::rgb($c) ?? [0, 0, 0];
    return 'rgba(' . $x[0] . ',' . $x[1] . ',' . $x[2] . ',' . $a . ')';
  }

  private static function lum(string $c): float
  {
    $x = array_map(static function ($v) {
      $v /= 255;
      return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
    }, self::rgb($c) ?? [0, 0, 0]);
    return 0.2126 * $x[0] + 0.7152 * $x[1] + 0.0722 * $x[2];
  }

  // the full palette from the kit's four colours (paletteFrom in ppsgen.backend.styles.js)
  public static function palette(array $kit): array
  {
    $main = (string) ($kit['main'] ?? '#4f46e5');
    $text = (string) ($kit['text'] ?? '') ?: '#1f2937';
    $bg = (string) ($kit['bg'] ?? '') ?: '#ffffff';
    $dark = self::lum($bg) < 0.25;
    return [
      'bg' => self::mix($bg, $main, $dark ? 0.1 : 0.06),
      'surface' => $bg,
      'heading' => $text,
      'text' => self::mix($text, $bg, 0.15),
      'muted' => self::mix($text, $bg, 0.5),
      'border' => self::mix($text, $bg, 0.85),
      'accent' => $main,
      'accentHover' => self::mix($main, $dark ? '#ffffff' : '#000000', 0.15),
      'accentText' => self::lum($main) > 0.45 ? '#111827' : '#ffffff',
      'input' => $dark ? self::mix($bg, '#ffffff', 0.06) : $bg,
      'error' => '#dc2626',
      'overlay' => self::rgba($dark ? '#000000' : $text, 0.55),
      'shadow' => self::rgba($dark ? '#000000' : $text, 0.14),
    ];
  }

  // element colours (elementPatch in ppsgen.backend.palettes.js) + roundness of buttons and images
  private static function element(array $o, array $p, ?int $radius): array
  {
    $type = (string) ($o['field_type'] ?? '');
    $has = static function ($n) use ($o) {
      return isset($o[$n]) && trim((string) $o[$n]) !== '';
    };
    if ($type === 'title') {
      $o['font_color'] = $p['heading'];
    } elseif (in_array($type, ['textarea', 'description', 'desc', 'unsubscribe'], true)) {
      $o['font_color'] = $type === 'unsubscribe' ? $p['muted'] : $p['text'];
      $o['link_color'] = $p['accent'];
      $o['link_hover_color'] = $p['accentHover'];
    } elseif ($type === 'button') {
      $o['background'] = $p['accent'];
      $o['background_hover'] = $p['accentHover'];
      $o['font_color'] = $p['accentText'];
      $o['border_color'] = $p['accent'];
      if ($radius !== null && (int) ($o['border_radius'] ?? 0) < 999) {
        $o['border_radius'] = (string) $radius;
        $o['border_radius_unit'] = 'px';
      }
    } elseif (preg_match('/icon|social/', $type)) {
      $o['font_color'] = $p['accent'];
      $o['svg_icon_color'] = $p['accent'];
      $o['link_color'] = $p['accent'];
      $o['link_hover_color'] = $p['accentHover'];
    } elseif ($type === 'divider') {
      $o['border_color'] = $p['border'];
      if ($has('background')) {
        $o['background'] = $p['border'];
      }
    } elseif ($type === 'row' || $type === 'column') {
      if ($has('background')) {
        $o['background'] = $p['bg'];
      }
      if ($has('border_color')) {
        $o['border_color'] = $p['border'];
      }
    } elseif ($type === 'image') {
      if ($radius !== null) {
        $o['border_radius'] = (string) round($radius * 0.75);
        $o['border_radius_unit'] = 'px';
      }
    } elseif ($has('font_color')) {
      $o['font_color'] = $p['text'];
    }
    if ($has('box_shadow_color')) {
      $o['box_shadow_color'] = $p['shadow'];
    }
    return $o;
  }

  public static function popup(array $design, array $fields, array $kit): array
  {
    $p = self::palette($kit);
    $radius = (string) ($kit['radius'] ?? '') === '' ? null : (int) $kit['radius'];
    $design = array_merge($design, [
      'popup_background' => $p['surface'],
      'popup_border_color' => $p['border'],
      'popup_font_color' => $p['text'],
      'popup_background_overlay' => $p['overlay'],
      'popup_box_shadow_color' => $p['shadow'],
      'popup_scrollbar_track_color' => $p['bg'],
      'popup_scrollbar_thumb_color' => $p['muted'],
      'popup_scrollbar_thumb_hover_color' => $p['accent'],
      'popup_scrollbar_button_color' => $p['muted'],
      'popup_scrollbar_button_hover_color' => $p['accent'],
      'popup_scrollbar_corner_color' => $p['bg'],
    ]);
    if ($radius !== null) {
      $design['popup_border_radius'] = (string) $radius;
      $design['popup_border_radius_unit'] = 'px';
    }
    if (!empty($kit['font'])) {
      $design['popup_font_family'] = (string) $kit['font'];
    }
    foreach ($fields as $k => $o) {
      $fields[$k] = is_array($o) ? self::element($o, $p, $radius) : $o;
    }
    return [$design, $fields];
  }

  public static function form(array $design, array $kit): array
  {
    $p = self::palette($kit);
    $design = array_merge($design, [
      'form_background' => $p['surface'],
      'form_border_color' => $p['border'],
      'form_box_shadow_color' => $p['shadow'],
      'form_font_color' => $p['text'],
      'form_select_icon_color' => $p['muted'],
      'ftitle_font_color' => $p['heading'],
      'finput_font_color' => $p['text'],
      'fplace_font_color' => $p['muted'],
      'finput_border_color' => $p['border'],
      'finput_background' => $p['input'],
      'finput_box_shadow_color' => $p['shadow'],
      'ferror_font_color' => $p['error'],
      'label_font_color' => $p['text'],
      'requiredicon_font_color' => $p['error'],
      'submit_font_color' => $p['accentText'],
      'submit_font_color_hover' => $p['accentText'],
      'submit_border_color' => $p['accent'],
      'submit_border_color_hover' => $p['accentHover'],
      'submit_background' => $p['accent'],
      'submit_background_hover' => $p['accentHover'],
      'submit_box_shadow_color' => $p['shadow'],
      'radcheck_font_color' => $p['text'],
      'radcheckcus_font_color' => $p['accent'],
    ]);
    if ((string) ($kit['radius'] ?? '') !== '') {
      foreach (['form_border_radius', 'finput_border_radius', 'submit_border_radius'] as $n) {
        $design[$n] = (string) (int) $kit['radius'];
        $design[$n . '_unit'] = 'px';
      }
    }
    if (!empty($kit['font'])) {
      $design['form_font_family'] = (string) $kit['font'];
    }
    return $design;
  }
}
