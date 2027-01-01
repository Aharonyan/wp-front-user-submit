<?php

/**
 * formBuilder EditorJS field
 *
 * @package BFE;
 */

namespace BFE\Field;

use BFE\Editor;

use BFE\Form;

defined('ABSPATH') || exit;


class EditorJsField
{
    public static $field_label = 'EditorJS';
    public static $field_type =  'post_content_editor_js';

    public static function init()
    {
        /**
         * Adding setting to admin
         */
        add_filter('admin_post_form_formBuilder_settings', [__CLASS__, 'add_field_settings']);

        add_filter('bfe_front_editor_localize_data', [__CLASS__, 'field_setting_for_frontend'], 10, 3);

        /**
         * Add or update editor content
         */
        add_action('bfe_ajax_after_front_editor_post_update_or_creation', [__CLASS__, 'add_or_update_editor_content_front'], 10, 4);

        // Check "WordPress block" cards before anything of the post is saved
        add_action('bfe_ajax_before_post_update_or_creation', [__CLASS__, 'check_kept_blocks_before_save'], 10, 2);

        // Add editor js blocks
        add_filter('bfe_front_editor_localize_data', [__CLASS__, 'add_editor_js_data'], 10, 3);

        // Post html content for editor js
        add_filter('fe_localize_post_html_content', [__CLASS__, 'localize_post_html_content'], 10, 3);

        add_action('bfe_editor_on_front_field_adding', [__CLASS__, 'add_field_to_front_form'], 10, 3);
    }


    /**
     * Post content before the front form saved it: post ID => raw content
     *
     * @var array
     */
    private static $content_before_save = [];

    /**
     * Refuse the save when a "WordPress block" card cannot be saved as it is
     *
     * Runs before the post is updated, so a refused save changes nothing:
     * - a card the form did not show for this post content (forged, or the post
     *   was changed since the form opened);
     * - a card WordPress' HTML filter would cut for this user (iframe, style).
     *
     * @param int|string $post_id post ID or 'new'.
     * @param int|string $form_id
     * @return void
     */
    public static function check_kept_blocks_before_save($post_id, $form_id)
    {
        $post_id = 'new' === $post_id ? 0 : (int) $post_id;
        $content = $post_id ? (string) get_post_field('post_content', $post_id, 'raw') : '';

        if ($post_id) {
            self::$content_before_save[$post_id] = $content;
        }

        if (empty($_POST['editor_js']) || !is_array($_POST['editor_js'])) {
            return;
        }

        foreach ($_POST['editor_js'] as $name => $value) {
            $settings = Form::get_submitted_field($form_id, (string) $name, self::$field_type);

            if (!$settings || !is_scalar($value)) {
                continue;
            }

            $data = json_decode(wp_unslash((string) $value), true);
            $blocks = is_array($data) && isset($data['blocks']) && is_array($data['blocks']) ? $data['blocks'] : [];

            // before the post is created: an empty required editor must not leave an empty post behind
            if (empty($blocks) && !empty($settings['required'])) {
                wp_send_json_error(['field' => $name, 'message' => !empty($settings['required_error_text']) ? $settings['required_error_text'] : __('Please add content to EditorJS', 'front-editor')]);
            }

            $has_cards = (bool) array_filter(array_map([EditorJsBlocks::class, 'kept_block_html'], $blocks));

            if (!$has_cards) {
                continue;
            }

            $checked = self::get_field_save_to($settings) === 'post_content'
                ? EditorJsBlocks::verify_cards($blocks, $post_id, $content)
                : null;

            if ($checked === null) {
                wp_send_json_error([
                    'field' => $name,
                    'message' => __('The post was changed after you opened it. Reload the page and make your changes again.', 'front-editor'),
                ]);
            }

            if (!current_user_can('unfiltered_html')) {
                foreach ($checked as $block) {
                    if (EditorJsBlocks::loses_tags_in_kses(EditorJsBlocks::kept_block_html($block))) {
                        wp_send_json_error([
                            'field' => $name,
                            'message' => __('This post has a WordPress block you may not save (for example an embed or a style). Delete that block here, or ask an editor to change the post in WordPress.', 'front-editor'),
                        ]);
                    }
                }
            }
        }
    }

    /**
     * Add or update editor content
     */
    public static function add_or_update_editor_content_front($post_id, $form_id, $post_data, $all_settings)
    {
        if (empty($_POST['editor_js'])) {
            return;
        }

        if (!is_array($_POST['editor_js'])) {
            return;
        }

        foreach ($_POST['editor_js'] as $name => $content) {
            // only EditorJS fields of this form, so a visitor cannot write other post meta
            $settings = Form::get_submitted_field($form_id, (string) $name, self::$field_type);
            if (!$settings || !is_scalar($content)) {
                continue;
            }

            $editor_data  = self::sanitize_editor_data(json_decode(wp_unslash((string) $content), true));
            $content_html = '';
            $save_to = self::get_field_save_to($settings);

            // "WordPress block" cards keep markup of the post. They were checked before
            // the save (check_kept_blocks_before_save); never write one that is not valid.
            if (isset($editor_data['blocks'])) {
                $content_before = self::$content_before_save[(int) $post_id] ?? '';
                $checked = $save_to === 'post_content'
                    ? EditorJsBlocks::verify_cards($editor_data['blocks'], (int) $post_id, $content_before)
                    : null;
                $editor_data['blocks'] = $checked !== null
                    ? $checked
                    : array_values(array_filter($editor_data['blocks'], function ($block) {
                        return EditorJsBlocks::kept_block_html($block) === '';
                    }));
            }

            if (empty($editor_data['blocks']) && !empty($settings['required'])) {
                $message = __('Please add content to EditorJS', 'front-editor');
                if (isset($settings['required_error_text']) && !empty(isset($settings['required_error_text']))) {
                    $message = $settings['required_error_text'];
                }
                wp_send_json_error(['field' => $name, 'message' => $message]);
            }

            if (!empty($editor_data['blocks'])) {
                foreach ($editor_data['blocks'] as $data) {
                    $kept_html = EditorJsBlocks::kept_block_html($data);

                    // checked above, saved exactly as it was in the post
                    $single_html = $kept_html !== '' ? $kept_html . "\n" : self::data_to_html($data['type'], $data);

                    $content_html .= $single_html;
                }
            }

            $post_data = [
                'ID' => $post_id,
            ];

            if ($save_to === 'post_content') {
                $post_data['post_content'] = $content_html;
                wp_update_post(wp_slash($post_data));

                // The JSON and the post content are in sync now. The hash lets the
                // next edit notice changes made in wp-admin (Gutenberg saves through REST).
                update_post_meta($post_id, 'bfe_post_content_hash', md5((string) get_post_field('post_content', $post_id, 'raw')));
                delete_post_meta($post_id, 'fe_post_updated_from_admin');
            } elseif ($save_to === 'post_excerpt') {
                $post_data['post_excerpt'] = sanitize_text_field($content_html);
                wp_update_post(wp_slash($post_data));
                update_post_meta($post_id, 'bfe_post_excerpt_hash', md5((string) get_post_field('post_excerpt', $post_id, 'raw')));
            }

            /**
             * Adding to meta json string.
             */
            update_post_meta($post_id, $name, wp_slash($editor_data));
        }
    }

    /**
     * Clean EditorJS data: block texts are rendered as HTML by the editor and by data_to_html()
     *
     * @param mixed $data decoded EditorJS data (array) or legacy HTML string.
     * @return mixed
     */
    public static function sanitize_editor_data($data)
    {
        if (is_string($data)) {
            return wp_kses_post($data);
        }

        if (!is_array($data)) {
            return [];
        }

        $clean = [];
        foreach ($data as $key => $value) {
            if ($key === 'blocks') {
                $clean['blocks'] = is_array($value) ? array_values(array_filter(array_map([__CLASS__, 'sanitize_block'], $value))) : [];
                continue;
            }
            $clean[$key] = self::kses_deep($value);
        }

        return $clean;
    }

    /**
     * @param mixed $block one EditorJS block.
     * @return array|null
     */
    private static function sanitize_block($block)
    {
        if (!is_array($block) || !isset($block['type']) || !is_string($block['type'])) {
            return null;
        }

        $block['type'] = preg_replace('/[^A-Za-z0-9_-]/', '', $block['type']);
        if (isset($block['id'])) {
            $block['id'] = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $block['id']);
        }

        // code block keeps its text as typed, it is shown as text (htmlentities) and never as HTML.
        // A kept WordPress block holds the post's own markup: the editor shows it as text,
        // and it is saved only when it matches markup of the post (EditorJsBlocks).
        $plain_keys = [];
        if ($block['type'] === 'code') {
            $plain_keys = ['code'];
        } elseif ($block['type'] === EditorJsBlocks::TYPE) {
            $plain_keys = ['html'];
        }
        $block['data'] = self::kses_deep($block['data'] ?? [], $plain_keys);

        if (isset($block['tunes'])) {
            $block['tunes'] = self::kses_deep($block['tunes']);
        }

        return $block;
    }

    /**
     * @param mixed $value
     * @param array $plain_keys keys of this level that are kept as typed.
     * @return mixed
     */
    private static function kses_deep($value, array $plain_keys = [])
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (is_string($item) && in_array($key, $plain_keys, true)) {
                    continue;
                }
                // URLs are cleaned as URLs, kses would turn & into &amp;
                $value[$key] = (is_string($item) && in_array($key, self::URL_KEYS, true)) ? esc_url_raw($item) : self::kses_deep($item);
            }
            return $value;
        }

        return is_string($value) ? wp_kses_post($value) : $value;
    }

    /**
     * Block data keys that hold URLs
     */
    const URL_KEYS = ['url', 'embed', 'source', 'link', 'href'];

    /**
     * Hosts the EditorJS Embed block may show (the services of @editorjs/embed)
     *
     * @return string[]
     */
    public static function get_embed_hosts()
    {
        return apply_filters('bfe_editorjs_embed_hosts', [
            'www.youtube.com', 'youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com', 'coub.com', 'codepen.io',
            'www.instagram.com', 'twitframe.com', 'player.twitch.tv', 'miro.com', 'music.yandex.ru', 'imgur.com',
            'gfycat.com', 'assets.pinterest.com', 'www.facebook.com', 'www.aparat.com', 'vine.co',
        ]);
    }

    /**
     * Is an Embed block address allowed
     *
     * @param string $url
     * @return bool
     */
    public static function is_allowed_embed_url($url)
    {
        $host = strtolower((string) wp_parse_url((string) $url, PHP_URL_HOST));
        $scheme = strtolower((string) wp_parse_url((string) $url, PHP_URL_SCHEME));

        return $host !== '' && in_array($scheme, ['http', 'https'], true) && in_array($host, self::get_embed_hosts(), true);
    }

    /**
     * Is an Attaches block file address a file of this site's uploads
     *
     * @param string $url
     * @return bool
     */
    public static function is_upload_url($url)
    {
        $base = (string) wp_upload_dir(null, false)['baseurl'];
        $url = (string) $url;

        return $base !== '' && strpos(set_url_scheme($url, 'https'), trailingslashit(set_url_scheme($base, 'https'))) === 0 && strpos($url, '..') === false;
    }

    /**
     * Adding setting to admin
     */
    public static function add_field_settings($data)
    {
        /**
         * Adding field
         */
        $data['formBuilder_options']['fields'][] =
            [
                'label' => self::$field_label,
                'attrs' => [
                    'type' => self::$field_type
                ],
                'icon' => '<svg width="15" height="15" viewBox="0 0 84 84" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient x1="50%" y1="0%" x2="50%" y2="100%" id="editorjs-logo-a"><stop stop-color="#39FFD7" offset="0%"></stop><stop stop-color="#308EFF" offset="100%"></stop></linearGradient></defs><g fill-rule="nonzero" fill="none"><circle fill="url(#editorjs-logo-a)" cx="42" cy="42" r="42"></circle><rect fill="#FFF" x="38" y="17" width="8" height="50" rx="4"></rect><rect fill="#FFF" x="17" y="38" width="50" height="8" rx="4"></rect></g></svg>',
            ];

        $data['formBuilder_options']['temp_back'][self::$field_type] = [
            'field' => sprintf('<div class="%s editor" name="%s"></div>', self::$field_type, self::$field_type),
            'onRender' => '',
            //'max_in_form' => 1,
            //'required' => 0
        ];

        /**
         * Adding attribute settings
         */
        $data['formBuilder_options']['typeUserAttrs'][self::$field_type] =
            [
                'save_to' => [
                    'label' => 'Save To',
                    'multiple' => false,
                    'options' => [
                        'post_content' => 'Post Content',
                        'post_meta' => 'Post Meta',
                        'post_excerpt' => 'Post Excerpt'
                    ],
                ],
                'editor_warning_plugin' => [
                    'label' => 'Warning',
                    'value' => false,
                    'type' => 'checkbox',
                ],
                'editor_table_plugin' => [
                    'label' => 'Table',
                    'value' => false,
                    'type' => 'checkbox',
                ],
                'editor_carousel_plugin' => [
                    'label' => 'Images Carousel (Gallery)',
                    'value' => false,
                    'type' => 'checkbox',
                ],
                'editor_gallery_plugin' => [
                    'label' => 'WP Gallery (Using only WP Media Uploader)',
                    'value' => false,
                    'type' => 'checkbox',
                ],
                'editor_attaches_plugin' => [
                    'label' => 'Attaches (Block for uploading files)',
                    'value' => false,
                    'type' => 'checkbox',
                ],
                'editor_image_plugin' => [
                    'label' => 'Image',
                    'value' => true,
                    'type' => 'checkbox',
                ],
                'editor_header_plugin' => [
                    'label' => 'Header',
                    'value' => true,
                    'type' => 'checkbox',
                ],
                'editor_header_placeholder_plugin' => [
                    'label' => '-- Header placeholder',
                    'value' => '',
                    'placeholder' => 'Enter a header',
                ],
                'editor_embed_plugin' => [
                    'label' => 'Embed',
                    'value' => true,
                    'type' => 'checkbox',
                ],
                'editor_list_plugin' => [
                    'label' => 'List',
                    'value' => true,
                    'type' => 'checkbox',
                ],
                'editor_checklist_plugin' => [
                    'label' => 'Checklist',
                    'value' => true,
                    'type' => 'checkbox',
                ],
                'editor_quote_plugin' => [
                    'label' => 'Quote',
                    'value' => true,
                    'type' => 'checkbox',
                ],
                'editor_quote_placeholder' => [
                    'label' => '-- Quote Placeholder',
                    'value' => '',
                    'placeholder' => 'Enter a quote',
                ],
                'editor_quote_caption_placeholder' => [
                    'label' => '-- Quote Caption Placeholder',
                    'value' => '',
                    'placeholder' => 'Quote\'s author',
                ],
                'editor_marker_plugin' => [
                    'label' => 'Marker',
                    'value' => true,
                    'type' => 'checkbox',
                ],
                'editor_code_plugin' => [
                    'label' => 'Code',
                    'value' => true,
                    'type' => 'checkbox',
                ],
                'editor_delimiter_plugin' => [
                    'label' => 'Delimiter',
                    'value' => true,
                    'type' => 'checkbox',
                ],
                'editor_inlineCode_plugin' => [
                    'label' => 'Code',
                    'value' => true,
                    'type' => 'checkbox',
                ],
                'editor_linkTool_plugin' => [
                    'label' => 'Link Tool',
                    'value' => true,
                    'type' => 'checkbox',
                ],
                'required_error_text' => ['label' =>  __('Required error text', 'front-editor'), 'placeholder' => 'Please add number field', 'value' => ''],
            ];

        /**
         * Adding as default
         */
        $data['formBuilder_options']['defaultFields'][] = [
            'label' => self::$field_label,
            'type' => self::$field_type
        ];

        /**
         * Adding field to group
         */
        $data['formBuilder_options']['controls_group']['editors']['types'][] = self::$field_type;

        /**
         * Disable attr if there is no pro version
         */
        $is_premium = fe_fs()->can_use_premium_code__premium_only();
        if (!$is_premium) {
            $data['formBuilder_options']['disable_attr'][] = '.fld-editor_gallery_plugin';
            $data['formBuilder_options']['disable_attr'][] = '.fld-editor_table_plugin';
            $data['formBuilder_options']['disable_attr'][] = '.fld-editor_carousel_plugin';
            $data['formBuilder_options']['disable_attr'][] = '.fld-editor_attaches_plugin';
            $data['formBuilder_options']['disable_attr'][] = '.fld-editor_warning_plugin';
        }


        /**
         * Disabling default settings
         */
        $data['formBuilder_options']['typeUserDisabledAttrs'][self::$field_type] =
            [
                'inline',
                'toggle',
                'access',
                'value',
            ];

        return $data;
    }

    /**
     * Sanitize saved data to editor_js
     *
     * @param [type] $data
     * @param [type] $attributes
     * @param [type] $post_id
     * @return void
     */
    public static function add_editor_js_data($data, $attributes, $post_id)
    {
        // Initialize the editor_js data structure
        $data['editor_js'] = [];

        // Return early if post ID is empty
        if (empty($post_id)) {
            return $data;
        }

        // Retrieve all form field settings
        $fields = Form::get_form_field_settings_all(self::$field_type, $attributes['id']);

        // Return early if no fields are found
        if (empty($fields)) {
            return $data;
        }

        // Process each field
        foreach ($fields as $field) {
            $field_name = $field['name'];
            $data['editor_js'][$field_name]['settings'] = $field;

            // Handle new post scenario
            if ($post_id === 'new') {
                $default_content = apply_filters('fus_editor_js_default_content', []);
                $data['editor_js'][$field_name]['content'] = is_array($default_content) ? $default_content : [];
                continue;
            }

            $save_to = self::get_field_save_to($field);
            $editor_js_data = get_post_meta($post_id, $field_name, true);

            $post_content = (string) get_post_field('post_content', $post_id, 'raw');

            if ($editor_js_data && !self::content_changed_outside_front($post_id, $save_to)) {
                // stored data reaches the editor as HTML, clean it (also data saved by older versions)
                $content = self::sanitize_editor_data($editor_js_data);
                $data['editor_js'][$field_name]['content'] = ($save_to === 'post_content' && is_array($content))
                    ? EditorJsBlocks::sign_cards($content, (int) $post_id, $post_content)
                    : $content;
                continue;
            }

            // A post created outside the plugin (or changed in wp-admin) has no current
            // EditorJS data. Paragraphs, headings and lists become EditorJS blocks; the
            // rest is kept as "WordPress block" cards and saved back unchanged.
            // The raw content is used: the rendered one has shortcodes already run.
            if ($save_to === 'post_content' && trim($post_content) !== '') {
                $content = self::sanitize_editor_data(EditorJsBlocks::to_editor_data($post_content, $field));
                $data['editor_js'][$field_name]['content'] = EditorJsBlocks::sign_cards($content, (int) $post_id, $post_content);
            } elseif ($save_to === 'post_excerpt') {
                $excerpt = get_the_excerpt($post_id);
                if ($excerpt) {
                    $data['editor_js'][$field_name]['content'] = $excerpt;
                }
            }
        }

        return $data;
    }

    /**
     * Where the field saves its content
     *
     * @param array $field
     * @return string post_content, post_excerpt or post_meta
     */
    public static function get_field_save_to($field)
    {
        if (!empty($field['save_to'])) {
            return $field['save_to'];
        }

        return !empty($field['post_content']) ? 'post_content' : 'post_meta';
    }

    /**
     * Was the editor content changed outside the front form?
     *
     * @param int    $post_id
     * @param string $save_to
     * @return bool
     */
    public static function content_changed_outside_front($post_id, $save_to)
    {
        if ($save_to === 'post_content') {
            if (get_post_meta($post_id, 'fe_post_updated_from_admin', true)) {
                return true;
            }

            $stored_hash = (string) get_post_meta($post_id, 'bfe_post_content_hash', true);

            if ($stored_hash) {
                return !hash_equals($stored_hash, md5((string) get_post_field('post_content', $post_id, 'raw')));
            }
        }

        if ($save_to === 'post_excerpt') {
            $stored_hash = (string) get_post_meta($post_id, 'bfe_post_excerpt_hash', true);

            if ($stored_hash) {
                return !hash_equals($stored_hash, md5((string) get_post_field('post_excerpt', $post_id, 'raw')));
            }
        }

        return false;
    }


    /**
     * Returning post content by id
     *
     * @param [type] $data
     * @param [type] $attributes
     * @param [type] $post_id
     * @return void
     */
    public static function localize_post_html_content($data, $attributes, $post_id)
    {
        // if this is a new post
        if ($post_id === 'new') {
            return '';
        }

        $post = get_post($post_id);
        $content = $post->post_content;
        $content = apply_filters('the_content', $content);
        $content = str_replace(']]>', ']]>', $content);

        return $content;
    }

    /**
     * Example data for editor
     *
     * @return $data
     */
    public static function example_editor_data()
    {
        $data = [
            'time'   => time(),
            'blocks' => [
                [
                    'type' => 'paragraph',
                    'data' => [
                        'text' => __('Add content', 'front-editor'),
                    ],
                ]
            ]
        ];

        return $data;
    }

    /**
     * Show hidden field in form
     *
     * @return void
     */
    public static function add_field_to_front_form($post_id, $attributes, $field)
    {

        if ($field['type'] !== self::$field_type) {
            return;
        }

        require fe_template_path('front-editor/editorjs.php');
    }

    /**
     * Field setting for front end
     *
     * @param [type] $data
     * @param [type] $attributes
     * @param [type] $post_id
     * @return void
     */
    public static function field_setting_for_frontend($data, $attributes, $post_id)
    {
        $settings = Form::get_form_field_settings(self::$field_type, $attributes['id']);

        if (empty($settings)) {
            $data['editor_settings'] = [
                'editor_image_plugin' => $attributes['editor_image_plugin'] ?? true,
                'editor_header_plugin' => $attributes['editor_header_plugin'] ?? true,
                'editor_embed_plugin' => $attributes['editor_embed_plugin'] ?? true,
                'editor_list_plugin' => $attributes['editor_list_plugin'] ?? true,
                'editor_checklist_plugin' => $attributes['editor_checklist_plugin'] ?? true,
                'editor_quote_plugin' => $attributes['editor_quote_plugin'] ?? true,
                'editor_marker_plugin' => $attributes['editor_marker_plugin'] ?? true,
                'editor_code_plugin' => $attributes['editor_code_plugin'] ?? true,
                'editor_delimiter_plugin' => $attributes['editor_delimiter_plugin'] ?? true,
                'editor_inlineCode_plugin' => $attributes['editor_inlineCode_plugin'] ?? true,
                'editor_linkTool_plugin' => $attributes['editor_linkTool_plugin'] ?? true,
                'tags_add_new' => $attributes['tags_add_new'] ?? false,
                'wp_media_uploader' => false, // pro
                'editor_warning_plugin' => false, // pro
                'editor_table_plugin' => false, // pro
                'editor_gallery_plugin' => false, // pro
                'editor_carousel_plugin' => false, // pro
                'editor_attaches_plugin' => false // pro
            ];
        }

        if (is_array($settings) && !empty($settings)) {
            foreach ($settings as $name => $value) {
                $data['editor_settings'][$name] = $value;
            }
        }

        // the gallery block picks images in the WordPress Media Library: only for users whose role may upload there
        $data['can_use_media_library'] = current_user_can('upload_files');


        $data['translations']['i18n'] = [
            'messages' => [
                'ui' => [
                    "blockTunes" => [
                        "toggler" => [
                            "Click to tune" => __("Click to tune", 'front-editor'),
                            "or drag to move" => __("or drag to move", 'front-editor')
                        ]
                    ],
                    'inlineToolbar' => [
                        'converter' => [
                            "Convert to" => __("Convert to", 'front-editor')

                        ]
                    ],
                    "toolbar" => [
                        "toolbox" => [
                            "Add" => __("Add", 'front-editor')
                        ]
                    ]
                ],
                'toolNames' => [
                    "Text" => __("Text", 'front-editor'),
                    "Heading" => __("Heading", 'front-editor'),
                    "List" => __("List", 'front-editor'),
                    "Warning" => __("Warning", 'front-editor'),
                    "Checklist" => __("Checklist", 'front-editor'),
                    "Quote" => __("Quote", 'front-editor'),
                    "Code" => __("Code", 'front-editor'),
                    "Delimiter" => __("Delimiter", 'front-editor'),
                    "Raw HTML" => __("Raw HTML", 'front-editor'),
                    "Table" => __("Table", 'front-editor'),
                    "Link" => __("Link", 'front-editor'),
                    "Marker" => __("Marker", 'front-editor'),
                    "Bold" => __("Bold", 'front-editor'),
                    "Italic" => __("Italic", 'front-editor'),
                    "InlineCode" => __("InlineCode", 'front-editor'),
                    "Image & Gallery" => __("Image & Gallery", 'front-editor'),
                    "Image" => __("Image", 'front-editor')
                ],
                'tools' => [
                    'warning' => [
                        "Title" => __("Title", 'front-editor'),
                        "Message" => __("Message", 'front-editor')
                    ],
                    'link' => [
                        "Add a link" => __("Add a link", 'front-editor'),
                    ],
                    'stub' => [
                        "The block can not be displayed correctly." => __("The block can not be displayed correctly.", 'front-editor'),
                    ]
                ],
                'blockTunes' => [
                    'delete' => [
                        "Delete" => __("Delete", 'front-editor'),
                    ],
                    'moveUp' => [
                        "Move up" => __("Move up", 'front-editor'),
                    ],
                    'moveDown' => [
                        "Move down" => __("Move down", 'front-editor'),
                    ]
                ]
            ]
        ];

        $data['translations']['editor_field_placeholder'] = __('Start writing or enter Tab to choose a block', 'front-editor');

        // "WordPress block" cards: blocks the front editor cannot change (EditorJsBlocks)
        $data['translations']['wp_block'] = [
            'title' => __('WordPress block', 'front-editor'),
            'note' => __('Kept as it is. You can move or delete it; change its content in WordPress.', 'front-editor'),
        ];


        return $data;
    }

    /**
     * Generating html from post data
     *
     * @param string $type type of field.
     * @param array  $data data of that field.
     * @return string
     */
    public static function data_to_html($type = '', $data = array())
    {
        $html = '';
        $tunes = false;
        if (isset($data['tunes'])) {
            $tunes = $data['tunes'];
        }
        $data = $data['data'];
        switch ($type) {
            case 'header':
                $alignment = self::tune_alignment($tunes);
                $level = min(6, max(1, (int) ($data['level'] ?? 2)));
                $attrs = ['level' => $level];
                $classes = ['wp-block-heading'];
                if ($alignment) {
                    $attrs['textAlign'] = $alignment;
                    $classes[] = 'has-text-align-' . $alignment;
                }
                // the block comment and classes WordPress writes, so Gutenberg reads the heading
                $html = sprintf(
                    '<!-- wp:heading %s --><h%d class="%s">%s</h%d><!-- /wp:heading -->',
                    wp_json_encode($attrs),
                    $level,
                    esc_attr(implode(' ', $classes)),
                    $data['text'] ?? '',
                    $level
                );
                break;

            case 'paragraph':
                $alignment = self::tune_alignment($tunes);
                $html = sprintf(
                    '<!-- wp:paragraph%s --><p%s>%s</p><!-- /wp:paragraph -->',
                    $alignment ? ' ' . wp_json_encode(['align' => $alignment]) : '',
                    $alignment ? sprintf(' class="has-text-align-%s"', esc_attr($alignment)) : '',
                    $data['text'] ?? ''
                );
                break;

            case 'list':
                $ordered = ($data['style'] ?? '') === 'ordered';
                $tag = $ordered ? 'ol' : 'ul';
                $html = sprintf('<!-- wp:list%s --><%s>', $ordered ? ' {"ordered":true}' : '', $tag);
                foreach ((array) ($data['items'] ?? []) as $item) {
                    // List 2.x stores items as objects with content
                    $html .= sprintf('<li>%s</li>', is_array($item) ? ($item['content'] ?? '') : $item);
                }
                $html .= sprintf('</%s><!-- /wp:list -->', $tag);
                break;

            case 'code':
                $editor_data = htmlentities((string) ($data['code'] ?? ''));

                $html = sprintf('<!-- wp:code --><pre class="bfe-code wp-block-code"><code>%s</code></pre><!-- /wp:code -->', $editor_data);
                break;

            case 'delimiter':
                $html = '<!-- wp:separator --><hr class="wp-block-separator bfe-delimiter"/><!-- /wp:separator -->';
                break;

            case 'embed':
                ob_start();
                if (!empty($data['embed']) && self::is_allowed_embed_url($data['embed'])) {
                    require fe_template_path('editor/embed.php');
                }
                $html = trim(ob_get_clean());

                break;

            case 'image':
                ob_start();
                if (!empty($data['file']['url'])) {
                    $image_url = $data['file']['url'];
                    $caption = $data['caption'] ?? '';
                    $image_id  = attachment_url_to_postid($image_url);
                    require FE_Template_PATH . 'editor/image.php';
                }
                $html .= trim(ob_get_clean());
                break;

            case 'carousel':
                ob_start();
                if (!empty($data)) {
                    $images = $data;
                    require fe_template_path('editor/images-carousel.php');
                }

                $html = trim(ob_get_clean());
                break;

            case 'wpImageGallery':
                ob_start();
                // gallery items are attachment ids from the browser: keep only media the visitor may show
                $data = is_array($data) ? array_values(array_filter($data, [__CLASS__, 'is_usable_gallery_item'])) : [];
                if (!empty($data) && count($data) > 1) {
                    $image_ids = $data;
                    require fe_template_path('editor/gallery.php');
                } elseif (!empty($data[0])) {
                    $image_id  = is_array($data[0]) ? (int) ($data[0]['id'] ?? 0) : (int) $data[0];
                    $caption   = '';
                    require fe_template_path('editor/image.php');
                }

                $html = trim(ob_get_clean());
                break;

            case 'quote':
                ob_start();
                require fe_template_path('editor/quote.php');
                $html = ob_get_clean();
                break;

            case 'warning':
                $html = sprintf('<figure class="warning"><figcaption>%s</figcaption><p>%s</p></figure>', $data['title'] ?? '', $data['message'] ?? '');
                break;

            case 'table':
                ob_start();
                require fe_template_path('editor/table.php');
                $html = ob_get_clean();
                break;

            case 'checklist':
                ob_start();
                require fe_template_path('editor/checklist.php');
                $html = ob_get_clean();
                break;

            case 'attaches':
                ob_start();
                // only files uploaded to this site
                if (!empty($data['file']['url']) && self::is_upload_url($data['file']['url'])) {
                    require fe_template_path('editor/attaches.php');
                }
                $html = ob_get_clean();
                break;
        }
        $html .= htmlspecialchars("\n");

        /**
         * HTML that generated type of block and data of
         * that block you can use this filter for make your html elements
         */
        $html = apply_filters('bfe_editor_data_to_html_filter', self::esc_brackets($html), $type, $data);

        return $html;
    }

    /**
     * Alignment of a text block from the AlignmentTool tune
     *
     * Left is the default of the tune, it is written without a class.
     *
     * @param mixed $tunes
     * @return string center, right or ''
     */
    private static function tune_alignment($tunes)
    {
        if (!is_array($tunes) || !isset($tunes['AlignmentTool']) || !is_array($tunes['AlignmentTool'])) {
            return '';
        }

        $tool = $tunes['AlignmentTool'];
        $alignment = $tool['alignment'] ?? ($tool['prop']['alignment'] ?? '');

        return in_array($alignment, ['center', 'right'], true) ? $alignment : '';
    }

    /**
     * Gallery item the visitor may put in the post: own/editable media or media already attached to this post
     *
     * @param mixed $item ['id' => int] or an id.
     * @return bool
     */
    public static function is_usable_gallery_item($item)
    {
        $attachment_id = is_array($item) ? (int) ($item['id'] ?? 0) : (int) $item;
        if (!$attachment_id || get_post_type($attachment_id) !== 'attachment') {
            return false;
        }

        $saving_post_id = \BFE\SavePost::$saving_post_id;
        if ($saving_post_id && (int) get_post_field('post_parent', $attachment_id) === $saving_post_id) {
            return true;
        }

        return \BFE\SavePost::can_use_attachment($attachment_id);
    }

    /**
     * Escape brackets function
     *
     * @param string $text
     * @return void
     */
    public static function esc_brackets($text = '')
    {
        return str_replace(["[", "]"], ["[ ", " ]"], $text);
    }
}

EditorJsField::init();
