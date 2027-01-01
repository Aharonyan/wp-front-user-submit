<?php
$select_name = sprintf('tax[%s][ids]', $tax_name);

$placeholder = esc_html($field['label'] ?? '');
if (isset($field['placeholder'])) {
    $placeholder = $field['placeholder'];
}

$hierarchically = false;
if (isset($field['hierarchically'])) {
    if ($field['hierarchically']) {
        $hierarchically = true;
    }
}

$add_new = false;
if (isset($field['add_new'])) {
    if ($field['add_new']) {
        $add_new = true;
    }
}

$show_search = false;
if (isset($field['show_search'])) {
    if ($field['show_search']) {
        $show_search = true;
    }
}

$search_placeholder = false;
if (isset($field['search_placeholder']) && !empty($field['search_placeholder'])) {
    $search_placeholder = $field['search_placeholder'];
}

$search_error_text = false;
if (isset($field['search_error_text']) && !empty($field['search_error_text'])) {
    $search_error_text = $field['search_error_text'];
}

$has_terms = wp_get_post_terms($post_id, $tax_name, ['fields' => 'ids']);
$args = [
    'hide_empty'   => empty($field['show_empty']) ? 1 : 0,
    // a field saved by an older form builder may have no order
    'order'         => strtoupper($field['order'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC',
];

if (isset($field['exclude'])) {
    if (!empty($field['exclude'])) {
        $args['exclude'] = $field['exclude'];
    }
}

$terms = get_terms($tax_name, $args);
$term_hierarchy = [];
sort_terms_hierarchically($terms, $term_hierarchy);

$required = '';
if (isset($field['required'])) {
    if ($field['required']) {
        $required = '<span class="required">*</span>';
    }
}

?>
<?php $field_id = fus_field_html_id($attributes, $field['type']); ?>
<div class="select-wrap <?= esc_attr($field['type']) ?>">
    <input type="hidden" name="<?= esc_attr(sprintf('tax[%s][required]', $tax_name)) ?>" value="<?= empty($field['required']) ? 0 : 1 ?>">
    <input type="hidden" name="<?= esc_attr(sprintf('tax[%s][default_terms]', $tax_name)) ?>" value="<?= !empty($field['default_terms']) ? esc_attr($field['default_terms']) : '' ?>">
    <label for="<?= esc_attr($field_id) ?>"><?php echo esc_html($field['label'] ?? ''); ?> <?= $required ?></label>
    <?php
    printf(
        '<select name="%s" id="%s" class="taxonomy-select %s" %s data-placeholder="%s" %s %s %s %s>',
        esc_attr($select_name),
        esc_attr($field_id),
        esc_attr($tax_name),
        !empty($field['multiple']) ? 'multiple' : '',
        esc_attr($placeholder),
        ($add_new) ? 'data-add-new="1"' : '',
        ($search_placeholder)?sprintf('data-search-placeholder="%s"', esc_attr($search_placeholder)):'',
        ($search_error_text)?sprintf('data-search-text="%s"', esc_attr($search_error_text)):'',
        ($show_search) ? 'data-show-search="1"' : '',
    )
    ?>
    <option data-placeholder="true"></option>
    <?php

    // the whole tree: top level terms, their children and any deeper level
    $print_terms = function ($terms, $depth) use (&$print_terms, $has_terms, $hierarchically) {
        foreach ($terms as $term) {
            $term_id = (int) $term->term_id;
            $class = $depth === 0 ? 'optionGroup' : 'optionChild';
            printf(
                '<option %s value="%s" %s>%s</option>',
                in_array($term_id, $has_terms) ? 'selected' : '',
                $term_id,
                $hierarchically ? sprintf('class="%s"', $class) : '',
                esc_html(($hierarchically && $depth > 1 ? str_repeat('– ', $depth - 1) : '') . $term->name)
            );
            $print_terms($term->children ?? [], $depth + 1);
        }
    };
    $print_terms($term_hierarchy, 0);

    ?>
    </select>
    <?php
    if (isset($field['description'])) {
        printf('<p class="fus-custom-field-description %s">%s</p>', esc_attr($tax_name), esc_html($field['description']));
    }
    ?>
</div>