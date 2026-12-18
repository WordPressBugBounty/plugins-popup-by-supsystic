<?php
// "Where" and "When" rows of the popup editor, shared by the free and the PRO When & where tab. Expects $component,
// $settings and $sprefix from the including template; the component name prefix must be the settings prefix.
// Older popups are read through PopupTargetingPpsgen (the same reading the site uses), so saving keeps what they did.
if (!defined('ABSPATH')) {
  exit();
}
$targetingSettings = is_array($settings) ? $settings : [];
$targetingWhere = PopupTargetingPpsgen::normalize($targetingSettings);
$targetingWhen = PopupTargetingPpsgen::normalizeSchedule($targetingSettings);
$targetingWoo = PopupTargetingPpsgen::normalizeWoo($targetingSettings);
$targetingWooActive = PopupTargetingPpsgen::isWooActive();
$targetingDays = [
  'monday' => [_x('Mon', 'day of the week, short', 'popup-by-supsystic'), __('Monday', 'popup-by-supsystic')],
  'tuesday' => [_x('Tue', 'day of the week, short', 'popup-by-supsystic'), __('Tuesday', 'popup-by-supsystic')],
  'wednesday' => [_x('Wed', 'day of the week, short', 'popup-by-supsystic'), __('Wednesday', 'popup-by-supsystic')],
  'thursday' => [_x('Thu', 'day of the week, short', 'popup-by-supsystic'), __('Thursday', 'popup-by-supsystic')],
  'friday' => [_x('Fri', 'day of the week, short', 'popup-by-supsystic'), __('Friday', 'popup-by-supsystic')],
  'saturday' => [_x('Sat', 'day of the week, short', 'popup-by-supsystic'), __('Saturday', 'popup-by-supsystic')],
  'sunday' => [_x('Sun', 'day of the week, short', 'popup-by-supsystic'), __('Sunday', 'popup-by-supsystic')],
];
// The week starts on the day set in Settings › General
if ((int) get_option('start_of_week', 1) === 0) {
  $targetingDays = ['sunday' => $targetingDays['sunday']] + $targetingDays;
}
?>
<h3><?php esc_html_e('Where to Show Popup', 'popup-by-supsystic'); ?></h3>

<div class="ppsgenComponentRow">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Show on', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Everywhere on the site, or only on the pages, posts, products, categories and special pages you pick.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->select('[show_pages]', [
      'options' => [
        'all' => esc_html__('Everywhere', 'popup-by-supsystic'),
        'show_on_pages' => esc_html__('Only on…', 'popup-by-supsystic'),
      ],
      'class' => 'ppsgenselect data-option-toggle-trigger',
      'selected' => $targetingWhere['show_pages'],
    ]); ?>
  </div>
</div>

<div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_pages]" data-toggle-val="show_on_pages">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Only on', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('A category, tag or product category covers its archive and every post or product in it. With nothing picked the popup shows nowhere.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->targetPicker('[show_targets]', ['selected' => $targetingWhere['show_targets'], 'label' => __('Only on', 'popup-by-supsystic')]); ?>
  </div>
</div>

<div class="ppsgenComponentRow">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Never show on', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Wins over everything above: the popup never opens on these pages.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->targetPicker('[hide_targets]', ['selected' => $targetingWhere['hide_targets'], 'label' => __('Never show on', 'popup-by-supsystic')]); ?>
  </div>
</div>

<?php if ($targetingWooActive) { ?>
<h3><?php esc_html_e('WooCommerce', 'popup-by-supsystic'); ?></h3>

<div class="ppsgenComponentRow">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Cart', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Show the popup only while the visitor’s cart has products, or only while it is empty.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->select('[woo_cart_rule]', [
      'options' => [
        '' => esc_html__('Any cart', 'popup-by-supsystic'),
        'not_empty' => esc_html__('Has products', 'popup-by-supsystic'),
        'empty' => esc_html__('Is empty', 'popup-by-supsystic'),
      ],
      'class' => 'ppsgenselect',
      'selected' => $targetingWoo['woo_cart_rule'],
    ]); ?>
  </div>
</div>

<div class="ppsgenComponentRow">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Cart subtotal at least', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('The subtotal the visitor sees in the cart. Leave empty for any amount.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <div class="ppsgenTargetingAmount">
      <?php $component->number('[woo_cart_min_total]', [
        'value' => $targetingWoo['woo_cart_min_total'],
        'attrs' => 'step="any" placeholder="0" aria-label="' . esc_attr__('Cart subtotal at least', 'popup-by-supsystic') . '"',
      ]); ?>
      <span><?php echo esc_html(function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : ''); ?></span>
    </div>
  </div>
</div>

<?php
// CES 2.3.0: one "Cart contains" for products (Free) and product categories (PRO; on Free a category turns Save into
// "Needs PRO"). Values saved in the short-lived separate "Cart has something from" (woo_cart_cats) are read in here.
$targetingCartPro = defined('PPSGEN_PRO_VERSION');
?>
<div class="ppsgenComponentRow"<?php echo $targetingCartPro ? '' : ' data-ces-pro-set="shop_targeting" data-ces-pro-chip="term:product_cat:"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attributes ?>>
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Cart contains', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php echo esc_attr($targetingCartPro ? __('Any of these products, or a product from any of these categories (subcategories count). A variable product covers all of its variations.', 'popup-by-supsystic') : __('Any of these products. A variable product covers all of its variations. Product categories here need CES PRO.', 'popup-by-supsystic')); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->targetPicker('[woo_cart_contains]', ['selected' => $targetingWoo['woo_cart_contains'], 'scope' => 'shop', 'label' => __('Cart contains', 'popup-by-supsystic')]); ?>
  </div>
</div>

<div class="ppsgenComponentRow">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Customer', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Orders of the logged-in customer that are paid (processing or completed). Guests count as customers who have never ordered.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->select('[woo_customer]', [
      'options' => [
        '' => esc_html__('Anyone', 'popup-by-supsystic'),
        'never_ordered' => esc_html__('Has never ordered', 'popup-by-supsystic'),
        'has_ordered' => esc_html__('Has ordered before', 'popup-by-supsystic'),
      ],
      'class' => 'ppsgenselect',
      'selected' => $targetingWoo['woo_customer'],
    ]); ?>
  </div>
</div>
<?php
  // CES 2.3.0 (PRO): purchase history, cart categories and product page rules
  $targetingPro = defined('PPSGEN_PRO_VERSION');
  $targetingProMark = '';
  $targetingProAttr = $targetingPro ? '' : ' data-ces-pro-set="shop_targeting" data-ces-pro-select="1"';
  // Free: the PRO chip in the corner of each row (.ppsgenExtFeature), no "(PRO)" in the label
  $targetingProClass = $targetingPro ? '' : ' ppsgenExtFeature';
  $targetingMoney = function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : '';
  ?>
<div class="ppsgenComponentRow<?php echo esc_attr($targetingProClass); ?>"<?php echo $targetingProAttr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute ?>>
  <div class="ppsgenComponentLabel" data-notice-label="<?php echo esc_attr(__('Product page', 'popup-by-supsystic') . $targetingProMark); ?>" data-notice-label-desc="<?php esc_attr_e('Show only on product pages of this kind. For products of a category, pick the category in Where.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->select('[woo_product_state]', [
      'options' => [
        '' => esc_html__('Any page', 'popup-by-supsystic'),
        'on_sale' => esc_html__('Product on sale', 'popup-by-supsystic'),
        'out_of_stock' => esc_html__('Product out of stock', 'popup-by-supsystic'),
        'in_stock' => esc_html__('Product in stock', 'popup-by-supsystic'),
      ],
      'class' => 'ppsgenselect',
      'selected' => $targetingWoo['woo_product_state'],
    ]); ?>
  </div>
</div>

<div class="ppsgenComponentRow<?php echo esc_attr($targetingProClass); ?>"<?php echo $targetingProAttr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute ?>>
  <div class="ppsgenComponentLabel" data-notice-label="<?php echo esc_attr(__('Purchase history', 'popup-by-supsystic') . $targetingProMark); ?>" data-notice-label-desc="<?php esc_attr_e('Paid orders of the logged-in customer, or of the billing email this browser used at checkout. Visitors the shop does not know have no orders.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->select('[woo_bought_rule]', [
      'options' => [
        '' => esc_html__('Anyone', 'popup-by-supsystic'),
        'bought' => esc_html__('Has bought…', 'popup-by-supsystic'),
        'not_bought' => esc_html__('Has never bought…', 'popup-by-supsystic'),
      ],
      'class' => 'ppsgenselect data-option-toggle-trigger',
      'selected' => $targetingWoo['woo_bought_rule'],
    ]); ?>
  </div>
</div>
<div class="ppsgenComponentRow" data-toggle-name="<?php echo esc_attr($sprefix . '[woo_bought_rule]'); ?>" data-toggle-val="bought,not_bought">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Products or categories', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->targetPicker('[woo_bought]', ['selected' => $targetingWoo['woo_bought'], 'scope' => 'shop', 'label' => __('Products or categories', 'popup-by-supsystic')]); ?>
  </div>
</div>

<div class="ppsgenComponentRow<?php echo esc_attr($targetingProClass); ?>"<?php echo $targetingProAttr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute ?>>
  <div class="ppsgenComponentLabel" data-notice-label="<?php echo esc_attr(__('Total spent at least', 'popup-by-supsystic') . $targetingProMark); ?>" data-notice-label-desc="<?php esc_attr_e('All paid orders, refunds taken off. Leave empty for any amount.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <div class="ppsgenTargetingAmount">
      <?php $component->number('[woo_spent_min]', ['value' => $targetingWoo['woo_spent_min'], 'attrs' => 'step="any" placeholder="0" aria-label="' . esc_attr__('Total spent at least', 'popup-by-supsystic') . '"']); ?>
      <span><?php echo esc_html($targetingMoney); ?></span>
    </div>
  </div>
</div>

<div class="ppsgenComponentRow<?php echo esc_attr($targetingProClass); ?>"<?php echo $targetingProAttr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute ?>>
  <div class="ppsgenComponentLabel" data-notice-label="<?php echo esc_attr(__('Orders at least', 'popup-by-supsystic') . $targetingProMark); ?>" data-notice-label-desc="<?php esc_attr_e('Paid orders. Leave empty for any number.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->number('[woo_orders_min]', ['value' => $targetingWoo['woo_orders_min'], 'attrs' => 'step="1" min="0" placeholder="0" aria-label="' . esc_attr__('Orders at least', 'popup-by-supsystic') . '"']); ?>
  </div>
</div>

<div class="ppsgenComponentRow<?php echo esc_attr($targetingProClass); ?>"<?php echo $targetingProAttr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute ?>>
  <div class="ppsgenComponentLabel" data-notice-label="<?php echo esc_attr(__('Hide from people who bought this product', 'popup-by-supsystic') . $targetingProMark); ?>" data-notice-label-desc="<?php esc_attr_e('On a product page: not for customers who already bought that product.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->checkboxToggle('[woo_hide_bought_this]', ['checked' => $targetingWoo['woo_hide_bought_this'] === '1']); ?>
  </div>
</div>
<?php } else {
  // WooCommerce is switched off: its rules are not checked, but saving here keeps them for when it is back
  foreach (['woo_cart_rule', 'woo_cart_min_total', 'woo_customer', 'woo_bought_rule', 'woo_spent_min', 'woo_orders_min', 'woo_hide_bought_this', 'woo_product_state'] as $targetingKey) {
    if ($targetingWoo[$targetingKey] !== '') {
      $component->hidden('[' . $targetingKey . ']', ['value' => $targetingWoo[$targetingKey]]);
    }
  }
  foreach (['woo_cart_contains', 'woo_bought'] as $targetingKey) {
    foreach ($targetingWoo[$targetingKey] as $targetingProduct) {
      $component->hidden('[' . $targetingKey . '][]', ['value' => $targetingProduct]);
    }
  }
} ?>

<h3><?php esc_html_e('Schedule', 'popup-by-supsystic'); ?></h3>

<div class="ppsgenComponentRow">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Between dates', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Show the popup only from one date to another.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->checkboxToggle('[show_date]', [
      'checked' => $targetingWhen['show_date'],
      'class' => 'data-option-toggle-trigger',
    ]); ?>
  </div>
</div>

<div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_date]" data-toggle-val="1">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Dates', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Both days count in full, in the site’s time zone (Settings › General). Leave a date empty for no limit on that side.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <div class="ppsgenTargetingRange">
      <span><?php esc_html_e('From', 'popup-by-supsystic'); ?></span>
      <?php $component->date('[show_date_from]', [
        'value' => $targetingWhen['show_date_from'],
        'attrs' => 'aria-label="' . esc_attr__('Start date', 'popup-by-supsystic') . '"',
      ]); ?>
      <span><?php esc_html_e('to', 'popup-by-supsystic'); ?></span>
      <?php $component->date('[show_date_to]', [
        'value' => $targetingWhen['show_date_to'],
        'attrs' => 'aria-label="' . esc_attr__('End date', 'popup-by-supsystic') . '"',
      ]); ?>
    </div>
  </div>
</div>

<div class="ppsgenComponentRow">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Time of day', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Show the popup only between two times of the day.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->checkboxToggle('[show_time]', [
      'checked' => $targetingWhen['show_time'],
      'class' => 'data-option-toggle-trigger',
    ]); ?>
  </div>
</div>

<div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_time]" data-toggle-val="1">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Times', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Site time zone. Both minutes count. A start later than the end runs past midnight, e.g. 22:00 to 02:00.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <div class="ppsgenTargetingRange">
      <span><?php esc_html_e('From', 'popup-by-supsystic'); ?></span>
      <?php $component->time('[show_time_from]', [
        'value' => $targetingWhen['show_time_from'],
        'attrs' => 'aria-label="' . esc_attr__('Start time', 'popup-by-supsystic') . '"',
      ]); ?>
      <span><?php esc_html_e('to', 'popup-by-supsystic'); ?></span>
      <?php $component->time('[show_time_to]', [
        'value' => $targetingWhen['show_time_to'],
        'attrs' => 'aria-label="' . esc_attr__('End time', 'popup-by-supsystic') . '"',
      ]); ?>
    </div>
  </div>
</div>

<?php
// CES 2.3.0 "Visitor's time" (PRO): dates, hours and days in the visitor's own time zone. PRO prints the switch (it
// registers ppsgen_popup_condition_rows); Free shows the row with the PRO chip, a click opens the PRO window.
$targetingTz = !empty($settings['schedule_visitor_tz']) && (string) $settings['schedule_visitor_tz'] === '1';
?>
<div class="ppsgenComponentRow cesTzRow">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Visitor\'s time', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Dates, times and days in each visitor\'s own time zone, not the site\'s: a lunch offer at noon wherever they live.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php if (has_action('ppsgen_popup_condition_rows')) {
      $component->checkboxToggle('[schedule_visitor_tz]', ['checked' => $targetingTz ? '1' : '0', 'class' => '']);
    } else { ?>
      <button type="button" class="cesProTry" data-ces-pro="visitor_time"><span class="cesProTrySwitch" aria-hidden="true"></span><span class="cesProChip">PRO</span></button>
    <?php } ?>
  </div>
</div>

<div class="ppsgenComponentRow">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Days of the week', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Show the popup only on some days of the week.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <?php $component->checkboxToggle('[show_days_enb]', [
      'checked' => $targetingWhen['show_days_enb'],
      'class' => 'data-option-toggle-trigger',
    ]); ?>
  </div>
</div>

<div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[show_days_enb]" data-toggle-val="1">
  <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Days', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Site time zone. With no day picked the popup shows every day.', 'popup-by-supsystic'); ?>"></div>
  <div class="ppsgenComponentOption">
    <div class="ppsgenDayPicker" role="group" aria-label="<?php esc_attr_e('Days of the week', 'popup-by-supsystic'); ?>">
      <?php foreach ($targetingDays as $targetingDay => $targetingDayLabels) { ?>
        <label class="ppsgenDayPill" title="<?php echo esc_attr($targetingDayLabels[1]); ?>">
          <input type="checkbox" name="<?php ppsgen_esc_attr($sprefix); ?>[show_days][]" value="<?php echo esc_attr($targetingDay); ?>" aria-label="<?php echo esc_attr($targetingDayLabels[1]); ?>"<?php checked(in_array($targetingDay, $targetingWhen['show_days'], true)); ?> />
          <span aria-hidden="true"><?php echo esc_html($targetingDayLabels[0]); ?></span>
        </label>
      <?php } ?>
    </div>
  </div>
</div>
