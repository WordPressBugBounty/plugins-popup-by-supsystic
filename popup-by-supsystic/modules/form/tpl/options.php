<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$formOptions = $this->formOptions;
$prefix = 'data[form]';
$component->setNamePrefix($prefix);
$cur = !empty($formOptions['bot_protection']) ? (string) $component->value($formOptions['bot_protection'] ?? null) : 'none';
$val = static function ($key) use ($component, $formOptions) {
  return (string) $component->value($formOptions[$key] ?? null);
};
// type => [name, one line, dashicon, keys page, [site key option, secret option]]
$types = [
  'none' => [__('No check', 'popup-by-supsystic'), __('Forms send without a spam check.', 'popup-by-supsystic'), 'dismiss', '', []],
  'honeypot' => [__('Honeypot', 'popup-by-supsystic'), __('A hidden field only bots fill in. Nothing to set up.', 'popup-by-supsystic'), 'hidden', '', []],
  'altcha' => [__('ALTCHA', 'popup-by-supsystic'), __('Works on your own server: no account, no keys, no cookies.', 'popup-by-supsystic'), 'admin-network', '', []],
  'turnstile' => [__('Cloudflare Turnstile', 'popup-by-supsystic'), __('Free and private; most people never see a puzzle.', 'popup-by-supsystic'), 'cloud', 'https://dash.cloudflare.com/?to=/:account/turnstile', ['turnstile_public', 'turnstile_secret']],
  'hcaptcha' => [__('hCaptcha', 'popup-by-supsystic'), __('Private; a box, with a picture puzzle when needed.', 'popup-by-supsystic'), 'shield-alt', 'https://dashboard.hcaptcha.com/sites', ['hcaptcha_public', 'hcaptcha_secret']],
  'recaptcha_v3' => [__('reCAPTCHA v3', 'popup-by-supsystic'), __('Google, invisible: every send gets a score.', 'popup-by-supsystic'), 'chart-line', 'https://www.google.com/recaptcha/admin/create', ['recaptcha_v3_public', 'recaptcha_v3_secret']],
  'google_recaptcha_v2' => [__('reCAPTCHA v2', 'popup-by-supsystic'), __('Google\'s "I\'m not a robot" box.', 'popup-by-supsystic'), 'yes-alt', 'https://www.google.com/recaptcha/admin/create', ['google_recaptchav2_public', 'google_recaptchav2_secret']],
  'google_recaptcha_v2_hidden' => [__('reCAPTCHA v2 invisible', 'popup-by-supsystic'), __('Google, no box: a puzzle only when a send looks odd.', 'popup-by-supsystic'), 'shield', 'https://www.google.com/recaptcha/admin/create', ['google_recaptchav2_hidden_public', 'google_recaptchav2_hidden_secret']],
];
if (!isset($types[$cur])) {
  $cur = 'none';
}
$toggle = $prefix . '[bot_protection]';
// B234: the spam check has its own page, Settings › Spam protection; Form defaults keeps one line that leads there
if (empty($this->spamPage)) { ?>
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-admin-settings"></span>
    <?php esc_html_e('Form defaults', 'popup-by-supsystic'); ?>
  </h2>
</div>
<div class="ppsgenOptionsWrapper">
  <?php // the same card as Popup defaults (cesCapMoved) ?>
  <div class="ppsgenComponentsList cesCapMoved cesSpamMoved">
    <span class="dashicons dashicons-shield" aria-hidden="true"></span>
    <div>
      <h3><?php esc_html_e('Spam protection', 'popup-by-supsystic'); ?></h3>
      <p><?php esc_html_e('Spam protection is now in Settings › Spam protection.', 'popup-by-supsystic'); ?></p>
      <a class="ppsgenBtnPrimary" href="<?php echo esc_url(add_query_arg(['page' => 'ppsgen', 'tab' => 'settings_spam'], admin_url('admin.php'))); ?>"><?php esc_html_e('Open Settings › Spam protection', 'popup-by-supsystic'); ?></a>
    </div>
  </div>
</div>
<?php
  $component->setNamePrefix('');
  return;
}
?>
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-shield"></span>
    <?php esc_html_e('Spam protection', 'popup-by-supsystic'); ?>
  </h2>
  <button class="ppsgenSaveBtn ppsgenFormOptionsSaveBtn"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Save', 'popup-by-supsystic'); ?></button>
</div>
<div class="ppsgenOptionsWrapper">
  <form class="ppsgenOptionsForm ppsgenFormOptionsForm" id="ppsgenFormOptionsForm">
    <input type="hidden" name="plugin" value="<?php ppsgen_esc_attr(PPSGEN_PLUGIN_SHORTNAME); ?>">
    <input type="hidden" name="mod" value="form">
    <input type="hidden" id="action" name="action" value="editFormOptions">
    <div class="ppsgenComponentsList cesCap">
      <div class="cesCapHead">
        <p><?php esc_html_e('One check for every form on the site, the forms inside popups too. It works where a form has the Captcha field (Forms › Fields › Special Field › Captcha).', 'popup-by-supsystic'); ?></p>
      </div>
      <div class="ppsgenComponentRow cesCapPick">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Select bot protection type', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->select('[bot_protection]', [
            'options' => array_map(static function ($t) {
              return $t[0];
            }, $types),
            'class' => 'data-option-toggle-trigger cesCapSelect',
            'selected' => $cur,
          ]); ?>
          <div class="cesCapTiles" role="radiogroup" aria-label="<?php esc_attr_e('Spam protection', 'popup-by-supsystic'); ?>">
            <?php foreach ($types as $key => $t) { ?>
              <button type="button" class="cesCapTile<?php echo $key === $cur ? ' cesOn' : ''; ?>" role="radio" aria-checked="<?php echo $key === $cur ? 'true' : 'false'; ?>" data-v="<?php echo esc_attr($key); ?>">
                <span class="dashicons dashicons-<?php echo esc_attr($t[2]); ?>" aria-hidden="true"></span>
                <b><?php echo esc_html($t[0]); ?></b>
                <small><?php echo esc_html($t[1]); ?></small>
              </button>
            <?php } ?>
          </div>
        </div>
      </div>

      <?php foreach ($types as $key => $t) {
        if (empty($t[4])) {
          continue;
        } ?>
        <div class="ppsgenComponentRow cesCapKeys" data-toggle-name="<?php echo esc_attr($toggle); ?>" data-toggle-val="<?php echo esc_attr($key); ?>" data-cap="<?php echo esc_attr($key); ?>">
          <div class="ppsgenComponentLabel" data-notice-label="<?php echo esc_attr(sprintf(__('%s keys', 'popup-by-supsystic'), $t[0])); ?>"></div>
          <div class="ppsgenComponentOption">
            <label class="cesCapKey"><span><?php esc_html_e('Site key', 'popup-by-supsystic'); ?></span><?php $component->text('[' . $t[4][0] . ']', ['value' => $val($t[4][0]), 'attrs' => 'autocomplete="off" spellcheck="false" data-cap-key="site"']); ?></label>
            <label class="cesCapKey"><span><?php esc_html_e('Secret key', 'popup-by-supsystic'); ?></span><?php $component->text('[' . $t[4][1] . ']', ['value' => $val($t[4][1]), 'attrs' => 'autocomplete="off" spellcheck="false" data-cap-key="secret"']); ?></label>
            <?php if ($key === 'recaptcha_v3') { ?>
              <label class="cesCapKey cesCapScore"><span><?php esc_html_e('Lowest score that may send (0.1 – 0.9)', 'popup-by-supsystic'); ?></span><?php $component->number('[recaptcha_v3_score]', ['value' => $val('recaptcha_v3_score') !== '' ? $val('recaptcha_v3_score') : '0.5', 'attrs' => 'min="0.1" max="0.9" step="0.1" data-cap-key="score"']); ?></label>
            <?php } ?>
            <a class="cesCapGet" href="<?php echo esc_url($t[3]); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get keys', 'popup-by-supsystic'); ?> <span aria-hidden="true">↗</span></a>
          </div>
        </div>
      <?php } ?>

      <div class="ppsgenComponentRow cesCapAltcha" data-toggle-name="<?php echo esc_attr($toggle); ?>" data-toggle-val="altcha">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('ALTCHA', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <p class="cesCapNote"><?php esc_html_e('Nothing to set up. When someone sends a form, their browser solves a small task in the background (a second or less); bots that send in bulk pay for every send. No third party, no cookies, no keys.', 'popup-by-supsystic'); ?></p>
        </div>
      </div>

      <?php $cesNoCap = count($this->getFrame()->getModule('form')->getModel()->formsWithoutCaptcha()); ?>
      <div class="ppsgenComponentRow cesCapAll" data-toggle-name="<?php echo esc_attr($toggle); ?>" data-toggle-val="honeypot, altcha, turnstile, hcaptcha, recaptcha_v3, google_recaptcha_v2, google_recaptcha_v2_hidden">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Captcha field', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <p class="cesCapAllCount" data-n="<?php echo (int) $cesNoCap; ?>"><?php echo $cesNoCap ? esc_html(sprintf(_n('%d form has no Captcha field: the check does not run there.', '%d forms have no Captcha field: the check does not run there.', $cesNoCap, 'popup-by-supsystic'), $cesNoCap)) : esc_html__('Every form has the Captcha field.', 'popup-by-supsystic'); ?></p>
          <?php if ($cesNoCap) { ?>
            <button type="button" class="cesCapAllBtn" data-confirm="<?php echo esc_attr(sprintf(_n('Add the Captcha field to %d form, right before its Submit button? Nothing else in the form changes.', 'Add the Captcha field to %d forms, right before their Submit button? Nothing else in the forms changes.', $cesNoCap, 'popup-by-supsystic'), $cesNoCap)); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e('Add the Captcha field to all forms', 'popup-by-supsystic'); ?></button>
          <?php } ?>
        </div>
      </div>

      <div class="ppsgenComponentRow cesCapTest" data-toggle-name="<?php echo esc_attr($toggle); ?>" data-toggle-val="altcha, turnstile, hcaptcha, recaptcha_v3, google_recaptcha_v2, google_recaptcha_v2_hidden">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Try it', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <div class="cesCapTestBox" aria-live="polite"></div>
          <button type="button" class="ppsgenBtnPrimary cesCapTestBtn"><span class="dashicons dashicons-controls-play" aria-hidden="true"></span><?php esc_html_e('Test', 'popup-by-supsystic'); ?></button>
          <p class="cesCapTestOut" role="status"></p>
          <p class="cesCapNote"><?php esc_html_e('Uses the keys above, saved or not: it shows the check here and asks the provider whether the answer is right.', 'popup-by-supsystic'); ?></p>
        </div>
      </div>
    </div>
    <button class="ppsgenSaveBtn ppsgenFormOptionsSaveBtn"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Save', 'popup-by-supsystic'); ?></button>
  </form>
</div>
