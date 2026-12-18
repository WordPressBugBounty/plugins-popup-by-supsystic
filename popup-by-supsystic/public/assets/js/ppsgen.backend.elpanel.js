/*
 * CES 2.3.0: the element settings panel of the popup, form and email builders (.ppsgenCffOptionContainer), shorter
 * and clearer. Only a wrapper: every field stays where the editors read it (inside the same container, same name),
 * the controls here write into those fields and fire input + change on them.
 *  - head: the element's icon and type, Duplicate / Save as block / Delete as icon buttons (they press the old ones);
 *  - General: Required / Hide label as chips, the content fields, Layout (width per device + "Show on"), then
 *    Advanced (class, ID, rel, step slug, predefined value, tooltip) folded;
 *  - forms get General / Design like the popup: Design holds the icon and the alignment of the field;
 *  - short selects (alignment, flex, target, icon position, display type) become icon segments;
 *  - Icon Class: an icon tile with Change and ×; "Change" opens the icon picker (search, families, recent, keyboard).
 * The editors show / hide rows by element type (data-field-type); groups hide when nothing in them is shown.
 */
(function ($) {
  'use strict';
  if (!$) return;

  const L = window.ppsgenElPanelL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);
  const esc = (x) => String(x).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

  function fire(el) {
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  }
  const keyOf = (el) => String(el.getAttribute('name') || '').replace(/^.*\[([^\]]+)\]$/, '$1');
  const names = (row) => [...new Set([...row.querySelectorAll('[name]')].filter((i) => i.type !== 'hidden' || i.closest('.ppsgenSwitch')).map(keyOf).filter(Boolean))];
  const shown = (row) => row.style.display !== 'none' && !row.classList.contains('cesElGone');

  const TYPES = {
    text: ['Text field', 'editor-textcolor'],
    textarea: ['Text area', 'editor-paragraph'],
    email: ['Email field', 'email'],
    phone: ['Phone field', 'phone'],
    number: ['Number field', 'calculator'],
    hidden: ['Hidden field', 'hidden'],
    password: ['Password field', 'lock'],
    select: ['Dropdown', 'arrow-down-alt2'],
    radio: ['Radio buttons', 'marker'],
    checkbox: ['Checkboxes', 'yes-alt'],
    file: ['File upload', 'upload'],
    date: ['Date field', 'calendar-alt'],
    datetime: ['Date and time', 'calendar-alt'],
    time: ['Time field', 'clock'],
    url: ['URL field', 'admin-links'],
    range: ['Range slider', 'leftright'],
    rating: ['Rating', 'star-filled'],
    color: ['Colour field', 'art'],
    submit: ['Submit button', 'button'],
    captcha: ['Captcha', 'shield'],
    title: ['Title', 'heading'],
    description: ['Text', 'text'],
    text_block: [ppsgenT('Text'), 'text'],
    textblock: [ppsgenT('Text'), 'text'],
    divider: ['Divider', 'minus'],
    empty: ['Spacer', 'editor-insertmore'],
    image: ['Image', 'format-image'],
    icon: ['Icon', 'star-empty'],
    svg_icon: ['Illustration', 'format-image'],
    button: ['Button', 'button'],
    column: ['Column', 'columns'],
    row: ['Row', 'align-wide'],
    form: ['Form', 'feedback'],
    video: ['Video', 'video-alt3'],
    iframe: ['Embed', 'embed-generic'],
    countdown: ['Countdown', 'clock'],
    html: ['HTML', 'editor-code'],
    email_content: ['Email content', 'text-page'],
    social: ['Social links', 'share'],
    close: ['Close button', 'no-alt'],
  };
  const typeInfo = (type) => {
    const ti = TYPES[type];
    if (ti) return [t('type_' + type, ti[0]), ti[1]];
    const nice = String(type || '').replace(/[_-]+/g, ' ').trim();
    return [nice ? nice.charAt(0).toUpperCase() + nice.slice(1) : t('element', 'Element'), 'admin-generic'];
  };

  const ADV = /^(class|id|rel|[a-z_]*_rel|step_slug|btn_to_step|quiz_score|predefined_value|show_tooltip|title|field_slug|icon_title|button_title|anchor|aria_label)$/;
  const CHIP = /^(required|hide_label)$/;
  const FORM_DESIGN = /^(icon_class|icon_position|text_align|captcha_align)$/;

  /* ---------------------------------------------------------------- segments over short selects */
  const SVG = (inner, vb = '0 0 20 20') => `<svg viewBox="${vb}" width="18" height="18" aria-hidden="true" focusable="false">${inner}</svg>`;
  const bar = (x, y, w, h) => `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="1.5" fill="currentColor"/>`;
  const line = (x1, y1, x2, y2) => `<line x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" opacity=".55"/>`;
  // justify (main axis, horizontal): items placed along x; align (cross axis, vertical): along y
  const FLEX_X = {
    start: line(2, 3, 2, 17) + bar(4, 6, 4, 8) + bar(9, 6, 4, 8),
    'flex-start': line(2, 3, 2, 17) + bar(4, 6, 4, 8) + bar(9, 6, 4, 8),
    center: line(10, 3, 10, 17) + bar(5, 6, 4, 8) + bar(11, 6, 4, 8),
    end: line(18, 3, 18, 17) + bar(7, 6, 4, 8) + bar(12, 6, 4, 8),
    'flex-end': line(18, 3, 18, 17) + bar(7, 6, 4, 8) + bar(12, 6, 4, 8),
    stretch: line(2, 3, 2, 17) + line(18, 3, 18, 17) + bar(4, 6, 12, 8),
    'space-between': line(2, 3, 2, 17) + line(18, 3, 18, 17) + bar(3.5, 6, 4, 8) + bar(12.5, 6, 4, 8),
    'space-around': line(2, 3, 2, 17) + line(18, 3, 18, 17) + bar(5, 6, 3.5, 8) + bar(11.5, 6, 3.5, 8),
    'space-evenly': line(2, 3, 2, 17) + line(18, 3, 18, 17) + bar(5.5, 6, 3, 8) + bar(11.5, 6, 3, 8),
  };
  const rot = (svgInner) => `<g transform="rotate(90 10 10)">${svgInner}</g>`;
  const ALIGN_ICON = { left: 'editor-alignleft', center: 'editor-aligncenter', right: 'editor-alignright', justify: 'editor-justify' };
  const VALIGN = { top: line(3, 3, 17, 3) + bar(6, 5, 8, 5), middle: line(3, 10, 17, 10) + bar(6, 7, 8, 6), bottom: line(3, 17, 17, 17) + bar(6, 10, 8, 5) };
  const DIR = { row: '→', column: '↓', 'row-reverse': '←', 'column-reverse': '↑' };
  // icon position diagrams: [i] = the icon, the bar = the label, the box = the input
  const box = '<rect x="1.5" y="9" width="17" height="8" rx="2" fill="none" stroke="currentColor" stroke-width="1.4" opacity=".7"/>';
  const ico = (x, y) => `<circle cx="${x}" cy="${y}" r="2.2" fill="currentColor"/>`;
  const ICONPOS = {
    before_label: ico(3, 4.5) + bar(7, 3.5, 9, 2.4) + box,
    after_label: bar(2, 3.5, 9, 2.4) + ico(14, 4.5) + box,
    input_left: bar(2, 3.5, 9, 2.4) + box + ico(5, 13),
    input_right: bar(2, 3.5, 9, 2.4) + box + ico(15, 13),
  };
  const SEG_RULES = [
    [/^(text_align|captcha_align|title_text_align|horizontal_align|[a-z_]+_text_align|[a-z_]+_h_align)$/, 'align'],
    [/^vertical_align$/, 'valign'],
    [/^grid_(justify)_(content|items)$/, 'flexx'],
    [/^grid_(align)_(content|items)$/, 'flexy'],
    [/^grid_flex_direction$/, 'dir'],
    [/^(grid_type|display_type|width_select|max_width_select|height_select|title_tag)$/, 'text'],
    [/^([a-z_]+_)?target$/, 'target'],
    [/^icon_position$/, 'iconpos'],
  ];
  function segKind(sel) {
    const k = keyOf(sel);
    for (const [re, kind] of SEG_RULES) if (re.test(k)) return kind;
    return '';
  }
  function segButton(kind, value, label) {
    const v = String(value);
    let inner = '';
    let cls = 'cesSegBtn';
    if (kind === 'align' && ALIGN_ICON[v]) inner = `<span class="dashicons dashicons-${ALIGN_ICON[v]}"></span>`;
    else if (kind === 'valign' && VALIGN[v]) inner = SVG(VALIGN[v]);
    else if (kind === 'flexx' && FLEX_X[v]) inner = SVG(FLEX_X[v]);
    else if (kind === 'flexy' && FLEX_X[v]) inner = SVG(rot(FLEX_X[v]));
    else if (kind === 'dir' && DIR[v]) inner = `<span class="cesSegArrow">${DIR[v]}</span>`;
    else if (kind === 'iconpos' && ICONPOS[v]) inner = SVG(ICONPOS[v]);
    else if (kind === 'target') inner = esc(v === '_blank' ? t('newTab', 'New tab') : v === '_self' ? t('sameTab', 'Same tab') : label || t('default', 'Default'));
    else {
      inner = esc(v === '' ? (kind === 'iconpos' ? t('none', 'None') : label || t('auto', 'Auto')) : label || v);
      cls += ' cesSegText';
    }
    if (kind === 'target') cls += ' cesSegText';
    const tip = v === '' && kind === 'iconpos' ? t('none', 'None') : label || v || t('auto', 'Auto');
    return `<button type="button" class="${cls}" role="radio" aria-checked="false" data-v="${esc(v)}" title="${esc(tip)}" aria-label="${esc(tip)}">${inner}</button>`;
  }
  function segmentize(sel) {
    if (sel.dataset.cesSeg || sel.multiple) return;
    const kind = segKind(sel);
    if (!kind) return;
    const opts = [...sel.options];
    if (!opts.length || opts.length > 8) return;
    // Icon Position: a field without an icon had an empty, unnamed choice; it is "None" now (value stays empty)
    if (kind === 'iconpos' && !opts.some((o) => o.value === '')) {
      const had = sel.selectedIndex;
      const none = new Option(t('none', 'None'), '');
      sel.insertBefore(none, sel.firstChild);
      sel.selectedIndex = had < 0 ? 0 : had + 1;
      opts.unshift(none);
    }
    sel.dataset.cesSeg = '1';
    const seg = document.createElement('div');
    seg.className = 'cesSegSel cesSegSel-' + kind;
    seg.setAttribute('role', 'radiogroup');
    seg.innerHTML = opts.map((o) => segButton(kind, o.value, o.textContent.trim())).join('');
    sel.classList.add('cesSegHidden');
    sel.insertAdjacentElement('afterend', seg);
    const sync = () => {
      seg.querySelectorAll('.cesSegBtn').forEach((b) => {
        const on = b.dataset.v === String(sel.value);
        b.classList.toggle('cesOn', on);
        b.setAttribute('aria-checked', on ? 'true' : 'false');
      });
    };
    seg.addEventListener('click', (e) => {
      const b = e.target.closest('.cesSegBtn');
      if (!b || sel.disabled) return;
      if (sel.value !== b.dataset.v) {
        sel.value = b.dataset.v;
        fire(sel);
        $(sel).trigger('change');
      }
      sync();
    });
    sel.addEventListener('change', sync);
    sel._cesSync = sync;
    sync();
  }

  /* ---------------------------------------------------------------- icon picker */
  const SYN = {
    mail: ['envelope', 'at', 'paper-plane', 'inbox'], email: ['envelope', 'at', 'paper-plane'], newsletter: ['envelope', 'newspaper', 'paper-plane'],
    phone: ['phone', 'mobile', 'phone-volume', 'square-phone'], call: ['phone', 'phone-volume', 'headset'], user: ['user', 'circle-user', 'id-card', 'address-card'],
    person: ['user', 'child', 'person'], people: ['users', 'user-group', 'people'], team: ['users', 'user-group'], heart: ['heart'], love: ['heart'],
    star: ['star'], favourite: ['star', 'heart', 'bookmark'], favorite: ['star', 'heart', 'bookmark'], cart: ['cart-shopping', 'basket-shopping', 'bag-shopping'],
    shop: ['cart-shopping', 'bag-shopping', 'store', 'shop'], buy: ['cart-shopping', 'bag-shopping', 'credit-card'], close: ['xmark', 'circle-xmark', 'times'],
    x: ['xmark', 'x-twitter'], check: ['check', 'circle-check', 'square-check'], ok: ['check', 'circle-check', 'thumbs-up'], yes: ['check', 'circle-check'],
    arrow: ['arrow', 'chevron', 'angle', 'caret'], location: ['location-dot', 'map-marker', 'map-pin', 'map'], address: ['location-dot', 'map', 'house'],
    map: ['map', 'location-dot', 'map-pin'], calendar: ['calendar', 'calendar-days', 'calendar-check'], date: ['calendar', 'calendar-days'],
    time: ['clock', 'hourglass', 'stopwatch'], search: ['magnifying-glass', 'search'], find: ['magnifying-glass', 'search'], home: ['house', 'home'],
    settings: ['gear', 'gears', 'sliders', 'cog', 'wrench'], gift: ['gift', 'gifts'], present: ['gift'], lock: ['lock', 'key', 'shield'],
    security: ['shield', 'lock', 'user-shield'], money: ['dollar', 'euro', 'money', 'credit-card', 'wallet', 'coins'], price: ['tag', 'tags', 'dollar', 'percent'],
    discount: ['percent', 'tag', 'tags', 'gift'], sale: ['percent', 'tag', 'tags'], pay: ['credit-card', 'wallet', 'money'], chat: ['comment', 'comments', 'message'],
    message: ['comment', 'message', 'envelope'], info: ['info', 'circle-info', 'question'], help: ['question', 'circle-question', 'life-ring'],
    warning: ['triangle-exclamation', 'exclamation', 'circle-exclamation'], download: ['download', 'file-arrow-down', 'cloud-arrow-down'],
    upload: ['upload', 'file-arrow-up', 'cloud-arrow-up'], link: ['link', 'up-right-from-square'], share: ['share', 'share-nodes', 'share-from-square'],
    like: ['thumbs-up', 'heart'], bell: ['bell'], notification: ['bell', 'circle-exclamation'], play: ['play', 'circle-play', 'video'], video: ['video', 'play', 'film', 'youtube'],
    music: ['music', 'headphones'], photo: ['image', 'camera', 'images'], image: ['image', 'images'], camera: ['camera'], file: ['file'], document: ['file', 'file-lines'],
    book: ['book', 'book-open'], edit: ['pen', 'pencil', 'pen-to-square'], write: ['pen', 'pencil'], delete: ['trash', 'trash-can'], remove: ['trash', 'xmark', 'minus'],
    plus: ['plus', 'circle-plus'], add: ['plus', 'circle-plus'], minus: ['minus', 'circle-minus'], menu: ['bars', 'ellipsis'], car: ['car', 'truck'], delivery: ['truck', 'box'],
    shipping: ['truck', 'box', 'boxes'], food: ['utensils', 'pizza', 'burger', 'mug-hot'], coffee: ['mug-hot', 'coffee'], world: ['globe', 'earth'], web: ['globe', 'link'],
    language: ['language', 'globe'], light: ['lightbulb', 'sun'], idea: ['lightbulb'], fire: ['fire'], hot: ['fire', 'mug-hot'], rocket: ['rocket'], launch: ['rocket'],
    trophy: ['trophy', 'award', 'medal'], award: ['award', 'trophy', 'medal'], social: ['facebook', 'instagram', 'x-twitter', 'linkedin', 'youtube', 'tiktok'],
  };
  let picker = null;
  function iconEntries() {
    const l = window.ppsgenFaIconsList || {};
    const fam = [
      ['solid', l.ppsgenFaIconsListSolid],
      ['regular', l.ppsgenFaIconsListRegular],
      ['brands', l.ppsgenFaIconsListBrand],
    ];
    const out = [];
    fam.forEach(([f, list]) => (list || []).forEach((n) => out.push({ cls: `ppsgen-fa-${f} ${n}`, name: n.replace(/^fa-/, ''), fam: f })));
    return out;
  }
  const RECENT = 'cesIconRecent';
  const recentList = () => {
    try {
      return JSON.parse(localStorage.getItem(RECENT) || '[]').filter((x) => typeof x === 'string').slice(0, 16);
    } catch (e) {
      return [];
    }
  };
  function pushRecent(cls) {
    const list = [cls, ...recentList().filter((x) => x !== cls)].slice(0, 16);
    try {
      localStorage.setItem(RECENT, JSON.stringify(list));
    } catch (e) {}
  }
  function buildPicker() {
    const all = iconEntries();
    const el = document.createElement('div');
    el.className = 'cesIconPick';
    el.hidden = true;
    el.innerHTML = `<div class="cesIconPickBg"></div>
      <div class="cesIconPickBox" role="dialog" aria-modal="true" aria-label="${esc(t('pickTitle', 'Choose an icon'))}">
        <div class="cesIconPickHead">
          <span class="dashicons dashicons-search"></span>
          <input type="search" class="cesIconPickQ" placeholder="${esc(t('pickSearch', 'Search icons: mail, cart, arrow…'))}" aria-label="${esc(t('pickSearch', 'Search icons'))}">
          <button type="button" class="cesIconPickX" title="${esc(t('close', 'Close'))}" aria-label="${esc(t('close', 'Close'))}"><span class="dashicons dashicons-no-alt"></span></button>
        </div>
        <div class="cesIconPickCats" role="tablist">
          <button type="button" role="tab" data-f="" class="cesOn">${esc(t('pickAll', 'All'))}</button>
          <button type="button" role="tab" data-f="solid">${esc(t('pickSolid', 'Solid'))}</button>
          <button type="button" role="tab" data-f="regular">${esc(t('pickRegular', 'Regular'))}</button>
          <button type="button" role="tab" data-f="brands">${esc(t('pickBrands', 'Brands'))}</button>
        </div>
        <div class="cesIconPickBody">
          <div class="cesIconPickRecentWrap"><div class="cesIconPickCap">${esc(t('pickRecent', 'Recent'))}</div><div class="cesIconPickGrid cesIconPickRecent" role="listbox"></div></div>
          <div class="cesIconPickCap cesIconPickAllCap">${esc(t('pickIcons', 'Icons'))}</div>
          <div class="cesIconPickGrid cesIconPickMain" role="listbox"></div>
          <div class="cesIconPickMore" aria-hidden="true"></div>
          <p class="cesIconPickNone" hidden>${esc(t('pickNone', 'No icons found. Try another word.'))}</p>
        </div>
        <div class="cesIconPickFoot">
          <label class="cesIconPickOwn"><span>${esc(t('pickOwn', 'Own class'))}</span><input type="text" class="cesIconPickClass" spellcheck="false" placeholder="ppsgen-fa-solid fa-star"></label>
          <button type="button" class="ppsgenBtnPrimary cesIconPickUse">${esc(t('pickUse', 'Use'))}</button>
        </div>
      </div>`;
    document.body.appendChild(el);
    const q = el.querySelector('.cesIconPickQ');
    const main = el.querySelector('.cesIconPickMain');
    const rec = el.querySelector('.cesIconPickRecent');
    const more = el.querySelector('.cesIconPickMore');
    const none = el.querySelector('.cesIconPickNone');
    const own = el.querySelector('.cesIconPickClass');
    const state = { fam: '', list: [], shown: 0, input: null, last: null };
    const item = (en) => `<button type="button" class="cesIconPickItem${state.input && state.input.value.trim() === en.cls ? ' cesOn' : ''}" role="option" data-cls="${esc(en.cls)}" title="${esc(en.name.replace(/-/g, ' '))}" aria-label="${esc(en.name.replace(/-/g, ' '))}"><i class="${esc(en.cls)}" aria-hidden="true"></i><span>${esc(en.name.replace(/-/g, ' '))}</span></button>`;
    const CHUNK = 96;
    function renderMore() {
      if (state.shown >= state.list.length) return;
      main.insertAdjacentHTML('beforeend', state.list.slice(state.shown, state.shown + CHUNK).map(item).join(''));
      state.shown = Math.min(state.list.length, state.shown + CHUNK);
    }
    function filter() {
      const s = q.value.trim().toLowerCase();
      const words = s ? s.split(/\s+/) : [];
      const extra = new Set();
      words.forEach((w) => Object.keys(SYN).forEach((k) => k.startsWith(w) && SYN[k].forEach((n) => extra.add(n))));
      state.list = all.filter((en) => {
        if (state.fam && en.fam !== state.fam) return false;
        if (!words.length) return true;
        const hay = en.name.replace(/-/g, ' ');
        return words.every((w) => hay.includes(w)) || [...extra].some((n) => en.name === n || en.name.startsWith(n + '-') || en.name.endsWith('-' + n));
      });
      main.innerHTML = '';
      state.shown = 0;
      renderMore();
      none.hidden = state.list.length > 0;
      const r = recentList();
      el.querySelector('.cesIconPickRecentWrap').hidden = !!words.length || !r.length;
      rec.innerHTML = r.map((cls) => all.find((en) => en.cls === cls) || { cls, name: cls.replace(/^.*\bfa-/, ''), fam: '' }).map(item).join('');
    }
    if (window.IntersectionObserver) {
      new IntersectionObserver((ents) => ents.some((x) => x.isIntersecting) && renderMore(), { root: el.querySelector('.cesIconPickBody'), rootMargin: '200px' }).observe(more);
    } else {
      el.querySelector('.cesIconPickBody').addEventListener('scroll', renderMore);
    }
    function choose(cls) {
      const input = state.input;
      close();
      if (!input || !cls) return;
      input.value = cls;
      fire(input);
      $(input).trigger('change');
      pushRecent(cls);
    }
    function close() {
      el.hidden = true;
      document.documentElement.classList.remove('cesIconPickOpen');
      const back = state.last;
      state.input = null;
      if (back && back.focus) back.focus();
    }
    el.addEventListener('click', (e) => {
      const it = e.target.closest('.cesIconPickItem');
      if (it) return choose(it.dataset.cls);
      if (e.target.closest('.cesIconPickX') || e.target.classList.contains('cesIconPickBg')) return close();
      const cat = e.target.closest('.cesIconPickCats [data-f]');
      if (cat) {
        el.querySelectorAll('.cesIconPickCats [data-f]').forEach((b) => b.classList.toggle('cesOn', b === cat));
        state.fam = cat.dataset.f;
        filter();
        return;
      }
      if (e.target.closest('.cesIconPickUse')) choose(own.value.trim());
    });
    let timer = 0;
    q.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(filter, 80);
    });
    own.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        choose(own.value.trim());
      }
    });
    el.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        close();
        return;
      }
      const it = document.activeElement && document.activeElement.closest('.cesIconPickItem');
      if (e.key === 'ArrowDown' && document.activeElement === q) {
        e.preventDefault();
        const first = el.querySelector('.cesIconPickRecentWrap:not([hidden]) .cesIconPickItem, .cesIconPickMain .cesIconPickItem');
        if (first) first.focus();
        return;
      }
      if (!it || !/^Arrow(Left|Right|Up|Down)$/.test(e.key)) return;
      e.preventDefault();
      const grid = it.parentElement;
      const items = [...grid.children];
      const i = items.indexOf(it);
      const top = it.offsetTop;
      const cols = Math.max(1, items.filter((x) => x.offsetTop === top).length);
      let n = i + (e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : e.key === 'ArrowDown' ? cols : -cols);
      if (n >= items.length && grid === main) {
        renderMore();
        n = Math.min(n, main.children.length - 1);
      }
      const next = grid.children[Math.max(0, Math.min(grid.children.length - 1, n))];
      if (e.key === 'ArrowUp' && n < 0) q.focus();
      else if (next) {
        next.focus();
        next.scrollIntoView({ block: 'nearest' });
      }
    });
    // a simple focus loop inside the dialog
    el.querySelector('.cesIconPickBox').addEventListener('keydown', (e) => {
      if (e.key !== 'Tab') return;
      const f = [...el.querySelectorAll('button, input')].filter((x) => x.offsetParent !== null);
      if (!f.length) return;
      if (e.shiftKey && document.activeElement === f[0]) {
        e.preventDefault();
        f[f.length - 1].focus();
      } else if (!e.shiftKey && document.activeElement === f[f.length - 1]) {
        e.preventDefault();
        f[0].focus();
      }
    });
    return {
      open(input, opener) {
        state.input = input;
        state.last = opener || document.activeElement;
        own.value = input.value.trim();
        q.value = '';
        el.hidden = false;
        document.documentElement.classList.add('cesIconPickOpen');
        filter();
        setTimeout(() => q.focus(), 30);
        const cur = el.querySelector('.cesIconPickMain .cesIconPickItem.cesOn');
        if (cur) cur.scrollIntoView({ block: 'center' });
      },
    };
  }
  function openPicker(input, opener) {
    if (!window.ppsgenFaIconsList) return false;
    if (!picker) picker = buildPicker();
    picker.open(input, opener);
    return true;
  }

  /* ---------------------------------------------------------------- icon field */
  function iconField(input) {
    if (input.dataset.cesIconField || input.type === 'hidden') return;
    if (!window.ppsgenFaIconsList) return;
    input.dataset.cesIconField = '1';
    const old = input.parentElement && input.parentElement.querySelector('.ppsgenShowIconBtn');
    const f = document.createElement('div');
    f.className = 'cesIconField';
    f.innerHTML = `<button type="button" class="cesIconTile" title="${esc(t('iconChange', 'Change icon'))}" aria-label="${esc(t('iconChange', 'Change icon'))}"><i aria-hidden="true"></i><span class="cesIconTileNone">${esc(t('iconNone', 'No icon'))}</span></button>
      <span class="cesIconFieldName"></span>
      <button type="button" class="cesIconChange">${esc(t('iconChangeBtn', 'Change'))}</button>
      <button type="button" class="cesIconClear" title="${esc(t('iconClear', 'Remove icon'))}" aria-label="${esc(t('iconClear', 'Remove icon'))}"><span class="dashicons dashicons-no-alt"></span></button>`;
    input.insertAdjacentElement('beforebegin', f);
    input.classList.add('cesIconInputHidden');
    if (old) old.classList.add('cesIconInputHidden');
    const paint = () => {
      const v = input.value.trim();
      const i = f.querySelector('.cesIconTile i');
      i.className = v;
      f.classList.toggle('cesIconFieldEmpty', !v);
      f.querySelector('.cesIconFieldName').textContent = v ? v.replace(/^ppsgen-fa-(solid|regular|brands)\s+fa-/, '').replace(/-/g, ' ') : t('iconNone', 'No icon');
      f.querySelector('.cesIconClear').hidden = !v;
    };
    f.addEventListener('click', (e) => {
      if (e.target.closest('.cesIconTile, .cesIconChange')) {
        if (!openPicker(input, e.target.closest('button'))) old && old.click();
      } else if (e.target.closest('.cesIconClear')) {
        input.value = '';
        fire(input);
        $(input).trigger('change');
        paint();
      }
    });
    input.addEventListener('change', paint);
    input.addEventListener('input', paint);
    input._cesPaint = paint;
    paint();
  }

  /* ---------------------------------------------------------------- illustrations (SVG Icon, the Undraw set) */
  // The element keeps "undraw_<name>"; the site paints the picture with --primary-svg-color (the element's colour)
  const SVG_TOPICS = [
    ['people', 'People', /people|person|man|woman|team|friend|family|baby|profile|user|avatar|social|community|together|meet|connect/],
    ['work', 'Work', /work|office|meeting|project|presentation|analytic|analysis|chart|growth|finance|market|deal|startup|career|job|interview|collab|report|business|plan|goal|task/],
    ['shop', 'Shopping', /shop|cart|order|ecommerce|buy|sale|gift|wallet|payment|credit|deliver|package|checkout|discount|coupon|store|product/],
    ['tech', 'Tech', /code|web|app|mobile|phone|laptop|computer|server|cloud|data|dev|program|android|device|online|site|secur|lock|authenticat|bug|robot|upload|download|file|setting/],
    ['mail', 'Mail and chat', /mail|inbox|message|chat|newsletter|notif|letter|envelope|conversation|feedback|contact|text|post/],
    ['out', 'Travel and outdoors', /travel|trip|journey|map|location|world|nature|mountain|beach|camp|hik|bik|walk|aircraft|car|city|road|outdoor|tree|flower|garden|sun|weather|winter|summer|space|astronaut/],
    ['fun', 'Celebrate', /party|celebrat|balloon|birthday|happy|music|game|movie|art|fun|winner|trophy|success|award|love|heart/],
  ];
  const svgUrl = (name) => (((window.ppsgenAjax && window.ppsgenAjax.links && window.ppsgenAjax.links.icon_list_url) || '') + 'undraw/icons/' + name + '.svg');
  const svgCache = {};
  function svgMarkup(name) {
    if (!svgCache[name]) {
      svgCache[name] = fetch(svgUrl(name), { credentials: 'same-origin' })
        .then((r) => (r.ok ? r.text() : ''))
        .then((txt) => {
          const doc = new DOMParser().parseFromString(txt, 'image/svg+xml');
          const svg = doc.querySelector('svg');
          if (!svg) return null;
          svg.querySelectorAll('script, foreignObject').forEach((n) => n.remove());
          return svg;
        })
        .catch(() => null);
    }
    return svgCache[name].then((svg) => (svg ? document.importNode(svg, true) : null));
  }
  // the colour the element paints the picture with: its own, else the design's accent, else the set's own
  function svgColor(input) {
    const box = input && input.closest('.ppsgenCffOptionContainer, form, body');
    const own = box && box.querySelector('input[name="svg_icon_color"], input[name$="[svg_icon_color]"]');
    if (own && own.value) return own.value;
    const theme = document.querySelector('input[name$="[ces_theme_accent]"], input[name$="[ces_theme_main]"]');
    return theme && theme.value ? theme.value : '#6c63ff';
  }
  const RECENT_SVG = 'cesSvgRecent';
  const recentSvg = () => {
    try {
      return JSON.parse(localStorage.getItem(RECENT_SVG) || '[]').filter((x) => typeof x === 'string').slice(0, 12);
    } catch (e) {
      return [];
    }
  };
  let svgPicker = null;
  function buildSvgPicker() {
    const all = (window.ppsgenUndrList || []).slice();
    const topics = SVG_TOPICS.filter((tp) => all.filter((n) => tp[2].test(n)).length >= 3);
    const el = document.createElement('div');
    el.className = 'cesIconPick cesSvgPick';
    el.hidden = true;
    el.innerHTML = `<div class="cesIconPickBg"></div>
      <div class="cesIconPickBox" role="dialog" aria-modal="true" aria-label="${esc(t('svgTitle', 'Choose an illustration'))}">
        <div class="cesSvgPickTop"><b>${esc(t('svgTitle', 'Choose an illustration'))}</b>
          <button type="button" class="cesIconPickX" title="${esc(t('close', 'Close'))}" aria-label="${esc(t('close', 'Close'))}"><span class="dashicons dashicons-no-alt"></span></button></div>
        <div class="cesIconPickHead"><span class="dashicons dashicons-search"></span>
          <input type="search" class="cesIconPickQ" placeholder="${esc(t('svgSearch', 'Search: team, mail, shopping…'))}" aria-label="${esc(t('svgSearch', 'Search illustrations'))}"></div>
        <div class="cesIconPickCats" role="tablist">
          <button type="button" role="tab" data-f="" class="cesOn">${esc(t('pickAll', 'All'))}</button>
          <button type="button" role="tab" data-f="recent">${esc(t('pickRecent', 'Recent'))}</button>
          ${topics.map((tp) => `<button type="button" role="tab" data-f="${tp[0]}">${esc(t('svgTopic_' + tp[0], tp[1]))}</button>`).join('')}
        </div>
        <div class="cesIconPickBody">
          <div class="cesSvgGrid" role="listbox"></div>
          <div class="cesIconPickMore" aria-hidden="true"></div>
          <p class="cesIconPickNone" hidden>${esc(t('svgNone', 'Nothing found. Try another word.'))}</p>
        </div>
      </div>`;
    document.body.appendChild(el);
    const q = el.querySelector('.cesIconPickQ');
    const grid = el.querySelector('.cesSvgGrid');
    const more = el.querySelector('.cesIconPickMore');
    const none = el.querySelector('.cesIconPickNone');
    const state = { f: '', list: [], shown: 0, input: null, last: null, color: '#6c63ff' };
    const seen = window.IntersectionObserver
      ? new IntersectionObserver(
          (ents) =>
            ents.forEach((e) => {
              if (!e.isIntersecting) return;
              seen.unobserve(e.target);
              paintCard(e.target);
            }),
          { root: el.querySelector('.cesIconPickBody'), rootMargin: '300px 0px' }
        )
      : null;
    function paintCard(card) {
      const pic = card.querySelector('.cesSvgPic');
      if (pic.dataset.done) return;
      pic.dataset.done = '1';
      svgMarkup(card.dataset.name).then((svg) => {
        if (!svg) return;
        svg.setAttribute('aria-hidden', 'true');
        svg.style.setProperty('--primary-svg-color', state.color);
        pic.textContent = '';
        pic.appendChild(svg);
      });
    }
    const label = (n) => n.replace(/-/g, ' ');
    const cur = () => (state.input ? String(state.input.value || '').replace(/^undraw_/, '') : '');
    function card(n) {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'cesSvgCard' + (n === cur() ? ' cesOn' : '');
      b.setAttribute('role', 'option');
      b.setAttribute('aria-selected', n === cur() ? 'true' : 'false');
      b.dataset.name = n;
      b.title = label(n);
      b.innerHTML = '<span class="cesSvgPic"></span><span class="cesSvgName"></span><span class="cesSvgTick dashicons dashicons-yes" aria-hidden="true"></span>';
      b.querySelector('.cesSvgName').textContent = label(n);
      return b;
    }
    const CHUNK = 36;
    function renderMore() {
      if (state.shown >= state.list.length) return;
      state.list.slice(state.shown, state.shown + CHUNK).forEach((n) => {
        const c = card(n);
        grid.appendChild(c);
        if (seen) seen.observe(c);
        else paintCard(c);
      });
      state.shown = Math.min(state.list.length, state.shown + CHUNK);
    }
    function filter() {
      const s = q.value.trim().toLowerCase();
      let list = state.f === 'recent' ? recentSvg().filter((n) => all.includes(n)) : all;
      const tp = SVG_TOPICS.find((x) => x[0] === state.f);
      if (tp) list = list.filter((n) => tp[2].test(n));
      if (s) {
        const words = s.split(/\s+/);
        list = list.filter((n) => words.every((w) => label(n).includes(w)) || SVG_TOPICS.some((x) => x[1].toLowerCase().includes(s) && x[2].test(n)));
      }
      // the chosen one first when nothing narrows the list
      const c = cur();
      if (!s && !state.f && c && list.includes(c)) list = [c, ...list.filter((n) => n !== c)];
      state.list = list;
      grid.textContent = '';
      state.shown = 0;
      renderMore();
      none.hidden = list.length > 0;
    }
    if (window.IntersectionObserver) {
      new IntersectionObserver((ents) => ents.some((x) => x.isIntersecting) && renderMore(), { root: el.querySelector('.cesIconPickBody'), rootMargin: '400px' }).observe(more);
    } else {
      el.querySelector('.cesIconPickBody').addEventListener('scroll', renderMore);
    }
    function close() {
      el.hidden = true;
      document.documentElement.classList.remove('cesIconPickOpen');
      const back = state.last;
      state.input = null;
      if (back && back.focus) back.focus();
    }
    function choose(n) {
      const input = state.input;
      close();
      if (!input || !n) return;
      input.value = 'undraw_' + n;
      fire(input);
      $(input).trigger('change');
      try {
        localStorage.setItem(RECENT_SVG, JSON.stringify([n, ...recentSvg().filter((x) => x !== n)].slice(0, 12)));
      } catch (e) {}
    }
    el.addEventListener('click', (e) => {
      const c = e.target.closest('.cesSvgCard');
      if (c) return choose(c.dataset.name);
      if (e.target.closest('.cesIconPickX') || e.target.classList.contains('cesIconPickBg')) return close();
      const cat = e.target.closest('.cesIconPickCats [data-f]');
      if (cat) {
        el.querySelectorAll('.cesIconPickCats [data-f]').forEach((b) => b.classList.toggle('cesOn', b === cat));
        state.f = cat.dataset.f;
        filter();
      }
    });
    let timer = 0;
    q.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(filter, 100);
    });
    el.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        close();
        return;
      }
      if (e.key === 'Enter' || e.key === ' ') {
        const on = document.activeElement && document.activeElement.closest('.cesSvgCard');
        if (on) {
          e.preventDefault();
          choose(on.dataset.name);
          return;
        }
        // the search with one result left: Enter takes it
        if (e.key === 'Enter' && document.activeElement === q) {
          e.preventDefault();
          if (state.list.length === 1) choose(state.list[0]);
          return;
        }
      }
      if (e.key === 'ArrowDown' && document.activeElement === q) {
        e.preventDefault();
        const first = grid.querySelector('.cesSvgCard');
        if (first) first.focus();
        return;
      }
      const it = document.activeElement && document.activeElement.closest('.cesSvgCard');
      if (!it || !/^Arrow(Left|Right|Up|Down)$/.test(e.key)) return;
      e.preventDefault();
      const items = [...grid.children];
      const i = items.indexOf(it);
      const cols = Math.max(1, items.filter((x) => x.offsetTop === it.offsetTop).length);
      let n = i + (e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : e.key === 'ArrowDown' ? cols : -cols);
      if (n >= items.length) {
        renderMore();
        n = Math.min(n, grid.children.length - 1);
      }
      if (n < 0) {
        q.focus();
        return;
      }
      const next = grid.children[n];
      if (next) {
        next.focus();
        next.scrollIntoView({ block: 'nearest' });
      }
    });
    // Esc wherever the focus is while the window is open
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !el.hidden && !e.defaultPrevented) {
        e.preventDefault();
        close();
      }
    });
    el.querySelector('.cesIconPickBox').addEventListener('keydown', (e) => {
      if (e.key !== 'Tab') return;
      const f = [...el.querySelectorAll('button, input')].filter((x) => x.offsetParent !== null);
      if (!f.length) return;
      if (e.shiftKey && document.activeElement === f[0]) {
        e.preventDefault();
        f[f.length - 1].focus();
      } else if (!e.shiftKey && document.activeElement === f[f.length - 1]) {
        e.preventDefault();
        f[0].focus();
      }
    });
    return {
      open(input, opener) {
        state.input = input;
        state.last = opener || document.activeElement;
        state.color = svgColor(input);
        q.value = '';
        state.f = '';
        el.querySelectorAll('.cesIconPickCats [data-f]').forEach((b) => b.classList.toggle('cesOn', b.dataset.f === ''));
        el.hidden = false;
        document.documentElement.classList.add('cesIconPickOpen');
        filter();
        setTimeout(() => q.focus(), 30);
      },
    };
  }
  function svgField(input) {
    if (input.dataset.cesSvgField || input.type === 'hidden' || !window.ppsgenUndrList) return;
    input.dataset.cesSvgField = '1';
    const old = input.parentElement && input.parentElement.querySelector('.ppsgenShowUndrIconBtn');
    const f = document.createElement('div');
    f.className = 'cesIconField cesSvgField';
    f.innerHTML = `<button type="button" class="cesIconTile cesSvgTile" title="${esc(t('svgChange', 'Change illustration'))}" aria-label="${esc(t('svgChange', 'Change illustration'))}"></button>
      <span class="cesIconFieldName"></span>
      <button type="button" class="cesIconChange">${esc(t('iconChangeBtn', 'Change'))}</button>
      <button type="button" class="cesIconClear" title="${esc(t('svgClear', 'Remove illustration'))}" aria-label="${esc(t('svgClear', 'Remove illustration'))}"><span class="dashicons dashicons-no-alt"></span></button>`;
    input.insertAdjacentElement('beforebegin', f);
    input.classList.add('cesIconInputHidden');
    if (old) old.classList.add('cesIconInputHidden');
    let painted = '';
    const paint = () => {
      const v = String(input.value || '').trim();
      const name = v.replace(/^undraw_/, '');
      f.classList.toggle('cesIconFieldEmpty', !v);
      f.querySelector('.cesIconFieldName').textContent = v ? name.replace(/-/g, ' ') : t('svgNoneSet', 'No illustration');
      f.querySelector('.cesIconClear').hidden = !v;
      const tile = f.querySelector('.cesSvgTile');
      const key = v + '|' + svgColor(input);
      if (key === painted) return;
      painted = key;
      tile.textContent = '';
      if (!v) return;
      svgMarkup(name).then((svg) => {
        if (!svg || String(input.value || '').replace(/^undraw_/, '') !== name) return;
        svg.setAttribute('aria-hidden', 'true');
        svg.style.setProperty('--primary-svg-color', svgColor(input));
        tile.textContent = '';
        tile.appendChild(svg);
      });
    };
    f.addEventListener('click', (e) => {
      if (e.target.closest('.cesSvgTile, .cesIconChange')) {
        if (!svgPicker) svgPicker = buildSvgPicker();
        svgPicker.open(input, e.target.closest('button'));
      } else if (e.target.closest('.cesIconClear')) {
        input.value = '';
        fire(input);
        $(input).trigger('change');
        paint();
      }
    });
    input.addEventListener('change', paint);
    input.addEventListener('input', paint);
    // the colour field of the element repaints the tile
    $(document).on('change input', 'input[name="svg_icon_color"]', () => setTimeout(paint, 30));
    input._cesPaint = paint;
    paint();
  }

  /* ---------------------------------------------------------------- the panel */
  function unitsOf(area) {
    return [...area.children].filter((u) => u.matches('.ppsgenComponentRow') || (u.matches('[data-toggle-name]') && u.querySelector('.ppsgenComponentRow')));
  }
  function firstRow(unit) {
    return unit.matches('.ppsgenComponentRow') ? unit : unit.querySelector('.ppsgenComponentRow');
  }
  function group(cls, title, details) {
    const g = document.createElement(details ? 'details' : 'div');
    g.className = 'cesElGrp ' + cls;
    if (details) g.innerHTML = `<summary class="cesElGrpHead"><span>${esc(title)}</span><span class="dashicons dashicons-arrow-down-alt2"></span></summary><div class="cesElGrpBody"></div>`;
    else g.innerHTML = (title ? `<div class="cesElGrpHead"><span>${esc(title)}</span></div>` : '') + '<div class="cesElGrpBody"></div>';
    return g;
  }
  const body = (g) => g.querySelector('.cesElGrpBody');
  const copyTypeAttrs = (from, to) => ['data-field-type', 'data-field-type-hide'].forEach((a) => from.hasAttribute(a) && to.setAttribute(a, from.getAttribute(a)));

  const DEVICES = [
    ['mob', 'smartphone', 'Phone'],
    ['tab', 'tablet', 'Tablet'],
    ['pc', 'desktop', 'Desktop'],
  ];
  const WIDTHS = [
    [12, 'Full'],
    [9, '¾'],
    [8, '⅔'],
    [6, '½'],
    [4, '⅓'],
    [3, '¼'],
  ];

  // Width per device (col_mob / col_tab / col_pc) and "Show on" (show_*): one line each
  function buildLayout(colsRow, showRow) {
    const rows = [];
    if (colsRow) {
      const sel = {};
      DEVICES.forEach(([d]) => (sel[d] = colsRow.querySelector(`select[name$="col_${d}"]`)));
      if (DEVICES.every(([d]) => sel[d])) {
        const r = document.createElement('div');
        r.className = 'ppsgenComponentRow cesElWidthRow';
        copyTypeAttrs(colsRow, r);
        r.innerHTML = `<div class="cesElLine"><span class="cesElCap">${esc(t('width', 'Width'))}</span>
          <div class="cesSegSel cesElDev" role="radiogroup" aria-label="${esc(t('screen', 'Screen'))}">${DEVICES.map(([d, ic, n]) => `<button type="button" class="cesSegBtn" role="radio" data-dev="${d}" title="${esc(t('dev_' + d, n))}" aria-label="${esc(t('dev_' + d, n))}"><span class="dashicons dashicons-${ic}"></span></button>`).join('')}</div></div>
          <div class="cesElLine"><div class="cesSegSel cesElW" role="radiogroup" aria-label="${esc(t('width', 'Width'))}">${WIDTHS.map(([v, n]) => `<button type="button" class="cesSegBtn cesSegText" role="radio" data-w="${v}" title="${esc(v + '/12')}">${esc(v === 12 ? t('full', 'Full') : n)}</button>`).join('')}</div>
          <label class="cesElCustom" title="${esc(t('colsHint', 'Columns out of 12'))}"><span>${esc(t('custom', 'Custom'))}</span></label></div>`;
        const custom = r.querySelector('.cesElCustom');
        DEVICES.forEach(([d]) => {
          sel[d].dataset.dev = d;
          custom.appendChild(sel[d]);
        });
        let dev = 'pc';
        try {
          dev = localStorage.getItem('cesElDev') || 'pc';
        } catch (e) {}
        if (!sel[dev]) dev = 'pc';
        const sync = () => {
          r.querySelectorAll('.cesElDev .cesSegBtn').forEach((b) => {
            const on = b.dataset.dev === dev;
            b.classList.toggle('cesOn', on);
            b.setAttribute('aria-checked', on ? 'true' : 'false');
          });
          DEVICES.forEach(([d]) => (sel[d].hidden = d !== dev));
          const v = parseInt(sel[dev].value, 10) || 12;
          r.querySelectorAll('.cesElW .cesSegBtn').forEach((b) => {
            const on = +b.dataset.w === v;
            b.classList.toggle('cesOn', on);
            b.setAttribute('aria-checked', on ? 'true' : 'false');
          });
          custom.classList.toggle('cesOn', !WIDTHS.some(([w]) => w === v));
        };
        r.addEventListener('click', (e) => {
          const d = e.target.closest('[data-dev]');
          if (d && d.classList.contains('cesSegBtn')) {
            dev = d.dataset.dev;
            try {
              localStorage.setItem('cesElDev', dev);
            } catch (er) {}
            // the builder's own screen buttons follow, so the canvas shows the width being edited
            const own = document.querySelector(`.ppsgenCfbSizeChangerBtn${dev === 'mob' ? 'Mob' : dev === 'tab' ? 'Tab' : 'Pc'}`);
            if (own && own.offsetParent !== null && !own.classList.contains('active')) own.click();
            sync();
            return;
          }
          const w = e.target.closest('[data-w]');
          if (w) {
            sel[dev].value = String(w.dataset.w);
            fire(sel[dev]);
            $(sel[dev]).trigger('change');
            sync();
          }
        });
        DEVICES.forEach(([d]) => sel[d].addEventListener('change', sync));
        r._cesSync = sync;
        sync();
        rows.push(r);
      }
    }
    if (showRow) {
      const cbs = {};
      DEVICES.forEach(([d]) => (cbs[d] = showRow.querySelector(`input[type="checkbox"][name$="show_${d}"]`)));
      if (DEVICES.every(([d]) => cbs[d])) {
        const r = document.createElement('div');
        r.className = 'ppsgenComponentRow cesElShowRow';
        copyTypeAttrs(showRow, r);
        r.innerHTML = `<div class="cesElLine"><span class="cesElCap">${esc(t('showOn', 'Show on'))}</span><div class="cesElShow"></div></div>`;
        const holder = r.querySelector('.cesElShow');
        DEVICES.forEach(([d, ic, n]) => {
          const chip = document.createElement('span');
          chip.className = 'cesElDevChip';
          chip.setAttribute('role', 'switch');
          chip.tabIndex = 0;
          chip.title = t('dev_' + d, n);
          chip.innerHTML = `<span class="dashicons dashicons-${ic}"></span><span>${esc(t('dev_' + d, n))}</span>`;
          const wrap = cbs[d].closest('.ppsgenSwitchWrapper') || cbs[d];
          chip.appendChild(wrap);
          holder.appendChild(chip);
        });
        const sync = () => holder.querySelectorAll('.cesElDevChip').forEach((c) => c.setAttribute('aria-checked', c.querySelector('input[type="checkbox"]').checked ? 'true' : 'false'));
        holder.addEventListener('change', sync);
        r._cesSync = sync;
        sync();
        rows.push(r);
      }
    }
    return rows;
  }

  function toChip(row) {
    row.classList.add('cesElChip');
    row.setAttribute('role', 'switch');
    row.tabIndex = 0;
    const cb = row.querySelector('input[type="checkbox"]');
    const sync = () => row.setAttribute('aria-checked', cb && cb.checked ? 'true' : 'false');
    if (cb) cb.addEventListener('change', sync);
    row._cesSync = sync;
    sync();
  }

  function buildHead(c) {
    const head = document.createElement('div');
    head.className = 'cesElHead';
    const notice = c.querySelector(':scope > .ppsgenCffOptionContainerSubtitle');
    const noteText = notice ? notice.textContent.replace(/\s+/g, ' ').trim() : '';
    head.innerHTML = `<span class="cesElHeadIco dashicons"></span><span class="cesElHeadType"></span>${noteText ? `<span class="cesElHeadInfo dashicons dashicons-info-outline" tabindex="0" title="${esc(noteText)}" aria-label="${esc(noteText)}"></span>` : ''}<span class="cesElHeadActs"></span>`;
    const acts = head.querySelector('.cesElHeadActs');
    const btns = c.querySelector(':scope > .ppsgenCffActionBtns');
    const mk = (src, cls, icon, label) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'cesElAct ' + cls;
      b.title = label;
      b.setAttribute('aria-label', label);
      b.innerHTML = `<span class="dashicons dashicons-${icon}"></span>`;
      b.addEventListener('click', (e) => {
        e.preventDefault();
        const real = src();
        if (real) $(real).trigger('click');
      });
      acts.appendChild(b);
      return b;
    };
    if (btns) {
      btns.classList.add('cesElGone');
      mk(() => btns.querySelector('.ppsgenCffDuplicateBtn:not(.cesBlockSave)'), 'cesElDup', 'admin-page', t('duplicate', 'Duplicate'));
      // "Save as block" is added by the blocks script; the button shows once it exists
      const save = mk(() => btns.querySelector('.cesBlockSave'), 'cesElSave', 'star-filled', t('saveBlock', 'Save as block'));
      const has = () => (save.hidden = !btns.querySelector('.cesBlockSave'));
      has();
      new MutationObserver(has).observe(btns, { childList: true });
      mk(() => btns.querySelector('.ppsgenCffDeleteBtn'), 'cesElDel', 'trash', t('delete', 'Delete'));
    }
    const title = c.querySelector(':scope > .ppsgenCffOptionContainerTitle');
    if (title) title.classList.add('cesElGone');
    if (notice) notice.classList.add('cesElGone');
    c.insertBefore(head, (title && title.nextSibling) || c.firstChild);
    return head;
  }

  function build(c) {
    if (c.dataset.cesEl || !c.querySelector('[name="field_type"]')) return;
    c.dataset.cesEl = '1';
    c.classList.add('cesElPanel');
    const isForm = !!c.closest('.ppsgenFormFieldsRight');
    const head = buildHead(c);
    let general = c.querySelector(':scope > .ppsgenComponentListTab[data-tab="general"]');
    let design = c.querySelector(':scope > .ppsgenComponentListTab[data-tab="design"]');
    const hadTabs = !!general;
    const outside = unitsOf(c);
    if (!general) {
      // forms: General / Design like the popup
      const segs = document.createElement('div');
      segs.className = 'ppsgenComponentListTabBtns cesElSegs';
      segs.innerHTML = `<div class="ppsgenComponentListTabBtn ppsgenComponentListTabBtnActive" data-tab="general">${esc(t('general', 'General'))}</div><div class="ppsgenComponentListTabBtn" data-tab="design">${esc(t('design', 'Design'))}</div>`;
      general = document.createElement('div');
      general.className = 'ppsgenComponentListTab ppsgenComponentListTabActive cesElPane';
      general.dataset.tab = 'general';
      design = document.createElement('div');
      design.className = 'ppsgenComponentListTab cesElPane';
      design.dataset.tab = 'design';
      head.insertAdjacentElement('afterend', segs);
      segs.insertAdjacentElement('afterend', general);
      general.insertAdjacentElement('afterend', design);
      outside.forEach((u) => general.appendChild(u));
      segs.addEventListener('click', (e) => {
        const b = e.target.closest('[data-tab]');
        if (!b) return;
        segs.querySelectorAll('[data-tab]').forEach((x) => x.classList.toggle('ppsgenComponentListTabBtnActive', x === b));
        [general, design].forEach((p) => p.classList.toggle('ppsgenComponentListTabActive', p.dataset.tab === b.dataset.tab));
        c._cesRefresh && c._cesRefresh();
      });
    }
    // what stood above the tabs (Display Settings: columns, screens, width) is layout
    const layoutUnits = hadTabs ? outside : [];
    const chips = group('cesElChips', '', false);
    const layout = group('cesElLayout', t('layout', 'Layout'), false);
    const adv = group('cesElAdv', t('advanced', 'Advanced'), true);
    const iconG = group('cesElIcon', t('icon', 'Icon'), false);
    const alignG = group('cesElAlign', t('alignment', 'Alignment'), false);
    let colsRow = null;
    let showRow = null;
    const units = [...layoutUnits, ...unitsOf(general)];
    units.forEach((u) => {
      const row = firstRow(u);
      if (!row) return;
      const n = names(row);
      const lonely = !n.length;
      if (lonely && row.querySelector('.ppsgenComponentListTitle')) {
        // "Display Settings", "General Settings", "Specific Element Settings": the groups say it now
        row.classList.add('cesElGone');
        return;
      }
      if (n.some((x) => /^col_(mob|tab|pc)$/.test(x))) {
        colsRow = row;
        return;
      }
      if (n.some((x) => /^show_(mob|tab|pc)$/.test(x))) {
        showRow = row;
        return;
      }
      if (n.length === 1 && CHIP.test(n[0]) && u === row) {
        toChip(row);
        body(chips).appendChild(row);
        return;
      }
      if (n.length && n.every((x) => ADV.test(x))) {
        body(adv).appendChild(u);
        return;
      }
      if (isForm && n.length && n.every((x) => FORM_DESIGN.test(x))) {
        body(/icon/.test(n[0]) ? iconG : alignG).appendChild(u);
        return;
      }
      if (layoutUnits.includes(u)) body(layout).appendChild(u);
    });
    // the width line first, then "Show on", then the rest (email: width, max width, display type)
    buildLayout(colsRow, showRow)
      .reverse()
      .forEach((r) => body(layout).insertBefore(r, body(layout).firstChild));
    [colsRow, showRow].forEach((r) => r && r.parentElement && r.remove());
    general.insertBefore(chips, general.firstChild);
    general.appendChild(layout);
    general.appendChild(adv);
    if (isForm) {
      design.insertBefore(alignG, design.firstChild);
      design.insertBefore(iconG, design.firstChild);
    }
    // Advanced: short fields two to a line
    adv.open = false;
    try {
      adv.open = localStorage.getItem('cesElAdvOpen') === '1';
    } catch (e) {}
    adv.addEventListener('toggle', () => {
      try {
        localStorage.setItem('cesElAdvOpen', adv.open ? '1' : '0');
      } catch (e) {}
    });
    c.querySelectorAll('select').forEach(segmentize);
    c.querySelectorAll('input.ppsgenIconInput, input[name="icon_class"], input[name$="[icon_class]"]').forEach(iconField);
    c.querySelectorAll('input.ppsgenSvgIconInput, input[name="svg_icon"]').forEach(svgField);

    const typeInput = c.querySelector('[name="field_type"]');
    let pending = 0;
    const refresh = () => {
      pending = 0;
      // popups and emails: "textarea" is their text block, a form's is a field
      const [label, icon] = typeInfo(!isForm && typeInput.value === 'textarea' ? 'description' : typeInput.value);
      head.querySelector('.cesElHeadType').textContent = label;
      head.querySelector('.cesElHeadIco').className = 'cesElHeadIco dashicons dashicons-' + icon;
      [chips, layout, adv, iconG, alignG].forEach((g) => {
        g.hidden = ![...body(g).querySelectorAll('.ppsgenComponentRow')].some((r) => shown(r) && (!r.closest('[data-toggle-name]') || r.closest('[data-toggle-name]').style.display !== 'none'));
      });
      // a form field with nothing in Design (a title, a divider) keeps one segment
      if (isForm) {
        const segs = c.querySelector('.cesElSegs');
        const empty = iconG.hidden && alignG.hidden;
        segs.hidden = empty;
        if (empty && design.classList.contains('ppsgenComponentListTabActive')) segs.querySelector('[data-tab="general"]').click();
      }
      c.querySelectorAll('select[data-ces-seg]').forEach((s) => s._cesSync && s._cesSync());
      c.querySelectorAll('.cesElWidthRow, .cesElShowRow, .cesElChip').forEach((r) => r._cesSync && r._cesSync());
      c.querySelectorAll('input[data-ces-icon-field], input[data-ces-svg-field]').forEach((i) => i._cesPaint && i._cesPaint());
    };
    const later = () => {
      if (!pending) pending = setTimeout(refresh, 30);
    };
    c._cesRefresh = refresh;
    typeInput.addEventListener('change', later);
    new MutationObserver(later).observe(c, { attributes: true, attributeFilter: ['style'], subtree: true });
    c.addEventListener('change', later);
    refresh();
  }

  // chips and device chips: a click or Space / Enter toggles the switch inside
  function toggleIn(el) {
    const cb = el.querySelector('input[type="checkbox"]');
    if (cb && !cb.disabled) cb.click();
  }
  $(document).on('click', '.cesElChip, .cesElDevChip', function (e) {
    if ($(e.target).closest('label, input, .ppsgenComponentLabelDesc').length) return;
    toggleIn(this);
  });
  $(document).on('keydown', '.cesElChip, .cesElDevChip', function (e) {
    if (e.target !== this || (e.key !== ' ' && e.key !== 'Enter')) return;
    e.preventDefault();
    toggleIn(this);
  });

  function scan() {
    if (!document.body.classList.contains('ppsgen-ui')) return;
    document.querySelectorAll('.ppsgenCffOptionContainer').forEach(build);
    // icon class fields outside the element panels (contact field settings)
    document.querySelectorAll('input.ppsgenIconInput').forEach(iconField);
    document.querySelectorAll('input.ppsgenSvgIconInput').forEach(svgField);
    // the builders' "+" (a div): a name, a tooltip and the keyboard
    document.querySelectorAll('.ppsgenCfbAddFieldBtn:not([data-ces-add])').forEach((b) => {
      b.setAttribute('data-ces-add', '1');
      b.setAttribute('role', 'button');
      b.setAttribute('tabindex', '0');
      b.title = t('addElement', 'Add element');
      b.setAttribute('aria-label', t('addElement', 'Add element'));
      b.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          b.click();
        }
      });
    });
  }
  $(function () {
    scan();
    let n = 0;
    const tick = setInterval(() => {
      scan();
      if (++n > 10) clearInterval(tick);
    }, 600);
  });
  window.ppsgenElPanelScan = scan;
})(window.jQuery);
