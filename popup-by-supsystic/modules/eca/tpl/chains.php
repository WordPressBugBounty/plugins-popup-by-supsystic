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
$isNewsletterList = ($this->listType ?? 'automation') === 'newsletter';
$automationLimit = (array) ($this->automationLimit ?? []);
$newsletterStatusLabels = [
  'draft' => __('Draft', 'popup-by-supsystic'),
  'scheduled' => __('Scheduled', 'popup-by-supsystic'),
  'preparing' => __('Preparing', 'popup-by-supsystic'),
  'sending' => __('Sending', 'popup-by-supsystic'),
  'sent' => __('Sent', 'popup-by-supsystic'),
];
$dateFormat = get_option('date_format') . ' ' . get_option('time_format');

// CES 2.3.0 list (newsletters and automations): rows as cards, numbers on top, search + status segments
global $wpdb;
$cesIds = array_values(array_filter(array_map(static function ($r) {
  return (int) ($r['id'] ?? 0);
}, (array) $rows)));
$cesSteps = [];
if ($cesIds) {
  foreach ((array) $wpdb->get_results('SELECT chain_id, COUNT(*) AS n FROM ' . $wpdb->prefix . 'ppsgen_eca_chain_step WHERE chain_id IN (' . implode(',', $cesIds) . ') GROUP BY chain_id', ARRAY_A) as $s) {
    $cesSteps[(int) $s['chain_id']] = (int) $s['n'];
  }
}
$cesK = ['total' => 0, 'seg' => [], 'sent30' => 0, 'sentNl' => 0, 'open' => [], 'click' => [], 'running' => 0, 'people' => 0, 'finished' => 0, 'letters' => 0];
$cesMonthAgo = time() - 30 * DAY_IN_SECONDS;
foreach ((array) $rows as $r) {
  $cesK['total']++;
  $st = is_array($r['stats'] ?? null) ? $r['stats'] : [];
  if ($isNewsletterList && !empty($r['newsletter'])) {
    $state = $r['newsletter']['state'];
    $s = (string) $state['status'];
    $cesK['seg'][$s] = ($cesK['seg'][$s] ?? 0) + 1;
    if (in_array($s, ['sending', 'sent'], true)) {
      $cesK['open'][] = (float) $state['opened_rate'];
      $cesK['click'][] = (float) $state['clicked_rate'];
      if ((int) $state['sent_at'] >= $cesMonthAgo || $s === 'sending') {
        $cesK['sent30'] += (int) $state['recipients'];
        $cesK['sentNl']++;
      }
    }
  } else {
    $cesK['running'] += !empty($r['active']) ? 1 : 0;
    $cesK['people'] += (int) ($st['processing'] ?? 0);
    $cesK['finished'] += (int) ($st['finished'] ?? 0);
    $cesK['letters'] += (int) ($st['total_letters'] ?? 0);
  }
}
$cesAvg = static function (array $a) {
  return $a ? round(array_sum($a) / count($a), 1) : null;
};
$cesNum = static function ($n) {
  return number_format_i18n((float) $n);
};
$cesTones = ['#6366f1', '#e11d48', '#059669', '#f59e0b', '#0ea5e9', '#8b5cf6'];
$cesStatusIcon = ['draft' => 'edit', 'scheduled' => 'calendar-alt', 'preparing' => 'update', 'sending' => 'update', 'sent' => 'yes'];
?>
<div class="cesList cesChainList">
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <?php if ($isNewsletterList) { ?>
      <span class="dashicons dashicons-email-alt"></span> <?php esc_html_e('Newsletters', 'popup-by-supsystic'); ?>
    <?php } else { ?>
      <span class="dashicons dashicons-admin-links"></span> <?php esc_html_e('Automations', 'popup-by-supsystic'); ?>
    <?php } ?>
    <span class="cesCount"><?php echo esc_html($cesNum($total)); ?></span>
  </h2>
  <div class="cesCtActions">
    <?php if ($isNewsletterList) { ?>
      <a class="ppsgenSaveBtn cesSecBtn" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=eca_templates')); ?>"><span class="dashicons dashicons-layout"></span><?php esc_html_e('Email templates', 'popup-by-supsystic'); ?></a>
      <a class="ppsgenSaveBtn ppsgenTableListAddObj" href="#" data-create-action="createNewsletter" data-prompt="<?php esc_attr_e('Name your newsletter, for example "October update":', 'popup-by-supsystic'); ?>" data-default-name="<?php esc_attr_e('New newsletter', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e('New newsletter', 'popup-by-supsystic'); ?></a>
    <?php } else { ?>
      <a class="ppsgenSaveBtn cesSecBtn" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=eca_flows')); ?>"><span class="dashicons dashicons-groups"></span><?php esc_html_e('People in automations', 'popup-by-supsystic'); ?></a>
      <a class="ppsgenSaveBtn ppsgenTableListAddObj" href="#"><span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e('New automation', 'popup-by-supsystic'); ?></a>
    <?php } ?>
  </div>
</div>
<?php if ($isNewsletterList) { ?>
  <p class="ppsgenPageSub cesChainSub"><?php esc_html_e('One-off emails to a list or tag — they are not counted as automations.', 'popup-by-supsystic'); ?></p>
  <?php
  // CES 2.3.0: a moment of value after a newsletter that did well (Free; at most once per 14 days)
  require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/pro_offer.php';
  echo CesProOfferPpsgen::momentHtml('newsletters'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in momentHtml
  ?>
<?php } else {
  // CES 2.3.0: a moment of value on Automations (a WooCommerce store; Free; at most once per 14 days)
  require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/pro_offer.php';
  echo CesProOfferPpsgen::momentHtml('automations'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in momentHtml
} ?>
<?php if (!$isNewsletterList && !empty($automationLimit['applies'])) { ?>
  <p class="ppsgenPageSub cesChainSub"><?php echo esc_html(sprintf(ppsgen_automation_limit_text('badge'), min(1, (int) $automationLimit['running']))); ?>
    <?php if ((int) $automationLimit['total'] > 1) { ?> · <?php esc_html_e('Switch one off to run another.', 'popup-by-supsystic'); ?> <a href="<?php echo esc_url(ppsgen_automation_limit_url()); ?>"<?php echo ppsgen_automation_limit_pro() !== '' ? ' data-ces-pro="' . esc_attr(ppsgen_automation_limit_pro()) . '"' : ''; ?>><?php echo esc_html(ppsgen_automation_limit_text('more_link')); ?></a><?php } ?>
  </p>
<?php } ?>

<div class="cesKpis">
  <?php if ($isNewsletterList) { ?>
    <div class="cesKpi"><div class="cesKpiLabel"><?php esc_html_e('Sent · 30 days', 'popup-by-supsystic'); ?></div><div class="cesKpiValue"><?php echo esc_html($cesNum($cesK['sent30'])); ?></div><div class="cesKpiNote cesKpiMuted"><?php echo esc_html(sprintf(_n('%s newsletter', '%s newsletters', $cesK['sentNl'], 'popup-by-supsystic'), $cesNum($cesK['sentNl']))); ?></div></div>
    <div class="cesKpi"><div class="cesKpiLabel"><?php esc_html_e('Average open rate', 'popup-by-supsystic'); ?></div><div class="cesKpiValue"><?php echo $cesAvg($cesK['open']) === null ? '—' : esc_html($cesAvg($cesK['open']) . '%'); ?></div></div>
    <div class="cesKpi"><div class="cesKpiLabel"><?php esc_html_e('Average click rate', 'popup-by-supsystic'); ?></div><div class="cesKpiValue"><?php echo $cesAvg($cesK['click']) === null ? '—' : esc_html($cesAvg($cesK['click']) . '%'); ?></div></div>
    <div class="cesKpi"><div class="cesKpiLabel"><?php esc_html_e('Drafts and scheduled', 'popup-by-supsystic'); ?></div><div class="cesKpiValue"><?php echo esc_html($cesNum(($cesK['seg']['draft'] ?? 0) + ($cesK['seg']['scheduled'] ?? 0))); ?></div></div>
  <?php } else { ?>
    <div class="cesKpi"><div class="cesKpiLabel"><?php esc_html_e('Running', 'popup-by-supsystic'); ?></div><div class="cesKpiValue"><?php echo esc_html(sprintf(__('%1$s of %2$s', 'popup-by-supsystic'), $cesNum($cesK['running']), $cesNum($cesK['total']))); ?></div></div>
    <div class="cesKpi"><div class="cesKpiLabel"><?php esc_html_e('People in them now', 'popup-by-supsystic'); ?></div><div class="cesKpiValue"><?php echo esc_html($cesNum($cesK['people'])); ?></div></div>
    <div class="cesKpi"><div class="cesKpiLabel"><?php esc_html_e('Finished', 'popup-by-supsystic'); ?></div><div class="cesKpiValue"><?php echo esc_html($cesNum($cesK['finished'])); ?></div></div>
    <div class="cesKpi"><div class="cesKpiLabel"><?php esc_html_e('Emails sent', 'popup-by-supsystic'); ?></div><div class="cesKpiValue"><?php echo esc_html($cesNum($cesK['letters'])); ?></div></div>
  <?php } ?>
</div>

<form method="POST" class="cesListForm">
  <input type="hidden" name="order_by" value="<?php echo esc_attr($order_by); ?>">
  <input type="hidden" name="order_dir" value="<?php echo esc_attr($order_dir); ?>">

  <div class="cesListBar">
    <label class="cesListSearch">
      <span class="dashicons dashicons-search" aria-hidden="true"></span>
      <input type="search" class="cesListSearchInput" placeholder="<?php echo $isNewsletterList ? esc_attr__('Search newsletters', 'popup-by-supsystic') : esc_attr__('Search automations', 'popup-by-supsystic'); ?>">
    </label>
    <div class="cesSegments" role="tablist">
      <button type="button" class="cesSegment cesOn" data-seg="all"><?php esc_html_e('All', 'popup-by-supsystic'); ?> <b><?php echo esc_html($cesK['total']); ?></b></button>
      <?php if ($isNewsletterList) { ?>
        <?php foreach ($newsletterStatusLabels as $sk => $sl) {
          if ($sk === 'preparing' || empty($cesK['seg'][$sk])) {
            continue;
          } ?>
          <button type="button" class="cesSegment" data-seg="<?php echo esc_attr($sk); ?>"><?php echo esc_html($sl); ?> <b><?php echo esc_html($cesK['seg'][$sk]); ?></b></button>
        <?php } ?>
      <?php } else { ?>
        <button type="button" class="cesSegment" data-seg="live"><?php esc_html_e('Running', 'popup-by-supsystic'); ?> <b><?php echo esc_html($cesK['running']); ?></b></button>
        <button type="button" class="cesSegment" data-seg="off"><?php esc_html_e('Off', 'popup-by-supsystic'); ?> <b><?php echo esc_html($cesK['total'] - $cesK['running']); ?></b></button>
      <?php } ?>
    </div>
    <div class="cesListBarRight">
      <?php
      // B232: the choice is remembered per user; automations: off ones always go last (ppsgen.backend.lists.js)
      ppsgen_list_sort_select($isNewsletterList ? 'newsletters' : 'automations', $isNewsletterList ? [
        'edited' => __('Sort: last edited', 'popup-by-supsystic'),
        'name' => __('Sort: name', 'popup-by-supsystic'),
        'rate' => __('Sort: open rate', 'popup-by-supsystic'),
      ] : [
        'edited' => __('Sort: last edited', 'popup-by-supsystic'),
        'created' => __('Sort: newest', 'popup-by-supsystic'),
        'name' => __('Sort: name A–Z', 'popup-by-supsystic'),
        'people' => __('Sort: most people', 'popup-by-supsystic'),
      ]);
      ?>
    </div>
  </div>

  <div class="cesBulk" hidden>
    <span class="cesBulkCount"></span>
    <a class="ppsgenTableListBtn ppsgenTableListDeleteSelectedObj cesBulkDelete" href="#"><span class="dashicons dashicons-trash"></span> <?php esc_html_e('Delete selected', 'popup-by-supsystic'); ?></a>
  </div>

  <?php if (!$rows) { ?>
  <div class="cesListEmpty">
    <p><?php echo $isNewsletterList ? esc_html__('No newsletters yet.', 'popup-by-supsystic') : esc_html__('No automations yet.', 'popup-by-supsystic'); ?></p>
  </div>
  <?php } else { ?>
  <table class="cesListTable ppsgenTableList ppsgenModulechainTableList cesChainTable" data-view="list" data-mod="eca"<?php echo $isNewsletterList ? '' : ' data-toggle="setChainActive" data-off-last="1"'; ?>>
    <thead>
      <tr>
        <th class="cesColCheck"><input type="checkbox" class="ppsgenTableListSelectAllCheckbox" aria-label="<?php esc_attr_e('Select all', 'popup-by-supsystic'); ?>"></th>
        <th class="cesColThumb"><?php esc_html_e('Preview', 'popup-by-supsystic'); ?></th>
        <th class="cesColName"><?php esc_html_e('Name', 'popup-by-supsystic'); ?></th>
        <th class="cesColStatus"><?php esc_html_e('Status', 'popup-by-supsystic'); ?></th>
        <th class="cesColStats"><?php echo $isNewsletterList ? esc_html__('Opened · clicked', 'popup-by-supsystic') : esc_html__('People and emails', 'popup-by-supsystic'); ?></th>
        <th class="cesColWhen"><?php echo $isNewsletterList ? esc_html__('When', 'popup-by-supsystic') : esc_html__('Edited', 'popup-by-supsystic'); ?></th>
        <th class="cesColActions"></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $row) {
        $id = (int) $row['id'];
        $edit = admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . $id);
        $st = is_array($row['stats'] ?? null) ? $row['stats'] : [];
        $tone = $cesTones[$id % count($cesTones)];
        $edited = strtotime((string) ($row['updated_at'] ?? $row['created_at'] ?? '')) ?: 0;
        $created = strtotime((string) ($row['created_at'] ?? '')) ?: 0;
        // B232 "Most people": everyone who ever entered the automation
        $people = (int) ($st['total'] ?? 0);
        if ($isNewsletterList && !empty($row['newsletter'])) {
          $nl = $row['newsletter'];
          $state = $nl['state'];
          $status = (string) $state['status'];
          $sentNow = in_array($status, ['preparing', 'sending', 'sent'], true);
          $seg = $status === 'preparing' ? 'sending' : $status;
          $rate = (float) $state['opened_rate'];
          $live = $sentNow;
        } else {
          $status = !empty($row['active']) ? 'on' : 'off';
          $held = in_array($id, $automationLimit['held_ids'] ?? [], true);
          $seg = $status;
          $rate = (int) ($st['processing'] ?? 0);
          $live = !empty($row['active']);
        }
        ?>
      <tr class="cesRow<?php echo $live || $isNewsletterList ? '' : ' cesRowOff'; ?>" data-id="<?php echo esc_attr((string) $id); ?>" data-name="<?php echo esc_attr(strtolower((string) ($row['name'] ?? ''))); ?>" data-live="<?php echo $live ? '1' : '0'; ?>" data-seg="<?php echo esc_attr($seg); ?>" data-edited="<?php echo esc_attr((string) $edited); ?>" data-created="<?php echo esc_attr((string) $created); ?>" data-people="<?php echo esc_attr((string) $people); ?>" data-rate="<?php echo esc_attr((string) $rate); ?>">
        <td class="cesColCheck"><input data-obj="<?php echo esc_attr((string) $id); ?>" type="checkbox" class="ppsgenTableListSelectCheckbox" aria-label="<?php esc_attr_e('Select', 'popup-by-supsystic'); ?>"></td>
        <td class="cesColThumb">
          <a class="cesMailThumb<?php echo $isNewsletterList ? '' : ' cesFlowThumb'; ?>" href="<?php echo esc_url($edit); ?>" style="--t-acc:<?php echo esc_attr($tone); ?>">
            <?php if ($isNewsletterList) { ?>
              <b></b><i></i><i></i><i class="cesMailBtn"></i>
              <?php
              // the newsletter's own email over the drawn one (popup/module.php renderThumbPage, kind newsletter), loaded
              // when the row comes into view (ppsgen.backend.lists.js); its last change in the address: a new picture after
              // each save
              $cesThumbNonce = $cesThumbNonce ?? wp_create_nonce('ppsgen_thumb');
              ?>
              <span class="cesThumbLive" data-src="<?php echo esc_url(add_query_arg(['ppsgen_thumb' => $id, 'ppsgen_thumb_kind' => 'newsletter', 'ppsgen_tn' => $cesThumbNonce, 'v' => $edited], home_url('/'))); ?>"></span>
            <?php } else { ?>
              <?php $n = (int) ($cesSteps[$id] ?? 0); ?>
              <span class="dashicons dashicons-controls-play"></span>
              <?php if (!$n) { ?>
                <i></i><em><?php esc_html_e('Add first step', 'popup-by-supsystic'); ?></em>
              <?php } else {
                for ($k = 0; $k < min($n, 3); $k++) { ?><i></i><span class="dashicons dashicons-email-alt"></span><?php }
                if ($n > 3) { ?><em>+<?php echo esc_html((string) ($n - 3)); ?></em><?php }
              } ?>
            <?php } ?>
          </a>
        </td>
        <td class="cesColName">
          <a class="cesRowName" href="<?php echo esc_url($edit); ?>"><?php echo esc_html((string) ($row['name'] ?? '') !== '' ? (string) $row['name'] : '#' . $id); ?></a>
          <div class="cesChips">
            <?php if ($isNewsletterList && !empty($row['newsletter'])) { ?>
              <span class="cesChip"><?php echo esc_html((string) $nl['label']); ?></span>
              <span class="cesChip"><?php echo esc_html(sprintf(_n('%s recipient', '%s recipients', $sentNow ? (int) $state['recipients'] : (int) $nl['audience'], 'popup-by-supsystic'), $cesNum($sentNow ? (int) $state['recipients'] : (int) $nl['audience']))); ?></span>
            <?php } else { ?>
              <span class="cesChip"><?php echo esc_html(sprintf(_n('%s step', '%s steps', $cesSteps[$id] ?? 0, 'popup-by-supsystic'), $cesNum($cesSteps[$id] ?? 0))); ?></span>
            <?php } ?>
            <span class="cesChip cesChipId">#<?php echo esc_html((string) $id); ?></span>
          </div>
        </td>
        <td class="cesColStatus">
          <?php if ($isNewsletterList) { ?>
            <span class="cesStat cesStat-<?php echo esc_attr($status); ?>"><span class="dashicons dashicons-<?php echo esc_attr($cesStatusIcon[$status] ?? 'marker'); ?>"></span><?php echo esc_html($newsletterStatusLabels[$status] ?? $status); ?></span>
          <?php } else { ?>
            <label class="cesLive" title="<?php esc_attr_e('Run this automation', 'popup-by-supsystic'); ?>">
              <input type="checkbox" class="cesLiveInput" data-obj="<?php echo esc_attr((string) $id); ?>"<?php checked(!empty($row['active'])); ?>>
              <i></i><span class="cesLiveText" data-on="<?php esc_attr_e('Running', 'popup-by-supsystic'); ?>" data-off="<?php esc_attr_e('Off', 'popup-by-supsystic'); ?>"><?php echo !empty($row['active']) ? esc_html__('Running', 'popup-by-supsystic') : esc_html__('Off', 'popup-by-supsystic'); ?></span>
            </label>
            <?php if (!empty($held)) { ?>
              <div class="cesRowSub cesHeld" title="<?php echo esc_attr(sprintf(ppsgen_automation_limit_text('held_title'), $automationLimit['running_name'])); ?>"><?php echo esc_html(ppsgen_automation_limit_text('held_label')); ?></div>
            <?php } ?>
          <?php } ?>
        </td>
        <td class="cesColStats">
          <?php if ($isNewsletterList) { ?>
            <?php if ($sentNow) {
              // B220: sent, opened, clicked, unsubscribed in one compact row (the same counters as the step cards)
              require_once PPSGEN_PLUGIN_DIR . 'modules/eca/ministats.php';
              echo CesMiniStatsPpsgen::forChainEmails($st); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside
            } else { ?>
              <span class="cesRowSub"><?php echo esc_html(sprintf(_n('%s contact will get it', '%s contacts will get it', (int) $nl['audience'], 'popup-by-supsystic'), $cesNum((int) $nl['audience']))); ?></span>
            <?php } ?>
          <?php } else { ?>
            <?php
            // B220: people (in it now, finished, exited) and emails (sent, opened, clicked, unsubscribed), the same
            // counters as the step cards
            require_once PPSGEN_PLUGIN_DIR . 'modules/eca/ministats.php';
            echo CesMiniStatsPpsgen::forChainPeople($st) . CesMiniStatsPpsgen::forChainEmails($st); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside
            ?>
          <?php } ?>
        </td>
        <td class="cesColWhen">
          <span class="cesRowSub">
          <?php if ($isNewsletterList && $sentNow && !empty($state['sent_at'])) { ?>
            <?php echo esc_html(sprintf(__('Sent %s', 'popup-by-supsystic'), date_i18n($dateFormat, (int) $state['sent_at']))); ?>
          <?php } elseif ($isNewsletterList && $status === 'scheduled') { ?>
            <?php echo esc_html(date_i18n($dateFormat, (int) $state['send_at'])); ?>
          <?php } else { ?>
            <?php echo $edited ? esc_html(sprintf(__('edited %s ago', 'popup-by-supsystic'), human_time_diff($edited, current_time('timestamp')))) : ''; ?>
          <?php } ?>
          </span>
        </td>
        <td class="cesColActions" data-obj="<?php echo esc_attr((string) $id); ?>">
          <a href="<?php echo esc_url($edit); ?>" class="cesAct cesActMain" title="<?php esc_attr_e('Edit', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-edit"></span></a>
          <a class="cesAct ppsgenTableListCopyObj ppsgenTableListCopyObjChain" href="#" title="<?php esc_attr_e('Duplicate', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-admin-page"></span></a>
          <a class="cesAct ppsgenTableListDeleteObj ppsgenTableListDeleteObjChain" href="#" title="<?php esc_attr_e('Delete', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-trash"></span></a>
        </td>
      </tr>
      <?php } ?>
    </tbody>
  </table>
  <div class="cesListNone" hidden><?php esc_html_e('Nothing matches. Try another word or status.', 'popup-by-supsystic'); ?></div>
  <?php } ?>

  <div class="cesCtFoot">
    <?php $component->echoEscapedHtml($component->getAdminPager(['page' => $page, 'total' => $total, 'per_page' => $per_page])); ?>
  </div>
</form>
</div>
