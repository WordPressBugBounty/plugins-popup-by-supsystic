/**
 * Target picker (ComponentPpsgen::targetPicker): a searchable multi-select of pages, posts, products, categories,
 * tags and special pages. Chosen items are chips with a hidden input each (name="...[]"); the list comes from
 * admin AJAX (plugin=ppsgen, mod=popup, action=searchTargets), grouped, at most ~30 a group.
 *
 * Keyboard: ↓ ↑ move, Enter picks / unpicks, Esc closes, Backspace in the empty search removes the last chip,
 * Backspace / Delete on a chip's × removes that chip.
 */
(function ($) {
  'use strict';

  var L10n = window.ppsgenTargetPickerL10n || {};
  var cache = {};

  function t(key, fallback) {
    return (L10n.i18n && L10n.i18n[key]) || fallback;
  }

  function Picker(el) {
    this.$el = $(el);
    this.id = this.$el.attr('id') || 'ppsgenTargetPicker' + Math.random().toString(36).slice(2);
    this.name = this.$el.attr('data-name');
    this.scope = ['products', 'shop'].indexOf(this.$el.attr('data-scope')) !== -1 ? this.$el.attr('data-scope') : 'all';
    this.$chips = this.$el.find('.ppsgenTargetPickerChips');
    this.$input = this.$el.find('.ppsgenTargetPickerSearch');
    this.$drop = this.$el.find('.ppsgenTargetPickerDrop');
    this.items = [];
    this.active = -1;
    this.key = null;
    this.timer = null;
    this.request = null;
    this.bind();
    this.paintEmpty();
  }

  Picker.prototype.values = function () {
    return this.$chips
      .children('.ppsgenTargetPickerChip')
      .map(function () {
        return $(this).attr('data-value');
      })
      .get();
  };

  Picker.prototype.has = function (value) {
    return this.values().indexOf(value) !== -1;
  };

  Picker.prototype.bind = function () {
    var self = this;
    this.$input.on('focus', function () {
      self.open();
    });
    this.$input.on('click', function () {
      if (!self.isOpen()) {
        self.open();
      }
    });
    this.$input.on('input', function () {
      clearTimeout(self.timer);
      self.open(true);
      self.timer = setTimeout(function () {
        self.query(self.$input.val());
      }, 250);
    });
    this.$input.on('keydown', function (e) {
      self.onKey(e);
    });
    this.$chips.on('click', '.ppsgenTargetPickerChipRemove', function (e) {
      e.preventDefault();
      self.removeChip($(this).closest('.ppsgenTargetPickerChip'), true);
    });
    this.$chips.on('keydown', '.ppsgenTargetPickerChipRemove', function (e) {
      if (e.key === 'Backspace' || e.key === 'Delete') {
        e.preventDefault();
        self.removeChip($(this).closest('.ppsgenTargetPickerChip'), true);
      } else if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
        e.preventDefault();
        var $chip = $(this).closest('.ppsgenTargetPickerChip');
        var $next = e.key === 'ArrowLeft' ? $chip.prev('.ppsgenTargetPickerChip') : $chip.next('.ppsgenTargetPickerChip');
        if ($next.length) {
          $next.find('.ppsgenTargetPickerChipRemove').trigger('focus');
        } else if (e.key === 'ArrowRight') {
          self.$input.trigger('focus');
        }
      }
    });
    // Keep the focus in the search while the list is clicked
    this.$drop.on('mousedown', function (e) {
      e.preventDefault();
    });
    this.$drop.on('click', '.ppsgenTargetPickerOption', function () {
      var item = self.items[parseInt($(this).attr('data-index'), 10)];
      if (item) {
        self.setActive(item.index);
        self.toggle(item);
      }
    });
    this.$drop.on('mousemove', '.ppsgenTargetPickerOption', function () {
      var index = parseInt($(this).attr('data-index'), 10);
      if (index !== self.active) {
        self.setActive(index, true);
      }
    });
    $(document).on('mousedown', function (e) {
      if (self.isOpen() && !$.contains(self.$el[0], e.target)) {
        self.close();
      }
    });
    this.$input.on('blur', function () {
      // Tabbing away closes the list (clicks on the list keep the focus, see mousedown above)
      setTimeout(function () {
        if (!self.$el[0].contains(document.activeElement)) {
          self.close();
        }
      }, 0);
    });
  };

  Picker.prototype.isOpen = function () {
    return !this.$drop.prop('hidden');
  };

  Picker.prototype.open = function (skipQuery) {
    if (!this.isOpen()) {
      this.$drop.prop('hidden', false);
      this.$el.addClass('ppsgenTargetPickerOpen');
      this.$input.attr('aria-expanded', 'true');
    }
    if (!skipQuery) {
      this.query(this.$input.val());
    }
    this.refreshSelected();
  };

  Picker.prototype.close = function () {
    clearTimeout(this.timer);
    this.$drop.prop('hidden', true);
    this.$el.removeClass('ppsgenTargetPickerOpen');
    this.$input.attr('aria-expanded', 'false').removeAttr('aria-activedescendant');
  };

  Picker.prototype.onKey = function (e) {
    switch (e.key) {
      case 'ArrowDown':
      case 'ArrowUp':
        e.preventDefault();
        if (!this.isOpen()) {
          this.open();
          return;
        }
        if (this.items.length) {
          var step = e.key === 'ArrowDown' ? 1 : -1;
          this.setActive((this.active + step + this.items.length) % this.items.length, true);
        }
        break;
      case 'Enter':
        // Never submits the editor form
        e.preventDefault();
        if (this.isOpen() && this.items[this.active]) {
          this.toggle(this.items[this.active]);
        } else {
          this.open();
        }
        break;
      case 'Escape':
        if (this.isOpen()) {
          e.preventDefault();
          e.stopPropagation();
          this.close();
        }
        break;
      case 'Backspace':
        if (this.$input.val() === '') {
          var $last = this.$chips.children('.ppsgenTargetPickerChip').last();
          if ($last.length) {
            e.preventDefault();
            this.removeChip($last, false);
          }
        }
        break;
      case 'ArrowLeft':
        if (this.$input[0].selectionStart === 0 && this.$input[0].selectionEnd === 0) {
          var $chip = this.$chips.children('.ppsgenTargetPickerChip').last();
          if ($chip.length) {
            e.preventDefault();
            $chip.find('.ppsgenTargetPickerChipRemove').trigger('focus');
          }
        }
        break;
      case 'Tab':
        this.close();
        break;
    }
  };

  Picker.prototype.status = function (text, isError) {
    this.items = [];
    this.active = -1;
    this.$input.removeAttr('aria-activedescendant');
    this.$drop.empty().append(
      $('<div class="ppsgenTargetPickerStatus" role="status"></div>')
        .toggleClass('ppsgenTargetPickerStatusError', !!isError)
        .text(text)
    );
  };

  Picker.prototype.query = function (term) {
    var self = this;
    term = $.trim(term || '');
    var key = this.scope + '|' + term.toLowerCase();
    if (key === this.key && (this.items.length || this.request)) {
      return;
    }
    this.key = key;
    if (this.request && this.request.abort) {
      this.request.abort();
    }
    this.request = null;
    if (cache[key]) {
      this.render(cache[key]);
      return;
    }
    this.status(t('searching', 'Searching…'));
    this.request = $.ajax({
      url: L10n.url || window.ajaxurl,
      type: 'POST',
      dataType: 'json',
      data: {
        plugin: 'ppsgen',
        mod: 'popup',
        action: 'searchTargets',
        nonce_code: L10n.nonce || (window.ppsgenAjax && window.ppsgenAjax.nonce) || '',
        term: term,
        scope: this.scope,
      },
    })
      .done(function (res) {
        if (self.key !== key) {
          return;
        }
        if (res && res.success && res.data) {
          cache[key] = res.data.groups || [];
          self.render(cache[key]);
        } else {
          self.status(t('error', 'The list could not be loaded.'), true);
        }
      })
      .fail(function (xhr, textStatus) {
        if (textStatus !== 'abort' && self.key === key) {
          self.status(t('error', 'The list could not be loaded.'), true);
        }
      })
      .always(function () {
        if (self.key === key) {
          self.request = null;
        }
      });
  };

  Picker.prototype.render = function (groups) {
    var self = this;
    var previous = this.items[this.active] ? this.items[this.active].value : null;
    this.$drop.empty();
    this.items = [];
    (groups || []).forEach(function (group, groupIndex) {
      if (!group || !group.items || !group.items.length) {
        return;
      }
      var labelId = self.id + '-group-' + groupIndex;
      var $group = $('<div class="ppsgenTargetPickerGroup" role="group"></div>').attr('aria-labelledby', labelId);
      $group.append($('<div class="ppsgenTargetPickerGroupLabel" role="presentation"></div>').attr('id', labelId).text(group.label || ''));
      group.items.forEach(function (raw) {
        var item = {
          index: self.items.length,
          value: String(raw.value || ''),
          label: String(raw.label || raw.value || ''),
          type: String(raw.type || group.label || ''),
        };
        if (!item.value) {
          return;
        }
        var $option = $('<div class="ppsgenTargetPickerOption" role="option"></div>').attr({
          id: self.id + '-option-' + item.index,
          'data-index': item.index,
          'aria-selected': 'false',
        });
        $option.append('<span class="ppsgenTargetPickerOptionCheck" aria-hidden="true"></span>');
        $option.append($('<span class="ppsgenTargetPickerOptionLabel"></span>').text(item.label));
        if (raw.hint) {
          $option.append($('<span class="ppsgenTargetPickerOptionHint"></span>').text(String(raw.hint)));
        }
        item.$el = $option;
        self.items.push(item);
        $group.append($option);
      });
      self.$drop.append($group);
    });
    if (!this.items.length) {
      this.status(t('nothing', 'Nothing found'));
      return;
    }
    this.refreshSelected();
    var keep = 0;
    if (previous !== null) {
      this.items.forEach(function (item) {
        if (item.value === previous) {
          keep = item.index;
        }
      });
    }
    this.setActive(keep, false);
  };

  Picker.prototype.refreshSelected = function () {
    var chosen = this.values();
    this.items.forEach(function (item) {
      var on = chosen.indexOf(item.value) !== -1;
      item.$el.attr('aria-selected', on ? 'true' : 'false').toggleClass('ppsgenTargetPickerOptionChosen', on);
    });
  };

  Picker.prototype.setActive = function (index, scroll) {
    this.$drop.find('.ppsgenTargetPickerOptionActive').removeClass('ppsgenTargetPickerOptionActive');
    this.active = index;
    var item = this.items[index];
    if (!item) {
      this.$input.removeAttr('aria-activedescendant');
      return;
    }
    item.$el.addClass('ppsgenTargetPickerOptionActive');
    this.$input.attr('aria-activedescendant', item.$el.attr('id'));
    if (scroll) {
      var drop = this.$drop[0];
      var el = item.$el[0];
      if (el.offsetTop < drop.scrollTop) {
        drop.scrollTop = el.offsetTop - 28;
      } else if (el.offsetTop + el.offsetHeight > drop.scrollTop + drop.clientHeight) {
        drop.scrollTop = el.offsetTop + el.offsetHeight - drop.clientHeight;
      }
    }
  };

  Picker.prototype.toggle = function (item) {
    var $chip = this.$chips.children('.ppsgenTargetPickerChip').filter(function () {
      return $(this).attr('data-value') === item.value;
    });
    if ($chip.length) {
      $chip.remove();
    } else {
      this.addChip(item);
    }
    this.refreshSelected();
    this.changed();
  };

  Picker.prototype.addChip = function (item) {
    var removeLabel = t('remove', 'Remove %s').replace('%s', item.label);
    var $chip = $('<li class="ppsgenTargetPickerChip"></li>').attr('data-value', item.value);
    $chip.append($('<span class="ppsgenTargetPickerChipType"></span>').text(item.type || ''));
    $chip.append($('<span class="ppsgenTargetPickerChipLabel"></span>').text(item.label));
    $chip.append($('<button type="button" class="ppsgenTargetPickerChipRemove"></button>').attr('aria-label', removeLabel).text('×'));
    $chip.append($('<input type="hidden" />').attr('name', this.name).val(item.value));
    this.$chips.append($chip);
  };

  Picker.prototype.removeChip = function ($chip, keepFocusNearby) {
    if (!$chip || !$chip.length) {
      return;
    }
    var $next = $chip.next('.ppsgenTargetPickerChip');
    if (!$next.length) {
      $next = $chip.prev('.ppsgenTargetPickerChip');
    }
    $chip.remove();
    if (keepFocusNearby && $next.length) {
      $next.find('.ppsgenTargetPickerChipRemove').trigger('focus');
    } else {
      this.$input.trigger('focus');
    }
    this.refreshSelected();
    this.changed();
  };

  Picker.prototype.paintEmpty = function () {
    this.$el.toggleClass('ppsgenTargetPickerHasChips', this.$chips.children('.ppsgenTargetPickerChip').length > 0);
  };

  Picker.prototype.changed = function () {
    this.paintEmpty();
    // Chips are added by script: tell the editor's "unsaved changes" mark
    if (window.ppsgenUnsavedGuard && typeof window.ppsgenUnsavedGuard.mark === 'function') {
      window.ppsgenUnsavedGuard.mark(this.$el[0]);
    }
    this.$el.trigger('ppsgenTargetPickerChange', [this.values()]);
  };

  function init(context) {
    $(context || document)
      .find('.ppsgenTargetPicker')
      .each(function () {
        if (!$(this).data('ppsgenTargetPicker')) {
          $(this).data('ppsgenTargetPicker', new Picker(this));
        }
      });
  }

  window.ppsgenTargetPickerInit = init;

  $(function () {
    init(document);
  });
})(jQuery);
