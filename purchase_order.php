<?php
require_once 'config.php';
requireLogin();

// Check permissions
if (!hasRole('admin') && !hasRole('purchasing_clerk')) {
    header('Location: dashboard.php');
    exit();
}

// Handle actions
$action = $_GET['action'] ?? 'view';
$message = '';
$error = '';

// Handle purchase order creation
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $supplierId = (int)($_POST['supplier_id'] ?? 0);
    $orderDate = $_POST['order_date'] ?? date('Y-m-d');
    $expectedDate = $_POST['expected_date'] ?? '';
    $notes = sanitize($_POST['notes'] ?? '');
    
    if ($supplierId <= 0 || empty($orderDate)) {
        $error = "Please fill all required fields";
    } else {
        try {
            // Create purchase order
            $stmt = $pdo->prepare("
                INSERT INTO purchase_orders (
                    supplier_id, order_date, expected_date, notes, 
                    status, user_id, created_at
                ) VALUES (?, ?, ?, ?, 'pending', ?, NOW())
            ");
            $stmt->execute([$supplierId, $orderDate, $expectedDate, $notes, $_SESSION['user_id']]);
            
            $orderId = $pdo->lastInsertId();
            
            // Add order items if any
            if (isset($_POST['items']) && is_array($_POST['items'])) {
                foreach ($_POST['items'] as $item) {
                    if (!empty($item['product_id']) && !empty($item['quantity'])) {
                        $stmt = $pdo->prepare("
                            INSERT INTO purchase_order_items (
                                purchase_order_id, product_id, quantity, 
                                unit_price, total_price
                            ) VALUES (?, ?, ?, ?, ?)
                        ");
                        $totalPrice = $item['quantity'] * $item['unit_price'];
                        $stmt->execute([
                            $orderId, $item['product_id'], $item['quantity'], 
                            $item['unit_price'], $totalPrice
                        ]);
                    }
                }
            }
            
            $message = "Purchase order created successfully!";
            header('Location: purchase_order.php?message=' . urlencode($message));
            exit();
            
        } catch (PDOException $e) {
            $error = "Error creating purchase order: " . $e->getMessage();
        }
    }
}

// Get purchase orders
try {
    $stmt = $pdo->query("
        SELECT po.*, s.name as supplier_name, u.full_name as user_name
        FROM purchase_orders po
        LEFT JOIN suppliers s ON po.supplier_id = s.id
        LEFT JOIN users u ON po.user_id = u.id
        ORDER BY po.created_at DESC
    ");
    $purchaseOrders = $stmt->fetchAll();
    
    // Get suppliers
    $stmt = $pdo->query("SELECT * FROM suppliers WHERE is_active = 1 ORDER BY name");
    $suppliers = $stmt->fetchAll();
    
    // Get products
    $stmt = $pdo->query("SELECT * FROM products WHERE is_active = 1 ORDER BY name");
    $products = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $purchaseOrders = [];
    $suppliers = [];
    $products = [];
    $error = "Error loading data: " . $e->getMessage();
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
    <title>Purchase Orders - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
        }
        .header h1 {
            font-size: 2.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 10px;
        }
        .card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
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
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }
        .btn-warning {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
        }
        .btn-danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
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
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
            background: rgba(102, 126, 234, 0.05);
        }
        .badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }
        .badge-warning {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
        }
        .badge-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }
        .badge-danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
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
        .form-group {
            margin-bottom: 20px;
        }
        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }
        .form-control, .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: rgba(255, 255, 255, 0.8);
        }
        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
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
            max-width: 800px;
            width: 90%;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
            max-height: 90vh;
            overflow-y: auto;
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
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-shopping-cart"></i> Purchase Orders</h1>
            <p>Manage your purchase orders and supplier relationships</p>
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
        
        <div class="card">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-list"></i> Purchase Orders</h2>
                <button class="btn btn-primary" onclick="openModal()">
                    <i class="fas fa-plus"></i> Create Purchase Order
                </button>
            </div>
            
            <?php if (empty($purchaseOrders)): ?>
                <div class="text-center text-muted py-5">
                    <i class="fas fa-shopping-cart fa-3x mb-3"></i>
                    <h4>No purchase orders found</h4>
                    <p>Create your first purchase order to get started.</p>
                    <button class="btn btn-primary" onclick="openModal()">
                        <i class="fas fa-plus"></i> Create Purchase Order
                    </button>
                </div>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Supplier</th>
                            <th>Order Date</th>
                            <th>Expected Date</th>
                            <th>Status</th>
                            <th>Total Amount</th>
                            <th>Created By</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($purchaseOrders as $order): ?>
                            <tr>
                                <td><code>#<?php echo str_pad($order['id'], 6, '0', STR_PAD_LEFT); ?></code></td>
                                <td><?php echo htmlspecialchars($order['supplier_name'] ?? 'N/A'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($order['order_date'])); ?></td>
                                <td><?php echo $order['expected_date'] ? date('M d, Y', strtotime($order['expected_date'])) : 'Not set'; ?></td>
                                <td>
                                    <span class="badge badge-<?php 
                                        echo $order['status'] === 'completed' ? 'success' : 
                                             ($order['status'] === 'cancelled' ? 'danger' : 'warning'); ?>">
                                        <?php echo ucfirst($order['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo formatCurrency($order['total_amount'] ?? 0); ?></td>
                                <td><?php echo htmlspecialchars($order['user_name'] ?? 'Unknown'); ?></td>
                                <td>
                                    <div class="d-flex gap-1">
                                        <button class="btn btn-sm btn-primary" onclick="viewOrder(<?php echo $order['id']; ?>)">
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                        <button class="btn btn-sm btn-success" onclick="editOrder(<?php echo $order['id']; ?>)">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Create Purchase Order Modal -->
    <div id="createOrderModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-plus"></i> Create Purchase Order</h5>
                <button class="btn btn-secondary" onclick="closeModal()">×</button>
            </div>
            <form method="POST" action="purchase_order.php?action=create">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label">Supplier</label>
                        <select name="supplier_id" class="form-select" required>
                            <option value="">Select Supplier</option>
                            <?php foreach ($suppliers as $supplier): ?>
                                <option value="<?php echo $supplier['id']; ?>">
                                    <?php echo htmlspecialchars($supplier['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Order Date</label>
                        <input type="date" name="order_date" class="form-control" 
                               value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Expected Date</label>
                        <input type="date" name="expected_date" class="form-control">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="3"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Order Items</label>
                        <div id="orderItems">
                            <div class="row mb-3">
                                <div class="col-md-4">
                                    <select name="items[0][product_id]" class="form-select">
                                        <option value="">Select Product</option>
                                        <?php foreach ($products as $product): ?>
                                            <option value="<?php echo $product['id']; ?>">
                                                <?php echo htmlspecialchars($product['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <input type="number" name="items[0][quantity]" class="form-control" 
                                           placeholder="Qty" min="1">
                                </div>
                                <div class="col-md-3">
                                    <input type="number" name="items[0][unit_price]" class="form-control" 
                                           placeholder="Unit Price" step="0.01" min="0">
                                </div>
                                <div class="col-md-3">
                                    <button type="button" class="btn btn-success" onclick="addOrderItem()">
                                        <i class="fas fa-plus"></i> Add Item
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Create Order
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function openModal() {
            document.getElementById('createOrderModal').classList.add('show');
        }
        
        function closeModal() {
            document.getElementById('createOrderModal').classList.remove('show');
        }
        
        function addOrderItem() {
            const container = document.getElementById('orderItems');
            const itemCount = container.querySelectorAll('.row').length;
            
            const newRow = document.createElement('div');
            newRow.className = 'row mb-3';
            newRow.innerHTML = `
                <div class="col-md-4">
                    <select name="items[${itemCount}][product_id]" class="form-select">
                        <option value="">Select Product</option>
                        <?php foreach ($products as $product): ?>
                            <option value="<?php echo $product['id']; ?>">
                                <?php echo htmlspecialchars($product['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <input type="number" name="items[${itemCount}][quantity]" class="form-control" 
                           placeholder="Qty" min="1">
                </div>
                <div class="col-md-3">
                    <input type="number" name="items[${itemCount}][unit_price]" class="form-control" 
                           placeholder="Unit Price" step="0.01" min="0">
                </div>
                <div class="col-md-3">
                    <button type="button" class="btn btn-danger" onclick="removeOrderItem(this)">
                        <i class="fas fa-trash"></i> Remove
                    </button>
                </div>
            `;
            
            container.appendChild(newRow);
        }
        
        function removeOrderItem(button) {
            button.closest('.row').remove();
        }
        
        function viewOrder(orderId) {
            console.log('View order:', orderId);
            // Implement view order functionality
        }
        
        function editOrder(orderId) {
            console.log('Edit order:', orderId);
            // Implement edit order functionality
        }
        
        // Close modal when clicking outside
        document.getElementById('createOrderModal')?.addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        // Add animations and click feedback
        document.addEventListener('DOMContentLoaded', function() {
            console.log('Purchase Orders page loaded successfully');
            
            // Add click feedback to all buttons
            document.querySelectorAll('.btn').forEach((btn) => {
                btn.addEventListener('click', function() {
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
