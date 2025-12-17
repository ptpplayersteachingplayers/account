<?php
/**
 * Settings Page
 */
defined('ABSPATH') || exit;

function ptpap_page_settings() {
    $nonce = wp_create_nonce('ptpap_nonce');
    
    // Handle form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && wp_verify_nonce($_POST['_wpnonce'] ?? '', 'ptpap_settings')) {
        if (!current_user_can('manage_options')) {
            wp_die('Access denied');
        }
        // Stripe settings
        update_option('ptpap_stripe_mode', sanitize_text_field($_POST['stripe_mode'] ?? 'test'));
        update_option('ptpap_stripe_secret_test', sanitize_text_field($_POST['stripe_secret_test'] ?? ''));
        update_option('ptpap_stripe_secret_live', sanitize_text_field($_POST['stripe_secret_live'] ?? ''));
        update_option('ptpap_stripe_fee_percent', floatval($_POST['stripe_fee_percent'] ?? 2.9));
        update_option('ptpap_stripe_fee_fixed', floatval($_POST['stripe_fee_fixed'] ?? 0.30));
        
        // Business info (for 1099)
        update_option('ptpap_business_name', sanitize_text_field($_POST['business_name'] ?? ''));
        update_option('ptpap_business_address', sanitize_text_field($_POST['business_address'] ?? ''));
        update_option('ptpap_business_city', sanitize_text_field($_POST['business_city'] ?? ''));
        update_option('ptpap_business_state', sanitize_text_field($_POST['business_state'] ?? ''));
        update_option('ptpap_business_zip', sanitize_text_field($_POST['business_zip'] ?? ''));
        update_option('ptpap_business_ein', sanitize_text_field($_POST['business_ein'] ?? ''));
        update_option('ptpap_business_phone', sanitize_text_field($_POST['business_phone'] ?? ''));
        
        echo '<div class="ptpap-alert ptpap-alert-success">✅ Settings saved successfully!</div>';
    }
    
    // Check Stripe connection
    $stripe_test_ok = false;
    $stripe_live_ok = false;
    $stripe_balance = null;
    
    if (ptpap_stripe_secret()) {
        $balance = ptpap_stripe_get_balance();
        if (!isset($balance['error'])) {
            if (ptpap_stripe_mode() === 'live') {
                $stripe_live_ok = true;
            } else {
                $stripe_test_ok = true;
            }
            $stripe_balance = $balance['available'];
        }
    }
    ?>
    <div class="wrap ptpap">
        <h1>⚙️ Settings</h1>
        <p class="sub">Configure payment processing, business details, and plugin options</p>
        
        <form method="post">
            <?php wp_nonce_field('ptpap_settings'); ?>
            
            <div class="ptpap-grid ptpap-grid-2" style="gap: 24px;">
                <!-- Stripe Connect Settings -->
                <div class="ptpap-card">
                    <h2>💳 Stripe Connect</h2>
                    <p style="color: #6b7280; font-size: 13px; margin-bottom: 16px;">
                        Connect your Stripe account to pay coaches instantly via Stripe Connect.
                    </p>
                    
                    <!-- Connection Status -->
                    <div style="margin-bottom: 20px; padding: 16px; background: <?php echo ($stripe_test_ok || $stripe_live_ok) ? '#d1fae5' : '#fef3c7'; ?>; border-radius: 8px;">
                        <?php if ($stripe_live_ok): ?>
                            <strong style="color: #065f46;">✅ Live Mode Connected</strong>
                            <div style="font-size: 13px; color: #065f46; margin-top: 4px;">
                                Balance: <?php echo ptpap_money($stripe_balance); ?> available
                            </div>
                        <?php elseif ($stripe_test_ok): ?>
                            <strong style="color: #065f46;">✅ Test Mode Connected</strong>
                            <div style="font-size: 13px; color: #065f46; margin-top: 4px;">
                                Using test API keys. Switch to live for real payments.
                            </div>
                        <?php else: ?>
                            <strong style="color: #92400e;">⚠️ Not Connected</strong>
                            <div style="font-size: 13px; color: #92400e; margin-top: 4px;">
                                Add your Stripe API keys below to enable coach payments.
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="ptpap-form-group">
                        <label>Mode</label>
                        <select name="stripe_mode">
                            <option value="test" <?php selected(get_option('ptpap_stripe_mode'), 'test'); ?>>🧪 Test Mode</option>
                            <option value="live" <?php selected(get_option('ptpap_stripe_mode'), 'live'); ?>>🔴 Live Mode</option>
                        </select>
                        <div class="hint">Use Test Mode for development. Switch to Live for real payments.</div>
                    </div>
                    
                    <div class="ptpap-form-group">
                        <label>Test Secret Key</label>
                        <input type="password" name="stripe_secret_test" value="<?php echo esc_attr(get_option('ptpap_stripe_secret_test')); ?>" placeholder="sk_test_...">
                        <div class="hint">From Stripe Dashboard → Developers → API keys (Test mode)</div>
                    </div>
                    
                    <div class="ptpap-form-group">
                        <label>Live Secret Key</label>
                        <input type="password" name="stripe_secret_live" value="<?php echo esc_attr(get_option('ptpap_stripe_secret_live')); ?>" placeholder="sk_live_...">
                        <div class="hint">⚠️ Keep this secret! Never share your live key.</div>
                    </div>
                    
                    <h3 style="margin-top: 24px; padding-top: 16px; border-top: 1px solid #e5e7eb;">Fee Calculation</h3>
                    <p style="color: #6b7280; font-size: 13px; margin-bottom: 12px;">
                        Configure how Stripe fees are calculated for revenue tracking.
                    </p>
                    
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>Percentage Fee (%)</label>
                            <input type="number" name="stripe_fee_percent" step="0.1" min="0" max="10" value="<?php echo esc_attr(get_option('ptpap_stripe_fee_percent', 2.9)); ?>">
                        </div>
                        <div class="ptpap-form-group">
                            <label>Fixed Fee ($)</label>
                            <input type="number" name="stripe_fee_fixed" step="0.01" min="0" max="1" value="<?php echo esc_attr(get_option('ptpap_stripe_fee_fixed', 0.30)); ?>">
                        </div>
                    </div>
                    <div class="hint">Standard Stripe fees: 2.9% + $0.30 per transaction</div>
                </div>
                
                <!-- Business Information (1099) -->
                <div class="ptpap-card">
                    <h2>🏢 Business Information</h2>
                    <p style="color: #6b7280; font-size: 13px; margin-bottom: 16px;">
                        Required for generating 1099-NEC forms. This appears as the "Payer" on tax documents.
                    </p>
                    
                    <?php
                    $biz_complete = get_option('ptpap_business_name') && get_option('ptpap_business_address') && 
                                   get_option('ptpap_business_city') && get_option('ptpap_business_state') && 
                                   get_option('ptpap_business_zip') && get_option('ptpap_business_ein');
                    ?>
                    
                    <div style="margin-bottom: 20px; padding: 16px; background: <?php echo $biz_complete ? '#d1fae5' : '#fef3c7'; ?>; border-radius: 8px;">
                        <?php if ($biz_complete): ?>
                            <strong style="color: #065f46;">✅ Business Info Complete</strong>
                            <div style="font-size: 13px; color: #065f46; margin-top: 4px;">
                                Ready for 1099 generation
                            </div>
                        <?php else: ?>
                            <strong style="color: #92400e;">⚠️ Incomplete</strong>
                            <div style="font-size: 13px; color: #92400e; margin-top: 4px;">
                                Fill in all fields to generate 1099 forms
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="ptpap-form-group">
                        <label>Business Legal Name *</label>
                        <input type="text" name="business_name" value="<?php echo esc_attr(get_option('ptpap_business_name', 'PTP Soccer Camps')); ?>" placeholder="PTP Soccer Camps LLC">
                    </div>
                    
                    <div class="ptpap-form-group">
                        <label>Street Address *</label>
                        <input type="text" name="business_address" value="<?php echo esc_attr(get_option('ptpap_business_address')); ?>" placeholder="123 Main Street">
                    </div>
                    
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>City *</label>
                            <input type="text" name="business_city" value="<?php echo esc_attr(get_option('ptpap_business_city')); ?>">
                        </div>
                        <div class="ptpap-form-group">
                            <label>State *</label>
                            <select name="business_state">
                                <option value="">Select...</option>
                                <?php
                                $states = ['AL','AK','AZ','AR','CA','CO','CT','DE','FL','GA','HI','ID','IL','IN','IA','KS','KY','LA','ME','MD','MA','MI','MN','MS','MO','MT','NE','NV','NH','NJ','NM','NY','NC','ND','OH','OK','OR','PA','RI','SC','SD','TN','TX','UT','VT','VA','WA','WV','WI','WY','DC'];
                                foreach ($states as $st):
                                ?>
                                <option value="<?php echo $st; ?>" <?php selected(get_option('ptpap_business_state'), $st); ?>><?php echo $st; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="ptpap-form-group">
                            <label>ZIP *</label>
                            <input type="text" name="business_zip" value="<?php echo esc_attr(get_option('ptpap_business_zip')); ?>" maxlength="10">
                        </div>
                    </div>
                    
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>EIN (Tax ID) *</label>
                            <input type="text" name="business_ein" value="<?php echo esc_attr(get_option('ptpap_business_ein')); ?>" placeholder="XX-XXXXXXX" maxlength="10">
                            <div class="hint">Federal Employer Identification Number</div>
                        </div>
                        <div class="ptpap-form-group">
                            <label>Phone</label>
                            <input type="tel" name="business_phone" value="<?php echo esc_attr(get_option('ptpap_business_phone')); ?>">
                        </div>
                    </div>
                </div>
            </div>
            
            <div style="margin-top: 24px;">
                <button type="submit" class="ptpap-btn ptpap-btn-primary ptpap-btn-lg">💾 Save Settings</button>
            </div>
        </form>
        
        <!-- Danger Zone -->
        <div class="ptpap-card" style="margin-top: 40px; border-color: #fecaca;">
            <h2 style="color: #dc2626;">⚠️ Danger Zone</h2>
            
            <div style="display: flex; gap: 24px; flex-wrap: wrap;">
                <div>
                    <h3>Clear Revenue Data</h3>
                    <p style="font-size: 13px; color: #6b7280; margin-bottom: 12px;">
                        Remove all synced revenue data. WooCommerce orders will not be affected.
                    </p>
                    <button id="clear-revenue-btn" class="ptpap-btn ptpap-btn-danger ptpap-btn-sm">Clear Revenue Data</button>
                </div>
                
                <div>
                    <h3>Reset Product Mappings</h3>
                    <p style="font-size: 13px; color: #6b7280; margin-bottom: 12px;">
                        Remove all product-to-camp mappings. They will be recreated on next sync.
                    </p>
                    <button id="clear-mappings-btn" class="ptpap-btn ptpap-btn-danger ptpap-btn-sm">Clear Mappings</button>
                </div>
            </div>
        </div>
        
        <!-- Plugin Info -->
        <div class="ptpap-card" style="margin-top: 24px; background: #f9fafb;">
            <h2>ℹ️ Plugin Information</h2>
            <table style="font-size: 13px;">
                <tr>
                    <td style="padding: 8px 16px 8px 0; color: #6b7280;">Version:</td>
                    <td style="padding: 8px 0;"><strong><?php echo PTPAP_VERSION; ?></strong></td>
                </tr>
                <tr>
                    <td style="padding: 8px 16px 8px 0; color: #6b7280;">WooCommerce:</td>
                    <td style="padding: 8px 0;">
                        <?php if (ptpap_woo()): ?>
                            <span class="ptpap-badge ptpap-badge-green">Active</span>
                        <?php else: ?>
                            <span class="ptpap-badge ptpap-badge-red">Not Found</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 8px 16px 8px 0; color: #6b7280;">Stripe Mode:</td>
                    <td style="padding: 8px 0;">
                        <span class="ptpap-badge ptpap-badge-<?php echo ptpap_stripe_mode() === 'live' ? 'red' : 'blue'; ?>">
                            <?php echo ucfirst(ptpap_stripe_mode()); ?>
                        </span>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 8px 16px 8px 0; color: #6b7280;">PHP Version:</td>
                    <td style="padding: 8px 0;"><?php echo PHP_VERSION; ?></td>
                </tr>
            </table>
        </div>
    </div>
    
    <script>
    jQuery(function($) {
        var nonce = '<?php echo $nonce; ?>';
        
        $('#clear-revenue-btn').click(function() {
            if (!confirm('⚠️ This will delete ALL synced revenue data. This cannot be undone!\n\nAre you sure?')) return;
            var confirmText = prompt('Type DELETE to confirm:');
            if (confirmText !== 'DELETE') {
                alert('Deletion cancelled. You must type DELETE exactly.');
                return;
            }

            var btn = $(this);
            btn.prop('disabled', true).text('Clearing...');

            $.post(ajaxurl, {
                action: 'ptpap_clear_revenue',
                nonce: nonce
            }, function(r) {
                alert(r.success ? 'Revenue data cleared.' : 'Error: ' + (r.data || 'Unknown'));
                location.reload();
            });
        });
        
        $('#clear-mappings-btn').click(function() {
            if (!confirm('Clear all product-to-camp mappings?')) return;
            
            var btn = $(this);
            btn.prop('disabled', true).text('Clearing...');
            
            $.post(ajaxurl, {
                action: 'ptpap_clear_mappings',
                nonce: nonce
            }, function(r) {
                alert(r.success ? 'Mappings cleared.' : 'Error: ' + (r.data || 'Unknown'));
                location.reload();
            });
        });
    });
    </script>
    <?php
}
