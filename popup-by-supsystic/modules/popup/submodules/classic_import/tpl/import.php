<?php
if (!defined('ABSPATH')) {
  exit();
}
$scan = $this->scan;
$popups = $scan['popups'];
$total = count($popups);
$movedCount = count(array_filter($popups, static function ($p) {
  return !empty($p['cesId']);
}));
$subscribers = array_sum(array_map(static function ($p) {
  return (int) $p['subscribers'];
}, $popups));
?>
<div class="ppsgen-cfi ppsgen-cpi" data-ppsgen-cpi>

  <section class="ppsgen-cfi-hero">
    <div class="ppsgen-cfi-hero-text">
      <p class="ppsgen-cfi-eyebrow">
        <span><?php esc_html_e('Classic Popup by Supsystic', 'popup-by-supsystic'); ?></span>
        <span class="ppsgen-cfi-eyebrow-arrow" aria-hidden="true">→</span>
        <span><?php esc_html_e('Customer Engagement System', 'popup-by-supsystic'); ?></span>
      </p>
      <h1><?php esc_html_e('Move your popups from Classic Popup', 'popup-by-supsystic'); ?></h1>
      <p class="ppsgen-cfi-lead"><?php esc_html_e('Each Classic popup becomes a CES popup made of normal builder elements: texts, buttons, images, forms, videos, with its colours, fonts and backgrounds. Its trigger, pages, devices and frequency come along, and subscribers become contacts. The Classic popups stay exactly as they are and keep showing until you switch.', 'popup-by-supsystic'); ?></p>
      <ul class="ppsgen-cfi-chips">
        <li><b><?php echo esc_html((string) $total); ?></b> <?php echo esc_html(_n('popup found', 'popups found', $total, 'popup-by-supsystic')); ?></li>
        <li><b><?php echo esc_html((string) $subscribers); ?></b> <?php echo esc_html(_n('subscriber', 'subscribers', $subscribers, 'popup-by-supsystic')); ?></li>
        <li><b data-ppsgen-cpi-count="moved"><?php echo esc_html((string) $movedCount); ?></b> <?php esc_html_e('already in CES', 'popup-by-supsystic'); ?></li>
      </ul>
    </div>
    <div class="ppsgen-cfi-hero-art" aria-hidden="true">
      <div class="ppsgen-cfi-art-card ppsgen-cfi-art-old">
        <i></i><i></i><i class="short"></i><b></b>
      </div>
      <div class="ppsgen-cfi-art-arrow"><span></span></div>
      <div class="ppsgen-cfi-art-card ppsgen-cfi-art-new">
        <i></i><i></i><i class="short"></i><b></b>
        <em class="ppsgen-cfi-art-tag"><?php esc_html_e('popup', 'popup-by-supsystic'); ?></em>
      </div>
    </div>
  </section>

  <div class="ppsgen-cfi-grid">
    <div class="ppsgen-cfi-main">

      <section class="ppsgen-cfi-card">
        <header class="ppsgen-cfi-card-head">
          <div>
            <h2><?php esc_html_e('Your Classic popups', 'popup-by-supsystic'); ?></h2>
            <p><?php esc_html_e('Pick the popups to move, or move them all. A popup that is already in CES is never copied twice.', 'popup-by-supsystic'); ?></p>
          </div>
          <label class="ppsgen-cfi-check ppsgen-cfi-selectall">
            <input type="checkbox" data-ppsgen-cpi-selectall checked>
            <span><?php esc_html_e('Select all', 'popup-by-supsystic'); ?></span>
          </label>
        </header>
        <div class="ppsgen-cfi-list" data-ppsgen-cpi-list role="list">
          <p class="ppsgen-cfi-loading"><?php esc_html_e('Loading your popups…', 'popup-by-supsystic'); ?></p>
        </div>
        <footer class="ppsgen-cfi-actions">
          <button type="button" class="ppsgen-cfi-btn ppsgen-cfi-btn-primary" data-ppsgen-cpi-move="all">
            <span class="ppsgen-cfi-spinner" aria-hidden="true"></span>
            <span data-ppsgen-cpi-label><?php esc_html_e('Move all popups', 'popup-by-supsystic'); ?></span>
          </button>
          <button type="button" class="ppsgen-cfi-btn" data-ppsgen-cpi-move="selected">
            <span data-ppsgen-cpi-label><?php esc_html_e('Move selected', 'popup-by-supsystic'); ?></span>
          </button>
          <span class="ppsgen-cfi-status" data-ppsgen-cpi-status role="status" aria-live="polite"></span>
        </footer>
      </section>

      <section class="ppsgen-cfi-card ppsgen-cfi-results" data-ppsgen-cpi-results hidden>
        <header class="ppsgen-cfi-card-head">
          <div>
            <h2 data-ppsgen-cpi-results-title></h2>
            <p data-ppsgen-cpi-results-lead></p>
          </div>
        </header>
        <div data-ppsgen-cpi-results-list></div>
      </section>

    </div>

    <aside class="ppsgen-cfi-side">
      <section class="ppsgen-cfi-card ppsgen-cfi-options">
        <h2><?php esc_html_e('What to move', 'popup-by-supsystic'); ?></h2>
        <label class="ppsgen-cfi-switch">
          <input type="checkbox" data-ppsgen-cpi-opt="subscribers" checked>
          <span class="ppsgen-cfi-switch-ui" aria-hidden="true"></span>
          <span class="ppsgen-cfi-switch-text">
            <b><?php esc_html_e('Add subscribers to Contacts', 'popup-by-supsystic'); ?></b>
            <small><?php esc_html_e('Tagged "classic-popup". Added quietly: no email is sent and no automation starts.', 'popup-by-supsystic'); ?></small>
          </span>
        </label>
        <label class="ppsgen-cfi-switch">
          <input type="checkbox" data-ppsgen-cpi-opt="again">
          <span class="ppsgen-cfi-switch-ui" aria-hidden="true"></span>
          <span class="ppsgen-cfi-switch-text">
            <b><?php esc_html_e('Move again', 'popup-by-supsystic'); ?></b>
            <small><?php esc_html_e('Makes a new CES copy of popups that were already moved (their current copies are deleted).', 'popup-by-supsystic'); ?></small>
          </span>
        </label>
      </section>

      <section class="ppsgen-cfi-card ppsgen-cfi-why">
        <h2><?php esc_html_e('What you get in CES', 'popup-by-supsystic'); ?></h2>
        <ul>
          <li><span class="dashicons dashicons-edit" aria-hidden="true"></span><?php esc_html_e('Every text, button and image editable in the builder', 'popup-by-supsystic'); ?></li>
          <li><span class="dashicons dashicons-groups" aria-hidden="true"></span><?php esc_html_e('Subscribers in one contact list with tags', 'popup-by-supsystic'); ?></li>
          <li><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><?php esc_html_e('Follow-up emails and automations', 'popup-by-supsystic'); ?></li>
          <li><span class="dashicons dashicons-format-gallery" aria-hidden="true"></span><?php esc_html_e('100+ ready popup and form templates', 'popup-by-supsystic'); ?></li>
        </ul>
      </section>

      <section class="ppsgen-cfi-card ppsgen-cfi-safe">
        <h2><?php esc_html_e('Safe to try', 'popup-by-supsystic'); ?></h2>
        <p><?php esc_html_e('Your Classic popups and subscribers are only read. Each CES copy stays off until you choose "Use the CES copy on the site", and you can switch back to the Classic popup at any time.', 'popup-by-supsystic'); ?></p>
        <p><a href="<?php echo esc_url($this->popupsUrl); ?>"><?php esc_html_e('Go to CES popups', 'popup-by-supsystic'); ?></a></p>
      </section>
    </aside>
  </div>
</div>
