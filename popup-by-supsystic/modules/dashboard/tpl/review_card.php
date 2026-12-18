<?php
/**
 * Review request card (PpsgenReviewRequest): "Is CES working well?" leads to the WordPress.org review form or to
 * support. The same card as in the other Supsystic plugins, in the CES colours (light and dark theme).
 * @var array $card
 */
if (!defined('ABSPATH') || empty($card) || !is_array($card)) {
  return;
}
?>
<section class="ppsgen-review" data-ppsgen-review data-ajax-url="<?php echo esc_url($card['ajaxUrl']); ?>" data-nonce="<?php echo esc_attr($card['nonce']); ?>" data-type="<?php echo esc_attr($card['type']); ?>" aria-label="<?php echo esc_attr__('Rate CES', 'popup-by-supsystic'); ?>">
  <div class="ppsgen-review-art" aria-hidden="true">
    <svg class="ppsgen-review-icon" viewBox="0 0 48 48" width="44" height="44" focusable="false">
      <rect x="7" y="10" width="34" height="24" rx="5" fill="#fff" fill-opacity=".18" stroke="#fff" stroke-width="2.4"/>
      <path d="M15 34l-3 6 9-6" fill="#fff" fill-opacity=".18" stroke="#fff" stroke-width="2.4" stroke-linejoin="round"/>
      <path d="M24 16.5l2 4.1 4.5.6-3.3 3.2.8 4.5-4-2.1-4 2.1.8-4.5-3.3-3.2 4.5-.6z" fill="#fff"/>
    </svg>
    <span class="ppsgen-review-badge">
      <svg viewBox="0 0 16 16" width="14" height="14" focusable="false"><path d="M3.5 8.3l3 3 6-6.6" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </span>
    <svg class="ppsgen-review-spark is-one" viewBox="0 0 10 10" width="12" height="12" focusable="false"><path d="M5 0l1.2 3.8L10 5 6.2 6.2 5 10 3.8 6.2 0 5l3.8-1.2z" fill="#ffc53d"/></svg>
    <svg class="ppsgen-review-spark is-two" viewBox="0 0 10 10" width="9" height="9" focusable="false"><path d="M5 0l1.2 3.8L10 5 6.2 6.2 5 10 3.8 6.2 0 5l3.8-1.2z" fill="#4ae8ea"/></svg>
    <svg class="ppsgen-review-spark is-three" viewBox="0 0 10 10" width="7" height="7" focusable="false"><path d="M5 0l1.2 3.8L10 5 6.2 6.2 5 10 3.8 6.2 0 5l3.8-1.2z" fill="#ffc53d"/></svg>
  </div>

  <div class="ppsgen-review-body" aria-live="polite">
    <div class="ppsgen-review-step is-active" data-review-step="ask">
      <p class="ppsgen-review-eyebrow"><?php echo esc_html($card['eyebrow']); ?></p>
      <h3 class="ppsgen-review-title"><?php echo esc_html($card['title']); ?></h3>
      <p class="ppsgen-review-text">
        <?php echo esc_html($card['text']); ?>
        <?php if (!empty($card['link'])) { ?>
          <a class="ppsgen-review-inline-link" href="<?php echo esc_url($card['link']); ?>"><?php echo esc_html($card['linkText']); ?> &rarr;</a>
        <?php } ?>
      </p>
      <div class="ppsgen-review-question"><?php esc_html_e('Is CES working well for you?', 'popup-by-supsystic'); ?></div>
      <div class="ppsgen-review-actions">
        <button type="button" class="ppsgen-review-btn is-primary" data-review-go="yes"><?php esc_html_e('Yes, it works great', 'popup-by-supsystic'); ?></button>
        <button type="button" class="ppsgen-review-btn" data-review-go="no"><?php esc_html_e('Not really', 'popup-by-supsystic'); ?></button>
      </div>
    </div>

    <div class="ppsgen-review-step" data-review-step="yes" hidden>
      <p class="ppsgen-review-eyebrow"><?php esc_html_e('Glad to hear it', 'popup-by-supsystic'); ?></p>
      <h3 class="ppsgen-review-title"><?php esc_html_e('Would you rate CES on WordPress.org?', 'popup-by-supsystic'); ?></h3>
      <p class="ppsgen-review-text"><?php esc_html_e('It takes about a minute. Your review helps other site owners find CES and keeps us improving it.', 'popup-by-supsystic'); ?></p>
      <div class="ppsgen-review-stars" aria-hidden="true">
        <?php for ($i = 1; $i <= 5; $i++) { ?>
          <svg class="ppsgen-review-star" style="--ppsgen-star: <?php echo (int) $i; ?>" viewBox="0 0 24 24" width="26" height="26" focusable="false"><path d="M12 2.6l2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.4l-5.8 3.1 1.1-6.5-4.7-4.6 6.5-.9z"/></svg>
        <?php } ?>
      </div>
      <div class="ppsgen-review-actions">
        <a class="ppsgen-review-btn is-primary" href="<?php echo esc_url($card['reviewUrl']); ?>" target="_blank" rel="noopener noreferrer" data-review-answer="rate">
          <?php esc_html_e('Write a review', 'popup-by-supsystic'); ?>
          <svg viewBox="0 0 16 16" width="13" height="13" aria-hidden="true" focusable="false"><path d="M6 3h7v7M13 3L5 11" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <button type="button" class="ppsgen-review-btn" data-review-answer="later"><?php esc_html_e('Not now', 'popup-by-supsystic'); ?></button>
        <button type="button" class="ppsgen-review-link" data-review-answer="done"><?php esc_html_e('I already did', 'popup-by-supsystic'); ?></button>
      </div>
    </div>

    <div class="ppsgen-review-step" data-review-step="no" hidden>
      <p class="ppsgen-review-eyebrow"><?php esc_html_e('We are here to help', 'popup-by-supsystic'); ?></p>
      <h3 class="ppsgen-review-title"><?php esc_html_e('Sorry it is not working the way you need', 'popup-by-supsystic'); ?></h3>
      <p class="ppsgen-review-text"><?php esc_html_e('Tell us what went wrong and our support team will help you sort it out.', 'popup-by-supsystic'); ?></p>
      <div class="ppsgen-review-actions">
        <a class="ppsgen-review-btn is-primary" href="<?php echo esc_url($card['supportUrl']); ?>" target="_blank" rel="noopener noreferrer" data-review-answer="support"><?php esc_html_e('Contact support', 'popup-by-supsystic'); ?></a>
        <button type="button" class="ppsgen-review-btn" data-review-answer="later"><?php esc_html_e('Not now', 'popup-by-supsystic'); ?></button>
        <a class="ppsgen-review-link" href="<?php echo esc_url($card['reviewUrl']); ?>" target="_blank" rel="noopener noreferrer" data-review-answer="rate"><?php esc_html_e('Leave a review anyway', 'popup-by-supsystic'); ?></a>
      </div>
    </div>

    <div class="ppsgen-review-step" data-review-step="thanks" hidden>
      <p class="ppsgen-review-eyebrow"><?php esc_html_e('Thank you', 'popup-by-supsystic'); ?></p>
      <h3 class="ppsgen-review-title"><?php esc_html_e('You made our day', 'popup-by-supsystic'); ?></h3>
      <p class="ppsgen-review-text"><?php esc_html_e('Every review helps the whole Supsystic team keep making CES better.', 'popup-by-supsystic'); ?></p>
    </div>

    <div class="ppsgen-review-step" data-review-step="support" hidden>
      <p class="ppsgen-review-eyebrow"><?php esc_html_e('Thank you', 'popup-by-supsystic'); ?></p>
      <h3 class="ppsgen-review-title"><?php esc_html_e('We will get it sorted', 'popup-by-supsystic'); ?></h3>
      <p class="ppsgen-review-text"><?php esc_html_e('Our support page is open in a new tab. Describe the problem and we will get back to you.', 'popup-by-supsystic'); ?></p>
    </div>
  </div>

  <button type="button" class="ppsgen-review-close" data-review-answer="close" aria-label="<?php echo esc_attr__('Dismiss', 'popup-by-supsystic'); ?>">
    <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false"><path d="M4 4l8 8M12 4l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
  </button>
</section>
