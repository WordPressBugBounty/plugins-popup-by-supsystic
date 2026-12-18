<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$dashboardOptions = &$this->dashboardOptions;
$prefix = 'data[dashboard]';
$component->setNamePrefix($prefix);
?>
<?php
// CES 2.3.0: Settings › Plugin language (the old "General" page; core/I18n.php). Saved only by the Save button
// (modules/dashboard/assets/js/backend.options.js): the page then reloads in the chosen language and says it saved.
// No inline <script> here: the page HTML goes through wp_kses, which would print it as text.
$cesLang = class_exists('CesI18nPpsgen') ? CesI18nPpsgen::setting() : '';
?>
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-translation"></span>
    <?php esc_html_e('Plugin language', 'popup-by-supsystic'); ?>
  </h2>
</div>
<p class="cesListLead"><?php esc_html_e('Default (auto): the admin in your WordPress user language, the site, forms and emails in the site language. Or one language for CES everywhere. The language of WordPress itself does not change.', 'popup-by-supsystic'); ?></p>
<section class="cesStepCard ppsgenLanguageSettings" id="ppsgen-plugin-language">
  <div class="ppsgenLanguageRow">
    <select class="ppsgenLanguageSelect" data-nonce="<?php echo esc_attr(wp_create_nonce('ppsgen_plugin_language')); ?>" aria-label="<?php esc_attr_e('Plugin language', 'popup-by-supsystic'); ?>">
      <option value=""<?php selected($cesLang, ''); ?>><?php esc_html_e('Default (auto)', 'popup-by-supsystic'); ?></option>
      <?php foreach (class_exists('CesI18nPpsgen') ? CesI18nPpsgen::languages() : [] as $cesCode => $cesName) { ?>
        <option value="<?php echo esc_attr($cesCode); ?>" lang="<?php echo esc_attr(str_replace('_', '-', $cesCode)); ?>"<?php selected($cesLang, $cesCode); ?>><?php echo esc_html($cesName); ?></option>
      <?php } ?>
    </select>
    <button type="button" class="ppsgenSaveBtn ppsgenLanguageSave" disabled><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Save', 'popup-by-supsystic'); ?></button>
  </div>
</section>
<div class="ppsgenOptionsWrapper" hidden>
  <form class="ppsgenOptionsForm ppsgenDashboardOptionsForm" id="ppsgenDashboardOptionsForm">
    <input type="hidden" name="plugin" value="<?php ppsgen_esc_attr(PPSGEN_PLUGIN_SHORTNAME); ?>">
    <input type="hidden" name="mod" value="dashboard">
    <input type="hidden" id="action" name="action" value="editdashboardOptions">
    <div class="ppsgenComponentsList"></div>
  </form>
</div>
<?php $component->setNamePrefix(''); ?>
