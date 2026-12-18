/**
 * "Classic layout" panel of the CES popup editor (popups moved from Classic Popup): keeps track of what changed,
 * saves it together with the editor's Save button (classicLayoutSave before the usual editPopup) and shows a live
 * preview rendered by the Classic runtime (classicLayoutPreview). Only changed keys are sent.
 */
(function ($) {
  'use strict';

  var C = window.ppsgenClassicEditor;
  if (!C) {
    return;
  }
  var T = C.i18n || {};
  var FRAME = 'ppsgenClassicEdPreviewFrame';
  var FULL_FRAME = 'ppsgenClassicEdFullFrame';
  var $panels = $();
  var initial = {};
  var changes = {};
  var codeEditors = {};
  var saving = false;
  var passThrough = false;
  var previewTimer = null;
  var $preview = null;
  var device = 'desktop';

  function snapshot(value) {
    return JSON.stringify(value === undefined ? null : value);
  }

  function rootOf(key) {
    return $panels.find('[data-cl-key="' + key + '"]').first();
  }

  // ---- values -------------------------------------------------------------------------------------------------------

  function editorValue(id) {
    var ed = window.tinymce ? window.tinymce.get(id) : null;
    var $wrap = $('#wp-' + id + '-wrap');
    var visual = ed && !ed.isHidden() && (!$wrap.length || $wrap.hasClass('tmce-active'));
    return visual && ed.initialized ? ed.getContent() : $('#' + id).val();
  }

  function read($root) {
    var key = $root.attr('data-cl-key');
    switch ($root.attr('data-cl-kind')) {
      case 'check':
        return $root.prop('checked') ? '1' : null;
      case 'radio': {
        var $checked = $root.find('input[type="radio"]:checked');
        return $checked.length ? $checked.val() : null;
      }
      case 'checks':
        return $root
          .find('input[type="checkbox"]:checked')
          .map(function () {
            return this.value;
          })
          .get();
      case 'editor':
        return editorValue($root.attr('id'));
      case 'code':
        return codeEditors[key] ? codeEditors[key].getValue() : $root.val();
      case 'fields':
        return fieldsValue($root);
      case 'attach':
        return attachValue($root);
      default:
        return $root.val();
    }
  }

  function remember($root) {
    initial[$root.attr('data-cl-key')] = snapshot(read($root));
  }

  function track($root) {
    var key = $root.attr('data-cl-key');
    if (!key) {
      return;
    }
    var value = read($root);
    if (snapshot(value) === initial[key]) {
      delete changes[key];
    } else {
      changes[key] = value;
    }
    if (window.ppsgenUnsavedGuard && typeof window.ppsgenUnsavedGuard.mark === 'function' && $.isEmptyObject(changes) === false) {
      window.ppsgenUnsavedGuard.mark($root[0]);
    }
    updateConditions();
    schedulePreview();
  }

  // ---- rows shown by other values (data-cl-if="tpl.key=a|b", "!tpl.key=a") -----------------------------------------

  function conditionValue(key) {
    var $root = rootOf(key);
    if (!$root.length) {
      return '';
    }
    if ($root.closest('.ppsgenClassicEdHidden').length) {
      return null;
    }
    var value = read($root);
    if (value === null || value === undefined) {
      return '';
    }
    return $.isArray(value) ? value.join(',') : String(value);
  }

  function testCondition(cond) {
    var negate = cond.charAt(0) === '!';
    if (negate) {
      cond = cond.slice(1);
    }
    var at = cond.indexOf('=');
    var value = conditionValue(cond.slice(0, at));
    if (value === null) {
      return false;
    }
    var hit = cond.slice(at + 1).split('|').indexOf(value) !== -1;
    return negate ? !hit : hit;
  }

  function updateConditions() {
    // Document order: a row that decides is always above the rows it shows
    $panels.find('[data-cl-if]').each(function () {
      var $el = $(this);
      $el.toggleClass('ppsgenClassicEdHidden', !testCondition($el.attr('data-cl-if')));
    });
  }

  // ---- fields editor (subscribe / registration fields) -------------------------------------------------------------

  function optionsToText(options) {
    return (options || [])
      .map(function (o) {
        return o.label && o.label !== o.name ? o.name + '|' + o.label : o.name;
      })
      .join('\n');
  }

  function textToOptions(text) {
    return String(text || '')
      .split(/\r?\n/)
      .map(function (line) {
        line = $.trim(line);
        if (!line) {
          return null;
        }
        var at = line.indexOf('|');
        return at === -1 ? { name: line, label: line } : { name: $.trim(line.slice(0, at)), label: $.trim(line.slice(at + 1)) };
      })
      .filter(Boolean);
  }

  function selectHtml(cls, options, value) {
    var $s = $('<select/>').addClass(cls);
    $.each(options, function (k, label) {
      $('<option/>').val(k).text(label).prop('selected', String(k) === String(value)).appendTo($s);
    });
    return $s;
  }

  function fieldRow(f, conf) {
    var isEmail = f.key === 'email';
    var $row = $('<div class="ppsgenClassicEdField"/>').attr('data-field-key', f.key);
    var $main = $('<div class="ppsgenClassicEdFieldMain"/>').appendTo($row);
    $('<button type="button" class="button-link ppsgenClassicEdFieldMove" data-dir="-1"><span class="dashicons dashicons-arrow-up-alt2"></span></button>').attr('title', T.up).appendTo($main);
    $('<button type="button" class="button-link ppsgenClassicEdFieldMove" data-dir="1"><span class="dashicons dashicons-arrow-down-alt2"></span></button>').attr('title', T.down).appendTo($main);
    $('<label class="ppsgenClassicEdFieldCheck"/>')
      .attr('title', isEmail ? T.emailAlways : T.on)
      .append($('<input type="checkbox" class="clfOn"/>').prop('checked', !!f.enb).prop('disabled', isEmail))
      .append(document.createTextNode(' ' + T.on))
      .appendTo($main);
    $('<input type="text" class="clfLabel"/>').val(f.label).attr({ placeholder: T.label, 'aria-label': T.label }).appendTo($main);
    $('<code class="ppsgenClassicEdFieldName"/>').text(f.key).attr('title', T.name).appendTo($main);
    $('<label class="ppsgenClassicEdFieldCheck"/>')
      .append($('<input type="checkbox" class="clfReq"/>').prop('checked', !!f.mandatory || isEmail).prop('disabled', isEmail))
      .append(document.createTextNode(' ' + T.required))
      .appendTo($main);
    if (C.isPro) {
      if (!isEmail) {
        selectHtml('clfType', conf.types, f.html).attr('aria-label', T.type).appendTo($main);
        $('<button type="button" class="button-link ppsgenClassicEdFieldRemove"><span class="dashicons dashicons-trash"></span></button>').attr('title', T.remove).appendTo($main);
      }
      var $more = $('<div class="ppsgenClassicEdFieldMore"/>').appendTo($row);
      $('<label/>').text(T.value + ' ').append($('<input type="text" class="clfValue"/>').val(f.value)).appendTo($more);
      $('<label/>').text(T.preset + ' ').append(selectHtml('clfPreset', C.presets || {}, f.set_preset)).appendTo($more);
      $('<label class="ppsgenClassicEdFieldOptions"/>').text(T.options).append($('<textarea rows="3" class="clfOptions"/>').val(optionsToText(f.options))).appendTo($more);
    }
    $row.data('field', f);
    return $row;
  }

  function buildFields($root) {
    var conf = (C.fields || {})[$root.attr('data-cl-key')] || { items: [], types: {} };
    var $list = $('<div class="ppsgenClassicEdFieldList"/>');
    (conf.items || []).forEach(function (f) {
      $list.append(fieldRow(f, conf));
    });
    $root.empty().append($list);
    if (C.isPro) {
      $('<button type="button" class="button ppsgenClassicEdFieldAdd"/>').text('+ ' + T.addField).appendTo($root);
    } else {
      $('<div class="ppsgenClassicEdNote"/>').text(T.proFields).appendTo($root);
    }
    $root.data('conf', conf);
    refreshFieldExtras($root);
  }

  function refreshFieldExtras($root) {
    $root.find('.ppsgenClassicEdField').each(function () {
      var $row = $(this);
      var type = $row.find('.clfType').val() || ($row.data('field') || {}).html;
      $row.find('.ppsgenClassicEdFieldOptions').toggle(type === 'selectbox');
    });
  }

  function fieldsValue($root) {
    return $root
      .find('.ppsgenClassicEdField')
      .map(function () {
        var $row = $(this);
        var f = $row.data('field') || {};
        var isEmail = f.key === 'email';
        var item = {
          key: f.key,
          label: $row.find('.clfLabel').val(),
          enb: isEmail ? true : $row.find('.clfOn').prop('checked'),
          mandatory: isEmail ? true : $row.find('.clfReq').prop('checked'),
        };
        if (C.isPro) {
          item.html = isEmail ? f.html : $row.find('.clfType').val();
          item.value = $row.find('.clfValue').val();
          item.set_preset = $row.find('.clfPreset').val();
          item.options = textToOptions($row.find('.clfOptions').val());
        }
        return item;
      })
      .get();
  }

  // ---- attachments of the e-mails ----------------------------------------------------------------------------------

  function attachRow(url) {
    var $row = $('<div class="ppsgenClassicEdAttachRow"/>');
    $('<input type="text" class="clAttachUrl" spellcheck="false"/>').val(url || '').appendTo($row);
    $('<button type="button" class="button ppsgenClassicEdAttachPick"/>').text(T.chooseFile).appendTo($row);
    $('<button type="button" class="button-link ppsgenClassicEdAttachRemove"><span class="dashicons dashicons-trash"></span></button>').attr('title', T.remove).appendTo($row);
    return $row;
  }

  function buildAttach($root) {
    var list = (C.attach || {})[$root.attr('data-cl-key')] || [];
    var $list = $('<div class="ppsgenClassicEdAttachList"/>');
    list.forEach(function (url) {
      $list.append(attachRow(url));
    });
    $root.empty().append($list).append($('<button type="button" class="button ppsgenClassicEdAttachAdd"/>').text('+ ' + T.addAttach));
  }

  function attachValue($root) {
    return $root
      .find('.clAttachUrl')
      .map(function () {
        return $.trim(this.value);
      })
      .get()
      .filter(Boolean);
  }

  function pickMedia(type, title, done) {
    if (!window.wp || !wp.media) {
      return;
    }
    var frame = wp.media({ title: title, button: { text: T.use }, library: type ? { type: type } : {}, multiple: false });
    frame.on('select', function () {
      var file = frame.state().get('selection').first().toJSON();
      done(file.url || '');
    });
    frame.open();
  }

  // ---- widgets ------------------------------------------------------------------------------------------------------

  function initColors() {
    if (typeof $.fn.wpColorPicker !== 'function') {
      return;
    }
    $panels.find('input.ppsgenClassicEdColor').each(function () {
      var $input = $(this);
      var later = function () {
        setTimeout(function () {
          track($input);
        }, 0);
      };
      $input.wpColorPicker({ change: later, clear: later });
    });
  }

  function initCode() {
    $panels.find('textarea[data-cl-kind="code"]').each(function () {
      var $ta = $(this);
      var key = $ta.attr('data-cl-key');
      var settings = C.codeEditor ? C.codeEditor[$ta.attr('data-cl-mode')] : null;
      if (!settings || !window.wp || !wp.codeEditor) {
        return;
      }
      settings = $.extend(true, {}, settings);
      settings.codemirror = $.extend({}, settings.codemirror || {}, { readOnly: !C.unfiltered, lineWrapping: true });
      var instance = wp.codeEditor.initialize(this, settings);
      if (instance && instance.codemirror) {
        codeEditors[key] = instance.codemirror;
        instance.codemirror.on('change', function () {
          track($ta);
        });
      }
    });
  }

  function refreshCode($scope) {
    $.each(codeEditors, function (key, cm) {
      if (!$scope || $scope.find(cm.getWrapperElement()).length) {
        cm.refresh();
      }
    });
  }

  function initTextEditors() {
    var $areas = $panels.find('textarea[data-cl-kind="editor"]');
    if (!$areas.length || !window.wp || !wp.editor || typeof wp.editor.initialize !== 'function') {
      return;
    }
    var ids = $areas
      .map(function () {
        return this.id;
      })
      .get();
    var watch = function (ed) {
      if (!ed || ids.indexOf(ed.id) === -1 || ed.ppsgenClassicBound) {
        return;
      }
      ed.ppsgenClassicBound = true;
      var $root = $('#' + ed.id);
      ed.on('init', function () {
        // What the editor made of the stored text is the starting point, so opening the page changes nothing
        remember($root);
      });
      ed.on('input keyup change undo redo ExecCommand', function () {
        track($root);
      });
      if (ed.initialized) {
        remember($root);
      }
    };
    if (window.tinymce) {
      window.tinymce.on('AddEditor', function (e) {
        watch(e.editor);
      });
    }
    ids.forEach(function (id) {
      wp.editor.initialize(id, {
        tinymce: { wpautop: true, forced_root_block: 'p', height: 220 },
        quicktags: true,
        mediaButtons: true,
      });
      if (window.tinymce) {
        watch(window.tinymce.get(id));
      }
    });
  }

  // ---- preview ------------------------------------------------------------------------------------------------------

  function postToFrame(target) {
    var $form = $('<form method="post" class="ppsgenClassicEdPreviewForm"/>').attr({ action: C.ajaxUrl, target: target });
    var fields = {
      action: 'classicLayoutPreview',
      plugin: 'ppsgen',
      mod: 'popup/classic_layout',
      nonce_code: C.nonce,
      id: C.popupId,
      changes: JSON.stringify(changes),
    };
    $.each(fields, function (name, value) {
      $('<input type="hidden"/>').attr('name', name).val(value).appendTo($form);
    });
    $form.appendTo(document.body);
    $form[0].submit();
    $form.remove();
  }

  function buildPreview() {
    $preview = $('<div class="ppsgenClassicEdPreview"/>');
    var $head = $('<div class="ppsgenClassicEdPreviewHead"/>').appendTo($preview);
    $('<strong/>').text(T.preview).appendTo($head);
    var $devices = $('<div class="ppsgenClassicEdDevices"/>').appendTo($head);
    $.each(C.devices || {}, function (key, d) {
      $('<button type="button" class="ppsgenClassicEdDevice"/>').attr('data-device', key).toggleClass('ppsgenClassicEdDeviceOn', key === device).text(d.label).appendTo($devices);
    });
    $('<button type="button" class="button-link ppsgenClassicEdRefresh"><span class="dashicons dashicons-update"></span></button>').attr('title', T.refresh).appendTo($head);
    $('<div class="ppsgenClassicEdPreviewStatus"/>').appendTo($preview);
    var $viewport = $('<div class="ppsgenClassicEdPreviewViewport"/>').appendTo($preview);
    $('<iframe/>').attr({ name: FRAME, title: T.preview }).appendTo($viewport);
    $preview.find('iframe').on('load', function () {
      $preview.removeClass('ppsgenClassicEdPreviewLoading');
      decorateFrame(this);
    });
  }

  /** The muted demo site of the CES previews behind the popup */
  function decorateFrame(frame) {
    try {
      var doc = frame.contentDocument;
      if (doc && doc.body && typeof window.ppsgenPreviewSiteMock === 'function' && !doc.getElementById('ppsgenMockSite')) {
        doc.body.insertAdjacentHTML('afterbegin', window.ppsgenPreviewSiteMock());
      }
    } catch (e) {
      // not the same origin: nothing to add
    }
  }

  function scalePreview() {
    if (!$preview || !$preview.is(':visible')) {
      return;
    }
    var d = (C.devices || {})[device] || { width: 1280, height: 800 };
    var $viewport = $preview.find('.ppsgenClassicEdPreviewViewport');
    var scale = Math.min(1, ($viewport.width() || d.width) / d.width);
    $viewport.css('height', Math.round(d.height * scale) + 'px');
    $viewport.find('iframe').css({ width: d.width + 'px', height: d.height + 'px', transform: 'scale(' + scale + ')' });
  }

  /** The preview sits next to the form of the open tab (Content or Design) */
  function placePreview() {
    var $slot = $('.ppsgenObjEditTabActive [data-cl-preview-slot]').first();
    if (!$slot.length) {
      return false;
    }
    if (!$preview) {
      buildPreview();
    }
    if (!$preview.parent().is($slot)) {
      $slot.append($preview);
      scalePreview();
      return true;
    }
    return false;
  }

  function refreshPreview() {
    clearTimeout(previewTimer);
    if (!$preview || !$preview.closest('.ppsgenObjEditTabActive').length) {
      return;
    }
    $preview.addClass('ppsgenClassicEdPreviewLoading');
    $preview.find('.ppsgenClassicEdPreviewStatus').text($.isEmptyObject(changes) ? '' : T.unsaved);
    scalePreview();
    postToFrame(FRAME);
  }

  function schedulePreview() {
    clearTimeout(previewTimer);
    previewTimer = setTimeout(refreshPreview, 700);
  }

  function onTabShown() {
    placePreview();
    if ($preview && $preview.closest('.ppsgenObjEditTabActive').length) {
      refreshPreview();
    }
    refreshCode($('.ppsgenObjEditTabActive'));
  }

  // ---- saving with the editor's Save button ------------------------------------------------------------------------

  function notice(builder, status, message) {
    if (builder && typeof builder.showPopupNotice === 'function') {
      builder.showPopupNotice(status, 'edit', message);
    } else if (status === 'error') {
      window.alert(message);
    }
  }

  function saveLayout(builder) {
    var sent = $.extend({}, changes);
    saving = true;
    var $btn = $('.ppsgenObjEditSaveBtn').prop('disabled', true);
    return $.post(C.ajaxUrl, {
      action: 'classicLayoutSave',
      plugin: 'ppsgen',
      mod: 'popup/classic_layout',
      nonce_code: C.nonce,
      id: C.popupId,
      changes: JSON.stringify(sent),
    })
      .then(
        function (res) {
          if (!res || !res.success) {
            notice(builder, 'error', (res && res.data && res.data.message) || T.saveFailed);
            return false;
          }
          $.each(sent, function (key, value) {
            initial[key] = snapshot(value);
            if (snapshot(changes[key]) === initial[key]) {
              delete changes[key];
            }
          });
          if (res.data && res.data.message) {
            notice(builder, 'error', res.data.message);
          }
          return true;
        },
        function () {
          notice(builder, 'error', T.saveFailed);
          return false;
        }
      )
      .always(function () {
        saving = false;
        $btn.prop('disabled', false);
      });
  }

  /** The editor asks window.ppsgenPopupBeforeSubmit before it saves: the Classic design goes first, then the rest */
  function installSaveHook() {
    var previous = window.ppsgenPopupBeforeSubmit;
    if (previous && previous.ppsgenClassic) {
      return;
    }
    var hook = function (builder) {
      if (typeof previous === 'function' && previous(builder) === false) {
        return false;
      }
      if (passThrough) {
        passThrough = false;
        return true;
      }
      if (saving) {
        return false;
      }
      if ($.isEmptyObject(changes)) {
        return true;
      }
      saveLayout(builder).then(function (ok) {
        if (ok && builder && builder.form) {
          passThrough = true;
          builder.form.trigger('submit');
        }
      });
      return false;
    };
    hook.ppsgenClassic = true;
    window.ppsgenPopupBeforeSubmit = hook;
  }

  // ---- start --------------------------------------------------------------------------------------------------------

  $(function () {
    $panels = $('.ppsgenClassicEd');
    if (!$panels.length) {
      return;
    }
    $panels.find('[data-cl-kind="fields"]').each(function () {
      buildFields($(this));
    });
    $panels.find('[data-cl-kind="attach"]').each(function () {
      buildAttach($(this));
    });
    initColors();
    initCode();
    initTextEditors();
    $panels.find('[data-cl-key]').each(function () {
      remember($(this));
    });
    updateConditions();

    $panels.on('input change', ':input', function (e) {
      if ($(e.target).is('.ppsgenClassicEdPreview *')) {
        return;
      }
      if (this.type === 'range') {
        $(this).siblings('output').text(this.value);
      }
      if ($(e.target).is('.clfType')) {
        refreshFieldExtras($(e.target).closest('[data-cl-kind="fields"]'));
      }
      if ($(e.target).is('.clfPreset') && e.target.value) {
        $(e.target).closest('.ppsgenClassicEdField').find('.clfValue').val('[' + e.target.value + ']');
      }
      var $root = $(this).closest('[data-cl-key]');
      if ($root.length) {
        track($root);
      }
    });
    $panels.on('change', '.ppsgenClassicEdMedia input[data-cl-key]', function () {
      var $img = $(this).siblings('.ppsgenClassicEdMediaPreview');
      if ($img.length) {
        $img.attr('src', this.value).prop('hidden', !this.value);
      }
    });
    $panels.on('click', '.ppsgenClassicEdMediaBtn', function (e) {
      e.preventDefault();
      var $input = $(this).siblings('input[data-cl-key]');
      var type = $(this).attr('data-cl-media') || 'image';
      pickMedia(type, type === 'image' ? T.chooseImage : T.chooseFile, function (url) {
        $input.val(url).trigger('change');
      });
    });
    $panels.on('click', '.ppsgenClassicEdFieldMove', function (e) {
      e.preventDefault();
      var $row = $(this).closest('.ppsgenClassicEdField');
      if ($(this).attr('data-dir') === '-1') {
        $row.prev('.ppsgenClassicEdField').before($row);
      } else {
        $row.next('.ppsgenClassicEdField').after($row);
      }
      track($row.closest('[data-cl-key]'));
    });
    $panels.on('click', '.ppsgenClassicEdFieldRemove', function (e) {
      e.preventDefault();
      var $root = $(this).closest('[data-cl-key]');
      $(this).closest('.ppsgenClassicEdField').remove();
      track($root);
    });
    $panels.on('click', '.ppsgenClassicEdFieldAdd', function (e) {
      e.preventDefault();
      var $root = $(this).closest('[data-cl-key]');
      var name = $.trim(window.prompt(T.newFieldName, '') || '');
      if (!name) {
        return;
      }
      var taken = $root.find('.ppsgenClassicEdField[data-field-key="' + name + '"]').length > 0;
      if (taken || !/^[A-Za-z0-9_\-]{1,64}$/.test(name)) {
        window.alert(T.badFieldName);
        return;
      }
      var conf = $root.data('conf') || { types: {} };
      $root.find('.ppsgenClassicEdFieldList').append(fieldRow({ key: name, label: name, html: 'text', enb: true, mandatory: false, value: '', set_preset: '', custom: true, options: [] }, conf));
      refreshFieldExtras($root);
      track($root);
    });
    $panels.on('click', '.ppsgenClassicEdAttachAdd', function (e) {
      e.preventDefault();
      var $root = $(this).closest('[data-cl-key]');
      var $row = attachRow('');
      $root.find('.ppsgenClassicEdAttachList').append($row);
      pickMedia('', T.chooseFile, function (url) {
        $row.find('.clAttachUrl').val(url);
        track($root);
      });
    });
    $panels.on('click', '.ppsgenClassicEdAttachPick', function (e) {
      e.preventDefault();
      var $row = $(this).closest('.ppsgenClassicEdAttachRow');
      pickMedia('', T.chooseFile, function (url) {
        $row.find('.clAttachUrl').val(url);
        track($row.closest('[data-cl-key]'));
      });
    });
    $panels.on('click', '.ppsgenClassicEdAttachRemove', function (e) {
      e.preventDefault();
      var $root = $(this).closest('[data-cl-key]');
      $(this).closest('.ppsgenClassicEdAttachRow').remove();
      track($root);
    });
    $panels.find('details.ppsgenClassicEdSection').on('toggle', function () {
      if (this.open) {
        refreshCode($(this));
      }
    });

    // Preview: next to the form, the device buttons, the full preview of the header
    $(document).on('click', '.ppsgenClassicEdDevice', function () {
      device = $(this).attr('data-device');
      $('.ppsgenClassicEdDevice').removeClass('ppsgenClassicEdDeviceOn');
      $(this).addClass('ppsgenClassicEdDeviceOn');
      scalePreview();
      refreshPreview();
    });
    $(document).on('click', '.ppsgenClassicEdRefresh', function () {
      refreshPreview();
    });
    $(document).on('click', '.ppsgenObjEditTabButton', function () {
      setTimeout(onTabShown, 0);
    });
    $(window).on('resize', function () {
      scalePreview();
    });
    $('.ppsgenLoadPreview').on('click', function (e) {
      e.preventDefault();
      e.stopImmediatePropagation();
      var $cesFrame = $('#ppsgenPreviewFrame');
      if (!$cesFrame.length) {
        return;
      }
      // A frame of our own, named when it is made: a form can not target a frame renamed later
      var $frame = $('iframe[name="' + FULL_FRAME + '"]');
      if (!$frame.length) {
        $frame = $('<iframe class="ppsgenClassicEdFullFrame"/>').attr({ name: FULL_FRAME, title: T.preview }).insertAfter($cesFrame);
        $frame.on('load', function () {
          decorateFrame(this);
        });
      }
      $cesFrame.hide();
      $('#ppsgenPreviewPopup').fadeIn(150);
      postToFrame(FULL_FRAME);
    });
    $(document).on('click', '#ppsgenPreviewClose', function () {
      $('#ppsgenPreviewPopup').fadeOut(150);
    });

    // The editor and CES PRO set the save hook while the page starts: chain ours after them
    setTimeout(installSaveHook, 0);
    $(window).on('load', installSaveHook);
    $(document).on('mousedown keydown focusin', '.ppsgenObjEditSaveBtn, #ppsgenEditObjFormPopup', installSaveHook);

    setTimeout(onTabShown, 0);
  });
})(jQuery);
