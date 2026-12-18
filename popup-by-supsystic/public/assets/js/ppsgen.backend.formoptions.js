/*
 * CES 2.3.0 form editor, Options tab: a menu on the left (General, Who sees it, Contacts & CRM, After submit,
 * Notifications, Advanced) and cards. Only a wrapper: the same fields are moved into the cards; tiles, radio cards,
 * chips and the contact scheme set those fields and fire change, so the old show / hide rules and saving stay.
 */
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenFormOptionsL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);
  const P = 'data[form][settings]';
  const F = 'data[form]';

  const STEPS = [
    ['general', 'dashicons-admin-generic', 'General', 'name, form type'],
    ['who', 'dashicons-visibility', 'Who sees it', 'restrictions, roles'],
    ['where', 'dashicons-location', 'Where', 'in your posts, no shortcode'],
    ['crm', 'dashicons-id', 'Contacts & CRM', 'contact, tags, opt-in'],
    ['after', 'dashicons-yes', 'After submit', 'message or page'],
    ['notify', 'dashicons-email-alt', 'Notifications', 'emails to you and the contact'],
    ['advanced', 'dashicons-ellipsis', 'Advanced', 'class, id, dates'],
  ];
  const TYPE_ICONS = { submit: 'email', create_contact: 'id', login: 'admin-network', logout: 'migrate', signup: 'plus-alt2', reset_password: 'image-rotate' };

  const names = ($el) => $el.find('[name]').map((_, e) => e.getAttribute('name')).get().join(' ');
  function stepOf($unit) {
    if ($unit.is('.cesFormWhere')) return 'where';
    // CES 2.3.0: "What to do with the contact" (tags, lists) belongs to After submit
    if ($unit.is('.cesFOContact')) return 'after';
    const n = names($unit);
    if (/\[form_restrictions/.test(n)) return 'who';
    if (/\[form_logic|contact_email_confirmation|contact_handle_signup|signup_email_confirmation/.test(n)) return 'crm';
    if (/\[redirect_link\]|\[html_success_msg\]/.test(n)) return 'after';
    if (/\[mail_config_id\]|\[template_id\]|\[send_admin|\[send_contact/.test(n)) return 'notify';
    if (/\[form_class\]|\[form_id\]|\[created_at\]|\[updated_at\]/.test(n)) return 'advanced';
    if (/\[form_type\]|\[active\]|\[name\]|logform_|regform_|resform_/.test(n)) return 'general';
    return null;
  }

  function build($pane) {
    const $list = $pane.find('.ppsgenComponentsList').first();
    if (!$list.length || $list.data('cesFO')) return;
    $list.data('cesFO', 1);
    const $wrap = $('<div class="cesWW cesFO"></div>');
    const $nav = $('<nav class="cesWWSteps"></nav>');
    const $main = $('<div class="cesWWMain"></div>');
    const cards = {};
    STEPS.forEach(([id, ico, title, sub]) => {
      $nav.append(`<a href="#" class="cesWWStep" data-step="${id}"><b class="dashicons ${ico}"></b><span>${t('s_' + id, title)}<small>${t('d_' + id, sub)}</small></span></a>`);
      cards[id] = $(`<section class="cesCard cesWWCard" data-step="${id}"><header class="cesCardHead"><span class="cesCardIco dashicons ${ico}"></span><span class="cesCardTitle">${t('s_' + id, title)}<small>${t('d_' + id, sub)}</small></span></header><div class="cesCardBody"></div></section>`);
      $main.append(cards[id]);
    });
    // Units = the list's children; headings travel with the unit after them; units with no fields follow the last one
    let last = 'general';
    let pending = [];
    $list.children().each(function () {
      const $u = $(this);
      if (/^H[34]$/.test(this.tagName) || $u.is('.ppsgen-help-text-title, .ppsgen-help-text')) {
        pending.push(this);
        return;
      }
      const step = stepOf($u) || last;
      last = step;
      const $body = cards[step].find('.cesCardBody');
      pending.forEach((p) => $body.append(p));
      pending = [];
      $body.append(this);
    });
    pending.forEach((p) => cards[last].find('.cesCardBody').append(p));
    // The old section titles are the cards now
    $main.find('.cesCardBody > h3').addClass('cesFOOldHead');
    $wrap.append($nav, $main);
    $list.append($wrap);

    typeTiles(cards.general);
    radioCards(cards.who, `${P}[form_restrictions]`);
    audienceLabel(cards.who);
    contactScheme(cards.crm);
    afterSubmit(cards.after);
    contactBlock(cards.after);
    notifications(cards.notify);
    multiChips($wrap);

    const showCrm = () => {
      const type = String($(`select[name="${F}[form_type]"]`).val() || 'submit');
      const on = type === 'create_contact' || type === 'signup';
      cards.crm.toggle(on);
      $nav.find('[data-step="crm"]').toggle(on);
    };
    $(`select[name="${F}[form_type]"]`).on('change', showCrm);
    showCrm();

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
      $main.find('.cesWWCard').each(function () {
        io.observe(this);
      });
    }
    $nav.find('.cesWWStep').first().addClass('cesOn');
  }

  function typeTiles($card) {
    const $sel = $card.find(`select[name="${F}[form_type]"]`).first();
    if (!$sel.length) return;
    const $row = $sel.closest('.ppsgenComponentRow');
    const $tiles = $('<div class="cesTiles2 cesTiles2Wide" role="radiogroup"></div>');
    $sel.find('option').each(function () {
      const label = $(this).text().replace(/Worpdress/g, 'WordPress');
      $tiles.append(`<button type="button" class="cesTile2" role="radio" data-v="${this.value}"><span class="dashicons dashicons-${TYPE_ICONS[this.value] || 'forms'}"></span><b>${$('<div>').text(label).html()}</b></button>`);
    });
    $row.addClass('cesWWControlRow').find('.ppsgenComponentOption').hide();
    $row.append($tiles);
    const mark = () => $tiles.find('.cesTile2').each(function () {
      const on = this.getAttribute('data-v') === $sel.val();
      this.classList.toggle('cesOn', on);
      this.setAttribute('aria-checked', on ? 'true' : 'false');
    });
    $tiles.on('click', '.cesTile2', function () {
      $sel.val(this.getAttribute('data-v')).trigger('change');
      mark();
    });
    $sel.on('change', mark);
    mark();
  }

  // The audience row (shared with popups) is called "Who sees it" there; here the step has that name already
  function audienceLabel($card) {
    const $label = $card.find(`[name="${P}[audience]"]`).closest('.ppsgenComponentRow').find('.ppsgenComponentLabel').first();
    if (!$label.length) return;
    const name = t('audience', 'Audience');
    $label.attr('data-notice-label', name);
    const text = [...$label[0].childNodes].find((n) => n.nodeType === 3 && n.textContent.trim());
    if (text) text.textContent = name;
    else $label.prepend(document.createTextNode(name));
  }

  function radioCards($card, name) {
    const $sel = $card.find(`select[name="${name}"]`).first();
    if (!$sel.length) return;
    const $row = $sel.closest('.ppsgenComponentRow');
    const $cards = $('<div class="cesRadioCards cesRadioCards2" role="radiogroup"></div>');
    $sel.find('option').each(function () {
      const txt = $(this).text();
      const m = txt.match(/^(.*?)\s*\((.*)\)\s*$/);
      $cards.append(`<button type="button" class="cesRadioCard" role="radio" data-v="${this.value}"><i></i><span><b>${$('<div>').text(m ? m[1] : txt).html()}</b><small>${$('<div>').text(m ? m[2] : '').html()}</small></span></button>`);
    });
    $row.addClass('cesWWControlRow').find('.ppsgenComponentOption').hide();
    $row.append($cards);
    const mark = () => $cards.find('.cesRadioCard').each(function () {
      this.classList.toggle('cesOn', this.getAttribute('data-v') === $sel.val());
    });
    $cards.on('click', '.cesRadioCard', function () {
      $sel.val(this.getAttribute('data-v')).trigger('change');
      mark();
    });
    $sel.on('change', mark);
    mark();
  }

  // Contacts & CRM: 1 the email field → 2 found? update or only add → 3 tags; the same selects, placed in the scheme
  function contactScheme($card) {
    const $email = $card.find(`select[name="${P}[form_logic_email_field]"]`).first();
    const $logic = $card.find(`select[name="${P}[form_logic]"]`).first();
    if (!$email.length || !$logic.length) return;
    const $scheme = $(`<div class="cesScheme">
      <div class="cesSchemeStep"><div class="cesSchemeTitle">1 · ${t('sch1', 'Form sent')}</div><div class="cesSchemeSub">${t('sch1s', 'Email field')}</div><div class="cesSchemeSlot" data-slot="email"></div></div>
      <div class="cesSchemeArrow">→</div>
      <div class="cesSchemeStep"><div class="cesSchemeTitle">2 · ${t('sch2', 'Contact found?')}</div><div class="cesSchemeSub">${t('sch2s', 'Yes: what to do · No: a new contact')}</div><div class="cesSchemeSlot" data-slot="logic"></div></div>
    </div>`);
    const move = ($sel, slot) => {
      if (!$sel.length) return;
      const $row = $sel.closest('.ppsgenComponentRow');
      const $opt = $sel.closest('.ppsgenComponentOption');
      $scheme.find(`[data-slot="${slot}"]`).append($opt.children());
      $row.addClass('cesFOMoved');
    };
    move($email, 'email');
    move($logic, 'logic');
    $card.find('.cesCardBody').prepend($scheme);
    // the logic select as two chips
    // two cards: a short name + what it means; the option's own text stays as the tooltip
    const NAMES = {
      change_contact_field: [t('logicUpd', 'Update the contact'), t('logicUpdS', 'with the new data (signed-in user or after email confirmation)')],
      add_submit: [t('logicAdd', 'Keep the contact as it is'), t('logicAddS', 'only add this submission to it')],
    };
    const $chips = $('<div class="cesChipsPick cesPickCards"></div>');
    $logic.find('option').each(function () {
      const own = $(this).text().trim();
      const n = NAMES[this.value] || [own, ''];
      const esc = (x) => $('<div>').text(x).html();
      $chips.append(`<button type="button" class="cesPick" data-v="${esc(this.value)}" title="${esc(own)}"><b>${esc(n[0])}</b>${n[1] ? `<span>${esc(n[1])}</span>` : ''}</button>`);
    });
    $logic.hide().next('.ppsgenselect').hide();
    $logic.siblings('.ppsgenselect-single, .ppsgenselect-container').hide();
    $logic.after($chips);
    const mark = () => $chips.find('.cesPick').each(function () {
      this.classList.toggle('cesOn', this.getAttribute('data-v') === $logic.val());
    });
    $chips.on('click', '.cesPick', function () {
      $logic.val(this.getAttribute('data-v')).trigger('change');
      mark();
    });
    $logic.on('change', mark);
    mark();
  }

  // After submit: "Then: show a message / go to a page" over the redirect link (an empty link = the message)
  function afterSubmit($card) {
    const $link = $card.find(`input[name="${P}[redirect_link]"]`).first();
    if (!$link.length) return;
    const $linkRow = $link.closest('.ppsgenComponentRow');
    const $msgRow = $card.find(`textarea[name="${P}[html_success_msg]"]`).closest('.ppsgenComponentRow');
    let keep = $link.val() || '/';
    const $row = $(`<div class="ppsgenComponentRow cesFOThen"><div class="ppsgenComponentLabel">${t('then', 'Then')}</div><div class="ppsgenComponentOption"><div class="cesSeg"><button type="button" data-v="msg">${t('then_msg', 'Show a message')}</button><button type="button" data-v="page">${t('then_page', 'Go to a page')}</button></div></div></div>`);
    $card.find('.cesCardBody').prepend($row);
    const mode = () => (String($link.val() || '').trim() === '' ? 'msg' : 'page');
    const paint = () => {
      const m = mode();
      $row.find('button').each(function () {
        this.classList.toggle('cesOn', this.getAttribute('data-v') === m);
      });
      $linkRow.toggle(m === 'page');
    };
    $row.on('click', 'button', function () {
      const v = this.getAttribute('data-v');
      if (v === 'msg' && mode() === 'page') {
        keep = $link.val();
        $link.val('').trigger('input').trigger('change');
      } else if (v === 'page' && mode() === 'msg') {
        $link.val(keep || '/').trigger('input').trigger('change');
        setTimeout(() => $link.trigger('focus'), 30);
      }
      paint();
    });
    $link.on('input change', paint);
    paint();
    if (!$msgRow.length) return;
  }

  // CES 2.3.0 After submit › "What to do with the contact": first in the card. Contact forms: tags, lists, the
  // automations they start (their entry rules, worked out here from what is picked) and the double opt-in rule;
  // a data-collection form: the switch to a contact form; other types (login, …): nothing
  function contactBlock($card) {
    const $box = $card.find('.cesFOContact').first();
    if (!$box.length) return;
    $card.find('.cesCardBody').prepend($box);
    const $type = $(`select[name="${F}[form_type]"]`);
    const $tags = $box.find(`select[name="${P}[specific_tags][]"]`);
    const $lists = $box.find(`select[name="${P}[specific_lists][]"]`);
    const $doi = $(`input[type="checkbox"][name="${P}[contact_email_confirmation]"]`).first();
    let chains = [];
    try {
      chains = JSON.parse($box.attr('data-chains') || '[]');
    } catch (e) {
      chains = [];
    }
    const esc = (v) => $('<div>').text(v).html();
    const paint = () => {
      const type = String($type.val() || 'submit');
      const contact = type === 'create_contact' || type === 'signup';
      $box.toggle(contact || type === 'submit');
      $box.find('.cesFOContactOn').prop('hidden', !contact);
      $box.find('.cesFONoContact').prop('hidden', type !== 'submit');
      const tags = ($tags.val() || []).map(String);
      const lists = ($lists.val() || []).map(String);
      const starts = chains.filter((c) => {
        const tagOk = !c.tags.length || (c.cond === 'and' ? c.tags.every((x) => tags.includes(x)) : c.tags.some((x) => tags.includes(x)));
        const listOk = !c.list || lists.includes(c.list);
        return (c.tags.length || c.list) && tagOk && listOk;
      });
      $box.find('.cesFOStarts').prop('hidden', !starts.length || !contact);
      $box.find('.cesFOStartsList').html(starts.map((c) => `<a href="${esc(c.url)}" target="_blank" rel="noopener">${esc(c.name)}</a>${c.active ? '' : ` <small>(${esc(t('off', ppsgenT('off')))})</small>`}`).join(', '));
      $box.find('.cesFODoi').prop('hidden', !contact || !$doi.is(':checked') || (!tags.length && !lists.length));
    };
    $box.on('click', '.cesFOMakeContact', () => {
      $type.val('create_contact').trigger('change');
      paint();
      $box.find(`select[name="${P}[specific_tags][]"]`).first().trigger('focus');
    });
    $type.on('change', paint);
    $tags.on('change', paint);
    $lists.on('change', paint);
    $doi.on('change', paint);
    paint();
  }

  // Notifications: "To you" and "To the contact" as two boxes; recipients as chips of the same field
  function notifications($card) {
    const box = (toggleName, title, sub) => {
      const $tg = $card.find(`input[type="checkbox"][name="${P}[${toggleName}]"]`).first();
      if (!$tg.length) return;
      const $first = $tg.closest('.ppsgenComponentRow');
      const $rows = $card.find(`[data-toggle-name="${P}[${toggleName}]"]`);
      const $box = $(`<div class="cesNotifyBox"><div class="cesNotifyHead"><b>${title}</b><span>— ${sub}</span></div></div>`);
      $first.before($box);
      $box.append($first.addClass('cesNotifySwitch'));
      $rows.each(function () {
        $box.append(this);
      });
    };
    box('send_admin', t('to_you', 'To you'), t('to_you_s', 'the submitted data by email'));
    box('send_contact', t('to_contact', 'To the contact'), t('to_contact_s', 'a message to the email they entered'));
    const $rcpt = $card.find(`input[name="${P}[send_admin_email]"]`).first();
    if ($rcpt.length) {
      const $chips = $('<div class="cesRcpt"><span class="cesRcptList"></span><input type="email" class="cesRcptAdd" placeholder="' + ppsgenT('+ email') + '"></div>');
      $rcpt.after($chips).addClass('cesRcptHidden');
      const list = () => String($rcpt.val() || '').split(',').map((s) => s.trim()).filter(Boolean);
      const write = (arr) => {
        $rcpt.val(arr.join(', ')).trigger('input').trigger('change');
        draw();
      };
      const draw = () => {
        $chips.find('.cesRcptList').html(list().map((e) => `<span class="cesRcptChip">${$('<div>').text(e).html()}<button type="button" data-e="${$('<div>').text(e).html()}" aria-label="${ppsgenT('remove')}">×</button></span>`).join(''));
      };
      $chips.on('click', 'button[data-e]', function () {
        const e = this.getAttribute('data-e');
        write(list().filter((x) => x !== e));
      });
      $chips.on('keydown', '.cesRcptAdd', function (ev) {
        if (ev.key === 'Enter' || ev.key === ',') {
          ev.preventDefault();
          const v = String(this.value || '').trim();
          if (v && /@/.test(v)) {
            write(list().concat([v]));
            this.value = '';
          }
        }
      });
      $chips.on('blur', '.cesRcptAdd', function () {
        const v = String(this.value || '').trim();
        if (v && /@/.test(v)) {
          write(list().concat([v]));
          this.value = '';
        }
      });
      draw();
    }
  }

  function multiChips($scope) {
    $scope.find('select[multiple]').each(function () {
      const sel = this;
      if (sel.options.length > 12 || sel.dataset.cesChips || $(sel).closest('.cesSchemeSlot').length) return;
      sel.dataset.cesChips = '1';
      const $chips = $('<div class="cesChipsPick cesChipsMulti"></div>');
      [...sel.options].forEach((o) => {
        if (!String(o.text || '').trim()) return;
        $chips.append(`<button type="button" class="cesPick" data-v="${$('<div>').text(o.value).html()}">${$('<div>').text(o.text).html()}</button>`);
      });
      // the select alone in its row: the row's controls make way for the chips; a select inside a part of a row
      // (Where › post types, next to the insert mode and the content lock) hides only itself
      const $parent = $(sel).parent();
      if ($parent.is('.ppsgenComponentOption, .ppsgenComponentOptionInline')) {
        $parent.children().hide();
        $parent.append($chips);
      } else {
        $(sel).hide().siblings('.ppsgenselect-container').hide();
        $parent.append($chips);
      }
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

  $(function () {
    if (!document.body.classList.contains('ppsgen-ui')) return;
    const $pane = $('.ppsgenObjEditTab[data-tab="options"]');
    if (!$pane.length || !$(`select[name="${F}[form_type]"]`).length) return;
    setTimeout(() => build($pane), 80);
  });
})(window.jQuery);
