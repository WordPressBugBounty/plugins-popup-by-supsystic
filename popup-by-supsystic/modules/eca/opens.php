<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.2: who opened or clicked an email: a person, a mail app or a security scanner.
 *
 * An open or a click is written at once (ppsgen_eca_step_events). What it starts (the tags of the step for an open or a
 * click, and with them the entry into an automation and, with CES PRO, the exit) waits until it is known that it was not a
 * scanner: a click is confirmed by the page it opens within 2 seconds, everything else is checked by the cron that sends
 * the emails, by the next open or click, or by the next admin page. When in doubt it is a person. A scanner starts
 * nothing; the service tag of the contact stays as it was.
 *
 * A scanner is: two events of one contact for one email within a second (the rule since 2.x, it always wins); a request no
 * mail program makes (HEAD, a script); three links within 10 seconds, or two events within 10 seconds after the email was
 * sent, or the program that was a scanner for this email a moment ago, unless the page confirmed a person. is_suspicious = 1 as before.
 *
 * A mail app is a program that loads the pictures of every email itself (Apple Mail with its privacy protection). It starts
 * what an open starts, as before; only the statistics tell it apart, by the user agent kept with opens since 2.3.2.
 *
 * ppsgen_eca_event_checks: one short row per event for two days; the large event table is not changed.
 */
final class CesEmailEventsPpsgen
{
  const TABLE = 'ppsgen_eca_event_checks';
  /** When this began (a time stamp): what was sent before is treated as before */
  const SINCE = 'ppsgen_eca_checks_since';
  const AJAX = 'ppsgen_email_click';
  /** Seconds before an event is checked, and the window of the rules */
  const WAIT = 10;
  const MAIL_APP = 'Mozilla/5.0';
  const WAITS = 0;
  const TAKEN = 1;
  const PERSON = 2;
  const CONFIRMED = 3;
  const ROBOT = 4;
  /** Days after sending: the statistics; the browser of a click is known as the contact; tags for an open, for a click */
  const COUNT_DAYS = 180;
  const KNOWN_DAYS = 7;
  const OPEN_TAG_DAYS = 7;
  const CLICK_TAG_DAYS = 30;

  public static function table(): string
  {
    global $wpdb;
    return $wpdb->prefix . self::TABLE;
  }

  public static function register(): void
  {
    add_action('wp_ajax_' . self::AJAX, [__CLASS__, 'confirm']);
    add_action('wp_ajax_nopriv_' . self::AJAX, [__CLASS__, 'confirm']);
    // where the cron does not run: any admin page, and with WP-Cron switched off any page
    add_action('admin_init', static function () {
      if (!wp_doing_ajax()) {
        self::settleLater();
      }
    });
    if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON && !is_admin()) {
      add_action('wp_loaded', [__CLASS__, 'settleLater']);
    }
  }

  public static function since(): int
  {
    return (int) get_option(self::SINCE, 0);
  }

  public static function ready(): bool
  {
    if (self::since()) {
      return true;
    }
    global $wpdb;
    $table = self::table();
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- names from this class
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$table} (
      `event_id` BIGINT(20) UNSIGNED NOT NULL,
      `contact_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
      `step_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
      `sent_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
      `at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
      `state` TINYINT(1) NOT NULL DEFAULT 0,
      `sign` VARCHAR(10) NOT NULL DEFAULT '',
      `agent` CHAR(32) NOT NULL DEFAULT '',
      PRIMARY KEY (`event_id`),
      KEY `state_at` (`state`, `at`),
      KEY `contact_step` (`contact_id`, `step_id`)
    ) " . $wpdb->get_charset_collate());
    // phpcs:enable
    $ok = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    $wpdb->suppress_errors($suppress);
    if ($ok) {
      update_option(self::SINCE, time(), true);
    }
    return $ok;
  }

  // ---- the request ------------------------------------------------------------------------------------------------------

  private static function agent(): string
  {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    return md5($ip . '|' . self::userAgent() . '|' . wp_salt('nonce'));
  }

  public static function userAgent(): string
  {
    return isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 255) : '';
  }

  /** What gives a scanner away in the request itself: '', head, script (no mail program asks so), prefetch */
  public static function sign(string $type): string
  {
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : 'GET';
    if ($method === 'HEAD') {
      return 'head';
    }
    if ($type === 'click') {
      foreach (['HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_PURPOSE', 'HTTP_X_MOZ'] as $key) {
        if (isset($_SERVER[$key]) && preg_match('/prefetch|preview/i', sanitize_text_field(wp_unslash($_SERVER[$key])))) {
          return 'prefetch';
        }
      }
    }
    return preg_match('~python-|curl/|wget|go-http|java/|okhttp|libwww|scrapy|headlesschrome|phantomjs|(?<!cu)bot\b|crawler|spider~i', self::userAgent()) ? 'script' : '';
  }

  // ---- writing ----------------------------------------------------------------------------------------------------------

  /**
   * An open or a click: [contact_id, flow_id, chain_id, step_id, event_type, clicked_url, …, sent_at]. One event per person
   * and email (a click: per link); a person after a scanner or a mail app is written too. Returns the id of the event.
   */
  public static function add($model, array $data): int
  {
    global $wpdb;
    $events = $wpdb->prefix . 'ppsgen_eca_step_events';
    $type = $data['event_type'] === 'click' ? 'click' : 'open';
    $sentAt = (int) ($data['sent_at'] ?? 0);
    unset($data['sent_at']);
    $data['created_at'] = current_time('mysql');
    $data['user_agent'] = self::userAgent();
    $where = $wpdb->prepare('contact_id = %d AND chain_id = %d AND flow_id = %d AND step_id = %d AND event_type = %s', $data['contact_id'], $data['chain_id'], $data['flow_id'], $data['step_id'], $type);
    if ($type === 'click') {
      $data['clicked_url'] = mb_substr((string) ($data['clicked_url'] ?? ''), 0, 255);
      $where .= $wpdb->prepare(' AND clicked_url = %s', $data['clicked_url']);
    }
    $ready = self::ready();
    $sign = $ready ? self::sign($type) : '';
    $isApp = $type === 'open' && $data['user_agent'] === self::MAIL_APP;
    $robot = 0;
    $app = 0;
    foreach ((array) $wpdb->get_results("SELECT id, is_suspicious, user_agent FROM {$events} WHERE {$where} ORDER BY id", ARRAY_A) as $row) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- prepared above
      if ((int) $row['is_suspicious'] === 1) {
        $robot = (int) $row['id'];
      } elseif ($type === 'open' && (string) $row['user_agent'] === self::MAIL_APP) {
        $app = (int) $row['id'];
      } else {
        return (int) $row['id'];
      }
    }
    if ($app && ($isApp || $sign !== '')) {
      return $app;
    }
    // the same scanner again, the second request of a redirect among them
    if ($robot && ($sign !== '' || !$ready || self::robotAgent(['contact_id' => (int) $data['contact_id'], 'step_id' => (int) $data['step_id'], 'agent' => self::agent(), 'at' => time()]))) {
      return $robot;
    }
    $data['is_suspicious'] = $sign !== '' ? 1 : 0;
    if (!$wpdb->insert($events, $data)) {
      return 0;
    }
    $id = (int) $wpdb->insert_id;
    if ($ready) {
      $wpdb->insert(self::table(), ['event_id' => $id, 'contact_id' => (int) $data['contact_id'], 'step_id' => (int) $data['step_id'], 'sent_at' => $sentAt, 'at' => time(), 'state' => $sign !== '' ? self::ROBOT : self::WAITS, 'sign' => $sign, 'agent' => self::agent()]);
    }
    $model->detectAutoCheck((int) $data['contact_id'], (int) $data['chain_id'], (int) $data['step_id'], (string) $data['created_at'], $sign !== '');
    if ($ready) {
      self::settleLater();
    } else {
      // no table (the database refused it): as before 2.3.2, at once
      self::start($model, ['id' => $id] + $data, $sentAt);
    }
    return $id;
  }

  /** The program that was a scanner for this email within ten minutes before */
  private static function robotAgent(array $row): bool
  {
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare('SELECT c.event_id FROM ' . self::table() . " c INNER JOIN {$wpdb->prefix}ppsgen_eca_step_events e ON e.id = c.event_id WHERE c.contact_id = %d AND c.step_id = %d AND c.agent = %s AND c.at BETWEEN %d AND %d AND e.is_suspicious = 1 LIMIT 1", $row['contact_id'], $row['step_id'], $row['agent'], (int) $row['at'] - 10 * MINUTE_IN_SECONDS, (int) $row['at'] + self::WAIT));
  }

  // ---- the page a click opened --------------------------------------------------------------------------------------------

  private static function token(int $eventId): string
  {
    return substr(hash_hmac('sha256', 'ces-click|' . $eventId, wp_salt('auth')), 0, 32);
  }

  /** The page tells that a person looks at it: visible for a second and a half. Printed only while the click waits */
  public static function askPage(int $eventId): void
  {
    global $wpdb;
    $waits = $eventId > 0 && self::since() && $wpdb->get_var($wpdb->prepare('SELECT event_id FROM ' . self::table() . " WHERE event_id = %d AND (state = %d OR sign = 'prefetch')", $eventId, self::WAITS));
    if (!$waits) {
      return;
    }
    add_action('wp_footer', static function () use ($eventId) {
      $data = wp_json_encode(['url' => admin_url('admin-ajax.php'), 'body' => ['action' => self::AJAX, 'plugin' => 'ppsgen', 'event' => $eventId, 'token' => self::token($eventId)]]);
      echo '<script>(function(d){var n=0,t=setInterval(function(){if(document.visibilityState!=="visible"||document.prerendering||++n<6)return;clearInterval(t);if(navigator.webdriver)return;var b=new FormData();Object.keys(d.body).forEach(function(k){b.append(k,d.body[k])});if(!(navigator.sendBeacon&&navigator.sendBeacon(d.url,b))&&window.fetch)fetch(d.url,{method:"POST",body:b,keepalive:true})},250)})(' . $data . ');</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON of our own values
    }, 99);
  }

  /** AJAX: the click is a person's, unless the rule of one second already said scanner */
  public static function confirm(): void
  {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- signed with the number of the event, for visitors
    $id = isset($_POST['event']) ? absint($_POST['event']) : 0;
    $token = isset($_POST['token']) && is_string($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    if (!$id || !self::since() || !hash_equals(self::token($id), $token) || !CesCommercePpsgen::frame()) {
      wp_send_json_error();
    }
    global $wpdb;
    $table = self::table();
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE event_id = %d", $id), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if ($row && $row['sign'] === 'prefetch' && (int) $row['state'] === self::ROBOT) {
      // the browser had loaded the page before the person went to it
      $wpdb->update("{$wpdb->prefix}ppsgen_eca_step_events", ['is_suspicious' => 0], ['id' => $id]);
      $wpdb->update($table, ['state' => self::WAITS, 'sign' => ''], ['event_id' => $id]);
      $row['state'] = self::WAITS;
    }
    $model = FramePpsgen::getInstance()->getModule('eca')->getModel();
    if ($row && (int) $row['state'] === self::WAITS) {
      self::check($model, $row, true);
    }
    wp_send_json_success();
  }

  // ---- the check ----------------------------------------------------------------------------------------------------------

  /** After this request's answer is sent */
  public static function settleLater(): void
  {
    static $once = false;
    if ($once || !self::since()) {
      return;
    }
    $once = true;
    add_action('shutdown', static function () {
      global $wpdb;
      // nothing waits most of the time: one look at an index
      if ($wpdb->get_var($wpdb->prepare('SELECT event_id FROM ' . self::table() . ' WHERE state <= %d AND at <= %d LIMIT 1', self::TAKEN, time() - self::WAIT)) && CesCommercePpsgen::frame()) {
        if (function_exists('fastcgi_finish_request')) {
          fastcgi_finish_request();
        }
        self::settle(FramePpsgen::getInstance()->getModule('eca')->getModel(), 20);
      }
    });
  }

  /** The events whose time has come, each once */
  public static function settle($model, int $limit = 200): void
  {
    if (!self::since()) {
      return;
    }
    global $wpdb;
    $table = self::table();
    $now = time();
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a table name
    // taken by a request that died on the way: again
    $wpdb->query($wpdb->prepare("UPDATE {$table} SET state = %d WHERE state = %d AND at < %d", self::WAITS, self::TAKEN, $now - 10 * MINUTE_IN_SECONDS));
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE state = %d AND at <= %d ORDER BY at, event_id LIMIT %d", self::WAITS, $now - self::WAIT, $limit), ARRAY_A) as $row) {
      self::check($model, $row, false);
    }
    $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE state >= %d AND at < %d LIMIT 2000", self::PERSON, $now - 2 * DAY_IN_SECONDS));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
  }

  private static function check($model, array $row, bool $confirmed): void
  {
    global $wpdb;
    $table = self::table();
    $id = (int) $row['event_id'];
    if (!$wpdb->query($wpdb->prepare("UPDATE {$table} SET state = %d WHERE event_id = %d AND state = %d", self::TAKEN, $id, self::WAITS))) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
      return; // another request has it
    }
    $event = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_eca_step_events WHERE id = %d", $id), ARRAY_A);
    $robot = !$event || (int) $event['is_suspicious'] === 1;
    if (!$robot && !$confirmed) {
      $others = self::robotGroup($event, $row) ?: (self::robotAgent($row) ? [$id] : []);
      if ($others) {
        $model->markAutoCheck($others, (int) $event['contact_id']);
        $robot = true;
      }
    }
    if (!$robot) {
      self::start($model, $event, (int) $row['sent_at']);
    }
    $wpdb->update($table, ['state' => $robot ? self::ROBOT : ($confirmed ? self::CONFIRMED : self::PERSON)], ['event_id' => $id]);
  }

  /** The events that only a scanner makes together with this one, [] = a person. A confirmed one speaks for all */
  private static function robotGroup(array $event, array $row): array
  {
    global $wpdb;
    $table = self::table();
    $near = (array) $wpdb->get_results($wpdb->prepare(
      "SELECT c.event_id, c.at, c.state, e.event_type, e.clicked_url FROM {$table} c INNER JOIN {$wpdb->prefix}ppsgen_eca_step_events e ON e.id = c.event_id
      WHERE c.contact_id = %d AND c.step_id = %d AND c.at BETWEEN %d AND %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
      $event['contact_id'],
      $event['step_id'],
      (int) $row['at'] - self::WAIT,
      (int) $row['at'] + self::WAIT
    ), ARRAY_A);
    $links = [];
    $first = [];
    foreach ($near as $n) {
      if ((int) $n['state'] === self::CONFIRMED) {
        return [];
      }
      if ($n['event_type'] === 'click') {
        $links[(string) $n['clicked_url']] = (int) $n['event_id'];
      }
      if ((int) $row['sent_at'] > 0 && (int) $n['at'] <= (int) $row['sent_at'] + self::WAIT) {
        $first[] = (int) $n['event_id'];
      }
    }
    return count($links) >= 3 || count($first) >= 2 ? array_map('intval', array_column($near, 'event_id')) : [];
  }

  /** What an open or a click of a person (or a mail app) starts: the tags of the step, once per email or link */
  private static function start($model, array $event, int $sentAt): void
  {
    global $wpdb;
    $type = (string) $event['event_type'];
    $age = $sentAt > 0 ? time() - $sentAt : 0;
    $late = $age > ($type === 'click' ? self::CLICK_TAG_DAYS : self::OPEN_TAG_DAYS) * DAY_IN_SECONDS;
    // an email sent before 2.3.2 starts nothing after its 7 days, as before
    if ($late || ($age > self::KNOWN_DAYS * DAY_IN_SECONDS && $sentAt < self::since())) {
      return;
    }
    // an earlier open by the mail app has started it already
    if ($type === 'open' && $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_eca_step_events WHERE contact_id = %d AND chain_id = %d AND flow_id = %d AND step_id = %d AND event_type = 'open' AND is_suspicious = 0 AND id < %d LIMIT 1", $event['contact_id'], $event['chain_id'], $event['flow_id'], $event['step_id'], $event['id']))) {
      return;
    }
    $model->applyEventTags($type, (int) $event['step_id'], (int) $event['contact_id']);
  }

  /** A host of this site, with or without www */
  public static function ownHost(string $host): bool
  {
    $plain = static function (string $h): string {
      return (string) preg_replace('/^www\./', '', strtolower($h));
    };
    return $host !== '' && $plain($host) === $plain((string) wp_parse_url(home_url(), PHP_URL_HOST));
  }
}
