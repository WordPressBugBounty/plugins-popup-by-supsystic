<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Classic WordPress widgets (sidebar / footer) "CES Form by Supsystic" and "CES Popup by Supsystic", offered in both
 * modes like the blocks. They print the same output as the "CES Form" / "CES Popup" blocks (the CES shortcodes:
 * only the files of that form or popup load; a popup rendered twice on a page is printed once). In the block widget
 * editor only the blocks are offered (no "Legacy Widget" duplicates); widgets placed before keep working there.
 */
class PpsgenWpWidgets
{
  public static function register(): void
  {
    add_action('widgets_init', [__CLASS__, 'registerWidgets']);
    add_filter('widget_types_to_hide_from_legacy_widget_block', [__CLASS__, 'hideFromLegacyBlock']);
  }

  public static function registerWidgets(): void
  {
    register_widget('PpsgenFormWpWidget');
    register_widget('PpsgenPopupWpWidget');
  }

  /** The blocks "CES Form" / "CES Popup" show the same: the widgets are not offered again as "Legacy Widget" */
  public static function hideFromLegacyBlock($types)
  {
    $types = is_array($types) ? $types : [];
    $types[] = PpsgenFormWpWidget::ID_BASE;
    $types[] = PpsgenPopupWpWidget::ID_BASE;
    return $types;
  }
}

abstract class PpsgenObjectWpWidget extends WP_Widget
{
  abstract protected function type(): string;

  public function widget($args, $instance)
  {
    $id = (int) ($instance['object_id'] ?? 0);
    if ($id <= 0 || !class_exists('PpsgenBuilderBlocks')) {
      return;
    }
    $display = $this->type() === 'popup' && ($instance['display'] ?? 'popup') === 'embed' ? 'embed' : 'popup';
    $html = PpsgenBuilderBlocks::renderObject($this->type(), $id, $display);
    if ($html === '') {
      return;
    }
    $title = apply_filters('widget_title', (string) ($instance['title'] ?? ''), $instance, $this->id_base);
    // A popup opened by its triggers is not part of the sidebar: no widget box around it
    $boxed = $this->type() === 'form' || $display === 'embed';
    if ($boxed) {
      echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup
      if ($title !== '') {
        echo $args['before_title'] . esc_html($title) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
      }
    }
    echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered by the CES shortcode
    if ($boxed) {
      echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
  }

  public function update($new, $old)
  {
    return [
      'title' => sanitize_text_field((string) ($new['title'] ?? '')),
      'object_id' => (int) ($new['object_id'] ?? 0),
      'display' => ($new['display'] ?? '') === 'embed' ? 'embed' : 'popup',
    ];
  }

  public function form($instance)
  {
    $type = $this->type();
    $id = (int) ($instance['object_id'] ?? 0);
    $objects = class_exists('PpsgenBuilderBlocks') ? PpsgenBuilderBlocks::objects($type) : [];
    $manage = current_user_can('manage_options');
    $createUrl = admin_url('admin.php?page=ppsgen&tab=template_add&template_type=' . $type);
    $editUrl = admin_url('admin.php?page=ppsgen&tab=' . $type . '_edit&id=' . $id); ?>
    <p>
      <label for="<?php echo esc_attr($this->get_field_id('title')); ?>"><?php esc_html_e('Title:', 'popup-by-supsystic'); ?></label>
      <input class="widefat" type="text" id="<?php echo esc_attr($this->get_field_id('title')); ?>" name="<?php echo esc_attr($this->get_field_name('title')); ?>" value="<?php echo esc_attr((string) ($instance['title'] ?? '')); ?>">
    </p>
    <?php if ($objects) { ?>
    <p>
      <label for="<?php echo esc_attr($this->get_field_id('object_id')); ?>"><?php echo esc_html($type === 'popup' ? __('Popup:', 'popup-by-supsystic') : __('Form:', 'popup-by-supsystic')); ?></label>
      <select class="widefat" id="<?php echo esc_attr($this->get_field_id('object_id')); ?>" name="<?php echo esc_attr($this->get_field_name('object_id')); ?>">
        <option value="0"><?php echo esc_html($type === 'popup' ? __('— Select a popup —', 'popup-by-supsystic') : __('— Select a form —', 'popup-by-supsystic')); ?></option>
        <?php foreach ($objects as $o) { ?>
        <option value="<?php echo (int) $o['id']; ?>" <?php selected($id, (int) $o['id']); ?>><?php echo esc_html($o['name'] . ' (#' . (int) $o['id'] . ')' . ($type === 'popup' && empty($o['active']) ? ' — ' . __('off', 'popup-by-supsystic') : '')); ?></option>
        <?php } ?>
      </select>
    </p>
    <?php if ($type === 'popup') { ?>
    <p>
      <?php esc_html_e('Display:', 'popup-by-supsystic'); ?><br>
      <label><input type="radio" name="<?php echo esc_attr($this->get_field_name('display')); ?>" value="popup" <?php checked(($instance['display'] ?? 'popup') !== 'embed'); ?>> <?php esc_html_e('Display by popup rules', 'popup-by-supsystic'); ?></label><br>
      <label><input type="radio" name="<?php echo esc_attr($this->get_field_name('display')); ?>" value="embed" <?php checked(($instance['display'] ?? '') === 'embed'); ?>> <?php esc_html_e('Display as embedded element', 'popup-by-supsystic'); ?></label><br>
      <span class="description"><?php esc_html_e('By popup rules: the popup shows as set in the popup itself (trigger, pages, frequency, devices). Embedded: the popup content is shown in the sidebar.', 'popup-by-supsystic'); ?></span>
    </p>
    <?php } ?>
    <?php } elseif ($manage) { ?>
    <p><?php echo esc_html($type === 'popup' ? __('No popups yet.', 'popup-by-supsystic') : __('No forms yet.', 'popup-by-supsystic')); ?></p>
    <?php } ?>
    <?php if ($manage) { ?>
    <p>
      <?php if ($id > 0 && $objects) { ?>
      <a href="<?php echo esc_url($editUrl); ?>" target="_blank" rel="noopener"><?php echo esc_html($type === 'popup' ? __('Edit this popup in CES', 'popup-by-supsystic') : __('Edit this form in CES', 'popup-by-supsystic')); ?></a> ·
      <?php } ?>
      <a href="<?php echo esc_url($createUrl); ?>" target="_blank" rel="noopener"><?php echo esc_html($type === 'popup' ? __('Create a popup in CES', 'popup-by-supsystic') : __('Create a form in CES', 'popup-by-supsystic')); ?></a>
    </p>
    <?php }
  }
}

class PpsgenFormWpWidget extends PpsgenObjectWpWidget
{
  const ID_BASE = 'ppsgen_ces_form';

  public function __construct()
  {
    parent::__construct(self::ID_BASE, __('CES Form by Supsystic', 'popup-by-supsystic'), [
      'classname' => 'ppsgen-ces-form-widget',
      'description' => __('Shows a CES form: subscribe, contact, lead and other forms made in CES.', 'popup-by-supsystic'),
      'customize_selective_refresh' => true,
    ]);
  }

  protected function type(): string
  {
    return 'form';
  }
}

class PpsgenPopupWpWidget extends PpsgenObjectWpWidget
{
  const ID_BASE = 'ppsgen_ces_popup';

  public function __construct()
  {
    parent::__construct(self::ID_BASE, __('CES Popup by Supsystic', 'popup-by-supsystic'), [
      'classname' => 'ppsgen-ces-popup-widget',
      'description' => __('Shows a CES popup on the pages with this widget: opened by its own trigger, or in the sidebar.', 'popup-by-supsystic'),
      'customize_selective_refresh' => true,
    ]);
  }

  protected function type(): string
  {
    return 'popup';
  }
}
