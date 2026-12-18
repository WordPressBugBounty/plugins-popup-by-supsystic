/**
 * CES 2.3.0 (B204): the contact card's tags as chips with ×, and a field that finds tags as you type
 * (searchContactTagsLookup) or makes a new one (createContactTagLookup). Every chip carries a hidden input with the
 * tag id under the same field name as before, so saving the contact works as it did.
 */
jQuery(function ($) {
  'use strict';
  var nonce = typeof ppsgenAjax !== 'undefined' ? ppsgenAjax.nonce : '';
  var esc = function (s) {
    return $('<div>').text(s == null ? '' : String(s)).html();
  };

  $('.cesTagEditor').each(function () {
    var $ed = $(this);
    var name = $ed.attr('data-name');
    var $box = $ed.find('.cesTagEdBox');
    var $in = $ed.find('.cesTagEdInput');
    var $drop = $ed.find('.cesTagEdDrop');
    var msg = function (k, f) {
      return $ed.attr('data-msg-' + k) || f;
    };
    var xhr = null;
    var timer = 0;
    var items = [];
    var active = -1;

    var chosen = function () {
      return $box.children('.cesTagChip').map(function () {
        return String($(this).attr('data-id'));
      }).get();
    };
    var addChip = function (id, label) {
      id = String(id);
      if (chosen().indexOf(id) !== -1) {
        return;
      }
      var $chip = $('<span class="cesTagChip"></span>').attr('data-id', id);
      $chip.append($('<span></span>').text(label));
      $chip.append($('<button type="button" class="cesTagX">×</button>').attr('aria-label', msg('remove', 'Remove') + ' ' + label));
      $chip.append($('<input type="hidden">').attr('name', name).val(id));
      $in.before($chip);
      $in.closest('form').trigger('change');
    };
    var close = function () {
      $drop.prop('hidden', true).empty();
      $in.attr('aria-expanded', 'false');
      items = [];
      active = -1;
    };
    var mark = function () {
      $drop.children('.cesTagEdOpt').each(function (i) {
        $(this).toggleClass('cesOn', i === active).attr('aria-selected', i === active ? 'true' : 'false');
      });
    };
    var render = function (found, q) {
      var have = chosen();
      items = found.filter(function (it) {
        return have.indexOf(String(it.id)) === -1;
      });
      var exact = found.some(function (it) {
        return String(it.label).toLowerCase() === q.toLowerCase();
      });
      if (!exact && q) {
        items.push({ id: 0, label: q, create: true });
      }
      if (!items.length) {
        $drop.html('<span class="cesTagEdNote">' + esc(msg('none', 'No matching tags.')) + '</span>').prop('hidden', false);
        return;
      }
      $drop.html(items.map(function (it, i) {
        var text = it.create ? msg('create', 'Create tag “%s”').replace('%s', it.label) : it.label;
        return '<button type="button" class="cesTagEdOpt' + (it.create ? ' cesTagEdNew' : '') + '" role="option" data-i="' + i + '">' + esc(text) + '</button>';
      }).join('')).prop('hidden', false);
      $in.attr('aria-expanded', 'true');
      active = 0;
      mark();
    };
    var search = function () {
      var q = $.trim($in.val() || '');
      if (xhr && xhr.abort) {
        xhr.abort();
      }
      if (!q) {
        close();
        return;
      }
      $drop.html('<span class="cesTagEdNote">' + esc(msg('searching', 'Searching tags...')) + '</span>').prop('hidden', false);
      xhr = $.post(ajaxurl, { action: 'searchContactTagsLookup', mod: 'contact', plugin: 'ppsgen', query: q, nonce_code: nonce })
        .done(function (r) {
          if (!r || !r.success) {
            $drop.html('<span class="cesTagEdNote">' + esc(msg('error', 'Unable to search tags right now.')) + '</span>');
            return;
          }
          render((r.data && r.data.items) || [], q);
        })
        .fail(function (j, s) {
          if (s !== 'abort') {
            $drop.html('<span class="cesTagEdNote">' + esc(msg('error', 'Unable to search tags right now.')) + '</span>');
          }
        });
    };
    var pick = function (i) {
      var it = items[i];
      if (!it) {
        return;
      }
      if (!it.create) {
        addChip(it.id, it.label);
        $in.val('');
        close();
        $in.trigger('focus');
        return;
      }
      $.post(ajaxurl, { action: 'createContactTagLookup', mod: 'contact', plugin: 'ppsgen', name: it.label, nonce_code: nonce }).done(function (r) {
        if (r && r.success && r.data && r.data.id) {
          addChip(r.data.id, r.data.label);
          $in.val('');
          close();
          $in.trigger('focus');
        } else {
          $drop.html('<span class="cesTagEdNote">' + esc((r && r.data && r.data.message) || msg('error', 'Unable to search tags right now.')) + '</span>');
        }
      });
    };

    $in.on('input', function () {
      clearTimeout(timer);
      timer = setTimeout(search, 220);
    });
    $in.on('keydown', function (e) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        if (!items.length) {
          return;
        }
        e.preventDefault();
        active = (active + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length;
        mark();
      } else if (e.key === 'Enter') {
        // never submits the contact form from here
        e.preventDefault();
        if (items.length) {
          pick(active < 0 ? 0 : active);
        }
      } else if (e.key === 'Escape') {
        close();
      } else if (e.key === 'Backspace' && !$in.val()) {
        $box.children('.cesTagChip').last().remove();
        $in.closest('form').trigger('change');
      }
    });
    $drop.on('mousedown', '.cesTagEdOpt', function (e) {
      e.preventDefault();
      pick(parseInt($(this).attr('data-i'), 10));
    });
    $box.on('click', '.cesTagX', function () {
      $(this).closest('.cesTagChip').remove();
      $in.closest('form').trigger('change');
      $in.trigger('focus');
    });
    $box.on('click', function (e) {
      if (e.target === this) {
        $in.trigger('focus');
      }
    });
    $(document).on('mousedown', function (e) {
      if (!$(e.target).closest($ed).length) {
        close();
      }
    });
  });
});
