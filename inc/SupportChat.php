<?php

namespace BFE;

// Exit if accessed directly
defined('ABSPATH') || exit;

/**
 * "Chat with support" button on the plugin's admin pages.
 *
 * The chat is a third-party widget (re:plain). It used to load together with the page, which ran a
 * foreign script inside wp-admin without the admin asking for it. Now the page only gets a button:
 * nothing is requested from replain.cc (no script tag, preload or iframe) until the admin clicks it.
 *
 * @package bfee
 */
class SupportChat
{
  const WIDGET_ID = 'a9e898d6-1341-4462-8045-ce4eb7392d6c';
  const WIDGET_SCRIPT_URL = 'https://widget.replain.cc/dist/client.js';
  const BUTTON_ID = 'fus-support-chat-button';

  /**
   * Values of the "page" query argument of the plugin's admin pages with the button
   */
  const PAGES = [
    'fe-post-forms',
    'fe-global-settings',
    'front_editor_settings-affiliation',
    'front_editor_settings-contact',
    'front_editor_settings-pricing',
  ];

  public static function init()
  {
    add_action('admin_footer', [__CLASS__, 'render']);
  }

  /**
   * The button and the script behind it, for admins on the plugin's pages only
   */
  public static function render()
  {
    if (!current_user_can('manage_options') || !self::is_plugin_page()) {
      return;
    }

    self::render_styles();
    self::render_button();
    self::render_script();
  }

  /**
   * @return bool Whether the current admin page is one of the plugin's pages
   */
  public static function is_plugin_page()
  {
    if (!isset($_GET['page'])) {
      return false;
    }

    $page = sanitize_key(wp_unslash($_GET['page']));

    return in_array($page, self::PAGES, true);
  }

  /**
   * Collapsed: a round icon button, so it covers little of the page. The label stays in the page
   * (visually hidden, not display:none) as the accessible name. Expanded (hover, keyboard focus,
   * or class is-expanded while loading / after an error): a pill with the label.
   */
  protected static function render_styles()
  {
    $css = <<<'CSS'
#__ID__ {
  position: fixed; right: 20px; bottom: 20px; z-index: 9990;
  display: inline-flex; align-items: center; justify-content: center; gap: 6px;
  box-sizing: border-box; width: 56px; height: 56px; min-height: 56px; padding: 0;
  border-radius: 50%; box-shadow: 0 2px 8px rgba(0, 0, 0, .25);
}
#__ID__ .dashicons { width: 24px; height: 24px; font-size: 24px; }
#__ID__ .fus-support-chat-label {
  position: absolute; width: 1px; height: 1px; overflow: hidden;
  clip: rect(0 0 0 0); clip-path: inset(50%); white-space: nowrap;
}
#__ID__:hover, #__ID__:focus-visible, #__ID__.is-expanded {
  width: auto; padding: 0 18px 0 14px; border-radius: 999px;
}
#__ID__:hover .fus-support-chat-label,
#__ID__:focus-visible .fus-support-chat-label,
#__ID__.is-expanded .fus-support-chat-label {
  position: static; width: auto; height: auto; overflow: visible; clip: auto; clip-path: none;
}
CSS;

    printf("<style>%s</style>\n", str_replace('__ID__', esc_attr(self::BUTTON_ID), $css));
  }

  protected static function render_button()
  {
    printf(
      '<button type="button" id="%1$s" class="button button-primary" title="%2$s">'
        . '<span class="dashicons dashicons-format-chat" aria-hidden="true"></span>'
        . '<span class="fus-support-chat-label">%3$s</span></button>' . "\n",
      esc_attr(self::BUTTON_ID),
      esc_attr__('Opens a chat with the plugin developer. The chat window loads from replain.cc only after this click.', 'front-editor'),
      esc_html__('Chat with support', 'front-editor')
    );
  }

  /**
   * On click: set the widget options, then add the widget script to the page. The script is added
   * once at a time; if it fails to load, the button is usable again.
   */
  protected static function render_script()
  {
    $config = [
      'buttonId' => self::BUTTON_ID,
      'widgetId' => self::WIDGET_ID,
      'scriptUrl' => self::WIDGET_SCRIPT_URL,
      'loadingText' => __('Loading…', 'front-editor'),
      'errorText' => __('The chat could not be loaded. Try again later.', 'front-editor'),
    ];

    $script = <<<'JS'
const button = document.getElementById(config.buttonId);
if (!button) {
  return;
}
const label = button.querySelector('.fus-support-chat-label');
let isLoading = false;

function showError() {
  isLoading = false;
  button.disabled = false;
  button.classList.add('is-expanded');
  label.textContent = config.errorText;
  button.title = config.errorText;
}

button.addEventListener('click', function () {
  if (isLoading) {
    return;
  }
  isLoading = true;
  button.disabled = true;
  button.classList.add('is-expanded');
  label.textContent = config.loadingText;

  window.replainSettings = { id: config.widgetId, openChatAfterPageLoad: true };

  const widget = document.createElement('script');
  widget.async = true;
  widget.src = config.scriptUrl;
  widget.addEventListener('load', function () {
    button.remove();
  });
  widget.addEventListener('error', function () {
    widget.remove();
    showError();
  });
  document.body.appendChild(widget);
});
JS;

    printf(
      "<script>\n(function (config) {\n%s\n})(%s);\n</script>\n",
      $script,
      wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP)
    );
  }
}
SupportChat::init();
