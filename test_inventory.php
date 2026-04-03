<?php
require_once 'config.php';

echo "<h2>Inventory Test - Check Grouping</h2>";

try {
    // Get all products ordered by name and expiry
    $stmt = $pdo->query("
        SELECT p.*, c.name as category_name,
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
        ORDER BY p.name, p.expiry_date
    ");
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<h3>Total Products: " . count($products) . "</h3>";
    
    // Group by name
    $groupedProducts = [];
    foreach ($products as $product) {
        $productName = $product['name'];
        if (!isset($groupedProducts[$productName])) {
            $groupedProducts[$productName] = [];
        }
        $groupedProducts[$productName][] = $product;
    }
    
    echo "<h3>Grouped Products: " . count($groupedProducts) . " unique names</h3>";
    
    // Display grouped products
    echo "<table border='1' style='width:100%;'>";
    echo "<tr><th>Product Name</th><th>Expiry Date</th><th>Quantity</th><th>Batch</th></tr>";
    
    foreach ($groupedProducts as $productName => $productBatches) {
        foreach ($productBatches as $index => $batch) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($productName) . "</td>";
            echo "<td>" . ($batch['expiry_date'] ? date('M d, Y', strtotime($batch['expiry_date'])) : 'No expiry') . "</td>";
            echo "<td>" . $batch['quantity_in_stock'] . "</td>";
            echo "<td>" . htmlspecialchars($batch['batch_number'] ?? '') . "</td>";
            echo "</tr>";
        }
    }
    echo "</table>";
    
    // Show sample data
    echo "<h3>Sample Data:</h3>";
    echo "<pre>";
    if (!empty($products)) {
        $sample = array_slice($products, 0, 3);
        print_r($sample);
    }
    echo "</pre>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>
