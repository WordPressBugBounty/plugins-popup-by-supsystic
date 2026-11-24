/**
 * Classic editor (TinyMCE) buttons "Insert a CES Form" / "Insert a CES Popup": a small dialog with the list of forms or
 * popups (search when there are many), Insert puts the CES shortcode at the cursor. Data: editor setting "ppsgen_ces"
 * (core/ClassicEditorButtons.php). Same look as the other Supsystic buttons: dashicons, Supsystic cyan on hover.
 */
(function () {
  'use strict';
  if (!window.tinymce || !window.tinymce.PluginManager) {
    return;
  }

  var STYLE_ID = 'ppsgen-mce-style';
  function addStyle() {
    if (document.getElementById(STYLE_ID)) {
      return;
    }
    var css =
      '.mce-toolbar .mce-btn.mce-supsystic-btn:hover i.mce-ico,.mce-toolbar .mce-btn.mce-supsystic-btn:focus i.mce-ico{color:#4ae8ea}' +
      '.mce-toolbar .mce-btn.mce-supsystic-btn i.mce-ico{transition:color .2s ease}' +
      '.ppsgen-mce-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:160000}' +
      '.ppsgen-mce-modal{position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);width:440px;max-width:calc(100vw - 32px);background:#fff;' +
      'box-shadow:0 5px 15px rgba(0,0,0,.3);z-index:160001;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif;font-size:13px;color:#1d2327;border-radius:4px;overflow:hidden}' +
      '.ppsgen-mce-head{display:flex;align-items:center;justify-content:space-between;padding:0 0 0 16px;border-bottom:1px solid #dcdcde;height:50px}' +
      '.ppsgen-mce-head h2{margin:0;font-size:16px;font-weight:600;line-height:1.3;display:flex;align-items:center;gap:8px}' +
      '.ppsgen-mce-head h2 .dashicons{color:#4ae8ea}' +
      '.ppsgen-mce-x{width:50px;height:50px;border:0;background:none;cursor:pointer;color:#646970;font-size:20px;line-height:50px}' +
      '.ppsgen-mce-x:hover,.ppsgen-mce-x:focus{color:#135e96}' +
      '.ppsgen-mce-body{padding:16px}' +
      '.ppsgen-mce-body label{display:block;font-weight:600;margin:0 0 6px}' +
      '.ppsgen-mce-body select,.ppsgen-mce-body input[type=search]{width:100%;max-width:none;box-sizing:border-box;min-height:32px}' +
      '.ppsgen-mce-body input[type=search]{margin:0 0 8px}' +
      '.ppsgen-mce-row{margin:0 0 14px}' +
      '.ppsgen-mce-radio{display:flex;flex-direction:column;gap:6px}.ppsgen-mce-radio label{font-weight:400;display:flex;align-items:center;gap:6px;margin:0}' +
      '.ppsgen-mce-empty{margin:0 0 10px;color:#646970}' +
      '.ppsgen-mce-foot{display:flex;justify-content:flex-end;gap:8px;padding:12px 16px;border-top:1px solid #dcdcde;background:#f6f7f7}' +
      // Own look for the fields and buttons: page builders (Elementor) restyle inputs and buttons in their editor
      '.ppsgen-mce-modal select,.ppsgen-mce-modal input[type=search]{background:#fff!important;color:#1d2327!important;border:1px solid #8c8f94!important;border-radius:4px!important;padding:0 8px!important;height:32px!important;font-size:13px!important;box-shadow:none!important}' +
      '.ppsgen-mce-modal select:focus,.ppsgen-mce-modal input[type=search]:focus{border-color:#2271b1!important;box-shadow:0 0 0 1px #2271b1!important;outline:0!important}' +
      '.ppsgen-mce-modal input[type=radio]{accent-color:#2271b1}.ppsgen-mce-modal a{color:#2271b1}' +
      '.ppsgen-mce-modal .button{display:inline-flex;align-items:center;min-height:32px;padding:0 12px!important;font-size:13px!important;line-height:2.3!important;border-radius:3px!important;cursor:pointer;background:#f6f7f7!important;color:#2271b1!important;border:1px solid #2271b1!important;box-shadow:none!important;text-transform:none!important}' +
      '.ppsgen-mce-modal .button-primary{background:#2271b1!important;color:#fff!important}.ppsgen-mce-modal .button:hover{background:#f0f0f1!important;color:#135e96!important}.ppsgen-mce-modal .button-primary:hover{background:#135e96!important;color:#fff!important}';
    var s = document.createElement('style');
    s.id = STYLE_ID;
    s.appendChild(document.createTextNode(css));
    document.head.appendChild(s);
  }

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function readData(editor) {
    var raw = editor.getParam('ppsgen_ces');
    if (typeof raw === 'string') {
      try {
        return JSON.parse(raw);
      } catch (e) {
        return null;
      }
    }
    return raw || null;
  }

  function openDialog(editor, data, type) {
    var d = data[type];
    var t = data.i18n;
    var items = d.items || [];
    var bookmark = editor.selection ? editor.selection.getBookmark(2, true) : null;
    var options = items
      .map(function (o) {
        return '<option value="' + o.id + '">' + esc(o.name + ' (#' + o.id + ')' + (type !== 'form' && !o.on ? ' — ' + t.off : '')) + '</option>';
      })
      .join('');
    var icon = type === 'form' ? 'dashicons-feedback' : 'dashicons-welcome-view-site';
    var body = items.length
      ? (items.length > 15 ? '<input type="search" class="ppsgen-mce-search" placeholder="' + esc(t.search) + '" aria-label="' + esc(t.search) + '">' : '') +
        '<div class="ppsgen-mce-row"><label for="ppsgen-mce-select">' + esc(d.label) + '</label><select id="ppsgen-mce-select">' + options + '</select></div>' +
        (type === 'popup' || type === 'classic'
          ? '<div class="ppsgen-mce-row"><label>' + esc(d.show) + '</label><div class="ppsgen-mce-radio">' +
            '<label><input type="radio" name="ppsgen-mce-display" value="popup" checked> ' + esc(d.trigger) + '</label>' +
            '<label><input type="radio" name="ppsgen-mce-display" value="embed"' + (type === 'classic' && !d.embedAvailable ? ' disabled' : '') + '> ' + esc(d.embed) + '</label></div></div>'
          : '')
      : '<p class="ppsgen-mce-empty">' + esc(d.empty) + '</p>';
    if (d.create) {
      body += '<a href="' + esc(d.createUrl) + '" target="_blank" rel="noopener">' + esc(d.create) + '</a>';
    }
    var wrap = document.createElement('div');
    wrap.innerHTML =
      '<div class="ppsgen-mce-backdrop"></div>' +
      '<div class="ppsgen-mce-modal" role="dialog" aria-modal="true" aria-labelledby="ppsgen-mce-title">' +
      '<div class="ppsgen-mce-head"><h2 id="ppsgen-mce-title"><span class="dashicons ' + icon + '" aria-hidden="true"></span>' + esc(d.title) + '</h2>' +
      '<button type="button" class="ppsgen-mce-x" aria-label="' + esc(t.close) + '"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></div>' +
      '<div class="ppsgen-mce-body">' + body + '</div>' +
      '<div class="ppsgen-mce-foot"><button type="button" class="button ppsgen-mce-cancel">' + esc(t.cancel) + '</button>' +
      (items.length ? '<button type="button" class="button button-primary ppsgen-mce-insert">' + esc(t.insert) + '</button>' : '') +
      '</div></div>';
    document.body.appendChild(wrap);
    var select = wrap.querySelector('#ppsgen-mce-select');
    var search = wrap.querySelector('.ppsgen-mce-search');

    function close() {
      document.removeEventListener('keydown', onKey, true);
      if (wrap.parentNode) {
        wrap.parentNode.removeChild(wrap);
      }
      editor.focus();
    }
    function insert() {
      if (!select || !select.value) {
        return;
      }
      var code;
      var chosen = wrap.querySelector('input[name="ppsgen-mce-display"]:checked');
      if (type === 'classic') {
        // Classic PopUp: by its rules on this page (Free), or embedded (PRO)
        var picked = items.filter(function (o) { return String(o.id) === select.value; })[0];
        code = chosen && chosen.value === 'embed' && picked && picked.embed ? '[supsystic-popup-content id="' + select.value + '"]' : '[supsystic-show-popup id="' + select.value + '" load="1"]';
      } else if (type === 'popup') {
        var display = chosen;
        // By the popup's own rules: the plain shortcode, or the embed code its settings give for the trigger
        // "Build-in page"; embedded: the popup's embed + forceshow parameters
        var item = items.filter(function (o) { return String(o.id) === select.value; })[0];
        code = '[supsystic-ces-popup id="' + select.value + '"' + (display && display.value === 'embed' ? ' embed="1" forceshow="1"' : item && item.buildIn ? ' embed="1"' : '') + ']';
      } else {
        code = '[supsystic-ces-form id="' + select.value + '"]';
      }
      close();
      if (bookmark) {
        editor.selection.moveToBookmark(bookmark);
      }
      editor.insertContent(code);
    }
    function onKey(e) {
      if (e.key === 'Escape') {
        e.preventDefault();
        e.stopPropagation();
        close();
      } else if (e.key === 'Enter' && e.target && e.target.tagName !== 'A' && !/button/i.test(e.target.tagName)) {
        e.preventDefault();
        insert();
      }
    }
    document.addEventListener('keydown', onKey, true);
    wrap.querySelector('.ppsgen-mce-backdrop').addEventListener('click', close);
    wrap.querySelector('.ppsgen-mce-x').addEventListener('click', close);
    wrap.querySelector('.ppsgen-mce-cancel').addEventListener('click', close);
    var ins = wrap.querySelector('.ppsgen-mce-insert');
    if (ins) {
      ins.addEventListener('click', insert);
    }
    // Classic PopUp: "embedded" only for the popups that can be embedded (PRO, trigger "Build-in page")
    var embedRadio = wrap.querySelector('input[name="ppsgen-mce-display"][value="embed"]');
    function syncEmbed() {
      if (type !== 'classic' || !embedRadio || !select) {
        return;
      }
      var picked = items.filter(function (o) { return String(o.id) === select.value; })[0];
      embedRadio.disabled = !(picked && picked.embed);
      if (embedRadio.disabled && embedRadio.checked) {
        wrap.querySelector('input[name="ppsgen-mce-display"][value="popup"]').checked = true;
      }
    }
    if (select) {
      select.addEventListener('change', syncEmbed);
      syncEmbed();
    }
    if (search) {
      search.addEventListener('input', function () {
        var q = search.value.toLowerCase();
        var first = null;
        Array.prototype.forEach.call(select.options, function (o) {
          var show = o.text.toLowerCase().indexOf(q) !== -1;
          o.hidden = !show;
          if (show && !first) {
            first = o;
          }
        });
        if (first && select.selectedOptions[0] && select.selectedOptions[0].hidden) {
          select.value = first.value;
        }
      });
    }
    (search || select || wrap.querySelector('.ppsgen-mce-cancel')).focus();
  }

  window.tinymce.PluginManager.add('supsysticCes', function (editor) {
    var data = readData(editor);
    if (!data || !data.form || !data.popup) {
      return;
    }
    addStyle();
    [
      ['supsysticCesForm', 'form', 'dashicons-feedback'],
      ['supsysticCesPopup', 'popup', 'dashicons-welcome-view-site'],
    ]
      .concat(data.classic ? [['supsysticClassicPopup', 'classic', 'dashicons-welcome-view-site']] : [])
      .forEach(function (b) {
      editor.addCommand(b[0], function () {
        openDialog(editor, data, b[1]);
      });
      editor.addButton(b[0], {
        tooltip: data[b[1]].title,
        icon: 'dashicon ' + b[2],
        classes: 'supsystic-btn',
        cmd: b[0],
      });
    });
  });
})();
