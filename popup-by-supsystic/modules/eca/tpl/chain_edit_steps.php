<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$options = $this->options;
$settings = !empty($options['settings']) ? $options['settings'] : '';
$steps = !empty($options['steps']) ? $options['steps'] : [];
if (!empty($steps)) {
  usort($steps, function ($a, $b) {
    return ($a['step_order'] ?? 0) <=> ($b['step_order'] ?? 0);
  });
}
$prefix = 'data[chain]';
$component->setNamePrefix('');
?>

<?php
// CES 2.3.0 flow: each step as a card (when it goes out, how it did); the step elements and their data stay
$cesModel = $this->getModel();
$cesChainId = (int) ($options['obj_id'] ?? ($options['id'] ?? 0));
// who enters, in words: the same entry options the Options tab edits
$cesSet = is_array($settings) ? $settings : [];
$cesEntry = [];
$cesTagIds = array_filter(array_map('strval', (array) ($cesSet['entry_tag_yes'] ?? [])));
if ($cesTagIds) {
  $cesTagNames = (array) $this->frame->getModule('contact')->getSubmod('contact_tag')->getModel()->getAllContactTags(true);
  $cesNames = [];
  foreach ($cesTagIds as $cesTid) {
    if (isset($cesTagNames[$cesTid])) {
      $cesNames[] = (string) $cesTagNames[$cesTid];
    }
  }
  if ($cesNames) {
    $cesEntry[] = sprintf(count($cesNames) > 1 && ($cesSet['entry_tag_yes_condition'] ?? 'or') === 'and' ? __('has tags %s', 'popup-by-supsystic') : _n('has tag %s', 'has a tag: %s', count($cesNames), 'popup-by-supsystic'), implode(', ', $cesNames));
  }
}
// list ids are short hex strings (an int cast lost them)
$cesListId = (string) ($cesSet['entry_list_id'] ?? '');
if ($cesListId !== '') {
  $cesContactModel = $this->frame->getModule('contact')->getModel();
  foreach (method_exists($cesContactModel, 'getSavedContactLists') ? (array) $cesContactModel->getSavedContactLists() : [] as $cesList) {
    if ((string) ($cesList['id'] ?? '') === $cesListId) {
      $cesEntry[] = sprintf(__('on list %s', 'popup-by-supsystic'), (string) $cesList['name']);
    }
  }
}
if (!empty($cesSet['is_verified'])) {
  $cesEntry[] = __('confirmed e-mail', 'popup-by-supsystic');
}
// CES 2.3.0 purchase triggers: the start event comes first ("WooCommerce: a cart is abandoned" → "A cart is abandoned")
$cesEvent = (string) ($cesSet['entry_event'] ?? '');
if ($cesEvent !== '' && class_exists('CesCommercePpsgen')) {
  $cesEvents = CesCommercePpsgen::labels(true);
  if (isset($cesEvents[$cesEvent])) {
    array_unshift($cesEntry, (string) $cesEvents[$cesEvent]);
  }
}
$cesEntryText = $cesEntry ? implode(' · ', $cesEntry) : __('Every contact', 'popup-by-supsystic');
$cesChainStats = $cesChainId ? (array) $cesModel->getChainStats($cesChainId) : [];
$cesUnits = ['minutes' => [__('%d min', 'popup-by-supsystic'), __('%d min', 'popup-by-supsystic')], 'hours' => [__('%d hour', 'popup-by-supsystic'), __('%d hours', 'popup-by-supsystic')], 'days' => [__('%d day', 'popup-by-supsystic'), __('%d days', 'popup-by-supsystic')]];
$cesWhen = static function (array $st) use ($cesUnits) {
  // same defaults as EcaModel::normalizeStepScheduleOptions (a step never saved waits 1 day)
  $n = max(0, (int) ($st['delay_time'] ?? 1));
  $u = (string) ($st['delay_unit'] ?? 'days');
  if ($u === 'specific_day_of_month') {
    return sprintf(__('on day %d of the month', 'popup-by-supsystic'), min(31, max(1, (int) ($st['delay_day_of_month'] ?? 1))));
  }
  if ($u === 'specific_date') {
    $d = strtotime((string) ($st['delay_specific_date'] ?? ''));
    return $d ? sprintf(__('on %s', 'popup-by-supsystic'), date_i18n(get_option('date_format'), $d)) : __('on a set date', 'popup-by-supsystic');
  }
  if ($u === 'date_field') {
    // CES 2.3.0: "1 day before Preferred date", "on Birthday, every year"
    $fu = isset($cesUnits[$st['delay_field_unit'] ?? '']) ? $st['delay_field_unit'] : 'days';
    $amt = max(0, (int) ($st['delay_field_amount'] ?? 1));
    $field = ucfirst(str_replace(['form_', '_'], ['', ' '], (string) ($st['delay_field'] ?? '')));
    $text = $amt <= 0
      ? sprintf(__('on %s', 'popup-by-supsystic'), $field)
      : sprintf(($st['delay_field_dir'] ?? 'before') === 'after' ? __('%1$s after %2$s', 'popup-by-supsystic') : __('%1$s before %2$s', 'popup-by-supsystic'), sprintf($amt === 1 ? $cesUnits[$fu][0] : $cesUnits[$fu][1], $amt), $field);
    return !empty($st['delay_field_yearly']) && (string) $st['delay_field_yearly'] === '1' ? sprintf(__('%s, every year', 'popup-by-supsystic'), $text) : $text;
  }
  if (!isset($cesUnits[$u])) {
    $u = 'days';
  }
  return $n <= 0 ? __('right away', 'popup-by-supsystic') : sprintf(__('after %s', 'popup-by-supsystic'), sprintf($n === 1 ? $cesUnits[$u][0] : $cesUnits[$u][1], $n));
};
?>
<div class="ppsgenChainStepsWrapper cesFlow">
  <div class="cesFlowEntry" role="button" tabindex="0" data-go-tab="options" title="<?php esc_attr_e('Change who enters in Options', 'popup-by-supsystic'); ?>">
    <span class="cesFlowIco cesFlowIcoEntry dashicons dashicons-flag"></span>
    <span class="cesFlowWhat"><b><?php esc_html_e('Entry', 'popup-by-supsystic'); ?></b><small><?php echo esc_html($cesEntryText); ?></small></span>
    <span class="cesFlowNum"><b><?php echo esc_html(number_format_i18n((int) ($cesChainStats['total'] ?? 0))); ?></b><small><?php esc_html_e('entered', 'popup-by-supsystic'); ?></small></span>
    <?php
    // CES 2.3.0: how many existing contacts the saved entry rules match now (they are not in it yet)
    $cesEntryModule = $this->frame->getModule('ecaExt') ?: $this->frame->getModule('eca');
    if ($cesChainId > 0 && $cesEntryModule && method_exists($cesEntryModule->getModel(), 'countEntryAudience') && !$cesModel->isNewsletter($cesChainId)) {
      $cesEntryMatch = $cesEntryModule->getModel()->countEntryAudience($cesChainId);
      // an automation that starts on an event shows no count (people enter when the event happens) ?>
      <span class="cesFlowNum cesFlowMatch"<?php echo !empty($cesEntryMatch['event']) ? ' hidden' : ''; ?> title="<?php esc_attr_e('Existing contacts that match the entry rules now and are not in this automation yet', 'popup-by-supsystic'); ?>"><b><?php echo esc_html(number_format_i18n($cesEntryMatch['match'])); ?></b><small><?php esc_html_e('match', 'popup-by-supsystic'); ?></small></span>
    <?php } ?>
  </div>
<div class="ppsgenChainStepsContainer ppsgenStepsContainerExtFeature" data-ces-when="<?php echo esc_attr(wp_json_encode(['now' => __('right away', 'popup-by-supsystic'), 'after' => __('after %s', 'popup-by-supsystic'), 'units' => $cesUnits, 'dom' => __('on day %d of the month', 'popup-by-supsystic'), 'date' => __('on a set date', 'popup-by-supsystic'), 'noSubject' => __('No subject yet', 'popup-by-supsystic'), 'stepEmail' => __('Email %d', 'popup-by-supsystic'), 'stepWebhook' => __('Webhook', 'popup-by-supsystic')])); ?>">
    <?php foreach ($steps as $step) {
      $cesSt = $cesModel->_prepareValueFromStore((string) ($step['settings'] ?? ''));
      $cesSt = is_array($cesSt) ? $cesSt : [];
      $cesStats = (array) $cesModel->getChainStepStats((int) $step['id']);
      ?>
      <?php
      $cesSubjects = $cesModel->getEmailSubjectVariants($cesSt['email_subject'] ?? '');
      $cesSubject = $cesSubjects ? $cesSubjects[0] . (count($cesSubjects) > 1 ? ' · +' . (count($cesSubjects) - 1) : '') : __('No subject yet', 'popup-by-supsystic');
      ?>
    <div class="ppsgenChainStep" data-step-active="<?php echo esc_attr($step['active']); ?>" data-step-order="<?php echo esc_attr($step['step_order']); ?>" data-step-id="<?php echo esc_attr($step['id']); ?>">
      <span class="cesFlowLink" aria-hidden="true"><em><span class="dashicons dashicons-clock"></span><span class="cesFlowWhen"><?php echo esc_html($cesWhen($cesSt)); ?></span></em></span>
      <?php $cesIsHook = ($cesSt['step_action'] ?? 'email') === 'webhook'; ?>
      <i class="cesFlowIco dashicons <?php echo $cesIsHook ? 'dashicons-rest-api' : 'dashicons-email-alt'; ?>" aria-hidden="true"></i>
      <span class="cesFlowWhat"><span class="cesFlowName"><?php echo esc_html($step['name']); ?></span><small class="cesFlowSubject"><?php echo esc_html($cesIsHook ? sprintf(__('Webhook → %s', 'popup-by-supsystic'), (string) (wp_parse_url((string) ($cesSt['webhook_url'] ?? ''), PHP_URL_HOST) ?: __('no URL yet', 'popup-by-supsystic'))) : $cesSubject); ?></small></span>
      <span class="cesFlowNum"></span>
      <?php
      // B220: waiting, sent, opened, clicked, unsubscribed of this email in one compact row
      if (!$cesIsHook) {
        require_once PPSGEN_PLUGIN_DIR . 'modules/eca/ministats.php';
        echo CesMiniStatsPpsgen::forStep($cesStats); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside
      }
      ?>
    </div>
    <?php } ?>
  </div>
  <div class="ppsgenChainStepsBtns">
    <span class="cesFlowLink" aria-hidden="true"></span>
    <div class="ppsgenChainStepsBtn ppsgenChainStepsBtnAdd"><span class="dashicons dashicons-plus-alt"></span> <?php esc_html_e('Add step', 'popup-by-supsystic'); ?></div>
    <span class="cesFlowEnd"><?php esc_html_e('END', 'popup-by-supsystic'); ?></span>
    <div class="ppsgenChainStepsBtn ppsgenChainStepsBtnDelete"><span class="dashicons dashicons-trash"></span> <?php esc_html_e('Delete the selected step', 'popup-by-supsystic'); ?></div>
  </div>
</div>
<div class="cesFlowPick"><span class="dashicons dashicons-arrow-left-alt"></span><?php esc_html_e('Pick a step on the left to edit its email, delay and conditions.', 'popup-by-supsystic'); ?></div>

<div class="ppsgenChainStepWrapper" style="display:none;">

  <?php
  $stepTabs = [
    'stepFields' => [
      'title' => __('Template & Content', 'popup-by-supsystic'),
      'content' => '',
    ],
    'stepOptions' => [
      'title' => __('Options', 'popup-by-supsystic'),
      'content' => '',
    ],
    'stepStats' => [
      'title' => __('Stats', 'popup-by-supsystic'),
      'content' => '<div class="ppsgenChainStepStatsDynamic"></div>',
    ],
    // B217: the people of this email by state (waiting, sent, opened, clicked, unsubscribed, bounced)
    'stepContacts' => [
      'title' => __('Contacts', 'popup-by-supsystic'),
      'content' => '<div class="cesStepPeople"></div>',
    ],
  ];
  $stepTabs = $this->getFrame()
    ->core('eventDispatcher')
    ->applyFiltersOnce('eca.chain.step.edit.tabs', ['tabs' => $stepTabs, 'options' => $options]);
  $stepTabs = !empty($stepTabs['tabs']) && is_array($stepTabs['tabs']) ? $stepTabs['tabs'] : $stepTabs;
  ?>

  <div class="ppsgenChainStepBtns">
    <div class="ppsgenChainStepBtnsLeft">
      <?php foreach ($stepTabs as $stepTabKey => $stepTab) { ?>
      <div class="ppsgenChainStepBtnStyle ppsgenChainStepBtn" data-tab="<?php echo esc_attr($stepTabKey); ?>"><?php echo esc_html($stepTab['title'] ?? ''); ?></div>
      <?php } ?>
    </div>
    <div class="ppsgenChainStepBtnsRight">
      <div class="ppsgenChainStepBtnStyle ppsgenLoadChainPreview"><span class="dashicons dashicons-visibility"></span><?php esc_html_e('Full preview', 'popup-by-supsystic'); ?></div>
      <div class="ppsgenChainStepBtnStyle ppsgenChainStepBtnSave"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Save Current Step', 'popup-by-supsystic'); ?></div>
    </div>
  </div>

  <?php
  $prefix = 'data[chain][step_options]';
$component->setNamePrefix($prefix);
?>

  <div class="ppsgenChainStepTabContent" data-tab="stepOptions">

    <section class="cesStepCard cesStepAction">
    <h3><?php esc_html_e('What this step does', 'popup-by-supsystic'); ?></h3>
    <div class="ppsgenComponentRow" data-ces-pro-set="webhooks" data-ces-pro-prefix="webhook">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Step action', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('A webhook step sends the contact (fields and tags) and the automation to a URL as JSON instead of an email: Zapier, Make or your own app.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->select('[step_action]', [
          'options' => ['email' => esc_html__('Send an email', 'popup-by-supsystic'), 'webhook' => esc_html__('Send a webhook (PRO)', 'popup-by-supsystic')],
          'class' => 'data-option-toggle-trigger',
          'selected' => 'email',
        ]); ?>
      </div>
    </div>
    <div class="ppsgenComponentRow" data-toggle-name="data[chain][step_options][step_action]" data-toggle-val="webhook">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Webhook URL', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->text('[webhook_url]', ['attrs' => 'placeholder="https://hooks.zapier.com/…" spellcheck="false"']); ?>
      </div>
    </div>
    <div class="ppsgenComponentRow" data-toggle-name="data[chain][step_options][step_action]" data-toggle-val="webhook">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Secret (optional)', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Sent as the X-CES-Secret header; X-CES-Signature is the HMAC-SHA256 of the body with it.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php ppsgen_render_secret_input($component, '[webhook_secret]'); ?>
      </div>
    </div>
    </section>

    <section class="cesStepCard">
    <h3><?php esc_html_e('General Options', 'popup-by-supsystic'); ?></h3>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Step is Enabled', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOptionInline">
        <?php $component->checkboxToggle('[active]', ['checked' => '1', 'class' => '']); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Step Name', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->text('[name]'); ?>
      </div>
    </div>

    </section>

    <section class="cesStepCard">
    <h3><?php esc_html_e('Email Settings', 'popup-by-supsystic'); ?></h3>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Email Subject', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Enter one subject, or several subject variants, one per line (a comma is part of the subject). Each contact always gets the same variant; Stats compares the open rate of each subject.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->textarea('[email_subject]', ['attrs' => 'rows="4" style="width:100%;"']); ?>
      </div>
    </div>

    <?php if ($cesChainId > 0 && $cesModel->isNewsletter($cesChainId)) {
      // Cd: send the winning subject to the rest of the list (shown when there are 2+ subjects; PRO; off by default)
      if (!class_exists('CesAbPpsgen')) {
        require_once PPSGEN_PLUGIN_DIR . 'modules/popup/ab.php';
      }
      $cesAbOk = CesAbPpsgen::available();
      ?>
    <?php // Free: it can be set (try before buying); while it is on, Save says "Needs PRO" (ppsgen.backend.prooffer.js) ?>
    <div class="ppsgenComponentRow cesSubjWinRow"<?php echo $cesAbOk ? '' : ' data-ces-pro-set="subject_winner"'; ?> hidden>
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Send the Winner to the Rest', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('The subjects are tested on part of the list first. When the test time is over, the subject with the best open rate goes to everyone else.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <div class="cesSubjWin<?php echo $cesAbOk ? '' : ' cesSubjWinLocked'; ?>">
          <input type="hidden" name="<?php echo esc_attr($prefix); ?>[subject_winner]" value="0">
          <label class="cesLive cesSubjWinOn"><input type="checkbox" name="<?php echo esc_attr($prefix); ?>[subject_winner]" value="1"><i></i><span><?php esc_html_e('Test the subjects first, then send the winner', 'popup-by-supsystic'); ?><?php if (!$cesAbOk) { ?> <span class="cesProChip">PRO</span><?php } ?></span></label>
          <div class="cesSubjWinSet">
            <?php esc_html_e('Test on', 'popup-by-supsystic'); ?>
            <select name="<?php echo esc_attr($prefix); ?>[subject_test_pct]" class="cesSubjWinPct">
              <?php foreach ([10, 20, 30, 50] as $p) { ?><option value="<?php echo esc_attr($p); ?>"<?php selected($p, 20); ?>><?php echo esc_html($p); ?>%</option><?php } ?>
            </select>
            <?php esc_html_e('of the list, pick the winner after', 'popup-by-supsystic'); ?>
            <select name="<?php echo esc_attr($prefix); ?>[subject_test_hours]" class="cesSubjWinHours">
              <?php foreach ([1 => __('1 hour', 'popup-by-supsystic'), 2 => __('2 hours', 'popup-by-supsystic'), 4 => __('4 hours', 'popup-by-supsystic'), 8 => __('8 hours', 'popup-by-supsystic'), 24 => __('24 hours', 'popup-by-supsystic')] as $h => $label) { ?><option value="<?php echo esc_attr($h); ?>"<?php selected($h, 4); ?>><?php echo esc_html($label); ?></option><?php } ?>
            </select>
          </div>
          <p class="cesSubjWinText" data-tpl="<?php echo esc_attr__('Each subject goes to an equal share of %1$s of the list. %2$s after you send, the subject with the best open rate goes to the other %3$s; they wait until then.', 'popup-by-supsystic'); ?>"></p>
          <?php if (!$cesAbOk) { ?><p class="cesSubjWinText"><?php esc_html_e('Comes with CES PRO. Without it, each contact gets one of the subjects, always the same one.', 'popup-by-supsystic'); ?></p><?php } ?>
        </div>
      </div>
    </div>
    <?php } ?>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Send Without Open Tracking', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Do not add the invisible 1x1 open tracking image to emails sent by this step. This can improve deliverability for sensitive inboxes, but open statistics will not be recorded for these emails.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOptionInline">
        <?php $component->checkboxToggle('[send_without_open_tracking]', ['checked' => '', 'class' => '']); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Send Without Link Tracking', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Do not rewrite links through the campaign click tracker. Recipients will see and open the original URLs, which can reduce spam-filter risk, but click statistics will not be recorded for this step.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOptionInline">
        <?php $component->checkboxToggle('[send_without_link_tracking]', ['checked' => '', 'class' => '']); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Send Without Unsubscribe', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Do not add List-Unsubscribe headers and remove links that use the [unsubscribe_url] placeholder from emails sent by this step. Use carefully: this can help test deliverability fingerprints, but marketing emails may still require a clear unsubscribe method.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOptionInline">
        <?php $component->checkboxToggle('[send_without_unsubscribe]', ['checked' => '', 'class' => '']); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Disable Tracking for Gmail Recipients', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Recipient-aware safe mode for Gmail. When the destination address ends with gmail.com or googlemail.com, this step automatically disables the open pixel, click tracking, List-Unsubscribe headers, and [unsubscribe_url] links only for that recipient. Non-Gmail recipients keep the normal settings selected above.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOptionInline">
        <?php $component->checkboxToggle('[send_gmail_without_tracking]', ['checked' => '', 'class' => '']); ?>
      </div>
    </div>

    </section>

    <section class="cesStepCard">
    <h3><?php esc_html_e('Conditions', 'popup-by-supsystic'); ?></h3>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Delay & Unit', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('How long to wait before sending this Email.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOptionInline">
        <span class="ppsgenEcaDelayRelative">
          <?php esc_html_e('Send after ', 'popup-by-supsystic'); ?> <?php $component->number('[delay_time]', ['value' => '1', 'attrs' => 'class="ppsgenW60" min="0"']); ?>
        </span>
        <?php $component->select('[delay_unit]', ['options' => ['minutes' => 'Minute(s)', 'hours' => 'Hour(s)', 'days' => 'Day(s)', 'specific_day_of_month' => 'Specific Day of Month', 'specific_date' => 'Specific Date', 'date_field' => __('From a date field', 'popup-by-supsystic')], 'selected' => 'days']); ?>
        <span class="ppsgenEcaDelayDayOfMonth" hidden>
          <?php esc_html_e('Send on day ', 'popup-by-supsystic'); ?> <?php $component->number('[delay_day_of_month]', ['value' => '1', 'attrs' => 'class="ppsgenW60" min="1" max="31"']); ?>
        </span>
        <span class="ppsgenEcaDelaySpecificDate" hidden>
          <?php esc_html_e('Send on ', 'popup-by-supsystic'); ?> <?php $component->input('[delay_specific_date]', ['type' => 'date', 'value' => '', 'attrs' => 'class="ppsgenEcaDelayDateInput"']); ?>
        </span>
        <?php include PPSGEN_PLUGIN_DIR . 'modules/eca/tpl/step_delay_date_field.php'; ?>
      </div>
    </div>

    <?php $allContactTags = $this->frame->getModule('contact')->getSubmod('contact_tag')->getModel()->getAllContactTags(true); ?>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Required Tag(s)', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('The contact must have (all) selected tags for send this Email.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <div class="ppsgenComponentOptionInline">
          <?php esc_html_e('Tag(s):', 'popup-by-supsystic'); ?> <?php $component->selectmultiple('[tag_yes][]', ['class' => 'ppsgenselect', 'options' => $allContactTags, 'selected' => '']); ?>
        </div>
        <div class="ppsgenComponentOptionInline">
          <?php esc_html_e('Condition:', 'popup-by-supsystic'); ?> <?php $component->select('[tag_yes_condition]', ['options' => ['or' => 'At least one', 'and' => 'All from list'], 'selected' => 'or']); ?>
        </div>
      </div>
    </div>

    <div class="ppsgenComponentRow ppsgenExtFeature" data-ces-pro-set="automation_rules" data-ext-label="PRO">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Forbidden Tag(s)', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('The contact must not have (any of) the selected tags to run this Email.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <div class="ppsgenComponentOptionInline">
          <?php esc_html_e('Tag(s):', 'popup-by-supsystic'); ?> <?php $component->selectmultiple('[tag_not][]', ['class' => 'ppsgenselect', 'options' => $allContactTags, 'selected' => '']); ?>
        </div>
        <div class="ppsgenComponentOptionInline">
          <?php esc_html_e('Condition:', 'popup-by-supsystic'); ?> <?php $component->select('[tag_not_condition]', ['options' => ['or' => 'At least one', 'and' => 'All from list'], 'selected' => 'or']); ?>
        </div>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('On False Condition', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('What to do if it\'s time to send the Email but Conditions are not met.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <div class="ppsgenComponentOptionInline">
          <?php $component->select('[on_false_condition]', ['options' => ['try_after_hours' => 'Try After 2 Hours', 'try_after_day' => 'Try After One Day', 'skip' => 'Skip Step and Continue the Campaign', 'exit' => 'Stop the Campaign for this Contact'], 'selected' => 'try_after_day']); ?>
        </div>
      </div>
    </div>

    </section>

    <section class="cesStepCard">
    <h4><?php esc_html_e('Email Events', 'popup-by-supsystic'); ?></h4>

    <div class="ppsgenComponentRow ppsgenExtFeature" data-ces-pro-set="automation_rules" data-ext-label="PRO">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Add Tag(s) After Open', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Tags to automatically add when the contact opens this email.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <div class="ppsgenComponentOptionInline">
          <?php $component->selectmultiple('[add_tag_view][]', ['class' => 'ppsgenselect', 'options' => $allContactTags, 'selected' => '']); ?>
        </div>
      </div>
    </div>

    <div class="ppsgenComponentRow ppsgenExtFeature" data-ces-pro-set="automation_rules" data-ext-label="PRO">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Remove Tag(s) After Open', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Tags to remove when the contact opens this email.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <div class="ppsgenComponentOptionInline">
          <?php $component->selectmultiple('[delete_tag_view][]', ['class' => 'ppsgenselect', 'options' => $allContactTags, 'selected' => '']); ?>
        </div>
      </div>
    </div>

    <div class="ppsgenComponentRow ppsgenExtFeature" data-ces-pro-set="automation_rules" data-ext-label="PRO">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Add Tag(s) After Link is Clicked', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Tags to automatically add when a contact clicks a link to your site.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <div class="ppsgenComponentOptionInline">
          <?php $component->selectmultiple('[add_tag_click][]', ['class' => 'ppsgenselect', 'options' => $allContactTags, 'selected' => '']); ?>
        </div>
      </div>
    </div>

    <div class="ppsgenComponentRow ppsgenExtFeature" data-ces-pro-set="automation_rules" data-ext-label="PRO">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Remove Tag(s) After Link is Clicked', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Tags to remove when a contact clicks a link to your site.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <div class="ppsgenComponentOptionInline">
          <?php $component->selectmultiple('[delete_tag_click][]', ['class' => 'ppsgenselect', 'options' => $allContactTags, 'selected' => '']); ?>
        </div>
      </div>
    </div>

    <div class="ppsgenComponentRow ppsgenExtFeature" data-ces-pro-set="automation_rules" data-ext-label="PRO">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Add Tag(s) on Unsubscribe', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Tags to automatically add when the contact unsubscribes from this email step.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <div class="ppsgenComponentOptionInline">
          <?php $component->selectmultiple('[add_tag_unsubscribe][]', ['class' => 'ppsgenselect', 'options' => $allContactTags, 'selected' => '']); ?>
        </div>
      </div>
    </div>

    </section>

    <section class="cesStepCard">
    <h4><?php esc_html_e('Other', 'popup-by-supsystic'); ?></h4>

    <div class="ppsgenComponentRow ppsgenExtFeature" data-ces-pro-set="automation_rules" data-ext-label="PRO">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Loop this Step', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e(
        'Enabling this option makes this step repeat automatically after the specified delay. It can be useful for news, blog, or article subscription email campaigns.',
        'popup-by-supsystic',
      ); ?>"></div>
      <div class="ppsgenComponentOptionInline">
        <?php $component->checkboxToggle('[is_loop]', ['checked' => '', 'class' => '']); ?>
      </div>
    </div>

    <?php if (false) { ?>
    <h3><?php esc_html_e('Additional (Expert Level)', 'popup-by-supsystic'); ?></h3>
    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Use as Exit Condition Step', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e(
        'This step will NOT run automatically in sequence. It runs only when its exit condition is triggered.',
        'popup-by-supsystic',
      ); ?>"></div>
      <div class="ppsgenComponentOptionInline">
        <?php $component->checkboxToggle('[is_exit_chain]', ['checked' => '', 'class' => '']); ?>
      </div>
    </div>
    <?php } ?>

    </section>

    <section class="cesStepCard cesStepCardMuted">
    <h3><?php esc_html_e('Date Info', 'popup-by-supsystic'); ?></h3>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Date Time Created', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->text('[created_at]', ['value' => '', 'attrs' => 'readonly ']); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Date Time Updated', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->text('[updated_at]', ['value' => '', 'attrs' => 'readonly ']); ?>
      </div>
    </div>

    </section>

    <?php $component->setNamePrefix(''); ?>


  </div>

  <div class="ppsgenChainStepTabContent" data-tab="stepFields">

    <div class="ppsgenChainFieldsWrapper">
      <?php
            $element_types = [
              'row' => esc_html__('Step 1. Row', 'popup-by-supsystic'),
              'column' => esc_html__('Step 2. Column', 'popup-by-supsystic'),
              'title' => esc_html__('Step 3. Title', 'popup-by-supsystic'),
              'textarea' => esc_html__('Step 3. Textarea (Editor)', 'popup-by-supsystic'),
              'image' => esc_html__('Step 3. Image', 'popup-by-supsystic'),
              'svg_icon' => esc_html__('Step 3. SVG Icon', 'popup-by-supsystic'),
  'button' => esc_html__('Step 3. Button', 'popup-by-supsystic'),
  'pro' => esc_html__('Step 3. Posts (PRO)', 'popup-by-supsystic'),
  'woo_categories' => esc_html__('Step 3. Woo Categories', 'popup-by-supsystic'),
  'woo_tags' => esc_html__('Step 3. Woo Tags', 'popup-by-supsystic'),
  'woo_attributes' => esc_html__('Step 3. Woo Attributes', 'popup-by-supsystic'),
  'woo_products' => esc_html__('Step 3. Woo Products', 'popup-by-supsystic'),
];
$parent_types = ['row', 'column'];
?>

      <div class="ppsgenChainFieldsLeft">
        <div class="ppsgenCfbContainer">
          <div class="ppsgenCfbAddFieldWrapper">
            <div class="ppsgenCfbAddFieldLabel"><?php esc_html_e('Choose Element', 'popup-by-supsystic'); ?></div>
            <select class="ppsgenCfbAddFieldList ppsgenCfbAddOtherFieldList">
              <?php if (!empty($element_types)) {
                foreach ($element_types as $type => $type_name) {
      $disabledAttr = in_array($type, ['woo_categories', 'woo_tags', 'woo_attributes', 'woo_products'], true) ? ' disabled="disabled"' : '';
                  echo '<option data-field-type="' . esc_attr($type) . '" value=""' . $disabledAttr . '>' . esc_html($type_name) . '</option>';
                }
              } ?>
            </select>
            <div class="ppsgenCfbAddFieldBtn ppsgenCfbAddOtherFieldBtn"><?php esc_html_e('Add to Step', 'popup-by-supsystic'); ?></div>
          </div>

          <div class="ppsgenCfbFieldsWrapper">

          </div>
          <div class="ppsgenCffOptionContainerSubtitle">
            <div><span class="dashicons dashicons-editor-help"></span><?php esc_html_e('Preview only: Elements are shown as an imitation of email tables for layout purposes and are not the final design.', 'popup-by-supsystic'); ?></div>
            <div><span class="dashicons dashicons-editor-help"></span><?php esc_html_e('Click and hold the mouse button to drag and change the order of fields inside the container. Row -> Column -> (Other Fields)', 'popup-by-supsystic'); ?></div>
            <div><span class="dashicons dashicons-editor-help"></span><?php esc_html_e('Click on a field you added to display its options in the right panel.', 'popup-by-supsystic'); ?></div>
            <div><span class="dashicons dashicons-editor-help"></span><?php esc_html_e(
              'You can use Contact Field Values placeholders in content. Example: {{contact.first_name|Your Excellency}}, where "Your Excellency" - will be inserted if first_name is empty.',
              'popup-by-supsystic',
            ); ?></div>
          </div>
        </div>
      </div>

      <div class="ppsgenChainFieldsRight" style="display:none;">
        <div class="ppsgenComponentsList ppsgenCffOptionContainer">
          <div class="ppsgenCffOptionContainerTitle"><?php esc_html_e('Elements Options', 'popup-by-supsystic'); ?></div>
          <div class="ppsgenCffOptionContainerSubtitle" style="display:none;">
            <span class="dashicons dashicons-editor-help"></span>
            <?php esc_html_e('You can override the selected field options below. Changes will apply only to this Step.', 'popup-by-supsystic'); ?>
          </div>

          <?php $component->hidden('field_key'); ?>
          <?php $component->hidden('field_type'); ?>
          <?php $component->hidden('field_id'); ?>
          <?php $component->hidden('parent_key'); ?>
          <?php $component->hidden('order_index'); ?>

          <div class="ppsgenCffActionBtns">
            <div class="ppsgenCffDuplicateBtn"><span class="dashicons dashicons-admin-page"></span> <?php esc_html_e('Duplicate Selected Element', 'popup-by-supsystic'); ?></div>
            <div class="ppsgenCffDeleteBtn"><span class="dashicons dashicons-trash"></span> <?php esc_html_e('Delete Selected Element', 'popup-by-supsystic'); ?></div>
          </div>

          <div class="ppsgenComponentRow">
            <div class="ppsgenComponentListTitle"><?php esc_html_e('Display Settings', 'popup-by-supsystic'); ?></div>
          </div>

          <div class="ppsgenComponentRow">
            <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Width', 'popup-by-supsystic'); ?>"></div>
            <div class="ppsgenComponentOptionInline">
              <?php $component->select('width_select', [
                'options' => ['manual' => 'Manual', 'auto' => 'Auto'],
                'class' => 'data-option-toggle-trigger',
                'selected' => 'auto',
              ]); ?>
              <span class="ppsgenComponentOptionInline" data-toggle-name="width_select" data-toggle-val="manual">
                <?php $component->number('width', ['value' => '100', 'attrs' => 'step=".1" min="0" max="100" class="ppsgenW60"']); ?>

                <span class="ppsgenComponentOptionInline">
                  <?php $component->select('width_unit', ['options' => ['percent' => '%'], 'class' => '', 'selected' => 'percent']); ?>
                </span>

              </span>
            </div>
          </div>

          <div class="ppsgenComponentRow" data-field-type-hide="column">
            <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Max-width', 'popup-by-supsystic'); ?>"></div>
            <div class="ppsgenComponentOptionInline">
              <?php $component->select('max_width_select', [
                'options' => ['auto' => 'Auto', 'manual' => 'Manual'],
                'class' => 'data-option-toggle-trigger',
                'selected' => 'auto',
              ]); ?>
              <span class="ppsgenComponentOptionInline" data-toggle-name="max_width_select" data-toggle-val="manual">
                <?php $component->number('max_width', ['value' => '100', 'attrs' => 'step=".1" min="0" class="ppsgenW60"']); ?>
                <?php $component->select('max_width_unit', ['options' => $component->getTableUnits(), 'class' => '', 'selected' => 'percent']); ?>
              </span>
            </div>
          </div>

          <div class="ppsgenComponentRow" data-field-type="title, button, textarea, image">
            <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Display Type', 'popup-by-supsystic'); ?>"></div>
            <div class="ppsgenComponentOptionInline">
              <?php $component->select('display_type', ['options' => ['block' => 'block', 'inline-block' => 'inline-block', 'inline' => 'inline'], 'selected' => 'block']); ?>
            </div>
          </div>

          <div class="ppsgenComponentListTabBtns">
            <div class="ppsgenComponentListTabBtn ppsgenComponentListTabBtnActive" data-tab="general"><?php esc_html_e('General Settings', 'popup-by-supsystic'); ?></div>
            <div class="ppsgenComponentListTabBtn" data-tab="design"><?php esc_html_e('Design & Styles', 'popup-by-supsystic'); ?></div>
          </div>

          <div class="ppsgenComponentListTab ppsgenComponentListTabActive" data-tab="general">

            <div class="ppsgenComponentRow">
              <div class="ppsgenComponentListTitle"><?php esc_html_e('Specific Element Settings', 'popup-by-supsystic'); ?></div>
            </div>

            <!-- Icon Specific Options -->
            <div class="ppsgenComponentRow" data-field-type="svg_icon">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('SVG Icon', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOptionInline" style="width:100%;">
                <?php $component->text('svg_icon', ['attrs' => 'class="ppsgenSvgIconInput" style="width:100%; max-width:300px;"']); ?>
                <div class="ppsgenShowUndrIconBtn" data-target="ppsgenSvgIconInput"><?php esc_html_e('Show Icons List', 'popup-by-supsystic'); ?></div>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="svg_icon">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('SVG Icon Color', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOptionInline" style="width:100%;">
                <?php $component->colorpicker('svg_icon_color', ['value' => '']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="svg_icon">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link URL', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->text('icon_url', ['attrs' => 'placeholder="https://"']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="svg_icon">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Title', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->text('icon_title', ['attrs' => 'placeholder="' . __('Follow on Instagram', 'popup-by-supsystic') . '"']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="svg_icon">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Target', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->select('icon_target', ['options' => ['' => '', '_self' => __('Same Tab', 'popup-by-supsystic'), '_blank' => __('New Tab', 'popup-by-supsystic')], 'selected' => '']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="svg_icon">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Rel', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->select('icon_rel', [
                          'options' => [
                            '' => '',
                            'follow' => __('Follow', 'popup-by-supsystic'),
                            'nofollow' => __('No Follow', 'popup-by-supsystic'),
                            'nofollow sponsored' => __('No Follow + Sponsored', 'popup-by-supsystic'),
                            'follow sponsored' => __('Follow + Sponsored', 'popup-by-supsystic'),
                          ],
                          'selected' => '',
                        ]); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="column">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Vertical Align Inside Container', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->select('vertical_align', ['options' => ['' => '', 'top' => __('Top', 'popup-by-supsystic'), 'middle' => __('Middle', 'popup-by-supsystic'), 'bottom' => __('Bottom', 'popup-by-supsystic')], 'selected' => '']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="column">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Horizontal Align Inside Container', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->select('horizontal_align', ['options' => ['' => '', 'left' => __('Left', 'popup-by-supsystic'), 'center' => __('Center', 'popup-by-supsystic'), 'right' => __('Right', 'popup-by-supsystic')], 'selected' => '']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Text/Img/Svg Align', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->select('text_align', ['options' => $component->getTextAlign()]); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="title">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Title Tag', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->select('title_tag', ['options' => ['h1' => 'h1', 'h2' => 'h2', 'h3' => 'h3', 'h4' => 'h4', 'h5' => 'h5', 'h6' => 'h6'], 'selected' => 'h1']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="title">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Title Text', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->text('title_text'); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="unsubscribe">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Unsubscribe Text', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->text('unsubscribe_text'); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="textarea">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Textarea Content', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php wp_editor('', 'html_textarea_content', [
                  'textarea_name' => 'html_textarea_content',
                  'textarea_rows' => 6,
                  'media_buttons' => true,
                  'wpautop' => false,
                  'teeny' => false,
                  'tinymce' => true,
                  'quicktags' => true,
                ]); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="image">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Image SRC', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Enter the Source URL for the image.', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <div class="ppsgenEcaImageSrcPicker">
                  <?php $component->text('image_src', ['attrs' => 'placeholder="https://" class="ppsgen-media-upload ppsgenEcaImageSrcInput"']); ?>
                  <button type="button" class="ppsgen-media-upload-btn ppsgenEcaImageSrcMediaBtn">
                    <span class="dashicons dashicons-format-image"></span>
                  </button>
                  <span class="ppsgenEcaImageSrcPreviewWrap" aria-hidden="true">
                    <img class="ppsgenEcaImageSrcPreview" alt="" />
                  </span>
                </div>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="image">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Title', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->text('image_title', ['attrs' => 'placeholder="' . __('Follow on Instagram', 'popup-by-supsystic') . '"']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="image">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link URL', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('(Optional) Enter the redirect URL after click on image.', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->text('image_url', ['attrs' => 'placeholder="https://"']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="image">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Target', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->select('image_target', ['options' => ['' => '', '_self' => __('Same Tab', 'popup-by-supsystic'), '_blank' => __('New Tab', 'popup-by-supsystic')], 'selected' => '']); ?>
              </div>
            </div>

            <!-- Button Specific Options -->
            <div class="ppsgenComponentRow" data-field-type="button">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Button Text', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->text('button_text', ['attrs' => 'placeholder="Click Me"']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="button">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link URL', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->text('button_url', ['attrs' => 'placeholder="https://"']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="button">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Target', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <?php $component->select('button_target', ['options' => ['' => '', '_self' => __('Same Tab', 'popup-by-supsystic'), '_blank' => __('New Tab', 'popup-by-supsystic')], 'selected' => '']); ?>
              </div>
            </div>

          </div>

          <div class="ppsgenComponentListTab" data-tab="design">

            <div class="ppsgenComponentRow">
              <div class="ppsgenComponentListTitle"><?php esc_html_e('Design & Styles', 'popup-by-supsystic'); ?></div>
            </div>

            <div class="ppsgenComponentRow" data-field-type-hide="row">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Padding (inner indent)', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <div class="ppsgenComponentOptionInline">
                  <?php
                  esc_html_e('top', 'popup-by-supsystic');
$component->number('padding_top', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('padding_top_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
                  <?php
esc_html_e('right', 'popup-by-supsystic');
$component->number('padding_right', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('padding_right_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
                </div>
                <div class="ppsgenComponentOptionInline">
                  <?php
esc_html_e('bottom', 'popup-by-supsystic');
$component->number('padding_bottom', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('padding_bottom_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
                  <?php
esc_html_e('left', 'popup-by-supsystic');
$component->number('padding_left', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('padding_left_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
                </div>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type-hide="row, column">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Margin (outer indent)', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <div class="ppsgenComponentOptionInline">
                  <?php
esc_html_e('top', 'popup-by-supsystic');
$component->number('margin_top', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('margin_top_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
                  <?php
esc_html_e('right', 'popup-by-supsystic');
$component->number('margin_right', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('margin_right_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
                </div>
                <div class="ppsgenComponentOptionInline">
                  <?php
esc_html_e('bottom', 'popup-by-supsystic');
$component->number('margin_bottom', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('margin_bottom_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
                  <?php
esc_html_e('left', 'popup-by-supsystic');
$component->number('margin_left', ['value' => '0', 'attrs' => 'class="ppsgenSWI55"']);
$component->select('margin_left_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']);
?>
                </div>
              </div>
            </div>

            <div class="ppsgenComponentRow">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Border', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <div class="ppsgenComponentOptionInline">
                  <?php $component->number('border', ['value' => '0', 'attrs' => 'min="0" class="ppsgenSWI55"']); ?>
                  <?php $component->select('border_unit', ['options' => $component->getTableUnits(), 'class' => 'ppsgenSWI55', 'selected' => 'px']); ?>
                  <?php $component->select('border_style', [
  'options' => ['solid' => 'solid', 'dotted' => 'dotted', 'dashed' => 'dashed', 'double' => 'double', 'groove' => 'groove', 'ridge' => 'ridge', 'inset' => 'inset', 'outset' => 'outset', 'none' => 'none', 'hidden' => 'hidden'],
  'class' => 'ppsgenSWI90',
  'selected' => 'solid',
]); ?>
                </div>
                <div class="ppsgenComponentOptionInline">
                  <?php $component->colorpicker('border_color', ['value' => '']); ?>
                </div>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type-hide="row, column">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Border Radius', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOptionInline">
                <?php $component->number('border_radius', ['value' => '0', 'attrs' => 'min="0" class="ppsgenW60"']); ?>
                <?php $component->select('border_radius_unit', ['options' => $component->getTableUnits(), 'class' => '', 'selected' => 'px']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Background', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <div class="ppsgenComponentOptionInline">
                  <?php $component->colorpicker('background', ['value' => '']); ?> <?php esc_html_e('Default', 'popup-by-supsystic'); ?>
                </div>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="title, button, textarea, unsubscribe">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Font Family', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOptionInline">
                <?php $component->select('font_family', ['options' => $component->getEmailFonts(true), 'class' => '', 'selected' => 'default']); ?>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="title, button, textarea, unsubscribe">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Font Styles', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <div class="ppsgenComponentOptionInline">
                  <?php esc_html_e('Size', 'popup-by-supsystic'); ?>
                  <?php $component->number('font_size', ['value' => '14', 'attrs' => 'min="0" class="ppsgenSWI55"']); ?>
                  <?php $component->select('font_size_unit', ['options' => $component->getTableFontUnits(), 'class' => 'ppsgenSWI55']); ?>
                </div>
                <div class="ppsgenComponentOptionInline">
                  <?php esc_html_e('Line Height', 'popup-by-supsystic'); ?>
                  <?php $component->number('font_lh', ['value' => '18', 'attrs' => 'min="0" class="ppsgenSWI55"']); ?>
                  <?php $component->select('font_lh_unit', ['options' => $component->getTableFontUnits(), 'class' => 'ppsgenSWI55']); ?>
                </div>
                <div class="ppsgenComponentOptionInline">
                  <?php $component->colorpicker('font_color', ['value' => '']); ?>
                </div>
                <div class="ppsgenComponentOptionInline">
                  <?php $component->select('font_style', ['options' => $component->getFontStyles(), 'class' => 'ppsgenSWI120']); ?>
                  <?php $component->select('font_weight', ['options' => $component->getFontWeight(), 'class' => 'ppsgenSWI120']); ?>
                </div>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="textarea">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link Color', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <div class="ppsgenComponentOptionInline">
                  <?php $component->colorpicker('link_color', ['value' => '']); ?>
                </div>
              </div>
            </div>

            <div class="ppsgenComponentRow" data-field-type="textarea, button, unsubscribe">
              <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Link Text Decoration', 'popup-by-supsystic'); ?>"></div>
              <div class="ppsgenComponentOption">
                <div class="ppsgenComponentOptionInline">
                  <?php $component->select('link_text_decoration', ['options' => $component->getTextDecoration(), 'class' => 'ppsgenSWI120']); ?>
                </div>
              </div>
            </div>

          </div>

        </div>
      </div>

    </div>

  </div>

  <?php foreach ($stepTabs as $stepTabKey => $stepTab) {
    if (in_array($stepTabKey, ['stepFields', 'stepOptions'], true)) {
      continue;
    } ?>
  <div class="ppsgenChainStepTabContent" data-tab="<?php echo esc_attr($stepTabKey); ?>">
    <?php echo $this->getFrame()->core('helper')->wpKses($stepTab['content'] ?? ''); ?>
  </div>
  <?php } ?>

</div>

<div id="ppsgenPreviewPopup">
  <div class="ppsgen-popup-inner">
    <div class="ppsgen-popup-header">
      <strong><span class="dashicons dashicons-visibility"></span> <?php esc_html_e('Preview', 'popup-by-supsystic'); ?></strong>
      <div id="ppsgenPreviewClose">✕</div>
    </div>
    <iframe id="ppsgenPreviewFrame"></iframe>
  </div>
</div>


<div id="ppsgenIconSvgOverlay" style="display:none;">
  <div class="ppsgenIconSvgOverlayBg"></div>
  <div class="ppsgenIconSvgBox">
    <div class="ppsgenIconSvgHeader">
      <input type="text" class="ppsgenIconSvgSearch" placeholder="<?php esc_attr_e('Search icons...', 'popup-by-supsystic'); ?>">
      <div class="ppsgenIconSvgClose">&times;</div>
    </div>
    <div class="ppsgenIconSvgTabs">
      <div data-tab="undraw" class="active"><?php esc_html_e('Undraw', 'popup-by-supsystic'); ?></div>
    </div>
    <div class="ppsgenIconSvgContent">
      <div class="ppsgenIconSvgTab" data-tab="undraw">
        <div class="ppsgenIconSvgGrid"></div>
      </div>
    </div>
    <div class="ppsgenIconSvgPagination"></div>
  </div>
</div>
