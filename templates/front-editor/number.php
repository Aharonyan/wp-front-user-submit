<div class="fe_custom_field <?= esc_attr($field['name']) ?>">
    <?php

    $placeholder = $field['label'];
    if (isset($field['placeholder'])) {
        $placeholder = $field['placeholder'];
    }
    $required = '';
    if (isset($field['required'])) {
        if ($field['required']) {
            $required = '<span class="required">*</span>';
        }
    }

    $min = '';
    if (isset($field['min'])) {
        $min = $field['min'];
    }

    $max = '';
    if (isset($field['max'])) {
        $max = $field['max'];
    }

    $step = '';
    if (isset($field['step'])) {
        $step = $field['step'];
    }

    $field_id = fus_field_html_id($attributes, $field['name']);

    if (isset($field['label'])) {
        printf('<label for="%s">%s %s</label>', esc_attr($field_id), esc_html($field['label']), $required);
    }

    $custom_keys = get_post_custom_keys($post_id);

    if ($custom_keys && in_array($field['name'], $custom_keys)) {
        $value = get_post_meta($post_id, $field['name'], true) ?? '';
    } else {
        $value = isset($field['value']) ? $field['value'] : '';
    }
    
    printf(
        '<input type="%s" id="%s"%s name="number[%s]" class="%s" value="%s" placeholder="%s" min="%s" max="%s" step="%s">',
        esc_attr($field['type']),
        esc_attr($field_id),
        !empty($field['required']) ? ' required' : '',
        esc_attr($field['name']),
        esc_attr($field['className']),
        esc_attr((string) $value),
        esc_attr($placeholder),
        esc_attr($min),
        esc_attr($max),
        esc_attr($step)
    );
    if (isset($field['description'])) {
        printf('<p class="fus-custom-field-description %s">%s</p>', esc_attr($field['name']), esc_attr($field['description']));
    }
    ?>
</div>