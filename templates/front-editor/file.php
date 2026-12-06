<div class="file-field file-<?= esc_attr($field['name']) ?>-wrap">
    <input type="hidden" class="file_field" name="<?= esc_attr(sprintf('file_field[%s]', $field['name'])) ?>">
    <?php
    $all_file_props = [];
    foreach ($field as $key => $prop) {
        if (strpos($key, 'label') !== false) {
            $all_file_props[$key] = $prop;
        }
    }

    $attach_ids = get_post_meta($post_id, $field['name'], true);

    $files = [];
    if (!empty($attach_ids)) {
        foreach ($attach_ids as $attach_id) {
            $files[] = [
                'source' => $attach_id,
                'options' => [
                    'type' => 'local'
                ]
            ];
        }
    }
    $required = '';
    if (isset($field['required'])) {
        if ($field['required']) {
            $required = '<span class="required">*</span>';
        }
    }

    $all_file_props['files'] = $files;

    printf('<script type="application/json">%s</script>', wp_json_encode($all_file_props, JSON_HEX_TAG | JSON_HEX_AMP));

    // FilePond replaces the file input: file-field.js points the label to its own input
    printf('<label for="%s" id="%s">%s %s</label>', esc_attr($field['name']), esc_attr(fus_field_html_id($attributes, $field['name'], 'label')), esc_html($field['label']), $required);
    printf(
        '<input type="file"%s id="%s" name="files_%s" class="file_upload %s" value="%s" accept="%s" %s %s %s %s>',
        !empty($field['required']) ? ' required' : '',
        esc_attr($field['name']),
        esc_attr($field['name']),
        esc_attr($field['className']),
        '',
        esc_attr($field['accept']),
        sprintf('data-max-file-size="%s"', esc_html($field['max_size']) . 'KB'),
        sprintf('data-max-files="%s"', esc_html($field['max_files'])),
        $field['multiple'] ? 'multiple' : '',
        sprintf('data-label-idle="%s"', esc_attr($field['placeholder'] ?? ''))
    );
    if (isset($field['description'])) {
        printf('<p class="fus-custom-field-description %s">%s</p>', esc_attr($field['name']), esc_html($field['description']));
    }

    ?>
</div>