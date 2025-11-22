<?php
/**
 * Plugin Name: Prescription Upload Form
 * Description: A simple plugin to upload prescriptions with name and phone number via a shortcode. Submissions are saved and viewable in the dashboard.
 * Version: 1.1
 * Author: Rakib
 */

if (!defined('ABSPATH')) exit; // Exit if accessed directly

// 1. Register Custom Post Type
function register_prescription_post_type() {
    register_post_type('prescription', array(
        'labels' => array(
            'name' => 'Prescriptions',
            'singular_name' => 'Prescription'
        ),
        'public' => false,
        'show_ui' => true,
        'show_in_rest' => true, // Enable REST API
        'publicly_queryable' => false, // Prevent front-end access
        'menu_icon' => 'dashicons-media-document',
        'supports' => array('title')
    ));
}
add_action('init', 'register_prescription_post_type');

// 2. Shortcode for Upload Form
function prescription_upload_shortcode() {
    ob_start(); ?>

    <form id="prescription-upload-form" method="post" enctype="multipart/form-data">
        <?php wp_nonce_field('upload_prescription_action', 'upload_prescription_nonce'); ?>

        <label for="full_name">Name:</label><br>
        <input type="text" name="full_name" required><br><br>

        <label for="phone_number">Phone Number:</label><br>
        <input type="tel" name="phone_number" pattern="01[3-9][0-9]{8}" placeholder="01XXXXXXXXX" required><br><br>

        <label for="prescription">Upload Prescription:</label><br>
        <input type="file" name="prescription_image" accept="image/*,application/pdf" capture="environment" required><br><br>

        <input type="submit" name="submit_prescription" value="Upload Prescription">
    </form>

    <?php
    if (
        isset($_POST['submit_prescription']) &&
        !empty($_FILES['prescription_image']['name']) &&
        isset($_POST['upload_prescription_nonce']) &&
        wp_verify_nonce($_POST['upload_prescription_nonce'], 'upload_prescription_action')
    ) {
        $full_name = sanitize_text_field($_POST['full_name']);
        $phone_number = sanitize_text_field($_POST['phone_number']);
        $uploadedfile = $_FILES['prescription_image'];

        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');

        $upload_overrides = array('test_form' => false);
        $movefile = wp_handle_upload($uploadedfile, $upload_overrides);

        if ($movefile && !isset($movefile['error'])) {
            echo "<p style='color: green;'>Prescription uploaded successfully.</p>";

            $post_id = wp_insert_post(array(
                'post_title' => $full_name . ' - ' . $phone_number,
                'post_type' => 'prescription',
                'post_status' => 'publish',
            ));

            if ($post_id) {
                $file_url = esc_url($movefile['url']);

                update_post_meta($post_id, 'full_name', $full_name);
                update_post_meta($post_id, 'phone_number', $phone_number);
                update_post_meta($post_id, 'file_url', $file_url);

                // Send Email Notification to Admin
                $admin_email = get_option('admin_email');
                $subject = 'New Prescription Uploaded';
                $message = "Name: $full_name\nPhone: $phone_number\nPrescription URL: $file_url";
                wp_mail($admin_email, $subject, $message);

                // Push to POS software
                $response = wp_remote_post('api_url', array(
                    'method' => 'POST',
                    'headers' => array(
                        'Content-Type' => 'application/json',
                        // 'Authorization' => 'Bearer YOUR_TOKEN', // If required
                    ),
                    'body' => json_encode(array(
                        'id'    => (string) $post_id,
                        'full_name' => $full_name,
                        'phone_number' => $phone_number,
                        'file_url' => $file_url,
                    )),
                ));

                if (is_wp_error($response)) {
                    error_log('POS API Error: ' . $response->get_error_message());
                } else {
                    $body = wp_remote_retrieve_body($response);
                    error_log('POS API Success: ' . $body);
                }
            }

        } else {
            echo "<p style='color: red;'>Error uploading prescription: " . esc_html($movefile['error']) . "</p>";
        }
    }

    return ob_get_clean();
}
add_shortcode('prescription_upload', 'prescription_upload_shortcode');

// 3. Show Custom Fields in Admin Table
function add_prescription_columns($columns) {
    $columns['phone_number'] = 'Phone Number';
    $columns['file_url'] = 'Prescription';
    return $columns;
}
add_filter('manage_prescription_posts_columns', 'add_prescription_columns');

function show_prescription_columns($column, $post_id) {
    if ($column == 'phone_number') {
        echo esc_html(get_post_meta($post_id, 'phone_number', true));
    } elseif ($column == 'file_url') {
        $url = esc_url(get_post_meta($post_id, 'file_url', true));
        echo $url ? "<a href='$url' target='_blank'>View File</a>" : 'No file';
    }
}
add_action('manage_prescription_posts_custom_column', 'show_prescription_columns', 10, 2);

// 4. Expose Custom Meta Fields in REST API
function expose_prescription_meta_to_rest() {
    register_rest_field('prescription', 'full_name', array(
        'get_callback' => function($post_arr) {
            return get_post_meta($post_arr['id'], 'full_name', true);
        },
        'schema' => null,
    ));

    register_rest_field('prescription', 'phone_number', array(
        'get_callback' => function($post_arr) {
            return get_post_meta($post_arr['id'], 'phone_number', true);
        },
        'schema' => null,
    ));

    register_rest_field('prescription', 'file_url', array(
        'get_callback' => function($post_arr) {
            return get_post_meta($post_arr['id'], 'file_url', true);
        },
        'schema' => null,
    ));
}

add_action('rest_api_init', 'expose_prescription_meta_to_rest');
