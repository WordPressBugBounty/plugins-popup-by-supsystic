(function (window, document) {
  'use strict';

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
