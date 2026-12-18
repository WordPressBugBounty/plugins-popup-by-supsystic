/**
 * Gutenberg block "Popup (Classic)": a Classic PopUp popup shown by its own rules on this page, or embedded
 * (Classic PopUp PRO). Offered in the Classic mode; placed blocks keep rendering (server side) in both modes.
 * Data: ppsgenClassicPopupBlock (core/ClassicPopupInsert.php).
 */
(function (wp) {
  'use strict';
  var data = window.ppsgenClassicPopupBlock;
  if (!wp || !wp.blocks || !data) {
    return;
  }
  var el = wp.element.createElement;
  var be = wp.blockEditor;
  var C = wp.components;
  var icon = data.icon
    ? el('img', { src: data.icon, alt: '', width: 24, height: 24, draggable: false, style: { width: 24, height: 24, pointerEvents: 'none' } })
    : 'welcome-view-site';

  function find(id) {
    for (var i = 0; i < data.popups.length; i++) {
      if (String(data.popups[i].id) === String(id)) {
        return data.popups[i];
      }
    }
    return null;
  }

  function options() {
    return [{ value: '', label: ppsgenT('— Select a popup —') }].concat(
      data.popups.map(function (o) {
        return { value: String(o.id), label: o.name + ' (#' + o.id + ')' + (o.active ? '' : ' — ' + ppsgenT('off')) };
      })
    );
  }

  wp.blocks.registerBlockType('supsystic/classic-popup', {
    apiVersion: 3,
    title: data.title,
    description: data.rulesHelp,
    icon: icon,
    category: 'supsystic',
    keywords: ['popup', 'classic', 'supsystic'],
    attributes: { popupId: { type: 'string', default: '' }, display: { type: 'string', default: 'popup' } },
    supports: { html: false, inserter: !!data.offered },
    edit: function (props) {
      var a = props.attributes;
      var item = a.popupId ? find(a.popupId) : null;
      var blockProps = be.useBlockProps({ className: 'ppsgen-block ppsgen-block-classic-popup' });
      // Classic PopUp PRO embeds popups with the trigger "Build-in page" only
      var embedOk = !!(data.embedAvailable && item && item.buildIn);
      var embed = a.display === 'embed' && embedOk;
      var displayControl = el(C.RadioControl, {
        key: 'display',
        label: ppsgenT('Display'),
        selected: embed ? 'embed' : 'popup',
        options: [
          { value: 'popup', label: data.rules },
          { value: 'embed', label: embedOk ? data.embed : data.embedPro, disabled: !embedOk },
        ],
        help: embedOk ? (embed ? data.embedHelp : data.rulesHelp) : data.rulesHelp + ' ' + data.embedProHelp,
        onChange: function (v) {
          props.setAttributes({ display: v === 'embed' && embedOk ? 'embed' : 'popup' });
        },
      });
      var panel = [
        el(C.SelectControl, { key: 'pick', label: ppsgenT('Popup'), value: item ? String(item.id) : '', options: options(), onChange: function (v) { props.setAttributes({ popupId: v || '' }); }, __nextHasNoMarginBottom: true }),
        displayControl,
      ];
      if (data.canManage) {
        if (item) {
          panel.push(el('p', { key: 'edit' }, el(C.ExternalLink, { href: data.editUrl + item.id }, ppsgenT('Edit this popup in Classic PopUp'))));
        }
        panel.push(el('p', { key: 'new' }, el(C.ExternalLink, { href: data.newUrl }, ppsgenT('Create a popup in Classic PopUp'))));
      }
      var inspector = el(be.InspectorControls, { key: 'inspector' }, el(C.PanelBody, { title: data.title, initialOpen: true }, panel));
      if (!item) {
        return el('div', blockProps, [
          inspector,
          el(C.Placeholder, { key: 'ph', icon: icon, label: data.title, instructions: data.popups.length ? ppsgenT('Choose the popup to show.') : ppsgenT('There are no Classic popups yet.') }, data.popups.length
            ? el(C.SelectControl, { label: ppsgenT('Popup'), hideLabelFromVision: true, value: '', options: options(), onChange: function (v) { props.setAttributes({ popupId: v || '' }); }, __nextHasNoMarginBottom: true })
            : null),
        ]);
      }
      // A card: the popup never opens in the editor
      return el('div', blockProps, [
        inspector,
        el('div', { key: 'card', style: { padding: '14px 16px', border: '1px solid #dcdcde', borderRadius: '4px', background: '#fff', color: '#1d2327', font: '13px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif' } }, [
          el('div', { key: 'h', style: { display: 'flex', alignItems: 'center', gap: '8px', fontWeight: 600 } }, [icon, el('span', { key: 't' }, data.title + ': ' + item.name + ' (#' + item.id + ')')]),
          el('div', { key: 'b', style: { display: 'inline-block', marginTop: '8px', padding: '2px 8px', fontSize: '12px', background: '#e6fbfb', border: '1px solid #4ae8ea', borderRadius: '4px' } },
            embed ? ppsgenT('Shown inside the page') : ppsgenTf('Shown by its rules: %s', item.trigger || '')),
          item.active ? null : el('div', { key: 'off', style: { marginTop: '6px', fontSize: '12px', color: '#50575e' } }, ppsgenT('This popup is turned off in Classic PopUp, so the site does not show it.')),
        ]),
      ]);
    },
    save: function () {
      return null;
    },
  });
})(window.wp);
