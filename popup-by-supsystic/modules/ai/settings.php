<?php
/**
 * CES AI settings (AI › Permissions, Settings › AI & MCP) and the brand voice (AI › Brand voice).
 * Only a person changes these, in wp-admin: no tool writes the permissions or the MCP switch.
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiSettingsPpsgen
{
  const OPT = 'ppsgen_ai_settings';
  const VOICE = 'ppsgen_ai_brand_voice';

  // Modules the AI may use (AI › Permissions); the tool's own module decides
  const MODULES = ['contacts', 'popups', 'forms', 'templates', 'campaigns', 'plays', 'reports', 'settings'];

  public static function defaults(): array
  {
    return [
      // the MCP server (and the OAuth routes, .well-known) exists only when this is on; off for new sites and updates
      'mcp_enabled' => false,
      'assistant_enabled' => true,
      // personal data of contacts (emails, names, phones, field values, form entries) leaves the site only when on
      'pii' => false,
      // JavaScript in popups: never unless allowed; even then it is saved as a draft a person inserts (Custom JS › AI draft)
      'js' => false,
      // what needs a "yes" first
      'confirm' => ['send' => true, 'delete' => true, 'bulk' => true, 'live' => true],
      'bulk_threshold' => 20,
      'modules' => array_fill_keys(self::MODULES, true),
      // empty: every administrator may use the AI
      'users' => [],
      'limits' => ['calls_per_minute' => 60, 'import_rows' => 5000, 'bulk_ids' => 1000, 'export_rows' => 5000],
    ];
  }

  public static function get(): array
  {
    $saved = get_option(self::OPT, []);
    $saved = is_array($saved) ? $saved : [];
    $d = self::defaults();
    $out = array_merge($d, array_intersect_key($saved, $d));
    foreach (['confirm', 'modules', 'limits'] as $k) {
      $out[$k] = array_merge($d[$k], array_intersect_key(is_array($saved[$k] ?? null) ? $saved[$k] : [], $d[$k]));
    }
    $out['users'] = array_values(array_filter(array_map('intval', (array) $out['users'])));
    $out['bulk_threshold'] = max(1, (int) $out['bulk_threshold']);
    return $out;
  }

  public static function save(array $s): array
  {
    $d = self::defaults();
    $cur = self::get();
    $out = $cur;
    foreach (['mcp_enabled', 'assistant_enabled', 'pii', 'js'] as $k) {
      if (array_key_exists($k, $s)) {
        $out[$k] = !empty($s[$k]);
      }
    }
    foreach (['confirm', 'modules'] as $g) {
      if (isset($s[$g]) && is_array($s[$g])) {
        foreach ($d[$g] as $k => $v) {
          if (array_key_exists($k, $s[$g])) {
            $out[$g][$k] = !empty($s[$g][$k]);
          }
        }
      }
    }
    if (isset($s['limits']) && is_array($s['limits'])) {
      foreach ($d['limits'] as $k => $v) {
        if (isset($s['limits'][$k])) {
          $out['limits'][$k] = max(1, min(100000, (int) $s['limits'][$k]));
        }
      }
    }
    if (isset($s['bulk_threshold'])) {
      $out['bulk_threshold'] = max(1, min(100000, (int) $s['bulk_threshold']));
    }
    if (isset($s['users'])) {
      $out['users'] = array_values(array_filter(array_map('intval', (array) $s['users'])));
    }
    update_option(self::OPT, $out, false);
    return $out;
  }

  public static function on(string $key): bool
  {
    $s = self::get();
    return !empty($s[$key]);
  }

  public static function limit(string $key): int
  {
    $s = self::get();
    return (int) ($s['limits'][$key] ?? 0);
  }

  public static function moduleOn(string $module): bool
  {
    $s = self::get();
    return !isset($s['modules'][$module]) || !empty($s['modules'][$module]);
  }

  public static function userAllowed(int $uid): bool
  {
    if ($uid <= 0 || !user_can($uid, 'manage_options')) {
      return false;
    }
    $s = self::get();
    return empty($s['users']) || in_array($uid, $s['users'], true);
  }

  // A plan of this category needs a "yes" first (bulk: only above the threshold)
  public static function needsConfirm(string $category, int $count = 0): bool
  {
    $s = self::get();
    if (empty($s['confirm'][$category])) {
      return false;
    }
    return $category !== 'bulk' || $count > (int) $s['bulk_threshold'];
  }

  public static function voiceFields(): array
  {
    return ['company', 'audience', 'tone', 'languages', 'words_yes', 'words_no', 'offer', 'notes'];
  }

  public static function voice(): array
  {
    $v = get_option(self::VOICE, []);
    $v = is_array($v) ? $v : [];
    $out = [];
    foreach (self::voiceFields() as $k) {
      $out[$k] = isset($v[$k]) ? (string) $v[$k] : '';
    }
    return $out;
  }

  public static function saveVoice(array $v): array
  {
    $out = self::voice();
    foreach (self::voiceFields() as $k) {
      if (array_key_exists($k, $v)) {
        $out[$k] = sanitize_textarea_field(wp_unslash((string) $v[$k]));
      }
    }
    update_option(self::VOICE, $out, false);
    return $out;
  }
}
