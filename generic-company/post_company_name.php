<?php

/**
 * Plugin Name: Generic-Company
 * Description: Adds custom product fields with meta box and saves them from REST API (e.g. POS system).
 * Version: 1.1
 * Author: Rakib
 * Text Domain: alatafpharma-product-extra-fields
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Add custom meta box to product edit page
 */
add_action('add_meta_boxes', 'alatafpharma_add_custom_fields_box');
function alatafpharma_add_custom_fields_box()
{
    add_meta_box(
        'alatafpharma_custom_fields',
        __('Extra Product Info', 'alatafpharma-product-extra-fields'),
        'alatafpharma_render_custom_fields_box',
        'product',
        'normal',
        'default'
    );
}

/**
 * Render the meta box fields
 */
function alatafpharma_render_custom_fields_box($post)
{
    // Use nonce for verification
    wp_nonce_field('alatafpharma_save_custom_fields', 'alatafpharma_custom_fields_nonce');

    $fields = [
        'post_generic_name' => __('Generic Name', 'alatafpharma-product-extra-fields'),
        'post_company_name' => __('Company Name', 'alatafpharma-product-extra-fields'),
        'post_doses_form'   => __('Dosage Form', 'alatafpharma-product-extra-fields'),
        'post_strength'     => __('Strength', 'alatafpharma-product-extra-fields'),
        'pack_size'         => __('Pack Size', 'alatafpharma-product-extra-fields'),
    ];

    foreach ($fields as $key => $label) {
        $value = get_post_meta($post->ID, $key, true);
        echo '<p>';
        echo '<label for="' . esc_attr($key) . '"><strong>' . esc_html($label) . ':</strong></label><br>';
        echo '<input type="text" id="' . esc_attr($key) . '" name="' . esc_attr($key) . '" value="' . esc_attr($value) . '" style="width:100%;">';
        echo '</p>';
    }
}

/**
 * Save the meta box fields when product is saved
 */
add_action('save_post_product', 'alatafpharma_save_custom_fields');
function alatafpharma_save_custom_fields($post_id)
{
    // Verify nonce
    if (
        !isset($_POST['alatafpharma_custom_fields_nonce']) ||
        !wp_verify_nonce($_POST['alatafpharma_custom_fields_nonce'], 'alatafpharma_save_custom_fields')
    ) {
        return;
    }

    // Prevent auto save
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    // Check user permissions
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    $fields = [
        'post_generic_name',
        'post_company_name',
        'post_doses_form',
        'post_strength',
        'pack_size',
    ];

    foreach ($fields as $field) {
        if (isset($_POST[$field])) {
            update_post_meta($post_id, $field, sanitize_text_field($_POST[$field]));
        }
    }
}

/**
 * Save custom fields from WooCommerce REST API product insert/update
 *
 * @param WC_Product $product The product object
 * @param WP_REST_Request $request The REST API request
 * @param bool $creating Whether this is a create or update
 */
add_action('woocommerce_rest_insert_product', 'alatafpharma_save_custom_fields_from_api', 10, 3);
function alatafpharma_save_custom_fields_from_api($product, $request, $creating)
{
    $meta_fields = [
        'post_generic_name',
        'post_company_name',
        'post_doses_form',
        'post_strength',
        'pack_size',
    ];

    foreach ($meta_fields as $field) {
        $value = $request->get_param($field);
        if (!is_null($value)) {
            update_post_meta($product->get_id(), $field, sanitize_text_field($value));
        }
    }
}

// Display custom product meta fields on single product pages
add_action('woocommerce_single_product_summary', 'alatafpharma_display_custom_fields', 25);

function alatafpharma_display_custom_fields()
{
    global $product;
    $post_id = $product->get_id();

    // List of custom fields
    $fields = [
        'post_generic_name' => 'Generic Name',
        'post_company_name' => 'Company Name',
        'post_doses_form'   => 'Dosage Form',
        'post_strength'     => 'Strength',
        'pack_size'         => 'Pack Size',
    ];

    echo '<div class="alatafpharma-extra-fields" style="margin-top:10px; padding:5px;">';
    // echo '<h3>Extra Product Information</h3>';
    echo '<ul style="list-style:none; padding-left:0;">';
    foreach ($fields as $key => $label) {
        $value = get_post_meta($post_id, $key, true);
        if (!empty($value)) {
            if ($key === 'post_generic_name' || $key === 'post_company_name') {
                // Link to shop archive filtered by query var
                $url = add_query_arg($key, urlencode($value), get_permalink(wc_get_page_id('shop')));
                echo '<li><strong style="color:#21a06a;">' . esc_html($label) . ':</strong> <a href="' . esc_url($url) . '" 
            style="color:#02b3e3;" 
            onmouseover="this.style.color=\'#007fa3\'"
            onmouseout="this.style.color=\'#02b3e3\'">' . esc_html($value) . '</a></li>';
            } else {
                echo '<li><strong style="color:#21a06a;">' . esc_html($label) . ':</strong> ' . esc_html($value) . '</li>';
            }
        }
    }

    echo '</ul>';
    echo '</div>';
}


add_action('pre_get_posts', 'alatafpharma_filter_products_by_meta');
function alatafpharma_filter_products_by_meta($query)
{
    if (!is_admin() && $query->is_main_query() && is_post_type_archive('product')) {
        $meta_query = [];

        if (!empty($_GET['post_generic_name'])) {
            $meta_query[] = [
                'key'     => 'post_generic_name',
                'value'   => sanitize_text_field($_GET['post_generic_name']),
                'compare' => '='
            ];
        }

        if (!empty($_GET['post_company_name'])) {
            $meta_query[] = [
                'key'     => 'post_company_name',
                'value'   => sanitize_text_field($_GET['post_company_name']),
                'compare' => '='
            ];
        }

        if (!empty($meta_query)) {
            $query->set('meta_query', $meta_query);
        }
    }
}

add_action('woocommerce_before_shop_loop', function () {
    if (!empty($_GET['post_generic_name'])) {
        echo '<p><strong>Generic Name:</strong> ' . esc_html($_GET['post_generic_name']) . '</p>';
    }
    if (!empty($_GET['post_company_name'])) {
        echo '<p><strong>Company Name:</strong> ' . esc_html($_GET['post_company_name']) . '</p>';
    }
}, 5);
