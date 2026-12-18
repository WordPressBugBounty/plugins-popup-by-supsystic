<?php
// CES 2.3.0 "+ Add condition" rules (free and PRO editors): Traffic source (referrer, UTM / query parameters) and Visitor
// (new or returning, browser, OS), plus the popup's priority for "Popups per visit". Each rule is "Show only" / "Hide"
// with its values, worked out in the visitor's browser (ppsgen.frontend.popups.js › checkVisitRules). Expects
// $component, $settings and $sprefix from the including template. New settings only: popups saved before have none.
if (!defined('ABSPATH')) {
  exit();
}
$condSettings = is_array($settings) ? $settings : [];
$condActions = [
  '' => esc_html__('Select an option', 'popup-by-supsystic'),
  'show' => esc_html__('Show only', 'popup-by-supsystic'),
  'hide' => esc_html__('Hide', 'popup-by-supsystic'),
];
$condAction = static function (string $key, string $label, string $desc) use ($component, $condSettings, $condActions) {
  ?>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php echo esc_attr($label); ?>" data-notice-label-desc="<?php echo esc_attr($desc); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[' . $key . '_action]', [
        'options' => $condActions,
        'class' => 'ppsgenselect data-option-toggle-trigger',
        'selected' => $component->value($condSettings[$key . '_action'] ?? null, ''),
      ]); ?>
    </div>
  </div>
  <?php
};
?>
<?php $condAction('referrer', __('Came from (referrer)', 'popup-by-supsystic'), __('The site or page that brought the visitor.', 'popup-by-supsystic')); ?>
<div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[referrer_action]" data-toggle-val="show,hide">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Referrer', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('One address or domain per line, for example facebook.com or google.com/search.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption cesWWCondVals">
    <?php $component->select('[referrer_match]', [
      'options' => [
        'contains' => esc_html__('Address contains', 'popup-by-supsystic'),
        'equals' => esc_html__('Address or domain is', 'popup-by-supsystic'),
        'external' => esc_html__('Any other site', 'popup-by-supsystic'),
        'internal' => esc_html__('Another page of this site', 'popup-by-supsystic'),
      ],
      'class' => 'ppsgenselect data-option-toggle-trigger',
      'selected' => $component->value($condSettings['referrer_match'] ?? null, 'contains'),
    ]); ?>
    <div class="cesWWCondText" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[referrer_match]" data-toggle-val="contains,equals">
      <?php $component->textarea('[referrer_value]', [
        'value' => $component->value($condSettings['referrer_value'] ?? null, ''),
        'attrs' => 'rows="2" maxlength="2000" placeholder="facebook.com" spellcheck="false"',
      ]); ?>
    </div>
  </div>
</div>

<?php $condAction('query_param', __('UTM and link parameters', 'popup-by-supsystic'), __('Parameters in the address the visitor came with, remembered for the whole visit.', 'popup-by-supsystic')); ?>
<div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[query_param_action]" data-toggle-val="show,hide">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Parameters', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('One per line: utm_source=newsletter, utm_campaign=spring* (* = anything) or just ref to match any value.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->textarea('[query_param]', [
      'value' => $component->value($condSettings['query_param'] ?? null, ''),
      'attrs' => 'rows="2" maxlength="2000" placeholder="utm_source=newsletter" spellcheck="false"',
    ]); ?>
  </div>
</div>

<?php $condAction('visitor_type', __('New or returning visitor', 'popup-by-supsystic'), __('A visit ends after 30 minutes without a page view; the next one counts as a return.', 'popup-by-supsystic')); ?>
<div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[visitor_type_action]" data-toggle-val="show,hide">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Visitors', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Counted in the visitor\'s browser.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption cesWWCondVals">
    <?php $component->select('[visitor_type]', [
      'options' => [
        'new' => esc_html__('New visitors (first visit)', 'popup-by-supsystic'),
        'returning' => esc_html__('Returning visitors', 'popup-by-supsystic'),
        'nth' => esc_html__('From visit number…', 'popup-by-supsystic'),
      ],
      'class' => 'ppsgenselect data-option-toggle-trigger',
      'selected' => $component->value($condSettings['visitor_type'] ?? null, 'new'),
    ]); ?>
    <div class="cesWWCondText" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[visitor_type]" data-toggle-val="nth">
      <?php $component->number('[visitor_type_nth]', [
        'value' => $component->value($condSettings['visitor_type_nth'] ?? null, '3'),
        'attrs' => 'min="2" max="999" step="1" style="width: 80px;"',
      ]); ?>
    </div>
  </div>
</div>

<?php $condAction('browsers', __('Browsers', 'popup-by-supsystic'), __('The visitor\'s web browser.', 'popup-by-supsystic')); ?>
<div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[browsers_action]" data-toggle-val="show,hide">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Browsers', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Pick one or more.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->selectmultiple('[browsers][]', [
      'options' => [
        'chrome' => 'Chrome',
        'safari' => 'Safari',
        'edge' => 'Edge',
        'firefox' => 'Firefox',
        'samsung' => 'Samsung Internet',
        'opera' => 'Opera',
        'other' => esc_html__('Other', 'popup-by-supsystic'),
      ],
      'class' => 'ppsgenselect',
      'selected' => array_map('strval', (array) ($condSettings['browsers'] ?? [])),
    ]); ?>
  </div>
</div>

<?php $condAction('os', __('Operating systems', 'popup-by-supsystic'), __('The visitor\'s phone or computer system.', 'popup-by-supsystic')); ?>
<div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[os_action]" data-toggle-val="show,hide">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Operating systems', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Pick one or more.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->selectmultiple('[os][]', [
      'options' => [
        'windows' => 'Windows',
        'macos' => 'macOS',
        'ios' => 'iOS / iPadOS',
        'android' => 'Android',
        'linux' => 'Linux',
        'chromeos' => 'ChromeOS',
        'other' => esc_html__('Other', 'popup-by-supsystic'),
      ],
      'class' => 'ppsgenselect',
      'selected' => array_map('strval', (array) ($condSettings['os'] ?? [])),
    ]); ?>
  </div>
</div>

<?php
// PRO conditions: PRO adds its rows here (ppsgen_popup_condition_rows); in Free they are listed in "+ Add condition"
// with the PRO chip and open the PRO window
do_action('ppsgen_popup_condition_rows', $component, $condSettings, $sprefix);
?>

<div class="ppsgenComponentRow">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Priority', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Used when Settings › Popups limits the popups per visit: when several popups want to show at once, the higher number goes first.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->number('[priority]', [
      'value' => $component->value($condSettings['priority'] ?? null, '0'),
      'attrs' => 'min="0" max="100" step="1" style="width: 80px;"',
    ]); ?>
  </div>
</div>
