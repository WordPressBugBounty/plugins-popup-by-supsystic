/*
 * Ca3 (CES 2.3.0) "Check before you publish" in the popup and form editors: reads the live preview and the design,
 * lists what visitors would struggle with, and fixes most of it in one click. Nothing changes until a Fix is
 * pressed, and nothing is saved until Save.
 *   - text hard to read (WCAG AA contrast), button text included
 *   - close button hard to see
 *   - buttons lower than 44px (hard to tap)
 *   - popup wider than a phone
 *   - buttons and text links that go nowhere
 */
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenChecksL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);

  // ---- colours ----
  function parse(c) {
    const m = String(c || '').match(/rgba?\(\s*([\d.]+)[ ,]+([\d.]+)[ ,]+([\d.]+)(?:[ ,/]+([\d.]+))?/i);
    if (!m) return null;
    return { r: +m[1], g: +m[2], b: +m[3], a: m[4] === undefined ? 1 : +m[4] };
  }
  const lum = (c) => {
    const f = (v) => {
      v /= 255;
      return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    };
    return 0.2126 * f(c.r) + 0.7152 * f(c.g) + 0.0722 * f(c.b);
  };
  const ratio = (a, b) => {
    const x = lum(a);
    const y = lum(b);
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
  };
  const hex = (c) => '#' + [c.r, c.g, c.b].map((v) => Math.round(v).toString(16).padStart(2, '0')).join('');
  const onColor = (bg) => (lum(bg) > 0.45 ? '#111827' : '#ffffff');

  // a decoration that barely tints (gradients of see-through colours only) does not hide the colour under it
  function faint(img) {
    if (/url\(/i.test(img)) return false;
    const stops = String(img).match(/rgba?\([^)]*\)|#[0-9a-f]{3,8}\b/gi) || [];
    return stops.every((c) => {
      const p = parse(c);
      return p ? p.a <= 0.3 : false;
    });
  }

  // the colour behind a node; null when a picture or a strong gradient is behind it (then it cannot be judged)
  function behind(el) {
    const win = el.ownerDocument.defaultView;
    for (let n = el; n && n.nodeType === 1; n = n.parentElement) {
      const cs = win.getComputedStyle(n);
      if (cs.backgroundImage && cs.backgroundImage !== 'none' && !faint(cs.backgroundImage)) return null;
      const c = parse(cs.backgroundColor);
      if (c && c.a > 0.85) return c;
      if (c && c.a > 0.05) return null;
    }
    return { r: 255, g: 255, b: 255, a: 1 };
  }

  class Checks {
    init() {
      this.kind = $('[name^="data[popup][design]"]').length ? 'popup' : $('[name^="data[form][design]"]').length ? 'form' : '';
      if (!this.kind || !$('.ppsgenLoadPreview').length || document.querySelector('.ppsgenClassicEd')) return;
      this.prefix = this.kind === 'popup' ? 'data[popup][design]' : 'data[form][design]';
      this.issues = [];
      this.$btn = $(`<button type="button" class="ppsgenSaveBtn cesChecksBtn" aria-expanded="false"><span class="dashicons dashicons-yes-alt"></span><span class="cesChecksText">${t('check', 'Check')}</span><b class="cesChecksCount" hidden></b></button>`);
      $('.ppsgenLoadPreview').first().before(this.$btn);
      this.$pop = $('<div class="cesChecksPop" role="dialog" hidden></div>').appendTo('body');
      this.$btn.on('click', (e) => {
        e.preventDefault();
        this.run();
        this.toggle();
      });
      $(document).on('click', (e) => {
        if (!this.$pop.prop('hidden') && !$(e.target).closest('.cesChecksPop, .cesChecksBtn').length) this.toggle(false);
      });
      this.$pop.on('click', '[data-fix]', (e) => this.fix(parseInt(e.currentTarget.getAttribute('data-fix'), 10)));
      this.$pop.on('click', '[data-show]', (e) => this.show(e.currentTarget.getAttribute('data-show')));
      // count again after each preview render (the visible frame swaps)
      const dock = document.querySelector('.ppsgenLivePreview');
      if (dock && window.MutationObserver) {
        let tm = null;
        new MutationObserver(() => {
          clearTimeout(tm);
          tm = setTimeout(() => {
            this.run();
            if (!this.$pop.prop('hidden')) this.paint();
          }, 900);
        }).observe(dock, { attributes: true, subtree: true, attributeFilter: ['class'] });
      }
      setTimeout(() => this.run(), 2500);
    }

    field(name) {
      return $(`[name="${this.prefix}[${name}]"]`).first();
    }
    val(name) {
      return String(this.field(name).val() || '');
    }
    setField(name, value) {
      const $f = this.field(name);
      if (!$f.length) return;
      $f.val(value).trigger($f.is('select') ? 'change' : 'input');
      if (!$f.is('select')) $f.trigger('change');
    }
    editor() {
      return window.ppsgenBuilderOutline && window.ppsgenBuilderOutline.editor ? window.ppsgenBuilderOutline.editor : null;
    }
    setOption(key, patch) {
      const ed = this.editor();
      if (!ed || !ed.fieldOptionsMap || !ed.fieldOptionsMap[key]) return;
      if (ed.currentFieldKey === key && typeof ed.getOptionsFromForm === 'function') ed.fieldOptionsMap[key] = ed.getOptionsFromForm();
      Object.assign(ed.fieldOptionsMap[key], patch);
      if (ed.currentFieldKey === key && typeof ed.setOptionsToForm === 'function') ed.setOptionsToForm(ed.fieldOptionsMap[key]);
    }
    refresh() {
      if (window.ppsgenLivePreview) {
        window.ppsgenLivePreview.signature = null;
        window.ppsgenLivePreview.tick(false);
      }
    }
    doc() {
      const f = document.querySelector('.ppsgenLivePreviewFrame.ppsgenLivePreviewFrameOn') || document.querySelector('.ppsgenLivePreviewFrame');
      try {
        return f && f.contentDocument && f.contentDocument.body ? f.contentDocument : null;
      } catch (e) {
        return null;
      }
    }

    run() {
      const issues = [];
      const doc = this.doc();
      const ed = this.editor();
      const opts = (key) => (ed && ed.fieldOptionsMap ? ed.fieldOptionsMap[key] || null : null);
      if (doc) {
        const win = doc.defaultView;
        const seen = new Set();
        // text and buttons of the popup's elements / the form
        doc.querySelectorAll('[data-fkey]').forEach((node) => {
          const key = node.getAttribute('data-fkey');
          const o = opts(key);
          const type = o ? String(o.field_type || '') : '';
          if (!key || seen.has(key)) return;
          const isBtn = type === 'button' || type === 'submit' || node.matches('button, [type="submit"]');
          if (!isBtn && !['title', 'textarea', 'description'].includes(type)) return;
          // the colour that counts is where the text is (an inner heading or paragraph has its own)
          // a popup button is <a><button>: the button is what shows (its colours, its height), not the link around it
          let el = isBtn ? node.querySelector('button, [type="submit"]') || node.querySelector('a') || node : node;
          if (!isBtn) {
            const tw = doc.createTreeWalker(node, NodeFilter.SHOW_TEXT, { acceptNode: (x) => (x.nodeValue.trim() ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP) });
            const first = tw.nextNode();
            if (first && first.parentElement) el = first.parentElement;
          }
          if (!el.offsetParent && el.getClientRects().length === 0) return;
          seen.add(key);
          const cs = win.getComputedStyle(el);
          const fg = parse(cs.color);
          const bg = isBtn ? parse(cs.backgroundColor) && parse(cs.backgroundColor).a > 0.85 ? parse(cs.backgroundColor) : behind(el) : behind(el);
          const size = parseFloat(cs.fontSize) || 14;
          const bold = parseInt(cs.fontWeight, 10) >= 600;
          const need = size >= 24 || (bold && size >= 18.5) ? 3 : 4.5;
          const name = o ? (o.button_text || o.title_text || o.label || t('t_' + type, type)) : '';
          if (fg && bg && ratio(fg, bg) < need) {
            const to = onColor(bg);
            issues.push({
              text: isBtn ? t('btnContrast', 'Button text is hard to read') : t('contrast', 'Text is hard to read on its background'),
              note: `${String(name).replace(/<[^>]*>/g, '').slice(0, 40)} · ${ratio(fg, bg).toFixed(1)}:1`,
              key,
              fix: () => {
                if (this.kind === 'form' && isBtn) this.setField('submit_font_color', to);
                else this.setOption(key, { font_color: to });
              },
            });
          }
          if (isBtn) {
            const h = el.getBoundingClientRect().height;
            if (h && h < 43.5) {
              const add = Math.ceil((44 - h) / 2);
              issues.push({
                text: t('tap', 'Button is too small to tap on a phone'),
                note: `${Math.round(h)}px · ${t('tapNeed', 'needs 44px')}`,
                key,
                fix: () => {
                  if (this.kind === 'form') {
                    ['top', 'bottom'].forEach((s) => this.setField(`submit_padding][${s}`, String((parseInt(this.val(`submit_padding][${s}`), 10) || 0) + add)));
                  } else {
                    const cur = opts(key) || {};
                    this.setOption(key, {
                      padding_top: String((parseInt(cur.padding_top, 10) || 0) + add),
                      padding_bottom: String((parseInt(cur.padding_bottom, 10) || 0) + add),
                      padding_top_unit: 'px',
                      padding_bottom_unit: 'px',
                    });
                  }
                },
              });
            }
            // a button with its own class or Custom JS may be wired by that code: only a bare one is flagged
            const customJs = String($('[name*="custom_js"]').first().val() || '').trim();
            if (type === 'button' && o && !String(o.class || '').trim() && !customJs) {
              const url = String(o.button_url || '').trim();
              if (!url || url === '#') {
                issues.push({ text: t('noLink', 'Button goes nowhere'), note: t('noLinkNote', 'add a link in its settings'), key, show: true });
              }
            }
          }
          if (type === 'textarea') {
            const bad = [...node.querySelectorAll('a')].filter((a) => {
              const h = (a.getAttribute('href') || '').trim();
              return !h || h === '#';
            });
            if (bad.length) issues.push({ text: t('emptyLink', 'Text has a link that goes nowhere'), note: bad[0].textContent.trim().slice(0, 40), key, show: true });
          }
        });
        // close button
        const close = this.kind === 'popup' ? doc.querySelector('.ppsgenPopupClose') : null;
        if (close && close.getClientRects().length) {
          const cs = win.getComputedStyle(close);
          const icon = parse(cs.color);
          const own = parse(cs.backgroundColor);
          const bg = own && own.a > 0.85 ? own : behind(close.parentElement || close);
          if (icon && bg && ratio(icon, bg) < 3) {
            const to = onColor(bg);
            issues.push({ text: t('close', 'Close button is hard to see'), note: `${ratio(icon, bg).toFixed(1)}:1`, fix: () => this.setField('popup_close_icon_color', to) });
          }
        }
      }
      // wider than a phone (the width is fixed in px and nothing caps it)
      if (this.kind === 'popup' && this.val('popup_width_select') === 'manual' && this.val('popup_width_unit') === 'px' && parseFloat(this.val('popup_width')) > 380) {
        const capped = this.val('popup_max_width_select') === 'manual' && /percent|%|vw/.test(this.val('popup_max_width_unit')) && parseFloat(this.val('popup_max_width')) <= 100;
        if (!capped) {
          issues.push({
            text: t('phone', 'Popup is wider than a phone'),
            note: `${parseFloat(this.val('popup_width'))}px`,
            fix: () => {
              this.setField('popup_max_width_select', 'manual');
              this.setField('popup_max_width', '100');
              this.setField('popup_max_width_unit', 'percent');
            },
          });
        }
      }
      this.issues = issues;
      const n = issues.length;
      this.$btn.toggleClass('cesChecksWarn', n > 0);
      this.$btn.find('.cesChecksCount').prop('hidden', !n).text(n);
      this.$btn.find('.dashicons').toggleClass('dashicons-yes-alt', !n).toggleClass('dashicons-warning', n > 0);
    }

    paint() {
      const items = this.issues
        .map((it, i) => `<li><span class="cesChecksIco dashicons dashicons-warning"></span><div><b>${$('<i>').text(it.text).html()}</b><small>${$('<i>').text(it.note || '').html()}</small></div>${it.fix ? `<button type="button" class="cesChecksFix" data-fix="${i}">${t('fix', 'Fix')}</button>` : ''}${it.key && (it.show || !it.fix) ? `<button type="button" class="cesChecksShow" data-show="${$('<i>').text(it.key).html()}">${t('show', 'Show')}</button>` : ''}</li>`)
        .join('');
      this.$pop.html(`<div class="cesChecksHead">${t('title', 'Before you publish')}</div>${this.issues.length ? `<ul>${items}</ul>` : `<p class="cesChecksOk"><span class="dashicons dashicons-yes-alt"></span>${t('ok', 'All good: easy to read, easy to tap, fits a phone.')}</p>`}<p class="cesChecksNote">${t('note', 'Fixes change the settings you see in the editor. Nothing is saved until Save.')}</p>`);
    }

    toggle(force) {
      const open = force === undefined ? this.$pop.prop('hidden') : force;
      if (open) {
        this.paint();
        const r = this.$btn[0].getBoundingClientRect();
        this.$pop.css({ top: r.bottom + 8 + window.scrollY, left: Math.max(12, Math.min(r.left + window.scrollX, window.innerWidth - 380)) });
      }
      this.$pop.prop('hidden', !open);
      this.$btn.attr('aria-expanded', open ? 'true' : 'false');
    }

    fix(i) {
      const it = this.issues[i];
      if (!it || !it.fix) return;
      it.fix();
      this.refresh();
      this.issues.splice(i, 1);
      this.paint();
      setTimeout(() => {
        this.run();
        if (!this.$pop.prop('hidden')) this.paint();
      }, 1600);
    }

    show(key) {
      const lp = window.ppsgenLivePreview;
      const $b = lp && typeof lp.builderField === 'function' ? lp.builderField(key) : $();
      if ($b.length) {
        // the element lives on the first tab
        $('.ppsgenObjEditTabButton').first().trigger('click');
        $b.trigger('click');
        $b[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
      }
      this.toggle(false);
    }
  }

  $(function () {
    if (!document.body.classList.contains('ppsgen-ui')) return;
    setTimeout(() => new Checks().init(), 600);
  });
})(window.jQuery);
