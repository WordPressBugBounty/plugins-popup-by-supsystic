/*
 * Cb (CES 2.3.0) in the popup, form and email template editors:
 *   - Undo / Redo of everything changed since the editor opened (Ctrl+Z, Ctrl+Y or Ctrl+Shift+Z, and two buttons).
 *     A step is the settings, the elements and their options as they were; typing in a field keeps the browser's
 *     own undo for that field.
 *   - History: the last saves of this item (kept on Save); restoring one saves it again the same way and reloads.
 */
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenHistoryL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);
  const KINDS = { popup: 'popup', form: 'form', template: 'eca' };

  class History {
    init() {
      this.part = ['popup', 'form', 'template'].find((p) => $(`[name^="data[${p}]"]`).length) || '';
      this.$save = $('.ppsgenObjEditSaveBtn').first();
      if (!this.part || !this.$save.length || document.querySelector('.ppsgenClassicEd')) return;
      this.objId = parseInt($('[name="obj_id"]').first().val(), 10) || 0;
      this.stack = [];
      this.idx = -1;
      this.busy = false;
      const $bar = $(`<span class="cesHist">
        <button type="button" class="cesHistBtn cesUndo" title="${t('undo', 'Undo')} (Ctrl+Z)" aria-label="${t('undo', 'Undo')}" disabled><span class="dashicons dashicons-undo"></span></button>
        <button type="button" class="cesHistBtn cesRedo" title="${t('redo', 'Redo')} (Ctrl+Y)" aria-label="${t('redo', 'Redo')}" disabled><span class="dashicons dashicons-redo"></span></button>
        ${this.objId ? `<button type="button" class="cesHistBtn cesVersions" title="${t('history', 'History')}" aria-label="${t('history', 'History')}" aria-expanded="false"><span class="dashicons dashicons-backup"></span></button>` : ''}
      </span>`);
      const $anchor = $('.cesChecksBtn').first().length ? $('.cesChecksBtn').first() : $('.ppsgenLoadPreview').first().length ? $('.ppsgenLoadPreview').first() : this.$save;
      $anchor.before($bar);
      this.$undo = $bar.find('.cesUndo').on('click', () => this.undo());
      this.$redo = $bar.find('.cesRedo').on('click', () => this.redo());
      this.$pop = $('<div class="cesChecksPop cesVerPop" role="dialog" hidden></div>').appendTo('body');
      $bar.find('.cesVersions').on('click', (e) => {
        e.preventDefault();
        this.versions($(e.currentTarget));
      });
      $(document).on('click', (e) => {
        if (!this.$pop.prop('hidden') && !$(e.target).closest('.cesVerPop, .cesVersions').length) this.$pop.prop('hidden', true);
      });
      this.$pop.on('click', '[data-restore]', (e) => this.restoreVersion(parseInt(e.currentTarget.getAttribute('data-restore'), 10)));

      // a new step after each change (settings, element options, adding / moving / removing elements)
      const later = () => {
        clearTimeout(this.tm);
        this.tm = setTimeout(() => this.take(), 600);
      };
      $(document).on('input change', '.ppsgenObjEditWrapper :input, .ppsgenObjEditTabs :input', later);
      $(document).on('click', '.ppsgenCffDeleteBtn, .ppsgenCffDuplicateBtn, .ppsgenCfbAddOtherFieldBtn, .ppsgenCfbAddFieldBtn', later);
      const ed = this.editor();
      if (ed && ed.fieldsContainer && ed.fieldsContainer[0] && window.MutationObserver) {
        new MutationObserver(later).observe(ed.fieldsContainer[0], { childList: true, subtree: true });
      }
      $(document).on('keydown', (e) => {
        if (!(e.ctrlKey || e.metaKey) || e.altKey) return;
        const k = String(e.key || '').toLowerCase();
        if (k !== 'z' && k !== 'y') return;
        // inside a text field the browser undoes the typing
        const el = e.target;
        if (el && (el.isContentEditable || /^(textarea|select)$/i.test(el.tagName) || (el.tagName === 'INPUT' && !/^(checkbox|radio|range|color|button|submit)$/i.test(el.type)))) return;
        if (document.querySelector('.mce-container:focus-within, .wp-editor-wrap:focus-within')) return;
        e.preventDefault();
        if (k === 'y' || e.shiftKey) this.redo();
        else this.undo();
      });
      // the first step once the editor has drawn everything
      setTimeout(() => this.take(), 1500);
    }

    editor() {
      return window.ppsgenBuilderOutline && window.ppsgenBuilderOutline.editor ? window.ppsgenBuilderOutline.editor : null;
    }

    inputs() {
      return $(`[name^="data[${this.part}]"]`).filter((_, el) => !/\[fields\]/.test(el.name) && el.type !== 'file');
    }

    snap() {
      const values = {};
      this.inputs().each((_, el) => {
        if (el.type === 'checkbox' || el.type === 'radio') {
          values[el.name + '|' + el.value] = el.checked ? '1' : '';
        } else if (el.tagName === 'SELECT' && el.multiple) {
          values[el.name] = JSON.stringify($(el).val() || []);
        } else {
          values[el.name] = String($(el).val() ?? '');
        }
      });
      const ed = this.editor();
      let map = null;
      let tree = '';
      if (ed && ed.fieldOptionsMap) {
        if (ed.currentFieldKey && typeof ed.getOptionsFromForm === 'function') {
          try {
            ed.fieldOptionsMap[ed.currentFieldKey] = ed.getOptionsFromForm();
          } catch (err) {}
        }
        map = JSON.parse(JSON.stringify(ed.fieldOptionsMap));
        // the tree without the selection highlight
        const $c = ed.fieldsContainer.clone();
        $c.find('.ppsgen-popup-col-active, .click-animate').removeClass('ppsgen-popup-col-active click-animate');
        $c.find('.ppsgen-cf-col-active, .ppsgen-template-col-active').removeClass('ppsgen-cf-col-active ppsgen-template-col-active');
        tree = $c.html();
      }
      return JSON.stringify({ values, map, tree });
    }

    take() {
      if (this.busy) return;
      const s = this.snap();
      if (this.idx >= 0 && this.stack[this.idx] === s) return;
      this.stack = this.stack.slice(0, this.idx + 1);
      this.stack.push(s);
      if (this.stack.length > 60) this.stack.shift();
      this.idx = this.stack.length - 1;
      this.buttons();
    }

    buttons() {
      this.$undo.prop('disabled', this.idx <= 0);
      this.$redo.prop('disabled', this.idx >= this.stack.length - 1);
    }

    undo() {
      clearTimeout(this.tm);
      this.take();
      if (this.idx <= 0) return;
      this.idx--;
      this.apply(this.stack[this.idx]);
    }

    redo() {
      if (this.idx >= this.stack.length - 1) return;
      this.idx++;
      this.apply(this.stack[this.idx]);
    }

    apply(json) {
      const s = JSON.parse(json);
      this.busy = true;
      this.inputs().each((_, el) => {
        const $el = $(el);
        let changed = false;
        if (el.type === 'checkbox' || el.type === 'radio') {
          const v = s.values[el.name + '|' + el.value];
          if (v !== undefined && el.checked !== (v === '1')) {
            el.checked = v === '1';
            changed = true;
          }
        } else if (el.tagName === 'SELECT' && el.multiple) {
          const v = s.values[el.name];
          if (v !== undefined && v !== JSON.stringify($el.val() || [])) {
            $el.val(JSON.parse(v));
            changed = true;
          }
        } else {
          const v = s.values[el.name];
          if (v !== undefined && v !== String($el.val() ?? '')) {
            $el.val(v);
            changed = true;
          }
        }
        if (changed) {
          $el.trigger(el.tagName === 'SELECT' || el.type === 'checkbox' || el.type === 'radio' ? 'change' : 'input');
          if (el.tagName !== 'SELECT' && el.type !== 'checkbox' && el.type !== 'radio') $el.trigger('change');
        }
      });
      const ed = this.editor();
      if (ed && s.map && ed.fieldsContainer) {
        ed.fieldOptionsMap = s.map;
        if (ed.fieldsContainer.html() !== s.tree) {
          ed.fieldsContainer.html(s.tree);
          // the boxes inside the tree are new: make them sortable again (the outer box keeps its own)
          if (typeof ed.initSortableForContainer === 'function') {
            ed.fieldsContainer.find('.ppsgen-popup-col-inner, .ppsgen-template-col-inner').each((_, inner) => {
              if (!(window.Sortable && window.Sortable.get && window.Sortable.get(inner))) ed.initSortableForContainer($(inner));
            });
          }
        }
        if (ed.optionsContainer) ed.optionsContainer.hide();
        ed.currentFieldKey = null;
        if (typeof ed.checkFieldListBtnToggle === 'function') ed.checkFieldListBtnToggle();
      }
      if (window.ppsgenLivePreview) {
        window.ppsgenLivePreview.signature = null;
        window.ppsgenLivePreview.tick(false);
      }
      setTimeout(() => {
        this.busy = false;
        // what the triggered fields redrew is part of this step
        this.stack[this.idx] = this.snap();
        this.buttons();
      }, 700);
      this.buttons();
    }

    versions($btn) {
      if (!this.$pop.prop('hidden')) {
        this.$pop.prop('hidden', true);
        return;
      }
      const r = $btn[0].getBoundingClientRect();
      this.$pop.css({ top: r.bottom + 8 + window.scrollY, left: Math.max(12, Math.min(r.left + window.scrollX, window.innerWidth - 380)) });
      this.$pop.html(`<div class="cesChecksHead">${t('history', 'History')}</div><p class="cesChecksNote">${t('loading', 'Loading…')}</p>`).prop('hidden', false);
      $.post(ajaxurl, { plugin: 'ppsgen', mod: 'dashboard', action: 'getVersions', kind: KINDS[this.part], obj_id: this.objId, nonce_code: (window.ppsgenAjax && ppsgenAjax.nonce) || '' }).done((res) => {
        const list = (res && res.success && res.data.versions) || [];
        const esc = (v) => $('<i>').text(v || '').html();
        const rows = list
          .map((v) => `<li><span class="cesChecksIco dashicons dashicons-backup"></span><div><b>${esc(v.when)}</b><small>${esc(v.date)}${v.user ? ' · ' + esc(v.user) : ''}</small></div>${v.current ? `<span class="cesVerNow">${t('current', 'Current')}</span>` : `<button type="button" class="cesChecksShow" data-restore="${v.id}">${t('restore', 'Restore')}</button>`}</li>`)
          .join('');
        this.$pop.html(`<div class="cesChecksHead">${t('history', 'History')}</div>${list.length ? `<ul>${rows}</ul>` : `<p class="cesChecksNote">${t('none', 'Saves show up here, the last 10.')}</p>`}<p class="cesChecksNote">${t('note', 'Restoring saves that version again; the one you have now stays in the list.')}</p>`);
      });
    }

    restoreVersion(id) {
      if (!id || !window.confirm(t('confirm', 'Restore this version? Changes you have not saved will be lost.'))) return;
      $.post(ajaxurl, { plugin: 'ppsgen', mod: 'dashboard', action: 'restoreVersion', kind: KINDS[this.part], obj_id: this.objId, version: id, nonce_code: (window.ppsgenAjax && ppsgenAjax.nonce) || '' }).done((res) => {
        if (res && res.success) {
          // the restored version is saved: no "leave the page?" question
          const g = window.ppsgenUnsavedGuard;
          if (g && g.dirty) Object.keys(g.dirty).forEach((k) => (g.dirty[k] = false));
          window.location.reload();
        } else if ($.fn.ppsgenShowPopupNotice) {
          $().ppsgenShowPopupNotice({ status: 'error', msg: (res && res.data && res.data.message) || t('error', 'Something went wrong. Try again.') });
        }
      });
    }
  }

  $(function () {
    if (!document.body.classList.contains('ppsgen-ui')) return;
    // after the checks button exists (it sits next to it)
    setTimeout(() => new History().init(), 900);
  });
})(window.jQuery);
