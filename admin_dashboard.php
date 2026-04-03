<?php
require_once 'config.php';
requireLogin();

// Check if user is admin
if (!hasRole('admin')) {
    header('Location: dashboard.php');
    exit();
}

// Get admin statistics
try {
    // Total users
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE is_active = TRUE");
    $totalUsers = $stmt->fetch()['total'];
    
    // Total products
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM products WHERE is_active = TRUE");
    $totalProducts = $stmt->fetch()['total'];
    
    // Total sales today
    $stmt = $pdo->query("
        SELECT COUNT(*) as total_transactions, SUM(total_amount) as total_sales
        FROM sales 
        WHERE DATE(sale_date) = CURDATE()
    ");
    $todaySales = $stmt->fetch();
    
    // Total purchase orders
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM purchase_orders");
    $totalOrders = $stmt->fetch()['total'];
    
    // Recent users
    $stmt = $pdo->query("
        SELECT username, full_name, role, created_at 
        FROM users 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $recentUsers = $stmt->fetchAll();
    
    // Low stock products
    $stmt = $pdo->query("
        SELECT name, quantity_in_stock, minimum_stock_level
        FROM products 
        WHERE quantity_in_stock <= minimum_stock_level AND is_active = TRUE
        ORDER BY quantity_in_stock ASC
        LIMIT 5
    ");
    $lowStockItems = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Admin dashboard error: " . $e->getMessage());
    $totalUsers = $totalProducts = 0;
    $todaySales = ['total_transactions' => 0, 'total_sales' => 0];
    $totalOrders = 0;
    $recentUsers = [];
    $lowStockItems = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap 5 Admin Theme -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    
    <!-- AdminLTE Style -->
    <style>
        :root {
            --bs-primary: #3f6ad8;
            --bs-secondary: #6c757d;
            --bs-success: #1cbb8c;
            --bs-info: #33b5e5;
            --bs-warning: #f7b731;
            --bs-danger: #fc4c6e;
            --bs-light: #f8f9fa;
            --bs-dark: #343a40;
        }
        
        body {
            background-color: #f4f6f9;
            font-family: "Source Sans Pro", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        
        .main-header {
            background: #fff;
            border-bottom: 1px solid #dee2e6;
            box-shadow: 0 1px 1px rgba(0,0,0,0.1);
        }
        
        .navbar-brand {
            color: var(--bs-primary) !important;
            font-weight: 600;
        }
        
        .main-sidebar {
            background: #343a40;
            min-height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            width: 250px;
            z-index: 1030;
        }
        
        .sidebar {
            padding-top: 60px;
        }
        
        .nav-sidebar .nav-link {
            color: rgba(255,255,255,.8);
            padding: .8rem 1rem;
            display: flex;
            align-items: center;
            transition: all .3s;
        }
        
        .nav-sidebar .nav-link:hover,
        .nav-sidebar .nav-link.active {
            color: #fff;
            background: rgba(255,255,255,.1);
        }
        
        .nav-sidebar .nav-link i {
            margin-right: .5rem;
            width: 20px;
            text-align: center;
        }
        
        .content-wrapper {
            margin-left: 250px;
            padding: 20px;
            min-height: calc(100vh - 57px);
        }
        
        .content-header {
            background: #fff;
            padding: 15px 20px;
            margin: -20px -20px 20px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .card {
            border: none;
            box-shadow: 0 0 1px rgba(0,0,0,.125), 0 1px 3px rgba(0,0,0,.2);
            transition: box-shadow .15s ease-in-out;
        }
        
        .card:hover {
            box-shadow: 0 0 1px rgba(0,0,0,.125), 0 1px 3px rgba(0,0,0,.3);
        }
        
        .card-header {
            background: transparent;
            border-bottom: 1px solid rgba(0,0,0,.125);
            padding: 1rem;
        }
        
        .info-box {
            display: flex;
            align-items: center;
            padding: 1rem;
            background: #fff;
            border-radius: .25rem;
            box-shadow: 0 0 1px rgba(0,0,0,.125), 0 1px 3px rgba(0,0,0,.2);
            transition: all .3s;
        }
        
        .info-box:hover {
            transform: translateY(-2px);
            box-shadow: 0 0 1px rgba(0,0,0,.125), 0 1px 6px rgba(0,0,0,.3);
        }
        
        .info-box-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 70px;
            height: 70px;
            border-radius: .25rem;
            color: #fff;
            font-size: 1.5rem;
        }
        
        .info-box-icon.bg-primary { background: var(--bs-primary); }
        .info-box-icon.bg-success { background: var(--bs-success); }
        .info-box-icon.bg-warning { background: var(--bs-warning); }
        .info-box-icon.bg-danger { background: var(--bs-danger); }
        
        .info-box-content {
            flex: 1;
            margin-left: 1rem;
        }
        
        .info-box-number {
            font-size: 1.8rem;
            font-weight: 700;
            margin: 0;
        }
        
        .info-box-text {
            font-size: .9rem;
            color: #6c757d;
            margin: 0;
        }
        
        .user-block {
            display: flex;
            align-items: center;
        }
        
        .user-block img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
        }
        
        .user-block .username {
            margin-left: 10px;
            font-weight: 600;
        }
        
        .user-block .description {
            font-size: .8rem;
            color: #6c757d;
        }
        
        .table-hover tbody tr:hover {
            background-color: rgba(0,0,0,.075);
        }
        
        @media (max-width: 768px) {
            .main-sidebar {
                transform: translateX(-100%);
                transition: transform .3s;
            }
            
            .main-sidebar.show {
                transform: translateX(0);
            }
            
            .content-wrapper {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <!-- Main Header -->
    <nav class="main-header navbar navbar-expand navbar-white navbar-light">
        <a href="#" class="navbar-brand">
            <i class="fas fa-shield-alt"></i> Admin Panel
        </a>
        
        <ul class="navbar-nav ml-auto">
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                    <i class="fas fa-user"></i> <?php echo $_SESSION['user']['full_name']; ?>
                </a>
                <ul class="dropdown-menu dropdown-menu-right">
                    <li><a class="dropdown-item" href="#"><i class="fas fa-user"></i> Profile</a></li>
                    <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                </ul>
            </li>
        </ul>
    </nav>
    
    <!-- Main Sidebar -->
    <aside class="main-sidebar">
        <div class="sidebar">
            <nav class="nav flex-column">
                <a href="admin_dashboard.php" class="nav-link active">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
                <a href="users.php" class="nav-link">
                    <i class="fas fa-users"></i> Users
                </a>
                <a href="products.php" class="nav-link">
                    <i class="fas fa-box"></i> Products
                </a>
                <a href="inventory.php" class="nav-link">
                    <i class="fas fa-warehouse"></i> Inventory
                </a>
                <a href="purchase_orders.php" class="nav-link">
                    <i class="fas fa-shopping-cart"></i> Purchase Orders
                </a>
                <a href="sales.php" class="nav-link">
                    <i class="fas fa-chart-line"></i> Sales
                </a>
                <a href="reports.php" class="nav-link">
                    <i class="fas fa-file-alt"></i> Reports
                </a>
                <a href="settings.php" class="nav-link">
                    <i class="fas fa-cog"></i> Settings
                </a>
                <a href="dashboard.php" class="nav-link">
                    <i class="fas fa-store"></i> POS Mode
                </a>
            </nav>
        </div>
    </aside>
    
    <!-- Content Wrapper -->
    <div class="content-wrapper">
        <div class="content-header">
            <h1>Admin Dashboard</h1>
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="#">Home</a></li>
                <li class="breadcrumb-item active">Dashboard</li>
            </ol>
        </div>
        
        <!-- Main Content -->
        <section class="content">
            <!-- Info Boxes -->
            <div class="row">
                <div class="col-lg-3 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-primary">
                            <i class="fas fa-users"></i>
                        </span>
                        <div class="info-box-content">
                            <span class="info-box-text">Total Users</span>
                            <span class="info-box-number"><?php echo $totalUsers; ?></span>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-success">
                            <i class="fas fa-box"></i>
                        </span>
                        <div class="info-box-content">
                            <span class="info-box-text">Total Products</span>
                            <span class="info-box-number"><?php echo $totalProducts; ?></span>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-warning">
                            <i class="fas fa-shopping-cart"></i>
                        </span>
                        <div class="info-box-content">
                            <span class="info-box-text">Today's Sales</span>
                            <span class="info-box-number"><?php echo $todaySales['total_transactions']; ?></span>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-danger">
                            <i class="fas fa-clipboard-list"></i>
                        </span>
                        <div class="info-box-content">
                            <span class="info-box-text">Total Orders</span>
                            <span class="info-box-number"><?php echo $totalOrders; ?></span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Recent Users and Low Stock -->
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Recent Users</h3>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <tbody>
                                        <?php if (empty($recentUsers)): ?>
                                            <tr>
                                                <td colspan="3" class="text-center">No recent users</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($recentUsers as $user): ?>
                                                <tr>
                                                    <td>
                                                        <div class="user-block">
                                                            <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($user['full_name']); ?>&background=random" alt="User Image">
                                                            <div>
                                                                <span class="username"><?php echo $user['full_name']; ?></span>
                                                                <p class="description"><?php echo $user['role']; ?></p>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td><?php echo $user['username']; ?></td>
                                                    <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Low Stock Items</h3>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <tbody>
                                        <?php if (empty($lowStockItems)): ?>
                                            <tr>
                                                <td colspan="3" class="text-center">No low stock items</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($lowStockItems as $item): ?>
                                                <tr>
                                                    <td><?php echo $item['name']; ?></td>
                                                    <td>
                                                        <span class="badge bg-<?php echo $item['quantity_in_stock'] == 0 ? 'danger' : 'warning'; ?>">
                                                            <?php echo $item['quantity_in_stock']; ?>
                                                        </span>
                                                    </td>
                                                    <td>Min: <?php echo $item['minimum_stock_level']; ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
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
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Quick Actions</h3>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-3">
                                    <a href="users.php?action=add" class="btn btn-primary btn-block mb-2">
                                        <i class="fas fa-user-plus"></i> Add User
                                    </a>
                                </div>
                                <div class="col-md-3">
                                    <a href="products.php?action=add" class="btn btn-success btn-block mb-2">
                                        <i class="fas fa-plus"></i> Add Product
                                    </a>
                                </div>
                                <div class="col-md-3">
                                    <a href="purchase_orders.php?action=add" class="btn btn-warning btn-block mb-2">
                                        <i class="fas fa-plus"></i> New Purchase Order
                                    </a>
                                </div>
                                <div class="col-md-3">
                                    <a href="reports.php" class="btn btn-info btn-block mb-2">
                                        <i class="fas fa-chart-bar"></i> View Reports
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Admin dashboard functionality
        document.addEventListener('DOMContentLoaded', function() {
            console.log('Admin Dashboard loaded');
            
            // Auto-refresh functionality
            setInterval(function() {
                // Refresh low stock items
                fetch('admin_dashboard.php')
                    .then(response => response.text())
                    .then(html => {
                        console.log('Dashboard refreshed');
                    });
            }, 30000); // Refresh every 30 seconds
        });
    </script>
</body>
</html>
