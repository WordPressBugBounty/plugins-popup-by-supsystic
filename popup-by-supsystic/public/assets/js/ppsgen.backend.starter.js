/*
 * B219 (CES 2.3.0): a popup or a form made from scratch opens with a ready layout instead of an empty editor.
 *  - A form: name, email and a button.
 *  - A popup: a title, a text, its own small form (name, email, button), "No thanks" and the close button, with the
 *    overlay, shadow, roundness, show animation and spacing set.
 * The colours and the roundness come from the Brand kit, else from the default colours. A palette picked on the Design
 * tab then restyles everything at once, the popup's own form too. Only an empty new editor (no id) gets this; it is
 * loaded only there (modules/dashboard/module.php). Nothing is saved until Save, except the popup's small form: it is
 * made at once so the preview can show it, and it is used again if the popup is left without saving.
 */
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenStarterL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const DEFAULT = { main: '#4f46e5', accent: '#06b6d4', text: '#111827', bg: '#ffffff' };
  const isHex = (v) => /^#[0-9a-f]{6}$/i.test(String(v || '').trim());
  const post = (data) =>
    $.post(window.ajaxurl, Object.assign({ plugin: 'ppsgen', mod: 'dashboard', nonce_code: (window.ppsgenAjax && window.ppsgenAjax.nonce) || '' }, data));

  // the builders load one after another: wait for the editor, the blocks, the Design styles and the palettes
  async function ready() {
    for (let i = 0; i < 150; i++) {
      const b = window.cesBlocks;
      const s = window.cesStyles;
      const ed = b && typeof b.editor === 'function' ? b.editor() : null;
      if (b && b.kind && b.sel && s && s.cfg && s.$styles && ed && ed.fieldsContainer && window.ppsgenPalettes && window.ppsgenPalettes.cfg && window.ppsgenPaletteFrom) {
        return { b, s, ed };
      }
      await sleep(150);
    }
    return null;
  }

  // the four theme colours and the roundness: the Brand kit, else the defaults
  function look(s) {
    const brand = typeof s.brand === 'function' ? s.brand() : null;
    const th = brand
      ? { main: brand.main, accent: isHex(brand.accent) ? brand.accent : brand.main, text: isHex(brand.text) ? brand.text : DEFAULT.text, bg: isHex(brand.bg) ? brand.bg : DEFAULT.bg }
      : Object.assign({}, DEFAULT);
    const r = brand && brand.radius !== '' && brand.radius !== undefined && brand.radius !== null && !isNaN(parseInt(brand.radius, 10)) ? parseInt(brand.radius, 10) : 14;
    return { brand, th, r };
  }

  // the theme colours as the Design tab's own (Styles › Theme), then applied: they colour the design and the elements
  function applyColours(s, lk) {
    if (lk.brand) {
      s.applyBrand();
      return;
    }
    const $own = s.$styles.find('.cesThemeOwn');
    ['main', 'accent', 'text', 'bg'].forEach((k) => $own.find(`input[data-k="${k}"]`).val(lk.th[k]).next('code').text(lk.th[k]));
    s.applyTheme();
    s.roundness(lk.r);
    if (typeof s.syncRadius === 'function') s.syncRadius();
  }

  function setAll(s, values) {
    const undo = [];
    Object.entries(values).forEach(([k, v]) => s.set(k, v, undo));
  }

  // ---- a form
  function startForm(b, s, ed) {
    const lk = look(s);
    // the site's contact fields, as the builder lists them
    const site = {};
    $('.ppsgenCfbAddContactFieldList option').each(function () {
      const $o = $(this);
      const slug = String($o.data('field-slug') || '');
      if (slug) site[slug] = { id: $o.data('field-id'), type: String($o.data('field-type') || ''), label: String($o.data('field-label') || '') };
    });
    const block = {
      fields: [
        { field_type: 'text', field_slug: 'first_name', label: t('name', 'Name'), placeholder: t('namePh', 'Your name'), required: '1', hide_label: '0', col_mob: '12', col_tab: '12', col_pc: '12' },
        { field_type: 'email', field_slug: 'email', label: t('email', 'Email'), placeholder: t('emailPh', 'you@example.com'), required: '1', hide_label: '0', col_mob: '12', col_tab: '12', col_pc: '12' },
        { field_type: 'submit', submit_text: t('send', 'Send'), col_mob: '12', col_tab: '12', col_pc: '12' },
      ],
    };
    const fields = b.formFields(block, site);
    if (!fields.length) return;
    b.insert(fields);
    // the card: width, spacing, corners, shadow; then the colours
    setAll(s, {
      form_width_select: 'manual',
      form_width: '100',
      form_width_unit: 'percent',
      form_max_width_select: 'manual',
      form_max_width: '480',
      form_max_width_unit: 'px',
      'form_padding][top': '28',
      'form_padding][right': '28',
      'form_padding][bottom': '28',
      'form_padding][left': '28',
      form_gap: '14',
      form_gap_unit: 'px',
      form_border: '1',
      form_border_unit: 'px',
      form_border_style: 'solid',
      'form_box_shadow][top': '0',
      'form_box_shadow][right': '18',
      'form_box_shadow][left': '44',
      'form_box_shadow][bottom': '0',
      'finput_padding][top': '12',
      'finput_padding][bottom': '12',
      'finput_padding][left': '14',
      'finput_padding][right': '14',
      'submit_padding][top': '13',
      'submit_padding][bottom': '13',
      submit_font_weight: '700',
    });
    applyColours(s, lk);
  }

  // ---- a popup
  function formLook(palette, r) {
    const P = window.ppsgenPalettes;
    const d = Object.assign({}, P.designFor('form', palette));
    // inside the popup the form has no card of its own: the popup's background, no border, no shadow, no padding
    Object.assign(d, {
      form_bg_type: 'color',
      form_background: 'transparent',
      form_border: '0',
      form_box_shadow_color: 'transparent',
      form_padding: { top: '0', right: '0', bottom: '0', left: '0', top_unit: 'px', right_unit: 'px', bottom_unit: 'px', left_unit: 'px' },
      form_gap: '12',
      form_gap_unit: 'px',
      finput_border_radius: String(Math.min(r, 14)),
      finput_border_radius_unit: 'px',
      finput_padding: { top: '12', right: '14', bottom: '12', left: '14', top_unit: 'px', right_unit: 'px', bottom_unit: 'px', left_unit: 'px' },
      submit_border_radius: String(Math.min(r, 999)),
      submit_border_radius_unit: 'px',
      submit_padding: { top: '13', right: '24', bottom: '13', left: '24', top_unit: 'px', right_unit: 'px', bottom_unit: 'px', left_unit: 'px' },
      submit_font_weight: '700',
    });
    return d;
  }

  async function startPopup(b, s, ed) {
    const lk = look(s);
    const palette = window.ppsgenPaletteFrom(lk.th);
    let formId = 0;
    try {
      const res = await post({ action: 'starterForm', design: JSON.stringify(formLook(palette, lk.r)) });
      formId = res && res.success && res.data ? parseInt(res.data.id, 10) || 0 : 0;
    } catch (e) {
      formId = 0;
    }
    const fields = [
      { field_key: 'st1', field_type: 'column', parent_key: '', order_index: '1', gap: '12', gap_unit: 'px', grid_justify_items: 'stretch' },
      { field_key: 'st2', field_type: 'title', parent_key: 'st1', order_index: '1', title_text: t('title', 'Join our newsletter'), font_color: '~text~', title_text_align: 'center', font_size: '28', font_size_unit: 'px', font_weight: '800' },
      { field_key: 'st3', field_type: 'textarea', parent_key: 'st1', order_index: '2', html_textarea_content: '<p>' + t('text', 'Get our best offers and news first. No spam, unsubscribe any time.') + '</p>', font_color: '~muted~', link_color: '~main~', font_size: '16', font_size_unit: 'px', title_text_align: 'center', class: 'ces-rb-center', margin_bottom: '6', margin_bottom_unit: 'px' },
    ];
    if (formId) fields.push({ field_key: 'st4', field_type: 'form', parent_key: 'st1', order_index: '3', form_id: String(formId) });
    fields.push({ field_key: 'st5', field_type: 'button', parent_key: 'st1', order_index: '4', button_text: t('noThanks', 'No thanks'), button_url: '#', button_type: 'close_popup', title_text_align: 'center', font_weight: '500', font_size: '14', font_size_unit: 'px', padding_top: '13', padding_top_unit: 'px', padding_bottom: '13', padding_bottom_unit: 'px', background: 'transparent', font_color: '~textSoft~', border_style: 'none', border_color: 'transparent', ces_text_decoration: 'underline', class: 'ces-rb-btn' });
    b.insert(b.prepare(fields, b.look()), true);
    // the card: width, spacing, corners, shadow, overlay, animation, in the middle of the screen
    setAll(s, {
      popup_width_select: 'manual',
      popup_width: '460',
      popup_width_unit: 'px',
      popup_max_width_select: 'manual',
      popup_max_width: '92',
      popup_max_width_unit: 'percent',
      'popup_padding][top': '44',
      'popup_padding][right': '32',
      'popup_padding][bottom': '30',
      'popup_padding][left': '32',
      popup_border: '0',
      'popup_box_shadow][top': '0',
      'popup_box_shadow][right': '24',
      'popup_box_shadow][left': '60',
      'popup_box_shadow][bottom': '0',
      show_overlay: '1',
      overlay_bg_type: 'color',
      popup_anim_show: 'fadeInUp',
      popup_anim_hide: 'fadeOut',
      popup_contaner_position: 'center',
    });
    applyColours(s, lk);
    // the close button: a soft circle in the corner
    if (typeof s.pick === 'function') s.pick('close', 1);
    // "No thanks" stays a quiet link under the form (the theme gave every button the main colour)
    const quiet = (pal) => {
      // readable (the text colour, not the muted one) and 44px high: the pre-publish Check passes
      const ink = (pal || window.ppsgenPaletteFrom(s.theme())).text;
      Object.values(ed.fieldOptionsMap || {}).forEach((o) => {
        if (o && o.field_type === 'button' && o.button_type === 'close_popup') {
          Object.assign(o, { background: 'transparent', background_hover: 'transparent', font_color: ink, padding_top: '13', padding_top_unit: 'px', padding_bottom: '13', padding_bottom_unit: 'px', border_style: 'none', border_color: 'transparent', box_shadow_color: 'transparent', ces_text_decoration: 'underline', width_select: 'manual', width: '100', width_unit: 'percent', title_text_align: 'center' });
        }
      });
      if (ed.currentFieldKey && typeof ed.setOptionsToForm === 'function') ed.setOptionsToForm(ed.fieldOptionsMap[ed.currentFieldKey]);
      if (window.ppsgenLivePreview) {
        window.ppsgenLivePreview.signature = null;
        window.ppsgenLivePreview.tick(false);
      }
    };
    quiet();
    $(document).on('ppsgenPaletteApplied', (e, p) => setTimeout(() => quiet(p), 0));
    if (!formId) return;
    // the popup's form follows the popup: a palette, its undo and the roundness restyle it too
    let palNow = palette;
    let rNow = lk.r;
    const history = [];
    const send = () => {
      post({ action: 'starterForm', form_id: formId, design: JSON.stringify(formLook(palNow, rNow)) }).always(() => {
        if (window.ppsgenLivePreview) {
          window.ppsgenLivePreview.signature = null;
          window.ppsgenLivePreview.tick(false);
        }
      });
    };
    $(document).on('ppsgenPaletteApplied', (e, p) => {
      if (!p) return;
      history.push(palNow);
      palNow = p;
      send();
    });
    $(document).on('ppsgenPaletteReverted', () => {
      if (!history.length) return;
      palNow = history.pop();
      send();
    });
    $(document).on('ppsgenRoundnessApplied', (e, r) => {
      if (isNaN(parseInt(r, 10)) || parseInt(r, 10) === rNow) return;
      rNow = parseInt(r, 10);
      send();
    });
  }

  $(async function () {
    if (!document.body.classList.contains('ppsgen-ui')) return;
    const env = await ready();
    if (!env) return;
    const { b, s, ed } = env;
    // only a new, empty editor
    if (Object.keys(ed.fieldOptionsMap || {}).some((k) => ed.fieldOptionsMap[k] && ed.fieldOptionsMap[k].field_type)) return;
    if (ed.fieldsContainer.find(b.sel).length) return;
    if (b.kind === 'form' && s.kind === 'form') startForm(b, s, ed);
    else if (b.kind === 'popup' && s.kind === 'popup') await startPopup(b, s, ed);
    else return;
    $(document).trigger('ppsgenStarterReady', [b.kind]);
  });
})(window.jQuery);
