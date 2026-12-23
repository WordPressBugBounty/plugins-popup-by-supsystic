/*
 * CES 2.3.0 (review 12-09): the older lists (Email activity, Conversions, Files, People in automations, logs, a
 * campaign's Recipients / Contacts) in the look of the new lists. Only a wrapper:
 *  - the filter row under the column names becomes a search box and filter chips with a small pop-over each (the same
 *    filter fields, moved; Apply = the list's own submit button, so the same request is sent);
 *  - number pills ("Conversions: 0", "Total Value: 0.00") become KPI cards above the list;
 *  - the bulk buttons (Delete Selected, Add / Delete Tag(s)) show in a bar only while rows are ticked;
 *  - the column names fit (no fixed layout), a wide list scrolls inside its card; an empty list is one quiet card.
 */
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenTablesL10n || {};
  const t = (k, f) => (L[k] ? String(L[k]) : f);
  const esc = (s) => $('<div>').text(s == null ? '' : String(s)).html();

  function upgrade(table) {
    const $t = $(table);
    if ($t.data('cesOL') || $t.closest('.cesListTable, .cesCtTable').length) return;
    const $rows = $t.children('thead').children('tr');
    const $fr = $rows.filter((_, tr) => $(tr).find('.ppsgenTableListFilterInput, [name*="filter_"]').length > 0).first();
    if (!$fr.length) return;
    $t.data('cesOL', 1).addClass('cesOL');
    const $form = $t.closest('form');
    const $hr = $rows.not($fr).first();
    let $top = $t.prevAll('.ppsgenTableListTopButtons').first();
    if (!$top.length) $top = $t.parent().prevAll('.ppsgenTableListTopButtons').first();
    if (!$top.length) $top = $form.find('.ppsgenTableListTopButtons').first();
    const $apply = $top.find('.ppsgenTableListSearch').first();
    const submit = () => {
      if ($apply.length) $apply[0].click();
      else if ($form.length) $form[0].requestSubmit ? $form[0].requestSubmit() : $form[0].submit();
    };
    const label = (key) =>
      $hr
        .children(`th[data-key="${key}"]`)
        .first()
        .text()
        .replace(/\s+/g, ' ')
        .trim();

    // "select all" moves up into the column names row
    const $all = $fr.find('.ppsgenTableListSelectAllCheckbox').first();
    if ($all.length) $hr.children('th').first().append($all);

    const $bar = $('<div class="cesOLBar"><div class="cesOLSearch"></div><div class="cesOLChips"></div></div>');
    const $chips = $bar.find('.cesOLChips');

    // the search: the contact lookup if the list has one, else an email text filter
    let $searchCell = $fr.children('th').filter((_, th) => $(th).find('.ppsgenEcaContactLookupFilter').length > 0).first();
    if (!$searchCell.length) {
      $searchCell = $fr
        .children('th')
        .filter((_, th) => /email/i.test(th.getAttribute('data-key') || '') && $(th).find('input[type="text"]').length === 1)
        .first();
    }
    if ($searchCell.length) {
      // B215: a cell with the lookup and other filters (Conversions › Contact): the lookup is the search, the rest a chip
      const $look = $searchCell.find('.ppsgenEcaContactLookupFilter').first();
      const rest = $look.length && $searchCell.find(':input').not($look.find(':input')).length > 0;
      $bar.find('.cesOLSearch').append('<span class="dashicons dashicons-search" aria-hidden="true"></span>', rest ? $look : $searchCell.contents());
      const $txt = $bar.find('.cesOLSearch input[type="text"]').first();
      if ($txt.length && !$txt.attr('placeholder')) $txt.attr('placeholder', t('search', 'Search by email'));
      if (!rest) $searchCell.addClass('cesOLMoved');
    } else {
      $bar.find('.cesOLSearch').remove();
    }

    // one chip per remaining filter
    $fr.children('th').each(function () {
      const key = this.getAttribute('data-key');
      const $cell = $(this);
      if (!key || $cell.hasClass('cesOLMoved') || !$cell.find(':input').length) return;
      const name = this.getAttribute('data-chip') || label(key) || key;
      const $chip = $(
        `<span class="cesOLChip" data-key="${esc(key)}"><button type="button" class="cesOLChipBtn" aria-haspopup="dialog" aria-expanded="false"><span class="cesOLChipName">${esc(name)}</span><span class="cesOLChipVal"></span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button><button type="button" class="cesOLChipX" aria-label="${esc(t('clear', 'Clear'))} ${esc(name)}">×</button><div class="cesOLPop" role="dialog" aria-label="${esc(name)}" hidden><div class="cesOLPopIn"></div><div class="cesOLPopActs"><button type="button" class="ppsgenBtnSecondary cesOLClear">${esc(t('clear', 'Clear'))}</button><button type="button" class="ppsgenBtnPrimary cesOLApply">${esc(t('apply', 'Apply'))}</button></div></div></span>`
      );
      $chip.find('.cesOLPopIn').append(`<b class="cesOLPopHead">${esc(name)}</b>`, $cell.contents());
      // an empty choice says what it means
      $chip.find('.cesOLPopIn select:not([multiple]) option[value=""]').each(function () {
        if (!this.textContent.trim()) this.textContent = t('any', 'Any');
      });
      $cell.addClass('cesOLMoved');
      $chips.append($chip);
    });
    const valText = ($box) => {
      const out = [];
      $box.find(':input').each(function () {
        if (this.type === 'hidden' || this.type === 'checkbox' || this.type === 'button' || this.type === 'submit' || this.classList.contains('cesMPSearch')) return;
        if (this.tagName === 'SELECT') {
          [...this.selectedOptions].forEach((o) => {
            if (o.value !== '') out.push(o.text.trim());
          });
        } else if (String(this.value || '').trim() !== '') {
          out.push(String(this.value).trim());
        }
      });
      return out;
    };
    const clearBox = ($box) =>
      $box.find(':input').each(function () {
        if (this.type === 'button' || this.type === 'submit' || this.type === 'checkbox' || this.classList.contains('cesMPSearch')) return;
        if (this.tagName === 'SELECT') {
          [...this.options].forEach((o) => (o.selected = o.value === '' && !this.multiple));
          if (!this.multiple && !this.querySelector('option[value=""]')) this.selectedIndex = -1;
        } else {
          this.value = '';
        }
        $(this).trigger('change');
      });
    const drawChips = () =>
      $chips.children('.cesOLChip').each(function () {
        const v = valText($(this).find('.cesOLPopIn'));
        $(this).toggleClass('cesOn', v.length > 0);
        $(this)
          .find('.cesOLChipVal')
          .text(v.length ? ': ' + (v.length > 2 ? v.slice(0, 2).join(', ') + ' +' + (v.length - 2) : v.join(', ')) : '');
      });
    const closeAll = () => {
      $chips.find('.cesOLPop').prop('hidden', true);
      $chips.find('.cesOLChipBtn').attr('aria-expanded', 'false');
      $(document).off('.cesOL');
    };
    $chips.on('click', '.cesOLChipBtn', function () {
      const $pop = $(this).siblings('.cesOLPop');
      const open = $pop.prop('hidden');
      closeAll();
      if (!open) return;
      $pop.prop('hidden', false);
      this.setAttribute('aria-expanded', 'true');
      const $first = $pop.find(':input:visible').first();
      if ($first.length) $first.trigger('focus');
      setTimeout(() => {
        $(document)
          .on('mousedown.cesOL', (e) => {
            // the date picker and select drop-downs of the moved fields are inside the pop-over or the browser's own
            if (!$(e.target).closest('.cesOLChip, .ppsgenselect-drop, .ui-datepicker').length) closeAll();
          })
          .on('keydown.cesOL', (e) => {
            if (e.key === 'Escape') closeAll();
          });
      }, 0);
    });
    $chips.on('click', '.cesOLApply', submit);
    $chips.on('click', '.cesOLClear, .cesOLChipX', function () {
      clearBox($(this).closest('.cesOLChip').find('.cesOLPopIn'));
      submit();
    });
    // Enter in a moved field applies the filters (the browser would press the first submit button: a column sort)
    // (a contact lookup with results open picks the first one itself; picking one in the search box applies it)
    $bar.on('keydown', 'input', function (e) {
      if (e.key !== 'Enter') return;
      const $lk = $(this).closest('.ppsgenContactLookup');
      if ($lk.length && $lk.find('.ppsgenContactLookupResult').length && !$lk.find('.ppsgenContactLookupDropdown').is('[hidden]')) return;
      e.preventDefault();
      submit();
    });
    $bar.on('click', '.cesOLSearch .ppsgenContactLookupResult', () => setTimeout(submit, 0));
    drawChips();
    $fr.addClass('cesOLFilterRow');

    // KPI cards from the number pills; the bulk buttons in a bar for ticked rows
    const $left = $top.children('.ppsgenTableListTopButtonsLeft');
    const $kpis = $('<div class="cesOLKpis"></div>');
    $left.children('span.ppsgenTableListBtn').each(function () {
      const m = $(this).text().replace(/\s+/g, ' ').trim().match(/^(.*?)\s*:\s*(.*)$/);
      if (!m) return;
      // data-sub: a small line under the number (Conversions: "of $Y total (Z%)")
      const sub = $(this).attr('data-sub');
      $kpis.append(`<div class="cesOLKpi"><span>${esc(m[1])}</span><b>${esc(m[2])}</b>${sub ? `<small>${esc(sub)}</small>` : ''}</div>`);
      $(this).addClass('cesGone');
    });
    const $bulk = $('<div class="cesBulk cesOLBulk" hidden><b class="cesBulkCount"></b><span class="cesBulkActs"></span><span class="cesBulkEnd"></span></div>');
    $left.children('a.ppsgenTableListBtn, button.ppsgenTableListBtn').each(function () {
      if ($(this).is('.ppsgenTableListDeleteSelectedObj')) $bulk.find('.cesBulkEnd').append(this);
      else $bulk.find('.cesBulkActs').append(this);
    });
    const syncBulk = () => {
      const n = $t.find('.ppsgenTableListSelectCheckbox:checked').length;
      $bulk.prop('hidden', !n);
      $bulk.find('.cesBulkCount').text(t('selected', '%d selected').replace('%d', n));
    };
    $t.on('change click', 'input[type="checkbox"]', () => setTimeout(syncBulk, 0));
    syncBulk();
    $apply.addClass('cesGone');
    // "Show per page" at the end of the bar; one "Showing … of …" line (under the list)
    const $right = $top.children('.ppsgenTableListTopButtonsRight');
    if ($right.length) $bar.append($('<div class="cesOLPer"></div>').append($right.contents()));
    if (!$left.children(':not(.cesGone)').length) $top.addClass('cesGone');
    const $navTop = $top.nextAll('.tablenav').first();

    // a wide list scrolls inside its card
    const $scroll = $('<div class="cesOLScroll"></div>');
    $t.before($scroll);
    $scroll.append($t);
    $scroll.before($kpis.children().length ? $kpis : $(), $bar, $bulk);
    if ($navTop.length) {
      if ($scroll.nextAll('.tablenav').length) $navTop.addClass('cesGone');
      else $scroll.after($navTop);
    }

    // empty: one quiet card (the list's own sentence)
    const $body = $t.children('tbody');
    const $only = $body.children('tr');
    if ($only.length === 1 && $only.children('td').length === 1) {
      $t.addClass('cesOLEmpty');
      const $td = $only.children('td');
      const filtered = valText($bar.find('.cesOLSearch, .cesOLPopIn')).length > 0;
      $td.html(`<span class="dashicons dashicons-${filtered ? 'filter' : 'list-view'}" aria-hidden="true"></span><b>${esc($td.text().trim() || t('nothing', 'Nothing here yet.'))}</b>${filtered ? `<small>${esc(t('emptyFiltered', 'Nothing matches these filters.'))}</small>` : ''}`);
    }
  }

  // Reports › Popups / Forms: period, sort, search, Live / Off, conversion bars, rows with no views folded
  function report(box) {
    const $box = $(box);
    const type = $box.attr('data-type');
    const isPopup = type === 'popup';
    const $tb = $box.find('.cesRepTable tbody');
    if (!$tb.length) return;
    const KEY = 'cesReport_' + type;
    let saved = {};
    try {
      saved = JSON.parse(localStorage.getItem(KEY) || '{}') || {};
    } catch (e) {
      saved = {};
    }
    const st = { p: saved.p || 'all', s: 'all', q: '', sort: saved.sort || (isPopup ? 'seen' : 'views'), dir: saved.dir || 'desc', more: false };
    const rows = $tb
      .children('tr')
      .toArray()
      .map((tr) => {
        let d = {};
        try {
          d = JSON.parse(tr.getAttribute('data-stats') || '{}');
        } catch (e) {
          d = {};
        }
        return { tr, d, name: tr.getAttribute('data-name') || '', live: tr.getAttribute('data-live') === '1' };
      });
    // numbers as the site writes them (its language), not the browser's
    const LANG = document.documentElement.lang || undefined;
    const fmt = (n) => (n === null || n === undefined ? '—' : Number(n).toLocaleString(LANG));
    const pct = (n) => (n === null || n === undefined ? '—' : (Math.round(n * 10) / 10).toLocaleString(LANG, { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '%');
    // the numbers of a row for the chosen period (forms: views and errors are all-time only)
    const vals = (r) => {
      const v = Object.assign({}, st.p === 'all' ? r.d.all : r.d[st.p] || {});
      if (isPopup) {
        // CES 2.3.2: "done" = people who clicked or sent the form, "uniq" = people who saw the popup
        const res = v.done || 0;
        v.conv = v.uniq > 0 ? Math.min(100, (res / v.uniq) * 100) : v.uniq === 0 && res === 0 ? 0 : null;
        v.activity = (v.seen || 0) + (v.clicks || 0) + (v.subs || 0);
        if (st.p !== 'all') v.bounce = null;
      } else {
        // a period: the rate of the days that have views (kept by day since CES 2.3.2)
        v.conv = st.p === 'all' ? (v.views > 0 ? Math.min(100, (v.success / v.views) * 100) : 0) : typeof v.rate === 'number' ? v.rate : null;
        v.activity = st.p === 'all' ? v.views || 0 : (v.views || 0) + (v.success || 0);
      }
      return v;
    };
    const draw = () => {
      const q = st.q.trim().toLowerCase();
      const list = rows.map((r) => ({ r, v: vals(r) }));
      const keep = list.filter(({ r }) => (st.s === 'all' || (st.s === 'live') === r.live) && (!q || r.name.includes(q)));
      const sign = st.dir === 'asc' ? 1 : -1;
      keep.sort((a, b) => {
        if (st.sort === 'name') return sign * a.r.name.localeCompare(b.r.name);
        if (st.sort === 'live') return sign * ((a.r.live ? 1 : 0) - (b.r.live ? 1 : 0));
        const x = a.v[st.sort];
        const y = b.v[st.sort];
        return sign * ((x === null || x === undefined ? -1 : x) - (y === null || y === undefined ? -1 : y)) || a.r.name.localeCompare(b.r.name);
      });
      const maxConv = Math.max(1, ...keep.map(({ v }) => v.conv || 0));
      let quiet = 0;
      rows.forEach((r) => (r.tr.hidden = true));
      keep.forEach(({ r, v }) => {
        $(r.tr)
          .find('td[data-f]')
          .each(function () {
            const f = this.getAttribute('data-f');
            if (f === 'conv') {
              this.innerHTML = v.conv === null ? '—' : `<span class="cesRepBar"><i style="width:${Math.max(v.conv > 0 ? 3 : 0, (v.conv / maxConv) * 100).toFixed(1)}%"></i></span><b>${pct(v.conv)}</b>`;
            } else if (f === 'bounce') {
              this.textContent = pct(v.bounce);
            } else {
              this.textContent = fmt(v[f]);
            }
          });
        const none = !v.activity;
        r.tr.classList.toggle('cesRepQuiet', none);
        if (none) quiet++;
        r.tr.hidden = none && !st.more;
        $tb.append(r.tr);
      });
      // totals of what is shown
      const sum = (k) => keep.reduce((n, { v }) => n + (v[k] || 0), 0);
      const $k = (k) => $box.find(`[data-kpi="${k}"]`);
      if (isPopup) {
        const seen = sum('seen');
        const uniq = sum('uniq');
        const res = sum('done');
        $k('views').text(fmt(seen));
        $k('viewsSub').text((window.ppsgenTablesL10n && window.ppsgenTablesL10n.uniqueVisitors ? window.ppsgenTablesL10n.uniqueVisitors : '%s unique visitors').replace('%s', fmt(uniq)));
        $k('results').text(fmt(res));
        $k('rate').text(uniq > 0 ? pct(Math.min(100, (res / uniq) * 100)) : '—');
      } else {
        const views = st.p === 'all' ? sum('views') : null;
        const ok = sum('success');
        $k('views').text(fmt(views));
        $k('results').text(fmt(ok));
        $k('rate').text(views ? pct((ok / views) * 100) : '—');
      }
      const $more = $box.find('.cesRepMore');
      $more.prop('hidden', !quiet).text(st.more ? $more.attr('data-less') : String($more.attr('data-tpl') || '').replace('%d', quiet));
      $box.find('.cesRepNone').prop('hidden', keep.length > 0);
      $box.find('.cesRepNote').prop('hidden', st.p === 'all');
      $box.find('.cesRepPeriod .cesSegment').each(function () {
        const on = this.getAttribute('data-p') === st.p;
        this.classList.toggle('cesOn', on);
        this.setAttribute('aria-checked', on ? 'true' : 'false');
      });
      $box.find('.cesRepState .cesSegment').each(function () {
        const on = this.getAttribute('data-s') === st.s;
        this.classList.toggle('cesOn', on);
        this.setAttribute('aria-checked', on ? 'true' : 'false');
      });
      $box.find('.cesRepSort').each(function () {
        const on = this.getAttribute('data-sort') === st.sort;
        this.classList.toggle('cesOn', on);
        this.setAttribute('aria-sort', on ? (st.dir === 'asc' ? 'ascending' : 'descending') : 'none');
        this.setAttribute('data-dir', on ? st.dir : '');
      });
      try {
        localStorage.setItem(KEY, JSON.stringify({ p: st.p, sort: st.sort, dir: st.dir }));
      } catch (e) {
        // private mode: not remembered
      }
    };
    $box.on('click', '.cesRepPeriod .cesSegment', function () {
      st.p = this.getAttribute('data-p');
      draw();
    });
    $box.on('click', '.cesRepState .cesSegment', function () {
      st.s = this.getAttribute('data-s');
      draw();
    });
    $box.on('input', '.cesRepSearch input', function () {
      st.q = this.value || '';
      draw();
    });
    $box.on('click', '.cesRepSort', function () {
      const k = this.getAttribute('data-sort');
      if (st.sort === k) st.dir = st.dir === 'asc' ? 'desc' : 'asc';
      else {
        st.sort = k;
        st.dir = k === 'name' ? 'asc' : 'desc';
      }
      draw();
    });
    $box.on('click', '.cesRepMore', () => {
      st.more = !st.more;
      draw();
    });
    draw();
  }

  $(function () {
    if (!document.body.classList.contains('ppsgen-ui')) return;
    // after the other ready handlers (ui.js adds its "nothing here" row to empty lists)
    setTimeout(() => document.querySelectorAll('table.ppsgenTableList').forEach(upgrade), 30);
    document.querySelectorAll('.cesRep').forEach(report);
  });
})(window.jQuery);
