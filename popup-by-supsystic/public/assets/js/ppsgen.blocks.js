/**
 * CES blocks "CES Form" (supsystic/ces-form) and "CES Popup" (supsystic/ces-popup) for the block editor.
 * The choice lives in the sidebar (and in the placeholder until one is chosen). The canvas shows the form or popup in
 * its own iframe (core/BuilderBlocks.php, ppsgen_builder_preview): only its files load, a submit is not sent and a
 * popup is drawn in place, open, without its trigger. The site renders the existing CES shortcodes (render_callback).
 * Plain ES5 with the wp.* globals: no build step.
 */
(function (wp) {
  'use strict';
  if (!wp || !wp.blocks || !wp.element || !wp.blockEditor || !wp.components) {
    return;
  }
  var el = wp.element.createElement;
  var be = wp.blockEditor;
  var C = wp.components;
  var data = window.ppsgenBlocks || { forms: [], popups: [], previewUrl: '', nonce: '', icon: '', urls: {}, canManage: false };

  // Not draggable and not a pointer target: dragging the block from the inserter must drag the block, not the picture
  // (a dragged <img> is dropped as a core/image with the logo)
  var icon = data.icon
    ? el('img', { src: data.icon, alt: '', width: 24, height: 24, draggable: false, style: { width: 24, height: 24, pointerEvents: 'none' } })
    : 'feedback';

  function find(list, id) {
    for (var i = 0; i < list.length; i++) {
      if (String(list[i].id) === String(id)) {
        return list[i];
      }
    }
    return null;
  }

  function options(list, emptyLabel) {
    var out = [{ value: '', label: emptyLabel }];
    list.forEach(function (o) {
      out.push({ value: String(o.id), label: o.name + ' (#' + o.id + ')' + (o.active ? '' : ' — ' + ppsgenT('turned off')) });
    });
    return out;
  }

  function previewSrc(type, id) {
    return data.previewUrl + '&type=' + type + '&id=' + encodeURIComponent(id) + '&nonce=' + encodeURIComponent(data.nonce);
  }

  function link(href, text) {
    return el(C.ExternalLink, { href: href }, text);
  }

  /**
   * The preview iframe. Its page sizes the iframe itself when it can reach it; in a cross-origin isolated editor
   * (WordPress client-side media) it cannot, so it also posts its height here, and gets the font and colour of the
   * place the block sits in.
   */
  function PreviewFrame(p) {
    var ref = wp.element.useRef(null);
    wp.element.useEffect(function () {
      var f = ref.current;
      var win = f && f.ownerDocument ? f.ownerDocument.defaultView : null;
      if (!f || !win) {
        return undefined;
      }
      function onMessage(e) {
        if (e.source !== f.contentWindow || !e.data || e.data.ppsgenPreview !== 'height') {
          return;
        }
        var h = parseInt(e.data.height, 10) || 0;
        f.style.height = Math.max(40, Math.min(4000, h)) + 'px';
      }
      function onLoad() {
        try {
          var cs = win.getComputedStyle(f);
          f.contentWindow.postMessage({ ppsgenPreview: 'style', font: cs.fontFamily, color: cs.color }, '*');
        } catch (err) {}
      }
      win.addEventListener('message', onMessage);
      f.addEventListener('load', onLoad);
      return function () {
        win.removeEventListener('message', onMessage);
        f.removeEventListener('load', onLoad);
      };
    }, [p.src]);
    return el('iframe', {
      ref: ref,
      className: 'ppsgen-block-preview-frame',
      src: p.src,
      title: p.title,
      style: { display: 'block', width: '100%', height: '120px', border: 0, background: 'transparent' },
    });
  }

  function preview(type, item, isSelected, notes, badge) {
    var children = [
      el(PreviewFrame, {
        key: 'frame-' + item.id,
        src: previewSrc(type, item.id),
        title: type === 'popup' ? ppsgenT('CES Popup preview') : ppsgenT('CES Form preview'),
      }),
    ];
    // Until the block is selected a click selects it (the iframe would take the click); once selected the form can be tried
    if (!isSelected) {
      children.push(el('div', { key: 'shield', className: 'ppsgen-block-shield', style: { position: 'absolute', top: 0, right: 0, bottom: 0, left: 0, cursor: 'pointer' } }));
    }
    var wrap = [el('div', { key: 'box', style: { position: 'relative' } }, children)];
    // "Display by popup rules": a card of the popup with what decides its showing (it never opens in the editor)
    if (badge) {
      wrap.unshift(el('div', { key: 'badge', className: 'ppsgen-block-badge', style: { display: 'flex', alignItems: 'center', gap: '6px', margin: '0 0 6px', padding: '4px 8px', fontSize: '12px', lineHeight: '18px', color: '#1d2327', background: '#e6fbfb', border: '1px solid #4ae8ea', borderRadius: '4px', width: 'fit-content' } }, [
        el('span', { key: 'i', className: 'dashicons dashicons-visibility', 'aria-hidden': true, style: { fontSize: '16px', width: '16px', height: '16px' } }),
        el('span', { key: 't' }, badge),
      ]));
    }
    notes.forEach(function (n, i) {
      wrap.push(el('p', { key: 'note' + i, className: 'ppsgen-block-note', style: { margin: '6px 0 0', fontSize: '12px', color: '#50575e' } }, n));
    });
    return wrap;
  }

  function makeBlock(type) {
    var isPopup = type === 'popup';
    var list = isPopup ? data.popups : data.forms;
    var attr = isPopup ? 'popupId' : 'formId';
    var title = isPopup ? ppsgenT('CES Popup') : ppsgenT('CES Form');
    var emptyLabel = isPopup ? ppsgenT('— Select a popup —') : ppsgenT('— Select a form —');
    var editBase = isPopup ? data.urls.popupEdit : data.urls.formEdit;
    var newUrl = isPopup ? data.urls.popupNew : data.urls.formNew;

    var attributes = {};
    attributes[attr] = { type: 'string', default: '' };
    if (isPopup) {
      attributes.display = { type: 'string', default: 'embed' };
    }

    wp.blocks.registerBlockType('supsystic/ces-' + type, {
      apiVersion: 3,
      title: title,
      description: isPopup
        ? ppsgenT('Show a popup made in CES inside the page, or open it on this page by its own trigger.')
        : ppsgenT('Show a form made in CES: contacts go to your CES CRM and automations.'),
      icon: icon,
      category: 'supsystic',
      keywords: isPopup ? ['ces', 'popup', 'modal', 'optin', 'supsystic'] : ['ces', 'form', 'contact', 'subscribe', 'newsletter', 'supsystic'],
      attributes: attributes,
      // In Classic PopUp mode existing blocks keep rendering, but they are not offered in the inserter
      supports: { html: false, inserter: true },
      edit: function (props) {
        var a = props.attributes;
        var id = a[attr] || '';
        var item = id ? find(list, id) : null;
        var blockProps = be.useBlockProps({ className: 'ppsgen-block ppsgen-block-' + type });
        var set = function (v) {
          var o = {};
          o[attr] = v || '';
          props.setAttributes(o);
        };
        // A new popup block shows the popup by its own rules; blocks saved before keep what they had ("display" stays
        // "embed" when it was never chosen: the stored default)
        wp.element.useEffect(function () {
          if (isPopup && !a[attr] && a.display !== 'popup') {
            props.setAttributes({ display: 'popup' });
          }
        }, []);

        var panel = [
          el(C.SelectControl, { key: 'pick', label: isPopup ? ppsgenT('Popup') : ppsgenT('Form'), value: item ? String(id) : '', options: options(list, emptyLabel), onChange: set, __nextHasNoMarginBottom: true }),
        ];
        if (isPopup) {
          panel.push(el(C.RadioControl, {
            key: 'display',
            label: ppsgenT('Display'),
            selected: a.display === 'popup' ? 'popup' : 'embed',
            options: [
              { value: 'popup', label: ppsgenT('Display by popup rules') },
              { value: 'embed', label: ppsgenT('Display as embedded element') },
            ],
            help: a.display === 'popup'
              ? ppsgenT('The popup shows as set in the popup itself: its trigger, pages, frequency, devices and other rules. Nothing is added to the content; it shows once even if its rules show it on this page too.')
              : ppsgenT('The popup content is shown right here in the page, without overlay or trigger.'),
            onChange: function (v) { props.setAttributes({ display: v }); },
          }));
        }
        if (data.canManage) {
          var links = [];
          if (item) {
            links.push(el('p', { key: 'edit' }, link(editBase + item.id, isPopup ? ppsgenT('Edit this popup in CES') : ppsgenT('Edit this form in CES'))));
          }
          links.push(el('p', { key: 'new' }, link(newUrl, isPopup ? ppsgenT('Create a popup in CES') : ppsgenT('Create a form in CES'))));
          panel = panel.concat(links);
        }
        var inspector = el(be.InspectorControls, { key: 'inspector' }, el(C.PanelBody, { title: title, initialOpen: true }, panel));

        if (!item) {
          var instructions = id
            ? (isPopup ? ppsgenT('The selected popup no longer exists. Choose another one.') : ppsgenT('The selected form no longer exists. Choose another one.'))
            : list.length
              ? (isPopup ? ppsgenT('Choose the popup to show.') : ppsgenT('Choose the form to show.'))
              : (isPopup ? ppsgenT('There are no popups in CES yet.') : ppsgenT('There are no forms in CES yet.'));
          var body = [];
          if (list.length) {
            body.push(el(C.SelectControl, { key: 'pick', label: isPopup ? ppsgenT('Popup') : ppsgenT('Form'), hideLabelFromVision: true, value: '', options: options(list, emptyLabel), onChange: set, __nextHasNoMarginBottom: true }));
          }
          if (data.canManage) {
            body.push(el('div', { key: 'new', style: { width: '100%', marginTop: '8px' } }, link(newUrl, isPopup ? ppsgenT('Create a popup in CES') : ppsgenT('Create a form in CES'))));
          }
          return el('div', blockProps, [inspector, el(C.Placeholder, { key: 'ph', icon: icon, label: title, instructions: instructions, className: 'ppsgen-block-placeholder' }, body)]);
        }

        var notes = [];
        if (!item.active) {
          notes.push(isPopup ? ppsgenT('This popup is turned off in CES, so the site does not show it.') : ppsgenT('This form is turned off in CES, so the site does not show it.'));
        }
        var badge = isPopup && a.display === 'popup' ? ppsgenTf('Shown by its rules: %s', item.trigger || '') : '';
        return el('div', blockProps, [inspector].concat(preview(type, item, props.isSelected, notes, badge)));
      },
      save: function () {
        return null;
      },
    });
  }

  makeBlock('form');
  makeBlock('popup');
  // The Supsystic icon on the shared "Supsystic" category (harmless when another Supsystic plugin sets it too)
  if (wp.blocks.updateCategory) {
    wp.blocks.updateCategory('supsystic', { icon: icon });
  }
})(window.wp);
