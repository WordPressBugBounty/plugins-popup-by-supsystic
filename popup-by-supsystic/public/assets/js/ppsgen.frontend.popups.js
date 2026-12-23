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

(function (jQuery) {
  'use strict';

  // Extension point
  window.PpsgenPopupExtend = window.PpsgenPopupExtend || {};
  window.PpsgenPopupController = 'popup';

  // What the popup shows to this visitor alone: the smart tags filled in for them, their own coupon code
  const PERSONAL = '.ces-smart, .ces-smart-done, .ces-coupon-code';

  class PpsgenPopup {
    constructor(element) {
      this.$el = jQuery(element);
      this.id = this.$el.data('popup-id');
      this.globalPopupSettings = window['ppsgenFrontendPopup' + this.id] || {};
      this.settings = window['ppsgenPopupSettings_' + this.id] || {};
      this.isVisible = false;
      this.timer = null;
      this.inactivityTimer = null;
      this.scrollShown = false;
      this.exitShown = false;
      this.adblockChecked = false;

      this.openedAt = null;
      this.closedAt = null;

      this.uniqueKey = 'ppsgen_seen_' + this.id;
      this.uniqueTTL = 30 * 24 * 60 * 60 * 1000;

      // Allow extension version to extend constructor
      this.extend('constructor', [element]);
      this.init();
    }

    // Method to call extension
    extend(methodName, args = []) {
      if (typeof window.PpsgenPopupExtend[methodName] === 'function') {
        return window.PpsgenPopupExtend[methodName].apply(this, args);
      }
      return null;
    }

    init() {
      if (this.extend('init')) return;
      // A popup migrated from Classic Popup to the CES design: what visitors did with its Classic version counts
      if (this.settings.classic_native) {
        this.seedClassicState();
      }
      // "Push the site header down" (design.popup_push_page): the page moves while this popup is on the screen
      if (this.$el.is('[data-ppsgen-push]') && window.CesPushPage) window.CesPushPage.watch(this);
      this.bindEvents();
      if (this.$el.hasClass('ppsgenPopupForceshow')) {
        this.show();
      } else {
        this.checkShowConditions();
      }
    }

    bindEvents() {
      const self = this;
      this.$el.find('.ppsgenPopupClose').on('click', () => {
        this.hide();
      });

      if (this.settings.close_on === 'overlay_click') {
        if (this.$el.closest('.ppsgenPopupOverlay').length === 0) {
          jQuery(document).on('click.ppsgenCloseOnOutside', (e) => {
            const $popupWrapper = this.$el.closest('.ppsgenPopupWrapper');
            if (!$popupWrapper.length) return;
            if (!$popupWrapper.is(e.target) && $popupWrapper.has(e.target).length === 0) {
              this.hide();
              jQuery(document).off('click.ppsgenCloseOnOutside');
            }
          });
        }
        this.$el.closest('.ppsgenPopupOverlay').on('click', (e) => {
          if (jQuery(e.target).hasClass('ppsgenPopupOverlay')) {
            self.hide();
          }
        });
      }

      this.$el.on('click', '.ppsgenPopupActionTrigger', (e) => {
        const $target = jQuery(e.target).closest('.ppsgenPopupActionTrigger');
        if ($target.closest('.ppsgenFormWrapper').length > 0) return;
        const keyBase = 'ppsgen_popup_' + self.id;
        const keyTime = keyBase + '_action';
        const keyMetaList = keyBase + '_actions_meta';
        let actionMeta = null;
        const clicked = this.interactive(e.target);
        const clickedEl = clicked && $target[0].contains(clicked) ? clicked : $target[0];
        const classes = $target.attr('class').split(/\s+/);
        for (let cls of classes) {
          if (cls.startsWith('ppsgenPopupActionTrigger_')) {
            actionMeta = cls.substring('ppsgenPopupActionTrigger_'.length);
            break;
          }
        }
        let sentMetaList = [];
        const stored = localStorage.getItem(keyMetaList);
        if (stored) {
          try {
            sentMetaList = JSON.parse(stored);
          } catch (e) {
            sentMetaList = [];
          }
        }
        if (actionMeta && sentMetaList.includes(actionMeta)) {
          return;
        }
        if (actionMeta) {
          sentMetaList.push(actionMeta);
          localStorage.setItem(keyMetaList, JSON.stringify(sentMetaList));
        }
        if (!localStorage.getItem(keyTime)) {
          localStorage.setItem(keyTime, Date.now());
        }
        self.countOnce(clickedEl, 'action', actionMeta, self.kindOf(clickedEl));
      });

      this.bindStats();

      this.$el.on('ppsgenFormSuccess', (e, form_id) => {
        if (form_id) {
          window.ppsgenTrack('ces_popup_submit', Object.assign(self.trackData(), { form_id: form_id }));
          const key = 'ppsgen_popup_' + self.id;
          localStorage.setItem(key + '_form_submitted', Date.now());
          // Classic Popup counted a subscription as an action ("until the visitor acts in the popup")
          if (self.settings.classic_native) {
            localStorage.setItem(key + '_action', Date.now());
          }
          self.sendStats('submit', { action_meta: form_id || '' });
        }
      });

      jQuery(window).on('resize', () => this.checkDevices());

      // A "Close the popup" button (Free since 2.3.0, as in Classic Popup); its link "#" does not jump the page
      this.$el.on('click', 'button[data-type="close_popup"]', (e) => {
        const href = jQuery(e.currentTarget).closest('a').attr('href');
        if (!href || href === '#') {
          e.preventDefault();
        }
        this.hide();
      });

      if (this.settings.classic_native) {
        this.bindClassicEntryPoints();
      }

      // CES.open(id) / CES.close(id) from the site's own code
      jQuery(document).on('ppsgenCesOpen', (e, id) => {
        if (String(id) === String(this.id)) this.open();
      });
      jQuery(document).on('ppsgenCesClose', (e, id) => {
        if (String(id) === String(this.id)) this.hide();
      });

      this.extend('bindEvents');
    }

    /**
     * A popup migrated from Classic Popup (settings.classic_native = its Classic id): its Classic links, page hash and
     * JS calls (classic_import/alias.php turns them into supsysticCesShowPopup) and the links its old shortcode prints
     * open it whatever its trigger, as in Classic. Click popups and link-follow popups already listen to them.
     */
    bindClassicEntryPoints() {
      const showOn = this.settings.show_on;
      if (showOn === 'click_on_element') {
        return;
      }
      jQuery(document).on('supsysticCesShowPopup_' + this.id, () => setTimeout(() => this.open(), showOn === 'link_follow' ? this.getDelay('link_follow') : 0));
      if (showOn === 'link_follow') {
        return;
      }
      jQuery(document).on('click', '[href*="#supsystic-ces-popup-"], [title*="#supsystic-ces-popup-"]', (e) => {
        if (!cesLinksToPopup(e.currentTarget.getAttribute('href'), this.id) && !cesLinksToPopup(e.currentTarget.getAttribute('title'), this.id)) {
          return;
        }
        e.preventDefault();
        this.open();
      });
      if (cesLinksToPopup(window.location.hash, this.id)) {
        setTimeout(() => this.open(), 0);
      }
    }

    /**
     * Once per browser: Classic Popup's cookies of this popup (pps_show_<id>, pps_times_showed_<id>, pps_actions_<id>)
     * → the CES keys, so visitors who already saw, closed or used the Classic popup are not shown it again
     */
    seedClassicState() {
      const classicId = parseInt(this.settings.classic_native, 10);
      const key = 'ppsgen_popup_' + this.id;
      try {
        if (!classicId || localStorage.getItem(key + '_classic')) {
          return;
        }
        const cookie = (name) => {
          const m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
          if (!m) return null;
          try {
            return decodeURIComponent(m[1]);
          } catch (e) {
            return m[1];
          }
        };
        const now = Date.now();
        const shown = cookie('pps_show_' + classicId);
        if (shown) {
          if (!localStorage.getItem(key + '_visited')) localStorage.setItem(key + '_visited', now);
          if (!localStorage.getItem(this.uniqueKey)) localStorage.setItem(this.uniqueKey, now);
          const times = parseInt(cookie('pps_times_showed_' + classicId), 10);
          const last = shown !== '1' ? Date.parse(shown) : NaN;
          if (times > 0 && !isNaN(last) && !localStorage.getItem(key + '_count')) {
            localStorage.setItem(key + '_count', JSON.stringify({ count: times, last: last }));
          }
        }
        if (cookie('pps_actions_' + classicId) && !localStorage.getItem(key + '_action')) {
          localStorage.setItem(key + '_action', now);
        }
        localStorage.setItem(key + '_classic', '1');
      } catch (e) {}
    }

    checkShowConditions() {
      const extResult = this.extend('checkShowConditions');
      if (extResult !== null) return;

      // the visit rules (CES 2.3.0) before "Show to", which counts a view
      if (!this.checkDevices() || !this.checkVisitRules() || !this.checkShowTo()) return;

      const showOn = this.settings.show_on;
      // CES 2.3.0: the visitor just confirmed the form of this popup by email (re-booking, double opt-in): it does not
      // open by itself again in this visit; a click on a button or link that opens it still works
      try {
        if (sessionStorage.getItem('ppsgen_popup_' + this.id + '_confirmed') && ['click_on_page', 'click_on_element', 'hover_element', 'link_follow', 'js_event', 'build_in_page'].indexOf(showOn) === -1) return;
      } catch (e) {}
      const delay = this.getDelay(showOn);

      switch (showOn) {
        case 'page_load':
          if (this.settings.page_load_global_delay) {
            const key = 'ppsgen_popup_page_load_global_' + this.id;
            let firstVisit = parseInt(localStorage.getItem(key), 10);
            const now = Date.now();
            if (!firstVisit) {
              firstVisit = now;
              localStorage.setItem(key, firstVisit);
            }
            const waitMs = delay;
            const passed = now - firstVisit;
            if (passed >= waitMs) {
              this.show();
            } else {
              setTimeout(() => this.show(), waitMs - passed);
            }
          } else {
            setTimeout(() => this.show(), delay);
          }
          break;
        case 'click_on_page':
          jQuery('body').one('click', () => setTimeout(() => this.show(), delay));
          break;
        case 'click_on_element':
          // A link, menu item URL or title attribute with #supsystic-ces-popup-ID, or onclick="supsysticCesShowPopup(ID, this)"
          jQuery(document).on('click', '[href*="#supsystic-ces-popup-"], [title*="#supsystic-ces-popup-"]', (e) => {
            if (!cesLinksToPopup(e.currentTarget.getAttribute('href'), this.id) && !cesLinksToPopup(e.currentTarget.getAttribute('title'), this.id)) {
              return;
            }
            e.preventDefault();
            setTimeout(() => this.open(), delay);
          });
          jQuery(document).on('supsysticCesShowPopup_' + this.id, () => setTimeout(() => this.open(), delay));
          if (cesLinksToPopup(window.location.hash, this.id)) {
            setTimeout(() => this.open(), delay);
          }
          break;
        case 'scroll_window':
          jQuery(window).on('scroll', () => {
            if (this.scrollShown) return;
            const perc = this.settings.show_on_scroll_window_perc_scroll || 0;
            const scrolled = (jQuery(window).scrollTop() / (jQuery(document).height() - jQuery(window).height())) * 100;
            if (scrolled >= perc) {
              this.scrollShown = true;
              setTimeout(() => this.show(), delay);
            }
          });
          break;
        case 'on_exit': {
          const fire = () => {
            if (this.exitShown) return;
            this.exitShown = true;
            this.show();
          };
          // CES 2.3.0, new popups: the mouse leaves through the top edge (to the tabs or the address bar) only
          const topOnly = cesOn(this.settings.on_exit_top);
          jQuery(document).on('mouseleave', (e) => {
            if (topOnly && typeof e.clientY === 'number' && e.clientY > 10) return;
            fire();
          });
          // "Also on phones": a fast scroll up, the Back button, or coming back to the tab
          if (cesOn(this.settings.on_exit_mobile)) {
            CesMobileExit.listen(this, fire);
          }
          break;
        }
        case 'scroll_element': {
          // CES 2.3.0: an element (CSS id or class) comes into view
          const $target = cesFind(this.settings.show_on_scroll_element);
          if (!$target.length) break;
          const fire = () => {
            if (this.scrollShown) return;
            this.scrollShown = true;
            setTimeout(() => this.show(), delay);
          };
          if ('IntersectionObserver' in window) {
            const io = new IntersectionObserver((entries) => {
              if (entries.some((en) => en.isIntersecting)) {
                io.disconnect();
                fire();
              }
            }, { threshold: 0.15 });
            $target.each((_, el) => io.observe(el));
          } else {
            jQuery(window).on('scroll', () => {
              const top = $target.first().offset().top;
              if (jQuery(window).scrollTop() + jQuery(window).height() >= top) fire();
            });
          }
          break;
        }
        case 'hover_element': {
          // CES 2.3.0: the mouse moves over an element (on phones, a tap on it)
          const sel = cesSelector(this.settings.show_on_hover_element);
          if (!sel) break;
          jQuery(document).on('mouseenter touchstart', sel, () => {
            if (this.hoverShown) return;
            this.hoverShown = true;
            setTimeout(() => this.show(), delay);
          });
          break;
        }
        case 'js_event': {
          // CES 2.3.0: document.dispatchEvent(new CustomEvent('ces:open', { detail: { id: 12 } })) or CES.open(12)
          const name = String(this.settings.show_on_js_event || '').trim() || 'ces:open';
          const handler = (e) => {
            const want = e && e.detail && typeof e.detail === 'object' ? e.detail.id || e.detail.popup : e && e.detail;
            if (want && String(want) !== String(this.id)) return;
            setTimeout(() => this.open(), delay);
          };
          document.addEventListener(name, handler);
          if (name !== 'ces:open') window.addEventListener(name, handler);
          break;
        }
        case 'page_bottom':
          jQuery(window).on('scroll', () => {
            if (this.scrollShown) return;
            if (jQuery(window).scrollTop() + jQuery(window).height() >= jQuery(document).height() - 100) {
              this.scrollShown = true;
              this.show();
            }
          });
          break;
        case 'after_inactive': {
          const inactiveMs = (parseInt(this.settings.show_on_after_inactive_value, 10) || 10) * 1000;
          const resetInactivity = () => {
            if (this.inactiveShown) return;
            clearTimeout(this.inactivityTimer);
            this.inactivityTimer = setTimeout(() => {
              this.inactiveShown = true;
              this.show();
            }, inactiveMs);
          };
          jQuery(document).on('mousemove keydown scroll touchstart', resetInactivity);
          resetInactivity();
          break;
        }
        case 'after_comment': {
          // The server sets this cookie for a minute after a comment or review is posted
          const match = document.cookie.match(/(?:^|; )ppsgen_after_comment=([^;]*)/);
          let ids = [];
          try {
            ids = match ? JSON.parse(decodeURIComponent(match[1])) : [];
          } catch (e) {
            ids = [];
          }
          if (Array.isArray(ids) && ids.map(String).includes(String(this.id))) {
            this.show();
          }
          break;
        }
        case 'after_checkout':
        case 'build_in_page':
          // Only rendered on the order-received page, or where its shortcode is placed
          this.show();
          break;
        case 'link_follow':
          jQuery(document).on('click', '[href*="#supsystic-ces-popup-"]', (e) => {
            if (!cesLinksToPopup(e.currentTarget.getAttribute('href'), this.id)) {
              return;
            }
            e.preventDefault();
            setTimeout(() => this.open(), delay);
          });
          if (cesLinksToPopup(window.location.hash, this.id)) {
            setTimeout(() => this.open(), delay);
          }
          break;
        case 'adblock_detected':
          this.detectAdblock(() => this.show());
          break;
        case 'visit_several_pages': {
          const visitKey = 'ppsgen_visit_' + this.id;
          let visits = 1;
          try {
            visits = (parseInt(localStorage.getItem(visitKey), 10) || 0) + 1;
            localStorage.setItem(visitKey, visits);
          } catch (e) {}
          if (visits >= (parseInt(this.settings.visit_page_cnt, 10) || 1)) {
            this.show();
          }
          break;
        }
        default:
          // a trigger another part adds (PRO: added_to_cart)
          this.extend('trigger_' + showOn, [delay]);
          break;
      }
    }

    // A hidden bait element and script: ad blockers hide or block them
    detectAdblock(callback) {
      if (this.adblockChecked) return;
      this.adblockChecked = true;
      const bait = document.createElement('div');
      bait.className = 'ad adsbox advert banner ad-banner ad-placement';
      bait.style.cssText = 'width:1px;height:1px;position:absolute;left:-9999px;';
      document.body.appendChild(bait);
      setTimeout(() => {
        const blocked = bait.offsetHeight === 0 || window.getComputedStyle(bait).display === 'none';
        document.body.removeChild(bait);
        if (blocked) {
          callback();
          return;
        }
        const self = document.querySelector('script[src*="ppsgen.frontend.popups.js"]');
        if (!self) return;
        const baitScript = document.createElement('script');
        baitScript.src = self.src.replace(/ppsgen\.frontend\.popups\.js.*$/, 'ads.js?r=' + Math.random().toString(36).substring(2, 10));
        baitScript.async = true;
        baitScript.onerror = () => callback();
        document.body.appendChild(baitScript);
      }, 100);
    }

    /**
     * CES 2.3.0 "+ Add condition" rules worked out in the browser (so they also work on cached pages): where the visit
     * came from (referrer), UTM / query parameters remembered for the visit, new or returning visitor, browser and OS.
     * Each is "Show only" or "Hide"; a rule that is not set does nothing.
     */
    checkVisitRules() {
      const s = this.settings;
      const visit = CesVisit.get();
      const rule = (key, match) => {
        const action = String(s[key + '_action'] || '');
        if (action !== 'show' && action !== 'hide') return true;
        const m = !!match();
        return action === 'show' ? m : !m;
      };
      const lines = (v) => String(v || '').split(/[\r\n,]+/).map((x) => x.trim()).filter(Boolean);
      const norm = (u) => String(u || '').toLowerCase().replace(/^[a-z]+:\/\//, '').replace(/^www\./, '').replace(/\/+$/, '');
      if (!rule('referrer', () => {
        const how = String(s.referrer_match || 'contains');
        const page = document.referrer ? cesHost(document.referrer) : '';
        if (how === 'internal') return page !== '' && page === cesHost(location.href);
        if (how === 'external') return visit.ref !== '' || (page !== '' && page !== cesHost(location.href));
        const ref = norm(visit.ref);
        if (ref === '') return false;
        return lines(s.referrer_value).some((v) => {
          const want = norm(v);
          if (!want) return false;
          return how === 'equals' ? ref === want || cesHost('https://' + ref) === want : ref.indexOf(want) !== -1;
        });
      })) return false;
      if (!rule('query_param', () => {
        const wants = lines(s.query_param);
        CesVisit.remember(wants.map((w) => w.split('=')[0].trim()));
        const q = CesVisit.get().q;
        return wants.some((w) => {
          const i = w.indexOf('=');
          const k = (i === -1 ? w : w.slice(0, i)).trim().toLowerCase();
          if (!k || !(k in q)) return false;
          if (i === -1) return true;
          const re = new RegExp('^' + w.slice(i + 1).trim().toLowerCase().replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*') + '$');
          return re.test(String(q[k]).toLowerCase());
        });
      })) return false;
      if (!rule('visitor_type', () => {
        const type = String(s.visitor_type || 'new');
        if (type === 'returning') return visit.n > 1;
        if (type === 'nth') return visit.n >= Math.max(1, parseInt(s.visitor_type_nth, 10) || 2);
        return visit.n <= 1;
      })) return false;
      const env = cesEnv();
      if (!rule('browsers', () => [].concat(s.browsers || []).indexOf(env.browser) !== -1)) return false;
      if (!rule('os', () => [].concat(s.os || []).indexOf(env.os) !== -1)) return false;
      const ext = this.extend('checkVisitRules', [visit, env]);
      return ext === null ? true : !!ext;
    }

    getDelay(showOn) {
      const proDelay = this.extend('getDelay', [showOn]);
      if (proDelay !== null) return proDelay;

      switch (showOn) {
        case 'page_load':
          return this.settings.show_on_page_load_delay ? this.settings.show_on_page_load_delay * 1000 : 0;
        case 'click_on_element':
          return this.settings.show_on_click_on_el_delay ? this.settings.show_on_click_on_el_delay * 1000 : 0;
        case 'link_follow':
          return this.settings.show_on_link_follow_delay ? this.settings.show_on_link_follow_delay * 1000 : 0;
        case 'scroll_window':
          return this.settings.show_on_scroll_window_delay ? this.settings.show_on_scroll_window_delay * 1000 : 0;
        default:
          return 0;
      }
    }

    checkDevices() {
      const extResult = this.extend('checkDevices');
      if (extResult !== null) return extResult;

      const action = this.settings.hide_for_devices_action;
      if (!action) return true;
      const devices = this.settings.hide_for_devices || [];
      const width = window.innerWidth;
      const isMobile = width <= 767.98;
      const isTablet = width > 767.98 && width <= 1023.98;
      const isDesktop = width > 1023.98;
      const match = (devices.includes('mobile') && isMobile) || (devices.includes('tablet') && isTablet) || (devices.includes('desktop') && isDesktop);
      const shouldShow = action === 'show' ? match : !match;
      if (!shouldShow) this.hide();
      return shouldShow;
    }

    /** "Show to" when the page opens: is the trigger set at all. Nothing is written here: the visitor has not seen it yet */
    checkShowTo() {
      const extResult = this.extend('checkShowTo');
      if (extResult !== null) return extResult;

      if (this.settings.show_to !== 'until_make_action') return this.withinLimit();
      // Free since 2.3.0 (Classic Popup had it for free): until the visitor acts in the popup, then for N days
      const key = 'ppsgen_popup_' + this.id;
      const actionTime = parseInt(localStorage.getItem(key + '_action'), 10);
      const expireDays = parseInt(this.settings.show_to_until_make_action_days || 0, 10);
      if (!actionTime || isNaN(actionTime)) return true;
      if (expireDays > 0 && Date.now() - actionTime >= expireDays * 86400000) {
        localStorage.removeItem(key + '_action');
        return true;
      }
      return false;
    }

    /** "A limited number of times": how often and since when this browser saw it; over = that period is gone */
    shownTimes() {
      const periods = { hour: 3600000, day: 86400000, week: 604800000, month: 2592000000 };
      let data;
      try {
        data = JSON.parse(localStorage.getItem('ppsgen_popup_' + this.id + '_count') || '{}') || {};
      } catch (e) {
        data = {};
      }
      const last = parseInt(data.last || 0, 10) || 0;
      return { count: parseInt(data.count || 0, 10) || 0, last: last, over: Date.now() - last >= (periods[this.settings.count_times_mes || 'day'] || periods.day) };
    }

    /** "Only on the first visit" and "A limited number of times": may this browser see the popup (again) now? Only reads */
    withinLimit() {
      if (this.settings.show_to === 'first_time_visit') {
        const seen = parseInt(localStorage.getItem('ppsgen_popup_' + this.id + '_visited'), 10);
        const days = parseInt(this.settings.show_to_first_time_visit_days || 0, 10);
        return isNaN(seen) || (days > 0 && Date.now() - seen >= days * 86400000);
      }
      if (this.settings.show_to === 'count_times') {
        const shown = this.shownTimes();
        return shown.over || shown.count < (parseInt(this.settings.count_times_num || 0, 10) || 0);
      }
      return true;
    }

    /** The popup is on the screen: one showing more (CES 2.3.2; it was counted when the page opened, seen or not) */
    countShowing() {
      if (this.$el.hasClass('ppsgenPopupForceshow')) return;
      const key = 'ppsgen_popup_' + this.id;
      try {
        if (this.settings.show_to === 'first_time_visit') {
          // opened by a link again: the days still go from the first time
          if (this.withinLimit()) localStorage.setItem(key + '_visited', Date.now());
        } else if (this.settings.show_to === 'count_times') {
          const shown = this.shownTimes();
          localStorage.setItem(key + '_count', JSON.stringify(shown.over ? { count: 1, last: Date.now() } : { count: shown.count + 1, last: shown.last }));
        }
      } catch (e) {}
    }

    /** The visitor or the site asks for it (a click on its link, CES.open): the limits do not stop it, as they never did */
    open() {
      this.asked = true;
      try {
        this.show();
      } finally {
        this.asked = false;
      }
    }

    show(fromQueue) {
      if (!fromQueue && !this.isVisible && !this.$el.hasClass('ppsgenPopupForceshow')) {
        // seen since the page opened: in another tab, or here by a click
        if (!this.asked && !this.withinLimit()) return;
        // "Popups per visit" (Settings › Popups): when the cap is on, popups wanting to show at the same moment go by
        // their priority, and a popup the visitor has not seen in this visit waits for a free place
        if (CesVisit.capped(this)) return;
      }
      jQuery(document).trigger('ppsgenPopupShowAction');
      // when this browser saw the popup and acted in it before this showing (the statistics)
      const opens = !this.isVisible;
      if (opens && window.ppsgenStats) {
        this.before = {
          seen: window.ppsgenStats.last(this.id, 'v', this.uniqueKey),
          acted: window.ppsgenStats.last(this.id, 'a', 'ppsgen_popup_' + this.id + '_action'),
        };
      }
      const extResult = this.extend('show');
      if (extResult !== null) {
        // shown by CES PRO's own show(): the analytics event is sent here for both (CES 2.3.2: with PRO there was none)
        if (opens && this.isVisible) {
          this.countShowing();
          window.ppsgenTrack('ces_popup_view', this.trackData());
        }
        return;
      }

      if (this.isVisible) return;
      this.isVisible = true;
      this.countShowing();
      window.ppsgenTrack('ces_popup_view', this.trackData());
      this.openedAt = Date.now();
      const anim = this.settings.popup_anim_show || '';

      if (this.settings.hide_close_btn === '1' || this.settings.hide_close_btn === 1 || this.settings.hide_close_btn === true) {
        this.$el.find('.ppsgenPopupClose').hide();
      } else {
        this.$el.find('.ppsgenPopupClose').show();
      }

      this.$el.closest('.ppsgenPopupOverlay').show();
      this.$el.closest('.ppsgenPopupOverlay').addClass('ppsgenAnimated fadeIn');

      this.$el.closest('.ppsgenPopupWrapper').show();
      this.$el.closest('.ppsgenPopupWrapper').addClass('ppsgenAnimated ' + anim);

      this.$el.closest('.ppsgenPopupOverlay').one('animationend', () => this.$el.closest('.ppsgenPopupOverlay').removeClass('ppsgenAnimated fadeIn'));
      this.$el.closest('.ppsgenPopupWrapper').one('animationend', () => this.$el.closest('.ppsgenPopupWrapper').removeClass('ppsgenAnimated ' + anim));

      if (this.settings.hide_other) {
        PpsgenPopupManager.hideAllExcept(this.id);
      }

      let isUnique = 0;
      let seen = localStorage.getItem(this.uniqueKey);
      if (!seen) {
        isUnique = 1;
      } else {
        const seenTime = parseInt(seen, 10);
        if (isNaN(seenTime) || Date.now() - seenTime > this.uniqueTTL) {
          isUnique = 1;
        }
      }
      if (isUnique) {
        localStorage.setItem(this.uniqueKey, Date.now());
      }

      this.logEvent('view', { is_unique: isUnique });

      this.initFacebookPage();
    }

    initFacebookPage() {
      const $wrapper = this.$el.find('.ppsgenPopupFbWrapper');
      if (!$wrapper.length) return;
      const $scrollable = this.$el.find('.ppsgenPopupScrollable');
      $wrapper.empty();
      $wrapper.parent().addClass('ppsgen-popup-fb-frame-field');
      const $popup = this.$el.closest('.ppsgenPopup-' + this.id);
      if (!$popup.length) return;
      const buildIframe = () => {
        $wrapper.empty();
        let totalInnerHeight = Math.floor($scrollable.outerHeight());
        let popupHeight = Math.floor($popup.outerHeight());
        let fbHeight = Math.floor(this.$el.find('.ppsgen-popup-fb-frame-field').outerHeight());
        let height = popupHeight - (totalInnerHeight - fbHeight) - 20;
        const width = Math.floor($wrapper.outerWidth());
        // const height = Math.floor($popup.outerHeight() - 20);
        this.$el.find('.ppsgen-popup-fb-frame-field').css('height', height + 'px');
        const href = $wrapper.data('href');
        if (!href) return;
        const fbUrl = `https://www.facebook.com/plugins/page.php?` + `href=${href}` + `&tabs=timeline` + `&width=${width}` + `&height=${height}` + `&small_header=true` + `&adapt_container_width=true` + `&hide_cover=false` + `&show_facepile=true&appId`;
        // The address comes from the page markup: set it as an attribute, never as part of an HTML string
        const $iframe = jQuery('<iframe></iframe>').attr({
          src: fbUrl,
          width: width,
          height: height,
          style: `border:none;overflow:hidden;width:100%;height:${height}px`,
          scrolling: 'no',
          frameborder: '0',
          allow: 'autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share',
        });
        $wrapper.empty().append(jQuery('<div class="fb-widget-container" style="width:100%;height:100%;"></div>').append($iframe));
      };
      buildIframe();
      buildIframe();
      let resizeTimer;
      jQuery(window).on('resize.fbWidget' + this.id, () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
          buildIframe();
        }, 150);
      });
      $popup.on('ppsgen-popup-close', () => {
        jQuery(window).off('resize.fbWidget' + this.id);
        $wrapper.empty();
      });
    }

    // what the analytics events say about this popup: id, name, and for an A/B variant its main popup
    trackData() {
      const d = window['ppsgenFrontendPopup' + this.id] || {};
      const base = parseInt(d.ab_base || 0, 10);
      return { id: this.id, name: String(d.name || ''), variant: base ? String(this.id) : '', main_id: base || this.id };
    }

    hide() {
      const extResult = this.extend('hide');
      if (extResult !== null) return;

      if (!this.isVisible) return;
      this.isVisible = false;
      this.closedAt = Date.now();
      window.ppsgenTrack('ces_popup_close', this.trackData());
      // remembered in this browser for the "closed popup X" display condition (CES 2.3.0)
      try {
        localStorage.setItem('ppsgen_popup_' + this.id + '_closed', String(this.closedAt));
      } catch (e) {}
      clearTimeout(this.timer);
      clearTimeout(this.inactivityTimer);
      const anim = this.settings.popup_anim_hide || '';

      this.$el.closest('.ppsgenPopupOverlay').addClass('ppsgenAnimated fadeOut');
      this.$el.closest('.ppsgenPopupWrapper').addClass('ppsgenAnimated ' + anim);

      this.pauseIframeVideos();

      this.$el.closest('.ppsgenPopupOverlay').one('animationend', () => this.$el.closest('.ppsgenPopupOverlay').removeClass('ppsgenAnimated fadeOut').hide());
      this.$el.closest('.ppsgenPopupWrapper').one('animationend', () =>
        this.$el
          .closest('.ppsgenPopupWrapper')
          .removeClass('ppsgenAnimated ' + anim)
          .hide()
      );

      const duration = this.closedAt - this.openedAt;
      this.logEvent('close', {
        // closed straight away, nothing done
        is_bounce: duration < 4000 && !this.showing().acted ? 1 : 0,
        time_on_screen: duration,
      });
    }

    pauseIframeVideos() {
      const iframes = this.$el.find('iframe');
      if (!iframes.length) return;
      iframes.each(function () {
        const iframe = this;
        try {
          const doc = iframe.contentDocument || iframe.contentWindow.document;
          if (!doc) return;
          const videos = doc.querySelectorAll('video');
          videos.forEach((video) => {
            if (!video.paused) {
              video.pause();
            }
          });
        } catch (e) {}
        iframe.contentWindow?.postMessage(
          JSON.stringify({
            event: 'command',
            func: 'pauseVideo',
            args: [],
          }),
          '*'
        );
        iframe.contentWindow?.postMessage(
          {
            method: 'pause',
          },
          '*'
        );
      });
    }

    getDeviceType() {
      const extResult = this.extend('getDeviceType');
      if (extResult !== null) return extResult;

      const ua = navigator.userAgent.toLowerCase();
      const isMobile = /(android|webos|iphone|ipod|blackberry|iemobile|opera mini|mobile)/i.test(ua);
      const isTablet = /(tablet|ipad|playbook|silk|kindle|android(?!.*mobile))/i.test(ua);
      const isTouchDevice = 'ontouchstart' in window || navigator.maxTouchPoints > 0;
      const isSmallScreen = window.innerWidth <= 768;
      const isMediumScreen = window.innerWidth > 768 && window.innerWidth <= 1024;
      if (isMobile || (isTouchDevice && isSmallScreen)) {
        return 'mobile';
      } else if (isTablet || (isTouchDevice && isMediumScreen)) {
        return 'tablet';
      } else {
        return 'pc';
      }
    }

    initTimers() {
      const extResult = this.extend('initTimers');
      if (extResult !== null) return extResult;
    }

    /**
     * CES 2.3.2, for the statistics only: whatever the visitor does with the popup is counted by itself, no class and no
     * setting needed. "Until the visitor acts" and "Close after action" still follow ppsgenPopupActionTrigger. Listeners
     * are in the capture phase: before a link leaves the page and before a script of the element stops the event.
     */
    bindStats() {
      const root = this.$el[0];
      const on = (names, fn) => names.forEach((name) => root.addEventListener(name, fn, true));
      on(['click', 'auxclick'], (e) => this.onClickStats(e));
      // text copied by hand (a promo code): not what the visitor typed into a field
      root.addEventListener('copy', (e) => {
        if (e.target && e.target.closest && e.target.closest('input, textarea')) return;
        const sel = window.getSelection();
        if (!sel || !sel.rangeCount || String(sel).trim() === '') return;
        const range = sel.getRangeAt(0);
        const within = range.commonAncestorContainer;
        const own = (within.nodeType === 1 ? within : within.parentElement).closest(PERSONAL);
        this.countCopy(own ? '' : this.plainText(range.cloneContents()));
      });
      // the first touch of a form field in this showing: for the popup and for the form
      on(['click', 'input', 'change', 'submit'], (e) => {
        const form = window.ppsgenStats ? window.ppsgenStats.fieldOf(e) : null;
        if (form && root.contains(form)) this.countStart(form);
      });
      // a video: its own player, or a player in a frame (a click inside a frame is only seen as the page losing focus)
      root.addEventListener(
        'play',
        (e) => {
          const v = e.target;
          if (v && v.tagName === 'VIDEO' && !v.autoplay) this.countOnce(v, 'video', this.clickLabel(v));
        },
        true
      );
      let over = null;
      root.addEventListener('mouseover', (e) => {
        over = e.target && e.target.tagName === 'IFRAME' ? e.target : null;
      });
      window.addEventListener('blur', () => {
        setTimeout(() => {
          const f = document.activeElement;
          const touch = window.matchMedia && window.matchMedia('(hover: none)').matches;
          if (!this.isVisible || !f || f.tagName !== 'IFRAME' || !root.contains(f) || (f !== over && !touch)) return;
          let host = '';
          try {
            host = new URL(f.src).hostname.replace(/^www\./, '');
          } catch (err) {}
          this.countOnce(f, /youtu|vimeo|wistia|dailymotion|loom|vidyard|video|player/i.test(f.src) ? 'video' : 'action', f.title || host);
        }, 0);
      });
    }

    onClickStats(e) {
      const root = this.$el[0];
      const el = this.interactive(e.target);
      if (e.type === 'auxclick') {
        // the middle button opens a link in a new tab
        if (e.button !== 1 || !el || el.tagName !== 'A') return;
      }
      const t = e.target && e.target.closest ? e.target : root;
      if (t.closest('.ppsgenPopupClose') || (el && this.closesPopup(el))) return;
      const inForm = t.closest('.ppsgenFormWrapper') && !t.closest('.ppsgenFormSubmitWrapper');
      const counts = el && !inForm && !el.closest('.ppsgenPopupActionTrigger');
      // a link to another page: at once, the page is about to go
      if (counts && el.tagName === 'A' && /^(?!#|javascript:)./i.test(el.getAttribute('href') || '')) {
        this.countOnce(el, 'action', this.clickLabel(el), this.kindOf(el));
        return;
      }
      // did the click copy something (a Copy button, a click on a code)? Seen while the click's own scripts run
      const copied = this.watchCopy();
      setTimeout(() => {
        const text = copied();
        if (text !== null) {
          // only what is written in the popup itself: never a personal code or link
          const shown = this.plainText(root).indexOf(text) !== -1;
          this.countCopy(shown ? text : '');
        } else if (counts) {
          this.countOnce(el, 'action', this.clickLabel(el), this.kindOf(el));
        }
      }, 0);
    }

    /** Starts watching for a copy made by a script; the returned function ends it: the copied text, or null */
    watchCopy() {
      let text = null;
      const note = (s) => {
        text = String(s || '').replace(/\s+/g, ' ').trim();
      };
      const onCopy = (e) => {
        const f = e.target;
        note(f && typeof f.value === 'string' ? f.value.substring(f.selectionStart || 0, f.selectionEnd || f.value.length) : String(window.getSelection()));
      };
      document.addEventListener('copy', onCopy, true);
      const clip = navigator.clipboard;
      let own = false;
      try {
        if (clip && typeof clip.writeText === 'function' && !Object.prototype.hasOwnProperty.call(clip, 'writeText')) {
          const real = clip.writeText;
          clip.writeText = function (s) {
            note(s);
            return real.apply(clip, arguments);
          };
          own = true;
        }
      } catch (err) {}
      return () => {
        document.removeEventListener('copy', onCopy, true);
        if (own) delete clip.writeText;
        return text;
      };
    }

    /**
     * What a click landed on: a link, a button, anything else that answers a click (its cursor is a hand: cards, doors,
     * answers, a wheel), a canvas (scratch card); null = an empty place. A CES button is <a><button>: the link.
     */
    interactive(target) {
      const root = this.$el[0];
      const start = target && target.nodeType === 1 ? target : target && target.parentElement;
      if (!start || !start.closest || !root.contains(start)) return null;
      let el = start.closest('a, area, button, summary, label, select, canvas, input, [role="button"], [role="tab"], [role="option"]');
      if (el && root.contains(el)) {
        if (el.tagName === 'INPUT' && el.labels && el.labels[0]) el = el.labels[0];
        return el.closest('a') || el;
      }
      const hand = (n) => window.getComputedStyle(n).cursor === 'pointer';
      if (start === root || !hand(start)) return null;
      el = start;
      while (el.parentElement && el.parentElement !== root && hand(el.parentElement)) el = el.parentElement;
      // the hand comes from the popup itself (its whole surface), not from an element
      return el.parentElement === root && hand(root) ? null : el;
    }

    /** "Close the popup" is not an action: the CES button, or a link that calls CES.close() */
    closesPopup(el) {
      const close = 'button[data-type="close_popup"]';
      return el.matches(close) || !!el.querySelector(close) || /CES\.close\s*\(/.test((el.getAttribute('onclick') || '') + (el.getAttribute('href') || ''));
    }

    /** What kind of an action a click is (the goal of a popup may be one of them) */
    kindOf(el) {
      const a = el.closest('a[href]') || el.querySelector('a[href]');
      const href = a ? a.getAttribute('href') : '';
      if (/^(tel|sms|callto):/i.test(href)) return 'phone';
      if (/^mailto:/i.test(href)) return 'email';
      if (el.closest('[data-quiz], [data-type="quiz_result"]') || el.querySelector('[data-quiz], [data-type="quiz_result"]')) return 'quiz';
      if (el.tagName === 'CANVAS' || el.closest('[class*="wheel"], [class*="scratch"], [class*="spin"]')) return 'game';
      let host = '';
      try {
        host = new URL(href, window.location.href).hostname;
      } catch (e) {}
      return /(^|\.)(facebook|fb|instagram|twitter|x|linkedin|tiktok|youtube|youtu|pinterest|telegram|t|whatsapp|wa|vk|discord|reddit|threads|snapchat|messenger|m)\.(com|net|org|me|be|gg)$/i.test(host) ? 'social' : 'click';
    }

    /** The text of a part of the popup without what is personal: the visitor's smart tags, their own coupon code */
    plainText(node) {
      const copy = node.cloneNode(true);
      if (copy.querySelectorAll) copy.querySelectorAll(PERSONAL + ', script, style').forEach((n) => n.remove());
      return String(copy.textContent || '').replace(/\s+/g, ' ').trim();
    }

    short(text) {
      const chars = Array.from(text);
      return chars.length > 60 ? chars.slice(0, 59).join('') + '…' : text;
    }

    /** What was clicked, for the entry: the text of the link or button, else its label, else where it leads */
    clickLabel(el) {
      const img = el.querySelector('img[alt]');
      const button = el.tagName === 'INPUT' && /^(button|submit)$/.test(el.type) ? el.value : '';
      const texts = [this.plainText(el), button, el.getAttribute('aria-label'), el.getAttribute('title'), img && img.getAttribute('alt'), (el.getAttribute('href') || '').split(/[?#]/)[0]];
      return this.short(texts.map((s) => String(s || '').replace(/\s+/g, ' ').trim()).find((s) => s !== '') || '');
    }

    /** What was already counted while the popup is shown this time */
    showing() {
      if (!this.counted || this.counted.at !== this.openedAt) {
        this.counted = { at: this.openedAt, seen: new Set(), kinds: new Set(), acted: false, started: false };
      }
      return this.counted;
    }

    /** One entry per element and showing */
    countOnce(key, type, meta, kind) {
      const now = this.showing();
      if (now.seen.has(key)) return;
      now.seen.add(key);
      this.sendStats(type, { action_meta: meta || '' }, kind);
    }

    countCopy(text) {
      this.countOnce('copy:' + text, 'copy', this.short(text));
    }

    /** "Started filling in" (not an action): once per showing for the popup, and for the form */
    countStart(form) {
      const now = this.showing();
      const own = window[form.getAttribute('data-form-var')] || {};
      if (!own.form_id || now.seen.has('start:' + own.form_id)) return;
      now.seen.add('start:' + own.form_id);
      if (now.started) {
        // another form of the same showing
        window.ppsgenStats.send({ mod: 'form', action: 'frontendFormStart', form_id: own.form_id, nonce_code: own.nonce_code });
        return;
      }
      now.started = true;
      this.sendStats('start', { action_meta: own.form_id });
    }

    /**
     * One event of the statistics: view, close, start (a form), action, copy, video, submit. Delivered also when the
     * click leaves the page. Not through PpsgenPopupExtend.logEvent: CES PRO replaces it with an ordinary request
     * without what is sent since 2.3.2. A showing with several actions is one conversion: the next ones have "again".
     */
    sendStats(type, extraData, kind) {
      const stats = window.ppsgenStats;
      if (!stats) return;
      const now = this.showing();
      const before = this.before || {};
      let seen = null;
      try {
        seen = localStorage.getItem(this.uniqueKey);
      } catch (e) {}
      const data = this.statsData(type, Object.assign({ time_on_screen: this.openedAt ? Date.now() - this.openedAt : 0, is_unique: seen ? 1 : 0 }, extraData));
      data.mod = 'popup';
      if (type === 'view') {
        data.ppsgen_ago = stats.ago(before.seen);
        stats.mark(this.id, 'v');
        // the forms the visitor sees with the popup (an A/B variant has its own number)
        data.ppsgen_forms = {};
        this.$el[0].querySelectorAll('form.ppsgenForm').forEach((form) => {
          const id = (window[form.getAttribute('data-form-var')] || {}).form_id;
          if (!id || id in data.ppsgen_forms) return;
          data.ppsgen_forms[id] = stats.ago(stats.last('f' + id, 'v'));
          stats.mark('f' + id, 'v');
        });
      } else if (type !== 'start' && type !== 'close') {
        data.ppsgen_kind = kind || type;
        if (!now.kinds.has(data.ppsgen_kind)) data.ppsgen_kind_first = 1;
        now.kinds.add(data.ppsgen_kind);
        // the goal it reaches (modules/popup/goal.php), once per showing, with the time since the last one
        const goal = /^(click|phone|email|social)$/.test(data.ppsgen_kind) ? 'click' : /^(copy|submit)$/.test(data.ppsgen_kind) ? data.ppsgen_kind : '';
        if (goal && !now.seen.has('goal:' + goal)) {
          now.seen.add('goal:' + goal);
          data.ppsgen_goal = 1;
          data.ppsgen_goal_ago = stats.ago(stats.last(this.id, 'g:' + goal));
          stats.mark(this.id, 'g:' + goal);
        }
        if (now.acted) {
          data.again = 1;
        } else {
          data.ppsgen_ago = stats.ago(before.acted);
          stats.mark(this.id, 'a');
        }
        now.acted = true;
        if (type === 'action' || type === 'copy') this.keepClick();
      }
      if (!this.ownLog(type, Object.assign({ is_unique: data.is_unique, time_on_screen: data.time_on_screen }, extraData))) stats.send(data);
    }

    /**
     * A PpsgenPopupExtend.logEvent of the site's own code works as before 2.3.2: it is called, and its answer (anything but
     * null) takes the place of this request. CES PRO's one is known by the request it makes: the same as this, without
     * what is sent since 2.3.2.
     */
    ownLog(type, extraData) {
      const own = window.PpsgenPopupExtend.logEvent;
      if (typeof own !== 'function' || /frontendPopupStatsSubmit/.test(Function.prototype.toString.call(own))) return false;
      return this.extend('logEvent', [type, extraData]) !== null;
    }

    logEvent(actionType, extraData = {}) {
      this.sendStats(actionType, extraData);
    }

    /**
     * "Count sales" (off by default): an order within 7 days after a click here belongs to this popup. The cookie has the
     * popup's number and the time, nothing else; a consent plugin (WP Consent API) is asked first.
     */
    keepClick() {
      const cfg = window.ppsgenFrontendAjax || {};
      // wp_localize_script prints 0 as "0"
      if (String(cfg.countSales) !== '1' || (typeof window.wp_has_consent === 'function' && !window.wp_has_consent('statistics'))) return;
      const secure = window.location.protocol === 'https:' ? '; Secure' : '';
      document.cookie = 'ppsgen_popup_click=' + this.id + '.' + Math.floor(Date.now() / 1000) + '; path=' + (cfg.cookiePath || '/') + '; max-age=' + 7 * 86400 + '; SameSite=Lax' + secure;
    }

    statsData(actionType, extraData = {}) {
      const urlParams = new URLSearchParams(window.location.search);
      const utm = {
        utm_source: urlParams.get('utm_source') || '',
        utm_medium: urlParams.get('utm_medium') || '',
        utm_campaign: urlParams.get('utm_campaign') || '',
        utm_term: urlParams.get('utm_term') || '',
        utm_content: urlParams.get('utm_content') || '',
      };
      return {
        plugin: ppsgenFrontendAjax.prefix,
        mod: window.PpsgenPopupController,
        action: 'frontendPopupStatsSubmit',
        popup_id: this.id,
        nonce_code: this.globalPopupSettings.nonce_code,
        action_type: actionType,
        action_meta: extraData.action_meta || '',
        time_on_screen: extraData.time_on_screen || 0,
        is_bounce: extraData.is_bounce || 0,
        is_unique: extraData.is_unique || 0,
        user_agent: this.getDeviceType(),
        extra: {
          utm,
          url: window.location.href,
          referer: document.referrer,
        },
      };
    }
  }

  class PpsgenPopupManager {
    static instances = [];

    static init() {
      jQuery('.ppsgenPopup').each(function () {
        const popup = new PpsgenPopup(this);
        if (jQuery(this).data('popup-id') == '999') {
          popup.initFacebookPage();
        }
        PpsgenPopupManager.instances.push(popup);
      });
    }

    static getCount() {
      return this.instances.length;
    }

    static getById(id) {
      return this.instances.find((p) => p.id === id) || null;
    }

    static showAll() {
      this.instances.forEach((p) => p.open());
    }

    static hideAllExcept(exceptId) {
      this.instances.forEach((p) => {
        if (p.id !== exceptId) p.hide();
      });
    }
  }

  jQuery(document).ready(() => PpsgenPopupManager.init());
})(jQuery);

// A popup scrolls only when its content is really taller than the box. Hover effects that grow or shift a
// button (scale, translate) pushed the content a few pixels past the edge and flashed a scrollbar; the
// content height here comes from layout boxes (offsetTop / offsetHeight), which transforms don't change.
(function () {
  function fits(box) {
    var style = window.getComputedStyle(box);
    var top = box.offsetTop + box.clientTop;
    var bottom = 0;
    for (var i = 0; i < box.children.length; i++) {
      var child = box.children[i];
      var cs = window.getComputedStyle(child);
      if (cs.display === 'none' || cs.position === 'absolute' || cs.position === 'fixed') {
        continue;
      }
      var base = child.offsetParent === box ? 0 : top;
      bottom = Math.max(bottom, child.offsetTop - base + child.offsetHeight + (parseFloat(cs.marginBottom) || 0));
    }
    if (bottom + box.scrollTop + (parseFloat(style.paddingBottom) || 0) > box.clientHeight + 2) {
      return false;
    }
    // Content can also spill out of a child that has a fixed or 100% height (full-screen layouts); that shows
    // only in scrollHeight. Hover effects are not active while this runs (it reacts to size and DOM changes),
    // and the small allowance covers looping decorative motion.
    return box.scrollHeight <= box.clientHeight + 12;
  }
  var queued = false;
  function updateAll() {
    queued = false;
    document.querySelectorAll('.ppsgenPopupScrollable').forEach(function (box) {
      if (box.getClientRects().length) {
        box.classList.toggle('ppsgenPopupFits', fits(box));
      }
    });
  }
  function schedule() {
    if (!queued) {
      queued = true;
      // not requestAnimationFrame: it never runs in a background tab, and a popup can open in one
      window.setTimeout(updateAll, 30);
    }
  }
  function start() {
    updateAll();
    var boxes = document.querySelectorAll('.ppsgenPopupScrollable');
    if (window.ResizeObserver) {
      var sizes = new ResizeObserver(schedule);
      boxes.forEach(function (box) {
        sizes.observe(box);
        for (var i = 0; i < box.children.length; i++) {
          sizes.observe(box.children[i]);
        }
      });
    }
    // steps switching, a thank-you message, a popup opening: re-check
    if (window.MutationObserver) {
      var changes = new MutationObserver(schedule);
      document.querySelectorAll('.ppsgenPopup').forEach(function (popup) {
        changes.observe(popup, { attributes: true, attributeFilter: ['class', 'style'], childList: true, subtree: true });
      });
    }
    window.addEventListener('resize', schedule);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();

// Small screens "Scale the whole popup down" (design.small_screens = scale, CES 2.3.0): below the desktop layout
// (1024 px) or when the popup does not fit the window, it keeps its desktop columns and width and is scaled down as a
// whole (CSS scale, so animations and positioning keep working), never below half the size (then it stacks as usual)
(function () {
  // MIN 0.5: the usual 600-700 px popups still scale on 360-390 px phones; smaller than that they stack
  var DESKTOP = 1024, REF = 1280, MARGIN = 10, MIN = 0.5;
  // The desktop width: [px, relative] — a width of 90% of the window or more (bars, banners) is never scaled
  function px(value) {
    var m = /^\s*(-?[0-9.]+)\s*(px|%|vw|em|rem)?\s*$/.exec(String(value || ''));
    if (!m) return null;
    var n = parseFloat(m[1]);
    if (isNaN(n)) return null;
    if (m[2] === '%' || m[2] === 'vw') return { px: (n * REF) / 100, full: n >= 90 };
    if (m[2] === 'em' || m[2] === 'rem') return { px: n * 16, full: false };
    return { px: n, full: false };
  }
  function fields(p, desktop) {
    p.querySelectorAll('.ppsgen-popup-field').forEach(function (f) {
      if (!desktop) {
        if (f.dataset.ppsgenCls !== undefined) {
          f.className = f.dataset.ppsgenCls;
          delete f.dataset.ppsgenCls;
        }
        return;
      }
      if (f.dataset.ppsgenCls === undefined) f.dataset.ppsgenCls = f.className;
      var pc = /(?:^|\s)ppsgen-popup-field-pc-(\d+)(?:\s|$)/.exec(f.className);
      var span = pc ? pc[1] : '12';
      var hidden = /(?:^|\s)ppsgen-popup-field-pc-hide(?:\s|$)/.test(f.className);
      var cls = f.className.replace(/(?:^|\s)ppsgen-popup-field-(?:mob|tab)-(?:\d+|hide)(?=\s|$)/g, ' ');
      cls += ' ppsgen-popup-field-mob-' + span + ' ppsgen-popup-field-tab-' + span;
      if (hidden) cls += ' ppsgen-popup-field-mob-hide ppsgen-popup-field-tab-hide';
      f.className = cls.replace(/\s+/g, ' ').trim();
    });
  }
  function reset(p) {
    if (!p._ppsgenScaled) return;
    fields(p, false);
    ['width', 'max-width', 'box-sizing', 'scale', 'transform-origin'].forEach(function (k) {
      p.style.removeProperty(k);
    });
    p.classList.remove('ppsgenPopupScaled');
    p._ppsgenScaled = false;
  }
  function update(p) {
    if (!p.getClientRects().length) {
      p._ppsgenKey = '';
      return;
    }
    var vw = document.documentElement.clientWidth || window.innerWidth;
    var vh = window.innerHeight;
    // Once per window size while the popup is open: no work (and no jumps) on repeated events
    var key = vw + 'x' + vh;
    if (p._ppsgenKey === key) return;
    p._ppsgenKey = key;
    reset(p);
    var w = px(p.dataset.ppsgenW);
    var mw = px(p.dataset.ppsgenMw);
    if ((w && w.full && (!mw || mw.full)) || (vw >= DESKTOP && p.offsetWidth <= vw - 2 * MARGIN && p.offsetHeight <= vh - 2 * MARGIN)) return;
    p._ppsgenScaled = true;
    p.classList.add('ppsgenPopupScaled');
    fields(p, true);
    p.style.setProperty('box-sizing', 'content-box', 'important');
    p.style.setProperty('max-width', 'none', 'important');
    var width = w ? w.px : null;
    if (width === null) {
      var cs = getComputedStyle(p);
      p.style.setProperty('width', 'max-content', 'important');
      width = p.getBoundingClientRect().width - (parseFloat(cs.paddingLeft) || 0) - (parseFloat(cs.paddingRight) || 0);
      width = Math.min(width, mw ? mw.px : REF * 0.9);
    } else if (mw) {
      width = Math.min(width, mw.px);
    }
    width = Math.round(width);
    p.style.setProperty('width', width + 'px', 'important');
    // Something else holds the width (a theme or page rule): leave the popup as it is
    if (Math.abs(p.clientWidth - width - (parseFloat(getComputedStyle(p).paddingLeft) || 0) - (parseFloat(getComputedStyle(p).paddingRight) || 0)) > 2) {
      reset(p);
      return;
    }
    var s = Math.min(1, (vw - 2 * MARGIN) / p.offsetWidth, (vh - 2 * MARGIN) / p.offsetHeight);
    if (s < MIN) {
      reset(p);
      return;
    }
    if (s < 1) {
      var c = p.className;
      var ox = /ppsgenPopup(?:Top|Center|Bottom)Right/.test(c) ? '100%' : '0';
      var oy = /ppsgenPopupBottom/.test(c) ? '100%' : '0';
      p.style.setProperty('transform-origin', ox + ' ' + oy, 'important');
      p.style.setProperty('scale', String(Math.round(s * 1000) / 1000), 'important');
    }
  }
  function start() {
    var popups = document.querySelectorAll('.ppsgenPopup.ppsgenPopupScaleMode');
    if (!popups.length) return;
    var queued = false;
    function all() {
      queued = false;
      popups.forEach(update);
    }
    function schedule() {
      if (!queued) {
        queued = true;
        window.requestAnimationFrame(all);
      }
    }
    popups.forEach(function (p) {
      // shown / hidden (free or PRO show()): before the first paint
      if (window.MutationObserver) {
        new MutationObserver(function () {
          update(p);
        }).observe(p.closest('.ppsgenPopupWrapper') || p, { attributes: true, attributeFilter: ['style', 'class'] });
      }
    });
    window.addEventListener('resize', schedule);
    window.addEventListener('orientationchange', schedule);
    schedule();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();

// "Place the popup next to a page element / the last clicked element" (design.popup_anchor, CES 2.3.0; Classic
// "Show relative to element"): the popup position (9 places) is the side of the element it is placed on, as in Classic:
// top-left = above and to the left, center = over the element, bottom-center = right under it. It scrolls with the
// element, stays inside the window across; no element on the page = the usual place on the screen
(function () {
  var lastClick = null;
  document.addEventListener(
    'click',
    function (e) {
      if (e.target && e.target.nodeType === 1 && !e.target.closest('.ppsgenPopupWrapper')) lastClick = e.target;
    },
    true,
  );
  var PROPS = ['top', 'left', 'right', 'bottom', 'transform', 'margin'];
  function target(p) {
    if (p.dataset.ppsgenAnchor === 'click') return lastClick && document.contains(lastClick) ? lastClick : null;
    var sel = String(p.dataset.ppsgenAnchorSel || '').trim();
    if (!sel) return null;
    try {
      var list = document.querySelectorAll(sel);
      for (var i = 0; i < list.length; i++) {
        if (!list[i].closest('.ppsgenPopupWrapper') && list[i].getClientRects().length) return list[i];
      }
    } catch (err) {
      // not a valid CSS selector: the usual place
    }
    return null;
  }
  function clear(p) {
    if (!p._ppsgenAnchored) return;
    PROPS.forEach(function (k) {
      p.style.removeProperty(k);
    });
    p._ppsgenAnchored = false;
  }
  function place(p) {
    if (!p.getClientRects().length) return;
    var el = target(p);
    if (!el) {
      clear(p);
      return;
    }
    p._ppsgenAnchored = true;
    p.style.setProperty('transform', 'none', 'important');
    p.style.setProperty('margin', '0', 'important');
    p.style.setProperty('right', 'auto', 'important');
    p.style.setProperty('bottom', 'auto', 'important');
    var r = el.getBoundingClientRect();
    // The size seen on the screen: own size x "Scale the whole popup down" (not the rect: the show animation of the
    // wrapper may be zooming it right now)
    var s = parseFloat(getComputedStyle(p).scale) || 1;
    var b = { width: p.offsetWidth * s, height: p.offsetHeight * s };
    var c = p.className;
    var row = /ppsgenPopupTop/.test(c) ? 'top' : /ppsgenPopupBottom/.test(c) ? 'bottom' : 'center';
    var col = /ppsgenPopup(?:Top|Center|Bottom)Left/.test(c) ? 'left' : /ppsgenPopup(?:Top|Center|Bottom)Right/.test(c) ? 'right' : 'center';
    var top = row === 'top' ? r.top - b.height : row === 'bottom' ? r.bottom : r.top + (r.height - b.height) / 2;
    var left = col === 'left' ? r.left - b.width : col === 'right' ? r.right : r.left + (r.width - b.width) / 2;
    var vw = document.documentElement.clientWidth || window.innerWidth;
    left = Math.max(0, Math.min(left, vw - b.width));
    top = Math.max(top, -(window.pageYOffset || 0)); // never above the top of the page (Classic)
    // A scaled popup is drawn from its transform-origin: move the box so the drawn popup lands on the spot
    if (Math.abs(1 - s) > 0.001) {
      var o = getComputedStyle(p).transformOrigin.split(' ');
      left -= (parseFloat(o[0]) || 0) * (1 - s);
      top -= (parseFloat(o[1]) || 0) * (1 - s);
    }
    p.style.setProperty('left', Math.round(left) + 'px', 'important');
    p.style.setProperty('top', Math.round(top) + 'px', 'important');
  }
  function start() {
    var popups = document.querySelectorAll('.ppsgenPopup[data-ppsgen-anchor]');
    if (!popups.length) return;
    var queued = false;
    function all() {
      queued = false;
      popups.forEach(place);
    }
    function schedule() {
      if (!queued) {
        queued = true;
        window.requestAnimationFrame(all);
      }
    }
    popups.forEach(function (p) {
      // shown (free or PRO show()): placed before the first paint, after "Scale the whole popup down"
      if (window.MutationObserver) {
        new MutationObserver(function () {
          place(p);
        }).observe(p.closest('.ppsgenPopupWrapper') || p, { attributes: true, attributeFilter: ['style', 'class'] });
      }
    });
    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    window.addEventListener('orientationchange', schedule);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();

// True when a link, title or address points at exactly this popup: #supsystic-ces-popup-1 must not open popup 12
function cesLinksToPopup(value, id) {
  return new RegExp('#supsystic-ces-popup-' + id + '(?![0-9])', 'i').test(String(value || ''));
}

// onclick="supsysticCesShowPopup(12, this)" on any element opens popup 12 (popups set to open on click)
function supsysticCesShowPopup(id, el) {
  jQuery(document).trigger('supsysticCesShowPopup_' + id);
}
window.supsysticCesShowPopup = supsysticCesShowPopup;

// ---- CES 2.3.0 display conditions: small helpers shared by the popups on the page ----

function cesOn(v) {
  return v === '1' || v === 1 || v === true || v === 'on';
}

function cesHost(url) {
  try {
    return new URL(url, location.href).hostname.toLowerCase().replace(/^www\./, '');
  } catch (e) {
    return '';
  }
}

// A CSS selector typed in the editor, or '' when it is not one ("#offer", ".pricing", "footer")
function cesSelector(value) {
  const sel = String(value || '').trim();
  if (!sel) return '';
  try {
    document.querySelector(sel);
    return sel;
  } catch (e) {
    return '';
  }
}

function cesFind(value) {
  const sel = cesSelector(value);
  return sel ? jQuery(sel) : jQuery();
}

// Browser and OS from the user agent (for the Visitor › Browser / OS conditions)
function cesEnv() {
  if (cesEnv.v) return cesEnv.v;
  const ua = navigator.userAgent || '';
  let browser = 'other';
  if (/SamsungBrowser/i.test(ua)) browser = 'samsung';
  else if (/Edg(e|A|iOS)?\//.test(ua)) browser = 'edge';
  else if (/OPR\/|Opera|OPT\//.test(ua)) browser = 'opera';
  else if (/Firefox|FxiOS/.test(ua)) browser = 'firefox';
  else if (/Chrome|CriOS|Chromium/.test(ua)) browser = 'chrome';
  else if (/Safari/.test(ua)) browser = 'safari';
  let os = 'other';
  if (/iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1)) os = 'ios';
  else if (/Android/.test(ua)) os = 'android';
  else if (/CrOS/.test(ua)) os = 'chromeos';
  else if (/Windows/.test(ua)) os = 'windows';
  else if (/Macintosh|Mac OS X/.test(ua)) os = 'macos';
  else if (/Linux/.test(ua)) os = 'linux';
  cesEnv.v = { browser: browser, os: os };
  return cesEnv.v;
}

/**
 * The visit, in this browser: its number (1 = a new visitor), the site that brought it (an outside referrer's domain
 * and path, '' when direct) and the query parameters seen during it (utm_* and the ones a popup asks for). A visit ends after 30 minutes
 * without a page view. Only keys and values of the address bar are kept, nothing else.
 */
// var + window: the script may be printed twice on one page (the editor preview), a second "const" would throw
var CesVisit = (window.CesVisit = window.CesVisit || {
  KEY: 'ppsgen_visit',
  data: null,
  get() {
    if (this.data) return this.data;
    const now = Date.now();
    let v = null;
    try {
      v = JSON.parse(sessionStorage.getItem(this.KEY) || 'null');
    } catch (e) {
      v = null;
    }
    let lastSeen = 0;
    try {
      lastSeen = parseInt(localStorage.getItem(this.KEY + '_last'), 10) || 0;
    } catch (e) {}
    if (!v || typeof v !== 'object' || now - lastSeen > 30 * 60000) {
      let n = 1;
      try {
        n = (parseInt(localStorage.getItem(this.KEY + 's'), 10) || 0) + 1;
        localStorage.setItem(this.KEY + 's', String(n));
      } catch (e) {}
      const page = document.referrer ? cesHost(document.referrer) : '';
      // the site and page that brought the visit, without its query (search words stay out)
      let ref = '';
      if (page && page !== cesHost(location.href)) {
        try {
          const u = new URL(document.referrer);
          ref = (u.hostname + u.pathname).slice(0, 300);
        } catch (e) {
          ref = page;
        }
      }
      v = { n: n, ref: ref, q: {}, shown: [] };
    }
    v.q = v.q && typeof v.q === 'object' ? v.q : {};
    v.shown = Array.isArray(v.shown) ? v.shown : [];
    this.data = v;
    this.remember([]);
    try {
      localStorage.setItem(this.KEY + '_last', String(now));
    } catch (e) {}
    return v;
  },
  save() {
    try {
      sessionStorage.setItem(this.KEY, JSON.stringify(this.data));
    } catch (e) {}
  },
  // utm_* always, other keys when a popup's condition names them
  remember(keys) {
    const v = this.data || this.get();
    const want = (keys || []).map((k) => String(k).toLowerCase());
    let params;
    try {
      params = new URLSearchParams(location.search);
    } catch (e) {
      return;
    }
    params.forEach((value, key) => {
      const k = String(key).toLowerCase();
      if (k.length > 40 || !(k.indexOf('utm_') === 0 || want.indexOf(k) !== -1)) return;
      v.q[k] = String(value).slice(0, 200);
    });
    this.save();
  },
  // the cap of "Popups per visit": true = this popup must not show now
  queue: [],
  timer: null,
  capped(popup) {
    const max = parseInt((window.ppsgenPopupVisit || {}).max, 10) || 0;
    if (max <= 0) return false;
    const v = this.get();
    if (v.shown.indexOf(String(popup.id)) !== -1) return false;
    if (this.queue.indexOf(popup) === -1) this.queue.push(popup);
    clearTimeout(this.timer);
    this.timer = setTimeout(() => this.flush(max), 250);
    return true;
  },
  flush(max) {
    const v = this.get();
    const list = this.queue.splice(0);
    list.sort((a, b) => (parseInt(b.settings.priority, 10) || 0) - (parseInt(a.settings.priority, 10) || 0));
    list.forEach((popup) => {
      if (v.shown.length >= max) return;
      v.shown.push(String(popup.id));
      this.save();
      popup.show(true);
    });
  },
});

/**
 * Exit intent on phones (On exit › "Also on phones"): a fast scroll up after reading a while, the Back button, or
 * coming back to the tab after leaving it. One listener for all the popups of the page: the first one waiting shows.
 */
var CesMobileExit = (window.CesMobileExit = window.CesMobileExit || {
  list: [],
  bound: false,
  listen(popup, fire) {
    const touch = (window.matchMedia && window.matchMedia('(pointer: coarse)').matches) || 'ontouchstart' in window;
    if (!touch) return;
    this.list.push({ popup: popup, fire: fire });
    if (this.bound) return;
    this.bound = true;
    const start = Date.now();
    const armed = () => Date.now() - start > 4000;
    const fireNext = () => {
      const next = this.list.find((x) => !x.popup.exitShown);
      if (!next) return false;
      next.fire();
      return true;
    };
    // a fast scroll up, once the visitor has scrolled down a screen
    let lastY = window.scrollY;
    let lastT = Date.now();
    let deepest = lastY;
    window.addEventListener('scroll', () => {
      const y = window.scrollY;
      const t = Date.now();
      deepest = Math.max(deepest, y);
      const speed = (lastY - y) / Math.max(1, t - lastT);
      if (armed() && deepest > window.innerHeight && lastY - y > 60 && speed > 1.2) fireNext();
      lastY = y;
      lastT = t;
    }, { passive: true });
    // Back: one extra history entry, added after the visitor touches the page; Back shows the popup, the next Back leaves
    let pushed = false;
    const push = () => {
      if (pushed) return;
      pushed = true;
      try {
        history.pushState({ ppsgenExit: 1 }, '', location.href);
      } catch (e) {}
    };
    window.addEventListener('touchstart', push, { once: true, passive: true });
    window.addEventListener('popstate', () => {
      if (!pushed) return;
      pushed = false;
      if (!fireNext()) history.back();
    });
    // the visitor switched to another tab or app and came back
    let left = false;
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'hidden') {
        left = armed();
      } else if (left) {
        left = false;
        fireNext();
      }
    });
  },
});

// CES.open(12) opens popup 12 from your own code (any trigger), CES.close(12) closes it
window.CES = window.CES || {};
window.CES.open = function (id) {
  document.dispatchEvent(new CustomEvent('ces:open', { detail: { id: id } }));
  jQuery(document).trigger('supsysticCesShowPopup_' + id);
  jQuery(document).trigger('ppsgenCesOpen', [String(id)]);
};
window.CES.close = function (id) {
  jQuery(document).trigger('ppsgenCesClose', [String(id)]);
};

// CES 2.3.0 come-back tab title: a popup that has shown with its own text (data-ppsgen-tabtitle) sets the text; the
// handler (also printed on every page when Settings › Popups › Come-back tab title is on) alternates the title
window.ppsgenTabTitleInstall =
  window.ppsgenTabTitleInstall ||
  function () {
    if (window.__cesTabTitle) return;
    window.__cesTabTitle = 1;
    let timer = null;
    let original = '';
    document.addEventListener('visibilitychange', function () {
      const say = window.ppsgenTabTitlePopup || window.ppsgenTabTitle || '';
      if (document.hidden && say && !timer) {
        original = document.title;
        let flip = false;
        document.title = say;
        timer = setInterval(function () {
          flip = !flip;
          document.title = flip ? original : say;
        }, 1500);
      } else if (!document.hidden && timer) {
        clearInterval(timer);
        timer = null;
        document.title = original;
      }
    });
  };
window.ppsgenTabTitleInstall();
jQuery(document).on('ppsgenPopupShowAction', function () {
  setTimeout(function () {
    const shown = [...document.querySelectorAll('[data-ppsgen-tabtitle]')].find((x) => x.offsetParent);
    if (shown) window.ppsgenTabTitlePopup = shown.getAttribute('data-ppsgen-tabtitle') || '';
  }, 500);
});

// CES 2.3.0 "Push the site header down" (design.popup_push_page, a popup at the top of the screen, B214): while such
// a popup is on the screen the page moves down by its height (a margin on <html>, as the WordPress admin bar does),
// fixed and sticky headers along the top move with it (found on the page, plus the popup's "Header CSS selector"),
// and the popup sits under the admin bar. Heights are followed live (text wrapping on phones, window size, fonts
// arriving late); when the popup closes everything slides back. A popup that does not show (frequency, cookies,
// conditions) moves nothing; without the option nothing here runs.
window.CesPushPage =
  window.CesPushPage ||
  (function () {
    const DUR = 350;
    let dur = DUR; // this move: as long as the popup's own show / hide animation, so the page and the popup go together
    const shown = []; // popups on the screen now, in the order they came
    const selectors = [];
    let pushed = 0;
    let root = null; // what <html> had: inline margin-top, transition, the margin from the theme / admin bar
    let moved = []; // the headers moved: [{ el, value, priority, transition, base }]
    let cleanup = 0;
    let listening = false;

    function adminBottom() {
      const a = document.getElementById('wpadminbar');
      if (!a || getComputedStyle(a).display === 'none') return 0;
      return Math.max(0, Math.round(a.getBoundingClientRect().bottom));
    }

    function heightOf(el) {
      const cs = getComputedStyle(el);
      return Math.ceil(el.offsetHeight + (parseFloat(cs.marginTop) || 0) + (parseFloat(cs.marginBottom) || 0));
    }

    // the transitions the element has of its own (kept), before a top / margin-top one is added
    function ownTransition(el) {
      const cs = getComputedStyle(el);
      const durations = String(cs.transitionDuration || '0s').split(',');
      const has = durations.some((d) => parseFloat(d) > 0) && String(cs.transitionProperty || '').indexOf('none') < 0;
      return has ? cs.transition + ', ' : '';
    }

    function setTransitions() {
      if (!root) return;
      document.documentElement.style.transition = root.own + 'margin-top ' + dur + 'ms ease';
      moved.forEach((m) => {
        m.el.style.transition = m.own + 'top ' + dur + 'ms ease';
      });
    }

    // The boxes that stay at the top of the window while the page scrolls (fixed / sticky headers and menus) and a
    // header laid over the page top (absolute, measured from the page itself), the admin bar and popups aside
    function headers() {
      const found = [];
      const add = (e) => {
        if (e && found.indexOf(e) < 0) found.push(e);
      };
      const own = selectors.join(',');
      if (own) {
        try {
          document.querySelectorAll(own).forEach(add);
        } catch (e) {}
      }
      const top = adminBottom();
      const vw = window.innerWidth;
      const vh = window.innerHeight;
      const body = document.body;
      const all = body ? body.getElementsByTagName('*') : [];
      for (let i = 0; i < all.length; i++) {
        const e = all[i];
        const cs = getComputedStyle(e);
        const pos = cs.position;
        if (pos !== 'fixed' && pos !== 'sticky' && pos !== 'absolute') continue;
        if (e.id === 'wpadminbar' || e.closest('#wpadminbar, .ppsgenPopupWrapper, .ppsgenPopupOverlay')) continue;
        const r = e.getBoundingClientRect();
        if (!r.height || r.width < vw * 0.5 || r.height > vh * 0.5) continue;
        if (pos === 'absolute') {
          // a header over the page top: measured from the page, not from a box that already moves with it
          const op = e.offsetParent;
          const fromPage = !op || op === document.documentElement || (op === body && getComputedStyle(body).position === 'static');
          if (!fromPage || Math.abs(r.top + window.scrollY - top) > 2 || !e.matches('header, [role="banner"], .site-header, #masthead, #site-header, .wp-block-template-part')) continue;
        } else if (pos === 'sticky') {
          // sticks to the top of the window
          const st = parseFloat(cs.top);
          if (isNaN(st) || Math.abs(st - top) > 2) continue;
        } else if (Math.abs(r.top - top) > 2) {
          continue;
        }
        add(e);
      }
      // only the outermost box of a header moves; a static box of the selector moves with the page anyway
      return found.filter((e) => !found.some((o) => o !== e && o.contains(e)) && ['fixed', 'sticky', 'absolute'].indexOf(getComputedStyle(e).position) >= 0);
    }

    function placePopups() {
      let y = adminBottom();
      let total = 0;
      shown.forEach((el) => {
        el.style.setProperty('top', y + 'px', 'important');
        const h = heightOf(el);
        y += h;
        total += h;
      });
      return total;
    }

    function start() {
      const html = document.documentElement;
      root = {
        value: html.style.getPropertyValue('margin-top'),
        priority: html.style.getPropertyPriority('margin-top'),
        transition: html.style.transition,
        own: ownTransition(html),
        base: parseFloat(getComputedStyle(html).marginTop) || 0,
      };
      moved = headers().map((el) => ({
        el,
        value: el.style.getPropertyValue('top'),
        priority: el.style.getPropertyPriority('top'),
        transition: el.style.transition,
        own: ownTransition(el),
        base: parseFloat(getComputedStyle(el).top) || 0,
      }));
      if (!listening) {
        listening = true;
        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('resize', onResize);
      }
    }

    function finish() {
      if (pushed || !root) return;
      const html = document.documentElement;
      html.style.removeProperty('margin-top');
      if (root.value) html.style.setProperty('margin-top', root.value, root.priority);
      html.style.transition = root.transition;
      moved.forEach((m) => {
        m.el.style.removeProperty('top');
        if (m.value) m.el.style.setProperty('top', m.value, m.priority);
        m.el.style.transition = m.transition;
      });
      root = null;
      moved = [];
      if (listening) {
        listening = false;
        window.removeEventListener('scroll', onScroll);
        window.removeEventListener('resize', onResize);
      }
    }

    function apply(ms) {
      clearTimeout(cleanup);
      dur = ms || DUR;
      const total = placePopups();
      if (total === pushed) return;
      if (!root) start();
      setTransitions();
      pushed = total;
      document.documentElement.style.setProperty('margin-top', root.base + total + 'px', 'important');
      moved.forEach((m) => m.el.style.setProperty('top', m.base + total + 'px', 'important'));
      if (!total) cleanup = setTimeout(finish, dur + 50);
    }

    // the admin bar scrolls away on phones: the popups follow its bottom edge
    function onScroll() {
      if (shown.length) placePopups();
    }

    // the theme's own offsets can change with the window size (the admin bar is 46px high on phones): measured again
    let resizeTimer = 0;
    function onResize() {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(() => {
        if (!root || !pushed) return;
        const html = document.documentElement;
        const els = [html].concat(moved.map((m) => m.el));
        const saved = els.map((e) => e.style.transition);
        els.forEach((e) => {
          e.style.transition = 'none';
        });
        html.style.removeProperty('margin-top');
        if (root.value) html.style.setProperty('margin-top', root.value, root.priority);
        root.base = parseFloat(getComputedStyle(html).marginTop) || 0;
        moved.forEach((m) => {
          m.el.style.removeProperty('top');
          if (m.value) m.el.style.setProperty('top', m.value, m.priority);
          m.base = parseFloat(getComputedStyle(m.el).top) || 0;
        });
        pushed = -1;
        apply();
        void html.offsetHeight;
        els.forEach((e, i) => {
          e.style.transition = saved[i];
        });
        setTransitions();
      }, 150);
    }

    // a popup with the option: on while its box is on the screen, off from the moment it starts to close
    function watch(popup) {
      const el = popup.$el && popup.$el[0];
      const wrap = el && popup.$el.closest('.ppsgenPopupWrapper')[0];
      if (!el || !wrap || el.cesPushWatched) return;
      el.cesPushWatched = true;
      const own = (el.getAttribute('data-ppsgen-push-sel') || '').trim();
      if (own && selectors.indexOf(own) < 0) selectors.push(own);
      const topBefore = { value: el.style.getPropertyValue('top'), priority: el.style.getPropertyPriority('top') };
      // how long the popup's show / hide animation runs now (the page moves as long); the CES default otherwise
      const animMs = () => {
        const cs = getComputedStyle(wrap);
        const ms = cs.animationName && cs.animationName !== 'none' ? parseFloat(cs.animationDuration) * 1000 : 0;
        return ms >= 150 && ms <= 1500 ? ms : DUR;
      };
      const sync = () => {
        const open = getComputedStyle(wrap).display !== 'none';
        const on = !!popup.isVisible && open;
        const i = shown.indexOf(el);
        if (on && i < 0) {
          shown.push(el);
          apply(animMs());
        } else if (!on && i >= 0) {
          shown.splice(i, 1);
          apply(animMs());
        }
        if (!open && i < 0 && !el.cesPushReset) {
          // gone from the screen: its own top again
          el.cesPushReset = true;
          el.style.removeProperty('top');
          if (topBefore.value) el.style.setProperty('top', topBefore.value, topBefore.priority);
        } else if (open) {
          el.cesPushReset = false;
        }
      };
      new MutationObserver(sync).observe(wrap, { attributes: true, attributeFilter: ['style', 'class'] });
      if (window.ResizeObserver) {
        new ResizeObserver(() => {
          if (shown.indexOf(el) >= 0) apply();
        }).observe(el);
      }
      sync();
    }

    return { watch };
  })();
