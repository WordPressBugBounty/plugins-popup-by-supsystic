jQuery(document).ready(function () {
  jQuery('.ppsgenDashboardOptionsSaveBtn').on('click', function () {
    jQuery('#ppsgenDashboardOptionsForm').trigger('submit');
  });
  jQuery('#ppsgenDashboardOptionsForm').on('submit', function (e) {
    e.preventDefault();
    var formData = jQuery('#ppsgenDashboardOptionsForm').serialize();
    formData += '&nonce_code=' + ppsgenAjax.nonce;
    jQuery('.ppsgenDashboardOptionsSaveBtn').attr('disabled', 'disabled').prop('disabled', true);
    jQuery('.ppsgenDashboardOptionsSaveBtn').find('.dashicons').toggleClass('dashicons-yes-alt').toggleClass('dashicons-clock');
    jQuery.post(ajaxurl, formData, function (response) {
      if (response) {
        jQuery('.ppsgenDashboardOptionsSaveBtn').removeAttr('disabled').prop('disabled', false);
        jQuery('.ppsgenDashboardOptionsSaveBtn').find('.dashicons').toggleClass('dashicons-yes-alt').toggleClass('dashicons-clock');
      }
    });
    return false;
  });

  // CES 2.3.0 Settings › Plugin language: saved only by Save (active once the choice differs from the saved one);
  // the page reloads in the chosen language and then shows the usual green "saved" notice
  var sel = document.querySelector('.ppsgenLanguageSelect');
  var btn = document.querySelector('.ppsgenLanguageSave');
  if (!sel || !btn) return;
  var KEY = 'ppsgen_language_saved';
  var notice = function (status, msg) {
    if (jQuery.fn.ppsgenShowPopupNotice) jQuery().ppsgenShowPopupNotice({ status: status, operation: 'edit', msg: msg || '' });
  };
  try {
    if (window.sessionStorage.getItem(KEY)) {
      window.sessionStorage.removeItem(KEY);
      notice('success');
    }
  } catch (e) {}
  var saved = sel.value;
  var icon = btn.querySelector('.dashicons');
  var sync = function () {
    btn.disabled = sel.value === saved;
  };
  var busy = function (on) {
    sel.disabled = on;
    if (icon) icon.className = 'dashicons ' + (on ? 'dashicons-clock' : 'dashicons-yes-alt');
    if (on) btn.disabled = true;
    else sync();
  };
  var fail = function (msg) {
    busy(false);
    notice('error', msg || (window.ppsgenT ? window.ppsgenT('Not saved. Please try again.') : 'Not saved. Please try again.'));
  };
  sel.addEventListener('change', sync);
  sync();
  btn.addEventListener('click', function () {
    if (sel.value === saved) return;
    busy(true);
    var body = new URLSearchParams({ action: 'ppsgen_save_plugin_language', nonce: sel.getAttribute('data-nonce') || '', language: sel.value });
    fetch(window.ajaxurl || (window.ppsgenAjax && window.ppsgenAjax.url) || '', { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (r) {
        return r.json();
      })
      .then(function (res) {
        if (res && res.success) {
          try {
            window.sessionStorage.setItem(KEY, '1');
          } catch (e) {}
          window.location.reload();
          return;
        }
        fail(res && res.data && res.data.message);
      })
      .catch(function () {
        fail('');
      });
  });
});
