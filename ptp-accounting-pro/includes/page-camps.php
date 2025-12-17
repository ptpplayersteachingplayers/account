<?php
/**
 * Camps Management Page
 */
defined('ABSPATH') || exit;

function ptpap_page_camps() {
    global $wpdb;
    
    // Handle form submissions
    $message = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && wp_verify_nonce($_POST['_wpnonce'] ?? '', 'ptpap_camp')) {
        if (!current_user_can('manage_options')) {
            wp_die('Access denied');
        }
        if (!empty($_POST['delete_id'])) {
            $wpdb->delete($wpdb->prefix . 'ptpap_camps', ['id' => intval($_POST['delete_id'])]);
            $message = '<div class="ptpap-alert ptpap-alert-success">Camp deleted.</div>';
        } else {
            ptpap_save_camp($_POST);
            $message = '<div class="ptpap-alert ptpap-alert-success">Camp saved!</div>';
        }
    }
    
    $year = intval($_GET['year'] ?? date('Y'));
    $season_filter = $_GET['season'] ?? '';
    $edit_id = intval($_GET['edit'] ?? 0);
    
    $camps = ptpap_get_camps(['year' => $year, 'season' => $season_filter ?: null]);
    $edit_camp = $edit_id > 0 ? ptpap_get_camp($edit_id) : null;
    
    // Stats
    $stats = $wpdb->get_row($wpdb->prepare("
        SELECT 
            COUNT(*) as total,
            COUNT(CASE WHEN status = 'active' THEN 1 END) as active,
            COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed
        FROM {$wpdb->prefix}ptpap_camps
        WHERE YEAR(event_date) = %d OR event_date IS NULL
    ", $year));
    ?>
    <div class="wrap ptpap">
        <h1>🏕️ Camps & Clinics</h1>
        <p class="sub">Manage your camps, clinics, and training sessions</p>
        
        <?php echo $message; ?>
        
        <!-- Stats -->
        <div class="ptpap-grid ptpap-grid-4" style="margin-bottom: 24px;">
            <div class="ptpap-kpi">
                <div class="ptpap-kpi-label">Total Camps</div>
                <div class="ptpap-kpi-value"><?php echo intval($stats->total); ?></div>
            </div>
            <div class="ptpap-kpi green">
                <div class="ptpap-kpi-label">Active</div>
                <div class="ptpap-kpi-value"><?php echo intval($stats->active); ?></div>
            </div>
            <div class="ptpap-kpi">
                <div class="ptpap-kpi-label">Completed</div>
                <div class="ptpap-kpi-value"><?php echo intval($stats->completed); ?></div>
            </div>
            <div class="ptpap-kpi purple">
                <div class="ptpap-kpi-label">Year</div>
                <div class="ptpap-kpi-value"><?php echo $year; ?></div>
            </div>
        </div>
        
        <div class="ptpap-grid ptpap-grid-2" style="gap: 24px;">
            <!-- Add/Edit Form -->
            <div class="ptpap-card">
                <h2><?php echo $edit_camp ? '✏️ Edit Camp' : '➕ Add New Camp'; ?></h2>
                <form method="post">
                    <?php wp_nonce_field('ptpap_camp'); ?>
                    <?php if ($edit_camp): ?>
                        <input type="hidden" name="id" value="<?php echo $edit_camp->id; ?>">
                    <?php endif; ?>
                    
                    <div class="ptpap-form-group">
                        <label>Camp Name *</label>
                        <input type="text" name="name" value="<?php echo esc_attr($edit_camp->name ?? ''); ?>" required placeholder="e.g., Summer Elite Camp - Week 1">
                    </div>
                    
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>Season</label>
                            <select name="season">
                                <option value="summer" <?php selected($edit_camp->season ?? '', 'summer'); ?>>☀️ Summer</option>
                                <option value="winter" <?php selected($edit_camp->season ?? '', 'winter'); ?>>❄️ Winter</option>
                                <option value="spring" <?php selected($edit_camp->season ?? '', 'spring'); ?>>🌸 Spring</option>
                                <option value="fall" <?php selected($edit_camp->season ?? '', 'fall'); ?>>🍂 Fall</option>
                            </select>
                        </div>
                        <div class="ptpap-form-group">
                            <label>Status</label>
                            <select name="status">
                                <option value="draft" <?php selected($edit_camp->status ?? '', 'draft'); ?>>Draft</option>
                                <option value="active" <?php selected($edit_camp->status ?? 'active', 'active'); ?>>Active</option>
                                <option value="completed" <?php selected($edit_camp->status ?? '', 'completed'); ?>>Completed</option>
                                <option value="cancelled" <?php selected($edit_camp->status ?? '', 'cancelled'); ?>>Cancelled</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>Start Date</label>
                            <input type="date" name="event_date" value="<?php echo esc_attr($edit_camp->event_date ?? ''); ?>">
                        </div>
                        <div class="ptpap-form-group">
                            <label>End Date</label>
                            <input type="date" name="end_date" value="<?php echo esc_attr($edit_camp->end_date ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="ptpap-form-row">
                        <div class="ptpap-form-group">
                            <label>Facility/Location</label>
                            <input type="text" name="facility" value="<?php echo esc_attr($edit_camp->facility ?? ''); ?>" placeholder="e.g., Main Street Park">
                        </div>
                        <div class="ptpap-form-group">
                            <label>Facility Cost ($)</label>
                            <input type="number" name="facility_cost" step="0.01" min="0" value="<?php echo esc_attr($edit_camp->facility_cost ?? 0); ?>">
                        </div>
                    </div>
                    
                    <div class="ptpap-form-group">
                        <label>Capacity</label>
                        <input type="number" name="capacity" min="0" value="<?php echo esc_attr($edit_camp->capacity ?? ''); ?>" placeholder="Max players">
                    </div>
                    
                    <div class="ptpap-form-group">
                        <label>Notes</label>
                        <textarea name="notes" rows="3"><?php echo esc_textarea($edit_camp->notes ?? ''); ?></textarea>
                    </div>
                    
                    <div style="display: flex; gap: 12px;">
                        <button type="submit" class="ptpap-btn ptpap-btn-primary">💾 <?php echo $edit_camp ? 'Update' : 'Add'; ?> Camp</button>
                        <?php if ($edit_camp): ?>
                            <a href="<?php echo admin_url('admin.php?page=ptpap-camps'); ?>" class="ptpap-btn ptpap-btn-outline">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            
            <!-- Camp List -->
            <div class="ptpap-card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                    <h2 style="margin: 0;">📋 All Camps</h2>
                    <select onchange="location = '?page=ptpap-camps&year=<?php echo $year; ?>&season=' + this.value" style="padding: 6px 12px; border-radius: 6px; border: 1px solid #d1d5db;">
                        <option value="">All Seasons</option>
                        <option value="summer" <?php selected($season_filter, 'summer'); ?>>☀️ Summer</option>
                        <option value="winter" <?php selected($season_filter, 'winter'); ?>>❄️ Winter</option>
                        <option value="spring" <?php selected($season_filter, 'spring'); ?>>🌸 Spring</option>
                        <option value="fall" <?php selected($season_filter, 'fall'); ?>>🍂 Fall</option>
                    </select>
                </div>
                
                <?php if ($camps): ?>
                <table class="ptpap-table">
                    <thead>
                        <tr>
                            <th>Camp</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($camps as $c): 
                            // Get revenue for this camp
                            $revenue = $wpdb->get_var($wpdb->prepare(
                                "SELECT COALESCE(SUM(gross_amount), 0) FROM {$wpdb->prefix}ptpap_revenue WHERE camp_id = %d",
                                $c->id
                            ));
                            $coaches = $wpdb->get_var($wpdb->prepare(
                                "SELECT COUNT(DISTINCT coach_id) FROM {$wpdb->prefix}ptpap_assignments WHERE camp_id = %d",
                                $c->id
                            ));
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html($c->name); ?></strong>
                                <?php if ($c->facility): ?>
                                    <div style="font-size: 11px; color: #6b7280;">📍 <?php echo esc_html($c->facility); ?></div>
                                <?php endif; ?>
                                <?php if ($revenue > 0): ?>
                                    <div style="font-size: 11px; color: #10b981;"><?php echo ptpap_money($revenue); ?> revenue</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($c->event_date): ?>
                                    <?php echo date('M j', strtotime($c->event_date)); ?>
                                    <?php if ($c->end_date && $c->end_date !== $c->event_date): ?>
                                        - <?php echo date('M j', strtotime($c->end_date)); ?>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color: #9ca3af;">Not set</span>
                                <?php endif; ?>
                                <div style="font-size: 11px; color: #6b7280;"><?php echo ptpap_season_label($c->season); ?></div>
                            </td>
                            <td>
                                <?php
                                $status_badges = [
                                    'active' => 'green',
                                    'completed' => 'blue',
                                    'draft' => 'gray',
                                    'cancelled' => 'red'
                                ];
                                ?>
                                <span class="ptpap-badge ptpap-badge-<?php echo $status_badges[$c->status] ?? 'gray'; ?>">
                                    <?php echo ucfirst($c->status); ?>
                                </span>
                                <?php if ($coaches > 0): ?>
                                    <div style="font-size: 10px; color: #6b7280; margin-top: 2px;"><?php echo $coaches; ?> coach<?php echo $coaches > 1 ? 'es' : ''; ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right;">
                                <a href="<?php echo admin_url('admin.php?page=ptpap-camps&edit=' . $c->id); ?>" class="ptpap-btn ptpap-btn-sm ptpap-btn-outline">Edit</a>
                                <form method="post" style="display: inline;" onsubmit="return confirm('Delete this camp?')">
                                    <?php wp_nonce_field('ptpap_camp'); ?>
                                    <input type="hidden" name="delete_id" value="<?php echo $c->id; ?>">
                                    <button type="submit" class="ptpap-btn ptpap-btn-sm ptpap-btn-outline" style="color: #ef4444;">🗑️</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="ptpap-empty">No camps found. Add your first camp!</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}
