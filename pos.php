<?php
require_once 'config.php';
requireLogin();

// Check permissions
if (!hasRole('admin') && !hasRole('cashier')) {
    redirectWithMessage('dashboard.php', 'Access denied. You do not have permission to access POS.', 'danger');
}

// Initialize cart
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Handle POS actions
$action = $_GET['action'] ?? 'view';
$message = '';
$error = '';

switch ($action) {
    case 'add_to_cart':
        $productId = (int)($_POST['product_id'] ?? 0);
        $quantity = (int)($_POST['quantity'] ?? 1);
        
        if ($productId > 0 && $quantity > 0) {
            try {
                // Get product info
                $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND is_active = TRUE");
                $stmt->execute([$productId]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$product) {
                    $error = 'Product not found.';
                } elseif ($product['quantity_in_stock'] < $quantity) {
                    $error = 'Insufficient stock. Only ' . $product['quantity_in_stock'] . ' available.';
                } else {
                    // Add to cart
                    if (isset($_SESSION['cart'][$productId])) {
                        $newQuantity = $_SESSION['cart'][$productId]['quantity'] + $quantity;
                        if ($newQuantity > $product['quantity_in_stock']) {
                            $error = 'Cannot add more items than available in stock.';
                        } else {
                            $_SESSION['cart'][$productId]['quantity'] = $newQuantity;
                        }
                    } else {
                        $_SESSION['cart'][$productId] = [
                            'id' => $product['id'],
                            'name' => $product['name'],
                            'barcode' => $product['barcode'],
                            'selling_price' => $product['selling_price'],
                            'cost_price' => $product['cost_price'],
                            'quantity' => $quantity,
                            'stock_available' => $product['quantity_in_stock']
                        ];
                    }
                }
            } catch (PDOException $e) {
                $error = 'Error adding product to cart: ' . $e->getMessage();
            }
        }
        break;
        
    case 'update_cart':
        $productId = (int)($_POST['product_id'] ?? 0);
        $quantity = (int)($_POST['quantity'] ?? 0);
        
        if ($productId > 0 && isset($_SESSION['cart'][$productId])) {
            if ($quantity <= 0) {
                unset($_SESSION['cart'][$productId]);
            } else {
                try {
                    $stmt = $pdo->prepare("SELECT quantity_in_stock FROM products WHERE id = ?");
                    $stmt->execute([$productId]);
                    $stock = $stmt->fetch()['quantity_in_stock'];
                    
                    if ($quantity > $stock) {
                        $error = 'Cannot update quantity. Only ' . $stock . ' available in stock.';
                    } else {
                        $_SESSION['cart'][$productId]['quantity'] = $quantity;
                    }
                } catch (PDOException $e) {
                    $error = 'Error updating cart: ' . $e->getMessage();
                }
            }
        }
        break;
        
    case 'remove_from_cart':
        $productId = (int)($_GET['product_id'] ?? 0);
        if ($productId > 0 && isset($_SESSION['cart'][$productId])) {
            unset($_SESSION['cart'][$productId]);
        }
        break;
        
    case 'clear_cart':
        $_SESSION['cart'] = [];
        $message = 'Cart cleared.';
        break;
        
    case 'checkout':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (empty($_SESSION['cart'])) {
                $error = 'Cart is empty. Please add items before checkout.';
            } else {
                $paymentMethod = $_POST['payment_method'] ?? 'cash';
                $discountAmount = (float)($_POST['discount_amount'] ?? 0);
                $cashReceived = (float)($_POST['cash_received'] ?? 0);
                $quickcashAmount = (float)($_POST['quickcash_amount'] ?? 0);
                $notes = sanitize($_POST['notes'] ?? '');
                
                // Calculate totals
                $subtotal = 0;
                foreach ($_SESSION['cart'] as $item) {
                    $subtotal += $item['selling_price'] * $item['quantity'];
                }
                
                $taxAmount = $subtotal * getSetting('tax_rate', 0.10);
                $totalAmount = $subtotal + $taxAmount - $discountAmount;
                
                // Validate payment amount based on method
                $actualCashReceived = 0;
                $changeAmount = 0;
                
                if ($paymentMethod === 'cash') {
                    if ($cashReceived < $totalAmount) {
                        $error = 'Cash received (₱' . number_format($cashReceived, 2) . ') is insufficient for total amount (₱' . number_format($totalAmount, 2) . ').';
                    } else {
                        $actualCashReceived = $cashReceived;
                        $changeAmount = $cashReceived - $totalAmount;
                    }
                } else {
                    // For quick_cash - no change needed
                    $actualCashReceived = $totalAmount;
                    $changeAmount = 0;
                }
                
                if ($totalAmount <= 0) {
                    $error = 'Invalid total amount.';
                } elseif (empty($error)) {
                    try {
                        $pdo->beginTransaction();
                        
                        // Create sale record
                        $receiptNumber = generateReceiptNumber();
                        $stmt = $pdo->prepare("
                            INSERT INTO sales (receipt_number, customer_name, customer_email, customer_phone, 
                                             subtotal, tax_amount, discount_amount, total_amount, payment_method, 
                                             payment_status, sale_date, cashier_id, notes, cash_received, change_amount)
                            VALUES (?, NULL, NULL, NULL, ?, ?, ?, ?, ?, 'paid', NOW(), ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $receiptNumber, $subtotal, $taxAmount, $discountAmount, $totalAmount, $paymentMethod,
                            $_SESSION['user_id'], $notes, $actualCashReceived, $changeAmount
                        ]);
                        
                        $saleId = $pdo->lastInsertId();
                        
                        // Add sale items and update stock
                        foreach ($_SESSION['cart'] as $item) {
                            $stmt = $pdo->prepare("
                                INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, total_price, cost_price)
                                VALUES (?, ?, ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $saleId, $item['id'], $item['quantity'], $item['selling_price'],
                                $item['selling_price'] * $item['quantity'], $item['cost_price']
                            ]);
                            
                            // Update product stock
                            $stmt = $pdo->prepare("
                                UPDATE products SET quantity_in_stock = quantity_in_stock - ? WHERE id = ?
                            ");
                            $stmt->execute([$item['quantity'], $item['id']]);
                            
                            // Update batches (FIFO - sell from oldest batches first)
                            $stmt = $pdo->prepare("
                                SELECT id, remaining_quantity 
                                FROM product_batches 
                                WHERE product_id = ? AND remaining_quantity > 0 
                                ORDER BY expiry_date ASC
                            ");
                            $stmt->execute([$item['id']]);
                            $batches = $stmt->fetchAll(PDO::FETCH_ASSOC);
                            
                            $remainingQuantity = $item['quantity'];
                            foreach ($batches as $batch) {
                                if ($remainingQuantity <= 0) break;
                                
                                $deductFromBatch = min($remainingQuantity, $batch['remaining_quantity']);
                                
                                // Update batch quantity
                                $stmt = $pdo->prepare("
                                    UPDATE product_batches 
                                    SET remaining_quantity = remaining_quantity - ? 
                                    WHERE id = ?
                                ");
                                $stmt->execute([$deductFromBatch, $batch['id']]);
                                
                                // Record batch stock movement
                                $batchNotes = 'Batch sale: ' . $batch['id'];
                                $stmt = $pdo->prepare("
                                    INSERT INTO stock_movements (product_id, movement_type, quantity, reference_type, reference_id, user_id, notes)
                                    VALUES (?, 'sale', ?, 'sale', ?, ?, ?)
                                ");
                                $stmt->execute([$item['id'], -$deductFromBatch, $saleId, $_SESSION['user_id'], $batchNotes]);
                                
                                $remainingQuantity -= $deductFromBatch;
                            }
                            
                            // Record product stock movement
                            $stmt = $pdo->prepare("
                                INSERT INTO stock_movements (product_id, movement_type, quantity, reference_type, reference_id, user_id)
                                VALUES (?, 'sale', ?, 'sale', ?, ?)
                            ");
                            $stmt->execute([$item['id'], -$item['quantity'], $saleId, $_SESSION['user_id']]);
                        }
                        
                        // Log activity
                        logActivity($_SESSION['user_id'], 'sale_completed', [
                            'table' => 'sales',
                            'record_id' => $saleId,
                            'new_values' => [
                                'receipt_number' => $receiptNumber,
                                'total_amount' => $totalAmount,
                                'payment_method' => $paymentMethod,
                                'cash_received' => $actualCashReceived,
                                'change_amount' => $changeAmount,
                                'items_count' => count($_SESSION['cart'])
                            ]
                        ]);
                        
                        $pdo->commit();
                        
                        // Clear cart
                        $_SESSION['cart'] = [];
                        
                        // Set success message and redirect to receipt
                        $_SESSION['success_message'] = 'Transaction completed successfully!';
                        header('Location: pos.php?action=receipt&id=' . $saleId);
                        exit();
                        
                    } catch (PDOException $e) {
                        $pdo->rollBack();
                        $error = 'Error processing sale: ' . $e->getMessage();
                    }
                }
            }
        }
        break;
        
    case 'receipt':
        $saleId = (int)($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("
            SELECT s.*, u.full_name as cashier_name
            FROM sales s
            LEFT JOIN users u ON s.cashier_id = u.id
            WHERE s.id = ?
        ");
        $stmt->execute([$saleId]);
        $sale = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$sale) {
            $error = 'Sale not found.';
            $action = 'view';
        } else {
            // Get sale items
            $stmt = $pdo->prepare("
                SELECT si.*, p.name, p.barcode
                FROM sale_items si
                LEFT JOIN products p ON si.product_id = p.id
                WHERE si.sale_id = ?
            ");
            $stmt->execute([$saleId]);
            $saleItems = $stmt->fetchAll();
        }
        break;
        
    case 'search_product':
        $query = sanitize($_GET['q'] ?? '');
        $products = [];
        
        if (!empty($query)) {
            try {
                $stmt = $pdo->prepare("
                    SELECT p.*, 
                           p.expiry_date as nearest_expiry_date
                    FROM products p 
                    WHERE (p.name LIKE ? OR p.barcode = ?) 
                    AND p.is_active = TRUE AND p.quantity_in_stock > 0
                    AND (p.expiry_date IS NULL OR p.expiry_date >= CURDATE())
                    ORDER BY p.name
                    LIMIT 10
                ");
                $searchParam = "%$query%";
                $stmt->execute([$searchParam, $query]);
                $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                error_log("Product search error: " . $e->getMessage());
            }
        }
        
        // Return JSON response
        header('Content-Type: application/json');
        echo json_encode($products);
        exit();
        
    case 'view':
    default:
        // Display POS interface
        break;
}

// Calculate cart totals
$cartSubtotal = 0;
$cartItems = [];
foreach ($_SESSION['cart'] as $productId => $item) {
    $cartSubtotal += $item['selling_price'] * $item['quantity'];
    $cartItems[] = $item;
}
$cartTax = $cartSubtotal * getSetting('tax_rate', 0.10);
$cartTotal = $cartSubtotal + $cartTax;
$cartItemCount = array_sum(array_column($cartItems, 'quantity'));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Point of Sale - <?php echo APP_NAME; ?></title>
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
        .pos-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            overflow: hidden;
        }
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 15px;
            max-height: 400px;
            overflow-y: auto;
            padding: 15px;
        }
        .product-card {
            background: #f8f9fa;
            border: 2px solid transparent;
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        .product-card:hover {
            border-color: #667eea;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.2);
        }
        .product-card.out-of-stock {
            opacity: 0.5;
            cursor: not-allowed;
        }
        .product-icon {
            font-size: 2rem;
            color: #667eea;
            margin-bottom: 10px;
        }
        .product-name {
            font-weight: 600;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        .product-price {
            color: #28a745;
            font-weight: bold;
        }
        .product-stock {
            font-size: 0.8rem;
            color: #6c757d;
        }
        .cart-section {
            background: #f8f9fa;
            border-left: 1px solid #dee2e6;
            height: 100vh;
        }
        .cart-item {
            background: white;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 10px;
            border: 1px solid #dee2e6;
        }
        .quantity-controls {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .quantity-btn {
            width: 25px;
            height: 25px;
            border: none;
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .quantity-btn.plus {
            background: #28a745;
            color: white;
        }
        .quantity-btn.minus {
            background: #dc3545;
            color: white;
        }
        .search-box {
            position: relative;
        }
        .search-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 1px solid #dee2e6;
            border-top: none;
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            display: none;
        }
        .search-result-item {
            padding: 10px;
            border-bottom: 1px solid #f8f9fa;
            cursor: pointer;
        }
        .search-result-item:hover {
            background: #f8f9fa;
        }
        .receipt-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 9999;
            align-items: center;
            justify-content: center;
        }
        .receipt-content {
            background: white;
            border-radius: 10px;
            padding: 20px;
            max-width: 400px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
        }
        .barcode-input {
            font-family: 'Courier New', monospace;
            font-size: 1.2rem;
            letter-spacing: 2px;
        }
        @media print {
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <?php if (!hasRole('cashier')): ?>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include 'includes/sidebar.php'; ?>

            <!-- Main Content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
    <?php else: ?>
    <!-- Fullscreen for Cashier -->
    <div class="container-fluid p-0">
        <main class="w-100">
    <?php endif; ?>
                <!-- Header -->
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 <?php echo hasRole('cashier') ? 'px-4' : ''; ?>">
                    <h1 class="h2">Point of Sale</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="btn-group me-2">
                            <?php if (hasRole('cashier')): ?>
                            <button type="button" class="btn btn-outline-danger" onclick="window.location.href='logout.php'">
                                <i class="fas fa-sign-out-alt me-1"></i> Logout
                            </button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-outline-secondary" onclick="endShift()">
                                <i class="fas fa-sign-out-alt me-1"></i> End Shift
                            </button>
                        </div>
                        <button type="button" class="btn btn-danger" onclick="clearCart()">
                            <i class="fas fa-trash me-2"></i>Clear Cart
                        </button>
                    </div>
                </div>

                <?php displayFlashMessage(); ?>

                <?php if ($action === 'receipt'): ?>
                    <!-- Receipt Modal Overlay -->
                    <?php if (isset($_SESSION['success_message'])): ?>
                        <div class="alert alert-success alert-dismissible fade show position-fixed" style="top: 20px; right: 20px; z-index: 9999;" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Compact Receipt Modal -->
                    <div class="modal fade show d-block" id="receiptModal" tabindex="-1" style="background-color: rgba(0,0,0,0.5); z-index: 1050;">
                        <div class="modal-dialog modal-sm">
                            <div class="modal-content">
                                <div class="modal-header bg-primary text-white py-2">
                                    <h6 class="modal-title mb-0">
                                        <i class="fas fa-receipt me-2"></i>Transaction Complete
                                    </h6>
                                    <button type="button" class="btn-close btn-close-white" onclick="closeReceipt()"></button>
                                </div>
                                <div class="modal-body p-3">
                                    <div class="receipt-content" id="receiptContent">
                                        <!-- Header -->
                                        <div class="text-center mb-3">
                                            <h5 class="mb-1"><?php echo getSetting('company_name', 'Stork POS'); ?></h5>
                                            <small class="text-muted d-block"><?php echo getSetting('company_address', '123 Business St'); ?></small>
                                            <small class="text-muted d-block"><?php echo getSetting('company_phone', '+1234567890'); ?></small>
                                            <hr class="my-2">
                                            <h6 class="mb-1">SALE RECEIPT</h6>
                                            <strong class="text-primary"><?php echo htmlspecialchars($sale['receipt_number']); ?></strong>
                                        </div>
                                        
                                        <!-- Transaction Info -->
                                        <div class="row mb-2 text-muted small">
                                            <div class="col-6">
                                                <i class="fas fa-calendar me-1"></i>
                                                <?php echo date('M j, Y H:i', strtotime($sale['sale_date'])); ?>
                                            </div>
                                            <div class="col-6 text-end">
                                                <i class="fas fa-user me-1"></i>
                                                <?php echo htmlspecialchars($sale['cashier_name']); ?>
                                            </div>
                                        </div>
                                        
                                        <?php if ($sale['cash_received'] > 0): ?>
                                        <div class="row mb-2 text-muted small">
                                            <div class="col-6">
                                                <i class="fas fa-money-bill-wave me-1"></i>
                                                Cash: <?php echo formatCurrency($sale['cash_received']); ?>
                                            </div>
                                            <div class="col-6 text-end">
                                                <i class="fas fa-exchange-alt me-1"></i>
                                                Change: <?php echo formatCurrency($sale['change_amount']); ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <hr class="my-2">
                                        
                                        <!-- Items -->
                                        <div class="mb-2">
                                            <?php foreach ($saleItems as $item): ?>
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <div class="small">
                                                    <strong><?php echo htmlspecialchars($item['name']); ?></strong>
                                                    <div class="text-muted">x<?php echo $item['quantity']; ?> @ <?php echo formatCurrency($item['unit_price']); ?></div>
                                                </div>
                                                <div class="text-end">
                                                    <strong><?php echo formatCurrency($item['total_price']); ?></strong>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        
                                        <hr class="my-2">
                                        
                                        <!-- Totals -->
                                        <div class="text-end">
                                            <div class="d-flex justify-content-between mb-1">
                                                <span>Subtotal:</span>
                                                <span><?php echo formatCurrency($sale['subtotal']); ?></span>
                                            </div>
                                            <div class="d-flex justify-content-between mb-1">
                                                <span>Tax:</span>
                                                <span><?php echo formatCurrency($sale['tax_amount']); ?></span>
                                            </div>
                                            <?php if ($sale['discount_amount'] > 0): ?>
                                            <div class="d-flex justify-content-between mb-1 text-danger">
                                                <span>Discount:</span>
                                                <span>-<?php echo formatCurrency($sale['discount_amount']); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <div class="d-flex justify-content-between fw-bold">
                                                <span>Total:</span>
                                                <span class="text-primary"><?php echo formatCurrency($sale['total_amount']); ?></span>
                                            </div>
                                        </div>
                                        
                                        <hr class="my-2">
                                        
                                        <!-- Footer -->
                                        <div class="text-center">
                                            <small class="text-muted"><?php echo getSetting('receipt_footer', 'Thank you!'); ?></small>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer py-2">
                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="printReceipt()" title="Print Receipt">
                                        <i class="fas fa-print"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-success" onclick="printAndNewSale()" title="Print & New Sale">
                                        <i class="fas fa-print"></i>
                                        <i class="fas fa-plus"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="closeReceipt()" title="Close">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <script>
                        // Auto-print receipt when modal loads
                        window.addEventListener('load', function() {
                            setTimeout(function() {
                                printReceipt();
                            }, 500);
                        });
                        
                        function printReceipt() {
                            const receiptContent = document.getElementById('receiptContent').innerHTML;
                            const printWindow = window.open('', '_blank');
                            
                            printWindow.document.write(`
                                <html>
                                <head>
                                    <title>Receipt</title>
                                    <style>
                                        body { font-family: monospace; padding: 15px; width: 280px; margin: 0 auto; font-size: 12px; }
                                        .text-center { text-align: center; }
                                        .text-end { text-align: right; }
                                        .text-muted { color: #666; }
                                        .text-primary { color: #007bff; }
                                        .fw-bold { font-weight: bold; }
                                        hr { border: 1px dashed #000; margin: 8px 0; }
                                        .d-flex { display: flex; }
                                        .justify-content-between { justify-content: space-between; }
                                        .mb-1 { margin-bottom: 4px; }
                                        .mb-2 { margin-bottom: 8px; }
                                        .small { font-size: 11px; }
                                    </style>
                                </head>
                                <body>
                                    ${receiptContent}
                                </body>
                                </html>
                            `);
                            
                            printWindow.document.close();
                            printWindow.print();
                        }
                        
                        function printAndNewSale() {
                            printReceipt();
                            setTimeout(function() {
                                window.location.href = 'pos.php';
                            }, 1000);
                        }
                        
                        function closeReceipt() {
                            window.location.href = 'pos.php';
                        }
                    </script>

                <?php else: ?>
                    <!-- POS Interface -->
                    <div class="pos-container">
                        <div class="row g-0">
                            <!-- Product Selection Area -->
                            <div class="col-lg-8">
                                <!-- Search Bar -->
                                <div class="p-3 border-bottom">
                                    <div class="search-box">
                                        <input type="text" class="form-control barcode-input" id="productSearch" 
                                               placeholder="Search products or scan barcode..." autocomplete="off">
                                        <div class="search-results" id="searchResults"></div>
                                    </div>
                                </div>
                                
                                <!-- Product Grid -->
                                <div class="product-grid" id="productGrid">
                                    <?php
                                    // Load recent/popular products
                                    try {
                                        $stmt = $pdo->query("
                                            SELECT p.*, 
                                                   p.expiry_date as nearest_expiry_date
                                            FROM products p 
                                            WHERE p.is_active = TRUE AND p.quantity_in_stock > 0 
                                            AND (p.expiry_date IS NULL OR p.expiry_date >= CURDATE())
                                            ORDER BY p.name 
                                            LIMIT 20
                                        ");
                                        $products = $stmt->fetchAll();
                                        
                                        foreach ($products as $product):
                                    ?>
                                    <div class="product-card" onclick="addToCart(<?php echo $product['id']; ?>)">
                                        <div class="product-icon">
                                            <?php if ($product['image_url']): ?>
                                                <img src="uploads/<?php echo htmlspecialchars($product['image_url']); ?>" 
                                                     alt="<?php echo htmlspecialchars($product['name']); ?>"
                                                     style="width: 50px; height: 50px; object-fit: cover; border-radius: 8px;">
                                            <?php else: ?>
                                                <i class="fas fa-box"></i>
                                            <?php endif; ?>
                                        </div>
                                        <div class="product-name"><?php echo htmlspecialchars($product['name']); ?></div>
                                        <div class="product-price"><?php echo formatCurrency($product['selling_price']); ?></div>
                                        <div class="product-stock">Stock: <?php echo $product['quantity_in_stock']; ?></div>
                                        <?php if ($product['expiry_date']): ?>
                                            <div class="product-expiry <?php echo (strtotime($product['expiry_date']) - strtotime(date('Y-m-d'))) <= 7 ? 'text-danger' : 'text-muted'; ?>">
                                                <small><i class="fas fa-clock"></i> <?php echo date('M j', strtotime($product['expiry_date'])); ?></small>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php
                                        endforeach;
                                    } catch (PDOException $e) {
                                        echo '<div class="col-12 text-center text-muted">Error loading products</div>';
                                    }
                                    ?>
                                </div>
                                
                                <!-- Category Tabs -->
                                <div class="p-3 border-top">
                                    <div class="btn-group" role="group">
                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="loadCategory('all')">All</button>
                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="loadCategory(1)">Electronics</button>
                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="loadCategory(2)">Clothing</button>
                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="loadCategory(3)">Food</button>
                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="loadCategory(4)">Home</button>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Cart Section -->
                            <div class="col-lg-4 cart-section">
                                <div class="p-3">
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <h5 class="mb-0">Shopping Cart</h5>
                                        <span class="badge bg-primary"><?php echo $cartItemCount; ?> items</span>
                                    </div>
                                    
                                    <!-- Cart Items -->
                                    <div id="cartItems" style="max-height: 300px; overflow-y: auto;">
                                        <?php if (empty($cartItems)): ?>
                                            <div class="text-center text-muted py-5">
                                                <i class="fas fa-shopping-cart fa-3x mb-3"></i>
                                                <p>Cart is empty</p>
                                                <p>Add products to get started</p>
                                            </div>
                                        <?php else: ?>
                                            <?php foreach ($cartItems as $item): ?>
                                                <div class="cart-item">
                                                    <div class="d-flex justify-content-between align-items-start">
                                                        <div>
                                                            <div class="fw-bold"><?php echo htmlspecialchars($item['name']); ?></div>
                                                            <small class="text-muted"><?php echo htmlspecialchars($item['barcode']); ?></small>
                                                            <div class="text-primary"><?php echo formatCurrency($item['selling_price']); ?></div>
                                                        </div>
                                                        <button type="button" class="btn btn-sm btn-outline-danger" 
                                                                onclick="removeFromCart(<?php echo $item['id']; ?>)">
                                                            <i class="fas fa-times"></i>
                                                        </button>
                                                    </div>
                                                    <div class="quantity-controls mt-2">
                                                        <button type="button" class="quantity-btn minus" 
                                                                onclick="updateCart(<?php echo $item['id']; ?>, <?php echo $item['quantity'] - 1; ?>)">-</button>
                                                        <span class="mx-2"><?php echo $item['quantity']; ?></span>
                                                        <button type="button" class="quantity-btn plus" 
                                                                onclick="updateCart(<?php echo $item['id']; ?>, <?php echo $item['quantity'] + 1; ?>)">+</button>
                                                        <span class="ms-auto fw-bold"><?php echo formatCurrency($item['selling_price'] * $item['quantity']); ?></span>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Cart Summary -->
                                    <div class="border-top pt-3 mt-3">
                                        <div class="d-flex justify-content-between mb-2">
                                            <span>Subtotal:</span>
                                            <span><?php echo formatCurrency($cartSubtotal); ?></span>
                                        </div>
                                        <div class="d-flex justify-content-between mb-2">
                                            <span>Tax (10%):</span>
                                            <span><?php echo formatCurrency($cartTax); ?></span>
                                        </div>
                                        <div class="d-flex justify-content-between mb-3">
                                            <h5 class="mb-0">Total:</h5>
                                            <h5 class="mb-0 text-primary"><?php echo formatCurrency($cartTotal); ?></h5>
                                        </div>
                                        
                                        <?php if (!empty($cartItems)): ?>
                                            <button type="button" class="btn btn-primary w-100" data-bs-toggle="modal" data-bs-target="#checkoutModal">
                                                <i class="fas fa-credit-card me-2"></i>Proceed to Checkout
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-primary w-100" disabled>
                                                <i class="fas fa-credit-card me-2"></i>Proceed to Checkout
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </main>
            <?php if (!hasRole('cashier')): ?>
        </div>
    </div>
            <?php else: ?>
    </div>
            <?php endif; ?>

    <!-- Checkout Modal -->
    <div class="modal fade" id="checkoutModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Checkout</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="pos.php?action=checkout">
                    <div class="modal-body">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Payment Method</label>
                                <select class="form-select" name="payment_method" id="paymentMethod" onchange="togglePaymentFields()">
                                    <option value="cash">Cash</option>
                                    <option value="quick_cash">Quick Cash</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Discount Amount</label>
                                <input type="number" class="form-control" name="discount_amount" 
                                       step="0.01" min="0" value="0" onchange="updateTotal()">
                            </div>
                        </div>
                        
                        <div id="cashPaymentFields" class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Cash Received</label>
                                <input type="number" class="form-control" name="cash_received" 
                                       step="0.01" min="0" id="cashReceived" onchange="calculateChange()">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Change</label>
                                <input type="text" class="form-control" id="changeAmount" 
                                       value="0.00" readonly>
                            </div>
                        </div>
                        
                        <div id="quickCashFields" class="row mb-3" style="display: none;">
                            <div class="col-md-12">
                                <label class="form-label">Quick Cash Amount</label>
                                <div class="btn-group w-100 mb-2" role="group">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="clearQuickCash()">Clear</button>
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="setQuickCash(1)">₱1</button>
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="setQuickCash(5)">₱5</button>
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="setQuickCash(10)">₱10</button>
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="setQuickCash(20)">₱20</button>
                                </div>
                                <div class="btn-group w-100 mb-2" role="group">
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="setQuickCash(50)">₱50</button>
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="setQuickCash(100)">₱100</button>
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="setQuickCash(200)">₱200</button>
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="setQuickCash(500)">₱500</button>
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="setQuickCash(1000)">₱1000</button>
                                </div>
                                <input type="number" class="form-control" name="quickcash_amount" 
                                       step="0.01" min="0" id="quickcashAmount" placeholder="Enter custom amount" onchange="updateTotal()">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Change</label>
                                <input type="text" class="form-control" id="quickChangeAmount" value="0.00" readonly>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-12">
                                <label class="form-label">Final Total</label>
                                <input type="text" class="form-control" id="finalTotal" 
                                       value="<?php echo formatCurrency($cartTotal); ?>" readonly>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Notes</label>
                            <textarea class="form-control" name="notes" rows="2"></textarea>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            Subtotal: <?php echo formatCurrency($cartSubtotal); ?> | 
                            Tax: <?php echo formatCurrency($cartTax); ?> | 
                            Total: <?php echo formatCurrency($cartTotal); ?>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-info" onclick="printReceipt()">
                            <i class="fas fa-print me-2"></i>Print Receipt
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-check me-2"></i>Complete Sale
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let cart = <?php echo json_encode($_SESSION['cart']); ?>;
        
        // Product search
        const searchInput = document.getElementById('productSearch');
        const searchResults = document.getElementById('searchResults');
        
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const query = this.value.trim();
                if (query.length > 0) {
                    fetch(`pos.php?action=search_product&q=${encodeURIComponent(query)}`)
                        .then(response => response.json())
                        .then(products => {
                            searchResults.innerHTML = '';
                            if (products.length > 0) {
                                searchResults.style.display = 'block';
                                products.forEach(product => {
                                    const item = document.createElement('div');
                                    item.className = 'search-result-item';
                                    item.innerHTML = `
                                        <div class="d-flex align-items-center">
                                            <div class="me-3">
                                                ${product.image_url ? 
                                                    `<img src="uploads/${product.image_url}" alt="${product.name}" style="width: 40px; height: 40px; object-fit: cover; border-radius: 4px;">` : 
                                                    '<i class="fas fa-box text-muted"></i>'
                                                }
                                            </div>
                                            <div class="flex-grow-1">
                                                <div class="fw-bold">${product.name}</div>
                                                <small class="text-muted">${product.barcode} | Stock: ${product.quantity_in_stock}</small>
                                                ${product.has_expiration && product.nearest_expiry_date ? 
                                                    `<div class="text-warning"><small><i class="fas fa-clock"></i> Exp: ${new Date(product.nearest_expiry_date).toLocaleDateString()}</small></div>` : 
                                                    ''
                                                }
                                                <div class="text-primary">${formatCurrency(product.selling_price)}</div>
                                            </div>
                                        </div>
                                    `;
                                    item.onclick = () => {
                                        addToCart(product.id);
                                        searchResults.style.display = 'none';
                                        searchInput.value = '';
                                    };
                                    searchResults.appendChild(item);
                                });
                            } else {
                                searchResults.style.display = 'none';
                            }
                        });
                } else {
                    searchResults.style.display = 'none';
                }
            });
            
            // Hide search results when clicking outside
            document.addEventListener('click', function(e) {
                if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
                    searchResults.style.display = 'none';
                }
            });
            
            // Handle barcode scanner (Enter key)
            searchInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const query = this.value.trim();
                    if (query) {
                        fetch(`pos.php?action=search_product&q=${encodeURIComponent(query)}`)
                            .then(response => response.json())
                            .then(products => {
                                if (products.length === 1) {
                                    addToCart(products[0].id);
                                    this.value = '';
                                }
                            });
                    }
                }
            });
        }
        
        // Cart functions
        function addToCart(productId, quantity = 1) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'pos.php?action=add_to_cart';
            
            const productIdInput = document.createElement('input');
            productIdInput.type = 'hidden';
            productIdInput.name = 'product_id';
            productIdInput.value = productId;
            
            const quantityInput = document.createElement('input');
            quantityInput.type = 'hidden';
            quantityInput.name = 'quantity';
            quantityInput.value = quantity;
            
            form.appendChild(productIdInput);
            form.appendChild(quantityInput);
            document.body.appendChild(form);
            form.submit();
        }
        
        function updateCart(productId, quantity) {
            if (quantity <= 0) {
                removeFromCart(productId);
                return;
            }
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'pos.php?action=update_cart';
            
            const productIdInput = document.createElement('input');
            productIdInput.type = 'hidden';
            productIdInput.name = 'product_id';
            productIdInput.value = productId;
            
            const quantityInput = document.createElement('input');
            quantityInput.type = 'hidden';
            quantityInput.name = 'quantity';
            quantityInput.value = quantity;
            
            form.appendChild(productIdInput);
            form.appendChild(quantityInput);
            document.body.appendChild(form);
            form.submit();
        }
        
        function removeFromCart(productId) {
            window.location.href = `pos.php?action=remove_from_cart&product_id=${productId}`;
        }
        
        function clearCart() {
            if (confirm('Are you sure you want to clear the cart?')) {
                window.location.href = 'pos.php?action=clear_cart';
            }
        }
        
        function updateTotal() {
            const discount = parseFloat(document.querySelector('input[name="discount_amount"]').value) || 0;
            const subtotal = <?php echo $cartSubtotal; ?>;
            const tax = subtotal * 0.10;
            const total = subtotal + tax - discount;
            document.getElementById('finalTotal').value = formatCurrency(total);
            
            // Recalculate change if cash fields are visible
            const paymentMethod = document.getElementById('paymentMethod').value;
            if (paymentMethod === 'cash') {
                calculateChange();
            } else if (paymentMethod === 'quick_cash') {
                calculateQuickChange();
            }
        }
        
        function togglePaymentFields() {
            const paymentMethod = document.getElementById('paymentMethod').value;
            const cashFields = document.getElementById('cashPaymentFields');
            const quickCashFields = document.getElementById('quickCashFields');
            
            // Hide all payment-specific fields
            cashFields.style.display = 'none';
            quickCashFields.style.display = 'none';
            
            // Show relevant fields based on payment method
            if (paymentMethod === 'cash') {
                cashFields.style.display = 'flex';
            } else if (paymentMethod === 'quick_cash') {
                quickCashFields.style.display = 'flex';
            }
        }
        
        function clearQuickCash() {
            document.getElementById('quickcashAmount').value = 0;
            updateTotal();
            calculateQuickChange();
        }
        
        function setQuickCash(amount) {
            const currentAmount = parseFloat(document.getElementById('quickcashAmount').value) || 0;
            const newAmount = currentAmount + amount;
            document.getElementById('quickcashAmount').value = newAmount;
            updateTotal();
            calculateQuickChange();
        }
        
        function calculateQuickChange() {
            const quickcashAmount = parseFloat(document.getElementById('quickcashAmount').value) || 0;
            const totalText = document.getElementById('finalTotal').value;
            const total = parseFloat(totalText.replace(/[^0-9.]/g, '')) || 0;
            
            // Simple calculation: Quick Cash - Total = Change
            const change = quickcashAmount - total;
            
            console.log('Quick Cash:', quickcashAmount);
            console.log('Total:', total);
            console.log('Change:', change);
            
            document.getElementById('quickChangeAmount').value = formatCurrency(change);
        }
        
        function calculateChange() {
            const cashReceived = parseFloat(document.getElementById('cashReceived').value) || 0;
            const totalText = document.getElementById('finalTotal').value;
            
            // Debug: Show the values being calculated
            console.log('Cash Received:', cashReceived);
            console.log('Total Text:', totalText);
            
            // Remove all non-numeric characters except decimal point
            const total = parseFloat(totalText.replace(/[^0-9.]/g, '')) || 0;
            
            console.log('Parsed Total:', total);
            
            // Simple calculation: Cash Received - Total = Change
            const change = cashReceived - total;
            
            console.log('Change:', change);
            
            if (change >= 0) {
                if (change === 0) {
                    document.getElementById('changeAmount').value = '₱0.00';
                } else {
                    document.getElementById('changeAmount').value = '₱' + change.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
                }
            } else {
                document.getElementById('changeAmount').value = '₱0.00';
                // Show warning for insufficient cash
                const needed = Math.abs(change);
                alert('Insufficient cash! Need ₱' + needed.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,') + ' more.');
            }
        }
        
        function printReceipt() {
            // Create a new window for printing
            const printWindow = window.open('', '_blank');
            
            // Get the current cart data
            const cartItems = <?php echo json_encode(array_values($_SESSION['cart'])); ?>;
            const subtotal = <?php echo $cartSubtotal; ?>;
            const tax = subtotal * 0.10;
            const discount = parseFloat(document.querySelector('input[name="discount_amount"]').value) || 0;
            const total = subtotal + tax - discount;
            
            // Generate receipt HTML
            let receiptHTML = `
                <html>
                <head>
                    <title>Receipt</title>
                    <style>
                        body { font-family: monospace; padding: 20px; width: 300px; margin: 0 auto; }
                        .header { text-align: center; border-bottom: 2px dashed #000; padding-bottom: 10px; margin-bottom: 10px; }
                        .item { display: flex; justify-content: space-between; margin: 5px 0; }
                        .total { border-top: 2px dashed #000; padding-top: 10px; margin-top: 10px; }
                        .footer { text-align: center; margin-top: 20px; font-size: 12px; }
                    </style>
                </head>
                <body>
                    <div class="header">
                        <h2>STORK POS</h2>
                        <p>Receipt #${Date.now()}</p>
                        <p>${new Date().toLocaleString()}</p>
                    </div>
            `;
            
            // Add items
            cartItems.forEach(item => {
                receiptHTML += `
                    <div class="item">
                        <span>${item.name} x${item.quantity}</span>
                        <span>₱${(item.selling_price * item.quantity).toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,')}</span>
                    </div>
                `;
            });
            
            // Add totals
            receiptHTML += `
                <div class="total">
                    <div class="item"><span>Subtotal:</span><span>₱${subtotal.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,')}</span></div>
                    <div class="item"><span>Tax:</span><span>₱${tax.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,')}</span></div>
                    <div class="item"><span>Discount:</span><span>-₱${discount.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,')}</span></div>
                    <div class="item"><strong>Total:</strong><strong>₱${total.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,')}</strong></div>
                </div>
                <div class="footer">
                    <p>Thank you for your purchase!</p>
                    <p>Please come again</p>
                </div>
                </body>
                </html>
            `;
            
            printWindow.document.write(receiptHTML);
            printWindow.document.close();
            printWindow.print();
        }
        
        function closeReceipt() {
            window.location.href = 'pos.php';
        }
        
        function formatCurrency(amount) {
            return '₱' + amount.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
        }
        
        function loadCategory(categoryId) {
            // This would load products by category
            console.log('Loading category:', categoryId);
        }
        
        function endShift() {
            if (confirm('Are you sure you want to end your shift? This will clear your current cart.')) {
                window.location.href = 'logout.php';
            }
        }
        
        function printReport() {
            window.open('reports.php?type=daily_sales', '_blank');
        }
        
        // Focus on search input for barcode scanning
        searchInput?.focus();
    </script>
</body>
</html>
