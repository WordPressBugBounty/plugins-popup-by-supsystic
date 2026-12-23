// CES 2.3.0 analytics events (Settings › Popups › Analytics events): to Google Tag Manager (dataLayer) when a GTM
// container is on the page, else to GA4 (gtag); and to the Meta Pixel (fbq). CES loads no tracking script itself.
window.ppsgenTrack = window.ppsgenTrack || function (event, data) {
  if (!window.ppsgenAnalytics) return;
  const params = Object.assign({}, data || {});
  try {
    if (window.google_tag_manager && Array.isArray(window.dataLayer)) {
      window.dataLayer.push(Object.assign({ event: event }, params));
    } else if (typeof window.gtag === 'function') {
      window.gtag('event', event, params);
    }
  } catch (e) {}
  try {
    if (typeof window.fbq === 'function') window.fbq('trackCustom', event, params);
  } catch (e) {}
};

// CES 2.3.0 unique coupon (works with WooCommerce): {{coupon.code}} in a popup or form is "••••••" until the form is
// sent, then the visitor's own code (a click copies it)
window.ppsgenCoupons = window.ppsgenCoupons || {
  mask: function (root) {
    root = root || document.body;
    if (!root || !document.createTreeWalker) return;
    const re = /\{\{\s*coupon\.code(?:\|[^}]*)?\s*\}\}/;
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, { acceptNode: (n) => (n.nodeValue.indexOf('coupon.code') !== -1 && re.test(n.nodeValue) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP) });
    const nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach((node) => {
      const parts = node.nodeValue.split(/(\{\{\s*coupon\.code(?:\|[^}]*)?\s*\}\})/);
      const frag = document.createDocumentFragment();
      parts.forEach((part) => {
        if (re.test(part)) {
          const span = document.createElement('span');
          span.className = 'ces-coupon-code';
          span.textContent = '••••••';
          span.title = '';
          frag.appendChild(span);
        } else if (part) frag.appendChild(document.createTextNode(part));
      });
      node.parentNode.replaceChild(frag, node);
    });
  },
  // the code as a real coupon in the popup's own colour (its button): large on a dashed box, Copy, Valid until
  fill: function (scope, code, until) {
    if (!code) return;
    const L = window.ppsgenFrontendAjax || {};
    const $s = jQuery(scope);
    const btn = $s.find('button[type="submit"], .ppsgen-popup-field button').get(0);
    let brand = btn ? getComputedStyle(btn).backgroundColor : '';
    if (/rgba\(\s*0,\s*0,\s*0,\s*0\s*\)|transparent/.test(brand)) brand = '';
    const lum = (c) => {
      const m = String(c).match(/\d+(\.\d+)?/g);
      if (!m) return 0;
      const v = m.slice(0, 3).map((x) => {
        x = x / 255;
        return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4);
      });
      return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2];
    };
    $s.find('.ces-coupon-code').each(function () {
      if (this.closest('.ces-coupon')) return;
      const box = document.createElement('span');
      box.className = 'ces-coupon' + (this.closest('.ces-rb-code') ? ' ces-coupon-inblock' : '');
      if (brand) {
        box.style.setProperty('--ces-coupon', brand);
        box.style.setProperty('--ces-coupon-on', lum(brand) > 0.45 ? '#111827' : '#ffffff');
      }
      const c = document.createElement('span');
      c.className = 'ces-coupon-code ces-coupon-ready';
      c.textContent = code;
      const copy = document.createElement('button');
      copy.type = 'button';
      copy.className = 'ces-coupon-copy';
      copy.textContent = L.couponCopy || 'Copy';
      box.appendChild(c);
      box.appendChild(copy);
      if (until) {
        const u = document.createElement('span');
        u.className = 'ces-coupon-until';
        u.textContent = (L.couponUntil || 'Valid until %s').replace('%s', until);
        box.appendChild(u);
      }
      this.parentNode.replaceChild(box, this);
    });
  },
};
jQuery(function () {
  window.ppsgenCoupons.mask();
});
jQuery(document).on('click', '.ces-coupon-copy, .ces-coupon-ready', function (e) {
  e.preventDefault();
  const box = this.closest('.ces-coupon');
  const code = box ? (box.querySelector('.ces-coupon-code') || {}).textContent : jQuery(this).text();
  const done = () => {
    const b = box ? box.querySelector('.ces-coupon-copy') : null;
    if (!b) return;
    const L = window.ppsgenFrontendAjax || {};
    b.textContent = L.couponCopied || 'Copied ✓';
    b.classList.add('ces-coupon-copied');
    setTimeout(() => {
      b.textContent = L.couponCopy || 'Copy';
      b.classList.remove('ces-coupon-copied');
    }, 1800);
  };
  try {
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(code).then(done, done);
    else {
      const t = document.createElement('textarea');
      t.value = code;
      document.body.appendChild(t);
      t.select();
      document.execCommand('copy');
      document.body.removeChild(t);
      done();
    }
  } catch (err) {
    done();
  }
});

function ppsgenOnloadCallback() {
  if (window.ppsgenRecaptchaCallbacks) {
    window.ppsgenRecaptchaCallbacks.forEach(function (cb) {
      cb();
    });
  }
}

window.ppsgenFormController = 'form';

window.ppsgenHandleFormSubmit = function (form) {
  const $form = jQuery(form);
  const submitBtn = $form.find('button[type="submit"]');
  const formVarName = $form.data('form-var');
  const formDataObj = window[formVarName];

  if (!formDataObj || !formDataObj.nonce_code || !formDataObj.form_id) return;
  // one send at a time (Enter pressed twice, a double click)
  if (form.dataset.ppsgenSending) return false;

  let valid = true;
  $form.find('.ppsgen-form-inputError').remove();
  const handled = {};
  $form.find('input[type="checkbox"][data-set-required="true"]').each(function () {
    // a field the form's Conditional Logic hides is not required
    if (jQuery(this).closest('.ppsgen-cl-hidden').length) return;
    const name = jQuery(this).attr('name');
    if (handled[name]) return;
    handled[name] = true;
    const $group = $form.find('input[name="' + name + '"]');
    const isChecked = $group.is(':checked');
    if (!isChecked) {
      valid = false;
      const $wrapper = $group.first().closest('.ppsgen-form-input-wrapper');
      if ($wrapper.length) {
        $wrapper.append('<div class="ppsgen-form-inputError">' + ppsgenFrontendAjax.cfvNotices.required + '</div>');
      }
    }
  });
  $form.find('select[data-set-required="true"]').each(function () {
    const $select = jQuery(this);
    if ($select.closest('.ppsgen-cl-hidden').length) return;
    const name = $select.attr('name');
    if (handled[name]) return;
    handled[name] = true;
    const val = $select.val();
    if (!val || val === '' || val.length == 0) {
      valid = false;
      const $wrapper = $select.closest('.ppsgen-form-input-wrapper');
      if ($wrapper.length) {
        $wrapper.append('<div class="ppsgen-form-inputError">' + ppsgenFrontendAjax.cfvNotices.required + '</div>');
      }
    }
  });
  if (!valid) return false;

  // server messages come escaped (esc_html): shown as HTML, as before; our own words as text
  const say = (text, near, isHtml) => {
    if (!text) return;
    let $wrap = near && near.length ? near.closest('.ppsgen-form-input-wrapper') : jQuery();
    if (!$wrap.length) $wrap = submitBtn.closest('.ppsgen-form-input-wrapper');
    if (!$wrap.length) $wrap = submitBtn.parent();
    const $e = jQuery('<div class="ppsgen-form-inputError" role="alert"></div>');
    if (isHtml) $e.html(text);
    else $e.text(text);
    $wrap.append($e);
  };
  const captcha = window.ppsgenCaptcha && window.ppsgenCaptcha.has(form) ? window.ppsgenCaptcha : null;
  const $capBox = $form.find('.ppsgen-cap').first();

  const send = (again) => {
    const formData = new FormData(form);
    formData.append('plugin', ppsgenFrontendAjax.prefix);
    formData.append('mod', window.ppsgenFormController);
    formData.append('action', 'frontendFormSubmit');
    formData.append('nonce_code', formDataObj.nonce_code);
    formData.append('form_id', formDataObj.form_id);
    // CES 2.3.0: the popup the form is sent from (sales per popup)
    const inPopup = $form.closest('.ppsgenPopup');
    if (inPopup.length && inPopup.data('popup-id')) formData.append('ppsgen_popup_id', inPopup.data('popup-id'));
    // CES 2.3.0 back in stock / price drop: the product of this page (a form set to remember it keeps it)
    const pageProduct = document.body && /(?:^|\s)single-product(?:\s|$)/.test(document.body.className) ? (document.body.className.match(/(?:^|\s)postid-(\d+)/) || [])[1] : '';
    if (pageProduct) formData.append('ppsgen_page_product', pageProduct);
    // CES 2.3.0 partial entries: this send replaces the partly filled row
    if (form.getAttribute('data-ces-partial') === '1' && window.ppsgenPartials) formData.append('ppsgen_partial_token', window.ppsgenPartials.token(formDataObj.form_id));
    // the page the form is on: Conditional Logic rules on the page address are checked on the server too
    if (window['ppsgenFormDataConditionaLogic' + formDataObj.form_id]) {
      formData.append('ppsgen_cl_url', window.location.href);
    }
    // CES 2.3.2, the statistics by page and source, and whether this visitor sent the form before
    if (window.ppsgenStats) {
      formData.append('ppsgen_page', window.location.href);
      formData.append('ppsgen_src', window.ppsgenStats.source());
      formData.append('ppsgen_ago', window.ppsgenStats.ago(window.ppsgenStats.last('f' + formDataObj.form_id, 'a', 'ppsgen_form_' + formDataObj.form_id + '_sent')));
    }
    const done = () => {
      delete form.dataset.ppsgenSending;
      submitBtn.prop('disabled', false);
      // an anti-spam token works once: a new one for the next send, whatever happened to this one
      if (captcha) captcha.reset(form);
    };

    jQuery
      .ajax({
        url: ppsgenFrontendAjax.url,
        method: 'POST',
        data: formData,
        contentType: false,
        processData: false,
        success: function (response) {
          // B247: an old nonce (a page from a cache): a fresh one, and the same send once more
          if (response && !response.success && response.data && response.data.stale_nonce && again !== true && window.ppsgenStats) {
            (window.ppsgenStats.fresh(true) || Promise.resolve()).then(() => send(true));
            return;
          }
          done();
          if (response && response.success) {
            // remembered in this browser for the "sent form X" display condition (CES 2.3.0)
            try {
              localStorage.setItem('ppsgen_form_' + formDataObj.form_id + '_sent', String(Date.now()));
            } catch (e) {}
            if (window.ppsgenStats) window.ppsgenStats.mark('f' + formDataObj.form_id, 'a');
            const popup = $form.closest('.ppsgenPopup');
            window.ppsgenTrack('ces_form_submit', { id: parseInt(formDataObj.form_id, 10) || formDataObj.form_id, name: String($form.attr('data-form-name') || ''), popup_id: popup.length ? popup.data('popup-id') || '' : '' });
            if (response.data && response.data.coupon) window.ppsgenCoupons.fill(popup.length ? popup : $form, response.data.coupon, response.data.coupon_until || '');
            form.dataset.ppsgenSent = '1';
            try {
              localStorage.removeItem('ppsgen_partial_' + formDataObj.form_id);
            } catch (e) {}
            // CES 2.3.0: the form was sent (the PRO content locker opens the rest of the post)
            jQuery(document).trigger('ppsgenFormSent', [formDataObj.form_id]);
            if (popup.length) {
              popup.trigger('ppsgenFormSuccess', formDataObj.form_id);
            }
            // a Conditional Logic "Redirect after submit" rule that holds wins over the form's own redirect
            let redirect = $form.data('after-submit-redirect') || response.data?.redirect || '';
            $form.find('.ppsgen-form-field-container').hide();
            $form.find('.ppsgenFormSubmitWrapper').fadeIn();
            const formTop = $form.offset().top;
            const formHeight = $form.outerHeight();
            const windowHeight = jQuery(window).height();
            const scrollTo = formTop - windowHeight / 2 + formHeight / 2;
            jQuery('html, body').animate(
              {
                scrollTop: scrollTo,
              },
              600
            );
            if (redirect) {
              setTimeout(() => {
                window.location.href = redirect;
              }, 2000);
            }
          } else {
            let errorFields = (response && response.data && response.data.fields_error) || {};
            let shown = 0;
            jQuery.each(errorFields, function (fieldName, errorText) {
              if (fieldName === 'submit') return;
              let $input = $form.find('[name*="[' + fieldName + ']"]');
              if ($input.length) {
                let $wrapper = $input.closest('.ppsgen-form-input-wrapper');
                if ($wrapper.length) {
                  $wrapper.append('<div class="ppsgen-form-inputError">' + errorText + '</div>');
                  shown++;
                }
              }
            });
            // a message for the form as a whole, when no field shows one
            if (!shown) say(errorFields.submit || (response && response.data && response.data.message) || '', null, true);
          }
        },
      })
      .fail(function () {
        done();
        say((window.ppsgenCaptchaCfg && window.ppsgenCaptchaCfg.msg && window.ppsgenCaptchaCfg.msg.network) || 'The form could not be sent. Check your connection and try again.', null);
      });
  };

  form.dataset.ppsgenSending = '1';
  submitBtn.prop('disabled', true);
  const begin = () => {
    const wait = window.ppsgenStats ? window.ppsgenStats.fresh() : null;
    if (wait) wait.then(send);
    else send();
  };
  if (!captcha) {
    begin();
    return false;
  }
  captcha.ensure(form).then(begin, (e) => {
    delete form.dataset.ppsgenSending;
    submitBtn.prop('disabled', false);
    captcha.reset(form);
    say((e && e.message) || '', $capBox);
  });
  return false;
};

jQuery(document).ready(function () {
  setTimeout(() => {
    jQuery('.ppsgenFormWrapper').fadeIn();
    ppsgenRecalcTooltips();
  }, 50);

  jQuery('.ppsgenForm').on('submit', function (e) {
    e.preventDefault();
    window.ppsgenHandleFormSubmit(this);
    return false;
  });
});

function ppsgenRecalcTooltips() {
  jQuery('.ppsgen-form-inputTooltipText').each(function () {
    const $tooltip = jQuery(this);
    const $container = $tooltip.closest('.ppsgen-form-field-container');
    const containerWidth = $container.innerWidth();
    const tooltipOffsetLeft = $tooltip.position().left;
    const availableWidth = containerWidth - tooltipOffsetLeft - 30;
    $tooltip.css('max-width', availableWidth + 'px');
  });
}

jQuery(document).on('ppsgenPopupShowAction', function () {
  setTimeout(() => {
    ppsgenRecalcTooltips();
  }, 100);
});

jQuery(document).ready(function () {
  ppsgenRecalcTooltips();
});

jQuery(window).on('resize', function () {
  ppsgenRecalcTooltips();
});

// CES 2.3.0 partial entries (PRO, forms with data-ces-partial="1"): what a visitor types is kept as they type (a
// "Partial" row in Submits, a typed email makes a contact tagged form-partial); the real send replaces the row
// (ppsgen_partial_token above, closePartialSubmit on the server). One token per form in this browser. Passwords and
// files are never sent.
window.ppsgenPartials = (function () {
  const key = (id) => 'ppsgen_partial_' + id;
  const token = (id) => {
    let t = '';
    try {
      t = localStorage.getItem(key(id)) || '';
    } catch (e) {}
    if (!/^[a-z0-9]{16,40}$/.test(t)) {
      t = (Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2)).replace(/[^a-z0-9]/g, '').slice(0, 32);
      try {
        localStorage.setItem(key(id), t);
      } catch (e) {}
    }
    return t;
  };
  const timers = {};
  const send = (form) => {
    const obj = window[jQuery(form).data('form-var')];
    if (!obj || !obj.nonce_code || !obj.form_id || form.dataset.ppsgenSent || form.dataset.ppsgenSending || !window.ppsgenFrontendAjax) return;
    const skip = {};
    jQuery(form)
      .find('input[type="password"], input[type="file"]')
      .each(function () {
        if (this.name) skip[this.name] = true;
      });
    const data = new FormData();
    data.append('plugin', ppsgenFrontendAjax.prefix);
    data.append('mod', 'form');
    data.append('action', 'frontendFormPartial');
    data.append('nonce_code', obj.nonce_code);
    data.append('form_id', obj.form_id);
    data.append('partial_token', token(obj.form_id));
    let typed = false;
    new FormData(form).forEach((value, name) => {
      if (skip[name] || !/^ppsgen_form\[/.test(name) || typeof value !== 'string') return;
      data.append(name, value);
      if (value.trim() !== '') typed = true;
    });
    if (!typed) return;
    fetch(ppsgenFrontendAjax.url, { method: 'POST', body: data, credentials: 'same-origin' }).catch(() => {});
  };
  jQuery(document).on('input change', 'form[data-ces-partial="1"] :input', function () {
    const form = this.form;
    if (!form || /^(password|file|submit|button)$/.test(this.type || '')) return;
    const id = form.getAttribute('data-form-id') || '0';
    clearTimeout(timers[id]);
    timers[id] = setTimeout(() => send(form), 1200);
  });
  return { token };
})();

// CES 2.3.2, the statistics of a form on a page: seen when the page opens, "started filling in" at the first touch of a
// field (both once per page view). Only the form's number is sent, nothing typed. A form inside a CES popup is counted
// with the popup (ppsgen.frontend.popups.js): seen when the popup is shown, started once per showing
(function () {
  const seen = {};
  const started = new WeakSet();
  const send = (form, action, extra) => {
    const own = window[form.getAttribute('data-form-var')] || {};
    if (!window.ppsgenStats || !own.form_id || !own.nonce_code) return;
    window.ppsgenStats.send(Object.assign({ mod: 'form', action: action, form_id: own.form_id, nonce_code: own.nonce_code }, extra));
  };
  const onSeen = (form) => {
    const id = (window[form.getAttribute('data-form-var')] || {}).form_id;
    if (!id || seen[id] || !window.ppsgenStats) return;
    seen[id] = true;
    send(form, 'frontendFormView', { ppsgen_ago: window.ppsgenStats.ago(window.ppsgenStats.last('f' + id, 'v')) });
    window.ppsgenStats.mark('f' + id, 'v');
  };
  jQuery(document).ready(() => {
    document.querySelectorAll('form.ppsgenForm').forEach((form) => {
      if (form.closest('.ppsgenPopup')) return;
      // in the text of a popup that still runs its Classic layout: when that popup opens
      if (form.closest('.ppsPopupShell') && 'IntersectionObserver' in window) {
        new IntersectionObserver((entries, observer) => {
          if (!entries.some((e) => e.isIntersecting)) return;
          observer.disconnect();
          onSeen(form);
        }).observe(form);
      } else {
        onSeen(form);
      }
    });
  });
  // the last field touched in each form: its name goes with a form that is left without sending, nothing typed
  const lastField = new Map();
  const fieldName = (target) => {
    const box = target.closest('.ppsgen-form-input-wrapper');
    const el = target.closest('[name^="ppsgen_form["]') || (box && box.querySelector('[name^="ppsgen_form["]'));
    return ((el && el.getAttribute('name').match(/^ppsgen_form\[([^\[\]]+)\]/)) || [])[1] || '';
  };
  window.addEventListener('pagehide', () => {
    lastField.forEach((name, form) => {
      const popup = form.closest('.ppsgenPopup[data-popup-id]');
      if (!form.dataset.ppsgenSent && !form.dataset.ppsgenSending) send(form, 'frontendFormLeave', Object.assign({ ppsgen_field: name }, popup && { ppsgen_popup_id: popup.dataset.popupId }));
    });
    lastField.clear();
  });
  const onField = (e) => {
    const form = window.ppsgenStats ? window.ppsgenStats.fieldOf(e) : null;
    if (!form) return;
    const name = e.type === 'submit' ? '' : fieldName(e.target);
    if (name) lastField.set(form, name);
    if (started.has(form) || form.closest('.ppsgenPopup')) return;
    started.add(form);
    send(form, 'frontendFormStart');
  };
  ['click', 'input', 'change', 'submit'].forEach((name) => document.addEventListener(name, onField, true));
})();
