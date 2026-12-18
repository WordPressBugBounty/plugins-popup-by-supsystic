<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$options = $this->options;
$objId = $options['obj_id'];
$contactHeaderMeta = is_array($this->contactHeaderMeta ?? null) ? $this->contactHeaderMeta : [];
$contactHeaderStats = is_array($contactHeaderMeta['stats'] ?? null) ? $contactHeaderMeta['stats'] : [];
$incomingAttentionTotal = (int) ($contactHeaderStats['incoming_email_unhandled_total'] ?? 0);
$incomingAttentionTitle = $incomingAttentionTotal > 0
  ? sprintf(
    _n('%d new incoming email needs attention', '%d new incoming emails need attention', $incomingAttentionTotal, 'popup-by-supsystic'),
    $incomingAttentionTotal
  )
  : __('No new incoming emails need attention', 'popup-by-supsystic');
$leadClass = 'ppsgenLeadInactive';
if (($contactHeaderStats['label'] ?? '') === __('Hot', 'popup-by-supsystic')) {
  $leadClass = 'ppsgenLeadHot';
} elseif (in_array(($contactHeaderStats['label'] ?? ''), [__('Medium', 'popup-by-supsystic'), __('Warm', 'popup-by-supsystic')], true)) {
  $leadClass = 'ppsgenLeadWarm';
} elseif (($contactHeaderStats['label'] ?? '') === __('Cold', 'popup-by-supsystic')) {
  $leadClass = 'ppsgenLeadCold';
} elseif (($contactHeaderStats['label'] ?? '') === __('Unsubscribed', 'popup-by-supsystic')) {
  $leadClass = 'ppsgenLeadUnsubscribed';
} elseif (!empty($contactHeaderStats['bounced'])) {
  $leadClass = 'ppsgenLeadBounced';
}
$prefix = 'data[contact]';
$component->setNamePrefix($prefix);
?>
<div class="ppsgenModulePageTitleWrapper">
  <div class="ppsgenContactEditHeaderMain">
    <div class="ppsgenContactEditHeaderTop">
      <h2 class="ppsgenModulePageTitle">
        <?php if ($objId) {
          require_once __DIR__ . '/../listkpi.php';
          $cesName = trim(($contactHeaderMeta['first_name'] ?? '') . ' ' . ($contactHeaderMeta['last_name'] ?? ''));
          ?>
        <span class="cesAva cesAvaBig cesAva<?php echo esc_attr((string) ContactListKpiPpsgen::tone((int) $objId)); ?>" aria-hidden="true"><?php echo esc_html(ContactListKpiPpsgen::initials($contactHeaderMeta)); ?></span>
        <span class="cesCardName"><?php echo esc_html($cesName !== '' ? $cesName : (($contactHeaderMeta['email'] ?? '') !== '' ? $contactHeaderMeta['email'] : (($contactHeaderMeta['phone'] ?? '') !== '' ? $contactHeaderMeta['phone'] : __('Edit Contact', 'popup-by-supsystic')))); ?></span>
        <?php } else { ?>
        <span class="dashicons dashicons-admin-users"></span> <?php esc_html_e('Add New Contact', 'popup-by-supsystic'); ?>
        <?php } ?>
      </h2>
      <button class="ppsgenSaveBtn ppsgenObjEditSaveBtn"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Save', 'popup-by-supsystic'); ?></button>
    </div>
    <?php if ($objId) { ?>
      <div class="ppsgenContactEditHeaderMeta">
        <?php if (!empty($contactHeaderMeta['email'])) { ?>
          <div class="ppsgenContactEditHeaderEmailWrap">
            <div class="ppsgenContactEditHeaderEmail"><?php echo esc_html($contactHeaderMeta['email']); ?></div>
            <span class="ppsgenContactEditHeaderVerified<?php echo !empty($contactHeaderMeta['verified']) ? ' is-verified' : ' is-unverified'; ?>" title="<?php echo !empty($contactHeaderMeta['verified']) ? esc_attr__('Contact is verified', 'popup-by-supsystic') : esc_attr__('Contact is not verified', 'popup-by-supsystic'); ?>">
              <span class="dashicons <?php echo !empty($contactHeaderMeta['verified']) ? 'dashicons-yes-alt' : 'dashicons-dismiss'; ?>"></span>
            </span>
          </div>
        <?php } elseif (!empty($contactHeaderMeta['phone'])) { ?>
          <div class="ppsgenContactEditHeaderEmailWrap">
            <div class="ppsgenContactEditHeaderEmail"><?php echo esc_html($contactHeaderMeta['phone']); ?></div>
            <span class="ppsgenContactEditHeaderNoEmail"><?php esc_html_e('No email: never emailed', 'popup-by-supsystic'); ?></span>
          </div>
        <?php } else { ?>
          <span class="ppsgenContactEditHeaderVerified<?php echo !empty($contactHeaderMeta['verified']) ? ' is-verified' : ' is-unverified'; ?>" title="<?php echo !empty($contactHeaderMeta['verified']) ? esc_attr__('Contact is verified', 'popup-by-supsystic') : esc_attr__('Contact is not verified', 'popup-by-supsystic'); ?>">
            <span class="dashicons <?php echo !empty($contactHeaderMeta['verified']) ? 'dashicons-yes-alt' : 'dashicons-dismiss'; ?>"></span>
          </span>
        <?php } ?>
        <?php if (!empty($contactHeaderMeta['tags']) && is_array($contactHeaderMeta['tags'])) { ?>
          <div class="ppsgenContactEditHeaderTags">
            <?php foreach ($contactHeaderMeta['tags'] as $tagTitle) { ?>
              <span class="ppsgenContactEditHeaderTag"><?php echo esc_html($tagTitle); ?></span>
            <?php } ?>
          </div>
        <?php } ?>
        <div class="ppsgenContactEditHeaderStats">
          <?php if (!empty($contactHeaderStats['bounced'])) { ?>
            <span class="ppsgenContactEngagementPill ppsgenContactEngagementScore <?php echo esc_attr($leadClass); ?>"><?php esc_html_e('Bounced', 'popup-by-supsystic'); ?></span>
          <?php } else { ?>
          <span class="ppsgenContactEngagementPill ppsgenContactEngagementScore <?php echo esc_attr($leadClass); ?>"><?php echo esc_html((int) ($contactHeaderStats['percent'] ?? 0)); ?>% <?php echo esc_html($contactHeaderStats['label'] ?? __('Inactive', 'popup-by-supsystic')); ?></span>
          <?php } ?>
          <?php if (!empty($contactHeaderStats['conversion_paid_total'])) { ?>
            <span class="ppsgenContactEngagementPill ppsgenContactConversionPill">
              <span class="dashicons dashicons-chart-line" aria-hidden="true"></span>
              <?php esc_html_e('Paid', 'popup-by-supsystic'); ?>: <?php echo esc_html((int) ($contactHeaderStats['conversion_paid_total'] ?? 0)); ?>
              <?php if (!empty($contactHeaderStats['conversion_paid_value_label']) && $contactHeaderStats['conversion_paid_value_label'] !== '0') { ?>
                / <?php echo esc_html((string) $contactHeaderStats['conversion_paid_value_label']); ?>
              <?php } ?>
            </span>
          <?php } ?>
          <span class="ppsgenContactEditHeaderActivity">
            <span class="ppsgenContactIncomingIndicator<?php echo !empty($contactHeaderStats['has_unhandled_incoming_email']) ? ' is-active' : ''; ?>" title="<?php echo esc_attr__('New incoming email detected', 'popup-by-supsystic'); ?>"></span>
            <span class="ppsgenContactEditHeaderActivityText"><?php echo esc_html($contactHeaderStats['last_activity_text'] ?? __('No activity yet', 'popup-by-supsystic')); ?></span>
          </span>
        </div>
        <?php if (!empty($contactHeaderStats['bounced']) && $objId) {
          // B223: why this contact gets no newsletters or automation emails, and how to send to it again ?>
          <div class="cesBounceNote" role="status">
            <span class="dashicons dashicons-warning" aria-hidden="true"></span>
            <span class="cesBounceText"><?php esc_html_e('Email bounced: newsletters and automation emails are not sent to this address. Emails of forms still go.', 'popup-by-supsystic'); ?></span>
            <button type="button" class="ppsgenBtnSecondary cesBounceClear" data-id="<?php echo esc_attr((string) (int) $objId); ?>" data-done="<?php esc_attr_e('Marked as deliverable. Emails go to this address again.', 'popup-by-supsystic'); ?>"><?php esc_html_e('Mark email as deliverable', 'popup-by-supsystic'); ?></button>
          </div>
        <?php } ?>
      </div>
    <?php } ?>
  </div>
</div>
<form method="POST" id="ppsgenEditObjForm">
  <input type="hidden" name="plugin" value="<?php ppsgen_esc_attr(PPSGEN_PLUGIN_SHORTNAME); ?>">
  <input type="hidden" id="action" name="action" value="editContact">
  <?php if ($objId) { ?>
  <input type="hidden" name="obj_id" value="<?php ppsgen_esc_attr($objId); ?>">
  <?php } ?>
  <div class="ppsgenObjEditWrapper">
    <div class="ppsgenObjEditTabsButtons">
      <?php foreach ($this->tabs as $tabKey => $tabData) {
        if ($tabKey === 'form_submits' && !$this->getFrame()->useModule('form')) {
          continue;
        } ?>
      <div class="ppsgenObjEditTabButton<?php echo $tabKey === (isset($this->tabs['overview']) ? 'overview' : 'contact_field') ? ' ppsgenObjEditTabButtonActive' : ''; ?>" data-tab="<?php echo esc_attr($tabKey); ?>">
        <span class="ppsgenContactEditTabButtonInner">
          <span class="ppsgenContactEditTabButtonLabel"><?php echo esc_html($tabData['title']); ?></span>
          <?php if ($tabKey === 'email_chat') { ?>
            <span
              class="ppsgenContactIncomingIndicatorBadge ppsgenContactEditTabIncomingBadge<?php echo $incomingAttentionTotal > 0 ? ' is-active' : ''; ?>"
              title="<?php echo esc_attr($incomingAttentionTitle); ?>"
              data-singular-title="<?php echo esc_attr__('new incoming email needs attention', 'popup-by-supsystic'); ?>"
              data-plural-title="<?php echo esc_attr__('new incoming emails need attention', 'popup-by-supsystic'); ?>"
              data-empty-title="<?php echo esc_attr__('No new incoming emails need attention', 'popup-by-supsystic'); ?>"
            >
              <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
            </span>
          <?php } ?>
        </span>
      </div>
      <?php
      } ?>
    </div>
    <div class="ppsgenObjEditTabs">
      <?php foreach ($this->tabs as $tabKey => $tabData) {
        if ($tabKey === 'form_submits' && !$this->getFrame()->useModule('form')) {
          continue;
        } ?>
      <div class="ppsgenObjEditTab<?php echo $tabKey === (isset($this->tabs['overview']) ? 'overview' : 'contact_field') ? ' ppsgenObjEditTabActive' : ''; ?>" data-tab="<?php echo esc_attr($tabKey); ?>">
        <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

        echo $this->getFrame()->core('helper')->wpKses($tabData['content']); ?>
      </div>
      <?php
      } ?>
    </div>
  </div>
</form>
<?php $component->setNamePrefix('');
?>
