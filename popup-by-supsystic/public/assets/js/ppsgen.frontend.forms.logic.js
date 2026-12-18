// Form conditional logic and the rating field (Free since the Free-to-PRO review)
// Rules: window['ppsgenFormDataConditionaLogic' + formId] = {logic_data, hidden_fields, user_logged_in, user_lang}.
// - Show / Hide: a class (ppsgen-cl-hidden), so screen rules and the "sent" state of the form are left alone. A hidden
//   field is not required while hidden (the browser check and the form's own check skip it; the server does the same).
// - Set / Add / Subtract value and an immediate redirect run once when a rule starts to hold, not on every key press.
// - "After Submit" redirect: kept on the form (data after-submit-redirect) and used by ppsgen.frontend.forms.js.
// - Works for forms drawn later (popups): every form is set up once, on load and when a popup opens.
(function (jQuery) {
  'use strict';
  window.ppsgenFormDataConditionalLogicUserLoggedIn = window.ppsgenFormDataConditionalLogicUserLoggedIn || '';
  window.ppsgenFormDataConditionalLogicUserLang = window.ppsgenFormDataConditionalLogicUserLang || '';

  var HIDDEN = 'ppsgen-cl-hidden';

  function dataFor(formId) {
    var d = window['ppsgenFormDataConditionaLogic' + formId];
    if (!d || typeof d !== 'object') return null;
    var logic = d.logic_data;
    if (typeof logic === 'string') {
      try {
        logic = JSON.parse(logic);
      } catch (e) {
        logic = [];
      }
    }
    return {
      logic_data: Array.isArray(logic) ? logic : [],
      hidden_fields: Array.isArray(d.hidden_fields) ? d.hidden_fields : [],
      user_logged_in: d.user_logged_in,
      user_lang: d.user_lang,
    };
  }

  function setup(form) {
    var jQueryform = jQuery(form);
    if (jQueryform.data('ppsgenClReady')) return;
    var clData = dataFor(jQueryform.data('form-id'));
    if (!clData) return;
    if (clData.user_logged_in) window.ppsgenFormDataConditionalLogicUserLoggedIn = clData.user_logged_in;
    if (clData.user_lang) window.ppsgenFormDataConditionalLogicUserLang = clData.user_lang;
    if (!clData.logic_data.length && !clData.hidden_fields.length) return;
    jQueryform.data('ppsgenClReady', true);
    jQueryform.data('ppsgenClState', {});
    jQueryform.on('change input', 'input, select, textarea', function () {
      apply(jQueryform, clData);
    });
    apply(jQueryform, clData);
  }

  function setupAll() {
    jQuery('.ppsgenForm').each(function () {
      setup(this);
    });
  }

  function containerOf(jQueryform, fieldKey) {
    return jQueryform.find('[data-fkey="' + fieldKey + '"]').first().closest('.ppsgen-form-field-container');
  }

  // A hidden field is not required: the attributes go back when it shows again
  function setHidden(jQuerycontainer, hide) {
    if (!jQuerycontainer.length) return;
    jQuerycontainer.toggleClass(HIDDEN, !!hide);
    jQuerycontainer.find('input, select, textarea').each(function () {
      var el = this;
      if (hide) {
        if (el.hasAttribute('required')) {
          el.setAttribute('data-ppsgen-cl-required', el.getAttribute('required'));
          el.removeAttribute('required');
        }
        if (el.getAttribute('data-set-required') === 'true') {
          el.setAttribute('data-ppsgen-cl-setreq', 'true');
          el.removeAttribute('data-set-required');
        }
      } else {
        if (el.hasAttribute('data-ppsgen-cl-required')) {
          el.setAttribute('required', el.getAttribute('data-ppsgen-cl-required'));
          el.removeAttribute('data-ppsgen-cl-required');
        }
        if (el.hasAttribute('data-ppsgen-cl-setreq')) {
          el.setAttribute('data-set-required', 'true');
          el.removeAttribute('data-ppsgen-cl-setreq');
        }
      }
    });
  }

  function apply(jQueryform, clData) {
    var state = jQueryform.data('ppsgenClState') || {};
    var hide = {};
    var redirectNow = null;
    var afterSubmitRedirect = null;
    // up to 3 passes: a value set by one rule may make another rule hold
    for (var pass = 0; pass < 3; pass++) {
      var changed = false;
      hide = {};
      afterSubmitRedirect = null;
      jQuery.each(clData.hidden_fields, function (i, fieldKey) {
        hide[fieldKey] = true;
      });
      jQuery.each(clData.logic_data, function (i, logic) {
        if (!logic || !Array.isArray(logic.actions)) return;
        var met = evaluateConditions(jQueryform, Array.isArray(logic.conditions) ? logic.conditions : []);
        var started = met && !state[i];
        state[i] = met;
        if (!met) return;
        jQuery.each(logic.actions, function (j, act) {
          if (!act) return;
          if (act.type === 'field') {
            var el = jQueryform.find('[data-fkey="' + act.subType + '"]');
            switch (act.operator) {
              case 'Show':
                delete hide[act.subType];
                break;
              case 'Hide':
                hide[act.subType] = true;
                break;
              case 'Set Value':
                if (started) {
                  setFieldValue(el, act.value);
                  changed = true;
                }
                break;
              case 'Add Value':
              case 'Subtract Value':
                if (started) {
                  setFieldValue(el, addValue(getFieldValue(el), act.value, act.operator === 'Subtract Value' ? -1 : 1));
                  changed = true;
                }
                break;
            }
          } else if (act.type === 'redirect' && act.value) {
            if (act.afterSubmit) {
              afterSubmitRedirect = act.value;
            } else if (started) {
              redirectNow = act.value;
            }
          }
        });
      });
      if (!changed) break;
    }
    jQueryform.data('ppsgenClState', state);
    jQueryform.find('.ppsgen-form-field-container').each(function () {
      var jQuerycontainer = jQuery(this);
      var key = jQuerycontainer.find('[data-fkey]').first().attr('data-fkey');
      var shouldHide = !!(key && hide[key]);
      if (shouldHide !== jQuerycontainer.hasClass(HIDDEN)) setHidden(jQuerycontainer, shouldHide);
    });
    if (afterSubmitRedirect) {
      jQueryform.data('after-submit-redirect', afterSubmitRedirect);
    } else {
      jQueryform.removeData('after-submit-redirect');
    }
    if (redirectNow) window.location.href = redirectNow;
  }

  function num(v) {
    var n = parseFloat(v);
    return isNaN(n) ? null : n;
  }
  function addValue(current, delta, sign) {
    if (Array.isArray(current)) current = current.join(', ');
    var a = String(current === undefined || current === null ? '' : current).trim() === '' ? 0 : num(current);
    var b = num(delta);
    if (a !== null && b !== null && !isNaN(Number(String(delta).trim()))) {
      var r = a + sign * b;
      return String(Math.round(r * 1e10) / 1e10);
    }
    return sign > 0 ? (String(current) + ' ' + delta).trim() : current;
  }
  function getFieldValue(el) {
    if (el.is(':radio')) {
      return el.filter(':checked').val() || '';
    } else if (el.is(':checkbox')) {
      return el
        .filter(':checked')
        .map(function () {
          return jQuery(this).val();
        })
        .get();
    } else {
      var v = el.val();
      return v === undefined || v === null ? '' : v;
    }
  }
  function setFieldValue(el, value) {
    if (el.is(':radio')) {
      el.filter(function () {
        return this.value === String(value);
      }).prop('checked', true);
    } else if (el.is(':checkbox')) {
      if (Array.isArray(value)) {
        el.each(function () {
          jQuery(this).prop('checked', value.includes(jQuery(this).val()));
        });
      } else {
        var one = el.filter(function () {
          return this.value === String(value);
        });
        if (one.length) one.prop('checked', true);
        else el.prop('checked', !!value);
      }
    } else {
      el.val(value);
    }
  }
  function evaluateConditions(jQueryform, conditions) {
    if (!conditions.length) return true;
    var met = checkCondition(jQueryform, conditions[0]);
    for (var i = 1; i < conditions.length; i++) {
      var nextMet = checkCondition(jQueryform, conditions[i]);
      var op = conditions[i].operator_between || 'AND';
      if (op === 'OR') {
        met = met || nextMet;
      } else {
        met = met && nextMet;
      }
    }
    return met;
  }
  function checkCondition(jQueryform, cond) {
    if (!cond) return false;
    var want = cond.value === undefined || cond.value === null ? '' : String(cond.value);
    if (cond.type === 'field') {
      var el = jQueryform.find('[data-fkey="' + cond.subType + '"]');
      var val = getFieldValue(el);
      if (Array.isArray(val)) {
        switch (cond.operator) {
          case 'Equal':
            return val.includes(want);
          case 'Not Equal':
            return !val.includes(want);
          case 'Like':
            return val.some((v) => String(v).indexOf(want) > -1);
          case 'More':
            return val.some((v) => parseFloat(v) > parseFloat(want));
          case 'Less':
            return val.some((v) => parseFloat(v) < parseFloat(want));
          default:
            return false;
        }
      }
      val = String(val);
      switch (cond.operator) {
        case 'Equal':
          return val === want;
        case 'Not Equal':
          return val !== want;
        case 'Like':
          return val.indexOf(want) > -1;
        case 'More':
          return parseFloat(val) > parseFloat(want);
        case 'Less':
          return parseFloat(val) < parseFloat(want);
        default:
          return false;
      }
    } else if (cond.type === 'user') {
      switch (cond.subType) {
        case 'Url':
          var currentUrl = window.location.href;
          switch (cond.operator) {
            case 'Equal':
              return currentUrl === want;
            case 'Not Equal':
              return currentUrl !== want;
            case 'Like':
              return currentUrl.indexOf(want) > -1;
            default:
              return false;
          }
        case 'Language':
          var currentLang = window.ppsgenFormDataConditionalLogicUserLang || '';
          switch (cond.operator) {
            case 'Equal':
              return currentLang === want;
            case 'Not Equal':
              return currentLang !== want;
            default:
              return false;
          }
        case 'Logged In':
          return !!window.ppsgenFormDataConditionalLogicUserLoggedIn;
        case 'Not Logged In':
          return !window.ppsgenFormDataConditionalLogicUserLoggedIn;
        default:
          return false;
      }
    }
    return false;
  }

  // for forms drawn by other scripts
  window.ppsgenFormsLogicInit = setupAll;
  jQuery(setupAll);
  jQuery(document).on('ppsgenPopupShowAction', function () {
    setTimeout(setupAll, 0);
  });
})(jQuery);

(function (jQuery) {
  jQuery('.ppsgen-form-input-rating-wrapper').each(function () {
    var wrapper = jQuery(this);
    var labels = wrapper.find('label');
    var inputs = wrapper.find('input[type=radio]');
    var icons = wrapper.find('i');
    function setActiveClass(index) {
      icons.each(function (i) {
        jQuery(this).toggleClass('ppsgen-form-input-rating-icon-active', i <= index);
      });
    }
    labels.on('mouseenter', function () {
      var i = labels.index(this);
      setActiveClass(i);
    });
    labels.on('mouseleave', function () {
      var checkedIndex = inputs.index(inputs.filter(':checked'));
      setActiveClass(checkedIndex);
    });
    labels.on('click', function () {
      var i = labels.index(this);
      inputs.prop('checked', false);
      inputs.eq(i).prop('checked', true);
      setActiveClass(i);
      inputs.eq(i).trigger('change');
    });
    var checkedIndex = inputs.index(inputs.filter(':checked'));
    setActiveClass(checkedIndex);
  });
})(jQuery);
