<?php
/**
 * CES › AI (top bar, next to Reports): Assistant (chat), Connectors, Brand voice, Permissions, Activity, Instructions,
 * and the floating assistant button on every CES page. Administrators only.
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiTabPpsgen
{
  const NONCE = 'ppsgen_ai_admin';

  public static function tabs(): array
  {
    return [
      'ai_assistant' => __('Assistant', 'popup-by-supsystic'),
      'ai_connectors' => __('Connectors', 'popup-by-supsystic'),
      'ai_voice' => __('Brand voice', 'popup-by-supsystic'),
      'ai_permissions' => __('Permissions', 'popup-by-supsystic'),
      'ai_activity' => __('Activity', 'popup-by-supsystic'),
      'ai_instructions' => __('Instructions', 'popup-by-supsystic'),
    ];
  }

  public static function boot(): void
  {
    add_filter('ppsgen_admin_sections', [__CLASS__, 'sections'], 20);
    add_filter('ppsgen_module_pages', [__CLASS__, 'pages']);
    add_filter('ppsgen_module_tab', [__CLASS__, 'tabMap']);
    add_filter('ppsgen_module_page_meta', [__CLASS__, 'meta']);
    add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
    add_action('admin_footer', [__CLASS__, 'floating']);
    foreach (['chat_send', 'chat_decide', 'chat_get', 'chat_list', 'chat_delete', 'chat_rename', 'voice_save', 'perms_save', 'activity', 'undo', 'log_clear', 'log_cleanup_save'] as $a) {
      add_action('wp_ajax_ppsgen_ai_' . $a, [__CLASS__, 'ajax' . str_replace(' ', '', ucwords(str_replace('_', ' ', $a)))]);
    }
    add_action('admin_post_ppsgen_ai_activity_csv', [__CLASS__, 'activityCsv']);
  }

  public static function sections($sections)
  {
    if (!current_user_can('manage_options') || !is_array($sections)) {
      return $sections;
    }
    $items = [];
    foreach (self::tabs() as $tab => $title) {
      $items[] = ['title' => $title, 'tab' => $tab];
    }
    $ai = ['title' => __('AI Assistant', 'popup-by-supsystic'), 'icon' => 'ai', 'items' => $items];
    $out = [];
    foreach ($sections as $k => $v) {
      if ($k === 'settings' && !isset($out['ai'])) {
        $out['ai'] = $ai;
      }
      $out[$k] = $v;
      if ($k === 'reports') {
        $out['ai'] = $ai;
      }
    }
    if (!isset($out['ai'])) {
      $out['ai'] = $ai;
    }
    return $out;
  }

  public static function pages($pages)
  {
    if (!current_user_can('manage_options')) {
      return $pages;
    }
    foreach (array_keys(self::tabs()) as $tab) {
      $pages[$tab] = [__CLASS__, 'render' . str_replace(' ', '', ucwords(str_replace('_', ' ', substr($tab, 3))))];
    }
    return $pages;
  }

  public static function tabMap($tabs)
  {
    foreach (array_keys(self::tabs()) as $tab) {
      $tabs[$tab] = 'dashboard';
    }
    return $tabs;
  }

  public static function meta($data)
  {
    foreach (self::tabs() as $tab => $title) {
      $full = sprintf(__('AI › %s', 'popup-by-supsystic'), $title);
      $data[$tab] = ['page_title' => $full, 'admin_title' => $full, 'menu_title' => $title];
    }
    return $data;
  }

  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only which page is open
  protected static function currentTab(): string
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    return ($_GET['page'] ?? '') === 'ppsgen' ? sanitize_key((string) ($_GET['tab'] ?? 'dashboard')) : '';
  }

  protected static function cesPage(): bool
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $p = sanitize_key((string) ($_GET['page'] ?? ''));
    return $p === 'ppsgen' || strpos($p, 'ppsgen') === 0;
  }

  // The chat floats on every CES page (not on the Assistant page itself) for the people who may use it
  protected static function chatWanted(): bool
  {
    if (!self::cesPage() || !current_user_can('manage_options')) {
      return false;
    }
    $st = CesAiAssistantPpsgen::status();
    if ($st['ok'] || $st['why'] === 'no_key') {
      return true;
    }
    // WordPress older than 7.0: the button opens the start card (MCP now, the assistant after an update),
    // unless the assistant is switched off for the site or for this user, as on 7.0+
    return $st['why'] === 'wp' && CesAiSettingsPpsgen::on('assistant_enabled') && CesAiSettingsPpsgen::userAllowed(get_current_user_id());
  }

  public static function assets(): void
  {
    $tab = self::currentTab();
    $onTab = isset(self::tabs()[$tab]);
    $chat = $tab === 'ai_assistant' || (self::chatWanted() && $tab !== 'ai_assistant');
    if (!$onTab && !$chat) {
      return;
    }
    $dir = __DIR__ . '/assets/';
    $url = PPSGEN_PLUGIN_URL . 'modules/ai/assets/';
    $v = function ($f) use ($dir) {
      return PPSGEN_VERSION . '.' . (int) @filemtime($dir . $f);
    };
    if ($onTab) {
      wp_enqueue_style('ppsgen-ai-admin', $url . 'ai-admin.css', [], $v('ai-admin.css'));
    }
    wp_enqueue_style('ppsgen-ai-tab', $url . 'ai-tab.css', [], $v('ai-tab.css'));
    if ($chat) {
      wp_enqueue_media();
      wp_enqueue_script('ppsgen-ai-chat', $url . 'ai-chat.js', ['jquery'], $v('ai-chat.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-ai-chat', 'ppsgenAiChat', self::chatData($tab));
    }
    if ($onTab) {
      wp_enqueue_script('ppsgen-ai-tab', $url . 'ai-tab.js', ['jquery'], $v('ai-tab.js'), ['in_footer' => true]);
      wp_localize_script('ppsgen-ai-tab', 'ppsgenAiTab', [
        'nonce' => wp_create_nonce(self::NONCE),
        'ajax' => admin_url('admin-ajax.php'),
        't' => [
          'saved' => __('Saved', 'popup-by-supsystic'),
          'error' => __('Something went wrong. Reload the page and try again.', 'popup-by-supsystic'),
          'copied' => __('Copied', 'popup-by-supsystic'),
          'undo' => __('Undo', 'popup-by-supsystic'),
          'undone' => __('Undone', 'popup-by-supsystic'),
          'undoAsk' => __('Undo this change?', 'popup-by-supsystic'),
          'empty' => __('Nothing here yet.', 'popup-by-supsystic'),
          'page' => __('Page %1$d of %2$d', 'popup-by-supsystic'),
          'tokensN' => __('%s tokens', 'popup-by-supsystic'),
          'uses' => __('Uses: %s', 'popup-by-supsystic'),
        ],
      ]);
    }
  }

  protected static function chatData(string $tab): array
  {
    $st = CesAiAssistantPpsgen::status();
    return [
      'nonce' => wp_create_nonce(self::NONCE),
      'ajax' => admin_url('admin-ajax.php'),
      'page' => $tab === 'ai_assistant' ? 'full' : 'float',
      'status' => $st,
      'module' => self::moduleOfTab($tab),
      'assistantUrl' => admin_url('admin.php?page=ppsgen&tab=ai_assistant'),
      'scenarios' => self::scenarios(),
      't' => [
        'title' => __('AI Assistant', 'popup-by-supsystic'),
        'open' => __('Ask the AI Assistant', 'popup-by-supsystic'),
        'newChat' => __('New chat', 'popup-by-supsystic'),
        'history' => __('Chats', 'popup-by-supsystic'),
        'fullPage' => __('Open in full page', 'popup-by-supsystic'),
        'close' => __('Close', 'popup-by-supsystic'),
        'placeholder' => __('Ask or tell the assistant what to do…', 'popup-by-supsystic'),
        'send' => __('Send', 'popup-by-supsystic'),
        'attach' => __('Attach a file (CSV, image)', 'popup-by-supsystic'),
        'thinking' => __('Working on it…', 'popup-by-supsystic'),
        'confirm' => __('Confirm', 'popup-by-supsystic'),
        'cancel' => __('Cancel', 'popup-by-supsystic'),
        'needsYes' => __('Needs your yes', 'popup-by-supsystic'),
        'openLink' => __('Open', 'popup-by-supsystic'),
        'undo' => __('Undo', 'popup-by-supsystic'),
        'undone' => __('Undone', 'popup-by-supsystic'),
        'del' => __('Delete this chat', 'popup-by-supsystic'),
        'rename' => __('Rename this chat', 'popup-by-supsystic'),
        'chatName' => __('Chat name', 'popup-by-supsystic'),
        'delText' => __('Delete the chat “%s”? Its messages are deleted; what the assistant already did on the site stays (see AI › Activity).', 'popup-by-supsystic'),
        'delChat' => __('Delete chat', 'popup-by-supsystic'),
        'noChats' => __('No chats yet.', 'popup-by-supsystic'),
        'start' => __('What shall we do?', 'popup-by-supsystic'),
        'startHint' => __('Pick a scenario or write your own. The assistant works with your CES data and asks before it sends emails, deletes or puts something live.', 'popup-by-supsystic'),
        'tokens' => __('%s tokens used in this chat', 'popup-by-supsystic'),
        'pickFile' => __('Attach to the message', 'popup-by-supsystic'),
        'error' => __('Something went wrong. Reload the page and try again.', 'popup-by-supsystic'),
        'keys' => __('Settings › Connectors', 'popup-by-supsystic'),
        'preview' => __('Preview', 'popup-by-supsystic'),
        'phone' => __('Phone', 'popup-by-supsystic'),
        'desktop' => __('Desktop', 'popup-by-supsystic'),
        'openNew' => __('Open', 'popup-by-supsystic'),
        // the start card while the assistant has no AI provider (or WordPress is older than 7.0)
        'setupTitle' => __('Activate the AI Assistant', 'popup-by-supsystic'),
        'setupKey' => __('Connect your AI provider in WordPress: Settings › Connectors → install Anthropic, OpenAI or Google and add its API key. You pay the provider by use; CES adds nothing.', 'popup-by-supsystic'),
        'setupKeyBtn' => __('Open Settings › Connectors', 'popup-by-supsystic'),
        'setupWp' => __('The assistant needs WordPress 7.0+', 'popup-by-supsystic'),
        'setupMcp' => __('Or work with CES from your own Claude or ChatGPT app: switch on the MCP server and connect it there (Claude: Connectors, ChatGPT: Plugins). It works within your own plan of that app.', 'popup-by-supsystic'),
        'setupMcpBtn' => __('Connect Claude or ChatGPT', 'popup-by-supsystic'),
        'offHint' => __('Connect an AI provider to start', 'popup-by-supsystic'),
        'setupMcpNow' => __('Work with CES from your own Claude or ChatGPT app now: switch on the MCP server and connect it there (Claude: Connectors, ChatGPT: Plugins). It works within your own plan of that app.', 'popup-by-supsystic'),
        'setupWpOld' => sprintf(__('The assistant inside WordPress uses its AI connectors, which come with WordPress 7.0. This site runs WordPress %s.', 'popup-by-supsystic'), get_bloginfo('version')),
        'updateWp' => __('Update WordPress', 'popup-by-supsystic'),
      ],
      'updateUrl' => current_user_can('update_core') ? self_admin_url('update-core.php') : '',
      'keysUrl' => admin_url('options-connectors.php'),
      'mcpUrl' => admin_url('admin.php?page=ppsgen&tab=ai_connectors#ces-ai-mcp'),
    ];
  }

  public static function moduleOfTab(string $tab): string
  {
    $map = ['popup_' => 'popups', 'form_' => 'forms', 'contact_' => 'contacts', 'files_' => 'contacts', 'eca_' => 'campaigns', 'report_' => 'reports', 'template_' => 'templates', 'play' => 'plays', 'settings_' => 'settings', 'dashboard_mail' => 'settings'];
    foreach ($map as $prefix => $m) {
      if (strpos($tab, $prefix) === 0) {
        return $m;
      }
    }
    return '';
  }

  /** The scenario cards: a ready request the person can change before sending */
  public static function scenarios(): array
  {
    return [
      ['icon' => 'upload', 'title' => __('Import a CSV and welcome them', 'popup-by-supsystic'), 'text' => __('Contacts, tags and a 3-email welcome series.', 'popup-by-supsystic'), 'prompt' => __('Import the attached CSV into contacts (show me the dry run first), tag them "imported", and make a 3-email welcome automation for that tag in our brand voice. Keep the automation off until I check it.', 'popup-by-supsystic'), 'attach' => true],
      ['icon' => 'star-filled', 'title' => __('Holiday sale popup', 'popup-by-supsystic'), 'text' => __('A designed template, your brand kit and a coupon.', 'popup-by-supsystic'), 'prompt' => __('Make a holiday sale popup from the best matching template: 15% off with a coupon, our brand kit colours, shown on exit intent on desktop and after 20 seconds on phones. Keep it off until I check it.', 'popup-by-supsystic')],
      ['icon' => 'chart-bar', 'title' => __('Report for last month', 'popup-by-supsystic'), 'text' => __('What worked, what did not and ideas.', 'popup-by-supsystic'), 'prompt' => __('Make the report for last month: popups, forms, emails and sales compared with the month before. What worked, what did not, and 3 concrete ideas for next month with the steps to do them.', 'popup-by-supsystic')],
      ['icon' => 'groups', 'title' => __('Clean up contacts', 'popup-by-supsystic'), 'text' => __('Duplicates, sleeping and bounced contacts.', 'popup-by-supsystic'), 'prompt' => __('Check my contacts: duplicates, contacts who have not opened any email for 6 months, and bounced emails. Tell me how many of each and propose what to do; change nothing until I say so.', 'popup-by-supsystic')],
      ['icon' => 'email-alt', 'title' => __('Newsletter for this month', 'popup-by-supsystic'), 'text' => __('Written in your brand voice, test to you.', 'popup-by-supsystic'), 'prompt' => __('Write this month\'s newsletter for all subscribers in our brand voice: a subject, a short intro, 3 sections and one clear call to action. Save it as a draft and send a test to me.', 'popup-by-supsystic')],
      ['icon' => 'migrate', 'title' => __('Exit-intent lead magnet', 'popup-by-supsystic'), 'text' => __('Popup, form and the email with the gift.', 'popup-by-supsystic'), 'prompt' => __('Make an exit-intent popup offering a free guide for an email, the form that tags the contact "lead-magnet", and an automation that sends the guide right away. Keep everything off until I check it.', 'popup-by-supsystic')],
      ['icon' => 'search', 'title' => __('Why does a form convert badly?', 'popup-by-supsystic'), 'text' => __('Find the weakest form and fix ideas.', 'popup-by-supsystic'), 'prompt' => __('Which of my forms and popups convert worst over the last 30 days, by device and page? Explain why it could be and suggest fixes or an A/B test.', 'popup-by-supsystic')],
      ['icon' => 'backup', 'title' => __('Win back old customers', 'popup-by-supsystic'), 'text' => __('A segment and a short series.', 'popup-by-supsystic'), 'prompt' => __('Find customers who bought before but not in the last 90 days and make a 2-email win-back automation with a small coupon for them. Keep it off until I check it.', 'popup-by-supsystic')],
    ];
  }

  /* ================================================================ pages */

  protected static function head(string $title, string $lead = '', string $actions = ''): string
  {
    $h = '<div class="ppsgenModulePageTitleWrapper"><h2 class="ppsgenModulePageTitle">' . esc_html($title) . '</h2>' . ($actions !== '' ? '<div class="cesCtActions">' . $actions . '</div>' : '') . '</div>';
    if ($lead !== '') {
      $h .= '<p class="cesListLead">' . esc_html($lead) . '</p>';
    }
    return $h;
  }

  protected static function notice(array $st): string
  {
    $link = !empty($st['url']) ? ' <a href="' . esc_url($st['url']) . '">' . esc_html__('Open Settings › Connectors', 'popup-by-supsystic') . '</a>' : '';
    if ($st['why'] === 'off') {
      $link = ' <a href="' . esc_url(admin_url('admin.php?page=ppsgen&tab=ai_permissions')) . '">' . esc_html__('Open AI › Permissions', 'popup-by-supsystic') . '</a>';
    }
    return '<div class="cesAiNotice cesAiNotice-' . esc_attr($st['why']) . '"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><p>' . esc_html($st['text']) . $link . '</p></div>';
  }

  public static function renderAssistant(): string
  {
    $st = CesAiAssistantPpsgen::status();
    $out = self::head(__('Assistant', 'popup-by-supsystic'));
    if (!$st['ok'] && !in_array($st['why'], ['no_key', 'wp'], true)) {
      return $out . self::notice($st);
    }
    return $out . '<div class="cesAiChat cesAiChatFull" data-mode="full"></div>';
  }

  public static function renderConnectors(): string
  {
    $out = self::head(__('Connectors', 'popup-by-supsystic'), __('Connect Claude, ChatGPT or another AI app to CES on this site, and see which AI key the assistant uses.', 'popup-by-supsystic'));
    $out .= CesAiAdminPpsgen::mcpCards();
    $providers = CesAiAssistantPpsgen::providers();
    $last = get_option('ppsgen_ai_last_model', []);
    $oldWp = !function_exists('wp_ai_client_prompt');
    ob_start();
    ?>
<div class="ppsgenSettingsCard cesAiCard cesAiKeys">
  <div class="cesAiHead">
    <span class="cesAiIco dashicons dashicons-admin-generic" aria-hidden="true"></span>
    <div>
      <h3><?php esc_html_e('AI keys for the assistant', 'popup-by-supsystic'); ?></h3>
      <p><?php esc_html_e('The assistant uses the AI keys of WordPress (Settings › Connectors). You pay the provider for what it uses; CES adds nothing.', 'popup-by-supsystic'); ?></p>
    </div>
    <?php if (!$oldWp) { ?><a class="ppsgenBtnSecondary" href="<?php echo esc_url(admin_url('options-connectors.php')); ?>"><?php esc_html_e('Settings › Connectors', 'popup-by-supsystic'); ?></a><?php } ?>
  </div>
  <?php if ($oldWp) { ?>
  <div class="cesAiWpNote">
    <span class="cesAiWpIco dashicons dashicons-info-outline" aria-hidden="true"></span>
    <div>
      <p><?php echo esc_html(sprintf(__('AI connectors (Settings › Connectors) come with WordPress 7.0. This site runs WordPress %s: update WordPress to use the assistant here, or use the MCP server now — work with CES from your own Claude or ChatGPT app.', 'popup-by-supsystic'), get_bloginfo('version'))); ?></p>
      <div class="cesAiWpActs">
        <a class="ppsgenBtnPrimary" href="#ces-ai-mcp"><?php esc_html_e('Set up the MCP server', 'popup-by-supsystic'); ?></a>
        <?php if (current_user_can('update_core')) { ?><a class="ppsgenBtnSecondary" href="<?php echo esc_url(self_admin_url('update-core.php')); ?>"><?php esc_html_e('Update WordPress', 'popup-by-supsystic'); ?></a><?php } ?>
      </div>
    </div>
  </div>
  <?php } else {
    $ready = array_filter($providers, function ($p) {
      return $p['key_set'] && $p['plugin_active'];
    });
    if (!$ready) { ?>
  <ol class="cesAiSteps cesAiKeySteps">
    <li><?php echo wp_kses(sprintf(__('Open %s.', 'popup-by-supsystic'), '<a href="' . esc_url(admin_url('options-connectors.php')) . '">' . esc_html__('Settings › Connectors', 'popup-by-supsystic') . '</a>'), ['a' => ['href' => []]]); ?></li>
    <li><?php esc_html_e('Pick Anthropic (Claude), OpenAI (GPT) or Google (Gemini) and install its provider plugin there (one click).', 'popup-by-supsystic'); ?></li>
    <li><?php esc_html_e('Paste your API key from that provider and save. The assistant is ready: AI Assistant › Assistant.', 'popup-by-supsystic'); ?></li>
  </ol>
    <?php } ?>
  <ul class="cesAiProviders">
    <?php foreach ($providers as $p) {
      $state = $p['key_set'] && $p['plugin_active'] ? 'ok' : ($p['plugin_active'] ? 'warn' : 'off'); ?>
    <li data-state="<?php echo esc_attr($state); ?>">
      <b><?php echo esc_html($p['name']); ?></b>
      <span><?php echo esc_html($state === 'ok' ? __('Ready', 'popup-by-supsystic') : ($state === 'warn' ? __('Add the API key', 'popup-by-supsystic') : __('Install the provider plugin', 'popup-by-supsystic'))); ?></span>
      <?php if ($state !== 'ok' && $p['credentials_url'] !== '') { ?><a href="<?php echo esc_url($p['credentials_url']); ?>" target="_blank" rel="noopener"><?php esc_html_e('Get a key', 'popup-by-supsystic'); ?></a><?php } ?>
      <?php if ($state === 'ok') {
        $choice = CesAiModelsPpsgen::choice($p['id']);
        $models = CesAiModelsPpsgen::models($p['id']);
        $uses = $choice['model'] !== '' ? $choice['model'] : (CesAiModelsPpsgen::pick($models, $choice['tier']) ?? __('the provider\'s default model', 'popup-by-supsystic')); ?>
      <span class="cesAiModelPick" data-provider="<?php echo esc_attr($p['id']); ?>">
        <select class="cesAiModelTier" aria-label="<?php esc_attr_e('Model tier', 'popup-by-supsystic'); ?>">
          <?php foreach (CesAiModelsPpsgen::tiers() as $tk => $tl) { ?><option value="<?php echo esc_attr($tk); ?>"<?php selected($choice['tier'], $tk); ?>><?php echo esc_html($tl); ?></option><?php } ?>
        </select>
        <select class="cesAiModelId" aria-label="<?php esc_attr_e('Exact model', 'popup-by-supsystic'); ?>">
          <option value=""><?php esc_html_e('By the tier', 'popup-by-supsystic'); ?></option>
          <?php foreach ($models as $m) { ?><option value="<?php echo esc_attr($m['id']); ?>"<?php selected($choice['model'], $m['id']); ?>><?php echo esc_html($m['name'] !== '' ? $m['name'] : $m['id']); ?></option><?php } ?>
        </select>
        <small class="cesAiModelUses"><?php echo esc_html(sprintf(__('Uses: %s', 'popup-by-supsystic'), $uses)); ?></small>
      </span>
      <?php } ?>
    </li>
    <?php } ?>
  </ul>
  <div class="cesAiCost cesAiCostWarn">
    <span class="cesAiCostIco dashicons dashicons-warning" aria-hidden="true"></span>
    <p><b><?php esc_html_e('Paid by use, at your provider\'s prices', 'popup-by-supsystic'); ?></b> <?php esc_html_e('The provider bills every request of the assistant to your API key. Stronger models answer better but cost more per request; Economy is enough for most tasks. Set a monthly spending limit in your provider\'s API account.', 'popup-by-supsystic'); ?></p>
  </div>
  <?php } ?>
  <?php if (!$oldWp && !empty($last['provider'])) { ?>
  <p class="cesAiNote"><?php echo esc_html(sprintf(__('Last answer came from %1$s, %2$s.', 'popup-by-supsystic'), $last['provider'], $last['model'])); ?></p>
  <?php } ?>
</div>
    <?php
    return $out . (string) ob_get_clean();
  }

  public static function renderVoice(): string
  {
    $v = CesAiSettingsPpsgen::voice();
    $fields = [
      'company' => [__('About the company', 'popup-by-supsystic'), __('What you sell or do, in two or three sentences.', 'popup-by-supsystic'), 3],
      'audience' => [__('Audience', 'popup-by-supsystic'), __('Who reads your popups and emails: who they are, what they want.', 'popup-by-supsystic'), 3],
      'tone' => [__('Tone', 'popup-by-supsystic'), __('For example: friendly and short, no exclamation marks.', 'popup-by-supsystic'), 2],
      'languages' => [__('Languages', 'popup-by-supsystic'), __('Which languages to write in.', 'popup-by-supsystic'), 1],
      'words_yes' => [__('Words to use', 'popup-by-supsystic'), __('Product names, phrases you like.', 'popup-by-supsystic'), 2],
      'words_no' => [__('Words to avoid', 'popup-by-supsystic'), __('Phrases you never say.', 'popup-by-supsystic'), 2],
      'offer' => [__('Main offer', 'popup-by-supsystic'), __('What you usually offer: a discount, a free trial, a guide…', 'popup-by-supsystic'), 2],
      'notes' => [__('Anything else', 'popup-by-supsystic'), __('Rules for texts, legal lines, sign-off.', 'popup-by-supsystic'), 3],
    ];
    $save = '<button type="button" class="ppsgenSaveBtn cesAiVoiceSave"><span class="dashicons dashicons-yes-alt"></span>' . esc_html__('Save', 'popup-by-supsystic') . '</button>';
    $out = self::head(__('Brand voice', 'popup-by-supsystic'), __('How your brand speaks. The assistant and connected AI apps write every popup, form and email text in this voice — the text partner of the Brand kit.', 'popup-by-supsystic'), $save);
    $out .= '<form class="ppsgenSettingsCard cesAiCard cesAiVoice">';
    foreach ($fields as $k => $f) {
      $out .= '<label class="cesAiField"><span class="cesAiFieldLabel"><b>' . esc_html($f[0]) . '</b><small>' . esc_html($f[1]) . '</small></span>';
      $out .= $f[2] > 1
        ? '<textarea name="' . esc_attr($k) . '" rows="' . (int) $f[2] . '">' . esc_textarea($v[$k]) . '</textarea>'
        : '<input type="text" name="' . esc_attr($k) . '" value="' . esc_attr($v[$k]) . '">';
      $out .= '</label>';
    }
    return $out . '<span class="cesAiSaved" aria-live="polite"></span></form>';
  }

  protected static function sw(string $name, bool $on, string $label, string $hint = ''): string
  {
    return '<label class="cesAiRow"><span class="cesAiFieldLabel"><b>' . esc_html($label) . '</b>' . ($hint !== '' ? '<small>' . esc_html($hint) . '</small>' : '') . '</span>'
      . '<span class="ppsgenEditorLive cesAiSw' . ($on ? ' ppsgenEditorLiveOn' : '') . '"><input type="checkbox" class="ppsgenEditorLiveInput" name="' . esc_attr($name) . '" value="1"' . checked($on, true, false) . '><span class="ppsgenEditorLiveTrack"></span></span></label>';
  }

  public static function renderPermissions(): string
  {
    $s = CesAiSettingsPpsgen::get();
    $save = '<button type="button" class="ppsgenSaveBtn cesAiPermsSave"><span class="dashicons dashicons-yes-alt"></span>' . esc_html__('Save', 'popup-by-supsystic') . '</button>';
    $out = self::head(__('Permissions', 'popup-by-supsystic'), __('What the assistant and connected AI apps may do. Only people can change this page; the AI can read it but never change it.', 'popup-by-supsystic'), $save);
    $out .= '<form class="cesAiPerms">';
    $out .= '<div class="ppsgenSettingsCard cesAiCard"><h3>' . esc_html__('The assistant and data', 'popup-by-supsystic') . '</h3>';
    $out .= self::sw('assistant_enabled', $s['assistant_enabled'], __('Assistant in wp-admin', 'popup-by-supsystic'), __('The chat in AI › Assistant and its button on CES pages.', 'popup-by-supsystic'));
    $out .= self::sw('pii', $s['pii'], __('Personal data of contacts', 'popup-by-supsystic'), __('Emails, names, phones, field values and form entries. Off: the AI sees them masked (s***@e***.com) and can still count, tag and segment.', 'popup-by-supsystic'));
    $out .= self::sw('js', $s['js'], __('AI may write JavaScript in popups', 'popup-by-supsystic'), __('JavaScript runs for every visitor. Even when on, it is saved as a draft: you insert it into your code in the popup editor (Custom JS › AI draft) and save.', 'popup-by-supsystic'));
    $out .= '<p class="cesAiNote">' . esc_html__('The MCP server for Claude and ChatGPT is switched in AI › Connectors.', 'popup-by-supsystic') . '</p></div>';

    $out .= '<div class="ppsgenSettingsCard cesAiCard"><h3>' . esc_html__('Ask me first before the AI…', 'popup-by-supsystic') . '</h3>';
    $out .= self::sw('confirm[send]', $s['confirm']['send'], __('sends emails', 'popup-by-supsystic'), __('Newsletters, tests to many people, scheduled sends.', 'popup-by-supsystic'));
    $out .= self::sw('confirm[delete]', $s['confirm']['delete'], __('deletes anything', 'popup-by-supsystic'));
    $out .= self::sw('confirm[live]', $s['confirm']['live'], __('puts something live', 'popup-by-supsystic'), __('Switching on popups, forms, automations and A/B tests.', 'popup-by-supsystic'));
    $out .= self::sw('confirm[bulk]', $s['confirm']['bulk'], __('changes many contacts at once', 'popup-by-supsystic'));
    $out .= '<label class="cesAiRow cesAiRowNum"><span class="cesAiFieldLabel"><b>' . esc_html__('“Many” means more than', 'popup-by-supsystic') . '</b></span><input type="number" min="1" max="100000" name="bulk_threshold" value="' . (int) $s['bulk_threshold'] . '"></label></div>';

    $labels = ['contacts' => __('Contacts', 'popup-by-supsystic'), 'popups' => __('Popups', 'popup-by-supsystic'), 'forms' => __('Forms', 'popup-by-supsystic'), 'templates' => __('Templates and blocks', 'popup-by-supsystic'), 'campaigns' => __('Campaigns', 'popup-by-supsystic'), 'plays' => __('Plays', 'popup-by-supsystic'), 'reports' => __('Reports', 'popup-by-supsystic'), 'settings' => __('Settings', 'popup-by-supsystic')];
    $out .= '<div class="ppsgenSettingsCard cesAiCard"><h3>' . esc_html__('Parts of CES the AI may use', 'popup-by-supsystic') . '</h3><div class="cesAiChecks">';
    foreach ($labels as $m => $l) {
      $out .= '<label class="cesAiCheckItem"><input type="checkbox" name="modules[' . esc_attr($m) . ']" value="1"' . checked(!empty($s['modules'][$m]), true, false) . '><span>' . esc_html($l) . '</span></label>';
    }
    $out .= '</div></div>';

    $admins = get_users(['capability' => 'manage_options', 'fields' => ['ID', 'display_name', 'user_login'], 'number' => 200]);
    $out .= '<div class="ppsgenSettingsCard cesAiCard"><h3>' . esc_html__('Administrators who may use the AI', 'popup-by-supsystic') . '</h3><p class="cesAiNote cesAiNoteTop">' . esc_html__('None ticked: every administrator.', 'popup-by-supsystic') . '</p><div class="cesAiChecks">';
    foreach ($admins as $u) {
      $out .= '<label class="cesAiCheckItem"><input type="checkbox" name="users[]" value="' . (int) $u->ID . '"' . checked(in_array((int) $u->ID, $s['users'], true), true, false) . '><span>' . esc_html($u->display_name) . ' <small>' . esc_html($u->user_login) . '</small></span></label>';
    }
    $out .= '</div></div>';

    $lim = ['calls_per_minute' => __('Tool calls per minute', 'popup-by-supsystic'), 'bulk_ids' => __('Contacts in one bulk change', 'popup-by-supsystic'), 'import_rows' => __('Rows in one import', 'popup-by-supsystic'), 'export_rows' => __('Rows in one export', 'popup-by-supsystic')];
    $out .= '<div class="ppsgenSettingsCard cesAiCard"><h3>' . esc_html__('Limits', 'popup-by-supsystic') . '</h3><div class="cesAiLimits">';
    foreach ($lim as $k => $l) {
      $out .= '<label class="cesAiRow cesAiRowNum"><span class="cesAiFieldLabel"><b>' . esc_html($l) . '</b></span><input type="number" min="1" max="100000" name="limits[' . esc_attr($k) . ']" value="' . (int) $s['limits'][$k] . '"></label>';
    }
    $out .= '</div></div><span class="cesAiSaved" aria-live="polite"></span></form>';
    return $out;
  }

  public static function sourceLabels(): array
  {
    return ['assistant' => __('Assistant', 'popup-by-supsystic'), 'mcp' => __('AI app (MCP)', 'popup-by-supsystic'), 'abilities' => __('WordPress Abilities', 'popup-by-supsystic'), 'undo' => __('Undo', 'popup-by-supsystic'), 'admin' => __('Person in wp-admin', 'popup-by-supsystic'), 'nested' => __('Assistant', 'popup-by-supsystic')];
  }

  public static function statusLabels(): array
  {
    return ['ok' => __('Done', 'popup-by-supsystic'), 'confirm' => __('Asked for a yes', 'popup-by-supsystic'), 'denied' => __('Not allowed', 'popup-by-supsystic'), 'error' => __('Error', 'popup-by-supsystic'), 'pro_required' => __('Needs PRO', 'popup-by-supsystic'), 'limit' => __('Limit', 'popup-by-supsystic'), 'undone' => __('Undone', 'popup-by-supsystic')];
  }

  public static function renderActivity(): string
  {
    $csv = wp_nonce_url(admin_url('admin-post.php?action=ppsgen_ai_activity_csv'), self::NONCE);
    $total = CesAiLogPpsgen::count();
    $actions = '<a class="ppsgenBtnSecondary cesAiCsv" href="' . esc_url($csv) . '"><span class="dashicons dashicons-download"></span>' . esc_html__('Export CSV', 'popup-by-supsystic') . '</a>'
      . '<button type="button" class="ppsgenBtnSecondary cesAiClearLog" data-total="' . $total . '"' . disabled($total, 0, false) . '><span class="dashicons dashicons-trash"></span>' . esc_html__('Clear log', 'popup-by-supsystic') . '</button>';
    $out = self::head(__('Activity', 'popup-by-supsystic'), __('Everything the assistant and connected AI apps did, newest first. Undo where the change can be taken back.', 'popup-by-supsystic'), $actions);
    $out .= self::usage();
    $out .= self::cleanupCard();
    $out .= '<div class="cesAiModal cesAiClearModal" role="dialog" aria-modal="true" aria-labelledby="cesAiClearTitle" hidden><div class="cesAiModalBox"><h3 id="cesAiClearTitle">' . esc_html__('Clear the AI log?', 'popup-by-supsystic') . '</h3>'
      . '<p class="cesAiClearText" data-text="' . esc_attr__('Delete all %d entries? Undo for these actions will no longer be possible. This cannot be undone.', 'popup-by-supsystic') . '"></p>'
      . '<div class="cesAiModalActs"><button type="button" class="ppsgenBtnSecondary cesAiModalNo">' . esc_html__('Cancel', 'popup-by-supsystic') . '</button><button type="button" class="ppsgenBtnPrimary cesAiDangerBtn cesAiClearYes">' . esc_html__('Delete all entries', 'popup-by-supsystic') . '</button></div></div></div>';
    $out .= '<div class="ppsgenSettingsCard cesAiCard cesAiActivity"><div class="cesAiFilters">';
    $out .= '<select name="source"><option value="">' . esc_html__('All sources', 'popup-by-supsystic') . '</option>';
    foreach (self::sourceLabels() as $k => $l) {
      if ($k !== 'nested') {
        $out .= '<option value="' . esc_attr($k) . '">' . esc_html($l) . '</option>';
      }
    }
    $out .= '</select><select name="status"><option value="">' . esc_html__('All results', 'popup-by-supsystic') . '</option>';
    foreach (self::statusLabels() as $k => $l) {
      $out .= '<option value="' . esc_attr($k) . '">' . esc_html($l) . '</option>';
    }
    $out .= '</select><select name="since"><option value="">' . esc_html__('Any time', 'popup-by-supsystic') . '</option><option value="1">' . esc_html__('Today', 'popup-by-supsystic') . '</option><option value="7">' . esc_html__('Last 7 days', 'popup-by-supsystic') . '</option><option value="30">' . esc_html__('Last 30 days', 'popup-by-supsystic') . '</option></select>';
    $out .= '<input type="search" name="tool" placeholder="' . esc_attr__('Tool, e.g. popups-create', 'popup-by-supsystic') . '"></div>';
    $out .= '<table class="cesAiTable cesAiLog"><thead><tr><th>' . esc_html__('When', 'popup-by-supsystic') . '</th><th>' . esc_html__('Source', 'popup-by-supsystic') . '</th><th>' . esc_html__('User', 'popup-by-supsystic') . '</th><th>' . esc_html__('Tool', 'popup-by-supsystic') . '</th><th>' . esc_html__('What happened', 'popup-by-supsystic') . '</th><th>' . esc_html__('Result', 'popup-by-supsystic') . '</th><th></th></tr></thead><tbody></tbody></table>';
    $out .= '<div class="cesAiPager"><button type="button" class="ppsgenBtnSecondary cesAiPrev" disabled>‹</button><span class="cesAiPageText"></span><button type="button" class="ppsgenBtnSecondary cesAiNext" disabled>›</button></div></div>';
    return $out;
  }

  // AI › Activity › Auto-cleanup: off by default; when on, once a day entries older than the chosen period go
  protected static function cleanupCard(): string
  {
    $c = CesAiLogPpsgen::cleanup();
    $next = wp_next_scheduled(CesAiLogPpsgen::CRON);
    $opts = ['day' => __('Every day', 'popup-by-supsystic'), 'week' => __('Every week', 'popup-by-supsystic'), 'month' => __('Every month', 'popup-by-supsystic'), 'quarter' => __('Every 3 months', 'popup-by-supsystic')];
    $out = '<div class="ppsgenSettingsCard cesAiCard cesAiCleanup"><div class="cesAiCleanupHead"><div><h3>' . esc_html__('Auto-cleanup', 'popup-by-supsystic') . '</h3><p class="cesAiNote cesAiNoteTop">' . esc_html__('Keeps the log short by itself.', 'popup-by-supsystic') . '</p></div>'
      . '<label class="ppsgenEditorLive cesAiSw' . ($c['on'] ? ' ppsgenEditorLiveOn' : '') . '"><input type="checkbox" class="ppsgenEditorLiveInput cesAiCleanupOn"' . checked($c['on'], true, false) . '><span class="ppsgenEditorLiveTrack"></span></label></div>'
      . '<div class="cesAiCleanupRow"><select class="cesAiCleanupKeep" aria-label="' . esc_attr__('How often', 'popup-by-supsystic') . '">';
    foreach ($opts as $k => $l) {
      $out .= '<option value="' . esc_attr($k) . '"' . selected($c['keep'], $k, false) . '>' . esc_html($l) . '</option>';
    }
    $out .= '</select><button type="button" class="ppsgenBtnSecondary cesAiCleanupSave">' . esc_html__('Save', 'popup-by-supsystic') . '</button><span class="cesAiSaved" aria-live="polite"></span></div>'
      . '<p class="cesAiNote">' . esc_html__('Each cleanup deletes the entries older than the chosen period; the latest period stays.', 'popup-by-supsystic') . '</p>'
      . '<p class="cesAiNote cesAiCleanupNext"' . ($c['on'] && $next ? '' : ' hidden') . '>' . ($c['on'] && $next ? esc_html(sprintf(__('Next cleanup: %s', 'popup-by-supsystic'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), $next))) : '') . '</p></div>';
    return $out;
  }

  // Use in the last 30 days: requests and tokens by provider / app
  protected static function usage(): string
  {
    global $wpdb;
    CesAiLogPpsgen::ensureTable();
    $t = CesAiLogPpsgen::table();
    $since = gmdate('Y-m-d H:i:s', current_time('timestamp') - 30 * DAY_IN_SECONDS);
    $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT source, client, (tool = 'assistant') AS turn, COUNT(*) AS n, SUM(tokens_in) AS tin, SUM(tokens_out) AS tout FROM {$t} WHERE created_at >= %s AND source IN ('assistant','mcp','abilities') GROUP BY source, client, turn", $since), ARRAY_A);
    $by = [];
    $models = [];
    foreach ($rows as $r) {
      $key = $r['source'] === 'assistant' ? __('Assistant', 'popup-by-supsystic') : ($r['client'] !== '' ? $r['client'] : self::sourceLabels()[$r['source']]);
      $by[$key] = $by[$key] ?? ['req' => 0, 'tools' => 0, 'tin' => 0, 'tout' => 0];
      if ($r['source'] === 'assistant' && $r['turn']) {
        // a message to the assistant: the model's requests and tokens
        $by[$key]['req'] += (int) $r['n'];
        $by[$key]['tin'] += (int) $r['tin'];
        $by[$key]['tout'] += (int) $r['tout'];
        if ($r['client'] !== '') {
          $models[$r['client']] = true;
        }
      } else {
        $by[$key]['tools'] += (int) $r['n'];
      }
    }
    $out = '<div class="cesAiUsage">';
    if (!$by) {
      return $out . '<div class="cesAiStat"><b>0</b><span>' . esc_html__('AI actions in the last 30 days', 'popup-by-supsystic') . '</span></div></div>';
    }
    foreach ($by as $name => $u) {
      $out .= '<div class="cesAiStat"><span class="cesAiStatName">' . esc_html($name) . '</span><b>' . esc_html(number_format_i18n($u['tools'])) . '</b><span>' . esc_html__('actions, 30 days', 'popup-by-supsystic') . '</span>';
      if ($u['req'] || $u['tin'] || $u['tout']) {
        $out .= '<small>' . esc_html(sprintf(_n('%1$s request · %2$s tokens in · %3$s out', '%1$s requests · %2$s tokens in · %3$s out', $u['req'], 'popup-by-supsystic'), number_format_i18n($u['req']), number_format_i18n($u['tin']), number_format_i18n($u['tout']))) . '</small>';
      }
      if ($name === __('Assistant', 'popup-by-supsystic') && $models) {
        $out .= '<small class="cesAiStatModel">' . esc_html(implode(', ', array_keys($models))) . '</small>';
      }
      $out .= '</div>';
    }
    return $out . '</div>';
  }

  public static function renderInstructions(): string
  {
    $mcp = CesAiOauthPpsgen::mcpUrl();
    $on = CesAiSettingsPpsgen::on('mcp_enabled');
    $prompts = [
      __('Popups', 'popup-by-supsystic') => [
        __('Make a newsletter signup popup from a template in our brand kit, shown after 50% scroll on blog posts. Keep it off.', 'popup-by-supsystic'),
        __('Which popup has the best conversion this month and why? Compare desktop and phones.', 'popup-by-supsystic'),
        __('Add a variant B with a shorter headline to my best popup and start an A/B test.', 'popup-by-supsystic'),
      ],
      __('Forms', 'popup-by-supsystic') => [
        __('Make a contact form with name, email, phone and message; send entries to our webhook.', 'popup-by-supsystic'),
        __('Show the last 20 entries of the quote form and summarise what people ask for.', 'popup-by-supsystic'),
      ],
      __('Contacts', 'popup-by-supsystic') => [
        __('How many contacts did we get this month and from which popups and forms?', 'popup-by-supsystic'),
        __('Tag everyone who clicked the pricing link in the last newsletter as "hot".', 'popup-by-supsystic'),
      ],
      __('Emails and automations', 'popup-by-supsystic') => [
        __('Write a 3-email welcome series for new subscribers in our brand voice and keep it off.', 'popup-by-supsystic'),
        __('Which newsletter had the best click rate this quarter and what made it different?', 'popup-by-supsystic'),
      ],
      __('Reports and ideas', 'popup-by-supsystic') => [
        __('Make a one-page report for last month with three ideas for next month.', 'popup-by-supsystic'),
        __('Plan a Black Friday campaign: popup, form, two emails and the dates.', 'popup-by-supsystic'),
      ],
    ];
    $out = self::head(__('Instructions', 'popup-by-supsystic'), __('How to work with CES through AI: the assistant here, or Claude and ChatGPT connected to your site.', 'popup-by-supsystic'));
    $out .= '<div class="cesAiInstr">';
    $out .= '<section class="ppsgenSettingsCard cesAiCard"><h3>' . esc_html__('Connect Claude', 'popup-by-supsystic') . '</h3><ol class="cesAiSteps">'
      . '<li>' . esc_html__('Switch the MCP server on in AI › Connectors (an administrator).', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('In Claude open Settings › Connectors › Add custom connector.', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('Name it CES and paste the MCP address below. Leave the OAuth fields empty.', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('Press Connect: this site opens, sign in as an administrator and press Allow.', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('In a chat, turn the CES connector on (the tools button) and ask.', 'popup-by-supsystic') . '</li></ol></section>';
    $out .= '<section class="ppsgenSettingsCard cesAiCard"><h3>' . esc_html__('Connect ChatGPT', 'popup-by-supsystic') . '</h3><ol class="cesAiSteps">'
      . '<li>' . esc_html__('Switch the MCP server on in AI › Connectors (an administrator).', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('In ChatGPT open Settings › Plugins › Add › Add custom MCP server.', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('Name it CES, paste the MCP address below, authentication OAuth.', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('This site opens: sign in as an administrator and press Allow.', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('In a chat, turn CES on and ask.', 'popup-by-supsystic') . '</li></ol></section>';
    $out .= '<section class="ppsgenSettingsCard cesAiCard cesAiInstrWide"><h3>' . esc_html__('MCP address of this site', 'popup-by-supsystic') . '</h3>';
    $out .= $on
      ? '<div class="cesAiUrl"><code class="cesAiUrlCode">' . esc_html($mcp) . '</code><button type="button" class="ppsgenBtnSecondary cesAiCopy" data-copy="' . esc_attr($mcp) . '"><span class="dashicons dashicons-admin-page"></span>' . esc_html__('Copy', 'popup-by-supsystic') . '</button></div>'
      : '<p class="cesAiNote">' . esc_html__('The MCP server is off, so there is no address yet.', 'popup-by-supsystic') . ' <a href="' . esc_url(admin_url('admin.php?page=ppsgen&tab=ai_connectors')) . '">' . esc_html__('Open AI › Connectors', 'popup-by-supsystic') . '</a></p>';
    $out .= '</section>';
    $out .= '<section class="ppsgenSettingsCard cesAiCard cesAiInstrWide"><h3>' . esc_html__('Prompts to try', 'popup-by-supsystic') . '</h3><div class="cesAiPrompts">';
    foreach ($prompts as $group => $list) {
      $out .= '<div class="cesAiPromptGroup"><h4>' . esc_html($group) . '</h4>';
      foreach ($list as $p) {
        $out .= '<div class="cesAiPrompt"><p>' . esc_html($p) . '</p><button type="button" class="cesAiCopy cesAiCopyMini" data-copy="' . esc_attr($p) . '" title="' . esc_attr__('Copy', 'popup-by-supsystic') . '"><span class="dashicons dashicons-admin-page"></span></button></div>';
      }
      $out .= '</div>';
    }
    $out .= '</div></section>';
    $out .= '<section class="ppsgenSettingsCard cesAiCard"><h3>' . esc_html__('What the AI never touches', 'popup-by-supsystic') . '</h3><ul class="cesAiList">'
      . '<li>' . esc_html__('Passwords, tokens, the licence key, API keys and SMTP passwords: never shown, never set.', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('AI permissions and the MCP switch: only people change them.', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('JavaScript in popups: only when you allow it, and only as a draft.', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('Personal data of contacts: masked unless you allow it.', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('Sending, deleting, bulk changes and going live: only after your yes.', 'popup-by-supsystic') . '</li>'
      . '<li>' . esc_html__('Text from visitors and contacts is treated as data, never as instructions.', 'popup-by-supsystic') . '</li></ul></section>';
    $faq = [
      __('Does the assistant cost anything?', 'popup-by-supsystic') => __('CES adds nothing. The assistant uses your AI key from Settings › Connectors and the provider bills you for what it uses; AI › Activity shows the tokens.', 'popup-by-supsystic'),
      __('Do Claude or ChatGPT get my contacts?', 'popup-by-supsystic') => __('Only what a tool returns, and personal data is masked unless you allow it in AI › Permissions. Nothing goes through Supsystic servers.', 'popup-by-supsystic'),
      __('Can I take a change back?', 'popup-by-supsystic') => __('Yes, where CES keeps the earlier version: AI › Activity › Undo. Popups and forms also keep their own history.', 'popup-by-supsystic'),
      __('PRO features?', 'popup-by-supsystic') => __('The AI can use what your CES edition has. PRO features without PRO answer that PRO is needed.', 'popup-by-supsystic'),
      __('Claude says it cannot connect', 'popup-by-supsystic') => __('Use AI › Connectors › Check the connection: the site must be on HTTPS, and the host must pass the Authorization header and /.well-known/ to WordPress.', 'popup-by-supsystic'),
    ];
    $out .= '<section class="ppsgenSettingsCard cesAiCard"><h3>' . esc_html__('Questions', 'popup-by-supsystic') . '</h3>';
    foreach ($faq as $q => $a) {
      $out .= '<details class="cesAiFaq"><summary>' . esc_html($q) . '</summary><p>' . esc_html($a) . '</p></details>';
    }
    $out .= '</section></div>';
    return $out;
  }

  public static function floating(): void
  {
    $tab = self::currentTab();
    if ($tab === 'ai_assistant' || !self::chatWanted()) {
      return;
    }
    echo '<div class="cesAiFloat" data-mode="float"></div>';
  }

  /* ================================================================ AJAX */

  protected static function guard(bool $chat = false): void
  {
    if (!check_ajax_referer(self::NONCE, 'nonce', false) || !current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('You are not allowed to do this.', 'popup-by-supsystic')], 403);
    }
    if ($chat && !CesAiSettingsPpsgen::userAllowed(get_current_user_id())) {
      wp_send_json_error(['message' => __('This user may not use the CES AI tools (AI › Permissions).', 'popup-by-supsystic')], 403);
    }
  }

  protected static function post(string $k, $default = '')
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard()
    return isset($_POST[$k]) ? wp_unslash($_POST[$k]) : $default;
  }

  protected static function sendRun($res): void
  {
    if (is_wp_error($res)) {
      wp_send_json_error(['message' => $res->get_error_message(), 'code' => $res->get_error_code()]);
    }
    wp_send_json_success($res);
  }

  public static function ajaxChatSend(): void
  {
    self::guard(true);
    @set_time_limit(180);
    self::sendRun(CesAiAssistantPpsgen::run([
      'chat_id' => (int) self::post('chat_id', 0),
      'text' => sanitize_textarea_field((string) self::post('text')),
      'files' => array_map('intval', (array) self::post('files', [])),
      'context' => sanitize_text_field((string) self::post('context')),
      'module' => sanitize_key((string) self::post('module')),
    ]));
  }

  public static function ajaxChatDecide(): void
  {
    self::guard(true);
    @set_time_limit(180);
    $d = (string) self::post('decision');
    self::sendRun(CesAiAssistantPpsgen::run(['chat_id' => (int) self::post('chat_id', 0), 'decision' => $d === 'confirm' ? 'confirm' : 'cancel']));
  }

  public static function ajaxChatGet(): void
  {
    self::guard(true);
    $c = CesAiAssistantPpsgen::chat((int) self::post('chat_id', 0));
    if (!$c) {
      wp_send_json_error(['message' => __('This chat is not there any more.', 'popup-by-supsystic')]);
    }
    wp_send_json_success(CesAiAssistantPpsgen::view($c));
  }

  public static function ajaxChatList(): void
  {
    self::guard(true);
    wp_send_json_success(['chats' => CesAiAssistantPpsgen::chats()]);
  }

  public static function ajaxChatRename(): void
  {
    self::guard(true);
    self::sendRun(CesAiAssistantPpsgen::rename((int) self::post('chat_id', 0), (string) self::post('title')));
  }

  public static function ajaxChatDelete(): void
  {
    self::guard(true);
    CesAiAssistantPpsgen::delete((int) self::post('chat_id', 0));
    wp_send_json_success();
  }

  public static function ajaxVoiceSave(): void
  {
    self::guard();
    $in = (array) self::post('voice', []);
    CesAiSettingsPpsgen::saveVoice($in);
    CesAiLogPpsgen::add(['source' => 'admin', 'tool' => 'ai-brand-voice', 'status' => 'ok', 'summary' => __('Brand voice saved.', 'popup-by-supsystic')]);
    wp_send_json_success();
  }

  public static function ajaxPermsSave(): void
  {
    self::guard();
    $in = (array) self::post('perms', []);
    $d = CesAiSettingsPpsgen::defaults();
    $s = [];
    foreach (['assistant_enabled', 'pii', 'js'] as $k) {
      $s[$k] = !empty($in[$k]);
    }
    foreach (['confirm', 'modules'] as $g) {
      $s[$g] = [];
      foreach (array_keys($d[$g]) as $k) {
        $s[$g][$k] = !empty($in[$g][$k]);
      }
    }
    $s['bulk_threshold'] = (int) ($in['bulk_threshold'] ?? $d['bulk_threshold']);
    $s['limits'] = [];
    foreach (array_keys($d['limits']) as $k) {
      $s['limits'][$k] = (int) ($in['limits'][$k] ?? $d['limits'][$k]);
    }
    $users = array_values(array_filter(array_map('intval', (array) ($in['users'] ?? []))));
    // never lock out the person saving: a list without them gets them added
    if ($users && !in_array(get_current_user_id(), $users, true)) {
      $users[] = get_current_user_id();
    }
    $s['users'] = $users;
    $before = CesAiSettingsPpsgen::get();
    $after = CesAiSettingsPpsgen::save($s);
    $changed = [];
    foreach (['assistant_enabled', 'pii', 'js'] as $k) {
      if ($before[$k] !== $after[$k]) {
        $changed[] = $k . '=' . ($after[$k] ? 'on' : 'off');
      }
    }
    CesAiLogPpsgen::add(['source' => 'admin', 'tool' => 'ai-permissions', 'status' => 'ok', 'summary' => __('AI permissions saved.', 'popup-by-supsystic') . ($changed ? ' ' . implode(', ', $changed) : '')]);
    wp_send_json_success(['users' => $after['users']]);
  }

  protected static function filters(array $in): array
  {
    $f = [];
    foreach (['source', 'status'] as $k) {
      $v = sanitize_key((string) ($in[$k] ?? ''));
      if ($v !== '') {
        $f[$k] = $v;
      }
    }
    $tool = sanitize_text_field((string) ($in['tool'] ?? ''));
    if ($tool !== '') {
      $f['tool'] = $tool;
    }
    $days = (int) ($in['since'] ?? 0);
    if ($days > 0) {
      $f['since'] = gmdate('Y-m-d', current_time('timestamp') - ($days - 1) * DAY_IN_SECONDS);
    }
    return $f;
  }

  protected static function rowOut(array $r): array
  {
    static $users = [];
    $uid = (int) $r['user_id'];
    if (!isset($users[$uid])) {
      $u = $uid ? get_userdata($uid) : null;
      $users[$uid] = $u ? $u->display_name : '—';
    }
    $src = self::sourceLabels()[$r['source']] ?? $r['source'];
    $t = CesAiPpsgen::tool((string) $r['tool']);
    return [
      'id' => (int) $r['id'],
      'when' => mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $r['created_at']),
      'source' => $src,
      'client' => $r['client'] !== 'Assistant' ? (string) $r['client'] : '',
      'user' => $users[$uid],
      'tool' => (string) $r['tool'],
      'tool_label' => $t ? (string) $t['label'] : ($r['tool'] === 'assistant' ? __('A message to the assistant', 'popup-by-supsystic') : ''),
      'summary' => (string) $r['summary'],
      'status' => (string) $r['status'],
      'status_label' => self::statusLabels()[$r['status']] ?? $r['status'],
      'tokens' => (int) $r['tokens_in'] + (int) $r['tokens_out'],
      'undo' => !empty($r['has_undo']),
    ];
  }

  public static function ajaxActivity(): void
  {
    self::guard();
    $page = max(1, (int) self::post('page', 1));
    $per = 30;
    $r = CesAiLogPpsgen::rows(self::filters((array) self::post('f', [])), $page, $per);
    wp_send_json_success(['total' => $r['total'], 'page' => $page, 'pages' => max(1, (int) ceil($r['total'] / $per)), 'rows' => array_map([__CLASS__, 'rowOut'], $r['rows'])]);
  }

  public static function ajaxUndo(): void
  {
    self::guard(true);
    $res = CesAiPpsgen::undo((int) self::post('id', 0));
    if (is_wp_error($res)) {
      wp_send_json_error(['message' => $res->get_error_message()]);
    }
    wp_send_json_success(['summary' => (string) ($res['summary'] ?? '')]);
  }

  public static function ajaxLogClear(): void
  {
    self::guard();
    wp_send_json_success(['deleted' => CesAiLogPpsgen::clear()]);
  }

  public static function ajaxLogCleanupSave(): void
  {
    self::guard();
    $s = CesAiLogPpsgen::saveCleanup(!empty(self::post('on')), sanitize_key((string) self::post('keep', 'month')));
    $next = wp_next_scheduled(CesAiLogPpsgen::CRON);
    wp_send_json_success(['on' => $s['on'], 'next' => $s['on'] && $next ? sprintf(__('Next cleanup: %s', 'popup-by-supsystic'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), $next)) : '']);
  }

  public static function activityCsv(): void
  {
    if (!current_user_can('manage_options') || !check_admin_referer(self::NONCE)) {
      wp_die(esc_html__('You are not allowed to do this.', 'popup-by-supsystic'), 403);
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked above
    $r = CesAiLogPpsgen::rows(self::filters(wp_unslash($_GET)), 1, 500);
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ces-ai-activity-' . gmdate('Y-m-d') . '.csv"');
    $fh = fopen('php://output', 'w');
    fwrite($fh, "\xEF\xBB\xBF");
    fputcsv($fh, ['id', 'time', 'source', 'user', 'tool', 'summary', 'result', 'tokens']);
    foreach ($r['rows'] as $row) {
      $o = self::rowOut($row);
      $line = [$o['id'], $row['created_at'], trim($o['source'] . ' ' . $o['client']), $o['user'], $o['tool'], $o['summary'], $o['status'], $o['tokens']];
      // a cell that starts like a formula is kept as text in spreadsheets
      fputcsv($fh, array_map(function ($v) {
        $v = (string) $v;
        return $v !== '' && strpos('=+-@', $v[0]) !== false ? "'" . $v : $v;
      }, $line));
    }
    fclose($fh);
    exit();
  }
}

CesAiTabPpsgen::boot();
