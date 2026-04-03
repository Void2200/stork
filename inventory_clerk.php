<?php
require_once 'config.php';
requireLogin();

// Check permissions - only inventory clerk role
if (!hasRole('inventory_clerk')) {
    header('Location: dashboard.php');
    exit();
}

// Handle actions
$action = $_GET['action'] ?? 'view';
$message = '';
$error = '';

// Handle stock adjustment
if ($action === 'adjust' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $productId = (int)($_POST['product_id'] ?? 0);
    $adjustmentType = $_POST['adjustment_type'] ?? '';
    $quantity = (int)($_POST['quantity'] ?? 0);
    $reason = sanitize($_POST['reason'] ?? '');
    
    if ($productId <= 0 || empty($adjustmentType) || $quantity <= 0 || empty($reason)) {
        $error = "Please fill all required fields with valid values";
    } else {
        try {
            // Get current product info
            $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
            $stmt->execute([$productId]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$product) {
                $error = "Product not found";
            } else {
                // Calculate new quantity
                $currentQuantity = $product['quantity_in_stock'];
                $newQuantity = $adjustmentType === 'add' ? 
                    $currentQuantity + $quantity : 
                    $currentQuantity - $quantity;
                
                if ($newQuantity < 0) {
                    $error = "Cannot reduce quantity below zero";
                } else {
                    // Update product quantity
                    $stmt = $pdo->prepare("UPDATE products SET quantity_in_stock = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$newQuantity, $productId]);
                    
                    // Create stock movement record
                    $stmt = $pdo->prepare("
                        INSERT INTO stock_movements (
                            product_id, movement_type, quantity, reference_type, 
                            reference_id, user_id, created_at
                        ) VALUES (?, ?, ?, 'adjustment', ?, ?, NOW())
                    ");
                    $stmt->execute([$productId, $adjustmentType, $quantity, $productId, $_SESSION['user_id']]);
                    
                    $message = "Stock adjusted successfully!";
                    header('Location: inventory_clerk.php?message=' . urlencode($message));
                    exit();
                }
            }
        } catch (PDOException $e) {
            $error = "Error adjusting stock: " . $e->getMessage();
        }
    }
}

// Get products with stock information
try {
    $search = sanitize($_GET['search'] ?? '');
    $category = (int)($_GET['category'] ?? 0);
    $status = $_GET['status'] ?? '';
    
    $where = ['1=1'];
    $params = [];
    
    if ($search) {
        $where[] = "(p.name LIKE ? OR p.barcode LIKE ? OR p.code LIKE ?)";
        $searchParam = "%$search%";
        $params[] = $searchParam;
        $params[] = $searchParam;
        $params[] = $searchParam;
    }
    
    if ($category > 0) {
        $where[] = "p.category_id = ?";
        $params[] = $category;
    }
    
    if ($status === 'low_stock') {
        $where[] = "p.quantity_in_stock <= p.minimum_stock_level";
    } elseif ($status === 'out_of_stock') {
        $where[] = "p.quantity_in_stock = 0";
    }
    
    $whereClause = implode(' AND ', $where);
    
    $stmt = $pdo->query("
        SELECT p.*, c.name as category_name,
               CASE 
                   WHEN p.quantity_in_stock = 0 THEN 'Out of Stock'
                   WHEN p.quantity_in_stock <= p.minimum_stock_level THEN 'Low Stock'
                   ELSE 'In Stock'
               END as stock_status
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE $whereClause
        ORDER BY p.name ASC
    ");
    $products = $stmt->fetchAll();
    
    // Get categories
    $stmt = $pdo->query("SELECT * FROM categories WHERE is_active = 1 ORDER BY name");
    $categories = $stmt->fetchAll();
    
    // Get stock movements
    $stmt = $pdo->query("
        SELECT sm.*, p.name as product_name, u.full_name as user_name
        FROM stock_movements sm
        LEFT JOIN products p ON sm.product_id = p.id
        LEFT JOIN users u ON sm.user_id = u.id
        ORDER BY sm.created_at DESC
        LIMIT 10
    ");
    $stockMovements = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $products = [];
    $categories = [];
    $stockMovements = [];
    $error = "Error loading inventory data: " . $e->getMessage();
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
    <title>Inventory Clerk - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            min-height: 100vh;
            color: #333;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        .header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            text-align: center;
            animation: fadeInDown 0.8s ease;
        }
        .header h1 {
            font-size: 2.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 10px;
        }
        .header p {
            color: #666;
            font-size: 1.1rem;
        }
        .user-info {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 15px;
            padding: 15px;
            margin-bottom: 20px;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }
        .user-info h3 {
            color: #11998e;
            margin-bottom: 10px;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            text-align: center;
            transition: transform 0.3s ease;
            cursor: pointer;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }
        .card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            animation: fadeInUp 0.8s ease;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 30px 60px rgba(0, 0, 0, 0.15);
        }
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 50px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
        }
        .btn:active {
            transform: scale(0.95);
        }
        .btn-primary {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            color: white;
        }
        .btn-success {
            background: linear-gradient(135deg, #56ab2f 0%, #a8e063 100%);
            color: white;
        }
        .btn-warning {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            color: white;
        }
        .btn-danger {
            background: linear-gradient(135deg, #fc4c6e 0%, #f8b500 100%);
            color: white;
        }
        .btn-sm {
            padding: 8px 16px;
            font-size: 0.875rem;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }
        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: rgba(255, 255, 255, 0.8);
        }
        .form-control:focus {
            outline: none;
            border-color: #11998e;
            box-shadow: 0 0 0 3px rgba(17, 153, 142, 0.1);
        }
        .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: rgba(255, 255, 255, 0.8);
        }
        .form-select:focus {
            outline: none;
            border-color: #11998e;
            box-shadow: 0 0 0 3px rgba(17, 153, 142, 0.1);
        }
        .table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }
        .table th {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            color: white;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .table td {
            padding: 15px;
            border-bottom: 1px solid #f0f0f0;
            vertical-align: middle;
        }
        .table tbody tr:hover {
            background: rgba(17, 153, 142, 0.05);
        }
        .badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }
        .badge-success {
            background: linear-gradient(135deg, #56ab2f 0%, #a8e063 100%);
            color: white;
        }
        .badge-warning {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            color: white;
        }
        .badge-danger {
            background: linear-gradient(135deg, #fc4c6e 0%, #f8b500 100%);
            color: white;
        }
        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: none;
            font-weight: 500;
        }
        .alert-success {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            color: #155724;
        }
        .alert-danger {
            background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
            color: #721c24;
        }
        .d-flex {
            display: flex;
        }
        .justify-content-between {
            justify-content: space-between;
        }
        .align-items-center {
            align-items: center;
        }
        .gap-2 {
            gap: 10px;
        }
        .mb-3 {
            margin-bottom: 20px;
        }
        .mb-4 {
            margin-bottom: 30px;
        }
        .text-center {
            text-align: center;
        }
        .text-muted {
            color: #666;
        }
        .row {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
        }
        .col-md-6 {
            flex: 1;
        }
        .col-md-4 {
            flex: 1;
        }
        .col-md-3 {
            flex: 1;
        }
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
        }
        .modal.show {
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .modal-content {
            background: white;
            border-radius: 20px;
            padding: 30px;
            max-width: 500px;
            width: 90%;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
        }
        .modal-header {
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .modal-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: #333;
        }
        .modal-footer {
            margin-top: 20px;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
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
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-warehouse"></i> Inventory Clerk Dashboard</h1>
            <p>Stock Management and Inventory Control</p>
        </div>
        
        <div class="user-info">
            <h3><i class="fas fa-user"></i> Welcome, <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Inventory Clerk'); ?></h3>
            <p class="text-muted">Your role: Inventory Clerk | Today: <?php echo date('M d, Y'); ?></p>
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
        
        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card" onclick="filterByStatus('')">
                <div class="stat-number" style="color: #11998e;">
                    <?php 
                    $totalProducts = count($products);
                    echo $totalProducts; 
                    ?>
                </div>
                <div class="stat-label">Total Products</div>
            </div>
            <div class="stat-card" onclick="filterByStatus('in_stock')">
                <div class="stat-number" style="color: #56ab2f;">
                    <?php 
                    $inStock = count(array_filter($products, fn($p) => $p['stock_status'] === 'In Stock'));
                    echo $inStock; 
                    ?>
                </div>
                <div class="stat-label">In Stock</div>
            </div>
            <div class="stat-card" onclick="filterByStatus('low_stock')">
                <div class="stat-number" style="color: #f093fb;">
                    <?php 
                    $lowStock = count(array_filter($products, fn($p) => $p['stock_status'] === 'Low Stock'));
                    echo $lowStock; 
                    ?>
                </div>
                <div class="stat-label">Low Stock</div>
            </div>
            <div class="stat-card" onclick="filterByStatus('out_of_stock')">
                <div class="stat-number" style="color: #fc4c6e;">
                    <?php 
                    $outOfStock = count(array_filter($products, fn($p) => $p['stock_status'] === 'Out of Stock'));
                    echo $outOfStock; 
                    ?>
                </div>
                <div class="stat-label">Out of Stock</div>
            </div>
        </div>
        
        <!-- Inventory Table -->
        <div class="card">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-list"></i> Inventory Overview</h2>
                <div class="d-flex gap-2">
                    <a href="dashboard.php" class="btn btn-primary">
                        <i class="fas fa-home"></i> Dashboard
                    </a>
                    <a href="logout.php" class="btn btn-danger">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <!-- Filters -->
            <div class="row mb-4">
                <div class="col-md-4">
                    <input type="text" class="form-control" placeholder="Search products..." 
                           value="<?php echo htmlspecialchars($search); ?>" id="searchInput">
                </div>
                <div class="col-md-3">
                    <select class="form-select" id="categoryFilter">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo $cat['id']; ?>" <?php echo $category == $cat['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <select class="form-select" id="statusFilter">
                        <option value="">All Status</option>
                        <option value="in_stock" <?php echo $status === 'in_stock' ? 'selected' : ''; ?>>In Stock</option>
                        <option value="low_stock" <?php echo $status === 'low_stock' ? 'selected' : ''; ?>>Low Stock</option>
                        <option value="out_of_stock" <?php echo $status === 'out_of_stock' ? 'selected' : ''; ?>>Out of Stock</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-primary w-100" onclick="filterInventory()">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                </div>
            </div>
            
            <?php if (empty($products)): ?>
                <div class="text-center text-muted py-5">
                    <i class="fas fa-warehouse fa-3x mb-3"></i>
                    <h4>No inventory items found</h4>
                    <p>No products available in the inventory.</p>
                </div>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Name</th>
                            <th>Category</th>
                            <th>Current Stock</th>
                            <th>Status</th>
                            <th>Min Level</th>
                            <th>Max Level</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $product): ?>
                            <tr>
                                <td><code><?php echo htmlspecialchars($product['code']); ?></code></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($product['barcode']); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($product['category_name'] ?? 'N/A'); ?></td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $product['stock_status'] === 'Out of Stock' ? 'danger' : 
                                             ($product['stock_status'] === 'Low Stock' ? 'warning' : 'success'); ?>">
                                        <?php echo $product['quantity_in_stock']; ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $product['stock_status'] === 'Out of Stock' ? 'danger' : 
                                             ($product['stock_status'] === 'Low Stock' ? 'warning' : 'success'); ?>">
                                        <?php echo $product['stock_status']; ?>
                                    </span>
                                </td>
                                <td><?php echo $product['minimum_stock_level']; ?></td>
                                <td><?php echo $product['maximum_stock_level']; ?></td>
                                <td>
                                    <div class="d-flex gap-1">
                                        <button class="btn btn-sm btn-primary" onclick="adjustStock(<?php echo $product['id']; ?>)">
                                            <i class="fas fa-edit"></i> Adjust
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <div class="text-muted">
                    <small><i class="fas fa-info-circle"></i> Total Items: <?php echo count($products); ?></small>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Stock Movements -->
        <div class="card">
            <h2><i class="fas fa-history"></i> Recent Stock Movements</h2>
            <?php if (empty($stockMovements)): ?>
                <div class="text-center text-muted py-4">
                    <i class="fas fa-history fa-2x mb-3"></i>
                    <p>No stock movements recorded yet.</p>
                </div>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Product</th>
                            <th>Type</th>
                            <th>Quantity</th>
                            <th>User</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stockMovements as $movement): ?>
                            <tr>
                                <td><?php echo date('M d, Y H:i', strtotime($movement['created_at'])); ?></td>
                                <td><?php echo htmlspecialchars($movement['product_name']); ?></td>
                                <td>
                                    <span class="badge bg-<?php echo $movement['movement_type'] === 'add' ? 'success' : 'warning'; ?>">
                                        <?php echo ucfirst($movement['movement_type']); ?>
                                    </span>
                                </td>
                                <td><?php echo $movement['quantity']; ?></td>
                                <td><?php echo htmlspecialchars($movement['user_name'] ?? 'System'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Stock Adjustment Modal -->
    <div id="adjustStockModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-edit"></i> Adjust Stock</h5>
                <button class="btn btn-secondary" onclick="closeModal()">×</button>
            </div>
            <form method="POST" action="inventory_clerk.php?action=adjust">
                <div class="modal-body">
                    <input type="hidden" name="product_id" id="adjustProductId">
                    
                    <div class="form-group">
                        <label class="form-label">Adjustment Type</label>
                        <select name="adjustment_type" class="form-select" required>
                            <option value="">Select Type</option>
                            <option value="add">Add Stock</option>
                            <option value="subtract">Remove Stock</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Quantity</label>
                        <input type="number" name="quantity" class="form-control" min="1" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Reason</label>
                        <textarea name="reason" class="form-control" rows="3" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Adjust Stock
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function adjustStock(productId) {
            console.log('Adjust stock clicked for product:', productId);
            document.getElementById('adjustProductId').value = productId;
            document.getElementById('adjustStockModal').classList.add('show');
        }
        
        function closeModal() {
            document.getElementById('adjustStockModal').classList.remove('show');
        }
        
        function filterInventory() {
            console.log('Filter inventory clicked');
            const search = document.getElementById('searchInput').value;
            const category = document.getElementById('categoryFilter').value;
            const status = document.getElementById('statusFilter').value;
            
            console.log('Filter values:', { search, category, status });
            
            let url = 'inventory_clerk.php?';
            if (search) url += 'search=' + encodeURIComponent(search) + '&';
            if (category) url += 'category=' + category + '&';
            if (status) url += 'status=' + status + '&';
            
            console.log('Redirecting to:', url.slice(0, -1));
            window.location.href = url.slice(0, -1);
        }
        
        function filterByStatus(status) {
            console.log('Filter by status:', status);
            const url = status ? 'inventory_clerk.php?status=' + status : 'inventory_clerk.php';
            console.log('Redirecting to:', url);
            window.location.href = url;
        }
        
        // Search on Enter key
        document.getElementById('searchInput')?.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                console.log('Search on Enter pressed');
                filterInventory();
            }
        });
        
        // Auto-filter on change
        document.getElementById('categoryFilter')?.addEventListener('change', function() {
            console.log('Category filter changed');
            filterInventory();
        });
        
        document.getElementById('statusFilter')?.addEventListener('change', function() {
            console.log('Status filter changed');
            filterInventory();
        });
        
        // Close modal when clicking outside
        document.getElementById('adjustStockModal')?.addEventListener('click', function(e) {
            if (e.target === this) {
                console.log('Modal background clicked');
                closeModal();
            }
        });
        
        // Add animations and click feedback
        document.addEventListener('DOMContentLoaded', function() {
            console.log('Inventory Clerk page loaded successfully');
            console.log('Total products:', <?php echo count($products); ?>);
            console.log('Stock movements:', <?php echo count($stockMovements); ?>);
            
            // Test stat card clicks
            document.querySelectorAll('.stat-card').forEach((card, index) => {
                card.addEventListener('click', function() {
                    const label = this.querySelector('.stat-label').textContent;
                    console.log('Stat card clicked:', label);
                });
            });
            
            // Add click feedback to all buttons
            document.querySelectorAll('.btn').forEach((btn, index) => {
                btn.addEventListener('click', function() {
                    const text = this.textContent.trim();
                    console.log('Button clicked:', text, 'index:', index);
                    
                    // Visual feedback
                    this.style.transform = 'scale(0.95)';
                    setTimeout(() => {
                        this.style.transform = '';
                    }, 100);
                });
            });
        });
    </script>
</body>
</html>
