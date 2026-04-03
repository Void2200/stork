<?php
require_once 'config.php';

echo "<h2>Action Debug Test</h2>";

// Show current GET parameters
echo "<h3>Current GET Parameters:</h3>";
echo "<pre>";
print_r($_GET);
echo "</pre>";

// Show action
$action = $_GET['action'] ?? 'none';
echo "<h3>Action: $action</h3>";

// Show if we're in edit mode
if ($action === 'edit' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    echo "<h3>Edit Mode - ID: $id</h3>";
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($product) {
            echo "<div style='background: #e8f5e8; padding: 10px;'>";
            echo "<h4>Product Data:</h4>";
            echo "<pre>";
            print_r($product);
            echo "</pre>";
            echo "</div>";
        } else {
            echo "<div style='background: #ffe8e8; padding: 10px;'>";
            echo "<h4>No product found with ID: $id</h4>";
            echo "</div>";
        }
    } catch (PDOException $e) {
        echo "Error: " . $e->getMessage();
    }
} else {
    echo "<h3>Not in edit mode</h3>";
}

// Test links
echo "<h3>Test Links:</h3>";
echo "<p><a href='?action=edit&id=1'>Edit Product 1</a></p>";
echo "<p><a href='?action=edit&id=2'>Edit Product 2</a></p>";
echo "<p><a href='?action=edit&id=3'>Edit Product 3</a></p>";
?>
