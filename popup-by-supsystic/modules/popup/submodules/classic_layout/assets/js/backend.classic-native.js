/**
 * "Migrate to CES Design" / "Back to Classic design" on the CES popup editor (classic_layout/native.php): a dialog in
 * plain words, then the request (classicNativeMigrate / classicNativeUndo) and a reload of the editor, which shows the
 * result once.
 */
(function ($) {
  'use strict';

  var C = window.ppsgenClassicNative;
  if (!C) {
    return;
  }
  var T = C.i18n || {};

  function close($dialog) {
    $dialog.remove();
    $(document).off('keydown.ppsgenClassicNative');
  }

  function open(kind) {
    var migrate = kind === 'migrate';
    var $dialog = $('<div class="ppsgenClassicNativeDialog" role="dialog" aria-modal="true"/>');
    var $box = $('<div class="ppsgenClassicNativeDialogBox"/>').appendTo($dialog);
    $('<h3 class="ppsgenClassicNativeDialogTitle"/>').text(migrate ? T.migrateTitle : T.undoTitle).appendTo($box);
    $.each((migrate ? T.migrateText : T.undoText) || [], function (i, line) {
      $('<p/>').text(line).appendTo($box);
    });
    if ($('.ppsgenObjEditSaveBtn').hasClass('ppsgenHasUnsaved')) {
      $('<p class="ppsgenClassicNativeDialogWarn"/>').text(T.unsaved).appendTo($box);
    }
    var $error = $('<p class="ppsgenClassicNativeDialogError" hidden/>').appendTo($box);
    var $buttons = $('<div class="ppsgenClassicNativeDialogButtons"/>').appendTo($box);
    var $cancel = $('<button type="button" class="ppsgenBtnSecondary ppsgenClassicNativeCancel"/>').text(T.cancel).appendTo($buttons);
    var $ok = $('<button type="button" class="ppsgenBtnPrimary ppsgenClassicNativeConfirm"/>')
      .text(migrate ? T.migrateOk : T.undoOk)
      .attr('data-cl-native-confirm', kind)
      .appendTo($buttons);
    $dialog.appendTo(document.body);
    $ok.trigger('focus');
    $cancel.on('click', function () {
      close($dialog);
    });
    $dialog.on('click', function (e) {
      if (e.target === $dialog[0] && !$ok.prop('disabled')) {
        close($dialog);
      }
    });
    $(document).on('keydown.ppsgenClassicNative', function (e) {
      if (e.key === 'Escape' && !$ok.prop('disabled')) {
        close($dialog);
      }
    });
    $ok.on('click', function () {
      $ok.prop('disabled', true).text(T.working);
      $cancel.prop('disabled', true);
      $error.prop('hidden', true).text('');
      $.post(C.ajaxUrl, {
        action: migrate ? 'classicNativeMigrate' : 'classicNativeUndo',
        plugin: 'ppsgen',
        mod: 'popup/classic_layout',
        nonce_code: C.nonce,
        id: C.popupId,
      })
        .done(function (res) {
          if (res && res.success && res.data && res.data.redirect) {
            window.location.href = res.data.redirect;
            return;
          }
          fail((res && res.data && res.data.message) || T.failed);
        })
        .fail(function () {
          fail(T.failed);
        });
    });

    function fail(message) {
      $error.text(message).prop('hidden', false);
      $ok.prop('disabled', false).text(migrate ? T.migrateOk : T.undoOk);
      $cancel.prop('disabled', false);
    }
  }

  $(document).on('click', '[data-cl-native]', function (e) {
    e.preventDefault();
    if ($(this).prop('disabled')) {
      return;
    }
    open($(this).attr('data-cl-native'));
  });
})(jQuery);
