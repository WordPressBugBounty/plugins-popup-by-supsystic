<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Classic editor (wp_editor / TinyMCE: the Gutenberg "Classic" block, Elementor "Text Editor", Text widget) toolbar
 * buttons "Insert a CES Form" / "Insert a CES Popup": a dialog with the list of forms or popups, Insert puts the CES
 * shortcode at the cursor. Shown in both modes, like the blocks. The buttons sit in the shared Supsystic group of the
 * first row, after a separator and before the toolbar toggle (plugins/.claude/fix/shared/classic-editor-buttons.md).
 * The script loads with TinyMCE only (never on the site).
 */
class PpsgenClassicEditorButtons
{
  const PLUGIN = 'supsysticCes';
  const BUTTONS = ['supsysticCesForm', 'supsysticCesPopup'];

  public static function register(): void
  {
    // Priority 20: Elementor removes the priority-10 TinyMCE filters for its Text Editor (remove_all_filters(…, 10))
    add_filter('mce_external_plugins', [__CLASS__, 'plugin'], 20);
    add_filter('mce_buttons', [__CLASS__, 'buttons'], 20);
    add_filter('tiny_mce_before_init', [__CLASS__, 'settings']);
  }

  protected static function allowed(): bool
  {
    return is_user_logged_in() && current_user_can('edit_posts') && class_exists('PpsgenBuilderBlocks');
  }

  public static function plugin($plugins)
  {
    if (!self::allowed()) {
      return $plugins;
    }
    $file = PPSGEN_PLUGIN_DIR . 'public/assets/js/ppsgen.mce.js';
    $plugins = is_array($plugins) ? $plugins : [];
    $plugins[self::PLUGIN] = PPSGEN_PLUGIN_URL . 'public/assets/js/ppsgen.mce.js?ver=' . (is_file($file) ? filemtime($file) : PPSGEN_VERSION);
    return $plugins;
  }

  /** Our buttons in the Supsystic group: after a separator (when the group is not there yet), before "wp_adv" */
  public static function buttons($buttons)
  {
    if (!self::allowed() || !is_array($buttons)) {
      return $buttons;
    }
    $mine = self::BUTTONS;
    if (class_exists('PpsgenClassicPopupInsert') && PpsgenClassicPopupInsert::offered()) {
      $mine[] = 'supsysticClassicPopup';
    }
    $ours = array_values(array_diff($mine, $buttons));
    if (!$ours) {
      return $buttons;
    }
    $hasGroup = (bool) preg_grep('/^supsystic/', $buttons);
    $insert = $hasGroup ? $ours : array_merge(['|'], $ours);
    $at = array_search('wp_adv', $buttons, true);
    if ($hasGroup) {
      // Right after the last Supsystic button, so the group stays together
      $last = max(array_keys(preg_grep('/^supsystic/', $buttons)));
      $at = $last + 1;
    }
    if ($at === false) {
      return array_merge($buttons, $insert);
    }
    array_splice($buttons, (int) $at, 0, $insert);
    return $buttons;
  }

  /** The lists and texts for the dialog, in the editor settings */
  public static function settings($init)
  {
    if (!self::allowed() || !is_array($init)) {
      return $init;
    }
    $map = function ($type) {
      return array_map(function ($o) use ($type) {
        // buildIn: the popup's own trigger is "Build-in page" (its settings give the embed code)
        return ['id' => (int) $o['id'], 'name' => (string) $o['name'], 'on' => !empty($o['active']),
          'buildIn' => $type === 'popup' && PpsgenBuilderBlocks::popupShowOn((int) $o['id']) === 'build_in_page'];
      }, PpsgenBuilderBlocks::objects($type));
    };
    $manage = current_user_can('manage_options');
    $data = [
      'form' => [
        'items' => $map('form'),
        'title' => __('Insert a CES Form', 'popup-by-supsystic'),
        'label' => __('Form', 'popup-by-supsystic'),
        'empty' => __('No forms yet.', 'popup-by-supsystic'),
        'create' => $manage ? __('Create a form in CES', 'popup-by-supsystic') : '',
        'createUrl' => admin_url('admin.php?page=ppsgen&tab=template_add&template_type=form'),
      ],
      'popup' => [
        'items' => $map('popup'),
        'title' => __('Insert a CES Popup', 'popup-by-supsystic'),
        'label' => __('Popup', 'popup-by-supsystic'),
        'empty' => __('No popups yet.', 'popup-by-supsystic'),
        'create' => $manage ? __('Create a popup in CES', 'popup-by-supsystic') : '',
        'createUrl' => admin_url('admin.php?page=ppsgen&tab=template_add&template_type=popup'),
        'show' => __('Display', 'popup-by-supsystic'),
        'embed' => __('Display as embedded element', 'popup-by-supsystic'),
        'trigger' => __('Display by popup rules', 'popup-by-supsystic'),
      ],
      'classic' => class_exists('PpsgenClassicPopupInsert') && PpsgenClassicPopupInsert::offered() ? [
        'items' => array_map(function ($o) {
          return ['id' => $o['id'], 'name' => $o['name'], 'on' => $o['active'], 'embed' => PpsgenClassicPopupInsert::embedAvailable() && !empty($o['buildIn'])];
        }, PpsgenClassicPopupInsert::popups()),
        'title' => __('Insert a Popup (Classic)', 'popup-by-supsystic'),
        'label' => __('Popup', 'popup-by-supsystic'),
        'empty' => __('No popups yet.', 'popup-by-supsystic'),
        'create' => $manage ? __('Create a popup in Classic PopUp', 'popup-by-supsystic') : '',
        'createUrl' => admin_url('admin.php?page=popup-wp-supsystic&tab=popup_add_new'),
        'show' => __('Display', 'popup-by-supsystic'),
        'trigger' => __('Display by popup rules', 'popup-by-supsystic'),
        'embed' => PpsgenClassicPopupInsert::embedAvailable() ? __('Display as embedded element', 'popup-by-supsystic') : __('Display as embedded element (Classic PopUp PRO)', 'popup-by-supsystic'),
        'embedAvailable' => PpsgenClassicPopupInsert::embedAvailable(),
      ] : null,
      'i18n' => [
        'insert' => __('Insert', 'popup-by-supsystic'),
        'cancel' => __('Cancel', 'popup-by-supsystic'),
        'close' => __('Close', 'popup-by-supsystic'),
        'search' => __('Search…', 'popup-by-supsystic'),
        'off' => __('off', 'popup-by-supsystic'),
      ],
    ];
    $init['ppsgen_ces'] = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $init;
  }
}
