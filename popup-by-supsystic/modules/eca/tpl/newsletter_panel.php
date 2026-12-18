<?php
if (!defined('ABSPATH')) {
  exit();
}
/**
 * Newsletter compose panel (CES 2.3.0): To / details / send on the left, how it looks in an inbox and a check before
 * sending on the right. The fields and actions are the same as before (same classes, autosave and AJAX).
 */
$newsletter = is_array($this->newsletter ?? null) ? $this->newsletter : [];
$state = $newsletter['state'] ?? [];
$status = (string) ($state['status'] ?? 'draft');
$chainId = (int) ($this->options['obj_id'] ?? 0);
$dateFormat = get_option('date_format') . ' ' . get_option('time_format');
$isSent = in_array($status, ['preparing', 'sending', 'sent'], true);
$statusText = [
  'draft' => __('Draft — not sent yet', 'popup-by-supsystic'),
  'scheduled' => sprintf(__('Scheduled for %s', 'popup-by-supsystic'), date_i18n($dateFormat, (int) ($state['send_at'] ?? 0))),
  'preparing' => __('Preparing the recipient list…', 'popup-by-supsystic'),
  'sending' => sprintf(__('Sending since %s', 'popup-by-supsystic'), date_i18n($dateFormat, (int) ($state['sent_at'] ?? 0))),
  'sent' => sprintf(__('Sent on %s', 'popup-by-supsystic'), date_i18n($dateFormat, (int) ($state['sent_at'] ?? 0))),
];
$sendTo = (string) ($newsletter['label'] ?? __('All contacts', 'popup-by-supsystic'));
$lists = is_array($newsletter['lists'] ?? null) ? $newsletter['lists'] : [];
$listId = (string) ($newsletter['list_id'] ?? '');
$minSchedule = date('Y-m-d\TH:i', current_time('timestamp') + 5 * MINUTE_IN_SECONDS);
$extras = is_array($newsletter['extras'] ?? null) ? $newsletter['extras'] : ['preview_text' => '', 'reply_to' => '', 'utm' => false];
$first = is_array($newsletter['first_step'] ?? null) ? $newsletter['first_step'] : ['subject' => '', 'has_content' => false];
$audience = $isSent ? (int) ($state['recipients'] ?? 0) : (int) ($newsletter['audience'] ?? 0);
$checks = [
  [$audience > 0, $audience > 0 ? sprintf(_n('%s contact will get it', '%s contacts will get it', $audience, 'popup-by-supsystic'), number_format_i18n($audience)) : __('Nobody is in “Send to” yet', 'popup-by-supsystic')],
  [$first['subject'] !== '', $first['subject'] !== '' ? __('Has a subject', 'popup-by-supsystic') : __('No subject yet — set it in the email', 'popup-by-supsystic')],
  [!empty($first['has_content']), !empty($first['has_content']) ? __('The email has content', 'popup-by-supsystic') : __('The email is empty — write it below', 'popup-by-supsystic')],
  [(string) ($extras['preview_text'] ?? '') !== '', (string) ($extras['preview_text'] ?? '') !== '' ? __('Has preview text', 'popup-by-supsystic') : __('No preview text (optional)', 'popup-by-supsystic'), true],
];
?>
<div class="ppsgenNewsletterPanel cesNl" data-chain-id="<?php echo esc_attr($chainId); ?>">
  <div class="cesNlMain">
    <section class="cesNlCard">
      <h3><span class="dashicons dashicons-groups"></span><?php esc_html_e('To', 'popup-by-supsystic'); ?>
        <span class="ppsgenNlStatus ppsgenNlStatus-<?php echo esc_attr($status); ?> cesStat cesStat-<?php echo esc_attr($status); ?>"><?php echo esc_html($statusText[$status] ?? ''); ?></span>
      </h3>
      <div class="cesNlRow">
        <span class="ppsgenNlLabel"><?php esc_html_e('Send to', 'popup-by-supsystic'); ?></span>
        <span class="ppsgenNlSendTo">
          <?php if (!$isSent && !empty($lists)) { ?>
            <select class="ppsgenNewsletterListSelect" aria-label="<?php esc_attr_e('Send to', 'popup-by-supsystic'); ?>">
              <option value=""<?php selected($listId, ''); ?>><?php esc_html_e('Tags in Send to & options', 'popup-by-supsystic'); ?></option>
              <?php foreach ($lists as $list) { ?>
                <option value="<?php echo esc_attr($list['id']); ?>"<?php selected($listId, (string) $list['id']); ?>><?php echo esc_html(sprintf(__('List: %s', 'popup-by-supsystic'), $list['name'])); ?></option>
              <?php } ?>
            </select>
          <?php } else { ?>
            <span class="cesChip cesChipStrong"><?php echo esc_html($sendTo); ?></span>
          <?php } ?>
          <span class="ppsgenNlCount cesChip cesChipPri"><?php echo esc_html(sprintf(_n('%s contact', '%s contacts', $audience, 'popup-by-supsystic'), number_format_i18n($audience))); ?></span>
          <?php if (!$isSent && $listId === '') { ?>
            <a href="#" class="ppsgenNewsletterOpenOptions"><?php esc_html_e('Change tags', 'popup-by-supsystic'); ?></a>
          <?php } elseif (!$isSent) { ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=contact_list')); ?>"><?php esc_html_e('Manage lists', 'popup-by-supsystic'); ?></a>
          <?php } ?>
          <?php if (!$isSent && !empty($newsletter['bounced'])) {
            // B223: bounced addresses are left out of the send (no need to forbid their tag) ?>
            <span class="ppsgenNlWarn ppsgenNlBounced" title="<?php esc_attr_e('Their email bounced: they do not get newsletters or automation emails until "Mark email as deliverable" on the contact.', 'popup-by-supsystic'); ?>">
              <?php echo esc_html(sprintf(_n('%s bounced excluded', '%s bounced excluded', (int) $newsletter['bounced'], 'popup-by-supsystic'), number_format_i18n((int) $newsletter['bounced']))); ?>
            </span>
          <?php } ?>
          <?php if (!$isSent && !empty($newsletter['beyond_limit'])) { ?>
            <span class="ppsgenNlWarn">
              <?php echo esc_html(sprintf(_n('%s is beyond the 500 Free contacts', '%s are beyond the 500 Free contacts', (int) $newsletter['beyond_limit'], 'popup-by-supsystic'), number_format_i18n((int) $newsletter['beyond_limit']))); ?>
              <a class="ppsgenPartOfChip" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=settings_pro')); ?>">PRO</a>
            </span>
          <?php } ?>
        </span>
      </div>
    </section>

    <section class="cesNlCard ppsgenNlFields">
      <h3><span class="dashicons dashicons-email-alt"></span><?php esc_html_e('Inbox details', 'popup-by-supsystic'); ?><span class="ppsgenNlSaved"></span></h3>
      <label class="cesNlRow ppsgenNlField" data-row="preview">
        <span class="ppsgenNlLabel"><?php esc_html_e('Preview text', 'popup-by-supsystic'); ?><small><?php esc_html_e('next to the subject in the inbox', 'popup-by-supsystic'); ?></small></span>
        <?php if ($isSent) { ?>
          <span class="ppsgenNlValue"><?php echo $extras['preview_text'] !== '' ? esc_html($extras['preview_text']) : '—'; ?></span>
        <?php } else { ?>
          <input type="text" class="ppsgenNewsletterPreviewText ppsgenNlAutosave" maxlength="150" value="<?php echo esc_attr($extras['preview_text']); ?>" placeholder="<?php esc_attr_e('Shown next to the subject in the inbox', 'popup-by-supsystic'); ?>">
        <?php } ?>
      </label>
      <label class="cesNlRow ppsgenNlField" data-row="reply">
        <span class="ppsgenNlLabel"><?php esc_html_e('Reply-to', 'popup-by-supsystic'); ?></span>
        <?php if ($isSent) { ?>
          <span class="ppsgenNlValue"><?php echo $extras['reply_to'] !== '' ? esc_html($extras['reply_to']) : esc_html__('the sender address', 'popup-by-supsystic'); ?></span>
        <?php } else { ?>
          <input type="email" class="ppsgenNewsletterReplyTo ppsgenNlAutosave" value="<?php echo esc_attr($extras['reply_to']); ?>" placeholder="<?php esc_attr_e('the sender address', 'popup-by-supsystic'); ?>">
        <?php } ?>
      </label>
      <label class="cesNlRow ppsgenNlField" data-row="click">
        <span class="ppsgenNlLabel"><?php esc_html_e('Tag people who click', 'popup-by-supsystic'); ?></span>
        <?php if (!empty($newsletter['can_tag_clicks'])) { ?>
          <?php if ($isSent) { ?>
            <span class="ppsgenNlValue"><?php echo ($newsletter['click_tag'] ?? '') !== '' ? esc_html($newsletter['click_tag']) : '—'; ?></span>
          <?php } else { ?>
            <input type="text" class="ppsgenNewsletterClickTag ppsgenNlAutosave" list="ppsgenNewsletterTagList" value="<?php echo esc_attr($newsletter['click_tag'] ?? ''); ?>" placeholder="<?php esc_attr_e('e.g. spring-offer', 'popup-by-supsystic'); ?>">
            <datalist id="ppsgenNewsletterTagList"><?php foreach ((array) ($newsletter['all_tags'] ?? []) as $tagSlug) { ?><option value="<?php echo esc_attr($tagSlug); ?>"></option><?php } ?></datalist>
          <?php } ?>
        <?php } else { ?>
          <span class="ppsgenNlValue"><?php esc_html_e('so a popup or automation can follow up', 'popup-by-supsystic'); ?> <a class="ppsgenPartOfChip" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=settings_pro')); ?>">PRO</a></span>
        <?php } ?>
      </label>
      <label class="cesNlRow ppsgenNlCheck" title="<?php esc_attr_e('Adds utm_source=newsletter, utm_medium=email and the newsletter name to links to your site, so your analytics shows these visits', 'popup-by-supsystic'); ?>">
        <span class="ppsgenNlLabel"><?php esc_html_e('Analytics', 'popup-by-supsystic'); ?></span>
        <span><input type="checkbox" class="ppsgenNewsletterUtm ppsgenNlAutosave"<?php checked($extras['utm']); ?><?php disabled($isSent); ?>> <?php esc_html_e('UTM tags on links', 'popup-by-supsystic'); ?></span>
      </label>
      <?php if ($isSent) { ?>
        <div class="cesNlRow ppsgenNlField" data-row="opened">
          <span class="ppsgenNlLabel"><?php esc_html_e('Opened / clicked', 'popup-by-supsystic'); ?></span>
          <span class="ppsgenNlValue"><?php echo esc_html(number_format_i18n((float) $state['opened_rate'], 1) . '% / ' . number_format_i18n((float) $state['clicked_rate'], 1) . '%'); ?></span>
        </div>
      <?php } ?>
    </section>

    <section class="cesNlCard cesNlSendCard">
      <h3><span class="dashicons dashicons-controls-play"></span><?php esc_html_e('Send', 'popup-by-supsystic'); ?></h3>
      <div class="ppsgenNewsletterPanelActions cesNlActs">
        <a class="ppsgenBtnSecondary ppsgenNewsletterAction" data-action="sendNewsletterTest"><span class="dashicons dashicons-email"></span> <?php esc_html_e('Send test', 'popup-by-supsystic'); ?></a>
        <?php if ($status === 'draft') { ?>
          <span class="cesNlSchedule">
            <input type="datetime-local" class="ppsgenNewsletterScheduleInput" min="<?php echo esc_attr($minSchedule); ?>" aria-label="<?php esc_attr_e('Send at', 'popup-by-supsystic'); ?>">
            <a class="ppsgenBtnSecondary ppsgenNewsletterAction" data-action="scheduleNewsletter"><span class="dashicons dashicons-calendar-alt"></span> <?php esc_html_e('Schedule', 'popup-by-supsystic'); ?></a>
          </span>
        <?php } elseif ($status === 'scheduled') { ?>
          <a class="ppsgenBtnSecondary ppsgenNewsletterAction" data-action="cancelNewsletterSchedule"><span class="dashicons dashicons-dismiss"></span> <?php esc_html_e('Cancel schedule', 'popup-by-supsystic'); ?></a>
        <?php } ?>
        <?php if (in_array($status, ['draft', 'scheduled'], true)) { ?>
          <a
            class="ppsgenBtnPrimary ppsgenNewsletterAction ppsgenNlSendNow"
            data-action="sendNewsletterNow"
            data-confirm="<?php echo esc_attr(sprintf(__('Send this newsletter now to about %s contacts? This cannot be undone.', 'popup-by-supsystic'), number_format_i18n((int) $newsletter['audience']))); ?>"
          ><span class="dashicons dashicons-controls-play"></span> <?php esc_html_e('Send now', 'popup-by-supsystic'); ?></a>
        <?php } ?>
      </div>
      <?php if (!$isSent) { ?>
        <p class="ppsgenNewsletterPanelHint"><?php esc_html_e('Build the email in Design and press Save. Unsubscribed people are always left out. Newsletters don’t use your 1 Free automation.', 'popup-by-supsystic'); ?></p>
      <?php } ?>
    </section>
  </div>

  <aside class="cesNlSide">
    <section class="cesNlCard">
      <h4><?php esc_html_e('In the inbox', 'popup-by-supsystic'); ?></h4>
      <div class="cesInbox">
        <div class="cesInboxRow cesInboxGhost"><i></i><span><b></b><em></em></span></div>
        <div class="cesInboxRow cesInboxMe">
          <i><?php echo esc_html(function_exists('mb_substr') ? mb_strtoupper(mb_substr((string) get_bloginfo('name'), 0, 1)) : ''); ?></i>
          <span>
            <b><?php echo esc_html((string) get_bloginfo('name')); ?></b>
            <span class="cesInboxLine"><strong class="cesInboxSubject"><?php echo esc_html($first['subject'] !== '' ? $first['subject'] : __('(no subject yet)', 'popup-by-supsystic')); ?></strong> — <span class="cesInboxPreview"><?php echo esc_html($extras['preview_text'] !== '' ? $extras['preview_text'] : __('preview text', 'popup-by-supsystic')); ?></span></span>
          </span>
        </div>
        <div class="cesInboxRow cesInboxGhost"><i></i><span><b></b><em></em></span></div>
      </div>
    </section>
    <section class="cesNlCard">
      <h4><?php esc_html_e('Before sending', 'popup-by-supsystic'); ?></h4>
      <ul class="cesNlChecks">
        <?php foreach ($checks as $c) { ?>
          <li class="<?php echo $c[0] ? 'cesOk' : (!empty($c[2]) ? 'cesSoft' : 'cesWarn'); ?>"><?php echo esc_html($c[1]); ?></li>
        <?php } ?>
      </ul>
    </section>
  </aside>
</div>
