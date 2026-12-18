<?php
if (!defined('ABSPATH')) {
  exit();
}
// Popup list (CES 2.3.0): KPI, search, segments, sort, list / grid; each row = picture, name + kind, When & where
// badges, Live switch, last 7 days. The row actions keep their classes (backend.list.js: duplicate, delete, select).
$component = $this->component;
$cards = $this->cards ?? [];
$kpi = $this->kpi ?? ['total' => 0, 'live' => 0, 'classic' => 0, 'views' => 0, 'viewsPrev' => 0, 'conv' => 0, 'convPrev' => 0, 'best' => null];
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
$num = static function (int $n): string {
  return $n >= 10000 ? round($n / 1000) . 'k' : ($n >= 1000 ? round($n / 1000, 1) . 'k' : (string) $n);
};
$off = $kpi['total'] - $kpi['live'];
?>
<div class="cesList cesListPopups">

<div class="cesListHead">
  <h2 class="cesListTitle"><?php esc_html_e('Popups', 'popup-by-supsystic'); ?></h2>
  <div class="cesListHeadActions">
    <a class="ppsgenTableListBtn ppsgenTableListAddObj cesListNew" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=template_add&template_type=popup')); ?>"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e('New popup', 'popup-by-supsystic'); ?></a>
  </div>
</div>

<?php if (!empty($this->classicImportBanner)) {
  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in core/ClassicMoveBanner.php html()
  echo $this->classicImportBanner;
} ?>

<?php
// CES 2.3.0: a moment of value (Free; one per screen, at most once per 14 days)
require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/pro_offer.php';
echo CesProOfferPpsgen::momentHtml('popups'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in momentHtml
?>
<div class="cesKpis">
  <div class="cesKpi">
    <div class="cesKpiLabel"><?php esc_html_e('Live now', 'popup-by-supsystic'); ?></div>
    <div class="cesKpiValue">
      <?php
      /* translators: 1: live popups, 2: all popups */
      echo esc_html(sprintf(__('%1$d of %2$d', 'popup-by-supsystic'), $kpi['live'], $kpi['total']));
      ?>
    </div>
  </div>
  <div class="cesKpi">
    <div class="cesKpiLabel"><?php esc_html_e('Views · 7 days', 'popup-by-supsystic'); ?></div>
    <div class="cesKpiValue"><?php echo esc_html($num((int) $kpi['views'])); ?></div>
    <div class="cesKpiNote"><?php echo $delta((int) $kpi['views'], (int) $kpi['viewsPrev']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $delta ?></div>
  </div>
  <div class="cesKpi">
    <div class="cesKpiLabel"><?php esc_html_e('Conversions · 7 days', 'popup-by-supsystic'); ?></div>
    <div class="cesKpiValue"><?php echo esc_html($num((int) $kpi['conv'])); ?></div>
    <div class="cesKpiNote"><?php echo $delta((int) $kpi['conv'], (int) $kpi['convPrev']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $delta ?></div>
  </div>
  <div class="cesKpi">
    <div class="cesKpiLabel"><?php esc_html_e('Best popup', 'popup-by-supsystic'); ?></div>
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
      <input type="search" class="cesListSearchInput" placeholder="<?php esc_attr_e('Search popups', 'popup-by-supsystic'); ?>" aria-label="<?php esc_attr_e('Search popups', 'popup-by-supsystic'); ?>">
    </label>
    <div class="cesSegments" role="tablist">
      <button type="button" class="cesSegment cesOn" data-seg="all"><?php esc_html_e('All', 'popup-by-supsystic'); ?> <b><?php echo esc_html($kpi['total']); ?></b></button>
      <button type="button" class="cesSegment" data-seg="live"><?php esc_html_e('Live', 'popup-by-supsystic'); ?> <b><?php echo esc_html($kpi['live']); ?></b></button>
      <button type="button" class="cesSegment" data-seg="off"><?php esc_html_e('Off', 'popup-by-supsystic'); ?> <b><?php echo esc_html($off); ?></b></button>
      <?php if ($kpi['classic'] > 0) { ?>
      <button type="button" class="cesSegment" data-seg="classic"><?php esc_html_e('Classic', 'popup-by-supsystic'); ?> <b><?php echo esc_html($kpi['classic']); ?></b></button>
      <?php } ?>
    </div>
    <div class="cesListBarRight">
      <?php ppsgen_list_sort_select('popups', [
        'edited' => __('Sort: last edited', 'popup-by-supsystic'),
        'name' => __('Sort: name', 'popup-by-supsystic'),
        'views' => __('Sort: views', 'popup-by-supsystic'),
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
    <p><?php esc_html_e('No popups yet.', 'popup-by-supsystic'); ?></p>
    <a class="ppsgenTableListBtn" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=template_add&template_type=popup')); ?>"><?php esc_html_e('Create your first popup', 'popup-by-supsystic'); ?></a>
  </div>
  <?php } else { ?>
  <table class="cesListTable ppsgenTableList ppsgenModulePopupTableList" data-view="list" data-mod="popup" data-toggle="setPopupActive">
    <thead>
      <tr>
        <th class="cesColCheck"><input type="checkbox" class="ppsgenTableListSelectAllCheckbox" aria-label="<?php esc_attr_e('Select all', 'popup-by-supsystic'); ?>"></th>
        <th class="cesColThumb"><?php esc_html_e('Preview', 'popup-by-supsystic'); ?></th>
        <th class="cesColName"><?php esc_html_e('Name', 'popup-by-supsystic'); ?></th>
        <th class="cesColRules"><?php esc_html_e('When & where', 'popup-by-supsystic'); ?></th>
        <th class="cesColStatus"><?php esc_html_e('Status', 'popup-by-supsystic'); ?></th>
        <th class="cesColStats"><?php esc_html_e('Last 7 days', 'popup-by-supsystic'); ?></th>
        <th class="cesColActions"></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($cards as $c) {
        $edit = admin_url('admin.php?page=ppsgen&tab=popup_edit&id=' . (int) $c['id']);
        $status = $c['classic'] ? 'classic' : ($c['active'] ? 'live' : 'off');
        ?>
      <tr class="cesRow<?php echo $c['active'] ? '' : ' cesRowOff'; ?>" data-id="<?php echo esc_attr($c['id']); ?>" data-name="<?php echo esc_attr(strtolower($c['name'])); ?>" data-live="<?php echo $c['active'] ? '1' : '0'; ?>" data-classic="<?php echo $c['classic'] ? '1' : '0'; ?>" data-edited="<?php echo esc_attr($c['editedTs']); ?>" data-views="<?php echo esc_attr($c['views7']); ?>" data-rate="<?php echo esc_attr($c['rate']); ?>">
        <td class="cesColCheck"><input data-obj="<?php echo esc_attr($c['id']); ?>" type="checkbox" class="ppsgenTableListSelectCheckbox" aria-label="<?php esc_attr_e('Select', 'popup-by-supsystic'); ?>"></td>
        <td class="cesColThumb">
          <a class="cesThumb cesThumb-<?php echo esc_attr($c['kind']); ?>" href="<?php echo esc_url($edit); ?>" style="--t-card:<?php echo esc_attr($c['thumb']['card']); ?>;--t-text:<?php echo esc_attr($c['thumb']['text']); ?>;--t-acc:<?php echo esc_attr($c['thumb']['accent']); ?>;<?php echo $c['thumb']['image'] ? '--t-img:url(' . esc_url($c['thumb']['image']) . ');' : ''; ?>" aria-label="<?php echo esc_attr($c['name']); ?>">
            <?php if (!empty($c['picture'])) { // Classic: its template's picture; CES: the template it was made from ?>
            <img class="cesThumbPic" src="<?php echo esc_url($c['picture']); ?>" alt="" loading="lazy">
            <?php } else { // drawn from the popup's colours and place until the live picture is there ?>
            <span class="cesThumbPage"><i></i><i></i><i></i></span>
            <span class="cesThumbCard<?php echo $c['thumb']['image'] ? ' cesThumbImg' : ''; ?>"><i></i><i></i><b></b></span>
            <?php } ?>
            <?php if (!empty($c['live'])) { // the popup itself, as it is now (loaded when the row is in view) ?>
            <span class="cesThumbLive" data-src="<?php echo esc_url($c['live']); ?>"></span>
            <?php } ?>
            <?php if (in_array($c['kind'], ['bar-top', 'bar-bottom', 'slide', 'full', 'corner'], true)) { ?>
            <span class="cesThumbKind"><?php echo esc_html(preg_replace('/ · .*$/', '', $c['kindLabel'])); ?></span>
            <?php } ?>
          </a>
        </td>
        <td class="cesColName">
          <a class="cesRowName" href="<?php echo esc_url($edit); ?>"><?php echo esc_html($c['name'] !== '' ? $c['name'] : '#' . $c['id']); ?></a>
          <div class="cesChips"><span class="cesChip cesChipKind"><?php echo esc_html($c['kindLabel']); ?></span><span class="cesChip cesChipId">#<?php echo esc_html($c['id']); ?></span></div>
        </td>
        <td class="cesColRules">
          <div class="cesBadges">
            <?php foreach ($c['badges'] as $b) { ?>
            <span class="cesBadge" title="<?php echo esc_attr($b[2]); ?>"><span class="dashicons dashicons-<?php echo esc_attr($b[0]); ?>"></span><?php echo esc_html($b[1]); ?></span>
            <?php } ?>
          </div>
        </td>
        <td class="cesColStatus">
          <label class="cesLive" title="<?php esc_attr_e('Show this popup on the site', 'popup-by-supsystic'); ?>">
            <input type="checkbox" class="cesLiveInput" data-obj="<?php echo esc_attr($c['id']); ?>"<?php checked($c['active']); ?>>
            <i></i><span class="cesLiveText" data-on="<?php esc_attr_e('Live', 'popup-by-supsystic'); ?>" data-off="<?php esc_attr_e('Off', 'popup-by-supsystic'); ?>"><?php echo $c['active'] ? esc_html__('Live', 'popup-by-supsystic') : esc_html__('Off', 'popup-by-supsystic'); ?></span>
          </label>
          <div class="cesRowSub"><?php echo esc_html($c['edited']); ?></div>
        </td>
        <td class="cesColStats">
          <?php if ($c['views7'] > 0 || $c['conv7'] > 0) { ?>
          <span class="cesSparkWrap"><?php echo PopupListCardsPpsgen::spark($c['spark']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- numbers only, escaped in spark() ?></span>
          <div class="cesRowSub">
            <?php
            /* translators: %s: number of views */
            echo esc_html(sprintf(__('%s views', 'popup-by-supsystic'), $num((int) $c['views7'])));
            ?>
            · <b><?php echo esc_html($c['rate']); ?>%</b> <?php esc_html_e('conv.', 'popup-by-supsystic'); ?>
          </div>
          <?php } else { ?>
          <span class="cesSparkWrap cesSparkEmpty"></span>
          <div class="cesRowSub"><?php esc_html_e('not shown yet', 'popup-by-supsystic'); ?></div>
          <?php } ?>
        </td>
        <td class="cesColActions" data-obj="<?php echo esc_attr($c['id']); ?>">
          <a href="<?php echo esc_url($edit); ?>" class="cesAct cesActMain" title="<?php esc_attr_e('Edit', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-edit"></span></a>
          <a class="cesAct ppsgenTableListCopyObj" href="#" title="<?php esc_attr_e('Duplicate', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-admin-page"></span></a>
          <a class="cesAct ppsgenTableListDeleteObj ppsgenTableListDeleteObjPopup" href="#" title="<?php esc_attr_e('Delete', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-trash"></span></a>
        </td>
      </tr>
      <?php } ?>
    </tbody>
  </table>
  <div class="cesListNone" hidden><?php esc_html_e('No popups match. Try another word or segment.', 'popup-by-supsystic'); ?></div>
  <?php } ?>

  <?php if ($totalPages > 1) {
    $component->echoEscapedHtml($component->getAdminPager(['page' => $page, 'total' => $total, 'per_page' => $per_page]));
  } ?>
</form>
</div>
