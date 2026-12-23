<?php
if (!defined('ABSPATH')) {
  exit();
}
/**
 * Editor header (CES 2.3.2): the pencil next to the name. It renames the item at once (dashboard renameItem); the
 * name field inside the editor follows, so a later Save keeps the new name.
 *
 * @var string $renameType  popup | form | eca_chain | eca_template
 * @var int    $renameId    item id
 * @var string $renameField name of the editor's own name field, e.g. data[popup][name]
 */
$renameType = isset($renameType) ? (string) $renameType : '';
$renameId = isset($renameId) ? (int) $renameId : 0;
if ($renameType === '' || $renameId <= 0 || (function_exists('ppsgen_is_pro_item_locked') && ppsgen_is_pro_item_locked($renameType, $renameId))) {
  return;
}
?>
<span class="cesRename" data-type="<?php echo esc_attr($renameType); ?>" data-id="<?php echo esc_attr((string) $renameId); ?>" data-field="<?php echo esc_attr(isset($renameField) ? (string) $renameField : ''); ?>" data-empty="<?php esc_attr_e('Give it a name.', 'popup-by-supsystic'); ?>" data-failed="<?php esc_attr_e('The name was not saved. Please try again.', 'popup-by-supsystic'); ?>">
  <button type="button" class="cesRenameBtn" title="<?php esc_attr_e('Rename', 'popup-by-supsystic'); ?>" aria-label="<?php esc_attr_e('Rename', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>
  <span class="cesRenameEdit" hidden>
    <input type="text" class="cesRenameInput" maxlength="190" aria-label="<?php esc_attr_e('Name', 'popup-by-supsystic'); ?>">
    <button type="button" class="cesRenameOk" title="<?php esc_attr_e('Save the name', 'popup-by-supsystic'); ?>" aria-label="<?php esc_attr_e('Save the name', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-yes" aria-hidden="true"></span></button>
    <button type="button" class="cesRenameNo" title="<?php esc_attr_e('Cancel', 'popup-by-supsystic'); ?>" aria-label="<?php esc_attr_e('Cancel', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
    <span class="cesRenameMsg" role="alert"></span>
  </span>
</span>
