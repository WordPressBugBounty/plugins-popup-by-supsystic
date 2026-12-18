<?php
if (!defined('ABSPATH')) {
  exit();
}
$play = is_array($this->play ?? null) ? $this->play : [];
$automationConflict = (array) ($this->automationConflict ?? []);
$parts = is_array($this->parts ?? null) ? $this->parts : [];
$stats = is_array($this->stats ?? null) ? $this->stats : [];
$people = is_array($this->people ?? null) ? $this->people : [];
$definition = is_array($this->definition ?? null) ? $this->definition : [];
$adminBase = admin_url('admin.php?page=ppsgen');
$isLive = ($play['status'] ?? '') === 'live';
$formId = (int) ($play['parts']['form_id'] ?? 0);
$newsletterId = (int) ($play['parts']['newsletter_id'] ?? 0);
$hasSwitch = !empty($play['parts']['popup_id']) || !empty($play['parts']['chain_id']);
$stop = $definition['stop'] ?? [];
$hasFormPeople = $formId > 0;
?>
<div class="ppsgenHome ppsgenPlaySummary" data-play-id="<?php echo esc_attr($play['id']); ?>">
  <?php if ($isLive && $hasSwitch && (current_time('timestamp') - (int) ($play['live_at'] ?? 0)) < DAY_IN_SECONDS) { ?>
    <div class="ppsgenPlayLiveBanner">
      <span class="ppsgenAttentionDot ppsgenAttentionDotOk"></span>
      <div>
        <strong><?php esc_html_e('It\'s live. New people appear below as they come in.', 'popup-by-supsystic'); ?></strong>
        <?php if ($formId > 0) { ?>
          <div class="ppsgenMuted"><?php esc_html_e('Tip: also add the form to any page with', 'popup-by-supsystic'); ?> <code>[supsystic-ces-form id="<?php echo esc_html($formId); ?>"]</code></div>
        <?php } ?>
      </div>
      <?php if (!empty($play['parts']['popup_id'])) { ?><a href="<?php echo esc_url(home_url('/')); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View on your site ↗', 'popup-by-supsystic'); ?></a><?php } ?>
    </div>
  <?php } ?>
  <?php if ($newsletterId > 0) { ?>
    <div class="ppsgenPlayLiveBanner">
      <span class="ppsgenAttentionDot"></span>
      <div>
        <strong><?php esc_html_e('Your newsletter is ready to send.', 'popup-by-supsystic'); ?></strong>
        <div class="ppsgenMuted"><?php esc_html_e('Open it to check the email, send yourself a test, then send it now or schedule it.', 'popup-by-supsystic'); ?></div>
      </div>
      <a class="ppsgenBtnPrimary" href="<?php echo esc_url(add_query_arg(['tab' => 'eca_chain_edit', 'id' => $newsletterId], $adminBase)); ?>"><?php esc_html_e('Open newsletter', 'popup-by-supsystic'); ?></a>
    </div>
  <?php } ?>

  <div class="ppsgenPageHead">
    <div>
      <div class="ppsgenMuted"><a href="<?php echo esc_url(add_query_arg('tab', 'plays', $adminBase)); ?>"><?php esc_html_e('Plays', 'popup-by-supsystic'); ?></a> / <?php echo esc_html($definition['title'] ?? ''); ?></div>
      <h1 class="ppsgenPageTitle"><?php echo esc_html($play['name'] ?? ''); ?></h1>
    </div>
    <?php if ($hasSwitch) { ?>
      <div class="ppsgenPageActions">
        <label class="ppsgenEditorLive<?php echo $isLive ? ' ppsgenEditorLiveOn' : ''; ?> ppsgenPlayLiveSwitch" title="<?php echo esc_attr(empty($automationConflict) ? __('Switches the popup and the automation on or off. Nothing is deleted.', 'popup-by-supsystic') : sprintf(ppsgen_automation_limit_text('switch_title'), $automationConflict['name'])); ?>">
          <input type="checkbox" class="ppsgenEditorLiveInput"<?php echo $isLive ? ' checked' : ''; ?>>
          <span class="ppsgenEditorLiveTrack"></span>
          <span class="ppsgenEditorLiveText"><?php echo $isLive ? esc_html__('Live', 'popup-by-supsystic') : esc_html__('Paused', 'popup-by-supsystic'); ?></span>
        </label>
      </div>
    <?php } ?>
  </div>

  <?php if ($isLive) {
    include __DIR__ . '/usage_ask.php';
  } ?>

  <?php if (!empty($stats['cards'])) { ?>
    <div class="ppsgenStatCards">
      <?php foreach ($stats['cards'] as $card) { ?>
        <div class="ppsgenCard ppsgenStatCard">
          <div class="ppsgenStatLabel"><?php echo esc_html($card['label']); ?></div>
          <div class="ppsgenStatValue"><?php echo esc_html($card['value']); ?></div>
          <div class="ppsgenStatSub"><?php echo esc_html($card['sub']); ?></div>
        </div>
      <?php } ?>
    </div>
  <?php } ?>

  <div class="ppsgenHomeGrid">
    <section class="ppsgenCard">
      <div class="ppsgenCardHead">
        <h2><?php echo esc_html($definition['people'] ?? __('People', 'popup-by-supsystic')); ?></h2>
        <a href="<?php echo esc_url(add_query_arg('tab', 'contact_list', $adminBase)); ?>"><?php esc_html_e('Open in Contacts', 'popup-by-supsystic'); ?></a>
      </div>
      <?php if ($newsletterId > 0 && empty($people)) { ?>
        <p class="ppsgenEmpty"><?php esc_html_e('Recipients, opens and clicks show on the newsletter once it is sent.', 'popup-by-supsystic'); ?></p>
      <?php } elseif (empty($people)) { ?>
        <p class="ppsgenEmpty">
          <?php echo $hasFormPeople
            ? esc_html__('Nobody yet. People appear here as soon as someone sends the form.', 'popup-by-supsystic')
            : esc_html__('Nobody yet. People appear here when a contact gets the tag that starts it.', 'popup-by-supsystic'); ?>
        </p>
      <?php } else { ?>
        <table class="ppsgenHomeTable">
          <thead>
            <tr>
              <th><?php esc_html_e('Name', 'popup-by-supsystic'); ?></th>
              <?php if ($hasFormPeople) { ?>
                <th><?php esc_html_e('Phone', 'popup-by-supsystic'); ?></th>
                <th><?php esc_html_e('Message', 'popup-by-supsystic'); ?></th>
              <?php } ?>
              <th><?php esc_html_e('When', 'popup-by-supsystic'); ?></th>
              <th><?php echo !empty($play['parts']['chain_id']) ? esc_html__('Emails', 'popup-by-supsystic') : ''; ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($people as $row) { ?>
              <tr>
                <td>
                  <?php if ($row['contact_id'] > 0) { ?><a href="<?php echo esc_url(add_query_arg(['tab' => 'contact_edit', 'id' => $row['contact_id']], $adminBase)); ?>"><?php } ?>
                  <?php echo esc_html($row['name'] !== '' ? $row['name'] : $row['email']); ?>
                  <?php if ($row['contact_id'] > 0) { ?></a><?php } ?>
                </td>
                <?php if ($hasFormPeople) { ?>
                  <td class="ppsgenMuted"><?php echo esc_html($row['phone']); ?></td>
                  <td class="ppsgenMuted"><?php echo esc_html($row['message']); ?></td>
                <?php } ?>
                <td class="ppsgenMuted"><?php echo esc_html($row['when']); ?></td>
                <td>
                  <?php if ($row['status'] === 'stopped') { ?>
                    <span class="ppsgenChip"><?php echo esc_html($stop['done'] ?? ''); ?></span>
                  <?php } elseif ($row['status'] === 'done') { ?>
                    <span class="ppsgenChip"><?php esc_html_e('Finished', 'popup-by-supsystic'); ?></span>
                  <?php } else { ?>
                    <?php if ($row['status'] === 'due' && $row['due'] !== '') { ?><span class="ppsgenChip"><?php echo esc_html(sprintf(__('Next %s', 'popup-by-supsystic'), $row['due'])); ?></span><?php } ?>
                    <?php if (!empty($stop) && $row['contact_id'] > 0) { ?>
                      <a href="#" class="ppsgenPlayMarkStopped" data-contact-id="<?php echo esc_attr($row['contact_id']); ?>"><?php echo esc_html($stop['action']); ?></a>
                    <?php } ?>
                  <?php } ?>
                </td>
              </tr>
            <?php } ?>
          </tbody>
        </table>
      <?php } ?>
    </section>

    <div class="ppsgenHomeSide">
      <section class="ppsgenCard">
        <h2><?php esc_html_e('What this play is made of', 'popup-by-supsystic'); ?></h2>
        <p class="ppsgenMuted"><?php esc_html_e('Normal CES items — edit any of them directly.', 'popup-by-supsystic'); ?></p>
        <?php foreach ($parts as $part) { ?>
          <?php if (!empty($part['url'])) { ?>
            <a class="ppsgenPlayPartLink" href="<?php echo esc_url($part['url']); ?>"><span class="ppsgenPlayPartType"><?php echo esc_html($part['type']); ?></span><span class="ppsgenPlayPartName"><?php echo esc_html($part['name']); ?></span><span><?php esc_html_e('Edit', 'popup-by-supsystic'); ?></span></a>
          <?php } else { ?>
            <div class="ppsgenPlayPartLink"><span class="ppsgenPlayPartType"><?php echo esc_html($part['type']); ?></span><span class="ppsgenPlayPartName"><?php echo esc_html($part['name']); ?></span></div>
          <?php } ?>
        <?php } ?>
      </section>
      <?php if (empty($this->isPro) && !empty($play['parts']['chain_id'])) { ?>
        <section class="ppsgenCard">
          <div class="ppsgenCardHead"><h2><?php esc_html_e('Make it work harder', 'popup-by-supsystic'); ?></h2><span class="ppsgenProChip">PRO</span></div>
          <p class="ppsgenMuted"><?php esc_html_e('Add more steps, and run more than one automation at a time.', 'popup-by-supsystic'); ?></p>
          <a href="<?php echo esc_url(add_query_arg('tab', 'settings_pro', $adminBase)); ?>"><?php esc_html_e('See what PRO adds →', 'popup-by-supsystic'); ?></a>
        </section>
      <?php } ?>
    </div>
  </div>
</div>
