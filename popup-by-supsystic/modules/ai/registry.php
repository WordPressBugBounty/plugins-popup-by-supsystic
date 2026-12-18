<?php
/**
 * CES AI tools: the registry and the one way to run a tool.
 *
 * A tool: name (lowercase, dashes: "contacts-search"), module, label, description, input (schema properties),
 * required, edition (free|pro), kind (read|write|delete|send|live), pii (answers carry personal data),
 * confirm (callable($args) → null or ['category' => send|delete|bulk|live, 'summary' => …, 'count' => N]),
 * run (callable($args, $ctx) → array|WP_Error). An answer may carry 'summary' (said to the person and logged),
 * '_object' => ['type', 'id'] and '_undo' (kept in Activity for "Undo"); keys starting with "_" never go out.
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiPpsgen
{
  const NS = 'ces';
  const CONFIRM_TTL = 900;

  private static $tools = [];
  // CES 2.3.0: the tools that make a new item, by the kind of item (a second one for the same job is pointed out)
  const CREATES = ['popups-create' => 'popup', 'popups-create-blank' => 'popup', 'forms-create' => 'form', 'forms-create-blank' => 'form', 'email-templates-create' => 'email_template', 'newsletters-create' => 'newsletter', 'automations-create' => 'automation', 'lists-create' => 'list'];
  const RECENT_MINUTES = 30;
  private static $loaded = false;
  // who calls (the assistant sets it while it runs; MCP sets it per request)
  private static $context = ['source' => 'abilities', 'client' => ''];

  public static function boot(): void
  {
    add_action('wp_abilities_api_categories_init', [__CLASS__, 'registerCategory']);
    add_action('wp_abilities_api_init', [__CLASS__, 'registerAbilities']);
  }

  public static function add(string $name, array $def): void
  {
    if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $name)) {
      return;
    }
    self::$tools[$name] = array_merge([
      'name' => $name,
      'module' => 'settings',
      'label' => $name,
      'description' => '',
      'input' => [],
      'required' => [],
      'edition' => 'free',
      'kind' => 'read',
      'pii' => false,
      'idempotent' => null,
      'confirm' => null,
      'run' => null,
    ], $def, ['name' => $name]);
  }

  /**
   * CES PRO gives the run of a PRO tool that Free declares (so Free knows the tool and answers pro_required, PRO
   * does the work): called from the PRO add-on on ppsgen_ai_register_tools.
   */
  public static function implement(string $name, callable $run): bool
  {
    if (!isset(self::$tools[$name])) {
      return false;
    }
    self::$tools[$name]['run'] = $run;
    return true;
  }

  public static function tools(): array
  {
    if (!self::$loaded) {
      self::$loaded = true;
      foreach (['contacts', 'popups', 'forms', 'content', 'campaigns', 'reports', 'settings', 'blocks', 'pro', 'analytics'] as $f) {
        require_once __DIR__ . '/tools/' . $f . '.php';
      }
      // CES PRO (or another add-on) adds its own tools here with CesAiPpsgen::add()
      do_action('ppsgen_ai_register_tools');
    }
    return self::$tools;
  }

  public static function tool(string $name): ?array
  {
    $all = self::tools();
    return $all[$name] ?? null;
  }

  public static function setContext(string $source, string $client = ''): array
  {
    $old = self::$context;
    self::$context = ['source' => $source, 'client' => $client];
    return $old;
  }

  public static function context(): array
  {
    return self::$context;
  }

  // The input schema the clients see (the confirm token is added to tools that may ask for a yes)
  public static function inputSchema(array $t): array
  {
    $props = $t['input'];
    if ($t['confirm']) {
      $props['confirm'] = CesAiSchemaPpsgen::str('Only after the person said yes: the confirm_token from the plan this tool returned on the first call (same arguments).');
    }
    return CesAiSchemaPpsgen::obj($props, '', $t['required']);
  }

  public static function description(array $t): string
  {
    $d = trim($t['description']);
    if ($t['edition'] === 'pro') {
      $d .= ' PRO (else pro_required).';
    }
    if ($t['confirm']) {
      $d .= ' May answer confirmation_required: show the plan, call again with confirm only after a yes.';
    }
    if ($t['pii']) {
      $d .= ' Personal data masked unless allowed.';
    }
    if (class_exists('CesAiDesignPpsgen') && in_array($t['name'] ?? '', CesAiDesignPpsgen::TOOLS, true)) {
      $d .= ' Answers with design_check and preview links: fix its issues, give the person the link.';
    }
    return $d;
  }

  public static function annotations(array $t): array
  {
    return [
      'readonly' => $t['kind'] === 'read',
      'destructive' => in_array($t['kind'], ['delete', 'send'], true),
      'idempotent' => $t['idempotent'] !== null ? (bool) $t['idempotent'] : $t['kind'] === 'read',
    ];
  }

  // May the current user use this tool from this source? true or WP_Error
  public static function permission(string $name, string $source = '')
  {
    $source = $source !== '' ? $source : self::$context['source'];
    $t = self::tool($name);
    if (!$t) {
      return new WP_Error('unknown_tool', sprintf(__('There is no CES tool %s.', 'popup-by-supsystic'), $name), ['status' => 404]);
    }
    $uid = get_current_user_id();
    if (!CesAiSettingsPpsgen::userAllowed($uid)) {
      return new WP_Error('forbidden', __('This user may not use the CES AI tools (AI › Permissions).', 'popup-by-supsystic'), ['status' => 403]);
    }
    if ($source === 'assistant' && !CesAiSettingsPpsgen::on('assistant_enabled')) {
      return new WP_Error('ai_off', __('The assistant is switched off in AI › Permissions.', 'popup-by-supsystic'), ['status' => 403]);
    }
    if (in_array($source, ['mcp', 'abilities'], true) && !CesAiSettingsPpsgen::on('mcp_enabled')) {
      return new WP_Error('ai_off', __('Outside AI access is off: switch on the MCP server in Settings › AI & MCP.', 'popup-by-supsystic'), ['status' => 403]);
    }
    if (!CesAiSettingsPpsgen::moduleOn($t['module'])) {
      return new WP_Error('module_off', sprintf(__('The AI may not use %s (AI › Permissions).', 'popup-by-supsystic'), $t['module']), ['status' => 403]);
    }
    return true;
  }

  /**
   * Runs a tool: the only way in, for every entry.
   * $ctx: source (assistant|mcp|abilities), client (Claude, ChatGPT…). Returns the answer array or a WP_Error.
   */
  public static function execute(string $name, $input, array $ctx = [])
  {
    $ctx = array_merge(self::$context, $ctx);
    $uid = get_current_user_id();
    $t = self::tool($name);
    $log = ['user_id' => $uid, 'source' => $ctx['source'], 'client' => $ctx['client'], 'tool' => $name];
    $ok = self::permission($name, (string) $ctx['source']);
    if (is_wp_error($ok)) {
      CesAiLogPpsgen::add($log + ['status' => 'denied', 'summary' => $ok->get_error_message(), 'args' => $input]);
      return $ok;
    }
    if (!CesAiGuardPpsgen::rateOk($uid)) {
      $e = new WP_Error('rate_limit', __('Too many AI calls in a minute: wait a moment (AI › Permissions › limits).', 'popup-by-supsystic'), ['status' => 429]);
      CesAiLogPpsgen::add($log + ['status' => 'limit', 'summary' => $e->get_error_message()]);
      return $e;
    }
    $args = CesAiSchemaPpsgen::clean(self::inputSchema($t), $input);
    if (is_wp_error($args)) {
      CesAiLogPpsgen::add($log + ['status' => 'error', 'summary' => $args->get_error_message(), 'args' => $input]);
      return $args;
    }
    $secret = CesAiGuardPpsgen::secretIn($args);
    if ($secret !== '') {
      $e = new WP_Error('secret_field', sprintf(__('%s is a secret: a person enters it in wp-admin, the AI never does.', 'popup-by-supsystic'), $secret), ['status' => 403]);
      CesAiLogPpsgen::add($log + ['status' => 'denied', 'summary' => $e->get_error_message()]);
      return $e;
    }
    if ($t['edition'] === 'pro' && !CesAiCesPpsgen::pro()) {
      $e = new WP_Error('pro_required', sprintf(__('%s needs CES PRO. Without it this stays as it is; see the PRO plans in CES › Settings › Licence & PRO.', 'popup-by-supsystic'), $t['label']), ['status' => 402, 'upgrade_url' => CesAiCesPpsgen::proUrl()]);
      CesAiLogPpsgen::add($log + ['status' => 'pro_required', 'args' => $args]);
      return $e;
    }
    if (!is_callable($t['run'])) {
      $e = new WP_Error('update_pro', __('This needs a newer CES PRO: update CES PRO in Plugins.', 'popup-by-supsystic'), ['status' => 501]);
      CesAiLogPpsgen::add($log + ['status' => 'error', 'summary' => $e->get_error_message()]);
      return $e;
    }
    $token = isset($args['confirm']) ? (string) $args['confirm'] : '';
    unset($args['confirm']);
    // "Undo" in AI › Activity: the person's click is the yes
    $bulkN = null;
    $confirmed = false;
    if ($t['confirm'] && empty($ctx['skip_confirm'])) {
      $plan = call_user_func($t['confirm'], $args, $ctx);
      if (is_wp_error($plan)) {
        CesAiLogPpsgen::add($log + ['status' => 'error', 'summary' => $plan->get_error_message(), 'args' => $args]);
        return $plan;
      }
      // bulk changes add up over 15 minutes: twenty at a time never avoids the yes
      if (is_array($plan) && ($plan['category'] ?? '') === 'bulk') {
        $bulkN = (int) ($plan['count'] ?? 0);
        $recent = CesAiGuardPpsgen::bulkRecent($uid);
        if ($recent > 0 && !CesAiSettingsPpsgen::needsConfirm('bulk', $bulkN) && CesAiSettingsPpsgen::needsConfirm('bulk', $bulkN + $recent)) {
          $plan['count'] = $bulkN + $recent;
          $plan['summary'] = (string) ($plan['summary'] ?? '') . ' ' . sprintf(__('With the %d contacts changed in the last 15 minutes, this is more than the AI may change without a yes.', 'popup-by-supsystic'), $recent);
        }
      }
      if (is_array($plan) && CesAiSettingsPpsgen::needsConfirm((string) ($plan['category'] ?? ''), (int) ($plan['count'] ?? 0))) {
        // the yes is for the plan the person saw: recomputed now, any change in it (audience, count, name…) asks again
        $planKey = md5((string) ($plan['summary'] ?? '') . '|' . (string) ($plan['count'] ?? '') . '|' . (string) ($plan['category'] ?? ''));
        $confirmed = $token !== '' && self::checkToken($token, $name, $args, $uid, $planKey);
        if (!$confirmed) {
          $exp = time() + self::CONFIRM_TTL;
          $answer = [
            'status' => 'confirmation_required',
            'plan' => (string) ($plan['summary'] ?? ''),
            'count' => isset($plan['count']) ? (int) $plan['count'] : null,
            'confirm_token' => self::makeToken($name, $args, $uid, $exp, $planKey),
            'expires_in' => self::CONFIRM_TTL,
            'next' => 'Show the plan to the person. Only if they say yes, call ' . $name . ' again with the same arguments and confirm set to confirm_token.',
          ];
          if ($token !== '') {
            $answer['note'] = 'The confirm token was wrong, used or old: this is a new plan.';
          }
          CesAiLogPpsgen::add($log + ['status' => 'confirm', 'summary' => $answer['plan'], 'args' => $args]);
          return $answer;
        }
      }
    }
    try {
      $res = call_user_func($t['run'], $args, $ctx);
    } catch (Throwable $e) {
      $res = new WP_Error('tool_failed', sprintf(__('The tool failed: %s', 'popup-by-supsystic'), $e->getMessage()), ['status' => 500]);
    }
    if (is_wp_error($res)) {
      CesAiLogPpsgen::add($log + ['status' => 'error', 'summary' => $res->get_error_message(), 'args' => $args]);
      return $res;
    }
    if ($bulkN !== null) {
      if ($confirmed) {
        CesAiGuardPpsgen::bulkReset($uid);
      } else {
        CesAiGuardPpsgen::bulkAdd($uid, $bulkN);
      }
    }
    $res = is_array($res) ? $res : ['result' => $res];
    $object = isset($res['_object']) && is_array($res['_object']) ? $res['_object'] : [];
    $undo = $res['_undo'] ?? null;
    foreach (array_keys($res) as $k) {
      if (is_string($k) && $k !== '' && $k[0] === '_') {
        unset($res[$k]);
      }
    }
    // a new item with the name of one that is there, or a second one this client made minutes ago: nothing is
    // blocked, the answer says so (the model reads tool answers better than its instructions)
    if (isset(self::CREATES[$name]) && ($ctx['source'] ?? '') !== 'undo') {
      try {
        $dup = self::duplicateOf(self::CREATES[$name], $res, $object, $ctx, $uid);
      } catch (Throwable $e) {
        $dup = null;
      }
      if ($dup) {
        $res['duplicate_of'] = $dup['item'];
        $res['note'] = trim((is_string($res['note'] ?? null) ? $res['note'] . ' ' : '') . $dup['note']);
        if ($dup['summary'] !== '') {
          $res['summary'] = trim((string) ($res['summary'] ?? '') . ' ' . $dup['summary']);
        }
      }
    }
    // after a tool that makes or changes a popup, form or email: the design check (safe fixes made) and previews
    if (class_exists('CesAiDesignPpsgen') && ($ctx['source'] ?? '') !== 'undo') {
      try {
        $res = CesAiDesignPpsgen::attach($name, $res, $object);
      } catch (Throwable $e) {
        $res['design_check'] = ['ok' => false, 'fixed' => [], 'issues' => [['what' => 'The design check failed: ' . $e->getMessage(), 'fix' => 'Use design-check again.']]];
      }
    }
    $res = CesAiGuardPpsgen::scrub($res);
    $logId = CesAiLogPpsgen::add($log + [
      'status' => 'ok',
      'summary' => (string) ($res['summary'] ?? ''),
      // reads are logged without their arguments' answers; writes keep the arguments
      'args' => $args,
      'object_type' => (string) ($object['type'] ?? ''),
      'object_id' => (int) ($object['id'] ?? 0),
      'undo' => $undo,
    ]);
    if ($undo !== null) {
      $res['activity_id'] = $logId;
    }
    return $res;
  }

  /**
   * The item a just-made one may duplicate: another item of the kind with the same name (case and spaces not minded),
   * else one of the kind this user and client made with the AI in the last RECENT_MINUTES that is still there.
   * Returns ['item' => [id, name, edit_url], 'note' => for the model, 'summary' => for the person] or null.
   */
  private static function duplicateOf(string $kind, array $res, array $object, array $ctx, int $uid): ?array
  {
    global $wpdb;
    $tables = ['popup' => 'ppsgen_popups', 'form' => 'ppsgen_forms', 'email_template' => 'ppsgen_eca_templates', 'newsletter' => 'ppsgen_eca_chains', 'automation' => 'ppsgen_eca_chains'];
    $urls = ['popup' => 'popup', 'form' => 'form', 'email_template' => 'email_template', 'newsletter' => 'newsletter', 'automation' => 'automation', 'list' => 'contacts'];
    $item = function ($id, string $name) use ($kind, $urls): array {
      return ['id' => is_numeric($id) ? (int) $id : (string) $id, 'name' => $name, 'edit_url' => CesAiCesPpsgen::url($urls[$kind], is_numeric($id) ? (int) $id : 0)];
    };
    $norm = function (string $s): string {
      return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));
    };
    $found = null;
    if ($kind === 'list') {
      $id = (string) ($res['id'] ?? '');
      $name = (string) ($res['name'] ?? '');
      if ($id === '' || $norm($name) === '') {
        return null;
      }
      foreach ((array) CesAiCesPpsgen::contacts()->getSavedContactLists() as $l) {
        if ((string) ($l['id'] ?? '') !== $id && $norm((string) ($l['name'] ?? '')) === $norm($name)) {
          $found = $item((string) $l['id'], (string) $l['name']);
          break;
        }
      }
    } else {
      $id = (int) ($object['id'] ?? 0);
      $t = $wpdb->prefix . $tables[$kind];
      $name = $id ? (string) $wpdb->get_var($wpdb->prepare("SELECT name FROM {$t} WHERE id = %d", $id)) : '';
      if (!$id || $norm($name) === '') {
        return null;
      }
      $same = $wpdb->get_row($wpdb->prepare("SELECT id, name FROM {$t} WHERE id <> %d AND LOWER(TRIM(name)) = %s ORDER BY id DESC LIMIT 1", $id, $norm($name)), ARRAY_A);
      if ($same) {
        $found = $item((int) $same['id'], (string) $same['name']);
      }
    }
    if ($found) {
      return [
        'item' => $found,
        'note' => sprintf('An item with this name already exists (#%s "%s"). Change it instead of making another, or delete one of them: only one you made for this request, never one of the person\'s own unless they ask.', $found['id'], $found['name']),
        'summary' => sprintf(__('An item with this name already exists: #%s.', 'popup-by-supsystic'), $found['id']),
      ];
    }
    // the same kind made by this user and client minutes ago (the log keeps the item; lists have no numeric id there)
    if ($kind === 'list' || !class_exists('CesAiLogPpsgen')) {
      return null;
    }
    $tools = array_keys(array_filter(self::CREATES, function ($k) use ($kind) {
      return $k === $kind;
    }));
    $log = $wpdb->prefix . 'ppsgen_ai_log';
    $in = implode(',', array_fill(0, count($tools), '%s'));
    // the log's created_at is site time (current_time('mysql'))
    $since = wp_date('Y-m-d H:i:s', time() - self::RECENT_MINUTES * MINUTE_IN_SECONDS);
    $rows = $wpdb->get_col($wpdb->prepare("SELECT object_id FROM {$log} WHERE user_id = %d AND source = %s AND client = %s AND status = 'ok' AND tool IN ({$in}) AND object_id <> %d AND object_id > 0 AND created_at >= %s ORDER BY id DESC LIMIT 5", array_merge([$uid, (string) ($ctx['source'] ?? ''), (string) ($ctx['client'] ?? '')], $tools, [$id, $since])));
    foreach ((array) $rows as $rid) {
      $rname = $wpdb->get_var($wpdb->prepare("SELECT name FROM {$t} WHERE id = %d", (int) $rid));
      if ($rname !== null) {
        $recent = $item((int) $rid, (string) $rname);
        return [
          'item' => $recent,
          'note' => sprintf('You made #%d "%s" of the same kind in the last %d minutes. If this new one does the same job, change that one instead of making another, or delete the one that is not needed (it asks for a yes).', $recent['id'], $recent['name'], self::RECENT_MINUTES),
          'summary' => '',
        ];
      }
    }
    return null;
  }

  /**
   * AI › Activity › Undo: runs the change kept with a log row back (by the same tools, or for campaign settings
   * directly), as the person who clicks. Returns the answer or a WP_Error.
   */
  public static function undo(int $logId)
  {
    $row = CesAiLogPpsgen::get($logId);
    if (!$row || empty($row['undo_data'])) {
      return new WP_Error('no_undo', __('This change cannot be undone (or was undone already).', 'popup-by-supsystic'));
    }
    if (!CesAiSettingsPpsgen::userAllowed(get_current_user_id())) {
      return new WP_Error('forbidden', __('This user may not use the CES AI tools.', 'popup-by-supsystic'));
    }
    $u = json_decode((string) $row['undo_data'], true);
    $tool = is_array($u) ? (string) ($u['tool'] ?? '') : '';
    unset($u['tool']);
    if ($tool === 'list-restore') {
      $m = CesAiCesPpsgen::contacts();
      $lists = $m->getSavedContactLists();
      $back = (array) ($u['list'] ?? []);
      foreach ($lists as $i => $l) {
        if ((string) ($l['id'] ?? '') === (string) ($back['id'] ?? '')) {
          $lists[$i] = $back;
        }
      }
      $m->updateOption('saved_lists', 'lists', array_values($lists), 0, 'contact', 'json');
      $res = ['ok' => true, 'summary' => __('Change undone.', 'popup-by-supsystic')];
      CesAiLogPpsgen::add(['source' => 'undo', 'tool' => $tool, 'status' => 'ok', 'summary' => sprintf('Undo of #%d', $logId)]);
    } elseif ($tool === 'chain-settings' || $tool === 'step-settings') {
      $K = 'CesAiCampaignsPpsgen';
      if ($tool === 'chain-settings') {
        $ok = $K::saveChain((int) ($u['id'] ?? 0), (array) ($u['settings'] ?? []));
      } else {
        global $wpdb;
        $sid = (int) ($u['step_id'] ?? 0);
        $active = (int) $wpdb->get_var($wpdb->prepare("SELECT active FROM {$wpdb->prefix}ppsgen_eca_chain_step WHERE id = %d", $sid));
        $ok = $sid && $K::saveStep($sid, (array) ($u['settings'] ?? []), ['active' => $active]);
      }
      $res = $ok ? ['ok' => true, 'summary' => __('Change undone.', 'popup-by-supsystic')] : new WP_Error('not_saved', __('The change was not undone.', 'popup-by-supsystic'));
      CesAiLogPpsgen::add(['source' => 'undo', 'tool' => $tool, 'status' => $ok ? 'ok' : 'error', 'summary' => sprintf('Undo of #%d', $logId)]);
    } elseif ($tool === 'popups-restore' || $tool === 'forms-restore') {
      // the before-state goes to the restore through $ctx: those tools take no state from arguments (an AI could send any)
      $u = is_array($u) ? $u : [];
      $res = self::execute($tool, ['id' => (int) ($u['id'] ?? 0)], ['source' => 'undo', 'client' => '', 'skip_confirm' => true, 'undo_payload' => $u]);
    } else {
      $res = self::execute($tool, is_array($u) ? $u : [], ['source' => 'undo', 'client' => '', 'skip_confirm' => true]);
    }
    if (!is_wp_error($res)) {
      CesAiLogPpsgen::markUndone($logId);
    }
    return $res;
  }

  private static function canon($v)
  {
    if (!is_array($v)) {
      return $v;
    }
    $assoc = array_keys($v) !== range(0, count($v) - 1);
    if ($assoc) {
      ksort($v);
    }
    foreach ($v as $k => $x) {
      $v[$k] = self::canon($x);
    }
    return $v;
  }

  private static function makeToken(string $tool, array $args, int $uid, int $exp, string $planKey = ''): string
  {
    $sig = hash_hmac('sha256', $tool . '|' . $uid . '|' . $exp . '|' . $planKey . '|' . wp_json_encode(self::canon($args)), wp_salt('auth') . 'ppsgen_ai_confirm');
    return $exp . '.' . substr($sig, 0, 40);
  }

  // Right tool, same arguments, same user, the same plan, not old, used once
  private static function checkToken(string $token, string $tool, array $args, int $uid, string $planKey = ''): bool
  {
    $p = explode('.', $token, 2);
    if (count($p) !== 2 || !ctype_digit($p[0]) || (int) $p[0] < time()) {
      return false;
    }
    if (!hash_equals(self::makeToken($tool, $args, $uid, (int) $p[0], $planKey), $token)) {
      return false;
    }
    $used = 'ppsgen_ai_used_' . substr(md5($token), 0, 20);
    if (get_transient($used)) {
      return false;
    }
    set_transient($used, 1, self::CONFIRM_TTL + 60);
    return true;
  }

  /* ---------------------------------------------------------------- WordPress Abilities API (WP 6.9+) */

  public static function registerCategory(): void
  {
    if (function_exists('wp_register_ability_category')) {
      wp_register_ability_category(self::NS, [
        'label' => __('CES — Popups, Forms, CRM & Email', 'popup-by-supsystic'),
        'description' => __('Contacts, popups, forms, emails, newsletters, automations, templates and reports of CES.', 'popup-by-supsystic'),
      ]);
    }
  }

  public static function registerAbilities(): void
  {
    if (!function_exists('wp_register_ability')) {
      return;
    }
    // REST (and MCP adapters) see the abilities only while the site owner allows outside AI access
    $public = CesAiSettingsPpsgen::on('mcp_enabled');
    $withCaps = version_compare(get_bloginfo('version'), '7.2', '>=');
    foreach (self::tools() as $name => $t) {
      $args = [
        'label' => $t['label'],
        'description' => self::description($t),
        'category' => self::NS,
        'input_schema' => self::inputSchema($t),
        'execute_callback' => function ($input = null) use ($name) {
          return CesAiPpsgen::execute($name, $input);
        },
        'permission_callback' => function () use ($name) {
          return CesAiPpsgen::permission($name);
        },
        'meta' => [
          'annotations' => self::annotations($t),
          'public' => $public,
          'show_in_rest' => $public,
        ],
      ];
      if ($withCaps) {
        $args['required_capabilities'] = ['manage_options'];
      }
      wp_register_ability(self::NS . '/' . $name, $args);
    }
  }
}
