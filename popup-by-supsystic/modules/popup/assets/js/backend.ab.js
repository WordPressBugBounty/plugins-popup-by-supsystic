/*
 * Cd: the A/B card on a popup's Stats tab: add a variant (opens it), switch the test, split the traffic, give all the
 * traffic to one look, take a variant out, let the winner be picked by itself. Each change is saved at once and the
 * Stats tab is drawn again.
 */
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenAbL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);

  $(function () {
    const $card = $('.cesAb[data-obj]');
    if (!$card.length) return;
    const id = $card.data('obj');
    const call = (action, data) =>
      $.post(ajaxurl, Object.assign({ plugin: 'ppsgen', mod: $card.data('mod') === 'form' ? 'form' : window.ppsgenPopupController || 'popup', action, obj_id: id, nonce_code: (window.ppsgenAjax && ppsgenAjax.nonce) || '' }, data || {}));
    const done = (res) => {
      if (res && res.success) {
        const g = window.ppsgenUnsavedGuard;
        if (g && g.dirty) Object.keys(g.dirty).forEach((k) => (g.dirty[k] = false));
        const u = new URL(window.location.href);
        u.searchParams.set('obj_edit_active_tab', $card.data('mod') === 'form' ? 'submits' : 'stats');
        window.location.href = u.toString();
      } else if ($.fn.ppsgenShowPopupNotice) {
        $().ppsgenShowPopupNotice({ status: 'error', msg: (res && res.data && res.data.message) || t('error', 'Something went wrong. Try again.') });
      }
    };
    const save = () => {
      const weights = {};
      $card.find('.cesAbWeight').each((_, el) => (weights[el.getAttribute('data-id')] = el.value));
      return call('abSave', { on: $card.find('.cesAbOnInput').is(':checked') ? '1' : '0', auto: $card.find('.cesAbAutoInput').is(':checked') ? '1' : '0', weights });
    };

    $card.on('click', '.cesAbAdd', function () {
      $(this).prop('disabled', true);
      call('abAddVariant').done((res) => {
        if (res && res.success && res.data.edit) {
          if (window.confirm(t('openNew', 'The variant is ready, a copy of this popup. Open it now to change its look?'))) {
            window.location.href = res.data.edit;
            return;
          }
        }
        done(res);
      });
    });
    $card.on('click', '.cesAbSave', () => save().done(done));
    $card.on('change', '.cesAbOnInput', () => save().done(done));
    $card.on('click', '.cesAbUse', function () {
      call('abUseWinner', { winner: this.getAttribute('data-id') }).done(done);
    });
    $card.on('click', '.cesAbBack', () => call('abUseWinner', { winner: 0 }).done(done));
    $card.on('click', '.cesAbRemove', function () {
      if (!window.confirm(t('remove', 'Take this variant out of the test? The popup itself stays, switched off.'))) return;
      call('abRemoveVariant', { variant: this.getAttribute('data-id') }).done(done);
    });
    // the share of each look follows the numbers
    $card.on('input', '.cesAbWeight', () => {
      const $w = $card.find('.cesAbWeight');
      const total = $w.toArray().reduce((s, el) => s + Math.max(0, parseInt(el.value, 10) || 0), 0) || 1;
      $w.each((_, el) => $(el).next('small').text(Math.round((Math.max(0, parseInt(el.value, 10) || 0) / total) * 100) + '%'));
    });
  });
})(window.jQuery);
