/* global jQuery */
/**
 * CES 2.3.0: the form inside the popup editor.
 * - Popup editor, a Form element selected: a card under the form list (name, fields, where else the form is used) with
 *   Edit form (the full form editor in a side panel over the popup editor), ↗ (a new tab), ↻ (redraw the preview) and
 *   + New form (an empty form, picked and opened in the panel).
 * - Form editor (in the panel or any tab): after Save it tells the popup editor (postMessage to its parent, same origin
 *   only; BroadcastChannel / storage for other tabs), which closes the panel and redraws the preview.
 * The panel's iframe is the same admin page with ppsgen_embed=1 (look only: the same nonce and rights).
 */
(function ($) {
  const C = window.ppsgenFormPanel || {};
  const T = C.l10n || {};
  const CHANNEL = 'ppsgen-forms';
  const KEY = 'ppsgenFormSaved';
  const esc = (s) => String(s === undefined || s === null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

  /* ------------------------------------------------------------------ the form editor: "saved" goes out */
  if (C.page === 'form_edit') {
    const announce = (id) => {
      const msg = { type: 'ppsgen-form-saved', id: parseInt(id, 10) || 0, at: Date.now() + Math.random() };
      if (C.embed && window.parent && window.parent !== window) {
        window.parent.postMessage(msg, window.location.origin);
      }
      try {
        const bc = new BroadcastChannel(CHANNEL);
        bc.postMessage(msg);
        bc.close();
      } catch (e) {}
      try {
        window.localStorage.setItem(KEY, JSON.stringify(msg));
      } catch (e) {}
    };
    $(document).ajaxSuccess((event, xhr, settings, data) => {
      let action = '';
      let objId = '';
      try {
        const q = new URLSearchParams(typeof settings.data === 'string' ? settings.data : '');
        action = q.get('action') || '';
        objId = q.get('obj_id') || '';
      } catch (e) {}
      const json = data && typeof data === 'object' ? data : xhr.responseJSON;
      if (action === 'editForm' && json && json.success) {
        announce(objId || (json.data && json.data.obj_id) || C.id);
      }
    });
    if (C.embed) {
      document.documentElement.classList.remove('wp-toolbar');
      // Esc in the panel's page closes the panel (the parent asks first when there are changes)
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && window.parent && window.parent !== window) {
          window.parent.postMessage({ type: 'ppsgen-form-panel-esc' }, window.location.origin);
        }
      });
    }
    return;
  }
  if (C.page !== 'popup_edit') {
    return;
  }

  /* ------------------------------------------------------------------ the popup editor: card and panel */
  const post = (action, data) => $.post(C.ajax, Object.assign({ action, plugin: 'ppsgen', mod: 'form', nonce_code: C.nonce }, data || {}));
  const row = () => $('.ppsgenComponentRow[data-field-type="form"]').first();
  const select = () => row().find('select').first();
  let rendered = null;
  let card = null;

  const refreshPreview = () => {
    $('.ppsgenLivePreviewRefresh').first().trigger('click');
  };

  const toast = (text) => {
    const $t = $('<div class="cesFormToast" role="status"></div>').text(text).appendTo(document.body);
    requestAnimationFrame(() => $t.addClass('is-on'));
    setTimeout(() => {
      $t.removeClass('is-on');
      setTimeout(() => $t.remove(), 300);
    }, 2600);
  };

  const ensureCard = () => {
    const $opt = row().find('.ppsgenComponentOption').first();
    if (!$opt.length) {
      return null;
    }
    let $card = $opt.find('.cesFormCard');
    if (!$card.length) {
      $card = $('<div class="cesFormCard" aria-live="polite"></div>').appendTo($opt);
    }
    return $card;
  };

  const actions = (d) =>
    '<div class="cesFormCardActs">' +
    (d
      ? `<button type="button" class="ppsgenBtnPrimary cesFormEdit"><span class="dashicons dashicons-edit" aria-hidden="true"></span>${esc(T.editForm)}</button>` +
        `<a class="ppsgenBtnSecondary cesFormIcon" href="${esc(d.edit_url)}" target="_blank" rel="noopener" title="${esc(T.newTab)}" aria-label="${esc(T.newTab)}"><span class="dashicons dashicons-external" aria-hidden="true"></span></a>` +
        `<button type="button" class="ppsgenBtnSecondary cesFormIcon cesFormRefresh" title="${esc(T.refresh)}" aria-label="${esc(T.refresh)}"><span class="dashicons dashicons-update" aria-hidden="true"></span></button>`
      : '') +
    `<button type="button" class="ppsgenBtnSecondary cesFormNew"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>${esc(T.newForm)}</button>` +
    '</div>';

  const render = (id) => {
    const $card = ensureCard();
    if (!$card) {
      return;
    }
    rendered = String(id || '');
    if (!id) {
      card = null;
      $card.html(`<p class="cesFormCardNote">${esc(T.noForm)}</p>${actions(null)}`);
      return;
    }
    $card.addClass('is-loading');
    post('formPanelCard', { form_id: id, popup_id: C.id })
      .done((r) => {
        if (String(id) !== rendered) {
          return;
        }
        if (!r || !r.success) {
          card = null;
          $card.html(`<p class="cesFormCardNote">${esc((r && r.data && r.data.message) || T.error)}</p>${actions(null)}`);
          return;
        }
        card = r.data;
        const shared = card.popups > 0 || card.pages > 0;
        $card.html(
          '<div class="cesFormCardHead"><span class="dashicons dashicons-feedback" aria-hidden="true"></span>' +
            `<b class="cesFormCardName">${esc(card.name)}</b><span class="cesFormCardMeta">${esc(card.fields_text)}</span></div>` +
            `<p class="cesFormCardUse${shared ? ' is-shared' : ''}">${esc(card.used_text)}</p>` +
            actions(card)
        );
      })
      .fail(() => $card.html(`<p class="cesFormCardNote">${esc(T.error)}</p>${actions(null)}`))
      .always(() => $card.removeClass('is-loading'));
  };

  // the form element's options show when a Form element is selected: follow its list
  setInterval(() => {
    const $r = row();
    if (!$r.length || !$r.is(':visible')) {
      return;
    }
    const v = String(select().val() || '');
    if (v !== rendered) {
      render(v);
    }
  }, 600);
  $(document).on('change', '.ppsgenComponentRow[data-field-type="form"] select', function () {
    render(String($(this).val() || ''));
  });

  /* ------------------------------------------------------------------ the side panel */
  let panel = null;
  let panelFormId = 0;
  let lastFocus = null;

  const frameWin = () => {
    try {
      return panel ? panel.find('iframe')[0].contentWindow : null;
    } catch (e) {
      return null;
    }
  };
  const hasChanges = () => {
    try {
      const w = frameWin();
      return !!(w && w.ppsgenUnsavedGuard && w.ppsgenUnsavedGuard.any());
    } catch (e) {
      return false;
    }
  };
  const closePanel = (force) => {
    if (!panel) {
      return true;
    }
    if (!force && hasChanges() && !window.confirm(T.unsaved)) {
      return false;
    }
    const $p = panel;
    panel = null;
    panelFormId = 0;
    $p.removeClass('is-open');
    document.body.classList.remove('cesFormPanelOpen');
    setTimeout(() => $p.remove(), 250);
    if (lastFocus && lastFocus.focus) {
      lastFocus.focus();
    }
    return true;
  };
  const openPanel = (d) => {
    if (panel && !closePanel()) {
      return;
    }
    lastFocus = document.activeElement;
    panelFormId = parseInt(d.id, 10) || 0;
    const title = String(T.panelTitle || '%s').replace('%s', d.name);
    panel = $(
      `<div class="cesFormPanel" role="dialog" aria-modal="true" aria-label="${esc(title)}">` +
        '<div class="cesFormPanelShade"></div>' +
        '<div class="cesFormPanelBox">' +
        `<div class="cesFormPanelBar"><span class="dashicons dashicons-feedback" aria-hidden="true"></span><b class="cesFormPanelTitle">${esc(title)}</b>` +
        `<a class="cesFormPanelBtn" href="${esc(d.edit_url)}" target="_blank" rel="noopener" title="${esc(T.newTab)}" aria-label="${esc(T.newTab)}"><span class="dashicons dashicons-external" aria-hidden="true"></span></a>` +
        `<button type="button" class="cesFormPanelBtn cesFormPanelClose" title="${esc(T.close)}" aria-label="${esc(T.close)}"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></div>` +
        `<div class="cesFormPanelBody"><div class="cesFormPanelLoading">${esc(T.loading)}</div><iframe title="${esc(title)}"></iframe></div>` +
        '</div></div>'
    ).appendTo(document.body);
    const frame = panel.find('iframe')[0];
    frame.addEventListener('load', () => panel && panel.addClass('is-loaded'));
    // the same site's admin page only (the URL comes from the server's admin_url)
    const url = new URL(d.panel_url, window.location.href);
    if (url.origin !== window.location.origin) {
      return;
    }
    frame.src = url.href;
    document.body.classList.add('cesFormPanelOpen');
    requestAnimationFrame(() => panel && panel.addClass('is-open'));
    panel.find('.cesFormPanelClose').trigger('focus');
  };
  $(document).on('click', '.cesFormPanelClose, .cesFormPanelShade', (e) => {
    e.preventDefault();
    closePanel();
  });
  document.addEventListener('keydown', (e) => {
    if (panel && e.key === 'Escape') {
      e.preventDefault();
      closePanel();
    }
  });

  // the card's buttons
  $(document).on('click', '.cesFormEdit', (e) => {
    e.preventDefault();
    if (card) {
      openPanel(card);
    }
  });
  $(document).on('click', '.cesFormRefresh', (e) => {
    e.preventDefault();
    refreshPreview();
  });
  $(document).on('click', '.cesFormNew', function (e) {
    e.preventDefault();
    const $b = $(this).prop('disabled', true);
    const popupName = String($('#ppsgenEditObjFormPopup [name$="[name]"]').first().val() || '').trim();
    post('formPanelNew', { name: popupName ? String(T.formOf || '%s').replace('%s', popupName) : '' })
      .done((r) => {
        if (!r || !r.success) {
          window.alert((r && r.data && r.data.message) || T.error);
          return;
        }
        const $s = select();
        if (!$s.find(`option[value="${parseInt(r.data.id, 10)}"]`).length) {
          $s.append($('<option></option>').val(String(r.data.id)).text(r.data.name));
        }
        $s.val(String(r.data.id)).trigger('change');
        post('formPanelCard', { form_id: r.data.id, popup_id: C.id }).done((c) => {
          if (c && c.success) {
            card = c.data;
            rendered = '';
            openPanel(c.data);
          }
        });
      })
      .fail(() => window.alert(T.error))
      .always(() => $b.prop('disabled', false));
  });

  /* ------------------------------------------------------------------ "saved": the panel, another tab */
  const seen = new Set();
  const usesForm = (id) => {
    if (String(select().val() || '') === String(id)) {
      return true;
    }
    return $('[name$="[form_id]"]').filter((_, el) => String(el.value) === String(id)).length > 0 || (card && String(card.id) === String(id));
  };
  const saved = (m) => {
    if (!m || m.type !== 'ppsgen-form-saved' || seen.has(m.at)) {
      return;
    }
    seen.add(m.at);
    if (panel && panelFormId === parseInt(m.id, 10)) {
      closePanel(true);
    }
    if (!usesForm(m.id)) {
      return;
    }
    refreshPreview();
    rendered = '';
    toast(T.saved);
  };
  window.addEventListener('message', (e) => {
    // only this site, only the panel's own page
    if (e.origin !== window.location.origin || !panel || e.source !== frameWin()) {
      return;
    }
    const m = e.data || {};
    if (m.type === 'ppsgen-form-saved') {
      saved(m);
    } else if (m.type === 'ppsgen-form-panel-esc') {
      closePanel();
    }
  });
  try {
    const bc = new BroadcastChannel(CHANNEL);
    bc.onmessage = (e) => saved(e.data);
  } catch (e) {}
  window.addEventListener('storage', (e) => {
    if (e.key === KEY && e.newValue) {
      try {
        saved(JSON.parse(e.newValue));
      } catch (x) {}
    }
  });
})(jQuery);
