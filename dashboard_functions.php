<?php
require_once 'config.php';

// Get unread notifications
function getUnreadNotifications($userId) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM notifications 
            WHERE user_id = ? AND is_read = FALSE 
            ORDER BY created_at DESC 
            LIMIT 5
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Notifications error: " . $e->getMessage());
        return [];
    }
}

// Dashboard Functions
function getDashboardStats() {
    global $pdo;
    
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
            WHERE expiry_date IS NOT NULL 
            AND expiry_date < CURDATE() 
            AND is_active = TRUE
        ");
        $expiredProducts = $stmt->fetch()['total'];
        
        // Expiring soon (next 7 days)
        $stmt = $pdo->query("
            SELECT COUNT(*) as total 
            FROM products 
            WHERE expiry_date IS NOT NULL 
            AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
            AND is_active = TRUE
        ");
        $expiringSoonProducts = $stmt->fetch()['total'];
        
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
        
        // Recent sales (last 5)
        $stmt = $pdo->query("
            SELECT s.receipt_number, s.total_amount, s.sale_date, u.full_name as cashier_name
            FROM sales s
            JOIN users u ON s.cashier_id = u.id
            ORDER BY s.sale_date DESC
            LIMIT 5
        ");
        $recentSales = $stmt->fetchAll();
        
        // Low stock items
        $stmt = $pdo->query("
            SELECT name, quantity_in_stock, minimum_stock_level
            FROM products 
            WHERE quantity_in_stock <= minimum_stock_level AND is_active = TRUE
            ORDER BY quantity_in_stock ASC
            LIMIT 5
        ");
        $lowStockItems = $stmt->fetchAll();
        
        // Monthly sales for chart
        $stmt = $pdo->query("
            SELECT DATE_FORMAT(sale_date, '%Y-%m') as month, SUM(total_amount) as total
            FROM sales 
            WHERE sale_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
            GROUP BY DATE_FORMAT(sale_date, '%Y-%m')
            ORDER BY month
        ");
        $monthlySales = $stmt->fetchAll();
        
        return [
            'totalProducts' => $totalProducts,
            'lowStockProducts' => $lowStockProducts,
            'expiredProducts' => $expiredProducts,
            'expiringSoonProducts' => $expiringSoonProducts,
            'todaySales' => $todaySales,
            'pendingOrders' => $pendingOrders,
            'recentSales' => $recentSales,
            'lowStockItems' => $lowStockItems,
            'monthlySales' => $monthlySales
        ];
        
    } catch (PDOException $e) {
        error_log("Dashboard data error: " . $e->getMessage());
        return [
            'totalProducts' => 0,
            'lowStockProducts' => 0,
            'expiredProducts' => 0,
            'expiringSoonProducts' => 0,
            'todaySales' => ['total_transactions' => 0, 'total_sales' => 0],
            'pendingOrders' => 0,
            'recentSales' => [],
            'lowStockItems' => [],
            'monthlySales' => []
        ];
    }
}

function renderDashboardHeader($title) {
    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title><?php echo $title; ?> - <?php echo APP_NAME; ?></title>
        <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
        <link href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css' rel='stylesheet'>
        <script src='https://cdn.jsdelivr.net/npm/chart.js'></script>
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
            .stat-card {
                background: white;
                border-radius: 15px;
                padding: 25px;
                box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
                transition: transform 0.3s;
            }
            .stat-card:hover {
                transform: translateY(-5px);
            }
            .stat-icon {
                width: 60px;
                height: 60px;
                border-radius: 15px;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 1.2rem;
                color: white;
            }
            .stat-icon.total { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
            .stat-icon.stock { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); }
            .stat-icon.out { background: linear-gradient(135deg, #fa709a 0%, #fee140 100%); }
            .stat-icon.low { background: linear-gradient(135deg, #30cfd0 0%, #330867 100%); }
            .stat-icon.danger { background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%); }
            .stat-icon.warning { background: linear-gradient(135deg, #f39c12 0%, #e67e22 100%); }
            .stat-icon.orders { background: linear-gradient(135deg, #3498db 0%, #2980b9 100%); }
            .stat-icon.value { background: linear-gradient(135deg, #27ae60 0%, #229954 100%); }
            .content-card {
                background: white;
                border-radius: 10px;
                padding: 20px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.1);
                margin-bottom: 20px;
            }
            .table-container {
                background: white;
                border-radius: 10px;
                padding: 20px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            }
            .notification-badge {
                position: absolute;
                top: -5px;
                right: -5px;
                background: #dc3545;
                color: white;
                border-radius: 50%;
                width: 20px;
                height: 20px;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 12px;
            }
            .user-avatar {
                width: 35px;
                height: 35px;
                border-radius: 50%;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                display: flex;
                align-items: center;
                justify-content: center;
                color: white;
                font-weight: bold;
            }
        </style>
    </head>
    <body>
    <?php
    return ob_get_clean();
}

function renderSidebar($currentPage) {
    $user = getCurrentUser();
    
    ob_start();
    ?>
    <div class='col-md-2 sidebar p-0'>
        <div class='p-3'>
            <h4><i class='fas fa-store me-2'></i><?php echo APP_NAME; ?></h4>
        </div>
        <nav class='nav flex-column p-3'>
            <a href='dashboard.php' class='nav-link <?php echo $currentPage == 'dashboard' ? 'active' : ''; ?>'>
                <i class='fas fa-tachometer-alt me-2'></i>Dashboard
            </a>
            <a href='pos.php' class='nav-link <?php echo $currentPage == 'pos' ? 'active' : ''; ?>'>
                <i class='fas fa-cash-register me-2'></i>Point of Sale
            </a>
            <a href='products.php' class='nav-link <?php echo $currentPage == 'products' ? 'active' : ''; ?>'>
                <i class='fas fa-box me-2'></i>Products
            </a>
            <a href='inventory.php' class='nav-link <?php echo $currentPage == 'inventory' ? 'active' : ''; ?>'>
                <i class='fas fa-warehouse me-2'></i>Inventory
            </a>
            <a href='purchase_orders.php' class='nav-link <?php echo $currentPage == 'purchase_orders' ? 'active' : ''; ?>'>
                <i class='fas fa-shopping-cart me-2'></i>Purchase Orders
            </a>
            <a href='sales.php' class='nav-link <?php echo $currentPage == 'sales' ? 'active' : ''; ?>'>
                <i class='fas fa-chart-line me-2'></i>Sales
            </a>
            <a href='reports.php' class='nav-link <?php echo $currentPage == 'reports' ? 'active' : ''; ?>'>
                <i class='fas fa-file-alt me-2'></i>Reports
            </a>
            <?php if (hasRole('admin')): ?>
                <a href='users.php' class='nav-link <?php echo $currentPage == 'users' ? 'active' : ''; ?>'>
                    <i class='fas fa-users me-2'></i>Users
                </a>
                <a href='suppliers.php' class='nav-link <?php echo $currentPage == 'suppliers' ? 'active' : ''; ?>'>
                    <i class='fas fa-truck me-2'></i>Suppliers
                </a>
                <a href='settings.php' class='nav-link <?php echo $currentPage == 'settings' ? 'active' : ''; ?>'>
                    <i class='fas fa-cog me-2'></i>Settings
                </a>
            <?php endif; ?>
            
            <div class='mt-auto pt-3 border-top border-light'>
                <div class='dropdown'>
                    <button class='btn btn-link text-white dropdown-toggle' type='button' data-bs-toggle='dropdown'>
                        <div class='user-avatar me-2'><?php echo strtoupper(substr($user['full_name'], 0, 1)); ?></div>
                        <?php echo $user['full_name']; ?>
                    </button>
                    <ul class='dropdown-menu'>
                        <li><a class='dropdown-item' href='#'><i class='fas fa-user me-2'></i>Profile</a></li>
                        <li><a class='dropdown-item' href='#'><i class='fas fa-cog me-2'></i>Settings</a></li>
                        <li><hr class='dropdown-divider'></li>
                        <li><a class='dropdown-item' href='logout.php'><i class='fas fa-sign-out-alt me-2'></i>Logout</a></li>
                    </ul>
                </div>
            </div>
        </nav>
    </div>
    <?php
    return ob_get_clean();
}

function renderStatCard($title, $value, $icon, $colorClass, $subtitle = '') {
    ob_start();
    ?>
    <div class='col-md-3 mb-4'>
        <div class='stat-card'>
            <div class='d-flex justify-content-between align-items-center'>
                <div>
                    <h6 class='text-muted mb-2'><?php echo $title; ?></h6>
                    <h3 class='mb-0'><?php echo $value; ?></h3>
                    <?php if ($subtitle): ?>
                        <small class='text-muted'><?php echo $subtitle; ?></small>
                    <?php endif; ?>
                </div>
                <div class='stat-icon <?php echo $colorClass; ?>'>
                    <i class='<?php echo $icon; ?>'></i>
                </div>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

function renderRecentSalesTable($recentSales) {
    ob_start();
    ?>
    <div class='table-container'>
        <h5 class='mb-3'><i class='fas fa-shopping-cart me-2'></i>Recent Sales</h5>
        <div class='table-responsive'>
            <table class='table table-hover'>
                <thead>
                    <tr>
                        <th>Receipt #</th>
                        <th>Cashier</th>
                        <th>Total</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentSales)): ?>
                        <tr><td colspan='4' class='text-center text-muted'>No recent sales</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentSales as $sale): ?>
                        <tr>
                            <td><?php echo $sale['receipt_number']; ?></td>
                            <td><?php echo $sale['cashier_name']; ?></td>
                            <td><?php echo formatCurrency($sale['total_amount']); ?></td>
                            <td><?php echo date('M j, Y h:i A', strtotime($sale['sale_date'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

function renderLowStockTable($lowStockItems) {
    ob_start();
    ?>
    <div class='table-container'>
        <h5 class='mb-3'><i class='fas fa-exclamation-triangle me-2'></i>Low Stock Items</h5>
        <div class='table-responsive'>
            <table class='table table-hover'>
                <thead>
                    <tr>
                        <th>Product Name</th>
                        <th>Current Stock</th>
                        <th>Minimum Stock</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($lowStockItems)): ?>
                        <tr><td colspan='4' class='text-center text-muted'>No low stock items</td></tr>
                    <?php else: ?>
                        <?php foreach ($lowStockItems as $item): ?>
                        <tr>
                            <td><?php echo $item['name']; ?></td>
                            <td><?php echo $item['quantity_in_stock']; ?></td>
                            <td><?php echo $item['minimum_stock_level']; ?></td>
                            <td><span class='badge bg-<?php echo $item['quantity_in_stock'] == 0 ? 'danger' : 'warning'; ?>'>
                                <?php echo $item['quantity_in_stock'] == 0 ? 'Out of Stock' : 'Low Stock'; ?>
                            </span></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

function renderSalesChart($monthlySales) {
    $labels = [];
    $data = [];
    
    foreach ($monthlySales as $sale) {
        $labels[] = date('M Y', strtotime($sale['month'] . '-01'));
        $data[] = $sale['total'];
    }
    
    ob_start();
    ?>
    <div class='content-card'>
        <h5 class='mb-3'><i class='fas fa-chart-bar me-2'></i>Monthly Sales Trend</h5>
        <canvas id='salesChart' height='100'></canvas>
    </div>
    
    <script>
        const ctx = document.getElementById('salesChart').getContext('2d');
        const salesChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($labels); ?>,
                datasets: [{
                    label: 'Monthly Sales',
                    data: <?php echo json_encode($data); ?>,
                    borderColor: '#667eea',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return '₱' + value.toLocaleString();
                            }
                        }
                    }
                }
            }
        });
    </script>
    <?php
    return ob_get_clean();
}

function renderDashboardFooter() {
    ob_start();
    ?>
    <script src='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js'></script>
    </body>
    </html>
    <?php
    return ob_get_clean();
}
?>
