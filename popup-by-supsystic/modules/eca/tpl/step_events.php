<?php
if (!defined('ABSPATH')) {
  exit();
}
global $wpdb;
$component = $this->component;
$rows = $this->rows;
$total = $this->total;
$page = $this->page;
$per_page = $this->per_page;
$order_by = $this->order_by;
$order_dir = $this->order_dir;
$filters = $this->filters;
$campaignOptions = is_array($this->campaignOptions ?? null) ? $this->campaignOptions : [];
$selectedCampaignIds = !empty($filters['chain_ids']) && is_array($filters['chain_ids']) ? array_values(array_map('intval', $filters['chain_ids'])) : [];
$totalPages = ceil($total / $per_page);
$start = ($page - 1) * $per_page + 1;
$end = min($start + $per_page - 1, $total);
// B215: names and links of the contacts, campaigns, steps and flows on this page
require_once PPSGEN_PLUGIN_DIR . 'modules/eca/replinks.php';
$rep = new CesRepLinksPpsgen(is_array($rows) ? $rows : []);
$eventTypeStatus = $this->getModel()->eventTypeStatus();
$bulkAssignTagsModal = $this->getFrame()->useModule('contact', false, 'view', 'renderBulkAssignTagsModal', [['context' => 'eca_step_events']]);
?>

<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-visibility"></span> <?php esc_html_e('Email activity', 'popup-by-supsystic'); ?>
  </h2>
  <?php esc_html_e('Server Time', 'popup-by-supsystic'); ?> : <?php echo current_time('mysql'); ?>
</div>

<form method="POST" class="ppsgenBulkAssignTagsScope">

  <div class="ppsgenTableListTopButtons">
    <div class="ppsgenTableListTopButtonsLeft">
      <a class="ppsgenTableListBtn ppsgenTableListDeleteSelectedObj"><span class="dashicons dashicons-trash"></span> <?php esc_html_e('Delete Selected', 'popup-by-supsystic'); ?></a>
      <a class="ppsgenTableListBtn ppsgenBulkAssignTagsTrigger"><span class="dashicons dashicons-tag"></span> <?php esc_html_e('Add Tag(s)', 'popup-by-supsystic'); ?></a>
    </div>
    <div class="ppsgenTableListTopButtonsRight">
      <?php $component->echoEscapedHtml($component->getAdminTableLimitFilter($order_by, $order_dir, $per_page, false)); ?>
    </div>
  </div>

  <table class="widefat fixed striped ppsgenTableList ppsgenModulechainTableList cesRepLinksTable">
    <thead>
      <tr>
        <th class="ppsgenTableListCell50"></th>
        <?php
        $headers = [
          'id' => 'ID',
          'contact_id' => 'Contact',
          'chain_id' => 'Campaign',
          'flow_id' => 'Flow',
          'step_id' => 'Step',
          'event_type' => 'Event',
          'clicked_url' => 'URL',
          'ip_address' => 'IP',
          'user_agent' => 'User Agent',
          'referrer' => 'Referrer',
          'created_at' => 'Created',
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
        <th class="ppsgenTableListCell100"></th>
      </tr>
      <tr>
        <th class="ppsgenTableListCell50"><input type="checkbox" class="ppsgenTableListSelectAllCheckbox"></th>
        <?php foreach ($headers as $key => $_) { ?>
        <th data-key="<?php ppsgen_esc_attr($key); ?>">
          <?php switch ($key) {
            case 'id':
              echo '<input type="text" class="ppsgenTableListFilterInput" placeholder="ID" name="filter_id" value="' . esc_attr($filters['id'] ?? '') . '">';
              break;
            case 'contact_id':
              // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
              echo (string) $this->getFrame()->useModule('contact', false, 'view', 'renderContactLookupField', [[
                'field_name' => 'filter_contact_id',
                'selected_id' => (int) ($filters['contact_id'] ?? 0),
                'placeholder' => __('Search by contact ID or email', 'popup-by-supsystic'),
                'input_class' => 'ppsgenTableListFilterInput',
                'wrapper_class' => 'ppsgenEcaContactLookupFilter',
              ]]);
              break;
            case 'chain_id':
              $component->selectmultiple('filter_chain_ids[]', [
                'class' => 'ppsgenselect ppsgenTableListFilterInput',
                'options' => $campaignOptions,
                'selected' => $selectedCampaignIds,
              ]);
              break;
            case 'flow_id':
              echo '<input type="text" class="ppsgenTableListFilterInput" placeholder="ID" name="filter_flow_id" value="' . esc_attr($filters['flow_id'] ?? '') . '">';
              break;
            case 'step_id':
              echo '<input type="text" class="ppsgenTableListFilterInput" placeholder="ID" name="filter_step_id" value="' . esc_attr($filters['step_id'] ?? '') . '">';
              break;
            case 'event_type':
              echo '<select name="filter_event_type" class="ppsgenTableListFilterInput">';
              echo '<option value=""></option>';
              foreach ($eventTypeStatus as $kSt => $vSt) {
                echo '<option value="' . esc_attr($kSt) . '"' . (!empty($filters[$key]) && $filters[$key] == $kSt ? ' selected' : '') . '>' . esc_attr($vSt) . '</option>';
              }
              echo '</select>';
              break;
            case 'user_agent':
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_user_agent" value="' . esc_attr($filters['user_agent'] ?? '') . '">';
              break;
            case 'referrer':
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_referrer" value="' . esc_attr($filters['referrer'] ?? '') . '">';
              break;
            case 'clicked_url':
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_clicked_url" value="' . esc_attr($filters['clicked_url'] ?? '') . '">';
              break;
            case 'ip_address':
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_ip_address" value="' . esc_attr($filters['ip_address'] ?? '') . '">';
              break;
            case 'created_at':
              echo '<input type="date" class="ppsgenTableListFilterInput" name="filter_created_at" value="' . esc_attr($filters['created_at'] ?? '') . '">';
              break;
          } ?>
        </th>
        <?php } ?>
        <th class="ppsgenTableListCell100"></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $row) { ?>
      <tr>
        <td class="ppsgenTableListCell50"><input data-obj="<?php ppsgen_esc_attr($row['id']); ?>" data-contact-id="<?php ppsgen_esc_attr((int) ($row['contact_id'] ?? 0)); ?>" type="checkbox" class="ppsgenTableListSelectCheckbox"></td>
        <?php foreach ($headers as $key => $_) { ?>
          <?php // B215: the contact card, the campaign, the step's Contacts tab and the flow's logs; deleted ones as text
          if ($key == 'contact_id') { ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo $rep->contact((int) $row[$key]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in CesRepLinksPpsgen ?></td>
          <?php } elseif ($key == 'chain_id') { ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo $rep->campaign((int) $row[$key]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
          <?php } elseif ($key == 'step_id') { ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo $rep->step((int) $row[$key], ($row['event_type'] ?? '') === 'click' ? 'click' : 'open'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
          <?php } elseif ($key == 'flow_id') { ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo $rep->flow((int) $row[$key]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
          <?php } elseif ($key == 'clicked_url') { ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo CesRepLinksPpsgen::url((string) ($row[$key] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
          <?php } elseif ($key == 'event_type') {
            // B215: an eye (opened) or a mouse click (clicked); the words on hover ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo CesRepLinksPpsgen::event((string) ($row[$key] ?? ''), (string) ($eventTypeStatus[$row[$key]] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
          <?php } elseif ($key == 'ip_address') {
            // B215: the country under the IP ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo CesRepLinksPpsgen::ip((string) ($row[$key] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
          <?php } elseif ($key == 'user_agent') {
            // B215: "Chrome 131 · Windows" with a device icon, the full user agent in its title ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo CesRepLinksPpsgen::ua($row[$key] ?? ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
          <?php } elseif ($key == 'referrer') {
            // B215: one line, the full address on hover ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo CesRepLinksPpsgen::url((string) ($row[$key] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
          <?php } else { ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo esc_html($row[$key] ?? ''); ?></td>
          <?php } ?>
        <?php } ?>
        <td class="ppsgenTableListCell100" data-obj="<?php ppsgen_esc_attr($row['id']); ?>">
          <a class="ppsgenTableListBtn ppsgenTableListDeleteObj ppsgenTableListDeleteObjChain"><span
              class="dashicons dashicons-trash"></span></a>
        </td>
      </tr>
      <?php } ?>
    </tbody>
  </table>

  <?php $component->echoEscapedHtml($component->getAdminPager(['page' => $page, 'total' => $total, 'per_page' => $per_page, 'per_name' => 'per_page'])); ?>
  <?php echo $this->getFrame()->core('helper')->wpKses($bulkAssignTagsModal); ?>

</form>
