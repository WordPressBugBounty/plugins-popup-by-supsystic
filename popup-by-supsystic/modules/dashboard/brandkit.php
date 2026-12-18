<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0 brand kit: the site's colours, roundness, font and logo, set once (Settings › Brand kit).
 * The Design tab's Theme offers "Use my brand kit"; new popups, forms and emails start in it only when the owner
 * turns that on. Nothing changes for anybody until they fill it in.
 */
class CesBrandKitPpsgen
{
  const OPTION = 'ppsgen_brand_kit';

  public static function defaults(): array
  {
    return ['apply_new' => 0, 'main' => '', 'accent' => '', 'text' => '', 'bg' => '', 'radius' => '', 'font' => '', 'logo_id' => 0, 'logo_url' => '', 'company_name' => '', 'company_address' => ''];
  }

  public static function get(): array
  {
    $kit = get_option(self::OPTION, []);
    $kit = is_array($kit) ? array_merge(self::defaults(), array_intersect_key($kit, self::defaults())) : self::defaults();
    $kit['logo_url'] = $kit['logo_id'] ? self::logoUrl((int) $kit['logo_id']) : '';
    return $kit;
  }

  // B213: the logo whole: the "medium" copy only when it keeps the logo's shape (a site may crop that size), else the original
  public static function logoUrl(int $id): string
  {
    $full = wp_get_attachment_image_src($id, 'full');
    $medium = wp_get_attachment_image_src($id, 'medium');
    if (is_array($medium) && !empty($medium[3]) && is_array($full) && $full[1] > 0 && $full[2] > 0 && $medium[1] > 0 && $medium[2] > 0
      && abs($medium[1] / $medium[2] - $full[1] / $full[2]) <= 0.02 * ($full[1] / $full[2])) {
      return (string) $medium[0];
    }
    return is_array($full) ? (string) $full[0] : (string) wp_get_attachment_url($id);
  }

  // a kit counts once it has its main colour
  public static function isSet(?array $kit = null): bool
  {
    $kit = $kit ?? self::get();
    return (string) ($kit['main'] ?? '') !== '';
  }

  public static function sanitize(array $raw, array $allowedFonts): array
  {
    $out = self::defaults();
    $out['apply_new'] = !empty($raw['apply_new']) ? 1 : 0;
    foreach (['main', 'accent', 'text', 'bg'] as $k) {
      $out[$k] = (string) (sanitize_hex_color((string) ($raw[$k] ?? '')) ?? '');
    }
    $r = trim((string) ($raw['radius'] ?? ''));
    $out['radius'] = $r === '' ? '' : (string) min(32, max(0, (int) $r));
    $font = (string) ($raw['font'] ?? '');
    // "Default" means no font of its own: the item keeps the font it has
    $out['font'] = $font !== 'Default' && in_array($font, $allowedFonts, true) ? $font : '';
    // Email footer (CES 2.3.0): who sends the emails; empty = the site title and the WooCommerce store address
    foreach (['company_name', 'company_address'] as $k) {
      $out[$k] = mb_substr(trim(sanitize_text_field((string) ($raw[$k] ?? ''))), 0, 200);
    }
    $logo = (int) ($raw['logo_id'] ?? 0);
    $out['logo_id'] = $logo > 0 && wp_attachment_is_image($logo) ? $logo : 0;
    unset($out['logo_url']);
    return $out;
  }

  /**
   * The company line of email footers: [name, address]. Brand kit first; then the site title and the store address
   * set in WooCommerce › Settings. Either may be ''.
   */
  public static function company(): array
  {
    $kit = get_option(self::OPTION, []);
    $kit = is_array($kit) ? $kit : [];
    $name = trim((string) ($kit['company_name'] ?? ''));
    $address = trim((string) ($kit['company_address'] ?? ''));
    if ($name === '') {
      $name = trim(wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES));
    }
    if ($address === '' && class_exists('WooCommerce')) {
      $country = (string) get_option('woocommerce_default_country', '');
      $parts = [get_option('woocommerce_store_address', ''), get_option('woocommerce_store_city', ''), get_option('woocommerce_store_postcode', '')];
      $street = trim((string) $parts[0]);
      if ($street !== '') {
        $code = strtok($country, ':');
        $countries = function_exists('WC') && WC()->countries ? WC()->countries->get_countries() : [];
        $parts[] = $code && isset($countries[$code]) ? $countries[$code] : '';
        $address = implode(', ', array_filter(array_map('trim', array_map('strval', $parts))));
      }
    }
    return [$name, $address];
  }

  /**
   * Fills the company line of an email (sending and full previews). Templates may carry {{company.name}} and
   * {{company.address}}, emails made before 2.3.0 the sample "Your Company · 123 Main Street, City". One part
   * empty: it goes with its " · "; both empty: the line goes (its own <p>, or the <br> before the sample text).
   */
  public static function fillEmailFooter(string $html): string
  {
    if ($html === '' || (strpos($html, '{{company.') === false && strpos($html, 'Your Company') === false)) {
      return $html;
    }
    [$name, $address] = self::company();
    $esc = static function ($v) {
      return esc_html($v);
    };
    $line = implode(' · ', array_map($esc, array_filter([$name, $address], 'strlen')));
    $dot = '\s*(?:·|&middot;|&#183;|&#xB7;)\s*';
    // the sample line of older templates
    $html = preg_replace_callback('~(<br\s*/?>\s*)?Your Company' . $dot . '123 Main Street, City~iu', static function ($m) use ($line) {
      return $line === '' ? '' : ($m[1] ?? '') . $line;
    }, $html);
    // a paragraph that holds only the company line: filled, or removed when there is nothing to show
    $tok = '\\{\\{\\s*company\\.(?:name|address)\\s*\\}\\}';
    $html = preg_replace_callback('~<p\\b[^>]*>(?=[^<]*\\{\\{\\s*company\\.)(\\s*(?:' . $tok . '|·|&middot;|&#183;|&#xB7;|\\s)+)</p>~iu', static function ($m) use ($name, $address, $line, $esc) {
      $hasName = (bool) preg_match('~company\\.name~', $m[1]);
      $hasAddress = (bool) preg_match('~company\\.address~', $m[1]);
      $text = $hasName && $hasAddress ? $line : ($hasName ? $esc($name) : ($hasAddress ? $esc($address) : ''));
      return $text === '' ? '' : str_replace($m[1], $text, $m[0]);
    }, $html);
    // tokens anywhere else
    $html = preg_replace('~\\{\\{\\s*company\\.name\\s*\\}\\}' . $dot . '\\{\\{\\s*company\\.address\\s*\\}\\}~u', $line, $html);
    $html = preg_replace('~\\{\\{\\s*company\\.name\\s*\\}\\}~u', $esc($name), $html);
    $html = preg_replace('~\\{\\{\\s*company\\.address\\s*\\}\\}~u', $esc($address), $html);
    return $html;
  }

  public static function save(array $raw, array $allowedFonts): array
  {
    $kit = self::sanitize($raw, $allowedFonts);
    update_option(self::OPTION, $kit, false);
    return self::get();
  }

  /**
   * Colours and font of the active WordPress theme (theme.json / global styles). Block themes give a palette;
   * classic themes usually do not, then the answer says so.
   */
  public static function fromTheme(array $googleFonts): array
  {
    if (!function_exists('wp_get_global_settings')) {
      return [];
    }
    $palette = wp_get_global_settings(['color', 'palette', 'theme']);
    $palette = is_array($palette) ? $palette : [];
    $bySlug = [];
    foreach ($palette as $p) {
      if (!empty($p['slug']) && !empty($p['color']) && sanitize_hex_color((string) $p['color'])) {
        $bySlug[strtolower((string) $p['slug'])] = strtolower((string) $p['color']);
      }
    }
    // the colours the theme's global styles actually use win over palette names
    $styles = function_exists('wp_get_global_styles') ? (array) wp_get_global_styles() : [];
    $resolve = static function ($v) use ($bySlug) {
      $v = (string) $v;
      if (preg_match('/--wp--preset--color--([a-z0-9-]+)/i', $v, $m)) {
        return $bySlug[strtolower($m[1])] ?? '';
      }
      if (preg_match('/^var:preset\|color\|([a-z0-9-]+)$/i', $v, $m)) {
        return $bySlug[strtolower($m[1])] ?? '';
      }
      return (string) (sanitize_hex_color($v) ?? '');
    };
    $pick = static function (array $slugs) use ($bySlug) {
      foreach ($slugs as $s) {
        if (!empty($bySlug[$s])) {
          return $bySlug[$s];
        }
      }
      return '';
    };
    $bg = $resolve($styles['color']['background'] ?? '') ?: $pick(['base', 'background', 'white', 'light']);
    $text = $resolve($styles['color']['text'] ?? '') ?: $pick(['contrast', 'foreground', 'text', 'black', 'dark']);
    $main = $resolve($styles['elements']['button']['color']['background'] ?? '') ?: $pick(['primary', 'accent', 'accent-1', 'vivid-cyan-blue', 'secondary']);
    $accent = $pick(['secondary', 'accent-2', 'accent', 'tertiary']) ?: $main;
    if ($main === $text || $main === '') {
      $main = $pick(['primary', 'accent-1', 'accent', 'secondary']) ?: $main;
    }
    // the body font, if it is one of the Google fonts the builders offer
    $font = '';
    $fam = (string) ($styles['typography']['fontFamily'] ?? '');
    $families = wp_get_global_settings(['typography', 'fontFamilies', 'theme']);
    $families = is_array($families) ? $families : [];
    $name = '';
    if (preg_match('/--wp--preset--font-family--([a-z0-9-]+)/i', $fam, $m) || preg_match('/^var:preset\|font-family\|([a-z0-9-]+)$/i', $fam, $m)) {
      foreach ($families as $f) {
        if (strtolower((string) ($f['slug'] ?? '')) === strtolower($m[1])) {
          $name = (string) ($f['name'] ?? '');
          if ($name === '' && !empty($f['fontFamily'])) {
            $name = trim(explode(',', (string) $f['fontFamily'])[0], " \"'");
          }
        }
      }
    }
    if ($name !== '') {
      foreach ($googleFonts as $g) {
        if (strcasecmp((string) $g, $name) === 0) {
          $font = 'google:' . $g;
        }
      }
    }
    if ($main === '' && $text === '' && $bg === '') {
      return [];
    }
    return ['main' => $main, 'accent' => $accent, 'text' => $text, 'bg' => $bg, 'font' => $font];
  }
}
