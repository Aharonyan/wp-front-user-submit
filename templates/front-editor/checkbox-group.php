<?php
$checkbox_name = sprintf('checkbox[%s][ids][]', $field['name']);

$selected = get_post_meta($post_id, $field['name'], true);
if (empty($selected)) {
    $selected = [];
}

$required = '';
if (isset($field['required'])) {
    if ($field['required']) {
        $required = '<span class="required">*</span>';
    }
}

// options get ids of their own: the same option values in two groups must not share an id.
// "Required" means one box at least, so the boxes have no required attribute (that would ask for all).
$group_id = fus_field_html_id($attributes, $field['name']);
?>
<div class="checkbox-wrap <?= esc_attr($field['type']) ?>  <?= esc_attr($field['name']) ?>" role="group" aria-labelledby="<?= esc_attr($group_id . '-label') ?>">
    <label id="<?= esc_attr($group_id . '-label') ?>"><?php echo esc_html($field['label']); ?> <?= $required ?></label>
    <input type="hidden" name="<?= esc_attr(sprintf('checkbox[%s][required]', $field['name'])) ?>" value="<?= $field['required'] ? 1 : 0 ?>">
    <input type="hidden" name="<?= esc_attr(sprintf('checkbox[%s][label]', $field['name'])) ?>" value="<?= esc_attr($field['label']) ?>">

    <?php
    foreach (array_values((array) $field['values']) as $index => $checkbox_item) {
        $checkbox_item_id = $checkbox_item['value'];
        // a saved post shows its saved values, a new one the defaults of the form
        $is_checked = !empty($selected) ? in_array($checkbox_item_id, (array) $selected) : !empty($checkbox_item['selected']);
        $option_id = fus_field_html_id($attributes, $field['name'], $index);
    ?>
        <div class="checkbox-item">
            <label for="<?= esc_attr($option_id) ?>"><input type="checkbox" id="<?= esc_attr($option_id) ?>" class="checkbox-<?= esc_attr($field['name']) ?>" name="<?= esc_attr($checkbox_name) ?>" value="<?= esc_attr($checkbox_item_id) ?>"<?= $is_checked ? ' checked' : '' ?>>
                <?= esc_html($checkbox_item['label']) ?></label>
        </div>
    <?php
    }
    ?>

    <?php
    if (isset($field['description'])) {
        printf('<p class="fus-custom-field-description %s">%s</p>', esc_attr($field['name']), esc_html($field['description']));
    }
    ?>
</div>
