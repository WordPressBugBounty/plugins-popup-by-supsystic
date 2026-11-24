/**
 * Design of the plugin pages. When an old jQuery UI dialog opens it is centered under the admin bar, and the buttons
 * that only close it (Cancel, Close, No) are marked plain, so the action button is the only dark one. It runs a tick
 * later: the plugin's own handler of the same event rewrites the classes of the buttons first.
 */
(function ($) {
  'use strict';

  var plain = /^(cancel|close|no|back|отмена|закрыть|нет|назад)$/i;

  $(document).on('dialogopen', function (event) {
    var $dialog = $(event.target).closest('.ui-dialog');
    if (!$dialog.length) {
      return;
    }
    $dialog.addClass('pps-dlg-center');
    setTimeout(function () {
      var $buttons = $dialog.find('.ui-dialog-buttonset button');
      $buttons.each(function () {
        var $button = $(this);
        $button.toggleClass('pps-dlg-plain', plain.test($.trim($button.text())));
      });
      // The first button that is not Cancel / Close is the action of the dialog
      $buttons.removeClass('pps-dlg-main').not('.pps-dlg-plain').first().addClass('pps-dlg-main');
    }, 0);
  });

  // While the head bar sticks to the top (the plugin's sticky script makes it fixed) it keeps the width of the content
  // column, so the actions on its right stay on screen
  function fitStickyBar() {
    var $bar = $('.supsystic-breadcrumbs.supsystic-sticky-active'),
      $column = $('.supsystic-plugin .supsystic-container:first');
    if ($bar.length && $column.length) {
      $bar.outerWidth($column.outerWidth());
    }
  }
  $(document).on('startSticky', '.supsystic-breadcrumbs', fitStickyBar);
  $(document).on('stopSticky', '.supsystic-breadcrumbs', function () {
    $(this).css('width', '');
  });
  $(window).on('resize', fitStickyBar);

  // The PopupToCES30 code chip outside the move banner (Overview): a click copies it
  $(document).on('click', '.pps-ui [data-ppsgen-cmb-copy]', function (event) {
    if ($(this).closest('[data-ppsgen-cmb]').length) {
      return; // the banner copies its own chip
    }
    event.preventDefault();
    var $button = $(this),
      code = String($button.attr('data-ppsgen-cmb-copy')),
      done = function () {
        $button.find('.ppsgen-cmb-coupon-copied').text($button.attr('data-copied') || 'Copied');
        $button.addClass('is-copied');
        setTimeout(function () {
          $button.removeClass('is-copied');
        }, 1600);
      },
      fallback = function () {
        var $tmp = $('<textarea readonly>').val(code).css({ position: 'fixed', left: '-9999px' }).appendTo('body');
        $tmp.get(0).select();
        try {
          document.execCommand('copy');
          done();
        } catch (e) {}
        $tmp.remove();
      };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(code).then(done, fallback);
      return;
    }
    fallback();
  });

  // The main action of a screen is navy, other buttons stay plain even when their markup says primary
  $(function () {
    // On/off settings of the Settings page are switches
    $('.pps-settings-form .form-table input[type="checkbox"]').addClass('pps-sw');
    $('#ppsSettingsSaveBtn, .ppsPopupSaveBtn, #ppsCreatePopupForm button.button-primary, #ppsLicenseForm button.button-primary').addClass('pps-ui-main');
  });
})(jQuery);
