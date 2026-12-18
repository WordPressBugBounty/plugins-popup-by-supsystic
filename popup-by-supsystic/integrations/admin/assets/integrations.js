/* CES › Settings › Integrations: connect form (fields per service, test, save) and saved account actions */
(function () {
  'use strict';
  var cfg = window.ppsgenIntegrations;
  var root = document.querySelector('[data-ppsgen-intg]');
  if (!cfg || !root) {
    return;
  }
  var t = cfg.i18n || {};
  var providers = {};
  (cfg.providers || []).forEach(function (p) {
    providers[p.key] = p;
  });

  var form = root.querySelector('[data-ppsgen-intg-form]');
  var select = root.querySelector('[data-ppsgen-intg-provider]');
  var fieldsBox = root.querySelector('[data-ppsgen-intg-fields]');
  var desc = root.querySelector('[data-ppsgen-intg-desc]');
  var labelRow = root.querySelector('[data-ppsgen-intg-label-row]');
  var testBtn = root.querySelector('[data-ppsgen-intg-test]');
  var saveBtn = root.querySelector('[data-ppsgen-intg-save]');
  var status = root.querySelector('[data-ppsgen-intg-status]');
  var listsBox = root.querySelector('[data-ppsgen-intg-lists]');

  function fmt(text, value) {
    return String(text || '').replace('%s', value);
  }

  function setStatus(el, text, kind) {
    el.textContent = text || '';
    el.classList.remove('is-ok', 'is-error');
    if (kind) {
      el.classList.add(kind === 'ok' ? 'is-ok' : 'is-error');
    }
  }

  function post(action, data) {
    var body = new FormData();
    body.append('action', 'ppsgen_integrations_' + action);
    body.append('nonce', cfg.nonce);
    Object.keys(data || {}).forEach(function (k) {
      var v = data[k];
      if (v && typeof v === 'object') {
        Object.keys(v).forEach(function (inner) {
          body.append(k + '[' + inner + ']', v[inner]);
        });
      } else {
        body.append(k, v);
      }
    });
    return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (r) {
        return r.json().catch(function () {
          return { success: false, data: { message: t.failed } };
        });
      })
      .catch(function () {
        return { success: false, data: { message: t.failed } };
      });
  }

  function el(tag, attrs, text) {
    var node = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (attrs[k] !== null && attrs[k] !== undefined && attrs[k] !== false) {
        node.setAttribute(k, attrs[k] === true ? '' : attrs[k]);
      }
    });
    if (text !== undefined && text !== null) {
      node.textContent = text;
    }
    return node;
  }

  function renderFields(provider) {
    fieldsBox.textContent = '';
    var fields = (provider && provider.fields) || {};
    Object.keys(fields).forEach(function (key) {
      var f = fields[key];
      var id = 'ppsgen-intg-' + key;
      var row = el('label', { class: 'ppsgenIntgField', for: id });
      row.appendChild(el('span', { class: 'ppsgenIntgFieldLabel' }, f.label + (f.required ? ' *' : '')));
      var input;
      if (f.type === 'select') {
        input = el('select', { id: id, name: 'creds[' + key + ']' });
        Object.keys(f.options || {}).forEach(function (val) {
          var opt = el('option', { value: val }, f.options[val]);
          if (String(f.default || '') === val) {
            opt.selected = true;
          }
          input.appendChild(opt);
        });
      } else {
        input = el('input', {
          id: id,
          name: 'creds[' + key + ']',
          type: f.type === 'password' ? 'password' : f.type === 'url' ? 'url' : f.type === 'number' ? 'number' : 'text',
          placeholder: f.placeholder || '',
          autocomplete: f.type === 'password' ? 'new-password' : 'off',
          spellcheck: 'false',
        });
        if (f.default) {
          input.value = f.default;
        }
      }
      input.setAttribute('data-key', key);
      if (f.required) {
        input.setAttribute('data-required', '1');
      }
      row.appendChild(input);
      if (f.help) {
        row.appendChild(el('span', { class: 'ppsgenIntgHelp' }, f.help));
      }
      fieldsBox.appendChild(row);
    });
  }

  function current() {
    return providers[select.value] || null;
  }

  function collect() {
    var creds = {};
    var missing = [];
    fieldsBox.querySelectorAll('[data-key]').forEach(function (input) {
      var key = input.getAttribute('data-key');
      creds[key] = input.value.trim();
      if (input.getAttribute('data-required') && !creds[key]) {
        var p = current();
        missing.push(p && p.fields[key] ? p.fields[key].label : key);
      }
    });
    return { creds: creds, missing: missing };
  }

  function renderLists(box, data) {
    box.textContent = '';
    var any = false;
    [['lists', t.lists], ['tags', t.tags]].forEach(function (pair) {
      var items = data[pair[0]] || [];
      if (!items.length) {
        return;
      }
      any = true;
      box.appendChild(el('h4', null, pair[1] + ' (' + items.length + ')'));
      var ul = el('ul');
      items.slice(0, 200).forEach(function (item) {
        var li = el('li');
        li.appendChild(el('code', null, item.id));
        li.appendChild(document.createTextNode(' — ' + item.name));
        ul.appendChild(li);
      });
      box.appendChild(ul);
    });
    if (!any) {
      box.appendChild(el('p', { class: 'ppsgenMuted' }, data.error || t.noLists));
    }
    box.hidden = false;
  }

  select.addEventListener('change', function () {
    var p = current();
    renderFields(p);
    desc.textContent = p ? p.unavailable || p.description || '' : '';
    labelRow.hidden = !p;
    testBtn.disabled = saveBtn.disabled = !p;
    listsBox.hidden = true;
    setStatus(status, '');
  });

  function run(action) {
    var p = current();
    if (!p) {
      setStatus(status, t.pickService, 'error');
      return;
    }
    var data = collect();
    if (data.missing.length) {
      setStatus(status, fmt(t.required, data.missing.join(', ')), 'error');
      return;
    }
    testBtn.disabled = saveBtn.disabled = true;
    setStatus(status, action === 'save' ? t.saving : t.testing);
    var payload = { provider: p.key, creds: data.creds };
    if (action === 'save') {
      payload.label = form.querySelector('[name="label"]').value.trim();
    }
    post(action, payload).then(function (res) {
      testBtn.disabled = saveBtn.disabled = false;
      var d = res.data || {};
      if (!res.success) {
        setStatus(status, d.message || t.failed, 'error');
        return;
      }
      if (action === 'save') {
        setStatus(status, t.saved, 'ok');
        window.location.reload();
        return;
      }
      var text = d.account ? fmt(t.connectedTo, d.account) : t.connected;
      setStatus(status, d.note ? text + ' — ' + d.note : text, 'ok');
      if ((d.lists && d.lists.length) || (d.tags && d.tags.length) || (p.supports && p.supports.lists)) {
        renderLists(listsBox, d);
      }
    });
  }

  testBtn.addEventListener('click', function () {
    run('test');
  });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    run('save');
  });

  // Moved popups: the account each one sends with
  root.addEventListener('change', function (e) {
    var sel = e.target.closest('[data-ppsgen-intg-link]');
    if (!sel) {
      return;
    }
    var popupId = sel.getAttribute('data-ppsgen-intg-link');
    var note = root.querySelector('[data-ppsgen-intg-link-status="' + popupId + '"]');
    sel.disabled = true;
    post('link', { popup_id: popupId, account_id: sel.value }).then(function (res) {
      sel.disabled = false;
      if (note) {
        setStatus(note, res.success ? t.linkSaved : (res.data && res.data.message) || t.failed, res.success ? 'ok' : 'error');
      }
    });
  });

  root.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-ppsgen-intg-action]');
    if (!btn) {
      return;
    }
    var id = btn.getAttribute('data-id');
    var action = btn.getAttribute('data-ppsgen-intg-action');
    var resultRow = root.querySelector('[data-ppsgen-intg-result="' + id + '"]');
    var cell = resultRow ? resultRow.querySelector('td') : null;
    if (action === 'delete' && !window.confirm(t.deleteConfirm)) {
      return;
    }
    btn.disabled = true;
    if (cell) {
      resultRow.hidden = false;
      cell.textContent = t.loading;
    }
    post(action, { account_id: id }).then(function (res) {
      btn.disabled = false;
      var d = res.data || {};
      if (!cell) {
        return;
      }
      if (!res.success) {
        cell.textContent = '';
        cell.appendChild(el('span', { class: 'is-error' }, d.message || t.failed));
        return;
      }
      if (action === 'delete') {
        window.location.reload();
        return;
      }
      if (action === 'lists') {
        var box = el('div', { class: 'ppsgenIntgLists' });
        cell.textContent = '';
        cell.appendChild(box);
        renderLists(box, d);
        return;
      }
      cell.textContent = '';
      cell.appendChild(el('span', { class: 'is-ok' }, d.account ? fmt(t.connectedTo, d.account) : t.connected));
    });
  });
})();
