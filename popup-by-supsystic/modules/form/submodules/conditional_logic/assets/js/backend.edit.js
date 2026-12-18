jQuery(document).ready(function (jQuery) {
  var clData = window.ppsgenFormDataConditionaLogic || { logic_data: [], hidden_fields: [], languages: {} };
  var fields = window.ppsgenFormBuilder.getCurrentFields();
  var valueFieldTypes = ['text', 'textarea', 'email', 'phone', 'number', 'hidden', 'password', 'select', 'radio', 'checkbox', 'file', 'datetime', 'date', 'month', 'week', 'time', 'url', 'range', 'color', 'rating', 'address', 'languages', 'countries'];
  var nonValueFieldTypes = ['title', 'description', 'empty', 'divider', 'submit', 'captcha'];
  var fieldOptionsConditions = {};
  var fieldOptionsActions = {};
  var fieldKeyToType = {};
  var fieldKeyToLabel = {};
  // CES 2.3.0: a field is named the way people see it (its label or placeholder: "Guests", "Your message"), not
  // "select - form_guests"; the slug only tells apart two fields with the same name. Option values stay the field keys.
  var clEscape = function (s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  };
  var clText = function (s, max) {
    s = jQuery('<div>').html(String(s || '')).text().replace(/\s+/g, ' ').trim();
    return s.length > max ? s.slice(0, max - 1).trim() + '\u2026' : s;
  };
  var clFieldName = function (key, field) {
    switch (field.field_type) {
      case 'title':
        return ppsgenTf('Heading: %s', clText(field.title_text, 40) || key);
      case 'description':
        return ppsgenTf('Text: %s', clText(field.html_description_text, 40) || key);
      case 'empty':
        return ppsgenT('Empty space');
      case 'divider':
        return ppsgenT('Divider');
      case 'submit':
        return field.submit_text ? ppsgenTf('Submit button: %s', clText(field.submit_text, 30)) : ppsgenT('Submit button');
      case 'captcha':
        return ppsgenT('Captcha');
    }
    var name = clText(field.label, 40) || clText(field.placeholder, 40) || clText(field.title, 40);
    if (!name) {
      var slug = String(field.field_slug || key).replace(/^form_/, '').replace(/_/g, ' ');
      name = slug.charAt(0).toUpperCase() + slug.slice(1);
    }
    return name;
  };
  // key → the name shown in the selects (HTML-escaped: the selects are built from strings)
  var clFieldLabels = function (all) {
    var labels = {};
    var count = {};
    jQuery.each(all, function (key, field) {
      if (!key || !field || !field.field_type) return;
      labels[key] = clFieldName(key, field);
      count[labels[key]] = (count[labels[key]] || 0) + 1;
    });
    jQuery.each(labels, function (key, label) {
      labels[key] = clEscape(count[label] > 1 ? label + ' (' + (all[key].field_slug || key) + ')' : label);
    });
    return labels;
  };
  var clLabels = clFieldLabels(fields);
  jQuery.each(fields, function (key, field) {
    if (!key || !field.field_type) return;
    fieldKeyToType[key] = field.field_type;
    var label = clLabels[key];
    fieldKeyToLabel[key] = label;
    if (valueFieldTypes.includes(field.field_type)) {
      fieldOptionsConditions[key] = label;
    }
    if (valueFieldTypes.includes(field.field_type) || nonValueFieldTypes.includes(field.field_type)) {
      fieldOptionsActions[key] = label;
    }
  });

  var jQueryhiddenSelect = jQuery('.ppsgenClHiddenFieldsSelect');
  jQuery.each(fieldOptionsActions, function (value, label) {
    jQueryhiddenSelect.append('<option value="' + value + '">' + label + '</option>');
  });
  var hiddenFields = clData.hidden_fields || [];
  jQueryhiddenSelect.val(hiddenFields);
  jQueryhiddenSelect.ppsgenselect();

  var conditionTemplate =
    '<div class="ppsgenClConditionRow">' +
    '<select class="ppsgenClTypeSelect"><option value="field">' + ppsgenT('Field') + '</option><option value="user">' + ppsgenT('User') + '</option></select>' +
    '<select class="ppsgenClSubTypeSelect"></select>' +
    '<select class="ppsgenClOperatorSelect"></select>' +
    '<input type="text" class="ppsgenClValueInput" style="display:none;">' +
    '<div class="ppsgenClDeleteRow dashicons dashicons-trash"></div>' +
    '</div>';

  var actionTemplate =
    '<div class="ppsgenClActionRow">' +
    '<select class="ppsgenClTypeSelect"><option value="field">' + ppsgenT('Field') + '</option><option value="redirect">' + ppsgenT('Redirect') + '</option></select>' +
    '<select class="ppsgenClSubTypeSelect"></select>' +
    '<select class="ppsgenClOperatorSelect"></select>' +
    '<input type="text" class="ppsgenClValueInput" style="display:none;">' +
    '<div class="ppsgenClDeleteRow dashicons dashicons-trash"></div>' +
    '</div>';

  var logicTemplate =
    '<div class="ppsgenClLogic">' +
    '<div class="ppsgenClConditions"><div class="ppsgenCffOptionContainerTitle">' + ppsgenT('Conditions') + '</div><div class="ppsgenClAddConditionBtn">' + ppsgenT('+ Add condition') + '</div><div class="ppsgenClConditionsWrapper"></div></div>' +
    '<div class="ppsgenClActions"><div class="ppsgenCffOptionContainerTitle">' + ppsgenT('Actions') + '</div><div class="ppsgenClAddActionBtn">' + ppsgenT('+ Add action') + '</div><div class="ppsgenClActionsWrapper"></div></div>' +
    '<div class="ppsgenClDeleteLogic dashicons dashicons-trash"></div>' +
    '</div>';

  var logicData = clData.logic_data || [];
  jQuery.each(logicData, function (i, logic) {
    addLogic(logic.conditions, logic.actions);
  });
  jQuery('.ppsgenClLogicDataInput').val(JSON.stringify(logicData));

  function addLogic(conditions = [], actions = []) {
    var jQuerylogic = jQuery(logicTemplate);
    var jQueryconditionsWrapper = jQuerylogic.find('.ppsgenClConditionsWrapper');
    var jQueryactionsWrapper = jQuerylogic.find('.ppsgenClActionsWrapper');

    jQuery.each(conditions, function (j, cond) {
      if (j > 0) {
        addOperatorBetween(jQueryconditionsWrapper, cond.operator_between || 'AND');
      }
      addCondition(jQueryconditionsWrapper, cond);
    });

    jQuery.each(actions, function (j, act) {
      addAction(jQueryactionsWrapper, act);
    });

    jQuery('.ppsgenClLogicsWrapper').append(jQuerylogic);
  }

  function addOperatorBetween(jQuerywrapper, value) {
    var jQueryoperator = jQuery('<select class="ppsgenClOperatorBetween"><option value="AND">' + ppsgenT('AND') + '</option><option value="OR">' + ppsgenT('OR') + '</option></select>');
    jQueryoperator.val(value);
    jQuerywrapper.append(jQueryoperator);
  }

  function addCondition(jQuerywrapper, cond = {}) {
    var jQueryrow = jQuery(conditionTemplate);
    var jQuerytypeSelect = jQueryrow.find('.ppsgenClTypeSelect');
    jQuerytypeSelect.val(cond.type || 'field');
    updateSubTypeAndOperator(jQueryrow, cond);
    jQuerywrapper.append(jQueryrow);
  }

  function addAction(jQuerywrapper, act = {}) {
    var jQueryrow = jQuery(actionTemplate);
    var jQuerytypeSelect = jQueryrow.find('.ppsgenClTypeSelect');
    jQuerytypeSelect.val(act.type || 'field');
    updateSubTypeAndOperator(jQueryrow, act);
    jQuerywrapper.append(jQueryrow);
  }

  function updateSubTypeAndOperator(jQueryrow, data = {}) {
    var type = jQueryrow.find('.ppsgenClTypeSelect').val();
    var jQuerysubType = jQueryrow.find('.ppsgenClSubTypeSelect');
    var jQueryoperator = jQueryrow.find('.ppsgenClOperatorSelect');
    var jQueryvalueInput = jQueryrow.find('.ppsgenClValueInput');

    jQuerysubType.empty().hide();
    jQueryoperator.empty().hide();
    jQueryvalueInput.hide();
    jQueryrow.find('.ppsgenClAfterSubmitWrapper').remove();
    jQueryrow.find('.ppsgenClLangSelect').remove();

    if (jQueryrow.hasClass('ppsgenClConditionRow')) {
      if (type === 'field') {
        jQuerysubType.show();
        jQuery.each(fieldOptionsConditions, function (value, label) {
          jQuerysubType.append('<option value="' + value + '">' + label + '</option>');
        });
        jQuerysubType.val(data.subType || '');
        // a new row starts on the first field (an empty choice was saved as null and the rule never ran)
        if (!jQuerysubType.val()) jQuerysubType.prop('selectedIndex', 0);
        jQueryoperator.show().append('<option value="Equal">' + ppsgenT('Equal') + '</option><option value="Not Equal">' + ppsgenT('Not Equal') + '</option><option value="Like">' + ppsgenT('Like') + '</option><option value="More">' + ppsgenT('More') + '</option><option value="Less">' + ppsgenT('Less') + '</option>');
        jQueryoperator.val(data.operator || 'Equal');
        jQueryvalueInput.show().val(data.value || '');
      } else if (type === 'user') {
        jQuerysubType.show();
        jQuerysubType.append('<option value="Url">' + ppsgenT('Url') + '</option><option value="Language">' + ppsgenT('Language') + '</option><option value="Logged In">' + ppsgenT('Logged In') + '</option><option value="Not Logged In">' + ppsgenT('Not Logged In') + '</option>');
        jQuerysubType.val(data.subType || 'Url');
        updateUserSubType(jQueryrow, data);
      }
    } else if (jQueryrow.hasClass('ppsgenClActionRow')) {
      if (type === 'field') {
        jQuerysubType.show();
        jQuery.each(fieldOptionsActions, function (value, label) {
          jQuerysubType.append('<option value="' + value + '">' + label + '</option>');
        });
        jQuerysubType.val(data.subType || '');
        if (!jQuerysubType.val()) jQuerysubType.prop('selectedIndex', 0);
        updateActionOperator(jQueryrow, data.operator);
      } else if (type === 'redirect') {
        jQuerysubType.hide();
        jQueryoperator.hide();
        jQueryvalueInput
          .show()
          .attr('placeholder', ppsgenT('Enter URL'))
          .val(data.value || '');
        var checkboxWrapper = '<div class="ppsgenClAfterSubmitWrapper"><input type="checkbox" class="ppsgenClAfterSubmit" ' + (data.afterSubmit ? 'checked' : '') + '> ' + ppsgenT('After Submit') + '</div>';
        jQueryvalueInput.after(checkboxWrapper);
      }
    }
  }

  function updateActionOperator(jQueryrow, currentOp = 'Show') {
    var selectedKey = jQueryrow.find('.ppsgenClSubTypeSelect').val();
    var selectedType = fieldKeyToType[selectedKey] || '';
    var isNonValue = nonValueFieldTypes.includes(selectedType);
    var jQueryoperator = jQueryrow.find('.ppsgenClOperatorSelect');
    var jQueryvalueInput = jQueryrow.find('.ppsgenClValueInput');
    jQueryoperator.empty().show();
    if (isNonValue) {
      jQueryoperator.append('<option value="Show">' + ppsgenT('Show') + '</option><option value="Hide">' + ppsgenT('Hide') + '</option>');
      jQueryoperator.val(['Show', 'Hide'].includes(currentOp) ? currentOp : 'Show');
      jQueryvalueInput.hide();
    } else {
      jQueryoperator.append('<option value="Show">' + ppsgenT('Show') + '</option><option value="Hide">' + ppsgenT('Hide') + '</option><option value="Set Value">' + ppsgenT('Set Value') + '</option><option value="Add Value">' + ppsgenT('Add Value') + '</option><option value="Subtract Value">' + ppsgenT('Subtract Value') + '</option>');
      jQueryoperator.val(currentOp);
      if (['Set Value', 'Add Value', 'Subtract Value'].includes(jQueryoperator.val())) {
        jQueryvalueInput.show();
      } else {
        jQueryvalueInput.hide();
      }
    }
  }

  function updateUserSubType(jQueryrow, data = {}) {
    var subType = jQueryrow.find('.ppsgenClSubTypeSelect').val();
    var jQueryoperator = jQueryrow.find('.ppsgenClOperatorSelect');
    var jQueryvalueInput = jQueryrow.find('.ppsgenClValueInput');

    jQueryoperator.empty().hide();
    jQueryvalueInput.hide();
    jQueryrow.find('.ppsgenClLangSelect').remove();

    if (subType === 'Url') {
      jQueryoperator.show().append('<option value="Equal">' + ppsgenT('Equal') + '</option><option value="Not Equal">' + ppsgenT('Not Equal') + '</option><option value="Like">' + ppsgenT('Like') + '</option>');
      jQueryoperator.val(data.operator || 'Equal');
      jQueryvalueInput.show().val(data.value || '');
    } else if (subType === 'Language') {
      jQueryoperator.show().append('<option value="Equal">' + ppsgenT('Equal') + '</option><option value="Not Equal">' + ppsgenT('Not Equal') + '</option>');
      jQueryoperator.val(data.operator || 'Equal');
      var jQuerylangSelect = jQuery('<select class="ppsgenClLangSelect"></select>');
      jQuery.each(clData.languages || {}, function (code, name) {
        jQuerylangSelect.append('<option value="' + code + '">' + name + '</option>');
      });
      jQuerylangSelect.val(data.value || '');
      jQueryoperator.after(jQuerylangSelect);
    } else if (subType === 'Logged In' || subType === 'Not Logged In') {
    }
  }

  jQuery(document).on('change', '.ppsgenClTypeSelect', function () {
    var jQueryrow = jQuery(this).closest('.ppsgenClConditionRow, .ppsgenClActionRow');
    updateSubTypeAndOperator(jQueryrow);
    saveLogicData();
  });

  jQuery(document).on('change', '.ppsgenClLangSelect', function () {
    saveLogicData();
  });

  jQuery(document).on('change', '.ppsgenClSubTypeSelect', function () {
    var jQueryrow = jQuery(this).closest('.ppsgenClConditionRow, .ppsgenClActionRow');
    var type = jQueryrow.find('.ppsgenClTypeSelect').val();
    if (type === 'user' && jQueryrow.hasClass('ppsgenClConditionRow')) {
      updateUserSubType(jQueryrow);
    } else if (type === 'field' && jQueryrow.hasClass('ppsgenClActionRow')) {
      var currentOp = jQueryrow.find('.ppsgenClOperatorSelect').val() || 'Show';
      updateActionOperator(jQueryrow, currentOp);
    }
    saveLogicData();
  });

  jQuery(document).on('change', '.ppsgenClOperatorSelect', function () {
    var jQueryrow = jQuery(this).closest('.ppsgenClActionRow');
    var op = jQuery(this).val();
    var jQueryvalueInput = jQueryrow.find('.ppsgenClValueInput');
    if (op === 'Set Value' || op === 'Add Value' || op === 'Subtract Value') {
      jQueryvalueInput.show();
    } else {
      jQueryvalueInput.hide();
    }
    saveLogicData();
  });

  jQuery(document).on('click', '.ppsgenClAddLogicBtn', function () {
    addLogic();
    saveLogicData();
  });

  jQuery(document).on('click', '.ppsgenClAddConditionBtn', function () {
    var jQuerywrapper = jQuery(this).closest('.ppsgenClConditions').find('.ppsgenClConditionsWrapper');
    if (jQuerywrapper.children('.ppsgenClConditionRow').length > 0) {
      addOperatorBetween(jQuerywrapper, 'AND');
    }
    addCondition(jQuerywrapper);
    saveLogicData();
  });

  jQuery(document).on('click', '.ppsgenClAddActionBtn', function () {
    var jQuerywrapper = jQuery(this).closest('.ppsgenClActions').find('.ppsgenClActionsWrapper');
    addAction(jQuerywrapper);
    saveLogicData();
  });

  jQuery(document).on('click', '.ppsgenClDeleteRow', function () {
    var jQueryrow = jQuery(this).closest('.ppsgenClConditionRow, .ppsgenClActionRow');
    var jQuerywrapper = jQueryrow.parent();
    var jQueryprevOperator = jQueryrow.prev('.ppsgenClOperatorBetween');
    if (jQueryprevOperator.length) {
      jQueryprevOperator.remove();
    }
    jQueryrow.remove();
    while (jQuerywrapper.children().first().hasClass('ppsgenClOperatorBetween')) {
      jQuerywrapper.children().first().remove();
    }
    saveLogicData();
  });

  jQuery(document).on('click', '.ppsgenClDeleteLogic', function () {
    jQuery(this).closest('.ppsgenClLogic').remove();
    saveLogicData();
  });

  jQuery(document).on('change input', '.ppsgenClOperatorSelect, .ppsgenClValueInput, .ppsgenClAfterSubmit, .ppsgenClOperatorBetween', function () {
    saveLogicData();
  });

  function saveLogicData() {
    var logics = [];
    jQuery('.ppsgenClLogic').each(function () {
      var logic = { conditions: [], actions: [] };
      var jQueryconditionsWrapper = jQuery(this).find('.ppsgenClConditionsWrapper');
      var prevOperator = null;
      jQueryconditionsWrapper.children().each(function () {
        if (jQuery(this).hasClass('ppsgenClOperatorBetween')) {
          prevOperator = jQuery(this).val();
        } else if (jQuery(this).hasClass('ppsgenClConditionRow')) {
          var cond = {
            type: jQuery(this).find('.ppsgenClTypeSelect').val(),
            subType: jQuery(this).find('.ppsgenClSubTypeSelect').val(),
            operator: jQuery(this).find('.ppsgenClOperatorSelect').val(),
            value: jQuery(this).find('.ppsgenClLangSelect').val() || jQuery(this).find('.ppsgenClValueInput').val(),
            operator_between: prevOperator,
          };
          logic.conditions.push(cond);
          prevOperator = null;
        }
      });
      jQuery(this)
        .find('.ppsgenClActionsWrapper .ppsgenClActionRow')
        .each(function () {
          var act = {
            type: jQuery(this).find('.ppsgenClTypeSelect').val(),
            subType: jQuery(this).find('.ppsgenClSubTypeSelect').val(),
            operator: jQuery(this).find('.ppsgenClOperatorSelect').val(),
            value: jQuery(this).find('.ppsgenClValueInput').val(),
            afterSubmit: jQuery(this).find('.ppsgenClAfterSubmit').is(':checked'),
          };
          logic.actions.push(act);
        });
      if (logic.conditions.length > 0 || logic.actions.length > 0) {
        logics.push(logic);
      }
    });
    jQuery('.ppsgenClLogicDataInput').val(JSON.stringify(logics));
  }

  function rebuildFieldSelects() {
    var fields = window.ppsgenFormBuilder.getCurrentFields();
    fieldOptionsConditions = {};
    fieldOptionsActions = {};
    fieldKeyToType = {};
    fieldKeyToLabel = {};
    var clLabels = clFieldLabels(fields);
    jQuery.each(fields, function (key, field) {
      if (!key || !field.field_type) return;
      fieldKeyToType[key] = field.field_type;
      var label = clLabels[key];
      fieldKeyToLabel[key] = label;
      if (valueFieldTypes.includes(field.field_type)) {
        fieldOptionsConditions[key] = label;
      }
      if (valueFieldTypes.includes(field.field_type) || nonValueFieldTypes.includes(field.field_type)) {
        fieldOptionsActions[key] = label;
      }
    });

    var jQueryhiddenSelect = jQuery('.ppsgenClHiddenFieldsSelect');
    var selected = jQueryhiddenSelect.val() || [];
    jQueryhiddenSelect.empty();
    jQuery.each(fieldOptionsActions, function (value, label) {
      jQueryhiddenSelect.append('<option value="' + value + '">' + label + '</option>');
    });
    var newSelected = selected.filter((val) => fieldOptionsActions[val]);
    jQueryhiddenSelect.val(newSelected);
    jQueryhiddenSelect.ppsgenselect();

    jQuery('.ppsgenClConditionRow').each(function () {
      var jQueryrow = jQuery(this);
      if (jQueryrow.find('.ppsgenClTypeSelect').val() === 'field') {
        var jQuerysubType = jQueryrow.find('.ppsgenClSubTypeSelect');
        var oldVal = jQuerysubType.val();
        jQuerysubType.empty();
        jQuery.each(fieldOptionsConditions, function (value, label) {
          jQuerysubType.append('<option value="' + value + '">' + label + '</option>');
        });
        if (fieldOptionsConditions[oldVal]) {
          jQuerysubType.val(oldVal);
        } else {
          var jQuerywrapper = jQueryrow.parent();
          var jQueryprevOperator = jQueryrow.prev('.ppsgenClOperatorBetween');
          if (jQueryprevOperator.length) {
            jQueryprevOperator.remove();
          }
          jQueryrow.remove();
          while (jQuerywrapper.children().first().hasClass('ppsgenClOperatorBetween')) {
            jQuerywrapper.children().first().remove();
          }
        }
      }
    });

    jQuery('.ppsgenClActionRow').each(function () {
      var jQueryrow = jQuery(this);
      if (jQueryrow.find('.ppsgenClTypeSelect').val() === 'field') {
        var jQuerysubType = jQueryrow.find('.ppsgenClSubTypeSelect');
        var oldVal = jQuerysubType.val();
        jQuerysubType.empty();
        jQuery.each(fieldOptionsActions, function (value, label) {
          jQuerysubType.append('<option value="' + value + '">' + label + '</option>');
        });
        if (fieldOptionsActions[oldVal]) {
          jQuerysubType.val(oldVal);
          var currentOp = jQueryrow.find('.ppsgenClOperatorSelect').val() || 'Show';
          updateActionOperator(jQueryrow, currentOp);
        } else {
          jQueryrow.remove();
        }
      }
    });

    saveLogicData();
  }

  jQuery(document).on('ppsgenFieldsChanged', rebuildFieldSelects);
});
