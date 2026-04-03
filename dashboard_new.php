<?php
require_once 'config.php';
require_once 'dashboard_functions.php';
requireLogin();

// Get dashboard statistics
$stats = getDashboardStats();

// Render dashboard
echo renderDashboardHeader('Dashboard');
?>

<div class="container-fluid">
    <div class="row">
        <?php echo renderSidebar('dashboard'); ?>
        
        <div class="col-md-10 main-content p-4">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-tachometer-alt me-2"></i>Dashboard</h2>
                <div class="text-muted">
                    <i class="fas fa-clock me-1"></i>
                    <?php echo date('l, F j, Y h:i A'); ?>
                </div>
            </div>
            
            <!-- Statistics Cards -->
            <div class="row mb-4">
                <?php 
                echo renderStatCard(
                    'Total Products', 
                    $stats['totalProducts'], 
                    'fas fa-box', 
                    'total'
                );
                
                echo renderStatCard(
                    'Low Stock Items', 
                    $stats['lowStockProducts'], 
                    'fas fa-exclamation-triangle', 
                    'warning'
                );
                
                echo renderStatCard(
                    'Today\'s Sales', 
                    $stats['todaySales']['total_transactions'], 
                    'fas fa-shopping-cart', 
                    'out',
                    formatCurrency($stats['todaySales']['total_sales'])
                );
                
                echo renderStatCard(
                    'Pending Orders', 
                    $stats['pendingOrders'], 
                    'fas fa-clipboard-list', 
                    'orders'
                );
                ?>
            </div>
            
            <!-- Alert Cards for Critical Issues -->
            <?php if ($stats['expiredProducts'] > 0 || $stats['expiringSoonProducts'] > 0): ?>
            <div class="row mb-4">
                <?php 
                if ($stats['expiredProducts'] > 0) {
                    echo renderStatCard(
                        'Expired Products', 
                        $stats['expiredProducts'], 
                        'fas fa-times-circle', 
                        'danger'
                    );
                }
                
                if ($stats['expiringSoonProducts'] > 0) {
                    echo renderStatCard(
                        'Expiring Soon', 
                        $stats['expiringSoonProducts'], 
                        'fas fa-clock', 
                        'warning'
                    );
                }
                ?>
            </div>
            <?php endif; ?>
            
            <!-- Charts and Tables -->
            <div class="row">
                <div class="col-md-8">
                    <?php echo renderSalesChart($stats['monthlySales']); ?>
                </div>
                <div class="col-md-4">
                    <?php echo renderRecentSalesTable($stats['recentSales']); ?>
                </div>
            </div>
            
            <div class="row mt-4">
                <div class="col-12">
                    <?php echo renderLowStockTable($stats['lowStockItems']); ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php echo renderDashboardFooter(); ?>
