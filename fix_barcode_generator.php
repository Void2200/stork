<?php
// Fix barcode generator issues
require_once 'config.php';

echo "<h2>Fixing Barcode Generator Issues</h2>";

// 1. Create barcode_images table if it doesn't exist
echo "<h3>1. Creating barcode_images table...</h3>";
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS barcode_images (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            barcode VARCHAR(50) NOT NULL,
            image_path VARCHAR(255) NOT NULL,
            barcode_type VARCHAR(20) DEFAULT 'CODE128',
            width INT DEFAULT 300,
            height INT DEFAULT 100,
            generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            generated_by INT,
            INDEX idx_product_barcode (product_id, barcode)
        )
    ");
    echo "✅ barcode_images table created/verified<br>";
} catch (Exception $e) {
    echo "❌ Error creating barcode_images table: " . $e->getMessage() . "<br>";
}

// 2. Create notifications table if it doesn't exist
echo "<h3>2. Creating notifications table...</h3>";
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS notifications (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT,
            title VARCHAR(200) NOT NULL,
            message TEXT NOT NULL,
            type ENUM('info', 'success', 'warning', 'error', 'expiry', 'low_stock') DEFAULT 'info',
            is_read BOOLEAN DEFAULT FALSE,
            priority ENUM('low', 'medium', 'high') DEFAULT 'medium',
            action_url VARCHAR(255),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user_id (user_id),
            INDEX idx_is_read (is_read),
            INDEX idx_type (type),
            INDEX idx_created_at (created_at)
        )
    ");
    echo "✅ notifications table created/verified<br>";
} catch (Exception $e) {
    echo "❌ Error creating notifications table: " . $e->getMessage() . "<br>";
}

// 3. Create system_settings table if it doesn't exist
echo "<h3>3. Creating system_settings table...</h3>";
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS system_settings (
            id INT PRIMARY KEY AUTO_INCREMENT,
            setting_key VARCHAR(100) UNIQUE NOT NULL,
            setting_value TEXT,
            setting_type ENUM('string', 'number', 'boolean', 'json') DEFAULT 'string',
            description TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
    echo "✅ system_settings table created/verified<br>";
} catch (Exception $e) {
    echo "❌ Error creating system_settings table: " . $e->getMessage() . "<br>";
}

// 4. Check if products have barcodes
echo "<h3>4. Checking product barcodes...</h3>";
try {
    $stmt = $pdo->query("SELECT COUNT(*) as total, SUM(CASE WHEN barcode IS NULL OR barcode = '' THEN 1 ELSE 0 END) as missing FROM products");
    $result = $stmt->fetch();
    echo "Total products: " . $result['total'] . "<br>";
    echo "Products missing barcodes: " . $result['missing'] . "<br>";
    
    if ($result['missing'] > 0) {
        echo "<h4>Generating missing barcodes...</h4>";
        $stmt = $pdo->query("SELECT id, name FROM products WHERE barcode IS NULL OR barcode = ''");
        $products = $stmt->fetchAll();
        
        foreach ($products as $product) {
            $newBarcode = 'STK' . date('Y') . str_pad($product['id'], 8, '0', STR_PAD_LEFT);
            $updateStmt = $pdo->prepare("UPDATE products SET barcode = ? WHERE id = ?");
            $updateStmt->execute([$newBarcode, $product['id']]);
            echo "✅ Generated barcode for: " . htmlspecialchars($product['name']) . " -> " . $newBarcode . "<br>";
        }
    }
} catch (Exception $e) {
    echo "❌ Error checking barcodes: " . $e->getMessage() . "<br>";
}

// 5. Create uploads/barcodes directory
echo "<h3>5. Creating uploads directory...</h3>";
$barcodeDir = 'uploads/barcodes/';
if (!file_exists($barcodeDir)) {
    if (mkdir($barcodeDir, 0755, true)) {
        echo "✅ Created directory: " . $barcodeDir . "<br>";
    } else {
        echo "❌ Failed to create directory: " . $barcodeDir . "<br>";
    }
} else {
    echo "✅ Directory already exists: " . $barcodeDir . "<br>";
}

echo "<h3>✅ Barcode Generator Fix Complete!</h3>";
echo "<p>You can now use the barcode generator without errors.</p>";
echo "<p><a href='barcode_generator.php'>Go to Barcode Generator</a></p>";
echo "<p><a href='pos_scanner_enhanced.php'>Go to Enhanced POS Scanner</a></p>";
?>
