// Classic PopUp PRO add_options module (legacy/add_options/js), the triggers that are free in CES, unchanged: page bottom,
// inactivity, after comment, link follow, build-in page, AdBlock, several pages visited, and the URL pattern rule. In the
// free plugin since CES 2.3.0, so the popups moved from Classic Popup have them without CES PRO too (CES PRO keeps the
// rest of add_options: closing after an action or a time, Vimeo full screen, iframe "display only", Logout Reminder,
// Google Analytics, "until e-mail confirmed").
// Opend popup - after user scrolled down to the bottom or, if there are no scroll - show immediately - main option
var g_ppsOnPageBottomPopups = [],
  g_ppsOnInactivePopups = {},
  g_ppsOnInactiveIdleTime = 0;

jQuery(document).bind('ppsAfterPopupsInit', function (e, popups) {
  var bindInactivePopups = false;
  for (var i = 0; i < ppsPopups.length; i++) {
    if (ppsPopups[i].params.main.show_on == 'page_bottom') {
      g_ppsOnPageBottomPopups.push(ppsPopups[i]);
    }
    if (ppsPopups[i].params.main.show_on == 'after_inactive') {
      var inactiveTimeValue = parseInt(ppsPopups[i].params.main.show_on_after_inactive_value);
      if (inactiveTimeValue) {
        if (!g_ppsOnInactivePopups[inactiveTimeValue]) {
          g_ppsOnInactivePopups[inactiveTimeValue] = [];
        }
        g_ppsOnInactivePopups[inactiveTimeValue].push(ppsPopups[i]);
        bindInactivePopups = true;
      }
    }
    if (ppsPopups[i].params.main.show_on == 'after_comment') {
      ppsCheckShowPopup(ppsPopups[i]);
    }
    if (ppsPopups[i].params.main.show_on == 'link_follow') {
      var hashParams = toeGetHashParams();
      if (hashParams && hashParams.length && toeInArray('ppsShowPopUp_' + ppsPopups[i].id, hashParams) !== -1) {
        if (!_ppsPopupBindDelay(ppsPopups[i], 'show_on_link_follow_delay', 'show_on_link_follow_enb_delay')) {
          ppsCheckShowPopup(ppsPopups[i]);
        }
      }
    }
    // Build-in page content
    if (ppsPopups[i].params.main.show_on == 'build_in_page') {
      _ppsShowBuildInPopup(ppsPopups[i]);
    }
    // AdBlock detection
    if (ppsPopups[i].params.main.show_on == 'adblock_detected') {
      if (typeof g_ppsAdBlockDisabled === 'undefined') {
        ppsCheckShowPopup(ppsPopups[i]);
      }
    }
    if (ppsPopups[i].params.main.show_on == 'visit_several_pages') {
      _ppsCheckShowVisitPageCnt(ppsPopups[i]);
    }
  }
  if (g_ppsOnPageBottomPopups.length) {
    _ppsBindPageBottomEvent();
  }
  if (bindInactivePopups) {
    _ppsBindInactivePopups();
  }
});
jQuery(document).bind('ppsBeforePopupsStartInit', function (e, popups) {
  _ppsCheckRemoveHidePregUrlPopUp();
});
function _ppsCheckShowVisitPageCnt(popup) {
  if (popup && popup.id) {
    var key = '_pps_page_cnt_' + popup.id;
    var visitedPages = parseInt(getCookiePps(key));
    if (!visitedPages) {
      visitedPages = 0;
    }
    if (visitedPages && /*because we start from 0 - we add "+ 1" here*/ visitedPages + 1 >= parseInt(popup.params.main.visit_page_cnt)) {
      ppsCheckShowPopup(popup);
      visitedPages = 0;
    } else visitedPages++;
    setCookiePps(key, visitedPages);
  }
}
function _ppsCheckRemoveHidePregUrlPopUp() {
  for (var i = 0; i < ppsPopups.length; i++) {
    if (ppsPopups[i].params.main.hide_preg_url) {
      ppsPopups[i].params.main.hide_preg_url = jQuery.trim(ppsPopups[i].params.main.hide_preg_url);
      if (ppsPopups[i].params.main.hide_preg_url && ppsPopups[i].params.main.hide_preg_url != '') {
        var urlRegExp = new RegExp(ppsPopups[i].params.main.hide_preg_url, 'i');
        var matched = false;
        if (window.location.href.match(urlRegExp)) {
          matched = true;
        }
        var hideShowRevert = ppsPopups[i].params.main.hide_preg_url_show && parseInt(ppsPopups[i].params.main.hide_preg_url_show);
        if ((!hideShowRevert && matched) || (hideShowRevert && !matched)) {
          ppsPopups.splice(i, 1);
          return _ppsCheckRemoveHidePregUrlPopUp();
        }
      }
    }
  }
}
function _ppsBindPageBottomEvent() {
  var docHt = jQuery(document).height(),
    wndHt = jQuery(window).height(),
    renderClb = function () {
      for (var i = 0; i < g_ppsOnPageBottomPopups.length; i++) {
        if (!g_ppsOnPageBottomPopups[i].is_visible && !g_ppsOnPageBottomPopups[i].is_rendered) {
          ppsCheckShowPopup(g_ppsOnPageBottomPopups[i]);
        }
      }
    },
    checkScrollCheckClb = function () {
      if (jQuery(window).scrollTop() + jQuery(window).height() == jQuery(document).height()) {
        renderClb();
      }
    };
  if (docHt > wndHt) {
    jQuery(window).bind('scroll', checkScrollCheckClb);
    jQuery(window).bind('resize', checkScrollCheckClb);
    jQuery(window).bind('orientationchange', checkScrollCheckClb);
  } else {
    renderClb();
  }
}
function _ppsBindInactivePopups() {
  jQuery(window).bind('mousemove keypress cick scroll', function () {
    g_ppsOnInactiveIdleTime = 0;
  });
  setInterval(timerIncrement, 1000); // 1 second
}
function timerIncrement() {
  g_ppsOnInactiveIdleTime += 1; // Increment for 1 second
  if (g_ppsOnInactivePopups && g_ppsOnInactivePopups[g_ppsOnInactiveIdleTime] && g_ppsOnInactivePopups[g_ppsOnInactiveIdleTime].length) {
    for (var i = 0; i < g_ppsOnInactivePopups[g_ppsOnInactiveIdleTime].length; i++) {
      if (!g_ppsOnInactivePopups[g_ppsOnInactiveIdleTime][i].is_visible /*&& !g_ppsOnInactivePopups[ g_ppsOnInactiveIdleTime ][ i ].is_rendered*/) {
        ppsCheckShowPopup(g_ppsOnInactivePopups[g_ppsOnInactiveIdleTime][i]);
      }
    }
    // Let's show always all inactivity PopUps
    //delete g_ppsOnInactivePopups[ g_ppsOnInactiveIdleTime ];
  }
}
function _ppsShowBuildInPopup(popup) {
  var shell = ppsGetPopupShell(popup),
    buildInShell = jQuery('.ppsBuildInPopup[data-id="' + popup.id + '"]');
  popup._notResizeHeight = true;
  buildInShell.html('').append(shell);
  shell.css({
    top: 0,
    left: 0,
    position: 'static',
    'z-index': 1,
  });
  buildInShell.css({
    position: 'relative',
    padding: '0',
    margin: '0',
    display: 'inline-block',
  });
  ppsCheckShowPopup(popup, {
    ignoreBgOverlay: true,
    ignorePosition: true,
  });
}
