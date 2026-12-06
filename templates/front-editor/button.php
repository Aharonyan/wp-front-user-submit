<div class="fe_custom_field <?= esc_attr($field['name']) ?>">
    <?php
    $custom_keys = get_post_custom_keys($post_id);

    if ($custom_keys && in_array($field['name'], $custom_keys)) {
        $value = get_post_meta($post_id, $field['name'], true) ?? '';
    } else {
        $value = isset($field['value']) ? $field['value'] : '';
    }

    // a plain button for your own script: it never sends the form itself.
    // The style setting (default, primary, ...) gets the button colors of the form styles.
    $style = sanitize_html_class((string) ($field['style'] ?? 'default'), 'default');

    printf(
        '<button type="button" name="button[%s]" class="%s" value="%s">%s</button>',
        esc_attr($field['name']),
        esc_attr(trim(sprintf('btn btn-%s %s', $style, $field['className'] ?? ''))),
        esc_attr((string) $value),
        esc_html($field['label'] ?? '')
    );
    ?>
</div>