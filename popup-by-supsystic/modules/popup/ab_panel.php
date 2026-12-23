<?php
if (!defined('ABSPATH')) {
  exit();
}

/**
 * Cd: the A/B card of a popup's Stats tab (free and PRO Stats templates). On the main popup: the switch, its
 * variants with their split, views, conversion and the difference to the main popup, "use this one" and "pick the
 * winner"; on a variant: which popup it belongs to. Classic popups keep the Classic A/B block.
 */
if (!function_exists('ppsgen_ab_panel_first')) {
  /** The card for the place over the Stats: only while there is a test ('' = it stays under the numbers) */
  function ppsgen_ab_panel_first(int $objId, string $kind = 'popup'): string
  {
    require_once __DIR__ . '/ab.php';
    if (!CesAbPpsgen::active($objId, $kind)) {
      return '';
    }
    $html = ppsgen_popup_ab_panel_html($objId, $kind);
    CesAbPpsgen::$shown[$kind . $objId] = true;
    return $html;
  }
}

if (!function_exists('ppsgen_popup_ab_panel_html')) {
  function ppsgen_popup_ab_panel_html(int $objId, string $kind = 'popup'): string
  {
    require_once __DIR__ . '/ab.php';
    if (!empty(CesAbPpsgen::$shown[$kind . $objId])) {
      return '';
    }
    global $wpdb;
    $isForm = $kind === 'form';
    $table = $wpdb->prefix . ($isForm ? 'ppsgen_forms' : 'ppsgen_popups');
    $name = static function ($id) use ($wpdb, $table) {
      return (string) $wpdb->get_var($wpdb->prepare("SELECT name FROM {$table} WHERE id = %d", $id));
    };
    $edit = static function ($id) use ($isForm) {
      return admin_url('admin.php?page=ppsgen&tab=' . ($isForm ? 'form_edit' : 'popup_edit') . '&id=' . (int) $id);
    };
    // popups moved from Classic keep the Classic A/B block
    $settings = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT settings FROM {$table} WHERE id = %d", $objId)), true);
    if (!$isForm && ($settings['layout'] ?? '') === 'classic') {
      return '';
    }
    $baseId = CesAbPpsgen::baseOf($objId, $kind);
    ob_start();
    if ($baseId) { ?>
      <section class="cesAb cesAbVariantNote">
        <span class="dashicons dashicons-randomize" aria-hidden="true"></span>
        <div>
          <b><?php echo $isForm ? esc_html__('This form is an A/B variant', 'popup-by-supsystic') : esc_html__('This popup is an A/B variant', 'popup-by-supsystic'); ?></b>
          <span><?php echo esc_html(sprintf($isForm ? __('Part of the visitors of “%s” get this form instead, wherever that form shows. This one stays Off.', 'popup-by-supsystic') : __('Part of the visitors of “%s” see this look instead. Where and when it shows come from that popup; this one stays Off.', 'popup-by-supsystic'), $name($baseId))); ?></span>
        </div>
        <a class="ppsgenBtnSecondary" href="<?php echo esc_url($edit($baseId) . '&obj_edit_active_tab=' . ($isForm ? 'submits' : 'stats')); ?>"><?php esc_html_e('Open the test', 'popup-by-supsystic'); ?></a>
      </section>
      <?php
      return (string) ob_get_clean();
    }
    $available = CesAbPpsgen::available();
    $c = CesAbPpsgen::config($objId, $kind);
    if ($available) {
      CesAbPpsgen::decide($objId, $kind);
      $c = CesAbPpsgen::config($objId, $kind);
    }
    $pool = $c['variants'] ? CesAbPpsgen::pool($objId, $c, $kind) : [$objId];
    $goal = $c['variants'] ? CesAbPpsgen::goal($objId, $kind) : 'any';
    $rows = [];
    foreach ($pool as $i => $id) {
      $rows[$id] = CesAbPpsgen::stats($id, $kind, $goal) + ['label' => $i === 0 ? ($isForm ? __('Main form', 'popup-by-supsystic') : __('Main popup', 'popup-by-supsystic')) : sprintf(__('Variant %s', 'popup-by-supsystic'), chr(ord('A') + $i)), 'name' => $name($id), 'weight' => (int) ($c['weights'][$id] ?? 100)];
    }
    $totalW = array_sum(array_map(static function ($r) {
      return max(0, $r['weight']);
    }, $rows)) ?: 1;
    $main = $rows[$objId];
    $best = $c['variants'] ? CesAbPpsgen::winner($objId, $c, $kind) : 0;
    ?>
    <section class="cesAb" data-obj="<?php echo esc_attr((string) $objId); ?>" data-mod="<?php echo esc_attr($isForm ? 'form' : 'popup'); ?>">
      <div class="cesAbHead">
        <span class="cesAbIco dashicons dashicons-randomize" aria-hidden="true"></span>
        <div class="cesAbTitle">
          <b><?php esc_html_e('A/B test', 'popup-by-supsystic'); ?><?php if (!$available) { ?> <span class="cesProChip">PRO</span><?php } ?></b>
          <span><?php echo $isForm ? esc_html__('Show up to 3 other versions of this form to part of its visitors and keep the one that gets the most sends. Each visitor keeps the one they got.', 'popup-by-supsystic') : esc_html__('Show up to 3 other looks of this popup to part of its visitors and keep the one that converts best. Each visitor keeps the look they got.', 'popup-by-supsystic'); ?></span>
        </div>
        <?php if ($available && $c['variants']) { ?>
          <label class="cesLive cesAbOn"><input type="checkbox" class="cesAbOnInput"<?php checked($c['on']); ?>><i></i><span><?php echo $c['on'] ? esc_html__('Running', 'popup-by-supsystic') : esc_html__('Paused', 'popup-by-supsystic'); ?></span></label>
        <?php } ?>
      </div>
      <?php if (!$available) { ?>
        <?php // Free: the button is there, a click opens the PRO window (CES 2.3.0, no dead end) ?>
        <button type="button" class="ppsgenSaveBtn cesAbTry" data-ces-pro="ab_test" data-ces-pro-screen="<?php echo esc_attr($isForm ? 'form_stats' : 'popup_stats'); ?>"><span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e('Add a variant', 'popup-by-supsystic'); ?><span class="cesProChip">PRO</span></button>
        <p class="cesAbNote"><?php esc_html_e('A/B tests come with CES PRO. Everything else on this page stays free.', 'popup-by-supsystic'); ?></p>
      <?php } elseif (!$c['variants']) { ?>
        <button type="button" class="ppsgenSaveBtn cesAbAdd"><span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e('Add a variant', 'popup-by-supsystic'); ?></button>
        <p class="cesAbNote"><?php echo $isForm ? esc_html__('A variant starts as a copy of this form: change its fields, texts or look, the test starts at once.', 'popup-by-supsystic') : esc_html__('A variant starts as a copy of this popup: change its look or texts, the test starts at once.', 'popup-by-supsystic'); ?></p>
      <?php } else { ?>
        <?php if ($c['winner']) { ?>
          <p class="cesAbWinnerNote"><span class="dashicons dashicons-awards"></span><?php echo esc_html(sprintf(__('All visitors now see “%s”.', 'popup-by-supsystic'), $rows[$c['winner']]['label'] ?? '')); ?> <button type="button" class="cesAbBack"><?php esc_html_e('Back to the split', 'popup-by-supsystic'); ?></button></p>
        <?php } ?>
        <table class="cesAbTable">
          <thead><tr>
            <th><?php esc_html_e('Look', 'popup-by-supsystic'); ?></th>
            <th><?php esc_html_e('Traffic', 'popup-by-supsystic'); ?></th>
            <th><?php esc_html_e('Seen', 'popup-by-supsystic'); ?></th>
            <th><?php echo $isForm ? esc_html__('Sent', 'popup-by-supsystic') : ($goal === 'any' ? esc_html__('Clicked or sent', 'popup-by-supsystic') : esc_html(CesGoalPpsgen::label($goal))); ?></th>
            <th><?php esc_html_e('Conversion', 'popup-by-supsystic'); ?></th>
            <th></th>
          </tr></thead>
          <tbody>
          <?php foreach ($rows as $id => $r) {
            $diff = $id !== $objId && $main['conv'] > 0 ? ($r['conv'] - $main['conv']) / $main['conv'] * 100 : null;
            ?>
            <tr class="<?php echo $c['winner'] === $id || (!$c['winner'] && $best === $id) ? 'cesAbBest' : ''; ?>">
              <td>
                <b><?php echo esc_html($r['label']); ?></b>
                <a href="<?php echo esc_url($edit($id)); ?>"><?php echo esc_html($r['name']); ?></a>
              </td>
              <td><span class="cesAbW"><input type="number" min="0" max="100" class="cesAbWeight" data-id="<?php echo esc_attr((string) $id); ?>" value="<?php echo esc_attr((string) $r['weight']); ?>"><small><?php echo esc_html(round(max(0, $r['weight']) / $totalW * 100) . '%'); ?></small></span></td>
              <td><?php echo esc_html(number_format_i18n($r['base'])); ?></td>
              <td><?php echo esc_html(number_format_i18n($r['acted'])); ?></td>
              <td>
                <b><?php echo esc_html(number_format_i18n($r['conv'] * 100, 1) . '%'); ?></b>
                <?php if ($diff !== null) { ?><small class="<?php echo $diff >= 0 ? 'cesAbUp' : 'cesAbDown'; ?>"><?php echo esc_html(($diff >= 0 ? '+' : '') . number_format_i18n($diff, 0) . '%'); ?></small><?php } ?>
                <?php if (!$c['winner'] && $best === $id) { ?><span class="cesAbBadge"><?php esc_html_e('Winner', 'popup-by-supsystic'); ?></span><?php } ?>
              </td>
              <td class="cesAbActs">
                <?php if ($c['winner'] !== $id) { ?><button type="button" class="cesAbUse" data-id="<?php echo esc_attr((string) $id); ?>"><?php esc_html_e('Use this one', 'popup-by-supsystic'); ?></button><?php } ?>
                <?php if ($id !== $objId) { ?><button type="button" class="cesAbRemove" data-id="<?php echo esc_attr((string) $id); ?>" title="<?php esc_attr_e('Take out of the test', 'popup-by-supsystic'); ?>" aria-label="<?php esc_attr_e('Take out of the test', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-no-alt"></span></button><?php } ?>
              </td>
            </tr>
          <?php } ?>
          </tbody>
        </table>
        <?php if ($goal !== 'any') { ?>
          <p class="cesAbNote"><?php
          /* translators: 1: the goal of the popup, "Form sent", 2: a date */
          echo esc_html(sprintf(__('The winner is chosen by the goal of the popup: %1$s. People are counted since %2$s.', 'popup-by-supsystic'), CesGoalPpsgen::label($goal), mysql2date((string) get_option('date_format'), CesStatsPpsgen::since()))); ?></p>
        <?php } ?>
        <div class="cesAbFoot">
          <label class="cesAbAuto"><input type="checkbox" class="cesAbAutoInput"<?php checked($c['auto']); ?>> <?php echo esc_html(sprintf(__('Pick the winner by itself: when each look has %s views and one converts clearly better (95%%), it gets all the traffic', 'popup-by-supsystic'), number_format_i18n($c['min']))); ?></label>
          <span class="cesAbBtns">
            <?php if (count($c['variants']) < CesAbPpsgen::MAX_VARIANTS) { ?><button type="button" class="ppsgenBtnSecondary cesAbAdd"><?php esc_html_e('Add a variant', 'popup-by-supsystic'); ?></button><?php } ?>
            <button type="button" class="ppsgenSaveBtn cesAbSave"><?php esc_html_e('Save test', 'popup-by-supsystic'); ?></button>
          </span>
        </div>
      <?php } ?>
    </section>
    <?php
    return (string) ob_get_clean();
  }
}
