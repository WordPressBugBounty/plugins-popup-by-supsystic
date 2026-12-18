<?php

if (!defined('ABSPATH')) {
  exit();
}

class CfImportSubmoduleViewPpsgen extends BaseViewPpsgen
{
  public function renderImportPage($params)
  {
    $model = $this->getModel();
    $request = $this->getFrame()->core('request');
    $scan = $model->scan();
    $preselect = array_values(array_filter(array_map('intval', explode(',', (string) $request->getVar('ids', 'get')))));
    $this->assign([
      'scan' => $scan,
      'fromCf' => sanitize_key((string) $request->getVar('from', 'get')) === 'cfs',
      'preselect' => $preselect,
      'formsUrl' => admin_url('admin.php?page=ppsgen&tab=form_list'),
      'templatesUrl' => admin_url('admin.php?page=ppsgen&tab=template_add&template_type=form'),
    ]);
    // The list is drawn by the script from this data (the same data the AJAX calls return)
    wp_add_inline_script('ppsgen-backend-cf-import', 'window.ppsgenCfImportData = ' . wp_json_encode(['scan' => $scan, 'preselect' => $preselect], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
    return $this->renderTpl('import', 'form', 'cf_import');
  }

  public function renderBanner(int $count): string
  {
    $this->assign(['count' => $count, 'url' => CfImportSubmodulePpsgen::getPageUrl()]);
    return (string) $this->renderTpl('banner', 'form', 'cf_import');
  }

  public function getJsStrings(): array
  {
    return [
      'moveAll' => __('Move all forms', 'popup-by-supsystic'),
      'moveAllN' => __('Move all %d forms', 'popup-by-supsystic'),
      'moveSelected' => __('Move selected (%d)', 'popup-by-supsystic'),
      'moving' => __('Moving your forms…', 'popup-by-supsystic'),
      'progressForms' => __('Moving… forms: %1$s of %2$s', 'popup-by-supsystic'),
      'progressSubs' => __('submissions: %1$s of %2$s', 'popup-by-supsystic'),
      'stopped' => __('The move stopped: the server did not answer. Everything moved so far is kept; continue to move the rest.', 'popup-by-supsystic'),
      'continueMove' => __('Continue', 'popup-by-supsystic'),
      'moved' => __('Moved', 'popup-by-supsystic'),
      'ready' => __('Ready to move', 'popup-by-supsystic'),
      'inactive' => __('Off in Contact Form', 'popup-by-supsystic'),
      'openInCes' => __('Open in CES', 'popup-by-supsystic'),
      'cesForm' => __('CES form #%d', 'popup-by-supsystic'),
      'fields' => __('%d fields', 'popup-by-supsystic'),
      'oneField' => __('1 field', 'popup-by-supsystic'),
      'submissions' => __('%d submissions', 'popup-by-supsystic'),
      'oneSubmission' => __('1 submission', 'popup-by-supsystic'),
      'noSubmissions' => __('No submissions', 'popup-by-supsystic'),
      'newSubmissions' => __('%d new since the move', 'popup-by-supsystic'),
      'pages' => __('On %d pages', 'popup-by-supsystic'),
      'onePage' => __('On 1 page', 'popup-by-supsystic'),
      'notOnPages' => __('Not on any page', 'popup-by-supsystic'),
      'template' => __('Template: %s', 'popup-by-supsystic'),
      'proUsed' => __('Uses: %s', 'popup-by-supsystic'),
      'empty' => __('Contact Form has no forms on this site. Forms you make in Contact Form later can be moved here at any time.', 'popup-by-supsystic'),
      'noSource' => __('Contact Form by Supsystic data was not found on this site.', 'popup-by-supsystic'),
      'resultTitle' => __('Done: %1$d moved, %2$d already in CES', 'popup-by-supsystic'),
      'resultLead' => __('Each form below works in CES now, with the standard CES look. Choose a template in the form editor, then replace the shortcodes on your pages.', 'popup-by-supsystic'),
      'chooseTemplate' => __('Choose a template', 'popup-by-supsystic'),
      'movedList' => __('Moved', 'popup-by-supsystic'),
      'skippedList' => __('Not moved', 'popup-by-supsystic'),
      'skippedNone' => __('Everything of this form was moved.', 'popup-by-supsystic'),
      'alreadyMoved' => __('Already in CES, nothing was copied twice.', 'popup-by-supsystic'),
      'subsMoved' => __('Submissions moved: %1$d. New contacts: %2$d. Linked to existing contacts: %3$d.', 'popup-by-supsystic'),
      'subsNone' => __('No new submissions to move.', 'popup-by-supsystic'),
      'error' => __('Something went wrong. Nothing was changed in Contact Form. Please try again.', 'popup-by-supsystic'),
      'scError' => __('The shortcodes could not be changed. Please try again.', 'popup-by-supsystic'),
      'scNone' => __('None of your pages show a Contact Form shortcode.', 'popup-by-supsystic'),
      'scWaiting' => __('Not moved yet:', 'popup-by-supsystic'),
      'scReplace' => __('Replace on %d places', 'popup-by-supsystic'),
      'scReplaceOne' => __('Replace on 1 place', 'popup-by-supsystic'),
      'scReplaced' => __('Done: %d shortcodes replaced. The old text of each page is kept, so you can undo it.', 'popup-by-supsystic'),
      'scUndo' => __('Undo the replacement', 'popup-by-supsystic'),
      'scUndone' => __('The old shortcodes are back on %d places.', 'popup-by-supsystic'),
      'scDoneTitle' => __('Replaced', 'popup-by-supsystic'),
      'scDoneCount' => __('Replaced: %d', 'popup-by-supsystic'),
      'scColumn' => __('Shortcode now → after the replacement', 'popup-by-supsystic'),
      'scColumnDone' => __('Replacement', 'popup-by-supsystic'),
      'scConfirm' => __('Replace the Contact Form shortcodes with the CES ones on these pages? You can undo it here.', 'popup-by-supsystic'),
      'scUndoConfirm' => __('Put the old Contact Form shortcodes back?', 'popup-by-supsystic'),
      /* translators: %s: names of the moved forms */
      'scStyleWarn' => __('These forms still have the standard CES look: %s. Your pages will show them in that look. Pick a look first with "Choose a template" in the list above, or replace now and style them later. Replace now?', 'popup-by-supsystic'),
      'edit' => __('Page', 'popup-by-supsystic'),
      'widget' => __('Widget', 'popup-by-supsystic'),
      'abVariants' => __('%d A/B test variants are not moved: CES runs one form, test your versions as separate forms.', 'popup-by-supsystic'),
      'abVariantsOne' => __('1 A/B test variant is not moved: CES runs one form, test your versions as separate forms.', 'popup-by-supsystic'),
      'popups' => __('%d Classic PopUp popups show a Contact Form form inside. They keep working while Contact Form is active; in CES, add the moved form to a new popup.', 'popup-by-supsystic'),
      'popupsOne' => __('1 Classic PopUp popup shows a Contact Form form inside. It keeps working while Contact Form is active; in CES, add the moved form to a new popup.', 'popup-by-supsystic'),
      'widgets' => __('%d Contact Form widgets: replace each with a Shortcode widget that shows the CES shortcode.', 'popup-by-supsystic'),
      'widgetsOne' => __('1 Contact Form widget: replace it with a Shortcode widget that shows the CES shortcode.', 'popup-by-supsystic'),
      'limit' => __('CES Free adds up to %1$d contacts in bulk moves (you have %2$d). Submissions are always moved.', 'popup-by-supsystic'),
      /* translators: 1: coupon code, 2: discount in percent */
      'couponTitle' => __('Coupon %1$s: −%2$d%% on CES PRO', 'popup-by-supsystic'),
      'couponTextPro' => __('Some features of your forms are in CES PRO: file uploads, field icons and the other PRO field types. The button puts CES PRO in the cart with your coupon.', 'popup-by-supsystic'),
      'couponTextFree' => __('CES PRO adds file uploads, more field types, 16 more design styles and no limit on contacts. The button puts CES PRO in the cart with your coupon.', 'popup-by-supsystic'),
      'couponBtn' => __('Get CES PRO', 'popup-by-supsystic'),
      'selectAll' => __('Select all', 'popup-by-supsystic'),
      'copy' => __('Copy', 'popup-by-supsystic'),
      'copied' => __('Copied', 'popup-by-supsystic'),
    ];
  }
}
