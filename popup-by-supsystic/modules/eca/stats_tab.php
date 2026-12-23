<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.2: the Stats of a newsletter ('n'), an automation ('a') and one step of it ('s'), with and without CES PRO. The
 * numbers are CesEmailStatsPpsgen's, put together here (data()); public/assets/js/ppsgen.backend.stats.js draws them with
 * the blocks of the Stats of popups and forms.
 *
 * A newsletter goes out once: its first 48 hours, next to the last five. An automation and a step work all the time: what
 * was sent in the period and, of these emails, how many were opened and clicked, by the week of sending.
 */
final class CesEmailStatsTabPpsgen
{
  const PERIODS = [7, 30, 90, 0];
  /** People who got an email before CES says anything about it */
  const ENOUGH = 50;
  const FEW = 5;

  private static function model()
  {
    $eca = FramePpsgen::getInstance()->getModule('ecaExt') ?: FramePpsgen::getInstance()->getModule('eca');
    return $eca ? $eca->getModel() : null;
  }

  private static function num($n, int $decimals = 0): string
  {
    return number_format_i18n((float) $n, $decimals);
  }

  private static function pct(float $part, float $of): string
  {
    return CesStatsTabPpsgen::pct($part, $of);
  }

  private static function settings($row): array
  {
    $s = json_decode((string) ($row['settings'] ?? ''), true);
    return is_array($s) ? $s : [];
  }

  /** The editor with a step open on one of its lists of people */
  private static function people(int $chainId, int $stepId, string $state): string
  {
    return admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . $chainId . '&ces_step=' . $stepId . '&ces_people=' . $state);
  }

  // ---- the tab --------------------------------------------------------------------------------------------------------

  /** $open = the page opens on this tab; else the numbers are read when the tab is opened (a newsletter may be big) */
  public static function html(int $chainId, bool $open): string
  {
    $model = self::model();
    if (!$model || !$chainId) {
      return '';
    }
    $letter = $model->isNewsletter($chainId);
    CesStatsTabPpsgen::assets();
    wp_localize_script('ppsgen-backend-stats', 'cesStatsEmail', [
      'data' => $open ? self::data('a', $chainId, 90) : null,
      't' => self::strings(),
      'ai' => admin_url('admin.php?page=ppsgen&tab=ai_connectors'),
      // a newsletter that is out has its people in the Recipients tab
      'letter' => $letter && (int) $model->getOption('sent_at', 'newsletter', $chainId, 'eca') > 0,
    ]);
    return '<div class="cesStats" data-kind="' . ($letter ? 'n' : 'a') . '" data-id="' . $chainId . '"></div>';
  }

  private static function strings(): array
  {
    return [
      'salesOff' => __('Stop counting sales', 'popup-by-supsystic'),
      'salesNote' => __('Records the orders of your shop. Clicks in popups are counted too, with a 7-day cookie.', 'popup-by-supsystic'),
      'own' => __('Security scanners are not counted. Links to other sites are not counted.', 'popup-by-supsystic'),
      'opened' => __('Opened', 'popup-by-supsystic'),
      'clicked' => __('Clicked', 'popup-by-supsystic'),
      'sent' => __('Emails sent', 'popup-by-supsystic'),
      'hours' => __('First 48 hours after sending', 'popup-by-supsystic'),
      'hoursNote' => __('each column is 2 hours', 'popup-by-supsystic'),
      'of' => [
        'day' => __('% of the emails sent that day', 'popup-by-supsystic'),
        'week' => __('% of the emails sent that week', 'popup-by-supsystic'),
        'month' => __('% of the emails sent that month', 'popup-by-supsystic'),
      ],
      'coming' => __('still coming in', 'popup-by-supsystic'),
      'mails' => __('Email by email', 'popup-by-supsystic'),
      'mail' => __('Email', 'popup-by-supsystic'),
      'got' => __('Got it', 'popup-by-supsystic'),
      'left' => _x('Left', 'people who left an automation', 'popup-by-supsystic'),
      'lost' => __('Who did not get it or left', 'popup-by-supsystic'),
      'path' => __('From the email to a sale', 'popup-by-supsystic'),
      'answers' => __('Last answers', 'popup-by-supsystic'),
      'untracked' => __('Not tracked', 'popup-by-supsystic'),
    ] + CesStatsTabPpsgen::strings('e');
  }

  // ---- the numbers ----------------------------------------------------------------------------------------------------

  /** Everything a tab shows; $period in days, 0 = all time (a newsletter has no period) */
  public static function data(string $kind, int $id, int $period): array
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $model = self::model();
    $step = $kind === 's' ? (array) $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}ppsgen_eca_chain_step WHERE id = %d", $id), ARRAY_A) : [];
    $chainId = $kind === 's' ? (int) ($step['chain_id'] ?? 0) : $id;
    $chain = $chainId ? (array) $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}ppsgen_eca_chains WHERE id = %d", $chainId), ARRAY_A) : [];
    if (!$model || !$chain) {
      return [];
    }
    $steps = self::stepsOf($chainId);
    if ($kind !== 's') {
      $kind = $model->isNewsletter($chainId) ? 'n' : 'a';
    }
    $step = $kind === 'n' ? $steps[0] ?? [] : $step;
    $name = $kind === 's' ? self::stepName($step) : (string) $chain['name'];
    $out = [
      'kind' => $kind,
      'id' => $id,
      'period' => $kind === 'n' ? 0 : (in_array($period, self::PERIODS, true) ? $period : 90),
      'name' => $name !== '' ? $name : __('Untitled', 'popup-by-supsystic'),
    ];
    if ($kind === 'n') {
      return self::newsletter($out, $chainId, $step, $model);
    }
    if ($kind === 's' && self::isHook($step)) {
      return self::webhook($out, $step, $chain);
    }
    return self::ongoing($out, $chain, $step, $steps);
  }

  /** The steps of an automation in their order */
  private static function stepsOf(int $chainId): array
  {
    global $wpdb;
    return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ppsgen_eca_chain_step WHERE chain_id = %d ORDER BY step_order ASC, id ASC", $chainId), ARRAY_A);
  }

  private static function stepName(array $step): string
  {
    $name = (string) (self::settings($step)['name'] ?? $step['name'] ?? '');
    return $name !== '' ? $name : __('Untitled', 'popup-by-supsystic');
  }

  private static function isHook(array $step): bool
  {
    return (self::settings($step)['step_action'] ?? 'email') === 'webhook';
  }

  /** Is the tracking of opens ('open') or links ('link') switched off for this email? */
  private static function off(array $step, string $what): bool
  {
    return !empty(self::settings($step)["send_without_{$what}_tracking"]);
  }

  /** What is not tracked in any of these emails: no line of zeros for it in the charts */
  private static function hidden(array $mails): array
  {
    $out = [];
    foreach (['open', 'click'] as $what) {
      $out[$what] = $mails && !array_filter($mails, static function ($s) use ($what) {
        return !self::off($s, $what === 'open' ? 'open' : 'link');
      });
    }
    return $out;
  }

  // ---- a newsletter ---------------------------------------------------------------------------------------------------

  private static function newsletter(array $out, int $id, array $step, $model): array
  {
    $state = $model->getNewsletterState($id);
    $stepId = (int) ($step['id'] ?? 0);
    $n = $stepId ? CesEmailStatsPpsgen::steps([$stepId])[$stepId] : CesEmailStatsPpsgen::NONE;
    $lost = $stepId ? CesEmailStatsPpsgen::notSent('step_id', [$stepId])[$stepId] ?? [] : [];
    $fmt = 'j M, ' . get_option('time_format');
    if (!$n['sent'] && !$lost) {
      $waits = in_array($state['status'], ['draft', 'scheduled'], true);
      $text = __('The emails are in the queue. The first numbers come in a few minutes.', 'popup-by-supsystic');
      if ($state['status'] === 'scheduled') {
        /* translators: %s: a date and time */
        $text = sprintf(__('It goes out on %s. The numbers come with the first email.', 'popup-by-supsystic'), date_i18n($fmt, $state['send_at']));
      } elseif ($waits) {
        $text = __('Delivered, opened, clicked and sold: the numbers come with the first email.', 'popup-by-supsystic');
      }
      return $out + ['empty' => ['title' => $waits ? __('This newsletter has not been sent yet', 'popup-by-supsystic') : __('Nobody has got this newsletter yet', 'popup-by-supsystic'), 'text' => $text, 'button' => __('Open the email', 'popup-by-supsystic'), 'go' => 'steps']];
    }
    $last = self::lastFive($id, (int) $state['sent_at']);
    $out['compared'] = implode(' · ', array_filter([
      /* translators: %s: a date and time */
      $state['sent_at'] ? sprintf(__('Sent on %s', 'popup-by-supsystic'), date_i18n($fmt, $state['sent_at'])) : '',
      /* translators: %d: how many newsletters */
      $last ? sprintf(_n('compared with your last %d newsletter', 'compared with your last %d newsletters', $last['count'], 'popup-by-supsystic'), $last['count']) : '',
    ]));
    $mailbox = CesEmailStatsPpsgen::hasMailbox();
    $sales = CesEmailStatsPpsgen::sales('chain_id', [$id])[$id];
    $url = static function (string $list) use ($id, $stepId): string {
      return self::people($id, $stepId, $list);
    };
    $out['cards'] = array_values(array_filter([
      [
        'title' => $mailbox ? __('Delivered', 'popup-by-supsystic') : __('Sent', 'popup-by-supsystic'),
        'value' => self::num($n['delivered']),
        'url' => $url('sent'),
        'to' => 'sent',
        /* translators: 1: a share, 2: a number of emails */
        'notes' => [['text' => $mailbox ? sprintf(__('%1$s of %2$s sent', 'popup-by-supsystic'), self::pct($n['delivered'], $n['sent']), self::num($n['sent'])) : sprintf(_n('%s email', '%s emails', $n['sent'], 'popup-by-supsystic'), self::num($n['sent']))]],
      ],
      self::openedCard($n, $step, $url, $last && !$last['old'] ? $last['opened'] : null),
      self::clickedCard($n, $step, $url, $last ? $last['clicked'] : null),
      self::salesCard($sales, 'a' . $id . '.0.' . current_time('Y-m-d')),
    ]));
    $links = CesEmailStatsPpsgen::links([$stepId]);
    $out['tips'] = array_slice(array_merge(
      self::off($step, 'open') ? [] : self::quietTip($id, $n, (int) $state['sent_at'], $model),
      self::subjectTip($model->getSubjectTest($id)[0] ?? []),
      self::linksTip($links),
      self::lostTip($id, $stepId, $n, $lost),
      self::unsubTip($id, $stepId, $n)
    ), 0, 3);
    $out += self::early($n['delivered'], $out['tips']);
    $out['ask'] = self::question('n', $id, $out['name'], 0);
    $h = CesEmailStatsPpsgen::hours($stepId);
    /* translators: %s: a number of people */
    $later = static function (int $c): string {
      return $c ? sprintf(__('+ %s later', 'popup-by-supsystic'), self::num($c)) : '';
    };
    $hidden = self::hidden([$step]);
    $out['hours'] = [
      'hidden' => $hidden,
      'open' => $h['open'],
      'click' => $h['click'],
      'sums' => [self::num(array_sum($h['open'])), self::num(array_sum($h['click']))],
      'later' => [$later($h['openLater']), $later($h['clickLater'])],
      'ticks' => [__('sent', 'popup-by-supsystic'), __('12 h', 'popup-by-supsystic'), __('24 h', 'popup-by-supsystic'), __('36 h', 'popup-by-supsystic'), __('48 h', 'popup-by-supsystic')],
      /* translators: "2 – 4 hours after the email" */
      'tip' => __('%1$s – %2$s hours after the email', 'popup-by-supsystic'),
    ];
    $out['note'] = $last && $last['old'] ? self::sinceNote() : '';
    $out['did'] = self::did($links, $step, $mailbox ? CesEmailStatsPpsgen::replies($stepId) : 0, $url);
    $out['lost'] = self::lost($n, $lost, $mailbox, $url);
    $out['path'] = self::path($n, $sales, $hidden);
    $out['helped'] = self::helped($sales['helped']);
    return $out;
  }

  /** The average of the (up to) five newsletters before this one; old = some opens are from before mail apps were told apart */
  private static function lastFive(int $id, int $sentAt): ?array
  {
    global $wpdb;
    $before = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT mod_obj_id, option_value FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'eca' AND option_group = 'newsletter' AND option_name = 'sent_at' AND mod_obj_id <> %d", $id), ARRAY_A) as $r) {
      $at = (int) trim((string) $r['option_value'], '"');
      if ($at > 0 && $at < $sentAt) {
        $before[(int) $r['mod_obj_id']] = $at;
      }
    }
    arsort($before);
    $before = array_slice($before, 0, 5, true);
    $opened = [];
    $clicked = [];
    foreach ($before ? CesEmailStatsPpsgen::chains(array_keys($before)) : [] as $chain => $n) {
      if ($n['delivered'] >= 10) {
        $opened[$chain] = $n['opened'] / $n['delivered'] * 100;
        $clicked[$chain] = $n['clicked'] / $n['delivered'] * 100;
      }
    }
    if (!$opened) {
      return null;
    }
    // sent_at is in the time of the site
    $since = CesEmailEventsPpsgen::since() + (int) round((float) get_option('gmt_offset') * HOUR_IN_SECONDS);
    $count = count($opened);
    return ['count' => $count, 'opened' => array_sum($opened) / $count, 'clicked' => array_sum($clicked) / $count, 'old' => min(array_intersect_key($before, $opened)) < $since];
  }

  // ---- an automation and an email of it -------------------------------------------------------------------------------

  private static function ongoing(array $out, array $chain, array $step, array $steps): array
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $one = $out['kind'] === 's';
    $chainId = (int) $chain['id'];
    $id = (int) $out['id'];
    $by = $one ? 'step_id' : 'chain_id';
    $period = $out['period'];
    $today = current_datetime()->setTime(0, 0);
    $to = $today->format('Y-m-d') . ' 23:59:59';
    $from = $period ? $today->modify('-' . ($period - 1) . ' day')->format('Y-m-d') . ' 00:00:00' : '';
    $numbers = static function (string $from, string $to) use ($one, $id): array {
      return ($one ? CesEmailStatsPpsgen::steps([$id], $from, $to) : CesEmailStatsPpsgen::chains([$id], $from, $to))[$id];
    };
    $entered = static function (string $from, string $to) use ($wpdb, $p, $chainId): int {
      return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}ppsgen_eca_flow WHERE chain_id = %d AND created_at >= %s AND created_at <= %s", $chainId, $from ?: '1970-01-01', $to));
    };
    $n = $numbers($from, '');
    $waiting = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}ppsgen_eca_flow WHERE status = 'active' AND " . ($one ? 'current_step_id' : 'chain_id') . ' = %d', $id));
    $lost = CesEmailStatsPpsgen::notSent($by, [$id], $from);
    if (!$n['sent'] && !$lost && !$waiting && !$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ppsgen_eca_flow_logs WHERE {$by} = %d LIMIT 1", $id))) {
      if (empty($chain['active'])) {
        $text = __('The automation is switched off. Switch it on, and people enter by its rules.', 'popup-by-supsystic');
      } else {
        $text = $one ? __('People get it when they reach this step.', 'popup-by-supsystic') : __('People enter when they match its rules.', 'popup-by-supsystic');
      }
      return $out + ['empty' => ['title' => $one ? __('Nobody has got this email yet', 'popup-by-supsystic') : __('Nobody has entered this automation yet', 'popup-by-supsystic'), 'text' => $text, 'button' => __('Who enters', 'popup-by-supsystic'), 'go' => 'options']];
    }
    // the same length of time before it
    $prev = null;
    if ($period) {
      $prevFrom = $today->modify('-' . (2 * $period - 1) . ' day')->format('Y-m-d') . ' 00:00:00';
      $prevTo = $today->modify("-{$period} day")->format('Y-m-d') . ' 23:59:59';
      $prev = (string) $chain['created_at'] <= $prevFrom ? $numbers($prevFrom, $prevTo) : null;
      $prev = $prev && $prev['delivered'] >= 10 ? $prev + ['entered' => $entered($prevFrom, $prevTo), 'old' => strtotime($prevFrom) < CesEmailEventsPpsgen::since()] : null;
    }
    $out['compared'] = ucfirst(implode(' · ', array_filter([
      /* translators: %s: the name of an automation */
      $one ? sprintf(__('Email in “%s”', 'popup-by-supsystic'), $chain['name']) : '',
      /* translators: %d: a number of days */
      $prev ? sprintf(_n('compared with the day before', 'compared with the %d days before', $period, 'popup-by-supsystic'), $period) : '',
    ])));
    $openBefore = $prev && !$prev['old'] ? $prev['opened'] / $prev['delivered'] * 100 : null;
    $clickBefore = $prev ? $prev['clicked'] / $prev['delivered'] * 100 : null;
    $url = static function (string $list) use ($chainId, $id): string {
      return self::people($chainId, $id, $list);
    };
    if ($one) {
      $out['cards'] = [
        [
          'title' => __('Got it', 'popup-by-supsystic'),
          'value' => self::num($n['delivered']),
          'url' => $url('sent'),
          'to' => 'sent',
          /* translators: %s: a number of people */
          'notes' => $waiting ? [['text' => sprintf(__('%s waiting', 'popup-by-supsystic'), self::num($waiting)), 'url' => $url('wait'), 'to' => 'wait']] : [],
        ],
        self::openedCard($n, $step, $url, $openBefore),
        self::clickedCard($n, $step, $url, $clickBefore),
      ];
    } else {
      $came = $entered($from, $to);
      $tracked = array_filter(self::mails($steps), static function ($s) {
        return !self::off($s, 'link');
      });
      $out['cards'] = [
        ['title' => __('Entered', 'popup-by-supsystic'), 'value' => self::num($came), 'change' => $prev ? CesStatsTabPpsgen::change($came, $prev['entered'], 'percent') : null],
        [
          'title' => __('In it now', 'popup-by-supsystic'),
          'value' => self::num($waiting),
          'url' => $waiting ? admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . $id . '&chain_edit_active_tab=contacts&contacts_filter_status=active') : '',
          'notes' => $waiting ? [['text' => __('waiting for the next email', 'popup-by-supsystic')]] : [],
        ],
        !$tracked ? self::untracked(__('Clicked an email', 'popup-by-supsystic')) : [
          'title' => __('Clicked an email', 'popup-by-supsystic'),
          'value' => $n['delivered'] ? self::num(min(100, $n['clicked'] / $n['delivered'] * 100), 1) . '%' : '—',
          /* translators: 1: how many clicked, 2: how many got an email */
          'notes' => [['text' => sprintf(_n('%1$s of %2$s person', '%1$s of %2$s people', $n['delivered'], 'popup-by-supsystic'), self::num($n['clicked']), self::num($n['delivered']))]],
          'change' => $clickBefore !== null && $n['delivered'] ? CesStatsTabPpsgen::change($n['clicked'] / $n['delivered'] * 100, $clickBefore, 'points') : null,
        ],
      ];
    }
    $sales = CesEmailStatsPpsgen::sales($by, [$id], $from, $to)[$id];
    $out['cards'][] = self::salesCard($sales, $out['kind'] . $id . '.' . ($from ? substr($from, 0, 10) : '0') . '.' . substr($to, 0, 10));
    $out['cards'] = array_values(array_filter($out['cards']));

    $each = CesEmailStatsPpsgen::steps(array_column($steps, 'id'), $from);
    $out['tips'] = $one ? self::stepTips($chainId, $step, $steps, $lost[$id] ?? [], $each) : self::automationTips($chainId, $steps, $each, $lost);
    $out += self::early((int) max(array_merge([0], $one ? [$n['delivered']] : array_column($each, 'delivered'))), $out['tips']);
    $out['ask'] = self::question($out['kind'], $id, $out['name'], $period);
    $since = CesEmailEventsPpsgen::since();
    $out['note'] = $n['opened'] + $n['app'] > 0 && strtotime((string) $chain['created_at']) < $since && (!$period || strtotime($from) < $since) ? self::sinceNote() : '';
    $out['weeks'] = self::weeks($by, $id, $from, $period, $today) + ['hidden' => self::hidden($one ? [$step] : self::mails($steps))];
    if ($one) {
      $mailbox = CesEmailStatsPpsgen::hasMailbox();
      $out['did'] = self::did(CesEmailStatsPpsgen::links([$id], $from), $step, $mailbox ? CesEmailStatsPpsgen::replies($id, $from) : 0, $url);
      $out['lost'] = self::lost($n, $lost[$id] ?? [], $mailbox, $url);
    } else {
      $out['mails'] = self::emailByEmail($chainId, $steps, $from);
      /* translators: %d: a number of days */
      $out['mailsNote'] = $period ? sprintf(_n('people who entered in the last day', 'people who entered in the last %d days', $period, 'popup-by-supsystic'), $period) : __('everyone who entered', 'popup-by-supsystic');
    }
    $out['helped'] = self::helped($sales['helped']);
    return $out;
  }

  /** The steps that send an email */
  private static function mails(array $steps): array
  {
    return array_values(array_filter($steps, static function ($s) {
      return !self::isHook($s);
    }));
  }

  /** Emails sent by day, week (seven days, the last one ends today) or month, and of these how many were opened and clicked (%) */
  private static function weeks(string $by, int $id, string $from, int $period, DateTimeImmutable $today): array
  {
    $days = CesEmailStatsPpsgen::days($by, [$id], $from);
    $first = new DateTimeImmutable($from ? substr($from, 0, 10) : ((string) array_key_first($days) ?: $today->format('Y-m-d')), wp_timezone());
    $unit = in_array($period, [7, 30], true) ? 'day' : ($period === 90 || $first > $today->modify('-120 day') ? 'week' : 'month');
    // a young one still has some width
    $least = $today->modify($unit === 'month' ? '-5 month' : '-5 week');
    $first = $unit !== 'day' && $first > $least ? $least : $first;
    $cols = [];
    $left = (int) $first->diff($today)->days;
    for ($d = $first; $d <= $today; $d = $d->modify('+1 day'), $left--) {
      $k = $unit === 'month' ? $d->format('Y-m') : 'd' . ($unit === 'day' ? $left : intdiv($left, 7));
      $cols[$k] = $cols[$k] ?? ['from' => $d, 'sent' => 0, 'delivered' => 0, 'opened' => 0, 'clicked' => 0];
      $cols[$k]['to'] = $d;
      $n = $days[$d->format('Y-m-d')] ?? [];
      foreach (['sent', 'delivered', 'opened', 'clicked'] as $what) {
        $cols[$k][$what] += $n[$what] ?? 0;
      }
    }
    $day = static function (DateTimeImmutable $d, string $f = 'j M'): string {
      return (string) wp_date($f, $d->getTimestamp());
    };
    $rows = [];
    foreach ($cols as $c) {
      $rows[] = [
        'label' => $day($c['from'], $unit === 'month' ? 'M Y' : 'j M'),
        'tip' => $unit === 'month' ? $day($c['from'], 'F Y') : $day($c['from']) . ($c['from'] < $c['to'] ? ' – ' . $day($c['to']) : ''),
        'sent' => $c['sent'],
        'open' => $c['delivered'] ? round(min(100, $c['opened'] / $c['delivered'] * 100), 1) : null,
        'click' => $c['delivered'] ? round(min(100, $c['clicked'] / $c['delivered'] * 100), 1) : null,
      ];
    }
    return ['unit' => $unit, 'rows' => $rows, 'sum' => self::num(array_sum(array_column($days, 'sent'))), 'range' => $day($first) . ' – ' . $day($today)];
  }

  /**
   * Every email of the automation: who got it, opened, clicked, unsubscribed from it. Before each: where the others are (they
   * wait, were not sent it, left by a rule, unsubscribed), so that the numbers always add up. A period = who entered in it.
   */
  private static function emailByEmail(int $chainId, array $steps, string $from): array
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $ids = array_map('intval', array_column($steps, 'id'));
    if (!$ids) {
      return [];
    }
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers and a prepared date
    $flows = "{$p}ppsgen_eca_flow f WHERE f.chain_id = {$chainId}" . ($from !== '' ? $wpdb->prepare(' AND f.created_at >= %s', $from) : '');
    $who = "x.contact_id IN (SELECT f.contact_id FROM {$flows})";
    $at = [];
    $on = array_values(array_filter($steps, static function ($s) {
      return !empty($s['active']);
    }));
    $first = (int) ($on[0]['id'] ?? $ids[0]);
    $came = 0;
    foreach ((array) $wpdb->get_results("SELECT f.current_step_id AS s, f.status, COUNT(*) AS n FROM {$flows} GROUP BY f.current_step_id, f.status", ARRAY_A) as $r) {
      // step 0: they have just entered, the first email is next
      $s = (int) $r['s'] ?: $first;
      $at[$s][(string) $r['status']] = ($at[$s][(string) $r['status']] ?? 0) + (int) $r['n'];
      $came += (int) $r['n'];
    }
    $queue = [];
    foreach ((array) $wpdb->get_results("SELECT x.step_id, COUNT(DISTINCT x.contact_id) AS n FROM {$p}ppsgen_eca_mail_queue x WHERE x.chain_id = {$chainId} AND {$who} GROUP BY x.step_id", ARRAY_A) as $r) {
      $queue[(int) $r['step_id']] = (int) $r['n'];
    }
    $hooks = [];
    foreach ((array) $wpdb->get_results("SELECT x.step_id, COUNT(DISTINCT x.contact_id) AS n, COUNT(DISTINCT CASE WHEN x.status = 'error' THEN x.contact_id END) AS bad FROM {$p}ppsgen_eca_flow_logs x WHERE x.chain_id = {$chainId} AND x.status IN ('success', 'error') AND x.message LIKE 'Webhook%' AND {$who} GROUP BY x.step_id", ARRAY_A) as $r) {
      $hooks[(int) $r['step_id']] = [(int) $r['n'], (int) $r['bad']];
    }
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $numbers = CesEmailStatsPpsgen::steps($ids, '', '', $who);
    $notSent = CesEmailStatsPpsgen::notSent('step_id', $ids, '', '', $who);
    $rows = [];
    foreach ($steps as $s) {
      $id = (int) $s['id'];
      $hook = self::isHook($s);
      $n = $numbers[$id];
      $got = $hook ? $hooks[$id][0] ?? 0 : $n['sent'];
      if (empty($s['active']) && !$got) {
        continue;
      }
      $wait = ($at[$id]['active'] ?? 0) + ($queue[$id] ?? 0);
      $missed = array_sum($notSent[$id] ?? []);
      $left = $at[$id]['exited'] ?? 0;
      $unsub = $at[$id]['unsubscribed'] ?? 0;
      // an email added or moved after some had passed this place; or people without the one before
      $rest = $came - $wait - $missed - $left - $unsub - $got;
      $gap = [];
      foreach ([
        /* translators: %s: a number of people */
        [$wait, __('%s waiting', 'popup-by-supsystic'), 'wait'],
        [$missed, __('%s not sent', 'popup-by-supsystic'), 'notsent'],
        [$left, __('%s left by a rule', 'popup-by-supsystic'), ''],
        [$unsub, __('%s unsubscribed', 'popup-by-supsystic'), ''],
        [$rest, __('%s passed before this email was here', 'popup-by-supsystic'), ''],
        [-$rest, __('+ %s from before', 'popup-by-supsystic'), ''],
      ] as [$c, $text, $list]) {
        if ($c > 0) {
          $gap[] = ['text' => sprintf($text, self::num($c)), 'url' => $list !== '' ? self::people($chainId, $id, $list) : ''];
        }
      }
      $bad = $hooks[$id][1] ?? 0;
      $share = static function (string $what, string $tracking) use ($n, $s): ?float {
        return self::off($s, $tracking) ? null : ($n['delivered'] ? round(min(100, $n[$what] / $n['delivered'] * 100)) : 0.0);
      };
      $rows[] = [
        'name' => count($rows) + 1 . '. ' . self::stepName($s),
        'when' => empty($s['active']) ? __('switched off', 'popup-by-supsystic') : self::when(self::settings($s)),
        'url' => admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . $chainId . '&ces_step=' . $id . '&ces_people=stats'),
        'got' => self::num($got),
        'gotUrl' => $hook || !$got ? '' : self::people($chainId, $id, 'sent'),
        /* translators: %s: a number */
        'hook' => $hook ? ($bad ? sprintf(_n('Webhook · %s error', 'Webhook · %s errors', $bad, 'popup-by-supsystic'), self::num($bad)) : __('Webhook', 'popup-by-supsystic')) : '',
        'open' => $share('opened', 'open'),
        'click' => $share('clicked', 'link'),
        'left' => self::num($n['unsub']),
        'leftUrl' => $n['unsub'] ? self::people($chainId, $id, 'unsub') : '',
        'gap' => $gap,
      ];
      // who was not sent this one goes on to the next
      $came = $got + $missed;
    }
    return $rows;
  }

  /** A step that sends to an address (webhook): done, errors, the last answers */
  private static function webhook(array $out, array $step, array $chain): array
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $id = (int) $step['id'];
    $from = $out['period'] ? current_datetime()->modify('-' . ($out['period'] - 1) . ' day')->format('Y-m-d 00:00:00') : '1970-01-01';
    $r = (array) $wpdb->get_row($wpdb->prepare("SELECT SUM(status = 'success') AS done, SUM(status = 'error') AS bad FROM {$p}ppsgen_eca_flow_logs WHERE step_id = %d AND message LIKE %s AND run_at >= %s", $id, 'Webhook%', $from), ARRAY_A);
    $waiting = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}ppsgen_eca_flow WHERE current_step_id = %d AND status = 'active'", $id));
    /* translators: %s: the name of an automation */
    $out['compared'] = sprintf(__('Webhook in “%s”', 'popup-by-supsystic'), $chain['name']);
    $out['cards'] = [
      ['title' => __('Done', 'popup-by-supsystic'), 'value' => self::num($r['done'] ?? 0)],
      ['title' => __('Errors', 'popup-by-supsystic'), 'value' => self::num($r['bad'] ?? 0)],
      ['title' => __('Waiting', 'popup-by-supsystic'), 'value' => self::num($waiting), 'url' => $waiting ? self::people((int) $chain['id'], $id, 'wait') : '', 'to' => 'wait'],
    ];
    $out['answers'] = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT run_at, message, contact_id FROM {$p}ppsgen_eca_flow_logs WHERE step_id = %d AND message LIKE %s ORDER BY id DESC LIMIT 10", $id, 'Webhook%'), ARRAY_A) as $l) {
      $out['answers'][] = ['name' => (string) $l['message'], 'sub' => date_i18n('j M, ' . get_option('time_format'), strtotime((string) $l['run_at'])), 'text' => '#' . (int) $l['contact_id'], 'url' => admin_url('admin.php?page=ppsgen&tab=contact_edit&id=' . (int) $l['contact_id'])];
    }
    return $out;
  }

  // ---- what to do next: only with enough people and a real difference -------------------------------------------------

  private static function quietTip(int $id, array $n, int $sentAt, $model): array
  {
    $quiet = $n['quiet'];
    if ($quiet < 20 || $quiet / $n['delivered'] < 0.3 || $sentAt > current_time('timestamp') - 2 * DAY_IN_SECONDS) {
      return [];
    }
    $copy = (int) $model->getOption('quiet_copy', 'newsletter', $id, 'eca');
    $copy = $copy && $model->getChainById($copy) ? $copy : 0;
    return [[
      'icon' => 'mail',
      /* translators: %s: a number of people */
      'title' => sprintf(_n('%s person has not opened it', '%s people have not opened it', $quiet, 'popup-by-supsystic'), self::num($quiet)),
      'text' => $copy ? __('The copy for them is ready: change the subject and send it.', 'popup-by-supsystic') : __('Send it again, only to them, with another subject.', 'popup-by-supsystic'),
      'button' => $copy ? __('Open the copy', 'popup-by-supsystic') : __('Send to them', 'popup-by-supsystic'),
      'go' => $copy ? admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . $copy) : 'quiet',
    ]];
  }

  private static function subjectTip(array $test): array
  {
    $rows = array_values(array_filter((array) ($test['rows'] ?? []), static function ($r) {
      return $r['sent'] >= self::ENOUGH;
    }));
    usort($rows, static function ($a, $b) {
      return $b['opened'] / $b['sent'] <=> $a['opened'] / $a['sent'];
    });
    $worst = end($rows);
    if (count($rows) < 2 || !CesStatsTabPpsgen::differ((int) $rows[0]['opened'], (int) $rows[0]['sent'], (int) $worst['opened'], (int) $worst['sent'])) {
      return [];
    }
    return [[
      'icon' => 'chart',
      /* translators: %s: a subject */
      'title' => sprintf(__('“%s” is opened more often', 'popup-by-supsystic'), $rows[0]['subject']),
      /* translators: 1: "48%", 2: "39%", 3: a subject */
      'text' => sprintf(__('%1$s of people opened it, and %2$s opened “%3$s”. Write the next subjects like it.', 'popup-by-supsystic'), self::pct($rows[0]['opened'], $rows[0]['sent']), self::pct($worst['opened'], $worst['sent']), $worst['subject']),
    ]];
  }

  private static function linksTip(array $links): array
  {
    $all = array_sum($links);
    $rest = $all - (int) reset($links);
    if (count($links) < 2 || $all < 20 || $rest / $all > 0.4) {
      return [];
    }
    return [[
      'icon' => 'chart',
      /* translators: %s: "65%" */
      'title' => sprintf(__('%s of the clicks went to one link', 'popup-by-supsystic'), self::num(100 - $rest / $all * 100) . '%'),
      /* translators: %s: a number of clicks */
      'text' => sprintf(_n('The others got %s click. Put what matters most higher.', 'The others got %s clicks. Put what matters most higher.', $rest, 'popup-by-supsystic'), self::num($rest)),
      'button' => __('Open the email', 'popup-by-supsystic'),
      'go' => 'steps',
    ]];
  }

  /** $email = its name on the screen of an automation */
  private static function lostTip(int $chainId, int $stepId, array $n, array $lost, string $email = ''): array
  {
    $all = array_sum($lost);
    // by the conditions of the email: the owner wanted it so
    if ($all < self::FEW || $all / ($all + $n['sent']) < 0.05 || key($lost) === 'rules') {
      return [];
    }
    return [[
      'icon' => 'mail',
      'title' => $email === ''
        /* translators: %s: a number of people */
        ? sprintf(_n('%s person was not sent this email', '%s people were not sent this email', $all, 'popup-by-supsystic'), self::num($all))
        /* translators: 1: a number of people, 2: the name of an email */
        : sprintf(_n('%1$s person was not sent “%2$s”', '%1$s people were not sent “%2$s”', $all, 'popup-by-supsystic'), self::num($all), $email),
      'text' => self::reasons($lost),
      'button' => __('See the people', 'popup-by-supsystic'),
      'go' => self::people($chainId, $stepId, 'notsent'),
      'to' => $email === '' ? 'notsent' : '',
    ]];
  }

  private static function unsubTip(int $chainId, int $stepId, array $n, string $email = ''): array
  {
    if ($n['unsub'] < self::FEW || $n['unsub'] / max(1, $n['delivered']) < 0.02) {
      return [];
    }
    $share = self::pct($n['unsub'], $n['delivered']);
    return [[
      'icon' => 'clock',
      /* translators: %s: a share, "3.1%" */
      'title' => $email === '' ? sprintf(__('%s unsubscribed: that is a lot', 'popup-by-supsystic'), $share) : sprintf(__('%1$s unsubscribed from “%2$s”: that is a lot', 'popup-by-supsystic'), $share, $email),
      'text' => __('Write less often, or only to people who asked for this topic.', 'popup-by-supsystic'),
      'button' => __('See the people', 'popup-by-supsystic'),
      'go' => self::people($chainId, $stepId, 'unsub'),
      'to' => $email === '' ? 'unsub' : '',
    ]];
  }

  private static function automationTips(int $chainId, array $steps, array $each, array $lost): array
  {
    $tips = [];
    $mails = array_filter(self::mails($steps), static function ($s) use ($each) {
      return !empty($s['active']) && !self::off($s, 'link') && $each[(int) $s['id']]['delivered'] >= self::ENOUGH;
    });
    usort($mails, static function ($a, $b) use ($each) {
      [$x, $y] = [$each[(int) $a['id']], $each[(int) $b['id']]];
      return $x['clicked'] / $x['delivered'] <=> $y['clicked'] / $y['delivered'];
    });
    if (count($mails) > 1) {
      $worst = $mails[0];
      $best = end($mails);
      [$w, $b] = [$each[(int) $worst['id']], $each[(int) $best['id']]];
      if (CesStatsTabPpsgen::differ($w['clicked'], $w['delivered'], $b['clicked'], $b['delivered'])) {
        $tips[] = [
          'icon' => 'chart',
          /* translators: 1: an email, 2: "9%" */
          'title' => sprintf(__('“%1$s” is the weakest: %2$s click', 'popup-by-supsystic'), self::stepName($worst), self::pct($w['clicked'], $w['delivered'])),
          'text' => sprintf(__('“%1$s” gets %2$s. Try another offer or a shorter text.', 'popup-by-supsystic'), self::stepName($best), self::pct($b['clicked'], $b['delivered'])),
          'button' => __('Open the email', 'popup-by-supsystic'),
          'go' => admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . $chainId . '&ces_step=' . (int) $worst['id'] . '&ces_people=mail'),
        ];
      }
    }
    foreach (self::mails($steps) as $s) {
      $id = (int) $s['id'];
      $tips = array_merge($tips, self::lostTip($chainId, $id, $each[$id], $lost[$id] ?? [], self::stepName($s)), self::unsubTip($chainId, $id, $each[$id], self::stepName($s)));
    }
    return array_slice($tips, 0, 3);
  }

  private static function stepTips(int $chainId, array $step, array $steps, array $lost, array $each): array
  {
    $id = (int) $step['id'];
    $n = $each[$id];
    $first = self::mails($steps)[0];
    $b = $each[(int) $first['id']];
    $tips = [];
    $less = static function (string $what, string $tracking) use ($n, $b, $step, $first): bool {
      return (int) $first['id'] !== (int) $step['id'] && min($n['delivered'], $b['delivered']) >= self::ENOUGH && !self::off($step, $tracking) && !self::off($first, $tracking)
        && $n[$what] / $n['delivered'] < $b[$what] / $b['delivered'] && CesStatsTabPpsgen::differ($n[$what], $n['delivered'], $b[$what], $b['delivered']);
    };
    if ($less('opened', 'open')) {
      /* translators: 1: an email, 2: "48%", 3: "63%" */
      $tips[] = ['icon' => 'mail', 'title' => sprintf(__('Opened less than “%1$s”: %2$s and %3$s', 'popup-by-supsystic'), self::stepName($first), self::pct($n['opened'], $n['delivered']), self::pct($b['opened'], $b['delivered'])), 'text' => __('The subject decides it. Try another one.', 'popup-by-supsystic'), 'button' => __('Change the subject', 'popup-by-supsystic'), 'go' => 'stepOptions'];
    } elseif ($less('clicked', 'link')) {
      $tips[] = ['icon' => 'chart', 'title' => sprintf(__('Clicked less than “%1$s”: %2$s and %3$s', 'popup-by-supsystic'), self::stepName($first), self::pct($n['clicked'], $n['delivered']), self::pct($b['clicked'], $b['delivered'])), 'text' => __('Try another offer or a shorter text.', 'popup-by-supsystic'), 'button' => __('Open the email', 'popup-by-supsystic'), 'go' => 'stepFields'];
    }
    return array_slice(array_merge($tips, self::lostTip($chainId, $id, $n, $lost), self::unsubTip($chainId, $id, $n)), 0, 3);
  }

  private static function early(int $delivered, array $tips): array
  {
    $need = self::ENOUGH - $delivered;
    /* translators: %s: a number of people */
    return $tips || $need <= 0 ? [] : ['early' => sprintf(_n('Too early for advice: %s more person must get it.', 'Too early for advice: %s more people must get it.', $need, 'popup-by-supsystic'), self::num($need))];
  }

  // ---- the blocks they share ------------------------------------------------------------------------------------------

  private static function untracked(string $title): array
  {
    return ['title' => $title, 'value' => __('Not tracked', 'popup-by-supsystic'), 'notes' => [['text' => __('Switched off in the options of the email', 'popup-by-supsystic')]]];
  }

  private static function openedCard(array $n, array $step, callable $url, ?float $before): array
  {
    if (self::off($step, 'open')) {
      return self::untracked(__('Opened', 'popup-by-supsystic'));
    }
    $card = self::shareCard(__('Opened', 'popup-by-supsystic'), $n, 'opened', $url, 'open', $before);
    if ($n['app']) {
      /* translators: %s: a number of people */
      $card['notes'][] = ['text' => sprintf(__('+%s by a mail app', 'popup-by-supsystic'), self::num($n['app'])), 'url' => $url('app'), 'to' => 'app', 'title' => __('Apps like Apple Mail open every email by themselves, read or not.', 'popup-by-supsystic')];
    }
    return $card;
  }

  private static function clickedCard(array $n, array $step, callable $url, ?float $before): array
  {
    return self::off($step, 'link') ? self::untracked(__('Clicked', 'popup-by-supsystic')) : self::shareCard(__('Clicked', 'popup-by-supsystic'), $n, 'clicked', $url, 'click', $before);
  }

  private static function shareCard(string $title, array $n, string $what, callable $url, string $list, ?float $before): array
  {
    $share = $n['delivered'] ? min(100, $n[$what] / $n['delivered'] * 100) : 0;
    return [
      'title' => $title,
      'value' => $n['delivered'] ? self::num($share, 1) . '%' : '—',
      /* translators: %s: a number of people */
      'notes' => [['text' => sprintf(_n('%s person', '%s people', $n[$what], 'popup-by-supsystic'), self::num($n[$what])), 'url' => $n[$what] ? $url($list) : '', 'to' => $list]],
      'change' => $before !== null && $n['delivered'] ? CesStatsTabPpsgen::change($share, $before, 'points') : null,
    ];
  }

  /** Orders after a click; a shop whose orders are not recorded yet gets the switch; no shop = no card */
  private static function salesCard(array $sales, string $src): ?array
  {
    require_once PPSGEN_PLUGIN_DIR . 'modules/eca/revenue.php';
    $title = __('Sales after a click', 'popup-by-supsystic');
    if (!$sales['orders'] && !CesRevenuePpsgen::hasAny()) {
      if (!class_exists('WooCommerce')) {
        return null;
      }
      if (!CesSalesPpsgen::on() && !CesCommercePpsgen::recordsOrders()) {
        return ['title' => $title, 'switch' => 'on', 'off' => true];
      }
    }
    $value = [];
    if (!$sales['values']) {
      global $wpdb;
      $sales['values'] = [(string) $wpdb->get_var("SELECT currency FROM {$wpdb->prefix}ppsgen_eca_conversions WHERE currency <> '' ORDER BY id DESC LIMIT 1") => 0];
    }
    foreach ($sales['values'] as $currency => $sum) {
      $value[] = CesRevenuePpsgen::money((float) $sum, (string) $currency);
    }
    return [
      'title' => $title,
      'switch' => CesSalesPpsgen::offSwitch(),
      'value' => implode(' + ', $value),
      /* translators: %s: a number of orders */
      'notes' => [['text' => sprintf(_n('%s order', '%s orders', $sales['orders'], 'popup-by-supsystic'), self::num($sales['orders'])), 'url' => $sales['orders'] ? admin_url('admin.php?page=ppsgen&tab=eca_conversions&ces_src=' . $src) : '']],
    ];
  }

  /** Links by their text and address, the most clicked first, and the answers */
  private static function did(array $links, array $step, int $replies, callable $url): array
  {
    $names = self::linkNames((string) ($step['html'] ?? ''));
    $home = CesEmailStatsPpsgen::address(home_url('/'));
    $out = [];
    foreach ($links as $address => $n) {
      [$kind, $text] = $names[$address] ?? ['', ''];
      $shown = $address === $home ? __('Home page', 'popup-by-supsystic') : (string) $address;
      $out[] = ['name' => $text !== '' ? $text : $shown, 'sub' => ($kind !== '' ? $kind . ' · ' : '') . $shown, 'n' => $n, 'text' => self::num($n)];
    }
    if ($replies) {
      $out[] = ['name' => __('Replied', 'popup-by-supsystic'), 'sub' => __('By email', 'popup-by-supsystic'), 'n' => $replies, 'text' => self::num($replies), 'url' => $url('reply'), 'to' => 'reply'];
      usort($out, static function ($a, $b) {
        return $b['n'] <=> $a['n'];
      });
    }
    return $out;
  }

  /** [address => [Button / Picture / Link, text]] of the links in the email */
  private static function linkNames(string $html): array
  {
    if (trim($html) === '' || !class_exists('DOMDocument')) {
      return [];
    }
    $doc = new DOMDocument();
    $errors = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
    libxml_clear_errors();
    libxml_use_internal_errors($errors);
    $out = [];
    foreach ($doc->getElementsByTagName('a') as $a) {
      $address = CesEmailStatsPpsgen::address($a->getAttribute('href'));
      if (isset($out[$address])) {
        continue;
      }
      $text = trim((string) preg_replace('/\s+/u', ' ', $a->textContent));
      $img = $a->getElementsByTagName('img')->item(0);
      if ($text === '' && $img) {
        $out[$address] = [__('Picture', 'popup-by-supsystic'), trim($img->getAttribute('alt'))];
      } else {
        $out[$address] = [strpos($a->getAttribute('style'), 'background') !== false ? __('Button', 'popup-by-supsystic') : __('Link', 'popup-by-supsystic'), mb_substr($text, 0, 80)];
      }
    }
    return $out;
  }

  /** "21 bounced before · 9 no email" */
  private static function reasons(array $lost): string
  {
    $parts = [];
    foreach ($lost as $why => $n) {
      $parts[] = self::num($n) . ' ' . CesEmailStatsPpsgen::reasonText((string) $why);
    }
    return implode(' · ', $parts);
  }

  private static function lost(array $n, array $lost, bool $mailbox, callable $url): array
  {
    $rows = [];
    foreach ([
      [(int) array_sum($lost), __('Not sent', 'popup-by-supsystic'), self::reasons($lost), 'notsent'],
      [$mailbox ? $n['bounced'] : 0, __('Bounced', 'popup-by-supsystic'), __('The address does not work', 'popup-by-supsystic'), 'bounce'],
      /* translators: %s: a share, "0.4%" */
      [$n['unsub'], __('Unsubscribed', 'popup-by-supsystic'), sprintf(__('%s of those who got it', 'popup-by-supsystic'), self::pct($n['unsub'], $n['delivered'])), 'unsub'],
      [$n['robot'], __('Opened by a security scanner, not by a person', 'popup-by-supsystic'), __('Not counted as opened', 'popup-by-supsystic'), 'robot'],
    ] as [$c, $name, $sub, $list]) {
      if ($c > 0) {
        $rows[] = ['name' => $name, 'sub' => $sub, 'text' => self::num($c), 'url' => $url($list), 'to' => $list];
      }
    }
    return $rows;
  }

  private static function path(array $n, array $sales, array $hidden): array
  {
    require_once PPSGEN_PLUGIN_DIR . 'modules/eca/revenue.php';
    $steps = [[$n['delivered'], __('got it', 'popup-by-supsystic'), '']];
    if (!$hidden['open']) {
      $steps[] = [$n['opened'], __('opened', 'popup-by-supsystic'), self::pct($n['opened'], $n['delivered'])];
    }
    if (!$hidden['click']) {
      $steps[] = [$n['clicked'], __('clicked', 'popup-by-supsystic'), self::pct($n['clicked'], $n['delivered'])];
    }
    if ($sales['orders'] || CesRevenuePpsgen::hasAny()) {
      /* translators: %s: "15%" */
      $steps[] = [$sales['buyers'], __('bought', 'popup-by-supsystic'), $n['clicked'] && $sales['buyers'] <= $n['clicked'] ? sprintf(__('%s of those who clicked', 'popup-by-supsystic'), self::num($sales['buyers'] / $n['clicked'] * 100) . '%') : ''];
    }
    return array_map(static function ($s) {
      return ['n' => self::num($s[0]), 'text' => $s[1], 'sub' => $s[2]];
    }, $steps);
  }

  private static function helped(int $orders): string
  {
    /* translators: %s: a number of orders */
    return $orders ? sprintf(_n('%s more order came without a click. The email may have helped; it is not in the sales above.', '%s more orders came without a click. The email may have helped; they are not in the sales above.', $orders, 'popup-by-supsystic'), self::num($orders)) : '';
  }

  /** Why the share of opens got lower on that day */
  private static function sinceNote(): string
  {
    /* translators: %s: a date */
    return sprintf(__('Since %s emails opened by a mail app, not by a person, are counted apart: the share of opens is lower and more exact.', 'popup-by-supsystic'), wp_date((string) get_option('date_format'), CesEmailEventsPpsgen::since()));
  }

  private static function question(string $kind, int $id, string $name, int $period): string
  {
    if ($kind === 'n') {
      /* translators: 1: a name, 2: its number */
      return sprintf(__('Look at the statistics of my newsletter “%1$s” (number %2$d): opens, clicks, links, who left. What should I improve in the next one, and why?', 'popup-by-supsystic'), $name, $id);
    }
    /* translators: %d: a number of days */
    $when = $period ? sprintf(__('the last %d days', 'popup-by-supsystic'), $period) : __('all time', 'popup-by-supsystic');
    /* translators: 1: a name, 2: its number, 3: "the last 30 days" */
    $text = $kind === 's' ? __('Look at the statistics of my email “%1$s” (step number %2$d of an automation) for %3$s: opens, clicks, links. What should I improve first, and why?', 'popup-by-supsystic') : __('Look at the statistics of my automation “%1$s” (number %2$d) for %3$s, email by email. What should I improve first, and why?', 'popup-by-supsystic');
    return sprintf($text, $name, $id, $when);
  }

  // ---- when a step goes out -------------------------------------------------------------------------------------------

  /** [unit => [one, many]] */
  public static function units(): array
  {
    return ['minutes' => [__('%d min', 'popup-by-supsystic'), __('%d min', 'popup-by-supsystic')], 'hours' => [__('%d hour', 'popup-by-supsystic'), __('%d hours', 'popup-by-supsystic')], 'days' => [__('%d day', 'popup-by-supsystic'), __('%d days', 'popup-by-supsystic')]];
  }

  /** "right away", "after 2 days", "on day 5 of the month" */
  public static function when(array $st): string
  {
    $units = self::units();
    // same defaults as EcaModel::normalizeStepScheduleOptions (a step never saved waits 1 day)
    $n = max(0, (int) ($st['delay_time'] ?? 1));
    $u = (string) ($st['delay_unit'] ?? 'days');
    if ($u === 'specific_day_of_month') {
      return sprintf(__('on day %d of the month', 'popup-by-supsystic'), min(31, max(1, (int) ($st['delay_day_of_month'] ?? 1))));
    }
    if ($u === 'specific_date') {
      $d = strtotime((string) ($st['delay_specific_date'] ?? ''));
      return $d ? sprintf(__('on %s', 'popup-by-supsystic'), date_i18n(get_option('date_format'), $d)) : __('on a set date', 'popup-by-supsystic');
    }
    if ($u === 'date_field') {
      // CES 2.3.0: "1 day before Preferred date", "on Birthday, every year"
      $fu = isset($units[$st['delay_field_unit'] ?? '']) ? $st['delay_field_unit'] : 'days';
      $amt = max(0, (int) ($st['delay_field_amount'] ?? 1));
      $field = ucfirst(str_replace(['form_', '_'], ['', ' '], (string) ($st['delay_field'] ?? '')));
      $text = $amt <= 0
        ? sprintf(__('on %s', 'popup-by-supsystic'), $field)
        : sprintf(($st['delay_field_dir'] ?? 'before') === 'after' ? __('%1$s after %2$s', 'popup-by-supsystic') : __('%1$s before %2$s', 'popup-by-supsystic'), sprintf($amt === 1 ? $units[$fu][0] : $units[$fu][1], $amt), $field);
      return !empty($st['delay_field_yearly']) && (string) $st['delay_field_yearly'] === '1' ? sprintf(__('%s, every year', 'popup-by-supsystic'), $text) : $text;
    }
    if (!isset($units[$u])) {
      $u = 'days';
    }
    return $n <= 0 ? __('right away', 'popup-by-supsystic') : sprintf(__('after %s', 'popup-by-supsystic'), sprintf($n === 1 ? $units[$u][0] : $units[$u][1], $n));
  }

  // ---- "Send to them" -------------------------------------------------------------------------------------------------

  /** A draft copy of a sent newsletter for those who did not open it: never the unsubscribed or bounced. Returns its id */
  public static function copyForQuiet(int $id): int
  {
    global $wpdb;
    $model = self::model();
    $step = self::stepsOf($id)[0] ?? null;
    if (!$step || !$model->isNewsletter($id) || !(int) $model->getOption('sent_at', 'newsletter', $id, 'eca')) {
      return 0;
    }
    $was = (int) $model->getOption('quiet_copy', 'newsletter', $id, 'eca');
    if ($was && $model->getChainById($was)) {
      return $was;
    }
    $ids = array_map('intval', (array) $wpdb->get_col('SELECT x.contact_id FROM (' . CesEmailStatsPpsgen::peopleSql('step_id', [(int) $step['id']]) . ") x WHERE x.opened_at IS NULL AND x.app = 0 AND x.bounced = 0 AND x.unsub = 0 AND NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}ppsgen_eca_flow u WHERE u.contact_id = x.contact_id AND u.status = 'unsubscribed')")); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built of integers
    require_once PPSGEN_PLUGIN_DIR . 'modules/contact/bounce.php';
    $ids = array_diff($ids, CesBouncePpsgen::ids($ids));
    $copy = $ids ? (int) $model->duplicateChain($id) : 0;
    if (!$copy) {
      return 0;
    }
    $name = (string) ($model->getChainById($id)['name'] ?? '');
    $contacts = FramePpsgen::getInstance()->getModule('contact')->getModel();
    /* translators: %s: the name of a newsletter */
    $list = $contacts->createManualList(sprintf(__('Did not open “%s”', 'popup-by-supsystic'), $name));
    $contacts->addContactsToManualList((string) $list['id'], $ids);
    /* translators: %s: the name of a newsletter */
    $wpdb->update("{$wpdb->prefix}ppsgen_eca_chains", ['name' => sprintf(__('%s: again to those who did not open', 'popup-by-supsystic'), $name), 'active' => 0], ['id' => $copy]);
    $model->setNewsletterList($copy, (string) $list['id']);
    // who opens the first one before the copy goes out does not get it
    $model->updateOption('not_opened_of', 'newsletter', $id, $copy, 'eca', 'json');
    $model->updateOption('quiet_copy', 'newsletter', $copy, $id, 'eca', 'json');
    return $copy;
  }

  // ---- the CSV file ---------------------------------------------------------------------------------------------------

  public static function csv(string $kind, int $id, int $period): string
  {
    $d = self::data($kind, $id, $period);
    $t = self::strings();
    $rows = [[$d['name'] ?? '']];
    foreach ($d['cards'] ?? [] as $c) {
      if (empty($c['off'])) {
        $rows[] = array_merge([$c['title'], $c['value']], array_column($c['notes'] ?? [], 'text'));
      }
    }
    if (!empty($d['mails'])) {
      array_push($rows, [], [$t['mail'], $t['got'], $t['opened'] . ', %', $t['clicked'] . ', %', $t['left']]);
      foreach ($d['mails'] as $m) {
        $rows[] = [$m['name'], $m['got'], $m['hook'] !== '' ? $m['hook'] : $m['open'], $m['hook'] !== '' ? '' : $m['click'], $m['left']];
      }
    }
    if (!empty($d['weeks'])) {
      array_push($rows, [], ['', $t['sent'], $t['opened'] . ', %', $t['clicked'] . ', %']);
      foreach ($d['weeks']['rows'] as $w) {
        $rows[] = [$w['tip'], $w['sent'], $w['open'], $w['click']];
      }
    }
    if (!empty($d['hours'])) {
      array_push($rows, [], [$t['hours'], $t['opened'], $t['clicked']]);
      foreach ($d['hours']['open'] as $i => $n) {
        $rows[] = [sprintf($d['hours']['tip'], 2 * $i, 2 * $i + 2), $n, $d['hours']['click'][$i]];
      }
    }
    foreach (['did', 'lost', 'answers'] as $block) {
      if (!empty($d[$block])) {
        array_push($rows, [], [$t[$block]]);
        foreach ($d[$block] as $r) {
          $rows[] = [$r['name'], $r['sub'], $r['text']];
        }
      }
    }
    return CesStatsTabPpsgen::csvText($rows);
  }
}
