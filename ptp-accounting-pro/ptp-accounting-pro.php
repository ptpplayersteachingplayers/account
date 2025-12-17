<?php
/**
 * Plugin Name: PTP Accounting Pro
 * Plugin URI: https://ptpsummercamps.com
 * Description: Complete financial management for PTP Soccer Camps — Revenue tracking, Coach payments via Stripe Connect, Tax reporting & 1099 generation
 * Version: 13.0.0
 * Author: PTP Soccer Camps
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

defined('ABSPATH') || exit;
if (defined('PTPAP_VERSION')) return;

define('PTPAP_VERSION', '13.0.0');
define('PTPAP_PATH', plugin_dir_path(__FILE__));
define('PTPAP_URL', plugin_dir_url(__FILE__));

// =============================================================================
// HELPER FUNCTIONS
// =============================================================================

function ptpap_money($v, $decimals = 0) { 
    return '$' . number_format(floatval($v), $decimals); 
}

function ptpap_pct($v) { 
    return number_format(floatval($v), 1) . '%'; 
}

function ptpap_woo() { 
    return class_exists('WooCommerce') && function_exists('wc_get_order'); 
}

function ptpap_get_season($date) {
    $month = intval(date('n', strtotime($date)));
    if ($month >= 5 && $month <= 8) return 'summer';
    if ($month >= 11 || $month <= 2) return 'winter';
    if ($month >= 3 && $month <= 4) return 'spring';
    return 'fall';
}

function ptpap_season_label($s) {
    $labels = ['summer' => '☀️ Summer', 'winter' => '❄️ Winter', 'spring' => '🌸 Spring', 'fall' => '🍂 Fall'];
    return $labels[$s] ?? ucfirst($s);
}

function ptpap_season_dates($season, $year = null) {
    $year = $year ?: date('Y');
    switch ($season) {
        case 'summer': return [$year . '-05-01', $year . '-08-31'];
        case 'winter': return [($year - 1) . '-11-01', $year . '-02-28'];
        case 'spring': return [$year . '-03-01', $year . '-04-30'];
        case 'fall': return [$year . '-09-01', $year . '-10-31'];
    }
    return [$year . '-01-01', $year . '-12-31'];
}

// =============================================================================
// STRIPE API HELPERS
// =============================================================================

function ptpap_stripe_mode() { 
    return get_option('ptpap_stripe_mode', 'test'); 
}

function ptpap_stripe_secret() { 
    return ptpap_stripe_mode() === 'live' 
        ? get_option('ptpap_stripe_secret_live', '') 
        : get_option('ptpap_stripe_secret_test', ''); 
}

function ptpap_stripe_request($endpoint, $data = [], $method = 'POST') {
    $secret = ptpap_stripe_secret();
    if (!$secret) return ['error' => ['message' => 'Stripe not configured. Add your API keys in Settings.']];
    
    $args = [
        'headers' => [
            'Authorization' => 'Bearer ' . $secret,
            'Stripe-Version' => '2023-10-16'
        ],
        'timeout' => 45
    ];
    
    $url = 'https://api.stripe.com/v1/' . $endpoint;
    
    if ($method === 'POST') {
        $args['body'] = $data;
        $response = wp_remote_post($url, $args);
    } elseif ($method === 'DELETE') {
        $args['method'] = 'DELETE';
        $response = wp_remote_request($url, $args);
    } else {
        if ($data) $url .= '?' . http_build_query($data);
        $response = wp_remote_get($url, $args);
    }
    
    if (is_wp_error($response)) {
        return ['error' => ['message' => $response->get_error_message()]];
    }
    
    $body = json_decode(wp_remote_retrieve_body($response), true);
    return $body ?: [];
}

function ptpap_stripe_get_balance() {
    $result = ptpap_stripe_request('balance', [], 'GET');
    if (isset($result['available'])) {
        $available = 0;
        foreach ($result['available'] as $bal) {
            if ($bal['currency'] === 'usd') {
                $available = $bal['amount'] / 100;
            }
        }
        return ['available' => $available, 'raw' => $result];
    }
    return ['available' => 0, 'error' => $result['error']['message'] ?? 'Unknown error'];
}

// HPOS Compatibility
add_action('before_woocommerce_init', function() {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

// =============================================================================
// DATABASE SCHEMA
// =============================================================================

register_activation_hook(__FILE__, 'ptpap_activate');
add_action('admin_init', function() {
    if (version_compare(get_option('ptpap_version', '0'), PTPAP_VERSION, '<')) {
        ptpap_activate();
    }
});

function ptpap_activate() {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    
    // Camps/Clinics
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}ptpap_camps (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        season ENUM('summer','winter','spring','fall') DEFAULT 'summer',
        event_date DATE NULL,
        end_date DATE NULL,
        facility VARCHAR(255) NULL,
        facility_cost DECIMAL(10,2) DEFAULT 0,
        capacity INT DEFAULT 0,
        status ENUM('draft','active','completed','cancelled') DEFAULT 'active',
        notes TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) $charset");
    
    // Revenue (from WooCommerce)
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}ptpap_revenue (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        camp_id INT UNSIGNED NULL,
        order_id INT UNSIGNED NOT NULL,
        product_id INT UNSIGNED NOT NULL,
        product_name VARCHAR(255) NULL,
        customer_id INT UNSIGNED DEFAULT 0,
        customer_name VARCHAR(255) NULL,
        customer_email VARCHAR(255) NULL,
        gross_amount DECIMAL(10,2) DEFAULT 0,
        stripe_fee DECIMAL(10,2) DEFAULT 0,
        net_amount DECIMAL(10,2) DEFAULT 0,
        player_count INT DEFAULT 1,
        order_date DATETIME NULL,
        season ENUM('summer','winter','spring','fall') NULL,
        is_new_customer TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY order_product (order_id, product_id),
        KEY camp_id (camp_id),
        KEY season (season),
        KEY customer_email (customer_email),
        KEY order_date (order_date)
    ) $charset");
    
    // Expenses
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}ptpap_expenses (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        camp_id INT UNSIGNED NULL,
        category ENUM('marketing','coach_pay','facility','equipment','insurance','admin','other') NOT NULL,
        description VARCHAR(255) NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        expense_date DATE NOT NULL,
        season ENUM('summer','winter','spring','fall') NULL,
        vendor VARCHAR(255) NULL,
        receipt_url VARCHAR(500) NULL,
        notes TEXT NULL,
        is_auto TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY camp_id (camp_id),
        KEY category (category),
        KEY season (season),
        KEY expense_date (expense_date)
    ) $charset");
    
    // Coaches - Enhanced for tax reporting
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}ptpap_coaches (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NULL,
        email VARCHAR(255) NOT NULL UNIQUE,
        first_name VARCHAR(100) NULL,
        last_name VARCHAR(100) NULL,
        phone VARCHAR(30) NULL,
        
        -- Address for 1099
        address_line1 VARCHAR(255) NULL,
        address_line2 VARCHAR(255) NULL,
        city VARCHAR(100) NULL,
        state VARCHAR(50) NULL,
        zip VARCHAR(20) NULL,
        
        -- Tax Information
        ssn_last4 VARCHAR(4) NULL,
        tax_id_type ENUM('ssn','ein') DEFAULT 'ssn',
        w9_collected TINYINT(1) DEFAULT 0,
        w9_collected_date DATE NULL,
        w9_file_url VARCHAR(500) NULL,
        
        -- Payment Settings
        rate DECIMAL(8,2) DEFAULT 25.00,
        rate_type ENUM('hourly','flat','per_player') DEFAULT 'hourly',
        
        -- Stripe Connect
        stripe_account_id VARCHAR(100) NULL,
        stripe_payouts_enabled TINYINT(1) DEFAULT 0,
        stripe_charges_enabled TINYINT(1) DEFAULT 0,
        stripe_details_submitted TINYINT(1) DEFAULT 0,
        stripe_onboarding_complete TINYINT(1) DEFAULT 0,
        
        -- Status
        status ENUM('invited','pending','active','inactive') DEFAULT 'invited',
        invite_token VARCHAR(64) NULL,
        invite_sent_at DATETIME NULL,
        registered_at DATETIME NULL,
        
        notes TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) $charset");
    
    // Coach Assignments (work sessions linked to camps)
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}ptpap_assignments (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        coach_id INT UNSIGNED NOT NULL,
        camp_id INT UNSIGNED NOT NULL,
        role ENUM('lead','assistant','trainee') DEFAULT 'assistant',
        hours DECIMAL(5,2) DEFAULT 0,
        rate DECIMAL(8,2) DEFAULT 0,
        bonus DECIMAL(8,2) DEFAULT 0,
        deductions DECIMAL(8,2) DEFAULT 0,
        total_pay DECIMAL(10,2) DEFAULT 0,
        status ENUM('scheduled','completed','approved','paid','cancelled') DEFAULT 'scheduled',
        work_date DATE NULL,
        notes TEXT NULL,
        approved_at DATETIME NULL,
        approved_by INT UNSIGNED NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY coach_id (coach_id),
        KEY camp_id (camp_id),
        KEY status (status),
        KEY work_date (work_date)
    ) $charset");
    
    // Payouts (payment transactions)
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}ptpap_payouts (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        coach_id INT UNSIGNED NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        fee DECIMAL(8,2) DEFAULT 0,
        net_amount DECIMAL(10,2) NOT NULL,
        status ENUM('pending','processing','completed','failed','cancelled') DEFAULT 'pending',
        payment_method ENUM('stripe','manual','check') DEFAULT 'stripe',
        
        -- Stripe details
        stripe_transfer_id VARCHAR(100) NULL,
        stripe_payout_id VARCHAR(100) NULL,
        
        -- Manual payment details
        check_number VARCHAR(50) NULL,
        manual_notes TEXT NULL,
        
        -- Assignment links (can pay multiple at once)
        assignment_ids TEXT NULL,
        
        -- Tax year for 1099
        tax_year INT NULL,
        
        error_message TEXT NULL,
        paid_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY coach_id (coach_id),
        KEY status (status),
        KEY tax_year (tax_year),
        KEY paid_at (paid_at)
    ) $charset");
    
    // Tax Documents (1099 tracking)
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}ptpap_tax_documents (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        coach_id INT UNSIGNED NOT NULL,
        tax_year INT NOT NULL,
        document_type ENUM('1099-nec','1099-misc','w9') DEFAULT '1099-nec',
        total_paid DECIMAL(12,2) DEFAULT 0,
        status ENUM('pending','generated','sent','filed') DEFAULT 'pending',
        generated_at DATETIME NULL,
        sent_at DATETIME NULL,
        sent_method ENUM('email','mail','portal') NULL,
        filed_at DATETIME NULL,
        file_url VARCHAR(500) NULL,
        notes TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY coach_year_type (coach_id, tax_year, document_type),
        KEY tax_year (tax_year),
        KEY status (status)
    ) $charset");
    
    // Product → Camp mapping
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}ptpap_product_map (
        product_id INT UNSIGNED PRIMARY KEY,
        camp_id INT UNSIGNED NOT NULL,
        product_name VARCHAR(255) NULL,
        mapped_at DATETIME NULL
    ) $charset");
    
    // Settings log (audit trail)
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}ptpap_audit_log (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NULL,
        action VARCHAR(100) NOT NULL,
        object_type VARCHAR(50) NULL,
        object_id INT UNSIGNED NULL,
        details TEXT NULL,
        ip_address VARCHAR(45) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY action (action),
        KEY object_type (object_type)
    ) $charset");
    
    // Add new columns to existing tables (migration)
    $wpdb->query("ALTER TABLE {$wpdb->prefix}ptpap_coaches ADD COLUMN IF NOT EXISTS address_line1 VARCHAR(255) NULL AFTER phone");
    $wpdb->query("ALTER TABLE {$wpdb->prefix}ptpap_coaches ADD COLUMN IF NOT EXISTS address_line2 VARCHAR(255) NULL AFTER address_line1");
    $wpdb->query("ALTER TABLE {$wpdb->prefix}ptpap_coaches ADD COLUMN IF NOT EXISTS w9_collected TINYINT(1) DEFAULT 0 AFTER tax_id_type");
    $wpdb->query("ALTER TABLE {$wpdb->prefix}ptpap_coaches ADD COLUMN IF NOT EXISTS stripe_onboarding_complete TINYINT(1) DEFAULT 0 AFTER stripe_details_submitted");
    $wpdb->query("ALTER TABLE {$wpdb->prefix}ptpap_payouts ADD COLUMN IF NOT EXISTS tax_year INT NULL AFTER assignment_ids");
    
    // Create coach role
    if (!get_role('ptp_coach')) {
        add_role('ptp_coach', 'PTP Coach', ['read' => true]);
    }
    
    update_option('ptpap_version', PTPAP_VERSION);
}

register_deactivation_hook(__FILE__, function() {
    wp_clear_scheduled_hook('ptpap_scheduled_sync');
    wp_clear_scheduled_hook('ptpap_daily_stripe_sync');
});

// =============================================================================
// AUDIT LOGGING
// =============================================================================

function ptpap_log($action, $object_type = null, $object_id = null, $details = null) {
    global $wpdb;
    $wpdb->insert($wpdb->prefix . 'ptpap_audit_log', [
        'user_id' => get_current_user_id(),
        'action' => $action,
        'object_type' => $object_type,
        'object_id' => $object_id,
        'details' => is_array($details) ? json_encode($details) : $details,
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

// =============================================================================
// CORE DATA FUNCTIONS - CAMPS
// =============================================================================

function ptpap_get_camps($args = []) {
    global $wpdb;
    $where = "1=1";
    if (!empty($args['season'])) $where .= $wpdb->prepare(" AND season = %s", $args['season']);
    if (!empty($args['status'])) $where .= $wpdb->prepare(" AND status = %s", $args['status']);
    if (!empty($args['year'])) $where .= $wpdb->prepare(" AND YEAR(event_date) = %d", $args['year']);

    // Sanitize order parameter to prevent SQL injection
    $allowed_order_columns = ['event_date', 'name', 'created_at', 'id', 'season', 'status'];
    $allowed_directions = ['ASC', 'DESC'];
    $order = 'event_date DESC'; // default
    if (!empty($args['order'])) {
        $order_parts = explode(' ', trim($args['order']));
        $col = strtolower($order_parts[0] ?? '');
        $dir = strtoupper($order_parts[1] ?? 'DESC');
        if (in_array($col, $allowed_order_columns) && in_array($dir, $allowed_directions)) {
            $order = $col . ' ' . $dir;
        }
    }
    return $wpdb->get_results("SELECT * FROM {$wpdb->prefix}ptpap_camps WHERE $where ORDER BY $order");
}

function ptpap_get_camp($id) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ptpap_camps WHERE id = %d", intval($id)));
}

function ptpap_save_camp($data) {
    global $wpdb;
    $table = $wpdb->prefix . 'ptpap_camps';
    $id = intval($data['id'] ?? 0);
    
    $row = [
        'name' => sanitize_text_field($data['name'] ?? ''),
        'season' => in_array($data['season'] ?? '', ['summer','winter','spring','fall']) ? $data['season'] : 'summer',
        'event_date' => !empty($data['event_date']) ? date('Y-m-d', strtotime($data['event_date'])) : null,
        'end_date' => !empty($data['end_date']) ? date('Y-m-d', strtotime($data['end_date'])) : null,
        'facility' => sanitize_text_field($data['facility'] ?? ''),
        'facility_cost' => floatval($data['facility_cost'] ?? 0),
        'capacity' => intval($data['capacity'] ?? 0),
        'status' => in_array($data['status'] ?? '', ['draft','active','completed','cancelled']) ? $data['status'] : 'active',
        'notes' => sanitize_textarea_field($data['notes'] ?? '')
    ];
    
    if ($id > 0) {
        $wpdb->update($table, $row, ['id' => $id]);
        ptpap_log('camp_updated', 'camp', $id, $row);
        return $id;
    } else {
        $wpdb->insert($table, $row);
        $new_id = $wpdb->insert_id;
        ptpap_log('camp_created', 'camp', $new_id, $row);
        return $new_id;
    }
}

// =============================================================================
// CORE DATA FUNCTIONS - EXPENSES
// =============================================================================

function ptpap_get_expenses($args = []) {
    global $wpdb;
    $where = "1=1";
    if (!empty($args['season'])) $where .= $wpdb->prepare(" AND season = %s", $args['season']);
    if (!empty($args['category'])) $where .= $wpdb->prepare(" AND category = %s", $args['category']);
    if (!empty($args['camp_id'])) $where .= $wpdb->prepare(" AND camp_id = %d", $args['camp_id']);
    if (!empty($args['year'])) $where .= $wpdb->prepare(" AND YEAR(expense_date) = %d", $args['year']);
    if (!empty($args['from'])) $where .= $wpdb->prepare(" AND expense_date >= %s", $args['from']);
    if (!empty($args['to'])) $where .= $wpdb->prepare(" AND expense_date <= %s", $args['to']);
    return $wpdb->get_results("SELECT e.*, c.name as camp_name FROM {$wpdb->prefix}ptpap_expenses e LEFT JOIN {$wpdb->prefix}ptpap_camps c ON c.id = e.camp_id WHERE $where ORDER BY expense_date DESC");
}

function ptpap_save_expense($data) {
    global $wpdb;
    $table = $wpdb->prefix . 'ptpap_expenses';
    $id = intval($data['id'] ?? 0);
    
    $expense_date = !empty($data['expense_date']) ? date('Y-m-d', strtotime($data['expense_date'])) : date('Y-m-d');
    
    $row = [
        'camp_id' => intval($data['camp_id'] ?? 0) ?: null,
        'category' => $data['category'] ?? 'other',
        'description' => sanitize_text_field($data['description'] ?? ''),
        'amount' => floatval($data['amount'] ?? 0),
        'expense_date' => $expense_date,
        'season' => ptpap_get_season($expense_date),
        'vendor' => sanitize_text_field($data['vendor'] ?? ''),
        'notes' => sanitize_textarea_field($data['notes'] ?? ''),
        'is_auto' => intval($data['is_auto'] ?? 0)
    ];
    
    if ($id > 0) {
        $wpdb->update($table, $row, ['id' => $id]);
        return $id;
    } else {
        $wpdb->insert($table, $row);
        return $wpdb->insert_id;
    }
}

function ptpap_delete_expense($id) {
    global $wpdb;
    ptpap_log('expense_deleted', 'expense', $id);
    return $wpdb->delete($wpdb->prefix . 'ptpap_expenses', ['id' => intval($id)]);
}

// =============================================================================
// CORE DATA FUNCTIONS - COACHES
// =============================================================================

function ptpap_get_coaches($args = []) {
    global $wpdb;
    $where = "1=1";
    if (!empty($args['status'])) $where .= $wpdb->prepare(" AND status = %s", $args['status']);
    if (isset($args['stripe_ready']) && $args['stripe_ready']) {
        $where .= " AND stripe_payouts_enabled = 1";
    }
    if (isset($args['w9_collected'])) {
        $where .= $wpdb->prepare(" AND w9_collected = %d", $args['w9_collected'] ? 1 : 0);
    }
    return $wpdb->get_results("SELECT * FROM {$wpdb->prefix}ptpap_coaches WHERE $where ORDER BY first_name, last_name");
}

function ptpap_get_coach($id) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ptpap_coaches WHERE id = %d", intval($id)));
}

function ptpap_get_coach_by_email($email) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ptpap_coaches WHERE email = %s", sanitize_email($email)));
}

function ptpap_save_coach($data) {
    global $wpdb;
    $table = $wpdb->prefix . 'ptpap_coaches';
    $id = intval($data['id'] ?? 0);
    
    $row = [
        'email' => sanitize_email($data['email'] ?? ''),
        'first_name' => sanitize_text_field($data['first_name'] ?? ''),
        'last_name' => sanitize_text_field($data['last_name'] ?? ''),
        'phone' => sanitize_text_field($data['phone'] ?? ''),
        'rate' => floatval($data['rate'] ?? 25),
        'rate_type' => in_array($data['rate_type'] ?? '', ['hourly','flat','per_player']) ? $data['rate_type'] : 'hourly',
        'status' => in_array($data['status'] ?? '', ['invited','pending','active','inactive']) ? $data['status'] : 'invited',
        'notes' => sanitize_textarea_field($data['notes'] ?? '')
    ];
    
    // Address fields
    if (isset($data['address_line1'])) $row['address_line1'] = sanitize_text_field($data['address_line1']);
    if (isset($data['address_line2'])) $row['address_line2'] = sanitize_text_field($data['address_line2']);
    if (isset($data['city'])) $row['city'] = sanitize_text_field($data['city']);
    if (isset($data['state'])) $row['state'] = sanitize_text_field($data['state']);
    if (isset($data['zip'])) $row['zip'] = sanitize_text_field($data['zip']);
    
    // Tax fields
    if (isset($data['ssn_last4'])) $row['ssn_last4'] = preg_replace('/[^0-9]/', '', substr($data['ssn_last4'], -4));
    if (isset($data['w9_collected'])) {
        $row['w9_collected'] = intval($data['w9_collected']);
        if ($row['w9_collected'] && empty($data['w9_collected_date'])) {
            $row['w9_collected_date'] = date('Y-m-d');
        }
    }
    if (isset($data['w9_collected_date'])) $row['w9_collected_date'] = $data['w9_collected_date'];
    
    if ($id > 0) {
        $wpdb->update($table, $row, ['id' => $id]);
        ptpap_log('coach_updated', 'coach', $id);
        return $id;
    } else {
        $row['invite_token'] = wp_generate_password(32, false);
        $wpdb->insert($table, $row);
        $new_id = $wpdb->insert_id;
        ptpap_log('coach_created', 'coach', $new_id);
        return $new_id;
    }
}

function ptpap_get_coach_full_name($coach) {
    if (is_numeric($coach)) $coach = ptpap_get_coach($coach);
    if (!$coach) return 'Unknown';
    return trim($coach->first_name . ' ' . $coach->last_name) ?: $coach->email;
}

// =============================================================================
// CORE DATA FUNCTIONS - ASSIGNMENTS
// =============================================================================

function ptpap_get_assignments($args = []) {
    global $wpdb;
    $where = "1=1";
    if (!empty($args['coach_id'])) $where .= $wpdb->prepare(" AND a.coach_id = %d", $args['coach_id']);
    if (!empty($args['camp_id'])) $where .= $wpdb->prepare(" AND a.camp_id = %d", $args['camp_id']);
    if (!empty($args['status'])) {
        if (is_array($args['status'])) {
            $placeholders = implode(',', array_fill(0, count($args['status']), '%s'));
            $where .= $wpdb->prepare(" AND a.status IN ($placeholders)", ...$args['status']);
        } else {
            $where .= $wpdb->prepare(" AND a.status = %s", $args['status']);
        }
    }
    if (!empty($args['year'])) {
        $where .= $wpdb->prepare(" AND YEAR(COALESCE(a.work_date, c.event_date)) = %d", $args['year']);
    }
    if (!empty($args['from'])) $where .= $wpdb->prepare(" AND a.work_date >= %s", $args['from']);
    if (!empty($args['to'])) $where .= $wpdb->prepare(" AND a.work_date <= %s", $args['to']);
    
    return $wpdb->get_results("
        SELECT a.*, 
               c.name as camp_name, c.event_date as camp_date, c.facility, c.season,
               co.first_name, co.last_name, co.email as coach_email, co.stripe_payouts_enabled
        FROM {$wpdb->prefix}ptpap_assignments a
        LEFT JOIN {$wpdb->prefix}ptpap_camps c ON c.id = a.camp_id
        LEFT JOIN {$wpdb->prefix}ptpap_coaches co ON co.id = a.coach_id
        WHERE $where
        ORDER BY a.work_date DESC, c.event_date DESC
    ");
}

function ptpap_save_assignment($data) {
    global $wpdb;
    $table = $wpdb->prefix . 'ptpap_assignments';
    $id = intval($data['id'] ?? 0);
    
    $hours = floatval($data['hours'] ?? 0);
    $rate = floatval($data['rate'] ?? 0);
    $bonus = floatval($data['bonus'] ?? 0);
    $deductions = floatval($data['deductions'] ?? 0);
    
    // Get coach rate if not provided
    if ($rate <= 0 && !empty($data['coach_id'])) {
        $coach = ptpap_get_coach($data['coach_id']);
        $rate = $coach ? floatval($coach->rate) : 25;
    }
    
    $total_pay = ($hours * $rate) + $bonus - $deductions;
    
    $row = [
        'coach_id' => intval($data['coach_id'] ?? 0),
        'camp_id' => intval($data['camp_id'] ?? 0),
        'role' => in_array($data['role'] ?? '', ['lead','assistant','trainee']) ? $data['role'] : 'assistant',
        'hours' => $hours,
        'rate' => $rate,
        'bonus' => $bonus,
        'deductions' => $deductions,
        'total_pay' => round($total_pay, 2),
        'status' => in_array($data['status'] ?? '', ['scheduled','completed','approved','paid','cancelled']) ? $data['status'] : 'scheduled',
        'work_date' => !empty($data['work_date']) ? date('Y-m-d', strtotime($data['work_date'])) : null,
        'notes' => sanitize_textarea_field($data['notes'] ?? '')
    ];
    
    if ($id > 0) {
        $wpdb->update($table, $row, ['id' => $id]);
        return $id;
    } else {
        $wpdb->insert($table, $row);
        return $wpdb->insert_id;
    }
}

// =============================================================================
// COACH PAYMENT SYSTEM - STRIPE CONNECT
// =============================================================================

/**
 * Create a Stripe Connect Express account for a coach
 */
function ptpap_stripe_create_account($coach_id) {
    $coach = ptpap_get_coach($coach_id);
    if (!$coach) return ['error' => 'Coach not found'];
    
    $account_data = [
        'type' => 'express',
        'country' => 'US',
        'email' => $coach->email,
        'capabilities[transfers][requested]' => 'true',
        'business_type' => 'individual',
        'metadata[coach_id]' => $coach_id,
        'metadata[source]' => 'ptp_accounting_pro'
    ];
    
    // Pre-fill name if available
    if ($coach->first_name) {
        $account_data['individual[first_name]'] = $coach->first_name;
    }
    if ($coach->last_name) {
        $account_data['individual[last_name]'] = $coach->last_name;
    }
    if ($coach->email) {
        $account_data['individual[email]'] = $coach->email;
    }
    
    $result = ptpap_stripe_request('accounts', $account_data);
    
    if (!empty($result['id'])) {
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'ptpap_coaches', [
            'stripe_account_id' => $result['id'],
            'status' => 'pending'
        ], ['id' => $coach_id]);
        
        ptpap_log('stripe_account_created', 'coach', $coach_id, ['stripe_id' => $result['id']]);
    }
    
    return $result;
}

/**
 * Generate Stripe Connect onboarding link
 */
function ptpap_stripe_get_onboarding_link($coach_id, $return_url = null) {
    $coach = ptpap_get_coach($coach_id);
    if (!$coach) return ['error' => 'Coach not found'];
    
    // Create account if doesn't exist
    if (!$coach->stripe_account_id) {
        $result = ptpap_stripe_create_account($coach_id);
        if (!empty($result['error'])) return $result;
        $coach = ptpap_get_coach($coach_id);
    }
    
    $return_url = $return_url ?: admin_url('admin.php?page=ptpap-coaches&action=stripe_return&coach_id=' . $coach_id);
    $refresh_url = admin_url('admin.php?page=ptpap-coaches&action=stripe_refresh&coach_id=' . $coach_id);
    
    return ptpap_stripe_request('account_links', [
        'account' => $coach->stripe_account_id,
        'refresh_url' => $refresh_url,
        'return_url' => $return_url,
        'type' => 'account_onboarding',
        'collect' => 'eventually_due'
    ]);
}

/**
 * Check and update Stripe account status
 */
function ptpap_stripe_sync_account($coach_id) {
    $coach = ptpap_get_coach($coach_id);
    if (!$coach || !$coach->stripe_account_id) return false;
    
    $result = ptpap_stripe_request('accounts/' . $coach->stripe_account_id, [], 'GET');
    
    if (!empty($result['id'])) {
        global $wpdb;
        
        $update = [
            'stripe_payouts_enabled' => !empty($result['payouts_enabled']) ? 1 : 0,
            'stripe_charges_enabled' => !empty($result['charges_enabled']) ? 1 : 0,
            'stripe_details_submitted' => !empty($result['details_submitted']) ? 1 : 0,
            'stripe_onboarding_complete' => (!empty($result['payouts_enabled']) && empty($result['requirements']['currently_due'])) ? 1 : 0
        ];
        
        // Update status if payments are enabled
        if ($update['stripe_payouts_enabled'] && $coach->status !== 'active') {
            $update['status'] = 'active';
        }
        
        $wpdb->update($wpdb->prefix . 'ptpap_coaches', $update, ['id' => $coach_id]);
        
        return $update;
    }
    
    return false;
}

/**
 * Get Stripe dashboard login link for coach
 */
function ptpap_stripe_get_login_link($coach_id) {
    $coach = ptpap_get_coach($coach_id);
    if (!$coach || !$coach->stripe_account_id) return ['error' => 'No Stripe account'];
    
    return ptpap_stripe_request('accounts/' . $coach->stripe_account_id . '/login_links', []);
}

/**
 * Process payment for approved assignments
 *
 * @param int $coach_id The coach ID
 * @param array $assignment_ids Array of assignment IDs to pay (empty = all pending)
 * @param string $payment_method 'stripe' or 'manual'
 * @param array $manual_details Optional array with 'check_number' and 'notes' for manual payments
 */
function ptpap_process_payment($coach_id, $assignment_ids = [], $payment_method = 'stripe', $manual_details = []) {
    global $wpdb;
    
    $coach = ptpap_get_coach($coach_id);
    if (!$coach) return ['error' => 'Coach not found'];
    
    // Get approved/unpaid assignments
    if (empty($assignment_ids)) {
        $assignments = ptpap_get_assignments([
            'coach_id' => $coach_id,
            'status' => ['completed', 'approved']
        ]);
        $assignment_ids = array_column($assignments, 'id');
    }
    
    if (empty($assignment_ids)) {
        return ['error' => 'No approved assignments to pay'];
    }
    
    // Calculate total
    $placeholders = implode(',', array_fill(0, count($assignment_ids), '%d'));
    $total = $wpdb->get_var($wpdb->prepare(
        "SELECT SUM(total_pay) FROM {$wpdb->prefix}ptpap_assignments WHERE id IN ($placeholders) AND status IN ('completed','approved')",
        ...$assignment_ids
    ));
    
    if ($total <= 0) {
        return ['error' => 'No amount to pay'];
    }
    
    // Minimum payout check
    if ($total < 1) {
        return ['error' => 'Minimum payout is $1.00'];
    }
    
    // Create payout record
    $payout_id = $wpdb->insert($wpdb->prefix . 'ptpap_payouts', [
        'coach_id' => $coach_id,
        'amount' => $total,
        'fee' => 0,
        'net_amount' => $total,
        'status' => 'pending',
        'payment_method' => $payment_method,
        'assignment_ids' => json_encode($assignment_ids),
        'tax_year' => date('Y')
    ]);
    $payout_id = $wpdb->insert_id;
    
    if ($payment_method === 'stripe') {
        // Verify Stripe is ready
        if (!$coach->stripe_account_id || !$coach->stripe_payouts_enabled) {
            $wpdb->update($wpdb->prefix . 'ptpap_payouts', [
                'status' => 'failed',
                'error_message' => 'Coach has not completed Stripe onboarding'
            ], ['id' => $payout_id]);
            return ['error' => 'Coach has not completed payment setup. Send them the onboarding link.'];
        }
        
        // Create Stripe transfer
        $amount_cents = intval($total * 100);
        $description = sprintf('PTP Soccer - Payment for %d work session(s)', count($assignment_ids));
        
        $transfer = ptpap_stripe_request('transfers', [
            'amount' => $amount_cents,
            'currency' => 'usd',
            'destination' => $coach->stripe_account_id,
            'description' => $description,
            'metadata[payout_id]' => $payout_id,
            'metadata[coach_id]' => $coach_id
        ]);
        
        if (!empty($transfer['id'])) {
            // Success!
            $wpdb->update($wpdb->prefix . 'ptpap_payouts', [
                'status' => 'completed',
                'stripe_transfer_id' => $transfer['id'],
                'paid_at' => current_time('mysql')
            ], ['id' => $payout_id]);
            
            // Mark assignments as paid
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}ptpap_assignments SET status = 'paid' WHERE id IN ($placeholders)",
                ...$assignment_ids
            ));
            
            // Record expense
            ptpap_save_expense([
                'category' => 'coach_pay',
                'description' => 'Coach payment - ' . ptpap_get_coach_full_name($coach),
                'amount' => $total,
                'expense_date' => date('Y-m-d'),
                'vendor' => 'Stripe Transfer ' . $transfer['id'],
                'is_auto' => 1
            ]);
            
            ptpap_log('payment_processed', 'payout', $payout_id, [
                'coach_id' => $coach_id,
                'amount' => $total,
                'transfer_id' => $transfer['id']
            ]);
            
            return [
                'success' => true,
                'payout_id' => $payout_id,
                'transfer_id' => $transfer['id'],
                'amount' => $total
            ];
        } else {
            // Failed
            $error = $transfer['error']['message'] ?? 'Transfer failed';
            $wpdb->update($wpdb->prefix . 'ptpap_payouts', [
                'status' => 'failed',
                'error_message' => $error
            ], ['id' => $payout_id]);
            
            ptpap_log('payment_failed', 'payout', $payout_id, ['error' => $error]);
            
            return ['error' => $error];
        }
    } elseif ($payment_method === 'manual') {
        // Manual payment - just mark as completed
        $wpdb->update($wpdb->prefix . 'ptpap_payouts', [
            'status' => 'completed',
            'check_number' => sanitize_text_field($manual_details['check_number'] ?? ''),
            'manual_notes' => sanitize_textarea_field($manual_details['notes'] ?? ''),
            'paid_at' => current_time('mysql')
        ], ['id' => $payout_id]);
        
        // Mark assignments as paid
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}ptpap_assignments SET status = 'paid' WHERE id IN ($placeholders)",
            ...$assignment_ids
        ));
        
        // Record expense
        ptpap_save_expense([
            'category' => 'coach_pay',
            'description' => 'Coach payment (manual) - ' . ptpap_get_coach_full_name($coach),
            'amount' => $total,
            'expense_date' => date('Y-m-d'),
            'vendor' => 'Manual/Check',
            'is_auto' => 1
        ]);
        
        return [
            'success' => true,
            'payout_id' => $payout_id,
            'amount' => $total,
            'method' => 'manual'
        ];
    }
    
    return ['error' => 'Invalid payment method'];
}

// =============================================================================
// TAX REPORTING FUNCTIONS
// =============================================================================

/**
 * Get coach earnings for tax year
 */
function ptpap_get_coach_tax_summary($coach_id, $year = null) {
    global $wpdb;
    $year = $year ?: date('Y');
    
    $coach = ptpap_get_coach($coach_id);
    if (!$coach) return null;
    
    // Get total paid for the year
    $total_paid = $wpdb->get_var($wpdb->prepare("
        SELECT COALESCE(SUM(amount), 0) 
        FROM {$wpdb->prefix}ptpap_payouts 
        WHERE coach_id = %d 
          AND tax_year = %d 
          AND status = 'completed'
    ", $coach_id, $year));
    
    // Get payment breakdown by month
    $monthly = $wpdb->get_results($wpdb->prepare("
        SELECT MONTH(paid_at) as month, SUM(amount) as total
        FROM {$wpdb->prefix}ptpap_payouts
        WHERE coach_id = %d AND tax_year = %d AND status = 'completed'
        GROUP BY MONTH(paid_at)
        ORDER BY month
    ", $coach_id, $year));
    
    // Get payment count
    $payment_count = $wpdb->get_var($wpdb->prepare("
        SELECT COUNT(*) 
        FROM {$wpdb->prefix}ptpap_payouts 
        WHERE coach_id = %d AND tax_year = %d AND status = 'completed'
    ", $coach_id, $year));
    
    // Check if 1099 required ($600 threshold)
    $requires_1099 = floatval($total_paid) >= 600;
    
    // Get existing tax document
    $tax_doc = $wpdb->get_row($wpdb->prepare("
        SELECT * FROM {$wpdb->prefix}ptpap_tax_documents
        WHERE coach_id = %d AND tax_year = %d AND document_type = '1099-nec'
    ", $coach_id, $year));
    
    return [
        'coach' => $coach,
        'year' => $year,
        'total_paid' => floatval($total_paid),
        'payment_count' => intval($payment_count),
        'monthly' => $monthly,
        'requires_1099' => $requires_1099,
        'threshold' => 600,
        'w9_collected' => (bool)$coach->w9_collected,
        'has_address' => !empty($coach->address_line1) && !empty($coach->city) && !empty($coach->state) && !empty($coach->zip),
        'tax_document' => $tax_doc
    ];
}

/**
 * Get all coaches requiring 1099 for a tax year
 */
function ptpap_get_1099_required($year = null) {
    global $wpdb;
    $year = $year ?: date('Y') - 1; // Default to previous year
    
    return $wpdb->get_results($wpdb->prepare("
        SELECT 
            c.*,
            COALESCE(SUM(p.amount), 0) as total_paid,
            COUNT(p.id) as payment_count,
            td.status as doc_status,
            td.generated_at,
            td.sent_at
        FROM {$wpdb->prefix}ptpap_coaches c
        INNER JOIN {$wpdb->prefix}ptpap_payouts p ON p.coach_id = c.id
        LEFT JOIN {$wpdb->prefix}ptpap_tax_documents td ON td.coach_id = c.id AND td.tax_year = %d AND td.document_type = '1099-nec'
        WHERE p.tax_year = %d AND p.status = 'completed'
        GROUP BY c.id
        HAVING total_paid >= 600
        ORDER BY total_paid DESC
    ", $year, $year));
}

/**
 * Generate 1099-NEC data for a coach
 */
function ptpap_generate_1099_data($coach_id, $year) {
    global $wpdb;
    
    $summary = ptpap_get_coach_tax_summary($coach_id, $year);
    if (!$summary || !$summary['requires_1099']) {
        return ['error' => 'Coach does not meet 1099 threshold'];
    }
    
    $coach = $summary['coach'];
    
    // Validate required info
    $missing = [];
    if (!$coach->first_name || !$coach->last_name) $missing[] = 'Legal name';
    if (!$coach->address_line1) $missing[] = 'Street address';
    if (!$coach->city) $missing[] = 'City';
    if (!$coach->state) $missing[] = 'State';
    if (!$coach->zip) $missing[] = 'ZIP code';
    if (!$coach->w9_collected) $missing[] = 'W-9 form';
    if (!$coach->ssn_last4) $missing[] = 'SSN (last 4 digits for verification)';
    
    if (!empty($missing)) {
        return [
            'error' => 'Missing required information',
            'missing' => $missing
        ];
    }
    
    // Get payer info (your business)
    $payer = [
        'name' => get_option('ptpap_business_name', 'PTP Soccer Camps'),
        'address' => get_option('ptpap_business_address', ''),
        'city' => get_option('ptpap_business_city', ''),
        'state' => get_option('ptpap_business_state', ''),
        'zip' => get_option('ptpap_business_zip', ''),
        'ein' => get_option('ptpap_business_ein', '')
    ];
    
    // Prepare 1099 data
    $data = [
        'tax_year' => $year,
        'payer' => $payer,
        'recipient' => [
            'name' => trim($coach->first_name . ' ' . $coach->last_name),
            'address_line1' => $coach->address_line1,
            'address_line2' => $coach->address_line2,
            'city' => $coach->city,
            'state' => $coach->state,
            'zip' => $coach->zip,
            'ssn_last4' => $coach->ssn_last4
        ],
        'amounts' => [
            'box1_nonemployee_compensation' => $summary['total_paid']
        ],
        'summary' => $summary
    ];
    
    // Create/update tax document record
    $existing = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}ptpap_tax_documents WHERE coach_id = %d AND tax_year = %d AND document_type = '1099-nec'",
        $coach_id, $year
    ));
    
    if ($existing) {
        $wpdb->update($wpdb->prefix . 'ptpap_tax_documents', [
            'total_paid' => $summary['total_paid'],
            'status' => 'generated',
            'generated_at' => current_time('mysql')
        ], ['id' => $existing]);
    } else {
        $wpdb->insert($wpdb->prefix . 'ptpap_tax_documents', [
            'coach_id' => $coach_id,
            'tax_year' => $year,
            'document_type' => '1099-nec',
            'total_paid' => $summary['total_paid'],
            'status' => 'generated',
            'generated_at' => current_time('mysql')
        ]);
    }
    
    ptpap_log('1099_generated', 'coach', $coach_id, ['year' => $year, 'amount' => $summary['total_paid']]);
    
    return ['success' => true, 'data' => $data];
}

/**
 * Export tax summary as CSV
 */
function ptpap_export_tax_summary_csv($year) {
    $coaches = ptpap_get_1099_required($year);
    
    $csv = "Coach Name,Email,Address,City,State,ZIP,Total Paid,W9 Collected,1099 Status\n";
    
    foreach ($coaches as $c) {
        $csv .= sprintf(
            '"%s","%s","%s","%s","%s","%s","$%s","%s","%s"' . "\n",
            ptpap_get_coach_full_name($c),
            $c->email,
            $c->address_line1,
            $c->city,
            $c->state,
            $c->zip,
            number_format($c->total_paid, 2),
            $c->w9_collected ? 'Yes' : 'No',
            $c->doc_status ?? 'Pending'
        );
    }
    
    return $csv;
}

// =============================================================================
// ANALYTICS FUNCTIONS
// =============================================================================

function ptpap_get_analytics($args = []) {
    global $wpdb;
    
    $year = intval($args['year'] ?? date('Y'));
    $season = $args['season'] ?? null;
    
    if ($season) {
        list($from, $to) = ptpap_season_dates($season, $year);
    } else {
        $from = "$year-01-01";
        $to = "$year-12-31";
    }
    
    $data = [];
    
    // Revenue
    $revenue = $wpdb->get_row($wpdb->prepare("
        SELECT 
            COALESCE(SUM(gross_amount), 0) as gross,
            COALESCE(SUM(net_amount), 0) as net,
            COALESCE(SUM(stripe_fee), 0) as fees,
            COUNT(DISTINCT order_id) as orders,
            COUNT(DISTINCT customer_email) as customers,
            SUM(CASE WHEN is_new_customer = 1 THEN 1 ELSE 0 END) as new_customers,
            COALESCE(SUM(player_count), 0) as players
        FROM {$wpdb->prefix}ptpap_revenue
        WHERE order_date BETWEEN %s AND %s
    ", $from, $to . ' 23:59:59'));
    
    $data['revenue'] = [
        'gross' => floatval($revenue->gross ?? 0),
        'net' => floatval($revenue->net ?? 0),
        'fees' => floatval($revenue->fees ?? 0),
        'orders' => intval($revenue->orders ?? 0),
        'customers' => intval($revenue->customers ?? 0),
        'new_customers' => intval($revenue->new_customers ?? 0),
        'players' => intval($revenue->players ?? 0)
    ];
    
    // Expenses by category
    $expenses = $wpdb->get_results($wpdb->prepare("
        SELECT category, COALESCE(SUM(amount), 0) as total
        FROM {$wpdb->prefix}ptpap_expenses
        WHERE expense_date BETWEEN %s AND %s
        GROUP BY category
    ", $from, $to));
    
    $expense_totals = [
        'marketing' => 0,
        'coach_pay' => 0,
        'facility' => 0,
        'equipment' => 0,
        'insurance' => 0,
        'admin' => 0,
        'other' => 0
    ];
    foreach ($expenses as $e) {
        $expense_totals[$e->category] = floatval($e->total);
    }
    $data['expenses'] = $expense_totals;
    $data['expenses']['total'] = array_sum($expense_totals);
    
    // Coach payroll stats
    $payroll = $wpdb->get_row($wpdb->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) as paid,
            COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) as pending,
            COUNT(DISTINCT coach_id) as coaches
        FROM {$wpdb->prefix}ptpap_payouts
        WHERE YEAR(created_at) = %d
    ", $year));
    
    // Pending assignments
    $pending_assignments = $wpdb->get_var($wpdb->prepare("
        SELECT COALESCE(SUM(total_pay), 0)
        FROM {$wpdb->prefix}ptpap_assignments a
        JOIN {$wpdb->prefix}ptpap_camps c ON c.id = a.camp_id
        WHERE a.status IN ('completed', 'approved')
          AND (a.work_date BETWEEN %s AND %s OR c.event_date BETWEEN %s AND %s)
    ", $from, $to, $from, $to));
    
    $data['payroll'] = [
        'paid' => floatval($payroll->paid ?? 0),
        'pending' => floatval($pending_assignments),
        'coaches' => intval($payroll->coaches ?? 0)
    ];
    
    // CAC & LTV
    $marketing_spend = $expense_totals['marketing'];
    $new_customers = $data['revenue']['new_customers'];
    $total_customers = max(1, $data['revenue']['customers']);
    
    $data['cac'] = $new_customers > 0 ? $marketing_spend / $new_customers : 0;
    $data['ltv'] = $data['revenue']['gross'] / $total_customers;
    
    if ($marketing_spend > 0 && $new_customers > 0) {
        $data['cac_ltv_ratio'] = $data['ltv'] / $data['cac'];
    } elseif ($marketing_spend == 0 && $data['revenue']['gross'] > 0) {
        $data['cac_ltv_ratio'] = 999;
    } else {
        $data['cac_ltv_ratio'] = 0;
    }
    
    // Profit
    $total_costs = $data['expenses']['total'];
    $data['profit'] = [
        'gross' => $data['revenue']['gross'] - $total_costs,
        'net' => $data['revenue']['net'] - $total_costs,
        'margin' => $data['revenue']['gross'] > 0 ? (($data['revenue']['gross'] - $total_costs) / $data['revenue']['gross']) * 100 : 0
    ];
    
    return $data;
}

function ptpap_get_monthly_data($year = null) {
    global $wpdb;
    $year = $year ?: date('Y');
    
    // Revenue by month
    $revenue = $wpdb->get_results($wpdb->prepare("
        SELECT MONTH(order_date) as month, 
               COALESCE(SUM(gross_amount), 0) as revenue,
               COUNT(DISTINCT customer_email) as customers
        FROM {$wpdb->prefix}ptpap_revenue
        WHERE YEAR(order_date) = %d
        GROUP BY MONTH(order_date)
    ", $year));
    
    $rev_by_month = array_fill(1, 12, ['revenue' => 0, 'customers' => 0]);
    foreach ($revenue as $r) {
        $rev_by_month[intval($r->month)] = [
            'revenue' => floatval($r->revenue),
            'customers' => intval($r->customers)
        ];
    }
    
    // Expenses by month
    $expenses = $wpdb->get_results($wpdb->prepare("
        SELECT MONTH(expense_date) as month, COALESCE(SUM(amount), 0) as expenses
        FROM {$wpdb->prefix}ptpap_expenses
        WHERE YEAR(expense_date) = %d
        GROUP BY MONTH(expense_date)
    ", $year));
    
    $exp_by_month = array_fill(1, 12, 0);
    foreach ($expenses as $e) {
        $exp_by_month[intval($e->month)] = floatval($e->expenses);
    }
    
    // Combine
    $months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    $data = [];
    for ($m = 1; $m <= 12; $m++) {
        $data[] = [
            'month' => $months[$m - 1],
            'revenue' => $rev_by_month[$m]['revenue'],
            'customers' => $rev_by_month[$m]['customers'],
            'expenses' => $exp_by_month[$m],
            'profit' => $rev_by_month[$m]['revenue'] - $exp_by_month[$m]
        ];
    }
    
    return $data;
}

// =============================================================================
// WOOCOMMERCE SYNC
// =============================================================================

function ptpap_sync_order($order_id, $force = false) {
    global $wpdb;
    
    $order_id = intval($order_id);
    if ($order_id <= 0 || !function_exists('wc_get_order')) return 0;
    
    $order = wc_get_order($order_id);
    if (!$order || !is_object($order)) return 0;
    if (!in_array($order->get_status(), ['completed', 'processing'])) return 0;
    
    $table = $wpdb->prefix . 'ptpap_revenue';
    $fee_pct = floatval(get_option('ptpap_stripe_fee_percent', 2.9)) / 100;
    $fee_fixed = floatval(get_option('ptpap_stripe_fee_fixed', 0.30));
    
    $customer_email = strtolower(sanitize_email($order->get_billing_email()));
    $customer_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()) ?: 'Customer';
    $customer_id = intval($order->get_customer_id());
    
    $date = $order->get_date_completed() ?: $order->get_date_created();
    $order_date = $date ? $date->format('Y-m-d H:i:s') : current_time('mysql');
    $season = ptpap_get_season($order_date);
    
    // Check if new customer
    $is_new = 0;
    if ($customer_email) {
        $prev_orders = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE customer_email = %s AND order_id < %d",
            $customer_email, $order_id
        ));
        $is_new = ($prev_orders == 0) ? 1 : 0;
    }
    
    $items = $order->get_items();
    if (empty($items)) return 0;
    
    $item_count = count($items);
    $synced = 0;
    
    foreach ($items as $item) {
        $product_id = intval($item->get_variation_id()) ?: intval($item->get_product_id());
        if ($product_id <= 0) continue;
        
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE order_id = %d AND product_id = %d LIMIT 1",
            $order_id, $product_id
        ));
        
        if ($exists && !$force) continue;
        if ($exists) $wpdb->delete($table, ['id' => intval($exists)]);
        
        // Get camp mapping
        $camp_id = ptpap_get_product_camp($product_id);
        if (!$camp_id) {
            $camp_id = ptpap_auto_create_camp($product_id, $season);
        }
        
        $amount = floatval($item->get_total());
        $fee = ($amount * $fee_pct) + ($fee_fixed / max(1, $item_count));
        
        $wpdb->insert($table, [
            'camp_id' => $camp_id,
            'order_id' => $order_id,
            'product_id' => $product_id,
            'product_name' => sanitize_text_field(substr($item->get_name(), 0, 255)),
            'customer_id' => $customer_id,
            'customer_name' => sanitize_text_field($customer_name),
            'customer_email' => $customer_email,
            'gross_amount' => round($amount, 2),
            'stripe_fee' => round($fee, 2),
            'net_amount' => round($amount - $fee, 2),
            'player_count' => max(1, intval($item->get_quantity())),
            'order_date' => $order_date,
            'season' => $season,
            'is_new_customer' => $is_new
        ]);
        
        $synced++;
        $is_new = 0;
    }
    
    return $synced;
}

function ptpap_get_product_camp($product_id) {
    global $wpdb;
    $camp_id = $wpdb->get_var($wpdb->prepare(
        "SELECT camp_id FROM {$wpdb->prefix}ptpap_product_map WHERE product_id = %d",
        intval($product_id)
    ));
    return $camp_id ? intval($camp_id) : null;
}

function ptpap_auto_create_camp($product_id, $season = 'summer') {
    global $wpdb;
    
    $name = 'Product #' . intval($product_id);
    if (function_exists('wc_get_product')) {
        $product = wc_get_product($product_id);
        if ($product) {
            $name = $product->get_name();
            if ($product->is_type('variation')) {
                $parent = wc_get_product($product->get_parent_id());
                if ($parent) $name = $parent->get_name();
            }
        }
    }
    
    $name = sanitize_text_field(substr($name, 0, 255));
    
    $existing = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}ptpap_camps WHERE name = %s LIMIT 1",
        $name
    ));
    
    if ($existing) {
        $camp_id = intval($existing);
    } else {
        $camp_id = ptpap_save_camp(['name' => $name, 'season' => $season, 'status' => 'active']);
    }
    
    $wpdb->replace($wpdb->prefix . 'ptpap_product_map', [
        'product_id' => intval($product_id),
        'camp_id' => $camp_id,
        'product_name' => $name,
        'mapped_at' => current_time('mysql')
    ]);
    
    return $camp_id;
}

// WooCommerce hooks
add_action('woocommerce_order_status_completed', 'ptpap_sync_order', 20);
add_action('woocommerce_order_status_processing', 'ptpap_sync_order', 20);
add_action('woocommerce_payment_complete', 'ptpap_sync_order', 20);

// =============================================================================
// ADMIN MENU
// =============================================================================

add_action('admin_menu', function() {
    add_menu_page('PTP Accounting', 'PTP Accounting', 'manage_options', 'ptpap', 'ptpap_page_dashboard', 'dashicons-chart-area', 30);
    add_submenu_page('ptpap', 'Dashboard', 'Dashboard', 'manage_options', 'ptpap', 'ptpap_page_dashboard');
    add_submenu_page('ptpap', 'Camps', 'Camps', 'manage_options', 'ptpap-camps', 'ptpap_page_camps');
    add_submenu_page('ptpap', 'Expenses', 'Expenses', 'manage_options', 'ptpap-expenses', 'ptpap_page_expenses');
    add_submenu_page('ptpap', 'Coaches', 'Coaches', 'manage_options', 'ptpap-coaches', 'ptpap_page_coaches');
    add_submenu_page('ptpap', 'Payroll', 'Payroll', 'manage_options', 'ptpap-payroll', 'ptpap_page_payroll');
    add_submenu_page('ptpap', 'Tax Center', 'Tax Center', 'manage_options', 'ptpap-tax', 'ptpap_page_tax');
    add_submenu_page('ptpap', 'WooCommerce Sync', 'WooCommerce', 'manage_options', 'ptpap-sync', 'ptpap_page_sync');
    add_submenu_page('ptpap', 'Settings', 'Settings', 'manage_options', 'ptpap-settings', 'ptpap_page_settings');
});

// Include admin pages
require_once PTPAP_PATH . 'includes/admin-styles.php';
require_once PTPAP_PATH . 'includes/page-dashboard.php';
require_once PTPAP_PATH . 'includes/page-camps.php';
require_once PTPAP_PATH . 'includes/page-expenses.php';
require_once PTPAP_PATH . 'includes/page-coaches.php';
require_once PTPAP_PATH . 'includes/page-payroll.php';
require_once PTPAP_PATH . 'includes/page-tax.php';
require_once PTPAP_PATH . 'includes/page-sync.php';
require_once PTPAP_PATH . 'includes/page-settings.php';
require_once PTPAP_PATH . 'includes/ajax-handlers.php';
