/*
 * Cc (CES 2.3.0) Blocks in the popup and email template builders (the star next to "+"). Two tabs:
 *  - Ready blocks: the plugin's own set (modules/dashboard/blocks/ready.json): social links, buttons, offers, trust
 *    badges… Each card is a live preview in this popup's / email's look: the theme colours (or the Brand kit colour),
 *    the radius, the chosen button and list styles. Read-only; an inserted block is plain elements in that look.
 *  - My blocks: elements saved with "Save as block" (insert, delete).
 * Only blocks whose elements the open builder has are offered (a block with a PRO element is shown locked in Free).
 * An inserted block is a copy: new keys, the editor's defaults for each element plus the block's own settings.
 */
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenBlocksL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);
  const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
  const pack = (s) => window.btoa(unescape(encodeURIComponent(s)));
  const post = (data) => $.post(ajaxurl, Object.assign({ plugin: 'ppsgen', mod: 'dashboard', nonce_code: (window.ppsgenAjax && ppsgenAjax.nonce) || '' }, data));

  // ---- colours (the Design tab's own maths)
  function hexToRgb(c) {
    c = String(c || '').trim();
    let m = c.match(/^#([0-9a-f]{3,8})$/i);
    if (m) {
      let h = m[1];
      if (h.length < 6) h = h.split('').map((x) => x + x).join('');
      return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)];
    }
    m = c.match(/^rgba?\(\s*([\d.]+)[ ,]+([\d.]+)[ ,]+([\d.]+)/i);
    return m ? [+m[1], +m[2], +m[3]] : null;
  }
  const hex = (rgb) => '#' + rgb.map((v) => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, '0')).join('');
  const mix = (a, b, w) => {
    const x = hexToRgb(a) || [0, 0, 0];
    const y = hexToRgb(b) || [255, 255, 255];
    return hex(x.map((v, i) => v * (1 - w) + y[i] * w));
  };
  const lum = (c) => {
    const x = (hexToRgb(c) || [0, 0, 0]).map((v) => {
      v /= 255;
      return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * x[0] + 0.7152 * x[1] + 0.0722 * x[2];
  };
  // text on a colour: white or dark, whichever reads better (WCAG ratio, as the editor's Check measures it)
  const ratio = (a, b) => {
    const x = lum(a);
    const y = lum(b);
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
  };
  const onColor = (c) => (ratio('#ffffff', c) >= ratio('#111827', c) ? '#ffffff' : '#111827');
  const fill = (v, map) => (typeof v === 'string' && v.indexOf('~') !== -1 ? v.replace(/~([a-zA-Z]+)~/g, (all, k) => (map[k] !== undefined ? map[k] : all)) : v);

  // a ready block's preview: the popup box only, still, no overlay, no close button
  const POPUP_FRAME_CSS = `html,body{margin:0!important;padding:0!important;background:transparent!important;overflow:hidden!important;min-height:0!important}
body{font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
#ppsgenMockSite{display:none!important}
.ppsgenPopupOverlay{display:block!important;position:static!important;inset:auto!important;background:none!important;backdrop-filter:none!important;opacity:1!important;animation:none!important}
.ppsgenPopupWrapper{display:block!important;position:static!important;inset:auto!important;pointer-events:auto!important;animation:none!important;opacity:1!important;transform:none!important;padding:16px 0!important}
.ppsgenPopup{position:relative!important;inset:auto!important;margin:0 auto!important;transform:none!important;max-height:none!important;height:auto!important;min-height:0!important;animation:none!important;opacity:1!important;visibility:visible!important}
.ppsgenPopupScrollable{max-height:none!important;overflow:visible!important}
.ppsgenPopupClose{display:none!important}
a,button{pointer-events:none!important}
.ppsgen-popup-field[data-ftype=iframe]{background:#111827 url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Ccircle cx='12' cy='12' r='11' fill='%23ffffff' fill-opacity='.92'/%3E%3Cpath d='M10 8l6 4-6 4z' fill='%23111827'/%3E%3C/svg%3E") center/56px no-repeat!important}
.ppsgen-popup-field[data-ftype=iframe] iframe{visibility:hidden!important}
.ppsgen-popup-field.ces-rb-video{min-width:560px}`;
  // popups at a desktop width (their width may be a share of the screen), emails at their own
  const FRAME_W = { popup: 1200, email: 700, form: 700 };

  class Blocks {
    init() {
      const ed = this.editor();
      // popups, forms, email templates and campaign emails
      this.part = ['popup', 'form', 'template', 'chain'].find((x) => $(`[name^="data[${x}]"]`).length) || '';
      if (!this.part) return;
      if (!ed || !ed.fieldsContainer || !ed.fieldOptionsMap || typeof ed.createFieldHtml !== 'function') return;
      this.kind = this.part === 'popup' ? 'popup' : this.part === 'form' ? 'form' : 'email';
      // the builder's element boxes: .ppsgen-popup-col / .ppsgen-cf-col (forms, one flat list) / .ppsgen-template-col /
      // .ppsgen-chain-col
      const box = this.part === 'form' ? 'cf' : this.part;
      this.sel = `.ppsgen-${box}-col`;
      this.innerSel = `.ppsgen-${box}-col-inner`;
      this.typeCls = `ppsgen-${box}-type-`;
      // the element types this builder can add (PRO ones are in the list, disabled, while PRO is not active)
      const opts = $(this.part === 'form' ? '.ppsgenCfbAddFieldList option' : '.ppsgenCfbAddOtherFieldList option').get();
      this.allowed = new Set(opts.filter((o) => !o.disabled || this.kind === 'form').map((o) => String($(o).data('field-type') || '')).filter(Boolean).concat(ed.parentTypes || []));
      this.known = new Set(opts.map((o) => String($(o).data('field-type') || '')).filter(Boolean).concat(ed.parentTypes || []));
      // "Save as block" next to "Duplicate Selected Element" (its own class: with the Duplicate class the editors also
      // duplicated the element on every save)
      $('.ppsgenCffDuplicateBtn').each((_, b) => {
        if ($(b).next('.cesBlockSave').length) return;
        $(b).after(`<div class="ppsgenCffSaveBlockBtn cesBlockSave" role="button"><span class="dashicons dashicons-star-filled"></span> ${t('save', 'Save as block')}</div>`);
      });
      $(document).on('click', '.cesBlockSave', (e) => {
        e.preventDefault();
        e.stopPropagation();
        this.save();
      });
      // "Blocks" next to the add button
      const $add = $('.ppsgenCfbAddOtherFieldBtn').first();
      if ($add.length) {
        // one row with the list and "+": [list · + · ★]
        this.$btn = $(`<button type="button" class="cesBlocksBtn" title="${esc(t('blocksTip', 'Ready & my blocks'))}" aria-label="${esc(t('blocksTip', 'Ready & my blocks'))}" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 3.2l2.63 5.55 6.07.74-4.48 4.19 1.17 6.02L12 16.75 6.61 19.7l1.17-6.02L3.3 9.49l6.07-.74z"/></svg></button>`);
        $add.after(this.$btn);
        $add.closest('.ppsgenCfbAddFieldWrapper').addClass('cesAddRow');
        this.$btn.on('click', (e) => {
          e.preventDefault();
          this.open();
        });
      }
      this.cache = {};
      this.queue = [];
      this.busy = 0;
    }

    editor() {
      return window.ppsgenBuilderOutline && window.ppsgenBuilderOutline.editor ? window.ppsgenBuilderOutline.editor : null;
    }

    notice(ok, msg) {
      if ($.fn.ppsgenShowPopupNotice) $().ppsgenShowPopupNotice({ status: ok ? 'success' : 'error', msg });
    }

    // ---- the look a ready block takes: the theme (its own colours, else the Brand kit colour, else what the design shows)
    look() {
      let S = window.cesStyles && typeof window.cesStyles.blockLook === 'function' ? window.cesStyles.blockLook() : null;
      // a campaign email has no Design tab of its own: the Brand kit colour, else the defaults
      if (!S) {
        const brand = (window.ppsgenStylesL10n || {}).brand;
        S = brand && hexToRgb(brand.main) ? { theme: null, ownMain: false, brand, button: null, list: '' } : null;
      }
      const th = (S && S.theme) || { main: '#4f46e5', text: '#1f2937', bg: '#ffffff', radius: null };
      let main = hexToRgb(th.main) ? th.main : '#4f46e5';
      if (S && !S.ownMain && S.brand && hexToRgb(S.brand.main)) main = S.brand.main;
      const text = hexToRgb(th.text) ? th.text : '#1f2937';
      const bg = hexToRgb(th.bg) ? th.bg : '#ffffff';
      const r = th.radius == null || isNaN(th.radius) ? null : Math.max(0, parseInt(th.radius, 10));
      const soft = mix(main, bg, 0.88);
      // the main colour as text on its soft tint: darker (lighter on a dark design) until it reads well
      let ink = main;
      for (let w = 0.1; ratio(ink, soft) < 4.5 && w <= 0.9; w += 0.1) ink = mix(main, lum(bg) < 0.25 ? '#ffffff' : '#000000', w);
      const map = {
        main,
        onMain: onColor(main),
        mainHover: mix(main, '#000000', 0.12),
        ink,
        text,
        textSoft: mix(text, bg, 0.22),
        muted: mix(text, bg, 0.4),
        bg,
        soft,
        line: mix(text, bg, 0.84),
        r: String(r == null ? 14 : Math.min(r, 28)),
        rb: String(r == null ? 10 : Math.min(r, 999)),
      };
      const button = S && S.button ? S.button : null;
      const list = S ? String(S.list || '') : '';
      // the fonts this design already uses for its titles, texts and buttons
      const fonts = {};
      const ed = this.editor();
      Object.values((ed && ed.fieldOptionsMap) || {}).forEach((o) => {
        const ff = o && String(o.font_family || '');
        if (!ff || ff === 'Default') return;
        const k = o.field_type === 'title' ? 'title' : o.field_type === 'textarea' ? 'text' : o.field_type === 'button' ? 'button' : '';
        if (k && !fonts[k]) fonts[k] = ff;
      });
      return { map, button, list, fonts, sig: JSON.stringify([map, button, list, fonts]) };
    }

    // a ready block's elements in this look (still with the block's own keys)
    prepare(fields, look) {
      return fields.map((f) => {
        const o = {};
        Object.keys(f).forEach((k) => (o[k] = fill(f[k], look.map)));
        if (o._rb === 'btn' && look.button) Object.assign(o, look.button);
        if (o._rb === 'list' && !look.list && o._rb_html) o.html_textarea_content = o._rb_html;
        if (!o.font_family || o.font_family === 'Default') {
          const ff = o.field_type === 'title' ? look.fonts.title : o.field_type === 'textarea' ? look.fonts.text : o.field_type === 'button' ? look.fonts.button || look.fonts.text : '';
          if (ff) o.font_family = ff;
        }
        delete o._rb;
        delete o._rb_html;
        return o;
      });
    }

    // the editor's own defaults for a new element of this type, then the block's settings
    full(o, key) {
      const ed = this.editor();
      let base = {};
      try {
        if (typeof ed.createPredefinedOptions === 'function') {
          base = ed.createPredefinedOptions(key, o.field_type, typeof ed.getColSizes === 'function' ? ed.getColSizes(o.field_type) : undefined) || {};
        }
      } catch (e) {
        base = {};
      }
      return $.extend(true, {}, base, o);
    }

    fits(b) {
      return b.types.every((x) => this.allowed.has(x));
    }

    // ---- saving "My blocks"
    // the selected element, then everything inside it, parents before children
    subtree(rootKey) {
      const ed = this.editor();
      const out = [];
      const walk = (key) => {
        const o = ed.fieldOptionsMap[key];
        if (!o) return;
        out.push($.extend(true, {}, o));
        Object.values(ed.fieldOptionsMap)
          .filter((c) => c && c.parent_key === key)
          .sort((a, b) => (parseInt(a.order_index, 10) || 0) - (parseInt(b.order_index, 10) || 0))
          .forEach((c) => walk(c.field_key));
      };
      walk(rootKey);
      return out;
    }

    save() {
      const ed = this.editor();
      const key = ed.currentFieldKey;
      if (!key || !ed.fieldOptionsMap[key]) {
        this.notice(false, t('pick', 'Select an element first.'));
        return;
      }
      if (typeof ed.getOptionsFromForm === 'function') ed.fieldOptionsMap[key] = ed.getOptionsFromForm();
      const fields = this.subtree(key);
      const o = fields[0];
      // CES 2.3.0: no name prompt — the element's text (or its type) names it; the server adds " (2)" to a taken name;
      // the pencil in My blocks renames it
      const name = (String(o.button_text || o.title_text || '').replace(/<[^>]*>/g, '').trim() || t('t_' + o.field_type, o.field_type)).slice(0, 60);
      post({ action: 'saveBlock', name, kind: this.kind, fields: pack(JSON.stringify(fields)) }).done((res) => {
        this.notice(!!(res && res.success), (res && res.data && res.data.message) || t('error', 'Something went wrong. Try again.'));
        this.data = null;
      });
    }

    // the pencil on a card in My blocks: the name becomes a field in place (Enter or leaving it saves, Esc keeps it)
    rename(id, card) {
      const b = this.data && this.data.mine.find((x) => x.id === id);
      const nameEl = card && card.querySelector('.cesBlkName b');
      if (!b || !nameEl || card.querySelector('.cesBlkRenIn')) return;
      const input = document.createElement('input');
      input.type = 'text';
      input.className = 'cesBlkRenIn';
      input.maxLength = 80;
      input.value = b.name;
      input.setAttribute('aria-label', t('blockName', 'Block name'));
      nameEl.hidden = true;
      nameEl.after(input);
      let finished = false;
      const finish = (save) => {
        if (finished) return;
        finished = true;
        const name = input.value.trim();
        const show = (text) => {
          input.remove();
          nameEl.textContent = text;
          nameEl.hidden = false;
        };
        if (!save || !name || name === b.name) return show(b.name);
        show(name);
        post({ action: 'renameBlock', id, name })
          .done((res) => {
            if (res && res.success && res.data) {
              b.name = String(res.data.name || name);
              show(b.name);
            } else {
              show(b.name);
              this.notice(false, (res && res.data && res.data.message) || t('error', 'Something went wrong. Try again.'));
            }
          })
          .fail(() => {
            show(b.name);
            this.notice(false, t('error', 'Something went wrong. Try again.'));
          });
      };
      input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === 'Escape') {
          e.preventDefault();
          e.stopPropagation();
          finish(e.key === 'Enter');
        }
      });
      input.addEventListener('blur', () => finish(true));
      input.focus();
      input.select();
    }

    // ---- the window
    build() {
      const el = document.createElement('div');
      el.className = 'cesIconPick cesBlkPick';
      el.hidden = true;
      el.innerHTML = `<div class="cesIconPickBg"></div>
        <div class="cesIconPickBox" role="dialog" aria-modal="true" aria-label="${esc(t('blocksBtn', 'Blocks'))}">
          <div class="cesBlkTop">
            <div class="cesBlkTabs" role="tablist">
              <button type="button" role="tab" data-tab="ready" class="cesOn" aria-selected="true">${esc(t('ready', 'Ready blocks'))}</button>
              <button type="button" role="tab" data-tab="mine" aria-selected="false">${esc(t('blocks', 'My blocks'))}</button>
            </div>
            <button type="button" class="cesIconPickX" title="${esc(t('close', 'Close'))}" aria-label="${esc(t('close', 'Close'))}"><span class="dashicons dashicons-no-alt"></span></button>
          </div>
          <div class="cesIconPickHead"><span class="dashicons dashicons-search"></span>
            <input type="search" class="cesIconPickQ" placeholder="${esc(t('search', 'Search blocks…'))}" aria-label="${esc(t('search', 'Search blocks…'))}"></div>
          <div class="cesIconPickCats" role="toolbar"></div>
          <div class="cesIconPickBody"><div class="cesBlkGrid" role="list"></div><p class="cesBlkNote" hidden></p></div>
        </div>`;
      document.body.appendChild(el);
      this.el = el;
      // CES 2.3.0: forms have their own ready blocks too (groups of real fields)
      this.tab = 'ready';
      this.cat = '';
      const q = el.querySelector('.cesIconPickQ');
      let tm = 0;
      q.addEventListener('input', () => {
        clearTimeout(tm);
        tm = setTimeout(() => this.paint(), 120);
      });
      el.addEventListener('click', (e) => {
        if (e.target.closest('.cesIconPickX') || e.target.classList.contains('cesIconPickBg')) return this.close();
        const tab = e.target.closest('.cesBlkTabs [data-tab]');
        if (tab) {
          this.tab = tab.dataset.tab;
          this.cat = '';
          el.querySelectorAll('.cesBlkTabs [data-tab]').forEach((b) => {
            b.classList.toggle('cesOn', b === tab);
            b.setAttribute('aria-selected', b === tab ? 'true' : 'false');
          });
          return this.paint();
        }
        const cat = e.target.closest('.cesIconPickCats [data-cat]');
        if (cat) {
          this.cat = cat.dataset.cat;
          return this.paint();
        }
        const del = e.target.closest('[data-del]');
        if (del) return this.remove(parseInt(del.dataset.del, 10));
        const ren = e.target.closest('[data-ren]');
        if (ren) return this.rename(parseInt(ren.dataset.ren, 10), ren.closest('.cesBlkCard'));
        if (e.target.closest('.cesBlkRenIn')) return;
        const card = e.target.closest('.cesBlkCard');
        if (card && e.target.closest('.cesBlkShot, .cesBlkIns') && !card.classList.contains('cesBlkLocked')) this.insertCard(card);
      });
      el.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          e.preventDefault();
          this.close();
        } else if (e.key === 'Tab') {
          const f = [...el.querySelectorAll('button, input')].filter((x) => x.offsetParent !== null && !x.disabled);
          if (!f.length) return;
          if (e.shiftKey && document.activeElement === f[0]) {
            e.preventDefault();
            f[f.length - 1].focus();
          } else if (!e.shiftKey && document.activeElement === f[f.length - 1]) {
            e.preventDefault();
            f[0].focus();
          }
        }
      });
      this.seen = window.IntersectionObserver
        ? new IntersectionObserver(
            (ents) =>
              ents.forEach((x) => {
                if (!x.isIntersecting) return;
                this.seen.unobserve(x.target);
                this.want(x.target);
              }),
            { root: el.querySelector('.cesIconPickBody'), rootMargin: '200px 0px' }
          )
        : null;
    }

    open() {
      if (!this.el) this.build();
      this.lastFocus = document.activeElement;
      this.el.hidden = false;
      document.documentElement.classList.add('cesIconPickOpen');
      this.el.querySelector('.cesIconPickQ').value = '';
      this.cat = '';
      this.lookNow = this.look();
      if (this.data) {
        this.paint();
      } else {
        this.el.querySelector('.cesBlkGrid').innerHTML = `<p class="cesBlkNote">${esc(t('loading', 'Loading…'))}</p>`;
        post({ action: 'getBlocks' })
          .done((res) => {
            const d = (res && res.success && res.data) || {};
            const ready = d.ready || {};
            this.data = { mine: d.blocks || [], ready: ready[this.kind] || [], cats: ready.cats || {} };
            this.paint();
          })
          .fail(() => (this.el.querySelector('.cesBlkGrid').innerHTML = `<p class="cesBlkNote">${esc(t('error', 'Something went wrong. Try again.'))}</p>`));
      }
      setTimeout(() => this.el.querySelector('.cesIconPickQ').focus(), 30);
    }

    close() {
      if (!this.el) return;
      this.el.hidden = true;
      document.documentElement.classList.remove('cesIconPickOpen');
      if (this.lastFocus && this.lastFocus.focus) this.lastFocus.focus();
    }

    items() {
      if (!this.data) return [];
      if (this.tab === 'mine') {
        // a block belongs to the builder it was saved in (popup, form, email); older ones have no kind: popups / emails
        return this.data.mine.filter((b) => (b.kind ? b.kind === this.kind : this.kind !== 'form') && this.fits(b)).map((b) => ({ ...b, key: 'm' + b.id, mine: true }));
      }
      // ready blocks this builder can draw; one with a PRO element stays in the list, locked, while PRO is off
      // a PRO feature block (unique coupon, cart items) stays in the list, locked, on Free (CES 2.3.0)
      const noPro = document.body.classList.contains('cesNoPro');
      // a form block is fields by contact-field slug (made on insert when the site has none): only PRO ones lock
      if (this.kind === 'form') return this.data.ready.map((b) => ({ ...b, key: 'r' + b.id, locked: !!b.pro && noPro }));
      return this.data.ready.filter((b) => b.types.every((x) => this.known.has(x) || (b.pro && x === 'timer'))).map((b) => ({ ...b, key: 'r' + b.id, locked: !this.fits(b) || (b.pro && !!b.feature && noPro) }));
    }

    paint() {
      if (!this.data) return;
      const el = this.el;
      const all = this.items();
      const cats = el.querySelector('.cesIconPickCats');
      if (this.tab === 'ready') {
        const used = [...new Set(all.map((b) => b.cat))];
        cats.hidden = false;
        cats.innerHTML = `<button type="button" data-cat="" class="${this.cat ? '' : 'cesOn'}">${esc(t('all', 'All'))}</button>` + used.map((c) => `<button type="button" data-cat="${esc(c)}" class="${this.cat === c ? 'cesOn' : ''}">${esc(this.data.cats[c] || c)}</button>`).join('');
      } else {
        cats.hidden = true;
      }
      const q = el.querySelector('.cesIconPickQ').value.trim().toLowerCase();
      const words = q ? q.split(/\s+/) : [];
      const list = all.filter((b) => (!this.cat || this.tab !== 'ready' || b.cat === this.cat) && words.every((w) => (b.name + ' ' + (b.kw || '') + ' ' + ((this.data.cats || {})[b.cat] || '')).toLowerCase().includes(w)));
      const grid = el.querySelector('.cesBlkGrid');
      const note = el.querySelector('.cesBlkNote');
      grid.innerHTML = list
        .map(
          (b) => `<div class="cesBlkCard${b.locked ? ' cesBlkLocked' : ''}" role="listitem" data-key="${esc(b.key)}">
            <button type="button" class="cesBlkShot" ${b.locked ? `data-ces-pro="${esc(b.feature || 'countdown')}"` : ''} aria-label="${esc(t('insert', 'Insert') + ': ' + b.name)}"><span class="cesBlkFrame"></span><span class="cesBlkSpin" aria-hidden="true"></span></button>
            <div class="cesBlkFoot"><span class="cesBlkName"><b>${esc(b.name)}</b>${b.mine ? `<small>${b.count} ${esc(b.count === 1 ? t('element', 'element') : t('elements', 'elements'))}</small>` : `<small>${esc(this.data.cats[b.cat] || '')}</small>`}</span>
              ${b.locked ? `<button type="button" class="cesProChip" data-ces-pro="${esc(b.feature || 'countdown')}" title="${esc(t('proNote', 'Needs CES PRO'))}">PRO</button>` : `<button type="button" class="cesBlkIns">${esc(t('insert', 'Insert'))}</button>`}
              ${b.mine ? `<button type="button" class="cesBlkDel cesBlkRen" data-ren="${b.id}" title="${esc(t('rename', 'Rename'))}" aria-label="${esc(t('rename', 'Rename') + ': ' + b.name)}"><span class="dashicons dashicons-edit"></span></button>` : ''}
              ${b.mine ? `<button type="button" class="cesBlkDel" data-del="${b.id}" title="${esc(t('del', 'Delete'))}" aria-label="${esc(t('del', 'Delete') + ': ' + b.name)}"><span class="dashicons dashicons-trash"></span></button>` : ''}
            </div></div>`
        )
        .join('');
      this.byKey = {};
      list.forEach((b) => (this.byKey[b.key] = b));
      note.hidden = list.length > 0;
      note.textContent = this.tab === 'mine' && !all.length ? t('empty', 'No blocks yet. Select an element and press Save as block.') : t('nothing', 'Nothing found. Try another word.');
      grid.querySelectorAll('.cesBlkCard').forEach((c) => (this.seen ? this.seen.observe(c) : this.want(c)));
    }

    // ---- previews: the editor's own preview request with this popup's / email's design and only the block
    fieldsFor(b, look) {
      if (!b.mine && this.kind === 'form') return this.formFields(b, null);
      return b.mine ? b.fields.map((f) => $.extend(true, {}, f)) : this.prepare(b.fields, look).map((o) => this.full(o, o.field_key));
    }

    want(card) {
      const b = this.byKey && this.byKey[card.dataset.key];
      if (!b) return;
      const look = this.lookNow || this.look();
      const ck = b.key + '|' + look.sig;
      if (this.cache[ck]) return this.show(card, this.cache[ck], b);
      this.queue.push({ card, b, ck, look });
      this.pump();
    }

    pump() {
      while (this.busy < 2 && this.queue.length) {
        const job = this.queue.shift();
        if (!job.card.isConnected) continue;
        this.busy++;
        this.request(this.fieldsFor(job.b, job.look))
          .then((html) => {
            if (html) {
              this.cache[job.ck] = html;
              if (job.card.isConnected) this.show(job.card, html, job.b);
            } else if (job.card.isConnected) job.card.classList.add('cesBlkNoPrev');
          })
          .always(() => {
            this.busy--;
            this.pump();
          });
      }
    }

    request(fields) {
      const ed = this.editor();
      const part = this.part;
      // where the builder's own preview sends the elements
      const prefix = part === 'chain' ? 'data[fields]' : `data[${part}][fields]`;
      const asParts = part === 'popup' || part === 'form';
      const data = {};
      const normal = {};
      $(ed.form)
        .serializeArray()
        .forEach(({ name, value }) => {
          if (name.indexOf('data[') !== 0) {
            if (['plugin', 'obj_id', 'nonce_code'].includes(name)) normal[name] = value;
            return;
          }
          if (name.indexOf('[fields]') !== -1 || /\[custom_js\]$/.test(name)) return;
          if (name.slice(-2) === '[]') {
            const c = name.slice(0, -2);
            if (!data[c]) data[c] = [];
            if (value !== '') data[c].push(value);
          } else data[name] = value;
        });
      if (part === 'popup') {
        // the Custom CSS as it is in its code editor now
        if (typeof ed.syncCustomCodeEditors === 'function') {
          try {
            ed.syncCustomCodeEditors();
          } catch (e) {}
        }
        $(ed.form)
          .find('textarea[name="data[popup][settings][custom_css]"]')
          .each(function () {
            data[this.name] = $(this).val() || '';
          });
      }
      fields.forEach((f) => {
        const serialized = typeof ed.serializeNested === 'function' ? ed.serializeNested(f, `${prefix}[${f.field_key}]`) : $.param({ [`${prefix}[${f.field_key}]`]: f });
        String(serialized)
          .replace(/^&/, '')
          .split('&')
          .forEach((pair) => {
            if (!pair) return;
            const i = pair.indexOf('=');
            const name = i === -1 ? pair : pair.slice(0, i);
            const value = decodeURIComponent(i === -1 ? '' : pair.slice(i + 1));
            if (name.slice(-2) === '[]') {
              const c = name.slice(0, -2);
              if (!data[c]) data[c] = [];
              if (value !== '') data[c].push(value);
            } else data[name] = value;
          });
      });
      const base = Object.assign({}, normal, {
        plugin: 'ppsgen',
        mod: part === 'popup' ? window.ppsgenPopupController || 'popup' : part === 'form' ? window.ppsgenFormController || 'form' : window.ppsgenEcaController || 'eca',
        action: asParts ? 'renderPreview' : part === 'chain' ? 'renderChainPreview' : 'renderTemplatePreview',
        nonce_code: (window.ppsgenAjax && ppsgenAjax.nonce) || '',
      });
      // a campaign email is shown in its email template
      if (part === 'chain') base.template_id = $('[name="data[chain][options][template_id]"]').val() || '';
      const payload = typeof window.ppsgenBuildPayloadData === 'function' ? window.ppsgenBuildPayloadData(base, pack(JSON.stringify(data))) : Object.assign(base, { data: pack(JSON.stringify(data)) });
      return $.post(ajaxurl, payload).then((res) => {
        if (!res || !res.success || !res.data) return '';
        // no video players in the cards: frames keep their box, not their address
        const still = (h) => String(h || '').replace(/(<iframe\b[^>]*?)\ssrc=/gi, '$1 data-ces-src=');
        if (!asParts) return still(res.data.preview);
        const d = res.data;
        const frameCss = part === 'form' ? 'html,body{margin:0;background:transparent}body{padding:16px;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}a,button,input{pointer-events:none!important}' : POPUP_FRAME_CSS;
        return `<!doctype html><html><head><meta charset="utf-8">${(d.styles || []).map((src) => `<link rel="stylesheet" href="${esc(src)}">`).join('')}<style>${d.css || ''}</style><style>${frameCss}</style></head><body>${still(d.preview)}${(d.scripts || []).map((src) => `<script src="${esc(src)}"></script>`).join('')}${d.inline_scripts || ''}</body></html>`;
      });
    }

    show(card, html, b) {
      const box = card.querySelector('.cesBlkFrame');
      if (!box || box.dataset.done) return;
      box.dataset.done = '1';
      const W = FRAME_W[this.kind];
      const f = document.createElement('iframe');
      f.setAttribute('tabindex', '-1');
      f.setAttribute('aria-hidden', 'true');
      f.setAttribute('title', '');
      f.style.width = W + 'px';
      f.style.height = '900px';
      box.appendChild(f);
      const rootKey = b.fields[0] && b.fields[0].field_key;
      const fit = () => {
        let doc;
        try {
          doc = f.contentDocument;
        } catch (e) {
          return;
        }
        if (!doc || !doc.body) return;
        // tall enough for the whole thing
        const need = Math.max(900, doc.documentElement.scrollHeight || 0);
        if (parseFloat(f.style.height) < need) f.style.height = need + 'px';
        // the block itself with a little of the popup / email around it
        const node = (rootKey && doc.querySelector(`[data-fkey="${rootKey}"], .f_${rootKey}_wrapper`)) || doc.querySelector('.ppsgenPopup, form.ppsgenForm') || doc.body;
        const host = doc.querySelector('.ppsgenPopup, form.ppsgenForm') || doc.body;
        const r = node.getBoundingClientRect();
        const h = host.getBoundingClientRect();
        if (!r.width || !r.height) return;
        const padX = 18;
        const padY = 16;
        const x0 = Math.max(h.left, r.left - padX);
        const x1 = Math.min(h.right || r.right + padX, r.right + padX);
        const y0 = Math.max(h.top, r.top - padY);
        const y1 = Math.min(Math.max(h.bottom, r.bottom), r.bottom + padY);
        const cw = box.clientWidth || 260;
        const ch = parseFloat(getComputedStyle(box).maxHeight) || 200;
        const s = Math.min(1, cw / (x1 - x0), ch / (y1 - y0));
        f.style.transform = `scale(${s}) translate(${-x0}px, ${-y0}px)`;
        // only that part: nothing of the page around a narrow popup
        f.style.clipPath = `inset(${y0}px ${Math.max(0, W - x1)}px ${Math.max(0, parseFloat(f.style.height) - y1)}px ${x0}px)`;
        box.style.height = Math.ceil((y1 - y0) * s) + 'px';
        f.style.left = Math.max(0, Math.round((cw - (x1 - x0) * s) / 2)) + 'px';
        card.classList.add('cesBlkReady');
      };
      const write = typeof window.ppsgenFrameWrite === 'function' ? window.ppsgenFrameWrite : (fr, h, done) => {
        const d = fr.contentDocument;
        d.open();
        d.write(h);
        d.close();
        if (done) done(d);
      };
      write(f, html, () => {
        try {
          f.contentWindow.addEventListener('load', fit);
        } catch (e) {}
        [150, 600, 1400, 3000].forEach((ms) => setTimeout(fit, ms));
      });
    }

    // ---- inserting
    insertCard(card) {
      const b = this.byKey && this.byKey[card.dataset.key];
      if (!b) return;
      if (b.mine) return this.insert(b.fields.map((f) => $.extend(true, {}, f)));
      if (this.kind === 'form') return this.insertReadyForm(b, card);
      const look = this.look();
      this.insert(this.prepare(b.fields, look), true);
    }

    // a form block's fields as the builder makes them: its new-field defaults (with the style's look), the site's
    // contact field (id, type, settings) when known, then the block's label, placeholder, required and sizes
    formFields(b, site) {
      const ed = this.editor();
      const out = [];
      b.fields.forEach((f, i) => {
        const slug = String(f.field_slug || '');
        const m = slug && site ? site[slug] : null;
        if (slug && site && !m) return;
        const type = m ? m.type : String(f.field_type);
        const key = 'rf' + (i + 1);
        const sizes = typeof ed.getColSizes === 'function' ? ed.getColSizes(type) : { colMob: 12, colTab: 12, colPc: 12, showMob: true, showTab: true, showPc: true };
        let o = typeof ed.createPredefinedOptions === 'function' ? ed.createPredefinedOptions(key, type, m ? m.id : 0, slug, m ? m.label : f.label || '', sizes) : { field_key: key, field_type: type };
        if (!slug && window.ppsgenApplyDefaultText) window.ppsgenApplyDefaultText(o, type);
        if (m) o = $.extend(o, m.settings || {});
        const own = $.extend(true, {}, f);
        // on insert the site's own field gives the choices; the card's preview uses the block's
        if (m) delete own.options;
        o = $.extend(o, own, { field_key: key, field_type: type });
        if (m) $.extend(o, { field_id: m.id, field_label: m.label });
        out.push(o);
      });
      return out;
    }

    // a ready form block: the site makes the contact fields it has not got yet, then the fields go in like the
    // builder's own (a field already in the form and a second submit button are left out)
    insertReadyForm(b, card) {
      if (card) card.classList.add('cesBlkBusy');
      post({ action: 'ensureReadyFormFields', id: b.id })
        .done((res) => {
          if (!res || !res.success || !res.data) {
            this.notice(false, (res && res.data && res.data.message) || t('error', 'Something went wrong. Try again.'));
            return;
          }
          const site = res.data.fields || {};
          // fields made just now join the Contact Field list, so the form knows them (and marks them used)
          const $list = $('.ppsgenCfbAddContactFieldList');
          Object.keys(site).forEach((slug) => {
            const m = site[slug];
            if ($list.find(`option[data-field-id="${m.id}"]`).length) return;
            const $o = $('<option>').attr({ 'data-field-label': m.label, 'data-field-type': m.type, 'data-field-id': m.id, 'data-field-slug': slug, value: m.id }).text(`${m.id} - ${m.type} - ${slug} - ${m.label}`);
            $list.append($o);
          });
          this.insert(this.formFields(b, site));
        })
        .fail(() => this.notice(false, t('error', 'Something went wrong. Try again.')))
        .always(() => card && card.classList.remove('cesBlkBusy'));
    }

    // where the block goes, by the builder's rules (emails: rows at the top, columns in rows, the rest in columns): into
    // the selected container, or right after the selected element (an email row: after the selected row), else at the end
    target(rootType) {
      const ed = this.editor();
      const sel = this.sel;
      const innerSel = this.innerSel;
      const $cur = ed.currentFieldKey ? ed.fieldsContainer.find(`${sel}[data-field-key="${ed.currentFieldKey}"]`).first() : $();
      const typeOf = ($el) => String($el.data('field-type') || '');
      const inner = ($el) => ($el.length ? $el.children(innerSel).first() : $());
      if (this.kind === 'form') {
        return $cur.length ? { $c: $cur.parent(), parent: '', $after: $cur } : { $c: ed.fieldsContainer, parent: '' };
      }
      if (this.kind === 'popup') {
        if ($cur.length && (ed.parentTypes || []).includes(typeOf($cur))) return { $c: inner($cur), parent: ed.currentFieldKey };
        if ($cur.length) {
          const o = ed.fieldOptionsMap[ed.currentFieldKey] || {};
          return { $c: $cur.parent(), parent: String(o.parent_key || ''), $after: $cur };
        }
        return { $c: ed.fieldsContainer, parent: '' };
      }
      if (rootType === 'row') {
        // the selected element's top-level row
        const $row = $cur.length ? $cur.parents().addBack().filter((_, x) => $(x).is(sel) && $(x).parent().is(ed.fieldsContainer)).first() : $();
        return $row.length ? { $c: ed.fieldsContainer, parent: '', $after: $row } : { $c: ed.fieldsContainer, parent: '' };
      }
      const want = rootType === 'column' ? 'row' : 'column';
      let $box = $cur.length ? (typeOf($cur) === want ? $cur : $cur.closest(`${sel}.${this.typeCls}${want}`)) : $();
      if (!$box.length) $box = ed.fieldsContainer.find(`${sel}.${this.typeCls}${want}`).first();
      if (!$box.length) return null;
      return { $c: inner($box), parent: String($box.data('field-key') || '') };
    }

    insert(fields, withDefaults) {
      const ed = this.editor();
      if (!fields || !fields.length) return;
      if (ed.currentFieldKey && typeof ed.getOptionsFromForm === 'function') ed.fieldOptionsMap[ed.currentFieldKey] = ed.getOptionsFromForm();
      const dest = this.target(fields[0].field_type);
      if (!dest || !dest.$c.length) {
        this.notice(false, t('noPlace', 'Add a row and a column first, then insert the block.'));
        return;
      }
      const sel = this.sel;
      const innerSel = this.innerSel;
      if (this.kind === 'form') return this.insertForm(fields, dest);
      const keys = {};
      fields.forEach((f) => (keys[f.field_key] = ed.generateUniqueFieldKey()));
      fields.forEach((f, i) => {
        const key = keys[f.field_key];
        const type = String(f.field_type);
        let o = $.extend(true, {}, f, { field_key: key, parent_key: i === 0 ? dest.parent : keys[f.parent_key] || dest.parent });
        if (withDefaults) o = this.full(o, key);
        const attr = `data-field-type="${ed.sanitizeAttr ? ed.sanitizeAttr(type) : encodeURIComponent(type)}" data-field-key="${ed.sanitizeAttr ? ed.sanitizeAttr(key) : encodeURIComponent(key)}"`;
        const html = ed.createFieldHtml(key, type, attr);
        if (i === 0 && dest.$after && dest.$after.length) {
          dest.$after.after(html);
        } else {
          const $box = i === 0 ? dest.$c : ed.fieldsContainer.find(`${sel}[data-field-key="${o.parent_key}"]`).first().children(innerSel).first();
          ($box.length ? $box : dest.$c).append(html);
        }
        if ((ed.parentTypes || []).includes(type) && typeof ed.initSortableForContainer === 'function') {
          const $in = ed.fieldsContainer.find(`${sel}[data-field-key="${key}"]`).first().children(innerSel).first();
          if ($in.length) ed.initSortableForContainer($in);
        }
        ed.fieldOptionsMap[key] = o;
      });
      const rootKey = keys[fields[0].field_key];
      if (typeof ed.calculateFieldOrder === 'function') ed.calculateFieldOrder();
      if (typeof ed.recalcScreenFieldCols === 'function') ed.recalcScreenFieldCols();
      if (typeof ed.checkFieldListBtnToggle === 'function') ed.checkFieldListBtnToggle();
      // open the inserted block's first element
      ed.fieldsContainer.find(`${sel}[data-field-key="${rootKey}"]`).first().trigger('click');
      $(document).trigger('ppsgenFieldsChanged');
      if (window.ppsgenLivePreview) {
        window.ppsgenLivePreview.signature = null;
        window.ppsgenLivePreview.tick(false);
      }
      this.close();
      this.notice(true, t('inserted', 'Block inserted. Save to keep it.'));
    }

    // A form is one flat list: a contact field (field_id) and every field except titles, texts, dividers and spacers
    // can be in it once — those already there are left out, and the form's lists mark the added ones as used
    insertForm(fields, dest) {
      const ed = this.editor();
      const MANY = ['divider', 'description', 'title', 'empty'];
      const opts = () => $('.ppsgenCfbAddFieldList option').get();
      const used = (f) => {
        const id = parseInt(f.field_id || 0, 10);
        if (id > 0) return ed.fieldsContainer.find(`${this.sel}[data-field-id="${id}"]`).length > 0 || !opts().some((o) => parseInt($(o).data('field-id') || 0, 10) === id);
        return !MANY.includes(String(f.field_type)) && ed.fieldsContainer.find(`${this.sel}[data-field-type="${f.field_type}"]`).length > 0;
      };
      const skipped = [];
      let $last = dest.$after && dest.$after.length ? dest.$after : null;
      // nothing selected: the fields go above the form's submit button (not under it)
      const $submit = $last ? $() : ed.fieldsContainer.find(`${this.sel}[data-field-type="submit"]`).first();
      let first = '';
      fields.forEach((f) => {
        if (used(f)) {
          skipped.push(String(f.field_label || f.field_slug || f.field_type));
          return;
        }
        const key = ed.generateUniqueFieldKey();
        const type = String(f.field_type);
        const o = $.extend(true, {}, f, { field_key: key, parent_key: '' });
        const a = (v) => (ed.sanitizeAttr ? ed.sanitizeAttr(String(v == null ? '' : v)) : encodeURIComponent(String(v == null ? '' : v)));
        const attr = `data-field-type="${a(type)}" data-field-id="${a(o.field_id || 0)}" data-field-slug="${a(o.field_slug || '')}" data-field-label="${a(o.field_label || '')}"`;
        const html = ed.createFieldHtml(key, type, String(o.field_slug || ''), attr);
        if ($last) $last.after(html);
        else if ($submit.length) $submit.before(html);
        else ed.fieldsContainer.append(html);
        $last = ed.fieldsContainer.find(`${this.sel}[data-field-key="${key}"]`).first();
        ed.fieldOptionsMap[key] = o;
        if (!first) first = key;
        // the field's entry in the add lists is used now
        if (!MANY.includes(type)) {
          opts().forEach((op) => {
            const $op = $(op);
            const id = parseInt(o.field_id || 0, 10);
            if ((id > 0 && parseInt($op.data('field-id') || 0, 10) === id) || (!(id > 0) && String($op.data('field-type') || '') === type && !($op.data('field-id') > 0))) $op.prop('disabled', true);
          });
        }
      });
      if (!first) {
        this.notice(false, t('formHas', 'This form already has every field of this block.'));
        return;
      }
      if (typeof ed.calculateFieldOrder === 'function') ed.calculateFieldOrder();
      if (typeof ed.recalcScreenFieldCols === 'function') ed.recalcScreenFieldCols();
      if (typeof ed.checkContactFieldListBtnToggle === 'function') ed.checkContactFieldListBtnToggle();
      ed.fieldsContainer.find(`${this.sel}[data-field-key="${first}"]`).first().trigger('click');
      $(document).trigger('ppsgenFieldsChanged');
      if (window.ppsgenLivePreview) {
        window.ppsgenLivePreview.signature = null;
        window.ppsgenLivePreview.tick(false);
      }
      this.close();
      this.notice(true, skipped.length ? t('insertedSkip', 'Block inserted. Already in this form, left out:') + ' ' + skipped.join(', ') : t('inserted', 'Block inserted. Save to keep it.'));
    }

    remove(id) {
      if (!window.confirm(t('confirmDel', 'Delete this block? Popups and emails that use a copy keep it.'))) return;
      post({ action: 'deleteBlock', id }).done(() => {
        if (this.data) this.data.mine = this.data.mine.filter((x) => x.id !== id);
        this.paint();
      });
    }
  }

  $(function () {
    if (!document.body.classList.contains('ppsgen-ui')) return;
    setTimeout(() => {
      window.cesBlocks = new Blocks();
      window.cesBlocks.init();
    }, 1000);
  });
})(window.jQuery);
