<?php
if (!defined('ABSPATH')) {
  exit();
}
/**
 * Contact card, Overview (CES 2.3.0): details, tags and options on the left, what happened in the middle, numbers,
 * automations and the email thread on the right. Read only: every "edit" link opens the tab that edits it.
 */
$ov = is_array($this->overview ?? null) ? $this->overview : [];
$stats = is_array($ov['stats'] ?? null) ? $ov['stats'] : [];
$timeline = is_array($ov['timeline'] ?? null) ? $ov['timeline'] : [];
$details = is_array($ov['details'] ?? null) ? $ov['details'] : [];
$tags = is_array($ov['tags'] ?? null) ? $ov['tags'] : [];
$automations = is_array($ov['automations'] ?? null) ? $ov['automations'] : [];
$kinds = [
  'contact_created' => ['profile', 'dashicons-admin-users'],
  'field_change' => ['profile', 'dashicons-edit'],
  'tag_log' => ['profile', 'dashicons-tag'],
  'form_submit' => ['forms', 'dashicons-feedback'],
  'eca_step_event' => ['emails', 'dashicons-email-alt'],
  'eca_flow_log' => ['automations', 'dashicons-controls-play'],
];
$now = current_time('timestamp');
$paidLabel = !empty($stats['conversion_paid_total']) && (string) ($stats['conversion_paid_value_label'] ?? '0') !== '0' ? (string) $stats['conversion_paid_value_label'] : '—';
$unhandled = (int) ($stats['incoming_email_unhandled_total'] ?? 0);
?>
<div class="cesOv">
  <div class="cesOvCol cesOvLeft">
    <section class="cesOvCard">
      <h3><span class="dashicons dashicons-id"></span><?php esc_html_e('Details', 'popup-by-supsystic'); ?></h3>
      <dl class="cesOvDl">
        <?php foreach ($details as $d) { ?>
          <dt><?php echo esc_html($d['label']); ?></dt>
          <dd><?php echo $d['value'] !== '' ? esc_html($d['value']) : '<span class="cesDash">—</span>'; ?></dd>
        <?php } ?>
      </dl>
      <a href="#" class="cesOvGo" data-go-tab="contact_field"><?php echo esc_html(sprintf(_n('Show all %d field', 'Show all %d fields', (int) ($ov['fields_total'] ?? 0), 'popup-by-supsystic'), (int) ($ov['fields_total'] ?? 0))); ?> →</a>
    </section>
    <section class="cesOvCard">
      <h3><span class="dashicons dashicons-tag"></span><?php esc_html_e('Tags', 'popup-by-supsystic'); ?></h3>
      <div class="cesOvTags">
        <?php foreach ($tags as $tag) { ?><span class="cesTagChip"><?php echo esc_html($tag); ?></span><?php } ?>
        <?php if (!$tags) { ?><span class="cesDash"><?php esc_html_e('No tags yet', 'popup-by-supsystic'); ?></span><?php } ?>
      </div>
      <a href="#" class="cesOvGo" data-go-tab="contact_tag"><?php esc_html_e('Manage tags', 'popup-by-supsystic'); ?> →</a>
    </section>
    <section class="cesOvCard">
      <h3><span class="dashicons dashicons-admin-generic"></span><?php esc_html_e('Options', 'popup-by-supsystic'); ?></h3>
      <ul class="cesOvFlags">
        <li class="<?php echo !empty($ov['verified']) ? 'cesOn' : ''; ?>"><?php echo !empty($ov['verified']) ? esc_html__('E-mail confirmed', 'popup-by-supsystic') : esc_html__('E-mail not confirmed', 'popup-by-supsystic'); ?></li>
        <li class="<?php echo !empty($ov['wp_user_id']) ? 'cesOn' : ''; ?>"><?php echo !empty($ov['wp_user_id']) ? esc_html(sprintf(__('Linked to WordPress user #%d', 'popup-by-supsystic'), (int) $ov['wp_user_id'])) : esc_html__('No WordPress user', 'popup-by-supsystic'); ?></li>
        <?php if (!empty($ov['created_at'])) { ?><li><?php echo esc_html(sprintf(__('Added %s', 'popup-by-supsystic'), date_i18n(get_option('date_format'), strtotime((string) $ov['created_at'])))); ?></li><?php } ?>
      </ul>
      <a href="#" class="cesOvGo" data-go-tab="general"><?php esc_html_e('Change options', 'popup-by-supsystic'); ?> →</a>
    </section>
  </div>

  <div class="cesOvCol cesOvMid">
    <section class="cesOvCard cesOvFeed">
      <h3><span class="dashicons dashicons-clock"></span><?php esc_html_e('Activity', 'popup-by-supsystic'); ?></h3>
      <div class="cesOvFilters" role="tablist">
        <?php foreach (['all' => __('All', 'popup-by-supsystic'), 'emails' => __('Emails', 'popup-by-supsystic'), 'forms' => __('Forms', 'popup-by-supsystic'), 'automations' => __('Automations', 'popup-by-supsystic'), 'profile' => __('Profile', 'popup-by-supsystic')] as $k => $name) { ?>
          <button type="button" class="cesOvFilter<?php echo $k === 'all' ? ' cesOn' : ''; ?>" data-kind="<?php echo esc_attr($k); ?>"><?php echo esc_html($name); ?></button>
        <?php } ?>
      </div>
      <ol class="cesOvEvents">
        <?php foreach ($timeline as $ev) {
          [$kind, $icon] = $kinds[$ev['type'] ?? ''] ?? ['profile', 'dashicons-marker'];
          $ts = (int) ($ev['time_ts'] ?? 0);
          ?>
          <li class="cesOvEvent" data-kind="<?php echo esc_attr($kind); ?>">
            <span class="cesOvIco dashicons <?php echo esc_attr($icon); ?>"></span>
            <div class="cesOvWhat">
              <b><?php echo esc_html((string) ($ev['title'] ?? '')); ?></b>
              <?php if (!empty($ev['text'])) { ?><span><?php echo esc_html(wp_strip_all_tags((string) $ev['text'])); ?></span><?php } ?>
            </div>
            <time title="<?php echo esc_attr((string) ($ev['time'] ?? '')); ?>"><?php echo $ts ? esc_html(sprintf(__('%s ago', 'popup-by-supsystic'), human_time_diff($ts, $now))) : ''; ?></time>
          </li>
        <?php } ?>
        <li class="cesOvNone"<?php echo $timeline ? ' hidden' : ''; ?>><?php esc_html_e('Nothing here yet.', 'popup-by-supsystic'); ?></li>
      </ol>
      <?php if (($ov['timeline_total'] ?? 0) > count($timeline)) { ?>
        <a href="#" class="cesOvGo" data-go-tab="logs"><?php echo esc_html(sprintf(__('All %d events', 'popup-by-supsystic'), (int) $ov['timeline_total'])); ?> →</a>
      <?php } ?>
    </section>
  </div>

  <div class="cesOvCol cesOvRight">
    <section class="cesOvCard">
      <h3><span class="dashicons dashicons-chart-bar"></span><?php esc_html_e('Stats', 'popup-by-supsystic'); ?></h3>
      <div class="cesOvStats">
        <div><small><?php esc_html_e('Opens', 'popup-by-supsystic'); ?></small><b><?php echo esc_html(number_format_i18n((int) ($stats['open_total'] ?? 0))); ?></b></div>
        <div><small><?php esc_html_e('Clicks', 'popup-by-supsystic'); ?></small><b><?php echo esc_html(number_format_i18n((int) ($stats['click_total'] ?? 0))); ?></b></div>
        <div><small><?php esc_html_e('Form submissions', 'popup-by-supsystic'); ?></small><b><?php echo esc_html(number_format_i18n((int) ($stats['total_submits'] ?? 0))); ?></b></div>
        <div><small><?php esc_html_e('Paid', 'popup-by-supsystic'); ?></small><b><?php echo esc_html($paidLabel); ?></b></div>
      </div>
      <a href="#" class="cesOvGo" data-go-tab="stats"><?php esc_html_e('All stats', 'popup-by-supsystic'); ?> →</a>
    </section>
    <?php if (!empty($ov['eca'])) { ?>
    <section class="cesOvCard">
      <h3><span class="dashicons dashicons-controls-play"></span><?php esc_html_e('Automations', 'popup-by-supsystic'); ?></h3>
      <?php $in = array_values(array_filter($automations, static function ($a) {
        return !empty($a['in_it']);
      })); ?>
      <?php foreach ($in as $a) { ?>
        <div class="cesOvFlow"><b><?php echo esc_html((string) $a['name']); ?></b><span class="cesFlowChip<?php echo empty($a['running']) ? ' cesFlowDone' : ''; ?>"><?php echo !empty($a['running']) ? esc_html__('In it', 'popup-by-supsystic') : esc_html__('Paused', 'popup-by-supsystic'); ?></span></div>
      <?php } ?>
      <?php if (!$in) { ?><p class="cesDash"><?php esc_html_e('Not in an automation.', 'popup-by-supsystic'); ?></p><?php } ?>
      <a href="#" class="cesOvGo" data-go-tab="email_campaigns"><?php esc_html_e('Email campaigns', 'popup-by-supsystic'); ?> →</a>
    </section>
    <section class="cesOvCard">
      <h3><span class="dashicons dashicons-format-chat"></span><?php esc_html_e('Email chat', 'popup-by-supsystic'); ?></h3>
      <p class="<?php echo $unhandled ? 'cesOvWarn' : 'cesDash'; ?>"><?php echo $unhandled ? esc_html(sprintf(_n('%d reply waiting', '%d replies waiting', $unhandled, 'popup-by-supsystic'), $unhandled)) : esc_html__('No new replies', 'popup-by-supsystic'); ?></p>
      <a href="#" class="ppsgenBtnSecondary cesOvThread" data-go-tab="email_chat"><?php esc_html_e('Open thread', 'popup-by-supsystic'); ?></a>
    </section>
    <?php } ?>
  </div>
</div>
