<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The eight plays from the CES UX brief. Each play lists its questions (with defaults),
 * the "What will happen" journey ({key} placeholders are filled from the answers),
 * the preview it shows while answering and the builder that turns answers into CES items.
 */
function ppsgen_get_play_definitions(): array
{
  $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
  $owner = (string) get_bloginfo('admin_email');
  $fieldsQuestion = function (array $defaults, array $only = ['name', 'phone', 'message']) {
    return [
      'key' => 'fields',
      'type' => 'fields',
      'title' => __('What should we ask for?', 'popup-by-supsystic'),
      'help' => __('Email is always included. Fewer fields usually means more sign-ups.', 'popup-by-supsystic'),
      'only' => $only,
      'default' => $defaults,
    ];
  };
  // $popupOnly: the play's templates have no form, so "No popup" is not offered
  $triggerQuestion = function (string $trigger = 'delay', bool $popupOnly = false) {
    return [
      'key' => 'trigger',
      'type' => 'trigger',
      'title' => __('When should visitors see it?', 'popup-by-supsystic'),
      'help' => $popupOnly ? __('It shows on every page, at most as often as you choose.', 'popup-by-supsystic') : __('You\'ll also get a shortcode to place the form on any page.', 'popup-by-supsystic'),
      'default' => ['trigger' => $trigger, 'frequency' => 'week'],
      'popup_only' => $popupOnly,
    ];
  };

  return [
    'get_more_enquiries' => [
      'eyebrow' => __('Capture', 'popup-by-supsystic'),
      'title' => __('Get more enquiries', 'popup-by-supsystic'),
      'description' => __('A popup and form that collect enquiries, thank the person and tell you straight away.', 'popup-by-supsystic'),
      'chips' => [__('Popup', 'popup-by-supsystic'), __('Form', 'popup-by-supsystic'), __('Emails', 'popup-by-supsystic'), __('Follow-up', 'popup-by-supsystic')],
      'minutes' => 3,
      'modules' => ['popup', 'form', 'contact'],
      'builder' => 'buildEnquiries',
      'goal' => 'leads',
      // CES 2.3.0: the FREE templates the play is built from (what the user picks is what they get) and the
      // email designs its emails go out in
      'templates' => [
        'designs' => [
        ['popup' => 'popup_free_quick_enquiry', 'form' => 'form_free_quick_enquiry', 'words' => ['headline' => 'Got a question? We reply within a day', 'pitch' => '', 'button' => 'Send message']],
        ['popup' => 'popup_free_callback', 'form' => 'form_free_callback', 'words' => ['headline' => 'Prefer to talk? We’ll call you', 'pitch' => 'Leave your number and a good time — a real person calls back, usually within an hour.', 'button' => 'Call me back']],
        ['popup' => 'popup_free_appointment', 'form' => 'form_free_appointment', 'words' => ['headline' => 'Pick a day that suits you', 'pitch' => 'We’ll confirm by email within a few hours.', 'button' => 'Request appointment']],
        ],
        'emails' => ['contact' => 'email_free_enquiry_thanks', 'chain' => 'email_free_follow_up'],
      ],
      'name' => __('{label} enquiries', 'popup-by-supsystic'),
      'people' => __('Enquiries', 'popup-by-supsystic'),
      'stop' => ['slug' => 'replied', 'action' => __('Mark replied', 'popup-by-supsystic'), 'done' => __('Replied', 'popup-by-supsystic')],
      'preview' => ['type' => 'popup', 'title' => __('Get your {label}', 'popup-by-supsystic'), 'text' => __('Tell us a little and we\'ll get back to you within one business day.', 'popup-by-supsystic'), 'button' => __('Send enquiry', 'popup-by-supsystic')],
      'questions' => [
        ['key' => 'label', 'type' => 'text', 'title' => __('What do people enquire about?', 'popup-by-supsystic'), 'help' => __('Used for the popup heading, the form name and the contact tag.', 'popup-by-supsystic'), 'default' => __('free quote', 'popup-by-supsystic'), 'required' => true],
        $fieldsQuestion(['ask_name' => 1, 'ask_phone' => 1, 'ask_message' => 1]),
        $triggerQuestion('delay'),
        ['key' => 'owner_email', 'type' => 'email', 'title' => __('Who should be told about new enquiries?', 'popup-by-supsystic'), 'help' => __('An email arrives the moment someone submits. Leave empty to skip it.', 'popup-by-supsystic'), 'default' => $owner],
        ['key' => 'thanks', 'type' => 'message', 'title' => __('What should the enquirer get straight away?', 'popup-by-supsystic'), 'toggle' => __('Send a thank-you email', 'popup-by-supsystic'), 'default' => ['on' => 1, 'subject' => __('Thanks for your enquiry — we\'ll be in touch', 'popup-by-supsystic'), 'body' => sprintf(__("Hi [first_name],\n\nThanks for getting in touch with %s. We've got your message.", 'popup-by-supsystic'), $site)]],
        ['key' => 'followup', 'type' => 'days', 'title' => __('Follow up if you haven\'t heard back?', 'popup-by-supsystic'), 'toggle' => __('Send one follow-up email after', 'popup-by-supsystic'), 'automation' => true, 'default' => ['on' => 1, 'days' => 2]],
      ],
      'journey' => [
        ['text' => __('A visitor sends an enquiry from the popup or your Contact page', 'popup-by-supsystic')],
        ['text' => __('You get an email straight away', 'popup-by-supsystic'), 'when' => 'owner_email'],
        ['text' => __('They get your thank-you email', 'popup-by-supsystic'), 'when' => 'thanks_on'],
        ['text' => __('They\'re saved in Contacts with the tag enquiry-{label}', 'popup-by-supsystic')],
        ['text' => __('{followup_days} days later, a follow-up — unless you\'ve marked them as replied', 'popup-by-supsystic'), 'when' => 'followup_on'],
      ],
    ],

    'build_email_list' => [
      'eyebrow' => __('Capture', 'popup-by-supsystic'),
      'title' => __('Build my email list', 'popup-by-supsystic'),
      'description' => __('A signup popup and a welcome email. Then send newsletters from Campaigns.', 'popup-by-supsystic'),
      'chips' => [__('Popup', 'popup-by-supsystic'), __('Form', 'popup-by-supsystic'), __('Welcome email', 'popup-by-supsystic'), __('List', 'popup-by-supsystic')],
      'minutes' => 2,
      'modules' => ['popup', 'form', 'contact'],
      'builder' => 'buildEmailList',
      'goal' => 'leads',
      'templates' => [
        'designs' => [
        ['popup' => 'popup_free_newsletter_card', 'form' => 'form_free_newsletter_card', 'words' => ['headline' => 'Good ideas, once a week', 'pitch' => 'Tips, new arrivals and the stories behind them. One short email every Thursday.', 'button' => 'Subscribe']],
        ['popup' => 'popup_free_slidein_subscribe', 'form' => 'form_free_slidein_subscribe', 'words' => ['headline' => 'Get new posts by email', 'pitch' => 'One email when something new is out. Nothing else.', 'button' => 'Subscribe']],
        ['popup' => 'popup_free_lead_magnet', 'form' => 'form_free_lead_magnet', 'words' => ['headline' => 'The 10-minute starter guide', 'pitch' => '12 pages of practical steps, checklists and examples. Free — just tell us where to send it.', 'button' => 'Send me the guide']],
        ['popup' => 'popup_free_webinar', 'form' => 'form_free_webinar', 'words' => ['headline' => 'Join our free live session', 'pitch' => '45 minutes, real examples, open Q&A. Can’t make it? Register and get the recording.', 'button' => 'Save my seat']],
        ['popup' => 'popup_free_launch_waitlist', 'form' => 'form_free_launch_waitlist', 'words' => ['headline' => 'Something new is almost here', 'pitch' => 'Join the waitlist for early access and a launch-day surprise.', 'button' => 'Join the waitlist']],
        ],
        'emails' => ['contact' => 'email_free_welcome'],
      ],
      'name' => __('{label} sign-ups', 'popup-by-supsystic'),
      'people' => __('Sign-ups', 'popup-by-supsystic'),
      'preview' => ['type' => 'popup', 'title' => '{headline}', 'text' => '{pitch}', 'button' => __('Subscribe', 'popup-by-supsystic')],
      'questions' => [
        ['key' => 'label', 'type' => 'text', 'title' => __('What are people signing up for?', 'popup-by-supsystic'), 'help' => __('Used for the form name, the contact tag and the list.', 'popup-by-supsystic'), 'default' => __('newsletter', 'popup-by-supsystic'), 'required' => true],
        ['key' => 'headline', 'type' => 'text', 'title' => __('Popup heading', 'popup-by-supsystic'), 'default' => __('Get our news and offers first', 'popup-by-supsystic'), 'required' => true],
        ['key' => 'pitch', 'type' => 'text', 'title' => __('One line about what they\'ll get', 'popup-by-supsystic'), 'default' => __('Tips, news and member-only offers. No spam, unsubscribe any time.', 'popup-by-supsystic')],
        $fieldsQuestion(['ask_name' => 1], ['name']),
        $triggerQuestion('scroll'),
        ['key' => 'welcome', 'type' => 'message', 'title' => __('What should new subscribers get straight away?', 'popup-by-supsystic'), 'toggle' => __('Send a welcome email', 'popup-by-supsystic'), 'default' => ['on' => 1, 'subject' => sprintf(__('Welcome to %s', 'popup-by-supsystic'), $site), 'body' => sprintf(__("Hi [first_name],\n\nThanks for joining us at %s. Here's what you'll get:", 'popup-by-supsystic'), $site)]],
      ],
      'journey' => [
        ['text' => __('A visitor signs up from the popup or any page with the form', 'popup-by-supsystic')],
        ['text' => __('They get your welcome email', 'popup-by-supsystic'), 'when' => 'welcome_on'],
        ['text' => __('They\'re saved in Contacts with the tag {label}', 'popup-by-supsystic')],
        ['text' => __('Everyone with that tag is in the list "{label} subscribers" — send them a newsletter from Campaigns', 'popup-by-supsystic')],
      ],
    ],

    'follow_up_quote' => [
      'eyebrow' => __('Nurture', 'popup-by-supsystic'),
      'title' => __('Follow up a quote', 'popup-by-supsystic'),
      'description' => __('Acknowledge, wait, follow up — and stop once they reply.', 'popup-by-supsystic'),
      'chips' => [__('Automation', 'popup-by-supsystic'), __('2 emails', 'popup-by-supsystic')],
      'minutes' => 2,
      'modules' => ['contact', 'eca'],
      'needs_automation' => true,
      'builder' => 'buildFollowUpQuote',
      'goal' => 'sell',
      'templates' => ['emails' => ['chain' => 'email_free_quote_follow_up']],
      'name' => __('Quote follow-up', 'popup-by-supsystic'),
      'people' => __('People in it', 'popup-by-supsystic'),
      'stop' => ['slug' => 'replied', 'action' => __('Mark replied', 'popup-by-supsystic'), 'done' => __('Replied', 'popup-by-supsystic')],
      'preview' => ['type' => 'email', 'subject' => '{first_subject}', 'body' => '{first_body}'],
      'questions' => [
        ['key' => 'start_tag', 'type' => 'tag', 'title' => __('Which tag means "quote sent"?', 'popup-by-supsystic'), 'help' => __('Add this tag to a contact when you send them a quote (Contacts › Add Tag(s), or in their profile). The follow-up starts then.', 'popup-by-supsystic'), 'default' => 'quote-sent', 'required' => true],
        ['key' => 'first', 'type' => 'message', 'title' => __('First follow-up', 'popup-by-supsystic'), 'days' => true, 'default' => ['days' => 2, 'subject' => __('Any questions about your quote?', 'popup-by-supsystic'), 'body' => __("Hi {{contact.first_name|there}},\n\nWe sent you a quote a couple of days ago. Do you have any questions about it?", 'popup-by-supsystic')]],
        ['key' => 'second', 'type' => 'message', 'title' => __('Second follow-up', 'popup-by-supsystic'), 'days' => true, 'default' => ['days' => 5, 'subject' => __('Shall we go ahead?', 'popup-by-supsystic'), 'body' => __("Hi {{contact.first_name|there}},\n\nJust checking in on the quote we sent. If the timing isn't right, no problem — reply and let us know.", 'popup-by-supsystic')]],
      ],
      'journey' => [
        ['text' => __('You add the tag {start_tag} to a contact when you send a quote', 'popup-by-supsystic')],
        ['text' => __('{first_days} days later, the first follow-up', 'popup-by-supsystic')],
        ['text' => __('{second_days} days after that, a second follow-up', 'popup-by-supsystic')],
        ['text' => __('It stops for anyone you mark as replied', 'popup-by-supsystic')],
      ],
    ],

    'welcome_new_lead' => [
      'eyebrow' => __('Nurture', 'popup-by-supsystic'),
      'title' => __('Welcome a new lead', 'popup-by-supsystic'),
      'description' => __('A short welcome series for every new contact.', 'popup-by-supsystic'),
      'chips' => [__('Automation', 'popup-by-supsystic'), __('3 emails', 'popup-by-supsystic')],
      'minutes' => 3,
      'modules' => ['contact', 'eca'],
      'needs_automation' => true,
      'builder' => 'buildWelcomeSeries',
      'goal' => 'keep',
      'templates' => ['emails' => ['chain' => 'email_free_welcome']],
      'name' => __('Welcome series', 'popup-by-supsystic'),
      'people' => __('People in it', 'popup-by-supsystic'),
      'preview' => ['type' => 'email', 'subject' => '{email1_subject}', 'body' => '{email1_body}'],
      'questions' => [
        ['key' => 'start_tag', 'type' => 'tag', 'title' => __('Who should get the welcome series?', 'popup-by-supsystic'), 'help' => __('Contacts with this tag. Your forms and plays add tags, for example "newsletter" or "enquiry-free-quote".', 'popup-by-supsystic'), 'default' => 'newsletter', 'required' => true],
        ['key' => 'email1', 'type' => 'message', 'title' => __('Email 1', 'popup-by-supsystic'), 'days' => true, 'default' => ['days' => 0, 'subject' => sprintf(__('Welcome to %s', 'popup-by-supsystic'), $site), 'body' => sprintf(__("Hi {{contact.first_name|there}},\n\nWelcome! Here's what you can expect from %s:", 'popup-by-supsystic'), $site)]],
        ['key' => 'email2', 'type' => 'message', 'title' => __('Email 2', 'popup-by-supsystic'), 'days' => true, 'default' => ['days' => 2, 'subject' => __('A little more about us', 'popup-by-supsystic'), 'body' => __("Hi {{contact.first_name|there}},\n\nWe wanted to tell you a bit more about who we are and how we help. Reply any time if you have a question.", 'popup-by-supsystic')]],
        ['key' => 'email3', 'type' => 'message', 'title' => __('Email 3', 'popup-by-supsystic'), 'days' => true, 'default' => ['days' => 5, 'subject' => __('How can we help you?', 'popup-by-supsystic'), 'body' => __("Hi {{contact.first_name|there}},\n\nIs there anything we can help you with right now? Just reply to this email.", 'popup-by-supsystic')]],
      ],
      'journey' => [
        ['text' => __('A contact gets the tag {start_tag}', 'popup-by-supsystic')],
        ['text' => __('{email1_days} days later: "{email1_subject}"', 'popup-by-supsystic')],
        ['text' => __('{email2_days} days after that: "{email2_subject}"', 'popup-by-supsystic')],
        ['text' => __('{email3_days} days after that: "{email3_subject}"', 'popup-by-supsystic')],
      ],
    ],

    'promote_offer' => [
      'eyebrow' => __('Target', 'popup-by-supsystic'),
      'title' => __('Promote an offer', 'popup-by-supsystic'),
      'description' => __('Show an offer to your visitors and send the details to everyone who asks for it.', 'popup-by-supsystic'),
      'chips' => [__('Popup', 'popup-by-supsystic'), __('Tag', 'popup-by-supsystic'), __('Email', 'popup-by-supsystic')],
      'minutes' => 3,
      'modules' => ['popup', 'form', 'contact'],
      'builder' => 'buildOffer',
      'goal' => 'sell',
      'templates' => [
        'designs' => [
        ['popup' => 'popup_free_welcome_code', 'form' => 'form_free_welcome_code', 'words' => ['headline' => '10% off your first order', 'pitch' => 'Leave your email and your code appears right here — use it today at checkout.', 'button' => 'Show my code'], 'code' => 'WELCOME10'],
        ['popup' => 'popup_free_exit_offer', 'form' => 'form_free_exit_offer', 'words' => ['headline' => '10% off — before you go', 'pitch' => 'Join the list and we’ll send the code straight to your inbox.', 'button' => 'Send my 10% code'], 'code' => 'STAY10'],
        ],
        'emails' => ['contact' => 'email_free_discount_code'],
      ],
      'name' => __('{label} offer', 'popup-by-supsystic'),
      'people' => __('Claimed', 'popup-by-supsystic'),
      'preview' => ['type' => 'popup', 'title' => '{headline}', 'text' => '{details}', 'button' => '{button}'],
      'questions' => [
        ['key' => 'label', 'type' => 'text', 'title' => __('Short name for the offer', 'popup-by-supsystic'), 'help' => __('Used for the form name and the contact tag.', 'popup-by-supsystic'), 'default' => __('summer sale', 'popup-by-supsystic'), 'required' => true],
        ['key' => 'headline', 'type' => 'text', 'title' => __('Offer headline', 'popup-by-supsystic'), 'default' => __('15% off this month', 'popup-by-supsystic'), 'required' => true],
        ['key' => 'details', 'type' => 'text', 'title' => __('Offer details', 'popup-by-supsystic'), 'default' => __('Leave your email and we\'ll send you the code straight away.', 'popup-by-supsystic')],
        ['key' => 'button', 'type' => 'text', 'title' => __('Button text', 'popup-by-supsystic'), 'default' => __('Send me the code', 'popup-by-supsystic')],
        ['key' => 'code', 'type' => 'text', 'title' => __('Discount code (optional)', 'popup-by-supsystic'), 'default' => 'SAVE15'],
        ['key' => 'link', 'type' => 'url', 'title' => __('Where should they use it? (optional link)', 'popup-by-supsystic'), 'default' => home_url('/')],
        $triggerQuestion('delay'),
        ['key' => 'offer', 'type' => 'message', 'title' => __('The email with the offer', 'popup-by-supsystic'), 'default' => ['on' => 1, 'subject' => __('Here\'s your offer', 'popup-by-supsystic'), 'body' => __("Hi [first_name],\n\nThanks for your interest! Your offer is ready to use.", 'popup-by-supsystic')]],
      ],
      'journey' => [
        ['text' => __('Visitors see "{headline}"', 'popup-by-supsystic')],
        ['text' => __('They leave their email to get the offer', 'popup-by-supsystic')],
        ['text' => __('They get your offer email with the code {code}', 'popup-by-supsystic')],
        ['text' => __('They\'re saved in Contacts with the tag offer-{label}, so you can follow up later', 'popup-by-supsystic')],
      ],
    ],

    'request_review' => [
      'eyebrow' => __('Automate', 'popup-by-supsystic'),
      'title' => __('Request a review', 'popup-by-supsystic'),
      'description' => __('After a job or purchase, ask for a review, with one reminder.', 'popup-by-supsystic'),
      'chips' => [__('Automation', 'popup-by-supsystic'), __('2 emails', 'popup-by-supsystic')],
      'minutes' => 2,
      'modules' => ['contact', 'eca'],
      'needs_automation' => true,
      'builder' => 'buildReviewRequest',
      'goal' => 'keep',
      'templates' => ['emails' => ['chain' => 'email_free_review_request']],
      'name' => __('Review requests', 'popup-by-supsystic'),
      'people' => __('People in it', 'popup-by-supsystic'),
      'stop' => ['slug' => 'reviewed', 'action' => __('Mark reviewed', 'popup-by-supsystic'), 'done' => __('Reviewed', 'popup-by-supsystic')],
      'preview' => ['type' => 'email', 'subject' => '{ask_subject}', 'body' => '{ask_body}'],
      'questions' => [
        ['key' => 'start_tag', 'type' => 'tag', 'title' => __('Which tag means "job done"?', 'popup-by-supsystic'), 'help' => __('Add this tag to a contact after a job or purchase. WooCommerce customers can be tagged automatically from Contacts › Import.', 'popup-by-supsystic'), 'default' => 'job-done', 'required' => true],
        ['key' => 'review_link', 'type' => 'url', 'title' => __('Where should they leave the review?', 'popup-by-supsystic'), 'help' => __('For example your Google Business review link.', 'popup-by-supsystic'), 'default' => '', 'required' => true],
        ['key' => 'ask', 'type' => 'message', 'title' => __('The review request', 'popup-by-supsystic'), 'days' => true, 'default' => ['days' => 1, 'subject' => __('How did we do?', 'popup-by-supsystic'), 'body' => sprintf(__("Hi {{contact.first_name|there}},\n\nThank you for choosing %s. Would you take a minute to tell others how we did?", 'popup-by-supsystic'), $site)]],
        ['key' => 'reminder', 'type' => 'message', 'title' => __('One reminder', 'popup-by-supsystic'), 'days' => true, 'default' => ['days' => 4, 'subject' => __('A quick favour?', 'popup-by-supsystic'), 'body' => __("Hi {{contact.first_name|there}},\n\nIf you have a moment, a short review would really help us. Thank you!", 'popup-by-supsystic')]],
      ],
      'journey' => [
        ['text' => __('You add the tag {start_tag} after a job or purchase', 'popup-by-supsystic')],
        ['text' => __('{ask_days} days later: "{ask_subject}" with a button to your review page', 'popup-by-supsystic')],
        ['text' => __('{reminder_days} days after that, one reminder', 'popup-by-supsystic')],
        ['text' => __('It stops for anyone you mark as reviewed', 'popup-by-supsystic')],
      ],
    ],

    'recover_enquiry' => [
      'eyebrow' => __('Automate', 'popup-by-supsystic'),
      'title' => __('Recover an abandoned enquiry', 'popup-by-supsystic'),
      'description' => __('When someone is about to leave without asking, offer help. Those who leave an email get help straight away.', 'popup-by-supsystic'),
      'chips' => [__('Popup', 'popup-by-supsystic'), __('Email', 'popup-by-supsystic')],
      'minutes' => 2,
      'modules' => ['popup', 'form', 'contact'],
      'builder' => 'buildRecovery',
      'goal' => 'leads',
      'templates' => [
        'designs' => [
        ['popup' => 'popup_free_exit_help', 'form' => 'form_free_exit_help', 'words' => ['headline' => 'Didn’t find what you were looking for?', 'pitch' => 'Tell us in a line — we’ll point you to the right page or answer by email.', 'button' => 'Get an answer']],
        ],
        'emails' => ['contact' => 'email_free_enquiry_thanks'],
      ],
      'name' => __('Exit help', 'popup-by-supsystic'),
      'people' => __('Help requests', 'popup-by-supsystic'),
      'stop' => ['slug' => 'replied', 'action' => __('Mark replied', 'popup-by-supsystic'), 'done' => __('Replied', 'popup-by-supsystic')],
      'preview' => ['type' => 'popup', 'title' => '{headline}', 'text' => '{pitch}', 'button' => __('Get help', 'popup-by-supsystic')],
      'questions' => [
        ['key' => 'headline', 'type' => 'text', 'title' => __('What should the popup ask?', 'popup-by-supsystic'), 'default' => __('Before you go — can we help?', 'popup-by-supsystic'), 'required' => true],
        ['key' => 'pitch', 'type' => 'text', 'title' => __('One line under it', 'popup-by-supsystic'), 'default' => __('Leave your email and question, and we\'ll get back to you today.', 'popup-by-supsystic')],
        $fieldsQuestion(['ask_name' => 0, 'ask_message' => 1], ['name', 'message']),
        ['key' => 'owner_email', 'type' => 'email', 'title' => __('Who should be told?', 'popup-by-supsystic'), 'default' => $owner],
        ['key' => 'help', 'type' => 'message', 'title' => __('What should they get straight away?', 'popup-by-supsystic'), 'toggle' => __('Send a helpful email', 'popup-by-supsystic'), 'default' => ['on' => 1, 'subject' => __('We\'ve got your question', 'popup-by-supsystic'), 'body' => sprintf(__("Hi [first_name],\n\nThanks for reaching out to %s. We've got your question.", 'popup-by-supsystic'), $site)]],
      ],
      'journey' => [
        ['text' => __('A visitor moves to leave the page', 'popup-by-supsystic')],
        ['text' => __('They see "{headline}"', 'popup-by-supsystic')],
        ['text' => __('If they leave an email, you\'re told straight away', 'popup-by-supsystic'), 'when' => 'owner_email'],
        ['text' => __('They get your helpful email', 'popup-by-supsystic'), 'when' => 'help_on'],
        ['text' => __('They\'re saved in Contacts with the tag exit-help', 'popup-by-supsystic')],
      ],
    ],

    'reengage_customers' => [
      'eyebrow' => __('Segment', 'popup-by-supsystic'),
      'title' => __('Re-engage old customers', 'popup-by-supsystic'),
      'description' => __('Make a list of past customers and send them an offer.', 'popup-by-supsystic'),
      'chips' => [__('List', 'popup-by-supsystic'), __('Newsletter', 'popup-by-supsystic')],
      'minutes' => 2,
      'modules' => ['contact', 'eca'],
      'builder' => 'buildReengage',
      'goal' => 'keep',
      'templates' => ['emails' => ['chain' => 'email_free_we_miss_you']],
      'name' => __('Win-back offer ({start_tag})', 'popup-by-supsystic'),
      'people' => __('Recipients', 'popup-by-supsystic'),
      'preview' => ['type' => 'email', 'subject' => '{offer_subject}', 'body' => '{offer_body}'],
      'questions' => [
        ['key' => 'start_tag', 'type' => 'tag', 'title' => __('Which tag do your past customers have?', 'popup-by-supsystic'), 'help' => __('For example "customer". WooCommerce customers get a tag when you import them from Contacts › Import.', 'popup-by-supsystic'), 'default' => 'customer', 'required' => true],
        ['key' => 'link', 'type' => 'url', 'title' => __('Where should the button go?', 'popup-by-supsystic'), 'default' => home_url('/')],
        // CES 2.3.0: shown in the email in a "Welcome back" card
        ['key' => 'code', 'type' => 'text', 'title' => __('Discount code (optional)', 'popup-by-supsystic'), 'help' => __('Shown in the email in a "Welcome back" card. Leave empty to send the button only.', 'popup-by-supsystic'), 'default' => ''],
        ['key' => 'offer', 'type' => 'message', 'title' => __('The offer email', 'popup-by-supsystic'), 'default' => ['on' => 1, 'subject' => __('We miss you — here\'s something to welcome you back', 'popup-by-supsystic'), 'body' => sprintf(__("Hi {{contact.first_name|there}},\n\nIt's been a while! As one of our customers, here's a little thank-you from %s.", 'popup-by-supsystic'), $site)]],
      ],
      'journey' => [
        ['text' => __('We make a list of everyone tagged {start_tag}', 'popup-by-supsystic')],
        ['text' => __('We write a newsletter with your offer to that list', 'popup-by-supsystic')],
        ['text' => __('You check it, send a test, and send it now or later', 'popup-by-supsystic')],
        ['text' => __('Opens and clicks show on the newsletter, so you can follow up', 'popup-by-supsystic')],
      ],
    ],

    // CES 2.3.0: four more plays, each built from FREE templates only (12 in all: 4 per goal)
    'book_appointments' => [
      'eyebrow' => __('Capture', 'popup-by-supsystic'),
      'title' => __('Book appointments', 'popup-by-supsystic'),
      'description' => __('Visitors pick a day and a time. You get the request, they get a confirmation email and a reminder the day before.', 'popup-by-supsystic'),
      'chips' => [__('Popup', 'popup-by-supsystic'), __('Form', 'popup-by-supsystic'), __('Emails', 'popup-by-supsystic'), __('Reminder', 'popup-by-supsystic')],
      'minutes' => 2,
      'modules' => ['popup', 'form', 'contact'],
      'builder' => 'buildAppointments',
      'goal' => 'leads',
      'templates' => [
        'designs' => [
        ['popup' => 'popup_free_appointment', 'form' => 'form_free_appointment'],
        ],
        // CES 2.3.0: the reminder the day before goes out in the FREE reminder design (set 3)
        'emails' => ['contact' => 'email_free_appointment_confirmed', 'chain' => 'email_free_appointment_reminder'],
      ],
      'name' => __('{label} bookings', 'popup-by-supsystic'),
      'people' => __('Bookings', 'popup-by-supsystic'),
      'stop' => ['slug' => 'confirmed', 'action' => __('Mark confirmed', 'popup-by-supsystic'), 'done' => __('Confirmed', 'popup-by-supsystic')],
      'preview' => ['type' => 'popup', 'title' => __('Book a {label}', 'popup-by-supsystic'), 'text' => '', 'button' => __('Request appointment', 'popup-by-supsystic')],
      'questions' => [
        ['key' => 'label', 'type' => 'text', 'title' => __('What do people book?', 'popup-by-supsystic'), 'help' => __('Used for the form name and the contact tag.', 'popup-by-supsystic'), 'default' => __('consultation', 'popup-by-supsystic'), 'required' => true],
        $triggerQuestion('delay'),
        ['key' => 'owner_email', 'type' => 'email', 'title' => __('Who should get new bookings?', 'popup-by-supsystic'), 'help' => __('An email with the day and time arrives the moment someone books. Leave empty to skip it.', 'popup-by-supsystic'), 'default' => $owner],
        ['key' => 'confirm', 'type' => 'message', 'title' => __('What should they get straight away?', 'popup-by-supsystic'), 'toggle' => __('Send a confirmation email', 'popup-by-supsystic'), 'tags_help' => __('[first_name] is replaced with their name; {details} becomes the day and time they picked.', 'popup-by-supsystic'), 'default' => ['on' => 1, 'subject' => __('Your appointment: [form_preferred_date]', 'popup-by-supsystic'), 'body' => sprintf(__("Hi [first_name],\n\nThanks for booking with %s. Here are your details:\n\n{details}\n\nNeed a different time? Just reply to this email and we'll find another slot.", 'popup-by-supsystic'), $site)]],
        // CES 2.3.0: an automation step that waits until 1 day before the booked date and time
        ['key' => 'reminder', 'type' => 'message', 'title' => __('Remind them before the appointment?', 'popup-by-supsystic'), 'toggle' => __('Send a reminder 1 day before', 'popup-by-supsystic'), 'automation' => true, 'tags_help' => __('[first_name] is replaced with their name; {details} becomes the day and time they picked.', 'popup-by-supsystic'), 'default' => ['on' => 1, 'subject' => __('Reminder: your appointment is tomorrow', 'popup-by-supsystic'), 'body' => sprintf(__("Hi [first_name],\n\nA quick reminder: your appointment with %s is tomorrow.\n\n{details}\n\nNeed a different time? Just reply to this email and we'll find another slot.", 'popup-by-supsystic'), $site)]],
      ],
      'journey' => [
        ['text' => __('A visitor picks a day and a time in the popup or on any page with the form', 'popup-by-supsystic')],
        ['text' => __('You get an email with the day and time straight away', 'popup-by-supsystic'), 'when' => 'owner_email'],
        ['text' => __('They get your confirmation email', 'popup-by-supsystic'), 'when' => 'confirm_on'],
        ['text' => __('A day before the appointment, they get a reminder email', 'popup-by-supsystic'), 'when' => 'reminder_on'],
        ['text' => __('Booking again with the same email? They confirm the new time by email, then the reminder moves', 'popup-by-supsystic')],
        ['text' => __('They\'re saved in Contacts with the tag booking-{label}', 'popup-by-supsystic')],
        ['text' => __('You mark each booking as confirmed once you\'ve replied', 'popup-by-supsystic')],
      ],
    ],

    'run_sale' => [
      'eyebrow' => __('Target', 'popup-by-supsystic'),
      'title' => __('Run a sale', 'popup-by-supsystic'),
      'description' => __('A sale popup for your visitors and a sale email, ready to send to your list.', 'popup-by-supsystic'),
      'chips' => [__('Popup', 'popup-by-supsystic'), __('List', 'popup-by-supsystic'), __('Newsletter', 'popup-by-supsystic')],
      'minutes' => 2,
      'modules' => ['popup', 'contact', 'eca'],
      'builder' => 'buildSale',
      'goal' => 'sell',
      'templates' => [
        'designs' => [
        ['popup' => 'popup_free_seasonal_sale', 'form' => ''],
        ['popup' => 'popup_free_shipping_bar', 'form' => ''],
        ],
        'emails' => ['campaign' => 'email_free_sale_announcement'],
      ],
      'name' => '{label}',
      'people' => __('Recipients', 'popup-by-supsystic'),
      'preview' => ['type' => 'popup', 'title' => '{label}', 'text' => '', 'button' => __('Shop the sale', 'popup-by-supsystic')],
      'questions' => [
        ['key' => 'label', 'type' => 'text', 'title' => __('Name of the sale', 'popup-by-supsystic'), 'help' => __('Used for the popup and the newsletter.', 'popup-by-supsystic'), 'default' => __('summer sale', 'popup-by-supsystic'), 'required' => true],
        ['key' => 'link', 'type' => 'url', 'title' => __('Where is the sale?', 'popup-by-supsystic'), 'help' => __('The popup button and the email button take people here.', 'popup-by-supsystic'), 'default' => home_url('/'), 'required' => true],
        ['key' => 'code', 'type' => 'text', 'title' => __('Sale code (optional)', 'popup-by-supsystic'), 'help' => __('Shown in the sale email. Leave empty if prices are already marked down.', 'popup-by-supsystic'), 'default' => ''],
        $triggerQuestion('delay', true),
        ['key' => 'start_tag', 'type' => 'tag', 'title' => __('Who should get the sale email?', 'popup-by-supsystic'), 'help' => __('Everyone with this tag. The "Build my email list" play adds the tag newsletter.', 'popup-by-supsystic'), 'default' => 'newsletter', 'required' => true],
        ['key' => 'announce', 'type' => 'message', 'title' => __('The sale email', 'popup-by-supsystic'), 'drop_empty' => true, 'default' => ['on' => 1, 'subject' => __('Our {label} is on', 'popup-by-supsystic'), 'body' => __("Hi {{contact.first_name|there}},\n\nOur {label} has started: our favourites at their lowest prices, while stock lasts.\n\nUse this code at checkout: {code}\n\nTake a look before it ends.", 'popup-by-supsystic')]],
      ],
      'journey' => [
        ['text' => __('Visitors see the sale popup with a button to your sale page', 'popup-by-supsystic')],
        ['text' => __('We make a list of everyone tagged {start_tag}', 'popup-by-supsystic')],
        ['text' => __('We write the newsletter "{announce_subject}" to that list', 'popup-by-supsystic')],
        ['text' => __('You check it, send a test, and send it now or later. Nothing is sent by itself.', 'popup-by-supsystic')],
      ],
    ],

    'launch_product' => [
      'eyebrow' => __('Target', 'popup-by-supsystic'),
      'title' => __('Launch a product', 'popup-by-supsystic'),
      'description' => __('Collect a waitlist or show what\'s new, then send the launch email to everyone waiting.', 'popup-by-supsystic'),
      'chips' => [__('Popup', 'popup-by-supsystic'), __('Waitlist', 'popup-by-supsystic'), __('Newsletter', 'popup-by-supsystic')],
      'minutes' => 3,
      'modules' => ['popup', 'form', 'contact', 'eca'],
      'builder' => 'buildLaunch',
      'goal' => 'sell',
      'templates' => [
        'designs' => [
        ['popup' => 'popup_free_launch_waitlist', 'form' => 'form_free_launch_waitlist'],
        ['popup' => 'popup_free_new_arrival', 'form' => ''],
        ],
        'emails' => ['campaign' => 'email_free_launch_live'],
      ],
      'name' => __('{label} launch', 'popup-by-supsystic'),
      'people' => __('On the waitlist', 'popup-by-supsystic'),
      'preview' => ['type' => 'popup', 'title' => '{label}', 'text' => '', 'button' => __('Join the waitlist', 'popup-by-supsystic')],
      'questions' => [
        ['key' => 'label', 'type' => 'text', 'title' => __('What are you launching?', 'popup-by-supsystic'), 'help' => __('Used for the names of the popup, the list and the newsletter.', 'popup-by-supsystic'), 'default' => __('new collection', 'popup-by-supsystic'), 'required' => true],
        ['key' => 'link', 'type' => 'url', 'title' => __('Where can people see it?', 'popup-by-supsystic'), 'help' => __('The button in the launch email (and in the "what\'s new" popup) takes people here.', 'popup-by-supsystic'), 'default' => home_url('/'), 'required' => true],
        $triggerQuestion('delay'),
        ['key' => 'start_tag', 'type' => 'tag', 'title' => __('Tag for the people waiting', 'popup-by-supsystic'), 'help' => __('Everyone who joins the waitlist gets it. The launch email goes to everyone with it.', 'popup-by-supsystic'), 'default' => 'waitlist', 'required' => true],
        ['key' => 'launch', 'type' => 'message', 'title' => __('The launch email', 'popup-by-supsystic'), 'default' => ['on' => 1, 'subject' => __('It’s here: our {label}', 'popup-by-supsystic'), 'body' => __("Hi {{contact.first_name|there}},\n\nThe wait is over: our {label} is here, and you're among the first to know.\n\nTake a look before everyone else does.", 'popup-by-supsystic')]],
      ],
      'journey' => [
        ['text' => __('Visitors see your launch popup', 'popup-by-supsystic')],
        ['text' => __('They join the waitlist and get a "You\'re on the waitlist" email', 'popup-by-supsystic'), 'when' => 'design:popup_free_launch_waitlist'],
        ['text' => __('They\'re saved in Contacts with the tag {start_tag}', 'popup-by-supsystic'), 'when' => 'design:popup_free_launch_waitlist'],
        ['text' => __('Its button takes them to {link}', 'popup-by-supsystic'), 'when' => 'design:popup_free_new_arrival'],
        ['text' => __('We write the launch email "{launch_subject}" to everyone tagged {start_tag}', 'popup-by-supsystic')],
        ['text' => __('On launch day you check it, send a test and send it. Nothing is sent by itself.', 'popup-by-supsystic')],
      ],
    ],

    'get_feedback' => [
      'eyebrow' => __('Nurture', 'popup-by-supsystic'),
      'title' => __('Get feedback', 'popup-by-supsystic'),
      'description' => __('A one-question survey. You read every answer; they get a thank-you, with a reward code if you like.', 'popup-by-supsystic'),
      'chips' => [__('Popup', 'popup-by-supsystic'), __('Form', 'popup-by-supsystic'), __('Email', 'popup-by-supsystic')],
      'minutes' => 2,
      'modules' => ['popup', 'form', 'contact'],
      'builder' => 'buildFeedback',
      'goal' => 'keep',
      'templates' => [
        'designs' => [
        ['popup' => 'popup_free_quick_survey', 'form' => 'form_free_quick_survey'],
        ],
        'emails' => ['contact' => 'email_free_feedback_thanks'],
      ],
      'name' => __('Feedback survey', 'popup-by-supsystic'),
      'people' => __('Answers', 'popup-by-supsystic'),
      'preview' => ['type' => 'popup', 'title' => __('How was your visit?', 'popup-by-supsystic'), 'text' => '', 'button' => __('Send', 'popup-by-supsystic')],
      'questions' => [
        $triggerQuestion('scroll'),
        ['key' => 'owner_email', 'type' => 'email', 'title' => __('Who should read the answers?', 'popup-by-supsystic'), 'help' => __('Each answer arrives by email. Leave empty to read them in Contacts only.', 'popup-by-supsystic'), 'default' => $owner],
        ['key' => 'code', 'type' => 'text', 'title' => __('Reward code (optional)', 'popup-by-supsystic'), 'help' => __('A discount code in the thank-you email. Leave empty to just say thank you.', 'popup-by-supsystic'), 'default' => ''],
        ['key' => 'thanks', 'type' => 'message', 'title' => __('What should they get straight away?', 'popup-by-supsystic'), 'toggle' => __('Send a thank-you email', 'popup-by-supsystic'), 'drop_empty' => true, 'tags_help' => __('[first_name] is replaced with their name. Your reward code shows under the text in a card with a button.', 'popup-by-supsystic'), 'default' => ['on' => 1, 'subject' => __('Thank you for your feedback', 'popup-by-supsystic'), 'body' => sprintf(__("Hi [first_name],\n\nThank you for taking a minute to tell us what you think. We read every answer and use it to make %s better.", 'popup-by-supsystic'), $site)]],
      ],
      'journey' => [
        ['text' => __('Visitors see a one-question survey', 'popup-by-supsystic')],
        ['text' => __('They pick an answer and can add a comment', 'popup-by-supsystic')],
        ['text' => __('You get each answer by email', 'popup-by-supsystic'), 'when' => 'owner_email'],
        ['text' => __('If they leave their email, they get your thank-you email', 'popup-by-supsystic'), 'when' => 'thanks_on'],
        ['text' => __('It includes the code {code}', 'popup-by-supsystic'), 'when' => 'thanks_on+code'],
        ['text' => __('Those who leave their email are saved in Contacts with the tag feedback and don\'t see the survey again', 'popup-by-supsystic')],
      ],
    ],
  ];
}

/**
 * CES 2.3.0: the FREE email designs the plays send in (packages email_free_*): a colour header with the purpose,
 * the step's message, a footer. accent / tint / ink / text are the design's colours for the message blocks. Used to draw the email preview while answering; the emails themselves are
 * built from the packages.
 */
function ppsgen_get_play_email_frames(): array
{
  return [
    'email_free_welcome' => ['accent' => '#4f46e5', 'tint' => '#eef0ff', 'ink' => '#1e1b4b', 'text' => '#374151', 'kicker' => 'WELCOME', 'title' => 'Welcome aboard!'],
    'email_free_enquiry_thanks' => ['accent' => '#2563eb', 'tint' => '#e8f2ff', 'ink' => '#0b2545', 'text' => '#334155', 'kicker' => 'MESSAGE RECEIVED', 'title' => 'Thanks for getting in touch'],
    'email_free_follow_up' => ['accent' => '#0f766e', 'tint' => '#e3f7f3', 'ink' => '#0b2e2a', 'text' => '#334c48', 'kicker' => 'JUST CHECKING IN', 'title' => 'Did you find what you needed?'],
    'email_free_discount_code' => ['accent' => '#c2410c', 'tint' => '#fff1ea', 'ink' => '#3b1a10', 'text' => '#4a3a33', 'kicker' => 'YOUR GIFT', 'title' => 'Here’s your discount code'],
    'email_free_review_request' => ['accent' => '#be185d', 'tint' => '#fff0f4', 'ink' => '#4a1027', 'text' => '#4b3a42', 'kicker' => 'A QUICK FAVOUR', 'title' => 'How did we do?'],
    'email_free_we_miss_you' => ['accent' => '#6d28d9', 'tint' => '#f4efff', 'ink' => '#2e1065', 'text' => '#3f3a4f', 'kicker' => 'IT’S BEEN A WHILE', 'title' => 'We miss you'],
    'email_free_quote_follow_up' => ['accent' => '#3f6212', 'tint' => '#eef7e4', 'ink' => '#1a2e05', 'text' => '#3a4430', 'kicker' => 'YOUR QUOTE', 'title' => 'Any questions about your quote?'],
    // FREE set 3
    'email_free_appointment_confirmed' => ['accent' => '#0f766e', 'tint' => '#e3f7f3', 'ink' => '#0b2e2a', 'text' => '#334c48', 'kicker' => 'BOOKING CONFIRMED', 'title' => 'Your appointment is booked'],
    'email_free_appointment_reminder' => ['accent' => '#b45309', 'tint' => '#fff4d6', 'ink' => '#3b2a05', 'text' => '#57492c', 'kicker' => 'SEE YOU SOON', 'title' => 'Your appointment is coming up'],
    'email_free_sale_announcement' => ['accent' => '#dc2626', 'tint' => '#fef2f2', 'ink' => '#450a0a', 'text' => '#4a3535', 'kicker' => 'THE SALE IS ON', 'title' => 'Up to 30% off — this week only'],
    'email_free_launch_live' => ['accent' => '#0f172a', 'tint' => '#f1f5f9', 'ink' => '#0f172a', 'text' => '#334155', 'kicker' => 'IT’S HERE', 'title' => 'It’s live — and you’re first in line'],
    'email_free_feedback_thanks' => ['accent' => '#0e7490', 'tint' => '#e6f6fa', 'ink' => '#083344', 'text' => '#334a52', 'kicker' => 'THANK YOU', 'title' => 'Thanks for your feedback'],
  ];
}
