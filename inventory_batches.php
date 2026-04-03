<?php
require_once 'config.php';
requireLogin();

// Check permissions
if (!hasRole('admin') && !hasRole('inventory_clerk')) {
    redirectWithMessage('dashboard.php', 'Access denied', 'danger');
}

// Handle actions
$action = $_GET['action'] ?? 'view';
$message = '';
$error = '';

switch ($action) {
    case 'add_batch':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $productId = (int)($_POST['product_id'] ?? 0);
            $quantity = (int)($_POST['quantity'] ?? 0);
            $costPrice = (float)($_POST['cost_price'] ?? 0);
            $sellingPrice = (float)($_POST['selling_price'] ?? 0);
            $expiryDate = $_POST['expiry_date'] ?? '';
            $supplierId = (int)($_POST['supplier_id'] ?? 0);
            $reason = $_POST['reason'] ?? 'Stock addition';
            
            if ($productId > 0 && $quantity > 0) {
                try {
                    $stmt = $pdo->prepare("CALL AddStockBatch(?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$productId, $quantity, $costPrice, $sellingPrice, $expiryDate, $supplierId, $_SESSION['user_id'], $reason]);
                    $result = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    $message = "Successfully added batch {$result['batch_number']} with {$quantity} units!";
                } catch (PDOException $e) {
                    error_log("Add batch error: " . $e->getMessage());
                    $error = "Failed to add stock batch.";
                }
            } else {
                $error = "Please fill in all required fields.";
            }
        }
        break;
        
    case 'migrate':
        try {
            $stmt = $pdo->query("CALL MigrateToBatchSystem()");
            $message = "Successfully migrated existing products to batch system!";
        } catch (PDOException $e) {
            error_log("Migration error: " . $e->getMessage());
            $error = "Failed to migrate products to batch system.";
        }
        break;
        
    case 'check_expired':
        try {
            $stmt = $pdo->query("CALL CheckExpiredProducts()");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $message = "Checked expired products. Found {$result['expired_batches']} expired batches.";
        } catch (PDOException $e) {
            error_log("Check expired error: " . $e->getMessage());
            $error = "Failed to check expired products.";
        }
        break;
}

// Get products with batch information
$products = [];
try {
    $stmt = $pdo->query("
        SELECT * FROM product_batch_summary 
        WHERE is_active = TRUE 
        ORDER BY product_name
    ");
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Products fetch error: " . $e->getMessage());
}

// Get detailed batch information
$batches = [];
try {
    $stmt = $pdo->query("
        SELECT 
            pb.*, 
            p.name as product_name, 
            p.barcode,
            c.name as category_name,
            DATEDIFF(pb.expiry_date, CURDATE()) as days_to_expiry,
            CASE 
                WHEN pb.expiry_date < CURDATE() THEN 'Expired'
                WHEN pb.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 'Expiring Soon'
                WHEN pb.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'Near Expiry'
                ELSE 'Good'
            END as expiry_status
        FROM product_batches pb
        JOIN products p ON pb.product_id = p.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.is_active = TRUE
        ORDER BY p.name, pb.expiry_date
    ");
    $batches = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Batches fetch error: " . $e->getMessage());
}

// Get suppliers for dropdown
$suppliers = [];
try {
    $stmt = $pdo->query("SELECT id, name FROM suppliers WHERE is_active = TRUE ORDER BY name");
    $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Suppliers fetch error: " . $e->getMessage());
}

// Group batches by product
$batchesByProduct = [];
foreach ($batches as $batch) {
    $batchesByProduct[$batch['product_id']][] = $batch;
}

// Calculate statistics
$stats = [
    'total_products' => count($products),
    'total_batches' => array_sum(array_column($products, 'total_batches')),
    'total_quantity' => array_sum(array_column($products, 'total_quantity')),
    'expired_products' => count(array_filter($products, fn($p) => $p['expiry_status'] === 'Expired')),
    'expiring_soon' => count(array_filter($products, fn($p) => $p['expiry_status'] === 'Expiring Soon')),
    'low_stock' => count(array_filter($products, fn($p) => $p['stock_status'] === 'Low Stock')),
    'out_of_stock' => count(array_filter($products, fn($p) => $p['stock_status'] === 'Out of Stock'))
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Batches - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    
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
        
        body {
            font-family: 'Nunito', sans-serif;
            background-color: var(--light-color);
        }
        
        .sidebar {
            width: 250px;
            min-height: 100vh;
            background: linear-gradient(180deg, #4e73df 10%, #224abe 100%);
            position: fixed;
            top: 0;
            left: 0;
            z-index: 100;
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
        
        .main-content {
            margin-left: 250px;
            min-height: 100vh;
        }
        
        .topbar {
            height: 65px;
            background: white;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58,59,69,0.15);
            display: flex;
            align-items: center;
            padding: 0 1.5rem;
        }
        
        .dashboard-content {
            padding: 2rem;
        }
        
        .dashboard-card {
            background: white;
            border: none;
            border-radius: 0.5rem;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58,59,69,0.15);
            margin-bottom: 1.5rem;
        }
        
        .card-header-custom {
            background: none;
            border-bottom: 1px solid #e3e6f0;
            padding: 1rem 1.25rem;
            font-weight: 600;
            color: var(--dark-color);
        }
        
        .stat-card {
            border-left: 0.25rem solid;
            background: white;
            padding: 1.5rem;
            border-radius: 0.5rem;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58,59,69,0.15);
            transition: all 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
        }
        
        .stat-card.primary { border-left-color: var(--primary-color); }
        .stat-card.success { border-left-color: var(--success-color); }
        .stat-card.info { border-left-color: var(--info-color); }
        .stat-card.warning { border-left-color: var(--warning-color); }
        .stat-card.danger { border-left-color: var(--danger-color); }
        
        .batch-card {
            border: 1px solid #e3e6f0;
            border-radius: 0.5rem;
            padding: 1rem;
            margin-bottom: 1rem;
            transition: all 0.3s;
        }
        
        .batch-card:hover {
            box-shadow: 0 0.25rem 0.5rem rgba(0,0,0,0.1);
        }
        
        .expiry-badge {
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
        }
        
        .batch-table {
            font-size: 0.875rem;
        }
        
        .btn-custom {
            padding: 0.5rem 1rem;
            border-radius: 0.35rem;
            font-weight: 500;
            border: none;
            transition: all 0.3s;
        }
        
        .btn-custom:hover {
            transform: translateY(-1px);
        }
        
        .btn-primary-custom { background: var(--primary-color); color: white; }
        .btn-success-custom { background: var(--success-color); color: white; }
        .btn-warning-custom { background: var(--warning-color); color: white; }
        .btn-danger-custom { background: var(--danger-color); color: white; }
        .btn-info-custom { background: var(--info-color); color: white; }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <a href="dashboard.php" class="sidebar-brand">
            <i class="fas fa-store me-2"></i>
            <?php echo APP_NAME; ?>
        </a>
        <nav class="sidebar-menu">
            <div class="sidebar-item">
                <a href="dashboard.php" class="sidebar-link">
                    <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                </a>
            </div>
            <div class="sidebar-item">
                <a href="products.php" class="sidebar-link">
                    <i class="fas fa-box me-2"></i> Products
                </a>
            </div>
            <div class="sidebar-item">
                <a href="inventory_batches.php" class="sidebar-link active">
                    <i class="fas fa-layer-group me-2"></i> Inventory Batches
                </a>
            </div>
            <div class="sidebar-item">
                <a href="pos.php" class="sidebar-link">
                    <i class="fas fa-cash-register me-2"></i> Point of Sale
                </a>
            </div>
            <div class="sidebar-item">
                <a href="reports.php" class="sidebar-link">
                    <i class="fas fa-chart-bar me-2"></i> Reports
                </a>
            </div>
        </nav>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Bar -->
        <div class="topbar">
            <div class="topbar-title">
                <i class="fas fa-layer-group me-2"></i>
                Inventory Batches
            </div>
            <div class="topbar-user">
                <button class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-user-circle me-2"></i>
                    <?php echo $_SESSION['user']['full_name']; ?>
                </button>
            </div>
        </div>
        
        <!-- Dashboard Content -->
        <div class="dashboard-content">
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-xl-2 col-md-4 mb-4">
                    <div class="stat-card primary">
                        <div class="d-flex justify-content-between">
                            <div>
                                <div class="text-primary small">Total Products</div>
                                <div class="h4 mb-0"><?php echo $stats['total_products']; ?></div>
                            </div>
                            <i class="fas fa-box fa-2x text-primary opacity-25"></i>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-4">
                    <div class="stat-card info">
                        <div class="d-flex justify-content-between">
                            <div>
                                <div class="text-info small">Total Batches</div>
                                <div class="h4 mb-0"><?php echo $stats['total_batches']; ?></div>
                            </div>
                            <i class="fas fa-layer-group fa-2x text-info opacity-25"></i>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-4">
                    <div class="stat-card success">
                        <div class="d-flex justify-content-between">
                            <div>
                                <div class="text-success small">Total Quantity</div>
                                <div class="h4 mb-0"><?php echo $stats['total_quantity']; ?></div>
                            </div>
                            <i class="fas fa-cubes fa-2x text-success opacity-25"></i>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-4">
                    <div class="stat-card danger">
                        <div class="d-flex justify-content-between">
                            <div>
                                <div class="text-danger small">Expired</div>
                                <div class="h4 mb-0"><?php echo $stats['expired_products']; ?></div>
                            </div>
                            <i class="fas fa-exclamation-triangle fa-2x text-danger opacity-25"></i>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-4">
                    <div class="stat-card warning">
                        <div class="d-flex justify-content-between">
                            <div>
                                <div class="text-warning small">Expiring Soon</div>
                                <div class="h4 mb-0"><?php echo $stats['expiring_soon']; ?></div>
                            </div>
                            <i class="fas fa-clock fa-2x text-warning opacity-25"></i>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-4">
                    <div class="stat-card info">
                        <div class="d-flex justify-content-between">
                            <div>
                                <div class="text-info small">Low Stock</div>
                                <div class="h4 mb-0"><?php echo $stats['low_stock']; ?></div>
                            </div>
                            <i class="fas fa-box-open fa-2x text-info opacity-25"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Action Buttons -->
            <div class="dashboard-card">
                <div class="card-header-custom">
                    <i class="fas fa-tools me-2"></i> Batch Management
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <button class="btn btn-custom btn-warning-custom w-100 mb-2" onclick="showAddBatchModal()">
                                <i class="fas fa-plus me-2"></i> Add Stock Batch
                            </button>
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-custom btn-info-custom w-100 mb-2" onclick="migrateProducts()">
                                <i class="fas fa-sync me-2"></i> Migrate Products
                            </button>
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-custom btn-danger-custom w-100 mb-2" onclick="checkExpired()">
                                <i class="fas fa-exclamation-triangle me-2"></i> Check Expired
                            </button>
                        </div>
                        <div class="col-md-3">
                            <a href="inventory.php" class="btn btn-custom btn-secondary-custom w-100 mb-2">
                                <i class="fas fa-list me-2"></i> Simple Inventory
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Products with Batches -->
            <div class="dashboard-card">
                <div class="card-header-custom">
                    <i class="fas fa-boxes me-2"></i> Products with Expiration Batches
                </div>
                <div class="card-body">
                    <?php if (empty($products)): ?>
                        <div class="text-center text-muted py-5">
                            <i class="fas fa-layer-group fa-3x mb-3"></i>
                            <h4>No products found</h4>
                            <p>Add products or migrate existing inventory to batch system.</p>
                            <button class="btn btn-custom btn-primary-custom" onclick="migrateProducts()">
                                <i class="fas fa-sync me-2"></i> Migrate Products
                            </button>
                        </div>
                    <?php else: ?>
                        <?php foreach ($products as $product): ?>
                            <div class="batch-card">
                                <div class="row align-items-center mb-3">
                                    <div class="col-md-4">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($product['product_name']); ?></h6>
                                        <small class="text-muted">
                                            Barcode: <?php echo htmlspecialchars($product['barcode']); ?> | 
                                            Category: <?php echo htmlspecialchars($product['category_name'] ?? 'N/A'); ?>
                                        </small>
                                    </div>
                                    <div class="col-md-8">
                                        <div class="row text-center">
                                            <div class="col-md-3">
                                                <div class="small text-muted">Total Batches</div>
                                                <div class="h5 mb-0"><?php echo $product['total_batches']; ?></div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="small text-muted">Total Quantity</div>
                                                <div class="h5 mb-0"><?php echo $product['total_quantity']; ?></div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="small text-muted">Nearest Expiry</div>
                                                <div class="h6 mb-0">
                                                    <?php 
                                                    if ($product['nearest_expiry_date']) {
                                                        echo date('M d, Y', strtotime($product['nearest_expiry_date']));
                                                    } else {
                                                        echo 'N/A';
                                                    }
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="small text-muted">Status</div>
                                                <div>
                                                    <span class="badge expiry-badge bg-<?php 
                                                        echo match($product['expiry_status']) {
                                                            'Expired' => 'danger',
                                                            'Expiring Soon' => 'warning',
                                                            'Near Expiry' => 'info',
                                                            default => 'success'
                                                        };
                                                    ?>">
                                                        <?php echo $product['expiry_status']; ?>
                                                    </span>
                                                    <span class="badge expiry-badge bg-<?php 
                                                        echo match($product['stock_status']) {
                                                            'Out of Stock' => 'danger',
                                                            'Low Stock' => 'warning',
                                                            default => 'success'
                                                        };
                                                    ?> ms-2">
                                                        <?php echo $product['stock_status']; ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Batches Table -->
                                <?php if (isset($batchesByProduct[$product['product_id']]) && !empty($batchesByProduct[$product['product_id']])): ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm batch-table">
                                            <thead>
                                                <tr>
                                                    <th>Batch Number</th>
                                                    <th>Expiry Date</th>
                                                    <th>Days to Expiry</th>
                                                    <th>Quantity</th>
                                                    <th>Cost Price</th>
                                                    <th>Selling Price</th>
                                                    <th>Status</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($batchesByProduct[$product['product_id']] as $batch): ?>
                                                    <tr>
                                                        <td><code><?php echo htmlspecialchars($batch['batch_number']); ?></code></td>
                                                        <td>
                                                            <?php echo date('M d, Y', strtotime($batch['expiry_date'])); ?>
                                                        </td>
                                                        <td>
                                                            <span class="badge expiry-badge bg-<?php 
                                                                echo $batch['days_to_expiry'] < 0 ? 'danger' : 
                                                                     ($batch['days_to_expiry'] <= 7 ? 'warning' : 
                                                                     ($batch['days_to_expiry'] <= 30 ? 'info' : 'success'));
                                                            ?>">
                                                                <?php echo $batch['days_to_expiry']; ?> days
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <strong><?php echo $batch['quantity']; ?></strong> / 
                                                            <?php echo $batch['original_quantity']; ?>
                                                        </td>
                                                        <td>₱<?php echo number_format($batch['cost_price'], 2); ?></td>
                                                        <td>₱<?php echo number_format($batch['selling_price'], 2); ?></td>
                                                        <td>
                                                            <span class="badge expiry-badge bg-<?php 
                                                                echo match($batch['status']) {
                                                                    'expired' => 'danger',
                                                                    'active' => 'success',
                                                                    'sold_out' => 'secondary',
                                                                    'quarantined' => 'warning',
                                                                    default => 'info'
                                                                };
                                                            ?>">
                                                                <?php echo ucfirst($batch['status']); ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <div class="btn-group btn-group-sm">
                                                                <button class="btn btn-sm btn-outline-primary" title="Edit Batch">
                                                                    <i class="fas fa-edit"></i>
                                                                </button>
                                                                <button class="btn btn-sm btn-outline-danger" title="Delete Batch">
                                                                    <i class="fas fa-trash"></i>
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center text-muted py-2">
                                        <small>No batches found for this product.</small>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Add Batch Modal -->
    <div class="modal fade" id="addBatchModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Stock Batch</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="inventory_batches.php?action=add_batch">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Product *</label>
                            <select class="form-select" name="product_id" required>
                                <option value="">Select Product</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?php echo $product['product_id']; ?>">
                                        <?php echo htmlspecialchars($product['product_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Quantity *</label>
                                    <input type="number" class="form-control" name="quantity" min="1" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Expiry Date *</label>
                                    <input type="date" class="form-control" name="expiry_date" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Cost Price *</label>
                                    <input type="number" class="form-control" name="cost_price" step="0.01" min="0" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Selling Price *</label>
                                    <input type="number" class="form-control" name="selling_price" step="0.01" min="0" required>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Supplier</label>
                            <select class="form-select" name="supplier_id">
                                <option value="">Select Supplier</option>
                                <?php foreach ($suppliers as $supplier): ?>
                                    <option value="<?php echo $supplier['id']; ?>">
                                        <?php echo htmlspecialchars($supplier['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Reason</label>
                            <textarea class="form-control" name="reason" rows="2">Stock addition</textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-plus me-2"></i>Add Batch
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
        function showAddBatchModal() {
            const modal = new bootstrap.Modal(document.getElementById('addBatchModal'));
            modal.show();
        }
        
        function migrateProducts() {
            Swal.fire({
                title: 'Migrate Products?',
                html: 'This will migrate all existing products to the batch system. Each product will be assigned to a batch with its current quantity and expiry date.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#1cc88a',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, migrate now!',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'inventory_batches.php?action=migrate';
                }
            });
        }
        
        function checkExpired() {
            Swal.fire({
                title: 'Check Expired Products?',
                html: 'This will mark all expired batches as "expired" and remove them from active inventory.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#e74a3b',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Check Now',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'inventory_batches.php?action=check_expired';
                }
            });
        }
        
        // Show messages
        <?php if ($message): ?>
            Swal.fire({
                icon: 'success',
                title: 'Success!',
                text: '<?php echo addslashes($message); ?>',
                timer: 3000
            });
        <?php endif; ?>
        
        <?php if ($error): ?>
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: '<?php echo addslashes($error); ?>'
            });
        <?php endif; ?>
    </script>
</body>
</html>
