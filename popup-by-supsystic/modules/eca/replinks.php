<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0 (B215): the cells Reports › Conversions and Reports › Email activity share: the contact (name and email,
 * a link to the card), the campaign, the step (its Contacts tab, B217), the flow (its Flow Logs) and a clicked URL.
 * Names come in one query per page; an object that was deleted shows as plain text.
 */
final class CesRepLinksPpsgen
{
  private $contacts = [];
  private $chains = [];
  private $steps = [];
  private $flows = [];
  private $newsletters = [];

  /** $rows: the page rows (contact_id, chain_id, step_id, flow_id) */
  public function __construct(array $rows)
  {
    global $wpdb;
    $p = $wpdb->prefix;
    $ids = static function (string $col) use ($rows): array {
      return array_values(array_unique(array_filter(array_map('intval', array_column($rows, $col)))));
    };
    $cids = $ids('contact_id');
    if ($cids) {
      $in = implode(',', $cids);
      foreach ((array) $wpdb->get_col("SELECT id FROM {$p}ppsgen_contacts WHERE id IN ({$in})") as $id) {
        $this->contacts[(int) $id] = ['email' => '', 'first_name' => '', 'last_name' => ''];
      }
      $fields = $wpdb->get_results("SELECT id, slug FROM {$p}ppsgen_contact_fields WHERE slug IN ('email', 'first_name', 'last_name')", ARRAY_A);
      $slugOf = array_column((array) $fields, 'slug', 'id');
      if ($slugOf) {
        $vals = $wpdb->get_results("SELECT contact_id, field_id, value FROM {$p}ppsgen_contact_field_values WHERE contact_id IN ({$in}) AND field_id IN (" . implode(',', array_map('intval', array_keys($slugOf))) . ')', ARRAY_A);
        foreach ((array) $vals as $v) {
          $cid = (int) $v['contact_id'];
          if (isset($this->contacts[$cid])) {
            $this->contacts[$cid][$slugOf[$v['field_id']] ?? ''] = (string) $v['value'];
          }
        }
      }
    }
    $chainIds = $ids('chain_id');
    $stepIds = $ids('step_id');
    if ($stepIds) {
      foreach ((array) $wpdb->get_results("SELECT id, chain_id, name FROM {$p}ppsgen_eca_chain_step WHERE id IN (" . implode(',', $stepIds) . ')', ARRAY_A) as $s) {
        $this->steps[(int) $s['id']] = ['name' => (string) $s['name'], 'chain_id' => (int) $s['chain_id']];
        $chainIds[] = (int) $s['chain_id'];
      }
    }
    $chainIds = array_values(array_unique(array_filter($chainIds)));
    if ($chainIds) {
      $this->chains = array_map('strval', array_column((array) $wpdb->get_results("SELECT id, name FROM {$p}ppsgen_eca_chains WHERE id IN (" . implode(',', $chainIds) . ')', ARRAY_A), 'name', 'id'));
      $model = FramePpsgen::getInstance()->getModule('eca')->getModel();
      $this->newsletters = method_exists($model, 'getNewsletterIds') ? array_map('intval', (array) $model->getNewsletterIds()) : [];
    }
    $flowIds = $ids('flow_id');
    if ($flowIds) {
      $this->flows = array_flip(array_map('intval', (array) $wpdb->get_col("SELECT id FROM {$p}ppsgen_eca_flow WHERE id IN (" . implode(',', $flowIds) . ')')));
    }
  }

  private static function gone(string $what, int $id): string
  {
    /* translators: 1: "Contact", "Campaign", "Step"…, 2: its id */
    return '<span class="cesRepGone" title="' . esc_attr__('Deleted', 'popup-by-supsystic') . '">' . esc_html(sprintf(__('%1$s #%2$d (deleted)', 'popup-by-supsystic'), $what, $id)) . '</span>';
  }

  /** name (if any) and email, linked to the contact card; no contact: the email as text */
  public function contact(int $id, string $email = ''): string
  {
    $c = $this->contacts[$id] ?? null;
    if (!$c) {
      if ($email !== '') {
        return '<span class="cesRepWho"><span class="cesRepMail cesRepMailOnly">' . esc_html($email) . '</span></span>';
      }
      return $id > 0 ? self::gone(__('Contact', 'popup-by-supsystic'), $id) : '<span class="cesDash">—</span>';
    }
    $mail = $c['email'] !== '' ? $c['email'] : $email;
    $name = trim($c['first_name'] . ' ' . $c['last_name']);
    $url = admin_url('admin.php?page=ppsgen&tab=contact_edit&id=' . $id);
    $title = $name !== '' ? $name : ($mail !== '' ? $mail : sprintf(__('Contact #%d', 'popup-by-supsystic'), $id));
    return '<a class="cesRepWho" href="' . esc_url($url) . '"><span class="cesRepName">' . esc_html($title) . '</span>'
      . ($name !== '' && $mail !== '' ? '<span class="cesRepMail">' . esc_html($mail) . '</span>' : '') . '</a>';
  }

  public function campaign(int $id): string
  {
    if ($id <= 0) {
      return '<span class="cesDash">—</span>';
    }
    if (!isset($this->chains[$id])) {
      return self::gone(__('Campaign', 'popup-by-supsystic'), $id);
    }
    $kind = in_array($id, $this->newsletters, true) ? __('Newsletter', 'popup-by-supsystic') : __('Automation', 'popup-by-supsystic');
    $name = $this->chains[$id] !== '' ? $this->chains[$id] : '#' . $id;
    return '<a class="cesRepLink" href="' . esc_url(admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . $id)) . '" title="' . esc_attr($kind . ': ' . $name) . '">' . esc_html($name) . '</a>';
  }

  /** the step in its automation, on its Contacts tab ($state: wait, sent, open, click…); a newsletter opens itself */
  public function step(int $id, string $state = ''): string
  {
    if ($id <= 0) {
      return '<span class="cesDash">—</span>';
    }
    $s = $this->steps[$id] ?? null;
    if (!$s || !isset($this->chains[$s['chain_id']])) {
      return self::gone(__('Step', 'popup-by-supsystic'), $id);
    }
    $url = 'admin.php?page=ppsgen&tab=eca_chain_edit&id=' . $s['chain_id'];
    if (!in_array($s['chain_id'], $this->newsletters, true)) {
      $url .= '&chain_edit_active_tab=steps&ces_step=' . $id . ($state !== '' ? '&ces_people=' . rawurlencode($state) : '');
    }
    $name = $s['name'] !== '' ? $s['name'] : '#' . $id;
    return '<a class="cesRepLink" href="' . esc_url(admin_url($url)) . '" title="' . esc_attr($name) . '">' . esc_html($name) . '</a>';
  }

  /** the flow's Flow Logs (its history stays after the flow is deleted) */
  public function flow(int $id): string
  {
    if ($id <= 0) {
      return '<span class="cesDash">—</span>';
    }
    $link = '<a class="cesRepLink" href="' . esc_url(admin_url('admin.php?page=ppsgen&tab=eca_flows_logs&filter_flow_id=' . $id)) . '" title="' . esc_attr__('Flow Logs', 'popup-by-supsystic') . '">#' . esc_html((string) $id) . '</a>';
    return isset($this->flows[$id]) ? $link : $link . ' <span class="cesRepGone">' . esc_html__('(deleted)', 'popup-by-supsystic') . '</span>';
  }

  /** a user agent in short: "Chrome 131 · Windows", "Safari 18 · iPhone", "Gmail image proxy"… (null = unknown) */
  public static function uaParts(string $ua): ?array
  {
    $ua = trim($ua);
    if ($ua === '') {
      return null;
    }
    // mail clients and proxies that fetch the open pixel or follow links themselves
    foreach (['GoogleImageProxy' => 'Gmail image proxy', 'YahooMailProxy' => 'Yahoo Mail proxy', 'Microsoft Outlook' => 'Outlook', 'ms-office' => 'Outlook', 'Thunderbird' => 'Thunderbird'] as $needle => $label) {
      if (stripos($ua, $needle) !== false) {
        return [$label, 'email-alt'];
      }
    }
    if (preg_match('/bot|crawl|spider|slurp|preview|scanner|python|curl|wget|headless/i', $ua)) {
      return [__('Bot or scanner', 'popup-by-supsystic'), 'shield'];
    }
    $os = '';
    $icon = 'desktop';
    if (stripos($ua, 'iPhone') !== false) {
      [$os, $icon] = ['iPhone', 'smartphone'];
    } elseif (stripos($ua, 'iPad') !== false) {
      [$os, $icon] = ['iPad', 'tablet'];
    } elseif (stripos($ua, 'Android') !== false) {
      [$os, $icon] = ['Android', stripos($ua, 'Mobile') !== false ? 'smartphone' : 'tablet'];
    } elseif (stripos($ua, 'CrOS') !== false) {
      $os = 'ChromeOS';
    } elseif (stripos($ua, 'Windows') !== false) {
      $os = 'Windows';
    } elseif (stripos($ua, 'Macintosh') !== false || stripos($ua, 'Mac OS X') !== false) {
      $os = 'Mac';
    } elseif (stripos($ua, 'Linux') !== false) {
      $os = 'Linux';
    }
    $browser = '';
    foreach ([
      '#Edg(?:e|A|iOS)?/(\d+)#' => 'Edge',
      '#(?:OPR|Opera)/(\d+)#' => 'Opera',
      '#SamsungBrowser/(\d+)#' => 'Samsung Internet',
      '#(?:Firefox|FxiOS)/(\d+)#' => 'Firefox',
      '#(?:CriOS|Chrome)/(\d+)#' => 'Chrome',
      '#Version/(\d+)[^ ]* (?:Mobile/\S+ )?Safari/#' => 'Safari',
    ] as $re => $name) {
      if (preg_match($re, $ua, $m)) {
        $browser = $name . ' ' . $m[1];
        break;
      }
    }
    if ($browser === '' && preg_match('#AppleWebKit/#', $ua) && ($os === 'Mac' || $os === 'iPhone' || $os === 'iPad')) {
      // WebKit with no browser name on Apple devices: the Mail app (or another app's web view)
      $browser = __('Apple Mail', 'popup-by-supsystic');
    }
    $text = trim($browser . ($browser !== '' && $os !== '' ? ' · ' : '') . $os);
    return $text !== '' ? [$text, $icon] : [__('Other', 'popup-by-supsystic'), 'admin-site-alt3'];
  }

  /** the short user agent with a device icon; the full one in the title */
  public static function ua(?string $ua): string
  {
    $parts = self::uaParts((string) $ua);
    if (!$parts) {
      return '<span class="cesDash">—</span>';
    }
    return '<span class="cesRepUa" title="' . esc_attr((string) $ua) . '"><i class="dashicons dashicons-' . esc_attr($parts[1]) . '" aria-hidden="true"></i>' . esc_html($parts[0]) . '</span>';
  }

  /** the event as an icon (an eye: opened, a mouse click: clicked); its words in the hint */
  public static function event(string $type, string $label): string
  {
    $svg = [
      'open' => '<path d="M1.5 12s3.8-7 10.5-7 10.5 7 10.5 7-3.8 7-10.5 7S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/>',
      'click' => '<path d="M9 9l5 12 1.8-5.2L21 14z"/><path d="M16.1 16.1l4.2 4.2"/><path d="M7.2 2.2l.8 2.9M5.1 8l-2.9-.8M14 4.1l-2.1 2.1M6.2 11.8l-2.1 2.1"/>',
    ][$type] ?? '';
    if ($svg === '') {
      return esc_html($label);
    }
    return '<span class="cesRepEv cesRepEv-' . esc_attr($type) . '" role="img" title="' . esc_attr($label) . '" aria-label="' . esc_attr($label) . '">'
      . '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $svg . '</svg></span>';
  }

  /** the IP with its country under it (GeoLite add-on, MaxMind in CES PRO, the database built into Free) */
  public static function ip(string $ip): string
  {
    $ip = trim($ip);
    if ($ip === '') {
      return '<span class="cesDash">—</span>';
    }
    $helper = class_exists('FramePpsgen') && FramePpsgen::getInstance() ? FramePpsgen::getInstance()->core('helper') : null;
    $country = $helper && method_exists($helper, 'getGeoLiteLocationLabelByIp') ? (string) $helper->getGeoLiteLocationLabelByIp($ip) : '';
    return '<span class="cesRepIp" title="' . esc_attr($ip . ($country !== '' ? ' · ' . $country : '')) . '"><span>' . esc_html($ip) . '</span>' . ($country !== '' ? '<small>' . esc_html($country) . '</small>' : '') . '</span>';
  }

  private static $wooOrders = [];

  /** the WooCommerce order of a row (false: none, or WooCommerce is off) */
  private static function wooOrder(string $source, string $externalId)
  {
    if ($source !== 'woocommerce' || !ctype_digit($externalId) || !function_exists('wc_get_order')) {
      return false;
    }
    if (!array_key_exists($externalId, self::$wooOrders)) {
      try {
        self::$wooOrders[$externalId] = wc_get_order((int) $externalId) ?: false;
      } catch (\Throwable $e) {
        self::$wooOrders[$externalId] = false;
      }
    }
    return self::$wooOrders[$externalId];
  }

  /** External ID: a WooCommerce order opens its admin page in a new tab; anything else stays text */
  public static function orderId(string $source, string $externalId): string
  {
    $order = self::wooOrder($source, $externalId);
    if ($order && method_exists($order, 'get_edit_order_url') && current_user_can('edit_shop_orders')) {
      return '<a class="cesRepLink cesRepOrder" href="' . esc_url($order->get_edit_order_url()) . '" target="_blank" rel="noopener" title="' . esc_attr__('Open the order in WooCommerce', 'popup-by-supsystic') . '">#' . esc_html($externalId) . '</a>';
    }
    return $externalId === '' ? '<span class="cesDash">—</span>' : '<span class="cesRepPlain">' . esc_html($externalId) . '</span>';
  }

  /** Product: each WooCommerce product opens its page on the site in a new tab (from the order, else by id or name) */
  public static function products(string $source, string $externalId, string $productId, string $names): string
  {
    $names = trim($names);
    if ($names === '') {
      return '<span class="cesDash">—</span>';
    }
    $items = [];
    $order = self::wooOrder($source, $externalId);
    if ($order) {
      foreach ($order->get_items() as $item) {
        $pid = method_exists($item, 'get_product_id') ? (int) $item->get_product_id() : 0;
        $items[] = [(string) $item->get_name(), $pid];
      }
    } elseif ($source === 'woocommerce' && function_exists('wc_get_product')) {
      global $wpdb;
      $byId = (int) $productId;
      foreach ($byId > 0 ? [$names] : array_map('trim', explode(',', $names)) as $name) {
        $pid = $byId > 0 ? $byId : (int) $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND post_title = %s LIMIT 1", $name));
        $items[] = [$name, $pid];
      }
    }
    if (!$items) {
      return '<span class="cesRepProducts" title="' . esc_attr($names) . '">' . esc_html($names) . '</span>';
    }
    $out = [];
    foreach ($items as [$name, $pid]) {
      $url = $pid > 0 && get_post_status($pid) === 'publish' ? get_permalink($pid) : '';
      $out[] = $url ? '<a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html($name) . '</a>' : esc_html($name);
    }
    return '<span class="cesRepProducts" title="' . esc_attr($names) . '">' . implode(', ', $out) . '</span>';
  }

  /** a clicked URL: opens in a new tab (http and https only) */
  public static function url(string $url): string
  {
    $url = trim($url);
    if ($url === '') {
      return '';
    }
    if (!preg_match('#^https?://#i', $url)) {
      return '<span class="cesRepUrl">' . esc_html($url) . '</span>';
    }
    $short = preg_replace('#^https?://(www\.)?#i', '', $url);
    return '<a class="cesRepUrl" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr($url) . '">' . esc_html($short) . '</a>';
  }
}
