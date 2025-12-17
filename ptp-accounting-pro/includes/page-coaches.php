<?php
/**
 * Coaches Management Page
 */
defined('ABSPATH') || exit;

function ptpap_page_coaches() {
    global $wpdb;
    $nonce = wp_create_nonce('ptpap_nonce');
    
    // Handle Stripe return - verify admin has permission and coach exists
    if (isset($_GET['action']) && $_GET['action'] === 'stripe_return' && isset($_GET['coach_id'])) {
        if (current_user_can('manage_options')) {
            $coach_id = intval($_GET['coach_id']);
            $coach = ptpap_get_coach($coach_id);
            if ($coach && $coach->stripe_account_id) {
                ptpap_stripe_sync_account($coach_id);
                echo '<div class="ptpap-alert ptpap-alert-success">✅ Payment setup updated! Refreshing coach status...</div>';
            } else {
                echo '<div class="ptpap-alert ptpap-alert-warning">⚠️ Coach not found or no Stripe account linked.</div>';
            }
        }
    }

    // Handle Stripe refresh (when user needs to restart onboarding)
    if (isset($_GET['action']) && $_GET['action'] === 'stripe_refresh' && isset($_GET['coach_id'])) {
        if (current_user_can('manage_options')) {
            $coach_id = intval($_GET['coach_id']);
            echo '<div class="ptpap-alert ptpap-alert-info">ℹ️ Stripe onboarding needs to be restarted. Click "Resume Setup" to continue.</div>';
        }
    }
    
    // Handle form submissions
    $message = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && wp_verify_nonce($_POST['_wpnonce'] ?? '', 'ptpap_coach')) {
        if (!current_user_can('manage_options')) {
            wp_die('Access denied');
        }
        if (!empty($_POST['action_type'])) {
            switch ($_POST['action_type']) {
                case 'add_coach':
                    $coach_id = ptpap_save_coach($_POST);
                    $message = '<div class="ptpap-alert ptpap-alert-success">✅ Coach added successfully!</div>';
                    break;
                    
                case 'edit_coach':
                    ptpap_save_coach($_POST);
                    $message = '<div class="ptpap-alert ptpap-alert-success">✅ Coach updated!</div>';
                    break;
                    
                case 'collect_w9':
                    $wpdb->update($wpdb->prefix . 'ptpap_coaches', [
                        'w9_collected' => 1,
                        'w9_collected_date' => date('Y-m-d')
                    ], ['id' => intval($_POST['coach_id'])]);
                    $message = '<div class="ptpap-alert ptpap-alert-success">✅ W-9 marked as collected!</div>';
                    break;
            }
        }
    }
    
    // Get view mode
    $view = $_GET['view'] ?? 'list';
    $edit_id = intval($_GET['edit'] ?? 0);
    
    // Get coaches
    $coaches = ptpap_get_coaches();
    
    // Stats
    $total_coaches = count($coaches);
    $active_coaches = count(array_filter($coaches, fn($c) => $c->status === 'active'));
    $stripe_ready = count(array_filter($coaches, fn($c) => $c->stripe_payouts_enabled));
    $w9_collected = count(array_filter($coaches, fn($c) => $c->w9_collected));
    
    ?>
    <div class="wrap ptpap">
        <h1>👨‍🏫 Coach Management</h1>
        <p class="sub">Manage coaches, payments, and tax information</p>
        
        <?php echo $message; ?>
        
        <!-- Stats Row -->
        <div class="ptpap-grid ptpap-grid-4" style="margin-bottom: 24px;">
            <div class="ptpap-kpi">
                <div class="ptpap-kpi-label">Total Coaches</div>
                <div class="ptpap-kpi-value"><?php echo $total_coaches; ?></div>
            </div>
            <div class="ptpap-kpi green">
                <div class="ptpap-kpi-label">Active</div>
                <div class="ptpap-kpi-value"><?php echo $active_coaches; ?></div>
            </div>
            <div class="ptpap-kpi <?php echo $stripe_ready < $active_coaches ? 'yellow' : 'green'; ?>">
                <div class="ptpap-kpi-label">Payment Ready</div>
                <div class="ptpap-kpi-value"><?php echo $stripe_ready; ?>/<?php echo $active_coaches; ?></div>
                <div class="ptpap-kpi-sub">Stripe connected</div>
            </div>
            <div class="ptpap-kpi <?php echo $w9_collected < $active_coaches ? 'yellow' : 'green'; ?>">
                <div class="ptpap-kpi-label">W-9 Collected</div>
                <div class="ptpap-kpi-value"><?php echo $w9_collected; ?>/<?php echo $total_coaches; ?></div>
                <div class="ptpap-kpi-sub">For tax reporting</div>
            </div>
        </div>
        
        <?php if ($view === 'add' || $edit_id > 0): ?>
            <?php 
            $coach = $edit_id > 0 ? ptpap_get_coach($edit_id) : null;
            $is_edit = !empty($coach);
            ?>
            <!-- Add/Edit Form -->
            <div class="ptpap-card" style="max-width: 800px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <h2 style="margin: 0;"><?php echo $is_edit ? '✏️ Edit Coach' : '➕ Add New Coach'; ?></h2>
                    <a href="<?php echo admin_url('admin.php?page=ptpap-coaches'); ?>" class="ptpap-btn ptpap-btn-outline ptpap-btn-sm">← Back to List</a>
                </div>
                
                <form method="post">
                    <?php wp_nonce_field('ptpap_coach'); ?>
                    <input type="hidden" name="action_type" value="<?php echo $is_edit ? 'edit_coach' : 'add_coach'; ?>">
                    <?php if ($is_edit): ?><input type="hidden" name="id" value="<?php echo $coach->id; ?>"><?php endif; ?>
                    
                    <h3 style="margin-top: 0; padding-bottom: 8px; border-bottom: 1px solid #e5e7eb;">Basic Information</h3>
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>First Name *</label>
                            <input type="text" name="first_name" value="<?php echo esc_attr($coach->first_name ?? ''); ?>" required>
                        </div>
                        <div class="ptpap-form-group">
                            <label>Last Name *</label>
                            <input type="text" name="last_name" value="<?php echo esc_attr($coach->last_name ?? ''); ?>" required>
                        </div>
                    </div>
                    
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>Email *</label>
                            <input type="email" name="email" value="<?php echo esc_attr($coach->email ?? ''); ?>" required>
                        </div>
                        <div class="ptpap-form-group">
                            <label>Phone</label>
                            <input type="tel" name="phone" value="<?php echo esc_attr($coach->phone ?? ''); ?>">
                        </div>
                    </div>
                    
                    <h3 style="margin-top: 24px; padding-bottom: 8px; border-bottom: 1px solid #e5e7eb;">Mailing Address (Required for 1099)</h3>
                    <div class="ptpap-form-group">
                        <label>Street Address *</label>
                        <input type="text" name="address_line1" value="<?php echo esc_attr($coach->address_line1 ?? ''); ?>" placeholder="123 Main Street">
                    </div>
                    <div class="ptpap-form-group">
                        <label>Apt/Suite/Unit</label>
                        <input type="text" name="address_line2" value="<?php echo esc_attr($coach->address_line2 ?? ''); ?>">
                    </div>
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>City *</label>
                            <input type="text" name="city" value="<?php echo esc_attr($coach->city ?? ''); ?>">
                        </div>
                        <div class="ptpap-form-group">
                            <label>State *</label>
                            <select name="state">
                                <option value="">Select...</option>
                                <?php
                                $states = ['AL','AK','AZ','AR','CA','CO','CT','DE','FL','GA','HI','ID','IL','IN','IA','KS','KY','LA','ME','MD','MA','MI','MN','MS','MO','MT','NE','NV','NH','NJ','NM','NY','NC','ND','OH','OK','OR','PA','RI','SC','SD','TN','TX','UT','VT','VA','WA','WV','WI','WY','DC'];
                                foreach ($states as $st):
                                ?>
                                <option value="<?php echo $st; ?>" <?php selected($coach->state ?? '', $st); ?>><?php echo $st; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="ptpap-form-group">
                            <label>ZIP Code *</label>
                            <input type="text" name="zip" value="<?php echo esc_attr($coach->zip ?? ''); ?>" pattern="[0-9]{5}(-[0-9]{4})?" maxlength="10">
                        </div>
                    </div>
                    
                    <h3 style="margin-top: 24px; padding-bottom: 8px; border-bottom: 1px solid #e5e7eb;">Payment Settings</h3>
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>Hourly Rate ($)</label>
                            <input type="number" name="rate" step="0.50" min="0" value="<?php echo esc_attr($coach->rate ?? 25); ?>">
                        </div>
                        <div class="ptpap-form-group">
                            <label>Rate Type</label>
                            <select name="rate_type">
                                <option value="hourly" <?php selected($coach->rate_type ?? '', 'hourly'); ?>>Per Hour</option>
                                <option value="flat" <?php selected($coach->rate_type ?? '', 'flat'); ?>>Flat per Session</option>
                                <option value="per_player" <?php selected($coach->rate_type ?? '', 'per_player'); ?>>Per Player</option>
                            </select>
                        </div>
                        <div class="ptpap-form-group">
                            <label>Status</label>
                            <select name="status">
                                <option value="invited" <?php selected($coach->status ?? '', 'invited'); ?>>Invited</option>
                                <option value="pending" <?php selected($coach->status ?? '', 'pending'); ?>>Pending</option>
                                <option value="active" <?php selected($coach->status ?? '', 'active'); ?>>Active</option>
                                <option value="inactive" <?php selected($coach->status ?? '', 'inactive'); ?>>Inactive</option>
                            </select>
                        </div>
                    </div>
                    
                    <?php if ($is_edit): ?>
                    <h3 style="margin-top: 24px; padding-bottom: 8px; border-bottom: 1px solid #e5e7eb;">Tax Information</h3>
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>SSN Last 4 Digits (for verification)</label>
                            <input type="text" name="ssn_last4" value="<?php echo esc_attr($coach->ssn_last4 ?? ''); ?>" maxlength="4" pattern="[0-9]{4}" placeholder="1234">
                            <div class="hint">Store only for verification. Full SSN should be on W-9.</div>
                        </div>
                        <div class="ptpap-form-group">
                            <label>W-9 Status</label>
                            <div style="padding-top: 8px;">
                                <?php if ($coach->w9_collected): ?>
                                    <span class="ptpap-badge ptpap-badge-green">✓ Collected <?php echo $coach->w9_collected_date ? date('M j, Y', strtotime($coach->w9_collected_date)) : ''; ?></span>
                                <?php else: ?>
                                    <span class="ptpap-badge ptpap-badge-yellow">Not Collected</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <div class="ptpap-form-group">
                        <label>Notes</label>
                        <textarea name="notes" rows="3"><?php echo esc_textarea($coach->notes ?? ''); ?></textarea>
                    </div>
                    
                    <div style="display: flex; gap: 12px; margin-top: 24px;">
                        <button type="submit" class="ptpap-btn ptpap-btn-primary">💾 <?php echo $is_edit ? 'Update Coach' : 'Add Coach'; ?></button>
                        <a href="<?php echo admin_url('admin.php?page=ptpap-coaches'); ?>" class="ptpap-btn ptpap-btn-outline">Cancel</a>
                    </div>
                </form>
            </div>
            
        <?php else: ?>
            <!-- Coach List -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <a href="<?php echo admin_url('admin.php?page=ptpap-coaches&view=add'); ?>" class="ptpap-btn ptpap-btn-primary">➕ Add Coach</a>
            </div>
            
            <div class="ptpap-card">
                <?php if ($coaches): ?>
                <table class="ptpap-table">
                    <thead>
                        <tr>
                            <th>Coach</th>
                            <th>Contact</th>
                            <th>Rate</th>
                            <th>Status</th>
                            <th>Payment Setup</th>
                            <th>Tax Info</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($coaches as $c): 
                            // Get YTD earnings
                            $ytd = $wpdb->get_var($wpdb->prepare(
                                "SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}ptpap_payouts WHERE coach_id = %d AND tax_year = %d AND status = 'completed'",
                                $c->id, date('Y')
                            ));
                        ?>
                        <tr>
                            <td>
                                <div class="ptpap-coach-card">
                                    <div class="ptpap-coach-avatar">
                                        <?php echo strtoupper(substr($c->first_name, 0, 1) . substr($c->last_name, 0, 1)); ?>
                                    </div>
                                    <div class="ptpap-coach-info">
                                        <div class="name"><?php echo esc_html(ptpap_get_coach_full_name($c)); ?></div>
                                        <div class="email"><?php echo esc_html($c->email); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($c->phone): ?>
                                    <div style="font-size: 13px;"><?php echo esc_html($c->phone); ?></div>
                                <?php endif; ?>
                                <?php if ($c->city && $c->state): ?>
                                    <div style="font-size: 12px; color: #6b7280;"><?php echo esc_html($c->city . ', ' . $c->state); ?></div>
                                <?php elseif (!$c->address_line1): ?>
                                    <span class="ptpap-badge ptpap-badge-yellow" style="font-size: 10px;">No address</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?php echo ptpap_money($c->rate); ?></strong>
                                <div style="font-size: 11px; color: #6b7280;">/<?php echo $c->rate_type === 'hourly' ? 'hour' : ($c->rate_type === 'flat' ? 'session' : 'player'); ?></div>
                            </td>
                            <td>
                                <?php
                                $status_badges = [
                                    'active' => 'green',
                                    'pending' => 'yellow',
                                    'invited' => 'blue',
                                    'inactive' => 'gray'
                                ];
                                ?>
                                <span class="ptpap-badge ptpap-badge-<?php echo $status_badges[$c->status] ?? 'gray'; ?>">
                                    <?php echo ucfirst($c->status); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($c->stripe_payouts_enabled): ?>
                                    <span class="ptpap-badge ptpap-badge-green">✓ Stripe Ready</span>
                                <?php elseif ($c->stripe_account_id): ?>
                                    <span class="ptpap-badge ptpap-badge-yellow">Setup Incomplete</span>
                                    <button class="stripe-onboard-btn ptpap-btn ptpap-btn-sm ptpap-btn-warning" data-id="<?php echo $c->id; ?>" style="margin-top: 4px;">
                                        Resume Setup
                                    </button>
                                <?php else: ?>
                                    <button class="stripe-onboard-btn ptpap-btn ptpap-btn-sm ptpap-btn-primary" data-id="<?php echo $c->id; ?>">
                                        Setup Stripe
                                    </button>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($c->w9_collected): ?>
                                    <span class="ptpap-badge ptpap-badge-green">✓ W-9</span>
                                <?php else: ?>
                                    <form method="post" style="display: inline;">
                                        <?php wp_nonce_field('ptpap_coach'); ?>
                                        <input type="hidden" name="action_type" value="collect_w9">
                                        <input type="hidden" name="coach_id" value="<?php echo $c->id; ?>">
                                        <button type="submit" class="ptpap-btn ptpap-btn-sm ptpap-btn-outline" onclick="return confirm('Mark W-9 as collected?')">
                                            Mark W-9 ✓
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($ytd >= 600): ?>
                                    <div style="margin-top: 4px;">
                                        <span class="ptpap-badge ptpap-badge-purple">1099: <?php echo ptpap_money($ytd); ?></span>
                                    </div>
                                <?php elseif ($ytd > 0): ?>
                                    <div style="font-size: 11px; color: #6b7280; margin-top: 4px;">
                                        YTD: <?php echo ptpap_money($ytd); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right;">
                                <a href="<?php echo admin_url('admin.php?page=ptpap-coaches&edit=' . $c->id); ?>" class="ptpap-btn ptpap-btn-sm ptpap-btn-outline">Edit</a>
                                <?php if ($c->stripe_payouts_enabled): ?>
                                    <button class="stripe-login-btn ptpap-btn ptpap-btn-sm ptpap-btn-outline" data-id="<?php echo $c->id; ?>" title="Open Stripe Dashboard">
                                        💳
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="ptpap-empty">
                    <p>No coaches yet. Add your first coach to get started!</p>
                    <a href="<?php echo admin_url('admin.php?page=ptpap-coaches&view=add'); ?>" class="ptpap-btn ptpap-btn-primary">➕ Add Coach</a>
                </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
    jQuery(function($) {
        var nonce = '<?php echo $nonce; ?>';
        
        // Stripe Onboarding
        $('.stripe-onboard-btn').click(function() {
            var btn = $(this);
            var coachId = btn.data('id');
            btn.prop('disabled', true).text('Loading...');
            
            $.post(ajaxurl, {
                action: 'ptpap_stripe_onboard',
                nonce: nonce,
                coach_id: coachId
            }, function(r) {
                if (r.success && r.data.url) {
                    window.location.href = r.data.url;
                } else {
                    alert('Error: ' + (r.data || 'Could not create onboarding link'));
                    btn.prop('disabled', false).text('Setup Stripe');
                }
            }).fail(function() {
                alert('Network error. Please try again.');
                btn.prop('disabled', false).text('Setup Stripe');
            });
        });
        
        // Stripe Login Link
        $('.stripe-login-btn').click(function() {
            var btn = $(this);
            var coachId = btn.data('id');
            btn.prop('disabled', true);
            
            $.post(ajaxurl, {
                action: 'ptpap_stripe_login',
                nonce: nonce,
                coach_id: coachId
            }, function(r) {
                if (r.success && r.data.url) {
                    window.open(r.data.url, '_blank');
                } else {
                    alert('Error: ' + (r.data || 'Could not get login link'));
                }
                btn.prop('disabled', false);
            }).fail(function() {
                btn.prop('disabled', false);
            });
        });
    });
    </script>
    <?php
}
