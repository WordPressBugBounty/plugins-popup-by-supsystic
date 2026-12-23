/**
 * CES 2.3.0 (B217): the Contacts tab of an email step: the people of this email by state (waiting, sent, opened,
 * clicked, unsubscribed, bounced and, when there are such people, not opened, replied, not sent…), a search, links to each contact's card and, for waiting, when the email goes out.
 * A counter on a step card opens this tab with its state; ?ces_step=<id>&ces_people=<state> opens it from a link (the
 * automation's Contacts tab links each person's step here; stats = the step's Stats, mail = its email).
 */
(function ($) {
  'use strict';
  const L = window.ppsgenStepPeopleL10n || {};
  const t = (k, d) => L[k] || d;
  const STATES = [
    ['wait', 'clock', t('wait', ppsgenT('Waiting'))],
    ['sent', 'email-alt', t('sent', ppsgenT('Sent'))],
    ['open', 'visibility', t('open', ppsgenT('Opened'))],
    ['click', 'admin-links', t('click', ppsgenT('Clicked'))],
    ['unsub', 'dismiss', t('unsub', ppsgenT('Unsubscribed'))],
    ['bounce', 'warning', t('bounce', ppsgenT('Bounced'))],
    // shown only when there is someone (CES 2.3.2): the numbers of the Stats lead here
    ['quiet', 'hidden', t('quiet', 'Not opened'), true],
    ['app', 'smartphone', t('app', 'Opened by a mail app'), true],
    ['reply', 'undo', t('reply', 'Replied'), true],
    ['notsent', 'no', t('notsent', 'Not sent'), true],
    ['robot', 'shield', t('robot', 'Opened by a security scanner'), true],
  ];
  const esc = (s) => $('<div>').text(s == null ? '' : String(s)).html();
  const num = (n) => (Number(n) || 0).toLocaleString();
  const TAB = 'stepContacts';
  let state = '';
  let search = '';
  let page = 1;
  let seq = 0;
  let loadedFor = 0;
  let pending = null;

  // a sent newsletter has one email: its people are over the list of its Recipients tab
  const letter = () => !!(window.cesStatsEmail && window.cesStatsEmail.letter);
  const $box = () => {
    if (!letter()) return $('.ppsgenChainStepTabContent[data-tab="' + TAB + '"] .cesStepPeople');
    const $tab = $('.ppsgenObjEditTab[data-tab="contacts"]');
    if (!$tab.children('.cesStepPeople').length) $tab.prepend('<div class="cesStepPeople isLetter"></div>');
    return $tab.children('.cesStepPeople');
  };
  const stepId = () => parseInt(window.ppsgenChainSelectedStepId || (letter() && $('.ppsgenChainStep').first().data('step-id')), 10) || 0;

  function skeleton() {
    const chips = STATES.map(
      ([k, icon, label]) =>
        `<button type="button" class="cesPeopleChip" data-state="${k}" role="tab" aria-selected="false"><i class="dashicons dashicons-${icon}" aria-hidden="true"></i><span>${esc(label)}</span><b>0</b></button>`
    ).join('');
    $box().html(
      `<div class="cesPeople">
        <div class="cesPeopleBar">
          <div class="cesPeopleChips" role="tablist">${chips}</div>
          <label class="cesPeopleFind"><i class="dashicons dashicons-search" aria-hidden="true"></i><input type="search" class="cesPeopleSearch" placeholder="${esc(t('search', ppsgenT('Search by email or name')))}" aria-label="${esc(t('search', ppsgenT('Search by email or name')))}"></label>
        </div>
        <div class="cesPeopleNote" hidden></div>
        <div class="cesPeopleHead"><span>${esc(t('contact', ppsgenT('Contact')))}</span><span class="cesPeopleWhenHead"></span></div>
        <ul class="cesPeopleList" aria-live="polite"></ul>
        <button type="button" class="cesPeopleMore" hidden>${esc(t('more', ppsgenT('Show more')))}</button>
        <div class="cesPeopleFoot"><a class="cesPeopleAll" href="#">${esc(t('all', ppsgenT('Everyone on this step in the Contacts tab')))} <span aria-hidden="true">→</span></a></div>
      </div>`
    );
  }

  function row(r, st) {
    const name = r.email || t('contactN', ppsgenT('Contact #%d')).replace('%d', r.id);
    const sub = '#' + r.id + (r.name ? ' · ' + r.name : '');
    const marks = [];
    if (st === 'sent' && r.click) marks.push(`<span class="cesPeopleMark cesPeopleMarkClick">${esc(t('clickedMark', ppsgenT('clicked')))}</span>`);
    else if (st === 'sent' && r.open) marks.push(`<span class="cesPeopleMark cesPeopleMarkOpen">${esc(t('openedMark', ppsgenT('opened')))}</span>`);
    if (r.bounced) marks.push(`<span class="cesPeopleMark cesPeopleMarkBounce">${esc(t('bouncedMark', ppsgenT('bounced')))}</span>`);
    if (r.why) marks.push(`<span class="cesPeopleMark cesPeopleMarkBounce">${esc(r.why)}</span>`);
    const initial = (r.name || r.email || '?').trim().charAt(0).toUpperCase();
    // quick actions, as in the automation's Contacts tab (the logs and events of this step)
    const link = (href, label) => `<a class="ppsgenChainContactsAction" href="${esc(href)}">${esc(label)}</a>`;
    const act = (action, label, ask, danger) =>
      `<button type="button" class="ppsgenChainContactsAction ppsgenChainContactsActionBtn${danger ? ' ppsgenChainContactsActionDanger' : ''}" data-ces-act="${action}" data-flow-id="${r.flow}" data-confirm="${esc(ask)}">${esc(label)}</button>`;
    const acts = [link(r.url, t('aOpen', ppsgenT('Open Contact'))), link(r.flowsUrl, t('aFlows', ppsgenT('All Flows'))), link(r.logsUrl, t('aLogs', ppsgenT('Flow Logs'))), link(r.eventsUrl, t('aEvents', ppsgenT('Step Events')))];
    if (r.flow && r.flowActive) {
      acts.push(act('unsubscribeChainContactFlow', t('aUnsub', ppsgenT('Unsubscribe')), t('qUnsub', ppsgenT('Unsubscribe this contact from the current flow?'))));
      acts.push(act('exitChainContactFlow', t('aExit', ppsgenT('Exit Flow')), t('qExit', ppsgenT('Exit this contact from the current flow?'))));
    }
    if (r.flow) acts.push(act('deleteChainContactFlow', t('aDelete', ppsgenT('Delete Flow')), t('qDelete', ppsgenT('Delete this flow for the contact? The contact will be removed from this campaign list.')), true));
    return `<li class="cesPeopleRow">
      <span class="cesPeopleAva" aria-hidden="true">${esc(initial)}</span>
      <span class="cesPeopleWho"><a href="${esc(r.url)}">${esc(name)}</a><small>${esc(sub)}</small></span>
      <span class="cesPeopleWhen">${marks.join('')}<span class="cesPeopleWhenT"><b>${esc(r.when)}</b><small>${esc(r.date)}</small></span></span>
      <span class="ppsgenChainContactsActions cesPeopleActs">${acts.join('')}</span>
    </li>`;
  }

  function render(d, append) {
    const $b = $box();
    if (!$b.find('.cesPeople').length) skeleton();
    state = d.state;
    STATES.forEach(([k, , , extra]) => {
      const $c = $b.find(`.cesPeopleChip[data-state="${k}"]`);
      $c.prop('hidden', !!extra && !d.counts[k] && k !== d.state);
      $c.find('b').text(num(d.counts[k]));
      $c.toggleClass('cesPeopleChipOn', k === d.state).attr('aria-selected', k === d.state ? 'true' : 'false');
      $c.toggleClass('cesPeopleChipZero', !d.counts[k]);
    });
    $b.find('.cesPeopleWhenHead').text(t('when_' + d.state, ''));
    const note = d.state === 'wait' && d.paused && d.counts.wait ? t('paused', ppsgenT('This automation is off: the waiting emails go out once it is on.')) : '';
    $b.find('.cesPeopleNote').text(note).prop('hidden', !note);
    const $list = $b.find('.cesPeopleList');
    const html = d.rows.map((r) => row(r, d.state)).join('');
    if (append) $list.append(html);
    else if (html) $list.html(html);
    else $list.html(`<li class="cesPeopleEmpty">${esc(search ? t('noMatch', ppsgenT('No one matches this search.')) : t('empty_' + d.state, ppsgenT('No one here yet.')))}</li>`);
    $b.find('.cesPeopleMore').prop('hidden', !d.more);
    $b.find('.cesPeopleAll').attr('href', d.allUrl);
    $b.find('.cesPeople').removeClass('cesPeopleBusy');
    card(d.counts);
  }

  // the step card counters follow the list (an action moves people; the card is drawn by the server)
  const short = (n) => (n >= 1e6 ? (n / 1e6).toFixed(n >= 1e7 ? 0 : 1) + 'M' : n >= 1e4 ? (n / 1e3).toFixed(n >= 1e5 ? 0 : 1) + 'k' : num(n));
  function card(c) {
    const $m = $(`.ppsgenChainStep[data-step-id="${stepId()}"] .cesMiniStep`);
    if (!$m.length || !c) return;
    ['wait', 'sent', 'open', 'click', 'unsub'].forEach((k) => $m.find(`.cesMini-${k} > b`).text(short(c[k] || 0)));
    ['open', 'click'].forEach((k) => {
      const $p = $m.find(`.cesMini-${k} .cesMiniP`);
      const got = c.sent - (c.bounce || 0);
      if ($p.length && got > 0) $p.text(Math.round(Math.min(1, (c[k] || 0) / got) * 100) + '%');
    });
  }

  function load(append) {
    const id = stepId();
    if (!id) return;
    const my = ++seq;
    if (!$box().find('.cesPeople').length) skeleton();
    $box().find('.cesPeople').addClass('cesPeopleBusy');
    $.post(window.ajaxurl, {
      plugin: 'ppsgen',
      mod: window.ppsgenEcaController || 'eca',
      action: 'getChainStepContacts',
      step_id: id,
      state: state,
      search: search,
      page: page,
      nonce_code: (window.ppsgenAjax && window.ppsgenAjax.nonce) || '',
    })
      .done((r) => {
        if (my !== seq || id !== stepId()) return;
        if (!r || !r.success) {
          $box().find('.cesPeople').removeClass('cesPeopleBusy');
          return;
        }
        loadedFor = id;
        render(r.data, append);
      })
      .fail(() => my === seq && $box().find('.cesPeople').removeClass('cesPeopleBusy'));
  }

  // open the tab of the selected step, with a state ('' = the first state that has people)
  function open(st) {
    state = st || '';
    search = '';
    page = 1;
    $box().find('.cesPeopleSearch').val('');
    const $btn = letter() ? $('.ppsgenObjEditTabButton[data-tab="contacts"]') : $(`.ppsgenChainStepBtn[data-tab="${TAB}"]`);
    if (!$btn.is('.ppsgenChainStepBtnActive, .ppsgenObjEditTabButtonActive')) $btn.first().trigger('click', [{ cesPeopleSilent: true }]);
    load(false);
    if (letter()) {
      window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }
    // phones: the step panel sits under the steps
    const el = $('.ppsgenChainStepWrapper').get(0);
    if (el && window.matchMedia('(max-width: 960px)').matches) {
      const top = el.getBoundingClientRect().top;
      if (top > window.innerHeight * 0.6 || top < 0) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  $(document).on('click', `.ppsgenChainStepBtn[data-tab="${TAB}"], .ppsgenObjEditTabButton[data-tab="contacts"]`, function (e, extra) {
    if ((extra && extra.cesPeopleSilent) || $(this).is('.ppsgenObjEditTabButton') !== letter()) return;
    if (loadedFor !== stepId() || !$box().find('.cesPeopleRow, .cesPeopleEmpty').length) {
      state = '';
      search = '';
      page = 1;
      load(false);
    }
  });
  $(document).on('click', '.cesPeopleChip', function () {
    state = String($(this).data('state'));
    page = 1;
    load(false);
  });
  let timer = 0;
  $(document).on('input', '.cesPeopleSearch', function () {
    window.clearTimeout(timer);
    const v = String($(this).val() || '').trim();
    timer = window.setTimeout(() => {
      if (v === search) return;
      search = v;
      page = 1;
      load(false);
    }, 300);
  });
  $(document).on('keydown', '.cesPeopleSearch', (e) => e.key === 'Enter' && e.preventDefault());
  // Unsubscribe / Exit Flow / Delete Flow: the same calls as the automation's Contacts tab, then the list again (no reload)
  $(document).on('click', '.cesPeopleActs [data-ces-act]', function (e) {
    e.preventDefault();
    const $btn = $(this);
    const flowId = parseInt($btn.data('flow-id'), 10) || 0;
    if (!flowId || !window.confirm(String($btn.data('confirm') || ''))) return;
    $btn.prop('disabled', true);
    const notice = (status, msg) => typeof $().ppsgenShowPopupNotice === 'function' && $().ppsgenShowPopupNotice({ status, operation: 'edit', msg: esc(msg), fadeOutTime: 2000 });
    $.post(window.ajaxurl, { action: String($btn.data('ces-act')), mod: 'eca', plugin: 'ppsgen', flow_id: flowId, nonce_code: (window.ppsgenAjax && window.ppsgenAjax.nonce) || '' })
      .done((r) => {
        if (r && r.success) {
          notice('success', (r.data && r.data.message) || t('done', ppsgenT('Done')));
          page = 1;
          load(false);
          return;
        }
        $btn.prop('disabled', false);
        notice('error', (r && r.data && r.data.message) || t('failed', ppsgenT('Failed to update flow')));
      })
      .fail(() => {
        $btn.prop('disabled', false);
        notice('error', t('failed', ppsgenT('Failed to update flow')));
      });
  });
  $(document).on('click', '.cesPeopleMore', () => {
    page += 1;
    load(true);
  });

  // a counter on a step card: its state in the Contacts tab (capture: before the card's own click opens the step)
  document.addEventListener(
    'click',
    (e) => {
      const item = e.target && e.target.closest ? e.target.closest('.ppsgenChainStep .cesMiniStep .cesMiniI') : null;
      if (!item) return;
      const card = item.closest('.ppsgenChainStep');
      const id = parseInt(card.getAttribute('data-step-id'), 10) || 0;
      const m = /(?:^|\s)cesMini-([a-z]+)/.exec(item.className);
      const st = m ? m[1] : '';
      if (!id) return;
      if (id === stepId() && $('.ppsgenChainStepWrapper').is(':visible')) {
        // this step is open already: no reload of its email
        e.stopPropagation();
        open(st);
        return;
      }
      // another step: it opens as by a click on its card, then its Contacts tab
      pending = { id: id, state: st, at: Date.now() };
      // "unsaved data" answered No: that step does not open, nothing waits for it
      window.setTimeout(() => {
        if (pending && pending.id === id && stepId() !== id) pending = null;
      }, 0);
    },
    true
  );
  // a number of the step's Stats (ppsgen.backend.stats.js): its people
  window.cesStepPeople = open;
  $(document).on('ppsgenChainStepLoaded', (e, id) => {
    loadedFor = 0;
    // the list of a newsletter may be open already
    if (!letter()) $box().empty();
    const p = pending;
    pending = null;
    // after the automation editor's own "show the step settings" (ajaxSuccess, backend.compose.js)
    if (!p || p.id !== parseInt(id, 10) || Date.now() - p.at > 60000 || p.state === 'mail') return;
    window.setTimeout(() => (p.state === 'stats' ? $('.ppsgenChainStepBtn[data-tab="stepStats"]').first().trigger('click') : open(p.state)), 0);
  });

  // ?ces_step=<id>&ces_people=<state>: the automation's Contacts tab links a person's step here
  $(function () {
    const q = new URL(window.location.href).searchParams;
    if (letter()) {
      // after the compose screen has put its tabs in order
      if (q.get('ces_people') || $('.ppsgenObjEditTabButton[data-tab="contacts"]').is('.ppsgenObjEditTabButtonActive')) window.setTimeout(() => open(q.get('ces_people') || ''), 0);
      return;
    }
    const id = parseInt(q.get('ces_step') || '', 10) || 0;
    if (!id) return;
    const $card = $(`.ppsgenChainStepsContainer .ppsgenChainStep[data-step-id="${id}"]`);
    if (!$card.length) return;
    // before the editor opens the first step by itself (it skips when a step is marked)
    $card.addClass('ppsgenChainStepActive');
    pending = { id: id, state: q.get('ces_people') || '', at: Date.now() };
    window.setTimeout(() => {
      const original = window.confirm;
      window.confirm = () => true;
      try {
        $card.trigger('click');
      } finally {
        window.confirm = original;
      }
    }, 0);
  });
})(jQuery);
