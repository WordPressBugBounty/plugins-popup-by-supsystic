<?php
/**
 * CES AI: the PRO tools. Free declares them (so the AI knows them and, without CES PRO, gets pro_required); the
 * CES PRO add-on gives their run (modules/ai/tools.php there, CesAiPpsgen::implement()).
 */
if (!defined('ABSPATH')) {
  exit();
}

$S = 'CesAiSchemaPpsgen';
$pro = function (string $name, array $def) {
  CesAiPpsgen::add($name, array_merge(['edition' => 'pro', 'kind' => 'write'], $def));
};

$pro('ab-tests', [
  'module' => 'popups',
  'label' => 'A/B test a popup or form',
  'description' => 'A/B tests of a popup or a form: list the variants and their results (views, conversions, rate, the winner by a 95% two-proportion test once each has enough views), add a variant (a copy you then change; up to 3), remove one, set traffic weights, pick the auto winner, or use a winner for everyone.',
  'input' => [
    'kind' => $S::enum(['popup', 'form'], 'Popup or form.'),
    'id' => $S::int('The main popup or form id.'),
    'action' => $S::enum(['results', 'add_variant', 'remove_variant', 'settings', 'use_winner'], 'What to do (default results).'),
    'variant_id' => $S::int('For remove_variant / use_winner: the variant (or the main id; 0 = no winner).'),
    'on' => $S::bool('settings: test running.'),
    'auto' => $S::bool('settings: pick the winner by itself when it is clear.'),
    'weights' => $S::map('settings: id → share of visitors 0–100.'),
    'min_views' => $S::int('settings: views each needs before a winner (min 50, default 300).', ['minimum' => 50]),
  ],
  'required' => ['kind', 'id'],
  'kind' => 'write',
  // a variant, a running test or a winner on a live popup / form changes what visitors see: the live yes
  'confirm' => function ($a) {
    $act = (string) ($a['action'] ?? 'results');
    $goes = $act === 'add_variant' || ($act === 'settings' && !empty($a['on'])) || ($act === 'use_winner' && !empty($a['variant_id']));
    $form = ($a['kind'] ?? 'popup') === 'form';
    $row = $form ? CesAiFormsPpsgen::row((int) $a['id']) : CesAiPopupsPpsgen::row((int) $a['id']);
    if (!$goes || !$row || empty($row['active'])) {
      return null;
    }
    $name = (string) ($row['name'] ?? '');
    $item = $form ? __('form', 'popup-by-supsystic') : __('popup', 'popup-by-supsystic');
    if ($act === 'add_variant') {
      $s = sprintf(__('A/B test of the live %1$s “%2$s”: add a variant that part of its visitors will see.', 'popup-by-supsystic'), $item, $name);
    } elseif ($act === 'settings') {
      $s = sprintf(__('A/B test of the live %1$s “%2$s”: run it, visitors are split between the variants.', 'popup-by-supsystic'), $item, $name);
    } else {
      $s = sprintf(__('A/B test of the live %1$s “%2$s”: show variant #%3$d to every visitor.', 'popup-by-supsystic'), $item, $name, (int) $a['variant_id']);
    }
    return ['category' => 'live', 'count' => 1, 'summary' => $s];
  },
]);

$pro('popups-quiz', [
  'module' => 'popups',
  'label' => 'Quiz in a popup',
  'description' => 'Makes a popup a quiz: points per answer button, and results by score range — go to a step, open a page, and tag the contact who sends the form (e.g. score 0–3 → tag "beginner").',
  'input' => [
    'id' => $S::int('Popup id.'),
    'scores' => $S::arr($S::obj(['element' => $S::str('Answer button element id.'), 'score' => $S::num('Points.')]), 'Points of the answer buttons.'),
    'results' => $S::arr($S::obj(['from' => $S::num('From score (empty = any).'), 'to' => $S::num('To score.'), 'step' => $S::str('Show this step.'), 'url' => $S::str('Or open this page.'), 'tag' => $S::str('Tag the contact.')]), 'Results by score.'),
  ],
  'required' => ['id'],
]);

$pro('popups-steps', [
  'module' => 'popups',
  'label' => 'Multi-step popup',
  'description' => 'Turns a popup into steps: name the columns or rows that are steps, the step shown first, and what buttons do (go to a step, close, show the quiz result).',
  'input' => [
    'id' => $S::int('Popup id.'),
    'steps' => $S::arr($S::obj(['element' => $S::str('Column or row element id.'), 'slug' => $S::str('Step name (letters and _).')]), 'The steps.'),
    'first_step' => $S::str('Step shown first.'),
    'buttons' => $S::arr($S::obj(['element' => $S::str('Button element id.'), 'go_to' => $S::str('A step name, "close" or "quiz_result".')]), 'What buttons do.'),
  ],
  'required' => ['id'],
]);

$pro('popups-chain', [
  'module' => 'popups',
  'label' => 'Chain popups',
  'description' => 'Shows (or hides) a popup only for visitors who saw, closed or sent another popup or form — e.g. after closing the newsletter popup, offer the coupon popup on the next page. Same-page opening: trigger js_event with CES.open(id).',
  'input' => [
    'id' => $S::int('The popup to show or hide.'),
    'action' => $S::enum(['show', 'hide', 'off'], 'Show only for / hide for those visitors, or remove the rule.'),
    'event' => $S::enum(['saw', 'closed', 'sent'], 'What they did.'),
    'popups' => $S::ids('Popup ids they did it with.'),
    'forms' => $S::ids('Form ids they sent.'),
  ],
  'required' => ['id', 'action'],
]);

$pro('popups-timer', [
  'module' => 'popups',
  'label' => 'Countdown in a popup',
  'description' => 'Adds a countdown to a popup or changes one: to a date and time, or minutes from when the visitor sees it; what happens at zero; size, style, shape and labels.',
  'input' => [
    'id' => $S::int('Popup id.'),
    'element' => $S::str('An existing timer element to change (else one is added).'),
    'parent' => $S::str('Column to add it to (default the main one).'),
    'type' => $S::enum(['datetime', 'session'], 'To a date (datetime) or minutes per visitor (session).'),
    'date' => $S::str('datetime: end, YYYY-MM-DD HH:MM (site time).'),
    'minutes' => $S::int('session: minutes.', ['minimum' => 1]),
    'on_expire' => $S::enum(['none', 'hide_timer', 'close_popup', 'reload_page'], 'At zero.'),
    'size' => $S::enum(['s', 'm', 'l', 'xl'], 'Size.'),
    'style' => $S::enum(['black', 'white', 'custom'], 'Style.'),
    'shape' => $S::enum(['square', 'rounded', 'circle'], 'Shape.'),
    'show' => $S::strs('Parts: year, month, days, hours, minutes, seconds.'),
    'labels' => $S::enum(['under', 'upper', 'hide'], 'Labels.'),
    'bg_color' => $S::str('custom: background colour.'),
    'text_color' => $S::str('custom: text colour.'),
  ],
  'required' => ['id'],
]);

$pro('popups-shop-rules', [
  'module' => 'popups',
  'label' => 'WooCommerce targeting of a popup (PRO rules)',
  'description' => 'Shows a popup by what the visitor bought or spent: bought / did not buy products or categories, spent at least, orders at least, hide on products they bought, product page on sale / out of stock / in stock, items or total in the cart, and the "added to cart" trigger. (Cart empty / not empty, cart total and has ordered are Free in popups-rules.)',
  'input' => [
    'id' => $S::int('Popup id.'),
    'bought_rule' => $S::enum(['', 'bought', 'not_bought'], 'Bought or did not buy…'),
    'bought' => $S::strs('…these products or categories ("post:ID", "term:product_cat:ID").'),
    'spent_min' => $S::num('Spent at least.'),
    'orders_min' => $S::int('Orders at least.'),
    'hide_bought_this' => $S::bool('Hide on a product page the visitor bought.'),
    'product_state' => $S::enum(['', 'on_sale', 'out_of_stock', 'in_stock'], 'Only on product pages in this state.'),
    'cart_items_min' => $S::int('Cart has at least N items.'),
    'cart_items_max' => $S::int('Cart has at most N items.'),
    'cart_total_min' => $S::num('Cart total at least.'),
    'cart_total_max' => $S::num('Cart total at most.'),
    'added_to_cart' => $S::bool('Open when a product is added to the cart.'),
  ],
  'required' => ['id'],
]);

$pro('forms-partial-entries', [
  'module' => 'forms',
  'label' => 'Partial entries of a form',
  'description' => 'Keeps what visitors typed even when they never press Send (with an email they become a contact tagged form-partial, for a follow-up automation).',
  'input' => ['id' => $S::int('Form id.'), 'on' => $S::bool('On or off.')],
  'required' => ['id', 'on'],
]);

$pro('forms-content-lock', [
  'module' => 'forms',
  'label' => 'Content locker and auto insert',
  'description' => 'Puts a form into posts by itself (after paragraph N or at the end, on these post types) and can lock the rest of the post until the visitor sends the form.',
  'input' => [
    'id' => $S::int('Form id.'),
    'insert' => $S::enum(['', 'after_paragraph', 'end'], 'Where in posts ("" = off).'),
    'paragraph' => $S::int('After which paragraph (1–50).', ['minimum' => 1, 'maximum' => 50]),
    'post_types' => $S::strs('Post types (default post).'),
    'lock' => $S::bool('Lock the rest of the post until sent (needs after_paragraph).'),
  ],
  'required' => ['id'],
  // the form goes into every post of these types (and may lock them): a site-wide live change
  'confirm' => function ($a) {
    $where = (string) ($a['insert'] ?? '');
    $r = CesAiFormsPpsgen::row((int) $a['id']);
    if ($where === '' || !$r) {
      return null;
    }
    $types = implode(', ', array_map('sanitize_key', (array) ($a['post_types'] ?? ['post'])) ?: ['post']);
    $pos = $where === 'end' ? __('at the end', 'popup-by-supsystic') : sprintf(__('after paragraph %d', 'popup-by-supsystic'), max(1, (int) ($a['paragraph'] ?? 1)));
    $s = sprintf(__('Put the form “%1$s” into every published %2$s, %3$s.', 'popup-by-supsystic'), $r['name'], $types, $pos);
    if (!empty($a['lock'])) {
      $s .= ' ' . __('The rest of each post is locked until the visitor sends the form.', 'popup-by-supsystic');
    }
    return ['category' => 'live', 'count' => 1, 'summary' => $s];
  },
]);

$pro('forms-coupon', [
  'module' => 'forms',
  'label' => 'Unique WooCommerce coupon for a form',
  'description' => 'Each person who sends the form gets their own WooCommerce coupon (shown after sending and as {{coupon.code}} in emails): amount, percent or fixed, days valid, prefix, free shipping, only for their email, one use.',
  'input' => [
    'id' => $S::int('Form id.'),
    'on' => $S::bool('On or off.'),
    'amount' => $S::num('Discount.'),
    'type' => $S::enum(['percent', 'fixed'], 'Percent or fixed amount.'),
    'days' => $S::int('Days valid (0 = no end).', ['minimum' => 0]),
    'prefix' => $S::str('Code prefix (up to 12 letters).'),
    'free_shipping' => $S::bool('Free shipping.'),
    'email_lock' => $S::bool('Only for the sender\'s email.'),
    'one_use' => $S::bool('One use.'),
  ],
  'required' => ['id'],
  // coupons for everyone who sends a live form: the person sees the discount and its limits and says yes
  'confirm' => function ($a) {
    $r = CesAiFormsPpsgen::row((int) $a['id']);
    if (!$r) {
      return null;
    }
    $s = (array) $r['settings'];
    $type = ($a['type'] ?? ($s['coupon_type'] ?? 'percent')) === 'fixed' ? 'fixed' : 'percent';
    $amount = isset($a['amount']) ? (float) $a['amount'] : (float) ($s['coupon_amount'] ?? 10);
    if ($amount < 0 || ($type === 'percent' && $amount > 100)) {
      return new WP_Error('bad_amount', __('A percent discount is 0–100, an amount is 0 or more.', 'popup-by-supsystic'));
    }
    $on = isset($a['on']) ? !empty($a['on']) : (string) ($s['coupon_on'] ?? '0') === '1';
    if (!$on || empty($r['active'])) {
      return null;
    }
    $limits = [];
    $limits[] = (isset($a['email_lock']) ? !empty($a['email_lock']) : (string) ($s['coupon_email_lock'] ?? '1') === '1') ? __('only for the sender\'s email', 'popup-by-supsystic') : __('for any email', 'popup-by-supsystic');
    $limits[] = (isset($a['one_use']) ? !empty($a['one_use']) : (string) ($s['coupon_one_use'] ?? '1') === '1') ? __('one use', 'popup-by-supsystic') : __('any number of uses', 'popup-by-supsystic');
    if (isset($a['free_shipping']) ? !empty($a['free_shipping']) : (string) ($s['coupon_free_shipping'] ?? '0') === '1') {
      $limits[] = __('free shipping', 'popup-by-supsystic');
    }
    $off = $type === 'percent' ? sprintf('%s%%', $amount + 0) : sprintf(__('%s off', 'popup-by-supsystic'), $amount + 0);
    return ['category' => 'live', 'count' => 1, 'summary' => sprintf(__('Everyone who sends the live form “%1$s” gets their own coupon: %2$s (%3$s).', 'popup-by-supsystic'), $r['name'], $off, implode(', ', $limits))];
  },
]);

$pro('forms-product-alert', [
  'module' => 'forms',
  'label' => 'Product alerts form',
  'description' => 'Makes a form on a product page a "tell me" form: back in stock or price drop. People who send it get the alert email by the automation that starts on that event (automations-shop-trigger woox_back_in_stock / woox_price_drop).',
  'input' => ['id' => $S::int('Form id.'), 'watch' => $S::enum(['', 'stock', 'price'], 'What to watch ("" = off).')],
  'required' => ['id'],
]);

$pro('automations-shop-trigger', [
  'module' => 'campaigns',
  'label' => 'WooCommerce start of an automation',
  'description' => 'Starts an automation from the shop: first order, bought a product or category, order over a total, refund, no order for N days, abandoned cart (after N hours, with an optional coupon %), back in stock, price drop. (Order placed / completed are Free in automations-update.) Emails can use {{cart.items}}, {{cart.total}}, {{cart.restore_url}}, {{cart.coupon}}, {{product.name}}, {{product.url}}, {{product.price}}, {{coupon.code}}.',
  'input' => [
    'id' => $S::int('Automation id.'),
    'event' => $S::enum(['', 'woox_first_order', 'woox_bought_product', 'woox_bought_category', 'woox_order_total', 'woox_refunded', 'woox_no_order_days', 'woox_abandoned_cart', 'woox_back_in_stock', 'woox_price_drop'], 'The shop event ("" = no shop event).'),
    'products' => $S::ids('woox_bought_product: product ids.'),
    'categories' => $S::ids('woox_bought_category: category ids.'),
    'total' => $S::num('woox_order_total: at least this total.'),
    'days' => $S::int('woox_no_order_days: days without an order (1–730).', ['minimum' => 1, 'maximum' => 730]),
    'hours' => $S::int('woox_abandoned_cart: hours after leaving (1–168).', ['minimum' => 1, 'maximum' => 168]),
    'coupon_percent' => $S::int('woox_abandoned_cart: coupon % in the email (0 = none, up to 90).', ['minimum' => 0, 'maximum' => 90]),
  ],
  'required' => ['id', 'event'],
]);

$pro('newsletters-subject-test', [
  'module' => 'campaigns',
  'label' => 'A/B test of newsletter subjects',
  'description' => 'With several subjects (one per line), sends them to a test share first and the winner (most opens after the wait) to everyone else. Results in campaigns-stats › subject_test.',
  'input' => ['id' => $S::int('Newsletter id.'), 'test_percent' => $S::enum(['10', '20', '30', '50'], 'Share of the list in the test.'), 'wait_hours' => $S::enum(['1', '2', '4', '8', '24'], 'Hours before the winner goes out.'), 'subjects' => $S::strs('The subjects to test (2 or more).')],
  'required' => ['id'],
]);

$pro('contacts-files', [
  'module' => 'contacts',
  'label' => 'Files of contacts',
  'description' => 'Files contacts uploaded with forms: list them (name, type, size, form, date) or delete one.',
  'input' => ['contact_id' => $S::int('Only this contact.'), 'form_id' => $S::int('Only this form.'), 'delete_id' => $S::int('Delete this file.')],
  'pii' => true,
  'confirm' => function ($a) {
    return !empty($a['delete_id']) ? ['category' => 'delete', 'count' => 1, 'summary' => sprintf(__('Delete the uploaded file #%d. This cannot be undone.', 'popup-by-supsystic'), (int) $a['delete_id'])] : null;
  },
]);
