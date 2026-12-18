<?php
if (!defined('ABSPATH')) {
  exit();
}
$options = $this->options;
$fields = !empty($options['fields']) ? $options['fields'] : [];
$settings = !empty($options['settings']) ? $options['settings'] : [];
$design = !empty($options['design']) ? $options['design'] : [];
$obj_id = !empty($options['obj_id']) ? $options['obj_id'] : 0;
$designOverlay = isset($design['show_overlay']) ? (bool) $design['show_overlay'] : true;
$withOverlay = !empty($this->hideoverlay) ? false : $designOverlay;

$embed = !empty($this->embed) ? true : false;
$embedClass = '';
if (!empty($embed)) {
  $embedClass = 'ppsgenPopupEmbed';
}
$forceshow = !empty($this->forceshow) ? true : false;
$forceshowClass = '';
if (!empty($forceshow)) {
  $forceshowClass = 'ppsgenPopupForceshow';
}
?>
<?php
$popupClass = !empty($settings['popup_class']) ? $settings['popup_class'] : '';
$popupId = !empty($settings['popup_id']) ? $settings['popup_id'] : '';
// Same rule as the front-end script: the close button is hidden only when the option is explicitly on, so previews match the site
$hideCloseBtn = in_array($settings['hide_close_btn'] ?? '', ['1', 1, true], true);
?>
<?php
$class = '';
switch ($design['popup_contaner_position'] ?? '') {
  case 'top-left':
    $class = 'ppsgenPopupTopLeft';
    break;
  case 'top-center':
    $class = 'ppsgenPopupTopCenter';
    break;
  case 'top-right':
    $class = 'ppsgenPopupTopRight';
    break;
  case 'center-left':
    $class = 'ppsgenPopupCenterLeft';
    break;
  case 'center':
    $class = 'ppsgenPopupCenter';
    break;
  case 'center-right':
    $class = 'ppsgenPopupCenterRight';
    break;
  case 'bottom-left':
    $class = 'ppsgenPopupBottomLeft';
    break;
  case 'bottom-center':
    $class = 'ppsgenPopupBottomCenter';
    break;
  case 'bottom-right':
    $class = 'ppsgenPopupBottomRight';
    break;
  default:
    $class = 'ppsgenPopupCenter';
}
// Small screens "Scale the whole popup down" (design.small_screens = scale, CES 2.3.0): the front-end script keeps the
// desktop columns and width there and scales the popup to the window; it needs the desktop width (value + unit)
$scaleAttrs = '';
// "Place the popup next to a page element / the last clicked element" (design.popup_anchor, CES 2.3.0): the front-end
// script places it on that side of the element (popup position = the side)
if (!$embed && in_array($design['popup_anchor'] ?? '', ['element', 'click'], true)) {
  $scaleAttrs .= ' data-ppsgen-anchor="' . esc_attr($design['popup_anchor']) . '" data-ppsgen-anchor-sel="' . esc_attr((string) ($design['popup_anchor_selector'] ?? '')) . '"';
}
// Come-back tab title of this popup (CES 2.3.0): used once the popup has been shown on the page
if (!$embed && !empty($settings['tab_title_text'])) {
  $scaleAttrs .= ' data-ppsgen-tabtitle="' . esc_attr((string) $settings['tab_title_text']) . '"';
}
// "Push the site header down" (design.popup_push_page, CES 2.3.0, a popup at the top of the screen): the front-end
// script moves the page and the theme's fixed / sticky header down while the popup shows (+ an optional header selector)
if (!$embed && ($design['popup_push_page'] ?? '') === '1' && strpos((string) ($design['popup_contaner_position'] ?? ''), 'top-') === 0) {
  $scaleAttrs .= ' data-ppsgen-push="1" data-ppsgen-push-sel="' . esc_attr(substr(trim((string) ($design['popup_push_selector'] ?? '')), 0, 300)) . '"';
}
if (!$embed && ($design['small_screens'] ?? '') === 'scale') {
  $class .= ' ppsgenPopupScaleMode';
  $scaleSize = function ($select, $value, $unit) {
    if ($select !== 'manual') {
      return '';
    }
    return (string) (float) $value . str_replace('percent', '%', (string) ($unit ?: 'percent'));
  };
  $scaleAttrs .= ' data-ppsgen-w="' . esc_attr($scaleSize($design['popup_width_select'] ?? 'manual', $design['popup_width'] ?? '100', $design['popup_width_unit'] ?? 'percent')) . '"'
    . ' data-ppsgen-mw="' . esc_attr($scaleSize($design['popup_max_width_select'] ?? 'auto', $design['popup_max_width'] ?? '100', $design['popup_max_width_unit'] ?? 'percent')) . '"';
}
?>

<?php if ($withOverlay && !$embed) { ?>
  <div data-popup-id="<?php echo esc_attr($obj_id); ?>" class="ppsgenPopupOverlay ppsgenPopupOverlay-<?php echo esc_attr($obj_id); ?>">
<?php } ?>
  <div data-popup-id="<?php echo esc_attr($obj_id); ?>" class="ppsgenPopupWrapper  ppsgenPopupWrapper-<?php echo esc_attr($obj_id); ?> <?php echo esc_attr($embedClass); ?>" style="display:none;">
  <div data-popup-id="<?php echo esc_attr($obj_id); ?>" data-popup-var="ppsgenFrontendPopup<?php echo esc_attr($obj_id); ?>" class="ppsgenPopup ppsgenPopup-<?php echo esc_attr($obj_id); ?> <?php echo esc_attr($popupClass); ?> <?php echo esc_attr($class); ?> <?php echo esc_attr(
   $embedClass,
 ); ?> <?php echo esc_attr($forceshowClass); ?>" id="<?php echo esc_attr($popupId); ?> "<?php echo $scaleAttrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?>>

  <?php // CES 2.4 close styles ("always in the corner", design.popup_close_corner): the button belongs to the card itself,
  // so its place is counted from the card's edges, not from the content inside the padding ?>
  <?php $closeInCorner = !$embed && (($design['popup_close_corner'] ?? '') === '1'); ?>
  <?php if ($closeInCorner) { ?>
  <div class="ppsgenPopupClose ppsgenPopupClose-<?php echo esc_attr($obj_id); ?>"<?php echo $hideCloseBtn ? ' style="display:none;"' : ''; ?>><span class="fappsgen-icon-close"></span></div>
  <?php } ?>
  <div class="ppsgenPopupContent ppsgenPopupContent-<?php echo esc_attr($obj_id); ?>">
    <?php if (!$closeInCorner) { ?>
    <div class="ppsgenPopupClose ppsgenPopupClose-<?php echo esc_attr($obj_id); ?>"<?php echo $hideCloseBtn ? ' style="display:none;"' : ''; ?>><span class="fappsgen-icon-close"></span></div>
    <?php } ?>
    <div class="ppsgenPopupScrollable ppsgenPopupScrollable-<?php echo esc_attr($obj_id); ?>">
    <?php if (!empty($fields)) { ?>
      <?php $tree = $this->popupEditBuildFieldsTree($fields); ?>
      <?php $this->defaultStepSlug = (string) ($settings['def_step_slug'] ?? ''); ?>
      <?php foreach ($tree as $field) { ?>
        <?php $html = $this->popupFrontendRenderField($field); ?>
        <?php
        // The field patterns of a form inside the popup (pattern="^[\p{L} ]+$") keep their backslashes: stripslashes()
        // below made them invalid regular expressions (a console error, no check). Everything else as before.
        $keep = [];
        $html = (string) preg_replace_callback('/\spattern="[^"]*"/', static function ($m) use (&$keep) {
          $k = '%%ppsgenpattern' . count($keep) . '%%';
          $keep[$k] = $m[0];
          return $k;
        }, $html);
        $html = strtr(htmlspecialchars_decode(stripslashes($html)), $keep);
        ?>
        <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $this->frame->core('helper')->wpKses($html); ?>
      <?php } ?>
    <?php } ?>
    </div>
  </div>

  </div>
  
  </div>
<?php if ($withOverlay && !$embed) { ?>
  </div>
<?php } ?>
