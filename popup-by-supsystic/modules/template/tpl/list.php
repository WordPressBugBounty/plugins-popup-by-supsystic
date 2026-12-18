<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$templateType = $this->templateType;
$templateTypeList = $this->getModel()->templateTypeList();
if (!array_key_exists($templateType, $templateTypeList)) {
  return '';
}
// FREE first, then PRO themes grouped by topic (holidays by the calendar, then sales, leads, industries)
$templateList = $this->getModel()->getSortedTemplateList();
$templateList = array_values(array_filter($templateList, function ($tpl) use ($templateType) {
  return in_array($templateType, $tpl['module']);
}));
// Same rule as installing: PRO templates need an active PRO licence (a lapsed one keeps existing items only)
$ls = function_exists('ppsgen_is_pro_license_active') && ppsgen_is_pro_license_active();
?>
<?php
$typeLabel = $templateTypeList[$templateType];
$typeNoun = strtolower($typeLabel);
// "Start from scratch": the empty editor of this type (what an empty template code did)
$blankUrls = [
  'form' => admin_url('admin.php?page=ppsgen&tab=form_edit'),
  'popup' => admin_url('admin.php?page=ppsgen&tab=popup_edit'),
  'email_template' => admin_url('admin.php?page=ppsgen&tab=eca_template_edit'),
];
?>
<div class="ppsgenTpl" data-type="<?php echo esc_attr($templateType); ?>">

<div class="ppsgenTplHead">
  <div class="ppsgenTplHeadText">
    <h2 class="ppsgenTplHeadTitle">
      <?php
      /* translators: %s: popup / form / email template */
      echo esc_html(sprintf(__('New %s: choose a template', 'popup-by-supsystic'), $typeNoun));
      ?>
    </h2>
    <p class="ppsgenTplHeadLead"><?php esc_html_e('Click a design to see it large and start from it. Texts, colours, fields and everything else can be changed later.', 'popup-by-supsystic'); ?></p>
  </div>
  <a class="ppsgenTplBlankBtn" href="<?php echo esc_url($blankUrls[$templateType] ?? admin_url('admin.php?page=ppsgen')); ?>">
    <span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e('Start from scratch', 'popup-by-supsystic'); ?>
  </a>
</div>

<?php // Create dialog: the chosen template large, its name and one button (Enter creates, Esc closes, arrows browse) ?>
<div class="ppsgenTplModal" id="ppsgenTplModal" hidden>
  <div class="ppsgenTplModalBackdrop" data-tpl-close></div>
  <div class="ppsgenTplModalDialog" role="dialog" aria-modal="true" aria-labelledby="ppsgenTplModalTitle">
    <button type="button" class="ppsgenTplModalClose" data-tpl-close aria-label="<?php esc_attr_e('Close', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-no-alt"></span></button>
    <div class="ppsgenTplModalStage">
      <button type="button" class="ppsgenTplModalNav ppsgenTplModalPrev" data-tpl-step="-1" aria-label="<?php esc_attr_e('Previous template', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-arrow-left-alt2"></span></button>
      <div class="ppsgenTplModalShot"><img src="" alt="" /></div>
      <button type="button" class="ppsgenTplModalNav ppsgenTplModalNext" data-tpl-step="1" aria-label="<?php esc_attr_e('Next template', 'popup-by-supsystic'); ?>"><span class="dashicons dashicons-arrow-right-alt2"></span></button>
    </div>
    <div class="ppsgenTplModalSide">
      <div class="ppsgenTplModalEyebrow">
        <?php
        /* translators: %s: Popup / Form / Email Template */
        echo esc_html(sprintf(__('%s template', 'popup-by-supsystic'), $typeLabel));
        ?>
      </div>
      <h3 class="ppsgenTplModalTitle" id="ppsgenTplModalTitle"></h3>
      <ul class="ppsgenTplModalTags"></ul>
      <p class="ppsgenTplModalNote"><?php esc_html_e('After creating, the editor opens: change texts, colours, fields, when and where it shows.', 'popup-by-supsystic'); ?></p>
      <form method="POST" id="ppsgenTemplateAdd" class="ppsgenTplModalForm">
        <label class="ppsgenTplModalLabel" for="template_name">
          <?php
          /* translators: %s: popup / form / email template */
          echo esc_html(sprintf(__('Name of the new %s', 'popup-by-supsystic'), $typeNoun));
          ?>
        </label>
        <input type="text" required name="template_name" id="template_name" maxlength="190" autocomplete="off" value="">
        <input type="hidden" name="template_type" id="template_type" value="<?php echo esc_attr($templateType); ?>">
        <input type="hidden" name="template_code" id="template_code" value="">
        <input type="hidden" name="plugin" value="<?php ppsgen_esc_attr(PPSGEN_PLUGIN_SHORTNAME); ?>">
        <button type="submit" name="template_submit" id="template_submit" class="ppsgenTplCreateBtn">
          <span class="ppsgenTplCreateBtnText">
            <?php
            /* translators: %s: popup / form / email template */
            echo esc_html(sprintf(__('Create %s', 'popup-by-supsystic'), $typeNoun));
            ?>
          </span>
          <span class="ppsgenTplSpinner" aria-hidden="true"></span>
        </button>
        <p class="ppsgenTplModalError" role="alert" hidden></p>
      </form>
      <p class="ppsgenTplModalHint"><span><kbd>Enter</kbd> <?php esc_html_e('create', 'popup-by-supsystic'); ?></span> &middot; <span><kbd>&larr;</kbd> <kbd>&rarr;</kbd> <?php esc_html_e('other templates', 'popup-by-supsystic'); ?></span> &middot; <span><kbd>Esc</kbd> <?php esc_html_e('close', 'popup-by-supsystic'); ?></span></p>
    </div>
  </div>
</div>

<?php // PRO offer for a PRO template (popups, forms and email templates share the premium look) ?>
<div class="ppsgenTemplateProOfferPopup ppsgenTemplateProOfferPopupLux" id="ppsgenTemplateProOfferPopup" style="display:none;" data-offer-url="https://supsystic.com/plugins/wordpress-popup-plugin/?utm_source=ces_plugin&amp;utm_medium=feature&amp;utm_campaign=templates_pro">
  <div class="ppsgenTemplateProOfferPopupBackdrop"></div>
  <div class="ppsgenTemplateProOfferPopupDialog" role="dialog" aria-modal="true" aria-labelledby="ppsgenTemplateProOfferPopupTitle">
    <a class="ppsgenTemplateProOfferPopupClose" href="#" aria-label="<?php esc_attr_e('Close popup', 'popup-by-supsystic'); ?>">
      <span class="dashicons dashicons-no-alt"></span>
    </a>
    <div class="ppsgenTemplateProOfferPopupMain">
      <div class="ppsgenTemplateProOfferPopupEyebrow"><span class="dashicons dashicons-star-filled" aria-hidden="true"></span><?php esc_html_e('This one comes with PRO', 'popup-by-supsystic'); ?></div>
      <h3 class="ppsgenTemplateProOfferPopupTitle" id="ppsgenTemplateProOfferPopupTitle"><?php esc_html_e('Skip the design work with the full template library', 'popup-by-supsystic'); ?></h3>
      <p class="ppsgenTemplateProOfferPopupText"><?php esc_html_e('The free templates cover every play. PRO adds more styles and specialist designs ready to use, so you don’t have to build them yourself, plus everything else PRO does for growing sites.', 'popup-by-supsystic'); ?></p>
      <ul class="ppsgenTemplateProOfferPopupList">
        <li><?php esc_html_e('Premium high-CVR templates for forms, popups, and emails', 'popup-by-supsystic'); ?></li>
        <li><?php esc_html_e('Advanced CRM fields: files, maps, taxonomies, WooCommerce products, attributes, categories, and tags', 'popup-by-supsystic'); ?></li>
        <li><?php esc_html_e('Run as many automations at once as you need, with deeper campaign controls', 'popup-by-supsystic'); ?></li>
        <li><?php esc_html_e('GeoLite IP recognition, internal API for custom integrations, and extra premium modules', 'popup-by-supsystic'); ?></li>
      </ul>
    </div>
    <div class="ppsgenTemplateProOfferPopupAside">
      <?php // The template that was clicked (filled in by backend.list.js): seeing what you get is the best argument ?>
      <figure class="ppsgenTemplateProOfferPopupPreview" hidden>
        <img src="" alt="" />
        <figcaption></figcaption>
      </figure>
      <div class="ppsgenTemplateProOfferPopupPrice">
        <span class="ppsgenTemplateProOfferPopupPriceLabel"><?php esc_html_e('Yearly licence · 1 site', 'popup-by-supsystic'); ?></span>
        <span class="ppsgenTemplateProOfferPopupPriceValue"><strong>$59</strong> / year</span>
        <span class="ppsgenTemplateProOfferPopupPriceMeta"><?php esc_html_e('renews at $49 a year · 30-day money-back guarantee', 'popup-by-supsystic'); ?></span>
      </div>
      <div class="ppsgenTemplateProOfferPopupActions">
        <a class="ppsgenTemplateProOfferPopupBtn ppsgenTemplateProOfferPopupBtnPrimary" href="#" data-action="activate">
          <span class="dashicons dashicons-superhero-alt"></span>
          <?php echo esc_html(ppsgen_pro_cta_text()); ?>
        </a>
        <a class="ppsgenTemplateProOfferPopupBtn ppsgenTemplateProOfferPopupBtnSecondary" href="#" data-action="dismiss">
          <span class="dashicons dashicons-dismiss"></span>
          <?php esc_html_e('Maybe Later', 'popup-by-supsystic'); ?>
        </a>
      </div>
    </div>
  </div>
</div>

<div class="ppsgenTplBar">
  <label class="ppsgenTplSearch">
    <span class="dashicons dashicons-search" aria-hidden="true"></span>
    <input type="search" id="ppsgenTplSearch" placeholder="<?php esc_attr_e('Search templates', 'popup-by-supsystic'); ?>" autocomplete="off" aria-label="<?php esc_attr_e('Search templates', 'popup-by-supsystic'); ?>">
  </label>
<div class="ppsgenTemplateFilter">
  <span class="ppsgenFilterBtn active" data-tag="all"><?php esc_html_e('All', 'popup-by-supsystic'); ?></span>
  <?php
  $allTags = [];
  foreach ($templateList as $tpl) {
    $allTags = array_merge($allTags, $tpl['tags']);
  }
  // The feature filter is always offered for popups, even before any template has it
  if ($templateType === 'popup') {
    $allTags[] = 'With Forms';
  }
  $allTags = array_values(array_unique($allTags));
  // With PRO every template is open: no FREE / PRO split to filter by
  if ($ls) {
    $allTags = array_values(array_diff($allTags, ['FREE', 'PRO']));
  }
  // Broad filters first (FREE, PRO, First Steps, Holidays…), narrow ones (industries, technical) last
  $tagRank = array_flip($this->getModel()->getTemplateTagOrder());
  usort($allTags, function ($a, $b) use ($tagRank) {
    return ($tagRank[$a] ?? PHP_INT_MAX) <=> ($tagRank[$b] ?? PHP_INT_MAX) ?: strcmp($a, $b);
  });
  foreach ($allTags as $tag): ?>
  <span class="ppsgenFilterBtn" data-tag="<?php echo esc_attr($tag); ?>"><?php echo esc_html($tag); ?></span>
  <?php endforeach;
  ?>
</div>
</div>

<div class="ppsgenTemplateEmpty" style="display:none;"><?php esc_html_e('No templates match. Try another word or filter.', 'popup-by-supsystic'); ?></div>

<div class="ppsgenTemplateGrid">
  <?php foreach ($templateList as $template):

    $isPro = $template['pro'];
    $locked = !$ls && $isPro;
    $previewUrl = PPSGEN_MODULES_URL . '/template/assets/img/' . $template['preview'];
    $features = isset($template['features']) && is_array($template['features']) ? $template['features'] : [];
    $shownTags = array_values(array_diff($template['tags'], ['FREE', 'PRO']));
    ?>
  <div class="ppsgenTemplateCard<?php echo $locked ? ' ppsgenProInactive' : ''; ?>" tabindex="0" role="button" data-tags="<?php echo esc_attr(implode(', ', $template['tags'])); ?>" data-shown-tags="<?php echo esc_attr(implode('|', $shownTags)); ?>" data-code="<?php echo esc_attr($template['code']); ?>" data-name="<?php echo esc_attr($template['name']); ?>" data-is-pro="<?php echo !empty($isPro) ? '1' : '0'; ?>">
    <div class="ppsgenTemplatePreview">
      <img src="<?php echo esc_url($previewUrl); ?>" alt="<?php echo esc_attr($template['name']); ?>" loading="lazy" />
      <?php if ($locked): // The PRO mark only as an offer: never while PRO is active ?>
      <div class="ppsgenProBadge cesProChip"><?php esc_html_e('PRO', 'popup-by-supsystic'); ?></div>
      <?php endif; ?>
      <span class="ppsgenTplHover" aria-hidden="true"><?php $locked ? esc_html_e('Get it with PRO', 'popup-by-supsystic') : esc_html_e('Preview & use', 'popup-by-supsystic'); ?></span>
    </div>
    <div class="ppsgenTplCardFoot">
      <div class="ppsgenTemplateTitle"><?php echo esc_html($template['name']); ?></div>
      <?php if (in_array('form', $features, true)): ?>
      <span class="ppsgenTplFeature ppsgenTplFeatureForm" title="<?php esc_attr_e('With form', 'popup-by-supsystic'); ?>" aria-label="<?php esc_attr_e('With form', 'popup-by-supsystic'); ?>">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2.5"/><path d="M8 8h8M8 12h8"/><rect x="8" y="15.5" width="5" height="2.5" rx="1" class="ppsgenTplFeatureFill"/></svg>
      </span>
      <?php endif; ?>
    </div>
  </div>
  <?php
  endforeach; ?>
</div>

</div>
