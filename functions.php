/**
 * Block Breaze webhook from overriding manual admin status changes
 */

// 1. Mark order when admin manually changes FROM a Breaze status
add_action('woocommerce_order_status_changed', 'breaze_mark_manual_status_change', 5, 4);
function breaze_mark_manual_status_change($order_id, $old_status, $new_status, $order) {
    // Only run in admin area
    if (!is_admin()) {
        return;
    }
    
    // Skip if this is from REST API/webhook
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return;
    }
    
    // List of Breaze statuses (without "wc-" prefix)
    $breaze_statuses = array('br-eligible', 'br-out-delivery', 'br-collected', 'br-transit', 'br-ineligible', 'br-success', 'br-booked');
    
    // Only set flag if changing FROM a Breaze status
    if (in_array($old_status, $breaze_statuses)) {
        update_post_meta($order_id, '_breaze_manual_override', 'yes');
    }
}

// 2. Block Breaze webhook from updating manually-changed orders
add_filter('rest_pre_dispatch', 'breaze_block_webhook_override', 10, 3);
function breaze_block_webhook_override($result, $server, $request) {
    // Only intercept Breaze status update endpoint
    if ($request->get_route() !== '/breaze/v1/update-order-status/') {
        return $result;
    }
    
    // Get order
    $order_identifier = $request->get_param('order_id');
    if (empty($order_identifier)) {
        return $result;
    }
    
    // Check if it's an ID or need to lookup by order number
    if (is_numeric($order_identifier)) {
        $order = wc_get_order($order_identifier);
    } else {
        // Try to find by order number
        $order = breaze_get_order_by_id_or_number($order_identifier);
    }
    
    if (!$order) {
        return $result;
    }
    
    // Check if admin manually changed this order
    $manual_override = get_post_meta($order->get_id(), '_breaze_manual_override', true);
    if ($manual_override === 'yes') {
        // Block the webhook - return success so Breaze doesn't retry
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Order status manually managed by admin - webhook skipped.',
            'order_id' => $order->get_id(),
            'order_number' => $order->get_order_number(),
            'current_status' => $order->get_status()
        ), 200);
    }
    
    return $result; // Allow normal webhook processing
}


