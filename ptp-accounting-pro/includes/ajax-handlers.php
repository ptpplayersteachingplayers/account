<?php
/**
 * AJAX Handlers for PTP Accounting Pro
 */
defined('ABSPATH') || exit;

// =============================================================================
// STRIPE CONNECT HANDLERS
// =============================================================================

// Generate Stripe onboarding link
add_action('wp_ajax_ptpap_stripe_onboard', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    $coach_id = intval($_POST['coach_id'] ?? 0);
    if (!$coach_id) wp_send_json_error('Invalid coach ID');
    
    $result = ptpap_stripe_get_onboarding_link($coach_id);
    
    if (!empty($result['url'])) {
        wp_send_json_success(['url' => $result['url']]);
    } else {
        wp_send_json_error($result['error']['message'] ?? 'Could not create onboarding link');
    }
});

// Get Stripe login link for coach
add_action('wp_ajax_ptpap_stripe_login', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    $coach_id = intval($_POST['coach_id'] ?? 0);
    if (!$coach_id) wp_send_json_error('Invalid coach ID');
    
    $result = ptpap_stripe_get_login_link($coach_id);
    
    if (!empty($result['url'])) {
        wp_send_json_success(['url' => $result['url']]);
    } else {
        wp_send_json_error($result['error']['message'] ?? 'Could not get login link');
    }
});

// Sync Stripe account status
add_action('wp_ajax_ptpap_stripe_sync_account', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    $coach_id = intval($_POST['coach_id'] ?? 0);
    if (!$coach_id) wp_send_json_error('Invalid coach ID');
    
    $result = ptpap_stripe_sync_account($coach_id);
    
    if ($result) {
        wp_send_json_success($result);
    } else {
        wp_send_json_error('Could not sync account status');
    }
});

// =============================================================================
// PAYMENT HANDLERS
// =============================================================================

// Process payment for a coach
add_action('wp_ajax_ptpap_process_payment', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');

    $coach_id = intval($_POST['coach_id'] ?? 0);
    if (!$coach_id) wp_send_json_error('Invalid coach ID');

    $assignment_ids = isset($_POST['assignment_ids']) ? array_map('intval', (array)$_POST['assignment_ids']) : [];
    $method = sanitize_text_field($_POST['method'] ?? 'stripe');

    // Manual payment details
    $manual_details = [];
    if ($method === 'manual') {
        $manual_details = [
            'check_number' => sanitize_text_field($_POST['check_number'] ?? ''),
            'notes' => sanitize_textarea_field($_POST['manual_notes'] ?? '')
        ];
    }

    $result = ptpap_process_payment($coach_id, $assignment_ids, $method, $manual_details);

    if (!empty($result['success'])) {
        wp_send_json_success($result);
    } else {
        wp_send_json_error($result['error'] ?? 'Payment failed');
    }
});

// Mark assignment as approved
add_action('wp_ajax_ptpap_approve_assignment', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    global $wpdb;
    $id = intval($_POST['assignment_id'] ?? 0);
    if (!$id) wp_send_json_error('Invalid assignment ID');
    
    $wpdb->update($wpdb->prefix . 'ptpap_assignments', [
        'status' => 'approved',
        'approved_at' => current_time('mysql'),
        'approved_by' => get_current_user_id()
    ], ['id' => $id]);
    
    wp_send_json_success();
});

// =============================================================================
// WOOCOMMERCE SYNC HANDLERS
// =============================================================================

// Sync all orders
add_action('wp_ajax_ptpap_sync_all', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    if (!ptpap_woo()) wp_send_json_error('WooCommerce not active');
    
    global $wpdb;
    $offset = intval($_POST['offset'] ?? 0);
    $force = !empty($_POST['force']);
    $batch = 25;
    
    $orders = wc_get_orders([
        'status' => ['completed', 'processing'],
        'limit' => $batch,
        'offset' => $offset,
        'return' => 'ids',
        'orderby' => 'date',
        'order' => 'DESC'
    ]);
    
    $synced = 0;
    foreach ($orders as $order_id) {
        if ($force) {
            $wpdb->delete("{$wpdb->prefix}ptpap_revenue", ['order_id' => intval($order_id)]);
        }
        $synced += ptpap_sync_order(intval($order_id), $force);
    }
    
    $total = count(wc_get_orders(['status' => ['completed', 'processing'], 'limit' => -1, 'return' => 'ids']));
    
    wp_send_json_success([
        'synced' => $synced,
        'processed' => $offset + count($orders),
        'total' => $total,
        'has_more' => count($orders) >= $batch,
        'next_offset' => $offset + $batch
    ]);
});

// Recalculate new customer flags
add_action('wp_ajax_ptpap_recalc_new_customers', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    global $wpdb;
    $table = $wpdb->prefix . 'ptpap_revenue';
    
    // Reset all to 0
    $wpdb->query("UPDATE {$table} SET is_new_customer = 0");
    
    // Get all unique customer emails with their first order
    $first_orders = $wpdb->get_results("
        SELECT customer_email, MIN(order_id) as first_order_id
        FROM {$table}
        WHERE customer_email != '' AND customer_email IS NOT NULL
        GROUP BY customer_email
    ");
    
    $updated = 0;
    foreach ($first_orders as $row) {
        $first_record = $wpdb->get_var($wpdb->prepare(
            "SELECT MIN(id) FROM {$table} WHERE order_id = %d AND customer_email = %s",
            $row->first_order_id,
            $row->customer_email
        ));
        
        if ($first_record) {
            $wpdb->update($table, ['is_new_customer' => 1], ['id' => $first_record]);
            $updated++;
        }
    }
    
    wp_send_json_success([
        'message' => "Found {$updated} new customers out of " . count($first_orders) . " unique emails",
        'new_customers' => $updated
    ]);
});

// =============================================================================
// TAX REPORTING HANDLERS
// =============================================================================

// Preview 1099 data
add_action('wp_ajax_ptpap_preview_1099', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    $coach_id = intval($_POST['coach_id'] ?? 0);
    $year = intval($_POST['year'] ?? date('Y'));
    
    if (!$coach_id) wp_send_json_error('Invalid coach ID');
    
    $summary = ptpap_get_coach_tax_summary($coach_id, $year);
    if (!$summary) wp_send_json_error('Coach not found');
    
    $coach = $summary['coach'];
    $missing = [];
    
    if (!$coach->first_name || !$coach->last_name) $missing[] = 'Legal name';
    if (!$coach->address_line1) $missing[] = 'Street address';
    if (!$coach->city) $missing[] = 'City';
    if (!$coach->state) $missing[] = 'State';
    if (!$coach->zip) $missing[] = 'ZIP code';
    if (!$coach->w9_collected) $missing[] = 'W-9 form';
    
    ob_start();
    ?>
    <div style="background: #f9fafb; padding: 20px; border-radius: 8px; margin-bottom: 20px;">
        <h3 style="margin: 0 0 16px; font-size: 18px;">📄 1099-NEC for <?php echo $year; ?></h3>
        
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
            <div>
                <h4 style="margin: 0 0 8px; font-size: 12px; text-transform: uppercase; color: #6b7280;">Recipient</h4>
                <div style="font-size: 14px;">
                    <strong><?php echo esc_html(ptpap_get_coach_full_name($coach)); ?></strong><br>
                    <?php if ($coach->address_line1): ?>
                        <?php echo esc_html($coach->address_line1); ?><br>
                        <?php if ($coach->address_line2) echo esc_html($coach->address_line2) . '<br>'; ?>
                        <?php echo esc_html($coach->city . ', ' . $coach->state . ' ' . $coach->zip); ?>
                    <?php else: ?>
                        <span style="color: #ef4444;">Address not provided</span>
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <h4 style="margin: 0 0 8px; font-size: 12px; text-transform: uppercase; color: #6b7280;">Box 1: Nonemployee Compensation</h4>
                <div style="font-size: 32px; font-weight: 700; color: #111;">
                    <?php echo ptpap_money($summary['total_paid'], 2); ?>
                </div>
                <div style="font-size: 12px; color: #6b7280; margin-top: 4px;">
                    <?php echo $summary['payment_count']; ?> payments
                </div>
            </div>
        </div>
    </div>
    
    <?php if (!empty($missing)): ?>
    <div class="ptpap-alert ptpap-alert-error" style="margin-bottom: 16px;">
        <strong>Missing Information:</strong>
        <ul style="margin: 8px 0 0; padding-left: 20px;">
            <?php foreach ($missing as $m): ?>
            <li><?php echo $m; ?></li>
            <?php endforeach; ?>
        </ul>
        <div style="margin-top: 12px;">
            <a href="<?php echo admin_url('admin.php?page=ptpap-coaches&edit=' . $coach_id); ?>" class="ptpap-btn ptpap-btn-sm ptpap-btn-primary">Edit Coach →</a>
        </div>
    </div>
    <?php endif; ?>
    
    <?php if ($summary['requires_1099']): ?>
    <div class="ptpap-alert ptpap-alert-warning" style="margin: 0;">
        <strong>Action Required:</strong> This coach was paid ≥$600 and requires a 1099-NEC form by January 31.
    </div>
    <?php else: ?>
    <div class="ptpap-alert ptpap-alert-info" style="margin: 0;">
        <strong>Below Threshold:</strong> This coach was paid less than $600. No 1099 required.
    </div>
    <?php endif; ?>
    <?php
    $html = ob_get_clean();
    
    wp_send_json_success(['html' => $html]);
});

// Generate all 1099s
add_action('wp_ajax_ptpap_generate_all_1099', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    $year = intval($_POST['year'] ?? date('Y'));
    $coaches = ptpap_get_1099_required($year);
    
    $generated = 0;
    $errors = [];
    
    foreach ($coaches as $coach) {
        $result = ptpap_generate_1099_data($coach->id, $year);
        if (!empty($result['success'])) {
            $generated++;
        } else {
            $errors[] = ptpap_get_coach_full_name($coach) . ': ' . ($result['error'] ?? 'Unknown error');
        }
    }
    
    wp_send_json_success([
        'count' => $generated,
        'errors' => $errors
    ]);
});

// Mark 1099s as sent
add_action('wp_ajax_ptpap_mark_1099_sent', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    global $wpdb;
    $year = intval($_POST['year'] ?? date('Y'));
    
    $wpdb->update(
        $wpdb->prefix . 'ptpap_tax_documents',
        [
            'status' => 'sent',
            'sent_at' => current_time('mysql'),
            'sent_method' => 'manual'
        ],
        [
            'tax_year' => $year,
            'document_type' => '1099-nec',
            'status' => 'generated'
        ]
    );
    
    wp_send_json_success();
});

// Export tax CSV
add_action('wp_ajax_ptpap_export_tax_csv', function() {
    // Use wp_verify_nonce for GET requests (check_ajax_referer uses $_REQUEST which should work, but be explicit)
    $nonce = isset($_REQUEST['nonce']) ? $_REQUEST['nonce'] : '';
    if (!wp_verify_nonce($nonce, 'ptpap_nonce')) {
        wp_die('Security check failed');
    }
    if (!current_user_can('manage_options')) wp_die('Access denied');

    $year = intval($_REQUEST['year'] ?? date('Y'));
    $csv = ptpap_export_tax_summary_csv($year);

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="ptp-1099-summary-' . intval($year) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo $csv;
    exit;
});

// =============================================================================
// SETTINGS HANDLERS
// =============================================================================

// Clear revenue data
add_action('wp_ajax_ptpap_clear_revenue', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    global $wpdb;
    $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}ptpap_revenue");
    
    ptpap_log('revenue_cleared', 'system', null, 'All revenue data deleted');
    
    wp_send_json_success();
});

// Clear product mappings
add_action('wp_ajax_ptpap_clear_mappings', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    global $wpdb;
    $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}ptpap_product_map");
    
    ptpap_log('mappings_cleared', 'system', null, 'Product mappings deleted');
    
    wp_send_json_success();
});

// =============================================================================
// COACH HANDLERS
// =============================================================================

// Send invite email
add_action('wp_ajax_ptpap_send_invite', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    $coach_id = intval($_POST['coach_id']);
    $coach = ptpap_get_coach($coach_id);
    if (!$coach) wp_send_json_error('Coach not found');
    
    $url = add_query_arg('token', $coach->invite_token, home_url('/coach-register/'));
    
    $subject = 'Join PTP Soccer Camps as a Coach!';
    $message = "Hi {$coach->first_name},\n\n";
    $message .= "You're invited to join PTP Soccer Camps as a coach!\n\n";
    $message .= "Click here to complete your registration and set up direct deposit:\n{$url}\n\n";
    $message .= "Thanks,\nPTP Soccer Camps";
    
    $sent = wp_mail($coach->email, $subject, $message);
    
    if ($sent) {
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'ptpap_coaches', [
            'invite_sent_at' => current_time('mysql')
        ], ['id' => $coach_id]);
        
        ptpap_log('invite_sent', 'coach', $coach_id);
        wp_send_json_success();
    } else {
        wp_send_json_error('Failed to send email');
    }
});

// =============================================================================
// ASSIGNMENT HANDLERS
// =============================================================================

// Save assignment
add_action('wp_ajax_ptpap_save_assignment', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    $data = [
        'id' => intval($_POST['id'] ?? 0),
        'coach_id' => intval($_POST['coach_id'] ?? 0),
        'camp_id' => intval($_POST['camp_id'] ?? 0),
        'role' => sanitize_text_field($_POST['role'] ?? 'assistant'),
        'hours' => floatval($_POST['hours'] ?? 0),
        'rate' => floatval($_POST['rate'] ?? 0),
        'bonus' => floatval($_POST['bonus'] ?? 0),
        'deductions' => floatval($_POST['deductions'] ?? 0),
        'work_date' => sanitize_text_field($_POST['work_date'] ?? ''),
        'status' => sanitize_text_field($_POST['status'] ?? 'scheduled'),
        'notes' => sanitize_textarea_field($_POST['notes'] ?? '')
    ];
    
    if (!$data['coach_id'] || !$data['camp_id']) {
        wp_send_json_error('Coach and Camp are required');
    }
    
    $id = ptpap_save_assignment($data);
    
    wp_send_json_success(['id' => $id]);
});

// Delete assignment
add_action('wp_ajax_ptpap_delete_assignment', function() {
    check_ajax_referer('ptpap_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied');
    
    global $wpdb;
    $id = intval($_POST['assignment_id'] ?? 0);
    
    if (!$id) wp_send_json_error('Invalid assignment ID');
    
    // Check if already paid
    $status = $wpdb->get_var($wpdb->prepare(
        "SELECT status FROM {$wpdb->prefix}ptpap_assignments WHERE id = %d",
        $id
    ));
    
    if ($status === 'paid') {
        wp_send_json_error('Cannot delete paid assignments');
    }
    
    $wpdb->delete($wpdb->prefix . 'ptpap_assignments', ['id' => $id]);
    
    wp_send_json_success();
});

// =============================================================================
// CRON / SCHEDULED TASKS
// =============================================================================

// Schedule cron events
add_action('init', function() {
    if (!wp_next_scheduled('ptpap_scheduled_sync')) {
        wp_schedule_event(time(), 'hourly', 'ptpap_scheduled_sync');
    }
    
    if (!wp_next_scheduled('ptpap_daily_stripe_sync')) {
        wp_schedule_event(strtotime('tomorrow 6:00am'), 'daily', 'ptpap_daily_stripe_sync');
    }
});

// Hourly WooCommerce sync
add_action('ptpap_scheduled_sync', function() {
    if (!ptpap_woo()) return;
    
    $orders = wc_get_orders([
        'status' => ['completed', 'processing'],
        'limit' => 50,
        'date_created' => '>' . date('Y-m-d', strtotime('-7 days')),
        'return' => 'ids'
    ]);
    
    foreach ($orders as $order_id) {
        ptpap_sync_order($order_id);
    }
});

// Daily Stripe account sync
add_action('ptpap_daily_stripe_sync', function() {
    $coaches = ptpap_get_coaches(['status' => 'active']);
    
    foreach ($coaches as $coach) {
        if ($coach->stripe_account_id && !$coach->stripe_onboarding_complete) {
            ptpap_stripe_sync_account($coach->id);
        }
    }
});
