jQuery(document).ready(function () {
  function removeContactListRowGroup($row) {
    var $engagementRow = $row.next('.ppsgenContactEngagementRow');
    $row.remove();
    if ($engagementRow.length) {
      $engagementRow.remove();
    }
  }

  jQuery('.ppsgenTableListDeleteSelectedObj').on('click', function (e) {
    e.preventDefault();
    if (!confirm(ppsgenAjax.confirmDeleteText)) {
      return;
    }
    var button = jQuery(this);
    button.prop('disabled', true);
    var objs = [];
    jQuery('.ppsgenTableListSelectCheckbox:checked').each(function () {
      var obj = jQuery(this).data('obj');
      if (obj !== undefined) {
        objs.push(obj);
      }
    });
    if (objs.length === 0) {
      button.prop('disabled', false);
      return;
    }
    jQuery.post(
      ajaxurl,
      {
        action: 'deleteContactList',
        mod: 'contact',
        plugin: 'ppsgen',
        objs: objs,
        nonce_code: ppsgenAjax.nonce,
      },
      function (response) {
        if (response && response.success) {
          jQuery('.ppsgenTableListSelectCheckbox:checked').each(function () {
            removeContactListRowGroup(jQuery(this).closest('tr'));
          });
        }
      }
    );
  });
  jQuery('.ppsgenTableListDeleteObjContact').on('click', function (e) {
    e.preventDefault();
    if (!confirm(ppsgenAjax.confirmDeleteText)) {
      return;
    }
    var button = jQuery(this);
    button.prop('disabled', true);
    var obj = button.parent().data('obj');
    jQuery.post(
      ajaxurl,
      {
        action: 'deleteContact',
        mod: 'contact',
        plugin: 'ppsgen',
        obj: obj,
        nonce_code: ppsgenAjax.nonce,
      },
      function (response) {
        if (response && response.success) {
          removeContactListRowGroup(button.closest('tr'));
        }
      }
    );
  });
  jQuery('.ppsgenTableListContactExport').on('click', function (e) {
    e.preventDefault();
    var button = jQuery(this);
    button.prop('disabled', true);

    var objs = [];
    jQuery('.ppsgenTableListSelectCheckbox:checked').each(function () {
      var obj = jQuery(this).data('obj');
      if (obj !== undefined) {
        objs.push(obj);
      }
    });
    jQuery.ajax({
      url: ajaxurl,
      type: 'POST',
      data: {
        action: 'exportContactList',
        mod: 'contact',
        plugin: 'ppsgen',
        objs: objs,
        nonce_code: ppsgenAjax.nonce,
      },
      xhrFields: {
        responseType: 'blob', // Expect binary data (file)
      },
      success: function (response, status, xhr) {
        if (xhr.status === 200) {
          var disposition = xhr.getResponseHeader('Content-Disposition');
          var filename = disposition.match(/filename="(.+)"/)[1] || 'ppsgen_contacts_export.csv';
          // Create a temporary link to download the file
          var blob = new Blob([response], { type: 'text/csv;charset=UTF-8' });
          var link = document.createElement('a');
          link.href = window.URL.createObjectURL(blob);
          link.download = filename;
          document.body.appendChild(link);
          link.click();
          document.body.removeChild(link);
          // Optional: Remove selected rows after export
          jQuery('.ppsgenTableListSelectCheckbox:checked').each(function () {
            jQuery(this).prop('checked', false); // Uncheck instead of removing rows
          });
        } else {
          alert(ppsgenTf('Error: %s', response.message) || ppsgenT('Failed to export contacts.'));
        }
        button.prop('disabled', false);
      },
      error: function (xhr) {
        var response = xhr.responseJSON || {};
        alert(ppsgenTf('Error: %s', response.message || ppsgenT('Failed to export contacts.')));
        button.prop('disabled', false);
      },
    });
  });
});

// Details panel: click a contact row to see who they are, their tags and latest activity
jQuery(document).ready(function ($) {
  const $drawer = $('.ppsgenContactDrawer');
  if (!$drawer.length) {
    return;
  }
  let request = null;
  function closeDrawer() {
    if (request) {
      request.abort();
    }
    $drawer.attr('hidden', 'hidden').empty();
    $('.ppsgenContactRow').removeClass('ppsgenContactRowSelected');
  }
  $(document).on('click', '.ppsgenContactRow', function (e) {
    if ($(e.target).closest('a, button, input, select, label, textarea').length) {
      return;
    }
    const contactId = $(this).data('contact-id');
    if (!contactId) {
      return;
    }
    $('.ppsgenContactRow').removeClass('ppsgenContactRowSelected');
    $('.ppsgenContactRow[data-contact-id="' + contactId + '"]').addClass('ppsgenContactRowSelected');
    if (request) {
      request.abort();
    }
    $drawer.removeAttr('hidden').html('<p class="ppsgenEmpty">' + $('<span>').text($drawer.data('loading')).html() + '</p>');
    request = $.post(ajaxurl, {
      action: 'getContactPreview',
      mod: 'contact',
      plugin: 'ppsgen',
      contact_id: contactId,
      nonce_code: ppsgenAjax.nonce,
    })
      .done(function (response) {
        if (response && response.success && response.data && response.data.html) {
          $drawer.html(response.data.html);
        } else {
          $drawer.html('<p class="ppsgenEmpty">' + $('<span>').text((response && response.data && response.data.message) || ppsgenAjax.notice_statuses.error.default).html() + '</p>');
        }
      })
      .fail(function (xhr, status) {
        if (status !== 'abort') {
          $drawer.html('<p class="ppsgenEmpty">' + $('<span>').text(ppsgenAjax.notice_statuses.error.default).html() + '</p>');
        }
      });
  });
  $drawer.on('click', '.ppsgenContactPreviewClose', function (e) {
    e.preventDefault();
    closeDrawer();
  });
  // Details panel actions: "Mark replied" and "Add to automation" refresh the panel in place
  function drawerAction(data, $button) {
    $button.prop('disabled', true);
    $.post(ajaxurl, $.extend({ mod: 'contact', plugin: 'ppsgen', nonce_code: ppsgenAjax.nonce }, data))
      .done(function (response) {
        const msg = (response && response.data && response.data.message) || '';
        if (response && response.success && response.data.html) {
          $drawer.html(response.data.html);
        } else {
          $button.prop('disabled', false);
        }
        if (msg) {
          jQuery().ppsgenShowPopupNotice({ status: response && response.success ? 'success' : 'error', msg: msg, fadeOutTime: 5000 });
        }
      })
      .fail(function () {
        $button.prop('disabled', false);
      });
  }
  $drawer.on('click', '.ppsgenContactMarkReplied', function () {
    drawerAction({ action: 'markContactReplied', contact_id: $(this).data('contact-id') }, $(this));
  });
  $drawer.on('click', '.ppsgenContactAddToAutomation', function () {
    const chainId = $(this).siblings('.ppsgenContactAutomationSelect').val();
    drawerAction({ action: 'addContactToAutomation', contact_id: $(this).data('contact-id'), chain_id: chainId }, $(this));
  });
  $(document).on('keydown', function (e) {
    if (e.key === 'Escape' && !$drawer.is('[hidden]')) {
      closeDrawer();
    }
  });
});

// Lists: saved filters of the contacts table
jQuery(document).ready(function ($) {
  const $bar = $('.ppsgenContactListsBar');
  if (!$bar.length) {
    return;
  }
  const $form = $bar.closest('form');

  function currentFilters() {
    const filters = {};
    $form.find('[name^="filter_"], [name="columns[]"]').each(function () {
      const $field = $(this);
      const name = $field.attr('name');
      // CES 2.3.0: a checkbox counts only when ticked, and "name[]" ones add up (Columns were saved as the last box only)
      if ($field.is(':checkbox, :radio')) {
        if (!$field.is(':checked')) {
          return;
        }
        if (name.slice(-2) === '[]') {
          filters[name] = (Array.isArray(filters[name]) ? filters[name] : []).concat(String($field.val()));
          return;
        }
      }
      const value = $field.val();
      if (Array.isArray(value)) {
        if (value.length) {
          filters[name] = value;
        }
      } else if (value !== null && String(value).trim() !== '') {
        filters[name] = String(value).trim();
      }
    });
    return filters;
  }

  // Same POST as the Apply Filters button, plus the list id so the pill shows as active
  function applyFilters(filters, listId) {
    const $post = $('<form method="POST"></form>').attr('action', window.location.href);
    $.each(filters, function (name, value) {
      (Array.isArray(value) ? value : [value]).forEach(function (item) {
        $('<input type="hidden">').attr('name', name).val(item).appendTo($post);
      });
    });
    $('<input type="hidden" name="ppsgen_list_id">').val(listId || '').appendTo($post);
    $post.appendTo('body').trigger('submit');
  }

  function post(data) {
    return $.post(ajaxurl, $.extend({ mod: 'contact', plugin: 'ppsgen', nonce_code: ppsgenAjax.nonce }, data));
  }

  $bar.on('click', '.ppsgenContactListApply', function (e) {
    e.preventDefault();
    const $pill = $(this).closest('.ppsgenContactListPill');
    applyFilters($pill.data('filters') || {}, $pill.data('list-id'));
  });

  $bar.on('click', '.ppsgenContactListDelete', function (e) {
    e.preventDefault();
    const $link = $(this);
    if (!window.confirm($link.data('confirm'))) {
      return;
    }
    const $pill = $link.closest('.ppsgenContactListPill');
    post({ action: 'deleteSavedContactList', list_id: $pill.data('list-id') }).done(function () {
      $pill.remove();
    });
  });

  // ---- CES 2.3.0 manual lists: contacts put in by hand ----
  const L = window.ppsgenContactListsL10n || {};
  const tx = (k, d) => (L[k] ? String(L[k]) : d);
  const manualLists = () =>
    $bar
      .find('.ppsgenContactListPill[data-list-kind="manual"]')
      .map(function () {
        return { id: String($(this).data('list-id')), name: String($(this).data('list-name')) };
      })
      .get();
  const reloadTable = () => applyFilters(currentFilters(), $bar.find('.ppsgenContactListPillOn').data('list-id') || '');
  const notice = (ok, msg) => jQuery().ppsgenShowPopupNotice({ status: ok ? 'success' : 'error', msg: msg || '', fadeOutTime: 5000 });
  function members(data) {
    return post($.extend({ action: 'manualListMembers' }, data));
  }
  function selectedIds() {
    return $form
      .find('.ppsgenTableListSelectCheckbox:checked')
      .map(function () {
        return parseInt($(this).data('obj'), 10);
      })
      .get()
      .filter((x) => x > 0);
  }

  // the "Add to list… / Remove from list" window for the ticked contacts (the bulk tags window's look)
  function listDialog(mode, ids) {
    const lists = manualLists();
    const open = String($form.find('.cesListInput').val() || '');
    if (mode === 'remove' && !lists.length) {
      notice(false, tx('noLists', 'There are no manual lists yet.'));
      return;
    }
    const esc = (v) => $('<div>').text(v).html();
    const opts = lists.map((l) => `<option value="${esc(l.id)}"${l.id === open ? ' selected' : ''}>${esc(l.name)}</option>`).join('') + (mode === 'add' ? `<option value="__new"${lists.length ? '' : ' selected'}>${esc(tx('newList', '+ New list…'))}</option>` : '');
    const $m = $(`<div class="ppsgenBulkAssignTagsModal cesListModal is-active" aria-hidden="false">
      <div class="ppsgenBulkAssignTagsModalBackdrop"></div>
      <div class="ppsgenBulkAssignTagsModalDialog" role="dialog" aria-modal="true" aria-labelledby="cesListModalTitle">
        <div class="ppsgenBulkAssignTagsModalTop"><div>
          <h3 class="ppsgenBulkAssignTagsModalTitle" id="cesListModalTitle">${esc(mode === 'add' ? tx('addTitle', 'Add to a list') : tx('removeTitle', 'Remove from a list'))}</h3>
          <div class="ppsgenBulkAssignTagsModalDesc">${esc(mode === 'add' ? tx('addDesc', 'Put the selected contacts in a manual list. Contacts already in it are kept once.') : tx('removeDesc', 'Take the selected contacts out of a manual list. The contacts are not deleted.'))}</div>
        </div><a href="#" class="ppsgenBulkAssignTagsModalClose cesListClose" aria-label="${esc(tx('close', 'Close'))}"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></a></div>
        <div class="ppsgenBulkAssignTagsModalBody">
          <div class="ppsgenBulkAssignTagsModalMeta"><span class="ppsgenBulkAssignTagsModalMetaLabel">${esc(tx('selected', 'Selected Contacts'))}</span><strong>${ids.length}</strong></div>
          <div class="ppsgenBulkAssignTagsField"><label class="ppsgenBulkAssignTagsFieldLabel" for="cesListPick">${esc(tx('list', 'List'))}</label><select id="cesListPick" class="cesListPick">${opts}</select></div>
          <div class="ppsgenBulkAssignTagsField cesListNewRow"${mode === 'add' && !lists.length ? '' : ' hidden'}><label class="ppsgenBulkAssignTagsFieldLabel" for="cesListNew">${esc(tx('newName', 'New list name'))}</label><input type="text" id="cesListNew" class="cesListNew" maxlength="80" placeholder="${esc(tx('newPh', 'For example "Webinar 12 May"'))}"></div>
        </div>
        <div class="ppsgenBulkAssignTagsModalActions">
          <a href="#" class="ppsgenTableListBtn cesListSubmit${mode === 'remove' ? ' is-delete-mode' : ''}"><span class="dashicons ${mode === 'add' ? 'dashicons-groups' : 'dashicons-minus'}"></span> ${esc(mode === 'add' ? tx('add', 'Add to list') : tx('remove', 'Remove from list'))}</a>
          <a href="#" class="ppsgenTableListBtn ppsgenBulkAssignTagsCancel cesListClose">${esc(tx('cancel', 'Cancel'))}</a>
        </div>
      </div></div>`);
    $('body').append($m);
    const close = () => $m.remove();
    $m.on('click', '.cesListClose, .ppsgenBulkAssignTagsModalBackdrop', (e) => {
      e.preventDefault();
      close();
    });
    // a handler that returns false makes jQuery cancel the key: every keystroke in the window was lost
    $m.on('keydown', (e) => {
      if (e.key === 'Escape') {
        close();
      } else if (e.key === 'Enter' && $(e.target).is('.cesListNew, .cesListPick')) {
        e.preventDefault();
        $m.find('.cesListSubmit').trigger('click');
      }
    });
    $m.on('change', '.cesListPick', function () {
      $m.find('.cesListNewRow').prop('hidden', $(this).val() !== '__new');
      if ($(this).val() === '__new') $m.find('.cesListNew').trigger('focus');
    });
    $m.on('click', '.cesListSubmit', function (e) {
      e.preventDefault();
      const pick = String($m.find('.cesListPick').val() || '');
      const name = String($m.find('.cesListNew').val() || '').trim();
      if (pick === '__new' && !name) {
        $m.find('.cesListNew').trigger('focus');
        return;
      }
      $(this).addClass('is-loading');
      members({ mode, list_id: pick === '__new' ? '' : pick, new_name: pick === '__new' ? name : '', contact_ids: ids })
        .done((res) => {
          if (res && res.success) {
            close();
            notice(true, res.data.message);
            setTimeout(reloadTable, 600);
          } else {
            $(this).removeClass('is-loading');
            notice(false, res && res.data && res.data.message);
          }
        })
        .fail(() => $(this).removeClass('is-loading'));
    });
    setTimeout(() => $m.find(mode === 'add' && !lists.length ? '.cesListNew' : '.cesListPick').trigger('focus'), 30);
  }
  $(document).on('click', '.cesBulkListTrigger', function (e) {
    e.preventDefault();
    const ids = selectedIds();
    if (!ids.length) {
      notice(false, tx('pick', 'Select at least one contact first.'));
      return;
    }
    listDialog($(this).data('list-mode') === 'remove' ? 'remove' : 'add', ids);
  });
  // a row in an open manual list: take it out
  $form.on('click', '.cesListRemoveOne', function (e) {
    e.preventDefault();
    const listId = String($form.find('.cesListInput').val() || '');
    const $row = $(this).closest('tr');
    members({ mode: 'remove', list_id: listId, contact_ids: [parseInt($(this).data('contact-id'), 10)] }).done((res) => {
      if (res && res.success) {
        $row.next('.ppsgenContactEngagementRow').remove();
        $row.remove();
        $bar.find(`.ppsgenContactListPill[data-list-id="${listId}"] .cesListNum`).text(res.data.count);
        notice(true, res.data.message);
      }
    });
  });
  // the contact panel: list chips (× = out) and "Add to list"
  $(document).on('click', '.cesListChipX', function () {
    const cid = parseInt($(this).closest('.cesPvLists').data('contact-id'), 10);
    const listId = String($(this).data('list-id'));
    members({ mode: 'remove', list_id: listId, contact_ids: [cid], preview_contact_id: cid }).done((res) => {
      if (res && res.success) {
        $('.ppsgenContactPreview').first().replaceWith($(res.data.html));
        $bar.find(`.ppsgenContactListPill[data-list-id="${listId}"] .cesListNum`).text(res.data.count);
        notice(true, res.data.message);
      }
    });
  });
  // "+ New list…" in the contact panel: a name field under the picker (Enter adds)
  $(document).on('change', '.cesPvListSelect', function () {
    const $name = $(this).siblings('.cesPvListNew');
    $name.prop('hidden', $(this).val() !== '__new');
    if ($(this).val() === '__new') $name.trigger('focus');
  });
  $(document).on('keydown', '.cesPvListNew', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      $(this).siblings('.cesPvListAddBtn').trigger('click');
    }
  });
  $(document).on('click', '.cesPvListAddBtn', function () {
    const cid = parseInt($(this).data('contact-id'), 10);
    let pick = String($(this).siblings('.cesPvListSelect').val() || '');
    let name = '';
    if (pick === '__new') {
      name = String($(this).siblings('.cesPvListNew').val() || '').trim();
      if (!name) {
        $(this).siblings('.cesPvListNew').prop('hidden', false).trigger('focus');
        return;
      }
      pick = '';
    }
    members({ mode: 'add', list_id: pick, new_name: name, contact_ids: [cid], preview_contact_id: cid }).done((res) => {
      if (res && res.success) {
        $('.ppsgenContactPreview').first().replaceWith($(res.data.html));
        const $pill = $bar.find(`.ppsgenContactListPill[data-list-id="${res.data.list_id}"] .cesListNum`);
        if ($pill.length) $pill.text(res.data.count);
        notice(true, res.data.message);
      } else {
        notice(false, res && res.data && res.data.message);
      }
    });
  });

  // CES 2.3.0: no name prompt — the list is saved at once as "List — <today>" (a taken name gets " (2)"); after the page
  // reloads with it open, its name is ready to type over (Enter keeps it, Esc leaves the given name)
  const RENAME_KEY = 'cesRenameList';
  $bar.on('click', '.ppsgenContactListSave', function (e) {
    e.preventDefault();
    const $btn = $(this);
    if ($btn.data('cesBusy')) return;
    $btn.data('cesBusy', 1).addClass('is-loading');
    const filters = currentFilters();
    post({ action: 'saveSavedContactList', name: '', filters: JSON.stringify(filters) })
      .done(function (response) {
        if (response && response.success && response.data && response.data.id) {
          try {
            window.sessionStorage.setItem(RENAME_KEY, String(response.data.id));
          } catch (err) {}
          applyFilters(filters, response.data.id);
          return;
        }
        $btn.removeData('cesBusy').removeClass('is-loading');
        jQuery().ppsgenShowPopupNotice({ status: 'error', msg: (response && response.data && response.data.message) || '', fadeOutTime: 6000 });
      })
      .fail(function () {
        $btn.removeData('cesBusy').removeClass('is-loading');
        jQuery().ppsgenShowPopupNotice({ status: 'error', fadeOutTime: 6000 });
      });
  });

  // while a name is typed its field takes the whole row: in the Lists column that is the list's own line (CSS); where the
  // lists are a row of pills (a phone, a narrow window) the pill gets the row's visible width and is scrolled into view
  function fitRenameRow($pill, on) {
    const pill = $pill[0];
    const side = pill.closest('.cesCtSide');
    pill.style.width = '';
    pill.style.maxWidth = '';
    if (!on || !side || window.getComputedStyle(pill.parentNode).flexDirection !== 'row') return;
    const cs = window.getComputedStyle(side);
    const padL = parseFloat(cs.paddingLeft) || 0;
    pill.style.width = Math.max(160, side.clientWidth - padL - (parseFloat(cs.paddingRight) || 0)) + 'px';
    pill.style.maxWidth = 'none';
    side.scrollLeft += pill.getBoundingClientRect().left - side.getBoundingClientRect().left - padL;
  }

  // the pencil on a list: its name becomes a field in place — a one-line textarea, so a name longer than the row wraps
  // onto a second line instead of hiding its start (Enter keeps it, Esc leaves the old name)
  function renameList($pill) {
    const $link = $pill.find('.ppsgenContactListApply').first();
    if (!$link.length || $pill.find('.cesListRenameInput').length) return;
    const old = String($pill.attr('data-list-name') || $link.text() || '').trim();
    const $in = $('<textarea class="cesListRenameInput" rows="1" maxlength="80"></textarea>').val(old).attr('aria-label', tx('listName', 'List name'));
    const grow = () => {
      const el = $in[0];
      el.style.height = 'auto';
      el.style.height = el.scrollHeight + el.offsetHeight - el.clientHeight + 'px';
    };
    $link.hide().after($in);
    $pill.addClass('cesListRenaming');
    fitRenameRow($pill, true);
    grow();
    let finished = false;
    const finish = (save) => {
      if (finished) return;
      finished = true;
      const name = String($in.val() || '').trim();
      const restore = (text) => {
        $in.remove();
        $pill.removeClass('cesListRenaming');
        fitRenameRow($pill, false);
        $link.text(text).attr('title', text).show();
        $pill.attr('data-list-name', text).data('list-name', text);
      };
      if (!save || name === '' || name === old) {
        restore(old);
        return;
      }
      restore(name);
      post({ action: 'renameSavedContactList', list_id: String($pill.attr('data-list-id') || ''), name: name }).done((res) => {
        if (res && res.success && res.data) {
          restore(String(res.data.name || name));
          notice(true, res.data.message);
        } else {
          restore(old);
          notice(false, res && res.data && res.data.message);
        }
      }).fail(() => {
        restore(old);
        notice(false, '');
      });
    };
    $in.on('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        finish(true);
      } else if (e.key === 'Escape') {
        e.preventDefault();
        finish(false);
      }
    });
    // one line of text: a pasted line break becomes a space; the field grows with a wrapped name
    $in.on('input', () => {
      const v = String($in.val() || '');
      if (/[\r\n]/.test(v)) $in.val(v.replace(/[\r\n]+/g, ' '));
      grow();
    });
    $in.on('blur', () => finish(true));
    $in.on('click', (e) => e.stopPropagation());
    $in.trigger('focus').trigger('select');
  }
  $bar.find('.ppsgenContactListPill[data-list-id]').each(function () {
    const $del = $(this).find('.ppsgenContactListDelete').first();
    const $pen = $(`<a href="#" class="cesListRename" role="button" title="${$('<div>').text(tx('rename', 'Rename list')).html()}" aria-label="${$('<div>').text(tx('rename', 'Rename list')).html()}"><span class="dashicons dashicons-edit" aria-hidden="true"></span></a>`);
    if ($del.length) $del.before($pen);
    else $(this).append($pen);
  });
  $bar.on('click', '.cesListRename', function (e) {
    e.preventDefault();
    e.stopPropagation();
    renameList($(this).closest('.ppsgenContactListPill'));
  });
  let renameNow = '';
  try {
    renameNow = String(window.sessionStorage.getItem(RENAME_KEY) || '');
    window.sessionStorage.removeItem(RENAME_KEY);
  } catch (err) {}
  if (renameNow) {
    const $pill = $bar.find('.ppsgenContactListPill').filter((_, el) => String($(el).attr('data-list-id') || '') === renameNow).first();
    if ($pill.length) setTimeout(() => renameList($pill), 300);
  }
});
