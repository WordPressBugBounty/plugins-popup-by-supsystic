<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * B223 (CES 2.3.0): Bounced contacts.
 * A contact is Bounced while it has a bounce tag or an open delivery-failure mark.
 *  - Bounce tags: the tags the mail settings put on a delivery failure (every "bounce tags" value, the old single tag,
 *    the tags picked by id) and the ones used before a rename (kept in ppsgen_bounce_tag_slugs_seen).
 *  - The mark: written when a permanent failure comes back (temporary ones never), kept in ppsgen_options (contact,
 *    group "bounce"). It keeps the contact Bounced when the tag is renamed.
 * Bounced contacts get no newsletter and no automation email (the step is skipped, "Skipped: email bounced"); a form's
 * own emails still go. "Mark email as deliverable" on the contact, or removing its bounce tag, clears both.
 * The state is worked out when it is shown; nothing else about the contact changes.
 */
final class CesBouncePpsgen
{
  const SEEN = 'ppsgen_bounce_tag_slugs_seen';
  const GROUP = 'bounce';
  const NAME = 'mark';
  const DEFAULT_SLUG = 'email_error';

  private static $tagIds = null;

  /** Slugs of the bounce tags: all mail settings now, and those used before */
  public static function tagSlugs(): array
  {
    $slugs = array_map('sanitize_key', (array) get_option(self::SEEN, []));
    $now = [];
    $dash = self::dashboardModel();
    $configs = $dash && method_exists($dash, 'getMailConfigs') ? (array) $dash->getMailConfigs() : [];
    if (!$configs && $dash && method_exists($dash, 'getResolvedMailConfigData')) {
      $configs = [$dash->getResolvedMailConfigData()];
    }
    foreach ($configs as $cfg) {
      $s = is_array($cfg['settings'] ?? null) ? $cfg['settings'] : [];
      $parts = preg_split('/[\r\n,]+/', (string) ($s['auto_bounce_tag_slugs'] ?? ''));
      foreach (array_merge(is_array($parts) ? $parts : [], [(string) ($s['auto_bounce_tag_slug'] ?? '')]) as $slug) {
        $slug = sanitize_key((string) $slug);
        if ($slug !== '') {
          $now[] = $slug;
        }
      }
    }
    if (!$now) {
      $now[] = self::DEFAULT_SLUG;
    }
    $all = array_values(array_unique(array_merge($slugs, $now)));
    if (array_diff($now, $slugs)) {
      update_option(self::SEEN, $all, false);
    }
    return $all;
  }

  /** Ids of the bounce tags that exist on this site (the slugs above and the tags the settings pick by id) */
  public static function tagIds(): array
  {
    if (self::$tagIds !== null) {
      return self::$tagIds;
    }
    global $wpdb;
    $ids = [];
    $slugs = self::tagSlugs();
    if ($slugs) {
      $ph = implode(',', array_fill(0, count($slugs), '%s'));
      $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_tags WHERE slug IN ({$ph})", ...$slugs)));
    }
    $dash = self::dashboardModel();
    foreach ($dash && method_exists($dash, 'getMailConfigs') ? (array) $dash->getMailConfigs() : [] as $cfg) {
      foreach ((array) ($cfg['settings']['auto_bounce_tag_ids'] ?? []) as $id) {
        if ((int) $id > 0) {
          $ids[] = (int) $id;
        }
      }
    }
    self::$tagIds = array_values(array_unique(array_filter($ids)));
    return self::$tagIds;
  }

  /** Bounced contact ids (all, or among $ids) */
  public static function ids(?array $among = null): array
  {
    global $wpdb;
    $among = $among === null ? null : array_values(array_unique(array_filter(array_map('intval', $among))));
    if ($among !== null && !$among) {
      return [];
    }
    $in = $among === null ? '' : ' IN (' . implode(',', $among) . ')';
    $out = [];
    $tags = self::tagIds();
    if ($tags) {
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers only
      $sql = "SELECT DISTINCT ct.contact_id FROM {$wpdb->prefix}ppsgen_contact_to_tags ct INNER JOIN {$wpdb->prefix}ppsgen_contacts c ON c.id = ct.contact_id AND c.deleted_at IS NULL WHERE ct.tag_id IN (" . implode(',', $tags) . ')' . ($in ? " AND ct.contact_id{$in}" : '');
      $out = array_map('intval', (array) $wpdb->get_col($sql));
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers only
    $marked = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT o.mod_obj_id FROM {$wpdb->prefix}ppsgen_options o INNER JOIN {$wpdb->prefix}ppsgen_contacts c ON c.id = o.mod_obj_id AND c.deleted_at IS NULL WHERE o.mod_slug = 'contact' AND o.option_group = %s AND o.option_name = %s" . ($in ? " AND o.mod_obj_id{$in}" : ''), self::GROUP, self::NAME)));
    return array_values(array_unique(array_merge($out, $marked)));
  }

  public static function isBounced(int $contactId): bool
  {
    return $contactId > 0 && in_array($contactId, self::ids([$contactId]), true);
  }

  /** A permanent delivery failure came back for this contact */
  public static function mark(int $contactId, string $why = ''): void
  {
    global $wpdb;
    if ($contactId <= 0) {
      return;
    }
    $t = $wpdb->prefix . 'ppsgen_options';
    $value = (string) wp_json_encode(['at' => current_time('mysql'), 'why' => mb_substr(sanitize_text_field($why), 0, 190)]);
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT option_id FROM {$t} WHERE mod_slug = 'contact' AND mod_obj_id = %d AND option_group = %s AND option_name = %s", $contactId, self::GROUP, self::NAME));
    if ($id) {
      $wpdb->update($t, ['option_value' => $value], ['option_id' => $id]);
    } else {
      $wpdb->insert($t, ['mod_slug' => 'contact', 'mod_obj_id' => $contactId, 'option_group' => self::GROUP, 'option_name' => self::NAME, 'option_value' => $value]);
    }
    self::forgetStates();
  }

  public static function clearMark(int $contactId): void
  {
    global $wpdb;
    $wpdb->delete($wpdb->prefix . 'ppsgen_options', ['mod_slug' => 'contact', 'mod_obj_id' => $contactId, 'option_group' => self::GROUP, 'option_name' => self::NAME]);
    self::forgetStates();
  }

  /** "Mark email as deliverable": the mark and the bounce tags go */
  public static function markDeliverable(int $contactId): void
  {
    if ($contactId <= 0) {
      return;
    }
    $tags = self::tagIds();
    if ($tags) {
      $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
      $module = $frame ? $frame->getModule('contact') : null;
      if ($module) {
        $module->getModel()->deleteContactTags($tags, $contactId, 'admin');
      }
    }
    self::clearMark($contactId);
  }

  /** A bounce tag was removed from the contact (by hand, an import, an automation): the mark goes with it */
  public static function tagsRemoved(int $contactId, array $tagIds): void
  {
    if ($contactId > 0 && array_intersect(array_map('intval', $tagIds), self::tagIds())) {
      self::clearMark($contactId);
    }
  }

  /** Once, on update: contacts that have a bounce tag now get the mark too (so a later rename keeps them Bounced) */
  public static function migrate(): void
  {
    if (get_option('ppsgen_bounce_marks_done')) {
      return;
    }
    update_option('ppsgen_bounce_marks_done', 1, false);
    global $wpdb;
    $tags = self::tagIds();
    if (!$tags) {
      return;
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers only
    $ids = array_map('intval', (array) $wpdb->get_col("SELECT DISTINCT contact_id FROM {$wpdb->prefix}ppsgen_contact_to_tags WHERE tag_id IN (" . implode(',', $tags) . ')'));
    foreach ($ids as $id) {
      self::mark($id, 'bounce tag');
    }
  }

  // the mail settings live in the dashboard module (null before the plugin is up)
  private static function dashboardModel()
  {
    $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
    $module = $frame ? $frame->getModule('dashboard') : null;
    return $module ? $module->getModel() : null;
  }

  private static function forgetStates(): void
  {
    if (class_exists('ContactStatesPpsgen')) {
      ContactStatesPpsgen::forget();
    } else {
      delete_transient('ppsgen_contact_states');
    }
  }
}
