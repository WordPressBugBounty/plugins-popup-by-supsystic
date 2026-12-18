<?php
if (!defined('ABSPATH')) {
  exit();
} ?>
<div class="ppsgenDashContentWrapper">
  <?php $proLicenseNotice = is_array($this->proLicenseNotice ?? null) ? $this->proLicenseNotice : []; ?>
  <?php if (!empty($proLicenseNotice['state'])) { ?>
    <div class="ppsgenProLicenseStateNotice ppsgenProLicenseStateNotice-<?php echo esc_attr($proLicenseNotice['state']); ?><?php echo !empty($proLicenseNotice['item_locked']) ? ' ppsgenProLicenseStateNotice-locked' : ''; ?>">
      <span class="ppsgenProLicenseStateNoticeIcon dashicons <?php echo !empty($proLicenseNotice['item_locked']) ? 'dashicons-lock' : 'dashicons-warning'; ?>"></span>
      <div class="ppsgenProLicenseStateNoticeText">
        <?php if (!empty($proLicenseNotice['item_locked'])) { ?>
          <strong><?php esc_html_e('View-only: renew your PRO licence to edit this item.', 'popup-by-supsystic'); ?></strong>
          <span><?php esc_html_e('This item was built with PRO. It keeps working on your site exactly as before and its statistics stay available. While your licence is expired you can only enable or disable it (Save stores the Enabled status only) or delete it.', 'popup-by-supsystic'); ?></span>
        <?php } elseif ($proLicenseNotice['state'] === 'expiring') { ?>
          <strong>
            <?php
            /* translators: 1: license end date, 2: days left */
            echo esc_html(sprintf(_n('Your PRO licence ends on %1$s, in %2$d day.', 'Your PRO licence ends on %1$s, in %2$d days.', $proLicenseNotice['days_left'], 'popup-by-supsystic'), $proLicenseNotice['date_end'], $proLicenseNotice['days_left']));
            ?>
          </strong>
          <span>
            <?php
            /* translators: %s: e.g. "4 popups, 2 forms and 3 automations" */
            echo esc_html(sprintf(__('Renew at the same price you joined at. If it lapses, everything you built keeps working, but %s become view-only, new items get Free features only, your emails carry the Supsystic footer again, and updates and support stop.', 'popup-by-supsystic'), $proLicenseNotice['items']));
            ?>
          </span>
        <?php } elseif ($proLicenseNotice['state'] === 'grace') { ?>
          <strong>
            <?php
            /* translators: 1: license expiration date, 2: days left in the grace period */
            echo esc_html(sprintf(_n('Your PRO licence expired on %1$s. PRO stays fully available for %2$d more day.', 'Your PRO licence expired on %1$s. PRO stays fully available for %2$d more days.', $proLicenseNotice['grace_days_left'], 'popup-by-supsystic'), $proLicenseNotice['date_end'], $proLicenseNotice['grace_days_left']));
            ?>
          </strong>
          <span>
            <?php
            /* translators: %s: date when PRO editing will be frozen */
            echo esc_html(sprintf(__('Renew before %s. After that everything you built keeps working, but PRO popups, forms and email campaigns become view-only, new items get Free features only, and updates and support stop.', 'popup-by-supsystic'), $proLicenseNotice['grace_end']));
            ?>
          </span>
        <?php } else { ?>
          <strong>
            <?php
            /* translators: %s: license expiration date */
            echo esc_html(sprintf(__('Your PRO licence expired on %s.', 'popup-by-supsystic'), $proLicenseNotice['date_end']));
            ?>
          </strong>
          <span><?php esc_html_e('Everything you built keeps working, including tracking, statistics and email sending. PRO popups, forms and email campaigns are view-only, new items get Free features only, and updates and support are paused until you renew.', 'popup-by-supsystic'); ?></span>
        <?php } ?>
      </div>
      <div class="ppsgenProLicenseStateNoticeActions">
        <a class="ppsgenProLicenseStateNoticeBtn ppsgenProLicenseStateNoticeBtnPrimary" href="<?php echo esc_url($proLicenseNotice['renew_url']); ?>" target="_blank" rel="noopener noreferrer">
          <span class="dashicons dashicons-update"></span>
          <?php echo !empty($proLicenseNotice['item_locked']) ? esc_html__('Renew to edit', 'popup-by-supsystic') : esc_html__('Renew licence', 'popup-by-supsystic'); ?>
        </a>
        <a class="ppsgenProLicenseStateNoticeBtn" href="<?php echo esc_url($proLicenseNotice['license_url']); ?>">
          <span class="dashicons dashicons-admin-network"></span>
          <?php esc_html_e('Licence', 'popup-by-supsystic'); ?>
        </a>
        <?php if ($proLicenseNotice['state'] === 'expiring') { ?>
          <a class="ppsgenProLicenseStateNoticeBtn ppsgenProLicenseExpiryDismiss" href="#" data-milestone="<?php echo esc_attr($proLicenseNotice['milestone']); ?>"><?php esc_html_e('Remind me later', 'popup-by-supsystic'); ?></a>
        <?php } ?>
      </div>
    </div>
  <?php } ?>
  <?php
  // CES 2.3.0: modules that had been turned off were turned on (modules/dashboard/modules_on.php): what is Off now,
  // and the emails that waited in the queue from before (they go only when the owner says so)
  if (class_exists('CesModulesOnPpsgen') && current_user_can('manage_options')) {
    [$cesOnReport, $cesOnHeld] = CesModulesOnPpsgen::notice();
    if ($cesOnReport || $cesOnHeld) { ?>
    <div class="cesModulesOn" role="status">
      <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
      <div class="cesModulesOnText">
        <?php if ($cesOnReport) {
          $offParts = [];
          if (!empty($cesOnReport['popups'])) {
            $offParts[] = sprintf(_n('%d popup', '%d popups', (int) $cesOnReport['popups'], 'popup-by-supsystic'), (int) $cesOnReport['popups']);
          }
          if (!empty($cesOnReport['forms'])) {
            $offParts[] = sprintf(_n('%d form', '%d forms', (int) $cesOnReport['forms'], 'popup-by-supsystic'), (int) $cesOnReport['forms']);
          }
          if (!empty($cesOnReport['chains'])) {
            $offParts[] = sprintf(_n('%d automation or newsletter', '%d automations and newsletters', (int) $cesOnReport['chains'], 'popup-by-supsystic'), (int) $cesOnReport['chains']);
          } ?>
          <b><?php echo esc_html(sprintf(__('Turned on: %s.', 'popup-by-supsystic'), implode(', ', CesModulesOnPpsgen::names(array_merge((array) $cesOnReport['modules'], (array) $cesOnReport['ext']))))); ?></b>
          <?php if ($offParts) { ?>
            <span><?php echo esc_html(sprintf(__('Every module of CES is always on now. Your %s are Off, so nothing new appeared on your site: switch them on when ready.', 'popup-by-supsystic'), implode(', ', $offParts))); ?></span>
          <?php } else { ?>
            <span><?php esc_html_e('Every module of CES is always on now.', 'popup-by-supsystic'); ?></span>
          <?php } ?>
        <?php } ?>
        <?php if ($cesOnHeld) { ?>
          <span class="cesModulesOnQueue"><?php echo esc_html(sprintf(_n('%d email waited in the sending queue from before and is on hold: nothing goes out until you choose.', '%d emails waited in the sending queue from before and are on hold: nothing goes out until you choose.', $cesOnHeld, 'popup-by-supsystic'), $cesOnHeld)); ?></span>
        <?php } ?>
      </div>
      <div class="cesModulesOnActs">
        <?php if ($cesOnHeld) { ?>
          <button type="button" class="ppsgenBtnPrimary cesModulesOnBtn" data-op="send"><?php esc_html_e('Send them', 'popup-by-supsystic'); ?></button>
          <button type="button" class="cesModulesOnBtn cesModulesOnDanger" data-op="delete" data-confirm="<?php esc_attr_e('Delete these emails from the queue? They will not be sent.', 'popup-by-supsystic'); ?>"><?php esc_html_e('Delete them', 'popup-by-supsystic'); ?></button>
        <?php } ?>
        <?php if ($cesOnReport && !$cesOnHeld) { ?>
          <button type="button" class="cesModulesOnBtn cesModulesOnClose" data-op="dismiss" aria-label="<?php esc_attr_e('Close', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-no-alt"></span></button>
        <?php } ?>
      </div>
    </div>
  <?php }
  } ?>
  <?php
  // The review request after a moment of success (core/ReviewRequest.php), the same card as in the other Supsystic
  // plugins; it replaces the old Home notice. Printed outside wp_kses: it has SVG and data attributes
  $card = class_exists('PpsgenReviewRequest') ? PpsgenReviewRequest::instance()->getCard() : null;
  if ($card) {
    include __DIR__ . '/review_card.php';
  }
  ?>
  <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
  echo $this->frame->core('helper')->wpKses($this->moduleContent); ?>
</div>
