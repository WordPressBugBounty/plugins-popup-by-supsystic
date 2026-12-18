<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$prefix = 'data[contact_migration]';
$component->setNamePrefix($prefix);
?>

<form method="POST" id="ppsgenCsvContactSubmitForm">
  <input type="hidden" name="plugin" value="<?php ppsgen_esc_attr(PPSGEN_PLUGIN_SHORTNAME); ?>">
  <input type="hidden" id="action" name="action" value="importCsvContacts">

  <h3><?php esc_html_e('Import Contact List from CSV File', 'popup-by-supsystic'); ?></h3>
  <p><?php esc_html_e('Example CSV file: ', 'popup-by-supsystic'); ?><a href="<?php echo esc_url(PPSGEN_MODULES_URL . 'contact/assets/js/example.csv'); ?>">Download</a></p>
  <p><?php esc_html_e('Character Set (Format) is Unicode "UTF-8" | Field Delimiter is ";" | Text Delimiter is "', 'popup-by-supsystic'); ?></p>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Your CSV File', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <input type="file" name="data[contact_migration][csv_file]" accept=".csv">
      <span>* Maximum file size is 5 MB.</span>
    </div>
  </div>
  <div class="ppsgenComponentsList">
    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('What to do with Contact with same (email/wp_user_id/contact_id)', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->select('[duplicate_logic]', ['options' => ['skip' => 'Skip', 'rewrite' => 'Clear and Rewrite from CSV', 'update' => 'Update Existing Fields from CSV'], 'selected' => 'skip']); ?>
      </div>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Import to Tags (optional)', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->selectmultiple('[tags][]', ['options' => $this->allContactTags, 'class' => 'ppsgenselect']); ?>
    </div>
  </div>
  <?php
  // CES 2.3.0 manual lists: the imported contacts go into a list (an existing manual list or a new one)
  $cesImportLists = ['' => __('— No list —', 'popup-by-supsystic')];
  foreach ($this->getModel()->getManualLists() as $cesL) {
    $cesImportLists[(string) $cesL['id']] = (string) $cesL['name'];
  }
  $cesImportLists['__new'] = __('+ New list…', 'popup-by-supsystic');
  ?>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Add imported contacts to list (optional)', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Every contact of the file — new, updated or already there — goes into this manual list.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption cesImportList">
      <?php $component->select('[list_id]', ['options' => $cesImportLists, 'selected' => '', 'class' => 'cesImportListPick']); ?>
      <input type="text" name="data[contact_migration][list_new]" class="cesImportListNew" maxlength="80" placeholder="<?php esc_attr_e('New list name', 'popup-by-supsystic'); ?>" hidden>
    </div>
  </div>
  <button class="ppsgenSaveBtn ppsgenCsvContactSubmitBtn"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Import Contacts', 'popup-by-supsystic'); ?></button>

</form>

<?php $component->setNamePrefix('');
?>
