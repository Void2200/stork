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
                            'quantity' => $quantity
                        ];
                    }
                    $message = 'Product added to cart successfully!';
                }
            } catch (PDOException $e) {
                error_log("Add to cart error: " . $e->getMessage());
                $error = 'Failed to add product to cart.';
            }
        }
        break;
        
    case 'update_cart':
        $productId = (int)($_POST['product_id'] ?? 0);
        $quantity = (int)($_POST['quantity'] ?? 0);
        
        if ($productId > 0 && isset($_SESSION['cart'][$productId])) {
            if ($quantity <= 0) {
                unset($_SESSION['cart'][$productId]);
                $message = 'Item removed from cart.';
            } else {
                try {
                    $stmt = $pdo->prepare("SELECT quantity_in_stock FROM products WHERE id = ?");
                    $stmt->execute([$productId]);
                    $product = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($product && $quantity <= $product['quantity_in_stock']) {
                        $_SESSION['cart'][$productId]['quantity'] = $quantity;
                        $message = 'Cart updated successfully!';
                    } else {
                        $error = 'Insufficient stock.';
                    }
                } catch (PDOException $e) {
                    error_log("Update cart error: " . $e->getMessage());
                    $error = 'Failed to update cart.';
                }
            }
        }
        break;
        
    case 'remove_from_cart':
        $productId = (int)($_POST['product_id'] ?? 0);
        if ($productId > 0 && isset($_SESSION['cart'][$productId])) {
            unset($_SESSION['cart'][$productId]);
            $message = 'Item removed from cart.';
        }
        break;
        
    case 'clear_cart':
        $_SESSION['cart'] = [];
        $message = 'Cart cleared successfully!';
        break;
        
    case 'barcode_scan':
        $barcode = sanitize($_POST['barcode'] ?? '');
        
        if (!empty($barcode)) {
            try {
                // Search by barcode (exact match first)
                $stmt = $pdo->prepare("
                    SELECT * FROM products 
                    WHERE barcode = ? AND is_active = TRUE 
                    AND quantity_in_stock > 0
                    AND (expiry_date IS NULL OR expiry_date >= CURDATE())
                    LIMIT 1
                ");
                $stmt->execute([$barcode]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($product) {
                    // Auto-add to cart
                    if (isset($_SESSION['cart'][$product['id']])) {
                        $newQuantity = $_SESSION['cart'][$product['id']]['quantity'] + 1;
                        if ($newQuantity <= $product['quantity_in_stock']) {
                            $_SESSION['cart'][$product['id']]['quantity'] = $newQuantity;
                            $response = ['success' => true, 'message' => 'Product added to cart!', 'product' => $product];
                        } else {
                            $response = ['success' => false, 'message' => 'Insufficient stock!'];
                        }
                    } else {
                        $_SESSION['cart'][$product['id']] = [
                            'id' => $product['id'],
                            'name' => $product['name'],
                            'barcode' => $product['barcode'],
                            'selling_price' => $product['selling_price'],
                            'quantity' => 1
                        ];
                        $response = ['success' => true, 'message' => 'Product added to cart!', 'product' => $product];
                    }
                } else {
                    $response = ['success' => false, 'message' => 'Product not found or out of stock!'];
                }
                
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            } catch (PDOException $e) {
                error_log("Barcode scan error: " . $e->getMessage());
                $response = ['success' => false, 'message' => 'Scan failed!'];
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            }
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
        
        header('Content-Type: application/json');
        echo json_encode($products);
        exit();
        
    case 'view':
    default:
        // Display POS interface
        break;
}

// Calculate cart totals
$subtotal = 0;
$totalItems = 0;
foreach ($_SESSION['cart'] as $item) {
    $subtotal += $item['selling_price'] * $item['quantity'];
    $totalItems += $item['quantity'];
}
$tax = $subtotal * 0.12; // 12% tax
$total = $subtotal + $tax;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Point of Sale - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    
    <style>
        :root {
            --primary-color: #4e73df;
            --success-color: #1cc88a;
            --warning-color: #f6c23e;
            --danger-color: #e74a3b;
            --info-color: #36b9cc;
        }
        
        body {
            background: #f8f9fc;
            font-family: 'Nunito', sans-serif;
        }
        
        .scanner-input {
            font-size: 1.2rem;
            font-weight: bold;
            border: 3px solid var(--primary-color);
            border-radius: 0.5rem;
            padding: 1rem;
            text-align: center;
            text-transform: uppercase;
        }
        
        .scanner-input:focus {
            border-color: var(--success-color);
            box-shadow: 0 0 0 0.2rem rgba(28, 200, 138, 0.25);
        }
        
        .product-card {
            cursor: pointer;
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }
        
        .product-card:hover {
            border-color: var(--primary-color);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        
        .cart-item {
            border-left: 4px solid var(--primary-color);
        }
        
        .scan-animation {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(78, 115, 223, 0.7); }
            70% { box-shadow: 0 0 0 10px rgba(78, 115, 223, 0); }
            100% { box-shadow: 0 0 0 0 rgba(78, 115, 223, 0); }
        }
        
        .scanner-active {
            background: linear-gradient(45deg, #1cc88a, #36b9cc);
            color: white;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Scanner Section -->
            <div class="col-lg-8">
                <div class="card mb-3">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0">
                            <i class="fas fa-barcode me-2"></i>
                            Barcode Scanner
                        </h4>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-8">
                                <input type="text" 
                                       id="scannerInput" 
                                       class="form-control scanner-input" 
                                       placeholder="Scan barcode or type product name..."
                                       autocomplete="off">
                                <small class="text-muted">
                                    <i class="fas fa-info-circle"></i>
                                    Scan with barcode scanner or type to search products
                                </small>
                            </div>
                            <div class="col-md-4">
                                <button id="manualAddBtn" class="btn btn-success w-100 h-100">
                                    <i class="fas fa-plus-circle me-2"></i>
                                    Manual Add
                                </button>
                            </div>
                        </div>
                        
                        <div id="searchResults" class="mt-3"></div>
                    </div>
                </div>
                
                <!-- Products Grid -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-box me-2"></i>
                            Quick Products
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row" id="productsGrid">
                            <!-- Products will be loaded here -->
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Cart Section -->
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h4 class="mb-0">
                            <i class="fas fa-shopping-cart me-2"></i>
                            Shopping Cart
                            <span class="badge bg-light text-dark ms-2" id="cartCount"><?php echo $totalItems; ?></span>
                        </h4>
                    </div>
                    <div class="card-body">
                        <div id="cartItems" style="max-height: 400px; overflow-y: auto;">
                            <?php if (empty($_SESSION['cart'])): ?>
                                <div class="text-center text-muted py-4">
                                    <i class="fas fa-shopping-cart fa-3x mb-3"></i>
                                    <p>Cart is empty</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($_SESSION['cart'] as $item): ?>
                                    <div class="cart-item mb-2 p-2 bg-light rounded">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <strong><?php echo htmlspecialchars($item['name']); ?></strong>
                                                <br>
                                                <small class="text-muted">
                                                    Barcode: <?php echo htmlspecialchars($item['barcode']); ?>
                                                </small>
                                            </div>
                                            <div class="text-end">
                                                <div class="input-group input-group-sm" style="width: 120px;">
                                                    <input type="number" 
                                                           class="form-control" 
                                                           value="<?php echo $item['quantity']; ?>" 
                                                           min="1"
                                                           onchange="updateCart(<?php echo $item['id']; ?>, this.value)">
                                                    <button class="btn btn-danger btn-sm" onclick="removeFromCart(<?php echo $item['id']; ?>)">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                                <div class="text-primary fw-bold">
                                                    ₱<?php echo number_format($item['selling_price'] * $item['quantity'], 2); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        
                        <hr>
                        
                        <!-- Cart Summary -->
                        <div class="row">
                            <div class="col-6">
                                <small class="text-muted">Subtotal:</small>
                                <div>₱<?php echo number_format($subtotal, 2); ?></div>
                            </div>
                            <div class="col-6">
                                <small class="text-muted">Tax (12%):</small>
                                <div>₱<?php echo number_format($tax, 2); ?></div>
                            </div>
                        </div>
                        <hr>
                        <div class="d-flex justify-content-between">
                            <h5>Total:</h5>
                            <h5 class="text-primary">₱<?php echo number_format($total, 2); ?></h5>
                        </div>
                        
                        <div class="mt-3">
                            <button class="btn btn-success w-100 mb-2" onclick="processPayment()">
                                <i class="fas fa-credit-card me-2"></i>
                                Process Payment
                            </button>
                            <button class="btn btn-outline-danger w-100" onclick="clearCart()">
                                <i class="fas fa-trash me-2"></i>
                                Clear Cart
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
        let scannerInput = document.getElementById('scannerInput');
        let searchResults = document.getElementById('searchResults');
        let productsGrid = document.getElementById('productsGrid');
        let cartCount = document.getElementById('cartCount');
        
        // Load quick products
        function loadProducts() {
            fetch('pos_scanner_enhanced.php?action=search_product&q=')
                .then(response => response.json())
                .then(products => {
                    productsGrid.innerHTML = '';
                    products.forEach(product => {
                        const card = document.createElement('div');
                        card.className = 'col-md-6 col-lg-4 mb-3';
                        card.innerHTML = `
                            <div class="product-card card h-100" onclick="addToCart(${product.id})">
                                <div class="card-body text-center">
                                    <h6 class="card-title">${product.name}</h6>
                                    <p class="card-text">
                                        <small class="text-muted">${product.barcode}</small><br>
                                        <strong>₱${parseFloat(product.selling_price).toFixed(2)}</strong>
                                    </p>
                                </div>
                            </div>
                        `;
                        productsGrid.appendChild(card);
                    });
                });
        }
        
        // Barcode scanner functionality
        scannerInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                const barcode = this.value.trim();
                if (barcode) {
                    this.classList.add('scanner-active');
                    
                    fetch('pos_scanner_enhanced.php?action=barcode_scan', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: 'barcode=' + encodeURIComponent(barcode)
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Scanned!',
                                text: data.message,
                                timer: 1500,
                                showConfirmButton: false
                            });
                            updateCartDisplay();
                            loadProducts();
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Scan Failed',
                                text: data.message
                            });
                        }
                        this.value = '';
                        this.classList.remove('scanner-active');
                    })
                    .catch(error => {
                        console.error('Scan error:', error);
                        this.value = '';
                        this.classList.remove('scanner-active');
                    });
                }
            }
        });
        
        // Search functionality
        scannerInput.addEventListener('input', function() {
            const query = this.value.trim();
            if (query.length > 0) {
                fetch(`pos_scanner_enhanced.php?action=search_product&q=${encodeURIComponent(query)}`)
                    .then(response => response.json())
                    .then(products => {
                        searchResults.innerHTML = '';
                        if (products.length > 0) {
                            const list = document.createElement('div');
                            list.className = 'list-group';
                            products.forEach(product => {
                                const item = document.createElement('button');
                                item.className = 'list-group-item list-group-item-action';
                                item.innerHTML = `
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <strong>${product.name}</strong><br>
                                            <small class="text-muted">${product.barcode}</small>
                                        </div>
                                        <span class="badge bg-primary">₱${parseFloat(product.selling_price).toFixed(2)}</span>
                                    </div>
                                `;
                                item.onclick = () => addToCart(product.id);
                                list.appendChild(item);
                            });
                            searchResults.appendChild(list);
                        }
                    });
            } else {
                searchResults.innerHTML = '';
            }
        });
        
        // Cart functions
        function addToCart(productId, quantity = 1) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'pos_scanner_enhanced.php?action=add_to_cart';
            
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
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'pos_scanner_enhanced.php?action=update_cart';
            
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
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'pos_scanner_enhanced.php?action=remove_from_cart';
            
            const productIdInput = document.createElement('input');
            productIdInput.type = 'hidden';
            productIdInput.name = 'product_id';
            productIdInput.value = productId;
            
            form.appendChild(productIdInput);
            document.body.appendChild(form);
            form.submit();
        }
        
        function clearCart() {
            if (confirm('Are you sure you want to clear the cart?')) {
                window.location.href = 'pos_scanner_enhanced.php?action=clear_cart';
            }
        }
        
        function updateCartDisplay() {
            // Reload page to update cart display
            window.location.reload();
        }
        
        function processPayment() {
            Swal.fire({
                icon: 'success',
                title: 'Payment Processing',
                text: 'Payment functionality would be implemented here',
                timer: 2000
            });
        }
        
        // Manual add button
        document.getElementById('manualAddBtn').addEventListener('click', function() {
            Swal.fire({
                title: 'Add Product Manually',
                html: `
                    <input id="manualBarcode" class="swal2-input" placeholder="Enter barcode">
                    <input id="manualQuantity" class="swal2-input" type="number" placeholder="Quantity" value="1">
                `,
                confirmButtonText: 'Add to Cart',
                showCancelButton: true,
                preConfirm: () => {
                    const barcode = document.getElementById('manualBarcode').value;
                    const quantity = document.getElementById('manualQuantity').value;
                    
                    if (!barcode) {
                        Swal.showValidationMessage('Please enter a barcode');
                        return false;
                    }
                    
                    return { barcode, quantity };
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('pos_scanner_enhanced.php?action=barcode_scan', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: `barcode=${encodeURIComponent(result.value.barcode)}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            updateCartDisplay();
                        } else {
                            Swal.fire('Error', data.message, 'error');
                        }
                    });
                }
            });
        });
        
        // Initialize
        loadProducts();
        scannerInput.focus();
        
        // Show messages
        <?php if ($message): ?>
            Swal.fire({
                icon: 'success',
                title: 'Success',
                text: '<?php echo addslashes($message); ?>',
                timer: 2000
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
