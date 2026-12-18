/*
 * Ca2 "My colours" on the template page: with the switch on, the cards in view (FREE popups and forms) are drawn
 * live in the brand kit (Settings › Brand kit), the large preview too, and the template picked opens in it.
 * PRO templates, emails and popups with a form keep their picture. Renders are kept for the visit.
 */
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenTplBrandL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);
  const KEY = 'cesTplBrand';

  $(function () {
    const $root = $('.ppsgenTpl');
    if (!$root.length || !L.hasKit) return;
    const type = String($root.data('type') || '');
    const cache = new Map();
    let on = false;
    try {
      on = localStorage.getItem(KEY) === '1';
    } catch (e) {}

    // the switch, next to "Start from scratch"
    const $sw = $(`<label class="cesTplBrand" title="${t('hint', '')}"><input type="checkbox"><i></i><span>${t('label', 'My colours')}</span></label>`);
    $('.ppsgenTplBlankBtn').before($sw);
    const $input = $sw.find('input').prop('checked', on);
    const $flag = $('<input type="hidden" name="brand" value="">').appendTo('#ppsgenTemplateAdd');

    const docFrom = (d) => `<!doctype html><html><head><meta charset="utf-8">${(d.styles || []).map((s) => `<link rel="stylesheet" href="${s}">`).join('')}<style>${d.css || ''}html,body{margin:0;background:transparent}body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px;box-sizing:border-box}.ppsgenPopupOverlay-999{background:transparent!important;position:static!important}.ppsgenPopupWrapper-999{position:static!important;display:block!important}.ppsgenPopup{position:relative!important;transform:none!important;top:auto!important;left:auto!important;margin:0!important;max-height:none!important}html,body{overflow:hidden!important}.ppsgenPopup .ppsgenPopupScrollable{max-height:none!important;overflow:visible!important}</style></head><body>${d.preview || ''}${(d.scripts || []).map((s) => `<script src="${s}"></script>`).join('')}${d.inline_scripts || ''}</body></html>`;

    // scale the drawn popup / form to the box, centred. The preview document lets the popup grow to its whole
    // content (no max height, no scroll box), so the size measured is the real one
    function fit(box, frame) {
      try {
        const doc = frame.contentDocument;
        const card = doc && doc.querySelector('.ppsgenPopup, .ppsgenFormWrapper, form');
        if (!card) return false;
        const r = card.getBoundingClientRect();
        if (!r.width || !r.height) return false;
        const pad = 10;
        const s = Math.min((box.clientWidth - pad * 2) / r.width, (box.clientHeight - pad * 2) / r.height, 1);
        frame.style.transform = `translate(${(box.clientWidth - r.width * s) / 2 - r.left * s}px, ${(box.clientHeight - r.height * s) / 2 - r.top * s}px) scale(${s})`;
        return true;
      } catch (e) {
        return false;
      }
    }

    function paint(box, html) {
      let frame = box.querySelector('iframe.cesTplBrandFrame');
      if (!frame) {
        frame = document.createElement('iframe');
        frame.className = 'cesTplBrandFrame';
        frame.setAttribute('tabindex', '-1');
        frame.setAttribute('aria-hidden', 'true');
        frame.setAttribute('scrolling', 'no');
        box.appendChild(frame);
      }
      const ready = () => setTimeout(() => box.classList.toggle('cesTplBrandReady', fit(box, frame)), 500);
      if (window.ppsgenFrameWrite) window.ppsgenFrameWrite(frame, html, ready);
      else {
        frame.addEventListener('load', ready, { once: true });
        frame.srcdoc = html;
      }
    }

    // FREE popups and forms only; the rest keep their picture
    const eligible = (card) => card.getAttribute('data-is-pro') !== '1' && (type === 'popup' || type === 'form');

    let running = 0;
    const queue = [];
    function next() {
      while (running < 2 && queue.length) {
        const card = queue.shift();
        if (!on) continue;
        const code = card.getAttribute('data-code');
        const box = card.querySelector('.ppsgenTemplatePreview');
        if (cache.has(code)) {
          if (cache.get(code)) paint(box, cache.get(code));
          continue;
        }
        running++;
        $.post(ajaxurl, { plugin: 'ppsgen', mod: 'template', action: 'getTemplateBrandPreview', template_code: code, template_type: type, nonce_code: (window.ppsgenAjax && ppsgenAjax.nonce) || '' })
          .done((res) => {
            const html = res && res.success ? docFrom(res.data) : '';
            cache.set(code, html);
            if (html && on) {
              paint(box, html);
              // the large preview already open on this template (e.g. opened from a link) gets it too
              if (card.classList.contains('templateActive')) showShot();
            }
          })
          .fail(() => cache.set(code, ''))
          .always(() => {
            running--;
            next();
          });
      }
    }

    let io = null;
    function start() {
      const cards = [...document.querySelectorAll('.ppsgenTemplateCard')].filter(eligible);
      if (!('IntersectionObserver' in window)) {
        cards.forEach((c) => queue.push(c));
        next();
        return;
      }
      io = new IntersectionObserver((entries) => {
        entries.forEach((en) => {
          if (en.isIntersecting) {
            io.unobserve(en.target);
            queue.push(en.target);
            next();
          }
        });
      }, { rootMargin: '300px' });
      cards.forEach((c) => io.observe(c));
    }
    function stop() {
      if (io) io.disconnect();
      io = null;
      queue.length = 0;
      document.querySelectorAll('.cesTplBrandFrame').forEach((f) => f.remove());
      document.querySelectorAll('.cesTplBrandReady').forEach((b) => b.classList.remove('cesTplBrandReady'));
    }
    function set(v) {
      on = v;
      $root.toggleClass('cesTplBrandOn', on);
      $flag.val(on ? '1' : '');
      try {
        localStorage.setItem(KEY, on ? '1' : '0');
      } catch (e) {}
      if (on) start();
      else stop();
    }
    $input.on('change', () => set($input.is(':checked')));

    // the large preview follows the card that is open
    const shot = document.querySelector('.ppsgenTplModalShot');
    const title = document.querySelector('.ppsgenTplModalTitle');
    function showShot() {
      if (!shot) return;
      const card = document.querySelector('.ppsgenTemplateCard.templateActive');
      const html = on && card ? cache.get(card.getAttribute('data-code')) : '';
      shot.classList.toggle('cesTplBrandShot', !!html);
      const old = shot.querySelector('iframe.cesTplBrandFrame');
      if (!html) {
        if (old) old.remove();
        shot.classList.remove('cesTplBrandReady');
        return;
      }
      paint(shot, html);
    }
    if (shot && title && window.MutationObserver) {
      new MutationObserver(showShot).observe(title, { childList: true, characterData: true, subtree: true });
    }
    $(window).on('resize', () => {
      document.querySelectorAll('.cesTplBrandReady > iframe.cesTplBrandFrame').forEach((f) => fit(f.parentElement, f));
    });

    set(on);
  });
})(window.jQuery);
