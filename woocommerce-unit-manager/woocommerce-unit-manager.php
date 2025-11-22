<?php
/*
Plugin Name: WooCommerce Unit Manager (Box/Strip/Pcs)
Description: Manage stock based on unit type and quantity per unit (e.g., Box=100 pcs). Keeps price same, but deducts correct stock and shows total pcs in orders.
Version: 1.9
Author: Rakib Plugins
*/

defined('ABSPATH') || exit;

// ============================
// Admin: Variation Fields (Unit Type & Quantity Per Unit)
// ============================
add_action('woocommerce_product_after_variable_attributes', 'wcu_add_variation_fields', 10, 3);
add_action('woocommerce_save_product_variation', 'wcu_save_variation_fields', 10, 2);

function wcu_add_variation_fields($loop, $variation_data, $variation) {
    $unit_type = get_post_meta($variation->ID, 'unit_type', true);
    $unit_qty  = get_post_meta($variation->ID, 'unit_qty', true);
    ?>
    <p class="form-row form-row-first">
        <label for="unit_type_<?php echo esc_attr($loop); ?>">Unit Type</label>
        <input type="text" name="unit_type[<?php echo esc_attr($loop); ?>]" id="unit_type_<?php echo esc_attr($loop); ?>" value="<?php echo esc_attr($unit_type); ?>" placeholder="e.g. box, strip, pcs" />
    </p>
    <p class="form-row form-row-last">
        <label for="unit_qty_<?php echo esc_attr($loop); ?>">Quantity per Unit</label>
        <input type="number" min="1" name="unit_qty[<?php echo esc_attr($loop); ?>]" id="unit_qty_<?php echo esc_attr($loop); ?>" value="<?php echo esc_attr($unit_qty); ?>" />
    </p>
    <?php
}

function wcu_save_variation_fields($variation_id, $i) {
    $unit_type = isset($_POST['unit_type'][$i]) ? sanitize_text_field($_POST['unit_type'][$i]) : '';
    $unit_qty  = isset($_POST['unit_qty'][$i]) ? intval($_POST['unit_qty'][$i]) : 0;

    if (empty($unit_qty) || $unit_qty < 1) {
        $variation = new WC_Product_Variation($variation_id);
        $attributes = $variation->get_attributes();
        foreach ($attributes as $attr_value) {
            if (preg_match('/(\d+)/', $attr_value, $match)) {
                $unit_qty = intval($match[1]);
                break;
            }
        }
    }

    if (empty($unit_type)) {
        $variation = new WC_Product_Variation($variation_id);
        $attributes = $variation->get_attributes();
        foreach ($attributes as $attr_value) {
            $unit_type_candidate = preg_replace('/[\d\s\-]+/', '', $attr_value);
            $unit_type_candidate = sanitize_title($unit_type_candidate);
            if (!empty($unit_type_candidate)) {
                $unit_type = $unit_type_candidate;
                break;
            }
        }
    }

    update_post_meta($variation_id, 'unit_type', $unit_type);
    update_post_meta($variation_id, 'unit_qty', $unit_qty > 0 ? $unit_qty : 1);
}

// ============================
// Auto-fill from POS Name (e.g. "Strip - 10 Pcs")
// ============================
add_action('woocommerce_rest_insert_product_variation', 'wcu_auto_fill_unit_fields_from_name', 10, 3);
function wcu_auto_fill_unit_fields_from_name($variation, $request, $creating) {
    $variation_id = $variation->get_id();
    $params = $request->get_params();

    if (!empty($params['name'])) {
        $name = $params['name']; // e.g., "Strip - 10 Pcs"

        if (preg_match('/(\d+)\s*Pcs/i', $name, $match)) {
            update_post_meta($variation_id, 'unit_qty', intval($match[1]));
        }

        if (preg_match('/^(.*?)\s*[-–]/', $name, $match)) {
            update_post_meta($variation_id, 'unit_type', sanitize_title($match[1]));
        }
    }
}

// ============================
// Cart: Store unit_qty in cart
// ============================
add_filter('woocommerce_add_cart_item_data', 'wcu_store_unit_qty_in_cart', 20, 3);
function wcu_store_unit_qty_in_cart($cart_item_data, $product_id, $variation_id) {
    if ($variation_id) {
        $unit_qty = get_post_meta($variation_id, 'unit_qty', true);
        if (is_numeric($unit_qty) && $unit_qty > 1) {
            $cart_item_data['custom_unit_qty'] = (int)$unit_qty;
        }
    }
    return $cart_item_data;
}

// ============================
// Checkout: Convert qty to total pcs and adjust price
// ============================
add_action('woocommerce_checkout_create_order_line_item', 'wcu_change_qty_to_total_pcs', 20, 4);
function wcu_change_qty_to_total_pcs($item, $cart_item_key, $values, $order) {
    if (isset($values['custom_unit_qty'])) {
        $unit_qty = intval($values['custom_unit_qty']);
        if ($unit_qty > 1) {
            $original_qty = $values['quantity'];
            $total_pcs = $unit_qty * $original_qty;

            // Save meta
            $item->update_meta_data('_total_pcs', $total_pcs);
            $item->update_meta_data('_original_qty', $original_qty);
            $item->update_meta_data('Quantity (Total Pcs)', $total_pcs);
            $item->add_meta_data('custom_unit_qty', $unit_qty);
            $item->add_meta_data('unit_type', get_post_meta($values['variation_id'], 'unit_type', true));

            // Set quantity as total pcs
            $item->set_quantity($total_pcs);

            // Use already-calculated cart price to keep coupon effects
            $line_subtotal = $values['line_subtotal'];
            $line_total    = $values['line_total'];

            $item->set_subtotal($line_subtotal);
            $item->set_total($line_total);
        }
    }
}

// ============================
// Order View: Show original qty and total pcs
// ============================
add_filter('woocommerce_order_item_quantity_html', 'wcu_show_total_pcs_with_qty', 10, 2);
function wcu_show_total_pcs_with_qty($qty_html, $item) {
    $total_pcs = wc_get_order_item_meta($item->get_id(), '_total_pcs', true);
    
    $original_qty = wc_get_order_item_meta($item->get_id(), '_original_qty', true);

    if ($total_pcs && $original_qty) {
        $qty_html =  ' &times; ' . esc_html($original_qty) . ' <small>(' . esc_html($total_pcs) . ' pcs)</small>';
    } elseif ($total_pcs && $total_pcs != $item->get_quantity()) {
        $qty_html .= ' <small>(' . esc_html($total_pcs) . ' pcs)</small>';
    }

    return $qty_html;
}