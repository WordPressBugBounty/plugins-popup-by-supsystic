/**
 * CES 2.3.0 contact list: the actions that work on the ticked contacts (delete, add / remove tags) go into a bar that
 * shows while contacts are ticked; Export and Add sit in the page header. The buttons are the same elements, only
 * moved, so their own handlers do the work.
 */
(function ($) {
  'use strict';
  const L = window.ppsgenContactsL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);

  // contact card, Overview: links open the tab that edits the thing; the feed filters by kind
  $(document).on('click', '[data-go-tab]', function (e) {
    e.preventDefault();
    $('.ppsgenObjEditTabButton[data-tab="' + this.getAttribute('data-go-tab') + '"]').trigger('click');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });
  $(document).on('click', '.cesOvFilter', function () {
    const kind = this.getAttribute('data-kind');
    $(this).addClass('cesOn').siblings().removeClass('cesOn');
    const $events = $(this).closest('.cesOvFeed').find('.cesOvEvent');
    let shown = 0;
    $events.each(function () {
      const on = kind === 'all' || this.getAttribute('data-kind') === kind;
      this.hidden = !on;
      shown += on ? 1 : 0;
    });
    $(this).closest('.cesOvFeed').find('.cesOvNone').prop('hidden', shown > 0);
  });

  // contact field editor: the type select as tiles, placed first in General (same select, its change rules stay)
  const FIELD_ICONS = {
    text: 'editor-textcolor', textarea: 'editor-paragraph', email: 'email', phone: 'phone', number: 'editor-ol', select: 'arrow-down-alt2',
    radio: 'marker', checkbox: 'yes-alt', date: 'calendar-alt', url: 'admin-links', hidden: 'hidden', file: 'media-default', password: 'lock',
  };
  $(function () {
    const $sel = $('select[name="data[contact_field][field_type]"]');
    if (!$sel.length || $sel.data('cesTiles')) return;
    $sel.data('cesTiles', 1);
    const $row = $sel.closest('.ppsgenComponentRow');
    const $tiles = $('<div class="cesFdTiles" role="radiogroup"></div>');
    $sel.find('option').each(function () {
      const v = this.value;
      const pro = /^pro_/.test(v);
      const k = v.replace(/^pro_/, '');
      const guess = [[/date|time|month|week/, 'calendar-alt'], [/range/, 'leftright'], [/color/, 'art'], [/rating/, 'star-filled'], [/address/, 'location'], [/lang/, 'translation'], [/countr/, 'admin-site-alt3'], [/woo|product/, 'cart'], [/categor/, 'category'], [/tag/, 'tag'], [/post/, 'admin-post'], [/page/, 'admin-page']].find((g) => g[0].test(k));
      const ico = FIELD_ICONS[k] || (guess ? guess[1] : 'admin-generic');
      $tiles.append(`<button type="button" class="cesFdTile" role="radio" data-v="${$('<div>').text(v).html()}"><span class="dashicons dashicons-${ico}"></span><b>${$('<div>').text($(this).text().replace(/\s*\(PRO\)\s*$/, '')).html()}</b>${pro ? '<span class="cesProChip">PRO</span>' : ''}</button>`);
    });
    const mark = () => $tiles.find('.cesFdTile').each(function () {
      const on = this.getAttribute('data-v') === $sel.val();
      this.classList.toggle('cesOn', on);
      this.setAttribute('aria-checked', on ? 'true' : 'false');
    });
    $tiles.on('click', '.cesFdTile', function () {
      $sel.val(this.getAttribute('data-v')).trigger('change');
      mark();
    });
    // Free: a PRO type can be picked to see it, Save then says "Needs PRO" (ppsgen.backend.prooffer.js)
    // (a field that already has a PRO type keeps saving as before)
    if (document.body.classList.contains('cesNoPro') && !/^pro_/.test(String($sel.val() || ''))) $row.attr({ 'data-ces-pro-set': 'fields', 'data-ces-pro-prefix': 'pro_' });
    $sel.on('change', () => {
      mark();
      if (window.ppsgenProOffer && window.ppsgenProOffer.markSave) window.ppsgenProOffer.markSave();
    }).addClass('cesFdHiddenSelect');
    $sel.after($tiles);
    mark();
    // the type comes first: move its row to the top of General
    const $general = $('.ppsgenObjEditTab[data-tab="general"] .ppsgenComponentsList').first();
    if ($general.length) $general.prepend($row.addClass('cesFdTypeRow'));
  });

  // newsletter: the tab bar (Compose · Design · Recipients · Stats) is built by eca/assets/js/backend.compose.js
  $(function () {
    if ($('.ppsgenNewsletterPanel.cesNl').length) $('body').addClass('cesIsNewsletter');
  });

  // newsletter compose: the inbox preview follows the preview text as it is typed
  $(document).on('input', '.ppsgenNewsletterPreviewText', function () {
    const v = String(this.value || '').trim();
    $('.cesInboxPreview').text(v || $('.cesInboxPreview').data('empty') || '');
    $(this).closest('.cesNl').find('.cesNlChecks li:last').toggleClass('cesOk', v !== '').toggleClass('cesSoft', v === '');
  });

  $(function () {
    const $form = $('.ppsgenBulkAssignTagsScope');
    const $table = $form.find('table.ppsgenModuleContactTableList');
    if (!$form.length || !$table.length) return;
    const $left = $form.find('.ppsgenTableListTopButtonsLeft');

    // header Export = the list's own Export
    $('.cesCtExport').on('click', (e) => {
      e.preventDefault();
      $form.find('.ppsgenTableListContactExport').trigger('click');
    });
    // Add and Export now live in the header
    $left.find('.ppsgenTableListAddObj, .ppsgenTableListContactExport').addClass('cesMovedAway');

    // bar for the ticked contacts
    const $bar = $(`<div class="cesBulk cesCtBulk" hidden><b class="cesBulkCount"></b><span class="cesBulkActs"></span><span class="cesBulkEnd"></span></div>`);
    $bar.find('.cesBulkActs').append($left.find('.ppsgenBulkAssignTagsTrigger, .cesBulkListTrigger'));
    $bar.find('.cesBulkEnd').append($left.find('.ppsgenTableListDeleteSelectedObj'));
    $table.before($bar);
    const sync = () => {
      const n = $table.find('.ppsgenTableListSelectCheckbox:checked').length;
      $bar.prop('hidden', !n);
      $bar.find('.cesBulkCount').text(t('selected', '%d selected').replace('%d', n));
    };
    $table.on('change', 'input[type="checkbox"]', () => setTimeout(sync, 0));
    sync();

    // filter chips: the same filter fields in a small panel under each chip; Apply = the list's own submit
    const closeAll = (except) => {
      $('.cesFChip').not(except).removeClass('cesFChipOpen').find('> .cesFPop').prop('hidden', true).end().find('> .cesFChipBtn').attr('aria-expanded', 'false');
    };
    $(document).on('click', '.cesFChipBtn', function (e) {
      e.preventDefault();
      const $chip = $(this).closest('.cesFChip');
      const open = $chip.find('> .cesFPop').prop('hidden');
      closeAll($chip);
      $chip.toggleClass('cesFChipOpen', open).find('> .cesFPop').prop('hidden', !open);
      $(this).attr('aria-expanded', open ? 'true' : 'false');
      if (open) $chip.find('> .cesFPop :input:not(button)').first().trigger('focus');
    });
    $(document).on('click', (e) => {
      if (!$(e.target).closest('.cesFChip').length) closeAll($());
    });
    $(document).on('keydown', (e) => {
      if (e.key === 'Escape') closeAll($());
    });
    // left panel: state / activity — click filters (again = off); counts come after the page
    $(document).on('click', '.cesCtStateBtn', function (e) {
      e.preventDefault();
      const v = $(this).data('state');
      const $in = $form.find('.cesStateInput');
      $in.val($in.val() === v ? '' : v);
      $form.find('input[name="page"]').remove();
      $form.trigger('submit');
    });
    if ($('.cesCtStates').length && window.ajaxurl && window.ppsgenAjax) {
      $.post(window.ajaxurl, { action: 'getContactStateCounts', mod: 'contact', plugin: 'ppsgen', nonce_code: window.ppsgenAjax.nonce }).done((r) => {
        const c = (r && r.success && r.data && r.data.counts) || null;
        $('.cesCtStates [data-count]').each(function () {
          const k = this.getAttribute('data-count');
          this.textContent = c && c[k] !== undefined ? Number(c[k]).toLocaleString() : '';
        });
      });
    }

    // × on a set chip: empty its fields and show the list again
    $(document).on('click', '.cesFChipClear', function (e) {
      e.preventDefault();
      $(this).closest('.cesFChip').find('.cesFPop :input').each(function () {
        if (this.tagName === 'SELECT') $(this).find('option').prop('selected', false);
        else if (this.type !== 'submit' && this.type !== 'button') $(this).val('');
      });
      $form.trigger('submit');
    });
  });
  // Import contacts (review 12-09): the source as three tiles, "source field → contact field" lines, tags as chips,
  // auto-import as a switch (the same button and request), "Import now" as the main button. Same forms and fields.
  // (after every ready handler: one of them writes the row labels)
  $(function () {
    setTimeout(importPage, 0);
  });
  function importPage() {
    const $page = $('.ppsgenObjEditWrapper').has('#ppsgenGenerateContactSubmitForm, .ppsgenCsvContactSubmitBtn').first();
    if (!$page.length || $page.data('cesImport')) return;
    $page.data('cesImport', 1).addClass('cesImport');
    const $bar = $page.children('.ppsgenObjEditTabsButtons');
    const ICONS = [
      [/woo/i, 'cart', t('impWoo', ppsgenT('WooCommerce customers')), t('impWooD', ppsgenT('billing details from orders and accounts'))],
      [/csv/i, 'media-spreadsheet', t('impCsv', ppsgenT('CSV file')), t('impCsvD', ppsgenT('a list from another tool'))],
      [/./, 'wordpress', t('impWp', ppsgenT('WordPress users')), t('impWpD', ppsgenT('people with an account on this site'))],
    ];
    const $tiles = $('<div class="cesImpTiles" role="tablist"></div>');
    $bar.children('.ppsgenObjEditTabButton').each(function () {
      const tab = this.getAttribute('data-tab') || '';
      const txt = $(this).text();
      const m = ICONS.find((x) => x[0].test(tab + ' ' + txt));
      const $tile = $(`<button type="button" class="cesImpTile" role="tab" data-tab="${$('<i>').text(tab).html()}"><span class="dashicons dashicons-${m[1]}"></span><b>${$('<i>').text(m[2]).html()}</b><small>${$('<i>').text(m[3]).html()}</small></button>`);
      $tile.on('click', () => $(this).trigger('click'));
      $tiles.append($tile);
    });
    const mark = () =>
      $tiles.children().each(function () {
        const on = $bar.children(`.ppsgenObjEditTabButton[data-tab="${this.getAttribute('data-tab')}"]`).hasClass('ppsgenObjEditTabButtonActive');
        this.classList.toggle('cesOn', on);
        this.setAttribute('aria-selected', on ? 'true' : 'false');
      });
    $bar.on('click', '.ppsgenObjEditTabButton', () => setTimeout(mark, 0)).addClass('cesGone').after($tiles);
    mark();

    const chips = (sel) => {
      if (window.ppsgenTagChips) window.ppsgenTagChips(sel, { add: t('impAdd', ppsgenT('Add')), find: t('impFind', ppsgenT('Find')), noMore: t('impNoMore', ppsgenT('Nothing more to add')), none: t('impNone', ppsgenT('Nothing to pick yet')), remove: t('impRemove', ppsgenT('Remove')) });
    };
    $page.find('form').each(function () {
      const $form = $(this);
      // "User Email (required) go to" → "User Email  →  [field]"
      $form.find('.ppsgenComponentRow').each(function () {
        const $lab = $(this).children('.ppsgenComponentLabel').first();
        const raw = String($lab.attr('data-notice-label') || '');
        // the field name and "required" come as data-map-name / data-map-required (the label itself is translated);
        // an older page without them: the English label as before
        const name = $lab.attr('data-map-name');
        const m = name !== undefined
          ? [raw, String(name), '', $lab.attr('data-map-required') === '1' ? 'required' : '']
          : raw.match(/^(.*?)\s*(\((required|optional)\))?\s+go to$/i);
        if (m) {
          $(this).addClass('cesImpMap');
          const node = $lab.contents().filter(function () {
            return this.nodeType === 3 && this.nodeValue.trim() !== '';
          }).first();
          node.replaceWith(document.createTextNode(m[1]));
          if (/required/i.test(m[3] || '')) $lab.append(`<span class="cesImpReq">${$('<i>').text(t('impReq', ppsgenT('required'))).html()}</span>`);
          $(this).children('.ppsgenComponentOption').first().before('<span class="cesImpArrow" aria-hidden="true">→</span>');
        }
        $(this).find('select[multiple]').each(function () {
          chips(this);
        });
      });
      // the mapping lines under one heading
      const $maps = $form.find('.cesImpMap');
      if ($maps.length) $maps.first().before(`<h4 class="cesImpHead"><span>${$('<i>').text(t('impFrom', ppsgenT('Field in the source'))).html()}</span><span>${$('<i>').text(t('impTo', ppsgenT('Contact field'))).html()}</span></h4>`);
      // auto-import: the same button, shown as a switch
      $form.find('button[data-enable-label][data-enabled]').each(function () {
        const btn = this;
        const $sw = $(`<label class="cesLive cesImpAuto"><input type="checkbox"><i></i><span class="cesLiveText">${$('<i>').text(t('impAuto', ppsgenT('Add new people automatically'))).html()}</span></label>`);
        const $cb = $sw.find('input');
        const sync = () => $cb.prop('checked', btn.getAttribute('data-enabled') === '1').prop('disabled', btn.disabled);
        $cb.on('change', (e) => {
          e.preventDefault();
          $(btn).trigger('click');
          sync();
        });
        new MutationObserver(sync).observe(btn, { attributes: true, attributeFilter: ['data-enabled', 'disabled'] });
        $(btn).addClass('cesGone').before($sw);
        sync();
      });
      // the main button: Import now
      $form.find('button.ppsgenSaveBtn:not([type="button"])').each(function () {
        $(this).addClass('cesImpGo');
        const node = $(this).contents().filter(function () {
          return this.nodeType === 3 && this.nodeValue.trim() !== '';
        }).first();
        node.replaceWith(document.createTextNode(t('impNow', ppsgenT('Import now'))));
      });
      $form.find('.cesImpAuto, .cesImpGo').wrapAll('<div class="cesImpActs"></div>');
      // the CSV file field as a drop zone
      $form.find('input[type="file"]').each(function () {
        const $in = $(this).addClass('cesImpFile');
        const $zone = $(`<label class="cesImpDrop"><span class="dashicons dashicons-upload"></span><b>${$('<i>').text(t('impDrop', ppsgenT('Choose a CSV file or drop it here'))).html()}</b><small class="cesImpFileName"></small></label>`);
        $in.before($zone);
        $zone.append($in);
        $in.on('change', () => $zone.find('.cesImpFileName').text(this.files && this.files[0] ? this.files[0].name : ''));
        $zone.on('dragover', (e) => {
          e.preventDefault();
          $zone.addClass('cesOver');
        });
        $zone.on('dragleave drop', () => $zone.removeClass('cesOver'));
      });
    });
  }

  // contact list: Automation / Paid columns that are empty on every row of the page step aside (more room for the
  // contact and Last seen); a column you picked in Columns always stays
  $(function () {
    const table = document.querySelector('table.cesCtTable');
    if (!table) return;
    ['cesCtFlow', 'cesCtPaid'].forEach((cls) => {
      const tds = Array.prototype.slice.call(table.querySelectorAll('tbody td.' + cls));
      if (!tds.length || !tds.every((td) => td.textContent.trim() === '—')) return;
      const head = table.querySelector('thead tr');
      const th = head ? head.children[tds[0].cellIndex] : null;
      tds.forEach((td) => td.classList.add('cesColEmpty'));
      if (th) th.classList.add('cesColEmpty');
    });
  });
})(jQuery);
