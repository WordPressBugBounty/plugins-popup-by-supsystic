<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$options = $this->options;
$settings = !empty($options['settings']) ? $options['settings'] : '';
$prefix = 'data[popup]';
$sprefix = 'data[popup][settings]';
$component->setNamePrefix($prefix);
$popup_id = !empty($options['obj_id']) ? $options['obj_id'] : 0;
?>
<div class="ppsgenComponentsList">
  <h3><?php esc_html_e('General Options', 'popup-by-supsystic'); ?></h3>

  <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Popup is Enabled', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->checkboxToggle('[active]', ['checked' => $component->value($options['active'] ?? null, '1'), 'class' => 'data-option-toggle-trigger']); ?>
      </div>
    </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Popup Name', 'popup-by-supsystic'); ?>"  ></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[name]', ['value' => $component->value($options['name'] ?? null), 'attrs' => ' ']); ?>
    </div>
  </div>

  <?php $component->setNamePrefix($sprefix); ?>

  <h3><?php esc_html_e('When to Show Popup', 'popup-by-supsystic'); ?></h3>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('When to Show Popup', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select when the popup should be displayed.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[show_on]', [
        'options' => [
          'page_load' => esc_html__('When the page loads', 'popup-by-supsystic'),
          'click_on_page' => esc_html__('Click anywhere on the page', 'popup-by-supsystic'),
          'click_on_element' => esc_html__('Click on an element', 'popup-by-supsystic'),
          'scroll_window' => esc_html__('Scroll', 'popup-by-supsystic'),
          'on_exit' => esc_html__('Exit intent', 'popup-by-supsystic'),
          'page_bottom' => esc_html__('Bottom of the page', 'popup-by-supsystic'),
          'after_inactive' => esc_html__('After inactivity', 'popup-by-supsystic'),
          'after_comment' => esc_html__('After a comment or review', 'popup-by-supsystic'),
          'after_checkout' => esc_html__('After checkout', 'popup-by-supsystic'),
          'link_follow' => esc_html__('On link follow', 'popup-by-supsystic'),
          'build_in_page' => esc_html__('Inside the page', 'popup-by-supsystic'),
          'adblock_detected' => esc_html__('AdBlock detected', 'popup-by-supsystic'),
          'visit_several_pages' => esc_html__('Several pages visited', 'popup-by-supsystic'),
          // CES 2.3.0
          'scroll_element' => esc_html__('Scroll to an element', 'popup-by-supsystic'),
          'hover_element' => esc_html__('Hover over an element', 'popup-by-supsystic'),
          'js_event' => esc_html__('Custom JS event', 'popup-by-supsystic'),
          // PRO: the editor shows it with the PRO chip, a click opens the PRO window
          'pro_added_to_cart' => esc_html__('Added to cart - WooCommerce', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenselect data-option-toggle-trigger',
        'selected' => $component->value($settings['show_on'] ?? null, 'page_load'),
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="page_load">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Enable Page Load Delay', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Enable delay before showing the popup on page load.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[show_on_page_load_delay]', [
        'checked' => $component->value($settings['show_on_page_load_delay'] ?? null),
        'class' => 'data-option-toggle-trigger',
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on_page_load_delay]" data-toggle-val="1">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Page Load Delay', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Time in seconds before showing the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->number('[show_on_page_load_delay]', [
        'value' => $component->value($settings['show_on_page_load_delay'] ?? null, ''),
        'attrs' => 'placeholder="0" ',
      ]); ?>
      <span><?php esc_html_e('sec', 'popup-by-supsystic'); ?></span>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="page_load">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Count Time from First Site Load', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Count delay from the first site load instead of page load.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[page_load_global_delay]', [
        'checked' => $component->value($settings['page_load_global_delay'] ?? null),
        'class' => '',
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="click_on_element">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Click on Element Code', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Copy and paste the code into your link or element to open the popup on click.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <span><?php esc_html_e('Use this onclick attribute in your HTML:', 'popup-by-supsystic'); ?></span>
      <textarea readonly rows="1" cols="50" style="resize:none;" >onclick="supsysticCesShowPopup(<?php echo esc_html($popup_id); ?>, this);"</textarea>
      <span><?php esc_html_e('Or use this for menu item URL or Title Attribute:', 'popup-by-supsystic'); ?></span>
      <input type="text" readonly value="<?php ppsgen_esc_attr('#supsystic-ces-popup-' . $popup_id); ?>">
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="click_on_element">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Click on Element Delay', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Enable delay before showing the popup on element click.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[show_on_click_on_el_delay]', [
        'checked' => $component->value($settings['show_on_click_on_el_delay'] ?? null),
        'class' => 'data-option-toggle-trigger',
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on_click_on_el_delay]" data-toggle-val="1">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Click on Element Delay Time', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Time in seconds before showing the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->number('[show_on_click_on_el_delay]', [
        'value' => $component->value($settings['show_on_click_on_el_delay'] ?? null, '0'),
        'attrs' => 'placeholder="0" ',
      ]); ?>
      <span><?php esc_html_e('sec', 'popup-by-supsystic'); ?></span>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="scroll_window">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Scroll Window Delay', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Enable delay before showing the popup on scroll.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[show_on_scroll_window_delay]', [
        'checked' => $component->value($settings['show_on_scroll_window_delay'] ?? null),
        'class' => 'data-option-toggle-trigger',
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on_scroll_window_delay]" data-toggle-val="1">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Scroll Window Delay Time', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Time in seconds after first scroll.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->number('[show_on_scroll_window_delay]', [
        'value' => $component->value($settings['show_on_scroll_window_delay'] ?? null, '0'),
        'attrs' => 'placeholder="0" ',
      ]); ?>
      <span><?php esc_html_e('sec', 'popup-by-supsystic'); ?></span>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="scroll_window">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Scroll Window Percentage', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Enable showing popup after scrolling a percentage of the page.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[show_on_scroll_window_perc_scroll]', [
        'checked' => $component->value($settings['show_on_scroll_window_perc_scroll'] ?? null),
        'class' => 'data-option-toggle-trigger',
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on_scroll_window_perc_scroll]" data-toggle-val="1">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Scroll Window Percentage Value', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Percentage of total scroll to trigger the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->number('[show_on_scroll_window_perc_scroll]', [
        'value' => $component->value($settings['show_on_scroll_window_perc_scroll'] ?? null, '0'),
        'attrs' => 'placeholder="0" ',
      ]); ?>
      <span><?php esc_html_e('percent', 'popup-by-supsystic'); ?></span>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="after_inactive">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Inactivity Time', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Time in seconds of user inactivity before showing the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->number('[show_on_after_inactive_value]', [
        'value' => $component->value($settings['show_on_after_inactive_value'] ?? null, '10'),
        'attrs' => 'placeholder="10" class=""',
      ]); ?>
      <span><?php esc_html_e('sec', 'popup-by-supsystic'); ?></span>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="link_follow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link Follow Code', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Copy and paste the code into your link to open the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <input type="text" readonly value="<?php ppsgen_esc_attr('#supsystic-ces-popup-' . $popup_id); ?>">
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="link_follow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link Follow Delay', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Enable delay before showing the popup on link follow.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[show_on_link_follow_delay]', [
        'checked' => $component->value($settings['show_on_link_follow_delay'] ?? null),
        'class' => 'data-option-toggle-trigger',
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on_link_follow_delay]" data-toggle-val="1">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link Follow Delay Time', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Time in seconds before showing the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->number('[show_on_link_follow_delay]', [
        'value' => $component->value($settings['show_on_link_follow_delay'] ?? null, '0'),
        'attrs' => 'placeholder="0" class=""',
      ]); ?>
      <span><?php esc_html_e('sec', 'popup-by-supsystic'); ?></span>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="build_in_page">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Build-in Page Code', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Copy and paste the code into your page to embed the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <input type="text" readonly value="<?php ppsgen_esc_attr('[supsystic-ces-popup id="' . $popup_id . '" embed="1"]'); ?>">
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_on]" data-toggle-val="visit_several_pages">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Pages to Visit', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Number of pages the user must visit to show the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->number('[visit_page_cnt]', [
        'value' => $component->value($settings['visit_page_cnt'] ?? null, ''),
        'attrs' => 'placeholder="1" class=""',
      ]); ?>
    </div>
  </div>

  <?php include PPSGEN_PLUGIN_DIR . 'modules/popup/tpl/edit_options_triggers.php'; ?>

    <h3><?php esc_html_e('When to Close Popup', 'popup-by-supsystic'); ?></h3>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('When to Close Popup', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select when the popup should close automatically.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->select('[close_on]', [
          'options' => [
            'user_close' => esc_html__('After user closes it', 'popup-by-supsystic'),
            'overlay_click' => esc_html__('Click outside popup', 'popup-by-supsystic'),
            // PRO: the When & where chips show them with the PRO chip, a click opens the PRO window
            'pro_after_action' => esc_html__('Only after submit CES Form', 'popup-by-supsystic'),
            'pro_after_time' => esc_html__('After time passed', 'popup-by-supsystic'),
          ],
          'class' => 'ppsgenselect data-option-toggle-trigger',
          'selected' => $component->value($settings['close_on'] ?? null, 'user_close'),
        ]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[close_on]" data-toggle-val="overlay_click">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Hide Close Button', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Hide the close button.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->checkboxToggle('[hide_close_btn]', [
          'checked' => $component->value($settings['hide_close_btn'] ?? null, '1'),
          'class' => '',
        ]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Come-back tab title', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('After this popup has shown, the browser tab title changes to this text while the visitor is in another tab, and back when they return. Empty: the text from Settings › Popups, when it is on.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->text('[tab_title_text]', ['value' => $component->value($settings['tab_title_text'] ?? null, ''), 'attrs' => 'maxlength="80" placeholder="' . esc_attr__('e.g. Your 10% code is waiting', 'popup-by-supsystic') . '"']); ?>
      </div>
    </div>

  <?php include PPSGEN_PLUGIN_DIR . 'modules/popup/tpl/edit_options_targeting.php'; ?>

  <h3><?php esc_html_e('Whom to Show Popup', 'popup-by-supsystic'); ?></h3>

  <?php include PPSGEN_PLUGIN_DIR . 'modules/contact/tpl/audience_rows.php'; ?>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Show to', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select the audience to show the popup to.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[show_to]', [
        'options' => [
          'everyone' => esc_html__('Everyone', 'popup-by-supsystic'),
          'first_time_visit' => esc_html__('For first-time visitors', 'popup-by-supsystic'),
          'count_times' => esc_html__('Limited number of times', 'popup-by-supsystic'),
          // Free since 2.3.0 (Classic Popup had it for free; ppsgen.frontend.popups.js checks it)
          'until_make_action' => esc_html__('Until make action in PopUp', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenselect data-option-toggle-trigger',
        'selected' => $component->value($settings['show_to'] ?? null, 'everyone'),
      ]); ?>
      <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_to]" data-toggle-val="until_make_action">
        <?php esc_html_e('To track popup interaction, just add the class "ppsgenPopupActionTrigger" to an element in the Popup Template Builder.', 'popup-by-supsystic'); ?>
      </div>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_to]" data-toggle-val="until_make_action">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Remember for Days', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Number of days to remember users after an action.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->text('[show_to_until_make_action_days]', [
        'value' => $component->value($settings['show_to_until_make_action_days'] ?? null, '30'),
        'attrs' => 'placeholder="30" style="width: 50px;"',
      ]); ?>
      <span><?php esc_html_e('days', 'popup-by-supsystic'); ?></span>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_to]" data-toggle-val="first_time_visit">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Remember for Days', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Number of days to remember first-time visitors.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->text('[show_to_first_time_visit_days]', [
        'value' => $component->value($settings['show_to_first_time_visit_days'] ?? null, '30'),
        'attrs' => 'placeholder="30"  style="width: 50px;"',
      ]); ?>
      <span><?php esc_html_e('days', 'popup-by-supsystic'); ?></span>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_to]" data-toggle-val="count_times">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Show Times', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Number of times to show the popup within a period.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->text('[count_times_num]', [
        'value' => $component->value($settings['count_times_num'] ?? null, '1'),
        'attrs' => 'placeholder="1"  style="width: 40px;"',
      ]); ?>
      <span><?php esc_html_e('times in a', 'popup-by-supsystic'); ?></span>
      <?php $component->select('[count_times_mes]', [
        'options' => [
          'hour' => esc_html__('hour', 'popup-by-supsystic'),
          'day' => esc_html__('day', 'popup-by-supsystic'),
          'week' => esc_html__('week', 'popup-by-supsystic'),
          'month' => esc_html__('month', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenselect',
        'selected' => $component->value($settings['count_times_mes'] ?? null, 'day'),
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Hide/Show for Devices', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select whether to hide or show the popup for specific devices.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[hide_for_devices_action]', [
        'options' => [
          '' => esc_html__('Select an option', 'popup-by-supsystic'),
          'show' => esc_html__('Show only', 'popup-by-supsystic'),
          'hide' => esc_html__('Hide', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenselect data-option-toggle-trigger',
        'selected' => $component->value($settings['hide_for_devices_action'] ?? null, ''),
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[hide_for_devices_action]" data-toggle-val="show,hide">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Devices', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select specific devices to show or hide the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->selectmultiple('[hide_for_devices][]', [
        'options' => [
          'mobile' => esc_html__('Mobile', 'popup-by-supsystic'),
          'tablet' => esc_html__('Tablet', 'popup-by-supsystic'),
          'desktop' => esc_html__('Desktop PC', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenselect',
        'selected' => !empty($settings['hide_for_devices']) ? $settings['hide_for_devices'] : [],
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Hide/Show for Post Types', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select whether to hide or show the popup for specific post types.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[hide_for_post_types_action]', [
        'options' => [
          '' => esc_html__('Select an option', 'popup-by-supsystic'),
          'show' => esc_html__('Show only', 'popup-by-supsystic'),
          'hide' => esc_html__('Hide', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenselect data-option-toggle-trigger',
        'selected' => $component->value($settings['hide_for_post_types_action'] ?? null, ''),
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[hide_for_post_types_action]" data-toggle-val="show,hide">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Post Types', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select specific post types to show or hide the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->selectmultiple('[hide_for_post_types][]', [
        'options' => $this->getModel()->getPostTypes(),
        'class' => 'ppsgenselect',
        'selected' => !empty($settings['hide_for_post_types']) ? $settings['hide_for_post_types'] : [],
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Hide/Show for IPs', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select whether to hide or show the popup for specific IPs.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[hide_for_ips_action]', [
        'options' => [
          '' => esc_html__('Select an option', 'popup-by-supsystic'),
          'show' => esc_html__('Show only', 'popup-by-supsystic'),
          'hide' => esc_html__('Hide', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenselect data-option-toggle-trigger',
        'selected' => $component->value($settings['hide_for_ips_action'] ?? null, ''),
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[hide_for_ips_action]" data-toggle-val="show,hide">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('IP Addresses', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Enter IP addresses to show or hide the popup (comma-separated).', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->textarea('[hide_for_ips]', [
        'value' => $component->value($settings['hide_for_ips'] ?? null, ''),
        'attrs' => 'style="width: 100%;"',
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Hide/Show for Languages', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select whether to hide or show the popup for specific languages.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[hide_for_languages_action]', [
        'options' => [
          '' => esc_html__('Select an option', 'popup-by-supsystic'),
          'show' => esc_html__('Show only', 'popup-by-supsystic'),
          'hide' => esc_html__('Hide', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenselect data-option-toggle-trigger',
        'selected' => $component->value($settings['hide_for_languages_action'] ?? null, ''),
      ]); ?>
    </div>
  </div>

  <?php
  // Countries: Free since 2.3.0 (user, 2026-12-03). The visitor's country comes from the IP address (the database
  // shipped with CES, or the GeoLite add-on when it is installed); PopupViewPpsgen::canShowPopup checks it
  $countryAction = $settings['hide_for_countries_action'] ?? ($settings['pro_hide_for_countries_action'] ?? null);
  $countryList = $settings['hide_for_countries'] ?? ($settings['pro_hide_for_countries'] ?? []);
  ?>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Hide/Show for Countries', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select whether to hide or show the popup for specific countries.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[hide_for_countries_action]', [
        'options' => [
          '' => esc_html__('Select an option', 'popup-by-supsystic'),
          'show' => esc_html__('Show only', 'popup-by-supsystic'),
          'hide' => esc_html__('Hide', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenselect data-option-toggle-trigger',
        'selected' => $component->value(in_array($countryAction, ['show', 'hide'], true) ? $countryAction : null, ''),
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[hide_for_countries_action]" data-toggle-val="show,hide">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Countries', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select specific countries to show or hide the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->selectmultiple('[hide_for_countries][]', [
        'options' => $component->getCountries(),
        'class' => 'ppsgenselect',
        'selected' => array_map('strval', (array) $countryList),
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Hide/Show for Search Engines or Social Media', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e(
      'Select whether to hide or show the popup for specific search engines or social media.',
      'popup-by-supsystic',
    ); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[hide_for_search_engines_action]', [
            'options' => [
              '' => esc_html__('Select an option', 'popup-by-supsystic'),
              'show' => esc_html__('Show only', 'popup-by-supsystic'),
              'hide' => esc_html__('Hide', 'popup-by-supsystic'),
            ],
            'class' => 'ppsgenselect data-option-toggle-trigger',
            'selected' => $component->value($settings['hide_for_search_engines_action'] ?? null, ''),
          ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[hide_for_search_engines_action]" data-toggle-val="show,hide">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Search Engines or Social Media', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select specific search engines or social media to show or hide the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->selectmultiple('[hide_for_search_engines][]', [
            'options' => $this->getModel()->getSearchEngines(),
            'class' => 'ppsgenselect',
            'selected' => !empty($settings['hide_for_search_engines']) ? $settings['hide_for_search_engines'] : [],
          ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Hide/Show for URL Match', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select whether to hide or show the popup for specific URL patterns.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[hide_preg_url_action]', [
            'options' => [
              '' => esc_html__('Select an option', 'popup-by-supsystic'),
              'show' => esc_html__('Show only', 'popup-by-supsystic'),
              'hide' => esc_html__('Hide', 'popup-by-supsystic'),
            ],
            'class' => 'ppsgenselect data-option-toggle-trigger',
            'selected' => $component->value($settings['hide_preg_url_action'] ?? null, ''),
          ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[hide_preg_url_action]" data-toggle-val="show,hide">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('URL Patterns', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('One per line or comma: /pricing/* (* is a wildcard), a part of the address such as /blog/, or a regular expression.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[hide_preg_url]', [
            'value' => $component->value($settings['hide_preg_url'] ?? null, ''),
            'attrs' => 'placeholder="/page/*" class="" style="width: 100%;"',
          ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Hide/Show for User Roles', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select whether to hide or show the popup for specific user roles.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[hide_for_user_roles_action]', [
            'options' => [
              '' => esc_html__('Select an option', 'popup-by-supsystic'),
              'show' => esc_html__('Show only', 'popup-by-supsystic'),
              'hide' => esc_html__('Hide', 'popup-by-supsystic'),
            ],
            'class' => 'ppsgenselect data-option-toggle-trigger',
            'selected' => $component->value($settings['hide_for_user_roles_action'] ?? null, ''),
          ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[hide_for_user_roles_action]" data-toggle-val="show,hide">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('User Roles', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select specific user roles to show or hide the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php
          $userRoles = array_reverse(wp_roles()->get_names(), true);
$component->selectmultiple('[hide_for_user_roles][]', [
  'options' => $userRoles,
  'class' => 'ppsgenselect',
  'selected' => !empty($settings['hide_for_user_roles']) ? $settings['hide_for_user_roles'] : [],
]);
?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[hide_for_languages_action]" data-toggle-val="show,hide">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Languages', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select specific languages to show or hide the popup.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->selectmultiple('[hide_for_languages][]', [
        'options' => $component->getLanguages(),
        'class' => 'ppsgenselect',
        'selected' => !empty($settings['hide_for_languages']) ? $settings['hide_for_languages'] : [],
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Hide for Logged-in Users', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Hide the popup for logged-in users.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[hide_for_logged_in]', [
        'checked' => $component->value($settings['hide_for_logged_in'] ?? null, '0'),
        'class' => '',
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Show Only for Logged-in Users', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Show the popup only for logged-in users.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[show_for_logged_in]', [
        'checked' => $component->value($settings['show_for_logged_in'] ?? null, '0'),
        'class' => '',
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Hide Other Popups', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Hide other active popups when this popup is displayed.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[hide_other]', [
        'checked' => $component->value($settings['hide_other'] ?? null, '0'),
        'class' => '',
      ]); ?>
    </div>
  </div>

  <?php if (!empty($options['obj_id'])) { ?>
  <?php include PPSGEN_PLUGIN_DIR . 'modules/popup/tpl/edit_options_conditions.php'; ?>

  <h3><?php esc_html_e('Date Info', 'popup-by-supsystic'); ?></h3>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Date Time Created', 'popup-by-supsystic'); ?>"  ></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[created_at]', ['value' => $component->value($options['created_at'] ?? null), 'attrs' => 'readonly ']); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Date Time Updated', 'popup-by-supsystic'); ?>"  ></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[updated_at]', ['value' => $component->value($options['updated_at'] ?? null), 'attrs' => 'readonly ']); ?>
    </div>
  </div>
  <?php } ?>

</div>