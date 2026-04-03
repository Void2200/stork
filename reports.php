<?php
require_once 'config.php';
requireLogin();

// Handle report actions
$action = $_GET['action'] ?? 'dashboard';
$message = '';
$error = '';

switch ($action) {
    case 'sales':
        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? date('Y-m-d');
        
        // Get sales report data
        $stmt = $pdo->prepare("
            SELECT DATE(created_at) as date, COUNT(*) as total_sales, SUM(total_amount) as total_revenue
            FROM sales 
            WHERE created_at BETWEEN ? AND ? AND payment_status = 'paid'
            GROUP BY DATE(created_at)
            ORDER BY date DESC
        ");
        $stmt->execute([$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        $dailySales = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get top selling products
        $stmt = $pdo->prepare("
            SELECT p.name, SUM(si.quantity) as total_sold, SUM(si.total_price) as total_revenue
            FROM sale_items si
            JOIN sales s ON si.sale_id = s.id
            JOIN products p ON si.product_id = p.id
            WHERE s.created_at BETWEEN ? AND ? AND s.payment_status = 'paid'
            GROUP BY p.id, p.name
            ORDER BY total_sold DESC
            LIMIT 10
        ");
        $stmt->execute([$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        $topProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get sales by category
        $stmt = $pdo->prepare("
            SELECT c.name, SUM(si.quantity) as total_sold, SUM(si.total_price) as total_revenue
            FROM sale_items si
            JOIN sales s ON si.sale_id = s.id
            JOIN products p ON si.product_id = p.id
            JOIN categories c ON p.category_id = c.id
            WHERE s.created_at BETWEEN ? AND ? AND s.payment_status = 'paid'
            GROUP BY c.id, c.name
            ORDER BY total_revenue DESC
        ");
        $stmt->execute([$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        $categorySales = $stmt->fetchAll(PDO::FETCH_ASSOC);
        break;
        
    case 'inventory':
        // Get low stock products
        $stmt = $pdo->query("
            SELECT p.*, c.name as category_name 
            FROM products p 
            LEFT JOIN categories c ON p.category_id = c.id 
            WHERE p.quantity_in_stock <= p.minimum_stock_level AND p.is_active = TRUE
            ORDER BY p.quantity_in_stock ASC
        ");
        $lowStockProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get inventory value
        $stmt = $pdo->query("
            SELECT SUM(quantity_in_stock * cost_price) as total_value,
                   SUM(quantity_in_stock * selling_price) as total_retail_value,
                   COUNT(*) as total_products
            FROM products WHERE is_active = TRUE
        ");
        $inventoryStats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get products by category
        $stmt = $pdo->query("
            SELECT c.name, COUNT(p.id) as product_count, SUM(p.quantity_in_stock) as total_stock
            FROM categories c
            LEFT JOIN products p ON c.id = p.category_id AND p.is_active = TRUE
            GROUP BY c.id, c.name
            ORDER BY product_count DESC
        ");
        $categoryInventory = $stmt->fetchAll(PDO::FETCH_ASSOC);
        break;
        
    case 'financial':
        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? date('Y-m-d');
        
        // Get revenue summary
        $stmt = $pdo->prepare("
            SELECT 
                SUM(total_amount) as total_revenue,
                COUNT(*) as total_transactions,
                AVG(total_amount) as avg_transaction,
                SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END) as completed_revenue,
                SUM(CASE WHEN payment_status = 'refunded' THEN total_amount ELSE 0 END) as refunded_amount
            FROM sales 
            WHERE created_at BETWEEN ? AND ?
        ");
        $stmt->execute([$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        $financialSummary = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get payment methods summary
        $stmt = $pdo->prepare("
            SELECT payment_method, COUNT(*) as count, SUM(total_amount) as total
            FROM sales 
            WHERE created_at BETWEEN ? AND ? AND payment_status = 'paid'
            GROUP BY payment_method
            ORDER BY total DESC
        ");
        $stmt->execute([$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        $paymentMethods = $stmt->fetchAll(PDO::FETCH_ASSOC);
        break;
        
    case 'users':
        // Get user activity
        $stmt = $pdo->query("
            SELECT u.username, u.full_name, COUNT(al.id) as total_actions,
                   MAX(al.created_at) as last_activity
            FROM users u
            LEFT JOIN audit_logs al ON u.id = al.user_id
            GROUP BY u.id, u.username, u.full_name
            ORDER BY total_actions DESC
        ");
        $userActivity = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get login statistics
        $stmt = $pdo->query("
            SELECT DATE(created_at) as date, COUNT(*) as logins
            FROM user_sessions
            WHERE is_active = TRUE AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(created_at)
            ORDER BY date DESC
        ");
        $loginStats = $stmt->fetchAll(PDO::FETCH_ASSOC);
        break;
        
    case 'dashboard':
    default:
        // Get today's summary
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_sales,
                SUM(total_amount) as total_revenue,
                AVG(total_amount) as avg_sale
            FROM sales 
            WHERE DATE(created_at) = CURDATE() AND payment_status = 'paid'
        ");
        $todaySummary = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get this month summary
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_sales,
                SUM(total_amount) as total_revenue,
                AVG(total_amount) as avg_sale
            FROM sales 
            WHERE MONTH(created_at) = MONTH(CURDATE()) 
            AND YEAR(created_at) = YEAR(CURDATE()) 
            AND payment_status = 'paid'
        ");
        $monthSummary = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get recent sales
        $stmt = $pdo->query("
            SELECT s.receipt_number, s.total_amount, u.username, s.created_at
            FROM sales s
            LEFT JOIN users u ON s.cashier_id = u.id
            WHERE s.payment_status = 'paid'
            ORDER BY s.created_at DESC
            LIMIT 5
        ");
        $recentSales = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get low stock count
        $stmt = $pdo->query("
            SELECT COUNT(*) as count
            FROM products 
            WHERE quantity_in_stock <= minimum_stock_level AND is_active = TRUE
        ");
        $lowStockCount = $stmt->fetch()['count'];
        break;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 12px 20px;
            margin: 2px 0;
            border-radius: 8px;
            transition: all 0.3s;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background: rgba(255, 255, 255, 0.2);
            color: white;
        }
        .main-content {
            background: #f8f9fa;
            min-height: 100vh;
        }
        .content-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            transition: transform 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include 'includes/sidebar.php'; ?>

            <!-- Main Content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <!-- Header -->
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3">
                    <h1 class="h2">Reports & Analytics</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="btn-group me-2">
                            <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
                                <i class="fas fa-print me-1"></i> Print
                            </button>
                            <button type="button" class="btn btn-outline-secondary" onclick="exportReport()">
                                <i class="fas fa-download me-1"></i> Export
                            </button>
                        </div>
                    </div>
                </div>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Report Navigation -->
                <div class="content-card mb-4">
                    <ul class="nav nav-pills">
                        <li class="nav-item">
                            <a class="nav-link <?php echo $action === 'dashboard' ? 'active' : ''; ?>" 
                               href="reports.php?action=dashboard">
                                <i class="fas fa-chart-pie me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $action === 'sales' ? 'active' : ''; ?>" 
                               href="reports.php?action=sales">
                                <i class="fas fa-shopping-cart me-2"></i>Sales Report
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $action === 'inventory' ? 'active' : ''; ?>" 
                               href="reports.php?action=inventory">
                                <i class="fas fa-boxes me-2"></i>Inventory Report
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $action === 'financial' ? 'active' : ''; ?>" 
                               href="reports.php?action=financial">
                                <i class="fas fa-dollar-sign me-2"></i>Financial Report
                            </a>
                        </li>
                        <?php if (hasRole('admin')): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $action === 'users' ? 'active' : ''; ?>" 
                               href="reports.php?action=users">
                                <i class="fas fa-users me-2"></i>User Activity
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>

                <?php if ($action === 'dashboard'): ?>
                    <!-- Dashboard Overview -->
                    <div class="row mb-4">
                        <div class="col-md-3 mb-3">
                            <div class="stat-card text-center">
                                <i class="fas fa-calendar-day fa-2x text-primary mb-2"></i>
                                <h6>Today's Sales</h6>
                                <h4><?php echo $todaySummary['total_sales'] ?? 0; ?></h4>
                                <p class="text-muted"><?php echo formatCurrency($todaySummary['total_revenue'] ?? 0); ?></p>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card text-center">
                                <i class="fas fa-calendar-week fa-2x text-success mb-2"></i>
                                <h6>This Month</h6>
                                <h4><?php echo $monthSummary['total_sales'] ?? 0; ?></h4>
                                <p class="text-muted"><?php echo formatCurrency($monthSummary['total_revenue'] ?? 0); ?></p>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card text-center">
                                <i class="fas fa-exclamation-triangle fa-2x text-warning mb-2"></i>
                                <h6>Low Stock Items</h6>
                                <h4><?php echo $lowStockCount; ?></h4>
                                <p class="text-muted">Need restocking</p>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card text-center">
                                <i class="fas fa-box fa-2x text-info mb-2"></i>
                                <h6>Total Products</h6>
                                <h4><?php echo $inventoryStats['total_products'] ?? 0; ?></h4>
                                <p class="text-muted">In inventory</p>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="content-card">
                                <h6 class="mb-3">Recent Sales</h6>
                                <div class="table-responsive">
                                    <table class="table table-sm">
                                        <thead>
                                            <tr>
                                                <th>Receipt #</th>
                                                <th>Amount</th>
                                                <th>Cashier</th>
                                                <th>Time</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($recentSales as $sale): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($sale['receipt_number']); ?></td>
                                                    <td><?php echo formatCurrency($sale['total_amount']); ?></td>
                                                    <td><?php echo htmlspecialchars($sale['username'] ?? 'N/A'); ?></td>
                                                    <td><?php echo date('H:i', strtotime($sale['created_at'])); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="content-card">
                                <h6 class="mb-3">Quick Actions</h6>
                                <div class="d-grid gap-2">
                                    <a href="pos.php" class="btn btn-primary">
                                        <i class="fas fa-cash-register me-2"></i>New Sale
                                    </a>
                                    <a href="products.php" class="btn btn-outline-primary">
                                        <i class="fas fa-tag me-2"></i>Manage Products
                                    </a>
                                    <a href="inventory.php" class="btn btn-outline-primary">
                                        <i class="fas fa-boxes me-2"></i>Check Inventory
                                    </a>
                                    <a href="reports.php?action=sales" class="btn btn-outline-primary">
                                        <i class="fas fa-chart-line me-2"></i>View Sales Report
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                <?php elseif ($action === 'sales'): ?>
                    <!-- Sales Report -->
                    <div class="content-card mb-4">
                        <form method="GET" class="row g-3">
                            <input type="hidden" name="action" value="sales">
                            <div class="col-md-4">
                                <label class="form-label">Start Date</label>
                                <input type="date" class="form-control" name="start_date" 
                                       value="<?php echo htmlspecialchars($startDate); ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">End Date</label>
                                <input type="date" class="form-control" name="end_date" 
                                       value="<?php echo htmlspecialchars($endDate); ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">&nbsp;</label>
                                <div>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search me-2"></i>Generate Report
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="row">
                        <div class="col-md-8">
                            <div class="content-card">
                                <h6 class="mb-3">Daily Sales</h6>
                                <div class="table-responsive">
                                    <table class="table">
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Sales Count</th>
                                                <th>Revenue</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($dailySales as $sale): ?>
                                                <tr>
                                                    <td><?php echo date('M d, Y', strtotime($sale['date'])); ?></td>
                                                    <td><?php echo $sale['total_sales']; ?></td>
                                                    <td><?php echo formatCurrency($sale['total_revenue']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="content-card">
                                <h6 class="mb-3">Top Products</h6>
                                <div class="table-responsive">
                                    <table class="table table-sm">
                                        <thead>
                                            <tr>
                                                <th>Product</th>
                                                <th>Qty</th>
                                                <th>Revenue</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($topProducts as $product): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($product['name']); ?></td>
                                                    <td><?php echo $product['total_sold']; ?></td>
                                                    <td><?php echo formatCurrency($product['total_revenue']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                <?php elseif ($action === 'inventory'): ?>
                    <!-- Inventory Report -->
                    <div class="row">
                        <div class="col-md-8">
                            <div class="content-card">
                                <h6 class="mb-3">Low Stock Products</h6>
                                <div class="table-responsive">
                                    <table class="table">
                                        <thead>
                                            <tr>
                                                <th>Product</th>
                                                <th>Category</th>
                                                <th>Current Stock</th>
                                                <th>Min Stock</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($lowStockProducts as $product): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($product['name']); ?></td>
                                                    <td><?php echo htmlspecialchars($product['category_name'] ?? 'N/A'); ?></td>
                                                    <td>
                                                        <span class="badge bg-warning"><?php echo $product['quantity_in_stock']; ?></span>
                                                    </td>
                                                    <td><?php echo $product['minimum_stock_level']; ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="content-card">
                                <h6 class="mb-3">Inventory Summary</h6>
                                <div class="mb-3">
                                    <small class="text-muted">Total Value (Cost)</small>
                                    <h5><?php echo formatCurrency($inventoryStats['total_value'] ?? 0); ?></h5>
                                </div>
                                <div class="mb-3">
                                    <small class="text-muted">Total Value (Retail)</small>
                                    <h5><?php echo formatCurrency($inventoryStats['total_retail_value'] ?? 0); ?></h5>
                                </div>
                                <div>
                                    <small class="text-muted">Total Products</small>
                                    <h5><?php echo $inventoryStats['total_products'] ?? 0; ?></h5>
                                </div>
                            </div>
                        </div>
                    </div>

                <?php elseif ($action === 'financial'): ?>
                    <!-- Financial Report -->
                    <div class="content-card mb-4">
                        <form method="GET" class="row g-3">
                            <input type="hidden" name="action" value="financial">
                            <div class="col-md-4">
                                <label class="form-label">Start Date</label>
                                <input type="date" class="form-control" name="start_date" 
                                       value="<?php echo htmlspecialchars($startDate); ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">End Date</label>
                                <input type="date" class="form-control" name="end_date" 
                                       value="<?php echo htmlspecialchars($endDate); ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">&nbsp;</label>
                                <div>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search me-2"></i>Generate Report
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="stat-card text-center">
                                <h6>Total Revenue</h6>
                                <h5><?php echo formatCurrency($financialSummary['total_revenue'] ?? 0); ?></h5>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card text-center">
                                <h6>Transactions</h6>
                                <h5><?php echo $financialSummary['total_transactions'] ?? 0; ?></h5>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card text-center">
                                <h6>Average Sale</h6>
                                <h5><?php echo formatCurrency($financialSummary['avg_transaction'] ?? 0); ?></h5>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-card text-center">
                                <h6>Refunded</h6>
                                <h5><?php echo formatCurrency($financialSummary['refunded_amount'] ?? 0); ?></h5>
                            </div>
                        </div>
                    </div>

                    <div class="content-card">
                        <h6 class="mb-3">Payment Methods</h6>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Payment Method</th>
                                        <th>Count</th>
                                        <th>Total Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($paymentMethods as $method): ?>
                                        <tr>
                                            <td><?php echo ucfirst($method['payment_method']); ?></td>
                                            <td><?php echo $method['count']; ?></td>
                                            <td><?php echo formatCurrency($method['total']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php elseif ($action === 'users'): ?>
                    <!-- User Activity Report -->
                    <div class="content-card">
                        <h6 class="mb-3">User Activity</h6>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Total Actions</th>
                                        <th>Last Activity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($userActivity as $user): ?>
                                        <tr>
                                            <td>
                                                <?php echo htmlspecialchars($user['full_name']); ?>
                                                <small class="text-muted d-block"><?php echo htmlspecialchars($user['username']); ?></small>
                                            </td>
                                            <td><?php echo $user['total_actions']; ?></td>
                                            <td><?php echo $user['last_activity'] ? date('M d, Y H:i', strtotime($user['last_activity'])) : 'Never'; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function exportReport() {
            // Simple export functionality - can be enhanced
            window.print();
        }
    </script>
</body>
</html>
