<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$options = $this->options;
$settings = !empty($options['settings']) ? $options['settings'] : '';
$prefix = 'data[form]';
$sprefix = 'data[form][settings]';
$component->setNamePrefix($prefix);
?>

<div class="ppsgenComponentsList">
  <h3><?php esc_html_e('General Options', 'popup-by-supsystic'); ?></h3>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Form is Enabled', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[active]', ['checked' => $component->value($options['active'] ?? null, '1'), 'class' => 'data-option-toggle-trigger']); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Form Name', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[name]', ['value' => $component->value($options['name'] ?? null), 'attrs' => ' ']); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Form Type', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[form_type]', [
        'options' => [
          'submit' => esc_html__('Simple submission Form', 'popup-by-supsystic'),
          'create_contact' => esc_html__('Create / Identify Contact Form', 'popup-by-supsystic'),
          'login' => esc_html__('Login Form for Worpdress', 'popup-by-supsystic'),
          'logout' => esc_html__('Logout Form for Worpdress', 'popup-by-supsystic'),
          'signup' => esc_html__('Signup Form for Wordpress', 'popup-by-supsystic'),
          'reset_password' => esc_html__('Reset Password Form for Wordpress', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenselect data-option-toggle-trigger',
        'selected' => $component->value($options['form_type'] ?? null, 'submit'),
      ]); ?>
    </div>
  </div>

  <?php $component->setNamePrefix($sprefix); ?>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Show Form restrictions', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e(
  'Select who can see the form. User Role filter will be available for logged-in users only.',
  'popup-by-supsystic',
); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->select('[form_restrictions]', [
        'options' => [
          'show_all' => esc_html__('Show to everyone (no restrictions)', 'popup-by-supsystic'),
          'show_logged_in' => esc_html__('Show only to logged-in users', 'popup-by-supsystic'),
          'show_guests' => esc_html__('Show only to guests (not logged-in)', 'popup-by-supsystic'),
          'show_not_submitted' => esc_html__('Show only to users who have not submitted the form (by user ID, IP, or cookie)', 'popup-by-supsystic'),
        ],
        'class' => 'ppsgenselect data-option-toggle-trigger',
        'selected' => $component->value($settings['form_restrictions'] ?? null, 'show_all'),
      ]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[form_restrictions]" data-toggle-val="show_logged_in, show_not_submitted">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Show FORM for Specific User Roles', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php
      $userRoles = array_reverse(wp_roles()->get_names(), true);
      $userRoles = ['show_all' => esc_html__('Show to every roles', 'popup-by-supsystic')] + $userRoles;
      $component->selectmultiple('[form_restrictions_user_roles][]', [
        'options' => $userRoles,
        'class' => 'ppsgenselect',
        'selected' => !empty($settings['form_restrictions_user_roles']) ? $settings['form_restrictions_user_roles'] : ['show_all'],
      ]);
      ?>
    </div>
  </div>

  <?php include PPSGEN_PLUGIN_DIR . 'modules/contact/tpl/audience_rows.php'; ?>

  <?php include PPSGEN_PLUGIN_DIR . 'modules/form/tpl/edit_options_where.php'; ?>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Form CLASS (optional)', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[form_class]', ['value' => $component->value($settings['form_class'] ?? null)]); ?>
    </div>
  </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Form ID (optional)', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[form_id]', ['value' => $component->value($settings['form_id'] ?? null)]); ?>
    </div>
  </div>

  <div data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[form_type]" data-toggle-val="login">
    <h3><?php esc_html_e('Login Form Fields & Options', 'popup-by-supsystic'); ?></h3>
    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Email (required)', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->select('[logform_field_email]', [
          'options' => $this->allContactFields,
          'class' => '',
          'selected' => $component->value($settings['logform_field_email'] ?? null, 'email'),
        ]); ?>
      </div>
    </div>
    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Password (required)', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->select('[logform_field_password]', [
          'options' => $this->allContactFields,
          'class' => '',
          'selected' => $component->value($settings['logform_field_password'] ?? null, 'password'),
        ]); ?>
      </div>
    </div>
  </div>

  <div data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[form_type]" data-toggle-val="create_contact">

    <h3><?php esc_html_e('Create / Identify Contact Form Fields & Options', 'popup-by-supsystic'); ?></h3>

    <div class="ppsgen-help-text-title"><span class="dashicons dashicons-welcome-learn-more"></span> Contact Create / Identify Form – Logic Overview
      <div class="ppsgen-help-text-btn" data-show="create_contact_logic_overview">Read More</div>
    </div>

    <div class="ppsgen-help-text" data-show="create_contact_logic_overview">
      <p><?php esc_html_e('This form creates a new contact or links a submission to an existing contact based on the email provided and user login status.', 'popup-by-supsystic'); ?></p>

      <h4><?php esc_html_e('If the user is logged in:', 'popup-by-supsystic'); ?></h4>
      <ul>
        <li><?php esc_html_e('If the email matches the user’s email, the contact is verified automatically.', 'popup-by-supsystic'); ?></li>
        <li><?php esc_html_e('If a contact exists:', 'popup-by-supsystic'); ?>
          <ul>
            <li><?php esc_html_e('You can update contact fields or only save the submission.', 'popup-by-supsystic'); ?></li>
          </ul>
        </li>
        <li><?php esc_html_e('If no contact exists, a new verified contact is created.', 'popup-by-supsystic'); ?></li>
        <li><?php esc_html_e('The submission is always saved and linked to the contact.', 'popup-by-supsystic'); ?></li>
      </ul>

      <h4><?php esc_html_e('If the user is not logged in:', 'popup-by-supsystic'); ?></h4>
      <ul>
        <li><?php esc_html_e('The system checks for a contact by email (default).', 'popup-by-supsystic'); ?></li>
        <li><?php esc_html_e('If a contact exists, the submission is linked to it with "unverified_submit" field flag.', 'popup-by-supsystic'); ?></li>
        <li><?php esc_html_e('If no contact exists, a new contact is created with unverified contact flag.', 'popup-by-supsystic'); ?></li>
      </ul>

      <p><b><?php esc_html_e('You can verify submits and contact by handle confirmation in Form/Contact (Submits Tab).', 'popup-by-supsystic'); ?></b></p>

    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Email Field in Form (required)', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Form field that contains the contact email.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->select('[form_logic_email_field]', [
          'options' => $this->allContactFields,
          'class' => '',
          'selected' => $component->value($settings['form_logic_email_field'] ?? null),
        ]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Form Logic', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Choose what the form should do when Contact is Identified.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->select('[form_logic]', [
          'options' => ['change_contact_field' => __('Change Contact Field (if user logged in)', 'popup-by-supsystic'), 'add_submit' => __('Add submit to Contact (dont change fields)', 'popup-by-supsystic')],
          'selected' => $component->value($settings['form_logic'] ?? 'add_submit'),
          'class' => 'data-option-toggle-trigger',
        ]); ?>
        <span><?php esc_html_e('* If no contact is identified by email, a new contact is always created.', 'popup-by-supsystic'); ?></span>
      </div>
    </div>

    <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[form_logic]" data-toggle-val="change_contact_field">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Fields to Update Contact', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Select fields to update in contact. Leave empty to update all fields.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
      <?php $component->selectmultiple('[form_logic_update_fields][]', [
        'options' => $this->allContactFields,
        'selected' => !empty($settings['form_logic_update_fields']) ? $settings['form_logic_update_fields'] : [],
        'class' => 'ppsgenselect',
      ]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Ask people to confirm their email (double opt-in)', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('The contact is saved straight away, but the form\'s tags (and the automations and lists they feed) are only added after the person clicks the link in the confirmation email.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->checkboxToggle('[contact_email_confirmation]', ['checked' => $component->value($settings['contact_email_confirmation'] ?? null, '0'), 'class' => 'data-option-toggle-trigger']); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[contact_email_confirmation]" data-toggle-val="1">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Confirmation email subject', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->text('[contact_email_confirmation_subject]', ['value' => $component->value($settings['contact_email_confirmation_subject'] ?? null, __('Please confirm your email', 'popup-by-supsystic'))]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[contact_email_confirmation]" data-toggle-val="1">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Confirmation email text', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Supports [website_name], [user_email], your field slugs such as [first_name], and [activation_link], which must stay in the text.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php wp_editor(
          isset($settings['html_contact_email_confirmation_text'])
            ? $this->getFrame()->core('helper')->wpKses($settings['html_contact_email_confirmation_text'])
            : __('Hi,<br><br>Thanks for signing up with [website_name]. Please confirm your email address by clicking the link below:<br><br><a href="[activation_link]">Confirm my email</a>', 'popup-by-supsystic'),
          'wp_editor_contact_email_confirmation',
          [
            'textarea_name' => $sprefix . '[html_contact_email_confirmation_text]',
            'wpautop' => false,
            'textarea_rows' => 6,
            'media_buttons' => false,
            'teeny' => true,
            'tinymce' => true,
            'quicktags' => true,
          ],
        ); ?>
      </div>
    </div>

  </div>

  <div data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[form_type]" data-toggle-val="signup">
    <h3><?php esc_html_e('Signup Form Fields & Options', 'popup-by-supsystic'); ?></h3>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('User Login (required)', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
      <?php $component->select('[regform_user_login]', [
        'options' => $this->allContactFields,
        'class' => '',
        'selected' => $component->value($settings['regform_user_login'] ?? null, 'user_login'),
      ]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Email (required)', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
      <?php $component->select('[regform_field_email]', [
        'options' => $this->allContactFields,
        'class' => '',
        'selected' => $component->value($settings['regform_field_email'] ?? null, 'email'),
      ]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Password (required)', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
      <?php $component->select('[regform_field_password]', [
        'options' => $this->allContactFields,
        'class' => '',
        'selected' => $component->value($settings['regform_field_password'] ?? null, 'password'),
      ]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('First Name (optional)', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
      <?php $component->select('[regform_first_name]', [
        'options' => $this->allContactFields,
        'class' => '',
        'selected' => $component->value($settings['regform_first_name'] ?? null, 'first_name'),
      ]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Last Name (optional)', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
      <?php $component->select('[regform_last_name]', [
        'options' => $this->allContactFields,
        'class' => '',
        'selected' => $component->value($settings['regform_last_name'] ?? null, 'last_name'),
      ]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Nick Name (optional)', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
      <?php $component->select('[regform_nick_name]', [
        'options' => $this->allContactFields,
        'class' => '',
        'selected' => $component->value($settings['regform_nick_name'] ?? null, ''),
      ]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Display Name (optional)', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->select('[regform_display_name]', [
          'options' => $this->allContactFields,
          'class' => '',
          'selected' => $component->value($settings['regform_display_name'] ?? null, ''),
        ]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Select role for new WP user', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->select('[regform_role]', [
          'options' => array_reverse(wp_roles()->get_names(), true),

          'selected' => $component->value($settings['regform_role'] ?? null, 'subscriber'),
        ]); ?>
      </div>
    </div>

  </div>

  <div data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[form_type]" data-toggle-val="reset_password">

    <h3><?php esc_html_e('Reset Password Form Fields & Options', 'popup-by-supsystic'); ?></h3>
    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Email (required)', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->select('[resform_field_email]', [
          'options' => $this->allContactFields,
          'class' => '',
          'selected' => $component->value($settings['resform_field_email'] ?? null, 'email'),
        ]); ?>
      </div>
    </div>
  </div>

  <h3><?php esc_html_e('Submit Options', 'popup-by-supsystic'); ?></h3>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Redirect Link after Success Submit', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[redirect_link]', ['value' => $component->value($settings['redirect_link'] ?? null, '/'), 'attrs' => '']); ?>
    </div>
  </div>

  <?php
  // CES 2.3.0 webhook (Free): every send also goes to a URL as JSON (Zapier, Make or your own app), in the background
  $cesWhLast = !empty($options['id']) ? get_option('ppsgen_form_webhook_last_' . (int) $options['id']) : null;
  ?>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Also send to a webhook', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Each send also goes to a URL as JSON: the answers, the contact id, the page and the time. Works with Zapier, Make and your own apps.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->checkboxToggle('[webhook_on]', ['checked' => $component->value($settings['webhook_on'] ?? null, '0') === '1', 'class' => 'data-option-toggle-trigger']); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[webhook_on]" data-toggle-val="1">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Webhook URL', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[webhook_url]', ['value' => $component->value($settings['webhook_url'] ?? null, ''), 'attrs' => 'placeholder="https://hooks.zapier.com/…" spellcheck="false"']); ?>
      <?php if (is_array($cesWhLast) && !empty($cesWhLast['time'])) { ?>
        <div class="ppsgenComponentOptionNoticeUnder cesWhLast<?php echo !empty($cesWhLast['ok']) ? ' cesWhOk' : ' cesWhErr'; ?>">
          <?php
          /* translators: 1: date and time, 2: HTTP status or error */
          echo esc_html(sprintf(__('Last send: %1$s — %2$s', 'popup-by-supsystic'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $cesWhLast['time']), !empty($cesWhLast['ok']) ? sprintf(__('delivered (HTTP %d)', 'popup-by-supsystic'), (int) $cesWhLast['code']) : sprintf(__('not delivered (%s), tried again after 5 and 30 minutes', 'popup-by-supsystic'), (string) $cesWhLast['error'])));
          ?>
        </div>
      <?php } ?>
    </div>
  </div>
  <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[webhook_on]" data-toggle-val="1">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Secret (optional)', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Sent as the X-CES-Secret header; X-CES-Signature is the HMAC-SHA256 of the body with it, so your app can check the request.', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php ppsgen_render_secret_input($component, '[webhook_secret]', (string) $component->value($settings['webhook_secret'] ?? null, '')); ?>
    </div>
  </div>
  <?php
  // CES 2.3.0 partial entries (PRO)
  if (function_exists('ppsgen_render_form_partial_row')) {
    ppsgen_render_form_partial_row($component, (array) $settings, false);
  }
  // CES 2.3.0 back in stock / price drop (PRO, works with WooCommerce)
  if (function_exists('ppsgen_render_form_watch_row')) {
    ppsgen_render_form_watch_row($component, (array) $settings, false);
  }
  // CES 2.3.0 unique coupons (works with WooCommerce)
  if (function_exists('ppsgen_render_form_coupon_rows')) {
    ppsgen_render_form_coupon_rows($component, (array) $settings, $sprefix, false);
  }
  ?>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Success message text after form submission', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php wp_editor(isset($settings['html_success_msg']) ? $this->getFrame()->core('helper')->wpKses($settings['html_success_msg']) : esc_html__('Thank you! Form has been successfully submitted.', 'popup-by-supsystic'), 'wp_editor_success_msg', [
        'textarea_name' => $sprefix . '[html_success_msg]',
        'wpautop' => false,
        'textarea_rows' => 6,
        'media_buttons' => true,
        'teeny' => false,
        'tinymce' => true,
        'quicktags' => true,
      ]); ?>
    </div>
  </div>

  <div data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[form_type]" data-toggle-val="signup">

    <h4><?php esc_html_e('Contact Processing on submit', 'popup-by-supsystic'); ?></h4>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Create New Contact with Fields from Submitted Form Data', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->checkboxToggle('[contact_handle_signup]', ['checked' => $component->value($settings['contact_handle_signup'] ?? null), 'class' => 'data-option-toggle-trigger']); ?>
      </div>
    </div>

  </div>

  <?php // CES 2.3.0: "What to do with the contact" (tags, manual lists, the automations they start), shown in After submit ?>
  <?php include PPSGEN_PLUGIN_DIR . 'modules/form/tpl/edit_options_contact.php'; ?>

  <div data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[form_type]" data-toggle-val="submit, create_contact, signup, reset_password">

    <h3><?php esc_html_e('SMTP / IMAP Config', 'popup-by-supsystic'); ?></h3>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('SMTP / IMAP Config', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Which mail configuration should be used for emails sent by this form?', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->select('[mail_config_id]', ['options' => $this->getFrame()->getModule('dashboard')->getModel()->getMailConfigOptions(true), 'class' => '', 'selected' => $component->value($settings['mail_config_id'] ?? null, '')]); ?>
      </div>
    </div>

    <h3><?php esc_html_e('Template for Email', 'popup-by-supsystic'); ?></h3>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Email Template', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Predefined Email Template from Email Campaigns & Automations Module', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php if (!empty($this->getFrame()->getModule('eca'))) { ?>
          <?php
          $templateList = $this->getFrame()->getModule('eca')->getModel()->getTemplatesList(true);
          $templateList = [0 => ''] + $templateList;
          ?>
          <?php $component->select('[template_id]', ['options' => $templateList, 'class' => '', 'selected' => $component->value($settings['template_id'] ?? null, '')]); ?>
        <?php } else { ?>
          <?php esc_html_e('Activate the Email Campaigns and Automations module to use predefined templates.', 'popup-by-supsystic'); ?>
        <?php } ?>
      </div>
    </div>

    <h3><?php esc_html_e('Send Form Data to Admin Email Options', 'popup-by-supsystic'); ?></h3>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Send submitted form data to email', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e(
  'Enable this option to send submitted form data to specified email addresses. You can use field placeholders like [slug_field_1], [slug_field_2] in the message body.',
  'popup-by-supsystic',
); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->checkboxToggle('[send_admin]', ['checked' => $component->value($settings['send_admin'] ?? null), 'class' => 'data-option-toggle-trigger']); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[send_admin]" data-toggle-val="1">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Email Recipients', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('List of email addresses to receive the form data. Use , symbol as separator.', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->email('[send_admin_email]', ['value' => $component->value($settings['send_admin_email'] ?? null), 'attrs' => 'multiple ']); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[send_admin]" data-toggle-val="1">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Email Subject', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Subject of the email. Supports placeholders like [slug_field_1], [slug_field_2]', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->text('[send_admin_subject]', ['value' => $component->value($settings['send_admin_subject'] ?? null)]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[send_admin]" data-toggle-val="1">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Email Body', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Message content. Use placeholders to include field values', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php wp_editor(isset($settings['html_send_admin_text']) ? $this->getFrame()->core('helper')->wpKses($settings['html_send_admin_text']) : '', 'wp_editor_send_admin_text', [
          'textarea_name' => $sprefix . '[html_send_admin_text]',
          'wpautop' => false,
          'textarea_rows' => 6,
          'media_buttons' => true,
          'teeny' => false,
          'tinymce' => true,
          'quicktags' => true,
        ]); ?>
      </div>
    </div>

    <h3><?php esc_html_e('Send to Contact Email Options', 'popup-by-supsystic'); ?></h3>

    <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Send success message to Contact email', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e(
  'Enable this option to send submitted form data to specified email addresses. You can use field placeholders like [slug_field_1], [slug_field_2] in the message body.',
  'popup-by-supsystic',
); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->checkboxToggle('[send_contact]', ['checked' => $component->value($settings['send_contact'] ?? null), 'class' => 'data-option-toggle-trigger']); ?>
      </div>
    </div>

    <div data-toggle-name="<?php ppsgen_esc_attr($prefix); ?>[form_type]" data-toggle-val="submit, create_contact">
      <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[send_contact]" data-toggle-val="1">
        <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Contact Email Field', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Form field that contains the contact email.', 'popup-by-supsystic'); ?>"></div>
        <div class="ppsgenComponentOption">
          <?php $component->select('[send_contact_email_field]', [
            'options' => $this->allContactFields,
            'class' => '',
            'selected' => $component->value($settings['send_contact_email_field'] ?? null),
          ]); ?>
        </div>
      </div>
    </div>

    <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[send_contact]" data-toggle-val="1">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Email Subject', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Subject of the email. Supports placeholders like [slug_field_1], [slug_field_2]', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->text('[send_contact_subject]', ['value' => $component->value($settings['send_contact_subject'] ?? null)]); ?>
      </div>
    </div>

    <div class="ppsgenComponentRow" data-toggle-name="<?php ppsgen_esc_attr($sprefix); ?>[send_contact]" data-toggle-val="1">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Email Body', 'popup-by-supsystic'); ?>" data-notice-label-desc="<?php esc_attr_e('Message content. Use placeholders to include field values', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php wp_editor(isset($settings['html_send_contact_text']) ? $this->getFrame()->core('helper')->wpKses($settings['html_send_contact_text']) : '', 'wp_editor_send_contact_text', [
          'textarea_name' => $sprefix . '[html_send_contact_text]',
          'wpautop' => false,
          'textarea_rows' => 6,
          'media_buttons' => true,
          'teeny' => false,
          'tinymce' => true,
          'quicktags' => true,
        ]); ?>
      </div>
    </div>

  </div>

  <?php if (!empty($options['obj_id'])) { ?>
  <h3><?php esc_html_e('Date Info', 'popup-by-supsystic'); ?></h3>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Date Time Created', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[created_at]', ['value' => $component->value($options['created_at'] ?? null), 'attrs' => 'readonly ']); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Date Time Updated', 'popup-by-supsystic'); ?>"></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[updated_at]', ['value' => $component->value($options['updated_at'] ?? null), 'attrs' => 'readonly ']); ?>
    </div>
  </div>
  <?php } ?>

</div>
