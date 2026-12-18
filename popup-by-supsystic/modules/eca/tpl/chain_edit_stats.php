<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$options = $this->options;
$chain_id = !empty($options['obj_id']) ? $options['obj_id'] : 0;
$chainStats = !empty($this->chainStats) && is_array($this->chainStats) ? $this->chainStats : [];
$trend = is_array($this->chainTrend ?? null) ? $this->chainTrend : [];
$trendGroup = !empty($this->chainTrendGroup) ? $this->chainTrendGroup : 'day';
$trendRange = !empty($this->chainTrendRange) ? (int) $this->chainTrendRange : 30;
if (empty($chain_id)) {
  return esc_html__('Cant find Campaign with specific ID', 'popup-by-supsystic');
}
$totalFlows = (int) ($chainStats['total'] ?? 0);
$activeFlows = (int) ($chainStats['processing'] ?? 0);
$successFlows = (int) ($chainStats['finished'] ?? 0);
$exitedFlows = (int) ($chainStats['exited'] ?? 0);
$unsubscribedFlows = (int) ($chainStats['unsubscribed'] ?? 0);
$totalLetters = (int) ($chainStats['total_letters'] ?? 0);
$eventTotal = (int) ($chainStats['total_events'] ?? 0);
$eventOpen = (int) ($chainStats['event_open'] ?? 0);
$eventClick = (int) ($chainStats['event_click'] ?? 0);
$suspiciousEventOpen = (int) ($chainStats['suspicious_event_open'] ?? 0);
$liveEventOpen = (int) ($chainStats['live_event_open'] ?? 0);
$suspiciousEventClick = (int) ($chainStats['suspicious_event_click'] ?? 0);
$liveEventClick = (int) ($chainStats['live_event_click'] ?? 0);
$conversionPaidTotal = (int) ($chainStats['conversion_paid_total'] ?? 0);
$conversionPaidContacts = (int) ($chainStats['conversion_paid_contacts'] ?? 0);
$conversionPaidEmails = (int) ($chainStats['conversion_paid_emails'] ?? 0);
$conversionPaidValue = (string) ($chainStats['conversion_paid_value_label'] ?? '0');
$statsSections = [
  [
    'title' => __('Flow Status', 'popup-by-supsystic'),
    'icon' => 'dashicons-randomize',
    'class' => 'is-flow',
    'items' => [
      ['label' => __('Total', 'popup-by-supsystic'), 'value' => $totalFlows, 'value_class' => 'is-neutral'],
      ['label' => __('Processing', 'popup-by-supsystic'), 'value' => $activeFlows, 'value_class' => 'is-primary'],
      ['label' => __('Finished', 'popup-by-supsystic'), 'value' => $successFlows, 'value_class' => 'is-success'],
      ['label' => __('Exited', 'popup-by-supsystic'), 'value' => $exitedFlows, 'value_class' => 'is-danger'],
      ['label' => __('Unsubscribed', 'popup-by-supsystic'), 'value' => $unsubscribedFlows, 'value_class' => 'is-muted'],
    ],
  ],
  [
    'title' => __('Delivery', 'popup-by-supsystic'),
    'icon' => 'dashicons-email-alt',
    'class' => 'is-delivery',
    'items' => [
      ['label' => __('Total Letters', 'popup-by-supsystic'), 'value' => $totalLetters, 'value_class' => 'is-primary'],
      ['label' => __('Total Events', 'popup-by-supsystic'), 'value' => $eventTotal, 'value_class' => 'is-neutral'],
    ],
  ],
  [
    'title' => __('Opens', 'popup-by-supsystic'),
    'icon' => 'dashicons-visibility',
    'class' => 'is-open',
    'items' => [
      ['label' => __('Total Opens', 'popup-by-supsystic'), 'value' => $eventOpen, 'value_class' => 'is-primary'],
      ['label' => __('Suspicious Opens', 'popup-by-supsystic'), 'value' => $suspiciousEventOpen, 'value_class' => 'is-warning'],
      ['label' => __('Live Opens', 'popup-by-supsystic'), 'value' => $liveEventOpen, 'value_class' => 'is-success'],
    ],
  ],
  [
    'title' => __('Clicks', 'popup-by-supsystic'),
    'icon' => 'dashicons-external',
    'class' => 'is-click',
    'items' => [
      ['label' => __('Total Clicks', 'popup-by-supsystic'), 'value' => $eventClick, 'value_class' => 'is-primary'],
      ['label' => __('Suspicious Clicks', 'popup-by-supsystic'), 'value' => $suspiciousEventClick, 'value_class' => 'is-warning'],
      ['label' => __('Live Clicks', 'popup-by-supsystic'), 'value' => $liveEventClick, 'value_class' => 'is-success'],
    ],
  ],
  [
    'title' => __('Conversions', 'popup-by-supsystic'),
    'icon' => 'dashicons-chart-line',
    'class' => 'is-conversion',
    'items' => [
      ['label' => __('Paid Conversions', 'popup-by-supsystic'), 'value' => $conversionPaidTotal, 'value_class' => 'is-success'],
      ['label' => __('Unique Contacts', 'popup-by-supsystic'), 'value' => $conversionPaidContacts, 'value_class' => 'is-primary'],
      ['label' => __('Unique Emails', 'popup-by-supsystic'), 'value' => $conversionPaidEmails, 'value_class' => 'is-primary'],
      ['label' => __('Total Value', 'popup-by-supsystic'), 'value' => $conversionPaidValue, 'value_class' => 'is-success'],
    ],
  ],
];
$trendBaseUrl = admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . (int) $chain_id . '&chain_edit_active_tab=stats');
$trendMax = 0;
foreach ($trend as $point) {
  $trendMax = max($trendMax, (int) ($point['entries'] ?? 0), (int) ($point['emails_sent'] ?? 0), (int) ($point['opens'] ?? 0), (int) ($point['clicks'] ?? 0));
}
?>
<?php
// CES 2.3.0 (review 12-09): the big numbers and a funnel first, as on a popup's or a form's Stats
$cesEng = is_array($this->chainEngagement ?? null) ? $this->chainEngagement : ['reached' => 0, 'opened' => 0, 'clicked' => 0];
$cesReached = (int) $cesEng['reached'];
$cesRate = static function (int $n, int $of): string {
  return $of > 0 ? number_format_i18n($n / $of * 100, 1) . '%' : '—';
};
$cesFunnel = [
  ['label' => __('Got the email', 'popup-by-supsystic'), 'value' => $cesReached, 'note' => sprintf(_n('%s email sent', '%s emails sent', $totalLetters, 'popup-by-supsystic'), number_format_i18n($totalLetters))],
  ['label' => __('Opened', 'popup-by-supsystic'), 'value' => (int) $cesEng['opened'], 'note' => $cesRate((int) $cesEng['opened'], $cesReached)],
  ['label' => __('Clicked', 'popup-by-supsystic'), 'value' => (int) $cesEng['clicked'], 'note' => $cesRate((int) $cesEng['clicked'], $cesReached)],
  ['label' => __('Converted', 'popup-by-supsystic'), 'value' => $conversionPaidContacts, 'note' => $cesRate($conversionPaidContacts, $cesReached)],
];
$cesTop = max(1, $cesReached, (int) $cesEng['opened'], (int) $cesEng['clicked'], $conversionPaidContacts);
?>
<div class="ppsgenStatCards cesChainKpis">
  <div class="ppsgenCard ppsgenStatCard">
    <div class="ppsgenStatLabel"><?php esc_html_e('Sent', 'popup-by-supsystic'); ?></div>
    <div class="ppsgenStatValue"><?php echo esc_html(number_format_i18n($totalLetters)); ?></div>
    <div class="ppsgenStatSub"><?php echo esc_html(sprintf(_n('to %s person', 'to %s people', $cesReached, 'popup-by-supsystic'), number_format_i18n($cesReached))); ?></div>
  </div>
  <div class="ppsgenCard ppsgenStatCard">
    <div class="ppsgenStatLabel"><?php esc_html_e('Opened', 'popup-by-supsystic'); ?></div>
    <div class="ppsgenStatValue"><?php echo esc_html($cesRate((int) $cesEng['opened'], $cesReached)); ?></div>
    <div class="ppsgenStatSub"><?php echo esc_html(sprintf(_n('%s person', '%s people', (int) $cesEng['opened'], 'popup-by-supsystic'), number_format_i18n((int) $cesEng['opened']))); ?></div>
  </div>
  <div class="ppsgenCard ppsgenStatCard">
    <div class="ppsgenStatLabel"><?php esc_html_e('Clicked', 'popup-by-supsystic'); ?></div>
    <div class="ppsgenStatValue"><?php echo esc_html($cesRate((int) $cesEng['clicked'], $cesReached)); ?></div>
    <div class="ppsgenStatSub"><?php echo esc_html(sprintf(_n('%s person', '%s people', (int) $cesEng['clicked'], 'popup-by-supsystic'), number_format_i18n((int) $cesEng['clicked']))); ?></div>
  </div>
  <div class="ppsgenCard ppsgenStatCard">
    <div class="ppsgenStatLabel"><?php esc_html_e('Conversions', 'popup-by-supsystic'); ?></div>
    <div class="ppsgenStatValue"><?php echo esc_html(number_format_i18n($conversionPaidTotal)); ?></div>
    <div class="ppsgenStatSub"><?php echo esc_html(sprintf(__('Value: %s', 'popup-by-supsystic'), $conversionPaidValue)); ?></div>
  </div>
</div>
<div class="cesInsights cesChainInsights">
  <section class="cesInsight cesFunnel">
    <h4><?php esc_html_e('From the email to a sale', 'popup-by-supsystic'); ?></h4>
    <?php foreach ($cesFunnel as $st) { ?>
      <div class="cesFunnelRow">
        <span class="cesFunnelLabel"><?php echo esc_html($st['label']); ?></span>
        <span class="cesFunnelBar"><i style="width: <?php echo esc_attr((string) ($st['value'] > 0 ? max(2, round($st['value'] / $cesTop * 100)) : 0)); ?>%"></i></span>
        <b><?php echo esc_html(number_format_i18n($st['value'])); ?></b>
        <small><?php echo esc_html($st['note']); ?></small>
      </div>
    <?php } ?>
  </section>
</div>
<?php
// Cd subject test: several subjects in a step, each contact always got the same one
$cesSubjects = is_array($this->subjectTest ?? null) ? $this->subjectTest : [];
foreach ($cesSubjects as $cesTest) {
  // "Most opened" only with enough sends of every subject (20+) and at least one open
  $cesBest = -1;
  $cesBestRate = 0;
  $cesEnough = true;
  foreach ($cesTest['rows'] as $r) {
    $cesEnough = $cesEnough && $r['sent'] >= 20;
  }
  foreach ($cesTest['rows'] as $i => $r) {
    $rate = $r['sent'] ? $r['opened'] / $r['sent'] : 0;
    if ($cesEnough && $rate > $cesBestRate) {
      $cesBestRate = $rate;
      $cesBest = $i;
    }
  }
  // "send the winner to the rest": the picked winner is the one marked; the line under the table says what happened
  $cesPlan = is_array($cesTest['plan'] ?? null) ? $cesTest['plan'] : null;
  if ($cesPlan && $cesPlan['winner'] >= 0) {
    $cesBest = (int) $cesPlan['winner'];
  }
  $cesFmt = get_option('date_format') . ' ' . get_option('time_format');
  ?>
  <section class="cesAb cesSubjTest">
    <div class="cesAbHead">
      <span class="cesAbIco dashicons dashicons-email-alt" aria-hidden="true"></span>
      <div class="cesAbTitle">
        <b><?php esc_html_e('Subject test', 'popup-by-supsystic'); ?><?php if (count($cesSubjects) > 1) { ?> · <?php echo esc_html($cesTest['step']); ?><?php } ?></b>
        <span><?php
        if ($cesPlan) {
          /* translators: 1: test share of the list, e.g. 20%; 2: hours; 3: the rest, e.g. 80% */
          echo esc_html(sprintf(__('Tested on %1$s of the list, %2$d h after sending the subject with the best open rate goes to the other %3$s. Test results:', 'popup-by-supsystic'), $cesPlan['pct'] . '%', $cesPlan['hours'], (100 - $cesPlan['pct']) . '%'));
        } else {
          esc_html_e('Each contact got one of these subjects, always the same one. Opens and clicks per subject:', 'popup-by-supsystic');
        }
        ?></span>
      </div>
    </div>
    <table class="cesAbTable">
      <thead><tr>
        <th><?php esc_html_e('Subject', 'popup-by-supsystic'); ?></th>
        <th><?php esc_html_e('Sent', 'popup-by-supsystic'); ?></th>
        <th><?php esc_html_e('Opened', 'popup-by-supsystic'); ?></th>
        <th><?php esc_html_e('Clicked', 'popup-by-supsystic'); ?></th>
      </tr></thead>
      <tbody>
      <?php foreach ($cesTest['rows'] as $i => $r) { ?>
        <tr class="<?php echo $i === $cesBest ? 'cesAbBest' : ''; ?>">
          <td><b><?php echo esc_html($r['subject']); ?></b><?php if ($i === $cesBest) { ?><span class="cesAbBadge"><?php echo $cesPlan && $cesPlan['winner'] >= 0 ? esc_html__('Winner', 'popup-by-supsystic') : esc_html__('Most opened', 'popup-by-supsystic'); ?></span><?php } ?></td>
          <td><?php echo esc_html(number_format_i18n($r['sent'])); ?></td>
          <td><b><?php echo esc_html($r['sent'] ? number_format_i18n($r['opened'] / $r['sent'] * 100, 1) . '%' : '—'); ?></b> <small><?php echo esc_html(number_format_i18n($r['opened'])); ?></small></td>
          <td><?php echo esc_html($r['sent'] ? number_format_i18n($r['clicked'] / $r['sent'] * 100, 1) . '%' : '—'); ?> <small><?php echo esc_html(number_format_i18n($r['clicked'])); ?></small></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
    <?php if ($cesPlan) { ?>
      <p class="cesAbNote">
        <?php
        if ($cesPlan['winner'] >= 0) {
          /* translators: 1: when the winner was picked; 2: number of contacts */
          echo esc_html(sprintf(_n('Winner picked on %1$s and sent to %2$s more contact.', 'Winner picked on %1$s and sent to %2$s more contacts.', (int) $cesPlan['rest_sent'], 'popup-by-supsystic'), date_i18n($cesFmt, (int) $cesPlan['picked_at']), number_format_i18n((int) $cesPlan['rest_sent'])));
        } elseif ($cesPlan['decide_at'] > 0) {
          /* translators: %s: date and time */
          echo esc_html(sprintf(__('The winner is picked on %s; the rest of the list gets it then.', 'popup-by-supsystic'), date_i18n($cesFmt, (int) $cesPlan['decide_at'])));
        } else {
          esc_html_e('The test starts when you send the newsletter.', 'popup-by-supsystic');
        }
        ?>
      </p>
    <?php } ?>
  </section>
<?php } ?>


<details class="cesAdv cesChainStatsMore">
  <summary><?php esc_html_e('All numbers', 'popup-by-supsystic'); ?></summary>
<div class="ppsgenChainStatsGrid">
  <?php foreach ($statsSections as $section) { ?>
    <div class="ppsgenChainStatsCard <?php echo esc_attr($section['class']); ?>">
      <div class="ppsgenChainStatsCardHeader">
        <div class="ppsgenChainStatsCardTitleWrap">
          <span class="ppsgenChainStatsCardIcon dashicons <?php echo esc_attr($section['icon']); ?>"></span>
          <div class="ppsgenChainStatsCardTitle"><?php echo esc_html($section['title']); ?></div>
        </div>
      </div>
      <div class="ppsgenChainStatsCardBody">
        <?php foreach ($section['items'] as $item) { ?>
          <div class="ppsgenChainStatsMetric">
            <div class="ppsgenChainStatsMetricLabel"><?php echo esc_html($item['label']); ?></div>
            <div class="ppsgenChainStatsMetricValue <?php echo esc_attr($item['value_class']); ?>"><?php echo esc_html((string) $item['value']); ?></div>
          </div>
        <?php } ?>
      </div>
    </div>
  <?php } ?>
</div>

</details>

<div class="ppsgenStatsTrendPanel">
  <div class="ppsgenStatsTrendToolbar">
    <div class="ppsgenStatsTrendGroup">
      <strong><?php esc_html_e('Group:', 'popup-by-supsystic'); ?></strong>
      <?php foreach (['day' => __('Day', 'popup-by-supsystic'), 'week' => __('Week', 'popup-by-supsystic'), 'month' => __('Month', 'popup-by-supsystic'), 'year' => __('Year', 'popup-by-supsystic')] as $groupKey => $groupLabel) { ?>
        <a class="ppsgenStatsTrendBtn<?php echo $trendGroup === $groupKey ? ' ppsgenStatsTrendBtnActive' : ''; ?>" href="<?php echo esc_url(add_query_arg(['chain_stats_group' => $groupKey, 'chain_stats_range' => $trendRange], $trendBaseUrl)); ?>"><?php echo esc_html($groupLabel); ?></a>
      <?php } ?>
    </div>
    <div class="ppsgenStatsTrendGroup">
      <strong><?php esc_html_e('Range:', 'popup-by-supsystic'); ?></strong>
      <?php foreach ([7, 30, 365] as $rangeOption) { ?>
        <a class="ppsgenStatsTrendBtn<?php echo $trendRange === $rangeOption ? ' ppsgenStatsTrendBtnActive' : ''; ?>" href="<?php echo esc_url(add_query_arg(['chain_stats_group' => $trendGroup, 'chain_stats_range' => $rangeOption], $trendBaseUrl)); ?>"><?php echo esc_html($rangeOption); ?></a>
      <?php } ?>
    </div>
  </div>
  <div class="ppsgenStatsTrendLegend">
    <span class="ppsgenStatsTrendLegendItem"><i class="ppsgenStatsTrendColor ppsgenStatsTrendColorPrimary"></i><?php esc_html_e('New Entries', 'popup-by-supsystic'); ?></span>
    <span class="ppsgenStatsTrendLegendItem"><i class="ppsgenStatsTrendColor ppsgenStatsTrendColorSecondary"></i><?php esc_html_e('Emails Sent', 'popup-by-supsystic'); ?></span>
    <span class="ppsgenStatsTrendLegendItem"><i class="ppsgenStatsTrendColor ppsgenStatsTrendColorTertiary"></i><?php esc_html_e('Opens', 'popup-by-supsystic'); ?></span>
    <span class="ppsgenStatsTrendLegendItem"><i class="ppsgenStatsTrendColor ppsgenStatsTrendColorDanger"></i><?php esc_html_e('Clicks', 'popup-by-supsystic'); ?></span>
  </div>
  <div class="ppsgenStatsTrendChart">
    <?php if (!empty($trend) && $trendMax > 0) { ?>
      <?php foreach ($trend as $point) {
        $entriesHeight = $trendMax > 0 ? max(4, (int) round(((int) ($point['entries'] ?? 0) / $trendMax) * 140)) : 4;
        $sentHeight = $trendMax > 0 ? max(4, (int) round(((int) ($point['emails_sent'] ?? 0) / $trendMax) * 140)) : 4;
        $openHeight = $trendMax > 0 ? max(4, (int) round(((int) ($point['opens'] ?? 0) / $trendMax) * 140)) : 4;
        $clickHeight = $trendMax > 0 ? max(4, (int) round(((int) ($point['clicks'] ?? 0) / $trendMax) * 140)) : 4;
        ?>
        <div class="ppsgenStatsTrendCol">
          <div class="ppsgenStatsTrendBars">
            <span class="ppsgenStatsTrendBar ppsgenStatsTrendBarPrimary" style="height: <?php echo esc_attr($entriesHeight); ?>px;" title="<?php echo esc_attr(sprintf(__('New Entries: %d', 'popup-by-supsystic'), (int) ($point['entries'] ?? 0))); ?>"></span>
            <span class="ppsgenStatsTrendBar ppsgenStatsTrendBarSecondary" style="height: <?php echo esc_attr($sentHeight); ?>px;" title="<?php echo esc_attr(sprintf(__('Emails Sent: %d', 'popup-by-supsystic'), (int) ($point['emails_sent'] ?? 0))); ?>"></span>
            <span class="ppsgenStatsTrendBar ppsgenStatsTrendBarTertiary" style="height: <?php echo esc_attr($openHeight); ?>px;" title="<?php echo esc_attr(sprintf(__('Opens: %d', 'popup-by-supsystic'), (int) ($point['opens'] ?? 0))); ?>"></span>
            <span class="ppsgenStatsTrendBar ppsgenStatsTrendBarDanger" style="height: <?php echo esc_attr($clickHeight); ?>px;" title="<?php echo esc_attr(sprintf(__('Clicks: %d', 'popup-by-supsystic'), (int) ($point['clicks'] ?? 0))); ?>"></span>
          </div>
          <div class="ppsgenStatsTrendLabel"><?php echo esc_html($point['label'] ?? ''); ?></div>
        </div>
      <?php } ?>
    <?php } else { ?>
      <div class="ppsgenStatsTrendEmpty"><?php esc_html_e('Not enough campaign activity yet to build a trend chart.', 'popup-by-supsystic'); ?></div>
    <?php } ?>
  </div>
</div>

<div class="ppsgenChainStatsActions cesQuietActs">
  <button type="button" class="ppsgenTableListBtn ppsgenChainStatsResetBtn" data-action="resetChainLogs" data-chain-id="<?php echo esc_attr($chain_id); ?>">
        <span class="dashicons dashicons-update-alt"></span> <?php esc_html_e('Reset Campaign Logs', 'popup-by-supsystic'); ?>
  </button>
  <button type="button" class="ppsgenTableListBtn ppsgenChainStatsResetBtn" data-action="resetChainEvents" data-chain-id="<?php echo esc_attr($chain_id); ?>">
        <span class="dashicons dashicons-update-alt"></span> <?php esc_html_e('Reset Campaign Events', 'popup-by-supsystic'); ?>
  </button>
</div>
