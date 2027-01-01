<?php

namespace BFE;

class Notifications
{
    /**
     * Posts created in this request: their emails go out once all fields are saved
     *
     * @var int[]
     */
    private static $new_posts = [];

    public static function init()
    {
        add_action('bfe_ajax_after_front_editor_post_inserted', [__CLASS__, 'remember_new_post'], 10, 1);
        // after the fields (content editors, custom fields) wrote their values, so [post_content] is filled,
        // and before 999: the paid submission (WooIntegration::add_product_to_cart) ends the request there
        add_action('bfe_ajax_after_front_editor_post_update_or_creation', [__CLASS__, 'send_new_post_notifications'], 990, 2);

        add_action('post_updated', [__CLASS__, 'init_post_notification'], 10, 3);
    }

    public static function remember_new_post($post_id)
    {
        self::$new_posts[] = (int) $post_id;
    }

    public static function send_new_post_notifications($post_id, $form_id)
    {
        if (!in_array((int) $post_id, self::$new_posts, true)) {
            return;
        }
        self::$new_posts = array_diff(self::$new_posts, [(int) $post_id]);

        self::send_admin_notification($post_id, $form_id);
        self::send_submit_notification($post_id, $form_id);
    }

    public static function init_post_notification($post_id, $post_after, $post_before)
    {
        $form_id = get_post_meta($post_id, 'BFE_the_post_edited_by', true);
        if (empty($form_id)) {
            return;
        }
        $form_settings = get_post_meta($form_id, 'fe_form_settings', true);
        $type = false;

        if ($post_before->post_status !== 'publish' && $post_after->post_status === 'publish') {
            $type = 'post_publish';
        } elseif ($post_before->post_status !== 'trash' && $post_after->post_status === 'trash') {
            $type = 'post_trash';
        }

        if (!$type) {
            return;
        }

        self::send_post_notification($post_id, $type, $form_settings);
    }

    public static function send_submit_notification($post_id, $form_id)
    {
        $form_settings = get_post_meta($form_id, 'fe_form_settings', true);
        $type = 'post_submit';

        self::send_post_notification($post_id, $type, $form_settings);
    }

    public static function send_post_notification($post_id, $type, $form_settings)
    {
        if (!isset($form_settings['notifications'])) {
            return;
        }

        if (!isset($form_settings['notifications'][$type])) {
            return;
        }

        if(!isset($form_settings['notifications'][$type]['enabled'])){
            return;
        }

        if (!$form_settings['notifications'][$type]['enabled']) {
            return;
        }

        $args = $form_settings['notifications'][$type];

        $post_array = get_post($post_id, 'ARRAY_A');

        if (empty($post_array)) {
            return;
        }

        // guest posts have no author account, so there is nobody to send the author email to
        $user_info = get_userdata((int) $post_array['post_author']);
        if (!$user_info || empty($user_info->user_email)) {
            return;
        }

        $args['send_to'] = $user_info->user_email;

        self::send_email($post_id, $args);
    }

    /**
     * Send notification when post created
     *
     * @param [type] $post_id
     * @param [type] $form_id
     * @return void
     */
    public static function send_admin_notification($post_id, $form_id)
    {
        $form_settings = get_post_meta($form_id, 'fe_form_settings', true);

        // if is not enabled notifications
        if (!isset($form_settings['admin_notifications']) || empty($form_settings['admin_notifications'])) {
            return;
        }

        $notification_text = $form_settings['send_admin_notification_text'];
        $subject = $form_settings['send_admin_notification_subject'];
        $send_to = $form_settings['send_admin_notification_to'];

        if (empty($notification_text)) {
            return;
        }

        $settings = [
            'message' => $notification_text,
            'subject' => $subject,
            'send_to' => $send_to,
            'from_email' => get_bloginfo('admin_email') ?? '',
            'from_name' => 'Front User Submit'
        ];

        self::send_email($post_id, $settings);
    }

    public static function send_email($post_id, $settings)
    {
        $args = [
            'message' => $settings['message'] ?? '',
            'subject' => $settings['subject'] ?? '',
            'send_to' => $settings['send_to'] ?? '',
            'from_email' => $settings['from_email'] ?? '',
            'from_name' => $settings['from_name'] ?? 'admin'
        ];

        $post_array = get_post($post_id, 'ARRAY_A');

        if (empty($post_array)) {
            return;
        }

        // Values can come from guests: escape them for the HTML message, strip tags for the subject
        $values = [
            'sitename' => get_bloginfo('name'),
            'siteurl' => home_url(),
            'post_title' => $post_array['post_title'],
            'post_content' => apply_filters('the_content', $post_array['post_content']),
            'post_status' => $post_array['post_status'],
            // get_edit_post_link() is empty when the sender (guest, subscriber) cannot edit the post
            'post_admin_link' => admin_url(sprintf('post.php?post=%d&action=edit', (int) $post_id)),
            'post_link' => (string) get_permalink($post_id),
            'author_name' => (string) get_the_author_meta('user_nicename', $post_array['post_author'])
        ];

        $html_values = [];
        $text_values = [];
        foreach ($values as $key => $value) {
            $tag = sprintf('[%s]', $key);
            if ($key === 'post_content') {
                $html_values[$tag] = wp_kses_post($value);
            } elseif (in_array($key, ['siteurl', 'post_admin_link', 'post_link'], true)) {
                $html_values[$tag] = esc_url($value);
            } else {
                $html_values[$tag] = esc_html($value);
            }
            $text_values[$tag] = wp_strip_all_tags($value);
        }

        $message = strtr((string) $settings['message'], $html_values);
        $subject = strtr((string) $settings['subject'], $text_values);

        $headers = [
            'Content-Type: text/html; charset=UTF-8',
        ];

        if (!empty($settings['from_email'])) {
            $headers[] = sprintf('From: %s <%s>', $settings['from_name'], $settings['from_email']);
        }

        wp_mail($settings['send_to'], $subject, nl2br($message), $headers);
    }
}

Notifications::init();
