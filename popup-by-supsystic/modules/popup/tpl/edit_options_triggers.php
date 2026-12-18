<?php
// CES 2.3.0 triggers (free and PRO editors): the settings of "On exit" on phones, "Scroll to an element", "Hover over
// an element" and "Custom JS event". Expects $component (name prefix = the settings prefix), $settings, $sprefix and
// $popup_id from the including template. New settings only: a popup saved before has none of them and works as before.
// The two "On exit" switches are shown by ppsgen.backend.whenwhere.js (data-ces-show-on), not by data-toggle-name: a
// hidden data-toggle row has its switches turned off on load, and new popups have them on.
if (!defined('ABSPATH')) {
  exit();
}
$trigSettings = is_array($settings) ? $settings : [];
$trigId = (int) ($popup_id ?? 0);
?>
<div class="ppsgenComponentRow cesWWExitRow" data-ces-show-on="on_exit">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Also on phones', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Phones have no mouse: the popup shows when the visitor scrolls up fast, taps Back, or comes back to the tab after leaving it.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->checkboxToggle('[on_exit_mobile]', [
      'checked' => $component->value($trigSettings['on_exit_mobile'] ?? null, '0'),
      'class' => '',
    ]); ?>
  </div>
</div>

<div class="ppsgenComponentRow cesWWExitRow" data-ces-show-on="on_exit">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Computers: only through the top edge', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('The popup shows when the mouse leaves the page towards the tabs or the address bar, not when it slips off a side.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->checkboxToggle('[on_exit_top]', [
      'checked' => $component->value($trigSettings['on_exit_top'] ?? null, '0'),
      'class' => '',
    ]); ?>
  </div>
</div>

<div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="scroll_element">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Element', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('The popup shows when this element comes into view. A CSS id or class, for example #pricing or .comments.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->text('[show_on_scroll_element]', [
      'value' => $component->value($trigSettings['show_on_scroll_element'] ?? null, ''),
      'attrs' => 'placeholder="#pricing" maxlength="200" autocomplete="off" spellcheck="false"',
    ]); ?>
  </div>
</div>

<div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="hover_element">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Element', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('The popup shows when the mouse moves over this element (on phones, when it is tapped). A CSS id or class, for example #buy-button or .menu-item-help.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->text('[show_on_hover_element]', [
      'value' => $component->value($trigSettings['show_on_hover_element'] ?? null, ''),
      'attrs' => 'placeholder=".buy-button" maxlength="200" autocomplete="off" spellcheck="false"',
    ]); ?>
  </div>
</div>

<div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="js_event">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Event name', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Open the popup from your own code, a theme or another plugin.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->text('[show_on_js_event]', [
      'value' => $component->value($trigSettings['show_on_js_event'] ?? null, 'ces:open'),
      'attrs' => 'placeholder="ces:open" maxlength="60" autocomplete="off" spellcheck="false"',
    ]); ?>
    <p class="cesWWCode">
      <span><?php esc_html_e('For example:', 'popup-by-supsystic'); ?></span>
      <code>CES.open(<?php echo esc_html((string) ($trigId ?: 'ID')); ?>);</code>
      <code>document.dispatchEvent(new CustomEvent('ces:open', { detail: { id: <?php echo esc_html((string) ($trigId ?: 'ID')); ?> } }));</code>
    </p>
  </div>
</div>
