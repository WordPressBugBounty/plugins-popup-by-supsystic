<?php
// Settings page in the modern Supsystic look (the same as Contact Form Classic): a page head and cards. The fields are
// printed exactly as before (same names, values, ids, data-connect rows, the popup groups and the export button), only
// grouped into cards.
$ppsSettingsCards = [
  'mail' => [
    'icon' => 'fa-paper-plane',
    'title' => __('Sending emails', PPS_LANG_CODE),
    'desc' => __('How your site sends the emails of your popups (subscriptions, confirmations).', PPS_LANG_CODE),
    'opts' => ['mail_send_engine', 'smtp_host', 'smtp_login', 'smtp_pass', 'smtp_port', 'smtp_secure', 'sendmail_path', 'disable_email_html_type'],
  ],
  'protect' => [
    'icon' => 'fa-shield',
    'title' => __('Protection and access', PPS_LANG_CODE),
    'desc' => __('Spam protection of the subscribe forms and who can work with the plugin.', PPS_LANG_CODE),
    'opts' => ['disable_subscribe_ip_antispam', 'enable_spam_filter', 'access_roles'],
  ],
  'editor' => [
    'icon' => 'fa-sliders',
    'title' => __('Editor and speed', PPS_LANG_CODE),
    'desc' => __('How the popup editor saves and how the plugin files load on your pages.', PPS_LANG_CODE),
    'opts' => ['disable_autosave', 'foot_assets', 'disable_wp_footer_fix'],
  ],
];
$ppsSettingsCardOf = [];
foreach ($ppsSettingsCards as $ppsCardKey => $ppsCard) {
  foreach ($ppsCard['opts'] as $ppsOptKey) {
    $ppsSettingsCardOf[$ppsOptKey] = $ppsCardKey;
  }
}
// Options added by other modules (optionsDefine filter) get a card of their own
$ppsSettingsCards['more'] = [
  'icon' => 'fa-cog',
  'title' => __('More settings', PPS_LANG_CODE),
  'desc' => '',
  'opts' => [],
];
$ppsSettingsRows = [];
foreach ($this->options as $optCatKey => $optCatData) {
  if (empty($optCatData['opts'])) {
    continue;
  }
  foreach ($optCatData['opts'] as $optKey => $opt) {
    if (empty($opt['html'])) {
      continue;
    }
    $ppsSettingsRows[isset($ppsSettingsCardOf[$optKey]) ? $ppsSettingsCardOf[$optKey] : 'more'][$optKey] = $opt;
  }
}
// Rows keep the order of the card lists
foreach ($ppsSettingsCards as $ppsCardKey => $ppsCard) {
  if (!empty($ppsCard['opts']) && !empty($ppsSettingsRows[$ppsCardKey])) {
    $ppsOrdered = [];
    foreach ($ppsCard['opts'] as $ppsOptKey) {
      if (isset($ppsSettingsRows[$ppsCardKey][$ppsOptKey])) {
        $ppsOrdered[$ppsOptKey] = $ppsSettingsRows[$ppsCardKey][$ppsOptKey];
      }
    }
    $ppsSettingsRows[$ppsCardKey] = $ppsOrdered + $ppsSettingsRows[$ppsCardKey];
  }
}
$ppsSettingsColumns = [['mail'], ['protect', 'editor', 'more', 'groups']];
?>
<section class="supsystic-bar pps-settings-bar">
  <div class="pps-page-head">
    <span class="pps-page-head-icon"><i class="fa fa-cogs" aria-hidden="true"></i></span>
    <div>
      <h2><?php _e('Settings', PPS_LANG_CODE); ?></h2>
      <p><?php _e('These options apply to all your popups.', PPS_LANG_CODE); ?></p>
    </div>
    <ul class="supsystic-bar-controls pps-page-head-actions">
      <li title="<?php _e('Save all options', PPS_LANG_CODE); ?>">
        <button class="button button-primary pps-ui-main" id="ppsSettingsSaveBtn" data-toolbar-button>
          <i class="fa fa-fw fa-save"></i>
          <?php _e('Save', PPS_LANG_CODE); ?>
        </button>
      </li>
    </ul>
  </div>
</section>
<section>
  <form id="ppsSettingsForm" class="ppsInputsWithDescrForm pps-settings-form">
    <div class="supsystic-item supsystic-panel">
      <div id="containerWrapper" class="pps-settings-grid">
        <?php foreach ($ppsSettingsColumns as $ppsColumn) { ?>
        <div class="pps-settings-col">
          <?php foreach ($ppsColumn as $ppsCardKey) { ?>
          <?php if ($ppsCardKey === 'groups') { ?>
          <div class="pps-card pps-settings-card" data-pps-card="groups">
            <div class="pps-card-head">
              <span class="pps-card-icon"><i class="fa fa-folder-open" aria-hidden="true"></i></span>
              <div>
                <h3><?php _e('Popup Groups', PPS_LANG_CODE); ?></h3>
                <p><?php _e('Group your popups to find them faster in the list.', PPS_LANG_CODE); ?></p>
              </div>
            </div>
            <table class="form-table">
              <tr>
                <th scope="row">
                  <span class="pps-set-label"><?php _e('Popup Groups', PPS_LANG_CODE); ?></span>
                  <i class="fa fa-question supsystic-tooltip" title="<?php echo esc_attr__('Here you can create popup groups.', PPS_LANG_CODE); ?>"></i>
                </th>
                <td>
                  <input type="text" class="newPopupGroupInput" id="newPopupGroupInput" placeholder="<?php echo esc_attr__('Select new group title', PPS_LANG_CODE); ?>">
                  <div class="newPopupGroupAddBtn button button-primary"><?php _e('Add', PPS_LANG_CODE); ?></div>
                  <div class="popupGroupDivWrapper" style="margin-top:15px;">
                    <div class="popupGroupDivExample popupGroupDiv button button-primary" title="Remove group" style="margin-right:15px;">
                      <input type="hidden" disabled class="popupGroupDivTitleInput" name="opt_values[groups][]" value="Group">
                      <span class="popupGroupDivRemove"> <i class="fa fa-xmark"></i></span>
                      <span class="popupGroupDivTitle"> Group</span>
                    </div>
                    <?php if (!empty($this->options['general']['opts']['groups']['value'])) { ?>
                    <?php foreach ($this->options['general']['opts']['groups']['value'] as $group) { ?>
                    <div class="popupGroupDiv button button-primary" title="Remove group" style="margin-right:15px;">
                      <input type="hidden" class="popupGroupDivTitleInput" name="opt_values[groups][]" value="<?php echo viewPps::ksesString($group); ?>">
                      <span class="popupGroupDivRemove"> <i class="fa fa-xmark"></i></span>
                      <span class="popupGroupDivTitle"> <?php echo viewPps::ksesString($group); ?></span>
                    </div>
                    <?php } ?>
                    <?php } ?>
                  </div>
                </td>
              </tr>
              <tr>
                <th scope="row">
                  <span class="pps-set-label"><?php _e('Subscribers', PPS_LANG_CODE); ?></span>
                </th>
                <td>
                  <a href="<?php echo esc_html($this->exportAllSubscribersUrl); ?>" class="button"><i class="fa fa-download" aria-hidden="true"></i> <?php _e('Export all Subscribers', PPS_LANG_CODE); ?></a>
                </td>
              </tr>
            </table>
          </div>
          <?php continue; ?>
          <?php } ?>
          <?php if (empty($ppsSettingsRows[$ppsCardKey])) {
            continue;
          } ?>
          <?php $ppsCard = $ppsSettingsCards[$ppsCardKey]; ?>
          <div class="pps-card pps-settings-card" data-pps-card="<?php echo esc_attr($ppsCardKey); ?>">
            <div class="pps-card-head">
              <span class="pps-card-icon"><i class="fa <?php echo esc_attr($ppsCard['icon']); ?>" aria-hidden="true"></i></span>
              <div>
                <h3><?php echo esc_html($ppsCard['title']); ?></h3>
                <?php if (!empty($ppsCard['desc'])) { ?>
                <p><?php echo esc_html($ppsCard['desc']); ?></p>
                <?php } ?>
              </div>
            </div>
            <table class="form-table">
              <?php foreach ($ppsSettingsRows[$ppsCardKey] as $optKey => $opt) { ?>
              <?php
              $htmlType = $opt['html'];
              $htmlOpts = ['value' => $opt['value'], 'attrs' => 'data-optkey="' . $optKey . '"'];
              if (in_array($htmlType, ['selectbox', 'selectlist']) && isset($opt['options'])) {
                if (is_callable($opt['options'])) {
                  $htmlOpts['options'] = call_user_func($opt['options']);
                } elseif (is_array($opt['options'])) {
                  $htmlOpts['options'] = $opt['options'];
                }
              }
              if (isset($opt['pro']) && !empty($opt['pro'])) {
                $htmlOpts['attrs'] .= ' class="ppsProOpt"';
              }
              ?>
              <tr
                <?php if (isset($opt['connect']) && $opt['connect']) { ?>
                data-connect="<?php echo esc_html($opt['connect']); ?>" style="display: none;"
                <?php } ?>>
                <th scope="row">
                  <span class="pps-set-label"><?php echo viewPps::ksesString($opt['label']); ?></span>
                  <i class="fa fa-question supsystic-tooltip" title="<?php echo esc_html($opt['desc']); ?>"></i>
                  <?php if (isset($opt['pro']) && !empty($opt['pro'])) { ?>
                  <span class="ppsProOptMiniLabel">
                    <a href="<?php echo esc_html($opt['pro']); ?>" target="_blank">
                      <?php _e('PRO option', PPS_LANG_CODE); ?>
                    </a>
                  </span>
                  <?php } ?>
                  <?php if (!empty($opt['changed_on'])) { ?>
                  <span class="description">
                    <?php $opt['value'] ? printf(__('Turned On %s', PPS_LANG_CODE), datePps::_($opt['changed_on'])) : printf(__('Turned Off %s', PPS_LANG_CODE), datePps::_($opt['changed_on'])); ?>
                  </span>
                  <?php } ?>
                </th>
                <td>
                  <?php echo viewPps::ksesString(htmlPps::$htmlType('opt_values[' . $optKey . ']', $htmlOpts)); ?>
                  <div id="ppsFormOptDetails_<?php echo esc_html($optKey); ?>" class="ppsOptDetailsShell">
                    <?php if (isset($opt['add_sub_opts']) && !empty($opt['add_sub_opts'])) {
                      if (is_string($opt['add_sub_opts'])) {
                        echo viewPps::ksesString($opt['add_sub_opts']);
                      } elseif (is_callable($opt['add_sub_opts'])) {
                        echo viewPps::ksesString(call_user_func_array($opt['add_sub_opts'], [$this->options]));
                      }
                    } ?>
                  </div>
                </td>
              </tr>
              <?php } ?>
            </table>
          </div>
          <?php } ?>
        </div>
        <?php } ?>
      </div>
    </div>
    <?php echo viewPps::ksesString(htmlPps::hidden('mod', ['value' => 'options'])); ?>
    <?php echo viewPps::ksesString(htmlPps::defaultNonceForAdminPanel()); ?>
    <?php echo viewPps::ksesString(htmlPps::hidden('action', ['value' => 'saveGroup'])); ?>
  </form>
</section>
