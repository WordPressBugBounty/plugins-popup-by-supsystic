<?php
/**
 * CES AI in wp-admin: Settings › AI & MCP (Setup, above Brand kit) — the MCP server switch (off by default; on only by an
 * administrator after "What this opens"), its address, the connection check, connected apps (disconnect one / all).
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiAdminPpsgen
{
  const TAB = 'settings_ai';
  const NONCE = 'ppsgen_ai_admin';

  public static function boot(): void
  {
    add_filter('ppsgen_admin_sections', [__CLASS__, 'sections']);
    add_filter('ppsgen_module_pages', [__CLASS__, 'pages']);
    add_filter('ppsgen_module_tab', [__CLASS__, 'tabs']);
    add_filter('ppsgen_module_page_meta', [__CLASS__, 'meta']);
    add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
    foreach (['mcp_switch', 'mcp_check', 'mcp_address', 'disconnect', 'disconnect_all'] as $a) {
      add_action('wp_ajax_ppsgen_ai_' . $a, [__CLASS__, 'ajax' . str_replace(' ', '', ucwords(str_replace('_', ' ', $a)))]);
    }
    // 2.3.1: the update gave the MCP server a secret address; where AI apps were connected, administrators are told once
    add_action('admin_init', [__CLASS__, 'hideKeyNotice']);
    add_action('admin_notices', [__CLASS__, 'keyNotice']);
  }

  // "AI & MCP" in Settings › Setup right above Brand kit: Email sending, Spam protection, Classic Popup integrations,
  // AI & MCP, Brand kit, Plugin language (found by the page, so the order of the other filters does not matter)
  public static function sections($sections)
  {
    if (empty($sections['settings']['items']) || !is_array($sections['settings']['items'])) {
      return $sections;
    }
    $item = ['title' => __('AI & MCP', 'popup-by-supsystic'), 'tab' => self::TAB];
    $tabs = array_column($sections['settings']['items'], 'tab');
    $before = in_array('settings_brand', $tabs, true) ? 'settings_brand' : (in_array('settings_language', $tabs, true) ? 'settings_language' : '');
    $items = [];
    $added = false;
    foreach ($sections['settings']['items'] as $it) {
      if (!$added && $before !== '' && ($it['tab'] ?? '') === $before) {
        $items[] = $item;
        $added = true;
      }
      $items[] = $it;
      // no Brand kit nor Plugin language: first in Setup, as before
      if (!$added && $before === '' && isset($it['group']) && $it['group'] === __('Setup', 'popup-by-supsystic')) {
        $items[] = $item;
        $added = true;
      }
    }
    $sections['settings']['items'] = $items;
    return $sections;
  }

  public static function pages($pages)
  {
    $pages[self::TAB] = [__CLASS__, 'render'];
    return $pages;
  }

  public static function tabs($tabs)
  {
    $tabs[self::TAB] = 'dashboard';
    return $tabs;
  }

  public static function meta($data)
  {
    $data[self::TAB] = ['page_title' => __('AI & MCP', 'popup-by-supsystic'), 'admin_title' => __('AI & MCP', 'popup-by-supsystic'), 'menu_title' => __('AI & MCP', 'popup-by-supsystic')];
    return $data;
  }

  public static function assets(): void
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only which page is open
    if (($_GET['page'] ?? '') !== 'ppsgen' || !in_array($_GET['tab'] ?? '', [self::TAB, 'ai_connectors'], true)) {
      return;
    }
    $dir = __DIR__ . '/assets/';
    $url = PPSGEN_PLUGIN_URL . 'modules/ai/assets/';
    wp_enqueue_style('ppsgen-ai-admin', $url . 'ai-admin.css', [], PPSGEN_VERSION . '.' . (int) @filemtime($dir . 'ai-admin.css'));
    wp_enqueue_script('ppsgen-ai-admin', $url . 'ai-admin.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime($dir . 'ai-admin.js'), ['in_footer' => true]);
    wp_localize_script('ppsgen-ai-admin', 'ppsgenAiAdmin', [
      'nonce' => wp_create_nonce(self::NONCE),
      'ajax' => admin_url('admin-ajax.php'),
      't' => [
        'copied' => __('Copied', 'popup-by-supsystic'),
        'checking' => __('Checking…', 'popup-by-supsystic'),
        'error' => __('Something went wrong. Reload the page and try again.', 'popup-by-supsystic'),
        'disconnectAll' => __('Disconnect every AI app? They need to connect again (sign in and Allow).', 'popup-by-supsystic'),
        'addrBad' => __('Use 16 to 64 lowercase letters, digits or hyphens.', 'popup-by-supsystic'),
        'addrWeak' => __('Easy to guess: anyone who guesses it finds your MCP server. Use a longer mix of letters and digits, or Generate a new address.', 'popup-by-supsystic'),
        'addrGenerate' => __('Generate', 'popup-by-supsystic'),
        'addrSave' => __('Save', 'popup-by-supsystic'),
        'addrNewDone' => __('New address made. Copy it and connect your AI apps again with it.', 'popup-by-supsystic'),
        'addrOwnDone' => __('Your address is saved. Copy it and connect your AI apps again with it.', 'popup-by-supsystic'),
      ],
    ]);
  }

  public static function render(): string
  {
    return '<div class="ppsgenModulePageTitleWrapper"><h2 class="ppsgenModulePageTitle">' . esc_html__('AI & MCP', 'popup-by-supsystic') . '</h2></div>' . self::mcpCards();
  }

  // The MCP card, the connected apps and the "What this opens" window (Settings › AI & MCP and AI › Connectors)
  public static function mcpCards(): string
  {
    $on = CesAiSettingsPpsgen::on('mcp_enabled');
    $mcp = CesAiOauthPpsgen::mcpUrl();
    $base = rest_url('ces/v1/mcp/');
    ob_start();
    ?>
<div id="ces-ai-mcp" class="ppsgenSettingsCard cesAiCard cesAiMcp" data-on="<?php echo $on ? '1' : '0'; ?>">
  <div class="cesAiHead">
    <span class="cesAiIco dashicons dashicons-admin-network" aria-hidden="true"></span>
    <div>
      <h3><?php esc_html_e('MCP server', 'popup-by-supsystic'); ?></h3>
      <p><?php esc_html_e('Lets Claude, ChatGPT and other AI apps work with CES on this site — contacts, popups, forms, emails, automations and reports — after an administrator signs in and allows it.', 'popup-by-supsystic'); ?></p>
    </div>
    <label class="ppsgenEditorLive cesAiSwitch<?php echo $on ? ' ppsgenEditorLiveOn' : ''; ?>">
      <input type="checkbox" class="ppsgenEditorLiveInput cesAiMcpToggle"<?php checked($on); ?>>
      <span class="ppsgenEditorLiveTrack"></span>
      <span class="ppsgenEditorLiveText"><?php echo $on ? esc_html__('MCP server: On', 'popup-by-supsystic') : esc_html__('MCP server: Off', 'popup-by-supsystic'); ?></span>
    </label>
  </div>
  <?php if (!$on) { ?>
  <p class="cesAiNote"><?php esc_html_e('Off: the MCP address, the AI sign-in pages and the discovery files do not exist on this site.', 'popup-by-supsystic'); ?></p>
  <?php } else { ?>
  <div class="cesAiUrl">
    <span class="cesAiUrlLabel"><?php esc_html_e('MCP address', 'popup-by-supsystic'); ?></span>
    <code class="cesAiUrlCode"><?php echo esc_html($mcp); ?></code>
    <button type="button" class="ppsgenBtnSecondary cesAiCopy" data-copy="<?php echo esc_attr($mcp); ?>"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><?php esc_html_e('Copy', 'popup-by-supsystic'); ?></button>
  </div>
  <?php if (get_option(CesAiOauthPpsgen::KEY_NOTICE_OPT)) { ?>
  <p class="cesAiAddrDone cesAiAddrChanged"><?php esc_html_e('The MCP server address was changed for security', 'popup-by-supsystic'); ?> — <?php esc_html_e('connect your AI apps again with the new address (in Claude or ChatGPT: remove the old connector and add this address).', 'popup-by-supsystic'); ?> <a href="<?php echo esc_url(wp_nonce_url(add_query_arg('ppsgen_mcp_key_notice_hide', '1'), 'ppsgen_mcp_key_notice_hide')); ?>"><?php esc_html_e('Hide this message', 'popup-by-supsystic'); ?></a></p>
  <?php } ?>
  <p class="cesAiAddrDone" role="status" hidden></p>
  <div class="cesAiAddr">
    <p class="cesAiAddrText"><?php esc_html_e('The address is secret: only people who know it can find the MCP server on this site. Changing it: the AI apps connected now must be connected again with the new address.', 'popup-by-supsystic'); ?></p>
    <div class="cesAiAddrActs">
      <button type="button" class="ppsgenBtnSecondary cesAiAddrNew"><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e('Generate a new address', 'popup-by-supsystic'); ?></button>
      <button type="button" class="ppsgenBtnSecondary cesAiAddrOwnBtn" aria-expanded="false"><?php esc_html_e('Use my own address', 'popup-by-supsystic'); ?></button>
    </div>
    <div class="cesAiAddrOwn" hidden>
      <label class="cesAiAddrRow">
        <span class="cesAiAddrBase"><?php echo esc_html($base); ?></span>
        <input type="text" class="cesAiAddrInput" maxlength="<?php echo (int) CesAiOauthPpsgen::KEY_MAX; ?>" autocomplete="off" spellcheck="false" aria-label="<?php esc_attr_e('Your own end of the MCP address', 'popup-by-supsystic'); ?>">
      </label>
      <p class="cesAiAddrHint"><?php esc_html_e('Lowercase letters, digits and hyphens, 16 to 64 characters. Make it hard to guess.', 'popup-by-supsystic'); ?></p>
      <p class="cesAiAddrWarn" hidden></p>
      <button type="button" class="ppsgenBtnPrimary cesAiAddrSave"><?php esc_html_e('Save the address', 'popup-by-supsystic'); ?></button>
    </div>
  </div>
  <ol class="cesAiSteps">
    <li><?php esc_html_e('Claude: Settings › Connectors › Add custom connector — paste the address, then Connect and Allow here.', 'popup-by-supsystic'); ?></li>
    <li><?php esc_html_e('ChatGPT: Settings › Plugins › Add › Add custom MCP server — paste the address, OAuth, then Allow here.', 'popup-by-supsystic'); ?></li>
  </ol>
  <div class="cesAiCheck">
    <button type="button" class="ppsgenBtnSecondary cesAiCheckBtn"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e('Check the connection', 'popup-by-supsystic'); ?></button>
    <ul class="cesAiCheckList" hidden></ul>
  </div>
  <?php } ?>
</div>
<?php if ($on) {
  $conns = CesAiOauthPpsgen::connections(); ?>
<div class="ppsgenSettingsCard cesAiCard cesAiConns">
  <div class="cesAiConnsHead">
    <h3><?php esc_html_e('Connected AI apps', 'popup-by-supsystic'); ?></h3>
    <?php if ($conns) { ?><button type="button" class="ppsgenBtnSecondary cesAiDisconnectAll"><?php esc_html_e('Disconnect all', 'popup-by-supsystic'); ?></button><?php } ?>
  </div>
  <?php if (!$conns) { ?>
  <p class="cesAiNote"><?php esc_html_e('No AI app is connected yet.', 'popup-by-supsystic'); ?></p>
  <?php } else { ?>
  <table class="cesAiTable">
    <thead><tr><th><?php esc_html_e('App', 'popup-by-supsystic'); ?></th><th><?php esc_html_e('As user', 'popup-by-supsystic'); ?></th><th><?php esc_html_e('Connected', 'popup-by-supsystic'); ?></th><th><?php esc_html_e('Last used', 'popup-by-supsystic'); ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($conns as $c) { ?>
      <tr>
        <td><b><?php echo esc_html($c['client']); ?></b><?php if ($c['host'] !== '') { ?><span class="cesAiHost"><?php echo esc_html($c['host']); ?></span><?php } ?></td>
        <td><?php echo esc_html($c['user']); ?></td>
        <td><?php echo esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $c['since'])); ?></td>
        <td><?php echo esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $c['last_used'])); ?></td>
        <td class="cesAiActs"><button type="button" class="ppsgenBtnSecondary cesAiDisconnect" data-grant="<?php echo esc_attr($c['grant_id']); ?>"><?php esc_html_e('Disconnect', 'popup-by-supsystic'); ?></button></td>
      </tr>
    <?php } ?>
    </tbody>
  </table>
  <?php } ?>
  <div class="cesAiCost">
    <span class="cesAiCostIco dashicons dashicons-yes-alt" aria-hidden="true"></span>
    <p><b><?php esc_html_e('Your own Claude or ChatGPT plan', 'popup-by-supsystic'); ?></b> <?php esc_html_e('Apps connected over MCP work within your subscription to that app. Their answers are not billed to this site or to your API keys.', 'popup-by-supsystic'); ?></p>
  </div>
</div>
<?php } ?>
<?php if ($on) { ?>
<div class="cesAiModal cesAiAddrModal" role="dialog" aria-modal="true" aria-labelledby="cesAiAddrModalTitle" hidden>
  <div class="cesAiModalBox">
    <h3 id="cesAiAddrModalTitle"><?php esc_html_e('Change the MCP address?', 'popup-by-supsystic'); ?></h3>
    <ul>
      <li><?php esc_html_e('The old address stops working at once.', 'popup-by-supsystic'); ?></li>
      <li><?php esc_html_e('Every AI app connected now must be connected again with the new address.', 'popup-by-supsystic'); ?></li>
    </ul>
    <p class="cesAiAddrWarn cesAiAddrModalWeak" hidden></p>
    <div class="cesAiModalActs">
      <button type="button" class="ppsgenBtnSecondary cesAiAddrModalNo"><?php esc_html_e('Cancel', 'popup-by-supsystic'); ?></button>
      <button type="button" class="ppsgenBtnPrimary cesAiAddrModalYes"><?php esc_html_e('Generate', 'popup-by-supsystic'); ?></button>
    </div>
  </div>
</div>
<?php } ?>
<div class="cesAiModal" role="dialog" aria-modal="true" aria-labelledby="cesAiModalTitle" hidden>
  <div class="cesAiModalBox">
    <h3 id="cesAiModalTitle"><?php esc_html_e('What this opens', 'popup-by-supsystic'); ?></h3>
    <ul>
      <li><?php echo esc_html(sprintf(__('A new address on your site, %s, and sign-in pages for AI apps.', 'popup-by-supsystic'), $mcp)); ?></li>
      <li><?php esc_html_e('An AI app connects only when an administrator signs in to this site and presses Allow.', 'popup-by-supsystic'); ?></li>
      <li><?php esc_html_e('A connected app works as that administrator, within the AI permissions: personal data of contacts is hidden unless you allow it, and it asks before sending emails, deleting, changing many contacts or going live.', 'popup-by-supsystic'); ?></li>
      <li><?php esc_html_e('Passwords, tokens, the licence key and API keys are never shared. Every action is logged; you can disconnect any app at any time.', 'popup-by-supsystic'); ?></li>
    </ul>
    <div class="cesAiModalActs">
      <button type="button" class="ppsgenBtnSecondary cesAiModalNo"><?php esc_html_e('Cancel', 'popup-by-supsystic'); ?></button>
      <button type="button" class="ppsgenBtnPrimary cesAiModalYes"><?php esc_html_e('Switch the MCP server on', 'popup-by-supsystic'); ?></button>
    </div>
  </div>
</div>
    <?php
    return (string) ob_get_clean();
  }

  /**
   * Once after the update to 2.3.1, where the MCP server was on with AI apps connected: the address changed for
   * security (the 2.3.0 /wp-json/ces/v1/mcp no longer answers), the new one with Copy, until an administrator hides it
   */
  public static function keyNotice(): void
  {
    if (!current_user_can('manage_options') || !get_option(CesAiOauthPpsgen::KEY_NOTICE_OPT) || !CesAiSettingsPpsgen::on('mcp_enabled')) {
      return;
    }
    $mcp = CesAiOauthPpsgen::mcpUrl();
    $hide = wp_nonce_url(add_query_arg('ppsgen_mcp_key_notice_hide', '1'), 'ppsgen_mcp_key_notice_hide');
    echo '<div class="notice notice-warning ppsgenMcpKeyNotice"><p><strong>' . esc_html__('The MCP server address was changed for security', 'popup-by-supsystic') . '</strong> — '
      . esc_html__('connect your AI apps again with the new address (in Claude or ChatGPT: remove the old connector and add this address).', 'popup-by-supsystic') . '</p>'
      . '<p><code class="ppsgenMcpKeyNoticeUrl">' . esc_html($mcp) . '</code> '
      . '<button type="button" class="button button-primary ppsgenMcpKeyNoticeCopy" data-copy="' . esc_attr($mcp) . '" data-done="' . esc_attr__('Copied', 'popup-by-supsystic') . '">' . esc_html__('Copy', 'popup-by-supsystic') . '</button> '
      . '<a class="button" href="' . esc_url(admin_url('admin.php?page=ppsgen&tab=' . self::TAB)) . '">' . esc_html__('AI & MCP settings', 'popup-by-supsystic') . '</a> '
      . '<a class="button ppsgenMcpKeyNoticeHide" href="' . esc_url($hide) . '">' . esc_html__('Hide this message', 'popup-by-supsystic') . '</a></p></div>';
    // Copy on any admin page (the AI admin script is loaded only on its own pages)
    echo '<script>document.addEventListener("click",function(e){var b=e.target&&e.target.closest?e.target.closest(".ppsgenMcpKeyNoticeCopy"):null;if(!b)return;var t=b.getAttribute("data-copy")||"",d=function(){var o=b.textContent;b.textContent=b.getAttribute("data-done")||o;setTimeout(function(){b.textContent=o;},1500);};if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(d,d);}else{d();}});</script>';
  }

  public static function hideKeyNotice(): void
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked right below
    if (empty($_GET['ppsgen_mcp_key_notice_hide']) || !current_user_can('manage_options')) {
      return;
    }
    check_admin_referer('ppsgen_mcp_key_notice_hide');
    delete_option(CesAiOauthPpsgen::KEY_NOTICE_OPT);
    wp_safe_redirect(remove_query_arg(['ppsgen_mcp_key_notice_hide', '_wpnonce']));
    exit;
  }

  protected static function guard(): void
  {
    if (!check_ajax_referer(self::NONCE, 'nonce', false) || !current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('You are not allowed to do this.', 'popup-by-supsystic')], 403);
    }
  }

  public static function ajaxMcpSwitch(): void
  {
    self::guard();
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard()
    $on = !empty($_POST['on']);
    CesAiSettingsPpsgen::save(['mcp_enabled' => $on]);
    CesAiLogPpsgen::add(['source' => 'admin', 'tool' => 'mcp-switch', 'status' => 'ok', 'summary' => $on ? __('MCP server switched on.', 'popup-by-supsystic') : __('MCP server switched off.', 'popup-by-supsystic')]);
    wp_send_json_success(['on' => $on]);
  }

  /** Settings › AI & MCP: a new random MCP address, or the administrator's own end of it (16–64 of a-z, 0-9, -) */
  public static function ajaxMcpAddress(): void
  {
    self::guard();
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard()
    $mode = sanitize_key((string) wp_unslash($_POST['mode'] ?? ''));
    if ($mode === 'own') {
      // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard()
      $key = strtolower(trim(sanitize_text_field((string) wp_unslash($_POST['key'] ?? ''))));
      if (!CesAiOauthPpsgen::validKey($key)) {
        wp_send_json_error(['message' => __('Use 16 to 64 lowercase letters, digits or hyphens.', 'popup-by-supsystic')], 400);
      }
    } else {
      $key = CesAiOauthPpsgen::newKey();
    }
    CesAiOauthPpsgen::setKey($key);
    delete_option(CesAiOauthPpsgen::KEY_NOTICE_OPT);
    CesAiLogPpsgen::add(['source' => 'admin', 'tool' => 'mcp-address', 'status' => 'ok', 'summary' => $mode === 'own' ? __('The MCP address was changed to your own.', 'popup-by-supsystic') : __('A new MCP address was made.', 'popup-by-supsystic')]);
    wp_send_json_success(['url' => CesAiOauthPpsgen::mcpUrl(), 'weak' => CesAiOauthPpsgen::weakKey($key)]);
  }

  public static function ajaxDisconnect(): void
  {
    self::guard();
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard()
    $grant = sanitize_key((string) wp_unslash($_POST['grant'] ?? ''));
    CesAiOauthPpsgen::revokeGrant($grant);
    CesAiLogPpsgen::add(['source' => 'admin', 'tool' => 'mcp-disconnect', 'status' => 'ok', 'summary' => __('An AI app was disconnected.', 'popup-by-supsystic')]);
    wp_send_json_success();
  }

  public static function ajaxDisconnectAll(): void
  {
    self::guard();
    $n = CesAiOauthPpsgen::disconnectAll();
    CesAiLogPpsgen::add(['source' => 'admin', 'tool' => 'mcp-disconnect', 'status' => 'ok', 'summary' => __('Every AI app was disconnected.', 'popup-by-supsystic')]);
    wp_send_json_success(['tokens' => $n]);
  }

  /** Settings › AI & MCP › Check the connection: what an AI app will meet, asked from the site to itself */
  public static function ajaxMcpCheck(): void
  {
    self::guard();
    wp_send_json_success(['checks' => self::check()]);
  }

  public static function check(): array
  {
    $out = [];
    $add = function (string $state, string $title, string $text = '') use (&$out) {
      $out[] = ['state' => $state, 'title' => $title, 'text' => $text];
    };
    if (!CesAiSettingsPpsgen::on('mcp_enabled')) {
      $add('bad', __('The MCP server is off', 'popup-by-supsystic'), __('Switch it on first.', 'popup-by-supsystic'));
      return $out;
    }
    $https = strpos(home_url(), 'https://') === 0;
    $add($https ? 'ok' : 'bad', $https ? __('HTTPS', 'popup-by-supsystic') : __('No HTTPS', 'popup-by-supsystic'), $https ? '' : __('Claude and ChatGPT connect only to https:// sites. Switch the site to HTTPS (an SSL certificate from your host).', 'popup-by-supsystic'));
    $args = ['timeout' => 12, 'sslverify' => false, 'redirection' => 0];
    $mcp = CesAiOauthPpsgen::mcpUrl();
    $r = wp_remote_post($mcp, $args + ['headers' => ['Authorization' => 'Bearer ces_at_check', 'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream'], 'body' => '{"jsonrpc":"2.0","id":1,"method":"ping"}']);
    if (is_wp_error($r)) {
      $add('bad', __('The site cannot reach its own MCP address', 'popup-by-supsystic'), $r->get_error_message() . ' — ' . __('a firewall or the host blocks requests from the site to itself; AI apps may still connect, test from the app.', 'popup-by-supsystic'));
    } else {
      $code = (int) wp_remote_retrieve_response_code($r);
      $body = (string) wp_remote_retrieve_body($r);
      $www = (string) wp_remote_retrieve_header($r, 'www-authenticate');
      if ($code === 401 && strpos($body, 'not valid') !== false) {
        $add('ok', __('MCP address answers, sign-in header arrives', 'popup-by-supsystic'));
      } elseif ($code === 401 && strpos($body, 'no Authorization header') !== false) {
        $add('bad', __('The server drops the Authorization header', 'popup-by-supsystic'), __('Add to .htaccess (Apache): SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1 — or ask your host to pass the Authorization header to PHP.', 'popup-by-supsystic'));
      } elseif ($code === 404) {
        $add('bad', __('The MCP address is not found', 'popup-by-supsystic'), __('The WordPress REST API (/wp-json/) is off or blocked — check security plugins and permalinks (Settings › Permalinks › Save).', 'popup-by-supsystic'));
      } else {
        $add('bad', sprintf(__('The MCP address answers %d', 'popup-by-supsystic'), $code), __('A security plugin, firewall or the host blocks it: allow /wp-json/ces/v1/.', 'popup-by-supsystic'));
      }
      if ($code === 401) {
        $add($www !== '' ? 'ok' : 'warn', $www !== '' ? __('Sign-in discovery header sent', 'popup-by-supsystic') : __('The WWW-Authenticate header is removed on the way', 'popup-by-supsystic'), $www !== '' ? '' : __('Some apps need it to find the sign-in; a proxy or CDN removes it.', 'popup-by-supsystic'));
      }
    }
    // the metadata of this address (the one the 401 answer points to), and the sign-in server's
    foreach (['oauth-protected-resource' => 'resource', 'oauth-authorization-server' => 'issuer'] as $doc => $key) {
      $w = wp_remote_get($doc === 'oauth-protected-resource' ? CesAiOauthPpsgen::prmUrl() : home_url('/.well-known/' . $doc), $args);
      $j = is_wp_error($w) ? null : json_decode((string) wp_remote_retrieve_body($w), true);
      if (is_array($j) && !empty($j[$key])) {
        $add('ok', sprintf(__('/.well-known/%s is served', 'popup-by-supsystic'), $doc));
      } else {
        $sub = trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/') !== '';
        $add('bad', sprintf(__('/.well-known/%s is not served', 'popup-by-supsystic'), $doc), $sub ? __('WordPress is in a subfolder: the domain root must forward /.well-known/oauth-* to this site (ask your host).', 'popup-by-supsystic') : __('The web server answers /.well-known/ itself: let it pass /.well-known/oauth-* to WordPress (ask your host).', 'popup-by-supsystic'));
      }
    }
    $reg = wp_remote_post(rest_url('ces/v1/oauth/register'), $args + ['headers' => ['Content-Type' => 'application/json'], 'body' => '{}']);
    $rc = is_wp_error($reg) ? 0 : (int) wp_remote_retrieve_response_code($reg);
    $add($rc === 400 ? 'ok' : 'bad', $rc === 400 ? __('App registration answers', 'popup-by-supsystic') : sprintf(__('App registration answers %d', 'popup-by-supsystic'), $rc), $rc === 400 ? '' : __('Allow /wp-json/ces/v1/oauth/ in security plugins.', 'popup-by-supsystic'));
    return $out;
  }
}

CesAiAdminPpsgen::boot();
