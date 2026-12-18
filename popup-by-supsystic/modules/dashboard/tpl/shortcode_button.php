<?php
if (!defined('ABSPATH')) {
  exit();
}
/**
 * Editor header (CES 2.3.0): "Shortcode" button with a small panel — the shortcode with Copy, the extra params as
 * chips that go into the copied code, and the PHP call for a theme file.
 *
 * @var string $scTag    shortcode tag, e.g. supsystic-ces-popup
 * @var int    $scId     object id
 * @var array  $scParams [attr => hint] extra params
 */
$scTag = isset($scTag) ? (string) $scTag : '';
$scId = isset($scId) ? (int) $scId : 0;
$scParams = isset($scParams) && is_array($scParams) ? $scParams : [];
if ($scTag === '' || !$scId) {
  return;
}
$scBase = '[' . $scTag . ' id="' . $scId . '"]';
?>
<div class="cesSc">
  <button type="button" class="ppsgenSaveBtn cesScBtn" aria-expanded="false" title="<?php esc_attr_e('Put it into a page, a post or a widget', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-shortcode"></span><?php esc_html_e('Shortcode', 'popup-by-supsystic'); ?></button>
  <div class="cesScPop cesPop" hidden data-tag="<?php echo esc_attr($scTag); ?>" data-id="<?php echo esc_attr((string) $scId); ?>">
    <div class="cesScHead"><?php esc_html_e('Shortcode', 'popup-by-supsystic'); ?></div>
    <div class="cesScRow">
      <code class="cesScCode"><?php echo esc_html($scBase); ?></code>
      <button type="button" class="cesScCopy" data-copy="code" data-done="<?php esc_attr_e('Copied', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-admin-page"></span><?php esc_html_e('Copy', 'popup-by-supsystic'); ?></button>
    </div>
    <?php if ($scParams) { ?>
    <div class="cesScHint"><?php esc_html_e('Add to the shortcode:', 'popup-by-supsystic'); ?></div>
    <div class="cesScChips">
      <?php foreach ($scParams as $attr => $hint) { ?>
      <button type="button" class="cesScChip" aria-pressed="false" data-attr="<?php echo esc_attr((string) $attr); ?>"><b><?php echo esc_html((string) $attr); ?></b><span><?php echo esc_html((string) $hint); ?></span></button>
      <?php } ?>
    </div>
    <?php } ?>
    <div class="cesScHead"><?php esc_html_e('In a theme file (PHP)', 'popup-by-supsystic'); ?></div>
    <div class="cesScRow">
      <code class="cesScPhp"><?php echo esc_html("<?php echo do_shortcode('" . $scBase . "'); ?>"); ?></code>
      <button type="button" class="cesScCopy" data-copy="php" data-done="<?php esc_attr_e('Copied', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-admin-page"></span><?php esc_html_e('Copy', 'popup-by-supsystic'); ?></button>
    </div>
  </div>
</div>
