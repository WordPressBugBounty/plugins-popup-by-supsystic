<?php
/**
 * Asks for a review on WordPress.org once CES has done something useful for the site, the same system as in Data
 * Tables, Photo Gallery, Easy Google Maps and Ultimate Maps: a card "Is CES working well?" on the CES list pages and
 * Home (never inside an editor or a setup flow), the "Rate us ★★★★★" link in the plugin's row on the Plugins page.
 *
 * Moments of success, in the order the card picks them:
 * - an email campaign brought paid orders (Reports › Conversions);
 * - a newsletter went out to contacts;
 * - an automation is working: contacts open its emails;
 * - the forms collected their first submissions (10+);
 * - a live popup was seen by visitors (100+ views);
 * - a play is live;
 * - an add-on (PRO) reported its own moment: do_action('ppsgen_review_moment', $type, ['title' => …, 'text' => …]);
 * then, only on sites that never answered the old review notice: 25+ contacts in the CRM, or two weeks of use.
 *
 * Timing as in the other plugins: no card in the first 3 days; "Not now", "Contact support" and × put it off for 30
 * days, the third time for good; "Write a review" and "I already did" end it. The answer is kept per user. The old Home
 * notice of CES (options ppsgen_feedback_*) is replaced: a site that answered it is asked once more only after a real
 * success, and "Not now" there is final.
 */
if (!defined('ABSPATH')) {
  exit();
}

class PpsgenReviewRequest
{
  const REVIEW_URL = 'https://wordpress.org/support/plugin/popup-by-supsystic/reviews/#new-post';
  const SUPPORT_URL = 'https://supsystic.com/contact-us/';
  const OPTION = 'ppsgen_review';

  // No card in the first days after install, whatever happens
  const MIN_DAYS = 3;
  // Without any moment the card comes after two weeks of use
  const FALLBACK_DAYS = 14;
  const SUBMITS_MILESTONE = 10;
  const POPUP_VIEWS_MILESTONE = 100;
  const AUTOMATION_OPENS = 3;
  const CONTACTS_MILESTONE = 25;
  const SNOOZE_DAYS = 30;
  const MAX_SNOOZES = 3;

  /** CES pages that show the card: Home and the lists, never an editor or a setup flow */
  const TABS = ['dashboard', 'popup_list', 'form_list', 'contact_list', 'eca_newsletters', 'eca_chains', 'report_popups', 'report_forms', 'eca_step_events', 'eca_conversions'];

  /** @var array|null */
  private $state;

  /** @var array|null|false False until the card is built for the current request */
  private $card = false;

  /** @var PpsgenReviewRequest|null */
  private static $instance;

  public static function instance(): self
  {
    if (!self::$instance) {
      self::$instance = new self();
    }
    return self::$instance;
  }

  public static function register(): void
  {
    $self = self::instance();
    add_action('ppsgen_review_moment', [$self, 'recordMoment'], 10, 2);
    add_action('wp_ajax_ppsgen_review_respond', [$self, 'ajaxRespond']);
    if (is_admin()) {
      add_filter('plugin_row_meta', [$self, 'addPluginRowLink'], 10, 2);
      add_action('admin_enqueue_scripts', [$self, 'enqueueAssets']);
    }
  }

  /**
   * Handler of the "ppsgen_review_moment" action: an add-on reports its own moment of success.
   * @param string $type a short key, e.g. "ab_test"
   * @param array $data ['eyebrow' => …, 'title' => …, 'text' => …] translated texts
   */
  public function recordMoment($type, $data = []): void
  {
    $type = is_string($type) ? sanitize_key($type) : '';
    if ($type === '' || !is_array($data) || empty($data['title']) || !is_string($data['title'])) {
      return;
    }
    $state = $this->getState();
    if (!empty($state['moments'][$type])) {
      return;
    }
    $clean = function ($value, $max) {
      return is_string($value) ? mb_substr(sanitize_text_field($value), 0, $max) : '';
    };
    $state['moments'][$type] = [
      'eyebrow' => $clean($data['eyebrow'] ?? '', 60),
      'title' => $clean($data['title'], 160),
      'text' => $clean($data['text'] ?? '', 240),
      'time' => time(),
    ];
    $this->saveState($state);
  }

  /**
   * The card for the current user on the current CES page, or null when there is nothing to show.
   */
  public function getCard(): ?array
  {
    if ($this->card !== false) {
      return $this->card;
    }
    $this->card = null;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
    $page = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
    $tab = isset($_GET['tab']) && is_string($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
    if (!is_admin() || wp_doing_ajax() || $page !== 'ppsgen' || !in_array($tab !== '' ? $tab : 'dashboard', self::TABS, true)) {
      return null;
    }
    // People who stay on Classic Popup are not asked; filter to switch the card off on a site
    if ((function_exists('ppsgen_is_legacy_active') && ppsgen_is_legacy_active()) || !apply_filters('ppsgen_review_request', true)) {
      return null;
    }
    $userId = get_current_user_id();
    if (!$userId || !current_user_can('manage_options')) {
      return null;
    }
    $answer = $this->getAnswer($userId);
    if ($answer['status'] === 'rated' || $answer['status'] === 'dismissed') {
      return null;
    }
    if ($answer['status'] === 'snoozed' && $answer['until'] > time()) {
      return null;
    }
    $state = $this->getState();
    if (time() - $state['since'] < self::MIN_DAYS * DAY_IN_SECONDS) {
      return null;
    }
    $moment = $this->pickMoment($state);
    if (!$moment) {
      return null;
    }
    $this->card = array_merge(['link' => '', 'linkText' => ''], $moment, [
      'reviewUrl' => self::REVIEW_URL,
      'supportUrl' => self::SUPPORT_URL,
      'ajaxUrl' => admin_url('admin-ajax.php'),
      'nonce' => wp_create_nonce('ppsgen_review'),
    ]);
    return $this->card;
  }

  public function enqueueAssets(): void
  {
    if (!$this->getCard()) {
      return;
    }
    $base = PPSGEN_PLUGIN_DIR . 'modules/dashboard/assets/';
    $url = PPSGEN_PLUGIN_URL . 'modules/dashboard/assets/';
    $version = PPSGEN_VERSION . '.' . max((int) @filemtime($base . 'css/backend.review.css'), (int) @filemtime($base . 'js/backend.review.js'));
    wp_enqueue_style('ppsgen-review', $url . 'css/backend.review.css', [], $version);
    wp_enqueue_script('ppsgen-review', $url . 'js/backend.review.js', [], $version, true);
  }

  /** AJAX: the answer of the current user to the card */
  public function ajaxRespond(): void
  {
    if (!check_ajax_referer('ppsgen_review', '_wpnonce', false) || !current_user_can('manage_options')) {
      wp_send_json_error(null, 403);
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
    $answer = isset($_POST['answer']) && is_string($_POST['answer']) ? sanitize_key(wp_unslash($_POST['answer'])) : '';
    if (!$this->saveAnswer(get_current_user_id(), $answer)) {
      wp_send_json_error(null, 400);
    }
    wp_send_json_success();
  }

  /**
   * Saves the answer of a user. "rate" and "done" end the requests; "later", "support" and "close" put them off for a
   * month, and the third time (or the first time on a site that answered the old review notice) for good.
   */
  public function saveAnswer($userId, $answer): bool
  {
    $userId = (int) $userId;
    if (!$userId || !is_string($answer)) {
      return false;
    }
    $now = time();
    if ($answer === 'rate' || $answer === 'done') {
      update_user_meta($userId, self::OPTION, ['status' => 'rated', 'answer' => $answer, 'time' => $now]);
      return true;
    }
    if (in_array($answer, ['later', 'support', 'close'], true)) {
      $snoozes = $this->getAnswer($userId)['snoozes'] + 1;
      $final = $snoozes >= self::MAX_SNOOZES || $this->getState()['legacy'];
      update_user_meta($userId, self::OPTION, [
        'status' => $final ? 'dismissed' : 'snoozed',
        'answer' => $answer,
        'until' => $now + self::SNOOZE_DAYS * DAY_IN_SECONDS,
        'snoozes' => $snoozes,
        'time' => $now,
      ]);
      return true;
    }
    return false;
  }

  /** "Rate us ★★★★★" in the plugin's row on the Plugins page */
  public function addPluginRowLink($links, $file)
  {
    if (!is_array($links) || $file !== plugin_basename(PPSGEN_PLUGIN_DIR . 'pps.php')) {
      return $links;
    }
    $links[] = sprintf(
      '<a href="%s" target="_blank" rel="noopener noreferrer" aria-label="%s">%s <span style="color:#ffb900;letter-spacing:1px;" aria-hidden="true">&#9733;&#9733;&#9733;&#9733;&#9733;</span></a>',
      esc_url(self::REVIEW_URL),
      esc_attr__('Rate CES on WordPress.org', 'popup-by-supsystic'),
      esc_html__('Rate us', 'popup-by-supsystic')
    );
    return $links;
  }

  /** Site state: when CES started to be used, the moments add-ons reported and whether the old notice was answered */
  public function getState(): array
  {
    if ($this->state !== null) {
      return $this->state;
    }
    $state = get_option(self::OPTION);
    if (!is_array($state) || !isset($state['since']) || !is_int($state['since'])) {
      $state = $this->createState();
      update_option(self::OPTION, $state, false);
    }
    $state['legacy'] = !empty($state['legacy']);
    $state['moments'] = isset($state['moments']) && is_array($state['moments']) ? $state['moments'] : [];
    $this->state = $state;
    return $this->state;
  }

  /** @return array ['status' => ''|'snoozed'|'rated'|'dismissed', 'until' => int, 'snoozes' => int] */
  public function getAnswer($userId): array
  {
    $answer = get_user_meta((int) $userId, self::OPTION, true);
    $answer = is_array($answer) ? $answer : [];
    return [
      'status' => isset($answer['status']) && is_string($answer['status']) ? $answer['status'] : '',
      'until' => isset($answer['until']) ? (int) $answer['until'] : 0,
      'snoozes' => isset($answer['snoozes']) ? max(0, (int) $answer['snoozes']) : 0,
    ];
  }

  private function saveState(array $state): void
  {
    $this->state = $state;
    update_option(self::OPTION, ['since' => (int) $state['since'], 'legacy' => !empty($state['legacy']), 'moments' => $state['moments']], false);
  }

  /**
   * The first state of a site. Existing sites keep their history: the start is the earliest of the old notice's start
   * and the first popup, form or contact; an answered old notice ("Leave a review" / "Already reviewed") is remembered.
   */
  private function createState(): array
  {
    global $wpdb;
    $now = time();
    $since = $now;
    foreach (['ppsgen_feedback_started_at', 'ppsgen_pro_offer_started_at'] as $option) {
      $value = (int) get_option($option);
      if ($value > 0) {
        $since = min($since, $value);
      }
    }
    $suppress = $wpdb->suppress_errors(true);
    foreach (['popups' => 'created_at', 'forms' => 'created_at', 'contacts' => 'created_at'] as $table => $column) {
      $first = $wpdb->get_var("SELECT MIN({$column}) FROM {$wpdb->prefix}ppsgen_{$table}");
      if ($first && ($time = strtotime((string) $first)) && $time > 0) {
        $since = min($since, $time);
      }
    }
    $wpdb->suppress_errors($suppress);
    $legacy = (int) get_option('ppsgen_feedback_submit') > 0 || (int) get_option('ppsgen_feedback_already') > 0;
    return ['since' => (int) $since, 'legacy' => $legacy, 'moments' => []];
  }

  private function pickMoment(array $state): ?array
  {
    global $wpdb;
    $p = $wpdb->prefix . 'ppsgen_';
    $admin = function (string $tab): string {
      return admin_url('admin.php?page=ppsgen&tab=' . $tab);
    };
    $suppress = $wpdb->suppress_errors(true);
    $moment = null;
    $frame = class_exists('FramePpsgen') ? FramePpsgen::getInstance() : null;
    $eca = $frame && $frame->getModule('eca') ? $frame->getModule('eca')->getModel() : null;
    $newsletterIds = $eca && method_exists($eca, 'getNewsletterIds') ? array_map('intval', (array) $eca->getNewsletterIds()) : [];

    // An email campaign brought paid orders
    $paid = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}eca_conversions WHERE status IN ('paid', 'completed')");
    if ($paid > 0) {
      $moment = [
        'type' => 'conversion',
        'eyebrow' => __('Sales from your emails', 'popup-by-supsystic'),
        /* translators: %d: number of paid orders */
        'title' => sprintf(_n('Your emails brought %d paid order', 'Your emails brought %d paid orders', $paid, 'popup-by-supsystic'), $paid),
        'text' => __('CES connects every sale to the email that brought the buyer back.', 'popup-by-supsystic'),
        'link' => $admin('eca_conversions'),
        'linkText' => __('See conversions', 'popup-by-supsystic'),
      ];
    }

    // A newsletter went out to contacts
    if (!$moment && $eca && method_exists($eca, 'getNewsletterState')) {
      $best = null;
      foreach ($newsletterIds as $id) {
        $sent = $eca->getNewsletterState($id);
        if (in_array($sent['status'] ?? '', ['sent', 'sending'], true) && (int) ($sent['recipients'] ?? 0) > 0 && (!$best || (int) $sent['sent_at'] > (int) $best['sent_at'])) {
          $best = $sent + ['id' => $id];
        }
      }
      if ($best) {
        $name = (string) $wpdb->get_var($wpdb->prepare("SELECT name FROM {$p}eca_chains WHERE id = %d", $best['id']));
        $name = trim($name) !== '' ? trim($name) : __('Your newsletter', 'popup-by-supsystic');
        $recipients = (int) $best['recipients'];
        $moment = [
          'type' => 'newsletter',
          'eyebrow' => __('Newsletter sent', 'popup-by-supsystic'),
          /* translators: 1: newsletter name, 2: number of contacts */
          'title' => sprintf(_n('“%1$s” went out to %2$d contact', '“%1$s” went out to %2$d contacts', $recipients, 'popup-by-supsystic'), $name, $recipients),
          'text' => __('Opens and clicks come in as your contacts read it.', 'popup-by-supsystic'),
          'link' => $admin('eca_newsletters'),
          'linkText' => __('See newsletters', 'popup-by-supsystic'),
        ];
      }
    }

    // An automation is working: contacts open its emails
    if (!$moment) {
      $exclude = $newsletterIds ? ' AND e.chain_id NOT IN (' . implode(',', $newsletterIds) . ')' : '';
      $row = $wpdb->get_row(
        "SELECT c.name, COUNT(DISTINCT e.contact_id) AS opened FROM {$p}eca_step_events e INNER JOIN {$p}eca_chains c ON c.id = e.chain_id
        WHERE e.event_type = 'open' AND e.is_suspicious = 0{$exclude} GROUP BY e.chain_id ORDER BY opened DESC LIMIT 1",
        ARRAY_A
      );
      if ($row && (int) $row['opened'] >= self::AUTOMATION_OPENS) {
        $name = trim((string) $row['name']) !== '' ? trim((string) $row['name']) : __('Your automation', 'popup-by-supsystic');
        $moment = [
          'type' => 'automation',
          'eyebrow' => __('Automation at work', 'popup-by-supsystic'),
          /* translators: %s: automation name */
          'title' => sprintf(__('“%s” is working for you', 'popup-by-supsystic'), $name),
          /* translators: %d: number of contacts */
          'text' => sprintf(__('%d contacts have opened its emails, without you sending a thing.', 'popup-by-supsystic'), (int) $row['opened']),
          'link' => $admin('eca_chains'),
          'linkText' => __('See automations', 'popup-by-supsystic'),
        ];
      }
    }

    // The forms collected their first submissions
    if (!$moment) {
      $submits = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}form_submits");
      if ($submits >= self::SUBMITS_MILESTONE) {
        $moment = [
          'type' => 'submits',
          'eyebrow' => __('Leads collected', 'popup-by-supsystic'),
          /* translators: %d: number of form submissions */
          'title' => sprintf(__('Your forms have collected %d submissions', 'popup-by-supsystic'), $submits),
          'text' => __('Every one is a contact in your CRM, ready for a follow-up.', 'popup-by-supsystic'),
          'link' => $admin('report_forms'),
          'linkText' => __('See form report', 'popup-by-supsystic'),
        ];
      }
    }

    // A live popup was seen by visitors
    if (!$moment) {
      $rows = $wpdb->get_results(
        "SELECT p.name, o.option_value FROM {$p}options o INNER JOIN {$p}popups p ON p.id = o.mod_obj_id
        WHERE o.mod_slug = 'popup' AND o.option_group = 'stats' AND o.option_name = 'total_views' AND p.active = 1",
        ARRAY_A
      );
      $top = null;
      foreach ((array) $rows as $row) {
        $views = (int) trim((string) $row['option_value'], "\" \t\n\r");
        if ($views >= self::POPUP_VIEWS_MILESTONE && (!$top || $views > $top['views'])) {
          $top = ['name' => (string) $row['name'], 'views' => $views];
        }
      }
      if ($top) {
        $name = trim($top['name']) !== '' ? trim($top['name']) : __('Your popup', 'popup-by-supsystic');
        $moment = [
          'type' => 'popup',
          'eyebrow' => __('Popup live', 'popup-by-supsystic'),
          /* translators: 1: popup name, 2: number of views */
          'title' => sprintf(__('“%1$s” has been seen %2$d times', 'popup-by-supsystic'), $name, $top['views']),
          'text' => __('Visitors see your offer, and every signup lands in your CRM.', 'popup-by-supsystic'),
          'link' => $admin('report_popups'),
          'linkText' => __('See popup report', 'popup-by-supsystic'),
        ];
      }
    }

    // A play is live
    if (!$moment && $frame && $frame->getModule('dashboard') && method_exists($frame->getModule('dashboard'), 'getPlays')) {
      foreach ($frame->getModule('dashboard')->getPlays()->getPlays() as $play) {
        if (($play['status'] ?? '') === 'live') {
          $name = trim((string) ($play['name'] ?? '')) !== '' ? trim((string) $play['name']) : __('Your play', 'popup-by-supsystic');
          $moment = [
            'type' => 'play',
            'eyebrow' => __('Play live', 'popup-by-supsystic'),
            /* translators: %s: play name */
            'title' => sprintf(__('“%s” is live on your site', 'popup-by-supsystic'), $name),
            'text' => __('Its popup, form and follow-up emails now work together on their own.', 'popup-by-supsystic'),
            'link' => $admin('plays'),
            'linkText' => __('See plays', 'popup-by-supsystic'),
          ];
          break;
        }
      }
    }

    // A moment an add-on reported
    if (!$moment) {
      foreach ($state['moments'] as $type => $reported) {
        if (is_array($reported) && !empty($reported['title'])) {
          $moment = [
            'type' => (string) $type,
            'eyebrow' => !empty($reported['eyebrow']) ? (string) $reported['eyebrow'] : __('Nice work', 'popup-by-supsystic'),
            'title' => (string) $reported['title'],
            'text' => (string) ($reported['text'] ?? ''),
          ];
          break;
        }
      }
    }

    // A site that answered the old review notice is asked once more only after a real success
    if (!$moment && !$state['legacy']) {
      $contacts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}contacts WHERE deleted_at IS NULL");
      if ($contacts >= self::CONTACTS_MILESTONE) {
        $moment = [
          'type' => 'contacts',
          'eyebrow' => __('Milestone', 'popup-by-supsystic'),
          /* translators: %d: number of contacts */
          'title' => sprintf(__('Your CRM holds %d contacts', 'popup-by-supsystic'), $contacts),
          'text' => __('Nice work. Every one of them can get your next email.', 'popup-by-supsystic'),
          'link' => $admin('contact_list'),
          'linkText' => __('See contacts', 'popup-by-supsystic'),
        ];
      } else {
        $days = (int) floor((time() - $state['since']) / DAY_IN_SECONDS);
        $built = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}popups") + (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}forms");
        if ($built >= 1 && $days >= self::FALLBACK_DAYS) {
          $weeks = (int) floor($days / 7);
          $moment = [
            'type' => 'time',
            'eyebrow' => __('Thank you for using CES', 'popup-by-supsystic'),
            /* translators: %d: number of weeks */
            'title' => $weeks < 9 ? sprintf(__('CES has been working on your site for %d weeks', 'popup-by-supsystic'), $weeks) : __('CES has been working on your site for a while now', 'popup-by-supsystic'),
            'text' => __('We hope it makes popups, forms and follow-ups a pleasure.', 'popup-by-supsystic'),
          ];
        }
      }
    }
    $wpdb->suppress_errors($suppress);
    return $moment;
  }
}
