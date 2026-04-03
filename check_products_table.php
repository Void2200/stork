<?php
require_once 'config.php';

echo "<h2>Products Table Structure</h2>";

try {
    // Show table structure
    $stmt = $pdo->query("DESCRIBE products");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<table border='1'>";
    echo "<tr><th>Column</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    
    foreach ($columns as $column) {
        echo "<tr>";
        echo "<td>{$column['Field']}</td>";
        echo "<td>{$column['Type']}</td>";
        echo "<td>{$column['Null']}</td>";
        echo "<td>{$column['Key']}</td>";
        echo "<td>{$column['Default']}</td>";
        echo "<td>{$column['Extra']}</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Check if updated_at column exists
    $hasUpdatedAt = false;
    foreach ($columns as $column) {
        if ($column['Field'] === 'updated_at') {
            $hasUpdatedAt = true;
            echo "<h3>updated_at column found:</h3>";
            echo "<pre>";
            print_r($column);
            echo "</pre>";
            break;
        }
    }
    
    if (!$hasUpdatedAt) {
        echo "<h3 style='color: red;'>updated_at column does NOT exist!</h3>";
    }
    
    // Test a simple update
    echo "<h3>Testing simple update...</h3>";
    $stmt = $pdo->query("SELECT id, name, quantity_in_stock FROM products LIMIT 1");
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($product) {
        echo "<p>Testing with product: {$product['name']} (ID: {$product['id']}, Stock: {$product['quantity_in_stock']})</p>";
        
        try {
            // Test update without updated_at
            $stmt = $pdo->prepare("UPDATE products SET quantity_in_stock = ? WHERE id = ?");
            $result = $stmt->execute([$product['quantity_in_stock'], $product['id']]);
            echo "<p style='color: green;'>✅ Update WITHOUT updated_at: SUCCESS</p>";
        } catch (Exception $e) {
            echo "<p style='color: red;'>❌ Update WITHOUT updated_at: " . $e->getMessage() . "</p>";
        }
        
        try {
            // Test update with updated_at
            $stmt = $pdo->prepare("UPDATE products SET quantity_in_stock = ?, updated_at = NOW() WHERE id = ?");
            $result = $stmt->execute([$product['quantity_in_stock'], $product['id']]);
            echo "<p style='color: green;'>✅ Update WITH updated_at: SUCCESS</p>";
        } catch (Exception $e) {
            echo "<p style='color: red;'>❌ Update WITH updated_at: " . $e->getMessage() . "</p>";
        }
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>
