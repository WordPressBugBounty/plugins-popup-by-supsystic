<?php
if (!defined('ABSPATH')) {
  exit();
}
// Form list (CES 2.3.0): KPI, search, segments, sort, list / grid; each row = live picture, name + kind, the popups it
// is placed in, Live switch, submissions of the last 7 days. Row actions keep their classes (backend.list.js).
$component = $this->component;
$cards = $this->cards ?? [];
$kpi = $this->kpi ?? ['total' => 0, 'live' => 0, 'subs' => 0, 'subsPrev' => 0, 'contacts' => 0, 'best' => null];
$total = $this->total;
$page = $this->page;
$per_page = $this->per_page;
$order_by = $this->order_by;
$order_dir = $this->order_dir;
$totalPages = ceil($total / $per_page);
$delta = static function (int $now, int $prev): string {
  if ($prev <= 0) {
    return $now > 0 ? '<span class="cesKpiUp">' . esc_html__('new', 'popup-by-supsystic') . '</span>' : '';
  }
  $d = (int) round(($now - $prev) / $prev * 100);
  return '<span class="' . ($d >= 0 ? 'cesKpiUp' : 'cesKpiDown') . '">' . ($d >= 0 ? '▲ ' : '▼ ') . esc_html(abs($d)) . '%</span>';
};
$inPopupCount = count(array_filter($cards, static function ($c) {
  return !empty($c['popups']);
}));
?>
<div class="cesList cesListForms">

<div class="cesListHead">
  <h2 class="cesListTitle"><?php esc_html_e('Forms', 'popup-by-supsystic'); ?></h2>
  <div class="cesListHeadActions">
    <a class="ppsgenTableListBtn ppsgenTableListAddObj cesListNew" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=template_add&template_type=form')); ?>"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e('New form', 'popup-by-supsystic'); ?></a>
  </div>
</div>

<?php if (!empty($this->cfImportBanner)) {
  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in tpl/banner.php of form/submodules/cf_import
  echo $this->cfImportBanner;
} ?>

<?php
// CES 2.3.0: a moment of value (Free; one per screen, at most once per 14 days)
require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/pro_offer.php';
echo CesProOfferPpsgen::momentHtml('forms'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in momentHtml
?>
<div class="cesKpis">
  <div class="cesKpi">
    <div class="cesKpiLabel"><?php esc_html_e('Live now', 'popup-by-supsystic'); ?></div>
    <div class="cesKpiValue">
      <?php
      /* translators: 1: live forms, 2: all forms */
      echo esc_html(sprintf(__('%1$d of %2$d', 'popup-by-supsystic'), $kpi['live'], $kpi['total']));
      ?>
    </div>
  </div>
  <div class="cesKpi">
    <div class="cesKpiLabel"><?php esc_html_e('Submissions · 7 days', 'popup-by-supsystic'); ?></div>
    <div class="cesKpiValue"><?php echo esc_html($kpi['subs']); ?></div>
    <div class="cesKpiNote"><?php echo $delta((int) $kpi['subs'], (int) $kpi['subsPrev']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $delta ?></div>
  </div>
  <div class="cesKpi">
    <div class="cesKpiLabel"><?php esc_html_e('Contacts · 7 days', 'popup-by-supsystic'); ?></div>
    <div class="cesKpiValue"><?php echo esc_html($kpi['contacts']); ?></div>
  </div>
  <div class="cesKpi">
    <div class="cesKpiLabel"><?php esc_html_e('Best form', 'popup-by-supsystic'); ?></div>
    <?php if (!empty($kpi['best'])) { ?>
    <div class="cesKpiValue cesKpiValueText"><?php echo esc_html($kpi['best']['name']); ?> — <?php echo esc_html($kpi['best']['rate']); ?>%</div>
    <?php } else { ?>
    <div class="cesKpiValue cesKpiValueText cesKpiMuted"><?php esc_html_e('Not enough views yet', 'popup-by-supsystic'); ?></div>
    <?php } ?>
  </div>
</div>

<form method="POST" class="cesListForm">
  <input type="hidden" name="order_by" value="<?php echo esc_attr($order_by); ?>">
  <input type="hidden" name="order_dir" value="<?php echo esc_attr($order_dir); ?>">

  <div class="cesListBar">
    <label class="cesListSearch">
      <span class="dashicons dashicons-search" aria-hidden="true"></span>
      <input type="search" class="cesListSearchInput" placeholder="<?php esc_attr_e('Search forms', 'popup-by-supsystic'); ?>" aria-label="<?php esc_attr_e('Search forms', 'popup-by-supsystic'); ?>">
    </label>
    <div class="cesSegments" role="tablist">
      <button type="button" class="cesSegment cesOn" data-seg="all"><?php esc_html_e('All', 'popup-by-supsystic'); ?> <b><?php echo esc_html($kpi['total']); ?></b></button>
      <button type="button" class="cesSegment" data-seg="live"><?php esc_html_e('Live', 'popup-by-supsystic'); ?> <b><?php echo esc_html($kpi['live']); ?></b></button>
      <button type="button" class="cesSegment" data-seg="off"><?php esc_html_e('Off', 'popup-by-supsystic'); ?> <b><?php echo esc_html($kpi['total'] - $kpi['live']); ?></b></button>
      <?php if ($inPopupCount) { ?>
      <button type="button" class="cesSegment" data-seg="inpopup"><?php esc_html_e('In popups', 'popup-by-supsystic'); ?> <b><?php echo esc_html($inPopupCount); ?></b></button>
      <?php } ?>
    </div>
    <div class="cesListBarRight">
      <?php ppsgen_list_sort_select('forms', [
        'edited' => __('Sort: last edited', 'popup-by-supsystic'),
        'name' => __('Sort: name', 'popup-by-supsystic'),
        'views' => __('Sort: submissions', 'popup-by-supsystic'),
        'rate' => __('Sort: conversion', 'popup-by-supsystic'),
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

  <?php if (!$cards) { ?>
  <div class="cesListEmpty">
    <p><?php esc_html_e('No forms yet.', 'popup-by-supsystic'); ?></p>
    <a class="ppsgenTableListBtn" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=template_add&template_type=form')); ?>"><?php esc_html_e('Create your first form', 'popup-by-supsystic'); ?></a>
  </div>
  <?php } else { ?>
  <table class="cesListTable ppsgenTableList ppsgenModuleFormTableList" data-view="list" data-mod="form" data-toggle="setFormActive">
    <thead>
      <tr>
        <th class="cesColCheck"><input type="checkbox" class="ppsgenTableListSelectAllCheckbox" aria-label="<?php esc_attr_e('Select all', 'popup-by-supsystic'); ?>"></th>
        <th class="cesColThumb"><?php esc_html_e('Preview', 'popup-by-supsystic'); ?></th>
        <th class="cesColName"><?php esc_html_e('Name', 'popup-by-supsystic'); ?></th>
        <th class="cesColRules"><?php esc_html_e('Where it is', 'popup-by-supsystic'); ?></th>
        <th class="cesColStatus"><?php esc_html_e('Status', 'popup-by-supsystic'); ?></th>
        <th class="cesColStats"><?php esc_html_e('Last 7 days', 'popup-by-supsystic'); ?></th>
        <th class="cesColActions"></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($cards as $c) {
        $edit = admin_url('admin.php?page=ppsgen&tab=form_edit&id=' . (int) $c['id']);
        ?>
      <tr class="cesRow<?php echo $c['active'] ? '' : ' cesRowOff'; ?>" data-id="<?php echo esc_attr($c['id']); ?>" data-name="<?php echo esc_attr(strtolower($c['name'])); ?>" data-live="<?php echo $c['active'] ? '1' : '0'; ?>" data-seg="<?php echo $c['popups'] ? 'inpopup' : ''; ?>" data-edited="<?php echo esc_attr($c['editedTs']); ?>" data-views="<?php echo esc_attr($c['subs7']); ?>" data-rate="<?php echo esc_attr($c['rate']); ?>">
        <td class="cesColCheck"><input data-obj="<?php echo esc_attr($c['id']); ?>" type="checkbox" class="ppsgenTableListSelectCheckbox" aria-label="<?php esc_attr_e('Select', 'popup-by-supsystic'); ?>"></td>
        <td class="cesColThumb">
          <a class="cesThumb cesThumb-form" href="<?php echo esc_url($edit); ?>" aria-label="<?php echo esc_attr($c['name']); ?>">
            <?php if (!empty($c['picture'])) { ?>
            <img class="cesThumbPic" src="<?php echo esc_url($c['picture']); ?>" alt="" loading="lazy">
            <?php } else { ?>
            <span class="cesThumbForm"><i></i><i></i><i></i><b></b></span>
            <?php } ?>
            <span class="cesThumbLive" data-src="<?php echo esc_url($c['live']); ?>"></span>
          </a>
        </td>
        <td class="cesColName">
          <a class="cesRowName" href="<?php echo esc_url($edit); ?>"><?php echo esc_html($c['name'] !== '' ? $c['name'] : '#' . $c['id']); ?></a>
          <div class="cesChips"><span class="cesChip cesChipKind"><?php echo esc_html($c['typeLabel']); ?></span><span class="cesChip cesChipId">#<?php echo esc_html($c['id']); ?></span></div>
        </td>
        <td class="cesColRules">
          <div class="cesBadges">
            <?php if ($c['popups']) {
              $n = 0;
              foreach ($c['popups'] as $pid => $pname) {
                if (++$n > 2) {
                  break;
                } ?>
            <a class="cesBadge" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=popup_edit&id=' . (int) $pid)); ?>" title="<?php esc_attr_e('Open the popup', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-testimonial"></span><?php echo esc_html(wp_trim_words($pname !== '' ? $pname : '#' . $pid, 4, '…')); ?></a>
            <?php }
              if (count($c['popups']) > 2) { ?>
            <span class="cesBadge">+<?php echo esc_html(count($c['popups']) - 2); ?></span>
            <?php }
            } ?>
            <span class="cesBadge" title="<?php esc_attr_e('Put it anywhere with its shortcode', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-shortcode"></span>[supsystic-ces-form id="<?php echo esc_html($c['id']); ?>"]</span>
          </div>
        </td>
        <td class="cesColStatus">
          <label class="cesLive" title="<?php esc_attr_e('This form takes submissions on the site', 'popup-by-supsystic'); ?>">
            <input type="checkbox" class="cesLiveInput" data-obj="<?php echo esc_attr($c['id']); ?>"<?php checked($c['active']); ?>>
            <i></i><span class="cesLiveText" data-on="<?php esc_attr_e('Live', 'popup-by-supsystic'); ?>" data-off="<?php esc_attr_e('Off', 'popup-by-supsystic'); ?>"><?php echo $c['active'] ? esc_html__('Live', 'popup-by-supsystic') : esc_html__('Off', 'popup-by-supsystic'); ?></span>
          </label>
          <div class="cesRowSub"><?php echo esc_html($c['edited']); ?></div>
        </td>
        <td class="cesColStats">
          <?php if ($c['subs7'] > 0) { ?>
          <span class="cesSparkWrap"><?php echo PopupListCardsPpsgen::spark($c['spark']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- numbers only, escaped in spark() ?></span>
          <?php } else { ?>
          <span class="cesSparkWrap cesSparkEmpty"></span>
          <?php } ?>
          <div class="cesRowSub">
            <?php
            /* translators: %d: number of submissions */
            echo esc_html(sprintf(_n('%d submission', '%d submissions', (int) $c['subs7'], 'popup-by-supsystic'), (int) $c['subs7']));
            ?>
            <?php if ($c['views'] > 0) { ?>
            · <b><?php echo esc_html($c['rate']); ?>%</b> <?php esc_html_e('conv.', 'popup-by-supsystic'); ?>
            <?php } ?>
          </div>
        </td>
        <td class="cesColActions" data-obj="<?php echo esc_attr($c['id']); ?>">
          <a href="<?php echo esc_url($edit); ?>" class="cesAct cesActMain" title="<?php esc_attr_e('Edit', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-edit"></span></a>
          <a class="cesAct ppsgenTableListCopyObj" href="#" title="<?php esc_attr_e('Duplicate', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-admin-page"></span></a>
          <a class="cesAct ppsgenTableListDeleteObj ppsgenTableListDeleteObjForm" href="#" title="<?php esc_attr_e('Delete', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-trash"></span></a>
        </td>
      </tr>
      <?php } ?>
    </tbody>
  </table>
  <div class="cesListNone" hidden><?php esc_html_e('No forms match. Try another word or segment.', 'popup-by-supsystic'); ?></div>
  <?php } ?>

  <?php if ($totalPages > 1) {
    $component->echoEscapedHtml($component->getAdminPager(['page' => $page, 'total' => $total, 'per_page' => $per_page]));
  } ?>
</form>
</div>
