<div class="fe_custom_field <?= esc_attr($field['name']) ?>">
    <?php
    $placeholder = __('Write your address');
    if (isset($field['placeholder'])) {
        $placeholder = $field['placeholder'];
    }
    $required = '';
    if (isset($field['required'])) {
        if ($field['required']) {
            $required = '<span class="required">*</span>';
        }
    }

    $country_code = '';
    if (isset($field['country_code'])) {
        $country_code = $field['country_code'];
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
        '<input class="google-map" type="hidden" name="google_map[%s]" value="%s">',
        esc_attr($field['name']),
        esc_attr((string) $value)
    );

    printf(
        '<input type="text" id="%s"%s name="google_map_input[%s]" class="%s" placeholder="%s" data-country-code="%s" autocomplete="off">',
        esc_attr($field_id),
        !empty($field['required']) ? ' required' : '',
        esc_attr($field['name']),
        isset($field['className']) ? esc_attr($field['className'] . ' autocomplete') : ' autocomplete',
        esc_attr($placeholder),
        esc_attr($country_code)
    );

    if (isset($field['description'])) {
        printf('<p class="fus-custom-field-description %s">%s</p>', esc_attr($field['name']), esc_attr($field['description']));
    }
    ?>
</div>