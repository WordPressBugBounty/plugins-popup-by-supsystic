/*
 * CES admin look 2026-12 (CES 2.4): a wrapper around the existing settings fields. Nothing here has a name or is
 * saved: every control writes into the field that already exists and fires input + change on it, so saving, the live
 * preview and the old scripts see exactly what they saw before.
 *  - number + unit: the unit select sits inside the number box as a suffix, a slider follows (writes the number);
 *  - colour: the same text field + its swatch, plus an opacity slider that rewrites rgba() in that field;
 *  - sides (padding / margin: top, right, bottom, left): a box with each value at its side and a "link sides" lock;
 *  - Design tabs: rows grouped into collapsible cards with icons (Size, Spacing, Border, Background, Shadow, Text…).
 * Runs on load and on every settings panel the editors add later (MutationObserver); each element is done once.
 */
(function ($) {
  'use strict';
  if (!$) return;

  const L = window.ppsgenUiL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);
  const UNITS = ['px', 'percent', '%', 'em', 'rem', 'vw', 'vh', 'vmin', 'vmax', 'pt', 'pc', 'cm', 'mm', 'in', 'ex', 'ch'];

  function fire(el) {
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
    if (window.jQuery) window.jQuery(el).trigger('change');
  }

  function fieldKey(el) {
    const n = el.getAttribute('name') || '';
    const m = n.match(/\[([^\]]+)\](?:\[([^\]]+)\])?$/);
    return (m ? (m[1] + (m[2] ? '.' + m[2] : '')) : n).toLowerCase();
  }

  // Slider range for a number field: by what the field sets and its unit
  function rangeFor(key, unit, input) {
    const rel = unit === 'percent' || unit === '%' || unit === 'vw' || unit === 'vh' || unit === 'vmin' || unit === 'vmax';
    const em = unit === 'em' || unit === 'rem';
    let r = { min: 0, max: rel ? 100 : em ? 10 : 200, step: em ? 0.1 : 1 };
    if (/opacity|alpha/.test(key)) r = { min: 0, max: 100, step: 1 };
    else if (/radius/.test(key)) r = { min: 0, max: rel ? 50 : em ? 5 : 100, step: em ? 0.1 : 1 };
    else if (/shadow/.test(key) && /(^|\.|_)(x|y|h|v|offset|spread|top|right|bottom)$/.test(key)) r = { min: -50, max: 50, step: 1 };
    else if (/shadow|blur|filter_size/.test(key)) r = { min: 0, max: 60, step: 1 };
    else if (/border/.test(key) && !/radius/.test(key)) r = { min: 0, max: 20, step: 1 };
    else if (/font_size|fontsize|font\.size|text_size|icon_size|(^|\.|_)size$/.test(key)) r = { min: rel ? 50 : em ? 0.5 : 8, max: rel ? 300 : em ? 6 : 96, step: em ? 0.1 : 1 };
    else if (/line_height|letter/.test(key)) r = { min: 0, max: em ? 4 : 60, step: em ? 0.1 : 1 };
    else if (/padding|margin|gap|indent|offset|top|left|right|bottom/.test(key)) r = { min: 0, max: rel ? 50 : em ? 6 : 120, step: em ? 0.1 : 1 };
    else if (/width|height/.test(key)) r = { min: 0, max: rel ? 100 : em ? 60 : 1600, step: em ? 0.1 : 1 };
    const mn = parseFloat(input.getAttribute('min'));
    const mx = parseFloat(input.getAttribute('max'));
    if (!isNaN(mn)) r.min = mn;
    if (!isNaN(mx) && mx > r.min) r.max = mx;
    return r;
  }

  function paintRange(range) {
    const min = parseFloat(range.min) || 0;
    const max = parseFloat(range.max) || 100;
    const v = parseFloat(range.value) || 0;
    range.style.setProperty('--p', Math.max(0, Math.min(100, ((v - min) / (max - min || 1)) * 100)) + '%');
  }

  function unitSelectAfter(input) {
    const n = input.nextElementSibling;
    if (!n || n.tagName !== 'SELECT') return null;
    const vals = [...n.options].map((o) => o.value.toLowerCase());
    return vals.length && vals.every((v) => UNITS.includes(v) || v === 'auto' || v === '') && vals.some((v) => v === 'px') ? n : null;
  }

  // ---- number (+ unit) → box with suffix + slider ----
  function enhanceNumber(input) {
    if (input.dataset.cesUi || input.closest('.cesSides') || input.type === 'hidden') return;
    input.dataset.cesUi = '1';
    const unit = unitSelectAfter(input);
    const box = document.createElement('span');
    box.className = 'cesNum' + (unit ? ' cesNumUnit' : '');
    input.parentNode.insertBefore(box, input);
    box.appendChild(input);
    if (unit) {
      unit.dataset.cesUi = '1';
      box.appendChild(unit);
    }
    const key = fieldKey(input);
    if (/(^|\.)(z_index|zindex|columns|order|delay|seconds|days|count|limit|times|step)/.test(key)) return;
    const range = document.createElement('input');
    range.type = 'range';
    range.className = 'cesRange';
    range.tabIndex = -1;
    range.setAttribute('aria-hidden', 'true');
    const setup = () => {
      const r = rangeFor(key, unit ? unit.value : 'px', input);
      range.min = r.min;
      range.max = r.max;
      range.step = r.step;
      const v = parseFloat(input.value);
      range.value = isNaN(v) ? r.min : Math.max(r.min, Math.min(r.max, v));
      paintRange(range);
    };
    setup();
    box.parentNode.insertBefore(range, box.nextSibling);
    range.addEventListener('input', () => {
      input.value = range.value;
      paintRange(range);
      fire(input);
    });
    input.addEventListener('input', () => {
      const v = parseFloat(input.value);
      if (!isNaN(v)) {
        range.value = v;
        paintRange(range);
      }
    });
    if (unit) unit.addEventListener('change', setup);
  }

  // ---- colour: opacity slider that rewrites rgba() in the same field ----
  function parseColor(s) {
    s = String(s || '').trim();
    let m = s.match(/^#([0-9a-f]{3,8})$/i);
    if (m) {
      let h = m[1];
      if (h.length === 3 || h.length === 4) h = h.split('').map((c) => c + c).join('');
      return { r: parseInt(h.slice(0, 2), 16), g: parseInt(h.slice(2, 4), 16), b: parseInt(h.slice(4, 6), 16), a: h.length === 8 ? parseInt(h.slice(6, 8), 16) / 255 : 1 };
    }
    m = s.match(/^rgba?\(\s*([\d.]+)[ ,]+([\d.]+)[ ,]+([\d.]+)(?:[ ,/]+([\d.]+%?))?\s*\)$/i);
    if (m) {
      let a = m[4] === undefined ? 1 : m[4].endsWith('%') ? parseFloat(m[4]) / 100 : parseFloat(m[4]);
      return { r: +m[1], g: +m[2], b: +m[3], a: isNaN(a) ? 1 : a };
    }
    return null;
  }

  function enhanceColor(wrap) {
    if (wrap.dataset.cesUi) return;
    // Email templates: many mail apps ignore transparency, so no opacity slider there
    if (/[?&]tab=eca_/.test(location.search)) return;
    const text = wrap.querySelector('.ppsgenColorInputText');
    if (!text) return;
    wrap.dataset.cesUi = '1';
    const box = document.createElement('span');
    box.className = 'cesAlpha';
    box.title = t('opacity', 'Opacity');
    const range = document.createElement('input');
    range.type = 'range';
    range.className = 'cesRange cesRangeAlpha';
    range.min = 0;
    range.max = 100;
    range.step = 1;
    range.tabIndex = -1;
    const out = document.createElement('span');
    out.className = 'cesAlphaVal';
    const lab = document.createElement('span');
    lab.className = 'cesNumLabel';
    lab.textContent = t('opacity', 'Opacity');
    box.appendChild(lab);
    box.appendChild(range);
    box.appendChild(out);
    // compact: swatch, code and an opacity chip in one pill; the slider opens under the chip
    const chip = document.createElement('button');
    chip.type = 'button';
    chip.className = 'cesAlphaChip';
    chip.title = t('opacity', 'Opacity');
    box.classList.add('cesPop', 'cesPopSm');
    box.hidden = true;
    const group = document.createElement('span');
    group.className = 'cesColorGroup';
    wrap.parentNode.insertBefore(group, wrap);
    group.appendChild(wrap);
    group.appendChild(chip);
    group.appendChild(box);
    chip.addEventListener('click', (e) => {
      e.preventDefault();
      togglePop(box, chip);
    });
    const read = () => {
      const c = parseColor(text.value);
      chip.disabled = !c;
      chip.classList.toggle('cesAlphaOff', !c);
      const a = c ? Math.round(c.a * 100) : 100;
      range.value = a;
      out.textContent = a + '%';
      chip.textContent = a + '%';
      range.style.setProperty('--ces-c', c ? `rgb(${c.r},${c.g},${c.b})` : 'transparent');
      paintRange(range);
    };
    read();
    range.addEventListener('input', () => {
      const c = parseColor(text.value) || { r: 0, g: 0, b: 0, a: 1 };
      const a = Math.round(range.value) / 100;
      text.value = a >= 1 ? `rgba(${c.r},${c.g},${c.b},1)` : `rgba(${c.r},${c.g},${c.b},${a})`;
      out.textContent = Math.round(range.value) + '%';
      chip.textContent = out.textContent;
      paintRange(range);
      fire(text);
    });
    text.addEventListener('input', read);
    text.addEventListener('change', read);
    // The swatch picker writes the field without events: read it back when the picker is used
    wrap.addEventListener('mouseup', () => setTimeout(read, 30));
    wrap.addEventListener('keyup', () => setTimeout(read, 30));
    $(document).on('mouseup.cesUiAlpha', () => {
      if (document.activeElement && wrap.contains(document.activeElement)) setTimeout(read, 30);
    });
    setInterval(() => {
      if (box.isConnected && text.value !== box.dataset.last) {
        box.dataset.last = text.value;
        read();
      }
    }, 700);
  }

  // ---- sides: top / right / bottom / left in one box with a "link sides" lock ----
  const SIDES = ['top', 'right', 'bottom', 'left'];
  function enhanceSides(holder) {
    if (holder.dataset.cesUi || holder.querySelector('.cesSides')) return;
    const inputs = {};
    // data[..][padding][top] (Design tabs) or padding_top (element settings, two sides per line)
    holder.querySelectorAll('input[type="number"][name]').forEach((i) => {
      const m = (i.getAttribute('name') || '').match(/(?:\[|_)(top|right|bottom|left)\]?$/);
      if (m && !inputs[m[1]]) inputs[m[1]] = i;
    });
    if (SIDES.some((s) => !inputs[s])) return;
    // Only spacing is "sides": a shadow's four numbers are X, Y, blur and spread (labelled instead, see shadowLabels)
    if (!/margin|padding/i.test(inputs.top.name || '')) return;
    holder.dataset.cesUi = '1';
    const kind = /margin/i.test(inputs.top.name) ? 'margin' : /padding/i.test(inputs.top.name) ? 'padding' : 'sides';
    const box = document.createElement('div');
    box.className = 'cesSides cesSides-' + kind;
    box.setAttribute('data-ces-name', kind === 'margin' ? t('margin', 'margin') : kind === 'padding' ? t('padding', 'padding') : '');
    const inner = document.createElement('div');
    inner.className = 'cesSidesInner';
    inner.textContent = kind === 'margin' ? t('margin', 'margin') : kind === 'padding' ? t('padding', 'padding') : '';
    box.appendChild(inner);
    SIDES.forEach((s) => {
      const cell = document.createElement('span');
      cell.className = 'cesSide cesSide-' + s;
      const i = inputs[s];
      const unit = i.nextElementSibling && i.nextElementSibling.tagName === 'SELECT' ? i.nextElementSibling : null;
      i.dataset.cesUi = '1';
      cell.appendChild(i);
      if (unit) {
        unit.dataset.cesUi = '1';
        cell.appendChild(unit);
      }
      box.appendChild(cell);
    });
    const lock = document.createElement('button');
    lock.type = 'button';
    lock.className = 'cesSidesLink';
    lock.title = t('linkSides', 'Link sides: one value for all four');
    lock.innerHTML = '<span class="dashicons dashicons-admin-links"></span>';
    const same = () => SIDES.every((s) => inputs[s].value === inputs.top.value);
    if (same()) lock.classList.add('cesOn');
    lock.addEventListener('click', () => {
      lock.classList.toggle('cesOn');
      if (lock.classList.contains('cesOn')) {
        SIDES.forEach((s) => {
          if (s !== 'top' && inputs[s].value !== inputs.top.value) {
            inputs[s].value = inputs.top.value;
            fire(inputs[s]);
          }
        });
      }
    });
    box.appendChild(lock);
    SIDES.forEach((s) => {
      inputs[s].addEventListener('input', () => {
        if (!lock.classList.contains('cesOn')) return;
        SIDES.forEach((o) => {
          if (o !== s && inputs[o].value !== inputs[s].value) {
            inputs[o].value = inputs[s].value;
            fire(inputs[o]);
          }
        });
      });
    });
    // The words "top / right / bottom / left" that stood between the fields are now the box itself
    const words = document.createTreeWalker(holder, NodeFilter.SHOW_TEXT);
    const blank = [];
    while (words.nextNode()) {
      const n = words.currentNode;
      // only loose words: never the text of a select's options (px, %, em…)
      if (n.textContent.trim() && !n.parentElement.closest('select, option, .cesSides, label')) blank.push(n);
    }
    blank.forEach((n) => (n.textContent = ' '));
    holder.insertBefore(box, holder.firstChild);
    // lines left empty by the move (element settings: two sides per line) go away
    [...holder.children].forEach((c) => {
      if (c !== box && !c.querySelector('input, select, textarea, button') && !c.textContent.trim()) c.classList.add('cesPopLeft');
    });
  }

  // ---- Design tabs: cards ----
  const GROUPS = [
    ['overlay', 'Overlay', 'dashicons-format-image', /overlay/],
    ['choices', ppsgenT('Checkboxes, radios, sliders'), 'dashicons-yes-alt', /radio|cbox|checkbox|range_/],
    ['animation', 'Animation', 'dashicons-controls-play', /anim/],
    ['position', 'Position', 'dashicons-move', /contaner_position|container_position|popup_anchor|popup_push_|(^|_)position$|align/],
    ['scroll', 'Scrolling', 'dashicons-sort', /overflow|scrollbar|scroll/],
    ['border', 'Border', 'dashicons-editor-table', /border/],
    ['shadow', 'Shadow', 'dashicons-admin-appearance', /shadow/],
    ['spacing', 'Spacing', 'dashicons-editor-expand', /padding|margin|gap/],
    ['size', 'Size', 'dashicons-editor-contract', /width|height|small_screens|size_mode/],
    ['background', 'Background', 'dashicons-art', /background|(^|_)bg(_|$)|backdrop/],
    ['text', 'Text', 'dashicons-editor-textcolor', /font|text|color|letter|line_height/],
    ['close', 'Close button', 'dashicons-no-alt', /close/],
    ['buttons', 'Buttons', 'dashicons-button', /button|btn|submit/],
    ['fields', 'Fields', 'dashicons-forms', /field|input|label|placeholder/],
  ];

  function groupOf(row) {
    // The colour picker's own swatch field carries only the form prefix as its name: the real field follows it
    const named = row.querySelector('[name]:not(.ppsgen-color-result):not([type="hidden"])') || row.querySelector('[name]');
    if (!named) return null;
    const key = fieldKey(named);
    for (const g of GROUPS) if (g[3].test(key)) return g;
    return ['more', 'More', 'dashicons-admin-generic', null];
  }

  function enhanceDesignPane(pane) {
    if (pane.dataset.cesCards) return;
    const first = pane.querySelector('.ppsgenComponentRow');
    if (!first) return;
    const box = first.parentElement;
    // Units = the box's children that are settings rows or hold them (show / hide wrappers): moved whole
    const units = [...box.children].filter((u) => u.matches('.ppsgenComponentRow') || u.querySelector('.ppsgenComponentRow'));
    if (units.length < 4) return;
    pane.dataset.cesCards = '1';
    // One card per group: a setting of an earlier group further down joins that card (the order inside stays)
    const cards = {};
    let card = null;
    let cur = null;
    units.forEach((unit) => {
      const row = unit.matches('.ppsgenComponentRow') ? unit : unit.querySelector('.ppsgenComponentRow');
      const g = groupOf(row) || cur || ['more', 'More', 'dashicons-admin-generic', null];
      if (cards[g[0]]) {
        card = cards[g[0]];
        cur = g;
      } else {
        card = document.createElement('details');
        card.className = 'cesCard cesCard-' + g[0];
        card.open = true;
        card.innerHTML = '<summary class="cesCardHead"><span class="cesCardIco dashicons ' + g[2] + '"></span><span class="cesCardTitle"></span><span class="cesCardCaret dashicons dashicons-arrow-down-alt2"></span></summary><div class="cesCardBody"></div>';
        card.querySelector('.cesCardTitle').textContent = t('group_' + g[0], g[1]);
        box.insertBefore(card, unit);
        cards[g[0]] = card;
        cur = g;
      }
      card.querySelector('.cesCardBody').appendChild(unit);
    });
    // Old section titles (h3 / h4: "PRO Styles", "Radiobutton and Checkbox") are the cards' job now: a title left
    // without its settings would hang alone under the cards
    [...box.children].forEach((h) => {
      if (/^H[1-6]$/.test(h.tagName)) h.classList.add('cesStrayHead');
    });
    // Remember what the user closed, per editor
    const store = 'cesCards:' + (document.body.className.match(/ppsgen-ui/) ? location.search.replace(/[?&](id|ppsgen_tour[^&]*)=[^&]*/g, '') : '');
    let closed = [];
    try {
      closed = JSON.parse(localStorage.getItem(store) || '[]');
    } catch (e) {}
    pane.querySelectorAll('.cesCard').forEach((c) => {
      const id = [...c.classList].find((x) => x.startsWith('cesCard-'));
      if (closed.includes(id)) c.open = false;
      c.addEventListener('toggle', () => {
        const set = new Set(closed);
        if (c.open) set.delete(id);
        else set.add(id);
        closed = [...set];
        try {
          localStorage.setItem(store, JSON.stringify(closed));
        } catch (e) {}
      });
    });
  }

  // Margin and padding of the same thing: one "box in a box" (margin outside, padding inside), as in DevTools
  function nestSpacing(scope) {
    scope.querySelectorAll('.cesSides-margin').forEach((m) => {
      if (m.dataset.cesNested) return;
      const area = m.closest('.cesCardBody') || m.closest('.ppsgenComponentsList') || m.parentElement;
      const p = [...area.querySelectorAll('.cesSides-padding')].find((x) => !x.closest('.cesSides-margin'));
      if (!p) return;
      const mRow = m.closest('.ppsgenComponentRow');
      const pRow = p.closest('.ppsgenComponentRow');
      if (!mRow || !pRow || mRow === pRow) return;
      // Only the margin and padding of one element (next to each other, same name stem)
      const stem = (el) => ((el.querySelector('input[name]') || {}).name || '').replace(/\[[^\]]*(margin|padding)[^\]]*\]\[top\]$/i, '');
      if (stem(m) !== stem(p)) return;
      m.dataset.cesNested = '1';
      const inner = m.querySelector(':scope > .cesSidesInner');
      inner.textContent = '';
      inner.classList.add('cesSidesInnerBox');
      inner.appendChild(p);
      m.classList.add('cesSidesOuter');
      const mLabel = mRow.querySelector('.ppsgenComponentLabel');
      if (mLabel && !mRow.querySelector('.cesSidesCaption')) {
        const cap = document.createElement('div');
        cap.className = 'cesSidesCaption';
        cap.textContent = t('spacingCaption', ppsgenT('Outer margin around, inner padding in the middle'));
        mLabel.appendChild(cap);
      }
      pRow.classList.add('cesRowMerged');
    });
  }

  // Shadows: the numbers get their meaning (CES writes them as x = top, y = right, blur = left, spread = bottom)
  const SHADOW_ROLE = { top: ['X', ppsgenT('Horizontal offset')], right: ['Y', ppsgenT('Vertical offset')], left: [ppsgenT('Blur'), ppsgenT('Blur')], bottom: [ppsgenT('Spread'), ppsgenT('Spread')] };
  function shadowLabels(row) {
    row.querySelectorAll('input[type="number"][name]').forEach((i) => {
      if (i.dataset.cesShadow) return;
      const n = i.getAttribute('name') || '';
      if (!/shadow/i.test(n)) return;
      const m = n.match(/(?:\[|_)(top|right|bottom|left)\]?$/);
      if (!m) return;
      i.dataset.cesShadow = '1';
      const box = i.closest('.cesNum') || i;
      const lab = document.createElement('span');
      lab.className = 'cesNumLabel';
      lab.textContent = t('sh_' + m[1], SHADOW_ROLE[m[1]][0]);
      lab.title = t('sht_' + m[1], SHADOW_ROLE[m[1]][1]);
      box.parentNode.insertBefore(lab, box);
    });
  }

  // ---- small panels under a button (compact groups, colour opacity): one open at a time, outer ones stay open ----
  function closePops(keepFor) {
    document.querySelectorAll('.cesPop:not([hidden])').forEach((p) => {
      if (keepFor && p.contains(keepFor)) return;
      p.hidden = true;
      p.parentElement.classList.remove('cesPopOpen');
    });
  }
  function togglePop(pop, anchor) {
    const open = pop.hidden;
    closePops(anchor);
    if (!open) return;
    pop.hidden = false;
    pop.parentElement.classList.add('cesPopOpen');
    // under the button, kept inside the screen
    const vw = document.documentElement.clientWidth;
    const base = pop.parentElement.getBoundingClientRect().left;
    const a = anchor.getBoundingClientRect().left;
    const w = pop.getBoundingClientRect().width;
    pop.style.left = Math.round(Math.max(8, Math.min(a, vw - 8 - w)) - base) + 'px';
    // no room below: open upwards when there is room above, else bring it into view
    pop.classList.remove('cesPopUp');
    const r = pop.getBoundingClientRect();
    const ar = anchor.getBoundingClientRect();
    if (r.bottom > window.innerHeight - 8) {
      if (ar.top - r.height - 6 > 110) pop.classList.add('cesPopUp');
      else pop.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
  }
  document.addEventListener('click', (e) => {
    const el = e.target;
    if (!el.closest || el.closest('.cesPopBtn, .cesAlphaChip, .cesScBtn, .iris-picker, .wp-picker-holder')) return;
    closePops(el);
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closePops(null);
  });

  // ---- editor header "Shortcode" button: the code, extra params as chips, Copy ----
  function scBuild(pop) {
    const attrs = [...pop.querySelectorAll('.cesScChip[aria-pressed="true"]')].map((c) => c.dataset.attr);
    const code = '[' + pop.dataset.tag + ' id="' + pop.dataset.id + '"' + (attrs.length ? ' ' + attrs.join(' ') : '') + ']';
    pop.querySelector('.cesScCode').textContent = code;
    const php = pop.querySelector('.cesScPhp');
    if (php) php.textContent = "<?php echo do_shortcode('" + code + "'); ?>";
  }
  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.cssText = 'position:fixed;left:-9999px;top:0';
    document.body.appendChild(ta);
    ta.select();
    try {
      document.execCommand('copy');
    } catch (e) {}
    ta.remove();
    return Promise.resolve();
  }
  document.addEventListener('click', (e) => {
    const el = e.target;
    if (!el.closest) return;
    const btn = el.closest('.cesScBtn');
    if (btn) {
      e.preventDefault();
      const pop = btn.parentElement.querySelector('.cesScPop');
      togglePop(pop, btn);
      btn.setAttribute('aria-expanded', pop.hidden ? 'false' : 'true');
      return;
    }
    const chip = el.closest('.cesScChip');
    if (chip) {
      e.preventDefault();
      chip.setAttribute('aria-pressed', chip.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
      scBuild(chip.closest('.cesScPop'));
      return;
    }
    const copy = el.closest('.cesScCopy');
    if (copy) {
      e.preventDefault();
      const pop = copy.closest('.cesScPop');
      const text = pop.querySelector(copy.dataset.copy === 'php' ? '.cesScPhp' : '.cesScCode').textContent;
      copyText(text).then(() => {
        copy.classList.add('cesScDone');
        const old = copy.lastChild.textContent;
        copy.lastChild.textContent = copy.dataset.done || ppsgenT('Copied');
        setTimeout(() => {
          copy.classList.remove('cesScDone');
          copy.lastChild.textContent = old;
        }, 1500);
      });
    }
  });

  // ---- compact groups (shadows, borders): one summary button in the row, the fields in a panel under it ----
  function readNums(row) {
    const out = {};
    row.querySelectorAll('input[type="number"][name]').forEach((i) => {
      const n = i.getAttribute('name') || '';
      const m = n.match(/(?:\[|_)(top|right|bottom|left)\]?$/);
      out[m ? m[1] : 'v' + Object.keys(out).length] = parseFloat(i.value) || 0;
    });
    return out;
  }
  function readColor(row) {
    const c = row.querySelector('.ppsgenColorInputText');
    return c ? String(c.value || '').trim() : '';
  }
  function readSelect(row) {
    const s = [...row.querySelectorAll('select:not([multiple])')].find((x) => !x.closest('.cesNum'));
    return s ? s.value : '';
  }
  function readUnit(row) {
    const s = row.querySelector('.cesNum select');
    return s ? s.value : 'px';
  }
  function isClear(c) {
    const p = parseColor(c);
    return !c || c === 'transparent' || (p && p.a === 0);
  }
  function summarize(row, kind, btn) {
    const v = readNums(row);
    const color = readColor(row);
    const clear = isClear(color);
    const prev = btn.querySelector('.cesPopPrev');
    const txt = btn.querySelector('.cesPopTxt');
    const dot = btn.querySelector('.cesPopDot');
    let none;
    if (kind === 'shadow') {
      const hasSpread = 'bottom' in v;
      const parts = [v.top || 0, v.right || 0, v.left || 0];
      if (hasSpread) parts.push(v.bottom || 0);
      none = parts.every((x) => !x) || clear;
      txt.textContent = none ? t('none', 'None') : parts.join(' ');
      const sh = `${v.top || 0}px ${v.right || 0}px ${v.left || 0}px`;
      prev.classList.toggle('cesPopPrevText', !hasSpread);
      prev.style.boxShadow = none || !hasSpread ? 'none' : `${sh} ${v.bottom || 0}px ${color}`;
      prev.style.textShadow = none || hasSpread ? 'none' : `${sh} ${color}`;
    } else if (kind === 'font') {
      const sel = row.querySelector('.ppsgenFontFamilyPicker select');
      const opt = sel && sel.selectedOptions[0];
      const family = opt ? opt.textContent.trim() : '';
      const size = row.querySelector('input[type="number"][name*="font_size"]');
      const weight = [...row.querySelectorAll('select[name]')].find((x) => /weight/.test(fieldKey(x)));
      const bits = [family || t('default', 'Default')];
      if (size && size.value !== '') bits.push(size.value + readUnit(row));
      if (weight && weight.value && !/^(normal|400|)$/.test(weight.value)) bits.push(weight.value);
      txt.textContent = bits.join(' · ');
      const ff = sel ? String(sel.value || '').replace(/^google:/, '') : '';
      prev.style.fontFamily = ff && !/^default$/i.test(ff) ? `"${ff}", sans-serif` : '';
      prev.style.fontWeight = weight && weight.value ? weight.value : '';
      none = false;
      dot.hidden = clear;
      dot.style.background = clear ? '' : color;
      btn.classList.remove('cesPopNone');
      return;
    } else {
      const w = Object.values(v)[0] || 0;
      const style = readSelect(row) || 'solid';
      none = !w || style === 'none' || style === 'hidden' || clear;
      txt.textContent = none ? t('none', 'None') : `${w}${readUnit(row)} ${style}`;
      prev.style.border = none ? '1px dashed var(--ces-cl)' : `${Math.min(w, 4)}px ${style} ${color}`;
    }
    dot.hidden = none;
    dot.style.background = clear ? '' : color;
    btn.classList.toggle('cesPopNone', none);
  }
  function compactGroup(row) {
    if (row.dataset.cesPop) return;
    // only rows that are one group and nothing else: a row with a slider size next to a border stays as it is
    const named = [...row.querySelectorAll('[name]')].filter((e) => e.type !== 'hidden' && e.getAttribute('name'));
    const names = named.map((e) => fieldKey(e));
    const all = (re) => names.length && names.every((n) => re.test(n));
    let kind = '';
    if (row.querySelector('.ppsgenFontFamilyPicker') && all(/font|color|colour|transform|decoration|letter|line_height|align/i)) kind = 'font';
    else if (all(/shadow/i)) kind = 'shadow';
    else if (all(/border/i) && !names.some((n) => /radius/i.test(n))) kind = 'border';
    if (!kind || named.length < 2 || row.querySelector('.cesSides, .cesTiles2, .cesRadioCards')) return;
    const holder = row.querySelector('.ppsgenComponentOptionInline, .ppsgenComponentOption');
    if (!holder || holder.closest('.cesPop')) return;
    row.dataset.cesPop = '1';
    const panel = document.createElement('div');
    panel.className = 'cesPop';
    panel.hidden = true;
    // typography: the font list on top, full width
    const fam = holder.querySelector('.ppsgenFontFamilyPicker');
    if (kind === 'font' && fam) {
      const line = document.createElement('div');
      line.className = 'cesPopFont';
      line.appendChild(fam);
      panel.appendChild(line);
    }
    // one line per number: label, slider, number box (shadow: X, Y, Blur, Spread)
    const ORDER = { top: 0, right: 1, left: 2, bottom: 3 };
    const side = (b) => {
      const m = (b.querySelector('input[name]')?.getAttribute('name') || '').match(/(?:\[|_)(top|right|bottom|left)\]?$/);
      return m ? ORDER[m[1]] : 9;
    };
    let boxes = [...holder.querySelectorAll('.cesNum')];
    if (kind === 'shadow') boxes = boxes.sort((a, b) => side(a) - side(b));
    boxes.forEach((box) => {
      const line = document.createElement('div');
      line.className = 'cesPopLine';
      const lab = box.previousElementSibling && box.previousElementSibling.classList.contains('cesNumLabel') ? box.previousElementSibling : null;
      const rng = box.nextElementSibling && box.nextElementSibling.classList.contains('cesRange') ? box.nextElementSibling : null;
      const l = lab || document.createElement('span');
      if (!lab) {
        l.className = 'cesNumLabel';
        l.textContent = kind === 'border' ? t('width', 'Width') : kind === 'font' ? t('size', 'Size') : '';
      }
      line.appendChild(l);
      if (rng) line.appendChild(rng);
      line.appendChild(box);
      panel.appendChild(line);
    });
    // everything else (style select, colour, words between) under the numbers
    const rest = document.createElement('div');
    rest.className = 'cesPopRest';
    [...holder.childNodes].forEach((n) => {
      if (n.nodeType === 3 && !n.textContent.trim()) return;
      // a select of its own gets a small caption (Style, Weight…) so the panel reads without the old row text
      if (n.nodeType === 1 && n.tagName === 'SELECT' && kind === 'font') {
        const k = fieldKey(n);
        const cap = /weight/.test(k) ? t('weight', 'Weight') : /font_style/.test(k) ? t('style', 'Style') : /transform/.test(k) ? t('case', 'Case') : /decoration/.test(k) ? t('decoration', 'Decoration') : /align/.test(k) ? t('align', 'Align') : '';
        if (cap) {
          const f = document.createElement('label');
          f.className = 'cesPopField';
          const c = document.createElement('span');
          c.textContent = cap;
          f.appendChild(c);
          f.appendChild(n);
          rest.appendChild(f);
          return;
        }
      }
      rest.appendChild(n);
    });
    if (rest.childNodes.length) panel.appendChild(rest);
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'cesPopBtn';
    btn.innerHTML = '<span class="cesPopPrev' + (kind === 'font' ? ' cesPopPrevText' : '') + '">' + (kind !== 'border' ? 'Aa' : '') + '</span><span class="cesPopTxt"></span><span class="cesPopDot"></span><span class="dashicons dashicons-arrow-down-alt2"></span>';
    if (kind === 'font') panel.classList.add('cesPopWide');
    holder.appendChild(btn);
    holder.appendChild(panel);
    const refresh = () => summarize(row, kind, btn);
    btn._cesRefresh = refresh;
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      togglePop(panel, btn);
    });
    panel.addEventListener('input', refresh);
    panel.addEventListener('change', refresh);
    panel.addEventListener('mouseup', () => setTimeout(refresh, 40));
    refresh();
  }
  // ---- spacing (12-09): a margin / padding box takes a lot of room; the row shows a summary ("M 0 · P 10 40"),
  //      the box opens in a panel under it (as shadows, borders and fonts do). Same fields, only moved. ----
  function sideVal(sides, s) {
    const cell = sides.querySelector(':scope > .cesSide-' + s);
    const i = cell && cell.querySelector('input');
    const u = cell && cell.querySelector('select');
    const n = i && i.value !== '' ? i.value : '0';
    const unit = u ? (u.value === 'percent' ? '%' : u.value === 'px' ? '' : u.value) : '';
    return n + (n === '0' ? '' : unit);
  }
  function sidesText(sides) {
    const v = SIDES.map((s) => sideVal(sides, s));
    if (v.every((x) => x === v[0])) return v[0];
    if (v[0] === v[2] && v[1] === v[3]) return v[0] + ' ' + v[1];
    if (v[1] === v[3]) return v[0] + ' ' + v[1] + ' ' + v[2];
    return v.join(' ');
  }
  function spacingSummary(sides) {
    const inner = sides.querySelector('.cesSidesInnerBox > .cesSides');
    const isM = sides.classList.contains('cesSides-margin');
    const own = (isM ? t('mShort', ppsgenT('M')) : sides.classList.contains('cesSides-padding') ? t('pShort', ppsgenT('P')) : '') + ' ' + sidesText(sides);
    return inner ? own.trim() + ' · ' + t('pShort', ppsgenT('P')) + ' ' + sidesText(inner) : own.trim();
  }
  function compactSpacing(scope) {
    scope.querySelectorAll('.cesSides').forEach((sides) => {
      if (sides.dataset.cesSpace || sides.parentElement.closest('.cesSides') || sides.closest('.cesPop')) return;
      const holder = sides.parentElement;
      if (!holder) return;
      sides.dataset.cesSpace = '1';
      const panel = document.createElement('div');
      panel.className = 'cesPop cesPopSpace';
      panel.hidden = true;
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'cesPopBtn cesSpaceBtn';
      btn.title = t('spacingEdit', ppsgenT('Edit the spacing'));
      btn.innerHTML = '<span class="cesSpaceIco" aria-hidden="true"><i></i></span><span class="cesPopTxt"></span><span class="dashicons dashicons-arrow-down-alt2"></span>';
      holder.insertBefore(btn, sides);
      panel.appendChild(sides);
      holder.appendChild(panel);
      const refresh = () => {
        btn.querySelector('.cesPopTxt').textContent = spacingSummary(sides);
        btn.classList.toggle('cesSpaceNested', !!sides.querySelector('.cesSidesInnerBox > .cesSides'));
      };
      btn._cesRefresh = refresh;
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        refresh();
        togglePop(panel, btn);
      });
      panel.addEventListener('input', refresh);
      panel.addEventListener('change', refresh);
      panel.addEventListener('click', () => setTimeout(refresh, 0));
      refresh();
      // values put in by the editors (a new element selected) arrive as change events on the fields
      setInterval(() => btn.isConnected && btn.offsetParent !== null && refresh(), 1500);
    });
  }

  // ---- filter pop-overs (contacts, old lists): a multiple select as a list of checkboxes, a search over long lists,
  //      the picked ones as chips with ×, Select all / Clear. The same <select multiple> keeps the values (name,
  //      options): every pick sets its option and fires change, Apply sends the form as before. ----
  function multiPick(sel) {
    if (sel.dataset.cesMp) return;
    const opts = [...sel.options].filter((o) => o.value !== '');
    sel.dataset.cesMp = '1';
    const box = document.createElement('div');
    box.className = 'cesMP';
    const many = opts.length > 8;
    box.innerHTML =
      '<div class="cesMPChips" aria-live="polite"></div>' +
      (many ? '<input type="search" class="cesMPSearch" autocomplete="off">' : '') +
      '<div class="cesMPBar"><button type="button" class="cesMPAll"></button><button type="button" class="cesMPNone"></button><span class="cesMPCount"></span></div>' +
      '<div class="cesMPList" role="group"></div><p class="cesMPEmpty" hidden></p>';
    if (many) {
      const s = box.querySelector('.cesMPSearch');
      s.placeholder = t('mpSearch', 'Search');
      s.setAttribute('aria-label', t('mpSearch', 'Search'));
    }
    box.querySelector('.cesMPAll').textContent = t('mpAll', 'Select all');
    box.querySelector('.cesMPNone').textContent = t('mpNone', 'Clear');
    box.querySelector('.cesMPEmpty').textContent = opts.length ? t('mpNothing', 'Nothing matches') : t('mpNoOptions', 'Nothing to pick yet');
    const list = box.querySelector('.cesMPList');
    opts.forEach((o, i) => {
      const lab = document.createElement('label');
      lab.className = 'cesMPItem';
      const cb = document.createElement('input');
      cb.type = 'checkbox';
      cb.dataset.i = String(i);
      const tx = document.createElement('span');
      tx.textContent = o.text.trim();
      lab.appendChild(cb);
      lab.appendChild(tx);
      list.appendChild(lab);
    });
    sel.classList.add('cesMPHidden');
    // a select the old lists turned into a ppsgenselect box: its box goes out of sight too (the select stays)
    const twin = sel.nextElementSibling;
    if (twin && /ppsgenselect/.test(twin.className || '')) twin.classList.add('cesMPHidden');
    sel.insertAdjacentElement('afterend', box);
    const tell = () => {
      sel.dispatchEvent(new Event('change', { bubbles: true }));
      if ($) $(sel).trigger('change.ppsgenselect');
    };
    const sync = () => {
      const picked = [];
      list.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
        const o = opts[+cb.dataset.i];
        cb.checked = !!o.selected;
        if (o.selected) picked.push([cb.dataset.i, o.text.trim()]);
      });
      const chips = box.querySelector('.cesMPChips');
      chips.innerHTML = '';
      picked.forEach(([i, text]) => {
        const c = document.createElement('button');
        c.type = 'button';
        c.className = 'cesMPChip';
        c.dataset.i = i;
        c.title = t('mpRemove', 'Remove') + ' ' + text;
        c.innerHTML = '<span></span><b aria-hidden="true">×</b>';
        c.firstChild.textContent = text;
        chips.appendChild(c);
      });
      chips.hidden = !picked.length;
      box.querySelector('.cesMPCount').textContent = picked.length ? t('mpSelected', '%d selected').replace('%d', picked.length) : '';
    };
    list.addEventListener('change', (e) => {
      const cb = e.target.closest('input[type="checkbox"]');
      if (!cb) return;
      e.stopPropagation();
      opts[+cb.dataset.i].selected = cb.checked;
      tell();
      sync();
    });
    box.addEventListener('click', (e) => {
      const chip = e.target.closest('.cesMPChip');
      if (chip) {
        opts[+chip.dataset.i].selected = false;
        tell();
        sync();
        return;
      }
      if (e.target.closest('.cesMPAll, .cesMPNone')) {
        const on = !!e.target.closest('.cesMPAll');
        list.querySelectorAll('.cesMPItem').forEach((lab) => {
          if (lab.hidden) return;
          opts[+lab.querySelector('input').dataset.i].selected = on;
        });
        tell();
        sync();
      }
    });
    const search = box.querySelector('.cesMPSearch');
    if (search) {
      search.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();
        let shown = 0;
        list.querySelectorAll('.cesMPItem').forEach((lab) => {
          const hit = !q || lab.textContent.toLowerCase().includes(q);
          lab.hidden = !hit;
          if (hit) shown++;
        });
        box.querySelector('.cesMPEmpty').hidden = shown > 0;
      });
      // Enter in the search must not send the filter form
      search.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') e.preventDefault();
      });
    }
    box.querySelector('.cesMPEmpty').hidden = opts.length > 0;
    // a Clear of the pop-over (or any script) changes the select: the list follows
    sel.addEventListener('change', sync);
    sync();
  }

  // "default [colour] hover [colour]": each word stays glued to its colour when the row wraps
  function pairColorLabels(row) {
    row.querySelectorAll('.cesColorGroup').forEach((g) => {
      if (g.parentElement.classList.contains('cesColorPair')) return;
      let prev = g.previousSibling;
      while (prev && prev.nodeType === 3 && !prev.textContent.trim()) prev = prev.previousSibling;
      if (!prev || prev.nodeType !== 3) return;
      const word = prev.textContent.trim();
      if (!word || word.length > 24) return;
      const pair = document.createElement('span');
      pair.className = 'cesColorPair';
      const lab = document.createElement('span');
      lab.className = 'cesPairLabel';
      lab.textContent = word;
      g.parentNode.insertBefore(pair, g);
      prev.textContent = ' ';
      pair.appendChild(lab);
      pair.appendChild(g);
    });
  }

  // ---- compact mixed rows (sizes + colours + styles in one row, e.g. Range slider, Tooltip icon, Rating icons):
  //      a summary button; the settings in a panel, one captioned line each. Same fields, only moved. ----
  const UNIT_RE = /^\((px|%|em|rem|s|ms|deg)\)\s*/i;
  function multiItems(holder) {
    const items = [];
    const walk = (node) => {
      [...node.childNodes].forEach((n) => {
        if (n.nodeType === 3) {
          let txt = n.textContent.replace(/\s+/g, ' ').trim();
          if (!txt) return;
          const u = txt.match(UNIT_RE);
          if (u) {
            items.push({ type: 'unit', text: u[0].trim() });
            txt = txt.slice(u[0].length).trim();
          }
          if (txt) items.push({ type: 'cap', text: txt });
          n.textContent = ' ';
          return;
        }
        if (n.nodeType !== 1) return;
        const c = n.classList;
        if (c.contains('cesNumLabel') || c.contains('cesRange') || n.tagName === 'BR') return;
        if (c.contains('cesNum')) {
          const lab = n.previousElementSibling && n.previousElementSibling.classList.contains('cesNumLabel') ? n.previousElementSibling : null;
          const rng = n.nextElementSibling && n.nextElementSibling.classList.contains('cesRange') ? n.nextElementSibling : null;
          if (lab) items.push({ type: 'cap', text: lab.textContent.trim(), el: lab });
          items.push({ type: 'num', els: [n, rng].filter(Boolean), input: n.querySelector('input') });
          return;
        }
        if (c.contains('cesColorPair')) {
          const lab = n.querySelector('.cesPairLabel');
          items.push({ type: 'cap', text: lab ? lab.textContent.trim() : '' });
          items.push({ type: 'color', els: [n.querySelector('.cesColorGroup')], wrap: n });
          return;
        }
        // a colour moves whole: the pill, or the bare picker (email templates have no opacity pill)
        if (c.contains('cesColorGroup') || c.contains('ppsgen-color-picker') || c.contains('wp-picker-container')) {
          items.push({ type: 'color', els: [n] });
          return;
        }
        if (n.matches('select, input:not([type="hidden"])')) {
          items.push({ type: 'ctl', els: [n] });
          return;
        }
        if (n.matches('input[type="hidden"]')) return;
        if (!n.querySelector('select, input, .cesColorGroup') && n.textContent.trim()) {
          items.push({ type: 'cap', text: n.textContent.replace(/\s+/g, ' ').trim(), el: n });
          return;
        }
        walk(n);
      });
    };
    walk(holder);
    return items;
  }
  const NUM_CAPS = [
    [/line_height|lineheight|_lh_|_lh$/, 'lineHeight', 'Line height'],
    [/letter_spacing|letterspacing/, 'letterSpacing', 'Letter spacing'],
    [/font_size|fontsize|_size$/, 'size', 'Size'],
    [/max_width/, 'maxWidth', 'Max width'],
    [/width/, 'width', 'Width'],
    [/height/, 'height', 'Height'],
    [/radius/, 'radius', 'Radius'],
    [/gap/, 'gap', 'Gap'],
  ];
  function selCaption(sel) {
    const k = sel && sel.getAttribute && sel.getAttribute('name') ? fieldKey(sel) : '';
    if (/weight/.test(k)) return t('weight', 'Weight');
    if (/font_style/.test(k)) return t('style', 'Style');
    if (/transform/.test(k)) return t('case', 'Case');
    if (/decoration/.test(k)) return t('decoration', 'Decoration');
    if (/align/.test(k)) return t('align', 'Align');
    if (/_style$/.test(k)) return t('style', 'Style');
    return '';
  }
  function numCaption(input) {
    const k = input ? fieldKey(input) : '';
    const hit = NUM_CAPS.find((c) => c[0].test(k));
    return hit ? t(hit[1], hit[2]) : '';
  }
  function compactMulti(row) {
    if (row.dataset.cesPop || row.dataset.cesMulti) return;
    if (!row.closest('.ppsgenObjEditTab[data-tab="design"], .ppsgenCffOptionContainer') || row.parentElement.closest('.ppsgenComponentRow')) return;
    const holder = [...row.children].find((c) => c.matches('.ppsgenComponentOptionInline, .ppsgenComponentOption'));
    if (!holder || holder.closest('.cesPop')) return;
    // rows with a text field, a picker button or a media chooser stay as they are (an image path behind a button is no help)
    if (holder.querySelector('textarea, input[type="file"], input[type="radio"], input[type="checkbox"], input[type="text"]:not(.ppsgenColorInputText):not(.ppsgen-color-result), input[type="url"], a, button:not(.wp-color-result):not(.cesAlphaChip), [class*="Btn"], .button:not(.wp-color-result), .ppsgenComponentRow, .cesSides, .cesTiles2, .cesRadioCards, .cesPopBtn, .cesWordPair, .ppsgenFontFamilyPicker, select[multiple], [data-option-toggle], [data-toggle]')) return;
    // parts shown / hidden by another setting keep their wrappers: such rows stay as they are
    if ([...holder.querySelectorAll('[style*="display"]')].some((e) => !e.closest('.cesColorGroup'))) return;
    const nums = holder.querySelectorAll('.cesNum').length;
    const colors = holder.querySelectorAll('.cesColorGroup').length;
    const sels = [...holder.querySelectorAll('select')].filter((x) => !x.closest('.cesNum')).length;
    const ctl = nums + colors + sels;
    // only rows that are really crowded: a colour with other settings, four and more controls, or more than two lines
    const tall = holder.offsetHeight > 96;
    // colours alone (default / hover) read fine in one or two lines: from three on they fold
    if (!nums && !sels && colors < 3) return;
    if (!((colors && ctl >= 2) || ctl >= 4 || (ctl >= 2 && tall))) return;
    row.dataset.cesMulti = '1';
    row.dataset.cesPop = '1';
    const items = multiItems(holder);
    const lines = [];
    let cur = null;
    items.forEach((it) => {
      if (it.type === 'cap') {
        if (it.el) it.el.remove();
        cur = { cap: it.text, ctl: [] };
        lines.push(cur);
        return;
      }
      if (it.type === 'unit') {
        if (cur && cur.ctl.length) cur.ctl.push({ unit: it.text });
        return;
      }
      // two numbers with no word between them (size, line height): each gets its own line named by its field
      // after a number, a colour or a select with no word of its own starts its own named line
      const own = it.type === 'num' ? numCaption(it.input) : it.type === 'color' ? t('color', 'Colour') : it.type === 'ctl' ? selCaption(it.els[0]) : '';
      const afterNum = cur && cur.ctl.some((c) => c.type === 'num');
      const sameKind = cur && cur.ctl.length && cur.ctl.every((c) => c.type === it.type || c.unit);
      if (!cur || (own && afterNum && !(it.type === 'ctl' && sameKind))) {
        cur = { cap: own, ctl: [] };
        lines.push(cur);
      }
      cur.ctl.push(it);
      if (it.wrap) it.wrap.remove();
    });
    const panel = document.createElement('div');
    panel.className = 'cesPop cesPopWide cesPopMulti';
    panel.hidden = true;
    lines.filter((l) => l.ctl.some((c) => !c.unit)).forEach((l) => {
      const line = document.createElement('div');
      line.className = 'cesPopRow';
      const cap = document.createElement('span');
      cap.className = 'cesPopCap';
      let text = l.cap;
      if (!text) {
        const first = l.ctl.find((c) => !c.unit);
        text = first.type === 'num' && /size/.test(fieldKey(first.input)) ? t('size', 'Size') : first.type === 'color' ? t('color', 'Colour') : '';
      }
      cap.textContent = text.charAt(0).toUpperCase() + text.slice(1);
      line.appendChild(cap);
      const box = document.createElement('div');
      box.className = 'cesPopCtl';
      let lastNum = null;
      l.ctl.forEach((c) => {
        if (c.unit) {
          const u = document.createElement('span');
          u.className = 'cesPopUnit';
          u.textContent = c.unit.replace(/[()]/g, '');
          (lastNum || box).appendChild(u);
          return;
        }
        if (c.type === 'num') {
          const w = document.createElement('span');
          w.className = 'cesPopNum';
          c.els.forEach((e) => w.appendChild(e));
          box.appendChild(w);
          lastNum = w;
        } else {
          lastNum = null;
          c.els.forEach((e) => box.appendChild(e));
        }
      });
      line.appendChild(box);
      panel.appendChild(line);
    });
    // what is left in the row (empty wrappers) is not shown any more
    [...holder.children].forEach((c) => c.classList.add('cesPopLeft'));
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'cesPopBtn cesPopBtnMulti';
    btn.innerHTML = '<span class="cesPopPrev cesPopPrevIco"><span class="dashicons dashicons-admin-settings"></span></span><span class="cesPopTxt"></span><span class="cesPopDots"></span><span class="dashicons dashicons-arrow-down-alt2"></span>';
    holder.appendChild(btn);
    holder.appendChild(panel);
    const refresh = () => {
      const vals = [...panel.querySelectorAll('.cesNum')].slice(0, 2).map((b) => {
        const i = b.querySelector('input');
        const u = b.querySelector('select');
        return (i.value === '' ? '–' : i.value) + (u ? u.value : '');
      });
      btn.querySelector('.cesPopTxt').textContent = vals.length ? vals.join(' · ') : '';
      const dots = btn.querySelector('.cesPopDots');
      dots.textContent = '';
      [...panel.querySelectorAll('.ppsgenColorInputText')].slice(0, 4).forEach((i) => {
        const d = document.createElement('span');
        d.className = 'cesPopDot';
        if (!isClear(i.value)) d.style.background = i.value;
        dots.appendChild(d);
      });
      if (!vals.length) {
        const words = [...panel.querySelectorAll('select')].filter((x) => !x.closest('.cesNum')).map((x) => (x.selectedOptions[0] ? x.selectedOptions[0].textContent.trim() : '')).filter(Boolean);
        btn.querySelector('.cesPopTxt').textContent = words.length ? words.slice(0, 2).join(' · ') : dots.children.length ? '' : t('default', 'Default');
      }
    };
    btn._cesRefresh = refresh;
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      togglePop(panel, btn);
    });
    panel.addEventListener('input', refresh);
    panel.addEventListener('change', refresh);
    panel.addEventListener('mouseup', () => setTimeout(refresh, 40));
    refresh();
  }

  // Element settings load another element's values into the same fields without events: keep the visible
  // summaries in step with the fields
  setInterval(() => {
    document.querySelectorAll('.cesPopBtn').forEach((b) => {
      if (b._cesRefresh && b.offsetParent) b._cesRefresh();
    });
  }, 800);

  // element settings (popup Content, form Fields): "Mobile [select] Tablet [select]…" → each word above its control
  function pairWordControls(row) {
    if (!row.closest('.ppsgenCffOptionContainer')) return;
    row.querySelectorAll('.ppsgenComponentOptionInline').forEach((h) => {
      [...h.childNodes].forEach((n) => {
        if (n.nodeType !== 3) return;
        const word = n.textContent.trim();
        if (!word || word.length > 24) return;
        let next = n.nextSibling;
        while (next && next.nodeType === 3 && !next.textContent.trim()) next = next.nextSibling;
        if (!next || next.nodeType !== 1 || !next.matches('select, .ppsgenSwitchWrapper')) return;
        const pair = document.createElement('span');
        pair.className = 'cesWordPair';
        const cap = document.createElement('span');
        cap.className = 'cesWordCap';
        cap.textContent = word;
        h.insertBefore(pair, n);
        n.textContent = ' ';
        pair.appendChild(cap);
        pair.appendChild(next);
      });
    });
  }

  function enhance(root) {
    const scope = root && root.querySelectorAll ? root : document;
    scope.querySelectorAll('.ppsgenComponentRow').forEach((row) => {
      // A row with top / right / bottom / left fields is a sides box
      row.querySelectorAll('.ppsgenComponentOptionInline, .ppsgenComponentOption').forEach((h) => enhanceSides(h));
      row.querySelectorAll('input[type="number"]').forEach(enhanceNumber);
      row.querySelectorAll('.ppsgen-color-picker').forEach(enhanceColor);
      pairColorLabels(row);
      pairWordControls(row);
      shadowLabels(row);
      compactGroup(row);
      compactMulti(row);
    });
    document.querySelectorAll('.ppsgenObjEditTab[data-tab="design"]').forEach(enhanceDesignPane);
    nestSpacing(document);
    compactSpacing(document);
    document.querySelectorAll('.cesFPop select[multiple], .cesOLPop select[multiple]').forEach(multiPick);
    document.querySelectorAll('.ppsgenStatsTrendChart').forEach(enhanceTrend);
    // KPI cards: the label without its trailing colon ("Total Views:" → "Total Views"), as on every other card
    document.querySelectorAll('.ppsgenPopupStatsRow, .ppsgenFormStatsRow').forEach((row) => {
      row.childNodes.forEach((n) => {
        if (n.nodeType === 3 && /:\s*$/.test(n.nodeValue)) n.nodeValue = n.nodeValue.replace(/\s*:\s*$/, ' ');
      });
    });
    document.querySelectorAll('.ppsgenPopupSubmitsWrapper, .ppsgenFormSubmitsWrapper').forEach(enhanceEntries);
    document.querySelectorAll('.ppsgenClContainer').forEach(enhanceLogic);
    // an old list with no rows says so (it showed only its header)
    document.querySelectorAll('table.ppsgenTableList > tbody').forEach((tb) => {
      const note = tb.querySelector(':scope > tr.cesEmptyRow');
      if (note && tb.children.length > 1) note.remove(); // rows came in later (AJAX)
      if (tb.children.length || tb.closest('.cesListTable, .cesCtTable')) return;
      const cols = (tb.parentNode.querySelector('thead tr') || { children: [] }).children.length || 1;
      const tr = document.createElement('tr');
      tr.className = 'cesEmptyRow';
      const td = document.createElement('td');
      td.colSpan = cols;
      td.textContent = t('nothingHere', 'Nothing here yet.');
      tr.appendChild(td);
      tb.appendChild(tr);
    });
  }

  // Conditional Logic: rules read "If … and … Then …"; a word before each row, a note when there are no rules
  function enhanceLogic(box) {
    const wrap = box.querySelector('.ppsgenClLogicsWrapper');
    if (!wrap) return;
    box.querySelectorAll('.ppsgenClLogic').forEach((logic) => {
      if (!logic.hasAttribute('data-ces-rule')) logic.setAttribute('data-ces-rule', t('clRule', 'Rule'));
      [
        ['.ppsgenClConditionRow', 'clIf', 'If'],
        ['.ppsgenClActionRow', 'clThen', 'Then'],
      ].forEach(([sel, key, def]) => {
        logic.querySelectorAll(sel).forEach((row, i) => {
          let w = row.querySelector(':scope > .cesClWord');
          if (!w) {
            w = document.createElement('span');
            w.className = 'cesClWord';
            row.insertBefore(w, row.firstChild);
          }
          // conditions after the first have their own and / or pill above them
          const txt = i === 0 ? t(key, def) : sel === '.ppsgenClActionRow' ? t('clAnd', 'and') : '';
          if (w.textContent !== txt) w.textContent = txt;
        });
      });
    });
    let note = box.querySelector(':scope > .cesClEmpty');
    const empty = !wrap.querySelector('.ppsgenClLogic');
    if (empty && !note) {
      note = document.createElement('div');
      note.className = 'cesClEmpty';
      note.textContent = t('clEmpty', 'No rules yet.');
      box.appendChild(note);
    }
    if (note) note.hidden = !empty;
  }

  // Who or what in the line of an entry, empty ids hidden
  function entryWho(row, isForm) {
    const pre = isForm ? '.ppsgenFormSubmits' : '.ppsgenPopupSubmits';
    const title = row.querySelector(pre + 'RowTitle');
    if (!title) return;
    title.querySelectorAll(pre + 'RowTitleEl').forEach((el) => {
      const v = el.querySelector('span, a');
      if (v && v.textContent.trim() === '0' && el.children.length === 1) el.classList.add('cesZero');
    });
    const vals = Array.prototype.map.call(row.querySelectorAll(pre + 'RowDataField'), (f) => ({
      key: ((f.querySelector(pre + 'RowDataFieldKey') || {}).textContent || '').trim(),
      val: ((f.querySelector(pre + 'RowDataFieldValue') || {}).textContent || '').trim(),
    }));
    const who = document.createElement('span');
    who.className = 'cesSubWho';
    if (isForm) {
      const shown = vals.filter((x) => x.val && !/^unverified_submit|^g-recaptcha|^_/i.test(x.key)).slice(0, 2);
      if (!shown.length) return;
      const b = document.createElement('span');
      b.textContent = shown[0].val;
      who.appendChild(b);
      if (shown[1]) {
        const sm = document.createElement('small');
        sm.textContent = shown[1].val;
        who.appendChild(sm);
      }
    } else {
      const act = (vals[0] && vals[0].val) || '';
      const url = (vals.find((x) => /^https?:\/\//i.test(x.val)) || {}).val || '';
      if (act) {
        const chip = document.createElement('b');
        chip.className = 'cesActChip';
        chip.setAttribute('data-act', act.toLowerCase());
        chip.textContent = act;
        who.appendChild(chip);
      }
      // CES 2.3.2: what was clicked (the text of the link or button)
      if (act === 'action' && vals[1] && vals[1].val) {
        const what = document.createElement('span');
        what.textContent = vals[1].val;
        who.appendChild(what);
      }
      if (url) {
        const sm = document.createElement('small');
        try {
          sm.textContent = new URL(url).pathname || url;
        } catch (e) {
          sm.textContent = url;
        }
        who.appendChild(sm);
      }
    }
    title.insertBefore(who, title.firstChild);
  }

  // Popup entries / form submissions: search, 20 at a time. A form's own Submissions come page by page: pagedSubmissions
  function enhanceEntries(list) {
    if (list.dataset.cesEntries) return;
    list.dataset.cesEntries = '1';
    if (list.closest('.cesStatsForm')) {
      pagedSubmissions(list);
      return;
    }
    const isForm = list.classList.contains('ppsgenFormSubmitsWrapper');
    const pre = isForm ? '.ppsgenFormSubmits' : '.ppsgenPopupSubmits';
    const rows = Array.prototype.slice.call(list.children).filter((r) => r.matches(pre + 'Row'));
    if (!rows.length) return;
    const PAGE = 20;
    rows.forEach((row) => entryWho(row, isForm));
    // header: count + search
    const bar = document.createElement('div');
    bar.className = 'cesEntriesBar';
    const h = document.createElement('h4');
    h.textContent = isForm ? t('submissions', 'Submissions') : t('entries', 'Entries');
    const cnt = document.createElement('small');
    cnt.textContent = rows.length;
    h.appendChild(cnt);
    const q = document.createElement('input');
    q.type = 'search';
    q.className = 'cesEntriesSearch';
    q.placeholder = t('searchEntries', 'Search entries');
    bar.appendChild(h);
    bar.appendChild(q);
    list.parentNode.insertBefore(bar, list);
    const more = document.createElement('button');
    more.type = 'button';
    more.className = 'cesEntriesMore';
    list.appendChild(more);
    let limit = PAGE;
    function paint() {
      const term = q.value.trim().toLowerCase();
      let shown = 0;
      let left = 0;
      rows.forEach((r) => {
        const ok = !r.classList.contains('cesSubOut') && (!term || r.textContent.toLowerCase().indexOf(term) !== -1);
        if (!ok) {
          r.hidden = true;
          return;
        }
        if (!term && shown >= limit) {
          r.hidden = true;
          left++;
          return;
        }
        r.hidden = false;
        shown++;
      });
      more.hidden = left === 0;
      more.textContent = t('showMore', 'Show %d more').replace('%d', Math.min(PAGE, left));
    }
    more.addEventListener('click', () => {
      limit += PAGE;
      paint();
    });
    q.addEventListener('input', paint);
    paint();
  }

  const escHtml = (s) => {
    const d = document.createElement('div');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  };

  // One submission: its details, its statuses as chips with words; the row, its buttons and requests stay the same
  function dressSubmission(row) {
    const esc = escHtml;
    entryWho(row, true);
    const title = row.querySelector('.ppsgenFormSubmitsRowTitle');
    const btns = row.querySelector('.ppsgenFormSubmitsRowTitleBtns');
    const els = title ? Array.prototype.slice.call(title.querySelectorAll('.ppsgenFormSubmitsRowTitleEl')) : [];
    const meta = {};
    els.forEach((el) => {
      const head = el.firstChild && el.firstChild.nodeType === 3 ? el.firstChild.nodeValue : '';
      const k = head.replace(':', '').trim().toLowerCase();
      // which detail it is: data-k from the template (the captions are translated); the English caption on older PRO
      const dk = el.getAttribute('data-k') || (/submit id/.test(k) ? 'id' : /user id/.test(k) ? 'user' : /contact id/.test(k) ? 'contact' : /^ip/.test(k) ? 'ip' : '');
      const v = el.querySelector('a, span');
      if (dk === 'id') meta.id = v ? v.textContent.trim() : '';
      else if (dk === 'user') meta.user = v ? v.textContent.trim() : '';
      else if (dk === 'contact') {
        meta.contact = v ? v.textContent.trim() : '';
        meta.contactUrl = v && v.tagName === 'A' ? v.getAttribute('href') : '';
      } else if (dk === 'ip') meta.ip = el.textContent.slice(head.length).trim();
      else if (!k && v && /^\d{4}-\d{2}-\d{2}/.test(v.textContent.trim())) meta.date = v.textContent.trim();
    });
    const fields = Array.prototype.map.call(row.querySelectorAll('.ppsgenFormSubmitsRowDataField'), (f) => ({
      key: ((f.querySelector('.ppsgenFormSubmitsRowDataFieldKey') || {}).textContent || '').replace(/:\s*$/, '').trim(),
      val: ((f.querySelector('.ppsgenFormSubmitsRowDataFieldValue') || {}).textContent || '').trim(),
    })).filter((x) => x.key && !/^unverified_submit$|^g-recaptcha|^_/i.test(x.key));
    // statuses: the same facts the icons showed, in words
    const subIcon = btns && btns.querySelector('.ppsgenFormSubmitsRowVerifySubmitIcon');
    const conIcon = btns && btns.querySelector('.ppsgenFormSubmitsRowVerifyContactIcon');
    const confirmed = !(subIcon && subIcon.querySelector('.dashicons-dismiss'));
    const hasContact = !!conIcon;
    const conOk = !!(conIcon && !conIcon.querySelector('.dashicons-dismiss'));
    if (btns) {
      const chips = document.createElement('span');
      chips.className = 'cesSubChips';
      chips.innerHTML =
        `<span class="cesSubChip ${confirmed ? 'cesOk' : 'cesWait'}" title="${esc(subIcon ? subIcon.getAttribute('title') : '')}">${esc(confirmed ? t('subConfirmed', 'Confirmed') : t('subUnconfirmed', 'Not confirmed'))}</span>` +
        (hasContact
          ? `<span class="cesSubChip ${conOk ? 'cesOk' : 'cesWait'}" title="${esc(conIcon.getAttribute('title') || '')}">${esc(conOk ? t('subContactOk', 'Contact verified') : t('subContactNo', 'Contact not verified'))}</span>`
          : `<span class="cesSubChip cesMute">${esc(t('subNoContact', 'No contact'))}</span>`);
      btns.insertBefore(chips, btns.firstChild);
      btns.querySelectorAll('.ppsgenVerifiedIcon').forEach((i) => i.classList.add('cesSubOldIcon'));
      // the verify buttons get their words
      btns.querySelectorAll('.ppsgenFormSubmitsRowTitleVerifySubmitBtn, .ppsgenFormSubmitsRowTitleVerifySubmitContactBtn').forEach((b) => {
        b.classList.add('cesSubAct');
        b.innerHTML = `<span class="dashicons dashicons-yes"></span>${esc(t('subConfirm', 'Confirm'))}`;
      });
      btns.querySelectorAll('.ppsgenFormSubmitsRowTitleVerifyContactBtn').forEach((b) => {
        b.classList.add('cesSubAct');
        b.innerHTML = `<span class="dashicons dashicons-admin-users"></span>${esc(t('subVerifyContact', 'Verify contact'))}`;
      });
    }
    return { row, meta, fields };
  }

  // The side panel of a submission: every field, the details, the contact. info() = the submissions on the screen
  function submissionPanel(info) {
    const esc = escHtml;
    // the side panel: every field, the details, the contact
    const panel = document.createElement('aside');
    panel.className = 'cesSubPanel';
    panel.hidden = true;
    panel.setAttribute('role', 'dialog');
    document.body.appendChild(panel);
    const close = () => {
      panel.hidden = true;
      info().forEach((x) => x.row.classList.remove('cesSubOpen'));
    };
    const open = (x) => {
      info().forEach((y) => y.row.classList.toggle('cesSubOpen', y === x));
      const who = x.fields[0] ? x.fields[0].val : '#' + (x.meta.id || '');
      panel.innerHTML =
        `<header><b>${esc(who)}</b><button type="button" class="cesSubClose" aria-label="${esc(t('close', 'Close'))}"><span class="dashicons dashicons-no-alt"></span></button></header>` +
        `<div class="cesSubPanelChips">${x.row.querySelector('.cesSubChips') ? x.row.querySelector('.cesSubChips').innerHTML : ''}</div>` +
        `<dl class="cesSubFields">${x.fields.map((fl) => `<dt>${esc(fl.key)}</dt><dd>${esc(fl.val || '—')}</dd>`).join('')}</dl>` +
        `<dl class="cesSubMeta"><dt>${esc(t('subId', 'Submit ID'))}</dt><dd>${esc(x.meta.id || '—')}</dd><dt>${esc(t('subDate', 'Sent'))}</dt><dd>${esc(x.meta.date || '—')}</dd><dt>IP</dt><dd>${esc(x.meta.ip || '—')}</dd></dl>` +
        (x.meta.contactUrl ? `<a class="ppsgenBtnPrimary cesSubContact" href="${esc(x.meta.contactUrl)}" target="_blank" rel="noopener"><span class="dashicons dashicons-admin-users"></span>${esc(t('subOpenContact', 'Open the contact'))}</a>` : `<p class="cesSubNoContact">${esc(t('subNoContactLong', 'This submission is not linked to a contact.'))}</p>`);
      panel.hidden = false;
      panel.querySelector('.cesSubClose').focus();
    };
    panel.addEventListener('click', (e) => {
      if (e.target.closest('.cesSubClose')) close();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !panel.hidden) close();
    });
    return { open, close };
  }

  // "1–20 of 1,003   ‹ 1 … 4 [5] 6 … 51 ›" in nav; at = { page, pages, total }. Its buttons have data-page
  window.cesPager = (nav, at, size) => {
    const num = (n) => Number(n).toLocaleString(document.documentElement.lang || undefined);
    nav.className = 'cesSubPager';
    nav.hidden = at.pages < 2;
    nav.setAttribute('aria-label', t('subPages', 'Pages'));
    const first = (at.page - 1) * size + 1;
    const range = t('subRange', '%1$s–%2$s of %3$s').replace('%1$s', num(first)).replace('%2$s', num(Math.min(at.total, first + size - 1))).replace('%3$s', num(at.total));
    const button = (n, label, title, off) => `<button type="button" data-page="${n}"${n === at.page && !title ? ' class="isOn" aria-current="page"' : ''}${title ? ` title="${escHtml(title)}" aria-label="${escHtml(title)}"` : ''}${off ? ' disabled' : ''}>${label}</button>`;
    let last = 0;
    let html = button(at.page - 1, '‹', t('subPrev', 'Previous page'), at.page <= 1);
    for (let n = 1; n <= at.pages; n++) {
      if (n !== 1 && n !== at.pages && Math.abs(n - at.page) > 1) continue;
      if (n - last > 1) html += '<i>…</i>';
      html += button(n, num(n));
      last = n;
    }
    nav.innerHTML = `<span>${escHtml(range)}</span><div>${html}${button(at.page + 1, '›', t('subNext', 'Next page'), at.page >= at.pages)}</div>`;
  };

  // A form's Submissions (CES 2.3.2): one page at a time from the server, which also searches, filters by status and date
  // and makes the CSV file, so a form with thousands of entries opens at once
  function pagedSubmissions(list) {
    const box = list.closest('.cesStatsForm');
    const PAGE = 20;
    const at = { page: 1, pages: parseInt(box.dataset.pages, 10) || 1, total: parseInt(box.dataset.total, 10) || 0, s: 'all', d: 'all', q: '' };
    const all = at.total;
    let shown = [];
    let turn = 0;
    const panel = submissionPanel(() => shown);
    list.classList.add('cesSubList');
    const segment = (key, choices) => `<div class="cesSegments cesSubSeg" data-k="${key}" role="radiogroup">` + choices.map(([v, l]) => `<button type="button" class="cesSegment" role="radio" data-v="${v}">${escHtml(l)}</button>`).join('') + '</div>';
    const bar = document.createElement('div');
    bar.className = 'cesEntriesBar';
    bar.innerHTML = `<h4>${escHtml(t('submissions', 'Submissions'))}<small>${all}</small></h4><input type="search" class="cesEntriesSearch" placeholder="${escHtml(t('searchEntries', 'Search entries'))}" aria-label="${escHtml(t('searchEntries', 'Search entries'))}">`;
    const tools = document.createElement('div');
    tools.className = 'cesSubTools';
    tools.innerHTML =
      segment('s', [['all', t('subAll', 'All')], ['ok', t('subConfirmed', 'Confirmed')], ['wait', t('subUnconfirmed', 'Not confirmed')], ['contact', t('subWithContact', 'With a contact')]]) +
      segment('d', [['7', t('sub7', '7 days')], ['30', t('sub30', '30 days')], ['all', t('subAllTime', 'All time')]]) +
      `<button type="button" class="ppsgenBtnSecondary cesSubExport"><span class="dashicons dashicons-download"></span>${escHtml(t('subExport', 'Export CSV'))}</button>`;
    const pager = document.createElement('nav');
    const none = document.createElement('p');
    none.className = 'cesSubNone';
    none.textContent = t('mpNothing', 'Nothing matches');
    list.before(bar, tools);
    list.after(none, pager);
    const post = (action, extra) => jQuery.post(window.ajaxurl, Object.assign({ plugin: 'ppsgen', mod: 'form', action, nonce_code: window.ppsgenAjax.nonce, obj: box.dataset.id, s: at.s, d: at.d, q: at.q }, extra));
    const failed = () => window.alert(t('subError', 'Something went wrong. Reload the page and try again.'));
    const num = (n) => Number(n).toLocaleString(document.documentElement.lang || undefined);

    const paint = () => {
      tools.querySelectorAll('.cesSubSeg .cesSegment').forEach((b) => {
        const on = b.dataset.v === at[b.parentNode.dataset.k];
        b.classList.toggle('cesOn', on);
        b.setAttribute('aria-checked', on ? 'true' : 'false');
      });
      none.hidden = at.total > 0;
      window.cesPager(pager, at, PAGE);
    };

    const put = (rows) => {
      panel.close();
      list.replaceChildren(...rows);
      shown = rows.map((row) => {
        const x = dressSubmission(row);
        const title = row.querySelector('.ppsgenFormSubmitsRowTitle');
        if (title) {
          title.classList.add('cesSubClickable');
          title.addEventListener('click', (e) => {
            if (!e.target.closest('a, button, .ppsgenTableListBtn')) panel.open(x);
          });
        }
        return x;
      });
    };

    const load = (page) => {
      const mine = ++turn;
      box.classList.add('isBusy');
      return post('formSubmitsPage', { page_no: page })
        .done((r) => {
          if (mine !== turn) return; // a later choice is on its way
          if (!r || !r.success) return failed();
          at.page = r.data.page;
          at.pages = r.data.pages;
          at.total = r.data.total;
          put(Array.from(new DOMParser().parseFromString(r.data.html, 'text/html').querySelectorAll('.ppsgenFormSubmitsRow')));
          paint();
        })
        .fail(() => mine === turn && failed())
        .always(() => mine === turn && box.classList.remove('isBusy'));
    };

    tools.addEventListener('click', (e) => {
      const b = e.target.closest('.cesSubSeg .cesSegment');
      if (b) {
        at[b.parentNode.dataset.k] = b.dataset.v;
        paint();
        load(1);
        return;
      }
      const csv = e.target.closest('.cesSubExport');
      if (!csv) return;
      csv.disabled = true;
      post('formSubmitsCsv')
        .done((r) => {
          if (!r || !r.success) return failed();
          const a = document.createElement('a');
          a.href = URL.createObjectURL(new Blob([r.data.csv], { type: 'text/csv;charset=utf-8' }));
          a.download = r.data.name;
          a.click();
          setTimeout(() => URL.revokeObjectURL(a.href), 5000);
        })
        .fail(failed)
        .always(() => (csv.disabled = false));
    });
    let typing = 0;
    bar.querySelector('.cesEntriesSearch').addEventListener('input', (e) => {
      clearTimeout(typing);
      typing = setTimeout(() => {
        at.q = e.target.value.trim();
        load(1);
      }, 300);
    });
    // Enter in the search must not save the form being edited
    bar.querySelector('.cesEntriesSearch').addEventListener('keydown', (e) => e.key === 'Enter' && e.preventDefault());
    pager.addEventListener('click', (e) => {
      const b = e.target.closest('button[data-page]');
      if (b && !b.disabled) load(parseInt(b.dataset.page, 10)).done(() => bar.scrollIntoView({ block: 'start', behavior: 'smooth' }));
    });
    put(Array.from(list.children).filter((r) => r.matches('.ppsgenFormSubmitsRow')));
    paint();
    // a deleted entry: the page is filled up again
    new MutationObserver(() => {
      if (shown.length && list.children.length < shown.length && !box.classList.contains('isBusy')) load(at.page).done(() => (bar.querySelector('small').textContent = num(at.s === 'all' && at.d === 'all' && !at.q ? at.total : Math.max(0, parseInt(bar.querySelector('small').textContent.replace(/\D/g, ''), 10) - 1))));
    }).observe(list, { childList: true });
  }

  // Stats charts (popup, form, automation, email step): a flat chart says it is empty; date labels thin out to fit
  function enhanceTrend(chart) {
    const bars = chart.querySelectorAll('.ppsgenStatsTrendBar');
    if (!chart.dataset.cesTrend) {
      chart.dataset.cesTrend = '1';
      const empty = bars.length > 0 && Array.prototype.every.call(bars, (b) => (parseFloat(b.style.height) || 0) <= 4);
      chart.classList.toggle('cesTrendEmpty', empty);
      if (empty) chart.setAttribute('data-empty-note', t('trendEmpty', 'Nothing in this period yet'));
    }
    const labels = chart.querySelectorAll('.ppsgenStatsTrendCol > .ppsgenStatsTrendLabel');
    const width = chart.clientWidth;
    if (!labels.length || !width) return;
    const step = Math.max(1, Math.ceil((labels.length * 46) / width));
    labels.forEach((l, i) => l.classList.toggle('cesTrendSkip', i % step !== 0));
  }

  let queued = false;
  function schedule() {
    if (queued) return;
    queued = true;
    setTimeout(() => {
      queued = false;
      enhance(document);
    }, 120);
  }

  // Where sticky things start: under the WP admin bar and the CES top bar when that one stays on screen
  function stickyTop() {
    const bar = document.querySelector('.ppsgenTopBarWrapper');
    let top = document.getElementById('wpadminbar') && window.innerWidth > 600 ? document.getElementById('wpadminbar').offsetHeight : 0;
    if (bar && /sticky|fixed/.test(getComputedStyle(bar).position)) top = Math.max(top, Math.round(bar.getBoundingClientRect().bottom));
    document.documentElement.style.setProperty('--ces-sticky-top', top + 'px');
  }

  $(function () {
    if (!document.body.classList.contains('ppsgen-ui')) return;
    stickyTop();
    $(window).on('resize', stickyTop);
    const trends = () => document.querySelectorAll('.ppsgenStatsTrendChart').forEach(enhanceTrend);
    $(window).on('resize', trends);
    // a chart in a hidden tab has no width yet: fit its labels when the tab opens
    $(document).on('click', '.ppsgenObjEditTabButton, .ppsgenChainStepBtn', () => setTimeout(trends, 60));
    enhance(document);
    // B218: every slider of the admin is filled up to its thumb (--p): on load, when one is added, and whatever moved it
    let paintQueued = false;
    const paintAll = () => {
      paintQueued = false;
      document.querySelectorAll('input[type="range"]:not(.cesRangeAlpha)').forEach(paintRange);
    };
    const paintSoon = () => {
      if (!paintQueued) {
        paintQueued = true;
        requestAnimationFrame(paintAll);
      }
    };
    paintAll();
    // B220: the hint of a small counter (step cards, Automations / Newsletters lists) by a tap: phones have no hover
    let tip = null;
    const hideTip = () => {
      if (tip) tip.remove();
      tip = null;
    };
    document.addEventListener(
      'click',
      (e) => {
        const item = e.target && e.target.closest ? e.target.closest('.cesMiniI') : null;
        const touch = window.matchMedia && window.matchMedia('(hover: none)').matches;
        // B217: a counter on an email step card opens the step's Contacts tab instead (its chips have the words)
        if (!item || !touch || item.closest('.ppsgenChainStep .cesMiniStep')) {
          hideTip();
          return;
        }
        // on a phone the tap shows the hint (it does not also open the step under it)
        e.preventDefault();
        e.stopPropagation();
        const text = item.getAttribute('aria-label') || item.getAttribute('title') || '';
        const again = tip && tip.dataset.for === text;
        hideTip();
        if (again || !text) return;
        tip = document.createElement('div');
        tip.className = 'cesMiniTip';
        tip.dataset.for = text;
        tip.setAttribute('role', 'tooltip');
        tip.textContent = text;
        document.body.appendChild(tip);
        const r = item.getBoundingClientRect();
        const w = tip.offsetWidth;
        tip.style.left = Math.max(8, Math.min(window.scrollX + r.left + r.width / 2 - w / 2, window.scrollX + document.documentElement.clientWidth - w - 8)) + 'px';
        tip.style.top = window.scrollY + r.bottom + 6 + 'px';
      },
      true
    );
    window.addEventListener('scroll', hideTip, { passive: true });
    // B223: "Mark email as deliverable" on a bounced contact's card
    $(document).on('click', '.cesBounceClear', function () {
      const $b = $(this).prop('disabled', true);
      $.post(window.ajaxurl, { action: 'markContactDeliverable', plugin: 'ppsgen', mod: 'contact', id: $b.data('id'), nonce_code: (window.ppsgenAjax && window.ppsgenAjax.nonce) || '' })
        .done((r) => {
          if (!r || !r.success) {
            $b.prop('disabled', false);
            return;
          }
          $b.closest('.cesBounceNote').addClass('cesBounceDone').find('.cesBounceText').text($b.data('done'));
          $b.remove();
          setTimeout(() => window.location.reload(), 1200);
        })
        .fail(() => $b.prop('disabled', false));
    });
    document.addEventListener('input', (e) => e.target && e.target.type === 'range' && paintRange(e.target), true);
    document.addEventListener('change', paintSoon, true);
    document.addEventListener('click', paintSoon, true);
    if (window.MutationObserver) {
      new MutationObserver((list) => {
        paintSoon();
        for (const m of list) {
          for (const n of m.addedNodes) {
            if (n.nodeType === 1 && !(n.classList && (n.classList.contains('cesNum') || n.classList.contains('cesRange') || n.classList.contains('cesCard') || n.classList.contains('cesSides') || n.classList.contains('cesAlpha')))) {
              schedule();
              return;
            }
          }
        }
      }).observe(document.body, { childList: true, subtree: true });
    }
  });
})(window.jQuery);

(function ($) {
  'use strict';
  if (!$) return;
  // CES 2.3.0: a multiple select (tags, countries, languages…) as chips with ×, and + to add one from a small list with
  // a search. The select stays (hidden) and is what is saved; picking or removing fires change on it.
  // opts: add, find, noMore, none, remove (texts); create: optional function(name) returning a promise of {id, label}
  // — then a search with no such item offers "Create tag “…”" (the new option is added to this select and to the
  // other tag selects of the page marked data-ces-tag-list)
  window.ppsgenTagChips = function (sel, texts) {
    texts = texts || {};
    const t = (k, f) => (texts[k] && typeof texts[k] !== 'function' ? String(texts[k]) : f);
    const creator = typeof texts.create === 'function' ? texts.create : null;
    const esc = (s) => $('<div>').text(s == null ? '' : String(s)).html();
    const hideLooseText = ($el) =>
      $el
        .contents()
        .filter(function () {
          return this.nodeType === 3 && this.nodeValue.trim() !== '';
        })
        .wrap('<span class="cesGone"></span>');
    if (!sel || sel.dataset.cesTags) return $();
    sel.dataset.cesTags = '1';
    const $sel = $(sel);
    const $host = $sel.parent().addClass('cesTagHost');
    hideLooseText($host);
    const addText = t('add', ppsgenT('Add a tag'));
    const $box = $('<div class="cesTagChips"></div>');
    const $add = $(`<button type="button" class="cesTagAdd" title="${esc(addText)}" aria-label="${esc(addText)}" aria-haspopup="listbox"><span class="dashicons dashicons-plus-alt2"></span></button>`);
    const $pop = $(
      `<div class="cesTagPop" hidden><input type="search" class="cesTagFind" placeholder="${esc(t('find', ppsgenT('Find a tag')))}" aria-label="${esc(t('find', ppsgenT('Find a tag')))}"><div class="cesTagList" role="listbox"></div></div>`
    );
    $box.append($add, $pop);
    $host.append($box);
    const opts = () => [...sel.options].filter((o) => o.value !== '');
    const draw = () => {
      $box.children('.cesTagChip').remove();
      const on = opts().filter((o) => o.selected);
      on.forEach((o) => {
        $add.before(
          `<span class="cesTagChip" data-v="${esc(o.value)}"><span>${esc(o.text)}</span><button type="button" class="cesTagX" aria-label="${esc(t('remove', ppsgenT('Remove')))} ${esc(o.text)}">×</button></span>`
        );
      });
      $box.toggleClass('cesTagChipsNone', !on.length);
      $add.prop('disabled', sel.disabled || (opts().length > 0 && on.length === opts().length));
    };
    const list = () => {
      const raw = String($pop.find('.cesTagFind').val() || '').trim();
      const q = raw.toLowerCase();
      const rest = opts().filter((o) => !o.selected && (!q || o.text.toLowerCase().includes(q)));
      // a new tag: offered last, so Enter still picks a match when there is one
      const canNew = creator && raw !== '' && !opts().some((o) => o.text.toLowerCase() === q);
      const newBtn = canNew
        ? `<button type="button" class="cesTagOpt cesTagNew" role="option" data-new="${esc(raw)}"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>${esc(ppsgenT('Create tag “%s”').replace('%s', raw))}</button>`
        : '';
      $pop
        .find('.cesTagList')
        .html(
          rest.length || canNew
            ? rest
                .slice(0, 100)
                .map((o) => `<button type="button" class="cesTagOpt" role="option" data-v="${esc(o.value)}">${esc(o.text)}</button>`)
                .join('') + newBtn
            : `<span class="cesTagNone">${esc(opts().length ? t('noMore', ppsgenT('No more tags')) : t('none', ppsgenT('Nothing to pick yet')))}</span>`
        );
    };
    const close = () => {
      $pop.prop('hidden', true);
      $(document).off('.cesTagPop');
    };
    const open = () => {
      $('.cesTagPop').not($pop).prop('hidden', true);
      $(document).off('.cesTagPop');
      $pop.prop('hidden', false).find('.cesTagFind').val('');
      list();
      $pop.find('.cesTagFind').trigger('focus');
      setTimeout(() => {
        $(document)
          .on('mousedown.cesTagPop', (e) => {
            if (!$(e.target).closest($box).length) close();
          })
          .on('keydown.cesTagPop', (e) => {
            if (e.key === 'Escape') close();
          });
      }, 0);
    };
    const pick = (v, on) => {
      const o = opts().find((x) => x.value === v);
      if (!o) return;
      o.selected = on;
      $sel.trigger('change');
    };
    $add.on('click', () => ($pop.prop('hidden') ? open() : close()));
    $pop.on('input', '.cesTagFind', list);
    $pop.on('keydown', '.cesTagFind', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        $pop.find('.cesTagOpt').first().trigger('click');
      }
    });
    $pop.on('click', '.cesTagNew', function () {
      const btn = this;
      if (btn.disabled) return;
      btn.disabled = true;
      $.when(creator(btn.getAttribute('data-new')))
        .done((tag) => {
          const id = tag && tag.id != null ? String(tag.id) : '';
          if (!id) return;
          const label = String(tag.label || btn.getAttribute('data-new'));
          // every tag list of the page gets it (unpicked), so the other rows can use it without a reload
          $('select[data-ces-tag-list]').add(sel).each(function () {
            if (![...this.options].some((o) => o.value === id)) this.add(new Option(label, id));
          });
          $pop.find('.cesTagFind').val('');
          pick(id, true);
          list();
          $pop.find('.cesTagFind').trigger('focus');
        })
        .always(() => {
          btn.disabled = false;
        });
    });
    $pop.on('click', '.cesTagOpt:not(.cesTagNew)', function () {
      pick(this.getAttribute('data-v'), true);
      list();
      $pop.find('.cesTagFind').trigger('focus');
    });
    $box.on('click', '.cesTagX', function () {
      if (!sel.disabled) pick($(this).closest('.cesTagChip').attr('data-v'), false);
    });
    $sel.on('change', draw);
    draw();
    return $box;
  };
})(window.jQuery);

// CES 2.3.0 (review 12-09), phone: the top bar and the sub-tabs are one row that scrolls sideways (the open item in
// view); the editor header keeps Live and Save in its row, the other buttons open with "⋯".
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenUiL10n || {};
  $(function () {
    if (!document.body.classList.contains('ppsgen-ui')) return;
    const toActive = (bar, sel) => {
      const on = bar && bar.querySelector(sel);
      if (on && bar.scrollWidth > bar.clientWidth) bar.scrollLeft = Math.max(0, on.offsetLeft - (bar.clientWidth - on.offsetWidth) / 2);
    };
    if (window.innerWidth < 783) {
      toActive(document.querySelector('.ppsgenTopBar'), '.ppsgenTopBarLinkOn');
      toActive(document.querySelector('.ppsgenSubTabs'), '[aria-current], .ppsgenSubTabOn, .ppsgenSubTabsActive, .cesOn');
    }
    const acts = document.querySelector('.ppsgenEditorHeaderActions');
    if (acts && !acts.querySelector('.cesHeadMore')) {
      const more = document.createElement('button');
      more.type = 'button';
      more.className = 'cesHeadMore';
      more.setAttribute('aria-expanded', 'false');
      more.setAttribute('aria-label', L.moreActions || 'More actions');
      more.title = L.moreActions || 'More actions';
      more.innerHTML = '<span class="dashicons dashicons-ellipsis"></span>';
      acts.appendChild(more);
      more.addEventListener('click', () => {
        const on = acts.classList.toggle('cesMoreOpen');
        more.setAttribute('aria-expanded', on ? 'true' : 'false');
      });
    }
  });
})(window.jQuery);

// CES 2.3.0: the option list editor of select / radio / checkbox fields (contact fields and form fields, free and PRO).
// One option = one line: ⋮⋮ · Value · Label · "Default" · "Disabled" (or "Remove from form") · delete. The chips are the
// same checkboxToggle fields (a click toggles the checkbox); "+ Add option" presses the list's own + button; "Paste a
// list" adds one option per line through it. Names, ids and the sortable handle stay as they were.
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenUiL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);
  const esc = (x) => String(x).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
  const KINDS = { checked: ['optDefault', 'Default', 'Checked / selected by default'], disabled: ['optDisabled', 'Disabled', 'Disabled by default'], remove: ['optRemove', 'Not in this form', 'Remove the option from this form'] };

  function decorate(row) {
    if (!row || row.classList.contains('cesOptRow')) return;
    row.classList.add('cesOptRow');
    Array.prototype.forEach.call(row.children, (cell) => {
      const cb = cell.querySelector('input[type="checkbox"][name]');
      const m = cb && cb.getAttribute('name').match(/\[(checked|disabled|remove)\]$/);
      if (m) {
        const k = KINDS[m[1]];
        cell.classList.add('cesOptFlag', 'cesOptFlag-' + m[1]);
        cell.setAttribute('title', t(k[0] + 'Title', k[2]));
        cell.setAttribute('role', 'switch');
        cell.setAttribute('aria-checked', cb.checked ? 'true' : 'false');
        const lab = cell.querySelector('.ppsgenComponentLabel');
        if (lab && !lab.querySelector('.cesOptFlagText')) {
          const s = document.createElement('span');
          s.className = 'cesOptFlagText';
          s.textContent = t(k[0], k[1]);
          lab.appendChild(s);
        }
      } else if (cell.querySelector('.ppsgenComponentOptionsListBtnWrapper')) {
        cell.classList.add('cesOptBtnCell');
      }
    });
  }

  function addOptionVia($box) {
    const add = $box.find('.ppsgenComponentOptionTemplate .ppsgenComponentOptionsListBtnAdd').first();
    if (add.length) add.trigger('click');
    return $box.find('.ppsgenComponentOptionsList > .ppsgenComponentOptionInline').last();
  }

  function build() {
    document.querySelectorAll('.ppsgenComponentOptionTemplate, .ppsgenComponentOptionsList > .ppsgenComponentOptionInline').forEach(decorate);
    document.querySelectorAll('.ppsgenComponentOptionsList').forEach((list) => {
      if (list.dataset.cesOpts) return;
      list.dataset.cesOpts = '1';
      const sync = () => {
        list.querySelectorAll(':scope > .ppsgenComponentOptionInline').forEach(decorate);
        // options rendered by script get their checked state without a change event
        list.querySelectorAll('.cesOptFlag').forEach((f) => {
          const cb = f.querySelector('input[type="checkbox"][name]');
          if (cb) f.setAttribute('aria-checked', cb.checked ? 'true' : 'false');
        });
      };
      new MutationObserver(sync).observe(list, { childList: true });
      const $box = $(list).parent();
      // only where the list has its own + (contact fields). A form shows its contact field's options: their values
      // and order belong to the contact field (the form keeps label / default / disabled / hidden per option), so
      // there is no drag handle in a form — a link to the field instead.
      if (!$box.find('.ppsgenComponentOptionTemplate .ppsgenComponentOptionsListBtnAdd').length) {
        $box.addClass('cesOptBox cesOptBoxForm');
        $(list).after(`<div class="cesOptNote">${esc(t('optFromField', 'Values and order come from the contact field.'))} <a href="#" class="cesOptFieldLink">${esc(t('optEditField', 'Edit the field'))} ↗</a></div>`);
        return;
      }
      $box.addClass('cesOptBox');
      const $bar = $(
        `<div class="cesOptBar"><button type="button" class="cesOptAdd"><span class="dashicons dashicons-plus-alt2"></span>${esc(t('optAdd', 'Add option'))}</button><button type="button" class="cesOptPasteBtn" aria-expanded="false">${esc(t('optPaste', 'Paste a list'))}</button></div><div class="cesOptPaste" hidden><textarea rows="4" placeholder="${esc(t('optPastePh', 'One option per line. "value | label" if they differ.'))}"></textarea><button type="button" class="ppsgenBtnPrimary cesOptPasteGo">${esc(t('optPasteGo', 'Add these'))}</button></div>`
      );
      $(list).after($bar);
      $bar.on('click', '.cesOptAdd', () => {
        const $row = addOptionVia($box);
        $row.find('input[type="text"]').first().trigger('focus');
      });
      $bar.on('click', '.cesOptPasteBtn', function () {
        const $p = $bar.filter('.cesOptPaste');
        $p.prop('hidden', !$p.prop('hidden'));
        this.setAttribute('aria-expanded', $p.prop('hidden') ? 'false' : 'true');
        if (!$p.prop('hidden')) $p.find('textarea').trigger('focus');
      });
      $bar.on('click', '.cesOptPasteGo', () => {
        const $ta = $bar.filter('.cesOptPaste').find('textarea');
        String($ta.val() || '')
          .split(/\r?\n/)
          .map((x) => x.trim())
          .filter(Boolean)
          .forEach((line) => {
            const parts = line.split('|').map((x) => x.trim());
            const $row = addOptionVia($box);
            const $in = $row.find('input[type="text"][name]');
            $in.filter('[name$="[value]"]').val(parts[0]).trigger('change');
            $in.filter('[name$="[label]"]').val(parts.length > 1 ? parts.slice(1).join('|') : parts[0]).trigger('change');
          });
        $ta.val('');
        $bar.filter('.cesOptPaste').prop('hidden', true);
        $bar.find('.cesOptPasteBtn').attr('aria-expanded', 'false');
      });
    });
  }

  $(document).on('click', '.cesOptFieldLink', function (e) {
    const id = parseInt($(this).closest('.ppsgenCffOptionContainer, form, body').find('[name="field_id"]').first().val() || '0', 10);
    if (!id) {
      e.preventDefault();
      return;
    }
    this.href = 'admin.php?page=ppsgen&tab=contact_field_edit&id=' + id;
    this.target = '_blank';
    this.rel = 'noopener';
  });
  $(document).on('change', '.cesOptFlag input[type="checkbox"]', function () {
    $(this).closest('.cesOptFlag').attr('aria-checked', this.checked ? 'true' : 'false');
  });

  // a chip toggles its checkbox (the switch's own label and input still work)
  $(document).on('click', '.cesOptFlag', function (e) {
    if ($(e.target).closest('label, input').length) return;
    const cb = this.querySelector('input[type="checkbox"][name]');
    if (cb && !cb.disabled) cb.click();
  });
  $(document).on('keydown', '.cesOptFlag', function (e) {
    if (e.key !== ' ' && e.key !== 'Enter') return;
    e.preventDefault();
    const cb = this.querySelector('input[type="checkbox"][name]');
    if (cb && !cb.disabled) cb.click();
  });

  $(function () {
    if (!document.body.classList.contains('ppsgen-ui')) return;
    build();
    document.querySelectorAll('.cesOptFlag').forEach((c) => c.setAttribute('tabindex', '0'));
    new MutationObserver(() => {
      document.querySelectorAll('.cesOptFlag:not([tabindex])').forEach((c) => c.setAttribute('tabindex', '0'));
    }).observe(document.body, { childList: true, subtree: true });
  });
})(window.jQuery);

// CES 2.3.0: plain checkboxes get one themed look (.cesCb, see ppsgen.backend.theme.css). Only the look: the input, its
// name, value and events stay. Left alone: the round row pickers of the lists, inputs hidden under switches / chips /
// segments / day pills (they are invisible or followed by the switch's <i>), and anything absolutely placed.
(function () {
  'use strict';
  const SKIP_CLASS = ['ppsgenTableListSelectCheckbox', 'ppsgenTableListSelectAllCheckbox', 'ppsgenEditorLiveInput', 'cesLiveInput'];
  const SKIP_IN = '.ppsgenSwitch, .ppsgenSwitchWrapper, .cesLive, .ppsgenDayPill, .ppsgenDayPicker, .cesTagHost, .cesTplBrand, .ppsgenEditorLive, .cesSeg, .cesChip, .ppsgenLivePreview, .cesOptFlag';
  function plain(cb) {
    if (SKIP_CLASS.some((c) => cb.classList.contains(c)) || cb.closest(SKIP_IN)) return false;
    const next = cb.nextElementSibling;
    if (next && next.tagName === 'I') return false;
    if (cb.classList.contains('cesCb')) return true; // already ours: the checks below would read our own CSS
    const cs = window.getComputedStyle(cb);
    if (cs.display === 'none' || parseFloat(cs.opacity) < 0.05 || cs.visibility === 'hidden' || cs.position === 'absolute' || cs.position === 'fixed') return false;
    const w = parseFloat(cs.width);
    if (!isNaN(w) && w < 6) return false;
    return true;
  }
  function mark(root) {
    if (!root || !root.querySelectorAll) return;
    const list = root.matches && root.matches('input[type="checkbox"]') ? [root] : root.querySelectorAll('input[type="checkbox"]');
    // checked again when moved (a script may put a plain checkbox under a switch later)
    list.forEach((cb) => cb.classList.toggle('cesCb', plain(cb)));
  }
  function start() {
    if (!document.body || !document.body.classList.contains('ppsgen-ui')) return;
    mark(document.body);
    let queued = [];
    let raf = 0;
    new MutationObserver((muts) => {
      muts.forEach((m) => m.addedNodes.forEach((n) => n.nodeType === 1 && queued.push(n)));
      if (!queued.length || raf) return;
      raf = window.requestAnimationFrame(() => {
        const nodes = queued;
        queued = [];
        raf = 0;
        nodes.forEach((n) => n.isConnected && mark(n));
      });
    }).observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();

// CES 2.3.0: the notice after modules were turned on (modules/dashboard/tpl/content.php): close, or send / delete the
// emails that waited in the queue
(function ($) {
  'use strict';
  if (!$) return;
  $(document).on('click', '.cesModulesOnBtn', function () {
    const btn = this;
    const op = btn.dataset.op;
    if (btn.dataset.confirm && !window.confirm(btn.dataset.confirm)) return;
    const box = btn.closest('.cesModulesOn');
    box.querySelectorAll('button').forEach((b) => (b.disabled = true));
    $.post(window.ajaxurl, { action: 'modulesNotice', plugin: 'ppsgen', mod: 'dashboard', op, nonce_code: (window.ppsgenAjax && window.ppsgenAjax.nonce) || '' })
      .done((r) => {
        if (op === 'dismiss') {
          box.remove();
          return;
        }
        const q = box.querySelector('.cesModulesOnQueue');
        if (q) q.textContent = (r && r.data && r.data.message) || '';
        box.querySelectorAll('.cesModulesOnBtn:not(.cesModulesOnClose)').forEach((b) => b.remove());
        box.querySelectorAll('button').forEach((b) => (b.disabled = false));
        if (!box.querySelector('.cesModulesOnClose')) {
          const x = document.createElement('button');
          x.type = 'button';
          x.className = 'cesModulesOnBtn cesModulesOnClose';
          x.dataset.op = 'dismiss';
          x.setAttribute('aria-label', ppsgenT('Close'));
          x.innerHTML = '<span class="dashicons dashicons-no-alt"></span>';
          box.querySelector('.cesModulesOnActs').appendChild(x);
        }
      })
      .fail(() => box.querySelectorAll('button').forEach((b) => (b.disabled = false)));
  });
})(window.jQuery);
