/* Popups › Move from Classic Popup (modules/popup/submodules/classic_import). The look is the Contact Form move's (ppsgen-cfi-*). */
(function ($) {
  'use strict';
  $(function () {
    var $root = $('[data-ppsgen-cpi]');
    if (!$root.length || !window.ppsgenClassicImport) {
      return;
    }
    var cfg = window.ppsgenClassicImport;
    var t = cfg.i18n || {};
    var data = window.ppsgenClassicImportData || { scan: { popups: [] } };
    var $list = $root.find('[data-ppsgen-cpi-list]');
    var $status = $root.find('[data-ppsgen-cpi-status]');
    var $results = $root.find('[data-ppsgen-cpi-results]');
    var $all = $root.find('[data-ppsgen-cpi-move="all"]');
    var $sel = $root.find('[data-ppsgen-cpi-move="selected"]');

    function esc(s) {
      return String(s === undefined || s === null ? '' : s).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
      });
    }
    // sprintf-like: %s / %d in order, %1$s / %2$d by position, %% is a percent sign (as the Contact Form move)
    function fmt(s) {
      var args = Array.prototype.slice.call(arguments, 1);
      var i = 0;
      return String(s || '').replace(/%%|%(\d+\$)?[sd]/g, function (m, pos) {
        if (m === '%%') {
          return '%';
        }
        var idx = pos ? parseInt(pos, 10) - 1 : i++;
        return args[idx] !== undefined ? args[idx] : '';
      });
    }
    function post(action, extra) {
      return $.post(cfg.ajaxUrl, $.extend({ action: action, mod: 'popup/classic_import', plugin: 'ppsgen', nonce_code: cfg.nonce }, extra || {}));
    }

    function picked() {
      return $list
        .find('[data-ppsgen-cpi-pick]:checked')
        .map(function () {
          return parseInt(this.value, 10);
        })
        .get();
    }

    function updateButtons() {
      var notMoved = (data.scan.popups || []).filter(function (p) {
        return !p.cesId;
      }).length;
      $all.find('[data-ppsgen-cpi-label]').text(notMoved ? fmt(t.moveAllN, notMoved) : t.moveAll);
      var n = picked().length;
      $sel.find('[data-ppsgen-cpi-label]').text(fmt(t.moveSelected, n));
      $sel.prop('disabled', !n);
      $all.prop('disabled', !(data.scan.popups || []).length);
    }

    function onSiteLabel(p) {
      if (p.cesId && p.cesActive) {
        return t.ces;
      }
      if (p.active) {
        return t.classic;
      }
      return t.none;
    }

    function renderList() {
      var popups = data.scan.popups || [];
      if (!data.scan.source && !popups.length) {
        $list.html('<p class="ppsgen-cfi-empty">' + esc(t.noSource) + '</p>');
        updateButtons();
        return;
      }
      if (!popups.length) {
        $list.html('<p class="ppsgen-cfi-empty">' + esc(t.empty) + '</p>');
        updateButtons();
        return;
      }
      var html = popups
        .map(function (p) {
          var meta = [esc(p.type), esc(fmt(t.views, p.views)), esc(p.subscribers === 1 ? t.oneSubscriber : p.subscribers ? fmt(t.subscribers, p.subscribers) : t.noSubscribers)];
          var side = '';
          if (p.cesId) {
            side += '<span class="ppsgen-cfi-badge is-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>' + esc(t.moved) + '</span>';
            side += '<a class="ppsgen-cfi-btn ppsgen-cfi-btn-sm" href="' + esc(p.cesEditUrl) + '">' + esc(t.openInCes) + '</a>';
            side +=
              '<button type="button" class="ppsgen-cfi-btn ppsgen-cfi-btn-sm' +
              (p.cesActive ? '' : ' ppsgen-cfi-btn-accent') +
              '" data-ppsgen-cpi-use="' +
              (p.cesActive ? '0' : '1') +
              '" data-id="' +
              p.id +
              '">' +
              esc(p.cesActive ? t.useClassic : t.useCes) +
              '</button>';
          } else {
            side += '<span class="ppsgen-cfi-badge is-ready">' + esc(t.ready) + '</span>';
          }
          if (!p.active && !(p.cesId && p.cesActive)) {
            side += '<span class="ppsgen-cfi-badge">' + esc(t.inactive) + '</span>';
          }
          meta.push('<span class="ppsgen-cpi-onsite">' + esc(fmt(t.onSite, onSiteLabel(p))) + '</span>');
          if (p.links && p.links.length) {
            var n = p.links.reduce(function (a, l) {
              return a + (l.count || 0);
            }, 0);
            meta.push(
              '<span class="ppsgen-cpi-links">' +
                esc(fmt(t.linksSwitched, n)) +
                ' ' +
                p.links
                  .map(function (l) {
                    return l.url ? '<a href="' + esc(l.url) + '" target="_blank" rel="noopener">' + esc(l.title) + '</a>' : esc(l.title);
                  })
                  .join(', ') +
                '</span>'
            );
          }
          return (
            '<div class="ppsgen-cfi-row' +
            (p.cesId ? ' is-moved' : '') +
            '" role="listitem">' +
            '<label class="ppsgen-cfi-check"><input type="checkbox" data-ppsgen-cpi-pick value="' +
            p.id +
            '"' +
            (p.cesId ? '' : ' checked') +
            ' aria-label="' +
            esc(p.name) +
            '"></label>' +
            '<div class="ppsgen-cfi-row-main"><div class="ppsgen-cfi-row-title">' +
            esc(p.name) +
            ' <span class="ppsgen-cfi-row-id">#' +
            p.id +
            '</span></div><div class="ppsgen-cfi-row-meta">' +
            meta
              .map(function (m) {
                return '<span>' + m + '</span>';
              })
              .join('') +
            '</div></div><div class="ppsgen-cfi-row-side">' +
            side +
            '</div></div>'
          );
        })
        .join('');
      $list.html(html);
      $root.find('[data-ppsgen-cpi-count="moved"]').text(
        popups.filter(function (p) {
          return p.cesId;
        }).length
      );
      updateButtons();
    }

    function renderReport(report) {
      if (!report) {
        return '';
      }
      var li = function (m) {
        return '<li>' + esc(m) + '</li>';
      };
      var skipped = (report.skipped || []).map(li).join('');
      return (
        '<div class="ppsgen-cfi-cols"><div class="ppsgen-cfi-col"><h4><span class="dashicons dashicons-yes" aria-hidden="true"></span>' +
        esc(t.movedList) +
        '</h4><ul>' +
        (report.moved || []).map(li).join('') +
        '</ul></div><div class="ppsgen-cfi-col is-skipped"><h4><span class="dashicons dashicons-info-outline" aria-hidden="true"></span>' +
        esc(t.skippedList) +
        '</h4>' +
        (skipped ? '<ul>' + skipped + '</ul>' : '<p>' + esc(t.skippedNone) + '</p>') +
        '</div>' +
        // Classic PRO settings that CES has only in PRO: moved and kept in the popup, they work once CES PRO is on
        ((report.pro || []).length
          ? '<div class="ppsgen-cfi-col is-pro"><h4><span class="dashicons dashicons-star-filled" aria-hidden="true"></span>' +
            esc(t.proList) +
            '</h4><ul>' +
            report.pro.map(li).join('') +
            '</ul><p>' +
            esc(t.proNote) +
            '</p></div>'
          : '') +
        '</div>'
      );
    }

    function renderResults(res) {
      var totals = res.totals || {};
      var html = (res.results || [])
        .map(function (r) {
          if (r.status === 'failed') {
            return '<div class="ppsgen-cfi-result"><div class="ppsgen-cfi-result-head"><h3>' + esc(r.name) + '</h3><span class="ppsgen-cfi-badge is-warn">' + esc(t.error) + '</span></div></div>';
          }
          var contacts = '';
          if (r.contacts && (r.contacts.created || r.contacts.linked)) {
            contacts = '<p class="ppsgen-cfi-note">' + esc(fmt(t.contacts, r.contacts.created, r.contacts.linked)) + '</p>';
          }
          if (r.contacts && r.contacts.limit) {
            contacts += '<p class="ppsgen-cfi-note">' + esc(fmt(t.limit, 500)) + '</p>';
          }
          return (
            '<div class="ppsgen-cfi-result"><div class="ppsgen-cfi-result-head"><h3>' +
            esc(r.name) +
            '</h3>' +
            (r.status === 'already' ? '<span class="ppsgen-cfi-badge">' + esc(t.alreadyMoved) + '</span>' : '<span class="ppsgen-cfi-badge is-ok">' + esc(t.moved) + '</span>') +
            (r.cesEditUrl ? '<span class="ppsgen-cfi-result-actions"><a class="ppsgen-cfi-btn ppsgen-cfi-btn-sm ppsgen-cfi-btn-accent" href="' + esc(r.cesEditUrl) + '">' + esc(t.openInCes) + '</a></span>' : '') +
            '</div>' +
            (r.status === 'moved' ? renderReport({ moved: r.moved, skipped: r.skipped, pro: r.pro }) : '') +
            contacts +
            '</div>'
          );
        })
        .join('');
      $results.find('[data-ppsgen-cpi-results-title]').text(fmt(t.resultTitle, totals.moved || 0, totals.already || 0));
      $results.find('[data-ppsgen-cpi-results-lead]').text(t.resultLead);
      var coupon = '';
      if (res.coupon && res.coupon.code) {
        coupon =
          '<div class="ppsgen-cfi-coupon"><span class="ppsgen-cfi-coupon-icon dashicons dashicons-tickets-alt" aria-hidden="true"></span>' +
          '<div class="ppsgen-cfi-coupon-text"><b>' +
          esc(fmt(t.couponTitle, res.coupon.code, res.coupon.discount)) +
          '</b><span>' +
          esc(t.couponText) +
          '</span></div><div class="ppsgen-cfi-coupon-actions"><code class="ppsgen-cfi-coupon-code">' +
          esc(res.coupon.code) +
          '</code><button type="button" class="ppsgen-cfi-btn ppsgen-cfi-btn-sm" data-ppsgen-cpi-copy="' +
          esc(res.coupon.code) +
          '">' +
          esc(t.copy) +
          '</button><a class="ppsgen-cfi-btn ppsgen-cfi-btn-sm ppsgen-cfi-btn-accent" href="' +
          esc(res.coupon.url) +
          '" target="_blank" rel="noopener">' +
          esc(t.couponBtn) +
          '</a></div></div>';
      }
      $results.find('[data-ppsgen-cpi-results-list]').html(coupon + html);
      $results.prop('hidden', false);
    }

    $root.on('click', '[data-ppsgen-cpi-copy]', function () {
      var $b = $(this);
      var code = $b.attr('data-ppsgen-cpi-copy');
      var done = function () {
        $b.text(t.copied);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(code).then(done, done);
      } else {
        done();
      }
    });

    function run(ids) {
      var again = $root.find('[data-ppsgen-cpi-opt="again"]').is(':checked');
      if (again && !window.confirm(t.againConfirm)) {
        return;
      }
      $all.add($sel).prop('disabled', true);
      $all.addClass('is-busy');
      $status.text(t.moving);
      post('classicImportRun', {
        ids: ids,
        subscribers: $root.find('[data-ppsgen-cpi-opt="subscribers"]').is(':checked') ? 1 : 0,
        again: again ? 1 : 0,
      })
        .done(function (res) {
          if (!res || !res.success) {
            $status.text((res && res.data && res.data.message) || t.error);
            return;
          }
          $status.text('');
          data.scan = res.data.scan;
          renderList();
          renderResults(res.data);
          $results[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
        })
        .fail(function () {
          $status.text(t.error);
        })
        .always(function () {
          $all.removeClass('is-busy');
          updateButtons();
        });
    }

    $all.on('click', function () {
      run([]);
    });
    $sel.on('click', function () {
      var ids = picked();
      if (ids.length) {
        run(ids);
      }
    });
    $root.on('change', '[data-ppsgen-cpi-pick]', updateButtons);
    $root.on('change', '[data-ppsgen-cpi-selectall]', function () {
      $list.find('[data-ppsgen-cpi-pick]').prop('checked', this.checked);
      updateButtons();
    });
    $root.on('click', '[data-ppsgen-cpi-use]', function () {
      var $b = $(this);
      var use = $b.attr('data-ppsgen-cpi-use') === '1';
      if (!window.confirm(use ? t.useCesConfirm : t.useClassicConfirm)) {
        return;
      }
      $b.prop('disabled', true);
      post('classicImportUseCes', { ids: [parseInt($b.attr('data-id'), 10)], use: use ? 1 : 0 })
        .done(function (res) {
          if (res && res.success) {
            data.scan = res.data.scan;
            renderList();
            var l = res.data.links || {};
            $status.text(use ? fmt(t.switchedOn, l.links || 0, (l.places || []).length) : fmt(t.switchedBack, l.places || 0));
          } else {
            $status.text((res && res.data && res.data.message) || t.error);
          }
        })
        .fail(function () {
          $status.text(t.error);
        })
        .always(function () {
          $b.prop('disabled', false);
        });
    });

    renderList();
  });
})(jQuery);
