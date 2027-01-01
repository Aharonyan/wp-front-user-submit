<?php

/**
 * This class help to work with editor
 */

namespace BFE;

/**
 * Editor class;
 */
class Editor
{
	/** Button radius setting that keeps the rounding of the form design */
	const DEFAULT_BUTTON_RADIUS = 5;

	/**
	 * Form settings the page script gets. The others stay on the server: notification
	 * addresses and texts, payment and redirect settings are not for visitors.
	 */
	const FRONT_FORM_SETTINGS = ['error_success_messages', 'control_buttons', 'form_theme', 'save_draft', 'preview_button', 'fe_add_new_button', 'guest_post', 'fe_post_type'];


	/**
	 * Page editor init
	 *
	 * @return string
	 */
	public static function show_front_editor($attributes, $content = '', $type = "")
	{
		$attributes['id'] = isset($attributes['id']) ? (int) sanitize_text_field($attributes['id']) : 0;
		$form_settings = [];
		if ($attributes['id']) {
			$form_settings = get_post_meta($attributes['id'], 'fe_form_settings', true);
		}

		$post_id       = 'new';
		$editor_data   = 'new';
		$update_button_text = isset($form_settings['post_update_button_text']) ? $form_settings['post_update_button_text'] : __('Update', 'front-editor');
		$submit_button_text = isset($form_settings['submit_text']) ? $form_settings['submit_text'] : __('Publish', 'front-editor');
		$button_text   = $submit_button_text;
		$html_content  = '';
		$new_post_link = get_permalink(get_the_ID());

		do_action('bfe_before_post_form_frontend_execution', $attributes);

		if (!empty($_GET['post_id'])) {

			$post_id = intval(sanitize_text_field($_GET['post_id']));

			if (!$post_id) {
				return sprintf('<h2>%s</h2>', __('The post you trying to edit is not exist, please create a new one', 'front-editor'));
			}

			if (!get_post_status($post_id)) {
				return sprintf('<h2>%s</h2>', __('The post you trying to edit is not exist, please create a new one', 'front-editor'));
			}

			// A form for another post type has fields for that type and could hide
			// the post's content. Posts the form created are always its own.
			if (!self::form_matches_post_type($attributes['id'], $post_id)) {
				return sprintf(
					'<div class="fus-info">%s</div>',
					__('This form is for another post type. Open the post with a form for its post type or edit it in WordPress.', 'front-editor')
				);
			}
		}

		$can_edit = self::can_edit_post(0, $post_id, $attributes['id']);
		if (!$can_edit['status']) {
			if (isset($form_settings['login']['show_login'])) {
				return do_shortcode('[fus_form_login]');
			}
			return $can_edit['message'];
		}

		if ('new' !== $post_id) {
			$button_text = $update_button_text;
		}

		$rest_nonce = wp_create_nonce('wp_rest');
		// EditorJS carousel/attaches tools post files without our fields: pass the form and nonce in the URL
		$upload_query = ['form_id' => $attributes['id'], '_wpnonce' => $rest_nonce];

		$data = [
			'ajax_url'          => admin_url('admin-ajax.php'),
			'html_post_content' => apply_filters('fe_localize_post_html_content', [], $attributes, $post_id),
			'is_user_logged_in' => is_user_logged_in(),
			'rest_url_update_form' 	=> get_rest_url(null, 'bfe/v1/add_or_update_post'),
			'nonce' => 	$rest_nonce,
			'form_id' => $attributes['id'],
			'rest_url_image' 	=> add_query_arg($upload_query, get_rest_url(null, 'bfe/v1/upload_image')),
			'rest_url_upload_file' 	=> add_query_arg($upload_query, get_rest_url(null, 'bfe/v1/upload_file')),
			'rest_url_post_thumb_uploading_image' 	=> get_rest_url(null, 'bfe/v1/post_thumb_uploading_image'),
			'form_settings' => array_intersect_key((array) $form_settings, array_flip(self::FRONT_FORM_SETTINGS)),
			'translations'      => [
				'save_button' => [
					'publish'  => $submit_button_text,
					'updating' => sprintf('%s...', __('Updating', 'front-editor')),
					'update'   => $update_button_text,
				],
				'default_error_message' => __('Something goes wrong try later', 'front-editor'),
				'required_fields' => __('Please fill in the required fields.', 'front-editor'),
				'uploads_pending' => __('Files are still uploading. The form is sent as soon as they are done.', 'front-editor'),
				'upload_failed'   => __('A file could not be uploaded. Remove it or upload it again.', 'front-editor'),
				'session_expired' => __('Your session has expired. Log in again in another tab, then send the form again: your text is still here.', 'front-editor'),
				// the same for a visitor without an account: there is nothing to log in to
				'page_expired'    => __('This page is out of date. Copy your text, reload the page and send the form again.', 'front-editor'),
				'request_blocked' => __('The site blocked sending the form (a security plugin or the hosting firewall). Your text is still here. Please tell the site administrator.', 'front-editor'),
				// shown to a visitor without an account once the post is sent
				'post_sent'       => __('Your post has been sent.', 'front-editor'),
				'submit_another'  => __('Submit another', 'front-editor'),
			],
		];

		// page_time and fresh_nonces_url: see CachedPages
		$data = array_merge($data, CachedPages::page_data());

		$wp_localize_data = apply_filters('bfe_front_editor_localize_data', $data, $attributes, $post_id);

		/**
		 * Activating wp media uploader
		 */
		if ((!self::guest_posting_enabled($form_settings) || is_user_logged_in()) && current_user_can('upload_files')) {
			if ($wp_localize_data['post_thumb']['wp_media_uploader'] || !empty($wp_localize_data['editor_settings']['editor_gallery_plugin'])) {
				wp_enqueue_media();
			}
		}

		wp_enqueue_script('bfee-editor.js');
		wp_enqueue_style('bfe-block-style');
		ob_start();
		require fe_template_path('front-editor-form.php');

		// wp localize script is not working on Twenty Twenty-Three this solution helped
		// speed plugins must not defer or move it: the form scripts read it when they start
		printf('<script data-no-optimize="1" data-no-defer="1" data-cfasync="false">var editor_data = %s</script>', wp_json_encode($wp_localize_data, JSON_HEX_TAG | JSON_HEX_AMP));

		return ob_get_clean();
	}

	/**
	 * Can user edit post
	 *
	 * @param integer $cur_user_id current user id.
	 * @param string  $post_id post id.
	 * @return array
	 */
	public static function can_edit_post($cur_user_id = 0, $post_id = 'new', $form_id = 0)
	{
		$form_settings = 0;

		if ($form_id) {
			$form_settings = get_post_meta($form_id, 'fe_form_settings', true);
		}

		$guest_posting = false;

		if (isset($form_settings['guest_post'])) {
			if ($form_settings['guest_post'] === 'true') {
				$guest_posting = true;
			}
		}

		// Guest posting
		if ($form_id && 'new' === $post_id) {
			if ($guest_posting) {
				return ['status' => true];
			}
		}

		if (!$cur_user_id) {
			$cur_user_id = get_current_user_id();
		}

		if (!is_user_logged_in() && !$guest_posting) {
			$message = __('This page is restricted. Please Login to view this page.', 'front-editor');

			if (isset($form_settings['login']['restricted_message'])) {
				if (!empty($form_settings['login']['restricted_message'])) {
					$message = $form_settings['login']['restricted_message'];
				}
			}

			return ['status' => false, 'message' => sprintf('<div class="fus-info">%s</div>', $message)];
		}

		$cur_post = get_post($post_id);

		// when trying to edit already existing post
		if ('new' !== $post_id) {
			// Check if the current user is the post author (allows editing own submissions regardless of WP role).
			// Guests are user 0 and guest posts have author 0, so a logged-out visitor is never an author.
			$is_post_author = $cur_user_id > 0 && $cur_post && (int) $cur_post->post_author === (int) $cur_user_id;

			// if user have rights to edit or is the post author
			if (current_user_can('edit_post', $post_id) || $is_post_author) {
				// Edit time lock of the form the post was created with, not of the form used now
				$lock_settings = $form_settings;
				$created_with_form = (int) get_post_meta($post_id, 'BFE_the_post_edited_by', true);
				if ($created_with_form && get_post_type($created_with_form) === 'fe_post_form') {
					$lock_settings = get_post_meta($created_with_form, 'fe_form_settings', true);
				}

				if (isset($lock_settings['post_update_lock_user_after']) && !empty($lock_settings['post_update_lock_user_after'])) {
					$allow_hours = (float) $lock_settings['post_update_lock_user_after'] * 3600;
					$post_created_time = get_post_time('U', true, $cur_post);
					if (time() > ($allow_hours + $post_created_time)) {
						$message =  __('You are not allowed to edit anymore.', 'front-editor');
						if (!empty($lock_settings['post_update_lock_user_after_text'])) {
							$message = $lock_settings['post_update_lock_user_after_text'];
						}
						return	['status' => false, 'message' => sprintf('<div class="fus-info">%s</div>', $message)];
					}
				}
			} else {
				// User is not the author and cannot edit other posts
				return	['status' => false, 'message' => sprintf('<div class="fus-info">%s</div>', __('You are not allowed to edit', 'front-editor'))];
			}
		}


		return ['status' => true];
	}

	/**
	 * Check if guest post is enabled
	 *
	 * @param [type] $form_settings
	 * @return void
	 */
	public static function guest_posting_enabled($form_settings)
	{
		if (empty($form_settings)) {
			return false;
		}

		if (isset($form_settings['guest_post'])) {
			if ($form_settings['guest_post'] === 'true') {
				return true;
			}
		}

		return false;
	}

	/**
	 * May this form edit this post: the post was created with it, or it is for the post's type
	 *
	 * @param int $form_id
	 * @param int $post_id
	 * @return bool
	 */
	public static function form_matches_post_type($form_id, $post_id)
	{
		$form_id = (int) $form_id;
		$post_id = (int) $post_id;

		if ($form_id && (int) get_post_meta($post_id, 'BFE_the_post_edited_by', true) === $form_id) {
			return true;
		}

		$form_settings = $form_id ? get_post_meta($form_id, 'fe_form_settings', true) : [];
		$form_post_type = is_array($form_settings) && !empty($form_settings['fe_post_type']) ? $form_settings['fe_post_type'] : 'post';

		return get_post_type($post_id) === $form_post_type;
	}

	/**
	 * Getting edit links by id
	 *
	 * Posts created with a form keep using that form. Posts created elsewhere
	 * (wp-admin, imports, other plugins) get the WordPress editor when the
	 * current user can open it, otherwise the fallback front-end form.
	 *
	 * @param integer $post_id past id to get link.
	 * @return string|false
	 */
	public static function get_post_edit_link($post_id)
	{
		$post_id = (int) $post_id;

		if (!$post_id) {
			return false;
		}

		$form_id = (int) get_post_meta($post_id, 'BFE_the_post_edited_by', true);

		if ($form_id && get_post_type($form_id) === 'fe_post_form') {
			$link = self::get_form_edit_link($post_id, $form_id);

			// The form can no longer edit the post (deleted form, "Disable Editing"
			// or no edit page). Editors can still open the post in WordPress.
			if (!$link) {
				$link = self::get_wordpress_edit_link($post_id);
			}

			return apply_filters('bfe_post_edit_link', $link, $post_id, $form_id);
		}

		$mode = self::get_foreign_post_edit_mode();

		if ($mode === 'disabled') {
			return apply_filters('bfe_post_edit_link', false, $post_id, 0);
		}

		if ($mode === 'wp_editor' || $mode === 'auto') {
			$link = self::get_wordpress_edit_link($post_id);

			if ($link || $mode === 'wp_editor') {
				return apply_filters('bfe_post_edit_link', $link, $post_id, 0);
			}
		}

		$form_id = self::get_foreign_post_form_id($post_id);

		if (!$form_id) {
			return apply_filters('bfe_post_edit_link', false, $post_id, 0);
		}

		$link = self::get_form_edit_link($post_id, $form_id);

		return apply_filters('bfe_post_edit_link', $link, $post_id, $form_id);
	}

	/**
	 * Front-end form link for a post, never the WordPress editor
	 *
	 * Used where the link is labelled "Edit in front editor": a post edited
	 * with EditorJS should open the form, even for an administrator who would
	 * get the WordPress editor from get_post_edit_link(). Posts created
	 * outside the plugin have no such link when that editing is disabled.
	 *
	 * @param int $post_id
	 * @return string|false
	 */
	public static function get_front_edit_link($post_id)
	{
		$post_id = (int) $post_id;

		if (!$post_id) {
			return false;
		}

		$form_id = (int) get_post_meta($post_id, 'BFE_the_post_edited_by', true);

		if (!$form_id || get_post_type($form_id) !== 'fe_post_form') {
			if (self::get_foreign_post_edit_mode() === 'disabled') {
				return false;
			}

			$form_id = self::get_foreign_post_form_id($post_id);
		}

		return $form_id ? self::get_form_edit_link($post_id, $form_id) : false;
	}

	/**
	 * Link of a form's edit page for a post
	 *
	 * @param int $post_id
	 * @param int $form_id
	 * @return string|false
	 */
	public static function get_form_edit_link($post_id, $form_id)
	{
		$post_id = (int) $post_id;
		$form_id = (int) $form_id;

		if (!$post_id || !$form_id || get_post_type($form_id) !== 'fe_post_form') {
			return false;
		}

		$form_settings = get_post_meta($form_id, 'fe_form_settings', true);

		if (empty($form_settings) || !is_array($form_settings)) {
			return false;
		}

		$default_page = get_page_by_path('front-user-submit-form');
		$default_page_id = $default_page instanceof \WP_Post ? $default_page->ID : 0;
		$edit_page_settings = $form_settings['post_edit_page'] ?? null;

		// this mean that user did not set up yet this settings and for old users it will work
		if ($edit_page_settings === null) {
			return $default_page_id ? self::build_edit_link($default_page_id, $post_id) : false;
		}

		if ($edit_page_settings === 'disable') {
			return false;
		}

		if ($edit_page_settings === 'same_page') {
			$post_created_from_page = (int) get_post_meta($post_id, 'fus_post_created_from_page', true);

			if ($post_created_from_page) {
				$link = self::build_edit_link($post_created_from_page, $post_id);

				if ($link) {
					return $link;
				}
			}

			// posts created outside the plugin have no page they were created from
			return $default_page_id ? self::build_edit_link($default_page_id, $post_id) : false;
		}

		return self::build_edit_link((int) $edit_page_settings, $post_id);
	}

	/**
	 * URL of the form page with ?post_id=
	 *
	 * @param int $page_id
	 * @param int $post_id
	 * @return string|false
	 */
	private static function build_edit_link($page_id, $post_id)
	{
		$page_url = get_permalink($page_id);

		if (!$page_url) {
			return false;
		}

		return add_query_arg('post_id', (int) $post_id, $page_url);
	}

	/**
	 * WordPress editor link (Gutenberg or Classic, depending on the site)
	 *
	 * @param int $post_id
	 * @return string|false
	 */
	public static function get_wordpress_edit_link($post_id)
	{
		$post_id = (int) $post_id;

		if (!$post_id || !current_user_can('edit_post', $post_id)) {
			return false;
		}

		$link = get_edit_post_link($post_id, 'raw');

		return $link ? $link : false;
	}

	/**
	 * How posts created outside the plugin are edited
	 *
	 * auto       WordPress editor for users who can open it, otherwise a form
	 * wp_editor  WordPress editor only
	 * front_form form only
	 * disabled   no edit link
	 *
	 * @return string
	 */
	public static function get_foreign_post_edit_mode()
	{
		$mode = get_option('bfe_front_editor_foreign_post_edit', 'auto');
		$modes = ['auto', 'wp_editor', 'front_form', 'disabled'];

		return in_array($mode, $modes, true) ? $mode : 'auto';
	}

	/**
	 * Form used for posts created outside the plugin
	 *
	 * @param int $post_id
	 * @return int
	 */
	public static function get_foreign_post_form_id($post_id)
	{
		static $cache = [];

		$post_id = (int) $post_id;

		if (!$post_id) {
			return 0;
		}

		$cache_key = get_current_blog_id() . ':' . $post_id;

		if (array_key_exists($cache_key, $cache)) {
			return $cache[$cache_key];
		}

		$form_id = 0;
		$configured = get_option('bfe_front_editor_foreign_post_form', 'auto');

		if ($configured !== 'auto') {
			$form_id = (int) $configured;

			if ($form_id && !self::is_form_suitable_for_post($form_id, $post_id)) {
				$form_id = 0;
			}
		} else {
			// EditorJS keeps blocks it cannot edit, other editors may simplify them:
			// a form with EditorJS first, then any content editor, then any form
			foreach (self::get_ranked_forms() as $candidate) {
				if (self::is_form_suitable_for_post($candidate, $post_id)) {
					$form_id = $candidate;
					break;
				}
			}
		}

		$form_id = (int) apply_filters('bfe_post_edit_form_id', $form_id, $post_id);

		if ($form_id && !self::is_form_suitable_for_post($form_id, $post_id)) {
			$form_id = 0;
		}

		$cache[$cache_key] = $form_id;

		return $form_id;
	}

	/**
	 * Published forms, best first for posts created outside the plugin
	 *
	 * Forms with EditorJS (it keeps blocks it cannot edit), then forms with another
	 * content editor, then the rest; in menu and date order. Cached until a post
	 * changes, so a list of many posts reads the forms once.
	 *
	 * @return int[]
	 */
	private static function get_ranked_forms()
	{
		static $cache = [];

		$key = get_current_blog_id() . ':' . wp_cache_get_last_changed('posts');

		if (isset($cache[$key])) {
			return $cache[$key];
		}

		$form_ids = get_posts([
			'post_type'      => 'fe_post_form',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => ['menu_order' => 'ASC', 'date' => 'ASC'],
		]);

		$ranked = [];

		foreach ($form_ids as $position => $form_id) {
			$editor = self::form_content_editor_type($form_id);
			$rank = $editor === 'post_content_editor_js' ? 2 : ($editor ? 1 : 0);
			$ranked[] = ['id' => (int) $form_id, 'rank' => $rank, 'position' => $position];
		}

		usort($ranked, function ($a, $b) {
			return $b['rank'] <=> $a['rank'] ?: $a['position'] <=> $b['position'];
		});

		$cache = [$key => array_column($ranked, 'id')];

		return $cache[$key];
	}

	/**
	 * Can this form edit this post: same post type, editing enabled, edit page exists
	 *
	 * @param int $form_id
	 * @param int $post_id
	 * @return bool
	 */
	private static function is_form_suitable_for_post($form_id, $post_id)
	{
		$form_id = (int) $form_id;
		$post_id = (int) $post_id;

		if (!$form_id || !$post_id || get_post_type($form_id) !== 'fe_post_form' || get_post_status($form_id) !== 'publish') {
			return false;
		}

		$form_settings = get_post_meta($form_id, 'fe_form_settings', true);

		if (empty($form_settings) || !is_array($form_settings)) {
			return false;
		}

		$form_post_type = $form_settings['fe_post_type'] ?? 'post';

		if ($form_post_type !== get_post_type($post_id)) {
			return false;
		}

		// A foreign post has no page it was created from. "Same page" then means
		// the default form page, which must really contain this form.
		if (!self::form_has_edit_page($form_id)) {
			return false;
		}

		return (bool) self::get_form_edit_link($post_id, $form_id);
	}

	/**
	 * Does the page content contain the shortcode of this form
	 *
	 * @param string $content
	 * @param int    $form_id
	 * @return bool
	 */
	public static function page_contains_form($content, $form_id)
	{
		$id = preg_quote((string) $form_id, '/');
		$shortcode = '/\[fe_form\b[^\]]*\bid\s*=\s*["\']?' . $id . '(?![0-9])["\']?[^\]]*\]/i';
		$block = '/<!--\s+wp:bfe\/bfe-block\s+\{[^}]*"id"\s*:\s*"?' . $id . '(?![0-9])/';

		return (bool) preg_match($shortcode, (string) $content) || (bool) preg_match($block, (string) $content);
	}

	/**
	 * Does the form have a page a visitor can open to edit a post
	 *
	 * @param int $form_id
	 * @return bool
	 */
	public static function form_has_edit_page($form_id)
	{
		$form_id = (int) $form_id;

		if (!$form_id || get_post_type($form_id) !== 'fe_post_form') {
			return false;
		}

		$form_settings = get_post_meta($form_id, 'fe_form_settings', true);

		if (empty($form_settings) || !is_array($form_settings)) {
			return false;
		}

		$edit_page = $form_settings['post_edit_page'] ?? null;

		if ($edit_page === 'disable') {
			return false;
		}

		if ($edit_page !== null && $edit_page !== 'same_page') {
			// a page the admin picked: the form may be in a page builder or template
			$page = get_post((int) $edit_page);

			return $page instanceof \WP_Post && $page->post_status === 'publish';
		}

		// "Same page" has no page for a post made elsewhere: the default form page
		// is used, and it must really show this form
		$page = get_page_by_path('front-user-submit-form');

		return $page instanceof \WP_Post
			&& $page->post_status === 'publish'
			&& self::page_contains_form($page->post_content, $form_id);
	}

	/**
	 * Does the form have an editor field that saves to the post content
	 *
	 * @param int $form_id
	 * @return bool
	 */
	public static function form_edits_post_content($form_id)
	{
		return self::form_content_editor_type($form_id) !== '';
	}

	/**
	 * Type of the editor field that saves to the post content, '' when there is none
	 *
	 * @param int $form_id
	 * @return string post_content_editor_js, tinymce, md_editor, textarea or ''
	 */
	public static function form_content_editor_type($form_id)
	{
		$fields = Form::get_form_fields($form_id);
		$editors = ['post_content_editor_js', 'tinymce', 'md_editor', 'textarea'];

		foreach ((array) $fields as $field) {
			$type = $field['type'] ?? '';

			if (!in_array($type, $editors, true)) {
				continue;
			}

			if (($field['save_to'] ?? '') === 'post_content' || !empty($field['post_content'])) {
				return $type;
			}
		}

		return '';
	}

	/**
	 * Inline style of the form buttons from the button color settings of the form
	 *
	 * The main button (Submit) gets the colors. The other buttons (Save Draft,
	 * Add New, Preview) are outlined in the button color: they get it as the
	 * --fus-button-accent variable, the stylesheet draws them (and their hover).
	 * Only colors and a number of pixels are taken, so a setting cannot add
	 * other CSS or break out of the style attribute.
	 *
	 * @param array  $form_settings
	 * @param string $variant 'primary' or 'secondary'.
	 * @return string CSS declarations, '' when the form has no button design
	 */
	public static function form_buttons_style($form_settings, $variant = 'primary')
	{
		$buttons = $form_settings['design']['buttons'] ?? [];

		if (!is_array($buttons)) {
			return '';
		}

		$background = self::css_color($buttons['background'] ?? '');
		$text = self::css_color($buttons['color'] ?? '');
		$css = [];

		if ($variant === 'secondary') {
			// a white or very light button color would draw a white outline: the text color is used then
			$accent = $text !== '' && self::is_light_color($background) ? $text : $background;
			if ($accent !== '') {
				$css[] = '--fus-button-accent:' . $accent;
			}
		} else {
			if ($background !== '') {
				$css[] = 'background:' . $background;
			}

			if ($text !== '') {
				$css[] = 'color:' . $text;
			}

			if (self::css_color($buttons['border'] ?? '') !== '') {
				$css[] = 'border:1px solid ' . self::css_color($buttons['border']);
			}
		}

		// 5 is the value the setting always had: it was saved with every form but never
		// applied, so it keeps the rounding of the design; other values are applied
		if (isset($buttons['border-radius']) && is_numeric($buttons['border-radius']) && (int) $buttons['border-radius'] !== self::DEFAULT_BUTTON_RADIUS) {
			$css[] = sprintf('border-radius:%dpx', max(0, (int) $buttons['border-radius']));
		}

		return implode(';', $css);
	}

	/**
	 * A color value from the settings, or '' when it is not a plain color
	 *
	 * @param mixed $value
	 * @return string
	 */
	public static function css_color($value)
	{
		$value = trim((string) $value);
		$pattern = '/^(#[0-9a-f]{3,8}|(rgb|hsl)a?\([0-9.,%\s\/deg]+\)|[a-z]{3,20})$/i';

		return preg_match($pattern, $value) ? $value : '';
	}

	/**
	 * Whether a hex color is so light that it does not show on white
	 *
	 * @param string $color
	 * @return bool false for colors that are not hex
	 */
	public static function is_light_color($color)
	{
		if (strtolower($color) === 'white') {
			return true;
		}

		if (!preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $color, $match)) {
			return false;
		}

		$hex = strlen($match[1]) === 3 ? preg_replace('/(.)/', '$1$1', $match[1]) : $match[1];
		list($red, $green, $blue) = array_map('hexdec', str_split($hex, 2));
		// relative luminance, sRGB
		$channel = function ($value) {
			$value /= 255;
			return $value <= 0.03928 ? $value / 12.92 : pow(($value + 0.055) / 1.055, 2.4);
		};
		$luminance = 0.2126 * $channel($red) + 0.7152 * $channel($green) + 0.0722 * $channel($blue);

		return $luminance > 0.8;
	}

	/**
	 * Required fields of a form for the check in the browser
	 *
	 * The browser checks them all before the form is sent and shows every empty
	 * one at once; the server checks them again, one at a time.
	 *
	 * @param array $fields_list form builder fields.
	 * @return array[] type, name and error message of each required field
	 */
	public static function required_fields($fields_list)
	{
		$checked_types = ['post_title', 'text', 'number', 'date', 'textarea', 'tinymce', 'md_editor', 'post_content_editor_js', 'select', 'radio-group', 'checkbox-group', 'file', 'featured_image', 'google_map'];
		$required = [];

		foreach ((array) $fields_list as $field) {
			$type = (string) ($field['type'] ?? '');
			$is_known_type = in_array($type, $checked_types, true) || strpos($type, 'tax_') === 0;

			if (!is_array($field) || empty($field['required']) || !$is_known_type) {
				continue;
			}

			$label = trim(wp_strip_all_tags(html_entity_decode((string) ($field['label'] ?? ''), ENT_QUOTES, 'UTF-8')));
			/* Translators: %s field label */
			$message = $label !== '' ? sprintf(__('%s is required', 'front-editor'), $label) : __('This field is required', 'front-editor');

			if (!empty($field['required_error_text'])) {
				$message = (string) $field['required_error_text'];
			}

			$required[] = [
				'type' => $type,
				'name' => (string) ($field['name'] ?? ''),
				'message' => wp_strip_all_tags($message),
			];
		}

		return $required;
	}

	/**
	 * Get content of
	 * @param int $post_id
	 * @return array|bool|string
	 */
	public static function get_post_content(int $post_id)
	{
		$content_post = get_post($post_id);

		if(empty($content_post)){
			return false;
		}

		$content = $content_post->post_content;
		$content = str_replace(']]>', ']]&gt;', $content);
		return $content;
	}

	public static function get_field_content($post_id, array $settings){
		$content = '';

		// the placeholder is a hint, never content: shown as a hint by the field (tinymce.php, mdeditor.php)
		if ($post_id === 'new' || empty($post_id)) {
			return $content;
		}

		if (isset($settings['save_to']) && !empty($settings['save_to'])) {
			if ($settings['save_to'] === 'post_content') {
				$content = self::get_post_content($post_id);
			} elseif ($settings['save_to'] === 'post_excerpt') {
				// not get_the_excerpt(): it makes one up from the content, which would be saved as a manual excerpt
				$content = get_post_field('post_excerpt', $post_id, 'raw');
			} else {
				$content = get_post_meta($post_id, $settings['name'], true);
			}
		} elseif ($settings['post_content'] === true) {
			$content = self::get_post_content($post_id);
		} else {
			$content = get_post_meta($post_id, $settings['name'], true);
		}

		return $content;
	}
}
