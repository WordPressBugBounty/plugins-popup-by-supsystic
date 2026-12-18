/*
 * CES 2.3.0 lists (popups, forms, newsletters, automations, contacts): search, segments, sort, list / grid, the bulk
 * bar and the Live switch. Works on the rows the page already has; the row actions keep their own scripts.
 */
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenListsL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);

  function init($list) {
    const $table = $list.find('.cesListTable');
    if (!$table.length) return;
    const $rows = () => $table.find('tbody > tr.cesRow');
    const key = 'cesListView:' + ($table.data('mod') || 'list');
    let seg = 'all';

    function apply() {
      const q = String($list.find('.cesListSearchInput').val() || '').trim().toLowerCase();
      let shown = 0;
      $rows().each(function () {
        const r = this;
        const okSeg = seg === 'all' || (seg === 'live' && r.dataset.live === '1') || (seg === 'off' && r.dataset.live !== '1') || (seg === 'classic' && r.dataset.classic === '1') || r.dataset.seg === seg;
        const okQ = !q || (r.dataset.name || '').indexOf(q) !== -1 || r.textContent.toLowerCase().indexOf(q) !== -1;
        r.hidden = !(okSeg && okQ);
        if (!r.hidden) shown++;
      });
      $list.find('.cesListNone').prop('hidden', shown > 0);
    }

    function sort(by) {
      const rows = $rows().get();
      const num = (r, k) => parseFloat(r.dataset[k] || '0') || 0;
      // B232: automations that are off always go last (Running first, then Off, each in the chosen order)
      const offLast = $table.attr('data-off-last') === '1';
      rows.sort((a, b) => {
        if (offLast && (a.dataset.live === '1') !== (b.dataset.live === '1')) return a.dataset.live === '1' ? -1 : 1;
        if (by === 'name') return (a.dataset.name || '').localeCompare(b.dataset.name || '');
        if (by === 'views') return num(b, 'views') - num(a, 'views');
        if (by === 'rate') return num(b, 'rate') - num(a, 'rate');
        if (by === 'created') return num(b, 'created') - num(a, 'created');
        if (by === 'people') return num(b, 'people') - num(a, 'people');
        return num(b, 'edited') - num(a, 'edited');
      });
      const $body = $table.find('tbody');
      rows.forEach((r) => $body.append(r));
    }

    function view(v) {
      v = v === 'grid' ? 'grid' : 'list';
      $table.attr('data-view', v);
      $list.find('.cesView').each(function () {
        this.classList.toggle('cesOn', this.getAttribute('data-view') === v);
      });
      try {
        localStorage.setItem(key, v);
      } catch (e) {}
    }

    function bulk() {
      const n = $table.find('.ppsgenTableListSelectCheckbox:checked').length;
      $list.find('.cesBulk').prop('hidden', n === 0);
      $list.find('.cesBulkCount').text(n ? t('selected', '%d selected').replace('%d', n) : '');
    }

    $list.on('input', '.cesListSearchInput', apply);
    $list.on('click', '.cesSegment', function () {
      seg = this.getAttribute('data-seg');
      $list.find('.cesSegment').each(function () {
        this.classList.toggle('cesOn', this.getAttribute('data-seg') === seg);
      });
      apply();
    });
    $list.on('change', '.cesListSort', function () {
      sort(this.value);
      // B232: remembered for this user and this list
      const which = this.getAttribute('data-list');
      if (which && window.ajaxurl) {
        $.post(window.ajaxurl, { action: 'ppsgen_save_list_sort', list: which, sort: this.value, nonce_code: window.ppsgenAjax ? window.ppsgenAjax.nonce : '' });
      }
    });
    $list.on('click', '.cesView', function () {
      view(this.getAttribute('data-view'));
    });
    $table.on('change', '.ppsgenTableListSelectCheckbox, .ppsgenTableListSelectAllCheckbox', () => setTimeout(bulk, 0));

    // Live switch: saves at once, the row and the counters follow
    $table.on('change', '.cesLiveInput', function () {
      const input = this;
      const on = input.checked;
      const $row = $(input).closest('tr');
      const $text = $row.find('.cesLiveText');
      input.disabled = true;
      $.post(window.ajaxurl, {
        action: $table.data('toggle'),
        mod: $table.data('mod'),
        plugin: 'ppsgen',
        obj: input.getAttribute('data-obj'),
        active: on ? 1 : 0,
        nonce_code: window.ppsgenAjax ? window.ppsgenAjax.nonce : '',
      })
        .done((res) => {
          if (!res || !res.success) {
            input.checked = !on;
            // why it could not be switched (e.g. Free runs one automation at a time)
            if (res && res.data && res.data.message && window.jQuery.fn.ppsgenShowPopupNotice) {
              $().ppsgenShowPopupNotice({ status: 'error', operation: 'edit', msg: res.data.message, fadeOutTime: 8000 });
            }
            return;
          }
          $row.attr('data-live', on ? '1' : '0').toggleClass('cesRowOff', !on);
          if ($table.attr('data-off-last') === '1') sort($list.find('.cesListSort').val() || 'edited');
          $text.text(on ? $text.data('on') : $text.data('off'));
          if (res.data && res.data.message && window.jQuery.fn.ppsgenShowPopupNotice) {
            $().ppsgenShowPopupNotice({ status: 'success', operation: 'edit', msg: res.data.message });
          }
        })
        .fail(() => {
          input.checked = !on;
        })
        .always(() => {
          input.disabled = false;
        });
    });

    let saved = 'list';
    try {
      saved = localStorage.getItem(key) || 'list';
    } catch (e) {}
    view(saved);
    sort($list.find('.cesListSort').val() || 'edited');
    apply();
  }

  // Live thumbnails: the popup itself in a small iframe (an admin-only page that prints it alone), loaded when its row
  // comes into view, three at a time, scaled so the popup's card fills the picture
  const queue = [];
  let running = 0;
  function fit(box, frame) {
    try {
      const doc = frame.contentDocument;
      const box2 = doc && doc.querySelector('.ppsgenThumbBox');
      if (!box2) return false;
      // the popup card, or the biggest visible block the page printed (a form's own wrapper)
      // an email template (B230): its whole width, from the top, like the first screen of the email
      const email = box2.querySelector('.ppsgenThumbEmail');
      if (email) {
        const er = email.getBoundingClientRect();
        if (!er.width || !er.height) return false;
        const s = Math.min(box.clientWidth / er.width, 1);
        frame.style.transform = `translate(${(box.clientWidth - er.width * s) / 2 - er.left * s}px, ${-er.top * s}px) scale(${s})`;
        return true;
      }
      let card = box2.querySelector('.ppsgenPopup') || box2.querySelector('.ppsgenFormWrapper');
      if (!card || !card.getBoundingClientRect().width) {
        let best = null;
        let area = 0;
        box2.querySelectorAll('form, div, section').forEach((el) => {
          const rr = el.getBoundingClientRect();
          const a = rr.width * rr.height;
          if (rr.width > 40 && rr.height > 30 && a > area && rr.width <= box2.clientWidth) {
            area = a;
            best = el;
          }
        });
        card = best;
      }
      if (!card) return false;
      const r = card.getBoundingClientRect();
      if (!r.width || !r.height) return false;
      // a render with nothing to see (no text, no fields, outside the page) is not a picture: keep the stand-in
      const view = doc.documentElement;
      if (r.right <= 0 || r.bottom <= 0 || r.left >= view.clientWidth || r.top >= view.scrollHeight) return false;
      if (!(card.innerText || '').trim() && !card.querySelector('input:not([type="hidden"]), button, img, select, textarea, svg, video, iframe')) return false;
      const bw = box.clientWidth;
      const bh = box.clientHeight;
      const pad = 8;
      const s = Math.min((bw - pad * 2) / r.width, (bh - pad * 2) / r.height, 1);
      const x = (bw - r.width * s) / 2 - r.left * s;
      const y = (bh - r.height * s) / 2 - r.top * s;
      frame.style.transform = `translate(${x}px, ${y}px) scale(${s})`;
      return true;
    } catch (e) {
      return false;
    }
  }
  function next() {
    while (running < 3 && queue.length) {
      const box = queue.shift();
      running++;
      const frame = document.createElement('iframe');
      frame.setAttribute('tabindex', '-1');
      frame.setAttribute('aria-hidden', 'true');
      frame.setAttribute('scrolling', 'no');
      let done = false;
      const finish = () => {
        if (done) return;
        done = true;
        running--;
        next();
      };
      frame.addEventListener('load', () => {
        // the popup's own scripts show it: give them a moment, then fit and show the picture. Fonts, styles and
        // scripts may still move it later (a form narrowing to its own width): fit again whenever the page changes
        const refit = () => box.classList.toggle('cesReady', fit(box, frame));
        setTimeout(() => {
          refit();
          finish();
          try {
            const win = frame.contentWindow;
            const doc = frame.contentDocument;
            if (win && win.ResizeObserver && doc) {
              let t = null;
              const ro = new win.ResizeObserver(() => {
                clearTimeout(t);
                t = setTimeout(refit, 120);
              });
              ro.observe(doc.body);
              doc.querySelectorAll('.ppsgenPopup, .ppsgenFormWrapper').forEach((el) => ro.observe(el));
            }
            if (doc && doc.fonts && doc.fonts.ready) doc.fonts.ready.then(refit);
          } catch (e) {}
          setTimeout(refit, 2500);
        }, 900);
      });
      setTimeout(finish, 15000);
      frame.src = box.getAttribute('data-src');
      box.appendChild(frame);
    }
  }
  function lazyThumbs() {
    const boxes = [...document.querySelectorAll('.cesThumbLive[data-src]')];
    if (!boxes.length) return;
    const take = (box) => {
      if (box.dataset.cesQueued) return;
      box.dataset.cesQueued = '1';
      queue.push(box);
      next();
    };
    if (!('IntersectionObserver' in window)) {
      boxes.forEach(take);
      return;
    }
    const io = new IntersectionObserver((entries) => {
      entries.forEach((en) => {
        if (en.isIntersecting) {
          io.unobserve(en.target);
          take(en.target);
        }
      });
    }, { rootMargin: '200px' });
    boxes.forEach((b) => io.observe(b));
    // grid / list switch and window size change the picture size: fit again
    $(window).on('resize', () => {
      document.querySelectorAll('.cesThumbLive.cesReady iframe').forEach((f) => fit(f.parentElement, f));
    });
    $(document).on('click', '.cesView', () => setTimeout(() => {
      document.querySelectorAll('.cesThumbLive.cesReady iframe').forEach((f) => fit(f.parentElement, f));
    }, 50));
  }

  // the list pager (core/Component.php getAdminPager): a new "Show per page" applies at once, as the list's own Apply
  // button would (the select's old onchange="this.form.submit()" never reached the page: wp_kses removes it)
  $(document).on('change', 'select.cesPagerSel', function () {
    const form = this.form;
    if (!form) return;
    const apply = form.querySelector('.ppsgenTableListSearch');
    if (apply) apply.click();
    else form.submit();
  });

  $(function () {
    $('.cesList').each(function () {
      init($(this));
    });
    lazyThumbs();
  });
})(window.jQuery);
