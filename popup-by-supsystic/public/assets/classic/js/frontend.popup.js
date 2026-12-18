var g_ppsWindowLoaded = false,
  g_ppsIsPageCached = false,
  g_ppsIsPageCachedChecked = false,
  g_ppsShowCallbacks = {},
  g_ppsClks = {};
jQuery(document).ready(function () {
  if (typeof ppsPopupsFromFooter !== 'undefined' && ppsPopupsFromFooter && ppsPopupsFromFooter.length) {
    ppsPopups = typeof ppsPopups === 'undefined' ? [] : ppsPopups;
    ppsPopups = ppsPopups.concat(ppsPopupsFromFooter);
  }
  // The same popup can come twice on a page (its own rules and a shortcode or block placed there): set it up once
  if (typeof ppsPopups !== 'undefined' && ppsPopups && ppsPopups.length) {
    var ppsSeenIds = {};
    ppsPopups = ppsPopups.filter(function (p) {
      if (!p || ppsSeenIds[p.id]) {
        return false;
      }
      ppsSeenIds[p.id] = true;
      return true;
    });
  }
  jQuery(document).trigger('ppsBeforePopupsStartInit', ppsPopups);
  if (typeof ppsPopups !== 'undefined' && ppsPopups && ppsPopups.length) {
    ppsInitBgOverlay();
    jQuery(document).trigger('ppsBeforePopupsInit', ppsPopups);
    for (var i = 0; i < ppsPopups.length; i++) {
      // If in popups lists exist groups, we need combine it to one wrapper for owl-carousel
      if (ppsPopups[i].params.main.groups && ppsPopups[i].params.main.groups.length > 0) {
        for (var y = 0; y < ppsPopups[i].params.main.groups.length; y++) {
          var newGroupDiv = 'ppsGroupWrapper-' + ppsPopups[i].params.main.groups[y];
          var className = newGroupDiv;
          if (jQuery('.' + className).length > 0) {
            jQuery('.' + className).append(ppsPopups[i].rendered_html);
            jQuery('#ppsPopupShell_' + ppsPopups[i].view_id)
              .find('.ppsPopupClose')
              .remove();
          } else {
            newGroupDiv = '<div class="owl-carousel ppsGroupWrappers ' + className + '"/>';
            jQuery('body').append(newGroupDiv);
            jQuery('.' + className).append(ppsPopups[i].rendered_html);
            jQuery('#ppsPopupShell_' + ppsPopups[i].view_id)
              .find('.ppsPopupClose')
              .remove();
            jQuery('.' + className)
              .wrapAll('<div class="ppsGroupOverlay"></div>')
              .wrapAll('<div class="ppsGroupSubOverlay"></div>');
            jQuery('.ppsGroupSubOverlay').append('<div class="ppsGroupOverlayClose"></div>');
            jQuery('body').on('click', '.ppsGroupOverlayClose', function () {
              jQuery(this).closest('.ppsGroupOverlay').fadeOut();
            });
          }
        }
        // Bind our events
        ppsMovePopupStyles(ppsPopups[i]); /* Move back from replaced style tags - to normal style tag */
        ppsBindPopupLoad(ppsPopups[i]);
        // If one pop-up window is displayed, then others from this group should be displayed in owl-carousel.
        ppsBindPopupShow(ppsPopups[i]);
        ppsBindPopupActions(ppsPopups[i]);
        // In this case close button - secondary option
        ppsBindPopupClose(ppsPopups[i]);
        ppsBindPopupSubscribers(ppsPopups[i]);
        ppsBindPopupForceShow(ppsPopups[i]);
      } else {
        // If we don't use groups
        jQuery('body').append(ppsPopups[i].rendered_html);
        ppsMovePopupStyles(ppsPopups[i]); /* Move back from replaced style tags - to normal style tag */
        ppsBindPopupLoad(ppsPopups[i]);
        ppsBindPopupShow(ppsPopups[i]);
        ppsBindPopupActions(ppsPopups[i]);
        ppsBindPopupClose(ppsPopups[i]);
        ppsBindPopupSubscribers(ppsPopups[i]);
        ppsBindPopupForceShow(ppsPopups[i]);
      }
    }

    jQuery('.ppsGroupWrappers')
      .find('link, img.ppsPopupPreloadImg')
      .each(function () {
        var newCloneItem = jQuery(this).clone();
        jQuery(this).remove();
        jQuery('body').append(newCloneItem);
      });
    jQuery('.ppsGroupWrappers')
      .find('.ppsPopupShell')
      .each(function (index) {
        jQuery(this).css({ display: 'block', position: 'relative', left: 'inherit', right: 'inherit', top: 'inherit', bottom: 'inherit' });
      });
    //Init owl-carousel for all created groups
    jQuery('.ppsGroupWrappers').each(function (index) {
      var owlCarousel = jQuery(this).owlCarousel({
        responsiveClass: true,
        loop: false,
        rewind: true,
        responsive: {
          0: {
            items: 1,
            nav: true,
            loop: false,
          },
        },
      });
      owlCarousel.each(function (index) {
        jQuery(this).find('.owl-nav, .owl-dots').wrapAll("<div class='owl-controls'></div>");
      });
    });

    _ppsBindOnElementClickPopups();
    _ppsBindClickHrefSaving();
    /* To make sure - that we checked all elements, even those who loaded later then current code run */
    setTimeout(_ppsBindOnElementClickPopups, 300);
    jQuery(document).trigger('ppsAfterPopupsInit', ppsPopups);
    jQuery(window).resize(function () {
      for (var i = 0; i < ppsPopups.length; i++) {
        if (ppsPopups[i].is_visible) {
          _ppsPositionPopup({ popup: ppsPopups[i] });
          _ppsCloseBtnListenersSafari({ popup: ppsPopups[i] });
        }
      }
    });
    /* For case when for some reason jQuery(window).load() will not trigger -
        make it work correctly with re-position and re-sizing in any case */
    setTimeout(function () {
      g_ppsWindowLoaded = true;
    }, 5000);
  }
});
jQuery(window).on('load', function () {
  g_ppsWindowLoaded = true;
  for (var i = 0; i < ppsPopups.length; i++) {
    if (ppsPopups[i].is_visible) {
      _ppsPositionPopup({ popup: ppsPopups[i] });
    }
  }
});
function _ppsAddPopUpClick(popupId, btn) {
  g_ppsClks[popupId] = btn;
}
function _ppsGetPopUpClick(popupId) {
  return g_ppsClks[popupId];
}
function _ppsCheckPopupOnFollowClk(lnk) {
  var href = lnk.href,
    hash = lnk.hash,
    wndLocation = window.location.href,
    wndHash = window.location.hash;
  if (hash) {
    if (hash && hash != '') {
      href = str_replace(href, hash, '');
    }
    if (wndHash && wndHash != '') {
      wndLocation = str_replace(wndLocation, wndHash, '');
    }
    if (strpos(href, '/', href.length - 1) !== false) {
      href = href.substr(0, href.length - 1);
    }
    if (strpos(wndLocation, '/', wndLocation.length - 1) !== false) {
      wndLocation = wndLocation.substr(0, wndLocation.length - 1);
    }
    if (wndLocation == href) {
      setTimeout(function () {
        toeReload();
      }, 100);
    }
  }
}
function _ppsBindOnElementClickPopups() {
  var $clickOnLinks = jQuery('[href*="#ppsShowPopUp_"]:not(.ppsClickBinded)');
  if ($clickOnLinks && $clickOnLinks.length) {
    $clickOnLinks
      .each(function () {
        jQuery(this).click(function () {
          var popupId = jQuery(this).attr('href');
          if (popupId && popupId != '') {
            popupId = popupId.split('_');
            popupId = popupId[1] ? parseInt(popupId[1]) : 0;
            if (popupId) {
              var popup = ppsGetPopupById(popupId);
              if (popup && popup.params.main.show_on == 'link_follow') {
                _ppsCheckPopupOnFollowClk(this);
                return true;
              }
              _ppsAddPopUpClick(popupId, this);
              if (!_ppsPopupBindDelay(popupId, 'show_on_click_on_el_delay', 'show_on_click_on_el_enb_delay')) {
                ppsShowPopup(popupId);
              }
            } else {
              _ppsCheckPopupOnFollowClk(this);
              return true;
            }
          }
          return false;
        });
      })
      .addClass('ppsClickBinded');
  }
  var $clickOnMenuItems = jQuery('[title*="#ppsShowPopUp_"]:not(.ppsClickBinded)'); /* You can also set this in title - for menu items for example */
  if ($clickOnMenuItems && $clickOnMenuItems.length) {
    $clickOnMenuItems
      .each(function () {
        var title = jQuery(this).attr('title'),
          matched = title.match(/#ppsShowPopUp_(\d+)/);
        if (matched && matched.length == 2) {
          var popupId = parseInt(matched[1]);
          if (popupId) {
            jQuery(this)
              .data('popup-id', popupId)
              .attr('title', str_replace(title, matched[0], ''))
              .click(function () {
                var popupId = jQuery(this).data('popup-id');
                _ppsAddPopUpClick(popupId, this);
                if (!_ppsPopupBindDelay(popupId, 'show_on_click_on_el_delay', 'show_on_click_on_el_enb_delay')) {
                  ppsShowPopup(popupId);
                }
                return false;
              });
          }
        }
      })
      .addClass('ppsClickBinded');
  }
}
function ppsMovePopupStyles(popup) {
  var $style = jQuery('<style type="text/css" />'),
    $replacerTag = jQuery('#ppsPopupStylesHidden_' + popup.view_id);
  $style.appendTo('body').html($replacerTag.html());
  $replacerTag.remove();
}
function ppsBindPopupLoad(popup) {
  var preloadImgs = jQuery('.ppsPopupPreloadImg_' + popup.view_id);
  popup._imgsCount = preloadImgs.length;
  if (popup._imgsCount) {
    popup._imgsLoaded = false;
    popup._imgsLoadedCount = 0;
    preloadImgs.bind('load error', function () {
      popup._imgsLoadedCount++;
      if (popup._imgsLoadedCount >= popup._imgsCount) {
        popup._imgsLoaded = true;
        var $shell = ppsGetPopupShell(popup);
        $shell.trigger('ppsShowPopupAfterAllImgs', popup);
      }
    });
  } else {
    if (toeInArrayPps(popup.type, ['iframe', 'pdf'])) {
      popup._imgsLoaded = false;
      var $shell = ppsGetPopupShell(popup);
      $shell.find('.ppsMainFrame').bind('load error', function () {
        var wasTriggeredBefore = popup._imgsLoaded;
        popup._imgsLoaded = true;
        if (!wasTriggeredBefore) {
          setTimeout(function () {
            $shell.trigger('ppsShowPopupAfterAllImgs', popup);
          }, 1000); /* This timeout need to be here - to wait until loaded frame will be correctly rendered */
        }
      });
    } else {
      popup._imgsLoaded = true;
    }
  }
  /* Additional re-calculation for case if there are too much images */
  var $shell = ppsGetPopupShell(popup),
    $imgs = $shell.find('img'),
    imgsCnt = $imgs ? $imgs.length : 0;
  if (imgsCnt) {
    if (popup._imgsCount) {
      var substracted = false;
      preloadImgs.each(function () {
        var $preload = jQuery(this),
          preloadSrc = $preload.attr('src');
        $imgs.each(function () {
          var $img = jQuery(this),
            imgSrc = $img.attr('src');
          if (imgSrc == preloadSrc) {
            /*Preload is same as image - don't count it*/
            $imgs = $imgs.filter(this);
            substracted = true;
            return false;
          }
        });
      });
      if (substracted) {
        imgsCnt = $imgs.length;
      }
    }
    if (imgsCnt) {
      $imgs.bind('load error', function () {
        imgsCnt--;
        if (imgsCnt <= 0 && popup.is_visible) {
          _ppsPositionPopup({ shell: $shell, popup: popup, recalc: true });
        }
      });
    }
  }
}
function ppsBindPopupShow(popup) {
  _ppsCheckBindVideo({ popup: popup });
  switch (popup.params.main.show_on) {
    case 'page_load':
      if (!_ppsPopupBindDelay(popup, 'show_on_page_load_delay', 'show_on_page_load_enb_delay')) {
        if (popup.type == 'fb_like') {
          /* FB Like will be rendered right after all widget content - will be loaded */
          popup.render_with_fb_load = true;
        } else {
          ppsCheckShowPopup(popup);
        }
      }
      break;
    case 'click_on_page':
      jQuery(document).click(function () {
        if (!popup.click_on_page_displayed) {
          ppsCheckShowPopup(popup);
          popup.click_on_page_displayed = true;
        }
      });
      break;
    case 'click_on_element':
      /* @see _ppsBindOnElementClickPopups() */
      break;
    case 'scroll_window':
      jQuery(window).scroll(function () {
        if (parseInt(popup.params.main.show_on_scroll_window_enb_perc_scroll)) {
          var percScroll = parseInt(popup.params.main.show_on_scroll_window_perc_scroll);
          if (percScroll) {
            var docHt = jQuery(document).height(),
              wndHt = jQuery(window).height(),
              wndScrollPos = jQuery(window).scrollTop(),
              wndScrollHt = docHt - wndHt,
              currScrollPerc = (wndScrollPos * 100) / wndScrollHt;
            if (wndScrollHt > 0 && currScrollPerc < percScroll) {
              return;
            }
          }
        }
        if (!popup.scroll_window_displayed) {
          var delay = 0;
          if (popup.params.main.show_on_scroll_window_enb_delay && parseInt(popup.params.main.show_on_scroll_window_enb_delay)) {
            popup.params.main.show_on_scroll_window_delay = parseInt(popup.params.main.show_on_scroll_window_delay);
            if (popup.params.main.show_on_scroll_window_delay) {
              delay = popup.params.main.show_on_scroll_window_delay * 1000;
            }
          }
          if (delay) {
            setTimeout(function () {
              ppsCheckShowPopup(popup);
            }, delay);
          } else {
            ppsCheckShowPopup(popup);
          }
          popup.scroll_window_displayed = true;
        }
      });
      break;
  }
}
function ppsBindPopupClose(popup) {
  /* For now - only one method - click on close btn */
  var $shell = ppsGetPopupShell(popup);
  $shell.find('.ppsPopupClose').click(function () {
    ppsClosePopup(popup);
    return false;
  });
}
function ppsBindPopupSubscribers(popup) {
  if (popup.params.tpl.enb_subscribe) {
    var $shell = ppsGetPopupShell(popup),
      $form = $shell.find('.ppsSubscribeForm'),
      $inFormCloseBtn = $form.find('.ppsPopupClose');
    switch (popup.params.tpl.sub_dest) {
      case 'aweber':
        /* No ajax action here */
        break;
      case 'wordpress':
      case 'mailchimp':
      case 'mailpoet':
      default:
        $form.submit(function () {
          var submitBtn = jQuery(this).find('input[type=submit]'),
            self = this,
            msgEl = jQuery(this).find('.ppsSubMsg');
          submitBtn.attr('disabled', 'disabled');
          jQuery(this).sendFormPps({
            msgElID: msgEl,
            onSuccess: function (res) {
              jQuery(self).find('input[type=submit]').removeAttr('disabled');
              if (!res.error) {
                var parentShell = jQuery(self).parents('.ppsSubscribeShell'),
                  closeInsideBtn = jQuery(self).find('.ppsPopupClose'); /* Close button can be inside form - we can't remove it, because in this case user will not be able to close PopUp */
                if (closeInsideBtn && closeInsideBtn.length) {
                  closeInsideBtn.appendTo(parentShell);
                }
                msgEl.appendTo(parentShell);
                jQuery(self).animateRemovePps(300, function () {
                  _ppsPositionPopup({ shell: $shell, popup: popup, recalc: true });
                });
                var $hideAfterSubscribe = $shell.find('.ppsHideAfterSubscribe');
                if ($hideAfterSubscribe && $hideAfterSubscribe.length) {
                  $hideAfterSubscribe.animateRemovePps(300);
                }
                ppsPopupSubscribeSuccess(popup);
                var redirectTo = popup.params.sub_redirect_to_btn_url_href ? popup.params.sub_redirect_to_btn_url_href : false;
                if (!redirectTo && res.data && res.data.redirect) {
                  redirectTo = res.data.redirect;
                }
                if (redirectTo) {
                  toeRedirect(redirectTo, parseInt(popup.params.tpl.sub_redirect_new_wnd));
                }
              } else {
                _ppsPopupAddStat(popup, 'subscribe_error'); /* Save close popup statistics */
                if (res.data && res.data.emailExistsRedirect) {
                  /* Simulate here client side subscribe success if email already exists */
                  ppsPopupSubscribeSuccess(popup, { ignoreSendStat: true });
                  if (res.data.emailExistsRedirect.indexOf('http') !== 0) {
                    res.data.emailExistsRedirect = window.location.href + res.data.emailExistsRedirect;
                  }
                  toeRedirect(res.data.emailExistsRedirect);
                }
              }
            },
          });
          return false;
        });
        break;
    }
    /* If user even press Enter on exit btn in form -let it still submit it.
         Close only if user click it using mouse*/
    if ($inFormCloseBtn && $inFormCloseBtn.length) {
      $inFormCloseBtn.keydown(function (e) {
        if (e.keyCode == 13) {
          /* Enter */
          $form.submit();
          return false;
        }
      });
    }
    /* Required fields validation for Safary browser */
    if (navigator.userAgent.indexOf('Safari') > -1 && !(navigator.userAgent.indexOf('Chrome') > -1)) {
      var forms = $shell.get(0).getElementsByTagName('form');
      if (forms && forms.length) {
        for (var i = 0; i < forms.length; i++) {
          forms[i].noValidate = true;
          forms[i].addEventListener(
            'submit',
            function (event) {
              if (!event.target.checkValidity()) {
                event.preventDefault();
                jQuery(this).find('.ppsSubMsg').addClass('ppsErrorMsg').html('Please fill-in all fields');
              }
            },
            false
          );
        }
      }
    }
  }
}
/**
 * Will check - was popup shown before and it's setting, and deside - should it be shown now or not
 * @param {mixed} popup Popup object or it's ID
 */
function ppsCheckShowPopup(popup, params) {
  if (isNumericPps(popup)) popup = ppsGetPopupById(popup);
  var showKey = 'pps_show_' + popup.id,
    prevShow = getCookiePps(showKey),
    countTimes = popup.params.main.show_to == 'count_times',
    timesShowedKey = 'pps_times_showed_' + popup.id,
    timesShowed = parseInt(getCookiePps(timesShowedKey));
  if (popup.params.main.show_to == 'first_time_visit' && prevShow) return;
  if (countTimes && prevShow && prevShow != '1') {
    var prevShowStamp = new Date(prevShow).getTime(),
      currStamp = new Date().getTime();
    if (prevShowStamp) {
      var diff = (currStamp - prevShowStamp) / 1000, // Miliseconds to seconds
        hour = 3600,
        needShowTimes = parseInt(popup.params.main.count_times_num);
      if (timesShowed && needShowTimes && timesShowed >= needShowTimes) {
        if ((popup.params.main.count_times_mes == 'hour' && diff < hour) || (popup.params.main.count_times_mes == 'day' && diff < 24 * hour) || (popup.params.main.count_times_mes == 'week' && diff < 7 * 24 * hour) || (popup.params.main.count_times_mes == 'month' && diff < 30 * 24 * hour)) {
          return;
        }
        if (timesShowed >= needShowTimes) {
          timesShowed = 0;
        }
      }
    }
  }
  if (!prevShow || countTimes) {
    var saveCookieTime = parseInt(popup.params.main.show_to_first_time_visit_days);
    saveCookieTime = isNaN(saveCookieTime) || countTimes ? 30 : saveCookieTime;
    if (!saveCookieTime) saveCookieTime = null; // Save for current session only
    var saveMark = countTimes ? new Date().toString() : '1';
    setCookiePps('pps_show_' + popup.id, saveMark, saveCookieTime); // Save just flag only in cookie for now
    if (countTimes) {
      setCookiePps(timesShowedKey, timesShowed ? timesShowed + 1 : 1, 30);
    }
  }
  var actionDone = _ppsPopupGetActionDone(popup);
  if (popup.params.main.show_to == 'until_make_action' && actionDone) return;
  if (_ppsCheckDisplayTime(popup)) return;
  if (popup.params.main.show_to == 'until_email_confirm' && typeof ppsCheckEmailConfirmed === 'function' && ppsCheckEmailConfirmed(popup)) {
    return;
  }
  params = params || {};
  params.isUnique = prevShow ? 0 : 1;
  ppsShowPopup(popup, params);
  return false;
}
/**
 * Check popup show time - "Time display settings" in admin area
 * @param {mixed} popup Popup object or it's ID
 */
function _ppsCheckDisplayTime(popup) {
  if (isNumericPps(popup)) popup = ppsGetPopupById(popup);
  if (popup.params.main.enb_show_time && popup.params.main.show_time_from && popup.params.main.show_time_to && popup.params.main.show_time_from != popup.params.main.show_time_to) {
    var timeToNum = function (timeStr) {
      var add = strpos(timeStr, 'pm') !== false ? 12 : 0;
      var time = parseFloat(str_replace(str_replace(str_replace(timeStr, 'am', ''), 'pm', ''), ':', '.'));
      if (toeInArray(time, [12, 12.3]) === -1) {
        time += add;
      } else if (!add) {
        time -= 12;
      }
      return time;
    };
    var timeFrom = timeToNum(popup.params.main.show_time_from),
      timeTo = timeToNum(popup.params.main.show_time_to),
      currDate = new Date(),
      currTime = currDate.getHours() + currDate.getMinutes() / 100;

    if (currTime < timeFrom || currTime > timeTo) {
      return true;
    }
  }
  return false;
}
/**
 * Check - was action done in this popup or not (any action will be checked)
 * @param {mixed} popup Popup object or it's ID
 */
function _ppsPopupGetActionDone(popup) {
  if (isNumericPps(popup)) popup = ppsGetPopupById(popup);
  var actionsKey = 'pps_actions_' + popup.id,
    actions = getCookiePps(actionsKey);
  if (actions) {
    if (popup.type == 'age_verify' && actions.age_verify && popup.params.opts_attrs.btns_number) {
      // Count action done for Age Berify types only if primary was clicked
      // if there are button, marked as primary in admin are.
      // If there are no such - it will be counted as Done for any button
      var primaryBtnExists = false;
      for (var i = 0; i < popup.params.opts_attrs.btns_number; i++) {
        if (popup.params.tpl['is_btn_primary_' + i]) {
          if (i == actions.age_verify) {
            return true;
          }
          primaryBtnExists = true;
        }
      }
      // Do not break anything in current users workflow
      if (primaryBtnExists) return false;
    }
    // TODO: make priority check here - if subscribe enabled and user just shared popup - return false
    return true;
  }
  return false;
}
/**
 * Set done action in popup
 * @param {mixed} popup Popup object or it's ID
 * @param {type} action Action that was done
 */
function _ppsPopupSetActionDone(popup, action, smType, params) {
  params = params || {};
  if (isNumericPps(popup)) popup = ppsGetPopupById(popup);
  smType = smType !== null ? smType : '';
  var actionsKey = 'pps_actions_' + popup.id,
    actions = getCookiePps(actionsKey);
  if (!actions) actions = {};
  // Save btn ID for age verify popups
  if (action == 'age_verify') {
    actions[action] = smType;
  } else actions[action] = 1; // Save only flags for now
  var saveCookieTime = parseInt(popup.params.main.show_to_until_make_action_days);
  saveCookieTime = isNaN(saveCookieTime) ? 30 : saveCookieTime;
  if (!saveCookieTime) saveCookieTime = null; // Save for current session only
  setCookiePps(actionsKey, actions, saveCookieTime);
  if (!params.ignoreSendStat) {
    _ppsPopupAddStat(popup, action, smType);
  }
  jQuery(document).trigger('ppsAfterPopupsActionDone', { popup: popup, action: action, smType: smType });
}
function _ppsPopupAddStat(popup, action, smType, isUnique) {
  if (popup && popup.params && popup.params.tpl.dsbl_stats)
    // Stats is disabled
    return;
  jQuery.sendFormPps({
    msgElID: 'noMessages',
    data: { mod: 'statistics', action: 'add', id: popup.id, type: action, sm_type: smType, is_unique: isUnique, connect_hash: popup.connect_hash },
  });
  jQuery(document).trigger('ppsAfterPopupsStatAdded', { popup: popup, action: action, smType: smType, is_unique: isUnique });
}
function ppsShowPopUpOnClick(popup, element) {
  if (isNumericPps(popup)) popup = ppsGetPopupById(popup);
  _ppsSaveClickHref(popup, jQuery(element));
  ppsShowPopup(popup);
}
function __ppsDisplayShell(params) {
  params.shell.show();
  _ppsTriggerIframeScrollByHash(params);
  setTimeout(function () {
    if (navigator.userAgent.indexOf('Safari') > -1 && navigator.userAgent.indexOf('Chrome') == -1 && params.shell.find('.ppsMainFrame').length) {
      params.shell.css({
        'overflow-y': 'auto',
        '-webkit-overflow-scrolling': 'touch',
        border: params.shell.find('.ppsMainFrame').css('border'),
        'border-radius': params.shell.find('.ppsMainFrame').css('border-radius'),
      });
      params.shell.find('.ppsMainFrame').css({
        width: params.shell.width() + 'px',
        'max-width': params.shell.width() + 'px',
        height: params.shell.height(),
        border: 'none',
        'border-radius': '0',
      });
      _ppsCloseBtnPositionSafari(params);
    }
  }, 10);
  // For FB PopUp only
  if (params.shell.find('.fb-page iframe:first').length > 0) {
    setTimeout(function () {
      _ppsPositionPopup(params);
    }, 500);
  }
}
function __ppsHideShell(params) {
  params.shell.hide();
}
function _ppsTriggerIframeScrollByHash(params) {
  var iframe = params.shell.find('.ppsMainFrame');

  if (iframe.length) {
    iframe.each(function () {
      var frame = jQuery(this),
        frameSrc = frame.attr('src'),
        hashArr = frameSrc.split('#');
      if (hashArr.length && hashArr[1]) {
        setTimeout(function () {
          iframe.get(0).contentWindow.location.href = frameSrc;
        }, 200);
      }
    });
  }
}
function _ppsCloseBtnListenersSafari(params) {
  params.shell = ppsGetPopupShell(params.popup);
  if (navigator.userAgent.indexOf('Safari') > -1 && navigator.userAgent.indexOf('Chrome') == -1 && params.shell.find('.ppsMainFrame').length) {
    jQuery(window).on('resize', function () {
      _ppsCloseBtnPositionSafari(params);
    });
    jQuery(window).on('orientationchange', function () {
      _ppsCloseBtnPositionSafari(params);
    });
    jQuery('#ppsPopupBgOverlay').click(function () {
      if (ppsPopups && ppsPopups.length) {
        for (var i = 0; i < ppsPopups.length; i++) {
          if (ppsPopups[i] && ppsPopups[i].params && ppsPopups[i].params.main && ppsPopups[i].params.main.close_on && ppsPopups[i].params.main.close_on == 'user_close' && ppsPopups[i].view_id == popup.view_id) {
            ppsClosePopup(ppsPopups[i]);
          }
        }
      }
    });
  }
}
function _ppsCloseBtnPositionSafari(params) {
  var $shell = jQuery('#ppsPopupShell_' + params.popup.view_id);
  $shell.find('.ppsPopupClose').css({
    position: 'fixed',
    top: parseInt($shell.css('top') + 20) + 'px',
    left: parseInt($shell.css('left')) + $shell.width() - $shell.find('.ppsPopupClose').width() - 10 + 'px',
  });
}
/**
 * Show popup
 * @param {mixed} popup Popup object or it's ID
 * @param {objext} params Additional parameters to display
 */
//var owlAllreadyInit = false;
function ppsShowPopup(popup, params) {
  if (isNumericPps(popup)) popup = ppsGetPopupById(popup);

  if (popup && popup.params.main.hide_other) {
    jQuery('.ppsPopupShell').hide();
    jQuery('.ppsPopupBgOverlay').hide();
  }

  if (popup && popup.params.main.groups && popup.params.main.groups.length > 0) {
    //Show group overlay
    jQuery('#ppsPopupShell_' + popup.view_id)
      .closest('.ppsGroupOverlay')
      .show();
    //Show all popup from one group
    jQuery('.ppsGroupWrappers')
      .find('.ppsPopupShell')
      .each(function (index) {
        jQuery(this).css({ display: 'none', position: 'relative', left: 'inherit', right: 'inherit', top: 'inherit', bottom: 'inherit' });
      });
    setTimeout(function () {
      jQuery('.ppsGroupWrappers')
        .find('.ppsPopupShell')
        .each(function (index) {
          jQuery(this).css({ display: 'block', position: 'relative', left: 'inherit', right: 'inherit', top: 'inherit', bottom: 'inherit' });
        });
    }, 100);
    jQuery('.ppsGroupWrappers').trigger(
      'to.owl.carousel',
      jQuery('#ppsPopupShell_' + popup.view_id)
        .parent()
        .index()
    );
  }

  if (!ppsCorrectJqueryUsed()) {
    ppsReloadCoreJs(ppsShowPopup, [popup, params]);
    return;
  }
  params = params || {};
  if (isNumericPps(popup)) popup = ppsGetPopupById(popup);
  var $shell = ppsGetPopupShell(popup);
  if (!popup._imgsLoaded) {
    $shell.bind('ppsShowPopupAfterAllImgs', function () {
      ppsShowPopup(popup, params);
    });
    return;
  }
  $shell.data('view-id', popup.view_id);
  if (_ppsCheckIsPageCached()) {
    _ppsUpdatePopupNonces(popup);
  }
  _ppsPopupAddStat(popup, 'show', 0, params.isUnique); // Save show popup statistics
  if (!params.ignoreBgOverlay) {
    ppsShowBgOverlay(popup);
  }
  // Placed before it shows, also before the window has loaded (a ResizeObserver places it again when pictures or fonts
  // change its size). Scaled with the `scale` property, a popup keeps its opening animation (CES 2.3.0)
  if (!params.ignorePosition) {
    _ppsPositionPopup({ shell: $shell, popup: popup });
  }
  if (popup.params.tpl.anim && (!popup.resized_for_wnd || g_ppsResp.scaleProp)) {
    _ppsHandlePopupAnimationShow(popup, $shell);
  } else {
    __ppsDisplayShell({ shell: $shell, popup: popup });
  }
  // For iFrames - we need to reset it's width - to make sure that it fit correct
  if (toeInArrayPps(popup.type, ['iframe'])) {
    var $frame = $shell.find('.ppsMainFrame');
    if ($frame && $frame.length) {
      $frame.css('width', 'auto');
      $frame.css('width', '100%');
    }
  }
  _ppsCheckPlayVideo({ popup: popup, shell: $shell });
  _ppsIframesForReload({ popup: popup, shell: $shell });
  _ppsCheckInnerScripts({ popup: popup, shell: $shell });
  // timeout is to make sure that fronted.gmap.js loaded for this time - because exactly there we have defined maps data
  setTimeout(function () {
    _ppsCheckMap({ popup: popup, shell: $shell });
    _ppsSocialIcons({ popup: popup, shell: $shell });
    _ppsCheckContactForm({ popup: popup, shell: $shell });
    _ppsCheckVideos({ popup: popup, shell: $shell });
  }, 100);
  // we not use timeout because we need to hide publication reinit
  _ppsCheckPublication({ popup: popup, shell: $shell });
  // Check disable wnd scrolling
  if (popup.params.tpl.dsbl_wnd_scroll) {
    disableScrollPps('html');
    disableScrollPps('body');
  }
  popup.is_visible = true;
  popup.is_rendered = true; // Rendered at least one time
  jQuery(document).trigger('ppsAfterPopupsActionShow', popup);
  runShowClb(popup, $shell); // Run all additional added show callback functions if such was added

  if (toeInArrayPps(popup.type, ['iframe'])) {
    if (popup.params.tpl.iframe_display_only && popup.params.tpl.iframe_display_only != '' && typeof _ppsIFrameDisplayOnly == 'function' && !popup.params.tpl._iframeDisplayOnlyBinded) {
      _ppsIFrameDisplayOnly(popup);
    }
  }
  if (popup.type == 'video') {
    var $iframe = $shell.find('iframe:first');
    $iframe.attr('style', '');
  }
}
function _ppsCheckVideos(params) {
  if (params.popup.type == 'video' && params.popup.params.tpl.video_type == 'youtube' && params.popup.params.tpl.video_autoplay) {
    // I know about youtube API, but it just didn't worked:
    // player.playVideo() was undefined all time
    var $iframe = params.shell.find('iframe:first');
    $iframe.attr('src', $iframe.attr('src') + '&autoplay=1');
  }
}
function _ppsHandlePopupAnimationShow(popup, $shell) {
  var preAnimClass = popup.params.tpl.anim.old ? 'magictime' : 'animated';
  $shell.animationDuration(popup.params.tpl.anim_duration, true);
  var hideClass = popup.params.tpl.anim_close ? popup.params.tpl.anim_close.hide_class : popup.params.tpl.anim.hide_class;
  $shell.removeClass(hideClass);
  $shell.addClass(preAnimClass + ' ' + popup.params.tpl.anim.show_class);
  __ppsDisplayShell({ shell: $shell, popup: popup });
  // This need to make properly work responsivness
  setTimeout(function () {
    $shell.removeClass(preAnimClass + ' ' + popup.params.tpl.anim.show_class);
  }, parseInt(popup.params.tpl.anim_duration));
}
function _ppsHandlePopupAnimationHide(popup, $shell) {
  var preAnimClass = popup.params.tpl.anim.old ? 'magictime' : 'animated';
  var hideClass = popup.params.tpl.anim_close ? popup.params.tpl.anim_close.hide_class : popup.params.tpl.anim.hide_class;
  var cloaseAnimDuration = popup.params.tpl.anim_close_duration;
  if (cloaseAnimDuration && cloaseAnimDuration > 0) {
    $shell.animationDuration(cloaseAnimDuration, true);
  } else {
    cloaseAnimDuration = popup.params.tpl.anim_duration;
  }
  $shell.removeClass(popup.params.tpl.anim.show_class).addClass(hideClass);
  setTimeout(function () {
    $shell.removeClass(preAnimClass);
    __ppsHideShell({ shell: $shell, popup: popup });
    ppsHideBgOverlay(popup);
  }, cloaseAnimDuration);
}
function _ppsIframesForReload(params) {
  var popup = params.popup,
    shell = params.shell ? params.shell : ppsGetPopupShell(popup);
  if (shell.find('iframe')) {
    shell.find('iframe').each(function () {
      var src = jQuery(this).attr('src');
      if (src) {
        if (src.indexOf('www.google.com/maps/embed') !== -1) {
          this.src = this.src; // Reoad iframe
        }
      }
    });
  }
}
/**
 * Is this iframe with video for example
 * @param {object} params object with PopUp and PopUp shell (not mandatory): {popup: popup, shell: shell}
 * @returns {bool} true if PopIp contains any video, else - false
 */
function _ppsIsIframeForHide(params) {
  params = params || {};
  if (params.popup.type == 'video') return true; // First check is really simple, isn't it?:)
  var $shell = params.shell ? params.shell : ppsGetPopupShell(params.popup),
    $iFrames = $shell ? $shell.find('iframe') : false,
    videoFound = false;
  if ($iFrames && $iFrames.length) {
    var videoSources = ['youtube', 'vimeo', 'dtbaker'];
    $iFrames.each(function () {
      var originalSrc = jQuery(this).data('original-src'),
        src = jQuery(this).attr('src');
      if (src || originalSrc) {
        for (var i = 0; i < videoSources.length; i++) {
          if ((src && src.indexOf(videoSources[i]) !== -1) || (originalSrc && originalSrc.indexOf(videoSources[i]) !== -1)) {
            videoFound = true;
            return false;
          }
        }
      }
    });
  }
  return videoFound;
}
function _ppsCheckBindVideo(params) {
  params = params || {};
  if (_ppsIsIframeForHide(params)) {
    var $shell = params.shell ? params.shell : ppsGetPopupShell(params.popup),
      $iFrames = $shell ? $shell.find('iframe,video') : false;
    if ($iFrames && $iFrames.length) {
      $iFrames.each(function () {
        jQuery(this).data('original-src', jQuery(this).attr('src'));
        jQuery(this).attr('src', '');
      });
    }
  }
}
function _ppsCheckPlayVideo(params) {
  params = params || {};
  if (_ppsIsIframeForHide(params)) {
    var $shell = params.shell ? params.shell : ppsGetPopupShell(params.popup),
      $iFrames = $shell ? $shell.find('iframe,video') : false;
    if ($iFrames && $iFrames.length) {
      $iFrames.each(function () {
        var originalSrc = jQuery(this).data('original-src'),
          src = jQuery(this).attr('src');
        if (originalSrc && originalSrc != '' && (!src || src == '')) {
          jQuery(this).attr('src', originalSrc);
        }
      });
    }
  }
}
function _ppsCheckStopVideo(params) {
  params = params || {};
  if (_ppsIsIframeForHide(params)) {
    var $shell = params.shell ? params.shell : ppsGetPopupShell(params.popup),
      $iFrames = $shell ? $shell.find('iframe,video') : false;
    if (params.popup.params.tpl.video_extra_full_screen) {
      return;
    }
    if ($iFrames && $iFrames.length) {
      $iFrames.each(function () {
        jQuery(this).attr('src', '');
      });
    }
  }
}
function _ppsCheckInnerScripts(params) {
  params = params || {};
  var $shell = params.shell ? params.shell : ppsGetPopupShell(params.popup);
  // Check scripts in description, and execute them if they are there
  var $scripts = $shell.find('script');
  if ($scripts && $scripts.length) {
    $scripts.each(function () {
      var scriptSrc = jQuery(this).attr('src');
      if (scriptSrc && scriptSrc != '') {
        jQuery.getScript(scriptSrc);
      }
    });
  }
}
function _ppsCheckMap(params) {
  params = params || {};
  var shell = params.shell ? params.shell : ppsGetPopupShell(params.popup),
    maps = shell.find('.gmp_map_opts');
  if (maps && maps.length) {
    // For case we need to wait until gmap scripts will be loaded
    if (typeof gmpGetMapByViewId === 'undefined') {
      setTimeout(function () {
        _ppsCheckMap(params);
      }, 1000);
      return;
    }
    maps.each(function () {
      var viewId = jQuery(this).data('view-id'),
        map = gmpGetMapByViewId(viewId);
      if (map) {
        // If map is already there - just refresh it after popup was shown
        map.fullRefresh ? map.fullRefresh() : map.refresh(); // For compatibilty with old methids, where there are no fullRefresh() method
      } else {
        // If there are no map - but it should be there - just create it
        var mapData = gmpGetMapInfoByViewId(viewId);
        gmpInitMapOnPage(mapData);
      }
    });
  }
}
function _ppsCheckContactForm(params) {
  params = params || {};
  var $shell = params.shell ? params.shell : ppsGetPopupShell(params.popup),
    $forms = $shell.find('.cfsFormShell');
  if ($forms && $forms.length) {
    // For case we need to wait until gmap scripts will be loaded
    if (typeof g_cfsForms === 'undefined') {
      setTimeout(function () {
        _ppsCheckContactForm(params);
      }, 1000);
      return;
    }
    if (typeof cfsCheckInitForms !== 'undefined') {
      cfsCheckInitForms($shell);
    }
    $forms.each(function () {
      var viewHtmlId = jQuery(this).attr('id'),
        form = g_cfsForms.getByViewHtmlId(viewHtmlId);
      if (form) {
        form.refresh();
      } else {
        // If there are no form - but it should be there - just create it
        g_cfsForms.add(g_cfsForms.getFormDataByViewHtmlId(viewHtmlId));
      }
    });
  }
}
/**
 * Check social icons from Social Share Buttons by Supsystic plugin
 * @param {object} params contain popup and popup shell html objects
 */
function _ppsSocialIcons(params) {
  params = params || {};
  var shell = params.shell ? params.shell : ppsGetPopupShell(params.popup),
    icons = shell.find('.supsystic-social-sharing:not(.supsystic-social-sharing-loaded)');
  if (icons && icons.length && typeof window.initSupsysticSocialSharing !== 'undefined') {
    icons.each(function () {
      window.initSupsysticSocialSharing(this);
    });
  }
}
function _ppsCheckPublication(params) {
  params = params || {};
  var shell = params.shell ? params.shell : ppsGetPopupShell(params.popup),
    publications = shell.find('.dpsBookStageShell');

  if (publications && publications.length) {
    publications.each(function () {
      if (typeof dpsBookMng == 'undefined') {
        dpsBookMng = new dpsBookManager();
      }
      var id = jQuery(this).find('.dpsBook').data('bookid'),
        publication = dpsBookMng.getById(id);
      if (publication) {
        // If publication is already there - just reinit it after popup was shown
        publication.getHtml().turn('destroy');
        publication.getStage().parent().html(publication._baseHtml);
        publication._init(true);
      } else {
        dpsInitBookOnPage(dpsBookInfoByTermId(id));
        dpsBindBookActions(id);
      }
    });
  }
}
/* ---- Small screens (CES 2.3.0) ------------------------------------------------------------------------------------
 * A moved Classic popup that fits the window keeps Classic's place to the pixel. One that does not fit (the popup with
 * its close button and every part that stands out of it, kept g_ppsResp.margin px from the window edges):
 * - 'def' ("Scale the whole popup"): shrinks with the CSS `scale` property. The animate.css / magic.css animations move
 *   `transform`, the two add up, so every opening / closing animation still plays. Never below g_ppsResp.minScale: at
 *   that scale the width reflows as in 'width_only'; a popup still taller than the window scrolls with the page.
 * - 'width_only' ("Fit the width only"): no scaling; the popup takes the window width, its content reflows (class
 *   ppsRespFluid: fluid images / video / fields / buttons, side-by-side columns stacked below g_ppsResp.stackWidth);
 *   taller than the window -> scrolls with the page.
 * Recomputed on resize, orientation change and any size change of the popup (ResizeObserver), each time in one pass
 * (undo -> measure -> apply) before the browser paints, so nothing jumps.
 */
var g_ppsResp = {
  minScale: 0.6, // smallest scale of "Scale the whole popup": text stays readable
  margin: 10, // px between the popup (close button included) and the window edges
  stackWidth: 480, // "Fit the width": side-by-side columns stack in a popup narrower than this
  scaleProp: !!(window.CSS && CSS.supports && CSS.supports('scale', '0.5')),
  translateProp: !!(window.CSS && CSS.supports && CSS.supports('translate', '1px 1px')),
};
/* A style of ours: the value before it is kept and put back by _ppsRespUndo() */
function _ppsRespSet(shell, el, prop, value) {
  var saved = el._ppsResp || (el._ppsResp = {});
  if (!Object.prototype.hasOwnProperty.call(saved, prop)) {
    saved[prop] = [el.style.getPropertyValue(prop), el.style.getPropertyPriority(prop)];
  }
  el.style.setProperty(prop, value, 'important');
  if (jQuery.inArray(el, shell._ppsRespEls) === -1) {
    shell._ppsRespEls.push(el);
  }
}
function _ppsRespUndo(shell) {
  var els = shell._ppsRespEls || [];
  for (var i = 0; i < els.length; i++) {
    var saved = els[i]._ppsResp || {};
    for (var prop in saved) {
      if (Object.prototype.hasOwnProperty.call(saved, prop)) {
        if (saved[prop][0] !== '') {
          els[i].style.setProperty(prop, saved[prop][0], saved[prop][1]);
        } else {
          els[i].style.removeProperty(prop);
        }
      }
    }
    els[i]._ppsResp = null;
    jQuery(els[i]).removeClass('ppsRespStack ppsRespStackRow');
  }
  shell._ppsRespEls = [];
  jQuery(shell).removeClass('ppsRespScaled ppsRespFluid ppsRespScroll');
}
/**
 * How far the visible popup stands out of its box: close buttons, decorations, text running out of a fixed height.
 * Parts cut by overflow: hidden count as far as they show; parts far away (off-screen helpers) do not count.
 */
function _ppsRespExtents(shell) {
  var sb = shell.getBoundingClientRect(),
    w = sb.width,
    h = sb.height,
    box = { l: 0, t: 0, r: w, b: h },
    near = { l: -w / 2, t: -h / 2, r: w * 1.5, b: h * 1.5 },
    big = { l: -1e6, t: -1e6, r: 1e6, b: 1e6 },
    cut = function (a, b) {
      var r = { l: Math.max(a.l, b.l), t: Math.max(a.t, b.t), r: Math.min(a.r, b.r), b: Math.min(a.b, b.b) };
      return r.l < r.r && r.t < r.b ? r : null;
    },
    clips = function (cs) {
      return cs.overflowX != 'visible' || cs.overflowY != 'visible';
    },
    walk = function (el, clip) {
      for (var c = el.firstElementChild; c; c = c.nextElementSibling) {
        var cs = window.getComputedStyle(c);
        if (cs.display == 'none' || cs.position == 'fixed') {
          continue;
        }
        var b = c.getBoundingClientRect(),
          r = { l: b.left - sb.left, t: b.top - sb.top, r: b.right - sb.left, b: b.bottom - sb.top },
          v = cut(r, clip);
        if (v && cut(r, near) && cs.visibility != 'hidden' && parseFloat(cs.opacity) > 0 && b.width >= 2 && b.height >= 2) {
          box.l = Math.min(box.l, v.l);
          box.t = Math.min(box.t, v.t);
          box.r = Math.max(box.r, v.r);
          box.b = Math.max(box.b, v.b);
        }
        var inner = clips(cs) ? cut(clip, r) : clip;
        if (inner && c.firstElementChild) {
          walk(c, inner);
        }
      }
    };
  walk(shell, clips(window.getComputedStyle(shell)) ? { l: 0, t: 0, r: w, b: h } : big);
  return { l: -box.l, t: -box.t, r: box.r - w, b: box.b - h };
}
/** "Fit the width": the popup gets this border-box width and its content flows into it */
function _ppsRespFluid(shell, width) {
  var cs = window.getComputedStyle(shell),
    frame = cs.boxSizing == 'border-box' ? 0 : (parseFloat(cs.paddingLeft) || 0) + (parseFloat(cs.paddingRight) || 0) + (parseFloat(cs.borderLeftWidth) || 0) + (parseFloat(cs.borderRightWidth) || 0),
    media = jQuery(shell).find('img, iframe, video, embed, object').get(),
    sizes = [],
    i;
  for (i = 0; i < media.length; i++) {
    sizes.push([media[i].offsetWidth, media[i].offsetHeight]);
  }
  _ppsRespSet(shell, shell, 'width', Math.max(0, Math.floor(width - frame)) + 'px');
  _ppsRespSet(shell, shell, 'min-width', '0px');
  jQuery(shell).addClass('ppsRespFluid');
  _ppsRespStack(shell);
  // Pictures and video keep their proportions when they get narrower
  for (i = 0; i < media.length; i++) {
    var mw = media[i].offsetWidth;
    if (sizes[i][0] > 0 && sizes[i][1] > 0 && mw > 0 && mw < sizes[i][0] - 0.5) {
      _ppsRespSet(shell, media[i], 'height', Math.round((sizes[i][1] * mw) / sizes[i][0]) + 'px');
    }
  }
  // Boxes still wider than the room they have (padding and border on top of 100%), boxes of a fixed height that cut
  // their content now that it is narrower and taller
  var all = jQuery(shell).find('*').not('.ppsPopupClose, .ppsPopupClose *, script, style, link, br').get();
  for (i = 0; i < all.length; i++) {
    var el = all[i],
      parent = el.parentNode,
      pcs = parent && parent.nodeType == 1 ? window.getComputedStyle(parent) : null;
    if (pcs && el.offsetWidth > parent.clientWidth - (parseFloat(pcs.paddingLeft) || 0) - (parseFloat(pcs.paddingRight) || 0) + 1 && window.getComputedStyle(el).position != 'absolute') {
      _ppsRespSet(shell, el, 'box-sizing', 'border-box');
    }
  }
  var boxes = [shell].concat(all).reverse();
  for (i = 0; i < boxes.length; i++) {
    var b = boxes[i];
    if (!b.firstElementChild || /^(IMG|IFRAME|VIDEO|EMBED|OBJECT|INPUT|SELECT|TEXTAREA|BUTTON)$/.test(b.tagName)) {
      continue;
    }
    var bcs = window.getComputedStyle(b);
    if (bcs.overflowY != 'auto' && bcs.overflowY != 'scroll' && b.scrollHeight > b.clientHeight + 1) {
      _ppsRespSet(shell, b, 'min-height', bcs.height);
      _ppsRespSet(shell, b, 'height', 'auto');
    }
  }
  // Big headlines whose words no longer fit get smaller (never under 20 px) instead of breaking inside a word; only
  // what is still too long (an address, a link) breaks
  for (i = 0; i < all.length; i++) {
    var t = all[i],
      tcs = window.getComputedStyle(t),
      size = parseFloat(tcs.fontSize),
      lh = parseFloat(tcs.lineHeight),
      from = size;
    if (size < 24 || !t.clientWidth || t.scrollWidth <= t.clientWidth + 1 || /^(IMG|IFRAME|VIDEO|INPUT|SELECT|TEXTAREA)$/.test(t.tagName)) {
      continue;
    }
    while (size > 20 && t.scrollWidth > t.clientWidth + 1) {
      size = Math.max(20, Math.round(size * 0.9 * 10) / 10);
      _ppsRespSet(shell, t, 'font-size', size + 'px');
      if (lh) {
        _ppsRespSet(shell, t, 'line-height', Math.round(((lh * size) / from) * 10) / 10 + 'px');
      }
    }
  }
  _ppsRespSet(shell, shell, 'overflow-wrap', 'break-word');
}
/** Side-by-side columns stack in a narrow popup when a text column gets too narrow to read */
function _ppsRespStack(shell) {
  if (shell.clientWidth >= g_ppsResp.stackWidth) {
    return;
  }
  var groups = [],
    all = jQuery(shell).find('*').not('.ppsPopupClose, .ppsPopupClose *').get(),
    i,
    j;
  for (i = 0; i < all.length; i++) {
    var el = all[i],
      cs = window.getComputedStyle(el),
      pcs = window.getComputedStyle(el.parentNode),
      inRow = pcs.display.indexOf('flex') !== -1 && pcs.flexDirection.indexOf('row') === 0;
    if (cs.position == 'absolute' || cs.position == 'fixed' || cs.display == 'none' || !(cs.cssFloat != 'none' || cs.display == 'inline-block' || cs.display == 'table-cell' || inRow)) {
      continue;
    }
    for (j = 0; j < groups.length && groups[j].parent !== el.parentNode; j++);
    if (j == groups.length) {
      groups.push({ parent: el.parentNode, flex: inRow, items: [] });
    }
    groups[j].items.push(el);
  }
  for (i = 0; i < groups.length; i++) {
    var items = groups[i].items,
      narrow = false,
      side = false;
    for (j = 0; j < items.length; j++) {
      var a = items[j].getBoundingClientRect(),
        text = jQuery.trim(jQuery(items[j]).text()).length;
      if (text >= 40 && a.width < 200) {
        narrow = true;
      }
      for (var k = 0; k < items.length; k++) {
        var b = items[k].getBoundingClientRect();
        if (k != j && a.right <= b.left + 1 && Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) > 0) {
          side = true;
        }
      }
    }
    if (narrow && side) {
      if (groups[i].flex) {
        _ppsRespSet(shell, groups[i].parent, 'flex-wrap', 'wrap');
      }
      for (j = 0; j < items.length; j++) {
        _ppsRespSet(shell, items[j], 'float', 'none');
        _ppsRespSet(shell, items[j], 'margin-left', items[j].tagName == 'IMG' ? 'auto' : '0px');
        _ppsRespSet(shell, items[j], 'margin-right', items[j].tagName == 'IMG' ? 'auto' : '0px');
        if (items[j].tagName == 'IMG') {
          _ppsRespSet(shell, items[j], 'display', 'block');
        } else {
          _ppsRespSet(shell, items[j], 'display', groups[i].flex ? window.getComputedStyle(items[j]).display : 'block');
          _ppsRespSet(shell, items[j], 'width', 'auto');
          if (groups[i].flex) {
            _ppsRespSet(shell, items[j], 'flex', '0 0 100%');
          }
        }
      }
    }
  }
}
/** A close button standing out of the window (the close of a full width bar...) is moved in, 2 px from the edge */
function _ppsRespCloseInside(shell, wndWidth, wndHeight, scroll) {
  if (!g_ppsResp.translateProp) {
    return;
  }
  var keep = [shell.style.getPropertyValue('transform'), shell.style.getPropertyPriority('transform')];
  shell.style.setProperty('transform', 'none', 'important');
  var scale = shell.offsetWidth ? shell.getBoundingClientRect().width / shell.offsetWidth : 1,
    closes = jQuery(shell).find('.ppsPopupClose').get(),
    m = 2;
  for (var i = 0; i < closes.length; i++) {
    var r = closes[i].getBoundingClientRect(),
      dx = 0,
      dy = 0;
    if (!r.width || !r.height) {
      continue;
    }
    if (r.right > wndWidth - m) {
      dx = wndWidth - m - r.right;
    }
    if (r.left + dx < m) {
      dx = m - r.left;
    }
    if (!scroll && r.bottom > wndHeight - m) {
      dy = wndHeight - m - r.bottom;
    }
    if (r.top + dy < m) {
      dy = m - r.top;
    }
    if (dx || dy) {
      _ppsRespSet(shell, closes[i], 'translate', Math.round((dx / scale) * 100) / 100 + 'px ' + Math.round((dy / scale) * 100) / 100 + 'px');
    }
  }
  if (keep[0] !== '') {
    shell.style.setProperty('transform', keep[0], keep[1]);
  } else {
    shell.style.removeProperty('transform');
  }
}
/** Recompute a shown popup whenever its size changes (pictures, fonts, a form replaced by its message...) */
function _ppsRespWatch(popup, $shell) {
  var shell = $shell[0];
  if (shell._ppsRespWatched || typeof window.ResizeObserver === 'undefined') {
    return;
  }
  shell._ppsRespWatched = true;
  var queued = false;
  new window.ResizeObserver(function () {
    if (queued) {
      return;
    }
    queued = true;
    window.requestAnimationFrame(function () {
      queued = false;
      var size = shell._ppsRespSize;
      if (!popup.is_visible || (size && size[0] === shell.offsetWidth && size[1] === shell.offsetHeight)) {
        return;
      }
      _ppsPositionPopup({ popup: popup, shell: $shell });
    });
  }).observe(shell);
}
/** Where position: absolute puts 0,0 for the popup (the page, or a positioned body / html) */
function _ppsRespOrigin(shell) {
  for (var el = shell.parentNode; el && el.nodeType == 1; el = el.parentNode) {
    if (window.getComputedStyle(el).position != 'static') {
      var r = el.getBoundingClientRect();
      return { left: r.left + window.pageXOffset + el.clientLeft - el.scrollLeft, top: r.top + window.pageYOffset + el.clientTop - el.scrollTop };
    }
  }
  return { left: 0, top: 0 };
}
function _ppsPositionPopup(params) {
  params = params || {};
  params.popup = params.popup && typeof params.popup !== 'object' ? ppsGetPopupById(params.popup) : params.popup;
  if (!params.popup || params.popup.params.main.groups) return;
  var $shell = params.shell ? params.shell : ppsGetPopupShell(params.popup);
  if (!$shell || !$shell.length) {
    console.log('CAN NOT FIND POPUP SHELL TO RESIZE!');
    return;
  }
  var popup = params.popup,
    shell = $shell[0],
    cfg = g_ppsResp,
    tpl = popup.params.tpl || {},
    widthOnly = tpl.responsive_mode == 'width_only',
    $buildIn = $shell.closest('.ppsBuildInPopup');
  shell._ppsRespEls = shell._ppsRespEls || [];
  _ppsRespWatch(popup, $shell);
  // Placed before it shows (ppsShowPopup): measured unseen
  var hidden = $shell.css('display') == 'none',
    keep = [shell.style.getPropertyValue('display'), shell.style.getPropertyPriority('display'), shell.style.getPropertyValue('opacity'), shell.style.getPropertyPriority('opacity')];
  if (hidden) {
    shell._ppsRespAnchor = null;
    shell.style.setProperty('display', 'block', 'important');
    shell.style.setProperty('opacity', '0', 'important');
  }
  _ppsRespUndo(shell);
  // An opening animation may be moving it: measured without (the animation goes on, nothing is painted meanwhile)
  var keepTransform = [shell.style.getPropertyValue('transform'), shell.style.getPropertyPriority('transform')];
  shell.style.setProperty('transform', 'none', 'important');
  var wndWidth = params.wndWidth ? params.wndWidth : jQuery(window).width(),
    wndHeight = params.wndHeight ? params.wndHeight : jQuery(window).height(),
    btnClose = $shell.find('.ppsPopupClose'),
    wndWidthOffset = 10,
    shellWidth = $shell.outerWidth(true),
    shellHeight = $shell.outerHeight(),
    responsiveInside = $shell.hasClass('ppsResponsiveInside'),
    cs = window.getComputedStyle(shell),
    mL = parseFloat(cs.marginLeft) || 0,
    mT = parseFloat(cs.marginTop) || 0,
    w = shell.offsetWidth,
    h = shell.offsetHeight,
    ex = _ppsRespExtents(shell),
    scale = 1,
    scroll = false;
  if (btnClose.css('position') == 'absolute') {
    wndWidthOffset = +wndWidthOffset - parseFloat(btnClose.css('right'));
  }
  // A width in % / vw (notification bars, full width templates) follows the window by itself: never scaled for it
  shell.style.setProperty('display', 'none', 'important');
  var widthSpec = String(window.getComputedStyle(shell).width),
    windowWide = /%|vw/.test(widthSpec) && w <= wndWidth + 0.5;
  shell.style.setProperty('display', 'block', 'important');
  if (!hidden) {
    shell.style.setProperty('display', keep[0], keep[1]);
  }
  // Classic's place, kept to the pixel while Classic would not resize the popup and all of it is in the window
  var left = Math.max(0, (wndWidth - shellWidth) / 2),
    top = Math.max(0, (wndHeight - shellHeight) / 2),
    fits =
      responsiveInside ||
      ((shellHeight < wndHeight - 10 || popup._notResizeHeight) &&
        (shellWidth < wndWidth - wndWidthOffset || windowWide) &&
        left + mL - ex.l >= -0.5 &&
        top + mT - ex.t >= -0.5 &&
        left + mL + w + ex.r <= wndWidth + 0.5 &&
        top + mT + h + ex.b <= wndHeight + 0.5);
  if ($buildIn.length) {
    // Built into the page content (PRO): never wider than its column
    var host = $buildIn[0].parentNode,
      hcs = host && host.nodeType == 1 ? window.getComputedStyle(host) : null,
      column = hcs ? host.clientWidth - (parseFloat(hcs.paddingLeft) || 0) - (parseFloat(hcs.paddingRight) || 0) : 0;
    fits = true;
    if (column > 0 && w > column + 0.5) {
      _ppsRespFluid(shell, column);
    }
  } else if (!fits) {
    var M = cfg.margin,
      exX = Math.max(ex.l, ex.r),
      exY = Math.max(ex.t, ex.b),
      room = wndWidth - 2 * M,
      roomH = wndHeight - 2 * M,
      fluid = 0;
    if (windowWide) {
      exX = 0;
      room = w;
    }
    if (!widthOnly) {
      var byWidth = room / (w + 2 * exX);
      scale = Math.max(cfg.minScale, Math.min(1, byWidth, roomH / (h + 2 * exY)));
      if (byWidth < scale) {
        fluid = room / scale - 2 * exX;
      }
    } else if (w + 2 * exX > room + 0.5) {
      fluid = room - 2 * exX;
    }
    if (fluid) {
      _ppsRespFluid(shell, fluid);
      w = shell.offsetWidth;
      h = shell.offsetHeight;
      ex = _ppsRespExtents(shell);
      exX = Math.max(ex.l, ex.r);
      exY = Math.max(ex.t, ex.b);
      // Content that can not get narrower (a long word, a wide table): scaled into the window as the last way out
      if ((w + 2 * exX) * scale > room + 0.5) {
        scale = room / (w + 2 * exX);
      }
    }
    scroll = (h + 2 * exY) * scale > roomH + 0.5;
    left = wndWidth / 2 - mL - w / 2;
    top = wndHeight / 2 - mT - h / 2;
    if (scroll) {
      // Taller than the window: from the top of the window down, scrolled with the page
      $shell.addClass('ppsRespScroll');
      _ppsRespSet(shell, shell, 'position', 'absolute');
      if (shell._ppsRespAnchor == null) {
        shell._ppsRespAnchor = window.pageYOffset;
      }
      var origin = _ppsRespOrigin(shell);
      top = shell._ppsRespAnchor + M + ex.t * scale - mT - origin.top;
      left += window.pageXOffset - origin.left;
    }
  }
  if (!scroll) {
    shell._ppsRespAnchor = null;
  }
  if (keepTransform[0] !== '') {
    shell.style.setProperty('transform', keepTransform[0], keepTransform[1]);
  } else {
    shell.style.removeProperty('transform');
  }
  if (scale < 0.9995) {
    $shell.addClass('ppsRespScaled');
    _ppsRespSet(shell, shell, cfg.scaleProp ? 'scale' : 'transform', cfg.scaleProp ? String(Math.round(scale * 10000) / 10000) : 'scale(' + scale + ')');
    _ppsRespSet(shell, shell, 'transform-origin', scroll ? '50% 0' : '50% 50%');
  }
  // "Stop page scrolling while open" can not hold a popup taller than the window
  jQuery('html').toggleClass('ppsRespPageScroll', scroll && !!parseInt(tpl.dsbl_wnd_scroll));
  if (!widthOnly) {
    $shell.attr('data-responsive', 'true');
  } else {
    $shell.removeAttr('data-responsive');
  }
  popup.resized_for_wnd = !fits;
  jQuery(document).trigger('ppsResize', { popup: popup, shell: $shell, wndWidth: wndWidth, wndHeight: wndHeight, isResponsedByWidthOnly: false });
  if ($buildIn.length) {
    // In the page flow: no window position
  } else if (!$shell.positioned_outside) {
    // Make available - re-position popup from outside modules
    shell.removeAttribute('left');
    shell.removeAttribute('top');
    shell.style.setProperty('left', left + 'px', 'important');
    shell.style.setProperty('top', top + 'px', 'important');
    shell.style.setProperty('bottom', 'inherit', 'important');
    shell.style.setProperty('right', 'inherit', 'important');
  } else if (scale < 0.9995) {
    // Layered (PRO): scaled towards the side of the window it sits on
    var pos = String(tpl.layered_pos || 'top');
    _ppsRespSet(shell, shell, 'transform-origin', (pos.indexOf('left') !== -1 ? '0%' : pos.indexOf('right') !== -1 ? '100%' : '50%') + ' ' + (pos.indexOf('top') === 0 ? '0%' : pos.indexOf('bottom') === 0 ? '100%' : '50%'));
  }
  if (!$buildIn.length) {
    _ppsRespCloseInside(shell, wndWidth, wndHeight, scroll);
  }
  shell._ppsRespSize = [shell.offsetWidth, shell.offsetHeight];
  if (hidden) {
    shell.style.setProperty('display', keep[0], keep[1]);
    shell.style.setProperty('opacity', keep[2], keep[3]);
  }
}
function ppsClosePopup(popup) {
  if (isNumericPps(popup)) popup = ppsGetPopupById(popup);
  var $shell = ppsGetPopupShell(popup);
  if (popup.params.tpl.anim) {
    _ppsHandlePopupAnimationHide(popup, $shell);
  } else {
    __ppsHideShell({ shell: $shell, popup: popup });
    ppsHideBgOverlay(popup);
  }
  _ppsCheckStopVideo({ shell: $shell, popup: popup });
  // Check disable wnd scrolling
  if (popup.params.tpl.dsbl_wnd_scroll) {
    enableScrollPps('html');
    enableScrollPps('body');
  }
  // Check redirect after close option
  if (parseInt(popup.params.tpl.close_redirect_to_btn_url) && popup.params.close_redirect_to_btn_url_href) {
    toeRedirect(popup.params.close_redirect_to_btn_url_href, parseInt(popup.params.tpl.reidrect_on_close_new_wnd));
  } else if (popup.params.tpl.reidrect_on_close && popup.params.tpl.reidrect_on_close != '') {
    toeRedirect(popup.params.tpl.reidrect_on_close, parseInt(popup.params.tpl.reidrect_on_close_new_wnd));
  }
  _ppsPopupAddStat(popup, 'close'); // Save close popup statistics
  popup.is_visible = false;
  jQuery('html').removeClass('ppsRespPageScroll');
}
function ppsGetPopupShell(popup) {
  if (isNumericPps(popup)) popup = ppsGetPopupById(popup);
  return jQuery('#ppsPopupShell_' + popup.view_id);
}
function ppsGetPopupById(id) {
  for (var i = 0; i < ppsPopups.length; i++) {
    if (ppsPopups[i].id == id) return ppsPopups[i];
  }
  return false;
}
function ppsGetPopupByViewId(viewId) {
  for (var i = 0; i < ppsPopups.length; i++) {
    if (ppsPopups[i].view_id == viewId) return ppsPopups[i];
  }
  return false;
}
function ppsInitBgOverlay() {
  jQuery('body').append('<div id="ppsPopupBgOverlay" />');
  jQuery('#ppsPopupBgOverlay').click(function () {
    if (ppsPopups && ppsPopups.length) {
      for (var i = 0; i < ppsPopups.length; i++) {
        if (ppsPopups[i] && ppsPopups[i].params && ppsPopups[i].params.main && ppsPopups[i].params.main.close_on && ppsPopups[i].params.main.close_on == 'overlay_click') {
          ppsClosePopup(ppsPopups[i]);
        }
      }
    }
  });
}
function ppsShowBgOverlay(popup) {
  if (popup.params.main.groups) return;
  if (popup && isNumericPps(popup)) popup = ppsGetPopupById(popup);
  // if (popup.ignore_background) /* For some types - we will not be require background - so we can manipulate it using this key */ return;
  var $overlay = jQuery('#ppsPopupBgOverlay');
  /* Clear all prev. sets - because there can be several numbers of PopUps, but overlay - is one for all */
  $overlay
    .css({
      'background-position': '',
      'background-repeat': '',
      'background-attachment': '',
      '-webkit-background-size': '',
      '-moz-background-size': '',
      '-o-background-size': '',
      'background-size': '',
      'background-color': '',
      'background-url': '',
    })
    .removeClass('ppsSnow');
  if (popup && popup.params) {
    /* Opacity check */
    if (typeof popup.params.tpl.bg_overlay_opacity !== 'undefined') {
      if (!popup.params.tpl.bg_overlay_opacity || popup.params.tpl.bg_overlay_opacity == '') popup.params.tpl.bg_overlay_opacity = 0;
      var opacity = parseFloat(popup.params.tpl.bg_overlay_opacity);
      if (!isNaN(opacity)) {
        $overlay.css({
          opacity: opacity,
        });
      }
    }
    if (typeof popup.params.tpl.bg_overlay_type !== 'undefined') {
      switch (popup.params.tpl.bg_overlay_type) {
        case 'color':
          $overlay.css({
            'background-color': popup.params.tpl.bg_overlay_color,
          });
          break;
        case 'img':
          if (popup.params.tpl.bg_overlay_img) {
            switch (popup.params.tpl.bg_overlay_img_pos) {
              case 'stretch':
                $overlay.css({
                  'background-position': 'center center',
                  'background-repeat': 'no-repeat',
                  'background-attachment': 'fixed',
                  '-webkit-background-size': 'cover',
                  '-moz-background-size': 'cover',
                  '-o-background-size': 'cover',
                  'background-size': 'cover',
                });
                break;
              case 'center':
                $overlay.css({
                  'background-position': 'center center',
                  'background-repeat': 'no-repeat',
                  'background-attachment': 'scroll',
                  '-webkit-background-size': 'auto',
                  '-moz-background-size': 'auto',
                  '-o-background-size': 'auto',
                  'background-size': 'auto',
                });
                break;
              case 'tile':
                $overlay.css({
                  'background-position': 'left top',
                  'background-repeat': 'repeat',
                  'background-attachment': 'scroll',
                  '-webkit-background-size': 'auto',
                  '-moz-background-size': 'auto',
                  '-o-background-size': 'auto',
                  'background-size': 'auto',
                });
                break;
            }
            $overlay.css({
              'background-image': 'url("' + popup.params.tpl.bg_overlay_img + '")',
            });
          }
          break;
        case 'snow': // Just snow effect for overlay
          $overlay.addClass('ppsSnow');
          break;
      }
    }
  }
  $overlay.show();
}
function ppsHideBgOverlay(popup) {
  if (popup && isNumericPps(popup)) popup = ppsGetPopupById(popup);
  // if (popup.ignore_background)
  //   // For some types - we will not be require background - so we can manipulate it using this key
  //   return;
  jQuery('#ppsPopupBgOverlay').hide();
}
function ppsBindPopupActions(popup) {
  var $shell = ppsGetPopupShell(popup);
  // TODO: make usage of ppsPopupSubscribeSuccess() function only after success subscribe process, not after subscribe action
  if ($shell.find('.ppsSubscribeForm_aweber').length) {
    $shell.find('.ppsSubscribeForm_aweber').submit(function () {
      if (jQuery(this).find('input[name=email]').val()) {
        ppsPopupSubscribeSuccess(popup);
      }
    });
  }
  // Check build-in PopUp subscribe links
  if ($shell.find('.ppsSmLink').length) {
    $shell.find('.ppsSmLink').click(function () {
      _ppsPopupSetActionDone(popup, 'share', jQuery(this).data('type'));
    });
  }
  // Check Social Share by Supsystic plugin links in PopUp
  if ($shell.find('.supsystic-social-sharing').length) {
    $shell.find('.supsystic-social-sharing a').click(function () {
      var socHost = this.hostname,
        socType = ''; // Social network type key
      if (socHost && socHost != '') {
        switch (socHost) {
          case 'www.facebook.com':
            socType = 'facebook';
            break;
          case 'plus.google.com':
            socType = 'googleplus';
            break;
          case 'twitter.com':
            socType = 'twitter';
            break;
          default:
            socType = socHost;
            break;
        }
        _ppsPopupSetActionDone(popup, 'share', socType);
      }
    });
  }
  if ($shell.find('.fb_iframe_widget').length) {
    _ppsBindFbLikeBtnAction(popup);
  }
  /*For age verification templates*/
  if (popup.type == 'age_verify') {
    var $verifyBtns = $shell.find('.ppsBtn');
    if ($verifyBtns && $verifyBtns.length) {
      $verifyBtns.click(function () {
        var btnClasses = jQuery(this).attr('class').split(' '),
          btnId = 0;
        if (btnClasses && btnClasses.length) {
          for (var i = 0; i < btnClasses.length; i++) {
            if (btnClasses[i].indexOf('ppsBtn_') === 0) {
              btnId = parseInt(btnClasses[i].split('_')[1]);
              break;
            }
          }
        }
        _ppsPopupSetActionDone(popup, 'age_verify', btnId);
      });
    }
  }
}
function _ppsBindFbLikeBtnAction(popup) {
  if (typeof FB === 'undefined') {
    // recurse until FB core will not be loaded
    setTimeout(function () {
      _ppsBindFbLikeBtnAction(popup);
    }, 500);
    return;
  }
  FB.Event.subscribe('edge.create', function (response) {
    _ppsPopupSetActionDone(popup, 'fb_like');
  });
  FB.Event.subscribe('xfbml.render', function (response) {
    setTimeout(function () {
      // Just don't know what to say.....
      setTimeout(function () {
        _ppsPositionPopup({ popup: popup });
      }, 1000);
      if (popup.render_with_fb_load) {
        // If it need to be rendered
        ppsCheckShowPopup(popup);
        _ppsPositionPopup({ popup: popup });
      } else {
        // else - just re-position it
        _ppsPositionPopup({ popup: popup });
      }
    }, 1000);
  });
}
function ppsPopupSubscribeSuccess(popup, params) {
  if (popup && isNumericPps(popup)) popup = ppsGetPopupById(popup);
  _ppsPopupSetActionDone(popup, 'subscribe', false, params);
}
function _ppsPopupBindDelay(popup, delayKey, delayEnbKey) {
  if (popup && isNumericPps(popup)) popup = ppsGetPopupById(popup);
  var delay = popup.params.main[delayEnbKey] && parseInt(popup.params.main[delayEnbKey]) && parseInt(popup.params.main[delayKey]) ? parseInt(popup.params.main[delayKey]) * 1000 : 0;
  if (delay) {
    // Check if option to make delay independed on page reload is enabled
    if (delayKey == 'show_on_page_load_delay' && parseInt(popup.params.main.enb_page_load_global_delay)) {
      popup.start_time = new Date().getTime();
      _ppsPopupBindUnloadDelay(delayKey, popup);
      var spentTime = parseInt(getCookiePps('pps_un_' + delayKey + '_' + popup.id)); // Check prev. counted time, spent on site
      if (spentTime && spentTime > 0) {
        delay -= spentTime; // Include already spent time on site - in current delay
        if (delay < 0) delay = 0;
      }
    }
    setTimeout(function () {
      ppsCheckShowPopup(popup);
    }, delay);
    return true;
  }
  return false;
}
/**
 * helper function for _ppsPopupBindDelay() function
 * @param {string} delayKey from _ppsPopupBindDelay() func
 * @param {object} popup PopUp object
 * @returns {undefined}
 */
function _ppsPopupBindUnloadDelay(delayKey, popup) {
  jQuery(window).unload(function () {
    var spentTime = popup.is_rendered ? 0 : new Date().getTime() - popup.start_time;
    setCookiePps('pps_un_' + delayKey + '_' + popup.id, spentTime);
  });
}
/**
 * Check show PopUp right after page was loaded
 * @param {object} popup PopUp object
 */
function ppsBindPopupForceShow(popup) {
  if (popup.params.main.show_on != 'link_follow') {
    var hashParams = toeGetHashParams();
    if (hashParams && hashParams.length && toeInArray('ppsShowPopUp_' + popup.id, hashParams) !== -1) {
      ppsCheckShowPopup(popup);
    }
  }
}
/**
 * Check if page was cached by any cache plugin - by checking page comments.
 * Usually they add comments in body tag.
 */
function _ppsCheckIsPageCached() {
  if (g_ppsIsPageCachedChecked)
    // It was computed before - ignore one more compilation
    return g_ppsIsPageCached;
  jQuery('*:not(iframe,video,object)')
    .contents()
    .filter(function () {
      return this.nodeType == 8;
    })
    .each(function (i, e) {
      if (e.nodeValue && (e.nodeValue.indexOf('Performance optimized by W3 Total Cache') !== -1 || e.nodeValue.indexOf('Cached page generated by WP-Super-Cache') !== -1)) {
        g_ppsIsPageCached = true;
        return false;
      }
    });
  g_ppsIsPageCachedChecked = true;
  return g_ppsIsPageCached;
}
function _ppsUpdatePopupNonces(popup) {
  if (!popup._nonces_updated) {
    // Update them only one time per session for each PopUp
    var $shell = ppsGetPopupShell(popup),
      $forms = $shell.find('form'),
      getFor = [],
      tryGetFor = ['ppsSubscribeForm', 'ppsLoginForm', 'ppsRegForm'];
    if ($forms && $forms.length) {
      $forms.each(function () {
        for (var i = 0; i < tryGetFor.length; i++) {
          if (jQuery(this).hasClass(tryGetFor[i])) {
            getFor.push(tryGetFor[i]);
          }
        }
      });
    }
    if (getFor && getFor.length) {
      jQuery.sendFormPps({
        msgElID: 'noMessages',
        data: { mod: 'popup', action: 'updateNonce', id: popup.id, get_for: getFor },
        onSuccess: function (res) {
          if (!res.error && res.data.update_for) {
            var $shell = ppsGetPopupShell(popup);
            for (var className in res.data.update_for) {
              $shell
                .find('.' + className)
                .find('input[name="_wpnonce"]')
                .val(res.data.update_for[className]);
            }
          }
        },
      });
    }
    popup._nonces_updated = true;
  }
}
function _ppsBindClickHrefSaving() {
  for (var i = 0; i < ppsPopups.length; i++) {
    if (ppsPopups[i].params && ppsPopups[i].params.tpl && (parseInt(ppsPopups[i].params.tpl.sub_redirect_to_btn_url) || parseInt(ppsPopups[i].params.tpl.close_redirect_to_btn_url))) {
      var $btn = jQuery('[onclick*="ppsShowPopup(' + ppsPopups[i].id + ')"]');
      ppsPopups[i] = _ppsSaveClickHref(ppsPopups[i], $btn);
    }
  }
}
function _ppsSaveClickHref(popup, $element) {
  if (popup.params && popup.params.tpl && $element && $element.length) {
    var href = $element.attr('href');
    if (parseInt(popup.params.tpl.sub_redirect_to_btn_url)) {
      popup.params.sub_redirect_to_btn_url_href = href;
    }
    if (parseInt(popup.params.tpl.close_redirect_to_btn_url)) {
      popup.params.close_redirect_to_btn_url_href = href;
    }
  }
  return popup;
}
function ppsAddShowClb(id, clb) {
  if (!g_ppsShowCallbacks[id]) {
    g_ppsShowCallbacks[id] = [];
  }
  g_ppsShowCallbacks[id].push(clb);
}
function runShowClb(popup, shell) {
  if (popup && isNumericPps(popup)) popup = ppsGetPopupById(popup);
  if (g_ppsShowCallbacks[popup.id] && g_ppsShowCallbacks[popup.id].length) {
    for (var i = 0; i < g_ppsShowCallbacks[popup.id].length; i++) {
      if (typeof g_ppsShowCallbacks[popup.id][i] === 'function') {
        g_ppsShowCallbacks[popup.id][i](popup, shell);
      }
    }
  }
}
/* Small screens: a turned phone may report its new size a moment after the event, so the shown popups are placed again
   on the next frame too (the resize event places them at once) */
jQuery(window).on('orientationchange', function () {
  (window.requestAnimationFrame || setTimeout)(function () {
    if (typeof ppsPopups === 'undefined' || !ppsPopups) {
      return;
    }
    for (var i = 0; i < ppsPopups.length; i++) {
      if (ppsPopups[i].is_visible) {
        _ppsPositionPopup({ popup: ppsPopups[i] });
      }
    }
  });
});
