<?php
if (!defined('ABSPATH')) {
  exit();
}
/**
 * Settings › Brand kit (CES 2.3.0): colours, roundness, font and logo, set once. Popups, forms and emails take it
 * from Design › Theme › "Use my brand kit"; new ones start in it only when "New items" is on.
 */
$component = $this->component;
$kit = is_array($this->brandKit ?? null) ? $this->brandKit : [];
$color = static function ($k, $fallback) use ($kit) {
  $v = (string) ($kit[$k] ?? '');
  return $v !== '' ? $v : $fallback;
};
$colors = [
  'main' => [__('Main', 'popup-by-supsystic'), __('buttons and highlights', 'popup-by-supsystic'), '#4f46e5'],
  'accent' => [__('Accent', 'popup-by-supsystic'), __('links and small details', 'popup-by-supsystic'), '#0ea5e9'],
  'text' => [__('Text', 'popup-by-supsystic'), __('headings and text', 'popup-by-supsystic'), '#1f2937'],
  'bg' => [__('Background', 'popup-by-supsystic'), __('the popup, form or email card', 'popup-by-supsystic'), '#ffffff'],
];
$radius = (string) ($kit['radius'] ?? '');
$component->setNamePrefix('kit');
?>
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle"><span class="dashicons dashicons-art"></span> <?php esc_html_e('Brand kit', 'popup-by-supsystic'); ?></h2>
  <div class="cesCtActions">
    <button type="button" class="ppsgenSaveBtn cesBrandSave"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Save', 'popup-by-supsystic'); ?></button>
  </div>
</div>
<p class="cesListLead"><?php esc_html_e('Your colours, roundness, font and logo, set once. In any popup, form or email open Design › Theme › Use my brand kit.', 'popup-by-supsystic'); ?></p>

<div class="cesBrand">
  <form class="cesBrandForm" id="cesBrandForm">
    <section class="cesStepCard">
      <h3><?php esc_html_e('Colours', 'popup-by-supsystic'); ?></h3>
      <?php foreach ($colors as $k => [$label, $hint, $fallback]) { ?>
        <div class="ppsgenComponentRow cesBrandColor">
          <div class="cesBrandLabel"><b><?php echo esc_html($label); ?></b><small><?php echo esc_html($hint); ?></small></div>
          <div class="cesBrandPick">
            <input type="color" class="cesBrandSwatch" data-k="<?php echo esc_attr($k); ?>" value="<?php echo esc_attr($color($k, $fallback)); ?>" aria-label="<?php echo esc_attr($label); ?>">
            <input type="text" class="cesBrandHex" name="kit[<?php echo esc_attr($k); ?>]" data-k="<?php echo esc_attr($k); ?>" value="<?php echo esc_attr((string) ($kit[$k] ?? '')); ?>" placeholder="<?php echo esc_attr($fallback); ?>" maxlength="7" spellcheck="false">
          </div>
        </div>
      <?php } ?>
      <div class="cesBrandThemeRow">
        <button type="button" class="ppsgenBtnSecondary cesBrandTheme"><span class="dashicons dashicons-admin-appearance"></span><?php esc_html_e('Take from my WordPress theme', 'popup-by-supsystic'); ?></button>
        <span class="cesBrandNote" aria-live="polite"></span>
      </div>
    </section>

    <section class="cesStepCard">
      <h3><?php esc_html_e('Shape and font', 'popup-by-supsystic'); ?></h3>
      <div class="ppsgenComponentRow">
        <div class="cesBrandLabel"><b><?php esc_html_e('Roundness', 'popup-by-supsystic'); ?></b><small><?php esc_html_e('corners of cards, buttons and fields', 'popup-by-supsystic'); ?></small></div>
        <div class="cesBrandRange">
          <input type="range" min="0" max="32" step="1" class="cesBrandRadius" value="<?php echo esc_attr($radius === '' ? '12' : $radius); ?>">
          <input type="hidden" name="kit[radius]" class="cesBrandRadiusValue" value="<?php echo esc_attr($radius); ?>">
          <code class="cesBrandRadiusText"><?php echo $radius === '' ? '—' : esc_html($radius . 'px'); ?></code>
        </div>
      </div>
      <div class="ppsgenComponentRow">
        <div class="cesBrandLabel"><b><?php esc_html_e('Font', 'popup-by-supsystic'); ?></b><small><?php esc_html_e('emails use it when the mail app has it', 'popup-by-supsystic'); ?></small></div>
        <div class="ppsgenComponentOption cesBrandFont">
          <?php $component->fontFamilySelect('[font]', ['selected' => (string) ($kit['font'] ?? '') !== '' ? (string) $kit['font'] : 'Default']); ?>
        </div>
      </div>
    </section>

    <section class="cesStepCard">
      <h3><?php esc_html_e('Logo', 'popup-by-supsystic'); ?></h3>
      <div class="cesBrandLogo">
        <span class="cesBrandLogoBox"><?php if (!empty($kit['logo_url'])) { ?><img src="<?php echo esc_url((string) $kit['logo_url']); ?>" alt=""><?php } else { ?><span class="dashicons dashicons-format-image"></span><?php } ?></span>
        <input type="hidden" name="kit[logo_id]" class="cesBrandLogoId" value="<?php echo esc_attr((string) (int) ($kit['logo_id'] ?? 0)); ?>">
        <button type="button" class="ppsgenBtnSecondary cesBrandLogoPick"><?php esc_html_e('Choose logo', 'popup-by-supsystic'); ?></button>
        <button type="button" class="cesBrandLogoRemove"<?php echo empty($kit['logo_id']) ? ' hidden' : ''; ?>><?php esc_html_e('Remove', 'popup-by-supsystic'); ?></button>
      </div>
    </section>

    <section class="cesStepCard">
      <h3><?php esc_html_e('Email footer', 'popup-by-supsystic'); ?></h3>
      <?php
      // CES 2.3.0: the company line at the bottom of emails ({{company.name}} · {{company.address}}); empty = the site title and the WooCommerce store address
      $storeAddress = class_exists('WooCommerce') ? trim((string) get_option('woocommerce_store_address', '') . ' ' . (string) get_option('woocommerce_store_city', '')) : '';
      ?>
      <div class="ppsgenComponentRow">
        <div class="cesBrandLabel"><b><?php esc_html_e('Company name', 'popup-by-supsystic'); ?></b><small><?php esc_html_e('empty: your site title', 'popup-by-supsystic'); ?></small></div>
        <div class="ppsgenComponentOption"><input type="text" name="kit[company_name]" value="<?php echo esc_attr((string) ($kit['company_name'] ?? '')); ?>" placeholder="<?php echo esc_attr(wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES)); ?>" maxlength="200"></div>
      </div>
      <div class="ppsgenComponentRow">
        <div class="cesBrandLabel"><b><?php esc_html_e('Postal address', 'popup-by-supsystic'); ?></b><small><?php echo $storeAddress !== '' ? esc_html__('empty: your WooCommerce store address', 'popup-by-supsystic') : esc_html__('shown under every email; empty: no address', 'popup-by-supsystic'); ?></small></div>
        <div class="ppsgenComponentOption"><input type="text" name="kit[company_address]" value="<?php echo esc_attr((string) ($kit['company_address'] ?? '')); ?>" placeholder="<?php echo esc_attr($storeAddress !== '' ? $storeAddress : __('Street, city, country', 'popup-by-supsystic')); ?>" maxlength="200"></div>
      </div>
    </section>

    <section class="cesStepCard">
      <h3><?php esc_html_e('New items', 'popup-by-supsystic'); ?></h3>
      <label class="cesBrandNew">
        <input type="checkbox" name="kit[apply_new]" value="1"<?php checked(!empty($kit['apply_new'])); ?>>
        <span><b><?php esc_html_e('New popups, forms and emails start in my brand', 'popup-by-supsystic'); ?></b><small><?php esc_html_e('A template you pick opens in your colours, roundness and font. What you already have does not change.', 'popup-by-supsystic'); ?></small></span>
      </label>
    </section>
  </form>

  <aside class="cesBrandPreview" aria-hidden="true">
    <div class="cesBrandPreviewTitle"><?php esc_html_e('Preview', 'popup-by-supsystic'); ?></div>
    <div class="cesBrandCard">
      <span class="cesBrandCardLogo"><?php if (!empty($kit['logo_url'])) { ?><img src="<?php echo esc_url((string) $kit['logo_url']); ?>" alt=""><?php } ?></span>
      <b class="cesBrandCardHead"><?php esc_html_e('Get 10% off your first order', 'popup-by-supsystic'); ?></b>
      <span class="cesBrandCardText"><?php esc_html_e('Join the list and we will send the code right away.', 'popup-by-supsystic'); ?></span>
      <span class="cesBrandCardField"><?php esc_html_e('Your email', 'popup-by-supsystic'); ?></span>
      <span class="cesBrandCardBtn"><?php esc_html_e('Send me the code', 'popup-by-supsystic'); ?></span>
      <span class="cesBrandCardLink"><?php esc_html_e('No thanks', 'popup-by-supsystic'); ?></span>
    </div>
  </aside>
</div>
<?php $component->setNamePrefix(''); ?>
