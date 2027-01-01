<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0: one PRO offer for the whole plugin — the prices (read from the pricing configs, never typed in), the
 * landing page of each tool with UTM and #pricing, the buy links, and what each PRO feature does. The PRO window
 * (ppsgen.backend.prooffer.js), the Home PRO banner and the Free vs PRO page all read it from here.
 */
class CesProOfferPpsgen
{
  const LANDINGS = [
    'popups' => '/plugins/wordpress-popup-plugin/',
    'forms' => '/plugins/contact-form-plugin/',
    'emails' => '/plugins/wordpress-email-newsletters-campaigns-automations-plugin/',
    'contacts' => '/plugins/wordpress-crm-plugin/',
    'general' => '/plugins/customer-engagement-system/',
  ];

  // Tier "1" (one site) of CES PRO and of the Bundle, as configs/ces.json and configs/bundle.json have them
  public static function prices(): array
  {
    static $prices = null;
    if ($prices !== null) {
      return $prices;
    }
    $dir = PPSGEN_PLUGIN_DIR . 'public/assets/pricing-component/configs/';
    $read = static function (string $file): array {
      $data = json_decode((string) @file_get_contents($file), true);
      return is_array($data) ? $data : [];
    };
    $ces = $read($dir . 'ces.json');
    $bundle = $read($dir . 'bundle.json');
    $tier = static function (array $cfg): array {
      $t = $cfg['tiers']['1'] ?? [];
      return [
        'year' => (int) ($t['year']['price'] ?? 0),
        'year_pid' => (int) ($t['year']['pid'] ?? 0),
        'renew' => (int) ($t['year']['renew'] ?? 0),
        'life' => (int) ($t['life']['price'] ?? 0),
        'life_pid' => (int) ($t['life']['pid'] ?? 0),
        'life_updates' => (int) ($t['life']['updates'] ?? 0),
        'updates_months' => (int) ($t['life']['updates_months'] ?? 0),
      ];
    };
    $prices = [
      'currency' => (string) ($ces['currency'] ?? '$'),
      'ces' => $tier($ces),
      'bundle' => $tier($bundle),
      'bundle_count' => count((array) ($bundle['chips'] ?? [])),
    ];
    return $prices;
  }

  public static function money(int $amount): string
  {
    return self::prices()['currency'] . number_format_i18n($amount);
  }

  // "2 years" from updates_months (24), or "N months"
  public static function updatesPeriod(int $months): string
  {
    if ($months > 0 && $months % 12 === 0) {
      return sprintf(_n('%d year', '%d years', $months / 12, 'popup-by-supsystic'), $months / 12);
    }
    return sprintf(_n('%d month', '%d months', $months, 'popup-by-supsystic'), $months);
  }

  protected static function utm(string $url, string $screen, string $feature): string
  {
    return add_query_arg([
      'utm_source' => 'ces_plugin',
      'utm_medium' => sanitize_key($screen) ?: 'plugin',
      'utm_campaign' => sanitize_key($feature) ?: 'pro',
    ], $url);
  }

  // The landing page of the tool, at its prices (#pricing)
  public static function landingUrl(string $tool, string $screen, string $feature): string
  {
    $path = self::LANDINGS[$tool] ?? self::LANDINGS['general'];
    return self::utm('https://supsystic.com' . $path, $screen, $feature) . '#pricing';
  }

  // Straight to the cart (the pricing component's buy link) with the same UTM
  public static function buyUrl(int $pid, string $screen, string $feature): string
  {
    if (!function_exists('sup_pr_buy_url')) {
      require_once PPSGEN_PLUGIN_DIR . 'public/assets/pricing-component/sup-pricing.php';
    }
    return self::utm(sup_pr_buy_url($pid), $screen, $feature);
  }

  public static function compareUrl(): string
  {
    return admin_url('admin.php?page=ppsgen&tab=settings_pro');
  }

  // Is PRO working on this site (a licence that is active or in its grace period)?
  public static function hasPro(): bool
  {
    return function_exists('ppsgen_is_pro_license_active') && ppsgen_is_pro_license_active();
  }

  // "Also in PRO": the PRO things of each tool, each with the features it stands for. The window shows the first
  // three that are not the feature it was opened for (t = text, f = feature keys)
  public static function moreByTool(): array
  {
    $item = static function (string $text, array $features): array {
      return ['t' => $text, 'f' => $features];
    };
    return [
      'popups' => [
        $item(__('Popup chains: the next popup for people who closed or sent the last one', 'popup-by-supsystic'), ['display_conditions']),
        $item(__('A/B tests pick the winning popup for you', 'popup-by-supsystic'), ['ab_test']),
        $item(__('300+ PRO templates, countdowns and multi-step popups', 'popup-by-supsystic'), ['templates', 'countdown']),
        $item(__('Open a popup the moment something goes in the cart', 'popup-by-supsystic'), ['added_to_cart']),
        $item(__('Close a popup by itself after a form is sent or a few seconds', 'popup-by-supsystic'), ['close_after']),
        $item(__('Quizzes that tag people by their result', 'popup-by-supsystic'), ['quizzes']),
        $item(__('Show popups by purchase history and product pages', 'popup-by-supsystic'), ['shop_targeting']),
      ],
      'forms' => [
        $item(__('File uploads, maps, WooCommerce and taxonomy fields', 'popup-by-supsystic'), ['fields']),
        $item(__('Forms inside your posts by themselves, no shortcode', 'popup-by-supsystic'), ['auto_insert']),
        $item(__('Send form emails with Gmail, Microsoft 365 and other email services', 'popup-by-supsystic'), ['providers']),
        $item(__('Every PRO form template', 'popup-by-supsystic'), ['templates']),
        $item(__('A unique WooCommerce coupon for every signup', 'popup-by-supsystic'), ['unique_coupons']),
        $item(__('Keep partly filled forms and follow up', 'popup-by-supsystic'), ['partial_entries']),
        $item(__('Lock the rest of a post until the form is sent', 'popup-by-supsystic'), ['content_locker']),
      ],
      'emails' => [
        $item(__('Run every automation at once, with field conditions and exit rules', 'popup-by-supsystic'), ['automations', 'automation_rules']),
        $item(__('The winning subject line, picked for you', 'popup-by-supsystic'), ['subject_winner']),
        $item(__('Send with Gmail, Microsoft 365, SendGrid, Mailgun, Amazon SES and more', 'popup-by-supsystic'), ['providers']),
        $item(__('Tag the people who open or click an email', 'popup-by-supsystic'), ['automation_rules']),
        $item(__('Abandoned cart emails with a restore link', 'popup-by-supsystic'), ['abandoned_cart']),
        $item(__('Back-in-stock and price-drop alerts', 'popup-by-supsystic'), ['product_alerts']),
        $item(__('Start on a first order, a product bought or no order for N days', 'popup-by-supsystic'), ['purchase_triggers']),
        $item(__('Webhook steps to Zapier, Make or your own app', 'popup-by-supsystic'), ['webhooks']),
      ],
      'contacts' => [
        $item(__('Email every contact: no 500-contact limit', 'popup-by-supsystic'), ['contacts_limit']),
        $item(__('Import lists of any size', 'popup-by-supsystic'), ['import']),
        $item(__('Start automations by contact fields and verified email', 'popup-by-supsystic'), ['automation_rules']),
        $item(__('Run every automation at once', 'popup-by-supsystic'), ['automations']),
      ],
      'general' => [
        $item(__('300+ PRO templates for popups, forms and emails', 'popup-by-supsystic'), ['templates']),
        $item(__('Every automation at once, and no 500-contact limit', 'popup-by-supsystic'), ['automations', 'contacts_limit']),
        $item(__('A/B tests, popup chains and premium email providers', 'popup-by-supsystic'), ['ab_test', 'display_conditions', 'providers']),
        $item(__('Forms inside your posts and popups on "added to cart"', 'popup-by-supsystic'), ['auto_insert', 'added_to_cart']),
      ],
    ];
  }

  // What each PRO feature does: the tool (landing page) it belongs to, a title, one line, a dashicon for the picture
  public static function features(): array
  {
    return [
      'general' => ['tool' => 'general', 'icon' => 'superhero-alt', 'title' => __('Get the whole CES with PRO', 'popup-by-supsystic'), 'text' => __('Popups, forms, CRM, emails and automations with every PRO tool, for one yearly price.', 'popup-by-supsystic')],
      'ab_test' => ['tool' => 'popups', 'icon' => 'chart-bar', 'title' => __('A/B test your popups', 'popup-by-supsystic'), 'text' => __('Show two versions to your visitors and let CES keep the one that brings more sign-ups.', 'popup-by-supsystic')],
      'close_after' => ['tool' => 'popups', 'icon' => 'clock', 'title' => __('Close it your way', 'popup-by-supsystic'), 'text' => __('Close the popup by itself after a form is sent or after a few seconds.', 'popup-by-supsystic')],
      'countdown' => ['tool' => 'popups', 'icon' => 'backup', 'title' => __('Countdown timers', 'popup-by-supsystic'), 'text' => __('A live countdown to the end of your offer in your popups.', 'popup-by-supsystic')],
      'added_to_cart' => ['tool' => 'popups', 'icon' => 'cart', 'title' => __('Open a popup when something goes in the cart', 'popup-by-supsystic'), 'text' => __('The moment a shopper adds a product (classic, AJAX or block cart): offer a bundle, free shipping or a matching product.', 'popup-by-supsystic')],
      'visitor_time' => ['tool' => 'popups', 'icon' => 'clock', 'title' => __('Schedule in your visitor\'s time', 'popup-by-supsystic'), 'text' => __('Show lunch offers at noon and evening deals at 7 pm wherever your visitors live.', 'popup-by-supsystic')],
      'auto_insert' => ['tool' => 'forms', 'icon' => 'editor-insertmore', 'title' => __('Forms inside your posts, by themselves', 'popup-by-supsystic'), 'text' => __('Put a form after paragraph 2 or at the end of every post, with no shortcode to paste.', 'popup-by-supsystic')],
      'custom_code' => ['tool' => 'general', 'icon' => 'editor-code', 'title' => __('Your own JavaScript', 'popup-by-supsystic'), 'text' => __('Add your own code to each popup and form: tracking, custom effects, connections to other tools.', 'popup-by-supsystic')],
      'files' => ['tool' => 'forms', 'icon' => 'media-default', 'title' => __('File uploads and a files manager', 'popup-by-supsystic'), 'text' => __('Let people send files with your forms and keep them in one place, with safe downloads.', 'popup-by-supsystic')],
      'integrations' => ['tool' => 'general', 'icon' => 'networking', 'title' => __('More services for your Classic popups', 'popup-by-supsystic'), 'text' => __('Popups moved from Classic Popup can send their subscribers to ActiveCampaign, GetResponse, Kit and 15+ more services.', 'popup-by-supsystic')],
      'abandoned_cart' => ['tool' => 'emails', 'icon' => 'cart', 'title' => __('Recover abandoned carts', 'popup-by-supsystic'), 'text' => __('Shoppers who leave without paying get your emails with their cart, a link that refills it and a coupon if you like. An order stops them (works with WooCommerce).', 'popup-by-supsystic')],
      'quizzes' => ['tool' => 'popups', 'icon' => 'forms', 'title' => __('Quizzes', 'popup-by-supsystic'), 'text' => __('Points per answer, answers that choose the next step, and results by score that show a message, open a page and tag the contact.', 'popup-by-supsystic')],
      'product_alerts' => ['tool' => 'emails', 'icon' => 'bell', 'title' => __('Back in stock and price drop alerts', 'popup-by-supsystic'), 'text' => __('Write to people the moment the product they asked about is back in stock or cheaper (works with WooCommerce).', 'popup-by-supsystic')],
      'partial_entries' => ['tool' => 'forms', 'icon' => 'edit-page', 'title' => __('Partial form entries', 'popup-by-supsystic'), 'text' => __('Keep what visitors typed even when they never press Send, and follow up by email with the contacts they started.', 'popup-by-supsystic')],
      'content_locker' => ['tool' => 'forms', 'icon' => 'lock', 'title' => __('Content locker', 'popup-by-supsystic'), 'text' => __('Lock the rest of a post until the visitor sends your form: more signups from your best articles.', 'popup-by-supsystic')],
      'shop_targeting' => ['tool' => 'popups', 'icon' => 'cart', 'title' => __('Shop targeting', 'popup-by-supsystic'), 'text' => __('Show popups by purchase history (bought, never bought, total spent, orders), cart categories and product pages on sale or out of stock (works with WooCommerce).', 'popup-by-supsystic')],
      'purchase_triggers' => ['tool' => 'emails', 'icon' => 'cart', 'title' => __('Purchase triggers', 'popup-by-supsystic'), 'text' => __('Start automations on a first order, a product or category bought, a big order, a refund or no order for N days (works with WooCommerce).', 'popup-by-supsystic')],
      'unique_coupons' => ['tool' => 'forms', 'icon' => 'tickets-alt', 'title' => __('Unique coupons', 'popup-by-supsystic'), 'text' => __('Every signup gets its own one-use WooCommerce coupon, shown in the popup and sent in the emails. Spin-to-win prizes become real codes.', 'popup-by-supsystic')],
      'webhooks' => ['tool' => 'emails', 'icon' => 'rest-api', 'title' => __('Webhook steps in automations', 'popup-by-supsystic'), 'text' => __('Send the contact and the automation to Zapier, Make or your own app at any step, between your emails.', 'popup-by-supsystic')],
      'display_conditions' => ['tool' => 'popups', 'icon' => 'filter', 'title' => __('Show it to the right people', 'popup-by-supsystic'), 'text' => __('Popup chains for people who saw, closed or sent another popup, pages they visited, cookies, cart value and more.', 'popup-by-supsystic')],
      'subject_winner' => ['tool' => 'emails', 'icon' => 'awards', 'title' => __('The winning subject, picked for you', 'popup-by-supsystic'), 'text' => __('Send a few subjects to a small part of your list first; the rest get the one that was opened most.', 'popup-by-supsystic')],
      'automations' => ['tool' => 'emails', 'icon' => 'controls-repeat', 'title' => __('Run every automation at once', 'popup-by-supsystic'), 'text' => __('A welcome series, an enquiry follow-up and a win-back, all running side by side.', 'popup-by-supsystic')],
      'automation_rules' => ['tool' => 'emails', 'icon' => 'randomize', 'title' => __('Start and stop automations by contact fields', 'popup-by-supsystic'), 'text' => __('Let only confirmed contacts in, leave out people with a tag, tag people who open or click, and stop on exit rules.', 'popup-by-supsystic')],
      'providers' => ['tool' => 'emails', 'icon' => 'email-alt2', 'title' => __('Send with your email service', 'popup-by-supsystic'), 'text' => __('Gmail, Microsoft 365, SendGrid, Mailgun, Amazon SES and more, set up in minutes.', 'popup-by-supsystic')],
      'contacts_limit' => ['tool' => 'contacts', 'icon' => 'groups', 'title' => __('Email every contact', 'popup-by-supsystic'), 'text' => __('Free emails your first 500 contacts. PRO emails all of them, with imports of any size.', 'popup-by-supsystic')],
      'import' => ['tool' => 'contacts', 'icon' => 'upload', 'title' => __('Import lists of any size', 'popup-by-supsystic'), 'text' => __('Bring in all your customers at once, from CSV, WordPress users or WooCommerce.', 'popup-by-supsystic')],
      'fields' => ['tool' => 'forms', 'icon' => 'feedback', 'title' => __('Advanced form fields', 'popup-by-supsystic'), 'text' => __('File uploads, maps, WooCommerce products and taxonomies, saved straight to Contacts.', 'popup-by-supsystic')],
      'templates' => ['tool' => 'general', 'icon' => 'layout', 'title' => __('300+ PRO templates', 'popup-by-supsystic'), 'text' => __('Every popup, form and email design in the library, ready to use.', 'popup-by-supsystic')],
      'palettes' => ['tool' => 'general', 'icon' => 'art', 'title' => __('Every color style, one click away', 'popup-by-supsystic'), 'text' => __('16 more designer palettes for popups, forms and emails.', 'popup-by-supsystic')],
    ];
  }

  //=====================================
  //  Home PRO banner (E2)
  //=====================================

  const BANNER_META = 'ppsgen_pro_banner';

  // The user's banner state: collapsed (null = never chosen) and "remind me tomorrow"
  public static function bannerState(int $userId): array
  {
    $state = get_user_meta($userId, self::BANNER_META, true);
    $state = is_array($state) ? $state : [];
    return [
      'collapsed' => array_key_exists('collapsed', $state) ? !empty($state['collapsed']) : null,
      'snooze_until' => (int) ($state['snooze_until'] ?? 0),
    ];
  }

  public static function saveBannerState(int $userId, string $do): void
  {
    $state = get_user_meta($userId, self::BANNER_META, true);
    $state = is_array($state) ? $state : [];
    if ($do === 'collapse' || $do === 'expand') {
      $state['collapsed'] = $do === 'collapse' ? 1 : 0;
    } elseif ($do === 'snooze') {
      // "Remind me tomorrow": hidden for a day, then back collapsed
      $state['snooze_until'] = time() + DAY_IN_SECONDS;
      $state['collapsed'] = 1;
    }
    update_user_meta($userId, self::BANNER_META, $state);
  }

  // When CES was installed (the installer keeps "the day after" in ppsgen_greetings_oneday)
  protected static function installedAt(): int
  {
    $next = strtotime((string) get_option('ppsgen_greetings_oneday', ''));
    return $next ? $next - DAY_IN_SECONDS : 0;
  }

  // The licence as the Licence page sees it (task D): yearly days left, or a lifetime licence and its updates
  protected static function licence(): array
  {
    $info = function_exists('ppsgen_get_pro_license_info') ? ppsgen_get_pro_license_info() : ['state' => 'none'];
    $data = get_option('ppsgen_pro_data');
    $data = is_array($data) ? $data : [];
    $today = strtotime(date('Y-m-d'));
    $lifetime = (int) ($data['lk_days'] ?? 0) >= 36500;
    $updatesUntil = (int) ($data['lk_updates_until'] ?? 0);
    return [
      'state' => (string) ($info['state'] ?? 'none'),
      'lifetime' => $lifetime,
      'days_left' => !empty($info['date_end']) ? (int) round((strtotime((string) $info['date_end']) - $today) / DAY_IN_SECONDS) : 0,
      'date_end' => (string) ($info['date_end'] ?? ''),
      'grace_days_left' => (int) ($info['grace_days_left'] ?? 0),
      'updates_until' => $updatesUntil,
      'updates_days_left' => $updatesUntil > 0 ? (int) floor(($updatesUntil - $today) / DAY_IN_SECONDS) : null,
    ];
  }

  // Three benefits picked for this site: contacts near the Free limit, automations waiting, then the general ones
  protected static function benefits(): array
  {
    global $wpdb;
    $chips = [];
    $contacts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_contacts WHERE deleted_at IS NULL");
    $limit = defined('PPSGEN_FREE_REACHABLE_CONTACTS') ? (int) PPSGEN_FREE_REACHABLE_CONTACTS : 500;
    if ($contacts >= (int) round($limit * 0.6)) {
      $chips[] = ['icon' => 'groups', 'text' => $contacts > $limit
        ? sprintf(__('Email all %s contacts, not just 500', 'popup-by-supsystic'), number_format_i18n($contacts))
        : sprintf(__('%1$s of %2$s contacts used: no limit in PRO', 'popup-by-supsystic'), number_format_i18n($contacts), number_format_i18n($limit))];
    }
    $eca = FramePpsgen::getInstance()->getModule('eca');
    if ($eca && method_exists($eca->getModel(), 'getAutomationLimitSummary')) {
      $summary = $eca->getModel()->getAutomationLimitSummary();
      $waiting = count((array) ($summary['held_ids'] ?? []));
      if ($waiting > 0) {
        $chips[] = ['icon' => 'controls-pause', 'text' => sprintf(_n('%d automation waiting: run them all at once', '%d automations waiting: run them all at once', $waiting, 'popup-by-supsystic'), $waiting)];
      } elseif ((int) ($summary['total'] ?? 0) >= 2) {
        $chips[] = ['icon' => 'controls-repeat', 'text' => __('Run all your automations at once', 'popup-by-supsystic')];
      }
    }
    // CES 2.3.0: a shop gets the shop benefit first
    if (class_exists('WooCommerce')) {
      $chips[] = ['icon' => 'cart', 'text' => __('Recover abandoned carts and follow up every order', 'popup-by-supsystic')];
    }
    $chips[] = ['icon' => 'layout', 'text' => __('300+ PRO templates for popups, forms and emails', 'popup-by-supsystic')];
    $chips[] = ['icon' => 'chart-bar', 'text' => __('A/B tests keep the popup that converts best', 'popup-by-supsystic')];
    $chips[] = ['icon' => 'email-alt2', 'text' => __('Gmail, Microsoft 365, SendGrid and more', 'popup-by-supsystic')];
    return array_slice($chips, 0, 3);
  }

  /**
   * The banner at the top of Home: the Free offer (the plans of the pricing configs), or the renewal of a PRO licence
   * that ends within 30 days (the Licence page rules). [] = not shown (PRO with time left, or "remind me tomorrow").
   */
  public static function homeBanner(bool $firstRun = false): array
  {
    $userId = get_current_user_id();
    $state = self::bannerState($userId);
    if ($state['snooze_until'] > time()) {
      return [];
    }
    $lic = self::licence();
    $mode = 'free';
    if ($lic['state'] === 'active') {
      $soon = $lic['lifetime']
        ? ($lic['updates_days_left'] !== null && $lic['updates_days_left'] <= 30)
        : $lic['days_left'] <= 30;
      if (!$soon) {
        return [];
      }
      $mode = 'renew';
    } elseif (in_array($lic['state'], ['grace', 'expired'], true)) {
      $mode = 'renew';
    }
    // First days after the install, on the first-run Home: start small so the goals come first
    $collapsed = $state['collapsed'];
    if ($collapsed === null) {
      $collapsed = $firstRun && self::installedAt() > 0 && time() - self::installedAt() < 3 * DAY_IN_SECONDS;
    }
    $p = self::prices();
    $c = $p['ces'];
    $b = $p['bundle'];
    $out = ['mode' => $mode, 'collapsed' => (bool) $collapsed, 'compareUrl' => self::compareUrl()];
    if ($mode === 'renew') {
      $renewUrl = function_exists('ppsgen_get_pro_renew_url') ? ppsgen_get_pro_renew_url() : 'https://supsystic.com/';
      $fmt = static function ($t) {
        return date_i18n(get_option('date_format'), is_numeric($t) ? (int) $t : strtotime((string) $t));
      };
      if ($lic['lifetime']) {
        $ended = $lic['updates_days_left'] < 0;
        $out['title'] = $ended ? sprintf(__('Updates and support ended on %s', 'popup-by-supsystic'), $fmt($lic['updates_until'])) : sprintf(_n('Updates and support end in %d day', 'Updates and support end in %d days', $lic['updates_days_left'], 'popup-by-supsystic'), $lic['updates_days_left']);
        $out['text'] = __('Your PRO features stay active forever. Renew updates & support to keep getting new versions and help.', 'popup-by-supsystic');
        $out['short'] = $out['title'];
        $out['renew'] = ['url' => $renewUrl, 'text' => __('Renew updates & support', 'popup-by-supsystic')];
      } else {
        if ($lic['state'] === 'active') {
          $out['title'] = sprintf(_n('Your CES PRO licence ends in %d day', 'Your CES PRO licence ends in %d days', max(0, $lic['days_left']), 'popup-by-supsystic'), max(0, $lic['days_left']));
          $out['text'] = __('Renew now to keep every PRO feature, updates and support without a break.', 'popup-by-supsystic');
        } elseif ($lic['state'] === 'grace') {
          $out['title'] = sprintf(_n('Your CES PRO licence has expired: %d day of PRO left', 'Your CES PRO licence has expired: %d days of PRO left', $lic['grace_days_left'], 'popup-by-supsystic'), $lic['grace_days_left']);
          $out['text'] = __('Renew to keep editing PRO popups, forms and email campaigns, with updates and support.', 'popup-by-supsystic');
        } else {
          $out['title'] = sprintf(__('Your CES PRO licence expired on %s', 'popup-by-supsystic'), $fmt($lic['date_end']));
          $out['text'] = __('Everything you built keeps working. Renew to edit PRO items again and get updates and support.', 'popup-by-supsystic');
        }
        $out['short'] = $out['title'];
        $out['renew'] = ['url' => $renewUrl, 'text' => __('Renew licence', 'popup-by-supsystic')];
      }
      $shop = wp_parse_url($renewUrl);
      $out['upgrade'] = [
        'url' => add_query_arg(['utm_source' => 'ces_plugin', 'utm_medium' => 'home', 'utm_campaign' => 'upgrade_pro'], ($shop['scheme'] ?? 'https') . '://' . ($shop['host'] ?? 'supsystic.com') . '/my-account/'),
        'text' => $lic['lifetime'] ? __('Upgrade — pay only the difference', 'popup-by-supsystic') : __('Upgrade — your remaining days count as credit', 'popup-by-supsystic'),
      ];
      return $out;
    }
    $years = self::updatesPeriod($c['updates_months']);
    $bundleNames = array_map(static function ($chip) {
      return (string) ($chip[1] ?? '');
    }, (array) (json_decode((string) @file_get_contents(PPSGEN_PLUGIN_DIR . 'public/assets/pricing-component/configs/bundle.json'), true)['chips'] ?? []));
    $out += [
      'title' => __('Get everything CES can do', 'popup-by-supsystic'),
      'text' => __('Every PRO tool for popups, forms, CRM, emails and automations, on one licence.', 'popup-by-supsystic'),
      'chips' => self::benefits(),
      'short' => sprintf(__('CES PRO from %1$s/year · Lifetime %2$s · All %3$d PRO plugins from %4$s', 'popup-by-supsystic'), self::money($c['year']), self::money($c['life']), $p['bundle_count'], self::money($b['year'])),
      'guarantee' => __('30-day money-back guarantee', 'popup-by-supsystic'),
      'compare' => __('Compare Free and PRO', 'popup-by-supsystic'),
      'moreSites' => __('More sites →', 'popup-by-supsystic'),
      'plans' => [
        [
          'key' => 'year',
          'name' => __('CES PRO · 1 year', 'popup-by-supsystic'),
          'price' => self::money($c['year']),
          'per' => __('/year', 'popup-by-supsystic'),
          'note' => sprintf(__('Renews at %s/year', 'popup-by-supsystic'), self::money($c['renew'])),
          'buy' => ['url' => self::buyUrl($c['year_pid'], 'home', 'banner_year'), 'text' => sprintf(__('Get CES PRO — %s/year', 'popup-by-supsystic'), self::money($c['year']))],
        ],
        [
          'key' => 'life',
          'best' => __('Best value', 'popup-by-supsystic'),
          'name' => __('CES PRO Lifetime', 'popup-by-supsystic'),
          'price' => self::money($c['life']),
          'per' => __('once', 'popup-by-supsystic'),
          'note' => sprintf(__('PRO features forever. Updates and support for %1$s, then %2$s/year if you want to keep getting updates.', 'popup-by-supsystic'), $years, self::money($c['life_updates'])),
          'buy' => ['url' => self::buyUrl($c['life_pid'], 'home', 'banner_lifetime'), 'text' => sprintf(__('Get Lifetime — %s', 'popup-by-supsystic'), self::money($c['life']))],
        ],
        [
          'key' => 'bundle',
          'name' => sprintf(__('Pro Bundle · all %d PRO plugins', 'popup-by-supsystic'), $p['bundle_count']),
          'names' => implode(', ', array_filter($bundleNames)),
          'price' => self::money($b['year']),
          'per' => __('/year', 'popup-by-supsystic'),
          'note' => sprintf(__('Or %1$s Lifetime: forever, %2$s of updates and support, then %3$s/year for updates.', 'popup-by-supsystic'), self::money($b['life']), self::updatesPeriod($b['updates_months']), self::money($b['life_updates'])),
          'buy' => ['url' => self::buyUrl($b['year_pid'], 'home', 'banner_bundle'), 'text' => sprintf(__('Get the Bundle — %s/year', 'popup-by-supsystic'), self::money($b['year']))],
          'alt' => ['url' => self::buyUrl($b['life_pid'], 'home', 'banner_bundle_lifetime'), 'text' => sprintf(__('or %s Lifetime', 'popup-by-supsystic'), self::money($b['life']))],
        ],
      ],
    ];
    return $out;
  }

  //=====================================
  //  Moments of value: a soft, closable note when Free works well for the site (at most once per 14 days)
  //=====================================

  const MOMENT_META = 'ppsgen_pro_moments';

  /**
   * The note for this screen, or []: 'newsletters' after a newsletter that did well (sent to 10+ people, 25%+
   * opened), 'contacts' once forms have brought 100+ contacts. Each note shows until it is closed, once; after a
   * close no note comes back for 14 days.
   */
  public static function moment(string $screen): array
  {
    if (self::hasPro()) {
      return [];
    }
    $state = get_user_meta(get_current_user_id(), self::MOMENT_META, true);
    $state = is_array($state) ? $state : [];
    $done = (array) ($state['done'] ?? []);
    if (!empty($state['last']) && time() - (int) $state['last'] < 14 * DAY_IN_SECONDS) {
      return [];
    }
    global $wpdb;
    $frame = FramePpsgen::getInstance();
    if ($screen === 'newsletters' && !in_array('newsletter', $done, true) && $frame && $frame->getModule('eca')) {
      $model = $frame->getModule('eca')->getModel();
      if (method_exists($model, 'getNewsletterState')) {
        $ids = $wpdb->get_col($wpdb->prepare("SELECT mod_obj_id FROM {$wpdb->prefix}ppsgen_options WHERE mod_slug = 'eca' AND option_group = 'newsletter' AND option_name = %s ORDER BY mod_obj_id DESC LIMIT 10", 'sent_at'));
        foreach ((array) $ids as $id) {
          $s = $model->getNewsletterState((int) $id);
          if (($s['status'] ?? '') === 'sent' && (int) $s['recipients'] >= 10 && (float) $s['opened_rate'] >= 25) {
            return [
              'key' => 'newsletter',
              'feature' => 'subject_winner',
              'title' => sprintf(__('%s%% opened — nicely done!', 'popup-by-supsystic'), number_format_i18n((float) $s['opened_rate'], 0)),
              'text' => __('PRO picks the winning subject for you automatically: a few subjects go to a small part of your list first, everyone else gets the one opened most.', 'popup-by-supsystic'),
            ];
          }
        }
      }
    }
    // CES 2.3.0 shop and form moments (one per screen)
    if ($screen === 'automations' && !in_array('woo_carts', $done, true) && class_exists('WooCommerce')) {
      return [
        'key' => 'woo_carts',
        'feature' => 'abandoned_cart',
        'title' => __('Your store runs on WooCommerce', 'popup-by-supsystic'),
        'text' => __('PRO: recover abandoned carts and follow up every order — first orders, refunds and no order for N days.', 'popup-by-supsystic'),
      ];
    }
    if ($screen === 'popups' && !in_array('coupon_popup', $done, true)) {
      $offer = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_popups WHERE name REGEXP 'spin|wheel|scratch|discount|coupon|% ?off|sale|prize'");
      if ($offer > 0) {
        return [
          'key' => 'coupon_popup',
          'feature' => 'unique_coupons',
          'title' => __('Your popup gives a discount', 'popup-by-supsystic'),
          'text' => __('PRO: give each winner a unique one-time coupon, shown in the popup and sent by email.', 'popup-by-supsystic'),
        ];
      }
    }
    if ($screen === 'forms') {
      if (!in_array('partial', $done, true) && (int) $wpdb->get_var("SELECT COUNT(*) FROM (SELECT form_id FROM {$wpdb->prefix}ppsgen_form_fields GROUP BY form_id HAVING COUNT(*) >= 5) x") > 0) {
        return [
          'key' => 'partial',
          'feature' => 'partial_entries',
          'title' => __('Long forms lose people on the way', 'popup-by-supsystic'),
          'text' => __('PRO: see who started but didn\'t finish, and follow up with the email they typed.', 'popup-by-supsystic'),
        ];
      }
      $posts = (int) (wp_count_posts('post')->publish ?? 0);
      if (!in_array('locker', $done, true) && $posts >= 20) {
        return [
          'key' => 'locker',
          'feature' => 'content_locker',
          'title' => sprintf(__('%s posts on your blog', 'popup-by-supsystic'), number_format_i18n(floor($posts / 10) * 10) . '+'),
          'text' => __('PRO: lock the best part of a post for subscribers — the rest opens when they send the form.', 'popup-by-supsystic'),
        ];
      }
    }
    if ($screen === 'contacts' && !in_array('forms100', $done, true)) {
      $fromForms = (int) $wpdb->get_var("SELECT COUNT(DISTINCT contact_id) FROM {$wpdb->prefix}ppsgen_form_submits WHERE contact_id > 0");
      if ($fromForms >= 100) {
        return [
          'key' => 'forms100',
          'feature' => 'automations',
          'title' => sprintf(__('Your forms brought %s contacts', 'popup-by-supsystic'), number_format_i18n(floor($fromForms / 100) * 100) . '+'),
          'text' => __('PRO: run every automation at once, tag people who click, and email every one of your contacts.', 'popup-by-supsystic'),
        ];
      }
    }
    return [];
  }

  // The user meta of "What's new": one per minor version (ppsgen_whatsnew_230 for 2.3.x), so it shows again after 2.4
  public static function whatsNewKey(): string
  {
    $v = explode('.', (string) PPSGEN_VERSION);
    return 'ppsgen_whatsnew_' . (int) ($v[0] ?? 0) . (int) ($v[1] ?? 0) . '0';
  }

  /** "What's new" on Home: the AI Assistant and the top Free features, then the PRO ones (each opens its PRO window on Free) */
  public static function whatsNew(): array
  {
    $f = self::features();
    // short texts for the tile (the PRO windows keep the long ones)
    $short = [
      'abandoned_cart' => __('Emails with their cart, a link that refills it and a coupon (works with WooCommerce).', 'popup-by-supsystic'),
      'unique_coupons' => __('A one-use WooCommerce coupon for every signup, in the popup and the emails.', 'popup-by-supsystic'),
      'quizzes' => __('Points per answer, results by score, and a tag for each result.', 'popup-by-supsystic'),
      'shop_targeting' => __('Popups by purchase history, total spent, cart categories and sale pages.', 'popup-by-supsystic'),
      'product_alerts' => __('Write to people the moment a product is back or cheaper.', 'popup-by-supsystic'),
      'content_locker' => __('Lock the rest of a post until the visitor sends your form.', 'popup-by-supsystic'),
      'partial_entries' => __('Keep what visitors typed without pressing Send, and follow up.', 'popup-by-supsystic'),
    ];
    $pro = [];
    foreach (array_keys($short) as $key) {
      if (isset($f[$key])) {
        $pro[] = ['feature' => $key, 'icon' => $f[$key]['icon'], 'title' => $f[$key]['title'], 'text' => $short[$key]];
      }
    }
    $free = [];
    if (current_user_can('manage_options')) {
      $free[] = ['icon' => 'ai', 'title' => __('AI Assistant', 'popup-by-supsystic'), 'text' => __('Builds and edits popups, forms and emails from a sentence. Or connect Claude, ChatGPT and Gemini.', 'popup-by-supsystic'), 'url' => admin_url('admin.php?page=ppsgen&tab=ai_assistant')];
    }
    $free[] = ['icon' => 'translation', 'title' => __('CES in 10 languages', 'popup-by-supsystic'), 'text' => __('The admin and every text on your site, in French, German, Spanish, Japanese and more.', 'popup-by-supsystic')];
    $free[] = ['icon' => 'tag', 'title' => __('Smart tags in popups', 'popup-by-supsystic'), 'text' => __('Name, UTM source, country, cart total and a live "Add $12 more for free shipping" line.', 'popup-by-supsystic')];
    $free[] = ['icon' => 'rest-api', 'title' => __('Webhooks', 'popup-by-supsystic'), 'text' => __('Send every form entry to Zapier, Make or your own app.', 'popup-by-supsystic')];
    $free[] = ['icon' => 'cart', 'title' => __('Automations on WooCommerce orders', 'popup-by-supsystic'), 'text' => __('Start an automation when an order is placed or completed.', 'popup-by-supsystic')];
    $free[] = ['icon' => 'chart-area', 'title' => __('Analytics events', 'popup-by-supsystic'), 'text' => __('Popup and form events to Google Tag Manager, GA4 and the Meta Pixel.', 'popup-by-supsystic')];
    $free[] = ['icon' => 'welcome-view-site', 'title' => __('Come-back tab title', 'popup-by-supsystic'), 'text' => __('Your tab title calls visitors back from other tabs.', 'popup-by-supsystic')];
    return ['hasPro' => self::hasPro(), 'free' => $free, 'pro' => $pro];
  }

  public static function closeMoment(string $key): void
  {
    $userId = get_current_user_id();
    $state = get_user_meta($userId, self::MOMENT_META, true);
    $state = is_array($state) ? $state : [];
    $state['done'] = array_values(array_unique(array_merge((array) ($state['done'] ?? []), [sanitize_key($key)])));
    $state['last'] = time();
    update_user_meta($userId, self::MOMENT_META, $state);
  }

  public static function momentHtml(string $screen): string
  {
    $m = self::moment($screen);
    if (empty($m)) {
      return '';
    }
    return '<div class="cesMoment" data-moment="' . esc_attr($m['key']) . '">'
      . '<span class="cesMomentIcon dashicons dashicons-awards" aria-hidden="true"></span>'
      . '<div class="cesMomentBody"><strong>' . esc_html($m['title']) . '</strong><span>' . esc_html($m['text']) . '</span></div>'
      . '<a href="#" class="cesMomentMore" data-ces-pro="' . esc_attr($m['feature']) . '">' . esc_html__('See how →', 'popup-by-supsystic') . '</a>'
      . '<button type="button" class="cesMomentX" aria-label="' . esc_attr__('Close', 'popup-by-supsystic') . '">&times;</button>'
      . '</div>';
  }

  //=====================================
  //  Free vs PRO page (Settings › Licence & PRO on Free)
  //=====================================

  // The texts of the pricing component (sup-pricing.php "labels"), translated
  public static function pricingLabels(): array
  {
    return [
      'Licensing' => __('Licensing', 'popup-by-supsystic'),
      'Choose your licence and get started' => __('Choose your licence and get started', 'popup-by-supsystic'),
      'Flexible options for individuals, businesses and agencies.' => __('Flexible options for individuals, businesses and agencies.', 'popup-by-supsystic'),
      'Licence' => __('Licence', 'popup-by-supsystic'),
      'Personal' => __('Personal', 'popup-by-supsystic'),
      'Multi-site' => __('Multi-site', 'popup-by-supsystic'),
      'Agency' => __('Agency', 'popup-by-supsystic'),
      '1 site' => __('1 site', 'popup-by-supsystic'),
      'Up to 5 sites' => __('Up to 5 sites', 'popup-by-supsystic'),
      'Up to 100 sites' => __('Up to 100 sites', 'popup-by-supsystic'),
      '1 Site License' => __('1-site licence', 'popup-by-supsystic'),
      'Up to 5 Sites' => __('Up to 5 sites', 'popup-by-supsystic'),
      'up to 5 sites' => __('up to 5 sites', 'popup-by-supsystic'),
      'up to 100 sites' => __('up to 100 sites', 'popup-by-supsystic'),
      'Choose your licence first, then your term.' => __('Choose your licence first, then your term.', 'popup-by-supsystic'),
      'All Pro Features' => __('All PRO features', 'popup-by-supsystic'),
      'Premium Support' => __('Premium support', 'popup-by-supsystic'),
      '1 Year' => __('1 Year', 'popup-by-supsystic'),
      '/ year' => __('/ year', 'popup-by-supsystic'),
      'Renews at %s/year' => __('Renews at %s/year', 'popup-by-supsystic'),
      'Buy Now' => __('Buy Now', 'popup-by-supsystic'),
      '30-Day Money Back Guarantee' => __('30-day money-back guarantee', 'popup-by-supsystic'),
      '30-day money-back guarantee' => __('30-day money-back guarantee', 'popup-by-supsystic'),
      'Lifetime' => __('Lifetime', 'popup-by-supsystic'),
      'PRO features forever · updates and support for %s' => __('PRO features forever · updates and support for %s', 'popup-by-supsystic'),
      'Then %s/year for updates (optional)' => __('Then %s/year for updates (optional)', 'popup-by-supsystic'),
      '%d year' => __('%d year', 'popup-by-supsystic'),
      '%d years' => __('%d years', 'popup-by-supsystic'),
      '%d months' => __('%d months', 'popup-by-supsystic'),
      'Bundle' => __('Bundle', 'popup-by-supsystic'),
      'Get the Bundle' => __('Get the Bundle', 'popup-by-supsystic'),
      '— all PRO plugins' => __('— all PRO plugins', 'popup-by-supsystic'),
      'Every Supsystic PRO plugin in one purchase.' => __('Every Supsystic PRO plugin in one purchase.', 'popup-by-supsystic'),
      'Included PRO plugins' => __('Included PRO plugins', 'popup-by-supsystic'),
      'CRM, Forms, Popups, Email Marketing & Automations' => __('CRM, Forms, Popups, Email Marketing & Automations', 'popup-by-supsystic'),
      'Bundle %s · 1 year' => __('Bundle %s · 1 year', 'popup-by-supsystic'),
      'Bundle %s · Lifetime' => __('Bundle %s · Lifetime', 'popup-by-supsystic'),
      'PRO features and updates for 1 year, renews at %s/year' => __('PRO features and updates for 1 year, renews at %s/year', 'popup-by-supsystic'),
      'Get the 1-year Bundle' => __('Get the 1-year Bundle', 'popup-by-supsystic'),
      'one-time' => __('one-time', 'popup-by-supsystic'),
      'PRO features forever · updates and support for %1$s, then %2$s/year for updates (optional)' => __('PRO features forever · updates and support for %1$s, then %2$s/year for updates (optional)', 'popup-by-supsystic'),
      'Get the Lifetime Bundle' => __('Get the Lifetime Bundle', 'popup-by-supsystic'),
    ];
  }

  // The plugin's rating on WordPress.org (asked once a week; nothing shown when it can't be read)
  public static function wporgRating(): array
  {
    $cached = get_transient('ppsgen_wporg_rating');
    if (is_array($cached)) {
      return $cached;
    }
    $out = [];
    if (!function_exists('plugins_api')) {
      require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
    }
    $info = plugins_api('plugin_information', ['slug' => 'popup-by-supsystic', 'fields' => ['rating' => true, 'num_ratings' => true, 'sections' => false]]);
    if (!is_wp_error($info) && !empty($info->rating) && !empty($info->num_ratings)) {
      $out = ['stars' => round(((float) $info->rating) / 20, 1), 'count' => (int) $info->num_ratings];
    }
    set_transient('ppsgen_wporg_rating', $out, $out ? WEEK_IN_SECONDS : DAY_IN_SECONDS);
    return $out;
  }

  // Free and PRO side by side, tool by tool (true = included; a string = how much)
  public static function compareRows(): array
  {
    $p = self::prices();
    return [
      ['tool' => __('Popups', 'popup-by-supsystic'), 'icon' => 'welcome-widgets-menus', 'rows' => [
        [__('Popups, bars, slide-ins and full-screen', 'popup-by-supsystic'), true, true],
        [__('Time, scroll, exit, click and inactivity triggers', 'popup-by-supsystic'), true, true],
        [__('Page, device, schedule, language and role targeting', 'popup-by-supsystic'), true, true],
        [__('Templates', 'popup-by-supsystic'), __('FREE templates', 'popup-by-supsystic'), __('300+ templates', 'popup-by-supsystic')],
        [__('Country targeting', 'popup-by-supsystic'), true, true],
        [__('A/B tests', 'popup-by-supsystic'), false, true],
        [__('Countdown timers and multi-step popups', 'popup-by-supsystic'), false, true],
        [__('Smart tags and a live free-shipping line', 'popup-by-supsystic'), true, true],
        [__('Come-back tab title', 'popup-by-supsystic'), true, true],
        [__('Quizzes with points, branching and result tags', 'popup-by-supsystic'), false, true],
        [__('Purchase history, cart category and product page targeting', 'popup-by-supsystic'), false, true],
      ]],
      ['tool' => __('Forms', 'popup-by-supsystic'), 'icon' => 'feedback', 'rows' => [
        [__('Forms with conditional logic', 'popup-by-supsystic'), true, true],
        [__('Thank-you emails and owner alerts', 'popup-by-supsystic'), true, true],
        [__('File uploads, maps, WooCommerce and taxonomy fields', 'popup-by-supsystic'), false, true],
        [__('Webhooks to Zapier, Make or your own app', 'popup-by-supsystic'), true, true],
        [__('A unique WooCommerce coupon for every signup', 'popup-by-supsystic'), false, true],
        [__('Partly filled forms kept for follow-up', 'popup-by-supsystic'), false, true],
        [__('Content locker', 'popup-by-supsystic'), false, true],
      ]],
      ['tool' => __('Contacts (CRM)', 'popup-by-supsystic'), 'icon' => 'groups', 'rows' => [
        [__('Contacts, tags, lists and activity', 'popup-by-supsystic'), true, true],
        [__('Contacts you can email', 'popup-by-supsystic'), __('First 500', 'popup-by-supsystic'), __('All of them', 'popup-by-supsystic')],
        [__('Import', 'popup-by-supsystic'), __('Up to 500 contacts', 'popup-by-supsystic'), __('Any size', 'popup-by-supsystic')],
      ]],
      ['tool' => __('Emails', 'popup-by-supsystic'), 'icon' => 'email-alt', 'rows' => [
        [__('Newsletters with open and click stats', 'popup-by-supsystic'), true, true],
        [__('Winning subject line picked for you', 'popup-by-supsystic'), false, true],
        [__('Gmail, Microsoft 365, SendGrid, Mailgun, Amazon SES and more', 'popup-by-supsystic'), __('SMTP and website mail', 'popup-by-supsystic'), true],
        [__('Your own branding, no "Powered by Supsystic"', 'popup-by-supsystic'), false, true],
      ]],
      ['tool' => __('Automations', 'popup-by-supsystic'), 'icon' => 'controls-repeat', 'rows' => [
        [__('Automations started by tags and lists', 'popup-by-supsystic'), true, true],
        [__('Automations running at the same time', 'popup-by-supsystic'), __('1', 'popup-by-supsystic'), __('All of them', 'popup-by-supsystic')],
        [__('Field conditions, verified-only and exit rules', 'popup-by-supsystic'), false, true],
        [__('Start on a WooCommerce order placed or completed', 'popup-by-supsystic'), true, true],
        [__('WooCommerce orders on the Conversions report', 'popup-by-supsystic'), true, true],
        [__('Abandoned cart emails', 'popup-by-supsystic'), false, true],
        [__('First order, product, category, refund and win-back starts', 'popup-by-supsystic'), false, true],
        [__('Back-in-stock and price-drop alerts', 'popup-by-supsystic'), false, true],
        [__('Webhook steps', 'popup-by-supsystic'), false, true],
      ]],
    ];
  }

  // What the PRO window needs, for wp_localize_script
  /**
   * The one PRO card for a tab or a screen that is PRO as a whole (Custom JS, advanced field types, PRO modules):
   * the PRO chip, what it gives, "Get CES PRO — $59/year" (opens the PRO window) and "Compare Free and PRO".
   */
  public static function cardHtml(string $feature, string $screen, string $title = '', string $text = '', array $list = []): string
  {
    $f = self::features()[$feature] ?? self::features()['general'];
    $title = $title !== '' ? $title : (string) $f['title'];
    $text = $text !== '' ? $text : (string) $f['text'];
    $p = self::prices();
    $html = '<div class="cesProCard">'
      . '<span class="cesProCardIcon dashicons dashicons-' . esc_attr((string) ($f['icon'] ?? 'superhero-alt')) . '" aria-hidden="true"></span>'
      . '<div class="cesProCardBody">'
      . '<span class="cesProChip">PRO</span>'
      . '<h3 class="cesProCardTitle">' . esc_html($title) . '</h3>'
      . '<p class="cesProCardText">' . esc_html($text) . '</p>';
    if (!empty($list)) {
      $html .= '<ul class="cesProCardList">';
      foreach ($list as $item) {
        $html .= '<li><span class="dashicons dashicons-yes" aria-hidden="true"></span>' . esc_html((string) $item) . '</li>';
      }
      $html .= '</ul>';
    }
    $html .= '<div class="cesProCardActs">'
      . '<a class="cesProCardCta" href="' . esc_url(self::landingUrl((string) ($f['tool'] ?? 'general'), $screen, $feature)) . '" target="_blank" rel="noopener noreferrer" data-ces-pro="' . esc_attr($feature) . '" data-ces-pro-screen="' . esc_attr($screen) . '">'
      . esc_html(sprintf(__('Get CES PRO — %s/year', 'popup-by-supsystic'), self::money($p['ces']['year']))) . '</a>'
      . '<a class="cesProCardCompare" href="' . esc_url(self::compareUrl()) . '">' . esc_html__('Compare Free and PRO', 'popup-by-supsystic') . '</a>'
      . '</div>'
      . '<p class="cesProCardNote"><span class="dashicons dashicons-shield" aria-hidden="true"></span>' . esc_html__('30-day money-back guarantee', 'popup-by-supsystic') . '</p>'
      . '</div></div>';
    return $html;
  }

  public static function windowData(): array
  {
    $p = self::prices();
    $c = $p['ces'];
    $landings = [];
    foreach (array_keys(self::LANDINGS) as $tool) {
      $landings[$tool] = 'https://supsystic.com' . self::LANDINGS[$tool];
    }
    return [
      'landings' => $landings,
      'compareUrl' => self::compareUrl(),
      'features' => self::features(),
      'more' => self::moreByTool(),
      'chip' => __('PRO', 'popup-by-supsystic'),
      'moreTitle' => __('Also in PRO', 'popup-by-supsystic'),
      'priceLine' => sprintf(__('%s/year — all 5 tools in one', 'popup-by-supsystic'), self::money($c['year'])),
      'lifeLine' => sprintf(__('Lifetime %s — PRO forever', 'popup-by-supsystic'), self::money($c['life'])),
      'guarantee' => __('30-day money-back guarantee', 'popup-by-supsystic'),
      'cta' => sprintf(__('Get CES PRO — %s/year', 'popup-by-supsystic'), self::money($c['year'])),
      'compare' => __('Compare Free and PRO', 'popup-by-supsystic'),
      'close' => __('Close', 'popup-by-supsystic'),
      'needsPro' => __('Needs PRO', 'popup-by-supsystic'),
    ];
  }
}
