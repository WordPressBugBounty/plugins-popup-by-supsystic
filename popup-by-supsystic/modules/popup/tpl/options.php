<?php
if (!defined('ABSPATH')) {
  exit();
}
// CES 2.3.0: popups have no spam setting of their own. Their forms are CES forms and use Settings › Forms (the select
// that stood here was saved nowhere useful and the page could not save at all).
$formsUrl = add_query_arg(['page' => 'ppsgen', 'tab' => 'settings_spam'], admin_url('admin.php'));
$perVisit = FramePpsgen::getInstance()->getModule('popup')->getModel()->getPopupsPerVisit();
$analyticsOn = FramePpsgen::getInstance()->getModule('popup')->getModel()->getAnalyticsEvents();
$tabTitle = FramePpsgen::getInstance()->getModule('popup')->getModel()->getTabTitle();
?>
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-admin-settings"></span>
    <?php esc_html_e('Popup defaults', 'popup-by-supsystic'); ?>
  </h2>
  <button class="ppsgenSaveBtn ppsgenPopupOptionsSaveBtn"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Save', 'popup-by-supsystic'); ?></button>
</div>
<div class="ppsgenOptionsWrapper">
  <form class="ppsgenOptionsForm" id="ppsgenPopupOptionsPopup">
    <input type="hidden" name="plugin" value="<?php ppsgen_esc_attr(PPSGEN_PLUGIN_SHORTNAME); ?>">
    <input type="hidden" name="mod" value="popup">
    <input type="hidden" name="action" value="editPopupOptions">
    <div class="ppsgenComponentsList cesCap cesPerVisit">
      <div class="cesCapHead">
        <h3><?php esc_html_e('Popups per visit', 'popup-by-supsystic'); ?></h3>
        <p><?php esc_html_e('Never show a visitor more than this many different popups in one visit. When several want to show at once, the one with the higher Priority (popup › When & where › Frequency) goes first. A visit ends after 30 minutes without a page view.', 'popup-by-supsystic'); ?></p>
      </div>
      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('At most', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('0 = no limit.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOptionInline">
          <input type="number" name="data[popup][popups_per_visit]" min="0" max="20" step="1" value="<?php echo esc_attr((string) $perVisit); ?>" style="width: 80px;">
          <span><?php esc_html_e('popups per visit (0 = no limit)', 'popup-by-supsystic'); ?></span>
        </div>
      </div>
    </div>
    <div class="ppsgenComponentsList cesCap cesAnalytics">
      <div class="cesCapHead">
        <h3><?php esc_html_e('Analytics events', 'popup-by-supsystic'); ?></h3>
        <p><?php esc_html_e('Send ces_popup_view, ces_popup_submit, ces_popup_close and ces_form_submit (with the popup or form id, name and A/B variant) to Google Tag Manager, Google Analytics 4 and the Meta Pixel when they are on your pages. CES loads no tracking script of its own.', 'popup-by-supsystic'); ?></p>
      </div>
      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Send events', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOptionInline">
          <div class="ppsgenSwitchWrapper">
            <div class="ppsgenSwitch">
              <input type="hidden" name="data[popup][analytics_events]" value="0">
              <input type="checkbox" id="ppsgenAnalyticsEvents" name="data[popup][analytics_events]" value="1"<?php checked($analyticsOn); ?>>
              <label for="ppsgenAnalyticsEvents"></label>
            </div>
            <label for="ppsgenAnalyticsEvents"><?php esc_html_e('for popups and forms', 'popup-by-supsystic'); ?></label>
          </div>
        </div>
      </div>
    </div>
    <div class="ppsgenComponentsList cesCap cesCountSales">
      <div class="cesCapHead">
        <h3><?php esc_html_e('Count sales', 'popup-by-supsystic'); ?></h3>
        <p><?php esc_html_e('An order made within 7 days after a click in a popup is added to the sales of that popup (popup › Stats). WooCommerce orders are recorded in Reports › Conversions. A click in a popup sets one cookie for 7 days with the popup number and the time; a consent plugin that uses the WP Consent API is asked first.', 'popup-by-supsystic'); ?></p>
      </div>
      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Count sales', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOptionInline">
          <div class="ppsgenSwitchWrapper">
            <div class="ppsgenSwitch">
              <input type="hidden" name="data[popup][count_sales]" value="0">
              <input type="checkbox" id="ppsgenCountSales" name="data[popup][count_sales]" value="1"<?php checked(CesSalesPpsgen::on()); ?>>
              <label for="ppsgenCountSales"></label>
            </div>
            <label for="ppsgenCountSales"><?php esc_html_e('after a click in a popup', 'popup-by-supsystic'); ?></label>
          </div>
        </div>
      </div>
    </div>
    <div class="ppsgenComponentsList cesCap cesTabTitle">
      <div class="cesCapHead">
        <h3><?php esc_html_e('Come-back tab title', 'popup-by-supsystic'); ?></h3>
        <p><?php esc_html_e('When a visitor switches to another browser tab, your tab title changes to this text and back every second or two, so they find their way back. It stops as soon as they return. A popup can have its own text (popup › Options).', 'popup-by-supsystic'); ?></p>
      </div>
      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('On every page', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOptionInline">
          <div class="ppsgenSwitchWrapper">
            <div class="ppsgenSwitch">
              <input type="hidden" name="data[popup][tab_title_on]" value="0">
              <input type="checkbox" id="ppsgenTabTitleOn" name="data[popup][tab_title_on]" value="1"<?php checked($tabTitle['on']); ?>>
              <label for="ppsgenTabTitleOn"></label>
            </div>
            <label for="ppsgenTabTitleOn"><?php esc_html_e('change the tab title while the visitor is away', 'popup-by-supsystic'); ?></label>
          </div>
        </div>
      </div>
      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Text', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <input type="text" name="data[popup][tab_title_text]" maxlength="80" value="<?php echo esc_attr($tabTitle['text']); ?>" placeholder="<?php esc_attr_e('Come back — your offer is waiting!', 'popup-by-supsystic'); ?>">
        </div>
      </div>
    </div>
  </form>
  <div class="ppsgenComponentsList cesCapMoved">
    <span class="dashicons dashicons-shield" aria-hidden="true"></span>
    <div>
      <h3><?php esc_html_e('Spam protection', 'popup-by-supsystic'); ?></h3>
      <p><?php esc_html_e('The forms in your popups are CES forms: they use the spam protection set in Settings › Spam protection, the same for every form on the site.', 'popup-by-supsystic'); ?></p>
      <a class="ppsgenBtnPrimary" href="<?php echo esc_url($formsUrl); ?>"><?php esc_html_e('Open Settings › Spam protection', 'popup-by-supsystic'); ?></a>
    </div>
  </div>
</div>
