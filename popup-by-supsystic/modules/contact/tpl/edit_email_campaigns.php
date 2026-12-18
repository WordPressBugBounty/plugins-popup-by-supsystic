<?php
if (!defined('ABSPATH')) {
  exit();
}
global $wpdb;
$rows = is_array($this->contactCampaignRows ?? null) ? $this->contactCampaignRows : [];
$contactId = (int) ($this->contactCampaignObjId ?? 0);
$flowStatus = is_array($this->contactCampaignFlowStatus ?? null) ? $this->contactCampaignFlowStatus : [];
$stepIds = !empty($rows) ? array_values(array_unique(array_map('intval', array_column($rows, 'current_step_id')))) : [];
$stepNames = [];
if (!empty($stepIds)) {
  $stepPlaceholders = implode(',', array_fill(0, count($stepIds), '%d'));
  $stepRows = $wpdb->get_results(
    $wpdb->prepare("SELECT id, name FROM {$wpdb->prefix}ppsgen_eca_chain_step WHERE id IN ($stepPlaceholders)", ...$stepIds),
    ARRAY_A,
  );
  if (!empty($stepRows)) {
    $stepNames = array_column($stepRows, 'name', 'id');
  }
}
?>
<div class="ppsgenContactCampaignsPage">
  <?php if (empty($rows)) { ?>
    <div class="ppsgenContactCampaignsEmpty ppsgenFormSubmitsWrapperWarning">
      <?php esc_html_e('This contact is not connected to any email campaigns yet.', 'popup-by-supsystic'); ?>
    </div>
  <?php } ?>

  <?php foreach ($rows as $row) { ?>
    <?php
    $flowId = (int) ($row['id'] ?? 0);
    $chainId = (int) ($row['chain_id'] ?? 0);
    $stepId = (int) ($row['current_step_id'] ?? 0);
    $chain = is_array($row['chain'] ?? null) ? $row['chain'] : [];
    $campaignStats = is_array($row['contact_chain_stats'] ?? null) ? $row['contact_chain_stats'] : [];
    $chainName = (string) ($chain['name'] ?? ('Campaign #' . $chainId));
    $stepName = !empty($stepNames[$stepId]) ? $stepNames[$stepId] : '';
    $flowStatusLabel = (string) ($flowStatus[$row['status']] ?? ($row['status'] ?? ''));
    $cronStatusLabel = !empty($row['cron_status']) ? (string) $row['cron_status'] : __('-', 'popup-by-supsystic');
    $nextRunLabel = !empty($row['next_run_at']) ? (string) $row['next_run_at'] : __('Not scheduled', 'popup-by-supsystic');
    $lastActivityLabel = !empty($campaignStats['last_activity_text']) ? (string) $campaignStats['last_activity_text'] : __('No activity yet', 'popup-by-supsystic');
    $engagementScore = (int) ($campaignStats['percent'] ?? 0);
    $engagementLabel = !empty($campaignStats['label']) ? (string) $campaignStats['label'] : __('Inactive', 'popup-by-supsystic');
    $logsUrl = add_query_arg([
      'page' => 'ppsgen',
      'tab' => 'eca_flows_logs',
      'filter_contact_id' => $contactId,
      'filter_chain_id' => $chainId,
    ], admin_url('admin.php'));
    $eventsUrl = add_query_arg([
      'page' => 'ppsgen',
      'tab' => 'eca_step_events',
      'filter_contact_id' => $contactId,
      'filter_chain_id' => $chainId,
    ], admin_url('admin.php'));
    $chainUrl = add_query_arg([
      'page' => 'ppsgen',
      'tab' => 'eca_chain_edit',
      'id' => $chainId,
    ], admin_url('admin.php'));
    ?>
    <div class="ppsgenContactCampaignCard">
      <div class="ppsgenContactCampaignCardHeader">
        <div class="ppsgenContactCampaignCardHeaderMain">
          <div class="ppsgenContactCampaignCardEyebrow"><?php esc_html_e('Email Campaign', 'popup-by-supsystic'); ?></div>
          <h3 class="ppsgenContactCampaignCardTitle">
            <a href="<?php echo esc_url($chainUrl); ?>"><?php echo esc_html($chainName); ?></a>
          </h3>
          <div class="ppsgenContactCampaignCardMeta">
            <span class="ppsgenContactCampaignPill is-id"><?php echo esc_html(sprintf(__('Flow #%d', 'popup-by-supsystic'), $flowId)); ?></span>
            <span class="ppsgenContactCampaignPill is-status"><?php esc_html_e('Flow', 'popup-by-supsystic'); ?>: <?php echo esc_html($flowStatusLabel); ?></span>
            <span class="ppsgenContactCampaignPill"><?php esc_html_e('Cron', 'popup-by-supsystic'); ?>: <?php echo esc_html($cronStatusLabel); ?></span>
            <span class="ppsgenContactCampaignPill"><?php esc_html_e('Active', 'popup-by-supsystic'); ?>: <?php echo !empty($row['active']) ? esc_html__('Yes', 'popup-by-supsystic') : esc_html__('No', 'popup-by-supsystic'); ?></span>
            <?php if (!empty($stepId)) { ?>
              <span class="ppsgenContactCampaignPill"><?php esc_html_e('Current Step', 'popup-by-supsystic'); ?>: <?php echo !empty($stepName) ? esc_html($stepName) : ''; ?></span>
            <?php } ?>
            <span class="ppsgenContactCampaignPill"><?php esc_html_e('Next Run', 'popup-by-supsystic'); ?>: <?php echo esc_html($nextRunLabel); ?></span>
          </div>
        </div>
        <div class="ppsgenContactCampaignCardActions">
          <a class="ppsgenContactCampaignAction" href="<?php echo esc_url($chainUrl); ?>"><?php esc_html_e('Open Campaign', 'popup-by-supsystic'); ?></a>
          <a class="ppsgenContactCampaignAction" href="<?php echo esc_url($logsUrl); ?>"><?php esc_html_e('Flow Logs', 'popup-by-supsystic'); ?></a>
          <a class="ppsgenContactCampaignAction" href="<?php echo esc_url($eventsUrl); ?>"><?php esc_html_e('Step Events', 'popup-by-supsystic'); ?></a>
          <?php if (($row['status'] ?? '') === 'active') { ?>
            <button type="button" class="ppsgenContactCampaignAction ppsgenContactCampaignActionBtn ppsgenContactCampaignFlowAction" data-action="unsubscribeChainContactFlow" data-flow-id="<?php echo esc_attr($flowId); ?>" data-confirm="<?php esc_attr_e('Unsubscribe this contact from the current flow?', 'popup-by-supsystic'); ?>"><?php esc_html_e('Unsubscribe', 'popup-by-supsystic'); ?></button>
            <button type="button" class="ppsgenContactCampaignAction ppsgenContactCampaignActionBtn ppsgenContactCampaignActionDanger ppsgenContactCampaignFlowAction" data-action="exitChainContactFlow" data-flow-id="<?php echo esc_attr($flowId); ?>" data-confirm="<?php esc_attr_e('Exit this contact from the current flow?', 'popup-by-supsystic'); ?>"><?php esc_html_e('Exit Flow', 'popup-by-supsystic'); ?></button>
          <?php } ?>
        </div>
      </div>

      <div class="ppsgenContactCampaignPanels">
        <div class="ppsgenContactCampaignPanel is-health">
          <div class="ppsgenContactCampaignPanelHeader">
            <div class="ppsgenContactCampaignPanelTitleWrap">
              <span class="ppsgenContactCampaignPanelIcon dashicons dashicons-chart-line"></span>
              <div class="ppsgenContactCampaignPanelTitle"><?php esc_html_e('Campaign Pulse', 'popup-by-supsystic'); ?></div>
            </div>
          </div>
          <div class="ppsgenContactCampaignPanelBody">
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Engagement Score', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-primary"><?php echo esc_html($engagementScore . '%'); ?></div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Lead Status', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-success"><?php echo esc_html($engagementLabel); ?></div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Last Activity', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-text"><?php echo esc_html($lastActivityLabel); ?></div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Total Events', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-neutral"><?php echo esc_html((int) ($campaignStats['event_total'] ?? 0)); ?></div>
            </div>
          </div>
        </div>

        <div class="ppsgenContactCampaignPanel is-flow">
          <div class="ppsgenContactCampaignPanelHeader">
            <div class="ppsgenContactCampaignPanelTitleWrap">
              <span class="ppsgenContactCampaignPanelIcon dashicons dashicons-randomize"></span>
              <div class="ppsgenContactCampaignPanelTitle"><?php esc_html_e('Flow Snapshot', 'popup-by-supsystic'); ?></div>
            </div>
          </div>
          <div class="ppsgenContactCampaignPanelBody">
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Flow Status', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-primary"><?php echo esc_html($flowStatusLabel); ?></div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Cron Status', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-neutral"><?php echo esc_html($cronStatusLabel); ?></div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Current Step', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-text"><?php echo !empty($stepName) ? esc_html($stepName) : esc_html__('No step selected', 'popup-by-supsystic'); ?></div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Next Run', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-text"><?php echo esc_html($nextRunLabel); ?></div>
            </div>
          </div>
        </div>

        <div class="ppsgenContactCampaignPanel is-open">
          <div class="ppsgenContactCampaignPanelHeader">
            <div class="ppsgenContactCampaignPanelTitleWrap">
              <span class="ppsgenContactCampaignPanelIcon dashicons dashicons-visibility"></span>
              <div class="ppsgenContactCampaignPanelTitle"><?php esc_html_e('Opens', 'popup-by-supsystic'); ?></div>
            </div>
          </div>
          <div class="ppsgenContactCampaignPanelBody">
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Open Signals', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignSignalPills">
                <span class="ppsgenContactCampaignSignalPill is-total" title="<?php echo esc_attr(sprintf(__('Total Opens: %d', 'popup-by-supsystic'), (int) ($campaignStats['open_total'] ?? 0))); ?>"><?php echo esc_html((int) ($campaignStats['open_total'] ?? 0)); ?></span>
                <span class="ppsgenContactCampaignSignalPill is-suspicious" title="<?php echo esc_attr(sprintf(__('Suspicious Opens: %d', 'popup-by-supsystic'), (int) ($campaignStats['open_suspicious_total'] ?? 0))); ?>"><?php echo esc_html((int) ($campaignStats['open_suspicious_total'] ?? 0)); ?></span>
                <span class="ppsgenContactCampaignSignalPill is-live" title="<?php echo esc_attr(sprintf(__('Live Opens: %d', 'popup-by-supsystic'), (int) ($campaignStats['open_live_total'] ?? 0))); ?>"><?php echo esc_html((int) ($campaignStats['open_live_total'] ?? 0)); ?></span>
              </div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Unique Opened Steps', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-warning"><?php echo esc_html((int) ($campaignStats['open_unique_steps'] ?? 0)); ?></div>
            </div>
          </div>
        </div>

        <div class="ppsgenContactCampaignPanel is-click">
          <div class="ppsgenContactCampaignPanelHeader">
            <div class="ppsgenContactCampaignPanelTitleWrap">
              <span class="ppsgenContactCampaignPanelIcon dashicons dashicons-external"></span>
              <div class="ppsgenContactCampaignPanelTitle"><?php esc_html_e('Clicks', 'popup-by-supsystic'); ?></div>
            </div>
          </div>
          <div class="ppsgenContactCampaignPanelBody">
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Click Signals', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignSignalPills">
                <span class="ppsgenContactCampaignSignalPill is-total" title="<?php echo esc_attr(sprintf(__('Total Clicks: %d', 'popup-by-supsystic'), (int) ($campaignStats['click_total'] ?? 0))); ?>"><?php echo esc_html((int) ($campaignStats['click_total'] ?? 0)); ?></span>
                <span class="ppsgenContactCampaignSignalPill is-suspicious" title="<?php echo esc_attr(sprintf(__('Suspicious Clicks: %d', 'popup-by-supsystic'), (int) ($campaignStats['click_suspicious_total'] ?? 0))); ?>"><?php echo esc_html((int) ($campaignStats['click_suspicious_total'] ?? 0)); ?></span>
                <span class="ppsgenContactCampaignSignalPill is-live" title="<?php echo esc_attr(sprintf(__('Live Clicks: %d', 'popup-by-supsystic'), (int) ($campaignStats['click_live_total'] ?? 0))); ?>"><?php echo esc_html((int) ($campaignStats['click_live_total'] ?? 0)); ?></span>
              </div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Unique Clicked Links', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-success"><?php echo esc_html((int) ($campaignStats['click_unique_links'] ?? 0)); ?></div>
            </div>
          </div>
        </div>

        <div class="ppsgenContactCampaignPanel is-log">
          <div class="ppsgenContactCampaignPanelHeader">
            <div class="ppsgenContactCampaignPanelTitleWrap">
              <span class="ppsgenContactCampaignPanelIcon dashicons dashicons-list-view"></span>
              <div class="ppsgenContactCampaignPanelTitle"><?php esc_html_e('Step Progress', 'popup-by-supsystic'); ?></div>
            </div>
          </div>
          <div class="ppsgenContactCampaignPanelBody">
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Entries', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-primary"><?php echo esc_html((int) ($campaignStats['entries_total'] ?? 0)); ?></div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Passed Steps', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-success"><?php echo esc_html((int) ($campaignStats['steps_success'] ?? 0)); ?></div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Finished Steps', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-success"><?php echo esc_html((int) ($campaignStats['steps_finished'] ?? 0)); ?></div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Skipped Steps', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-warning"><?php echo esc_html((int) ($campaignStats['steps_skipped'] ?? 0)); ?></div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Condition False', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-neutral"><?php echo esc_html((int) ($campaignStats['condition_false'] ?? 0)); ?></div>
            </div>
            <div class="ppsgenContactCampaignMetric">
              <div class="ppsgenContactCampaignMetricLabel"><?php esc_html_e('Errors', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenContactCampaignMetricValue is-danger"><?php echo esc_html((int) ($campaignStats['errors_total'] ?? 0)); ?></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  <?php } ?>
</div>
