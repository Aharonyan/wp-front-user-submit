<?php

/**
 * Form control buttons: Submit, Save Draft, Add New, Preview
 *
 * Included above and/or below the fields (setting "Place of control buttons").
 * $buttons_position is 'top' or 'bottom'; the ids are printed only once per form.
 */

$buttons_position = $buttons_position ?? 'bottom';
$buttons_first = $buttons_position === 'top' || ($form_control_buttons ?? 'bottom') === 'bottom';
// the main button gets the button colors of the form, the others are outlined in them
$buttons_style = \BFE\Editor::form_buttons_style((array) $form_settings);
$style_attr = $buttons_style !== '' ? sprintf(' style="%s"', esc_attr($buttons_style)) : '';
$secondary_style = \BFE\Editor::form_buttons_style((array) $form_settings, 'secondary');
$secondary_style_attr = $secondary_style !== '' ? sprintf(' style="%s"', esc_attr($secondary_style)) : '';
$is_published = $post_id !== 'new' && get_post_status((int) $post_id) === 'publish';

$save_draft_text = !empty($form_settings['save_draft_button_text']) ? $form_settings['save_draft_button_text'] : __('Save Draft', 'front-editor');
$switch_to_draft_text = __('Switch to draft', 'front-editor');
// a visitor without an account can never reopen a draft
$show_save_draft = is_user_logged_in() ? ($form_settings['save_draft'] ?? 'display') : 'disable';

$add_new_button = $form_settings['fe_add_new_button'] ?? false;
$add_new_text = !empty($form_settings['add_new_button_text']) ? $form_settings['add_new_button_text'] : __('Add new', 'front-editor');
$show_add_new = ($post_id !== 'new' && $add_new_button !== 'disable') || $add_new_button === 'always_display';

$preview_button = $form_settings['preview_button'] ?? 'display';
$preview_button_text = !empty($form_settings['preview_button_text']) ? $form_settings['preview_button_text'] : __('Preview', 'front-editor');
$preview_link = $post_id !== 'new' ? get_permalink((int) $post_id) : '';
?>
<div class="fus-form-block-header fus-form-buttons-<?= esc_attr($buttons_position) ?>"<?= $buttons_first ? ' id="bfe-editor-block-header"' : '' ?>>
    <div class="sub-header top">
        <button type="submit" class="editor-button big form-submit fus-button-primary"<?= $style_attr ?>><?= esc_html($button_text) ?></button>
        <?php if ($show_save_draft === 'display') : ?>
            <button
                type="button"
                class="editor-button big form-save-draft fus-button-secondary"<?= $secondary_style_attr ?>
                data-draft-label="<?= esc_attr($save_draft_text) ?>"
                data-switch-label="<?= esc_attr($switch_to_draft_text) ?>"
                data-switch-confirm="<?= esc_attr__('The post will no longer be visible on the site. Switch it to draft?', 'front-editor') ?>"
                data-published="<?= $is_published ? '1' : '0' ?>"><?= esc_html($is_published ? $switch_to_draft_text : $save_draft_text) ?></button>
        <?php endif; ?>
        <?php if ($show_add_new) : ?>
            <a class="editor-button fus-add-new fus-button-secondary" target="_blank" rel="noopener" href="<?= esc_url($new_post_link) ?>"<?= $secondary_style_attr ?>><?= esc_html($add_new_text) ?></a>
        <?php endif; ?>
        <?php if ($preview_button !== 'disable') : ?>
            <a class="editor-button fus-view-page view-page fus-button-secondary<?= $preview_link ? '' : ' hidden' ?>" target="_blank" rel="noopener" href="<?= esc_url((string) $preview_link) ?>" title="<?= esc_attr($preview_button_text) ?>"<?= $secondary_style_attr ?>>
                <span class="fus-button-text"><?= esc_html($preview_button_text) ?></span>
                <img src="<?= esc_url(FE_PLUGIN_URL . '/assets/img/see.svg') ?>" class="button-icon" alt="">
            </a>
        <?php endif; ?>
        <div class="fus-loader"<?= $buttons_first ? ' id="fus-loader"' : '' ?>></div>
    </div>
</div>
