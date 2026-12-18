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
$filters = $this->filters;
$totalPages = ceil($total / $per_page);
$start = ($page - 1) * $per_page + 1;
$end = min($start + $per_page - 1, $total);

// CES 2.3.0 list: each email template as a card with a small picture of its frame (its own colours) and where it is used
global $wpdb;
$cesIds = array_values(array_filter(array_map(static function ($r) {
  return (int) ($r['id'] ?? 0);
}, (array) $rows)));
$cesDesign = [];
$cesUsed = [];
if ($cesIds) {
  $cesIn = implode(',', $cesIds);
  foreach ((array) $wpdb->get_results('SELECT id, design FROM ' . $wpdb->prefix . 'ppsgen_eca_templates WHERE id IN (' . $cesIn . ')', ARRAY_A) as $d) {
    $dd = json_decode((string) ($d['design'] ?? ''), true);
    $cesDesign[(int) $d['id']] = is_array($dd) ? $dd : [];
  }
  foreach ((array) $wpdb->get_results('SELECT template_id, COUNT(*) AS n FROM ' . $wpdb->prefix . 'ppsgen_eca_chains WHERE template_id IN (' . $cesIn . ') GROUP BY template_id', ARRAY_A) as $u) {
    $cesUsed[(int) $u['template_id']] = (int) $u['n'];
  }
}
$cesInUse = count(array_filter($cesUsed));
$cesColor = static function ($v, string $fallback): string {
  $v = sanitize_hex_color((string) $v);
  return $v ? $v : $fallback;
};
$cesNum = static function ($n) {
  return number_format_i18n((float) $n);
};
$cesAdd = admin_url('admin.php?page=ppsgen&tab=template_add&template_type=email_template');
// B230: each template's own picture, as in the Popups and Forms lists (an admin-only page, loaded when the row shows)
$cesThumbNonce = wp_create_nonce('ppsgen_thumb');
?>
<div class="cesList cesEmailTplList">
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-admin-appearance"></span> <?php esc_html_e('Email templates', 'popup-by-supsystic'); ?>
    <span class="cesCount"><?php echo esc_html($cesNum($total)); ?></span>
  </h2>
  <div class="cesCtActions">
    <a class="ppsgenSaveBtn ppsgenTableListAddObj" href="<?php echo esc_url($cesAdd); ?>"><span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e('New template', 'popup-by-supsystic'); ?></a>
  </div>
</div>
<p class="cesListLead"><?php esc_html_e('The frame around every email: background, width and font. Each newsletter and automation picks one in its Options.', 'popup-by-supsystic'); ?></p>

<form method="POST" class="cesListForm">
  <input type="hidden" name="order_by" value="<?php echo esc_attr($order_by); ?>">
  <input type="hidden" name="order_dir" value="<?php echo esc_attr($order_dir); ?>">

  <div class="cesListBar">
    <label class="cesListSearch">
      <span class="dashicons dashicons-search" aria-hidden="true"></span>
      <input type="search" class="cesListSearchInput" placeholder="<?php esc_attr_e('Search templates', 'popup-by-supsystic'); ?>">
    </label>
    <div class="cesSegments" role="tablist">
      <button type="button" class="cesSegment cesOn" data-seg="all"><?php esc_html_e('All', 'popup-by-supsystic'); ?> <b><?php echo esc_html($cesNum(count((array) $rows))); ?></b></button>
      <button type="button" class="cesSegment" data-seg="used"><?php esc_html_e('In use', 'popup-by-supsystic'); ?> <b><?php echo esc_html($cesNum($cesInUse)); ?></b></button>
      <button type="button" class="cesSegment" data-seg="unused"><?php esc_html_e('Not used', 'popup-by-supsystic'); ?> <b><?php echo esc_html($cesNum(count((array) $rows) - $cesInUse)); ?></b></button>
    </div>
    <div class="cesListBarRight">
      <?php ppsgen_list_sort_select('email_templates', [
        'edited' => __('Sort: last edited', 'popup-by-supsystic'),
        'name' => __('Sort: name', 'popup-by-supsystic'),
        'rate' => __('Sort: most used', 'popup-by-supsystic'),
      ]); ?>
      <div class="cesViewSwitch" role="tablist">
        <button type="button" class="cesView cesOn" data-view="list"><span class="dashicons dashicons-list-view"></span> <?php esc_html_e('List', 'popup-by-supsystic'); ?></button>
        <button type="button" class="cesView" data-view="grid"><span class="dashicons dashicons-grid-view"></span> <?php esc_html_e('Grid', 'popup-by-supsystic'); ?></button>
      </div>
    </div>
  </div>

  <div class="cesBulk" hidden>
    <span class="cesBulkCount"></span>
    <a class="ppsgenTableListBtn ppsgenTableListDeleteSelectedObj cesBulkDelete" href="#"><span class="dashicons dashicons-trash"></span> <?php esc_html_e('Delete selected', 'popup-by-supsystic'); ?></a>
  </div>

  <?php if (!$rows) { ?>
  <div class="cesListEmpty">
    <p><?php esc_html_e('No email templates yet.', 'popup-by-supsystic'); ?></p>
    <a class="ppsgenSaveBtn" href="<?php echo esc_url($cesAdd); ?>"><span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e('New template', 'popup-by-supsystic'); ?></a>
  </div>
  <?php } else { ?>
  <table class="cesListTable ppsgenTableList ppsgenModuleTemplateTableList cesEmailTplTable" data-view="list" data-mod="ecaTemplates">
    <thead>
      <tr>
        <th class="cesColCheck"><input type="checkbox" class="ppsgenTableListSelectAllCheckbox" aria-label="<?php esc_attr_e('Select all', 'popup-by-supsystic'); ?>"></th>
        <th class="cesColThumb"><?php esc_html_e('Preview', 'popup-by-supsystic'); ?></th>
        <th class="cesColName"><?php esc_html_e('Name', 'popup-by-supsystic'); ?></th>
        <th class="cesColStats"><?php esc_html_e('Used in', 'popup-by-supsystic'); ?></th>
        <th class="cesColWhen"><?php esc_html_e('Edited', 'popup-by-supsystic'); ?></th>
        <th class="cesColActions"></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $row) {
        $id = (int) $row['id'];
        $d = $cesDesign[$id] ?? [];
        $used = (int) ($cesUsed[$id] ?? 0);
        $edit = admin_url('admin.php?page=ppsgen&tab=eca_template_edit&id=' . $id);
        $edited = strtotime((string) ($row['updated_at'] ?? ($row['created_at'] ?? ''))) ?: 0;
        $name = (string) ($row['name'] ?? '');
        $thumbStyle = '--t-bg:' . $cesColor($d['template_email_background'] ?? '', '#f2f4f7')
          . ';--t-card:' . $cesColor($d['template_container_background'] ?? '', '#ffffff')
          . ';--t-tx:' . $cesColor($d['template_font_color'] ?? '', '#2b2f36')
          . ';--t-align:' . (in_array((string) ($d['template_text_position'] ?? ''), ['left', 'right', 'center'], true) ? (string) $d['template_text_position'] : 'left');
        ?>
      <tr class="cesRow<?php echo !empty($row['active']) ? '' : ' cesRowOff'; ?>" data-id="<?php echo esc_attr((string) $id); ?>" data-name="<?php echo esc_attr(strtolower($name)); ?>" data-seg="<?php echo $used ? 'used' : 'unused'; ?>" data-edited="<?php echo esc_attr((string) $edited); ?>" data-rate="<?php echo esc_attr((string) $used); ?>">
        <td class="cesColCheck"><input data-obj="<?php echo esc_attr((string) $id); ?>" type="checkbox" class="ppsgenTableListSelectCheckbox" aria-label="<?php esc_attr_e('Select', 'popup-by-supsystic'); ?>"></td>
        <td class="cesColThumb">
          <a class="cesTplThumb" href="<?php echo esc_url($edit); ?>" style="<?php echo esc_attr($thumbStyle); ?>" aria-label="<?php echo esc_attr($name); ?>">
            <span class="cesTplCard"><b></b><i></i><i></i><i></i><em></em></span>
            <span class="cesThumbLive" data-src="<?php echo esc_url(add_query_arg(['ppsgen_thumb' => $id, 'ppsgen_thumb_kind' => 'email', 'ppsgen_tn' => $cesThumbNonce], home_url('/'))); ?>"></span>
          </a>
        </td>
        <td class="cesColName">
          <a class="cesRowName" href="<?php echo esc_url($edit); ?>"><?php echo esc_html($name !== '' ? $name : '#' . $id); ?></a>
          <div class="cesChips">
            <?php if (empty($row['active'])) { ?><span class="cesChip cesChipOff"><?php esc_html_e('Off', 'popup-by-supsystic'); ?></span><?php } ?>
            <span class="cesChip cesChipId">#<?php echo esc_html((string) $id); ?></span>
          </div>
        </td>
        <td class="cesColStats">
          <?php if ($used) { ?>
            <span class="cesRowSub"><b><?php echo esc_html($cesNum($used)); ?></b> <?php echo esc_html(_n('campaign', 'campaigns', $used, 'popup-by-supsystic')); ?></span>
          <?php } else { ?>
            <span class="cesRowSub cesDash"><?php esc_html_e('Not used yet', 'popup-by-supsystic'); ?></span>
          <?php } ?>
        </td>
        <td class="cesColWhen">
          <span class="cesRowSub"><?php echo $edited ? esc_html(sprintf(__('edited %s ago', 'popup-by-supsystic'), human_time_diff($edited, current_time('timestamp')))) : ''; ?></span>
        </td>
        <td class="cesColActions" data-obj="<?php echo esc_attr((string) $id); ?>">
          <a href="<?php echo esc_url($edit); ?>" class="cesAct cesActMain" title="<?php esc_attr_e('Edit', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-edit"></span></a>
          <a class="cesAct ppsgenTableListCopyObj" href="#" title="<?php esc_attr_e('Duplicate', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-admin-page"></span></a>
          <a class="cesAct ppsgenTableListDeleteObj ppsgenTableListDeleteObjTemplate" href="#" title="<?php echo esc_attr($used ? sprintf(_n('Delete (used in %d campaign)', 'Delete (used in %d campaigns)', $used, 'popup-by-supsystic'), $used) : __('Delete', 'popup-by-supsystic')); ?>"><span class="dashicons dashicons-trash"></span></a>
        </td>
      </tr>
      <?php } ?>
    </tbody>
  </table>
  <div class="cesListNone" hidden><?php esc_html_e('Nothing matches. Try another word.', 'popup-by-supsystic'); ?></div>
  <?php } ?>

  <div class="cesCtFoot">
    <?php $component->echoEscapedHtml($component->getAdminPager(['page' => $page, 'total' => $total, 'per_page' => $per_page])); ?>
  </div>
</form>
</div>
