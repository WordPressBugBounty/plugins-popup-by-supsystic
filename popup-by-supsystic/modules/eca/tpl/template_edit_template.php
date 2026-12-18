<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$options = $this->options;
$settings = !empty($options['settings']) ? $options['settings'] : '';
$fields = !empty($options['fields']) ? $options['fields'] : '';
$prefix = 'data[template]';
$component->setNamePrefix('');
$element_types = [
  'row' => esc_html__('Step 1. Row', 'popup-by-supsystic'),
  'column' => esc_html__('Step 2. Column', 'popup-by-supsystic'),
  'email_content' => esc_html__('Step 3. Email Step/Campaign Content', 'popup-by-supsystic'),
  'unsubscribe' => esc_html__('Step 3. Unsubscribe Link', 'popup-by-supsystic'),
  'title' => esc_html__('Step 3. Title', 'popup-by-supsystic'),
  'textarea' => esc_html__('Step 3. Textarea (Editor)', 'popup-by-supsystic'),
  'image' => esc_html__('Step 3. Image', 'popup-by-supsystic'),
  // 'svg_icon' => esc_html__('Step 3. SVG Icon', 'ppsgen'),
  'button' => esc_html__('Step 3. Button', 'popup-by-supsystic'),
  'pro' => esc_html__('Step 3. Posts (PRO)', 'popup-by-supsystic'),
  'woo_categories' => esc_html__('Step 3. Woo Categories', 'popup-by-supsystic'),
  'woo_tags' => esc_html__('Step 3. Woo Tags', 'popup-by-supsystic'),
  'woo_attributes' => esc_html__('Step 3. Woo Attributes', 'popup-by-supsystic'),
  'woo_products' => esc_html__('Step 3. Woo Products', 'popup-by-supsystic'),
];
$parent_types = ['row', 'column'];
?>

<div class="ppsgenTemplateFields">
  <div class="ppsgenTemplateFieldsLeft">
    <div class="ppsgenCfbContainer">
      <div class="ppsgenCfbAddFieldWrapper">
        <div class="ppsgenCfbAddFieldLabel"><?php esc_html_e('Choose Element', 'popup-by-supsystic'); ?></div>
        <select class="ppsgenCfbAddFieldList ppsgenCfbAddOtherFieldList">
          <?php if (!empty($element_types)) {
            foreach ($element_types as $type => $type_name) {
              $disabledAttr = in_array($type, ['woo_categories', 'woo_tags', 'woo_attributes', 'woo_products'], true) ? ' disabled="disabled"' : '';
              echo '<option data-field-type="' . esc_attr($type) . '" value=""' . $disabledAttr . '>' . esc_html($type_name) . '</option>';
            }
          } ?>
        </select>
        <div class="ppsgenCfbAddFieldBtn ppsgenCfbAddOtherFieldBtn"><?php esc_html_e('Add to Template', 'popup-by-supsystic'); ?></div>
      </div>

      <div class="ppsgenCfbFieldsWrapper">
        <?php if (!empty($fields)) {
          $tree = $this->templateEditBuildFieldsTree($fields);
          foreach ($tree as $field) {
            $html = $this->templateEditRenderField($field, $parent_types);
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo $this->getFrame()->core('helper')->wpKses($html);
          }
        } ?>
      </div>
      <div class="ppsgenCffOptionContainerSubtitle">
        <div><span class="dashicons dashicons-editor-help"></span><?php esc_html_e('Preview only: Elements are shown as an imitation of email tables for layout purposes and are not the final design.', 'popup-by-supsystic'); ?></div>
        <div><span class="dashicons dashicons-editor-help"></span><?php esc_html_e('Click and hold the mouse button to drag and change the order of fields inside the container. Row -> Column -> (Other Fields)', 'popup-by-supsystic'); ?></div>
        <div><span class="dashicons dashicons-editor-help"></span><?php esc_html_e('Click on a field you added to display its options in the right panel.', 'popup-by-supsystic'); ?></div>
      </div>
    </div>
  </div>

  <div class="ppsgenTemplateFieldsRight" style="display:none;">
    <div class="ppsgenComponentsList ppsgenCffOptionContainer">
      <div class="ppsgenCffOptionContainerTitle"><?php esc_html_e('Elements Options', 'popup-by-supsystic'); ?></div>
      <div class="ppsgenCffOptionContainerSubtitle" style="display:none;">
        <span class="dashicons dashicons-editor-help"></span>
        <?php esc_html_e('You can override the selected field options below. Changes will apply only to this Template.', 'popup-by-supsystic'); ?>
      </div>

      <?php $component->hidden('field_key'); ?>
      <?php $component->hidden('field_type'); ?>
      <?php $component->hidden('field_id'); ?>
      <?php $component->hidden('parent_key'); ?>
      <?php $component->hidden('order_index'); ?>

      <div class="ppsgenCffActionBtns">
        <div class="ppsgenCffDuplicateBtn"><span class="dashicons dashicons-admin-page"></span> <?php esc_html_e('Duplicate Selected Element', 'popup-by-supsystic'); ?></div>
        <div class="ppsgenCffDeleteBtn"><span class="dashicons dashicons-trash"></span> <?php esc_html_e('Delete Selected Element', 'popup-by-supsystic'); ?></div>
      </div>

      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentListTitle"><?php esc_html_e('Display Settings', 'popup-by-supsystic'); ?></div>
      </div>

      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Width', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOptionInline">
          <?php $component->select('width_select', [
              'options' => ['manual' => 'Manual', 'auto' => 'Auto'],
              'class' => 'data-option-toggle-trigger',
              'selected' => 'auto',
            ]); ?>
          <span class="ppsgenComponentOptionInline" data-toggle-name="width_select" data-toggle-val="manual">
            <?php $component->number('width', ['value' => '100', 'attrs' => 'step=".1" min="0" max="100" class="ppsgenW60"']); ?>

            <span class="ppsgenComponentOptionInline">
              <?php $component->select('width_unit', ['options' => ['percent' => '%'], 'class' => '', 'selected' => 'percent']); ?>
            </span>

          </span>
        </div>
      </div>

      <div class="ppsgenComponentRow" data-field-type-hide="column">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Max-width', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOptionInline">
          <?php $component->select('max_width_select', [
              'options' => ['auto' => 'Auto', 'manual' => 'Manual'],
              'class' => 'data-option-toggle-trigger',
              'selected' => 'auto',
            ]); ?>
          <span class="ppsgenComponentOptionInline" data-toggle-name="max_width_select" data-toggle-val="manual">
            <?php $component->number('max_width', ['value' => '100', 'attrs' => 'step=".1" min="0" class="ppsgenW60"']); ?>
            <?php $component->select('max_width_unit', ['options' => $component->getTableUnits(), 'class' => '', 'selected' => 'percent']); ?>
          </span>
        </div>
      </div>

      <div class="ppsgenComponentRow" data-field-type="title, button, textarea, image">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Display Type', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOptionInline">
          <?php $component->select('display_type', ['options' => ['block' => 'block', 'inline-block' => 'inline-block', 'inline' => 'inline'], 'selected' => 'block']); ?>
        </div>
      </div>

      <div class="ppsgenComponentListTabBtns">
        <div class="ppsgenComponentListTabBtn ppsgenComponentListTabBtnActive" data-tab="general"><?php esc_html_e('General Settings', 'popup-by-supsystic'); ?></div>
        <div class="ppsgenComponentListTabBtn" data-tab="design"><?php esc_html_e('Design & Styles', 'popup-by-supsystic'); ?></div>
      </div>

      <div class="ppsgenComponentListTab ppsgenComponentListTabActive" data-tab="general">

        <div class="ppsgenComponentRow">
          <div class="ppsgenComponentListTitle"><?php esc_html_e('Specific Element Settings', 'popup-by-supsystic'); ?></div>
        </div>

        <!-- Icon Specific Options -->
        <div class="ppsgenComponentRow" data-field-type="svg_icon">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('SVG Icon', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOptionInline" style="width:100%;">
            <?php $component->text('svg_icon', ['attrs' => 'class="ppsgenSvgIconInput" style="width:100%; max-width:300px;"']); ?>
            <div class="ppsgenShowUndrIconBtn" data-target="ppsgenSvgIconInput"><?php esc_html_e('Show Icons List', 'popup-by-supsystic'); ?></div>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="svg_icon">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('SVG Icon Color', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOptionInline" style="width:100%;">
            <?php $component->colorpicker('svg_icon_color', ['value' => '']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="svg_icon">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link URL', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->text('icon_url', ['attrs' => 'placeholder="https://"']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="svg_icon">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Title', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->text('icon_title', ['attrs' => 'placeholder="' . __('Follow on Instagram', 'popup-by-supsystic') . '"']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="svg_icon">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Target', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->select('icon_target', ['options' => ['' => '', '_self' => __('Same Tab', 'popup-by-supsystic'), '_blank' => __('New Tab', 'popup-by-supsystic')], 'selected' => '']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="svg_icon">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Rel', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->select('icon_rel', [
                          'options' => [
                            '' => '',
                            'follow' => __('Follow', 'popup-by-supsystic'),
                            'nofollow' => __('No Follow', 'popup-by-supsystic'),
                            'nofollow sponsored' => __('No Follow + Sponsored', 'popup-by-supsystic'),
                            'follow sponsored' => __('Follow + Sponsored', 'popup-by-supsystic'),
                          ],
                          'selected' => '',
                        ]); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="column">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Vertical Align Inside Container', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->select('vertical_align', ['options' => ['' => '', 'top' => __('Top', 'popup-by-supsystic'), 'middle' => __('Middle', 'popup-by-supsystic'), 'bottom' => __('Bottom', 'popup-by-supsystic')], 'selected' => '']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="column">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Horizontal Align Inside Container', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->select('horizontal_align', ['options' => ['' => '', 'left' => __('Left', 'popup-by-supsystic'), 'center' => __('Center', 'popup-by-supsystic'), 'right' => __('Right', 'popup-by-supsystic')], 'selected' => '']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Text/Img/Svg Align', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->select('text_align', ['options' => $component->getTextAlign()]); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="title">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Title Tag', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->select('title_tag', ['options' => ['h1' => 'h1', 'h2' => 'h2', 'h3' => 'h3', 'h4' => 'h4', 'h5' => 'h5', 'h6' => 'h6'], 'selected' => 'h1']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="title">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Title Text', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->text('title_text'); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="unsubscribe">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Unsubscribe Text', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->text('unsubscribe_text'); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="textarea">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Textarea Content', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php wp_editor('', 'html_textarea_content', [
              'textarea_name' => 'html_textarea_content',
              'textarea_rows' => 6,
              'media_buttons' => true,
              'wpautop' => false,
              'teeny' => false,
              'tinymce' => true,
              'quicktags' => true,
            ]); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="image">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Image SRC', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Enter the Source URL for the image.', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <div class="ppsgenEcaImageSrcPicker">
              <?php $component->text('image_src', ['attrs' => 'placeholder="https://" class="ppsgen-media-upload ppsgenEcaImageSrcInput"']); ?>
              <button type="button" class="ppsgen-media-upload-btn ppsgenEcaImageSrcMediaBtn">
                <span class="dashicons dashicons-format-image"></span>
              </button>
              <span class="ppsgenEcaImageSrcPreviewWrap" aria-hidden="true">
                <img class="ppsgenEcaImageSrcPreview" alt="" />
              </span>
            </div>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="image">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Title', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->text('image_title', ['attrs' => 'placeholder="' . __('Follow on Instagram', 'popup-by-supsystic') . '"']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="image">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link URL', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('(Optional) Enter the redirect URL after click on image.', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->text('image_url', ['attrs' => 'placeholder="https://"']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="image">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Target', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->select('image_target', ['options' => ['' => '', '_self' => __('Same Tab', 'popup-by-supsystic'), '_blank' => __('New Tab', 'popup-by-supsystic')], 'selected' => '']); ?>
          </div>
        </div>

        <!-- Button Specific Options -->
        <div class="ppsgenComponentRow" data-field-type="button">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Button Text', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->text('button_text', ['attrs' => 'placeholder="Click Me"']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="button">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link URL', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->text('button_url', ['attrs' => 'placeholder="https://"']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="button">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Target', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <?php $component->select('button_target', ['options' => ['' => '', '_self' => __('Same Tab', 'popup-by-supsystic'), '_blank' => __('New Tab', 'popup-by-supsystic')], 'selected' => '']); ?>
          </div>
        </div>

      </div>

      <div class="ppsgenComponentListTab" data-tab="design">

        <div class="ppsgenComponentRow">
          <div class="ppsgenComponentListTitle"><?php esc_html_e('Design & Styles', 'popup-by-supsystic'); ?></div>
        </div>

        <div class="ppsgenComponentRow" data-field-type-hide="row">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Padding (inner indent)', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <div class="ppsgenComponentOptionInline">
              <?php
              esc_html_e('top', 'popup-by-supsystic');
$component->number('padding_top', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('padding_top_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
              <?php
esc_html_e('right', 'popup-by-supsystic');
$component->number('padding_right', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('padding_right_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
            </div>
            <div class="ppsgenComponentOptionInline">
              <?php
esc_html_e('bottom', 'popup-by-supsystic');
$component->number('padding_bottom', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('padding_bottom_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
              <?php
esc_html_e('left', 'popup-by-supsystic');
$component->number('padding_left', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('padding_left_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
            </div>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type-hide="row, column">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Margin (outer indent)', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <div class="ppsgenComponentOptionInline">
              <?php
esc_html_e('top', 'popup-by-supsystic');
$component->number('margin_top', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('margin_top_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
              <?php
esc_html_e('right', 'popup-by-supsystic');
$component->number('margin_right', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('margin_right_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
            </div>
            <div class="ppsgenComponentOptionInline">
              <?php
esc_html_e('bottom', 'popup-by-supsystic');
$component->number('margin_bottom', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('margin_bottom_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
              <?php
esc_html_e('left', 'popup-by-supsystic');
$component->number('margin_left', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('margin_left_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
            </div>
          </div>
        </div>

        <div class="ppsgenComponentRow">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Border', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <div class="ppsgenComponentOptionInline">
              <?php $component->number('border', ['value' => '0', 'attrs' => 'min="0" class="ppsgenSWI55"']); ?>
              <?php $component->select('border_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']); ?>
              <?php $component->select('border_style', [
  'options' => ['solid' => 'solid', 'dotted' => 'dotted', 'dashed' => 'dashed', 'double' => 'double', 'groove' => 'groove', 'ridge' => 'ridge', 'inset' => 'inset', 'outset' => 'outset', 'none' => 'none', 'hidden' => 'hidden'],
  'class' => 'ppsgenSWI90',
  'selected' => 'solid',
]); ?>
            </div>
            <div class="ppsgenComponentOptionInline">
              <?php $component->colorpicker('border_color', ['value' => '']); ?>
            </div>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type-hide="row, column">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Border Radius', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOptionInline">
            <?php $component->number('border_radius', ['value' => '0', 'attrs' => 'min="0" class="ppsgenW60"']); ?>
            <?php $component->select('border_radius_unit', ['options' => $component->getTableUnits(), 'class' => '', 'selected' => 'px']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Background', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <div class="ppsgenComponentOptionInline">
              <?php $component->colorpicker('background', ['value' => '']); ?> <?php esc_html_e('Default', 'popup-by-supsystic'); ?>
            </div>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="title, button, textarea, unsubscribe">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Font Family', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOptionInline">
            <?php $component->select('font_family', ['options' => $component->getEmailFonts(true), 'class' => '', 'selected' => 'default']); ?>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="title, button, textarea, unsubscribe">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Font Styles', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <div class="ppsgenComponentOptionInline">
              <?php esc_html_e('Size', 'popup-by-supsystic'); ?>
              <?php $component->number('font_size', ['value' => '14', 'attrs' => 'min="0" class="ppsgenSWI55"']); ?>
              <?php $component->select('font_size_unit', ['options' => $component->getTableFontUnits(), 'class' => 'ppsgenSWI55']); ?>
            </div>
            <div class="ppsgenComponentOptionInline">
              <?php esc_html_e('Line Height', 'popup-by-supsystic'); ?>
              <?php $component->number('font_lh', ['value' => '18', 'attrs' => 'min="0" class="ppsgenSWI55"']); ?>
              <?php $component->select('font_lh_unit', ['options' => $component->getTableFontUnits(), 'class' => 'ppsgenSWI55']); ?>
            </div>
            <div class="ppsgenComponentOptionInline">
              <?php $component->colorpicker('font_color', ['value' => '']); ?>
            </div>
            <div class="ppsgenComponentOptionInline">
              <?php $component->select('font_style', ['options' => $component->getFontStyles(), 'class' => 'ppsgenSWI120']); ?>
              <?php $component->select('font_weight', ['options' => $component->getFontWeight(), 'class' => 'ppsgenSWI120']); ?>
            </div>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="textarea">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link Color', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <div class="ppsgenComponentOptionInline">
              <?php $component->colorpicker('link_color', ['value' => '']); ?>
            </div>
          </div>
        </div>

        <div class="ppsgenComponentRow" data-field-type="textarea, button, unsubscribe">
          <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link Text Decoration', 'popup-by-supsystic'); ?>"></div>
          <div class="ppsgenComponentOption">
            <div class="ppsgenComponentOptionInline">
              <?php $component->select('link_text_decoration', ['options' => $component->getTextDecoration(), 'class' => 'ppsgenSWI120']); ?>
            </div>
          </div>
        </div>

      </div>

    </div>
  </div>

</div>


<div id="ppsgenIconSvgOverlay" style="display:none;">
  <div class="ppsgenIconSvgOverlayBg"></div>
  <div class="ppsgenIconSvgBox">
    <div class="ppsgenIconSvgHeader">
      <input type="text" class="ppsgenIconSvgSearch" placeholder="<?php esc_attr_e('Search icons...', 'popup-by-supsystic'); ?>">
      <div class="ppsgenIconSvgClose">&times;</div>
    </div>
    <div class="ppsgenIconSvgTabs">
      <div data-tab="undraw" class="active"><?php esc_html_e('Undraw', 'popup-by-supsystic'); ?></div>
    </div>
    <div class="ppsgenIconSvgContent">
      <div class="ppsgenIconSvgTab" data-tab="undraw">
        <div class="ppsgenIconSvgGrid"></div>
      </div>
    </div>
    <div class="ppsgenIconSvgPagination"></div>
  </div>
</div>
