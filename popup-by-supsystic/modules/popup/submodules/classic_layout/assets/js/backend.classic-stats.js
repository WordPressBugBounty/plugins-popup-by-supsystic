/**
 * Classic statistics of a popup moved from Classic Popup (Stats tab, classic_layout/stats.php): the chart by day / week /
 * month in the look of the CES trend (all time up to today, scrolls sideways when long) and the table of the buckets
 * with data, from window.ppsgenClassicStats. The group is remembered in the browser; the CSV link follows it.
 */
(function () {
  'use strict';

  var DAY = 86400000;
  var STORE = 'ppsgenClassicStatsGroup';
  var PAGE = 30;

  function pad(n) {
    return (n < 10 ? '0' : '') + n;
  }
  function parse(ymd) {
    var p = ymd.split('-');
    return Date.UTC(+p[0], +p[1] - 1, +p[2]);
  }
  function fmt(t) {
    var d = new Date(t);
    return d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate());
  }
  function keyOf(ymd, group) {
    if (group === 'month') {
      return ymd.slice(0, 8) + '01';
    }
    if (group === 'week') {
      var t = parse(ymd);
      return fmt(t - ((new Date(t).getUTCDay() + 6) % 7) * DAY);
    }
    return ymd;
  }
  function nextKey(key, group) {
    var t = parse(key);
    if (group === 'month') {
      var d = new Date(t);
      return fmt(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 1));
    }
    return fmt(t + (group === 'week' ? 7 : 1) * DAY);
  }
  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function num(n) {
    try {
      return Number(n).toLocaleString();
    } catch (e) {
      return String(n);
    }
  }

  function Stats(root, D) {
    this.root = root;
    this.D = D;
    this.col = {};
    for (var i = 0; i < D.cols.length; i++) {
      this.col[D.cols[i]] = i;
    }
    this.shown = PAGE;
  }

  Stats.prototype.label = function (key, group, long) {
    var M = this.D.months;
    var y = key.slice(0, 4);
    var m = M[+key.slice(5, 7) - 1];
    var d = key.slice(8, 10);
    if (group === 'month') {
      return m + ' ' + y;
    }
    if (!long) {
      return d + ' ' + m;
    }
    var text = d + ' ' + m + ' ' + y;
    return group === 'week' ? this.D.i18n.weekOf.replace('%s', text) : text;
  };

  /** [{key, v: [cols...], actions, has}] from the first bucket with data to today's, oldest first */
  Stats.prototype.series = function (group) {
    var D = this.D;
    var n = D.cols.length;
    var map = {};
    for (var i = 0; i < D.days.length; i++) {
      var row = D.days[i];
      var k = keyOf(row[0], group);
      var a = map[k] || (map[k] = new Array(n).fill(0));
      for (var j = 0; j < n; j++) {
        a[j] += row[j + 1] || 0;
      }
    }
    var keys = Object.keys(map).sort();
    if (!keys.length) {
      return [];
    }
    var last = keyOf(D.today, group);
    if (keys[keys.length - 1] > last) {
      last = keys[keys.length - 1];
    }
    var out = [];
    for (var key = keys[0]; key <= last && out.length < 40000; key = nextKey(key, group)) {
      var v = map[key] || new Array(n).fill(0);
      var actions = 0;
      for (var x = 0; x < D.actions.length; x++) {
        actions += v[this.col[D.actions[x]]];
      }
      out.push({ key: key, v: v, actions: actions, has: !!map[key] });
    }
    return out;
  };

  Stats.prototype.render = function (group) {
    this.group = group;
    this.list = this.series(group);
    this.shown = PAGE;
    var btns = this.root.querySelectorAll('[data-ppsgen-classic-group]');
    for (var i = 0; i < btns.length; i++) {
      btns[i].classList.toggle('ppsgenStatsTrendBtnActive', btns[i].getAttribute('data-ppsgen-classic-group') === group);
    }
    var csv = this.root.querySelector('.ppsgenClassicStatsCsv');
    if (csv) {
      csv.setAttribute('href', csv.getAttribute('href').replace(/([?&])group=[a-z]*/, '$1group=' + group));
    }
    this.renderChart();
    this.renderTable();
  };

  Stats.prototype.renderChart = function () {
    var D = this.D;
    var c = this.col;
    var L = D.labels;
    var chart = this.root.querySelector('.ppsgenClassicStatsChart');
    if (!chart) {
      return;
    }
    var list = this.list;
    var max = 0;
    for (var i = 0; i < list.length; i++) {
      max = Math.max(max, list[i].v[c.show], list[i].v[c.unique], list[i].actions, list[i].v[c.close]);
    }
    if (!list.length || max <= 0) {
      chart.className = 'ppsgenStatsTrendChart ppsgenClassicStatsChart';
      chart.innerHTML = '<div class="ppsgenStatsTrendEmpty">' + esc(D.i18n.none) + '</div>';
      return;
    }
    var movedKey = D.movedOn ? keyOf(D.movedOn, this.group) : '';
    var bar = function (cls, value, label) {
      var h = value > 0 ? Math.max(4, Math.round((value / max) * 140)) : 2;
      return '<span class="ppsgenStatsTrendBar ppsgenStatsTrendBar' + cls + (value > 0 ? '' : ' ppsgenClassicStatsZero') + '" style="height: ' + h + 'px;" title="' + esc(label + ': ' + num(value)) + '"></span>';
    };
    var cols = [];
    var year = '';
    for (var k = 0; k < list.length; k++) {
      var p = list[k];
      var y = p.key.slice(0, 4);
      var yearLine = this.group !== 'month' && y !== year ? '<div class="ppsgenClassicStatsYear">' + esc(y) + '</div>' : '';
      year = y;
      var moved = movedKey && p.key === movedKey;
      cols.push(
        '<div class="ppsgenStatsTrendCol' + (moved ? ' ppsgenClassicStatsMovedCol' : '') + '" title="' + esc(this.label(p.key, this.group, true) + (moved ? ' — ' + D.i18n.moved : '')) + '">' +
          '<div class="ppsgenStatsTrendBars">' +
          bar('Primary', p.v[c.show], L.show) +
          bar('Tertiary', p.v[c.unique], L.unique) +
          bar('Secondary', p.actions, L.actions) +
          bar('Danger', p.v[c.close], L.close) +
          '</div>' +
          '<div class="ppsgenStatsTrendLabel">' + esc(this.label(p.key, this.group, false)) + '</div>' +
          yearLine +
          '</div>'
      );
    }
    // Long histories scroll sideways and open at today (newest first in a right-to-left strip)
    var scroll = list.length > 24;
    chart.className = 'ppsgenStatsTrendChart ppsgenClassicStatsChart' + (scroll ? ' ppsgenClassicStatsScroll' : '');
    chart.innerHTML = (scroll ? cols.reverse() : cols).join('');
  };

  Stats.prototype.renderTable = function () {
    var D = this.D;
    var c = this.col;
    var L = D.labels;
    var wrap = this.root.querySelector('.ppsgenClassicStatsTableWrap');
    if (!wrap) {
      return;
    }
    var rows = this.list.filter(function (p) {
      return p.has;
    }).reverse();
    var used = { subscribe_error: false };
    for (var a = 0; a < D.actions.length; a++) {
      used[D.actions[a]] = false;
    }
    for (var i = 0; i < D.days.length; i++) {
      for (var key in used) {
        if (D.days[i][c[key] + 1] > 0) {
          used[key] = true;
        }
      }
    }
    var head = ['date', 'show', 'unique'];
    for (var b = 0; b < D.actions.length; b++) {
      if (used[D.actions[b]]) {
        head.push(D.actions[b]);
      }
    }
    head.push('actions', 'close');
    if (used.subscribe_error) {
      head.push('subscribe_error');
    }
    head.push('conversion');
    var html = '<table class="ppsgenClassicStatsTable"><thead><tr>';
    for (var h = 0; h < head.length; h++) {
      html += '<th>' + esc(L[head[h]]) + '</th>';
    }
    html += '</tr></thead><tbody>';
    var limit = Math.min(rows.length, this.shown);
    for (var r = 0; r < limit; r++) {
      var p = rows[r];
      html += '<tr data-key="' + esc(p.key) + '">';
      for (var x = 0; x < head.length; x++) {
        var k = head[x];
        var value;
        if (k === 'date') {
          value = this.label(p.key, this.group, true);
        } else if (k === 'actions') {
          value = num(p.actions);
        } else if (k === 'conversion') {
          value = p.v[c.unique] > 0 ? ((100 * p.actions) / p.v[c.unique]).toFixed(2) + '%' : '—';
        } else {
          value = num(p.v[c[k]]);
        }
        html += '<td data-col="' + esc(k) + '">' + esc(value) + '</td>';
      }
      html += '</tr>';
    }
    html += '</tbody></table>';
    if (rows.length > limit) {
      html += '<a href="#" class="ppsgenStatsTrendBtn ppsgenClassicStatsMore">' + esc(D.i18n.more) + ' (' + num(rows.length - limit) + ')</a>';
    }
    wrap.innerHTML = html;
  };

  function init() {
    var D = window.ppsgenClassicStats;
    var root = document.getElementById('ppsgenClassicStats');
    if (!D || !root || root.getAttribute('data-ready')) {
      return;
    }
    root.setAttribute('data-ready', '1');
    var stats = new Stats(root, D);
    var group = 'day';
    try {
      group = window.localStorage.getItem(STORE) || 'day';
    } catch (e) {
      /* storage blocked */
    }
    stats.render(['day', 'week', 'month'].indexOf(group) >= 0 ? group : 'day');
    root.addEventListener('click', function (e) {
      var btn = e.target.closest ? e.target.closest('[data-ppsgen-classic-group]') : null;
      if (btn) {
        e.preventDefault();
        var g = btn.getAttribute('data-ppsgen-classic-group');
        try {
          window.localStorage.setItem(STORE, g);
        } catch (err) {
          /* storage blocked */
        }
        stats.render(g);
        return;
      }
      var more = e.target.closest ? e.target.closest('.ppsgenClassicStatsMore') : null;
      if (more) {
        e.preventDefault();
        stats.shown += 100;
        stats.renderTable();
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
