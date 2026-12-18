<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The 2.2.x converter (classic_import/converter.php) for "Migrate to CES Design" (native.php), with the 2.3.0 decisions:
 *  - no settings of its own: native.php starts from the popup's current CES settings (settings() returns nothing);
 *  - what Classic had for free is free in CES (close buttons work in CES Free): nothing of the content is "PRO only";
 *  - a login + registration popup (Classic PopUp PRO) gets both CES forms, the sign-up form under the login form
 *    ($extraForm, form placeholder 2).
 * Loaded after converter.php (native.php requires both).
 */
class ClassicLayoutNativeConverterPpsgen extends ClassicImportConverterPpsgen
{
  /** @var array|null the CES sign-up form of a login + registration popup: form, form_fields, contact_fields */
  public $extraForm = null;

  protected function settings(array $classic): array
  {
    return [];
  }

  protected function proOnly(string $what): void
  {
    // (the 2.2.x note "… the × closes it in CES Free" no longer holds: the buttons close the popup in Free too)
    if ($what === __('Buttons that close the popup (the × closes it in CES Free)', 'popup-by-supsystic')) {
      $what = __('Buttons that close the popup', 'popup-by-supsystic');
    }
    $this->moved($what);
  }

  /**
   * Element keys unique within the popup whatever filters random_password (wp_generate_password() is filterable: a
   * fixed answer would give every element the same key)
   */
  protected function key(): string
  {
    static $made = [];
    do {
      $key = substr(md5(uniqid((string) wp_rand(), true) . count($made)), 0, 11);
    } while (isset($made[$key]) || ctype_digit($key));
    $made[$key] = true;
    return $key;
  }

  /** A plugin picture as the Media Library copy (the converter's own asset copy) */
  public function copyAsset(string $url): string
  {
    return $this->asset($url);
  }

  public function convert(array $classic): array
  {
    $this->extraForm = null;
    $out = parent::convert($classic);
    $tpl = is_array($classic['params']['tpl'] ?? null) ? $classic['params']['tpl'] : [];
    // A login popup shows a second form under the login form: the registration form, or (registration off) the
    // subscribe form
    if ((int) ($classic['type_id'] ?? 1) === 9 && !empty($tpl['enb_login']) && !empty($out['package']['form'])) {
      $kind = !empty($tpl['enb_reg']) ? 'signup' : (!empty($tpl['enb_subscribe']) ? 'subscribe' : '');
      $built = $kind !== '' ? $this->buildForm($kind, $classic, $tpl) : null;
      if ($built) {
        $this->extraForm = $built + ['kind' => $kind];
      }
    }
    // The look (2026-12-04): rebuilt from the Classic render — the same layout, fonts, colours, gradients, spacing, form
    // fields and button, close button (native-look.php). Anything it cannot read keeps the 2.2.x rebuild above.
    require_once __DIR__ . '/native-look.php';
    try {
      $look = new ClassicLayoutNativeLookPpsgen($this);
      $rebuilt = $look->build($classic, $out);
    } catch (\Throwable $e) {
      $rebuilt = null;
    }
    if (is_array($rebuilt)) {
      $out = $rebuilt;
      $this->order = $look->lastOrder();
      $out['moved'] = array_values(array_unique($this->moved));
      $out['skipped'] = array_values(array_diff((array) $out['skipped'], [__('The look of the Classic template (its CSS): rebuilt with CES elements, colours, fonts and backgrounds', 'popup-by-supsystic')]));
      if ($this->extraForm && $look->extraFormPlaced()) {
        return $out;
      }
    }
    if (!$this->extraForm) {
      return $out;
    }
    // Under the login form, in the same column
    $parent = '';
    foreach ($out['package']['popup_fields'] as $field) {
      if (($field['type'] ?? '') === 'form') {
        $parent = (string) ($field['parent_key'] ?? '');
      }
    }
    $this->tag = '';
    $out['package']['popup_fields'][] = $this->element('form', $parent, ['form_id' => '2', 'margin_top' => '16']);
    $out['moved'] = array_values(array_unique($this->moved));
    return $out;
  }

  // ---- for the look builder (native-look.php) ---------------------------------------------------------------------------

  /** The prototype settings of a CES element type (the FREE template packages) */
  public function prototype(string $type): array
  {
    return $this->proto['elements'][$type] ?? ($this->proto['elements']['textarea'] ?? []);
  }

  public function newKey(): string
  {
    return $this->key();
  }

  public function noteMoved(string $what): void
  {
    $this->moved($what);
  }

  /** A font name → the CES font setting (google:Name, a system font CES lists, or '') */
  public function fontValue(string $name): string
  {
    return $this->font($name);
  }

  /** A Classic text's HTML with the plugin's pictures in the Media Library */
  public function textHtml(string $html): string
  {
    return $this->copyImagesInHtml($html);
  }

  public function embedUrl(string $url): string
  {
    return $this->youtubeEmbed($url);
  }

  /** The social share buttons (a row column + Icon elements) under $parentKey */
  public function socialRow(array $tpl, string $parentKey): array
  {
    $fields = [];
    $this->tag = '';
    $this->social($tpl, $fields, $parentKey);
    return $fields;
  }

  public function socialCss(): string
  {
    return (string) ($this->css['sm'] ?? '');
  }
}
