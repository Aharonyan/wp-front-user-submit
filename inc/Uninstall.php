<?php

namespace BFE;

// Exit if accessed directly
defined('ABSPATH') || exit;

/**
 * Clean up when the plugin is deleted (Freemius "after_uninstall": an uninstall.php would
 * stop the Freemius uninstall feedback). Runs without the rest of the plugin loaded.
 *
 * Forms, posts, their field values and pages stay: they are the site owner's content, and a page
 * with a form or the dashboard is easy to lose on "delete and install again".
 *
 * @package bfee
 */
class Uninstall
{
  /**
   * Options that hold secrets or only plugin state
   */
  const OPTIONS = [
    'bfe_ai_settings', // AI provider API keys
    'fus_review_notice',
    'fus_subscriber_upload_notice',
    'fus_form_json_repaired',
  ];

  const CRON_HOOKS = ['bfe_cleanup_guest_uploads', 'bfe_ai_generate_post_meta'];

  // main file of every copy of the plugin (free and Pro)
  const MAIN_FILE = 'front-editor.php';

  public static function run()
  {
    // the other copy (Pro next to the free version, or the other way round) still uses the settings and AI keys
    if (self::other_copy_installed()) {
      return;
    }

    foreach (self::OPTIONS as $option) {
      delete_option($option);
    }

    foreach (self::CRON_HOOKS as $hook) {
      wp_unschedule_hook($hook);
    }
  }

  /**
   * @return bool another folder in wp-content/plugins holds a copy of this plugin
   */
  public static function other_copy_installed()
  {
    if (!function_exists('get_plugins')) {
      require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $own_folder = basename(dirname(__DIR__));
    foreach (array_keys(get_plugins()) as $plugin_file) {
      if (basename($plugin_file) === self::MAIN_FILE && dirname($plugin_file) !== $own_folder) {
        return true;
      }
    }

    return false;
  }
}
