// Template chooser (popups, forms, email templates; CES 2.3.0): search + filters on a sticky bar, a click opens the
// template large with its name ready (Enter creates, arrows browse, Esc closes), a double click creates at once.
// Locked PRO templates (no active licence) open the PRO offer instead.
jQuery(document).ready(function ($) {
  const $page = $('.ppsgenTpl');
  if (!$page.length) return;
  const proOfferPopup = $('#ppsgenTemplateProOfferPopup');
  const $modal = $('#ppsgenTplModal');
  const $form = $('#ppsgenTemplateAdd');
  const $name = $('#template_name');
  const $code = $('#template_code');
  const $submit = $('#template_submit');
  const $error = $modal.find('.ppsgenTplModalError');
  const $search = $('#ppsgenTplSearch');
  let current = null; // the card shown in the dialog
  let lastFocus = null;
  let busy = false;

  // The bar sticks right under the CES top bar (its height differs with the WP admin bar and screen width)
  function stickyTop() {
    const bar = document.querySelector('.ppsgenTopBarWrapper');
    const top = bar && getComputedStyle(bar).position === 'sticky' ? bar.getBoundingClientRect().bottom : document.getElementById('wpadminbar') ? 32 : 0;
    $page[0].style.setProperty('--ppsgen-tpl-sticky', Math.max(0, Math.round(top)) + 'px');
  }
  stickyTop();
  $(window).on('resize', stickyTop);

  // ---- PRO offer: the one PRO window with the clicked template as its picture (CES 2.3.0); the older dialog stays
  // only as a fallback ----
  function openProOfferPopup($card) {
    const $shot = $card && $card.length ? $card.find('.ppsgenTemplatePreview img').first() : $();
    if (window.ppsgenProOffer) {
      const type = String(new URLSearchParams(window.location.search).get('template_type') || 'popup');
      const tool = type === 'form' ? 'forms' : type === 'popup' ? 'popups' : 'emails';
      const name = $card && $card.length ? $card.data('name') || $card.find('.ppsgenTemplateTitle').first().text() : '';
      const previewHtml = $shot.length ? $('<div>').append($('<img>').attr({ src: $shot.attr('src'), alt: $shot.attr('alt') || '' })).html() : '';
      window.ppsgenProOffer.open({ feature: 'templates', tool: tool, previewHtml: previewHtml, caption: String(name || ''), screen: 'templates' });
      return;
    }
    const $figure = proOfferPopup.find('.ppsgenTemplateProOfferPopupPreview');
    const $img = $card && $card.length ? $card.find('.ppsgenTemplatePreview img').first() : $();
    if ($img.length) {
      $figure.find('img').attr({ src: $img.attr('src'), alt: $img.attr('alt') || '' });
      $figure.find('figcaption').text($card.data('name') || $card.find('.ppsgenTemplateTitle').first().text());
      $figure.prop('hidden', false);
    } else {
      $figure.prop('hidden', true);
    }
    proOfferPopup.fadeIn(180);
  }
  function closeProOfferPopup() {
    proOfferPopup.fadeOut(180);
  }
  proOfferPopup.on('click', '.ppsgenTemplateProOfferPopupClose, .ppsgenTemplateProOfferPopupBackdrop, [data-action="dismiss"]', function (e) {
    e.preventDefault();
    closeProOfferPopup();
  });
  proOfferPopup.on('click', '[data-action="activate"]', function (e) {
    e.preventDefault();
    const url = proOfferPopup.data('offer-url') || 'https://supsystic.com/plugins/wordpress-popup-plugin/?utm_source=ces_plugin&utm_medium=feature&utm_campaign=templates_pro';
    window.open(url, '_blank', 'noopener,noreferrer');
  });

  // ---- search + filters ----
  let activeTag = 'all';
  function applyFilters() {
    const words = String($search.val() || '')
      .toLowerCase()
      .split(/\s+/)
      .filter(Boolean);
    $('.ppsgenTemplateCard').each(function () {
      const $c = $(this);
      const tags = String($c.data('tags') || '')
        .split(',')
        .map(function (t) {
          return t.trim();
        });
      const hay = (String($c.data('name') || '') + ' ' + tags.join(' ')).toLowerCase();
      const ok = (activeTag === 'all' || tags.includes(activeTag)) && words.every(function (w) {
        return hay.indexOf(w) !== -1;
      });
      $c.toggle(ok);
    });
    $('.ppsgenTemplateEmpty').toggle(!$('.ppsgenTemplateCard:visible').length);
  }
  $('.ppsgenFilterBtn').on('click', function () {
    activeTag = $(this).data('tag');
    $('.ppsgenFilterBtn').removeClass('active');
    $(this).addClass('active');
    applyFilters();
  });
  $search.on('input', applyFilters);

  // ---- the create dialog ----
  function visibleCards() {
    return $('.ppsgenTemplateCard:visible');
  }
  function show($card) {
    current = $card;
    $('.templateActive').removeClass('templateActive');
    $card.addClass('templateActive');
    const name = String($card.data('name') || $card.find('.ppsgenTemplateTitle').text()).trim();
    const $img = $card.find('.ppsgenTemplatePreview img');
    $modal.find('.ppsgenTplModalShot img').attr({ src: $img.attr('src'), alt: name });
    $modal.find('.ppsgenTplModalShot').scrollTop(0);
    $modal.find('.ppsgenTplModalTitle').text(name);
    const $tags = $modal.find('.ppsgenTplModalTags').empty();
    String($card.data('shown-tags') || '')
      .split('|')
      .filter(Boolean)
      .forEach(function (t) {
        $('<li>').text(t).appendTo($tags);
      });
    $code.val($card.data('code'));
    $name.val(name);
    $error.prop('hidden', true).text('');
    const $all = visibleCards();
    $modal.find('.ppsgenTplModalNav').prop('disabled', $all.length < 2);
  }
  function open($card) {
    if ($card.hasClass('ppsgenProInactive')) {
      openProOfferPopup($card);
      return;
    }
    lastFocus = document.activeElement;
    show($card);
    $modal.prop('hidden', false);
    $('body').addClass('ppsgenTplModalOpen');
    window.requestAnimationFrame(function () {
      $modal.addClass('ppsgenTplModalOn');
      $name.trigger('focus').trigger('select');
    });
  }
  function close() {
    if (busy) return;
    $modal.removeClass('ppsgenTplModalOn');
    $('body').removeClass('ppsgenTplModalOpen');
    setTimeout(function () {
      if (!$modal.hasClass('ppsgenTplModalOn')) $modal.prop('hidden', true);
    }, 180);
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }
  function step(dir) {
    if (!current || busy) return;
    const $all = visibleCards().not('.ppsgenProInactive');
    if ($all.length < 2) return;
    let i = $all.index(current);
    i = (i + dir + $all.length) % $all.length;
    show($all.eq(i));
    $name.trigger('focus').trigger('select');
  }

  $(document).on('click', '.ppsgenTemplateCard', function () {
    open($(this));
  });
  $(document).on('keydown', '.ppsgenTemplateCard', function (e) {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      open($(this));
    }
  });
  // Double click: create right away with the template's own name
  $(document).on('dblclick', '.ppsgenTemplateCard', function () {
    if ($(this).hasClass('ppsgenProInactive')) return;
    if ($modal.prop('hidden')) open($(this));
    $form.trigger('submit');
  });
  $modal.on('click', '[data-tpl-close]', function (e) {
    e.preventDefault();
    close();
  });
  $modal.on('click', '[data-tpl-step]', function (e) {
    e.preventDefault();
    step(parseInt($(this).data('tpl-step'), 10) || 1);
  });
  $(document).on('keydown', function (e) {
    if ($modal.prop('hidden')) return;
    if (e.key === 'Escape') {
      e.preventDefault();
      close();
    } else if ((e.key === 'ArrowLeft' || e.key === 'ArrowRight') && (e.target !== $name[0] || ($name[0].selectionStart === 0 && $name[0].selectionEnd === String($name.val()).length))) {
      // In the name field the arrows move the cursor; with the whole name selected (as opened) they browse
      e.preventDefault();
      step(e.key === 'ArrowLeft' ? -1 : 1);
    } else if (e.key === 'Tab') {
      // Keep the focus inside the dialog
      const $f = $modal.find('button:not([disabled]), input:not([type=hidden])').filter(':visible');
      if (!$f.length) return;
      const first = $f.first()[0];
      const last = $f.last()[0];
      if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
      }
    }
  });

  function fail(msg) {
    busy = false;
    $submit.prop('disabled', false).removeClass('ppsgenTplBusy');
    $error.text(msg || ($submit.data('error') || ppsgenT('Something went wrong. Please try again.'))).prop('hidden', false);
  }

  $form.on('submit', function (e) {
    e.preventDefault();
    if (busy) return false;
    if (current && current.hasClass('ppsgenProInactive')) {
      openProOfferPopup(current);
      return false;
    }
    if (!String($name.val() || '').trim()) {
      $name.val(current ? String(current.data('name') || '') : '');
    }
    busy = true;
    $error.prop('hidden', true);
    $submit.prop('disabled', true).addClass('ppsgenTplBusy');
    const formData = new FormData($form[0]);
    formData.append('mod', 'template');
    formData.append('action', 'templateAddSubmit');
    formData.append('nonce_code', ppsgenAjax.nonce);
    $.ajax({
      url: ajaxurl,
      method: 'POST',
      data: formData,
      contentType: false,
      processData: false,
    })
      .done(function (response) {
        if (response && response.success) {
          // Straight into the editor of the new item
          const url = response.data && response.data.redirect ? response.data.redirect : '';
          if (url) {
            location.href = url;
          } else {
            location.reload();
          }
          return;
        }
        const msg = response && response.data && response.data.message ? response.data.message : '';
        if (response && response.data && response.data.show_pro_popup) {
          busy = false;
          $submit.prop('disabled', false).removeClass('ppsgenTplBusy');
          close();
          openProOfferPopup(current);
          return;
        }
        fail(msg);
      })
      .fail(function () {
        fail('');
      });
    return false;
  });

  // Links from Home and Plays (CES 2.3.0): ?tag=PRO opens the PRO templates, ?code=… opens that template
  const params = new URLSearchParams(window.location.search);
  const wantTag = params.get('tag');
  if (wantTag) {
    activeTag = wantTag;
    $('.ppsgenFilterBtn')
      .removeClass('active')
      .filter(function () {
        return String($(this).data('tag')) === wantTag;
      })
      .addClass('active');
    applyFilters();
  }
  const wantCode = params.get('code');
  if (wantCode) {
    const $card = $('.ppsgenTemplateCard')
      .filter(function () {
        return String($(this).data('code')) === wantCode;
      })
      .first();
    if ($card.length) {
      $card[0].scrollIntoView({ block: 'center' });
      open($card);
    }
  }
});
