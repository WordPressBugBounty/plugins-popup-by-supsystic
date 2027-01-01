(function (window, document) {
  'use strict';

  // The Google fonts of popups and forms load without holding up the page: media="print" until loaded (PHP,
  // Component::fontsTag()). Where the site allows no inline handlers (a strict CSP) their onload does not run
  window.addEventListener('load', function () {
    var links = document.querySelectorAll('link[data-ppsgen-fonts][media="print"]');
    for (var i = 0; i < links.length; i++) {
      links[i].media = 'all';
    }
  });

  function getCookie(name) {
    var match = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[.$?*|{}()[\]\\/+^]/g, '\\$&') + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : '';
  }

  window.ppsgenGetEcaAttributionToken = function () {
    try {
      return window.localStorage.getItem('ppsgen_eca_attribution') || getCookie('ppsgen_eca_attribution') || '';
    } catch (e) {
      return getCookie('ppsgen_eca_attribution') || '';
    }
  };

  // "Who sees it": the signed visitor token lives in a cookie (read by the server) and in localStorage,
  // so a returning contact is still recognised after the cookie was cleared or expired
  (function syncVisitorToken() {
    var name = 'ppsgen_visitor';
    try {
      var fromCookie = getCookie(name);
      var stored = window.localStorage.getItem(name) || '';
      if (fromCookie && fromCookie !== stored) {
        window.localStorage.setItem(name, fromCookie);
      } else if (!fromCookie && stored) {
        var path = (window.ppsgenFrontendAjax && window.ppsgenFrontendAjax.cookiePath) || '/';
        document.cookie = name + '=' + encodeURIComponent(stored) + '; path=' + path + '; max-age=' + 365 * 86400 + '; SameSite=Lax' + (window.location.protocol === 'https:' ? '; Secure' : '');
      }
    } catch (e) {}
  })();

  window.ppsgenAttachEcaAttributionToForm = function (form) {
    var token = window.ppsgenGetEcaAttributionToken();
    if (!token || !form) {
      return false;
    }
    var field = form.querySelector('input[name="ppsgen_eca_attribution"]');
    if (!field) {
      field = document.createElement('input');
      field.type = 'hidden';
      field.name = 'ppsgen_eca_attribution';
      form.appendChild(field);
    }
    field.value = token;
    return true;
  };
})(window, document);

/*
 * CES 2.3.0 smart tags in popups and forms: {{contact.first_name|there}}, {{utm.source}}, {{visitor.country}},
 * {{cart.total}}, {{cart.left_for_free_shipping|You've got free shipping!}}, {{product.name}}… (fallback after "|").
 * The values come from one request (modules/popup/smart.php), again when the WooCommerce cart changes. A line with
 * {{cart.left_for_free_shipping}} shows its fallback (default "You've got free shipping!") once free shipping is reached.
 */
(function (window, document) {
  'use strict';
  var RE = /\{\{\s*(contact|utm|visitor|cart|product)\.([a-z_]+)(?:\|([^}]*))?\s*\}\}/g;
  var ROOTS = '.ppsgenPopup, .ppsgen-form, .ppsgenFormWrapper, form[data-form-id]';
  var data = {};
  var asked = {};
  var UTM = ['source', 'medium', 'campaign', 'term', 'content'];

  function utm() {
    var out = {};
    try {
      var q = new URLSearchParams(window.location.search);
      UTM.forEach(function (k) {
        var v = q.get('utm_' + k);
        if (v) window.sessionStorage.setItem('ppsgen_utm_' + k, v.slice(0, 120));
        out[k] = window.sessionStorage.getItem('ppsgen_utm_' + k) || '';
      });
    } catch (e) {}
    return out;
  }

  // every {{…}} in the text of popups and forms becomes <span class="ces-smart" data-tag data-fb>
  function wrap() {
    var found = {};
    var roots = document.querySelectorAll(ROOTS);
    for (var r = 0; r < roots.length; r++) {
      var walker = document.createTreeWalker(roots[r], NodeFilter.SHOW_TEXT, null);
      var nodes = [];
      while (walker.nextNode()) {
        var n = walker.currentNode;
        if (n.nodeValue.indexOf('{{') !== -1 && n.parentNode && !/^(SCRIPT|STYLE|TEXTAREA)$/.test(n.parentNode.nodeName)) nodes.push(n);
      }
      nodes.forEach(function (node) {
        var text = node.nodeValue;
        RE.lastIndex = 0;
        if (!RE.test(text)) return;
        RE.lastIndex = 0;
        var frag = document.createDocumentFragment();
        var last = 0;
        var m;
        while ((m = RE.exec(text))) {
          if (m.index > last) frag.appendChild(document.createTextNode(text.slice(last, m.index)));
          var s = document.createElement('span');
          s.className = 'ces-smart';
          s.setAttribute('data-tag', m[1] + '.' + m[2]);
          s.setAttribute('data-fb', (m[3] || '').trim());
          s.textContent = (m[3] || '').trim();
          frag.appendChild(s);
          found[m[1]] = true;
          last = m.index + m[0].length;
        }
        if (last < text.length) frag.appendChild(document.createTextNode(text.slice(last)));
        node.parentNode.replaceChild(frag, node);
      });
    }
    return found;
  }

  function render() {
    var spans = document.querySelectorAll('.ces-smart');
    for (var i = 0; i < spans.length; i++) {
      var s = spans[i];
      var parts = s.getAttribute('data-tag').split('.');
      var fb = s.getAttribute('data-fb') || '';
      var group = data[parts[0]] || {};
      var v = group[parts[1]];
      if (s.getAttribute('data-tag') === 'cart.left_for_free_shipping') {
        // reached: the whole line says so (the fallback, or the default)
        var line = s.closest('p, li, h1, h2, h3, h4, h5, h6, div') || s.parentNode;
        if (group.free_shipping_reached) {
          if (!line.hasAttribute('data-ces-fs')) {
            line.setAttribute('data-ces-fs', '1');
            line.__cesFs = Array.prototype.slice.call(line.childNodes);
            var done = document.createElement('span');
            done.className = 'ces-smart-done';
            done.textContent = fb || (window.ppsgenFrontendAjax && window.ppsgenFrontendAjax.fsReached) || "You've got free shipping!";
            while (line.firstChild) line.removeChild(line.firstChild);
            line.appendChild(done);
          }
          continue;
        }
        if (line.hasAttribute && line.hasAttribute('data-ces-fs') && line.__cesFs) {
          while (line.firstChild) line.removeChild(line.firstChild);
          line.__cesFs.forEach(function (c) {
            line.appendChild(c);
          });
          line.removeAttribute('data-ces-fs');
        }
        s.textContent = v ? v : group.free_shipping_min ? group.free_shipping_min : '';
        continue;
      }
      s.textContent = v ? v : fb;
    }
  }

  function productId() {
    var m = document.body && document.body.className.match(/(?:^|\s)postid-(\d+)(?:\s|$)/);
    return m && /(?:^|\s)single-product(?:\s|$)/.test(document.body.className) ? m[1] : '';
  }

  function load(groups) {
    var want = groups.filter(function (g) {
      return g !== 'utm';
    });
    if (!want.length) return render();
    var url = window.ppsgenFrontendAjax && window.ppsgenFrontendAjax.url;
    if (!url || !window.fetch) return render();
    var body = new FormData();
    body.append('action', 'ppsgen_smart');
    want.forEach(function (g) {
      body.append('want[]', g);
    });
    body.append('product', productId());
    window
      .fetch(url, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) {
        return r.json();
      })
      .then(function (res) {
        if (res && res.success && res.data) {
          Object.keys(res.data).forEach(function (k) {
            data[k] = res.data[k];
          });
        }
        render();
      })
      .catch(render);
  }

  function start() {
    var found = wrap();
    data.utm = utm();
    Object.keys(found).forEach(function (k) {
      asked[k] = true;
    });
    var groups = Object.keys(found);
    if (groups.length) load(groups);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
  // a popup added later (AJAX) has its tags read again
  document.addEventListener('ppsgenSmartRefresh', start);
  // the cart changed: new cart values (classic shop events and block checkout events)
  function cartChanged() {
    if (asked.cart) setTimeout(load.bind(null, ['cart']), 300);
  }
  if (window.jQuery) {
    window.jQuery(document.body).on('added_to_cart removed_from_cart updated_cart_totals wc_fragments_refreshed updated_wc_div', cartChanged);
  }
  document.body && document.body.addEventListener('wc-blocks_added_to_cart', cartChanged);
  document.addEventListener('wc-blocks_added_to_cart', cartChanged);
  document.addEventListener('wc-blocks_removed_from_cart', cartChanged);
})(window, document);

// Popup and form statistics (CES 2.3.2), used by the popup and the form scripts
window.ppsgenStats = {
  // Where this visit came from: "utm:source / campaign" of the address it began with, or the site that led here; '' =
  // directly. Kept for the visit, as the next pages are opened from this site
  source: function () {
    var found = '';
    try {
      var q = new URLSearchParams(window.location.search);
      var name = q.get('utm_source');
      if (name) {
        found = 'utm:' + name + (q.get('utm_campaign') ? ' / ' + q.get('utm_campaign') : '');
      } else if (document.referrer) {
        var host = new URL(document.referrer).hostname;
        if (host !== window.location.hostname) found = host;
      }
      if (found) sessionStorage.setItem('ppsgen_src', found);
      else found = sessionStorage.getItem('ppsgen_src') || '';
    } catch (e) {}
    return found.slice(0, 120);
  },
  // When this browser last saw ('v') or acted in ('a') a popup or form (its id, a form's with "f"), in ms; 0 = never.
  // before = an older key with such a time (versions before 2.3.2)
  last: function (key, what, before) {
    try {
      var kept = JSON.parse(localStorage.getItem('ppsgen_last_' + key)) || {};
      return parseInt(kept[what] || (before && localStorage.getItem(before)), 10) || 0;
    } catch (e) {
      return 0;
    }
  },
  mark: function (key, what) {
    try {
      var kept = JSON.parse(localStorage.getItem('ppsgen_last_' + key)) || {};
      kept[what] = Date.now();
      localStorage.setItem('ppsgen_last_' + key, JSON.stringify(kept));
    } catch (e) {}
  },
  // Seconds since then, '' = never
  ago: function (time) {
    return time ? Math.max(0, Math.round((Date.now() - time) / 1000)) : '';
  },
  // B247: the nonces of a page kept by a page cache (or a tab left open) run out after 12 to 24 hours: forms could not be
  // sent and nothing was counted. Past 10 hours the page takes fresh ones, once, before anything is sent. Returns null when
  // the page is fresh, else a Promise. force = after the server refused one
  fresh: function (force) {
    var stats = window.ppsgenStats;
    var cfg = window.ppsgenFrontendAjax || {};
    var life = 10 * 36e5;
    if (stats.made === undefined) stats.made = (parseInt(cfg.made, 10) || 0) * 1000;
    if (!force && (!stats.made || Date.now() - stats.made < life)) return null;
    if (stats.asking) return stats.asking;
    var own = { forms: {}, popups: {} };
    document.querySelectorAll('form.ppsgenForm[data-form-var]').forEach(function (form) {
      var o = window[form.getAttribute('data-form-var')];
      if (o && o.form_id) own.forms[o.form_id] = o;
    });
    document.querySelectorAll('.ppsgenPopup[data-popup-id]').forEach(function (popup) {
      var o = window['ppsgenFrontendPopup' + popup.getAttribute('data-popup-id')];
      if (o && o.popup_id) own.popups[o.popup_id] = o;
    });
    var ids = { forms: Object.keys(own.forms), popups: Object.keys(own.popups) };
    if (!ids.forms.length && !ids.popups.length) return null;
    stats.asking = new Promise(function (resolve) {
      // without an answer: what is there is used, asked again in a minute
      var made = Date.now() - life + 6e4;
      jQuery
        .ajax({ url: cfg.url, method: 'POST', timeout: 8000, data: { plugin: cfg.prefix, mod: 'form', action: 'frontendNonces', forms: ids.forms, popups: ids.popups } })
        .done(function (r) {
          if (!r || !r.success) return;
          made = Date.now();
          ['forms', 'popups'].forEach(function (kind) {
            Object.keys(r.data[kind] || {}).forEach(function (id) {
              if (own[kind][id]) own[kind][id].nonce_code = r.data[kind][id];
            });
          });
        })
        .always(function () {
          stats.made = made;
          stats.asking = null;
          resolve();
        });
    });
    return stats.asking;
  },
  send: function (data) {
    var wait = window.ppsgenStats.fresh();
    if (!wait) {
      window.ppsgenStats.deliver(data);
      return;
    }
    wait.then(function () {
      var own = window[data.form_id ? 'ppsgenFrontendForm' + data.form_id : 'ppsgenFrontendPopup' + data.popup_id];
      if (own && own.nonce_code) data.nonce_code = own.nonce_code;
      window.ppsgenStats.deliver(data);
    });
  },
  // A request the browser delivers also when the page is being left (a click on a link)
  deliver: function (data) {
    var cfg = window.ppsgenFrontendAjax;
    if (!cfg) return;
    data.ppsgen_page = window.location.href;
    data.ppsgen_src = window.ppsgenStats.source();
    var body = new FormData();
    var add = function (key, value) {
      if (value && typeof value === 'object') {
        Object.keys(value).forEach(function (k) {
          add(key + '[' + k + ']', value[k]);
        });
      } else {
        body.append(key, value === null || value === undefined ? '' : value);
      }
    };
    add('plugin', cfg.prefix);
    Object.keys(data).forEach(function (k) {
      add(k, data[k]);
    });
    try {
      if (navigator.sendBeacon && navigator.sendBeacon(cfg.url, body)) return;
    } catch (e) {}
    if (window.fetch) {
      window.fetch(cfg.url, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true }).catch(function () {});
    }
  },
  // The form whose field the visitor touched (a tap or click on it, typing, a choice, sending), or null. A script that
  // fills a field, the form's buttons and links are not a touch
  fieldOf: function (e) {
    var t = e.target;
    if (!e.isTrusted || !t || !t.closest) return null;
    if (e.type === 'submit') return t.closest('form.ppsgenForm');
    var field = t.closest('input, select, textarea, label, .ppsgenselect-container, [contenteditable="true"]');
    if (!field || (field.tagName === 'INPUT' && /^(hidden|submit|button|image|reset)$/.test(field.type))) return null;
    return field.closest('form.ppsgenForm');
  },
};
jQuery(function () {
  window.ppsgenStats.fresh();
});
