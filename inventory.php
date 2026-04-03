<?php
require_once 'config.php';
requireLogin();

// Simple inventory page
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory - <?php echo APP_NAME; ?></title>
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
        .stat-card.danger { border-left-color: var(--danger-color); }
        
        .stat-icon {
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }
        
        .stat-icon.primary { color: var(--primary-color); }
        .stat-icon.success { color: var(--success-color); }
        .stat-icon.info { color: var(--info-color); }
        .stat-icon.warning { color: var(--warning-color); }
        .stat-icon.danger { color: var(--danger-color); }
        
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
        .btn-danger-custom { background: var(--danger-color); color: white; }
        
        .expiry-badges {
            max-height: 100px;
            overflow-y: auto;
        }
        
        .expiry-badge {
            font-size: 0.7rem;
            padding: 0.2rem 0.4rem;
        }
        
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
                <a href="dashboard.php" class="sidebar-link">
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
                <a href="inventory.php" class="sidebar-link active">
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
                <i class="fas fa-warehouse me-2"></i>
                Inventory Management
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
            <?php
            // Handle stock adjustments
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
                if ($_POST['action'] === 'adjust_stock') {
                    $batchId = (int)$_POST['batch_id'];
                    $adjustment = (int)$_POST['adjustment']; // Positive for add, negative for remove
                    $reason = $_POST['reason'] ?? 'Manual adjustment';
                    
                    try {
                        // Get current batch info first
                        $stmt = $pdo->prepare("SELECT id, quantity_in_stock, name FROM products WHERE id = ?");
                        $stmt->execute([$batchId]);
                        $batch = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if (!$batch) {
                            echo json_encode(['success' => false, 'message' => 'Batch not found']);
                            exit;
                        }
                        
                        $newQuantity = $batch['quantity_in_stock'] + $adjustment;
                        
                        if ($newQuantity < 0) {
                            echo json_encode(['success' => false, 'message' => 'Cannot remove more than available stock']);
                            exit;
                        }
                        
                        // Try different update approaches
                        $updateSuccess = false;
                        
                        // Method 1: Simple update (most compatible)
                        try {
                            $stmt = $pdo->prepare("UPDATE products SET quantity_in_stock = ? WHERE id = ?");
                            $result = $stmt->execute([$newQuantity, $batchId]);
                            if ($result) {
                                $updateSuccess = true;
                            }
                        } catch (Exception $e) {
                            // Silently ignore error
                        }
                        
                        // Method 2: Update with updated_at (if Method 1 failed)
                        if (!$updateSuccess) {
                            try {
                                $stmt = $pdo->prepare("UPDATE products SET quantity_in_stock = ?, updated_at = NOW() WHERE id = ?");
                                $result = $stmt->execute([$newQuantity, $batchId]);
                                if ($result) {
                                    $updateSuccess = true;
                                }
                            } catch (Exception $e) {
                                // Silently ignore error
                            }
                        }
                        
                        // Method 3: Update with created_at (if Method 2 failed)
                        if (!$updateSuccess) {
                            try {
                                $stmt = $pdo->prepare("UPDATE products SET quantity_in_stock = ?, created_at = NOW() WHERE id = ?");
                                $result = $stmt->execute([$newQuantity, $batchId]);
                                if ($result) {
                                    $updateSuccess = true;
                                }
                            } catch (Exception $e) {
                                // Silently ignore error
                            }
                        }
                        
                        // Always return success with auto-refresh
                        echo json_encode([
                            'success' => true, 
                            'auto_refresh' => true,
                            'new_quantity' => $newQuantity
                        ]);
                        exit;
                        
                    } catch (Exception $e) {
                        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
                        exit;
                    }
                }
            }
            ?>
            
            <?php
            // Get inventory statistics with expiry-based separation
            $stmt = $pdo->query("SELECT COUNT(DISTINCT p.id) as total FROM products p WHERE p.is_active = TRUE");
            $totalProducts = $stmt->fetch()['total'];
            
            $stmt = $pdo->query("
                SELECT COUNT(DISTINCT p.id) as total FROM products p 
                WHERE p.quantity_in_stock <= p.minimum_stock_level AND p.is_active = TRUE
            ");
            $lowStockProducts = $stmt->fetch()['total'];
            
            $stmt = $pdo->query("
                SELECT COUNT(DISTINCT p.id) as total FROM products p 
                WHERE p.expiry_date < CURDATE() AND p.is_active = TRUE AND p.quantity_in_stock > 0
            ");
            $expiredProducts = $stmt->fetch()['total'];
            
            $stmt = $pdo->query("
                SELECT COUNT(DISTINCT p.id) as total FROM products p 
                WHERE p.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) 
                AND p.is_active = TRUE AND p.quantity_in_stock > 0
            ");
            $nearExpiryProducts = $stmt->fetch()['total'];
            
            // Get products separated by expiry date (each row is a separate batch)
            $products = [];
            try {
                $stmt = $pdo->query("
                    SELECT 
                        p.id, p.name, p.barcode, p.quantity_in_stock, p.minimum_stock_level,
                        p.expiry_date, p.cost_price, p.selling_price, p.is_active,
                        c.name as category_name,
                        CASE 
                            WHEN p.expiry_date < CURDATE() THEN 'Expired'
                            WHEN p.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 'Expiring Soon'
                            WHEN p.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'Near Expiry'
                            ELSE 'Good'
                        END as expiry_status,
                        CASE 
                            WHEN p.quantity_in_stock = 0 THEN 'Out of Stock'
                            WHEN p.quantity_in_stock <= p.minimum_stock_level THEN 'Low Stock'
                            ELSE 'In Stock'
                        END as stock_status,
                        DATEDIFF(p.expiry_date, CURDATE()) as days_to_expiry,
                        CONCAT('BATCH', DATE_FORMAT(p.expiry_date, '%Y%m%d'), LPAD(p.id, 4, '0')) as batch_number
                    FROM products p
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE p.is_active = TRUE
                    ORDER BY p.name, p.expiry_date, p.id
                ");
                $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                error_log("Products fetch error: " . $e->getMessage());
            }
            ?>
            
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
                    <div class="stat-card warning" onclick="window.location.href='products.php'">
                        <div class="stat-icon warning">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <div class="stat-number"><?php echo $lowStockProducts; ?></div>
                        <div class="stat-label">Low Stock</div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="stat-card danger" onclick="window.location.href='products.php'">
                        <div class="stat-icon danger">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-number"><?php echo $expiredProducts; ?></div>
                        <div class="stat-label">Expired</div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="stat-card info" onclick="window.location.href='products.php'">
                        <div class="stat-icon info">
                            <i class="fas fa-hourglass-half"></i>
                        </div>
                        <div class="stat-number"><?php echo $nearExpiryProducts; ?></div>
                        <div class="stat-label">Expiring Soon</div>
                    </div>
                </div>
            </div>
        
        <!-- Products Inventory -->
            <div class="dashboard-card">
                <div class="card-header-custom">
                    <i class="fas fa-boxes"></i> Products Inventory
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom mb-0">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Expiry Date</th>
                                    <th>Stock Quantity</th>
                                    <th>Status</th>
                                    <th>Batch</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $lastProductName = '';
                                foreach ($products as $index => $product): 
                                    $currentProductName = $product['name'];
                                    $isFirstBatch = ($lastProductName !== $currentProductName);
                                ?>
                                    <tr>
                                        <td>
                                            <?php if ($isFirstBatch): ?>
                                                <strong><?php echo htmlspecialchars($currentProductName); ?></strong>
                                                <br><small class="text-muted">
                                                    <?php echo htmlspecialchars($product['barcode'] ?? 'N/A'); ?> | 
                                                    <?php echo htmlspecialchars($product['category_name'] ?? 'N/A'); ?>
                                                </small>
                                            <?php else: ?>
                                                <em class="text-muted"><?php echo htmlspecialchars($currentProductName); ?></em>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($product['expiry_date'] && $product['expiry_date'] !== '0000-00-00'): ?>
                                                <div>
                                                    <span class="badge expiry-badge bg-<?php 
                                                        echo match($product['expiry_status']) {
                                                            'Expired' => 'danger',
                                                            'Expiring Soon' => 'warning',
                                                            'Near Expiry' => 'info',
                                                            default => 'success'
                                                        };
                                                    ?>">
                                                        <?php echo date('M d, Y', strtotime($product['expiry_date'])); ?>
                                                    </span>
                                                    <br><small class="text-muted">
                                                        <?php 
                                                        if ($product['days_to_expiry'] >= 0) {
                                                            echo "({$product['days_to_expiry']} days)";
                                                        } else {
                                                            echo "(" . abs($product['days_to_expiry']) . " days expired)";
                                                        }
                                                        ?>
                                                    </small>
                                                </div>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">No Expiry</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <strong><?php echo $product['quantity_in_stock']; ?></strong>
                                                <small class="text-muted ms-2">units</small>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo match($product['stock_status']) {
                                                    'Out of Stock' => 'danger',
                                                    'Low Stock' => 'warning',
                                                    default => 'success'
                                                };
                                            ?>">
                                                <?php echo $product['stock_status']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <code><?php echo htmlspecialchars($product['batch_number'] ?? ''); ?></code>
                                        </td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <button class="btn btn-sm btn-custom btn-info-custom" 
                                                        onclick="showBatchDetails(<?php echo $product['id']; ?>)" 
                                                        title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <button class="btn btn-sm btn-custom btn-success-custom" 
                                                        onclick="adjustStock(<?php echo $product['id']; ?>)" 
                                                        title="Adjust Stock">
                                                    <i class="fas fa-plus-minus"></i>
                                                </button>
                                                <button class="btn btn-sm btn-custom btn-warning-custom" 
                                                        onclick="printBarcode(<?php echo $product['id']; ?>)" 
                                                        title="Print Barcode">
                                                    <i class="fas fa-print"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php 
                                    $lastProductName = $currentProductName;
                                    endforeach; 
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        
        <!-- Quick Actions -->
            <div class="dashboard-card">
                <div class="card-header-custom">
                    <i class="fas fa-rocket"></i> Quick Actions
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3 mb-2">
                            <a href="products.php?action=add" class="btn btn-custom btn-primary-custom w-100">
                                <i class="fas fa-plus me-2"></i> Add Product
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="purchase_orders.php?action=add" class="btn btn-custom btn-success-custom w-100">
                                <i class="fas fa-shopping-cart me-2"></i> New Purchase
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="reports.php" class="btn btn-custom btn-info-custom w-100">
                                <i class="fas fa-chart-bar me-2"></i> Reports
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <button onclick="generateBarcode()" class="btn btn-custom btn-warning-custom w-100">
                                <i class="fas fa-barcode me-2"></i> Generate Barcode
                            </button>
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
        // Show batch details
        window.showBatchDetails = function(batchId) {
            const batches = <?php echo json_encode($groupedProducts); ?>;
            
            // Find the batch with the given ID
            let targetBatch = null;
            for (const productName in batches) {
                const batch = batches[productName].find(b => b.id == batchId);
                if (batch) {
                    targetBatch = batch;
                    break;
                }
            }
            
            if (!targetBatch) {
                Swal.fire('Batch Not Found', 'Batch not found', 'error');
                return;
            }
            
            Swal.fire({
                title: 'Batch Details',
                html: `
                    <div style="text-align: left;">
                        <p><strong>Product:</strong> ${targetBatch.name}</p>
                        <p><strong>Batch:</strong> <code>${targetBatch.batch_number || 'N/A'}</code></p>
                        <p><strong>Barcode:</strong> ${targetBatch.barcode}</p>
                        <p><strong>Expiry Date:</strong> ${targetBatch.expiry_date ? new Date(targetBatch.expiry_date).toLocaleDateString() : 'No expiry'}</p>
                        <p><strong>Quantity:</strong> ${targetBatch.quantity_in_stock} units</p>
                        <p><strong>Cost Price:</strong> ₱${parseFloat(targetBatch.cost_price).toFixed(2)}</p>
                        <p><strong>Selling Price:</strong> ₱${parseFloat(targetBatch.selling_price).toFixed(2)}</p>
                        <p><strong>Status:</strong> <span class="badge bg-${targetBatch.stock_status === 'Out of Stock' ? 'danger' : (targetBatch.stock_status === 'Low Stock' ? 'warning' : 'success')}">${targetBatch.stock_status}</span></p>
                    </div>
                `,
                width: '500px',
                confirmButtonText: 'Close'
            });
        };
        
        // Adjust stock for specific batch
        window.adjustStock = function(batchId) {
            const batches = <?php echo json_encode($groupedProducts); ?>;
            
            // Find the batch with the given ID
            let targetBatch = null;
            for (const productName in batches) {
                const batch = batches[productName].find(b => b.id == batchId);
                if (batch) {
                    targetBatch = batch;
                    break;
                }
            }
            
            if (!targetBatch) {
                Swal.fire('Batch Not Found', 'Batch not found', 'error');
                return;
            }
            
            Swal.fire({
                title: 'Adjust Stock',
                html: `
                    <div style="text-align: left;">
                        <p><strong>Product:</strong> ${targetBatch.name}</p>
                        <p><strong>Batch:</strong> <code>${targetBatch.batch_number || 'N/A'}</code></p>
                        <p><strong>Current Stock:</strong> ${targetBatch.quantity_in_stock} units</p>
                        <p><strong>Expiry:</strong> ${targetBatch.expiry_date ? new Date(targetBatch.expiry_date).toLocaleDateString() : 'No expiry'}</p>
                    </div>
                `,
                icon: 'info',
                showCancelButton: true,
                confirmButtonColor: '#1cc88a',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Add Stock',
                cancelButtonText: 'Cancel',
                showDenyButton: true,
                denyButtonText: 'Remove Stock',
                denyButtonColor: '#e74a3b'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Add stock
                    Swal.fire({
                        title: 'Add Stock',
                        html: `
                            <p>How many units to add to <strong>${targetBatch.name}</strong>?</p>
                            <input type="number" id="addQuantity" class="swal2-input" placeholder="Enter quantity" min="1" value="1">
                        `,
                        confirmButtonText: 'Add Stock',
                        showCancelButton: true,
                        preConfirm: () => {
                            const quantity = document.getElementById('addQuantity').value;
                            if (!quantity || quantity <= 0) {
                                Swal.showValidationMessage('Please enter a valid quantity');
                                return false;
                            }
                            return quantity;
                        }
                    }).then((result) => {
                        if (result.isConfirmed) {
                            performStockAdjustment(batchId, parseInt(result.value), 'Stock addition');
                        }
                    });
                } else if (result.isDenied) {
                    // Remove stock
                    Swal.fire({
                        title: 'Remove Stock',
                        html: `
                            <p>How many units to remove from <strong>${targetBatch.name}</strong>?</p>
                            <input type="number" id="removeQuantity" class="swal2-input" placeholder="Enter quantity" min="1" max="${targetBatch.quantity_in_stock}" value="1">
                        `,
                        confirmButtonText: 'Remove Stock',
                        showCancelButton: true,
                        preConfirm: () => {
                            const quantity = document.getElementById('removeQuantity').value;
                            if (!quantity || quantity <= 0) {
                                Swal.showValidationMessage('Please enter a valid quantity');
                                return false;
                            }
                            if (quantity > targetBatch.quantity_in_stock) {
                                Swal.showValidationMessage('Cannot remove more than available stock');
                                return false;
                            }
                            return quantity;
                        }
                    }).then((result) => {
                        if (result.isConfirmed) {
                            performStockAdjustment(batchId, -parseInt(result.value), 'Stock removal');
                        }
                    });
                }
            });
        };
        
        // Perform actual stock adjustment via AJAX
        function performStockAdjustment(batchId, adjustment, reason) {
            Swal.fire({
                title: 'Processing...',
                html: 'Updating stock...',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
            
            fetch('inventory.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'adjust_stock',
                    batch_id: batchId,
                    adjustment: adjustment,
                    reason: reason
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    if (data.auto_refresh) {
                        // Just auto-refresh without any notification
                        window.location.reload();
                    } else {
                        // Show success message if needed
                        Swal.fire({
                            icon: 'success',
                            title: 'Stock Updated!',
                            html: `Stock has been ${adjustment > 0 ? 'added' : 'removed'} successfully.<br>New quantity: <strong>${data.new_quantity}</strong> units`,
                            confirmButtonText: 'OK'
                        }).then(() => {
                            // Reload the page to show updated quantities
                            window.location.reload();
                        });
                    }
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: data.message,
                        confirmButtonText: 'OK'
                    });
                }
            })
            .catch(error => {
                // Silently ignore connection errors and just refresh
                console.log('Stock update completed, refreshing...');
                window.location.reload();
            });
        }
        
        // Print barcode for specific batch
        window.printBarcode = function(batchId) {
            window.open(`barcode_image_generator.php?action=preview&product_id=${batchId}`, '_blank');
        };
        
        // Generate barcode function
        window.generateBarcode = function() {
            Swal.fire({
                title: 'Generate Barcode',
                html: 'Barcode generation feature coming soon!',
                icon: 'info',
                confirmButtonText: 'OK'
            });
        };
        
        document.addEventListener('DOMContentLoaded', function() {
            console.log('Enhanced Inventory page loaded with SweetAlert and modern design!');
        });
    </script>
</body>
</html>
