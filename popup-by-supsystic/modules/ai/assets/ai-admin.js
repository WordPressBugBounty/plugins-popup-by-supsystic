/* CES AI: Settings › AI & MCP — the MCP switch (with "What this opens" before it goes on), copy, check, disconnect */
jQuery(function ($) {
  'use strict';
  const L = window.ppsgenAiAdmin || {};
  const T = L.t || {};
  const $card = $('.cesAiMcp');
  if (!$card.length) return;
  const post = (action, data) => $.post(L.ajax, Object.assign({ action: 'ppsgen_ai_' + action, nonce: L.nonce }, data || {}));
  const fail = () => window.alert(T.error || 'Error');
  const $modal = $('.cesAiModal').not('.cesAiAddrModal');
  const $toggle = $card.find('.cesAiMcpToggle');

  const setOn = (on) =>
    post('mcp_switch', { on: on ? 1 : 0 })
      .done((r) => (r && r.success ? window.location.reload() : fail()))
      .fail(fail);

  $toggle.on('change', function () {
    if (this.checked) {
      // off → on only after "What this opens"
      this.checked = false;
      $modal.prop('hidden', false).find('.cesAiModalYes').trigger('focus');
    } else {
      setOn(false);
    }
  });
  $modal.on('click', '.cesAiModalNo', () => $modal.prop('hidden', true));
  $modal.on('click', (e) => {
    if (e.target === $modal[0]) $modal.prop('hidden', true);
  });
  $(document).on('keydown', (e) => {
    if (e.key === 'Escape' && !$modal.prop('hidden')) $modal.prop('hidden', true);
  });
  $modal.on('click', '.cesAiModalYes', function () {
    $(this).prop('disabled', true);
    setOn(true);
  });

  $card.on('click', '.cesAiCopy', function () {
    const $b = $(this);
    const text = String($b.data('copy') || '');
    const done = () => {
      const old = $b.html();
      $b.text(T.copied || 'Copied');
      setTimeout(() => $b.html(old), 1500);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, done);
    else done();
  });

  $card.on('click', '.cesAiCheckBtn', function () {
    const $b = $(this).prop('disabled', true);
    const $list = $card.find('.cesAiCheckList').prop('hidden', false).empty().append($('<li data-state="warn">').append($('<b>').text(T.checking || '…')));
    post('mcp_check')
      .done((r) => {
        $list.empty();
        ((r && r.data && r.data.checks) || []).forEach((c) => {
          const $li = $('<li>').attr('data-state', c.state).append($('<b>').text(c.title));
          if (c.text) $li.append($('<span>').text(c.text));
          $list.append($li);
        });
      })
      .fail(fail)
      .always(() => $b.prop('disabled', false));
  });

  // The MCP address: a new random one, or the administrator's own end of it (16–64 of a-z, 0-9, -; the server checks it too)
  const keyOk = (k) => /^[a-z0-9-]{16,64}$/.test(k);
  const keyWeak = (k) => {
    const pool = (/[a-z]/.test(k) ? 26 : 0) + (/[0-9]/.test(k) ? 10 : 0) + (k.indexOf('-') >= 0 ? 1 : 0);
    const bits = k.replace(/-/g, '').length * Math.log2(Math.max(2, pool));
    if (bits < 72 || new Set(k.split('')).size < 8 || /(.)\1{3,}/.test(k)) return true;
    return ['0123', '1234', '2345', '3456', '4567', '5678', '6789', 'abcd', 'qwer', 'asdf', 'password', 'secret', 'admin', 'mcp'].some((e) => k.indexOf(e) >= 0);
  };
  const $own = $card.find('.cesAiAddrOwn');
  const $warn = $own.find('.cesAiAddrWarn');
  const $done = $card.find('.cesAiAddrDone');
  // "Change the MCP address?": the old one stops at once, connected apps connect again — Generate / Save or Cancel
  const $ask = $('.cesAiAddrModal');
  let pending = null;
  const ask = (data, weak) => {
    pending = data;
    $ask.find('.cesAiAddrModalWeak').text(weak ? T.addrWeak || '' : '').prop('hidden', !weak);
    $ask.find('.cesAiAddrModalYes').prop('disabled', false).text(data.mode === 'own' ? T.addrSave || 'Save' : T.addrGenerate || 'Generate');
    $ask.prop('hidden', false).find('.cesAiAddrModalNo').trigger('focus');
  };
  const closeAsk = () => {
    pending = null;
    $ask.prop('hidden', true);
  };
  // the new address and its Copy, in place (no reload)
  const shown = (url, mode) => {
    $card.find('.cesAiUrlCode').text(url);
    $card.find('.cesAiUrl .cesAiCopy').attr('data-copy', url).data('copy', url);
    $done.text(mode === 'own' ? T.addrOwnDone || '' : T.addrNewDone || '').prop('hidden', false);
    $card.find('.cesAiUrl').addClass('is-new');
    $own.prop('hidden', true).find('.cesAiAddrInput').val('');
    $warn.prop('hidden', true);
    $card.find('.cesAiAddrOwnBtn').attr('aria-expanded', 'false');
    $('.ppsgenMcpKeyNotice, .cesAiAddrChanged').remove();
  };
  $ask.on('click', '.cesAiAddrModalNo', closeAsk);
  $ask.on('click', (e) => {
    if (e.target === $ask[0]) closeAsk();
  });
  $(document).on('keydown', (e) => {
    if (e.key === 'Escape' && !$ask.prop('hidden')) closeAsk();
  });
  $ask.on('click', '.cesAiAddrModalYes', function () {
    if (!pending) return;
    const data = pending;
    const $b = $(this).prop('disabled', true);
    post('mcp_address', data)
      .done((r) => {
        if (r && r.success && r.data && r.data.url) {
          closeAsk();
          shown(r.data.url, data.mode);
          return;
        }
        $b.prop('disabled', false);
        window.alert((r && r.data && r.data.message) || T.error || 'Error');
      })
      .fail((x) => {
        $b.prop('disabled', false);
        window.alert((x && x.responseJSON && x.responseJSON.data && x.responseJSON.data.message) || T.error || 'Error');
      });
  });
  const ownKey = () => {
    const k = String($own.find('.cesAiAddrInput').val() || '').trim().toLowerCase();
    const msg = k === '' ? '' : !keyOk(k) ? T.addrBad : keyWeak(k) ? T.addrWeak : '';
    $warn.text(msg || '').prop('hidden', !msg);
    return k;
  };
  $card.on('click', '.cesAiAddrNew', () => ask({ mode: 'new' }, false));
  $card.on('click', '.cesAiAddrOwnBtn', function () {
    const open = $own.prop('hidden');
    $own.prop('hidden', !open);
    $(this).attr('aria-expanded', open ? 'true' : 'false');
    if (open) $own.find('.cesAiAddrInput').trigger('focus');
  });
  $card.on('input', '.cesAiAddrInput', ownKey);
  $card.on('click', '.cesAiAddrSave', function () {
    const k = ownKey();
    if (!keyOk(k)) {
      $warn.text(T.addrBad || '').prop('hidden', false);
      return;
    }
    ask({ mode: 'own', key: k }, keyWeak(k));
  });

  $('.cesAiConns').on('click', '.cesAiDisconnect', function () {
    const $b = $(this).prop('disabled', true);
    post('disconnect', { grant: $b.data('grant') })
      .done((r) => (r && r.success ? $b.closest('tr').remove() : fail()))
      .fail(fail);
  });
  $('.cesAiConns').on('click', '.cesAiDisconnectAll', () => {
    if (!window.confirm(T.disconnectAll || 'Disconnect all?')) return;
    post('disconnect_all')
      .done(() => window.location.reload())
      .fail(fail);
  });
});
