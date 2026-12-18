<?php
if (!defined('ABSPATH')) {
  exit();
}
$sections = is_array($this->sections ?? null) ? $this->sections : [];
$currentSection = (string) ($this->currentSection ?? '');
$currentItem = (string) ($this->currentSectionItem ?? '');
$emailStatus = is_array($this->emailStatus ?? null) ? $this->emailStatus : [];
// Outcomes | Workspace | System, as in the CES UX architecture
$groups = [
  ['home', 'plays'],
  ['popups', 'forms', 'contacts', 'campaigns', 'reports', 'ai'],
];
$current = $sections[$currentSection] ?? [];
$subItems = !empty($current['items']) && ($current['layout'] ?? '') !== 'side' ? $current['items'] : [];
?>
<div class="ppsgenDashNavigationWrapper ppsgenTopBarWrapper">
  <nav class="ppsgenTopBar" aria-label="<?php esc_attr_e('Customer Engagement System', 'popup-by-supsystic'); ?>">
    <a class="ppsgenTopBarLogo" href="<?php echo esc_url(admin_url('admin.php?page=ppsgen')); ?>">
      <img class="ppsgenTopBarLogoMark" src="<?php echo esc_url(PPSGEN_MODULES_URL . 'dashboard/assets/img/header-logo.webp'); ?>" width="28" height="28" alt="">
      <span class="ppsgenTopBarLogoText">
        <span class="ppsgenTopBarLogoName"><?php esc_html_e('Customer Engagement System', 'popup-by-supsystic'); ?></span>
        <span class="ppsgenTopBarLogoBy"><?php esc_html_e('by Supsystic', 'popup-by-supsystic'); ?></span>
      </span>
      <span class="ppsgenTopBarLogoShort" aria-hidden="true">CES</span>
    </a>
    <?php foreach ($groups as $groupIndex => $group) { ?>
      <?php if ($groupIndex > 0) { ?><span class="ppsgenTopBarSep"></span><?php } ?>
      <?php foreach ($group as $key) { ?>
        <?php if (empty($sections[$key])) {
          continue;
        } ?>
        <a class="ppsgenTopBarLink<?php echo $key === $currentSection ? ' ppsgenTopBarLinkOn' : ''; ?>" href="<?php echo esc_url($sections[$key]['url']); ?>"><?php if (!empty($sections[$key]['icon'])) { ?><span class="cesAiWandIco ppsgenTopBarIco-<?php echo esc_attr($sections[$key]['icon']); ?>" aria-hidden="true"></span><?php } ?><?php echo esc_html($sections[$key]['title']); ?></a>
      <?php } ?>
    <?php } ?>
    <span class="ppsgenTopBarGrow"></span>
    <?php if (!empty($emailStatus['label'])) { ?>
      <a class="ppsgenTopBarPill ppsgenTopBarPill-<?php echo esc_attr($emailStatus['state']); ?>" href="<?php echo esc_url($emailStatus['url']); ?>" title="<?php echo esc_attr($emailStatus['hint']); ?>" aria-label="<?php echo esc_attr($emailStatus['label']); ?>">
        <span class="ppsgenTopBarPillDot"></span><span class="ppsgenTopBarPillText"><?php echo esc_html($emailStatus['label']); ?></span>
      </a>
    <?php } ?>
    <span class="ppsgenTopBarSep"></span>
    <?php if (!empty($sections['settings'])) { ?>
      <a class="ppsgenTopBarLink<?php echo $currentSection === 'settings' ? ' ppsgenTopBarLinkOn' : ''; ?>" href="<?php echo esc_url($sections['settings']['url']); ?>"><?php echo esc_html($sections['settings']['title']); ?></a>
    <?php } ?>
    <?php // CES 2.3.0: the documentation on supsystic.com instead of Help (its content is at the bottom of Home, #ces-about) ?>
    <?php // a narrow bar shows only its icon (ppsgen.backend.js fits the bar into one row); the name stays in title / aria-label ?>
    <a class="ppsgenTopBarLink ppsgenTopBarDocs" href="<?php echo esc_url('https://supsystic.com/docs/ces/?utm_source=ces_plugin&utm_medium=topbar&utm_campaign=docs'); ?>" target="_blank" rel="noopener" title="<?php esc_attr_e('Documentation', 'popup-by-supsystic'); ?>" aria-label="<?php esc_attr_e('Documentation', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-book-alt ppsgenTopBarDocsIco" aria-hidden="true"></span><span class="ppsgenTopBarDocsText"><?php esc_html_e('Documentation', 'popup-by-supsystic'); ?></span><span class="ppsgenTopBarExt" aria-hidden="true"></span></a>
    <button
      type="button"
      class="ppsgenThemeToggleBtn"
      data-theme-label-dark="<?php echo esc_attr__('Dark Theme', 'popup-by-supsystic'); ?>"
      data-theme-label-light="<?php echo esc_attr__('Light Theme', 'popup-by-supsystic'); ?>"
      title="<?php echo esc_attr__('Dark Theme', 'popup-by-supsystic'); ?>"
    >
      <span class="dashicons dashicons-lightbulb"></span>
      <span class="ppsgenThemeToggleBtnText"><?php esc_html_e('Dark Theme', 'popup-by-supsystic'); ?></span>
    </button>
  </nav>
  <?php if (!empty($subItems) && count($subItems) > 1) { ?>
    <nav class="ppsgenSubTabs" aria-label="<?php echo esc_attr($current['title']); ?>">
      <?php foreach ($subItems as $item) { ?>
        <?php if (!empty($item['group'])) {
          continue;
        } ?>
        <a class="ppsgenSubTab<?php echo $item['tab'] === $currentItem ? ' ppsgenSubTabOn' : ''; ?>" href="<?php echo esc_url($item['url']); ?>">
          <?php echo esc_html($item['title']); ?>
          <?php if (!empty($item['pro'])) { ?><span class="ppsgenProChip">PRO</span><?php } ?>
        </a>
      <?php } ?>
    </nav>
  <?php } ?>
</div>
