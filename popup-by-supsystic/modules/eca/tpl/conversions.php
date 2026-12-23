<?php
if (!defined('ABSPATH')) {
  exit();
}
global $wpdb;
$component = $this->component;
$rows = $this->rows;
$total = $this->total;
$summary = is_array($this->summary ?? null) ? $this->summary : ['conversions_total' => 0, 'value_total' => 0];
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
$conversionStatus = $this->getModel()->conversionStatus();
$attributionMethods = $this->getModel()->attributionMethodStatus();
// B215: names and links of the contacts, campaigns and steps on this page
require_once PPSGEN_PLUGIN_DIR . 'modules/eca/replinks.php';
$rep = new CesRepLinksPpsgen(is_array($rows) ? $rows : []);
?>

<?php echo CesStatsTabPpsgen::sourceNote((string) $this->getFrame()->core('request')->getVar('ces_src', 'get'), 'eca_conversions'); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts ?>
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-chart-line"></span> <?php esc_html_e('Conversions', 'popup-by-supsystic'); ?>
  </h2>
  <?php esc_html_e('Server Time', 'popup-by-supsystic'); ?> : <?php echo current_time('mysql'); ?>
</div>

<form method="POST">

  <div class="ppsgenTableListTopButtons">
    <div class="ppsgenTableListTopButtonsLeft">
      <a class="ppsgenTableListBtn ppsgenTableListDeleteSelectedObj"><span class="dashicons dashicons-trash"></span> <?php esc_html_e('Delete Selected', 'popup-by-supsystic'); ?></a>
      <?php
      // CES 2.3.0 (B207): which sales: brought by CES (default), "Email Recent Send" or all orders.
      // B205: the sums count money taken only (paid and completed): refunded, cancelled and failed rows are listed, not counted.
      $convView = (string) ($summary['view'] ?? 'ces');
      $convCur = (string) ($summary['currency'] ?? '');
      $convSym = ['USD' => '$', 'EUR' => '€', 'GBP' => '£'][$convCur] ?? '';
      $convMoney = static function ($v) use ($convCur, $convSym) {
        $n = number_format_i18n((float) $v, 2);
        return $convSym !== '' ? $convSym . $n : trim($n . ' ' . $convCur);
      };
      $convAll = (float) ($summary['all_value'] ?? 0);
      $convCes = (float) ($summary['ces_value'] ?? 0);
      $convViews = [
        'ces' => [__('Brought by CES', 'popup-by-supsystic'), __('A click in an email, or a form or popup sent in the 30 days before the order', 'popup-by-supsystic')],
        'recent' => [__('Email Recent Send', 'popup-by-supsystic'), __('Got an email shortly before buying but did not click it: CES possibly helped', 'popup-by-supsystic')],
        'all' => [__('All orders', 'popup-by-supsystic'), __('Every recorded order, credited to CES or not', 'popup-by-supsystic')],
      ];
      ?>
      <input type="hidden" name="conv_view" value="<?php echo esc_attr($convView); ?>">
      <span class="cesSeg cesConvViews" role="group" aria-label="<?php esc_attr_e('Which sales', 'popup-by-supsystic'); ?>">
        <?php foreach ($convViews as $key => $v) { ?>
          <button type="submit" name="conv_view" value="<?php echo esc_attr($key); ?>" class="cesConvView<?php echo $convView === $key ? ' cesOn' : ''; ?>" title="<?php echo esc_attr($v[1]); ?>" aria-pressed="<?php echo $convView === $key ? 'true' : 'false'; ?>"><?php echo esc_html($v[0]); ?></button>
        <?php } ?>
      </span>
      <?php
      /* translators: 1: all revenue, 2: the share CES brought, in percent */
      $convShareSub = sprintf(__('of %1$s total (%2$s)', 'popup-by-supsystic'), $convMoney($convAll), $convAll > 0 ? round($convCes / $convAll * 100) . '%' : '0%');
      ?>
      <span class="ppsgenTableListBtn cesConvShare" data-sub="<?php echo esc_attr($convShareSub); ?>" title="<?php esc_attr_e('Paid and completed orders; refunded, cancelled and failed ones are not counted', 'popup-by-supsystic'); ?>">
        <?php esc_html_e('Revenue from CES:', 'popup-by-supsystic'); ?> <?php echo esc_html($convMoney($convCes)); ?>
      </span>
      <span class="ppsgenTableListBtn">
        <?php esc_html_e('Conversions:', 'popup-by-supsystic'); ?> <?php echo esc_html((int) ($summary['conversions_total'] ?? 0)); ?>
      </span>
      <span class="ppsgenTableListBtn">
        <?php esc_html_e('Total Value:', 'popup-by-supsystic'); ?> <?php echo esc_html($convMoney((float) ($summary['value_total'] ?? 0))); ?>
      </span>
    </div>
    <div class="ppsgenTableListTopButtonsRight">
      <?php if (class_exists('CesCommercePpsgen') && CesCommercePpsgen::wooActive()) {
        // CES 2.3.0: WooCommerce orders recorded here by themselves (off until switched on)
        $convWoo = CesCommercePpsgen::recordsOrders(); ?>
        <a class="ppsgenTableListBtn cesConvWoo<?php echo $convWoo ? ' cesOn' : ''; ?>" href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=ppsgen&tab=eca_conversions&ces_conv_woo=' . ($convWoo ? '0' : '1')), 'ppsgen_conv_woo')); ?>" title="<?php esc_attr_e('Paid, completed and refunded WooCommerce orders appear here by themselves, credited to the email that brought the buyer.', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-<?php echo $convWoo ? 'yes-alt' : 'cart'; ?>"></span> <?php echo $convWoo ? esc_html__('Recording WooCommerce orders', 'popup-by-supsystic') : esc_html__('Record WooCommerce orders', 'popup-by-supsystic'); ?></a>
      <?php } ?>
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
          // B215: one column: the contact's name and email (sorted by the order's email)
          'contact_id' => 'Contact',
          'chain_id' => 'Campaign',
          'step_id' => 'Step',
          'attribution_method' => 'Attribution',
          // CES 2.3.0: the popup or form the buyer came from (not a column of the table: no sorting, no filter)
          'popup_form' => 'Popup / form',
          'conversion_key' => 'Key',
          'external_id' => 'External ID',
          'status' => 'Status',
          'value' => 'Value',
          'currency' => 'Currency',
          'source' => 'Source',
          'product_name' => 'Product',
          'converted_at' => 'Converted',
        ];
        foreach ($headers as $key => $label) {
          $dir = $order_by === $key && $order_dir === 'ASC' ? 'DESC' : 'ASC';
          if ($key === 'popup_form') { ?>
        <th data-key="popup_form"><span class="ppsgenTableListBtn ppsgenTableListBtnCenter"><?php echo esc_html($label); ?></span></th>
          <?php continue;
          } ?>
        <?php $sortKey = $key === 'contact_id' ? 'conversion_email' : $key; ?>
        <th data-key="<?php ppsgen_esc_attr($key); ?>">
          <button class="ppsgenTableListBtn ppsgenTableListBtnCenter ppsgenTableListBtnFilter ppsgenSetTableOrder"
            type="button" data-key="<?php ppsgen_esc_attr($sortKey); ?>">
            <?php echo esc_html($label); ?>
            <?php if ($order_by === $sortKey) {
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
        <th data-key="<?php ppsgen_esc_attr($key); ?>"<?php echo $key === 'contact_id' ? ' data-chip="' . esc_attr__('Email', 'popup-by-supsystic') . '"' : ''; ?>>
          <?php switch ($key) {
            case 'id':
              echo '<input type="text" class="ppsgenTableListFilterInput" placeholder="ID" name="filter_id" value="' . esc_attr($filters['id'] ?? '') . '">';
              break;
            case 'contact_id':
              // B215: the order's email (also orders with no contact) stays a filter of its own; the lookup is the search
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_conversion_email" value="' . esc_attr($filters['conversion_email'] ?? '') . '">';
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
            case 'step_id':
              echo '<input type="text" class="ppsgenTableListFilterInput" placeholder="ID" name="filter_step_id" value="' . esc_attr($filters['step_id'] ?? '') . '">';
              break;
            case 'attribution_method':
              echo '<select name="filter_attribution_method" class="ppsgenTableListFilterInput"><option value=""></option>';
              foreach ($attributionMethods as $kSt => $vSt) {
                echo '<option value="' . esc_attr($kSt) . '"' . (!empty($filters[$key]) && $filters[$key] == $kSt ? ' selected' : '') . '>' . esc_html($vSt) . '</option>';
              }
              echo '</select>';
              break;
            case 'conversion_key':
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_conversion_key" value="' . esc_attr($filters['conversion_key'] ?? '') . '">';
              break;
            case 'external_id':
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_external_id" value="' . esc_attr($filters['external_id'] ?? '') . '">';
              break;
            case 'status':
              echo '<select name="filter_status" class="ppsgenTableListFilterInput"><option value=""></option>';
              foreach ($conversionStatus as $kSt => $vSt) {
                echo '<option value="' . esc_attr($kSt) . '"' . (!empty($filters[$key]) && $filters[$key] == $kSt ? ' selected' : '') . '>' . esc_html($vSt) . '</option>';
              }
              echo '</select>';
              break;
            case 'currency':
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_currency" value="' . esc_attr($filters['currency'] ?? '') . '">';
              break;
            case 'source':
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_source" value="' . esc_attr($filters['source'] ?? '') . '">';
              break;
            case 'product_name':
              echo '<input type="text" class="ppsgenTableListFilterInput" name="filter_product_name" value="' . esc_attr($filters['product_name'] ?? '') . '">';
              break;
            case 'converted_at':
              echo '<input type="date" class="ppsgenTableListFilterInput" name="filter_converted_from" value="' . esc_attr($filters['converted_from'] ?? '') . '">';
              echo '<input type="date" class="ppsgenTableListFilterInput" name="filter_converted_to" value="' . esc_attr($filters['converted_to'] ?? '') . '">';
              break;
          } ?>
        </th>
        <?php } ?>
        <th class="ppsgenTableListCell100"></th>
      </tr>
    </thead>
    <tbody>
      <?php
      // CES 2.3.0: the popup or form of each order on this page (modules/eca/revenue.php)
      $cesSources = [];
      $cesNames = [];
      if (!empty($rows) && defined('PPSGEN_PLUGIN_DIR') && is_readable(PPSGEN_PLUGIN_DIR . 'modules/eca/revenue.php')) {
        require_once PPSGEN_PLUGIN_DIR . 'modules/eca/revenue.php';
        $cesSources = CesRevenuePpsgen::sources(array_column($rows, 'id'));
        $cesName = static function (string $table, int $id) use ($wpdb, &$cesNames): string {
          if (!isset($cesNames[$table][$id])) {
            $cesNames[$table][$id] = (string) $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}ppsgen_{$table} WHERE id = %d", $id));
          }
          return $cesNames[$table][$id];
        };
      }
      foreach ($rows as $row) { ?>
      <tr>
        <td class="ppsgenTableListCell50"><input data-obj="<?php ppsgen_esc_attr($row['id']); ?>" type="checkbox" class="ppsgenTableListSelectCheckbox"></td>
        <?php foreach ($headers as $key => $_) { ?>
          <?php // B215: links to the contact card, the campaign and the step's Contacts tab; deleted ones as text (escaped in CesRepLinksPpsgen)
          if ($key == 'contact_id') { ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo $rep->contact((int) $row[$key], (string) ($row['conversion_email'] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
          <?php } elseif ($key == 'chain_id') { ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo $rep->campaign((int) $row[$key]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
          <?php } elseif ($key == 'step_id') { ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo $rep->step((int) $row[$key], strpos((string) ($row['attribution_method'] ?? ''), 'click') !== false ? 'click' : 'sent'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
          <?php } elseif ($key == 'popup_form') { ?>
            <td data-key="popup_form">
              <?php $cesSrc = $cesSources[(int) $row['id']] ?? null;
              if ($cesSrc && $cesSrc['popup_id'] && ($cesPopupName = $cesName('popups', (int) $cesSrc['popup_id'])) !== '') { ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=popup_edit&id=' . (int) $cesSrc['popup_id'] . '&obj_edit_active_tab=stats')); ?>" title="<?php echo esc_attr($cesPopupName); ?>"><?php echo esc_html(sprintf(__('Popup: %s', 'popup-by-supsystic'), $cesPopupName)); ?></a>
              <?php } elseif ($cesSrc && $cesSrc['form_id'] && ($cesFormName = $cesName('forms', (int) $cesSrc['form_id'])) !== '') { ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=form_edit&id=' . (int) $cesSrc['form_id'] . '&obj_edit_active_tab=submits')); ?>" title="<?php echo esc_attr($cesFormName); ?>"><?php echo esc_html(sprintf(__('Form: %s', 'popup-by-supsystic'), $cesFormName)); ?></a>
              <?php } elseif ($cesSrc && ($cesSrc['popup_id'] || $cesSrc['form_id'])) {
                // B215: a popup or form deleted since: plain text ?>
                <span class="cesRepGone"><?php echo esc_html($cesSrc['popup_id'] ? sprintf(__('Popup #%d (deleted)', 'popup-by-supsystic'), (int) $cesSrc['popup_id']) : sprintf(__('Form #%d (deleted)', 'popup-by-supsystic'), (int) $cesSrc['form_id'])); ?></span>
              <?php } else { ?>—<?php } ?>
            </td>
          <?php } elseif ($key == 'attribution_method') { ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo esc_html($attributionMethods[$row[$key]] ?? $row[$key]); ?></td>
          <?php } elseif ($key == 'status') { ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo esc_html($conversionStatus[$row[$key]] ?? $row[$key]); ?></td>
          <?php } elseif ($key == 'value') { ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo esc_html(number_format_i18n((float) $row[$key], 2)); ?></td>
          <?php } elseif ($key == 'external_id') {
            // a WooCommerce order: its admin page, in a new tab ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo CesRepLinksPpsgen::orderId((string) ($row['source'] ?? ''), (string) ($row[$key] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
          <?php } elseif ($key == 'product_name') {
            // WooCommerce products: their pages on the site, in a new tab ?>
            <td data-key="<?php ppsgen_esc_attr($key); ?>"><?php echo CesRepLinksPpsgen::products((string) ($row['source'] ?? ''), (string) ($row['external_id'] ?? ''), (string) ($row['product_id'] ?? ''), (string) ($row[$key] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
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

</form>
