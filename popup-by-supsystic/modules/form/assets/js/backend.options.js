jQuery(document).ready(function () {
  jQuery('.ppsgenFormOptionsSaveBtn').on('click', function () {
    jQuery('#ppsgenFormOptionsForm').trigger('submit');
  });
  jQuery('#ppsgenFormOptionsForm').on('submit', function (e) {
    e.preventDefault();
    var formData = jQuery('#ppsgenFormOptionsForm').serialize();
    formData += '&nonce_code=' + ppsgenAjax.nonce;
    jQuery('.ppsgenFormOptionsSaveBtn').attr('disabled', 'disabled').prop('disabled', true);
    jQuery('.ppsgenFormOptionsSaveBtn').find('.dashicons').toggleClass('dashicons-yes-alt').toggleClass('dashicons-clock');
    jQuery.post(ajaxurl, formData, function (response) {
      if (response) {
        jQuery('.ppsgenFormOptionsSaveBtn').removeAttr('disabled').prop('disabled', false);
        jQuery('.ppsgenFormOptionsSaveBtn').find('.dashicons').toggleClass('dashicons-yes-alt').toggleClass('dashicons-clock');
      }
    });
    return false;
  });
});

// Settings › Forms › Spam protection (CES 2.3.0): tiles over the select, and "Test" with the keys typed on the page
jQuery(function ($) {
  'use strict';
  const L = window.ppsgenCapAdminL10n || {};
  const t = (k, d) => L[k] || d;
  const $sel = $('.cesCapSelect');
  if (!$sel.length) return;
  const $tiles = $('.cesCapTiles');
  const paint = () => {
    const v = $sel.val();
    $tiles.find('.cesCapTile').each(function () {
      const on = this.dataset.v === v;
      $(this).toggleClass('cesOn', on).attr('aria-checked', on ? 'true' : 'false');
    });
    $('.cesCapTestOut').text('').removeClass('cesOk cesBad');
    $('.cesCapTestBox').empty();
  };
  $tiles.on('click', '.cesCapTile', function () {
    if ($sel.val() !== this.dataset.v) $sel.val(this.dataset.v).trigger('change');
    paint();
  });
  $tiles.on('keydown', '.cesCapTile', function (e) {
    if (!/^Arrow(Left|Right|Up|Down)$/.test(e.key)) return;
    e.preventDefault();
    const all = $tiles.find('.cesCapTile').toArray();
    const i = all.indexOf(this) + (/Right|Down/.test(e.key) ? 1 : -1);
    const next = all[(i + all.length) % all.length];
    next.focus();
    next.click();
  });
  $sel.on('change', paint);

  const URLS = {
    google_recaptcha_v2: 'https://www.google.com/recaptcha/api.js?onload={cb}&render=explicit',
    google_recaptcha_v2_hidden: 'https://www.google.com/recaptcha/api.js?onload={cb}&render=explicit',
    turnstile: 'https://challenges.cloudflare.com/turnstile/v0/api.js?onload={cb}&render=explicit',
    hcaptcha: 'https://js.hcaptcha.com/1/api.js?onload={cb}&render=explicit&recaptchacompat=off',
  };
  const FIELD = { google_recaptcha_v2: 'g-recaptcha-response', google_recaptcha_v2_hidden: 'g-recaptcha-response', recaptcha_v3: 'g-recaptcha-response', turnstile: 'cf-turnstile-response', hcaptcha: 'h-captcha-response', altcha: 'altcha' };
  const loaded = {};
  function loadScript(url, key) {
    if (loaded[key]) return loaded[key];
    loaded[key] = new Promise((resolve, reject) => {
      const cb = 'cesCapTestLoaded' + Math.floor(Math.random() * 1e6);
      const timer = setTimeout(() => reject(new Error('timeout')), 15000);
      window[cb] = () => {
        clearTimeout(timer);
        resolve();
      };
      const s = document.createElement('script');
      s.src = url.replace('{cb}', cb);
      s.async = true;
      s.onerror = () => {
        clearTimeout(timer);
        reject(new Error('blocked'));
      };
      document.head.appendChild(s);
    }).catch((e) => {
      delete loaded[key];
      throw e;
    });
    return loaded[key];
  }
  const out = (text, ok) => $('.cesCapTestOut').text(text).toggleClass('cesOk', ok === true).toggleClass('cesBad', ok === false);
  function keysOf(type) {
    const $row = $(`.cesCapKeys[data-cap="${type}"]`);
    return { site: String($row.find('[data-cap-key="site"]').val() || '').trim(), secret: String($row.find('[data-cap-key="secret"]').val() || '').trim(), score: String($row.find('[data-cap-key="score"]').val() || '') };
  }
  function check(type, token, keys) {
    out(t('checking', 'Asking the provider…'));
    const data = { action: 'captchaTest', plugin: 'ppsgen', mod: 'form', nonce_code: (window.ppsgenAjax && window.ppsgenAjax.nonce) || '', type, site: keys.site, secret: keys.secret, score: keys.score };
    data[FIELD[type]] = token;
    return $.post(window.ajaxurl, data)
      .done((r) => out((r && r.data && r.data.message) || (r && r.success ? t('ok', 'It works.') : t('bad', 'The check did not pass.')), !!(r && r.success)))
      .fail(() => out(t('noAnswer', 'No answer from the site. Try again.'), false));
  }
  // ALTCHA: the same small task the site does
  async function altcha() {
    const r = await fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'action=captchaChallenge&plugin=ppsgen&mod=form&test=1' });
    const j = await r.json();
    const ch = j && j.data ? j.data : j;
    const enc = new TextEncoder();
    const hex = (b) => [...new Uint8Array(b)].map((x) => x.toString(16).padStart(2, '0')).join('');
    const t0 = performance.now();
    for (let n = 0; n <= ch.maxnumber; n++) {
      if (hex(await crypto.subtle.digest('SHA-256', enc.encode(ch.salt + n))) === ch.challenge) {
        return { payload: btoa(JSON.stringify({ algorithm: ch.algorithm, challenge: ch.challenge, number: n, salt: ch.salt, signature: ch.signature })), ms: Math.round(performance.now() - t0) };
      }
    }
    throw new Error('unsolved');
  }
  // every form without the Captcha field gets it (only on the owner's press, after a confirm)
  $('.cesCapAllBtn').on('click', function () {
    const btn = this;
    if (!window.confirm(btn.dataset.confirm || '')) return;
    btn.disabled = true;
    $.post(window.ajaxurl, { action: 'addCaptchaToForms', plugin: 'ppsgen', mod: 'form', nonce_code: (window.ppsgenAjax && window.ppsgenAjax.nonce) || '' })
      .done((r) => {
        $('.cesCapAllCount').text((r && r.data && r.data.message) || '');
        if (r && r.success) $(btn).remove();
        else btn.disabled = false;
      })
      .fail(() => (btn.disabled = false));
  });

  $('.cesCapTestBtn').on('click', async function () {
    const type = $sel.val();
    const keys = keysOf(type);
    const $box = $('.cesCapTestBox').empty();
    if (type === 'altcha') {
      out(t('solving', 'Solving the task in this browser…'));
      try {
        const a = await altcha();
        $box.text(t('solved', 'Solved in %s ms.').replace('%s', a.ms));
        check(type, a.payload, keys);
      } catch (e) {
        out(t('altchaFail', 'The task could not run in this browser.'), false);
      }
      return;
    }
    if (!keys.site || !keys.secret) {
      out(t('keys', 'Enter both keys first.'), false);
      return;
    }
    out(t('loading', 'Loading the check…'));
    try {
      if (type === 'recaptcha_v3') {
        await loadScript('https://www.google.com/recaptcha/api.js?onload={cb}&render=' + encodeURIComponent(keys.site), 'v3' + keys.site);
        window.grecaptcha.ready(() => window.grecaptcha.execute(keys.site, { action: 'ppsgen_form' }).then((tok) => check(type, tok, keys), () => out(t('bad', 'The check did not pass.'), false)));
        return;
      }
      await loadScript(URLS[type], type.indexOf('google') === 0 ? 'google' : type);
      const holder = $('<div class="cesCapTestWidget"></div>').appendTo($box)[0];
      const api = type === 'turnstile' ? window.turnstile : type === 'hcaptcha' ? window.hcaptcha : window.grecaptcha;
      const opts = { sitekey: keys.site, callback: (tok) => check(type, tok, keys) };
      if (type === 'google_recaptcha_v2_hidden') opts.size = 'invisible';
      const id = api.render(holder, opts);
      out(type === 'google_recaptcha_v2_hidden' ? t('loading', 'Loading the check…') : t('solve', 'Complete the check above.'));
      if (type === 'google_recaptcha_v2_hidden') api.execute(id);
    } catch (e) {
      out(e && e.message === 'blocked' ? t('blocked', 'The provider\'s script did not load (network or a content blocker).') : t('badKey', 'The check could not start: is the site key right for this domain?'), false);
    }
  });
});
