<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Classic PopUp popups in the editors, in the Classic mode only (as the CES ones are offered in the CES mode too):
 * the block "Popup (Classic)", the classic editor button "Insert a Popup (Classic)", the WP widget
 * "Popup (Classic) by Supsystic" and the Elementor widget "Popup (Classic)". Two ways to show the popup:
 * - "Display by popup rules": [supsystic-show-popup id="…" load="1"]: the popup is set up on this page and opens by
 *   its own trigger and rules (Classic PopUp Free);
 * - "Display as embedded element": [supsystic-popup-content id="…"], the popup content in the page. Classic PopUp PRO
 *   embeds popups whose trigger is "Build-in page" only; for other popups (or without PRO) the choice is shown as not
 *   available and the popup is shown by its rules.
 * What was placed before keeps working in both modes; only the offering follows the mode.
 */
class PpsgenClassicPopupInsert
{
  const BLOCK = 'supsystic/classic-popup';

  public static function register(): void
  {
    add_action('init', [__CLASS__, 'registerBlock'], 20);
    add_action('enqueue_block_editor_assets', [__CLASS__, 'blockEditorData']);
    add_action('widgets_init', [__CLASS__, 'registerWidget']);
    add_filter('widget_types_to_hide_from_legacy_widget_block', [__CLASS__, 'hideWidgetFromLegacyBlock']);
    add_action('elementor/widgets/register', [__CLASS__, 'registerElementorWidget']);
  }

  /** Classic mode with the Classic PopUp runtime loaded */
  public static function offered(): bool
  {
    return function_exists('ppsgen_is_legacy_active') && ppsgen_is_legacy_active() && class_exists('framePps');
  }

  public static function embedAvailable(): bool
  {
    return shortcode_exists('supsystic-popup-content');
  }

  /** The user's Classic popups, newest first: id, name, active, trigger label */
  public static function popups(): array
  {
    global $wpdb;
    $table = $wpdb->prefix . 'pps_popup';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
      return [];
    }
    $showOn = [];
    if (class_exists('framePps') && framePps::_()->getModule('popup')) {
      foreach ((array) framePps::_()->getModule('popup')->getModel()->getShowOnList() as $key => $o) {
        $showOn[(int) ($o['id'] ?? 0)] = (string) $key;
      }
    }
    $out = [];
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from the prefix
    foreach ((array) $wpdb->get_results("SELECT id, label, active, show_on FROM {$table} WHERE original_id <> 0 ORDER BY id DESC", ARRAY_A) as $r) {
      $key = $showOn[(int) $r['show_on']] ?? 'page_load';
      $out[] = ['id' => (int) $r['id'], 'name' => (string) $r['label'] !== '' ? (string) $r['label'] : '#' . (int) $r['id'], 'active' => !empty($r['active']), 'buildIn' => $key === 'build_in_page',
        'trigger' => class_exists('PpsgenBuilderBlocks') ? PpsgenBuilderBlocks::triggerLabel($key) : $key];
    }
    return $out;
  }

  /** Embedding works for this popup: Classic PopUp PRO and the popup's trigger "Build-in page" */
  public static function canEmbed(int $id): bool
  {
    if (!self::embedAvailable()) {
      return false;
    }
    foreach (self::popups() as $p) {
      if ($p['id'] === $id) {
        return !empty($p['buildIn']);
      }
    }
    return false;
  }

  public static function shortcode(int $id, string $display): string
  {
    if ($id <= 0) {
      return '';
    }
    // By popup rules: a popup set to "Build-in page" is embedded (its own setting); "embedded" works for those only
    if (self::canEmbed($id)) {
      return '[supsystic-popup-content id="' . $id . '"]';
    }
    return '[supsystic-show-popup id="' . $id . '" load="1"]';
  }

  public static function render(int $id, string $display): string
  {
    $code = self::shortcode($id, $display);
    $tag = strpos($code, '[supsystic-popup-content') === 0 ? 'supsystic-popup-content' : 'supsystic-show-popup';
    return $code === '' || !shortcode_exists($tag) ? '' : (string) do_shortcode($code);
  }

  protected static function texts(): array
  {
    return [
      'title' => __('Popup (Classic)', 'popup-by-supsystic'),
      'rules' => __('Display by popup rules', 'popup-by-supsystic'),
      'embed' => __('Display as embedded element', 'popup-by-supsystic'),
      'embedPro' => __('Display as embedded element (Classic PopUp PRO)', 'popup-by-supsystic'),
      'rulesHelp' => __('On this page the popup opens by its own trigger and rules set in Classic PopUp. Nothing is added to the content.', 'popup-by-supsystic'),
      'embedHelp' => __('The popup content is shown right here in the page, without overlay or trigger.', 'popup-by-supsystic'),
      'embedProHelp' => __('Showing a Classic popup inside the page needs Classic PopUp PRO and the popup trigger "Build-in page". New popups made in CES can be embedded in CES Free.', 'popup-by-supsystic'),
    ];
  }

  /* ------------------------------------------------------------------ Gutenberg block */

  public static function registerBlock(): void
  {
    if (!function_exists('register_block_type')) {
      return;
    }
    $file = PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.classic-popup-block.js';
    wp_register_script('ppsgen-classic-popup-block', PPSGEN_PLUGIN_URL . 'public/assets/js/ppsgen.classic-popup-block.js', ['wp-blocks', 'wp-element', 'wp-components', 'wp-i18n', 'wp-block-editor'], is_file($file) ? (string) filemtime($file) : PPSGEN_VERSION, true);
    register_block_type(self::BLOCK, [
      'api_version' => 3,
      'title' => __('Popup (Classic)', 'popup-by-supsystic'),
      'category' => 'supsystic',
      'attributes' => ['popupId' => ['type' => 'string', 'default' => ''], 'display' => ['type' => 'string', 'default' => 'popup']],
      // Placed blocks keep rendering in both modes; new ones are offered in the Classic mode only
      'supports' => ['html' => false, 'inserter' => self::offered()],
      'render_callback' => function ($attributes) {
        return self::render((int) ($attributes['popupId'] ?? 0), (string) ($attributes['display'] ?? 'popup'));
      },
    ]);
  }

  /**
   * The block script loads in the editor only where it is needed: in the Classic mode, or for a post that already has
   * a "Popup (Classic)" block (so it stays editable in the CES mode). The block renders on the site either way.
   */
  public static function blockEditorData(): void
  {
    if (!wp_script_is('ppsgen-classic-popup-block', 'registered')) {
      return;
    }
    $post = get_post();
    if (!self::offered() && !($post && has_block(self::BLOCK, $post))) {
      return;
    }
    wp_enqueue_script('ppsgen-classic-popup-block');
    wp_localize_script('ppsgen-classic-popup-block', 'ppsgenClassicPopupBlock', self::texts() + [
      'offered' => self::offered(),
      'popups' => self::popups(),
      'embedAvailable' => self::embedAvailable(),
      'icon' => PPSGEN_MODULES_URL . 'dashboard/assets/img/menu-logo.png',
      'canManage' => current_user_can('manage_options'),
      'newUrl' => admin_url('admin.php?page=popup-wp-supsystic&tab=popup_add_new'),
      'editUrl' => admin_url('admin.php?page=popup-wp-supsystic&tab=popup_edit&id='),
    ]);
  }

  /* ------------------------------------------------------------------ WP widget */

  public static function registerWidget(): void
  {
    register_widget('PpsgenClassicPopupWpWidget');
  }

  /** The block "Popup (Classic)" shows the same: no "Legacy Widget" duplicate; in the CES mode it is not offered at all */
  public static function hideWidgetFromLegacyBlock($types)
  {
    $types = is_array($types) ? $types : [];
    $types[] = 'ppsgen_classic_popup';
    return $types;
  }

  /* ------------------------------------------------------------------ Elementor */

  public static function registerElementorWidget($manager = null): void
  {
    if (!class_exists('\Elementor\Widget_Base') || !is_object($manager) || !method_exists($manager, 'register')) {
      return;
    }
    require_once PPSGEN_PLUGIN_DIR . 'core/ClassicPopupElementorWidget.php';
    $manager->register(new PpsgenElementorClassicPopupWidget());
  }
}

class PpsgenClassicPopupWpWidget extends WP_Widget
{
  public function __construct()
  {
    parent::__construct('ppsgen_classic_popup', __('Popup (Classic) by Supsystic', 'popup-by-supsystic'), [
      'classname' => 'ppsgen-classic-popup-widget',
      'description' => __('Shows a Classic PopUp popup on the pages with this widget.', 'popup-by-supsystic'),
    ]);
  }

  public function widget($args, $instance)
  {
    $id = (int) ($instance['object_id'] ?? 0);
    $display = ($instance['display'] ?? 'popup') === 'embed' && PpsgenClassicPopupInsert::canEmbed($id) ? 'embed' : 'popup';
    $html = PpsgenClassicPopupInsert::render($id, $display);
    if ($html === '') {
      return;
    }
    $title = apply_filters('widget_title', (string) ($instance['title'] ?? ''), $instance, $this->id_base);
    $boxed = $display === 'embed';
    if ($boxed) {
      echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
      if ($title !== '') {
        echo $args['before_title'] . esc_html($title) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
      }
    }
    echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Classic PopUp shortcode output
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
    $id = (int) ($instance['object_id'] ?? 0);
    $display = ($instance['display'] ?? 'popup') === 'embed' ? 'embed' : 'popup';
    $embedOk = PpsgenClassicPopupInsert::embedAvailable();
    $popups = PpsgenClassicPopupInsert::popups(); ?>
    <p>
      <label for="<?php echo esc_attr($this->get_field_id('title')); ?>"><?php esc_html_e('Title:', 'popup-by-supsystic'); ?></label>
      <input class="widefat" type="text" id="<?php echo esc_attr($this->get_field_id('title')); ?>" name="<?php echo esc_attr($this->get_field_name('title')); ?>" value="<?php echo esc_attr((string) ($instance['title'] ?? '')); ?>">
    </p>
    <?php if ($popups) { ?>
    <p>
      <label for="<?php echo esc_attr($this->get_field_id('object_id')); ?>"><?php esc_html_e('Popup:', 'popup-by-supsystic'); ?></label>
      <select class="widefat" id="<?php echo esc_attr($this->get_field_id('object_id')); ?>" name="<?php echo esc_attr($this->get_field_name('object_id')); ?>">
        <option value="0"><?php esc_html_e('— Select a popup —', 'popup-by-supsystic'); ?></option>
        <?php foreach ($popups as $o) { ?>
        <option value="<?php echo (int) $o['id']; ?>" <?php selected($id, (int) $o['id']); ?>><?php echo esc_html($o['name'] . ' (#' . (int) $o['id'] . ')' . (empty($o['active']) ? ' — ' . __('off', 'popup-by-supsystic') : '')); ?></option>
        <?php } ?>
      </select>
    </p>
    <p>
      <?php esc_html_e('Display:', 'popup-by-supsystic'); ?><br>
      <label><input type="radio" name="<?php echo esc_attr($this->get_field_name('display')); ?>" value="popup" <?php checked($display !== 'embed' || !$embedOk); ?>> <?php esc_html_e('Display by popup rules', 'popup-by-supsystic'); ?></label><br>
      <label><input type="radio" name="<?php echo esc_attr($this->get_field_name('display')); ?>" value="embed" <?php checked($display === 'embed' && $embedOk); ?> <?php disabled(!$embedOk); ?>> <?php echo esc_html($embedOk ? __('Display as embedded element', 'popup-by-supsystic') : __('Display as embedded element (Classic PopUp PRO)', 'popup-by-supsystic')); ?></label><br>
      <span class="description"><?php esc_html_e('Embedded: Classic PopUp PRO, for popups with the trigger "Build-in page"; other popups show by their rules.', 'popup-by-supsystic'); ?></span>
    </p>
    <?php } else { ?>
    <p><?php esc_html_e('No popups yet.', 'popup-by-supsystic'); ?></p>
    <?php }
  }
}
