<?php
require_once 'config.php';

echo "<h2>Product Edit Debug Test</h2>";

// Test 1: Get all products
echo "<h3>All Products:</h3>";
try {
    $stmt = $pdo->query("SELECT id, name, barcode FROM products ORDER BY name");
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<table border='1'>";
    echo "<tr><th>ID</th><th>Name</th><th>Barcode</th><th>Edit Link</th></tr>";
    
    foreach ($products as $product) {
        echo "<tr>";
        echo "<td>{$product['id']}</td>";
        echo "<td>{$product['name']}</td>";
        echo "<td>{$product['barcode']}</td>";
        echo "<td><a href='products.php?action=edit&id={$product['id']}'>Edit</a></td>";
        echo "</tr>";
    }
    echo "</table>";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}

// Test 2: Test specific product loading
echo "<h3>Test Product Loading:</h3>";
if (isset($_GET['test_id'])) {
    $test_id = (int)$_GET['test_id'];
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$test_id]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($product) {
            echo "<div style='background: #e8f5e8; padding: 10px; margin: 10px;'>";
            echo "<h4>Product Found:</h4>";
            echo "<strong>ID:</strong> {$product['id']}<br>";
            echo "<strong>Name:</strong> {$product['name']}<br>";
            echo "<strong>Barcode:</strong> {$product['barcode']}<br>";
            echo "<strong>Cost:</strong> {$product['cost_price']}<br>";
            echo "<strong>Selling:</strong> {$product['selling_price']}<br>";
            echo "<strong>Stock:</strong> {$product['quantity_in_stock']}<br>";
            echo "</div>";
        } else {
            echo "<div style='background: #ffe8e8; padding: 10px; margin: 10px;'>";
            echo "<h4>Product NOT Found with ID: $test_id</h4>";
            echo "</div>";
        }
    } catch (PDOException $e) {
        echo "Error: " . $e->getMessage();
    }
}

echo "<p><a href='?test_id=1'>Test ID 1</a> | <a href='?test_id=2'>Test ID 2</a> | <a href='?test_id=3'>Test ID 3</a></p>";
?>
