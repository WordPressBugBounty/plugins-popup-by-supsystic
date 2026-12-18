<?php
/**
 * CES AI tools: the template catalogue (300+ popups, forms, emails; FREE from the plugin, PRO signed from the
 * template server) and Plays (ready recipes that build a popup, a form, emails and an automation for a goal).
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiTemplatesPpsgen
{
  public static function catalog(): array
  {
    $m = CesAiCesPpsgen::templates();
    return $m ? (array) $m->getSortedTemplateList() : [];
  }

  /** Installs a catalogue template: ['popup_id', 'form_id', 'email_template_id'] or WP_Error */
  public static function install(string $code, string $name, string $type)
  {
    $m = CesAiCesPpsgen::templates();
    if (!$m) {
      return new WP_Error('unavailable', __('The template catalogue is not available.', 'popup-by-supsystic'));
    }
    $pro = null;
    foreach (self::catalog() as $t) {
      if ((string) $t['code'] === $code) {
        $pro = !empty($t['pro']);
        break;
      }
    }
    if ($pro === null) {
      return new WP_Error('not_found', __('Unknown template code (see templates-search).', 'popup-by-supsystic'));
    }
    if ($pro) {
      if (!CesAiCesPpsgen::pro()) {
        return new WP_Error('pro_required', __('This is a PRO template: it needs CES PRO.', 'popup-by-supsystic'), ['upgrade_url' => CesAiCesPpsgen::proUrl()]);
      }
      // the PRO add-on hooks its installer while its module starts
      CesAiCesPpsgen::module('templateExt');
      $data = apply_filters('ppsgen_template_install_pro', null, $code, $name, $type);
      if ($data === null) {
        return new WP_Error('pro_required', __('This is a PRO template: it needs CES PRO.', 'popup-by-supsystic'), ['upgrade_url' => CesAiCesPpsgen::proUrl()]);
      }
    } else {
      if (!class_exists('TemplatePackagePpsgen') && file_exists(PPSGEN_PLUGIN_DIR . 'modules/template/package.php')) {
        require_once PPSGEN_PLUGIN_DIR . 'modules/template/package.php';
      }
      $package = TemplatePackagePpsgen::readLocal($code);
      $data = is_wp_error($package) ? $package : $m->installTemplate(TemplatePackagePpsgen::placeholders($package), $name);
    }
    if (is_wp_error($data)) {
      return $data;
    }
    if (empty($data) || !is_array($data)) {
      return new WP_Error('not_saved', __('The template could not be installed.', 'popup-by-supsystic'));
    }
    // the lists show the template's picture until the live thumbnail loads (as the Templates page does)
    foreach (['popup' => 'ppsgen_popup_templates', 'form' => 'ppsgen_form_templates'] as $kind => $opt) {
      if (!empty($data[$kind . '_id'])) {
        $map = get_option($opt, []);
        $map = is_array($map) ? $map : [];
        $map[(int) $data[$kind . '_id']] = sanitize_key($code);
        update_option($opt, $map, false);
      }
    }
    return $data;
  }
}

$S = 'CesAiSchemaPpsgen';
$C = 'CesAiCesPpsgen';

CesAiPpsgen::add('templates-search', [
  'module' => 'templates',
  'label' => 'Search the template catalogue',
  'description' => 'Searches the 300+ CES templates (popups, forms, emails) by words, kind, tags (goal, season, industry, e.g. "Holidays & Seasons", "Sales & Promotions", "Newsletter") and FREE / PRO. Use the code with popups-create, forms-create or templates-install. Prefer a template over building from scratch: they are designed and tested.',
  'input' => [
    'query' => $S::str('Words in the name or tags (e.g. "black friday", "exit", "quiz", "restaurant").'),
    'kind' => $S::enum(['popup', 'form', 'email'], 'Kind of template.'),
    'tag' => $S::str('A tag (see tags in the answers).'),
    'edition' => $S::enum(['free', 'pro', 'any'], 'FREE, PRO or any (default any; PRO needs CES PRO to install).'),
    'limit' => $S::int('Most results (default 20).', ['minimum' => 1, 'maximum' => 100]),
  ],
  'run' => function ($a) use ($C) {
    $q = strtolower(trim((string) ($a['query'] ?? '')));
    $words = $q === '' ? [] : preg_split('/\s+/', $q);
    $out = [];
    $tags = [];
    foreach (CesAiTemplatesPpsgen::catalog() as $t) {
      $mods = (array) ($t['module'] ?? []);
      foreach ((array) ($t['tags'] ?? []) as $tg) {
        $tags[(string) $tg] = true;
      }
      if (!empty($a['kind'])) {
        $want = $a['kind'] === 'email' ? 'email_template' : $a['kind'];
        if (!in_array($want, $mods, true) && !in_array($a['kind'], $mods, true)) {
          continue;
        }
      }
      $ed = $a['edition'] ?? 'any';
      if (($ed === 'free' && !empty($t['pro'])) || ($ed === 'pro' && empty($t['pro']))) {
        continue;
      }
      if (!empty($a['tag']) && !in_array(strtolower((string) $a['tag']), array_map('strtolower', (array) ($t['tags'] ?? [])), true)) {
        continue;
      }
      $hay = strtolower((string) $t['name'] . ' ' . (string) $t['code'] . ' ' . implode(' ', (array) ($t['tags'] ?? [])) . ' ' . implode(' ', (array) ($t['features'] ?? [])));
      $ok = true;
      foreach ($words as $w) {
        if ($w !== '' && strpos($hay, $w) === false) {
          $ok = false;
          break;
        }
      }
      if (!$ok) {
        continue;
      }
      $out[] = ['code' => (string) $t['code'], 'name' => (string) $t['name'], 'kind' => $mods, 'tags' => (array) ($t['tags'] ?? []), 'features' => (array) ($t['features'] ?? []), 'pro' => !empty($t['pro']), 'can_install' => empty($t['pro']) || $C::pro(), 'preview' => (string) ($t['preview'] ?? '')];
      if (count($out) >= (int) ($a['limit'] ?? 20)) {
        break;
      }
    }
    return ['templates' => $out, 'all_tags' => array_keys($tags)];
  },
]);

CesAiPpsgen::add('templates-install', [
  'module' => 'templates',
  'label' => 'Install a template',
  'description' => 'Installs a catalogue template as a new popup, form or email template (with its form when it has one). Popups are created OFF. PRO templates need CES PRO.',
  'input' => ['code' => $S::str('Template code (templates-search).'), 'name' => $S::str('Name of the new item.'), 'kind' => $S::enum(['popup', 'form', 'email_template'], 'What to make (default: the template\'s own kind).')],
  'required' => ['code'],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $kind = (string) ($a['kind'] ?? '');
    if ($kind === '') {
      foreach (CesAiTemplatesPpsgen::catalog() as $t) {
        if ((string) $t['code'] === (string) $a['code']) {
          $mods = (array) $t['module'];
          $kind = in_array('popup', $mods, true) ? 'popup' : (in_array('form', $mods, true) ? 'form' : 'email_template');
          break;
        }
      }
    }
    $r = CesAiTemplatesPpsgen::install((string) $a['code'], (string) ($a['name'] ?? ''), $kind ?: 'popup');
    if (is_wp_error($r)) {
      return $r;
    }
    global $wpdb;
    if (!empty($r['popup_id'])) {
      $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['active' => 0], ['id' => (int) $r['popup_id']]);
    }
    $links = [];
    foreach (['popup_id' => 'popup', 'form_id' => 'form', 'email_template_id' => 'email_template'] as $k => $kindUrl) {
      if (!empty($r[$k])) {
        $links[$kindUrl] = $C::url($kindUrl, (int) $r[$k]);
      }
    }
    $obj = !empty($r['popup_id']) ? ['type' => 'popup', 'id' => (int) $r['popup_id']] : (!empty($r['form_id']) ? ['type' => 'form', 'id' => (int) $r['form_id']] : ['type' => 'email_template', 'id' => (int) ($r['email_template_id'] ?? 0)]);
    return ['ok' => true, 'popup_id' => (int) ($r['popup_id'] ?? 0), 'form_id' => (int) ($r['form_id'] ?? 0), 'email_template_id' => (int) ($r['email_template_id'] ?? 0), 'links' => $links, 'summary' => __('Template installed (popups stay off until you switch them live).', 'popup-by-supsystic'), '_object' => $obj];
  },
]);

/* ---------------------------------------------------------------- Plays */

final class CesAiPlaysPpsgen
{
  public static function plays()
  {
    $d = CesAiCesPpsgen::module('dashboard');
    return $d && method_exists($d, 'getPlays') ? $d->getPlays() : null;
  }
}

CesAiPpsgen::add('plays-list', [
  'module' => 'plays',
  'label' => 'List Plays',
  'description' => 'Plays are ready recipes for a goal (more enquiries, build an email list, welcome new leads, run a sale, book appointments, request reviews…): each one asks a few questions and builds the popup, the form, the emails and the automation. Lists the kinds with their questions and defaults, and the plays made on this site with their status.',
  'run' => function () {
    $p = CesAiPlaysPpsgen::plays();
    if (!$p) {
      return new WP_Error('unavailable', __('Plays are not available.', 'popup-by-supsystic'));
    }
    $kinds = [];
    foreach ($p->getDefinitions() as $type => $d) {
      $qs = [];
      foreach ((array) ($d['questions'] ?? []) as $q) {
        $qs[] = ['key' => (string) ($q['key'] ?? ''), 'type' => (string) ($q['type'] ?? ''), 'title' => wp_strip_all_tags((string) ($q['title'] ?? '')), 'default' => $q['default'] ?? null, 'options' => isset($q['options']) ? array_keys((array) $q['options']) : null];
      }
      $kinds[] = ['type' => (string) $type, 'title' => wp_strip_all_tags((string) ($d['title'] ?? $type)), 'goal' => wp_strip_all_tags((string) ($d['goal'] ?? '')), 'available' => $p->isAvailable((string) $type), 'questions' => $qs];
    }
    $made = [];
    foreach ($p->getPlays() as $pl) {
      $made[] = ['id' => (string) $pl['id'], 'type' => (string) $pl['type'], 'name' => (string) ($pl['name'] ?? ''), 'status' => (string) ($pl['status'] ?? 'draft'), 'parts' => (array) ($pl['parts'] ?? [])];
    }
    return ['kinds' => $kinds, 'plays' => $made, 'plays_url' => CesAiCesPpsgen::url('plays')];
  },
]);

CesAiPpsgen::add('plays-build', [
  'module' => 'plays',
  'label' => 'Build a Play',
  'description' => 'Builds a Play of one kind with the given answers (missing answers take the defaults from plays-list): it creates the popup, the form, the emails and the automation, all switched off. Then plays-switch puts it live.',
  'input' => ['type' => $S::str('Play kind (plays-list › kinds › type).'), 'answers' => $S::map('Question key → answer.')],
  'required' => ['type'],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $p = CesAiPlaysPpsgen::plays();
    if (!$p) {
      return new WP_Error('unavailable', __('Plays are not available.', 'popup-by-supsystic'));
    }
    $type = (string) $a['type'];
    $answers = array_merge($p->getDefaultAnswers($type), (array) ($a['answers'] ?? []));
    $r = $p->saveAnswers($type, $answers);
    if (empty($r['ok'])) {
      return new WP_Error('not_saved', wp_strip_all_tags((string) ($r['message'] ?? __('The play was not saved.', 'popup-by-supsystic'))));
    }
    $b = $p->build((string) $r['id']);
    if (empty($b['ok'])) {
      return new WP_Error('not_built', wp_strip_all_tags((string) ($b['message'] ?? __('The play was not built.', 'popup-by-supsystic'))));
    }
    $play = $p->getPlay((string) $r['id']);
    return ['ok' => true, 'id' => (string) $r['id'], 'name' => (string) ($play['name'] ?? ''), 'parts' => (array) ($play['parts'] ?? []), 'live' => false, 'summary' => sprintf(__('Play “%s” built (all parts off).', 'popup-by-supsystic'), $play['name'] ?? $type), 'plays_url' => $C::url('plays'), '_object' => ['type' => 'play', 'id' => 0]];
  },
]);

CesAiPpsgen::add('plays-switch', [
  'module' => 'plays',
  'label' => 'Put a Play live or off',
  'description' => 'Puts every part of a built Play live (its popup shows, its automation runs) or off. With CES Free one automation runs at a time: replace=true switches the running one off.',
  'input' => ['id' => $S::str('Play id.'), 'live' => $S::bool('Live or off.'), 'replace' => $S::bool('Free: switch off the running automation for this one.')],
  'required' => ['id', 'live'],
  'kind' => 'live',
  'confirm' => function ($a) {
    if (empty($a['live'])) {
      return null;
    }
    $p = CesAiPlaysPpsgen::plays();
    $play = $p ? $p->getPlay((string) $a['id']) : [];
    if (!$play) {
      return new WP_Error('not_found', __('No such play.', 'popup-by-supsystic'));
    }
    return ['category' => 'live', 'count' => 1, 'summary' => sprintf(__('Put the play “%s” live: its popup shows to visitors and its automation sends emails.', 'popup-by-supsystic'), $play['name'] ?? '')];
  },
  'run' => function ($a) {
    $p = CesAiPlaysPpsgen::plays();
    $r = $p ? $p->setLive((string) $a['id'], !empty($a['live']), !empty($a['replace'])) : ['ok' => false];
    if (empty($r['ok'])) {
      return new WP_Error((string) ($r['code'] ?? 'not_saved'), wp_strip_all_tags((string) ($r['message'] ?? __('The play was not switched.', 'popup-by-supsystic'))), $r);
    }
    return ['ok' => true, 'summary' => !empty($a['live']) ? __('Play is live.', 'popup-by-supsystic') : __('Play is off.', 'popup-by-supsystic'), '_undo' => ['tool' => 'plays-switch', 'id' => (string) $a['id'], 'live' => empty($a['live'])]];
  },
]);
