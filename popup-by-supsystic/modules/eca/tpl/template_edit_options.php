<?php
if (!defined('ABSPATH')) {
  exit();
}
$component = $this->component;
$options = $this->options;
$settings = !empty($options['settings']) ? $options['settings'] : '';
$prefix = 'data[template]';
$sprefix = 'data[template][settings]';
$component->setNamePrefix($prefix);
$template_id = !empty($options['obj_id']) ? $options['obj_id'] : 0;
?>

<?php
// CES 2.3.0: where this frame is used (each newsletter / automation picks a template in its Options)
$cesUsedIn = [];
if ($template_id) {
  global $wpdb;
  $cesUsedIn = (array) $wpdb->get_results($wpdb->prepare("SELECT id, name, active FROM {$wpdb->prefix}ppsgen_eca_chains WHERE template_id = %d ORDER BY name ASC, id ASC", (int) $template_id), ARRAY_A);
}
$cesEcaModel = $this->getModel();
?>
<div class="ppsgenComponentsList">
  <section class="cesStepCard">
  <h3><?php esc_html_e('General Options', 'popup-by-supsystic'); ?></h3>

  <div class="ppsgenComponentRow">
      <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Template is Enabled', 'popup-by-supsystic'); ?>"></div>
      <div class="ppsgenComponentOption">
        <?php $component->checkboxToggle('[active]', ['checked' => $component->value($options['active'] ?? null, '1'), 'class' => 'data-option-toggle-trigger']); ?>
      </div>
    </div>

  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Template Name', 'popup-by-supsystic'); ?>"  ></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[name]', ['value' => $component->value($options['name'] ?? null), 'attrs' => ' ']); ?>
    </div>
  </div>

  </section>

  <?php if (!empty($options['obj_id'])) { ?>
  <section class="cesStepCard">
    <h3><?php esc_html_e('Used in', 'popup-by-supsystic'); ?></h3>
    <?php if ($cesUsedIn) { ?>
    <ul class="cesUsedIn">
      <?php foreach ($cesUsedIn as $c) {
        $isNl = method_exists($cesEcaModel, 'isNewsletter') && $cesEcaModel->isNewsletter((int) $c['id']);
        ?>
      <li>
        <span class="dashicons <?php echo $isNl ? 'dashicons-email-alt' : 'dashicons-admin-links'; ?>" aria-hidden="true"></span>
        <a href="<?php echo esc_url(admin_url('admin.php?page=ppsgen&tab=eca_chain_edit&id=' . (int) $c['id'])); ?>"><?php echo esc_html((string) $c['name'] !== '' ? (string) $c['name'] : '#' . (int) $c['id']); ?></a>
        <small><?php echo $isNl ? esc_html__('Newsletter', 'popup-by-supsystic') : esc_html__('Automation', 'popup-by-supsystic'); ?></small>
      </li>
      <?php } ?>
    </ul>
    <?php } else { ?>
    <p class="cesDash"><?php esc_html_e('No newsletter or automation uses this template yet. Pick it in their Options.', 'popup-by-supsystic'); ?></p>
    <?php } ?>
  </section>

  <section class="cesStepCard cesStepCardMuted">
  <h3><?php esc_html_e('Date Info', 'popup-by-supsystic'); ?></h3>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Date Time Created', 'popup-by-supsystic'); ?>"  ></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[created_at]', ['value' => $component->value($options['created_at'] ?? null), 'attrs' => 'readonly ']); ?>
    </div>
  </div>
  <div class="ppsgenComponentRow">
    <div class="ppsgenComponentLabel" data-notice-label="<?php esc_attr_e('Date Time Updated', 'popup-by-supsystic'); ?>"  ></div>
    <div class="ppsgenComponentOption">
      <?php $component->text('[updated_at]', ['value' => $component->value($options['updated_at'] ?? null), 'attrs' => 'readonly ']); ?>
    </div>
  </div>
  </section>
  <?php } ?>

</div>