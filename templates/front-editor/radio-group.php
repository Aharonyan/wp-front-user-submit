<?php
$radio_name = sprintf('radio[%s][ids]', $field['name']);

$selected = get_post_meta($post_id, $field['name']);
if (empty($selected)) {
    $selected = [];
}

$required = '';
if (isset($field['required'])) {
    if ($field['required']) {
        $required = '<span class="required">*</span>';
    }
}

// options get ids of their own: the same option values in two groups must not share an id
$group_id = fus_field_html_id($attributes, $field['name']);
?>
<div class="radio-wrap <?= esc_attr($field['type']) ?> <?= esc_attr($field['name']) ?>" role="radiogroup" aria-labelledby="<?= esc_attr($group_id . '-label') ?>"<?= !empty($field['required']) ? ' aria-required="true"' : '' ?>>
    <label id="<?= esc_attr($group_id . '-label') ?>"><?php echo esc_html($field['label']); ?> <?= $required ?></label>
    <input type="hidden" name="<?= esc_attr(sprintf('radio[%s][required]', $field['name'])) ?>" value="<?= $field['required'] ? 1 : 0 ?>">
    <input type="hidden" name="<?= esc_attr(sprintf('radio[%s][label]', $field['name'])) ?>" value="<?= esc_attr($field['label']) ?>">

    <?php
    foreach (array_values((array) $field['values']) as $index => $radio_item) {
        $radio_item_id = $radio_item['value'];
        // a saved post shows its saved value, a new one the default of the form
        $is_checked = !empty($selected) ? in_array($radio_item_id, $selected) : !empty($radio_item['selected']);
        $option_id = fus_field_html_id($attributes, $field['name'], $index);
    ?>
        <div class="radio-item">
            <label for="<?= esc_attr($option_id) ?>"><input type="radio" id="<?= esc_attr($option_id) ?>" class="radio-<?= esc_attr($field['name']) ?>" name="<?= esc_attr($radio_name) ?>" value="<?= esc_attr($radio_item_id) ?>"<?= $is_checked ? ' checked' : '' ?><?= $field['required'] ? ' required' : '' ?>>
                <?= esc_html($radio_item['label']) ?></label>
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
