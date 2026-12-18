jQuery(document).ready(function ($) {
  function post(data) {
    return $.post(ajaxurl, $.extend({ mod: 'dashboard', plugin: 'ppsgen', nonce_code: ppsgenAjax.nonce }, data));
  }

  // CES 2.3.0 Home PRO banner: the arrow collapses / expands it (remembered per user), × = remind me tomorrow
  const $pb = $('.cesPb');
  if ($pb.length) {
    $pb.on('click', '.cesPbToggle', function () {
      const collapse = !$pb.hasClass('cesPbCollapsed');
      $pb.toggleClass('cesPbCollapsed', collapse);
      $(this).attr('aria-expanded', collapse ? 'false' : 'true');
      post({ action: 'proBanner', do: collapse ? 'collapse' : 'expand' });
    });
    $pb.on('click', '.cesPbX', function () {
      post({ action: 'proBanner', do: 'snooze' });
      $pb.addClass('cesPbGone');
      setTimeout(() => $pb.remove(), 220);
    });
    // phones: the plans swipe sideways; the dots and "1/3" follow the card in view (cards in their shown order)
    const track = $pb.find('.cesPbTrack')[0];
    const $dots = $pb.find('.cesPbDots i');
    if (track && $dots.length) {
      const cards = () => [...track.children].sort((a, b) => a.offsetLeft - b.offsetLeft);
      const mark = () => {
        const list = cards();
        let cur = 0;
        list.forEach((c, i) => {
          if (Math.abs(c.offsetLeft - track.offsetLeft - track.scrollLeft) < Math.abs(list[cur].offsetLeft - track.offsetLeft - track.scrollLeft)) cur = i;
        });
        $dots.removeClass('cesOn').eq(cur).addClass('cesOn');
        $pb.find('.cesPbDotsNum').text(cur + 1 + '/' + list.length);
      };
      track.addEventListener('scroll', () => window.requestAnimationFrame(mark), { passive: true });
      $(window).on('resize', mark);
      mark();
    }
  }

  // Go live; on Free a running automation is switched off only after the owner agrees
  function setPlayLive(data) {
    return post($.extend({ action: 'playSetLive' }, data)).then(function (response) {
      const conflict = response && !response.success && response.data && response.data.conflict;
      if (conflict && !data.replace && window.confirm(response.data.message)) {
        return setPlayLive($.extend({}, data, { replace: 1 }));
      }
      if (conflict) {
        response.data.cancelled = true;
      }
      return response;
    });
  }

  function notifyError(response) {
    if (response && response.data && response.data.cancelled) {
      return;
    }
    jQuery().ppsgenShowPopupNotice({
      status: 'error',
      msg: (response && response.data && response.data.message) || '',
      fadeOutTime: 8000,
    });
  }

  // Setup: live preview and "What will happen" follow the answers
  const $form = $('.ppsgenPlayForm');
  if ($form.length) {
    const triggerNotes = {
      delay: ppsgenT('Shows 8 seconds after a page loads.'),
      scroll: ppsgenT('Shows when a visitor scrolls halfway down a page.'),
      exit: ppsgenT('Shows when a visitor is about to leave.'),
      none: ppsgenT('No popup: place the form on a page with its shortcode.'),
    };

    function currentAnswers() {
      const answers = {};
      $form.find('[name^="answers["]').each(function () {
        const $field = $(this);
        const key = $field.attr('name').replace(/^answers\[/, '').replace(/\]$/, '');
        if ($field.is(':checkbox')) {
          answers[key] = $field.is(':checked') ? 1 : 0;
        } else if ($field.is(':radio')) {
          if ($field.is(':checked')) {
            answers[key] = $field.val();
          }
        } else {
          answers[key] = $field.val();
        }
      });
      return answers;
    }

    // Previews show what the recipient sees: placeholders become sample answers
    const samples = $form.data('samples') || { '[first_name]': 'Alex' };
    let noName = false;
    function fill(template, answers, dropEmpty) {
      const one = function (text) {
        return String(text || '').replace(/\{([a-z0-9_]+)\}/g, function (match, key) {
          return Object.prototype.hasOwnProperty.call(answers, key) ? answers[key] : match;
        });
      };
      // twice: an answer may hold placeholders too (the offer email's {code} and {link})
      let text = one(template);
      if (dropEmpty) {
        // an email body leaves out a paragraph whose answer is empty (no reward code, no code line)
        text = text
          .split(/\n{2,}/)
          .filter(function (paragraph) {
            return !/\{([a-z0-9_]+)\}/.test(paragraph) || !paragraph.match(/\{([a-z0-9_]+)\}/g).some(function (match) {
              const key = match.slice(1, -1);
              return Object.prototype.hasOwnProperty.call(answers, key) && String(answers[key]) === '';
            });
          })
          .join('\n\n');
      }
      text = one(text).replace(/\{\{\s*contact\.first_name\|([^}]*)\}\}/g, '$1');
      // a template whose form asks no name: the email greets with "there" (as PlaysPpsgen::withoutName())
      if (noName) {
        text = text.replace(/\b(Hi|Hello|Hey|Dear)(\s+)\[first_name\]/gi, '$1$2there').replace(/[ \t]*\[first_name\]/g, '');
      }
      Object.keys(samples).forEach(function (placeholder) {
        text = text.split(placeholder).join(samples[placeholder]);
      });
      return text;
    }

    const $noneTrigger = $form.find('input[name="answers[trigger]"][value="none"]').closest('label');
    const $noneTriggerHome = $noneTrigger.parent();

    function refresh() {
      const answers = currentAnswers();
      const $picked = $form.find('input[name="answers[design]"]:checked');
      noName = $picked.length > 0 && !!$picked.val() && String($picked.data('has-name')) === '0';
      // A template without a form is always a popup: "No popup" goes away while it is picked
      if ($noneTrigger.length) {
        const hasForm = !$picked.length || String($picked.data('has-form')) !== '0';
        if (!hasForm && $noneTrigger.parent().length) {
          if ($noneTrigger.find('input').is(':checked')) {
            $form.find('input[name="answers[trigger]"][value="delay"]').prop('checked', true);
            answers.trigger = 'delay';
          }
          $noneTrigger.detach();
        } else if (hasForm && !$noneTrigger.parent().length) {
          $noneTriggerHome.append($noneTrigger);
        }
      }
      $form.find('[data-template]').each(function () {
        $(this).text(fill($(this).data('template'), answers, !!$(this).data('drop-empty')));
      });
      // "design:<code>" shows a step for that template only; "a+b" needs both answers
      $form.find('[data-when]').each(function () {
        const when = String($(this).data('when'));
        if (when.indexOf('design:') === 0) {
          $(this).toggle(String(answers.design || '') === when.slice(7));
          return;
        }
        $(this).toggle(when.split('+').every(function (key) {
          const value = answers[key];
          return !!value && value !== '0';
        }));
      });
      ['ask_name', 'ask_phone', 'ask_message'].forEach(function (name) {
        $form.find('.ppsgenPlayPreviewField[data-field="' + name + '"]').toggle(!!answers[name]);
      });
      const trigger = answers.trigger || 'delay';
      $form.find('.ppsgenPlayPreviewPopup').toggle(trigger !== 'none');
      $form.find('.ppsgenPlayPreviewNote').text(answers.trigger ? triggerNotes[trigger] || '' : '');
      // CES 2.3.0: the picked FREE template — its picture (the standalone form when there is no popup)
      const design = String(answers.design || '');
      $form.toggleClass('ppsgenPlayHasDesign', design !== '');
      if ($picked.length && design !== '') {
        const src = trigger === 'none' ? $picked.data('form-picture') : $picked.data('picture');
        const $shot = $form.find('.ppsgenPlayLookShot');
        $shot.find('img').attr({ src: src, alt: $picked.data('name') });
        $shot.find('.ppsgenPlayLookName').text($picked.data('name'));
      }
      // Numbers follow the questions on show
      $form.find('.ppsgenPlayQuestion:visible .ppsgenPlayQn').each(function (i) {
        $(this).text(i + 1);
      });
    }

    // A template brings its own words: the plain-popup answers take them, so the summary reads right; the offer
    // code follows the template's until the owner types their own
    let designCode = '';
    function applyDesign($radio, isNew) {
      const words = $radio.data('words') || {};
      const set = function (key, value) {
        if (value) {
          $form.find('[name="answers[' + key + ']"]').val(value);
        }
      };
      set('headline', words.headline);
      set('pitch', words.pitch);
      set('details', words.pitch);
      set('button', words.button);
      const code = String($radio.data('code') || '');
      const $code = $form.find('[name="answers[code]"]');
      if (code && $code.length && (isNew || !$code.val() || $code.val() === designCode)) {
        $code.val(code);
      }
      designCode = code;
    }
    $form.on('change', 'input[name="answers[design]"]', function () {
      if ($(this).is(':checked') && $(this).val()) {
        applyDesign($(this), false);
      }
    });
    const $initial = $form.find('input[name="answers[design]"]:checked');
    if ($initial.length && $initial.val()) {
      applyDesign($initial, !$form.data('play-id'));
    }

    $form.on('input change', 'input, select, textarea', refresh);
    refresh();

    $form.on('click', '.ppsgenPlaySave', function (e) {
      e.preventDefault();
      const $btn = $(this);
      const build = $btn.data('build') ? 1 : 0;
      if (build && !$form[0].reportValidity()) {
        return;
      }
      const label = $btn.text();
      $form.find('.ppsgenPlaySave').prop('disabled', true);
      if ($btn.data('busy')) {
        $btn.text($btn.data('busy'));
      }
      const data = $form.serializeArray();
      data.push({ name: 'action', value: 'playSave' });
      data.push({ name: 'mod', value: 'dashboard' });
      data.push({ name: 'plugin', value: 'ppsgen' });
      data.push({ name: 'nonce_code', value: ppsgenAjax.nonce });
      data.push({ name: 'type', value: $form.data('type') });
      data.push({ name: 'play_id', value: $form.data('play-id') || '' });
      data.push({ name: 'build', value: build });
      $.post(ajaxurl, $.param(data))
        .done(function (response) {
          if (response && response.success && response.data && response.data.url) {
            window.location.href = response.data.url;
            return;
          }
          notifyError(response);
          $form.find('.ppsgenPlaySave').prop('disabled', false);
          $btn.text(label);
        })
        .fail(function () {
          notifyError();
          $form.find('.ppsgenPlaySave').prop('disabled', false);
          $btn.text(label);
        });
    });
  }

  // Review: send the owner a test enquiry (the real emails, marked [Test])
  $('.ppsgenPlayTestEnquiry').on('click', function () {
    const $btn = $(this);
    const label = $btn.text();
    $btn.prop('disabled', true).text($btn.data('busy') || label);
    post({ action: 'playSendTestEnquiry', play_id: $btn.data('play-id') })
      .done(function (response) {
        jQuery().ppsgenShowPopupNotice({
          status: response && response.success ? 'success' : 'error',
          msg: (response && response.data && response.data.message) || '',
          fadeOutTime: 8000,
        });
      })
      .fail(function () {
        notifyError();
      })
      .always(function () {
        $btn.prop('disabled', false).text(label);
      });
  });

  // Review: Go live
  $('.ppsgenPlaySetLive').on('click', function (e) {
    e.preventDefault();
    const $btn = $(this);
    $btn.prop('disabled', true).text($btn.data('busy') || $btn.text());
    setPlayLive({ play_id: $btn.closest('[data-play-id]').data('play-id'), live: 1 })
      .done(function (response) {
        if (response && response.success && response.data && response.data.url) {
          window.location.href = response.data.url;
          return;
        }
        notifyError(response);
        $btn.prop('disabled', false);
      })
      .fail(function () {
        notifyError();
        $btn.prop('disabled', false);
      });
  });

  // Summary: Live / Paused switch and "Mark replied"
  const $summary = $('.ppsgenPlaySummary');
  $summary.on('change', '.ppsgenPlayLiveSwitch .ppsgenEditorLiveInput', function () {
    const $input = $(this);
    const live = $input.is(':checked') ? 1 : 0;
    $input.prop('disabled', true);
    setPlayLive({ play_id: $summary.data('play-id'), live: live })
      .done(function (response) {
        if (response && response.success) {
          window.location.reload();
          return;
        }
        notifyError(response);
        $input.prop('checked', !live).prop('disabled', false);
      })
      .fail(function () {
        notifyError();
        $input.prop('checked', !live).prop('disabled', false);
      });
  });

  $summary.on('click', '.ppsgenPlayMarkStopped', function (e) {
    e.preventDefault();
    const $link = $(this);
    post({ action: 'playMarkStopped', play_id: $summary.data('play-id'), contact_id: $link.data('contact-id') })
      .done(function (response) {
        if (response && response.success) {
          $link.closest('td').html($('<span class="ppsgenChip"></span>').text(response.data.label || ''));
          return;
        }
        notifyError(response);
      })
      .fail(function () {
        notifyError();
      });
  });

  // Plays: goal filters (CES 2.3.0)
  $('.ppsgenPlayFilters').on('click', '.ppsgenPlayFilter', function () {
    const goal = String($(this).data('goal') || '');
    $('.ppsgenPlayFilter').removeClass('ppsgenPlayFilterOn').attr('aria-pressed', 'false');
    $(this).addClass('ppsgenPlayFilterOn').attr('aria-pressed', 'true');
    $('.ppsgenPlayGridC .ppsgenPlayCard').each(function () {
      const $card = $(this);
      const show = goal === '' || (goal === 'running' ? String($card.data('running')) === '1' : $card.data('goal') === goal);
      $card.toggle(show);
    });
  });

  // Home, first run: a goal shows its recommended play; "Hide" brings the usual Home
  const $welcome = $('.ppsgenWelcome');
  $welcome.on('click', '.ppsgenWelcomeGoal[data-goal]', function () {
    const goal = $(this).data('goal');
    $welcome.find('.ppsgenWelcomeGoal[data-goal]').removeClass('ppsgenWelcomeGoalOn').attr('aria-pressed', 'false');
    $(this).addClass('ppsgenWelcomeGoalOn').attr('aria-pressed', 'true');
    $welcome.find('.ppsgenWelcomeRec').prop('hidden', true).filter('[data-goal="' + goal + '"]').prop('hidden', false);
  });
  $welcome.on('click', '.ppsgenWelcomeHide', function (e) {
    e.preventDefault();
    post({ action: 'homeWelcomeHide' }).always(function () {
      window.location.reload();
    });
  });

  // Home: close "What's new in 2.3.0"
  $('.cesWn').on('click', '.cesWnX', function () {
    const $wn = $(this).closest('.cesWn');
    post({ action: 'homeWhatsNewHide' });
    $wn.fadeOut(160, () => $wn.remove());
  });

  // Plays list: remove a play record (its parts stay)
  $('.ppsgenPlayDelete').on('click', function (e) {
    e.preventDefault();
    const $link = $(this);
    if (!window.confirm($link.data('confirm'))) {
      return;
    }
    const $row = $link.closest('tr');
    post({ action: 'playDelete', play_id: $row.data('play-id') }).done(function (response) {
      if (response && response.success) {
        $row.remove();
        jQuery().ppsgenShowPopupNotice({ status: 'success', msg: response.data.message, fadeOutTime: 5000 });
      }
    });
  });
});
