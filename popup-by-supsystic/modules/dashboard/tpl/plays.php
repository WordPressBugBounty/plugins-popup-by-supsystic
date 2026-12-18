<?php
if (!defined('ABSPATH')) {
  exit();
}
$definitions = is_array($this->definitions ?? null) ? $this->definitions : [];
$availability = is_array($this->availability ?? null) ? $this->availability : [];
$plays = is_array($this->plays ?? null) ? $this->plays : [];
$cards = is_array($this->cards ?? null) ? $this->cards : [];
$proTemplates = is_array($this->proTemplates ?? null) ? $this->proTemplates : ['url' => '', 'text' => ''];
$adminBase = admin_url('admin.php?page=ppsgen');
$statusLabels = [
  'draft' => __('Draft', 'popup-by-supsystic'),
  'built' => __('Not live yet', 'popup-by-supsystic'),
  'live' => __('Live', 'popup-by-supsystic'),
  'paused' => __('Paused', 'popup-by-supsystic'),
];
?>
<div class="ppsgenHome ppsgenPlays">
  <div class="ppsgenPageHead">
    <div>
      <h1 class="ppsgenPageTitle"><?php esc_html_e('Plays', 'popup-by-supsystic'); ?></h1>
      <p class="ppsgenPageSub"><?php esc_html_e('A play sets up everything for one goal — popup, form, tags and emails — from ready FREE templates. Answer a few questions and check the words.', 'popup-by-supsystic'); ?></p>
    </div>
  </div>

  <?php
  $goalNames = ['leads' => __('Get leads', 'popup-by-supsystic'), 'sell' => __('Sell more', 'popup-by-supsystic'), 'keep' => __('Keep customers', 'popup-by-supsystic')];
  // The email tiles of a play with a popup: what each email is
  $roleNames = ['contact' => __('Email', 'popup-by-supsystic'), 'chain' => __('Follow-up', 'popup-by-supsystic'), 'campaign' => __('Newsletter', 'popup-by-supsystic')];
  $runningCount = count(array_filter(array_column($cards, 'running')));
  ?>
  <div class="ppsgenPlayFilters" role="toolbar" aria-label="<?php esc_attr_e('Show plays', 'popup-by-supsystic'); ?>">
    <button type="button" class="ppsgenPlayFilter ppsgenPlayFilterOn" data-goal=""><?php echo esc_html(sprintf(__('All %d', 'popup-by-supsystic'), count($definitions))); ?></button>
    <?php foreach ($goalNames as $goal => $goalName) { ?>
      <button type="button" class="ppsgenPlayFilter" data-goal="<?php echo esc_attr($goal); ?>"><?php echo esc_html($goalName); ?></button>
    <?php } ?>
    <?php if ($runningCount > 0) { ?>
      <button type="button" class="ppsgenPlayFilter" data-goal="running"><?php echo esc_html(sprintf(__('Running %d', 'popup-by-supsystic'), $runningCount)); ?></button>
    <?php } ?>
    <a class="ppsgenMorePro" href="<?php echo esc_url($proTemplates['url']); ?>"><?php echo esc_html($proTemplates['text']); ?></a>
  </div>

  <div class="ppsgenPlayGrid ppsgenPlayGridC">
    <?php foreach ($definitions as $type => $definition) {
      $available = !empty($availability[$type]);
      $card = $cards[$type] ?? [];
      $tag = $available ? 'a' : 'div'; ?>
      <<?php echo esc_attr($tag); ?> class="ppsgenCard ppsgenPlayCard<?php echo $available ? '' : ' ppsgenPlayCardOff'; ?>" data-goal="<?php echo esc_attr($card['goal'] ?? ''); ?>" data-running="<?php echo !empty($card['running']) ? '1' : '0'; ?>"<?php if ($available) { ?> href="<?php echo esc_url($card['url']); ?>"<?php } ?>>
        <span class="ppsgenPlayVis<?php echo empty($card['design']) ? ' ppsgenPlayVisMail' : ''; ?>">
          <?php if (!empty($card['design'])) { ?>
            <span class="ppsgenPlayVisShot"><img src="<?php echo esc_url($card['design']['picture']); ?>" alt="<?php echo esc_attr($card['design']['name']); ?>"></span>
          <?php } ?>
          <?php if (!empty($card['emails'])) { ?>
            <span class="ppsgenPlayVisMails">
              <?php foreach (array_slice($card['emails'], 0, 2) as $index => $email) { ?>
                <span class="ppsgenPlayVisMail"><img src="<?php echo esc_url($email['picture']); ?>" alt="<?php echo esc_attr($email['name']); ?>"><em><?php echo esc_html(empty($card['design']) ? $email['name'] : ($roleNames[$email['role'] ?? ''] ?? __('Email', 'popup-by-supsystic'))); ?></em></span>
              <?php } ?>
            </span>
          <?php } ?>
        </span>
        <span class="ppsgenPlayBody">
          <span class="ppsgenPlayTitleRow">
            <span class="ppsgenPlayTitle"><?php echo esc_html($definition['title']); ?></span>
            <?php if (!empty($card['running'])) { ?><span class="ppsgenStatus ppsgenStatus-on"><?php esc_html_e('Running', 'popup-by-supsystic'); ?></span><?php } ?>
          </span>
          <span class="ppsgenMuted"><?php echo esc_html($definition['description']); ?></span>
          <span class="ppsgenPlayChips">
            <?php foreach ($definition['chips'] as $chip) { ?><span class="ppsgenChip"><?php echo esc_html($chip); ?></span><?php } ?>
          </span>
          <span class="ppsgenPlayFoot">
            <span class="ppsgenPlayGoal"><?php echo esc_html($goalNames[$card['goal'] ?? ''] ?? ''); ?></span>
            <span class="ppsgenPlayGo">
              <?php echo $available
                ? esc_html(sprintf(__('Start · about %d min →', 'popup-by-supsystic'), (int) $definition['minutes']))
                : esc_html__('Needs Popups, Forms and Contacts switched on in Settings › Features', 'popup-by-supsystic'); ?>
            </span>
          </span>
        </span>
      </<?php echo esc_attr($tag); ?>>
    <?php } ?>
  </div>

  <?php if (!empty($plays)) { ?>
    <section class="ppsgenCard">
      <h2><?php esc_html_e('Your plays', 'popup-by-supsystic'); ?></h2>
      <table class="ppsgenHomeTable">
        <thead>
          <tr>
            <th><?php esc_html_e('Play', 'popup-by-supsystic'); ?></th>
            <th><?php esc_html_e('Outcome', 'popup-by-supsystic'); ?></th>
            <th><?php esc_html_e('Status', 'popup-by-supsystic'); ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($plays as $play) {
            $status = (string) ($play['status'] ?? 'draft');
            if ($status === 'draft') {
              $url = add_query_arg(['tab' => 'play_setup', 'id' => $play['id']], $adminBase);
              $action = __('Finish setting up →', 'popup-by-supsystic');
            } elseif ($status === 'built') {
              $url = add_query_arg(['tab' => 'play_review', 'id' => $play['id']], $adminBase);
              $action = __('Review and go live →', 'popup-by-supsystic');
            } else {
              $url = add_query_arg(['tab' => 'play_summary', 'id' => $play['id']], $adminBase);
              $action = __('Results →', 'popup-by-supsystic');
            } ?>
            <tr data-play-id="<?php echo esc_attr($play['id']); ?>">
              <td><a href="<?php echo esc_url($url); ?>"><?php echo esc_html($play['name'] ?? ''); ?></a></td>
              <td class="ppsgenMuted"><?php echo esc_html($definitions[$play['type']]['title'] ?? ''); ?></td>
              <td><span class="ppsgenStatus ppsgenStatus-<?php echo esc_attr($status === 'live' ? 'on' : ($status === 'paused' ? 'off' : 'scheduled')); ?>"><?php echo esc_html($statusLabels[$status] ?? $status); ?></span></td>
              <td class="ppsgenReportLink">
                <a href="<?php echo esc_url($url); ?>"><?php echo esc_html($action); ?></a>
                · <a href="#" class="ppsgenPlayDelete" data-confirm="<?php esc_attr_e('Remove this play from the list? Its popup, form and emails stay in Popups, Forms and Campaigns.', 'popup-by-supsystic'); ?>"><?php esc_html_e('Remove', 'popup-by-supsystic'); ?></a>
              </td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
    </section>
  <?php } ?>

  <section class="ppsgenCard ppsgenPlayManual">
    <div>
      <h2><?php esc_html_e('Know exactly what you want?', 'popup-by-supsystic'); ?></h2>
      <p class="ppsgenMuted"><?php esc_html_e('Skip the questions and build it yourself.', 'popup-by-supsystic'); ?></p>
    </div>
    <div class="ppsgenPageActions">
      <?php if ($this->getFrame()->getModule('popup')) { ?><a class="ppsgenBtnSecondary" href="<?php echo esc_url(add_query_arg(['tab' => 'template_add', 'template_type' => 'popup'], $adminBase)); ?>"><?php esc_html_e('New popup', 'popup-by-supsystic'); ?></a><?php } ?>
      <?php if ($this->getFrame()->getModule('form')) { ?><a class="ppsgenBtnSecondary" href="<?php echo esc_url(add_query_arg(['tab' => 'template_add', 'template_type' => 'form'], $adminBase)); ?>"><?php esc_html_e('New form', 'popup-by-supsystic'); ?></a><?php } ?>
      <?php if ($this->getFrame()->getModule('eca')) { ?>
        <a class="ppsgenBtnSecondary" href="<?php echo esc_url(add_query_arg('tab', 'eca_newsletters', $adminBase)); ?>"><?php esc_html_e('New newsletter', 'popup-by-supsystic'); ?></a>
        <a class="ppsgenBtnSecondary" href="<?php echo esc_url(add_query_arg('tab', 'eca_chains', $adminBase)); ?>"><?php esc_html_e('New automation', 'popup-by-supsystic'); ?></a>
      <?php } ?>
    </div>
  </section>
</div>
