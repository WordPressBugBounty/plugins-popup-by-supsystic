// Free default; the PRO add-on switches this to its own controller
window.ppsgenEcaController = window.ppsgenEcaController || 'eca';

jQuery(document).ready(function () {
  window.ppsgenEcaController = 'eca';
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
        action: 'deleteChainList',
        mod: window.ppsgenEcaController,
        plugin: 'ppsgen',
        objs: objs,
        nonce_code: ppsgenAjax.nonce,
      },
      function (response) {
        if (response && response.success) {
          jQuery('.ppsgenTableListSelectCheckbox:checked').each(function () {
            jQuery(this).closest('tr').remove();
          });
        }
      }
    );
  });
  jQuery('.ppsgenTableListDeleteObjChain').on('click', function (e) {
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
        action: 'deleteChain',
        mod: window.ppsgenEcaController,
        plugin: 'ppsgen',
        obj: obj,
        nonce_code: ppsgenAjax.nonce,
      },
      function (response) {
        if (response && response.success) {
          button.closest('tr').remove();
        }
      }
    );
  });
  jQuery('.ppsgenTableListCopyObjChain').on('click', function (e) {
    e.preventDefault();
    var button = jQuery(this);
    button.prop('disabled', true);
    var obj = button.parent().data('obj');
    jQuery.post(
      ajaxurl,
      {
        action: 'duplicateChain',
        mod: window.ppsgenEcaController,
        plugin: 'ppsgen',
        obj: obj,
        nonce_code: ppsgenAjax.nonce,
      },
      function (response) {
        if (response && response.success) {
          var url = '';
          if (response.data && response.data.obj_id) {
            url = ppsgenAjax.admin_url + '?page=ppsgen&tab=eca_chain_edit&id=' + response.data.obj_id;
          }
          setTimeout(() => {
            if (url) {
              location.href = url;
            } else {
              location.reload();
            }
          }, 300);
        } else {
          button.prop('disabled', false);
        }
      }
    );
  });
  jQuery('.ppsgenTableListAddObj').on('click', function (e) {
    e.preventDefault();
    var button = jQuery(this);
    // The same list serves Automations and Newsletters; a newsletter Add button carries its own action
    const createAction = button.data('create-action') || 'createChain';
    // CES 2.3.0: no name prompt — the server names it "Automation — <today>" / "Newsletter — <today>" (a taken name
    // gets " (2)"); it is renamed in the editor. One click makes one (a second click while it is made is ignored).
    if (button.data('cesBusy')) return;
    button.data('cesBusy', 1).addClass('is-loading').attr('aria-disabled', 'true');
    const done = () => button.removeData('cesBusy').removeClass('is-loading').removeAttr('aria-disabled');
    jQuery
      .post(
        ajaxurl,
        {
          action: createAction,
          mod: window.ppsgenEcaController,
          plugin: 'ppsgen',
          chain_name: '',
          nonce_code: ppsgenAjax.nonce,
        },
        function (response) {
          if (response?.success) {
            const url = response.data?.obj_id && ppsgenAjax?.admin_url ? `${ppsgenAjax.admin_url}?page=ppsgen&tab=eca_chain_edit&id=${response.data.obj_id}` : '';
            if (url) {
              location.href = url;
            } else {
              done();
            }
          } else {
            done();
            jQuery().ppsgenShowPopupNotice({ status: 'error', operation: 'add', msg: response?.data?.message, fadeOutTime: 8000 });
          }
        }
      )
      .fail(() => {
        done();
        jQuery().ppsgenShowPopupNotice({ status: 'error', operation: 'add', fadeOutTime: 8000 });
      });
  });
});
