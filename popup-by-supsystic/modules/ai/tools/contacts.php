<?php
/**
 * CES AI tools: contacts, tags, lists (smart and manual), contact fields, CSV import / export, duplicates.
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiContactsPpsgen
{
  /**
   * The automations that are on and start for a contact who gets one of these tags or joins one of these lists (their
   * entry rules): giving them sends emails, so the plan is a "send" one. Names.
   */
  public static function startsAutomations(array $tagIds, array $listIds): array
  {
    global $wpdb;
    $tagIds = array_map('intval', $tagIds);
    $listIds = array_map('strval', array_filter($listIds));
    if (!$tagIds && !$listIds) {
      return [];
    }
    $out = [];
    $eca = CesAiCesPpsgen::eca();
    $newsletters = $eca && method_exists($eca, 'getNewsletterIds') ? array_map('intval', (array) $eca->getNewsletterIds()) : [];
    foreach ((array) $wpdb->get_results("SELECT id, name, settings FROM {$wpdb->prefix}ppsgen_eca_chains WHERE active = 1", ARRAY_A) as $c) {
      $s = CesAiCesPpsgen::json($c['settings'] ?? '');
      if (in_array((int) $c['id'], $newsletters, true)) {
        continue;
      }
      $entryTags = array_map('intval', (array) ($s['entry_tag_yes'] ?? []));
      if (array_intersect($tagIds, $entryTags) || (($s['entry_list_id'] ?? '') !== '' && in_array((string) $s['entry_list_id'], $listIds, true))) {
        $out[] = (string) $c['name'];
      }
    }
    return array_values(array_unique($out));
  }

  const BASE_SLUGS = ['email', 'first_name', 'last_name', 'phone'];

  /** Field types whose values are choices, not personal text: a part of the value may be searched */
  const CHOICE_TYPES = ['checkbox', 'radio', 'select', 'multiselect', 'rating', 'range', 'number'];

  /**
   * With personal data off for the AI, a text field (email, phone, names, text, dates…) matches only its whole value:
   * a search for a part of it would spell the value out letter by letter from the counts.
   */
  public static function exactOnly(string $slug): bool
  {
    return !CesAiGuardPpsgen::pii() && !in_array(self::fieldType($slug), self::CHOICE_TYPES, true);
  }

  /** Smart list filters of the AI with personal data off: choice fields only */
  public static function maskedFilterError(array $fields)
  {
    foreach (array_keys($fields) as $slug) {
      if (self::exactOnly(sanitize_key((string) $slug))) {
        return new WP_Error('pii_off', __('Personal data is off for the AI: a smart list filters only on choice fields (checkbox, select, rating…), tags and the like, not on the text of names, emails or phones.', 'popup-by-supsystic'));
      }
    }
    return null;
  }

  public static function fieldDefs(): array
  {
    static $defs = null;
    if ($defs === null) {
      $defs = [];
      foreach ((array) CesAiCesPpsgen::fields()->getAllContactFields(true) as $f) {
        $defs[(string) $f['slug']] = $f;
      }
    }
    return $defs;
  }

  public static function fieldType(string $slug): string
  {
    $d = self::fieldDefs();
    return isset($d[$slug]) ? (string) $d[$slug]['field_type'] : '';
  }

  // contacts.getContacts() arguments from the AI filters
  public static function queryArgs(array $a): array
  {
    $filters = [];
    $dynamic = [];
    if (!empty($a['query'])) {
      $q = trim((string) $a['query']);
      if (ctype_digit($q)) {
        $filters['id'] = (int) $q;
      } elseif (strpos($q, '@') !== false) {
        $dynamic['email'] = $q;
      } else {
        $dynamic['first_name'] = $q;
      }
    }
    if (!empty($a['state'])) {
      $filters['state'] = (string) $a['state'];
    }
    if (isset($a['verified'])) {
      $filters['verified'] = $a['verified'] ? '1' : 'x';
    }
    if (!empty($a['created_on'])) {
      $filters['created_at'] = (string) $a['created_on'];
    }
    if (!empty($a['list'])) {
      $filters['list_member'] = (string) $a['list'];
    }
    if (!empty($a['automation_id'])) {
      $filters['eca_entry'] = (int) $a['automation_id'];
    }
    if (!empty($a['tags'])) {
      $dynamic['tag_titles'] = CesAiCesPpsgen::tagIds((array) $a['tags']);
      if (!$dynamic['tag_titles']) {
        $dynamic['tag_titles'] = [0];
      }
    }
    foreach ((array) ($a['fields'] ?? []) as $slug => $v) {
      $slug = sanitize_key((string) $slug);
      if ($slug !== '' && isset(self::fieldDefs()[$slug]) && !is_array($v)) {
        $dynamic[$slug] = (string) $v;
      }
    }
    if ($dynamic) {
      $filters['dynamic'] = $dynamic;
      $exact = array_values(array_filter(array_keys($dynamic), function ($slug) {
        return $slug !== 'tag_titles' && self::exactOnly((string) $slug);
      }));
      if ($exact) {
        $filters['dynamic_exact'] = $exact;
      }
    }
    $order = ['created' => 'c.created_at', 'updated' => 'c.updated_at', 'activity' => 'contact_activity_at', 'id' => 'c.id'];
    return [
      'page' => max(1, (int) ($a['page'] ?? 1)),
      'per_page' => max(1, min(100, (int) ($a['per_page'] ?? 20))),
      'order_by' => $order[$a['order_by'] ?? 'created'] ?? 'c.created_at',
      'order_dir' => strtolower((string) ($a['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC',
      'dynamic_fields' => array_values(array_unique(array_merge(self::BASE_SLUGS, array_diff(array_keys($dynamic), ['tag_titles'])))),
      'filters' => $filters,
    ];
  }

  // Every id matching the filters (bulk actions, lists, export): page through
  public static function allIds(array $a, int $max): array
  {
    $args = self::queryArgs($a);
    $args['per_page'] = 500;
    $args['dynamic_fields'] = array_diff($args['dynamic_fields'], self::BASE_SLUGS) ?: ['email'];
    $ids = [];
    for ($p = 1; $p < 1000 && count($ids) < $max; $p++) {
      $args['page'] = $p;
      $res = CesAiCesPpsgen::contacts()->getContacts($args);
      $rows = (array) ($res['rows'] ?? []);
      foreach ($rows as $r) {
        $ids[] = (int) $r['id'];
      }
      if (count($rows) < 500) {
        break;
      }
    }
    return array_slice(array_values(array_unique($ids)), 0, $max);
  }

  public static function row(array $r): array
  {
    $name = trim((string) ($r['first_name'] ?? '') . ' ' . (string) ($r['last_name'] ?? ''));
    return [
      'id' => (int) $r['id'],
      'email' => CesAiGuardPpsgen::email($r['email'] ?? ''),
      'name' => CesAiGuardPpsgen::text($name),
      'phone' => CesAiGuardPpsgen::phone($r['phone'] ?? ''),
      'verified' => !empty($r['verified']),
      'tags' => array_values(array_filter(array_map('trim', explode(',', (string) ($r['tag_titles'] ?? ''))))),
      'created_at' => (string) ($r['created_at'] ?? ''),
    ];
  }

  public static function filterProps(): array
  {
    $S = 'CesAiSchemaPpsgen';
    return [
      'query' => $S::str('An id, an email (part of it works) or a first name.'),
      'state' => $S::enum(['hot', 'medium', 'warm', 'cold', 'unsubscribed', 'bounced', 'inactive', 'incoming', 'incoming_all'], 'Engagement state (as on the Contacts page).'),
      'tags' => $S::strs('Tag names or ids: the contact has all of them.'),
      'list' => $S::str('A list id (smart or manual list, see lists-list).'),
      'automation_id' => $S::int('Contacts who entered this automation.'),
      'verified' => $S::bool('Only verified (true) or only not verified (false).'),
      'created_on' => $S::str('Created on this day (YYYY-MM-DD).'),
      'fields' => $S::map('Field slug → text the field contains (e.g. {"company": "acme"}).'),
    ];
  }

  // Values of a contact's fields keyed by slug (masked unless personal data is allowed)
  public static function values(int $id): array
  {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT f.slug, f.label, f.field_type, v.value FROM {$wpdb->prefix}ppsgen_contact_field_values v INNER JOIN {$wpdb->prefix}ppsgen_contact_fields f ON f.id = v.field_id WHERE v.contact_id = %d", $id), ARRAY_A);
    $out = [];
    foreach ((array) $rows as $r) {
      if (in_array($r['field_type'], ['password'], true) || in_array($r['slug'], ['password', 'user_login'], true)) {
        continue;
      }
      $v = $r['value'];
      $dec = is_string($v) && $v !== '' && ($v[0] === '[' || $v[0] === '{') ? json_decode($v, true) : null;
      $out[$r['slug']] = ['label' => (string) $r['label'], 'type' => (string) $r['field_type'], 'value' => CesAiGuardPpsgen::field((string) $r['slug'], (string) $r['field_type'], is_array($dec) ? $dec : $v)];
    }
    return $out;
  }

  // Unknown slugs, secrets and wrong emails are refused before anything is written
  public static function checkFields(array $fields)
  {
    $defs = self::fieldDefs();
    $clean = [];
    foreach ($fields as $slug => $v) {
      $slug = (string) $slug;
      if (!isset($defs[$slug])) {
        return new WP_Error('unknown_field', sprintf(__('There is no contact field %s (see fields-list).', 'popup-by-supsystic'), $slug));
      }
      if ($defs[$slug]['field_type'] === 'password' || in_array($slug, ['password', 'user_login'], true)) {
        return new WP_Error('secret_field', __('Passwords and logins are not set by the AI.', 'popup-by-supsystic'));
      }
      if ($slug === 'email' && $v !== '' && !is_email((string) $v)) {
        return new WP_Error('bad_email', sprintf(__('%s is not an email address.', 'popup-by-supsystic'), (string) $v));
      }
      $clean[$slug] = is_array($v) ? array_map('sanitize_text_field', $v) : ($defs[$slug]['field_type'] === 'textarea' ? sanitize_textarea_field((string) $v) : sanitize_text_field((string) $v));
    }
    return $clean;
  }

  public static function listName(string $id): string
  {
    foreach (CesAiCesPpsgen::contacts()->getSavedContactLists() as $l) {
      if ((string) ($l['id'] ?? '') === $id) {
        return (string) $l['name'];
      }
    }
    return '';
  }

  public static function isManual(string $id): bool
  {
    foreach (CesAiCesPpsgen::contacts()->getManualLists() as $l) {
      if ((string) $l['id'] === $id) {
        return true;
      }
    }
    return false;
  }

  /* ---------------------------------------------------------------- CSV */

  public static function parseCsv(string $text, string $delim = ''): array
  {
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    if ($delim === '') {
      $first = strtok($text, "\n");
      $counts = [',' => substr_count((string) $first, ','), ';' => substr_count((string) $first, ';'), "\t" => substr_count((string) $first, "\t")];
      arsort($counts);
      $delim = (string) key($counts);
    }
    $rows = [];
    $h = fopen('php://temp', 'r+');
    fwrite($h, $text);
    rewind($h);
    while (($r = fgetcsv($h, 0, $delim, '"', '\\')) !== false) {
      if ($r === [null] || (count($r) === 1 && trim((string) $r[0]) === '')) {
        continue;
      }
      $rows[] = array_map(function ($c) {
        $c = trim((string) $c);
        // a CES export puts a quote before a value that starts like a formula: taken off
        return preg_match("/^'[=+\-@\t\r]/", $c) ? substr($c, 1) : $c;
      }, $r);
    }
    fclose($h);
    return $rows;
  }

  // "email", "E-mail", "First name" → field slugs; "tags" → tags; others ignored unless mapped
  public static function guessColumn(string $h): string
  {
    $k = strtolower(preg_replace('/[^a-z0-9]+/i', '_', trim($h)));
    $k = trim($k, '_');
    $alias = ['e_mail' => 'email', 'mail' => 'email', 'email_address' => 'email', 'firstname' => 'first_name', 'first' => 'first_name', 'name' => 'first_name', 'given_name' => 'first_name', 'lastname' => 'last_name', 'last' => 'last_name', 'surname' => 'last_name', 'family_name' => 'last_name', 'phone_number' => 'phone', 'mobile' => 'phone', 'tel' => 'phone', 'tag' => 'tags', 'tags' => 'tags', 'labels' => 'tags'];
    if (isset($alias[$k])) {
      return $alias[$k];
    }
    if (isset(self::fieldDefs()[$k])) {
      return $k;
    }
    return 'ignore';
  }
}

$S = 'CesAiSchemaPpsgen';
$C = 'CesAiCesPpsgen';
$G = 'CesAiGuardPpsgen';
$X = 'CesAiContactsPpsgen';

/* ---------------------------------------------------------------- contacts */

CesAiPpsgen::add('contacts-search', [
  'module' => 'contacts',
  'label' => 'Search contacts',
  'description' => 'Finds contacts by id, email, name, engagement state, tags, list, automation, verified, creation day or field text. Returns pages of contacts with id, email, name, phone, tags.',
  'input' => array_merge($X::filterProps(), $S::page(), [
    'order_by' => $S::enum(['created', 'updated', 'activity', 'id'], 'Sort by.'),
    'order' => $S::enum(['asc', 'desc'], 'Sort direction (default desc).'),
  ]),
  'pii' => true,
  'run' => function ($a) use ($X) {
    $res = CesAiCesPpsgen::contacts()->getContacts($X::queryArgs($a));
    $rows = array_map([$X, 'row'], (array) ($res['rows'] ?? []));
    return ['total' => (int) ($res['total'] ?? 0), 'page' => max(1, (int) ($a['page'] ?? 1)), 'contacts' => $rows, 'note' => CesAiGuardPpsgen::UNTRUSTED];
  },
]);

CesAiPpsgen::add('contacts-get', [
  'module' => 'contacts',
  'label' => 'Get a contact',
  'description' => 'One contact by id or email: all field values, tags, manual lists, automations, engagement (opens, clicks, orders, conversions) and recent history.',
  'input' => ['id' => $S::int('Contact id.'), 'email' => $S::str('Or the exact email.')],
  'pii' => true,
  'run' => function ($a) use ($X, $C, $G) {
    $m = $C::contacts();
    $id = (int) ($a['id'] ?? 0);
    if (!$id && !empty($a['email'])) {
      $id = (int) $m->getContactIdByEmail((string) $a['email']);
    }
    $p = $id ? $m->getContactPreview($id) : [];
    if (!$p) {
      return new WP_Error('not_found', __('No such contact.', 'popup-by-supsystic'));
    }
    $timeline = [];
    foreach ((array) $m->getContactTimeline($id) as $ev) {
      $item = ['type' => (string) ($ev['type'] ?? ''), 'title' => (string) ($ev['title'] ?? ''), 'time' => (string) ($ev['time'] ?? '')];
      if ($G::pii()) {
        $item['text'] = wp_strip_all_tags((string) ($ev['text'] ?? ''));
      }
      $timeline[] = $item;
    }
    $stats = method_exists($m, 'getContactEngagementStats') ? (array) $m->getContactEngagementStats($id) : [];
    return [
      'id' => $id,
      'verified' => !empty($p['verified']),
      'created_at' => $p['created_at'],
      'fields' => $X::values($id),
      'tags' => $p['tags'],
      'lists' => array_values(array_filter(array_map(function ($l) use ($p) {
        return in_array((string) $l['id'], array_map('strval', (array) $p['in_lists']), true) ? $l : null;
      }, (array) $p['lists']))),
      'automations' => array_values(array_filter((array) $p['automations'], function ($c) {
        return !empty($c['in_it']);
      })),
      'engagement' => $stats,
      'bounced' => class_exists('CesBouncePpsgen') ? (bool) CesBouncePpsgen::isBounced($id) : false,
      'history' => array_slice(array_reverse($timeline), 0, 30),
      'edit_url' => $C::url('contact', $id),
      'note' => CesAiGuardPpsgen::UNTRUSTED,
    ];
  },
]);

CesAiPpsgen::add('contacts-create', [
  'module' => 'contacts',
  'label' => 'Create a contact',
  'description' => 'Adds a contact with field values (slug → value, see fields-list), tags (names are created when new), manual lists and the verified mark. An existing email is not duplicated: the answer names it (or updates it with update_existing). Tags and lists can start automations.',
  'input' => [
    'email' => $S::str('Email address.'),
    'fields' => $S::map('Other field values by slug, e.g. {"first_name": "Ann", "company": "Acme"}.'),
    'tags' => $S::strs('Tag names or ids.'),
    'lists' => $S::strs('Manual list ids.'),
    'verified' => $S::bool('Mark as verified (consent confirmed).'),
    'update_existing' => $S::bool('When the email exists: add the values and tags to that contact.'),
  ],
  'kind' => 'write',
  'run' => function ($a) use ($X, $C) {
    $m = $C::contacts();
    $fields = (array) ($a['fields'] ?? []);
    if (!empty($a['email'])) {
      $fields['email'] = (string) $a['email'];
    }
    $fields = $X::checkFields($fields);
    if (is_wp_error($fields)) {
      return $fields;
    }
    if (empty($fields['email']) && empty($fields['phone'])) {
      return new WP_Error('invalid_input', __('A contact needs an email (or a phone).', 'popup-by-supsystic'));
    }
    $tagIds = $C::tagIds((array) ($a['tags'] ?? []), true);
    $existing = !empty($fields['email']) ? (int) $m->getContactIdByEmail($fields['email']) : 0;
    if ($existing) {
      if (empty($a['update_existing'])) {
        return ['ok' => false, 'exists' => true, 'id' => $existing, 'summary' => __('A contact with this email exists already.', 'popup-by-supsystic'), 'edit_url' => $C::url('contact', $existing)];
      }
      $m->saveContactFieldValues(['fields' => $fields, 'contact_id' => $existing, 'initiator' => 'ai']);
      if ($tagIds) {
        $m->addContactTags($tagIds, $existing, 'ai');
      }
      $id = $existing;
    } else {
      $id = (int) $m->createContactBySubmit(['fields' => $fields, 'tag_ids' => $tagIds, 'user_id' => 0, 'verified' => !empty($a['verified']) ? 1 : 0, 'initiator' => 'ai']);
      if (!$id) {
        return new WP_Error('not_saved', __('The contact was not saved.', 'popup-by-supsystic'));
      }
      if (method_exists($m, 'triggerContactUpdated')) {
        $m->triggerContactUpdated($id);
      }
    }
    foreach ((array) ($a['lists'] ?? []) as $lid) {
      if ($X::isManual((string) $lid)) {
        $m->addContactsToManualList((string) $lid, [$id]);
      }
    }
    return [
      'ok' => true,
      'id' => $id,
      'updated_existing' => (bool) $existing,
      'summary' => $existing ? sprintf(__('Contact #%d updated.', 'popup-by-supsystic'), $id) : sprintf(__('Contact #%d created.', 'popup-by-supsystic'), $id),
      'edit_url' => $C::url('contact', $id),
      '_object' => ['type' => 'contact', 'id' => $id],
      '_undo' => $existing ? null : ['tool' => 'contacts-delete', 'ids' => [$id]],
    ];
  },
]);

CesAiPpsgen::add('contacts-update', [
  'module' => 'contacts',
  'label' => 'Update a contact',
  'description' => 'Changes field values (only the ones given), adds or removes tags, puts the contact in or out of manual lists, marks it verified. Tags and lists can start automations.',
  'input' => [
    'id' => $S::int('Contact id.'),
    'fields' => $S::map('Field values by slug to set.'),
    'add_tags' => $S::strs('Tag names or ids to add (new names are created).'),
    'remove_tags' => $S::strs('Tag names or ids to remove.'),
    'add_to_lists' => $S::strs('Manual list ids to add the contact to.'),
    'remove_from_lists' => $S::strs('Manual list ids to take the contact out of.'),
    'verified' => $S::bool('Verified mark.'),
  ],
  'required' => ['id'],
  'kind' => 'write',
  // a tag or a list that starts a running automation sends its emails to the contact: the send yes
  'confirm' => function ($a) {
    $starts = CesAiContactsPpsgen::startsAutomations(CesAiCesPpsgen::tagIds((array) ($a['add_tags'] ?? [])), (array) ($a['add_to_lists'] ?? []));
    return $starts ? ['category' => 'send', 'count' => 1, 'summary' => sprintf(__('Contact #%1$d: this starts the automation %2$s for them — they get its emails.', 'popup-by-supsystic'), (int) $a['id'], implode(', ', $starts))] : null;
  },
  'run' => function ($a) use ($X, $C) {
    global $wpdb;
    $m = $C::contacts();
    $id = (int) $a['id'];
    if (!$m->getContactById($id)) {
      return new WP_Error('not_found', __('No such contact.', 'popup-by-supsystic'));
    }
    $undo = ['tool' => 'contacts-update', 'id' => $id, 'fields' => [], 'add_tags' => [], 'remove_tags' => []];
    $done = [];
    if (!empty($a['fields'])) {
      $fields = $X::checkFields((array) $a['fields']);
      if (is_wp_error($fields)) {
        return $fields;
      }
      foreach (array_keys($fields) as $slug) {
        $undo['fields'][$slug] = (string) $m->getContactFieldValueBySlug($id, $slug);
      }
      $m->saveContactFieldValues(['fields' => $fields, 'contact_id' => $id, 'initiator' => 'ai']);
      $done[] = sprintf(_n('%d field', '%d fields', count($fields), 'popup-by-supsystic'), count($fields));
    }
    if (!empty($a['add_tags'])) {
      $added = (array) $m->addContactTags($C::tagIds((array) $a['add_tags'], true), $id, 'ai');
      $undo['remove_tags'] = array_map('intval', $added);
      $done[] = sprintf(_n('+%d tag', '+%d tags', count($added), 'popup-by-supsystic'), count($added));
    }
    if (!empty($a['remove_tags'])) {
      $removed = (array) $m->deleteContactTags($C::tagIds((array) $a['remove_tags']), $id, 'ai');
      $undo['add_tags'] = array_map('intval', $removed);
      $done[] = sprintf(_n('−%d tag', '−%d tags', count($removed), 'popup-by-supsystic'), count($removed));
    }
    foreach ((array) ($a['add_to_lists'] ?? []) as $lid) {
      if ($X::isManual((string) $lid)) {
        $m->addContactsToManualList((string) $lid, [$id]);
        $done[] = sprintf(__('in list %s', 'popup-by-supsystic'), $X::listName((string) $lid));
      }
    }
    foreach ((array) ($a['remove_from_lists'] ?? []) as $lid) {
      if ($X::isManual((string) $lid)) {
        $m->removeContactsFromManualList((string) $lid, [$id]);
        $done[] = sprintf(__('out of list %s', 'popup-by-supsystic'), $X::listName((string) $lid));
      }
    }
    if (isset($a['verified'])) {
      $wpdb->update("{$wpdb->prefix}ppsgen_contacts", ['verified' => $a['verified'] ? 1 : 0, 'updated_at' => current_time('mysql')], ['id' => $id]);
      $done[] = $a['verified'] ? __('verified', 'popup-by-supsystic') : __('not verified', 'popup-by-supsystic');
    }
    if (method_exists($m, 'triggerContactUpdated') && (!empty($a['fields']) || isset($a['verified']))) {
      $m->triggerContactUpdated($id);
    }
    return ['ok' => true, 'id' => $id, 'summary' => sprintf(__('Contact #%1$d: %2$s.', 'popup-by-supsystic'), $id, $done ? implode(', ', $done) : __('nothing to change', 'popup-by-supsystic')), 'edit_url' => $C::url('contact', $id), '_object' => ['type' => 'contact', 'id' => $id], '_undo' => $undo];
  },
]);

CesAiPpsgen::add('contacts-delete', [
  'module' => 'contacts',
  'label' => 'Delete contacts',
  'description' => 'Deletes contacts for good, with their field values, tags, list places, automation progress and form entries. Cannot be undone.',
  'input' => ['ids' => $S::ids('Contact ids.')],
  'required' => ['ids'],
  'kind' => 'delete',
  'confirm' => function ($a) {
    $n = count(array_unique(array_map('intval', (array) $a['ids'])));
    return ['category' => 'delete', 'count' => $n, 'summary' => sprintf(_n('Delete %d contact for good (with its form entries and automation progress). This cannot be undone.', 'Delete %d contacts for good (with their form entries and automation progress). This cannot be undone.', $n, 'popup-by-supsystic'), $n)];
  },
  'run' => function ($a) use ($C) {
    $ids = array_slice(array_values(array_unique(array_map('intval', (array) $a['ids']))), 0, CesAiSettingsPpsgen::limit('bulk_ids'));
    $m = $C::contacts();
    $n = 0;
    foreach ($ids as $id) {
      if ($m->getContactById($id) && $m->deleteContact($id) !== false) {
        $n++;
      }
    }
    return ['ok' => true, 'deleted' => $n, 'summary' => sprintf(_n('%d contact deleted.', '%d contacts deleted.', $n, 'popup-by-supsystic'), $n)];
  },
]);

CesAiPpsgen::add('contacts-bulk', [
  'module' => 'contacts',
  'label' => 'Change many contacts',
  'description' => 'One action for many contacts, chosen by ids or by the same filters as contacts-search: add or remove tags, add to or remove from a manual list, mark verified, add to an automation (they get its emails), unsubscribe from all campaigns, mark or clear bounced.',
  'input' => array_merge(['ids' => $S::ids('Contact ids (or use the filters).')], $X::filterProps(), [
    'action' => $S::enum(['add_tags', 'remove_tags', 'add_to_list', 'remove_from_list', 'verify', 'add_to_automation', 'unsubscribe', 'mark_bounced', 'clear_bounced'], 'What to do.'),
    'tags' => $S::strs('For add_tags / remove_tags: tag names or ids.'),
    'list_id' => $S::str('For add_to_list / remove_from_list: manual list id.'),
    'automation_id' => $S::int('For add_to_automation: automation id. (When filtering, use it as a filter only with another action.)'),
  ]),
  'required' => ['action'],
  'kind' => 'write',
  'confirm' => function ($a) use ($X) {
    $ids = !empty($a['ids']) ? array_unique(array_map('intval', (array) $a['ids'])) : $X::allIds(array_diff_key($a, ['automation_id' => 1]), CesAiSettingsPpsgen::limit('bulk_ids'));
    $n = count($ids);
    $send = in_array($a['action'], ['add_to_automation'], true);
    $what = [
      'add_tags' => _n('add the tags %2$s to %1$d contact', 'add the tags %2$s to %1$d contacts', $n, 'popup-by-supsystic'),
      'remove_tags' => _n('remove the tags %2$s from %1$d contact', 'remove the tags %2$s from %1$d contacts', $n, 'popup-by-supsystic'),
      'add_to_list' => _n('add %1$d contact to the list %2$s', 'add %1$d contacts to the list %2$s', $n, 'popup-by-supsystic'),
      'remove_from_list' => _n('take %1$d contact out of the list %2$s', 'take %1$d contacts out of the list %2$s', $n, 'popup-by-supsystic'),
      'verify' => _n('mark %1$d contact verified', 'mark %1$d contacts verified', $n, 'popup-by-supsystic'),
      'add_to_automation' => _n('add %1$d contact to the automation %2$s (they get its emails)', 'add %1$d contacts to the automation %2$s (they get its emails)', $n, 'popup-by-supsystic'),
      'unsubscribe' => _n('unsubscribe %1$d contact from every campaign', 'unsubscribe %1$d contacts from every campaign', $n, 'popup-by-supsystic'),
      'mark_bounced' => _n('mark %1$d contact bounced (no more emails)', 'mark %1$d contacts bounced (no more emails)', $n, 'popup-by-supsystic'),
      'clear_bounced' => _n('clear the bounced mark of %1$d contact', 'clear the bounced mark of %1$d contacts', $n, 'popup-by-supsystic'),
    ][$a['action']];
    $obj = !empty($a['tags']) ? implode(', ', (array) $a['tags']) : (!empty($a['list_id']) ? $X::listName((string) $a['list_id']) : (!empty($a['automation_id']) ? '#' . (int) $a['automation_id'] : ''));
    $summary = ucfirst(sprintf($what, $n, $obj)) . '.';
    // a tag or a list that starts a running automation sends its emails: a "send" plan
    if (in_array($a['action'], ['add_tags', 'add_to_list'], true)) {
      $starts = $X::startsAutomations($a['action'] === 'add_tags' ? CesAiCesPpsgen::tagIds((array) ($a['tags'] ?? [])) : [], $a['action'] === 'add_to_list' ? [(string) ($a['list_id'] ?? '')] : []);
      if ($starts) {
        $send = true;
        $summary .= ' ' . sprintf(__('This starts the automation %s for them: they get its emails.', 'popup-by-supsystic'), implode(', ', $starts));
      }
    }
    return ['category' => $send ? 'send' : 'bulk', 'count' => $send ? max($n, CesAiSettingsPpsgen::get()['bulk_threshold'] + 1) : $n, 'summary' => $summary];
  },
  'run' => function ($a) use ($X, $C) {
    $m = $C::contacts();
    $max = CesAiSettingsPpsgen::limit('bulk_ids');
    $ids = !empty($a['ids']) ? array_slice(array_values(array_unique(array_map('intval', (array) $a['ids']))), 0, $max) : $X::allIds(array_diff_key($a, ['automation_id' => 1]), $max);
    $n = 0;
    switch ($a['action']) {
      case 'add_tags':
        $r = $m->bulkAddTagsToContacts($ids, $C::tagIds((array) ($a['tags'] ?? []), true), 'ai');
        $n = (int) ($r['updated_contacts'] ?? 0);
        break;
      case 'remove_tags':
        $r = $m->bulkDeleteTagsFromContacts($ids, $C::tagIds((array) ($a['tags'] ?? [])), 'ai');
        $n = (int) ($r['updated_contacts'] ?? 0);
        break;
      case 'add_to_list':
      case 'remove_from_list':
        $lid = (string) ($a['list_id'] ?? '');
        if (!$X::isManual($lid)) {
          return new WP_Error('not_found', __('Not a manual list (see lists-list).', 'popup-by-supsystic'));
        }
        $n = (int) ($a['action'] === 'add_to_list' ? $m->addContactsToManualList($lid, $ids) : $m->removeContactsFromManualList($lid, $ids));
        break;
      case 'verify':
        foreach ($ids as $id) {
          $m->verifyContact($id);
          $n++;
        }
        break;
      case 'add_to_automation':
        $chain = (int) ($a['automation_id'] ?? 0);
        if (!$chain || !$C::eca()->getChainById($chain)) {
          return new WP_Error('not_found', __('No such automation.', 'popup-by-supsystic'));
        }
        foreach ($ids as $id) {
          $r = (array) $m->addContactToAutomation($id, $chain);
          if (!empty($r['ok'])) {
            $n++;
          }
        }
        break;
      case 'unsubscribe':
        global $wpdb;
        $eca = $C::eca();
        foreach ($ids as $id) {
          $chains = (array) $wpdb->get_col($wpdb->prepare("SELECT DISTINCT chain_id FROM {$wpdb->prefix}ppsgen_eca_flow WHERE contact_id = %d AND status = 'active'", $id));
          foreach ($chains as $chain) {
            $eca->unsubscribeContact($id, (int) $chain, 0);
          }
          $n++;
        }
        break;
      case 'mark_bounced':
      case 'clear_bounced':
        if (!class_exists('CesBouncePpsgen')) {
          require_once PPSGEN_PLUGIN_DIR . 'modules/contact/bounce.php';
        }
        foreach ($ids as $id) {
          if ($a['action'] === 'mark_bounced') {
            CesBouncePpsgen::mark($id, 'ai');
          } else {
            CesBouncePpsgen::markDeliverable($id);
          }
          $n++;
        }
        break;
    }
    return ['ok' => true, 'selected' => count($ids), 'changed' => $n, 'summary' => sprintf(_n('%1$s: %2$d of %3$d contact changed.', '%1$s: %2$d of %3$d contacts changed.', count($ids), 'popup-by-supsystic'), $a['action'], $n, count($ids))];
  },
]);

CesAiPpsgen::add('contacts-merge', [
  'module' => 'contacts',
  'label' => 'Merge two contacts',
  'description' => 'Moves everything of one contact (missing field values, tags, lists, automations, form entries, history) into another and deletes the first one.',
  'input' => ['from_id' => $S::int('The contact that goes away.'), 'into_id' => $S::int('The contact that stays.')],
  'required' => ['from_id', 'into_id'],
  'kind' => 'delete',
  'confirm' => function ($a) {
    return ['category' => 'delete', 'count' => 1, 'summary' => sprintf(__('Merge contact #%1$d into #%2$d: #%1$d is deleted after its data moves. This cannot be undone.', 'popup-by-supsystic'), (int) $a['from_id'], (int) $a['into_id'])];
  },
  'run' => function ($a) use ($C) {
    $from = (int) $a['from_id'];
    $into = (int) $a['into_id'];
    $m = $C::contacts();
    if ($from === $into || !$m->getContactById($from) || !$m->getContactById($into)) {
      return new WP_Error('invalid_input', __('Two different existing contacts are needed.', 'popup-by-supsystic'));
    }
    if (!$m->mergeContacts($from, $into)) {
      return new WP_Error('not_saved', __('The contacts were not merged.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'id' => $into, 'summary' => sprintf(__('Contact #%1$d merged into #%2$d.', 'popup-by-supsystic'), $from, $into), 'edit_url' => $C::url('contact', $into), '_object' => ['type' => 'contact', 'id' => $into]];
  },
]);

CesAiPpsgen::add('contacts-duplicates', [
  'module' => 'contacts',
  'label' => 'Find duplicate contacts',
  'description' => 'Groups of contacts with the same email (case and spaces ignored) or the same phone digits. Merge them with contacts-merge.',
  'input' => ['by' => $S::enum(['email', 'phone'], 'Match by (default email).'), 'limit' => $S::int('Most groups (default 50).', ['minimum' => 1, 'maximum' => 500])],
  'pii' => true,
  'run' => function ($a) use ($C) {
    global $wpdb;
    $by = ($a['by'] ?? 'email') === 'phone' ? 'phone' : 'email';
    $fid = (int) $C::fields()->getContactFieldIdBySlug($by);
    if (!$fid) {
      return ['groups' => []];
    }
    $key = $by === 'email' ? 'LOWER(TRIM(v.value))' : "REGEXP_REPLACE(v.value, '[^0-9]', '')";
    $limit = max(1, min(500, (int) ($a['limit'] ?? 50)));
    $sql = "SELECT {$key} AS k, GROUP_CONCAT(v.contact_id ORDER BY v.contact_id) AS ids, COUNT(*) AS n FROM {$wpdb->prefix}ppsgen_contact_field_values v INNER JOIN {$wpdb->prefix}ppsgen_contacts c ON c.id = v.contact_id WHERE v.field_id = %d AND v.value <> '' GROUP BY k HAVING n > 1 ORDER BY n DESC LIMIT {$limit}";
    $rows = $wpdb->get_results($wpdb->prepare($sql, $fid), ARRAY_A);
    if ($rows === null && $by === 'phone') {
      // MySQL without REGEXP_REPLACE: same text only
      $rows = $wpdb->get_results($wpdb->prepare(str_replace($key, 'TRIM(v.value)', $sql), $fid), ARRAY_A);
    }
    $groups = [];
    foreach ((array) $rows as $r) {
      $groups[] = ['value' => $by === 'email' ? CesAiGuardPpsgen::email($r['k']) : CesAiGuardPpsgen::phone($r['k']), 'ids' => array_map('intval', explode(',', (string) $r['ids'])), 'count' => (int) $r['n']];
    }
    return ['by' => $by, 'groups' => $groups, 'summary' => sprintf(_n('%d group of duplicates.', '%d groups of duplicates.', count($groups), 'popup-by-supsystic'), count($groups))];
  },
]);

CesAiPpsgen::add('contacts-import', [
  'module' => 'contacts',
  'label' => 'Import contacts from CSV',
  'description' => 'Imports contacts from CSV text (or a CSV file in the Media Library). First call with dry_run (the default) to get a report: columns and their fields, new / existing / bad rows, a sample. Then call with dry_run=false. Columns map to field slugs, "tags" (comma-separated names) or "ignore"; tag_columns makes the values of a column tags too while it still fills its field (e.g. a city as its field and as a tag), so one import does both; tags and a list can be given for every row; existing emails are skipped or updated. New contacts can start automations (by their tags or list).',
  'input' => [
    'csv' => $S::str('The CSV text with a header row.'),
    'file_id' => $S::int('Or the id of a CSV file in the Media Library.'),
    'delimiter' => $S::enum([',', ';', 'tab'], 'Column separator (guessed when not given).'),
    'mapping' => $S::map('Header (or column number from 1) → field slug, "tags" or "ignore". Unmapped headers are guessed (email, first name, last name, phone, tags, field slugs).'),
    'tags' => $S::strs('Tags for every imported contact (names are created when new).'),
    'tag_columns' => $S::strs('Headers (or column numbers from 1) whose values also become tags; the column still goes where mapping sends it.'),
    'list_id' => $S::str('Put every contact in this manual list.'),
    'new_list' => $S::str('Or make a new manual list with this name.'),
    'on_duplicate' => $S::enum(['skip', 'update'], 'An email that exists: skip it (default) or add the values and tags to it.'),
    'verified' => $S::bool('Mark new contacts verified (only when they gave consent).'),
    'dry_run' => $S::bool('Report only, change nothing (default true).'),
  ],
  'kind' => 'write',
  'confirm' => function ($a) use ($X) {
    if (!isset($a['dry_run']) || $a['dry_run']) {
      return null;
    }
    $rows = CesAiImportPpsgen::rows($a);
    if (is_wp_error($rows)) {
      return $rows;
    }
    $n = max(0, count($rows) - 1);
    // the plan says what the import really does: an update of existing contacts is not "import as contacts"
    $plan = CesAiImportPpsgen::run(array_merge($a, ['dry_run' => true]));
    if (is_wp_error($plan)) {
      return $plan;
    }
    $new = (int) ($plan['stats']['new'] ?? 0);
    $upd = (int) ($plan['stats']['updated'] ?? 0);
    if ($upd > 0 && $new > 0) {
      $summary = sprintf(__('Import the CSV: %1$d new contacts, %2$d existing contacts updated with its values and tags.', 'popup-by-supsystic'), $new, $upd);
    } elseif ($upd > 0) {
      $summary = sprintf(_n('Update %d existing contact from the CSV with its values and tags.', 'Update %d existing contacts from the CSV with their values and tags.', $upd, 'popup-by-supsystic'), $upd);
    } else {
      $summary = sprintf(_n('Import %d CSV row as contacts.', 'Import %d CSV rows as contacts.', $n, 'popup-by-supsystic'), $n);
    }
    return ['category' => 'bulk', 'count' => $n, 'summary' => $summary];
  },
  'run' => function ($a) {
    return CesAiImportPpsgen::run($a);
  },
]);

CesAiPpsgen::add('contacts-export', [
  'module' => 'contacts',
  'label' => 'Export contacts to CSV',
  'description' => 'CSV text of the contacts matching the filters (id, email, names, phone, tags, verified, created, plus the fields asked). Needs personal data allowed in AI › Permissions.',
  'input' => array_merge($X::filterProps(), [
    'ids' => $S::ids('Or these contact ids.'),
    'columns' => $S::strs('More field slugs to add as columns.'),
  ]),
  'pii' => true,
  'run' => function ($a) use ($X, $C) {
    if (!CesAiGuardPpsgen::pii()) {
      return new WP_Error('pii_off', __('Export gives personal data: allow it first in AI › Permissions (a person does this).', 'popup-by-supsystic'));
    }
    $max = min(2000, CesAiSettingsPpsgen::limit('export_rows'));
    $ids = !empty($a['ids']) ? array_slice(array_map('intval', (array) $a['ids']), 0, $max) : $X::allIds($a, $max);
    $extra = array_values(array_filter((array) ($a['columns'] ?? []), function ($s) use ($X) {
      return isset($X::fieldDefs()[$s]) && !in_array($s, array_merge($X::BASE_SLUGS, ['password', 'user_login']), true);
    }));
    $m = $C::contacts();
    $h = fopen('php://temp', 'r+');
    fputcsv($h, array_merge(['id', 'email', 'first_name', 'last_name', 'phone', 'tags', 'verified', 'created_at'], $extra));
    foreach ($ids as $id) {
      $c = $m->getContactById($id);
      if (!$c) {
        continue;
      }
      $tags = (array) $C::tags()->getTagsByContactId($id, true);
      $line = [$id];
      foreach ($X::BASE_SLUGS as $s) {
        $line[] = (string) $m->getContactFieldValueBySlug($id, $s);
      }
      $line = [$id, $line[1], $line[2], $line[3], $line[4], implode(', ', $tags), !empty($c['verified']) ? '1' : '0', (string) $c['created_at']];
      foreach ($extra as $s) {
        $line[] = (string) $m->getContactFieldValueBySlug($id, $s);
      }
      // a cell that starts like a formula is written as text (CSV injection)
      $line = array_map(function ($v) {
        $v = (string) $v;
        return $v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) ? "'" . $v : $v;
      }, $line);
      fputcsv($h, $line);
    }
    rewind($h);
    $csv = stream_get_contents($h);
    fclose($h);
    return ['rows' => count($ids), 'csv' => $csv, 'summary' => sprintf(_n('%d contact exported.', '%d contacts exported.', count($ids), 'popup-by-supsystic'), count($ids))];
  },
]);

/* ---------------------------------------------------------------- tags */

CesAiPpsgen::add('tags-list', [
  'module' => 'contacts',
  'label' => 'List tags',
  'description' => 'Every contact tag with its id and how many contacts have it.',
  'input' => ['query' => $S::str('Part of the tag name.')],
  'run' => function ($a) {
    global $wpdb;
    $p = $wpdb->prefix;
    $where = '';
    if (!empty($a['query'])) {
      $where = $wpdb->prepare(' WHERE t.slug LIKE %s', '%' . $wpdb->esc_like(sanitize_title((string) $a['query'])) . '%');
    }
    $rows = $wpdb->get_results("SELECT t.id, t.slug, COUNT(DISTINCT ct.contact_id) AS contacts FROM {$p}ppsgen_contact_tags t LEFT JOIN {$p}ppsgen_contact_to_tags ct ON ct.tag_id = t.id{$where} GROUP BY t.id ORDER BY t.slug ASC", ARRAY_A);
    return ['tags' => array_map(function ($r) {
      return ['id' => (int) $r['id'], 'name' => (string) $r['slug'], 'contacts' => (int) $r['contacts']];
    }, (array) $rows)];
  },
]);

CesAiPpsgen::add('tags-create', [
  'module' => 'contacts',
  'label' => 'Create tags',
  'description' => 'Makes tags (lowercase-dash names like spring-offer). Existing names are returned as they are.',
  'input' => ['names' => $S::strs('Tag names.')],
  'required' => ['names'],
  'kind' => 'write',
  'idempotent' => true,
  'run' => function ($a) use ($C) {
    $out = [];
    foreach ((array) $a['names'] as $n) {
      $id = $C::createTag((string) $n);
      if ($id) {
        $out[] = ['id' => $id, 'name' => sanitize_title((string) $n)];
      }
    }
    return ['ok' => true, 'tags' => $out, 'summary' => sprintf(_n('%d tag ready.', '%d tags ready.', count($out), 'popup-by-supsystic'), count($out))];
  },
]);

CesAiPpsgen::add('tags-rename', [
  'module' => 'contacts',
  'label' => 'Rename a tag',
  'description' => 'Gives a tag a new name (contacts keep it).',
  'input' => ['id' => $S::int('Tag id.'), 'name' => $S::str('New name.')],
  'required' => ['id', 'name'],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    global $wpdb;
    $id = (int) $a['id'];
    $slug = sanitize_title((string) $a['name']);
    $t = $wpdb->prefix . 'ppsgen_contact_tags';
    $old = (string) $wpdb->get_var($wpdb->prepare("SELECT slug FROM {$t} WHERE id = %d", $id));
    if ($old === '') {
      return new WP_Error('not_found', __('No such tag.', 'popup-by-supsystic'));
    }
    if ($slug === '' || (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t} WHERE slug = %s AND id <> %d", $slug, $id))) {
      return new WP_Error('name_taken', __('That name is empty or another tag has it.', 'popup-by-supsystic'));
    }
    $wpdb->update($t, ['slug' => $slug, 'updated_at' => current_time('mysql')], ['id' => $id]);
    return ['ok' => true, 'id' => $id, 'name' => $slug, 'summary' => sprintf(__('Tag %1$s is now %2$s.', 'popup-by-supsystic'), $old, $slug), '_object' => ['type' => 'tag', 'id' => $id], '_undo' => ['tool' => 'tags-rename', 'id' => $id, 'name' => $old]];
  },
]);

CesAiPpsgen::add('tags-delete', [
  'module' => 'contacts',
  'label' => 'Delete tags',
  'description' => 'Deletes tags and takes them off every contact. Campaign rules that used them stop matching.',
  'input' => ['ids' => $S::ids('Tag ids.')],
  'required' => ['ids'],
  'kind' => 'delete',
  'confirm' => function ($a) {
    global $wpdb;
    $ids = array_map('intval', (array) $a['ids']);
    $n = $ids ? (int) $wpdb->get_var("SELECT COUNT(DISTINCT contact_id) FROM {$wpdb->prefix}ppsgen_contact_to_tags WHERE tag_id IN (" . implode(',', $ids) . ')') : 0;
    return ['category' => 'delete', 'count' => count($ids), 'summary' => sprintf(
      /* translators: 1: "Delete 2 tags", 2: "5 contacts lose them" */
      __('%1$s; %2$s. This cannot be undone.', 'popup-by-supsystic'),
      sprintf(_n('Delete %d tag', 'Delete %d tags', count($ids), 'popup-by-supsystic'), count($ids)),
      count($ids) === 1 ? sprintf(_n('%d contact loses it', '%d contacts lose it', $n, 'popup-by-supsystic'), $n) : sprintf(_n('%d contact loses them', '%d contacts lose them', $n, 'popup-by-supsystic'), $n)
    )];
  },
  'run' => function ($a) use ($C) {
    $n = 0;
    foreach (array_map('intval', (array) $a['ids']) as $id) {
      if ($C::tags()->deleteContactTag($id) !== false) {
        $n++;
      }
    }
    return ['ok' => true, 'deleted' => $n, 'summary' => sprintf(_n('%d tag deleted.', '%d tags deleted.', $n, 'popup-by-supsystic'), $n)];
  },
]);

/* ---------------------------------------------------------------- lists */

CesAiPpsgen::add('lists-list', [
  'module' => 'contacts',
  'label' => 'List contact lists',
  'description' => 'Smart lists (saved filters, contacts come and go by themselves) and manual lists (contacts added by hand), with how many contacts each has.',
  'input' => ['query' => $S::str('Part of the name.')],
  'run' => function ($a) use ($C) {
    $m = $C::contacts();
    $q = trim((string) ($a['query'] ?? ''));
    $out = [];
    foreach ($m->getSavedContactLists() as $l) {
      if ($q !== '' && mb_stripos((string) ($l['name'] ?? ''), $q) === false) {
        continue;
      }
      $manual = ($l['kind'] ?? '') === 'manual';
      $count = $manual ? count((array) $m->getManualListContactIds((string) $l['id'])) : count((array) $m->getContactIdsBySavedList((string) $l['id']));
      $out[] = ['id' => (string) $l['id'], 'name' => (string) $l['name'], 'kind' => $manual ? 'manual' : 'smart', 'contacts' => $count];
    }
    return ['total' => count($out), 'lists' => $out];
  },
]);

CesAiPpsgen::add('lists-create', [
  'module' => 'contacts',
  'label' => 'Create a list',
  'description' => 'A manual list (add contacts with lists-members or contacts-bulk) or a smart list from filters (contacts who have all tags, verified, created on a day, field contains).',
  'input' => [
    'name' => $S::str('List name.'),
    'kind' => $S::enum(['manual', 'smart'], 'manual (default) or smart.'),
    'tags' => $S::strs('Smart: contacts with all these tags.'),
    'verified' => $S::bool('Smart: verified or not.'),
    'created_on' => $S::str('Smart: created on this day (YYYY-MM-DD).'),
    'fields' => $S::map('Smart: field slug → text it contains.'),
  ],
  'required' => ['name'],
  'kind' => 'write',
  'run' => function ($a) use ($X, $C) {
    $masked = $X::maskedFilterError((array) ($a['fields'] ?? []));
    if ($masked) {
      return $masked;
    }
    $m = $C::contacts();
    if (($a['kind'] ?? 'manual') === 'manual') {
      $r = $m->createManualList((string) $a['name']);
    } else {
      $f = [];
      if (!empty($a['tags'])) {
        $f['filter_dynamic_tag_titles[]'] = array_map('strval', $C::tagIds((array) $a['tags']));
      }
      if (isset($a['verified'])) {
        $f['filter_verified'] = $a['verified'] ? '1' : 'x';
      }
      if (!empty($a['created_on'])) {
        $f['filter_created_at'] = (string) $a['created_on'];
      }
      $cols = [];
      foreach ((array) ($a['fields'] ?? []) as $slug => $v) {
        if (isset($X::fieldDefs()[$slug]) && !is_array($v)) {
          $f['filter_dynamic_' . $slug] = (string) $v;
          $cols[] = (string) $slug;
        }
      }
      if ($cols) {
        $f['columns[]'] = $cols;
      }
      $r = $m->saveSavedContactList((string) $a['name'], $f);
    }
    if (empty($r['ok'])) {
      return new WP_Error('not_saved', (string) ($r['message'] ?? __('The list was not saved.', 'popup-by-supsystic')));
    }
    return ['ok' => true, 'id' => (string) $r['id'], 'name' => (string) $r['name'], 'summary' => sprintf(__('List %s created.', 'popup-by-supsystic'), $r['name']), '_object' => ['type' => 'list', 'id' => 0], '_undo' => ['tool' => 'lists-delete', 'id' => (string) $r['id']]];
  },
]);

CesAiPpsgen::add('lists-rename', [
  'module' => 'contacts',
  'label' => 'Rename a list',
  'description' => 'Gives a list a new name.',
  'input' => ['id' => $S::str('List id.'), 'name' => $S::str('New name.')],
  'required' => ['id', 'name'],
  'kind' => 'write',
  'run' => function ($a) use ($X, $C) {
    $old = $X::listName((string) $a['id']);
    if ($old === '') {
      return new WP_Error('not_found', __('No such list.', 'popup-by-supsystic'));
    }
    $r = $C::contacts()->renameSavedContactList((string) $a['id'], (string) $a['name']);
    return ['ok' => !empty($r['ok']), 'summary' => (string) ($r['message'] ?? ''), '_undo' => ['tool' => 'lists-rename', 'id' => (string) $a['id'], 'name' => $old]];
  },
]);

CesAiPpsgen::add('lists-update', [
  'module' => 'contacts',
  'label' => 'Change a smart list\'s filters',
  'description' => 'Replaces the filters of a smart list (saved filter): contacts with all these tags, verified or not, created on a day, field contains text. Contacts come and go by these filters.',
  'input' => [
    'id' => $S::str('Smart list id.'),
    'name' => $S::str('New name.'),
    'tags' => $S::strs('Contacts with all these tags.'),
    'verified' => $S::bool('Verified or not.'),
    'created_on' => $S::str('Created on this day (YYYY-MM-DD).'),
    'fields' => $S::map('Field slug → text it contains.'),
  ],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($X, $C) {
    $masked = $X::maskedFilterError((array) ($a['fields'] ?? []));
    if ($masked) {
      return $masked;
    }
    $m = $C::contacts();
    $id = (string) $a['id'];
    $lists = $m->getSavedContactLists();
    $at = null;
    foreach ($lists as $i => $l) {
      if ((string) ($l['id'] ?? '') === $id) {
        $at = $i;
      }
    }
    if ($at === null || ($lists[$at]['kind'] ?? '') === 'manual') {
      return new WP_Error('not_found', __('No such smart list (manual lists have no filters).', 'popup-by-supsystic'));
    }
    $before = $lists[$at];
    $f = [];
    if (!empty($a['tags'])) {
      $f['filter_dynamic_tag_titles[]'] = array_map('strval', $C::tagIds((array) $a['tags']));
    }
    if (isset($a['verified'])) {
      $f['filter_verified'] = $a['verified'] ? '1' : 'x';
    }
    if (!empty($a['created_on'])) {
      $f['filter_created_at'] = (string) $a['created_on'];
    }
    $cols = [];
    foreach ((array) ($a['fields'] ?? []) as $slug => $v) {
      if (isset($X::fieldDefs()[$slug]) && !is_array($v)) {
        $f['filter_dynamic_' . $slug] = (string) $v;
        $cols[] = (string) $slug;
      }
    }
    if ($cols) {
      $f['columns[]'] = $cols;
    }
    $f = $m->sanitizeSavedContactListFilters($f);
    if (!$f) {
      return new WP_Error('invalid_input', __('Give at least one filter.', 'popup-by-supsystic'));
    }
    $lists[$at]['filters'] = $f;
    if (!empty($a['name'])) {
      $lists[$at]['name'] = sanitize_text_field((string) $a['name']);
    }
    $m->updateOption('saved_lists', 'lists', array_values($lists), 0, 'contact', 'json');
    return ['ok' => true, 'id' => $id, 'contacts' => count((array) $m->getContactIdsBySavedList($id)), 'summary' => sprintf(__('List %s: filters saved.', 'popup-by-supsystic'), $lists[$at]['name']), '_undo' => ['tool' => 'list-restore', 'list' => $before]];
  },
]);

CesAiPpsgen::add('lists-delete', [
  'module' => 'contacts',
  'label' => 'Delete a list',
  'description' => 'Deletes a list (the contacts stay). Newsletters and automations that used it stop finding contacts by it.',
  'input' => ['id' => $S::str('List id.')],
  'required' => ['id'],
  'kind' => 'delete',
  'confirm' => function ($a) use ($X) {
    return ['category' => 'delete', 'count' => 1, 'summary' => sprintf(__('Delete the list %s (contacts stay).', 'popup-by-supsystic'), $X::listName((string) $a['id']))];
  },
  'run' => function ($a) use ($X, $C) {
    $name = $X::listName((string) $a['id']);
    if ($name === '') {
      return new WP_Error('not_found', __('No such list.', 'popup-by-supsystic'));
    }
    $C::contacts()->deleteSavedContactList((string) $a['id']);
    return ['ok' => true, 'summary' => sprintf(__('List %s deleted.', 'popup-by-supsystic'), $name)];
  },
]);

CesAiPpsgen::add('lists-members', [
  'module' => 'contacts',
  'label' => 'Add to or take out of a manual list',
  'description' => 'Adds contacts to a manual list or takes them out (adding can start automations that use the list).',
  'input' => ['id' => $S::str('Manual list id.'), 'add' => $S::ids('Contact ids to add.'), 'remove' => $S::ids('Contact ids to take out.')],
  'required' => ['id'],
  'kind' => 'write',
  'confirm' => function ($a) use ($X) {
    $n = count((array) ($a['add'] ?? [])) + count((array) ($a['remove'] ?? []));
    $summary = sprintf(__('List %1$s: add %2$s, take out %3$s.', 'popup-by-supsystic'), $X::listName((string) $a['id']), sprintf(_n('%d contact', '%d contacts', count((array) ($a['add'] ?? [])), 'popup-by-supsystic'), count((array) ($a['add'] ?? []))), sprintf(_n('%d contact', '%d contacts', count((array) ($a['remove'] ?? [])), 'popup-by-supsystic'), count((array) ($a['remove'] ?? []))));
    $starts = !empty($a['add']) ? $X::startsAutomations([], [(string) $a['id']]) : [];
    if ($starts) {
      return ['category' => 'send', 'count' => max($n, CesAiSettingsPpsgen::get()['bulk_threshold'] + 1), 'summary' => $summary . ' ' . sprintf(__('This starts the automation %s for the ones added: they get its emails.', 'popup-by-supsystic'), implode(', ', $starts))];
    }
    return ['category' => 'bulk', 'count' => $n, 'summary' => $summary];
  },
  'run' => function ($a) use ($X, $C) {
    $id = (string) $a['id'];
    if (!$X::isManual($id)) {
      return new WP_Error('not_found', __('Not a manual list (see lists-list).', 'popup-by-supsystic'));
    }
    $m = $C::contacts();
    $added = !empty($a['add']) ? (int) $m->addContactsToManualList($id, array_map('intval', (array) $a['add'])) : 0;
    $removed = !empty($a['remove']) ? (int) $m->removeContactsFromManualList($id, array_map('intval', (array) $a['remove'])) : 0;
    return ['ok' => true, 'added' => $added, 'removed' => $removed, 'summary' => sprintf(__('List %1$s: %2$s added, %3$s taken out.', 'popup-by-supsystic'), $X::listName($id), sprintf(_n('%d contact', '%d contacts', $added, 'popup-by-supsystic'), $added), sprintf(_n('%d contact', '%d contacts', $removed, 'popup-by-supsystic'), $removed))];
  },
]);

/* ---------------------------------------------------------------- contact fields */

CesAiPpsgen::add('fields-list', [
  'module' => 'contacts',
  'label' => 'List contact fields',
  'description' => 'Every contact field: slug (use it in other tools), label, type, options of choice fields, whether it is built in and whether the type needs CES PRO. Also the field types there are.',
  'run' => function () use ($C) {
    $types = (array) $C::fields()->getContactFieldTypes();
    $proTypes = ['file', 'datetime', 'month', 'week', 'time', 'url', 'color', 'address', 'languages', 'countries', 'post', 'pages', 'categories', 'tags', 'woocategories', 'wootags', 'wooattributes', 'wooproducts'];
    $out = [];
    foreach ((array) $C::fields()->getAllContactFields(true) as $f) {
      if ($f['field_type'] === 'password') {
        continue;
      }
      $opts = [];
      foreach (CesAiCesPpsgen::json($f['options']) as $o) {
        if (is_array($o) && ($o['value'] ?? '') !== '') {
          $opts[] = ['value' => (string) $o['value'], 'label' => (string) ($o['label'] ?? $o['value'])];
        }
      }
      $out[] = ['id' => (int) $f['id'], 'slug' => (string) $f['slug'], 'label' => (string) $f['label'], 'type' => (string) $f['field_type'], 'options' => $opts, 'built_in' => !empty($f['is_default']), 'form_only' => !empty($f['only_form']), 'pro' => in_array($f['field_type'], $proTypes, true)];
    }
    $typeList = [];
    foreach ($types as $k => $v) {
      $k = (string) $k;
      $typeList[] = ['type' => preg_replace('/^pro_/', '', $k), 'pro' => strpos($k, 'pro_') === 0 || in_array($k, $proTypes, true)];
    }
    return ['fields' => $out, 'types' => $typeList];
  },
]);

final class CesAiFieldsPpsgen
{
  const PRO_TYPES = ['file', 'datetime', 'month', 'week', 'time', 'url', 'color', 'address', 'languages', 'countries', 'post', 'pages', 'categories', 'tags', 'woocategories', 'wootags', 'wooattributes', 'wooproducts'];
  const FREE_TYPES = ['text', 'textarea', 'number', 'email', 'phone', 'checkbox', 'radio', 'select', 'hidden', 'date', 'range', 'rating'];

  public static function options(array $list): array
  {
    $out = [];
    foreach ($list as $o) {
      $v = is_array($o) ? (string) ($o['value'] ?? $o['label'] ?? '') : (string) $o;
      $l = is_array($o) ? (string) ($o['label'] ?? $v) : (string) $o;
      if ($v === '') {
        continue;
      }
      $out['key_' . substr(md5($v . count($out)), 0, 9)] = ['value' => sanitize_text_field($v), 'label' => sanitize_text_field($l), 'checked' => '0', 'disabled' => '0'];
    }
    return $out;
  }
}

CesAiPpsgen::add('fields-create', [
  'module' => 'contacts',
  'label' => 'Create a contact field',
  'description' => 'A new contact field (it can then be added to forms). Free types: text, textarea, number, email, phone, checkbox, radio, select, hidden, date, range, rating; other types (file, url, address, countries…) need CES PRO.',
  'input' => [
    'label' => $S::str('Field label.'),
    'slug' => $S::str('Slug (lowercase, underscores); made from the label when not given.'),
    'type' => $S::str('Field type.'),
    'options' => $S::arr(['type' => 'object', 'properties' => ['value' => ['type' => 'string'], 'label' => ['type' => 'string']]], 'For select, radio, checkbox: the choices.'),
    'placeholder' => $S::str('Placeholder text.'),
  ],
  'required' => ['label', 'type'],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $type = (string) $a['type'];
    if (!in_array($type, array_merge(CesAiFieldsPpsgen::FREE_TYPES, CesAiFieldsPpsgen::PRO_TYPES), true)) {
      return new WP_Error('invalid_input', sprintf(__('Unknown field type %s (see fields-list › types).', 'popup-by-supsystic'), $type));
    }
    if (in_array($type, CesAiFieldsPpsgen::PRO_TYPES, true) && !$C::pro()) {
      return new WP_Error('pro_required', sprintf(__('The field type %s needs CES PRO.', 'popup-by-supsystic'), $type), ['upgrade_url' => $C::proUrl()]);
    }
    $slug = sanitize_key(str_replace('-', '_', sanitize_title(!empty($a['slug']) ? (string) $a['slug'] : (string) $a['label'])));
    if ($slug === '') {
      return new WP_Error('invalid_input', __('The field needs a slug.', 'popup-by-supsystic'));
    }
    $data = ['contact_field' => [
      'slug' => $slug,
      'label' => sanitize_text_field((string) $a['label']),
      'field_type' => $type,
      'is_enabled' => 1,
      'is_default' => 0,
      'only_form' => 0,
      'order_index' => 0,
      'created_at' => current_time('mysql'),
      'updated_at' => current_time('mysql'),
      'settings' => ['required' => '0', 'placeholder' => sanitize_text_field((string) ($a['placeholder'] ?? '')), 'title' => ''],
    ]];
    if (!empty($a['options'])) {
      $data['contact_field']['options'] = CesAiFieldsPpsgen::options((array) $a['options']);
    }
    $fm = $C::fields();
    $id = $fm->editContactField($data, 0);
    if (!$id) {
      return new WP_Error('not_saved', wp_strip_all_tags((string) $fm->getMessage()) ?: __('The field was not saved.', 'popup-by-supsystic'));
    }
    return ['ok' => true, 'id' => (int) $id, 'slug' => $slug, 'summary' => sprintf(__('Contact field %s created.', 'popup-by-supsystic'), $a['label']), '_object' => ['type' => 'field', 'id' => (int) $id], '_undo' => ['tool' => 'fields-delete', 'id' => (int) $id]];
  },
]);

CesAiPpsgen::add('fields-update', [
  'module' => 'contacts',
  'label' => 'Update a contact field',
  'description' => 'Changes the label, the placeholder or the choices of a contact field (the slug and type stay).',
  'input' => [
    'id' => $S::int('Field id.'),
    'label' => $S::str('New label.'),
    'placeholder' => $S::str('New placeholder.'),
    'options' => $S::arr(['type' => 'object', 'properties' => ['value' => ['type' => 'string'], 'label' => ['type' => 'string']]], 'New choices (replace the old ones).'),
  ],
  'required' => ['id'],
  'kind' => 'write',
  'run' => function ($a) use ($C) {
    $fm = $C::fields();
    $f = $fm->getContactFieldById((int) $a['id']);
    if (!$f) {
      return new WP_Error('not_found', __('No such field.', 'popup-by-supsystic'));
    }
    $settings = CesAiCesPpsgen::json($f['settings']);
    $data = ['slug' => $f['slug'], 'field_type' => $f['field_type'], 'label' => isset($a['label']) ? sanitize_text_field((string) $a['label']) : $f['label']];
    if (isset($a['placeholder'])) {
      $settings['placeholder'] = sanitize_text_field((string) $a['placeholder']);
    }
    $data['settings'] = $settings;
    if (isset($a['options'])) {
      $data['options'] = CesAiFieldsPpsgen::options((array) $a['options']);
    }
    $fm->editContactField(['contact_field' => $data], (int) $a['id']);
    return ['ok' => true, 'id' => (int) $a['id'], 'summary' => sprintf(__('Contact field %s updated.', 'popup-by-supsystic'), $data['label']), '_object' => ['type' => 'field', 'id' => (int) $a['id']], '_undo' => ['tool' => 'fields-update', 'id' => (int) $a['id'], 'label' => $f['label']]];
  },
]);

CesAiPpsgen::add('fields-delete', [
  'module' => 'contacts',
  'label' => 'Delete a contact field',
  'description' => 'Deletes a contact field and every contact\'s value in it (built-in fields cannot be deleted).',
  'input' => ['id' => $S::int('Field id.')],
  'required' => ['id'],
  'kind' => 'delete',
  'confirm' => function ($a) use ($C) {
    $f = $C::fields()->getContactFieldById((int) $a['id']);
    return ['category' => 'delete', 'count' => 1, 'summary' => sprintf(__('Delete the contact field %s and every value contacts have in it. This cannot be undone.', 'popup-by-supsystic'), $f ? $f['label'] : '#' . (int) $a['id'])];
  },
  'run' => function ($a) use ($C) {
    $fm = $C::fields();
    $f = $fm->getContactFieldById((int) $a['id']);
    if (!$f) {
      return new WP_Error('not_found', __('No such field.', 'popup-by-supsystic'));
    }
    if (!empty($f['is_default'])) {
      return new WP_Error('built_in', __('Built-in fields cannot be deleted.', 'popup-by-supsystic'));
    }
    $fm->deleteContactField((int) $a['id']);
    return ['ok' => true, 'summary' => sprintf(__('Contact field %s deleted.', 'popup-by-supsystic'), $f['label'])];
  },
]);

/* ---------------------------------------------------------------- CSV import (dry run and run) */

final class CesAiImportPpsgen
{
  public static function rows(array $a)
  {
    $text = '';
    if (!empty($a['file_id'])) {
      $file = get_attached_file((int) $a['file_id']);
      $type = wp_check_filetype((string) $file);
      if (!$file || !is_readable($file) || !in_array(strtolower((string) $type['ext']), ['csv', 'txt'], true)) {
        return new WP_Error('bad_file', __('That Media Library item is not a CSV file.', 'popup-by-supsystic'));
      }
      $text = (string) file_get_contents($file);
    } else {
      $text = (string) ($a['csv'] ?? '');
    }
    if (trim($text) === '') {
      return new WP_Error('invalid_input', __('Give the CSV text or a CSV file.', 'popup-by-supsystic'));
    }
    if (strlen($text) > 10 * MB_IN_BYTES) {
      return new WP_Error('too_big', __('The CSV is bigger than 10 MB: split it.', 'popup-by-supsystic'));
    }
    $d = (string) ($a['delimiter'] ?? '');
    $rows = CesAiContactsPpsgen::parseCsv($text, $d === 'tab' ? "\t" : $d);
    if (count($rows) < 2) {
      return new WP_Error('invalid_input', __('The CSV needs a header row and at least one row of data.', 'popup-by-supsystic'));
    }
    $max = CesAiSettingsPpsgen::limit('import_rows');
    if (count($rows) - 1 > $max) {
      return new WP_Error('too_many', sprintf(__('%1$d rows: more than the AI import limit of %2$d (AI › Permissions › limits). Split the file or use Contacts › Import.', 'popup-by-supsystic'), count($rows) - 1, $max));
    }
    return $rows;
  }

  // Column number → field slug / tags / ignore
  public static function map(array $header, array $mapping): array
  {
    $map = [];
    $defs = CesAiContactsPpsgen::fieldDefs();
    foreach ($header as $i => $h) {
      $given = $mapping[$h] ?? $mapping[(string) ($i + 1)] ?? null;
      $to = $given !== null ? (string) $given : CesAiContactsPpsgen::guessColumn((string) $h);
      if ($to !== 'tags' && $to !== 'ignore' && (!isset($defs[$to]) || $defs[$to]['field_type'] === 'password' || in_array($to, ['password', 'user_login'], true))) {
        $to = 'ignore';
      }
      $map[$i] = $to;
    }
    return $map;
  }

  public static function run(array $a)
  {
    $rows = self::rows($a);
    if (is_wp_error($rows)) {
      return $rows;
    }
    $header = array_shift($rows);
    $map = self::map($header, (array) ($a['mapping'] ?? []));
    // columns whose values also become tags (a header, case not minded, or a column number from 1)
    $want = array_map(function ($c) {
      return strtolower(trim((string) $c));
    }, (array) ($a['tag_columns'] ?? []));
    $tagCols = [];
    foreach ($header as $i => $h) {
      if (in_array(strtolower(trim((string) $h)), $want, true) || in_array((string) ($i + 1), $want, true)) {
        $tagCols[] = $i;
      }
    }
    if (!in_array('email', $map, true)) {
      return new WP_Error('no_email', __('No column goes to the email field: map one with mapping (e.g. {"E-mail address": "email"}).', 'popup-by-supsystic'));
    }
    $dry = !isset($a['dry_run']) || $a['dry_run'];
    $update = ($a['on_duplicate'] ?? 'skip') === 'update';
    $m = CesAiCesPpsgen::contacts();
    $listId = '';
    if (!$dry && !empty($a['new_list'])) {
      $r = $m->createManualList((string) $a['new_list']);
      $listId = !empty($r['ok']) ? (string) $r['id'] : '';
    } elseif (!empty($a['list_id']) && CesAiContactsPpsgen::isManual((string) $a['list_id'])) {
      $listId = (string) $a['list_id'];
    }
    $common = $dry ? [] : CesAiCesPpsgen::tagIds((array) ($a['tags'] ?? []), true);
    $allowNew = function_exists('ppsgen_contact_import_allows_new');
    $stats = ['rows' => count($rows), 'new' => 0, 'existing' => 0, 'updated' => 0, 'skipped' => 0, 'bad_email' => 0, 'free_limit' => 0];
    $seen = [];
    $sample = [];
    $toList = [];
    foreach ($rows as $n => $r) {
      $fields = [];
      $tags = [];
      foreach ($map as $i => $to) {
        $v = isset($r[$i]) ? (string) $r[$i] : '';
        if ($v === '' || $to === 'ignore') {
          continue;
        }
        if ($to === 'tags') {
          $tags = array_merge($tags, array_filter(array_map('trim', preg_split('/[,|]/', $v))));
        } else {
          $fields[$to] = $v;
        }
      }
      foreach ($tagCols as $i) {
        $v = isset($r[$i]) ? trim((string) $r[$i]) : '';
        if ($v !== '' && $map[$i] !== 'tags') {
          $tags = array_merge($tags, array_filter(array_map('trim', preg_split('/[,|]/', $v))));
        }
      }
      $tags = array_values(array_unique($tags));
      $email = strtolower(trim((string) ($fields['email'] ?? '')));
      if ($email === '' || !is_email($email) || isset($seen[$email])) {
        $stats[$email === '' || !is_email($email) ? 'bad_email' : 'skipped']++;
        continue;
      }
      $seen[$email] = 1;
      $fields['email'] = $email;
      $id = (int) $m->getContactIdByEmail($email);
      if (count($sample) < 3) {
        $s = [];
        foreach ($fields as $k => $v) {
          $s[$k] = CesAiGuardPpsgen::field($k, CesAiContactsPpsgen::fieldType($k), $v);
        }
        $sample[] = ['fields' => $s, 'tags' => $tags, 'exists' => (bool) $id];
      }
      if ($id) {
        $stats['existing']++;
        if (!$update) {
          $stats['skipped']++;
          continue;
        }
        if (!$dry) {
          $checked = CesAiContactsPpsgen::checkFields($fields);
          if (!is_wp_error($checked)) {
            $m->saveContactFieldValues(['fields' => $checked, 'contact_id' => $id, 'initiator' => 'ai_import']);
          }
          $tagIds = array_merge($common, CesAiCesPpsgen::tagIds($tags, true));
          if ($tagIds) {
            $m->addContactTags($tagIds, $id, 'ai_import');
          }
          $toList[] = $id;
        }
        $stats['updated']++;
        continue;
      }
      if ($allowNew && !ppsgen_contact_import_allows_new()) {
        $stats['free_limit']++;
        continue;
      }
      $stats['new']++;
      if (!$dry) {
        $checked = CesAiContactsPpsgen::checkFields($fields);
        if (is_wp_error($checked)) {
          $stats['new']--;
          $stats['skipped']++;
          continue;
        }
        $cid = (int) $m->createContactBySubmit(['fields' => $checked, 'tag_ids' => array_values(array_unique(array_merge($common, CesAiCesPpsgen::tagIds($tags, true)))), 'user_id' => 0, 'verified' => !empty($a['verified']) ? 1 : 0, 'initiator' => 'ai_import']);
        if ($cid) {
          $toList[] = $cid;
          if (method_exists($m, 'triggerContactUpdated')) {
            $m->triggerContactUpdated($cid);
          }
        }
      }
    }
    if (!$dry && $listId !== '' && $toList) {
      $m->addContactsToManualList($listId, $toList);
    }
    $columns = [];
    foreach ($header as $i => $h) {
      $columns[] = ['column' => (string) $h, 'to' => $map[$i]] + (in_array($i, $tagCols, true) ? ['also_tags' => true] : []);
    }
    // the Free limit is named only when it stopped rows (with PRO, or under the limit, it is always 0)
    $rowsText = sprintf(_n('%d row', '%d rows', $stats['rows'], 'popup-by-supsystic'), $stats['rows']);
    $dupText = $update ? __('will be updated', 'popup-by-supsystic') : __('will be skipped', 'popup-by-supsystic');
    $summary = $dry
      ? ($stats['free_limit'] > 0
        ? sprintf(__('Dry run: %1$s — %2$d new, %3$d existing (%4$s), %5$d with a bad email, %6$d over the Free limit. Nothing changed yet.', 'popup-by-supsystic'), $rowsText, $stats['new'], $stats['existing'], $dupText, $stats['bad_email'], $stats['free_limit'])
        : sprintf(__('Dry run: %1$s — %2$d new, %3$d existing (%4$s), %5$d with a bad email. Nothing changed yet.', 'popup-by-supsystic'), $rowsText, $stats['new'], $stats['existing'], $dupText, $stats['bad_email']))
      : sprintf(__('Imported: %1$d new, %2$d updated, %3$d skipped, %4$d with a bad email.', 'popup-by-supsystic'), $stats['new'], $stats['updated'], $stats['skipped'], $stats['bad_email']);
    return ['ok' => true, 'dry_run' => $dry, 'columns' => $columns, 'stats' => $stats, 'sample' => $sample, 'list_id' => $listId, 'summary' => $summary, 'note' => CesAiGuardPpsgen::UNTRUSTED];
  }
}
