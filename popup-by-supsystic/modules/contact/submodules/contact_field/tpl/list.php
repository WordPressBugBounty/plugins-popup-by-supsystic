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
$cesIcons = [
  'text' => 'dashicons-editor-textcolor', 'textarea' => 'dashicons-editor-paragraph', 'email' => 'dashicons-email', 'phone' => 'dashicons-phone',
  'number' => 'dashicons-editor-ol', 'select' => 'dashicons-arrow-down-alt2', 'radio' => 'dashicons-marker', 'checkbox' => 'dashicons-yes-alt',
  'date' => 'dashicons-calendar-alt', 'url' => 'dashicons-admin-links', 'hidden' => 'dashicons-hidden', 'file' => 'dashicons-media-default',
  'password' => 'dashicons-lock',
];
$cesSort = static function (string $key, string $label) use ($order_by, $order_dir) {
  $arrow = $order_by === $key ? ($order_dir === 'ASC' ? '<span class="dashicons dashicons-arrow-up"></span>' : '<span class="dashicons dashicons-arrow-down"></span>') : '';
  return '<button class="ppsgenTableListBtn ppsgenTableListBtnFilter ppsgenSetTableOrder" type="button" data-key="' . esc_attr($key) . '">' . esc_html($label) . $arrow . '</button>';
};
?>
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-button"></span> <?php esc_html_e('Contact fields', 'popup-by-supsystic'); ?>
    <span class="cesCount"><?php echo esc_html(sprintf(_n('%s field', '%s fields', $total, 'popup-by-supsystic'), number_format_i18n($total))); ?></span>
  </h2>
  <div class="cesCtActions">
    <a class="ppsgenSaveBtn" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=contact_field_edit')); ?>"><span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e('Add field', 'popup-by-supsystic'); ?></a>
  </div>
</div>

<form method="POST" class="cesFieldsForm">
  <div class="cesBulk cesFieldsBulk">
    <b><?php esc_html_e('Selected fields', 'popup-by-supsystic'); ?></b>
    <span class="cesBulkEnd"><a class="ppsgenTableListBtn ppsgenTableListDeleteSelectedObj"><span class="dashicons dashicons-trash"></span> <?php esc_html_e('Delete selected', 'popup-by-supsystic'); ?></a></span>
  </div>

  <table class="widefat fixed ppsgenTableList ppsgenModuleContactTableList cesFieldsTable">
    <thead>
      <tr>
        <th class="cesCtCheck"><input type="checkbox" class="ppsgenTableListSelectAllCheckbox" aria-label="<?php esc_attr_e('Select all', 'popup-by-supsystic'); ?>"></th>
        <th class="cesFdName"><?php echo $cesSort('label', __('Field · key', 'popup-by-supsystic')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
        <th><?php echo $cesSort('field_type', __('Type', 'popup-by-supsystic')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
        <th><?php echo $cesSort('is_default', __('Kind', 'popup-by-supsystic')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
        <th><?php echo $cesSort('is_enabled', __('Status', 'popup-by-supsystic')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
        <th><?php echo $cesSort('order_index', __('Order', 'popup-by-supsystic')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
        <th><?php echo $cesSort('updated_at', __('Edited', 'popup-by-supsystic')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
        <th class="cesCtActions"></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $row):
        $type = (string) ($row['field_type'] ?? 'text');
        $editUrl = admin_url('admin.php?page=ppsgen&tab=contact_field_edit&id=' . (int) $row['id']);
        ?>
        <tr>
          <td class="cesCtCheck"><input data-obj="<?php ppsgen_esc_attr($row['id']); ?>" type="checkbox" class="ppsgenTableListSelectCheckbox" aria-label="<?php esc_attr_e('Select', 'popup-by-supsystic'); ?>"></td>
          <td class="cesFdName">
            <div class="cesCtCell">
              <span class="cesFdIco dashicons <?php echo esc_attr($cesIcons[$type] ?? 'dashicons-editor-textcolor'); ?>"></span>
              <span class="cesCtWho">
                <a class="cesCtName" href="<?php echo esc_url($editUrl); ?>"><?php echo esc_html((string) ($row['label'] ?? '')); ?></a>
                <code class="cesFdKey"><?php echo esc_html((string) ($row['slug'] ?? '')); ?></code>
              </span>
            </div>
          </td>
          <td><span class="cesFdChip"><?php echo esc_html(ucfirst($type)); ?></span></td>
          <td><span class="cesFdChip<?php echo empty($row['is_default']) ? ' cesFdCustom' : ''; ?>"><?php echo !empty($row['is_default']) ? esc_html__('System', 'popup-by-supsystic') : esc_html__('Custom', 'popup-by-supsystic'); ?></span></td>
          <td><?php echo !empty($row['is_enabled']) ? '<span class="cesFdOn">' . esc_html__('On', 'popup-by-supsystic') . '</span>' : '<span class="cesDash">' . esc_html__('Off', 'popup-by-supsystic') . '</span>'; ?></td>
          <td class="cesFdOrder"><?php echo esc_html((string) ($row['order_index'] ?? '')); ?></td>
          <td class="cesCtSeen"><span class="cesCtAdded"><?php echo esc_html(!empty($row['updated_at']) ? mysql2date(get_option('date_format') ?: 'Y-m-d', (string) $row['updated_at']) : ''); ?></span></td>
          <td class="cesCtActions" data-obj="<?php ppsgen_esc_attr($row['id']); ?>"><a href="<?php echo esc_url($editUrl); ?>" class="ppsgenTableListBtn ppsgenTableListEditObj" title="<?php esc_attr_e('Edit', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-edit"></span></a><?php if (empty($row['is_default'])) { ?><a class="ppsgenTableListBtn ppsgenTableListDeleteObj ppsgenTableListDeleteObjContactField" title="<?php esc_attr_e('Delete', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-trash"></span></a><?php } ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="cesCtFoot">
    <?php $component->echoEscapedHtml($component->getAdminTableLimitFilter($order_by, $order_dir, $per_page, false)); ?>
    <?php $component->echoEscapedHtml($component->getAdminPager(['page' => $page, 'total' => $total, 'per_page' => $per_page, 'per_name' => 'per_page'])); ?>
  </div>
</form>
