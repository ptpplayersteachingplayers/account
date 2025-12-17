<?php
/**
 * WooCommerce Sync Page
 */
defined('ABSPATH') || exit;

function ptpap_page_sync() {
    global $wpdb;
    $nonce = wp_create_nonce('ptpap_nonce');
    
    $woo_active = ptpap_woo();
    $total_orders = $woo_active ? count(wc_get_orders(['status' => ['completed', 'processing'], 'limit' => -1, 'return' => 'ids'])) : 0;
    $synced_orders = $wpdb->get_var("SELECT COUNT(DISTINCT order_id) FROM {$wpdb->prefix}ptpap_revenue");
    $new_customers = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ptpap_revenue WHERE is_new_customer = 1");
    $total_revenue = $wpdb->get_var("SELECT COALESCE(SUM(gross_amount), 0) FROM {$wpdb->prefix}ptpap_revenue");
    $unsynced = max(0, $total_orders - $synced_orders);
    
    // Recent synced orders
    $recent = $wpdb->get_results("
        SELECT r.*, c.name as camp_name
        FROM {$wpdb->prefix}ptpap_revenue r
        LEFT JOIN {$wpdb->prefix}ptpap_camps c ON c.id = r.camp_id
        ORDER BY r.order_date DESC
        LIMIT 20
    ");
    
    // Product mappings
    $mappings = $wpdb->get_results("
        SELECT pm.*, c.name as camp_name
        FROM {$wpdb->prefix}ptpap_product_map pm
        LEFT JOIN {$wpdb->prefix}ptpap_camps c ON c.id = pm.camp_id
        ORDER BY pm.mapped_at DESC
        LIMIT 20
    ");
    ?>
    <div class="wrap ptpap">
        <h1>🔄 WooCommerce Sync</h1>
        <p class="sub">Import orders from WooCommerce into the accounting system</p>
        
        <?php if (!$woo_active): ?>
        <div class="ptpap-alert ptpap-alert-error">
            ⚠️ <strong>WooCommerce not detected.</strong> Please install and activate WooCommerce to sync orders.
        </div>
        <?php endif; ?>
        
        <?php if ($unsynced > 0): ?>
        <div class="ptpap-alert ptpap-alert-warning">
            ⚠️ <strong><?php echo $unsynced; ?> orders need syncing.</strong> Click "Sync New Orders" below to import them.
        </div>
        <?php endif; ?>
        
        <!-- Stats -->
        <div class="ptpap-grid ptpap-grid-5" style="margin-bottom: 24px;">
            <div class="ptpap-kpi">
                <div class="ptpap-kpi-label">WooCommerce Orders</div>
                <div class="ptpap-kpi-value"><?php echo number_format($total_orders); ?></div>
            </div>
            <div class="ptpap-kpi green">
                <div class="ptpap-kpi-label">Synced</div>
                <div class="ptpap-kpi-value"><?php echo number_format($synced_orders); ?></div>
            </div>
            <div class="ptpap-kpi <?php echo $unsynced > 0 ? 'yellow' : 'green'; ?>">
                <div class="ptpap-kpi-label">Pending Sync</div>
                <div class="ptpap-kpi-value"><?php echo number_format($unsynced); ?></div>
            </div>
            <div class="ptpap-kpi purple">
                <div class="ptpap-kpi-label">New Customers</div>
                <div class="ptpap-kpi-value"><?php echo number_format($new_customers); ?></div>
                <div class="ptpap-kpi-sub">First-time buyers</div>
            </div>
            <div class="ptpap-kpi green">
                <div class="ptpap-kpi-label">Total Revenue</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($total_revenue); ?></div>
            </div>
        </div>
        
        <div class="ptpap-grid ptpap-grid-2" style="margin-bottom: 24px;">
            <!-- Sync Controls -->
            <div class="ptpap-card">
                <h2>📥 Sync Orders</h2>
                <p style="color: #6b7280; font-size: 13px; margin-bottom: 16px;">
                    Import completed and processing orders from WooCommerce. Orders are automatically synced when completed, but you can manually sync here.
                </p>
                
                <div id="sync-status" style="margin-bottom: 16px; display: none;">
                    <div class="ptpap-progress">
                        <div id="sync-progress" class="ptpap-progress-bar" style="width: 0%;"></div>
                    </div>
                    <p id="sync-text" style="margin-top: 8px; font-size: 13px; color: #6b7280;">Starting...</p>
                </div>
                
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button id="sync-btn" class="ptpap-btn ptpap-btn-primary" <?php echo !$woo_active ? 'disabled' : ''; ?>>
                        🔄 Sync New Orders
                    </button>
                    <button id="force-sync-btn" class="ptpap-btn ptpap-btn-outline" <?php echo !$woo_active ? 'disabled' : ''; ?>>
                        Force Re-sync All
                    </button>
                </div>
            </div>
            
            <!-- Customer Detection -->
            <div class="ptpap-card">
                <h2>👥 New Customer Detection</h2>
                <p style="color: #6b7280; font-size: 13px; margin-bottom: 16px;">
                    Recalculate which customers are first-time buyers. This is required for accurate CAC (Customer Acquisition Cost) calculations.
                </p>
                
                <div id="recalc-status" style="margin-bottom: 16px; display: none;">
                    <p id="recalc-text" style="font-size: 13px; color: #6b7280;">Processing...</p>
                </div>
                
                <button id="recalc-btn" class="ptpap-btn ptpap-btn-success">🔢 Recalculate New Customers</button>
                
                <?php if ($new_customers == 0 && $synced_orders > 0): ?>
                <p style="margin-top: 12px; padding: 12px; background: #fef3c7; border-radius: 8px; font-size: 12px; color: #92400e;">
                    ⚠️ You have synced orders but 0 new customers detected. Click the button above to fix this.
                </p>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Recent Orders -->
        <div class="ptpap-card" style="margin-bottom: 24px;">
            <h2>📋 Recently Synced Orders</h2>
            
            <?php if ($recent): ?>
            <table class="ptpap-table">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Product</th>
                        <th>Camp</th>
                        <th style="text-align: right;">Amount</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent as $r): ?>
                    <tr>
                        <td>
                            <a href="<?php echo admin_url('post.php?post=' . $r->order_id . '&action=edit'); ?>" target="_blank">
                                #<?php echo $r->order_id; ?>
                            </a>
                        </td>
                        <td>
                            <?php echo date('M j, Y', strtotime($r->order_date)); ?>
                            <div style="font-size: 10px; color: #6b7280;"><?php echo date('g:ia', strtotime($r->order_date)); ?></div>
                        </td>
                        <td>
                            <strong><?php echo esc_html($r->customer_name); ?></strong>
                            <div style="font-size: 11px; color: #6b7280;"><?php echo esc_html($r->customer_email); ?></div>
                        </td>
                        <td style="max-width: 200px;">
                            <div style="font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                <?php echo esc_html($r->product_name); ?>
                            </div>
                            <?php if ($r->player_count > 1): ?>
                                <span class="ptpap-badge ptpap-badge-blue" style="font-size: 10px;"><?php echo $r->player_count; ?> players</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($r->camp_name): ?>
                                <span style="font-size: 12px;"><?php echo esc_html($r->camp_name); ?></span>
                            <?php else: ?>
                                <span style="color: #9ca3af; font-size: 12px;">Auto-mapped</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right;">
                            <strong><?php echo ptpap_money($r->gross_amount, 2); ?></strong>
                            <div style="font-size: 10px; color: #6b7280;">
                                Net: <?php echo ptpap_money($r->net_amount, 2); ?>
                            </div>
                        </td>
                        <td>
                            <?php if ($r->is_new_customer): ?>
                                <span class="ptpap-badge ptpap-badge-green">New</span>
                            <?php else: ?>
                                <span class="ptpap-badge ptpap-badge-gray">Return</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="ptpap-empty">No orders synced yet. Click "Sync New Orders" to get started.</div>
            <?php endif; ?>
        </div>
        
        <!-- Product Mappings -->
        <div class="ptpap-card">
            <h2>🔗 Product → Camp Mappings</h2>
            <p style="color: #6b7280; font-size: 13px; margin-bottom: 16px;">
                Products are automatically mapped to camps based on their names. You can also manually map products to specific camps.
            </p>
            
            <?php if ($mappings): ?>
            <table class="ptpap-table">
                <thead>
                    <tr>
                        <th>Product ID</th>
                        <th>Product Name</th>
                        <th>Mapped Camp</th>
                        <th>Mapped Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mappings as $m): ?>
                    <tr>
                        <td><?php echo $m->product_id; ?></td>
                        <td><?php echo esc_html($m->product_name); ?></td>
                        <td>
                            <?php if ($m->camp_name): ?>
                                <span class="ptpap-badge ptpap-badge-blue"><?php echo esc_html($m->camp_name); ?></span>
                            <?php else: ?>
                                <span class="ptpap-badge ptpap-badge-gray">Camp #<?php echo $m->camp_id; ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $m->mapped_at ? date('M j, Y', strtotime($m->mapped_at)) : '—'; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="ptpap-empty">No product mappings yet. They will be created when orders are synced.</div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
    jQuery(function($) {
        var nonce = '<?php echo $nonce; ?>';
        
        function runSync(force) {
            $('#sync-btn, #force-sync-btn').prop('disabled', true);
            $('#sync-status').show();
            
            function doSync(offset) {
                $.post(ajaxurl, {
                    action: 'ptpap_sync_all',
                    nonce: nonce,
                    offset: offset,
                    force: force ? 1 : 0
                }, function(r) {
                    if (r.success) {
                        var pct = r.data.total > 0 ? Math.round((r.data.processed / r.data.total) * 100) : 100;
                        $('#sync-progress').css('width', pct + '%');
                        $('#sync-text').text('Processed ' + r.data.processed + ' of ' + r.data.total + ' orders...');
                        
                        if (r.data.has_more) {
                            doSync(r.data.next_offset);
                        } else {
                            $('#sync-text').html('<span style="color: #10b981;">✅ Complete! Synced ' + r.data.synced + ' items. Reloading...</span>');
                            setTimeout(function() { location.reload(); }, 1500);
                        }
                    } else {
                        $('#sync-text').html('<span style="color: #ef4444;">❌ Error: ' + (r.data || 'Unknown error') + '</span>');
                        $('#sync-btn, #force-sync-btn').prop('disabled', false);
                    }
                }).fail(function() {
                    $('#sync-text').html('<span style="color: #ef4444;">❌ Network error</span>');
                    $('#sync-btn, #force-sync-btn').prop('disabled', false);
                });
            }
            
            doSync(0);
        }
        
        $('#sync-btn').click(function() { runSync(false); });
        $('#force-sync-btn').click(function() { 
            if (confirm('Re-sync all orders? This may take a while for large stores.')) {
                runSync(true); 
            }
        });
        
        $('#recalc-btn').click(function() {
            var btn = $(this);
            btn.prop('disabled', true);
            $('#recalc-status').show();
            $('#recalc-text').text('Analyzing customer orders...');
            
            $.post(ajaxurl, {
                action: 'ptpap_recalc_new_customers',
                nonce: nonce
            }, function(r) {
                if (r.success) {
                    $('#recalc-text').html('<span style="color: #10b981;">✅ ' + r.data.message + '</span>');
                    setTimeout(function() { location.reload(); }, 1500);
                } else {
                    $('#recalc-text').html('<span style="color: #ef4444;">❌ ' + (r.data || 'Error') + '</span>');
                    btn.prop('disabled', false);
                }
            }).fail(function() {
                $('#recalc-text').html('<span style="color: #ef4444;">❌ Network error</span>');
                btn.prop('disabled', false);
            });
        });
    });
    </script>
    <?php
}
