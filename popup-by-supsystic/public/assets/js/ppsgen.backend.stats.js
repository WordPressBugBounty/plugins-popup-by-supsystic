/* CES 2.3.2: the Stats of a popup and of a form (modules/popup/stats_tab.php makes the numbers and their texts) and of a
 * newsletter, an automation and a step of it (modules/eca/stats_tab.php). Everything is put on the page as text, never as
 * HTML: names of pages, links and codes come from visitors. */
window.cesStatsDraw = function (root, L) {
  'use strict';
  const $ = window.jQuery;
  const T = L.t;
  const kind = root.dataset.kind;
  // n = newsletter, a = automation, s = a step of it; p = popup, f = form
  const mail = 'nas'.includes(kind);
  const id = root.dataset.id;
  const cache = { [L.data.period]: L.data };
  let data = L.data;
  let dim = 'page';
  let wide = false;

  /** el('div.cls', {attr: value}, child, child…): strings are text */
  const el = (tag, attrs, ...children) => {
    const [name, ...cls] = tag.split('.');
    const node = document.createElement(name || 'div');
    if (cls.length) node.className = cls.join(' ');
    Object.entries(attrs || {}).forEach(([k, v]) => {
      if (v === false || v === null || v === undefined) return;
      if (k.startsWith('on')) node.addEventListener(k.slice(2), v);
      else node.setAttribute(k, v === true ? '' : v);
    });
    children.flat(Infinity).forEach((c) => c !== null && c !== undefined && c !== false && c !== '' && node.append(c));
    return node;
  };
  const svg = (tag, attrs, text) => {
    const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
    Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
    if (text !== undefined) node.textContent = text;
    return node;
  };
  const num = (n) => Number(n).toLocaleString(document.documentElement.lang || undefined);
  const post = (action, extra) => $.post(window.ajaxurl, Object.assign({ plugin: 'ppsgen', mod: mail ? 'eca' : 'popup', action, nonce_code: window.ppsgenAjax.nonce, kind, obj: id, period: data.period }, extra));
  const failed = () => window.alert(T.error);

  // ---- where a button leads: a tab of the editor, the phone view, the pages below, or an address
  const go = (where) => {
    if (/^https?:/.test(where)) {
      window.location.href = where;
      return;
    }
    // a draft copy of the newsletter for those who did not open it
    if (where === 'quiet') {
      root.classList.add('isLoading');
      post('statsQuiet')
        .done((r) => (r && r.success ? (window.location.href = r.data.url) : failed()))
        .fail(failed)
        .always(() => root.classList.remove('isLoading'));
      return;
    }
    if (where === 'stepOptions' || where === 'stepFields') {
      document.querySelector('.ppsgenChainStepBtn[data-tab="' + where + '"]').click();
      return;
    }
    // the saved versions: the button of the editor, after this click is over (a click elsewhere closes their list)
    if (where === 'history') {
      window.scrollTo({ top: 0 });
      const versions = document.querySelector('.cesVersions');
      if (versions) window.setTimeout(() => versions.click(), 50);
      return;
    }
    if (where.startsWith('field:')) {
      window.cesOpenField(where.slice(6));
      return;
    }
    if (where === 'where') {
      dim = 'page';
      draw();
      root.querySelector('.cesStatsWhere').scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    const tab = document.querySelector('.ppsgenObjEditTabButton[data-tab="' + (where === 'phone' ? 'design' : where) + '"]');
    if (tab) tab.click();
    if (where === 'phone') {
      const phone = document.querySelector('.ppsgenLivePreviewDevice[data-device="mobile"]');
      if (phone) phone.click();
    }
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const ask = () => {
    const chat = window.ppsgenAiChat;
    if (window.cesAiAsk && chat && chat.status && chat.status.ok) window.cesAiAsk(data.ask);
    else window.location.href = L.ai;
  };

  /** A number that leads to its people: the list of this step is on the same page */
  const link = (x, text) =>
    x.url
      ? el('a', { href: x.url, title: x.title, onclick: (e) => 'ns'.includes(kind) && x.to && window.cesStepPeople && (e.preventDefault(), window.cesStepPeople(x.to)) }, text)
      : x.title
        ? el('span', { title: x.title }, text)
        : text;

  // ---- the blocks
  const change = (c) => c && el('span.cesStatsChange.' + (c.up ? 'isUp' : 'isDown'), {}, (c.up ? '▲ ' : '▼ ') + c.text);
  /** "Count sales" on / off: every period is counted anew */
  const sales = (e, on) => {
    e.currentTarget.disabled = true;
    post('statsSales', { on: on ? 1 : 0 })
      .done((r) => {
        if (!r || !r.success) return failed();
        Object.keys(cache).forEach((p) => delete cache[p]);
        data = cache[data.period] = r.data;
        draw();
      })
      .fail(failed);
  };
  /** The goal of the popup: picked in its card. A test is judged by it: its card is made by the server again */
  const pick = (e) => {
    const select = e.currentTarget;
    select.disabled = true;
    post('statsGoal', { goal: select.value })
      .done((r) => {
        if (!r || !r.success) return failed();
        if (document.querySelector('.cesAbTable')) {
          window.location.href = window.location.pathname + '?page=ppsgen&tab=popup_edit&id=' + id + '&obj_edit_active_tab=stats';
          return;
        }
        Object.keys(cache).forEach((p) => delete cache[p]);
        data = cache[data.period] = r.data;
        draw();
      })
      .fail(failed);
  };
  const card = (title, c) => {
    const head = c.pick && c.pick.length > 1 ? el('select.cesStatsGoal', { 'aria-label': T.goal, title: T.goal, onchange: pick }, c.pick.map(([v, name]) => el('option', { value: v, selected: v === c.goal }, name))) : title;
    const turn = c.switch && el('button.' + (c.off ? 'cesStatsBtn' : 'cesStatsMore'), { type: 'button', title: T.salesNote, onclick: (e) => sales(e, c.switch === 'on') }, c.off ? T.salesOn : c.switch === 'on' ? T.salesMore : T.salesOff);
    if (c.off) return el('div.cesStatsCard.cesStatsKpi.isOff', {}, el('div.cesStatsLabel', {}, title), turn, el('small', {}, T.salesNote));
    const notes = [...(c.notes || [{ text: c.text }]).map((n) => n.text && link(n, n.text)), change(c.change)].filter(Boolean).flatMap((x, i) => (i ? [' · ', x] : [x]));
    return el('div.cesStatsCard.cesStatsKpi', {}, el('div.cesStatsLabel', {}, head), el('div.cesStatsValue' + (/\d|—/.test(c.value) ? '' : '.isText'), {}, link(c, c.value)), el('div.cesStatsSub', {}, notes), turn);
  };

  const ICONS = {
    phone: 'M7 2h10a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zM11 18.5h2',
    clock: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2',
    chart: 'M4 4v16h16M8 16v-5M12 16V8M16 16v-3',
    form: 'M5 3h14v18H5zM8 8h8M8 12h8M8 16h4',
    code: 'M9 9h11v11H9zM5 15H4V4h11v1',
    mail: 'M3 6h18v12H3zM3.5 7l8.5 6.5L20.5 7',
  };
  const icon = (name) => {
    const s = svg('svg', { viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '1.8', 'stroke-linecap': 'round', 'stroke-linejoin': 'round' });
    s.append(svg('path', { d: ICONS[name] || ICONS.chart }));
    return el('span.cesStatsIcon', { 'aria-hidden': 'true' }, s);
  };

  const head = () =>
    el(
      'div.cesStatsHead',
      {},
      el('div', {}, el('h3', {}, data.name, data.rating && el('span.cesStatsRating' + (data.rating.good ? '.isGood' : ''), {}, (data.rating.good ? '✓ ' : '') + data.rating.text)), data.compared && el('p', {}, data.compared)),
      kind !== 'n' && el(
        'div.cesSegments.cesStatsPeriod',
        { role: 'radiogroup', 'aria-label': T.period },
        [7, 30, 90, 0].map((p) => el('button.cesSegment' + (p === data.period ? '.cesOn' : ''), { type: 'button', role: 'radio', 'aria-checked': p === data.period ? 'true' : 'false', onclick: () => load(p) }, T['p' + p]))
      )
    );

  const next = () => {
    const tips = data.tips || [];
    return el(
      'section.cesStatsCard.cesStatsNext',
      {},
      el('div.cesStatsTitle', {}, el('h4', {}, T.next), el('button.cesStatsAsk', { type: 'button', onclick: ask }, T.ask)),
      tips.length ? el('ul', {}, tips.map((x) => el('li', {}, icon(x.icon), el('div', {}, el('b', {}, x.title), el('small', {}, x.text)), x.button && el('button.cesStatsBtn', { type: 'button', onclick: () => ('ns'.includes(kind) && x.to && window.cesStepPeople ? window.cesStepPeople(x.to) : go(x.go)) }, x.button)))) : data.early && el('p.cesStatsMuted', {}, data.early)
    );
  };

  /** The days as columns that fit: days, or weeks, or months */
  const columns = (width) => {
    const days = data.days;
    const unit = width / days.length >= 6 ? 'day' : width / (days.length / 7) >= 6 ? 'week' : 'month';
    if (unit === 'day') return { unit, cols: days.map((d) => ({ label: d[1], tip: d[1], v: d[2], a: d[3], marks: d[4] })) };
    const cols = [];
    let key = null;
    days.forEach((d) => {
      const date = new Date(d[0] + 'T12:00:00');
      const k = unit === 'month' ? d[0].slice(0, 7) : Math.floor((date.getTime() / 864e5 + 3) / 7);
      if (k !== key) cols.push({ label: unit === 'month' ? data.months[k] : d[1], from: d[1], v: 0, a: 0, marks: [] });
      key = k;
      const c = cols[cols.length - 1];
      c.v += d[2];
      c.a += d[3];
      d[4].forEach((m) => c.marks.includes(m) || c.marks.push(m));
      c.tip = unit === 'month' ? c.label : c.from + ' – ' + d[1];
    });
    return { unit, cols };
  };

  const COLORS = { a: ' isActions', s: ' isSent' };
  /** Columns of cols[key]; ticks = [[column, text]] instead of the dates; inset = [left, right], room for an axis */
  const plot = (cols, key, width, height, axis, { ticks = null, inset = [0, 0] } = {}) => {
    const base = height - (axis ? 24 : 6);
    // the names of the marks have a line of their own over the numbers
    const top = key === 'v' && cols.some((c) => c.marks && c.marks.length) ? 34 : 16;
    const max = Math.max(...cols.map((c) => c[key]), 1);
    const step = (width - inset[0] - inset[1]) / cols.length;
    const bar = Math.min(22, step - (step > 8 ? 4 : 1.5));
    const s = svg('svg', { width, height, viewBox: `0 0 ${width} ${height}`, role: 'presentation' });
    s.append(svg('line', { class: 'cesStatsAxis', x1: inset[0], x2: width - inset[1], y1: base + 0.5, y2: base + 0.5 }));
    const every = Math.max(1, Math.ceil(64 / step));
    let taken = -9;
    cols.forEach((c, i) => {
      const x = inset[0] + i * step + (step - bar) / 2;
      if (c.marks && c.marks.length) {
        s.append(svg('line', { class: 'cesStatsMark', x1: i * step, x2: i * step, y1: 4, y2: base }));
        // its name after the line or before it, where no other name is
        const at = i * step;
        const name = T.marks[c.marks[c.marks.length - 1]] || '';
        const long = Array.from(name).reduce((n, ch) => n + (ch > '\u2e80' ? 12 : 7), 5);
        const after = at > taken + 4 && at + long <= width;
        const before = at - long > taken + 4;
        if (key === 'v' && (after || before)) {
          const left = before && (!after || at > width / 2);
          s.append(svg('text', { class: 'cesStatsMarkText', x: at + (left ? -5 : 5), y: 13, 'text-anchor': left ? 'end' : 'start' }, name));
          taken = left ? at : at + long;
        }
      }
      if (c[key]) {
        const h = Math.max(3, ((base - top) * c[key]) / max);
        const r = Math.min(4, h, bar / 2);
        s.append(svg('path', { class: 'cesStatsBar' + (COLORS[key] || ''), d: `M${x} ${base}V${base - h + r}Q${x} ${base - h} ${x + r} ${base - h}H${x + bar - r}Q${x + bar} ${base - h} ${x + bar} ${base - h + r}V${base}Z` }));
      }
      // the date under every few columns, counted from the last one
      if (axis && !ticks && (cols.length - 1 - i) % every === 0) {
        const half = Math.min(30, step * every * 0.5);
        s.append(svg('text', { class: 'cesStatsDate', x: Math.max(half, Math.min(width - half, x + bar / 2)), y: height - 6, 'text-anchor': 'middle' }, c.label || ''));
      }
    });
    (ticks || []).forEach(([i, text]) => {
      s.append(svg('text', { class: 'cesStatsDate', x: inset[0] + i * step, y: height - 6, 'text-anchor': i === 0 ? 'start' : i >= cols.length ? 'end' : 'middle' }, text));
    });
    const peak = cols.findIndex((c) => c[key] === max);
    if (peak >= 0 && max > 1) {
      const x = inset[0] + peak * step + step / 2;
      s.append(svg('text', { class: 'cesStatsPeak', x: Math.max(14, Math.min(width - 14, x)), y: top - 4, 'text-anchor': 'middle' }, num(max)));
    }
    return s;
  };

  /**
   * A chart: the title, one or two plots under each other, the tip of the column under the pointer (or the arrow keys).
   * draw(width) gives {title, plots, count, inset, tip(i)}; series = the lines over the plots; table = the same for a reader.
   */
  const chartCard = ({ muted, series, draw, table, notes, under }) => {
    const box = el('div.cesStatsPlots', { tabindex: '0' });
    const tip = el('div.cesStatsTip', { hidden: true });
    const title = el('h4');
    const places = series.map(() => el('div'));
    series.forEach((x, i) => box.append(x, places[i]));
    box.append(tip);
    let now = null;
    let width = 0;
    let at = -1;
    const paint = () => {
      const w = Math.floor(box.clientWidth);
      if (!w || w === width) return;
      width = w;
      now = draw(w);
      title.textContent = now.title;
      now.plots.forEach((x, i) => places[i].replaceChildren(x));
    };
    const step = () => (width - now.inset[0] - now.inset[1]) / now.count;
    const show = (i) => {
      if (!now || i < 0 || i >= now.count) return;
      tip.replaceChildren(...now.tip(i));
      tip.hidden = false;
      const x = now.inset[0] + i * step();
      tip.style.left = Math.max(0, Math.min(width - tip.offsetWidth, x + step() / 2 - tip.offsetWidth / 2)) + 'px';
      box.querySelectorAll('.cesStatsHover').forEach((n) => n.remove());
      box.querySelectorAll('svg').forEach((p) => p.prepend(svg('rect', { class: 'cesStatsHover', x, y: 0, width: step(), height: p.getAttribute('height') })));
      at = i;
    };
    const hide = () => {
      tip.hidden = true;
      box.querySelectorAll('.cesStatsHover').forEach((n) => n.remove());
    };
    const last = () => now.count - 1;
    const over = (e) => now && show(Math.max(0, Math.min(last(), Math.floor((e.clientX - box.getBoundingClientRect().left - now.inset[0]) / step()))));
    box.addEventListener('pointermove', over);
    box.addEventListener('click', over);
    box.addEventListener('pointerleave', hide);
    box.addEventListener('blur', hide);
    box.addEventListener('keydown', (e) => {
      const by = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
      if (!by || !now) return;
      e.preventDefault();
      show(at < 0 ? last() : Math.max(0, Math.min(last(), at + by)));
    });
    // the tab may be closed now (no width), and the window may change
    new ResizeObserver(paint).observe(box);
    const rows = table.map((r, i) => el('tr', {}, r.map((c) => el(i ? 'td' : 'th', {}, String(c)))));
    return el('section.cesStatsCard.cesStatsChart', {}, el('div.cesStatsTitle', {}, title, el('span.cesStatsMuted', {}, muted)), box, el('table.screen-reader-text', {}, rows), under, (notes || []).filter(Boolean).map((x) => el('p.cesStatsMuted.cesStatsNote', {}, x)));
  };
  /** "■ Opened   487 + 35 later" over a plot; names = [[class, text]] */
  const seriesLine = (names, sum, more) => el('div.cesStatsSeries', {}, el('span', {}, names.map(([cls, text]) => el('span', {}, el('i' + cls, {}), text))), el('b', {}, sum, more && el('em', {}, more)));

  /** "Edit on 12 Dec: 5.5% act now, 3.1% before"; worse: the way to the versions before it */
  const edited = () => {
    const e = data.edited;
    if (!e) return null;
    const arrow = e.up === null ? null : el('span.cesStatsChange.' + (e.up ? 'isUp' : 'isDown'), { 'aria-hidden': 'true' }, e.up ? '▲' : '▼');
    return el('p.cesStatsEdited', {}, arrow, el('span', {}, e.text), e.history && el('button.cesStatsMore', { type: 'button', onclick: () => go('history') }, e.history));
  };

  const chart = () => {
    let cols = [];
    return chartCard({
      under: edited(),
      muted: data.range,
      series: [seriesLine([['', T.views]], data.sums[0]), seriesLine([['.isActions', T.actions]], data.sums[1])],
      draw: (w) => {
        const c = columns(w);
        cols = c.cols;
        return {
          title: c.unit === 'day' ? T.byDay : c.unit === 'week' ? T.byWeek : T.byMonth,
          plots: [plot(cols, 'v', w, 140, false), plot(cols, 'a', w, 116, true)],
          count: cols.length,
          inset: [0, 0],
          tip: (i) => [el('b', {}, cols[i].tip), el('span', {}, T.views + ': ' + num(cols[i].v)), el('span', {}, T.actions + ': ' + num(cols[i].a)), ...cols[i].marks.map((m) => el('em', {}, T.marks[m] || m))],
        };
      },
      table: [[T.byDay, T.views, T.actions], ...data.days.filter((d) => d[2] || d[3]).map((d) => [d[1], num(d[2]), num(d[3])])],
      notes: [data.undated, data.note],
    });
  };

  // ---- emails
  /** A newsletter: who opened and clicked in the first 48 hours after the email came to them, in columns of 2 hours */
  const hours = () => {
    const h = data.hours;
    const cols = h.open.map((v, i) => ({ v, a: h.click[i] }));
    // what is not tracked in this email has no chart
    const parts = [{ what: 'open', key: 'v', cls: '', text: T.opened, i: 0, height: 120 }, { what: 'click', key: 'a', cls: '.isActions', text: T.clicked, i: 1, height: 110 }].filter((x) => !h.hidden[x.what]);
    if (!parts.length) return null;
    const when = (i) => h.tip.replace('%1$s', 2 * i).replace('%2$s', 2 * i + 2);
    return chartCard({
      muted: T.hoursNote,
      series: parts.map((x) => seriesLine([[x.cls, x.text]], h.sums[x.i], h.later[x.i])),
      draw: (w) => ({
        title: T.hours,
        plots: parts.map((x, i) => plot(cols, x.key, w, x.height, i === parts.length - 1, { ticks: i === parts.length - 1 ? h.ticks.map((t, j) => [j * 6, t]) : null })),
        count: 24,
        inset: [0, 0],
        tip: (i) => [el('b', {}, when(i)), ...parts.map((x) => el('span', {}, x.text + ': ' + num(cols[i][x.key])))],
      }),
      table: [[T.hours, ...parts.map((x) => x.text)], ...cols.map((c, i) => [when(i), ...parts.map((x) => c[x.key])]).filter((r) => r[1] || r[2])],
      notes: [data.note],
    });
  };

  /** Shares (%) as two lines over the columns of "sent"; the last part is dashed: people still open and click */
  const lines = (rows, width, height, inset, parts) => {
    const base = height - 24;
    const top = 12;
    const most = Math.max(...rows.flatMap((r) => parts.map((x) => r[x.what] || 0)));
    const [max, tick] = [[10, 5], [20, 5], [30, 10], [50, 25], [75, 25], [100, 25]].find((x) => x[0] >= most) || [100, 25];
    const step = (width - inset[0] - inset[1]) / rows.length;
    const x = (i) => inset[0] + (i + 0.5) * step;
    const y = (v) => base - ((base - top) * v) / max;
    const s = svg('svg', { width, height, viewBox: `0 0 ${width} ${height}`, role: 'presentation' });
    for (let g = 0; g <= max; g += tick) {
      s.append(svg('line', { class: g ? 'cesStatsGrid' : 'cesStatsAxis', x1: inset[0], x2: width - inset[1], y1: y(g) + 0.5, y2: y(g) + 0.5 }));
      s.append(svg('text', { class: 'cesStatsDate', x: inset[0] - 6, y: y(g) + 4, 'text-anchor': 'end' }, g + '%'));
    }
    const ends = [];
    parts.forEach(({ what: k, cls: name }) => {
      const cls = name.replace('.', ' ');
      const at = rows.map((r, i) => (r[k] === null ? null : i)).filter((i) => i !== null);
      at.forEach((i, n) => {
        const from = at[n - 1];
        if (from !== undefined) s.append(svg('line', { class: 'cesStatsLn' + cls + (i === rows.length - 1 ? ' isNow' : ''), x1: x(from), y1: y(rows[from][k]), x2: x(i), y2: y(rows[i][k]) }));
      });
      const i = at[at.length - 1];
      if (i !== undefined) {
        s.append(svg('circle', { class: 'cesStatsDot' + cls, cx: x(i), cy: y(rows[i][k]), r: 5 }));
        ends.push({ x: x(i) + 9, y: y(rows[i][k]) + 4, text: num(rows[i][k]) + '%' });
      }
    });
    // two numbers at one height do not cover each other
    if (ends.length > 1 && Math.abs(ends[0].y - ends[1].y) < 14 && Math.abs(ends[0].x - ends[1].x) < 40) {
      const up = ends[0].y <= ends[1].y ? ends : [...ends].reverse();
      const mid = (up[0].y + up[1].y) / 2;
      up[0].y = Math.min(mid - 7, base - 14);
      up[1].y = up[0].y + 14;
    }
    ends.forEach((e) => s.append(svg('text', { class: 'cesStatsPeak', x: e.x, y: e.y }, e.text)));
    const now = rows[rows.length - 1].sent > 0;
    if (now) s.append(svg('text', { class: 'cesStatsDate', x: width, y: height - 6, 'text-anchor': 'end' }, T.coming));
    const every = Math.max(1, Math.ceil(64 / step));
    rows.forEach((r, i) => {
      if ((rows.length - 1 - i) % every === 0 && (!now || x(i) < width - 140) && x(i) < width - 20) s.append(svg('text', { class: 'cesStatsDate', x: Math.max(inset[0] + 18, x(i)), y: height - 6, 'text-anchor': 'middle' }, r.label));
    });
    return s;
  };

  const weeks = () => {
    const w = data.weeks;
    const cols = w.rows.map((r) => ({ s: r.sent, label: r.label }));
    const parts = [{ what: 'open', cls: '', text: T.opened }, { what: 'click', cls: '.isActions', text: T.clicked }].filter((x) => !w.hidden[x.what]);
    const inset = [38, 48];
    const share = (v) => (v === null ? '—' : num(v) + '%');
    const title = { day: T.byDay, week: T.byWeek, month: T.byMonth }[w.unit];
    return chartCard({
      muted: w.range,
      series: [seriesLine([['.isSent', T.sent]], w.sum), parts.length > 0 && seriesLine(parts.map((x) => [x.cls, x.text]), '', T.of[w.unit])].filter(Boolean),
      draw: (width) => ({
        title,
        plots: [plot(cols, 's', width, 104, !parts.length, { inset }), parts.length > 0 && lines(w.rows, width, 180, inset, parts)].filter(Boolean),
        count: cols.length,
        inset,
        tip: (i) => [el('b', {}, w.rows[i].tip), el('span', {}, T.sent + ': ' + num(w.rows[i].sent)), ...parts.map((x) => el('span', {}, x.text + ': ' + share(w.rows[i][x.what])))],
      }),
      table: [[title, T.sent, ...parts.map((x) => x.text)], ...w.rows.filter((r) => r.sent).map((r) => [r.tip, r.sent, ...parts.map((x) => share(r[x.what]))])],
      notes: [data.note],
    });
  };

  /** An automation, email by email; between the emails: where the other people are */
  const mails = () => {
    const cell = (cls, label, ...x) => el('div' + cls, {}, el('span.cesMailLabel', {}, label), ...x);
    const share = (label, v, cls) => cell('.cesMailShare', label, v === null ? el('small', {}, T.untracked) : [el('span.cesStatsLine' + cls, {}, v > 0 && el('i', { style: 'width:' + v + '%' })), el('b', {}, v + '%')]);
    return el(
      'section.cesStatsCard.cesStatsMails',
      {},
      el('div.cesStatsTitle', {}, el('h4', {}, T.mails), el('span.cesStatsMuted', {}, data.mailsNote)),
      el('div.cesMailRow.isHead', { 'aria-hidden': 'true' }, [T.mail, T.got, T.opened, T.clicked, T.left].map((x) => el('div', {}, x))),
      data.mails.map((m) => [
        m.gap.length > 0 && el('div.cesMailGap', {}, m.gap.map((g) => el('span', {}, link(g, g.text)))),
        el(
          'div.cesMailRow' + (m.hook ? '.isHook' : ''),
          {},
          el('div.cesMailName', {}, el('a', { href: m.url }, m.name), el('small', {}, m.when)),
          cell('.cesMailNum', T.got, el('b', {}, link({ url: m.gotUrl }, m.got))),
          m.hook ? el('div.cesMailHook', {}, m.hook) : [share(T.opened, m.open, ''), share(T.clicked, m.click, '.isActions'), cell('.cesMailNum', T.left, el('b', {}, link({ url: m.leftUrl }, m.left)))]
        ),
      ])
    );
  };

  /** Rows with a number: who did not get the email, the answers of a webhook */
  const rowsCard = (title, rows) => el('section.cesStatsCard.cesStatsDid', {}, el('h4', {}, title), rows.map((r) => el('div.cesStatsRow.isPlain', {}, el('div.cesStatsName', { title: r.name }, r.name, r.sub && el('small', { title: r.sub }, r.sub)), el('b', {}, link(r, r.text)))));

  const bar = (part, grey) => el('span.cesStatsLine' + (grey ? '.isGrey' : ''), {}, part > 0 && el('i', { style: 'width:' + Math.max(2, Math.min(100, part)).toFixed(1) + '%' }));

  const did = () => {
    const rows = data.did || [];
    const max = Math.max(1, ...rows.map((r) => r.n));
    const list = (n) => rows.slice(0, n).map((r) => el('div.cesStatsRow' + (r.grey ? '.isGrey' : ''), {}, el('div.cesStatsName', { title: r.name }, r.name, r.sub && el('small', {}, r.sub)), bar((r.n / max) * 100, r.grey), el('b', {}, link(r, r.text))));
    const box = el('div', {}, list(7));
    return el('section.cesStatsCard.cesStatsDid', {}, el('h4', {}, T.did), rows.length ? box : el('p.cesStatsMuted', {}, T.nothing), rows.length > 7 && el('button.cesStatsMore', { type: 'button', onclick: (e) => (box.replaceChildren(...list(rows.length)), e.target.remove()) }, T.all));
  };

  const country = (code) => {
    try {
      return new Intl.DisplayNames([document.documentElement.lang || 'en'], { type: 'region' }).of(code) || code;
    } catch (e) {
      return code;
    }
  };

  const where = () => {
    const dims = Object.keys(T.tabs).filter((d) => data.where[d] && data.where[d].length);
    if (!dims.includes(dim)) dim = dims[0] || 'page';
    const rows = data.where[dim] || [];
    const max = Math.max(0.01, ...rows.map((r) => r.rate));
    const shown = wide ? rows : rows.slice(0, 8);
    return el(
      'section.cesStatsCard.cesStatsWhere',
      {},
      el('h4', {}, T.where),
      dims.length > 1 && el('div.cesStatsTabs', {}, dims.map((d) => el('button' + (d === dim ? '.isOn' : ''), { type: 'button', 'aria-pressed': d === dim ? 'true' : 'false', onclick: () => ((dim = d), (wide = false), box.replaceWith((box = where()))) }, T.tabs[d]))),
      rows.length
        ? el(
            'table',
            {},
            el('tr', {}, el('th', {}, T.names[dim]), el('th', {}, T.shown), el('th', {}, T.acted), el('th.cesStatsBarCell', {}), el('th', {}, T.rate)),
            shown.map((r) => {
              const name = dim === 'country' ? country(r.name) : r.name;
              return el('tr', {}, el('td', { title: name }, name), el('td', {}, r.n), el('td', {}, r.acted), el('td.cesStatsBarCell', {}, bar((r.rate / max) * 100)), el('td', {}, el('b', {}, r.text)));
            })
          )
        : el('p.cesStatsMuted', {}, T.nothing),
      rows.length > shown.length && el('button.cesStatsMore', { type: 'button', onclick: () => ((wide = true), box.replaceWith((box = where()))) }, T.all),
      rows.length > 0 && dim !== 'device' && el('p.cesStatsMuted.cesStatsNote', {}, T.whereNote)
    );
  };
  let box = null;

  /** Under the way to a sale: the fields where people left the form */
  const left = () => data.left && el('div.cesStatsLeft', {}, el('h5', {}, data.left.title), data.left.rows.map((r) => el('div.cesStatsRow', {}, el('div.cesStatsName', { title: r.name }, r.name), bar((r.n / Math.max(...data.left.rows.map((x) => x.n))) * 100), el('b', {}, r.text))));
  const path = () => data.path && el('section.cesStatsCard', {}, el('h4', {}, T.path), el('div.cesStatsPath', {}, data.path.map((s) => el('div', {}, el('b', {}, s.n), s.text, s.sub && el('small', {}, s.sub)))), left());

  // ---- all actions (a popup; the entries of a form are under its stats)
  const log = el('section.cesStatsCard.cesStatsLog', { hidden: true });
  const logRows = (rows) =>
    rows.map((r) =>
      el(
        'div.cesStatsEntry',
        { 'data-id': r.id },
        el('span.cesStatsWhen', {}, r.when),
        el('div', {}, el('b', {}, r.name), el('small', {}, r.page ? el('a', { href: r.page, target: '_blank', rel: 'noopener' }, r.path) : '', r.page && r.more ? ' · ' : '', r.more)),
        el('button.cesStatsDel', { type: 'button', title: T.delete, 'aria-label': T.delete, onclick: (e) => drop(e.currentTarget.closest('.cesStatsEntry')) }, '×')
      )
    );
  const drop = (entry) => {
    if (!window.confirm(T.deleteAsk)) return;
    $.post(window.ajaxurl, { plugin: 'ppsgen', mod: 'popup', action: 'deletePopupSubmit', nonce_code: window.ppsgenAjax.nonce, obj: entry.dataset.id }).done((r) => (r && r.success ? entry.remove() : failed())).fail(failed);
  };
  const loadLog = (page, then) => {
    log.classList.add('isLoading');
    post('statsLog', { page_no: page })
      .done((r) => {
        if (!r || !r.success) return failed();
        const pager = el('nav', { onclick: (e) => e.target.dataset.page && loadLog(e.target.dataset.page, () => log.scrollIntoView({ block: 'start', behavior: 'smooth' })) });
        window.cesPager(pager, r.data, r.data.size);
        log.replaceChildren(...logRows(r.data.rows), pager);
        log.hidden = false;
        if (then) then();
      })
      .fail(failed)
      .always(() => log.classList.remove('isLoading'));
  };

  const csv = (e) => {
    const button = e.currentTarget;
    button.disabled = true;
    post('statsCsv')
      .done((r) => {
        if (!r || !r.success) return failed();
        const a = el('a', { href: URL.createObjectURL(new Blob([r.data.csv], { type: 'text/csv;charset=utf-8' })), download: r.data.name });
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 5000);
      })
      .fail(failed)
      .always(() => (button.disabled = false));
  };

  const foot = (empty) =>
    el(
      'div.cesStatsFoot',
      {},
      el('span', {}, T.own),
      el(
        'div',
        {},
        !mail && el('a.cesStatsBtn.isQuiet.' + (kind === 'f' ? 'ppsgenFormResetStatsBtn' : 'ppsgenPopupResetStatsBtn'), { href: '#', role: 'button', 'data-obj': id }, T.reset),
        !empty && el('button.cesStatsBtn', { type: 'button', onclick: csv }, T.csv),
        data.log > 0 && el('button.cesStatsBtn', { type: 'button', onclick: () => (log.childElementCount ? (log.hidden = !log.hidden) : loadLog(1)) }, T.log.replace('%s', num(data.log)))
      )
    );

  // the test of subjects: made by the server, shown over the foot
  const extra = mail && root.parentNode.querySelector('.cesStatsExtra');
  const draw = () => {
    if (data.empty) {
      const e = data.empty;
      root.replaceChildren(el('div.cesStatsHead', {}, el('h3', {}, data.name)), el('section.cesStatsCard.cesStatsEmpty', {}, el('b', {}, e.title), el('p', {}, e.text), e.button && el('button.cesStatsBtn', { type: 'button', onclick: () => go(e.go) }, e.button)));
      return;
    }
    const kpis = (cards) => el('div.cesStatsKpis.is' + cards.length, {}, cards);
    if (mail) {
      const two = [data.did && did(), data.lost && data.lost.length > 0 && rowsCard(T.lost, data.lost)].filter(Boolean);
      root.replaceChildren(
        ...[
          head(),
          kpis(data.cards.map((c) => card(c.title, c))),
          data.tips && next(),
          data.hours && hours(),
          data.mails && data.mails.length > 0 && mails(),
          data.weeks && weeks(),
          two.length > 0 && el('div.cesStatsTwo' + (two.length < 2 ? '.isOne' : ''), {}, two),
          data.answers && data.answers.length > 0 && rowsCard(T.answers, data.answers),
          path(),
          data.helped && el('p.cesStatsMuted', {}, data.helped),
          extra,
          foot(),
        ].filter(Boolean)
      );
      return;
    }
    box = where();
    root.replaceChildren(...[head(), kpis(['people', 'acted', 'contacts', 'sales'].filter((k) => data.cards[k]).map((k) => card(T[k], data.cards[k]))), next(), chart(), el('div.cesStatsTwo', {}, did(), box), path(), foot(), log].filter(Boolean));
  };

  const load = (period) => {
    if (period === data.period) return;
    if (cache[period]) {
      data = cache[period];
      draw();
      return;
    }
    root.classList.add('isLoading');
    post('statsTab', { period })
      .done((r) => {
        if (!r || !r.success) return failed();
        data = cache[period] = r.data;
        wide = false;
        draw();
      })
      .fail(failed)
      .always(() => root.classList.remove('isLoading'));
  };

  draw();
};

/** A field of the form, open in its builder */
window.cesOpenField = function (key) {
  const tab = document.querySelector('.ppsgenObjEditTabButton[data-tab="fields"]');
  if (!tab) return;
  tab.click();
  if (window.ppsgenLivePreview) window.ppsgenLivePreview.selectInBuilder(key);
  window.scrollTo({ top: 0, behavior: 'smooth' });
};

/** The Stats of a newsletter, an automation or a step: read when their tab is opened */
window.cesStatsOpen = function (root) {
  const L = window.cesStatsEmail;
  if (!root || !L || root.dataset.on) return;
  root.dataset.on = '1';
  const failed = () => {
    delete root.dataset.on;
    root.textContent = L.t.error;
  };
  root.classList.add('isLoading');
  window.jQuery
    .post(window.ajaxurl, { plugin: 'ppsgen', mod: 'eca', action: 'statsTab', nonce_code: window.ppsgenAjax.nonce, kind: root.dataset.kind, obj: root.dataset.id, period: 90 })
    .done((r) => (r && r.success && r.data.kind ? window.cesStatsDraw(root, { data: r.data, t: L.t, ai: L.ai }) : failed()))
    .fail(failed)
    .always(() => root.classList.remove('isLoading'));
};

jQuery(function ($) {
  // a link from the Stats of a popup: the field where people leave its form. After the builder has opened a field itself
  const field = new URL(window.location.href).searchParams.get('ces_field');
  if (field) {
    let left = 50;
    const wait = window.setInterval(() => {
      if (!document.querySelector('.ppsgen-cf-col-active') && --left > 0) return;
      window.clearInterval(wait);
      window.cesOpenField(field);
    }, 100);
  }
  const L = window.cesStatsData || window.cesStatsEmail;
  const root = document.querySelector('.cesStats:not([data-kind="s"])');
  if (!root || !L) return;
  if (L.data) window.cesStatsDraw(root, L);
  else $(document).on('click', '.ppsgenObjEditTabButton[data-tab="stats"]', () => window.cesStatsOpen(root));
});
