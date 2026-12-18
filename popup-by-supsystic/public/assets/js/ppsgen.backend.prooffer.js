/**
 * CES 2.3.0: the one PRO window of the plugin. Every PRO element opens it, with its own context:
 *   <a data-ces-pro="ab_test">…</a>                        (any element; data-ces-pro-screen overrides the UTM screen)
 *   window.ppsgenProOffer.open({ feature: 'ab_test' })
 * A feature (ppsgenProOfferL10n.features) gives the tool (its landing page), a title, one line and a picture; "Also in
 * PRO" lists three things of the same tool. The older options still work: { eyebrow, title, text, list, previewHtml,
 * caption, campaign }. Prices come from the pricing configs (CesProOfferPpsgen), links get
 * utm_source=ces_plugin&utm_medium=<screen>&utm_campaign=<feature> and #pricing.
 */
(function ($) {
  const L = window.ppsgenProOfferL10n || {};
  let $win = null;
  let lastFocus = null;
  const esc = (text) => $('<div>').text(String(text ?? '')).html();

  function screenName() {
    const tab = new URLSearchParams(window.location.search).get('tab') || 'dashboard';
    return tab.replace(/[^a-z0-9_]/gi, '').toLowerCase() || 'plugin';
  }

  function landing(tool, screen, feature) {
    const base = (L.landings && (L.landings[tool] || L.landings.general)) || 'https://supsystic.com/plugins/customer-engagement-system/';
    const url = new URL(base);
    url.searchParams.set('utm_source', 'ces_plugin');
    url.searchParams.set('utm_medium', screen);
    url.searchParams.set('utm_campaign', feature);
    url.hash = 'pricing';
    return url.toString();
  }

  function build() {
    $win = $(`<div class="cesPw" id="ppsgenProOfferShared" hidden>
      <div class="cesPwBox" role="dialog" aria-modal="true" aria-labelledby="cesPwTitle">
        <button type="button" class="cesPwX" aria-label="${esc(L.close || ppsgenT('Close'))}">&times;</button>
        <div class="cesPwMain">
          <span class="cesProChip cesPwChip">${esc(L.chip || 'PRO')}</span>
          <h3 class="cesPwTitle" id="cesPwTitle"></h3>
          <p class="cesPwText"></p>
          <div class="cesPwPic"><span class="cesPwPicIcon dashicons" aria-hidden="true"></span></div>
          <figure class="cesPwPreview" hidden><div class="cesPwPreviewBox"></div><figcaption></figcaption></figure>
          <p class="cesPwMoreTitle">${esc(L.moreTitle || ppsgenT('Also in PRO'))}</p>
          <ul class="cesPwMore"></ul>
        </div>
        <aside class="cesPwSide">
          <p class="cesPwPrice">${esc(L.priceLine || '')}</p>
          <p class="cesPwLife">${esc(L.lifeLine || '')}</p>
          <p class="cesPwGuarantee"><span class="dashicons dashicons-shield" aria-hidden="true"></span>${esc(L.guarantee || ppsgenT('30-day money-back guarantee'))}</p>
          <a class="cesPwCta" href="#" target="_blank" rel="noopener noreferrer">${esc(L.cta || ppsgenT('Get CES PRO'))}</a>
          <a class="cesPwCompare" href="${esc(L.compareUrl || '#')}">${esc(L.compare || ppsgenT('Compare Free and PRO'))}</a>
        </aside>
      </div>
    </div>`).appendTo('body');
    $win.on('click', (e) => {
      if (e.target === $win[0]) close();
    });
    $win.on('click', '.cesPwX', (e) => {
      e.preventDefault();
      close();
    });
    // the CTA opens the offer in a new tab; the window closes behind it
    $win.on('click', '.cesPwCta', () => setTimeout(close, 0));
    $(document).on('keydown.cesPw', (e) => {
      if (e.key === 'Escape' && $win && !$win.prop('hidden')) close();
    });
  }

  function close() {
    if (!$win) return;
    $win.removeClass('cesPwOn');
    setTimeout(() => $win.prop('hidden', true), 160);
    if (lastFocus && document.contains(lastFocus)) lastFocus.focus();
  }

  function open(opts = {}) {
    if (!$win) build();
    lastFocus = document.activeElement;
    const key = String(opts.feature || '');
    const f = (L.features && (L.features[key] || L.features.general)) || {};
    const tool = opts.tool || f.tool || 'general';
    const feature = (key || opts.campaign || 'pro').replace(/[^a-z0-9_]/gi, '').toLowerCase();
    const more = Array.isArray(opts.list) && opts.list.length ? opts.list : (L.more && (L.more[tool] || L.more.general)) || [];
    $win.find('.cesPwChip').text(opts.eyebrow && !key ? L.chip || 'PRO' : L.chip || 'PRO');
    $win.find('.cesPwTitle').text(opts.title || f.title || '');
    $win.find('.cesPwText').text(opts.text || f.text || '');
    $win.find('.cesPwPicIcon').attr('class', `cesPwPicIcon dashicons dashicons-${f.icon || 'superhero-alt'}`);
    // never the feature the window was opened for (items: text, or {t: text, f: [feature keys]})
    const others = more.filter((item) => typeof item === 'string' || !(item.f || []).includes(key));
    $win.find('.cesPwMore').html(others.slice(0, 3).map((item) => `<li>${esc(typeof item === 'string' ? item : item.t)}</li>`).join(''));
    const $fig = $win.find('.cesPwPreview');
    $fig.find('.cesPwPreviewBox').html(opts.previewHtml || '');
    $fig.find('figcaption').text(opts.caption || '');
    $fig.prop('hidden', !opts.previewHtml);
    $win.find('.cesPwPic').prop('hidden', !!opts.previewHtml);
    $win.find('.cesPwCta').attr('href', landing(tool, opts.screen || screenName(), feature));
    $win.prop('hidden', false);
    // next frame: fade in
    requestAnimationFrame(() => $win.addClass('cesPwOn'));
    $win.find('.cesPwCta').trigger('focus');
  }

  // Every PRO element of the plugin: data-ces-pro="<feature>"
  $(document).on('click', '[data-ces-pro]', function (e) {
    e.preventDefault();
    e.stopPropagation();
    open({ feature: $(this).attr('data-ces-pro'), screen: $(this).attr('data-ces-pro-screen') || '' });
  });

  // Moments of value: × closes the note (no note for 14 days)
  $(document).on('click', '.cesMomentX', function () {
    const $m = $(this).closest('.cesMoment');
    if (window.ajaxurl && window.ppsgenAjax) {
      $.post(window.ajaxurl, { action: 'proMoment', mod: 'dashboard', plugin: 'ppsgen', key: $m.attr('data-moment'), nonce_code: window.ppsgenAjax.nonce });
    }
    $m.fadeOut(160, () => $m.remove());
  });

  /*
   * B. Try before buying (Free only, body.cesNoPro): a PRO setting (.ppsgenExtFeature or [data-ces-pro-set] row) can
   * be opened and set, but while one is set the editor's Save says "Needs PRO" and opens the window instead of saving.
   * Nothing PRO is saved to work silently.
   */
  const PRO_ROWS = '.ppsgenExtFeature, [data-ces-pro-set]';
  // the Save buttons of the editors (popups, forms, fields, templates; automation options and steps)
  const SAVE = '.ppsgenObjEditSaveBtn, .ppsgenChainOptionsBtnSave, .ppsgenChainStepBtnSave, .cesHeadSave';
  const rowIsSet = (row) =>
    // a choice whose value starts with data-ces-pro-prefix (a PRO field type) counts as set
    (row.getAttribute('data-ces-pro-prefix') && $(row).find('select').toArray().some((el) => String(el.value || '').indexOf(row.getAttribute('data-ces-pro-prefix')) === 0)) ||
    // a picker with chosen items (When & where shop rules, CES 2.3.0); a select whose any choice is PRO
    // (data-ces-pro-chip: only chips whose value starts with it, e.g. product categories in "Cart contains")
    $(row)
      .find('.ppsgenTargetPickerChip')
      .toArray()
      .some((c) => !row.getAttribute('data-ces-pro-chip') || String(c.getAttribute('data-value') || '').indexOf(row.getAttribute('data-ces-pro-chip')) === 0) ||
    (row.hasAttribute('data-ces-pro-select') && $(row).find('select').toArray().some((el) => !el.multiple && String(el.value || '') !== '')) ||
    $(row)
      .find(':input')
      .not('[type="hidden"], [type="button"], button')
      .toArray()
      .some((el) => {
        if (el.type === 'checkbox' || el.type === 'radio') return el.checked;
        if (el.tagName === 'SELECT') return el.multiple ? [...el.options].some((o) => o.selected && o.value !== '') : false;
        return String(el.value || '').trim() !== '';
      });
  // a row's state when it was first seen: a PRO setting saved before 2.3.0 does not block Save (never break existing
  // users); only one turned on now does
  const seen = (row) => {
    if (row.dataset.cesProInit === undefined) row.dataset.cesProInit = rowIsSet(row) ? '1' : '0';
  };
  const proSetRow = () =>
    document.body.classList.contains('cesNoPro')
      ? $(PRO_ROWS)
          .toArray()
          .find((row) => {
            seen(row);
            return row.dataset.cesProInit !== '1' && rowIsSet(row);
          }) || null
      : null;
  const markSave = () => {
    const row = proSetRow();
    $(SAVE).each(function () {
      const $b = $(this);
      if (row && !$b.hasClass('cesNeedsPro')) {
        $b.data('cesLabel', $b.html()).addClass('cesNeedsPro').html(`<span class="dashicons dashicons-lock"></span>${esc(L.needsPro || ppsgenT('Needs PRO'))}`);
      } else if (!row && $b.hasClass('cesNeedsPro')) {
        $b.removeClass('cesNeedsPro').html($b.data('cesLabel'));
      }
    });
  };
  if (document.body.classList.contains('cesNoPro')) {
    document.addEventListener(
      'click',
      (e) => {
        const btn = e.target && e.target.closest ? e.target.closest(SAVE) : null;
        const row = btn ? proSetRow() : null;
        if (!row) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        // the feature's own headline and line (an option label is no headline); a select may name the feature of
        // each PRO choice (data-ces-pro-map, CES 2.3.0)
        let feature = $(row).attr('data-ces-pro-set') || 'automation_rules';
        try {
          const map = JSON.parse(row.getAttribute('data-ces-pro-map') || '{}');
          const sel = $(row).find('select').first().val();
          if (sel && map[sel]) feature = map[sel];
        } catch (err) {}
        open({ feature: feature, campaign: 'needs_pro' });
        $(row).addClass('cesProSetHit');
        setTimeout(() => $(row).removeClass('cesProSetHit'), 2400);
      },
      true
    );
    // remember a row before its first change (rows of steps load later)
    $(document).on('focusin mousedown', PRO_ROWS, function () {
      seen(this);
    });
    $(document).on('change input', `${PRO_ROWS.split(', ').map((s) => s + ' :input').join(', ')}`, () => setTimeout(markSave, 0));
    // a picker chip added or removed changes no input event
    $(document).on('click keydown', `${PRO_ROWS.split(', ').map((s) => s + ' .ppsgenTargetPicker').join(', ')}`, () => setTimeout(markSave, 50));
    $(markSave);
    setTimeout(markSave, 1500);
  }

  // An answer that hit a Free limit (contacts import) opens the window after its notice: data.proOffer = feature
  $(document).ajaxSuccess((e, xhr, settings, data) => {
    const feature = data && data.success && data.data && typeof data.data.proOffer === 'string' ? data.data.proOffer : '';
    if (feature) setTimeout(() => open({ feature: feature, campaign: feature + '_limit' }), 1200);
  });

  window.ppsgenProOffer = { open, close, markSave };
})(jQuery);
