<?php
if (!defined('ABSPATH')) {
  exit();
}
$enabled = function_exists('ppsgen_usage_tracking_enabled') && ppsgen_usage_tracking_enabled();
// PRO (CES PRO or Classic Popup PRO, valid licence or grace period) always shares the counts: no switch, the user's
// saved choice is kept for later
$forced = function_exists('ppsgen_usage_tracking_forced') && ppsgen_usage_tracking_forced();
$snapshot = is_array($this->usageSnapshot ?? null) ? $this->usageSnapshot : [];
$lastSent = (int) get_option('ppsgen_usage_last_sent', 0);
?>
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle"><?php esc_html_e('Usage data', 'popup-by-supsystic'); ?></h2>
</div>
<div class="ppsgenSettingsCard ppsgenUsageSettings">
  <?php if ($forced) { ?>
  <p><?php esc_html_e('Your PRO licence includes sharing anonymous usage counts with Supsystic. They help us see where CES works well and where people get stuck. They never include names, emails or anything about your contacts, and they never turn any feature on or off.', 'popup-by-supsystic'); ?></p>
  <p class="ppsgenUsageForced"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e('Sharing anonymous counts (part of PRO)', 'popup-by-supsystic'); ?></p>
  <?php } else { ?>
  <p><?php esc_html_e('Sharing anonymous usage counts helps us see where CES works well and where people get stuck. It is off unless you switch it on, it never includes names, emails or anything about your contacts, and it never turns any feature on or off.', 'popup-by-supsystic'); ?></p>
  <label class="ppsgenEditorLive<?php echo $enabled ? ' ppsgenEditorLiveOn' : ''; ?> ppsgenUsageSwitch">
    <input type="checkbox" class="ppsgenEditorLiveInput ppsgenUsageToggle"<?php echo $enabled ? ' checked' : ''; ?>>
    <span class="ppsgenEditorLiveTrack"></span>
    <span class="ppsgenEditorLiveText"><?php echo $enabled ? esc_html__('Sharing anonymous counts', 'popup-by-supsystic') : esc_html__('Not sharing', 'popup-by-supsystic'); ?></span>
  </label>
  <?php } ?>
  <p class="ppsgenMuted">
    <?php
    echo esc_html($lastSent > 0
      /* translators: %s: date and time */
      ? sprintf(__('Last shared: %s', 'popup-by-supsystic'), date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $lastSent))
      : __('Nothing has been shared yet.', 'popup-by-supsystic'));
    ?>
  </p>
  <details class="ppsgenUsageDetails">
    <summary><?php esc_html_e('See exactly what would be shared', 'popup-by-supsystic'); ?></summary>
    <pre><?php echo esc_html(wp_json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?></pre>
  </details>
</div>
