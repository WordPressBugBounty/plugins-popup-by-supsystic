<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$rows = $this->rows;
$total = $this->total;
$page = $this->page;
$per_page = $this->per_page;
$order_by = $this->order_by;
$order_dir = $this->order_dir;
$columns = $this->columns;
$stored_columns = $this->stored_columns;
$filters = $this->filters;
$fieldOptions = $this->fieldOptions;
$contactTagOptions = is_array($this->contactTagOptions ?? null) ? $this->contactTagOptions : [];
$engagementStats = is_array($this->engagementStats ?? null) ? $this->engagementStats : [];
$isEcaActive = !empty($this->isEcaActive);
$isWooCommerceActive = !empty($this->isWooCommerceActive);
$totalPages = ceil($total / $per_page);
$start = ($page - 1) * $per_page + 1;
$end = min($start + $per_page - 1, $total);
$rowIndex = 0;
$selectedTagFilterIds = !empty($filters['dynamic']['tag_titles']) && is_array($filters['dynamic']['tag_titles']) ? array_values(array_map('intval', $filters['dynamic']['tag_titles'])) : [];
$isActivityOrder = $order_by === 'contact_activity_at';
require_once __DIR__ . '/../listkpi.php';
$cesKpi = ContactListKpiPpsgen::get();
// the first contact field shown gets the avatar (initials)
$cesAvatarKey = '';
// the e-mail column is the widest, so the avatar sits there; without it, the first field shown
if (in_array('email', $columns, true)) {
  $cesAvatarKey = 'email';
} else {
  foreach ($columns as $cesCol) {
    if (!in_array($cesCol, ['id', 'tag_titles'], true)) {
      $cesAvatarKey = $cesCol;
      break;
    }
  }
}
?>

<?php echo CesStatsTabPpsgen::sourceNote((string) ($filters['ces_src'] ?? ''), 'contact_list'); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts ?>
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-admin-users"></span> <?php esc_html_e('Contacts', 'popup-by-supsystic'); ?>
    <span class="cesCount"><?php echo esc_html(sprintf(_n('%s contact', '%s contacts', $cesKpi['total'], 'popup-by-supsystic'), number_format_i18n($cesKpi['total']))); ?></span>
  </h2>
  <div class="cesCtActions">
    <a class="ppsgenSaveBtn cesSecBtn" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=contact_import')); ?>"><span class="dashicons dashicons-download"></span><?php esc_html_e('Import', 'popup-by-supsystic'); ?></a>
    <a class="ppsgenSaveBtn cesSecBtn cesCtExport" href="#"><span class="dashicons dashicons-upload"></span><?php esc_html_e('Export', 'popup-by-supsystic'); ?></a>
    <a class="ppsgenSaveBtn cesSecBtn" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=contact_field')); ?>"><span class="dashicons dashicons-list-view"></span><?php esc_html_e('Contact fields', 'popup-by-supsystic'); ?></a>
    <a class="ppsgenSaveBtn cesCtAdd" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=contact_edit')); ?>"><span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e('Add contact', 'popup-by-supsystic'); ?></a>
  </div>
  <?php $limitStatus = function_exists('ppsgen_get_contact_limit_status') ? ppsgen_get_contact_limit_status() : []; ?>
  <?php if (!empty($limitStatus['applies'])) { ?>
    <div class="ppsgenContactLimit<?php echo !empty($limitStatus['warn']) ? ' ppsgenContactLimitWarn' : ''; ?>">
      <span>
        <?php echo esc_html(sprintf(
          /* translators: 1: all contacts, 2: reachable contacts, 3: Free limit */
          __('%1$s contacts — %2$s of %3$s reachable on Free', 'popup-by-supsystic'),
          number_format_i18n($limitStatus['total']),
          number_format_i18n($limitStatus['reachable']),
          number_format_i18n($limitStatus['limit'])
        )); ?>
      </span>
      <span class="ppsgenMeter"><span style="width: <?php echo esc_attr($limitStatus['percent']); ?>%;"></span></span>
      <?php if (!empty($limitStatus['warn'])) { ?>
        <span class="ppsgenContactLimitHint">
          <?php echo !empty($limitStatus['over'])
            ? esc_html(sprintf(_n('%s new contact is saved but can’t be emailed on Free.', '%s new contacts are saved but can’t be emailed on Free.', $limitStatus['over'], 'popup-by-supsystic'), number_format_i18n($limitStatus['over'])))
            : esc_html__('Your audience is growing. New contacts are always saved; Free emails the first 500.', 'popup-by-supsystic'); ?>
          <a href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=settings_pro')); ?>" data-ces-pro="contacts_limit"><?php echo esc_html(ppsgen_pro_cta_text()); ?></a>
        </span>
      <?php } ?>
    </div>
  <?php } ?>
</div>

<?php
// CES 2.3.0: a moment of value once forms have brought 100+ contacts (Free; at most once per 14 days)
require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/pro_offer.php';
echo CesProOfferPpsgen::momentHtml('contacts'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in momentHtml
?>
<div class="cesKpis cesCtKpis">
  <div class="cesKpi"><div class="cesKpiLabel"><?php esc_html_e('New · 7 days', 'popup-by-supsystic'); ?></div><div class="cesKpiValue"><?php echo esc_html(number_format_i18n($cesKpi['new7'])); ?></div>
    <?php $cesDiff = $cesKpi['new7'] - $cesKpi['prev7']; ?>
    <div class="cesKpiNote <?php echo $cesDiff >= 0 ? 'cesKpiUp' : 'cesKpiDown'; ?>"><?php echo esc_html(($cesDiff >= 0 ? '▲ ' : '▼ ') . number_format_i18n(abs($cesDiff))); ?> <?php esc_html_e('vs the week before', 'popup-by-supsystic'); ?></div></div>
  <div class="cesKpi"><div class="cesKpiLabel"><?php esc_html_e('All contacts', 'popup-by-supsystic'); ?></div><div class="cesKpiValue"><?php echo esc_html(number_format_i18n($cesKpi['total'])); ?></div></div>
  <div class="cesKpi"><div class="cesKpiLabel"><?php esc_html_e('Confirmed email', 'popup-by-supsystic'); ?></div><div class="cesKpiValue"><?php echo esc_html(number_format_i18n($cesKpi['verified'])); ?></div>
    <div class="cesKpiNote cesKpiMuted"><?php echo esc_html($cesKpi['total'] ? round($cesKpi['verified'] / $cesKpi['total'] * 100) . '%' : '—'); ?></div></div>
  <?php if ($cesKpi['inFlows'] !== null) { ?>
  <div class="cesKpi"><div class="cesKpiLabel"><?php esc_html_e('In automations', 'popup-by-supsystic'); ?></div><div class="cesKpiValue"><?php echo esc_html(number_format_i18n($cesKpi['inFlows'])); ?></div><div class="cesKpiNote cesKpiMuted"><?php esc_html_e('running now', 'popup-by-supsystic'); ?></div></div>
  <?php } ?>
</div>

<form method="POST" class="ppsgenBulkAssignTagsScope cesCtForm">
  <?php
  $savedLists = is_array($this->savedLists ?? null) ? $this->savedLists : [];
  $activeListId = (string) ($this->activeListId ?? '');
  $hasFilterPost = !empty(array_filter(array_keys($_POST), function ($key) { // phpcs:ignore WordPress.Security.NonceVerification
    return strpos((string) $key, 'filter_') === 0;
  }));
  if (empty($columns) && is_array($stored_columns)) {
    $columns = $stored_columns;
  }
  // The contact cell shows the name and the e-mail; other fields chosen in Columns get their own column
  $cesNameKeys = ['first_name', 'last_name', 'email'];
  $cesExtraCols = array_values(array_filter($columns, static function ($slug) use ($cesNameKeys) {
    return !in_array($slug, $cesNameKeys, true);
  }));
  $cesFieldLabel = static function ($slug) use ($fieldOptions) {
    return isset($fieldOptions[$slug]->label) && $fieldOptions[$slug]->label !== '' ? $fieldOptions[$slug]->label : ucfirst((string) $slug);
  };
  $cesSortBtn = static function (string $key, string $label, string $defaultDir = 'ASC') use ($order_by, $order_dir) {
    $arrow = $order_by === $key ? ($order_dir === 'ASC' ? '<span class="dashicons dashicons-arrow-up"></span>' : '<span class="dashicons dashicons-arrow-down"></span>') : '';
    return '<button class="ppsgenTableListBtn ppsgenTableListBtnFilter ppsgenSetTableOrder" type="button" data-key="' . esc_attr($key) . '" data-default-dir="' . esc_attr($defaultDir) . '">' . esc_html($label) . $arrow . '</button>';
  };
  $req = $this->getFrame()->core('request');
  // filter chips: what is set now
  $cesFieldFilters = [];
  foreach ($columns as $slug) {
    $cesFieldFilters[$slug] = (string) ($req->getVar("filter_dynamic_$slug", 'post') ?? '');
  }
  $cesTagNames = [];
  foreach ($selectedTagFilterIds as $tid) {
    if (isset($contactTagOptions[$tid])) {
      $cesTagNames[] = (string) $contactTagOptions[$tid];
    }
  }
  $cesFieldsOn = array_filter($cesFieldFilters, 'strlen');
  $cesVerified = (string) ($filters['verified'] ?? '');
  $cesChip = static function (string $key, string $label, string $value, string $body) {
    $on = $value !== '';
    return '<div class="cesFChip' . ($on ? ' cesFChipOn' : '') . '" data-chip="' . esc_attr($key) . '">'
      . '<button type="button" class="cesFChipBtn" aria-expanded="false">' . esc_html($label) . ($on ? ': <b>' . esc_html($value) . '</b>' : '') . '<span class="dashicons dashicons-arrow-down-alt2"></span></button>'
      . ($on ? '<button type="button" class="cesFChipClear" aria-label="' . esc_attr__('Clear', 'popup-by-supsystic') . '">&times;</button>' : '')
      . '<div class="cesFPop" hidden>' . $body . '<div class="cesFPopActs"><button type="submit" class="ppsgenSaveBtn cesFApply">' . esc_html__('Apply', 'popup-by-supsystic') . '</button></div></div>'
      . '</div>';
  };
  ?>

  <div class="ppsgenTableListTopButtons cesCtHiddenTools">
    <div class="ppsgenTableListTopButtonsLeft">
      <a class="ppsgenTableListBtn ppsgenTableListAddObj" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=contact_edit')); ?>"><span class="dashicons dashicons-plus-alt"></span> <?php esc_html_e('Add', 'popup-by-supsystic'); ?></a>
      <a class="ppsgenTableListBtn ppsgenTableListDeleteSelectedObj" title="<?php esc_attr_e('Delete Selected', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-trash"></span> <?php esc_html_e('Delete Selected', 'popup-by-supsystic'); ?></a>
      <a class="ppsgenTableListBtn ppsgenTableListContactExport"><span class="dashicons dashicons-upload"></span> <?php esc_html_e('Export', 'popup-by-supsystic'); ?></a>
      <a
        class="ppsgenTableListBtn ppsgenBulkAssignTagsTrigger"
        data-mode="add"
        data-modal-title="<?php echo esc_attr__('Add Tag(s) to Selected Contacts', 'popup-by-supsystic'); ?>"
        data-modal-description="<?php echo esc_attr__('Choose one or more tags to assign to the selected contacts. Existing contact tags will be kept and not duplicated.', 'popup-by-supsystic'); ?>"
        data-submit-label="<?php echo esc_attr__('Add Tag(s)', 'popup-by-supsystic'); ?>"
        data-submit-icon="dashicons-tag"
      ><span class="dashicons dashicons-tag"></span> <?php esc_html_e('Add tags', 'popup-by-supsystic'); ?></a>
      <a
        class="ppsgenTableListBtn ppsgenBulkAssignTagsTrigger ppsgenBulkDeleteTagsTrigger"
        data-mode="delete"
        data-modal-title="<?php echo esc_attr__('Delete Tag(s) from Selected Contacts', 'popup-by-supsystic'); ?>"
        data-modal-description="<?php echo esc_attr__('Choose one or more tags to remove from the selected contacts. Tags that are not assigned already will be skipped.', 'popup-by-supsystic'); ?>"
        data-submit-label="<?php echo esc_attr__('Delete Tag(s)', 'popup-by-supsystic'); ?>"
        data-submit-icon="dashicons-dismiss"
      ><span class="dashicons dashicons-dismiss"></span> <?php esc_html_e('Remove tags', 'popup-by-supsystic'); ?></a>
      <?php // CES 2.3.0 manual lists ?>
      <a class="ppsgenTableListBtn cesBulkListTrigger" data-list-mode="add"><span class="dashicons dashicons-groups"></span> <?php esc_html_e('Add to list…', 'popup-by-supsystic'); ?></a>
      <a class="ppsgenTableListBtn cesBulkListTrigger" data-list-mode="remove"><span class="dashicons dashicons-minus"></span> <?php esc_html_e('Remove from list', 'popup-by-supsystic'); ?></a>
    </div>
  </div>

  <div class="cesCt">
    <aside class="cesCtSide">
      <div class="ppsgenContactListsBar cesCtLists">
        <div class="cesCtSideHead"><?php esc_html_e('Lists', 'popup-by-supsystic'); ?></div>
        <a class="ppsgenContactListPill cesCtSideItem<?php echo $activeListId === '' && !$hasFilterPost ? ' ppsgenContactListPillOn' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=contact_list')); ?>"><span class="cesCtSideName"><?php esc_html_e('All contacts', 'popup-by-supsystic'); ?></span><span class="cesCtSideNum"><?php echo esc_html(number_format_i18n($cesKpi['total'])); ?></span></a>
        <?php
        // CES 2.3.0: two kinds — smart (saved filters, as before) and manual (contacts put in by hand)
        $cesListCounts = is_array($this->manualListCounts ?? null) ? $this->manualListCounts : [];
        foreach ($savedLists as $list) {
          $cesManual = ($list['kind'] ?? '') === 'manual'; ?>
          <span class="ppsgenContactListPill cesCtSideItem<?php echo $cesManual ? ' cesListManual' : ' cesListSmart'; ?><?php echo $activeListId === (string) $list['id'] ? ' ppsgenContactListPillOn' : ''; ?>" data-list-id="<?php echo esc_attr($list['id']); ?>" data-list-kind="<?php echo $cesManual ? 'manual' : 'smart'; ?>" data-list-name="<?php echo esc_attr($list['name']); ?>" data-filters="<?php echo esc_attr(wp_json_encode($list['filters'])); ?>">
            <span class="dashicons <?php echo $cesManual ? 'dashicons-groups' : 'dashicons-filter'; ?> cesListIco" title="<?php echo $cesManual ? esc_attr__('Manual list: contacts you put in', 'popup-by-supsystic') : esc_attr__('Smart list: contacts that match its filters', 'popup-by-supsystic'); ?>" aria-hidden="true"></span>
            <a href="#" class="ppsgenContactListApply" title="<?php echo esc_attr($list['name']); ?>"><?php echo esc_html($list['name']); ?></a>
            <?php if ($cesManual) { ?><span class="cesCtSideNum cesListNum"><?php echo esc_html(number_format_i18n((int) ($cesListCounts[$list['id']] ?? 0))); ?></span><?php } ?>
            <a href="#" class="ppsgenContactListDelete" title="<?php esc_attr_e('Delete list', 'popup-by-supsystic'); ?>" data-confirm="<?php esc_attr_e('Delete this list? Contacts are not deleted.', 'popup-by-supsystic'); ?>">&times;</a>
          </span>
        <?php } ?>
        <a class="ppsgenTableListBtn ppsgenContactListSave cesCtSave" data-prompt="<?php esc_attr_e('Name this list, for example "Enquiries":', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e('Save filters as list', 'popup-by-supsystic'); ?></a>
      </div>
      <?php
      $cesState = sanitize_key((string) $req->getVar('filter_state', 'post'));
      $cesStates = [
        'hot' => [__('Hot', 'popup-by-supsystic'), 'cesStateHot'],
        'medium' => [__('Medium', 'popup-by-supsystic'), 'cesStateMedium'],
        // no "Warm": the engagement score labels a contact Hot, Medium, Cold or Inactive (a Warm row always showed 0)
        'cold' => [__('Cold', 'popup-by-supsystic'), 'cesStateCold'],
        'unsubscribed' => [__('Unsubscribed', 'popup-by-supsystic'), 'cesStateUnsub'],
        // B223: email bounced (a bounce tag or a delivery-failure mark): no newsletters or automation emails
        'bounced' => [__('Bounced', 'popup-by-supsystic'), 'cesStateBounced'],
        'inactive' => [__('Inactive', 'popup-by-supsystic'), 'cesStateInactive'],
      ];
      ?>
      <input type="hidden" name="filter_state" class="ppsgenTableListFilterInput cesStateInput" value="<?php echo esc_attr($cesState); ?>">
      <input type="hidden" name="filter_list" class="ppsgenTableListFilterInput cesListInput" value="<?php echo esc_attr((string) ($this->listFilter ?? '')); ?>">
      <div class="cesCtStates">
        <div class="cesCtSideHead"><?php esc_html_e('State', 'popup-by-supsystic'); ?></div>
        <?php foreach ($cesStates as $key => [$name, $cls]) { ?>
          <button type="button" class="cesCtSideItem cesCtStateBtn<?php echo $cesState === $key ? ' cesOn' : ''; ?>" data-state="<?php echo esc_attr($key); ?>" title="<?php echo esc_attr($name); ?>"><i class="cesDot <?php echo esc_attr($cls); ?>"></i><span class="cesCtSideName"><?php echo esc_html($name); ?></span><span class="cesCtSideNum" data-count="<?php echo esc_attr($key); ?>">…</span></button>
        <?php } ?>
        <div class="cesCtSideHead"><?php esc_html_e('Activity', 'popup-by-supsystic'); ?></div>
        <?php // B208: everyone who ever wrote back, then only those whose mail is not handled yet ?>
        <button type="button" class="cesCtSideItem cesCtStateBtn<?php echo $cesState === 'incoming_all' ? ' cesOn' : ''; ?>" data-state="incoming_all" title="<?php esc_attr_e('Contacts who ever replied by email', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-email-alt"></span><span class="cesCtSideName"><?php esc_html_e('All incoming email', 'popup-by-supsystic'); ?></span><span class="cesCtSideNum" data-count="incoming_all">…</span></button>
        <button type="button" class="cesCtSideItem cesCtStateBtn<?php echo $cesState === 'incoming' ? ' cesOn' : ''; ?>" data-state="incoming" title="<?php esc_attr_e('New incoming email', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-email"></span><span class="cesCtSideName"><?php esc_html_e('New incoming email', 'popup-by-supsystic'); ?></span><span class="cesCtSideNum" data-count="incoming">…</span></button>
      </div>
    </aside>

    <div class="cesCtMain">
      <div class="cesFilters">
        <?php $cesEcaEntry = is_array($this->ecaEntry ?? null) ? $this->ecaEntry : []; ?>
        <?php if (!empty($cesEcaEntry)) { ?>
          <span class="cesFChip cesFChipOn cesEcaEntryChip" title="<?php esc_attr_e('Contacts that would start this automation now: they match its entry rules, are not in it yet and its exit rules would not take them out', 'popup-by-supsystic'); ?>">
            <span class="dashicons dashicons-flag"></span><?php echo esc_html(sprintf(__('Would start “%s”', 'popup-by-supsystic'), $cesEcaEntry['name'])); ?>
            <a class="cesEcaEntryClear" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=contact_list')); ?>" aria-label="<?php esc_attr_e('Clear', 'popup-by-supsystic'); ?>">&times;</a>
          </span>
        <?php } ?>
        <?php
        // Tags
        ob_start();
        $component->selectmultiple('filter_dynamic_tag_titles[]', [
          'class' => 'ppsgenTableListFilterInput cesFTags',
          'options' => $contactTagOptions,
          'selected' => $selectedTagFilterIds,
        ]);
        $cesTagsBody = '<label class="cesFLabel">' . esc_html__('Contacts that have all of these tags', 'popup-by-supsystic') . '</label>' . ob_get_clean();
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above
        echo $cesChip('tags', __('Tag', 'popup-by-supsystic'), implode(', ', $cesTagNames), $cesTagsBody);

        $cesVerBody = '<label class="cesFLabel">' . esc_html__('E-mail confirmed', 'popup-by-supsystic') . '</label><select name="filter_verified" class="ppsgenTableListFilterInput"><option value=""></option>'
          . '<option value="y"' . selected($cesVerified, 'y', false) . '>' . esc_html__('Yes', 'popup-by-supsystic') . '</option>'
          . '<option value="x"' . selected($cesVerified, 'x', false) . '>' . esc_html__('No', 'popup-by-supsystic') . '</option></select>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $cesChip('verified', __('Confirmed', 'popup-by-supsystic'), $cesVerified === 'y' ? __('Yes', 'popup-by-supsystic') : ($cesVerified === 'x' ? __('No', 'popup-by-supsystic') : ''), $cesVerBody);

        $cesAdded = (string) ($filters['created_at'] ?? '');
        $cesAddedBody = '<label class="cesFLabel">' . esc_html__('Added on', 'popup-by-supsystic') . '</label><input type="date" class="ppsgenTableListFilterInput" name="filter_created_at" value="' . esc_attr($cesAdded) . '">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $cesChip('added', __('Added', 'popup-by-supsystic'), $cesAdded, $cesAddedBody);

        $cesEdited = (string) ($filters['updated_at'] ?? '');
        $cesEditedBody = '<label class="cesFLabel">' . esc_html__('Edited on', 'popup-by-supsystic') . '</label><input type="date" class="ppsgenTableListFilterInput" name="filter_updated_at" value="' . esc_attr($cesEdited) . '">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $cesChip('edited', __('Edited', 'popup-by-supsystic'), $cesEdited, $cesEditedBody);

        $cesFieldsBody = '';
        foreach ($columns as $slug) {
          $cesFieldsBody .= '<label class="cesFLabel">' . esc_html($cesFieldLabel($slug)) . '</label><input type="text" class="ppsgenTableListFilterInput" name="filter_dynamic_' . esc_attr($slug) . '" value="' . esc_attr($cesFieldFilters[$slug]) . '">';
        }
        $cesFieldsSummary = $cesFieldsOn ? implode(', ', array_map(static function ($slug, $v) use ($cesFieldLabel) {
          return $cesFieldLabel($slug) . ' “' . $v . '”';
        }, array_keys($cesFieldsOn), $cesFieldsOn)) : '';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $cesChip('fields', __('Field', 'popup-by-supsystic'), $cesFieldsSummary, $cesFieldsBody);

        $cesIdF = (string) ($filters['id'] ?? '');
        $cesUserF = (string) ($filters['wp_user_id'] ?? '');
        $cesMoreBody = '<label class="cesFLabel">' . esc_html__('Contact ID', 'popup-by-supsystic') . '</label><input type="text" class="ppsgenTableListFilterInput" name="filter_id" value="' . esc_attr($cesIdF) . '">'
          . '<label class="cesFLabel">' . esc_html__('WordPress user ID', 'popup-by-supsystic') . '</label><input type="text" class="ppsgenTableListFilterInput" name="filter_wp_user_id" value="' . esc_attr($cesUserF) . '">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $cesChip('more', __('ID · User', 'popup-by-supsystic'), trim(($cesIdF !== '' ? '#' . $cesIdF : '') . ($cesUserF !== '' ? ' user ' . $cesUserF : '')), $cesMoreBody);
        ?>
        <span class="cesFCount"><?php echo esc_html(sprintf(_n('%s match', '%s match', $total, 'popup-by-supsystic'), number_format_i18n($total))); ?></span>
        <div class="cesFChip cesColsChip">
          <button type="button" class="cesFChipBtn" aria-expanded="false" title="<?php esc_attr_e('Which contact fields the list shows', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-columns"></span><?php esc_html_e('Columns', 'popup-by-supsystic'); ?></button>
          <div class="cesFPop cesFPopRight" hidden>
            <label class="cesFLabel"><?php esc_html_e('Contact fields in the list', 'popup-by-supsystic'); ?></label>
            <div class="cesColsList">
              <?php foreach ($fieldOptions as $slug => $field) { ?>
                <label class="cesColsItem"><input type="checkbox" name="columns[]" value="<?php echo esc_attr($slug); ?>"<?php checked(in_array($slug, $columns, true)); ?>> <?php echo esc_html($field->label); ?></label>
              <?php } ?>
            </div>
            <div class="cesFPopActs"><button type="submit" class="ppsgenSaveBtn cesFApply"><?php esc_html_e('Apply', 'popup-by-supsystic'); ?></button></div>
          </div>
        </div>
      </div>

      <table class="widefat fixed ppsgenTableList ppsgenModuleContactTableList cesCtTable">
        <thead>
          <tr>
            <th class="cesCtCheck"><input type="checkbox" class="ppsgenTableListSelectAllCheckbox" aria-label="<?php esc_attr_e('Select all', 'popup-by-supsystic'); ?>"></th>
            <th class="cesCtContact"><?php echo $cesSortBtn(in_array('email', $columns, true) ? 'email' : 'id', __('Contact', 'popup-by-supsystic')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
            <th class="cesCtState"><?php esc_html_e('State', 'popup-by-supsystic'); ?></th>
            <th class="cesCtTags"><?php echo $cesSortBtn('tag_titles', __('Tags', 'popup-by-supsystic')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
            <?php foreach ($cesExtraCols as $slug) { ?>
              <th data-key="<?php echo esc_attr($slug); ?>"><?php echo $cesSortBtn($slug, $cesFieldLabel($slug)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
            <?php } ?>
            <th class="cesCtAct"><?php esc_html_e('Activity', 'popup-by-supsystic'); ?></th>
            <?php if ($isEcaActive) { ?><th class="cesCtFlow"><?php esc_html_e('Automation', 'popup-by-supsystic'); ?></th><?php } ?>
            <th class="cesCtSeen"><?php echo $cesSortBtn('contact_activity_at', __('Last seen', 'popup-by-supsystic'), 'DESC'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
            <th class="cesCtPaid"><?php esc_html_e('Paid', 'popup-by-supsystic'); ?></th>
            <th class="cesCtActions"></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)) { ?>
            <tr><td colspan="<?php echo esc_attr((string) (8 + count($cesExtraCols) + ($isEcaActive ? 1 : 0))); ?>" class="cesCtEmpty"><?php esc_html_e('No contacts match. Change or clear the filters above.', 'popup-by-supsystic'); ?></td></tr>
          <?php } ?>
          <?php foreach ($rows as $row): ?>
          <?php
          $contactId = (int) ($row['id'] ?? 0);
          $contactStats = $engagementStats[$contactId] ?? [];
          $label = (string) ($contactStats['label'] ?? __('Inactive', 'popup-by-supsystic'));
          $stateClass = 'cesStateInactive';
          if ($label === __('Hot', 'popup-by-supsystic')) {
            $stateClass = 'cesStateHot';
          } elseif ($label === __('Medium', 'popup-by-supsystic')) {
            $stateClass = 'cesStateMedium';
          } elseif ($label === __('Warm', 'popup-by-supsystic')) {
            $stateClass = 'cesStateWarm';
          } elseif ($label === __('Cold', 'popup-by-supsystic')) {
            $stateClass = 'cesStateCold';
          } elseif ($label === __('Unsubscribed', 'popup-by-supsystic')) {
            $stateClass = 'cesStateUnsub';
          } elseif ($label === __('Bounced', 'popup-by-supsystic')) {
            $stateClass = 'cesStateBounced';
          }
          $cesName = trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));
          $cesMail = (string) ($row['email'] ?? '');
          // CES 2.3.0: a contact without an email shows the phone in its place
          if ($cesMail === '') {
            $cesMail = (string) ($row['phone'] ?? (method_exists($this->getModel(), 'getContactFieldValueBySlug') ? $this->getModel()->getContactFieldValueBySlug((int) $contactId, 'phone') : ''));
          }
          $cesTags = array_filter(array_map('trim', explode(',', (string) ($row['tag_titles'] ?? ''))), 'strlen');
          $opens = (int) ($contactStats['open_total'] ?? 0);
          $clicks = (int) ($contactStats['click_total'] ?? 0);
          $submits = (int) ($contactStats['total_submits'] ?? 0);
          $activeFlows = (int) ($contactStats['active_flows'] ?? 0);
          $finishedFlows = (int) ($contactStats['finished_flows'] ?? 0);
          $paidLabel = '';
          if (!empty($contactStats['conversion_paid_total']) && (string) ($contactStats['conversion_paid_value_label'] ?? '0') !== '0') {
            $paidLabel = (string) $contactStats['conversion_paid_value_label'];
          } elseif ($isWooCommerceActive && (float) ($contactStats['woo_total_spent'] ?? 0) > 0) {
            $paidLabel = function_exists('wc_price') ? wp_strip_all_tags(wc_price((float) $contactStats['woo_total_spent']), true) : number_format_i18n((float) $contactStats['woo_total_spent'], 2);
          }
          $editUrl = admin_url('admin.php?page=ppsgen&tab=contact_edit&id=' . $contactId);
          /* translators: 1: opens, 2: of them suspicious, 3: clicks, 4: of them suspicious, 5: form submissions */
          $actTitle = sprintf(__('Opens: %1$d (suspicious %2$d) · Clicks: %3$d (suspicious %4$d) · Form submissions: %5$d', 'popup-by-supsystic'), $opens, (int) ($contactStats['open_suspicious_total'] ?? 0), $clicks, (int) ($contactStats['click_suspicious_total'] ?? 0), $submits);
          ?>
          <tr class="ppsgenContactRow" data-contact-id="<?php echo esc_attr($contactId); ?>">
            <td class="cesCtCheck"><input data-obj="<?php ppsgen_esc_attr($contactId); ?>" type="checkbox" class="ppsgenTableListSelectCheckbox" aria-label="<?php esc_attr_e('Select', 'popup-by-supsystic'); ?>"></td>
            <td class="cesCtContact"><div class="cesCtCell">
              <span class="cesAva cesAva<?php echo esc_attr((string) ContactListKpiPpsgen::tone($contactId)); ?>" aria-hidden="true"><?php echo esc_html(ContactListKpiPpsgen::initials($row)); ?></span>
              <span class="cesCtWho">
                <span class="cesCtNameLine">
                  <a class="cesCtName" href="<?php echo esc_url($editUrl); ?>"><?php echo esc_html($cesName !== '' ? $cesName : ($cesMail !== '' ? $cesMail : '#' . $contactId)); ?></a>
                  <?php if (!empty($row['verified'])) { ?><span class="cesCtOk" title="<?php esc_attr_e('E-mail confirmed', 'popup-by-supsystic'); ?>">✓</span><?php } ?>
                  <?php if (!empty($row['wp_user_id'])) { ?><span class="cesCtWp" title="<?php esc_attr_e('Linked to a WordPress user', 'popup-by-supsystic'); ?>">WP</span><?php } ?>
                </span>
                <span class="cesCtMail">
                  <span class="cesCtId">#<?php echo esc_html((string) $contactId); ?></span>
                  <?php if ($cesName !== '' && $cesMail !== '') { ?><span class="cesCtMailText"><?php echo esc_html($cesMail); ?></span><?php } ?>
                </span>
              </span>
            </div></td>
            <td class="cesCtState"><span class="cesState <?php echo esc_attr($stateClass); ?>" title="<?php echo esc_attr(sprintf(__('Engagement %d%%', 'popup-by-supsystic'), (int) ($contactStats['percent'] ?? 0))); ?>"><?php echo esc_html($label); ?></span></td>
            <?php // B202: the first 3 chips, then "+N" with all of them on click (functions.php ppsgen_tag_line_html) ?>
            <td class="cesCtTags"><?php echo ppsgen_tag_line_html((array) $cesTags); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside ?></td>
            <?php foreach ($cesExtraCols as $slug) { ?>
              <td data-key="<?php echo esc_attr($slug); ?>"><?php echo esc_html((string) ($row[$slug] ?? '')); ?></td>
            <?php } ?>
            <td class="cesCtAct" title="<?php echo esc_attr($actTitle); ?>">
              <?php if ($opens || $clicks || $submits) { ?>
                <span class="cesCtMetric"><span class="dashicons dashicons-email-alt"></span><?php echo esc_html((string) $opens); ?></span>
                <span class="cesCtMetric"><span class="dashicons dashicons-admin-links"></span><?php echo esc_html((string) $clicks); ?></span>
                <?php if ($submits) { ?><span class="cesCtMetric"><span class="dashicons dashicons-feedback"></span><?php echo esc_html((string) $submits); ?></span><?php } ?>
              <?php } else { ?><span class="cesDash">—</span><?php } ?>
              <?php if (!empty($contactStats['has_unhandled_incoming_email'])) { ?><span class="cesCtMailIn" title="<?php esc_attr_e('New incoming email', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-email"></span></span><?php } ?>
            </td>
            <?php if ($isEcaActive) { ?>
              <td class="cesCtFlow">
                <?php if ($activeFlows) { ?>
                  <span class="cesFlowChip"><span class="dashicons dashicons-controls-play"></span><?php echo esc_html(sprintf(_n('%d running', '%d running', $activeFlows, 'popup-by-supsystic'), $activeFlows)); ?></span>
                <?php } elseif ($finishedFlows) { ?>
                  <span class="cesFlowChip cesFlowDone"><?php echo esc_html(sprintf(_n('%d finished', '%d finished', $finishedFlows, 'popup-by-supsystic'), $finishedFlows)); ?></span>
                <?php } else { ?><span class="cesDash">—</span><?php } ?>
              </td>
            <?php } ?>
            <td class="cesCtSeen">
              <span class="cesCtSeenText"><?php echo esc_html((string) ($contactStats['last_activity_text'] ?? __('No activity yet', 'popup-by-supsystic'))); ?></span>
              <?php if (!empty($row['created_at'])) { ?><span class="cesCtAdded"><?php echo esc_html(sprintf(__('added %s', 'popup-by-supsystic'), mysql2date(get_option('date_format') ?: 'Y-m-d', (string) $row['created_at']))); ?></span><?php } ?>
            </td>
            <td class="cesCtPaid"><?php echo $paidLabel !== '' ? '<b>' . esc_html($paidLabel) . '</b>' : '<span class="cesDash">—</span>'; ?></td>
            <td class="cesCtActions" data-obj="<?php ppsgen_esc_attr($contactId); ?>"><a href="<?php echo esc_url($editUrl); ?>" class="ppsgenTableListBtn ppsgenTableListEditObj" title="<?php esc_attr_e('Edit', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-edit"></span></a><?php if (!empty($this->listFilter)) { ?><a class="ppsgenTableListBtn cesListRemoveOne" data-contact-id="<?php ppsgen_esc_attr($contactId); ?>" title="<?php esc_attr_e('Remove from this list', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-minus"></span></a><?php } ?><a class="ppsgenTableListBtn ppsgenTableListDeleteObj ppsgenTableListDeleteObjContact" title="<?php esc_attr_e('Delete', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-trash"></span></a></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <div class="cesCtFoot">
        <?php $component->echoEscapedHtml($component->getAdminTableLimitFilter($order_by, $order_dir, $per_page, false)); ?>
        <?php $component->echoEscapedHtml($component->getAdminPager(['page' => $page, 'total' => $total, 'per_page' => $per_page, 'per_name' => 'per_page'])); ?>
      </div>
    </div>
  </div>

  <?php echo $this->getFrame()->core('helper')->wpKses($this->renderBulkAssignTagsModal(['context' => 'contact_list'])); ?>
  <aside class="ppsgenContactDrawer" aria-label="<?php esc_attr_e('Contact details', 'popup-by-supsystic'); ?>" data-loading="<?php esc_attr_e('Loading…', 'popup-by-supsystic'); ?>" hidden></aside>

</form>
