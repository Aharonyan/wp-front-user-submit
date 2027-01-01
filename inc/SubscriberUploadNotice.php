<?php

namespace BFE;

// Exit if accessed directly
defined('ABSPATH') || exit;

/**
 * Versions before 5.4.3 gave the Subscriber role the upload_files capability on activation.
 * The forms upload through their own routes and do not need it. The right is never taken away
 * silently (a site may rely on it): the admin decides once with this notice.
 *
 * @package bfee
 */
class SubscriberUploadNotice
{
  const OPTION_NAME = 'fus_subscriber_upload_notice';
  const ACTION = 'fus_subscriber_upload_notice';

  public static function init()
  {
    add_action('admin_notices', [__CLASS__, 'render']);
    add_action('admin_post_' . self::ACTION, [__CLASS__, 'handle_choice']);
  }

  /**
   * @return bool
   */
  public static function should_show()
  {
    if (!current_user_can('manage_options') || get_option(self::OPTION_NAME)) {
      return false;
    }

    $role = get_role('subscriber');

    return $role && $role->has_cap('upload_files');
  }

  public static function render()
  {
    if (!self::should_show()) {
      return;
    }

    $choice_url = function ($choice) {
      return wp_nonce_url(admin_url('admin-post.php?action=' . self::ACTION . '&choice=' . $choice), self::ACTION);
    };

    printf(
      '<div class="notice notice-info"><p><strong>Front User Submit:</strong> %s</p><p><a class="button button-primary" href="%s">%s</a> <a class="button" href="%s">%s</a></p></div>',
      esc_html__('Older versions of the plugin gave Subscribers the right to upload files to the Media Library. Without it, Subscribers can no longer pick a featured image from the Media Library or use the EditorJS gallery: they upload images from their device instead (featured image, file fields and EditorJS images keep working). Remove this right from Subscribers?', 'front-editor'),
      esc_url($choice_url('remove')),
      esc_html__('Remove the right', 'front-editor'),
      esc_url($choice_url('keep')),
      esc_html__('Keep it', 'front-editor')
    );
  }

  /**
   * admin-post.php?action=fus_subscriber_upload_notice&choice=remove|keep
   *
   * @return void
   */
  public static function handle_choice()
  {
    check_admin_referer(self::ACTION);
    if (!current_user_can('manage_options')) {
      wp_die(esc_html__('Sorry, you are not allowed to do that.', 'front-editor'), '', 403);
    }

    $choice = isset($_GET['choice']) ? sanitize_key(wp_unslash($_GET['choice'])) : '';
    if (!in_array($choice, ['remove', 'keep'], true)) {
      wp_die(esc_html__('Unknown choice.', 'front-editor'), '', 400);
    }

    if ($choice === 'remove') {
      $role = get_role('subscriber');
      if ($role) {
        $role->remove_cap('upload_files');
      }
    }
    update_option(self::OPTION_NAME, $choice, false);

    wp_safe_redirect(wp_get_referer() ?: admin_url());
    exit;
  }
}

SubscriberUploadNotice::init();
