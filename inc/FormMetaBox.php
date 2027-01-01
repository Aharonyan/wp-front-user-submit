<?php

/**
 * Custom metabox for updating meta values.
 *
 * @package BFE
 */

namespace BFE;

defined('ABSPATH') || exit;

/**
 * Class FormMetaBox
 */
class FormMetaBox
{
    // name of the meta box inputs: fus_meta[field name]
    const INPUT_NAME = 'fus_meta';

    private static $form_settings = [];

    private static $form_settings_id = 0;

    /**
     * Initialize hooks to add meta box and save meta data.
     */
    public static function init()
    {
        add_action('bfe_ajax_after_front_editor_post_update_or_creation', [__CLASS__, 'add_user_ip_address'], 999, 1);
        add_action('add_meta_boxes', [__CLASS__, 'add_meta_box']);
        add_action('save_post', [__CLASS__, 'save_meta_box_data'], 999);
    }

    /**
     * Sets form settings.
     *
     * @param array $settings Form settings array.
     */
    public static function set_form_settings(array $settings)
    {
        self::$form_settings = $settings;
    }

    /**
     * Gets form settings.
     *
     * @param int $form_id Form ID.
     * @return array Form settings.
     */
    public static function get_form_settings($form_id)
    {
        // cached per form: a second post in the same request may use another form
        if (empty(self::$form_settings) || self::$form_settings_id !== (int) $form_id) {
            self::$form_settings_id = (int) $form_id;
            $all_form_settings = Form::get_form_settings($form_id);
            $form_settings = json_decode((string) ($all_form_settings['form_builder_json'] ?? ''), true);
            self::set_form_settings(is_array($form_settings) ? $form_settings : []);
        }
        return self::$form_settings;
    }

    /**
     * Registers the custom meta box for the post editing screen.
     */
    public static function add_meta_box()
    {
        global $post;

        // Get the current post type
        $post_type = get_post_type($post->ID);

        // Check for the 'BFE_the_post_edited_by' meta key to decide if the meta box should be added
        $form_id = get_post_meta($post->ID, 'BFE_the_post_edited_by', true);
        $icon = sprintf('<img src="%s" />', FE_PLUGIN_URL . '/assets/img/logo_24.png');
        $style = 'display: flex;align-items: center;gap: 10px;';
        $title = sprintf('<div style="%s">%s %s</div>', $style, $icon, __('FUS Form Data', 'front-editor'));
        // Only add the meta box if the form_id exists and is not empty
        if (!empty($form_id)) {
            add_meta_box(
                'fus_form_meta_box',                  // Meta box ID
                $title, // Meta box title
                [__CLASS__, 'display_meta_box'],     // Callback function to display the meta box
                $post_type,                         // Use the dynamic post type
                'normal',                           // Position of the meta box (normal, side, advanced)
                'high'                           // Priority of the meta box (default, high, low)
            );
        }
    }


    /**
     * Displays the meta box fields.
     *
     * @param \WP_Post $post The current post object.
     */
    public static function display_meta_box($post)
    {
        $post_id = $post->ID;

        // Security nonce for verification
        wp_nonce_field('custom_meta_box_nonce_action', 'custom_meta_box_nonce');

        $form_id = get_post_meta($post_id, 'BFE_the_post_edited_by', true);
        $form_fields = self::get_form_settings($form_id);
        $user_ip_address = get_post_meta($post_id, 'fus_user_ip_address',true);
        $post_data = ['Form ID' => $form_id];

        if ($user_ip_address) {
            $post_data['Author IP'] = $user_ip_address;
        }

        $edit_link = Editor::get_form_edit_link($post_id, $form_id);

        $style = "border: 2px solid #ffcc00;background:#ffcc000f;border-radius:5px;padding:20px;text-align-center";

        if ($edit_link) {
            printf(
                __('<div style="%s">We recommend using the front form for post editing. <a href="%s">Edit -></a></div>', 'front-editor'),
                esc_attr($style),
                esc_url($edit_link)
            );
        } else {
            printf(
                '<div style="%s">%s</div>',
                esc_attr($style),
                esc_html__('This post can no longer be edited with its form.', 'front-editor')
            );
        }

        if (!empty($form_fields)) {
            foreach ($form_fields as $field) {
                self::render_field($field, $post_id);
            }
        }

        foreach ($post_data as $name => $data) {
            printf('<p><strong>%s:</strong> %s</p>', esc_html($name), esc_html($data));
        }
    }

    /**
     * Renders a single field in the meta box.
     *
     * @param array $field The field data.
     * @param int   $post_id The post ID.
     */
    private static function render_field(array $field, $post_id)
    {
        if (empty($field['name'])) {
            return;
        }

        $value = get_post_meta($post_id, $field['name'], true);

        // "0" is a value (a number or text field), only missing values are skipped
        if ($value === '' || $value === [] || $value === false || $value === null) {
            return;
        }

        $raw_value = $value;
        if (is_array($value)) {
            $value = json_encode($value, JSON_PRETTY_PRINT);
        }

        $label = $field['label'] ?? __('Untitled Field', 'front-editor');
        $style = 'display: flex;align-items: center;gap: 10px;';

        // own prefix: the post screen also sends content, excerpt, _regular_price and others under their plain names
        printf(
            '<div style="%s"><div style="width: 200px;"><p><strong>%s:</strong></p><small>%s</small></div> <textarea class="large-text" name="%s[%s]" id="%s">%s</textarea></div>',
            $style,
            esc_html($label),
            esc_attr($field['name']),
            self::INPUT_NAME,
            esc_attr($field['name']),
            esc_attr('fus-meta-' . $field['name']),
            esc_textarea($value)
        );

        // file fields keep attachment ids: show the files themselves
        if (($field['type'] ?? '') === 'file' && is_array($raw_value)) {
            $links = [];
            foreach ($raw_value as $attachment_id) {
                $url = wp_get_attachment_url((int) $attachment_id);
                if ($url) {
                    $links[] = sprintf('<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url($url), esc_html(wp_basename($url)));
                }
            }
            if ($links) {
                printf('<p style="margin-left: 210px;">%s</p>', implode(', ', $links));
            }
        }
    }

    /**
     * Saves the meta box data.
     *
     * @param int $post_id The post ID.
     */
    public static function save_meta_box_data($post_id)
    {
        // Verify nonce to check if request is valid
        if (!isset($_POST['custom_meta_box_nonce']) || !wp_verify_nonce($_POST['custom_meta_box_nonce'], 'custom_meta_box_nonce_action')) {
            return;
        }

        // Prevent saving during autosave or if user lacks permissions
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Fields of the post's form: the meta box output that fills self::$form_settings
        // does not run in the save request
        $all_form_settings = Form::get_form_settings((int) get_post_meta($post_id, 'BFE_the_post_edited_by', true));
        $form_fields = json_decode((string) ($all_form_settings['form_builder_json'] ?? ''), true);

        $submitted = isset($_POST[self::INPUT_NAME]) && is_array($_POST[self::INPUT_NAME]) ? wp_unslash($_POST[self::INPUT_NAME]) : [];
        if (!$submitted || empty($form_fields) || !is_array($form_fields)) {
            return;
        }

        foreach ($form_fields as $field) {
            $field_name = $field['name'] ?? null;
            // only fields of the post's form that the box showed
            if (empty($field_name) || !isset($submitted[$field_name]) || !is_string($submitted[$field_name])) {
                continue;
            }

            $new_value = $submitted[$field_name];
            $old_value = get_post_meta($post_id, $field_name, true);

            // values stored as lists are edited as JSON: a broken JSON writes nothing
            if (is_array($old_value)) {
                $new_value = json_decode($new_value, true);
                if (!is_array($new_value)) {
                    continue;
                }
            }

            if ($new_value !== $old_value) {
                update_post_meta($post_id, $field_name, wp_slash($new_value));
            }
        }
    }


    /**
     * Adds the user's IP address as post meta.
     *
     * @param int $post_id The post ID.
     */
    public static function add_user_ip_address($post_id)
    {
        $ip_address = self::get_user_ip_address();

        update_post_meta($post_id, 'fus_user_ip_address', $ip_address);
    }

    /**
     * IP address of the visitor. Only REMOTE_ADDR: CLIENT_IP / X-Forwarded-For are sent by the
     * browser and can be anything. Sites behind a proxy can use the bfe_user_ip_address filter.
     *
     * @return string
     */
    public static function get_user_ip_address()
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $ip = apply_filters('bfe_user_ip_address', $ip);

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '-';
    }

}

FormMetaBox::init();
