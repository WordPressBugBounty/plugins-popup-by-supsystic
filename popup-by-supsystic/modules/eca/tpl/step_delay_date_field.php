<?php
// CES 2.3.0 automation step › Delay "From a date field" (free and PRO step editors): send N minutes / hours / days
// before or after a date in a contact field (an appointment, a birthday), at that date's time, the time in a second
// field, or a set time. EcaModelPpsgen::dateFieldMoment works it out. Expects $component (prefix = step options).
if (!defined('ABSPATH')) {
  exit();
}
$dfFields = (array) FramePpsgen::getInstance()->getModule('contact')->getSubmod('contact_field')->getModel()->getAllContactFields(true);
$dfDates = [];
$dfTimes = ['' => __('No time field: send at a set time', 'popup-by-supsystic')];
foreach ($dfFields as $dfField) {
  $dfSlug = (string) ($dfField['slug'] ?? '');
  $dfType = strtolower((string) ($dfField['field_type'] ?? ''));
  $dfLabel = (string) ($dfField['label'] ?? $dfSlug);
  if ($dfSlug === '') {
    continue;
  }
  if (in_array($dfType, ['date', 'datetime', 'datetime-local', 'datetime_local', 'pro_2'], true)) {
    $dfDates[$dfSlug] = $dfLabel;
  } elseif (in_array($dfType, ['time', 'pro_6'], true) || preg_match('/time/i', $dfSlug . ' ' . $dfLabel)) {
    $dfTimes[$dfSlug] = $dfLabel;
  }
}
if (empty($dfDates)) {
  $dfDates = ['' => __('No date field yet: add one in Contacts › Contact fields', 'popup-by-supsystic')];
}
?>
<span class="ppsgenEcaDelayDateField cesDelayDateField" hidden>
  <span class="cesDdfLine">
    <?php esc_html_e('Send', 'popup-by-supsystic'); ?>
    <?php $component->number('[delay_field_amount]', ['value' => '1', 'attrs' => 'class="ppsgenW60" min="0"']); ?>
    <?php $component->select('[delay_field_unit]', ['options' => ['minutes' => __('minute(s)', 'popup-by-supsystic'), 'hours' => __('hour(s)', 'popup-by-supsystic'), 'days' => __('day(s)', 'popup-by-supsystic')], 'selected' => 'days']); ?>
    <?php $component->select('[delay_field_dir]', ['options' => ['before' => __('before', 'popup-by-supsystic'), 'after' => __('after', 'popup-by-supsystic')], 'selected' => 'before']); ?>
    <?php $component->select('[delay_field]', ['options' => $dfDates, 'selected' => (string) array_key_first($dfDates)]); ?>
  </span>
  <span class="cesDdfLine">
    <?php esc_html_e('Time from', 'popup-by-supsystic'); ?>
    <?php $component->select('[delay_field_time]', ['options' => $dfTimes, 'selected' => '']); ?>
    <span class="cesDdfAt"><?php esc_html_e('at', 'popup-by-supsystic'); ?> <?php $component->input('[delay_field_send_time]', ['type' => 'time', 'value' => '09:00', 'attrs' => 'class="cesDdfTimeInput"']); ?></span>
  </span>
  <span class="cesDdfLine">
    <?php esc_html_e('If that moment has already passed:', 'popup-by-supsystic'); ?>
    <?php $component->select('[delay_field_past]', ['options' => ['skip' => __('Skip this step', 'popup-by-supsystic'), 'now' => __('Send now', 'popup-by-supsystic')], 'selected' => 'skip']); ?>
  </span>
  <label class="cesDdfLine cesDdfYearly">
    <input type="hidden" name="data[chain][step_options][delay_field_yearly]" value="0">
    <input type="checkbox" name="data[chain][step_options][delay_field_yearly]" value="1">
    <?php esc_html_e('Every year on this date (birthdays, anniversaries)', 'popup-by-supsystic'); ?>
  </label>
  <small class="cesDdfNote"><?php esc_html_e('Site time zone. An empty or wrong date skips the step (see the flow log); a changed date moves the waiting time.', 'popup-by-supsystic'); ?></small>
</span>
