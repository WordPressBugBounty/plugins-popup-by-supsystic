<?php
/**
 * CES AI: access to the plugin's own models (the tools never call controllers: those answer JSON and exit), the
 * PRO state and the admin links the AI gives back ("Open the popup").
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiCesPpsgen
{
  public static function frame()
  {
    if (!class_exists('FramePpsgen')) {
      return null;
    }
    if (FramePpsgen::getInstance() === null) {
      FramePpsgen::_init(true);
    }
    return FramePpsgen::getInstance();
  }

  public static function module(string $slug)
  {
    $f = self::frame();
    return $f ? $f->getModule($slug) : null;
  }

  // The model of a module, the PRO one (…Ext) first when PRO is loaded
  public static function model(string $slug, bool $ext = true)
  {
    if ($ext) {
      $m = self::module($slug . 'Ext');
      if ($m && method_exists($m, 'getModel') && $m->getModel()) {
        return $m->getModel();
      }
    }
    $m = self::module($slug);
    return $m ? $m->getModel() : null;
  }

  public static function contacts()
  {
    return self::model('contact');
  }

  // Free contact model: the methods that use submodules (export, fields) work only there
  public static function contactsFree()
  {
    return self::model('contact', false);
  }

  public static function tags()
  {
    $m = self::module('contact');
    $s = $m ? $m->getSubmod('contact_tag') : null;
    return $s ? $s->getModel() : null;
  }

  public static function fields()
  {
    $m = self::module('contact');
    $s = $m ? $m->getSubmod('contact_field') : null;
    return $s ? $s->getModel() : null;
  }

  public static function eca()
  {
    return self::model('eca');
  }

  public static function popups()
  {
    return self::model('popup');
  }

  public static function forms()
  {
    return self::model('form');
  }

  public static function templates()
  {
    return self::model('template', false);
  }

  public static function dashboard()
  {
    return self::model('dashboard', false);
  }

  // A helper class of the plugin that is loaded only on its own pages: load it when a tool needs it
  public static function need(string $class, string $file): bool
  {
    if (!class_exists($class) && file_exists(PPSGEN_PLUGIN_DIR . $file)) {
      require_once PPSGEN_PLUGIN_DIR . $file;
    }
    return class_exists($class);
  }

  public static function brand(): bool
  {
    return self::need('CesBrandKitPpsgen', 'modules/dashboard/brandkit.php') && self::need('CesTemplateBrandPpsgen', 'modules/template/brandpreview.php');
  }

  // CES PRO active and licensed (or in its grace days)
  /** B239: custom CSS / JS that names its own popup or form by number keeps working after a copy: the number → {{ID}} */
  public static function idToken(string $code, int $id): string
  {
    if ($code === '' || $id <= 0) {
      return $code;
    }
    return (string) preg_replace('/(?<![A-Za-z0-9_-])(ppsgen[A-Za-z_]*-)' . $id . '(?![0-9])/', '${1}{{ID}}', $code);
  }

  /**
   * B241: "{{ID}} .x" (the token alone, as a weak model writes it) is "13 .x" on the site — no selector at all. The
   * popup's or form's root class goes in front: ".ppsgenPopup-{{ID}} .x". In JavaScript only inside quoted selectors.
   * Returns [code, how many fixed].
   */
  public static function fixIdSelectors(string $code, string $kind, bool $js = false): array
  {
    if ($code === '' || strpos($code, '{{ID}}') === false) {
      return [$code, 0];
    }
    $root = $kind === 'form' ? '.ppsgenForm-{{ID}}' : '.ppsgenPopup-{{ID}}';
    $n = 0;
    $re = $js ? '/([\'"`])\{\{ID\}\}(?=[\s.:#\[>+~])/' : '/(^|[\s,{}>+~(])\{\{ID\}\}(?=[\s.:#\[>+~,{)])/';
    $code = (string) preg_replace_callback($re, function ($m) use ($root, &$n) {
      $n++;
      return $m[1] . $root;
    }, $code);
    return [$code, $n];
  }

  public static function pro(): bool
  {
    return function_exists('ppsgen_is_pro_license_active') && ppsgen_is_pro_license_active();
  }

  /**
   * A new place where entries or contacts go (an email address or a webhook URL the AI sets): a "send" plan that names
   * it, so the person sees where the data will go. With personal data off for the AI, a new place is refused.
   */
  public static function destinationPlan(array $emails, string $url, string $what)
  {
    $emails = array_values(array_filter($emails));
    if (!$emails && $url === '') {
      return null;
    }
    if (!CesAiSettingsPpsgen::on('pii')) {
      return new WP_Error('pii_off', __('Personal data is off for the AI (AI › Permissions): it does not send entries or contacts to a new address or URL. Set it in the editor.', 'popup-by-supsystic'));
    }
    $to = array_merge($emails, $url !== '' ? [$url] : []);
    return ['category' => 'send', 'count' => 1, 'summary' => sprintf(__('%1$s will go to: %2$s', 'popup-by-supsystic'), $what, implode(', ', $to))];
  }

  /** The same webhook host as before (the secret stays only then) */
  public static function sameHost(string $a, string $b): bool
  {
    $ha = strtolower((string) wp_parse_url($a, PHP_URL_HOST));
    return $ha !== '' && $ha === strtolower((string) wp_parse_url($b, PHP_URL_HOST));
  }

  /** Settings that hold code run on the site: the AI never writes them, not even through a restore or an undo */
  const JS_KEYS = ['custom_js', 'ai_js_draft', 'ai_js_draft_at'];

  /**
   * The stored before-state of an AI change, for its undo: only when the run comes from the Undo button in AI › Activity
   * (CesAiPpsgen::undo passes the logged row in $ctx), never from the AI's own arguments.
   */
  public static function undoPayload($ctx): array
  {
    if (!is_array($ctx) || ($ctx['source'] ?? '') !== 'undo' || !isset($ctx['undo_payload']) || !is_array($ctx['undo_payload'])) {
      return [];
    }
    return $ctx['undo_payload'];
  }

  public static function proUrl(): string
  {
    return admin_url('admin.php?page=ppsgen&tab=settings_pro');
  }

  public static function url(string $kind, int $id = 0): string
  {
    $tabs = [
      'popup' => 'popup_edit',
      'popups' => 'popup_list',
      'form' => 'form_edit',
      'forms' => 'form_list',
      'contact' => 'contact_edit',
      'contacts' => 'contact_list',
      'tag' => 'contact_tag_edit',
      'field' => 'contact_field_edit',
      'automation' => 'eca_chain_edit',
      'newsletter' => 'eca_chain_edit',
      'automations' => 'eca_chains',
      'email_template' => 'eca_template_edit',
      'email_templates' => 'eca_templates',
      'templates' => 'template_add',
      'plays' => 'plays',
      'reports' => 'stats',
    ];
    $args = ['page' => 'ppsgen', 'tab' => $tabs[$kind] ?? $kind];
    if ($id > 0) {
      $args['id'] = $id;
    }
    return add_query_arg($args, admin_url('admin.php'));
  }

  public static function json($v): array
  {
    if (is_array($v)) {
      return $v;
    }
    $d = is_string($v) && $v !== '' ? json_decode($v, true) : null;
    return is_array($d) ? $d : [];
  }

  // Tag ids from ids or names; missing names are made when $create (else reported)
  public static function tagIds(array $items, bool $create = false, array &$missing = null): array
  {
    $missing = [];
    $all = (array) self::tags()->getAllContactTags(true);
    $bySlug = [];
    foreach ($all as $id => $slug) {
      $bySlug[strtolower((string) $slug)] = (int) $id;
    }
    $out = [];
    foreach ($items as $it) {
      if (is_int($it) || ctype_digit((string) $it)) {
        if (isset($all[(int) $it])) {
          $out[] = (int) $it;
        } else {
          $missing[] = (string) $it;
        }
        continue;
      }
      $slug = sanitize_title((string) $it);
      if ($slug === '') {
        continue;
      }
      if (isset($bySlug[$slug])) {
        $out[] = $bySlug[$slug];
      } elseif ($create) {
        $id = self::createTag($slug);
        if ($id) {
          $out[] = $id;
          $bySlug[$slug] = $id;
        }
      } else {
        $missing[] = (string) $it;
      }
    }
    return array_values(array_unique($out));
  }

  public static function createTag(string $slug): int
  {
    global $wpdb;
    $slug = sanitize_title($slug);
    if ($slug === '') {
      return 0;
    }
    $t = $wpdb->prefix . 'ppsgen_contact_tags';
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t} WHERE slug = %s LIMIT 1", $slug));
    if ($id) {
      return $id;
    }
    $now = current_time('mysql');
    $wpdb->insert($t, ['slug' => $slug, 'order_index' => 0, 'created_at' => $now, 'updated_at' => $now]);
    return (int) $wpdb->insert_id;
  }

  public static function tagNames(array $ids): array
  {
    $all = (array) self::tags()->getAllContactTags(true);
    $out = [];
    foreach ($ids as $id) {
      if (isset($all[(int) $id])) {
        $out[] = ['id' => (int) $id, 'name' => (string) $all[(int) $id]];
      }
    }
    return $out;
  }
}
