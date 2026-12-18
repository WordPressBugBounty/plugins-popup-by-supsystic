<?php
if (!defined('ABSPATH')) {
  exit();
}
/** @var PpsgenListProvider[] $providers */
/** @var array $accounts */
/** @var array $log */
/** @var array $labels */
/** @var array $classicPopups CES popup id => [id, name, dest, tpl, design] */
/** @var array $classicLinks CES popup id => account id */
/** @var array $usedBy account id => [[id, name]] */
/** @var array $accountsByService canonical service key => [public account views] */
$popupEditUrl = static function (int $id): string {
  return admin_url('admin.php?page=ppsgen&tab=popup_edit&id=' . $id);
};
$dateFormat = get_option('date_format') . ' ' . get_option('time_format');
$badge = static function (PpsgenListProvider $provider): array {
  if ($provider->state() === 'closed') {
    return ['closed', __('Closed', 'popup-by-supsystic')];
  }
  if ($provider->state() === 'pro_locked') {
    return ['pro', __('PRO', 'popup-by-supsystic')];
  }
  if ($provider->unavailableReason() !== '') {
    return ['off', __('Plugin not active', 'popup-by-supsystic')];
  }
  if ($provider->state() === 'form_post') {
    return ['form', __('Form post', 'popup-by-supsystic')];
  }
  return $provider->isPro() ? ['ok', __('PRO · ready', 'popup-by-supsystic')] : ['ok', __('Ready', 'popup-by-supsystic')];
};
$groups = [
  'free' => ['title' => __('Included in CES', 'popup-by-supsystic'), 'items' => []],
  'pro' => ['title' => __('CES PRO', 'popup-by-supsystic'), 'items' => []],
  'closed' => ['title' => __('Closed services', 'popup-by-supsystic'), 'items' => []],
];
foreach ($providers as $provider) {
  $group = $provider->state() === 'closed' ? 'closed' : ($provider->isPro() ? 'pro' : 'free');
  $groups[$group]['items'][] = $provider;
}
?>
<div class="ppsgenModulePageTitleWrapper">
  <h2 class="ppsgenModulePageTitle">
    <span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span>
    <?php esc_html_e('Classic Popup integrations', 'popup-by-supsystic'); ?>
  </h2>
</div>
<div class="ppsgenIntg" data-ppsgen-intg>
  <p class="ppsgenIntgLead"><?php esc_html_e('The newsletter and CRM accounts of the popups moved from Classic Popup. Their keys came over from Classic Popup; under "Moved popups" you see which account each popup sends new subscribers to and can pick another one. Every subscriber is also kept in CES contacts, so nobody is lost if a service is down.', 'popup-by-supsystic'); ?></p>

  <section class="ppsgenCard ppsgenIntgCard">
    <h2><?php esc_html_e('Connect an account', 'popup-by-supsystic'); ?></h2>
    <form class="ppsgenIntgForm" data-ppsgen-intg-form autocomplete="off" novalidate>
      <label class="ppsgenIntgField">
        <span class="ppsgenIntgFieldLabel"><?php esc_html_e('Service', 'popup-by-supsystic'); ?></span>
        <select name="provider" data-ppsgen-intg-provider>
          <option value=""><?php esc_html_e('Choose a service…', 'popup-by-supsystic'); ?></option>
          <?php foreach ($groups as $groupKey => $group) { ?>
            <?php if (!$group['items']) {
              continue;
            } ?>
            <optgroup label="<?php echo esc_attr($group['title']); ?>">
              <?php foreach ($group['items'] as $provider) { ?>
                <?php
                list($badgeKey, $badgeText) = $badge($provider);
                $disabled = in_array($badgeKey, ['closed', 'pro', 'off'], true);
                ?>
                <option value="<?php echo esc_attr($provider->key()); ?>"<?php echo $disabled ? ' disabled' : ''; ?>><?php echo esc_html($provider->label() . ($disabled ? ' — ' . $badgeText : '')); ?></option>
              <?php } ?>
            </optgroup>
          <?php } ?>
        </select>
      </label>
      <p class="ppsgenMuted ppsgenIntgDesc" data-ppsgen-intg-desc></p>
      <div class="ppsgenIntgFields" data-ppsgen-intg-fields></div>
      <label class="ppsgenIntgField" data-ppsgen-intg-label-row hidden>
        <span class="ppsgenIntgFieldLabel"><?php esc_html_e('Name for this account', 'popup-by-supsystic'); ?></span>
        <input type="text" name="label" maxlength="100" placeholder="<?php esc_attr_e('For example: Main newsletter', 'popup-by-supsystic'); ?>">
      </label>
      <div class="ppsgenIntgActions">
        <button type="button" class="ppsgenBtnSecondary" data-ppsgen-intg-test disabled><?php esc_html_e('Test connection', 'popup-by-supsystic'); ?></button>
        <button type="submit" class="ppsgenBtnPrimary" data-ppsgen-intg-save disabled><?php esc_html_e('Save account', 'popup-by-supsystic'); ?></button>
        <span class="ppsgenIntgStatus" data-ppsgen-intg-status role="status" aria-live="polite"></span>
      </div>
      <div class="ppsgenIntgLists" data-ppsgen-intg-lists hidden></div>
    </form>
  </section>

  <section class="ppsgenCard ppsgenIntgCard">
    <h2><?php esc_html_e('Saved accounts', 'popup-by-supsystic'); ?></h2>
    <?php if (!$accounts) { ?>
      <p class="ppsgenEmpty"><?php esc_html_e('No accounts yet. Connect one above.', 'popup-by-supsystic'); ?></p>
    <?php } else { ?>
      <div class="ppsgenIntgTableWrap">
        <table class="ppsgenHomeTable ppsgenIntgTable">
          <thead>
            <tr>
              <th><?php esc_html_e('Name', 'popup-by-supsystic'); ?></th>
              <th><?php esc_html_e('Service', 'popup-by-supsystic'); ?></th>
              <th><?php esc_html_e('Details', 'popup-by-supsystic'); ?></th>
              <th><?php esc_html_e('Added', 'popup-by-supsystic'); ?></th>
              <th><span class="screen-reader-text"><?php esc_html_e('Actions', 'popup-by-supsystic'); ?></span></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($accounts as $account) { ?>
              <?php $provider = PpsgenListProviders::get($account['provider']); ?>
              <tr data-ppsgen-intg-account="<?php echo esc_attr((string) $account['id']); ?>">
                <td>
                  <strong><?php echo esc_html($account['label']); ?></strong>
                  <div class="ppsgenMuted">#<?php echo esc_html((string) $account['id']); ?></div>
                </td>
                <td>
                  <?php echo esc_html($account['provider_label']); ?>
                  <?php if ($provider && $provider->state() === 'closed') { ?>
                    <span class="ppsgenIntgBadge ppsgenIntgBadge-closed"><?php esc_html_e('Closed', 'popup-by-supsystic'); ?></span>
                  <?php } elseif ($provider && $provider->state() === 'pro_locked') { ?>
                    <span class="ppsgenIntgBadge ppsgenIntgBadge-pro"><?php esc_html_e('PRO', 'popup-by-supsystic'); ?></span>
                  <?php } ?>
                  <?php if (!$account['readable']) { ?>
                    <div class="ppsgenIntgWarn"><?php esc_html_e('Connect again: the saved keys can no longer be read.', 'popup-by-supsystic'); ?></div>
                  <?php } ?>
                </td>
                <td class="ppsgenIntgDetails">
                  <?php foreach ($account['details'] as $name => $value) { ?>
                    <div><span class="ppsgenMuted"><?php echo esc_html($name); ?>:</span> <?php echo esc_html($value); ?></div>
                  <?php } ?>
                  <?php if (!empty($usedBy[$account['id']])) { ?>
                    <?php
                    $users = $usedBy[$account['id']];
                    $shown = array_slice($users, 0, 5);
                    ?>
                    <div class="ppsgenIntgUsedBy">
                      <span class="ppsgenMuted"><?php esc_html_e('Used by:', 'popup-by-supsystic'); ?></span>
                      <?php foreach ($shown as $i => $user) { ?>
                        <a href="<?php echo esc_url($popupEditUrl((int) $user['id'])); ?>"><?php echo esc_html($user['name'] !== '' ? $user['name'] : '#' . $user['id']); ?></a><?php echo $i < count($shown) - 1 ? ', ' : ''; ?>
                      <?php } ?>
                      <?php if (count($users) > count($shown)) { ?>
                        <?php /* translators: %d: number of popups */ ?>
                        <span class="ppsgenMuted"><?php echo esc_html(sprintf(__('and %d more', 'popup-by-supsystic'), count($users) - count($shown))); ?></span>
                      <?php } ?>
                    </div>
                  <?php } ?>
                </td>
                <td><?php echo esc_html($account['created_at'] !== '' ? date_i18n($dateFormat, strtotime($account['created_at'] . ' UTC')) : ''); ?></td>
                <td class="ppsgenIntgRowActions">
                  <?php if ($provider && !in_array($provider->state(), ['closed', 'pro_locked'], true)) { ?>
                    <button type="button" class="ppsgenBtnSecondary ppsgenIntgSmallBtn" data-ppsgen-intg-action="test" data-id="<?php echo esc_attr((string) $account['id']); ?>"><?php esc_html_e('Test', 'popup-by-supsystic'); ?></button>
                    <?php if (!empty($provider->supports()['lists']) || !empty($provider->supports()['tags'])) { ?>
                      <button type="button" class="ppsgenBtnSecondary ppsgenIntgSmallBtn" data-ppsgen-intg-action="lists" data-id="<?php echo esc_attr((string) $account['id']); ?>"><?php esc_html_e('Lists', 'popup-by-supsystic'); ?></button>
                    <?php } ?>
                  <?php } ?>
                  <button type="button" class="ppsgenBtnSecondary ppsgenIntgSmallBtn ppsgenIntgDanger" data-ppsgen-intg-action="delete" data-id="<?php echo esc_attr((string) $account['id']); ?>"><?php esc_html_e('Delete', 'popup-by-supsystic'); ?></button>
                </td>
              </tr>
              <tr class="ppsgenIntgRowResult" data-ppsgen-intg-result="<?php echo esc_attr((string) $account['id']); ?>" hidden>
                <td colspan="5"></td>
              </tr>
            <?php } ?>
          </tbody>
        </table>
      </div>
    <?php } ?>
  </section>

  <?php if ($classicPopups) { ?>
    <section class="ppsgenCard ppsgenIntgCard">
      <h2><?php esc_html_e('Moved popups', 'popup-by-supsystic'); ?></h2>
      <p class="ppsgenMuted"><?php esc_html_e('The account each popup sends new subscribers to. The lists and the other subscribe settings stay in the popup.', 'popup-by-supsystic'); ?></p>
      <div class="ppsgenIntgTableWrap">
        <table class="ppsgenHomeTable ppsgenIntgTable ppsgenIntgMovedTable">
          <thead>
            <tr>
              <th><?php esc_html_e('Popup', 'popup-by-supsystic'); ?></th>
              <th><?php esc_html_e('Service', 'popup-by-supsystic'); ?></th>
              <th><?php esc_html_e('Sends with', 'popup-by-supsystic'); ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($classicPopups as $item) { ?>
              <?php
              $provider = PpsgenListProviders::get($item['dest']);
              $choices = $provider ? ($accountsByService[PpsgenListProviders::canonicalKey($provider->key())] ?? []) : [];
              $current = (int) ($classicLinks[$item['id']] ?? 0);
              $locked = !$provider || in_array($provider->state(), ['closed', 'pro_locked'], true);
              ?>
              <tr>
                <td>
                  <a href="<?php echo esc_url($popupEditUrl((int) $item['id'])); ?>"><strong><?php echo esc_html($item['name'] !== '' ? $item['name'] : '#' . $item['id']); ?></strong></a>
                  <div class="ppsgenMuted">#<?php echo esc_html((string) $item['id']); ?></div>
                </td>
                <td>
                  <?php echo esc_html($provider ? $provider->label() : $item['dest']); ?>
                  <?php if ($provider && $provider->state() === 'pro_locked') { ?>
                    <span class="ppsgenIntgBadge ppsgenIntgBadge-pro"><?php esc_html_e('PRO', 'popup-by-supsystic'); ?></span>
                  <?php } ?>
                </td>
                <td>
                  <?php if ($locked) { ?>
                    <span class="ppsgenMuted"><?php echo esc_html($provider && $provider->state() === 'pro_locked' ? __('Works with CES PRO; the keys from Classic Popup are kept.', 'popup-by-supsystic') : __('Keys from Classic Popup', 'popup-by-supsystic')); ?></span>
                  <?php } else { ?>
                    <select data-ppsgen-intg-link="<?php echo esc_attr((string) $item['id']); ?>" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: popup name */ __('Account for %s', 'popup-by-supsystic'), $item['name'])); ?>">
                      <option value="0"<?php selected($current, 0); ?>><?php esc_html_e('Keys from Classic Popup', 'popup-by-supsystic'); ?></option>
                      <?php foreach ($choices as $choice) { ?>
                        <option value="<?php echo esc_attr((string) $choice['id']); ?>"<?php selected($current, (int) $choice['id']); ?>><?php echo esc_html($choice['label'] . ' (#' . $choice['id'] . ')'); ?></option>
                      <?php } ?>
                    </select>
                    <span class="ppsgenIntgStatus" data-ppsgen-intg-link-status="<?php echo esc_attr((string) $item['id']); ?>" role="status" aria-live="polite"></span>
                  <?php } ?>
                </td>
              </tr>
            <?php } ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php } ?>

  <section class="ppsgenCard ppsgenIntgCard">
    <h2><?php esc_html_e('Services', 'popup-by-supsystic'); ?></h2>
    <?php foreach ($groups as $groupKey => $group) { ?>
      <?php if (!$group['items']) {
        continue;
      } ?>
      <h3 class="ppsgenIntgGroupTitle"><?php echo esc_html($group['title']); ?></h3>
      <?php if ($groupKey === 'closed') { ?>
        <p class="ppsgenMuted"><?php esc_html_e('These services no longer work. Popups and forms that used them keep saving subscribers to CES contacts; choose another service for them.', 'popup-by-supsystic'); ?></p>
      <?php } ?>
      <ul class="ppsgenIntgServices">
        <?php foreach ($group['items'] as $provider) { ?>
          <?php list($badgeKey, $badgeText) = $badge($provider); ?>
          <li class="ppsgenIntgService ppsgenIntgService-<?php echo esc_attr($badgeKey); ?>">
            <div class="ppsgenIntgServiceHead">
              <strong><?php echo esc_html($provider->label()); ?></strong>
              <span class="ppsgenIntgBadge ppsgenIntgBadge-<?php echo esc_attr($badgeKey); ?>"><?php echo esc_html($badgeText); ?></span>
            </div>
            <div class="ppsgenMuted"><?php echo esc_html($provider->unavailableReason() !== '' ? $provider->unavailableReason() : $provider->description()); ?></div>
          </li>
        <?php } ?>
      </ul>
    <?php } ?>
    <?php if (!empty($groups['pro']['items']) && $groups['pro']['items'][0]->state() === 'pro_locked') { ?>
      <?php require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/pro_offer.php'; ?>
      <p class="ppsgenIntgPro"><a class="ppsgenBtnPrimary" href="<?php echo esc_url(CesProOfferPpsgen::landingUrl('general', 'integrations', 'integrations')); ?>" target="_blank" rel="noopener noreferrer" data-ces-pro="integrations" data-ces-pro-screen="integrations"><?php echo esc_html(ppsgen_pro_cta_text()); ?></a></p>
    <?php } ?>
  </section>

  <?php if ($log) { ?>
    <section class="ppsgenCard ppsgenIntgCard">
      <h2><?php esc_html_e('Recent sends', 'popup-by-supsystic'); ?></h2>
      <div class="ppsgenIntgTableWrap">
        <table class="ppsgenHomeTable ppsgenIntgTable">
          <thead>
            <tr>
              <th><?php esc_html_e('When', 'popup-by-supsystic'); ?></th>
              <th><?php esc_html_e('Service', 'popup-by-supsystic'); ?></th>
              <th><?php esc_html_e('Contact', 'popup-by-supsystic'); ?></th>
              <th><?php esc_html_e('Result', 'popup-by-supsystic'); ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($log as $entry) { ?>
              <?php if (!is_array($entry)) {
                continue;
              } ?>
              <tr>
                <td><?php echo esc_html(date_i18n($dateFormat, (int) ($entry['time'] ?? 0))); ?></td>
                <td><?php echo esc_html(isset($labels[$entry['provider'] ?? '']) ? $labels[$entry['provider']] : (string) ($entry['provider'] ?? '')); ?></td>
                <td><?php echo esc_html((string) ($entry['email'] ?? '')); ?></td>
                <td>
                  <span class="ppsgenIntgBadge ppsgenIntgBadge-<?php echo !empty($entry['ok']) ? 'ok' : 'closed'; ?>"><?php echo esc_html((string) ($entry['status'] ?? '')); ?></span>
                  <?php if (!empty($entry['error'])) { ?>
                    <div class="ppsgenMuted"><?php echo esc_html((string) $entry['error']); ?></div>
                  <?php } ?>
                </td>
              </tr>
            <?php } ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php } ?>
</div>
