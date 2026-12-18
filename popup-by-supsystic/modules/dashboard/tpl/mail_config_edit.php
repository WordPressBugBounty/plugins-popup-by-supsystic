<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$mailConfig = is_array($this->mailConfig ?? null) ? $this->mailConfig : [];
$settings = is_array($mailConfig['settings'] ?? null) ? $mailConfig['settings'] : [];
$configId = (int) ($mailConfig['id'] ?? 0);
$contactTagOptions = is_array($this->contactTagOptions ?? null) ? $this->contactTagOptions : [];
// PRO provider connections keep working (and can be reconnected) after the license expires
$licenseState = (string) $this->getFrame()->useModule('license', '', 'model', 'LState');
$licenseActive = in_array($licenseState, ['active', 'grace', 'expired'], true);
$prefix = 'data[mail_config]';
$providerFieldsContext = [
  'mail_config' => $mailConfig,
  'settings' => $settings,
  'prefix' => $prefix,
  'component' => $component,
];
$microsoft365FieldsHtml = (string) $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('dashboard.mail_config.provider_fields_html', '', 'microsoft_365', $providerFieldsContext);
$googleWorkspaceFieldsHtml = (string) $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('dashboard.mail_config.provider_fields_html', '', 'google_workspace', $providerFieldsContext);
$zohoMailFieldsHtml = (string) $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('dashboard.mail_config.provider_fields_html', '', 'zoho_mail', $providerFieldsContext);
$fastmailFieldsHtml = (string) $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('dashboard.mail_config.provider_fields_html', '', 'fastmail', $providerFieldsContext);
$sendgridFieldsHtml = (string) $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('dashboard.mail_config.provider_fields_html', '', 'sendgrid', $providerFieldsContext);
$mailgunFieldsHtml = (string) $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('dashboard.mail_config.provider_fields_html', '', 'mailgun', $providerFieldsContext);
$brevoFieldsHtml = (string) $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('dashboard.mail_config.provider_fields_html', '', 'brevo', $providerFieldsContext);
$postmarkFieldsHtml = (string) $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('dashboard.mail_config.provider_fields_html', '', 'postmark', $providerFieldsContext);
$smtp2goFieldsHtml = (string) $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('dashboard.mail_config.provider_fields_html', '', 'smtp2go', $providerFieldsContext);
$resendFieldsHtml = (string) $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('dashboard.mail_config.provider_fields_html', '', 'resend', $providerFieldsContext);
$amazonSesFieldsHtml = (string) $this->getFrame()->core('eventDispatcher')->applyFiltersOnce('dashboard.mail_config.provider_fields_html', '', 'amazon_ses', $providerFieldsContext);
$component->setNamePrefix($prefix);
?>
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-email-alt2"></span>
    <?php echo $configId > 0 ? esc_html__('Edit Mail Config', 'popup-by-supsystic') : esc_html__('Create Mail Config', 'popup-by-supsystic'); ?>
  </h2>
  <div class="ppsgenDashboardMailConfigHeaderActions">
    <button class="ppsgenSaveBtn ppsgenDashboardMailConfigSaveBtn"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Save', 'popup-by-supsystic'); ?></button>
  </div>
</div>
<div class="ppsgenOptionsWrapper">
  <form class="ppsgenOptionsForm" id="ppsgenDashboardMailConfigForm">
    <input type="hidden" name="plugin" value="<?php ppsgen_esc_attr(PPSGEN_PLUGIN_SHORTNAME); ?>">
    <input type="hidden" name="mod" value="dashboard">
    <input type="hidden" name="action" value="saveMailConfig">
    <?php if ($configId > 0) { ?>
      <input type="hidden" name="config_id" value="<?php echo esc_attr($configId); ?>">
    <?php } ?>
    <div class="ppsgenComponentsList">
      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Config Name', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->text('[name]', ['value' => $component->value($mailConfig['name'] ?? null), 'attrs' => '']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Use as Default Config', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->checkboxToggle('[is_default]', ['checked' => $component->value(!empty($mailConfig['is_default']) ? '1' : '0', '0'), 'class' => '']); ?>
        </div>
      </div>
      <?php
      // CES 2.3.0: one Provider list (this website / mailboxes / sending services) over the stored provider_type,
      // mail_method and SMTP preset: picking an item only sets those (backend.mail_config_edit.js); the SMTP / IMAP
      // settings and engine are unchanged
      $cesMailProviders = $this->getModel()->getMailConfigProviderOptions();
      $cesMailServices = array_intersect_key($cesMailProviders, array_flip(['sendgrid', 'mailgun', 'brevo', 'postmark', 'smtp2go', 'resend', 'amazon_ses']));
      $cesMailApi = [
        'gmail' => ['provider' => 'google_workspace', 'label' => __('Sign in with Google', 'popup-by-supsystic')],
        'microsoft' => ['provider' => 'microsoft_365', 'label' => __('Sign in with Microsoft', 'popup-by-supsystic')],
        'zoho' => ['provider' => 'zoho_mail', 'label' => __('Zoho API', 'popup-by-supsystic')],
        'fastmail' => ['provider' => 'fastmail', 'label' => __('Fastmail API', 'popup-by-supsystic')],
      ];
      foreach ($cesMailApi as $cesK => $cesApi) {
        if (!isset($cesMailProviders[$cesApi['provider']])) {
          unset($cesMailApi[$cesK]);
          continue;
        }
        $cesMailApi[$cesK]['pro'] = strpos((string) $cesMailProviders[$cesApi['provider']], '(PRO)') !== false;
      }
      ?>
      <div class="ppsgenComponentRow cesMailPickRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Provider', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Where your emails go out from. For a mailbox we fill in the server details.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <select class="cesMailPick" aria-label="<?php esc_attr_e('Provider', 'popup-by-supsystic'); ?>" data-api="<?php echo esc_attr(wp_json_encode($cesMailApi)); ?>">
            <optgroup label="<?php esc_attr_e('This website', 'popup-by-supsystic'); ?>">
              <option value="web"><?php esc_html_e('This website (PHP mail, send only)', 'popup-by-supsystic'); ?></option>
            </optgroup>
            <optgroup label="<?php esc_attr_e('Mailboxes (send + read replies)', 'popup-by-supsystic'); ?>">
              <option value="gmail"><?php esc_html_e('Gmail / Google Workspace', 'popup-by-supsystic'); ?></option>
              <option value="microsoft"><?php esc_html_e('Microsoft: Outlook.com, Hotmail, Microsoft 365', 'popup-by-supsystic'); ?></option>
              <option value="zoho"><?php esc_html_e('Zoho Mail', 'popup-by-supsystic'); ?></option>
              <option value="yahoo"><?php esc_html_e('Yahoo Mail', 'popup-by-supsystic'); ?></option>
              <option value="fastmail"><?php esc_html_e('Fastmail', 'popup-by-supsystic'); ?></option>
              <option value="host"><?php esc_html_e('My web host\'s mailbox', 'popup-by-supsystic'); ?></option>
              <option value="other"><?php esc_html_e('Other SMTP / IMAP server', 'popup-by-supsystic'); ?></option>
            </optgroup>
            <?php if ($cesMailServices) { ?>
              <optgroup label="<?php esc_attr_e('Sending services', 'popup-by-supsystic'); ?>">
                <?php foreach ($cesMailServices as $cesKey => $cesLabel) { ?>
                  <option value="<?php echo esc_attr($cesKey); ?>"><?php echo esc_html($cesLabel); ?></option>
                <?php } ?>
              </optgroup>
            <?php } ?>
          </select>
          <div class="cesMailHow" role="group" aria-label="<?php esc_attr_e('How to connect', 'popup-by-supsystic'); ?>" hidden>
            <span class="cesMailHowLabel"><?php esc_html_e('How to connect', 'popup-by-supsystic'); ?></span>
            <button type="button" class="cesMailHowBtn" data-how="app" aria-pressed="true"><?php esc_html_e('App password (SMTP / IMAP)', 'popup-by-supsystic'); ?></button>
            <button type="button" class="cesMailHowBtn" data-how="api" aria-pressed="false"><span class="cesMailHowApi"></span></button>
          </div>
          <div class="cesMailPickHelp" hidden><span class="cesMailPickHelpText"></span> <a class="cesMailPickHelpLink" href="#" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Where do I find it?', 'popup-by-supsystic'); ?> &rarr;</a></div>
        </div>
      </div>
      <div class="ppsgenComponentRow cesMailLegacy">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Provider', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Choose which provider type this mail identity will use.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->select('[settings][provider_type]', [
            'options' => $this->getModel()->getMailConfigProviderOptions(),
            'class' => 'data-option-toggle-trigger',
            'selected' => $component->value($settings['provider_type'] ?? null, 'custom_smtp_imap'),
          ]); ?>
        </div>
      </div>
      <h3>Provider Settings</h3>
      <?php if (!$licenseActive) : ?>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigProNoticeRow" style="display:none;">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('PRO Provider', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php
          $proMailProviderNotices = [
            'microsoft_365' => [
              'label' => __('Microsoft 365', 'popup-by-supsystic'),
              'title' => __('Connect Microsoft 365', 'popup-by-supsystic'),
              'text' => __('Unlock OAuth, Microsoft Graph sending, mailbox reading, thread sync, and real contact conversations directly inside Supsystic.', 'popup-by-supsystic'),
            ],
            'google_workspace' => [
              'label' => __('Google Workspace', 'popup-by-supsystic'),
              'title' => __('Connect Google Workspace', 'popup-by-supsystic'),
              'text' => __('Unlock Gmail API sending, mailbox sync, threaded replies, and a clean email workflow for support and CRM communication.', 'popup-by-supsystic'),
            ],
            'zoho_mail' => [
              'label' => __('Zoho Mail', 'popup-by-supsystic'),
              'title' => __('Use Zoho Mail', 'popup-by-supsystic'),
              'text' => __('Enable send + read mode, faster presets, mailbox sync, and provider-specific handling for smoother email operations.', 'popup-by-supsystic'),
            ],
            'fastmail' => [
              'label' => __('Fastmail', 'popup-by-supsystic'),
              'title' => __('Use Fastmail', 'popup-by-supsystic'),
              'text' => __('Send emails, read replies, and keep contact conversations connected with a full mailbox workflow inside the plugin.', 'popup-by-supsystic'),
            ],
            'sendgrid' => [
              'label' => __('SendGrid', 'popup-by-supsystic'),
              'title' => __('Send with SendGrid', 'popup-by-supsystic'),
              'text' => __('Use API-based delivery for forms, automations, campaigns, and dedicated sending identities managed from one place.', 'popup-by-supsystic'),
            ],
            'mailgun' => [
              'label' => __('Mailgun', 'popup-by-supsystic'),
              'title' => __('Send with Mailgun', 'popup-by-supsystic'),
              'text' => __('Connect Mailgun API sending for high-volume delivery, forms, automations, and cleaner provider-based email workflows.', 'popup-by-supsystic'),
            ],
            'brevo' => [
              'label' => __('Brevo', 'popup-by-supsystic'),
              'title' => __('Send with Brevo', 'popup-by-supsystic'),
      'text' => __('Use a dedicated Brevo config for forms, email campaigns, and CRM communication with API-based sending.', 'popup-by-supsystic'),
            ],
            'postmark' => [
              'label' => __('Postmark', 'popup-by-supsystic'),
              'title' => __('Send with Postmark', 'popup-by-supsystic'),
              'text' => __('Enable fast transactional sending and manage purpose-based mail configs for your project from one dashboard.', 'popup-by-supsystic'),
            ],
            'smtp2go' => [
              'label' => __('SMTP2GO', 'popup-by-supsystic'),
              'title' => __('Send with SMTP2GO', 'popup-by-supsystic'),
              'text' => __('Use SMTP2GO API delivery and keep dedicated sending identities for campaigns, forms, and automation flows.', 'popup-by-supsystic'),
            ],
            'resend' => [
              'label' => __('Resend', 'popup-by-supsystic'),
              'title' => __('Send with Resend', 'popup-by-supsystic'),
              'text' => __('Use modern API-based sending for forms, automations, and direct contact emails with flexible config management.', 'popup-by-supsystic'),
            ],
            'amazon_ses' => [
              'label' => __('Amazon SES', 'popup-by-supsystic'),
              'title' => __('Send with Amazon SES', 'popup-by-supsystic'),
              'text' => __('Connect AWS-powered delivery for scalable email sending and advanced provider-based mail workflows.', 'popup-by-supsystic'),
            ],
          ];
          // CES 2.3.0: one PRO chip, prices from the pricing config, the button opens the PRO window (Email providers)
          require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/pro_offer.php';
          $proPrices = CesProOfferPpsgen::prices();
          foreach ($proMailProviderNotices as $providerKey => $providerNotice) :
          ?>
          <div class="ppsgenDashboardMailConfigProNotice" data-provider="<?php echo esc_attr($providerKey); ?>" style="display:none;">
            <div class="ppsgenDashboardMailConfigProNoticeHead">
              <span class="cesProChip">PRO</span>
              <span class="ppsgenDashboardMailConfigProNoticeProvider"><?php echo esc_html($providerNotice['label']); ?></span>
            </div>
            <div class="ppsgenDashboardMailConfigProNoticeTitle"><?php echo esc_html($providerNotice['title']); ?></div>
            <div class="ppsgenDashboardMailConfigProNoticeText"><?php echo esc_html($providerNotice['text']); ?></div>
            <div class="ppsgenDashboardMailConfigProNoticeMeta">
              <span class="ppsgenDashboardMailConfigProNoticePrice"><span style="font-size:18px;"><?php echo esc_html(sprintf(__('%s/year — all 5 tools in one', 'popup-by-supsystic'), CesProOfferPpsgen::money($proPrices['ces']['year']))); ?></span></span>
            </div>
            <div class="ppsgenDashboardMailConfigProNoticeActions">
              <a class="ppsgenDashboardMailConfigProNoticeBtn" href="<?php echo esc_url(CesProOfferPpsgen::landingUrl('emails', 'email_sending', 'providers')); ?>" target="_blank" rel="noopener noreferrer" data-ces-pro="providers" data-ces-pro-screen="email_sending"><?php echo esc_html(ppsgen_pro_cta_text()); ?></a>
              <a class="ppsgenDashboardMailConfigProNoticeCompare" href="<?php echo esc_url(CesProOfferPpsgen::compareUrl()); ?>"><?php esc_html_e('Compare Free and PRO', 'popup-by-supsystic'); ?></a>
            </div>
            <div class="ppsgenDashboardMailConfigProNoticeMeta">
              <span class="ppsgenDashboardMailConfigProNoticeCoupon" style="font-weight:400;font-size:10px;"><?php echo esc_html(sprintf(__('Renews at %s a year · No contact-based pricing · 30-day money-back guarantee', 'popup-by-supsystic'), CesProOfferPpsgen::money($proPrices['ces']['renew']))); ?></span>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
      <?php if ($microsoft365FieldsHtml !== '') : ?>
        <?php echo $microsoft365FieldsHtml; ?>
      <?php endif; ?>
      <?php if ($googleWorkspaceFieldsHtml !== '') : ?>
        <?php echo $googleWorkspaceFieldsHtml; ?>
      <?php endif; ?>
      <?php if ($zohoMailFieldsHtml !== '') : ?>
        <?php echo $zohoMailFieldsHtml; ?>
      <?php endif; ?>
      <?php if ($fastmailFieldsHtml !== '') : ?>
        <?php echo $fastmailFieldsHtml; ?>
      <?php endif; ?>
      <?php if ($sendgridFieldsHtml !== '') : ?>
        <?php echo $sendgridFieldsHtml; ?>
      <?php endif; ?>
      <?php if ($mailgunFieldsHtml !== '') : ?>
        <?php echo $mailgunFieldsHtml; ?>
      <?php endif; ?>
      <?php if ($brevoFieldsHtml !== '') : ?>
        <?php echo $brevoFieldsHtml; ?>
      <?php endif; ?>
      <?php if ($postmarkFieldsHtml !== '') : ?>
        <?php echo $postmarkFieldsHtml; ?>
      <?php endif; ?>
      <?php if ($smtp2goFieldsHtml !== '') : ?>
        <?php echo $smtp2goFieldsHtml; ?>
      <?php endif; ?>
      <?php if ($resendFieldsHtml !== '') : ?>
        <?php echo $resendFieldsHtml; ?>
      <?php endif; ?>
      <?php if ($amazonSesFieldsHtml !== '') : ?>
        <?php echo $amazonSesFieldsHtml; ?>
      <?php endif; ?>
      <div class="ppsgenComponentRow cesMailLegacy" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][provider_type]" data-toggle-val="custom_smtp_imap">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Connection Mode', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <div class="ppsgenFormSubmitsWrapperWarning" style="display:block;">
            <?php esc_html_e('Custom provider mode uses the built-in SMTP / IMAP workflow from the free plugin.', 'popup-by-supsystic'); ?>
          </div>
        </div>
      </div>
      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('From Email (optional)', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->text('[settings][mail_from_email]', ['value' => $component->value($settings['mail_from_email'] ?? null, get_bloginfo('admin_email')), 'attrs' => '']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('From Name', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->text('[settings][mail_from_name]', ['value' => $component->value($settings['mail_from_name'] ?? null, get_bloginfo('name')), 'attrs' => '']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow cesMailLegacy" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][provider_type]" data-toggle-val="custom_smtp_imap">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Use PHP mail function or SMTP / IMAP', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->select('[settings][mail_method]', [
            'options' => ['mail' => 'PHP mail() - Send Only', 'smtp' => 'SMTP / IMAP - Server (Send + Read)'],
            'class' => 'data-option-toggle-trigger',
            'selected' => $component->value($settings['mail_method'] ?? null, 'mail'),
          ]); ?>
        </div>
      </div>
      <?php
      // Guided set-up: picking a provider fills in the server details (backend.mail_config_edit.js)
      $smtpHost = (string) wp_parse_url(home_url(), PHP_URL_HOST);
      $smtpPresets = [
        'gmail' => ['label' => __('Gmail / Google Workspace', 'popup-by-supsystic'), 'smtp' => 'smtp.gmail.com', 'imap' => 'imap.gmail.com', 'port' => 465, 'secure' => 'ssl', 'help' => __('Turn on 2-step verification in your Google account, then create an app password and paste it below (not your normal password).', 'popup-by-supsystic'), 'url' => 'https://myaccount.google.com/apppasswords'],
        'outlook' => ['label' => __('Outlook.com / Hotmail', 'popup-by-supsystic'), 'smtp' => 'smtp-mail.outlook.com', 'imap' => 'outlook.office365.com', 'port' => 587, 'secure' => 'tls', 'help' => __('Create an app password in your Microsoft account security settings. Microsoft is phasing out password sign-in for email apps: if the test email fails, use the Microsoft 365 connection in PRO.', 'popup-by-supsystic'), 'url' => 'https://account.microsoft.com/security'],
        'office365' => ['label' => __('Microsoft 365 (work or school)', 'popup-by-supsystic'), 'smtp' => 'smtp.office365.com', 'imap' => 'outlook.office365.com', 'port' => 587, 'secure' => 'tls', 'help' => __('Your Microsoft 365 admin must allow "Authenticated SMTP" for this mailbox. If that is not possible, the Microsoft 365 connection in PRO signs in for you.', 'popup-by-supsystic'), 'url' => 'https://learn.microsoft.com/exchange/clients-and-mobile-in-exchange-online/authenticated-client-smtp-submission'],
        'microsoft' => ['label' => __('Microsoft: Outlook.com, Hotmail, Microsoft 365', 'popup-by-supsystic'), 'smtp' => 'smtp.office365.com', 'imap' => 'outlook.office365.com', 'port' => 587, 'secure' => 'tls', 'help' => __('Create an app password in your Microsoft account security settings (Outlook.com, Hotmail), or ask your Microsoft 365 admin to allow "Authenticated SMTP" for this mailbox. Where password sign-in is blocked, use Sign in with Microsoft.', 'popup-by-supsystic'), 'url' => 'https://account.microsoft.com/security'],
        'fastmail' => ['label' => __('Fastmail', 'popup-by-supsystic'), 'smtp' => 'smtp.fastmail.com', 'imap' => 'imap.fastmail.com', 'port' => 465, 'secure' => 'ssl', 'help' => __('Create an app password in Fastmail (Settings › Privacy & Security › App passwords) and paste it below.', 'popup-by-supsystic'), 'url' => 'https://app.fastmail.com/settings/security/apppasswords'],
        'yahoo' => ['label' => __('Yahoo Mail', 'popup-by-supsystic'), 'smtp' => 'smtp.mail.yahoo.com', 'imap' => 'imap.mail.yahoo.com', 'port' => 465, 'secure' => 'ssl', 'help' => __('Generate an app password in your Yahoo account security settings and paste it below.', 'popup-by-supsystic'), 'url' => 'https://login.yahoo.com/account/security'],
        'zoho' => ['label' => __('Zoho Mail', 'popup-by-supsystic'), 'smtp' => 'smtp.zoho.com', 'imap' => 'imap.zoho.com', 'port' => 465, 'secure' => 'ssl', 'help' => __('Use your Zoho password, or an app password if two-factor sign-in is on. Business domains often use smtppro.zoho.com.', 'popup-by-supsystic'), 'url' => 'https://accounts.zoho.com/home#security/app_password'],
        'host' => ['label' => __('My web host\'s mailbox', 'popup-by-supsystic'), 'smtp' => 'mail.' . preg_replace('/^www\./', '', $smtpHost), 'imap' => 'mail.' . preg_replace('/^www\./', '', $smtpHost), 'port' => 465, 'secure' => 'ssl', 'help' => __('Use the mailbox address and password from your hosting control panel. The server name is usually mail.yourdomain; your host\'s help pages list the exact one.', 'popup-by-supsystic'), 'url' => ''],
      ];
      ?>
      <div class="ppsgenComponentRow cesMailLegacy ppsgenDashboardMailConfigCustomSmtpRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][mail_method]" data-toggle-val="smtp">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Email provider', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Pick where your mailbox is and we fill in the server details for you.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <select class="ppsgenSmtpPreset" data-presets="<?php echo esc_attr(wp_json_encode($smtpPresets)); ?>">
            <option value=""><?php esc_html_e('Other SMTP server (fill in below)', 'popup-by-supsystic'); ?></option>
            <?php foreach ($smtpPresets as $presetKey => $preset) { ?>
              <option value="<?php echo esc_attr($presetKey); ?>"><?php echo esc_html($preset['label']); ?></option>
            <?php } ?>
          </select>
          <div class="ppsgenComponentOptionNoticeUnder ppsgenSmtpPresetHelp" style="display:none;"><span class="ppsgenSmtpPresetHelpText"></span> <a class="ppsgenSmtpPresetHelpLink" href="#" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Where do I find it?', 'popup-by-supsystic'); ?> &rarr;</a></div>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigCustomSmtpRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][mail_method]" data-toggle-val="smtp">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('SMTP Server', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->text('[settings][smtp_server_name]', ['value' => $component->value($settings['smtp_server_name'] ?? null), 'attrs' => '']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigCustomSmtpRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][mail_method]" data-toggle-val="smtp">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('IMAP Server', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->text('[settings][imap_server_name]', ['value' => $component->value($settings['imap_server_name'] ?? null), 'attrs' => '']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigCustomSmtpRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][mail_method]" data-toggle-val="smtp">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Login (Email)', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->text('[settings][smtp_login]', ['value' => $component->value($settings['smtp_login'] ?? null), 'attrs' => '']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigCustomSmtpRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][mail_method]" data-toggle-val="smtp">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Password', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->text('[settings][smtp_password]', ['value' => $component->value($settings['smtp_password'] ?? null), 'attrs' => '']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigCustomSmtpRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][mail_method]" data-toggle-val="smtp">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('SMTP Port (465 (SSL), 25, 2525 or 587)', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->number('[settings][smtp_port]', ['value' => $component->value($settings['smtp_port'] ?? null, '465'), 'attrs' => 'min="0"']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigCustomSmtpRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][mail_method]" data-toggle-val="smtp">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Encryption', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('SSL usually goes with port 465, STARTTLS (TLS) with port 587.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->select('[settings][smtp_secure]', [
            'options' => ['ssl' => __('SSL (port 465)', 'popup-by-supsystic'), 'tls' => __('STARTTLS / TLS (port 587)', 'popup-by-supsystic')],
            'selected' => $component->value($settings['smtp_secure'] ?? null, 'ssl'),
          ]); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigCustomSmtpRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][mail_method]" data-toggle-val="smtp">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('IMAP Port (993 (SSL), 143)', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->number('[settings][imap_port]', ['value' => $component->value($settings['imap_port'] ?? null, '993'), 'attrs' => 'min="0"']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigCustomSmtpRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][mail_method]" data-toggle-val="smtp">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('SMTP Timeout', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->number('[settings][smtp_timeout]', ['value' => $component->value($settings['smtp_timeout'] ?? null, '0'), 'attrs' => 'min="0"']); ?>
        </div>
      </div>
      <h3 class="ppsgenDashboardMailConfigMailboxTrackingTitle"><?php esc_html_e('Automatic Processing (Read providers only)', 'popup-by-supsystic'); ?></h3>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigMailboxTrackingRow ppsgenDashboardMailConfigAutoBounceEnableRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Auto Processing', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Automatically scan this mailbox for bounced emails and track new incoming contact emails in the background when this config works in Send + Read mode.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->checkboxToggle('[settings][auto_bounce_enabled]', ['checked' => $component->value($settings['auto_bounce_enabled'] ?? null, '0'), 'class' => 'data-option-toggle-trigger']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigMailboxTrackingRow ppsgenDashboardMailConfigAutoBounceDetailRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][auto_bounce_enabled]" data-toggle-val="1">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Auto Check Interval', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Choose how often Supsystic should scan this mailbox for new bounce notifications.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->select('[settings][auto_bounce_interval]', [
            'options' => $this->getModel()->getMailConfigAutoBounceIntervalOptions(),
            'selected' => $component->value($settings['auto_bounce_interval'] ?? null, '15'),
          ]); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigMailboxTrackingRow ppsgenDashboardMailConfigAutoBounceDetailRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][auto_bounce_enabled]" data-toggle-val="1">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Max Messages Per Auto Run', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Limit how many unseen mailbox messages can be scanned during one background task to avoid slow or heavy cron runs.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->number('[settings][auto_bounce_max_messages_per_run]', ['value' => $component->value($settings['auto_bounce_max_messages_per_run'] ?? null, '50'), 'attrs' => 'min="1"']); ?>
        </div>
      </div>
      <h4 class="ppsgenDashboardMailConfigMailboxTrackingSubTitle ppsgenDashboardMailConfigAutoBounceSubTitle"><?php esc_html_e('Automatic Bounce Processing', 'popup-by-supsystic'); ?></h4>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigMailboxTrackingRow ppsgenDashboardMailConfigAutoBounceDetailRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][auto_bounce_enabled]" data-toggle-val="1">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Move Processed Bounce Emails to Trash', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('If enabled, matched bounce emails will be moved from INBOX to Trash after processing to avoid repeated scans.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->checkboxToggle('[settings][auto_bounce_move_to_trash]', ['checked' => $component->value($settings['auto_bounce_move_to_trash'] ?? null, '1'), 'class' => 'data-option-toggle-trigger']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigMailboxTrackingRow ppsgenDashboardMailConfigAutoBounceDetailRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][auto_bounce_enabled]" data-toggle-val="1">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Bounce Error Tags', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select existing contact tags to add when bounced recipients are matched to your contacts.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->selectmultiple('[settings][auto_bounce_tag_ids][]', [
            'class' => 'ppsgenselect',
            'options' => $contactTagOptions,
            'selected' => !empty($settings['auto_bounce_tag_ids']) && is_array($settings['auto_bounce_tag_ids']) ? $settings['auto_bounce_tag_ids'] : [],
          ]); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigMailboxTrackingRow ppsgenDashboardMailConfigAutoBounceDetailRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][auto_bounce_enabled]" data-toggle-val="1">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Additional Bounce Error Tag Slugs', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Optional comma-separated tag slugs to auto-create and assign to contacts detected in bounce notifications. Example: email_error, hard_bounce.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->text('[settings][auto_bounce_tag_slugs]', ['value' => $component->value($settings['auto_bounce_tag_slugs'] ?? ($settings['auto_bounce_tag_slug'] ?? null), 'email_error'), 'attrs' => '']); ?>
        </div>
      </div>
      <h4 class="ppsgenDashboardMailConfigMailboxTrackingSubTitle ppsgenDashboardMailConfigAutoBounceUnknownContactSubTitle"><?php esc_html_e('Automatic Contact Creation', 'popup-by-supsystic'); ?></h4>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigMailboxTrackingRow ppsgenDashboardMailConfigAutoBounceDetailRow" data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[settings][auto_bounce_enabled]" data-toggle-val="1">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Create Contacts for Unknown Senders', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('If a valid incoming email address does not exist in Contacts yet, Supsystic will create a verified contact automatically during mailbox sync for this mailbox.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->checkboxToggle('[settings][auto_bounce_create_unknown_contacts]', ['checked' => $component->value($settings['auto_bounce_create_unknown_contacts'] ?? null, '0'), 'class' => 'data-option-toggle-trigger']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigMailboxTrackingRow ppsgenDashboardMailConfigAutoBounceDetailRow ppsgenDashboardMailConfigAutoBounceUnknownContactDetailRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Unknown Sender Tags', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select existing contact tags to add when Supsystic creates a new verified contact from an unknown incoming sender.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->selectmultiple('[settings][auto_bounce_unknown_contact_tag_ids][]', [
            'class' => 'ppsgenselect',
            'options' => $contactTagOptions,
            'selected' => !empty($settings['auto_bounce_unknown_contact_tag_ids']) && is_array($settings['auto_bounce_unknown_contact_tag_ids']) ? $settings['auto_bounce_unknown_contact_tag_ids'] : [],
          ]); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigMailboxTrackingRow ppsgenDashboardMailConfigAutoBounceDetailRow ppsgenDashboardMailConfigAutoBounceUnknownContactDetailRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Additional Unknown Sender Tag Slugs', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Optional comma-separated tag slugs to auto-create and assign to newly created contacts from unknown senders. Example: inbox_reply, inbound_email.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->text('[settings][auto_bounce_unknown_contact_tag_slugs]', ['value' => $component->value($settings['auto_bounce_unknown_contact_tag_slugs'] ?? null, ''), 'attrs' => '']); ?>
        </div>
      </div>
      <h3>Limits & Delay</h3>
      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Daily Limit (emails)', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->number('[settings][mail_daily_limit]', ['value' => $component->value($settings['mail_daily_limit'] ?? null, '300'), 'attrs' => 'min="0"']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Delay Between Send Emails (seconds)', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->number('[settings][mail_delay]', ['value' => $component->value($settings['mail_delay'] ?? null, '1'), 'attrs' => 'min="0"']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Batch Size for CRON (emails per task)', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->number('[settings][mail_batch_size]', ['value' => $component->value($settings['mail_batch_size'] ?? null, '10'), 'attrs' => 'min="0"']); ?>
        </div>
      </div>
      <div class="ppsgenComponentRow ppsgenDashboardMailConfigMailboxTrackingConnectionRow">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Connection Status', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <button type="button" class="ppsgenTableListBtn ppsgenDashboardMailConfigActionBtn ppsgenDashboardMailConfigTestBtn" style="margin-bottom:8px;"><span class="dashicons dashicons-update-alt"></span><?php esc_html_e('Check Connection', 'popup-by-supsystic'); ?></button>
          <div class="ppsgenFormSubmitsWrapperWarning ppsgenDashboardMailConfigTestResult" style="display:none;"></div>
        </div>
      </div>
    </div>
    <button class="ppsgenSaveBtn ppsgenDashboardMailConfigSaveBtn"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Save', 'popup-by-supsystic'); ?></button>
  </form>
</div>
<?php $component->setNamePrefix(''); ?>
