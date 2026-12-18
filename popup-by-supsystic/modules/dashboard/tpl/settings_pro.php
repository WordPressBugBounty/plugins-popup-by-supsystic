<?php
if (!defined('ABSPATH')) {
  exit();
}
/*
 * Settings › Licence & PRO on Free (CES 2.3.0): Free and PRO compared, in the layout of the licence page — a header,
 * a hero with the offer, the facts (guarantee, sites, WordPress.org rating), the five tools side by side and the prices
 * (the pricing component, printed in the footer and moved here; see DashboardModulePpsgen::printOverviewPricing).
 */
$cmp = is_array($this->compare ?? null) ? $this->compare : [];
$rating = $cmp['rating'] ?? [];
$mark = static function ($value) {
  if ($value === true) {
    return '<span class="cesCmpYes" aria-label="' . esc_attr__('Included', 'popup-by-supsystic') . '"></span>';
  }
  if ($value === false) {
    return '<span class="cesCmpNo" aria-label="' . esc_attr__('Not included', 'popup-by-supsystic') . '">—</span>';
  }
  return '<span class="cesCmpText">' . esc_html((string) $value) . '</span>';
};
?>
<div class="cesCmp">
  <header class="cesCmpHead">
    <span class="cesCmpHeadIcon dashicons dashicons-admin-network" aria-hidden="true"></span>
    <div>
      <h2 class="ppsgenModulePageTitle"><?php esc_html_e('Licence & PRO', 'popup-by-supsystic'); ?></h2>
      <p><?php esc_html_e('You are on CES Free', 'popup-by-supsystic'); ?></p>
    </div>
  </header>

  <section class="cesCmpHero">
    <div class="cesCmpHeroBody">
      <span class="cesProChip"><?php esc_html_e('PRO', 'popup-by-supsystic'); ?></span>
      <h3><?php echo esc_html($cmp['title'] ?? ''); ?></h3>
      <p><?php esc_html_e('Popups, forms, CRM, emails and automations: every PRO tool on one licence, on top of everything you already use for free.', 'popup-by-supsystic'); ?></p>
      <div class="cesCmpHeroActs">
        <a class="cesCmpCta" href="<?php echo esc_url($cmp['landingUrl'] ?? ''); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($cmp['cta'] ?? ''); ?></a>
        <a class="cesCmpCtaGhost" href="#ppsgen-overview-pricing"><?php echo esc_html($cmp['lifeLine'] ?? ''); ?></a>
      </div>
    </div>
    <div class="cesCmpCount"><strong><?php echo esc_html($cmp['price'] ?? ''); ?></strong><span><?php esc_html_e('per year · all 5 tools', 'popup-by-supsystic'); ?></span></div>
  </section>

  <div class="cesCmpFacts">
    <div class="cesCmpFact"><span class="cesCmpFactIcon dashicons dashicons-shield" aria-hidden="true"></span><div><small><?php esc_html_e('Risk-free', 'popup-by-supsystic'); ?></small><strong><?php esc_html_e('30-day money-back guarantee', 'popup-by-supsystic'); ?></strong></div></div>
    <div class="cesCmpFact"><span class="cesCmpFactIcon dashicons dashicons-admin-site-alt3" aria-hidden="true"></span><div><small><?php esc_html_e('Trusted', 'popup-by-supsystic'); ?></small><strong><?php esc_html_e('10,000+ sites', 'popup-by-supsystic'); ?></strong></div></div>
    <div class="cesCmpFact"><span class="cesCmpFactIcon dashicons dashicons-star-filled" aria-hidden="true"></span><div>
      <small><?php esc_html_e('WordPress.org', 'popup-by-supsystic'); ?></small>
      <strong><?php echo !empty($rating) ? esc_html(sprintf(_n('%1$s ★ · %2$s review', '%1$s ★ · %2$s reviews', $rating['count'], 'popup-by-supsystic'), number_format_i18n($rating['stars'], 1), number_format_i18n($rating['count']))) : esc_html__('Rated by its users', 'popup-by-supsystic'); ?></strong>
    </div></div>
  </div>

  <section class="cesCmpTable" aria-label="<?php esc_attr_e('Free and PRO compared', 'popup-by-supsystic'); ?>">
    <div class="cesCmpRow cesCmpRowHead">
      <span></span><span><?php esc_html_e('Free', 'popup-by-supsystic'); ?></span><span><span class="cesProChip"><?php esc_html_e('PRO', 'popup-by-supsystic'); ?></span></span>
    </div>
    <?php foreach ($cmp['rows'] ?? [] as $group) { ?>
      <div class="cesCmpGroup"><span class="dashicons dashicons-<?php echo esc_attr($group['icon']); ?>" aria-hidden="true"></span><?php echo esc_html($group['tool']); ?></div>
      <?php foreach ($group['rows'] as $row) { ?>
        <div class="cesCmpRow">
          <span class="cesCmpName"><?php echo esc_html($row[0]); ?></span>
          <span><?php echo $mark($row[1]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $mark ?></span>
          <span><?php echo $mark($row[2]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $mark ?></span>
        </div>
      <?php } ?>
    <?php } ?>
  </section>

  <section class="cesCmpPrices" id="ppsgen-overview-pricing"></section>

  <p class="cesCmpAlready">
    <strong><?php esc_html_e('Already purchased?', 'popup-by-supsystic'); ?></strong>
    <?php esc_html_e('Install and activate the PRO plugin from your Supsystic account. Your licence key is entered on this page once PRO is active.', 'popup-by-supsystic'); ?>
  </p>
</div>
