<?php
if (!defined('ABSPATH')) {
  exit();
}
$scan = $this->scan;
$forms = $scan['forms'];
$total = count($forms);
$movedCount = count(array_filter($forms, static function ($f) {
  return !empty($f['cesId']);
}));
$submissions = array_sum(array_map(static function ($f) {
  return (int) $f['submissions'];
}, $forms));
$limit = $scan['limit'];
?>
<div class="ppsgenTableListTopButtons ppsgen-cfi-top">
  <div class="ppsgenTableListTopButtonsLeft">
    <?php /* A new form without moving anything first (the empty form list opens this page while Contact Form has forms) */ ?>
    <a class="ppsgenTableListBtn ppsgenTableListAddObj" href="<?php echo esc_url($this->templatesUrl); ?>"><span class="dashicons dashicons-plus-alt"></span> <?php esc_html_e('Add new form', 'popup-by-supsystic'); ?></a>
  </div>
</div>
<div class="ppsgen-cfi" data-ppsgen-cfi>

  <section class="ppsgen-cfi-hero">
    <div class="ppsgen-cfi-hero-text">
      <p class="ppsgen-cfi-eyebrow">
        <span><?php esc_html_e('Contact Form by Supsystic', 'popup-by-supsystic'); ?></span>
        <span class="ppsgen-cfi-eyebrow-arrow" aria-hidden="true">→</span>
        <span><?php esc_html_e('Customer Engagement System', 'popup-by-supsystic'); ?></span>
      </p>
      <h1><?php echo $this->fromCf ? esc_html__('Welcome! Your forms are one click away', 'popup-by-supsystic') : esc_html__('Move your forms from Contact Form', 'popup-by-supsystic'); ?></h1>
      <p class="ppsgen-cfi-lead"><?php esc_html_e('Fields, settings, emails, conditional logic and submissions move into CES forms, and you pick their look from the CES templates. Senders become contacts you can tag and follow up. Contact Form and its data stay exactly as they are.', 'popup-by-supsystic'); ?></p>
      <ul class="ppsgen-cfi-chips">
        <li><b data-ppsgen-cfi-count="forms"><?php echo esc_html((string) $total); ?></b> <?php echo esc_html(_n('form found', 'forms found', $total, 'popup-by-supsystic')); ?></li>
        <li><b><?php echo esc_html((string) $submissions); ?></b> <?php echo esc_html(_n('submission', 'submissions', $submissions, 'popup-by-supsystic')); ?></li>
        <li><b data-ppsgen-cfi-count="moved"><?php echo esc_html((string) $movedCount); ?></b> <?php esc_html_e('already in CES', 'popup-by-supsystic'); ?></li>
        <li class="ppsgen-cfi-chip-state"><?php echo $scan['sourceActive'] ? esc_html__('Contact Form is active', 'popup-by-supsystic') : esc_html__('Contact Form is off: the move works anyway', 'popup-by-supsystic'); ?></li>
      </ul>
    </div>
    <div class="ppsgen-cfi-hero-art" aria-hidden="true">
      <div class="ppsgen-cfi-art-card ppsgen-cfi-art-old">
        <i></i><i></i><i class="short"></i><b></b>
      </div>
      <div class="ppsgen-cfi-art-arrow"><span></span></div>
      <div class="ppsgen-cfi-art-card ppsgen-cfi-art-new">
        <i></i><i></i><i class="short"></i><b></b>
        <em class="ppsgen-cfi-art-tag"><?php esc_html_e('contact', 'popup-by-supsystic'); ?></em>
      </div>
    </div>
  </section>

  <div class="ppsgen-cfi-grid">
    <div class="ppsgen-cfi-main">

      <section class="ppsgen-cfi-card" data-ppsgen-cfi-forms-card>
        <header class="ppsgen-cfi-card-head">
          <div>
            <h2><?php esc_html_e('Your Contact Form forms', 'popup-by-supsystic'); ?></h2>
            <p><?php esc_html_e('Pick the forms to move, or move them all. A form that is already in CES is never copied twice.', 'popup-by-supsystic'); ?></p>
          </div>
          <label class="ppsgen-cfi-check ppsgen-cfi-selectall">
            <input type="checkbox" data-ppsgen-cfi-selectall checked>
            <span><?php esc_html_e('Select all', 'popup-by-supsystic'); ?></span>
          </label>
        </header>
        <div class="ppsgen-cfi-list" data-ppsgen-cfi-list role="list">
          <p class="ppsgen-cfi-loading"><?php esc_html_e('Loading your forms…', 'popup-by-supsystic'); ?></p>
        </div>
        <div class="ppsgen-cfi-notes" data-ppsgen-cfi-notes></div>
        <footer class="ppsgen-cfi-actions">
          <button type="button" class="ppsgen-cfi-btn ppsgen-cfi-btn-primary" data-ppsgen-cfi-move="all">
            <span class="ppsgen-cfi-spinner" aria-hidden="true"></span>
            <span data-ppsgen-cfi-label><?php esc_html_e('Move all forms', 'popup-by-supsystic'); ?></span>
          </button>
          <button type="button" class="ppsgen-cfi-btn" data-ppsgen-cfi-move="selected">
            <span data-ppsgen-cfi-label><?php esc_html_e('Move selected', 'popup-by-supsystic'); ?></span>
          </button>
          <span class="ppsgen-cfi-status" data-ppsgen-cfi-status role="status" aria-live="polite"></span>
        </footer>
      </section>

      <section class="ppsgen-cfi-card ppsgen-cfi-results" data-ppsgen-cfi-results hidden>
        <header class="ppsgen-cfi-card-head">
          <div>
            <h2 data-ppsgen-cfi-results-title></h2>
            <p data-ppsgen-cfi-results-lead></p>
          </div>
        </header>
        <div data-ppsgen-cfi-results-list></div>
      </section>

      <section class="ppsgen-cfi-card" data-ppsgen-cfi-shortcodes>
        <header class="ppsgen-cfi-card-head">
          <div>
            <h2><?php esc_html_e('Shortcodes on your pages', 'popup-by-supsystic'); ?></h2>
            <p>
              <?php esc_html_e('Pages show a Contact Form form with', 'popup-by-supsystic'); ?> <code>[supsystic-form id=…]</code>.
              <?php esc_html_e('After the move, swap it for', 'popup-by-supsystic'); ?> <code>[supsystic-ces-form id=…]</code>
              <?php esc_html_e('here. Check the list first: you can undo it at any time.', 'popup-by-supsystic'); ?>
            </p>
          </div>
        </header>
        <div data-ppsgen-cfi-sc-list></div>
        <footer class="ppsgen-cfi-actions">
          <button type="button" class="ppsgen-cfi-btn ppsgen-cfi-btn-accent" data-ppsgen-cfi-sc="replace" hidden>
            <span class="ppsgen-cfi-spinner" aria-hidden="true"></span>
            <span data-ppsgen-cfi-label></span>
          </button>
          <button type="button" class="ppsgen-cfi-btn" data-ppsgen-cfi-sc="undo" hidden>
            <span data-ppsgen-cfi-label><?php esc_html_e('Undo the replacement', 'popup-by-supsystic'); ?></span>
          </button>
          <span class="ppsgen-cfi-status" data-ppsgen-cfi-sc-status role="status" aria-live="polite"></span>
        </footer>
      </section>

    </div>

    <aside class="ppsgen-cfi-side">
      <section class="ppsgen-cfi-card ppsgen-cfi-options">
        <h2><?php esc_html_e('What to move', 'popup-by-supsystic'); ?></h2>
        <label class="ppsgen-cfi-switch">
          <input type="checkbox" data-ppsgen-cfi-opt="submissions" checked>
          <span class="ppsgen-cfi-switch-ui" aria-hidden="true"></span>
          <span class="ppsgen-cfi-switch-text">
            <b><?php esc_html_e('Move submissions', 'popup-by-supsystic'); ?></b>
            <small><?php esc_html_e('With their dates and IP addresses. Run the move again later to bring new ones.', 'popup-by-supsystic'); ?></small>
          </span>
        </label>
        <label class="ppsgen-cfi-switch" data-ppsgen-cfi-contacts-row>
          <input type="checkbox" data-ppsgen-cfi-opt="contacts" checked>
          <span class="ppsgen-cfi-switch-ui" aria-hidden="true"></span>
          <span class="ppsgen-cfi-switch-text">
            <b><?php esc_html_e('Add senders to Contacts', 'popup-by-supsystic'); ?></b>
            <small><?php esc_html_e('Tagged "contact-form". Added quietly: no email is sent and no automation starts.', 'popup-by-supsystic'); ?></small>
          </span>
        </label>
        <?php if (!empty($limit['applies'])) { ?>
          <p class="ppsgen-cfi-hint"><?php echo esc_html(sprintf(__('CES Free adds up to %1$d contacts in bulk moves (you have %2$d now). Submissions always move.', 'popup-by-supsystic'), (int) $limit['limit'], (int) $limit['total'])); ?></p>
        <?php } ?>
      </section>

      <section class="ppsgen-cfi-card ppsgen-cfi-why">
        <h2><?php esc_html_e('What you get in CES', 'popup-by-supsystic'); ?></h2>
        <ul>
          <li><span class="dashicons dashicons-groups" aria-hidden="true"></span><?php esc_html_e('Every sender in one contact list with tags', 'popup-by-supsystic'); ?></li>
          <li><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><?php esc_html_e('Follow-up emails and automations', 'popup-by-supsystic'); ?></li>
          <li><span class="dashicons dashicons-format-gallery" aria-hidden="true"></span><?php esc_html_e('Show the same form in a popup', 'popup-by-supsystic'); ?></li>
          <li><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span><?php esc_html_e('Views, submissions and conversion per form', 'popup-by-supsystic'); ?></li>
        </ul>
      </section>

      <section class="ppsgen-cfi-card ppsgen-cfi-safe">
        <h2><?php esc_html_e('Safe to try', 'popup-by-supsystic'); ?></h2>
        <p><?php esc_html_e('Your Contact Form forms and submissions are only read, never changed or deleted. Its shortcodes keep working until you replace them, and the replacement can be undone.', 'popup-by-supsystic'); ?></p>
        <p><a href="<?php echo esc_url($this->formsUrl); ?>"><?php esc_html_e('Go to CES forms', 'popup-by-supsystic'); ?></a> · <a href="<?php echo esc_url($this->templatesUrl); ?>"><?php esc_html_e('Start a new form from a template', 'popup-by-supsystic'); ?></a></p>
      </section>
    </aside>
  </div>
</div>
