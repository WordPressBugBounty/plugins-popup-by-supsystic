/*
 * Settings › Brand kit (CES 2.3.0): colour pickers with hex fields, roundness, font, logo from the media library,
 * "Take from my WordPress theme" (fills the fields; saved only on Save) and a live preview card.
 */
(function ($) {
  'use strict';
  if (!$) return;
  const L = window.ppsgenBrandL10n || {};
  const t = (k, d) => (L[k] ? L[k] : d);

  $(function () {
    const $form = $('#cesBrandForm');
    if (!$form.length) return;
    const $card = $('.cesBrandCard');
    const $note = $('.cesBrandNote');
    const isHex = (v) => /^#[0-9a-f]{6}$/i.test(String(v || '').trim());
    const fallback = (k) => $form.find(`.cesBrandHex[data-k="${k}"]`).attr('placeholder');
    const val = (k) => {
      const v = $form.find(`.cesBrandHex[data-k="${k}"]`).val();
      return isHex(v) ? v : fallback(k);
    };
    const onColor = (c) => {
      const n = parseInt(c.slice(1), 16);
      const l = (0.299 * ((n >> 16) & 255) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255)) / 255;
      return l > 0.6 ? '#111827' : '#ffffff';
    };

    function paint() {
      const r = $form.find('.cesBrandRadiusValue').val();
      const radius = r === '' ? 12 : parseInt(r, 10);
      const font = String($form.find('select[name="kit[font]"]').val() || '');
      const el = $card[0];
      el.style.setProperty('--b-main', val('main'));
      el.style.setProperty('--b-on', onColor(val('main')));
      el.style.setProperty('--b-accent', val('accent'));
      el.style.setProperty('--b-text', val('text'));
      el.style.setProperty('--b-bg', val('bg'));
      el.style.setProperty('--b-radius', radius + 'px');
      el.style.setProperty('--b-font', font.indexOf('google:') === 0 ? `"${font.slice(7)}", sans-serif` : font && font !== 'Default' ? `"${font}", sans-serif` : 'inherit');
    }

    // a picked swatch writes the hex field; a typed hex moves the swatch
    $form.on('input', '.cesBrandSwatch', function () {
      $form.find(`.cesBrandHex[data-k="${this.getAttribute('data-k')}"]`).val(this.value);
      paint();
    });
    $form.on('input change', '.cesBrandHex', function () {
      const v = this.value.trim();
      if (isHex(v)) $form.find(`.cesBrandSwatch[data-k="${this.getAttribute('data-k')}"]`).val(v.toLowerCase());
      paint();
    });
    $form.on('input', '.cesBrandRadius', function () {
      $form.find('.cesBrandRadiusValue').val(this.value);
      $form.find('.cesBrandRadiusText').text(this.value + 'px');
      paint();
    });
    $form.on('change', 'select[name="kit[font]"]', paint);

    // logo from the media library
    let frame = null;
    $form.on('click', '.cesBrandLogoPick', function () {
      if (!window.wp || !wp.media) return;
      if (!frame) {
        frame = wp.media({ title: t('pickLogo', 'Choose your logo'), button: { text: t('useLogo', 'Use this logo') }, library: { type: 'image' }, multiple: false });
        frame.on('select', () => {
          const a = frame.state().get('selection').first().toJSON();
          // B213: the medium copy only when it keeps the logo's shape (a site may crop that size), else the original
          const m = a.sizes && a.sizes.medium;
          const same = m && a.width && a.height && m.width && m.height && Math.abs(m.width / m.height - a.width / a.height) <= 0.02 * (a.width / a.height);
          const url = same ? m.url : a.url;
          $form.find('.cesBrandLogoId').val(a.id);
          $form.find('.cesBrandLogoBox').empty().append($('<img alt="">').attr('src', url));
          $card.find('.cesBrandCardLogo').empty().append($('<img alt="">').attr('src', url));
          $form.find('.cesBrandLogoRemove').prop('hidden', false);
        });
      }
      frame.open();
    });
    $form.on('click', '.cesBrandLogoRemove', function () {
      $form.find('.cesBrandLogoId').val('0');
      $form.find('.cesBrandLogoBox').html('<span class="dashicons dashicons-format-image"></span>');
      $card.find('.cesBrandCardLogo').empty();
      $(this).prop('hidden', true);
    });

    // the theme's colours and font fill the fields (not saved yet)
    $form.on('click', '.cesBrandTheme', function () {
      const $b = $(this).prop('disabled', true);
      $note.removeClass('cesBrandNoteErr').text(t('taking', 'Reading your theme…'));
      $.post(ajaxurl, { plugin: 'ppsgen', mod: 'dashboard', action: 'getThemeBrand', nonce_code: (window.ppsgenAjax && ppsgenAjax.nonce) || '' })
        .done((res) => {
          if (res && res.success) {
            const k = res.data.kit || {};
            ['main', 'accent', 'text', 'bg'].forEach((c) => {
              if (isHex(k[c])) $form.find(`.cesBrandHex[data-k="${c}"]`).val(k[c]).trigger('change');
            });
            if (k.font) {
              const $sel = $form.find('select[name="kit[font]"]');
              if ($sel.find(`option[value="${k.font.replace(/"/g, '')}"]`).length) $sel.val(k.font).trigger('change');
            }
            $note.text(res.data.message || '');
          } else {
            $note.addClass('cesBrandNoteErr').text((res && res.data && res.data.message) || t('error', 'Something went wrong. Try again.'));
          }
        })
        .fail(() => $note.addClass('cesBrandNoteErr').text(t('error', 'Something went wrong. Try again.')))
        .always(() => $b.prop('disabled', false));
    });

    $('.cesBrandSave').on('click', function () {
      const $b = $(this).prop('disabled', true);
      const data = { plugin: 'ppsgen', mod: 'dashboard', action: 'saveBrandKit', nonce_code: (window.ppsgenAjax && ppsgenAjax.nonce) || '' };
      $form.serializeArray().forEach((f) => (data[f.name] = f.value));
      $.post(ajaxurl, data)
        .done((res) => {
          const ok = res && res.success;
          if ($.fn.ppsgenShowPopupNotice) {
            $().ppsgenShowPopupNotice({ status: ok ? 'success' : 'error', msg: ok ? res.data.message : t('error', 'Something went wrong. Try again.') });
          }
        })
        .always(() => $b.prop('disabled', false));
    });

    paint();
  });
})(window.jQuery);
