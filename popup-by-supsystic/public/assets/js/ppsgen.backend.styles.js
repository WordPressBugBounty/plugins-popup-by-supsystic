/*
 * CES 2.4 Design tab: two modes. "Styles" = ready sets (theme, close button, buttons, lists); "Fine-tuning" = every
 * field as before. A style is only a set of values for the fields that already exist (plus a few new keys that
 * remember the choice: ces_theme_*, ces_close_style, ces_button_style, ces_list_style). Nothing changes until the owner
 * picks something; new buttons take the chosen button style and theme. Colours come from the theme (built on the
 * colour palettes of ppsgen.backend.palettes.js).
 */
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenStylesL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);

  const EDITORS = {
    popup: { prefix: 'data[popup][design]', close: true, lists: true, elements: true, radius: ['popup_border_radius'], font: ['popup_font_family'] },
    form: { prefix: 'data[form][design]', close: false, lists: false, elements: false, radius: ['form_border_radius', 'finput_border_radius', 'submit_border_radius'], font: ['form_font_family'] },
    template: { prefix: 'data[template][design]', close: false, lists: false, elements: true, radius: [], font: ['template_font_family'] },
  };

  // ---- colours ----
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
  // CES 2.3.0: a colour with its alpha ([r, g, b, a]); hexToRgb() drops the alpha, so a transparent rgba(0,0,0,0)
  // background (forms inside popups) read as black
  function parseColor(c) {
    c = String(c || '').trim().toLowerCase();
    if (c === 'transparent') return [0, 0, 0, 0];
    let m = c.match(/^#([0-9a-f]{3,8})$/i);
    if (m) {
      let h = m[1];
      if (h.length < 6) h = h.split('').map((x) => x + x).join('');
      return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16), h.length === 8 ? parseInt(h.slice(6, 8), 16) / 255 : 1];
    }
    m = c.match(/^rgba?\(\s*([\d.]+)[ ,]+([\d.]+)[ ,]+([\d.]+)(?:\s*[ ,/]\s*([\d.]+%?))?/i);
    if (!m) return null;
    const a = m[4] === undefined ? 1 : m[4].slice(-1) === '%' ? parseFloat(m[4]) / 100 : parseFloat(m[4]);
    return [+m[1], +m[2], +m[3], isNaN(a) ? 1 : a];
  }
  // a colour that really covers what is under it ('' for a transparent one)
  const solidColor = (c) => {
    const p = parseColor(c);
    return p && p[3] >= 0.6 ? hex(p.slice(0, 3)) : '';
  };
  const mix = (a, b, w) => {
    const x = hexToRgb(a) || [0, 0, 0];
    const y = hexToRgb(b) || [255, 255, 255];
    return hex(x.map((v, i) => v * (1 - w) + y[i] * w));
  };
  const rgba = (c, a) => {
    const x = hexToRgb(c) || [0, 0, 0];
    return `rgba(${x[0]},${x[1]},${x[2]},${a})`;
  };
  const lum = (c) => {
    const x = (hexToRgb(c) || [0, 0, 0]).map((v) => {
      v /= 255;
      return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * x[0] + 0.7152 * x[1] + 0.0722 * x[2];
  };
  const onColor = (c) => (lum(c) > 0.45 ? '#111827' : '#ffffff');

  // The full palette (roles of ppsgen.backend.palettes.js) from the four theme colours
  function paletteFrom(th) {
    const dark = lum(th.bg) < 0.25;
    return {
      id: 'custom',
      name: t('yourColours', 'Your colours'),
      bg: mix(th.bg, th.main, dark ? 0.1 : 0.06),
      surface: th.bg,
      heading: th.text,
      text: mix(th.text, th.bg, 0.15),
      muted: mix(th.text, th.bg, 0.5),
      border: mix(th.text, th.bg, 0.85),
      accent: th.main,
      accentHover: mix(th.main, dark ? '#ffffff' : '#000000', 0.15),
      accentText: onColor(th.main),
      input: dark ? mix(th.bg, '#ffffff', 0.06) : th.bg,
      error: '#dc2626',
      overlay: rgba(dark ? '#000000' : th.text, 0.55),
      shadow: rgba(dark ? '#000000' : th.text, 0.14),
    };
  }

  // B219: the starter of a popup / form made from scratch draws its colours the same way
  window.ppsgenPaletteFrom = paletteFrom;

  // ---- close buttons: 16 looks, always inside the card corner ----
  const CLOSES = [
    (th) => ({ style: 'circle', bg: 'transparent', icon: th.text, size: 28, iconSize: 14, border: 0, pos: 10 }),
    (th) => ({ style: 'circle', bg: rgba(th.text, 0.08), icon: th.text, size: 30, iconSize: 13, border: 0, pos: 10 }),
    (th) => ({ style: 'circle', bg: th.main, icon: onColor(th.main), size: 30, iconSize: 13, border: 0, pos: 10 }),
    (th) => ({ style: 'circle', bg: th.text, icon: th.bg, size: 30, iconSize: 13, border: 0, pos: 10 }),
    (th) => ({ style: 'circle', bg: th.bg, icon: th.text, size: 30, iconSize: 13, border: 1.5, borderColor: mix(th.text, th.bg, 0.75), pos: 10 }),
    (th) => ({ style: 'rounded', bg: rgba(th.text, 0.08), icon: th.text, size: 30, iconSize: 13, border: 0, pos: 10 }),
    (th) => ({ style: 'rounded', bg: th.main, icon: onColor(th.main), size: 30, iconSize: 13, border: 0, pos: 10 }),
    (th) => ({ style: 'square', bg: th.text, icon: th.bg, size: 30, iconSize: 13, border: 0, pos: 0 }),
    (th) => ({ style: 'square', bg: 'transparent', icon: th.text, size: 36, iconSize: 18, border: 0, pos: 4 }),
    (th) => ({ style: 'circle', bg: rgba(th.main, 0.12), icon: th.main, size: 30, iconSize: 13, border: 0, pos: 10 }),
    (th) => ({ style: 'circle', bg: 'transparent', icon: th.main, size: 30, iconSize: 13, border: 2, borderColor: th.main, pos: 10 }),
    (th) => ({ style: 'circle', bg: '#ffffff', icon: '#111827', size: 32, iconSize: 13, border: 0, pos: 10, shadow: 1 }),
    (th) => ({ style: 'rounded', bg: 'transparent', icon: th.text, size: 30, iconSize: 13, border: 1, borderColor: mix(th.text, th.bg, 0.7), pos: 10 }),
    (th) => ({ style: 'circle', bg: rgba('#000000', 0.45), icon: '#ffffff', size: 30, iconSize: 13, border: 0, pos: 10 }),
    (th) => ({ style: 'circle', bg: 'transparent', icon: mix(th.text, th.bg, 0.45), size: 24, iconSize: 11, border: 0, pos: 8 }),
    (th) => ({ style: 'rounded', bg: th.main, icon: onColor(th.main), size: 36, iconSize: 15, border: 0, pos: 12, shadow: 1 }),
  ];

  function closeFields(c, th) {
    const hoverBg = c.bg === 'transparent' ? rgba(th.text, 0.08) : mix(c.bg.startsWith('rgba') ? th.text : c.bg, th.bg, 0.15);
    return {
      popup_close_style: c.style,
      popup_close_bg_size: String(c.size),
      popup_close_icon_size: String(c.iconSize),
      popup_close_icon_color: c.icon,
      popup_close_icon_color_hover: c.bg === 'transparent' ? th.main : c.icon,
      popup_close_bg_color: c.bg,
      popup_close_bg_color_hover: c.bg === 'transparent' ? hoverBg : c.bg.startsWith('rgba') ? rgba(th.text, 0.14) : mix(c.bg, '#000000', 0.12),
      popup_close_position_top: String(c.pos),
      popup_close_position_right: String(c.pos),
      popup_close_border: String(c.border || 0),
      popup_close_border_unit: 'px',
      popup_close_border_style: c.border ? 'solid' : 'none',
      popup_close_border_color: c.borderColor || 'transparent',
      popup_close_border_color_hover: c.borderColor || 'transparent',
      popup_close_shadow: c.shadow ? '1' : '',
      // counted from the card's edges (modules/popup/tpl/view.php prints the button as the card's own child)
      popup_close_corner: '1',
    };
  }

  // ---- buttons: 20 looks ----
  const BUTTONS = [
    { n: 'Solid', bg: 'main', fg: 'on', r: 10, py: 12, px: 22, w: 600 },
    { n: 'Pill', bg: 'main', fg: 'on', r: 999, py: 12, px: 26, w: 600 },
    { n: 'Square', bg: 'main', fg: 'on', r: 0, py: 12, px: 22, w: 600 },
    { n: 'Outline', bg: 'none', fg: 'main', border: 'main', r: 10, py: 11, px: 22, w: 600 },
    { n: 'Outline pill', bg: 'none', fg: 'main', border: 'main', r: 999, py: 11, px: 24, w: 600 },
    { n: 'Soft', bg: 'soft', fg: 'main', r: 10, py: 12, px: 22, w: 600 },
    { n: 'Soft pill', bg: 'soft', fg: 'main', r: 999, py: 12, px: 24, w: 600 },
    { n: 'Shadow', bg: 'main', fg: 'on', r: 10, py: 12, px: 22, w: 600, shadow: [0, 8, 20, -6] },
    { n: 'Lifted pill', bg: 'main', fg: 'on', r: 999, py: 13, px: 26, w: 700, shadow: [0, 10, 24, -8] },
    { n: 'Block', bg: 'main', fg: 'on', r: 10, py: 14, px: 22, w: 700, full: true },
    { n: 'Block pill', bg: 'main', fg: 'on', r: 999, py: 14, px: 22, w: 700, full: true },
    { n: 'Dark', bg: 'text', fg: 'bg', r: 10, py: 12, px: 22, w: 600 },
    { n: 'Dark pill', bg: 'text', fg: 'bg', r: 999, py: 12, px: 24, w: 600 },
    { n: 'Light', bg: 'bg', fg: 'text', border: 'line', r: 10, py: 11, px: 22, w: 600 },
    { n: 'Ghost', bg: 'none', fg: 'main', r: 8, py: 10, px: 12, w: 700 },
    { n: 'Link', bg: 'none', fg: 'main', r: 0, py: 6, px: 2, w: 700, underline: true },
    { n: 'Big', bg: 'main', fg: 'on', r: 12, py: 16, px: 30, w: 700, fs: 17 },
    { n: 'Small', bg: 'main', fg: 'on', r: 8, py: 8, px: 14, w: 600, fs: 13 },
    { n: 'Caps', bg: 'main', fg: 'on', r: 6, py: 13, px: 24, w: 800, fs: 13 },
    { n: '3D', bg: 'main', fg: 'on', r: 10, py: 12, px: 22, w: 700, shadow: [0, 4, 0, 0], shadowDark: true },
  ];

  function buttonColors(b, th) {
    const c = (k) => (k === 'main' ? th.main : k === 'on' ? onColor(th.main) : k === 'text' ? th.text : k === 'bg' ? th.bg : k === 'soft' ? mix(th.main, th.bg, 0.86) : k === 'line' ? mix(th.text, th.bg, 0.8) : 'transparent');
    const bg = b.bg === 'none' ? 'transparent' : c(b.bg);
    const fg = c(b.fg);
    const hover = b.bg === 'none' ? mix(th.main, th.bg, 0.9) : b.bg === 'soft' ? mix(th.main, th.bg, 0.76) : mix(bg, lum(bg) > 0.5 ? '#000000' : '#ffffff', 0.12);
    const border = b.border ? c(b.border) : 'transparent';
    const shadowColor = b.shadow ? (b.shadowDark ? mix(th.main, '#000000', 0.35) : rgba(th.main, 0.45)) : 'transparent';
    return { bg, fg, hover, border, shadowColor };
  }

  // Values for a popup / email button element
  function buttonElement(b, th) {
    const k = buttonColors(b, th);
    const sh = b.shadow || [0, 0, 0, 0];
    const out = {
      background: k.bg,
      background_hover: k.hover,
      font_color: k.fg,
      border: b.border ? '2' : '0',
      border_unit: 'px',
      border_style: b.border ? 'solid' : 'none',
      border_color: k.border,
      border_radius: String(b.r),
      border_radius_unit: 'px',
      padding_top: String(b.py),
      padding_bottom: String(b.py),
      padding_left: String(b.px),
      padding_right: String(b.px),
      padding_top_unit: 'px',
      padding_bottom_unit: 'px',
      padding_left_unit: 'px',
      padding_right_unit: 'px',
      font_weight: String(b.w),
      box_shadow_top: String(sh[0]),
      box_shadow_right: String(sh[1]),
      box_shadow_left: String(sh[2]),
      box_shadow_bottom: String(sh[3]),
      box_shadow_color: k.shadowColor,
      ces_text_transform: b.n === 'Caps' ? 'uppercase' : '',
      ces_text_decoration: b.underline ? 'underline' : '',
    };
    if (b.fs) {
      out.font_size = String(b.fs);
      out.font_size_unit = 'px';
    }
    if (b.full) {
      out.width_select = 'manual';
      out.width = '100';
      out.width_unit = 'percent';
    }
    return out;
  }

  // Values for a form's submit button
  function buttonForm(b, th) {
    const k = buttonColors(b, th);
    const sh = b.shadow || [0, 0, 0, 0];
    const out = {
      submit_background: k.bg,
      submit_background_hover: k.hover,
      submit_font_color: k.fg,
      submit_font_color_hover: k.fg,
      submit_border: b.border ? '2' : '0',
      submit_border_unit: 'px',
      submit_border_style: b.border ? 'solid' : 'none',
      submit_border_color: k.border,
      submit_border_color_hover: k.border,
      submit_border_radius: String(b.r),
      submit_border_radius_unit: 'px',
      submit_font_weight: String(b.w),
      'submit_padding][top': String(b.py),
      'submit_padding][bottom': String(b.py),
      'submit_padding][left': String(b.px),
      'submit_padding][right': String(b.px),
      'submit_box_shadow][top': String(sh[0]),
      'submit_box_shadow][right': String(sh[1]),
      'submit_box_shadow][left': String(sh[2]),
      'submit_box_shadow][bottom': String(sh[3]),
      submit_box_shadow_color: k.shadowColor,
    };
    if (b.fs) {
      out.submit_font_size = String(b.fs);
      out.submit_font_size_unit = 'px';
    }
    return out;
  }

  // ---- lists: 10 looks (the popup's ces_list_style; drawn by the front-end CSS of the popup) ----
  const LISTS = ['check', 'check-circle', 'dot', 'dash', 'arrow', 'number', 'number-circle', 'star', 'square', 'plus'];

  class CesStyles {
    init() {
      this.kind = Object.keys(EDITORS).find((k) => $(`[name^="${EDITORS[k].prefix}"]`).length > 0);
      this.$pane = $('.ppsgenObjEditTab[data-tab="design"]').first();
      // Popups moved from Classic keep their own design panel (no CES styles there)
      if (!this.kind || !this.$pane.length || this.$pane.find('.cesModes').length || this.$pane.find('.ppsgenClassicEd').length) return;
      this.cfg = EDITORS[this.kind];
      this.build();
    }

    field(name) {
      return $(`[name="${this.cfg.prefix}[${name}]"]`).first();
    }

    // A new key that remembers a choice: a hidden field in the design form (saved with it)
    key(name, value) {
      let $f = this.field(name);
      if (!$f.length) {
        $f = $('<input type="hidden">').attr('name', `${this.cfg.prefix}[${name}]`).val('').appendTo(this.$pane);
      }
      if (value !== undefined) $f.val(value);
      return $f.val() || '';
    }

    set(name, value, undo) {
      const $f = this.field(name);
      if (!$f.length) {
        if (/^(ces_|popup_close_shadow|popup_close_corner)/.test(name)) {
          this.key(name, value);
        }
        return;
      }
      if (String($f.val()) === String(value)) return;
      undo.push({ $f, v: $f.val() });
      $f.val(value);
      $f.trigger($f.is('select') ? 'change' : 'input');
      if (!$f.is('select')) $f.trigger('change');
    }

    // The theme: the owner's own colours (ces_theme_*) or, until they set them, the colours the design had when
    // the editor opened (styles applied later must not change the theme they are drawn from)
    theme() {
      if (!this.detected) this.detected = this.detect();
      const own = (k) => {
        const v = this.key('ces_theme_' + k);
        return hexToRgb(v) ? hex(hexToRgb(v)) : '';
      };
      const r = this.key('ces_theme_radius');
      return {
        main: own('main') || this.detected.main,
        text: own('text') || this.detected.text,
        bg: own('bg') || this.detected.bg,
        accent: own('accent') || own('main') || this.detected.accent,
        radius: r === '' ? null : parseInt(r, 10),
      };
    }

    detect() {
      const val = (n) => String(this.field(n).val() || '').trim();
      // transparent values do not count (a transparent form background is not black)
      const first = (...names) => names.map(val).map(solidColor).find(Boolean) || '';
      let main = '';
      let text = '';
      let bg = '';
      let acc = '';
      const elMain = (() => {
        const ed = window.ppsgenBuilderOutline && window.ppsgenBuilderOutline.editor;
        const map = ed && ed.fieldOptionsMap ? Object.values(ed.fieldOptionsMap) : [];
        const b = map.find((o) => o && o.field_type === 'button' && hexToRgb(o.background));
        return b ? b.background : '';
      })();
      main = main || first('submit_background') || elMain || '#4f46e5';
      text = text || first('popup_font_color', 'form_font_color', 'template_font_color') || '#1f2937';
      bg = bg || first('popup_background', 'form_background', 'template_container_background') || '#ffffff';
      acc = acc || main;
      return { main: hex(hexToRgb(main)), text: hex(hexToRgb(text)), bg: hex(hexToRgb(bg)), accent: hex(hexToRgb(acc)) };
    }

    // CES 2.3.0: what the tiles sit on — the design's own background (its colour, or its image) or, when it is
    // transparent / unset, a light page-like neutral (a dark one in the dark admin)
    tileSurface() {
      const val = (n) => String(this.field(n).val() || '').trim();
      const own = this.key('ces_theme_bg');
      let color = solidColor(own);
      let image = '';
      for (const [type, img, bg] of [['popup_bg_type', 'popup_bg_image', 'popup_background'], ['form_bg_type', 'form_bg_image', 'form_background'], ['', '', 'template_container_background']]) {
        if (!this.field(bg).length && !(type && this.field(type).length)) continue;
        if (type && val(type) === 'image' && val(img)) image = val(img);
        if (!color) color = solidColor(val(bg));
        break;
      }
      const darkAdmin = document.body.classList.contains('ppsgen-theme-dark');
      return { color: color || (darkAdmin ? '#1c2033' : '#f3f4f8'), image, real: !!(color || image) };
    }

    // a text colour for a tile: the style's own one, moved towards white / black until it reads (contrast 3)
    readable(fg, bg) {
      const ratio = (a, b) => {
        const x = lum(a);
        const y = lum(b);
        return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
      };
      let out = hex(hexToRgb(fg) || [0, 0, 0]);
      const to = lum(bg) < 0.4 ? '#ffffff' : '#000000';
      for (let w = 0.15; ratio(out, bg) < 3 && w <= 0.9; w += 0.15) out = mix(fg, to, w);
      return out;
    }

    // ---- markup ----
    build() {
      const $modes = $(`<div class="cesModes" role="tablist">
        <button type="button" class="cesMode" data-mode="styles"><b>${t('styles', 'Styles')}</b><small>${t('stylesSub', 'ready-made sets')}</small></button>
        <button type="button" class="cesMode" data-mode="fine"><b>${t('fine', 'Fine-tuning')}</b><small>${t('fineSub', 'every setting')}</small></button>
      </div>`);
      const $styles = $('<div class="cesStyles"></div>');
      this.$pane.prepend($styles).prepend($modes);
      // Theme: the colour palettes (moved here) + your four colours + roundness
      const $theme = this.card('theme', 'dashicons-art', t('theme', 'Theme'), t('themeSub', 'popup colours — they colour every style below'));
      const $palettes = this.$pane.find('.ppsgenPalettes').first();
      if ($palettes.length) {
        $theme.find('.cesCardBody').append($palettes);
        this.wrapPalettes($palettes);
      }
      const th = this.theme();
      const $own = $(`<div class="cesThemeOwn">
        ${['main', 'accent', 'text', 'bg'].map((k) => `<label class="cesThemeColor"><span>${t('c_' + k, { main: 'Main', accent: 'Accent', text: 'Text', bg: 'Background' }[k])}</span><input type="color" data-k="${k}" value="${th[k]}"><code>${th[k]}</code></label>`).join('')}
        <label class="cesThemeRadius"><span>${t('roundness', 'Roundness')}</span><input type="range" min="0" max="32" step="1" value="12"><code></code></label>
        <button type="button" class="cesThemeApply">${t('applyColours', 'Apply my colours')}</button>
        ${this.brand() ? `<button type="button" class="cesThemeBrand"><span class="dashicons dashicons-art"></span>${t('useBrand', 'Use my brand kit')}</button>` : L.brandUrl ? `<a class="cesThemeBrandSet" href="${L.brandUrl}">${t('setBrand', 'Set up your brand kit')} →</a>` : ''}
      </div>`);
      $theme.find('.cesCardBody').append($own);
      $styles.append($theme);
      if (this.cfg.close) $styles.append(this.tiles('close', 'dashicons-no-alt', t('closeTitle', 'Close button'), t('closeSub', '16 styles · always in the corner'), CLOSES.length));
      $styles.append(this.tiles('buttons', 'dashicons-button', t('buttonsTitle', 'Buttons'), t('buttonsSub', '20 styles · new buttons take the chosen one'), BUTTONS.length));
      if (this.cfg.lists) $styles.append(this.tiles('lists', 'dashicons-editor-ul', t('listsTitle', 'Lists'), t('listsSub', 'checks, numbers, markers in texts'), LISTS.length));
      $styles.append(`<p class="cesStylesNote">${t('note', 'A style fills the same settings you see in Fine-tuning; adjust anything there afterwards. Nothing is saved until Save.')}</p>`);
      $styles.append('<div class="cesStylesStatus" aria-live="polite"></div>');
      this.$styles = $styles;
      this.paintTiles();

      $modes.on('click', '.cesMode', (e) => this.mode($(e.currentTarget).data('mode')));
      $own.on('input', 'input[type="color"]', (e) => $(e.currentTarget).next('code').text(e.currentTarget.value));
      $own.on('input', 'input[type="range"]', (e) => {
        this.roundness(parseInt(e.currentTarget.value, 10));
        this.syncRadius();
      });
      // B218: the slider and its value show the corner the design has now (its own, else the template's), also after a
      // style, a palette or the brand kit changed it
      this.$radius = $own.find('.cesThemeRadius');
      this.syncRadius();
      this.cfg.radius.forEach((n) => this.field(n).add(this.field(n + '_unit')).on('change.cesRadius input.cesRadius', () => this.syncRadius()));
      $own.on('click', '.cesThemeApply', () => this.applyTheme());
      $own.on('click', '.cesThemeBrand', () => this.applyBrand());
      // Ca1: a new item made from a template opens in the brand kit when the owner asked for that (Settings › Brand kit)
      try {
        const q = new URLSearchParams(window.location.search);
        if (q.get('ces_brand') === '1') {
          q.delete('ces_brand');
          window.history.replaceState(null, '', window.location.pathname + '?' + q.toString() + window.location.hash);
          if (this.brand()) setTimeout(() => this.applyBrand(true), 400);
        }
      } catch (err) {}
      $styles.on('click', '.cesTile', (e) => {
        const $b = $(e.currentTarget);
        this.pick($b.data('set'), parseInt($b.data('i'), 10));
      });
      let mode = 'styles';
      try {
        mode = localStorage.getItem('cesDesignMode') || 'styles';
      } catch (e) {}
      this.mode(mode);

      // New buttons take the theme and the chosen button style
      const orig = window.ppsgenApplyDefaultText;
      window.ppsgenApplyDefaultText = (opts, type) => {
        if (typeof orig === 'function') orig(opts, type);
        try {
          this.styleNew(opts, type);
        } catch (err) {}
      };
    }

    card(id, ico, title, sub) {
      return $(`<details class="cesCard cesStyleCard cesStyleCard-${id}" open><summary class="cesCardHead"><span class="cesCardIco dashicons ${ico}"></span><span class="cesCardTitle">${title}<small>${sub}</small></span><span class="cesCardCaret dashicons dashicons-arrow-down-alt2"></span></summary><div class="cesCardBody"></div></details>`);
    }

    tiles(set, ico, title, sub, n) {
      const $c = this.card(set, ico, title, sub);
      const $g = $(`<div class="cesTiles cesTiles-${set}"></div>`);
      for (let i = 0; i < n; i++) $g.append(`<button type="button" class="cesTile" data-set="${set}" data-i="${i}" aria-pressed="false"><span class="cesTileShow"></span><span class="cesTileNum">${i + 1}</span></button>`);
      $c.find('.cesCardBody').append($g);
      return $c;
    }

    // Tiles drawn in the theme colours
    paintTiles() {
      const th = this.theme();
      const surf = this.tileSurface();
      const chosen = { close: this.key('ces_close_style'), buttons: this.key('ces_button_style'), lists: this.key('ces_list_style') };
      this.$styles.find('.cesTile').each((_, el) => {
        const set = el.getAttribute('data-set');
        const i = parseInt(el.getAttribute('data-i'), 10);
        const $show = $(el).find('.cesTileShow').empty();
        el.style.setProperty('--th-bg', th.bg);
        el.style.setProperty('--th-text', this.readable(th.text, surf.color));
        el.style.setProperty('--tile-bg', surf.color);
        el.style.backgroundImage = surf.image ? `linear-gradient(rgba(0,0,0,.12), rgba(0,0,0,.12)), url("${surf.image.replace(/["\\()]/g, encodeURIComponent)}")` : '';
        el.style.setProperty('--th-main', th.main);
        el.style.setProperty('--th-acc', th.accent);
        if (set === 'close') {
          const c = CLOSES[i](th);
          const r = c.style === 'circle' ? '50%' : c.style === 'rounded' ? '25%' : '0';
          $show.html(`<span class="cesMiniCard"><span class="cesMiniClose" style="width:${c.size * 0.8}px;height:${c.size * 0.8}px;border-radius:${r};background:${c.bg};color:${c.icon};top:${Math.max(3, c.pos * 0.6)}px;right:${Math.max(3, c.pos * 0.6)}px;border:${c.border ? c.border + 'px solid ' + c.borderColor : '0'};${c.shadow ? 'box-shadow:0 2px 8px rgba(0,0,0,.25);' : ''}font-size:${c.iconSize * 0.85}px">✕</span><i></i><i></i></span>`);
        } else if (set === 'buttons') {
          const b = BUTTONS[i];
          const k = buttonColors(b, th);
          // a style with no fill (outline, ghost, link) shows on the tile itself: its text must read there; on a
          // picture it gets a soft backing in the design's colour (a busy photo would swallow it)
          if (b.bg === 'none') {
            k.fg = this.readable(k.fg, surf.color);
            if (surf.image) k.bg = rgba(surf.color, 0.86);
          }
          $show.html(`<span class="cesMiniBtn" style="background:${k.bg};color:${k.fg};border-radius:${Math.min(b.r, 20)}px;border:${b.border ? '2px solid ' + k.border : '0'};${b.underline ? 'text-decoration:underline;text-underline-offset:3px;' : ''}padding:${Math.round(b.py * 0.55)}px ${Math.round(b.px * 0.55)}px;font-weight:${b.w};${b.full ? 'width:86%;' : ''}${b.shadow ? 'box-shadow:' + b.shadow.slice(0, 3).map((v) => Math.round(v * 0.6) + 'px').join(' ') + ' ' + k.shadowColor + ';' : ''}${b.n === 'Caps' ? 'text-transform:uppercase;letter-spacing:.06em;' : ''}${b.fs ? 'font-size:' + Math.round(b.fs * 0.75) + 'px;' : ''}">${t('btnSample', 'Get offer')}</span>`);
        } else {
          $show.html(`<span class="cesMiniList ces-list-${LISTS[i]}"><span>${t('li1', 'Free')}</span><span>${t('li2', 'Fast')}</span></span>`);
        }
        const id = set === 'lists' ? LISTS[i] : String(i + 1);
        const on = chosen[set] === id;
        el.classList.toggle('cesTileOn', on);
        el.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    }

    mode(m) {
      m = m === 'fine' ? 'fine' : 'styles';
      this.$pane.toggleClass('cesModeStyles', m === 'styles').toggleClass('cesModeFine', m === 'fine');
      this.$pane.find('.cesMode').each((_, b) => {
        b.classList.toggle('cesOn', b.getAttribute('data-mode') === m);
      });
      try {
        localStorage.setItem('cesDesignMode', m);
      } catch (e) {}
    }

    status(msg) {
      this.$styles.find('.cesStylesStatus').html(msg);
    }

    done(undo, elements, what) {
      this.undo = { undo, elements };
      this.paintTiles();
      if (window.ppsgenUnsavedGuard) window.ppsgenUnsavedGuard.mark(this.$pane[0]);
      if (window.ppsgenLivePreview) {
        window.ppsgenLivePreview.signature = null;
        window.ppsgenLivePreview.tick(true);
      }
      this.status(`${t('applied', 'Applied')}: <strong>${$('<div>').text(what).html()}</strong> · <a href="#" class="cesStylesUndo">${t('undo', 'Undo')}</a>`);
      this.$styles.off('click.cesUndo').on('click.cesUndo', '.cesStylesUndo', (e) => {
        e.preventDefault();
        this.revert();
      });
    }

    revert() {
      if (!this.undo) return;
      this.undo.undo.reverse().forEach(({ $f, v }) => {
        $f.val(v);
        $f.trigger($f.is('select') ? 'change' : 'input');
        if (!$f.is('select')) $f.trigger('change');
      });
      const ed = window.ppsgenBuilderOutline && window.ppsgenBuilderOutline.editor;
      if (ed && ed.fieldOptionsMap) {
        this.undo.elements.forEach(({ key, name, value }) => {
          if (!ed.fieldOptionsMap[key]) return;
          if (value === undefined) delete ed.fieldOptionsMap[key][name];
          else ed.fieldOptionsMap[key][name] = value;
        });
        if (ed.currentFieldKey && typeof ed.setOptionsToForm === 'function') ed.setOptionsToForm(ed.fieldOptionsMap[ed.currentFieldKey]);
      }
      this.undo = null;
      this.paintTiles();
      if (window.ppsgenLivePreview) {
        window.ppsgenLivePreview.signature = null;
        window.ppsgenLivePreview.tick(true);
      }
      this.status(t('undone', 'The previous look is back.'));
    }

    // Element options (popups and emails keep each element's look in the builder's map)
    patchElements(test, patch, elements) {
      const ed = window.ppsgenBuilderOutline && window.ppsgenBuilderOutline.editor;
      if (!this.cfg.elements || !ed || !ed.fieldOptionsMap) return 0;
      if (ed.currentFieldKey && typeof ed.getOptionsFromForm === 'function') ed.fieldOptionsMap[ed.currentFieldKey] = ed.getOptionsFromForm();
      let n = 0;
      Object.entries(ed.fieldOptionsMap).forEach(([key, o]) => {
        if (!o || typeof o !== 'object' || !test(o)) return;
        n++;
        Object.entries(patch(o)).forEach(([name, value]) => {
          if (o[name] !== value) {
            elements.push({ key, name, value: o[name] });
            o[name] = value;
          }
        });
      });
      if (ed.currentFieldKey && typeof ed.setOptionsToForm === 'function') ed.setOptionsToForm(ed.fieldOptionsMap[ed.currentFieldKey]);
      return n;
    }

    pick(set, i) {
      const th = this.theme();
      // Once a style is chosen, its theme colours are kept with the design (the next visit draws from the same ones)
      ['main', 'accent', 'text', 'bg'].forEach((k) => {
        if (!this.key('ces_theme_' + k)) this.key('ces_theme_' + k, th[k]);
      });
      const undo = [];
      const elements = [];
      if (set === 'close') {
        const c = CLOSES[i](th);
        Object.entries(closeFields(c, th)).forEach(([k, v]) => this.set(k, v, undo));
        // The button sits in the card's corner: the content starts below it, so text never runs under it (only for
        // designs with an inner padding; edge-to-edge images stay as they are)
        const top = parseFloat(this.field('popup_padding][top').val());
        const unit = String(this.field('popup_padding][top_unit').val() || 'px');
        const need = c.pos + c.size + 4;
        if (unit === 'px' && top > 0 && top < need) this.set('popup_padding][top', String(need), undo);
        this.key('ces_close_style', String(i + 1));
        this.done(undo, elements, t('closeTitle', 'Close button') + ' ' + (i + 1));
      } else if (set === 'buttons') {
        const b = BUTTONS[i];
        this.key('ces_button_style', String(i + 1));
        if (this.kind === 'form') {
          Object.entries(buttonForm(b, th)).forEach(([k, v]) => this.set(k, v, undo));
        } else {
          this.patchElements((o) => o.field_type === 'button', () => buttonElement(b, th), elements);
        }
        this.done(undo, elements, t('buttonsTitle', 'Buttons') + ' ' + (i + 1));
      } else if (set === 'lists') {
        this.key('ces_list_style', LISTS[i]);
        this.set('ces_list_style', LISTS[i], undo);
        this.done(undo, elements, t('listsTitle', 'Lists') + ' ' + (i + 1));
      }
    }

    applyTheme() {
      const $own = this.$styles.find('.cesThemeOwn');
      const th = {};
      $own.find('input[type="color"]').each((_, el) => (th[el.getAttribute('data-k')] = el.value));
      ['main', 'accent', 'text', 'bg'].forEach((k) => this.key('ces_theme_' + k, th[k]));
      if (window.ppsgenPalettes && typeof window.ppsgenPalettes.apply === 'function' && window.ppsgenPalettes.cfg) {
        window.ppsgenPalettes.apply(paletteFrom(th));
      }
      // Styles already chosen follow the new colours
      const cs = parseInt(this.key('ces_close_style'), 10);
      const bs = parseInt(this.key('ces_button_style'), 10);
      const undo = [];
      const elements = [];
      if (this.cfg.close && cs) Object.entries(closeFields(CLOSES[cs - 1](this.theme()), this.theme())).forEach(([k, v]) => this.set(k, v, undo));
      if (bs) {
        if (this.kind === 'form') Object.entries(buttonForm(BUTTONS[bs - 1], this.theme())).forEach(([k, v]) => this.set(k, v, undo));
        else this.patchElements((o) => o.field_type === 'button', () => buttonElement(BUTTONS[bs - 1], this.theme()), elements);
      }
      this.paintTiles();
      this.status(t('themeApplied', 'Your colours are applied to the popup and its styles.'));
    }

    // the saved brand kit (Settings › Brand kit), or null while it has no main colour
    brand() {
      const b = L.brand;
      return b && hexToRgb(b.main) ? b : null;
    }

    applyBrand(auto) {
      const b = this.brand();
      if (!b) return;
      const $own = this.$styles.find('.cesThemeOwn');
      ['main', 'accent', 'text', 'bg'].forEach((k) => {
        const v = hexToRgb(b[k]) ? hex(hexToRgb(b[k])) : '';
        if (v) $own.find(`input[data-k="${k}"]`).val(v).next('code').text(v);
      });
      // the template's background pictures stay (the template page draws the brand the same way)
      const $keep = $('.ppsgenPalettesKeepImage').first();
      const kept = $keep.prop('checked');
      $keep.prop('checked', true);
      this.applyTheme();
      $keep.prop('checked', kept);
      if (b.radius !== '' && b.radius !== undefined && b.radius !== null) {
        const r = parseInt(b.radius, 10);
        $own.find('input[type="range"]').val(r).next('code').text(r + 'px');
        this.roundness(r);
      }
      // the font only where the editor's font list has it (email lists have no Google fonts)
      if (b.font) {
        const undo = [];
        (this.cfg.font || []).forEach((n) => {
          const $f = this.field(n);
          if ($f.length && $f.find('option').filter((_, o) => o.value === b.font).length) this.set(n, b.font, undo);
        });
      }
      this.key('ces_brand', '1');
      this.status(t('brandApplied', 'Your brand kit is applied. Press Save to keep it.'));
      // opened straight from a template: say it where it is seen, whatever the Design mode
      if (auto && $.fn.ppsgenShowPopupNotice) $().ppsgenShowPopupNotice({ status: 'success', msg: t('brandApplied', 'Your brand kit is applied. Press Save to keep it.'), fadeOutTime: 4000 });
    }

    // B218: the corner the design has now in px: the owner's roundness, else the design's own corner (the template's
    // value), else the main button's; an empty corner is 0. null = not in px (%), the slider cannot show it
    currentRadius() {
      const own = parseInt(this.key('ces_theme_radius'), 10);
      if (!isNaN(own)) return own;
      const px = (v, unit) => {
        const n = parseFloat(String(v === undefined || v === null ? '' : v).trim());
        const u = String(unit || 'px').trim();
        if (isNaN(n)) return 0;
        if (u === 'px' || u === '') return Math.round(n);
        if (u === 'em' || u === 'rem') return Math.round(n * 16);
        return null;
      };
      const n = this.cfg.radius[0];
      if (n && this.field(n).length) return px(this.field(n).val(), this.field(n + '_unit').val());
      const ed = window.ppsgenBuilderOutline && window.ppsgenBuilderOutline.editor;
      const map = ed && ed.fieldOptionsMap ? Object.values(ed.fieldOptionsMap) : [];
      const b = map.find((o) => o && o.field_type === 'button');
      return b ? px(b.border_radius, b.border_radius_unit) : null;
    }

    syncRadius() {
      if (!this.$radius || !this.$radius.length) return;
      const r = this.currentRadius();
      const $range = this.$radius.find('input[type="range"]');
      if (r !== null) $range.val(Math.max(0, Math.min(32, r)));
      const el = $range[0];
      if (el) el.style.setProperty('--p', ((parseFloat(el.value) || 0) / 32) * 100 + '%');
      this.$radius.find('code').text(r === null ? '—' : r + ' px');
    }

    roundness(r) {
      this.key('ces_theme_radius', String(r));
      const undo = [];
      const elements = [];
      this.cfg.radius.forEach((n) => {
        this.set(n, String(r), undo);
        this.set(n + '_unit', 'px', undo);
      });
      if (this.cfg.elements) {
        this.patchElements((o) => o.field_type === 'button' || o.field_type === 'image', (o) => (o.field_type === 'image' ? { border_radius: String(Math.round(r * 0.75)), border_radius_unit: 'px' } : { border_radius: String(BUTTONS[(parseInt(this.key('ces_button_style'), 10) || 1) - 1].r >= 999 ? 999 : r), border_radius_unit: 'px' }), elements);
      }
      if (window.ppsgenLivePreview) {
        window.ppsgenLivePreview.signature = null;
        window.ppsgenLivePreview.tick(false);
      }
      // B219: the form of a popup made from scratch follows the popup's roundness (ppsgen.backend.starter.js)
      $(document).trigger('ppsgenRoundnessApplied', [r]);
    }

    // Ready blocks (ppsgen.backend.blocks.js): the theme, whether its main colour is the owner's own, the Brand kit, the
    // chosen button style for a block's main buttons and the list style
    blockLook() {
      if (!this.cfg) return null;
      const th = this.theme();
      const bs = parseInt(this.key('ces_button_style'), 10);
      return {
        theme: th,
        ownMain: !!hexToRgb(this.key('ces_theme_main')),
        brand: this.brand(),
        button: bs && BUTTONS[bs - 1] ? buttonElement(BUTTONS[bs - 1], th) : null,
        list: this.cfg.lists ? String(this.key('ces_list_style') || '') : '',
      };
    }

    // A newly added element starts in the theme and the chosen style (nothing for elements without a style)
    styleNew(opts, type) {
      if (!opts || !this.cfg) return;
      const th = this.theme();
      const bs = parseInt(this.key('ces_button_style'), 10);
      if (type === 'button') {
        Object.assign(opts, buttonElement(BUTTONS[(bs || 1) - 1], th));
      } else if (type === 'title') {
        opts.font_color = th.text;
      } else if (type === 'textarea' || type === 'description' || type === 'desc') {
        opts.font_color = mix(th.text, th.bg, 0.15);
        opts.link_color = th.main;
      } else if (/icon|social/.test(type)) {
        opts.svg_icon_color = th.main;
        opts.font_color = th.main;
      }
    }

    // In the Theme card the palettes wrap in rows instead of a sideways strip (a cut-off column looked broken): their own
    // order back (the strip interleaved two rows), two rows shown, "Show all" for the rest (the picked one always shows)
    wrapPalettes($palettes) {
      const grid = $palettes.find('.ppsgenPalettesGrid')[0];
      if (!grid || grid.classList.contains('cesPalWrap')) return;
      const kids = Array.prototype.slice.call(grid.children);
      kids.filter((_, i) => i % 2 === 0).concat(kids.filter((_, i) => i % 2 === 1)).forEach((k) => grid.appendChild(k));
      grid.classList.add('cesPalWrap');
      const more = $(`<button type="button" class="cesPalMore"></button>`).insertAfter(grid);
      let open = false;
      const fit = () => {
        const cols = Math.max(1, getComputedStyle(grid).gridTemplateColumns.split(' ').filter(Boolean).length);
        const cards = Array.prototype.slice.call(grid.children);
        const limit = cols * 2;
        const picked = cards.findIndex((c) => c.getAttribute('aria-pressed') === 'true' || c.classList.contains('ppsgenPaletteOn') || c.classList.contains('ppsgenPaletteActive'));
        const showAll = open || picked >= limit;
        cards.forEach((c, i) => (c.hidden = !showAll && i >= limit));
        more.prop('hidden', cards.length <= limit || picked >= limit);
        more.text(open ? t('palLess', 'Show fewer') : t('palAll', 'Show all %d').replace('%d', cards.length));
      };
      more.on('click', () => {
        open = !open;
        fit();
      });
      if (window.ResizeObserver) new ResizeObserver(fit).observe(grid);
      new MutationObserver(fit).observe(grid, { subtree: true, attributes: true, attributeFilter: ['aria-pressed', 'class'] });
      fit();
    }
  }

  window.cesStyles = new CesStyles();
  $(function () {
    if (!document.body.classList.contains('ppsgen-ui')) return;
    // After the palettes panel is built
    setTimeout(() => window.cesStyles.init(), 30);
  });
})(window.jQuery);
