<?php
if (!defined('ABSPATH')) {
  exit();
}
/**
 * Reports › Popups / Forms (CES 2.3.0, review 12-09): period 7 / 30 / 90 days / All time, sort by any column (Seen first),
 * search, All / Live / Off, conversion as a bar, rows with no views folded under "Show N with no views".
 * All time = the numbers of each item's Stats tab; a period = what is kept by date (ppsgen.backend.tables.js switches).
 */
$type = (string) ($this->reportType ?? 'popup');
$rows = is_array($this->reportRows ?? null) ? $this->reportRows : [];
$periods = is_array($this->reportPeriods ?? null) ? $this->reportPeriods : [];
$isPopup = $type === 'popup';
$statsTab = $isPopup ? 'stats' : 'submits';
$totals = ['views' => 0, 'unique' => 0, 'results' => 0];
$live = 0;
foreach ($rows as $row) {
  $stats = $row['stats'];
  $live += !empty($row['active']) ? 1 : 0;
  if ($isPopup) {
    $totals['views'] += (int) ($stats['total_views'] ?? 0);
    $totals['unique'] += (int) ($stats['unique_views'] ?? 0);
    $totals['results'] += (int) ($stats['actions'] ?? 0) + (int) ($stats['form_submits'] ?? 0);
  } else {
    $totals['views'] += (int) ($stats['form_view'] ?? 0);
    $totals['results'] += (int) ($stats['submit_success'] ?? 0);
  }
}
$base = $isPopup ? $totals['unique'] : $totals['views'];
$totalRate = $base > 0 ? number_format_i18n($totals['results'] / $base * 100, 1) . '%' : '—';
// the numbers of one row: all time and per period (null = not kept by date)
$rowData = function (array $row) use ($isPopup, $periods) {
  $s = $row['stats'];
  $all = $isPopup
    ? ['seen' => (int) ($s['total_views'] ?? 0), 'uniq' => (int) ($s['unique_views'] ?? 0), 'clicks' => (int) ($s['actions'] ?? 0), 'subs' => (int) ($s['form_submits'] ?? 0), 'bounce' => (float) ($s['bounce_rate'] ?? 0)]
    : ['views' => (int) ($s['form_view'] ?? 0), 'sent' => (int) ($s['submit_total'] ?? 0), 'success' => (int) ($s['submit_success'] ?? 0), 'errors' => (int) ($s['submit_error'] ?? 0)];
  $out = ['all' => $all];
  foreach ([7, 30, 90] as $d) {
    $out['p' . $d] = $periods[$d][(int) $row['id']] ?? null;
  }
  return $out;
};
$cols = $isPopup
  ? [
    'seen' => __('Seen', 'popup-by-supsystic'),
    'uniq' => __('Unique visitors', 'popup-by-supsystic'),
    'clicks' => __('Clicks', 'popup-by-supsystic'),
    'subs' => __('Submissions', 'popup-by-supsystic'),
    'conv' => __('Conversion', 'popup-by-supsystic'),
    'bounce' => __('Closed straight away', 'popup-by-supsystic'),
  ]
  : [
    'views' => __('Views', 'popup-by-supsystic'),
    'sent' => __('Sent', 'popup-by-supsystic'),
    'success' => __('Successful', 'popup-by-supsystic'),
    'errors' => __('With errors', 'popup-by-supsystic'),
    'conv' => __('Conversion', 'popup-by-supsystic'),
  ];
?>
<div class="ppsgenHome ppsgenReport cesRep" data-type="<?php echo esc_attr($type); ?>">
  <div class="ppsgenPageHead">
    <div>
      <h1 class="ppsgenPageTitle"><?php echo esc_html($isPopup ? __('Popups', 'popup-by-supsystic') : __('Forms', 'popup-by-supsystic')); ?></h1>
      <p class="ppsgenPageSub"><?php echo esc_html($isPopup ? __('How often each popup is seen and how many visitors act on it.', 'popup-by-supsystic') : __('How often each form is seen and how many people send it.', 'popup-by-supsystic')); ?></p>
    </div>
  </div>

  <div class="cesRepTools">
    <div class="cesSegments cesRepPeriod" role="radiogroup" aria-label="<?php esc_attr_e('Period', 'popup-by-supsystic'); ?>">
      <button type="button" class="cesSegment" role="radio" data-p="p7"><?php esc_html_e('7 days', 'popup-by-supsystic'); ?></button>
      <button type="button" class="cesSegment" role="radio" data-p="p30"><?php esc_html_e('30 days', 'popup-by-supsystic'); ?></button>
      <button type="button" class="cesSegment" role="radio" data-p="p90"><?php esc_html_e('90 days', 'popup-by-supsystic'); ?></button>
      <button type="button" class="cesSegment cesOn" role="radio" data-p="all"><?php esc_html_e('All time', 'popup-by-supsystic'); ?></button>
    </div>
    <label class="cesListSearch cesRepSearch"><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" placeholder="<?php echo esc_attr($isPopup ? __('Search popups', 'popup-by-supsystic') : __('Search forms', 'popup-by-supsystic')); ?>" aria-label="<?php esc_attr_e('Search', 'popup-by-supsystic'); ?>"></label>
    <div class="cesSegments cesRepState" role="radiogroup" aria-label="<?php esc_attr_e('Status', 'popup-by-supsystic'); ?>">
      <button type="button" class="cesSegment cesOn" role="radio" data-s="all"><?php esc_html_e('All', 'popup-by-supsystic'); ?> <b><?php echo esc_html(number_format_i18n(count($rows))); ?></b></button>
      <button type="button" class="cesSegment" role="radio" data-s="live"><?php esc_html_e('Live', 'popup-by-supsystic'); ?> <b><?php echo esc_html(number_format_i18n($live)); ?></b></button>
      <button type="button" class="cesSegment" role="radio" data-s="off"><?php esc_html_e('Off', 'popup-by-supsystic'); ?> <b><?php echo esc_html(number_format_i18n(count($rows) - $live)); ?></b></button>
    </div>
  </div>

  <div class="ppsgenStatCards">
    <div class="ppsgenCard ppsgenStatCard">
      <div class="ppsgenStatLabel"><?php echo esc_html($isPopup ? __('Times seen', 'popup-by-supsystic') : __('Form views', 'popup-by-supsystic')); ?></div>
      <div class="ppsgenStatValue" data-kpi="views"><?php echo esc_html(number_format_i18n($totals['views'])); ?></div>
      <div class="ppsgenStatSub" data-kpi="viewsSub"><?php echo esc_html($isPopup ? sprintf(__('%s unique visitors', 'popup-by-supsystic'), number_format_i18n($totals['unique'])) : __('Across all forms', 'popup-by-supsystic')); ?></div>
    </div>
    <div class="ppsgenCard ppsgenStatCard">
      <div class="ppsgenStatLabel"><?php echo esc_html($isPopup ? __('Clicks and submissions', 'popup-by-supsystic') : __('Successful submissions', 'popup-by-supsystic')); ?></div>
      <div class="ppsgenStatValue" data-kpi="results"><?php echo esc_html(number_format_i18n($totals['results'])); ?></div>
      <div class="ppsgenStatSub"><?php echo esc_html(sprintf(_n('%s item', '%s items', count($rows), 'popup-by-supsystic'), number_format_i18n(count($rows)))); ?></div>
    </div>
    <div class="ppsgenCard ppsgenStatCard">
      <div class="ppsgenStatLabel"><?php esc_html_e('Conversion', 'popup-by-supsystic'); ?></div>
      <div class="ppsgenStatValue" data-kpi="rate"><?php echo esc_html($totalRate); ?></div>
      <div class="ppsgenStatSub"><?php echo esc_html($isPopup ? __('Clicks and submissions ÷ unique visitors', 'popup-by-supsystic') : __('Successful submissions ÷ views', 'popup-by-supsystic')); ?></div>
    </div>
  </div>

  <section class="ppsgenCard">
    <?php if (empty($rows)) { ?>
      <p class="ppsgenEmpty">
        <?php echo esc_html($isPopup ? __('No popups yet.', 'popup-by-supsystic') : __('No forms yet.', 'popup-by-supsystic')); ?>
        <a href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=template_add&template_type=' . $type)); ?>"><?php echo esc_html($isPopup ? __('Create a popup →', 'popup-by-supsystic') : __('Create a form →', 'popup-by-supsystic')); ?></a>
      </p>
    <?php } else { ?>
      <table class="ppsgenHomeTable cesRepTable">
        <thead>
          <tr>
            <th><button type="button" class="cesRepSort" data-sort="name"><?php echo esc_html($isPopup ? __('Popup', 'popup-by-supsystic') : __('Form', 'popup-by-supsystic')); ?></button></th>
            <th><button type="button" class="cesRepSort" data-sort="live"><?php esc_html_e('Status', 'popup-by-supsystic'); ?></button></th>
            <?php foreach ($cols as $key => $label) { ?>
              <th class="cesRepNum<?php echo $key === 'conv' ? ' cesRepConvHead' : ''; ?>"><button type="button" class="cesRepSort" data-sort="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></button></th>
            <?php } ?>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row) { ?>
            <tr data-name="<?php echo esc_attr(function_exists('mb_strtolower') ? mb_strtolower($row['name']) : strtolower($row['name'])); ?>" data-live="<?php echo $row['active'] ? '1' : '0'; ?>" data-stats="<?php echo esc_attr(wp_json_encode($rowData($row))); ?>">
              <td><a href="<?php echo esc_url($row['edit_url']); ?>"><?php echo esc_html($row['name']); ?></a></td>
              <td><span class="ppsgenStatus ppsgenStatus-<?php echo $row['active'] ? 'on' : 'off'; ?>"><?php echo esc_html($row['active'] ? __('Live', 'popup-by-supsystic') : __('Off', 'popup-by-supsystic')); ?></span></td>
              <?php foreach ($cols as $key => $label) { ?>
                <td class="cesRepNum" data-f="<?php echo esc_attr($key); ?>" data-label="<?php echo esc_attr($label); ?>"></td>
              <?php } ?>
              <td class="ppsgenReportLink"><a href="<?php echo esc_url(add_query_arg('obj_edit_active_tab', $statsTab, $row['edit_url'])); ?>"><?php esc_html_e('Details →', 'popup-by-supsystic'); ?></a></td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
      <p class="cesRepNone" hidden><?php esc_html_e('Nothing matches.', 'popup-by-supsystic'); ?></p>
      <button type="button" class="cesRepMore" hidden data-tpl="<?php echo esc_attr($isPopup ? __('Show %d with no views', 'popup-by-supsystic') : __('Show %d with no activity', 'popup-by-supsystic')); ?>" data-less="<?php esc_attr_e('Hide the ones with no views', 'popup-by-supsystic'); ?>"></button>
      <p class="cesRepNote" hidden><?php echo esc_html($isPopup ? __('Views by day are kept since CES 2.3.0; “Closed straight away” is counted for all time only.', 'popup-by-supsystic') : __('Form views and errors are counted for all time only: a period shows successful submissions.', 'popup-by-supsystic')); ?></p>
    <?php } ?>
  </section>
</div>
