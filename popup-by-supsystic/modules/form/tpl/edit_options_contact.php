<?php
// CES 2.3.0 Form › Options › After submit: "What to do with the contact" (Free and PRO include this). Tags (the
// specific_tags setting, as before), manual lists (specific_lists, new), the automations they start (read-only,
// worked out in the editor), the double opt-in rule; a data-collection form gets the switch to a contact form.
// Expects $component (name prefix = the settings), $settings and $this->allContactTags.
if (!defined('ABSPATH')) {
  exit();
}
$cesFoContact = FramePpsgen::getInstance()->getModule('contact');
$cesFoLists = [];
foreach ($cesFoContact && method_exists($cesFoContact->getModel(), 'getManualLists') ? $cesFoContact->getModel()->getManualLists() : [] as $cesFoList) {
  $cesFoLists[(string) $cesFoList['id']] = (string) $cesFoList['name'];
}
$cesFoChains = function_exists('ppsgen_contact_entry_chains') ? ppsgen_contact_entry_chains() : [];
?>
<div class="cesFOContact" data-chains="<?php echo esc_attr((string) wp_json_encode($cesFoChains)); ?>">
  <h4 class="cesFOContactHead"><?php esc_html_e('What to do with the contact', 'popup-by-supsystic'); ?></h4>
  <div class="cesFOContactOn">
    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Add tags', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Every contact who sends the form gets these tags.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->selectmultiple('[specific_tags][]', [
          'options' => $this->allContactTags,
          'class' => 'ppsgenselect',
          'selected' => !empty($settings['specific_tags']) ? $settings['specific_tags'] : [],
        ]); ?>
      </div>
    </div>
    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Add to list', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Every contact who sends the form is put in these manual lists (Contacts › Lists).', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php if ($cesFoLists) {
          $component->selectmultiple('[specific_lists][]', [
            'options' => $cesFoLists,
            'class' => 'ppsgenselect cesFOLists',
            'selected' => !empty($settings['specific_lists']) ? array_map('strval', (array) $settings['specific_lists']) : [],
          ]);
        } else { ?>
          <span class="ppsgenMuted"><?php esc_html_e('No manual lists yet.', 'popup-by-supsystic'); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=contact_list')); ?>" target="_blank"><?php esc_html_e('Tick contacts in Contacts and use Add to list…', 'popup-by-supsystic'); ?></a></span>
        <?php } ?>
      </div>
    </div>
    <p class="cesFOStarts" hidden><span class="dashicons dashicons-controls-play" aria-hidden="true"></span><span><?php esc_html_e('Starts:', 'popup-by-supsystic'); ?> <span class="cesFOStartsList"></span></span></p>
    <p class="cesFODoi" hidden><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><?php esc_html_e('Runs after the email is confirmed (double opt-in).', 'popup-by-supsystic'); ?></p>
  </div>
  <div class="cesFONoContact" hidden>
    <p><?php esc_html_e('This form doesn’t create contacts: what people send is kept as submissions only.', 'popup-by-supsystic'); ?></p>
    <button type="button" class="ppsgenBtnSecondary cesFOMakeContact"><?php esc_html_e('Make it a contact form', 'popup-by-supsystic'); ?></button>
  </div>
</div>
