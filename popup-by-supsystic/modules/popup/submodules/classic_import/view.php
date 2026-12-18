<?php

if (!defined('ABSPATH')) {
  exit();
}

class ClassicImportSubmoduleViewPpsgen extends BaseViewPpsgen
{
  public function renderImportPage($params)
  {
    $scan = $this->getModel()->scan();
    $this->assign([
      'scan' => $scan,
      'popupsUrl' => admin_url('admin.php?page=ppsgen&tab=popup_list'),
      'classicUrl' => admin_url('admin.php?page=popup-wp-supsystic'),
    ]);
    // The list is drawn by the script from this data (the same data the AJAX calls return)
    wp_add_inline_script('ppsgen-backend-classic-import', 'window.ppsgenClassicImportData = ' . wp_json_encode(['scan' => $scan], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
    return $this->renderTpl('import', 'popup', 'classic_import');
  }

  public function getJsStrings(): array
  {
    return [
      'moveAll' => __('Move all popups', 'popup-by-supsystic'),
      'moveAllN' => __('Move all %d popups', 'popup-by-supsystic'),
      'moveSelected' => __('Move selected (%d)', 'popup-by-supsystic'),
      'moving' => __('Moving your popups…', 'popup-by-supsystic'),
      'moved' => __('Moved', 'popup-by-supsystic'),
      'ready' => __('Ready to move', 'popup-by-supsystic'),
      'inactive' => __('Off in Classic Popup', 'popup-by-supsystic'),
      'onSite' => __('Shows on the site: %s', 'popup-by-supsystic'),
      'classic' => __('the Classic popup', 'popup-by-supsystic'),
      'ces' => __('the CES copy', 'popup-by-supsystic'),
      'none' => __('none (both off)', 'popup-by-supsystic'),
      'useCes' => __('Use the CES copy on the site', 'popup-by-supsystic'),
      'useClassic' => __('Back to the Classic popup', 'popup-by-supsystic'),
      'useCesConfirm' => __('Switch the CES copy on and the Classic popup off? Links, menu items and shortcodes that open the Classic popup will open the CES copy. You can switch back here at any time.', 'popup-by-supsystic'),
      'useClassicConfirm' => __('Switch the Classic popup back on and the CES copy off? The links, menu items and shortcodes switched to the CES copy get their Classic text back.', 'popup-by-supsystic'),
      /* translators: 1: number of links and shortcodes, 2: number of places */
      'switchedOn' => __('The CES copy is on the site. %1$d links, menu items and shortcodes in %2$d places now open it; anything else that names the Classic popup opens the CES copy too.', 'popup-by-supsystic'),
      'switchedBack' => __('The Classic popup is back on the site; %d places got their Classic links back.', 'popup-by-supsystic'),
      'linksSwitched' => __('Links switched to the CES copy: %d in', 'popup-by-supsystic'),
      /* translators: 1: coupon code, 2: discount in percent */
      'couponTitle' => __('Coupon %1$s: −%2$d%% on CES PRO', 'popup-by-supsystic'),
      'couponText' => __('CES PRO adds more display and closing rules, PRO popup elements and no limit on contacts in bulk moves. The button puts CES PRO in the cart with your coupon.', 'popup-by-supsystic'),
      'couponBtn' => __('Get CES PRO', 'popup-by-supsystic'),
      'copy' => __('Copy', 'popup-by-supsystic'),
      'copied' => __('Copied', 'popup-by-supsystic'),
      'openInCes' => __('Edit in CES', 'popup-by-supsystic'),
      'cesPopup' => __('CES popup #%d (off until you use it)', 'popup-by-supsystic'),
      'views' => __('%d views', 'popup-by-supsystic'),
      'subscribers' => __('%d subscribers', 'popup-by-supsystic'),
      'oneSubscriber' => __('1 subscriber', 'popup-by-supsystic'),
      'noSubscribers' => __('No subscribers', 'popup-by-supsystic'),
      'empty' => __('Classic Popup has no popups of yours on this site.', 'popup-by-supsystic'),
      'noSource' => __('Classic Popup data was not found on this site.', 'popup-by-supsystic'),
      'resultTitle' => __('Done: %1$d moved, %2$d already in CES', 'popup-by-supsystic'),
      'resultLead' => __('Each popup below is now a CES popup made of normal builder elements: open it in the editor to change any text, colour or setting. It stays off until you choose "Use the CES copy on the site"; until then the Classic popup keeps showing as before.', 'popup-by-supsystic'),
      'movedList' => __('Moved', 'popup-by-supsystic'),
      'skippedList' => __('Not moved', 'popup-by-supsystic'),
      'skippedNone' => __('Everything of this popup was moved.', 'popup-by-supsystic'),
      'proList' => __('Works with CES PRO', 'popup-by-supsystic'),
      'proNote' => __('Moved and kept in the popup settings: they work as soon as CES PRO is active. Until then the popup works without them.', 'popup-by-supsystic'),
      'alreadyMoved' => __('Already in CES, nothing was copied twice.', 'popup-by-supsystic'),
      'contacts' => __('Subscribers: %1$d new CES contacts, %2$d already were contacts.', 'popup-by-supsystic'),
      'limit' => __('CES Free adds up to %d contacts in bulk moves: the rest of the subscribers were not added.', 'popup-by-supsystic'),
      'error' => __('Something went wrong. Nothing was changed in Classic Popup. Please try again.', 'popup-by-supsystic'),
      'selectAll' => __('Select all', 'popup-by-supsystic'),
      'subscribersOption' => __('Add the subscribers to CES contacts (tag "classic-popup")', 'popup-by-supsystic'),
      'again' => __('Move again (replaces the CES copy)', 'popup-by-supsystic'),
      'againConfirm' => __('Make a new CES copy of the selected popups? Their current CES copies will be deleted.', 'popup-by-supsystic'),
    ];
  }
}
