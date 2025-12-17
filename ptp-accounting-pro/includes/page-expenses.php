<?php
/**
 * Expenses Management Page
 */
defined('ABSPATH') || exit;

function ptpap_page_expenses() {
    global $wpdb;
    
    // Handle form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && wp_verify_nonce($_POST['_wpnonce'] ?? '', 'ptpap_expense')) {
        if (!current_user_can('manage_options')) {
            wp_die('Access denied');
        }
        if (!empty($_POST['delete_id'])) {
            ptpap_delete_expense($_POST['delete_id']);
            echo '<div class="ptpap-alert ptpap-alert-success">Expense deleted.</div>';
        } else {
            ptpap_save_expense($_POST);
            echo '<div class="ptpap-alert ptpap-alert-success">Expense saved.</div>';
        }
    }
    
    $year = intval($_GET['year'] ?? date('Y'));
    $category_filter = $_GET['category'] ?? '';
    $expenses = ptpap_get_expenses(['year' => $year, 'category' => $category_filter ?: null]);
    $camps = ptpap_get_camps();
    
    $categories = [
        'marketing' => ['📣', 'Marketing', 'Ad spend, promotions, flyers'],
        'coach_pay' => ['👨‍🏫', 'Coach Pay', 'Coach wages and bonuses'],
        'facility' => ['🏟️', 'Facility', 'Field rentals, permits'],
        'equipment' => ['⚽', 'Equipment', 'Balls, cones, gear'],
        'insurance' => ['🛡️', 'Insurance', 'Liability coverage'],
        'admin' => ['📋', 'Admin', 'Software, fees, supplies'],
        'other' => ['📦', 'Other', 'Miscellaneous']
    ];
    
    // Totals by category
    $totals = [];
    foreach ($expenses as $e) {
        $totals[$e->category] = ($totals[$e->category] ?? 0) + $e->amount;
    }
    $grand_total = array_sum($totals);
    
    // Monthly trend
    $monthly = $wpdb->get_results($wpdb->prepare("
        SELECT MONTH(expense_date) as month, SUM(amount) as total
        FROM {$wpdb->prefix}ptpap_expenses
        WHERE YEAR(expense_date) = %d
        GROUP BY MONTH(expense_date)
        ORDER BY month
    ", $year));
    ?>
    <div class="wrap ptpap">
        <h1>💸 Expenses</h1>
        <p class="sub">
            Track all business expenses for accurate P&L
            <span style="margin-left: 20px;">
                <a href="?page=ptpap-expenses&year=<?php echo $year - 1; ?>" class="ptpap-btn ptpap-btn-outline ptpap-btn-sm">← <?php echo $year - 1; ?></a>
                <a href="?page=ptpap-expenses&year=<?php echo $year + 1; ?>" class="ptpap-btn ptpap-btn-outline ptpap-btn-sm"><?php echo $year + 1; ?> →</a>
            </span>
        </p>
        
        <!-- Summary Cards -->
        <div class="ptpap-grid ptpap-grid-4" style="margin-bottom: 24px;">
            <div class="ptpap-kpi yellow">
                <div class="ptpap-kpi-label">Total Expenses (<?php echo $year; ?>)</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($grand_total); ?></div>
                <div class="ptpap-kpi-sub"><?php echo count($expenses); ?> entries</div>
            </div>
            <div class="ptpap-kpi">
                <div class="ptpap-kpi-label">📣 Marketing</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($totals['marketing'] ?? 0); ?></div>
            </div>
            <div class="ptpap-kpi">
                <div class="ptpap-kpi-label">👨‍🏫 Coach Pay</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($totals['coach_pay'] ?? 0); ?></div>
            </div>
            <div class="ptpap-kpi">
                <div class="ptpap-kpi-label">🏟️ Facility</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($totals['facility'] ?? 0); ?></div>
            </div>
        </div>
        
        <div class="ptpap-grid ptpap-grid-2" style="margin-bottom: 24px;">
            <!-- Add Expense Form -->
            <div class="ptpap-card">
                <h2>➕ Add Expense</h2>
                <form method="post">
                    <?php wp_nonce_field('ptpap_expense'); ?>
                    
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>Category *</label>
                            <select name="category" required>
                                <?php foreach ($categories as $k => $v): ?>
                                <option value="<?php echo $k; ?>"><?php echo $v[0] . ' ' . $v[1]; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="ptpap-form-group">
                            <label>Amount *</label>
                            <input type="number" name="amount" step="0.01" min="0" required placeholder="0.00">
                        </div>
                    </div>
                    
                    <div class="ptpap-form-group">
                        <label>Description *</label>
                        <input type="text" name="description" required placeholder="e.g., Facebook Ads - December">
                    </div>
                    
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>Date *</label>
                            <input type="date" name="expense_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="ptpap-form-group">
                            <label>Vendor</label>
                            <input type="text" name="vendor" placeholder="e.g., Meta, Amazon">
                        </div>
                    </div>
                    
                    <div class="ptpap-form-group">
                        <label>Assign to Camp (optional)</label>
                        <select name="camp_id">
                            <option value="">— General Expense —</option>
                            <?php foreach ($camps as $c): ?>
                            <option value="<?php echo $c->id; ?>"><?php echo esc_html($c->name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="ptpap-form-group">
                        <label>Notes</label>
                        <textarea name="notes" rows="2" placeholder="Additional details..."></textarea>
                    </div>
                    
                    <button type="submit" class="ptpap-btn ptpap-btn-primary">💾 Save Expense</button>
                </form>
            </div>
            
            <!-- Category Breakdown -->
            <div class="ptpap-card">
                <h2>📊 Category Breakdown</h2>
                <table class="ptpap-table">
                    <tbody>
                        <?php foreach ($categories as $k => $v): 
                            $cat_total = $totals[$k] ?? 0;
                            $pct = $grand_total > 0 ? ($cat_total / $grand_total) * 100 : 0;
                        ?>
                        <tr>
                            <td>
                                <span style="font-size: 18px;"><?php echo $v[0]; ?></span>
                                <?php echo $v[1]; ?>
                                <div style="font-size: 11px; color: #9ca3af;"><?php echo $v[2]; ?></div>
                            </td>
                            <td style="width: 120px;">
                                <div class="ptpap-progress">
                                    <div class="ptpap-progress-bar" style="width: <?php echo min(100, $pct); ?>%;"></div>
                                </div>
                            </td>
                            <td style="text-align: right; font-weight: 600; width: 100px;">
                                <?php echo ptpap_money($cat_total); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <tr style="background: #f9fafb; font-weight: 700;">
                            <td>Total</td>
                            <td></td>
                            <td style="text-align: right; font-size: 18px;"><?php echo ptpap_money($grand_total); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Expense List -->
        <div class="ptpap-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h2 style="margin: 0;">📋 All Expenses</h2>
                <div style="display: flex; gap: 8px;">
                    <select onchange="location = '?page=ptpap-expenses&year=<?php echo $year; ?>&category=' + this.value" style="padding: 8px 12px; border-radius: 6px; border: 1px solid #d1d5db;">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $k => $v): ?>
                        <option value="<?php echo $k; ?>" <?php selected($category_filter, $k); ?>><?php echo $v[0] . ' ' . $v[1]; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <?php if ($expenses): ?>
            <table class="ptpap-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Description</th>
                        <th>Category</th>
                        <th>Camp</th>
                        <th style="text-align: right;">Amount</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($expenses as $e): ?>
                    <tr <?php echo $e->is_auto ? 'style="background: #f0f9ff;"' : ''; ?>>
                        <td>
                            <?php echo date('M j, Y', strtotime($e->expense_date)); ?>
                            <div style="font-size: 11px; color: #6b7280;"><?php echo ptpap_season_label($e->season); ?></div>
                        </td>
                        <td>
                            <strong><?php echo esc_html($e->description); ?></strong>
                            <?php if ($e->vendor): ?><div style="font-size: 12px; color: #6b7280;"><?php echo esc_html($e->vendor); ?></div><?php endif; ?>
                            <?php if ($e->is_auto): ?><span class="ptpap-badge ptpap-badge-blue" style="font-size: 9px;">Auto</span><?php endif; ?>
                        </td>
                        <td>
                            <span class="ptpap-badge ptpap-badge-gray">
                                <?php echo ($categories[$e->category][0] ?? '') . ' ' . ($categories[$e->category][1] ?? ucfirst($e->category)); ?>
                            </span>
                        </td>
                        <td><?php echo $e->camp_name ? esc_html($e->camp_name) : '<span style="color: #9ca3af;">—</span>'; ?></td>
                        <td style="text-align: right; font-weight: 600;"><?php echo ptpap_money($e->amount, 2); ?></td>
                        <td>
                            <?php if (!$e->is_auto): ?>
                            <form method="post" style="display: inline;" onsubmit="return confirm('Delete this expense?')">
                                <?php wp_nonce_field('ptpap_expense'); ?>
                                <input type="hidden" name="delete_id" value="<?php echo $e->id; ?>">
                                <button type="submit" class="ptpap-btn ptpap-btn-sm ptpap-btn-outline" style="color: #ef4444;">🗑️</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="ptpap-empty">No expenses found. Add your first expense above!</div>
            <?php endif; ?>
        </div>
    </div>
    <?php
}
