<?php
/**
 * Payroll Page - Process Coach Payments
 */
defined('ABSPATH') || exit;

function ptpap_page_payroll() {
    global $wpdb;
    $nonce = wp_create_nonce('ptpap_nonce');
    $year = intval($_GET['year'] ?? date('Y'));
    
    // Get Stripe balance
    $stripe_balance = ptpap_stripe_get_balance();
    
    // Get pending assignments (completed but not paid)
    $pending = ptpap_get_assignments(['status' => ['completed', 'approved']]);
    
    // Group pending by coach
    $pending_by_coach = [];
    foreach ($pending as $a) {
        if (!isset($pending_by_coach[$a->coach_id])) {
            $pending_by_coach[$a->coach_id] = [
                'coach' => ptpap_get_coach($a->coach_id),
                'assignments' => [],
                'total' => 0
            ];
        }
        $pending_by_coach[$a->coach_id]['assignments'][] = $a;
        $pending_by_coach[$a->coach_id]['total'] += $a->total_pay;
    }
    
    $pending_total = array_sum(array_column($pending, 'total_pay'));
    
    // Get recent payouts
    $recent_payouts = $wpdb->get_results($wpdb->prepare("
        SELECT p.*, c.first_name, c.last_name, c.email
        FROM {$wpdb->prefix}ptpap_payouts p
        LEFT JOIN {$wpdb->prefix}ptpap_coaches c ON c.id = p.coach_id
        WHERE YEAR(p.created_at) = %d
        ORDER BY p.created_at DESC
        LIMIT 25
    ", $year));
    
    // Stats
    $stats = $wpdb->get_row($wpdb->prepare("
        SELECT 
            COUNT(CASE WHEN status = 'completed' THEN 1 END) as paid_count,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) as paid_amount,
            COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_count,
            COUNT(DISTINCT coach_id) as unique_coaches
        FROM {$wpdb->prefix}ptpap_payouts
        WHERE tax_year = %d
    ", $year));
    ?>
    <div class="wrap ptpap">
        <h1>💳 Coach Payroll</h1>
        <p class="sub">Review and process coach payments</p>
        
        <!-- Stats Row -->
        <div class="ptpap-grid ptpap-grid-5" style="margin-bottom: 24px;">
            <div class="ptpap-kpi yellow">
                <div class="ptpap-kpi-label">Pending Payments</div>
                <div class="ptpap-kpi-value"><?php echo count($pending_by_coach); ?></div>
                <div class="ptpap-kpi-sub">coaches to pay</div>
            </div>
            <div class="ptpap-kpi yellow">
                <div class="ptpap-kpi-label">Pending Amount</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($pending_total); ?></div>
            </div>
            <div class="ptpap-kpi green">
                <div class="ptpap-kpi-label">Paid This Year</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($stats->paid_amount ?? 0); ?></div>
                <div class="ptpap-kpi-sub"><?php echo intval($stats->paid_count); ?> payments</div>
            </div>
            <div class="ptpap-kpi">
                <div class="ptpap-kpi-label">Coaches Paid</div>
                <div class="ptpap-kpi-value"><?php echo intval($stats->unique_coaches); ?></div>
            </div>
            <div class="ptpap-kpi <?php echo ($stripe_balance['available'] ?? 0) >= $pending_total ? 'green' : 'red'; ?>">
                <div class="ptpap-kpi-label">Stripe Balance</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($stripe_balance['available'] ?? 0); ?></div>
                <div class="ptpap-kpi-sub">Available</div>
            </div>
        </div>
        
        <?php if (($stripe_balance['available'] ?? 0) < $pending_total && $pending_total > 0): ?>
        <div class="ptpap-alert ptpap-alert-warning">
            ⚠️ <strong>Low Balance:</strong> Your Stripe balance (<?php echo ptpap_money($stripe_balance['available'] ?? 0); ?>) is less than pending payments (<?php echo ptpap_money($pending_total); ?>). 
            Ensure your balance is funded before processing payments.
        </div>
        <?php endif; ?>
        
        <!-- Pending Payments -->
        <div class="ptpap-card" style="margin-bottom: 24px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h2 style="margin: 0;">⏳ Pending Payments</h2>
                <?php if ($pending_by_coach): ?>
                <div style="display: flex; gap: 8px;">
                    <button id="pay-selected-btn" class="ptpap-btn ptpap-btn-primary" disabled>
                        💰 Pay Selected
                    </button>
                    <button id="pay-all-btn" class="ptpap-btn ptpap-btn-success">
                        💰 Pay All (<?php echo ptpap_money($pending_total); ?>)
                    </button>
                </div>
                <?php endif; ?>
            </div>
            
            <?php if ($pending_by_coach): ?>
            <table class="ptpap-table">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="select-all"></th>
                        <th>Coach</th>
                        <th>Sessions</th>
                        <th>Hours</th>
                        <th style="text-align: right;">Amount</th>
                        <th>Payment Status</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pending_by_coach as $coach_id => $data): 
                        $coach = $data['coach'];
                        $total_hours = array_sum(array_column($data['assignments'], 'hours'));
                        $assignment_ids = array_column($data['assignments'], 'id');
                    ?>
                    <tr data-coach-id="<?php echo $coach_id; ?>" data-assignments="<?php echo esc_attr(json_encode($assignment_ids)); ?>" data-amount="<?php echo $data['total']; ?>">
                        <td>
                            <input type="checkbox" class="pay-checkbox" value="<?php echo $coach_id; ?>" <?php echo $coach->stripe_payouts_enabled ? '' : 'disabled'; ?>>
                        </td>
                        <td>
                            <div class="ptpap-coach-card">
                                <div class="ptpap-coach-avatar">
                                    <?php echo strtoupper(substr($coach->first_name, 0, 1) . substr($coach->last_name, 0, 1)); ?>
                                </div>
                                <div class="ptpap-coach-info">
                                    <div class="name"><?php echo esc_html(ptpap_get_coach_full_name($coach)); ?></div>
                                    <div class="email"><?php echo esc_html($coach->email); ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <strong><?php echo count($data['assignments']); ?></strong>
                            <div style="font-size: 11px; color: #6b7280;">
                                <?php 
                                $camps = array_unique(array_column($data['assignments'], 'camp_name'));
                                echo count($camps) . ' camp' . (count($camps) > 1 ? 's' : '');
                                ?>
                            </div>
                        </td>
                        <td><?php echo number_format($total_hours, 1); ?> hrs</td>
                        <td style="text-align: right;">
                            <strong style="font-size: 18px;"><?php echo ptpap_money($data['total'], 2); ?></strong>
                        </td>
                        <td>
                            <?php if ($coach->stripe_payouts_enabled): ?>
                                <span class="ptpap-badge ptpap-badge-green">✓ Ready</span>
                            <?php elseif ($coach->stripe_account_id): ?>
                                <span class="ptpap-badge ptpap-badge-yellow">Setup Incomplete</span>
                            <?php else: ?>
                                <span class="ptpap-badge ptpap-badge-red">No Stripe</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right;">
                            <?php if ($coach->stripe_payouts_enabled): ?>
                                <button class="pay-coach-btn ptpap-btn ptpap-btn-sm ptpap-btn-success" data-coach-id="<?php echo $coach_id; ?>" data-method="stripe">
                                    💳 Stripe
                                </button>
                            <?php else: ?>
                                <a href="<?php echo admin_url('admin.php?page=ptpap-coaches&edit=' . $coach_id); ?>" class="ptpap-btn ptpap-btn-sm ptpap-btn-warning" title="Setup Stripe for instant payments">
                                    Setup Stripe
                                </a>
                            <?php endif; ?>
                            <button class="pay-manual-btn ptpap-btn ptpap-btn-sm ptpap-btn-outline" data-coach-id="<?php echo $coach_id; ?>" data-amount="<?php echo $data['total']; ?>" data-name="<?php echo esc_attr(ptpap_get_coach_full_name($coach)); ?>" title="Pay by check/manual">
                                📝 Manual
                            </button>
                            <button class="view-details-btn ptpap-btn ptpap-btn-sm ptpap-btn-outline" data-coach-id="<?php echo $coach_id; ?>" title="View Details">
                                📋
                            </button>
                        </td>
                    </tr>
                    
                    <!-- Assignment details (hidden by default) -->
                    <tr class="assignment-details" data-for-coach="<?php echo $coach_id; ?>" style="display: none;">
                        <td colspan="7" style="background: #f9fafb; padding: 16px;">
                            <strong>Work Sessions:</strong>
                            <table style="width: 100%; margin-top: 8px; font-size: 13px;">
                                <thead>
                                    <tr style="background: #fff;">
                                        <th style="padding: 8px;">Date</th>
                                        <th style="padding: 8px;">Camp</th>
                                        <th style="padding: 8px;">Role</th>
                                        <th style="padding: 8px;">Hours</th>
                                        <th style="padding: 8px; text-align: right;">Rate</th>
                                        <th style="padding: 8px; text-align: right;">Pay</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($data['assignments'] as $a): ?>
                                    <tr>
                                        <td style="padding: 8px;"><?php echo $a->work_date ? date('M j', strtotime($a->work_date)) : ($a->camp_date ? date('M j', strtotime($a->camp_date)) : '—'); ?></td>
                                        <td style="padding: 8px;"><?php echo esc_html($a->camp_name); ?></td>
                                        <td style="padding: 8px;"><span class="ptpap-badge ptpap-badge-<?php echo $a->role === 'lead' ? 'blue' : 'gray'; ?>"><?php echo ucfirst($a->role); ?></span></td>
                                        <td style="padding: 8px;"><?php echo number_format($a->hours, 1); ?></td>
                                        <td style="padding: 8px; text-align: right;"><?php echo ptpap_money($a->rate); ?>/hr</td>
                                        <td style="padding: 8px; text-align: right; font-weight: 600;"><?php echo ptpap_money($a->total_pay, 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="ptpap-empty">
                <p>🎉 No pending payments! All coaches are paid up.</p>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Payment History -->
        <div class="ptpap-card">
            <h2>📜 Recent Payments (<?php echo $year; ?>)</h2>
            
            <?php if ($recent_payouts): ?>
            <table class="ptpap-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Coach</th>
                        <th>Method</th>
                        <th style="text-align: right;">Amount</th>
                        <th>Status</th>
                        <th>Reference</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_payouts as $p): ?>
                    <tr>
                        <td><?php echo date('M j, Y', strtotime($p->paid_at ?? $p->created_at)); ?></td>
                        <td>
                            <strong><?php echo esc_html(trim($p->first_name . ' ' . $p->last_name)); ?></strong>
                            <div style="font-size: 11px; color: #6b7280;"><?php echo esc_html($p->email); ?></div>
                        </td>
                        <td>
                            <?php if ($p->payment_method === 'stripe'): ?>
                                <span class="ptpap-badge ptpap-badge-blue">Stripe</span>
                            <?php elseif ($p->payment_method === 'check'): ?>
                                <span class="ptpap-badge ptpap-badge-gray">Check</span>
                            <?php else: ?>
                                <span class="ptpap-badge ptpap-badge-gray">Manual</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; font-weight: 600;"><?php echo ptpap_money($p->amount, 2); ?></td>
                        <td>
                            <?php
                            $status_colors = [
                                'completed' => 'green',
                                'pending' => 'yellow',
                                'processing' => 'blue',
                                'failed' => 'red'
                            ];
                            ?>
                            <span class="ptpap-badge ptpap-badge-<?php echo $status_colors[$p->status] ?? 'gray'; ?>">
                                <?php echo ucfirst($p->status); ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($p->stripe_transfer_id): ?>
                                <code style="font-size: 11px;"><?php echo esc_html(substr($p->stripe_transfer_id, 0, 20)); ?>...</code>
                            <?php elseif ($p->check_number): ?>
                                Check #<?php echo esc_html($p->check_number); ?>
                            <?php elseif ($p->error_message): ?>
                                <span style="color: #ef4444; font-size: 12px;"><?php echo esc_html(substr($p->error_message, 0, 30)); ?>...</span>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="ptpap-empty">No payments recorded for <?php echo $year; ?>.</div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Manual Payment Modal -->
    <div id="modal-manual-pay" class="ptpap-modal-overlay" style="display: none;">
        <div class="ptpap-modal" style="max-width: 450px;">
            <div class="ptpap-modal-header">
                <h2>📝 Manual Payment</h2>
                <button class="ptpap-modal-close" onclick="document.getElementById('modal-manual-pay').style.display='none'">&times;</button>
            </div>
            <div class="ptpap-modal-content">
                <p style="margin-bottom: 16px;">
                    Pay <strong id="manual-pay-name"></strong>: <strong id="manual-pay-amount"></strong>
                </p>
                <div class="ptpap-form-group">
                    <label>Check Number (optional)</label>
                    <input type="text" id="manual-check-number" placeholder="e.g., 1234">
                </div>
                <div class="ptpap-form-group">
                    <label>Notes (optional)</label>
                    <textarea id="manual-notes" rows="2" placeholder="e.g., Paid via Venmo, Cash, etc."></textarea>
                </div>
                <input type="hidden" id="manual-coach-id" value="">
                <div style="display: flex; gap: 12px; margin-top: 20px;">
                    <button id="confirm-manual-pay" class="ptpap-btn ptpap-btn-primary">✓ Confirm Payment</button>
                    <button class="ptpap-btn ptpap-btn-outline" onclick="document.getElementById('modal-manual-pay').style.display='none'">Cancel</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    jQuery(function($) {
        var nonce = '<?php echo $nonce; ?>';
        
        // Toggle details
        $('.view-details-btn').click(function() {
            var coachId = $(this).data('coach-id');
            $('tr.assignment-details[data-for-coach="' + coachId + '"]').toggle();
        });
        
        // Select all
        $('#select-all').change(function() {
            $('.pay-checkbox:not(:disabled)').prop('checked', this.checked);
            updateSelectedCount();
        });
        
        $('.pay-checkbox').change(updateSelectedCount);
        
        function updateSelectedCount() {
            var count = $('.pay-checkbox:checked').length;
            var total = 0;
            $('.pay-checkbox:checked').each(function() {
                total += parseFloat($(this).closest('tr').data('amount'));
            });
            
            if (count > 0) {
                $('#pay-selected-btn').prop('disabled', false).text('💰 Pay ' + count + ' ($' + total.toFixed(2) + ')');
            } else {
                $('#pay-selected-btn').prop('disabled', true).text('💰 Pay Selected');
            }
        }
        
        // Pay single coach via Stripe
        $('.pay-coach-btn').click(function() {
            var btn = $(this);
            var coachId = btn.data('coach-id');
            var row = btn.closest('tr');
            var amount = row.data('amount');

            if (!confirm('Pay $' + parseFloat(amount).toFixed(2) + ' via Stripe?')) return;

            btn.prop('disabled', true).text('Processing...');

            $.post(ajaxurl, {
                action: 'ptpap_process_payment',
                nonce: nonce,
                coach_id: coachId,
                method: 'stripe'
            }, function(r) {
                if (r.success) {
                    row.fadeOut(300, function() {
                        $(this).next('.assignment-details').remove();
                        $(this).remove();
                        location.reload();
                    });
                } else {
                    alert('Error: ' + (r.data || 'Payment failed'));
                    btn.prop('disabled', false).text('💳 Stripe');
                }
            }).fail(function() {
                alert('Network error. Please try again.');
                btn.prop('disabled', false).text('💳 Stripe');
            });
        });

        // Open manual payment modal
        $('.pay-manual-btn').click(function() {
            var coachId = $(this).data('coach-id');
            var amount = $(this).data('amount');
            var name = $(this).data('name');

            $('#manual-coach-id').val(coachId);
            $('#manual-pay-name').text(name);
            $('#manual-pay-amount').text('$' + parseFloat(amount).toFixed(2));
            $('#manual-check-number').val('');
            $('#manual-notes').val('');
            $('#modal-manual-pay').show();
        });

        // Close modal on overlay click
        $('#modal-manual-pay').click(function(e) {
            if (e.target === this) $(this).hide();
        });

        // Confirm manual payment
        $('#confirm-manual-pay').click(function() {
            var btn = $(this);
            var coachId = $('#manual-coach-id').val();
            var checkNumber = $('#manual-check-number').val();
            var notes = $('#manual-notes').val();

            btn.prop('disabled', true).text('Processing...');

            $.post(ajaxurl, {
                action: 'ptpap_process_payment',
                nonce: nonce,
                coach_id: coachId,
                method: 'manual',
                check_number: checkNumber,
                manual_notes: notes
            }, function(r) {
                if (r.success) {
                    $('#modal-manual-pay').hide();
                    $('tr[data-coach-id="' + coachId + '"]').fadeOut(300, function() {
                        $(this).next('.assignment-details').remove();
                        $(this).remove();
                        location.reload();
                    });
                } else {
                    alert('Error: ' + (r.data || 'Payment failed'));
                    btn.prop('disabled', false).text('✓ Confirm Payment');
                }
            }).fail(function() {
                alert('Network error. Please try again.');
                btn.prop('disabled', false).text('✓ Confirm Payment');
            });
        });
        
        // Pay all
        $('#pay-all-btn').click(function() {
            if (!confirm('Process ALL pending payments? This will pay all coaches with Stripe setup complete.')) return;
            
            var btn = $(this);
            btn.prop('disabled', true).text('Processing...');
            
            var coaches = [];
            $('tr[data-coach-id]').each(function() {
                var row = $(this);
                if (row.find('.pay-coach-btn').length) {
                    coaches.push(row.data('coach-id'));
                }
            });
            
            processNextPayment(coaches, 0, btn);
        });
        
        // Pay selected
        $('#pay-selected-btn').click(function() {
            if (!confirm('Process selected payments?')) return;
            
            var btn = $(this);
            btn.prop('disabled', true).text('Processing...');
            
            var coaches = [];
            $('.pay-checkbox:checked').each(function() {
                coaches.push($(this).val());
            });
            
            processNextPayment(coaches, 0, btn);
        });
        
        function processNextPayment(coaches, index, btn) {
            if (index >= coaches.length) {
                location.reload();
                return;
            }

            var coachId = coaches[index];
            btn.text('Processing ' + (index + 1) + '/' + coaches.length + '...');

            $.post(ajaxurl, {
                action: 'ptpap_process_payment',
                nonce: nonce,
                coach_id: coachId,
                method: 'stripe'  // Bulk payments always use Stripe
            }, function(r) {
                if (r.success) {
                    $('tr[data-coach-id="' + coachId + '"]').fadeOut();
                }
                processNextPayment(coaches, index + 1, btn);
            }).fail(function() {
                processNextPayment(coaches, index + 1, btn);
            });
        }
    });
    </script>
    <?php
}
