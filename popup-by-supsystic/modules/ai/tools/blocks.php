<?php
/**
 * CES AI tools: making popups, forms and email templates from scratch (blocks or own HTML / CSS, in the Brand kit
 * look, like the editors' "Start from scratch"), and My blocks / Ready blocks (list, insert, save, rename, delete).
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiBlankPpsgen
{
  // The Brand kit, else the editors' starter colours
  public static function kit(): array
  {
    $kit = CesAiCesPpsgen::brand() ? CesBrandKitPpsgen::get() : [];
    $hex = function ($v) {
      return is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v);
    };
    $main = $hex($kit['main'] ?? '') ? $kit['main'] : '#4f46e5';
    return array_merge($kit, [
      'main' => $main,
      'accent' => $hex($kit['accent'] ?? '') ? $kit['accent'] : ($hex($kit['main'] ?? '') ? $main : '#06b6d4'),
      'text' => $hex($kit['text'] ?? '') ? $kit['text'] : '#111827',
      'bg' => $hex($kit['bg'] ?? '') ? $kit['bg'] : '#ffffff',
      'radius' => isset($kit['radius']) && $kit['radius'] !== '' ? (int) $kit['radius'] : 14,
    ]);
  }

  public static function rgb(string $h): array
  {
    $h = ltrim($h, '#');
    return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
  }

  public static function mix(string $a, string $b, float $w): string
  {
    $x = self::rgb($a);
    $y = self::rgb($b);
    $o = '#';
    for ($i = 0; $i < 3; $i++) {
      $o .= sprintf('%02x', (int) round($x[$i] * (1 - $w) + $y[$i] * $w));
    }
    return $o;
  }

  public static function lum(string $h): float
  {
    $c = array_map(function ($v) {
      $v /= 255;
      return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
    }, self::rgb($h));
    return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
  }

  public static function ratio(string $a, string $b): float
  {
    $x = self::lum($a);
    $y = self::lum($b);
    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
  }

  // The colour tokens of the Ready blocks (ppsgen.backend.blocks.js look())
  public static function tokens(): array
  {
    $k = self::kit();
    $main = $k['main'];
    $text = $k['text'];
    $bg = $k['bg'];
    $soft = self::mix($main, $bg, 0.88);
    $ink = $main;
    for ($w = 0.1; self::ratio($ink, $soft) < 4.5 && $w <= 0.9; $w += 0.1) {
      $ink = self::mix($main, self::lum($bg) < 0.25 ? '#ffffff' : '#000000', $w);
    }
    $r = (int) $k['radius'];
    return [
      'main' => $main,
      'onMain' => self::ratio('#ffffff', $main) >= self::ratio('#111111', $main) ? '#ffffff' : '#111111',
      'mainHover' => self::mix($main, '#000000', 0.12),
      'ink' => $ink,
      'text' => $text,
      'textSoft' => self::mix($text, $bg, 0.22),
      'muted' => self::mix($text, $bg, 0.4),
      'bg' => $bg,
      'soft' => $soft,
      'line' => self::mix($text, $bg, 0.84),
      'r' => (string) min($r, 28),
      'rb' => (string) min($r, 999),
    ];
  }

  public static function fill(array $f, array $t): array
  {
    foreach ($f as $k => $v) {
      if (is_string($v) && strpos($v, '~') !== false) {
        $f[$k] = preg_replace_callback('/~([a-zA-Z]+)~/', function ($m) use ($t) {
          return $t[$m[1]] ?? $m[0];
        }, $v);
      } elseif (is_array($v)) {
        $f[$k] = self::fill($v, $t);
      }
    }
    if (($f['_rb'] ?? '') === 'list' && !empty($f['_rb_html'])) {
      $f['html_textarea_content'] = $f['_rb_html'];
    }
    unset($f['_rb'], $f['_rb_html']);
    return $f;
  }

  public static function box(string $a, string $b, string $c, string $d, string $unit = 'px'): array
  {
    return ['top' => $a, 'right' => $b, 'bottom' => $c, 'left' => $d, 'top_unit' => $unit, 'right_unit' => $unit, 'bottom_unit' => $unit, 'left_unit' => $unit];
  }

  /** A new form like the editor's starter (name, email, button) — or with the given contact fields */
  public static function form(string $name, array $slugs, string $submit, bool $inPopup): int
  {
    global $wpdb;
    $base = ['col_mob' => '12', 'col_tab' => '12', 'col_pc' => '12', 'show_mob' => '1', 'show_tab' => '1', 'show_pc' => '1', 'class' => '', 'id' => '', 'hide_label' => $inPopup ? '1' : '0', 'show_tooltip' => '0'];
    $fields = [];
    $order = 0;
    foreach ($slugs ?: ['first_name', 'email'] as $slug) {
      $row = $wpdb->get_row($wpdb->prepare("SELECT id, slug, label, field_type, options FROM {$wpdb->prefix}ppsgen_contact_fields WHERE slug = %s AND is_enabled = 1 LIMIT 1", (string) $slug), ARRAY_A);
      if (!$row || $row['field_type'] === 'password') {
        continue;
      }
      $key = 'f' . CesAiCampaignsPpsgen::key();
      $fields[$key] = array_merge($base, [
        'field_key' => $key,
        'field_type' => (string) $row['field_type'],
        'field_id' => (string) $row['id'],
        'field_slug' => (string) $row['slug'],
        'field_label' => (string) $row['label'],
        'label' => (string) $row['label'],
        'placeholder' => $row['slug'] === 'email' ? __('Your email', 'popup-by-supsystic') : (string) $row['label'],
        'required' => $row['slug'] === 'email' ? '1' : '0',
        'order_index' => (string) (++$order),
      ]);
      $opts = CesAiCesPpsgen::json($row['options'] ?? '');
      if ($opts) {
        $fields[$key]['options'] = $opts;
      }
    }
    $key = 'f' . CesAiCampaignsPpsgen::key();
    $fields[$key] = array_merge($base, ['field_key' => $key, 'field_type' => 'submit', 'field_id' => '0', 'field_slug' => '', 'label' => '', 'submit_text' => $submit !== '' ? $submit : __('Subscribe', 'popup-by-supsystic'), 'order_index' => (string) (++$order)]);
    $k = self::kit();
    $r = (string) min((int) $k['radius'], 14);
    $design = [
      'form_width_select' => 'manual', 'form_width' => '100', 'form_width_unit' => 'percent',
      'form_max_width_select' => 'manual', 'form_max_width' => $inPopup ? '100' : '480', 'form_max_width_unit' => $inPopup ? 'percent' : 'px',
      'form_padding' => $inPopup ? self::box('0', '0', '0', '0') : self::box('28', '28', '28', '28'),
      'form_gap' => $inPopup ? '12' : '14', 'form_gap_unit' => 'px',
      'form_border' => $inPopup ? '0' : '1', 'form_border_unit' => 'px', 'form_border_style' => 'solid',
      'form_border_radius' => (string) $k['radius'], 'form_border_radius_unit' => 'px',
      'form_bg_type' => 'color', 'form_background' => $inPopup ? 'transparent' : $k['bg'],
      'finput_border_radius' => $r, 'finput_border_radius_unit' => 'px',
      'finput_padding' => self::box('12', '14', '12', '14'),
      'submit_border_radius' => (string) $k['radius'], 'submit_border_radius_unit' => 'px',
      'submit_padding' => self::box('13', '24', '13', '24'),
      'submit_font_weight' => '700',
    ];
    if (CesAiCesPpsgen::brand()) {
      $design = CesTemplateBrandPpsgen::form($design, $k);
      if ($inPopup) {
        $design['form_background'] = 'transparent';
        $design['form_border'] = '0';
      }
    }
    return (int) CesAiCesPpsgen::forms()->editForm(['form' => ['name' => $name, 'form_type' => 'create_contact', 'active' => 1, 'design' => $design, 'settings' => ['form_logic' => 'add_submit', 'redirect_link' => '', 'html_success_msg' => '<p>' . esc_html__('Thank you!', 'popup-by-supsystic') . '</p>'], 'fields' => $fields]], 0);
  }

  /**
   * The close button in the tone of the background (the editor's close style 5: a round button in the popup's own
   * colour with a thin outline), always in the card's corner, never over the content
   */
  public static function close(string $text, string $bg, string $main): array
  {
    return [
      'popup_close_style' => 'circle', 'popup_close_bg_size' => '32', 'popup_close_icon_size' => '13',
      'popup_close_icon_color' => $text, 'popup_close_icon_color_hover' => $text,
      'popup_close_bg_color' => $bg, 'popup_close_bg_color_hover' => self::mix($text, $bg, 0.88),
      'popup_close_position_top' => '12', 'popup_close_position_right' => '12',
      'popup_close_border' => '1.5', 'popup_close_border_unit' => 'px', 'popup_close_border_style' => 'solid',
      'popup_close_border_color' => self::mix($text, $bg, 0.72), 'popup_close_border_color_hover' => $main,
      'popup_close_shadow' => '', 'popup_close_corner' => '1', 'ces_close_style' => '5',
    ];
  }

  public static function popupDesign(array $k): array
  {
    return self::close($k['text'], $k['bg'], $k['main']) + [
      'popup_width_select' => 'manual', 'popup_width' => '460', 'popup_width_unit' => 'px',
      'popup_max_width_select' => 'manual', 'popup_max_width' => '92', 'popup_max_width_unit' => 'percent',
      'popup_padding' => self::box('56', '32', '30', '32'),
      'popup_border' => '0', 'popup_border_radius' => (string) min((int) $k['radius'], 28), 'popup_border_radius_unit' => 'px',
      'popup_box_shadow' => self::box('0', '24', '0', '60'),
      'show_overlay' => '1', 'overlay_bg_type' => 'color', 'popup_background_overlay' => 'rgba(0,0,0,0.5)',
      'popup_bg_type' => 'color', 'popup_background' => $k['bg'],
      'popup_anim_show' => 'fadeInUp', 'popup_anim_hide' => 'fadeOut', 'popup_contaner_position' => 'center',
    ];
  }

  public static function settings(): array
  {
    return ['show_on' => 'page_load', 'show_on_page_load_delay' => '3', 'show_to' => 'everyone', 'close_on' => ['user_close'], 'count_times_num' => '1', 'count_times_mes' => 'day', 'show_pages' => 'all', 'hide_close_btn' => '0', 'custom_css' => '', 'custom_js' => ''];
  }

  // "No thanks": a readable quiet link under the form (as the editor's starter keeps it after the colours)
  public static function quiet(array $t): array
  {
    return ['title_text_align' => 'center', 'font_weight' => '500', 'font_size' => '14', 'font_size_unit' => 'px', 'padding_top' => '13', 'padding_top_unit' => 'px', 'padding_bottom' => '13', 'padding_bottom_unit' => 'px', 'background' => 'transparent', 'background_hover' => 'transparent', 'font_color' => $t['textSoft'], 'border_style' => 'none', 'border_color' => 'transparent', 'ces_text_decoration' => 'underline', 'class' => 'ces-rb-btn ces-rb-center'];
  }

  // The accent colours of the big number and the line above, readable on the popup background
  public static function accents(array $fields, string $main, string $bg): array
  {
    foreach ($fields as $k => $f) {
      if (!empty($f['_accent'])) {
        $fields[$k]['font_color'] = CesAiDesignPpsgen::readable($bg, $main, $f['_accent'] === 'big' ? 3.0 : 4.5);
      }
      unset($fields[$k]['_accent']);
    }
    return $fields;
  }

  /** The compositions of a popup made from scratch: an offer, a sign-up, an announcement */
  public static function layout(string $layout, array $a): array
  {
    $txt = function ($k) use ($a) {
      return trim((string) ($a[$k] ?? ''));
    };
    $out = [];
    if ($txt('eyebrow') !== '') {
      $out[] = ['type' => 'eyebrow', 'text' => $txt('eyebrow')];
    }
    if ($layout === 'offer') {
      $out[] = ['type' => 'big', 'text' => $txt('big') !== '' ? $txt('big') : '−10%'];
      if ($txt('title') !== '') {
        $out[] = ['type' => 'subtitle', 'text' => $txt('title')];
      }
    } elseif ($txt('title') !== '') {
      $out[] = ['type' => 'title', 'text' => $txt('title')];
    }
    if ($txt('text') !== '') {
      $out[] = ['type' => 'text', 'text' => $txt('text')];
    }
    if ($layout === 'announce') {
      $out[] = ['type' => 'button', 'text' => $txt('button_text') !== '' ? $txt('button_text') : __('Learn more', 'popup-by-supsystic'), 'url' => $txt('button_url')];
    }
    $out[] = ['type' => 'link', 'text' => $txt('dismiss') !== '' ? $txt('dismiss') : __('No thanks', 'popup-by-supsystic')];
    return $out;
  }

  // Popup elements (one content column) from AI blocks
  public static function popupFields(array $blocks, array $t): array
  {
    $col = 'c' . CesAiCampaignsPpsgen::key();
    $fields = [$col => ['field_key' => $col, 'field_type' => 'column', 'parent_key' => '', 'order_index' => '1', 'gap' => '12', 'gap_unit' => 'px', 'grid_justify_items' => 'stretch', 'col_mob' => '12', 'col_tab' => '12', 'col_pc' => '12', 'show_mob' => '1', 'show_tab' => '1', 'show_pc' => '1']];
    $i = 0;
    foreach ($blocks as $b) {
      $b = (array) $b;
      $k = 'e' . CesAiCampaignsPpsgen::key();
      $e = ['field_key' => $k, 'parent_key' => $col, 'order_index' => (string) (++$i), 'col_mob' => '12', 'col_tab' => '12', 'col_pc' => '12', 'show_mob' => '1', 'show_tab' => '1', 'show_pc' => '1'];
      switch ($b['type'] ?? 'text') {
        case 'title':
          $e += ['field_type' => 'title', 'title_text' => sanitize_text_field((string) ($b['text'] ?? '')), 'font_color' => $t['text'], 'title_text_align' => 'center', 'font_size' => '28', 'font_size_unit' => 'px', 'font_weight' => '800'];
          break;
        case 'subtitle':
          $e += ['field_type' => 'title', 'title_text' => sanitize_text_field((string) ($b['text'] ?? '')), 'font_color' => $t['text'], 'title_text_align' => 'center', 'font_size' => '24', 'font_size_unit' => 'px', 'font_weight' => '700'];
          break;
        case 'big':
          // the offer itself ("30%"), large and in the accent colour
          $e += ['field_type' => 'title', 'title_text' => sanitize_text_field((string) ($b['text'] ?? '')), 'title_text_align' => 'center', 'font_size' => mb_strlen((string) ($b['text'] ?? '')) > 6 ? '56' : '80', 'font_size_unit' => 'px', 'font_weight' => '900', '_accent' => 'big'];
          break;
        case 'eyebrow':
          // a small line above (NEW YEAR SALE · UNTIL JANUARY 6)
          $e += ['field_type' => 'textarea', 'html_textarea_content' => '<p style="margin:0;letter-spacing:.16em;text-transform:uppercase;font-weight:700">' . esc_html((string) ($b['text'] ?? '')) . '</p>', 'title_text_align' => 'center', 'class' => 'ces-rb-center', 'font_size' => '14', 'font_size_unit' => 'px', '_accent' => 'eyebrow'];
          break;
        case 'button':
          $close = empty($b['url']);
          $e += ['field_type' => 'button', 'button_text' => sanitize_text_field((string) ($b['text'] ?? '')), 'button_url' => $close ? '#' : esc_url_raw((string) $b['url']), 'button_type' => $close ? 'close_popup' : 'default', 'title_text_align' => 'center', 'font_weight' => '700', 'background' => $t['main'], 'background_hover' => $t['mainHover'], 'font_color' => $t['onMain'], 'border_radius' => $t['rb'], 'border_radius_unit' => 'px', 'padding_top' => '13', 'padding_top_unit' => 'px', 'padding_bottom' => '13', 'padding_bottom_unit' => 'px'];
          break;
        case 'link':
          $e += ['field_type' => 'button', 'button_text' => sanitize_text_field((string) ($b['text'] ?? __('No thanks', 'popup-by-supsystic'))), 'button_url' => '#', 'button_type' => 'close_popup', '_quiet' => 1] + self::quiet($t);
          break;
        case 'form':
          $e += ['field_type' => 'form', 'form_id' => (string) (int) ($b['form_id'] ?? 0)];
          break;
        case 'image':
          $e += ['field_type' => 'textarea', 'html_textarea_content' => '<p style="text-align:center"><img src="' . esc_url((string) ($b['src'] ?? '')) . '" alt="' . esc_attr((string) ($b['alt'] ?? '')) . '" style="max-width:100%;height:auto" /></p>'];
          break;
        case 'video':
          $e += ['field_type' => 'iframe', 'iframe_url' => esc_url_raw((string) ($b['url'] ?? '')), 'iframe_responsive' => '1'];
          break;
        case 'divider':
          $e += ['field_type' => 'divider'];
          break;
        default:
          $html = isset($b['html']) ? (string) $b['html'] : wpautop(esc_html((string) ($b['text'] ?? '')));
          $e += ['field_type' => 'textarea', 'html_textarea_content' => wp_kses_post($html), 'font_color' => $t['muted'], 'link_color' => $t['main'], 'font_size' => '16', 'font_size_unit' => 'px', 'title_text_align' => 'center', 'class' => 'ces-rb-center', 'margin_bottom' => '6', 'margin_bottom_unit' => 'px'];
      }
      $fields[$k] = $e;
    }
    return $fields;
  }
}

$S = 'CesAiSchemaPpsgen';
$C = 'CesAiCesPpsgen';

$blockProps = $S::arr($S::obj([
  'type' => $S::enum(['eyebrow', 'big', 'title', 'subtitle', 'text', 'html', 'button', 'link', 'form', 'image', 'video', 'divider'], 'Block type: eyebrow = a small line on top, big = a big number in the accent colour ("30%"), button opens url (or closes without one), link = a quiet "No thanks" that closes.'),
  'text' => $S::str('Title, button or plain text.'),
  'html' => $S::str('HTML for text / html blocks.'),
  'url' => $S::str('Button link or video URL.'),
  'src' => $S::str('Image URL.'),
  'alt' => $S::str('Image alternative text.'),
  'form_id' => $S::int('For form: an existing form (else one is made when with_form is true).'),
]), 'The content, top to bottom.');

CesAiPpsgen::add('popups-create-blank', [
  'module' => 'popups',
  'label' => 'Create a popup from scratch',
  'description' => 'Makes a new popup without a template, in the site\'s style and Brand kit colours, centred with an overlay, shown 3 s after the page opens. Best: pick a layout and give its texts — offer (a small line on top, a big number like "30%" in the accent colour, a subtitle, the form, a quiet "No thanks"; for discounts and codes), subscribe (line, title, text, form) or announce (line, title, text, a button with a link). Or free blocks (title, text, buttons, an image, a video, a sign-up form made for it), or your own HTML and CSS. Created OFF. JavaScript only with popups-js (as a draft).',
  'input' => [
    'name' => $S::str('Popup name.'),
    'layout' => $S::enum(['offer', 'subscribe', 'announce'], 'A ready composition (recommended); its texts below. Then blocks are not needed.'),
    'eyebrow' => $S::str('Layout: the small line on top (e.g. "New Year sale · until January 6").'),
    'big' => $S::str('Layout offer: the big number (e.g. "30%", "−30%", "FREE").'),
    'title' => $S::str('Layout: the title (offer: the line under the number, e.g. "off everything").'),
    'text' => $S::str('Layout: one or two sentences.'),
    'button_text' => $S::str('Layout announce: the button text.'),
    'button_url' => $S::str('Layout announce: the button link.'),
    'dismiss' => $S::str('Layout: the quiet closing link (default "No thanks").'),
    'blocks' => $blockProps,
    'form_id' => $S::int('An existing form to put in (with a layout too); then no new form is made.'),
    'with_form' => $S::bool('Add a sign-up form (name + email) made for this popup (default true when no form block).'),
    'form_fields' => $S::strs('Contact field slugs of that form (default first_name, email).'),
    'submit_text' => $S::str('Its button text.'),
    'html' => $S::str('Or your own HTML as the whole content (cleaned: no scripts).'),
    'css' => $S::str('Custom CSS added over the design (prefer the design settings). Start every selector with .ppsgenPopup-{{ID}}; real classes: .ppsgenPopupContent, .ppsgenPopupScrollable, .ppsgen-popup-field-title, .ppsgen-popup-field-textarea, .ppsgen-popup-field-button button, .ppsgenForm — never a number or an invented class.'),
    'width' => $S::int('Width in px (default 460).', ['minimum' => 200, 'maximum' => 1600]),
  ],
  'required' => ['name'],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $k = CesAiBlankPpsgen::kit();
    $t = CesAiBlankPpsgen::tokens();
    $blocks = (array) ($a['blocks'] ?? []);
    // the existing form of the blocks given, kept when a layout takes their place
    $blockForm = 0;
    foreach ($blocks as $bl) {
      if (($bl['type'] ?? '') === 'form' && !empty($bl['form_id'])) {
        $blockForm = (int) $bl['form_id'];
        break;
      }
    }
    if (!empty($a['layout'])) {
      $blocks = CesAiBlankPpsgen::layout((string) $a['layout'], $a);
      if ($a['layout'] === 'announce' && !isset($a['with_form'])) {
        $a['with_form'] = false;
      }
    }
    if (!empty($a['html'])) {
      $blocks = [['type' => 'html', 'html' => (string) $a['html']]];
    }
    $hasForm = (bool) array_filter($blocks, function ($b) {
      return ($b['type'] ?? '') === 'form';
    });
    $formId = 0;
    $given = (int) ($a['form_id'] ?? 0) ?: $blockForm;
    if (!$hasForm && $given) {
      // CES 2.3.0: the existing form given goes in as it is (it was ignored and a new form was made)
      global $wpdb;
      if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_forms WHERE id = %d", $given))) {
        return new WP_Error('not_found', __('No such form.', 'popup-by-supsystic'));
      }
      $formId = $given;
    } elseif (!$hasForm && ($a['with_form'] ?? empty($a['html']))) {
      $formId = CesAiBlankPpsgen::form(sprintf(__('%s — form', 'popup-by-supsystic'), sanitize_text_field((string) $a['name'])), (array) ($a['form_fields'] ?? []), (string) ($a['submit_text'] ?? ''), true);
    }
    if (!$hasForm && $formId) {
      // the form goes after the texts, before the buttons
      $at = count($blocks);
      foreach ($blocks as $i => $b) {
        if (in_array($b['type'] ?? '', ['button', 'link'], true)) {
          $at = $i;
          break;
        }
      }
      array_splice($blocks, $at, 0, [['type' => 'form', 'form_id' => $formId]]);
    }
    if (!$blocks) {
      $blocks = [['type' => 'title', 'text' => __('Join our newsletter', 'popup-by-supsystic')]];
    }
    $fields = CesAiBlankPpsgen::popupFields($blocks, $t);
    $design = CesAiBlankPpsgen::popupDesign($k);
    if (!empty($a['width'])) {
      $design['popup_width'] = (string) (int) $a['width'];
    }
    if ($C::brand()) {
      list($design, $fields) = CesTemplateBrandPpsgen::popup($design, $fields, $k);
    }
    foreach ($fields as $fk => $f) {
      if (!empty($f['_quiet'])) {
        $fields[$fk] = array_merge($f, CesAiBlankPpsgen::quiet($t));
      }
      unset($fields[$fk]['_quiet']);
    }
    $fields = CesAiBlankPpsgen::accents($fields, $t['main'], (string) ($design['popup_background'] ?? $k['bg']));
    $settings = CesAiBlankPpsgen::settings();
    $settings['custom_css'] = isset($a['css']) ? CesAiCesPpsgen::fixIdSelectors(wp_strip_all_tags((string) $a['css']), 'popup')[0] : '';
    $id = (int) $C::popups()->editPopup(['popup' => ['name' => sanitize_text_field((string) $a['name']), 'active' => 0, 'settings' => $settings, 'design' => $design, 'fields' => $fields]], 0);
    if ($id && $settings['custom_css'] !== '') {
      CesAiDesignPpsgen::noteCss('popup', $id, '', $settings['custom_css']);
    }
    if (!$id) {
      return new WP_Error('not_saved', __('The popup was not created.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'popup_id' => $id, 'form_id' => $formId, 'live' => false, 'summary' => sprintf(__('Popup “%s” created from scratch (off).', 'popup-by-supsystic'), $a['name']), 'edit_url' => $C::url('popup', $id), '_object' => ['type' => 'popup', 'id' => $id], '_undo' => ['tool' => 'popups-delete', 'id' => $id]];
  },
]);

CesAiPpsgen::add('forms-create-blank', [
  'module' => 'forms',
  'label' => 'Create a form from scratch',
  'description' => 'Makes a new form without a template from contact fields (slugs from fields-list; make missing ones with fields-create), in the Brand kit look: a card with the fields and a button. Then forms-update for the thank-you message and actions.',
  'input' => [
    'name' => $S::str('Form name.'),
    'fields' => $S::strs('Contact field slugs, in order (default first_name, email).'),
    'submit_text' => $S::str('Button text (default Subscribe).'),
  ],
  'required' => ['name'],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $id = CesAiBlankPpsgen::form(sanitize_text_field((string) $a['name']), (array) ($a['fields'] ?? []), (string) ($a['submit_text'] ?? ''), false);
    if (!$id) {
      return new WP_Error('not_saved', __('The form was not created.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'form_id' => $id, 'shortcode' => '[supsystic-ces-form id=' . $id . ']', 'summary' => sprintf(__('Form “%s” created.', 'popup-by-supsystic'), $a['name']), 'edit_url' => $C::url('form', $id), '_object' => ['type' => 'form', 'id' => $id], '_undo' => ['tool' => 'forms-delete', 'id' => $id]];
  },
]);

CesAiPpsgen::add('email-templates-create', [
  'module' => 'campaigns',
  'label' => 'Create an email template',
  'description' => 'Makes a new email template (the header and footer every email of a campaign sits in): from the clean default design, or from your own header and footer HTML. The email content goes where the [email content] block is; the unsubscribe link is always kept.',
  'input' => [
    'name' => $S::str('Template name.'),
    'header_html' => $S::str('HTML above the email content (logo, title…).'),
    'footer_html' => $S::str('HTML under the content (address, social links…).'),
    'background' => $S::str('Page background colour (#rrggbb).'),
    'width' => $S::int('Content width in px (e.g. 600).', ['minimum' => 320, 'maximum' => 1000]),
  ],
  'required' => ['name'],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $m = $C::eca();
    $name = sanitize_text_field((string) $a['name']);
    $custom = !empty($a['header_html']) || !empty($a['footer_html']);
    $design = [];
    $settings = [];
    $fields = [];
    if (!$custom && $C::need('TemplatePackagePpsgen', 'modules/template/package.php')) {
      $pkg = TemplatePackagePpsgen::readLocal('email_basic_light');
      $pkg = is_wp_error($pkg) ? [] : (array) TemplatePackagePpsgen::placeholders($pkg);
      $design = (array) ($pkg['email_template']['design'] ?? []);
      $settings = (array) ($pkg['email_template']['settings'] ?? []);
      $map = [];
      foreach ((array) ($pkg['email_template_fields'] ?? []) as $f) {
        $map[(string) $f['fkey']] = CesAiCampaignsPpsgen::key();
      }
      foreach ((array) ($pkg['email_template_fields'] ?? []) as $f) {
        $s = is_array($f['settings']) ? $f['settings'] : CesAiCesPpsgen::json($f['settings']);
        $key = $map[(string) $f['fkey']];
        $fields[$key] = array_merge($s, ['field_key' => $key, 'field_type' => (string) $f['type'], 'parent_key' => $f['parent_key'] !== '' ? ($map[(string) $f['parent_key']] ?? '') : '', 'order_index' => (string) $f['order_index']]);
      }
    }
    if (!$fields) {
      $o = 0;
      foreach (['header_html' => 'textarea', 'content' => 'email_content', 'footer_html' => 'textarea', 'unsubscribe' => 'unsubscribe'] as $part => $type) {
        if ($type === 'textarea' && empty($a[$part])) {
          continue;
        }
        $row = CesAiCampaignsPpsgen::key();
        $col = CesAiCampaignsPpsgen::key();
        $el = CesAiCampaignsPpsgen::key();
        $fields[$row] = ['field_key' => $row, 'field_type' => 'row', 'parent_key' => '', 'order_index' => (string) (++$o), 'width_select' => 'manual', 'width' => '100', 'width_unit' => '%'];
        $fields[$col] = ['field_key' => $col, 'field_type' => 'column', 'parent_key' => $row, 'order_index' => '1', 'width_select' => 'manual', 'width' => '100', 'width_unit' => '%'];
        $fields[$el] = ['field_key' => $el, 'field_type' => $type, 'parent_key' => $col, 'order_index' => '1'];
        if ($type === 'textarea') {
          $fields[$el]['html_textarea_content'] = wp_kses_post((string) $a[$part]);
        }
      }
    }
    if (!empty($a['background']) && preg_match('/^#[0-9a-f]{6}$/i', (string) $a['background'])) {
      $design['template_email_background'] = (string) $a['background'];
    }
    if (!empty($a['width'])) {
      $design['template_container_max_width_select'] = 'manual';
      $design['template_container_max_width'] = (string) (int) $a['width'];
      $design['template_container_max_width_unit'] = 'px';
    }
    $id = (int) $m->editTemplate(['template' => ['name' => $name, 'design' => $design, 'settings' => $settings, 'fields' => $fields]], 0);
    if (!$id) {
      return new WP_Error('not_saved', __('The email template was not created.', 'popup-by-supsystic'));
    }
    if (method_exists($m, 'saveTemplateFields') && !$m->getTemplateFields($id)) {
      $m->saveTemplateFields($id, $fields);
    }
    return ['ok' => true, 'id' => $id, 'summary' => sprintf(__('Email template “%s” created.', 'popup-by-supsystic'), $name), 'edit_url' => $C::url('email_template', $id), '_object' => ['type' => 'email_template', 'id' => $id], '_undo' => ['tool' => 'email-templates-delete', 'id' => $id]];
  },
]);

/* ---------------------------------------------------------------- My blocks and Ready blocks */

final class CesAiBlocksPpsgen
{
  public static function mine(): array
  {
    global $wpdb;
    $out = [];
    foreach ((array) $wpdb->get_results("SELECT option_id, option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'blocks' AND option_group = 'blocks' ORDER BY option_id DESC LIMIT 200", ARRAY_A) as $r) {
      $v = json_decode((string) $r['option_value'], true);
      if (is_array($v)) {
        $out['my-' . $r['option_id']] = ['id' => 'my-' . $r['option_id'], 'name' => (string) ($v['name'] ?? ''), 'kind' => (string) ($v['kind'] ?? ''), 'types' => (array) ($v['types'] ?? []), 'pro' => false, 'fields' => (array) ($v['fields'] ?? [])];
      }
    }
    return $out;
  }

  public static function ready(): array
  {
    $file = PPSGEN_PLUGIN_DIR . 'modules/dashboard/blocks/ready.json';
    $data = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
    $out = [];
    $url = trailingslashit(PPSGEN_PLUGIN_URL);
    $texts = ['title_text', 'button_text', 'html_textarea_content', '_rb_html', 'icon_title', 'unsubscribe_text', 'label', 'placeholder', 'submit_text'];
    foreach (['popup', 'email', 'form'] as $kind) {
      foreach ((array) ($data[$kind] ?? []) as $b) {
        $fields = [];
        foreach ((array) ($b['fields'] ?? []) as $f) {
          foreach ($texts as $k) {
            if (isset($f[$k]) && is_string($f[$k]) && $f[$k] !== '') {
              // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- the texts are listed in blocks/strings.php
              $f[$k] = __($f[$k], 'popup-by-supsystic');
            }
          }
          if (isset($f['image_src']) && is_string($f['image_src'])) {
            $f['image_src'] = str_replace('{{ppsgen_url}}', $url, $f['image_src']);
          }
          $fields[] = $f;
        }
        $id = 'ready-' . sanitize_key((string) ($b['id'] ?? ''));
        $out[$id] = ['id' => $id, 'name' => (string) ($b['name'] ?? ''), 'kind' => $kind, 'category' => (string) ($b['cat'] ?? ''), 'keywords' => (string) ($b['kw'] ?? ''), 'types' => (array) ($b['types'] ?? []), 'pro' => !empty($b['pro']), 'feature' => (string) ($b['feature'] ?? ''), 'fields' => $fields, 'contact_fields' => (array) ($b['contact_fields'] ?? [])];
      }
    }
    return $out;
  }

  public static function find(string $id): ?array
  {
    $all = strpos($id, 'my-') === 0 ? self::mine() : self::ready();
    return $all[$id] ?? null;
  }

  // The block's elements with new keys under $parent, in place after the existing children
  public static function rekey(array $fields, string $parent, int $startOrder): array
  {
    $map = [];
    foreach ($fields as $f) {
      $map[(string) ($f['field_key'] ?? '')] = CesAiCampaignsPpsgen::key();
    }
    $out = [];
    $first = true;
    foreach ($fields as $f) {
      $old = (string) ($f['field_key'] ?? '');
      $f['field_key'] = $map[$old];
      $p = (string) ($f['parent_key'] ?? '');
      if ($first || !isset($map[$p])) {
        $f['parent_key'] = $parent;
        $f['order_index'] = (string) $startOrder++;
        $first = false;
      } else {
        $f['parent_key'] = $map[$p];
      }
      $out[$f['field_key']] = $f;
    }
    return $out;
  }
}

CesAiPpsgen::add('blocks-list', [
  'module' => 'templates',
  'label' => 'List blocks',
  'description' => 'Ready blocks (designed sections: social links, buttons, offers, trust badges, coupons, countdown…) and My blocks (saved by the site) for popups, emails and forms. Insert one with blocks-insert.',
  'input' => ['kind' => $S::enum(['popup', 'email', 'form'], 'For which builder.'), 'query' => $S::str('Words in the name or keywords.')],
  'run' => function ($a) {
    $q = strtolower(trim((string) ($a['query'] ?? '')));
    $out = [];
    foreach (array_merge(CesAiBlocksPpsgen::mine(), CesAiBlocksPpsgen::ready()) as $b) {
      if (!empty($a['kind']) && $b['kind'] !== '' && $b['kind'] !== $a['kind']) {
        continue;
      }
      if ($q !== '' && strpos(strtolower($b['name'] . ' ' . ($b['keywords'] ?? '') . ' ' . ($b['category'] ?? '')), $q) === false) {
        continue;
      }
      $out[] = ['id' => $b['id'], 'name' => $b['name'], 'kind' => $b['kind'], 'category' => $b['category'] ?? 'my', 'types' => $b['types'], 'pro' => $b['pro'], 'elements' => count($b['fields'])];
    }
    return ['blocks' => $out];
  },
]);

CesAiPpsgen::add('blocks-insert', [
  'module' => 'templates',
  'label' => 'Insert a block',
  'description' => 'Puts a Ready block (in the Brand kit colours) or one of My blocks into a popup, an email template, an email of a newsletter or automation, or a form (form blocks only: their contact fields are made when missing). Popup and email blocks go at the end of the main column, or into the column / row given.',
  'input' => [
    'block' => $S::str('Block id from blocks-list.'),
    'target' => $S::enum(['popup', 'email_template', 'email_step', 'form'], 'Where.'),
    'id' => $S::int('Popup, email template, step or form id.'),
    'parent' => $S::str('Element id of the column (popup) or column / row (email) to put it in.'),
  ],
  'required' => ['block', 'target', 'id'],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $b = CesAiBlocksPpsgen::find((string) $a['block']);
    if (!$b) {
      return new WP_Error('not_found', __('No such block (see blocks-list).', 'popup-by-supsystic'));
    }
    if ($b['pro'] && !$C::pro()) {
      return new WP_Error('pro_required', sprintf(__('The block “%s” needs CES PRO.', 'popup-by-supsystic'), $b['name']), ['upgrade_url' => $C::proUrl()]);
    }
    $target = (string) $a['target'];
    $id = (int) $a['id'];
    $kindOk = ['popup' => ['popup', ''], 'email_template' => ['email', ''], 'email_step' => ['email', ''], 'form' => ['form']];
    if (!in_array($b['kind'], $kindOk[$target], true)) {
      return new WP_Error('wrong_kind', sprintf(__('A %1$s block cannot go into a %2$s.', 'popup-by-supsystic'), $b['kind'], $target));
    }
    $fields = strpos($b['id'], 'ready-') === 0 ? array_map(function ($f) {
      return CesAiBlankPpsgen::fill((array) $f, CesAiBlankPpsgen::tokens());
    }, $b['fields']) : $b['fields'];
    if ($target === 'form') {
      // contact fields the block needs, made when missing (as the form builder does)
      foreach ((array) $b['contact_fields'] as $cf) {
        if (!empty($cf['slug']) && !CesAiCesPpsgen::fields()->getContactFieldBySlug((string) $cf['slug'])) {
          CesAiCesPpsgen::fields()->editContactField(['contact_field' => ['slug' => sanitize_key((string) $cf['slug']), 'label' => sanitize_text_field((string) ($cf['label'] ?? $cf['slug'])), 'field_type' => sanitize_key((string) ($cf['field_type'] ?? 'text')), 'is_enabled' => 1, 'is_default' => 0, 'only_form' => (int) ($cf['only_form'] ?? 0), 'options' => CesAiCesPpsgen::json($cf['options'] ?? ''), 'settings' => CesAiCesPpsgen::json($cf['settings'] ?? ''), 'order_index' => 0, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]], 0);
        }
      }
      $add = [];
      $have = array_map(function ($f) {
        return (string) ($f['slug'] ?? '');
      }, array_values(array_map(['CesAiFormsPpsgen', 'fieldView'], CesAiFormsPpsgen::fields($id))));
      foreach ($fields as $f) {
        if (!empty($f['field_slug']) && !in_array($f['field_slug'], $have, true)) {
          $add[] = ['slug' => (string) $f['field_slug'], 'label' => (string) ($f['label'] ?? ''), 'placeholder' => (string) ($f['placeholder'] ?? ''), 'required' => !empty($f['required'])];
        }
      }
      return $add ? CesAiPpsgen::execute('forms-fields', ['id' => $id, 'add' => $add], ['source' => 'nested']) : ['ok' => true, 'summary' => __('The form has these fields already.', 'popup-by-supsystic')];
    }
    if ($target === 'popup') {
      $r = CesAiPopupsPpsgen::row($id);
      if (!$r) {
        return new WP_Error('not_found', __('No such popup.', 'popup-by-supsystic'));
      }
      $all = CesAiPopupsPpsgen::fields($id);
      $parent = (string) ($a['parent'] ?? '');
      if ($parent === '' || !isset($all[$parent])) {
        foreach ($all as $k => $f) {
          if (!in_array($f['field_type'], ['row', 'column'], true) && isset($all[$f['parent_key']])) {
            $parent = (string) $f['parent_key'];
            break;
          }
        }
      }
      $n = count(array_filter($all, function ($f) use ($parent) {
        return $f['parent_key'] === $parent;
      }));
      $all = array_merge($all, CesAiBlocksPpsgen::rekey($fields, $parent, $n + 1));
      if (!CesAiPopupsPpsgen::save($id, $r, $all)) {
        return new WP_Error('not_saved', __('The popup was not saved.', 'popup-by-supsystic'));
      }
      return ['ok' => true, 'summary' => sprintf(__('Block “%1$s” added to popup #%2$d.', 'popup-by-supsystic'), $b['name'], $id), 'edit_url' => $C::url('popup', $id), '_object' => ['type' => 'popup', 'id' => $id]];
    }
    // emails: a template (owner template) or the email of a step (owner chain_step)
    global $wpdb;
    $owner = $target === 'email_template' ? 'template' : 'chain_step';
    // the email of a newsletter that is scheduled, being sent or sent stays as the person said yes to it
    if ($owner === 'chain_step') {
      $chainId = (int) $wpdb->get_var($wpdb->prepare("SELECT chain_id FROM {$wpdb->prefix}ppsgen_eca_chain_step WHERE id = %d", $id));
      $K = 'CesAiCampaignsPpsgen';
      if ($chainId && class_exists($K) && $K::isNewsletter($chainId) && in_array($K::m()->getNewsletterState($chainId)['status'], ['scheduled', 'preparing', 'sending', 'sent'], true)) {
        return new WP_Error('scheduled', __('This newsletter is scheduled, being sent or sent: its email is not changed (cancel the schedule first, or duplicate it).', 'popup-by-supsystic'));
      }
    }
    $rows = $wpdb->get_results($wpdb->prepare("SELECT fkey, parent_key, type, settings, order_index FROM {$wpdb->prefix}ppsgen_eca_fields WHERE owner_type = %s AND owner_id = %d ORDER BY order_index ASC, id ASC", $owner, $id), ARRAY_A);
    $all = [];
    foreach ((array) $rows as $r) {
      $s = CesAiCesPpsgen::json($r['settings']);
      $all[(string) $r['fkey']] = array_merge($s, ['field_key' => (string) $r['fkey'], 'field_type' => (string) $r['type'], 'parent_key' => (string) $r['parent_key'], 'order_index' => (string) $r['order_index']]);
    }
    $rootType = (string) ($fields[0]['field_type'] ?? '');
    $parent = (string) ($a['parent'] ?? '');
    if ($rootType === 'row') {
      $parent = '';
    } elseif ($parent === '' || !isset($all[$parent])) {
      foreach ($all as $k => $f) {
        if ($f['field_type'] === ($rootType === 'column' ? 'row' : 'column')) {
          $parent = $k;
          if ($owner === 'chain_step') {
            break;
          }
        }
      }
    }
    if ($rootType !== 'row' && $parent === '') {
      return new WP_Error('no_column', __('This email has no row or column to put the block in: add content first.', 'popup-by-supsystic'));
    }
    $n = count(array_filter($all, function ($f) use ($parent) {
      return $f['parent_key'] === $parent;
    }));
    $all = array_merge($all, CesAiBlocksPpsgen::rekey($fields, $parent, $n + 1));
    $m = $C::eca();
    if ($owner === 'chain_step') {
      $ok = $m->saveChainStepFields($id, ['chain' => ['step_fields' => $all]]);
    } else {
      $ok = method_exists($m, 'saveTemplateFields') ? $m->saveTemplateFields($id, $all) !== false : false;
      if ($ok && method_exists($m, 'updateStepHtmlByTemplate')) {
        $m->updateStepHtmlByTemplate($id);
      }
    }
    if (!$ok) {
      return new WP_Error('not_saved', __('The email was not saved.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'summary' => sprintf(__('Block “%s” added to the email.', 'popup-by-supsystic'), $b['name'])];
  },
]);

CesAiPpsgen::add('blocks-save', [
  'module' => 'templates',
  'label' => 'Save as a block',
  'description' => 'Saves an element of a popup or an email template (with everything inside it) to My blocks, to reuse it elsewhere.',
  'input' => ['source' => $S::enum(['popup', 'email_template'], 'Where the element is.'), 'id' => $S::int('Popup or email template id.'), 'element' => $S::str('Element id (popups-get / email-templates-get).'), 'name' => $S::str('Block name.')],
  'required' => ['source', 'id', 'element'],
  'kind' => 'write',
  'run' => function ($a) {
    global $wpdb;
    if ($a['source'] === 'popup') {
      $all = CesAiPopupsPpsgen::fields((int) $a['id']);
      $kind = 'popup';
    } else {
      $all = [];
      foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT fkey, parent_key, type, settings, order_index FROM {$wpdb->prefix}ppsgen_eca_fields WHERE owner_type = 'template' AND owner_id = %d ORDER BY order_index ASC", (int) $a['id']), ARRAY_A) as $r) {
        $all[(string) $r['fkey']] = array_merge(CesAiCesPpsgen::json($r['settings']), ['field_key' => (string) $r['fkey'], 'field_type' => (string) $r['type'], 'parent_key' => (string) $r['parent_key'], 'order_index' => (string) $r['order_index']]);
      }
      $kind = 'email';
    }
    $root = sanitize_key((string) $a['element']);
    if (!isset($all[$root])) {
      return new WP_Error('not_found', __('No such element.', 'popup-by-supsystic'));
    }
    $pick = [$all[$root]];
    $keys = [$root];
    for ($i = 0; $i < count($keys); $i++) {
      foreach ($all as $k => $f) {
        if ($f['parent_key'] === $keys[$i]) {
          $keys[] = $k;
          $pick[] = $f;
        }
      }
    }
    if (count($pick) > 200) {
      return new WP_Error('too_big', __('This element is too big to keep as a block.', 'popup-by-supsystic'));
    }
    $types = array_values(array_unique(array_map(function ($f) {
      return (string) $f['field_type'];
    }, $pick)));
    $name = function_exists('ppsgen_unique_name') ? ppsgen_unique_name(sanitize_text_field((string) ($a['name'] ?? __('My block', 'popup-by-supsystic'))), array_column(CesAiBlocksPpsgen::mine(), 'name')) : sanitize_text_field((string) ($a['name'] ?? 'My block'));
    $now = current_time('mysql');
    $wpdb->insert($wpdb->prefix . 'ppsgen_options', ['mod_slug' => 'blocks', 'mod_obj_id' => 0, 'option_group' => 'blocks', 'option_name' => 'b' . gmdate('YmdHis') . wp_rand(100, 999), 'option_value' => (string) wp_json_encode(['name' => $name, 'kind' => $kind, 'root' => $types[0], 'types' => $types, 'fields' => $pick], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'date_created' => $now, 'date_edited' => $now]);
    $bid = (int) $wpdb->insert_id;
    return ['ok' => true, 'block' => 'my-' . $bid, 'summary' => sprintf(__('Saved to My blocks as “%s”.', 'popup-by-supsystic'), $name), '_undo' => ['tool' => 'blocks-delete', 'block' => 'my-' . $bid]];
  },
]);

CesAiPpsgen::add('blocks-rename', [
  'module' => 'templates',
  'label' => 'Rename one of My blocks',
  'description' => 'Gives a saved block a new name.',
  'input' => ['block' => $S::str('Block id (my-…).'), 'name' => $S::str('New name.')],
  'required' => ['block', 'name'],
  'kind' => 'write',
  'run' => function ($a) {
    global $wpdb;
    $id = (int) preg_replace('/^my-/', '', (string) $a['block']);
    $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->prefix}ppsgen_options WHERE option_id = %d AND mod_slug = 'blocks' AND option_group = 'blocks'", $id));
    $v = $raw !== null ? json_decode((string) $raw, true) : null;
    if (!is_array($v)) {
      return new WP_Error('not_found', __('This block is not in My blocks.', 'popup-by-supsystic'));
    }
    $old = (string) $v['name'];
    $v['name'] = mb_substr(sanitize_text_field((string) $a['name']), 0, 80);
    $wpdb->update($wpdb->prefix . 'ppsgen_options', ['option_value' => (string) wp_json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'date_edited' => current_time('mysql')], ['option_id' => $id]);
    return ['ok' => true, 'summary' => sprintf(__('Block renamed to “%s”.', 'popup-by-supsystic'), $v['name']), '_undo' => ['tool' => 'blocks-rename', 'block' => 'my-' . $id, 'name' => $old]];
  },
]);

CesAiPpsgen::add('blocks-delete', [
  'module' => 'templates',
  'label' => 'Delete one of My blocks',
  'description' => 'Deletes a saved block (items that used it keep their copy).',
  'input' => ['block' => $S::str('Block id (my-…).')],
  'required' => ['block'],
  'kind' => 'delete',
  'confirm' => function ($a) {
    $b = CesAiBlocksPpsgen::find((string) $a['block']);
    return $b ? ['category' => 'delete', 'count' => 1, 'summary' => sprintf(__('Delete the block “%s” from My blocks.', 'popup-by-supsystic'), $b['name'])] : new WP_Error('not_found', __('This block is not in My blocks.', 'popup-by-supsystic'));
  },
  'run' => function ($a) {
    global $wpdb;
    $id = (int) preg_replace('/^my-/', '', (string) $a['block']);
    $wpdb->delete($wpdb->prefix . 'ppsgen_options', ['option_id' => $id, 'mod_slug' => 'blocks', 'option_group' => 'blocks']);
    return ['ok' => true, 'summary' => __('Block deleted.', 'popup-by-supsystic')];
  },
]);
