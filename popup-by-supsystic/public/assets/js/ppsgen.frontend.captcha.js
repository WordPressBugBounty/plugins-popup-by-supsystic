/*
 * CES form bot protection on the site (core/Captcha.php checks the answer).
 * Every form gets its own widget, drawn explicitly when the form is on screen (a popup opened later included; a form
 * drawn again gets a new widget). The provider's script loads once per page. After every failed send the widget is
 * reset (tokens work once), any number of times. A script that does not load (blocker, network) does not break the
 * form: a clear message, no errors thrown into other scripts.
 * API for ppsgen.frontend.forms.js: ppsgenCaptcha.has(form), .ensure(form) → Promise, .reset(form).
 */
(function () {
  'use strict';
  var C = window.ppsgenCaptchaCfg || {};
  var M = C.msg || {};
  var TYPE = C.type || '';
  var SITE = C.site || '';
  var msg = function (k, d) {
    return M[k] || d;
  };
  var PROV = {
    google_recaptcha_v2: { api: 'grecaptcha', url: 'https://www.google.com/recaptcha/api.js?onload={cb}&render=explicit', field: 'g-recaptcha-response' },
    google_recaptcha_v2_hidden: { api: 'grecaptcha', url: 'https://www.google.com/recaptcha/api.js?onload={cb}&render=explicit', field: 'g-recaptcha-response', invisible: true },
    recaptcha_v3: { api: 'grecaptcha', url: 'https://www.google.com/recaptcha/api.js?onload={cb}&render=' + encodeURIComponent(SITE), field: 'g-recaptcha-response', v3: true },
    turnstile: { api: 'turnstile', url: 'https://challenges.cloudflare.com/turnstile/v0/api.js?onload={cb}&render=explicit', field: 'cf-turnstile-response' },
    hcaptcha: { api: 'hcaptcha', url: 'https://js.hcaptcha.com/1/api.js?onload={cb}&render=explicit&recaptchacompat=off', field: 'h-captcha-response' },
    altcha: { local: true, field: 'altcha' },
  };
  var P = PROV[TYPE];
  if (!P) {
    window.ppsgenCaptcha = { has: function () { return false; }, ensure: function () { return Promise.resolve(); }, reset: function () {} };
    return;
  }

  /* ---------------------------------------------------------------- the provider's script, once */
  var loading = null;
  function api() {
    var a = window[P.api];
    if (!a) return null;
    if (P.api === 'grecaptcha' && typeof a.render !== 'function' && typeof a.execute !== 'function') return null;
    return a;
  }
  function load() {
    if (P.local) return Promise.resolve();
    if (api() && (P.api !== 'grecaptcha' || typeof window.grecaptcha.render === 'function')) return Promise.resolve(api());
    if (loading) return loading;
    loading = new Promise(function (resolve, reject) {
      var cb = 'ppsgenCaptchaLoaded' + Math.floor(Math.random() * 1e6);
      var done = false;
      var timer = setTimeout(function () {
        if (!done) {
          done = true;
          reject(new Error('timeout'));
        }
      }, 15000);
      window[cb] = function () {
        if (done) return;
        done = true;
        clearTimeout(timer);
        resolve(api());
      };
      var s = document.createElement('script');
      s.src = P.url.replace('{cb}', cb);
      s.async = true;
      s.defer = true;
      s.onerror = function () {
        if (done) return;
        done = true;
        clearTimeout(timer);
        reject(new Error('blocked'));
      };
      (document.head || document.body).appendChild(s);
    }).catch(function (e) {
      loading = null; // a later attempt may load it (the visitor turned the blocker off)
      throw e;
    });
    return loading;
  }

  /* ---------------------------------------------------------------- one widget per form */
  function boxOf(form) {
    return form && form.querySelector ? form.querySelector('.ppsgen-cap') : null;
  }
  function state(el) {
    if (!el._ppsgenCap) el._ppsgenCap = { id: null, token: '', wait: [] };
    return el._ppsgenCap;
  }
  function hidden(el) {
    var i = el.querySelector('input.ppsgen-cap-token');
    if (!i) {
      i = document.createElement('input');
      i.type = 'hidden';
      i.className = 'ppsgen-cap-token';
      i.name = P.field;
      el.appendChild(i);
    }
    return i;
  }
  function setToken(el, token) {
    var st = state(el);
    st.token = token || '';
    // the widgets put their own field in; v3 and ALTCHA use ours
    if (P.local || P.v3) hidden(el).value = st.token;
    var w = st.wait;
    st.wait = [];
    w.forEach(function (f) {
      f[st.token ? 0 : 1](st.token || new Error('empty'));
    });
  }
  function note(el, text) {
    var n = el.querySelector('.ppsgen-cap-note');
    if (!text) {
      if (n) n.remove();
      return;
    }
    if (!n) {
      n = document.createElement('div');
      n.className = 'ppsgen-cap-note';
      n.setAttribute('role', 'status');
      el.appendChild(n);
    }
    n.textContent = text;
  }
  function visible(el) {
    return !!(el.offsetParent || el.getClientRects().length);
  }
  function render(el) {
    var st = state(el);
    if (st.rendered || P.local) {
      st.rendered = true;
      return Promise.resolve();
    }
    return load().then(function (a) {
      if (st.rendered) return;
      // v3 has no widget: the script is the whole thing (its badge shows by itself)
      if (P.v3) {
        st.rendered = true;
        note(el, '');
        return;
      }
      var opts = {
        sitekey: SITE,
        callback: function (t) {
          setToken(el, t);
        },
        'expired-callback': function () {
          setToken(el, '');
        },
        'error-callback': function () {
          setToken(el, '');
        },
      };
      if (P.invisible) opts.size = 'invisible';
      try {
        st.id = a.render(el.querySelector('.ppsgen-cap-widget') || el, opts);
        st.rendered = true;
        note(el, '');
      } catch (e) {
        note(el, msg('failed', 'The anti-spam check could not start. Please reload the page.'));
      }
    }).catch(function () {
      note(el, msg('blocked', 'The anti-spam check could not load. Check your connection or allow it in your content blocker, then try again.'));
    });
  }

  // drawn when it is on screen: on load, when a popup opens, when a form is drawn again
  var io = window.IntersectionObserver
    ? new IntersectionObserver(function (ents) {
        ents.forEach(function (e) {
          if (e.isIntersecting) render(e.target);
        });
      }, { rootMargin: '300px 0px' })
    : null;
  function watch(el) {
    if (el._ppsgenCapWatched) return;
    el._ppsgenCapWatched = true;
    // one check per form: a second Captcha field in the same form stays empty
    var f = el.closest('form');
    if (f && boxOf(f) !== el) {
      el.hidden = true;
      return;
    }
    if (!el.querySelector('.ppsgen-cap-widget')) {
      var w = document.createElement('div');
      w.className = 'ppsgen-cap-widget';
      el.insertBefore(w, el.firstChild);
    }
    if (io) io.observe(el);
    else if (visible(el)) render(el);
  }
  function scan(root) {
    (root && root.querySelectorAll ? root : document).querySelectorAll('.ppsgen-cap').forEach(watch);
  }

  /* ---------------------------------------------------------------- ALTCHA: the proof of work, here */
  function hex(buf) {
    var b = new Uint8Array(buf);
    var s = '';
    for (var i = 0; i < b.length; i++) s += (b[i] < 16 ? '0' : '') + b[i].toString(16);
    return s;
  }
  function altchaSolve(ch) {
    var enc = new TextEncoder();
    var n = 0;
    var max = Math.min(ch.maxnumber || 1000000, 1000000);
    return new Promise(function (resolve, reject) {
      (function step() {
        var batch = [];
        for (var k = 0; k < 500 && n <= max; k++, n++) {
          (function (num) {
            batch.push(
              crypto.subtle.digest('SHA-256', enc.encode(ch.salt + num)).then(function (d) {
                return hex(d) === ch.challenge ? num : -1;
              })
            );
          })(n);
        }
        Promise.all(batch).then(function (r) {
          for (var i = 0; i < r.length; i++) {
            if (r[i] >= 0) return resolve(r[i]);
          }
          if (n > max) return reject(new Error('unsolved'));
          setTimeout(step, 0);
        }, reject);
      })();
    });
  }
  function altchaToken(el) {
    var st = state(el);
    if (st.solving) return st.solving;
    if (!window.crypto || !crypto.subtle || !window.TextEncoder || !C.challenge) return Promise.reject(new Error('nocrypto'));
    st.solving = fetch(C.challenge, {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'action=captchaChallenge&plugin=ppsgen&mod=form',
    })
      .then(function (r) {
        if (!r.ok) throw new Error('challenge');
        return r.json();
      })
      .then(function (j) {
        var ch = j && j.data ? j.data : j;
        return altchaSolve(ch).then(function (num) {
          var payload = btoa(JSON.stringify({ algorithm: ch.algorithm, challenge: ch.challenge, number: num, salt: ch.salt, signature: ch.signature }));
          setToken(el, payload);
          st.solving = null;
          return payload;
        });
      })
      .catch(function (e) {
        st.solving = null;
        throw e;
      });
    return st.solving;
  }

  /* ---------------------------------------------------------------- the API for the form script */
  function has(form) {
    return !!boxOf(form);
  }
  function ensure(form) {
    var el = boxOf(form);
    if (!el) return Promise.resolve();
    watch(el);
    var st = state(el);
    if (st.token) return Promise.resolve(st.token);
    if (P.local) {
      note(el, msg('working', 'Checking that you are not a robot…'));
      return altchaToken(el).then(
        function (t) {
          note(el, '');
          return t;
        },
        function () {
          note(el, '');
          throw new Error(msg('altchaFail', 'The anti-spam check could not run in this browser. Please try again.'));
        }
      );
    }
    return render(el)
      .then(function () {
        if (!st.rendered) throw new Error(msg('blocked', 'The anti-spam check could not load. Check your connection or allow it in your content blocker, then try again.'));
        var a = api();
        if (P.v3) {
          return new Promise(function (resolve, reject) {
            a.ready(function () {
              a.execute(SITE, { action: C.action || 'ppsgen_form' }).then(function (t) {
                setToken(el, t);
                resolve(t);
              }, reject);
            });
          });
        }
        var now = '';
        try {
          now = st.id !== null && a.getResponse ? a.getResponse(st.id) : '';
        } catch (e) {}
        if (now) {
          st.token = now;
          return now;
        }
        if (P.invisible) {
          return new Promise(function (resolve, reject) {
            st.wait.push([resolve, reject]);
            a.execute(st.id);
          });
        }
        // Turnstile usually passes by itself in a moment; a checkbox waits for the visitor
        return new Promise(function (resolve, reject) {
          var t = setTimeout(function () {
            st.wait = st.wait.filter(function (w) {
              return w[0] !== resolve;
            });
            reject(new Error(msg('confirm', 'Please confirm that you are not a robot.')));
          }, P.api === 'turnstile' ? 8000 : 400);
          st.wait.push([
            function (tok) {
              clearTimeout(t);
              resolve(tok);
            },
            function (e) {
              clearTimeout(t);
              reject(e);
            },
          ]);
        });
      })
      .catch(function (e) {
        throw e && e.message && !/^(timeout|blocked|empty)$/.test(e.message) ? e : new Error(msg('blocked', 'The anti-spam check could not load. Check your connection or allow it in your content blocker, then try again.'));
      });
  }
  // after a send (failed or not): the token is spent, the next send gets a new one
  function reset(form) {
    var el = boxOf(form);
    if (!el) return;
    var st = state(el);
    st.token = '';
    st.solving = null;
    if (P.local || P.v3) {
      var i = el.querySelector('input.ppsgen-cap-token');
      if (i) i.value = '';
    }
    var a = api();
    if (a && st.id !== null && typeof a.reset === 'function') {
      try {
        a.reset(st.id);
      } catch (e) {}
    }
  }

  window.ppsgenCaptcha = { has: has, ensure: ensure, reset: reset, scan: scan };

  function start() {
    scan(document);
    if (window.MutationObserver) {
      new MutationObserver(function (list) {
        for (var i = 0; i < list.length; i++) {
          for (var j = 0; j < list[i].addedNodes.length; j++) {
            var n = list[i].addedNodes[j];
            if (n.nodeType === 1 && (n.matches('.ppsgen-cap') || n.querySelector('.ppsgen-cap'))) scan(n.parentNode || document);
          }
        }
      }).observe(document.body, { childList: true, subtree: true });
    }
    // a popup opens: its form shows now
    if (window.jQuery) {
      window.jQuery(document).on('ppsgenPopupShowAction', function () {
        setTimeout(function () {
          document.querySelectorAll('.ppsgen-cap').forEach(function (el) {
            if (visible(el)) render(el);
          });
        }, 60);
      });
    }
    // ALTCHA: start the work when someone begins to fill the form in, so the send is instant
    if (P.local) {
      document.addEventListener('focusin', function (e) {
        var f = e.target && e.target.closest ? e.target.closest('.ppsgenForm') : null;
        var el = boxOf(f);
        if (el && !state(el).token) altchaToken(el).catch(function () {});
      });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
