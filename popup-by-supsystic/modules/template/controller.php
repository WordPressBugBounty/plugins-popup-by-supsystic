<?php

if (!defined('ABSPATH')) {
  exit();
}

class TemplateControllerPpsgen extends BaseControllerPpsgen
{
  public function templateAddSubmit()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    $request = $this->getFrame()->core('request');
    $template_name = $request->getVar('template_name', 'post');
    $template_type = $request->getVar('template_type', 'post');
    $template_code = $request->getVar('template_code', 'post');
    $model = $this->getModel();
    $templateTypeList = $model->templateTypeList();
    $template_type = !empty($template_type) ? $template_type : '';
    $template_code = !empty($template_code) ? $template_code : '';
    if (!array_key_exists($template_type, $templateTypeList)) {
      wp_send_json_error(['message' => esc_html__('Undefined template type', 'popup-by-supsystic')]);
    }
    $template_name = !empty($template_name) ? $template_name : 'New ' . $template_type . date('d.m.Y H:i:s');
    $model->templateAddSubmit($template_code, $template_type, $template_name);
    $resModel = $model->getStatus();
    $resModelMsg = $model->getMessage();
    if ($resModel == 'error') {
      wp_send_json_error([
        'message' => $resModelMsg,
        'show_pro_popup' => $model->getShowProPopup(),
      ]);
    }
    if ($resModel == 'success') {
      $redirectUrl = $model->getRedirectUrl();
      // Ca1: the owner asked new items to start in the brand kit (Settings › Brand kit): the editor applies it once
      if (!empty($redirectUrl) && is_readable(PPSGEN_PLUGIN_DIR . 'modules/dashboard/brandkit.php')) {
        require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/brandkit.php';
        $brandKit = CesBrandKitPpsgen::get();
        $askBrand = (string) $request->getVar('brand', 'post') === '1';
        if ((!empty($brandKit['apply_new']) || $askBrand) && CesBrandKitPpsgen::isSet($brandKit)) {
          $redirectUrl = add_query_arg('ces_brand', '1', $redirectUrl);
        }
      }
      if (!empty($redirectUrl)) {
        wp_send_json_success(['message' => $resModelMsg, 'redirect' => $redirectUrl]);
      } else {
        wp_send_json_success(['message' => $resModelMsg]);
      }
    }
    wp_send_json_error();
    wp_die();
  }

  /**
   * Ca2 "My colours": a FREE popup or form template drawn in the brand kit for its card on the template page.
   * PRO templates (downloaded on install), emails and popups with a form keep their picture.
   */
  public function getTemplateBrandPreview()
  {
    check_ajax_referer('ppsgenAjaxNonce', 'nonce_code');
    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }
    require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/brandkit.php';
    require_once __DIR__ . '/brandpreview.php';
    $kit = CesBrandKitPpsgen::get();
    if (!CesBrandKitPpsgen::isSet($kit)) {
      wp_send_json_error(['reason' => 'no_kit']);
    }
    $request = $this->getFrame()->core('request');
    $code = sanitize_key((string) $request->getVar('template_code', 'post'));
    $type = sanitize_key((string) $request->getVar('template_type', 'post'));
    $pro = array_column($this->getModel()->getTemplateList(), 'pro', 'code');
    if ($code === '' || !array_key_exists($code, $pro) || !empty($pro[$code]) || !in_array($type, ['popup', 'form'], true)) {
      wp_send_json_error(['reason' => 'picture']);
    }
    $package = TemplatePackagePpsgen::readLocal($code);
    if (is_wp_error($package)) {
      wp_send_json_error(['reason' => 'picture']);
    }
    $package = TemplatePackagePpsgen::placeholders($package);
    $decode = static function ($v) {
      $d = is_array($v) ? $v : json_decode((string) $v, true);
      return is_array($d) ? $d : [];
    };
    $fields = static function (array $rows) use ($decode) {
      $out = [];
      foreach ($rows as $row) {
        $o = $decode($row['settings'] ?? '');
        if (!$o) {
          continue;
        }
        $opt = $decode($row['options'] ?? '');
        if ($opt) {
          $o['options'] = $opt;
        }
        if (!isset($o['order_index']) && isset($row['order_index'])) {
          $o['order_index'] = $row['order_index'];
        }
        $out[(string) ($o['field_key'] ?? ($row['fkey'] ?? count($out)))] = $o;
      }
      return $out;
    };
    $res = null;
    // embeds (video, maps, other sites) draw nothing in a preview: their picture says more
    foreach ((array) ($package['popup_fields'] ?? []) as $row) {
      if (in_array((string) ($row['type'] ?? ''), ['iframe', 'video'], true)) {
        wp_send_json_error(['reason' => 'picture']);
      }
    }
    if ($type === 'popup' && !empty($package['popup']) && empty($package['form'])) {
      [$design, $popupFields] = CesTemplateBrandPpsgen::popup($decode($package['popup']['design'] ?? ''), $fields((array) ($package['popup_fields'] ?? [])), $kit);
      $popupModule = $this->getFrame()->getModule('popup');
      $res = $popupModule ? $popupModule->getView()->renderPreview(['settings' => (string) wp_json_encode($decode($package['popup']['settings'] ?? '')), 'design' => (string) wp_json_encode($design), 'fields' => $popupFields]) : null;
    } elseif ($type === 'form' && !empty($package['form'])) {
      $design = CesTemplateBrandPpsgen::form($decode($package['form']['design'] ?? ''), $kit);
      $formModule = $this->getFrame()->getModule('form');
      $res = $formModule ? $formModule->getView()->renderPreview(['settings' => (string) wp_json_encode($decode($package['form']['settings'] ?? '')), 'design' => (string) wp_json_encode($design), 'fields' => array_values($fields((array) ($package['form_fields'] ?? [])))]) : null;
    }
    if (!is_array($res) || empty($res['html'])) {
      wp_send_json_error(['reason' => 'picture']);
    }
    wp_send_json_success(['preview' => $res['html'], 'css' => $res['css'], 'styles' => $res['styles'], 'scripts' => $res['scripts'], 'inline_scripts' => $res['inline_scripts']]);
  }
}
