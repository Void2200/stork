<?php
require_once 'config.php';
requireLogin();

// Get basic statistics with enhanced notifications
try {
    // Total products
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM products WHERE is_active = TRUE");
    $totalProducts = $stmt->fetch()['total'];
    
    // Low stock products
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM products 
        WHERE quantity_in_stock <= minimum_stock_level AND is_active = TRUE
    ");
    $lowStockProducts = $stmt->fetch()['total'];
    
    // Expired products
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM products 
        WHERE expiry_date < CURDATE() AND is_active = TRUE
    ");
    $expiredProducts = $stmt->fetch()['total'];
    
    // Products expiring soon (7 days)
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM products 
        WHERE expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) 
        AND is_active = TRUE
    ");
    $nearExpiryProducts = $stmt->fetch()['total'];
    
    // Slow moving products
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM products 
        WHERE (last_sale_date IS NULL OR DATEDIFF(CURDATE(), last_sale_date) > 30) 
        AND is_active = TRUE
    ");
    $slowMovingProducts = $stmt->fetch()['total'];
    
    // Today's sales
    $stmt = $pdo->query("
        SELECT COUNT(*) as total_transactions, SUM(total_amount) as total_sales
        FROM sales 
        WHERE DATE(sale_date) = CURDATE()
    ");
    $todaySales = $stmt->fetch();
    
    // Pending purchase orders
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM purchase_orders 
        WHERE status = 'pending'
    ");
    $pendingOrders = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Dashboard error: " . $e->getMessage());
    $totalProducts = $lowStockProducts = $expiredProducts = $nearExpiryProducts = $slowMovingProducts = 0;
    $todaySales = ['total_transactions' => 0, 'total_sales' => 0];
    $pendingOrders = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    
    <!-- Modern Admin Theme -->
    <style>
        :root {
            --primary-color: #4e73df;
            --secondary-color: #858796;
            --success-color: #1cc88a;
            --info-color: #36b9cc;
            --warning-color: #f6c23e;
            --danger-color: #e74a3b;
            --light-color: #f8f9fc;
            --dark-color: #5a5c69;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Nunito', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background-color: var(--light-color);
            min-height: 100vh;
        }
        
        /* Sidebar */
        .sidebar {
            width: 250px;
            min-height: 100vh;
            background: linear-gradient(180deg, #4e73df 10%, #224abe 100%);
            position: fixed;
            top: 0;
            left: 0;
            z-index: 100;
            transition: all 0.3s;
        }
        
        .sidebar-brand {
            height: 65px;
            display: flex;
            align-items: center;
            padding: 0 1rem;
            background: rgba(0,0,0,0.1);
            color: white;
            text-decoration: none;
            font-weight: 700;
            font-size: 1.1rem;
        }
        
        .sidebar-brand i {
            margin-right: 0.5rem;
        }
        
        .sidebar-menu {
            padding: 1rem 0;
        }
        
        .sidebar-item {
            margin-bottom: 0.25rem;
        }
        
        .sidebar-link {
            display: flex;
            align-items: center;
            padding: 0.75rem 1rem;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.3s;
            font-size: 0.9rem;
        }
        
        .sidebar-link:hover,
        .sidebar-link.active {
            color: white;
            background: rgba(255,255,255,0.1);
        }
        
        .sidebar-link i {
            width: 30px;
            margin-right: 0.5rem;
            text-align: center;
        }
        
        /* Main Content */
        .main-content {
            margin-left: 250px;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        
        /* Top Bar */
        .topbar {
            height: 65px;
            background: white;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58,59,69,0.15);
            display: flex;
            align-items: center;
            padding: 0 1.5rem;
            justify-content: space-between;
        }
        
        .topbar-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--dark-color);
        }
        
        .topbar-user {
            display: flex;
            align-items: center;
        }
        
        .user-dropdown {
            background: none;
            border: none;
            color: var(--dark-color);
            font-weight: 500;
            padding: 0.5rem 1rem;
            border-radius: 0.35rem;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .user-dropdown:hover {
            background: var(--light-color);
        }
        
        /* Dashboard Content */
        .dashboard-content {
            padding: 2rem;
            flex: 1;
        }
        
        /* Cards */
        .dashboard-card {
            background: white;
            border: none;
            border-radius: 0.5rem;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58,59,69,0.15);
            margin-bottom: 1.5rem;
            transition: all 0.3s;
        }
        
        .dashboard-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.25rem 2rem 0 rgba(58,59,69,0.2);
        }
        
        .card-header-custom {
            background: none;
            border-bottom: 1px solid #e3e6f0;
            padding: 1rem 1.25rem;
            font-weight: 600;
            color: var(--dark-color);
        }
        
        /* Stat Cards */
        .stat-card {
            border-left: 0.25rem solid;
            background: white;
            padding: 1.5rem;
            border-radius: 0.5rem;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58,59,69,0.15);
            transition: all 0.3s;
            cursor: pointer;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.25rem 2rem 0 rgba(58,59,69,0.2);
        }
        
        .stat-card.primary { border-left-color: var(--primary-color); }
        .stat-card.success { border-left-color: var(--success-color); }
        .stat-card.info { border-left-color: var(--info-color); }
        .stat-card.warning { border-left-color: var(--warning-color); }
        
        .stat-icon {
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }
        
        .stat-icon.primary { color: var(--primary-color); }
        .stat-icon.success { color: var(--success-color); }
        .stat-icon.info { color: var(--info-color); }
        .stat-icon.warning { color: var(--warning-color); }
        
        .stat-number {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--dark-color);
            margin: 0;
        }
        
        .stat-label {
            font-size: 0.8rem;
            color: var(--secondary-color);
            text-transform: uppercase;
            font-weight: 400;
        }
        
        /* Tables */
        .table-custom {
            background: white;
            border-radius: 0.5rem;
            overflow: hidden;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58,59,69,0.15);
        }
        
        .table-custom thead th {
            background: var(--light-color);
            border-bottom: 1px solid #e3e6f0;
            font-weight: 600;
            color: var(--dark-color);
            text-transform: uppercase;
            font-size: 0.85rem;
            padding: 1rem;
        }
        
        .table-custom tbody td {
            padding: 1rem;
            border-bottom: 1px solid #e3e6f0;
            vertical-align: middle;
        }
        
        .table-custom tbody tr:hover {
            background: var(--light-color);
        }
        
        /* Buttons */
        .btn-custom {
            padding: 0.5rem 1rem;
            border-radius: 0.35rem;
            font-weight: 500;
            font-size: 0.875rem;
            transition: all 0.3s;
            border: none;
        }
        
        .btn-custom:hover {
            transform: translateY(-1px);
        }
        
        .btn-primary-custom { background: var(--primary-color); color: white; }
        .btn-success-custom { background: var(--success-color); color: white; }
        .btn-warning-custom { background: var(--warning-color); color: white; }
        .btn-info-custom { background: var(--info-color); color: white; }
        
        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.show {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .dashboard-content {
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <a href="dashboard.php" class="sidebar-brand">
            <i class="fas fa-store"></i>
            <?php echo APP_NAME; ?>
        </a>
        
        <nav class="sidebar-menu">
            <div class="sidebar-item">
                <a href="dashboard.php" class="sidebar-link active">
                    <i class="fas fa-tachometer-alt"></i>
                    Dashboard
                </a>
            </div>
            <div class="sidebar-item">
                <a href="pos.php" class="sidebar-link">
                    <i class="fas fa-cash-register"></i>
                    Point of Sale
                </a>
            </div>
            <div class="sidebar-item">
                <a href="products.php" class="sidebar-link">
                    <i class="fas fa-box"></i>
                    Products
                </a>
            </div>
            <div class="sidebar-item">
                <a href="inventory.php" class="sidebar-link">
                    <i class="fas fa-warehouse"></i>
                    Inventory
                </a>
            </div>
            <div class="sidebar-item">
                <a href="purchase_orders.php" class="sidebar-link">
                    <i class="fas fa-shopping-cart"></i>
                    Purchase Orders
                </a>
            </div>
            <div class="sidebar-item">
                <a href="sales.php" class="sidebar-link">
                    <i class="fas fa-chart-line"></i>
                    Sales
                </a>
            </div>
            <div class="sidebar-item">
                <a href="reports.php" class="sidebar-link">
                    <i class="fas fa-file-alt"></i>
                    Reports
                </a>
            </div>
            <?php if (hasRole('admin')): ?>
            <div class="sidebar-item">
                <a href="users.php" class="sidebar-link">
                    <i class="fas fa-users"></i>
                    Users
                </a>
            </div>
            <div class="sidebar-item">
                <a href="settings.php" class="sidebar-link">
                    <i class="fas fa-cog"></i>
                    Settings
                </a>
            </div>
            <div class="sidebar-item">
                <a href="admin_dashboard.php" class="sidebar-link">
                    <i class="fas fa-shield-alt"></i>
                    Admin Panel
                </a>
            </div>
            <?php endif; ?>
            <div class="sidebar-item">
                <a href="logout.php" class="sidebar-link">
                    <i class="fas fa-sign-out-alt"></i>
                    Logout
                </a>
            </div>
        </nav>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Bar -->
        <div class="topbar">
            <div class="topbar-title">
                <i class="fas fa-tachometer-alt me-2"></i>
                Dashboard
            </div>
            <div class="topbar-user">
                <button class="user-dropdown">
                    <i class="fas fa-user-circle me-2"></i>
                    <?php echo $_SESSION['user']['full_name']; ?>
                    <i class="fas fa-chevron-down ms-2"></i>
                </button>
            </div>
        </div>
        
        <!-- Dashboard Content -->
        <div class="dashboard-content">
            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="stat-card primary" onclick="window.location.href='products.php'">
                        <div class="stat-icon primary">
                            <i class="fas fa-box"></i>
                        </div>
                        <div class="stat-number"><?php echo $totalProducts; ?></div>
                        <div class="stat-label">Total Products</div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="stat-card success" onclick="window.location.href='inventory.php'">
                        <div class="stat-icon success">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <div class="stat-number"><?php echo $lowStockProducts; ?></div>
                        <div class="stat-label">Low Stock Items</div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="stat-card info" onclick="window.location.href='sales.php'">
                        <div class="stat-icon info">
                            <i class="fas fa-shopping-cart"></i>
                        </div>
                        <div class="stat-number"><?php echo $todaySales['total_transactions']; ?></div>
                        <div class="stat-label">Today's Sales</div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="stat-card warning" onclick="window.location.href='purchase_orders.php'">
                        <div class="stat-icon warning">
                            <i class="fas fa-clipboard-list"></i>
                        </div>
                        <div class="stat-number"><?php echo $pendingOrders; ?></div>
                        <div class="stat-label">Pending Orders</div>
                    </div>
                </div>
            </div>
            
            <!-- Alert Notifications -->
            <?php if ($expiredProducts > 0 || $nearExpiryProducts > 0 || $slowMovingProducts > 0): ?>
            <div class="row mb-4">
                <div class="col-12">
                    <div class="dashboard-card">
                        <div class="card-header-custom">
                            <i class="fas fa-bell"></i> Critical Alerts & Notifications
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <?php if ($expiredProducts > 0): ?>
                                <div class="col-md-4 mb-3">
                                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                        <strong><?php echo $expiredProducts; ?></strong> Expired Products
                                        <br><small>Products that have expired and need immediate attention</small>
                                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if ($nearExpiryProducts > 0): ?>
                                <div class="col-md-4 mb-3">
                                    <div class="alert alert-warning alert-dismissible fade show" role="alert">
                                        <i class="fas fa-clock me-2"></i>
                                        <strong><?php echo $nearExpiryProducts; ?></strong> Expiring Soon
                                        <br><small>Products expiring within the next 7 days</small>
                                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if ($slowMovingProducts > 0): ?>
                                <div class="col-md-4 mb-3">
                                    <div class="alert alert-info alert-dismissible fade show" role="alert">
                                        <i class="fas fa-chart-line me-2"></i>
                                        <strong><?php echo $slowMovingProducts; ?></strong> Slow Moving
                                        <br><small>Products with no sales in the last 30 days</small>
                                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Tables Row -->
            <div class="row">
                <!-- Recent Sales -->
                <div class="col-xl-6 col-lg-12 mb-4">
                    <div class="dashboard-card">
                        <div class="card-header-custom">
                            Recent Sales
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-custom mb-0">
                                    <thead>
                                        <tr>
                                            <th>Receipt #</th>
                                            <th>Amount</th>
                                            <th>Time</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        try {
                                            $stmt = $pdo->query("
                                                SELECT receipt_number, total_amount, created_at
                                                FROM sales 
                                                WHERE DATE(sale_date) = CURDATE()
                                                ORDER BY created_at DESC 
                                                LIMIT 5
                                            ");
                                            $recentSales = $stmt->fetchAll();
                                            
                                            if (empty($recentSales)) {
                                                echo '<tr><td colspan="3" class="text-center">No sales today</td></tr>';
                                            } else {
                                                foreach ($recentSales as $sale) {
                                                    echo '<tr>';
                                                    echo '<td>' . htmlspecialchars($sale['receipt_number']) . '</td>';
                                                    echo '<td>' . formatCurrency($sale['total_amount']) . '</td>';
                                                    echo '<td>' . date('H:i', strtotime($sale['created_at'])) . '</td>';
                                                    echo '</tr>';
                                                }
                                            }
                                        } catch (PDOException $e) {
                                            echo '<tr><td colspan="3" class="text-center">Error loading sales</td></tr>';
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Low Stock Items -->
                <div class="col-xl-6 col-lg-12 mb-4">
                    <div class="dashboard-card">
                        <div class="card-header-custom">
                            Low Stock Items
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-custom mb-0">
                                    <thead>
                                        <tr>
                                            <th>Product</th>
                                            <th>Stock</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        try {
                                            $stmt = $pdo->query("
                                                SELECT name, quantity_in_stock, minimum_stock_level
                                                FROM products 
                                                WHERE quantity_in_stock <= minimum_stock_level AND is_active = TRUE
                                                ORDER BY quantity_in_stock ASC
                                                LIMIT 5
                                            ");
                                            $lowStockItems = $stmt->fetchAll();
                                            
                                            if (empty($lowStockItems)) {
                                                echo '<tr><td colspan="3" class="text-center">No low stock items</td></tr>';
                                            } else {
                                                foreach ($lowStockItems as $item) {
                                                    echo '<tr>';
                                                    echo '<td>' . htmlspecialchars($item['name']) . '</td>';
                                                    echo '<td>';
                                                    echo '<span class="badge bg-' . ($item['quantity_in_stock'] == 0 ? 'danger' : 'warning') . '">';
                                                    echo $item['quantity_in_stock'];
                                                    echo '</span>';
                                                    echo '</td>';
                                                    echo '<td>Min: ' . $item['minimum_stock_level'] . '</td>';
                                                    echo '</tr>';
                                                }
                                            }
                                        } catch (PDOException $e) {
                                            echo '<tr><td colspan="3" class="text-center">Error loading items</td></tr>';
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div class="row">
                <div class="col-12">
                    <div class="dashboard-card">
                        <div class="card-header-custom">
                            Quick Actions
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-3 mb-2">
                                    <a href="pos.php" class="btn btn-custom btn-primary-custom w-100">
                                        <i class="fas fa-cash-register me-2"></i>
                                        New Sale
                                    </a>
                                </div>
                                <div class="col-md-3 mb-2">
                                    <a href="products.php?action=add" class="btn btn-custom btn-success-custom w-100">
                                        <i class="fas fa-plus me-2"></i>
                                        Add Product
                                    </a>
                                </div>
                                <div class="col-md-3 mb-2">
                                    <a href="purchase_orders.php?action=add" class="btn btn-custom btn-warning-custom w-100">
                                        <i class="fas fa-plus me-2"></i>
                                        New Purchase Order
                                    </a>
                                </div>
                                <div class="col-md-3 mb-2">
                                    <a href="reports.php" class="btn btn-custom btn-info-custom w-100">
                                        <i class="fas fa-chart-bar me-2"></i>
                                        View Reports
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Show critical alerts on page load
            <?php if ($expiredProducts > 0): ?>
            Swal.fire({
                title: 'Critical: Expired Products!',
                html: 'You have <strong><?php echo $expiredProducts; ?></strong> expired products that need immediate attention!<br><br>These products should be removed from inventory immediately.',
                icon: 'error',
                confirmButtonColor: '#e74a3b',
                confirmButtonText: 'View Products',
                showCancelButton: true,
                cancelButtonText: 'Dismiss'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'products.php';
                }
            });
            <?php elseif ($nearExpiryProducts > 0): ?>
            Swal.fire({
                title: 'Warning: Products Expiring Soon!',
                html: 'You have <strong><?php echo $nearExpiryProducts; ?></strong> products expiring in the next 7 days.<br><br>Consider running promotions or discounts.',
                icon: 'warning',
                confirmButtonColor: '#f6c23e',
                confirmButtonText: 'View Products',
                showCancelButton: true,
                cancelButtonText: 'Dismiss'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'products.php';
                }
            });
            <?php endif; ?>
            
            console.log('Modern Dashboard loaded with SweetAlert notifications!');
        });
    </script>
</body>
</html>
