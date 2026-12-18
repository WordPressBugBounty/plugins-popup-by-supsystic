<?php

if (!defined('ABSPATH')) {
  exit();
}

class ContactTagSubmoduleViewPpsgen extends BaseViewPpsgen
{
  public function renderContactTagList($params)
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
    $data = $model->getContactsTags([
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
    $html = $this->renderTpl('list', 'contact', 'contact_tag');
    return $html;
  }

  public function renderContactTagEdit($params)
  {
    $objId = !empty($params['id']) ? $params['id'] : false;
    $options = [];
    if (!empty($objId)) {
      $options = $this->getModel()->getAllOptions($objId, 'contact_tag');
      $tagOptions = $this->getModel()->getContactTagById($objId);
      $options = array_merge((array) $options, (array) $tagOptions);
    }
    if (empty($options) && !empty($objId)) {
      return esc_html__('Cant find Contact Tag with specific ID for editing', 'popup-by-supsystic');
    }
    $options['obj_id'] = $objId;
    $this->assign('options', $options);
    $html = $this->renderTpl('edit', 'contact', 'contact_tag');
    return $html;
  }

  public function renderContactEditOptions($options)
  {
    // CES 2.3.0 (B204): only this contact's tags (id => slug); others are searched as you type
    $contactTags = !empty($options['obj_id']) ? (array) $this->getModel()->getTagsByContactId($options['obj_id'], true) : [];
    $options['selected_contact_tags'] = array_keys($contactTags);
    $this->assign('options', $options);
    $this->assign('contactTags', $contactTags);
    wp_enqueue_script('ppsgen-backend-tag-editor', PPSGEN_MODULES_URL . 'contact/assets/js/backend.tageditor.js', ['jquery'], PPSGEN_VERSION . '.' . (int) @filemtime(PPSGEN_PLUGIN_DIR . 'modules/contact/assets/js/backend.tageditor.js'), ['in_footer' => true]);
    $html = $this->renderTpl('edit_contact', 'contact', 'contact_tag');
    return $html;
  }
}
