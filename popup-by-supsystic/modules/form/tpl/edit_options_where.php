<?php
// CES 2.3.0 form editor › Where: "Insert into posts" (PRO) — the form goes into the post text by itself, after
// paragraph N or at the end, with no shortcode. PRO prints the fields (ppsgen_form_where_rows) and inserts the form;
// Free shows the row with the PRO chip, a click opens the PRO window. Expects $component, $settings, $sprefix.
if (!defined('ABSPATH')) {
  exit();
}
?>
<div class="ppsgenComponentRow cesFormWhere">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Insert into posts', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('The form goes into your posts by itself: after a paragraph or at the end of the text, no shortcode to paste.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php if (has_action('ppsgen_form_where_rows')) {
      do_action('ppsgen_form_where_rows', $component, is_array($settings) ? $settings : [], $sprefix);
    } else { ?>
      <button type="button" class="cesProTry" data-ces-pro="auto_insert"><span class="cesProTrySwitch" aria-hidden="true"></span><span class="cesProChip">PRO</span></button>
    <?php } ?>
  </div>
</div>
<?php if (!has_action('ppsgen_form_where_rows')) { ?>
<div class="ppsgenComponentRow cesFormWhere">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Lock the rest of the post', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Content locker: the text after the form shows faded until the visitor sends the form; their browser remembers it.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <button type="button" class="cesProTry" data-ces-pro="content_locker"><span class="cesProTrySwitch" aria-hidden="true"></span><span class="cesProChip">PRO</span></button>
  </div>
</div>
<?php } ?>
