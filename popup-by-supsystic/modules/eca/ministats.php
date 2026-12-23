<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0 (B220): one compact row of small counters (an icon, the number, a small % and a hint on hover) for the
 * email step cards (Emails & Steps) and the Automations / Newsletters lists. Opens and clicks are distinct people,
 * opens and clicks flagged as suspicious (mail scanners) are left out, as in Stats.
 */
final class CesMiniStatsPpsgen
{
  // the look of the row: icons, the number and a small % (the words and exact numbers in the hint)
  public static function variant(): string
  {
    return 'cesMiniA';
  }

  // 1,234 / 12.3k / 1.2M: fits a narrow card, the hint has the exact number
  public static function num(int $n): string
  {
    if ($n >= 1000000) {
      return number_format_i18n($n / 1000000, $n >= 10000000 ? 0 : 1) . 'M';
    }
    if ($n >= 10000) {
      return number_format_i18n($n / 1000, $n >= 100000 ? 0 : 1) . 'k';
    }
    return number_format_i18n($n);
  }

  public static function pct(int $part, int $base): string
  {
    return $base > 0 ? (string) round(min(1, $part / $base) * 100) . '%' : '';
  }

  /** $items: key, icon (dashicon), value, pct ('' = none), label, tip, muted */
  public static function row(array $items, string $class = ''): string
  {
    $out = '<span class="cesMini ' . esc_attr(trim(self::variant() . ' ' . $class)) . '">';
    foreach ($items as $it) {
      $tip = (string) ($it['tip'] ?? '');
      $out .= '<span class="cesMiniI cesMini-' . esc_attr((string) $it['key']) . (!empty($it['muted']) ? ' cesMiniMuted' : '') . '" title="' . esc_attr($tip) . '" aria-label="' . esc_attr($tip) . '">'
        . '<i class="dashicons dashicons-' . esc_attr((string) $it['icon']) . '" aria-hidden="true"></i>'
        . '<b aria-hidden="true">' . esc_html(self::num((int) $it['value'])) . '</b>'
        . ((string) ($it['pct'] ?? '') !== '' ? '<span class="cesMiniP" aria-hidden="true">' . esc_html((string) $it['pct']) . '</span>' : '')
        . '<em aria-hidden="true">' . esc_html((string) $it['label']) . '</em>'
        . '</span>';
    }
    return $out . '</span>';
  }

  /** an email step: waiting, sent, opened (%), clicked (%), unsubscribed (getChainStepStats) */
  public static function forStep(array $s): string
  {
    $wait = (int) ($s['current_waiting'] ?? 0);
    if (!empty($s['webhook'])) {
      $done = (int) ($s['webhook_done'] ?? 0);
      $bad = (int) ($s['webhook_errors'] ?? 0);
      return self::row([
        ['key' => 'wait', 'icon' => 'clock', 'value' => $wait, 'pct' => '', 'label' => __('waiting', 'popup-by-supsystic'), 'tip' => sprintf(_n('Waiting: %s person', 'Waiting: %s people', $wait, 'popup-by-supsystic'), number_format_i18n($wait))],
        ['key' => 'sent', 'icon' => 'yes', 'value' => $done, 'pct' => '', 'label' => __('done', 'popup-by-supsystic'), 'tip' => sprintf(_n('Sent to the address: %s time', 'Sent to the address: %s times', $done, 'popup-by-supsystic'), number_format_i18n($done))],
        ['key' => 'unsub', 'icon' => 'warning', 'value' => $bad, 'pct' => '', 'label' => __('errors', 'popup-by-supsystic'), 'tip' => sprintf(_n('Not delivered: %s time', 'Not delivered: %s times', $bad, 'popup-by-supsystic'), number_format_i18n($bad)), 'muted' => !$bad],
      ], 'cesMiniStep');
    }
    $sent = (int) ($s['sent_total'] ?? 0);
    $got = (int) ($s['delivered'] ?? $sent);
    $open = (int) ($s['open_unique_live'] ?? $s['open_unique'] ?? 0);
    $click = (int) ($s['click_unique_live'] ?? $s['click_unique'] ?? 0);
    $unsub = (int) ($s['unsubscribed_on_step'] ?? 0);
    $po = self::pct($open, $got);
    $pc = self::pct($click, $got);
    return self::row([
      ['key' => 'wait', 'icon' => 'clock', 'value' => $wait, 'pct' => '', 'label' => __('waiting', 'popup-by-supsystic'), 'tip' => sprintf(_n('Waiting: %s person waits for this email', 'Waiting: %s people wait for this email', $wait, 'popup-by-supsystic'), number_format_i18n($wait))],
      ['key' => 'sent', 'icon' => 'email-alt', 'value' => $sent, 'pct' => '', 'label' => __('sent', 'popup-by-supsystic'), 'tip' => sprintf(_n('Sent: %s email', 'Sent: %s emails', $sent, 'popup-by-supsystic'), number_format_i18n($sent))],
      ['key' => 'open', 'icon' => 'visibility', 'value' => $open, 'pct' => $po, 'label' => __('opened', 'popup-by-supsystic'), 'tip' => sprintf(__('Opened: %1$s people (%2$s of the people who got an email)', 'popup-by-supsystic'), number_format_i18n($open), $po ?: '0%')],
      ['key' => 'click', 'icon' => 'admin-links', 'value' => $click, 'pct' => $pc, 'label' => __('clicked', 'popup-by-supsystic'), 'tip' => sprintf(__('Clicked: %1$s people (%2$s of the people who got an email)', 'popup-by-supsystic'), number_format_i18n($click), $pc ?: '0%')],
      ['key' => 'unsub', 'icon' => 'dismiss', 'value' => $unsub, 'pct' => '', 'label' => __('unsub.', 'popup-by-supsystic'), 'tip' => sprintf(_n('Unsubscribed: %s person left from this email', 'Unsubscribed: %s people left from this email', $unsub, 'popup-by-supsystic'), number_format_i18n($unsub)), 'muted' => true],
    ], 'cesMiniStep');
  }

  /** an automation's people: in it now, finished, exited (getChainStats) */
  public static function forChainPeople(array $st): string
  {
    $now = (int) ($st['processing'] ?? 0);
    $fin = (int) ($st['finished'] ?? 0);
    $ex = (int) ($st['exited'] ?? 0);
    return self::row([
      ['key' => 'now', 'icon' => 'groups', 'value' => $now, 'pct' => '', 'label' => __('in it now', 'popup-by-supsystic'), 'tip' => sprintf(_n('In it now: %s person', 'In it now: %s people', $now, 'popup-by-supsystic'), number_format_i18n($now))],
      ['key' => 'fin', 'icon' => 'flag', 'value' => $fin, 'pct' => '', 'label' => __('finished', 'popup-by-supsystic'), 'tip' => sprintf(_n('Finished: %s person went through every step', 'Finished: %s people went through every step', $fin, 'popup-by-supsystic'), number_format_i18n($fin))],
      ['key' => 'exit', 'icon' => 'migrate', 'value' => $ex, 'pct' => '', 'label' => __('exited', 'popup-by-supsystic'), 'tip' => sprintf(_n('Exited: %s person left by an exit rule', 'Exited: %s people left by an exit rule', $ex, 'popup-by-supsystic'), number_format_i18n($ex)), 'muted' => true],
    ], 'cesMiniPeople');
  }

  /** an automation's or newsletter's emails: sent, opened (%), clicked (%), unsubscribed (getChainStats) */
  public static function forChainEmails(array $st): string
  {
    $sent = (int) ($st['total_letters'] ?? 0);
    $reached = (int) ($st['reached'] ?? 0);
    $open = (int) ($st['opened_live'] ?? 0);
    $click = (int) ($st['clicked_live'] ?? 0);
    $unsub = (int) ($st['unsubscribed'] ?? 0);
    $po = self::pct($open, $reached);
    $pc = self::pct($click, $reached);
    return self::row([
      ['key' => 'sent', 'icon' => 'email-alt', 'value' => $sent, 'pct' => '', 'label' => __('sent', 'popup-by-supsystic'), 'tip' => sprintf(__('Sent: %1$s emails to %2$s people', 'popup-by-supsystic'), number_format_i18n($sent), number_format_i18n($reached))],
      ['key' => 'open', 'icon' => 'visibility', 'value' => $open, 'pct' => $po, 'label' => __('opened', 'popup-by-supsystic'), 'tip' => sprintf(__('Opened: %1$s people (%2$s of the people who got an email)', 'popup-by-supsystic'), number_format_i18n($open), $po ?: '0%')],
      ['key' => 'click', 'icon' => 'admin-links', 'value' => $click, 'pct' => $pc, 'label' => __('clicked', 'popup-by-supsystic'), 'tip' => sprintf(__('Clicked: %1$s people (%2$s of the people who got an email)', 'popup-by-supsystic'), number_format_i18n($click), $pc ?: '0%')],
      ['key' => 'unsub', 'icon' => 'dismiss', 'value' => $unsub, 'pct' => '', 'label' => __('unsub.', 'popup-by-supsystic'), 'tip' => sprintf(_n('Unsubscribed: %s person', 'Unsubscribed: %s people', $unsub, 'popup-by-supsystic'), number_format_i18n($unsub)), 'muted' => true],
    ], 'cesMiniEmails');
  }
}
