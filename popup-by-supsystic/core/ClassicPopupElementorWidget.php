<?php

if (!defined('ABSPATH')) {
  exit();
}

/** Elementor widget "Popup (Classic)": offered in the Classic mode; placed widgets keep working in both modes */
class PpsgenElementorClassicPopupWidget extends \Elementor\Widget_Base
{
  public function get_name()
  {
    return 'supsystic-classic-popup';
  }

  public function get_title()
  {
    return __('Popup (Classic)', 'popup-by-supsystic');
  }

  public function get_icon()
  {
    return 'supsystic-el-icon';
  }

  public function get_categories()
  {
    return ['supsystic'];
  }

  public function get_keywords()
  {
    return ['popup', 'classic', 'modal', 'supsystic'];
  }

  public function show_in_panel()
  {
    return PpsgenClassicPopupInsert::offered();
  }

  protected function register_controls()
  {
    $options = ['' => __('— Select a popup —', 'popup-by-supsystic')];
    foreach (PpsgenClassicPopupInsert::popups() as $o) {
      $options[(string) $o['id']] = $o['name'] . ' (#' . $o['id'] . ')' . (empty($o['active']) ? ' — ' . __('off', 'popup-by-supsystic') : '');
    }
    $embedOk = PpsgenClassicPopupInsert::embedAvailable();
    $this->start_controls_section('content', ['label' => __('Popup (Classic)', 'popup-by-supsystic')]);
    $this->add_control('object_id', ['label' => __('Popup', 'popup-by-supsystic'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => $options, 'default' => '']);
    $this->add_control('display', [
      'label' => __('Display', 'popup-by-supsystic'),
      'type' => \Elementor\Controls_Manager::SELECT,
      'options' => $embedOk
        ? ['popup' => __('Display by popup rules', 'popup-by-supsystic'), 'embed' => __('Display as embedded element', 'popup-by-supsystic')]
        : ['popup' => __('Display by popup rules', 'popup-by-supsystic')],
      'default' => 'popup',
      'description' => $embedOk
        ? __('By popup rules: on this page the popup opens by its own trigger and rules set in Classic PopUp. Embedded: the popup content is shown right here (popups with the trigger "Build-in page"; others show by their rules).', 'popup-by-supsystic')
        : __('Showing a Classic popup inside the page needs Classic PopUp PRO and the popup trigger "Build-in page". New popups made in CES can be embedded in CES Free.', 'popup-by-supsystic'),
    ]);
    $this->end_controls_section();
  }

  protected function render()
  {
    $s = $this->get_settings_for_display();
    $id = absint($s['object_id'] ?? 0);
    $display = ($s['display'] ?? 'popup') === 'embed' && PpsgenClassicPopupInsert::canEmbed($id) ? 'embed' : 'popup';
    if (!class_exists('PpsgenBuilderBlocks') || !PpsgenBuilderBlocks::isElementorEditor()) {
      echo PpsgenClassicPopupInsert::render($id, $display); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Classic PopUp shortcode output
      return;
    }
    // Editor: a card (the popup never opens in the editor)
    $found = null;
    foreach (PpsgenClassicPopupInsert::popups() as $o) {
      if ($o['id'] === $id) {
        $found = $o;
      }
    }
    $text = $found ? $found['name'] . ' (#' . $found['id'] . ')' : __('Popup (Classic): choose a popup in the panel on the left.', 'popup-by-supsystic');
    $badge = $found ? ($display === 'embed' ? __('Shown inside the page', 'popup-by-supsystic') : sprintf(__('Shown by its rules: %s', 'popup-by-supsystic'), $found['trigger'])) : '';
    echo '<div style="font:13px/1.5 -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;padding:16px;border:1px dashed #c3c4c7;border-radius:4px;background:#fff;color:#1d2327;">'
      . '<strong>' . esc_html__('Popup (Classic)', 'popup-by-supsystic') . '</strong><div>' . esc_html($text) . '</div>'
      . ($badge !== '' ? '<div style="display:inline-block;margin-top:6px;padding:2px 8px;font-size:12px;background:#e6fbfb;border:1px solid #4ae8ea;border-radius:4px;">' . esc_html($badge) . '</div>' : '')
      . ($found && empty($found['active']) ? '<div style="margin-top:6px;color:#50575e;font-size:12px;">' . esc_html__('This popup is turned off in Classic PopUp, so the site does not show it.', 'popup-by-supsystic') . '</div>' : '')
      . '</div>';
  }
}
