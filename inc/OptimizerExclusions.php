<?php

namespace BFE;

// Exit if accessed directly
defined('ABSPATH') || exit;

/**
 * Speed plugins defer, delay or combine JavaScript. TinyMCE and the form start with inline
 * scripts (tinymce.init, var editor_data) that need their files loaded first; deferred or
 * delayed, the editors do not start ("tinymce is not defined"). Keep these scripts as they are,
 * only on pages with a form. The "unused CSS" safelist is one list for the whole site in both
 * plugins, so it is always added: it only keeps the plugin's own prefixed rules.
 * Autoptimize: see TinyMCE::autoptimize_keep_editor_scripts().
 *
 * @package bfee
 */
class OptimizerExclusions
{
  public static function init()
  {
    // WP Rocket
    add_filter('rocket_exclude_defer_js', [__CLASS__, 'add_patterns']);
    add_filter('rocket_delay_js_exclusions', [__CLASS__, 'add_patterns']);
    add_filter('rocket_exclude_js', [__CLASS__, 'add_patterns']);
    // LiteSpeed Cache
    add_filter('litespeed_optm_js_defer_exc', [__CLASS__, 'add_patterns']);
    add_filter('litespeed_optimize_js_excludes', [__CLASS__, 'add_patterns']);

    // "Remove unused CSS": keep styles of elements the form scripts add after the page loaded
    add_filter('rocket_rucss_safelist', [__CLASS__, 'add_css_safelist']);
    add_filter('litespeed_ucss_whitelist', [__CLASS__, 'add_css_safelist']);
  }

  /**
   * Selectors of elements that only scripts create: select boxes, upload items, messages,
   * EditorJS menus, field errors
   *
   * @param array|mixed $safelist
   * @return array
   */
  public static function add_css_safelist($safelist)
  {
    $selectors = ['.fus-(.*)', '.bfe-(.*)', '.ss-(.*)', '.filepond(.*)', '.swal2-(.*)', '.ce-(.*)', '.cdx-(.*)', '.field_error', '.chosen'];

    return array_values(array_unique(array_merge((array) $safelist, $selectors)));
  }

  /**
   * Parts of script URLs (and inline script text) the speed plugins must leave alone
   *
   * @return string[]
   */
  public static function patterns()
  {
    return [
      // the form script needs jQuery before it runs
      '/wp-includes/js/jquery/',
      '/wp-includes/js/tinymce/',
      '/wp-admin/js/editor',
      wp_make_link_relative(FUS__PLUGIN_URL) . 'build/',
      'editor_data',
      'tinyMCEPreInit',
    ];
  }

  /**
   * Only pages with a form: other pages keep the speed plugin's full optimisation
   *
   * @param array|mixed $excluded
   * @return array
   */
  public static function add_patterns($excluded)
  {
    if (!self::page_has_form()) {
      return $excluded;
    }

    return array_values(array_unique(array_merge((array) $excluded, self::patterns())));
  }

  /**
   * The form script was added on this page (shortcode, block, widget, page builder),
   * or the page content holds a form
   *
   * @return bool
   */
  public static function page_has_form()
  {
    if (wp_script_is('bfee-editor.js', 'enqueued') || wp_script_is('bfee-editor.js', 'done')) {
      return true;
    }

    $post = is_singular() ? get_queried_object() : null;
    if (!$post instanceof \WP_Post) {
      return false;
    }
    $has_form = has_shortcode($post->post_content, 'fe_form') || has_block('bfe/bfe-block', $post);

    // see UploadSecurity::prepare_visitor_for_form_page()
    return (bool) apply_filters('bfe_page_has_form', $has_form, $post);
  }
}

OptimizerExclusions::init();
