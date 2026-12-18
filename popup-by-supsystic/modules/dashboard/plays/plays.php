<?php

if (!defined('ABSPATH')) {
  exit();
}

require_once __DIR__ . '/definitions.php';

/**
 * Plays: outcome wizards that build normal CES items (popup, form, tags, emails, automation, list, newsletter).
 * A play never hides what it builds: every part stays a normal item in Popups, Forms, Contacts and Campaigns.
 * Plays are stored as one option row; the built items are referenced by id in the play record.
 */
class PlaysPpsgen
{
  protected $frame;
  protected $definitions = null;
  protected $templateIndex = null;

  public function __construct(FramePpsgen $frame)
  {
    $this->frame = $frame;
  }

  protected function getStore()
  {
    return $this->frame->getModule('dashboard')->getModel();
  }

  //=====================================
  //       DEFINITIONS AND STORAGE
  //=====================================

  public function getDefinitions(): array
  {
    if ($this->definitions === null) {
      $this->definitions = ppsgen_get_play_definitions();
    }
    return $this->definitions;
  }

  public function getDefinition(string $type): array
  {
    return $this->getDefinitions()[$type] ?? [];
  }

  public function isAvailable(string $type): bool
  {
    $definition = $this->getDefinition($type);
    if (empty($definition)) {
      return false;
    }
    foreach ($definition['modules'] as $module) {
      if (!$this->frame->getModule($module)) {
        return false;
      }
    }
    return true;
  }

  public function getPlays(): array
  {
    $plays = $this->getStore()->getOption('plays', 'plays', 0, 'dashboard');
    return is_array($plays) ? array_values($plays) : [];
  }

  public function getPlay(string $id): array
  {
    foreach ($this->getPlays() as $play) {
      if (($play['id'] ?? '') === $id) {
        return $play;
      }
    }
    return [];
  }

  protected function savePlay(array $play): void
  {
    $plays = $this->getPlays();
    $found = false;
    foreach ($plays as $index => $item) {
      if (($item['id'] ?? '') === $play['id']) {
        $plays[$index] = $play;
        $found = true;
      }
    }
    if (!$found) {
      array_unshift($plays, $play);
    }
    $this->getStore()->updateOption('plays', 'plays', $plays, 0, 'dashboard', 'json');
  }

  // Removes the play record only. The items it built stay as normal items.
  public function deletePlay(string $id): void
  {
    $plays = array_values(array_filter($this->getPlays(), function ($play) use ($id) {
      return ($play['id'] ?? '') !== $id;
    }));
    $this->getStore()->updateOption('plays', 'plays', $plays, 0, 'dashboard', 'json');
  }

  // "Part of: [play]" chip on popup, form and campaign editors
  public function getPlayByPart(string $partType, int $partId): array
  {
    if ($partId <= 0) {
      return [];
    }
    foreach ($this->getPlays() as $play) {
      if ((int) ($play['parts'][$partType . '_id'] ?? 0) === $partId) {
        return $play;
      }
    }
    return [];
  }

  //=====================================
  //       ANSWERS
  //=====================================

  // Flat answers: message "thanks" → thanks_on / thanks_subject / thanks_body / thanks_days
  public function getDefaultAnswers(string $type): array
  {
    $answers = [];
    foreach ($this->getDefinition($type)['questions'] ?? [] as $question) {
      $key = $question['key'];
      $default = $question['default'] ?? '';
      switch ($question['type']) {
        case 'fields':
        case 'trigger':
          $answers = array_merge($answers, $default);
          break;
        case 'message':
          $answers[$key . '_on'] = (int) ($default['on'] ?? 1);
          $answers[$key . '_subject'] = (string) ($default['subject'] ?? '');
          $answers[$key . '_body'] = (string) ($default['body'] ?? '');
          if (!empty($question['days'])) {
            $answers[$key . '_days'] = (int) ($default['days'] ?? 1);
          }
          break;
        case 'days':
          $answers[$key . '_on'] = (int) ($default['on'] ?? 1);
          $answers[$key . '_days'] = (int) ($default['days'] ?? 2);
          break;
        default:
          $answers[$key] = (string) $default;
      }
    }
    $answers['design'] = $this->getDefaultDesign($type);
    return $answers;
  }

  //=====================================
  //       TEMPLATES (CES 2.3.0)
  //=====================================

  /**
   * The FREE templates a play is built from. "design" in the answers is the picked popup template (plays with a
   * popup) or the email design (plays that only send emails); '' = a play saved before 2.3.0, built as before.
   */
  public function getDesigns(string $type): array
  {
    $designs = $this->getDefinition($type)['templates']['designs'] ?? [];
    $list = $this->getTemplateIndex();
    $out = [];
    foreach ($designs as $design) {
      $popup = $list[$design['popup']] ?? null;
      // 'form' => '': a popup without a form (a sale banner with a button)
      $formCode = (string) ($design['form'] ?? '');
      $form = $formCode !== '' ? ($list[$formCode] ?? null) : null;
      if (!$popup || !TemplatePackagePpsgen::hasLocal($design['popup']) || ($formCode !== '' && (!$form || !TemplatePackagePpsgen::hasLocal($formCode)))) {
        continue;
      }
      $out[] = array_merge($design, [
        'name' => $popup['name'],
        'picture' => $this->templatePicture($popup['preview']),
        'form_picture' => $this->templatePicture($form ? $form['preview'] : $popup['preview']),
        'has_form' => $formCode !== '',
        // Does its form ask for a name? If not, the visitor's email greets them with "there"
        'has_name' => $formCode !== '' && $this->templateHasField($formCode, 'first_name'),
      ]);
    }
    return $out;
  }

  // Whether a FREE template's form has a field (read once per template and request)
  protected function templateHasField(string $code, string $slug): bool
  {
    static $fields = [];
    if (!isset($fields[$code])) {
      $fields[$code] = [];
      $package = TemplatePackagePpsgen::readLocal($code);
      foreach (is_wp_error($package) ? [] : (array) ($package['form_fields'] ?? []) as $field) {
        $settings = json_decode((string) ($field['settings'] ?? '{}'), true);
        if (!empty($settings['field_slug'])) {
          $fields[$code][] = (string) $settings['field_slug'];
        }
      }
    }
    return in_array($slug, $fields[$code], true);
  }

  // A form email for a form without a name field: "Hi [first_name]," reads "Hi there," and any other
  // [first_name] is left out (it would arrive as it is)
  public function withoutName(string $text): string
  {
    $text = (string) preg_replace('/\b(Hi|Hello|Hey|Dear)(\s+)\[first_name\]/i', '$1$2there', $text);
    return (string) preg_replace('/[ \t]*\[first_name\]/', '', $text);
  }

  public function getDefaultDesign(string $type): string
  {
    $templates = $this->getDefinition($type)['templates'] ?? [];
    if (!empty($templates['designs'])) {
      $designs = $this->getDesigns($type);
      return (string) ($designs[0]['popup'] ?? '');
    }
    return (string) ($templates['emails']['chain'] ?? '');
  }

  public function getDesign(string $type, string $code): array
  {
    foreach ($this->getDesigns($type) as $design) {
      if ($design['popup'] === $code) {
        return $design;
      }
    }
    return [];
  }

  // The email design a play's emails go out in: 'contact' (the email the form sends), 'chain' (automation) or
  // 'campaign' (the newsletter draft the play writes)
  public function getEmailDesign(string $type, string $role): array
  {
    $code = (string) ($this->getDefinition($type)['templates']['emails'][$role] ?? '');
    $frames = ppsgen_get_play_email_frames();
    if ($code === '' || empty($frames[$code])) {
      return [];
    }
    $list = $this->getTemplateIndex();
    return array_merge($frames[$code], [
      'role' => $role,
      'code' => $code,
      'name' => $list[$code]['name'] ?? '',
      'picture' => !empty($list[$code]['preview']) ? $this->templatePicture($list[$code]['preview']) : '',
    ]);
  }

  // The template catalogue by code (read once per request)
  protected function getTemplateIndex(): array
  {
    if ($this->templateIndex === null) {
      $templateModule = $this->frame->getModule('template');
      $this->templateIndex = $templateModule ? array_column($templateModule->getModel()->getTemplateList(), null, 'code') : [];
    }
    return $this->templateIndex;
  }

  public function templatePicture(string $file): string
  {
    return rtrim(PPSGEN_MODULES_URL, '/') . '/template/assets/img/' . $file;
  }

  // The picture of what the play built: its popup's (or form's) template, else its email design
  public function getPlayPicture(array $play): string
  {
    $design = (string) ($play['answers']['design'] ?? '');
    if ($design === '') {
      return '';
    }
    $found = $this->getDesign((string) $play['type'], $design);
    if (!empty($found)) {
      return ($play['answers']['trigger'] ?? '') === 'none' ? $found['form_picture'] : $found['picture'];
    }
    $email = $this->getEmailDesign((string) $play['type'], 'chain');
    return $email['picture'] ?? '';
  }

  public function sanitizeAnswers(string $type, $input): array
  {
    $input = is_array($input) ? $input : [];
    $defaults = $this->getDefaultAnswers($type);
    $answers = [];
    foreach ($this->getDefinition($type)['questions'] ?? [] as $question) {
      $key = $question['key'];
      switch ($question['type']) {
        case 'fields':
          foreach (['name', 'phone', 'message'] as $field) {
            if (in_array($field, $question['only'], true)) {
              $answers['ask_' . $field] = !empty($input['ask_' . $field]) ? 1 : 0;
            }
          }
          break;
        case 'trigger':
          $trigger = sanitize_key((string) ($input['trigger'] ?? ''));
          $allowed = !empty($question['popup_only']) ? ['delay', 'scroll', 'exit'] : ['delay', 'scroll', 'exit', 'none'];
          $answers['trigger'] = in_array($trigger, $allowed, true) ? $trigger : $defaults['trigger'];
          $frequency = sanitize_key((string) ($input['frequency'] ?? ''));
          $answers['frequency'] = in_array($frequency, ['day', 'week', 'month'], true) ? $frequency : 'week';
          break;
        case 'message':
          $answers[$key . '_on'] = isset($question['toggle']) ? (!empty($input[$key . '_on']) ? 1 : 0) : 1;
          $answers[$key . '_subject'] = trim(sanitize_text_field((string) ($input[$key . '_subject'] ?? ''))) ?: $defaults[$key . '_subject'];
          $answers[$key . '_body'] = trim(str_replace(["\r\n", "\r"], "\n", sanitize_textarea_field((string) ($input[$key . '_body'] ?? '')))) ?: $defaults[$key . '_body'];
          if (!empty($question['days'])) {
            $answers[$key . '_days'] = min(60, max(0, (int) ($input[$key . '_days'] ?? $defaults[$key . '_days'])));
          }
          break;
        case 'days':
          $answers[$key . '_on'] = !empty($input[$key . '_on']) ? 1 : 0;
          $answers[$key . '_days'] = min(60, max(1, (int) ($input[$key . '_days'] ?? $defaults[$key . '_days'])));
          break;
        case 'email':
          $email = sanitize_email((string) ($input[$key] ?? ''));
          $answers[$key] = is_email($email) ? $email : '';
          break;
        case 'url':
          $answers[$key] = esc_url_raw(trim((string) ($input[$key] ?? '')));
          break;
        case 'tag':
          $answers[$key] = sanitize_title((string) ($input[$key] ?? '')) ?: $defaults[$key];
          break;
        default:
          $answers[$key] = trim(sanitize_text_field((string) ($input[$key] ?? '')));
          if ($answers[$key] === '' && !empty($question['required'])) {
            $answers[$key] = $defaults[$key];
          }
      }
    }
    // The picked template (the wizard always sends one); none or '' keeps the plain popup and emails of
    // plays saved before 2.3.0
    $design = sanitize_key((string) ($input['design'] ?? ''));
    $valid = array_column($this->getDesigns($type), 'popup');
    if (empty($valid) && $defaults['design'] !== '') {
      $valid = [$defaults['design']];
    }
    $answers['design'] = in_array($design, $valid, true) ? $design : '';
    // A popup without a form needs the popup: "No popup" would build nothing to show
    if (($answers['trigger'] ?? '') === 'none' && $answers['design'] !== '') {
      $picked = $this->getDesign($type, $answers['design']);
      if (!empty($picked) && empty($picked['has_form'])) {
        $answers['trigger'] = 'delay';
      }
    }
    return $answers;
  }

  public function validateAnswers(string $type, array $answers): string
  {
    foreach ($this->getDefinition($type)['questions'] ?? [] as $question) {
      if (!empty($question['required']) && in_array($question['type'], ['url'], true) && empty($answers[$question['key']])) {
        return sprintf(__('Please answer: %s', 'popup-by-supsystic'), $question['title']);
      }
    }
    return '';
  }

  // "{label} enquiries" → "Free quote enquiries"
  public function fill(string $template, array $answers): string
  {
    return preg_replace_callback('/\{([a-z0-9_]+)\}/', function ($m) use ($answers) {
      return isset($answers[$m[1]]) && !is_array($answers[$m[1]]) ? (string) $answers[$m[1]] : $m[0];
    }, $template);
  }

  // A message with its {placeholders} filled; a paragraph whose placeholder is empty is left out
  // ("here is your code: {code}" with no code)
  public function fillMessage(string $text, array $values): string
  {
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $keep = [];
    foreach (preg_split("/\n{2,}/", $text) as $paragraph) {
      foreach ($values as $key => $value) {
        if (!is_array($value) && (string) $value === '' && strpos($paragraph, '{' . $key . '}') !== false) {
          continue 2;
        }
      }
      $keep[] = $paragraph;
    }
    return $this->fill(implode("\n\n", $keep), $values);
  }

  public function getPlayName(string $type, array $answers): string
  {
    return ucfirst($this->fill((string) ($this->getDefinition($type)['name'] ?? ''), $answers));
  }

  public function saveAnswers(string $type, array $input, string $id = ''): array
  {
    if (!$this->isAvailable($type)) {
      return ['ok' => false, 'message' => __('This play needs more features switched on in Settings › Features.', 'popup-by-supsystic')];
    }
    $play = $id !== '' ? $this->getPlay($id) : [];
    if (!empty($play) && ($play['status'] ?? 'draft') !== 'draft') {
      return ['ok' => false, 'message' => __('This play is already built. Edit its parts directly.', 'popup-by-supsystic')];
    }
    $answers = $this->sanitizeAnswers($type, $input);
    if (empty($play)) {
      $play = [
        'id' => substr(md5($type . microtime() . wp_rand()), 0, 10),
        'type' => $type,
        'status' => 'draft',
        'created_at' => current_time('timestamp'),
        'parts' => [],
      ];
    }
    $play['answers'] = $answers;
    $play['name'] = $this->getPlayName($type, $answers);
    $this->savePlay($play);
    return ['ok' => true, 'id' => $play['id']];
  }

  //=====================================
  //       BUILD
  //=====================================

  public function build(string $id): array
  {
    $play = $this->getPlay($id);
    if (empty($play)) {
      return ['ok' => false, 'message' => __('Play not found.', 'popup-by-supsystic')];
    }
    if (($play['status'] ?? '') !== 'draft') {
      return ['ok' => true, 'id' => $id];
    }
    $definition = $this->getDefinition($play['type']);
    $error = $this->validateAnswers($play['type'], $play['answers']);
    if ($error !== '') {
      return ['ok' => false, 'message' => $error];
    }
    $method = $definition['builder'] ?? '';
    if (!method_exists($this, $method)) {
      return ['ok' => false, 'message' => __('Play not found.', 'popup-by-supsystic')];
    }
    $play['notes'] = [];
    $result = $this->{$method}($play);
    if (empty($result['ok'])) {
      return $result;
    }
    $play['parts'] = $result['parts'];
    $play['notes'] = $result['notes'] ?? [];
    $play['status'] = 'built';
    $play['built_at'] = current_time('timestamp');
    $this->savePlay($play);
    return ['ok' => true, 'id' => $id];
  }

  protected function buildEnquiries(array $play): array
  {
    $a = $play['answers'];
    $parts = [
      'tag_id' => $this->ensureTag('enquiry-' . $a['label']),
      'stop_tag_id' => $this->ensureTag('replied'),
    ];
    $built = $this->buildPopupWithForm([
      'type' => $play['type'],
      'design' => (string) ($a['design'] ?? ''),
      'label' => $a['label'],
      'title' => sprintf(__('Get your %s', 'popup-by-supsystic'), $a['label']),
      'text' => __('Tell us a little and we\'ll get back to you within one business day.', 'popup-by-supsystic'),
      'submit' => __('Send enquiry', 'popup-by-supsystic'),
      'success' => __('Thank you! We\'ve got your enquiry and will be in touch soon.', 'popup-by-supsystic'),
      'fields' => $this->fieldPlan($a, ['name' => __('Your name', 'popup-by-supsystic'), 'phone' => __('Phone', 'popup-by-supsystic'), 'message' => __('How can we help?', 'popup-by-supsystic')]),
      'tag_ids' => [$parts['tag_id']],
      'owner_email' => $a['owner_email'],
      'owner_subject' => sprintf(__('New enquiry: %s', 'popup-by-supsystic'), $a['label']),
      'contact_on' => $a['thanks_on'],
      'contact_subject' => $a['thanks_subject'],
      'contact_body' => $a['thanks_body'],
      'contact_html' => $this->messageToHtml($a['thanks_body'], [], $this->getEmailDesign($play['type'], 'contact'), [
        $this->mailSteps($this->getEmailDesign($play['type'], 'contact'), __('WHAT HAPPENS NEXT', 'popup-by-supsystic'), [
          __('We read your message today', 'popup-by-supsystic'),
          __('A real person replies within one business day', 'popup-by-supsystic'),
          __('Anything to add? Just reply to this email', 'popup-by-supsystic'),
        ]),
      ]),
      'trigger' => $a['trigger'],
      'frequency' => $a['frequency'],
    ]);
    if (empty($built['ok'])) {
      return $built;
    }
    $parts = array_merge($parts, $built['parts']);
    $notes = [];
    if (!empty($a['followup_on'])) {
      $followFrame = $this->getEmailDesign($play['type'], 'chain');
      $followBody = sprintf(__("Hi {{contact.first_name|there}},\n\nA couple of days ago you asked us about a %s. We just wanted to check you got our reply.", 'popup-by-supsystic'), $a['label']);
      $chain = $this->buildAutomation(sprintf(__('%s follow-up', 'popup-by-supsystic'), ucfirst($a['label'])), [$parts['tag_id']], [[
        'subject' => sprintf(__('Still keen on your %s?', 'popup-by-supsystic'), $a['label']),
        'body' => $followBody,
        'html' => $this->messageToHtml($followBody, [], $followFrame, [
          $this->mailReply($followFrame, __('Still have a question?', 'popup-by-supsystic'), __('Reply to this email — it comes straight to our team.', 'popup-by-supsystic')),
        ]),
        'days' => $a['followup_days'],
      ]], $parts['stop_tag_id'], $this->chainFrameId($play));
      $parts['chain_id'] = $chain['chain_id'];
      $notes = $chain['notes'];
    }
    return ['ok' => true, 'parts' => $parts, 'notes' => $notes];
  }

  protected function buildEmailList(array $play): array
  {
    $a = $play['answers'];
    $parts = ['tag_id' => $this->ensureTag($a['label'])];
    $built = $this->buildPopupWithForm([
      'type' => $play['type'],
      'design' => (string) ($a['design'] ?? ''),
      'label' => $a['label'],
      'title' => $a['headline'],
      'text' => $a['pitch'],
      'submit' => __('Subscribe', 'popup-by-supsystic'),
      'success' => __('You\'re in! Check your inbox for a welcome email.', 'popup-by-supsystic'),
      'fields' => $this->fieldPlan($a, ['name' => __('Your name', 'popup-by-supsystic')]),
      'tag_ids' => [$parts['tag_id']],
      'owner_email' => '',
      'contact_on' => $a['welcome_on'],
      'contact_subject' => $a['welcome_subject'],
      'contact_body' => $a['welcome_body'],
      'contact_html' => $this->messageToHtml($a['welcome_body'], [], $this->getEmailDesign($play['type'], 'contact'), array_merge(
        $this->mailWelcomeBlocks($this->getEmailDesign($play['type'], 'contact')),
        [$this->mailButton($this->getEmailDesign($play['type'], 'contact'), $this->visitSiteText(), home_url('/'))]
      )),
      'trigger' => $a['trigger'],
      'frequency' => $a['frequency'],
      // People already on the list never see the signup popup again
      'audience' => 'without_tags',
      'audience_tags' => [$parts['tag_id']],
      // CES 2.3.0: a marketing email: its Unsubscribe link takes them off the list (its tag)
      'unsubscribe' => 'tags',
      'form_name' => sprintf(__('%s signup form', 'popup-by-supsystic'), ucfirst($a['label'])),
      'popup_name' => sprintf(__('%s signup popup', 'popup-by-supsystic'), ucfirst($a['label'])),
    ]);
    if (empty($built['ok'])) {
      return $built;
    }
    $parts = array_merge($parts, $built['parts']);
    $parts['list_id'] = $this->createTagList(sprintf(__('%s subscribers', 'popup-by-supsystic'), ucfirst($a['label'])), $parts['tag_id']);
    return ['ok' => true, 'parts' => $parts, 'notes' => []];
  }

  protected function buildFollowUpQuote(array $play): array
  {
    $a = $play['answers'];
    $parts = ['tag_id' => $this->ensureTag($a['start_tag']), 'stop_tag_id' => $this->ensureTag('replied')];
    $frame = $this->getEmailDesign($play['type'], 'chain');
    $reply = $this->mailReply($frame, __('Happy to adjust it.', 'popup-by-supsystic'), __('Reply to this email with any question — about the scope, timing or price.', 'popup-by-supsystic'));
    $chain = $this->buildAutomation(__('Quote follow-up', 'popup-by-supsystic'), [$parts['tag_id']], [
      ['subject' => $a['first_subject'], 'body' => $a['first_body'], 'html' => $this->messageToHtml($a['first_body'], [], $frame, [$reply]), 'days' => $a['first_days']],
      ['subject' => $a['second_subject'], 'body' => $a['second_body'], 'html' => $this->messageToHtml($a['second_body'], [], $frame, [$reply]), 'days' => $a['second_days']],
    ], $parts['stop_tag_id'], $this->chainFrameId($play));
    if (empty($chain['chain_id'])) {
      return ['ok' => false, 'message' => $this->automationLimitMessage()];
    }
    $parts['chain_id'] = $chain['chain_id'];
    return ['ok' => true, 'parts' => $parts, 'notes' => $chain['notes']];
  }

  protected function buildWelcomeSeries(array $play): array
  {
    $a = $play['answers'];
    $parts = ['tag_id' => $this->ensureTag($a['start_tag'])];
    $frame = $this->getEmailDesign($play['type'], 'chain');
    $steps = [];
    foreach (['email1', 'email2', 'email3'] as $key) {
      // email 1 says what they'll get; every email has a button to the site
      $blocks = $key === 'email1' ? $this->mailWelcomeBlocks($frame) : [];
      $blocks[] = $this->mailButton($frame, $this->visitSiteText(), home_url('/'));
      $steps[] = [
        'subject' => $a[$key . '_subject'],
        'body' => $a[$key . '_body'],
        'html' => $this->messageToHtml($a[$key . '_body'], [], $frame, $blocks),
        'days' => $a[$key . '_days'],
      ];
    }
    $chain = $this->buildAutomation(__('Welcome series', 'popup-by-supsystic'), [$parts['tag_id']], $steps, 0, $this->chainFrameId($play));
    if (empty($chain['chain_id'])) {
      return ['ok' => false, 'message' => $this->automationLimitMessage()];
    }
    $parts['chain_id'] = $chain['chain_id'];
    return ['ok' => true, 'parts' => $parts, 'notes' => $chain['notes']];
  }

  protected function buildOffer(array $play): array
  {
    $a = $play['answers'];
    $parts = ['tag_id' => $this->ensureTag('offer-' . $a['label'])];
    $body = $this->fill($a['offer_body'], ['code' => $a['code'], 'link' => $a['link']]);
    // The code in its card and a button to the link (a message saved before 2.3.0 that names {code} / {link}
    // keeps them in its text)
    $frame = $this->getEmailDesign($play['type'], 'contact');
    $blocks = [];
    if ((string) $a['code'] !== '' && strpos($a['offer_body'], '{code}') === false) {
      $blocks[] = $this->mailOffer($frame, __('YOUR OFFER', 'popup-by-supsystic'), (string) $a['headline'], (string) $a['code'], __('Enter the code at checkout.', 'popup-by-supsystic'));
    }
    if ((string) $a['link'] !== '' && strpos($a['offer_body'], '{link}') === false) {
      $blocks[] = $this->mailButton($frame, (string) $a['code'] !== '' ? __('Use my code', 'popup-by-supsystic') : __('See the offer', 'popup-by-supsystic'), (string) $a['link'], true);
    }
    $built = $this->buildPopupWithForm([
      'type' => $play['type'],
      'design' => (string) ($a['design'] ?? ''),
      'code' => (string) $a['code'],
      'label' => $a['label'],
      'title' => $a['headline'],
      'text' => $a['details'],
      'submit' => $a['button'],
      'success' => __('Done! Check your inbox for the offer.', 'popup-by-supsystic'),
      'fields' => $this->fieldPlan(['ask_name' => 0], []),
      'tag_ids' => [$parts['tag_id']],
      'owner_email' => '',
      'contact_on' => 1,
      'contact_subject' => $a['offer_subject'],
      'contact_body' => $body,
      'contact_html' => $this->messageToHtml($a['offer_body'], ['code' => (string) $a['code'], 'link' => (string) $a['link']], $frame, $blocks),
      'trigger' => $a['trigger'],
      'frequency' => $a['frequency'],
      // CES 2.3.0: a marketing email: its Unsubscribe link takes them off this offer's tag
      'unsubscribe' => 'tags',
      'form_name' => sprintf(__('%s offer form', 'popup-by-supsystic'), ucfirst($a['label'])),
      'popup_name' => sprintf(__('%s offer popup', 'popup-by-supsystic'), ucfirst($a['label'])),
    ]);
    if (empty($built['ok'])) {
      return $built;
    }
    return ['ok' => true, 'parts' => array_merge($parts, $built['parts']), 'notes' => []];
  }

  protected function buildReviewRequest(array $play): array
  {
    $a = $play['answers'];
    $parts = ['tag_id' => $this->ensureTag($a['start_tag']), 'stop_tag_id' => $this->ensureTag('reviewed')];
    $frame = $this->getEmailDesign($play['type'], 'chain');
    $button = $this->mailButton($frame, __('Leave a review', 'popup-by-supsystic'), $a['review_link']);
    $chain = $this->buildAutomation(__('Review requests', 'popup-by-supsystic'), [$parts['tag_id']], [
      [
        'subject' => $a['ask_subject'],
        'body' => $a['ask_body'],
        'html' => $this->messageToHtml($a['ask_body'], [], $frame, [$this->mailStars(), $button, $this->mailText(__('It takes less than a minute, and it really helps.', 'popup-by-supsystic'))]),
        'days' => $a['ask_days'],
      ],
      [
        'subject' => $a['reminder_subject'],
        'body' => $a['reminder_body'],
        'html' => $this->messageToHtml($a['reminder_body'], [], $frame, [$this->mailStars(), $button]),
        'days' => $a['reminder_days'],
      ],
    ], $parts['stop_tag_id'], $this->chainFrameId($play));
    if (empty($chain['chain_id'])) {
      return ['ok' => false, 'message' => $this->automationLimitMessage()];
    }
    $parts['chain_id'] = $chain['chain_id'];
    return ['ok' => true, 'parts' => $parts, 'notes' => $chain['notes']];
  }

  protected function buildRecovery(array $play): array
  {
    $a = $play['answers'];
    $parts = ['tag_id' => $this->ensureTag('exit-help'), 'stop_tag_id' => $this->ensureTag('replied')];
    $built = $this->buildPopupWithForm([
      'type' => $play['type'],
      'design' => (string) ($a['design'] ?? ''),
      'label' => 'exit help',
      'title' => $a['headline'],
      'text' => $a['pitch'],
      'submit' => __('Get help', 'popup-by-supsystic'),
      'success' => __('Thanks! We\'ll get back to you today.', 'popup-by-supsystic'),
      'fields' => $this->fieldPlan($a, ['name' => __('Your name', 'popup-by-supsystic'), 'message' => __('Your question', 'popup-by-supsystic')]),
      'tag_ids' => [$parts['tag_id']],
      'owner_email' => $a['owner_email'],
      'owner_subject' => __('Someone asked for help before leaving', 'popup-by-supsystic'),
      'contact_on' => $a['help_on'],
      'contact_subject' => $a['help_subject'],
      'contact_body' => $a['help_body'],
      'contact_html' => $this->messageToHtml($a['help_body'], [], $this->getEmailDesign($play['type'], 'contact'), [
        $this->mailSteps($this->getEmailDesign($play['type'], 'contact'), __('WHAT HAPPENS NEXT', 'popup-by-supsystic'), [
          __('We read your question today', 'popup-by-supsystic'),
          __('You get an answer by email, usually the same day', 'popup-by-supsystic'),
          __('Anything to add? Just reply to this email', 'popup-by-supsystic'),
        ]),
      ]),
      'trigger' => 'exit',
      'frequency' => 'week',
      'form_name' => __('Exit help form', 'popup-by-supsystic'),
      'popup_name' => __('Exit help popup', 'popup-by-supsystic'),
    ]);
    if (empty($built['ok'])) {
      return $built;
    }
    return ['ok' => true, 'parts' => array_merge($parts, $built['parts']), 'notes' => []];
  }

  protected function buildReengage(array $play): array
  {
    $a = $play['answers'];
    $ecaModel = $this->getEcaModel();
    if (!$ecaModel || !method_exists($ecaModel, 'createNewsletter')) {
      return ['ok' => false, 'message' => __('Campaigns are switched off in Settings › Features.', 'popup-by-supsystic')];
    }
    $parts = ['tag_id' => $this->ensureTag($a['start_tag'])];
    $parts['list_id'] = $this->createTagList(sprintf(__('Past customers (%s)', 'popup-by-supsystic'), $a['start_tag']), $parts['tag_id']);
    $newsletterId = (int) $ecaModel->createNewsletter(sprintf(__('Win-back offer (%s)', 'popup-by-supsystic'), $a['start_tag']));
    if ($newsletterId <= 0) {
      return ['ok' => false, 'message' => __('The newsletter could not be created.', 'popup-by-supsystic')];
    }
    $steps = $ecaModel->getChainStep($newsletterId);
    $stepId = (int) ($steps[0]['id'] ?? 0);
    if ($stepId > 0) {
      // CES 2.3.0: the optional code in a "Welcome back" card, the button in the design's colour
      $frame = $this->getEmailDesign($play['type'], 'chain');
      $code = (string) ($a['code'] ?? '');
      $blocks = $code !== '' && strpos($a['offer_body'], '{code}') === false
        ? [$this->mailOffer($frame, __('WELCOME BACK', 'popup-by-supsystic'), '', $code, __('Enter the code at checkout.', 'popup-by-supsystic'))]
        : [];
      if ($a['link'] !== '') {
        $blocks[] = $this->mailButton($frame, __('See the offer', 'popup-by-supsystic'), $a['link'], true);
      }
      $this->writeStep($ecaModel, $stepId, [
        'name' => __('Newsletter email', 'popup-by-supsystic'),
        'subject' => $a['offer_subject'],
        'body' => $a['offer_body'],
        'html' => $this->messageToHtml($a['offer_body'], ['code' => $code], $frame, $blocks),
        'days' => 0,
      ], 0);
    }
    $this->applyChainTemplate($newsletterId, $this->chainFrameId($play));
    if ($parts['list_id'] !== '' && method_exists($ecaModel, 'setNewsletterList')) {
      $ecaModel->setNewsletterList($newsletterId, $parts['list_id']);
    }
    $parts['newsletter_id'] = $newsletterId;
    return ['ok' => true, 'parts' => $parts, 'notes' => []];
  }

  // CES 2.3.0 plays: they are built from their FREE templates only (no plain popup before them)
  protected function templateMissing(array $answers): array
  {
    return (string) ($answers['design'] ?? '') === ''
      ? ['ok' => false, 'message' => __('The template for this play is missing. Please reinstall the plugin.', 'popup-by-supsystic')]
      : [];
  }

  protected function hasCampaigns(): bool
  {
    $ecaModel = $this->getEcaModel();
    return $ecaModel && method_exists($ecaModel, 'createNewsletter');
  }

  protected function campaignsOffMessage(): array
  {
    return ['ok' => false, 'message' => __('Campaigns are switched off in Settings › Features.', 'popup-by-supsystic')];
  }

  protected function buildAppointments(array $play): array
  {
    $a = $play['answers'];
    if ($missing = $this->templateMissing($a)) {
      return $missing;
    }
    $parts = ['tag_id' => $this->ensureTag('booking-' . $a['label']), 'stop_tag_id' => $this->ensureTag('confirmed')];
    $built = $this->buildPopupWithForm([
      'type' => $play['type'],
      'design' => (string) $a['design'],
      'label' => $a['label'],
      'tag_ids' => [$parts['tag_id']],
      'owner_email' => $a['owner_email'],
      'owner_subject' => sprintf(__('New %s booking: [form_preferred_date], [form_preferred_time]', 'popup-by-supsystic'), $a['label']),
      'contact_on' => $a['confirm_on'],
      'contact_subject' => $a['confirm_subject'],
      'contact_body' => $a['confirm_body'],
      'contact_html' => $this->messageToHtml($a['confirm_body'], [], $this->getEmailDesign($play['type'], 'contact')),
      'trigger' => $a['trigger'],
      'frequency' => $a['frequency'],
      'form_name' => sprintf(__('%s booking form', 'popup-by-supsystic'), ucfirst($a['label'])),
      'popup_name' => sprintf(__('%s booking popup', 'popup-by-supsystic'), ucfirst($a['label'])),
      'rebook_fields' => ['form_preferred_date', 'form_preferred_time'],
    ]);
    if (empty($built['ok'])) {
      return $built;
    }
    $parts = array_merge($parts, $built['parts']);
    $notes = [];
    // CES 2.3.0: the reminder 1 day before the booked date and time (an automation step "From a date field")
    if (!empty($a['reminder_on'])) {
      // the wizard writes [first_name] and {details} like the confirmation; an automation email reads the contact:
      // {{contact.first_name|there}}, {{contact.form_preferred_date}}, {{contact.form_preferred_time}}
      $toContact = static function (string $text): string {
        return str_replace(['[first_name]', '[form_preferred_date]', '[form_preferred_time]'], ['{{contact.first_name|there}}', '{{contact.form_preferred_date}}', '{{contact.form_preferred_time}}'], $text);
      };
      $chain = $this->buildAutomation(sprintf(__('%s reminders', 'popup-by-supsystic'), ucfirst($a['label'])), [$parts['tag_id']], [[
        'name' => __('Reminder, 1 day before the appointment', 'popup-by-supsystic'),
        'subject' => $toContact((string) $a['reminder_subject']),
        'body' => $a['reminder_body'],
        'html' => $toContact($this->messageToHtml((string) $a['reminder_body'], [], $this->getEmailDesign($play['type'], 'chain'))),
        'days' => 0,
        'delay' => [
          'delay_unit' => 'date_field',
          'delay_field' => 'form_preferred_date',
          'delay_field_time' => 'form_preferred_time',
          'delay_field_amount' => 1,
          'delay_field_unit' => 'days',
          'delay_field_dir' => 'before',
          'delay_field_send_time' => '09:00',
          'delay_field_past' => 'skip',
          'delay_field_yearly' => '0',
        ],
      ]], 0, $this->chainFrameId($play));
      $parts['chain_id'] = $chain['chain_id'];
      $notes = $chain['notes'];
    }
    return ['ok' => true, 'parts' => $parts, 'notes' => $notes];
  }

  protected function buildSale(array $play): array
  {
    $a = $play['answers'];
    if ($missing = $this->templateMissing($a)) {
      return $missing;
    }
    if (!$this->hasCampaigns()) {
      return $this->campaignsOffMessage();
    }
    $parts = ['tag_id' => $this->ensureTag($a['start_tag'])];
    $built = $this->buildPopupWithForm([
      'type' => $play['type'],
      'design' => (string) $a['design'],
      'label' => $a['label'],
      'link' => $a['link'],
      'trigger' => $a['trigger'],
      'frequency' => $a['frequency'],
      'popup_name' => sprintf(__('%s popup', 'popup-by-supsystic'), ucfirst($a['label'])),
    ]);
    if (empty($built['ok'])) {
      return $built;
    }
    $campaign = $this->buildCampaignDraft($play, sprintf(__('%s email', 'popup-by-supsystic'), ucfirst($a['label'])), $parts['tag_id'], sprintf(__('%1$s recipients (%2$s)', 'popup-by-supsystic'), ucfirst($a['label']), $a['start_tag']), [
      'subject' => $this->fill($a['announce_subject'], $a),
      'body' => $this->fillMessage($a['announce_body'], $a),
      'html' => $this->messageToHtml($a['announce_body'], $a, $this->getEmailDesign($play['type'], 'campaign'), [], false),
      'button' => $a['link'] !== '' ? $this->designButton(__('Shop the sale', 'popup-by-supsystic'), $a['link'], $play['type']) : null,
      'after_html' => $this->mailSign($this->getEmailDesign($play['type'], 'campaign')),
    ]);
    if (empty($campaign['ok'])) {
      return $campaign;
    }
    return ['ok' => true, 'parts' => array_merge($parts, $built['parts'], $campaign['parts']), 'notes' => []];
  }

  protected function buildLaunch(array $play): array
  {
    $a = $play['answers'];
    if ($missing = $this->templateMissing($a)) {
      return $missing;
    }
    if (!$this->hasCampaigns()) {
      return $this->campaignsOffMessage();
    }
    $parts = ['tag_id' => $this->ensureTag($a['start_tag'])];
    $waitlist = !empty($this->getDesign($play['type'], (string) $a['design'])['has_form']);
    $built = $this->buildPopupWithForm([
      'type' => $play['type'],
      'design' => (string) $a['design'],
      'label' => $a['label'],
      'link' => $a['link'],
      'tag_ids' => [$parts['tag_id']],
      'owner_email' => '',
      // The waitlist template's own "You're on the waitlist" email goes out as it is
      'keep_contact_email' => true,
      'trigger' => $a['trigger'],
      'frequency' => $a['frequency'],
      // People already on the waitlist never see the waitlist popup again
      'audience' => $waitlist ? 'without_tags' : 'everyone',
      'audience_tags' => $waitlist ? [$parts['tag_id']] : [],
      'form_name' => sprintf(__('%s waitlist form', 'popup-by-supsystic'), ucfirst($a['label'])),
      'popup_name' => sprintf(__('%s launch popup', 'popup-by-supsystic'), ucfirst($a['label'])),
    ]);
    if (empty($built['ok'])) {
      return $built;
    }
    $campaign = $this->buildCampaignDraft($play, sprintf(__('%s launch email', 'popup-by-supsystic'), ucfirst($a['label'])), $parts['tag_id'], sprintf(__('%1$s waitlist (%2$s)', 'popup-by-supsystic'), ucfirst($a['label']), $a['start_tag']), [
      'subject' => $this->fill($a['launch_subject'], $a),
      'body' => $this->fill($a['launch_body'], $a),
      'html' => $this->messageToHtml($a['launch_body'], $a, $this->getEmailDesign($play['type'], 'campaign'), [], false),
      'button' => $a['link'] !== '' ? $this->designButton(__('See it now', 'popup-by-supsystic'), $a['link'], $play['type']) : null,
      'after_html' => $this->mailSign($this->getEmailDesign($play['type'], 'campaign')),
    ]);
    if (empty($campaign['ok'])) {
      return $campaign;
    }
    return ['ok' => true, 'parts' => array_merge($parts, $built['parts'], $campaign['parts']), 'notes' => []];
  }

  protected function buildFeedback(array $play): array
  {
    $a = $play['answers'];
    if ($missing = $this->templateMissing($a)) {
      return $missing;
    }
    $parts = ['tag_id' => $this->ensureTag('feedback')];
    $built = $this->buildPopupWithForm([
      'type' => $play['type'],
      'design' => (string) $a['design'],
      'label' => 'feedback',
      'tag_ids' => [$parts['tag_id']],
      'owner_email' => $a['owner_email'],
      'contact_on' => $a['thanks_on'],
      'contact_subject' => $a['thanks_subject'],
      'contact_body' => $this->fillMessage($a['thanks_body'], ['code' => $a['code']]),
      // CES 2.3.0: the reward code in its card with a button to the site (a message that names {code} keeps it inline)
      'contact_html' => $this->messageToHtml($a['thanks_body'], ['code' => $a['code']], $this->getEmailDesign($play['type'], 'contact'), (string) $a['code'] !== '' && strpos($a['thanks_body'], '{code}') === false ? [
        $this->mailOffer($this->getEmailDesign($play['type'], 'contact'), __('A THANK-YOU FROM US', 'popup-by-supsystic'), '', (string) $a['code'], __('Your code for the next order.', 'popup-by-supsystic')),
        $this->mailButton($this->getEmailDesign($play['type'], 'contact'), __('Use my code', 'popup-by-supsystic'), home_url('/'), true),
      ] : []),
      'trigger' => $a['trigger'],
      'frequency' => $a['frequency'],
      // Someone who has answered is not asked again
      'audience' => 'without_tags',
      'audience_tags' => [$parts['tag_id']],
      // CES 2.3.0: its Unsubscribe link stops what the form started; the tag stays (the survey stays away)
      'unsubscribe' => 'stop',
      'form_name' => __('Feedback form', 'popup-by-supsystic'),
      'popup_name' => __('Feedback popup', 'popup-by-supsystic'),
    ]);
    if (empty($built['ok'])) {
      return $built;
    }
    return ['ok' => true, 'parts' => array_merge($parts, $built['parts']), 'notes' => []];
  }

  // The newsletter's button in the colour of the play's email design
  protected function designButton(string $text, string $url, string $type): array
  {
    $design = $this->getEmailDesign($type, 'campaign');
    return !empty($design) ? $this->frameButton($design, $text, $url) : ['text' => $text, 'url' => $url];
  }

  /**
   * A newsletter draft to everyone with the tag (a list that follows the tag), in the play's campaign email
   * design. Nothing is sent: the owner sends it from Campaigns, as with "Re-engage old customers".
   */
  protected function buildCampaignDraft(array $play, string $name, int $tagId, string $listName, array $step): array
  {
    $ecaModel = $this->getEcaModel();
    if (!$ecaModel || !method_exists($ecaModel, 'createNewsletter')) {
      return $this->campaignsOffMessage();
    }
    $listId = $this->createTagList($listName, $tagId);
    $newsletterId = (int) $ecaModel->createNewsletter($name);
    if ($newsletterId <= 0) {
      return ['ok' => false, 'message' => __('The newsletter could not be created.', 'popup-by-supsystic')];
    }
    $steps = $ecaModel->getChainStep($newsletterId);
    $stepId = (int) ($steps[0]['id'] ?? 0);
    if ($stepId > 0) {
      $this->writeStep($ecaModel, $stepId, array_merge(['name' => __('Newsletter email', 'popup-by-supsystic'), 'days' => 0], $step), 0);
    }
    $design = $this->getEmailDesign((string) $play['type'], 'campaign');
    $this->applyChainTemplate($newsletterId, !empty($design['code']) ? $this->getEmailDesignId($design['code']) : 0);
    if ($listId !== '' && method_exists($ecaModel, 'setNewsletterList')) {
      $ecaModel->setNewsletterList($newsletterId, $listId);
    }
    return ['ok' => true, 'parts' => array_filter(['list_id' => $listId, 'newsletter_id' => $newsletterId])];
  }

  //=====================================
  //       BUILDING BLOCKS
  //=====================================

  protected function newKey(): string
  {
    return strtolower(wp_generate_password(11, false, false));
  }

  protected function getBlueprint(): array
  {
    $file = __DIR__ . '/blueprint-enquiries.json';
    $data = file_exists($file) ? json_decode((string) file_get_contents($file), true) : null;
    return is_array($data) ? $data : [];
  }

  // The PRO model when the add-on is active (its limits differ), otherwise the Free one
  protected function getEcaModel()
  {
    $module = $this->frame->getModule('ecaExt') ?: $this->frame->getModule('eca');
    return $module ? $module->getModel() : null;
  }

  protected function automationLimitMessage(): string
  {
    return __('The automation could not be created. Please try again.', 'popup-by-supsystic');
  }

  protected function ensureTag(string $slug): int
  {
    global $wpdb;
    $slug = sanitize_title($slug);
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_contact_tags WHERE slug = %s", $slug));
    if ($id > 0) {
      return $id;
    }
    $now = current_time('mysql');
    $wpdb->insert("{$wpdb->prefix}ppsgen_contact_tags", ['slug' => $slug, 'order_index' => 0, 'created_at' => $now, 'updated_at' => $now]);
    return (int) $wpdb->insert_id;
  }

  protected function createTagList(string $name, int $tagId): string
  {
    $contact = $this->frame->getModule('contact');
    if (!$contact || !method_exists($contact->getModel(), 'saveSavedContactList')) {
      return '';
    }
    $result = $contact->getModel()->saveSavedContactList($name, ['filter_dynamic_tag_titles[]' => [(string) $tagId]]);
    return !empty($result['ok']) ? (string) $result['id'] : '';
  }

  // [['slug' => 'first_name', 'placeholder' => ..., 'required' => 0], ...] with email always included
  protected function fieldPlan(array $answers, array $optional): array
  {
    $plan = [];
    if (!empty($answers['ask_name']) && isset($optional['name'])) {
      $plan[] = ['slug' => 'first_name', 'placeholder' => $optional['name'], 'required' => 0];
    }
    $plan[] = ['slug' => 'email', 'placeholder' => __('Email', 'popup-by-supsystic'), 'required' => 1];
    if (!empty($answers['ask_phone']) && isset($optional['phone'])) {
      $plan[] = ['slug' => 'phone', 'placeholder' => $optional['phone'], 'required' => 0];
    }
    if (!empty($answers['ask_message']) && isset($optional['message'])) {
      $plan[] = ['slug' => 'additional_info', 'placeholder' => $optional['message'], 'required' => 0];
    }
    return $plan;
  }

  protected function getContactFieldIds(): array
  {
    global $wpdb;
    $rows = $wpdb->get_results("SELECT slug, id, field_type FROM {$wpdb->prefix}ppsgen_contact_fields WHERE is_enabled = 1", ARRAY_A);
    $map = [];
    foreach ($rows ?: [] as $row) {
      $map[$row['slug']] = ['id' => (int) $row['id'], 'type' => (string) $row['field_type']];
    }
    return $map;
  }

  // Plays send with plain, neutral templates: "Simple letter" (with unsubscribe) for automations
  // and newsletters, "Simple notice" (no unsubscribe link) for form emails. Created once, then editable.
  protected function getDefaultEmailTemplateId(bool $withUnsubscribe = true): int
  {
    global $wpdb;
    $ecaModule = $this->frame->getModule('eca');
    if (!$ecaModule) {
      return 0;
    }
    $optionName = $withUnsubscribe ? 'plays_template_letter' : 'plays_template_notice';
    $store = $this->getStore();
    $id = (int) $store->getOption($optionName, 'plays', 0, 'dashboard');
    if ($id > 0 && $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_eca_templates WHERE id = %d", $id))) {
      return $id;
    }
    $design = (string) $wpdb->get_var("SELECT design FROM {$wpdb->prefix}ppsgen_eca_templates ORDER BY id ASC LIMIT 1");
    $now = current_time('mysql');
    $wpdb->insert("{$wpdb->prefix}ppsgen_eca_templates", [
      'name' => $withUnsubscribe ? __('Simple letter', 'popup-by-supsystic') : __('Simple notice', 'popup-by-supsystic'),
      'settings' => '[]',
      'design' => $design !== '' ? $design : '{}',
      'active' => 1,
      'created_at' => $now,
      'updated_at' => $now,
    ]);
    $id = (int) $wpdb->insert_id;
    if ($id <= 0) {
      return (int) $wpdb->get_var("SELECT id FROM {$wpdb->prefix}ppsgen_eca_templates WHERE active = 1 ORDER BY id ASC LIMIT 1");
    }
    $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    $fields = [];
    $rows = [
      ['type' => 'title', 'settings' => ['title_text' => esc_html($site), 'title_tag' => 'h3', 'text_align' => 'center', 'font_size' => '20', 'font_color' => '#222222', 'padding_top' => '20', 'padding_bottom' => '10']],
      ['type' => 'email_content', 'settings' => ['padding_top' => '10', 'padding_bottom' => '10', 'padding_left' => '20', 'padding_right' => '20']],
    ];
    if ($withUnsubscribe) {
      $rows[] = ['type' => 'unsubscribe', 'settings' => ['unsubscribe_text' => __('Unsubscribe', 'popup-by-supsystic'), 'text_align' => 'center', 'font_size' => '12', 'font_color' => '#888888', 'padding_top' => '16', 'padding_bottom' => '16']];
    }
    foreach ($rows as $index => $row) {
      $rowKey = $this->newKey();
      $columnKey = $this->newKey();
      $elementKey = $this->newKey();
      $fields[$rowKey] = ['field_key' => $rowKey, 'field_type' => 'row', 'parent_key' => '', 'order_index' => (string) ($index + 1), 'width_select' => 'manual', 'width' => '100', 'width_unit' => '%'];
      $fields[$columnKey] = ['field_key' => $columnKey, 'field_type' => 'column', 'parent_key' => $rowKey, 'order_index' => '1', 'width_select' => 'manual', 'width' => '100', 'width_unit' => '%'];
      $fields[$elementKey] = array_merge(['field_key' => $elementKey, 'field_type' => $row['type'], 'parent_key' => $columnKey, 'order_index' => '1'], $row['settings']);
    }
    $ecaModule->getModel()->saveTemplateFields($id, $fields);
    $store->updateOption($optionName, 'plays', $id, 0, 'dashboard', 'json');
    return $id;
  }

  protected function textToHtml(string $text): string
  {
    $paragraphs = preg_split("/\n{2,}/", trim($text));
    $html = '';
    foreach ($paragraphs as $paragraph) {
      $html .= '<p>' . nl2br(esc_html(trim($paragraph))) . '</p>';
    }
    return $html;
  }

  /**
   * CES 2.3.0: a play's message laid out like the FREE email designs show it.
   * - The first line "Hi …," is the greeting, in bold.
   * - A paragraph that is only {details} becomes the booking card (the day and time from the form).
   * - {code} becomes a dashed code box (messages written before the code had its own card).
   * - A paragraph whose placeholder has no answer is left out.
   * Then come the play's blocks ($after: a code card, a button, steps…) and the sign-off "Thanks, / The {site} team",
   * unless the message already ends with one or $sign is false (the sign-off then goes after the step's button).
   */
  protected function messageToHtml(string $text, array $values, array $frame = [], array $after = [], bool $sign = true): string
  {
    // Answers typed in the browser arrive with Windows line breaks
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $c = $this->mailColours($frame);
    $code = (string) ($values['code'] ?? '');
    $html = '';
    $first = true;
    $signed = false;
    foreach (preg_split("/\n{2,}/", trim($text)) as $paragraph) {
      $paragraph = trim($paragraph);
      if ($paragraph === '') {
        continue;
      }
      $isFirst = $first;
      $first = false;
      if ($paragraph === '{details}') {
        $label = 'margin:0;font-size:12px;line-height:18px;font-weight:bold;letter-spacing:2px;color:' . esc_attr($c['accent']) . ';';
        $value = 'margin:2px 0 0;font-size:20px;line-height:28px;font-weight:bold;color:' . esc_attr($c['ink']) . ';';
        $html .= '<table role="presentation" width="100%" style="width:100%;border-collapse:separate;margin:4px 0 20px;"><tr><td style="padding:16px 20px;background:' . esc_attr($c['tint']) . ';border-left:4px solid ' . esc_attr($c['accent']) . ';border-radius:10px;">'
          . '<p style="' . $label . '">' . esc_html__('DATE', 'popup-by-supsystic') . '</p><p style="' . $value . '">[form_preferred_date]</p>'
          . '<div style="height:12px;line-height:12px;font-size:12px;">&nbsp;</div>'
          . '<p style="' . $label . '">' . esc_html__('TIME', 'popup-by-supsystic') . '</p><p style="' . $value . '">[form_preferred_time]</p>'
          . '</td></tr></table>';
        continue;
      }
      foreach ($values as $key => $answer) {
        if (!is_array($answer) && (string) $answer === '' && strpos($paragraph, '{' . $key . '}') !== false) {
          continue 2;
        }
      }
      if ($code !== '' && strpos($paragraph, '{code}') !== false) {
        [$before, $after2] = explode('{code}', $paragraph, 2);
        $html .= trim($before) !== '' ? $this->mailText($this->fill($before, $values)) : '';
        $html .= '<table role="presentation" style="border-collapse:separate;margin:4px 0 20px;"><tr><td style="padding:14px 26px;border:2px dashed currentColor;border-radius:12px;font-size:26px;font-weight:bold;letter-spacing:4px;">' . esc_html($code) . '</td></tr></table>';
        $html .= trim($after2, " \t\n\r.") !== '' ? $this->mailText($this->fill($after2, $values)) : '';
        continue;
      }
      // "Hi [first_name]," on its own line: the greeting
      if ($isFirst && preg_match('/^(hi|hello|hey|dear)\b[^\n]{0,80},$/iu', $paragraph)) {
        $html .= '<p style="margin:0 0 14px;font-size:18px;line-height:26px;font-weight:bold;color:' . esc_attr($c['ink']) . ';">' . esc_html($this->fill($paragraph, $values)) . '</p>';
        continue;
      }
      // A sign-off already in the message ("The Brightfold team", saved before 2.3.0): no second one
      if (preg_match('/^(?:(?:thanks|thank you|best|best regards|cheers|regards)[,!.]?\s*)?the\s.{1,80}\steam[.!]?$/isu', $paragraph)) {
        $signed = true;
      }
      $html .= $this->mailText($this->fill($paragraph, $values));
    }
    $html .= implode('', $after);
    if ($sign && !$signed) {
      $html .= $this->mailSign($frame);
    }
    return $html;
  }

  //=====================================
  //       EMAIL BLOCKS (CES 2.3.0)
  //=====================================
  // The blocks of the Plays emails, in the colours of the play's email design. Inline styles and tables only
  // (email clients); a long code wraps, it never scrolls sideways.

  protected function mailColours(array $frame): array
  {
    return [
      'accent' => (string) ($frame['accent'] ?? '#0f766e'),
      'tint' => (string) ($frame['tint'] ?? '#f1f5f9'),
      'ink' => (string) ($frame['ink'] ?? '#0b2e2a'),
      'text' => (string) ($frame['text'] ?? '#334155'),
    ];
  }

  protected function mailText(string $text): string
  {
    return '<p style="margin:0 0 16px;">' . nl2br(esc_html(trim($text))) . '</p>';
  }

  // Thanks, / The {site} team
  protected function mailSign(array $frame): string
  {
    $c = $this->mailColours($frame);
    $site = trim(wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES));
    return '<p style="margin:8px 0 0;">' . esc_html__('Thanks,', 'popup-by-supsystic')
      . ($site !== '' ? '<br><strong style="color:' . esc_attr($c['ink']) . ';">' . esc_html(sprintf(__('The %s team', 'popup-by-supsystic'), $site)) . '</strong>' : '')
      . '</p>';
  }

  // A code card: kicker, optional headline, the code in a dashed box, optional note
  protected function mailOffer(array $frame, string $kicker, string $headline, string $code, string $note): string
  {
    $c = $this->mailColours($frame);
    return '<table role="presentation" width="100%" style="width:100%;border-collapse:separate;margin:6px 0 22px;"><tr>'
      . '<td style="padding:24px 20px 22px;background:' . esc_attr($c['tint']) . ';border-radius:14px;text-align:center;">'
      . '<p style="margin:0;font-size:12px;line-height:18px;font-weight:bold;letter-spacing:2px;color:' . esc_attr($c['accent']) . ';">' . esc_html($kicker) . '</p>'
      . ($headline !== '' ? '<p style="margin:6px 0 16px;font-size:24px;line-height:30px;font-weight:bold;color:' . esc_attr($c['ink']) . ';">' . esc_html($headline) . '</p>' : '<div style="height:12px;line-height:12px;font-size:12px;">&nbsp;</div>')
      . '<table role="presentation" align="center" style="margin:0 auto;border-collapse:separate;"><tr><td style="padding:12px 20px;background:#ffffff;border:2px dashed ' . esc_attr($c['accent']) . ';border-radius:10px;font-size:24px;line-height:30px;font-weight:bold;letter-spacing:3px;word-break:break-all;color:' . esc_attr($c['ink']) . ';">' . esc_html($code) . '</td></tr></table>'
      . ($note !== '' ? '<p style="margin:14px 0 0;font-size:14px;line-height:20px;color:' . esc_attr($c['text']) . ';">' . esc_html($note) . '</p>' : '')
      . '</td></tr></table>';
  }

  // A button in the design's colour, as wide as its text (the step's own button element is always full width)
  protected function mailButton(array $frame, string $text, string $url, bool $center = false): string
  {
    $c = $this->mailColours($frame);
    return '<table role="presentation"' . ($center ? ' align="center"' : '') . ' style="border-collapse:separate;margin:' . ($center ? '0 auto 24px' : '4px 0 24px') . ';"><tr>'
      . '<td style="background:' . esc_attr($c['accent']) . ';border-radius:10px;"><a href="' . esc_url($url) . '" target="_blank" style="display:inline-block;padding:14px 30px;font-size:16px;line-height:20px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:10px;">' . esc_html($text) . '</a></td></tr></table>';
  }

  // Numbered steps ("What happens next")
  protected function mailSteps(array $frame, string $title, array $items): string
  {
    $c = $this->mailColours($frame);
    $rows = '';
    foreach (array_values($items) as $i => $item) {
      $rows .= '<tr><td width="34" style="width:34px;padding:8px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:' . esc_attr($c['accent']) . ';color:#ffffff;font-size:13px;font-weight:bold;text-align:center;">' . ($i + 1) . '</div></td>'
        . '<td style="padding:10px 0 8px 6px;font-size:15px;line-height:22px;color:' . esc_attr($c['ink']) . ';">' . esc_html($item) . '</td></tr>';
    }
    return '<table role="presentation" width="100%" style="width:100%;border-collapse:separate;margin:4px 0 22px;"><tr><td style="padding:18px 20px 12px;background:' . esc_attr($c['tint']) . ';border-radius:14px;">'
      . '<p style="margin:0 0 4px;font-size:12px;line-height:18px;font-weight:bold;letter-spacing:2px;color:' . esc_attr($c['accent']) . ';">' . esc_html($title) . '</p>'
      . '<table role="presentation" width="100%" style="width:100%;border-collapse:collapse;">' . $rows . '</table></td></tr></table>';
  }

  // A list with ticks ("In your inbox")
  protected function mailTicks(array $frame, string $title, array $items): string
  {
    $c = $this->mailColours($frame);
    $rows = '';
    foreach ($items as $item) {
      $rows .= '<tr><td width="28" style="width:28px;padding:6px 0;vertical-align:top;font-size:16px;line-height:22px;font-weight:bold;color:' . esc_attr($c['accent']) . ';">&#10003;</td>'
        . '<td style="padding:6px 0;font-size:15px;line-height:22px;color:' . esc_attr($c['ink']) . ';">' . esc_html($item) . '</td></tr>';
    }
    return '<table role="presentation" width="100%" style="width:100%;border-collapse:separate;margin:4px 0 22px;"><tr><td style="padding:18px 20px 14px;background:' . esc_attr($c['tint']) . ';border-radius:14px;">'
      . '<p style="margin:0 0 6px;font-size:12px;line-height:18px;font-weight:bold;letter-spacing:2px;color:' . esc_attr($c['accent']) . ';">' . esc_html($title) . '</p>'
      . '<table role="presentation" width="100%" style="width:100%;border-collapse:collapse;">' . $rows . '</table></td></tr></table>';
  }

  // "Still have a question? Reply to this email…" with a bar on the left
  protected function mailReply(array $frame, string $lead, string $text): string
  {
    $c = $this->mailColours($frame);
    return '<table role="presentation" width="100%" style="width:100%;border-collapse:separate;margin:4px 0 22px;"><tr><td style="padding:16px 20px;background:' . esc_attr($c['tint']) . ';border-left:4px solid ' . esc_attr($c['accent']) . ';border-radius:10px;font-size:15px;line-height:22px;color:' . esc_attr($c['ink']) . ';">'
      . '<strong>' . esc_html($lead) . '</strong> ' . esc_html($text) . '</td></tr></table>';
  }

  protected function mailStars(): string
  {
    return '<p style="margin:2px 0 18px;font-size:30px;line-height:34px;letter-spacing:6px;color:#f59e0b;">&#9733;&#9733;&#9733;&#9733;&#9733;</p>';
  }

  // "In your inbox: tips / news first / member-only offers" and "No spam — unsubscribe any time."
  protected function mailWelcomeBlocks(array $frame): array
  {
    return [
      $this->mailTicks($frame, __('IN YOUR INBOX', 'popup-by-supsystic'), [__('Useful tips and ideas', 'popup-by-supsystic'), __('Our news before anyone else', 'popup-by-supsystic'), __('Member-only offers', 'popup-by-supsystic')]),
      $this->mailText(__('No spam — unsubscribe any time.', 'popup-by-supsystic')),
    ];
  }

  protected function visitSiteText(): string
  {
    $site = trim(wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES));
    return $site !== '' ? sprintf(__('Visit %s', 'popup-by-supsystic'), $site) : __('Visit our website', 'popup-by-supsystic');
  }

  // An automation step's button in the design's colour
  protected function frameButton(array $frame, string $text, string $url, string $align = 'center'): array
  {
    return ['text' => $text, 'url' => $url, 'background' => $this->mailColours($frame)['accent'], 'radius' => '10', 'align' => $align];
  }

  // A popup (optional) with a heading, a line of text and a form; the form tags contacts and sends the emails
  protected function buildPopupWithForm(array $o): array
  {
    global $wpdb;
    if (($o['design'] ?? '') !== '') {
      return $this->buildFromTemplate($o);
    }
    $blueprint = $this->getBlueprint();
    if (empty($blueprint)) {
      return ['ok' => false, 'message' => __('The play blueprint is missing. Please reinstall the plugin.', 'popup-by-supsystic')];
    }
    $templateModule = $this->frame->getModule('template');
    if (!$templateModule) {
      return ['ok' => false, 'message' => __('Templates are switched off in Settings › Features.', 'popup-by-supsystic')];
    }
    $cfMap = $this->getContactFieldIds();
    $formFields = [];
    $order = 1;
    foreach ($o['fields'] as $plan) {
      if (!isset($cfMap[$plan['slug']])) {
        continue;
      }
      $key = $this->newKey();
      $cf = $cfMap[$plan['slug']];
      $field = array_merge($blueprint['form']['field_prototype'], [
        'field_key' => $key,
        'field_type' => $cf['type'],
        'field_id' => (string) $cf['id'],
        'field_slug' => $plan['slug'],
        'order_index' => (string) $order,
        'required' => (string) $plan['required'],
        'placeholder' => $plan['placeholder'],
        'hide_label' => '1',
        'icon_class' => $plan['slug'] === 'email' ? ($blueprint['form']['field_prototype']['icon_class'] ?? '') : '',
        'icon_position' => $plan['slug'] === 'email' ? ($blueprint['form']['field_prototype']['icon_position'] ?? '') : '',
      ]);
      $formFields[] = ['fkey' => $key, 'cf_id' => $cf['id'], 'settings' => wp_json_encode($field), 'options' => '[]', 'order_index' => $order];
      $order++;
    }
    $submitKey = $this->newKey();
    $submit = array_merge($blueprint['form']['submit_prototype'], ['field_key' => $submitKey, 'order_index' => (string) $order, 'submit_text' => $o['submit']]);
    $formFields[] = ['fkey' => $submitKey, 'cf_id' => 0, 'settings' => wp_json_encode($submit), 'options' => '[]', 'order_index' => $order];

    $ownerEmail = (string) ($o['owner_email'] ?? '');
    $formSettings = array_merge($blueprint['form']['settings'], [
      'form_logic' => 'add_submit',
      'form_logic_email_field' => 'email',
      'form_logic_update_fields' => ['email'],
      'contact_email_confirmation' => '0',
      'contact_handle_signup' => '0',
      'specific_tags' => array_map('strval', $o['tag_ids']),
      'send_admin' => $ownerEmail !== '' ? '1' : '0',
      'send_admin_email' => $ownerEmail,
      'send_admin_subject' => (string) ($o['owner_subject'] ?? ''),
      'html_send_admin_text' => '<p>' . esc_html__('New submission from your website.', 'popup-by-supsystic') . '</p>'
        . '<p>' . esc_html__('Name', 'popup-by-supsystic') . ': [first_name]<br>' . esc_html__('Email', 'popup-by-supsystic') . ': [email]<br>' . esc_html__('Phone', 'popup-by-supsystic') . ': [phone]</p>'
        . '<p>[additional_info]</p>',
      'send_contact' => !empty($o['contact_on']) ? '1' : '0',
      'send_contact_email_field' => 'email',
      'send_contact_subject' => (string) $o['contact_subject'],
      'html_send_contact_text' => $this->textToHtml((string) $o['contact_body']),
      'html_success_msg' => '<p style="text-align: center;">' . esc_html($o['success']) . '</p>',
      'template_id' => (string) $this->getDefaultEmailTemplateId(false),
      'redirect_link' => '',
    ]);
    $template = [
      'form' => ['form_type' => 'create_contact', 'settings' => wp_json_encode($formSettings), 'design' => wp_json_encode($blueprint['form']['design'])],
      'form_fields' => $formFields,
    ];

    if (($o['trigger'] ?? 'none') !== 'none') {
      $trigger = $o['trigger'];
      $popupSettings = array_merge($blueprint['popup']['settings'], [
        'show_on' => $trigger === 'scroll' ? 'scroll_window' : ($trigger === 'exit' ? 'on_exit' : 'page_load'),
        'show_on_page_load_delay' => $trigger === 'delay' ? '8' : '',
        'show_on_scroll_window_perc_scroll' => $trigger === 'scroll' ? '50' : '0',
        'show_pages' => 'all',
        'show_to' => 'everyone',
        'count_times_num' => '1',
        'count_times_mes' => $o['frequency'] ?? 'week',
        'close_on' => 'user_close',
        // Who sees it (see visitor.php)
        'audience' => $o['audience'] ?? 'everyone',
        'audience_tags' => array_map('strval', (array) ($o['audience_tags'] ?? [])),
      ]);
      $rootKey = $this->newKey();
      $popupFields = [];
      foreach ($blueprint['popup']['elements'] as $element) {
        $key = $element['field_key'] === 'root' ? $rootKey : $this->newKey();
        $element['field_key'] = $key;
        $element['parent_key'] = $element['parent_key'] === 'root' ? $rootKey : '';
        if ($element['field_type'] === 'title') {
          $element['title_text'] = $o['title'];
        } elseif ($element['field_type'] === 'textarea') {
          $element['html_textarea_content'] = $o['text'] !== '' ? '<p style="text-align: center;">' . esc_html($o['text']) . '</p>' : '';
        } elseif ($element['field_type'] === 'form') {
          // installTemplate swaps a non-empty form_id for the new form's id
          $element['form_id'] = '1';
        }
        $popupFields[] = ['fkey' => $key, 'parent_key' => $element['parent_key'], 'type' => $element['field_type'], 'settings' => wp_json_encode($element), 'order_index' => (int) $element['order_index']];
      }
      $template['popup'] = ['settings' => wp_json_encode($popupSettings), 'design' => wp_json_encode($blueprint['popup']['design'])];
      $template['popup_fields'] = $popupFields;
    }

    $formName = $o['form_name'] ?? sprintf(__('%s form', 'popup-by-supsystic'), ucfirst($o['label']));
    $installed = $templateModule->getModel()->installTemplate($template, $formName);
    if (empty($installed['form_id'])) {
      return ['ok' => false, 'message' => __('The form could not be created.', 'popup-by-supsystic')];
    }
    $parts = ['form_id' => (int) $installed['form_id']];
    // installTemplate links only the standard name/email/phone fields; link the message field too
    if (isset($cfMap['additional_info'])) {
      $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->prefix}ppsgen_form_fields SET cf_id = %d WHERE form_id = %d AND settings LIKE %s",
        $cfMap['additional_info']['id'],
        $parts['form_id'],
        '%"field_slug":"additional_info"%'
      ));
    }
    if (!empty($installed['popup_id'])) {
      $parts['popup_id'] = (int) $installed['popup_id'];
      $popupName = $o['popup_name'] ?? sprintf(__('%s popup', 'popup-by-supsystic'), ucfirst($o['label']));
      $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['name' => $popupName, 'active' => 0], ['id' => $parts['popup_id']]);
    }
    return ['ok' => true, 'parts' => $parts];
  }

  /**
   * CES 2.3.0: the play's FREE template, installed as it is (what the user picked is what they get): the popup with
   * its form, or the standalone form when the play shows no popup. The play's choices go on top: names, when it
   * shows, tags, who is told, and the visitor's email in the play's email design. The offer code on the template
   * becomes the play's code.
   */
  protected function buildFromTemplate(array $o): array
  {
    global $wpdb;
    $templateModule = $this->frame->getModule('template');
    if (!$templateModule) {
      return ['ok' => false, 'message' => __('Templates are switched off in Settings › Features.', 'popup-by-supsystic')];
    }
    $design = $this->getDesign((string) ($o['type'] ?? ''), (string) $o['design']);
    if (empty($design)) {
      return ['ok' => false, 'message' => __('The template for this play is missing. Please reinstall the plugin.', 'popup-by-supsystic')];
    }
    // A design without a form (a sale banner) is always the popup
    $hasForm = !empty($design['has_form']);
    $withPopup = !$hasForm || ($o['trigger'] ?? 'none') !== 'none';
    $templateCode = $withPopup ? $design['popup'] : $design['form'];
    $package = TemplatePackagePpsgen::readLocal($templateCode);
    if (is_wp_error($package)) {
      return ['ok' => false, 'message' => $package->get_error_message()];
    }
    $package = TemplatePackagePpsgen::placeholders($package);
    if (!empty($design['code']) && ($o['code'] ?? '') !== '' && $o['code'] !== $design['code']) {
      $package = $this->replaceInPackage($package, (string) $design['code'], (string) $o['code']);
    }
    // The popup's link buttons go to the page the owner gave ("Shop the sale" → their sale page)
    if (!empty($o['link'])) {
      $package = $this->setPopupLink($package, (string) $o['link']);
    }

    if ($hasForm && !empty($package['form'])) {
      $formSettings = json_decode((string) ($package['form']['settings'] ?? '{}'), true);
      $formSettings = is_array($formSettings) ? $formSettings : [];
      $ownerEmail = (string) ($o['owner_email'] ?? '');
      $formSettings = array_merge($formSettings, [
        'form_logic' => 'add_submit',
        'form_logic_email_field' => 'email',
        'contact_email_confirmation' => '0',
        'contact_handle_signup' => '0',
        'specific_tags' => array_map('strval', (array) ($o['tag_ids'] ?? [])),
        'send_admin' => $ownerEmail !== '' ? '1' : '0',
        'send_admin_email' => $ownerEmail,
      ]);
      if (empty($o['keep_contact_email'])) {
        $frame = $this->getEmailDesign((string) $o['type'], 'contact');
        $contactHtml = isset($o['contact_html']) ? (string) $o['contact_html'] : $this->textToHtml((string) $o['contact_body']);
        $contactSubject = (string) $o['contact_subject'];
        // CES 2.3.0: "Hi [first_name]," greets them by the name they typed or the one their contact already has,
        // else "Hi there," (filled when the email goes out)
        $contactHtml = (string) preg_replace('/\b(Hi|Hello|Hey|Dear)(\s+)\[first_name\]/i', '$1$2{{contact.first_name|there}}', $contactHtml);
        if (empty($design['has_name'])) {
          $contactHtml = $this->withoutName($contactHtml);
          $contactSubject = $this->withoutName($contactSubject);
        }
        $formSettings = array_merge($formSettings, [
          'send_contact' => !empty($o['contact_on']) ? '1' : '0',
          'send_contact_email_field' => 'email',
          'send_contact_subject' => $contactSubject,
          // The visitor's email: the play's message inside the play's email design, written out in full (the form
          // sends its alert to you in the template's own design, so the form keeps template_id as it is)
          'html_send_contact_text' => $this->renderEmailDesign($frame['code'] ?? '', $contactHtml, !empty($o['unsubscribe'])),
          // CES 2.3.0: 'tags' / 'stop' = the email's Unsubscribe link works for this form (FormUnsubscribePpsgen)
          'contact_unsubscribe' => in_array($o['unsubscribe'] ?? '', ['tags', 'stop'], true) ? $o['unsubscribe'] : '',
        ]);
      }
      if (empty($formSettings['form_logic_update_fields'])) {
        $formSettings['form_logic_update_fields'] = ['email'];
      }
      if (!empty($o['owner_subject'])) {
        $formSettings['send_admin_subject'] = (string) $o['owner_subject'];
      }
      // CES 2.3.0: a returning contact's new date / time is applied only after they confirm it by email
      if (!empty($o['rebook_fields'])) {
        $formSettings['rebook_confirm_fields'] = array_values(array_map('strval', (array) $o['rebook_fields']));
        $formSettings['rebook_confirm_subject'] = __('Confirm your new time', 'popup-by-supsystic');
        // the new day and time in the booking card, a button to confirm, and what happens if they don't
        $frame = $this->getEmailDesign((string) $o['type'], 'contact');
        $accent = (string) ($frame['accent'] ?? '#0f766e');
        $rebookHtml = $this->messageToHtml(__("Hi [first_name],\n\nYou asked to change your booking. Your new time:\n\n{details}", 'popup-by-supsystic'), [], $frame, [], false)
          . '<p style="margin:6px 0 22px;text-align:center;"><a href="[activation_link]" style="display:inline-block;padding:13px 26px;border-radius:8px;background:' . esc_attr($accent) . ';color:#ffffff;font-weight:bold;text-decoration:none;">' . esc_html__('Confirm my new time', 'popup-by-supsystic') . '</a></p>'
          . $this->messageToHtml(__("If you didn't ask for this, just ignore this email: nothing changes.", 'popup-by-supsystic'), [], $frame);
        $rebookHtml = '<div style="max-width:560px;margin:0 auto;padding:8px 4px;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;font-size:16px;line-height:1.55;color:#1f2937;">' . $rebookHtml . '</div>';
        $formSettings['html_rebook_confirm_text'] = empty($design['has_name']) ? $this->withoutName($rebookHtml) : $rebookHtml;
      }
      $package['form']['settings'] = wp_json_encode($formSettings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    if ($withPopup && !empty($package['popup'])) {
      $trigger = $o['trigger'];
      $popupSettings = json_decode((string) ($package['popup']['settings'] ?? '{}'), true);
      $popupSettings = array_merge(is_array($popupSettings) ? $popupSettings : [], [
        'show_on' => $trigger === 'scroll' ? 'scroll_window' : ($trigger === 'exit' ? 'on_exit' : 'page_load'),
        'show_on_page_load_delay' => $trigger === 'delay' ? '8' : '',
        'show_on_scroll_window_perc_scroll' => $trigger === 'scroll' ? '50' : '0',
        'show_pages' => 'all',
        'show_to' => 'everyone',
        'count_times_num' => '1',
        'count_times_mes' => $o['frequency'] ?? 'week',
        'audience' => $o['audience'] ?? 'everyone',
        'audience_tags' => array_map('strval', (array) ($o['audience_tags'] ?? [])),
      ]);
      $package['popup']['settings'] = wp_json_encode($popupSettings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    $formName = $o['form_name'] ?? sprintf(__('%s form', 'popup-by-supsystic'), ucfirst($o['label']));
    $popupName = $o['popup_name'] ?? sprintf(__('%s popup', 'popup-by-supsystic'), ucfirst($o['label']));
    $installed = $templateModule->getModel()->installTemplate($package, $hasForm ? $formName : $popupName);
    if ($hasForm && empty($installed['form_id'])) {
      return ['ok' => false, 'message' => __('The form could not be created.', 'popup-by-supsystic')];
    }
    if (!$hasForm && empty($installed['popup_id'])) {
      return ['ok' => false, 'message' => __('The popup could not be created.', 'popup-by-supsystic')];
    }
    $parts = [];
    if ($hasForm) {
      $parts['form_id'] = (int) $installed['form_id'];
      // Form and popup lists show the template's picture until their live thumbnails load
      $forms = get_option('ppsgen_form_templates', []);
      $forms = is_array($forms) ? $forms : [];
      $forms[$parts['form_id']] = $withPopup ? $design['form'] : $templateCode;
      update_option('ppsgen_form_templates', $forms, false);
    }
    if (!empty($installed['popup_id'])) {
      $parts['popup_id'] = (int) $installed['popup_id'];
      $popupName = $o['popup_name'] ?? sprintf(__('%s popup', 'popup-by-supsystic'), ucfirst($o['label']));
      $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['name' => $popupName, 'active' => 0], ['id' => $parts['popup_id']]);
      $popups = get_option('ppsgen_popup_templates', []);
      $popups = is_array($popups) ? $popups : [];
      $popups[$parts['popup_id']] = $templateCode;
      update_option('ppsgen_popup_templates', $popups, false);
    }
    return ['ok' => true, 'parts' => $parts];
  }

  // Every text of the package (popup, form, emails) with one string swapped, e.g. the template's offer code
  protected function replaceInPackage(array $package, string $from, string $to): array
  {
    array_walk_recursive($package, function (&$value) use ($from, $to) {
      if (is_string($value) && strpos($value, $from) !== false) {
        // Settings are JSON strings: the new text goes in JSON-escaped
        $value = str_replace($from, trim((string) wp_json_encode($to, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), '"'), $value);
      }
    });
    return $package;
  }

  // The popup's link buttons (the template's own "/sale/" and the like) point to $url
  protected function setPopupLink(array $package, string $url): array
  {
    foreach ((array) ($package['popup_fields'] ?? []) as $index => $field) {
      if (($field['type'] ?? '') !== 'button') {
        continue;
      }
      $settings = json_decode((string) ($field['settings'] ?? '{}'), true);
      if (!is_array($settings) || empty($settings['button_url'])) {
        continue;
      }
      $settings['button_url'] = $url;
      $package['popup_fields'][$index]['settings'] = wp_json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    return $package;
  }

  // The automation's email design for a play built from templates (0 = plain, as before 2.3.0)
  protected function chainFrameId(array $play): int
  {
    if ((string) ($play['answers']['design'] ?? '') === '') {
      return 0;
    }
    $design = $this->getEmailDesign((string) $play['type'], 'chain');
    return !empty($design['code']) ? $this->getEmailDesignId($design['code']) : 0;
  }

  /**
   * The play's email design (FREE package email_free_*) as an email template of this site: installed once under
   * its catalogue name, then reused (and editable in Campaigns › Email templates like any other).
   */
  public function getEmailDesignId(string $code): int
  {
    global $wpdb;
    if ($code === '' || !$this->frame->getModule('eca') || !$this->frame->getModule('template')) {
      return 0;
    }
    $store = $this->getStore();
    $map = $store->getOption('plays_email_designs', 'plays', 0, 'dashboard');
    $map = is_array($map) ? $map : [];
    $id = (int) ($map[$code] ?? 0);
    if ($id > 0 && $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}ppsgen_eca_templates WHERE id = %d", $id))) {
      return $id;
    }
    $package = TemplatePackagePpsgen::readLocal($code);
    if (is_wp_error($package)) {
      return 0;
    }
    $installed = $this->frame->getModule('template')->getModel()->installTemplate(TemplatePackagePpsgen::placeholders($package), $this->getTemplateIndex()[$code]['name'] ?? $code);
    $id = (int) ($installed['email_template_id'] ?? 0);
    if ($id > 0) {
      $map[$code] = $id;
      $store->updateOption('plays_email_designs', 'plays', $map, 0, 'dashboard', 'json');
    }
    return $id;
  }

  // The message inside the email design, as full HTML for a form's email. No unsubscribe link (it is a reply),
  // unless $unsubscribe: a marketing email whose form has its own Unsubscribe link (offer, email list, feedback)
  protected function renderEmailDesign(string $code, string $bodyHtml, bool $unsubscribe = false): string
  {
    $id = $this->getEmailDesignId($code);
    $eca = $this->frame->getModule('eca');
    if ($id <= 0 || !$eca) {
      return $bodyHtml;
    }
    $model = $eca->getModel();
    $template = $model->getTemplateById($id);
    if (empty($template)) {
      return $bodyHtml;
    }
    $template['settings'] = $model->_prepareValueFromStore($template['settings'], 'json');
    $template['design'] = $model->_prepareValueFromStore($template['design'], 'json');
    $fields = [];
    foreach ((array) $model->getTemplateFields($id) as $field) {
      $settings = (array) ($field['settings'] ?? []);
      if (!$unsubscribe && ($settings['field_type'] ?? ($field['type'] ?? '')) === 'unsubscribe') {
        continue;
      }
      $fields[$field['fkey']] = $settings;
    }
    $template['fields'] = $fields;
    $html = $eca->getView()->renderTemplateByData(['template' => $template]);
    return is_string($html) && strpos($html, '[email_content]') !== false ? str_replace('[email_content]', $bodyHtml, $html) : $bodyHtml;
  }

  // An automation (switched off) that starts when a contact gets one of the tags; stops for the stop tag
  protected function buildAutomation(string $name, array $tagIds, array $steps, int $stopTagId, int $designId = 0): array
  {
    global $wpdb;
    $ecaModel = $this->getEcaModel();
    if (!$ecaModel) {
      return ['chain_id' => 0, 'notes' => []];
    }
    // The Free automation limit applies: a second play with an automation meets the gateway
    if (!$ecaModel->canCreateChain()) {
      return ['chain_id' => 0, 'notes' => ['automation_limit']];
    }
    $chainId = (int) $ecaModel->createChain($name);
    if ($chainId <= 0) {
      return ['chain_id' => 0, 'notes' => []];
    }
    $templateId = $designId > 0 ? $designId : $this->getDefaultEmailTemplateId();
    $chainSettings = [
      'name' => $name,
      'active' => 0,
      'template_id' => $templateId,
      'entry_tag_yes' => array_map('strval', $tagIds),
      'entry_tag_yes_condition' => 'or',
    ];
    $wpdb->update("{$wpdb->prefix}ppsgen_eca_chains", [
      'settings' => $ecaModel->_prepareValueToStore($chainSettings, 'json'),
      'template_id' => $templateId > 0 ? $templateId : 1,
      'active' => 0,
    ], ['id' => $chainId]);
    $notes = [];
    foreach ($steps as $index => $step) {
      // Free allows a few email steps in total; extra steps meet the same gateway
      if ($index > 0 && !$ecaModel->canCreateChainStep()) {
        $notes[] = 'step_limit';
        break;
      }
      $stepId = (int) $ecaModel->addNewChainStep($chainId, sprintf(__('Email %d', 'popup-by-supsystic'), $index + 1));
      if ($stepId > 0) {
        $this->writeStep($ecaModel, $stepId, array_merge(['name' => sprintf(__('Email %d', 'popup-by-supsystic'), $index + 1)], $step), $stopTagId);
      }
    }
    return ['chain_id' => $chainId, 'notes' => $notes];
  }

  // One email step: subject, delay, optional stop tag, and the content as row › column › text (› button)
  protected function writeStep($ecaModel, int $stepId, array $step, int $stopTagId): void
  {
    $options = [
      'name' => $step['name'],
      'active' => 1,
      'email_subject' => $step['subject'],
      'delay_unit' => 'days',
      'delay_time' => (int) $step['days'],
    ];
    // a step that waits for a date in a contact field (CES 2.3.0: the appointment reminder)
    if (!empty($step['delay']) && is_array($step['delay'])) {
      $options = array_merge($options, $step['delay']);
    }
    if ($stopTagId > 0) {
      $options['tag_not'] = [(string) $stopTagId];
      $options['tag_not_condition'] = 'or';
      $options['on_false_condition'] = 'exit';
    }
    $ecaModel->saveChainStepOptions($stepId, ['chain' => ['step_options' => $options]]);
    $rowKey = $this->newKey();
    $columnKey = $this->newKey();
    $textKey = $this->newKey();
    $fields = [
      $rowKey => ['field_key' => $rowKey, 'field_type' => 'row', 'parent_key' => '', 'order_index' => '1', 'width_select' => 'manual', 'width' => '100', 'width_unit' => '%'],
      $columnKey => ['field_key' => $columnKey, 'field_type' => 'column', 'parent_key' => $rowKey, 'order_index' => '1', 'width_select' => 'manual', 'width' => '100', 'width_unit' => '%'],
      $textKey => ['field_key' => $textKey, 'field_type' => 'textarea', 'parent_key' => $columnKey, 'order_index' => '1', 'html_textarea_content' => isset($step['html']) ? (string) $step['html'] : $this->textToHtml($step['body'])],
    ];
    if (!empty($step['button']['url'])) {
      $buttonKey = $this->newKey();
      $fields[$buttonKey] = [
        'field_key' => $buttonKey,
        'field_type' => 'button',
        'parent_key' => $columnKey,
        'order_index' => '2',
        'button_text' => $step['button']['text'],
        'button_url' => $step['button']['url'],
        'button_target' => '_blank',
        'text_align' => in_array($step['button']['align'] ?? '', ['left', 'center'], true) ? $step['button']['align'] : 'center',
        'background' => (string) ($step['button']['background'] ?? '#3f51b5'),
        'font_color' => '#ffffff',
        'font_weight' => '600',
        'padding_top' => '12',
        'padding_bottom' => '12',
        'padding_left' => '20',
        'padding_right' => '20',
        'margin_top' => '16',
        'border_radius' => (string) ($step['button']['radius'] ?? '6'),
        'width_select' => 'auto',
      ];
      // CES 2.3.0: a button in the email design's colour looks like the buttons of the FREE email designs
      if (!empty($step['button']['background'])) {
        $fields[$buttonKey] = array_merge($fields[$buttonKey], [
          'font_size' => '16',
          'font_weight' => '700',
          'padding_top' => '14',
          'padding_bottom' => '14',
          'padding_left' => '30',
          'padding_right' => '30',
          'margin_top' => '4',
          'margin_bottom' => '24',
          'link_text_decoration' => 'none',
        ]);
      }
    }
    // CES 2.3.0: text under the button (the sign-off)
    if (!empty($step['after_html'])) {
      $afterKey = $this->newKey();
      $fields[$afterKey] = ['field_key' => $afterKey, 'field_type' => 'textarea', 'parent_key' => $columnKey, 'order_index' => (string) (count($fields) - 1), 'html_textarea_content' => (string) $step['after_html']];
    }
    $ecaModel->saveChainStepFields($stepId, ['chain' => ['step_fields' => $fields]]);
  }

  protected function applyChainTemplate(int $chainId, int $designId = 0): void
  {
    global $wpdb;
    $templateId = $designId > 0 ? $designId : $this->getDefaultEmailTemplateId();
    if ($templateId > 0) {
      $wpdb->update("{$wpdb->prefix}ppsgen_eca_chains", ['template_id' => $templateId], ['id' => $chainId]);
      $ecaModel = $this->getEcaModel();
      foreach ((array) $ecaModel->getChainStep($chainId) as $step) {
        $ecaModel->generateStepHtmlOnSaving((int) $step['id'], true);
      }
    }
  }

  //=====================================
  //       LIVE / PAUSE
  //=====================================

  // The running automation this play's follow-up would replace on Free, if any
  public function getAutomationConflict(array $play): array
  {
    $chainId = (int) ($play['parts']['chain_id'] ?? 0);
    return $chainId > 0 ? $this->getEcaModel()->getAutomationConflict($chainId) : [];
  }

  public function setLive(string $id, bool $live, bool $replace = false): array
  {
    global $wpdb;
    $play = $this->getPlay($id);
    if (empty($play) || ($play['status'] ?? 'draft') === 'draft') {
      return ['ok' => false, 'message' => __('Build the play first.', 'popup-by-supsystic')];
    }
    $parts = $play['parts'] ?? [];
    $active = $live ? 1 : 0;
    // Free runs 1 automation at a time: offer to switch the running one off
    if ($live && !empty($parts['chain_id'])) {
      $ecaModel = $this->getEcaModel();
      $conflict = $ecaModel->getAutomationConflict((int) $parts['chain_id']);
      if (!empty($conflict) && !$replace) {
        if (function_exists('ppsgen_track_gateway')) {
          ppsgen_track_gateway('second_automation');
        }
        return [
          'ok' => false,
          'conflict' => $conflict,
          'message' => sprintf(ppsgen_automation_limit_text('conflict_play'), $conflict['name']),
        ];
      }
      if (!empty($conflict)) {
        foreach ($ecaModel->getRunningAutomations() as $row) {
          if ((int) $row['id'] !== (int) $parts['chain_id']) {
            $ecaModel->setAutomationActive((int) $row['id'], false);
            $other = $this->getPlayByPart('chain', (int) $row['id']);
            if (!empty($other) && ($other['status'] ?? '') === 'live') {
              $other['status'] = 'paused';
              $this->savePlay($other);
            }
          }
        }
      }
    }
    if (!empty($parts['popup_id'])) {
      $wpdb->update("{$wpdb->prefix}ppsgen_popups", ['active' => $active], ['id' => (int) $parts['popup_id']]);
    }
    if (!empty($parts['form_id'])) {
      // The form stays usable on pages with its shortcode
      $wpdb->update("{$wpdb->prefix}ppsgen_forms", ['active' => 1], ['id' => (int) $parts['form_id']]);
    }
    if (!empty($parts['chain_id'])) {
      $wpdb->update("{$wpdb->prefix}ppsgen_eca_chains", ['active' => $active], ['id' => (int) $parts['chain_id']]);
      $wpdb->update("{$wpdb->prefix}ppsgen_eca_flow", ['active' => $active], ['chain_id' => (int) $parts['chain_id']]);
      // Keep the chain's own "enabled" setting in step with the switch
      $settings = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT settings FROM {$wpdb->prefix}ppsgen_eca_chains WHERE id = %d", (int) $parts['chain_id'])), true);
      if (is_array($settings)) {
        $settings['active'] = $active;
        $wpdb->update("{$wpdb->prefix}ppsgen_eca_chains", ['settings' => wp_json_encode($settings)], ['id' => (int) $parts['chain_id']]);
      }
    }
    // A newsletter is never sent by the switch: it is sent from its own editor
    $play['status'] = $live ? 'live' : 'paused';
    if ($live && empty($play['live_at'])) {
      $play['live_at'] = current_time('timestamp');
    }
    $this->savePlay($play);
    return ['ok' => true, 'message' => $live ? __('It\'s live.', 'popup-by-supsystic') : __('Paused. Nothing was deleted.', 'popup-by-supsystic')];
  }

  //=====================================
  //       RESULTS
  //=====================================

  protected function getTagSlug(int $tagId): string
  {
    global $wpdb;
    return (string) $wpdb->get_var($wpdb->prepare("SELECT slug FROM {$wpdb->prefix}ppsgen_contact_tags WHERE id = %d", $tagId));
  }

  public function getParts(array $play): array
  {
    global $wpdb;
    $parts = $play['parts'] ?? [];
    $a = $play['answers'] ?? [];
    $definition = $this->getDefinition($play['type'] ?? '');
    $list = [];
    if (!empty($parts['popup_id'])) {
      $popup = $wpdb->get_row($wpdb->prepare("SELECT id, name, settings FROM {$wpdb->prefix}ppsgen_popups WHERE id = %d", (int) $parts['popup_id']), ARRAY_A);
      if ($popup) {
        $triggerText = [
          'delay' => __('After 8 seconds', 'popup-by-supsystic'),
          'scroll' => __('Halfway down the page', 'popup-by-supsystic'),
          'exit' => __('When they\'re about to leave', 'popup-by-supsystic'),
        ][$a['trigger'] ?? 'exit'] ?? '';
        $popupSettings = json_decode((string) $popup['settings'], true);
        $audience = is_array($popupSettings) ? (string) ($popupSettings['audience'] ?? 'everyone') : 'everyone';
        $audienceText = $audience !== 'everyone' && $audience !== '' && function_exists('ppsgen_get_audience_rules') ? ' · ' . (ppsgen_get_audience_rules()[$audience] ?? '') : '';
        $list[] = ['type' => __('Popup', 'popup-by-supsystic'), 'name' => $popup['name'], 'text' => sprintf(__('%1$s · once a %2$s per visitor · all pages', 'popup-by-supsystic'), $triggerText, $a['frequency'] ?? 'week') . $audienceText, 'url' => admin_url('admin.php?page=ppsgen&tab=popup_edit&id=' . (int) $popup['id'])];
      }
    }
    if (!empty($parts['form_id'])) {
      $form = $wpdb->get_row($wpdb->prepare("SELECT id, name, settings FROM {$wpdb->prefix}ppsgen_forms WHERE id = %d", (int) $parts['form_id']), ARRAY_A);
      if ($form) {
        $settings = json_decode((string) $form['settings'], true) ?: [];
        $list[] = ['type' => __('Form', 'popup-by-supsystic'), 'name' => $form['name'], 'text' => sprintf(__('Also on any page with %s', 'popup-by-supsystic'), '[supsystic-ces-form id="' . (int) $form['id'] . '"]'), 'url' => admin_url('admin.php?page=ppsgen&tab=form_edit&id=' . (int) $form['id'])];
        $optionsUrl = admin_url('admin.php?page=ppsgen&tab=form_edit&id=' . (int) $form['id'] . '&obj_edit_active_tab=options');
        if (!empty($settings['send_admin']) && !empty($settings['send_admin_email'])) {
          $list[] = ['type' => __('Email', 'popup-by-supsystic'), 'name' => sprintf(__('Alert → %s', 'popup-by-supsystic'), $settings['send_admin_email']), 'text' => __('Sent to you the moment someone submits', 'popup-by-supsystic'), 'url' => $optionsUrl];
        }
        if (!empty($settings['send_contact'])) {
          $list[] = ['type' => __('Email', 'popup-by-supsystic'), 'name' => (string) ($settings['send_contact_subject'] ?? ''), 'text' => __('Sent to them straight away', 'popup-by-supsystic'), 'url' => $optionsUrl];
        }
      }
    }
    if (!empty($parts['chain_id'])) {
      $chain = $wpdb->get_row($wpdb->prepare("SELECT id, name FROM {$wpdb->prefix}ppsgen_eca_chains WHERE id = %d", (int) $parts['chain_id']), ARRAY_A);
      if ($chain) {
        $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_eca_chain_step WHERE chain_id = %d", (int) $chain['id']));
        $text = sprintf(_n('%d email', '%d emails', $count, 'popup-by-supsystic'), $count);
        if (!empty($parts['tag_id'])) {
          $text .= ' · ' . sprintf(__('starts when a contact gets the tag %s', 'popup-by-supsystic'), $this->getTagSlug((int) $parts['tag_id']));
        }
        if (!empty($definition['stop'])) {
          $text .= ' · ' . sprintf(__('stops for %s', 'popup-by-supsystic'), $definition['stop']['done']);
        }
        $list[] = ['type' => __('Automation', 'popup-by-supsystic'), 'name' => $chain['name'], 'text' => $text, 'url' => admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . (int) $chain['id'])];
      }
    }
    if (!empty($parts['newsletter_id'])) {
      $newsletter = $wpdb->get_row($wpdb->prepare("SELECT id, name FROM {$wpdb->prefix}ppsgen_eca_chains WHERE id = %d", (int) $parts['newsletter_id']), ARRAY_A);
      if ($newsletter) {
        $list[] = ['type' => __('Newsletter', 'popup-by-supsystic'), 'name' => $newsletter['name'], 'text' => __('Not sent yet. Send a test, then send it now or later.', 'popup-by-supsystic'), 'url' => admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . (int) $newsletter['id'])];
      }
    }
    if (!empty($parts['list_id'])) {
      $contact = $this->frame->getModule('contact');
      $savedList = $contact && method_exists($contact->getModel(), 'getSavedContactList') ? $contact->getModel()->getSavedContactList((string) $parts['list_id']) : [];
      if (!empty($savedList)) {
        $list[] = ['type' => __('List', 'popup-by-supsystic'), 'name' => $savedList['name'], 'text' => __('Updates itself from the tag', 'popup-by-supsystic'), 'url' => admin_url('admin.php?page=ppsgen&tab=contact_list')];
      }
    }
    if (!empty($parts['tag_id'])) {
      $list[] = ['type' => __('Tag', 'popup-by-supsystic'), 'name' => $this->getTagSlug((int) $parts['tag_id']), 'text' => !empty($parts['form_id']) ? __('Added to everyone who submits', 'popup-by-supsystic') : __('You add it to contacts', 'popup-by-supsystic'), 'url' => ''];
    }
    return $list;
  }

  // Up to four numbers for the play summary, from the parts the play has
  public function getStats(array $play): array
  {
    global $wpdb;
    $parts = $play['parts'] ?? [];
    $definition = $this->getDefinition($play['type'] ?? '');
    $since = date('Y-m-d H:i:s', current_time('timestamp') - 7 * DAY_IN_SECONDS);
    $cards = [];
    $primary = 0;
    if (!empty($parts['popup_id']) && $this->frame->getModule('popup')) {
      $summary = $this->frame->getModule('popup')->getModel()->getPopupStatsSummaryByIds([(int) $parts['popup_id']]);
      $popupStats = $summary[(int) $parts['popup_id']] ?? [];
      $unique = (int) ($popupStats['unique_views'] ?? 0);
      $fromPopup = (int) ($popupStats['form_submits'] ?? 0);
      $cards[] = ['label' => __('Popup seen', 'popup-by-supsystic'), 'value' => number_format_i18n((int) ($popupStats['total_views'] ?? 0)), 'sub' => __('all time', 'popup-by-supsystic')];
      if (empty($parts['form_id'])) {
        // A popup without a form (a sale banner): its button clicks
        $cards[] = ['label' => __('Button clicks', 'popup-by-supsystic'), 'value' => number_format_i18n((int) ($popupStats['actions'] ?? 0)), 'sub' => sprintf(__('%s%% of visitors who saw it', 'popup-by-supsystic'), number_format_i18n((float) ($popupStats['ctr'] ?? 0), 1))];
      } else {
        $cards[] = ['label' => __('Conversion', 'popup-by-supsystic'), 'value' => $unique > 0 ? number_format_i18n($fromPopup / $unique * 100, 1) . '%' : '—', 'sub' => __('popup submissions ÷ visitors who saw it', 'popup-by-supsystic')];
      }
    }
    if (!empty($parts['form_id'])) {
      $primary = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_form_submits WHERE form_id = %d AND created_date >= %s", (int) $parts['form_id'], $since));
      $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_form_submits WHERE form_id = %d", (int) $parts['form_id']));
      array_splice($cards, min(1, count($cards)), 0, [['label' => $definition['people'] ?? __('Submissions', 'popup-by-supsystic'), 'value' => number_format_i18n($primary), 'sub' => sprintf(__('last 7 days · %s in total', 'popup-by-supsystic'), number_format_i18n($total))]]);
    }
    if (!empty($parts['chain_id']) && $this->getEcaModel()) {
      $chainStats = $this->getEcaModel()->getChainStats((int) $parts['chain_id']);
      $inIt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}ppsgen_eca_flow WHERE chain_id = %d", (int) $parts['chain_id']));
      if (empty($parts['form_id'])) {
        $primary = $inIt;
        $cards[] = ['label' => __('People in it', 'popup-by-supsystic'), 'value' => number_format_i18n($inIt), 'sub' => sprintf(__('%s finished', 'popup-by-supsystic'), number_format_i18n((int) ($chainStats['finished'] ?? 0)))];
      }
      $cards[] = ['label' => __('Emails sent', 'popup-by-supsystic'), 'value' => number_format_i18n((int) ($chainStats['total_letters'] ?? 0)), 'sub' => sprintf(__('%s opened', 'popup-by-supsystic'), number_format_i18n(max(0, (int) ($chainStats['unique_event_open'] ?? 0) - (int) ($chainStats['suspicious_unique_event_open'] ?? 0))))];
    }
    if (!empty($parts['newsletter_id']) && $this->getEcaModel() && method_exists($this->getEcaModel(), 'getNewsletterState')) {
      $state = $this->getEcaModel()->getNewsletterState((int) $parts['newsletter_id']);
      // A play with a form counts its sign-ups (the launch waitlist); otherwise the newsletter's recipients
      if (empty($parts['form_id'])) {
        $primary = (int) $state['recipients'];
      }
      $cards[] = ['label' => __('Recipients', 'popup-by-supsystic'), 'value' => number_format_i18n((int) $state['recipients']), 'sub' => $state['status'] === 'draft' ? sprintf(__('about %s on the list', 'popup-by-supsystic'), number_format_i18n($this->getEcaModel()->countNewsletterAudience((int) $parts['newsletter_id']))) : ucfirst($state['status'])];
      $cards[] = ['label' => __('Opened', 'popup-by-supsystic'), 'value' => number_format_i18n((float) $state['opened_rate'], 1) . '%', 'sub' => __('of recipients', 'popup-by-supsystic')];
      $cards[] = ['label' => __('Clicked', 'popup-by-supsystic'), 'value' => number_format_i18n((float) $state['clicked_rate'], 1) . '%', 'sub' => __('of recipients', 'popup-by-supsystic')];
    }
    if (!empty($definition['stop']) && !empty($parts['stop_tag_id']) && !empty($parts['tag_id'])) {
      $stopped = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(DISTINCT a.contact_id) FROM {$wpdb->prefix}ppsgen_contact_to_tags a
        INNER JOIN {$wpdb->prefix}ppsgen_contact_to_tags b ON b.contact_id = a.contact_id AND b.tag_id = %d
        WHERE a.tag_id = %d",
        (int) $parts['stop_tag_id'],
        (int) $parts['tag_id']
      ));
      $cards[] = ['label' => $definition['stop']['done'], 'value' => number_format_i18n($stopped), 'sub' => __('marked by you', 'popup-by-supsystic')];
    }
    return ['cards' => array_slice($cards, 0, 4), 'primary' => $primary];
  }

  protected function contactName(int $contactId): array
  {
    $contact = $this->frame->getModule('contact');
    if (!$contact || $contactId <= 0) {
      return ['name' => '', 'email' => ''];
    }
    $model = $contact->getModel();
    return [
      'name' => trim($model->getContactFieldValueBySlug($contactId, 'first_name') . ' ' . $model->getContactFieldValueBySlug($contactId, 'last_name')),
      'email' => $model->getContactFieldValueBySlug($contactId, 'email'),
    ];
  }

  // The people a play is working with: form submissions, or the people in its automation
  public function getPeople(array $play, int $limit = 20): array
  {
    global $wpdb;
    $parts = $play['parts'] ?? [];
    $now = current_time('timestamp');
    $stopTag = (int) ($parts['stop_tag_id'] ?? 0);
    $rows = [];
    if (!empty($parts['form_id'])) {
      foreach ((array) $wpdb->get_results($wpdb->prepare(
        "SELECT contact_id, fields_values, created_date FROM {$wpdb->prefix}ppsgen_form_submits WHERE form_id = %d ORDER BY id DESC LIMIT %d",
        (int) $parts['form_id'],
        $limit
      ), ARRAY_A) as $row) {
        $values = json_decode((string) $row['fields_values'], true);
        $values = is_array($values) ? $values : [];
        $rows[] = [
          'contact_id' => (int) $row['contact_id'],
          'name' => trim((string) ($values['first_name'] ?? '')),
          'email' => (string) ($values['email'] ?? ''),
          'phone' => (string) ($values['phone'] ?? ''),
          'message' => wp_trim_words((string) ($values['additional_info'] ?? ''), 10),
          'time' => strtotime($row['created_date']),
        ];
      }
    } elseif (!empty($parts['chain_id'])) {
      foreach ((array) $wpdb->get_results($wpdb->prepare(
        "SELECT contact_id, created_at FROM {$wpdb->prefix}ppsgen_eca_flow WHERE chain_id = %d ORDER BY id DESC LIMIT %d",
        (int) $parts['chain_id'],
        $limit
      ), ARRAY_A) as $row) {
        $who = $this->contactName((int) $row['contact_id']);
        $rows[] = ['contact_id' => (int) $row['contact_id'], 'name' => $who['name'], 'email' => $who['email'], 'phone' => '', 'message' => '', 'time' => strtotime($row['created_at'])];
      }
    }
    foreach ($rows as $index => $row) {
      $status = '';
      $due = '';
      $contactId = $row['contact_id'];
      if ($stopTag > 0 && $contactId > 0 && $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$wpdb->prefix}ppsgen_contact_to_tags WHERE contact_id = %d AND tag_id = %d", $contactId, $stopTag))) {
        $status = 'stopped';
      } elseif (!empty($parts['chain_id']) && $contactId > 0) {
        $flow = $wpdb->get_row($wpdb->prepare(
          "SELECT status, next_run_at FROM {$wpdb->prefix}ppsgen_eca_flow WHERE chain_id = %d AND contact_id = %d ORDER BY id DESC LIMIT 1",
          (int) $parts['chain_id'],
          $contactId
        ), ARRAY_A);
        if (!empty($flow)) {
          $status = $flow['status'] === 'active' ? 'due' : 'done';
          $dueAt = !empty($flow['next_run_at']) ? strtotime((string) $flow['next_run_at']) : 0;
          $due = $dueAt > $now ? sprintf(__('in %s', 'popup-by-supsystic'), human_time_diff($now, $dueAt)) : '';
        }
      }
      $rows[$index]['status'] = $status;
      $rows[$index]['due'] = $due;
      $rows[$index]['when'] = sprintf(__('%s ago', 'popup-by-supsystic'), human_time_diff((int) $row['time'], $now));
    }
    return $rows;
  }

  // "Mark replied" / "Mark reviewed": the automation checks this tag and stops for this person
  public function markStopped(string $id, int $contactId): array
  {
    $play = $this->getPlay($id);
    $tagId = (int) ($play['parts']['stop_tag_id'] ?? 0);
    if ($tagId <= 0 || $contactId <= 0 || !$this->frame->getModule('contact')) {
      return ['ok' => false, 'message' => __('Contact not found.', 'popup-by-supsystic')];
    }
    $this->frame->getModule('contact')->getModel()->addContactTags([$tagId], $contactId, 'admin');
    $done = $this->getDefinition($play['type'])['stop']['done'] ?? __('Done', 'popup-by-supsystic');
    return ['ok' => true, 'message' => sprintf(__('Marked: %s. No more emails from this play will go to this person.', 'popup-by-supsystic'), $done), 'label' => $done];
  }

  // Existing tag slugs for the "which tag" questions
  public function getExistingTags(): array
  {
    global $wpdb;
    return array_map('strval', (array) $wpdb->get_col("SELECT slug FROM {$wpdb->prefix}ppsgen_contact_tags ORDER BY slug ASC LIMIT 200"));
  }
}
