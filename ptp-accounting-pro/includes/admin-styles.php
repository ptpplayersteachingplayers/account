<?php
/**
 * Admin Styles for PTP Accounting Pro
 */
defined('ABSPATH') || exit;

add_action('admin_head', function() {
    $page = $_GET['page'] ?? '';
    if (strpos($page, 'ptpap') !== 0) return;
    ?>
    <style>
    :root {
        --ptp-yellow: #FCB900;
        --ptp-black: #0E0F11;
        --ptp-blue: #3b82f6;
        --ptp-green: #10b981;
        --ptp-red: #ef4444;
        --ptp-gray: #6b7280;
    }
    
    .ptpap { max-width: 1400px; font-family: -apple-system, BlinkMacSystemFont, 'Inter', 'Segoe UI', sans-serif; }
    .ptpap h1 { font-size: 28px; font-weight: 700; margin-bottom: 8px; color: var(--ptp-black); }
    .ptpap .sub { color: var(--ptp-gray); font-size: 14px; margin-bottom: 24px; }
    
    /* Grid System */
    .ptpap-grid { display: grid; gap: 20px; }
    .ptpap-grid-2 { grid-template-columns: repeat(2, 1fr); }
    .ptpap-grid-3 { grid-template-columns: repeat(3, 1fr); }
    .ptpap-grid-4 { grid-template-columns: repeat(4, 1fr); }
    .ptpap-grid-5 { grid-template-columns: repeat(5, 1fr); }
    @media (max-width: 1200px) { 
        .ptpap-grid-4, .ptpap-grid-5 { grid-template-columns: repeat(2, 1fr); } 
    }
    @media (max-width: 782px) { 
        .ptpap-grid-2, .ptpap-grid-3, .ptpap-grid-4, .ptpap-grid-5 { grid-template-columns: 1fr; } 
    }
    
    /* Cards */
    .ptpap-card { 
        background: #fff; 
        border: 1px solid #e5e7eb; 
        border-radius: 12px; 
        padding: 24px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.05);
    }
    .ptpap-card h2 { 
        font-size: 16px; 
        font-weight: 600; 
        margin: 0 0 16px; 
        display: flex; 
        align-items: center; 
        gap: 8px; 
        color: var(--ptp-black);
    }
    .ptpap-card h3 { 
        font-size: 14px; 
        font-weight: 600; 
        margin: 0 0 12px; 
        color: #374151; 
    }
    
    /* KPI Cards */
    .ptpap-kpi { 
        background: #fff; 
        border: 1px solid #e5e7eb; 
        border-radius: 12px; 
        padding: 20px; 
        border-left: 4px solid var(--ptp-blue);
        transition: transform 0.15s, box-shadow 0.15s;
    }
    .ptpap-kpi:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    }
    .ptpap-kpi.green { border-left-color: var(--ptp-green); }
    .ptpap-kpi.yellow { border-left-color: var(--ptp-yellow); }
    .ptpap-kpi.red { border-left-color: var(--ptp-red); }
    .ptpap-kpi.purple { border-left-color: #8b5cf6; }
    .ptpap-kpi-label { 
        font-size: 11px; 
        text-transform: uppercase; 
        letter-spacing: 0.5px; 
        color: var(--ptp-gray); 
        margin-bottom: 4px;
        font-weight: 600;
    }
    .ptpap-kpi-value { 
        font-size: 28px; 
        font-weight: 700; 
        color: var(--ptp-black); 
        line-height: 1.2;
    }
    .ptpap-kpi-sub { font-size: 12px; color: #9ca3af; margin-top: 4px; }
    
    /* Tables */
    .ptpap-table { width: 100%; border-collapse: collapse; }
    .ptpap-table th, .ptpap-table td { 
        padding: 12px; 
        text-align: left; 
        border-bottom: 1px solid #f3f4f6; 
    }
    .ptpap-table th { 
        font-size: 11px; 
        text-transform: uppercase; 
        letter-spacing: 0.5px; 
        color: var(--ptp-gray); 
        background: #f9fafb; 
        font-weight: 600; 
    }
    .ptpap-table tbody tr:hover { background: #fafafa; }
    .ptpap-table .number { text-align: right; font-variant-numeric: tabular-nums; }
    
    /* Buttons */
    .ptpap-btn { 
        display: inline-flex; 
        align-items: center; 
        gap: 6px; 
        padding: 10px 18px; 
        border-radius: 8px; 
        font-size: 14px; 
        font-weight: 500; 
        cursor: pointer; 
        border: none; 
        text-decoration: none; 
        transition: all 0.15s;
        line-height: 1.4;
    }
    .ptpap-btn-primary { background: var(--ptp-blue); color: #fff; }
    .ptpap-btn-primary:hover { background: #2563eb; color: #fff; }
    .ptpap-btn-success { background: var(--ptp-green); color: #fff; }
    .ptpap-btn-success:hover { background: #059669; color: #fff; }
    .ptpap-btn-warning { background: var(--ptp-yellow); color: var(--ptp-black); }
    .ptpap-btn-warning:hover { background: #e5a600; color: var(--ptp-black); }
    .ptpap-btn-danger { background: var(--ptp-red); color: #fff; }
    .ptpap-btn-danger:hover { background: #dc2626; color: #fff; }
    .ptpap-btn-outline { background: #fff; border: 1px solid #d1d5db; color: #374151; }
    .ptpap-btn-outline:hover { background: #f9fafb; color: #111; }
    .ptpap-btn-sm { padding: 6px 12px; font-size: 12px; }
    .ptpap-btn-lg { padding: 14px 24px; font-size: 16px; }
    .ptpap-btn:disabled { opacity: 0.6; cursor: not-allowed; }
    
    /* Badges */
    .ptpap-badge { 
        display: inline-block; 
        padding: 4px 10px; 
        border-radius: 20px; 
        font-size: 11px; 
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }
    .ptpap-badge-green { background: #d1fae5; color: #065f46; }
    .ptpap-badge-yellow { background: #fef3c7; color: #92400e; }
    .ptpap-badge-blue { background: #dbeafe; color: #1e40af; }
    .ptpap-badge-red { background: #fee2e2; color: #991b1b; }
    .ptpap-badge-gray { background: #f3f4f6; color: #6b7280; }
    .ptpap-badge-purple { background: #ede9fe; color: #5b21b6; }
    
    /* Forms */
    .ptpap-form-row { 
        display: grid; 
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); 
        gap: 16px; 
        margin-bottom: 16px; 
    }
    .ptpap-form-group { margin-bottom: 16px; }
    .ptpap-form-group label { 
        display: block; 
        font-weight: 500; 
        font-size: 13px; 
        margin-bottom: 6px; 
        color: #374151; 
    }
    .ptpap-form-group input, 
    .ptpap-form-group select, 
    .ptpap-form-group textarea { 
        width: 100%; 
        padding: 10px 12px; 
        border: 1px solid #d1d5db; 
        border-radius: 8px; 
        font-size: 14px;
        transition: border-color 0.15s, box-shadow 0.15s;
    }
    .ptpap-form-group input:focus, 
    .ptpap-form-group select:focus,
    .ptpap-form-group textarea:focus { 
        border-color: var(--ptp-blue); 
        outline: none; 
        box-shadow: 0 0 0 3px rgba(59,130,246,0.1); 
    }
    .ptpap-form-group .hint {
        font-size: 12px;
        color: var(--ptp-gray);
        margin-top: 4px;
    }
    .ptpap-form-inline {
        display: flex;
        gap: 12px;
        align-items: flex-end;
    }
    
    /* Tabs */
    .ptpap-tabs { 
        display: flex; 
        gap: 4px; 
        margin-bottom: 20px; 
        border-bottom: 1px solid #e5e7eb; 
        padding-bottom: 0; 
    }
    .ptpap-tab { 
        padding: 12px 20px; 
        border: none; 
        background: none; 
        font-size: 14px; 
        font-weight: 500; 
        color: var(--ptp-gray); 
        cursor: pointer; 
        border-bottom: 2px solid transparent; 
        margin-bottom: -1px;
        transition: color 0.15s, border-color 0.15s;
    }
    .ptpap-tab:hover { color: #111; }
    .ptpap-tab.active { color: var(--ptp-blue); border-bottom-color: var(--ptp-blue); }
    
    /* Alerts */
    .ptpap-alert { 
        padding: 16px 20px; 
        border-radius: 10px; 
        margin-bottom: 20px; 
        display: flex; 
        align-items: center; 
        gap: 12px; 
    }
    .ptpap-alert-success { background: #d1fae5; color: #065f46; }
    .ptpap-alert-warning { background: #fef3c7; color: #92400e; }
    .ptpap-alert-error { background: #fee2e2; color: #991b1b; }
    .ptpap-alert-info { background: #dbeafe; color: #1e40af; }
    
    /* Progress */
    .ptpap-progress {
        height: 8px;
        background: #e5e7eb;
        border-radius: 4px;
        overflow: hidden;
    }
    .ptpap-progress-bar {
        height: 100%;
        background: var(--ptp-blue);
        transition: width 0.3s ease;
    }
    .ptpap-progress-bar.green { background: var(--ptp-green); }
    .ptpap-progress-bar.yellow { background: var(--ptp-yellow); }
    
    /* Misc */
    .ptpap-chart { height: 300px; }
    .ptpap-empty { text-align: center; padding: 40px; color: #9ca3af; }
    
    .ptpap-season-toggle { 
        display: inline-flex; 
        background: #f3f4f6; 
        border-radius: 8px; 
        padding: 4px; 
    }
    .ptpap-season-btn { 
        padding: 8px 16px; 
        border: none; 
        background: none; 
        font-size: 13px; 
        font-weight: 500; 
        cursor: pointer; 
        border-radius: 6px; 
        color: var(--ptp-gray); 
        text-decoration: none;
        transition: all 0.15s;
    }
    .ptpap-season-btn:hover { color: #111; }
    .ptpap-season-btn.active { 
        background: #fff; 
        color: var(--ptp-black); 
        box-shadow: 0 1px 3px rgba(0,0,0,0.1); 
    }
    
    /* Status Indicators */
    .ptpap-status-dot {
        display: inline-block;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        margin-right: 6px;
    }
    .ptpap-status-dot.green { background: var(--ptp-green); }
    .ptpap-status-dot.yellow { background: var(--ptp-yellow); }
    .ptpap-status-dot.red { background: var(--ptp-red); }
    .ptpap-status-dot.gray { background: #9ca3af; }
    
    /* Coach Card */
    .ptpap-coach-card {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .ptpap-coach-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--ptp-yellow), #f59e0b);
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        color: var(--ptp-black);
        font-size: 14px;
    }
    .ptpap-coach-info .name {
        font-weight: 600;
        color: var(--ptp-black);
    }
    .ptpap-coach-info .email {
        font-size: 12px;
        color: var(--ptp-gray);
    }
    
    /* Modal */
    .ptpap-modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0,0,0,0.5);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 100000;
    }
    .ptpap-modal {
        background: #fff;
        border-radius: 16px;
        padding: 32px;
        max-width: 600px;
        width: 90%;
        max-height: 90vh;
        overflow-y: auto;
    }
    .ptpap-modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 24px;
    }
    .ptpap-modal-header h2 {
        margin: 0;
        font-size: 20px;
    }
    .ptpap-modal-close {
        background: none;
        border: none;
        font-size: 24px;
        cursor: pointer;
        color: var(--ptp-gray);
        padding: 0;
        line-height: 1;
    }
    
    /* Data Attributes */
    [data-tooltip] {
        position: relative;
        cursor: help;
    }
    [data-tooltip]:hover::after {
        content: attr(data-tooltip);
        position: absolute;
        bottom: 100%;
        left: 50%;
        transform: translateX(-50%);
        background: var(--ptp-black);
        color: #fff;
        padding: 6px 12px;
        border-radius: 6px;
        font-size: 12px;
        white-space: nowrap;
        z-index: 1000;
    }
    
    /* Tax-specific styles */
    .ptpap-tax-checklist {
        list-style: none;
        padding: 0;
        margin: 0;
    }
    .ptpap-tax-checklist li {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 8px 0;
        border-bottom: 1px solid #f3f4f6;
    }
    .ptpap-tax-checklist li:last-child {
        border-bottom: none;
    }
    .ptpap-check-icon {
        width: 20px;
        height: 20px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
    }
    .ptpap-check-icon.done {
        background: #d1fae5;
        color: #065f46;
    }
    .ptpap-check-icon.pending {
        background: #fef3c7;
        color: #92400e;
    }
    .ptpap-check-icon.missing {
        background: #fee2e2;
        color: #991b1b;
    }
    </style>
    <?php
});
