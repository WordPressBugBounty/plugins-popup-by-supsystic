<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * CES 2.3.0 popup Stats: the path from a view to an action, and where / on what people act.
 * Read only, from the numbers the Stats tab already has (view counters and the popup's entries).
 * Used by the free and the PRO Stats templates.
 */
if (!function_exists('ppsgen_popup_stats_insights_html')) {
  function ppsgen_popup_stats_insights_html(array $stats, array $submits, int $actionCount, int $submitCount, int $popupId = 0): string
  {
    // the popup being edited (templates that do not pass it yet: the Stats tab's own id)
    if ($popupId <= 0 && is_admin()) {
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only
      $popupId = sanitize_key(wp_unslash($_GET['tab'] ?? '')) === 'popup_edit' ? absint($_GET['id'] ?? 0) : 0;
    }
    // CES 2.3.0: the orders it brought (modules/eca/revenue.php)
    $sales = ['orders' => 0, 'value' => 0.0, 'currency' => ''];
    if ($popupId > 0 && defined('PPSGEN_PLUGIN_DIR') && is_readable(PPSGEN_PLUGIN_DIR . 'modules/eca/revenue.php')) {
      require_once PPSGEN_PLUGIN_DIR . 'modules/eca/revenue.php';
      $sales = CesRevenuePpsgen::forPopup($popupId);
    }
    $views = (int) ($stats['total_views'] ?? 0);
    $unique = (int) ($stats['unique_views'] ?? 0);
    // CES 2.3.2: showings with an action (several in one showing count once), when the tab has them
    $acted = isset($stats['conversions']) ? (int) $stats['conversions'] : $actionCount + $submitCount;
    if (!$views && !$acted) {
      return '';
    }
    $pct = static function (int $part, int $whole): string {
      return $whole > 0 ? number_format_i18n(round($part / $whole * 100, 1), 1) . '%' : '—';
    };
    $steps = [
      ['label' => __('Seen', 'popup-by-supsystic'), 'value' => $views, 'note' => ''],
      ['label' => __('Seen by different people', 'popup-by-supsystic'), 'value' => $unique, 'note' => $pct($unique, $views)],
      ['label' => __('Clicked or sent', 'popup-by-supsystic'), 'value' => $acted, 'note' => $pct($acted, $unique ?: $views)],
      ['label' => __('Sent the form', 'popup-by-supsystic'), 'value' => $submitCount, 'note' => $pct($submitCount, $unique ?: $views)],
    ];
    if ($sales['orders'] > 0) {
      $steps[] = ['label' => __('Bought', 'popup-by-supsystic'), 'value' => (int) $sales['orders'], 'note' => $pct((int) $sales['orders'], $submitCount ?: ($unique ?: $views)), 'sale' => true];
    }
    $top = max(1, $views, $unique, $acted);

    // devices and pages of the entries (an entry = a click or a form sent)
    $devices = ['desktop' => 0, 'mobile' => 0, 'tablet' => 0];
    $pages = [];
    foreach ($submits as $s) {
      // stored as pc / mobile / tablet (older rows may hold a raw user agent)
      $ua = strtolower((string) ($s['user_agent'] ?? ''));
      if ($ua === 'pc' || $ua === 'mobile' || $ua === 'tablet') {
        $devices[$ua === 'pc' ? 'desktop' : $ua]++;
      } elseif ($ua !== '') {
        if (preg_match('/ipad|tablet|kindle|silk|(android(?!.*mobile))/', $ua)) {
          $devices['tablet']++;
        } elseif (preg_match('/mobi|iphone|ipod|android|phone/', $ua)) {
          $devices['mobile']++;
        } else {
          $devices['desktop']++;
        }
      }
      $url = (string) ($s['url'] ?? '');
      if ($url !== '') {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $path = $path === '' ? '/' : $path;
        $pages[$path] = ($pages[$path] ?? 0) + 1;
      }
    }
    arsort($pages);
    $pages = array_slice($pages, 0, 5, true);
    // CES 2.3.2: counted over all entries in SQL (getPopupEntriesBy); $submits may be only the newest
    if (isset($stats['devices'], $stats['pages'])) {
      $devices = ['desktop' => (int) ($stats['devices']['pc'] ?? 0), 'mobile' => (int) ($stats['devices']['mobile'] ?? 0), 'tablet' => (int) ($stats['devices']['tablet'] ?? 0)];
      $pages = $stats['pages'];
    }
    $devTotal = array_sum($devices);
    $pageTop = $pages ? max($pages) : 1;
    $devNames = ['desktop' => __('Desktop', 'popup-by-supsystic'), 'mobile' => __('Phone', 'popup-by-supsystic'), 'tablet' => __('Tablet', 'popup-by-supsystic')];
    $devIcons = ['desktop' => 'dashicons-desktop', 'mobile' => 'dashicons-smartphone', 'tablet' => 'dashicons-tablet'];

    ob_start(); ?>
    <div class="cesInsights">
      <section class="cesInsight cesFunnel">
        <h4><?php echo esc_html($sales['orders'] > 0 ? __('From a view to a sale', 'popup-by-supsystic') : __('From a view to an action', 'popup-by-supsystic')); ?></h4>
        <?php foreach ($steps as $st) { ?>
          <div class="cesFunnelRow<?php echo !empty($st['sale']) ? ' cesFunnelSale' : ''; ?>">
            <span class="cesFunnelLabel"><?php echo esc_html($st['label']); ?></span>
            <span class="cesFunnelBar"><?php if ($st['value'] > 0) { ?><i style="width: <?php echo esc_attr((string) max(2, round($st['value'] / $top * 100))); ?>%"></i><?php } ?></span>
            <b><?php echo esc_html(number_format_i18n($st['value'])); ?></b>
            <small><?php echo esc_html($st['note']); ?></small>
          </div>
        <?php } ?>
        <?php if ($sales['orders'] > 0) { ?>
          <p class="cesFunnelRevenue"><b><?php echo esc_html(CesRevenuePpsgen::money((float) $sales['value'], (string) $sales['currency'])); ?></b>
            <?php echo esc_html(sprintf(_n('from %s order', 'from %s orders', (int) $sales['orders'], 'popup-by-supsystic'), number_format_i18n((int) $sales['orders']))); ?>
            <small><?php echo esc_html(sprintf(__('Paid or completed orders within %d days after the person sent this popup\'s form. Each order in Reports › Conversions.', 'popup-by-supsystic'), CesRevenuePpsgen::WINDOW_DAYS)); ?></small></p>
        <?php } ?>
      </section>
      <?php if ($devTotal) { ?>
      <section class="cesInsight">
        <h4><?php esc_html_e('Devices', 'popup-by-supsystic'); ?></h4>
        <?php foreach ($devices as $k => $n) { ?>
          <div class="cesShareRow">
            <span class="dashicons <?php echo esc_attr($devIcons[$k]); ?>" aria-hidden="true"></span>
            <span class="cesShareLabel"><?php echo esc_html($devNames[$k]); ?></span>
            <span class="cesFunnelBar"><i style="width: <?php echo esc_attr((string) round($n / $devTotal * 100)); ?>%"></i></span>
            <b><?php echo esc_html($pct($n, $devTotal)); ?></b>
          </div>
        <?php } ?>
      </section>
      <?php } ?>
      <?php if ($pages) { ?>
      <section class="cesInsight">
        <h4><?php esc_html_e('Top pages', 'popup-by-supsystic'); ?></h4>
        <?php foreach ($pages as $path => $n) { ?>
          <div class="cesShareRow cesPageRow">
            <span class="cesShareLabel" title="<?php echo esc_attr($path); ?>"><?php echo esc_html($path); ?></span>
            <span class="cesFunnelBar"><i style="width: <?php echo esc_attr((string) round($n / $pageTop * 100)); ?>%"></i></span>
            <b><?php echo esc_html(number_format_i18n($n)); ?></b>
          </div>
        <?php } ?>
      </section>
      <?php } ?>
    </div>
    <?php
    return (string) ob_get_clean();
  }
}
