<?php
/**
 * CES AI: which model the assistant asks. Per AI provider of Settings › Connectors: a tier (Economy by default,
 * Balanced, Best) or an exact model from the provider's own list. Economy is found by the model class (mini, flash,
 * haiku…) among the provider's models that can call functions — no model ids are written here; when nothing fits,
 * the provider's default model answers.
 */
if (!defined('ABSPATH')) {
  exit();
}

final class CesAiModelsPpsgen
{
  const OPT = 'ppsgen_ai_models';
  const TIERS = ['economy', 'balanced', 'best'];

  public static function tiers(): array
  {
    return ['economy' => __('Economy (default)', 'popup-by-supsystic'), 'balanced' => __('Balanced', 'popup-by-supsystic'), 'best' => __('Best', 'popup-by-supsystic')];
  }

  public static function settings(): array
  {
    $s = get_option(self::OPT, []);
    return is_array($s) ? $s : [];
  }

  public static function choice(string $provider): array
  {
    $s = self::settings()[$provider] ?? [];
    $tier = in_array($s['tier'] ?? '', self::TIERS, true) ? $s['tier'] : 'economy';
    return ['tier' => $tier, 'model' => (string) ($s['model'] ?? '')];
  }

  public static function save(string $provider, string $tier, string $model): void
  {
    $s = self::settings();
    $s[sanitize_key($provider)] = ['tier' => in_array($tier, self::TIERS, true) ? $tier : 'economy', 'model' => sanitize_text_field($model)];
    update_option(self::OPT, $s, false);
  }

  /** The provider's models that write text and call functions: [['id' => …, 'name' => …]], kept 12 hours */
  public static function models(string $provider): array
  {
    $key = 'ppsgen_ai_models_' . sanitize_key($provider);
    $cached = get_transient($key);
    if (is_array($cached)) {
      return $cached;
    }
    $out = [];
    try {
      if (class_exists('\WordPress\AiClient\AiClient')) {
        $registry = \WordPress\AiClient\AiClient::defaultRegistry();
        if ($registry->hasProvider($provider) && $registry->isProviderConfigured($provider)) {
          $class = $registry->getProviderClassName($provider);
          foreach ($class::modelMetadataDirectory()->listModelMetadata() as $meta) {
            $text = false;
            foreach ($meta->getSupportedCapabilities() as $cap) {
              if ($cap->isTextGeneration()) {
                $text = true;
              }
            }
            $tools = false;
            foreach ($meta->getSupportedOptions() as $opt) {
              if ($opt->getName()->isFunctionDeclarations()) {
                $tools = true;
              }
            }
            if ($text && $tools) {
              $out[] = ['id' => (string) $meta->getId(), 'name' => (string) $meta->getName()];
            }
          }
        }
      }
    } catch (Throwable $e) {
      $out = [];
    }
    set_transient($key, $out, $out ? 12 * HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS);
    return $out;
  }

  /**
   * A model of the tier from a provider's list, by its class: economy = haiku / flash / mini (lite, nano last),
   * balanced = sonnet / Gemini pro / the plain flagship, best = the provider's default (null). Newer versions first.
   * Balanced never takes a provider's top class: OpenAI's "-pro" and named GPT variants, Anthropic's opus, Gemini ultra.
   */
  public static function pick(array $models, string $tier): ?string
  {
    if ($tier === 'best' || !$models) {
      return null;
    }
    $skip = '/(preview|exp|audio|realtime|search|image|tts|transcribe|embed|vision|instruct|codex|computer|deep-research|-\d{4}-\d{2}-\d{2}$)/i';
    $classes = $tier === 'economy'
      ? ['/haiku/i' => 5, '/flash(?!-lite)/i' => 4, '/(^|[-_.])mini($|[-_.])/i' => 4, '/flash-lite|(^|[-_.])lite($|[-_.])/i' => 2, '/(^|[-_.])(nano|small)($|[-_.])/i' => 1]
      // "pro" is Gemini's middle class only (OpenAI's gpt-…-pro is its most expensive); OpenAI: the plain gpt-N.N
      : ['/sonnet/i' => 5, '/gemini.*(\bpro\b|-pro)/i' => 4, '/^(models\/)?gpt-\d+(\.\d+)?$/i' => 3, '/^(?!.*(mini|nano|lite|flash|haiku|opus|ultra|pro|gpt)).*(claude|gemini)/i' => 2];
    $best = null;
    $bestScore = -1.0;
    foreach ($models as $m) {
      $id = (string) ($m['id'] ?? '');
      if ($id === '' || preg_match($skip, $id)) {
        continue;
      }
      foreach ($classes as $re => $rank) {
        if (preg_match($re, $id)) {
          // newer first: the version number in the id (gpt-5.1 > gpt-4.1, claude-haiku-4-5 > claude-3-5-haiku)
          preg_match_all('/\d+(?:\.\d+)?/', $id, $nm);
          $ver = 0.0;
          foreach (array_slice($nm[0], 0, 2) as $k => $n) {
            $ver += (float) $n / ($k === 0 ? 1 : 100);
          }
          $score = $rank * 1000 + $ver;
          if ($score > $bestScore) {
            $bestScore = $score;
            $best = $id;
          }
          break;
        }
      }
    }
    return $best;
  }

  /** The preferences of a request: [provider, model] for every ready provider with a choice */
  public static function preferences(): array
  {
    $out = [];
    foreach (CesAiAssistantPpsgen::providers() as $p) {
      if (!$p['key_set'] || !$p['plugin_active']) {
        continue;
      }
      $c = self::choice($p['id']);
      $model = $c['model'] !== '' ? $c['model'] : self::pick(self::models($p['id']), $c['tier']);
      if ($model) {
        $out[] = [$p['id'], $model];
      }
    }
    return $out;
  }

  public static function ajaxSave(): void
  {
    if (!check_ajax_referer('ppsgen_ai_admin', 'nonce', false) || !current_user_can('manage_options')) {
      wp_send_json_error(['message' => __('You are not allowed to do this.', 'popup-by-supsystic')], 403);
    }
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above
    $provider = sanitize_key((string) wp_unslash($_POST['provider'] ?? ''));
    $tier = sanitize_key((string) wp_unslash($_POST['tier'] ?? 'economy'));
    $model = sanitize_text_field((string) wp_unslash($_POST['model'] ?? ''));
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    if ($provider === '') {
      wp_send_json_error();
    }
    self::save($provider, $tier, $model);
    $c = self::choice($provider);
    wp_send_json_success(['uses' => $c['model'] !== '' ? $c['model'] : (self::pick(self::models($provider), $c['tier']) ?? __('the provider\'s default model', 'popup-by-supsystic'))]);
  }
}

add_action('wp_ajax_ppsgen_ai_models_save', ['CesAiModelsPpsgen', 'ajaxSave']);
