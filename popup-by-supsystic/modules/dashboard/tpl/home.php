<?php
if (!defined('ABSPATH')) {
  exit();
}
$home = is_array($this->home ?? null) ? $this->home : [];
$modules = $home['modules'] ?? [];
$adminBase = admin_url('admin.php?page=ppsgen');
$link = function ($tab, $extra = []) use ($adminBase) {
  return add_query_arg(array_merge(['tab' => $tab], $extra), $adminBase);
};
$startItems = [];
if (!empty($modules['popup'])) {
  $startItems[] = ['title' => __('New popup', 'popup-by-supsystic'), 'text' => __('Start from a template, then choose when visitors see it', 'popup-by-supsystic'), 'url' => $link('template_add', ['template_type' => 'popup'])];
}
if (!empty($modules['form'])) {
  $startItems[] = ['title' => __('New form', 'popup-by-supsystic'), 'text' => __('Collect enquiries and sign-ups straight into Contacts', 'popup-by-supsystic'), 'url' => $link('template_add', ['template_type' => 'form'])];
}
if (!empty($modules['eca'])) {
  $startItems[] = ['title' => __('Send a newsletter', 'popup-by-supsystic'), 'text' => __('One email to a list of contacts, now or at a set time', 'popup-by-supsystic'), 'url' => $link('eca_newsletters')];
  $startItems[] = ['title' => __('New automation', 'popup-by-supsystic'), 'text' => __('Welcome or follow up new contacts automatically', 'popup-by-supsystic'), 'url' => $link('eca_chains')];
}
if (!empty($modules['contact'])) {
  $startItems[] = ['title' => __('Import contacts', 'popup-by-supsystic'), 'text' => __('Bring in a CSV, WordPress users or WooCommerce customers', 'popup-by-supsystic'), 'url' => $link('contact_import')];
}
$automations = $home['automations'] ?? ['total' => 0, 'running' => 0];
$firstRun = !empty($this->firstRun);
$welcome = is_array($this->welcome ?? null) ? $this->welcome : [];
$proTemplates = is_array($this->proTemplates ?? null) ? $this->proTemplates : ['url' => '', 'text' => ''];
?>
<div class="ppsgenHome">
  <?php
  // CES 2.3.0: the PRO banner (Free) or the renewal of a licence that ends soon — collapsible, "remind me tomorrow"
  $proBanner = is_array($this->proBanner ?? null) ? $this->proBanner : [];
  if (!empty($proBanner)) {
    $pbCollapsed = !empty($proBanner['collapsed']); ?>
    <section class="cesPb cesPb-<?php echo esc_attr($proBanner['mode']); ?><?php echo $pbCollapsed ? ' cesPbCollapsed' : ''; ?>" aria-label="<?php esc_attr_e('CES PRO', 'popup-by-supsystic'); ?>">
      <div class="cesPbBar">
        <span class="cesProChip"><?php esc_html_e('PRO', 'popup-by-supsystic'); ?></span>
        <span class="cesPbShort"><?php echo esc_html($proBanner['short']); ?></span>
        <?php if ($proBanner['mode'] === 'renew') { ?>
          <a class="cesPbLink" href="<?php echo esc_url($proBanner['renew']['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($proBanner['renew']['text']); ?> →</a>
        <?php } else { ?>
          <a class="cesPbLink" href="<?php echo esc_url($proBanner['compareUrl']); ?>"><?php esc_html_e('Compare →', 'popup-by-supsystic'); ?></a>
        <?php } ?>
        <button type="button" class="cesPbToggle" aria-expanded="<?php echo $pbCollapsed ? 'false' : 'true'; ?>" aria-label="<?php esc_attr_e('Show or hide the offer', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
        <button type="button" class="cesPbX" title="<?php esc_attr_e('Remind me tomorrow', 'popup-by-supsystic'); ?>" aria-label="<?php esc_attr_e('Remind me tomorrow', 'popup-by-supsystic'); ?>">&times;</button>
      </div>
      <div class="cesPbBody">
        <div class="cesPbIntro">
          <h2 class="cesPbTitle"><?php echo esc_html($proBanner['title']); ?></h2>
          <p class="cesPbText"><?php echo esc_html($proBanner['text']); ?></p>
          <?php if (!empty($proBanner['chips'])) { ?>
            <ul class="cesPbChips">
              <?php foreach ($proBanner['chips'] as $chip) { ?>
                <li><span class="dashicons dashicons-<?php echo esc_attr($chip['icon']); ?>" aria-hidden="true"></span><?php echo esc_html($chip['text']); ?></li>
              <?php } ?>
            </ul>
          <?php } ?>
          <?php if ($proBanner['mode'] === 'renew') { ?>
            <div class="cesPbActs">
              <a class="cesPbBtn cesPbBtnMain" href="<?php echo esc_url($proBanner['renew']['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($proBanner['renew']['text']); ?></a>
              <a class="cesPbBtn" href="<?php echo esc_url($proBanner['upgrade']['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($proBanner['upgrade']['text']); ?></a>
            </div>
          <?php } else { ?>
            <div class="cesPbActs">
              <a class="cesPbBtn" href="<?php echo esc_url($proBanner['compareUrl']); ?>"><?php echo esc_html($proBanner['compare']); ?></a>
              <span class="cesPbGuarantee"><span class="dashicons dashicons-shield" aria-hidden="true"></span><?php echo esc_html($proBanner['guarantee']); ?></span>
            </div>
          <?php } ?>
        </div>
        <?php if (!empty($proBanner['plans'])) { ?>
          <div class="cesPbPlans">
            <?php // phones: the plans are a swipe row (Lifetime first, the next card peeks out), dots under it ?>
            <div class="cesPbTrack">
            <?php foreach ($proBanner['plans'] as $plan) { ?>
              <div class="cesPbPlan cesPbPlan-<?php echo esc_attr($plan['key']); ?>">
                <?php if (!empty($plan['best'])) { ?><span class="cesPbBest"><?php echo esc_html($plan['best']); ?></span><?php } ?>
                <span class="cesPbPlanName"<?php echo !empty($plan['names']) ? ' title="' . esc_attr($plan['names']) . '"' : ''; ?>><?php echo esc_html($plan['name']); ?></span>
                <span class="cesPbPrice"><b><?php echo esc_html($plan['price']); ?></b> <small><?php echo esc_html($plan['per']); ?></small></span>
                <span class="cesPbNote"><?php echo esc_html($plan['note']); ?></span>
                <a class="cesPbBuy" href="<?php echo esc_url($plan['buy']['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($plan['buy']['text']); ?></a>
                <?php if (!empty($plan['alt'])) { ?><a class="cesPbAlt" href="<?php echo esc_url($plan['alt']['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($plan['alt']['text']); ?></a><?php } ?>
              </div>
            <?php } ?>
            </div>
            <div class="cesPbDots" aria-hidden="true">
              <?php foreach ($proBanner['plans'] as $i => $plan) { ?><i></i><?php } ?>
              <span class="cesPbDotsNum">1/<?php echo (int) count($proBanner['plans']); ?></span>
            </div>
            <a class="cesPbMore" href="<?php echo esc_url($proBanner['compareUrl']); ?>"><?php echo esc_html($proBanner['moreSites']); ?></a>
          </div>
        <?php } ?>
      </div>
    </section>
  <?php } ?>
  <?php
  // CES 2.3.0: what's new, once after the update (closable)
  $whatsNew = is_array($this->whatsNew ?? null) ? $this->whatsNew : [];
  if (!empty($whatsNew)) { ?>
    <section class="cesWn" aria-labelledby="cesWnTitle">
      <div class="cesWnHead">
        <span class="cesWnPill"><?php echo esc_html(implode('.', array_slice(explode('.', PPSGEN_VERSION), 0, 2)) . '.0'); ?></span>
        <h2 id="cesWnTitle"><?php esc_html_e("What's new in CES", 'popup-by-supsystic'); ?></h2>
        <button type="button" class="cesWnX" aria-label="<?php esc_attr_e('Close', 'popup-by-supsystic'); ?>">&times;</button>
      </div>
      <div class="cesWnGrid">
        <?php foreach ($whatsNew['free'] as $wn) {
          $wnIcon = $wn['icon'] === 'ai'
            ? '<span class="dashicons cesWnWand" aria-hidden="true"><span class="cesAiWandIco"></span></span>'
            : '<span class="dashicons dashicons-' . esc_attr($wn['icon']) . '" aria-hidden="true"></span>';
          $wnBody = $wnIcon . '<div><b>' . esc_html($wn['title']) . '</b><span>' . esc_html($wn['text']) . '</span></div>';
          if (!empty($wn['url'])) { ?>
          <a class="cesWnItem" href="<?php echo esc_url($wn['url']); ?>"><?php echo $wnBody; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?></a>
          <?php } else { ?>
          <div class="cesWnItem"><?php echo $wnBody; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?></div>
          <?php }
        } ?>
        <?php foreach ($whatsNew['pro'] as $wn) {
          if (!empty($whatsNew['hasPro'])) { ?>
            <div class="cesWnItem"><span class="dashicons dashicons-<?php echo esc_attr($wn['icon']); ?>" aria-hidden="true"></span><div><b><?php echo esc_html($wn['title']); ?></b><span><?php echo esc_html($wn['text']); ?></span></div></div>
          <?php } else { ?>
            <button type="button" class="cesWnItem cesWnPro" data-ces-pro="<?php echo esc_attr($wn['feature']); ?>"><span class="dashicons dashicons-<?php echo esc_attr($wn['icon']); ?>" aria-hidden="true"></span><div><b><?php echo esc_html($wn['title']); ?> <span class="cesProChip">PRO</span></b><span><?php echo esc_html($wn['text']); ?></span></div></button>
          <?php }
        } ?>
      </div>
    </section>
  <?php } ?>
  <?php if ($firstRun && !empty($welcome['goals'])) {
    // CES 2.3.0 first run: pick a goal, see the FREE templates, start the recommended play
    $goals = $welcome['goals'];
    $show = $welcome['show'] ?? [];
    $firstGoal = (string) array_key_first($goals); ?>
    <section class="ppsgenWelcome">
      <div class="ppsgenWelcomeTop">
        <div class="ppsgenWelcomeIntro">
          <span class="ppsgenWelcomePill"><?php esc_html_e('Welcome to CES', 'popup-by-supsystic'); ?></span>
          <h1 class="ppsgenWelcomeTitle"><?php esc_html_e('What should your website do for you?', 'popup-by-supsystic'); ?></h1>
          <p class="ppsgenPageSub"><?php esc_html_e('Pick a goal. CES builds the popup, the form and the emails from ready FREE templates — you only check the words.', 'popup-by-supsystic'); ?></p>
          <div class="ppsgenWelcomeGoals">
            <?php foreach ($goals as $type => $goal) { ?>
              <button type="button" class="ppsgenWelcomeGoal<?php echo $type === $firstGoal ? ' ppsgenWelcomeGoalOn' : ''; ?>" data-goal="<?php echo esc_attr($type); ?>" aria-pressed="<?php echo $type === $firstGoal ? 'true' : 'false'; ?>">
                <b><?php echo esc_html($goal['tile']); ?></b>
                <span><?php echo esc_html($goal['sub']); ?></span>
              </button>
            <?php } ?>
            <?php if (!empty($modules['popup'])) { ?>
              <a class="ppsgenWelcomeGoal" href="<?php echo esc_url($link('template_add', ['template_type' => 'popup'])); ?>"><b><?php esc_html_e('Just make a popup', 'popup-by-supsystic'); ?></b><span><?php esc_html_e('Start from a FREE template or a blank one', 'popup-by-supsystic'); ?></span></a>
            <?php } ?>
            <?php if (!empty($modules['eca'])) { ?>
              <a class="ppsgenWelcomeGoal" href="<?php echo esc_url($link('eca_newsletters')); ?>"><b><?php esc_html_e('Send a newsletter', 'popup-by-supsystic'); ?></b><span><?php esc_html_e('One email to a list or a tag', 'popup-by-supsystic'); ?></span></a>
            <?php } ?>
          </div>
        </div>
        <?php if (count($show) >= 2) { ?>
          <div class="ppsgenWelcomeShow">
            <a class="ppsgenWelcomeBrowser" href="<?php echo esc_url($show[0]['url']); ?>" title="<?php echo esc_attr($show[0]['name']); ?>"><span class="ppsgenWelcomeChrome"><i></i><i></i><i></i></span><img src="<?php echo esc_url($show[0]['picture']); ?>" alt="<?php echo esc_attr($show[0]['name']); ?>"></a>
            <a class="ppsgenWelcomePhone" href="<?php echo esc_url($show[1]['url']); ?>" title="<?php echo esc_attr($show[1]['name']); ?>"><img src="<?php echo esc_url($show[1]['picture']); ?>" alt="<?php echo esc_attr($show[1]['name']); ?>"></a>
            <span class="ppsgenWelcomeBadge"><b><?php esc_html_e('FREE', 'popup-by-supsystic'); ?></b><span><?php esc_html_e('popups, forms and emails', 'popup-by-supsystic'); ?></span></span>
          </div>
        <?php } ?>
      </div>
      <?php if (count($show) > 2) { ?>
        <div class="ppsgenWelcomeStrip">
          <div class="ppsgenWelcomeTrack">
            <?php foreach ([0, 1] as $copy) { ?>
              <?php foreach (array_slice($show, 2) as $item) { ?>
                <a href="<?php echo esc_url($item['url']); ?>" title="<?php echo esc_attr($item['name']); ?>"<?php echo $copy ? ' aria-hidden="true" tabindex="-1"' : ''; ?>><img src="<?php echo esc_url($item['picture']); ?>" alt="<?php echo $copy ? '' : esc_attr($item['name']); ?>"></a>
              <?php } ?>
            <?php } ?>
          </div>
        </div>
      <?php } ?>
      <p class="ppsgenWelcomeMore"><a class="ppsgenMorePro" href="<?php echo esc_url($proTemplates['url']); ?>"><?php echo esc_html($proTemplates['text']); ?></a></p>
      <?php foreach ($goals as $type => $goal) { ?>
        <div class="ppsgenCard ppsgenWelcomeRec" data-goal="<?php echo esc_attr($type); ?>"<?php echo $type === $firstGoal ? '' : ' hidden'; ?>>
          <div class="ppsgenWelcomeRecText">
            <span class="ppsgenWelcomePill"><?php echo esc_html(sprintf(__('Recommended for “%s”', 'popup-by-supsystic'), $goal['tile'])); ?></span>
            <h2><?php echo esc_html($goal['title']); ?></h2>
            <p class="ppsgenMuted"><?php echo esc_html($goal['description']); ?></p>
            <p class="ppsgenWelcomeCap"><?php esc_html_e('This play will create', 'popup-by-supsystic'); ?></p>
            <ul class="ppsgenWelcomeMake">
              <?php foreach ($goal['creates'] as $item) { ?>
                <li class="ppsgenWelcomeMake-<?php echo esc_attr($item['icon']); ?>"><?php echo esc_html($item['text']); ?></li>
              <?php } ?>
            </ul>
            <div class="ppsgenPageActions">
              <a class="ppsgenBtnPrimary" href="<?php echo esc_url($goal['url']); ?>"><?php esc_html_e('Set it up', 'popup-by-supsystic'); ?></a>
              <a class="ppsgenBtnSecondary" href="<?php echo esc_url($link('plays')); ?>"><?php esc_html_e('See all plays', 'popup-by-supsystic'); ?></a>
            </div>
          </div>
          <a class="ppsgenWelcomeRecVis" href="<?php echo esc_url($goal['url']); ?>" aria-label="<?php echo esc_attr($goal['title']); ?>">
            <?php if (!empty($goal['design'])) { ?>
              <span class="ppsgenPlayVisShot"><img src="<?php echo esc_url($goal['design']['picture']); ?>" alt="" loading="lazy"></span>
            <?php } ?>
            <?php foreach (array_slice($goal['emails'], 0, !empty($goal['design']) ? 1 : 2) as $email) { ?>
              <span class="ppsgenPlayVisMail"><img src="<?php echo esc_url($email['picture']); ?>" alt="" loading="lazy"><em><?php echo esc_html(!empty($goal['design']) ? __('Email', 'popup-by-supsystic') : $email['name']); ?></em></span>
            <?php } ?>
          </a>
        </div>
      <?php } ?>
      <p class="ppsgenWelcomeHideRow"><a href="#" class="ppsgenWelcomeHide"><?php esc_html_e('Hide this and show the usual Home', 'popup-by-supsystic'); ?></a></p>
    </section>
  <?php } else { ?>
  <div class="ppsgenPageHead">
    <div>
      <h1 class="ppsgenPageTitle"><?php esc_html_e('Home', 'popup-by-supsystic'); ?></h1>
      <p class="ppsgenPageSub"><?php esc_html_e('How your website engaged visitors in the last 7 days.', 'popup-by-supsystic'); ?></p>
    </div>
    <div class="ppsgenPageActions">
      <?php if (!empty($modules['eca'])) { ?>
        <a class="ppsgenBtnSecondary" href="<?php echo esc_url($link('eca_newsletters')); ?>"><?php esc_html_e('Send a newsletter', 'popup-by-supsystic'); ?></a>
      <?php } ?>
      <a class="ppsgenBtnPrimary" href="<?php echo esc_url($link('plays')); ?>">+ <?php esc_html_e('Start a play', 'popup-by-supsystic'); ?></a>
    </div>
  </div>
  <?php } ?>

  <?php if (!empty($home['cards'])) { ?>
    <div class="ppsgenStatCards">
      <?php foreach ($home['cards'] as $card) { ?>
        <?php $cardTag = !empty($card['url']) ? 'a' : 'div'; ?>
        <<?php echo esc_attr($cardTag); ?> class="ppsgenCard ppsgenStatCard"<?php if (!empty($card['url'])) { ?> href="<?php echo esc_url($card['url']); ?>"<?php } ?>>
          <div class="ppsgenStatLabel"><?php echo esc_html($card['label']); ?></div>
          <div class="ppsgenStatValue"><?php echo esc_html($card['value']); ?></div>
          <div class="ppsgenStatSub"><?php echo esc_html($card['sub']); ?></div>
        </<?php echo esc_attr($cardTag); ?>>
      <?php } ?>
    </div>
  <?php } ?>

  <div class="ppsgenHomeGrid">
    <div class="ppsgenHomeMain">
      <?php $homePlays = is_array($this->homePlays ?? null) ? $this->homePlays : []; ?>
      <section class="ppsgenCard">
        <div class="ppsgenCardHead">
          <h2><?php esc_html_e('Your plays', 'popup-by-supsystic'); ?></h2>
          <a href="<?php echo esc_url($link('plays')); ?>"><?php esc_html_e('All plays', 'popup-by-supsystic'); ?></a>
        </div>
        <?php if (empty($homePlays)) { ?>
          <p class="ppsgenEmpty"><?php esc_html_e('No plays yet. A play sets up a popup, form and emails for one goal, like getting more enquiries.', 'popup-by-supsystic'); ?> <a href="<?php echo esc_url($link('plays')); ?>"><?php esc_html_e('Start one →', 'popup-by-supsystic'); ?></a></p>
        <?php } else { ?>
          <?php foreach ($homePlays as $homePlay) {
            $status = (string) ($homePlay['status'] ?? 'draft');
            $target = $status === 'draft' ? 'play_setup' : ($status === 'built' ? 'play_review' : 'play_summary'); ?>
            <a class="ppsgenHomePlay" href="<?php echo esc_url($link($target, ['id' => $homePlay['id']])); ?>">
              <?php if (!empty($homePlay['picture'])) { ?><span class="ppsgenHomePlayShot"><img src="<?php echo esc_url($homePlay['picture']); ?>" alt="" loading="lazy"></span><?php } ?>
              <span class="ppsgenHomePlayBody">
                <span class="ppsgenStartItemTitle"><?php echo esc_html($homePlay['name'] ?? ''); ?></span>
                <span class="ppsgenMuted"><?php echo esc_html($this->playDefinitions[$homePlay['type']]['title'] ?? ''); ?><?php echo $status === 'draft' ? ' · ' . esc_html__('questions answered, not built yet', 'popup-by-supsystic') : ''; ?></span>
                <?php if (!empty($homePlay['chips'])) { ?>
                  <span class="ppsgenPlayChips"><?php foreach (array_unique($homePlay['chips']) as $chip) { ?><span class="ppsgenChip"><?php echo esc_html($chip); ?></span><?php } ?></span>
                <?php } ?>
              </span>
              <?php if (!empty($homePlay['stats'])) { ?>
                <span class="ppsgenHomePlayNum"><strong><?php echo esc_html(number_format_i18n((int) $homePlay['stats']['primary'])); ?></strong> <span class="ppsgenMuted"><?php echo esc_html(mb_strtolower($this->playDefinitions[$homePlay['type']]['people'] ?? __('People', 'popup-by-supsystic'))); ?></span></span>
              <?php } else { ?>
                <span class="ppsgenHomePlayNum"><?php echo esc_html($status === 'draft' ? __('Finish setting up →', 'popup-by-supsystic') : __('Review and go live →', 'popup-by-supsystic')); ?></span>
              <?php } ?>
              <span class="ppsgenStatus ppsgenStatus-<?php echo esc_attr($status === 'live' ? 'on' : ($status === 'paused' ? 'off' : 'scheduled')); ?>"><?php echo esc_html(['draft' => __('Draft', 'popup-by-supsystic'), 'built' => __('Not live yet', 'popup-by-supsystic'), 'live' => __('Live', 'popup-by-supsystic'), 'paused' => __('Paused', 'popup-by-supsystic')][$status] ?? $status); ?></span>
            </a>
          <?php } ?>
        <?php } ?>
      </section>
      <?php if (!empty($modules['form'])) { ?>
        <section class="ppsgenCard">
          <div class="ppsgenCardHead">
            <h2><?php esc_html_e('Recent enquiries', 'popup-by-supsystic'); ?></h2>
            <?php if (!empty($modules['contact'])) { ?>
              <a href="<?php echo esc_url($link('contact_list')); ?>"><?php esc_html_e('All contacts', 'popup-by-supsystic'); ?></a>
            <?php } ?>
          </div>
          <?php if (!empty($home['recent'])) { ?>
            <table class="ppsgenHomeTable">
              <thead>
                <tr>
                  <th><?php esc_html_e('Name', 'popup-by-supsystic'); ?></th>
                  <th><?php esc_html_e('Email', 'popup-by-supsystic'); ?></th>
                  <th><?php esc_html_e('Came from', 'popup-by-supsystic'); ?></th>
                  <th><?php esc_html_e('When', 'popup-by-supsystic'); ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($home['recent'] as $row) { ?>
                  <tr>
                    <td><a href="<?php echo esc_url($row['url']); ?>"><?php echo esc_html($row['name'] !== '' ? $row['name'] : __('(no name)', 'popup-by-supsystic')); ?></a></td>
                    <td class="ppsgenMuted"><?php echo esc_html($row['email']); ?></td>
                    <td><?php if ($row['source'] !== '') { ?><span class="ppsgenChip"><?php echo esc_html($row['source']); ?></span><?php } ?></td>
                    <td class="ppsgenMuted"><?php echo esc_html($row['when']); ?></td>
                  </tr>
                <?php } ?>
              </tbody>
            </table>
          <?php } else { ?>
            <p class="ppsgenEmpty"><?php esc_html_e('No enquiries yet. They appear here as soon as someone sends a form.', 'popup-by-supsystic'); ?></p>
          <?php } ?>
        </section>
      <?php } ?>
      <?php $monthly = is_array($this->monthly ?? null) ? $this->monthly : []; ?>
      <?php if (!empty($monthly['rows'])) { ?>
        <section class="ppsgenCard ppsgenThisMonth">
          <div class="ppsgenCardHead">
            <h2><?php esc_html_e('This month', 'popup-by-supsystic'); ?></h2>
            <span class="ppsgenMuted"><?php esc_html_e('so far, compared with the same days last month', 'popup-by-supsystic'); ?></span>
          </div>
          <table class="ppsgenHomeTable">
            <thead>
              <tr>
                <th></th>
                <th><?php echo esc_html($monthly['this_label']); ?></th>
                <th><?php echo esc_html($monthly['last_label']); ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($monthly['rows'] as $row) { ?>
                <tr>
                  <td><?php echo esc_html($row['label']); ?></td>
                  <td><strong><?php echo esc_html(number_format_i18n($row['this'])); ?></strong></td>
                  <td class="ppsgenMuted"><?php echo esc_html(number_format_i18n($row['last'])); ?></td>
                  <td class="ppsgenThisMonthChange<?php echo $row['change'] !== null ? ($row['change'] >= 0 ? ' ppsgenThisMonthUp' : ' ppsgenThisMonthDown') : ''; ?>"><?php echo $row['change'] === null ? '—' : esc_html(($row['change'] > 0 ? '+' : '') . $row['change'] . '%'); ?></td>
                </tr>
              <?php } ?>
            </tbody>
          </table>
          <?php $monthlyReport = is_array($this->monthlyReport ?? null) ? $this->monthlyReport : []; ?>
          <div class="ppsgenThisMonthEmail">
            <label><input type="checkbox" class="ppsgenMonthlyReportToggle"<?php checked(!empty($monthlyReport['enabled'])); ?>> <?php echo esc_html(sprintf(__('Email me last month’s summary on the 1st of each month (to %s)', 'popup-by-supsystic'), $monthlyReport['to'] ?? '')); ?></label>
            <a href="#" class="ppsgenMonthlyReportSample"><?php esc_html_e('Send me a sample now', 'popup-by-supsystic'); ?></a>
          </div>
        </section>
      <?php } ?>
    </div>

    <div class="ppsgenHomeSide">
      <section class="ppsgenCard">
        <h2><?php esc_html_e('Needs your attention', 'popup-by-supsystic'); ?></h2>
        <?php if (!empty($home['attention'])) { ?>
          <?php foreach ($home['attention'] as $item) { ?>
            <div class="ppsgenAttention">
              <span class="ppsgenAttentionDot"></span>
              <div>
                <div class="ppsgenAttentionTitle"><?php echo esc_html($item['title']); ?></div>
                <div class="ppsgenMuted"><?php echo esc_html($item['text']); ?></div>
                <a href="<?php echo esc_url($item['url']); ?>"<?php echo !empty($item['pro']) ? ' data-ces-pro="' . esc_attr($item['pro']) . '" data-ces-pro-screen="home"' : ''; ?>><?php echo esc_html($item['link']); ?></a>
              </div>
            </div>
          <?php } ?>
        <?php } else { ?>
          <p class="ppsgenEmpty"><?php esc_html_e('All good. Nothing needs fixing right now.', 'popup-by-supsystic'); ?></p>
        <?php } ?>
      </section>

      <?php if (!empty($startItems)) { ?>
        <section class="ppsgenCard">
          <h2><?php esc_html_e('Start something new', 'popup-by-supsystic'); ?></h2>
          <?php foreach ($startItems as $item) { ?>
            <a class="ppsgenStartItem" href="<?php echo esc_url($item['url']); ?>">
              <span class="ppsgenStartItemTitle"><?php echo esc_html($item['title']); ?></span>
              <span class="ppsgenMuted"><?php echo esc_html($item['text']); ?></span>
            </a>
          <?php } ?>
          <?php if (!empty($modules['popup']) && !empty($proTemplates['url'])) { ?>
            <p class="ppsgenHomeMorePro"><a class="ppsgenMorePro" href="<?php echo esc_url($proTemplates['url']); ?>"><?php echo esc_html($proTemplates['text']); ?></a></p>
          <?php } ?>
        </section>
      <?php } ?>

      <?php if (empty($home['is_pro']) && !empty($modules['eca'])) { ?>
        <section class="ppsgenCard">
          <div class="ppsgenStatLabel"><?php esc_html_e('Your Free plan', 'popup-by-supsystic'); ?></div>
          <div class="ppsgenMeterRow">
            <span><?php esc_html_e('Automations', 'popup-by-supsystic'); ?></span>
            <span class="ppsgenMuted"><?php echo esc_html(sprintf(__('%1$d of %2$d running', 'popup-by-supsystic'), min((int) $automations['running'], 1), 1)); ?></span>
          </div>
          <div class="ppsgenMeter"><div style="width: <?php echo esc_attr((int) $automations['running'] > 0 ? '100' : '0'); ?>%;"></div></div>
          <?php if ((int) $automations['running'] > 0) { ?>
            <p class="ppsgenMuted"><?php esc_html_e('Build as many automations as you like and switch between them. To run a second one at the same time, like a welcome series next to your follow-up, PRO runs as many as you need.', 'popup-by-supsystic'); ?></p>
            <a href="<?php echo esc_url($link('settings_pro')); ?>"><?php esc_html_e('See what PRO adds →', 'popup-by-supsystic'); ?></a>
          <?php } ?>
        </section>
      <?php } ?>
    </div>
  </div>

  <?php
  // CES 2.3.0: what the Help page said (tab=dashboard_overview opens this anchor now): how CES works, the move from
  // Classic PopUp (first, so the first visit after the upgrade sees it at once), the parts of CES and the PRO prices
  $aboutLegacy = function_exists('ppsgen_is_legacy_user') && ppsgen_is_legacy_user();
  $aboutLegacyActive = function_exists('ppsgen_is_legacy_active') && ppsgen_is_legacy_active();
  $aboutClassicSwitch = function_exists('ppsgen_classic_switch_available') && ppsgen_classic_switch_available();
  $aboutPro = function_exists('ppsgen_is_pro_license_active') && ppsgen_is_pro_license_active();
  $aboutFlow = [
    ['icon' => 'testimonial', 'title' => __('Popup', 'popup-by-supsystic'), 'text' => __('Show the right offer', 'popup-by-supsystic')],
    ['icon' => 'format-aside', 'title' => __('Form', 'popup-by-supsystic'), 'text' => __('Capture the lead', 'popup-by-supsystic')],
    ['icon' => 'admin-users', 'title' => __('CRM', 'popup-by-supsystic'), 'text' => __('Segment and enrich', 'popup-by-supsystic')],
    ['icon' => 'email-alt2', 'title' => __('Email', 'popup-by-supsystic'), 'text' => __('Follow up automatically', 'popup-by-supsystic')],
  ];
  $aboutParts = [
    ['icon' => 'testimonial', 'title' => __('Modern popup builder', 'popup-by-supsystic'), 'text' => __('Create responsive popups with design controls, templates, triggers, statistics, custom CSS/JS, and form blocks inside the same builder.', 'popup-by-supsystic')],
    ['icon' => 'format-aside', 'title' => __('Forms connected to CRM', 'popup-by-supsystic'), 'text' => __('Build forms that create or update contacts, collect structured fields, support validation, and feed your campaigns automatically.', 'popup-by-supsystic')],
    ['icon' => 'admin-users', 'title' => __('Contact database', 'popup-by-supsystic'), 'text' => __('Manage contacts, fields, tags, verification, activity, imports, exports, and engagement signals in one WordPress-native CRM.', 'popup-by-supsystic')],
    ['icon' => 'admin-links', 'title' => __('Email campaigns and flows', 'popup-by-supsystic'), 'text' => __('Use templates, campaign chains, waits, flow logs, open/click events, and automation rules to follow up after each action.', 'popup-by-supsystic')],
  ];
  ?>
  <section class="ppsgenAbout" id="ces-about" aria-label="<?php esc_attr_e('How CES works', 'popup-by-supsystic'); ?>">
    <h2 class="ppsgenAboutTitle"><?php esc_html_e('How CES works', 'popup-by-supsystic'); ?></h2>

    <?php if ($aboutLegacy && !$aboutClassicSwitch) { ?>
      <?php // 2.3.0+: no Classic PopUp admin any more, every Classic popup is moved to CES ?>
      <div class="ppsgenCard ppsgenAboutNote">
        <span class="ppsgenAboutNoteIco dashicons dashicons-yes-alt" aria-hidden="true"></span>
        <div class="ppsgenAboutNoteText">
          <h3><?php esc_html_e('Your Classic popups are in CES now.', 'popup-by-supsystic'); ?></h3>
          <p><?php esc_html_e('They look and work on the site as before, with their settings, statistics and subscribers. Edit them in Popups, like any CES popup.', 'popup-by-supsystic'); ?></p>
        </div>
        <a class="ppsgenBtnSecondary" href="<?php echo esc_url($link('popup_list')); ?>"><?php esc_html_e('Open Popups', 'popup-by-supsystic'); ?></a>
      </div>
    <?php } elseif ($aboutLegacy) { ?>
      <div class="ppsgenCard ppsgenAboutNote">
        <span class="ppsgenAboutNoteIco dashicons dashicons-shield" aria-hidden="true"></span>
        <div class="ppsgenAboutNoteText">
          <h3><?php esc_html_e('Your Classic PopUp setup is safe.', 'popup-by-supsystic'); ?></h3>
          <p><?php echo esc_html($aboutLegacyActive ? __('Preview the new admin panel without turning Classic PopUp off. When you activate the new interface, your existing Classic popups continue working on the site and remain editable from Classic PopUp.', 'popup-by-supsystic') : __('The new admin panel is active. Your existing Classic popups still work on the site and remain editable from Classic PopUp whenever you enable it from Settings › Classic PopUp.', 'popup-by-supsystic')); ?></p>
        </div>
        <a class="ppsgenBtnSecondary" href="<?php echo esc_url($link('dashboard_options')); ?>"><?php esc_html_e('Dashboard Options', 'popup-by-supsystic'); ?></a>
      </div>
    <?php } ?>

    <div class="ppsgenCard ppsgenAboutHero">
      <div class="ppsgenAboutIntro">
        <h3><?php esc_html_e('One workspace for popups, forms, CRM contacts, and email campaigns.', 'popup-by-supsystic'); ?></h3>
        <p><?php esc_html_e('The new Supsystic interface is built around complete marketing flows: collect a lead, store it in CRM, tag it, trigger email campaigns, and measure what happened from the same plugin.', 'popup-by-supsystic'); ?></p>
        <div class="ppsgenAboutActs">
          <a class="ppsgenBtnSecondary" href="<?php echo esc_url($link('plays')); ?>"><span class="dashicons dashicons-flag" aria-hidden="true"></span><?php esc_html_e('Plays', 'popup-by-supsystic'); ?></a>
          <?php // the tutorial is paused (hidden by the shell CSS) until it is rebuilt for the top bar ?>
          <button type="button" class="ppsgenBtnSecondary ppsgenTourStartBtn" data-tour-id="dashboard"><span class="dashicons dashicons-controls-play" aria-hidden="true"></span><?php esc_html_e('Start tutorial', 'popup-by-supsystic'); ?></button>
        </div>
      </div>
      <ol class="ppsgenAboutFlow">
        <?php foreach ($aboutFlow as $step) { ?>
          <li><span class="dashicons dashicons-<?php echo esc_attr($step['icon']); ?>" aria-hidden="true"></span><b><?php echo esc_html($step['title']); ?></b><small><?php echo esc_html($step['text']); ?></small></li>
        <?php } ?>
      </ol>
    </div>

    <div class="ppsgenAboutGrid">
      <?php foreach ($aboutParts as $part) { ?>
        <div class="ppsgenCard ppsgenAboutPart">
          <span class="dashicons dashicons-<?php echo esc_attr($part['icon']); ?>" aria-hidden="true"></span>
          <h3><?php echo esc_html($part['title']); ?></h3>
          <p><?php echo esc_html($part['text']); ?></p>
        </div>
      <?php } ?>
    </div>

    <?php // only sites that had Classic PopUp (its popups, or the move to CES) get the comparison
    if ($aboutLegacy) { ?>
      <div class="ppsgenCard ppsgenAboutCompare">
        <div>
          <h3><?php esc_html_e('What changed from Classic PopUp?', 'popup-by-supsystic'); ?></h3>
          <p><?php esc_html_e('Classic PopUp was focused mainly on popup creation. Customer Engagement System turns the popup into the first step of a full marketing system: forms, CRM, campaigns, templates, mail configurations, and PRO extensions now live together.', 'popup-by-supsystic'); ?></p>
        </div>
        <ul>
          <li><?php esc_html_e('One menu and one visual language for every marketing module.', 'popup-by-supsystic'); ?></li>
          <li><?php esc_html_e('Shared templates and assets across popups, forms, and email content.', 'popup-by-supsystic'); ?></li>
          <li><?php esc_html_e('Statistics and contact activity designed for repeated optimization.', 'popup-by-supsystic'); ?></li>
          <?php if ($aboutClassicSwitch) { ?>
            <li><?php esc_html_e('Classic PopUp keeps running your existing popups while you migrate at your own pace.', 'popup-by-supsystic'); ?></li>
          <?php } else { ?>
            <li><?php esc_html_e('Your Classic popups keep their look and settings in CES and are edited in the same place as new ones.', 'popup-by-supsystic'); ?></li>
          <?php } ?>
        </ul>
      </div>
    <?php } ?>

    <?php if (!$aboutPro) { ?>
      <?php // CES PRO prices and the Bundle: put in from the page footer (DashboardModulePpsgen::printOverviewPricing) ?>
      <section class="ppsgenAboutPrices" id="ppsgen-overview-pricing" aria-label="<?php esc_attr_e('CES PRO licences', 'popup-by-supsystic'); ?>"></section>
    <?php } ?>
  </section>
</div>
