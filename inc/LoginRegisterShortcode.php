<?php

namespace BFE;

defined('ABSPATH') || exit;

/**
 * Enhanced LoginRegisterShortcodes with AJAX support
 */
class LoginRegisterShortcodes
{
    public static function init()
    {
        // Existing shortcodes
        add_shortcode('fus_form_login', [__CLASS__, 'fus_form_login_shortcode']);
        add_shortcode('fus_form_register', [__CLASS__, 'fus_form_register_shortcode']);

        // Existing form handler (for fallback)
        add_action('init', [__CLASS__, 'fus_handle']);

        // NEW: AJAX handlers
        add_action('wp_ajax_fus_login', [__CLASS__, 'ajax_login_handler']);
        add_action('wp_ajax_nopriv_fus_login', [__CLASS__, 'ajax_login_handler']);

        add_action('wp_ajax_fus_register', [__CLASS__, 'ajax_register_handler']);
        add_action('wp_ajax_nopriv_fus_register', [__CLASS__, 'ajax_register_handler']);

        // Enqueue scripts
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_ajax_scripts']);
    }

    /**
     * Enqueue AJAX scripts (CORRECTED VERSION)
     */
    public static function enqueue_ajax_scripts()
    {
        // Don't enqueue in admin
        if (is_admin()) {
            return;
        }

        // Get asset file (with error handling)
        $asset_file = FE_PLUGIN_DIR_PATH . 'build/loginRegister.asset.php';
        $asset = file_exists($asset_file) ? require $asset_file : ['version' => '1.0.0', 'dependencies' => []];

        // Register and enqueue JavaScript
        wp_register_script(
            'fus-login-register',
            plugins_url('build/loginRegister.js', dirname(__FILE__)), // Fixed path to build folder
            $asset['dependencies'], // Use dependencies from asset file
            $asset['version'],
            true
        );

        // Register and enqueue CSS
        wp_register_style(
            'fus-login-register-style',
            plugins_url('build/loginRegisterStyle.css', dirname(__FILE__)),
            [],
            $asset['version']
        );

        // Localize script (fixed handle name to match registered script)
        wp_localize_script('fus-login-register', 'fusAjaxConfig', [ // Changed from 'fus-ajax' to 'fus-login-register'
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('fus_ajax_nonce'),
            'pageTime' => time(),
            'nonceLife' => (int) apply_filters('nonce_life', DAY_IN_SECONDS, 'fus_ajax_nonce'),
            'freshNoncesUrl' => get_rest_url(null, 'bfe/v1/fresh_nonces'),
            'messages' => [
                'processing' => __('Processing...', 'front-editor'),
                'error' => __('An error occurred. Please try again.', 'front-editor'),
                'networkError' => __('Network error. Please check your connection.', 'front-editor'),
                'success' => __('Success!', 'front-editor')
            ]
        ]);

        // IMPORTANT: Actually enqueue both script AND style
        wp_enqueue_script('fus-login-register');
        wp_enqueue_style('fus-login-register-style'); // ← YOU WERE MISSING THIS!
    }

    // Existing shortcode methods (unchanged)
    public static function fus_form_login_shortcode($atts, $content = false)
    {
        $atts = shortcode_atts(array(
            'redirect' => false,
            'ajax' => true // NEW: Default to AJAX
        ), $atts);
        return self::get_fus_form_login($atts['redirect'], $atts['ajax']);
    }

    public static function fus_form_register_shortcode($atts, $content = false)
    {
        $atts = shortcode_atts(array(
            'redirect' => false,
            'ajax' => true // NEW: Default to AJAX
        ), $atts);
        return self::get_fus_form_register($atts['redirect'], $atts['ajax']);
    }

    /**
     * Enhanced login form with AJAX support
     */
    public static function get_fus_form_login($redirect = false, $ajax = true)
    {
        global $fus_form_count;
        ++$fus_form_count;

        if (!is_user_logged_in()) {
            ob_start();

            // Pass AJAX flag to template
            $fus_ajax_enabled = $ajax;
            $fus_form_id = $fus_form_count;
            if (!empty($redirect)) {
                $fus_redirect = $redirect;
            } else {
                $options = get_option('bfe_general_settings_login_register_group_options', []);
                $fus_redirect = !empty($options['login_redirect']['link']) ? $options['login_redirect']['link'] : false;
            }

            require fe_template_path('login-form.php');
            return ob_get_clean();
        }
    }

    /**
     * Enhanced register form with AJAX support
     */
    public static function get_fus_form_register($redirect = false, $ajax = true)
    {
        global $fus_form_count;
        ++$fus_form_count;

        // the form needs Settings -> General -> Anyone can register: say so before anybody fills it in
        if (!get_option('users_can_register')) {
            if (current_user_can('manage_options')) {
                return sprintf(
                    '<div class="fus-info">%s <a href="%s">%s</a></div>',
                    esc_html__('The registration form is hidden because registration is switched off.', 'front-editor'),
                    esc_url(admin_url('options-general.php')),
                    esc_html__('Turn on "Anyone can register"', 'front-editor')
                );
            }
            if (!is_user_logged_in()) {
                return sprintf('<div class="fus-info">%s</div>', esc_html__('User registration is currently not allowed.', 'front-editor'));
            }
        }

        if (!is_user_logged_in()) {
            ob_start();

            // Pass AJAX flag to template
            $fus_ajax_enabled = $ajax;
            $fus_form_id = $fus_form_count;
            if (!empty($redirect)) {
                $fus_redirect = $redirect;
            } else {
                $options = get_option('bfe_general_settings_login_register_group_options', []);
                $fus_redirect = !empty($options['registration_redirect']['link']) ? $options['registration_redirect']['link'] : false;
            }

            require fe_template_path('register-form.php');
            return ob_get_clean();
        }

        return __('User is logged in.', 'front-editor');
    }

    /**
     * NEW: AJAX Login Handler
     */
    public static function ajax_login_handler()
    {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'fus_ajax_nonce')) {
            wp_send_json_error([
                'message' => __('Security error, please refresh page', 'front-editor')
            ]);
        }

        $response = self::process_login($_POST);

        if ($response['success']) {
            wp_send_json_success($response);
        } else {
            wp_send_json_error($response);
        }
    }

    /**
     * NEW: AJAX Register Handler
     */
    public static function ajax_register_handler()
    {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'fus_ajax_nonce')) {
            wp_send_json_error([
                'message' => __('Security error, please refresh page', 'front-editor')
            ]);
        }

        $response = self::process_register($_POST);

        if ($response['success']) {
            wp_send_json_success($response);
        } else {
            wp_send_json_error($response);
        }
    }

    /**
     * Extracted login processing logic
     */
    private static function process_login($data)
    {
        if (empty($data['fus_username'])) {
            return [
                'success' => false,
                'message' => __('<strong>ERROR</strong>: Empty username', 'front-editor')
            ];
        }

        if (empty($data['fus_password'])) {
            return [
                'success' => false,
                'message' => __('<strong>ERROR</strong>: Empty password', 'front-editor')
            ];
        }

        $creds = array();
        $creds['user_login'] = $data['fus_username'];
        $creds['user_password'] = $data['fus_password'];

        if (isset($data['rememberme'])) {
            $creds['remember'] = true;
        }

        $user = wp_signon($creds);

        if (is_wp_error($user)) {
            return [
                'success' => false,
                'message' => $user->get_error_message()
            ];
        }

        return [
            'success' => true,
            'message' => __('Login successful', 'front-editor'),
            'redirect' => !empty($data['redirect']) ? wp_validate_redirect(esc_url_raw(wp_unslash($data['redirect'])), home_url()) : home_url()
        ];
    }

     /**
     * NEW: Get current form design from settings
     */
    public static function get_current_form_design()
    {
        $options = get_option('bfe_general_settings_login_register_group_options', []);
        $selected_design = $options['form_design'] ?? 'modern-minimal';
        
        // Check if user has pro version for premium designs
        $has_pro = function_exists('fe_fs') && fe_fs()->can_use_premium_code__premium_only();
        
        // Pro designs list
        $pro_designs = [
            'card-panel', 'split-screen', 'gradient-bg', 'glassmorphism', 
            'borderless-flat', 'corporate', 'playful-colorful'
        ];
        
        // If selected design is pro but user doesn't have pro, fallback to default
        if (in_array($selected_design, $pro_designs) && !$has_pro) {
            return 'modern-minimal';
        }
        
        return $selected_design;
    }

    /**
     * NEW: Get design CSS class name
     */
    public static function get_design_css_class($design = null)
    {
        if (!$design) {
            $design = self::get_current_form_design();
        }
        
        // Convert design key to CSS class
        return 'fus-design-' . $design;
    }

    const OPTION_NAME = 'bfe_general_settings_login_register_group_options';
    const WP_CHECKS_KEY = 'registration_wp_checks';

    /**
     * Run the WordPress registration checks (captcha and anti-spam plugins) on our form?
     * Stored '1' / '0'; switched on for new installs (GettingStarted::remember_new_install),
     * missing on sites that updated from older versions: off.
     *
     * @return bool
     */
    public static function wp_registration_checks_enabled()
    {
        $options = get_option(self::OPTION_NAME, []);

        return is_array($options) && ($options[self::WP_CHECKS_KEY] ?? '0') === '1';
    }

    /**
     * The same username and email checks as register_new_user() in wp-login.php
     *
     * @param string $user_login
     * @param string $user_email
     * @return string error message or '' when both are fine
     */
    private static function username_email_error($user_login, $user_email)
    {
        $sanitized_login = sanitize_user($user_login);
        if ($sanitized_login === '' || !validate_username($user_login)) {
            return __('<strong>Error:</strong> This username is invalid because it uses illegal characters. Please enter a valid username.', 'front-editor');
        }
        if (username_exists($sanitized_login)) {
            return __('<strong>Error:</strong> This username is already registered. Please choose another one.', 'front-editor');
        }
        if (email_exists($user_email)) {
            return __('<strong>Error:</strong> This email address is already registered.', 'front-editor');
        }

        return '';
    }

    /**
     * NEW: Extracted register processing logic
     */
    private static function process_register($data)
    {
        // same switch as wp-login.php: Settings -> General -> Anyone can register
        if (!get_option('users_can_register')) {
            return [
                'success' => false,
                'message' => __('User registration is currently not allowed.', 'front-editor')
            ];
        }

        if (empty($data['fus_username'])) {
            return [
                'success' => false,
                'message' => __('<strong>ERROR</strong>: Empty username', 'front-editor')
            ];
        }

        if (empty($data['fus_email'])) {
            return [
                'success' => false,
                'message' => __('<strong>ERROR</strong>: Empty email', 'front-editor')
            ];
        }

        $creds = [];
        $creds['user_login'] = sanitize_text_field($data['fus_username']);
        $creds['user_email'] = sanitize_email($data['fus_email']);

        if (!is_email($creds['user_email'])) {
            return [
                'success' => false,
                'message' => __('<strong>ERROR</strong>: Please enter a valid email address.', 'front-editor')
            ];
        }

        // left empty by people, filled in by bots (the field is hidden)
        if (!empty($data['fus_confirm_url'])) {
            return [
                'success' => false,
                'message' => __('Registration failed, please try again.', 'front-editor')
            ];
        }

        // the visitor's own mistakes first, before captcha and anti-spam plugins are asked
        $own_error = self::username_email_error($creds['user_login'], $creds['user_email']);
        if ($own_error) {
            return [
                'success' => false,
                'message' => $own_error
            ];
        }

        // the checks of wp-login.php registration, so plugins that guard it (captcha, anti-spam) guard this form too.
        // A setting: on for new installs, off for sites that updated (their registration must keep working).
        if (apply_filters('bfe_register_form_wp_registration_checks', self::wp_registration_checks_enabled())) {
            $errors = new \WP_Error();
            do_action('register_post', sanitize_user($creds['user_login']), $creds['user_email'], $errors);
            $errors = apply_filters('registration_errors', $errors, sanitize_user($creds['user_login']), $creds['user_email']);
            if (is_wp_error($errors) && $errors->has_errors()) {
                return [
                    'success' => false,
                    'message' => implode('<br>', $errors->get_error_messages())
                ];
            }
        }
        $creds['username'] = $creds['user_login'];
        $creds['user_password'] = wp_generate_password();
        $creds['user_pass'] = $creds['user_password'];
        $creds['role'] = get_option('default_role');

        if (isset($data['first_name'])) {
            $creds['first_name'] = sanitize_text_field($data['first_name']);
        }
        if (isset($data['last_name'])) {
            $creds['last_name'] = sanitize_text_field($data['last_name']);
        }
        if (isset($data['website'])) {
            $creds['user_url'] = sanitize_url($data['website']);
        }

        $user = wp_insert_user($creds);

        if (is_wp_error($user)) {
            return [
                'success' => false,
                'message' => $user->get_error_message()
            ];
        }

        // Same emails as wp-login.php registration: a set-password link to the user, a notice to the admin
        wp_new_user_notification($user, null, 'both');

        return [
            'success' => true,
            'message' => __('Registration successful. Check your email for a link to set your password.', 'front-editor'),
            'redirect' => !empty($data['redirect']) ? wp_validate_redirect(esc_url_raw(wp_unslash($data['redirect'])), home_url()) : home_url()
        ];
    }

    // Keep existing methods for backward compatibility
    public static function fus_handle()
    {
        if (!isset($_POST['fus_register_nonce']) || !wp_verify_nonce($_POST['fus_register_nonce'], 'fus_register_nonce')) {
            self::set_fus_error(__('Security error, please update page', 'front-editor'));
            return;
        }

        $success = false;
        if (isset($_REQUEST['fus_action'])) {
            switch ($_REQUEST['fus_action']) {
                case 'login':
                    $result = self::process_login($_POST);
                    if ($result['success']) {
                        self::set_fus_success($result['message'], $_REQUEST['fus_form']);
                        $success = true;
                    } else {
                        self::set_fus_error($result['message'], $_REQUEST['fus_form']);
                    }
                    break;

                case 'register':
                    $result = self::process_register($_POST);
                    if ($result['success']) {
                        self::set_fus_success($result['message'], $_REQUEST['fus_form']);
                        $success = true;
                    } else {
                        self::set_fus_error($result['message'], $_REQUEST['fus_form']);
                    }
                    break;
            }
        }

        // Handle redirects (existing logic)
        if ($success && !empty($_REQUEST['redirect'])) {
            wp_safe_redirect($_REQUEST['redirect']);
            exit;
        }
    }

    // Keep existing error/success methods unchanged
    public static function set_fus_error($error, $id = 0)
    {
        $_SESSION['fus_error_' . $id] = $error;
    }

    public static function the_fus_error($id = 0)
    {
        echo self::get_fus_error($id);
    }

    public static function get_fus_error($id = 0)
    {
        if (isset($_SESSION['fus_error_' . $id])) {
            if ($_SESSION['fus_error_' . $id]) {
                $return = $_SESSION['fus_error_' . $id];
                unset($_SESSION['fus_error_' . $id]);
                return $return;
            }
        }
        return false;
    }

    public static function set_fus_success($error, $id = 0)
    {
        $_SESSION['fus_success_' . $id] = $error;
    }

    public static function the_fus_success($id = 0)
    {
        echo self::get_fus_success($id);
    }

    public static function get_fus_success($id = 0)
    {
        if (isset($_SESSION['fus_success_' . $id])) {
            if ($_SESSION['fus_success_' . $id]) {
                $return = $_SESSION['fus_success_' . $id];
                unset($_SESSION['fus_success_' . $id]);
                return $return;
            }
        }
        return false;
    }
}

LoginRegisterShortcodes::init();
