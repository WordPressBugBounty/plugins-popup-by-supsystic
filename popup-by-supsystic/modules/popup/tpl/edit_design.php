<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$options = $this->options;
$settings = !empty($options['settings']) ? $options['settings'] : '';
$design = !empty($options['design']) ? $options['design'] : '';
$fields = !empty($options['fields']) ? $options['fields'] : '';
$prefix = 'data[popup]';
$sprefix = 'data[popup][design]';
$component->setNamePrefix($sprefix);
?>
<div class="ppsgenComponentsList">
<?php
// CES 2.4 Design → Styles: the choices it remembers (theme colours, chosen styles); empty until the owner picks one
if (is_array($design)) {
  foreach (['ces_theme_main', 'ces_theme_accent', 'ces_theme_text', 'ces_theme_bg', 'ces_theme_radius', 'ces_close_style', 'ces_button_style', 'ces_list_style', 'popup_close_shadow', 'popup_close_corner'] as $cesKey) {
    $component->hidden('[' . $cesKey . ']', ['value' => $component->value($design[$cesKey] ?? null, '')]);
  }
} else {
  foreach (['ces_theme_main', 'ces_theme_accent', 'ces_theme_text', 'ces_theme_bg', 'ces_theme_radius', 'ces_close_style', 'ces_button_style', 'ces_list_style', 'popup_close_shadow', 'popup_close_corner'] as $cesKey) {
    $component->hidden('[' . $cesKey . ']', ['value' => '']);
  }
}
?>
  <h3><?php esc_html_e('Design Options', 'popup-by-supsystic'); ?></h3>
  <h4><?php esc_html_e('Popup Styles', 'popup-by-supsystic'); ?></h4>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Show with Overlay', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[show_overlay]', [
        'checked' => $component->value($design['show_overlay'] ?? null, '1'),
        'class' => 'data-option-toggle-trigger',
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_overlay]" data-toggle-val="1">
    <div class="ppsgenComponentLabel">
      <?php esc_html_e('Overlay Background Type', 'popup-by-supsystic'); ?>
    </div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[overlay_bg_type]', [
        'options' => [
          'color' => esc_attr__('Color', 'popup-by-supsystic'),
          'image' => esc_attr__('Image', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenSW120 data-option-toggle-trigger',
        'selected' => $component->value($design['overlay_bg_type'] ?? null, 'color'),
      ]); ?>
    </div>
  </div>
  <div data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_overlay]" data-toggle-val="1">
    <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[overlay_bg_type]" data-toggle-val="color">
      <div class="ppsgenComponentLabel">
        <?php esc_html_e('Overlay Background Color', 'popup-by-supsystic'); ?>
      </div>
      <div class="ppsgenComponentOptionInline">
        <?php $component->colorpicker('[popup_background_overlay]', [
          'value' => $component->value($design['popup_background_overlay'] ?? null, 'rgba(0,0,0,0.5)'),
        ]); ?>
      </div>
    </div>
  </div>
  <div data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_overlay]" data-toggle-val="1">
    <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[overlay_bg_type]" data-toggle-val="image">
      <div class="ppsgenComponentLabel">
        <?php esc_html_e('Overlay Background Image', 'popup-by-supsystic'); ?>
      </div>
      <div class="ppsgenComponentOption">
        <?php ppsgen_render_background_image_picker($component, '[overlay_bg_image]', $component->value($design['overlay_bg_image'] ?? null, '')); ?>
        <?php ppsgen_render_background_image_props($component, 'overlay', (array) $design, 'rgba(255,255,255,0.2)'); ?>
      </div>
    </div>
  </div>
  <div class="ppsgenComponentRow"
    data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_overlay]"
    data-toggle-val="1">
    <div class="ppsgenComponentLabel"
      data-notice-label="<?php esc_attr_e('Overlay Backdrop Filter', 'popup-by-supsystic'); ?>">
    </div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[overlay_bg_filter]', [
        'options' => $component->backdropFilterUnits(),
        'class' => 'ppsgenSW80 data-option-toggle-trigger',
        'selected' => $component->value($design['overlay_bg_filter'] ?? null, ''),
      ]); ?>
      <?php $component->number('[overlay_bg_filter_size]', [
        'value' => $component->value($design['overlay_bg_filter_size'] ?? null, '0'),
        'attrs' => 'min="0" max="100" class="ppsgenW60"',
      ]); ?>
      <span class="ppsgenComponentOptionInline"
        data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[overlay_bg_filter]"
        data-toggle-val="blur">
        <?php esc_html_e('from 0 to 10 in px', 'popup-by-supsystic'); ?>
      </span>
      <span class="ppsgenComponentOptionInline"
        data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[overlay_bg_filter]"
        data-toggle-val="brightness, contrast, grayscale, invert, opacity, sepia, saturate,">
        <?php esc_html_e('from 0 to 100 in %', 'popup-by-supsystic'); ?>
      </span>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Popup Show Animation', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->text('[popup_anim_show]', [
        'value' => $component->value($design['popup_anim_show'] ?? null),
        'attrs' => ' readonly class="popupShowAnimationInput"',
      ]); ?>
      <div class="ppsgenShowAnimationBtn" data-anim-type="in" data-target="popupShowAnimationInput"><?php esc_html_e('Show Animation List', 'popup-by-supsystic'); ?></div>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Popup Hide Animation', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->text('[popup_anim_hide]', [
        'value' => $component->value($design['popup_anim_hide'] ?? null),
        'attrs' => ' readonly class="popupHideAnimationInput"',
      ]); ?>
      <div class="ppsgenShowAnimationBtn" data-anim-type="out" data-target="popupHideAnimationInput"><?php esc_html_e('Show Animation List', 'popup-by-supsystic'); ?></div>
    </div>
  </div>
  <div id="ppsgenAnimOverlay" style="display:none;">
    <div class="ppsgenAnimOverlayBg"></div>
    <div class="ppsgenAnimOverlayContent">
      <div class="ppsgenAnimClose">&times;</div>
      <h3><?php esc_html_e('Select Animation', 'popup-by-supsystic'); ?></h3>
      <p><?php esc_html_e('Press double click to select animation.', 'popup-by-supsystic'); ?></p>
      <div class="ppsgenAnimGrid"></div>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Popup Position', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[popup_contaner_position]', [
        'options' => [
          'top-left' => 'Top Left',
          'top-center' => 'Top Center',
          'top-right' => 'Top Right',
          'center-left' => 'Center Left',
          'center' => 'Center',
          'center-right' => 'Center Right',
          'bottom-left' => 'Bottom Left',
          'bottom-center' => 'Bottom Center',
          'bottom-right' => 'Bottom Right',
        ],
        'class' => 'data-option-toggle-trigger',
        'selected' => $component->value($design['popup_contaner_position'] ?? null, 'center'),
      ]); ?>
    </div>
  </div>
  <?php // "Push the site header down" (CES 2.3.0, B214): a bar at the top moves the site down instead of covering it ?>
  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[popup_contaner_position]" data-toggle-val="top-left,top-center,top-right">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Push the site header down', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('While the popup is on the screen, the whole site moves down by its height, a fixed or sticky header too, so nothing is covered. It slides back when the popup closes. Off: the popup lies over the top of the site.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[popup_push_page]', [
        'checked' => $component->value($design['popup_push_page'] ?? null, '0') === '1',
        'class' => 'data-option-toggle-trigger',
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[popup_push_page]" data-toggle-val="1">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Header CSS selector (optional)', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('CES finds the header of most themes itself. Only if yours still hides under the popup, enter its CSS selector, for example #masthead or .site-header.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->text('[popup_push_selector]', [
        'value' => $component->value($design['popup_push_selector'] ?? null, ''),
        'attrs' => 'placeholder="#masthead, .site-header"',
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Place the popup', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Next to a page element: the popup Position above then means the side of that element (top left, below, right...). The popup follows the element when the page scrolls.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[popup_anchor]', [
        'options' => [
          '' => esc_html__('On the screen', 'popup-by-supsystic'),
          'element' => esc_html__('Next to a page element', 'popup-by-supsystic'),
          'click' => esc_html__('Next to the last clicked element', 'popup-by-supsystic'),
        ],
        'class' => 'data-option-toggle-trigger',
        'selected' => $component->value($design['popup_anchor'] ?? null, ''),
      ]); ?>
      <span class="ppsgenComponentOptionInline" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[popup_anchor]" data-toggle-val="element">
        <?php $component->text('[popup_anchor_selector]', [
          'value' => $component->value($design['popup_anchor_selector'] ?? null, ''),
          'attrs' => 'placeholder="#my-button, .my-class"',
        ]); ?>
      </span>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Popup Padding (inner indent)', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php
      esc_html_e('top', 'popup-by-supsystic');
      $component->number('[popup_padding][top]', [
        'value' => $component->value($design['popup_padding']['top'] ?? null, '10'),
        'attrs' => 'class="ppsgenW60"',
      ]);
      $component->select('[popup_padding][top_unit]', [
        'options' => $component->getUnits(),
        'class' => 'ppsgenSW55',
        'selected' => $component->value($design['popup_padding']['top_unit'] ?? null, 'px'),
      ]);
      ?>
      <?php
      esc_html_e('right', 'popup-by-supsystic');
      $component->number('[popup_padding][right]', [
        'value' => $component->value($design['popup_padding']['right'] ?? null, '10'),
        'attrs' => ' class="ppsgenW60"',
      ]);
      $component->select('[popup_padding][right_unit]', [
        'options' => $component->getUnits(),
        'class' => 'ppsgenSW55',
        'selected' => $component->value($design['popup_padding']['right_unit'] ?? null, 'px'),
      ]);
      ?>
      <?php
      esc_html_e('bottom', 'popup-by-supsystic');
      $component->number('[popup_padding][bottom]', [
        'value' => $component->value($design['popup_padding']['bottom'] ?? null, '10'),
        'attrs' => ' class="ppsgenW60"',
      ]);
      $component->select('[popup_padding][bottom_unit]', [
        'options' => $component->getUnits(),
        'class' => 'ppsgenSW55',
        'selected' => $component->value($design['popup_padding']['bottom_unit'] ?? null, 'px'),
      ]);
      ?>
      <?php
      esc_html_e('left', 'popup-by-supsystic');
      $component->number('[popup_padding][left]', [
        'value' => $component->value($design['popup_padding']['left'] ?? null, '10'),
        'attrs' => ' class="ppsgenW60"',
      ]);
      $component->select('[popup_padding][left_unit]', [
        'options' => $component->getUnits(),
        'class' => 'ppsgenSW55',
        'selected' => $component->value($design['popup_padding']['left_unit'] ?? null, 'px'),
      ]);
      ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Width', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[popup_width_select]', [
        'options' => [
          'manual' => 'Manual',
          'auto' => 'Auto',
          'initial' => 'Initial',
          'inherit' => 'Inherit',
        ],
        'class' => 'data-option-toggle-trigger',
        'selected' => $component->value($design['popup_width_select'] ?? null, 'manual'),
      ]); ?>
      <span class="ppsgenComponentOptionInline" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[popup_width_select]" data-toggle-val="manual">
        <?php $component->number('[popup_width]', [
          'value' => $component->value($design['popup_width'] ?? null, '100'),
          'attrs' => 'min="0" class="ppsgenW60"',
        ]); ?>
        <?php $component->select('[popup_width_unit]', [
          'options' => $component->getUnits(),
          'class' => '',
          'selected' => $component->value($design['popup_width_unit'] ?? null, 'percent'),
        ]); ?>
      </span>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Small screens', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Stack: the columns go under each other on tablets and phones. Scale: the popup keeps its desktop layout and is scaled down to fit the screen (never below 50%, then it stacks). Check it with the Tablet and Phone preview.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[small_screens]', [
        'options' => [
          'stack' => esc_html__('Stack the columns', 'popup-by-supsystic'),
          'scale' => esc_html__('Scale the whole popup down', 'popup-by-supsystic'),
        ],
        'class' => '',
        'selected' => $component->value($design['small_screens'] ?? null, 'stack'),
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Max-width', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[popup_max_width_select]', [
        'options' => [
          'auto' => 'Auto',
          'initial' => 'Initial',
          'inherit' => 'Inherit',
          'manual' => 'Manual',
        ],
        'class' => 'data-option-toggle-trigger',
        'selected' => $component->value($design['popup_max_width_select'] ?? null, 'auto'),
      ]); ?>
      <span class="ppsgenComponentOptionInline" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[popup_max_width_select]" data-toggle-val="manual">
        <?php $component->number('[popup_max_width]', [
          'value' => $component->value($design['popup_max_width'] ?? null, '100'),
          'attrs' => 'min="0" class="ppsgenW60"',
        ]); ?>
        <?php $component->select('[popup_max_width_unit]', [
          'options' => $component->getUnits(),
          'class' => '',
          'selected' => $component->value($design['popup_max_width_unit'] ?? null, 'percent'),
        ]); ?>
      </span>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Height', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[popup_height_select]', [
        'options' => [
          'manual' => 'Manual',
          'auto' => 'Auto',
          'initial' => 'Initial',
          'inherit' => 'Inherit',
        ],
        'class' => 'data-option-toggle-trigger',
        'selected' => $component->value($design['popup_height_select'] ?? null, 'auto'),
      ]); ?>
      <span class="ppsgenComponentOptionInline" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[popup_height_select]" data-toggle-val="manual">
        <?php $component->number('[popup_height]', [
          'value' => $component->value($design['popup_height'] ?? null, '100'),
          'attrs' => 'min="0" class="ppsgenW60"',
        ]); ?>
        <?php $component->select('[popup_height_unit]', [
          'options' => $component->getUnits(),
          'class' => '',
          'selected' => $component->value($design['popup_height_unit'] ?? null, 'percent'),
        ]); ?>
      </span>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Max-height', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[popup_max_height_select]', [
        'options' => [
          'auto' => 'Auto',
          'initial' => 'Initial',
          'inherit' => 'Inherit',
          'manual' => 'Manual',
        ],
        'class' => 'data-option-toggle-trigger',
        'selected' => $component->value($design['popup_max_height_select'] ?? null, 'auto'),
      ]); ?>
      <span class="ppsgenComponentOptionInline" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[popup_max_height_select]" data-toggle-val="manual">
        <?php $component->number('[popup_max_height]', [
          'value' => $component->value($design['popup_max_height'] ?? null, '100'),
          'attrs' => 'min="0" class="ppsgenW60"',
        ]); ?>
        <?php $component->select('[popup_max_height_unit]', [
          'options' => $component->getUnits(),
          'class' => '',
          'selected' => $component->value($design['popup_max_height_unit'] ?? null, 'percent'),
        ]); ?>
      </span>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Border', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->number('[popup_border]', [
        'value' => $component->value($design['popup_border'] ?? null, '1'),
        'attrs' => 'min="0" class="ppsgenW60"',
      ]); ?>
      <?php $component->select('[popup_border_unit]', [
        'options' => $component->getUnits(),
        'class' => '',
        'selected' => $component->value($design['popup_border_unit'] ?? null, 'px'),
      ]); ?>
      <?php $component->select('[popup_border_style]', [
        'options' => [
          'solid' => 'solid',
          'dotted' => 'dotted',
          'dashed' => 'dashed',
          'double' => 'double',
          'groove' => 'groove',
          'ridge' => 'ridge',
          'inset' => 'inset',
          'outset' => 'outset',
          'none' => 'none',
          'hidden' => 'hidden',
        ],
        'class' => '',
        'selected' => $component->value($design['popup_border_style'] ?? null, 'solid'),
      ]); ?>
      <?php $component->colorpicker('[popup_border_color]', [
        'value' => $component->value($design['popup_border_color'] ?? null, '#dddddd'),
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Border Radius', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->number('[popup_border_radius]', [
        'value' => $component->value($design['popup_border_radius'] ?? null, '10'),
        'attrs' => 'min="0" class="ppsgenW60"',
      ]); ?>
      <?php $component->select('[popup_border_radius_unit]', [
        'options' => $component->getUnits(),
        'class' => '',
        'selected' => $component->value($design['popup_border_radius_unit'] ?? null, 'px'),
      ]); ?>
    </div>
  </div>
  <?php if (false) { ?>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Overflow', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[popup_overflow]', [
        'options' => [
          '' => '',
          'auto' => 'Auto',
          'visible' => 'Visible',
          'hidden ' => 'Hidden',
          'scroll' => 'Scroll',
        ],
        'class' => '',
        'selected' => $component->value($design['popup_overflow'] ?? null, ''),
      ]); ?>
      <?php esc_html_e('Overflow-X', 'popup-by-supsystic'); ?>
      <?php $component->select('[popup_overflow_x]', [
        'options' => [
          '' => '',
          'auto' => 'Auto',
          'visible' => 'Visible',
          'hidden ' => 'Hidden',
          'scroll' => 'Scroll',
        ],
        'class' => '',
        'selected' => $component->value($design['popup_overflow_x'] ?? null, ''),
      ]); ?>
      <?php esc_html_e('Overflow-Y', 'popup-by-supsystic'); ?>
      <?php $component->select('[popup_overflow_y]', [
        'options' => [
          '' => '',
          'auto' => 'Auto',
          'visible' => 'Visible',
          'hidden ' => 'Hidden',
          'scroll' => 'Scroll',
        ],
        'class' => '',
        'selected' => $component->value($design['popup_overflow_y'] ?? null, ''),
      ]); ?>
    </div>
  </div>
  <?php } ?>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Scrollbar Size', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[popup_scrollbar_size]', [
        'options' => [
          '' => esc_attr__('Default', 'popup-by-supsystic'),
          'xs' => 'XS',
          's' => 'S',
          'm' => 'M',
          'l' => 'L',
          'xl' => 'XL',
        ],
        'class' => 'ppsgenSW80',
        'selected' => $component->value($design['popup_scrollbar_size'] ?? null, 'm'),
      ]); ?>
      <?php esc_html_e('Style', 'popup-by-supsystic'); ?>
      <?php $component->select('[popup_scrollbar_style]', [
        'options' => [
          'square' => esc_attr__('Square', 'popup-by-supsystic'),
          'rounded' => esc_attr__('Rounded', 'popup-by-supsystic'),
          'pill' => esc_attr__('Pill', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenSW120',
        'selected' => $component->value($design['popup_scrollbar_style'] ?? null, 'rounded'),
      ]); ?>
      <?php esc_html_e('Buttons', 'popup-by-supsystic'); ?>
      <?php $component->checkboxToggle('[popup_scrollbar_buttons]', [
        'checked' => $component->value($design['popup_scrollbar_buttons'] ?? null, '1'),
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Scrollbar Colors', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php esc_html_e('Track', 'popup-by-supsystic'); ?>
      <?php $component->colorpicker('[popup_scrollbar_track_color]', [
        'value' => $component->value($design['popup_scrollbar_track_color'] ?? null, 'rgba(0,0,0,0.08)'),
      ]); ?>
      <?php esc_html_e('Thumb', 'popup-by-supsystic'); ?>
      <?php $component->colorpicker('[popup_scrollbar_thumb_color]', [
        'value' => $component->value($design['popup_scrollbar_thumb_color'] ?? null, '#7c8aa5'),
      ]); ?>
      <?php esc_html_e('Hover', 'popup-by-supsystic'); ?>
      <?php $component->colorpicker('[popup_scrollbar_thumb_hover_color]', [
        'value' => $component->value($design['popup_scrollbar_thumb_hover_color'] ?? null, '#4f5f7f'),
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Scrollbar Button Colors', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php esc_html_e('Button', 'popup-by-supsystic'); ?>
      <?php $component->colorpicker('[popup_scrollbar_button_color]', [
        'value' => $component->value($design['popup_scrollbar_button_color'] ?? null, 'rgba(0,0,0,0.12)'),
      ]); ?>
      <?php esc_html_e('Hover', 'popup-by-supsystic'); ?>
      <?php $component->colorpicker('[popup_scrollbar_button_hover_color]', [
        'value' => $component->value($design['popup_scrollbar_button_hover_color'] ?? null, 'rgba(0,0,0,0.22)'),
      ]); ?>
      <?php esc_html_e('Corner', 'popup-by-supsystic'); ?>
      <?php $component->colorpicker('[popup_scrollbar_corner_color]', [
        'value' => $component->value($design['popup_scrollbar_corner_color'] ?? null, 'rgba(0,0,0,0)'),
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel"><?php esc_html_e('Background Type', 'popup-by-supsystic'); ?></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[popup_bg_type]', [
        'options' => [
          'color' => esc_attr__('Color', 'popup-by-supsystic'),
          'image' => esc_attr__('Image', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenSW120 data-option-toggle-trigger',
        'selected' => $component->value($design['popup_bg_type'] ?? null, 'color'),
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[popup_bg_type]" data-toggle-val="color">
    <div class="ppsgenComponentLabel"><?php esc_html_e('Background Color', 'popup-by-supsystic'); ?></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->colorpicker('[popup_background]', [
        'value' => $component->value($design['popup_background'] ?? null, '#ffffff'),
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[popup_bg_type]" data-toggle-val="image">
    <div class="ppsgenComponentLabel"><?php esc_html_e('Background Image', 'popup-by-supsystic'); ?></div>
    <div class="ppsgenComponentOption">
      <?php ppsgen_render_background_image_picker($component, '[popup_bg_image]', $component->value($design['popup_bg_image'] ?? null, '')); ?>
      <?php ppsgen_render_background_image_props($component, 'popup', (array) $design, 'rgba(255,255,255,0.2)'); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel"
      data-notice-label="<?php esc_attr_e('Background Backdrop Filter', 'popup-by-supsystic'); ?>">
    </div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->select('[popup_bg_filter]', [
        'options' => $component->backdropFilterUnits(),
        'class' => 'ppsgenSW80 data-option-toggle-trigger',
        'selected' => $component->value($design['popup_bg_filter'] ?? null, ''),
      ]); ?>
      <?php $component->number('[popup_bg_filter_size]', [
        'value' => $component->value($design['popup_bg_filter_size'] ?? null, '0'),
        'attrs' => 'min="0" max="100" placeholder="" class="ppsgenW60"',
      ]); ?>
      <span class="ppsgenComponentOptionInline"
        data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[popup_bg_filter]"
        data-toggle-val="blur">
        <?php esc_html_e('from 0 to 10 in px', 'popup-by-supsystic'); ?>
      </span>
      <span class="ppsgenComponentOptionInline"
        data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[popup_bg_filter]"
        data-toggle-val="brightness, contrast, grayscale, invert, opacity, sepia, saturate,">
        <?php esc_html_e('from 0 to 100 in %', 'popup-by-supsystic'); ?>
      </span>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Box Shadow', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php
      $component->number('[popup_box_shadow][top]', [
        'value' => $component->value($design['popup_box_shadow']['top'] ?? null, '0'),
        'attrs' => 'class="ppsgenW60"',
      ]);
      $component->select('[popup_box_shadow][top_unit]', [
        'options' => $component->getUnits(),
        'class' => 'ppsgenSW55',
        'selected' => !empty($design['popup_box_shadow']['top_unit']) ? $component->value($design['popup_box_shadow']['top_unit'] ?? null) : 'px',
      ]);
      ?>
      <?php
      $component->number('[popup_box_shadow][right]', [
        'value' => $component->value($design['popup_box_shadow']['right'] ?? null, '0'),
        'attrs' => ' class="ppsgenW60"',
      ]);
      $component->select('[popup_box_shadow][right_unit]', [
        'options' => $component->getUnits(),
        'class' => 'ppsgenSW55',
        'selected' => !empty($design['popup_box_shadow']['right_unit']) ? $component->value($design['popup_box_shadow']['right_unit'] ?? null) : 'px',
      ]);
      ?>
      <?php
      $component->number('[popup_box_shadow][bottom]', [
        'value' => $component->value($design['popup_box_shadow']['bottom'] ?? null, '0'),
        'attrs' => ' class="ppsgenW60"',
      ]);
      $component->select('[popup_box_shadow][bottom_unit]', [
        'options' => $component->getUnits(),
        'class' => 'ppsgenSW55',
        'selected' => !empty($design['popup_box_shadow']['bottom_unit']) ? $component->value($design['popup_box_shadow']['bottom_unit'] ?? null) : 'px',
      ]);
      ?>
      <?php
      $component->number('[popup_box_shadow][left]', [
        'value' => $component->value($design['popup_box_shadow']['left'] ?? null, '0'),
        'attrs' => ' class="ppsgenW60"',
      ]);
      $component->select('[popup_box_shadow][left_unit]', [
        'options' => $component->getUnits(),
        'class' => 'ppsgenSW55',
        'selected' => !empty($design['popup_box_shadow']['left_unit']) ? $component->value($design['popup_box_shadow']['left_unit'] ?? null) : 'px',
      ]);
      ?>
      <?php $component->colorpicker('[popup_box_shadow_color]', [
        'value' => $component->value($design['popup_box_shadow_color'] ?? null),
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Text Shadow', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php
      $component->number('[popup_text_shadow][top]', [
        'value' => $component->value($design['popup_text_shadow']['top'] ?? null, '0'),
        'attrs' => 'class="ppsgenW60"',
      ]);
      $component->select('[popup_text_shadow][top_unit]', [
        'options' => $component->getUnits(),
        'class' => 'ppsgenSW55',
        'selected' => !empty($design['popup_text_shadow']['top_unit']) ? $component->value($design['popup_text_shadow']['top_unit'] ?? null) : 'px',
      ]);
      ?>
      <?php
      $component->number('[popup_text_shadow][right]', [
        'value' => $component->value($design['popup_text_shadow']['right'] ?? null, '0'),
        'attrs' => ' class="ppsgenW60"',
      ]);
      $component->select('[popup_text_shadow][right_unit]', [
        'options' => $component->getUnits(),
        'class' => 'ppsgenSW55',
        'selected' => !empty($design['popup_text_shadow']['right_unit']) ? $component->value($design['popup_text_shadow']['right_unit'] ?? null) : 'px',
      ]);
      ?>
      <?php
      $component->number('[popup_text_shadow][left]', [
        'value' => $component->value($design['popup_text_shadow']['left'] ?? null, '0'),
        'attrs' => ' class="ppsgenW60"',
      ]);
      $component->select('[popup_text_shadow][left_unit]', [
        'options' => $component->getUnits(),
        'class' => 'ppsgenSW55',
        'selected' => !empty($design['popup_text_shadow']['left_unit']) ? $component->value($design['popup_text_shadow']['left_unit'] ?? null) : 'px',
      ]);
      ?>
      <?php $component->colorpicker('[popup_text_shadow_color]', [
        'value' => $component->value($design['popup_text_shadow_color'] ?? null),
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Font Styles', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->fontFamilySelect('[popup_font_family]', [
        'class' => 'ppsgenSW160',
        'selected' => $component->value($design['popup_font_family'] ?? null, 'Default'),
      ]); ?>
      <?php $component->number('[popup_font_size]', [
        'value' => $component->value($design['popup_font_size'] ?? null, '14'),
        'attrs' => 'min="0" class="ppsgenW60"',
      ]); ?>
      <?php $component->select('[popup_font_size_unit]', [
        'options' => $component->getUnits(),
        'class' => 'ppsgenSW55',
        'selected' => $component->value($design['popup_font_size_unit'] ?? null, 'px'),
      ]); ?>
      <?php $component->colorpicker('[popup_font_color]', [
        'value' => $component->value($design['popup_font_color'] ?? '#000000'),
      ]); ?>
      <?php $component->select('[popup_font_style]', [
        'options' => $component->getFontStyles(),
        'class' => '',
        'selected' => $component->value($design['popup_font_style'] ?? null, 'normal'),
      ]); ?>
      <?php $component->select('[popup_font_weight]', [
        'options' => $component->getFontWeight(),
        'class' => '',
        'selected' => $component->value($design['popup_font_weight'] ?? null, 'normal'),
      ]); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Close Button Style', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <div class="ppsgenComponentOptionInline">
        <span class="ppsgenSWI120"><?php esc_html_e('Style', 'popup-by-supsystic'); ?></span>
        <?php $component->select('[popup_close_style]', [
          'options' => [
            'square' => 'Square',
            'rounded' => 'Rounded',
            'circle' => 'Circle',
          ],
          'class' => 'ppsgenSWI120',
          'selected' => $component->value($design['popup_close_style'] ?? null, 'center'),
        ]); ?>
      </div>
      <div class="ppsgenComponentOptionInline">
        <span class="ppsgenSWI120"><?php esc_html_e('Icon Size', 'popup-by-supsystic'); ?></span>
        <?php $component->number('[popup_close_icon_size]', [
          'value' => $component->value($design['popup_close_icon_size'] ?? null, '14'),
          'attrs' => 'min="0" class="ppsgenSWI55"',
        ]); ?>
      </div>
      <div class="ppsgenComponentOptionInline">
        <span class="ppsgenSWI120"><?php esc_html_e('Background Size', 'popup-by-supsystic'); ?></span>
        <?php $component->number('[popup_close_bg_size]', ['value' => $component->value($design['popup_close_bg_size'] ?? null, '30'), 'attrs' => 'min="0" class="ppsgenSWI55"']); ?>
      </div>
      <div class="ppsgenComponentOptionInline">
        <span class="ppsgenSWI120"><?php esc_html_e('Icon Color (default/hover)', 'popup-by-supsystic'); ?></span>
        <?php $component->colorpicker('[popup_close_icon_color]', ['value' => $component->value($design['popup_close_icon_color'] ?? '#ffffff')]); ?>
        <?php $component->colorpicker('[popup_close_icon_color_hover]', ['value' => $component->value($design['popup_close_icon_color_hover'] ?? '#000000')]); ?>
      </div>
      <div class="ppsgenComponentOptionInline">
        <span class="ppsgenSWI120"><?php esc_html_e('Background Color (default/hover)', 'popup-by-supsystic'); ?></span>
        <?php $component->colorpicker('[popup_close_bg_color]', ['value' => $component->value($design['popup_close_bg_color'] ?? '#000000')]); ?>
        <?php $component->colorpicker('[popup_close_bg_color_hover]', ['value' => $component->value($design['popup_close_bg_color_hover'] ?? '#ffffff')]); ?>
      </div>
      <div class="ppsgenComponentOptionInline">
        <span class="ppsgenSWI120"><?php esc_html_e('Position (top/right)', 'popup-by-supsystic'); ?></span>
        <?php $component->number('[popup_close_position_top]', ['value' => $component->value($design['popup_close_position_top'] ?? null, '-12'), 'attrs' => ' class="ppsgenSWI55"']); ?>
        <?php $component->number('[popup_close_position_right]', ['value' => $component->value($design['popup_close_position_right'] ?? null, '-12'), 'attrs' => ' class="ppsgenSWI55"']); ?>
      </div>
      <div class="ppsgenComponentOptionInline">
        <span class="ppsgenSWI120"><?php esc_html_e('Border', 'popup-by-supsystic'); ?></span>
        <?php $component->number('[popup_close_border]', [
          'value' => $component->value($design['popup_close_border'] ?? null, '1'),
          // a fine border such as 1.5px (the AI's close button) must not stop the popup's Save
          'attrs' => 'min="0" step="any" class="ppsgenSWI55"',
        ]); ?>
        <?php $component->select('[popup_close_border_unit]', [
          'options' => $component->getUnits(),
          'class' => 'ppsgenSWI55',
          'selected' => $component->value($design['popup_close_border_unit'] ?? null, 'px'),
        ]); ?>
        <?php $component->select('[popup_close_border_style]', [
          'options' => [
            'solid' => 'solid',
            'dotted' => 'dotted',
            'dashed' => 'dashed',
            'double' => 'double',
            'groove' => 'groove',
            'ridge' => 'ridge',
            'inset' => 'inset',
            'outset' => 'outset',
            'none' => 'none',
            'hidden' => 'hidden',
          ],
          'class' => 'ppsgenSWI90',
          'selected' => $component->value($design['popup_close_border_style'] ?? null, 'solid'),
        ]); ?>
      </div>
      <div class="ppsgenComponentOptionInline">
        <span class="ppsgenSWI120"><?php esc_html_e('Border Color (default/hover)', 'popup-by-supsystic'); ?></span>
        <?php $component->colorpicker('[popup_close_border_color]', [
          'value' => $component->value($design['popup_close_border_color'] ?? null, '#000000'),
        ]); ?>
        <?php $component->colorpicker('[popup_close_border_color_hover]', [
          'value' => $component->value($design['popup_close_border_color_hover'] ?? null, '#000000'),
        ]); ?>
      </div>
    </div>
  </div>
</div>
