<?php

namespace BFE;

// Exit if accessed directly
defined('ABSPATH') || exit;

/**
 * "Getting started" panel on top of the Post Forms list, for new installs only: four
 * steps from "who can submit" to the first published post, each read from the site.
 * Also adds text boxes to the Freemius deactivation form.
 *
 * @package bfee
 */
class GettingStarted
{
  const OPTION_NAME = 'fus_getting_started';
  const ACTION = 'fus_getting_started';
  const FORMS_PAGE = 'fe-post-forms';
  // the plugin menu opens the forms list under this slug too
  const MENU_PAGE = 'front_editor_settings';
  const DEMO_FORM_SLUG = 'front-user-submit-form';
  const DOCS_URL = 'https://wpuserpublish.com/docs/';
  // settings of the login and registration forms (LoginRegisterShortcodes::OPTION_NAME)
  const REGISTER_OPTION_NAME = 'bfe_general_settings_login_register_group_options';

  public static function init()
  {
    // before DemoData creates the demo form (priority 10): a site without forms is new
    add_action('BFE_activate', [__CLASS__, 'remember_new_install'], 5);
    add_action('admin_post_' . self::ACTION, [__CLASS__, 'handle_action']);
    add_action('bfe_post_forms_list_top', [__CLASS__, 'render']);
    add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_styles']);
    fe_fs()->add_filter('uninstall_reasons', [__CLASS__, 'uninstall_reasons']);
  }

  /**
   * Store the activation time of a new install, the panel is only for those.
   * Updating or activating again on a site that used the plugin stores nothing.
   *
   * @return void
   */
  public static function remember_new_install()
  {
    if (get_option(self::OPTION_NAME) !== false || self::was_used_before()) {
      return;
    }

    add_option(self::OPTION_NAME, ['activated' => time()], '', false);

    // registration form of a new install also runs the WordPress registration checks (captcha, anti-spam plugins);
    // sites that updated keep them off until the admin turns them on
    $register_options = get_option(self::REGISTER_OPTION_NAME, []);
    $register_options = is_array($register_options) ? $register_options : [];
    if (!isset($register_options['registration_wp_checks'])) {
      update_option(self::REGISTER_OPTION_NAME, array_merge($register_options, ['registration_wp_checks' => '1']));
    }
  }

  /**
   * @return bool the site has a form, the dashboard page or a post sent through a form
   */
  private static function was_used_before()
  {
    global $wpdb;

    $plugin_post = $wpdb->get_var($wpdb->prepare(
      "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s OR (post_type = %s AND post_name = %s) LIMIT 1",
      'fe_post_form',
      'page',
      'fe-fs-user-admin'
    ));

    return $plugin_post || $wpdb->get_var($wpdb->prepare(
      "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1",
      'BFE_the_post_edited_by'
    ));
  }

  /**
   * @return array activated, hidden, members_only, post_opened
   */
  private static function state()
  {
    $state = get_option(self::OPTION_NAME);

    return is_array($state) ? $state : [];
  }

  private static function save_state(array $changes)
  {
    update_option(self::OPTION_NAME, array_merge(self::state(), $changes), false);
  }

  /**
   * @return bool
   */
  public static function is_visible()
  {
    $state = self::state();

    return !empty($state['activated']) && empty($state['hidden']) && current_user_can('manage_options');
  }

  /**
   * The form the steps are about: the demo form, else the oldest published one
   *
   * @return int 0 when there is no form
   */
  public static function target_form_id()
  {
    $demo = get_page_by_path(self::DEMO_FORM_SLUG, OBJECT, 'fe_post_form');
    if ($demo instanceof \WP_Post && $demo->post_status === 'publish') {
      return (int) $demo->ID;
    }

    $forms = get_posts([
      'post_type'      => 'fe_post_form',
      'post_status'    => 'publish',
      'posts_per_page' => 1,
      'orderby'        => ['date' => 'ASC', 'ID' => 'ASC'],
      'fields'         => 'ids',
    ]);

    return $forms ? (int) $forms[0] : 0;
  }

  private static function form_settings($form_id)
  {
    $settings = $form_id ? get_post_meta($form_id, 'fe_form_settings', true) : [];

    return is_array($settings) ? $settings : [];
  }

  /**
   * A published page anyone can open that shows the form
   *
   * @param int $form_id
   * @return int 0 when there is none
   */
  public static function form_page_id($form_id)
  {
    global $wpdb;

    $pages = $wpdb->get_results($wpdb->prepare(
      "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_password = '' AND (post_content LIKE %s OR post_content LIKE %s) ORDER BY ID ASC",
      '%' . $wpdb->esc_like('[fe_form') . '%',
      '%' . $wpdb->esc_like('wp:bfe/bfe-block') . '%'
    ));

    foreach ($pages as $page) {
      if (Editor::page_contains_form($page->post_content, $form_id)) {
        return (int) $page->ID;
      }
    }

    return 0;
  }

  /**
   * @return int the newest post that came through a form and is not in the trash, or 0
   */
  public static function latest_submitted_post_id()
  {
    global $wpdb;

    return (int) $wpdb->get_var($wpdb->prepare(
      "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE pm.meta_key = %s AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit') ORDER BY p.post_date DESC, p.ID DESC LIMIT 1",
      'BFE_the_post_edited_by'
    ));
  }

  /**
   * Where the site stands
   *
   * @return array form_id, page_id, post_id, guests, reviewed and done (step => bool)
   */
  public static function steps()
  {
    $form_id = self::target_form_id();
    $settings = self::form_settings($form_id);
    $state = self::state();
    $page_id = $form_id ? self::form_page_id($form_id) : 0;
    $post_id = self::latest_submitted_post_id();
    $guests = Editor::guest_posting_enabled($settings);

    return [
      'form_id'  => $form_id,
      'page_id'  => $page_id,
      'post_id'  => $post_id,
      'guests'   => $guests,
      // guest posts wait for review and the admin gets an email
      'reviewed' => $guests && ($settings['fe_post_status'] ?? '') === 'pending' && !empty($settings['admin_notifications']),
      'done'     => [
        'who'     => $guests || !empty($state['members_only']),
        'page'    => $page_id > 0,
        'test'    => $post_id > 0,
        'publish' => !empty($state['post_opened']),
      ],
    ];
  }

  /**
   * Form settings for guest posting with review: the values the form builder stores.
   * Every other setting stays, and so do an own notification subject and text.
   *
   * @param array  $settings
   * @param string $admin_email
   * @return array
   */
  public static function guest_settings(array $settings, $admin_email)
  {
    $post_type = !empty($settings['fe_post_type']) ? sanitize_key($settings['fe_post_type']) : 'post';
    // [post_admin_link] is empty in the email about a guest post, so the address is written out
    $review_url = add_query_arg(['post_status' => 'pending', 'post_type' => $post_type], admin_url('edit.php'));

    $subject = !empty($settings['send_admin_notification_subject'])
      ? $settings['send_admin_notification_subject']
      /* Translators: keep [post_title] as it is */
      : __('New post waiting for review - [post_title]', 'front-editor');

    $text = !empty($settings['send_admin_notification_text'])
      ? $settings['send_admin_notification_text']
      : implode("\n", [
        /* Translators: keep [sitename] as it is */
        __('A new post was sent through your form on [sitename].', 'front-editor'),
        '',
        /* Translators: keep [post_title] as it is */
        __('Title: [post_title]', 'front-editor'),
        /* Translators: %s: address of the list of posts waiting for review */
        sprintf(__('Review and publish it: %s', 'front-editor'), $review_url),
      ]);

    return array_merge($settings, [
      'guest_post'                      => 'true',
      'fe_post_status'                  => 'pending',
      'admin_notifications'             => 'true',
      'send_admin_notification_to'      => $admin_email,
      'send_admin_notification_subject' => $subject,
      'send_admin_notification_text'    => $text,
    ]);
  }

  private static function allow_guests()
  {
    $form_id = self::target_form_id();
    if (!$form_id) {
      return;
    }

    $settings = self::guest_settings(self::form_settings($form_id), get_option('admin_email'));
    update_post_meta($form_id, 'fe_form_settings', wp_slash($settings));
  }

  private static function create_form_page()
  {
    $form_id = self::target_form_id();
    // a second click or an old tab must not add a second page
    if (!$form_id || self::form_page_id($form_id)) {
      return;
    }

    $page_id = wp_insert_post(wp_slash([
      'post_type'    => 'page',
      'post_status'  => 'publish',
      'post_title'   => __('Submit a post', 'front-editor'),
      'post_content' => sprintf("<!-- wp:shortcode -->\n[fe_form id=\"%d\"]\n<!-- /wp:shortcode -->", $form_id),
    ]), true);

    if (is_wp_error($page_id)) {
      wp_die(esc_html($page_id->get_error_message()), '', ['response' => 500, 'back_link' => true]);
    }
  }

  /**
   * @param string $fallback where to go when there is no post to open
   * @return string edit screen of the newest post sent through a form
   */
  private static function open_latest_post($fallback)
  {
    $post_id = self::latest_submitted_post_id();
    $link = $post_id ? get_edit_post_link($post_id, 'raw') : '';
    if (!$link) {
      return $fallback;
    }

    self::save_state(['post_opened' => true]);

    return $link;
  }

  /**
   * @param string $choice guests, members, create_page, open_post or hide
   * @return string|null where to go next, null for an unknown choice
   */
  private static function run_action($choice)
  {
    $list_url = admin_url('admin.php?page=' . self::FORMS_PAGE);

    switch ($choice) {
      case 'guests':
        self::allow_guests();
        return $list_url;
      case 'members':
        self::save_state(['members_only' => true]);
        return $list_url;
      case 'create_page':
        self::create_form_page();
        return $list_url;
      case 'open_post':
        return self::open_latest_post($list_url);
      case 'hide':
        self::save_state(['hidden' => true]);
        return $list_url;
    }

    return null;
  }

  /**
   * admin-post.php?action=fus_getting_started&do=…
   *
   * @return void
   */
  public static function handle_action()
  {
    check_admin_referer(self::ACTION);
    if (!current_user_can('manage_options')) {
      wp_die(esc_html__('Sorry, you are not allowed to do that.', 'front-editor'), '', 403);
    }

    $choice = isset($_REQUEST['do']) ? sanitize_key(wp_unslash($_REQUEST['do'])) : '';
    $location = self::run_action($choice);
    if ($location === null) {
      wp_die(esc_html__('Unknown choice.', 'front-editor'), '', 400);
    }

    wp_safe_redirect($location);
    exit;
  }

  /**
   * @param string $choice
   * @return string link with a nonce, ready for esc_url()
   */
  public static function action_url($choice)
  {
    return wp_nonce_url(admin_url(sprintf('admin-post.php?action=%s&do=%s', self::ACTION, $choice)), self::ACTION);
  }

  public static function render()
  {
    if (!self::is_visible()) {
      return;
    }

    $panel = self::steps();
    require fe_template_path('admin/getting-started.php');
  }

  public static function enqueue_styles()
  {
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if (!in_array($page, [self::FORMS_PAGE, self::MENU_PAGE], true) || !self::is_visible()) {
      return;
    }

    $file = 'assets/css/getting-started.css';
    wp_enqueue_style('fus-getting-started', FUS__PLUGIN_URL . $file, [], (string) filemtime(FUS__PLUGIN_DIR . $file));
  }

  /**
   * Text boxes for deactivation reasons that have none, so we learn what went wrong.
   * The answer is sent by the Freemius form the user already sees, nothing else is collected.
   *
   * @param array $reasons user type => list of reasons
   * @return array
   */
  public static function uninstall_reasons($reasons)
  {
    $prompts = [
      \Freemius::REASON_DIDNT_WORK             => ['textarea', __('What did not work?', 'front-editor')],
      \Freemius::REASON_COULDNT_MAKE_IT_WORK   => ['textarea', __('What was unclear?', 'front-editor')],
      \Freemius::REASON_FOUND_A_BETTER_PLUGIN  => ['textfield', __('Which plugin?', 'front-editor')],
    ];

    $add_prompt = function ($reason) use ($prompts) {
      $id = $reason['id'] ?? 0;
      if (!empty($reason['input_type']) || !isset($prompts[$id])) {
        return $reason;
      }

      [$type, $placeholder] = $prompts[$id];

      // the SDK prints the placeholder into an attribute as it is
      return array_merge($reason, ['input_type' => $type, 'input_placeholder' => esc_attr($placeholder)]);
    };

    return array_map(function ($list) use ($add_prompt) {
      return array_map($add_prompt, $list);
    }, $reasons);
  }
}

GettingStarted::init();
