<?php
/**
 * Plugin Name: OTP Login and Registration
 * Description: Login and register users using phone number and OTP verification.
 * Version: 1.0
 * Author: Rakib
 */

if (!defined('ABSPATH')) exit;

function otp_login_scripts() {
    wp_enqueue_script('otp-login-js', plugin_dir_url(__FILE__) . 'otp-login.js', array('jquery'), null, true);
    wp_localize_script('otp-login-js', 'otp_ajax', array('ajax_url' => admin_url('admin-ajax.php')));
}
add_action('wp_enqueue_scripts', 'otp_login_scripts');

// Shortcode
function otp_login_form_shortcode() {

 // Check if the user is logged in
    if (is_user_logged_in()) {
        return ''; // Don't show the form if logged in
    }
    
    ob_start(); ?>
    <div id="otp-login-form">
    
  <!--
   <img src="https://alatafpharma.com/wp-content/uploads/2025/04/Logo-Green-Website-3.png" 
        alt="Alataf Pharma Logo" 
        style="max-width: 200px; height: auto; margin-bottom: 10px;">
-->
           <h4 style="color: #28BC80;">Login with Phone Number</h4>

        <input type="text" id="otp_phone" placeholder="Enter Phone Number" required><br>
        <button type="submit" id="send_otp_btn">Send OTP</button><br><br>
        
        <div id="otp_verification_section" style="display:none;">
            <input type="text" id="otp_input" placeholder="Enter OTP"><br>
            <button type="submit" id="verify_otp_btn">Verify & Login</button>
        </div>
        <p id="otp_response_msg"></p>
        <h4>Or</h4>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('otp_login_form', 'otp_login_form_shortcode');


function otp_send_otp() {
    $phone = sanitize_text_field($_POST['phone']);
    $otp = rand(1000, 9999);
    set_transient('otp_' . $phone, $otp, 3 * MINUTE_IN_SECONDS);

    $msg = "Your Al-Ataf Pharma OTP is: $otp";
    $api_key = 'xxxxxxx';
    $url = "https://website.com/sendsms?sender_id=AL%20ATAF%20PHR&api_key=$api_key&msg=" . urlencode($msg) . "&to=$phone";

    $response = wp_remote_get($url);
    if (!is_wp_error($response)) {
        wp_send_json_success(['message' => 'OTP sent successfully']);
    } else {
        wp_send_json_error(['message' => 'Failed to send OTP']);
    }
}
add_action('wp_ajax_send_otp', 'otp_send_otp');
add_action('wp_ajax_nopriv_send_otp', 'otp_send_otp');


function otp_verify_otp() {
    $phone = sanitize_text_field($_POST['phone']);
    $otp = sanitize_text_field($_POST['otp']);
    $stored_otp = get_transient('otp_' . $phone);

    if ($otp == $stored_otp) {
        delete_transient('otp_' . $phone);
        $user = get_user_by('login', $phone);

        if (!$user) {
            // Register new user
            $user_id = wp_create_user($phone, wp_generate_password(), $phone . '@example.com');
            wp_update_user(['ID' => $user_id, 'display_name' => $phone]);
        } else {
            $user_id = $user->ID;
        }

        wp_set_auth_cookie($user_id);
        wp_send_json_success(['message' => 'OTP verified, you are now logged in.']);
    } else {
        wp_send_json_error(['message' => 'Invalid OTP']);
    }
}
add_action('wp_ajax_verify_otp', 'otp_verify_otp');
add_action('wp_ajax_nopriv_verify_otp', 'otp_verify_otp');