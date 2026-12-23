<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$options = $this->options;
$objId = $options['obj_id'];
$formType = !empty($options['form_type']) ? $options['form_type'] : 'custom';
$activeTab = !empty($this->activeTab) ? $this->activeTab : 'fields';
$prefix = 'data[form]';
$component->setNamePrefix($prefix);
?>

<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <?php if ($objId) { ?>
    <span class="dashicons dashicons-format-aside"></span>
    <?php esc_html_e('Forms', 'popup-by-supsystic'); ?> /
    <span class="cesNameLine"><span class="ppsgenModulePageTitleName"><?php echo esc_html(!empty($options['name']) ? $options['name'] : __('Untitled', 'popup-by-supsystic')); ?></span>
    <?php $renameType = 'form'; $renameId = (int) $objId; $renameField = 'data[form][name]'; include PPSGEN_PLUGIN_DIR . 'modules/dashboard/tpl/rename_button.php'; ?></span>
    <?php $partOfPlay = $this->getFrame()->getModule('dashboard') ? $this->getFrame()->getModule('dashboard')->getPlays()->getPlayByPart('form', (int) $objId) : []; ?>
    <?php if (!empty($partOfPlay)) { ?><a class="ppsgenPartOfChip" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=' . (in_array($partOfPlay['status'] ?? '', ['live', 'paused'], true) ? 'play_summary' : 'play_review') . '&id=' . $partOfPlay['id'])); ?>"><?php echo esc_html(sprintf(__('Part of: %s', 'popup-by-supsystic'), $partOfPlay['name'])); ?></a><?php } ?>
    <?php } else { ?>
    <span class="dashicons dashicons-format-aside"></span> <?php esc_html_e('New form', 'popup-by-supsystic'); ?>
    <?php } ?>
  </h2>
  <div class="ppsgenEditorHeaderActions">
    <?php if ($objId) { ?>
    <label class="ppsgenEditorLive<?php echo !empty($component->value($options['active'] ?? null, '1')) ? ' ppsgenEditorLiveOn' : ''; ?>" data-live-target="data[form][active]" title="<?php esc_attr_e('Switch on to show it on your site. Save to apply.', 'popup-by-supsystic'); ?>">
      <input type="checkbox" class="ppsgenEditorLiveInput"<?php echo !empty($component->value($options['active'] ?? null, '1')) ? ' checked' : ''; ?>>
      <span class="ppsgenEditorLiveTrack"></span>
      <span class="ppsgenEditorLiveText" data-on="<?php esc_attr_e('Live', 'popup-by-supsystic'); ?>" data-off="<?php esc_attr_e('Off', 'popup-by-supsystic'); ?>"><?php echo !empty($component->value($options['active'] ?? null, '1')) ? esc_html__('Live', 'popup-by-supsystic') : esc_html__('Off', 'popup-by-supsystic'); ?></span>
    </label>
    <?php
      $scTag = 'supsystic-ces-form';
      $scId = (int) $objId;
      $scParams = [];
      include PPSGEN_PLUGIN_DIR . 'modules/dashboard/tpl/shortcode_button.php';
    } ?>
    <button class="ppsgenSaveBtn ppsgenLoadPreview"><span class="dashicons dashicons-visibility"></span><?php esc_html_e('Full preview', 'popup-by-supsystic'); ?></button>
    <button class="ppsgenSaveBtn ppsgenObjEditSaveBtn"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Save', 'popup-by-supsystic'); ?></button>
  </div>
</div>
<form method="POST" id="ppsgenEditObjForm">
  <input type="hidden" name="plugin" value="<?php ppsgen_esc_attr(PPSGEN_PLUGIN_SHORTNAME); ?>">
  <input type="hidden" name="mod" value="form">
  <input type="hidden" id="action" name="action" value="editForm">
  <?php if ($objId) { ?>
  <input type="hidden" name="obj_id" value="<?php ppsgen_esc_attr($objId); ?>">
  <?php } ?>
  <input type="hidden" name="obj_edit_active_tab" value="<?php echo esc_attr($activeTab); ?>">
  <div class="ppsgenObjEditWrapper">
    <div class="ppsgenObjEditTabsButtons">
      <?php foreach ($this->tabs as $tabKey => $tabData) {
        if ($tabKey === 'submits' && (!$objId || !in_array($formType, ['create_contact', 'submit', 'signup']))) {
          continue;
        } ?>
      <div class="ppsgenObjEditTabButton<?php echo $tabKey === $activeTab ? ' ppsgenObjEditTabButtonActive' : ''; ?>" data-tab="<?php echo esc_attr($tabKey); ?>">
        <?php echo esc_html($tabData['title']); ?><?php if (!empty($tabData['pro'])) { ?> <span class="cesProChip cesTabProChip">PRO</span><?php } ?>
      </div>
      <?php
      } ?>
    </div>
    <div class="ppsgenObjEditTabs">
      <?php foreach ($this->tabs as $tabKey => $tabData) {
        if ($tabKey === 'submits' && (!$objId || !in_array($formType, ['create_contact', 'submit', 'signup']))) {
          continue;
        } ?>
      <div class="ppsgenObjEditTab<?php echo $tabKey === $activeTab ? ' ppsgenObjEditTabActive' : ''; ?>" data-tab="<?php echo esc_attr($tabKey); ?>">
        <?php
        // Custom code tabs contain already-escaped textarea values; filtering the whole
        // textarea as HTML strips CSS/JS code before it can be saved again.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo in_array($tabKey, ['custom_css', 'custom_js'], true) ? $tabData['content'] : $this->getFrame()->core('helper')->wpKses($tabData['content']);
        ?>
      </div>
      <?php
      } ?>
    </div>
  </div>
</form>
<?php $component->setNamePrefix(''); ?>

<div id="ppsgenPreviewPopup">
  <div class="ppsgen-popup-inner">
    <div class="ppsgen-popup-header">
      <strong><span class="dashicons dashicons-visibility"></span> <?php esc_html_e('Preview', 'popup-by-supsystic'); ?></strong>
      <button id="ppsgenPreviewClose">✕</button>
    </div>
    <iframe id="ppsgenPreviewFrame" class="ppsgenPreviewFrameForm"></iframe>
  </div>
</div>
