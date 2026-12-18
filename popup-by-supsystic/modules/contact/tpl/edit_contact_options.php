<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$options = $this->options;
$prefix = 'data[contact]';
$component->setNamePrefix($prefix);
?>
<div class="ppsgenComponentsList">
  <h3><?php esc_html_e('General Options', 'popup-by-supsystic'); ?></h3>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Contact Is Verified', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('By default verified contact only after Email submission.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[verified]', ['checked' => $component->value($options['verified'] ?? null, '0'), 'class' => '']); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link a contact to a specified WP user', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php
      // CES 2.3.0 (B203): search as you type (name, login, email or ID); no list of every user on the site
      $wpUid = (int) $component->value($options['wp_user_id'] ?? null, 0);
      $wpUser = $wpUid > 0 ? get_userdata($wpUid) : false;
      $wpLabel = $wpUser ? $this->getModel()->wpUserLabel($wpUser) : '';
      ?>
      <div class="ppsgenContactLookup ppsgenWpUserLookup" data-min-length="2" data-limit="10" data-search-action="searchWpUserLookup" data-empty-value="0"
        data-msg-searching="<?php esc_attr_e('Searching users...', 'popup-by-supsystic'); ?>"
        data-msg-no-results="<?php esc_attr_e('No matching users found.', 'popup-by-supsystic'); ?>"
        data-msg-search-error="<?php esc_attr_e('Unable to search users right now.', 'popup-by-supsystic'); ?>">
        <input type="hidden" name="<?php echo esc_attr($prefix . '[wp_user_id]'); ?>" value="<?php echo esc_attr((string) $wpUid); ?>" class="ppsgenContactLookupValue data-option-toggle-trigger" />
        <input type="text" value="<?php echo esc_attr($wpLabel); ?>" class="ppsgenContactLookupSearch" placeholder="<?php esc_attr_e('Type a name, login or email (empty = not linked)', 'popup-by-supsystic'); ?>" autocomplete="off" spellcheck="false" data-selected-label="<?php echo esc_attr($wpLabel); ?>" aria-label="<?php esc_attr_e('WordPress user', 'popup-by-supsystic'); ?>" />
        <div class="ppsgenContactLookupDropdown" hidden></div>
      </div>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[wp_user_id]" data-toggle-val="0">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Create WP user for this contact', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOptionInline">
      <?php $component->checkboxToggle('[create_wp_user]', ['checked' => '', 'class' => 'data-option-toggle-trigger']); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[create_wp_user]" data-toggle-val="1">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Select role for new WP user', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[create_wp_user_role_id]', [
        'options' => array_reverse(wp_roles()->get_names(), true),

        'selected' => $component->value($options['create_wp_user_role_id'] ?? null),
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[create_wp_user]" data-toggle-val="1">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Notify user by email', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[notify_user]', ['checked' => $component->value($options['notify_user'] ?? null), 'class' => '']); ?>
    </div>
  </div>

  <?php if (!empty($options['obj_id'])) { ?>
  <h3><?php esc_html_e('Date Info', 'popup-by-supsystic'); ?></h3>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Date Time Created', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[created_at]', ['value' => $component->value($options['created_at'] ?? null), 'attrs' => 'readonly ']); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Date Time Updated', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[updated_at]', ['value' => $component->value($options['updated_at'] ?? null), 'attrs' => 'readonly ']); ?>
    </div>
  </div>
  <?php } ?>
</div>