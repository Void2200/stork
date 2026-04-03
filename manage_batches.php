<?php
require_once 'config.php';
requireLogin();

// Check permissions
if (!hasRole('admin') && !hasRole('inventory_clerk')) {
    redirectWithMessage('dashboard.php', 'Access denied', 'danger');
}

$productId = (int)($_GET['product_id'] ?? 0);
$product = null;
$batches = [];

// Get product info
if ($productId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND has_expiration = TRUE");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    
    if ($product) {
        // Get existing batches
        $stmt = $pdo->prepare("
            SELECT * FROM product_batches 
            WHERE product_id = ? AND remaining_quantity > 0
            ORDER BY expiry_date ASC
        ");
        $stmt->execute([$productId]);
        $batches = $stmt->fetchAll();
    }
}

// Handle batch addition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_batch'])) {
    $batchNumber = sanitize($_POST['batch_number']);
    $quantity = (int)$_POST['quantity'];
    $costPrice = (float)$_POST['cost_price'];
    $manufactureDate = $_POST['manufacture_date'] ?? null;
    $expiryDate = $_POST['expiry_date'] ?? null;
    $notes = sanitize($_POST['notes'] ?? '');
    
    if (empty($batchNumber) || $quantity <= 0 || empty($expiryDate)) {
        $error = 'Please fill in all required fields';
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO product_batches 
                (product_id, batch_number, quantity, remaining_quantity, cost_price, manufacture_date, expiry_date, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$productId, $batchNumber, $quantity, $quantity, $costPrice, $manufactureDate, $expiryDate, $notes]);
            
            // Record stock movement for batch only
            $stmt = $pdo->prepare("
                INSERT INTO stock_movements 
                (product_id, movement_type, quantity, reference_type, notes, user_id)
                VALUES (?, 'purchase', ?, 'batch', 'Batch: $batchNumber', ?)
            ");
            $stmt->execute([$productId, $quantity, $_SESSION['user_id']]);
            
            $message = 'Batch added successfully!';
            header("Location: manage_batches.php?product_id=$productId&message=" . urlencode($message));
            exit();
        } catch (Exception $e) {
            $error = 'Error adding batch: ' . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Batches - <?php echo htmlspecialchars($product['name'] ?? 'Product'); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .content-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .navbar {
            background: #2c3e50;
            padding: 1rem 0;
        }
        .navbar-brand {
            color: white !important;
            font-weight: bold;
        }
        .nav-link {
            color: #ecf0f1 !important;
        }
        .nav-link:hover {
            color: #3498db !important;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-store me-2"></i>Stork POS
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="pos.php">POS</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="products.php">Products</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="inventory.php">Inventory</a>
                    </li>
                </ul>
                <ul class="navbar-nav">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user me-1"></i><?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?>
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="profile.php">Profile</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="logout.php">Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Manage Batches</h1>
                    <a href="products.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Back to Products
                    </a>
                </div>
                
                <?php if (isset($message)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($error)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($product): ?>
                    <div class="content-card mb-4">
                        <h4>Product: <?php echo htmlspecialchars($product['name']); ?></h4>
                        <p class="text-muted">Barcode: <?php echo htmlspecialchars($product['barcode']); ?></p>
                        <p>Current Stock: <?php echo number_format($product['quantity_in_stock']); ?> <?php echo htmlspecialchars($product['unit']); ?></p>
                    </div>
                    
                    <!-- Add New Batch Form -->
                    <div class="content-card mb-4">
                        <h5><i class="fas fa-plus me-2"></i>Add New Batch</h5>
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6">
                                    <label class="form-label">Batch Number *</label>
                                    <input type="text" class="form-control" name="batch_number" 
                                           value="BATCH<?php echo date('Ym'); ?>001" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Quantity *</label>
                                    <input type="number" class="form-control" name="quantity" 
                                           min="1" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Cost Price *</label>
                                    <input type="number" class="form-control" name="cost_price" 
                                           step="0.01" min="0" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Manufacture Date</label>
                                    <input type="date" class="form-control" name="manufacture_date">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Expiry Date *</label>
                                    <input type="date" class="form-control" name="expiry_date" 
                                           required min="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Notes</label>
                                    <input type="text" class="form-control" name="notes" 
                                           placeholder="Optional notes">
                                </div>
                                <div class="col-12">
                                    <button type="submit" name="add_batch" class="btn btn-primary">
                                        <i class="fas fa-save me-2"></i>Add Batch
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                    
                    <!-- Existing Batches -->
                    <div class="content-card">
                        <h5><i class="fas fa-list me-2"></i>Existing Batches</h5>
                        <?php if (empty($batches)): ?>
                            <p class="text-muted">No batches found for this product.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Batch Number</th>
                                            <th>Quantity</th>
                                            <th>Remaining</th>
                                            <th>Cost Price</th>
                                            <th>Manufacture Date</th>
                                            <th>Expiry Date</th>
                                            <th>Days Until Expiry</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($batches as $batch): ?>
                                            <?php 
                                            $daysUntilExpiry = (strtotime($batch['expiry_date']) - strtotime(date('Y-m-d'))) / 86400;
                                            $statusClass = $daysUntilExpiry <= 7 ? 'danger' : ($daysUntilExpiry <= 30 ? 'warning' : 'success');
                                            $statusText = $daysUntilExpiry <= 0 ? 'Expired' : ($daysUntilExpiry <= 7 ? 'Expiring Soon' : ($daysUntilExpiry <= 30 ? 'Expiring' : 'Good'));
                                            ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($batch['batch_number']); ?></td>
                                                <td><?php echo number_format($batch['quantity']); ?></td>
                                                <td><?php echo number_format($batch['remaining_quantity']); ?></td>
                                                <td><?php echo formatCurrency($batch['cost_price']); ?></td>
                                                <td><?php echo $batch['manufacture_date'] ? date('M j, Y', strtotime($batch['manufacture_date'])) : 'N/A'; ?></td>
                                                <td><?php echo date('M j, Y', strtotime($batch['expiry_date'])); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $statusClass; ?>">
                                                        <?php echo floor($daysUntilExpiry); ?> days
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo $statusClass; ?>">
                                                        <?php echo $statusText; ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                <?php else: ?>
                    <div class="content-card">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Product not found or does not have expiration tracking enabled.
                        </div>
                        <a href="products.php" class="btn btn-primary">Back to Products</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
