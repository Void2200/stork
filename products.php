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
$editProduct = null; // Separate variable for edit form
if ($action === 'edit' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    error_log("EDIT REQUEST: Trying to edit product with ID: $id");
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $editProduct = $stmt->fetch(PDO::FETCH_ASSOC); // Use different variable name
        
        // Also set $product for backward compatibility
        $product = $editProduct;
        
        if (!$editProduct) {
            $error = "Product not found with ID: $id";
            error_log("EDIT ERROR: Product with ID $id not found in database");
        } else {
            error_log("EDIT SUCCESS: Loaded product - ID: $id, Name: " . $editProduct['name'] . ", Barcode: " . $editProduct['barcode']);
        }
    } catch (PDOException $e) {
        $error = "Error loading product: " . $e->getMessage();
        error_log("EDIT DB ERROR: " . $e->getMessage());
    }
}

// Get products list with expiry and sales information
$productsList = [];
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
    $productsList = $stmt->fetchAll();
    
    // Generate notifications for critical products
    $expiredCount = 0;
    $nearExpiryCount = 0;
    $lowStockCount = 0;
    $slowMovingCount = 0;
    
    foreach ($productsList as $product) {
        if ($product['expiry_status'] === 'Expired') $expiredCount++;
        if ($product['expiry_status'] === 'Expiring Soon') $nearExpiryCount++;
        if ($product['stock_status'] === 'Low Stock' || $product['stock_status'] === 'Out of Stock') $lowStockCount++;
        if ($product['sales_status'] === 'Slow Moving') $slowMovingCount++;
    }
    
} catch (PDOException $e) {
    $productsList = [];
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
        
        /* Forms */
        .form-control-custom {
            border: 2px solid #e3e6f0;
            border-radius: 0.35rem;
            padding: 0.75rem 1rem;
            font-size: 0.875rem;
            transition: all 0.3s;
        }
        
        .form-control-custom:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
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
                <a href="products.php" class="sidebar-link active">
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
                <i class="fas fa-box me-2"></i>
                Products Management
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
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
                <?php if ($action === 'add'): ?>
            <div class="dashboard-card">
                <div class="card-header-custom">
                    <i class="fas fa-plus-circle"></i> Add New Product
                </div>
                <div class="card-body">
                    <form method="POST" action="products.php?action=add">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Product Name *</label>
                                <input type="text" name="name" class="form-control form-control-custom" placeholder="Enter product name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Barcode *</label>
                                <input type="text" name="barcode" class="form-control form-control-custom" placeholder="Enter barcode" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Cost Price *</label>
                                <input type="number" name="cost_price" step="0.01" min="0" class="form-control form-control-custom" placeholder="0.00" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Selling Price *</label>
                                <input type="number" name="selling_price" step="0.01" min="0" class="form-control form-control-custom" placeholder="0.00" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Initial Stock</label>
                                <input type="number" name="quantity_in_stock" min="0" class="form-control form-control-custom" placeholder="0" value="0">
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Expiry Date</label>
                                <input type="date" name="expiry_date" class="form-control form-control-custom">
                                <small class="text-muted">Leave blank if product doesn't expire</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Minimum Stock Level</label>
                                <input type="number" name="minimum_stock_level" min="0" class="form-control form-control-custom" placeholder="5" value="5">
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Category</label>
                                <select name="category_id" class="form-select form-control-custom">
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
                                <select name="unit_of_measure" class="form-select form-control-custom">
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
                        <textarea name="description" class="form-control form-control-custom" rows="3" placeholder="Enter product description"></textarea>
                    </div>
                    
                    <div class="d-flex justify-content-between">
                        <a href="products.php" class="btn btn-custom btn-secondary-custom">
                            <i class="fas fa-arrow-left me-2"></i> Back
                        </a>
                        <div class="d-flex gap-2">
                            <button type="reset" class="btn btn-custom btn-warning-custom">
                                <i class="fas fa-undo me-2"></i> Reset
                            </button>
                            <button type="submit" class="btn btn-custom btn-primary-custom">
                                <i class="fas fa-save me-2"></i> Add Product
                            </button>
                        </div>
                    </div>
                    </form>
                </div>
            </div>
            
        <?php elseif ($action === 'edit' && isset($editProduct)): ?>
            <?php 
            error_log("EDIT FORM: Displaying edit form for product - ID: " . $editProduct['id'] . ", Name: " . $editProduct['name']);
            ?>
            <div class="dashboard-card">
                <div class="card-header-custom">
                    <i class="fas fa-edit"></i> Edit Product
                    <small class="ms-2 text-muted">ID: <?php echo $editProduct['id']; ?> - <?php echo htmlspecialchars($editProduct['name']); ?></small>
                </div>
                <div class="card-body">
                    <?php if ($error): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <?php echo htmlspecialchars($error); ?>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="products.php?action=edit">
                    <input type="hidden" name="id" value="<?php echo $editProduct['id']; ?>">
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Product Name *</label>
                                <input type="text" name="name" class="form-control form-control-custom" 
                                       value="<?php echo htmlspecialchars($editProduct['name']); ?>" required>
                                <small class="text-muted">Currently: <?php echo htmlspecialchars($editProduct['name']); ?></small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Barcode *</label>
                                <input type="text" name="barcode" class="form-control form-control-custom" 
                                       value="<?php echo htmlspecialchars($editProduct['barcode']); ?>" required>
                                <small class="text-muted">Currently: <?php echo htmlspecialchars($editProduct['barcode']); ?></small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Cost Price *</label>
                                <input type="number" name="cost_price" step="0.01" min="0" class="form-control form-control-custom" 
                                       value="<?php echo $editProduct['cost_price']; ?>" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Selling Price *</label>
                                <input type="number" name="selling_price" step="0.01" min="0" class="form-control form-control-custom" 
                                       value="<?php echo $editProduct['selling_price']; ?>" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Stock Quantity</label>
                                <input type="number" name="quantity_in_stock" min="0" class="form-control form-control-custom" 
                                       value="<?php echo $editProduct['quantity_in_stock']; ?>">
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Expiry Date</label>
                                <input type="date" name="expiry_date" class="form-control form-control-custom" 
                                       value="<?php echo $editProduct['expiry_date'] ?? ''; ?>">
                                <small class="text-muted">Leave blank if product doesn't expire</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Minimum Stock Level</label>
                                <input type="number" name="minimum_stock_level" min="0" class="form-control form-control-custom" 
                                       value="<?php echo $editProduct['minimum_stock_level'] ?? 5; ?>">
                            </div>
                        </div>
                    </div>
                    
                    <div class="d-flex justify-content-between">
                        <a href="products.php" class="btn btn-custom btn-secondary-custom">
                            <i class="fas fa-arrow-left"></i> Back
                        </a>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-custom btn-warning-custom">
                                <i class="fas fa-save"></i> Update Product
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            
        <?php else: ?>
            <div class="dashboard-card">
                <div class="card-header-custom">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <i class="fas fa-list me-2"></i> Products List
                        </div>
                        <div class="d-flex gap-2">
                            <button onclick="printSelectedBarcodes()" class="btn btn-custom btn-success-custom">
                                <i class="fas fa-print me-2"></i> Print Selected
                            </button>
                            <a href="products.php?action=add" class="btn btn-custom btn-primary-custom">
                                <i class="fas fa-plus me-2"></i> Add Product
                            </a>
                        </div>
                    </div>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($productsList)): ?>
                        <div class="text-center text-muted py-5">
                            <i class="fas fa-box fa-3x mb-3"></i>
                            <h4>No products found</h4>
                            <p>Start by adding your first product.</p>
                            <a href="products.php?action=add" class="btn btn-custom btn-primary-custom">
                                <i class="fas fa-plus me-2"></i> Add Product
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-custom mb-0">
                                <thead>
                                    <tr>
                                        <th width="50">
                                            <input type="checkbox" id="selectAllProducts" onchange="toggleAllProducts()">
                                        </th>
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
                            <?php foreach ($productsList as $product): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" class="product-checkbox" value="<?php echo $product['id']; ?>">
                                    </td>
                                    <td><code><?php echo htmlspecialchars($product['code'] ?? $product['barcode']); ?></code></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                        <?php if (!empty($product['description'])): ?>
                                            <br><small class="text-muted"><?php echo htmlspecialchars(substr($product['description'], 0, 50)); ?>...</small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($product['category_name'] ?? 'N/A'); ?></td>
                                    <td>
    <div class="d-flex align-items-center">
        <img src="barcode_image_generator.php?action=preview&product_id=<?php echo $product['id']; ?>" 
             alt="Barcode" 
             class="me-2" 
             style="height: 30px; border: 1px solid #ddd; background: white;"
             onerror="this.style.display='none'; this.nextElementSibling.style.display='inline';">
        <code style="display: none;"><?php echo htmlspecialchars($product['barcode']); ?></code>
    </div>
</td>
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
                                        <div class="btn-group" role="group">
                                            <a href="products.php?action=edit&id=<?php echo $product['id']; ?>" 
                                               class="btn btn-sm btn-custom btn-info-custom" 
                                               title="Edit Product ID: <?php echo $product['id']; ?>">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="products.php?action=delete&id=<?php echo $product['id']; ?>" 
                                               class="btn btn-sm btn-custom btn-danger-custom" 
                                               onclick="return confirm('Are you sure you want to delete this product?')"
                                               title="Delete">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                            <button onclick="printBarcode(<?php echo $product['id']; ?>)" 
                                                    class="btn btn-sm btn-custom btn-success-custom" 
                                                    title="Print Barcode">
                                                <i class="fas fa-print"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        </div>
    </div>
    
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
            
            document.querySelectorAll('.dashboard-card').forEach(card => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                card.style.transition = 'all 0.6s ease';
                observer.observe(card);
            });
            
            // Add hover effects to buttons
            document.querySelectorAll('.btn-custom').forEach(btn => {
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
            
            // Print barcode function
            window.printBarcode = function(productId) {
                Swal.fire({
                    title: 'Print Options',
                    html: 'Choose how you want to print the barcode:',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#4e73df',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Quick Print',
                    cancelButtonText: 'Cancel',
                    showDenyButton: true,
                    denyButtonText: 'Advanced Layout',
                    denyButtonColor: '#1cc88a'
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Quick print - open barcode image generator
                        window.open('barcode_image_generator.php?action=preview&product_id=' + productId, '_blank');
                    } else if (result.isDenied) {
                        // Advanced layout - open professional printer
                        window.open('barcode_printer_layout.php', '_blank');
                    }
                });
            };
            
            // Toggle all products selection
            window.toggleAllProducts = function() {
                const selectAll = document.getElementById('selectAllProducts');
                const checkboxes = document.querySelectorAll('.product-checkbox');
                checkboxes.forEach(checkbox => checkbox.checked = selectAll.checked);
            };
            
            // Print selected barcodes
            window.printSelectedBarcodes = function() {
                const selectedProducts = Array.from(document.querySelectorAll('.product-checkbox:checked'))
                    .map(cb => cb.value);
                
                if (selectedProducts.length === 0) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'No Products Selected',
                        text: 'Please select at least one product to print barcodes.',
                        timer: 2000
                    });
                    return;
                }
                
                Swal.fire({
                    title: 'Print Selected Barcodes',
                    html: `You have selected <strong>${selectedProducts.length}</strong> product(s). Choose print option:`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#4e73df',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Quick Print',
                    cancelButtonText: 'Cancel',
                    showDenyButton: true,
                    denyButtonText: 'Professional Layout',
                    denyButtonColor: '#1cc88a'
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Quick print - open multiple tabs
                        selectedProducts.forEach(productId => {
                            window.open('barcode_image_generator.php?action=preview&product_id=' + productId, '_blank');
                        });
                    } else if (result.isDenied) {
                        // Professional layout - pass selected products
                        const productIds = selectedProducts.join(',');
                        window.open(`barcode_printer_layout.php?selected=${productIds}`, '_blank');
                    }
                });
            };
            
            console.log('Products page loaded with beautiful design and SweetAlert!');
        });
    </script>
</body>
</html>
