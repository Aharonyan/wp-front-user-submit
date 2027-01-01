<?php

namespace BFE;

// Exit if accessed directly
defined('ABSPATH') || exit;

/**
 * Forms saved by versions up to 5.2.2 lost the backslash before a quote inside option labels
 * of select, radio and checkbox fields (for example 10" screen): their field list is not valid
 * JSON any more, and the form showed the demo fields instead. Repairs such forms once.
 *
 * @package bfee
 */
class FormJsonRepair
{
  const OPTION_NAME = 'fus_form_json_repaired';

  /**
   * The field list as it was before the repair, to undo it by hand
   */
  const BACKUP_META = '_fus_formBuilderData_before_repair';

  public static function init()
  {
    add_action('init', [__CLASS__, 'maybe_repair_all'], 20);
  }

  /**
   * Once per site: repair every form whose field list does not decode
   *
   * @return void
   */
  public static function maybe_repair_all()
  {
    if (get_option(self::OPTION_NAME)) {
      return;
    }
    // autoloaded: read on every page load, so it must come with the other autoloaded options, not by its own query
    update_option(self::OPTION_NAME, 1, true);

    $form_ids = get_posts([
      'post_type'      => 'fe_post_form',
      'post_status'    => 'any',
      'posts_per_page' => -1,
      'fields'         => 'ids',
    ]);
    foreach ($form_ids as $form_id) {
      self::repair_form((int) $form_id);
    }
  }

  /**
   * @param int $form_id
   * @return bool true when the form was repaired
   */
  public static function repair_form($form_id)
  {
    $json = (string) get_post_meta($form_id, 'formBuilderData', true);
    if ($json === '' || json_decode($json, true) !== null) {
      return false;
    }

    $repaired = self::repair_json($json);
    if (!is_array(json_decode($repaired, true))) {
      return false;
    }

    if (!add_post_meta($form_id, self::BACKUP_META, wp_slash($json), true)) {
      return false;
    }
    update_post_meta($form_id, 'formBuilderData', wp_slash($repaired));

    return true;
  }

  /**
   * Escape quotes inside JSON strings: a quote closes a string only when a JSON delimiter
   * (, : ] }) or the end follows it
   *
   * @param string $json
   * @return string
   */
  public static function repair_json($json)
  {
    $out = '';
    $in_string = false;
    $length = strlen($json);

    for ($i = 0; $i < $length; $i++) {
      $char = $json[$i];

      if ($in_string && $char === '\\') {
        $next_char = $json[$i + 1] ?? '';
        if ($next_char !== '' && strpos('"\\/bfnrtu', $next_char) !== false) {
          $out .= $char . $next_char;
          $i++;
        } else {
          // a lone backslash (the old save removed its pair)
          $out .= '\\\\';
        }
        continue;
      }

      if ($char !== '"') {
        $out .= $char;
        continue;
      }

      if (!$in_string) {
        $in_string = true;
        $out .= $char;
        continue;
      }

      $j = $i + 1;
      $j += strspn($json, " \t\r\n", $j);
      if ($j >= $length || strpos(',:]}', $json[$j]) !== false) {
        $in_string = false;
        $out .= $char;
      } else {
        $out .= '\\"';
      }
    }

    return $out;
  }
}

FormJsonRepair::init();
