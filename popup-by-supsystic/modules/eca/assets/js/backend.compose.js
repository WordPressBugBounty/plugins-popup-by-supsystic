/*
 * CES 2.3.0: the newsletter compose screen, the automation Entry panel and the email step cards.
 * Only a wrapper: the same fields (same names and values) are moved into cards and shown as chips, segments and
 * switches. They are saved by the same code as before: the step options (saveChainStepOptions), the campaign options
 * (saveChainOptions) and the newsletter's own autosave. One Save in the header runs them one after another.
 */
(function ($) {
  'use strict';
  const L = window.ppsgenComposeL10n || {};
  const t = (k, f) => (L[k] ? String(L[k]) : f);
  const esc = (s) => $('<div>').text(s == null ? '' : String(s)).html();
  const OPT = 'data[chain][options]';
  const STEP = 'data[chain][step_options]';
  const byName = (name) => $(`[name="${name}"]`);
  const rowOf = (name) => byName(name).first().closest('.ppsgenComponentRow');
  const notice = (status, msg) => {
    if (msg && $.fn.ppsgenShowPopupNotice) {
      $().ppsgenShowPopupNotice({ status, operation: 'edit', msg, fadeOutTime: status === 'error' ? 8000 : 4000 });
    }
  };

  /* ---------------------------------------------------------------- small parts */

  function card(icon, title, cls) {
    return $(
      `<section class="cesCCard ${cls || ''}"><h3><span class="dashicons dashicons-${icon}"></span><span class="cesCCardTitle">${esc(title)}</span></h3><div class="cesCCardIn"></div></section>`
    );
  }
  const body = ($card) => $card.children('.cesCCardIn');
  const put = ($to, $rows) => {
    $rows.each(function () {
      if (this && this.nodeType === 1) $to.append(this);
    });
    return $to;
  };
  // "Tag(s):", "Condition:", "Hours - From:"… in front of a control: the card row already says it
  function hideLooseText($el) {
    $el
      .contents()
      .filter(function () {
        return this.nodeType === 3 && this.nodeValue.trim() !== '';
      })
      .wrap('<span class="cesGone"></span>');
  }

  // one choice of a select as a segment (the select stays and is what is saved)
  function seg(sel, labels) {
    if (!sel || sel.dataset.cesSeg) return $();
    sel.dataset.cesSeg = '1';
    const $sel = $(sel);
    const $seg = $('<div class="cesSegments cesCSeg" role="radiogroup"></div>');
    [...sel.options].forEach((o) => {
      $seg.append(`<button type="button" class="cesSegment" role="radio" data-v="${esc(o.value)}">${esc((labels && labels[o.value]) || o.text)}</button>`);
    });
    $sel.addClass('cesGone').after($seg);
    const mark = () =>
      $seg.children().each(function () {
        const on = this.getAttribute('data-v') === String($sel.val());
        this.classList.toggle('cesOn', on);
        this.setAttribute('aria-checked', on ? 'true' : 'false');
      });
    $seg.on('click', '.cesSegment', function () {
      if (sel.disabled) return;
      $sel.val(this.getAttribute('data-v')).trigger('change');
      mark();
    });
    $sel.on('change', mark);
    mark();
    return $seg;
  }

  // a new tag from a tag picker (the contact card's tag editor endpoint: an existing tag with that name comes back as it is)
  const createTag = (name) =>
    $.post(window.ajaxurl, { action: 'createContactTagLookup', mod: 'contact', plugin: 'ppsgen', name, nonce_code: window.ppsgenAjax ? window.ppsgenAjax.nonce : '' }).then((res) => {
      if (res && res.success && res.data && res.data.id) return res.data;
      notice('error', (res && res.data && res.data.message) || ppsgenT('The tag could not be created.'));
      return $.Deferred().reject().promise();
    });
  // rows that give tags (after open / click / unsubscribe) may make a new one; conditions and "remove tag" rows pick
  // existing tags only (a tag nobody has yet matches no one)
  const CREATE_TAGS = /\[(add_tag_view|add_tag_click|add_tag_unsubscribe)\]\[\]$/;

  // tags as chips (the shared picker in ppsgen.backend.ui.js)
  const tagChips = (sel) => {
    if (!window.ppsgenTagChips) return $();
    sel.setAttribute('data-ces-tag-list', '1');
    const texts = { add: t('addTag', ppsgenT('Add a tag')), find: t('findTag', ppsgenT('Find a tag')), noMore: t('noMoreTags', ppsgenT('No more tags')), none: t('noTags', ppsgenT('No tags yet: add them in Contacts › Tags')), remove: t('remove', ppsgenT('Remove')) };
    if (CREATE_TAGS.test(sel.name || '')) texts.create = createTag;
    return window.ppsgenTagChips(sel, texts);
  };

  // a tags row: chips, plus "any / all" when two or more are picked
  function tagRow($row) {
    if (!$row || !$row.length) return $row;
    const sel = $row.find('select[multiple]')[0];
    if (!sel) return $row;
    tagChips(sel);
    const cond = $row.find('select:not([multiple])')[0];
    if (cond && !cond.dataset.cesSeg) {
      const $wrap = $(cond).parent();
      hideLooseText($wrap);
      seg(cond, { or: t('any', ppsgenT('any of them')), and: t('all', ppsgenT('all of them')) }).addClass('cesSegXs');
      const sync = () => $wrap.toggleClass('cesGone', [...sel.options].filter((o) => o.selected && o.value).length < 2);
      $(sel).on('change', sync);
      sync();
    }
    return $row.addClass('cesTagRow');
  }

  // short multiple choices (week days) as toggle chips of the same select
  function toggleChips(sel, short) {
    if (!sel || sel.dataset.cesTags) return;
    sel.dataset.cesTags = '1';
    const $host = $(sel).parent().addClass('cesTagHost');
    const $chips = $('<div class="cesChipsPick cesChipsMulti"></div>');
    [...sel.options].forEach((o) => {
      const label = short ? String(o.text).slice(0, 3) : o.text;
      $chips.append(`<button type="button" class="cesPick" data-v="${esc(o.value)}" title="${esc(o.text)}">${esc(label)}</button>`);
    });
    $host.append($chips);
    const mark = () =>
      $chips.find('.cesPick').each(function () {
        const o = [...sel.options].find((x) => x.value === this.getAttribute('data-v'));
        this.classList.toggle('cesOn', !!(o && o.selected));
        this.setAttribute('aria-pressed', o && o.selected ? 'true' : 'false');
      });
    $chips.on('click', '.cesPick', function () {
      const o = [...sel.options].find((x) => x.value === this.getAttribute('data-v'));
      if (o && !sel.disabled) o.selected = !o.selected;
      $(sel).trigger('change');
      mark();
    });
    $(sel).on('change', mark);
    mark();
  }

  // a switch row: the switch in front of its label
  const swRow = ($row) => ($row && $row.length ? $row.addClass('cesSwRow') : $row);

  // a row's visible label only (the field and its name stay)
  function relabel($row, text) {
    if (!$row || !$row.length) return $row;
    const $lab = $row.children('.ppsgenComponentLabel').first();
    // the label is written from data-notice-label by a ready handler that can run after this one: change both
    $lab.attr('data-notice-label', text).data('notice-label', text);
    $lab
      .contents()
      .filter(function () {
        return this.nodeType === 3 && this.nodeValue.trim() !== '';
      })
      .first()
      .replaceWith(document.createTextNode(text));
    return $row;
  }

  // the field conditions (entry or exit): "field · operator · value ×" lines and "+ Add condition"
  function fieldConds($row, kind) {
    if (!$row || !$row.length || $row.data('cesConds')) return $row;
    $row.data('cesConds', 1).addClass('cesCondRow');
    const K = kind === 'exit' ? 'Exit' : 'Entry';
    const op = $row.find(`select[name="${OPT}[${kind}_field_condition]"]`)[0];
    const $opWrap = $(op).parent();
    hideLooseText($opWrap);
    seg(op, { or: t('matchAny', ppsgenT('Match any')), and: t('matchAll', ppsgenT('Match all')) }).addClass('cesSegXs');
    // the template line stays in the form (Add copies it), out of sight
    $row.find(`.ppsgenChainOptionFields${K}Etalon`).closest('.ppsgenComponentOption').addClass('cesCondEtalonBox');
    const $add = $row.find(`.ppsgenChainOptionFields${K}BtnAdd`);
    $add.addClass('cesCondAdd').html(`<span class="dashicons dashicons-plus-alt2"></span>${esc(t('addCondition', ppsgenT('Add condition')))}`);
    const $list = $row.find(`.ppsgenChainOptionFields${K}Container`).addClass('cesCondList');
    $list.after($add);
    const sync = () => {
      $list.find(`.ppsgenChainOptionFields${K}BtnDelete`).each(function () {
        if (!this.dataset.cesX) {
          this.dataset.cesX = '1';
          this.setAttribute('title', t('remove', ppsgenT('Remove')));
          $(this).html('<span class="dashicons dashicons-no-alt"></span>');
        }
      });
      $opWrap.toggleClass('cesGone', $list.children().length < 2);
    };
    new MutationObserver(sync).observe($list[0], { childList: true });
    sync();
    return $row;
  }

  // a "from → to" hours row
  function hoursRow($row) {
    if (!$row || !$row.length) return $row;
    const $in = $row.find('.ppsgenComponentOptionInline').first();
    hideLooseText($in);
    $in.addClass('cesHours').find('select').first().after('<span class="cesHoursTo">→</span>');
    return $row;
  }

  // the subject: one line that grows (several subjects = one per line, as before), with a length counter
  function subjectBox(ta) {
    if (!ta || ta.dataset.cesSubj) return;
    ta.dataset.cesSubj = '1';
    ta.rows = 1;
    const $ta = $(ta).addClass('cesSubjBox');
    if (!$ta.attr('placeholder')) $ta.attr('placeholder', t('subjectPh', ppsgenT('What is this email about?')));
    const $meta = $(`<div class="cesSubjMeta"><span class="cesSubjHint">${esc(t('subjectHint', ppsgenT('Several subjects? One per line: each contact gets one of them, Stats compares them.')))}</span><span class="cesSubjCount"></span></div>`);
    $ta.after($meta);
    // grows with its lines up to about 8 (then it scrolls); a height the user drags with the handle is kept
    let autoH = 0;
    let userH = 0;
    let lastW = 0;
    const fit = () => {
      const keep = userH;
      ta.style.height = 'auto';
      const need = ta.scrollHeight ? Math.max(38, ta.scrollHeight + 2) : 38;
      autoH = Math.max(need, keep);
      ta.style.height = autoH + 'px';
      // one subject per line (a comma is part of the subject, B216): the counter is for the first one
      const first = String(ta.value || '').split(/[\r\n]+/).map((x) => x.trim()).filter(Boolean)[0] || '';
      $meta.find('.cesSubjCount').text(`${first.length} / 60`).toggleClass('cesOver', first.length > 60);
    };
    $ta.on('input change', fit);
    $ta.on('mouseup touchend', () => {
      const h = Math.round(ta.getBoundingClientRect().height);
      if (Math.abs(h - Math.min(autoH, ta.clientHeight + 4)) > 4) userH = h;
    });
    if (window.ResizeObserver) {
      new ResizeObserver(() => {
        const w = Math.round(ta.getBoundingClientRect().width);
        if (w && w !== lastW) {
          lastW = w;
          fit();
        }
      }).observe(ta);
    }
    fit();
  }

  /* ---------------------------------------------------------------- the email step: four cards */

  function stepCards() {
    const $pane = $('.ppsgenChainStepTabContent[data-tab="stepOptions"]');
    if (!$pane.length || $pane.data('cesCards')) return null;
    $pane.data('cesCards', 1).addClass('cesStepCards');
    const r = (k) => rowOf(`${STEP}[${k}]`);
    const c = {};

    c.email = card('email-alt', t('emailStep', ppsgenT('Email step')), 'cesStepEmail');
    put(body(c.email), swRow(r('active')));
    put(body(c.email), r('name'));
    const $subj = r('email_subject').addClass('cesSubjRow');
    put(body(c.email), $subj);
    subjectBox($subj.find('textarea')[0]);
    put(body(c.email), $pane.find('.cesSubjWinRow'));
    const $acts = $(
      `<div class="cesCActs cesStepActs"><button type="button" class="ppsgenBtnPrimary cesEditEmail"><span class="dashicons dashicons-edit"></span>${esc(t('editEmail', ppsgenT('Edit email')))}</button><button type="button" class="ppsgenBtnSecondary cesPreviewEmail"><span class="dashicons dashicons-visibility"></span>${esc(t('preview', ppsgenT('Preview')))}</button></div>`
    );
    $acts.on('click', '.cesEditEmail', () => $('.ppsgenChainStepBtn[data-tab="stepFields"]').first().trigger('click'));
    $acts.on('click', '.cesPreviewEmail', () => $('.ppsgenLoadChainPreview').first().trigger('click'));
    body(c.email).append($acts);

    c.delay = card('clock', t('delayCond', ppsgenT('Delay & conditions')), 'cesStepDelay');
    const $delay = r('delay_time').addClass('cesDelayRow');
    seg(byName(`${STEP}[delay_unit]`)[0], {
      minutes: t('uMin', ppsgenT('min')),
      hours: t('uHours', ppsgenT('hours')),
      days: t('uDays', ppsgenT('days')),
      specific_day_of_month: t('uDom', ppsgenT('day of month')),
      specific_date: t('uDate', ppsgenT('date')),
    });
    put(body(c.delay), $delay);
    put(body(c.delay), tagRow(r('tag_yes][')));
    put(body(c.delay), tagRow(r('tag_not][')));
    put(body(c.delay), r('on_false_condition'));

    c.after = card('tag', t('afterOpen', ppsgenT('After open / click')), 'cesStepAfter');
    // the campaign has a field with the same name: say which one this is (before the row leaves the page for the card)
    relabel(r('add_tag_unsubscribe]['), t('unsubThis', ppsgenT('Add tag(s) on unsubscribe — this email')));
    ['add_tag_view', 'delete_tag_view', 'add_tag_click', 'delete_tag_click', 'add_tag_unsubscribe'].forEach((k) => put(body(c.after), tagRow(r(k + ']['))));

    c.track = card('shield', t('tracking', ppsgenT('Tracking & expert')), 'cesStepTrack');
    ['send_without_open_tracking', 'send_without_link_tracking', 'send_without_unsubscribe', 'send_gmail_without_tracking', 'is_loop'].forEach((k) => put(body(c.track), swRow(r(k))));

    c.adv = $(`<details class="cesCCard cesAdv cesStepAdv"><summary>${esc(t('advanced', ppsgenT('Advanced')))}</summary><div class="cesCCardIn"></div></details>`);
    put(body(c.adv), r('created_at'));
    put(body(c.adv), r('updated_at'));
    // anything else (fields added later or by PRO) stays reachable
    put(
      body(c.adv),
      $pane.find('.ppsgenComponentRow').filter(function () {
        return !$(this).closest('.cesCCard').length;
      })
    );

    $pane.children('section.cesStepCard').remove();
    $pane.append(c.email, c.delay, c.after, c.track, c.adv);
    Object.keys(c).forEach((k) => {
      if (!body(c[k]).children().length) c[k].remove();
    });
    return c;
  }

  /* ---------------------------------------------------------------- header: one Save (and Running / Off) */

  let saving = false;
  function saveAll($btn, after) {
    if (saving) return;
    saving = true;
    $btn.prop('disabled', true).addClass('cesBusy');
    const stepOpen = !!window.ppsgenChainSelectedStepId && $('.ppsgenChainStepWrapper').length;
    let started = false;
    $(document).one('ajaxSend.cesSave', () => {
      started = true;
    });
    if (stepOpen) $('.ppsgenChainStepBtnSave').first().trigger('click');
    $('.ppsgenChainOptionsBtnSave').first().trigger('click');
    const done = () => {
      saving = false;
      $btn.prop('disabled', false).removeClass('cesBusy');
      if (after) after();
    };
    setTimeout(() => {
      $(document).off('ajaxSend.cesSave');
      if (!started || !$.active) {
        done();
        return;
      }
      $(document).one('ajaxStop', done);
    }, 0);
  }

  function headActions(items) {
    const $wrap = $('.ppsgenModulePageTitleWrapper').first();
    if (!$wrap.length) return $();
    const $acts = $('<div class="cesHeadActs"></div>');
    items.forEach((x) => $acts.append(x));
    const $meta = $wrap.children('.ppsgenChainEditHeaderMeta');
    if ($meta.length) $meta.before($acts);
    else $wrap.append($acts);
    $wrap.addClass('cesHeadWrap');
    return $acts;
  }

  function saveButton(after) {
    const $btn = $(`<button type="button" class="ppsgenBtnPrimary cesHeadSave"><span class="dashicons dashicons-yes-alt"></span>${esc(t('save', ppsgenT('Save')))}</button>`);
    $btn.on('click', () => saveAll($btn, after));
    // Ctrl+S / Cmd+S saves too
    $(document).on('keydown.cesSave', (e) => {
      if ((e.ctrlKey || e.metaKey) && String(e.key).toLowerCase() === 's') {
        e.preventDefault();
        $btn.trigger('click');
      }
    });
    return $btn;
  }

  /* ---------------------------------------------------------------- automation: who the entry rules match now */

  // A small question with buttons; resolves with the key of the button, or null when it is closed
  function ask(title, text, buttons) {
    return new Promise((resolve) => {
      const $ask = $(
        `<div class="cesAsk" role="dialog" aria-modal="true"><div class="cesAskBox"><button type="button" class="cesAskX" aria-label="${esc(t('close', ppsgenT('Close')))}">&times;</button><h3>${esc(title)}</h3><p>${esc(text)}</p><div class="cesAskActs"></div></div></div>`
      );
      buttons.forEach((b) => {
        $(`<button type="button" class="${b.primary ? 'ppsgenBtnPrimary' : 'ppsgenBtnSecondary'}">${esc(b.text)}</button>`)
          .on('click', () => done(b.key))
          .appendTo($ask.find('.cesAskActs'));
      });
      const done = (key) => {
        $(document).off('keydown.cesAsk');
        $ask.remove();
        resolve(key);
      };
      $ask.on('click', (e) => {
        if (e.target === $ask[0]) done(null);
      });
      $ask.find('.cesAskX').on('click', () => done(null));
      $(document).on('keydown.cesAsk', (e) => {
        if (e.key === 'Escape') done(null);
      });
      $('body').append($ask);
      $ask.find('.cesAskActs button').first().trigger('focus');
    });
  }

  /*
   * "N contacts match now" in the Entry card: the contacts that would start the automation (they match the entry
   * rules, are not in it yet and the exit rules would not take them out at once), counted on the server for the
   * values in the panel, saved or not. "See who" lists the first 20; "Open in Contacts" shows them all (saved rules).
   * "Check all contacts now" and switching the automation on ask before existing contacts are added.
   */
  function entryAudience($form, chainId, $entry, $exit, $steps) {
    const fmt = (n) => Number(n || 0).toLocaleString();
    const nonce = window.ppsgenAjax ? window.ppsgenAjax.nonce : '';
    const base = { action: 'countEntryAudience', mod: 'eca', plugin: 'ppsgen', chain_id: chainId, nonce_code: nonce };
    // the panel's values (posted as they are: the server cleans them) — or none, for the saved rules
    const request = (opts) => {
      const data = opts.saved ? [] : $form.find(`[name^="${OPT}["]`).serializeArray();
      Object.keys(base).forEach((k) => data.push({ name: k, value: base[k] }));
      if (opts.preview) data.push({ name: 'preview', value: 1 });
      return $.post(window.ajaxurl, $.param(data));
    };
    const $box = $(
      `<div class="cesEntryCount" aria-live="polite"><div class="cesEntryCountMain"><b class="cesEntryCountN">…</b> <span>${esc(t('matchNow', ppsgenT('contacts match now')))}</span><a href="#" class="cesEntrySeeWho" aria-expanded="false">${esc(t('seeWho', ppsgenT('See who')))}</a></div><div class="cesEntryCountSub"></div><div class="cesEntryWho" hidden></div></div>`
    );
    const $sub = body($entry).children('.cesCSub').first();
    if ($sub.length) $sub.after($box);
    else body($entry).prepend($box);
    let changed = false;
    let last = null;
    const show = (d) => {
      last = d;
      // starts on an event (a purchase, a left cart…): no count, people enter when it happens
      $box.toggleClass('cesEntryEvent', !!d.event);
      $box.find('.cesEntryCountMain').prop('hidden', !!d.event);
      $steps.find('.cesFlowMatch').prop('hidden', !!d.event);
      if (d.event) {
        $box.find('.cesEntryCountSub').text(t('startsOnEvent', ppsgenT('Starts when the event happens. Tags and lists only narrow who can enter.')));
        $box.find('.cesEntryWho').prop('hidden', true);
        return;
      }
      $box.find('.cesEntryCountN').text(fmt(d.match));
      const parts = [
        `${fmt(d.match)} ${t('cNew', ppsgenT('new'))}`,
        `${fmt(d.already)} ${t('cAlready', ppsgenT('already in it'))}`,
        `${fmt(d.exiting)} ${t('cExit', ppsgenT('excluded by exit rules'))}`,
        `${fmt(d.unsubscribed)} ${t('cUnsub', ppsgenT('unsubscribed'))}`,
      ];
      if (d.limited && d.beyond) parts.push(`${fmt(d.beyond)} ${t('cBeyond', ppsgenT('beyond the Free 500-contact limit'))}`);
      $box.find('.cesEntryCountSub').text(parts.join(' · '));
      $steps.find('.cesFlowMatch b').text(fmt(d.match));
    };
    let timer = 0;
    let seq = 0;
    // the first count is of the saved rules (the fields are still being filled in by the editor then); after a
    // change it is of the values in the panel
    const recount = () => {
      const mine = ++seq;
      $box.addClass('cesBusy');
      request({ saved: !changed }).done((res) => {
        if (mine !== seq || !res || !res.success) return;
        show(res.data);
        if (!$box.find('.cesEntryWho').prop('hidden')) who();
      }).always(() => {
        if (mine === seq) $box.removeClass('cesBusy');
      });
    };
    const schedule = () => {
      changed = true;
      clearTimeout(timer);
      timer = setTimeout(recount, 450);
    };
    $entry.add($exit).on('change input', ':input', schedule);
    // chips and condition rows change the fields without an event of their own
    $entry.add($exit).on('click', 'button, .cesChip, [role="button"], a', function () {
      if (!$(this).closest('.cesEntryCount, .cesCActs').length) schedule();
    });
    recount();

    const who = () => {
      const $who = $box.find('.cesEntryWho');
      $who.html(`<p class="cesEntryWhoNote">${esc(t('loading', ppsgenT('Loading…')))}</p>`);
      request({ preview: 1, saved: !changed }).done((res) => {
        if (!res || !res.success) return;
        const d = res.data;
        show(d);
        const people = d.people || [];
        const $list = $('<ul class="cesEntryWhoList"></ul>');
        people.forEach((p) => {
          const label = p.name || p.email || `#${p.id}`;
          const hue = (Number(p.id) * 47) % 360;
          $list.append(
            `<li><span class="cesEntryAv" style="background:hsl(${hue} 62% 52%)">${esc(label.charAt(0).toUpperCase())}</span><span class="cesEntryWhoText"><a href="${esc(p.url)}" target="_blank" rel="noopener">${esc(label)}</a>${p.name && p.email ? `<small>${esc(p.email)}</small>` : ''}</span><span class="cesEntryWhoTags">${(p.tags || []).map((g) => `<span class="cesTagChip">${esc(g)}</span>`).join('')}</span></li>`
          );
        });
        $who.empty();
        if (!people.length) $who.append(`<p class="cesEntryWhoNote">${esc(t('whoEmpty', ppsgenT('Nobody matches the entry rules right now.')))}</p>`);
        else $who.append($list);
        if (d.match > people.length) $who.append(`<p class="cesEntryWhoNote">${esc(t('whoMore', ppsgenT('and %s more')).replace('%s', fmt(d.match - people.length)))}</p>`);
        $who.append(
          `<p class="cesEntryWhoFoot"><a href="${esc(d.contacts_url)}" target="_blank" rel="noopener">${esc(t('openContacts', ppsgenT('Open in Contacts →')))}</a>${changed ? `<small>${esc(t('savedRules', ppsgenT('Contacts shows the saved rules: save to include your changes.')))}</small>` : ''}</p>`
        );
      });
    };
    $box.on('click', '.cesEntrySeeWho', function (e) {
      e.preventDefault();
      const $who = $box.find('.cesEntryWho');
      const open = $who.prop('hidden');
      $who.prop('hidden', !open);
      $(this).attr('aria-expanded', open ? 'true' : 'false');
      if (open) who();
    });

    // "Check all contacts now" (moved into the Entry card): ask first, with the count of the saved rules
    const $apply = $entry.find('.ppsgenChainOptionsBtnApplyChain').first();
    let pass = false;
    const applyNow = () => {
      if ($apply.length) {
        pass = true;
        $apply.trigger('click');
        pass = false;
        return;
      }
      $.post(window.ajaxurl, { action: 'applyChainToContacts', mod: 'eca', plugin: 'ppsgen', chain_id: chainId, nonce_code: nonce });
    };
    // resolves 'add', 'new' (switching on only) or null
    const askExisting = (title, switching) =>
      request({ saved: true }).then((res) => {
        const d = res && res.success ? res.data : null;
        if (!d) return switching ? 'new' : null;
        if (d.event) {
          if (!switching) notice('success', t('eventOnly', ppsgenT('This automation starts on an event: people enter when it happens, not from the contact list.')));
          return switching ? 'new' : null;
        }
        if (!d.match) {
          if (switching) return 'new';
          if (!d.exit_rules || !d.already) {
            notice('success', t('noneMatch', ppsgenT('No existing contacts match the entry rules now.')));
            return null;
          }
          return ask(title, t('noneMatchExit', ppsgenT('No new contacts match the entry rules now. Check the people already in it against the exit rules?')), [
            { key: 'add', text: t('checkNow', ppsgenT('Check now')), primary: true },
            { key: null, text: t('cancel', ppsgenT('Cancel')) },
          ]);
        }
        const text = t('askText', ppsgenT('%s existing contacts match the entry rules now. Add them now?')).replace('%s', fmt(d.match));
        const buttons = [{ key: 'add', text: t('addNow', ppsgenT('Add them now')), primary: true }];
        buttons.push(switching ? { key: 'new', text: t('onlyNew', ppsgenT('Only new contacts from now on')) } : { key: null, text: t('cancel', ppsgenT('Cancel')) });
        return ask(title, text, buttons);
      }, () => (switching ? 'new' : null));
    if ($apply.length) {
      $apply.on('click', function (e) {
        if (pass) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        if (!$form.find(`[name="${OPT}[active]"]`).filter(':checkbox').is(':checked')) {
          // B231: the automation is off: the window switches it on (and adds the matching contacts) right here
          if (api.switchOn) {
            api.switchOn();
            return;
          }
          const n = last ? fmt(last.match) : '';
          notice('error', t('turnOnFirst', ppsgenT('Switch the automation on first. You will be asked then whether to add the %s existing contacts.')).replace('%s', n));
          return;
        }
        askExisting(t('applyNow', ppsgenT('Check all contacts now')), false).then((answer) => {
          if (answer === 'add') applyNow();
        });
      });
    }
    // the saved rules' counts (for the switch-on window)
    const count = () => request({ saved: true }).then((res) => (res && res.success ? res.data : null), () => null);
    // switchOn is set by the header (automation()) once its On/Off switch exists
    const api = { applyNow, askExisting, count, switchOn: null };
    return api;
  }

  /* ---------------------------------------------------------------- automation: Entry panel and header */

  function automation() {
    const $form = $('#ppsgenEditObjFormChain');
    if (!$form.length || $form.hasClass('ppsgenNewsletterEditor')) return;
    const $steps = $('.ppsgenObjEditTab[data-tab="steps"]');
    const $opts = $('.ppsgenObjEditTab[data-tab="options"]');
    if (!$steps.children('.cesFlow').length || !$opts.length) return;
    $('body').addClass('cesAutoEditor');
    const chainId = $form.find('[name="obj_id"]').val();
    const o = (k) => rowOf(OPT + k);

    // Entry — who starts
    const $entry = card('flag', t('entryWho', ppsgenT('Entry — who starts')), 'cesEntryCard');
    body($entry).append(`<p class="cesCSub">${esc(t('entrySub', ppsgenT('Contacts that match all of these start the automation.')))}</p>`);
    // CES 2.3.0 purchase triggers (works with WooCommerce): the start event first, then the rules as filters
    ['[entry_event]', '[entry_event_products][]', '[entry_event_cats][]', '[entry_event_total]', '[entry_event_days]', '[entry_event_hours]', '[entry_event_coupon]'].forEach((k) => put(body($entry), o(k)));
    put(body($entry), swRow(o('[is_verified]')));
    put(body($entry), tagRow(o('[entry_tag_yes][]')));
    put(body($entry), tagRow(o('[entry_tag_not][]')));
    put(body($entry), o('[entry_list_id]'));
    put(body($entry), fieldConds(o('[entry_field_condition]'), 'entry'));
    const $apply = $opts.find('.ppsgenChainOptionsBtnApplyChain').first();
    if ($apply.length) {
      $apply
        .addClass('cesApply')
        .attr('title', t('applyHint', ppsgenT('Checks every contact against the entry and exit rules now, instead of waiting for them to change')));
      $apply
        .contents()
        .filter(function () {
          return this.nodeType === 3 && this.nodeValue.trim() !== '';
        })
        .replaceWith(document.createTextNode(t('applyNow', ppsgenT('Check all contacts now'))));
      body($entry).append($('<div class="cesCActs"></div>').append($apply));
    }

    // Time rules
    const $time = card('calendar-alt', t('timeRules', ppsgenT('Time rules')), 'cesTimeCard');
    const $days = o('[time_days][]');
    toggleChips($days.find('select[multiple]')[0], true);
    put(body($time), $days.addClass('cesDaysRow'));
    put(body($time), hoursRow(o('[time_hours_start]')));

    // Exit & unsubscribe
    const $exit = card('migrate', t('exitUnsub', ppsgenT('Exit & unsubscribe')), 'cesExitCard');
    put(body($exit), tagRow(o('[exit_tag_yes][]')));
    put(body($exit), tagRow(o('[exit_tag_not][]')));
    put(body($exit), fieldConds(o('[exit_field_condition]'), 'exit'));
    put(body($exit), relabel(tagRow(o('[add_tag_unsubscribe][]')), t('unsubAuto', ppsgenT('Add tag(s) on unsubscribe — whole automation'))));

    // CES 2.3.0: who the entry rules match now — recounted as the rules change (also before they are saved)
    const entry = entryAudience($form, chainId, $entry, $exit, $steps);

    // the automation itself
    const $camp = card('admin-settings', t('campaign', ppsgenT('Automation')), 'cesCampCard');
    put(body($camp), o('[name]'));
    put(body($camp), o('[template_id]'));
    put(body($camp), o('[mail_config_id]'));
    put(body($camp), o('[eca_tracking_query_prefix]'));
    const $adv = $(`<details class="cesAdv cesCampAdv"><summary>${esc(t('advanced', ppsgenT('Advanced')))}</summary><div class="cesCCardIn"></div></details>`);
    put(body($adv), o('[created_at]'));
    put(body($adv), o('[updated_at]'));
    // "Campaign is Enabled" is the switch in the header; its field stays in the form (it is saved with the rest)
    const $activeRow = o('[active]').addClass('cesGone');
    put(body($adv), $activeRow);
    put(
      body($adv),
      $opts.find('.ppsgenComponentRow').filter(function () {
        return !$(this).closest('.cesCCard, .cesAdv').length;
      })
    );
    body($camp).append($adv);

    const $panel = $('<div class="cesEntryPanel" hidden></div>').append($entry, $time, $exit, $camp);
    $steps.append($panel);
    $opts.find('.ppsgenChainOptionsBtnSave').addClass('cesGone');
    $opts.addClass('cesOptsMoved');
    $('.ppsgenObjEditTabButton[data-tab="options"]').addClass('cesGone');

    // Entry on the flow opens the panel (it used to go to the Options tab)
    const $entryBtn = $steps.find('.cesFlowEntry').removeAttr('data-go-tab').attr('title', t('entryOpen', ppsgenT('Who starts, time rules, exit')));
    const showEntry = (on) => {
      $panel.prop('hidden', !on);
      $steps.toggleClass('cesEntryOpen', !!on);
      $entryBtn.toggleClass('cesOn', !!on);
      if (on) $steps.find('.ppsgenChainStep').removeClass('ppsgenChainStepActive');
      // on a phone the panel is under the flow: bring it into view
      if (on && window.innerWidth < 783 && $panel[0].scrollIntoView) $panel[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    $entryBtn.on('click keydown', (e) => {
      if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
      e.preventDefault();
      showEntry(true);
    });
    $(document).ajaxSuccess((e, xhr, s) => {
      if (s && typeof s.data === 'string' && s.data.indexOf('action=getChainStepData') !== -1) {
        showEntry(false);
        // a picked step shows its settings (the four cards); "Edit email" opens the email
        $('.ppsgenChainStepBtn[data-tab="stepOptions"]').first().trigger('click');
      }
    });
    // old links to Options open the panel
    const goOptions = () => {
      $('.ppsgenObjEditTabButton[data-tab="steps"]').trigger('click');
      showEntry(true);
    };
    $(document).on('click', '.ppsgenObjEditTabButton[data-tab="options"]', goOptions);
    if ($opts.hasClass('ppsgenObjEditTabActive')) setTimeout(goOptions, 0);

    // header: Running / Off and one Save
    const $active = byName(`${OPT}[active]`).filter(':checkbox');
    const on = $active.is(':checked');
    // B231: "Off — not running" in grey, so the switch is easy to find
    const offText = () => t('offNotRunning', ppsgenT('Off — not running'));
    const $sw = $(
      `<label class="cesLive cesHeadLive${on ? '' : ' cesHeadOff'}"><input type="checkbox"${on ? ' checked' : ''}><i></i><span class="cesLiveText">${esc(on ? t('running', ppsgenT('Running')) : offText())}</span></label>`
    );
    const input = $sw.find('input')[0];
    const label = (want) => {
      $sw.find('.cesLiveText').text(want ? t('running', ppsgenT('Running')) : offText());
      $sw.toggleClass('cesHeadOff', !want);
    };
    const setActive = (want, addExisting) => {
      input.disabled = true;
      $.post(window.ajaxurl, { action: 'setChainActive', mod: 'eca', plugin: 'ppsgen', obj: chainId, active: want ? 1 : 0, nonce_code: window.ppsgenAjax ? window.ppsgenAjax.nonce : '' })
        .done((res) => {
          if (!res || !res.success) {
            input.checked = !want;
            notice('error', res && res.data && res.data.message);
            return;
          }
          input.checked = want;
          $active.prop('checked', want);
          label(want);
          notice('success', res.data && res.data.message);
          if (want && addExisting) entry.applyNow();
        })
        .fail(() => {
          input.checked = !want;
        })
        .always(() => {
          input.disabled = false;
        });
    };
    $sw.find('input').on('change', function () {
      const want = input.checked;
      if (!want) {
        setActive(false, false);
        return;
      }
      input.disabled = true;
      // Switching on never adds the contacts who already match: ask first (saved rules)
      entry.askExisting(t('askOnTitle', ppsgenT('Switch the automation on')), true).then((answer) => {
        if (answer === null) {
          input.checked = false;
          input.disabled = false;
          return;
        }
        setActive(true, answer === 'add');
      });
    });
    // B231: "Check all contacts now" on an automation that is off — switch it on from the window, the switch lights up
    entry.switchOn = () => {
      $sw.removeClass('cesHeadPing');
      void $sw[0].offsetWidth;
      $sw.addClass('cesHeadPing');
      entry
        .count()
        .then((d) => {
          const n = d && !d.event ? Number(d.match || 0) : 0;
          const cancel = { key: null, text: t('cancel', ppsgenT('Cancel')) };
          let text = ppsgenT('Switch the automation on? No existing contacts match the entry rules now.');
          if (d && d.event) text = t('eventOnly', ppsgenT('This automation starts on an event: people enter when it happens, not from the contact list.'));
          if (n > 0) {
            return ask(t('askOnTitle', ppsgenT('Switch the automation on')), ppsgenTf('Switch the automation on and add the %s matching contacts?', Number(n).toLocaleString()), [
              { key: 'add', text: ppsgenT('Switch on and add'), primary: true },
              cancel,
            ]);
          }
          return ask(t('askOnTitle', ppsgenT('Switch the automation on')), text, [{ key: 'on', text: ppsgenT('Switch on'), primary: true }, cancel]);
        })
        .then((key) => {
          if (!key || input.checked) return;
          input.checked = true;
          setActive(true, key === 'add');
        });
    };
    $('.ppsgenChainEditHeaderMain .ppsgenModulePageTitle').first().after($sw);
    headActions([saveButton()]);
    $('.ppsgenChainStepBtnSave').addClass('cesGone');
  }

  /* ---------------------------------------------------------------- newsletter: the compose screen */

  function compose(cards) {
    const $panel = $('.ppsgenNewsletterPanel.cesNl');
    const $form = $('#ppsgenEditObjFormChain.ppsgenNewsletterEditor');
    if (!$panel.length || !$form.length) return;
    const $bar = $('.ppsgenObjEditTabsButtons').first();
    const $tabs = $('.ppsgenObjEditTabs').first();
    const $opts = $('.ppsgenObjEditTab[data-tab="options"]');
    $('body').addClass('cesIsNewsletter cesCompose');
    const sent = $panel.find('.ppsgenNlStatus').is('.ppsgenNlStatus-preparing, .ppsgenNlStatus-sending, .ppsgenNlStatus-sent');
    const o = (k) => rowOf(OPT + k);
    const r = (k) => rowOf(`${STEP}[${k}]`);
    const home = () => $('<div class="cesStepOptsHome"></div>');

    // the compose screen is a tab of its own, inside the form (so the moved fields are saved with it)
    const $ctab = $('<div class="ppsgenObjEditTab cesComposeTab" data-tab="cesCompose"></div>').prependTo($tabs);
    $ctab.append($panel);
    const $cbtn = $(`<div class="ppsgenObjEditTabButton" role="tab" data-tab="cesCompose">${esc(t('compose', ppsgenT('Compose')))}</div>`).prependTo($bar);
    $bar.find('.ppsgenObjEditTabButton[data-tab="steps"]').text(t('design', ppsgenT('Design')));
    $bar.find('.ppsgenObjEditTabButton[data-tab="options"]').addClass('cesGone');
    const showTab = (tab) => {
      $('input[name="chain_edit_active_tab"]').val(tab === 'cesCompose' ? 'steps' : tab);
      $bar.find('.ppsgenObjEditTabButton').removeClass('ppsgenObjEditTabButtonActive');
      $bar.find(`.ppsgenObjEditTabButton[data-tab="${tab}"]`).addClass('ppsgenObjEditTabButtonActive');
      $tabs.children('.ppsgenObjEditTab').removeClass('ppsgenObjEditTabActive');
      $tabs.children(`.ppsgenObjEditTab[data-tab="${tab}"]`).addClass('ppsgenObjEditTabActive');
    };
    $cbtn.on('click', () => showTab('cesCompose'));
    $(document).on('click', '.ppsgenObjEditTabButton[data-tab="options"], .ppsgenNewsletterOpenOptions', (e) => {
      e.preventDefault();
      showTab('cesCompose');
    });
    // the tab the server opened (chain_edit_active_tab from the link or the posted form: Stats chart links, a Recipients
    // filter…) stays; Compose stands for the email tab and the old options tab
    const served = String($('input[name="chain_edit_active_tab"]').first().val() || '');
    const asked = new URL(window.location.href).searchParams.get('obj_edit_active_tab') || served;
    if (!asked || asked === 'steps' || asked === 'options') showTab('cesCompose');

    const $main = $panel.find('.cesNlMain');
    const $toCard = $main.children('.cesNlCard').first();
    const $inbox = $main.find('.ppsgenNlFields');
    const $sendCard = $main.find('.cesNlSendCard');

    /* To: List / Tags / All contacts */
    const $sendTo = $toCard.find('.ppsgenNlSendTo');
    const $listSel = $toCard.find('.ppsgenNewsletterListSelect');
    const tagSel = byName(`${OPT}[entry_tag_yes][]`)[0];
    const $tagRow = o('[entry_tag_yes][]');
    const $notRow = o('[entry_tag_not][]');
    $toCard.addClass('cesNlToCard').attr('data-step', 'to');
    if (!sent) {
      const hasTags = () => !!(tagSel && [...tagSel.options].some((x) => x.selected && x.value));
      let mode = $listSel.length && $listSel.val() ? 'list' : hasTags() ? 'tags' : 'all';
      const $modeRow = $(
        `<div class="cesNlRow cesNlMode"><span class="ppsgenNlLabel">${esc(t('sendTo', ppsgenT('Send to')))}</span><div class="cesSegments cesCSeg" role="radiogroup"><button type="button" class="cesSegment" data-m="list">${esc(t('mList', ppsgenT('List')))}</button><button type="button" class="cesSegment" data-m="tags">${esc(t('mTags', ppsgenT('Tags')))}</button><button type="button" class="cesSegment" data-m="all">${esc(t('mAll', ppsgenT('All contacts')))}</button></div></div>`
      );
      const $listRow = $(`<div class="cesNlRow cesNlListRow"><span class="ppsgenNlLabel">${esc(t('mList', ppsgenT('List')))}</span><span class="cesNlListCtl"></span></div>`);
      if ($listSel.length) {
        $listSel.find('option[value=""]').text(t('pickList', ppsgenT('Pick a list…')));
        $listRow.find('.cesNlListCtl').append($listSel, `<a href="${esc((window.ppsgenComposeL10n || {}).listsUrl || '#')}">${esc(t('manageLists', ppsgenT('Manage lists')))}</a>`);
      } else {
        $listRow
          .find('.cesNlListCtl')
          .append(`<span class="cesCNote">${esc(t('noLists', ppsgenT('No saved lists yet. Filter your contacts and save the filter as a list.')))}</span> <a href="${esc(L.listsUrl || '#')}">${esc(t('manageLists', ppsgenT('Manage lists')))}</a>`);
      }
      const $tagsBox = $(`<div class="cesNlRow cesNlTagsRow"><span class="ppsgenNlLabel">${esc(t('mTags', ppsgenT('Tags')))}</span><span class="cesNlTagsCtl"></span></div>`);
      tagRow($tagRow);
      $tagsBox.find('.cesNlTagsCtl').append($tagRow.find('.ppsgenComponentOption').first());
      $tagRow.addClass('cesGone');
      const $notBox = $(`<div class="cesNlRow cesNlNotRow"><span class="ppsgenNlLabel">${esc(t('leaveOut', ppsgenT('Leave out tags')))}</span><span class="cesNlTagsCtl"></span></div>`);
      tagRow($notRow);
      $notBox.find('.cesNlTagsCtl').append($notRow.find('.ppsgenComponentOption').first());
      $notRow.addClass('cesGone');
      // the moved rows stay in the form (hidden) so nothing is lost; their controls now live in To
      $form.append($('<div class="cesGone cesMovedRows"></div>').append($tagRow, $notRow));
      const $countRow = $(`<div class="cesNlRow cesNlCountRow"><span class="ppsgenNlLabel">${esc(t('recipients', ppsgenT('Recipients')))}</span><span class="cesNlCountCtl"></span></div>`);
      $countRow.find('.cesNlCountCtl').append($sendTo.children('.ppsgenNlCount, .ppsgenNlWarn'));
      $sendTo.closest('.cesNlRow').replaceWith($modeRow);
      $modeRow.after($listRow, $tagsBox, $notBox, $countRow);
      const draw = () => {
        $modeRow.find('.cesSegment').each(function () {
          const on = this.getAttribute('data-m') === mode;
          this.classList.toggle('cesOn', on);
          this.setAttribute('aria-checked', on ? 'true' : 'false');
        });
        $listRow.prop('hidden', mode !== 'list');
        $tagsBox.prop('hidden', mode !== 'tags');
        $notBox.prop('hidden', mode === 'list');
      };
      const unsetList = () =>
        !$listSel.length || !$listSel.val()
          ? $.Deferred().resolve().promise()
          : $.post(window.ajaxurl, { action: 'setNewsletterList', mod: 'eca', plugin: 'ppsgen', chain_id: $panel.data('chain-id'), list_id: '', nonce_code: window.ppsgenAjax ? window.ppsgenAjax.nonce : '' }).done((res) => {
              if (res && res.success) {
                // the select's own handler would reload the page: set it without the change event
                $listSel.val('');
                refreshCounts();
              } else notice('error', res && res.data && res.data.message);
            });
      $modeRow.on('click', '.cesSegment', function () {
        const m = this.getAttribute('data-m');
        if (m === mode) return;
        mode = m;
        if (m !== 'list') unsetList();
        if (m === 'all' && tagSel) {
          [...tagSel.options].forEach((x) => (x.selected = false));
          $(tagSel).trigger('change');
        }
        if (m !== 'list') dirty(true);
        draw();
      });
      $(tagSel).on('change', () => dirty(true));
      $(byName(`${OPT}[entry_tag_not][]`)[0]).on('change', () => dirty(true));
      draw();
    } else {
      $toCard.find('.ppsgenNewsletterOpenOptions').addClass('cesGone');
    }
    $toCard.find('.ppsgenNewsletterOpenOptions').addClass('cesGone');

    /* Subject & sender */
    const $subjCard = card('email-alt', t('subjectSender', ppsgenT('Subject & sender')), 'cesNlCard cesNlSubjCard').attr('data-step', 'subject');
    const $subjHome = home().appendTo(body($subjCard));
    if (cards && cards.email) {
      put($subjHome, r('email_subject'));
      put($subjHome, cards.email.find('.cesSubjWinRow'));
    }
    put(body($subjCard), $inbox.find('.ppsgenNewsletterPreviewText').closest('.cesNlRow'));
    put(body($subjCard), $inbox.find('.ppsgenNewsletterReplyTo').closest('.cesNlRow'));
    // rows by their data-row (newsletter_panel.php), never by the label text: the labels are translated
    if (sent) put(body($subjCard), $inbox.find('.cesNlRow[data-row="preview"], .cesNlRow[data-row="reply"]'));
    body($subjCard).find('.cesNlRow').first().before($inbox.find('.ppsgenNlSaved'));

    /* Content: a small picture of the email, Edit design and Change template */
    const $content = card('art', t('contentCard', ppsgenT('Content')), 'cesNlCard cesNlContent').attr('data-step', 'content');
    const tplSel = byName(`${OPT}[template_id]`)[0];
    body($content).append(
      `<div class="cesNlContentRow"><button type="button" class="cesNlThumb" aria-label="${esc(t('editDesign', ppsgenT('Edit design')))}"><iframe tabindex="-1" aria-hidden="true" title=""></iframe><span class="cesNlThumbEmpty">${esc(t('emptyEmail', ppsgenT('Empty — add the first block')))}</span></button><div class="cesNlContentInfo"><b class="cesNlTplName"></b><span class="cesCNote cesNlEdited"></span><div class="cesCActs"><button type="button" class="ppsgenBtnPrimary cesNlEditDesign"><span class="dashicons dashicons-edit"></span>${esc(t('editDesign', ppsgenT('Edit design')))}</button><button type="button" class="ppsgenBtnSecondary cesNlChangeTpl" aria-expanded="false">${esc(t('changeTemplate', ppsgenT('Change template')))}</button></div><div class="cesNlTplPick" hidden></div></div></div>`
    );
    const $tplRow = o('[template_id]');
    $content.find('.cesNlTplPick').append($tplRow);
    const tplName = () => $content.find('.cesNlTplName').text(tplSel && tplSel.selectedIndex >= 0 ? tplSel.options[tplSel.selectedIndex].text : '');
    $(tplSel).on('change', () => {
      tplName();
      dirty(true);
      renderThumb();
    });
    tplName();
    $content.on('click', '.cesNlEditDesign, .cesNlThumb', () => $bar.find('.ppsgenObjEditTabButton[data-tab="steps"]').trigger('click'));
    $content.on('click', '.cesNlChangeTpl', function () {
      const $pick = $content.find('.cesNlTplPick');
      $pick.prop('hidden', !$pick.prop('hidden'));
      this.setAttribute('aria-expanded', $pick.prop('hidden') ? 'false' : 'true');
    });

    /* Tracking & follow-up */
    const $track = card('chart-line', t('trackFollow', ppsgenT('Tracking & follow-up')), 'cesNlCard cesNlTrack');
    put(body($track), $inbox.find('.cesNlRow[data-row="click"], .cesNlRow[data-row="opened"]'));
    const $utm = $inbox.find('.ppsgenNlCheck');
    if ($utm.length) {
      // the UTM checkbox as a switch (same checkbox, same autosave); the old row was a <label>, a switch can't sit in it
      const $cb = $utm.find('input[type="checkbox"]');
      const $row = $(`<div class="cesNlRow ppsgenNlCheck"><span class="ppsgenNlLabel">${esc($utm.find('.ppsgenNlLabel').text())}</span><span><label class="cesLive cesNlUtm"></label></span></div>`).attr('title', $utm.attr('title') || '');
      $row.find('.cesNlUtm').append($cb, '<i></i>', `<span class="cesLiveText">${esc(t('utm', ppsgenT('UTM tags on links')))}</span>`);
      $utm.replaceWith($row);
      put(body($track), $row);
    }
    put(body($track), $inbox.find('.cesNlRow'));
    if (cards) {
      const $th = home().appendTo(body($track));
      if (cards.after) put($th, body(cards.after).children());
      if (cards.track) put($th, body(cards.track).children().not(r('is_loop')));
    }
    // "Tag people who click" is the email's add_tag_click setting ("Add Tag(s) After Link is Clicked"): one row with the
    // same tag picker as the rows below (chips, + Add a tag with a search) instead of a free text field; saved with Save
    const $clickRow = body($track).find('.cesNlRow[data-row="click"]');
    // (the card is not on the page yet: look inside it, not with r())
    const $stepClick = body($track).find(`select[name="${STEP}[add_tag_click][]"]`).first().closest('.ppsgenComponentRow');
    if (!sent && $clickRow.find('.ppsgenNewsletterClickTag').length && $stepClick.find('select[multiple]').length) {
      // inside a .cesStepOptsHome: the step editor fills (and reads) the step fields it finds in those boxes
      const $ctl = $('<div class="cesNlClickCtl cesStepOptsHome"></div>').append($stepClick.find('.ppsgenComponentOption').first());
      $clickRow.replaceWith($('<div class="cesNlRow cesNlClickRow" data-row="click"></div>').append($clickRow.find('.ppsgenNlLabel').first(), $ctl));
      $stepClick.addClass('cesGone');
    }

    /* Audience: who gets it (besides To) and when someone stops getting it */
    const $aud = card('groups', t('audience', ppsgenT('Audience')), 'cesNlCard cesNlAud');
    body($aud).append(`<p class="cesCSub">${esc(t('audSub', ppsgenT('Checked for each contact before the email goes out.')))}</p>`);
    put(body($aud), swRow(o('[is_verified]')));
    put(body($aud), fieldConds(o('[entry_field_condition]'), 'entry'));
    body($aud).append(`<h4>${esc(t('exitTitle', ppsgenT('Stop for a contact when')))}</h4>`);
    put(body($aud), tagRow(o('[exit_tag_yes][]')));
    put(body($aud), tagRow(o('[exit_tag_not][]')));
    put(body($aud), fieldConds(o('[exit_field_condition]'), 'exit'));

    /* Send: plus the sending window (time rules) */
    $sendCard.attr('data-step', 'send');
    const $win = $(`<div class="cesNlWindow"><h4>${esc(t('sendWindow', ppsgenT('Sending window')))}</h4></div>`);
    const $days = o('[time_days][]');
    toggleChips($days.find('select[multiple]')[0], true);
    put($win, $days.addClass('cesDaysRow'));
    put($win, hoursRow(o('[time_hours_start]')));
    $sendCard.find('.ppsgenNewsletterPanelHint').before($win);

    /* Advanced (folded) */
    const $adv = $(`<details class="cesCCard cesNlCard cesAdv cesNlAdv"><summary>${esc(t('advanced', ppsgenT('Advanced')))}</summary><div class="cesCCardIn"></div></details>`);
    put(body($adv), o('[name]'));
    put(body($adv), o('[mail_config_id]'));
    put(body($adv), o('[eca_tracking_query_prefix]'));
    put(body($adv), o('[entry_list_id]'));
    put(body($adv), relabel(tagRow(o('[add_tag_unsubscribe][]')), t('unsubNl', ppsgenT('Add tag(s) on unsubscribe — whole newsletter'))));
    put(body($adv), swRow(o('[active]')));
    put(body($adv), o('[created_at]'));
    put(body($adv), o('[updated_at]'));
    put(
      body($adv),
      $opts.find('.ppsgenComponentRow').filter(function () {
        return !$(this).closest('.cesCCard, .cesAdv, .cesMovedRows').length;
      })
    );
    if (cards) {
      const $sh = home().appendTo(body($adv));
      $sh.append(`<h4>${esc(t('theEmail', ppsgenT('The email')))}</h4>`);
      if (cards.email) put($sh, body(cards.email).children('.ppsgenComponentRow'));
      if (cards.delay) put($sh, body(cards.delay).children());
      put($sh, r('is_loop'));
      if (cards.adv) put($sh, body(cards.adv).children());
    }
    $opts.find('.ppsgenChainOptionsBtnSave, .ppsgenChainOptionsBtnApplyChain').addClass('cesGone');

    $inbox.remove();
    $toCard.after($subjCard, $content, $track, $aud);
    $sendCard.after($adv);
    [$track, $aud].forEach(($c) => {
      if (!body($c).find('.cesNlRow, .ppsgenComponentRow').length) $c.remove();
    });
    if (cards) Object.keys(cards).forEach((k) => cards[k].remove());

    /* header: name, status, Preview and Save */
    const $status = $toCard.find('.ppsgenNlStatus').first();
    $('.ppsgenChainEditHeaderMain .ppsgenModulePageTitle').first().after($status.addClass('cesHeadStatus'));
    const $preview = $(`<button type="button" class="ppsgenBtnSecondary cesHeadPreview"><span class="dashicons dashicons-visibility"></span>${esc(t('preview', ppsgenT('Preview')))}</button>`);
    $preview.on('click', () => $('.ppsgenLoadChainPreview').first().trigger('click'));
    const $save = saveButton(() => {
      dirty(false);
      refreshCounts();
    });
    headActions([$preview, $save]);
    $('.ppsgenChainStepBtnSave').addClass('cesGone');

    /* the steps: To ✓ · Subject ✓ · Content · Send */
    const stepDefs = [
      ['to', t('sTo', ppsgenT('To'))],
      ['subject', t('sSubject', ppsgenT('Subject'))],
      ['content', t('sContent', ppsgenT('Content'))],
      ['send', t('sSend', ppsgenT('Send'))],
    ];
    const $stepBar = $('<div class="cesNlSteps" role="list"></div>');
    stepDefs.forEach(([k, label], i) => $stepBar.append(`<button type="button" class="cesNlStep" role="listitem" data-step="${k}"><i>${i + 1}</i><span>${esc(label)}</span></button>`));
    $('.ppsgenModulePageTitleWrapper').first().after($stepBar);
    $stepBar.on('click', '.cesNlStep', function () {
      showTab('cesCompose');
      const $to = $ctab.find(`[data-step="${this.getAttribute('data-step')}"]`).first();
      if ($to.length) {
        $to[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
        $to.addClass('cesFlash');
        setTimeout(() => $to.removeClass('cesFlash'), 1200);
      }
    });
    const subjTa = byName(`${STEP}[email_subject]`)[0];
    const $checks = $panel.find('.cesNlChecks li');
    const firstSubject = () => String((subjTa && subjTa.value) || '').split(/[\r\n]+/).map((x) => x.trim()).filter(Boolean)[0] || '';
    const done = {
      to: () => /[1-9]/.test($panel.find('.ppsgenNlCount').first().text()),
      subject: () => firstSubject() !== '',
      content: () => $checks.eq(2).hasClass('cesOk'),
      send: () => $('.cesHeadStatus').is('.ppsgenNlStatus-scheduled, .ppsgenNlStatus-preparing, .ppsgenNlStatus-sending, .ppsgenNlStatus-sent'),
    };
    const drawSteps = () => {
      let cur = '';
      $stepBar.find('.cesNlStep').each(function (i) {
        const k = this.getAttribute('data-step');
        const ok = done[k]();
        if (!ok && !cur) cur = k;
        this.classList.toggle('cesDone', ok);
        this.classList.toggle('cesCur', cur === k);
        $(this).children('i').text(ok ? '✓' : String(i + 1));
      });
    };
    const subjInfo = () => {
      const s = firstSubject();
      $panel.find('.cesInboxSubject').text(s || t('noSubjectShort', ppsgenT('(no subject yet)')));
      $checks
        .eq(1)
        .toggleClass('cesOk', s !== '')
        .toggleClass('cesWarn', s === '')
        .text(s ? t('hasSubject', ppsgenT('Has a subject')) : t('noSubject', ppsgenT('No subject yet — write it in Subject & sender')));
      drawSteps();
    };
    $(subjTa).on('input change', subjInfo);
    subjInfo();
    $checks.eq(2).filter(':not(.cesOk)').text(t('noContent', ppsgenT('The email is empty — open Design and add blocks')));

    /* unsaved changes: the Save button says so */
    // (armed once the email has loaded: loading fills the fields and fires their change events)
    let armed = false;
    function dirty(on) {
      if (on && !armed) return;
      $('.cesHeadSave').toggleClass('cesDirty', !!on);
    }
    $ctab.on('input change', '.cesCCard :input[name], .cesNlCard :input[name]', () => dirty(true));

    /* recount "Send to" after a change (same numbers as the page shows when it loads) */
    function refreshCounts() {
      $.get(window.location.href).done((html) => {
        const $doc = $($.parseHTML(String(html)));
        const $new = $doc.find('.ppsgenNlCount').first();
        if ($new.length) $panel.find('.ppsgenNlCount').first().text($new.text());
        const $li = $doc.find('.cesNlChecks li').first();
        if ($li.length) $checks.eq(0).attr('class', $li.attr('class')).text($li.text());
        drawSteps();
      });
    }

    /* the small picture of the email: the same render as the live preview */
    const frame = $content.find('iframe')[0];
    function thumb(html) {
      if (!frame || !html || !window.ppsgenFrameWrite) return;
      $content.find('.cesNlThumb').addClass('cesHasThumb');
      window.ppsgenFrameWrite(frame, html);
      contentInfo();
    }
    // "Edited … · N blocks" and the "has content" check follow the email as it is built
    // Design of an empty email: "Add a row" and "Change template" in the middle of the canvas
    let $empty = $();
    function emptyCanvas() {
      const $stage = $('.ppsgenObjEditTab[data-tab="steps"] .ppsgenLivePreviewStage').first();
      if (!$stage.length) return;
      if (!$empty.length) {
        $empty = $(
          `<div class="cesNlEmptyCanvas" hidden><span class="dashicons dashicons-email-alt"></span><b>${esc(t('emptyCanvas', ppsgenT('This email is empty')))}</b><div class="cesCActs"><button type="button" class="ppsgenBtnPrimary cesNlAddRow"><span class="dashicons dashicons-plus-alt2"></span>${esc(t('addRow', ppsgenT('Add a row')))}</button><button type="button" class="ppsgenBtnSecondary cesNlPickTpl">${esc(t('changeTemplate', ppsgenT('Change template')))}</button></div></div>`
        );
        $stage.append($empty);
        $empty.on('click', '.cesNlAddRow', () => {
          const sel = $('.ppsgenCfbAddFieldList')[0];
          if (!sel) return;
          // the Row element by its type (data-field-type), not by its translated name
          const i = [...sel.options].findIndex((o) => o.getAttribute('data-field-type') === 'row');
          sel.selectedIndex = i >= 0 ? i : 0;
          $(sel).trigger('change');
          $('.ppsgenCfbAddFieldBtn, .ppsgenCfbAddOtherFieldBtn').first().trigger('click');
          setTimeout(contentInfo, 300);
        });
        $empty.on('click', '.cesNlPickTpl', () => {
          showTab('cesCompose');
          const $pick = $content.find('.cesNlTplPick');
          if ($pick.prop('hidden')) $content.find('.cesNlChangeTpl').trigger('click');
          $content[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
        const wrap = $('.ppsgenCfbFieldsWrapper')[0];
        if (wrap) new MutationObserver(() => setTimeout(contentInfo, 50)).observe(wrap, { childList: true, subtree: true });
      }
    }
    function contentInfo() {
      const n = $('.ppsgenCfbFieldsWrapper [data-field-key]').not('[data-field-type="row"], [data-field-type="column"]').length;
      const upd = String(byName(`${STEP}[updated_at]`).val() || '');
      const bits = [];
      if (upd) bits.push(t('edited', ppsgenT('Edited %s')).replace('%s', upd));
      bits.push(t('blocks', ppsgenT('%d blocks')).replace('%d', n));
      $content.find('.cesNlEdited').text(bits.join(' · '));
      $checks
        .eq(2)
        .toggleClass('cesOk', n > 0)
        .toggleClass('cesWarn', n === 0)
        .text(n > 0 ? t('hasContent', ppsgenT('The email has content')) : t('noContent', ppsgenT('The email is empty — open Design and add blocks')));
      if (!n) $content.find('.cesNlThumb').removeClass('cesHasThumb');
      emptyCanvas();
      $empty.prop('hidden', $('.ppsgenCfbFieldsWrapper [data-field-key]').length > 0);
      drawSteps();
    }
    let thumbTimer = 0;
    function renderThumb() {
      clearTimeout(thumbTimer);
      thumbTimer = setTimeout(() => {
        const lp = window.ppsgenLivePreview;
        const ed = lp && lp.editor;
        if (!ed || typeof ed.handlePreview !== 'function') return;
        if (!$('.ppsgenCfbFieldsWrapper [data-field-key]').length) {
          contentInfo();
          return;
        }
        const req = ed.handlePreview(null, true);
        if (req && req.done) {
          req.done((res) => {
            if (res && res.success && res.data && res.data.preview) thumb(res.data.preview);
          });
        }
      }, 250);
    }
    const lp = window.ppsgenLivePreview;
    if (lp && typeof lp.show === 'function' && !lp.cesThumbHook) {
      const show = lp.show.bind(lp);
      lp.show = (html) => {
        show(html);
        thumb(html);
      };
      lp.cesThumbHook = 1;
    }
    $(document).ajaxSuccess((e, xhr, s) => {
      if (s && typeof s.data === 'string' && s.data.indexOf('action=getChainStepData') !== -1) {
        setTimeout(() => {
          renderThumb();
          contentInfo();
          subjInfo();
          setTimeout(() => {
            armed = true;
          }, 600);
        }, 400);
      }
    });
  }

  /* ---------------------------------------------------------------- start */

  $(function () {
    if (!document.body.classList.contains('ppsgen-ui') || !$('#ppsgenEditObjFormChain').length) return;
    // after the other ready handlers (the step editor, the tab bar)
    setTimeout(() => {
      const cards = stepCards();
      if ($('.ppsgenNewsletterPanel.cesNl').length) compose(cards);
      else automation();
    }, 0);
  });
})(window.jQuery);
