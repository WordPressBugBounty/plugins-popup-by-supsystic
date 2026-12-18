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
?>

<?php
// CES 2.3.0: how many contacts carry each tag (one count for the page)
global $wpdb;
$cesTagCounts = [];
$cesIds = array_values(array_filter(array_map(static function ($r) {
  return (int) ($r['id'] ?? 0);
}, (array) $rows)));
if ($cesIds) {
  foreach ((array) $wpdb->get_results('SELECT tag_id, COUNT(DISTINCT contact_id) AS n FROM ' . $wpdb->prefix . 'ppsgen_contact_to_tags WHERE tag_id IN (' . implode(',', $cesIds) . ') GROUP BY tag_id', ARRAY_A) as $c) {
    $cesTagCounts[(int) $c['tag_id']] = (int) $c['n'];
  }
}
$cesSort = static function (string $key, string $label) use ($order_by, $order_dir) {
  $arrow = $order_by === $key ? ($order_dir === 'ASC' ? '<span class="dashicons dashicons-arrow-up"></span>' : '<span class="dashicons dashicons-arrow-down"></span>') : '';
  return '<button class="ppsgenTableListBtn ppsgenTableListBtnFilter ppsgenSetTableOrder" type="button" data-key="' . esc_attr($key) . '">' . esc_html($label) . $arrow . '</button>';
};
$cesListUrl = admin_url('admin.php?page=ppsgen&tab=contact_list');
?>
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-tag"></span> <?php esc_html_e('Tags', 'popup-by-supsystic'); ?>
    <span class="cesCount"><?php echo esc_html(sprintf(_n('%s tag', '%s tags', $total, 'popup-by-supsystic'), number_format_i18n($total))); ?></span>
  </h2>
  <div class="cesCtActions">
    <a class="ppsgenSaveBtn" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=contact_tag_edit')); ?>"><span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e('Add tag', 'popup-by-supsystic'); ?></a>
  </div>
</div>

<form method="POST" class="cesFieldsForm">
  <div class="cesBulk cesFieldsBulk">
    <b><?php esc_html_e('Selected tags', 'popup-by-supsystic'); ?></b>
    <span class="cesBulkEnd"><a class="ppsgenTableListBtn ppsgenTableListDeleteSelectedObj"><span class="dashicons dashicons-trash"></span> <?php esc_html_e('Delete selected', 'popup-by-supsystic'); ?></a></span>
  </div>

  <table class="widefat fixed ppsgenTableList ppsgenModuleContactTableList cesFieldsTable">
    <thead>
      <tr>
        <th class="cesCtCheck"><input type="checkbox" class="ppsgenTableListSelectAllCheckbox" aria-label="<?php esc_attr_e('Select all', 'popup-by-supsystic'); ?>"></th>
        <th><?php echo $cesSort('slug', __('Tag', 'popup-by-supsystic')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
        <th><?php esc_html_e('Contacts', 'popup-by-supsystic'); ?></th>
        <th><?php echo $cesSort('order_index', __('Order', 'popup-by-supsystic')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
        <th><?php echo $cesSort('created_at', __('Added', 'popup-by-supsystic')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
        <th class="cesCtActions"></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $row):
        $tid = (int) $row['id'];
        $n = $cesTagCounts[$tid] ?? 0;
        ?>
      <tr>
        <td class="cesCtCheck"><input data-obj="<?php ppsgen_esc_attr($tid); ?>" type="checkbox" class="ppsgenTableListSelectCheckbox" aria-label="<?php esc_attr_e('Select', 'popup-by-supsystic'); ?>"></td>
        <td><a class="cesTagChip cesTagBig" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=contact_tag_edit&id=' . $tid)); ?>"><span class="dashicons dashicons-tag"></span><?php echo esc_html((string) ($row['slug'] ?? '')); ?></a></td>
        <td>
          <?php if ($n) { ?>
            <button type="submit" class="cesTagShow" form="cesTagShow<?php echo esc_attr((string) $tid); ?>"><?php echo esc_html(sprintf(_n('%s contact', '%s contacts', $n, 'popup-by-supsystic'), number_format_i18n($n))); ?> →</button>
          <?php } else { ?><span class="cesDash"><?php esc_html_e('No contacts', 'popup-by-supsystic'); ?></span><?php } ?>
        </td>
        <td class="cesFdOrder"><?php echo esc_html((string) ($row['order_index'] ?? '')); ?></td>
        <td class="cesCtSeen"><span class="cesCtAdded"><?php echo esc_html(!empty($row['created_at']) ? mysql2date(get_option('date_format') ?: 'Y-m-d', (string) $row['created_at']) : ''); ?></span></td>
        <td class="cesCtActions" data-obj="<?php ppsgen_esc_attr($tid); ?>"><a href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=contact_tag_edit&id=' . $tid)); ?>" class="ppsgenTableListBtn ppsgenTableListEditObj" title="<?php esc_attr_e('Edit', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-edit"></span></a><a class="ppsgenTableListBtn ppsgenTableListDeleteObj ppsgenTableListDeleteObjContactTag" title="<?php esc_attr_e('Delete', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-trash"></span></a></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="cesCtFoot">
    <?php $component->echoEscapedHtml($component->getAdminTableLimitFilter($order_by, $order_dir, $per_page, false)); ?>
    <?php $component->echoEscapedHtml($component->getAdminPager(['page' => $page, 'total' => $total, 'per_page' => $per_page, 'per_name' => 'per_page'])); ?>
  </div>
</form>
<?php // "N contacts →": the contact list with this tag (the same POST filter the list uses) ?>
<?php foreach ($rows as $row) {
  $tid = (int) $row['id'];
  if (empty($cesTagCounts[$tid])) {
    continue;
  } ?>
  <form id="cesTagShow<?php echo esc_attr((string) $tid); ?>" method="POST" action="<?php echo esc_url($cesListUrl); ?>" hidden><input type="hidden" name="filter_dynamic_tag_titles[]" value="<?php echo esc_attr((string) $tid); ?>"></form>
<?php } ?>
