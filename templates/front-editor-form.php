<?php

/**
 * If users have not selected the form
 */
if (!$attributes['id'] && current_user_can('manage_options')) {
    printf(
        '<h2>%s <a href="%s">%s</a></h2>',
        __('Post form is not selected please select existing one or', 'front-editor'),
        admin_url('admin.php?page=fe-post-forms&action=add-new'),
        __('Create New One', 'front-editor')
    );
}
$fields_list = json_decode(get_post_meta($attributes['id'], 'formBuilderData', true), true);
if ($fields_list === null && $attributes['id'] && get_post_meta($attributes['id'], 'formBuilderData', true) && current_user_can('manage_options')) {
    // the saved field list is broken: say so instead of silently showing other fields
    printf('<div class="fus-info">%s</div>', esc_html__('The fields of this form could not be read, so the demo fields are shown. Open the form in the form builder and save it again.', 'front-editor'));
}
$fields_list = $fields_list ?? BFE\Form::get_form_builder_demo_data();
$form_id = $attributes['id'] ?? 0;
$form_theme = apply_filters('bfe_form_theme', $form_settings['form_theme'] ?? 'default_2', $form_id);
$form_control_buttons = $form_settings['control_buttons'] ?? 'bottom';
$message_place = $form_settings['error_success_messages'] ?? 'bottom';
// CSS is not HTML: esc_html() broke ">" selectors and quoted url(); no tags may leave the style element
$form_css = sprintf('<style>%s</style>', str_ireplace('</style', '', wp_strip_all_tags((string) ($form_settings['form_custom_css'] ?? ''))));
echo $form_css;
?>

<?php // the form is sent by front.js; until it runs (delayed JS, slow phone) a click must not reload the page and put the text into the URL ?>
<form method="post" onsubmit="return false" class="fus-form bfe-editor <?= esc_attr($form_theme) ?>" id="fus-form-<?= esc_attr($form_id) ?>" post_id="<?= esc_attr($post_id) ?>" data-required-fields="<?= esc_attr(wp_json_encode(BFE\Editor::required_fields($fields_list))) ?>">
    <?php
    // EditorJS keeps what it cannot edit as "WordPress block" cards; other editors get the raw HTML
    $is_foreign_post = 'new' !== $post_id && !get_post_meta($post_id, 'BFE_the_post_edited_by', true);
    $content_editor = $is_foreign_post ? BFE\Editor::form_content_editor_type($form_id) : '';

    if ($content_editor && $content_editor !== 'post_content_editor_js') {
        printf(
            '<div class="fus-info fus-foreign-post-notice">%s</div>',
            esc_html__('This post was created outside Front User Submit. This editor may simplify its blocks, shortcodes and embeds when you save. A form with the EditorJS field keeps them.', 'front-editor')
        );
    }
    ?>
    <?php if ($message_place == 'top') {
        printf('<div id="fus-message-wrap" role="status" aria-live="polite"></div>');
    } ?>
    <?php if ($form_control_buttons == 'default' || $form_control_buttons == 'both') {
        $buttons_position = 'top';
        require fe_template_path('front-form-header.php');
    } ?>
    <div class="hidden-fields">
        <?php // hidden even before the CSS is loaded (classic themes load it in the footer) ?>
        <input type="hidden" name="post_id" class="fus_post_id" value="<?= esc_attr($post_id) ?>">
        <input type="hidden" name="page_id" class="fus_post_id" value="<?= esc_attr(get_the_ID()) ?>">
        <?php if ($form_id) : ?>
            <input type="hidden" name="form_id" value="<?= esc_attr($form_id) ?>">
        <?php endif; ?>
    </div>

    <div class="wrapper">
        <div class="column">
            <?php
            if (!empty($fields_list)) {
                foreach ($fields_list as $field) {
                    // field can hook here check the field and add custom templates for custom fields
                    do_action('bfe_editor_on_front_field_adding', $post_id, $attributes, $field);
                }
            }
            ?>
        </div>
    </div>
    <?php if ($form_control_buttons == 'bottom' || $form_control_buttons == 'both') {
        $buttons_position = 'bottom';
        require fe_template_path('front-form-header.php');
    } ?>
    <?php if ($message_place == 'bottom') {
        printf('<div id="fus-message-wrap" role="status" aria-live="polite"></div>');
    } ?>
</form>