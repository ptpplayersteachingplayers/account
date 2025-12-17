<?php
/**
 * Dashboard Page
 */
defined('ABSPATH') || exit;

function ptpap_page_dashboard() {
    $year = intval($_GET['year'] ?? date('Y'));
    $season = $_GET['season'] ?? null;
    
    $analytics = ptpap_get_analytics(['year' => $year, 'season' => $season]);
    $monthly = ptpap_get_monthly_data($year);
    
    // Get pending items
    global $wpdb;
    $pending_payments = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ptpap_assignments WHERE status IN ('completed', 'approved')");
    $coaches_needing_setup = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ptpap_coaches WHERE status = 'active' AND stripe_payouts_enabled = 0");
    ?>
    <div class="wrap ptpap">
        <h1>📊 Financial Dashboard</h1>
        <p class="sub">
            Overview for <?php echo $season ? ptpap_season_label($season) : ''; ?> <?php echo $year; ?>
            <span style="margin-left: 20px;">
                <a href="?page=ptpap&year=<?php echo $year - 1; ?>" class="ptpap-btn ptpap-btn-outline ptpap-btn-sm">← <?php echo $year - 1; ?></a>
                <a href="?page=ptpap&year=<?php echo $year + 1; ?>" class="ptpap-btn ptpap-btn-outline ptpap-btn-sm"><?php echo $year + 1; ?> →</a>
            </span>
        </p>
        
        <!-- Season Filter -->
        <div style="margin-bottom: 24px;">
            <div class="ptpap-season-toggle">
                <a href="?page=ptpap&year=<?php echo $year; ?>" class="ptpap-season-btn <?php echo !$season ? 'active' : ''; ?>">All Year</a>
                <a href="?page=ptpap&year=<?php echo $year; ?>&season=summer" class="ptpap-season-btn <?php echo $season === 'summer' ? 'active' : ''; ?>">☀️ Summer</a>
                <a href="?page=ptpap&year=<?php echo $year; ?>&season=winter" class="ptpap-season-btn <?php echo $season === 'winter' ? 'active' : ''; ?>">❄️ Winter</a>
                <a href="?page=ptpap&year=<?php echo $year; ?>&season=spring" class="ptpap-season-btn <?php echo $season === 'spring' ? 'active' : ''; ?>">🌸 Spring</a>
                <a href="?page=ptpap&year=<?php echo $year; ?>&season=fall" class="ptpap-season-btn <?php echo $season === 'fall' ? 'active' : ''; ?>">🍂 Fall</a>
            </div>
        </div>
        
        <?php if ($pending_payments > 0 || $coaches_needing_setup > 0): ?>
        <div class="ptpap-alert ptpap-alert-warning">
            <span style="font-size: 20px;">⚠️</span>
            <div>
                <strong>Action Required</strong><br>
                <?php if ($pending_payments > 0): ?>
                    <a href="<?php echo admin_url('admin.php?page=ptpap-payroll'); ?>"><?php echo $pending_payments; ?> payments pending</a>
                <?php endif; ?>
                <?php if ($coaches_needing_setup > 0): ?>
                    <?php if ($pending_payments > 0) echo ' • '; ?>
                    <a href="<?php echo admin_url('admin.php?page=ptpap-coaches'); ?>"><?php echo $coaches_needing_setup; ?> coaches need payment setup</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Top KPIs -->
        <div class="ptpap-grid ptpap-grid-5" style="margin-bottom: 20px;">
            <div class="ptpap-kpi green">
                <div class="ptpap-kpi-label">Revenue</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($analytics['revenue']['gross']); ?></div>
                <div class="ptpap-kpi-sub"><?php echo $analytics['revenue']['orders']; ?> orders</div>
            </div>
            <div class="ptpap-kpi yellow">
                <div class="ptpap-kpi-label">Expenses</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($analytics['expenses']['total']); ?></div>
                <div class="ptpap-kpi-sub">All categories</div>
            </div>
            <div class="ptpap-kpi purple">
                <div class="ptpap-kpi-label">Coach Payroll</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($analytics['payroll']['paid']); ?></div>
                <div class="ptpap-kpi-sub"><?php echo ptpap_money($analytics['payroll']['pending']); ?> pending</div>
            </div>
            <div class="ptpap-kpi <?php echo $analytics['profit']['gross'] >= 0 ? 'green' : 'red'; ?>">
                <div class="ptpap-kpi-label">Net Profit</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($analytics['profit']['gross']); ?></div>
                <div class="ptpap-kpi-sub"><?php echo ptpap_pct($analytics['profit']['margin']); ?> margin</div>
            </div>
            <div class="ptpap-kpi">
                <div class="ptpap-kpi-label">Customers</div>
                <div class="ptpap-kpi-value"><?php echo number_format($analytics['revenue']['customers']); ?></div>
                <div class="ptpap-kpi-sub"><?php echo $analytics['revenue']['new_customers']; ?> new</div>
            </div>
        </div>
        
        <!-- Charts Row -->
        <div class="ptpap-grid ptpap-grid-2" style="margin-bottom: 20px;">
            <!-- Monthly Revenue Chart -->
            <div class="ptpap-card">
                <h2>📈 Monthly Performance</h2>
                <div class="ptpap-chart">
                    <canvas id="chart-revenue"></canvas>
                </div>
            </div>
            
            <!-- Expense Breakdown -->
            <div class="ptpap-card">
                <h2>💰 Expense Breakdown</h2>
                <div class="ptpap-chart" style="height: 250px;">
                    <canvas id="chart-expenses"></canvas>
                </div>
                <div style="margin-top: 12px;">
                    <?php
                    $categories = [
                        'marketing' => ['📣', 'Marketing'],
                        'coach_pay' => ['👨‍🏫', 'Coach Pay'],
                        'facility' => ['🏟️', 'Facility'],
                        'equipment' => ['⚽', 'Equipment'],
                        'insurance' => ['🛡️', 'Insurance'],
                        'admin' => ['📋', 'Admin'],
                        'other' => ['📦', 'Other']
                    ];
                    foreach ($categories as $key => $cat):
                        if ($analytics['expenses'][$key] <= 0) continue;
                    ?>
                    <div style="display: flex; justify-content: space-between; padding: 4px 0; font-size: 13px;">
                        <span><?php echo $cat[0] . ' ' . $cat[1]; ?></span>
                        <span style="font-weight: 600;"><?php echo ptpap_money($analytics['expenses'][$key]); ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        
        <!-- CAC/LTV Row -->
        <?php 
        $ratio = $analytics['cac_ltv_ratio'];
        $marketing = $analytics['expenses']['marketing'];
        $new_custs = $analytics['revenue']['new_customers'];
        
        if ($ratio >= 999) {
            $ratio_display = '∞';
            $ratio_badge = 'green';
            $ratio_text = '🎉 Organic (no ad spend)';
        } elseif ($ratio >= 3) {
            $ratio_display = number_format($ratio, 1) . 'x';
            $ratio_badge = 'green';
            $ratio_text = '✅ Excellent (target: 3x)';
        } elseif ($ratio >= 1.5) {
            $ratio_display = number_format($ratio, 1) . 'x';
            $ratio_badge = 'yellow';
            $ratio_text = '⚠️ Acceptable';
        } elseif ($marketing == 0 && $new_custs == 0) {
            $ratio_display = '—';
            $ratio_badge = 'gray';
            $ratio_text = 'Add marketing data';
        } else {
            $ratio_display = number_format($ratio, 1) . 'x';
            $ratio_badge = 'red';
            $ratio_text = '❌ Needs improvement';
        }
        ?>
        <div class="ptpap-grid ptpap-grid-3" style="margin-bottom: 20px;">
            <div class="ptpap-kpi">
                <div class="ptpap-kpi-label">🎯 CAC (Customer Acquisition Cost)</div>
                <div class="ptpap-kpi-value"><?php echo $marketing > 0 ? ptpap_money($analytics['cac']) : '—'; ?></div>
                <div class="ptpap-kpi-sub">
                    <?php if ($marketing > 0 && $new_custs > 0): ?>
                        <?php echo ptpap_money($marketing); ?> ÷ <?php echo $new_custs; ?> new customers
                    <?php elseif ($marketing > 0): ?>
                        Sync orders to track new customers
                    <?php else: ?>
                        Add marketing expenses
                    <?php endif; ?>
                </div>
            </div>
            <div class="ptpap-kpi">
                <div class="ptpap-kpi-label">💎 LTV (Lifetime Value)</div>
                <div class="ptpap-kpi-value"><?php echo ptpap_money($analytics['ltv']); ?></div>
                <div class="ptpap-kpi-sub">Per customer average</div>
            </div>
            <div class="ptpap-kpi <?php echo $ratio_badge; ?>">
                <div class="ptpap-kpi-label">📈 LTV:CAC Ratio</div>
                <div class="ptpap-kpi-value"><?php echo $ratio_display; ?></div>
                <div class="ptpap-kpi-sub"><?php echo $ratio_text; ?></div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="ptpap-card">
            <h2>⚡ Quick Actions</h2>
            <div style="display: flex; flex-wrap: wrap; gap: 12px;">
                <a href="<?php echo admin_url('admin.php?page=ptpap-expenses'); ?>" class="ptpap-btn ptpap-btn-outline">➕ Add Expense</a>
                <a href="<?php echo admin_url('admin.php?page=ptpap-coaches'); ?>" class="ptpap-btn ptpap-btn-outline">👨‍🏫 Manage Coaches</a>
                <a href="<?php echo admin_url('admin.php?page=ptpap-payroll'); ?>" class="ptpap-btn ptpap-btn-outline">💳 Process Payments</a>
                <a href="<?php echo admin_url('admin.php?page=ptpap-sync'); ?>" class="ptpap-btn ptpap-btn-outline">🔄 Sync Orders</a>
                <a href="<?php echo admin_url('admin.php?page=ptpap-tax'); ?>" class="ptpap-btn ptpap-btn-outline">📋 Tax Center</a>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Monthly Revenue Chart
        var monthlyData = <?php echo json_encode($monthly); ?>;
        new Chart(document.getElementById('chart-revenue'), {
            type: 'bar',
            data: {
                labels: monthlyData.map(d => d.month),
                datasets: [
                    {
                        label: 'Revenue',
                        data: monthlyData.map(d => d.revenue),
                        backgroundColor: 'rgba(16, 185, 129, 0.8)',
                        borderRadius: 4
                    },
                    {
                        label: 'Profit',
                        data: monthlyData.map(d => d.profit),
                        backgroundColor: 'rgba(59, 130, 246, 0.8)',
                        borderRadius: 4
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } },
                scales: { y: { beginAtZero: true, ticks: { callback: v => '$' + v.toLocaleString() } } }
            }
        });
        
        // Expense Breakdown Chart
        var expenseData = <?php echo json_encode($analytics['expenses']); ?>;
        var expenseLabels = {
            marketing: 'Marketing',
            coach_pay: 'Coach Pay',
            facility: 'Facility',
            equipment: 'Equipment',
            insurance: 'Insurance',
            admin: 'Admin',
            other: 'Other'
        };
        var expenseColors = ['#3b82f6', '#10b981', '#FCB900', '#8b5cf6', '#ef4444', '#6b7280', '#ec4899'];
        
        var filteredExpenses = Object.entries(expenseData)
            .filter(([k, v]) => k !== 'total' && v > 0)
            .map(([k, v], i) => ({ label: expenseLabels[k] || k, value: v, color: expenseColors[i % expenseColors.length] }));
        
        new Chart(document.getElementById('chart-expenses'), {
            type: 'doughnut',
            data: {
                labels: filteredExpenses.map(e => e.label),
                datasets: [{
                    data: filteredExpenses.map(e => e.value),
                    backgroundColor: filteredExpenses.map(e => e.color),
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '60%',
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: ctx => ctx.label + ': $' + ctx.raw.toLocaleString() } }
                }
            }
        });
    });
    </script>
    <?php
}
