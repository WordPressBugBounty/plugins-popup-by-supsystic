<?php
/**
 * CES AI tools: settings the AI may read or change (Brand kit, plugin language, popup defaults, spam protection
 * method, brand voice), what it may only read (email sending — no secrets, its own permissions) and the Activity log.
 * Secrets (passwords and tokens of the sending methods, the licence, API and captcha keys) are never read or written.
 */
if (!defined('ABSPATH')) {
  exit();
}

$S = 'CesAiSchemaPpsgen';
$C = 'CesAiCesPpsgen';

CesAiPpsgen::add('brand-kit-get', [
  'module' => 'settings',
  'label' => 'Get the Brand kit',
  'description' => 'The site\'s brand colours (main, accent, text, background), corner radius, font, logo, company name and address. Templates and new items use them.',
  'run' => function () use ($C) {
    if (!$C::brand()) {
      return new WP_Error('unavailable', __('The Brand kit is not available.', 'popup-by-supsystic'));
    }
    return ['brand_kit' => CesBrandKitPpsgen::get(), 'from_theme' => CesBrandKitPpsgen::fromTheme(array_map('strval', (array) $C::frame()->core('component')->getGoogleFontsList()))];
  },
]);

CesAiPpsgen::add('brand-kit-set', [
  'module' => 'settings',
  'label' => 'Set the Brand kit',
  'description' => 'Sets brand colours (#rrggbb), corner radius (px), font, company name and address. from_theme=true takes the colours and font of the site theme.',
  'input' => [
    'main' => $S::str('Main colour #rrggbb.'),
    'accent' => $S::str('Accent colour.'),
    'text' => $S::str('Text colour.'),
    'bg' => $S::str('Background colour.'),
    'radius' => $S::int('Corner radius in px.', ['minimum' => 0, 'maximum' => 60]),
    'font' => $S::str('Font (a web-safe name or google:Font Name).'),
    'company_name' => $S::str('Company name.'),
    'company_address' => $S::str('Company address (email footers).'),
    'apply_new' => $S::bool('Use the kit for new popups, forms and emails.'),
    'from_theme' => $S::bool('Take colours and font from the site theme.'),
  ],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    if (!$C::brand()) {
      return new WP_Error('unavailable', __('The Brand kit is not available.', 'popup-by-supsystic'));
    }
    $before = CesBrandKitPpsgen::get();
    $raw = $before;
    if (!empty($a['from_theme'])) {
      $raw = array_merge($raw, array_filter((array) CesBrandKitPpsgen::fromTheme(array_map('strval', (array) $C::frame()->core('component')->getGoogleFontsList()))));
    }
    foreach (['main', 'accent', 'text', 'bg', 'radius', 'font', 'company_name', 'company_address', 'apply_new'] as $k) {
      if (array_key_exists($k, $a)) {
        $raw[$k] = is_bool($a[$k]) ? ($a[$k] ? 1 : 0) : $a[$k];
      }
    }
    $component = $C::frame()->core('component');
    $fonts = array_map('strval', array_keys((array) $component->getEmailFonts(true)));
    foreach ((array) $component->getGoogleFontsList() as $g) {
      $fonts[] = 'google:' . (string) $g;
    }
    $kit = CesBrandKitPpsgen::save($raw, $fonts);
    return ['ok' => true, 'brand_kit' => $kit, 'summary' => __('Brand kit saved.', 'popup-by-supsystic'), '_undo' => array_merge(['tool' => 'brand-kit-set'], array_intersect_key($before, array_flip(['main', 'accent', 'text', 'bg', 'radius', 'font', 'company_name', 'company_address', 'apply_new'])))];
  },
]);

CesAiPpsgen::add('language-get', [
  'module' => 'settings',
  'label' => 'Get the plugin language',
  'description' => 'The language of the CES admin (empty = follows each user\'s WordPress language) and the languages there are.',
  'run' => function () {
    return class_exists('CesI18nPpsgen') ? ['setting' => CesI18nPpsgen::setting(), 'languages' => CesI18nPpsgen::languages()] : new WP_Error('unavailable', 'n/a');
  },
]);

CesAiPpsgen::add('language-set', [
  'module' => 'settings',
  'label' => 'Set the plugin language',
  'description' => 'Sets the language of the CES admin for everyone (a locale from language-get), or empty to follow each user\'s WordPress language.',
  'input' => ['locale' => $S::str('Locale like de_DE, or empty.')],
  'kind' => 'write',
  'run' => function ($a) {
    $v = (string) ($a['locale'] ?? '');
    if ($v !== '' && !isset(CesI18nPpsgen::languages()[$v])) {
      return new WP_Error('invalid_input', __('This language is not available.', 'popup-by-supsystic'));
    }
    $before = CesI18nPpsgen::setting();
    update_option(CesI18nPpsgen::OPTION, $v, true);
    return ['ok' => true, 'summary' => $v === '' ? __('The plugin follows each user\'s WordPress language.', 'popup-by-supsystic') : sprintf(__('Plugin language: %s.', 'popup-by-supsystic'), CesI18nPpsgen::name($v)), '_undo' => ['tool' => 'language-set', 'locale' => $before]];
  },
]);

CesAiPpsgen::add('email-sending-get', [
  'module' => 'settings',
  'label' => 'How emails are sent',
  'description' => 'The email sending methods (website mail, SMTP, Gmail, Microsoft 365, SendGrid…), which is the default, the sender name and address and the daily limits. Passwords, tokens and API keys are never shown; a person sets them in Settings › Email sending.',
  'run' => function () use ($C) {
    $out = [];
    foreach ((array) $C::dashboard()->getMailConfigs() as $row) {
      $s = (array) ($row['settings'] ?? []);
      $safe = [];
      foreach ($s as $k => $v) {
        if (CesAiGuardPpsgen::isSecretKey($k) || preg_match('/(login|user|client_id|host|port|key_id)/', (string) $k)) {
          continue;
        }
        if (is_scalar($v) && preg_match('/(type|method|provider|mode|from|sender|name|reply|limit|delay|remaining)/', (string) $k)) {
          $safe[$k] = $v;
        }
      }
      $out[] = ['id' => (int) $row['id'], 'name' => (string) ($row['name'] ?? ''), 'default' => !empty($row['is_default']), 'settings' => $safe];
    }
    return ['methods' => $out, 'settings_url' => admin_url('admin.php?page=ppsgen&tab=settings_mail'), 'note' => 'Secrets are set by a person in Settings › Email sending.'];
  },
]);

CesAiPpsgen::add('spam-protection-get', [
  'module' => 'settings',
  'label' => 'Spam protection of forms',
  'description' => 'Which spam protection all forms use (none, honeypot, Google reCAPTCHA v2 / invisible / v3, Cloudflare Turnstile, hCaptcha, ALTCHA) and whether its keys are set. Keys are never shown.',
  'run' => function () use ($C) {
    $fm = $C::forms();
    $method = (string) $fm->getOption('bot_protection', 'options', 0, 'form');
    // the keys are checked here and never returned
    $ready = CesAiCesPpsgen::need('CesCaptchaPpsgen', 'core/Captcha.php') ? (bool) CesCaptchaPpsgen::ready(CesCaptchaPpsgen::settings()) : null;
    return ['method' => $method !== '' ? $method : 'none', 'keys_ready' => $ready, 'forms_without_protection' => method_exists($fm, 'formsWithoutCaptcha') ? count((array) $fm->formsWithoutCaptcha()) : null, 'settings_url' => admin_url('admin.php?page=ppsgen&tab=settings_spam')];
  },
]);

CesAiPpsgen::add('spam-protection-set', [
  'module' => 'settings',
  'label' => 'Choose the spam protection',
  'description' => 'Chooses the spam protection method for all forms. Methods with keys (reCAPTCHA, Turnstile, hCaptcha) work only after a person enters the keys in Settings › Spam protection; honeypot and ALTCHA need no keys.',
  'input' => ['method' => $S::enum(['none', 'honeypot', 'google_recaptcha_v2', 'google_recaptcha_v2_hidden', 'recaptcha_v3', 'turnstile', 'hcaptcha', 'altcha'], 'Method.')],
  'required' => ['method'],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $fm = $C::forms();
    $before = (string) $fm->getOption('bot_protection', 'options', 0, 'form');
    $fm->updateOption('bot_protection', 'options', (string) $a['method'], 0, 'form');
    $needsKeys = in_array($a['method'], ['google_recaptcha_v2', 'google_recaptcha_v2_hidden', 'recaptcha_v3', 'turnstile', 'hcaptcha'], true);
    return ['ok' => true, 'method' => $a['method'], 'needs_keys' => $needsKeys, 'summary' => $needsKeys ? __('Spam protection chosen: a person must enter its keys in Settings › Spam protection.', 'popup-by-supsystic') : __('Spam protection saved.', 'popup-by-supsystic'), 'settings_url' => admin_url('admin.php?page=ppsgen&tab=settings_spam'), '_undo' => ['tool' => 'spam-protection-set', 'method' => $before !== '' ? $before : 'none']];
  },
]);

CesAiPpsgen::add('popup-defaults-set', [
  'module' => 'settings',
  'label' => 'Popup defaults',
  'description' => 'Site-wide popup options: the browser tab title while a popup waits (tab_title_on, tab_title_text) and sending popup events to Google Analytics (analytics_events).',
  'input' => ['tab_title_on' => $S::bool('Change the tab title.'), 'tab_title_text' => $S::str('That title (up to 80 characters).'), 'analytics_events' => $S::bool('Send events to Google Analytics.')],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $C::popups()->savePopupDefaults($a);
    return ['ok' => true, 'summary' => __('Popup defaults saved.', 'popup-by-supsystic')];
  },
]);

CesAiPpsgen::add('ai-brand-voice-get', [
  'module' => 'settings',
  'label' => 'Get the brand voice',
  'description' => 'How the brand writes (AI › Brand voice): about the company, audience, tone, languages, words to use and to avoid, the main offer, notes. Read it before writing any popup, form or email text.',
  'run' => function () {
    return ['brand_voice' => CesAiSettingsPpsgen::voice()];
  },
]);

CesAiPpsgen::add('ai-brand-voice-set', [
  'module' => 'settings',
  'label' => 'Set the brand voice',
  'description' => 'Saves parts of the brand voice (only the ones given).',
  'input' => [
    'company' => $S::str('About the company.'),
    'audience' => $S::str('Who the customers are.'),
    'tone' => $S::str('Tone of voice.'),
    'languages' => $S::str('Languages to write in.'),
    'words_yes' => $S::str('Words and phrases to use.'),
    'words_no' => $S::str('Words and phrases to avoid.'),
    'offer' => $S::str('The main offer.'),
    'notes' => $S::str('Other notes.'),
  ],
  'kind' => 'write',
  // the voice goes into every later chat of the assistant: the person sees the new words and says yes
  'confirm' => function ($a) {
    $parts = [];
    foreach (CesAiSettingsPpsgen::voiceFields() as $k) {
      if (isset($a[$k])) {
        $parts[] = $k . ': “' . mb_substr(sanitize_text_field((string) $a[$k]), 0, 200) . '”';
      }
    }
    return $parts ? ['category' => 'live', 'count' => 1, 'summary' => sprintf(__('Change the brand voice — the assistant writes every popup, form and email text in it from now on: %s', 'popup-by-supsystic'), implode('; ', $parts))] : null;
  },
  'run' => function ($a) {
    $before = CesAiSettingsPpsgen::voice();
    return ['ok' => true, 'brand_voice' => CesAiSettingsPpsgen::saveVoice($a), 'summary' => __('Brand voice saved.', 'popup-by-supsystic'), '_undo' => array_merge(['tool' => 'ai-brand-voice-set'], $before)];
  },
]);

CesAiPpsgen::add('ai-permissions-get', [
  'module' => 'settings',
  'label' => 'What the AI may do here',
  'description' => 'The AI permissions the site owner set (read only: only a person changes them): personal data, JavaScript, what needs a yes, modules, limits.',
  'run' => function () {
    $s = CesAiSettingsPpsgen::get();
    unset($s['users']);
    return ['permissions' => $s, 'never' => ['passwords and tokens of email sending methods', 'the licence key', 'API keys of services and captchas', 'these permissions', 'removing connected AI clients', 'clearing the AI Activity log or its auto-cleanup']];
  },
]);

CesAiPpsgen::add('ai-activity', [
  'module' => 'settings',
  'label' => 'AI activity log',
  'description' => 'What the AI did here (AI › Activity): time, source (assistant, Claude, ChatGPT), tool, result, summary.',
  'input' => array_merge(['tool' => $S::str('Only this tool.'), 'status' => $S::enum(['ok', 'error', 'confirm', 'denied', 'pro_required', 'limit', 'undone'], 'Only this result.'), 'since' => $S::str('From this day (YYYY-MM-DD).')], $S::page()),
  'run' => function ($a) {
    return CesAiLogPpsgen::rows(array_intersect_key($a, array_flip(['tool', 'status', 'since'])), (int) ($a['page'] ?? 1), (int) ($a['per_page'] ?? 20));
  },
]);

CesAiPpsgen::add('monthly-summary', [
  'module' => 'settings',
  'label' => 'Monthly summary email',
  'description' => 'Reads or sets the monthly summary email (Home › This month): last month\'s numbers on the 1st of each month. With no arguments it only reads.',
  'input' => ['enabled' => $S::bool('Send it (true) or not (false).'), 'to' => $S::str('The address it goes to.')],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $d = $C::dashboard();
    $before = $d->getMonthlyReportSettings();
    if (isset($a['to'])) {
      if (!is_email((string) $a['to'])) {
        return new WP_Error('bad_email', __('That is not an email address.', 'popup-by-supsystic'));
      }
      $s = get_option('ppsgen_monthly_report', []);
      $s = is_array($s) ? $s : [];
      $s['to'] = sanitize_email((string) $a['to']);
      update_option('ppsgen_monthly_report', $s, false);
    }
    if (isset($a['enabled'])) {
      $d->setMonthlyReportEnabled((bool) $a['enabled']);
    }
    $now = $d->getMonthlyReportSettings();
    $now['to'] = CesAiGuardPpsgen::email($now['to']);
    $changed = isset($a['enabled']) || isset($a['to']);
    return ['ok' => true, 'monthly_summary' => $now, 'summary' => $changed ? __('Monthly summary settings saved.', 'popup-by-supsystic') : '', '_undo' => $changed ? ['tool' => 'monthly-summary', 'enabled' => (bool) $before['enabled'], 'to' => (string) $before['to']] : null];
  },
]);

CesAiPpsgen::add('defaults-get', [
  'module' => 'settings',
  'label' => 'Defaults for new items',
  'description' => 'Site-wide defaults: popups (how many per visit, tab title, analytics events), contacts (delete their form entries with them), forms (spam protection method), campaigns (the email sending method used by default), and the features (all modules are always on).',
  'run' => function () use ($C) {
    $p = $C::popups();
    $d = $C::dashboard();
    $configs = [];
    foreach ((array) $d->getMailConfigs() as $row) {
      $configs[] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
    }
    return [
      'popups' => ['popups_per_visit' => (int) $p->getOption('popups_per_visit', 'options', 0, 'popup'), 'tab_title_on' => (bool) $p->getOption('tab_title_on', 'options', 0, 'popup'), 'tab_title_text' => (string) $p->getOption('tab_title_text', 'options', 0, 'popup'), 'analytics_events' => (bool) $p->getOption('analytics_events', 'options', 0, 'popup')],
      'contacts' => ['delete_form_entries_with_contact' => (string) $C::contacts()->getOption('delete_related_form_submits', 'options', 0, 'contact') !== '0'],
      'forms' => ['spam_protection' => (string) ($C::forms()->getOption('bot_protection', 'options', 0, 'form') ?: 'none')],
      'campaigns' => ['default_sending_method_id' => (int) $d->getDefaultMailConfigId(), 'sending_methods' => $configs],
      'features' => ['all_on' => true, 'modules' => ['contacts', 'forms', 'popups', 'campaigns', 'templates'], 'pro_modules_loaded' => array_values(array_filter(['popupExt', 'formExt', 'contactExt', 'ecaExt', 'templateExt', 'files', 'providers'], function ($m) use ($C) {
        return (bool) $C::module($m);
      }))],
    ];
  },
]);

CesAiPpsgen::add('defaults-set', [
  'module' => 'settings',
  'label' => 'Change defaults',
  'description' => 'Changes site-wide defaults (only the ones given): popups per visit (0 = no limit), the tab title while a popup waits, popup events to Google Analytics, whether deleting a contact deletes its form entries, and the default email sending method (one of email-sending-get; its secrets stay as they are).',
  'input' => [
    'popups_per_visit' => $S::int('At most this many popups per visit (0 = no limit).', ['minimum' => 0, 'maximum' => 20]),
    'tab_title_on' => $S::bool('Change the tab title while a popup waits.'),
    'tab_title_text' => $S::str('That title.'),
    'analytics_events' => $S::bool('Send popup events to Google Analytics.'),
    'delete_form_entries_with_contact' => $S::bool('Deleting a contact deletes its form entries.'),
    'default_sending_method_id' => $S::int('Default email sending method id.'),
  ],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $done = [];
    $pd = array_intersect_key($a, array_flip(['popups_per_visit', 'tab_title_on', 'tab_title_text', 'analytics_events']));
    if ($pd) {
      $C::popups()->savePopupDefaults($pd);
      $done[] = 'popups';
    }
    if (isset($a['delete_form_entries_with_contact'])) {
      $C::contacts()->updateOption('delete_related_form_submits', 'options', $a['delete_form_entries_with_contact'] ? '1' : '0', 0, 'contact', 'json');
      $done[] = 'contacts';
    }
    if (isset($a['default_sending_method_id'])) {
      $ids = array_map('intval', array_column((array) $C::dashboard()->getMailConfigs(), 'id'));
      if (!in_array((int) $a['default_sending_method_id'], $ids, true)) {
        return new WP_Error('not_found', __('No such sending method (see email-sending-get).', 'popup-by-supsystic'));
      }
      $C::dashboard()->updateOption('default_mail_config_id', 'options', (int) $a['default_sending_method_id'], 0, 'dashboard', 'json');
      $done[] = 'sending method';
    }
    return ['ok' => true, 'summary' => $done ? sprintf(__('Defaults saved: %s.', 'popup-by-supsystic'), implode(', ', $done)) : __('Nothing to change.', 'popup-by-supsystic')];
  },
]);
