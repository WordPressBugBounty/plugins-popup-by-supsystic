<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$options = &$this->options;
$prefix = 'data[contact][contact_tags]';
$component->setNamePrefix($prefix);
?>
<h3><?php esc_html_e('Contact Tags', 'popup-by-supsystic'); ?></h3>
<?php
// CES 2.3.0 (B204): the contact's tags as chips with ×; "Add a tag" finds tags as you type (searchContactTagsLookup)
// or makes a new one (createContactTagLookup). No list of every tag on the site; the saved field is the same.
$tagName = $prefix . '[selected_contact_tags][]';
$tagRows = is_array($this->contactTags ?? null) ? $this->contactTags : [];
?>
<div class="ppsgenComponentsList">
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Tags', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Type to find a tag or make a new one; × removes it. Saved with the contact.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <div class="cesTagEditor" data-name="<?php echo esc_attr($tagName); ?>"
        data-msg-searching="<?php esc_attr_e('Searching tags...', 'popup-by-supsystic'); ?>"
        data-msg-none="<?php esc_attr_e('No matching tags.', 'popup-by-supsystic'); ?>"
        data-msg-create="<?php esc_attr_e('Create tag “%s”', 'popup-by-supsystic'); ?>"
        data-msg-error="<?php esc_attr_e('Unable to search tags right now.', 'popup-by-supsystic'); ?>"
        data-msg-remove="<?php esc_attr_e('Remove', 'popup-by-supsystic'); ?>">
        <input type="hidden" name="<?php echo esc_attr($tagName); ?>" value="">
        <div class="cesTagEdBox">
          <?php foreach ($tagRows as $tagId => $tagSlug) { ?>
            <span class="cesTagChip" data-id="<?php echo esc_attr((string) $tagId); ?>"><span><?php echo esc_html((string) $tagSlug); ?></span><button type="button" class="cesTagX" aria-label="<?php echo esc_attr(__('Remove', 'popup-by-supsystic') . ' ' . $tagSlug); ?>">×</button><input type="hidden" name="<?php echo esc_attr($tagName); ?>" value="<?php echo esc_attr((string) $tagId); ?>"></span>
          <?php } ?>
          <input type="text" class="cesTagEdInput" placeholder="<?php esc_attr_e('Add a tag…', 'popup-by-supsystic'); ?>" autocomplete="off" spellcheck="false" aria-label="<?php esc_attr_e('Add a tag', 'popup-by-supsystic'); ?>" aria-autocomplete="list" aria-expanded="false">
        </div>
        <div class="cesTagEdDrop" role="listbox" hidden></div>
      </div>
    </div>
  </div>
</div>