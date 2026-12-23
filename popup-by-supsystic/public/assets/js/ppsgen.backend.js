// CES 2.3.0: the top bar stays one row on laptops. While it would wrap, the compact levels of backend.shell.css
// (is-tight1..4) are added one by one; a wider window takes them off again. Phones (782 and less) wrap as before.
(function () {
  const fitTopBar = () => {
    const bar = document.querySelector('.ppsgenTopBar');
    if (!bar) {
      return;
    }
    const levels = 4;
    const wraps = () => {
      const kids = Array.prototype.filter.call(bar.children, (el) => el.offsetWidth > 0);
      if (kids.length < 2) {
        return false;
      }
      const mid = (el) => {
        const r = el.getBoundingClientRect();
        return r.top + r.height / 2;
      };
      const first = mid(kids[0]);
      return kids.some((el) => Math.abs(mid(el) - first) > 12);
    };
    let lastWidth = -1;
    const fit = () => {
      const width = bar.parentNode ? bar.parentNode.clientWidth : 0;
      if (width === lastWidth) {
        return;
      }
      lastWidth = width;
      for (let i = 1; i <= levels; i++) {
        bar.classList.remove('is-tight' + i);
      }
      if (window.innerWidth <= 782) {
        return;
      }
      for (let i = 1; i <= levels && wraps(); i++) {
        bar.classList.add('is-tight' + i);
      }
    };
    fit();
    if (window.ResizeObserver && bar.parentNode) {
      new ResizeObserver(fit).observe(bar.parentNode);
    } else {
      window.addEventListener('resize', fit);
    }
    // web fonts change the widths once they arrive
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(() => {
        lastWidth = -1;
        fit();
      });
    }
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', fitTopBar);
  } else {
    fitTopBar();
  }
})();

// CES 2.3.2: the text of an element in the visual editor (TinyMCE) of the popup, form, email and template builders.
// The editor exists some moments before it is ready: a text set in that time was dropped and reading gave an empty
// string, so the first text of an email template was lost with the next Save. Until the editor has the text, the text
// waits here, and reading gives it from here.
window.ppsgenEditorText = (function () {
  const waiting = {};
  const waits = (name) => Object.prototype.hasOwnProperty.call(waiting, name);
  const editor = (name) => (window.tinymce ? window.tinymce.get(name) : null);
  const put = (name) => {
    const ed = editor(name);
    if (ed && ed.initialized && waits(name)) {
      const text = waiting[name];
      delete waiting[name];
      ed.setContent(text);
    }
  };
  const wait = (ed, name, text) => {
    waiting[name] = text;
    if (!ed.initialized && !ed.ppsgenTextWaits) {
      ed.ppsgenTextWaits = true;
      ed.on('init', () => put(name));
    }
  };
  const clean = (text) => (text === null || text === undefined ? '' : String(text));
  return {
    get(name) {
      const ed = editor(name);
      if (waits(name)) {
        return waiting[name];
      }
      return ed.initialized ? ed.getContent() : clean(ed.getElement().value);
    },
    // the text of another element: the editor is emptied first, then filled
    load(name, text) {
      const ed = editor(name);
      wait(ed, name, clean(text));
      if (ed.initialized) {
        ed.setContent('');
        setTimeout(() => put(name), 10);
      }
    },
    set(name, text) {
      const ed = editor(name);
      if (ed.initialized) {
        delete waiting[name];
        ed.setContent(clean(text));
      } else {
        wait(ed, name, clean(text));
      }
    },
  };
})();

jQuery(document).ready(function () {
  const themeStorageKey = 'ppsgen_backend_theme';
  const darkThemeClass = 'ppsgen-theme-dark';
  const $html = jQuery(document.documentElement);
  const $body = jQuery('body');
  const $toggleBtn = jQuery('.ppsgenThemeToggleBtn');

  function applyTheme(theme) {
    const isDark = theme === 'dark';
    $html.toggleClass(darkThemeClass, isDark);
    $body.toggleClass(darkThemeClass, isDark);
    $toggleBtn.attr('aria-pressed', isDark ? 'true' : 'false');
    $toggleBtn.each(function () {
      const $btn = jQuery(this);
      const darkLabel = $btn.data('theme-label-dark') || ppsgenT('Dark Theme');
      const lightLabel = $btn.data('theme-label-light') || ppsgenT('Light Theme');
      $btn.find('.ppsgenThemeToggleBtnText').text(isDark ? lightLabel : darkLabel);
      $btn.find('.dashicons').removeClass('dashicons-moon').addClass('dashicons-lightbulb');
    });
  }

  function getStoredTheme() {
    const cookieMatch = document.cookie.match(/(?:^|; )ppsgen_backend_theme=([^;]+)/);
    const cookieTheme = cookieMatch ? decodeURIComponent(cookieMatch[1]) : '';
    if (cookieTheme) {
      return cookieTheme;
    }
    try {
      return window.localStorage.getItem(themeStorageKey) || 'light';
    } catch (e) {
      return 'light';
    }
  }

  function storeTheme(theme) {
    try {
      window.localStorage.setItem(themeStorageKey, theme);
    } catch (e) {}
    document.cookie = `ppsgen_backend_theme=${theme}; path=/; max-age=${60 * 60 * 24 * 365}`;
  }

  applyTheme(getStoredTheme());

  $toggleBtn.on('click', function (e) {
    e.preventDefault();
    const nextTheme = $body.hasClass(darkThemeClass) ? 'light' : 'dark';
    storeTheme(nextTheme);
    applyTheme(nextTheme);
  });

  jQuery('.ppsgenLegacyToggleBtn').on('click', function (e) {
    e.preventDefault();
    const $btn = jQuery(this);
    const nextState = $btn.data('next-state') == 1 ? 1 : 0;
    $btn.attr('disabled', 'disabled').prop('disabled', true);
    jQuery.post(
      ajaxurl,
      {
        action: 'toggleLegacyMode',
        mod: 'dashboard',
        plugin: 'ppsgen',
        legacy_active: nextState,
        nonce_code: ppsgenAjax.nonce,
      },
      function () {
        if (nextState === 1 && ppsgenAjax.legacy && ppsgenAjax.legacy.admin_url) {
          window.location.href = ppsgenAjax.legacy.admin_url;
          return;
        }
        window.location.reload();
      }
    ).fail(function () {
      $btn.removeAttr('disabled').prop('disabled', false);
    });
  });

  jQuery('.ppsgenLegacySwitchBannerClose').on('click', function (e) {
    e.preventDefault();
    const $btn = jQuery(this);
    const $banner = $btn.closest('.ppsgenLegacySwitchBanner');
    $btn.attr('disabled', 'disabled').prop('disabled', true);
    jQuery.post(
      ajaxurl,
      {
        action: 'dismissLegacySwitchBanner',
        mod: 'dashboard',
        plugin: 'ppsgen',
        nonce_code: ppsgenAjax.nonce,
      },
      function () {
        $banner.fadeOut(200, function () {
          $banner.remove();
        });
      }
    ).fail(function () {
      $btn.removeAttr('disabled').prop('disabled', false);
    });
  });

  const currentUrl = new URL(window.location.href);
  const currentTab = currentUrl.searchParams.get('tab') || 'dashboard';
  const $topLevelMenu = jQuery('#toplevel_page_ppsgen');
  const $submenuLinks = $topLevelMenu.find('.wp-submenu a');

  if ($submenuLinks.length) {
    $topLevelMenu.removeClass('wp-not-current-submenu').addClass('wp-has-current-submenu wp-menu-open');
    $submenuLinks.each(function () {
      const $link = jQuery(this);
      const href = $link.attr('href') || '';
      let linkTab = 'dashboard';
      try {
        const linkUrl = new URL(href, window.location.origin);
        linkTab = linkUrl.searchParams.get('tab') || 'dashboard';
      } catch (e) {
        linkTab = href.indexOf('tab=') !== -1 ? href.split('tab=')[1].split('&')[0] : 'dashboard';
      }
      const isCurrent = linkTab === currentTab;
      $link.parent('li').toggleClass('current', isCurrent);
      $link.toggleClass('current', isCurrent);
    });
  }

  jQuery('.ppsgenDashNavigationChildUl a[href*="tab=form_edit"]').each(function () {
    if (typeof ppsgenAjax !== 'undefined' && ppsgenAjax.links && ppsgenAjax.links.add_form_template) {
      jQuery(this).attr('href', ppsgenAjax.links.add_form_template);
    }
  });
  jQuery('.ppsgenDashNavigationChildUl a[href*="tab=popup_edit"]').each(function () {
    if (typeof ppsgenAjax !== 'undefined' && ppsgenAjax.links && ppsgenAjax.links.add_popup_template) {
      jQuery(this).attr('href', ppsgenAjax.links.add_popup_template);
    }
  });
});

jQuery(document).ready(function () {
  const storageKey = 'ppsgen_chain_edit_header_meta_collapsed';
  const $meta = jQuery('.ppsgenChainEditHeaderMeta');
  const $toggle = $meta.find('.ppsgenChainEditHeaderMetaToggle');

  if (!$meta.length || !$toggle.length) {
    return;
  }

  function applyCollapsedState(isCollapsed) {
    $meta.toggleClass('ppsgenChainEditHeaderMetaCollapsed', isCollapsed);
    $toggle.attr('aria-expanded', isCollapsed ? 'false' : 'true');
    $toggle.find('.dashicons')
      .toggleClass('dashicons-arrow-up-alt2', !isCollapsed)
      .toggleClass('dashicons-arrow-down-alt2', isCollapsed);
  }

  let isCollapsed = true;
  try {
    // CES 2.3.0: folded unless the user opened it (the server / cron numbers are for checking, not every visit)
    isCollapsed = window.localStorage.getItem(storageKey) !== '0';
  } catch (e) {}

  applyCollapsedState(isCollapsed);

  $toggle.on('click', function (e) {
    e.preventDefault();
    isCollapsed = !$meta.hasClass('ppsgenChainEditHeaderMetaCollapsed');
    applyCollapsedState(isCollapsed);
    try {
      window.localStorage.setItem(storageKey, isCollapsed ? '1' : '0');
    } catch (e2) {}
  });
});

jQuery(document).ready(function () {
  jQuery(document).on('keydown.ppsgenPreviewEscape', function (e) {
    if (e.key !== 'Escape' && e.keyCode !== 27) {
      return;
    }
    const $previewPopup = jQuery('#ppsgenPreviewPopup');
    if (!$previewPopup.length || !$previewPopup.is(':visible')) {
      return;
    }
    $previewPopup.fadeOut(150);
  });
});

window.ppsgenBuildPayloadData = function (basePayload, encodedPayload) {
  const payload = Object.assign({}, basePayload || {});
  const packedData = typeof encodedPayload === 'string' ? encodedPayload : '';
  const localizedMaxLength = window.ppsgenAjax ? parseInt(ppsgenAjax.maxlength, 10) : 0;
  const maxLength = localizedMaxLength > 0 ? localizedMaxLength : 50000;
  if (packedData.length <= maxLength) {
    payload.payload_data = packedData;
    return payload;
  }
  payload.payload_data = [];
  for (let i = 0; i < packedData.length; i += maxLength) {
    payload.payload_data.push(packedData.slice(i, i + maxLength));
  }
  return payload;
};

jQuery(document).ready(function () {
  jQuery(function ($) {
    jQuery('.ppsgenSetTableOrder').on('click', function () {
      var form = jQuery(this).closest('form');
      var orderByInput = form.find('#order_by');
      var orderDirInput = form.find('#order_dir');
      var key = jQuery(this).data('key');
      var defaultDir = String(jQuery(this).data('default-dir') || 'ASC').toUpperCase() === 'DESC' ? 'DESC' : 'ASC';
      if (orderByInput.val() === key) {
        orderDirInput.val(orderDirInput.val() === 'ASC' ? 'DESC' : 'ASC');
      } else {
        orderByInput.val(key);
        orderDirInput.val(defaultDir);
      }
      form.submit();
    });
    jQuery('.ppsgenTableListSelectAllCheckbox').on('click', function () {
      var isChecked = jQuery(this).prop('checked');
      jQuery('.ppsgenTableListSelectCheckbox').prop('checked', isChecked);
    });
    jQuery('.ppsgenTableListSelectCheckbox').on('change', function () {
      var allChecked = jQuery('.ppsgenTableListSelectCheckbox').length === jQuery('.ppsgenTableListSelectCheckbox:checked').length;
      jQuery('.ppsgenTableListSelectAllCheckbox').prop('checked', allChecked);
    });
  });
});

jQuery(document).ready(function () {
  (function (jQuery) {
    const encodeMap = {
      '\\': '@@BL@@',
      "'": '@@SQ@@',
      '"': '@@DQ@@',
    };

    const decodeMap = {
      '@@BL@@': '\\',
      '@@SQ@@': "'",
      '@@DQ@@': '"',
    };

    jQuery.fn.backslashEncode = function () {
      return this.each(function () {
        let val = jQuery(this).val();
        if (typeof val === 'string') {
          for (let char in encodeMap) {
            val = val.split(char).join(encodeMap[char]);
          }
          jQuery(this).val(val);
        }
      });
    };

    jQuery.fn.backslashDecode = function () {
      return this.each(function () {
        let val = jQuery(this).val();
        if (typeof val === 'string') {
          for (let code in decodeMap) {
            val = val.split(code).join(decodeMap[code]);
          }
          jQuery(this).val(val);
        }
      });
    };
  })(jQuery);
});

jQuery(document).ready(function () {
  jQuery.fn.ppsgenShowPopupNotice = function ({ status = 'success', operation = '', msg = '', fadeOutTime = '' } = {}) {
    const presets = {
      success: {
        edit: ppsgenAjax.notice_statuses.success.edit,
        delete: ppsgenAjax.notice_statuses.success.delete,
        default: ppsgenAjax.notice_statuses.success.default,
      },
      error: {
        edit: ppsgenAjax.notice_statuses.error.edit,
        delete: ppsgenAjax.notice_statuses.error.delete,
        default: ppsgenAjax.notice_statuses.error.default,
      },
      warning: {
        edit: ppsgenAjax.notice_statuses.warning.edit,
        delete: ppsgenAjax.notice_statuses.warning.delete,
        default: ppsgenAjax.notice_statuses.warning.default,
      },
    };

    if (!fadeOutTime) {
      fadeOutTime = 2000;
    }

    if (!msg) {
      msg = presets[status] && presets[status][operation] ? presets[status][operation] : presets[status].default;
    }

    jQuery('.ppsgen-popup-notice').remove();

    const popup = jQuery(`<div class="ppsgen-popup-notice ppsgen-${status}">${msg}</div>`).css({
      position: 'fixed',
      top: '50%',
      left: '50%',
      transform: 'translate(-50%, -50%)',
      padding: '15px 25px',
      'border-radius': '8px',
      color: '#fff',
      'font-size': '16px',
      'z-index': 9999,
      display: 'none',
      'box-shadow': '0 2px 10px rgba(0,0,0,0.3)',
      'max-width': '80%',
      'text-align': 'center',
    });

    const bgColors = {
      success: '#4CAF50',
      error: '#F44336',
      warning: '#FF9800',
    };

    popup.css('background-color', bgColors[status] || bgColors.success);

    jQuery('body').append(popup);
    popup.fadeIn(300);

    setTimeout(() => {
      popup.fadeOut(300, () => popup.remove());
    }, fadeOutTime);

    return this;
  };
});

jQuery(document).ready(function () {
  jQuery('.ppsgenObjEditTabButton').on('click', function (e) {
    var btn = jQuery(this);
    var tab = btn.data('tab');
    jQuery('input[name="chain_edit_active_tab"]').val(tab);
    jQuery('input[name="obj_edit_active_tab"]').val(tab);
    jQuery('.ppsgenObjEditTabButton').removeClass('ppsgenObjEditTabButtonActive');
    btn.addClass('ppsgenObjEditTabButtonActive');
    jQuery('.ppsgenObjEditTab').removeClass('ppsgenObjEditTabActive');
    jQuery('.ppsgenObjEditTab[data-tab="' + tab + '"]').addClass('ppsgenObjEditTabActive');
  });
  // Deep links such as "Edit tags" or "Details" open the requested editor tab
  const requestedTab = new URL(window.location.href).searchParams.get('obj_edit_active_tab');
  if (requestedTab) {
    jQuery('.ppsgenObjEditTabButton')
      .filter(function () {
        return jQuery(this).data('tab') === requestedTab && !jQuery(this).hasClass('ppsgenObjEditTabButtonActive');
      })
      .first()
      .trigger('click');
  }
});

jQuery(document).ready(function () {
  function ppsgenSyncColorPickerFromTextInput($textInput) {
    const $wrapper = $textInput.closest('.ppsgen-color-picker');
    const $picker = $wrapper.find('.wp-color-picker');
    if (!$picker.length || typeof $picker.wpColorPicker !== 'function') {
      return;
    }

    const rawValue = String($textInput.val() || '').trim();

    if (!rawValue) {
      $picker.val('');
      $picker.wpColorPicker('color', '');
      return;
    }

    // Let WordPress/iris validate and normalize the value.
    $picker.val(rawValue);
    $picker.wpColorPicker('color', rawValue);

    const normalizedValue = String($picker.val() || '').trim();
    if (normalizedValue && normalizedValue !== rawValue) {
      $textInput.val(normalizedValue);
    }
  }

  if (typeof jQuery.fn.wpColorPicker === 'function') {
    jQuery('body')
      .find('.wp-color-picker')
      .wpColorPicker({
        hide: true,
        defaultColor: false,
        width: 200,
        border: false,
        change: function (event, ui) {
          var color = ui.color.toString();
          jQuery(this).closest('.ppsgen-color-picker').find('.ppsgen-color-result-text').val(color);
        },
        clear: function () {
          jQuery(this).closest('.ppsgen-color-picker').find('.ppsgen-color-result-text').val('');
        },
      });
  }

  jQuery(document).off('input.ppsgenColorSync change.ppsgenColorSync paste.ppsgenColorSync', '.ppsgen-color-picker .ppsgenColorInputText');
  jQuery(document).on('input.ppsgenColorSync change.ppsgenColorSync', '.ppsgen-color-picker .ppsgenColorInputText', function () {
    ppsgenSyncColorPickerFromTextInput(jQuery(this));
  });
  jQuery(document).on('paste.ppsgenColorSync', '.ppsgen-color-picker .ppsgenColorInputText', function () {
    const $input = jQuery(this);
    window.setTimeout(function () {
      ppsgenSyncColorPickerFromTextInput($input);
    }, 0);
  });
});

jQuery(document).ready(function () {
  jQuery('.ppsgen-help-text-btn').on('click', function (e) {
    var btn = jQuery(this);
    var tab = btn.data('show');
    jQuery('.ppsgen-help-text[data-show="' + tab + '"]').fadeToggle();
  });
});

jQuery(document).ready(function () {
  /**
   * Rows of options that depend on another one: data-toggle-name = its name, data-toggle-val = its values that show the row.
   * An option inside a hidden row hides its own rows too. Only the look changes: what is picked in a hidden row stays picked
   * and is saved (CES 2.3.2; it used to be switched off, also by opening the page). What reads a setting asks its parent.
   */
  const TRIGGER = '.data-option-toggle-trigger';
  const rowsOf = ($trigger) => {
    const name = $trigger.attr('name');
    return jQuery('[data-toggle-name]').filter((_, row) => row.getAttribute('data-toggle-name') === name);
  };
  const hidden = (row) => row.style.display === 'none';
  const inHiddenRow = ($trigger) => $trigger.parents('[data-toggle-name]').get().some(hidden);

  function showRows($trigger, visible) {
    const value = String($trigger.val());
    const on = visible && (!$trigger.is('input[type="checkbox"]') || $trigger.is(':checked'));
    rowsOf($trigger).each(function () {
      const values = String(this.getAttribute('data-toggle-val') || '').split(',');
      const show = on && values.some((v) => v.trim() === value);
      jQuery(this).toggle(show);
      jQuery(this)
        .find(TRIGGER)
        .each(function () {
          showRows(jQuery(this), show);
        });
    });
  }

  // from the outside in: an option in a row of another one is done with that row
  const $triggers = jQuery('body').find(TRIGGER);
  const names = new Set($triggers.get().map((el) => el.name));
  $triggers.each(function () {
    const inner = jQuery(this)
      .parents('[data-toggle-name]')
      .get()
      .some((row) => names.has(row.getAttribute('data-toggle-name')));
    if (!inner) showRows(jQuery(this), true);
  });

  // Two switches that would act out of sight once their row is gone: a popup that closes only by its × without the ×, and a
  // hidden field that must be filled in. They go off when the owner's own choice hides them, never on opening the page
  const OFF_WHEN_HIDDEN = '[name$="[hide_close_btn]"], [name="data[contact_field][settings][required]"]';

  jQuery('body').on('change', TRIGGER, function () {
    const $trigger = jQuery(this);
    const $seen = rowsOf($trigger).filter((_, row) => !hidden(row));
    showRows($trigger, !inHiddenRow($trigger));
    $seen
      .filter((_, row) => hidden(row))
      .find('input[type="checkbox"]:checked')
      .filter(OFF_WHEN_HIDDEN)
      .trigger('click');
  });

  // the same switch in the rows of several values (email builder: "Include children"): the one in sight speaks for all
  jQuery('body').on('change', '[data-toggle-name] input[type="checkbox"]', function () {
    const el = this;
    if (!el.name || el.name.endsWith('[]')) return;
    jQuery('[data-toggle-name] input[type="checkbox"]').each(function () {
      if (this !== el && this.name === el.name) this.checked = el.checked;
    });
  });

  jQuery('body')
    .find('.ppsgenComponentLabel')
    .each(function () {
      var $label = jQuery(this);
      var labelText = $label.data('notice-label');
      var labelDesc = $label.data('notice-label-desc');

      if (labelText || labelDesc) {
        $label.empty().append(document.createTextNode(labelText || ''));

        if (labelDesc) {
          var $desc = jQuery('<div>', { class: 'ppsgenComponentLabelDesc' }).append(jQuery('<span>', { class: 'dashicons dashicons-info ppsgenComponentLabelDescIcon' }), jQuery('<div>', { class: 'ppsgenComponentLabelContent', text: labelDesc }));

          $label.append($desc);
        }
      }
    });
});

jQuery(function ($) {
  const icons = {
    solid: ppsgenFaIconsList.ppsgenFaIconsListSolid,
    brands: ppsgenFaIconsList.ppsgenFaIconsListBrand,
    regular: ppsgenFaIconsList.ppsgenFaIconsListRegular,
  };
  let currentTargetInput = null;
  function renderIcons() {
    const search = $('.ppsgenIconSearch').val().toLowerCase();
    $('.ppsgenIconTab').each(function () {
      const tab = $(this).data('tab');
      const grid = $(this).find('.ppsgenIconGrid');
      grid.empty();
      icons[tab].forEach((icon) => {
        if (search === '' || icon.includes(search)) {
          const iconFull = `ppsgen-fa-${tab} ${icon}`;
          const el = $('<div class="ppsgenIconItem"></div>');
          el.html(`<i class="${iconFull}"></i>`);
          el.attr('data-icon', icon);
          el.on('click', function () {
            if (currentTargetInput) {
              currentTargetInput.val(iconFull);
              closeIconOverlay();
            }
          });
          grid.append(el);
        }
      });
    });
    if (search !== '') {
      $('.ppsgenIconTabs div[data-tab]').removeClass('active');
      $('.ppsgenIconTab').show();
    } else {
      const activeTab = $('.ppsgenIconTabs div.active').data('tab');
      $('.ppsgenIconTab').each(function () {
        if ($(this).data('tab') === activeTab) {
          $(this).show();
        } else {
          $(this).hide();
        }
      });
    }
  }
  function openIconOverlay(target) {
    currentTargetInput = $(`.${target}`);
    renderIcons();
    $('#ppsgenIconOverlay').show();
  }
  function closeIconOverlay() {
    $('#ppsgenIconOverlay').hide();
    currentTargetInput = null;
  }

  $('.ppsgenShowIconBtn').on('click', function () {
    const target = $(this).data('target');
    openIconOverlay(target);
  });
  $('.ppsgenIconClose, .ppsgenIconOverlayBg').on('click', function () {
    closeIconOverlay();
  });
  $('.ppsgenIconSearch').on('input', function () {
    renderIcons();
  });
  $('.ppsgenIconTabs div[data-tab]').on('click', function () {
    const tab = $(this).data('tab');
    $('.ppsgenIconTabs div[data-tab]').removeClass('active');
    $(this).addClass('active');
    $('.ppsgenIconTab').hide();
    $(`.ppsgenIconTab[data-tab="${tab}"]`).show();
  });
  $('.ppsgenIconTabs div[data-tab]').first().click();
});

jQuery(document).ready(function () {
  jQuery(function ($) {
    const icons = {
      undraw: ppsgenUndrList,
    };

    let basePath = ppsgenAjax.links.icon_list_url;

    let currentTargetInput = null;
    let currentPage = 1;
    const perPage = 40;
    const svgCache = {};

    function getActiveTab() {
      return $('.ppsgenIconSvgTabs div.active').data('tab');
    }

    function getIconColor() {
      return $('input[name="svg_icon_color"]').val() || '#000000';
    }

    function buildPath(tab, icon) {
      return basePath + '/' + tab + '/icons/' + icon + '.svg';
    }

    function filterIcons(tab) {
      const search = $('.ppsgenIconSvgSearch').val().toLowerCase();

      return icons[tab].filter(function (icon) {
        if (search === '') return true;

        const full = tab + '_' + icon;

        return icon.toLowerCase().includes(search) || full.toLowerCase().includes(search) || tab.toLowerCase().includes(search);
      });
    }

    function renderPagination(total) {
      const pages = Math.ceil(total / perPage);
      const container = $('.ppsgenIconSvgPagination');

      container.empty();

      if (pages <= 1) return;

      for (let i = 1; i <= pages; i++) {
        const btn = $('<div class="ppsgenIconSvgPage"></div>');
        btn.text(i);

        if (i === currentPage) {
          btn.addClass('active');
        }

        btn.on('click', function () {
          currentPage = i;
          renderIcons();
        });

        container.append(btn);
      }
    }

    function loadSvg(tab, icon, container) {
      const color = getIconColor();
      const cacheKey = tab + '_' + icon;

      if (svgCache[cacheKey]) {
        const svg = $(svgCache[cacheKey]).clone();
        svg.css('--primary-svg-color', color);
        container.html(svg);

        return;
      }

      const url = buildPath(tab, icon);

      jQuery.get(
        url,
        function (data) {
          const svg = $(data).find('svg');

          svgCache[cacheKey] = svg.clone();

          svg.css('--primary-svg-color', color);

          container.html(svg);
        },
        'xml'
      );
    }

    function renderIcons() {
      const tab = getActiveTab();

      const grid = $(`.ppsgenIconSvgTab[data-tab="${tab}"] .ppsgenIconSvgGrid`);

      const filtered = filterIcons(tab);

      const start = (currentPage - 1) * perPage;
      const end = start + perPage;

      const pageIcons = filtered.slice(start, end);

      grid.empty();

      pageIcons.forEach(function (icon) {
        const item = $('<div class="ppsgenIconSvgItem"></div>');

        item.attr('data-icon', icon);
        item.attr('data-tab', tab);

        loadSvg(tab, icon, item);

        item.on('click', function () {
          if (currentTargetInput) {
            currentTargetInput.val(tab + '_' + icon);

            closeOverlay();
          }
        });

        grid.append(item);
      });

      renderPagination(filtered.length);
    }

    function openOverlay(target) {
      currentTargetInput = $('.' + target);

      currentPage = 1;

      let value = currentTargetInput.val();

      if (value) {
        let parts = value.split('_');

        if (parts.length >= 2) {
          let tab = parts[0];
          let icon = parts.slice(1).join('_');

          if (icons[tab]) {
            $('.ppsgenIconSvgTabs div').removeClass('active');
            $(`.ppsgenIconSvgTabs div[data-tab="${tab}"]`).addClass('active');

            $('.ppsgenIconSvgTab').hide();
            $(`.ppsgenIconSvgTab[data-tab="${tab}"]`).show();

            $('.ppsgenIconSvgSearch').val(icon);
          }
        }
      }

      renderIcons();

      $('#ppsgenIconSvgOverlay').show();
    }

    function closeOverlay() {
      $('#ppsgenIconSvgOverlay').hide();
      currentTargetInput = null;
    }

    $('.ppsgenShowUndrIconBtn').on('click', function () {
      const target = $(this).data('target');

      openOverlay(target);
    });

    $('.ppsgenIconSvgClose, .ppsgenIconSvgOverlayBg').on('click', function () {
      closeOverlay();
    });

    $('.ppsgenIconSvgSearch').on('input', function () {
      currentPage = 1;

      renderIcons();
    });

    $('.ppsgenIconSvgTabs div[data-tab]').on('click', function () {
      const tab = $(this).data('tab');

      $('.ppsgenIconSvgTabs div').removeClass('active');
      $(this).addClass('active');

      $('.ppsgenIconSvgTab').hide();
      $(`.ppsgenIconSvgTab[data-tab="${tab}"]`).show();

      currentPage = 1;

      renderIcons();
    });

    $('input[name="svg_icon_color"]').on('input', function () {
      const color = $(this).val();

      $('.ppsgenIconSvgItem svg').each(function () {
        $(this).css('--primary-svg-color', color);
      });
    });

    $('.ppsgenIconSvgTabs div').first().click();
  });
});

jQuery(document).ready(function ($) {
  let bgMediaFrame = null;
  let bgAssetTarget = null;

  function getBgAssets() {
    if (typeof ppsgenAjax === 'undefined' || !Array.isArray(ppsgenAjax.background_assets)) {
      return [];
    }
    return ppsgenAjax.background_assets;
  }

  function normalizeMediaPath(url) {
    if (!url) {
      return '';
    }
    try {
      const parsed = new URL(url, window.location.origin);
      if (parsed.origin === window.location.origin) {
        return parsed.pathname + parsed.search;
      }
    } catch (e) {}
    return url;
  }

  function getPreviewUrl(path) {
    if (!path) {
      return '';
    }
    if (/^https?:\/\//i.test(path) || path.indexOf('//') === 0) {
      return path;
    }
    if (path.charAt(0) === '/') {
      return window.location.origin + path;
    }
    return window.location.origin + '/' + path.replace(/^\/+/, '');
  }

  function updateBgPreview($picker) {
    const value = ($picker.find('.ppsgenBgImageInput').val() || '').trim();
    const $preview = $picker.find('.ppsgenBgImagePreview');
    if (!value) {
      $preview.attr('src', '').hide();
      $picker.removeClass('ppsgenBgImagePickerHasPreview');
      return;
    }
    $preview.attr('src', getPreviewUrl(value)).show();
    $picker.addClass('ppsgenBgImagePickerHasPreview');
  }

  function setBgPickerValue($picker, value) {
    $picker.find('.ppsgenBgImageInput').val(value).trigger('input').trigger('change');
    updateBgPreview($picker);
  }

  function ensureBgAssetOverlay() {
    if ($('#ppsgenBgAssetOverlay').length) {
      return;
    }

    $('body').append(
      '<div id="ppsgenBgAssetOverlay" class="ppsgenBgAssetOverlay" style="display:none;">' +
        '<div class="ppsgenBgAssetOverlayBg"></div>' +
        '<div class="ppsgenBgAssetBox">' +
          '<div class="ppsgenBgAssetHeader">' +
            '<input type="search" class="ppsgenBgAssetSearch" placeholder="' + ppsgenT('Search images') + '" />' +
            '<button type="button" class="ppsgenBgAssetClose" aria-label="' + ppsgenT('Close') + '">&times;</button>' +
          '</div>' +
          '<div class="ppsgenBgAssetGrid"></div>' +
        '</div>' +
      '</div>'
    );
  }

  function renderBgAssets() {
    ensureBgAssetOverlay();
    const assets = getBgAssets();
    const query = ($('#ppsgenBgAssetOverlay .ppsgenBgAssetSearch').val() || '').toLowerCase();
    const $grid = $('#ppsgenBgAssetOverlay .ppsgenBgAssetGrid');
    $grid.empty();

    const filtered = assets.filter(function (asset) {
      const haystack = ((asset.label || '') + ' ' + (asset.source || '') + ' ' + (asset.path || '')).toLowerCase();
      return query === '' || haystack.indexOf(query) !== -1;
    });

    if (!filtered.length) {
      $grid.append('<div class="ppsgenBgAssetEmpty">' + ppsgenT('No images found.') + '</div>');
      return;
    }

    filtered.forEach(function (asset) {
      const $item = $('<button type="button" class="ppsgenBgAssetItem"></button>');
      $('<span class="ppsgenBgAssetThumb"></span>').append($('<img alt="" />').attr('src', asset.preview || asset.path)).appendTo($item);
      $('<span class="ppsgenBgAssetName"></span>').text(asset.label || asset.path).appendTo($item);
      $('<span class="ppsgenBgAssetSource"></span>').text(asset.source || '').appendTo($item);
      $item.on('click', function () {
        if (bgAssetTarget) {
          setBgPickerValue(bgAssetTarget, asset.path || '');
        }
        closeBgAssetOverlay();
      });
      $grid.append($item);
    });
  }

  function openBgAssetOverlay($picker) {
    const assets = getBgAssets();
    if (!assets.length) {
      window.alert(ppsgenT('No background images are available.'));
      return;
    }
    bgAssetTarget = $picker;
    ensureBgAssetOverlay();
    $('#ppsgenBgAssetOverlay .ppsgenBgAssetSearch').val('');
    renderBgAssets();
    $('#ppsgenBgAssetOverlay').show();
  }

  function closeBgAssetOverlay() {
    $('#ppsgenBgAssetOverlay').hide();
    bgAssetTarget = null;
  }

  $('.ppsgenBgImagePicker').each(function () {
    updateBgPreview($(this));
  });

  $(document).on('input change', '.ppsgenBgImageInput', function () {
    updateBgPreview($(this).closest('.ppsgenBgImagePicker'));
  });

  $(document).on('click', '.ppsgenBgMediaBtn', function () {
    const $picker = $(this).closest('.ppsgenBgImagePicker');
    if (typeof wp === 'undefined' || !wp.media) {
      window.alert(ppsgenT('WordPress Media Library is not available on this page.'));
      return;
    }

    bgMediaFrame = wp.media({
      title: ppsgenT('Select background image'),
      button: {
        text: ppsgenT('Use image'),
      },
      multiple: false,
      library: {
        type: 'image',
      },
    });

    bgMediaFrame.on('select', function () {
      const attachment = bgMediaFrame.state().get('selection').first().toJSON();
      setBgPickerValue($picker, normalizeMediaPath(attachment.url || ''));
    });

    bgMediaFrame.open();
  });

  $(document).on('click', '.ppsgenBgAssetsBtn', function () {
    openBgAssetOverlay($(this).closest('.ppsgenBgImagePicker'));
  });

  // CES 2.3.0 picker: × clears the image, "Image URL" shows the path field, an empty tile opens the Media Library
  $(document).on('click', '.cesImgPickRemove', function (e) {
    e.preventDefault();
    e.stopPropagation();
    setBgPickerValue($(this).closest('.ppsgenBgImagePicker'), '');
  });
  $(document).on('click', '.cesImgPickUrlToggle', function () {
    const $picker = $(this).closest('.ppsgenBgImagePicker');
    const $box = $picker.find('.cesImgPickUrl');
    const open = $box.prop('hidden');
    $box.prop('hidden', !open);
    $(this).attr('aria-expanded', open ? 'true' : 'false');
    if (open) $box.find('.ppsgenBgImageInput').trigger('focus');
  });
  $(document).on('click', '.cesImgPickTile', function (e) {
    const $picker = $(this).closest('.ppsgenBgImagePicker');
    if ($(e.target).closest('.cesImgPickRemove').length || $picker.hasClass('ppsgenBgImagePickerHasPreview')) return;
    $picker.find('.ppsgenBgMediaBtn').trigger('click');
  });

  $(document).on('click', '.ppsgenBgAssetClose, .ppsgenBgAssetOverlayBg', function () {
    closeBgAssetOverlay();
  });

  $(document).on('input', '.ppsgenBgAssetSearch', function () {
    renderBgAssets();
  });
});

jQuery(document).ready(function ($) {
  function getGoogleFontName(value) {
    if (!value || value.indexOf('google:') !== 0) {
      return '';
    }
    return value.substring(7).trim();
  }

  function loadGoogleFont(font) {
    if (!font) {
      return;
    }
    const id = 'ppsgen-google-font-' + font.toLowerCase().replace(/[^a-z0-9]+/g, '-');
    if (document.getElementById(id)) {
      return;
    }
    const link = document.createElement('link');
    link.id = id;
    link.rel = 'stylesheet';
    link.href = 'https://fonts.googleapis.com/css?family=' + encodeURIComponent(font).replace(/%20/g, '+') + '&display=swap';
    document.head.appendChild(link);
  }

  function updateFontFamilyPreview($select) {
    const value = $select.val() || '';
    const googleFont = getGoogleFontName(value);
    const $selected = $select.find('option:selected');
    const label = googleFont || $selected.text() || 'Aa';
    const $preview = $select.closest('.ppsgenFontFamilyPicker').find('.ppsgenFontFamilyPreview');
    const $previewText = $preview.find('.ppsgenFontFamilyPreviewText');

    if (googleFont) {
      loadGoogleFont(googleFont);
      $preview.css('font-family', '"' + googleFont.replace(/"/g, '') + '", sans-serif');
    } else {
      const selectedStyle = $selected.attr('style') || '';
      const match = selectedStyle.match(/font-family\\s*:\\s*([^;]+)/i);
      $preview.css('font-family', match ? match[1] : '');
    }

    $previewText.text(label === 'Default' || value === '' ? 'Aa' : label);
  }

  $('.ppsgenFontFamilySelect').each(function () {
    updateFontFamilyPreview($(this));
  });

  $(document).on('change', '.ppsgenFontFamilySelect', function () {
    updateFontFamilyPreview($(this));
  });
});

// Editor header Live switch mirrors the item's "Enabled" toggle inside the form, so Save stores it as before
jQuery(document).ready(function ($) {
  $('.ppsgenEditorLive[data-live-target]').each(function () {
    const $wrap = $(this);
    const $header = $wrap.find('.ppsgenEditorLiveInput');
    const $text = $wrap.find('.ppsgenEditorLiveText');
    const $inner = $('input[type="checkbox"][name="' + $wrap.data('live-target') + '"]').first();
    if (!$inner.length) {
      $wrap.hide();
      return;
    }
    function paint(isOn) {
      $header.prop('checked', isOn);
      $text.text(isOn ? $text.data('on') : $text.data('off'));
      $wrap.toggleClass('ppsgenEditorLiveOn', isOn);
    }
    paint($inner.is(':checked'));
    $header.on('change', function () {
      const isOn = $header.is(':checked');
      $inner.prop('checked', isOn).trigger('change');
      paint(isOn);
      $wrap.addClass('ppsgenEditorLiveDirty');
    });
    $inner.on('change', function () {
      paint($inner.is(':checked'));
    });
  });
});

// Settings › Email sending: real test email through the default sending method
jQuery(document).ready(function ($) {
  $('.ppsgenSendTestEmailBtn').on('click', function (e) {
    e.preventDefault();
    const $btn = $(this);
    const $card = $btn.closest('.ppsgenEmailStatusCard');
    const $result = $card.find('.ppsgenEmailTestResult');
    const label = $btn.text();
    $btn.prop('disabled', true).text($btn.data('sending'));
    $.post(ajaxurl, {
      action: 'sendTestEmail',
      mod: 'dashboard',
      plugin: 'ppsgen',
      nonce_code: ppsgenAjax.nonce,
    })
      .done(function (response) {
        const data = response && response.data ? response.data : {};
        $result.text(data.message || '');
        $card.toggleClass('ppsgenEmailTestFailed', !(response && response.success));
      })
      .fail(function () {
        $result.text(ppsgenAjax.notice_statuses.error.default);
        $card.addClass('ppsgenEmailTestFailed');
      })
      .always(function () {
        $btn.prop('disabled', false).text(label);
      });
  });
});

// License ends soon: "Remind me later" hides the notice until the next milestone (14 or 7 days)
jQuery(document).on('click', '.ppsgenProLicenseExpiryDismiss', function (e) {
  e.preventDefault();
  const $link = jQuery(this);
  $link.closest('.ppsgenProLicenseStateNotice').slideUp(150);
  jQuery.post(ajaxurl, {
    plugin: 'ppsgen',
    mod: 'dashboard',
    action: 'dismissLicenseExpiryNotice',
    milestone: $link.data('milestone'),
    nonce_code: (window.ppsgenAjax && window.ppsgenAjax.nonce) || '',
  });
});

// Optional anonymous usage data: the one-time question and the Settings › Usage data switch
function ppsgenSetUsageTracking(value) {
  return jQuery.post(ajaxurl, {
    plugin: 'ppsgen',
    mod: 'dashboard',
    action: 'setUsageTracking',
    value: value,
    nonce_code: (window.ppsgenAjax && window.ppsgenAjax.nonce) || '',
  });
}
jQuery(document).on('click', '.ppsgenUsageChoice', function () {
  const $card = jQuery(this).closest('.ppsgenUsageAsk');
  $card.find('.ppsgenUsageChoice').prop('disabled', true);
  ppsgenSetUsageTracking(jQuery(this).data('value')).always(function (response) {
    const msg = response && response.data && response.data.message;
    $card.html(jQuery('<p class="ppsgenMuted"></p>').text(msg || ''));
    setTimeout(function () {
      $card.slideUp(200);
    }, 2500);
  });
});
jQuery(document).on('change', '.ppsgenUsageToggle', function () {
  const $input = jQuery(this);
  const enabled = $input.is(':checked');
  const $label = $input.closest('.ppsgenUsageSwitch');
  $input.prop('disabled', true);
  ppsgenSetUsageTracking(enabled ? 'yes' : 'no')
    .done(function (response) {
      if (response && response.success) {
        $label.toggleClass('ppsgenEditorLiveOn', enabled);
        $label.find('.ppsgenEditorLiveText').text(enabled ? ppsgenT('Sharing anonymous counts') : ppsgenT('Not sharing'));
      } else {
        $input.prop('checked', !enabled);
      }
    })
    .fail(function () {
      $input.prop('checked', !enabled);
    })
    .always(function () {
      $input.prop('disabled', false);
    });
});

// Settings › Email sending: look up the sending domain's SPF / DMARC records again
jQuery(document).on('click', '.ppsgenRecheckDomain', function () {
  const $btn = jQuery(this);
  $btn.prop('disabled', true).text($btn.data('busy') || $btn.text());
  jQuery
    .post(ajaxurl, { plugin: 'ppsgen', mod: 'dashboard', action: 'recheckEmailDomain', nonce_code: (window.ppsgenAjax && window.ppsgenAjax.nonce) || '' })
    .always(function () {
      window.location.reload();
    });
});

// Home › This month: monthly summary email
function ppsgenMonthlyReport(data) {
  return jQuery
    .post(ajaxurl, jQuery.extend({ plugin: 'ppsgen', mod: 'dashboard', action: 'setMonthlyReport', nonce_code: (window.ppsgenAjax && window.ppsgenAjax.nonce) || '' }, data))
    .done(function (response) {
      jQuery().ppsgenShowPopupNotice({ status: response && response.success ? 'success' : 'error', msg: (response && response.data && response.data.message) || '', fadeOutTime: 5000 });
    });
}
jQuery(document).on('change', '.ppsgenMonthlyReportToggle', function () {
  ppsgenMonthlyReport({ enabled: jQuery(this).is(':checked') ? 1 : 0 });
});
jQuery(document).on('click', '.ppsgenMonthlyReportSample', function (e) {
  e.preventDefault();
  ppsgenMonthlyReport({ sample: 1 });
});

// CES 2.3.0 smart tags (popup builder › Title / Text): a chip puts its tag at the cursor
jQuery(document).on('click', '.cesSmartChip', function (e) {
  e.preventDefault();
  const tag = this.getAttribute('data-tag') || '';
  const target = (this.closest('.cesSmartChips') || {}).getAttribute ? this.closest('.cesSmartChips').getAttribute('data-for') : '';
  const editor = target && window.tinymce ? window.tinymce.get(target) : null;
  if (editor && !editor.isHidden()) {
    editor.focus();
    editor.insertContent(tag);
    editor.fire('change');
    return;
  }
  const row = this.closest('.ppsgenComponentOption');
  const field = row ? row.querySelector('input[name="' + target + '"], textarea[name="' + target + '"], textarea#' + target) : null;
  if (!field) return;
  const start = typeof field.selectionStart === 'number' ? field.selectionStart : field.value.length;
  const end = typeof field.selectionEnd === 'number' ? field.selectionEnd : start;
  field.value = field.value.slice(0, start) + tag + field.value.slice(end);
  field.focus();
  try {
    field.setSelectionRange(start + tag.length, start + tag.length);
  } catch (err) {}
  jQuery(field).trigger('input').trigger('change').trigger('keyup');
});

// CES 2.3.0 secret fields (webhook secret): the eye shows or hides the value
jQuery(document).on('click', '.cesSecretEye', function (e) {
  e.preventDefault();
  const input = this.parentNode.querySelector('input');
  if (!input) return;
  const show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  this.setAttribute('aria-label', show ? this.getAttribute('data-hide') : this.getAttribute('data-show'));
  this.setAttribute('aria-pressed', show ? 'true' : 'false');
  const icon = this.querySelector('.dashicons');
  if (icon) icon.className = 'dashicons ' + (show ? 'dashicons-hidden' : 'dashicons-visibility');
});

// CES PRO 2.3.0 popup › Options › Quiz results: "+ Add result" copies a card (empty), × removes one (the last one is
// emptied instead)
jQuery(document).on('click', '.cesQrAdd', function (e) {
  e.preventDefault();
  const list = this.parentNode.querySelector('.cesQrList');
  const cards = list ? list.querySelectorAll('.cesQr') : [];
  if (!cards.length) return;
  let next = 0;
  cards.forEach((c) => {
    next = Math.max(next, parseInt(c.getAttribute('data-index'), 10) + 1 || 0);
  });
  const card = cards[cards.length - 1].cloneNode(true);
  card.setAttribute('data-index', String(next));
  card.querySelectorAll('input, select').forEach((el) => {
    el.name = el.name.replace(/\[quiz_results\]\[\d+\]/, '[quiz_results][' + next + ']');
    if (el.tagName === 'SELECT') el.selectedIndex = 0;
    else el.value = '';
  });
  list.appendChild(card);
  const first = card.querySelector('input');
  if (first) first.focus();
  jQuery(first).trigger('change');
});
jQuery(document).on('click', '.cesQrX', function (e) {
  e.preventDefault();
  const card = this.closest('.cesQr');
  const list = card ? card.parentNode : null;
  if (!card || !list) return;
  if (list.querySelectorAll('.cesQr').length > 1) {
    const any = card.querySelector('input');
    card.remove();
    jQuery(list.querySelector('input') || any).trigger('change');
  } else {
    card.querySelectorAll('input, select').forEach((el) => {
      if (el.tagName === 'SELECT') el.selectedIndex = 0;
      else el.value = '';
    });
    jQuery(card.querySelector('input')).trigger('change');
  }
});

// Quiz results: the row shows up as soon as an answer gets Quiz points; the folded label counts the results
jQuery(document).on('input change', 'input[name="quiz_score"]', function () {
  if (String(this.value || '').trim() !== '') jQuery('.cesQuizResults.cesQuizOff').removeClass('cesQuizOff');
});
jQuery(document).on('input change click', '.cesQuizResults', function () {
  const row = this;
  setTimeout(() => {
    const n = [...row.querySelectorAll('.cesQr')].filter((c) => [...c.querySelectorAll('.cesQrScore input')].some((i) => String(i.value || '').trim() !== '')).length;
    const count = row.querySelector('.cesQuizCount');
    if (count) count.textContent = n > 0 ? ' · ' + n : '';
  }, 0);
});

// CES 2.3.2: the pencil next to the name in the editor header (modules/dashboard/tpl/rename_button.php) renames the
// popup, form, newsletter, automation or email template at once: Enter or the tick saves, Esc or the cross cancels,
// clicking elsewhere saves a changed name. The name field inside the editor follows, and typing there changes the header.
jQuery(function ($) {
  const nameOf = ($box) => $box.siblings('.ppsgenModulePageTitleName').first();
  const fieldOf = ($box) => {
    const field = String($box.data('field') || '');
    return field ? $('[name="' + field.replace(/"/g, '') + '"]') : $();
  };
  const close = ($box) => {
    $box.removeClass('cesRenaming').find('.cesRenameEdit').prop('hidden', true);
    $box.find('.cesRenameMsg').text('');
    nameOf($box).prop('hidden', false);
    $box.find('.cesRenameBtn').prop('hidden', false).trigger('focus');
  };
  const start = ($box) => {
    const $input = $box.find('.cesRenameInput');
    $input.val($.trim(nameOf($box).text())).prop('disabled', false);
    nameOf($box).prop('hidden', true);
    $box.find('.cesRenameBtn').prop('hidden', true);
    $box.addClass('cesRenaming').find('.cesRenameEdit').prop('hidden', false);
    $box.find('.cesRenameMsg').text('');
    $input.trigger('focus').trigger('select');
  };
  const save = ($box) => {
    if ($box.data('cesRenameBusy')) {
      return;
    }
    const $input = $box.find('.cesRenameInput');
    const name = $.trim(String($input.val() || ''));
    if (name === $.trim(nameOf($box).text())) {
      close($box);
      return;
    }
    if (name === '') {
      $box.find('.cesRenameMsg').text($box.data('empty') || '');
      $input.trigger('focus');
      return;
    }
    $box.data('cesRenameBusy', true);
    $box.find('input, button').prop('disabled', true);
    $.post(ajaxurl, {
      plugin: 'ppsgen',
      mod: 'dashboard',
      action: 'renameItem',
      type: $box.data('type'),
      id: $box.data('id'),
      name: name,
      nonce_code: (window.ppsgenAjax && window.ppsgenAjax.nonce) || '',
    })
      .done((res) => {
        if (res && res.success && res.data) {
          nameOf($box).text(res.data.name);
          fieldOf($box).val(res.data.name);
          close($box);
          return;
        }
        $box.find('.cesRenameMsg').text((res && res.data && res.data.message) || $box.data('failed') || '');
      })
      .fail(() => $box.find('.cesRenameMsg').text($box.data('failed') || ''))
      .always(() => {
        $box.data('cesRenameBusy', false);
        $box.find('input, button').prop('disabled', false);
        if ($box.hasClass('cesRenaming')) {
          $input.trigger('focus');
        }
      });
  };
  $(document).on('click', '.cesRenameBtn', function () {
    start($(this).closest('.cesRename'));
  });
  // a click on the name itself opens it for renaming too
  $(document).on('click', '.ppsgenModulePageTitle .ppsgenModulePageTitleName', function () {
    const $box = $(this).siblings('.cesRename').first();
    if ($box.length) {
      start($box);
    }
  });
  $(document).on('click', '.cesRenameOk', function () {
    save($(this).closest('.cesRename'));
  });
  $(document).on('click', '.cesRenameNo', function () {
    close($(this).closest('.cesRename'));
  });
  $(document).on('input', '.cesRenameInput', function () {
    $(this).closest('.cesRename').find('.cesRenameMsg').text('');
  });
  $(document).on('keydown', '.cesRenameInput', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      save($(this).closest('.cesRename'));
    } else if (e.key === 'Escape') {
      e.preventDefault();
      close($(this).closest('.cesRename'));
    }
  });
  $(document).on('focusout', '.cesRename', function (e) {
    const $box = $(this);
    if ($box.hasClass('cesRenaming') && !(e.relatedTarget && this.contains(e.relatedTarget))) {
      setTimeout(() => {
        if ($box.hasClass('cesRenaming') && !$box[0].contains(document.activeElement)) {
          save($box);
        }
      }, 0);
    }
  });
  // the name field of the editor: what is typed there shows in the header at once
  $('.cesRename').each(function () {
    const $box = $(this);
    const field = String($box.data('field') || '');
    if (field) {
      $(document).on('input', '[name="' + field.replace(/"/g, '') + '"]', function () {
        const value = $.trim(String($(this).val() || ''));
        if (value !== '') {
          nameOf($box).text(value);
        }
      });
    }
  });
});
