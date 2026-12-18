<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0: the Unsubscribe link in a form's email to the contact (the Plays "Promote an offer", "Build my email
 * list" and "Get feedback" emails: form setting contact_unsubscribe). It works for that one form only, never for
 * everything the contact gets:
 * - 'tags': the contact leaves the tags and lists this form gave them, and the automations those started stop;
 * - 'stop': the tags stay (a feedback form's tag keeps its survey away), only the automations it started stop.
 * The link is signed and names the contact, the form and the email it went to. A form email without a contact
 * (or a form without the setting) goes out without the link, never with the raw [unsubscribe_url].
 */
class FormUnsubscribePpsgen
{
  const ARG = 'ppsgen_form_unsubscribe';

  /** The email's [unsubscribe_url] as this contact's link for this form, or the link taken out */
  public static function fill(string $html, int $formId, int $contactId, string $email, array $formSettings): string
  {
    if (strpos($html, '[unsubscribe_url]') === false) {
      return $html;
    }
    $mode = (string) ($formSettings['contact_unsubscribe'] ?? '');
    if (!in_array($mode, ['tags', 'stop'], true) || $formId <= 0 || $contactId <= 0 || !is_email($email)) {
      return self::strip($html);
    }
    $url = add_query_arg(self::ARG, self::hash($contactId, $formId, $email), home_url('/'));
    return str_replace('[unsubscribe_url]', esc_url($url), $html);
  }

  /** Links to [unsubscribe_url] taken out, and any stray placeholder (it must never go out as it is) */
  public static function strip(string $html): string
  {
    if (strpos($html, '[unsubscribe_url]') === false) {
      return $html;
    }
    $html = (string) preg_replace('/<a\b[^>]*href=(["\'])\[unsubscribe_url\]\1[^>]*>.*?<\/a>/is', '', $html);
    return str_replace('[unsubscribe_url]', '', $html);
  }

  protected static function hash(int $contactId, int $formId, string $email): string
  {
    $payload = implode('|', [$contactId, $formId, strtolower($email), time()]);
    $signature = hash_hmac('sha256', 'form_unsubscribe|' . $payload, wp_salt('auth'));
    return rtrim(strtr(base64_encode($payload . '|' . $signature), '+/', '-_'), '=');
  }

  /** [contact_id, form_id, email] of a valid link, or null */
  protected static function parse(string $hash): ?array
  {
    $decoded = base64_decode(strtr($hash, '-_', '+/'), true);
    if (!is_string($decoded)) {
      return null;
    }
    $parts = explode('|', $decoded);
    if (count($parts) !== 5) {
      return null;
    }
    [$contactId, $formId, $email, $time, $signature] = $parts;
    $expected = hash_hmac('sha256', 'form_unsubscribe|' . implode('|', [$contactId, $formId, $email, $time]), wp_salt('auth'));
    if (!hash_equals($expected, (string) $signature) || (int) $contactId <= 0 || (int) $formId <= 0) {
      return null;
    }
    return ['contact_id' => (int) $contactId, 'form_id' => (int) $formId, 'email' => (string) $email];
  }

  /** The link opened: "Unsubscribe from …?" and, once confirmed, "You're unsubscribed" */
  public static function maybeHandle(): void
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the signed hash is checked below
    $hash = isset($_REQUEST[self::ARG]) ? sanitize_text_field(wp_unslash((string) $_REQUEST[self::ARG])) : '';
    if ($hash === '' || is_admin() || wp_doing_ajax()) {
      return;
    }
    $link = self::parse($hash);
    $form = $link ? self::form($link['form_id']) : null;
    $settings = $form ? $form['settings'] : [];
    if (!$link || !$form || !in_array((string) ($settings['contact_unsubscribe'] ?? ''), ['tags', 'stop'], true) || strtolower(self::contactEmail($link['contact_id'])) !== $link['email']) {
      self::page(__('This link is no longer valid', 'popup-by-supsystic'), __('The unsubscribe link has expired or the email address has changed. Reply to the email and we will take you off the list.', 'popup-by-supsystic'));
    }
    $name = $form['name'];
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked right here
    if (isset($_POST['ppsgen_form_unsubscribe_confirm'])) {
      if (!wp_verify_nonce(sanitize_text_field(wp_unslash((string) ($_POST['_wpnonce'] ?? ''))), 'ppsgen_form_unsubscribe')) {
        self::page(__('Please try again', 'popup-by-supsystic'), __('The page was open too long. Open the link from the email again.', 'popup-by-supsystic'));
      }
      self::unsubscribe($link['contact_id'], $link['form_id'], $settings);
      self::page(__('You’re unsubscribed', 'popup-by-supsystic'), sprintf(__('You won’t get emails from “%s” any more.', 'popup-by-supsystic'), $name));
    }
    $text = ($settings['contact_unsubscribe'] ?? '') === 'tags'
      ? sprintf(__('You signed up with “%s”. Unsubscribe to leave its list and stop the emails it started.', 'popup-by-supsystic'), $name)
      : sprintf(__('You sent us “%s”. Unsubscribe to stop the emails it started.', 'popup-by-supsystic'), $name);
    $button = '<form method="post"><input type="hidden" name="' . esc_attr(self::ARG) . '" value="' . esc_attr($hash) . '">'
      . wp_nonce_field('ppsgen_form_unsubscribe', '_wpnonce', false, false)
      . '<button type="submit" name="ppsgen_form_unsubscribe_confirm" value="1">' . esc_html__('Unsubscribe', 'popup-by-supsystic') . '</button></form>';
    self::page(sprintf(__('Unsubscribe from “%s”?', 'popup-by-supsystic'), $name), $text, $button);
  }

  /** Takes the contact out of what this form gave them; writes "Unsubscribed via the "…" email" in their history */
  public static function unsubscribe(int $contactId, int $formId, array $settings): void
  {
    global $wpdb;
    $frame = FramePpsgen::getInstance();
    $tagIds = array_values(array_filter(array_map('intval', (array) ($settings['specific_tags'] ?? []))));
    $listIds = array_values(array_filter(array_map('sanitize_key', (array) ($settings['specific_lists'] ?? []))));
    $contactModule = $frame->getModule('contactExt') ?: $frame->getModule('contact');
    $removed = [];
    if (($settings['contact_unsubscribe'] ?? '') === 'tags' && $contactModule) {
      $model = $contactModule->getModel();
      $removed = (array) $model->deleteContactTags($tagIds, $contactId, 'form_unsubscribe');
      if (method_exists($model, 'removeContactsFromManualList')) {
        foreach ($listIds as $listId) {
          $model->removeContactsFromManualList($listId, [$contactId]);
        }
      }
    }
    // The automations this form started for them (entry by one of its tags or lists) stop as "Unsubscribed"
    $eca = $frame->getModule('eca');
    if ($eca && ($tagIds || $listIds)) {
      $ecaModel = $eca->getModel();
      $flows = $wpdb->get_results($wpdb->prepare("SELECT f.chain_id, c.settings FROM {$wpdb->prefix}ppsgen_eca_flow f INNER JOIN {$wpdb->prefix}ppsgen_eca_chains c ON c.id = f.chain_id WHERE f.contact_id = %d AND f.status = 'active'", $contactId), ARRAY_A);
      foreach ((array) $flows as $flow) {
        $chainSettings = json_decode((string) ($flow['settings'] ?? ''), true);
        $chainSettings = is_array($chainSettings) ? $chainSettings : [];
        $entryTags = array_map('intval', (array) ($chainSettings['entry_tag_yes'] ?? []));
        $entryList = sanitize_key((string) ($chainSettings['entry_list_id'] ?? ''));
        if (array_intersect($entryTags, $tagIds) || ($entryList !== '' && in_array($entryList, $listIds, true))) {
          $ecaModel->unsubscribeContact($contactId, (int) $flow['chain_id']);
        }
      }
    }
    $wpdb->insert("{$wpdb->prefix}ppsgen_contact_tags_logs", [
      'contact_id' => $contactId,
      'tag_action' => 'unsubscribed',
      'tag_ids' => implode(',', array_map('intval', $removed)),
      'initiator' => 'form_unsubscribe:' . $formId,
      'created_at' => current_time('mysql'),
    ], ['%d', '%s', '%s', '%s', '%s']);
  }

  protected static function form(int $formId): ?array
  {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare("SELECT name, settings FROM {$wpdb->prefix}ppsgen_forms WHERE id = %d", $formId), ARRAY_A);
    if (empty($row)) {
      return null;
    }
    $settings = json_decode((string) $row['settings'], true);
    return ['name' => (string) $row['name'], 'settings' => is_array($settings) ? $settings : []];
  }

  protected static function contactEmail(int $contactId): string
  {
    global $wpdb;
    return (string) $wpdb->get_var($wpdb->prepare("SELECT v.value FROM {$wpdb->prefix}ppsgen_contact_field_values v INNER JOIN {$wpdb->prefix}ppsgen_contact_fields f ON f.id = v.field_id WHERE f.slug = 'email' AND v.contact_id = %d LIMIT 1", $contactId));
  }

  /** A small page of its own (no theme) and the end of the request */
  protected static function page(string $title, string $text, string $actions = ''): void
  {
    nocache_headers();
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    $site = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $actions is built above from escaped parts
    echo '<!DOCTYPE html><html lang="' . esc_attr(get_bloginfo('language')) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">'
      . '<title>' . esc_html($title . ($site !== '' ? ' · ' . $site : '')) . '</title>'
      . '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f4f5f7;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1f2937}'
      . '.box{max-width:440px;margin:24px;padding:32px 28px;background:#fff;border-radius:16px;box-shadow:0 10px 30px rgba(15,23,42,.08);text-align:center}'
      . 'h1{margin:0 0 12px;font-size:22px;line-height:1.3}p{margin:0 0 20px;font-size:15px;line-height:1.55;color:#4b5563}.site{margin:18px 0 0;font-size:13px;color:#9ca3af}'
      . 'button{padding:12px 28px;border:0;border-radius:10px;background:#1f2937;color:#fff;font-size:15px;font-weight:600;cursor:pointer}form{margin:0}</style></head><body><div class="box">'
      . '<h1>' . esc_html($title) . '</h1><p>' . esc_html($text) . '</p>' . $actions
      . ($site !== '' ? '<p class="site">' . esc_html($site) . '</p>' : '')
      . '</div></body></html>';
    // phpcs:enable
    exit();
  }
}
