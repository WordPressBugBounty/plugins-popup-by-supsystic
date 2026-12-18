<?php
if (!defined('ABSPATH')) {
  exit();
}
$play = is_array($this->play ?? null) ? $this->play : [];
$answers = is_array($this->answers ?? null) ? $this->answers : [];
$definition = is_array($this->definition ?? null) ? $this->definition : [];
$emailStatus = is_array($this->emailStatus ?? null) ? $this->emailStatus : [];
$existingTags = is_array($this->existingTags ?? null) ? $this->existingTags : [];
$isPro = !empty($this->isPro);
$hasAutomation = !empty($this->hasAutomation);
$isBuilt = !empty($play) && ($play['status'] ?? 'draft') !== 'draft';
$adminBase = admin_url('admin.php?page=ppsgen');
$plays = $this->getFrame()->getModule('dashboard')->getPlays();
// Previews show what the recipient sees: placeholders become sample answers
$samples = [
  '[first_name]' => 'Alex',
  // as the form sends it (the date field's own format)
  '[form_preferred_date]' => wp_date('Y-m-d', time() + 2 * DAY_IN_SECONDS),
  '[form_preferred_time]' => '10:00',
];
// The booking card of the appointment email: the day and time they picked
$samples['{details}'] = $samples['[form_preferred_date]'] . ' · ' . $samples['[form_preferred_time]'];
// The picked template's form has no name field: its emails greet with "there" (see PlaysPpsgen::withoutName())
$pickedDesign = $plays->getDesign((string) $this->type, (string) ($answers['design'] ?? ''));
$noName = !empty($pickedDesign) && empty($pickedDesign['has_name']);
$fill = function ($template, $dropEmpty = false) use ($plays, $answers, $samples, $noName) {
  $text = $plays->fill((string) $template, $answers);
  // An email body leaves out a paragraph whose answer is empty (no reward code → no code line)
  $text = $dropEmpty ? $plays->fillMessage($text, $answers) : $plays->fill($text, $answers);
  $text = preg_replace('/\{\{\s*contact\.first_name\|([^}]*)\}\}/', '$1', $text);
  return strtr($noName ? $plays->withoutName($text) : $text, $samples);
};
$triggers = [
  'delay' => __('After 8 seconds', 'popup-by-supsystic'),
  'scroll' => __('Halfway down the page', 'popup-by-supsystic'),
  'exit' => __('On exit', 'popup-by-supsystic'),
  'none' => __('No popup', 'popup-by-supsystic'),
];
$fieldLabels = ['name' => __('Name', 'popup-by-supsystic'), 'phone' => __('Phone', 'popup-by-supsystic'), 'message' => __('"How can we help?"', 'popup-by-supsystic')];
$preview = $definition['preview'] ?? [];
// CES 2.3.0: the FREE templates the play is built from ('' = a draft from before, built as before)
$designs = is_array($this->designs ?? null) ? $this->designs : [];
$design = (string) ($answers['design'] ?? '');
$plainOnly = ['headline', 'pitch', 'details', 'button'];
// The email the preview draws: the one the form sends (plays with a popup) or the automation's first email
// (or the newsletter the play writes, when its form sends nothing)
$contactMail = is_array($this->contactEmailDesign ?? null) ? $this->contactEmailDesign : [];
$campaignMail = is_array($this->campaignEmailDesign ?? null) ? $this->campaignEmailDesign : [];
$mailDesign = !empty($designs) ? (!empty($contactMail) ? $contactMail : $campaignMail) : ($this->chainEmailDesign ?? []);
$isCampaignMail = ($mailDesign['role'] ?? '') === 'campaign';
$mailKey = '';
$mailToggle = false;
$mailDrop = false;
foreach ($definition['questions'] ?? [] as $q) {
  if ($q['type'] === 'message' && (empty($designs) || empty($q['days']))) {
    $mailKey = $q['key'];
    $mailToggle = !empty($q['toggle']);
    $mailDrop = !empty($q['drop_empty']);
    break;
  }
}
$site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
$questionCount = count($definition['questions'] ?? []);
$automationNote = !$isPro && (!empty($definition['needs_automation']) || in_array('days', array_column($definition['questions'] ?? [], 'type'), true));
?>
<div class="ppsgenHome ppsgenPlaySetup">
  <a class="ppsgenBackLink" href="<?php echo esc_url(add_query_arg('tab', 'plays', $adminBase)); ?>">&larr; <?php esc_html_e('All plays', 'popup-by-supsystic'); ?></a>
  <div class="ppsgenPageHead">
    <div>
      <h1 class="ppsgenPageTitle"><?php echo esc_html($definition['title'] ?? ''); ?></h1>
      <p class="ppsgenPageSub"><?php echo esc_html(sprintf(_n('%d quick question. You can change everything later.', '%d quick questions. You can change everything later.', $questionCount, 'popup-by-supsystic'), $questionCount)); ?></p>
    </div>
    <ol class="ppsgenPlaySteps">
      <li class="ppsgenPlayStepOn"><span>1</span><?php esc_html_e('Answer', 'popup-by-supsystic'); ?></li>
      <li><span>2</span><?php esc_html_e('Review', 'popup-by-supsystic'); ?></li>
      <li><span>3</span><?php esc_html_e('Live', 'popup-by-supsystic'); ?></li>
    </ol>
  </div>

  <?php if ($isBuilt) { ?>
    <section class="ppsgenCard">
      <p><?php esc_html_e('This play is already built. Its parts are normal CES items now, so change them in their editors.', 'popup-by-supsystic'); ?></p>
      <a class="ppsgenBtnPrimary" href="<?php echo esc_url(add_query_arg(['tab' => ($play['status'] === 'built' ? 'play_review' : 'play_summary'), 'id' => $play['id']], $adminBase)); ?>"><?php esc_html_e('Open the play', 'popup-by-supsystic'); ?></a>
    </section>
  <?php } elseif (empty($this->available)) { ?>
    <section class="ppsgenCard">
      <p><?php esc_html_e('This play needs more features switched on.', 'popup-by-supsystic'); ?></p>
      <a class="ppsgenBtnPrimary" href="<?php echo esc_url(add_query_arg('tab', 'dashboard_modules', $adminBase)); ?>"><?php esc_html_e('Settings › Features', 'popup-by-supsystic'); ?></a>
    </section>
  <?php } else { ?>
  <form class="ppsgenPlayForm<?php echo $design !== '' ? ' ppsgenPlayHasDesign' : ''; ?>" data-type="<?php echo esc_attr($this->type); ?>" data-play-id="<?php echo esc_attr($play['id'] ?? ''); ?>" data-samples="<?php echo esc_attr(wp_json_encode($samples)); ?>">
    <?php if (!empty($existingTags)) { ?>
      <datalist id="ppsgenPlayTags"><?php foreach ($existingTags as $tag) { ?><option value="<?php echo esc_attr($tag); ?>"></option><?php } ?></datalist>
    <?php } ?>
    <div class="ppsgenPlayLayout">
      <section class="ppsgenCard ppsgenPlayQuestions">
        <?php if ($automationNote) { ?>
          <p class="ppsgenPlayNote"><span class="ppsgenChip"><?php esc_html_e('Uses your 1 Free automation', 'popup-by-supsystic'); ?></span></p>
        <?php } ?>
        <?php if (!empty($designs)) { ?>
          <div class="ppsgenPlayQuestion ppsgenPlayLook">
            <span class="ppsgenPlayQn">1</span>
            <div>
              <div class="ppsgenPlayQt"><?php esc_html_e('Choose how it looks', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenMuted"><?php esc_html_e('Ready-made FREE templates. What you pick is what your visitors see; you can change every word once it is built.', 'popup-by-supsystic'); ?></div>
              <div class="ppsgenPlayDesigns" role="radiogroup" aria-label="<?php esc_attr_e('Choose how it looks', 'popup-by-supsystic'); ?>">
                <?php foreach ($designs as $item) { ?>
                  <label class="ppsgenPlayDesign">
                    <input type="radio" name="answers[design]" value="<?php echo esc_attr($item['popup']); ?>"<?php checked($design, $item['popup']); ?> data-words="<?php echo esc_attr(wp_json_encode($item['words'] ?? [])); ?>" data-code="<?php echo esc_attr($item['code'] ?? ''); ?>" data-picture="<?php echo esc_url($item['picture']); ?>" data-form-picture="<?php echo esc_url($item['form_picture']); ?>" data-has-form="<?php echo !empty($item['has_form']) ? '1' : '0'; ?>" data-has-name="<?php echo !empty($item['has_name']) ? '1' : '0'; ?>" data-name="<?php echo esc_attr($item['name']); ?>">
                    <span class="ppsgenPlayDesignShot"><img src="<?php echo esc_url($item['picture']); ?>" alt="" loading="lazy"></span>
                    <span class="ppsgenPlayDesignName"><?php echo esc_html($item['name']); ?></span>
                  </label>
                <?php } ?>
                <?php if ($design === '') { ?>
                  <label class="ppsgenPlayDesign">
                    <input type="radio" name="answers[design]" value="" checked>
                    <span class="ppsgenPlayDesignShot ppsgenPlayDesignPlain"><span><?php esc_html_e('Plain', 'popup-by-supsystic'); ?></span></span>
                    <span class="ppsgenPlayDesignName"><?php esc_html_e('Plain popup, as saved', 'popup-by-supsystic'); ?></span>
                  </label>
                <?php } ?>
              </div>
            </div>
          </div>
        <?php } elseif (!empty($this->chainEmailDesign)) { ?>
          <input type="hidden" name="answers[design]" value="<?php echo esc_attr($design); ?>">
        <?php } ?>
        <?php foreach ($definition['questions'] as $index => $q) {
          $key = $q['key'];
          $inputId = 'ppsgenPlayQ' . $key;
          // With a template the words and fields come from it: these questions only shape a plain popup
          $isPlainOnly = !empty($designs) && (in_array($key, $plainOnly, true) || $q['type'] === 'fields'); ?>
          <div class="ppsgenPlayQuestion<?php echo $isPlainOnly ? ' ppsgenPlayPlainOnly' : ''; ?>" data-key="<?php echo esc_attr($key); ?>">
            <span class="ppsgenPlayQn"><?php echo esc_html($index + 1); ?></span>
            <div>
              <?php if (in_array($q['type'], ['text', 'email', 'url', 'tag'], true)) { ?>
                <label class="ppsgenPlayQt" for="<?php echo esc_attr($inputId); ?>"><?php echo esc_html($q['title']); ?></label>
                <?php if (!empty($q['help'])) { ?><div class="ppsgenMuted"><?php echo esc_html($q['help']); ?></div><?php } ?>
                <input
                  id="<?php echo esc_attr($inputId); ?>"
                  type="<?php echo esc_attr($q['type'] === 'tag' ? 'text' : $q['type']); ?>"
                  name="answers[<?php echo esc_attr($key); ?>]"
                  value="<?php echo esc_attr($answers[$key] ?? ''); ?>"
                  <?php echo !empty($q['required']) ? 'required' : ''; ?>
                  <?php echo $q['type'] === 'tag' && !empty($existingTags) ? 'list="ppsgenPlayTags"' : ''; ?>
                  <?php echo $q['type'] === 'url' ? 'placeholder="https://"' : ''; ?>
                >
              <?php } elseif ($q['type'] === 'fields') { ?>
                <div class="ppsgenPlayQt"><?php echo esc_html($q['title']); ?></div>
                <div class="ppsgenMuted"><?php echo esc_html($q['help']); ?></div>
                <div class="ppsgenPlayChecks">
                  <label><input type="checkbox" checked disabled> <?php esc_html_e('Email', 'popup-by-supsystic'); ?></label>
                  <?php foreach ($q['only'] as $field) { ?>
                    <label><input type="checkbox" name="answers[ask_<?php echo esc_attr($field); ?>]" value="1"<?php checked(!empty($answers['ask_' . $field])); ?>> <?php echo esc_html($fieldLabels[$field]); ?></label>
                  <?php } ?>
                </div>
              <?php } elseif ($q['type'] === 'trigger') { ?>
                <div class="ppsgenPlayQt"><?php echo esc_html($q['title']); ?></div>
                <div class="ppsgenMuted"><?php echo esc_html($q['help']); ?></div>
                <div class="ppsgenSegmented" role="radiogroup">
                  <?php foreach ($triggers as $value => $title) {
                    if ($value === 'none' && !empty($q['popup_only'])) {
                      continue;
                    } ?>
                    <label><input type="radio" name="answers[trigger]" value="<?php echo esc_attr($value); ?>"<?php checked($answers['trigger'] ?? 'delay', $value); ?>><span><?php echo esc_html($title); ?></span></label>
                  <?php } ?>
                </div>
                <div class="ppsgenPlayInline">
                  <span class="ppsgenMuted"><?php esc_html_e('At most once per visitor per', 'popup-by-supsystic'); ?></span>
                  <select name="answers[frequency]">
                    <?php foreach (['day' => __('day', 'popup-by-supsystic'), 'week' => __('week', 'popup-by-supsystic'), 'month' => __('month', 'popup-by-supsystic')] as $value => $title) { ?>
                      <option value="<?php echo esc_attr($value); ?>"<?php selected($answers['frequency'] ?? 'week', $value); ?>><?php echo esc_html($title); ?></option>
                    <?php } ?>
                  </select>
                </div>
              <?php } elseif ($q['type'] === 'message') {
                $isAutomationEmail = !empty($q['days']) || strpos((string) ($q['default']['body'] ?? ''), '{{contact.') !== false; ?>
                <div class="ppsgenPlayQt"><?php echo esc_html($q['title']); ?></div>
                <?php if (!empty($q['toggle'])) { ?>
                  <label class="ppsgenPlayInline"><input type="checkbox" name="answers[<?php echo esc_attr($key); ?>_on]" value="1"<?php checked(!empty($answers[$key . '_on'])); ?>> <?php echo esc_html($q['toggle']); ?></label>
                <?php } ?>
                <?php if (!empty($q['days'])) { ?>
                  <div class="ppsgenPlayInline">
                    <span><?php esc_html_e('Send', 'popup-by-supsystic'); ?></span>
                    <input type="number" min="0" max="60" name="answers[<?php echo esc_attr($key); ?>_days]" value="<?php echo esc_attr((int) ($answers[$key . '_days'] ?? 1)); ?>" aria-label="<?php esc_attr_e('Days', 'popup-by-supsystic'); ?>">
                    <span><?php echo esc_html($index > 1 && !empty($definition['questions'][$index - 1]['days']) ? __('days after the previous email', 'popup-by-supsystic') : __('days after it starts', 'popup-by-supsystic')); ?></span>
                  </div>
                <?php } ?>
                <input type="text" name="answers[<?php echo esc_attr($key); ?>_subject]" value="<?php echo esc_attr($answers[$key . '_subject'] ?? ''); ?>" aria-label="<?php esc_attr_e('Subject', 'popup-by-supsystic'); ?>">
                <textarea name="answers[<?php echo esc_attr($key); ?>_body]" rows="4" aria-label="<?php esc_attr_e('Message', 'popup-by-supsystic'); ?>"><?php echo esc_textarea($answers[$key . '_body'] ?? ''); ?></textarea>
                <div class="ppsgenMuted"><?php echo esc_html(!empty($q['tags_help']) ? $q['tags_help'] : ($isAutomationEmail ? __('{{contact.first_name|there}} is replaced with their first name, or "there".', 'popup-by-supsystic') : __('[first_name] is replaced with their name (or "there" when the form doesn\'t ask for it).', 'popup-by-supsystic'))); ?></div>
              <?php } elseif ($q['type'] === 'days') { ?>
                <div class="ppsgenPlayQt"><?php echo esc_html($q['title']); ?></div>
                <div class="ppsgenPlayInline">
                  <label><input type="checkbox" name="answers[<?php echo esc_attr($key); ?>_on]" value="1"<?php checked(!empty($answers[$key . '_on'])); ?><?php disabled(!empty($q['automation']) && !$hasAutomation); ?>> <?php echo esc_html($q['toggle']); ?></label>
                  <input type="number" min="1" max="60" name="answers[<?php echo esc_attr($key); ?>_days]" value="<?php echo esc_attr((int) ($answers[$key . '_days'] ?? 2)); ?>" aria-label="<?php esc_attr_e('Days', 'popup-by-supsystic'); ?>">
                  <span><?php esc_html_e('days', 'popup-by-supsystic'); ?></span>
                  <?php if (!$isPro && !empty($q['automation'])) { ?><span class="ppsgenChip"><?php esc_html_e('Uses your 1 Free automation', 'popup-by-supsystic'); ?></span><?php } ?>
                </div>
              <?php } ?>
            </div>
          </div>
        <?php } ?>
      </section>

      <div class="ppsgenPlaySide">
        <section class="ppsgenCard">
          <h2><?php esc_html_e('Live preview', 'popup-by-supsystic'); ?></h2>
          <?php if (!empty($designs)) {
            $current = $designs[0];
            foreach ($designs as $item) {
              if ($item['popup'] === $design) {
                $current = $item;
              }
            } ?>
            <figure class="ppsgenPlayLookShot ppsgenPlayDesignOnly">
              <img src="<?php echo esc_url(($answers['trigger'] ?? '') === 'none' ? $current['form_picture'] : $current['picture']); ?>" alt="<?php echo esc_attr($current['name']); ?>">
              <figcaption class="ppsgenMuted"><span class="ppsgenPlayLookName"><?php echo esc_html($current['name']); ?></span> · <?php esc_html_e('FREE template', 'popup-by-supsystic'); ?></figcaption>
            </figure>
          <?php } ?>
          <?php if (($preview['type'] ?? '') === 'popup') { ?>
            <div class="ppsgenPlayPreview<?php echo !empty($designs) ? ' ppsgenPlayPlainOnly' : ''; ?>">
              <div class="ppsgenPlayPreviewSite">
                <span></span><span></span><span></span><span></span>
                <div class="ppsgenPlayPreviewPopup">
                  <div class="ppsgenPlayPreviewTitle" data-template="<?php echo esc_attr($preview['title']); ?>"><?php echo esc_html($fill($preview['title'])); ?></div>
                  <div class="ppsgenMuted" data-template="<?php echo esc_attr($preview['text']); ?>"><?php echo esc_html($fill($preview['text'])); ?></div>
                  <div class="ppsgenPlayPreviewField" data-field="ask_name"><?php esc_html_e('Your name', 'popup-by-supsystic'); ?></div>
                  <div class="ppsgenPlayPreviewField"><?php esc_html_e('Email', 'popup-by-supsystic'); ?></div>
                  <div class="ppsgenPlayPreviewField" data-field="ask_phone"><?php esc_html_e('Phone', 'popup-by-supsystic'); ?></div>
                  <div class="ppsgenPlayPreviewField" data-field="ask_message"><?php esc_html_e('How can we help?', 'popup-by-supsystic'); ?></div>
                  <div class="ppsgenPlayPreviewButton" data-template="<?php echo esc_attr($preview['button']); ?>"><?php echo esc_html($fill($preview['button'])); ?></div>
                </div>
              </div>
            </div>
            <p class="ppsgenMuted ppsgenPlayPreviewNote"></p>
          <?php } elseif (($preview['type'] ?? '') === 'email') { ?>
            <div class="ppsgenPlayMail<?php echo !empty($mailDesign) ? ' ppsgenPlayPlainOnly' : ''; ?>">
              <div class="ppsgenPlayMailHead">
                <span class="ppsgenMuted"><?php echo esc_html(wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)); ?></span>
                <strong data-template="<?php echo esc_attr($preview['subject']); ?>"><?php echo esc_html($fill($preview['subject'])); ?></strong>
              </div>
              <div class="ppsgenPlayMailBody" data-template="<?php echo esc_attr($preview['body']); ?>"><?php echo esc_html($fill($preview['body'])); ?></div>
            </div>
          <?php } ?>
          <?php if (!empty($mailDesign) && $mailKey !== '') { ?>
            <?php if (!empty($designs)) { ?><h2 class="ppsgenPlayMailDesignTitle ppsgenPlayDesignOnly"><?php echo esc_html($isCampaignMail ? __('The newsletter we write', 'popup-by-supsystic') : __('The email they get', 'popup-by-supsystic')); ?></h2><?php } ?>
            <div class="ppsgenPlayMailDesign ppsgenPlayDesignOnly"<?php if ($mailToggle) { ?> data-when="<?php echo esc_attr($mailKey . '_on'); ?>"<?php } ?>>
              <div class="ppsgenPlayMailDesignHead" style="background-color: <?php echo esc_attr($mailDesign['accent']); ?>;">
                <span><?php echo esc_html($mailDesign['kicker']); ?></span>
                <strong><?php echo esc_html($mailDesign['title']); ?></strong>
              </div>
              <div class="ppsgenPlayMailDesignSubject"><span class="ppsgenMuted"><?php esc_html_e('Subject:', 'popup-by-supsystic'); ?></span> <strong data-template="<?php echo esc_attr('{' . $mailKey . '_subject}'); ?>"><?php echo esc_html($fill('{' . $mailKey . '_subject}')); ?></strong></div>
              <div class="ppsgenPlayMailDesignBody" data-template="<?php echo esc_attr('{' . $mailKey . '_body}'); ?>"<?php echo $mailDrop ? ' data-drop-empty="1"' : ''; ?>><?php echo esc_html($fill('{' . $mailKey . '_body}', $mailDrop)); ?></div>
              <div class="ppsgenPlayMailDesignFoot" style="background-color: <?php echo esc_attr($mailDesign['tint']); ?>;"><?php echo esc_html($site); ?></div>
            </div>
            <p class="ppsgenMuted ppsgenPlayDesignOnly"><?php echo esc_html(sprintf($isCampaignMail
              ? __('Written in the “%s” email design, as a newsletter draft in Campaigns. Nothing is sent until you send it.', 'popup-by-supsystic')
              : __('Sent in the “%s” email design. You can change it later in Campaigns › Email templates.', 'popup-by-supsystic'), $mailDesign['name'])); ?></p>
          <?php } ?>
        </section>
        <section class="ppsgenCard">
          <h2><?php esc_html_e('What will happen', 'popup-by-supsystic'); ?></h2>
          <ol class="ppsgenPlayJourney">
            <?php foreach ($definition['journey'] ?? [] as $step) { ?>
              <li data-template="<?php echo esc_attr($step['text']); ?>"<?php if (!empty($step['when'])) { ?> data-when="<?php echo esc_attr($step['when']); ?>"<?php } ?>><?php echo esc_html($fill($step['text'])); ?></li>
            <?php } ?>
          </ol>
        </section>
        <?php if (($emailStatus['state'] ?? '') !== 'ok') { ?>
          <section class="ppsgenCard ppsgenPlayWarn">
            <strong><?php esc_html_e('Emails may land in spam', 'popup-by-supsystic'); ?></strong>
            <p class="ppsgenMuted"><?php esc_html_e('Your site sends with its own mail. Everything is still saved in Contacts, but set up SMTP so your emails arrive.', 'popup-by-supsystic'); ?></p>
            <a href="<?php echo esc_url($emailStatus['url'] ?? ''); ?>"><?php esc_html_e('Set up email sending →', 'popup-by-supsystic'); ?></a>
          </section>
        <?php } ?>
      </div>
    </div>

    <div class="ppsgenPlayFooter">
      <button type="button" class="ppsgenBtnSecondary ppsgenPlaySave" data-build="0"><?php esc_html_e('Save as draft', 'popup-by-supsystic'); ?></button>
      <button type="button" class="ppsgenBtnPrimary ppsgenPlaySave" data-build="1" data-busy="<?php esc_attr_e('Building…', 'popup-by-supsystic'); ?>"><?php esc_html_e('Review what we\'ll build →', 'popup-by-supsystic'); ?></button>
    </div>
  </form>
  <?php } ?>
</div>
