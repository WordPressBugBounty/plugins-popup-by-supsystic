/* CES AI: Settings › AI & MCP — the MCP switch (with "What this opens" before it goes on), copy, check, disconnect */
jQuery(function ($) {
  'use strict';
  const L = window.ppsgenAiAdmin || {};
  const T = L.t || {};
  const $card = $('.cesAiMcp');
  if (!$card.length) return;
  const post = (action, data) => $.post(L.ajax, Object.assign({ action: 'ppsgen_ai_' + action, nonce: L.nonce }, data || {}));
  const fail = () => window.alert(T.error || 'Error');
  const $modal = $('.cesAiModal');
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
