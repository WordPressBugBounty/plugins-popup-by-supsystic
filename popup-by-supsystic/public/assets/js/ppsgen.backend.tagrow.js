/**
 * CES 2.3.0 (B202): a list's tags in one row (Contacts › All contacts, Automations › Contacts). The page comes with
 * the first 3 chips and "+N" with the whole list in data-tags (functions.php ppsgen_tag_line_html); this only opens the
 * popover with all the tags when "+N" is clicked. Nothing is measured or laid out here: with thousands of contacts the per-row measuring took
 * seconds of the page load and of every window resize.
 * Markup: <span class="cesTagLine"><span class="cesTagChip" title="tag">tag</span>…<button class="cesTagMore" data-tags="[…]">+N</button></span>
 */
(function () {
  'use strict';
  var pop = null;

  function chipsOf(row) {
    return Array.prototype.filter.call(row.children, function (el) {
      return el.classList.contains('cesTagChip');
    });
  }

  function closePop() {
    if (pop) {
      pop.remove();
      pop = null;
    }
    Array.prototype.forEach.call(document.querySelectorAll('.cesTagMore[aria-expanded="true"]'), function (b) {
      b.setAttribute('aria-expanded', 'false');
    });
  }

  function openPop(btn) {
    closePop();
    var row = btn.closest('.cesTagLine');
    pop = document.createElement('div');
    pop.className = 'cesTagLinePop';
    pop.setAttribute('role', 'dialog');
    // the whole list comes with "+N" (data-tags); the chips of the row as a fallback
    var names = [];
    try {
      names = JSON.parse(btn.getAttribute('data-tags') || '[]');
    } catch (e) {
      names = [];
    }
    if (!Array.isArray(names) || !names.length) {
      names = chipsOf(row).map(function (c) {
        return c.getAttribute('title') || c.textContent.trim();
      });
    }
    names.forEach(function (name) {
      var x = document.createElement('span');
      x.className = 'cesTagChip';
      x.textContent = String(name);
      pop.appendChild(x);
    });
    document.body.appendChild(pop);
    var r = btn.getBoundingClientRect();
    var w = pop.offsetWidth;
    var h = pop.offsetHeight;
    var x = Math.max(8, Math.min(window.innerWidth - w - 8, r.left - 8));
    var below = r.bottom + 6 + h <= window.innerHeight - 8 || r.top - 6 - h < 8;
    pop.style.left = x + window.scrollX + 'px';
    pop.style.top = (below ? r.bottom + 6 : r.top - 6 - h) + window.scrollY + 'px';
    btn.setAttribute('aria-expanded', 'true');
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('.cesTagMore') : null;
    if (btn) {
      e.preventDefault();
      e.stopPropagation();
      if (btn.getAttribute('aria-expanded') === 'true') {
        closePop();
      } else {
        openPop(btn);
      }
      return;
    }
    if (!(e.target.closest && e.target.closest('.cesTagLinePop'))) {
      closePop();
    }
  }, true);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closePop();
    }
  });
  window.addEventListener('scroll', closePop, true);
  window.addEventListener('resize', closePop);

})();
