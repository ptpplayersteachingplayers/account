<?php
/**
 * Tax Center Page - 1099 Reporting & Compliance
 */
defined('ABSPATH') || exit;

function ptpap_page_tax() {
    global $wpdb;
    $nonce = wp_create_nonce('ptpap_nonce');
    
    // Default to previous year for tax reporting
    $year = intval($_GET['year'] ?? (date('n') <= 3 ? date('Y') - 1 : date('Y')));
    $view = $_GET['view'] ?? 'overview';
    
    // Get coaches requiring 1099 ($600+ threshold)
    $coaches_1099 = ptpap_get_1099_required($year);
    
    // Get all coaches with any payments
    $all_paid = $wpdb->get_results($wpdb->prepare("
        SELECT 
            c.*,
            COALESCE(SUM(p.amount), 0) as total_paid,
            COUNT(p.id) as payment_count
        FROM {$wpdb->prefix}ptpap_coaches c
        INNER JOIN {$wpdb->prefix}ptpap_payouts p ON p.coach_id = c.id
        WHERE p.tax_year = %d AND p.status = 'completed'
        GROUP BY c.id
        ORDER BY total_paid DESC
    ", $year));
    
    // Stats
    $total_paid = array_sum(array_column($all_paid, 'total_paid'));
    $coaches_needing_1099 = count($coaches_1099);
    $w9_missing = count(array_filter($coaches_1099, fn($c) => !$c->w9_collected));
    $address_missing = count(array_filter($coaches_1099, fn($c) => empty($c->address_line1) || empty($c->city) || empty($c->state) || empty($c->zip)));
    
    // 1099 status counts
    $status_counts = [
        'pending' => 0,
        'generated' => 0,
        'sent' => 0,
        'filed' => 0
    ];
    foreach ($coaches_1099 as $c) {
        $status = $c->doc_status ?? 'pending';
        if (isset($status_counts[$status])) {
            $status_counts[$status]++;
        }
    }
    ?>
    <div class="wrap ptpap">
        <h1>📋 Tax Center</h1>
        <p class="sub">1099-NEC reporting and contractor compliance for <?php echo $year; ?></p>
        
        <!-- Year Selector -->
        <div style="margin-bottom: 24px;">
            <div class="ptpap-season-toggle">
                <?php for ($y = date('Y'); $y >= date('Y') - 3; $y--): ?>
                <a href="?page=ptpap-tax&year=<?php echo $y; ?>" class="ptpap-season-btn <?php echo $year == $y ? 'active' : ''; ?>"><?php echo $y; ?></a>
                <?php endfor; ?>
            </div>
        </div>
        
        <!-- Stats Row -->
        <div class="ptpap-grid ptpap-grid-5" style="margin-bottom: 24px;">
            <div class="ptpap-kpi">
                <div class="ptpap-kpi-label">Total Paid to Coaches</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($total_paid); ?></div>
                <div class="ptpap-kpi-sub"><?php echo count($all_paid); ?> coaches</div>
            </div>
            <div class="ptpap-kpi <?php echo $coaches_needing_1099 > 0 ? 'yellow' : 'green'; ?>">
                <div class="ptpap-kpi-label">1099s Required</div>
                <div class="ptpap-kpi-value"><?php echo $coaches_needing_1099; ?></div>
                <div class="ptpap-kpi-sub">≥$600 threshold</div>
            </div>
            <div class="ptpap-kpi <?php echo $w9_missing > 0 ? 'red' : 'green'; ?>">
                <div class="ptpap-kpi-label">W-9s Missing</div>
                <div class="ptpap-kpi-value"><?php echo $w9_missing; ?></div>
                <div class="ptpap-kpi-sub"><?php echo $w9_missing > 0 ? 'Action needed' : 'All collected'; ?></div>
            </div>
            <div class="ptpap-kpi <?php echo $address_missing > 0 ? 'red' : 'green'; ?>">
                <div class="ptpap-kpi-label">Address Missing</div>
                <div class="ptpap-kpi-value"><?php echo $address_missing; ?></div>
                <div class="ptpap-kpi-sub">For 1099 mailing</div>
            </div>
            <div class="ptpap-kpi green">
                <div class="ptpap-kpi-label">1099s Sent</div>
                <div class="ptpap-kpi-value"><?php echo $status_counts['sent'] + $status_counts['filed']; ?>/<?php echo $coaches_needing_1099; ?></div>
            </div>
        </div>
        
        <?php if ($w9_missing > 0 || $address_missing > 0): ?>
        <div class="ptpap-alert ptpap-alert-error">
            <span style="font-size: 20px;">⚠️</span>
            <div>
                <strong>Action Required Before Filing:</strong>
                <?php if ($w9_missing > 0): ?>
                    Collect W-9 from <?php echo $w9_missing; ?> coach<?php echo $w9_missing > 1 ? 'es' : ''; ?>.
                <?php endif; ?>
                <?php if ($address_missing > 0): ?>
                    <?php if ($w9_missing > 0) echo ' • '; ?>
                    Add address for <?php echo $address_missing; ?> coach<?php echo $address_missing > 1 ? 'es' : ''; ?>.
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Tax Filing Checklist -->
        <div class="ptpap-grid ptpap-grid-2" style="margin-bottom: 24px;">
            <div class="ptpap-card">
                <h2>📝 1099-NEC Filing Checklist</h2>
                <ul class="ptpap-tax-checklist">
                    <li>
                        <span class="ptpap-check-icon <?php echo count($all_paid) > 0 ? 'done' : 'pending'; ?>">
                            <?php echo count($all_paid) > 0 ? '✓' : '○'; ?>
                        </span>
                        <span>Process all coach payments for <?php echo $year; ?></span>
                    </li>
                    <li>
                        <span class="ptpap-check-icon <?php echo $w9_missing == 0 ? 'done' : 'missing'; ?>">
                            <?php echo $w9_missing == 0 ? '✓' : '!'; ?>
                        </span>
                        <span>Collect W-9 from all coaches paid ≥$600</span>
                    </li>
                    <li>
                        <span class="ptpap-check-icon <?php echo $address_missing == 0 ? 'done' : 'missing'; ?>">
                            <?php echo $address_missing == 0 ? '✓' : '!'; ?>
                        </span>
                        <span>Verify mailing addresses</span>
                    </li>
                    <li>
                        <span class="ptpap-check-icon <?php echo $status_counts['generated'] + $status_counts['sent'] + $status_counts['filed'] == $coaches_needing_1099 ? 'done' : 'pending'; ?>">
                            <?php echo $status_counts['generated'] + $status_counts['sent'] + $status_counts['filed'] == $coaches_needing_1099 && $coaches_needing_1099 > 0 ? '✓' : '○'; ?>
                        </span>
                        <span>Generate 1099-NEC forms</span>
                    </li>
                    <li>
                        <span class="ptpap-check-icon <?php echo $status_counts['sent'] + $status_counts['filed'] == $coaches_needing_1099 ? 'done' : 'pending'; ?>">
                            <?php echo $status_counts['sent'] + $status_counts['filed'] == $coaches_needing_1099 && $coaches_needing_1099 > 0 ? '✓' : '○'; ?>
                        </span>
                        <span>Send copies to contractors (by Jan 31)</span>
                    </li>
                    <li>
                        <span class="ptpap-check-icon <?php echo $status_counts['filed'] == $coaches_needing_1099 ? 'done' : 'pending'; ?>">
                            <?php echo $status_counts['filed'] == $coaches_needing_1099 && $coaches_needing_1099 > 0 ? '✓' : '○'; ?>
                        </span>
                        <span>File with IRS (by Jan 31)</span>
                    </li>
                </ul>
                
                <div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid #e5e7eb;">
                    <strong>Key Deadlines for <?php echo $year; ?> Tax Year:</strong>
                    <ul style="margin: 8px 0 0; padding-left: 20px; font-size: 13px; color: #6b7280;">
                        <li><strong>Jan 31, <?php echo $year + 1; ?>:</strong> Send 1099-NEC to contractors</li>
                        <li><strong>Jan 31, <?php echo $year + 1; ?>:</strong> File 1099-NEC with IRS</li>
                    </ul>
                </div>
            </div>
            
            <div class="ptpap-card">
                <h2>📤 Export & Actions</h2>
                
                <div style="margin-bottom: 20px;">
                    <h3 style="margin-bottom: 12px;">Download Reports</h3>
                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                        <button id="export-csv-btn" class="ptpap-btn ptpap-btn-outline">
                            📥 Export 1099 Summary (CSV)
                        </button>
                        <button id="export-all-btn" class="ptpap-btn ptpap-btn-outline">
                            📥 Full Payment Report
                        </button>
                    </div>
                </div>
                
                <div style="margin-bottom: 20px;">
                    <h3 style="margin-bottom: 12px;">Bulk Actions</h3>
                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                        <button id="generate-all-btn" class="ptpap-btn ptpap-btn-primary" <?php echo $coaches_needing_1099 == 0 ? 'disabled' : ''; ?>>
                            📄 Generate All 1099s
                        </button>
                        <button id="mark-sent-btn" class="ptpap-btn ptpap-btn-success" <?php echo $status_counts['generated'] == 0 ? 'disabled' : ''; ?>>
                            ✉️ Mark All as Sent
                        </button>
                    </div>
                </div>
                
                <div class="ptpap-alert ptpap-alert-info" style="margin: 0;">
                    <strong>💡 Tip:</strong> Use a service like <a href="https://www.track1099.com" target="_blank">Track1099</a> or your accountant to e-file 1099s with the IRS.
                </div>
            </div>
        </div>
        
        <!-- 1099 Required List -->
        <div class="ptpap-card" style="margin-bottom: 24px;">
            <h2>📋 Coaches Requiring 1099-NEC (≥$600)</h2>
            
            <?php if ($coaches_1099): ?>
            <table class="ptpap-table">
                <thead>
                    <tr>
                        <th>Coach</th>
                        <th>Address</th>
                        <th style="text-align: right;">Total Paid</th>
                        <th>W-9</th>
                        <th>1099 Status</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($coaches_1099 as $c): 
                        $has_address = !empty($c->address_line1) && !empty($c->city) && !empty($c->state) && !empty($c->zip);
                    ?>
                    <tr data-coach-id="<?php echo $c->id; ?>">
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
                            <?php if ($has_address): ?>
                                <div style="font-size: 12px;">
                                    <?php echo esc_html($c->address_line1); ?><br>
                                    <?php echo esc_html($c->city . ', ' . $c->state . ' ' . $c->zip); ?>
                                </div>
                            <?php else: ?>
                                <span class="ptpap-badge ptpap-badge-red">Missing</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right;">
                            <strong style="font-size: 18px;"><?php echo ptpap_money($c->total_paid, 2); ?></strong>
                            <div style="font-size: 11px; color: #6b7280;"><?php echo $c->payment_count; ?> payments</div>
                        </td>
                        <td>
                            <?php if ($c->w9_collected): ?>
                                <span class="ptpap-badge ptpap-badge-green">✓ Collected</span>
                            <?php else: ?>
                                <span class="ptpap-badge ptpap-badge-red">Missing</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            $doc_status = $c->doc_status ?? 'pending';
                            $status_labels = [
                                'pending' => ['gray', 'Pending'],
                                'generated' => ['blue', 'Generated'],
                                'sent' => ['yellow', 'Sent'],
                                'filed' => ['green', 'Filed']
                            ];
                            $sl = $status_labels[$doc_status] ?? ['gray', 'Unknown'];
                            ?>
                            <span class="ptpap-badge ptpap-badge-<?php echo $sl[0]; ?>"><?php echo $sl[1]; ?></span>
                            <?php if ($c->sent_at): ?>
                                <div style="font-size: 10px; color: #6b7280; margin-top: 2px;">
                                    <?php echo date('M j', strtotime($c->sent_at)); ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right;">
                            <a href="<?php echo admin_url('admin.php?page=ptpap-coaches&edit=' . $c->id); ?>" class="ptpap-btn ptpap-btn-sm ptpap-btn-outline">Edit</a>
                            <button class="view-1099-btn ptpap-btn ptpap-btn-sm ptpap-btn-outline" data-coach-id="<?php echo $c->id; ?>" data-year="<?php echo $year; ?>">
                                View 1099
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="ptpap-empty">
                <p>🎉 No coaches exceeded the $600 threshold in <?php echo $year; ?>.</p>
                <p style="font-size: 13px; color: #6b7280;">1099-NEC forms are only required for contractors paid $600 or more.</p>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- All Payments (Under Threshold) -->
        <?php 
        $under_threshold = array_filter($all_paid, fn($c) => $c->total_paid < 600);
        if ($under_threshold): 
        ?>
        <div class="ptpap-card">
            <h2>📊 Other Payments (Under $600 - No 1099 Required)</h2>
            <table class="ptpap-table">
                <thead>
                    <tr>
                        <th>Coach</th>
                        <th style="text-align: right;">Total Paid</th>
                        <th>Payments</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($under_threshold as $c): ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html(ptpap_get_coach_full_name($c)); ?></strong>
                            <div style="font-size: 11px; color: #6b7280;"><?php echo esc_html($c->email); ?></div>
                        </td>
                        <td style="text-align: right;"><?php echo ptpap_money($c->total_paid, 2); ?></td>
                        <td><?php echo $c->payment_count; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- 1099 Preview Modal -->
    <div id="modal-1099" class="ptpap-modal-overlay" style="display: none;">
        <div class="ptpap-modal">
            <div class="ptpap-modal-header">
                <h2>📄 1099-NEC Preview</h2>
                <button class="ptpap-modal-close" onclick="document.getElementById('modal-1099').style.display='none'">&times;</button>
            </div>
            <div id="modal-1099-content">Loading...</div>
        </div>
    </div>
    
    <script>
    jQuery(function($) {
        var nonce = '<?php echo $nonce; ?>';
        var year = <?php echo $year; ?>;
        
        // Export CSV
        $('#export-csv-btn').click(function() {
            window.location.href = ajaxurl + '?action=ptpap_export_tax_csv&nonce=' + nonce + '&year=' + year;
        });
        
        // View 1099
        $('.view-1099-btn').click(function() {
            var coachId = $(this).data('coach-id');
            var modal = $('#modal-1099');
            var content = $('#modal-1099-content');
            
            modal.show();
            content.html('<div style="text-align: center; padding: 40px;">Loading...</div>');
            
            $.post(ajaxurl, {
                action: 'ptpap_preview_1099',
                nonce: nonce,
                coach_id: coachId,
                year: year
            }, function(r) {
                if (r.success) {
                    content.html(r.data.html);
                } else {
                    content.html('<div class="ptpap-alert ptpap-alert-error">' + (r.data || 'Error loading 1099 data') + '</div>');
                }
            });
        });
        
        // Close modal on overlay click
        $('#modal-1099').click(function(e) {
            if (e.target === this) $(this).hide();
        });
        
        // Generate all 1099s
        $('#generate-all-btn').click(function() {
            if (!confirm('Generate 1099-NEC data for all eligible coaches?')) return;
            
            var btn = $(this);
            btn.prop('disabled', true).text('Generating...');
            
            $.post(ajaxurl, {
                action: 'ptpap_generate_all_1099',
                nonce: nonce,
                year: year
            }, function(r) {
                if (r.success) {
                    alert('Generated ' + r.data.count + ' 1099 forms!');
                    location.reload();
                } else {
                    alert('Error: ' + (r.data || 'Generation failed'));
                    btn.prop('disabled', false).text('📄 Generate All 1099s');
                }
            });
        });
        
        // Mark all as sent
        $('#mark-sent-btn').click(function() {
            if (!confirm('Mark all generated 1099s as sent?')) return;
            
            var btn = $(this);
            btn.prop('disabled', true).text('Updating...');
            
            $.post(ajaxurl, {
                action: 'ptpap_mark_1099_sent',
                nonce: nonce,
                year: year
            }, function(r) {
                if (r.success) {
                    location.reload();
                } else {
                    alert('Error: ' + (r.data || 'Update failed'));
                    btn.prop('disabled', false).text('✉️ Mark All as Sent');
                }
            });
        });
    });
    </script>
    <?php
}
