/* CES › AI: Brand voice and Permissions saving, Activity (filters, pages, undo, CSV), copy buttons */
jQuery(function ($) {
  'use strict';
  const L = window.ppsgenAiTab || {};
  const T = L.t || {};
  const esc = (s) => $('<div>').text(String(s == null ? '' : s)).html();
  const post = (action, data) => $.post(L.ajax, Object.assign({ action: 'ppsgen_ai_' + action, nonce: L.nonce }, data || {}));
  const saved = ($form, ok) => {
    const $s = $form.find('.cesAiSaved');
    $s.text(ok ? T.saved : T.error).attr('data-ok', ok ? 1 : 0);
    if (ok) setTimeout(() => $s.text(''), 2000);
  };
  const busy = ($b, on) => $b.prop('disabled', on).toggleClass('ppsgenBtnBusy', on);

  // Brand voice
  $('.cesAiVoiceSave').on('click', function () {
    const $b = $(this);
    const $f = $('.cesAiVoice');
    const data = {};
    $f.find('[name]').each(function () {
      data['voice[' + this.name + ']'] = $(this).val();
    });
    busy($b, true);
    post('voice_save', data)
      .done((r) => saved($f, !!(r && r.success)))
      .fail(() => saved($f, false))
      .always(() => busy($b, false));
  });

  // Permissions
  const $perms = $('.cesAiPerms');
  $perms.on('change', '.ppsgenEditorLiveInput', function () {
    $(this).closest('.ppsgenEditorLive').toggleClass('ppsgenEditorLiveOn', this.checked);
  });
  $('.cesAiPermsSave').on('click', function () {
    const $b = $(this);
    const data = {};
    $perms.serializeArray().forEach((p) => {
      const name = p.name.replace(/^([^[]+)/, 'perms[$1]');
      if (name.slice(-2) === '[]') (data[name] = data[name] || []).push(p.value);
      else data[name] = p.value;
    });
    busy($b, true);
    post('perms_save', data)
      .done((r) => {
        saved($perms, !!(r && r.success));
        if (r && r.success && r.data && r.data.users) {
          $perms.find('input[name="users[]"]').each(function () {
            this.checked = r.data.users.indexOf(parseInt(this.value, 10)) !== -1;
          });
        }
      })
      .fail(() => saved($perms, false))
      .always(() => busy($b, false));
  });

  // Activity
  const $act = $('.cesAiActivity');
  if ($act.length) {
    let page = 1;
    let timer = null;
    const $tb = $act.find('tbody');
    const filters = () => {
      const f = {};
      $act.find('.cesAiFilters [name]').each(function () {
        if ($(this).val()) f[this.name] = $(this).val();
      });
      return f;
    };
    const csv = () => {
      const $a = $('.cesAiCsv');
      const u = new URL($a.attr('href'), window.location.href);
      ['source', 'status', 'since', 'tool'].forEach((k) => u.searchParams.delete(k));
      const f = filters();
      Object.keys(f).forEach((k) => u.searchParams.set(k, f[k]));
      $a.attr('href', u.toString());
    };
    const load = () => {
      const data = { page: page };
      const f = filters();
      Object.keys(f).forEach((k) => (data['f[' + k + ']'] = f[k]));
      csv();
      post('activity', data).done((r) => {
        if (!r || !r.success) return;
        const d = r.data;
        $tb.html(
          d.rows.length
            ? d.rows
                .map(
                  (x) =>
                    '<tr><td class="cesAiWhen">' + esc(x.when) + '</td><td>' + esc(x.source) + (x.client ? '<span class="cesAiHost">' + esc(x.client) + '</span>' : '') + '</td><td>' + esc(x.user) + '</td><td><code>' + esc(x.tool) + '</code>' + (x.tool_label ? '<span class="cesAiHost">' + esc(x.tool_label) + '</span>' : '') + '</td><td class="cesAiSum">' + esc(x.summary) + (x.tokens ? '<span class="cesAiHost">' + esc(String(T.tokensN || '%s').replace('%s', x.tokens.toLocaleString())) + '</span>' : '') + '</td><td><span class="cesAiStatus" data-s="' + esc(x.status) + '">' + esc(x.status_label) + '</span></td><td class="cesAiActs">' + (x.undo ? '<button type="button" class="ppsgenBtnSecondary cesAiUndo" data-id="' + x.id + '">' + esc(T.undo) + '</button>' : '') + '</td></tr>'
                )
                .join('')
            : '<tr><td colspan="7" class="cesAiEmpty">' + esc(T.empty) + '</td></tr>'
        );
        $act.find('.cesAiPageText').text(String(T.page || '%1$d / %2$d').replace('%1$d', d.page).replace('%2$d', d.pages));
        $act.find('.cesAiPrev').prop('disabled', d.page <= 1);
        $act.find('.cesAiNext').prop('disabled', d.page >= d.pages);
      });
    };
    $act.on('change', '.cesAiFilters select', () => {
      page = 1;
      load();
    });
    $act.on('input', '.cesAiFilters input', () => {
      clearTimeout(timer);
      timer = setTimeout(() => {
        page = 1;
        load();
      }, 350);
    });
    $act.on('click', '.cesAiPrev', () => {
      page = Math.max(1, page - 1);
      load();
    });
    $act.on('click', '.cesAiNext', () => {
      page += 1;
      load();
    });
    $act.on('click', '.cesAiUndo', function () {
      if (!window.confirm(T.undoAsk)) return;
      const $b = $(this).prop('disabled', true);
      post('undo', { id: $b.data('id') }).done((r) => {
        if (r && r.success) load();
        else {
          $b.prop('disabled', false);
          window.alert((r && r.data && r.data.message) || T.error);
        }
      });
    });
    load();
  }

  // Activity › Clear log: our confirmation window, then the empty list
  const $clearModal = $('.cesAiClearModal');
  $('.cesAiClearLog').on('click', function () {
    const n = parseInt($(this).attr('data-total'), 10) || 0;
    const $t = $clearModal.find('.cesAiClearText');
    $t.text(String($t.data('text')).replace('%d', n.toLocaleString()));
    $clearModal.prop('hidden', false).find('.cesAiModalNo').trigger('focus');
  });
  $clearModal.on('click', '.cesAiModalNo', () => $clearModal.prop('hidden', true));
  $clearModal.on('click', (e) => {
    if (e.target === $clearModal[0]) $clearModal.prop('hidden', true);
  });
  $(document).on('keydown', (e) => {
    if (e.key === 'Escape' && !$clearModal.prop('hidden')) $clearModal.prop('hidden', true);
  });
  $clearModal.on('click', '.cesAiClearYes', function () {
    busy($(this), true);
    post('log_clear')
      .done(() => window.location.reload())
      .fail(() => {
        busy($(this), false);
        window.alert(T.error);
      });
  });

  // Activity › Auto-cleanup
  const $clean = $('.cesAiCleanup');
  $clean.on('change', '.ppsgenEditorLiveInput', function () {
    $(this).closest('.ppsgenEditorLive').toggleClass('ppsgenEditorLiveOn', this.checked);
  });
  $clean.on('click', '.cesAiCleanupSave', function () {
    const $b = $(this);
    busy($b, true);
    post('log_cleanup_save', { on: $clean.find('.cesAiCleanupOn').prop('checked') ? 1 : 0, keep: $clean.find('.cesAiCleanupKeep').val() })
      .done((r) => {
        saved($clean, !!(r && r.success));
        const next = (r && r.success && r.data.next) || '';
        $clean.find('.cesAiCleanupNext').text(next).prop('hidden', next === '');
      })
      .fail(() => saved($clean, false))
      .always(() => busy($b, false));
  });

  // Connectors: the model of each AI provider (a tier or an exact model)
  $('.cesAiKeys').on('change', '.cesAiModelTier, .cesAiModelId', function () {
    const $p = $(this).closest('.cesAiModelPick');
    const $uses = $p.find('.cesAiModelUses');
    post('models_save', { provider: $p.data('provider'), tier: $p.find('.cesAiModelTier').val(), model: $p.find('.cesAiModelId').val() })
      .done((r) => {
        if (r && r.success) $uses.text(String(T.uses || '%s').replace('%s', r.data.uses));
      })
      .fail(() => window.alert(T.error));
  });

  // Copy buttons on Instructions (Connectors has its own in the MCP card)
  $('.cesAiInstr').on('click', '.cesAiCopy', function () {
    const $b = $(this);
    const text = String($b.data('copy') || '');
    const old = $b.html();
    const done = () => {
      $b.addClass('cesAiCopied').attr('data-tip', T.copied);
      setTimeout(() => $b.removeClass('cesAiCopied').html(old), 1400);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, done);
    else done();
  });
});
