<?php
require_once 'config.php';
requireLogin();

// Handle actions
$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $barcode = trim($_POST['barcode'] ?? '');
        $cost_price = (float)($_POST['cost_price'] ?? 0);
        $selling_price = (float)($_POST['selling_price'] ?? 0);
        $quantity = (int)($_POST['quantity_in_stock'] ?? 0);
        $expiry_date = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
        $minimum_stock_level = (int)($_POST['minimum_stock_level'] ?? 5);
        
        if (empty($name) || empty($barcode) || $cost_price <= 0 || $selling_price <= 0) {
            $error = "Please fill all required fields with valid values";
        } else {
            try {
                // Check if barcode exists
                $stmt = $pdo->prepare("SELECT id FROM products WHERE barcode = ?");
                $stmt->execute([$barcode]);
                
                if ($stmt->fetch()) {
                    $error = "Barcode already exists";
                } else {
                    // Insert product
                    $productCode = 'PROD' . date('Y') . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO products (
                            code, name, barcode, cost_price, selling_price, 
                            quantity_in_stock, minimum_stock_level, expiry_date, is_active, created_at
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
                    ");
                    
                    $stmt->execute([
                        $productCode, $name, $barcode, $cost_price, $selling_price, 
                        $quantity, $minimum_stock_level, $expiry_date
                    ]);
                    
                    $message = "Product added successfully!";
                    header('Location: products.php?message=' . urlencode($message));
                    exit();
                }
            } catch (PDOException $e) {
                $error = "Error adding product: " . $e->getMessage();
            }
        }
    }
    
    // Handle edit
    if ($action === 'edit' && isset($_POST['id'])) {
        $id = (int)$_POST['id'];
        $name = trim($_POST['name'] ?? '');
        $barcode = trim($_POST['barcode'] ?? '');
        $cost_price = (float)($_POST['cost_price'] ?? 0);
        $selling_price = (float)($_POST['selling_price'] ?? 0);
        $quantity = (int)($_POST['quantity_in_stock'] ?? 0);
        $expiry_date = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
        $minimum_stock_level = (int)($_POST['minimum_stock_level'] ?? 5);
        
        if (empty($name) || empty($barcode) || $cost_price <= 0 || $selling_price <= 0) {
            $error = "Please fill all required fields with valid values";
        } else {
            try {
                // Check if barcode exists (excluding current)
                $stmt = $pdo->prepare("SELECT id FROM products WHERE barcode = ? AND id != ?");
                $stmt->execute([$barcode, $id]);
                
                if ($stmt->fetch()) {
                    $error = "Barcode already exists";
                } else {
                    // Update product
                    $stmt = $pdo->prepare("
                        UPDATE products SET 
                            name = ?, barcode = ?, cost_price = ?, selling_price = ?, 
                            quantity_in_stock = ?, expiry_date = ?, minimum_stock_level = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    
                    $stmt->execute([$name, $barcode, $cost_price, $selling_price, $quantity, $expiry_date, $minimum_stock_level, $id]);
                    
                    $message = "Product updated successfully!";
                    header('Location: products.php?message=' . urlencode($message));
                    exit();
                }
            } catch (PDOException $e) {
                $error = "Error updating product: " . $e->getMessage();
            }
        }
    }
}

// Handle delete
if ($action === 'delete' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    try {
        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $message = "Product deleted successfully!";
        header('Location: products.php?message=' . urlencode($message));
        exit();
    } catch (PDOException $e) {
        $error = "Error deleting product: " . $e->getMessage();
    }
}

// Handle edit form
if ($action === 'edit' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    try {
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$product) {
            $error = "Product not found";
        }
    } catch (PDOException $e) {
        $error = "Error loading product: " . $e->getMessage();
    }
}

// Get products list with expiry and sales information
try {
    $stmt = $pdo->query("
        SELECT p.*, c.name as category_name,
               CASE 
                   WHEN p.quantity_in_stock <= p.minimum_stock_level THEN 'Low Stock'
                   WHEN p.quantity_in_stock = 0 THEN 'Out of Stock'
                   ELSE 'In Stock'
               END as stock_status,
               CASE 
                   WHEN p.expiry_date IS NULL THEN 'No Expiry'
                   WHEN p.expiry_date < CURDATE() THEN 'Expired'
                   WHEN p.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 'Expiring Soon'
                   WHEN p.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'Near Expiry'
                   ELSE 'Active'
               END as expiry_status,
               DATEDIFF(p.expiry_date, CURDATE()) as days_to_expiry,
               CASE 
                   WHEN p.last_sale_date IS NULL OR DATEDIFF(CURDATE(), p.last_sale_date) > 30 THEN 'Slow Moving'
                   ELSE 'Good Sales'
               END as sales_status
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        ORDER BY p.name ASC
    ");
    $products = $stmt->fetchAll();
    
    // Generate notifications for critical products
    $expiredCount = 0;
    $nearExpiryCount = 0;
    $lowStockCount = 0;
    $slowMovingCount = 0;
    
    foreach ($products as $product) {
        if ($product['expiry_status'] === 'Expired') $expiredCount++;
        if ($product['expiry_status'] === 'Expiring Soon') $nearExpiryCount++;
        if ($product['stock_status'] === 'Low Stock' || $product['stock_status'] === 'Out of Stock') $lowStockCount++;
        if ($product['sales_status'] === 'Slow Moving') $slowMovingCount++;
    }
    
} catch (PDOException $e) {
    $products = [];
    $error = "Error loading products: " . $e->getMessage();
}

// Get categories
try {
    $stmt = $pdo->query("SELECT * FROM categories WHERE is_active = 1 ORDER BY name");
    $categories = $stmt->fetchAll();
} catch (PDOException $e) {
    $categories = [];
}

// Get messages from URL
if (isset($_GET['message'])) {
    $message = sanitize($_GET['message']);
}
if (isset($_GET['error'])) {
    $error = sanitize($_GET['error']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products - <?php echo APP_NAME; ?></title>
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
        .col-md-6 {
            flex: 1;
        }
        
        .col-md-4 {
            flex: 1;
        }
        
        .col-md-3 {
            flex: 1;
        }
        
        @keyframes fadeInDown {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes pulse {
            0% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
            100% {
                transform: scale(1);
            }
        }
        
        .pulse {
            animation: pulse 2s infinite;
        }
        
        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }
            
            .header {
                padding: 20px;
            }
            
            .header h1 {
                font-size: 2rem;
            }
            
            .card {
                padding: 20px;
            }
            
            .row {
                flex-direction: column;
                gap: 10px;
            }
            
            .table {
                font-size: 0.875rem;
            }
            
            .table th,
            .table td {
                padding: 10px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-box"></i> Products Management</h1>
            <p>Manage your product inventory with style and ease</p>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($action === 'add'): ?>
            <div class="card">
                <h2><i class="fas fa-plus-circle"></i> Add New Product</h2>
                <form method="POST" action="products.php?action=add">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Product Name *</label>
                                <input type="text" name="name" class="form-control" placeholder="Enter product name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Barcode *</label>
                                <input type="text" name="barcode" class="form-control" placeholder="Enter barcode" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Cost Price *</label>
                                <input type="number" name="cost_price" step="0.01" min="0" class="form-control" placeholder="0.00" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Selling Price *</label>
                                <input type="number" name="selling_price" step="0.01" min="0" class="form-control" placeholder="0.00" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Initial Stock</label>
                                <input type="number" name="quantity_in_stock" min="0" class="form-control" placeholder="0" value="0">
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Expiry Date</label>
                                <input type="date" name="expiry_date" class="form-control">
                                <small class="text-muted">Leave blank if product doesn't expire</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Minimum Stock Level</label>
                                <input type="number" name="minimum_stock_level" min="0" class="form-control" placeholder="5" value="5">
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Category</label>
                                <select name="category_id" class="form-select">
                                    <option value="">Select Category</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo $cat['id']; ?>">
                                            <?php echo htmlspecialchars($cat['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Unit of Measure</label>
                                <select name="unit_of_measure" class="form-select">
                                    <option value="pcs">Pieces</option>
                                    <option value="kg">Kilograms</option>
                                    <option value="ltr">Liters</option>
                                    <option value="box">Box</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3" placeholder="Enter product description"></textarea>
                    </div>
                    
                    <div class="d-flex justify-content-between">
                        <a href="products.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Back
                        </a>
                        <div class="d-flex gap-2">
                            <button type="reset" class="btn btn-warning">
                                <i class="fas fa-undo"></i> Reset
                            </button>
                            <button type="submit" class="btn btn-primary pulse">
                                <i class="fas fa-save"></i> Add Product
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            
        <?php elseif ($action === 'edit' && isset($product)): ?>
            <div class="card">
                <h2><i class="fas fa-edit"></i> Edit Product</h2>
                <form method="POST" action="products.php?action=edit">
                    <input type="hidden" name="id" value="<?php echo $product['id']; ?>">
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Product Name *</label>
                                <input type="text" name="name" class="form-control" 
                                       value="<?php echo htmlspecialchars($product['name']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Barcode *</label>
                                <input type="text" name="barcode" class="form-control" 
                                       value="<?php echo htmlspecialchars($product['barcode']); ?>" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Cost Price *</label>
                                <input type="number" name="cost_price" step="0.01" min="0" class="form-control" 
                                       value="<?php echo $product['cost_price']; ?>" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Selling Price *</label>
                                <input type="number" name="selling_price" step="0.01" min="0" class="form-control" 
                                       value="<?php echo $product['selling_price']; ?>" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Stock Quantity</label>
                                <input type="number" name="quantity_in_stock" min="0" class="form-control" 
                                       value="<?php echo $product['quantity_in_stock']; ?>">
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Expiry Date</label>
                                <input type="date" name="expiry_date" class="form-control" 
                                       value="<?php echo $product['expiry_date'] ?? ''; ?>">
                                <small class="text-muted">Leave blank if product doesn't expire</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Minimum Stock Level</label>
                                <input type="number" name="minimum_stock_level" min="0" class="form-control" 
                                       value="<?php echo $product['minimum_stock_level'] ?? 5; ?>">
                            </div>
                        </div>
                    </div>
                    
                    <div class="d-flex justify-content-between">
                        <a href="products.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Back
                        </a>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-warning">
                                <i class="fas fa-save"></i> Update Product
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            
        <?php else: ?>
            <div class="card">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2><i class="fas fa-list"></i> Products List</h2>
                    <a href="products.php?action=add" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add Product
                    </a>
                </div>
                
                <?php if (empty($products)): ?>
                    <div class="text-center text-muted py-5">
                        <i class="fas fa-box fa-3x mb-3"></i>
                        <h4>No products found</h4>
                        <p>Start by adding your first product.</p>
                        <a href="products.php?action=add" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Add Product
                        </a>
                    </div>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Name</th>
                                <th>Category</th>
                                <th>Barcode</th>
                                <th>Stock</th>
                                <th>Status</th>
                                <th>Expiry</th>
                                <th>Sales</th>
                                <th>Cost Price</th>
                                <th>Selling Price</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $product): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($product['code'] ?? $product['barcode']); ?></code></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                        <?php if (!empty($product['description'])): ?>
                                            <br><small class="text-muted"><?php echo htmlspecialchars(substr($product['description'], 0, 50)); ?>...</small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($product['category_name'] ?? 'N/A'); ?></td>
                                    <td><code><?php echo htmlspecialchars($product['barcode']); ?></code></td>
                                    <td>
                                        <span class="badge bg-<?php 
                                            echo $product['stock_status'] === 'Out of Stock' ? 'danger' : 
                                                 ($product['stock_status'] === 'Low Stock' ? 'warning' : 'success'); ?>">
                                            <?php echo $product['quantity_in_stock']; ?>
                                        </span>
                                        <br><small><?php echo $product['stock_status']; ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $product['is_active'] ? 'success' : 'danger'; ?>">
                                            <?php echo $product['is_active'] ? 'Active' : 'Inactive'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($product['expiry_date']): ?>
                                            <span class="badge bg-<?php 
                                                echo $product['expiry_status'] === 'Expired' ? 'danger' : 
                                                     ($product['expiry_status'] === 'Expiring Soon' ? 'warning' : 
                                                     ($product['expiry_status'] === 'Near Expiry' ? 'info' : 'success')); ?>">
                                                <?php echo $product['expiry_status']; ?>
                                            </span>
                                            <br><small><?php echo date('M d, Y', strtotime($product['expiry_date'])); ?></small>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">No Expiry</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $product['sales_status'] === 'Slow Moving' ? 'warning' : 'info'; ?>">
                                            <?php echo $product['sales_status']; ?>
                                        </span>
                                        <?php if ($product['total_sales'] > 0): ?>
                                            <br><small><?php echo $product['total_sales']; ?> sold</small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo formatCurrency($product['cost_price']); ?></td>
                                    <td><?php echo formatCurrency($product['selling_price']); ?></td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <a href="products.php?action=edit&id=<?php echo $product['id']; ?>" 
                                               class="btn btn-sm btn-warning" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="products.php?action=delete&id=<?php echo $product['id']; ?>" 
                                               class="btn btn-sm btn-danger" 
                                               onclick="return confirm('Are you sure you want to delete this product?')"
                                               title="Delete">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <div class="text-muted">
                        <small><i class="fas fa-info-circle"></i> Total Products: <?php echo count($products); ?></small>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Notifications Summary -->
    <?php if ($expiredCount > 0 || $nearExpiryCount > 0 || $lowStockCount > 0 || $slowMovingCount > 0): ?>
    <div class="card">
        <div class="card-header-custom">
            <i class="fas fa-bell"></i> Product Alerts & Notifications
        </div>
        <div class="card-body">
            <div class="row">
                <?php if ($expiredCount > 0): ?>
                <div class="col-md-3 mb-2">
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong><?php echo $expiredCount; ?></strong> Expired Products
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if ($nearExpiryCount > 0): ?>
                <div class="col-md-3 mb-2">
                    <div class="alert alert-warning alert-dismissible fade show" role="alert">
                        <i class="fas fa-clock"></i>
                        <strong><?php echo $nearExpiryCount; ?></strong> Expiring Soon
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if ($lowStockCount > 0): ?>
                <div class="col-md-3 mb-2">
                    <div class="alert alert-warning alert-dismissible fade show" role="alert">
                        <i class="fas fa-box-open"></i>
                        <strong><?php echo $lowStockCount; ?></strong> Low Stock Items
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if ($slowMovingCount > 0): ?>
                <div class="col-md-3 mb-2">
                    <div class="alert alert-info alert-dismissible fade show" role="alert">
                        <i class="fas fa-chart-line"></i>
                        <strong><?php echo $slowMovingCount; ?></strong> Slow Moving
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
        // Add some interactive animations
        document.addEventListener('DOMContentLoaded', function() {
            // Show welcome message
            <?php if ($expiredCount > 0): ?>
            Swal.fire({
                title: 'Expired Products Alert!',
                html: 'You have <strong><?php echo $expiredCount; ?></strong> expired products that need immediate attention.',
                icon: 'error',
                confirmButtonColor: '#e74a3b',
                confirmButtonText: 'View Products'
            });
            <?php elseif ($nearExpiryCount > 0): ?>
            Swal.fire({
                title: 'Products Expiring Soon!',
                html: 'You have <strong><?php echo $nearExpiryCount; ?></strong> products expiring in the next 7 days.',
                icon: 'warning',
                confirmButtonColor: '#f6c23e',
                confirmButtonText: 'View Products'
            });
            <?php endif; ?>
            
            // Animate cards on scroll
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.style.opacity = '1';
                        entry.target.style.transform = 'translateY(0)';
                    }
                });
            });
            
            document.querySelectorAll('.card').forEach(card => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                card.style.transition = 'all 0.6s ease';
                observer.observe(card);
            });
            
            // Add hover effects to buttons
            document.querySelectorAll('.btn').forEach(btn => {
                btn.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-2px)';
                });
                
                btn.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
            
            // Enhanced delete confirmation
            document.querySelectorAll('a[href*="action=delete"]').forEach(link => {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    const productName = this.closest('tr').querySelector('strong').textContent;
                    
                    Swal.fire({
                        title: 'Delete Product?',
                        html: 'Are you sure you want to delete <strong>' + productName + '</strong>?<br>This action cannot be undone!',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#e74a3b',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: 'Yes, delete it!',
                        cancelButtonText: 'Cancel'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            window.location.href = this.href;
                        }
                    });
                });
            });
            
            console.log('Products page loaded with beautiful design and SweetAlert!');
        });
    </script>
</body>
</html>
