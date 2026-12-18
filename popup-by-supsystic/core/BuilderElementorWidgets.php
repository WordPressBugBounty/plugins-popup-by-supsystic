<?php

if (!defined('ABSPATH')) {
  exit();
}

if (!class_exists('\Elementor\Widget_Base') || class_exists('PpsgenElementorFormWidget')) {
  return;
}

/**
 * Elementor widgets "CES Form" and "CES Popup" (loaded by PpsgenBuilderBlocks::registerElementorWidgets).
 * The form or popup is picked in the panel; the editor shows it in a preview iframe (PpsgenBuilderBlocks::previewIframe),
 * the site gets the existing shortcode (PpsgenBuilderBlocks::renderObject).
 */
abstract class PpsgenElementorObjectWidget extends \Elementor\Widget_Base
{
  /** "form" or "popup" */
  abstract protected function objectType(): string;

  public function get_categories()
  {
    // The shared "Supsystic" category (PpsgenBuilderBlocks::elementorCategory), at the top of the panel
    return ['supsystic'];
  }

  public function show_in_panel()
  {
    // Offered in both modes (in the Classic mode too: the way to the new forms and popups)
    return true;
  }

  protected function register_controls()
  {
    $type = $this->objectType();
    $options = ['' => $type === 'popup' ? __('— Select a popup —', 'popup-by-supsystic') : __('— Select a form —', 'popup-by-supsystic')];
    foreach (PpsgenBuilderBlocks::objects($type) as $item) {
      $label = $item['name'] . ' (#' . $item['id'] . ')';
      if (empty($item['active'])) {
        $label .= ' — ' . __('turned off', 'popup-by-supsystic');
      }
      $options[(string) $item['id']] = $label;
    }
    $this->start_controls_section('ppsgen_content', ['label' => $type === 'popup' ? __('Popup', 'popup-by-supsystic') : __('Form', 'popup-by-supsystic')]);
    $this->add_control('object_id', [
      'label' => $type === 'popup' ? __('Popup', 'popup-by-supsystic') : __('Form', 'popup-by-supsystic'),
      'type' => \Elementor\Controls_Manager::SELECT,
      'options' => $options,
      'default' => '',
    ]);
    if ($type === 'popup') {
      // The stored default stays "embed" (widgets saved before keep it); a new widget gets "popup" from the editor
      // script (PpsgenBuilderBlocks::elementorEditorScript)
      $this->add_control('display', [
        'label' => __('Display', 'popup-by-supsystic'),
        'type' => \Elementor\Controls_Manager::SELECT,
        'options' => [
          'popup' => __('Display by popup rules', 'popup-by-supsystic'),
          'embed' => __('Display as embedded element', 'popup-by-supsystic'),
        ],
        'default' => 'embed',
        'description' => __('By popup rules: the popup shows as set in the popup itself (trigger, pages, frequency, devices); nothing is added to the content. Embedded: the popup content is shown right here, without overlay or trigger.', 'popup-by-supsystic'),
      ]);
    }
    if (current_user_can('manage_options')) {
      $links = '<a href="' . esc_url(admin_url('admin.php?page=ppsgen&tab=' . ($type === 'popup' ? 'popup_list' : 'form_list'))) . '" target="_blank">' . esc_html($type === 'popup' ? __('Open popups in CES', 'popup-by-supsystic') : __('Open forms in CES', 'popup-by-supsystic')) . '</a>'
        . ' · <a href="' . esc_url(admin_url('admin.php?page=ppsgen&tab=template_add&template_type=' . $type)) . '" target="_blank">' . esc_html($type === 'popup' ? __('Create a popup', 'popup-by-supsystic') : __('Create a form', 'popup-by-supsystic')) . '</a>';
      $this->add_control('ppsgen_links', [
        'type' => \Elementor\Controls_Manager::RAW_HTML,
        'raw' => $links,
        'content_classes' => 'elementor-descriptor',
      ]);
    }
    $this->end_controls_section();
  }

  protected function render()
  {
    $type = $this->objectType();
    $settings = $this->get_settings_for_display();
    $id = absint($settings['object_id'] ?? 0);
    $display = $type === 'popup' && ($settings['display'] ?? 'embed') === 'popup' ? 'popup' : 'embed';
    if (!PpsgenBuilderBlocks::isElementorEditor()) {
      if ($id) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the CES shortcode output
        echo PpsgenBuilderBlocks::renderObject($type, $id, $display);
      }
      return;
    }
    // Editor: the preview iframe, or a prompt to pick one
    $found = null;
    foreach ($id ? PpsgenBuilderBlocks::objects($type) : [] as $item) {
      if ((int) $item['id'] === $id) {
        $found = $item;
        break;
      }
    }
    $box = 'style="font:13px/1.5 -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;"';
    if (!$found) {
      $text = $id ? ($type === 'popup' ? __('The selected popup no longer exists. Choose another one in the panel.', 'popup-by-supsystic') : __('The selected form no longer exists. Choose another one in the panel.', 'popup-by-supsystic'))
        : ($type === 'popup' ? __('CES Popup: choose a popup in the panel on the left.', 'popup-by-supsystic') : __('CES Form: choose a form in the panel on the left.', 'popup-by-supsystic'));
      echo '<div class="ppsgen-builder-placeholder" ' . $box . '><div style="padding:24px;border:1px dashed #c3c4c7;border-radius:4px;text-align:center;color:#50575e;background:#fff;">' . esc_html($text) . '</div></div>';
      return;
    }
    $notes = [];
    if (empty($found['active'])) {
      $notes[] = $type === 'popup' ? __('This popup is turned off in CES, so the site does not show it.', 'popup-by-supsystic') : __('This form is turned off in CES, so the site does not show it.', 'popup-by-supsystic');
    }
    echo '<div class="ppsgen-builder-preview" ' . $box . '>';
    if ($type === 'popup' && $display === 'popup') {
      // "Display by popup rules": a card of the popup with what decides its showing (it never opens in the editor)
      // translators: %s - the popup trigger, e.g. "When page loads"
      echo '<div class="ppsgen-builder-badge" style="display:inline-flex;align-items:center;gap:6px;margin:0 0 6px;padding:4px 8px;font-size:12px;line-height:18px;color:#1d2327;background:#e6fbfb;border:1px solid #4ae8ea;border-radius:4px;">'
        . esc_html(sprintf(__('Shown by its rules: %s', 'popup-by-supsystic'), $found['trigger'] ?? '')) . '</div>';
    }
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_url / esc_attr
    echo PpsgenBuilderBlocks::previewIframe($type, $id);
    foreach ($notes as $note) {
      echo '<div style="margin-top:6px;color:#50575e;font-size:12px;">' . esc_html($note) . '</div>';
    }
    echo '</div>';
  }

  protected function content_template() {}
}

class PpsgenElementorFormWidget extends PpsgenElementorObjectWidget
{
  protected function objectType(): string
  {
    return 'form';
  }

  public function get_name()
  {
    return 'supsystic-ces-form';
  }

  public function get_title()
  {
    return __('CES Form', 'popup-by-supsystic');
  }

  public function get_icon()
  {
    return 'supsystic-el-icon';
  }

  public function get_keywords()
  {
    return ['ces', 'form', 'contact', 'subscribe', 'newsletter', 'lead', 'supsystic'];
  }
}

class PpsgenElementorPopupWidget extends PpsgenElementorObjectWidget
{
  protected function objectType(): string
  {
    return 'popup';
  }

  public function get_name()
  {
    return 'supsystic-ces-popup';
  }

  public function get_title()
  {
    return __('CES Popup', 'popup-by-supsystic');
  }

  public function get_icon()
  {
    return 'supsystic-el-icon';
  }

  public function get_keywords()
  {
    return ['ces', 'popup', 'modal', 'optin', 'subscribe', 'supsystic'];
  }
}
