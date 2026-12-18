<?php

if (!defined('ABSPATH')) {
  exit();
}

class ContactFieldSubmoduleViewPpsgen extends BaseViewPpsgen
{
  public function renderContactFieldList($params)
  {
    $page = max(1, intval($this->getFrame()->core('request')->getVar('page', 'post') ?? 1));
    $perPage = intval($this->getFrame()->core('request')->getVar('per_page', 'post') ?? 100);
    $orderBy = $this->getFrame()->core('request')->getVar('order_by', 'post') ?? 'id';
    $orderDir = $this->getFrame()->core('request')->getVar('order_dir', 'post') === 'DESC' ? 'DESC' : 'ASC';
    $filters = [];
    if (!empty($this->getFrame()->core('request')->getVar('filter_id', 'post'))) {
      $filters['id'] = intval($this->getFrame()->core('request')->getVar('filter_id', 'post'));
    }
    if (!empty($this->getFrame()->core('request')->getVar('filter_slug', 'post'))) {
      $filters['slug'] = $this->getFrame()->core('request')->getVar('filter_slug', 'post');
    }
    if (!empty($this->getFrame()->core('request')->getVar('filter_label', 'post'))) {
      $filters['label'] = $this->getFrame()->core('request')->getVar('filter_label', 'post');
    }
    if (!empty($this->getFrame()->core('request')->getVar('filter_field_type', 'post'))) {
      $filters['field_type'] = $this->getFrame()->core('request')->getVar('filter_field_type', 'post');
    }
    if (!empty($this->getFrame()->core('request')->getVar('filter_is_enabled', 'post'))) {
      $filters['is_enabled'] = $this->getFrame()->core('request')->getVar('filter_is_enabled', 'post');
    }
    if (!empty($this->getFrame()->core('request')->getVar('filter_is_default', 'post'))) {
      $filters['is_default'] = $this->getFrame()->core('request')->getVar('filter_is_default', 'post');
    }
    if (!empty($this->getFrame()->core('request')->getVar('filter_order_index', 'post'))) {
      $filters['order_index'] = $this->getFrame()->core('request')->getVar('filter_order_index', 'post');
    }
    if (!empty($this->getFrame()->core('request')->getVar('filter_created_at', 'post'))) {
      $filters['created_at'] = $this->getFrame()->core('request')->getVar('filter_created_at', 'post');
    }
    if (!empty($this->getFrame()->core('request')->getVar('filter_updated_at', 'post'))) {
      $filters['updated_at'] = $this->getFrame()->core('request')->getVar('filter_updated_at', 'post');
    }
    $model = $this->getModel();
    $data = $model->getContactFields([
      'page' => $page,
      'per_page' => $perPage,
      'order_by' => $orderBy,
      'order_dir' => $orderDir,
      'filters' => $filters,
    ]);
    $this->assign([
      'rows' => $data['rows'],
      'total' => $data['total'],
      'page' => $page,
      'per_page' => $perPage,
      'order_by' => $orderBy,
      'order_dir' => $orderDir,
      'filters' => $filters,
    ]);
    $html = $this->renderTpl('list', 'contact', 'contact_field');
    return $html;
  }

  public function renderContactFieldEdit($params)
  {
    $objId = !empty($params['id']) ? $params['id'] : false;
    $options = [];
    if (!empty($objId)) {
      $options = $this->getModel()->getAllOptions($objId, 'contact_field');
      $fieldOptions = $this->getModel()->getContactFieldById($objId);
      $options = array_merge((array) $options, (array) $fieldOptions);
      if (!empty($options['options'])) {
        // CES 2.3.0: an older wrapped list shows (and is saved) as the plain options
        $options['options'] = ppsgen_field_options($this->getModel()->_prepareValueFromStore($options['options']));
      }
      if (!empty($options['settings'])) {
        $options['settings'] = $this->getModel()->_prepareValueFromStore($options['settings']);
      }
    }
    if (empty($options) && !empty($objId)) {
      return esc_html__('Cant find Contact Field with specific ID for editing', 'popup-by-supsystic');
    }
    $options['obj_id'] = $objId;
    $this->assign('options', $options);
    $contactFieldTypes = $this->getModel()->getContactFieldTypes();
    $this->assign('contactFieldTypes', $contactFieldTypes);
    $this->assign('contactFieldProBannerHtml', $this->getContactFieldProBannerHtml());
    // CES 2.3.0: the other fields on the left of the editor (read only list of links)
    global $wpdb;
    $this->assign('cesFieldsAside', (array) $wpdb->get_results("SELECT id, slug, label, field_type FROM {$wpdb->prefix}ppsgen_contact_fields ORDER BY order_index, id", ARRAY_A));
    $html = $this->renderTpl('edit', 'contact', 'contact_field');
    return $html;
  }

  // CES 2.3.0: the one PRO card (CesProOfferPpsgen::cardHtml)
  protected function getContactFieldProBannerHtml(): string
  {
    require_once PPSGEN_PLUGIN_DIR . 'modules/dashboard/pro_offer.php';
    return CesProOfferPpsgen::cardHtml('fields', 'contact_fields', __('Advanced field types for your CRM', 'popup-by-supsystic'), __('Richer contact profiles: file uploads, time, URL and colour fields, address search, language and country lists, WordPress and WooCommerce fields. Date, range and rating fields are free.', 'popup-by-supsystic'), [
      __('File uploads with size limits and multiple files', 'popup-by-supsystic'),
      __('Address search with Google, language and country lists', 'popup-by-supsystic'),
      __('Posts, pages, categories, tags and WooCommerce products as fields', 'popup-by-supsystic'),
    ]);
  }

  public function renderContactEditOptions($options)
  {
    $contactFields = $this->getModel()->getAllContactFields(false);
    $contactFieldTypes = $this->getModel()->getContactFieldTypes();
    $contactId = !empty($options['obj_id']) ? (int) $options['obj_id'] : 0;
    $this->assign('contactFields', $contactFields);
    $this->assign('contactFieldTypes', $contactFieldTypes);
    $this->assign('contactFieldLogsGrouped', $contactId > 0 ? $this->getFrame()->getModule('contact')->getModel()->getContactFieldLogsGrouped($contactId) : []);
    $this->assign('options', $options);
    $html = $this->renderTpl('edit_contact_fields', 'contact', 'contact_field');
    return $html;
  }

  public function renderContactFieldEditSettings($options)
  {
    $this->assign('options', $options);
    $html = $this->renderTpl('edit_field_settings', 'contact', 'contact_field');
    return $html;
  }
}
