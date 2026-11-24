<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$rows = $this->rows;
$statsByPopup = $this->statsByPopup ?? [];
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

<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-testimonial"></span> <?php esc_html_e('Popups', 'ppsgen'); ?>
  </h2>
</div>

<?php if (!empty($this->classicImportBanner)) {
  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in core/ClassicMoveBanner.php html()
  echo $this->classicImportBanner;
} ?>

<form method="POST">

  <div class="ppsgenTableListTopButtons">
    <div class="ppsgenTableListTopButtonsLeft">
      <a class="ppsgenTableListBtn ppsgenTableListAddObj" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=template_add&template_type=popup')); ?>"><span class="dashicons dashicons-plus-alt"></span> <?php esc_html_e('Add', 'ppsgen'); ?></a>
      <a class="ppsgenTableListBtn ppsgenTableListDeleteSelectedObj"><span class="dashicons dashicons-trash"></span> <?php esc_html_e('Delete Selected', 'ppsgen'); ?></a>
    </div>
    <div class="ppsgenTableListTopButtonsRight">
      <?php $component->echoEscapedHtml($component->getAdminTableLimitFilter($order_by, $order_dir, $per_page)); ?>
    </div>
  </div>

  <?php $component->echoEscapedHtml($component->getAdminTableTotal($start, $end, $total)); ?>

  <table class="widefat fixed striped ppsgenTableList ppsgenModulePopupTableList">
    <thead>
      <tr>
        <th class="ppsgenTableListCell50"></th>
        <?php
        $headers = [
          'id' => 'ID',
          'name' => 'Name',
          'active' => 'Enabled',
          'created_at' => 'Created',
          'updated_at' => 'Edited',
        ];
        foreach ($headers as $key => $label) {
          $dir = $order_by === $key && $order_dir === 'ASC' ? 'DESC' : 'ASC'; ?>
        <th data-key="<?php ppsgen_esc_attr($key); ?>">
          <button class="ppsgenTableListBtn ppsgenTableListBtnCenter ppsgenTableListBtnFilter ppsgenSetTableOrder"
            type="button" data-key="<?php ppsgen_esc_attr($key); ?>">
            <?php echo esc_html($label); ?>
            <?php if ($order_by === $key) {
              echo $order_dir === 'ASC' ? '<span class="dashicons dashicons-arrow-up"></span>' : '<span class="dashicons dashicons-arrow-down"></span>';
            } ?>
          </button>
        </th>
        <?php
        }
        ?>
        <th class="ppsgenTableListCell120"></th>
      </tr>
      <tr>
        <th class="ppsgenTableListCell50"><input type="checkbox" class="ppsgenTableListSelectAllCheckbox"></th>
        <?php foreach ($headers as $key => $_) { ?>
        <th data-key="<?php ppsgen_esc_attr($key); ?>">
          <?php switch ($key) {
            case 'id':
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_id" value="' . esc_attr($filters['id'] ?? '') . '">';
              break;
            case 'created_at':
              echo '<input type="date" class="ppsgenTableListFilterInput" name="filter_created_at" value="' . esc_attr($filters['created_at'] ?? '') . '">';
              break;
            case 'updated_at':
              echo '<input type="date" class="ppsgenTableListFilterInput" name="filter_updated_at" value="' . esc_attr($filters['updated_at'] ?? '') . '">';
              break;
            case 'name':
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_name" value="' . esc_attr($filters['name'] ?? '') . '">';
              break;
            case 'order_index':
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_order_index" value="' . esc_attr($filters['order_index'] ?? '') . '">';
              break;
            case 'active':
              echo '<select name="filter_' . esc_attr($key) . '" class="ppsgenTableListFilterInput">';
              echo '<option value=""></option>';
              echo '<option value="x"' . (!empty($filters[$key]) && $filters[$key] == 'x' ? ' selected' : '') . '>x</option>';
              echo '<option value="y"' . (!empty($filters[$key]) && $filters[$key] == 'y' ? ' selected' : '') . '>✓</option>';
              echo '</select>';
              break;
          } ?>
        </th>
        <?php } ?>
        <th class="ppsgenTableListCell120"></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $row) { ?>
      <tr>
        <td class="ppsgenTableListCell50"><input data-obj="<?php ppsgen_esc_attr($row['id']); ?>" type="checkbox" class="ppsgenTableListSelectCheckbox"></td>
        <?php foreach ($headers as $key => $_) { ?>
        <?php if ($key == 'name') { ?>
        <?php $popupStats = $statsByPopup[(int) $row['id']] ?? []; ?>
        <td data-key="<?php ppsgen_esc_attr($key); ?>">
          <div class="ppsgenPopupListNameCell">
            <a class="ppsgenPopupListNameLink" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=popup_edit&id=' . (int) $row['id'])); ?>"><?php echo esc_html($row[$key] ?? ''); ?></a>
            <div class="ppsgenPopupListStats">
              <span class="ppsgenPopupListStat"><strong><?php esc_html_e('Views', 'ppsgen'); ?></strong> <?php echo esc_html($popupStats['total_views'] ?? 0); ?></span>
              <span class="ppsgenPopupListStat"><strong><?php esc_html_e('Unique', 'ppsgen'); ?></strong> <?php echo esc_html($popupStats['unique_views'] ?? 0); ?></span>
              <span class="ppsgenPopupListStat"><strong><?php esc_html_e('CTR', 'ppsgen'); ?></strong> <?php echo esc_html($popupStats['ctr'] ?? 0); ?>%</span>
              <span class="ppsgenPopupListStat"><strong><?php esc_html_e('Actions', 'ppsgen'); ?></strong> <?php echo esc_html($popupStats['actions'] ?? 0); ?></span>
              <span class="ppsgenPopupListStat"><strong><?php esc_html_e('Submits', 'ppsgen'); ?></strong> <?php echo esc_html($popupStats['form_submits'] ?? 0); ?></span>
              <span class="ppsgenPopupListStat"><strong><?php esc_html_e('Bounce', 'ppsgen'); ?></strong> <?php echo esc_html($popupStats['bounce_rate'] ?? 0); ?>%</span>
              <span class="ppsgenPopupListStat"><strong><?php esc_html_e('Time', 'ppsgen'); ?></strong> <?php echo esc_html($popupStats['avg_time_on_screen'] ?? 0); ?>s</span>
            </div>
          </div>
        </td>
        <?php } elseif ($key == 'active') { ?>
        <td data-key="<?php ppsgen_esc_attr($key); ?>">
          <?php echo !empty($row[$key]) ? '✓' : 'x'; ?>
        </td>
        <?php } else { ?>
        <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo esc_html($row[$key] ?? ''); ?></td>
        <?php } ?>
        <?php } ?>
        <td class="ppsgenTableListCell120" data-obj="<?php ppsgen_esc_attr($row['id']); ?>">
          <a href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=popup_edit&id=' . (int) $row['id'])); ?>" class="ppsgenTableListBtn ppsgenTableListEditObj ">
            <span class="dashicons dashicons-edit"></span>
          </a>
          <a class="ppsgenTableListBtn ppsgenTableListCopyObj" title="<?php echo __('Duplicate', 'ppsgen'); ?>">
            <span class="dashicons dashicons-admin-page"></span>
          </a>
          <a class="ppsgenTableListBtn ppsgenTableListDeleteObj ppsgenTableListDeleteObjPopup">
            <span class="dashicons dashicons-trash"></span>
          </a>
        </td>
      </tr>
      <?php } ?>
    </tbody>
  </table>

  <?php $component->echoEscapedHtml($component->getAdminPaginator($page, $totalPages)); ?>
  <?php $component->echoEscapedHtml($component->getAdminTableTotal($start, $end, $total)); ?>

</form>
