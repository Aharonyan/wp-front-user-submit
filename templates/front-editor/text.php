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

    $field_id = fus_field_html_id($attributes, $field['name']);

    if ($field['subtype'] !== 'hidden') {
        printf('<label for="%s">%s %s</label>', esc_attr($field_id), esc_html($field['label']), $required);
    }

    printf(
        '<input type="%s" id="%s"%s name="text_fields[%s]" class="%s" value="%s" placeholder="%s">',
        esc_attr($field['subtype']),
        esc_attr($field_id),
        !empty($field['required']) ? ' required' : '',
        esc_attr($field['name']),
        esc_attr($field['className']),
        esc_attr((string) get_post_meta($post_id, $field['name'], true)),
        esc_attr($placeholder)
    );
    if (isset($field['description']) && $field['subtype'] !== 'hidden') {
        printf('<p class="fus-custom-field-description %s">%s</p>', esc_attr($field['name']), esc_attr($field['description']));
    }
    ?>
</div>