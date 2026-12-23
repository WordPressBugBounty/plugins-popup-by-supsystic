/* CES AI › Assistant: the chat on its page and in the floating panel on every CES page (one chat, remembered) */
jQuery(function ($) {
  'use strict';
  const L = window.ppsgenAiChat || {};
  const T = L.t || {};
  const KEY = 'ppsgenAiChatId';
  const esc = (s) => $('<div>').text(String(s == null ? '' : s)).html();
  const post = (action, data) => $.post(L.ajax, Object.assign({ action: 'ppsgen_ai_' + action, nonce: L.nonce }, data || {}));
  const ico = (name) => '<span class="dashicons dashicons-' + name + '" aria-hidden="true"></span>';
  const wand = '<span class="cesAiWandIco" aria-hidden="true"></span>';

  // A small, safe Markdown: paragraphs, lists, **bold**, `code`, [links](https://…) and bare links.
  // Links in ONE pass, and a link address never holds quotes, brackets or < >: a link made here is never scanned again
  const inline = (s) =>
    esc(s)
      .replace(/`([^`]+)`/g, '<code>$1</code>')
      .replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>')
      .replace(/\[([^\]]+)\]\((https?:\/\/[^\s"'<>()[\]]+)\)|(^|[\s(])(https?:\/\/[^\s"'<>()[\]]+)/g, (m, t, u, p, b) => (t !== undefined ? '' : p) + '<a href="' + (t !== undefined ? u : b) + '" target="_blank" rel="noopener">' + (t !== undefined ? t : b) + '</a>');
  const md = (text) => {
    const out = [];
    let list = null;
    const close = () => {
      if (list) out.push('</' + list + '>');
      list = null;
    };
    String(text || '')
      .split(/\r?\n/)
      .forEach((line) => {
        const ul = line.match(/^\s*[-*•]\s+(.*)$/);
        const ol = line.match(/^\s*\d+[.)]\s+(.*)$/);
        const h = line.match(/^\s*#{1,6}\s+(.*)$/);
        if (ul || ol) {
          const kind = ul ? 'ul' : 'ol';
          if (list !== kind) {
            close();
            out.push('<' + kind + '>');
            list = kind;
          }
          out.push('<li>' + inline((ul || ol)[1]) + '</li>');
          return;
        }
        close();
        if (h) out.push('<p class="cesAiH"><b>' + inline(h[1]) + '</b></p>');
        else if (line.trim() !== '') out.push('<p>' + inline(line) + '</p>');
      });
    close();
    return out.join('');
  };

  // Our confirmation window (no browser dialogs), one for the page and the floating panel
  function confirmBox(text, yesText, onYes) {
    let $m = $('.cesAiConfirm');
    if (!$m.length) {
      $m = $('<div class="cesAiConfirm" role="dialog" aria-modal="true" hidden><div class="cesAiConfirmBox"><h3></h3><p></p><div class="cesAiConfirmActs"><button type="button" class="ppsgenBtnSecondary cesAiConfirmNo"></button><button type="button" class="ppsgenBtnPrimary cesAiConfirmYes"></button></div></div></div>').appendTo('body');
    }
    const close = () => {
      $m.prop('hidden', true).off('.cesAiConfirm');
      $(document).off('keydown.cesAiConfirm');
    };
    $m.find('h3').text(T.del);
    $m.find('p').text(text);
    $m.find('.cesAiConfirmNo').text(T.cancel);
    $m.find('.cesAiConfirmYes').text(yesText).prop('disabled', false);
    $m.off('.cesAiConfirm');
    $m.on('click.cesAiConfirm', '.cesAiConfirmNo', close);
    $m.on('click.cesAiConfirm', (e) => {
      if (e.target === $m[0]) close();
    });
    $m.on('click.cesAiConfirm', '.cesAiConfirmYes', function () {
      $(this).prop('disabled', true);
      const r = onYes();
      if (r && r.always) r.always(close);
      else close();
    });
    $(document).on('keydown.cesAiConfirm', (e) => {
      if (e.key === 'Escape') {
        e.stopImmediatePropagation();
        close();
      }
    });
    $m.prop('hidden', false).find('.cesAiConfirmNo').trigger('focus');
  }

  function Chat($root) {
    const full = $root.data('mode') === 'full';
    let chatId = parseInt(window.localStorage.getItem(KEY) || '0', 10) || 0;
    let files = [];
    let busy = false;
    const st = L.status || { ok: false };
    // no AI provider yet (or WordPress older than 7.0): the start card shows the two ways, old chats still open
    const setup = !st.ok && (st.why === 'no_key' || st.why === 'wp');
    const oldWp = st.why === 'wp';
    const setupCard = () =>
      '<div class="cesAiSetup"><div class="cesAiSetupHead"><span class="cesAiBarLogo">' + wand + '</span><h3>' + esc(T.setupTitle) + '</h3></div>' +
      (oldWp
        ? // WordPress older than 7.0: MCP works now (the main way), the assistant here after a WordPress update
          '<div class="cesAiSetupWay cesAiSetupMain"><span class="cesAiSetupNum">1</span><div><p>' + esc(T.setupMcpNow) + '</p><a class="ppsgenBtnPrimary" href="' + esc(L.mcpUrl) + '">' + esc(T.setupMcpBtn) + '</a></div></div>' +
          '<div class="cesAiSetupWay"><span class="cesAiSetupNum">2</span><div><p>' + esc(T.setupWpOld) + '</p>' + (L.updateUrl ? '<a class="ppsgenBtnSecondary" href="' + esc(L.updateUrl) + '">' + esc(T.updateWp) + '</a>' : '') + '</div></div>'
        : '<div class="cesAiSetupWay cesAiSetupMain"><span class="cesAiSetupNum">1</span><div><p>' + esc(T.setupKey) + '</p><a class="ppsgenBtnPrimary" href="' + esc(L.keysUrl) + '">' + esc(T.setupKeyBtn) + '</a></div></div>' +
          '<div class="cesAiSetupWay"><span class="cesAiSetupNum">2</span><div><p>' + esc(T.setupMcp) + '</p><a class="ppsgenBtnSecondary" href="' + esc(L.mcpUrl) + '">' + esc(T.setupMcpBtn) + '</a></div></div>') +
      '</div>';

    $root.html(
      (full ? '<aside class="cesAiSide"><button type="button" class="ppsgenBtnPrimary cesAiNew">' + ico('plus-alt2') + esc(T.newChat) + '</button><div class="cesAiSideTitle">' + esc(T.history) + '</div><ul class="cesAiChats"></ul></aside>' : '') +
        '<section class="cesAiMain">' +
        '<header class="cesAiBar"><span class="cesAiBarLogo">' + wand + '</span><span class="cesAiBarName"><b class="cesAiBarTitle">' + esc(T.newChat) + '</b><button type="button" class="cesAiRen cesAiRenHead" title="' + esc(T.rename) + '" hidden>' + ico('edit') + '</button><button type="button" class="cesAiRen cesAiDelHead" title="' + esc(T.del) + '" hidden>' + ico('trash') + '</button></span><span class="cesAiGrow"></span>' +
        (full ? '' : '<button type="button" class="cesAiIconBtn cesAiHist" title="' + esc(T.history) + '">' + ico('backup') + '</button>') +
        '<button type="button" class="cesAiIconBtn cesAiNew" title="' + esc(T.newChat) + '">' + ico('plus-alt2') + '</button>' +
        (full ? '' : '<a class="cesAiIconBtn cesAiFull" href="' + esc(L.assistantUrl) + '" title="' + esc(T.fullPage) + '">' + ico('editor-expand') + '</a><button type="button" class="cesAiIconBtn cesAiClose" title="' + esc(T.close) + '">' + ico('no-alt') + '</button>') +
        '</header>' +
        (full ? '' : '<ul class="cesAiChats cesAiChatsDrop" hidden></ul>') +
        '<div class="cesAiMsgs" aria-live="polite"></div>' +
        '<div class="cesAiPend" hidden></div>' +
        (st.ok
          ? '<form class="cesAiCompose"><div class="cesAiFiles"></div><div class="cesAiInputRow"><button type="button" class="cesAiIconBtn cesAiAttach" title="' + esc(T.attach) + '">' + ico('paperclip') + '</button><textarea rows="1" placeholder="' + esc(T.placeholder) + '"></textarea><button type="submit" class="ppsgenBtnPrimary cesAiSend" title="' + esc(T.send) + '">' + ico('arrow-up-alt') + '<span>' + esc(T.send) + '</span></button></div><div class="cesAiTok"></div></form>'
          : setup
            ? '<div class="cesAiCompose cesAiComposeOff"><div class="cesAiInputRow"><span class="cesAiOffText">' + esc(oldWp ? T.setupWp : T.offHint) + '</span><a class="cesAiOffLink" href="' + esc(oldWp ? L.mcpUrl : L.keysUrl) + '">' + esc(oldWp ? T.setupMcpBtn : T.keys) + '</a></div></div>'
            : '<div class="cesAiNotice cesAiNoticeIn">' + ico('info-outline') + '<p>' + esc(st.text) + (st.url ? ' <a href="' + esc(st.url) + '">' + esc(T.keys) + '</a>' : '') + '</p></div>') +
        '</section>'
    );
    const $msgs = $root.find('.cesAiMsgs');
    const $pend = $root.find('.cesAiPend');
    const $ta = $root.find('textarea');
    const $files = $root.find('.cesAiFiles');
    const $tok = $root.find('.cesAiTok');

    const scrollDown = () => $msgs.scrollTop($msgs[0].scrollHeight);
    const grow = () => {
      if (!$ta.length) return;
      $ta[0].style.height = 'auto';
      $ta[0].style.height = Math.min($ta[0].scrollHeight, 200) + 'px';
    };

    // the open chat's name in the header (a new chat is "New chat" until its first message)
    let title = '';
    const head = () => {
      $root.find('.cesAiBarTitle').text(title || T.newChat);
      $root.find('.cesAiRenHead, .cesAiDelHead').prop('hidden', !chatId);
    };
    // rename in place: Enter or leaving the field saves, Esc cancels, empty brings back the automatic name
    const rename = ($text, id, current) => {
      if ($text.siblings('.cesAiRenInput').length) return;
      const $in = $('<input type="text" class="cesAiRenInput" maxlength="80">').attr('aria-label', T.chatName).val(current);
      let done = false;
      const finish = (save) => {
        if (done) return;
        done = true;
        const v = String($in.val() || '').trim();
        $in.remove();
        $text.prop('hidden', false);
        if (!save || v === current) return;
        post('chat_rename', { chat_id: id, title: v }).done((r) => {
          if (!r || !r.success) return;
          const t = r.data.title;
          if (id === chatId) {
            title = t;
            head();
          }
          $root.find('.cesAiChats li[data-id="' + id + '"] .cesAiOpen').text(t);
          // the other copy of the chat (page / floating panel) shows the new name next time it loads its list
        });
      };
      $text.prop('hidden', true).after($in);
      $in.trigger('focus').trigger('select');
      $in.on('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          finish(true);
        } else if (e.key === 'Escape') {
          e.preventDefault();
          e.stopPropagation();
          finish(false);
        }
      });
      $in.on('blur', () => finish(true));
    };

    const startScreen = () => {
      const cards = (L.scenarios || [])
        .map((s, i) => '<button type="button" class="cesAiCard2" data-i="' + i + '"' + (setup ? ' disabled' : '') + '><span class="cesAiCardIco">' + ico(s.icon) + '</span><b>' + esc(s.title) + '</b><span>' + esc(s.text) + '</span></button>')
        .join('');
      $msgs.html('<div class="cesAiStart">' + (setup ? setupCard() : '') + '<h3>' + esc(T.start) + '</h3><p>' + esc(T.startHint) + '</p><div class="cesAiCards' + (setup ? ' cesAiCardsOff' : '') + '">' + cards + '</div></div>');
      title = '';
      head();
      $pend.prop('hidden', true).empty();
      $tok.text('');
    };

    const item = (it) => {
      if (it.kind === 'user') {
        const f = (it.files || []).map((x) => '<span class="cesAiFileChip">' + ico('media-default') + esc(x.name) + '</span>').join('');
        return '<div class="cesAiMsg cesAiMsgUser"><div class="cesAiBubble">' + md(it.text) + (f ? '<div class="cesAiFileRow">' + f + '</div>' : '') + '</div></div>';
      }
      if (it.kind === 'assistant') return '<div class="cesAiMsg cesAiMsgBot"><div class="cesAiBubble">' + md(it.text) + '</div></div>';
      if (it.kind === 'tool') {
        return (
          '<div class="cesAiTool" data-ok="' + (it.ok ? 1 : 0) + '">' + ico(it.ok ? 'yes-alt' : 'warning') + '<span class="cesAiToolText"><b>' + esc(it.label) + '</b>' + (it.text ? ' — ' + esc(it.text) : '') + '</span>' +
          (it.url ? '<a href="' + esc(it.url) + '" class="cesAiToolLink">' + esc(T.openLink) + '</a>' : '') +
          (it.activity_id ? '<button type="button" class="cesAiToolUndo" data-id="' + parseInt(it.activity_id, 10) + '">' + esc(T.undo) + '</button>' : '') +
          '</div>'
        );
      }
      if (it.kind === 'preview') {
        return (
          '<div class="cesAiPrev" data-device="phone"><div class="cesAiPrevBar">' + ico('visibility') + '<b>' + esc(T.preview) + '</b><span class="cesAiPrevTabs"><button type="button" data-d="phone" class="on">' + esc(T.phone) + '</button><button type="button" data-d="desktop">' + esc(T.desktop) + '</button></span>' +
          '<a href="' + esc(it.url) + '" target="_blank" rel="noopener" class="cesAiPrevOpen">' + esc(T.openNew) + '</a></div><div class="cesAiPrevStage"><iframe loading="lazy" sandbox="allow-scripts" src="' + esc(it.frame) + '" title="' + esc(T.preview) + '"></iframe></div></div>'
        );
      }
      if (it.kind === 'error') return '<div class="cesAiTool cesAiToolErr" data-ok="0">' + ico('warning') + '<span class="cesAiToolText">' + esc(it.text) + '</span></div>';
      return '<div class="cesAiNoteLine">' + esc(it.text) + '</div>';
    };

    // a preview card: the page at 390 (phone) or 1280 (desktop) wide, scaled to the chat
    const fit = () => {
      $root.find('.cesAiPrev').each(function () {
        const $c = $(this);
        const phone = $c.attr('data-device') === 'phone';
        const w = phone ? 390 : 1280;
        const h = phone ? 760 : 800;
        const $st = $c.find('.cesAiPrevStage');
        const avail = Math.max(120, $st.width() || 300);
        const box = phone ? Math.min(avail, 300) : avail;
        const k = box / w;
        $c.find('iframe').css({ width: w + 'px', height: h + 'px', transform: 'scale(' + k + ')' });
        $st.css({ height: Math.round(h * k) + 'px' });
        $c.find('.cesAiPrevFrame, iframe').parent().css('--w', Math.round(w * k) + 'px');
      });
    };
    $root.on('click', '.cesAiPrevTabs button', function () {
      const $c = $(this).closest('.cesAiPrev');
      $c.attr('data-device', $(this).data('d'));
      $c.find('.cesAiPrevTabs button').removeClass('on');
      $(this).addClass('on');
      fit();
    });
    $(window).on('resize', fit);
    // load does not bubble: caught on the way down, it marks the frame as drawn
    $root[0].addEventListener(
      'load',
      (e) => {
        const st = e.target && e.target.tagName === 'IFRAME' ? e.target.closest('.cesAiPrevStage') : null;
        if (st) st.classList.add('is-loaded');
      },
      true
    );

    const render = (v) => {
      chatId = v.chat_id || 0;
      title = v.title || '';
      head();
      if (chatId) window.localStorage.setItem(KEY, String(chatId));
      if (!v.items || !v.items.length) {
        startScreen();
        return;
      }
      $msgs.html(v.items.map(item).join(''));
      if (v.pending) {
        $pend
          .html('<div class="cesAiPendHead">' + ico('shield') + '<b>' + esc(T.needsYes) + '</b></div><div class="cesAiPendPlan">' + md(v.pending.plan) + '</div><div class="cesAiPendActs"><button type="button" class="ppsgenBtnSecondary cesAiNo">' + esc(T.cancel) + '</button><button type="button" class="ppsgenBtnPrimary cesAiYes">' + esc(T.confirm) + '</button></div>')
          .prop('hidden', false);
      } else {
        $pend.prop('hidden', true).empty();
      }
      const n = (v.tokens && v.tokens.in + v.tokens.out) || 0;
      $tok.text((v.model ? v.model + ' · ' : '') + (n ? String(T.tokens || '%s').replace('%s', n.toLocaleString()) : ''));
      fit();
      scrollDown();
    };

    const working = (on) => {
      busy = on;
      $root.toggleClass('cesAiBusy', on);
      $root.find('.cesAiSend, .cesAiYes, .cesAiNo').prop('disabled', on);
      $msgs.find('.cesAiTyping').remove();
      if (on) {
        $msgs.find('.cesAiStart').remove();
        $msgs.append('<div class="cesAiMsg cesAiMsgBot cesAiTyping"><div class="cesAiBubble"><span class="cesAiDots"><i></i><i></i><i></i></span>' + esc(T.thinking) + '</div></div>');
        scrollDown();
      }
    };

    const fail = (r) => {
      working(false);
      const m = (r && r.data && r.data.message) || T.error;
      $msgs.append(item({ kind: 'error', text: m }));
      scrollDown();
    };

    const done = (r) => {
      working(false);
      if (r && r.success) {
        render(r.data);
        if (full) loadList();
      } else fail(r);
    };

    const load = (id) => {
      if (!id) {
        startScreen();
        return;
      }
      $msgs.html('<div class="cesAiMsg cesAiMsgBot cesAiTyping"><div class="cesAiBubble"><span class="cesAiDots"><i></i><i></i><i></i></span></div></div>');
      post('chat_get', { chat_id: id }).done((r) => {
        if (r && r.success) render(r.data);
        else {
          window.localStorage.removeItem(KEY);
          chatId = 0;
          startScreen();
        }
      });
    };

    const loadList = () => {
      const $list = $root.find('.cesAiChats');
      post('chat_list').done((r) => {
        const chats = (r && r.success && r.data.chats) || [];
        $list.html(
          chats.length
            ? chats.map((c) => '<li class="' + (parseInt(c.id, 10) === chatId ? 'on' : '') + '" data-id="' + parseInt(c.id, 10) + '"><button type="button" class="cesAiOpen" data-id="' + parseInt(c.id, 10) + '">' + esc(c.title || T.newChat) + '</button><button type="button" class="cesAiRen" data-id="' + parseInt(c.id, 10) + '" title="' + esc(T.rename) + '">' + ico('edit') + '</button><button type="button" class="cesAiDel" data-id="' + parseInt(c.id, 10) + '" title="' + esc(T.del) + '">' + ico('trash') + '</button></li>').join('')
            : '<li class="cesAiChatsEmpty">' + esc(T.noChats) + '</li>'
        );
      });
    };

    const send = () => {
      const text = ($ta.val() || '').trim();
      if (busy || (!text && !files.length)) return;
      const shown = { kind: 'user', text: text, files: files.map((f) => ({ name: f.name })) };
      $msgs.find('.cesAiStart').remove();
      $msgs.append(item(shown));
      $pend.prop('hidden', true).empty();
      const data = { chat_id: chatId, text: text, files: files.map((f) => f.id), context: document.title, module: L.module || '' };
      $ta.val('');
      files = [];
      $files.empty();
      grow();
      working(true);
      post('chat_send', data).done(done).fail(fail);
    };

    let frame = null;
    const attach = () => {
      if (!window.wp || !wp.media) return;
      if (!frame) {
        frame = wp.media({ title: T.attach, button: { text: T.pickFile }, multiple: true });
        frame.on('select', () => {
          frame
            .state()
            .get('selection')
            .each((a) => {
              const j = a.toJSON();
              if (!files.some((f) => f.id === j.id)) files.push({ id: j.id, name: j.filename || j.title });
            });
          $files.html(files.map((f) => '<span class="cesAiFileChip">' + ico('media-default') + esc(f.name) + '<button type="button" class="cesAiFileX" data-id="' + f.id + '">×</button></span>').join(''));
          $ta.trigger('focus');
        });
      }
      frame.open();
    };

    $root.on('submit', '.cesAiCompose', (e) => {
      e.preventDefault();
      send();
    });
    $ta.on('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        send();
      }
    });
    $ta.on('input', grow);
    $root.on('click', '.cesAiAttach', attach);
    $root.on('click', '.cesAiFileX', function () {
      const id = parseInt($(this).data('id'), 10);
      files = files.filter((f) => f.id !== id);
      $(this).closest('.cesAiFileChip').remove();
    });
    $root.on('click', '.cesAiCard2', function () {
      const s = (L.scenarios || [])[parseInt($(this).data('i'), 10)];
      if (!s || !$ta.length) return;
      $ta.val(s.prompt).trigger('focus');
      grow();
      if (s.attach) attach();
    });
    $root.on('click', '.cesAiYes, .cesAiNo', function () {
      if (busy) return;
      const decision = $(this).hasClass('cesAiYes') ? 'confirm' : 'cancel';
      $pend.prop('hidden', true);
      working(true);
      post('chat_decide', { chat_id: chatId, decision: decision }).done(done).fail(fail);
    });
    $root.on('click', '.cesAiToolUndo', function () {
      const $b = $(this).prop('disabled', true);
      post('undo', { id: $b.data('id') })
        .done((r) => {
          if (r && r.success) $b.replaceWith('<span class="cesAiToolUndone">' + esc(T.undone) + '</span>');
          else {
            $b.prop('disabled', false);
            window.alert((r && r.data && r.data.message) || T.error);
          }
        })
        .fail(() => $b.prop('disabled', false));
    });
    $root.on('click', '.cesAiNew', () => {
      chatId = 0;
      window.localStorage.removeItem(KEY);
      startScreen();
      $root.find('.cesAiChatsDrop').prop('hidden', true);
      $root.find('.cesAiChats li').removeClass('on');
      $ta.trigger('focus');
    });
    $root.on('click', '.cesAiOpen', function () {
      $root.find('.cesAiChatsDrop').prop('hidden', true);
      $root.find('.cesAiChats li').removeClass('on');
      $(this).closest('li').addClass('on');
      load(parseInt($(this).data('id'), 10));
    });
    $root.on('click', '.cesAiRen', function (e) {
      e.stopPropagation();
      if ($(this).hasClass('cesAiRenHead')) {
        rename($root.find('.cesAiBarTitle'), chatId, title);
        return;
      }
      const id = parseInt($(this).data('id'), 10);
      const $open = $(this).siblings('.cesAiOpen');
      rename($open, id, $open.text());
    });
    const remove = (id, name) =>
      confirmBox(String(T.delText || '%s').replace('%s', name || T.newChat), T.delChat, () =>
        post('chat_delete', { chat_id: id }).done(() => {
          // the open chat goes to the start screen; another one leaves the open chat as it is
          if (id === chatId) {
            chatId = 0;
            window.localStorage.removeItem(KEY);
            startScreen();
          }
          loadList();
        })
      );
    $root.on('click', '.cesAiDel', function (e) {
      e.stopPropagation();
      remove(parseInt($(this).data('id'), 10), $(this).siblings('.cesAiOpen').text());
    });
    $root.on('click', '.cesAiDelHead', () => remove(chatId, title));
    $root.on('click', '.cesAiHist', () => {
      const $d = $root.find('.cesAiChatsDrop');
      if ($d.prop('hidden')) loadList();
      $d.prop('hidden', !$d.prop('hidden'));
    });

    if (full) loadList();
    this.load = () => load(chatId);
    this.focus = () => $ta.trigger('focus');
    if (full) load(chatId);
  }

  // The full page
  $('.cesAiChatFull').each(function () {
    new Chat($(this));
  });

  // The floating button and panel
  const $float = $('.cesAiFloat');
  if ($float.length) {
    $float.html('<button type="button" class="cesAiFab" aria-expanded="false" title="' + esc(T.open) + '">' + wand + '<span>' + esc(T.title) + '</span></button><div class="cesAiPanel cesAiChat" data-mode="float" hidden></div>');
    const $panel = $float.find('.cesAiPanel');
    let chat = null;
    const toggle = (open) => {
      $panel.prop('hidden', !open);
      $float.toggleClass('cesAiFloatOpen', open).find('.cesAiFab').attr('aria-expanded', open ? 'true' : 'false');
      if (open) {
        if (!chat) {
          chat = new Chat($panel);
          chat.load();
        }
        chat.focus();
      }
    };
    $float.on('click', '.cesAiFab', () => toggle($panel.prop('hidden')));
    // "Ask AI what to improve" on a Stats tab: a new chat with the question written, the person sends it
    window.cesAiAsk = (text) => {
      toggle(true);
      $panel.find('.cesAiNew').first().trigger('click');
      $panel.find('textarea').val(text).trigger('input').trigger('focus');
    };
    $float.on('click', '.cesAiClose', () => toggle(false));
    $(document).on('keydown', (e) => {
      if (e.key === 'Escape' && !$panel.prop('hidden') && !$('.media-modal:visible').length && $('.cesAiConfirm:not([hidden])').length === 0) toggle(false);
    });
  }
});
