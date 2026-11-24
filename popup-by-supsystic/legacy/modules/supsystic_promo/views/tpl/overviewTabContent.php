<?php
/**
 * Classic Popup Overview: a landing page that moves Classic users to CES (the Customer Engagement System) and offers
 * CES PRO with PopupToCES30. Made like the Contact Form (Classic) Overview: hero, what you get in CES, Classic → CES,
 * the free move, CES Free vs CES Pro with the prices of supsystic.com (cesOffer.php), the coupon, FAQ and a final CTA.
 * State from core/ClassicMoveBanner.php (the same as the move banner): progress, the move page, the offer.
 * With a CES PRO licence: no coupon, no prices, no "Get CES PRO"; the move and what you get stay.
 */
$s = $this->state;
$coupon = $s['coupon'];
$offer = !$s['cesPro'] && !empty($coupon);
$tplUrl = defined('PPSGEN_MODULES_URL') ? PPSGEN_MODULES_URL . 'template/assets/img/' : '';
$img = function ($name) use ($tplUrl) {
  return esc_url($tplUrl . $name . '.webp');
};
$pct = $s['total'] > 0 ? (int) round(100 * $s['moved'] / $s['total']) : 0;
$check = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>';
$arrow = '<svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M3 10a.75.75 0 01.75-.75h10.64l-4.16-3.96a.75.75 0 111.04-1.08l5.5 5.25a.75.75 0 010 1.08l-5.5 5.25a.75.75 0 11-1.04-1.08l4.16-3.96H3.75A.75.75 0 013 10z"/></svg>';
$icons = [
  'fa-wand-magic-sparkles' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M9 9v11"/>',
  'fa-images' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
  'fa-list-check' => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
  'fa-address-book' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c1.2-3.6 4-5 7-5s5.8 1.4 7 5"/>',
  'fa-paper-plane' => '<path d="M21 3L10 14"/><path d="M21 3l-7 18-4-7-7-4 18-7z"/>',
  'fa-chart-line' => '<path d="M4 20V4M4 20h16"/><path d="M7 15l4-4 3 3 5-6"/>',
];
$gets = [
  ['fa-wand-magic-sparkles', __('Drag-and-drop popup builder', PPS_LANG_CODE), __('Any layout on a 12-column grid: titles, texts, images, buttons, icons and forms, each one editable on its own.', PPS_LANG_CODE)],
  ['fa-images', __('120+ popup templates', PPS_LANG_CODE), __('Seasonal sales, lead magnets, games, luxury and announcement bars, every one fully editable.', PPS_LANG_CODE)],
  ['fa-list-check', __('Forms built in', PPS_LANG_CODE), __('Any CES form inside a popup: 10+ field types, conditional logic, spam protection and thank-you messages.', PPS_LANG_CODE)],
  ['fa-address-book', __('CRM and contacts', PPS_LANG_CODE), __('Every subscriber becomes a contact with tags, history and the popup it came from.', PPS_LANG_CODE)],
  ['fa-paper-plane', __('Email campaigns and automations', PPS_LANG_CODE), __('Welcome series, follow-ups and newsletters to the contacts your popups collect.', PPS_LANG_CODE)],
  ['fa-chart-line', __('Analytics', PPS_LANG_CODE), __('Views, unique views, CTR, submits, bounces and time on popup, with UTM sources.', PPS_LANG_CODE)],
];
// Classic → CES: what CES adds (true facts only)
$vs = [
  [__('Popup editor', PPS_LANG_CODE), __('Template-based editor', PPS_LANG_CODE), __('Drag-and-drop builder on a 12-column grid, every element editable', PPS_LANG_CODE)],
  [__('Templates', PPS_LANG_CODE), __('60+ classic templates', PPS_LANG_CODE), __('120+ modern popup templates, plus form and email templates', PPS_LANG_CODE)],
  [__('Forms', PPS_LANG_CODE), __('Subscribe, login and registration forms', PPS_LANG_CODE), __('Full form builder inside the popup, conditional logic included for free', PPS_LANG_CODE)],
  [__('Subscribers', PPS_LANG_CODE), __('Subscriber list and CSV export', PPS_LANG_CODE), __('CRM contacts with tags, history and segments', PPS_LANG_CODE)],
  [__('Follow-up', PPS_LANG_CODE), __('Confirmation email', PPS_LANG_CODE), __('Automations and email campaigns to your contacts', PPS_LANG_CODE)],
  [__('Statistics', PPS_LANG_CODE), __('Views, actions and conversion', PPS_LANG_CODE), __('Views, unique views, CTR, submits, bounces, time and UTM sources', PPS_LANG_CODE)],
  [__('Development', PPS_LANG_CODE), __('Classic plugin: fixes and security updates', PPS_LANG_CODE), __('Where new features arrive', PPS_LANG_CODE)],
];
$faq = [
  [__('Are my popups kept?', PPS_LANG_CODE), __('Yes. Moving makes a CES copy of each popup: design, texts, display rules, subscribers and view totals. Your Classic popup stays untouched and keeps showing until you switch it to its CES copy.', PPS_LANG_CODE)],
  [__('Do I lose my PRO features?', PPS_LANG_CODE), __('No. Classic PRO popups move even into free CES with all their settings. What needs CES PRO there is kept in the popup and marked "Works with CES PRO": it works as soon as CES PRO is active.', PPS_LANG_CODE)],
  [__('Can I go back?', PPS_LANG_CODE), __('Yes, at any time. On the move page, "Back to the Classic popup" switches the Classic popup on again and gives your links, menu items and shortcodes their Classic text back.', PPS_LANG_CODE)],
  [__('Is CES free?', PPS_LANG_CODE), __('Yes. CES is free on WordPress.org with unlimited popups and views, the builder, the templates, forms, contacts and statistics. CES PRO adds more triggers and targeting, more field types, custom JavaScript, mail providers and premium support.', PPS_LANG_CODE)],
  [__('What happens to Classic Popup?', PPS_LANG_CODE), __('It stays a classic plugin: your popups keep working and you can edit them here as before. Fixes and security updates continue; new features arrive in CES.', PPS_LANG_CODE)],
];
?>
<div class="pps-overview<?php echo $offer ? ' has-offer' : ''; ?>">

  <section class="pps-ov-hero">
    <div class="pps-ov-hero-copy">
      <div class="pps-ov-kicker"><span class="pps-ov-kicker-mark">CES</span><span><?php esc_html_e('Classic Popup is now part of CES', PPS_LANG_CODE); ?></span></div>
      <h1><?php esc_html_e('Classic Popup is now CES: the upgrade for your popups', PPS_LANG_CODE); ?></h1>
      <p><?php echo $s['classicPro']
        ? esc_html__('The Customer Engagement System brings a drag-and-drop popup builder, 120+ templates, forms, a CRM and email automation into one plugin. Your Classic PRO popups move in one click, even into free CES.', PPS_LANG_CODE)
        : esc_html__('The Customer Engagement System brings a drag-and-drop popup builder, 120+ templates, forms, a CRM and email automation into one free plugin. Your popups move in one click, for free.', PPS_LANG_CODE); ?></p>
      <div class="pps-ov-actions">
        <?php if ($s['url']) { ?>
          <a class="pps-ov-btn is-main" href="<?php echo esc_url($s['url']); ?>"><?php echo esc_html($s['label']); ?><?php echo $arrow; ?></a>
        <?php } ?>
        <?php if ($offer) { ?>
          <a class="pps-ov-btn is-pro" href="#pps-pricing"><?php
          /* translators: %d: discount in percent */
          echo esc_html(sprintf(__('Get CES PRO −%d%%', PPS_LANG_CODE), (int) $coupon['discount']));
          ?></a>
        <?php } ?>
      </div>
      <?php if ($s['total'] > 0) { ?>
        <div class="pps-ov-progress">
          <span class="pps-ov-bar"><span style="width: <?php echo (int) $pct; ?>%"></span></span>
          <span><?php
          /* translators: 1: moved popups, 2: all popups */
          echo esc_html(sprintf(__('%1$d of %2$d popups moved to CES', PPS_LANG_CODE), $s['moved'], $s['total']));
          ?></span>
        </div>
      <?php } ?>
      <div class="pps-ov-trust">
        <span><?php echo $check; ?><?php esc_html_e('Your popups keep working', PPS_LANG_CODE); ?></span>
        <span><?php echo $check; ?><?php esc_html_e('Move in one click', PPS_LANG_CODE); ?></span>
        <span><?php echo $check; ?><?php esc_html_e('CES is free on WordPress.org', PPS_LANG_CODE); ?></span>
      </div>
    </div>
    <div class="pps-ov-hero-media" aria-hidden="true">
      <img class="pps-ov-shot is-back" src="<?php echo $img('popup-launch-orbit'); ?>" alt="">
      <img class="pps-ov-shot is-mid" src="<?php echo $img('popup-lux-spa-retreat'); ?>" alt="">
      <img class="pps-ov-shot is-front" src="<?php echo $img('popup-black-friday-early-access'); ?>" alt="">
      <span class="pps-ov-float is-contact"><b><i class="fa fa-address-book"></i> <?php esc_html_e('New contact', PPS_LANG_CODE); ?></b><small>anna@example.com</small><span class="pps-ov-tags"><em>classic-popup</em><em>lead</em></span></span>
      <span class="pps-ov-float is-flow"><small><?php esc_html_e('Automation', PPS_LANG_CODE); ?></small><b><i class="fa fa-paper-plane"></i> <?php esc_html_e('Welcome email', PPS_LANG_CODE); ?></b><span class="pps-ov-flow"><i></i><i></i><i></i></span></span>
    </div>
  </section>

  <section class="pps-ov-section" id="pps-get">
    <div class="pps-ov-head">
      <span class="pps-ov-pill"><?php esc_html_e('What you get in CES', PPS_LANG_CODE); ?></span>
      <h2><?php esc_html_e('Everything your popups do now, and a lot more', PPS_LANG_CODE); ?></h2>
      <p><?php esc_html_e('One free plugin for popups, forms, contacts and emails, on one contact base.', PPS_LANG_CODE); ?></p>
    </div>
    <div class="pps-ov-gets">
      <?php foreach ($gets as $g) { ?>
        <article><span class="pps-ov-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $icons[$g[0]]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?></svg></span><h3><?php echo esc_html($g[1]); ?></h3><p><?php echo esc_html($g[2]); ?></p></article>
      <?php } ?>
    </div>
    <div class="pps-ov-gallery" aria-label="<?php esc_attr_e('CES popup templates', PPS_LANG_CODE); ?>">
      <?php foreach (['popup-game-scratch-card', 'popup-new-year-midnight-gala', 'popup-ebook-playbook', 'popup-flash-sale-lightning', 'popup-real-estate-golden-hour', 'popup-game-advent-calendar'] as $shot) { ?>
        <figure><img src="<?php echo $img($shot); ?>" alt="" loading="lazy"></figure>
      <?php } ?>
    </div>
  </section>

  <section class="pps-ov-section" id="pps-vs">
    <div class="pps-ov-head">
      <span class="pps-ov-pill"><?php esc_html_e('Classic Popup → CES', PPS_LANG_CODE); ?></span>
      <h2><?php esc_html_e('What CES adds to your popups', PPS_LANG_CODE); ?></h2>
      <p><?php esc_html_e('Nothing is taken away: you choose when to move each popup.', PPS_LANG_CODE); ?></p>
    </div>
    <div class="pps-ov-vs">
      <div class="pps-ov-vs-row is-head"><span></span><strong><?php esc_html_e('Classic Popup', PPS_LANG_CODE); ?></strong><strong class="is-ces">CES</strong></div>
      <?php foreach ($vs as $row) { ?>
        <div class="pps-ov-vs-row"><span><?php echo esc_html($row[0]); ?></span><em><?php echo esc_html($row[1]); ?></em><em class="is-ces"><?php echo $check; ?><?php echo esc_html($row[2]); ?></em></div>
      <?php } ?>
    </div>
  </section>

  <section class="pps-ov-section pps-ov-free" id="pps-move">
    <div class="pps-ov-head">
      <span class="pps-ov-pill"><?php esc_html_e('Your popups move for free', PPS_LANG_CODE); ?></span>
      <h2><?php esc_html_e('One click, nothing lost, always reversible', PPS_LANG_CODE); ?></h2>
    </div>
    <div class="pps-ov-steps">
      <article><b>1</b><h3><?php esc_html_e('Move', PPS_LANG_CODE); ?></h3><p><?php esc_html_e('Each popup becomes a CES popup made of normal builder elements, with its design, display rules, subscribers and view totals.', PPS_LANG_CODE); ?></p></article>
      <article><b>2</b><h3><?php esc_html_e('Check', PPS_LANG_CODE); ?></h3><p><?php esc_html_e('The CES copy stays off until you switch it: the Classic popup keeps showing as before.', PPS_LANG_CODE); ?></p></article>
      <article><b>3</b><h3><?php esc_html_e('Switch', PPS_LANG_CODE); ?></h3><p><?php esc_html_e('"Use the CES copy on the site" switches links, menu items and shortcodes to it. "Back to the Classic popup" undoes it.', PPS_LANG_CODE); ?></p></article>
      <article><b><i class="fa fa-star"></i></b><h3><?php esc_html_e('PRO popups too', PPS_LANG_CODE); ?></h3><p><?php esc_html_e('Classic PRO popups move even into free CES. What needs CES PRO is kept and marked "Works with CES PRO".', PPS_LANG_CODE); ?></p></article>
    </div>
    <?php if ($s['url']) { ?>
      <div class="pps-ov-cta-row"><a class="pps-ov-btn is-main" href="<?php echo esc_url($s['url']); ?>"><?php echo esc_html($s['label']); ?><?php echo $arrow; ?></a></div>
    <?php } ?>
  </section>

  <?php if ($offer) { ?>
  <section class="pps-ov-wide">
    <?php echo $this->cesOffer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cesOffer.php ?>
  </section>

  <section class="pps-ov-section pps-ov-coupon" id="pps-coupon">
    <div class="pps-ov-coupon-badge">-<?php echo (int) $coupon['discount']; ?>%</div>
    <div class="pps-ov-coupon-copy">
      <h2><?php echo $s['classicPro']
        ? esc_html__('Keep your PRO features in CES for 30% less', PPS_LANG_CODE)
        : esc_html__('CES PRO for 30% less, for Classic Popup users', PPS_LANG_CODE); ?></h2>
      <p><?php echo $s['classicPro']
        ? esc_html__('Your Classic PRO popups move into free CES with every setting. Turn their PRO features on in CES with this code: it works on every CES PRO licence and term.', PPS_LANG_CODE)
        : esc_html__('Moving is free. When you want the PRO triggers, targeting, field types and premium support, use this code at checkout: it works on every CES PRO licence and term.', PPS_LANG_CODE); ?></p>
      <?php echo $this->couponHtml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in ClassicMoveBanner ?>
    </div>
  </section>
  <?php } ?>

  <section class="pps-ov-section pps-ov-faq" id="pps-faq">
    <div class="pps-ov-head">
      <span class="pps-ov-pill"><?php esc_html_e('FAQ', PPS_LANG_CODE); ?></span>
      <h2><?php esc_html_e('Questions about the move', PPS_LANG_CODE); ?></h2>
    </div>
    <?php foreach ($faq as $q) { ?>
      <details class="pps-ov-faq-item"><summary><?php echo esc_html($q[0]); ?></summary><p><?php echo esc_html($q[1]); ?></p></details>
    <?php } ?>
  </section>

  <section class="pps-ov-final">
    <div>
      <h2><?php echo $s['allMoved'] ? esc_html__('Your popups are in CES', PPS_LANG_CODE) : esc_html__('Move your popups to CES today', PPS_LANG_CODE); ?></h2>
      <p><?php esc_html_e('Free, in one click, and you can always go back.', PPS_LANG_CODE); ?></p>
    </div>
    <div class="pps-ov-actions">
      <?php if ($s['url']) { ?>
        <a class="pps-ov-btn is-main" href="<?php echo esc_url($s['url']); ?>"><?php echo esc_html($s['label']); ?><?php echo $arrow; ?></a>
      <?php } ?>
      <?php if ($offer) { ?>
        <a class="pps-ov-btn is-pro" href="#pps-pricing"><?php
        /* translators: %d: discount in percent */
        echo esc_html(sprintf(__('Get CES PRO −%d%%', PPS_LANG_CODE), (int) $coupon['discount']));
        ?></a>
      <?php } ?>
    </div>
  </section>

  <section class="pps-ov-section pps-ov-help">
    <div class="pps-ov-help-links">
      <a href="https://supsystic.com/contact-us/" target="_blank" rel="noopener"><i class="fa fa-life-ring"></i> <?php esc_html_e('Contact support', PPS_LANG_CODE); ?></a>
      <a href="https://supsystic.com/documentation/?utm_source=plugin&amp;utm_medium=classic_overview&amp;utm_campaign=popup" target="_blank" rel="noopener"><i class="fa fa-book"></i> <?php esc_html_e('Documentation', PPS_LANG_CODE); ?></a>
    </div>
    <details class="pps-ov-server">
      <summary><?php esc_html_e('Server settings', PPS_LANG_CODE); ?></summary>
      <div class="pps-ov-server-grid">
        <?php foreach ($this->serverSettings as $title => $element) { ?>
          <div class="<?php echo !empty($element['error']) ? 'is-error' : ''; ?>"><span><?php echo esc_html(trim($title)); ?></span><strong><?php echo esc_html(trim((string) $element['value'])); ?></strong></div>
        <?php } ?>
      </div>
    </details>
  </section>
</div>
