<?php

namespace BFE;

// Exit if accessed directly
defined('ABSPATH') || exit;

/**
 * The plugin's REST handlers answer with wp_send_json(). With WP_DEBUG on, WordPress reports
 * that as "called incorrectly" on every request: the PHP notice is printed into the response
 * before the JSON (WP_DEBUG_DISPLAY is on by default), so the form cannot read the answer, and
 * the REST server adds the translated message as an X-WP-DoingItWrong header, which some
 * servers and proxies refuse. The answer itself is correct, so the report is skipped for the
 * plugin's own routes only.
 *
 * @package bfee
 */
class RestSendJson
{
  const NAMESPACE_PREFIX = '/bfe/v1/';

  public static function init()
  {
    add_filter('rest_request_before_callbacks', [__CLASS__, 'start'], 10, 3);
  }

  /**
   * @param mixed            $response
   * @param array            $handler
   * @param \WP_REST_Request $request
   * @return mixed
   */
  public static function start($response, $handler, $request)
  {
    if (strpos((string) $request->get_route(), self::NAMESPACE_PREFIX) !== 0) {
      return $response;
    }

    add_filter('doing_it_wrong_trigger_error', [__CLASS__, 'skip_notice'], 10, 2);
    if (remove_action('doing_it_wrong_run', 'rest_handle_doing_it_wrong', 10)) {
      add_action('doing_it_wrong_run', [__CLASS__, 'header_unless_send_json'], 10, 3);
    }
    add_filter('rest_request_after_callbacks', [__CLASS__, 'stop'], 10);

    return $response;
  }

  /**
   * A handler that returned instead of sending JSON: the next request is reported as usual
   *
   * @param mixed $response
   * @return mixed
   */
  public static function stop($response)
  {
    remove_filter('doing_it_wrong_trigger_error', [__CLASS__, 'skip_notice'], 10);
    if (remove_action('doing_it_wrong_run', [__CLASS__, 'header_unless_send_json'], 10)) {
      add_action('doing_it_wrong_run', 'rest_handle_doing_it_wrong', 10, 3);
    }
    remove_filter('rest_request_after_callbacks', [__CLASS__, 'stop'], 10);

    return $response;
  }

  /**
   * @param bool   $trigger
   * @param string $function_name
   * @return bool
   */
  public static function skip_notice($trigger, $function_name)
  {
    return $function_name === 'wp_send_json' ? false : $trigger;
  }

  /**
   * Other "called incorrectly" reports still get the REST header
   *
   * @param string $function_name
   * @param string $message
   * @param string $version
   * @return void
   */
  public static function header_unless_send_json($function_name, $message, $version)
  {
    if ($function_name !== 'wp_send_json' && function_exists('rest_handle_doing_it_wrong')) {
      rest_handle_doing_it_wrong($function_name, $message, $version);
    }
  }
}

RestSendJson::init();
