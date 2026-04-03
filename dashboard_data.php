<?php
require_once 'config.php';
requireLogin();

// Get basic statistics
try {
    // Total products
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM products WHERE is_active = TRUE");
    $totalProducts = $stmt->fetch()['total'];
    
    // Low stock products
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM products 
        WHERE quantity_in_stock <= minimum_stock_level AND is_active = TRUE
    ");
    $lowStockProducts = $stmt->fetch()['total'];
    
    // Today's sales
    $stmt = $pdo->query("
        SELECT COUNT(*) as total_transactions, SUM(total_amount) as total_sales
        FROM sales 
        WHERE DATE(sale_date) = CURDATE()
    ");
    $todaySales = $stmt->fetch();
    
    // Pending purchase orders
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM purchase_orders 
        WHERE status = 'pending'
    ");
    $pendingOrders = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Dashboard error: " . $e->getMessage());
    $totalProducts = $lowStockProducts = 0;
    $todaySales = ['total_transactions' => 0, 'total_sales' => 0];
    $pendingOrders = 0;
}

// Return JSON response
header('Content-Type: application/json');
echo json_encode([
    'totalProducts' => (int)$totalProducts,
    'lowStockProducts' => (int)$lowStockProducts,
    'todaySales' => (int)$todaySales['total_transactions'],
    'pendingOrders' => (int)$pendingOrders
]);
?>
