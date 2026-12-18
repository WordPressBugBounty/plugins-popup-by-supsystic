/*
 * CES 2.3.0 popup editor, When & where tab: steps on the left (Trigger, Audience, Pages, Schedule, Frequency, Closing),
 * cards in the middle, a live sentence about how the popup will work on the right with warnings. Only a wrapper: the
 * same fields with the same names are moved into the cards; tiles, radio cards and chips set those fields and fire
 * change, so the old show / hide rules and saving work as before.
 */
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenWhenWhereL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);
  const P = 'data[popup][settings]';

  const STEPS = [
    ['trigger', 'dashicons-controls-play', 'Trigger', 'what opens the popup'],
    ['frequency', 'dashicons-update', 'Frequency', 'how often one visitor sees it'],
    ['audience', 'dashicons-groups', 'Audience', 'who and on what'],
    ['pages', 'dashicons-location', 'Pages', 'where it shows'],
    ['schedule', 'dashicons-calendar-alt', 'Schedule', 'dates, hours, days'],
    ['closing', 'dashicons-no-alt', 'Closing', 'how it closes'],
  ];
  const TRIGGER_ICONS = {
    page_load: 'clock', click_on_page: 'admin-page', click_on_element: 'admin-links', scroll_window: 'sort', on_exit: 'external',
    page_bottom: 'arrow-down-alt', after_inactive: 'coffee', after_comment: 'admin-comments', after_checkout: 'cart', link_follow: 'admin-links',
    build_in_page: 'shortcode', adblock_detected: 'shield', visit_several_pages: 'admin-page',
    scroll_element: 'visibility', hover_element: 'pressthis', js_event: 'editor-code', added_to_cart: 'cart',
  };

  const field = (name) => $(`[name="${P}[${name}]"]`).not('[type="hidden"]').first();
  const val = (name) => {
    const $f = field(name);
    if (!$f.length) return '';
    if ($f.is(':checkbox')) return $f.is(':checked') ? '1' : '';
    return String($f.val() || '');
  };

  function sectionOf($els) {
    const names = $els.find('[name]').map((_, e) => e.getAttribute('name')).get().join(' ');
    if (/\[show_on\]/.test(names)) return 'trigger';
    if (/\[close_on\]|\[hide_close_btn\]/.test(names)) return 'closing';
    // the WooCommerce page rules; the Shop › Cart condition (woo_cart_count, _items, _total) belongs to Audience
    if (/\[show_pages\]|\[show_targets|\[hide_targets|\[woo_(?!cart_count|cart_items|cart_total)/.test(names)) return 'pages';
    if (/\[show_date|\[show_time|\[show_days/.test(names)) return 'schedule';
    if (/\[show_to\]|hide_for_|show_for_logged|audience|\[hide_other\]/.test(names)) return 'audience';
    if (/\[active\]|\[name\]/.test(names)) return 'general';
    return 'info';
  }

  function build($pane) {
    const $list = $pane.find('.ppsgenComponentsList').first();
    if (!$list.length || $list.data('cesWW')) return;
    $list.data('cesWW', 1);
    // sections: an h3 and everything up to the next h3
    const sections = [];
    let cur = null;
    $list.children().each(function () {
      if (this.tagName === 'H3') {
        cur = { h: this, els: [] };
        sections.push(cur);
      } else if (cur) {
        cur.els.push(this);
      } else {
        sections.push((cur = { h: null, els: [this] }));
      }
    });
    const $wrap = $('<div class="cesWW"></div>');
    const $nav = $('<nav class="cesWWSteps"></nav>');
    const $main = $('<div class="cesWWMain"></div>');
    const $sum = $(`<aside class="cesWWSum"><div class="cesWWSumBox"><div class="cesWWSumTitle">${t('summary', 'In short')}</div><p class="cesWWSumText"></p><ul class="cesWWWarn"></ul></div></aside>`);
    const cards = {};
    STEPS.forEach(([id, ico, title, sub], i) => {
      $nav.append(`<a href="#" class="cesWWStep" data-step="${id}"><b>${i + 1}</b><span>${t('s_' + id, title)}<small>${t('d_' + id, sub)}</small></span></a>`);
      cards[id] = $(`<section class="cesCard cesWWCard" data-step="${id}"><header class="cesCardHead"><span class="cesCardIco dashicons ${ico}"></span><span class="cesCardTitle">${t('s_' + id, title)}<small>${t('d_' + id, sub)}</small></span></header><div class="cesCardBody"></div></section>`);
    });
    const $general = $(`<section class="cesCard cesWWCard cesWWGeneral" data-step="general"><div class="cesCardBody"></div></section>`);
    const $info = $(`<section class="cesCard cesWWCard cesWWInfo" data-step="info"><div class="cesCardBody"></div></section>`);
    sections.forEach((s) => {
      const $els = $(s.els);
      const key = sectionOf($els);
      const $body = key === 'general' ? $general.find('.cesCardBody') : key === 'info' ? $info.find('.cesCardBody') : cards[key].find('.cesCardBody');
      if (s.h) $(s.h).addClass('cesWWOldHead');
      $els.each(function () {
        $body.append(this);
      });
      if (s.h) $body.prepend($(s.h).hide());
    });
    // Frequency: "Show to" and the rows of its choices (in the old order they sat under "Whom to show"); Audience keeps
    // who and on what (devices, post types, roles…)
    cards.audience.find('.ppsgenComponentRow').each(function () {
      if ($(this).parents('.ppsgenComponentRow').length) return;
      const names = $(this).find('[name]').map((_, e) => e.getAttribute('name')).get().join(' ');
      if (/\[show_to\]|\[show_to_|count_times|\[priority\]/.test(names)) cards.frequency.find('.cesCardBody').append(this);
    });
    $main.append($general);
    STEPS.forEach(([id]) => {
      if (cards[id].find('.ppsgenComponentRow').length) $main.append(cards[id]);
      else $nav.find(`[data-step="${id}"]`).remove();
    });
    $main.append($info);
    $wrap.append($nav, $main, $sum);
    $list.append($wrap);

    triggerTiles(cards.trigger);
    freqCards(cards.frequency);
    chips(cards.closing, 'close_on');
    multiChips($wrap);
    audienceCards(cards.audience);
    showOnSeg(cards.pages);

    // steps: scroll to the card, follow the scroll
    $nav.on('click', '.cesWWStep', function (e) {
      e.preventDefault();
      const $c = $main.find(`[data-step="${this.getAttribute('data-step')}"]`);
      if ($c.length) $('html, body').animate({ scrollTop: $c.offset().top - 110 }, 250);
    });
    if ('IntersectionObserver' in window) {
      const io = new IntersectionObserver((entries) => {
        entries.forEach((en) => {
          if (en.isIntersecting) {
            $nav.find('.cesWWStep').removeClass('cesOn');
            $nav.find(`[data-step="${en.target.getAttribute('data-step')}"]`).addClass('cesOn');
          }
        });
      }, { rootMargin: '-40% 0px -55% 0px' });
      $main.find('.cesWWCard[data-step]').each(function () {
        io.observe(this);
      });
    }
    $nav.find('.cesWWStep').first().addClass('cesOn');
    const refresh = () => summary($sum);
    $wrap.on('change input', 'input, select, textarea', () => setTimeout(refresh, 0));
    refresh();
  }

  // Short names on the tiles and in the sentence by the option's value, never by cutting English words off the
  // translated label ("Added to cart - WooCommerce" → "Added to cart")
  // (a language without this short name yet keeps its own full label rather than show English)
  const CART = ['Added to cart', ppsgenT('Added to cart')];
  const SHORT_LABELS = { added_to_cart: CART, pro_added_to_cart: CART };
  const shortLabel = (v, text) => {
    const s = SHORT_LABELS[v];
    if (!s) return text;
    return s[1] !== s[0] || /^en/i.test(window.ppsgenI18nLocale || 'en') ? s[1] : text;
  };

  // Trigger: one tile per "When to Show Popup" choice; below it only that choice's settings (the old rules)
  function triggerTiles($card) {
    const $sel = $card.find(`select[name="${P}[show_on]"]`).first();
    if (!$sel.length) return;
    const $row = $sel.closest('.ppsgenComponentRow');
    const $tiles = $('<div class="cesTiles2" role="radiogroup"></div>');
    $sel.find('option').each(function () {
      const v = this.value;
      const label = shortLabel(v, $(this).text());
      // a PRO trigger on Free: the PRO chip, and a click opens the PRO window instead of picking it
      const pro = /^pro_/.test(v) ? v.replace(/^pro_/, '') : '';
      $tiles.append(`<button type="button" class="cesTile2${pro ? ' cesTilePro' : ''}" role="radio" data-v="${v}"${pro ? ` data-pro="${pro}"` : ''}><span class="dashicons dashicons-${TRIGGER_ICONS[pro || v] || 'controls-play'}"></span><b>${$('<div>').text(label).html()}</b>${pro ? '<span class="cesProChip">PRO</span>' : ''}</button>`);
    });
    $row.addClass('cesWWControlRow').find('.ppsgenComponentOption').hide();
    $row.find('.ppsgenComponentLabel').hide();
    $row.append($tiles);
    const mark = () => $tiles.find('.cesTile2').each(function () {
      const on = this.getAttribute('data-v') === $sel.val();
      this.classList.toggle('cesOn', on);
      this.setAttribute('aria-checked', on ? 'true' : 'false');
    });
    $tiles.on('click', '.cesTile2', function () {
      const pro = this.getAttribute('data-pro');
      if (pro) {
        if (window.ppsgenProOffer) window.ppsgenProOffer.open({ feature: pro, campaign: 'trigger_' + pro });
        return;
      }
      $sel.val(this.getAttribute('data-v')).trigger('change');
      mark();
    });
    // rows of one trigger that data-toggle-name cannot show (its switches would be turned off on load)
    const own = () => $card.find('[data-ces-show-on]').each(function () {
      $(this).toggle(this.getAttribute('data-ces-show-on').split(',').indexOf(String($sel.val())) !== -1);
    });
    $sel.on('change', () => {
      mark();
      own();
    });
    mark();
    own();
  }

  const esc = (s) => $('<div>').text(String(s)).html();

  // How often one visitor sees the popup, in words (the card's own line and the "In short" sentence)
  function freqPhrase() {
    const to = val('show_to') || 'everyone';
    const days = (name) => Math.max(1, parseInt(val(name), 10) || 30);
    if (to === 'first_time_visit') return t('fp_first', 'only on the first visit, remembered for %d days').replace('%d', days('show_to_first_time_visit_days'));
    if (to === 'count_times') {
      const n = Math.max(1, parseInt(val('count_times_num'), 10) || 1);
      const per = { hour: t('fp_hour', 'an hour'), day: t('fp_day', 'a day'), week: t('fp_week', 'a week'), month: t('fp_month', 'a month') }[val('count_times_mes') || 'day'] || val('count_times_mes');
      return (n === 1 ? t('fp_once', 'at most once') : t('fp_times', 'at most %d times').replace('%d', n)) + ' ' + per;
    }
    if (to === 'until_make_action') return t('fp_action', 'until the visitor acts in it, remembered for %d days').replace('%d', days('show_to_until_make_action_days'));
    if (to === 'until_submit_ppsgen') return t('fp_submit', 'until the visitor sends its form');
    return t('fp_every', 'every time its trigger fires');
  }

  // Frequency: the "Show to" choices as radio cards, the chosen one's settings right under them (a days slider, or
  // "[N] times per [hour | day | week | month]"). The old rows stay in the form for saving and their rules, out of sight.
  function freqCards($card) {
    const $sel = $card.find(`select[name="${P}[show_to]"]`).first();
    if (!$sel.length) return;
    const $body = $card.find('.cesCardBody');
    const hint = $sel.closest('.ppsgenComponentRow').find('[data-toggle-val="until_make_action"]').first().text().trim();
    $body.children('.ppsgenComponentRow').addClass('cesWWKeep');
    const input = (name) => $card.find(`[name="${P}[${name}]"]`).not('[type="hidden"]').first();
    const LABELS = {
      everyone: [t('fq_every', 'Every time'), t('fq_every_d', 'each time its trigger fires')],
      first_time_visit: [t('fq_first', 'Only on the first visit'), t('fq_first_d', 'once per visitor')],
      count_times: [t('fq_count', 'A limited number of times'), t('fq_count_d', 'per hour, day, week or month')],
      until_make_action: [t('fq_action', 'Until the visitor acts in it'), t('fq_action_d', 'clicks a marked element')],
      until_submit_ppsgen: [t('fq_submit', 'Until the visitor sends its form'), t('fq_submit_d', 'a form in this popup')],
    };
    const $head = $('<p class="cesFreqSum"></p>');
    const $cards = $('<div class="cesRadioCards cesFreqCards" role="radiogroup"></div>');
    $sel.find('option').each(function () {
      const l = LABELS[this.value] || [$(this).text(), ''];
      $cards.append(`<button type="button" class="cesRadioCard" role="radio" data-v="${esc(this.value)}"><i></i><span><b>${esc(l[0])}</b><small>${esc(l[1])}</small></span></button>`);
    });
    // a days slider bound to a "remember for N days" text field
    const daysPanel = (v, name) => {
      const $in = input(name);
      if (!$in.length) return null;
      const cur = Math.max(1, parseInt($in.val(), 10) || 30);
      const $p = $(`<div class="cesFreqPanel" data-for="${v}"><span class="cesFreqLbl">${esc(t('fq_remember', 'Remember for'))}</span><input type="range" class="cesFreqRange" min="1" max="${Math.max(365, cur)}" step="1"><b class="cesFreqDays"></b></div>`);
      const $r = $p.find('.cesFreqRange').val(cur);
      const show = () => $p.find('.cesFreqDays').text(t('fq_days', '%d days').replace('%d', $r.val()));
      $r.on('input change', () => {
        show();
        $in.val($r.val()).trigger('change');
      });
      show();
      return $p;
    };
    const $set = $('<div class="cesFreqSet"></div>');
    const first = daysPanel('first_time_visit', 'show_to_first_time_visit_days');
    if (first) $set.append(first);
    // N times per period: a stepper and a segment
    const $num = input('count_times_num');
    const $mes = input('count_times_mes');
    if ($num.length && $mes.length) {
      const $p = $(`<div class="cesFreqPanel" data-for="count_times"><span class="cesStepper"><button type="button" class="cesStepDown" aria-label="−">−</button><input type="number" class="cesFreqNum" min="1" max="999" step="1"><button type="button" class="cesStepUp" aria-label="+">+</button></span><span class="cesFreqLbl">${esc(t('fq_per', 'times per'))}</span><span class="cesSegments cesFreqSeg" role="radiogroup"></span></div>`);
      $mes.find('option').each(function () {
        $p.find('.cesFreqSeg').append(`<button type="button" class="cesSegment" role="radio" data-v="${esc(this.value)}">${esc($(this).text())}</button>`);
      });
      const $n = $p.find('.cesFreqNum').val(Math.max(1, parseInt($num.val(), 10) || 1));
      const setNum = (n) => {
        n = Math.min(999, Math.max(1, parseInt(n, 10) || 1));
        $n.val(n);
        $num.val(n).trigger('change');
      };
      $p.on('click', '.cesStepDown', () => setNum(parseInt($n.val(), 10) - 1));
      $p.on('click', '.cesStepUp', () => setNum(parseInt($n.val(), 10) + 1));
      $n.on('change', () => setNum($n.val()));
      const markSeg = () => $p.find('.cesFreqSeg .cesSegment').each(function () {
        const on = this.getAttribute('data-v') === ($mes.val() || 'day');
        this.classList.toggle('cesOn', on);
        this.setAttribute('aria-checked', on ? 'true' : 'false');
      });
      $p.on('click', '.cesFreqSeg .cesSegment', function () {
        $mes.val(this.getAttribute('data-v')).trigger('change');
        markSeg();
      });
      markSeg();
      $set.append($p);
    }
    const action = daysPanel('until_make_action', 'show_to_until_make_action_days');
    if (action) {
      if (hint) action.append($('<p class="cesFreqHint"></p>').text(hint));
      $set.append(action);
    }
    $body.prepend($head, $cards, $set);
    // Priority (CES 2.3.0): which popup goes first when Settings › Popups limits the popups per visit
    const $prio = input('priority');
    if ($prio.length) {
      const desc = $prio.closest('.ppsgenComponentRow').find('.ppsgenComponentLabel').attr('data-notice-label-desc') || '';
      const $line = $(`<div class="cesWWLine cesFreqPrio"><div class="cesWWLbl">${esc(t('fq_priority', 'Priority'))}</div><div class="cesWWCtl"></div></div>`);
      $line.find('.cesWWCtl').append($prio, desc ? $('<p class="cesFreqHint"></p>').text(desc) : '');
      $set.after($line);
    }
    const mark = () => {
      const v = $sel.val() || 'everyone';
      $cards.find('.cesRadioCard').each(function () {
        const on = this.getAttribute('data-v') === v;
        this.classList.toggle('cesOn', on);
        this.setAttribute('aria-checked', on ? 'true' : 'false');
      });
      $set.find('.cesFreqPanel').each(function () {
        this.hidden = this.getAttribute('data-for') !== v;
      });
      const p = freqPhrase();
      $head.text(t('fp_shows', 'Shows') + ' ' + p);
    };
    $cards.on('click', '.cesRadioCard', function () {
      $sel.val(this.getAttribute('data-v')).trigger('change');
      mark();
    });
    $card.on('change input', ':input', () => setTimeout(mark, 0));
    mark();
  }

  // One choice as chips (Closing)
  function chips($card, name) {
    const $sel = $card.find(`select[name="${P}[${name}]"]`).first();
    if (!$sel.length) return;
    const $row = $sel.closest('.ppsgenComponentRow');
    const $chips = $('<div class="cesChipsPick" role="radiogroup"></div>');
    // a PRO choice on Free ("pro_…" value): the PRO chip, and a click opens the PRO window instead of picking it
    const PRO_FEATURE = { close_on: 'close_after' };
    $sel.find('option').each(function () {
      const pro = /^pro_/.test(this.value);
      const label = shortLabel(this.value, $(this).text());
      $chips.append(`<button type="button" class="cesPick${pro ? ' cesPickPro' : ''}" role="radio" data-v="${this.value}"${pro ? ` data-pro="${PRO_FEATURE[name] || 'general'}"` : ''}>${$('<div>').text(label).html()}${pro ? ' <span class="cesProChip">PRO</span>' : ''}</button>`);
    });
    $row.find('.ppsgenComponentOption').hide();
    $row.append($chips);
    const mark = () => $chips.find('.cesPick').each(function () {
      this.classList.toggle('cesOn', this.getAttribute('data-v') === $sel.val());
    });
    $chips.on('click', '.cesPick', function () {
      const pro = this.getAttribute('data-pro');
      if (pro) {
        if (window.ppsgenProOffer) window.ppsgenProOffer.open({ feature: pro, campaign: name });
        return;
      }
      $sel.val(this.getAttribute('data-v')).trigger('change');
      mark();
    });
    $sel.on('change', mark);
    mark();
  }

  // Short multiple choices (devices, post types, search engines…) as chips of the same select
  function multiChips($scope) {
    $scope.find('select[multiple]').each(function () {
      const sel = this;
      if (sel.options.length > 12 || sel.dataset.cesChips) return;
      sel.dataset.cesChips = '1';
      const $chips = $('<div class="cesChipsPick cesChipsMulti"></div>');
      [...sel.options].forEach((o) => {
        $chips.append(`<button type="button" class="cesPick" data-v="${$('<div>').text(o.value).html()}">${$('<div>').text(o.text).html()}</button>`);
      });
      const $opt = $(sel).closest('.ppsgenComponentOption, .ppsgenComponentOptionInline');
      $opt.children().hide();
      $opt.append($chips);
      const mark = () => $chips.find('.cesPick').each(function () {
        const o = [...sel.options].find((x) => x.value === this.getAttribute('data-v'));
        this.classList.toggle('cesOn', !!(o && o.selected));
      });
      $chips.on('click', '.cesPick', function () {
        const o = [...sel.options].find((x) => x.value === this.getAttribute('data-v'));
        if (o) o.selected = !o.selected;
        $(sel).trigger('change');
        mark();
      });
      $(sel).on('change', mark);
      mark();
    });
  }

  // Audience (review 12-09): "who sees it" as three radio cards (over Hide for / Show only for logged-in users),
  // devices and post types as Show only / Hide + chips that are always there, the other rules (IPs, countries,
  // languages, search engines, URL, roles) as rule lines added with "+ Add condition". The old rows stay in the form
  // (out of sight) with their names and their show / hide rules; only their controls are moved.
  function audienceCards($card) {
    const $body = $card.find('.cesCardBody');
    if (!$body.length || $card.data('cesAud')) return;
    $card.data('cesAud', 1);
    const chipTexts = { add: t('au_add', 'Add'), find: t('au_find', 'Find'), noMore: t('au_nomore', 'Nothing more to add'), none: t('au_none', 'Nothing to pick'), remove: t('au_remove', 'Remove') };
    const valueRow = (key) => $card.find(`.ppsgenComponentRow[data-toggle-name="${P}[${key}_action]"]`).first();
    // a long list (countries, languages…) as chips with a search; short ones are chips already (multiChips)
    const chipsFor = ($opt) =>
      $opt.find('select[multiple]').each(function () {
        if (!this.dataset.cesChips && window.ppsgenTagChips) window.ppsgenTagChips(this, chipTexts);
      });
    const clearValues = ($vals) => {
      $vals.find('select[multiple]').each(function () {
        [...this.options].forEach((o) => (o.selected = false));
        $(this).trigger('change');
      });
      $vals.find('input[type="text"], textarea').each(function () {
        $(this).val('').trigger('change');
      });
    };

    // who sees it
    const $hideLog = field('hide_for_logged_in');
    const $showLog = field('show_for_logged_in');
    let $who = $();
    if ($hideLog.length && $showLog.length) {
      $who = $(`<div class="cesWWLine cesWWWho"><div class="cesWWLbl">${esc(t('au_who', 'Who sees it'))}</div><div class="cesRadioCards cesWhoCards" role="radiogroup"></div></div>`);
      [
        ['all', t('au_all', 'Everyone'), t('au_all_d', 'guests and logged-in users')],
        ['guests', t('au_guests', 'Guests only'), t('au_guests_d', 'not logged in')],
        ['users', t('au_users', 'Logged-in only'), t('au_users_d', 'people with an account')],
      ].forEach(([v, l, d]) => {
        $who.find('.cesWhoCards').append(`<button type="button" class="cesRadioCard" role="radio" data-v="${v}"><i></i><span><b>${esc(l)}</b><small>${esc(d)}</small></span></button>`);
      });
      const cur = () => {
        const h = $hideLog.is(':checked');
        const s = $showLog.is(':checked');
        return !h && !s ? 'all' : h && !s ? 'guests' : s && !h ? 'users' : '';
      };
      const mark = () =>
        $who.find('.cesRadioCard').each(function () {
          const on = this.getAttribute('data-v') === cur();
          this.classList.toggle('cesOn', on);
          this.setAttribute('aria-checked', on ? 'true' : 'false');
        });
      const setCb = ($c, on) => {
        if ($c.is(':checked') !== on) $c.prop('checked', on).trigger('change');
      };
      $who.on('click', '.cesRadioCard', function () {
        const v = this.getAttribute('data-v');
        setCb($hideLog, v === 'guests');
        setCb($showLog, v === 'users');
        mark();
      });
      $hideLog.add($showLog).on('change', mark);
      $hideLog.add($showLog).closest('.ppsgenComponentRow').addClass('cesWWKeep');
      mark();
    }
    // the contacts rule ("Who sees it" list / tags) keeps its select, under its own name
    const $contacts = field('audience').closest('.ppsgenComponentRow');
    $contacts.find('.ppsgenComponentLabel').first().contents().filter(function () {
      return this.nodeType === 3 && this.nodeValue.trim() !== '';
    }).first().replaceWith(document.createTextNode(t('au_contacts', 'Contacts')));

    // devices and post types: All / Show only / Hide + the chips, always shown
    const segLine = (key, label) => {
      const $act = field(key + '_action');
      if (!$act.length) return $();
      const $vrow = valueRow(key);
      const sel = $vrow.find('select[multiple]')[0];
      const $line = $(`<div class="cesWWLine cesWWSegLine" data-k="${key}"><div class="cesWWLbl">${esc(label)}</div><div class="cesWWCtl"><div class="cesSegments cesWWSeg" role="radiogroup"></div><div class="cesWWVals"></div></div></div>`);
      [['', t('au_any', 'All')], ['show', t('au_show', 'Show only')], ['hide', t('au_hide', 'Hide')]].forEach(([v, l]) => {
        if (v === '' || $act.find(`option[value="${v}"]`).length) $line.find('.cesWWSeg').append(`<button type="button" class="cesSegment" role="radio" data-v="${v}">${esc(l)}</button>`);
      });
      const $opt = $vrow.find('.ppsgenComponentOption').first();
      chipsFor($opt);
      $line.find('.cesWWVals').append($opt);
      $act.closest('.ppsgenComponentRow').addClass('cesWWKeep');
      $vrow.addClass('cesWWKeep');
      const mark = () => {
        const v = String($act.val() || '');
        $line.find('.cesSegment').each(function () {
          const on = this.getAttribute('data-v') === v;
          this.classList.toggle('cesOn', on);
          this.setAttribute('aria-checked', on ? 'true' : 'false');
        });
        $line.toggleClass('cesWWAll', v === '');
      };
      $line.on('click', '.cesSegment', function () {
        const v = this.getAttribute('data-v');
        $act.val(v).trigger('change');
        if (v === '') clearValues($line.find('.cesWWVals'));
        mark();
      });
      // picking a chip while "All" is on means "show only these"
      if (sel) {
        $(sel).on('change', () => {
          if (!$act.val() && [...sel.options].some((o) => o.selected)) $act.val('show').trigger('change');
          mark();
        });
      }
      mark();
      return $line;
    };
    const $devices = segLine('hide_for_devices', t('au_devices', 'Devices'));
    const $types = segLine('hide_for_post_types', t('au_types', 'Post types'));

    // the other rules: a line each, only when it is on; "+ Add condition" turns one on
    // [field key, name, group]; a PRO rule a Free site does not have is listed with the PRO chip and opens the PRO
    // window (key with "pro:" = only its name is known here)
    const GROUPS = [
      ['traffic', t('g_traffic', 'Traffic source')],
      ['visitor', t('g_visitor', 'Visitor')],
      ['contacts', t('g_contacts', 'Contacts')],
      ['behaviour', t('g_behaviour', 'Behaviour')],
      ['advanced', t('g_advanced', 'Advanced')],
      ['shop', t('g_shop', 'Shop')],
    ];
    const RULES = [
      ['referrer', t('au_referrer', 'Came from (referrer)'), 'traffic'],
      ['query_param', t('au_query', 'UTM and link parameters'), 'traffic'],
      ['hide_for_search_engines', t('au_search', 'Search engines & social media'), 'traffic'],
      ['visitor_type', t('au_visitor', 'New or returning visitor'), 'visitor'],
      ['hide_for_countries', t('au_countries', 'Countries'), 'visitor'],
      ['hide_for_languages', t('au_langs', 'Languages'), 'visitor'],
      ['browsers', t('au_browsers', 'Browsers'), 'visitor'],
      ['os', t('au_os', 'Operating systems'), 'visitor'],
      ['hide_for_user_roles', t('au_roles', 'User roles'), 'visitor'],
      ['popup_history', t('au_history', 'Saw, closed or sent a popup or form'), 'behaviour'],
      ['visited_pages', t('au_visited', 'Visited pages before'), 'behaviour'],
      ['hide_preg_url', t('au_url', 'URL match'), 'advanced'],
      ['hide_for_ips', t('au_ips', 'IP addresses'), 'advanced'],
      ['cookie', t('au_cookie', 'Cookie'), 'advanced'],
      ['js_var', t('au_jsvar', 'JavaScript variable'), 'advanced'],
      ['page_element', t('au_element', 'Element on the page'), 'advanced'],
      ['page_title', t('au_title', 'Page title contains'), 'advanced'],
      ['woo_cart_count', t('au_cart', 'Cart: items and total'), 'shop'],
    ];
    const PRO_ONLY = ['popup_history', 'visited_pages', 'cookie', 'js_var', 'page_element', 'page_title', 'woo_cart_count'];
    const $rules = $('<div class="cesWWRules"></div>');
    const lines = [];
    RULES.forEach(([key, label, group]) => {
      let $act = field(key + '_action');
      let pro = false;
      if (!$act.length) {
        $act = field('pro_' + key + '_action');
        pro = $act.length > 0;
      }
      if (!$act.length) {
        // Free: a PRO-only rule, in the menu with the PRO chip
        if (PRO_ONLY.indexOf(key) !== -1 && window.ppsgenProOffer) lines.push({ key, label, group, pro: true, ghost: true, on: () => false });
        return;
      }
      const $arow = $act.closest('.ppsgenComponentRow');
      const $vrow = valueRow(key);
      const opts = $act.find('option').filter((_, o) => o.value !== '');
      const $line = $(`<div class="cesWWRule" data-k="${key}"><span class="cesSegments cesWWSeg" role="radiogroup"></span><b class="cesWWRuleName">${esc(label)}${pro ? ' <span class="cesProChip">PRO</span>' : ''}</b><div class="cesWWVals"></div><button type="button" class="cesWWRuleX" title="${esc(t('au_remove', 'Remove'))}" aria-label="${esc(t('au_remove', 'Remove'))} ${esc(label)}"><span class="dashicons dashicons-no-alt"></span></button></div>`);
      opts.each(function () {
        $line.find('.cesWWSeg').append(`<button type="button" class="cesSegment" role="radio" data-v="${esc(this.value)}">${esc(/^hide/.test(this.value) ? t('au_hide', 'Hide') : t('au_show', 'Show only'))}</button>`);
      });
      if ($vrow.length) {
        const $opt = $vrow.find('.ppsgenComponentOption').first();
        chipsFor($opt);
        $line.find('.cesWWVals').append($opt);
        $vrow.addClass('cesWWKeep');
      }
      // countries: the long GeoLite warning becomes one hint line, on this rule only
      // by its class (the text is translated); an older CES PRO printed it without the class, in English
      let $warn = $arow.find('p.cesGeoNote').first();
      if (!$warn.length) $warn = $arow.find('p').filter((_, p) => /GeoLite/i.test(p.textContent)).first();
      if ($warn.length && $warn.hasClass('cesGeoNote')) {
        // CES PRO 2.3.0: the database is included; its note carries the MaxMind attribution as it is
        $line.append($('<p class="cesWWHint"></p>').append($warn.contents().clone()));
        $warn.closest('.ppsgenComponentRow').addClass('cesWWKeep');
      } else if ($warn.length) {
        const href = $warn.find('a').attr('href') || '';
        $line.append(`<p class="cesWWHint">${esc(t('au_geo', "Countries come from the visitor's IP address. For more precise results add the free CES PRO GeoLite add-on."))}${href ? ` <a href="${esc(href)}" target="_blank" rel="noopener">${esc(t('au_geo_link', 'Get it on your account page'))}</a>` : ''}</p>`);
        $warn.closest('.ppsgenComponentRow').addClass('cesWWKeep');
      }
      $arow.addClass('cesWWKeep');
      const mark = () => {
        const v = String($act.val() || '');
        $line.prop('hidden', v === '');
        $line.find('.cesSegment').each(function () {
          const on = this.getAttribute('data-v') === v;
          this.classList.toggle('cesOn', on);
          this.setAttribute('aria-checked', on ? 'true' : 'false');
        });
      };
      $line.on('click', '.cesSegment', function () {
        $act.val(this.getAttribute('data-v')).trigger('change');
        mark();
        syncAdd();
      });
      $line.on('click', '.cesWWRuleX', () => {
        $act.val('').trigger('change');
        clearValues($line.find('.cesWWVals'));
        mark();
        syncAdd();
      });
      $act.on('change', mark);
      mark();
      $rules.append($line);
      lines.push({ key, label, group, pro, $act, $line, on: () => String($act.val() || '') !== '', first: opts.first().val() });
    });
    // Contacts: the CRM rule ("Who sees it" › everyone / contacts / a list / a tag) as a line of its own, off = everyone
    const $aud = field('audience');
    if ($aud.length) {
      const $arow = $aud.closest('.ppsgenComponentRow');
      const $line = $(`<div class="cesWWRule cesWWRuleCrm" data-k="audience"><b class="cesWWRuleName">${esc(t('au_crm', 'CRM contacts'))}</b><div class="cesWWVals"></div><button type="button" class="cesWWRuleX" title="${esc(t('au_remove', 'Remove'))}" aria-label="${esc(t('au_remove', 'Remove'))} ${esc(t('au_crm', 'CRM contacts'))}"><span class="dashicons dashicons-no-alt"></span></button></div>`);
      $line.find('.cesWWVals').append($arow.find('.ppsgenComponentOption').first());
      $arow.addClass('cesWWKeep');
      // its list / tag rows follow the rule line
      $card.find(`.ppsgenComponentRow[data-toggle-name="${P}[audience]"]`).each(function () {
        $line.find('.cesWWVals').append($(this).addClass('cesWWCrmSub'));
      });
      const mark = () => $line.prop('hidden', String($aud.val() || 'everyone') === 'everyone');
      $line.on('click', '.cesWWRuleX', () => {
        $aud.val('everyone').trigger('change');
        mark();
        syncAdd();
      });
      $aud.on('change', mark);
      mark();
      $rules.prepend($line);
      lines.push({ key: 'audience', label: t('au_crm', 'CRM contacts'), group: 'contacts', pro: false, $act: $aud, $line, on: () => String($aud.val() || 'everyone') !== 'everyone', first: 'unknown' });
    }
    const $add = $(`<div class="cesWWAddWrap"><button type="button" class="cesWWAdd" aria-haspopup="menu" aria-expanded="false"><span class="dashicons dashicons-plus-alt2"></span>${esc(t('au_addCond', 'Add condition'))}</button><div class="cesWWAddMenu" role="menu" hidden></div></div>`);
    const $menu = $add.find('.cesWWAddMenu');
    const closeMenu = () => {
      $menu.prop('hidden', true);
      $add.find('.cesWWAdd').attr('aria-expanded', 'false');
      $(document).off('.cesWWAdd');
    };
    function syncAdd() {
      const free = lines.filter((l) => !l.on());
      $add.prop('hidden', !free.length);
      $menu.html(GROUPS.map(([g, name]) => {
        const items = free.filter((l) => l.group === g);
        if (!items.length) return '';
        return `<div class="cesWWAddGroup" role="presentation">${esc(name)}</div>` + items.map((l) => `<button type="button" role="menuitem" data-k="${l.key}">${esc(l.label)}${l.pro ? ' <span class="cesProChip">PRO</span>' : ''}</button>`).join('');
      }).join(''));
    }
    $add.on('click', '.cesWWAdd', () => {
      if (!$menu.prop('hidden')) {
        closeMenu();
        return;
      }
      syncAdd();
      $menu.prop('hidden', false);
      $add.find('.cesWWAdd').attr('aria-expanded', 'true');
      setTimeout(() => {
        $(document)
          .on('mousedown.cesWWAdd', (e) => {
            if (!$(e.target).closest($add).length) closeMenu();
          })
          .on('keydown.cesWWAdd', (e) => {
            if (e.key === 'Escape') closeMenu();
          });
      }, 0);
    });
    $menu.on('click', 'button[data-k]', function () {
      const l = lines.find((x) => x.key === this.getAttribute('data-k'));
      closeMenu();
      if (!l) return;
      if (l.ghost) {
        window.ppsgenProOffer.open({ feature: 'display_conditions', campaign: 'condition_' + l.key });
        return;
      }
      l.$act.val(l.first).trigger('change');
      l.$line.prop('hidden', false).find('.cesSegment').first().trigger('click');
      const $first = l.$line.find('.cesWWVals :input:visible, .cesWWVals .cesTagAdd, .cesWWVals .cesPick').first();
      if ($first.length) $first.trigger('focus');
    });
    syncAdd();

    const $block = $('<div class="cesWWAud"></div>').append($devices, $types, $rules, $add);
    const $other = field('hide_other').closest('.ppsgenComponentRow');
    if ($other.length && $other.parent().is($body)) $other.before($block);
    else $body.append($block);
    $body.prepend($who);
  }

  // Pages › Show on: Everywhere / Only on… as a segment (the same select)
  function showOnSeg($card) {
    const $sel = field('show_pages');
    const sel = $sel[0];
    if (!sel || sel.dataset.cesSeg) return;
    sel.dataset.cesSeg = '1';
    const $opt = $sel.closest('.ppsgenComponentOption').addClass('cesWWSegHost');
    const $seg = $('<div class="cesSegments cesWWSeg" role="radiogroup"></div>');
    [...sel.options].forEach((o) => $seg.append(`<button type="button" class="cesSegment" role="radio" data-v="${esc(o.value)}">${esc(o.text)}</button>`));
    $opt.append($seg);
    const mark = () =>
      $seg.find('.cesSegment').each(function () {
        const on = this.getAttribute('data-v') === String($sel.val());
        this.classList.toggle('cesOn', on);
        this.setAttribute('aria-checked', on ? 'true' : 'false');
      });
    $seg.on('click', '.cesSegment', function () {
      $sel.val(this.getAttribute('data-v')).trigger('change');
      mark();
    });
    $sel.on('change', mark);
    mark();
    return $card;
  }

  // The sentence: who, on what, where, when, how often, how it closes; plus what would make it never show or stick
  function summary($sum) {
    const b = (s) => `<b>${$('<div>').text(s).html()}</b>`;
    const on = val('show_on') || 'page_load';
    const optText = (name, v) => {
      const o = field(name).find(`option[value="${v}"]`);
      return o.length ? shortLabel(v, o.text()) : v;
    };
    const parts = [];
    let warnWho = false;
    // devices
    const devSel = $(`select[name="${P}[hide_for_devices][]"]`)[0];
    const all = ['mobile', 'tablet', 'desktop'];
    let shown = all;
    let noDevices = false;
    if (devSel) {
      const picked = [...devSel.options].filter((o) => o.selected).map((o) => o.value);
      const showMode = val('hide_for_devices_action') === 'show';
      if (picked.length) shown = showMode ? all.filter((d) => picked.includes(d)) : all.filter((d) => !picked.includes(d));
      noDevices = !shown.length;
    }
    const dn = { mobile: t('dev_mobile', 'phones'), tablet: t('dev_tablet', 'tablets'), desktop: t('dev_desktop', 'computers') };
    parts.push(t('shows_on', 'Shows on') + ' ' + b(shown.length === 3 ? t('dev_all', 'every device') : shown.map((d) => dn[d]).join(', ') || '—'));
    // who: guests or logged-in users only
    const hl = val('hide_for_logged_in');
    const sl = val('show_for_logged_in');
    if (hl && !sl) parts.push(t('to_guests', 'to guests'));
    if (sl && !hl) parts.push(t('to_users', 'to logged-in users'));
    if (sl && hl) warnWho = true;
    // pages
    const pages = val('show_pages') || 'all';
    const count = (n) => $(`[name^="${P}[${n}]"]`).filter((_, e) => String(e.value || '').trim() !== '').length;
    const nShow = count('show_targets');
    const nHide = count('hide_targets');
    let where = pages === 'show_on_pages' ? t('pg_only', 'only on the chosen pages') + (nShow ? ` (${nShow})` : '') : t('pg_all', 'on all pages');
    if (nHide) where += ' ' + t('pg_except', 'except') + ' ' + nHide;
    parts.push(b(where));
    const head = parts.splice(0, parts.length);
    // trigger
    let when = optText('show_on', on).toLowerCase();
    const $delay = $(`input[type="number"][name="${P}[show_on_page_load_delay]"]`);
    if (on === 'page_load' && $delay.length && $delay.closest('.ppsgenComponentRow').is(':visible') && parseFloat($delay.val()) > 0) {
      const d = parseFloat($delay.val()) || 0;
      when = t('after', 'after') + ' ' + (d >= 1000 ? Math.round(d / 1000) : d) + ' ' + t('sec', 's') + ' ' + t('pg_load', 'when the page loads');
    }
    if (on === 'scroll_window' && val('show_on_scroll_window_perc_scroll')) when += ' ' + val('show_on_scroll_window_perc_scroll') + '%';
    parts.push(b(when));
    // schedule
    if (val('show_date')) parts.push(t('between', 'between') + ' ' + b((val('show_date_from') || '…') + ' – ' + (val('show_date_to') || '…')));
    if (val('show_time')) parts.push(t('from_time', 'from') + ' ' + b((val('show_time_from') || '…') + ' ' + t('to_time', 'to') + ' ' + (val('show_time_to') || '…')));
    if (val('show_days_enb')) {
      const days = $(`[name="${P}[show_days][]"]:checked`).map((_, e) => e.parentElement.textContent.trim()).get();
      if (days.length) parts.push(t('on_days', 'on') + ' ' + b(days.join(' ')));
    }
    // frequency: the same words as the Frequency card
    if (field('show_to').length) parts.push(b(freqPhrase()));
    $sum.find('.cesWWSumText').html(head.join(' ') + (parts.length ? ', ' + parts.join(', ') : '') + '.');
    // warnings
    const warn = [];
    if (noDevices) warn.push(t('warn_devices', 'No device is left: the popup will not show anywhere.'));
    if (warnWho) warn.push(t('warn_who', 'Hidden for logged-in users and shown only to them: nobody will see it.'));
    if (val('hide_close_btn') && (val('close_on') || 'user_close') === 'user_close') warn.push(t('warn_close', 'The close button is hidden and nothing else closes the popup.'));
    const $act = $('[name="data[popup][active]"]').not('[type="hidden"]');
    if ($act.length && !$act.is(':checked')) warn.push(t('warn_off', 'The popup is off: it is not shown on the site.'));
    $sum.find('.cesWWWarn').html(warn.map((w) => `<li>${$('<div>').text(w).html()}</li>`).join('')).toggle(warn.length > 0);
    $sum.find('.cesWWSumBox').toggleClass('cesWWHasWarn', warn.length > 0);
  }

  $(function () {
    if (!document.body.classList.contains('ppsgen-ui')) return;
    const $pane = $('.ppsgenObjEditTab[data-tab="options"]');
    if (!$pane.length || !$(`[name="${P}[show_on]"]`).length) return;
    setTimeout(() => build($pane), 60);
  });
})(window.jQuery);
